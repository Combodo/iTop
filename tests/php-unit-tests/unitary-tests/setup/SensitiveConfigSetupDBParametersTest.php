<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use Dict;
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
	public function testGetDBParametersFromSensitiveConfigReadsTheConfigurationFileWithoutStore(): void
	{
		$aDBParams = SetupUtils::GetDBParametersFromSensitiveConfig();
		$this->assertSame($this->GetClassicDBPassword(), $aDBParams['db_pwd']);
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
		$this->assertStringContainsString('name="sensitive_admin_emails"', $sHtml);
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
		$_REQUEST = ['sensitive_config_path' => 'relative/path', 'sensitive_admin_emails' => ''];
		try {
			$this->assertFalse((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams());
			$_REQUEST = ['sensitive_config_path' => '', 'sensitive_admin_emails' => 'not-an-email'];
			$this->assertFalse((new WizStepUpgradeMiscParams($oWizard, ''))->ValidateParams());
			$_REQUEST = ['sensitive_config_path' => '', 'sensitive_admin_emails' => 'admin@example.com'];
			$this->assertTrue((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams());
			$this->assertSame('admin@example.com', $oWizard->GetParameter('sensitive_admin_emails'));

			$this->ActivateSensitiveProductionStore();
			$_REQUEST = ['sensitive_config_path' => 'relative/path'];
			$this->assertTrue((new WizStepInstallMiscParams($oWizard, ''))->ValidateParams(), 'Not checked once the file exists');
		} finally {
			$_REQUEST = [];
		}
	}
}
