<?php
/* Copyright (C) 2014 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 * or see https://www.gnu.org/
 */

/**
 *	\file			htdocs/core/actions_changeselectedfields.inc.php
 *  \brief			Code for actions when we change list of fields on a list page
 */


// $action must be defined
// $db must be defined
// $conf must be defined
// $object must be defined (object is loaded in this file with fetch)
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var CommonObject $object
 * @var User $user
 *
 * @var string $action
 * @var ?string $contextpage
 */
// Save selection
if (GETPOST('formfilteraction', 'alphanohtml') == 'listafterchangingselectedfields') {
	$tabparam = array();

	$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;

	if (GETPOST("selectedfields")) {
		// Fields shown only because a filter is set on them were not selected by the user, so we do not save them
		$tmpselectedfields = array_diff(explode(',', GETPOST("selectedfields")), array_filter(explode(',', GETPOST("selectedfields_forced"))));
		$tabparam["MAIN_SELECTEDFIELDS_".$varpage] = implode(',', $tmpselectedfields);
	} else {
		$tabparam["MAIN_SELECTEDFIELDS_".$varpage] = '';
	}

	include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

	$result = dol_set_user_param($db, $conf, $user, $tabparam);

	//$action='list';
	//var_dump($tabparam);exit;
}
