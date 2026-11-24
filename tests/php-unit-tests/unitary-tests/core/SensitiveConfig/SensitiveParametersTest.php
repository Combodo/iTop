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
		'authent-ldap.default_pwd',
		'combodo-saml.privatekey',
		'combodo-saml.x509cert',
		'db_pwd',
		'email_transport_smtp.password',
		'encryption_key',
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
		$oParameters = new SensitiveParameters($this->GetCoreKeys(), "# comment\n\n+my_custom_module.api_key\nother_mod.token\n-db_tls.ca\n-email_transport_smtp.password\n");
		$aExpected = array_values(array_diff(array_merge(self::BASELINE, ['my_custom_module.api_key', 'other_mod.token']), ['email_transport_smtp.password']));
		sort($aExpected);
		$this->assertSame($aExpected, $oParameters->GetEffective());
		$this->assertFalse($oParameters->IsSensitive('db_tls.ca'));
		$this->assertSame(['db_tls.ca', 'email_transport_smtp.password'], $oParameters->GetRemoved());
		$this->assertSame([], $oParameters->GetInvalidLines());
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
		$this->assertTrue($oParameters->WriteMaterializedFile($sPath));
		$this->assertSame(SensitiveParameters::MATERIALIZED_HEADER."\n".implode("\n", self::BASELINE)."\n", file_get_contents($sPath));
	}
}
