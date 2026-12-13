/**
 * Log a tooltip trace to the console, only when the Dolibarr JS debug mode is on
 * (Dolibarr.debugMode(true) in the browser console).
 *
 * @param {string} msg
 */
function tooltipDebugLog(msg) {
	if (typeof Dolibarr !== "undefined" && typeof Dolibarr.log === "function") {
		Dolibarr.log(msg);
	}
}

/**
 * Initialize standard tooltips.
 *
 * @param {HTMLElement|jQuery} root
 */
function initTooltips(root) {
	const $root = jQuery(root);

	const $elements = $root
		.filter(".classfortooltip")
		.add($root.find(".classfortooltip"));

	$elements.each(function () {
		const $el = jQuery(this);

		if ($el.data("ui-tooltip")) {
			$el.tooltip("destroy");
		}

		// Action buttons (butAction, butActionRefused, butActionDelete...) show their tooltip after a longer delay
		// The show delay can also be set per element with the data-delayfortooltip attribute
		const customDelay = parseInt($el.attr("data-delayfortooltip"), 10);
		const showDelay = isNaN(customDelay) ? (/(^|\s)butAction/.test(this.className) ? 600 : 50) : customDelay;

		$el.tooltip({
			tooltipClass: "mytooltip",
			show: { collision: "flipfit", effect: "toggle", delay: showDelay, duration: 20 },
			hide: { delay: 250, duration: 20 },
			content: function () {
				return $el.prop("title");
			}
		});

		// Close the tooltip on click to cancel the pending show timer, so the tooltip does not appear
		// behind a modal dialog opened by the click. Also re-close it once on the next focusin, because
		// a jQuery UI modal dialog restores the focus to the triggering element on close, which reopens
		// the tooltip (jQuery UI close() clears the fx queue and cancels the pending show).
		$el.off("click.closetooltip focusin.closetooltip").on("click.closetooltip", function () {
			$el.tooltip("close");
			tooltipDebugLog("close tooltip");
			$el.off("focusin.closetooltip").one("focusin.closetooltip", function () {
				$el.tooltip("close");
			});
		});
	});
}

/**
 * Initialize AJAX tooltips.
 *
 * @param {HTMLElement|jQuery} root
 * @param {string} baseUrl
 */
