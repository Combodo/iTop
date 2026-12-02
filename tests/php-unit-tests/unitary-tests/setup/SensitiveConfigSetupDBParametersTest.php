<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Test\UnitTest\ItopTestCase;
use ConfigException;
use Parameters;
use PHPParameters;
use SetupPage;
use SetupUtils;
use WizardController;
use WizStepInstallOrUpgrade;
use WizStepSummary;

require_once __DIR__.'/SensitiveConfigProductionStoreTrait.php';

/**
 * N°10293: with separate administration of sensitive configuration, the database parameters of an upgrade
 * are read on the server side and never sent to the browser.
 *
 * @since 3.2.4 N°10293
 */
class SensitiveConfigSetupDBParametersTest extends ItopTestCase
{
	use SensitiveConfigProductionStoreTrait;

	/** @since 3.2.4 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('setup/setuputils.class.inc.php');
		$this->RequireOnceItopFile('setup/setuppage.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardcontroller.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardsteps.class.inc.php');
		$this->SetUpSensitiveProductionRoot();
	}

	/** @since 3.2.4 N°10293 */
	protected function tearDown(): void
	{
		$this->TearDownSensitiveProductionRoot();
		parent::tearDown();
	}

	/** @since 3.2.4 N°10293 */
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

	/** @since 3.2.4 N°10293 */
	public function testDBIsManagedBySensitiveConfigOnlyForThisInstanceWithAnActiveStore(): void
	{
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT), 'No sensitive configuration file');
		$this->ActivateSensitiveProductionStore();
		$this->assertTrue(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT));
		$this->assertTrue(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT.'setup/..'));
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(sys_get_temp_dir()), 'Another instance');
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(''));
	}

	/** @since 3.2.4 N°10293 */
	public function testDBIsNotManagedBySensitiveConfigWithAnInvalidLocation(): void
	{
		$this->SetInstanceSensitiveConfigPath('relative/path');
		$this->assertFalse(SetupUtils::IsDBManagedBySensitiveConfig(APPROOT));
	}

	/** @since 3.2.4 N°10293 */
	public function testGetDBParametersFromSensitiveConfigReadsTheStore(): void
	{
		$this->ActivateSensitiveProductionStore();
		$aDBParams = SetupUtils::GetDBParametersFromSensitiveConfig();
		$this->assertSame('WITNESS_DB_PWD', $aDBParams['db_pwd']);
		$this->assertSame(['db_server', 'db_user', 'db_pwd', 'db_name', 'db_prefix', 'db_tls_enabled', 'db_tls_ca'], array_keys($aDBParams));
	}

	/** @since 3.2.4 N°10293 */
	public function testGetDBParametersFromSensitiveConfigRequiresAnActiveStore(): void
	{
		$this->expectException(ConfigException::class);
		SetupUtils::GetDBParametersFromSensitiveConfig();
	}

	/** @since 3.2.4 N°10293 */
	public function testWizardReadsDBParametersOnTheServerSide(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oWizard = $this->MakeUpgradeWizard(true);
		$this->assertTrue($oWizard->IsDBManagedBySensitiveConfig());
		$this->assertSame('WITNESS_DB_PWD', $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.4 N°10293 */
	public function testWizardMarkerAloneDoesNotChangeTheDBParameters(): void
	{
		$oWizard = $this->MakeUpgradeWizard(true);
		$this->assertFalse($oWizard->IsDBManagedBySensitiveConfig(), 'The store is not active');
		$this->assertSame('BROWSER_PWD', $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.4 N°10293 */
	public function testWizardWithoutMarkerKeepsTheClassicBehavior(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oWizard = $this->MakeUpgradeWizard(false);
		$this->assertFalse($oWizard->IsDBManagedBySensitiveConfig());
		$this->assertSame('BROWSER_PWD', $oWizard->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.4 N°10293 */
	public function testInstallerReadsDBParametersOnTheServerSideWhenMarked(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => ['server' => '', 'user' => '', 'pwd' => '', 'name' => '', 'prefix' => '', 'db_tls_enabled' => false, 'db_tls_ca' => '', Parameters::DB_FROM_SENSITIVE_CONFIG => true]]);
		$this->assertSame('WITNESS_DB_PWD', $oParams->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.4 N°10293 */
	public function testInstallerMarkerRequiresAnActiveStore(): void
	{
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => [Parameters::DB_FROM_SENSITIVE_CONFIG => true]]);
		$this->expectException(ConfigException::class);
		$oParams->GetParamForConfigArray();
	}

	/** @since 3.2.4 N°10293 */
	public function testInstallerWithoutMarkerKeepsTheGivenDBParameters(): void
	{
		$this->ActivateSensitiveProductionStore();
		$oParams = new PHPParameters();
		$oParams->LoadFromHash(['mode' => 'upgrade', 'database' => ['server' => 's', 'user' => 'u', 'pwd' => 'GIVEN_PWD', 'name' => 'n', 'prefix' => '', 'db_tls_enabled' => false, 'db_tls_ca' => '']]);
		$this->assertSame('GIVEN_PWD', $oParams->GetParamForConfigArray()['db_pwd']);
	}

	/** @since 3.2.4 N°10293 */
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

	/** @since 3.2.4 N°10293 */
	public function testSummaryKeepsTheDBParametersWithoutSensitiveConfig(): void
	{
		$oStep = new WizStepSummary($this->MakeUpgradeWizard(false), '');
		$aInstallParams = $this->InvokeNonPublicMethod(WizStepSummary::class, 'BuildConfig', $oStep, []);
		$this->assertSame('BROWSER_PWD', $aInstallParams['database']['pwd']);
		$this->assertArrayNotHasKey(Parameters::DB_FROM_SENSITIVE_CONFIG, $aInstallParams['database']);
	}

	/** @since 3.2.4 N°10293 */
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

	/** @since 3.2.4 N°10293 */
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
}
