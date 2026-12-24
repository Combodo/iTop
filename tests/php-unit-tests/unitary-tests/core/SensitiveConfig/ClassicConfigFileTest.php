<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\ClassicConfigFile;
use ConfigException;
use PHPUnit\Framework\TestCase;

/**
 * Keys inside the value of a module setting ("<module>.<setting>[<key>]"), see SensitiveId
 *
 * @since 3.2.5 N°10293
 */
class ClassicConfigFileTest extends TestCase
{
	private const CONFIG = <<<'PHP'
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
					'secret' => 'google_secret', // Keep this comment too
				),
				'enabled' => true,
			),
			'Inline' => array('keys' => array('secret' => 'inline_secret')),
		),
		'list' => array('first', 'second', 5 => 'fifth', 'sixth'),
		'scalar' => 'value',
		'computed' => array('api_key' => PHP_VERSION . 'x', 'url' => 'u'),
	),
);
PHP;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 5).'/approot.inc.php';
		require_once APPROOT.'core/config.class.inc.php';
	}

	/** @since 3.2.5 N°10293 */
	public function testHasAndGetKeysInsideAValue(): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$this->assertTrue($oFile->Has('test-nested.providers'));
		$this->assertTrue($oFile->Has('test-nested.providers[Google][keys][secret]'));
		$this->assertSame('google_secret', $oFile->Get('test-nested.providers[Google][keys][secret]'));
		$this->assertSame(['id' => 'google_id', 'secret' => 'google_secret'], $oFile->Get('test-nested.providers[Google][keys]'));
		$this->assertSame('inline_secret', $oFile->Get('test-nested.providers[Inline][keys][secret]'));
		$this->assertFalse($oFile->Has('test-nested.providers[Google][keys][absent]'));
		$this->assertFalse($oFile->Has('test-nested.providers[Absent][keys][secret]'));
		$this->assertFalse($oFile->Has('test-nested.scalar[key]'), 'No key inside a scalar');
		$this->assertFalse($oFile->Has('test-nested.absent[key]'));
		$this->assertFalse($oFile->Has('other-module.providers[key]'));
		$this->assertSame(['app_root_url', 'test-nested.providers', 'test-nested.list', 'test-nested.scalar', 'test-nested.computed'], $oFile->GetKeys(), 'Settings only, not the keys inside their value');
	}

	/** @since 3.2.5 N°10293 */
	public function testImplicitKeysFollowPhp(): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$this->assertSame('first', $oFile->Get('test-nested.list[0]'));
		$this->assertSame('second', $oFile->Get('test-nested.list[1]'));
		$this->assertSame('fifth', $oFile->Get('test-nested.list[5]'));
		$this->assertSame('sixth', $oFile->Get('test-nested.list[6]'));
		$this->assertFalse($oFile->Has('test-nested.list[2]'));
	}

	/** @since 3.2.5 N°10293 */
	public function testComputedValueIsNotEvaluated(): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$this->assertTrue($oFile->Has('test-nested.computed[api_key]'));
		$this->assertSame('u', $oFile->Get('test-nested.computed[url]'), 'The literal keys of a value with computed keys can be read');
		$this->expectException(ConfigException::class);
		$oFile->Get('test-nested.computed[api_key]');
	}

	/** @since 3.2.5 N°10293 */
	public function testKeyInsideAComputedValueRequiresManualReconciliation(): void
	{
		$oFile = new ClassicConfigFile("<?php\n\$MySettings = [];\n\$MyModuleSettings = ['m' => ['s' => array_merge(['a' => 1], [])]];\n");
		$this->expectException(ConfigException::class);
		$oFile->Has('m.s[a]');
	}

	/** @since 3.2.5 N°10293 */
	public function testRemoveKeysInsideAValueRemovesTheEmptiedArrays(): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$oFile->Remove('test-nested.providers[Google][keys][secret]');
		$oFile->Remove('test-nested.providers[Inline][keys][secret]');
		$oFile->Remove('test-nested.providers[Absent][keys][secret]');
		$sContent = $oFile->Render();
		$this->assertStringNotContainsString('google_secret', $sContent);
		$this->assertStringNotContainsString('inline_secret', $sContent);
		$this->assertStringContainsString("// Keep this comment\n", $sContent);

		$oReloaded = new ClassicConfigFile($sContent);
		$this->assertSame(['Google' => ['keys' => ['id' => 'google_id'], 'enabled' => true]], $oReloaded->Get('test-nested.providers'));

		$oReloaded->Remove('test-nested.providers[Google][keys][id]');
		$oReloaded->Remove('test-nested.providers[Google][enabled]');
		$this->assertNotContains('test-nested.providers', (new ClassicConfigFile($oReloaded->Render()))->GetKeys(), 'Setting emptied by the removal');
	}

	/** @since 3.2.5 N°10293 */
	public function testSetKeysInsideAValue(): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$oFile->Set('test-nested.providers[Google][keys][other]', 'o');
		$oFile->Set('test-nested.providers[New][keys][secret]', ['nested' => true]);
		$oFile->Set('test-nested.list[7]', 'seventh');
		$oFile->Set('test-nested.settings[api_key]', 'a');
		$oFile->Set('new-module.settings[api_key]', 'n');
		$sContent = $oFile->Render();
		$this->assertStringContainsString("// Keep this comment\n", $sContent);

		$MyModuleSettings = [];
		eval('?>'.$sContent);
		$this->assertSame(['id' => 'google_id', 'secret' => 'google_secret', 'other' => 'o'], $MyModuleSettings['test-nested']['providers']['Google']['keys']);
		$this->assertSame(['keys' => ['secret' => ['nested' => true]]], $MyModuleSettings['test-nested']['providers']['New']);
		$this->assertSame([0 => 'first', 1 => 'second', 5 => 'fifth', 6 => 'sixth', 7 => 'seventh'], $MyModuleSettings['test-nested']['list']);
		$this->assertSame(['api_key' => 'a'], $MyModuleSettings['test-nested']['settings']);
		$this->assertSame(['settings' => ['api_key' => 'n']], $MyModuleSettings['new-module']);
	}

	/**
	 * @since 3.2.5 N°10293
	 * @dataProvider SetRefusedProvider
	 */
	public function testSetKeyInsideAValueIsRefused(string $sId): void
	{
		$oFile = new ClassicConfigFile(self::CONFIG);
		$oFile->Set($sId, 'x');
		$this->expectException(ConfigException::class);
		$oFile->Render();
	}

	public static function SetRefusedProvider(): array
	{
		return [
			'already there' => ['test-nested.providers[Google][keys][secret]'],
			'inside a scalar' => ['test-nested.scalar[key]'],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testGetModuleSettingsKeys(): void
	{
		$aKeys = (new ClassicConfigFile(self::CONFIG))->GetModuleSettingsKeys();
		$this->assertSame([
			'Google' => ['keys' => ['id' => null, 'secret' => null], 'enabled' => null],
			'Inline' => ['keys' => ['secret' => null]],
		], $aKeys['test-nested']['providers'], 'Keys only, never values');
		$this->assertSame([0 => null, 1 => null, 5 => null, 6 => null], $aKeys['test-nested']['list']);
		$this->assertNull($aKeys['test-nested']['scalar']);
		$this->assertSame(['api_key' => null, 'url' => null], $aKeys['test-nested']['computed']);
	}
}
