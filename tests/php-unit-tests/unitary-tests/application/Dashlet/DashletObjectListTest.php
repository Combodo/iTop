<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\Dashlet;

use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTable;
use Combodo\iTop\Application\UI\Base\iUIBlock;
use Combodo\iTop\Application\WebPage\WebPage;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DashletObjectList;
use DesignerComboField;
use DesignerForm;
use DesignerTextField;
use DOMDocument;
use ModelReflectionRuntime;

/**
 * @covers \DashletObjectList
 */
class DashletObjectListTest extends ItopDataTestCase
{
	private function GivenDashlet(array $aProperties = []): DashletObjectList
	{
		$oDashlet = new DashletObjectList(new ModelReflectionRuntime(), 'test_dashlet');
		$oDashlet->FromParams($aProperties);

		return $oDashlet;
	}

	private function GetProperty(DashletObjectList $oDashlet, string $sProperty)
	{
		return $this->GetNonPublicProperty($oDashlet, 'aProperties')[$sProperty];
	}

	/**
	 * @dataProvider GetTreeGroupingAttributesProvider
	 */
	public function testGetTreeGroupingAttributes(string $sOql, array $aExpectedAttCodes)
	{
		$oDashlet = $this->GivenDashlet();

		$aAttributes = $this->InvokeNonPublicMethod(DashletObjectList::class, 'GetTreeGroupingAttributes', $oDashlet, [$sOql]);

		$this->assertSame($aExpectedAttCodes, array_keys($aAttributes));
	}

	public function GetTreeGroupingAttributesProvider(): array
	{
		return [
			'Hierarchical key' => ['SELECT Organization', ['parent_id']],
			'Hierarchical key of another class' => ['SELECT Group', ['parent_id']],
			'Alias and condition' => ["SELECT Organization AS o WHERE o.name LIKE 'A%'", ['parent_id']],
			'External key to the same class is not proposed, as it can form loops' => ['SELECT UserRequest', []],
			'No hierarchical key' => ['SELECT Person', []],
			'Invalid OQL' => ['SELECT UnknownClass', []],
		];
	}

	public function testGetPropertiesFieldsProposesHierarchicalKeys()
	{
		$oDashlet = $this->GivenDashlet(['query' => 'SELECT Organization', 'tree_grouping_attr' => 'parent_id']);
		$oForm = new DesignerForm();

		$oDashlet->GetPropertiesFields($oForm);

		$oField = $oForm->FindField('tree_grouping_attr');
		$this->assertInstanceOf(DesignerComboField::class, $oField);
		$this->assertSame(['parent_id'], array_keys($this->GetNonPublicProperty($oField, 'aAllowedValues')));
		$this->assertSame('parent_id', $this->GetNonPublicProperty($oField, 'defaultValue'), 'Current value must be selected');
	}

	public function testGetPropertiesFieldsHidesTreeGroupingWhenNoHierarchicalKey()
	{
		$oDashlet = $this->GivenDashlet(['query' => 'SELECT Person']);
		$oForm = new DesignerForm();

		$oDashlet->GetPropertiesFields($oForm);

		$this->assertFalse($oForm->FindField('tree_grouping_attr'), 'No field when the class has no hierarchical key');
		$this->assertNotFalse($oForm->FindField('menu'), 'Other fields must still be there');
	}

	/**
	 * "Add to dashboard" from a list: candidates must come from the OQL of the list, not from the default query of the dashlet
	 */
	public function testGetPropertiesFieldsFromOQLProposesHierarchicalKeysOfTheList()
	{
		$oDashlet = $this->GivenDashlet();
		$oForm = new DesignerForm();

		$oDashlet->GetPropertiesFieldsFromOQL($oForm, 'SELECT Organization');

		$oField = $oForm->FindField('tree_grouping_attr');
		$this->assertInstanceOf(DesignerComboField::class, $oField);
		$this->assertSame(['parent_id'], array_keys($this->GetNonPublicProperty($oField, 'aAllowedValues')));
	}

	public function testGetPropertiesFieldsFromOQLHidesTreeGroupingWhenNoHierarchicalKey()
	{
		$oDashlet = $this->GivenDashlet();
		$oForm = new DesignerForm();

		$oDashlet->GetPropertiesFieldsFromOQL($oForm, 'SELECT Person');

		$this->assertFalse($oForm->FindField('tree_grouping_attr'));
	}

