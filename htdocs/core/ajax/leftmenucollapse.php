<?php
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
 *       \file       htdocs/core/ajax/leftmenucollapse.php
 *       \brief      File to save if the left menu of the logged user is reduced to its icons (MAIN_MENU_LEFT_COLLAPSE_TO_ICONS)
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1'); // Disables token renewal
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOREQUIRETRAN')) {
	define('NOREQUIRETRAN', '1');
}
if (!defined('CSRFCHECK_WITH_TOKEN')) {
	define('CSRFCHECK_WITH_TOKEN', '1'); // Token is required even in GET mode
}

// Load Dolibarr environment
require '../../main.inc.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var User $user
 */

$action = GETPOST('action', 'aZ09');
$collapsed = GETPOSTINT('collapsed');

// Security check: only the parameter of the logged user is saved
if (empty($user->id) || !getDolGlobalInt('MAIN_MENU_LEFT_COLLAPSE_TO_ICONS')) {
	httponly_accessforbidden('Option MAIN_MENU_LEFT_COLLAPSE_TO_ICONS is off', 403);
}


/*
 * Actions
 */

$result = 0;
if ($action == 'setleftmenucollapsed') { // Test on permission not required here, the parameter belongs to the logged user
	include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

	dol_syslog("Ajax leftmenucollapse collapsed=".$collapsed." userid=".$user->id, LOG_DEBUG);
	$result = dol_set_user_param($db, $conf, $user, array('MAIN_MENU_LEFT_COLLAPSED' => ($collapsed ? '1' : '0')));
} else {
	httponly_accessforbidden('Param action is required', 403);
}


/*
 * View
 */

if ($result < 0) {
	http_response_code(500);
}

top_httphead();

// No output
