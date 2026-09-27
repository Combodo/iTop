/**
 * Tree grouping for iTop DataTables.
 *
 * Activated when a DataTable has the 'sTreeGroupingAttr' option set.
 * Transforms a flat list of objects into an expandable/collapsible tree grouped by parent ID.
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
	 * Initialize hierarchical mode for an already-created DataTable.
	 *
	 * The DataTable must have been created with serverSide:false, paging:false,
	 * ordering:false, searching:true (to filter the collapsed nodes) and data:[].
	 * This function populates it with tree-structured data and wires up collapse/expand and column-sort interactions.
	 *
	 * @param {string}         sTableId  - DOM id of the <table> element (without #)
	 * @param {DataTables.Api} oDt       - DataTables API instance
	 * @param {Object}         oConfig
	 * @param {string}         oConfig.ajaxUrl    - URL used to refresh data
	 * @param {Object}         oConfig.ajaxData   - POST params for the search operation
	 * @param {Object}         oConfig.initData   - pre-loaded server data
	 *                                              ({draw, recordsTotal, data:[…]})
	 * @param {Object}         oConfig.labels     - localized labels of the togglers and toolbar buttons: {expand, collapse, expandAll, collapseAll}
	 */
	function setup(sTableId, oDt, oConfig) {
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
			sortColIndex: -1,
			sortDir: 'asc',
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
			$('#' + sTableId).closest('.dataTables_wrapper').find('.ibo-datatable--tree-toolbar').toggleClass('ibo-is-hidden', !bHasHierarchy);

			// Update the count of objects in the panel, as regular lists do with the server response
			$('#' + sTableId).closest('.ibo-panel').find('.ibo-datatable--result-count').html(aRows.length);
		}

		// ── Fetch sorted data from server and rebuild tree ────────────────────────
		// bResetCollapsed: true resets expanded/collapsed state (use for full refresh),
		//                  false preserves it (use for sort-only re-fetch).
		function _fetchData(bResetCollapsed) {
			var oParams = $.extend({}, oConfig.ajaxData, {start: 0, end: 0, draw: 1});
			if (oState.sortColIndex >= 0) {
				oParams.order = [{column: oState.sortColIndex, dir: oState.sortDir}];
			}
			var $wrapper = $('#' + sTableId).closest('.dataTables_wrapper');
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
					if (bResetCollapsed) {
						oState.collapsed.clear();
					}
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

		// ── Add indent spacer + toggle button to the first cell of each row, and sync. togglers with the state ──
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
					var $firstCell = $tr.find('td').eq(0);
					if (oNode.childIds.length > 0) {
						var $toggle = $('<button type="button"></button>')
							.addClass('ibo-datatable--tree-toggle')
							.attr('data-node-id', sNodeId)
							.append('<span class="fas" aria-hidden="true"></span>');
						$firstCell.prepend($toggle).prepend($spacer);
					} else {
						$firstCell.prepend($('<span class="ibo-datatable--tree-leaf"></span>')).prepend($spacer);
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
			var $toolbar = $('#' + sTableId).closest('.dataTables_wrapper').find('.ibo-datatable--toolbar-left').first();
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
			var $wrapper = $('#' + sTableId).closest('.dataTables_wrapper');
			var $ths = $wrapper.find('.dataTables_scrollHead thead th');
			if ($ths.length === 0) {
				$ths = $('#' + sTableId + ' thead th');
			}

			// Reuse the DataTables native classes so sorting indicators look the same as for a regular list
			var oSettings = oDt.settings()[0];
			$ths.each(function (iIdx) {
				var oCol = oSettings.aoColumns[iIdx];
				if (oCol && typeof oCol.mData === 'string') {
					$(this).addClass('sorting');
				}
			});

			$ths.off('click' + EVENT_NAMESPACE).on('click' + EVENT_NAMESPACE, function () {
				var iColIndex = $(this).index();
				var oCol = oSettings.aoColumns[iColIndex];
				if (!oCol || typeof oCol.mData !== 'string') {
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
				_fetchData(false);
			});
		}

		// Unbind events of a previous setup on the same table, if any
		var $table = $('#' + sTableId);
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

		// ── Event: refresh (triggered externally via refresh.datatable.itop) ──────
		$table.on('refresh.datatable.itop' + EVENT_NAMESPACE, function () {
			_fetchData(true);
		});

		// ── Bootstrap with pre-loaded initData (no extra round-trip needed) ───────
		_addToolbarButtons();
		_loadRows((oConfig.initData && Array.isArray(oConfig.initData.data)) ? oConfig.initData.data : []);
		_attachSortHandlers();
	}

	return {setup: setup};

}(jQuery));
