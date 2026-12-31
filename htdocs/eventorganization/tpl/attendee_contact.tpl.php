<?php
/* Copyright (C) 2026 Dolibarr contributors
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed WITHOUT ANY WARRANTY; without even the implied
 * warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See <https://www.gnu.org/licenses/>.
 */

/**
 * Optional attendee contact selector. Registration data remains editable.
 *
 * @var Conf $conf
 * @var Form $form
 * @var Translate $langs
 * @var User $user
 * @var ConferenceOrBoothAttendee $object
 * @var bool $canSelectAttendeeContact
 * @var int $attendeeContactId
 * @var ?stdClass $selectedAttendeeContact
 * @var array<string,string> $attendeeContactPrefill
 */
'@phan-var-force ConferenceOrBoothAttendee $object';
'@phan-var-force bool $canSelectAttendeeContact';
'@phan-var-force int $attendeeContactId';
'@phan-var-force ?stdClass $selectedAttendeeContact';
'@phan-var-force array<string,string> $attendeeContactPrefill';

if (empty($conf) || !is_object($conf)) {
	exit;
}
if (!$canSelectAttendeeContact) {
	return;
}
if ($object->fk_contact > 0 && !$selectedAttendeeContact && !GETPOSTISSET('fk_contact')) {
	// Omit the field, so unrelated edits preserve an unavailable historical relationship.
	print '<tr><td>'.$langs->trans('Contact').'</td><td>'.$langs->trans('EventAttendeeContactRetained').'</td></tr>';
	return;
}

$contactOptions = array();
if (empty($conf->use_javascript_ajax)) {
	$contactResults = $object->getEligibleContacts($user, GETPOST('attendee_contact_search', 'alphanohtml'));
	if (is_array($contactResults)) {
		foreach ($contactResults as $contactResult) {
			$contactOptions[$contactResult->id] = trim($contactResult->firstname.' '.$contactResult->lastname).' — '.$contactResult->email.($contactResult->company ? ' — '.$contactResult->company : '');
		}
	}
}
if ($selectedAttendeeContact) {
	$contactOptions[$attendeeContactId] = trim($selectedAttendeeContact->firstname.' '.$selectedAttendeeContact->lastname).' — '.$selectedAttendeeContact->email.($selectedAttendeeContact->company ? ' — '.$selectedAttendeeContact->company : '');
} elseif ($attendeeContactId > 0) {
	$contactOptions[$attendeeContactId] = $langs->transnoentities('EventAttendeeContactUnavailable');
}

print '<tr><td class="titlefieldcreate"><label for="fk_contact">'.$langs->trans('Contact').'</label></td><td>';
print '<div id="attendee-contact" data-url="'.dol_escape_htmltag(DOL_URL_ROOT.'/eventorganization/conferenceorboothattendee_card.php').'" data-token="'.dol_escape_htmltag(currentToken()).'"';
print ' data-project="'.((int) $object->fk_project).'" data-confirm="'.dol_escape_htmltag($langs->transnoentities('EventAttendeeContactReplace')).'" data-error="'.dol_escape_htmltag($langs->transnoentities('EventAttendeeContactUnavailable')).'"';
print ' data-ajax="'.((int) !empty($conf->use_javascript_ajax)).'">';
print $form->selectarray('fk_contact', $contactOptions, $attendeeContactId, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth500 widthcentpercentminusx', 0);
if ($user->hasRight('societe', 'contact', 'creer')) {
	print dolButtonToOpenUrlInDialogPopup('attendeecreatecontact', $langs->trans('NewContact'), img_picto($langs->trans('NewContact'), 'fa-plus-circle'), '/contact/card.php?action=create', '', 'paddingleft', '', "jQuery('#attendee-contact').trigger('contactdialogclosed')");
}
print '<input type="hidden" name="attendee_contact_prefill" id="attendee_contact_prefill" value="'.dol_escape_htmltag(json_encode($attendeeContactPrefill)).'">';
print '<div class="opacitymedium small">'.$langs->trans('EventAttendeeContactHelp').'</div>';
print '<div class="error hideobject" id="attendee-contact-error" role="alert"></div>';
if (empty($conf->use_javascript_ajax)) {
	print '<label for="attendee_contact_search">'.$langs->trans('Search').'</label> ';
	print '<input type="text" class="maxwidth200" name="attendee_contact_search" id="attendee_contact_search" value="'.dol_escape_htmltag(GETPOST('attendee_contact_search', 'alphanohtml')).'">';
	print '<button type="submit" class="button small" name="attendee_contact_action" value="search" formnovalidate>'.$langs->trans('Search').'</button>';
	print '<button type="submit" class="button small" name="attendee_contact_action" value="apply" formnovalidate>'.$langs->trans('EventAttendeeContactFill').'</button>';
	print '<label><input type="checkbox" name="attendee_contact_replace" value="1"> '.$langs->trans('EventAttendeeContactReplaceManual').'</label>';
	print '<div class="opacitymedium small">'.$langs->trans('EventAttendeeContactSearchHelp').'</div>';
}
print '</div></td></tr>';
