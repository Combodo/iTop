<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\UI\Base\Component\DataTable;

use appUserPreferences;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableSettings;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;

/**
 * @covers \Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableSettings
 */
class DataTableSettingsTest extends ItopDataTestCase
{
	private const CLASS_ALIASES = ['Organization' => 'Organization'];

	protected function tearDown(): void
	{
		// Preferences are cached in memory, whereas their changes in DB are rolled back
		appUserPreferences::ResetPreferences();
		parent::tearDown();
	}

	public function testTreeGroupingAttrIsNotDefinedByDefault()
	{
		$this->assertNull((new DataTableSettings(self::CLASS_ALIASES))->sTreeGroupingAttr, 'Not defined means that the default of the list applies');
	}

	/**
	 * @dataProvider TreeGroupingAttrProvider
	 */
	public function testTreeGroupingAttrIsSerialized(?string $sTreeGroupingAttr)
	{
		$oSettings = DataTableSettings::GetDataModelSettings(self::CLASS_ALIASES, true, null);
		$oSettings->sTreeGroupingAttr = $sTreeGroupingAttr;

		$oLoadedSettings = new DataTableSettings(self::CLASS_ALIASES);
		$oLoadedSettings->unserialize($oSettings->serialize());

		$this->assertSame($sTreeGroupingAttr, $oLoadedSettings->sTreeGroupingAttr);
	}

	public function TreeGroupingAttrProvider(): array
	{
		return [
			'Not defined (default of the list applies)' => [null],
			'Flat list explicitly chosen' => [''],
			'Grouped as a tree' => ['parent_id'],
		];
	}

	public function testSettingsSavedBeforeTreeGroupingDoNotDefineIt()
	{
		$sSettingsWithoutTreeGrouping = serialize([
			'iDefaultPageSize' => 20,
			'aColumns' => ['Organization' => ['name' => ['checked' => true, 'disabled' => false, 'sort' => 'none']]],
		]);

		$oSettings = new DataTableSettings(self::CLASS_ALIASES);
		$oSettings->unserialize($sSettingsWithoutTreeGrouping);

		$this->assertNull($oSettings->sTreeGroupingAttr);
		$this->assertSame(20, $oSettings->iDefaultPageSize);
		$this->assertTrue($oSettings->aColumns['Organization']['name']['checked']);
	}

	/**
	 * @dataProvider TreeGroupingAttrProvider
	 */
	public function testTreeGroupingAttrIsSavedInUserPreferences(?string $sTreeGroupingAttr)
	{
		$oSettings = DataTableSettings::GetDataModelSettings(self::CLASS_ALIASES, true, null);
		$oSettings->sTableId = 'DataTableSettingsTest';
		$oSettings->sTreeGroupingAttr = $sTreeGroupingAttr;
		$oSettings->Save();

		$oTableSettings = DataTableSettings::GetTableSettings(self::CLASS_ALIASES, 'DataTableSettingsTest', true);

		$this->assertNotNull($oTableSettings, 'Settings must be saved for the table');
		$this->assertSame($sTreeGroupingAttr, $oTableSettings->sTreeGroupingAttr);
	}
}
