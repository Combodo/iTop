<?php

namespace Combodo\iTop\Test\UnitTest\Core;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use CoreException;
use Expression;
use FieldExpression;
use FunctionExpression;

class ExpressionTest extends ItopDataTestCase
{
	public const USE_TRANSACTION = false;

	/**
	 * @dataProvider CheckAggregationFunctionProvider
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testCheckAggregationFunction($sInput, $sExpectedVerb)
	{
		$this->assertSame($sExpectedVerb, FunctionExpression::CheckAggregationFunction($sInput));
	}

	public function CheckAggregationFunctionProvider()
	{
		return [
			'count lowercase'  => ['count', 'COUNT'],
			'sum lowercase'    => ['sum', 'SUM'],
			'avg mixed case'   => ['Avg', 'AVG'],
			'min uppercase'    => ['MIN', 'MIN'],
			'max with spaces'  => [' max ', 'MAX'],
		];
	}

	/**
	 * @dataProvider CheckAggregationFunctionRejectedProvider
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testCheckAggregationFunctionRejectsUnsupported($sInput)
	{
		$this->expectException(CoreException::class);
		FunctionExpression::CheckAggregationFunction($sInput);
	}

	public function CheckAggregationFunctionRejectedProvider()
	{
		return [
			'empty'                => [''],
			'unknown function'     => ['median'],
			'with parenthesis'     => ['count(1)'],
			'with a space'         => ['count distinct'],
			'with an operator'     => ['count+1'],
		];
	}

	/**
	 * A function expression whose verb is not a plain function name must not be rendered as-is.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testRenderExpressionRejectsInvalidVerb()
	{
		$oArg = new FieldExpression('id', 'UserRequest');

		// A regular function name renders normally
		$oValid = new FunctionExpression('COUNT', [$oArg]);
		$this->assertSame('COUNT(`UserRequest`.`id`)', $oValid->RenderExpression());

		// A verb that is not a plain function name is rejected rather than emitted into the resulting expression
		$oInvalid = new FunctionExpression('count distinct', [$oArg]);
		$this->expectException(CoreException::class);
		$oInvalid->RenderExpression();
	}

	/**
	 * A backtick inside a field identifier must be doubled so the rendered value stays a single quoted identifier.
	 *
	 * @dataProvider RenderExpressionIdentifierProvider
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testRenderExpressionEscapesIdentifier($sName, $sParent, $sExpected)
	{
		$oField = new FieldExpression($sName, $sParent);
		$this->assertSame($sExpected, $oField->RenderExpression());
	}

	public function RenderExpressionIdentifierProvider()
	{
		return [
			'plain name and parent'   => ['status', 'UserRequest', '`UserRequest`.`status`'],
			'plain name no parent'    => ['status', '', '`status`'],
			'backtick in the name'    => ['id` AND SLEEP(1) OR `x', 'UserRequest', '`UserRequest`.`id`` AND SLEEP(1) OR ``x`'],
			'backtick in the parent'  => ['id', 'Use`rRequest', '`Use``rRequest`.`id`'],
			'backtick no parent'      => ['na`me', '', '`na``me`'],
		];
	}

	/**
	 * The aggregation factory builds a function expression applying a supported function to a single,
	 * safely escaped field identifier.
	 *
	 * @dataProvider FromAggregationProvider
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testFromAggregation($sFunction, $sAttributeCode, $sAlias, $sExpected)
	{
		$oExpr = FunctionExpression::FromAggregation($sFunction, $sAttributeCode, $sAlias);
		$this->assertSame($sExpected, $oExpr->RenderExpression());
	}

	public function FromAggregationProvider()
	{
		return [
			'sum lowercase'                    => ['sum', 'id', 'UserRequest', 'SUM(`UserRequest`.`id`)'],
			'max with spaces'                  => [' max ', 'id', 'UserRequest', 'MAX(`UserRequest`.`id`)'],
			'attribute kept as one identifier' => ['max', 'id` AND SLEEP(1) OR `x', 'UserRequest', 'MAX(`UserRequest`.`id`` AND SLEEP(1) OR ``x`)'],
		];
	}

	/**
	 * The aggregation factory rejects an unsupported function before building anything.
	 *
	 * @since 3.2.4 3.3.1 3.4.0 N°9742
	 */
	public function testFromAggregationRejectsUnsupportedFunction()
	{
		$this->expectException(CoreException::class);
		FunctionExpression::FromAggregation('median', 'id', 'UserRequest');
	}

	/**
	 * @dataProvider ListParametersProvider
	 * @param $sOQL
	 * @param $aExpected
	 *
	 * @throws \OQLException
	 */
	public function testListParameters($sOQL, $aExpected)
	{
		$oExpression = Expression::FromOQL($sOQL);
		$aParameters = $oExpression->ListParameters();
		$aResult = [];
		foreach ($aParameters as $oVarExpr) {
			/** var \VariableExpression $oVarExpr */
			$aResult[] = $oVarExpr->RenderExpression();
		}
		$this->debug($aResult);
		$this->assertSame(array_diff($aExpected, $aResult), array_diff($aResult, $aExpected));
	}

	public function ListParametersProvider()
	{
		return [
			['1', []],
			[':id = 2', [':id']],
			['expiration_date < DATE_SUB(NOW(), INTERVAL :expiration_days DAY)', [':expiration_days']],
			['id IN (SELECT Organization WHERE :id = 2)', [':id']],
			['id IN (:id, 2)', [':id']],
			["B.name LIKE :name", [':name']],
			["name REGEXP :regexp", [':regexp']],
			[" t.agent_id = :current_contact_id", [':current_contact_id']],
			["INET_ATON(dev.managementip) > INET_ATON('10.22.32.224') AND INET_ATON(:ip) < INET_ATON('10.22.32.255')", [':ip']],
			["((`UserRequest`.`status` IN ('closed','rejected','resolved')))", []],
		];
	}
}
