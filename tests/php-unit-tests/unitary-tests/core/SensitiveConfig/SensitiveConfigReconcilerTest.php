<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\ClassicConfigFile;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigReconciler;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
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
	public function testMovedCoreValuesKeepTheirExistingNormalization(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => '  p  ', 'encryption_key' => '  k  ', 'access_mode' => ' 1 '] + $this->GetDBSettings(), [
			'authent-ldap' => ['default_pwd' => '  module_pwd  '],
		]);
		$oStore = $this->CreateStore('', "+access_mode\n");
		(new SensitiveConfigReconciler($sConfig, $oStore))->Apply('APPLY');
		$aValues = (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues();
		$this->assertSame('p', $aValues['db_pwd']);
		$this->assertSame('k', $aValues['encryption_key']);
		$this->assertSame(1, $aValues['access_mode']);
		$this->assertSame('  module_pwd  ', $aValues['authent-ldap.default_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testUnsupportedSensitiveLegacyParametersAreNotMoved(): void
	{
		$sConfig = $this->WriteConfigFile(['db_pwd' => 'p', 'encryption_key' => 'k', 'max_display_limit' => 42]);
		$oStore = $this->CreateStore('', "+max_display_limit\n");
		$this->assertContains('Parameter cannot be routed to the sensitive store: max_display_limit', (new SensitiveConfigReconciler($sConfig, $oStore))->GetErrors());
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

	// Keys inside the value of a module setting ("<module>.<setting>[<key>]"), see SensitiveId

	private const NESTED_LOCAL = "+test-nested.settings[api_key]\n+test-nested.providers[*][keys][secret]\n";

	/** @return array<string, array<string, mixed>> */
	private function GetNestedModuleSettings(): array
	{
		return [
			'test-nested' => [
				'settings' => ['api_key' => 'file_api', 'url' => 'https://nested.example.com'],
				'providers' => [
					'Google' => ['keys' => ['id' => 'google_id', 'secret' => 'file_google'], 'enabled' => true],
					'Keycloak' => ['keys' => ['secret' => 'file_keycloak']],
					'NoKeys' => ['enabled' => false],
				],
			],
			'only-secret' => ['settings' => ['api_key' => 'only_api']],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testKeysInsideValuesMoveToTheStore(): void
	{
		$sConfig = $this->WriteConfigFile([], $this->GetNestedModuleSettings());
		$oStore = $this->CreateStore($this->GetDBYaml()."db_pwd: p\nencryption_key: k\n", self::NESTED_LOCAL."+only-secret.settings[api_key]\n");
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$this->assertSame([
			'only-secret.settings[api_key]',
			'test-nested.providers[Google][keys][secret]',
			'test-nested.providers[Keycloak][keys][secret]',
			'test-nested.settings[api_key]',
		], array_column($oReconciler->GetPlan(), 'key'), 'Concrete names, the wildcard being expanded on the config file');
		$this->assertSame(['yaml'], array_values(array_unique(array_column($oReconciler->GetPlan(), 'target'))));

		$oReconciler->Apply('APPLY', false);
		$sContent = file_get_contents($sConfig);
		foreach (['file_api', 'file_google', 'file_keycloak', 'only_api'] as $sSecret) {
			$this->assertStringNotContainsString($sSecret, $sContent);
		}
		$aYaml = (new SensitiveConfigStore($oStore->GetPath()))->GetRawValues();
		$this->assertSame('file_api', $aYaml['test-nested.settings[api_key]']);
		$this->assertSame('file_google', $aYaml['test-nested.providers[Google][keys][secret]']);
		$this->assertSame('file_keycloak', $aYaml['test-nested.providers[Keycloak][keys][secret]']);
		$this->assertSame('only_api', $aYaml['only-secret.settings[api_key]']);

		$oClassic = new ClassicConfigFile($sContent);
		$this->assertSame(['url' => 'https://nested.example.com'], $oClassic->Get('test-nested.settings'));
		$this->assertSame([
			'Google' => ['keys' => ['id' => 'google_id'], 'enabled' => true],
			'NoKeys' => ['enabled' => false],
		], $oClassic->Get('test-nested.providers'), 'The arrays emptied by the move are removed');
		$this->assertNotContains('only-secret.settings', $oClassic->GetKeys(), 'Setting emptied by the move');

		$oAgain = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oAgain->GetPlan(), 'Nothing left to move');
		$this->assertSame([], $oAgain->GetErrors());
	}

	/** @since 3.2.5 N°10293 */
	public function testKeysInsideValuesInBothFilesAreDeduplicatedOrInConflict(): void
	{
		$sConfig = $this->WriteConfigFile([], $this->GetNestedModuleSettings());
		$oStore = $this->CreateStore(
			$this->GetDBYaml()."db_pwd: p\nencryption_key: k\ntest-nested.settings[api_key]: file_api\ntest-nested.providers[Google][keys][secret]: other_google\n",
			self::NESTED_LOCAL
		);
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame(['test-nested.providers[Google][keys][secret]'], array_keys($oReconciler->GetConflicts()));
		$this->assertStringNotContainsString('other_google', serialize($oReconciler->GetConflicts()), 'Fingerprints only');
		$this->assertContains(
			['action' => 'DEDUPE', 'key' => 'test-nested.settings[api_key]', 'target' => 'yaml'],
			$oReconciler->GetPlan()
		);
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
	}

	/** @since 3.2.5 N°10293 */
	public function testDeclassifiedKeysInsideValuesMoveBackIntoTheirSetting(): void
	{
		$sConfig = $this->WriteFile('config-itop.php', <<<'PHP'
<?php
// Keep this comment
$MySettings = array(
	'app_root_url' => 'http://localhost/',
);
$MyModuleSettings = array(
	'test-nested' => array (
		'providers' => array (
			'Google' => array (
				'keys' => array (
					'id' => 'google_id',
				),
				'enabled' => true,
			),
			'Inline' => array('enabled' => false),
		),
		'level' => 3,
	),
);
PHP);
		$oStore = $this->CreateStore(
			$this->GetDBYaml()."db_pwd: p\nencryption_key: k\n"
			."test-nested.providers[Google][keys][secret]: yaml_google\n"
			."test-nested.providers[Inline][keys][secret]: yaml_inline\n"
			."test-nested.providers[New][keys][secret]: yaml_new\n"
			."test-nested.settings[api_key]: yaml_api\n"
			."other-module.settings[list][0]: yaml_first\n",
			"-test-nested.providers[*][keys][secret]\n-test-nested.settings[api_key]\n-other-module.settings[list][0]\n"
		);
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$this->assertSame(['classic'], array_values(array_unique(array_column($oReconciler->GetPlan(), 'target'))));
		$oReconciler->Apply('APPLY', false);

		$sContent = file_get_contents($sConfig);
		$this->assertStringContainsString("// Keep this comment\n", $sContent);
		$oClassic = new ClassicConfigFile($sContent);
		$this->assertSame([
			'Google' => ['keys' => ['id' => 'google_id', 'secret' => 'yaml_google'], 'enabled' => true],
			'Inline' => ['enabled' => false, 'keys' => ['secret' => 'yaml_inline']],
			'New' => ['keys' => ['secret' => 'yaml_new']],
		], $oClassic->Get('test-nested.providers'));
		$this->assertSame(['api_key' => 'yaml_api'], $oClassic->Get('test-nested.settings'));
		$this->assertSame(3, $oClassic->Get('test-nested.level'));
		$this->assertSame(['list' => ['yaml_first']], $oClassic->Get('other-module.settings'));
		$this->assertSame(['db_host', 'db_name', 'db_pwd', 'db_subname', 'db_user', 'encryption_key'], array_keys((new SensitiveConfigStore($oStore->GetPath()))->GetRawValues()), 'Declassified keys removed from the sensitive configuration file');

		// The file is still valid PHP with the same values
		$MyModuleSettings = [];
		include $sConfig;
		$this->assertSame('yaml_google', $MyModuleSettings['test-nested']['providers']['Google']['keys']['secret']);
	}

	/** @since 3.2.5 N°10293 */
	public function testComputedValueContainingASensitiveKeyIsRefusedWithoutExecution(): void
	{
		$sMarker = $this->sFixtureDir.'/must-not-exist';
		$sConfig = $this->WriteFile('config-itop.php', "<?php\n\$MySettings = [];\n"
			."\$MyModuleSettings = ['test-nested' => ['settings' => ['api_key' => file_put_contents(".var_export($sMarker, true).", 'marker'), 'url' => 'u']]];\n");
		$oStore = $this->CreateStore($this->GetDBYaml()."db_pwd: p\nencryption_key: k\n", self::NESTED_LOCAL);
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertStringContainsString('Computed parameter', implode("\n", $oReconciler->GetErrors()));
		$this->AssertApplyRefusedWithoutChanges($oReconciler, $sConfig, $oStore);
		$this->assertFileDoesNotExist($sMarker);
	}

	/** @since 3.2.5 N°10293 */
	public function testKeyInsideAValueThatIsNotAnArrayIsIgnored(): void
	{
		$sConfig = $this->WriteConfigFile([], ['test-nested' => ['settings' => 'not an array', 'providers' => 'neither']]);
		$oStore = $this->CreateStore($this->GetDBYaml()."db_pwd: p\nencryption_key: k\n", self::NESTED_LOCAL);
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$this->assertSame([], $oReconciler->GetPlan());
	}

	/**
	 * @since 3.2.5 N°10293
	 * @dataProvider KeysThatCannotBeRoutedProvider
	 */
	public function testKeysInsideValuesThatCannotBeRouted(string $sYaml, string $sLocal): void
	{
		$sConfig = $this->WriteConfigFile([]);
		$oStore = $this->CreateStore($this->GetDBYaml()."db_pwd: p\nencryption_key: k\n".$sYaml, $sLocal);
		$this->assertStringContainsString('cannot be routed', implode("\n", (new SensitiveConfigReconciler($sConfig, $oStore))->GetErrors()));
	}

	public static function KeysThatCannotBeRoutedProvider(): array
	{
		return [
			'key inside a core parameter' => ["db_pwd[a]: x\n", "+db_pwd[a]\n"],
			'key inside the encryption key' => ["encryption_key[a]: x\n", ''],
			'wildcard in the sensitive configuration file' => ["test-nested.providers[*][keys][secret]: x\n", self::NESTED_LOCAL],
		];
	}
}
