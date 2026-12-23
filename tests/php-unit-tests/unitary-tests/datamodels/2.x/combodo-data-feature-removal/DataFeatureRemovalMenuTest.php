<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Module\DataFeatureRemoval;

use ApplicationMenu;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use UserRights;

/**
 * Check which profiles have access to the "Extension management" menu, as defined in the datamodel
 */
class DataFeatureRemovalMenuTest extends ItopDataTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->SkipIfModuleNotPresent('combodo-data-feature-removal');
	}

	/**
	 * @dataProvider ProfileProvider
	 */
	public function testMenuIsEnabledAccordingToProfile(string $sProfile, bool $bExpectedEnabled): void
	{
		// Given
		$sLogin = uniqid('DataFeatureRemovalMenuTest');
		$this->CreateContactlessUser($sLogin, self::$aURP_Profiles[$sProfile], 'some-fake-password!');
		$this->assertTrue(UserRights::Login($sLogin));

		// When
		$bEnabled = ApplicationMenu::IsMenuIdEnabled('DataFeatureRemovalMenu');

		// Then
		$this->assertSame($bExpectedEnabled, $bEnabled);
	}

	public function ProfileProvider(): array
	{
		return [
			'Administrator'         => ['Administrator', true],
			'SuperUser'             => ['SuperUser', true],
			'Configuration Manager' => ['Configuration Manager', false],
			'Service Desk Agent'    => ['Service Desk Agent', false],
			'Support Agent'         => ['Support Agent', false],
			'Service Manager'       => ['Service Manager', false],
			'REST Services User'    => ['REST Services User', false],
			'Portal user'           => ['Portal user', false],
		];
	}
}
