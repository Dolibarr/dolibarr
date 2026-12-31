<?php
/* Copyright (C) 2017-2026 Laurent Destailleur      <eldy@users.sourceforge.net>
 * Copyright (C) 2017      ATM Consulting           <contact@atm-consulting.fr>
 * Copyright (C) 2024      Frédéric France		    <frederic.france@free.fr>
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
 *      \file       htdocs/blockedlogcert/ajax/block-add.php
 *      \ingroup    blockedlogcert
 *      \brief      block-add
 */


// This script is called with a POST method.
// Directory to scan (full path) is inside POST['dir'].

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1); // Disables token renewal
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}

require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/blockedlogcert/class/blockedlogcert.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';

$id = GETPOSTINT('id');
$element = GETPOST('element', 'alpha');
$action = GETPOST('action', 'aZ09');	// Can be DOC_PREVIEW or DOC_DOWNLOAD

if (! in_array($action, array('DOC_PREVIEW', 'DOC_DOWNLOAD'))) {
	accessforbidden('Bad value for action. Must be DOC_PREVIEW or DOC_DOWNLOAD');
}

if ($element === 'facture') {
	restrictedArea($user, 'facture', $id, '', '', 'fk_soc', 'rowid', 0);
} else {
	accessforbidden('Bad value for element');
}


/*
 * Actions
 */

$facture = new Facture($db);
if ($facture->fetch($id) > 0) {
	//print 'Object '.$element.' logged with action code = '.$action." pos_print_counter is currently ".$facture->pos_print_counter;

	// Increase of counter is managed by the file that generate the ticket, so "receipt.php"

	// Call trigger to log the $action 'DOC_PREVIEW' or 'DOC_DOWNLOAD'
	$facture->call_trigger($action, $user);
}


/*
 * View
 */

top_httphead();


if ($facture->errors) {
	http_response_code(500);
	print implode("\n", $facture->errors);
} else {
	print 'Object '.$element.' logged with action code = '.$action." pos_print_counter is now ".$facture->pos_print_counter;
}