	/**
	 * When the form is only built to read the posted values (dashlet creation), the field must be there whatever the OQL
	 */
	public function testGetPropertiesFieldsFromOQLWithoutOQLCanReadTreeGroupingAttr()
	{
		$oDashlet = $this->GivenDashlet();
		$oForm = new DesignerForm();

		$oDashlet->GetPropertiesFieldsFromOQL($oForm, null);

		$this->assertInstanceOf(DesignerTextField::class, $oForm->FindField('tree_grouping_attr'));
	}

	/**
	 * @dataProvider UpdateProvider
	 */
	public function testUpdateResetsTreeGroupingAttrWhenQueryClassChanges(string $sNewQuery, string $sExpectedTreeGroupingAttr, bool $bExpectedFormRedraw)
	{
		$oDashlet = $this->GivenDashlet(['query' => 'SELECT Organization', 'tree_grouping_attr' => 'parent_id']);

		$oDashlet = $oDashlet->Update(['query' => $sNewQuery], ['query']);

		$this->assertSame($sExpectedTreeGroupingAttr, $this->GetProperty($oDashlet, 'tree_grouping_attr'));
		$this->assertSame($bExpectedFormRedraw, $oDashlet->IsFormRedrawNeeded());
	}

	public function UpdateProvider(): array
	{
		return [
			'Same class: value kept' => ["SELECT Organization WHERE name LIKE 'A%'", 'parent_id', false],
			'Other class: value reset and form redrawn to propose its attributes' => ['SELECT Group', '', true],
			'Invalid query: form redrawn' => ['SELECT UnknownClass', 'parent_id', true],
		];
	}

	public function testTreeGroupingAttrIsPersistedInXml()
	{
		$oDashlet = $this->GivenDashlet(['query' => 'SELECT Organization', 'tree_grouping_attr' => 'parent_id']);
		$oDocument = new DOMDocument('1.0', 'UTF-8');
		$oNode = $oDocument->createElement('dashlet');
		$oDocument->appendChild($oNode);

		$oDashlet->ToDOMNode($oNode);
		$oLoadedDashlet = $this->GivenDashlet();
		$oLoadedDashlet->FromDOMNode($oNode);

		$this->assertSame('parent_id', $oNode->getElementsByTagName('tree_grouping_attr')->item(0)->textContent);
		$this->assertSame('parent_id', $this->GetProperty($oLoadedDashlet, 'tree_grouping_attr'));
	}

	public function testDashletSavedBeforeTreeGroupingIsDisplayedAsARegularList()
	{
		$oDashlet = $this->GivenDashlet();

		$oDashlet->FromXml('<dashlet><title>Organizations</title><query>SELECT Organization</query><menu>true</menu></dashlet>');

		$this->assertSame('', $this->GetProperty($oDashlet, 'tree_grouping_attr'));
		$this->assertSame('SELECT Organization', $this->GetProperty($oDashlet, 'query'));
	}

	/**
	 * @dataProvider RenderProvider
	 */
	public function testRenderDisplaysTheListAsATreeOnlyIfRequested(string $sTreeGroupingAttr, ?string $sExpectedOption)
	{
		$this->createObject('Organization', ['name' => 'DashletObjectListTest-'.uniqid()]);
		$oDashlet = $this->GivenDashlet(['query' => 'SELECT Organization', 'tree_grouping_attr' => $sTreeGroupingAttr]);

		$oPage = new WebPage('test');
		$oBlock = $oDashlet->Render($oPage, false, []);
		// Close the output buffer opened by the page
		$oPage->GenerateResponse();

		$oDataTable = $this->FindDataTable($oBlock);
		$this->assertNotNull($oDataTable, 'The dashlet must render a list');
		$this->assertSame($sExpectedOption, $oDataTable->GetOption('sTreeGroupingAttr'));
	}

	public function RenderProvider(): array
	{
		return [
			'Tree grouping' => ['parent_id', 'parent_id'],
			'Regular list' => ['', null],
		];
	}

	private function FindDataTable(iUIBlock $oBlock): ?DataTable
	{
		if ($oBlock instanceof DataTable) {
			return $oBlock;
		}
		foreach ($oBlock->GetSubBlocks() as $oSubBlock) {
			$oDataTable = $this->FindDataTable($oSubBlock);
			if ($oDataTable !== null) {
				return $oDataTable;
			}
		}

		return null;
	}
}
