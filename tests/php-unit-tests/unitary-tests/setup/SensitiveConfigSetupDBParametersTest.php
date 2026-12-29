<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use CheckResult;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use Dict;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Parameters;
use PHPParameters;
use SetupPage;
use SetupUtils;
use WizardController;
use WizStepInstallMiscParams;
use WizStepInstallOrUpgrade;
use WizStepUpgradeMiscParams;
use WizStepSummary;

require_once __DIR__.'/SensitiveConfigProductionStoreTrait.php';

/**
 * N°10293: with separate administration of sensitive configuration, the database parameters of an upgrade
 * are read on the server side and never sent to the browser.
 *
 * @since 3.2.5 N°10293
 */
class SensitiveConfigSetupDBParametersTest extends ItopTestCase
{
	use SensitiveConfigProductionStoreTrait;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('setup/setuputils.class.inc.php');
		$this->RequireOnceItopFile('setup/setuppage.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardcontroller.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardsteps.class.inc.php');
		$this->SetUpSensitiveProductionRoot();
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		$this->TearDownSensitiveProductionRoot();
		parent::tearDown();
	}

	/** @since 3.2.5 N°10293 */
	private function MakeUpgradeWizard(bool $bWithMarker): WizardController
	{
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$oWizard->SetParameter('install_mode', 'upgrade');
		$oWizard->SetParameter('previous_version_dir', APPROOT);
		$oWizard->SetParameter('db_server', 'browser-server');
		$oWizard->SetParameter('db_user', 'browser-user');
		$oWizard->SetParameter('db_pwd', 'BROWSER_PWD');
		$oWizard->SetParameter('db_name', 'browser-name');
		$oWizard->SetParameter('db_prefix', '');
		if ($bWithMarker) {
			$oWizard->SetParameter(Parameters::DB_FROM_SENSITIVE_CONFIG, '1');
		}

		return $oWizard;
	}

	/** @since 3.2.5 N°10293 */
	public function testDBIsManagedBySensitiveConfigOnlyForThisInstance(): void
	{
		$this->ActivateSensitiveProductionStore();
		$this->assertTrue(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT));
		$this->assertTrue(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT.'setup/..'));
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(sys_get_temp_dir()), 'Another instance');
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(''));
	}

	/** @since 3.2.5 N°10293 */
	private function GetClassicDBPassword(): string
	{
		return (string)(new Config(APPCONF.'production/'.ITOP_CONFIG_FILE))->Get('db_pwd');
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDBParametersFromSensitiveConfigReadsTheStore(): void
	{
		$this->ActivateSensitiveProductionStore();
		$aDBParams = SetupUtils::GetDBParametersFromSensitiveConfig();
		$this->assertSame('WITNESS_DB_PWD', $aDBParams['db_pwd']);
		$this->assertSame(['db_server', 'db_user', 'db_pwd', 'db_name', 'db_prefix', 'db_tls_enabled', 'db_tls_ca'], array_keys($aDBParams));
	}

	/** @since 3.2.5 N°10293 */
	public function testReadingTheParametersDoesNotWriteTheSensitiveConfigurationFile(): void
	{
		$this->ActivateSensitiveProductionStore();
		$sStore = $this->GetSensitiveProductionStorePath();
		$sContent = file_get_contents($sStore);
		$oSetupUtils = new class () extends SetupUtils {
			public static array $aMoves = [];

			public static function MoveSensitiveParametersToStore(string $sEnvironment = 'production'): array
			{
				static::$aMoves[] = $sEnvironment;

				return [];
			}
		};
		$sClass = get_class($oSetupUtils);

		$sClass::GetDBParametersFromSensitiveConfig();
		$sClass::GetParameterFromSensitiveConfig('db_host');

		$this->assertSame([], $sClass::$aMoves, 'The sensitive configuration file is only written when the setup is confirmed');
		$this->assertSame($sContent, file_get_contents($sStore));
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDBParametersFromSensitiveConfigReadsTheConfigurationFileWithoutStore(): void
	{
		$aDBParams = SetupUtils::GetDBParametersFromSensitiveConfig();
		$this->assertSame($this->GetClassicDBPassword(), $aDBParams['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDBParametersFromSensitiveConfigReadsTheConfigurationFileWhenTheLocationIsInvalid(): void
	{
		$sClassicPwd = $this->GetClassicDBPassword();
		$this->SetInstanceSensitiveConfigPath('relative/path');

		$this->assertSame($sClassicPwd, SetupUtils::GetDBParametersFromSensitiveConfig()['db_pwd']);
	}

	/**
	 * Environment with a configuration file holding sensitive parameters, and a sensitive configuration file that does not have all of them
	 *
	 * @since 3.2.5 N°10293
	 */
	private function CreateIncompleteEnvironment(): string
	{
		$sEnv = 'move-test-'.bin2hex(random_bytes(4));
		mkdir(APPCONF.$sEnv, 0700);
		mkdir($this->sSensitiveRoot.'/'.$sEnv, 0700);
		file_put_contents(APPCONF.$sEnv.'/config-itop.php', "<?php\n\$MySettings = ['db_pwd' => 'FILE_PWD', 'db_host' => 'file-host', 'db_user' => 'file-user', 'app_icon_url' => 'http://file/'];\n\$MyModuleSettings = [];\n\$MyModules = ['addons' => ['user rights' => 'addons/userrights/userrightsprofile.class.inc.php']];\n");
		file_put_contents($this->sSensitiveRoot.'/'.$sEnv.'/sensitive-config-itop.yml', "db_pwd: STORE_PWD\nencryption_key: STORE_KEY\n");

		return $sEnv;
	}

	/** @since 3.2.5 N°10293 */
	private function RemoveIncompleteEnvironment(string $sEnv): void
	{
		array_map('unlink', glob($this->sSensitiveRoot.'/'.$sEnv.'/{,.}*[!.]', GLOB_BRACE));
		rmdir($this->sSensitiveRoot.'/'.$sEnv);
		array_map('unlink', glob(APPCONF.$sEnv.'/*'));
		rmdir(APPCONF.$sEnv);
	}

	/** @since 3.2.5 N°10293 */
	public function testMoveSensitiveParametersToStoreAddsTheParametersOnlyInTheConfigurationFile(): void
	{
		$sEnv = $this->CreateIncompleteEnvironment();
		try {
			$this->assertSame(['db_host', 'db_user'], SetupUtils::MoveSensitiveParametersToStore($sEnv));

			$aStore = (new SensitiveConfigStore($this->sSensitiveRoot.'/'.$sEnv.'/sensitive-config-itop.yml'))->GetRawValues();
			$this->assertSame('STORE_PWD', $aStore['db_pwd'], 'The value of the sensitive configuration file wins');
			$this->assertSame('file-host', $aStore['db_host']);
			$this->assertSame('file-user', $aStore['db_user']);
			$this->assertArrayNotHasKey('app_icon_url', $aStore, 'Not a sensitive parameter');
			$this->assertSame([], SetupUtils::MoveSensitiveParametersToStore($sEnv), 'Nothing left to add');
		} finally {
			$this->RemoveIncompleteEnvironment($sEnv);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreIsInformativeWhenTheSetupCanAddTheParameters(): void
	{
		$sEnv = $this->CreateIncompleteEnvironment();
		try {
			$aResults = SetupUtils::CheckSensitiveConfigStore($sEnv);
			// The file belongs to the current user: first reported as writable
			$this->assertCount(2, $aResults);
			$this->assertTrue(array_shift($aResults)->bSecurityIssue);
			$this->assertSame(CheckResult::INFO, $aResults[0]->iSeverity);
			$this->assertFalse($aResults[0]->bSecurityIssue);
			$this->assertStringContainsString('db_host, db_user', $aResults[0]->sLabel);
			$this->assertStringNotContainsString('file-host', $aResults[0]->sLabel);
		} finally {
			$this->RemoveIncompleteEnvironment($sEnv);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckSensitiveConfigStoreIsAWarningWhenTheSetupCannotAddTheParameters(): void
	{
		if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
			$this->markTestSkipped('The directory cannot be made read-only for root');
		}
		$sEnv = $this->CreateIncompleteEnvironment();
		$sDir = $this->sSensitiveRoot.'/'.$sEnv;
		chmod($sDir, 0500);
		try {
			$aResults = SetupUtils::CheckSensitiveConfigStore($sEnv);
			// The file belongs to the current user: first reported as writable
			$this->assertCount(2, $aResults);
			$this->assertTrue(array_shift($aResults)->bSecurityIssue);
			$this->assertSame(CheckResult::WARNING, $aResults[0]->iSeverity);
			$this->assertTrue($aResults[0]->bSecurityIssue);
			$this->assertStringContainsString('db_host, db_user', $aResults[0]->sLabel);
			$this->assertStringNotContainsString('file-host', $aResults[0]->sLabel);
		} finally {
			chmod($sDir, 0700);
			$this->RemoveIncompleteEnvironment($sEnv);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testWizardReadsDBParametersOnTheServerSide(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oWizard = $this->MakeUpgradeWizard(true);
		$this->assertTrue($oWizard->IsDBManagedBySensitiveConfig());
		$this->assertSame('WITNESS_DB_PWD', $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testWizardMarkerReadsTheDBParametersOnTheServerSideWithoutStore(): void
	{
		$oWizard = $this->MakeUpgradeWizard(true);
		$this->assertTrue($oWizard->IsDBManagedBySensitiveConfig());
		$this->assertSame($this->GetClassicDBPassword(), $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testWizardWithoutMarkerKeepsTheClassicBehavior(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oWizard = $this->MakeUpgradeWizard(false);
		$this->assertFalse($oWizard->IsDBManagedBySensitiveConfig());
		$this->assertSame('BROWSER_PWD', $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testInstallerReadsDBParametersOnTheServerSideWhenMarked(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => ['server' => '', 'user' => '', 'pwd' => '', 'name' => '', 'prefix' => '', 'db_tls_enabled' => false, 'db_tls_ca' => '', Parameters::DB_FROM_SENSITIVE_CONFIG => true]]);
		$this->assertSame('WITNESS_DB_PWD', $oParams->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testInstallerMarkerReadsTheConfigurationFileWithoutStore(): void
	{
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => [Parameters::DB_FROM_SENSITIVE_CONFIG => true]]);
		$this->assertSame($this->GetClassicDBPassword(), $oParams->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testInstallerWithoutMarkerKeepsTheGivenDBParameters(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => ['server' => 's', 'user' => 'u', 'pwd' => 'GIVEN_PWD', 'name' => 'n', 'prefix' => '', 'db_tls_enabled' => false, 'db_tls_ca' => '']]);
		$this->assertSame('GIVEN_PWD', $oParams->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.5 N°10293 */
	public function testSummaryNeverSendsTheDBParametersToTheBrowser(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oStep = new WizStepSummary($this->MakeUpgradeWizard(true), '');
		$aInstallParams = $this->InvokeNonPublicMethod(WizStepSummary::class, 'BuildConfig', $oStep, []);
		$this->assertTrue($aInstallParams['database'][Parameters::DB_FROM_SENSITIVE_CONFIG]);
		$sJson = json_encode($aInstallParams);
		$this->assertStringNotContainsString('WITNESS', $sJson);
		$this->assertStringNotContainsString('BROWSER', $sJson);
	}

	/** @since 3.2.5 N°10293 */
	public function testSummaryKeepsTheDBParametersWithoutSensitiveConfig(): void
	{
		$oStep = new WizStepSummary($this->MakeUpgradeWizard(false), '');
		$aInstallParams = $this->InvokeNonPublicMethod(WizStepSummary::class, 'BuildConfig', $oStep, []);
		$this->assertSame('BROWSER_PWD', $aInstallParams['database']['pwd']);
		$this->assertArrayNotHasKey(Parameters::DB_FROM_SENSITIVE_CONFIG, $aInstallParams['database']);
	}

	/** @since 3.2.5 N°10293 */
	public function testUpgradeChoiceKeepsOnlyTheMarkerInTheWizardContext(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$_REQUEST = ['install_mode' => 'upgrade', 'previous_version_dir' => APPROOT, 'db_pwd' => 'POSTED_PWD', 'db_server' => 'posted-server'];
		try {
			(new WizStepInstallOrUpgrade($oWizard, ''))->ProcessParams(true);
		} finally {
			$_REQUEST = [];
		}
		$this->assertSame('1', $oWizard->GetParameter(Parameters::DB_FROM_SENSITIVE_CONFIG));
		$this->assertSame('', $oWizard->GetParameter('db_pwd'));
		$this->assertSame('', $oWizard->GetParameter('db_server'));
	}

	/** @since 3.2.5 N°10293 */
	public function testUpgradeChoiceDoesNotDisplayTheDBParameters(): void
	{
		$this->ActivateSensitiveProductionStore();
		$sHtml = '';
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['add', 'p', 'AddUiBlock', 'add_ready_script'])->getMock();
		$oPage->method('add')->willReturnCallback(function ($sContent) use (&$sHtml) {
			$sHtml .= $sContent;
			return null;
		});
		$oPage->method('p')->willReturnCallback(function ($sContent) use (&$sHtml) {
			$sHtml .= $sContent;
			return null;
		});
		$oPage->method('add_ready_script')->willReturnCallback(function ($sContent) use (&$sHtml) {
			$sHtml .= $sContent;
			return null;
		});
		(new WizStepInstallOrUpgrade(new WizardController(WizStepInstallOrUpgrade::class), ''))->Display($oPage);
		$this->assertStringContainsString('id="'.Parameters::DB_FROM_SENSITIVE_CONFIG.'"', $sHtml);
		$this->assertStringNotContainsString('id="db_pwd"', $sHtml);
		$this->assertStringNotContainsString('id="db_server"', $sHtml);
		$this->assertStringNotContainsString('WITNESS', $sHtml);
		$this->assertStringNotContainsString('id="sensitive_config"', $sHtml, 'The section is only displayed until the sensitive parameters file exists');
		$this->assertStringNotContainsString(Dict::S('Setup:SensitiveConfig:DBParameters'), $sHtml, 'The migration already took place');
	}

	/** @since 3.2.5 N°10293 */
	public function testLastStepWarnsAboutTheSensitiveParametersToMove(): void
	{
		$oStep = new class (new WizardController(WizStepInstallOrUpgrade::class), '') extends \WizStepDone {
			public function Display(\WebPage $oPage)
			{
				foreach ([[], ['my-module.<b>key']] as $aKeys) {
					$oConfig = new class ($aKeys) extends \Config {
						public function __construct(private array $aKeys)
						{
						}

						public function GetSensitiveKeysReadFromConfigFile(): array
						{
							return $this->aKeys;
						}
					};
					$oPage->add('['.count($aKeys).']');
					$this->DisplaySensitiveParametersToMove($oPage, $oConfig);
				}
			}
		};
		$sHtml = $this->DisplayStep($oStep);
		$this->assertStringStartsWith('[0][1]<div class="message message-warning">', $sHtml);
		$this->assertStringContainsString('<code>my-module.&lt;b&gt;key</code>', $sHtml);
		$this->assertStringContainsString('validate-sensitive-config.php --fix', $sHtml);
	}

	/**
	 * @since 3.2.5 N°10293
	 * @return string HTML added to the page by the step
	 */
	private function DisplayStep(\WizardStep $oStep): string
	{
		$sHtml = '';
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['add', 'p', 'AddUiBlock', 'add_ready_script', 'add_script'])->getMock();
		foreach (['add', 'p', 'add_ready_script'] as $sMethod) {
			$oPage->method($sMethod)->willReturnCallback(function ($sContent) use (&$sHtml) {
				$sHtml .= $sContent;
				return null;
			});
		}
		$oStep->Display($oPage);

		return $sHtml;
	}

	/** @since 3.2.5 N°10293 */
	public function testUpgradeMiscParamsDisplaysTheSensitiveSectionWhenTheFileIsMissing(): void
	{
		$sHtml = $this->DisplayStep(new WizStepUpgradeMiscParams($this->MakeUpgradeWizard(true), ''));
		$this->assertStringContainsString('id="sensitive_config"', $sHtml);
		$this->assertStringContainsString('name="sensitive_config_path"', $sHtml);
		$this->assertStringContainsString('<dialog id="sensitive_config_modal"', $sHtml);
		$iSection = strpos($sHtml, 'id="sensitive_config"');
		$iDBMessage = strpos($sHtml, Dict::S('Setup:SensitiveConfig:DBParameters'));
		$this->assertNotFalse($iDBMessage, 'The database message is displayed');
		$this->assertGreaterThan($iSection, $iDBMessage, 'The database message is inside the section');
		$this->assertLessThan(strpos($sHtml, '</fieldset>', $iSection), $iDBMessage);
		$this->assertStringContainsString('<code>db_pwd</code>', $sHtml);
		$this->assertStringNotContainsString('id="db_pwd"', $sHtml);
	}

	/** @since 3.2.5 N°10293 */
	public function testInstallMiscParamsDisplaysTheSensitiveSectionAfterTheSampleData(): void
	{
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$oWizard->SetParameter('install_mode', 'install');
		$sHtml = $this->DisplayStep(new WizStepInstallMiscParams($oWizard, ''));
		$iSampleData = strpos($sHtml, 'name="sample_data"');
		$iSection = strpos($sHtml, 'id="sensitive_config"');
		$this->assertNotFalse($iSection);
		$this->assertGreaterThan($iSampleData, $iSection);
		$this->assertStringNotContainsString(Dict::S('Setup:SensitiveConfig:DBParameters'), $sHtml, 'Only relevant to an upgrade');
	}

	/** @since 3.2.5 N°10293 */
	public function testMiscParamsDoNotDisplayTheSensitiveSectionOnceTheFileExists(): void
	{
		$this->ActivateSensitiveProductionStore();
		$this->assertStringNotContainsString('id="sensitive_config"', $this->DisplayStep(new WizStepUpgradeMiscParams($this->MakeUpgradeWizard(true), '')));
	}

	/** @since 3.2.5 N°10293 */
	public function testUpgradeChoiceNoLongerDisplaysTheSensitiveSection(): void
	{
		$sHtml = '';
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['add', 'p', 'AddUiBlock', 'add_ready_script'])->getMock();
		foreach (['add', 'p', 'add_ready_script'] as $sMethod) {
			$oPage->method($sMethod)->willReturnCallback(function ($sContent) use (&$sHtml) {
				$sHtml .= $sContent;
				return null;
			});
		}
		(new WizStepInstallOrUpgrade(new WizardController(WizStepInstallOrUpgrade::class), ''))->Display($oPage);
		$this->assertStringNotContainsString('id="sensitive_config"', $sHtml);
	}

	/** @since 3.2.5 N°10293 */
	public function testMiscParamsBlockAnInvalidSensitiveConfigLocationOnlyWhileTheFileIsMissing(): void
	{
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$_REQUEST = ['sensitive_config_path' => 'relative/path'];
		try {
			$this->assertFalse((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams());
			$this->assertFalse((new WizStepUpgradeMiscParams($oWizard, ''))->ValidateParams());
			$_REQUEST = ['sensitive_config_path' => ''];
			$this->assertTrue((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams());
			$this->assertSame('', $oWizard->GetParameter('sensitive_config_path'));

			$this->ActivateSensitiveProductionStore();
			$_REQUEST = ['sensitive_config_path' => 'relative/path'];
			$this->assertTrue((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams(), 'Not checked once the file exists');
		} finally {
			$_REQUEST = [];
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testDBParametersConflictingWithAnExistingSensitiveConfigAreReportedByName(): void
	{
		$aParameters = ['db_server' => 'localhost', 'db_user' => 'itop', 'db_pwd' => 'other', 'db_name' => 'itop', 'db_prefix' => '', 'db_tls_enabled' => '0'];
		$this->assertSame([], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aParameters), 'No file, nothing to compare');

		$this->ActivateSensitiveProductionStore();
		$this->assertSame(['db_pwd'], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aParameters), 'Only the parameters present in the file are compared');
		$aParameters['db_pwd'] = 'WITNESS_DB_PWD';
		$this->assertSame([], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aParameters));
	}

	/** @since 3.2.5 N°10293 */
	public function testDBNameAndPrefixAreComparedAsChosenInTheWizard(): void
	{
		file_put_contents($this->GetSensitiveProductionStorePath(), "db_name: 'itop'\ndb_subname: 'it_'\n");
		$aNewDatabase = ['db_name' => '', 'db_new_name' => 'itop', 'create_db' => 'yes', 'db_prefix' => 'it_'];
		$this->assertSame([], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aNewDatabase), 'The new database name is the one compared');

		$aExistingDatabase = ['db_name' => 'other', 'db_new_name' => 'itop', 'create_db' => 'no', 'db_prefix' => 'it_'];
		$this->assertSame(['db_name'], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aExistingDatabase), 'The new database name is ignored when an existing database is selected');

		$aExistingDatabase['db_name'] = 'itop';
		$aExistingDatabase['db_prefix'] = '';
		$this->assertSame(['db_subname'], SetupUtils::GetDBParametersConflictingWithSensitiveConfig($aExistingDatabase));
	}

	/** @since 3.2.5 N°10293 */
	public function testDictionaryEntriesOfTheSensitiveConfigAreFormattable(): void
	{
		SetupUtils::LoadSetupDictionaryEntries();
		$this->assertStringContainsString('db_host, db_user', Dict::Format('Setup:SensitiveConfig:Check:DBConflict', 'db_host, db_user'));

		foreach (glob(APPROOT.'dictionaries/*.dictionary.itop.setup.php') as $sFile) {
			foreach (file($sFile) as $sLine) {
				if (str_contains($sLine, "'Setup:SensitiveConfig:")) {
					$this->assertDoesNotMatchRegularExpression('/%\d+\\\\\$/', $sLine, basename($sFile).': escaped placeholder');
				}
			}
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testConfigParamsUseTheNewDatabaseNameOnlyForAnInstallation(): void
	{
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$oWizard->SetParameter('db_name', 'listed_database');
		$oWizard->SetParameter('db_new_name', 'new_database');
		$oWizard->SetParameter('install_mode', 'install');
		$this->assertSame('new_database', $oWizard->GetParamForConfigArray()['db_name']);

		$oWizard->SetParameter('install_mode', 'upgrade');
		$this->assertSame('listed_database', $oWizard->GetParamForConfigArray()['db_name']);
	}

	/** @since 3.2.5 N°10293 */
	public function testSensitiveParametersOfTheUpgradeAreNeitherDisplayedNorStored(): void
	{
		$this->ActivateSensitiveProductionStore();
		$sLocalFile = SensitiveParameters::GetDefaultLocalFilePath();
		$sLocalContent = preg_replace('/^[+-]?graphviz_path\s*$\n?/m', '', file_get_contents($sLocalFile));
		file_put_contents($sLocalFile, $sLocalContent."-graphviz_path\n");
		$oWizard = $this->MakeUpgradeWizard(true);
		$oWizard->SetParameter('graphviz_path', '/browser/dot');

		$sHtml = $this->DisplayStep(new WizStepUpgradeMiscParams($oWizard, ''));
		$this->assertStringContainsString('id="graphviz_path"', $sHtml, 'Not sensitive: asked as usual');
		$this->assertFalse($oWizard->IsParameterManagedBySensitiveConfig('graphviz_path'));

		file_put_contents($sLocalFile, $sLocalContent."+graphviz_path\n");
		$this->assertTrue($oWizard->IsParameterManagedBySensitiveConfig('graphviz_path'));
		$this->assertFalse($oWizard->IsParameterManagedBySensitiveConfig('db_name'), 'Not one of the parameters handled by this mechanism');
		$this->assertFalse($this->MakeUpgradeWizard(false)->IsParameterManagedBySensitiveConfig('graphviz_path'), 'The marker is required');
		$sHtml = $this->DisplayStep(new WizStepUpgradeMiscParams($oWizard, ''));
		$this->assertStringNotContainsString('id="graphviz_path"', $sHtml);
		$this->assertStringNotContainsString('<legend>Path to Graphviz', $sHtml);

		(new WizStepUpgradeMiscParams($oWizard, ''))->ProcessParams();
		$this->assertSame('', $oWizard->GetParameter('graphviz_path'), 'Never kept in the context sent to the browser');
	}
}
