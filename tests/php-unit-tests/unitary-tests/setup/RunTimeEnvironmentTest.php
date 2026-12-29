<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Config;
use ConfigException;
use FileLog;
use LogAPI;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RunTimeEnvironment;
use SetupLog;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/** @since 3.2.5 N°10293 */
class RunTimeEnvironmentTest extends TestCase
{
	use SensitiveConfigLocalFileTrait;

	/** @since 3.2.5 N°10293 */
	private string $sRoot;
	/**
	 * @var array{0: ?FileLog, 1: ?Config}
	 * @since 3.2.5 N°10293
	 */
	private array $aPreviousLogState;
	/** @since 3.2.5 N°10293 */
	private FileLog $oFileLog;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 4).'/approot.inc.php';
		require_once APPROOT.'setup/runtimeenv.class.inc.php';

		$this->sRoot = sys_get_temp_dir().'/itop-optional-config-'.bin2hex(random_bytes(6));
		mkdir($this->sRoot, 0700);
		$this->SetInstanceSensitiveConfigPath($this->sRoot);

		$oLogProperty = new ReflectionProperty(SetupLog::class, 'm_oFileLog');
		$oLogProperty->setAccessible(true);
		$oConfigProperty = new ReflectionProperty(LogAPI::class, 'm_oMockMetaModelConfig');
		$oConfigProperty->setAccessible(true);
		$this->aPreviousLogState = [$oLogProperty->getValue(), $oConfigProperty->getValue()];
		$this->oFileLog = $this->createMock(FileLog::class);
		$oLogConfig = new Config(null, false);
		$oLogConfig->Set('log_level_min', LogAPI::LEVEL_TRACE);
		$oLogConfig->Set('log_level_min.write_in_db', false);
		SetupLog::MockStaticObjects($this->oFileLog, $oLogConfig);
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		SetupLog::MockStaticObjects(...$this->aPreviousLogState);
		$this->RestoreInstanceLocalFile();
		$sDirectory = $this->sRoot.'/production';
		if (is_dir($sDirectory)) {
			foreach (scandir($sDirectory) as $sFile) {
				if ($sFile !== '.' && $sFile !== '..') {
					unlink($sDirectory.'/'.$sFile);
				}
			}
			rmdir($sDirectory);
		} elseif (is_file($sDirectory)) {
			unlink($sDirectory);
		}
		rmdir($this->sRoot);
		parent::tearDown();
	}

	/**
	 * @dataProvider GetMissingStoreEnvironments
	 * @since 3.2.5 N°10293
	 */
	public function testPrepareSensitiveConfigStoreWithoutFile(string $sEnvironment, bool $bAutoCommit): void
	{
		$this->oFileLog->expects($this->never())->method('Info');
		$this->oFileLog->expects($this->never())->method('Warning');
		$oConfig = $this->CreateConfig();
		$sBefore = $oConfig->RenderFileContent();

		(new RunTimeEnvironment($sEnvironment, $bAutoCommit))->PrepareSensitiveConfigStore($oConfig);

		$this->assertFalse($oConfig->DoesSensitiveStoreExist());
		$this->assertNull($oConfig->GetSensitiveConfigStore());
		$this->assertSame($sBefore, $oConfig->RenderFileContent());
		$this->assertSame('classic_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('classic_key', $oConfig->GetEncryptionKey());
		$this->assertSame(['.', '..'], scandir($this->sRoot));
		// The generated file is written even when the store does not exist
		$sGenerated = file_get_contents(SensitiveParameters::GetDefaultMaterializedFilePath());
		$this->assertStringContainsString("\nITOP_SENSITIVE_CONFIG_PATH={$this->sRoot}\n# Sensitive configuration file: {$this->sRoot}/production/", $sGenerated);
		$this->assertStringContainsString("\ndb_pwd\n", $sGenerated);
	}

	/** @since 3.2.5 N°10293 */
	public function testEnsureSensitiveConfigStore(): void
	{
		$this->oFileLog->expects($this->once())->method('Info');
		$this->oFileLog->expects($this->never())->method('Warning');
		$oConfig = $this->CreateConfig();
		$oEnvironment = new class ('production') extends RunTimeEnvironment {
			/** @since 3.2.5 N°10293 */
			protected function InitializeSensitiveConfigStore(Config $oConfig, SensitiveConfigStore $oStore): void
			{
				// Isolate classification overrides from the installed instance.
				parent::InitializeSensitiveConfigStore($oConfig, new SensitiveConfigStore($oStore->GetPath(), null, dirname($oStore->GetPath()).'/sensitive.parameters.env.local'));
			}
		};

		$this->assertTrue($oEnvironment->EnsureSensitiveConfigStore($oConfig));
		$oStore = new SensitiveConfigStore(SensitiveConfigStore::ForEnvironment('production')->GetPath(), null, $this->sRoot.'/production/sensitive.parameters.env.local');
		$this->assertTrue($oStore->Exists());
		$this->assertSame('classic_pwd', $oStore->Get('db_pwd'));
		$this->assertSame('classic_key', $oStore->Get('encryption_key'));
		$this->assertSame('smtp_pwd', $oStore->Get('email_transport_smtp.password'));
		$this->assertSame('ldap_pwd', $oStore->Get('authent-ldap.default_pwd'));

		$oConfig->BindSensitiveConfigStore($oStore);
		$sContent = $oConfig->RenderFileContent();
		foreach (['db_pwd', 'encryption_key', 'email_transport_smtp.password', 'default_pwd'] as $sKey) {
			$this->assertStringNotContainsString("'$sKey' =>", $sContent);
		}
		$this->assertStringContainsString("'host' => 'ldap.example.com'", $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testEnsureSensitiveConfigStorePreservesExistingFile(): void
	{
		$this->oFileLog->expects($this->never())->method('Info');
		$this->oFileLog->expects($this->never())->method('Warning');
		mkdir($this->sRoot.'/production', 0700);
		$sPath = $this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
		$sContent = "db_pwd: existing_pwd\nencryption_key: existing_key\n";
		file_put_contents($sPath, $sContent);

		$this->assertFalse((new RunTimeEnvironment('production'))->EnsureSensitiveConfigStore($this->CreateConfig()));

		$this->assertSame($sContent, file_get_contents($sPath));
	}

	/** @since 3.2.5 N°10293 */
	public function testPrepareSensitiveConfigStoreAdoptsTheExistingStoreForANewConfiguration(): void
	{
		$this->oFileLog->expects($this->exactly(2))->method('Info')->with($this->logicalOr(
			$this->stringContains('Sensitive parameters taken from the sensitive configuration file'),
			$this->stringContains('Sensitive parameters added to the sensitive configuration file')
		));
		mkdir($this->sRoot.'/production', 0700);
		file_put_contents($this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME, "db_pwd: existing_pwd\nencryption_key: existing_key\n");
		$oConfig = $this->CreateConfig();

		(new RunTimeEnvironment('production'))->PrepareSensitiveConfigStore($oConfig);

		$this->assertSame('existing_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('existing_key', $oConfig->GetEncryptionKey());
		$sContent = $oConfig->RenderFileContent();
		$this->assertSame('ldap_pwd', $oConfig->GetSensitiveConfigStore()->Get('authent-ldap.default_pwd'), 'Not in the existing file: added to it');
		foreach (['classic_pwd', 'classic_key', 'existing_pwd', 'existing_key', 'ldap_pwd'] as $sSecret) {
			$this->assertStringNotContainsString($sSecret, $sContent);
		}
	}

	/**
	 * @dataProvider GetSensitiveDefaultCases
	 * @since 3.2.5 N°10293
	 */
	public function testDefaultValueOfASensitiveSettingAddedToAnExistingInstance(bool $bNewConfiguration, bool $bUpdatable): void
	{
		mkdir($this->sRoot.'/production', 0700);
		$sPath = $this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
		$sYaml = "db_pwd: p\nencryption_key: k\nauthent-ldap.default_pwd: ldap\ntest-default.kept: from_yaml\n";
		file_put_contents($sPath, $sYaml);
		$oStore = SensitiveConfigStore::ForEnvironment('production');
		if ($bUpdatable && !$oStore->CanBeUpdated()) {
			$this->markTestSkipped('The file cannot be updated by this process');
		}
		$sModulesDir = 'data/test-sensitive-default-'.bin2hex(random_bytes(4));
		mkdir(APPROOT.$sModulesDir.'/test-default', 0700, true);
		$sModuleFile = APPROOT.$sModulesDir.'/test-default/module.test-default.php';
		file_put_contents($sModuleFile, "<?php SetupWebPage::AddModule(__FILE__, 'test-default/1.0.0', ['label' => 'Test', 'dependencies' => [], 'mandatory' => false, 'visible' => true,
			'datamodel' => [], 'data.struct' => [], 'data.sample' => [], 'doc.manual_setup' => '', 'doc.more_information' => '',
			'settings_definitions' => ['connection' => ['sensitive' => true, 'default' => ['url' => 'default_url']], 'kept' => ['sensitive' => true, 'default' => 'default_kept']]]);");
		$sConfigFile = $this->sRoot.'/production/config-itop.php';
		file_put_contents($sConfigFile, "<?php\n\$MySettings = array();\n\$MyModuleSettings = array();\n\$MyModules = array('addons' => array());\n");
		if (!$bUpdatable) {
			chmod($this->sRoot.'/production', 0500);
		}
		try {
			$oConfig = $bNewConfiguration ? new Config(null, false) : new Config($sConfigFile, true, $oStore);
			$oConfig->UpdateIncludes($sModulesDir, ['test-default']);
			if (!$bUpdatable && $oStore->CanBeUpdated()) {
				$this->markTestSkipped('Permissions do not apply to this process');
			}
			(new RunTimeEnvironment('production'))->PrepareSensitiveConfigStore($oConfig);

			$this->assertSame(['url' => 'default_url'], $oConfig->GetModuleSetting('test-default', 'connection'));
			$aValues = (new SensitiveConfigStore($sPath))->GetValues();
			$this->assertSame('from_yaml', $aValues['test-default.kept'], 'A defined value is never replaced');
			$sContent = $oConfig->RenderFileContent();
			$this->assertStringNotContainsString('default_kept', $sContent);
			if ($bUpdatable) {
				$this->assertSame(['url' => 'default_url'], $aValues['test-default.connection']);
				$this->assertStringNotContainsString('default_url', $sContent);
				$this->assertNotContains('test-default.connection', $oConfig->GetSensitiveKeysReadFromConfigFile());
			} else {
				$this->assertSame($sYaml, file_get_contents($sPath));
				$this->assertStringContainsString('default_url', $sContent, 'The default value is not lost');
				$this->assertContains('test-default.connection', $oConfig->GetSensitiveKeysReadFromConfigFile());
			}
		} finally {
			chmod($this->sRoot.'/production', 0700);
			\ModuleDiscovery::ResetCache();
			unlink($sModuleFile);
			rmdir(dirname($sModuleFile));
			rmdir(APPROOT.$sModulesDir);
		}
	}

	/** @since 3.2.5 N°10293 */
	public static function GetSensitiveDefaultCases(): array
	{
		return [
			'upgrade, file that can be updated' => [false, true],
			'upgrade, read-only file' => [false, false],
			'new installation, file that can be updated' => [true, true],
			'new installation, read-only file' => [true, false],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testEnsureSensitiveConfigStoreFailureIsBlocking(): void
	{
		$this->oFileLog->expects($this->never())->method('Info');
		$this->oFileLog->expects($this->once())->method('Warning');
		file_put_contents($this->sRoot.'/production', 'not a directory');

		$this->expectException(ConfigException::class);
		$this->expectExceptionMessage('Could not initialize the sensitive configuration file');
		(new RunTimeEnvironment('production'))->EnsureSensitiveConfigStore($this->CreateConfig());
	}

	/** @since 3.2.5 N°10293 */
	private function CreateConfig(): Config
	{
		$oConfig = new Config(null, false);
		$oConfig->Set('db_pwd', 'classic_pwd');
		$oConfig->SetEncryptionKey('classic_key');
		$oConfig->Set('email_transport_smtp.password', 'smtp_pwd');
		$oConfig->SetModuleSetting('authent-ldap', 'default_pwd', 'ldap_pwd');
		$oConfig->SetModuleSetting('authent-ldap', 'host', 'ldap.example.com');
		$oConfig->SetModuleSensitiveKeys(['authent-ldap.default_pwd']);

		return $oConfig;
	}

	/** @since 3.2.5 N°10293 */
	public static function GetMissingStoreEnvironments(): array
	{
		return [
			'direct environment preparation' => ['production', true],
			'staged upgrade' => ['production', false],
			'build environment' => ['production-build', true],
		];
	}
}
