<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Module\iTopConfig\Validator;

use Combodo\iTop\Config\Validator\iTopConfigSensitiveEnvValidator;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\ItopTestCase;

/**
 * N°10293 / D-035
 */
class iTopConfigSensitiveEnvValidatorTest extends ItopTestCase
{
	private string $sDir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->RequireOnceItopFile('datamodels/2.x/itop-config/src/Validator/iTopConfigSensitiveEnvValidator.php');
		$this->sDir = sys_get_temp_dir().'/itop-sensitive-env-'.bin2hex(random_bytes(6));
		mkdir($this->sDir, 0700);
	}

	protected function tearDown(): void
	{
		array_map('unlink', glob($this->sDir.'/*'));
		rmdir($this->sDir);
		parent::tearDown();
	}

	public function testPlaceholderVariableNames(): void
	{
		$sPath = $this->sDir.'/'.SensitiveConfigStore::FILE_NAME;
		file_put_contents($sPath, "db_pwd: '%server(ITOP_DB_PWD)%'\nencryption_key: 'k-%env(ITOP_KEY)?:x%'\nnested.list: ['%env(ITOP_DB_PWD)%']\nplain: value\n");
		$this->assertSame(['ITOP_DB_PWD', 'ITOP_KEY'], (new SensitiveConfigStore($sPath))->GetPlaceholderVariableNames());
	}

	private function IsRefused(string $sSettingsCode): bool
	{
		$sConfig = "<?php\n\$MyModuleSettings = array();\n\$MyModules = array();\n$sSettingsCode\n";
		$sFile = $this->sDir.'/submitted.php';
		file_put_contents($sFile, $sConfig);

		return (new iTopConfigSensitiveEnvValidator(['ITOP_DB_PWD']))->Check($sConfig, $sFile);
	}

	public function RefusedProvider(): array
	{
		return [
			'direct read' => ["\$MySettings = array('app_root_url' => \$_SERVER['ITOP_DB_PWD']);"],
			'case variation' => ["\$MySettings = array('app_root_url' => \$_SERVER['itop_db_pwd']);"],
			'env superglobal' => ["\$MySettings = array('app_root_url' => \$_ENV['ITOP_DB_PWD']);"],
			'concatenated index' => ["\$MySettings = array('app_root_url' => \$_SERVER['ITOP_'.'DB_PWD']);"],
			'variable index' => ["\$k = 'ITOP_DB_PWD';\n\$MySettings = array('app_root_url' => \$_SERVER[\$k]);"],
			'whole superglobal' => ["\$x = \$_SERVER;\n\$MySettings = array('app_root_url' => \$x['ITOP_DB_PWD']);"],
			'globals' => ["\$MySettings = array('app_root_url' => \$GLOBALS['_SERVER']['ITOP_DB_PWD']);"],
			'placeholder' => ["\$MySettings = array('app_root_url' => '%server(ITOP_DB_PWD)%');"],
			'env placeholder with default' => ["\$MySettings = array('app_root_url' => '%env(ITOP_DB_PWD)?:x%');"],
			'concatenated placeholder' => ["\$MySettings = array('app_root_url' => '%ser'.'ver(ITOP_DB_PWD)%');"],
			'module placeholder' => ["\$MySettings = array();\n\$MyModuleSettings = array('m' => array('p' => array('%env(ITOP_DB_PWD)%')));"],
		];
	}

	/**
	 * @dataProvider RefusedProvider
	 */
	public function testRefused(string $sSettingsCode): void
	{
		$this->assertTrue($this->IsRefused($sSettingsCode));
	}

	public function AcceptedProvider(): array
	{
		return [
			'server name' => ["\$MySettings = array('app_root_url' => 'https://'.\$_SERVER['SERVER_NAME'].'/itop/');"],
			'isset server name' => ["\$MySettings = array('app_root_url' => isset(\$_SERVER['SERVER_NAME']) ? \$_SERVER['SERVER_NAME'] : 'localhost');"],
			'other placeholder' => ["\$MySettings = array('app_root_url' => '%env(OTHER_VAR)%');"],
			'plain' => ["\$MySettings = array('db_user' => 'itop');"],
		];
	}

	/**
	 * @dataProvider AcceptedProvider
	 */
	public function testAccepted(string $sSettingsCode): void
	{
		$this->assertFalse($this->IsRefused($sSettingsCode));
	}
}
