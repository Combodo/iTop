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
	 * Build node map and parent-child relationships from flat data.
	 *
	 * @param {Array}  aData      - flat row array (each item must have the ROW_KEY_NODE_ID and ROW_KEY_PARENT_NODE_ID fields)
	 * @returns {{roots: Array, nodeMap: Object}}
	 */
	function _buildTree(aData) {
		var oNodeMap = {};
		var aRoots = [];

		// First pass: create a node for every row
		aData.forEach(function (oRow) {
			oNodeMap[String(oRow[ROW_KEY_NODE_ID])] = $.extend(true, {}, oRow, {
				_itop_children: [],
				_itop_has_children: false,
				_itop_parent_node_id: null,
				_itop_depth: 0
			});
		});

		// Second pass: wire parent ↔ child links
		aData.forEach(function (oRow) {
			var sId = String(oRow[ROW_KEY_NODE_ID]);
			var sParentId = String(oRow[ROW_KEY_PARENT_NODE_ID] || '');

			if (sParentId && sParentId !== '0' && sParentId !== sId && oNodeMap[sParentId]) {
				oNodeMap[sParentId]._itop_children.push(oNodeMap[sId]);
				oNodeMap[sParentId]._itop_has_children = true;
				oNodeMap[sId]._itop_parent_node_id = sParentId;
			} else {
				aRoots.push(oNodeMap[sId]);
			}
		});

		return {roots: aRoots, nodeMap: oNodeMap};
	}

	/**
	 * Flatten the tree in depth-first order, preserving the server-side sort order of siblings.
	 *
	 * @param {Array}  aNodes - nodes at the current level (roots or children)
	 * @param {number} iDepth - depth of these nodes (0 = root)
	 * @returns {Array} - flat list in display order
	 */
	function _flattenTree(aNodes, iDepth) {
		var aResult = [];
		aNodes.forEach(function (oNode) {
			oNode._itop_depth = iDepth;
			aResult.push(oNode);
			if (oNode._itop_children.length > 0) {
				aResult = aResult.concat(_flattenTree(oNode._itop_children, iDepth + 1));
			}
		});
		return aResult;
	}

	/**
	 * Filter the sorted flat list to hide descendants of collapsed nodes.
	 *
	 * @param {Array}  aSortedData - full DFS-ordered flat list
	 * @param {Object} oNodeMap    - {id → node} map
	 * @param {Set}    oCollapsed  - set of collapsed node IDs
	 * @returns {Array}
	 */
	function _getVisibleData(aSortedData, oNodeMap, oCollapsed) {
		return aSortedData.filter(function (oRow) {
			var sParentId = oRow._itop_parent_node_id;
			while (sParentId) {
				if (oCollapsed.has(sParentId)) {
					return false;
				}
				var oParent = oNodeMap[sParentId];
				sParentId = oParent ? oParent._itop_parent_node_id : null;
			}
			return true;
		});
	}

	/**
	 * Initialize hierarchical mode for an already-created DataTable.
	 *
	 * The DataTable must have been created with serverSide:false, paging:false,
	 * ordering:false, and data:[].  This function populates it with tree-structured
	 * data and wires up collapse/expand and column-sort interactions.
	 *
	 * @param {string}         sTableId  - DOM id of the <table> element (without #)
	 * @param {DataTables.Api} oDt       - DataTables API instance
	 * @param {Object}         oConfig
	 * @param {string}         oConfig.ajaxUrl    - URL used to refresh data
	 * @param {Object}         oConfig.ajaxData   - POST params for the search operation
	 * @param {Object}         oConfig.initData   - pre-loaded server data
	 *                                              ({draw, recordsTotal, data:[…]})
	 */
	function setup(sTableId, oDt, oConfig) {
		var oState = {
			allData: [],
			sortedData: [],
			nodeMap: {},
			collapsed: new Set(),
			sortColIndex: -1,
			sortDir: 'asc',
			// Pending request, if any
			xhr: null
		};

		// ── Rebuild tree from oState.allData ──────────────────────────────────────
		function _rebuild() {
			var oTree = _buildTree(oState.allData);
			oState.nodeMap = oTree.nodeMap;
			oState.sortedData = _flattenTree(oTree.roots, 0);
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
					oState.allData = (oResponse && oResponse.data) ? oResponse.data : [];
					if (bResetCollapsed) {
						oState.collapsed = new Set();
					}
					_rebuild();
					_redraw();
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

		// ── Update DataTable with currently visible rows ───────────────────────────
		function _redraw() {
			var aVisible = _getVisibleData(oState.sortedData, oState.nodeMap, oState.collapsed);
			oDt.clear();
			oDt.rows.add(aVisible);
			oDt.draw(false);
		}

		// ── Add indent spacer + toggle button to the first cell of each row ───────
		function _applyTreeUi() {
			oDt.rows().every(function () {
				var oTr = this.node();
				var oData = this.data();
				if (!oTr || $(oTr).hasClass('ibo-datatable--tree-processed')) {
					return;
				}
				$(oTr).addClass('ibo-datatable--tree-processed');

				var iDepth = oData._itop_depth || 0;
				var sNodeId = String(oData[ROW_KEY_NODE_ID]);
				var $firstCell = $(oTr).find('td').eq(0);

				// Indentation spacer, its width depends on the depth (see SCSS)
				var $spacer = $('<span class="ibo-datatable--tree-spacer"></span>')
					.css('--ibo-datatable--tree-depth', iDepth);

				if (oData._itop_has_children) {
					var bCollapsed = oState.collapsed.has(sNodeId);
					var $toggle = $('<span></span>')
						.addClass('ibo-datatable--tree-toggle fas ' + (bCollapsed ? 'fa-caret-right' : 'fa-caret-down'))
						.attr('data-node-id', sNodeId);
					$firstCell.prepend($toggle).prepend($spacer);
				} else {
					$firstCell.prepend($('<span class="ibo-datatable--tree-leaf"></span>')).prepend($spacer);
				}
			});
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
			_redraw();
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
		if (oConfig.initData && Array.isArray(oConfig.initData.data)) {
			oState.allData = oConfig.initData.data;
		}

		_rebuild();
		_redraw();
		_attachSortHandlers();
	}

	return {setup: setup};

}(jQuery));
