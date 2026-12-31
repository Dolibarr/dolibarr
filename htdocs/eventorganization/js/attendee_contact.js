/* Copyright (C) 2026 Dolibarr contributors
 * Licensed under the GNU GPL version 3 or later. See <https://www.gnu.org/licenses/>.
 */

/* global jQuery, select2arrayoflanguage */
jQuery(function ($) {
	'use strict';
	var container = $('#attendee-contact');
	if (!container.length || !Number(container.attr('data-ajax'))) {
		return;
	}
	var selector = $('#fk_contact');
	var form = selector.closest('form');
	var provenance = $('#attendee_contact_prefill');
	var automatic = {};
	try {
		automatic = JSON.parse(provenance.val()) || {};
	} catch (e) {
		automatic = {};
	}
	var acceptedId = selector.val() || '0';
	var request = null;
	var generation = 0;
	var applying = false;
	var pending = false;
	var names = ['firstname', 'lastname', 'email', 'fk_soc'];
	var error = $('#attendee-contact-error');
	var companySearch = $('#search_fk_soc');

	function projectId() {
		return Number(form.find('[name="fk_project"]').last().val()) || Number(container.attr('data-project')) || 0;
	}

	function remember() {
		provenance.val(JSON.stringify(automatic));
	}

	function applyContact(contact) {
		var company = contact.company || {};
		var values = {firstname: contact.firstname || '', lastname: contact.lastname || '', email: contact.email || '', fk_soc: company.id ? String(company.id) : ''};
		var conflict = names.some(function (name) {
			var current = String($('#' + name).val() || '');
			return name !== 'fk_soc' && current && current !== automatic[name] && current !== values[name];
		});
		var replace = Number(contact.id) > 0 && conflict && window.confirm(container.attr('data-confirm'));
		applying = true;
		names.forEach(function (name) {
			var field = $('#' + name);
			var current = String(field.val() || '');
			var empty = !current || (name === 'fk_soc' && Number(current) <= 0);
			if (name === 'fk_soc' && companySearch.length && companySearch.val()) {
				empty = false;
			}
			if (empty || current === automatic[name] || (replace && name !== 'fk_soc')) {
				if (name === 'fk_soc' && field.is('select') && values[name] && !field.find('option[value="' + values[name] + '"]').length) {
					field.append(new Option(company.name, values[name]));
				}
				field.val(name === 'fk_soc' && !values[name] ? '-1' : values[name]).trigger('change');
				if (name === 'fk_soc') {
					companySearch.val(values[name] ? company.name : '');
				}
				automatic[name] = String(field.val() || '');
			} else {
				delete automatic[name];
			}
		});
		applying = false;
		remember();
	}

	names.forEach(function (name) {
		$('#' + name).on('input.attendeeContact change.attendeeContact', function () {
			if (!applying) {
				delete automatic[name];
				remember();
			}
		});
	});
	companySearch.on('input.attendeeContact change.attendeeContact autocompleteselect.attendeeContact', function () {
		if (!applying) {
			delete automatic.fk_soc;
			remember();
		}
	});
	container.on('contactdialogclosed', function () {
		// The native contact card can rotate tokens. Keep the unsaved parent form usable on return.
		try {
			var frame = document.getElementById('iframedialogattendeecreatecontact');
			var content = frame && frame.contentDocument;
			var nextToken = content && content.querySelector('meta[name="anti-csrf-newtoken"]');
			var currentToken = content && content.querySelector('meta[name="anti-csrf-currenttoken"]');
			if (nextToken && currentToken) {
				form.find('input[name="token"]').val(nextToken.content);
				container.attr('data-token', currentToken.content);
			}
		} catch (e) {
			// A popup navigated to another origin must not be trusted as a token source.
		}
	});

	if (selector.hasClass('select2-hidden-accessible')) {
		selector.select2('destroy');
	}
	selector.select2({
		language: typeof select2arrayoflanguage === 'undefined' ? 'en' : select2arrayoflanguage,
		width: 'resolve',
		allowClear: true,
		placeholder: {id: '-1', text: ''},
		ajax: {
			url: container.attr('data-url'),
			dataType: 'json',
			delay: 250,
			cache: false,
			data: function (params) {
				return {action: 'attendeecontacts', term: params.term || '', page: params.page || 1, fk_project: projectId(), token: container.attr('data-token')};
			}
		}
	});
	selector.on('change.attendeeContact', function () {
		var selectedId = String(selector.val() || '0');
		var currentGeneration = ++generation;
		if (request) {
			request.abort();
		}
		pending = false;
		error.empty().addClass('hideobject');
		if (Number(selectedId) <= 0) {
			applyContact({});
			acceptedId = selectedId;
			return;
		}
		pending = true;
		request = $.ajax({
			url: container.attr('data-url'),
			dataType: 'json',
			data: {action: 'attendeecontact', contactid: selectedId, fk_project: projectId(), token: container.attr('data-token')}
		}).done(function (contact) {
			if (currentGeneration !== generation) {
				return;
			}
			applyContact(contact);
			acceptedId = selectedId;
		}).fail(function (xhr, status) {
			if (currentGeneration !== generation || status === 'abort') {
				return;
			}
			selector.val(acceptedId).trigger('change.select2');
			error.text(container.attr('data-error')).removeClass('hideobject');
		}).always(function () {
			if (currentGeneration === generation) {
				pending = false;
			}
		});
	});
	form.on('submit.attendeeContact', function (event) {
		if (pending) {
			event.preventDefault();
		}
	});
});
