<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use ConfigException;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

class SensitiveConfigStoreTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->CreateFixtureDir();
	}

	protected function tearDown(): void
	{
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	public function testDefaultPath(): void
	{
		// Explicit missing local file: the instance's own local file must not influence the result
		$this->assertSame(APPCONF.'production/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('production', $this->sFixtureDir.'/missing.local')->GetPath());
	}

	/** @since 3.2.5 N°10293 */
	public function testAddMissingKeepsTheExistingContentAndAddsOnlyTheMissingParameters(): void
	{
		$sFile = $this->WriteFile('add/'.SensitiveConfigStore::FILE_NAME, "# my comment\ndb_pwd: '%env(MY_PWD)%'\n");
		$oStore = new SensitiveConfigStore($sFile);
		$this->assertTrue($oStore->CanBeUpdated());

		$this->assertSame(['db_host', 'db_user'], $oStore->AddMissing(['db_user' => 'u', 'db_host' => 'h', 'db_pwd' => 'IGNORED']));

		$sContent = file_get_contents($sFile);
		$this->assertStringContainsString("# my comment\ndb_pwd: '%env(MY_PWD)%'\n", $sContent);
		$this->assertSame(['db_pwd' => '%env(MY_PWD)%', 'db_host' => 'h', 'db_user' => 'u'], (new SensitiveConfigStore($sFile))->GetRawValues());
		$this->assertSame('0440', substr(sprintf('%o', fileperms($sFile)), -4));
		$this->assertSame([], $oStore->AddMissing(['db_host' => 'other']));
		$this->assertSame([SensitiveConfigStore::FILE_NAME], array_values(array_diff(scandir(dirname($sFile)), ['.', '..'])), 'No temporary file left');
	}

	/** @since 3.2.5 N°10293 */
	public function testRenderValues(): void
	{
		$oDefinitions = new \Config(null, false);
		$aValues = [
			'my-module.api_key' => 'k',
			'db_tls.enabled' => true,
			'app_root_url' => '%env(ITOP_URL)%',
			'db_host' => 'h',
		];

		$sRendered = SensitiveConfigStore::RenderValues($aValues, $oDefinitions);

		$sAppRootUrl = $oDefinitions->GetDescription('app_root_url')['description'];
		$this->assertSame(
			"# app_root_url: $sAppRootUrl\n#\ttype: string\n#\tdefault: ''\napp_root_url: '%env(ITOP_URL)%'\n"
			."\n# db_host\n#\ttype: string\n#\tdefault: null\ndb_host: h\n"
			."\n# db_tls.enabled: If true then the connection to the DB will be encrypted\n#\ttype: bool\n#\tdefault: false\ndb_tls.enabled: true\n"
			."\nmodules:\n  my-module:\n    api_key: k\n",
			$sRendered,
			'Sorted by name, known parameters described like in the configuration file'
		);
		$sFile = $this->WriteFile('render/'.SensitiveConfigStore::FILE_NAME, $sRendered);
		$this->assertEquals($aValues, (new SensitiveConfigStore($sFile))->GetRawValues(), 'Comments do not change the values');
		$this->assertSame('', SensitiveConfigStore::RenderValues([], $oDefinitions));
	}

	/** @since 3.2.5 N°10293 */
	public function testAddMissingRequiresAnExistingFile(): void
	{
		$oStore = new SensitiveConfigStore($this->sFixtureDir.'/missing/'.SensitiveConfigStore::FILE_NAME);
		$this->assertFalse($oStore->CanBeUpdated());
		$this->expectException(ConfigException::class);
		$oStore->AddMissing(['db_host' => 'h']);
	}

	/** @since 3.2.5 N°10293 */
	public function testPathFromLocalFile(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "+my.custom\nITOP_SENSITIVE_CONFIG_PATH=/tmp/x/\n");
		$oStore = SensitiveConfigStore::ForEnvironment('production', $sLocalFile);
		$this->assertSame('/tmp/x/production/'.SensitiveConfigStore::FILE_NAME, $oStore->GetPath());
		$this->assertSame($sLocalFile, $oStore->GetLocalFilePath());
	}

	/** @since 3.2.5 N°10293 */
	public function testDefaultPathWhenNotSetInLocalFile(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "+my.custom\n");
		$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $sLocalFile)->GetPath());
		$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $this->sFixtureDir.'/missing.local')->GetPath());
	}

	/** @since 3.2.5 N°10293 */
	public function testEnvironmentVariablesAreIgnored(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', '');
		putenv('ITOP_SENSITIVE_CONFIG_PATH=/tmp/x/');
		$_SERVER['ITOP_SENSITIVE_CONFIG_PATH'] = '/etc/itop';
		try {
			$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $sLocalFile)->GetPath());
		} finally {
			putenv('ITOP_SENSITIVE_CONFIG_PATH');
			unset($_SERVER['ITOP_SENSITIVE_CONFIG_PATH']);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testRelativePathIsRefused(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "ITOP_SENSITIVE_CONFIG_PATH=etc/itop\n");
		$this->expectException(ConfigException::class);
		$this->expectExceptionMessage('sensitive.parameters.env.local');
		SensitiveConfigStore::ForEnvironment('production', $sLocalFile);
	}

	public function testInvalidEnvironmentNameIsRefused(): void
	{
		$this->expectException(ConfigException::class);
		SensitiveConfigStore::ForEnvironment('../production');
	}

	public function testEnvironmentFromConfigFile(): void
	{
		$this->assertSame('production', SensitiveConfigStore::GetEnvironmentFromConfigFile(APPCONF.'production/config-itop.php'));
		$sBuildDir = APPCONF.'sensitivetest-build';
		$bCreated = !is_dir($sBuildDir) && mkdir($sBuildDir);
		try {
			$this->assertSame('sensitivetest', SensitiveConfigStore::GetEnvironmentFromConfigFile($sBuildDir.'/config-itop.php'));
		} finally {
			if ($bCreated) {
				rmdir($sBuildDir);
			}
		}
		$this->assertNull(SensitiveConfigStore::GetEnvironmentFromConfigFile($this->sFixtureDir.'/config-itop.php'));
		$this->assertNull(SensitiveConfigStore::GetEnvironmentFromConfigFile(null));
	}

	public function testEnvironmentFromConfigFileWhenTheEnvironmentDirectoryIsASymbolicLink(): void
	{
		$sTargetDir = $this->sFixtureDir.'/mounted-conf';
		mkdir($sTargetDir);
		$sLink = APPCONF.'sensitivelink';
		symlink($sTargetDir, $sLink);
		try {
			$this->assertSame('sensitivelink', SensitiveConfigStore::GetEnvironmentFromConfigFile($sLink.'/config-itop.php'));
		} finally {
			unlink($sLink);
			rmdir($sTargetDir);
		}
	}

	public function testDoesNotExistWhenAbsent(): void
	{
		$oStore = $this->CreateStore(null);
		$this->assertFalse($oStore->Exists());
		$this->assertSame([], $oStore->GetValues());
	}

	public function testValuesAreRead(): void
	{
		$oStore = $this->CreateStore("db_pwd: 'S3cr3t!'\nauthent-ldap.default_pwd: ldap\nlist_key: [a, b]\n");
		$this->assertTrue($oStore->Exists());
		$this->assertSame('S3cr3t!', $oStore->Get('db_pwd'));
		$this->assertSame(['a', 'b'], $oStore->Get('list_key'));
		$this->assertTrue($oStore->Has('authent-ldap.default_pwd'));
		$this->assertFalse($oStore->Has('encryption_key'));
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleSettingsAreReadFromTheModulesSection(): void
	{
		$oStore = $this->CreateStore("modules:\n  itomig-ai-base:\n    ai_engine.configuration:\n      api_key: k3y\n    token: t\nauthent-ldap.default_pwd: ldap\n'combodo-saml.sp[privateKey]': pk\n");

		$this->assertSame(['authent-ldap.default_pwd', 'combodo-saml.sp[privateKey]', 'itomig-ai-base.ai_engine.configuration[api_key]', 'itomig-ai-base.token'], $this->Sorted($oStore->GetKeys()));
		$this->assertSame('k3y', $oStore->Get('itomig-ai-base.ai_engine.configuration[api_key]'));
		$this->assertSame('t', $oStore->Get('itomig-ai-base.token'));
		$this->assertSame('pk', $oStore->Get('combodo-saml.sp[privateKey]'));
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleSettingsAreWrittenInTheModulesSection(): void
	{
		$oStore = $this->CreateStore(null);
		$aValues = [
			'db_pwd' => 'p',
			'email_transport_smtp.password' => 'smtp',
			'authent-ldap.default_pwd' => 'ldap',
			'itomig-ai-base.ai_engine.configuration[api_key]' => 'k3y',
			'itomig-ai-base.ai_engine.configuration[token]' => 't',
			'my-module.items[tokens]' => ['a', 'b'],
		];
		$oStore->Initialize($aValues);

		$sContent = file_get_contents($oStore->GetPath());
		$this->assertStringContainsString("modules:\n  authent-ldap:\n    default_pwd: ldap\n  itomig-ai-base:\n    ai_engine.configuration:\n      api_key: k3y\n      token: t\n", $sContent);
		$this->assertStringContainsString('email_transport_smtp.password: smtp', $sContent, 'A core parameter stays flat');
		$this->assertStringContainsString("'my-module.items[tokens]':", $sContent, 'An array value stays flat');
		$aRead = $oStore->GetRawValues();
		ksort($aValues);
		ksort($aRead);
		$this->assertSame($aValues, $aRead);
	}

	/** @since 3.2.5 N°10293 */
	public function testAddMissingDeclaresTheModulesSectionOnce(): void
	{
		$oStore = $this->CreateStore("modules:\n  itomig-ai-base:\n    ai_engine.configuration:\n      url: u\n");
		if (!$oStore->CanBeUpdated()) {
			$this->markTestSkipped('The file cannot be updated by this process');
		}

		$oStore->AddMissing(['itomig-ai-base.ai_engine.configuration[api_key]' => 'k3y']);

		$sContent = file_get_contents($oStore->GetPath());
		$this->assertSame(1, substr_count($sContent, 'modules:'), 'The section is not declared twice');
		$this->assertStringContainsString("'itomig-ai-base.ai_engine.configuration[api_key]': k3y", $sContent);
		$this->assertSame('k3y', $oStore->Get('itomig-ai-base.ai_engine.configuration[api_key]'));
		$this->assertSame('u', $oStore->Get('itomig-ai-base.ai_engine.configuration[url]'));
	}

	private function Sorted(array $aValues): array
	{
		sort($aValues);

		return $aValues;
	}

	public function testEmptyFileIsAnEmptyMapping(): void
	{
		$oStore = $this->CreateStore('');
		$this->assertTrue($oStore->Exists());
		$this->assertSame([], $oStore->GetValues());
	}

	public function testInvalidYamlNeverLeaksContent(): void
	{
		$oStore = $this->CreateStore("app_root_url: admin\ndb_pwd: 'WITNESS_SECRET_42\n  : : [\n");
		try {
			$oStore->GetValues();
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('WITNESS_SECRET_42', $e->getMessage());
			$this->assertStringNotContainsString('WITNESS_SECRET_42', (string)$e);
			$this->assertStringContainsString(SensitiveConfigStore::FILE_NAME, $e->getMessage());
			$this->assertStringContainsString('line', $e->getMessage());
		}
	}

	public function testListRootIsRefused(): void
	{
		$this->expectException(ConfigException::class);
		$this->CreateStore("- a\n- b\n")->GetValues();
	}

	public function testPhpObjectsAreNotInstantiated(): void
	{
		$this->expectException(\Throwable::class);
		$this->CreateStore("db_pwd: !php/object 'O:8:\"stdClass\":0:{}'\n")->GetValues();
	}

	public function testPlaceholderResolvedWhenFlagSet(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_DB_PASSWORD)%'\n", null, ['ITOP_CONFIG_PLACEHOLDERS' => 1, 'ITOP_DB_PASSWORD' => 'abc']);
		$this->assertSame('abc', $oStore->Get('db_pwd'));
	}

	public function testPlaceholderKeptWhenFlagAbsent(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_DB_PASSWORD)%'\n", null, ['ITOP_DB_PASSWORD' => 'abc']);
		$this->assertSame('%env(ITOP_DB_PASSWORD)%', $oStore->Get('db_pwd'));
	}

	public function testUnresolvedPlaceholderThrowsWithoutValue(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_MISSING_VAR)%'\nother: 'WITNESS_SECRET_42'\n", null, ['ITOP_CONFIG_PLACEHOLDERS' => 1]);
		try {
			$oStore->GetValues();
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('WITNESS_SECRET_42', (string)$e);
			$this->assertStringContainsString('db_pwd', $e->getMessage());
		}
	}

	// Setup: creation of the store (N°10293)

	public function testInitializeCreatesReadOnlyStore(): void
	{
		$oStore = $this->CreateStore(null);
		$this->assertFalse($oStore->Exists());

		$oStore->Initialize(['encryption_key' => 'k3y', 'db_pwd' => '%env(ITOP_DB_PWD)%', 'authent-ldap.default_pwd' => "multi\nline"]);

		$this->assertTrue($oStore->Exists());
		$this->assertSame(['authent-ldap.default_pwd', 'db_pwd', 'encryption_key'], $this->Sorted($oStore->GetKeys()));
		$this->assertSame('%env(ITOP_DB_PWD)%', $oStore->Get('db_pwd'));
		$this->assertSame("multi\nline", $oStore->Get('authent-ldap.default_pwd'));
		$this->assertSame('k3y', $oStore->Get('encryption_key'));
		if (DIRECTORY_SEPARATOR === '/') {
			$this->assertSame(0440, fileperms($oStore->GetPath()) & 0777);
		}
		$this->assertSame(['.', '..', SensitiveConfigStore::FILE_NAME], scandir($this->sFixtureDir), 'No temporary file left behind');
	}

	public function testInitializeWithoutValuesCreatesEmptyStore(): void
	{
		$oStore = $this->CreateStore(null);
		$oStore->Initialize([]);
		$this->assertTrue($oStore->Exists());
		$this->assertSame([], $oStore->GetKeys());
	}

	public function testInitializeNeverOverwrites(): void
	{
		$oStore = $this->CreateStore("db_pwd: original\n");
		try {
			$oStore->Initialize(['db_pwd' => 'other']);
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('other', $e->getMessage());
		}
		$this->assertSame("db_pwd: original\n", file_get_contents($oStore->GetPath()));
	}

	public function testInitializeCreatesMissingDirectory(): void
	{
		$oStore = new SensitiveConfigStore($this->sFixtureDir.'/root/production/'.SensitiveConfigStore::FILE_NAME);
		$oStore->Initialize(['db_pwd' => 'pwd']);
		$this->assertTrue($oStore->Exists());
	}

	/** @since 3.2.5 N°10293 */
	public function testCanBeInitializedInWritableDirectory(): void
	{
		$this->assertTrue($this->CreateStore(null)->CanBeInitialized());
	}

	/** @since 3.2.5 N°10293 */
	public function testCanBeInitializedWhenParentDirectoriesMustBeCreated(): void
	{
		$oStore = new SensitiveConfigStore($this->sFixtureDir.'/root/production/'.SensitiveConfigStore::FILE_NAME);
		$this->assertTrue($oStore->CanBeInitialized());
		$this->assertSame(['.', '..'], scandir($this->sFixtureDir), 'The check never creates directories');
	}

	/** @since 3.2.5 N°10293 */
	public function testCannotBeInitializedWhenTheFileExists(): void
	{
		$this->assertFalse($this->CreateStore("db_pwd: pwd\n")->CanBeInitialized());
	}

	/** @since 3.2.5 N°10293 */
	public function testCannotBeInitializedInReadOnlyDirectory(): void
	{
		$sDir = $this->sFixtureDir.'/readonly';
		mkdir($sDir, 0500);
		try {
			// Permissions are not enforced for root nor on Windows: the result follows the actual writability
			$bExpected = is_writable($sDir);
			$this->assertSame($bExpected, (new SensitiveConfigStore($sDir.'/production/'.SensitiveConfigStore::FILE_NAME))->CanBeInitialized());
			$this->assertSame($bExpected, (new SensitiveConfigStore($sDir.'/'.SensitiveConfigStore::FILE_NAME))->CanBeInitialized());
		} finally {
			chmod($sDir, 0700);
			rmdir($sDir);
		}
	}
}
