/* Copyright (C) 2026		Laurent Destailleur         <eldy@users.sourceforge.net>
 * Copyright (C) 2026		Nick Fragoulis
 */

/**
 * \file    htdocs/ai/js/ai.js
 * \brief   JavaScript capabilities for the AI module.
 * \ingroup ai
 */


/**
 * Handle UI interactions for the MCP tools configuration interface.
 * configure_tools.php
 * Provides responsive controls, grouping, collapse/expand states,
 * and dynamic class toggles for elements within configure_tools.php.
 */
jQuery(document).ready(function($) {
	/**
	 * Collapse or expand tool group rows when clicking on their group header.
	 *
	 * Expects a '.trgroup' container with a 'data-group' attribute matching
	 * the class name of the target rows to toggle.
	 *
	 * @listens click
	 * @return {void}
	 */
	$(".mcp-trigger-collapse").on("click", function() {
		var $headerRow = $(this).closest(".trgroup");
		var groupId    = $headerRow.attr("data-group");

		if (groupId) {
			$("." + groupId).toggle();
			$headerRow.toggleClass("collapsed");
		}
	});

	/**
	 * Open a popup with the technical definition of a tool, as sent to the LLM.
	 *
	 * Expects a 'data-target' attribute with the id of the hidden block to show.
	 *
	 * @listens click
	 * @return {void}
	 */
	$(".ai-tool-definition").on("click", function(event) {
		event.preventDefault();
		$("#" + $(this).attr("data-target")).dialog({
			title: $(this).attr("data-title"),
			width: Math.min(800, $(window).width() - 20),
			maxHeight: $(window).height() - 40,
			modal: true
		});
	});

	/**
	 * Keep the external MCP configuration help state across page reloads.
	 */
	var mcpHelpStorageKey = 'dolibarr_mcp_external_config_help_open_' + window.location.pathname;
	try {
		if (window.sessionStorage.getItem(mcpHelpStorageKey) === '1') {
			$('#mcpexternalconfighelp').show();
		}
	} catch (e) {
		// sessionStorage can be unavailable in hardened browsers
	}
	$('.mcpexternalconfighelp-toggle').on('click', function(event) {
		event.preventDefault();
		$('#mcpexternalconfighelp').toggle();
		try {
			window.sessionStorage.setItem(mcpHelpStorageKey, $('#mcpexternalconfighelp').is(':visible') ? '1' : '0');
		} catch (e) {
			// sessionStorage can be unavailable in hardened browsers
		}
	});
});
