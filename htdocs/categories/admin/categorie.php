<?php
/* Copyright (C) 2008-2011	Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2013 		Florian Henry  		<florian.henry@open-concept.pro>
 * Copyright (C) 2015 		Juanjo Menent		<jmenent@2byte.es>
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
 */

/**
 *	    \file       htdocs/categories/admin/categorie.php
 *      \ingroup    categories
 *      \brief      Categorie admin pages
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/categories.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

if (!$user->admin) {
	accessforbidden();
}

// Load translation files required by the page
$langs->loadLangs(array("categories", "admin"));
$renderMode = (int)GETPOST('value_CATEGORY_RENDERMODE', 'int');

$action = GETPOST('action', 'aZ09');

/*
 *	Actions
 */
$error = 0;

if ($action == 'modify') {
	if (in_array($renderMode, array(0, 1, 2), true)) {
		$res = dolibarr_set_const($db, "CATEGORY_RENDERMODE", $renderMode, 'chaine', 0, '', $conf->entity);
		if (!($res > 0)) {
			$error++;
		}
	} else {
		$error++;
	}

	if (!$error) {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	} else {
		setEventMessages($langs->trans("SetupNotError"), null, 'errors');
	}
}

$reg = array();
if (preg_match('/set_([a-z0-9_\-]+)/i', $action, $reg)) {
	$code = $reg[1];
	if (dolibarr_set_const($db, $code, 1, 'chaine', 0, '', $conf->entity) > 0) {
		header("Location: ".$_SERVER["PHP_SELF"]);
		exit;
	} else {
		setEventMessages($db->lasterror(), null, 'errors');
	}
}

if (preg_match('/del_([a-z0-9_\-]+)/i', $action, $reg)) {
	$code = $reg[1];
	if (dolibarr_del_const($db, $code, $conf->entity) > 0) {
		header("Location: ".$_SERVER["PHP_SELF"]);
		exit;
	} else {
		setEventMessages($db->lasterror(), null, 'errors');
	}
}



/*
 * View
 */

$help_url = 'EN:Module Categories|FR:Module Catégories|ES:Módulo Categorías|DE:Modul_Kategorien';
$linkback = '<a href="'.dolBuildUrl(DOL_URL_ROOT.'/admin/modules.php', ['restore_lastsearch_values' => 1]).'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

llxHeader('', $langs->trans("Categories"), $help_url);

print load_fiche_titre($langs->trans("CategoriesSetup"), $linkback, 'title_setup');


$head = categoriesadmin_prepare_head();

print dol_get_fiche_head($head, 'setup', $langs->trans("Categories"), -1, 'category');

print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="modify">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Description").'</td>';
print '<td align="center" width="20">&nbsp;</td>';
print '<td align="center" width="100">'.$langs->trans("Value").'</td>'."\n";
print '</tr>';

$form = new Form($db);

// Mail required for members

print '<tr class="oddeven">';
print '<td>'.$langs->trans("CategorieRecursiv").'</td>';
print '<td align="center" width="20">'.$form->textwithpicto('', $langs->trans("CategorieRecursivHelp"), 1, 'help').'</td>';

print '<td align="center" width="100">';
if ($conf->use_javascript_ajax) {
	print ajax_constantonoff('CATEGORIE_RECURSIV_ADD');
} else {
	if (!getDolGlobalString('CATEGORIE_RECURSIV_ADD')) {
		print '<a href="'.$_SERVER['PHP_SELF'].'?action=set_CATEGORIE_RECURSIV_ADD&token='.newToken().'">'.img_picto($langs->trans("Disabled"), 'off').'</a>';
	} else {
		print '<a href="'.$_SERVER['PHP_SELF'].'?action=del_CATEGORIE_RECURSIV_ADD&token='.newToken().'">'.img_picto($langs->trans("Enabled"), 'on').'</a>';
	}
}
print '</td></tr>';

print '<tr class="oddeven">';
print '<td>' . $langs->trans("CategorieRenderMode") . '</td>';
print '<td align="center" width="20">' . $form->textwithpicto('', $langs->trans("CategorieRenderModeHelp"), 1, 'help') . '</td>';
$renderModes = array(
	0  => $langs->trans("CategorieRenderDefault"),
	1   => $langs->trans("CategorieRenderShortLabel"),
	2   => $langs->trans("CategorieRenderFullPath")
);
print '<td align="center">';
print $form->selectarray('value_CATEGORY_RENDERMODE', $renderModes, getDolGlobalInt('CATEGORY_RENDERMODE'), 0, 0, 0, '', 0, 0, 0, '', 'minwidth300', 1);
print '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>' . $langs->trans("CategorieRenderFullPathNoTruncate") . '</td>';
print '<td align="center" width="20">' . $form->textwithpicto('', $langs->trans("CategorieRenderFullPathNoTruncateHelp"), 1, 'help') . '</td>';
print '<td align="center" width="100">';
if ($conf->use_javascript_ajax) {
	print ajax_constantonoff('CATEGORY_RENDERMODE_NO_TRUNCATE_FULLPATH_STRING');
} else {
	if (!getDolGlobalString('CATEGORY_RENDERMODE_NO_TRUNCATE_FULLPATH_STRING')) {
		print '<a href="' . $_SERVER['PHP_SELF'] . '?action=set_CATEGORY_RENDERMODE_NO_TRUNCATE_FULLPATH_STRING&token=' . newToken() . '">' . img_picto($langs->trans("Disabled"), 'off') . '</a>';
	} else {
		print '<a href="' . $_SERVER['PHP_SELF'] . '?action=del_CATEGORY_RENDERMODE_NO_TRUNCATE_FULLPATH_STRING&token=' . newToken() . '">' . img_picto($langs->trans("Enabled"), 'on') . '</a>';
	}
}
print '</td></tr>';
print '</table>';

print '<div class="center">';
print '<input type="submit" class="button reposition" value="' . $langs->trans("Modify") . '">';
print '</div>';
print '</form>';

// End of page
llxFooter();
$db->close();
