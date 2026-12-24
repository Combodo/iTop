<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigDiagnostic;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\ItopTestCase;

require_once __DIR__.'/SensitiveConfigTestTrait.php';
require_once __DIR__.'/SensitiveConfigLocalFileTrait.php';

class SensitiveConfigDiagnosticTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;
	use SensitiveConfigLocalFileTrait;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->CreateFixtureDir();
	}

	protected function tearDown(): void
	{
		$this->RestoreInstanceLocalFile();
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	private function Diagnose(array $aSettings, array $aModuleSettings, ?string $sYaml, ?string $sLocal = null, array $aEnv = []): SensitiveConfigDiagnostic
	{
		$sConfigFile = $this->WriteConfigFile($aSettings, $aModuleSettings);
		$oDiagnostic = new SensitiveConfigDiagnostic($sConfigFile, $this->CreateStore($sYaml, $sLocal), null, $aEnv);
		$oDiagnostic->Run();

		return $oDiagnostic;
	}

	/**
	 * @return string[] "CODE key" entries
	 */
	private function Codes(SensitiveConfigDiagnostic $oDiagnostic): array
	{
		return array_map(fn ($a) => trim($a['code'].' '.$a['key']), $oDiagnostic->Run());
	}

	private function Plan(SensitiveConfigDiagnostic $oDiagnostic): array
	{
		return array_map(fn ($a) => $a['action'].' '.$a['key'], $oDiagnostic->GetPlan());
	}

	public function testMissingStore(): void
	{
		$oDiagnostic = $this->Diagnose(['db_pwd' => 'p', 'app_root_url' => 'u'], [], null);
		$this->assertSame(['E_STORE_MISSING', 'PLAINTEXT_SENSITIVE db_pwd'], $this->Codes($oDiagnostic));
		$this->assertTrue(SensitiveConfigDiagnostic::HasErrors($oDiagnostic->Run()));
	}

	public function testConsistentStore(): void
	{
		$oDiagnostic = $this->Diagnose(['app_root_url' => 'u'], [], $this->GetDBYaml()."db_pwd: p\nencryption_key: k\n");
		$aFindings = $oDiagnostic->Run();
		$this->assertFalse(SensitiveConfigDiagnostic::HasErrors($aFindings), json_encode($aFindings));
		$this->assertSame([], $oDiagnostic->GetPlan());
	}

	public function testMissing(): void
	{
		$oDiagnostic = $this->Diagnose(['app_root_url' => 'u'], [], "encryption_key: k\n");
		$this->assertContains('E_MISSING db_pwd', $this->Codes($oDiagnostic));
		$this->assertTrue(SensitiveConfigDiagnostic::HasErrors($oDiagnostic->Run()));
	}

	public function testMissingEncryptionKey(): void
	{
		$this->assertContains('E_MISSING encryption_key', $this->Codes($this->Diagnose([], [], "db_pwd: p\n")));
	}

	public function testDuplicateSameValueIsDeduped(): void
	{
		$oDiagnostic = $this->Diagnose(['db_pwd' => 'p'], [], "db_pwd: p\nencryption_key: k\n");
		$this->assertContains('W_DUPLICATE db_pwd', $this->Codes($oDiagnostic));
		$this->assertSame(['DEDUPE db_pwd'], $this->Plan($oDiagnostic));
	}

	public function testDuplicateDifferentValueIsAConflict(): void
	{
		$oDiagnostic = $this->Diagnose(['db_pwd' => 'other'], [], "db_pwd: p\nencryption_key: k\n");
		$this->assertContains('W_DUPLICATE db_pwd', $this->Codes($oDiagnostic));
		$this->assertSame(['CONFLICT db_pwd'], $this->Plan($oDiagnostic));
	}

	public function testMisplaced(): void
	{
		$oDiagnostic = $this->Diagnose([], ['authent-ldap' => ['default_pwd' => 'x']], "db_pwd: p\nencryption_key: k\n");
		$this->assertContains('W_MISPLACED authent-ldap.default_pwd', $this->Codes($oDiagnostic));
		$this->assertSame(['MOVE authent-ldap.default_pwd'], $this->Plan($oDiagnostic));
	}

	/** @since 3.2.5 N°10293 */
	public function testGetMisplacedParameters(): void
	{
		$oDiagnostic = $this->Diagnose(['db_host' => 'h', 'db_pwd' => 'file'], ['authent-ldap' => ['default_pwd' => 'x']], "db_pwd: p\nencryption_key: k\n");
		$this->assertSame(['authent-ldap.default_pwd', 'db_host'], $this->Sorted($oDiagnostic->GetMisplacedParameters()));
	}

	/** @since 3.2.5 N°10293 */
	public function testGetMisplacedParametersWithoutStore(): void
	{
		$oDiagnostic = $this->Diagnose(['db_host' => 'h'], [], null);
		$this->assertSame([], $oDiagnostic->GetMisplacedParameters());
	}

	private function Sorted(array $aValues): array
	{
		sort($aValues);

		return $aValues;
	}

	public function testOrphanAndUnknown(): void
	{
		$aCodes = $this->Codes($this->Diagnose([], [], "db_pwd: p\nencryption_key: k\napp_root_url: u\ndbpwd: typo\n"));
		$this->assertContains('W_ORPHAN app_root_url', $aCodes);
		$this->assertNotContains('W_UNKNOWN app_root_url', $aCodes);
		$this->assertContains('W_UNKNOWN dbpwd', $aCodes);
	}

	public function testDeclassifiedAndLocalSyntax(): void
	{
		$aCodes = $this->Codes($this->Diagnose(['encryption_key' => 'k'], [], "db_pwd: p\n", "-encryption_key\nbad line\n"));
		$this->assertContains('I_DECLASSIFIED encryption_key', $aCodes);
		$this->assertContains('W_LOCAL_SYNTAX line 2', $aCodes);
		$this->assertNotContains('E_MISSING encryption_key', $aCodes);
	}

	public function testType(): void
	{
		$this->assertContains('W_TYPE db_pwd', $this->Codes($this->Diagnose([], [], "db_pwd: [a, b]\nencryption_key: k\n")));
	}

	public function testPlaceholderDisabled(): void
	{
		$sYaml = "db_pwd: '%env(ITOP_DB_PASSWORD)%'\nencryption_key: k\n";
		$this->assertContains('W_PLACEHOLDER_DISABLED db_pwd', $this->Codes($this->Diagnose([], [], $sYaml)));
		$this->assertNotContains('W_PLACEHOLDER_DISABLED db_pwd', $this->Codes($this->Diagnose([], [], $sYaml, null, ['ITOP_CONFIG_PLACEHOLDERS' => 1])));
	}

	public function testInvalidStore(): void
	{
		$oDiagnostic = $this->Diagnose([], [], "db_pwd: 'WITNESS_SECRET_42\n : [\n");
		$aFindings = $oDiagnostic->Run();
		$this->assertSame('E_STORE_INVALID', $aFindings[count($aFindings) - 1]['code']);
		$this->assertTrue(SensitiveConfigDiagnostic::HasErrors($aFindings));
		$this->assertStringNotContainsString('WITNESS_SECRET_42', json_encode($aFindings));
	}

	public function testPermissions(): void
	{
		$sYaml = "db_pwd: p\nencryption_key: k\n";
		$oStore = $this->CreateStore($sYaml);
		chmod($oStore->GetPath(), 0644);
		$aCodes = array_column((new SensitiveConfigDiagnostic($this->WriteConfigFile([], []), $oStore))->Run(), 'code');
		$this->assertContains('W_PERMS_WRITABLE', $aCodes);
		$this->assertContains('W_PERMS_WORLD_READABLE', $aCodes);
		$this->assertStringContainsString('chmod 0440', SensitiveConfigDiagnostic::GetRemediationCommand('/x', 'Linux'));
		$this->assertStringContainsString('icacls', SensitiveConfigDiagnostic::GetRemediationCommand('C:\\x', 'Windows'));
		$this->assertSame('icacls "C:\\x & calc" /inheritance:r /grant:r "SYSTEM:F" "Administrators:F" "IIS_IUSRS:R"', SensitiveConfigDiagnostic::GetRemediationCommand('C:\\x" & calc"', 'Windows'), 'The path cannot end the quoting');
	}

	public function testNoValueInOutput(): void
	{
		$oDiagnostic = $this->Diagnose(
			['db_pwd' => 'WITNESS_FILE_1', 'encryption_key' => 'WITNESS_FILE_2'],
			['authent-ldap' => ['default_pwd' => 'WITNESS_FILE_3']],
			"db_pwd: WITNESS_YAML_1\nother.key: WITNESS_YAML_2\nbad: [WITNESS_YAML_3]\n"
		);
		$sOutput = json_encode([$oDiagnostic->Run(), $oDiagnostic->GetPlan()]);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
	}

	/** @since 3.2.5 N°10293 */
	public function testCliIsReadOnlyAndExitCodes(): void
	{
		$sScript = APPROOT.'setup/validate-sensitive-config.php';
		exec(PHP_BINARY.' '.escapeshellarg($sScript).' --check --fix 2>&1', $aOutput, $iCode);
		$this->assertSame(2, $iCode);
		exec(PHP_BINARY.' '.escapeshellarg($sScript).' --help 2>&1', $aOutput, $iCode);
		$this->assertSame(0, $iCode);
		exec(PHP_BINARY.' '.escapeshellarg($sScript).' --env=../x 2>&1', $aOutput, $iCode);
		$this->assertSame(2, $iCode);
	}

	public function testCliOnFixture(): void
	{
		$sRoot = $this->sFixtureDir.'/root';
		mkdir($sRoot.'/sensitivetest', 0700, true);
		file_put_contents($sRoot.'/sensitivetest/sensitive-config-itop.yml', "db_pwd: WITNESS_YAML\n");
		$sConfDir = APPCONF.'sensitivetest';
		$bCreated = !is_dir($sConfDir) && mkdir($sConfDir);
		if (!$bCreated) {
			$this->markTestSkipped("$sConfDir already exists");
		}
		try {
			file_put_contents($sConfDir.'/config-itop.php', "<?php\n\$MySettings = array('db_pwd' => 'WITNESS_FILE', 'encryption_key' => 'WITNESS_KEY');\n\$MyModuleSettings = array();\n\$MyModules = array();\n");
			$this->SetInstanceSensitiveConfigPath($sRoot);
			$sCmd = PHP_BINARY.' '.escapeshellarg(APPROOT.'setup/validate-sensitive-config.php').' --check --env=sensitivetest 2>&1';
			exec($sCmd, $aOutput, $iCode);
		} finally {
			@unlink($sConfDir.'/config-itop.php');
			@rmdir($sConfDir);
		}
		$sOutput = implode("\n", $aOutput);
		// Note: the CLI reads the instance-wide data/sensitive.parameters.env.local, so only baseline-independent findings are asserted
		$this->assertStringContainsString('[INFO] STATUS: environment=sensitivetest', $sOutput);
		$this->assertStringContainsString('[WARNING] W_DUPLICATE db_pwd', $sOutput);
		$this->assertStringContainsString('[WARNING] W_PERMS_WRITABLE', $sOutput);
		$this->assertStringContainsString('[PLAN] CONFLICT db_pwd', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
	}

	// Keys inside the value of a module setting ("<module>.<setting>[<key>]"), see SensitiveId

	/** @since 3.2.5 N°10293 */
	public function testKeysInsideAValue(): void
	{
		$aModuleSettings = [
			'test-nested' => [
				'settings' => ['api_key' => 'file_api', 'url' => 'u'],
				'providers' => [
					'Google' => ['keys' => ['id' => 'i', 'secret' => 'same']],
					'Keycloak' => ['keys' => ['secret' => 'file_keycloak']],
					'NoKeys' => ['enabled' => true],
				],
			],
		];
		$oDiagnostic = $this->Diagnose(
			['db_pwd' => 'p'],
			$aModuleSettings,
			$this->GetDBYaml()."db_pwd: p\nencryption_key: k\n"
			."test-nested.providers[Google][keys][secret]: same\n"
			."test-nested.providers[Absent][keys][secret]: x\n"
			."test-nested.settings[url]: not_sensitive\n"
			."test-nested.settings[api_key][sub]: covered\n",
			"+test-nested.settings[api_key]\n+test-nested.providers[*][keys][secret]\n"
		);
		$aCodes = $this->Codes($oDiagnostic);
		$this->assertContains('W_MISPLACED test-nested.settings[api_key]', $aCodes);
		$this->assertContains('W_MISPLACED test-nested.providers[Keycloak][keys][secret]', $aCodes);
		$this->assertContains('W_DUPLICATE test-nested.providers[Google][keys][secret]', $aCodes);
		$this->assertNotContains('W_ORPHAN test-nested.providers[Absent][keys][secret]', $aCodes, 'Matched by the wildcard');
		$this->assertContains('W_ORPHAN test-nested.settings[url]', $aCodes);
		$this->assertContains('W_ORPHAN test-nested.settings[api_key][sub]', $aCodes, 'Inside a value managed as a whole: ignored');
		$this->assertNotContains('W_UNKNOWN test-nested.settings[url]', $aCodes);
		$this->assertSame([
			'MOVE test-nested.providers[Keycloak][keys][secret]',
			'MOVE test-nested.settings[api_key]',
			'DEDUPE test-nested.providers[Google][keys][secret]',
		], $this->SortedNestedPlan($oDiagnostic));
		$this->assertStringNotContainsString('file_', serialize($oDiagnostic->Run()), 'Names only');

		$oDiagnostic = new SensitiveConfigDiagnostic($this->WriteConfigFile(['db_pwd' => 'p'], $aModuleSettings), $this->CreateStore($this->GetDBYaml()."db_pwd: p\nencryption_key: k\n", "+test-nested.settings[api_key]\n+test-nested.providers[*][keys][secret]\n"));
		$this->assertSame([
			'test-nested.providers[Google][keys][secret]',
			'test-nested.providers[Keycloak][keys][secret]',
			'test-nested.settings[api_key]',
		], array_values(array_filter($oDiagnostic->GetMisplacedParameters(), static fn ($s) => str_starts_with($s, 'test-nested'))));
	}

	/**
	 * @return string[] plan of the test module, moves first
	 */
	private function SortedNestedPlan(SensitiveConfigDiagnostic $oDiagnostic): array
	{
		$aPlan = array_values(array_filter($this->Plan($oDiagnostic), static fn ($s) => str_contains($s, 'test-nested')));
		usort($aPlan, static fn ($a, $b) => [!str_starts_with($a, 'MOVE'), $a] <=> [!str_starts_with($b, 'MOVE'), $b]);

		return $aPlan;
	}

	/** @since 3.2.5 N°10293 */
	public function testInvalidIdentifiersInTheStoreAreUnknown(): void
	{
		$aCodes = $this->Codes($this->Diagnose(['db_pwd' => 'p'], [], $this->GetDBYaml()."db_pwd: p\nencryption_key: k\nm.s[*]: x\nm.s[a: x\ndb_pwd[a]: x\n"));
		$this->assertContains('W_UNKNOWN m.s[*]', $aCodes);
		$this->assertContains('W_UNKNOWN m.s[a', $aCodes);
		$this->assertContains('W_UNKNOWN db_pwd[a]', $aCodes);
	}

	/** @since 3.2.5 N°10293 */
	public function testMissingStoreListsTheKeysInsideAValueDeclaredByModules(): void
	{
		// Settings declared as sensitive by the installed modules, as recorded by the setup
		(new SensitiveParameters(['test-nested.providers[*][keys][secret]']))->WriteMaterializedFile($this->sFixtureDir.'/'.SensitiveParameters::MATERIALIZED_FILE_NAME, null);
		$aCodes = $this->Codes($this->Diagnose(['db_pwd' => 'p'], ['test-nested' => ['providers' => ['Google' => ['keys' => ['id' => 'i', 'secret' => 's']], 'NoKeys' => []]]], null));
		$this->assertContains('PLAINTEXT_SENSITIVE test-nested.providers[Google][keys][secret]', $aCodes);
		$this->assertCount(1, array_filter($aCodes, static fn ($s) => str_contains($s, 'test-nested')));
	}
}
