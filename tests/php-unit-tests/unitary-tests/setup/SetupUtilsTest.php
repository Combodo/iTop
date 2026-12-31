<?php

namespace Combodo\iTop\Test\UnitTest\Setup;

use CheckResult;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use Dict;
use ReflectionProperty;
use SetupUtils;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/**
 * Class SetupUtilsTest
 *
 * @covers SetupUtils
 *
 * @since 2.7.4 N°3412
 * @package Combodo\iTop\Test\UnitTest\Setup
 */
class SetupUtilsTest extends ItopTestCase
{
	use SensitiveConfigLocalFileTrait;

	public const ERROR = 0;
	public const WARNING = 1;
	public const INFO = 2;
	public const TRACE = 3; // for log purposes : replace old SetupLog::Log calls

	protected function setUp(): void
	{
		parent::setUp();

		$this->RequireOnceItopFile('setup/setuputils.class.inc.php');
		$this->RequireOnceItopFile('setup/setuppage.class.inc.php');
	}

	/**
	 * @dataProvider CheckGraphvizProvider
	 */
	public function testCheckGraphviz($sScriptPath, $iSeverity, $sLabel)
	{
		/** @var \CheckResult $oCheck */
		$aCheck = SetupUtils::CheckGraphviz($sScriptPath);
		$bLabelFound = false;
		foreach ($aCheck as $oCheck) {
			$this->assertGreaterThanOrEqual($iSeverity, $oCheck->iSeverity);
			if (!$bLabelFound && (empty($sLabel) || strpos($oCheck->sLabel, $sLabel) !== false)) {
				$bLabelFound = true;
			}
		}
		$this->assertTrue($bLabelFound, "label '$sLabel' not found");
	}

	public function CheckGraphvizProvider()
	{
		if (substr(PHP_OS, 0, 3) === 'WIN') {
			return [];
		}

		return [
			"bash injection" => [
				"touch /tmp/toto",
				self::WARNING,
				"could not be executed: Please make sure it is installed and in the path",
			],
			"command ok" => [
				"/usr/bin/whereis",
				self::INFO,
				"",
			],
			"empty command => dot by default" => [
				"",
				self::INFO,
				"",
			],
			"command failed" => [
				"/bin/ls",
				self::WARNING,
				"dot could not be executed (retcode=2): Please make sure it is installed and in the path",
			],
		];
	}

	/**
	 * @dataProvider HumanReadableSizeProvider
	 */
	public function testHumanReadableSize($fBytes, $sExpected)
	{
		$sOutput = SetupUtils::HumanReadableSize($fBytes);
		$this->assertEquals($sExpected, $sOutput);
	}

	public function HumanReadableSizeProvider(): array
	{
		return [
			'10 bytes' => [
				10,
				'10 bytes',
			],
			'10 kilobytes' => [
				10 * 1024,
				'10.24 kB',
			],
			'10 megabytes' => [
				10 * 1024 * 1024,
				'10.49 MB',
			],
			'10 gigabytes' => [
				10 * 1024 * 1024 * 1024,
				'10.74 GB',
			],
			'10 terabytes' => [
				10 * 1024 * 1024 * 1024 * 1024,
				'11.00 TB',
			],
			'10 petabytes' => [
				10 * 1024 * 1024 * 1024 * 1024 * 1024,
				'11.26 PB',
			],
			'10 exabytes'  => [
				10 * 1024 * 1024 * 1024 * 1024 * 1024 * 1024,
				'11.53 EB',
			],
		];
	}

