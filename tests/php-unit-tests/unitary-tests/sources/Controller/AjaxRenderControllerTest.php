<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Controller;

use appUserPreferences;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableSettings;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableTreeGrouping;
use Combodo\iTop\Controller\AjaxRenderController;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DBObjectSearch;
use DBObjectSet;

/**
 * Tree grouping of objects lists in the rows sent to the browser
 *
 * @covers \Combodo\iTop\Controller\AjaxRenderController
 */
class AjaxRenderControllerTest extends ItopDataTestCase
{
	private const CLASS_ALIASES = ['Organization' => 'Organization'];

	/** @var string Prefix of the organizations names, to isolate them from existing data */
	private string $sOrgNamePrefix;
	/** @var array IDs of the organizations of the fixture, by their short name (A, A1, A11, B) */
	private array $aOrgIds = [];

	protected function setUp(): void
	{
		parent::setUp();

		// Hierarchy: A > A1 > A11, and B
		$this->sOrgNamePrefix = 'AjaxRenderControllerTest-'.uniqid().'-';
		foreach (['A' => null, 'A1' => 'A', 'A11' => 'A1', 'B' => null] as $sShortName => $sParentShortName) {
			$aValues = ['name' => $this->sOrgNamePrefix.$sShortName];
			if ($sParentShortName !== null) {
				$aValues['parent_id'] = $this->aOrgIds[$sParentShortName];
			}
			$this->aOrgIds[$sShortName] = (int) $this->createObject('Organization', $aValues)->GetKey();
		}
	}

	protected function tearDown(): void
	{
		$_REQUEST = [];
		// Preferences are cached in memory, whereas their changes in DB are rolled back
		appUserPreferences::ResetPreferences();
		parent::tearDown();
	}

	/**
	 * @param string[] $aShortNames Organizations of the fixture to select
	 */
	private function GetFilter(array $aShortNames): DBObjectSearch
	{
		$aIds = [];
		foreach ($aShortNames as $sShortName) {
			$aIds[] = $this->aOrgIds[$sShortName];
		}
		$oFilter = new DBObjectSearch('Organization');
		$oFilter->AddCondition('id', $aIds, 'IN');

		return $oFilter;
	}

	/**
	 * @return array Rows indexed by organization short name
	 */
	private function IndexRowsByShortName(array $aRows): array
	{
		$aIndexedRows = [];
		foreach ($aRows as $aRow) {
			$aIndexedRows[substr($aRow['Organization/friendlyname'], strlen($this->sOrgNamePrefix))] = $aRow;
		}
		ksort($aIndexedRows);

		return $aIndexedRows;
	}

	public function testGetDataForTableAttachesRowsToTheirNearestDisplayedAncestor()
	{
		$oSet = new DBObjectSet($this->GetFilter(['A', 'A11', 'B']));
		$aColumnsToLoad = ['Organization' => ['name', 'parent_id']];
		$oSet->OptimizeColumnLoad($aColumnsToLoad);

		$aResult = AjaxRenderController::GetDataForTable($oSet, self::CLASS_ALIASES, $aColumnsToLoad, 'Organization/_key_', [], 1, 'parent_id');

		$aRows = $this->IndexRowsByShortName($aResult['data']);
		$this->assertSame(['A', 'A11', 'B'], array_keys($aRows));
		foreach ($aRows as $sShortName => $aRow) {
			$this->assertSame($this->aOrgIds[$sShortName], $aRow[DataTableTreeGrouping::ROW_KEY_NODE_ID], "Node ID of $sShortName");
		}
		$this->assertSame(0, $aRows['A'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID], 'A is a root');
		$this->assertSame($this->aOrgIds['A'], $aRows['A11'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID], 'A11 is attached to A as A1 is not displayed');
		$this->assertSame(0, $aRows['B'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID], 'B is a root');
		// Raw value of the hierarchical key is still its actual value
		$this->assertEquals($this->aOrgIds['A1'], $aRows['A11']['Organization/parent_id/raw']);
	}

	public function testGetDataForTableWithoutTreeGroupingDoesNotComputeTheTree()
	{
		$oSet = new DBObjectSet($this->GetFilter(['A', 'A11', 'B']));
		$aColumnsToLoad = ['Organization' => ['name', 'parent_id']];
		$oSet->OptimizeColumnLoad($aColumnsToLoad);

		$aResult = AjaxRenderController::GetDataForTable($oSet, self::CLASS_ALIASES, $aColumnsToLoad, 'Organization/_key_');

		$this->assertCount(3, $aResult['data']);
		foreach ($aResult['data'] as $aRow) {
			$this->assertArrayNotHasKey(DataTableTreeGrouping::ROW_KEY_NODE_ID, $aRow);
			$this->assertArrayNotHasKey(DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID, $aRow);
		}
	}

