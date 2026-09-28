/**
 * Tree grouping for iTop DataTables.
 *
 * Displays the objects of a list as an expandable / collapsible tree, grouped on a hierarchical key of their class (see DataTableTreeGrouping PHP class).
 * - All objects are loaded at once (no pagination), each row having its tree node ID and the ID of its nearest ancestor displayed in the list, computed server-side
 * - Siblings are displayed in the server order, sorting by clicking on a header fetches the rows again from the server
 * - Descendants of the collapsed nodes are hidden through a DataTables search function, so rows are never rebuilt
 *
 * Usage: Apply the tree mode on the DataTable options with ApplyTreeModeOptions() before creating the table, then call Setup() once it is initialized (initComplete).
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license   http://opensource.org/licenses/AGPL-3.0
 */
var iTopDataTableTreeGrouping = (function ($) {
	'use strict';

	// Keys of the row data computed server-side, must be kept in sync. with DataTableTreeGrouping::ROW_KEY_* PHP constants
	// - ID of the tree node (object of the main class)
	var ROW_KEY_NODE_ID = '@tree_node_id';
	// - ID of the parent tree node, which is the nearest ancestor displayed in the list (0 if none)
	var ROW_KEY_PARENT_NODE_ID = '@tree_parent_node_id';

	// Namespace of all events bound by the plugin, so they can be unbound all at once
	var EVENT_NAMESPACE = '.itop-tree-grouping';

	/**
	 * Display the error returned by the server, the same way as dataTables.pipeline.js does for regular lists
	 *
	 * @param {Object} oSettings - DataTables settings
	 * @param {Object} oXhr      - jqXHR of the failed request
	 */
	function _showAjaxError(oSettings, oXhr) {
		var oDlg = $('<div></div>');
		$('body').append(oDlg);
		oDlg.html(oXhr.responseText);
		oDlg.dialog({
			title: oSettings.oLanguage.errorMessage,
			modal: true,
			width: 'auto',
			height: 'auto',
			maxHeight: $(window).height() * 0.7,
			maxWidth: '500',
			position: {my: "center", at: "center", of: window},
			buttons: [
				{
					text: oSettings.oLanguage.buttonOk,
					class: "ibo-is-primary ibo-is-neutral",
					click: function () {
						$(this).dialog('close');
					}
				}],
		});
	}

	/**
	 * Build the tree structure of the rows
	 *
	 * @param {Array} aRows - Rows as returned by the server, in the server order. Each one must have the ROW_KEY_NODE_ID and ROW_KEY_PARENT_NODE_ID fields
	 * @returns {{rows: Array, nodes: Object}} Rows in display order (depth-first, siblings keeping the server order) and nodes by ID as {row, parentId, childIds, depth}
	 */
	function _buildTree(aRows) {
		var oNodes = {};
		aRows.forEach(function (oRow) {
			oNodes[String(oRow[ROW_KEY_NODE_ID])] = {row: oRow, parentId: null, childIds: [], depth: 0};
		});

		var aRootIds = [];
		aRows.forEach(function (oRow) {
			var sId = String(oRow[ROW_KEY_NODE_ID]);
			var sParentId = String(oRow[ROW_KEY_PARENT_NODE_ID] || 0);
			if ((sParentId !== '0') && (sParentId !== sId) && oNodes.hasOwnProperty(sParentId)) {
				oNodes[sParentId].childIds.push(sId);
				oNodes[sId].parentId = sParentId;
			} else {
				aRootIds.push(sId);
			}
		});

		var aOrderedRows = [];
		var oVisitedIds = {};
		// Iterative depth-first traversal (no recursion limit), children being stacked in reverse order to be visited in the server order
		var fnVisit = function (sRootId) {
			var aStack = [{id: sRootId, depth: 0}];
			while (aStack.length > 0) {
				var oItem = aStack.pop();
				if (oVisitedIds.hasOwnProperty(oItem.id)) {
					continue;
				}
				oVisitedIds[oItem.id] = true;

				var oNode = oNodes[oItem.id];
				oNode.depth = oItem.depth;
				aOrderedRows.push(oNode.row);
				for (var iIdx = oNode.childIds.length - 1; iIdx >= 0; iIdx--) {
					aStack.push({id: oNode.childIds[iIdx], depth: oItem.depth + 1});
				}
			}
		};
		aRootIds.forEach(fnVisit);

		// Nodes that cannot be reached from a root are part of a loop, which should not be possible with a hierarchical key.
		// Display them as roots instead of losing them, detaching them from their parent to break the loop.
		aRows.forEach(function (oRow) {
			var sId = String(oRow[ROW_KEY_NODE_ID]);
			if (oVisitedIds.hasOwnProperty(sId)) {
				return;
			}
			var oNode = oNodes[sId];
			var oParentNode = oNodes[oNode.parentId];
			oParentNode.childIds.splice(oParentNode.childIds.indexOf(sId), 1);
			oNode.parentId = null;
			fnVisit(sId);
		});

		return {rows: aOrderedRows, nodes: oNodes};
	}

	/**
	 * @param {Object} oState - Tree state of the table
	 * @param {string} sNodeId
	 * @returns {boolean} True if one of the ancestors of the node is collapsed
	 */
	function _hasCollapsedAncestor(oState, sNodeId) {
		var oNode = oState.nodes[sNodeId];
		var sParentId = (oNode !== undefined) ? oNode.parentId : null;
		while (sParentId !== null) {
			if (oState.collapsed.has(sParentId)) {
				return true;
			}
			sParentId = oState.nodes[sParentId].parentId;
		}

		return false;
	}

	// Hide the descendants of the collapsed nodes of tables in tree mode, without rebuilding their rows (which keeps their selection).
	// Note: Registered only once for all tables, even if this file is loaded several times
	var fnSearch = function (oSettings, aSearchData, iDataIndex, oRowData) {
		var oState = oSettings._iTopTreeGrouping;
		if (oState === undefined) {
			return true;
		}

		return false === _hasCollapsedAncestor(oState, String(oRowData[ROW_KEY_NODE_ID]));
	};
	fnSearch.bIsiTopTreeGrouping = true;
	if (false === $.fn.dataTable.ext.search.some(function (fnExistingSearch) { return fnExistingSearch.bIsiTopTreeGrouping === true; })) {
		$.fn.dataTable.ext.search.push(fnSearch);
	}

	/**
	 * Apply the tree mode on the options of a DataTable (of a regular list), before creating it
	 *
	 * @param {Object} aOptions - DataTable options, modified
	 * @param {Object} oConfig - Tree grouping configuration, kept in the options for the setup
	 * @param {string} oConfig.ajaxUrl - URL used to (re)load the rows
	 * @param {Object} oConfig.ajaxData - POST params of the "search" operation to (re)load the rows
	 * @param {Object|null} oConfig.initData - Pre-loaded server data ({draw, recordsTotal, data:[…]}), null to load them from the server
	 * @param {Array} [oConfig.order] - Current sort of the rows as [column index, 'asc'|'desc'], if any
	 * @param {number} [oConfig.treeColumnIndex] - Index of the column displaying the tree structure (default is 0, 1 if there is a selection column)
	 * @param {Object} [oConfig.labels] - Localized labels of the togglers and toolbar buttons: {expand, collapse, expandAll, collapseAll}
	 * @returns {Object} aOptions
	 */
	function ApplyTreeModeOptions(aOptions, oConfig) {
		aOptions.itopTreeGrouping = oConfig;

		// All rows are loaded at once by the plugin, in the tree order
		aOptions.serverSide = false;
		aOptions.processing = false;
		aOptions.paging = false;
		aOptions.data = [];
		delete aOptions.ajax;
		// Sorting is done server-side when clicking on the headers, DataTables must keep the tree order
		aOptions.ordering = false;
		// Searching is used to hide the descendants of the collapsed nodes, no search input is displayed
		aOptions.searching = true;
		aOptions.filter = true;
		aOptions.dom = "<'ibo-datatable--toolbar'<'ibo-datatable--toolbar-left'><'ibo-datatable--toolbar-right' i>>t";
		// Always count all objects, even when some nodes are collapsed
		aOptions.language = $.extend({}, aOptions.language, {
			info: (aOptions.language && aOptions.language.info) ? aOptions.language.info.replace('_TOTAL_', '_MAX_') : '_MAX_',
			infoFiltered: ''
		});

		return aOptions;
	}

	/**
	 * Remove the tree mode from the options of a DataTable, so it can be used for a regular (server-side) list.
	 * Note: Only restores options that a regular list does not define itself, see DataTableUIBlockFactory::GetOptionsForRendering()
	 *
	 * @param {Object} aOptions - DataTable options, modified
	 * @returns {Object} aOptions
	 */
	function RemoveTreeModeOptions(aOptions) {
		delete aOptions.itopTreeGrouping;
		delete aOptions.data;
		aOptions.paging = true;
		aOptions.searching = false;
		aOptions.filter = false;

		return aOptions;
	}

	/**
	 * @param {DataTables.Api|Object} oApiOrOptions - DataTables API instance or DataTable options
	 * @returns {boolean} True if the DataTable is (or will be) in tree grouping mode
	 */
	function IsEnabled(oApiOrOptions) {
		var aOptions = (oApiOrOptions instanceof $.fn.dataTable.Api) ? oApiOrOptions.settings()[0].oInit : oApiOrOptions;

		return (aOptions !== undefined) && (aOptions !== null) && (aOptions.itopTreeGrouping !== undefined);
	}

	/**
	 * Initialize the tree mode of a DataTable created with options from ApplyTreeModeOptions(): load the rows as a tree and wire up collapse / expand and sort interactions.
	 * Can be called several times on the same table.
	 *
	 * @param {DataTables.Api} oDt - DataTables API instance
	 */
	function Setup(oDt) {
		var oConfig = oDt.settings()[0].oInit.itopTreeGrouping;
		if (oConfig === undefined) {
			return;
		}
		var $table = $(oDt.table().node());

		// Setup again on the same table: the response of a pending request of the previous setup must not be loaded
		var oPreviousState = oDt.settings()[0]._iTopTreeGrouping;
		if ((oPreviousState !== undefined) && (oPreviousState.xhr !== null)) {
			oPreviousState.xhr.abort();
		}

		var oLabels = $.extend({
			expand: Dict.S('UI:Datatables:TreeGrouping:Expand'),
			collapse: Dict.S('UI:Datatables:TreeGrouping:Collapse'),
			expandAll: Dict.S('UI:Treeview:ExpandAll'),
			collapseAll: Dict.S('UI:Treeview:CollapseAll')
		}, oConfig.labels);

		var oState = {
			// Nodes by ID, see _buildTree()
			nodes: {},
			// IDs of the collapsed nodes
			collapsed: new Set(),
			// Current sort, as sent to the server
			sortColIndex: Array.isArray(oConfig.order) ? parseInt(oConfig.order[0], 10) : -1,
			sortDir: (Array.isArray(oConfig.order) && (oConfig.order[1] === 'desc')) ? 'desc' : 'asc',
			// Pending request, if any
			xhr: null
		};

		oDt.settings()[0]._iTopTreeGrouping = oState;

		// ── (Re)load the table with rows from the server ─────────────────────────
		function _loadRows(aRows) {
			var oTree = _buildTree(aRows);
			oState.nodes = oTree.nodes;
			// Forget collapsed nodes that no longer exist or no longer have children
			oState.collapsed.forEach(function (sNodeId) {
				if ((false === oTree.nodes.hasOwnProperty(sNodeId)) || (oTree.nodes[sNodeId].childIds.length === 0)) {
					oState.collapsed.delete(sNodeId);
				}
			});

			oDt.clear();
			oDt.rows.add(oTree.rows);
			oDt.draw();

			// Expand / collapse all buttons are useless if no node has children
			var bHasHierarchy = Object.keys(oTree.nodes).some(function (sNodeId) {
				return oTree.nodes[sNodeId].childIds.length > 0;
			});
			$table.closest('.dataTables_wrapper').find('.ibo-datatable--tree-toolbar').toggleClass('ibo-is-hidden', !bHasHierarchy);

			// Update the count of objects in the panel, as regular lists do with the server response
			$table.closest('.ibo-panel').find('.ibo-datatable--result-count').html(aRows.length);
		}

		// ── Fetch sorted data from server and rebuild tree, keeping the collapsed nodes ──
		function _fetchData() {
			var oParams = $.extend({}, oConfig.ajaxData, {start: 0, end: 0, draw: 1});
			if (oState.sortColIndex >= 0) {
				oParams.order = [{column: oState.sortColIndex, dir: oState.sortDir}];
			}
			var $wrapper = $table.closest('.dataTables_wrapper');
			$wrapper.block({
				message: '<i class="fa fa-sync-alt fa-spin fa-fw"></i>',
				css: {border: '0px'}
			});

			// Only the last request matters (eg. when clicking several times on the headers)
			if (oState.xhr !== null) {
				oState.xhr.abort();
			}
			var oXhr = $.post(oConfig.ajaxUrl, oParams);
			oState.xhr = oXhr;
			oXhr
				.done(function (oResponse) {
					_loadRows((oResponse && oResponse.data) ? oResponse.data : []);
				})
				.fail(function (oFailedXhr, sTextStatus) {
					if (sTextStatus === 'abort') {
						return;
					}
					$wrapper.unblock();
					_showAjaxError(oDt.settings()[0], oFailedXhr);
				})
				.always(function () {
					if (oState.xhr === oXhr) {
						oState.xhr = null;
					}
				});
		}

		// ── Add indent spacer + toggle button to the tree cell of each row, and sync. togglers with the state ──
		function _applyTreeUi() {
			oDt.rows().every(function () {
				var oTr = this.node();
				var sNodeId = String(this.data()[ROW_KEY_NODE_ID]);
				var oNode = oState.nodes[sNodeId];
				if (!oTr || (oNode === undefined)) {
					return;
				}

				var $tr = $(oTr);
				if (false === $tr.hasClass('ibo-datatable--tree-processed')) {
					$tr.addClass('ibo-datatable--tree-processed');

					// Indentation spacer, its width depends on the depth (see SCSS)
					var $spacer = $('<span class="ibo-datatable--tree-spacer"></span>')
						.css('--ibo-datatable--tree-depth', oNode.depth);
					var $treeCell = $tr.find('td').eq(oConfig.treeColumnIndex || 0);
					if (oNode.childIds.length > 0) {
						var $toggle = $('<button type="button"></button>')
							.addClass('ibo-datatable--tree-toggle')
							.attr('data-node-id', sNodeId)
							.append('<span class="fas" aria-hidden="true"></span>');
						$treeCell.prepend($toggle).prepend($spacer);
					} else {
						$treeCell.prepend($('<span class="ibo-datatable--tree-leaf"></span>')).prepend($spacer);
					}
				}

				if (oNode.childIds.length > 0) {
					var bCollapsed = oState.collapsed.has(sNodeId);
					var sLabel = bCollapsed ? oLabels.expand : oLabels.collapse;
					$tr.find('.ibo-datatable--tree-toggle')
						.attr('aria-expanded', bCollapsed ? 'false' : 'true')
						.attr('aria-label', sLabel)
						.attr('title', sLabel)
						.children('.fas')
						.toggleClass('fa-caret-right', bCollapsed)
						.toggleClass('fa-caret-down', !bCollapsed);
				}
			});
		}

		// ── Expand / collapse all nodes ───────────────────────────────────────────
		function _expandAll() {
			oState.collapsed.clear();
			oDt.draw(false);
		}

		function _collapseAll() {
			$.each(oState.nodes, function (sNodeId, oNode) {
				if (oNode.childIds.length > 0) {
					oState.collapsed.add(sNodeId);
				}
			});
			oDt.draw(false);
		}

		// ── Add the "Expand all" / "Collapse all" buttons in the toolbar above the table ──
		function _addToolbarButtons() {
			var $toolbar = $table.closest('.dataTables_wrapper').find('.ibo-datatable--toolbar-left').first();
			$toolbar.find('.ibo-datatable--tree-toolbar').remove();

			var fnMakeButton = function (sLabel, sIconClass, fnOnClick) {
				return $('<button type="button" class="ibo-button ibo-is-alternative ibo-is-neutral" data-role="ibo-button"></button>')
					.attr('title', sLabel)
					.append($('<span class="ibo-button--icon" aria-hidden="true"></span>').addClass(sIconClass))
					.append($('<span class="ibo-button--label"></span>').text(sLabel))
					.on('click' + EVENT_NAMESPACE, fnOnClick);
			};
			$('<div class="ibo-datatable--tree-toolbar ibo-button-group"></div>')
				.append(fnMakeButton(oLabels.expandAll, 'fas fa-plus-square', _expandAll).attr('data-role', 'ibo-datatable--tree-expand-all'))
				.append(fnMakeButton(oLabels.collapseAll, 'fas fa-minus-square', _collapseAll).attr('data-role', 'ibo-datatable--tree-collapse-all'))
				.appendTo($toolbar);
		}

		// ── Attach sort click handlers to visible column headers ──────────────────
		function _attachSortHandlers() {
			// DataTables with scrollX duplicates the header; the user sees/clicks the
			// copy in .dataTables_scrollHead.  Attach there first, fall back to the
			// table's own <thead> if no wrapper exists.
			var $wrapper = $table.closest('.dataTables_wrapper');
			var $ths = $wrapper.find('.dataTables_scrollHead thead th');
			if ($ths.length === 0) {
				$ths = $table.find('thead th');
			}

			// Reuse the DataTables native classes so sorting indicators look the same as for a regular list.
			// Note: Columns that cannot be sorted in a regular list (selection, row actions) cannot be sorted either here.
			// Note: DataTables marks all columns as not sortable as ordering is disabled, so we rely on the columns definition
			var oSettings = oDt.settings()[0];
			var aColumnsDefinition = oSettings.oInit.columns || oSettings.oInit.aoColumns || [];
			var fnIsSortable = function (iColIndex) {
				var oColumnDefinition = aColumnsDefinition[iColIndex];
				return (oColumnDefinition !== undefined) && (oColumnDefinition !== null)
					&& (oColumnDefinition.orderable !== false) && (oColumnDefinition.sortable !== false) && (oColumnDefinition.bSortable !== false);
			};
			$ths.each(function (iIdx) {
				if (fnIsSortable(iIdx)) {
					$(this).removeClass('sorting_disabled').addClass('sorting');
					if (iIdx === oState.sortColIndex) {
						$(this)
							.addClass('sorting_' + oState.sortDir)
							.attr('aria-sort', (oState.sortDir === 'asc') ? 'ascending' : 'descending');
					}
				}
			});

			$ths.off('click' + EVENT_NAMESPACE).on('click' + EVENT_NAMESPACE, function () {
				var iColIndex = $(this).index();
				if (false === fnIsSortable(iColIndex)) {
					return;
				}

				if (oState.sortColIndex === iColIndex) {
					oState.sortDir = oState.sortDir === 'asc' ? 'desc' : 'asc';
				} else {
					oState.sortColIndex = iColIndex;
					oState.sortDir = 'asc';
				}

				// Update visual indicators
				$ths.removeClass('sorting_asc sorting_desc').removeAttr('aria-sort');
				$(this)
					.addClass('sorting_' + oState.sortDir)
					.attr('aria-sort', (oState.sortDir === 'asc') ? 'ascending' : 'descending');

				// Re-fetch from server with new sort params, preserving collapse state
				_fetchData();
			});
		}

		// Unbind events of a previous setup on the same table, if any
		$table.off(EVENT_NAMESPACE);

		// ── Event: collapse / expand a node ───────────────────────────────────────
		// Note: Bound on the tbody so propagation can be stopped before reaching the handlers selecting the row (bound on the table wrapper)
		$(oDt.table().body()).off(EVENT_NAMESPACE).on('click' + EVENT_NAMESPACE, '.ibo-datatable--tree-toggle', function (e) {
			e.stopPropagation();
			var sNodeId = $(this).attr('data-node-id');
			if (oState.collapsed.has(sNodeId)) {
				oState.collapsed.delete(sNodeId);
			} else {
				oState.collapsed.add(sNodeId);
			}
			// Descendants of the collapsed nodes are filtered by the search function
			oDt.draw(false);
		});

		// ── Event: apply tree UI after every DataTable draw ───────────────────────
		$table.on('draw.dt' + EVENT_NAMESPACE, function () {
			_applyTreeUi();
		});

		// Used by Refresh()
		oState.refresh = _fetchData;

		// ── Bootstrap with pre-loaded initData if any (no extra round-trip needed) ─
		_addToolbarButtons();
		_attachSortHandlers();
		if (oConfig.initData && Array.isArray(oConfig.initData.data)) {
			_loadRows(oConfig.initData.data);
		} else {
			_fetchData();
		}
	}

	/**
	 * Reload the rows of a DataTable in tree mode from the server, keeping the collapsed nodes and the current sort.
	 * Note: Lists are refreshed by triggering the "refresh.datatable.itop" event on the table, which calls this method in tree mode.
	 *
	 * @param {DataTables.Api} oDt - DataTables API instance
	 */
	function Refresh(oDt) {
		var oState = oDt.settings()[0]._iTopTreeGrouping;
		// Nothing to refresh if the tree is not set up yet, its rows will be loaded by the setup
		if (oState !== undefined) {
			oState.refresh();
		}
	}

	return {
		ApplyTreeModeOptions: ApplyTreeModeOptions,
		RemoveTreeModeOptions: RemoveTreeModeOptions,
		IsEnabled: IsEnabled,
		Setup: Setup,
		Refresh: Refresh
	};

}(jQuery));
