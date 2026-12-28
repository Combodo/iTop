<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\SystemInformation\Service\SysInfoConfig;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

class SensitiveParametersTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	private const BASELINE = [
		'apc_cache.enabled',
		'apc_cache.query_ttl',
		'apc_cache_emulation.max_entries',
		'authent-ldap.default_pwd',
		'combodo-saml.privatekey',
		'combodo-saml.x509cert',
		'db_host',
		'db_name',
		'db_pwd',
		'db_subname',
		'db_tls.ca',
		'db_tls.enabled',
		'db_user',
		'email_transport_smtp.allow_self_signed',
		'email_transport_smtp.password',
		'email_transport_smtp.verify_peer',
		'encryption_key',
		'php_path',
	];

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

	private function GetCoreKeys(): array
	{
		return (new Config(null, false))->GetCoreSensitiveKeys();
	}

	public function testBaselineWithoutLocalFile(): void
	{
		$oParameters = SensitiveParameters::FromLocalFile($this->GetCoreKeys(), $this->sFixtureDir.'/missing.local');
		$this->assertSame(self::BASELINE, $oParameters->GetEffective());
		$this->assertSame(self::BASELINE, $oParameters->GetBaseline());
	}

	public function testLocalAdditionsAndRemovals(): void
	{
		$oParameters = new SensitiveParameters($this->GetCoreKeys(), "# comment\n\n+my_custom_module.api_key\nother_mod.token\n-db_tls.enabled\n-email_transport_smtp.password\n");
		$aExpected = array_values(array_diff(array_merge(self::BASELINE, ['my_custom_module.api_key', 'other_mod.token']), ['db_tls.enabled', 'email_transport_smtp.password']));
		sort($aExpected);
		$this->assertSame($aExpected, $oParameters->GetEffective());
		$this->assertFalse($oParameters->IsSensitive('db_tls.enabled'));
		$this->assertSame(['db_tls.enabled', 'email_transport_smtp.password'], $oParameters->GetRemoved());
		$this->assertSame([], $oParameters->GetInvalidLines());
	}

	public function testExtractModuleDeclaredKeys(): void
	{
		$aModuleInfo = [
			'settings' => ['api_key' => '', 'url' => '', 'secret' => ''],
			'settings_definitions' => [
				'api_key' => ['sensitive' => true],
				'url' => ['sensitive' => false],
				'secret' => ['description' => 'no flag'],
				'token' => ['sensitive' => true], // declared without default
				'not valid!' => ['sensitive' => true],
				'truthy' => ['sensitive' => 1],
				42 => ['sensitive' => true],
				'flat' => true,
			],
		];
		$this->assertSame(['my-module.api_key', 'my-module.token'], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', $aModuleInfo));
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my.module', $aModuleInfo), 'A module name with a dot cannot be split back');
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', ['settings' => ['api_key' => '']]));
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', ['settings_definitions' => 'api_key']));
	}

	public function testRemovalWinsOverAddition(): void
	{
		$oParameters = new SensitiveParameters($this->GetCoreKeys(), "-foo.bar\n+foo.bar\n");
		$this->assertFalse($oParameters->IsSensitive('foo.bar'));
	}

	public function testInvalidLinesAreReported(): void
	{
		$oParameters = new SensitiveParameters($this->GetCoreKeys(), "+\n- \ndb pwd\n\$x\n# ok\n+good.one\n");
		$this->assertSame([1 => '+', 2 => '- ', 3 => 'db pwd', 4 => '$x'], $oParameters->GetInvalidLines());
		$this->assertTrue($oParameters->IsSensitive('good.one'));
		$this->assertSame(self::BASELINE, array_values(array_diff($oParameters->GetEffective(), ['good.one'])));
	}

	public function testSysInfoExclusionListIsPartOfTheBaseline(): void
	{
		$aExclusionList = class_exists(SysInfoConfig::class)
			? SysInfoConfig::EXCLUSION_LIST
			: ['db_pwd', 'default_pwd', 'email_transport_smtp.password', 'encryption_key', 'x509cert', 'privatekey'];
		$aBaseline = (new SensitiveParameters($this->GetCoreKeys()))->GetBaseline();
		foreach ($aExclusionList as $sKey) {
			$bFound = in_array($sKey, $aBaseline, true) || count(preg_grep('/\.'.preg_quote($sKey, '/').'$/', $aBaseline)) > 0;
			$this->assertTrue($bFound, "$sKey must be part of the baseline");
		}
	}

	public function testWriteMaterializedFileOverwrites(): void
	{
		$sPath = $this->WriteFile('sensitive.parameters.env', "old content\n+hand.edit\n");
		$oParameters = new SensitiveParameters($this->GetCoreKeys(), "+my.custom\n");
		$this->assertTrue($oParameters->WriteMaterializedFile($sPath, '/etc/itop/production/sensitive-config-itop.yml'));
		$sContent = file_get_contents($sPath);
		$this->assertStringStartsWith(SensitiveParameters::MATERIALIZED_HEADER."\n#", $sContent);
		$this->assertStringContainsString("\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n# Sensitive configuration file: /etc/itop/production/sensitive-config-itop.yml\n", $sContent);
		$aModuleKeys = ['authent-ldap.default_pwd', 'combodo-saml.privatekey', 'combodo-saml.x509cert'];
		$aCoreKeys = array_values(array_diff(self::BASELINE, $aModuleKeys));
		$this->assertStringEndsWith("\n".implode("\n", $aCoreKeys)."\n# Settings of the modules\n".implode("\n", $aModuleKeys)."\n", $sContent);
		$this->assertStringNotContainsString('hand.edit', $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testReadMaterializedBaseline(): void
	{
		$this->assertNull(SensitiveParameters::ReadMaterializedBaseline($this->sFixtureDir.'/missing.env'));
		$oParameters = new SensitiveParameters($this->GetCoreKeys());
		$sPath = $this->sFixtureDir.'/sensitive.parameters.env';
		$oParameters->WriteMaterializedFile($sPath, '/etc/itop/production/sensitive-config-itop.yml');
		$this->assertSame(self::BASELINE, SensitiveParameters::ReadMaterializedBaseline($sPath));
	}

	/** @since 3.2.5 N°10293 */
	public function testWriteMaterializedFileWithDefaultLocation(): void
	{
		// No .local file: the default location is written as well
		$sPath = $this->sFixtureDir.'/sensitive.parameters.env';
		$sStorePath = APPCONF.'production/sensitive-config-itop.yml';
		$this->assertTrue((new SensitiveParameters($this->GetCoreKeys()))->WriteMaterializedFile($sPath, $sStorePath));
		$sContent = file_get_contents($sPath);
		$this->assertStringContainsString("\nITOP_SENSITIVE_CONFIG_PATH=".rtrim(APPCONF, '/')."\n# Sensitive configuration file: $sStorePath\n", $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testConfigPathInLocalFile(): void
	{
		$this->assertNull((new SensitiveParameters($this->GetCoreKeys(), "+my.custom\n"))->GetConfigPath());
		$this->assertNull((new SensitiveParameters($this->GetCoreKeys(), "ITOP_SENSITIVE_CONFIG_PATH=\n"))->GetConfigPath());
		foreach (["ITOP_SENSITIVE_CONFIG_PATH=/etc/itop", " ITOP_SENSITIVE_CONFIG_PATH = '/etc/itop' ", 'ITOP_SENSITIVE_CONFIG_PATH="/etc/itop"'] as $sLine) {
			$oParameters = new SensitiveParameters($this->GetCoreKeys(), "+my.custom\n$sLine\n-db_pwd\n");
			$this->assertSame('/etc/itop', $oParameters->GetConfigPath(), $sLine);
			$this->assertSame([], $oParameters->GetInvalidLines(), $sLine);
			$this->assertSame(['my.custom'], $oParameters->GetAdded());
			$this->assertSame(['db_pwd'], $oParameters->GetRemoved());
		}
		// Only this key is accepted as an assignment
		$this->assertSame([1 => 'OTHER_VAR=/etc/itop'], (new SensitiveParameters($this->GetCoreKeys(), "OTHER_VAR=/etc/itop\n"))->GetInvalidLines());
	}

	/** @since 3.2.5 N°10293 */
	public function testWriteLocalFileKeepsTheOtherLinesAndReplacesItsKey(): void
	{
		$sFile = $this->sFixtureDir.'/sensitive.parameters.env.local';
		file_put_contents($sFile, "+my.custom\nITOP_SENSITIVE_CONFIG_PATH=/old\n-db_pwd\n");

		SensitiveParameters::WriteLocalFile('/etc/itop', $sFile);

		$oParameters = SensitiveParameters::FromLocalFile($this->GetCoreKeys(), $sFile);
		$this->assertSame('/etc/itop', $oParameters->GetConfigPath());
		$this->assertSame(['my.custom'], $oParameters->GetAdded());
		$this->assertSame(['db_pwd'], $oParameters->GetRemoved());
		$this->assertSame([], $oParameters->GetInvalidLines());
		$this->assertStringNotContainsString('/old', file_get_contents($sFile));

		// The default location is not recorded
		SensitiveParameters::WriteLocalFile(null, $sFile);
		$oParameters = SensitiveParameters::FromLocalFile($this->GetCoreKeys(), $sFile);
		$this->assertNull($oParameters->GetConfigPath());
		$this->assertSame(['my.custom'], $oParameters->GetAdded());
	}

	/** @since 3.2.5 N°10293 */
	public function testBuildLocalContentKeepsTheFileMinimal(): void
	{
		$oParameters = new SensitiveParameters(['db_pwd'], "# comment\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n-db_pwd\n+old_param\n");
		$sContent = $oParameters->BuildLocalContent(
			"# comment\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n-db_pwd\n+old_param\n",
			['db_pwd', 'new_param'],
			['old_param', 'other_param']
		);
		// db_pwd is in the baseline: the removal is cancelled and nothing is added; other_param is not in the baseline: nothing to write
		$this->assertSame("# comment\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n+new_param\n", $sContent);
		$this->assertSame('-db_pwd'."\n", $oParameters->BuildLocalContent(null, [], ['db_pwd']));
		$this->assertSame('', $oParameters->BuildLocalContent("+x\n", [], ['x']));
	}

	/** @since 3.2.5 N°10293 */
	public function testBuildLocalContentRejectsInvalidRequests(): void
	{
		$oParameters = new SensitiveParameters([]);
		$this->expectException(\ConfigException::class);
		$oParameters->BuildLocalContent(null, ['bad name'], []);
	}

	// Keys inside the value of a module setting ("<module>.<setting>[<key>]"), see SensitiveId

	/** @since 3.2.5 N°10293 */
	public function testLocalLinesWithKeysInsideAValue(): void
	{
		$oParameters = new SensitiveParameters(['db_pwd'], "+m.s[api_key]\n+m.providers[*][keys][secret]\n-m.t[a]\n+m.s[\n+m.s[a b]\n+m.s[]\n");
		$this->assertSame(['m.s[api_key]', 'm.providers[*][keys][secret]'], $oParameters->GetAdded());
		$this->assertSame(['m.t[a]'], $oParameters->GetRemoved());
		$this->assertSame([4 => '+m.s[', 5 => '+m.s[a b]', 6 => '+m.s[]'], $oParameters->GetInvalidLines());
	}

	/** @since 3.2.5 N°10293 */
	public function testIsSensitiveCoversTheKeysInsideASensitiveValue(): void
	{
		$oParameters = new SensitiveParameters(['db_pwd', 'm.whole'], "+m.s[api_key]\n+m.providers[*][keys][secret]\n");
		$this->assertTrue($oParameters->IsSensitive('m.s[api_key]'));
		$this->assertTrue($oParameters->IsSensitive('m.s[api_key][nested]'));
		$this->assertTrue($oParameters->IsSensitive('m.providers[Google][keys][secret]'));
		$this->assertTrue($oParameters->IsSensitive('m.providers[*][keys][secret]'));
		$this->assertTrue($oParameters->IsSensitive('m.whole[any][key]'), 'Inside a sensitive setting');
		$this->assertFalse($oParameters->IsSensitive('m.s'));
		$this->assertFalse($oParameters->IsSensitive('m.s[url]'));
		$this->assertFalse($oParameters->IsSensitive('m.providers[Google][keys]'));
		$this->assertFalse($oParameters->IsSensitive('m.providers[Google][keys][id]'));
		$this->assertTrue($oParameters->IsSensitive('db_pwd[a]'), 'Inside a sensitive value (Config refuses such an identifier anyway)');
	}

	/** @since 3.2.5 N°10293 */
	public function testRemovedKeyInsideAValue(): void
	{
		$oParameters = new SensitiveParameters(['m.providers[*][keys][secret]', 'm.s[api_key]'], "-m.providers[*][keys][secret]\n");
		$this->assertFalse($oParameters->IsSensitive('m.providers[Google][keys][secret]'));
		$this->assertTrue($oParameters->IsSensitive('m.s[api_key]'));
	}

	/** @since 3.2.5 N°10293 */
	public function testExtractModuleDeclaredKeysInsideAValue(): void
	{
		$aModuleInfo = [
			'settings_definitions' => [
				'settings[api_key]' => ['sensitive' => true],
				'providers[*][keys][secret]' => ['sensitive' => true],
				'settings[url]' => ['sensitive' => false],
				'settings[bad key]' => ['sensitive' => true],
			],
		];
		$this->assertSame(['my-module.providers[*][keys][secret]', 'my-module.settings[api_key]'], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', $aModuleInfo));
	}

	/** @since 3.2.5 N°10293 */
	public function testExtractModuleDeclaredKeysWithNestedDefinitions(): void
	{
		$aModuleInfo = [
			'settings_definitions' => [
				'ai_engine.configuration' => [
					'api_key' => ['sensitive' => true],
					'url' => ['sensitive' => false],
					'model' => ['description' => 'no flag'],
				],
				'providers' => [
					'*' => ['keys' => ['secret' => ['sensitive' => true]]],
				],
				'whole' => ['sensitive' => true, 'inner' => ['sensitive' => true]],
				'bad' => ['bad key' => ['sensitive' => true]],
			],
		];
		$this->assertSame(
			['my-module.ai_engine.configuration[api_key]', 'my-module.providers[*][keys][secret]', 'my-module.whole', 'my-module.whole[inner]'],
			SensitiveParameters::ExtractModuleDeclaredKeys('my-module', $aModuleInfo)
		);
	}

	/** @since 3.2.5 N°10293 */
	public function testBuildLocalContentWithKeysInsideAValue(): void
	{
		$oParameters = new SensitiveParameters(['m.s[api_key]']);
		$this->assertSame("+m.providers[*][keys][secret]\n-m.s[api_key]\n", $oParameters->BuildLocalContent(null, ['m.providers[*][keys][secret]'], ['m.s[api_key]']));
		$this->expectException(\ConfigException::class);
		$oParameters->BuildLocalContent(null, ['m.s[a'], []);
	}

	/** @since 3.2.5 N°10293 */
	public function testMaterializedBaselineKeepsKeysInsideAValue(): void
	{
		$sPath = $this->sFixtureDir.'/sensitive.parameters.env';
		$oParameters = new SensitiveParameters(['db_pwd', 'm.providers[*][keys][secret]']);
		$this->assertTrue($oParameters->WriteMaterializedFile($sPath, $this->sFixtureDir.'/store.yml'));
		$this->assertContains('m.providers[*][keys][secret]', SensitiveParameters::ReadMaterializedBaseline($sPath));
	}
}
