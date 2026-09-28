<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Sources\Forms\Block\DataModel;

use Combodo\iTop\Forms\Block\DataModel\AttributeChoiceFormBlock;
use Combodo\iTop\Service\DependencyInjection\ServiceLocator;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use ModelReflectionRuntime;

/**
 * @covers \Combodo\iTop\Forms\Block\DataModel\AttributeChoiceFormBlock
 */
class AttributeChoiceFormBlockTest extends ItopDataTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		ServiceLocator::GetInstance()->RegisterService('ModelReflection', new ModelReflectionRuntime());
	}

	/**
	 * Category used to choose the attribute to group objects lists as a tree
	 *
	 * @dataProvider ListAttributeCodesByCategoryHierarchicalKeyProvider
	 */
	public function testListAttributeCodesByCategoryHierarchicalKey(string $sClass, array $aExpectedAttCodes)
	{
		$this->assertSame($aExpectedAttCodes, array_values(AttributeChoiceFormBlock::ListAttributeCodesByCategory($sClass, 'hierarchical_key')));
	}

	public function ListAttributeCodesByCategoryHierarchicalKeyProvider(): array
	{
		return [
			'Hierarchical key' => ['Organization', ['parent_id']],
			'Hierarchical key of another class' => ['Group', ['parent_id']],
			'External key to the same class is excluded, as it can form loops' => ['UserRequest', []],
			'No hierarchical key' => ['Person', []],
		];
	}
}
