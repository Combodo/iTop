<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Application\UI\Base\Component\DataTable;

use Combodo\iTop\Application\UI\Base\Component\DataTable\DataTable;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;

/**
 * @covers \Combodo\iTop\Application\UI\Base\Component\DataTable\DataTable
 */
class DataTableTest extends ItopDataTestCase
{
	/**
	 * Used by the "Refresh" action of lists and by the auto-refresh of dashboards
	 */
	public function testGetJSRefreshTriggersTheRefreshOfTheList()
	{
		$sJSRefresh = (new DataTable('datatable_test'))->GetJSRefresh();

		$this->assertStringContainsString("$('#datatable_test').trigger('refresh.datatable.itop');", $sJSRefresh);
		$this->assertStringNotContainsString('ajax.reload', $sJSRefresh, 'Lists grouped as a tree have no Ajax source, the list must reload its rows itself depending on its mode');
	}

	public function testTreeGroupingPluginIsLoaded()
	{
		$this->assertContains('js/dataTables.tree-grouping.js', DataTable::DEFAULT_JS_FILES_REL_PATH);
		$this->assertFileExists(APPROOT.'js/dataTables.tree-grouping.js');
	}
}
