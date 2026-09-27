<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Application\UI\Base\Component\DataTable;

use DBObjectSearch;
use DBObjectSet;
use DBSearch;
use IssueLog;
use LogChannels;
use MetaModel;
use utils;

/**
 * Class DataTableTreeGrouping
 *
 * Helpers for objects lists (DataTable) displayed as a collapsible tree, grouped on a hierarchical key of their class.
 * Plain external keys are not allowed as they can form loops, whereas the core prevents it for hierarchical keys.
 *
 * @package Combodo\iTop\Application\UI\Base\Component\DataTable
 * @since 3.3.0
 * @internal
 */
class DataTableTreeGrouping
{
	/** @var string Configuration parameter for the maximum number of objects of a list to display it as a tree */
	public const CONFIG_MAX_OBJECTS = 'list.tree_grouping.max_objects';

	/** @var string Key of the row data holding the ID of the tree node (object of the main class), must be kept in sync. with the JS plugin */
	public const ROW_KEY_NODE_ID = '@tree_node_id';
	/** @var string Key of the row data holding the ID of the parent tree node (nearest ancestor displayed in the list, 0 if none), must be kept in sync. with the JS plugin */
	public const ROW_KEY_PARENT_NODE_ID = '@tree_parent_node_id';

	/**
	 * @return int Maximum number of objects of a list to display it as a tree, 0 meaning no limit
	 */
	public static function GetMaxObjects(): int
	{
		return max(0, (int) MetaModel::GetConfig()->Get(static::CONFIG_MAX_OBJECTS));
	}

	/**
	 * @param int $iCount Number of objects of the list
	 *
	 * @return bool True if a list of $iCount objects can be displayed as a tree, false if it has too many objects as they are all loaded at once
	 */
	public static function IsCountAllowed(int $iCount): bool
	{
		$iMaxObjects = static::GetMaxObjects();

		return ($iMaxObjects === 0) || ($iCount <= $iMaxObjects);
	}

	/**
	 * @param string $sClass
	 * @param string $sAttCode
	 *
	 * @return bool True if $sAttCode can be used to group objects of $sClass as a tree, meaning that it is one of its hierarchical keys
	 */
	public static function IsAllowedAttribute(string $sClass, string $sAttCode): bool
	{
		if ((false === MetaModel::IsValidClass($sClass)) || (false === MetaModel::IsValidAttCode($sClass, $sAttCode))) {
			return false;
		}

		return MetaModel::GetAttributeDef($sClass, $sAttCode)->IsHierarchicalKey();
	}

	/**
	 * @param string $sClass
	 *
	 * @return array Attributes that can be used to group objects of $sClass as a tree, as [attcode => label]
	 */
	public static function ListAllowedAttributes(string $sClass): array
	{
		$aAttributes = [];
		foreach (MetaModel::ListAttributeDefs($sClass) as $sAttCode => $oAttDef) {
			if ($oAttDef->IsHierarchicalKey()) {
				$aAttributes[$sAttCode] = $oAttDef->GetLabel();
			}
		}

		return $aAttributes;
	}

	/**
	 * @param \DBSearch $oFilter Filter of the list
	 *
	 * @return array Attributes that can be used to group the list as a tree, as [attcode => label]. Empty if the list cannot be grouped (eg. several classes selected)
	 */
	public static function ListAllowedAttributesForFilter(DBSearch $oFilter): array
	{
		if (count($oFilter->GetSelectedClasses()) !== 1) {
			return [];
		}

		return static::ListAllowedAttributes($oFilter->GetClass());
	}

	/**
	 * @param \DBSearch $oFilter Filter of the list
	 * @param string|null $sAttCode Attribute requested to group the list as a tree
	 *
	 * @return string $sAttCode if the list can be grouped on it, an empty string otherwise, meaning that the list must be displayed as a regular one
	 */
	public static function GetApplicableAttribute(DBSearch $oFilter, ?string $sAttCode): string
	{
		if (utils::IsNullOrEmptyString($sAttCode)) {
			return '';
		}

		// Only lists of a single class can be grouped, otherwise the same object could be displayed on several rows
		if (count($oFilter->GetSelectedClasses()) !== 1) {
			IssueLog::Warning('Tree grouping ignored as the list selects several classes, it will be displayed as a regular list', LogChannels::DATATABLE, [
				'selected_classes' => $oFilter->GetSelectedClasses(),
				'tree_grouping_attr' => $sAttCode,
			]);

			return '';
		}

		$sClass = $oFilter->GetClass();
		if (false === static::IsAllowedAttribute($sClass, $sAttCode)) {
			IssueLog::Warning('Tree grouping ignored as the attribute is not a hierarchical key of the class, it will be displayed as a regular list', LogChannels::DATATABLE, [
				'class' => $sClass,
				'tree_grouping_attr' => $sAttCode,
			]);

			return '';
		}

		return $sAttCode;
	}

	/**
	 * @param \DBObjectSet $oSet Objects of the list
	 * @param string|null $sAttCode Attribute requested to group the list as a tree
	 *
	 * @return string $sAttCode if the list can be grouped on it and does not have too many objects (see {@see static::IsCountAllowed()}), an empty string otherwise, meaning that the list must be displayed as a regular one
	 */
	public static function GetApplicableAttributeForSet(DBObjectSet $oSet, ?string $sAttCode): string
	{
		$sApplicableAttCode = static::GetApplicableAttribute($oSet->GetFilter(), $sAttCode);
		if ($sApplicableAttCode === '') {
			return '';
		}

		if (false === static::IsSetCountAllowed($oSet)) {
			return '';
		}

		return $sApplicableAttCode;
	}

