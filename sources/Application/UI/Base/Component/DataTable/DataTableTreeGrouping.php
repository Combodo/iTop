<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Application\UI\Base\Component\DataTable;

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
}
