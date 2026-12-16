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
 *	File       htdocs/product/comment.php
 *	ingroup    product
 *	brief      Tab for comments on products/services
 */

// Load Dolibarr environment
require '../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/product.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Load translation files required by the page
$langs->loadLangs(array('products', 'other'));

// Get parameters
$action = GETPOST('action', 'aZ09');
$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$idcomment = GETPOSTINT('idcomment');
$withproject = 0;

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$hookmanager->initHooks(array('productcard', 'globalcard'));

// Initialize object
$object = new Product($db);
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
if ($object->type == Product::TYPE_PRODUCT) {
	restrictedArea($user, 'produit', $object->id, 'product&product', '', '');
}
if ($object->type == Product::TYPE_SERVICE) {
	restrictedArea($user, 'service', $object->id, 'product&product', '', '');
}

// Load comments linked to the product or service
if (getDolGlobalString('PRODUCT_ALLOW_COMMENT_ON_PRODUCT') && method_exists($object, 'fetchComments') && empty($object->comments)) {
	$object->fetchComments();
}

// Include comment actions (after security check to prevent IDOR)
include DOL_DOCUMENT_ROOT.'/core/actions_comments.inc.php';

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("CardProduct".$object->type).' - '.$langs->trans("Comments");
$help_url = 'EN:Module_Products|FR:Module_Produits|ES:Modulo_Producto';
llxHeader('', $title, $help_url, '', 0, 0, '', '', '', 'mod-product page-card_comment');

// Show tabs
$head = product_prepare_head($object);
$titre = $langs->trans("CardProduct".$object->type);
$picto = ($object->type == Product::TYPE_SERVICE ? 'service' : 'product');

print dol_get_fiche_head($head, 'comment', $titre, -1, $picto, 0, '', '', 0, '', 1);

$linkback = '<a href="'.DOL_URL_ROOT.'/product/list.php?restore_last_search_values=1&type='.$object->type.'">'.$langs->trans("BackToList").'</a>';
$object->next_prev_filter = "(te.fk_product_type:=:".((int) $object->type).")";

$shownav = 1;
if ($user->socid && !in_array('product', explode(',', getDolGlobalString('MAIN_MODULES_FOR_EXTERNAL')))) {
	$shownav = 0;
}

dol_banner_tab($object, 'ref', $linkback, $shownav, 'ref');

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
