/* Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Option MAIN_MENU_LEFT_COLLAPSE_TO_ICONS (themes eldy and md, body.leftmenucollapsetoicons).
 * On a large screen, the button .menuhider of the top menu toggles body.sidebar-collapse, which reduces the left menu
 * to the icons of its blocks; the state is saved for the user. A block of the reduced menu opens in a floating panel
 * on mouse over, touch or keyboard focus.
 */
(function () {
	'use strict';

	var script = document.currentScript;
	var urlroot = script ? (script.getAttribute('data-urlroot') || '') : '';
	var BLOCKS = '.blockvmenu, .blockvmenusearch, .blockvmenubookmarks';
	var sideNav = null;
	var panel = null;
	var opened = null;
	var timerOpen = null;
	var timerClose = null;
	var lastPointer = 'mouse';

	/**
	 * Is the left menu shown reduced to its icons (large screen, menu beside the content)
	 *
	 * @return {boolean}
	 */
	function isReduced() {
		var body = document.body;
		if (!sideNav || !body.classList.contains('leftmenucollapsetoicons') || !body.classList.contains('sidebar-collapse')) {
			return false;
		}
		return sideNav.offsetWidth > 0 && getComputedStyle(sideNav).position !== 'absolute';
	}

	/**
	 * Is the left menu beside the content (not hidden behind the button of the top menu on a small screen)
	 *
	 * @return {boolean}
	 */
	function isLargeScreen() {
		return !!sideNav && getComputedStyle(sideNav).position !== 'absolute';
	}

	/**
	 * Save the state of the left menu for the logged user
	 */
	function saveState() {
		var token = document.querySelector('meta[name="anti-csrf-newtoken"]');
		var data = new FormData();
		data.append('action', 'setleftmenucollapsed');
		data.append('collapsed', document.body.classList.contains('sidebar-collapse') ? '1' : '0');
		data.append('token', token ? token.getAttribute('content') : '');
		fetch(urlroot + '/core/ajax/leftmenucollapse.php', { method: 'POST', body: data, credentials: 'same-origin' });
	}

	/**
	 * Move a block into the floating panel, a copy without identifiers keeps its place and its icon in the menu
	 *
	 * @param {Element} block Block of the left menu
	 * @param {boolean} focus Move the focus into the panel
	 */
	function openPanel(block, focus) {
		clearTimeout(timerClose);
		if (opened && opened.block === block) {
			return;
		}
		closePanel();
		var copy = block.cloneNode(true);
		copy.classList.add('leftmenucopy');
		copy.removeAttribute('id');
		copy.querySelectorAll('[id]').forEach(function (e) {
			e.removeAttribute('id');
		});
		copy.querySelectorAll('script').forEach(function (e) {
			e.remove();
		});
		copy.setAttribute('aria-hidden', 'true');
		var rect = block.getBoundingClientRect();
		block.parentNode.replaceChild(copy, block);
		panel.appendChild(block);
		opened = { block: block, copy: copy };

		var top = document.getElementById('id-top');
		var topMin = top ? top.getBoundingClientRect().bottom : 0;
		panel.style.left = Math.round(sideNav.getBoundingClientRect().right) + 'px';
		panel.style.top = '0px';
		panel.style.maxHeight = '';
		panel.classList.add('leftmenupanelopen');
		var y = Math.max(topMin, Math.min(rect.top, window.innerHeight - panel.offsetHeight - 8));
		panel.style.top = Math.round(y) + 'px';
		panel.style.maxHeight = (window.innerHeight - y - 8) + 'px';
		if (focus) {
			var first = block.querySelector('a, input, select, button');
			if (first) {
				first.focus();
			}
		}
	}

	/**
	 * Put back in the menu the block of the floating panel
	 */
	function closePanel() {
		clearTimeout(timerOpen);
		clearTimeout(timerClose);
		if (!opened) {
			return;
		}
		var o = opened;
		opened = null;
		if (window.jQuery) {
			jQuery(o.block).find('select.select2-hidden-accessible').each(function () {
				if (jQuery(this).data('select2')) {
					jQuery(this).select2('close');
				}
			});
		}
		if (o.copy.parentNode) {
			o.copy.parentNode.replaceChild(o.block, o.copy);
		}
		panel.classList.remove('leftmenupanelopen');
	}

	/**
	 * Block of the menu at an element
	 *
	 * @param {Element} el Element
	 * @return {Element|null}
	 */
	function blockOf(el) {
		var item = el && el.closest ? el.closest(BLOCKS) : null;
		if (!item || !sideNav.contains(item)) {
			return null;
		}
		return item.classList.contains('leftmenucopy') ? (opened ? opened.block : null) : item;
	}

	/**
	 * Is the list of a select2 open
	 *
	 * @return {boolean}
	 */
	function popupOpen() {
		return !!document.querySelector('.select2-container--open');
	}

	/**
	 * Start
	 */
	function init() {
		sideNav = document.querySelector('.side-nav');
		if (!sideNav || !document.body.classList.contains('leftmenucollapsetoicons')) {
			return;
		}
		// A user who widened his menu on a large screen: on a small screen, the menu stays hidden by default
		if (!isLargeScreen()) {
			document.body.classList.add('sidebar-collapse');
		}
		panel = document.createElement('div');
		panel.className = 'leftmenupanel vmenu';
		document.body.appendChild(panel);

		// The button of the top menu toggles body.sidebar-collapse (core/lib/html.lib.php): save the state on a large screen
		document.querySelectorAll('li.menuhider').forEach(function (li) {
			li.addEventListener('click', function () {
				closePanel();
				setTimeout(function () {
					if (isLargeScreen()) {
						saveState();
					}
					window.dispatchEvent(new Event('resize'));
				}, 0);
			});
		});

		document.addEventListener('pointerdown', function (e) {
			lastPointer = e.pointerType || 'mouse';
			if (opened && !panel.contains(e.target) && !sideNav.contains(e.target) && !(e.target.closest && e.target.closest('.select2-container'))) {
				closePanel();
			}
		}, true);
		sideNav.addEventListener('mouseover', function (e) {
			if (!isReduced() || lastPointer !== 'mouse') {
				return;
			}
			var block = blockOf(e.target);
			clearTimeout(timerClose);
			clearTimeout(timerOpen);
			if (block && (!opened || opened.block !== block)) {
				timerOpen = setTimeout(function () {
					openPanel(block, false);
				}, opened ? 0 : 90);
			}
		});
		var leave = function () {
			clearTimeout(timerOpen);
			if (opened && !popupOpen()) {
				timerClose = setTimeout(function () {
					if (!popupOpen()) {
						closePanel();
					}
				}, 280);
			}
		};
		sideNav.addEventListener('mouseleave', leave);
		panel.addEventListener('mouseleave', leave);
		panel.addEventListener('mouseenter', function () {
			clearTimeout(timerClose);
		});
		// Touch: the first tap on the icon of a block opens it, the next one follows the link
		sideNav.addEventListener('click', function (e) {
			var block = isReduced() ? blockOf(e.target) : null;
			if (block && lastPointer !== 'mouse' && !(opened && opened.block === block)) {
				e.preventDefault();
				openPanel(block, false);
			}
		});
		sideNav.addEventListener('focusin', function (e) {
			var block = isReduced() ? blockOf(e.target) : null;
			if (block && lastPointer !== 'mouse' && e.target.closest('.menu_titre')) {
				openPanel(block, true);
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && opened && !popupOpen()) {
				closePanel();
			}
		});
		window.addEventListener('resize', function () {
			if (opened && !isReduced()) {
				closePanel();
			}
		});
		sideNav.addEventListener('scroll', closePanel, { passive: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
