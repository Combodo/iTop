<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use ConfigException;
use FileLog;
use IssueLog;
use LogChannels;
use ModuleDiscovery;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

class ConfigSensitiveTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	private const FILE_SETTINGS = [
		'db_pwd' => 'file_pwd',
		'encryption_key' => 'file_key',
		'email_transport_smtp.password' => 'file_smtp',
		'max_display_limit' => 20,
		'app_root_url' => 'http://%server(SERVER_NAME)?:localhost%/itop/',
		'application.secret' => 'fixed_application_secret',
	];
	private const FILE_MODULE_SETTINGS = [
		'authent-ldap' => ['default_pwd' => 'file_ldap', 'host' => 'ldap.example.com'],
	];
	private const STORE_YAML = "db_host: yaml_host\ndb_name: yaml_name\ndb_subname: ''\ndb_user: yaml_user\ndb_pwd: yaml_pwd\nencryption_key: yaml_key\nauthent-ldap.default_pwd: yaml_ldap\n";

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

	private function LoadConfig(?string $sYaml = self::STORE_YAML, ?string $sLocal = null, array $aSettings = self::FILE_SETTINGS, array $aModuleSettings = self::FILE_MODULE_SETTINGS): Config
	{
		$sConfigFile = $this->WriteConfigFile($aSettings, $aModuleSettings);

		return new Config($sConfigFile, true, $this->CreateStore($sYaml, $sLocal));
	}

	private function RenderWithoutStore(): string
	{
		return (new Config($this->WriteConfigFile(self::FILE_SETTINGS, self::FILE_MODULE_SETTINGS, 'reference.php')))->RenderFileContent();
	}

	// F-1: opt-in, non-regression

	public function testNoStoreKeepsCurrentBehavior(): void
	{
		$oConfig = $this->LoadConfig(null);
		$this->assertFalse($oConfig->DoesSensitiveStoreExist());
		$this->assertSame('file_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('file_key', $oConfig->GetEncryptionKey());
		$this->assertSame('file_ldap', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd'));
		$this->assertSame([], $oConfig->GetSensitiveKeys());
		$this->assertSame([], $oConfig->GetShadowedSensitiveKeys());

		$oConfig->Set('db_pwd', 'x');
		$this->assertSame('x', $oConfig->Get('db_pwd'));
		$this->assertArrayHasKey('db_pwd', $oConfig->ToArray());
	}

	public function testNoStoreRenderIsUnchanged(): void
	{
		$oConfig = $this->LoadConfig(null);
		$sContent = $oConfig->RenderFileContent();
		$this->assertSame($this->RenderWithoutStore(), $sContent);
		$this->assertStringContainsString("'db_pwd' => 'file_pwd'", $sContent);
		$this->assertStringContainsString("'encryption_key' => 'file_key'", $sContent);
		$this->assertStringContainsString("'default_pwd' => 'file_ldap'", $sContent);
	}

	/**
	 * @dataProvider MissingStoreIsLoggedProvider
	 * @since 3.2.5 N°10293
	 */
	public function testMissingStoreIsLoggedOnce(?string $sYaml, int $iExpectedLogs): void
	{
		$aMessages = [];
		$oFileLog = $this->createMock(FileLog::class);
		$oFileLog->method('Error')->willReturnCallback(function ($sText, $sChannel = '', $aContext = []) use (&$aMessages) {
			if (str_contains($sText, 'sensitive configuration file is missing')) {
				$aMessages[] = [$sChannel, $aContext];
			}
		});
		$oLogConfig = $this->createMock(Config::class);
		$oLogConfig->method('Get')->willReturn('');
		$aPreviousLogState = [
			$this->GetNonPublicStaticProperty(IssueLog::class, 'm_oFileLog'),
			$this->GetNonPublicStaticProperty(IssueLog::class, 'm_oMockMetaModelConfig'),
		];
		IssueLog::MockStaticObjects($oFileLog, $oLogConfig);
		try {
			$oConfig = $this->LoadConfig($sYaml);
			$oConfig->LogSensitiveConfigIssues();
			$this->LoadConfig($sYaml)->LogSensitiveConfigIssues();
		} finally {
			IssueLog::MockStaticObjects(...$aPreviousLogState);
		}

		$this->assertCount($iExpectedLogs, $aMessages);
		foreach ($aMessages as [$sChannel, $aContext]) {
			$this->assertSame(LogChannels::SECURITY, $sChannel);
			$this->assertSame($oConfig->GetSensitiveConfigStore()->GetPath(), $aContext['sensitive_file']);
			$this->assertStringNotContainsString('file_pwd', json_encode($aContext));
		}
	}

	public function MissingStoreIsLoggedProvider(): array
	{
		return [
			'missing file' => [null, 1],
			'existing file' => [self::STORE_YAML, 0],
		];
	}

	public function testUnboundConfigIgnoresTheStore(): void
	{
		$this->CreateStore(self::STORE_YAML);
		// Loaded outside of APPCONF/<env>/ and without injection
		$oConfig = new Config($this->WriteConfigFile(self::FILE_SETTINGS, self::FILE_MODULE_SETTINGS));
		$this->assertNull($oConfig->GetSensitiveConfigStore());
		$this->assertSame('file_pwd', $oConfig->Get('db_pwd'));
	}

	// F-4: strict resolution

	/** @since 3.2.5 N°10293 */
	public function testStoreValuesWinAndMissingParametersFallBackToTheConfigFile(): void
	{
		$oConfig = $this->LoadConfig();
		$this->assertTrue($oConfig->DoesSensitiveStoreExist());
		$this->assertSame('yaml_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('yaml_key', $oConfig->GetEncryptionKey());
		$this->assertSame('yaml_ldap', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd'));
		$this->assertSame('ldap.example.com', $oConfig->GetModuleSetting('authent-ldap', 'host'));
		// Absent from YAML: still read from the config file
		$this->assertSame('file_smtp', $oConfig->Get('email_transport_smtp.password'));
		$this->assertSame(['email_transport_smtp.password'], $oConfig->GetSensitiveKeysReadFromConfigFile());
		$this->assertSame(
			['authent-ldap.default_pwd', 'db_pwd', 'email_transport_smtp.password', 'encryption_key'],
			$oConfig->GetShadowedSensitiveKeys()
		);
		// Non sensitive values are untouched
		$this->assertSame('20', $oConfig->GetMaxDisplayLimit());
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleKeyAbsentFromYamlIsReadFromConfigFile(): void
	{
		$oConfig = $this->LoadConfig("encryption_key: k\n");
		$this->assertSame('file_ldap', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd', 'caller_default'));
		$oConfig = $this->LoadConfig("encryption_key: k\n", null, self::FILE_SETTINGS, ['authent-ldap' => ['host' => 'h']]);
		$this->assertSame('caller_default', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd', 'caller_default'));
	}

	/** @since 3.2.5 N°10293 */
	public function testLegacySettingDeclaredSensitiveIsShadowedWhenStillInTheConfigFile(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML, "+allowed_login_types\n", self::FILE_SETTINGS + ['allowed_login_types' => 'form|basic']);
		$this->assertContains('allowed_login_types', $oConfig->GetSensitiveKeys());
		$this->assertContains('allowed_login_types', $oConfig->GetShadowedSensitiveKeys());
		$this->assertSame(['form', 'basic'], $oConfig->GetAllowedLoginTypes());
	}

	/** @since 3.2.5 N°10293 */
	public function testLegacySettingDeclaredSensitiveReadsTheStoreOrTheDefault(): void
	{
		$sYaml = self::STORE_YAML."allowed_login_types: 'external|form'\n";
		$oConfig = $this->LoadConfig($sYaml, "+allowed_login_types\n", self::FILE_SETTINGS + ['allowed_login_types' => 'form|basic']);
		$this->assertSame(['external', 'form'], $oConfig->GetAllowedLoginTypes());
		$this->assertStringNotContainsString("'allowed_login_types'", $oConfig->RenderFileContent());

		// Absent from the store and from the file: the default value, and nothing to move
		$oConfig = $this->LoadConfig(self::STORE_YAML, "+allowed_login_types\n");
		$this->assertSame(explode('|', DEFAULT_ALLOWED_LOGIN_TYPES), $oConfig->GetAllowedLoginTypes());
		$this->assertNotContains('allowed_login_types', $oConfig->GetShadowedSensitiveKeys());
	}

	public function testEncryptionKeyIsMandatory(): void
	{
		try {
			$this->LoadConfig("db_pwd: yaml_pwd\n", null, ['db_pwd' => 'file_pwd']);
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringContainsString('encryption_key', $e->getMessage());
			$this->assertStringNotContainsString('file_key', (string)$e);
		}
	}

	public function testEmptyStoreReadsTheConfigFileThenTheDefaults(): void
	{
		$oConfig = $this->LoadConfig('', "-encryption_key\n");
		$this->assertSame('file_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('file_key', $oConfig->GetEncryptionKey());

		$oConfig = $this->LoadConfig('', "-encryption_key\n", ['max_display_limit' => 20]);
		$this->assertSame('', $oConfig->Get('db_pwd')); // declared default (null), typed as string
	}

	public function testValuesAreTyped(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML."email_transport_smtp.port: '25'\nauthent-ldap.servers: {a: {host: h}}\n", "+email_transport_smtp.port\n+authent-ldap.servers\n");
		$this->assertSame(25, $oConfig->Get('email_transport_smtp.port'));
		$this->assertSame(['a' => ['host' => 'h']], $oConfig->GetModuleSetting('authent-ldap', 'servers'));
	}

	public function testDeclassifiedKeyIsReadFromConfigFile(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML."email_transport_smtp.password: yaml_smtp\n", "-email_transport_smtp.password\n");
		$this->assertSame('file_smtp', $oConfig->Get('email_transport_smtp.password'));
		$this->assertFalse($oConfig->IsSensitive('email_transport_smtp.password'));
		$oConfig->Set('email_transport_smtp.password', 'new', 'test');
		$this->assertStringContainsString("'email_transport_smtp.password' => 'new'", $oConfig->RenderFileContent());
	}

	public function testOrphanYamlKeyHasNoEffect(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML."max_display_limit: 99\n");
		$this->assertSame('20', $oConfig->GetMaxDisplayLimit());
	}

	// F-7: write guard

	public function testSetIsGuarded(): void
	{
		$oConfig = $this->LoadConfig();
		$oConfig->Set('db_pwd', 'yaml_pwd'); // same value: no-op
		$this->assertSame('yaml_pwd', $oConfig->Get('db_pwd'));
		try {
			$oConfig->Set('db_pwd', 'other');
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringContainsString('db_pwd', $e->getMessage());
			$this->assertStringNotContainsString('other', $e->getMessage());
		}
		$this->assertSame('yaml_pwd', $oConfig->Get('db_pwd'));
	}

	public function testSetModuleSettingIsGuarded(): void
	{
		$oConfig = $this->LoadConfig();
		$oConfig->SetModuleSetting('authent-ldap', 'default_pwd', 'yaml_ldap');
		$this->expectException(ConfigException::class);
		$oConfig->SetModuleSetting('authent-ldap', 'default_pwd', 'x');
	}

	public function testSetEncryptionKeyIsGuarded(): void
	{
		$oConfig = $this->LoadConfig();
		$oConfig->SetEncryptionKey('yaml_key');
		$this->expectException(ConfigException::class);
		$oConfig->SetEncryptionKey('x');
	}

	public function testWriteNeverContainsSensitiveKeys(): void
	{
		$oConfig = $this->LoadConfig();
		$sTarget = $this->sFixtureDir.'/written.php';
		$oConfig->WriteToFile($sTarget);
		$sContent = file_get_contents($sTarget);
		$this->assertStringNotContainsString("'db_pwd'", $sContent);
		$this->assertStringNotContainsString("'encryption_key'", $sContent);
		$this->assertStringNotContainsString('default_pwd', $sContent);
		$this->assertStringNotContainsString('yaml_', $sContent);
		$this->assertStringNotContainsString('file_pwd', $sContent);
		$this->assertStringContainsString("'host' => 'ldap.example.com'", $sContent);
		$this->assertStringContainsString("'max_display_limit' => '20'", $sContent);
		// Non evaluated placeholders are preserved
		$this->assertStringContainsString("'app_root_url' => 'http://%server(SERVER_NAME)?:localhost%/itop/'", $sContent);
		// The written file can be reloaded with the store
		$oReloaded = new Config($sTarget, true, $this->CreateStore(self::STORE_YAML));
		$this->assertSame([], $oReloaded->GetShadowedSensitiveKeys());
		$this->assertSame('yaml_pwd', $oReloaded->Get('db_pwd'));
	}

	public function testModuleSectionWithOnlySensitiveKeysIsOmitted(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML, null, self::FILE_SETTINGS, ['authent-ldap' => ['default_pwd' => 'file_ldap']]);
		$this->assertStringNotContainsString("'authent-ldap'", $oConfig->RenderFileContent());
	}

	/** @since 3.2.5 N°10293 */
	public function testPreservedShadowedKeysAreWrittenBackUntilTheyAreMoved(): void
	{
		// db_pwd and the LDAP password are absent from the store: the file is their only source
		$oStore = $this->CreateStore("db_host: yaml_host\nencryption_key: yaml_key\n");
		$oConfig = new Config($this->WriteConfigFile(self::FILE_SETTINGS, self::FILE_MODULE_SETTINGS), true, $oStore);
		$this->assertContains('db_pwd', $oConfig->GetShadowedSensitiveKeys());

		$oConfig->PreserveShadowedSensitiveKeys(['db_pwd', 'authent-ldap.default_pwd', 'not_in_the_file']);
		$sTarget = $this->sFixtureDir.'/preserved.php';
		$oConfig->WriteToFile($sTarget);
		$sContent = file_get_contents($sTarget);

		$this->assertStringContainsString("'db_pwd' => 'file_pwd'", $sContent);
		$this->assertStringContainsString("'default_pwd' => 'file_ldap'", $sContent);
		$this->assertStringContainsString("'host' => 'ldap.example.com'", $sContent);
		$this->assertStringNotContainsString('file_key', $sContent, 'Not preserved');
		$this->assertStringNotContainsString("'not_in_the_file'", $sContent);
		$this->assertStringNotContainsString('yaml_', $sContent, 'Values of the store never leave it');

		$oReloaded = new Config($sTarget, true, $oStore);
		$this->assertSame(['authent-ldap.default_pwd', 'db_pwd'], $oReloaded->GetShadowedSensitiveKeys());
		$this->assertSame('file_pwd', $oReloaded->Get('db_pwd'), 'Still read from the config file');
	}

	/** @since 3.2.5 N°10293 */
	public function testPreservedCoreKeyIsWrittenLikeAnyOtherParameterWithItsDescription(): void
	{
		$oStore = $this->CreateStore("encryption_key: yaml_key\n");
		$oConfig = new Config($this->WriteConfigFile(['db_core_transactions_enabled' => false, 'max_display_limit' => 20]), true, $oStore);
		$oConfig->PreserveShadowedSensitiveKeys(['db_core_transactions_enabled']);
		$sContent = $oConfig->RenderFileContent();

		$this->assertMatchesRegularExpression("/\n\t\/\/ db_core_transactions_enabled: [^\n]+\n\t\/\/\tdefault: [^\n]+\n\t'db_core_transactions_enabled' => false,\n/", $sContent);
		$this->assertStringNotContainsString('still defined here', $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testPreservedModuleKeyOfAModuleWithoutOtherSettings(): void
	{
		$oStore = $this->CreateStore(self::STORE_YAML);
		$oConfig = new Config($this->WriteConfigFile(['max_display_limit' => 20], ['authent-ldap' => ['default_pwd' => 'file_ldap']]), true, $oStore);
		$this->assertSame(['authent-ldap.default_pwd'], $oConfig->GetShadowedSensitiveKeys());
		$oConfig->PreserveShadowedSensitiveKeys($oConfig->GetShadowedSensitiveKeys());
		$this->assertStringContainsString("'default_pwd' => 'file_ldap'", $oConfig->RenderFileContent());
	}

	/** @since 3.2.5 N°10293 */
	public function testShadowedKeysAreDroppedWhenNotPreserved(): void
	{
		$oConfig = $this->LoadConfig();
		$oConfig->PreserveShadowedSensitiveKeys([]);
		$this->assertStringNotContainsString('file_pwd', $oConfig->RenderFileContent());
	}

	public function testToArrayHasNoSensitiveKey(): void
	{
		$aArray = $this->LoadConfig(self::STORE_YAML."my_custom_module.api_key: k\n", "+my_custom_module.api_key\n")->ToArray();
		$this->assertArrayNotHasKey('db_pwd', $aArray);
		$this->assertArrayNotHasKey('encryption_key', $aArray);
		$this->assertArrayNotHasKey('email_transport_smtp.password', $aArray);
		$this->assertArrayNotHasKey('default_pwd', $aArray['module_settings']['authent-ldap']);
		$this->assertArrayNotHasKey('api_key', $aArray['module_settings']['my_custom_module'] ?? []);
		$this->assertArrayHasKey('max_display_limit', $aArray);
	}

	// F-8 support: shadowed keys of an editor submission

	public function testShadowedKeysOfASubmission(): void
	{
		$oStore = $this->CreateStore(self::STORE_YAML, "+my_custom_module.api_key\n");
		$sSubmitted = $this->WriteConfigFile(['max_display_limit' => '20'], ['my_custom_module' => ['api_key' => 'x']], 'submitted.php');
		$this->assertSame(['my_custom_module.api_key'], (new Config($sSubmitted, true, $oStore))->GetShadowedSensitiveKeys());
	}

	// F-11: late binding (setup)

	public function testLateBindingWithSameValue(): void
	{
		$oConfig = new Config();
		foreach (['db_host' => 'yaml_host', 'db_name' => 'yaml_name', 'db_subname' => '', 'db_user' => 'yaml_user', 'db_pwd' => 'yaml_pwd'] as $sKey => $sValue) {
			$oConfig->Set($sKey, $sValue);
		}
		$oConfig->SetEncryptionKey('yaml_key');
		$oConfig->BindSensitiveConfigStore($this->CreateStore(self::STORE_YAML));
		$this->assertStringNotContainsString("'db_pwd'", $oConfig->RenderFileContent());
		$this->assertStringNotContainsString("'db_host'", $oConfig->RenderFileContent());
	}

	public function testLateBindingWithDivergentValue(): void
	{
		$oConfig = new Config();
		$oConfig->Set('db_pwd', 'wizard_pwd');
		$oConfig->SetEncryptionKey('yaml_key');
		$oConfig->BindSensitiveConfigStore($this->CreateStore(self::STORE_YAML));
		$this->expectException(ConfigException::class);
		$oConfig->RenderFileContent();
	}

	/** @since 3.2.5 N°10293 */
	public function testAdoptSensitiveConfigStoreReplacesTheValuesOfANewConfiguration(): void
	{
		$oConfig = new Config();
		$oConfig->Set('db_pwd', 'wizard_pwd');
		$oConfig->SetModuleSetting('authent-ldap', 'default_pwd', 'wizard_ldap');

		$aReplaced = $oConfig->AdoptSensitiveConfigStore($this->CreateStore(self::STORE_YAML));

		$this->assertSame('yaml_pwd', $oConfig->Get('db_pwd'));
		$this->assertSame('yaml_key', $oConfig->GetEncryptionKey(), 'The random key of a new configuration is replaced by the one of the store');
		$this->assertSame('yaml_ldap', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd'));
		$this->assertEqualsCanonicalizing(['db_pwd', 'encryption_key', 'authent-ldap.default_pwd', 'db_host', 'db_name', 'db_user'], array_intersect($aReplaced, ['db_pwd', 'encryption_key', 'authent-ldap.default_pwd', 'db_host', 'db_name', 'db_user']));
		$this->assertNotContains('db_subname', $aReplaced, 'Same value');

		$sContent = $oConfig->RenderFileContent();
		foreach (['wizard_pwd', 'yaml_pwd', 'yaml_key', 'wizard_ldap', 'yaml_ldap'] as $sSecret) {
			$this->assertStringNotContainsString($sSecret, $sContent);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testAdoptSensitiveConfigStoreKeepsInTheConfigFileWhatIsAbsentFromTheStore(): void
	{
		$oConfig = new Config();
		$oConfig->Set('db_host', 'wizard_host');

		$oConfig->AdoptSensitiveConfigStore($this->CreateStore("db_pwd: yaml_pwd\nencryption_key: yaml_key\n"));

		$this->assertSame('wizard_host', $oConfig->Get('db_host'));
		$this->assertContains('db_host', $oConfig->GetSensitiveKeysReadFromConfigFile());
		$this->assertNotContains('db_user', $oConfig->GetSensitiveKeysReadFromConfigFile(), 'Default value: nothing to keep');
		$oConfig->PreserveShadowedSensitiveKeys($oConfig->GetSensitiveKeysReadFromConfigFile());
		$sContent = $oConfig->RenderFileContent();
		$this->assertStringContainsString("'db_host' => 'wizard_host'", $sContent);
		$this->assertStringNotContainsString('yaml_pwd', $sContent);
	}

	public function testUpdateIncludesSkipsSensitiveModuleDefaults(): void
	{
		$this->RequireOnceItopFile('setup/runtimeenv.class.inc.php');
		$oConfig = $this->LoadConfig("db_pwd: yaml_pwd\nencryption_key: yaml_key\n", null, self::FILE_SETTINGS, ['authent-ldap' => ['host' => 'ldap.example.com']]);
		$oConfig->UpdateIncludes('datamodels/2.x/authent-ldap', ['authent-ldap']);
		$this->assertArrayNotHasKey('default_pwd', $oConfig->ToArray()['module_settings']['authent-ldap']);
		$this->assertStringNotContainsString('default_pwd', $oConfig->RenderFileContent());
		$this->assertSame('ldap.example.com', $oConfig->GetModuleSetting('authent-ldap', 'host'));
	}

	private function WriteDeclaringModule(): string
	{
		$sDir = 'data/test-sensitive-module-'.bin2hex(random_bytes(4));
		mkdir(APPROOT.$sDir.'/test-declared', 0700, true);
		file_put_contents(APPROOT.$sDir.'/test-declared/module.test-declared.php', <<<'PHP'
<?php
SetupWebPage::AddModule(
	__FILE__,
	'test-declared/1.0.0',
	[
		'label' => 'Module declaring a sensitive setting',
		'dependencies' => [],
		'mandatory' => false,
		'visible' => true,
		'datamodel' => [],
		'data.struct' => [],
		'data.sample' => [],
		'doc.manual_setup' => '',
		'doc.more_information' => '',
		'settings' => [
			'api_key' => 'default_key',
			'url' => 'https://example.com',
		],
		'settings_definitions' => [
			'api_key' => ['sensitive' => true, 'type' => 'string', 'description' => 'Key of the API'],
			'timeout' => ['type' => 'integer', 'default' => 30],
			'url' => ['sensitive' => false],
		],
	]
);
PHP);

		return $sDir;
	}

	public function testUpdateIncludesRecordsTheSettingsDeclaredAsSensitiveByModules(): void
	{
		$this->RequireOnceItopFile('setup/runtimeenv.class.inc.php');
		$sModulesDir = $this->WriteDeclaringModule();
		try {
			$oConfig = $this->LoadConfig(null, null, self::FILE_SETTINGS, []);
			$oConfig->UpdateIncludes($sModulesDir, ['test-declared']);
			$this->assertSame(['test-declared.api_key'], $oConfig->GetModuleSensitiveKeys());
			$this->assertContains('test-declared.api_key', $oConfig->GetSensitiveBaselineKeys());
			$this->assertSame(30, $oConfig->GetModuleSetting('test-declared', 'timeout'), 'Default value of the definition, without entry in settings');
			$this->assertSame('default_key', $oConfig->GetModuleSetting('test-declared', 'api_key'), 'No store yet: the default is defined, then moved by the setup');

			$oConfig->UpdateIncludes($sModulesDir, ['another-module']);
			$this->assertSame([], $oConfig->GetModuleSensitiveKeys(), 'Not installed');
		} finally {
			ModuleDiscovery::ResetCache();
			$this->RemoveDir(APPROOT.$sModulesDir);
		}
	}

	public function testSettingDeclaredByAModuleAfterTheStoreCreationIsKeptInTheConfigFile(): void
	{
		$this->RequireOnceItopFile('setup/runtimeenv.class.inc.php');
		$sModulesDir = $this->WriteDeclaringModule();
		try {
			$oConfig = $this->LoadConfig(self::STORE_YAML, null, self::FILE_SETTINGS, ['test-declared' => ['api_key' => 'file_key', 'url' => 'https://file.example.com']]);
			$this->assertSame('file_key', $oConfig->GetModuleSetting('test-declared', 'api_key'));
			$this->assertNotContains('test-declared.api_key', $oConfig->GetSensitiveKeys());

			$oConfig->UpdateIncludes($sModulesDir, ['test-declared']);
			$this->assertContains('test-declared.api_key', $oConfig->GetSensitiveKeys());
			$this->assertContains('test-declared.api_key', $oConfig->GetSensitiveKeysReadFromConfigFile());
			$this->assertSame('file_key', $oConfig->GetModuleSetting('test-declared', 'api_key'));
			$this->assertSame('https://file.example.com', $oConfig->GetModuleSetting('test-declared', 'url'));
			$this->assertStringNotContainsString('file_key', $oConfig->RenderFileContent());

			$oConfig->PreserveShadowedSensitiveKeys($oConfig->GetSensitiveKeysReadFromConfigFile());
			$this->assertStringContainsString('file_key', $oConfig->RenderFileContent(), 'Not in the sensitive configuration file yet: the value must not be lost');
		} finally {
			ModuleDiscovery::ResetCache();
			$this->RemoveDir(APPROOT.$sModulesDir);
		}
	}

	public function testSettingDeclaredByAModuleIsReadFromTheStore(): void
	{
		$this->RequireOnceItopFile('setup/runtimeenv.class.inc.php');
		$sModulesDir = $this->WriteDeclaringModule();
		try {
			$oConfig = $this->LoadConfig(self::STORE_YAML."test-declared.api_key: yaml_key\n", null, self::FILE_SETTINGS, ['test-declared' => ['api_key' => 'file_key']]);
			$oConfig->UpdateIncludes($sModulesDir, ['test-declared']);
			$this->assertSame('yaml_key', $oConfig->GetModuleSetting('test-declared', 'api_key'));
			$this->assertNotContains('test-declared.api_key', $oConfig->GetSensitiveKeysReadFromConfigFile());
			$this->assertStringNotContainsString('yaml_key', $oConfig->RenderFileContent());
		} finally {
			ModuleDiscovery::ResetCache();
			$this->RemoveDir(APPROOT.$sModulesDir);
		}
	}

	public function testSettingsDeclaredByModulesAreReadFromTheListRecordedBySetup(): void
	{
		$this->WriteFile('sensitive.parameters.env', "# GENERATED FILE\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\ndb_pwd\nemail_transport_smtp.password\nacme-module.token\n");
		$oConfig = $this->LoadConfig(self::STORE_YAML."acme-module.token: yaml_token\n", null, self::FILE_SETTINGS, ['acme-module' => ['token' => 'file_token']]);

		$this->assertSame(['acme-module.token'], $oConfig->GetModuleSensitiveKeys($this->sFixtureDir.'/sensitive.parameters.env.local'), 'Core settings are not module settings');
		$this->assertContains('acme-module.token', $oConfig->GetSensitiveKeys());
		$this->assertSame('yaml_token', $oConfig->GetModuleSetting('acme-module', 'token'));
	}

	// Setup: values moved to a new store (N°10293)

	private const BASELINE_IDS = ['authent-ldap.default_pwd', 'combodo-saml.privatekey', 'combodo-saml.x509cert', 'db_pwd', 'email_transport_smtp.password', 'encryption_key'];

	public function testGetSensitiveValuesForStoreFromConfigFile(): void
	{
		$aSettings = self::FILE_SETTINGS;
		$aSettings['db_pwd'] = '%env(ITOP_DB_PWD)?:fallback%';
		$oConfig = $this->LoadConfig(null, null, $aSettings);

		$aValues = $oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS);

		$this->assertSame([
			'authent-ldap.default_pwd' => 'file_ldap',
			'db_pwd' => '%env(ITOP_DB_PWD)?:fallback%',
			'email_transport_smtp.password' => 'file_smtp',
			'encryption_key' => 'file_key',
		], $aValues, 'Placeholders kept, absent module settings skipped');
	}

	public function testGetSensitiveValuesForStoreFromSetupValues(): void
	{
		$oConfig = new Config();
		$oConfig->Set('db_pwd', 'wizard_pwd');
		$oConfig->SetEncryptionKey('wizard_key');

		$aValues = $oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS);

		$this->assertSame('wizard_pwd', $aValues['db_pwd']);
		$this->assertSame('wizard_key', $aValues['encryption_key']);
		$this->assertArrayNotHasKey('authent-ldap.default_pwd', $aValues);
	}

	public function testGetSensitiveValuesForStoreRefusesComputedValue(): void
	{
		$sConfigFile = $this->WriteFile('config-itop.php', "<?php\n\$MySettings = array('db_pwd' => \$_SERVER['ITOP_WITNESS'], 'encryption_key' => 'k');\n\$MyModuleSettings = array();\n\$MyModules = array('addons' => array('user rights' => 'addons/userrights/userrightsprofile.class.inc.php'));\n");
		$_SERVER['ITOP_WITNESS'] = 'WITNESS_SECRET_42';
		try {
			$oConfig = new Config($sConfigFile, true, $this->CreateStore(null));
			$oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS);
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringContainsString('db_pwd', $e->getMessage());
			$this->assertStringNotContainsString('WITNESS_SECRET_42', (string)$e);
		} finally {
			unset($_SERVER['ITOP_WITNESS']);
		}
	}

	/**
	 * @dataProvider NonConstantExpressionProvider
	 * @since 3.2.5 N°10293
	 */
	public function testGetSensitiveValuesForStoreRefusesNonConstantExpressionsWithoutExecutingThem(string $sExpression): void
	{
		$sConfigFile = $this->WriteFile('config-itop.php', "<?php\n\$MySettings = array('db_pwd' => $sExpression, 'encryption_key' => 'k');\n\$MyModuleSettings = array();\n\$MyModules = array('addons' => array('user rights' => 'addons/userrights/userrightsprofile.class.inc.php'));\n");
		$oConfig = new Config($sConfigFile, true, $this->CreateStore(null));

		$this->expectException(ConfigException::class);
		$oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS);
	}

	/** @since 3.2.5 N°10293 */
	public function NonConstantExpressionProvider(): array
	{
		return [
			'function call' => ["strtoupper('secret')"],
			'unknown constant' => ['PHP_EOL'],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testGetSensitiveValuesForStoreEvaluatesConstantExpressions(): void
	{
		$sConfigFile = $this->WriteFile('config-itop.php', "<?php\n\$MySettings = array('db_pwd' => 'sec'.'ret', 'encryption_key' => 'k');\n\$MyModuleSettings = array();\n\$MyModules = array('addons' => array('user rights' => 'addons/userrights/userrightsprofile.class.inc.php'));\n");
		$oConfig = new Config($sConfigFile, true, $this->CreateStore(null));

		$this->assertSame('secret', $oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS)['db_pwd']);
	}

	/**
	 * Explicit initialization followed by configuration rendering
	 */
	public function testMoveToNewStoreRemovesSecretsFromConfigFile(): void
	{
		$oConfig = $this->LoadConfig(null);
		$oStore = $this->CreateStore(null);

		$oStore->Initialize($oConfig->GetSensitiveValuesForStore(self::BASELINE_IDS));
		$oConfig->BindSensitiveConfigStore($oStore);
		$sContent = $oConfig->RenderFileContent();

		foreach (['file_pwd', 'file_key', 'file_smtp', 'file_ldap'] as $sSecret) {
			$this->assertStringNotContainsString($sSecret, $sContent);
		}
		$this->assertStringContainsString('ldap.example.com', $sContent);

		$sConfigFile = $this->WriteFile('rewritten.php', $sContent);
		$oReloaded = new Config($sConfigFile, true, $oStore);
		$this->assertSame('file_pwd', $oReloaded->Get('db_pwd'));
		$this->assertSame('file_key', $oReloaded->GetEncryptionKey());
		$this->assertSame('file_smtp', $oReloaded->Get('email_transport_smtp.password'));
		$this->assertSame('file_ldap', $oReloaded->GetModuleSetting('authent-ldap', 'default_pwd'));
		$this->assertSame([], $oReloaded->GetShadowedSensitiveKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testNeverSensitiveParameterCanBeChangedAndIgnoresTheStore(): void
	{
		$oConfig = $this->LoadConfig(self::STORE_YAML."access_mode: 2\n", "+access_mode\n");
		$this->assertFalse($oConfig->IsSensitive('access_mode'));
		$this->assertSame(ACCESS_FULL, $oConfig->Get('access_mode'));
		$this->assertSame(['access_mode'], $oConfig->GetDeclassifiedKeysInSensitiveStore());

		$oConfig->Set('access_mode', ACCESS_READONLY);
		$this->assertSame(ACCESS_READONLY, $oConfig->Get('access_mode'));
	}
}