	/**
	 * Request of the rows of a list, as sent by the JS plugin of a list grouped as a tree
	 */
	private function GivenSearchRequest(DBObjectSearch $oFilter, ?string $sTreeGroupingAttr): void
	{
		// Only the friendlyname and the name are displayed, not the hierarchical key
		$aColumns = [
			'Organization' => [
				'_key_' => ['label' => 'Organization', 'checked' => 'true', 'disabled' => 'true', 'alias' => 'Organization', 'code' => '_key_', 'sort' => 'none'],
				'name' => ['label' => 'Name', 'checked' => 'true', 'disabled' => 'false', 'alias' => 'Organization', 'code' => 'name', 'sort' => 'none'],
				'parent_id' => ['label' => 'Parent', 'checked' => 'false', 'disabled' => 'false', 'alias' => 'Organization', 'code' => 'parent_id', 'sort' => 'none'],
			],
		];
		$_REQUEST = [
			'operation' => 'search',
			'filter' => $oFilter->serialize(),
			'columns' => $aColumns,
			'extra_params' => [],
			'class_aliases' => self::CLASS_ALIASES,
			'select_mode' => '',
			// No limit, as sent by the plugin to load all the rows
			'start' => 0,
			'end' => 0,
			'draw' => 1,
		];
		if ($sTreeGroupingAttr !== null) {
			$_REQUEST['tree_grouping_attr'] = $sTreeGroupingAttr;
		}
	}

	public function testSearchReturnsAllRowsWithTheirTreeStructure()
	{
		$oFilter = $this->GetFilter(['A', 'A1', 'A11', 'B']);
		$this->GivenSearchRequest($oFilter, 'parent_id');

		$aResult = AjaxRenderController::Search('serialize', $oFilter->serialize());

		$aRows = $this->IndexRowsByShortName($aResult['data']);
		$this->assertSame(['A', 'A1', 'A11', 'B'], array_keys($aRows), 'All rows must be returned');
		$this->assertSame($this->aOrgIds['A1'], $aRows['A11'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID]);
		$this->assertSame($this->aOrgIds['A'], $aRows['A1'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID]);
		$this->assertArrayHasKey('Organization/parent_id/raw', $aRows['A11'], 'The hierarchical key must be loaded even if not displayed');
	}

	/**
	 * @dataProvider SearchWithoutApplicableTreeGroupingProvider
	 */
	public function testSearchWithoutApplicableTreeGroupingDoesNotComputeTheTree(?string $sTreeGroupingAttr)
	{
		$oFilter = $this->GetFilter(['A', 'A1', 'A11', 'B']);
		$this->GivenSearchRequest($oFilter, $sTreeGroupingAttr);

		$aResult = AjaxRenderController::Search('serialize', $oFilter->serialize());

		$this->assertCount(4, $aResult['data']);
		foreach ($aResult['data'] as $aRow) {
			$this->assertArrayNotHasKey(DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID, $aRow);
			$this->assertArrayNotHasKey('Organization/parent_id/raw', $aRow, 'Hierarchical key must not be loaded if not displayed');
		}
	}

	public function SearchWithoutApplicableTreeGroupingProvider(): array
	{
		return [
			'Regular list' => [null],
			'Regular list (empty)' => [''],
			'Not a hierarchical key' => ['name'],
			'Unknown attribute' => ['unknown_attribute'],
		];
	}

	/**
	 * @dataProvider GetTreeGroupingAttributeToSaveProvider
	 */
	public function testGetTreeGroupingAttributeToSave(array $aClassAliases, $sPostedValue, ?string $sExpected)
	{
		$this->assertSame($sExpected, $this->InvokeNonPublicStaticMethod(AjaxRenderController::class, 'GetTreeGroupingAttributeToSave', [$aClassAliases, $sPostedValue]));
	}

	public function GetTreeGroupingAttributeToSaveProvider(): array
	{
		return [
			'Not sent (list cannot be grouped): not defined' => [self::CLASS_ALIASES, null, null],
			'Unexpected value: not defined' => [self::CLASS_ALIASES, ['parent_id'], null],
			'Flat list' => [self::CLASS_ALIASES, '', ''],
			'Hierarchical key' => [self::CLASS_ALIASES, 'parent_id', 'parent_id'],
			'Not a hierarchical key: flat list' => [self::CLASS_ALIASES, 'name', ''],
			'External key to the same class: flat list' => [['UserRequest' => 'UserRequest'], 'parent_request_id', ''],
			'Several classes: flat list' => [['o' => 'Organization', 'p' => 'Person'], 'parent_id', ''],
		];
	}

	public function testDatatableSaveSettingsSavesTheTreeGroupingAttribute()
	{
		$_REQUEST = [
			'operation' => 'datatable_save_settings',
			'page_size' => 20,
			'table_id' => 'AjaxRenderControllerTest',
			'defaults' => 'false',
			'class_aliases' => self::CLASS_ALIASES,
			'columns' => [
				'Organization' => [
					'_key_' => ['checked' => 'true', 'disabled' => 'true', 'sort' => 'none'],
					'name' => ['checked' => 'true', 'disabled' => 'false', 'sort' => 'none'],
				],
			],
			'tree_grouping_attr' => 'parent_id',
		];

		$this->assertTrue(AjaxRenderController::DatatableSaveSettings());

		$oSettings = DataTableSettings::GetTableSettings(self::CLASS_ALIASES, 'AjaxRenderControllerTest', true);
		$this->assertNotNull($oSettings);
		$this->assertSame('parent_id', $oSettings->sTreeGroupingAttr);
	}
}
