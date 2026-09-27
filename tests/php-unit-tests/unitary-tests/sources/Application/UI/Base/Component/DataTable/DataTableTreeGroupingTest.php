<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\UI\Base\Component\DataTable;

use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableTreeGrouping;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DBObjectSearch;
use DBObjectSet;
use DBSearch;
use MetaModel;
use UserRights;

/**
 * @covers \Combodo\iTop\Application\UI\Base\Component\DataTable\DataTableTreeGrouping
 */
class DataTableTreeGroupingTest extends ItopDataTestCase
{
	/** @var string Prefix of the organizations names, to isolate them from existing data */
	private string $sOrgNamePrefix;
	/** @var array IDs of the organizations of the fixture, by their short name (A, A1, A11, A111, B) */
	private array $aOrgIds = [];
	/** @var mixed Value of the max objects configuration parameter before the test */
	private $iPreviousMaxObjects;

	protected function setUp(): void
	{
		parent::setUp();
		$this->iPreviousMaxObjects = MetaModel::GetConfig()->Get(DataTableTreeGrouping::CONFIG_MAX_OBJECTS);
	}

	protected function tearDown(): void
	{
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, $this->iPreviousMaxObjects);
		parent::tearDown();
	}

	/**
	 * Organizations hierarchy: A > A1 > A11 > A111, and B
	 */
	private function GivenOrganizationsHierarchy(): void
	{
		$this->sOrgNamePrefix = 'TreeGrouping-'.uniqid().'-';
		$aHierarchy = ['A' => null, 'A1' => 'A', 'A11' => 'A1', 'A111' => 'A11', 'B' => null];
		foreach ($aHierarchy as $sShortName => $sParentShortName) {
			$aValues = ['name' => $this->sOrgNamePrefix.$sShortName];
			if ($sParentShortName !== null) {
				$aValues['parent_id'] = $this->aOrgIds[$sParentShortName];
			}
			$this->aOrgIds[$sShortName] = (int) $this->createObject('Organization', $aValues)->GetKey();
		}
	}

	/**
	 * @param string[] $aShortNames
	 *
	 * @return array Parent IDs of the organizations of the fixture, as [ID => parent ID], like the rows of a list displaying them
	 */
	private function GetParentIds(array $aShortNames): array
	{
		$aParentIds = [];
		foreach ($aShortNames as $sShortName) {
			$oOrg = MetaModel::GetObject('Organization', $this->aOrgIds[$sShortName]);
			$aParentIds[$this->aOrgIds[$sShortName]] = (int) $oOrg->Get('parent_id');
		}

		return $aParentIds;
	}

	/**
	 * @dataProvider IsAllowedAttributeProvider
	 */
	public function testIsAllowedAttribute(string $sClass, string $sAttCode, bool $bExpected)
	{
		$this->assertSame($bExpected, DataTableTreeGrouping::IsAllowedAttribute($sClass, $sAttCode));
	}

	public function IsAllowedAttributeProvider(): array
	{
		return [
			'Hierarchical key' => ['Organization', 'parent_id', true],
			'Hierarchical key of another class' => ['Group', 'parent_id', true],
			'External key to the same class is not allowed, as it can form loops' => ['UserRequest', 'parent_request_id', false],
			'External key to another class' => ['Person', 'org_id', false],
			'Not a key' => ['Organization', 'name', false],
			'Unknown attribute' => ['Organization', 'unknown_attribute', false],
			'Unknown class' => ['UnknownClass', 'parent_id', false],
		];
	}

	public function testListAllowedAttributes()
	{
		$this->assertSame(['parent_id'], array_keys(DataTableTreeGrouping::ListAllowedAttributes('Organization')), 'Organization can be grouped on its hierarchical key');
		$this->assertSame(MetaModel::GetLabel('Organization', 'parent_id'), DataTableTreeGrouping::ListAllowedAttributes('Organization')['parent_id'], 'Attributes must be returned with their label');
		$this->assertSame([], DataTableTreeGrouping::ListAllowedAttributes('UserRequest'), 'External keys to the same class must not be proposed');
		$this->assertSame([], DataTableTreeGrouping::ListAllowedAttributes('Person'));
	}

	public function testListAllowedAttributesForFilter()
	{
		$this->assertSame(['parent_id'], array_keys(DataTableTreeGrouping::ListAllowedAttributesForFilter(DBObjectSearch::FromOQL("SELECT Organization AS o WHERE o.name LIKE 'A%'"))));
		$this->assertSame([], DataTableTreeGrouping::ListAllowedAttributesForFilter(DBObjectSearch::FromOQL('SELECT o, p FROM Organization AS o JOIN Person AS p ON p.org_id = o.id')), 'Lists selecting several classes cannot be grouped');
	}

	/**
	 * @dataProvider GetApplicableAttributeProvider
	 */
	public function testGetApplicableAttribute(string $sOql, ?string $sRequestedAttCode, string $sExpectedAttCode)
	{
		$this->assertSame($sExpectedAttCode, DataTableTreeGrouping::GetApplicableAttribute(DBObjectSearch::FromOQL($sOql), $sRequestedAttCode));
	}

	public function GetApplicableAttributeProvider(): array
	{
		return [
			'Not requested (null)' => ['SELECT Organization', null, ''],
			'Not requested (empty)' => ['SELECT Organization', '', ''],
			'Hierarchical key' => ['SELECT Organization', 'parent_id', 'parent_id'],
			'Hierarchical key with an alias' => ['SELECT Organization AS o WHERE o.status = \'active\'', 'parent_id', 'parent_id'],
			'Not a hierarchical key' => ['SELECT Organization', 'name', ''],
			'Unknown attribute (eg. removed from the datamodel)' => ['SELECT Organization', 'unknown_attribute', ''],
			'External key to the same class' => ['SELECT UserRequest', 'parent_request_id', ''],
			'Several classes selected' => ['SELECT o, p FROM Organization AS o JOIN Person AS p ON p.org_id = o.id', 'parent_id', ''],
		];
	}

	/**
	 * @dataProvider IsCountAllowedProvider
	 */
	public function testIsCountAllowed($maxObjects, int $iCount, bool $bExpected)
	{
		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, $maxObjects);
		$this->assertSame($bExpected, DataTableTreeGrouping::IsCountAllowed($iCount));
	}

	public function IsCountAllowedProvider(): array
	{
		return [
			'No limit' => [0, 1000000, true],
			'Below the limit' => [10, 9, true],
			'At the limit' => [10, 10, true],
			'Above the limit' => [10, 11, false],
			'Negative limit is considered as no limit' => [-5, 1000000, true],
		];
	}

	public function testGetApplicableAttributeForSetFallsBackWhenTheListHasTooManyObjects()
	{
		$this->GivenOrganizationsHierarchy();
		$oSet = new DBObjectSet(DBObjectSearch::FromOQL('SELECT Organization WHERE name LIKE :prefix', ['prefix' => $this->sOrgNamePrefix.'%']));

		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, 5);
		$this->assertSame('parent_id', DataTableTreeGrouping::GetApplicableAttributeForSet($oSet, 'parent_id'), 'The 5 objects of the list are within the limit');

		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, 4);
		$this->assertSame('', DataTableTreeGrouping::GetApplicableAttributeForSet($oSet, 'parent_id'), 'The 5 objects of the list exceed the limit');
		$this->assertFalse(DataTableTreeGrouping::IsSetCountAllowed($oSet));

		MetaModel::GetConfig()->Set(DataTableTreeGrouping::CONFIG_MAX_OBJECTS, 0);
		$this->assertSame('parent_id', DataTableTreeGrouping::GetApplicableAttributeForSet($oSet, 'parent_id'), 'No limit');
		$this->assertSame('', DataTableTreeGrouping::GetApplicableAttributeForSet($oSet, 'name'), 'Not a hierarchical key');
	}

	/**
	 * @dataProvider ComputeNearestDisplayedAncestorsProvider
	 *
	 * @param string[] $aDisplayedShortNames Organizations displayed in the list
	 * @param array $aExpectedAncestors Expected nearest displayed ancestor of each displayed organization, as [short name => short name or null for root]
	 */
	public function testComputeNearestDisplayedAncestors(array $aDisplayedShortNames, array $aExpectedAncestors)
	{
		$this->GivenOrganizationsHierarchy();

		$aNearestAncestorIds = DataTableTreeGrouping::ComputeNearestDisplayedAncestors('Organization', 'parent_id', $this->GetParentIds($aDisplayedShortNames));

		$aExpectedAncestorIds = [];
		foreach ($aExpectedAncestors as $sShortName => $sAncestorShortName) {
			$aExpectedAncestorIds[$this->aOrgIds[$sShortName]] = is_null($sAncestorShortName) ? 0 : $this->aOrgIds[$sAncestorShortName];
		}
		$this->assertSame($aExpectedAncestorIds, $aNearestAncestorIds);
	}

	public function ComputeNearestDisplayedAncestorsProvider(): array
	{
		return [
			'All displayed: direct parents' => [
				['A', 'A1', 'A11', 'A111', 'B'],
				['A' => null, 'A1' => 'A', 'A11' => 'A1', 'A111' => 'A11', 'B' => null],
			],
			'Parent not displayed: attached to the grand parent' => [
				['A', 'A11', 'B'],
				['A' => null, 'A11' => 'A', 'B' => null],
			],
			'Several levels not displayed' => [
				['A', 'A111'],
				['A' => null, 'A111' => 'A'],
			],
			'Nearest displayed ancestor, not the root' => [
				['A', 'A1', 'A111'],
				['A' => null, 'A1' => 'A', 'A111' => 'A1'],
			],
			'No displayed ancestor: root' => [
				['A11', 'B'],
				['A11' => null, 'B' => null],
			],
		];
	}

	public function testComputeNearestDisplayedAncestorsGoesThroughObsoleteAncestors()
	{
		$this->GivenOrganizationsHierarchy();
		// A1 becomes obsolete, so it is not displayed by lists hiding obsolete data, but A11 must still be attached to A
		$oA1 = MetaModel::GetObject('Organization', $this->aOrgIds['A1']);
		$oA1->Set('status', 'inactive');
		$oA1->DBUpdate();

		$aNearestAncestorIds = DataTableTreeGrouping::ComputeNearestDisplayedAncestors('Organization', 'parent_id', $this->GetParentIds(['A', 'A11']));

		$this->assertSame([$this->aOrgIds['A'] => 0, $this->aOrgIds['A11'] => $this->aOrgIds['A']], $aNearestAncestorIds);
	}

	public function testComputeNearestDisplayedAncestorsGoesThroughAncestorsNotAllowedForTheUser()
	{
		$this->RequireOnceItopFile('application/startup.inc.php');
		DBSearch::EnableQueryCache(false, false);

		// Groups hierarchy G1 > G2 > G3, G2 belonging to an organization the user is not allowed on
		$iAllowedOrgId = (int) $this->createObject('Organization', ['name' => 'TreeGrouping-Allowed-'.uniqid()])->GetKey();
		$iDeniedOrgId = (int) $this->createObject('Organization', ['name' => 'TreeGrouping-Denied-'.uniqid()])->GetKey();
		$iG1 = (int) $this->createObject('Group', ['name' => 'TreeGrouping-G1-'.uniqid(), 'org_id' => $iAllowedOrgId])->GetKey();
		$iG2 = (int) $this->createObject('Group', ['name' => 'TreeGrouping-G2-'.uniqid(), 'org_id' => $iDeniedOrgId, 'parent_id' => $iG1])->GetKey();
		$iG3 = (int) $this->createObject('Group', ['name' => 'TreeGrouping-G3-'.uniqid(), 'org_id' => $iAllowedOrgId, 'parent_id' => $iG2])->GetKey();

		$sLogin = $this->GivenUserRestrictedToAnOrganizationInDB($iAllowedOrgId, self::$aURP_Profiles['Configuration Manager']);
		UserRights::Login($sLogin);
		try {
			$oSearch = new DBObjectSearch('Group');
			$oSearch->AddCondition('id', [$iG1, $iG2, $iG3], 'IN');
			$this->assertSame(2, (new DBObjectSet($oSearch))->Count(), 'Fixture: G2 must not be readable by the user');

			// A list of the user displays G1 and G3: G3 must be attached to G1, only IDs of displayed objects being returned
			$aNearestAncestorIds = DataTableTreeGrouping::ComputeNearestDisplayedAncestors('Group', 'parent_id', [$iG1 => 0, $iG3 => $iG2]);

			$this->assertSame([$iG1 => 0, $iG3 => $iG1], $aNearestAncestorIds);
		} finally {
			UserRights::Logoff();
		}
	}

	/**
	 * Cases that should not happen with a hierarchical key (inconsistent data), the result must still be usable
	 *
	 * @dataProvider ComputeNearestDisplayedAncestorsWithInconsistentDataProvider
	 */
	public function testComputeNearestDisplayedAncestorsWithInconsistentData(array $aParentIds, array $aExpected)
	{
		$this->assertSame($aExpected, DataTableTreeGrouping::ComputeNearestDisplayedAncestors('Organization', 'parent_id', $aParentIds));
	}

	public function ComputeNearestDisplayedAncestorsWithInconsistentDataProvider(): array
	{
		return [
			'Object being its own parent is a root' => [[999990001 => 999990001], [999990001 => 0]],
			'Parent that does not exist is a root' => [[999990001 => 999990002], [999990001 => 0]],
			'Loop between displayed objects is kept as is (handled by the JS plugin)' => [[999990001 => 999990002, 999990002 => 999990001], [999990001 => 999990002, 999990002 => 999990001]],
			'No object' => [[], []],
		];
	}
}
