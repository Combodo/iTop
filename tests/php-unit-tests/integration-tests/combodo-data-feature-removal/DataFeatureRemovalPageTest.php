<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Module\DataFeatureRemoval;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use Dict;
use UserRights;
use utils;

/**
 * Check that the "Extension management" page follows the same rights as its menu, whatever the operation
 *
 * The page is called through HTTP as the access check ends the script
 */
class DataFeatureRemovalPageTest extends ItopDataTestCase
{
	/** Data must be committed to be visible from the HTTP calls */
	public const USE_TRANSACTION = false;

	private const AUTHENTICATION_PASSWORD = 'tagada-Secret,007';

	protected function setUp(): void
	{
		parent::setUp();
		$this->SkipIfModuleNotPresent('combodo-data-feature-removal');
	}

	/**
	 * @dataProvider OperationProvider
	 */
	public function testOperationIsNotAvailableWhenMenuIsNotAllowed(string $sOperation): void
	{
		// Given
		$sLogin = $this->GivenLoggedInUser('Support Agent');
		$sSetupTokenBefore = $this->GetSetupToken();

		// When
		$sOutput = $this->CallDataFeatureRemovalPage($sLogin, $sOperation);

		// Then
		$this->assertStringContainsString(Dict::S('UI:Login:Error:AccessRestricted'), $sOutput, "Operation '$sOperation' should not be available");
		$this->assertSame($sSetupTokenBefore, $this->GetSetupToken(), "Operation '$sOperation' should not have changed the setup token");
	}

	public function OperationProvider(): array
	{
		return [
			'default operation' => [''],
			'Main'              => ['Main'],
			'AnalysisResult'    => ['AnalysisResult'],
			'AjaxCompile'       => ['ajax_compile'],
			'AjaxRunAudit'      => ['ajax_run_audit'],
			'DoDeletion'        => ['DoDeletion'],
		];
	}

	/**
	 * @dataProvider AllowedProfileProvider
	 */
	public function testMainPageIsDisplayedWhenMenuIsAllowed(string $sProfile): void
	{
		// Given
		$sLogin = $this->GivenLoggedInUser($sProfile);

		// When
		$sOutput = $this->CallDataFeatureRemovalPage($sLogin, 'Main');

		// Then
		$this->assertSame(200, $this->aLastCurlGetInfo['http_code'], $sOutput);
		$this->assertStringNotContainsString(Dict::S('UI:Login:Error:AccessRestricted'), $sOutput);
		$this->assertStringContainsString('value="AnalysisResult"', $sOutput, 'The form to launch the analysis should be displayed');
	}

	public function AllowedProfileProvider(): array
	{
		return [
			'Administrator' => ['Administrator'],
			'SuperUser'     => ['SuperUser'],
		];
	}

	/**
	 * Also log the user in the current process, so that Dict uses the same language as the called page
	 */
	private function GivenLoggedInUser(string $sProfile): string
	{
		$sLogin = uniqid('DataFeatureRemovalPageTest');
		$this->CreateContactlessUser($sLogin, self::$aURP_Profiles[$sProfile], self::AUTHENTICATION_PASSWORD);
		$this->assertTrue(UserRights::Login($sLogin));

		return $sLogin;
	}

	/**
	 * No transaction id is sent on purpose: if the page was wrongly available, the operation would still not be processed
	 */
	private function CallDataFeatureRemovalPage(string $sLogin, string $sOperation): string
	{
		$aPostFields = [
			'auth_user' => $sLogin,
			'auth_pwd'  => self::AUTHENTICATION_PASSWORD,
		];
		if ($sOperation !== '') {
			$aPostFields['operation'] = $sOperation;
		}

		return $this->CallItopUri('pages/exec.php?exec_module=combodo-data-feature-removal&exec_page=index.php', $aPostFields);
	}

	private function GetSetupToken(): ?string
	{
		$sTokenFile = utils::GetDataPath().'setup/authent';

		return is_file($sTokenFile) ? file_get_contents($sTokenFile) : null;
	}
}
