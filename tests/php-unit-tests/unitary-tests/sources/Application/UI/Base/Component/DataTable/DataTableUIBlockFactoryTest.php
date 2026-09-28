<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\UI\Base\Component\DataTable;

use appUserPreferences;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTable;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableSettings;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableTreeGrouping;
use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableUIBlockFactory;
use Combodo\iTop\Application\WebPage\WebPage;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DBObjectSearch;
use DBObjectSet;
use DisplayBlock;
use MetaModel;

/**
 * Tree grouping of objects lists
 *
 * @covers \Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableUIBlockFactory
 */
class DataTableUIBlockFactoryTest extends ItopDataTestCase
{
	private const CLASS_ALIASES = ['Organization' => 'Organization'];
	private const PAGE_SIZE = 2;
	private const TABLE_ID = 'DataTableUIBlockFactoryTest';

	/** @var string Prefix of the organizations names, to isolate them from existing data */
	private string $sOrgNamePrefix;
	/** @var array IDs of the organizations of the fixture, by their short name (A, A1, A11, B) */
	private array $aOrgIds = [];
	/** @var mixed Value of the max objects configuration parameter before the test */
	private $iPreviousMaxObjects;

	protected function setUp(): void
	{
		parent::setUp();
		$this->iPreviousMaxObjects = MetaModel::GetConfig()->Get(DataTableTreeGrouping::CONFIG_MAX_OBJECTS);
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, 1000);
		// Lists display less objects than the fixture per page
		appUserPreferences::SetPref('default_page_size', self::PAGE_SIZE);

