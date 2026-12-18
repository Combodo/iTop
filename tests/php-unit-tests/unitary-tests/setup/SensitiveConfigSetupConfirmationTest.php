<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigSentMailTrait;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use SetupPage;
use WizardController;
use WizardStep;
use WizStepInstallMiscParams;
use WizStepInstallOrUpgrade;
use WizStepSummary;
use WizStepUpgradeMiscParams;

require_once __DIR__.'/SensitiveConfigProductionStoreTrait.php';
require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigSentMailTrait.php';

/**
 * N°10293: the setup writes nothing (sensitive configuration file, local file, generated file, configuration file) and
 * sends no email until the user confirms the installation on the summary step.
 *
 * @since 3.2.5 N°10293
 */
class SensitiveConfigSetupConfirmationTest extends ItopTestCase
{
	use SensitiveConfigProductionStoreTrait;
	use SensitiveConfigSentMailTrait;

	private const ADMIN = 'sysadmin@example.com';

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('setup/setuputils.class.inc.php');
		$this->RequireOnceItopFile('setup/setuppage.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardcontroller.class.inc.php');
		$this->RequireOnceItopFile('setup/wizardsteps.class.inc.php');
		$this->RequireOnceItopFile('core/email.class.inc.php');
		$this->RedirectEmailsToTheMailLog();
		$this->SetUpSensitiveProductionRoot();
	}

	protected function tearDown(): void
	{
		$this->TearDownSensitiveProductionRoot();
		$this->RestoreEmailConfiguration();
		parent::tearDown();
	}

	/** @return array<string, string|null|string[]> checksum of every file the setup may write, or the content of the directories of the store */
	private function TakeSnapshot(): array
	{
		$aSnapshot = [];
		$aFiles = [
			SensitiveParameters::GetDefaultLocalFilePath(),
			SensitiveParameters::GetDefaultMaterializedFilePath(),
			APPCONF.'production/'.ITOP_CONFIG_FILE,
			$this->GetSensitiveProductionStorePath(),
		];
		foreach ($aFiles as $sFile) {
			$aSnapshot[$sFile] = is_file($sFile) ? md5_file($sFile) : null;
		}
		foreach ([$this->sSensitiveRoot, $this->sSensitiveRoot.'/production'] as $sDir) {
			$aSnapshot[$sDir] = scandir($sDir);
		}

		return $aSnapshot;
	}

	private function MakePage(string &$sHtml): SetupPage
	{
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['add', 'p', 'AddUiBlock', 'add_ready_script', 'add_script'])->getMock();
		foreach (['add', 'p', 'add_ready_script'] as $sMethod) {
			$oPage->method($sMethod)->willReturnCallback(function ($sContent) use (&$sHtml) {
				$sHtml .= $sContent;

				return null;
			});
		}

		return $oPage;
	}

	/**
	 * Everything the user goes through before pressing "Install": display, validation, asynchronous checks and the content of the summary
	 *
	 * @return array the installation parameters sent to the installer
	 */
	private function GoThroughTheWizard(WizardController $oWizard, WizardStep $oMiscParamsStep, array $aInput): array
	{
		$_REQUEST = $aInput;
		try {
			$sHtml = '';
			$oMiscParamsStep->Display($this->MakePage($sHtml));
			$oMiscParamsStep->AsyncAction($this->MakePage($sHtml), 'check_sensitive_config', $aInput);
			$this->assertTrue($oMiscParamsStep->ValidateParams());
			$oMiscParamsStep->ProcessParams();
		} finally {
			$_REQUEST = [];
		}
		$this->assertStringContainsString('id="sensitive_config"', $sHtml, 'The section is displayed: the user has been through it');

		$oSummary = new WizStepSummary($oWizard, '');
		$oSummary->ProcessParams();

		return $this->InvokeNonPublicMethod(WizStepSummary::class, 'BuildConfig', $oSummary, []);
	}

	/** @since 3.2.5 N°10293 */
	public function testNothingIsWrittenOnInstallBeforeTheInstallationIsConfirmed(): void
	{
		$aSnapshot = $this->TakeSnapshot();
		$aInput = ['sensitive_config_path' => $this->sSensitiveRoot, 'sensitive_admin_emails' => self::ADMIN];
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$oWizard->SetParameter('install_mode', 'install');

		$aInstallParams = $this->GoThroughTheWizard($oWizard, new WizStepInstallMiscParams($oWizard, ''), $aInput);

		$this->assertSame(['path' => $this->sSensitiveRoot, 'admin_emails' => self::ADMIN], $aInstallParams['sensitive_config'], 'Only handed over to the installer');
		$this->assertSame($aSnapshot, $this->TakeSnapshot());
		$this->assertSame('', $this->GetSentMail());
	}

	/** @since 3.2.5 N°10293 */
	public function testNothingIsWrittenOnUpgradeBeforeTheInstallationIsConfirmed(): void
	{
		$aSnapshot = $this->TakeSnapshot();
		$aInput = ['sensitive_config_path' => $this->sSensitiveRoot, 'sensitive_admin_emails' => self::ADMIN];
		$oWizard = new WizardController(WizStepInstallOrUpgrade::class);
		$oWizard->SetParameter('install_mode', 'upgrade');
		$oWizard->SetParameter('previous_version_dir', APPROOT);

		$aInstallParams = $this->GoThroughTheWizard($oWizard, new WizStepUpgradeMiscParams($oWizard, ''), $aInput);

		$this->assertSame(['path' => $this->sSensitiveRoot, 'admin_emails' => self::ADMIN], $aInstallParams['sensitive_config']);
		$this->assertSame($aSnapshot, $this->TakeSnapshot());
		$this->assertSame('', $this->GetSentMail());
	}
}