function initAjaxTooltips(root, baseUrl) {
	const $root = jQuery(root);

	const $elements = $root
		.filter(".classforajaxtooltip")
		.add($root.find(".classforajaxtooltip"));

	const openDelay = 100;
	const $storeElem = jQuery("#dialogforpopup");
	const currentToken = jQuery("meta[name=anti-csrf-currenttoken]").attr("content");

	/* New code for ajax tooltips */
	/* Commented and restored the old one, because the new one generates 3 troubles:
	   tooltips flashes when appearing + Double output + the tooltip "tocomplete" also appears and disappears quickly
	   Pb seems due to the addition of ".ajaxTooltip" after "mouseover" or "mouseout"
	$elements.each(function () {
		const $el = jQuery(this);

		if ($el.data("ui-tooltip")) {
			$el.tooltip("destroy");
		}

		$el.tooltip({
			tooltipClass: "mytooltip",
			show: { collision: "flipfit", effect: "toggle", delay: 0, duration: 20 },
			hide: { delay: 250, duration: 20 }
		});

		$el.off("mouseover.ajaxTooltip mouseout.ajaxTooltip");

		$el.on("mouseover.ajaxTooltip", function (event) {
			tooltipDebugLog("initAjaxTooltips on mouseover.ajaxTooltip we will create timer for ajax call");

			event.stopImmediatePropagation();
			clearTimeout($storeElem.data("openTimeoutId"));

			const params = JSON.parse($el.attr("data-params") || "{}");
			params.token = currentToken;

			$storeElem.data("openTimeoutId", setTimeout(() => {
				$elements.tooltip("close");

				jQuery.ajax({
					url: baseUrl + "/core/ajax/ajaxtooltip.php",
					type: "post",
					async: true,
					data: params,
					success: function (response) {
						if ($el.is(":hover")) {
							$el.tooltip("option", "content", response);
							$el.tooltip("open");
						}
					}
				});
			}, openDelay));
		});

		$el.on("mouseout.ajaxTooltip", function (event) {
			tooltipDebugLog("mouse out of a .classforajaxtooltip");

			event.stopImmediatePropagation();
			clearTimeout($storeElem.data("openTimeoutId"));
			$elements.tooltip("close");
		});
	});
	*/
	/* Old code for ajax tooltip */
	//$elements = jQuery(".classforajaxtooltip");
	$elements.tooltip({
		tooltipClass: "mytooltip",
		show: { collision: "flipfit", effect:"toggle", delay: 0, duration: 20 },
		hide: { delay: 250, duration: 20 }
	});

	$elements.off("mouseover mouseout");

	$elements.on("mouseover", function(event) {
		tooltipDebugLog("initAjaxTooltips on mouseover we will create timer for ajax call for ajaxtooltip");
		event.stopImmediatePropagation();
		clearTimeout($storeElem.data("openTimeoutId"));

		var params = JSON.parse($(this).attr("data-params"));
		params.token = currentToken;
		var elemfortooltip = $(this);

		$storeElem.data("openTimeoutId", setTimeout(function() {
			$elements.tooltip("close");
			$.ajax({
				url: baseUrl + "/core/ajax/ajaxtooltip.php",
				type: "post",
				async: true,
				data: params,
				success: function(response){
					// Setting content option
					tooltipDebugLog("ajax success");
					if (elemfortooltip.is(":hover")) {
						elemfortooltip.tooltip("option","content",response);
						elemfortooltip.tooltip("open");
					}
				}
			});
		}, openDelay));
	});
	$elements.on("mouseout", function(event) {
		tooltipDebugLog("mouse out of a .classforajaxtooltip");
	    event.stopImmediatePropagation();
	    clearTimeout($storeElem.data("openTimeoutId"));
	    $elements.tooltip("close");
	});
}

/**
 * Initialize click-to-open tooltip dialogs.
 * Works whether root is a container or a direct element.
 *
 * @param {HTMLElement|jQuery} root - Element or container to scan.
 * @param {number} dialogWidth - Width of the dialog.
 */
function initTooltipDialogs(root, dialogWidth) {
	const $root = jQuery(root);

	// Dialog elements (self + descendants)
	const $dialogs = $root
		.filter(".classfortooltiponclicktext")
		.add($root.find(".classfortooltiponclicktext"));

	$dialogs.each(function () {
		const $dialog = jQuery(this);

		if ($dialog.data("ui-dialog")) {
			$dialog.dialog("destroy");
		}

		tooltipDebugLog("init .dialog() dialogWidth="+dialogWidth);
		if (dialogWidth == undefined) {
			dialogWidth = "auto";
		}

		$dialog.dialog({
			closeOnEscape: true,
			classes: { "ui-dialog": "highlight" },
			maxHeight: window.innerHeight - 60,
			width: dialogWidth,
			modal: true,
			autoOpen: false,
			open: function () {
				// Give focus to the dialog box itself instead of the first link of content (avoid focus outline on the link)
				jQuery(this).closest(".ui-dialog").trigger("focus");
			}
		}).css("z-index", 5000);
	});

	// Trigger elements (self + descendants)
	const $triggers = $root
		.filter(".classfortooltiponclick")
		.add($root.find(".classfortooltiponclick"));

	$triggers.each(function () {
		const $trigger = jQuery(this);

		$trigger.off("click.tooltipDialog");

		$trigger.on("click.tooltipDialog", function () {
			const dolid = jQuery(this).attr("dolid");
			if (!dolid) return false;

			tooltipDebugLog("We click on tooltip for element with dolid="+dolid);

			const $dialog = jQuery("#idfortooltiponclick_" + dolid);
			if ($dialog.length && $dialog.data("ui-dialog")) {
				$dialog.dialog("open");
			}

			return false;
		});
	});
}
