<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveId;
use PHPUnit\Framework\TestCase;

/** @since 3.2.5 N°10293 */
class SensitiveIdTest extends TestCase
{
	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 5).'/approot.inc.php';
	}

	/**
	 * @since 3.2.5 N°10293
	 * @dataProvider IsValidProvider
	 */
	public function testIsValid(string $sId, bool $bExpected): void
	{
		$this->assertSame($bExpected, SensitiveId::IsValid($sId));
	}

	public static function IsValidProvider(): array
	{
		return [
			'core parameter' => ['db_pwd', true],
			'core parameter with a dot' => ['email_transport_smtp.password', true],
			'module setting' => ['authent-ldap.default_pwd', true],
			'module setting with dots' => ['combodo-cloud-client.cloud.ws.pwd', true],
			'key inside the value' => ['combodo-saml.sp[privateKey]', true],
			'nested keys' => ['m.s[a][b.c][d-e][0]', true],
			'wildcard' => ['m.providers[*][keys][secret]', true],
			'empty key' => ['m.s[]', false],
			'unclosed bracket' => ['m.s[a', false],
			'key with a space' => ['m.s[a b]', false],
			'partial wildcard' => ['m.s[a*]', false],
			'text after the keys' => ['m.s[a]b', false],
			'quoted key' => ["m.s['a']", false],
			'trailing line break' => ["m.s[a]\n", false],
			'no name' => ['[a]', false],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testSplitAndBuild(): void
	{
		$this->assertSame(['db_pwd', []], SensitiveId::Split('db_pwd'));
		$this->assertSame(['m.cloud.ws.pwd', []], SensitiveId::Split('m.cloud.ws.pwd'));
		$this->assertSame(['m.providers', ['*', 'keys', 'secret']], SensitiveId::Split('m.providers[*][keys][secret]'));
		$this->assertSame(['m.s', ['a.b']], SensitiveId::Split('m.s[a.b]'), 'A dot inside brackets belongs to the key');
		$this->assertSame('m.providers[Google][keys][secret]', SensitiveId::Build('m.providers', ['Google', 'keys', 'secret']));
		$this->assertSame('m.s', SensitiveId::Build('m.s', []));
		$this->assertSame('m.s', SensitiveId::GetName('m.s[a][b]'));
	}

	/** @since 3.2.5 N°10293 */
	public function testIsPatternAndHasPath(): void
	{
		$this->assertFalse(SensitiveId::HasPath('m.s'));
		$this->assertTrue(SensitiveId::HasPath('m.s[a]'));
		$this->assertFalse(SensitiveId::IsPattern('m.s[a]'));
		$this->assertTrue(SensitiveId::IsPattern('m.s[*][a]'));
	}

	/**
	 * @since 3.2.5 N°10293
	 * @dataProvider CoversProvider
	 */
	public function testCovers(string $sCovering, string $sId, bool $bExpected): void
	{
		$this->assertSame($bExpected, SensitiveId::Covers($sCovering, $sId));
	}

	public static function CoversProvider(): array
	{
		return [
			'same' => ['m.s[a]', 'm.s[a]', true],
			'whole setting covers its keys' => ['m.s', 'm.s[a][b]', true],
			'parent key covers its children' => ['m.s[a]', 'm.s[a][b]', true],
			'child does not cover its parent' => ['m.s[a][b]', 'm.s[a]', false],
			'other key' => ['m.s[a]', 'm.s[b]', false],
			'other setting' => ['m.s', 'm.s2[a]', false],
			'other setting sharing a prefix' => ['m.s', 'm.sp', false],
			'wildcard' => ['m.p[*][keys][secret]', 'm.p[Google][keys][secret]', true],
			'wildcard covers the children' => ['m.p[*][keys]', 'm.p[Google][keys][secret]', true],
			'wildcard does not cover a parent' => ['m.p[*][keys][secret]', 'm.p[Google][keys]', false],
			'wildcard does not cover another key' => ['m.p[*][keys][secret]', 'm.p[Google][keys][id]', false],
			'wildcard covers a wildcard' => ['m.p[*][keys][secret]', 'm.p[*][keys][secret]', true],
			'a key does not cover a wildcard' => ['m.p[Google][keys][secret]', 'm.p[*][keys][secret]', false],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testExpandMatchesTheKeysOfTheModuleSettings(): void
	{
		$aModuleSettings = [
			'm' => [
				'providers' => [
					'Google' => ['keys' => ['id' => 'id1', 'secret' => 's1'], 'enabled' => true],
					'Keycloak' => ['keys' => ['id' => 'id2', 'secret' => 's2']],
					'NoKeys' => ['enabled' => false],
					'Scalar' => 'value',
					'Invalid key' => ['keys' => ['secret' => 's3']],
				],
			],
		];
		$this->assertSame(
			['m.other', 'm.providers[Google][keys][secret]', 'm.providers[Keycloak][keys][secret]'],
			SensitiveId::Expand(['m.providers[*][keys][secret]', 'm.other'], $aModuleSettings),
			'Only the keys present and addressable are matched, the identifiers without wildcard are kept as is'
		);
		$this->assertSame([], SensitiveId::Expand(['m.absent[*][a]', 'other.providers[*]'], $aModuleSettings));
	}

	/** @since 3.2.5 N°10293 */
	public function testExpandMatchesTheKnownIdentifiers(): void
	{
		$this->assertSame(
			['m.p[Stored][keys][secret]'],
			SensitiveId::Expand(['m.p[*][keys][secret]'], [], ['m.p[Stored][keys][secret]', 'm.p[Stored][keys]', 'm.p[Other][keys][id]', 'db_pwd'])
		);
	}

	/** @since 3.2.5 N°10293 */
	public function testExpandRemovesTheIdentifiersCoveredByAnotherOne(): void
	{
		$this->assertSame(
			['db_pwd', 'm.s', 'm.t[a]'],
			SensitiveId::Expand(['m.s[a]', 'm.s', 'm.t[a][b]', 'm.t[a]', 'db_pwd'], [])
		);
	}

	/** @since 3.2.5 N°10293 */
	public function testNumericKeys(): void
	{
		$aValue = ['list' => [['secret' => 'a'], ['secret' => 'b']]];
		$this->assertSame(['m.s[list][0][secret]', 'm.s[list][1][secret]'], SensitiveId::Expand(['m.s[list][*][secret]'], ['m' => ['s' => $aValue]]));
		$this->assertTrue(SensitiveId::HasIn($aValue, ['list', '1', 'secret']));
		$this->assertSame('b', SensitiveId::GetIn($aValue, ['list', '1', 'secret']));
	}

	/** @since 3.2.5 N°10293 */
	public function testHasInAndGetIn(): void
	{
		$aValue = ['a' => ['b' => null, 'c' => 'x'], 'd' => 'scalar'];
		$this->assertTrue(SensitiveId::HasIn($aValue, []));
		$this->assertTrue(SensitiveId::HasIn($aValue, ['a', 'b']), 'A null value is present');
		$this->assertFalse(SensitiveId::HasIn($aValue, ['a', 'z']));
		$this->assertFalse(SensitiveId::HasIn($aValue, ['d', 'z']), 'No key inside a scalar');
		$this->assertSame('x', SensitiveId::GetIn($aValue, ['a', 'c']));
		$this->assertNull(SensitiveId::GetIn($aValue, ['a', 'z', 'y']));
		$this->assertSame($aValue, SensitiveId::GetIn($aValue, []));
	}

	/** @since 3.2.5 N°10293 */
	public function testSetIn(): void
	{
		$aValue = ['a' => ['c' => 'x'], 'd' => 'scalar'];
		SensitiveId::SetIn($aValue, ['a', 'b'], 'new');
		SensitiveId::SetIn($aValue, ['n', 'o', 'p'], 1);
		SensitiveId::SetIn($aValue, ['d', 'e'], 2);
		$this->assertSame(['a' => ['c' => 'x', 'b' => 'new'], 'd' => ['e' => 2], 'n' => ['o' => ['p' => 1]]], $aValue);

		$value = null;
		SensitiveId::SetIn($value, ['k'], 'v');
		$this->assertSame(['k' => 'v'], $value);
	}

	/** @since 3.2.5 N°10293 */
	public function testUnsetInRemovesTheEmptiedArrays(): void
	{
		$aValue = ['a' => ['b' => ['c' => 1]], 'd' => ['e' => 1, 'f' => 2], 'g' => []];
		SensitiveId::UnsetIn($aValue, ['a', 'b', 'c']);
		SensitiveId::UnsetIn($aValue, ['d', 'e']);
		SensitiveId::UnsetIn($aValue, ['absent', 'x']);
		SensitiveId::UnsetIn($aValue, ['d', 'f', 'not an array']);
		$this->assertSame(['d' => ['f' => 2], 'g' => []], $aValue, 'Only the arrays emptied by the removal are removed');
	}
}