	/**
	 * @covers SetupUtils::PHP_MIN_VERSION
	 * @covers SetupUtils::PHP_NOT_VALIDATED_VERSION
	 * @covers composer.json
	 * @group composerJson
	 */
	public function testPhpMinVersionConsistency()
	{
		$sPHPMinVersion = SetupUtils::PHP_MIN_VERSION;
		$sPHPNotValidatedVersion = SetupUtils::PHP_NOT_VALIDATED_VERSION;

		// Ensure that not validated version is greater than min. supported version
		$this->assertTrue(version_compare($sPHPMinVersion, $sPHPNotValidatedVersion, '<'), "SetupUtils::PHP_MIN_VERSION ($sPHPMinVersion) is not strictly lower than SetupUtils::PHP_NOT_VALIDATED_VERSION ($sPHPNotValidatedVersion)");

		if (file_exists(APPROOT.'composer.json')) {
			$oComposerConfig = json_decode(file_get_contents(APPROOT.'composer.json'));
			// Platform/PHP must be set to the minimum to ensure dependancies are compatible with the min. version
			$sComposerPlatformPhp = $oComposerConfig->config->platform->php;
			$this->assertEquals($sPHPMinVersion, $oComposerConfig->config->platform->php, "SetupUtils::PHP_MIN_VERSION ($sPHPMinVersion) is not equals composer.json > config > platform ($sComposerPlatformPhp)");
			// Require/PHP must be set to the supported PHP versions range in order to keep our package constraints up-to-date
			$sComposerRequirePhp = $oComposerConfig->require->php;
			$this->assertEquals(
				">=$sPHPMinVersion <$sPHPNotValidatedVersion",
				$oComposerConfig->require->php,
				"SetupUtils::PHP_MIN_VERSION ($sPHPMinVersion) and SetupUtils::PHP_NOT_VALIDATED_VERSION ($sPHPNotValidatedVersion) is not equals composer.json > require > php ($sComposerRequirePhp)"
			);
		}
	}

	/**
	 * @param callable(string $sRoot): void $fnTest
	 *
	 * @since 3.2.5 N°10293
	 */
	private function RunWithSensitiveConfigRoot(callable $fnTest): void
	{
		$aDictState = [];
		foreach (['m_aData', 'm_aLanguages', 'm_sDefaultLanguage', 'm_sCurrentLanguage'] as $sProperty) {
			$oProperty = new ReflectionProperty(Dict::class, $sProperty);
			$oProperty->setAccessible(true);
			$aDictState[$sProperty] = $oProperty->getValue();
		}
		$sRoot = sys_get_temp_dir().'/itop-setup-check-'.bin2hex(random_bytes(6));
		mkdir($sRoot, 0700);
		try {
			$fnTest($sRoot);
		} finally {
			$this->RestoreInstanceLocalFile();
			foreach ($aDictState as $sProperty => $value) {
				$oProperty = new ReflectionProperty(Dict::class, $sProperty);
				$oProperty->setAccessible(true);
				$oProperty->setValue(null, $value);
			}
			@unlink($sRoot.'/production/'.SensitiveConfigStore::FILE_NAME);
			@chmod($sRoot, 0700);
			@rmdir($sRoot.'/production');
			rmdir($sRoot);
		}
	}

	/**
	 * The classification overrides of the instance are written by the tests: their own warning is checked separately
	 *
	 * @return \CheckResult[]
	 * @since 3.2.5 N°10293
	 */
	private function CheckStoreOnly(string $sEnvironment = 'production'): array
	{
		SetupUtils::LoadSetupDictionaryEntries();
		$sOverridesLabel = Dict::S('Setup:SensitiveConfig:Check:OverridesWritable');

		return array_values(array_filter(SetupUtils::CheckSensitiveConfigStore($sEnvironment), fn (CheckResult $oResult) => $oResult->sLabel !== $sOverridesLabel));
	}

