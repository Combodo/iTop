<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Application\Helper;

use AttributeOneWayPassword;
use DBSearch;
use Exception;
use Expression;
use FieldExpression;
use FunctionExpression;
use MetaModel;
use utils;

/**
 * @internal
 * @since 3.2.4 3.3.1 3.4.0 N°9742
 */
class GroupByQueryHelper
{
	/**
	 * Build the "group by" query described by the dashlet extra parameters.
	 *
	 * Those parameters are not all present: only 'group_by' is required, the aggregation, the
	 * ordering and the limit are optional. The aggregation attribute is returned as a raw attribute
	 * code, the caller turns it into a human readable label when it needs one.
	 *
	 * @param \DBSearch $oFilter The search the grouping applies to
	 * @param array $aExtraParams The dashlet parameters, among which: 'group_by' (required),
	 *     'group_by_label', 'aggregation_function', 'aggregation_attribute', 'order_by',
	 *     'order_direction', 'limit', 'query_params'
	 *
	 * @return array{
	 *     group_by_expression: \Expression,
	 *     group_by_label: string,
	 *     group_by: array<string, \Expression>,
	 *     functions: array<string, \FunctionExpression>,
	 *     fct_var: string,
	 *     aggregation_function: string,
	 *     aggregation_attribute: string,
	 *     sql: string
	 * }
	 *
	 * @throws \CoreException When the requested aggregation function is not supported
	 * @throws \Exception When the grouping is attempted on an unsupported field
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public static function BuildGroupByQueryParamsFromFilterAndExtraParams(DBSearch $oFilter, array $aExtraParams): array
	{
		$sAlias = $oFilter->GetClassAlias();
		if (isset($aExtraParams['group_by_label'])) {
			$oGroupByExp = Expression::FromOQL($aExtraParams['group_by']);
			$sGroupByLabel = $aExtraParams['group_by_label'];
		} else {
			// Backward compatibility: group_by is simply a field id
			$oGroupByExp = new FieldExpression($aExtraParams['group_by'], $sAlias);
			$sGroupByLabel = MetaModel::GetLabel($oFilter->GetClass(), $aExtraParams['group_by']);
		}

		// Security filtering
		$aFields = $oGroupByExp->ListRequiredFields();
		foreach ($aFields as $sFieldAlias) {
			$aMatches = [];
			if (preg_match('/^([^.]+)\\.([^.]+)$/', $sFieldAlias, $aMatches)) {
				$sFieldClass = $oFilter->GetClassName($aMatches[1]);
				$oAttDef = MetaModel::GetAttributeDef($sFieldClass, $aMatches[2]);
				if ($oAttDef instanceof AttributeOneWayPassword) {
					throw new Exception('Grouping on password fields is not supported.');
				}
			}
		}

		$aGroupBy = [];
		$aGroupBy['grouped_by_1'] = $oGroupByExp;

		$aFunctions = [];
		$sAggregationFunction = 'count';
		$sFctVar = '_itop_count_';
		$sAggregationAttr = '';
		if (isset($aExtraParams['aggregation_function']) && utils::IsNotNullOrEmptyString($aExtraParams['aggregation_function'])) {
			if (utils::IsNotNullOrEmptyString($aExtraParams['aggregation_attribute'] ?? '')) {
				$sAggregationAttr = $aExtraParams['aggregation_attribute'];
				$oFctExpr = FunctionExpression::FromAggregation($aExtraParams['aggregation_function'], $sAggregationAttr, $sAlias);
				// Canonical lowercase name, reused for the result alias and the dictionary labels
				$sAggregationFunction = strtolower($oFctExpr->GetVerb());
				$sFctVar = '_itop_'.$sAggregationFunction.'_';
				$aFunctions = [$sFctVar => $oFctExpr];
			} else {
				// No attribute to aggregate: still reject an unsupported function so it is not silently ignored ('median' would otherwise fall back to 'count')
				FunctionExpression::CheckAggregationFunction($aExtraParams['aggregation_function']);
			}
		}

		$iLimit = 0;
		if (isset($aExtraParams['limit'])) {
			$iLimit = intval($aExtraParams['limit']);
		}

		$aOrderBy = [];
		if (isset($aExtraParams['order_direction']) && isset($aExtraParams['order_by'])) {
			switch ($aExtraParams['order_by']) {
				case 'attribute':
					$aOrderBy = ['grouped_by_1' => ($aExtraParams['order_direction'] === 'asc')];
					break;
				case 'function':
					$aOrderBy = [$sFctVar => ($aExtraParams['order_direction'] === 'asc')];
					break;
			}
		}

		$aQueryParams = [];
		if (isset($aExtraParams['query_params'])) {
			$aQueryParams = $aExtraParams['query_params'];
		}

		$sSql = $oFilter->MakeGroupByQuery($aQueryParams, $aGroupBy, true, $aFunctions, $aOrderBy, $iLimit);

		return [
			'group_by_expression'   => $oGroupByExp,
			'group_by_label'        => $sGroupByLabel,
			'group_by'              => $aGroupBy,
			'functions'             => $aFunctions,
			'fct_var'               => $sFctVar,
			'aggregation_function'  => $sAggregationFunction,
			'aggregation_attribute' => $sAggregationAttr,
			'sql'                   => $sSql,
		];
	}
}
