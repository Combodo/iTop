<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\ModuleDefinitionsReader;
use Combodo\iTop\Test\UnitTest\ItopTestCase;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

/**
 * @covers \Combodo\iTop\Core\Config\Sensitive\ModuleDefinitionsReader
 * @since 3.2.5 N°10293
 */
class ModuleDefinitionsReaderTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	protected function setUp(): void
	{
		parent::setUp();
		$this->CreateFixtureDir();
	}

	protected function tearDown(): void
	{
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	public function testReadContent(): void
	{
		$sContent = <<<'PHP'
<?php
throw new \Exception('Never executed');
if (function_exists('ldap_connect')) {
	SetupWebPage::AddModule(__FILE__, 'my-module/1.0.0', array(
		'label' => Dict::S('Computed'),
		'settings' => ['other' => ''],
		'settings_definitions' => [
			'api_key' => ['sensitive' => true, 'type' => 'string', 'description' => 'Key'.' of the API', 'default' => bin2hex(random_bytes(32))],
			'ai.config' => array('type' => 'array', 'default' => ['type' => 'not a type']),
			'computed' => ['type' => 'string', 'description' => Dict::S('Computed')],
			'nothing' => ['sensitive' => true, 'description' => 42],
			'not valid!' => ['type' => 'string'],
			$sVariable => ['type' => 'string'],
			'flat' => true,
		],
	));
}
PHP;
		$this->assertSame([
			'my-module.api_key' => ['description' => 'Key of the API', 'type' => 'string'],
			'my-module.ai.config' => ['type' => 'array'],
			'my-module.computed' => ['type' => 'string'],
		], ModuleDefinitionsReader::ReadContent($sContent));
	}

	public function testReadContentWithDefaults(): void
	{
		$sContent = <<<'PHP'
<?php
SetupWebPage::AddModule(__FILE__, 'my-module/1.0.0', array(
	'settings' => ['host' => 'localhost', 'both' => 'legacy'],
	'settings_definitions' => [
		'both' => ['type' => 'string', 'default' => 'declared'],
		'list' => ['description' => 'A list', 'default' => ['log', 'sql']],
		'computed' => ['type' => 'string', 'default' => bin2hex(random_bytes(4))],
		'empty' => ['type' => 'string', 'default' => null],
	],
));
PHP;
		$this->assertSame([
			'my-module.both' => ['type' => 'string', 'default' => 'declared'],
			'my-module.list' => ['description' => 'A list', 'default' => ['log', 'sql']],
			'my-module.computed' => ['type' => 'string'],
			'my-module.empty' => ['type' => 'string'],
		], ModuleDefinitionsReader::ReadContent($sContent, true));
		$this->assertArrayNotHasKey('default', ModuleDefinitionsReader::ReadContent($sContent)['my-module.both']);
	}

	public function testReadContentWithoutDefinition(): void
	{
		$this->assertSame([], ModuleDefinitionsReader::ReadContent(''));
		$this->assertSame([], ModuleDefinitionsReader::ReadContent('<?php this is not PHP ('));
		$this->assertSame([], ModuleDefinitionsReader::ReadContent("<?php SetupWebPage::AddModule(__FILE__, 'my-module/1.0.0', ['settings' => ['a' => 1]]);"));
		$this->assertSame([], ModuleDefinitionsReader::ReadContent("<?php SetupWebPage::AddModule(__FILE__, \$sName, \$aInfo); SetupWebPage::AddModule();"));
	}

	public function testReadDirectory(): void
	{
		$sModule = "<?php SetupWebPage::AddModule(__FILE__, '%s/1.0.0', ['settings_definitions' => ['key' => ['type' => 'string']]]);";
		$this->WriteFile('env/module-a/module.module-a.php', sprintf($sModule, 'module-a'));
		$this->WriteFile('env/module-b/module.module-b.php', sprintf($sModule, 'module-b'));
		$this->WriteFile('env/module-b/main.module-b.php', sprintf($sModule, 'ignored'));

		$this->assertSame(['module-a.key' => ['type' => 'string'], 'module-b.key' => ['type' => 'string']], ModuleDefinitionsReader::ReadDirectory($this->sFixtureDir.'/env'));
		$this->assertSame([], ModuleDefinitionsReader::ReadDirectory($this->sFixtureDir.'/missing'));
	}
}
