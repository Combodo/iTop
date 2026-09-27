<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Application\UI\Base\Component\DataTable;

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

			return '';
		}

		return $sApplicableAttCode;
	}
}
