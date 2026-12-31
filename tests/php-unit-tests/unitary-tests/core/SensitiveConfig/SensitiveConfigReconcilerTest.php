<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\ClassicConfigFile;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigReconciler;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use ConfigException;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

/** @since 3.2.5 N°10293 */
class SensitiveConfigReconcilerTest extends TestCase
{
	use SensitiveConfigTestTrait;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 5).'/approot.inc.php';
		require_once APPROOT.'core/config.class.inc.php';
		$this->CreateFixtureDir();
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	/** @since 3.2.5 N°10293 */
	public function testApplyKeepsTheDescriptionOfTheModuleSettings(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'k', 'db_pwd' => 'p'] + $this->GetDBSettings());
		$sSection = "modules:\n  authent-ldap:\n    # authent-ldap.default_pwd: Password\n    #\ttype: string\n    default_pwd: secret\n";
		$oStore = $this->CreateStore($this->GetDBYaml().$sSection);

		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$oReconciler->Apply('APPLY');

		$this->assertStringContainsString($sSection, file_get_contents($oStore->GetPath()));
	}

	/** @since 3.2.5 N°10293 */
	public function testApplyDescribesTheModuleSettingsFromTheModules(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'k', 'db_pwd' => 'p'] + $this->GetDBSettings(), ['authent-ldap' => ['default_pwd' => 'secret']]);
		$oStore = $this->CreateStore($this->GetDBYaml()."modules:\n  combodo-saml:\n    # combodo-saml.privatekey: Obsolete\n    #\tdefault: ''\n    privatekey: pk\n");
		$sModule = "<?php SetupWebPage::AddModule(__FILE__, '%s/1.0.0', ['settings_definitions' => ['%s' => ['type' => 'string', 'description' => '%s']]]);";
		$this->WriteFile('modules/authent-ldap/module.authent-ldap.php', sprintf($sModule, 'authent-ldap', 'default_pwd', 'Password'));
		$this->WriteFile('modules/combodo-saml/module.combodo-saml.php', sprintf($sModule, 'combodo-saml', 'privatekey', 'Private key'));

		(new SensitiveConfigReconciler($sConfig, $oStore, [], [], $this->sFixtureDir.'/modules'))->Apply('APPLY');

		$this->assertStringEndsWith(
			"modules:\n  authent-ldap:\n    # authent-ldap.default_pwd: Password\n    #\ttype: string\n    default_pwd: secret\n"
			."  combodo-saml:\n    # combodo-saml.privatekey: Private key\n    #\ttype: string\n    privatekey: pk\n",
			file_get_contents($oStore->GetPath())
		);
	}

	/** @since 3.2.5 N°10293 */
	public function testApplyMovesAndDeduplicatesInBothDirections(): void
	{
		$sConfig = $this->WriteConfigFile([
			'db_pwd' => '%env(ITOP_DB_PWD)%',
			'encryption_key' => 'same_key',
			'app_root_url' => 'same_url',
		] + $this->GetDBSettings(), ['authent-ldap' => ['default_pwd' => 'ldap_pwd', 'host' => 'ldap.example.com']]);
		$oStore = $this->CreateStore($this->GetDBYaml()."encryption_key: same_key\napp_root_url: same_url\nmax_display_limit: 42\nauthent-ldap.host: ldap.example.com\n");
		$sOriginalClassic = file_get_contents($sConfig);
		$sOriginalYaml = file_get_contents($oStore->GetPath());
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$this->assertSame([], $oReconciler->GetConflicts());

		$aBackups = $oReconciler->Apply('APPLY');
		$oClassic = new ClassicConfigFile(file_get_contents($sConfig));
		$oReloaded = new SensitiveConfigStore($oStore->GetPath());
		$this->assertSame('%env(ITOP_DB_PWD)%', $oReloaded->GetRawValues()['db_pwd']);
		$this->assertSame('same_key', $oReloaded->GetRawValues()['encryption_key']);
		$this->assertSame('ldap_pwd', $oReloaded->GetRawValues()['authent-ldap.default_pwd']);
		$this->assertSame(['app_root_url', 'max_display_limit', 'authent-ldap.host'], $oClassic->GetKeys());
		$this->assertSame(42, $oClassic->Get('max_display_limit'));
		$this->assertSame('same_url', $oClassic->Get('app_root_url'));
		$this->assertSame('ldap.example.com', $oClassic->Get('authent-ldap.host'));
		$this->assertStringContainsString(SensitiveConfigStore::RenderValues($oReloaded->GetRawValues(), new \Config(null, false)), file_get_contents($oStore->GetPath()), 'Each parameter is described');
		$this->assertSame($sOriginalClassic, file_get_contents($aBackups[0]));
		$this->assertSame($sOriginalYaml, file_get_contents($aBackups[1]));
		foreach ($aBackups as $sBackup) {
			$this->assertMatchesRegularExpression('/\.backup-\d{8}-\d{6}-[a-f0-9]{8}$/D', $sBackup);
			if (PHP_OS_FAMILY !== 'Windows') {
				$this->assertSame(0600, fileperms($sBackup) & 0777);
			}
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testConflictsBlockEveryWrite(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'WITNESS_CLASSIC', 'encryption_key' => 'k']);
		$oStore = $this->CreateStore("db_pwd: WITNESS_YAML\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertArrayHasKey('db_pwd', $oReconciler->GetConflicts());
		$this->assertStringNotContainsString('WITNESS', json_encode($oReconciler->GetConflicts()));
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
	}

	/** @since 3.2.5 N°10293 */
	public function testMissingAndUnknownParametersBlockEveryWrite(): void
	{
		$sConfig = $this->WriteConfigFile([]);
		$oStore = $this->CreateStore("dbpwd: typo\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertContains('Unknown parameter requires manual correction: dbpwd', $oReconciler->GetErrors());
		$this->assertContains('Missing parameter without usable default: db_pwd', $oReconciler->GetErrors());
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
	}

	/** @since 3.2.5 N°10293 */
	public function testDeclassifiedParametersMoveBackToClassicFile(): void
	{
		$sConfig = $this->WriteConfigFile($this->GetDBSettings());
		$oStore = $this->CreateStore("db_pwd: p\nencryption_key: k\n", "-db_pwd\n-encryption_key\n");
		$sLocal = file_get_contents($oStore->GetLocalFilePath());
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$oClassic = new ClassicConfigFile(file_get_contents($sConfig));
		$this->assertSame('p', $oClassic->Get('db_pwd'));
		$this->assertSame('k', $oClassic->Get('encryption_key'));
		$aExpected = $this->GetDBSettings();
		ksort($aExpected);
		$this->assertSame($aExpected, (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues());
		$this->assertSame($sLocal, file_get_contents($oStore->GetLocalFilePath()));
	}

	/** @since 3.2.5 N°10293 */
	public function testDeclassifiedModuleParameterMovesBackToClassicFile(): void
	{
		$sConfig = $this->WriteConfigFile($this->GetDBSettings() + ['db_pwd' => 'p', 'encryption_key' => 'k']);
		$oStore = $this->CreateStore($this->GetDBYaml()."modules:\n  my-extension:\n    hyperlinks: links\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$oReconciler->Apply('APPLY');
		$this->assertSame('links', (new ClassicConfigFile(file_get_contents($sConfig)))->Get('my-extension.hyperlinks'));
		$this->assertArrayNotHasKey('my-extension.hyperlinks', (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues());
	}

	/** @since 3.2.5 N°10293 */
	public function testExplicitMigrationCreatesMissingStore(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k'] + $this->GetDBSettings());
		$oStore = $this->CreateStore(null);
		$aBackups = (new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$this->assertCount(1, $aBackups);
		$aExpected = ['db_pwd' => 'p', 'encryption_key' => 'k'] + $this->GetDBSettings();
		ksort($aExpected);
		$this->assertSame($aExpected, (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues());
		$this->assertSame([], (new ClassicConfigFile(file_get_contents($sConfig)))->GetKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testNonSensitiveExpressionsAndCommentsArePreservedWithoutExecution(): void
	{
		$sMarker = $this->sFixtureDir.'/must-not-exist';
		$sConfig = $this->WriteFile('config-itop.php', "<?php\n// Keep this comment\n\$MySettings = [\n'db_pwd' => 'p',\n'encryption_key' => 'k',\n'db_host' => 'h',\n'db_user' => 'u',\n'db_name' => 'n',\n'db_subname' => '',\n'app_root_url' => file_put_contents(".var_export($sMarker, true).", 'marker'),\n];\n");
		$oStore = $this->CreateStore('');
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$this->assertFileDoesNotExist($sMarker);
		$this->assertStringContainsString("// Keep this comment\n", file_get_contents($sConfig));
		$this->assertStringContainsString("'app_root_url' => file_put_contents(".var_export($sMarker, true).", 'marker')", file_get_contents($sConfig));
	}

	/** @since 3.2.5 N°10293 */
	public function testComputedSensitiveValueIsRefusedWithoutExecution(): void
	{
		$sMarker = $this->sFixtureDir.'/must-not-exist';
		$sConfig = $this->WriteFile('config-itop.php', "<?php\n\$MySettings = ['db_pwd' => file_put_contents(".var_export($sMarker, true).", 'marker'), 'encryption_key' => 'k'];\n");
		$oStore = $this->CreateStore('');
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertStringContainsString('db_pwd', implode("\n", $oReconciler->GetErrors()));
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
		$this->assertFileDoesNotExist($sMarker);
	}

	/** @since 3.2.5 N°10293 */
	public function testArrayMutationRequiresManualReconciliation(): void
	{
		$sConfig = "<?php\n\$MySettings = ['db_pwd' => 'first'];\n\$MySettings['db_pwd'] = 'second';\n";
		$this->expectException(ConfigException::class);
		$this->expectExceptionMessage('mutations or references');
		new ClassicConfigFile($sConfig);
	}

	/**
	 * @dataProvider GetChangedInputs
	 * @since 3.2.5 N°10293
	 */
	public function testChangedInputsPreventApplication(string $sInput): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k']);
		$oStore = $this->CreateStore('');
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$sPath = match ($sInput) {
			'classic' => $sConfig,
			'yaml' => $oStore->GetPath(),
			'local' => $oStore->GetLocalFilePath(),
		};
		file_put_contents($sPath, "\n# changed", FILE_APPEND);
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
	}

	/** @since 3.2.5 N°10293 */
	public static function GetChangedInputs(): array
	{
		return [['classic'], ['yaml'], ['local']];
	}

	/** @since 3.2.5 N°10293 */
	public function testIncorrectTypeBlocksEveryWrite(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'k']);
		$oStore = $this->CreateStore("db_pwd: [not, scalar]\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertContains('Incorrect parameter type: db_pwd', $oReconciler->GetErrors());
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleParametersWithIdenticalNamesAreHandledSeparately(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k'] + $this->GetDBSettings(), [
			'first-module' => ['token' => 'first'],
			'second-module' => ['token' => 'second'],
		]);
		$oStore = $this->CreateStore('', "+first-module.token\n+second-module.token\n");
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$aValues = (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues();
		$this->assertSame('first', $aValues['first-module.token']);
		$this->assertSame('second', $aValues['second-module.token']);
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleWithOnlySensitiveParametersIsNoLongerListed(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k'] + $this->GetDBSettings(), [
			'only-sensitive' => ['token' => 'first'],
			'mixed-module' => ['token' => 'second', 'other' => 'kept'],
		]);
		$oStore = $this->CreateStore('', "+only-sensitive.token\n+mixed-module.token\n");
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$sContent = file_get_contents($sConfig);
		$this->assertStringNotContainsString('only-sensitive', $sContent);
		$this->assertSame(['mixed-module.other'], array_values(array_filter((new ClassicConfigFile($sContent))->GetKeys(), static fn ($sKey) => str_contains($sKey, '-module.'))));
	}

	/** @since 3.2.5 N°10293 */
	public function testMovedCoreValuesKeepTheirExistingNormalization(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => '  p  ', 'encryption_key' => '  k  ', 'email_transport_smtp.port' => ' 25 '] + $this->GetDBSettings(), [
			'authent-ldap' => ['default_pwd' => '  module_pwd  '],
		]);
		$oStore = $this->CreateStore('', "+email_transport_smtp.port\n");
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$aValues = (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues();
		$this->assertSame('p', $aValues['db_pwd']);
		$this->assertSame('k', $aValues['encryption_key']);
		$this->assertSame(25, $aValues['email_transport_smtp.port']);
		$this->assertSame('  module_pwd  ', $aValues['authent-ldap.default_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testNeverSensitiveParameterIsMovedBackToTheConfigFile(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k'] + $this->GetDBSettings());
		$oStore = $this->CreateStore("access_mode: 2\n", "+access_mode\n");
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$this->assertArrayNotHasKey('access_mode', (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues());
		$this->assertStringContainsString("'access_mode' => 2", file_get_contents($sConfig));
	}

	/** @since 3.2.5 N°10293 */
	public function testUnsupportedSensitiveLegacyParametersAreNotMoved(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k']);
		$oStore = $this->CreateStore('', "+max_display_limit\n+unknown_setting\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertNotContains('Parameter cannot be routed to the sensitive store: max_display_limit', $oReconciler->GetErrors(), 'A never sensitive parameter is ignored');
		$this->assertContains('Parameter cannot be routed to the sensitive store: unknown_setting', $oReconciler->GetErrors());
	}

	/** @since 3.2.5 N°10293 */
	public function testMovingYamlToPhpCannotSilentlyTrimValues(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'k']);
		$oStore = $this->CreateStore("db_pwd: '  p  '\nencryption_key: k\n", "-db_pwd\n");
		$this->assertContains('Moving this parameter to PHP would trim its value; manual correction required: db_pwd', (new SensitiveConfigReconciler($sConfig, $oStore))->GetErrors());
	}

	/** @since 3.2.5 N°10293 */
	public function testExplicitConfirmationIsMandatory(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k']);
		$oStore = $this->CreateStore('');
		$this->expectException(ConfigException::class);
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('');
	}

	/** @since 3.2.5 N°10293 */
	public function testInvalidYamlIsReportedWithoutItsValues(): void
	{
		$sConfig = $this->WriteConfigFile([]);
		$oStore = $this->CreateStore("db_pwd: [WITNESS_SECRET\n");
		try {
			new SensitiveConfigReconciler($sConfig, $oStore);
			$this->fail('Expected a YAML parsing exception');
		} catch (ConfigException $e) {
			$this->assertStringContainsString('Invalid YAML', $e->getMessage());
			$this->assertStringNotContainsString('WITNESS', $e->getMessage());
		}
	}

	/** @since 3.2.5 N°10293 */
	private function AssertApplyRefusedWithoutChanges(SensitiveConfigReconciler $oReconciler, string $sConfig, SensitiveConfigStore $oStore): void
	{
		$sClassic = file_get_contents($sConfig);
		$sYaml = file_get_contents($oStore->GetPath());
		try {
			$oReconciler->Apply('APPLY');
			$this->fail('Expected the plan to be refused');
		} catch (ConfigException $e) {
			$this->assertSame($sClassic, file_get_contents($sConfig));
			$this->assertSame($sYaml, file_get_contents($oStore->GetPath()));
			$this->assertSame([], glob($this->sFixtureDir.'/*.backup-*'));
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testNewLocalFileRecordsTheLocationOfTheStore(): void
	{
		$sConfig = $this->WriteConfigFile(['app_icon_url' => 'https://example.com/icon.png']);
		$oStore = $this->CreateStore("db_host: h\ndb_name: n\ndb_subname: ''\ndb_user: u\ndb_pwd: p\nencryption_key: k\n");
		$sLocalPath = $oStore->GetLocalFilePath();
		@unlink($sLocalPath);
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore, ['app_icon_url']);
		$this->assertSame([], $oReconciler->GetErrors());
		$this->assertTrue($oReconciler->HasClassificationChanges());
		$oReconciler->Apply('APPLY', false);
		$sExpected = SensitiveParameters::CONFIG_PATH_KEY.'='.dirname($oStore->GetPath(), 2)."\n+app_icon_url\n";
		$this->assertSame($sExpected, file_get_contents($sLocalPath));
	}

	/** @since 3.2.5 N°10293 */
	public function testAddedParametersAreFormattedLikeTheSetupDoes(): void
	{
		$sTransactions = (new \Config(null, false))->RenderParameterForFile('db_core_transactions_enabled', true);
		$sOriginal = "<?php\n\$MySettings = array(\n\n\t// access_mode: Access mode\n\t//\tdefault: 3\n\t'access_mode' => 3,\n\n".$sTransactions."\n\t'zz_custom' => array (\n\t  'a' => 1,\n\t),\n);\n\n\$MyModuleSettings = array(\n\t'mod-a' => array (\n\t\t'x' => 1,\n\t),\n);\n";
		$oClassic = new ClassicConfigFile($sOriginal);
		$oClassic->Remove('db_core_transactions_enabled');
		$oClassic->Set('db_core_transactions_enabled', true);
		$this->assertSame($sOriginal, $oClassic->Render(), 'Back at its place, with its description, like the setup writes it');

		$oClassic = new ClassicConfigFile($sOriginal);
		$oClassic->Set('db_host', 'h');
		$oClassic->Set('mod-a.y', ['k' => 'v']);
		$oClassic->Set('mod-b.z', 2);
		$sRendered = $oClassic->Render();
		$this->assertStringContainsString("\n\t'db_core_transactions_enabled' => true,\n\n\t'db_host' => 'h',\n\n\t'zz_custom'", $sRendered, 'Sorted by name');
		$this->assertStringContainsString("\t\t'x' => 1,\n\t\t'y' => array (\n\t\t  'k' => 'v',\n\t\t),\n\t),\n\t'mod-b' => array (\n\t\t'z' => 2,\n\t),\n);\n", $sRendered);
		$this->assertSame('h', (new ClassicConfigFile($sRendered))->Get('db_host'));
	}
}
