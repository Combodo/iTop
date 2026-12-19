<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\Helper;

use Combodo\iTop\Application\Helper\GroupByQueryHelper;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use CoreException;
use DBObjectSearch;
use Expression;
use FieldExpression;
use FunctionExpression;

/**
 * @covers \Combodo\iTop\Application\Helper\GroupByQueryHelper
 *
 * @since 3.2.4 3.3.1 3.4.0 N°9742
 */
class GroupByQueryHelperTest extends ItopDataTestCase
{
	public const USE_TRANSACTION = false;

	/**
	 * Without an aggregation, the query counts the objects of each group.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsCountsByDefault()
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');
		$aResult = GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, ['group_by' => 'status']);

		$this->assertInstanceOf(FieldExpression::class, $aResult['group_by_expression']);
		$this->assertNotEmpty($aResult['group_by_label']);
		$this->assertSame('count', $aResult['aggregation_function']);
		$this->assertSame('_itop_count_', $aResult['fct_var']);
		$this->assertSame('', $aResult['aggregation_attribute']);
		$this->assertSame([], $aResult['functions']);
		$this->assertNotEmpty($aResult['sql']);
	}

	/**
	 * An aggregation builds the matching function and names the result after it, whatever the case
	 * of the requested function.
	 *
	 * @dataProvider BuildGroupByQueryParamsFromFilterAndExtraParamsWithAggregationProvider
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsWithAggregation($sFunction, $sExpectedFunction)
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');
		$aResult = GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, [
			'group_by'              => 'status',
			'aggregation_function'  => $sFunction,
			'aggregation_attribute' => 'name',
		]);

		$sExpectedVar = '_itop_'.$sExpectedFunction.'_';
		$this->assertSame($sExpectedFunction, $aResult['aggregation_function']);
		$this->assertSame($sExpectedVar, $aResult['fct_var']);
		// The aggregation attribute is returned as a raw attribute code, never turned into its human
		// readable label: the caller builds the chart auto-reload URL from it, so a label would break
		// the next refresh.
		$this->assertSame('name', $aResult['aggregation_attribute']);
		$this->assertArrayHasKey($sExpectedVar, $aResult['functions']);
		$this->assertInstanceOf(FunctionExpression::class, $aResult['functions'][$sExpectedVar]);
		$this->assertNotEmpty($aResult['sql']);
	}

	public function BuildGroupByQueryParamsFromFilterAndExtraParamsWithAggregationProvider(): array
	{
		return [
			'lowercase'        => ['sum', 'sum'],
			'uppercase'        => ['MAX', 'max'],
			'surrounded by spaces' => [' min ', 'min'],
		];
	}

	/**
	 * A function that is not a known aggregation is rejected rather than silently ignored.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsRejectsUnsupportedFunction()
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');

		$this->expectException(CoreException::class);
		GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, [
			'group_by'              => 'status',
			'aggregation_function'  => 'median',
			'aggregation_attribute' => 'name',
		]);
	}

	/**
	 * An unknown function is rejected even when no attribute is given to aggregate.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsRejectsUnsupportedFunctionWithoutAttribute()
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');

		$this->expectException(CoreException::class);
		GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, [
			'group_by'             => 'status',
			'aggregation_function' => 'median',
		]);
	}

	/**
	 * A known function given without an attribute to aggregate keeps the default count.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsKnownFunctionWithoutAttributeKeepsCount()
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');
		$aResult = GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, [
			'group_by'             => 'status',
			'aggregation_function' => 'sum',
		]);

		$this->assertSame('count', $aResult['aggregation_function']);
		$this->assertSame('_itop_count_', $aResult['fct_var']);
		$this->assertSame([], $aResult['functions']);
	}

	/**
	 * When a label is provided, the grouping expression is read from the group_by OQL and the label
	 * is used as is.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testBuildGroupByQueryParamsFromFilterAndExtraParamsUsesGroupByLabel()
	{
		$oFilter = DBObjectSearch::FromOQL('SELECT Organization');
		$aResult = GroupByQueryHelper::BuildGroupByQueryParamsFromFilterAndExtraParams($oFilter, [
			'group_by'       => 'Organization.name',
			'group_by_label' => 'My custom label',
		]);

		$this->assertInstanceOf(Expression::class, $aResult['group_by_expression']);
		$this->assertSame('My custom label', $aResult['group_by_label']);
		$this->assertNotEmpty($aResult['sql']);
	}
}
