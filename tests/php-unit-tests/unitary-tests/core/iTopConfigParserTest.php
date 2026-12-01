<?php

/**
 * Created by Bruno DA SILVA, working for Combodo
 * Date: 02/01/2020
 * Time: 14:43
 */

namespace Combodo\iTop\Test\UnitTest\Core;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use iTopConfigParser;
use RunTimeEnvironment;
use utils;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

class iTopConfigParserTest extends ItopTestCase
{
	use SensitiveConfigLocalFileTrait;

	private $conf_exists;
	/** @var false|string backup of the original config file */
	private $tmpSavePath;
	private $sConfigPath;

	public function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('/core/iTopConfigParser.php');
		$this->RequireOnceItopFile('/setup/runtimeenv.class.inc.php');

		clearstatcache();
		$this->sConfigPath = utils::GetConfigFilePath();
		// saving the current config so we can restore it at the end !
		$this->tmpSavePath = tempnam(sys_get_temp_dir(), 'config-itop');

		$this->conf_exists = is_file($this->sConfigPath);
		if ($this->conf_exists) {
			copy($this->sConfigPath, $this->tmpSavePath);
		}
		clearstatcache();
	}

	public function tearDown(): void
	{
		parent::tearDown();
		if ($this->conf_exists) {
			// restoring config that was in place before the test
			@chmod($this->sConfigPath, 0770);
			$bRenameResult = rename($this->tmpSavePath, $this->sConfigPath);
			echo "Restored config file, result={$bRenameResult}";
			@chmod($this->sConfigPath, 0444);
		}
	}

	/**
	 * @dataProvider ParserProvider
	 * @throws \Exception
	 */
	public function testMergeConf($sInitialConfig, $aExpectedVarsMap)
	{
		$oITopConfigParser = new iTopConfigParser($sInitialConfig);

		$this->assertEquals($aExpectedVarsMap, $oITopConfigParser->GetVarsMap());

	}

	public function ParserProvider()
	{

		return [
			"test MySettings" => [
				'sInitialConfig' => '<?php
					$a=1;
					$MySettings = array(
						"b" => $a
					);',
				'aExpectedVarsMap' => [
					'MySettings' => ['b' => '$a'],
					'MyModuleSettings' => [],
					'MyModules' => [],
				],
			],

			"test MyModuleSettings" => [
				'sInitialConfig' => '<?php
					$a=1;
					$MyModuleSettings = array(
						"b" => $a
					);',
				'aExpectedVarsMap' => [
					'MySettings' => [],
					'MyModuleSettings' => ['b' => '$a'],
					'MyModules' => [],
				],
			],

			"test MyModules" => [
				'sInitialConfig' => '<?php
					$a=1;
					$MyModules = array(
						"b" => $a
					);',
				'aExpectedVarsMap' => [
					'MySettings' => [],
					'MyModuleSettings' => [],
					'MyModules' => ['b' => '$a'],
				],
			],

			"test MyModules + MyModuleSettings " => [
				'sInitialConfig' => '<?php
					$MyModules = array(
						"b" => $a
					);
					$MyModuleSettings = array(
						"e" => $d
					);',
				'aExpectedVarsMap' => [
					'MySettings' => [],
					'MyModuleSettings' => ['e' => '$d'],
					'MyModules' => ['b' => '$a'],
				],
			],

			"test preserve gloabl + concatenation" => [
				'sInitialConfig' => '<?php
					$a=1;
					$MyModules = array(
						"b" =>  $_SERVER["REQUEST_URI"] . "/toto"
					);',
				'aExpectedVarsMap' => [
					'MySettings' => [],
					'MyModuleSettings' => [],
					'MyModules' => ['b' => '$_SERVER["REQUEST_URI"] . "/toto"'],
				],
			],
			"test MyModules array of arrays" => [
				'sInitialConfig' => '<?php 
					$a=1;
					$MyModules = array(
					  "date_and_time_format" => array (
						  "default" => 
						  array (
						   "date" => "Y-m-d",
						    "time" => "H:i:s",
						    "date_time" => "$date $time",
						  ),
						),
					);',
				'aExpectedVarsMap' => [
					'MySettings' => [],
					'MyModuleSettings' => [],
					'MyModules' => [
						'date_and_time_format' => 'array("default" => array("date" => "Y-m-d", "time" => "H:i:s", "date_time" => "{$date} {$time}"))',
					],
				],
			],
		];
	}

	/**
	 * @throws \ConfigException
	 * @throws \CoreException
	 */
	public function testConfigWriteToFile()
	{
		$tmpConfigFileBeforePath = tempnam(sys_get_temp_dir(), 'config-itop');
		$tmpConfigFileAfterPath = tempnam(sys_get_temp_dir(), 'config-itop');

		//create new config file
		$sConfigFile = utils::GetConfig()->GetLoadedFile();
		utils::GetConfig()->WriteToFile($tmpConfigFileBeforePath);

		//add few dynamic configurations in MySettings section
		$tmpConfigContentBefore = file_get_contents($tmpConfigFileBeforePath);
		$expected_line = <<< CONF
	'app_root_url' => 'http://\$_SERVER[\\'SERVER_NAME\\']/iTop/',
CONF;
		//add few dynamic configurations in MyModuleSettings section
		$tmpConfigNewContentBefore = preg_replace('/.*\'app_root_url.*,/', $expected_line, $tmpConfigContentBefore);
		$expected_line = <<< CONF
	\$MyModuleSettings = array(
	'shadok_module' => array ('gabu' => '\$_SERVER[\\'ZOMEU\\']'),
CONF;
		$tmpConfigNewContentBefore = preg_replace('/\$MyModuleSettings = array\(/', $expected_line, $tmpConfigNewContentBefore);

		//add few dynamic configurations in MyModules section
		$expected_line = <<< CONF
	'addons' => array(
		'user rights' => 'addons/userrights/userrightsprofile.class.inc.php',
		'user rights2' => '\$_SERVER[\\'TEST\\']'
	),
CONF;
		$tmpConfigNewContentBefore = preg_replace('/.*\'addons.*/', $expected_line, $tmpConfigNewContentBefore);

		unlink($tmpConfigFileBeforePath);
		fwrite(fopen($tmpConfigFileBeforePath, 'w'), $tmpConfigNewContentBefore);

		//write same content again
		$config = new Config($tmpConfigFileBeforePath, true);
		$config->WriteToFile($tmpConfigFileAfterPath);

		//compare
		$tmpConfigContentBefore = file_get_contents($tmpConfigFileAfterPath);
		$tmpConfigContentAfter = file_get_contents($tmpConfigFileAfterPath);
		unlink($tmpConfigFileAfterPath);
		unlink($tmpConfigFileBeforePath);
		$this->assertEquals($tmpConfigContentBefore, $tmpConfigContentAfter);
	}

	/**
	 * @throws \ConfigException
	 * @throws \CoreException
	 */
	public function testConfigWriteToFile_FromScratchInstallation()
	{
		// N°10293: the setup creates the sensitive store, keep it out of the iTop conf directory
		$sSensitiveRoot = sys_get_temp_dir().'/itop-sensitive-'.bin2hex(random_bytes(6));
		$this->SetInstanceSensitiveConfigPath($sSensitiveRoot);
		try {
			$oConfig = new Config();
			clearstatcache();
			$oTestEnv = new RunTimeEnvironment('test-phpunit');
			$oTestEnv->WriteConfigFileSafe($oConfig);
			$this->assertFileExists(SensitiveConfigStore::ForEnvironment('test-phpunit')->GetPath());
			$this->assertStringNotContainsString("'encryption_key'", file_get_contents(APPCONF.'test-phpunit/'.ITOP_CONFIG_FILE));
		} finally {
			$this->RestoreInstanceLocalFile();
			$sStore = $sSensitiveRoot.'/test-phpunit/'.SensitiveConfigStore::FILE_NAME;
			if (is_file($sStore)) {
				@chmod($sStore, 0600);
				unlink($sStore);
				rmdir(dirname($sStore));
				rmdir($sSensitiveRoot);
			}
		}
	}
}