		// Hierarchy: A > A1 > A11, and B
		$this->sOrgNamePrefix = 'DataTableUIBlockFactoryTest-'.uniqid().'-';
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
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, $this->iPreviousMaxObjects);
		$_REQUEST = [];
		// Preferences are cached in memory, whereas their changes in DB are rolled back
		appUserPreferences::ResetPreferences();
		parent::tearDown();
	}

	private function GetFilter(): DBObjectSearch
	{
		return DBObjectSearch::FromOQL('SELECT Organization WHERE name LIKE :prefix', ['prefix' => $this->sOrgNamePrefix.'%']);
	}

	private function MakeDataTable(array $aExtraParams): DataTable
	{
		return DataTableUIBlockFactory::MakeForRendering('list_test', new DBObjectSet($this->GetFilter()), $aExtraParams + ['table_id' => self::TABLE_ID]);
	}

	private function GivenUserSettings(?string $sTreeGroupingAttr): void
	{
		$oSettings = DataTableSettings::GetDataModelSettings(self::CLASS_ALIASES, true, null);
		$oSettings->sTableId = self::TABLE_ID;
		$oSettings->iDefaultPageSize = self::PAGE_SIZE;
		$oSettings->sTreeGroupingAttr = $sTreeGroupingAttr;
		$oSettings->Save();
	}

	private function AssertIsTreeList(DataTable $oDataTable, string $sMessage = ''): void
	{
		$this->assertSame('parent_id', $oDataTable->GetOption('sTreeGroupingAttr'), $sMessage);
		$this->assertSame('parent_id', $oDataTable->GetAjaxData('tree_grouping_attr'), 'Rows requests must ask for the tree structure. '.$sMessage);
		$aRows = $oDataTable->GetInitDisplayData()['data'];
		$this->assertCount(4, $aRows, 'All objects must be loaded at once. '.$sMessage);
		foreach ($aRows as $aRow) {
			$this->assertArrayHasKey(DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID, $aRow, $sMessage);
		}
	}

	private function AssertIsRegularList(DataTable $oDataTable, string $sMessage = ''): void
	{
		$this->assertNull($oDataTable->GetOption('sTreeGroupingAttr'), $sMessage);
		$this->assertSame('', $oDataTable->GetAjaxData('tree_grouping_attr'), $sMessage);
		$aRows = $oDataTable->GetInitDisplayData()['data'];
		$this->assertCount(self::PAGE_SIZE, $aRows, 'Regular lists are paginated. '.$sMessage);
		foreach ($aRows as $aRow) {
			$this->assertArrayNotHasKey(DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID, $aRow, $sMessage);
		}
	}

	public function testMakeForRenderingTreeList()
	{
		$oDataTable = $this->MakeDataTable(['tree_grouping_attr' => 'parent_id']);

		$this->AssertIsTreeList($oDataTable);
		$this->assertSame(4, $oDataTable->GetInitDisplayData()['recordsTotal']);
		// Options for the "Configure this list" dialog
		$this->assertSame(['parent_id'], array_keys($oDataTable->GetOption('aTreeGroupingAttributes')));
		$this->assertSame('parent_id', $oDataTable->GetOption('sRequestedTreeGroupingAttr'));
		$this->assertSame(1000, $oDataTable->GetOption('iTreeGroupingMaxObjects'));
	}

	public function testMakeForRenderingTreeListDoesNotAlterTheListSettings()
	{
		$oDataTable = $this->MakeDataTable(['tree_grouping_attr' => 'parent_id']);

		$this->assertSame(self::PAGE_SIZE, $oDataTable->GetOption('iPageSize'), 'Page size of the list must be kept for the "Configure this list" dialog');
		$aDefaultSettings = json_decode($oDataTable->GetOption('oDefaultSettings'), true);
		$this->assertEquals(self::PAGE_SIZE, $aDefaultSettings['iDefaultPageSize'], 'Default page size must be kept');
		$this->assertSame('parent_id', $aDefaultSettings['sTreeGroupingAttr'], 'Default tree grouping of the list');
	}

	public function testMakeForRenderingTreeListLoadsTheHierarchicalKeyEvenIfNotDisplayed()
	{
		$oDataTable = $this->MakeDataTable(['tree_grouping_attr' => 'parent_id', 'zlist' => false, 'extra_fields' => 'name']);

		$aDisplayedAttCodes = array_column($oDataTable->GetDisplayColumns(), 'attribute_code');
		$this->assertNotContains('parent_id', $aDisplayedAttCodes, 'Fixture: hierarchical key must not be displayed');
		$aRowsByName = array_column($oDataTable->GetInitDisplayData()['data'], null, 'Organization/friendlyname');
		$this->assertEquals($this->aOrgIds['A1'], $aRowsByName[$this->sOrgNamePrefix.'A11']['Organization/parent_id/raw']);
		$this->assertSame($this->aOrgIds['A1'], $aRowsByName[$this->sOrgNamePrefix.'A11'][DataTableTreeGrouping::ROW_KEY_PARENT_NODE_ID]);
	}

	public function testMakeForRenderingRegularList()
	{
		$oDataTable = $this->MakeDataTable([]);

		$this->AssertIsRegularList($oDataTable);
		// The user can still switch to a tree in the "Configure this list" dialog
		$this->assertSame(['parent_id'], array_keys($oDataTable->GetOption('aTreeGroupingAttributes')));
		$this->assertSame('', $oDataTable->GetOption('sRequestedTreeGroupingAttr'));
	}

	/**
	 * @dataProvider MakeForRenderingFallsBackToARegularListProvider
	 */
	public function testMakeForRenderingFallsBackToARegularList(string $sTreeGroupingAttr, int $iMaxObjects)
	{
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, $iMaxObjects);

		$oDataTable = $this->MakeDataTable(['tree_grouping_attr' => $sTreeGroupingAttr]);

		$this->AssertIsRegularList($oDataTable);
	}

	public function MakeForRenderingFallsBackToARegularListProvider(): array
	{
		return [
			'Not a hierarchical key' => ['name', 1000],
			'Unknown attribute (eg. removed from the datamodel)' => ['unknown_attribute', 1000],
			'Too many objects' => ['parent_id', 3],
		];
	}

	/**
	 * @dataProvider UserSettingsProvider
	 */
	public function testMakeForRenderingUserSettingsOverrideTheDefaultOfTheList(string $sDefaultTreeGroupingAttr, ?string $sUserTreeGroupingAttr, bool $bExpectedTree)
	{
		$this->GivenUserSettings($sUserTreeGroupingAttr);

		$oDataTable = $this->MakeDataTable(['tree_grouping_attr' => $sDefaultTreeGroupingAttr]);

		if ($bExpectedTree) {
			$this->AssertIsTreeList($oDataTable);
		} else {
			$this->AssertIsRegularList($oDataTable);
		}
		$this->assertSame($bExpectedTree ? 'parent_id' : '', $oDataTable->GetOption('sRequestedTreeGroupingAttr'), 'The dialog must display the current setting');
	}

	public function UserSettingsProvider(): array
	{
		return [
			'Tree by default, flat list chosen by the user' => ['parent_id', '', false],
			'Flat list by default, tree chosen by the user' => ['', 'parent_id', true],
			'Tree by default, settings saved before the feature' => ['parent_id', null, true],
			'Flat list by default, settings saved before the feature' => ['', null, false],
		];
	}

	/**
	 * Options of a list whose settings are changed in the "Configure this list" dialog
	 *
	 * @dataProvider GetOptionsForRenderingProvider
	 */
	public function testGetOptionsForRendering(string $sRequestedTreeGroupingAttr, int $iMaxObjects, string $sExpectedTreeGroupingAttr, bool $bExpectedTooManyObjects)
	{
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, $iMaxObjects);
		$_REQUEST = ['tree_grouping_attr' => $sRequestedTreeGroupingAttr];
		$aColumns = [
			'Organization' => [
				'_key_' => ['label' => 'Organization', 'checked' => 'true', 'disabled' => 'true', 'alias' => 'Organization', 'code' => '_key_', 'sort' => 'none'],
				'name' => ['label' => 'Name', 'checked' => 'true', 'disabled' => 'false', 'alias' => 'Organization', 'code' => 'name', 'sort' => 'none'],
			],
		];

		$aOptions = DataTableUIBlockFactory::GetOptionsForRendering($aColumns, '', $this->GetFilter()->serialize(), self::PAGE_SIZE, self::CLASS_ALIASES, ['list_id' => 'list_test'], 'datatable_list_test');

		$this->assertSame($sExpectedTreeGroupingAttr, $aOptions['sTreeGroupingAttr']);
		$this->assertSame($bExpectedTooManyObjects, $aOptions['bTreeGroupingTooManyObjects']);
		$this->assertStringContainsString('"tree_grouping_attr":"'.$sExpectedTreeGroupingAttr.'"', $aOptions['ajax'], 'Rows requests must ask for the tree structure only in tree mode');
	}

	public function GetOptionsForRenderingProvider(): array
	{
		return [
			'Flat list' => ['', 1000, '', false],
			'Tree' => ['parent_id', 1000, 'parent_id', false],
			'Not a hierarchical key' => ['name', 1000, '', false],
			'Too many objects: the user must be warned' => ['parent_id', 3, '', true],
		];
	}

	public function testTreeGroupingIsAnAllowedParameterOfLists()
	{
		$this->assertContains('tree_grouping_attr', DataTableUIBlockFactory::GetAllowedParams());

		// Otherwise DisplayBlock::CheckParams() would throw an exception in development environments
		$oDisplayBlock = new DisplayBlock($this->GetFilter(), DisplayBlock::ENUM_STYLE_LIST);
		foreach ([DisplayBlock::ENUM_STYLE_LIST, DisplayBlock::ENUM_STYLE_LIST_IN_OBJECT] as $sStyle) {
			$this->assertContains('tree_grouping_attr', $this->InvokeNonPublicMethod(DisplayBlock::class, 'GetAllowedParams', $oDisplayBlock, [$sStyle]), "Allowed for style $sStyle");
		}
	}

	/**
	 * The same template is used for both modes, a mistake in it would break all the lists
	 *
	 * @dataProvider RenderedScriptProvider
	 */
	public function testRenderedScriptDependsOnTheMode(array $aExtraParams, bool $bExpectedTree)
	{
		// Needed by the KPI report of the page, if enabled
		$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? 'DataTableUIBlockFactoryTest';
		$_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		$oPage = new WebPage('test');
		$oPage->AddUiBlock(DataTableUIBlockFactory::MakeForResult($oPage, 'list_test', new DBObjectSet($this->GetFilter()), $aExtraParams + ['table_id' => self::TABLE_ID]));
		$sContent = $oPage->GenerateResponse()->getContent();

		$this->assertSame($bExpectedTree, str_contains($sContent, 'iTopDataTableTreeGrouping.ApplyTreeModeOptions('), 'Tree mode applied only on tree lists');
		$this->assertSame(!$bExpectedTree, str_contains($sContent, '$.fn.dataTable.pipeline('), 'Server-side pipeline only on regular lists');
		// Shared behaviors
		$this->assertStringContainsString("iTopDataTableTreeGrouping.Setup(this.api());", $sContent, 'Tree set up from the shared initComplete callback');
		$this->assertStringContainsString(".on('refresh.datatable.itop', '#datatable_list_test'", $sContent, 'Refresh handled for both modes');
		$this->assertStringContainsString('name="tree_grouping_attr"', $sContent, 'Tree grouping can be chosen in the "Configure this list" dialog');
	}

	public function RenderedScriptProvider(): array
	{
		return [
			'Tree list' => [['tree_grouping_attr' => 'parent_id'], true],
			'Regular list' => [[], false],
		];
	}
}
