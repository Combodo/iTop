<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\ModuleDefinitionsReader;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\SystemInformation\Service\SysInfoConfig;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

class SensitiveParametersTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	/** Settings declared as sensitive by the modules */
	private const MODULE_KEYS = ['authent-ldap.default_pwd', 'combodo-saml.privatekey', 'combodo-saml.x509cert'];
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

	/** @return string[] core parameters, and settings declared by the modules */
	private function GetSensitiveKeys(): array
	{
		return array_merge($this->GetCoreKeys(), self::MODULE_KEYS);
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleSettingsAreOnlySensitiveWhenDeclared(): void
	{
		$aBaseline = (new SensitiveParameters($this->GetCoreKeys()))->GetBaseline();
		$this->assertSame(array_values(array_diff(self::BASELINE, self::MODULE_KEYS)), $aBaseline);
	}

	/** @since 3.2.5 N°10293 */
	public function testAuthentLdapDeclaresItsPassword(): void
	{
		$aDefinitions = ModuleDefinitionsReader::ReadContent(file_get_contents(APPROOT.'datamodels/2.x/authent-ldap/module.authent-ldap.php'));
		$this->assertSame('string', $aDefinitions['authent-ldap.default_pwd']['type'] ?? null);
		$this->assertMatchesRegularExpression("/'default_pwd' => \[\s*'sensitive' => true,/", file_get_contents(APPROOT.'datamodels/2.x/authent-ldap/module.authent-ldap.php'));
	}

	public function testBaselineWithoutLocalFile(): void
	{
		$oParameters = SensitiveParameters::FromLocalFile($this->GetSensitiveKeys(), $this->sFixtureDir.'/missing.local');
		$this->assertSame(self::BASELINE, $oParameters->GetEffective());
		$this->assertSame(self::BASELINE, $oParameters->GetBaseline());
	}

	public function testLocalAdditionsAndRemovals(): void
	{
		$oParameters = new SensitiveParameters($this->GetSensitiveKeys(), "# comment\n\n+my_custom_module.api_key\nother_mod.token\n-db_tls.enabled\n-email_transport_smtp.password\n");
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
				'array' => ['key' => ['sensitive' => true]], // only a whole setting can be sensitive
				'array[key]' => ['sensitive' => true],
			],
		];
		$this->assertSame(['my-module.api_key', 'my-module.token'], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', $aModuleInfo));
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my.module', $aModuleInfo), 'A module name with a dot cannot be split back');
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', ['settings' => ['api_key' => '']]));
		$this->assertSame([], SensitiveParameters::ExtractModuleDeclaredKeys('my-module', ['settings_definitions' => 'api_key']));
	}

	/** @since 3.2.5 N°10293 */
	public function testExtractModuleDefaultValues(): void
	{
		$aModuleInfo = [
			'settings' => ['url' => 'old', 'model' => 'm', 'options' => ['a' => 1, 'b' => 2], 'kept' => 'k', 'cleared' => 'c'],
			'settings_definitions' => [
				'url' => ['default' => 'new'],
				'model' => ['type' => 'string'],
				'options' => ['default' => ['a' => 3]],
				'kept' => ['default' => null],
				'cleared' => ['default' => ''],
				'ai.only_defined' => ['default' => false],
			],
		];
		$this->assertSame(
			['url' => 'new', 'model' => 'm', 'options' => ['a' => 3], 'kept' => 'k', 'cleared' => '', 'ai.only_defined' => false],
			SensitiveParameters::ExtractModuleDefaultValues('my-module', $aModuleInfo)
		);
		$this->assertSame($aModuleInfo['settings'], SensitiveParameters::ExtractModuleDefaultValues('my-module', ['settings' => $aModuleInfo['settings']]));
		$this->assertSame([], SensitiveParameters::ExtractModuleDefaultValues('my-module', []));
	}

	public function testRemovalWinsOverAddition(): void
	{
		$oParameters = new SensitiveParameters($this->GetSensitiveKeys(), "-foo.bar\n+foo.bar\n");
		$this->assertFalse($oParameters->IsSensitive('foo.bar'));
	}

	public function testInvalidLinesAreReported(): void
	{
		$oParameters = new SensitiveParameters($this->GetSensitiveKeys(), "+\n- \ndb pwd\n\$x\n# ok\n+good.one\n");
		$this->assertSame([1 => '+', 2 => '- ', 3 => 'db pwd', 4 => '$x'], $oParameters->GetInvalidLines());
		$this->assertTrue($oParameters->IsSensitive('good.one'));
		$this->assertSame(self::BASELINE, array_values(array_diff($oParameters->GetEffective(), ['good.one'])));
	}

	public function testSysInfoExclusionListIsPartOfTheBaseline(): void
	{
		$aExclusionList = class_exists(SysInfoConfig::class)
			? SysInfoConfig::EXCLUSION_LIST
			: ['db_pwd', 'default_pwd', 'email_transport_smtp.password', 'encryption_key', 'x509cert', 'privatekey'];
		$aBaseline = (new SensitiveParameters($this->GetSensitiveKeys()))->GetBaseline();
		foreach ($aExclusionList as $sKey) {
			$bFound = in_array($sKey, $aBaseline, true) || count(preg_grep('/\.'.preg_quote($sKey, '/').'$/', $aBaseline)) > 0;
			$this->assertTrue($bFound, "$sKey must be part of the baseline");
		}
	}

	public function testWriteMaterializedFileOverwrites(): void
	{
		$sPath = $this->WriteFile('sensitive.parameters.env', "old content\n+hand.edit\n");
		$oParameters = new SensitiveParameters($this->GetSensitiveKeys(), "+my.custom\n");
		$this->assertTrue($oParameters->WriteMaterializedFile($sPath, '/etc/itop/production/sensitive-config-itop.yml'));
		$sContent = file_get_contents($sPath);
		$this->assertStringStartsWith(SensitiveParameters::MATERIALIZED_HEADER."\n#", $sContent);
		$this->assertStringContainsString("\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n# Sensitive configuration file: /etc/itop/production/sensitive-config-itop.yml\n", $sContent);
		$aModuleKeys = self::MODULE_KEYS;
		$aCoreKeys = array_values(array_diff(self::BASELINE, $aModuleKeys));
		$this->assertStringEndsWith("\n".implode("\n", $aCoreKeys)."\n# Settings of the modules\n".implode("\n", $aModuleKeys)."\n", $sContent);
		$this->assertStringNotContainsString('hand.edit', $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testReadMaterializedBaseline(): void
	{
		$this->assertNull(SensitiveParameters::ReadMaterializedBaseline($this->sFixtureDir.'/missing.env'));
		$oParameters = new SensitiveParameters($this->GetSensitiveKeys());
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
		$this->assertTrue((new SensitiveParameters($this->GetSensitiveKeys()))->WriteMaterializedFile($sPath, $sStorePath));
		$sContent = file_get_contents($sPath);
		$this->assertStringContainsString("\nITOP_SENSITIVE_CONFIG_PATH=".rtrim(APPCONF, '/')."\n# Sensitive configuration file: $sStorePath\n", $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testConfigPathInLocalFile(): void
	{
		$this->assertNull((new SensitiveParameters($this->GetSensitiveKeys(), "+my.custom\n"))->GetConfigPath());
		$this->assertNull((new SensitiveParameters($this->GetSensitiveKeys(), "ITOP_SENSITIVE_CONFIG_PATH=\n"))->GetConfigPath());
		foreach (["ITOP_SENSITIVE_CONFIG_PATH=/etc/itop", " ITOP_SENSITIVE_CONFIG_PATH = '/etc/itop' ", 'ITOP_SENSITIVE_CONFIG_PATH="/etc/itop"'] as $sLine) {
			$oParameters = new SensitiveParameters($this->GetSensitiveKeys(), "+my.custom\n$sLine\n-db_pwd\n");
			$this->assertSame('/etc/itop', $oParameters->GetConfigPath(), $sLine);
			$this->assertSame([], $oParameters->GetInvalidLines(), $sLine);
			$this->assertSame(['my.custom'], $oParameters->GetAdded());
			$this->assertSame(['db_pwd'], $oParameters->GetRemoved());
		}
		// Only this key is accepted as an assignment
		$this->assertSame([1 => 'OTHER_VAR=/etc/itop'], (new SensitiveParameters($this->GetSensitiveKeys(), "OTHER_VAR=/etc/itop\n"))->GetInvalidLines());
	}

	/** @since 3.2.5 N°10293 */
	public function testWriteLocalFileKeepsTheOtherLinesAndReplacesItsKey(): void
	{
		$sFile = $this->sFixtureDir.'/sensitive.parameters.env.local';
		file_put_contents($sFile, "+my.custom\nITOP_SENSITIVE_CONFIG_PATH=/old\n-db_pwd\n");

		SensitiveParameters::WriteLocalFile('/etc/itop', $sFile);

		$oParameters = SensitiveParameters::FromLocalFile($this->GetSensitiveKeys(), $sFile);
		$this->assertSame('/etc/itop', $oParameters->GetConfigPath());
		$this->assertSame(['my.custom'], $oParameters->GetAdded());
		$this->assertSame(['db_pwd'], $oParameters->GetRemoved());
		$this->assertSame([], $oParameters->GetInvalidLines());
		$this->assertStringNotContainsString('/old', file_get_contents($sFile));

		// The default location is not recorded
		SensitiveParameters::WriteLocalFile(null, $sFile);
		$oParameters = SensitiveParameters::FromLocalFile($this->GetSensitiveKeys(), $sFile);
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
	public function testCleanLocalContentDropsTheLinesWithoutEffect(): void
	{
		$sContent = "# comment\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n+access_mode\n+db_pwd\n+my.custom\n+my.custom\n-db_pwd\n-unknown\n+overridden\n-overridden\nbad line\n-db_tls.ca\nbare.param\n";
		$oParameters = new SensitiveParameters(['db_pwd', 'db_tls.ca'], $sContent);
		$aResult = $oParameters->CleanLocalContent($sContent);

		$this->assertSame("# comment\nITOP_SENSITIVE_CONFIG_PATH=/etc/itop\n+my.custom\n-db_pwd\n-db_tls.ca\n+bare.param\n", $aResult['content']);
		$this->assertSame([['line' => 13, 'id' => 'bare.param']], $aResult['normalized']);
		$this->assertSame(
			[
				['line' => 3, 'id' => 'access_mode', 'reason' => 'never_sensitive'],
				['line' => 4, 'id' => 'db_pwd', 'reason' => 'overridden'],
				['line' => 6, 'id' => 'my.custom', 'reason' => 'duplicate'],
				['line' => 8, 'id' => 'unknown', 'reason' => 'not_sensitive'],
				['line' => 9, 'id' => 'overridden', 'reason' => 'overridden'],
				['line' => 10, 'id' => 'overridden', 'reason' => 'not_sensitive'],
				['line' => 11, 'id' => '', 'reason' => 'invalid'],
			],
			$aResult['removed']
		);
		$oCleaned = new SensitiveParameters(['db_pwd', 'db_tls.ca'], $aResult['content']);
		$this->assertSame($oParameters->GetEffective(), $oCleaned->GetEffective());
		$this->assertSame('', $oParameters->CleanLocalContent("+access_mode\n")['content']);
		$this->assertSame([], $oParameters->CleanLocalContent(null)['removed']);
	}

	/** @since 3.2.5 N°10293 */
	public function testBuildLocalContentRejectsInvalidRequests(): void
	{
		$oParameters = new SensitiveParameters([]);
		$this->expectException(\ConfigException::class);
		$oParameters->BuildLocalContent(null, ['bad name'], []);
	}

	/** @since 3.2.5 N°10293 */
	public function testNeverSensitiveParametersAreIgnored(): void
	{
		$oParameters = new SensitiveParameters(array_merge($this->GetSensitiveKeys(), ['access_mode']), "+access_mode\n+my.custom\n");
		$this->assertSame(['access_mode'], $oParameters->GetRefused());
		$this->assertSame(['my.custom'], $oParameters->GetAdded());
		$this->assertSame([], $oParameters->GetInvalidLines());
		$this->assertSame([], array_intersect(SensitiveParameters::NEVER_SENSITIVE, $oParameters->GetEffective()));
		$this->assertSame('', $oParameters->BuildLocalContent("+access_mode\n", [], ['access_mode']), 'The useless line can be removed');

		$this->expectException(\ConfigException::class);
		$oParameters->BuildLocalContent(null, ['access_mode'], []);
	}

	/** @since 3.2.5 N°10293 */
	public function testNeverSensitiveParametersAreNotFlaggedAsSensitive(): void
	{
		$oConfig = new \Config(null, false);
		$this->assertSame([], array_intersect(SensitiveParameters::NEVER_SENSITIVE, $oConfig->GetCoreSensitiveKeys()));
		$this->assertSame([], array_intersect(SensitiveParameters::NEVER_SENSITIVE, array_keys(SensitiveParameters::LEGACY_SETTINGS)));
	}
}
