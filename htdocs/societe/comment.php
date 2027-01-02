<?php
/* Copyright (C) 2026		Laurent Destailleur		<eldy@users.sourceforge.net>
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
 *	File       htdocs/societe/comment.php
 *	ingroup    societe
 *	brief      Tab for comments on third party
 */

// Load Dolibarr environment
require '../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Load translation files required by the page
$langs->loadLangs(array("companies", "other"));

// Get parameters
$action = GETPOST('action', 'aZ09');
$id = (GETPOSTINT('socid') ? GETPOSTINT('socid') : GETPOSTINT('id'));
$ref = GETPOST('ref', 'alpha');
$idcomment = GETPOSTINT('idcomment');
$withproject = 0;

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$hookmanager->initHooks(array('thirdpartycard', 'globalcard'));

// Initialize object
$object = new Societe($db);
if ($id > 0 || !empty($ref)) {
	$object->fetch($id, $ref);
}
if (empty($object->id) || $object->id <= 0) {
	accessforbidden();
}
$id = $object->id;

// Security check
if ($user->socid > 0) {
	// External user: comments are read only
	unset($action);
}
$result = restrictedArea($user, 'societe', $object->id, '&societe');

// Load comments linked to the third party
if (getDolGlobalString('SOCIETE_ALLOW_COMMENT_ON_THIRDPARTY') && method_exists($object, 'fetchComments') && empty($object->comments)) {
	$object->fetchComments();
}

// Include comment actions (after security check to prevent IDOR)
include DOL_DOCUMENT_ROOT.'/core/actions_comments.inc.php';

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ThirdParty").' - '.$langs->trans("Comments");
$help_url = 'EN:Module_Third_Parties|FR:Module_Tiers|ES:Empresas';
llxHeader('', $title, $help_url, '', 0, 0, '', '', '', 'mod-societe page-card_comment');

// Show tabs
$head = societe_prepare_head($object);
print dol_get_fiche_head($head, 'comment', $langs->trans("ThirdParty"), -1, 'company', 0, '', '', 0, '', 1);

$linkback = '<a href="'.DOL_URL_ROOT.'/societe/list.php?restore_last_search_values=1">'.$langs->trans("BackToList").'</a>';

dol_banner_tab($object, 'socid', $linkback, ($user->socid ? 0 : 1), 'rowid', 'nom');

print '<div class="fichecenter">';
print '<div class="underbanner clearboth"></div>';
print '<table class="border tableforfield centpercent">';

// Number of comments
print '<tr><td class="titlefield">'.$langs->trans("NbComments").'</td><td>';
print $object->getNbComments();
print '</td></tr>';

print '</table>';
print '</div>';
print '<div class="clearboth"></div>';

print dol_get_fiche_end();

print '<br>';

// Include comment tpl view
include DOL_DOCUMENT_ROOT.'/core/tpl/bloc_comment.tpl.php';

// End of page
llxFooter();
$db->close();