	/**
	 * @since 3.2.5 N°10293
	 */
	public function testSensitiveParametersListIsTheOneOfTheConfigurationEditor(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->SetInstanceSensitiveConfigPath($sRoot);
			$sLocalFile = SensitiveParameters::GetDefaultLocalFilePath();
			file_put_contents($sLocalFile, SensitiveParameters::CONFIG_PATH_KEY.'='.$sRoot."\n-php_path\n+graphviz_path\n", FILE_APPEND);

			$sHtml = SetupUtils::GetSensitiveParametersListHtml();
			$this->assertStringContainsString('<div class="ibo-sensitive-config--keys-section">Core parameters</div>', $sHtml);
			$this->assertStringContainsString('Host name or address of the database server', $sHtml);
			$this->assertMatchesRegularExpression('/key-name">php_path<\/span><span class="ibo-sensitive-config--key-badge ibo-is-excluded"[^>]*>excluded</', $sHtml);
			$this->assertMatchesRegularExpression('/key-name">graphviz_path<\/span><span class="ibo-sensitive-config--key-badge ibo-is-added"[^>]*>added</', $sHtml);
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreReportsWritableClassificationOverrides(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->SetInstanceSensitiveConfigPath($sRoot);
			$sLocalFile = SensitiveParameters::GetDefaultLocalFilePath();
			chmod($sLocalFile, 0640);
			$aResults = SetupUtils::CheckSensitiveConfigStore('test_env');
			$this->assertCount(1, $aResults);
			$this->assertSame(CheckResult::WARNING, $aResults[0]->iSeverity, 'The setup is not blocked');
			$this->assertTrue($aResults[0]->bSecurityIssue);
			$this->assertSame(Dict::S('Setup:SensitiveConfig:Check:OverridesWritable'), $aResults[0]->sLabel);
			$this->assertStringNotContainsString($sRoot, $aResults[0]->sLabel);

			unlink($sLocalFile);
			$this->assertSame([], SetupUtils::CheckSensitiveConfigStore('test_env'), 'Nothing to protect when there are no overrides');
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreHasNoMessageWhenTheFileCanBeCreated(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->SetInstanceSensitiveConfigPath($sRoot);
			$this->assertSame([], $this->CheckStoreOnly('test_env'));
			$this->assertSame(['.', '..'], scandir($sRoot), 'The check never creates anything');
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreOnlyReportsAWritableFileWhenItIsComplete(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->SetInstanceSensitiveConfigPath($sRoot);
			mkdir($sRoot.'/production', 0700);
			// A complete file: every sensitive parameter is in it, whatever the configuration file of the instance contains
			$sYaml = "db_pwd: WITNESS_SECRET\n";
			foreach (SensitiveParameters::FromLocalFile((new Config(null, false))->GetCoreSensitiveKeys())->GetEffective() as $sId) {
				$sYaml .= ($sId === 'db_pwd') ? '' : $sId.": x\n";
			}
			$sStore = $sRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
			file_put_contents($sStore, $sYaml);
			// Read-only, but its owner can change its permissions
			foreach ([0600, 0440] as $iMode) {
				chmod($sStore, $iMode);
				$aResults = $this->CheckStoreOnly();
				$this->assertCount(1, $aResults);
				$this->assertSame(CheckResult::WARNING, $aResults[0]->iSeverity, 'The setup is not blocked');
				$this->assertTrue($aResults[0]->bSecurityIssue);
				$this->assertSame(Dict::S('Setup:SensitiveConfig:Check:Writable'), $aResults[0]->sLabel);
				$this->assertStringNotContainsString($sRoot, $aResults[0]->sLabel);
				$this->assertStringNotContainsString('chmod', $aResults[0]->sLabel);
				$this->assertStringNotContainsString('WITNESS_SECRET', $aResults[0]->sLabel);
			}
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreIsWarningWhenTheLocationIsInvalid(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->SetInstanceSensitiveConfigPath('relative/path');
			$aResults = $this->CheckStoreOnly();
			$this->assertCount(1, $aResults);
			$this->assertSame(CheckResult::WARNING, $aResults[0]->iSeverity);
			$this->assertStringContainsString('absolute path', $aResults[0]->sLabel);
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testValidateSensitiveConfigParameters(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			$this->assertSame([], SetupUtils::ValidateSensitiveConfigParameters($sRoot, 'test_env'));
			$this->assertSame([], SetupUtils::ValidateSensitiveConfigParameters($sRoot.'/not/created/yet', 'test_env'));
			$this->assertCount(1, SetupUtils::ValidateSensitiveConfigParameters('relative/path', 'test_env'));
		});
	}

	/** @since 3.2.5 N°10293 */
	public function testValidateSensitiveConfigParametersWhenTheDirectoryIsNotWritable(): void
	{
		$this->RunWithSensitiveConfigRoot(function (string $sRoot): void {
			chmod($sRoot, 0500);
			if (is_writable($sRoot)) {
				$this->markTestSkipped('Permissions are not enforced (root, Windows)');
			}
			$aErrors = SetupUtils::ValidateSensitiveConfigParameters($sRoot, 'test_env');
			$this->assertCount(1, $aErrors);
			$this->assertStringContainsString($sRoot.'/test_env/'.SensitiveConfigStore::FILE_NAME, $aErrors[0]);
		});
	}
}