	/**
	 * @param \DBObjectSet $oSet Objects of the list
	 *
	 * @return bool True if the list does not have too many objects to be displayed as a tree, {@see static::IsCountAllowed()}
	 * @throws \CoreException
	 * @throws \MySQLException
	 */
	public static function IsSetCountAllowed(DBObjectSet $oSet): bool
	{
		// Unlimited, no need to count
		if (static::GetMaxObjects() === 0) {
			return true;
		}

		// Count on a dedicated set, so the count is not cached in $oSet while its filter can still be modified by the caller (eg. obsolete data flag)
		$oCountSet = new DBObjectSet($oSet->GetFilter());
		$oCountSet->SetShowObsoleteData(utils::ShowObsoleteData());
		$iCount = $oCountSet->Count();
		if (false === static::IsCountAllowed($iCount)) {
			IssueLog::Debug('Tree grouping disabled as the list has too many objects, it will be displayed as a regular list', LogChannels::DATATABLE, [
				'class' => $oSet->GetClass(),
				'count' => $iCount,
				'max_objects' => static::GetMaxObjects(),
			]);

			return false;
		}

		return true;
	}

	/**
	 * Compute for each object of a list its nearest ancestor that is also displayed in the list.
	 * This way, an object whose parent is not displayed (filtered out, obsolete, not allowed, ...) is attached to its nearest displayed ancestor instead of the root of the tree.
	 *
	 * @param string $sClass Class of the objects of the list
	 * @param string $sAttCode Hierarchical key of $sClass used to group the list
	 * @param array $aParentIds Objects displayed in the list, as [object ID => parent ID (value of $sAttCode)]
	 *
	 * @return array Nearest ancestor displayed in the list of each object of $aParentIds, as [object ID => ancestor ID], 0 if there is none
	 * @throws \ArchivedObjectException
	 * @throws \CoreException
	 * @throws \CoreUnexpectedValue
	 * @throws \MySQLException
	 */
	public static function ComputeNearestDisplayedAncestors(string $sClass, string $sAttCode, array $aParentIds): array
	{
		// Parent ID of each object known so far, including the ancestors that are not displayed
		$aKnownParentIds = [];
		foreach ($aParentIds as $iId => $iParentId) {
			$aKnownParentIds[(int) $iId] = (int) $iParentId;
		}
		$aDisplayedIds = $aKnownParentIds;

		// Retrieve the ancestors that are not displayed, level by level, until reaching displayed ones or roots.
		// Note: User rights are not applied as the user might not be allowed to read some intermediate ancestors, but only IDs of displayed objects are returned
		$sTargetClass = MetaModel::GetAttributeDef($sClass, $sAttCode)->GetTargetClass();
		$aIdsToRetrieve = static::GetUnknownAncestorIds($aKnownParentIds);
		while (count($aIdsToRetrieve) > 0) {
			$oSearch = new DBObjectSearch($sTargetClass);
			$oSearch->AllowAllData();
			$oSearch->SetShowObsoleteData(true);
			$oSearch->SetArchiveMode(true);
			$oSearch->AddCondition('id', $aIdsToRetrieve, 'IN');

			$oSet = new DBObjectSet($oSearch);
			$oSet->OptimizeColumnLoad([$oSearch->GetClassAlias() => [$sAttCode]]);
			while ($oObject = $oSet->Fetch()) {
				$aKnownParentIds[(int) $oObject->GetKey()] = (int) $oObject->Get($sAttCode);
			}

			// Ancestors that could not be retrieved (eg. inconsistent data) are considered as roots
			foreach ($aIdsToRetrieve as $iId) {
				if (false === array_key_exists($iId, $aKnownParentIds)) {
					$aKnownParentIds[$iId] = 0;
				}
			}

			$aIdsToRetrieve = static::GetUnknownAncestorIds($aKnownParentIds);
		}

		// Walk up the ancestors of each displayed object until finding a displayed one
		$aNearestAncestorIds = [];
		foreach ($aDisplayedIds as $iId => $iParentId) {
			$iAncestorId = $iParentId;
			$aVisitedIds = [$iId => true];
			while (($iAncestorId !== 0) && (false === array_key_exists($iAncestorId, $aDisplayedIds))) {
				// Protection against loops, which should not be possible with a hierarchical key
				if (array_key_exists($iAncestorId, $aVisitedIds)) {
					$iAncestorId = 0;
					break;
				}
				$aVisitedIds[$iAncestorId] = true;
				$iAncestorId = $aKnownParentIds[$iAncestorId] ?? 0;
			}

			$aNearestAncestorIds[$iId] = ($iAncestorId === $iId) ? 0 : $iAncestorId;
		}

		return $aNearestAncestorIds;
	}

	/**
	 * @param array $aKnownParentIds Parent ID of objects, as [object ID => parent ID]
	 *
	 * @return int[] IDs of the parents that are not part of $aKnownParentIds yet
	 */
	protected static function GetUnknownAncestorIds(array $aKnownParentIds): array
	{
		$aUnknownIds = [];
		foreach ($aKnownParentIds as $iParentId) {
			if (($iParentId !== 0) && (false === array_key_exists($iParentId, $aKnownParentIds))) {
				$aUnknownIds[$iParentId] = $iParentId;
			}
		}

		return array_values($aUnknownIds);
	}
}
