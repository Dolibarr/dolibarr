<?php
/* Copyright (C) 2001-2006  Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2019  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012  Regis Houssin           <regis.houssin@inodbox.com>
 * Copyright (C) 2012-2016  Marcos García           <marcosgdf@gmail.com>
 * Copyright (C) 2013-2023	Juanjo Menent           <jmenent@2byte.es>
 * Copyright (C) 2013-2015  Raphaël Doursenaud      <rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2013       Jean Heimburger         <jean@tiaris.info>
 * Copyright (C) 2013       Cédric Salvador         <csalvador@gpcsolutions.fr>
 * Copyright (C) 2013       Florian Henry           <florian.henry@open-concept.pro>
 * Copyright (C) 2013       Adolfo segura           <adolfo.segura@gmail.com>
 * Copyright (C) 2015       Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016       Ferran Marcet           <fmarcet@2byte.es>
 * Copyright (C) 2020-2021	Open-DSI                <support@open-dsi.fr>
 * Copyright (C) 2022		Charlene Benke          <charlene@patas-monkey.com>
 * Copyright (C) 2020-2023	Alexandre Spangaro      <aspangaro@easya.solutions>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024		Benjamin Falière		<benjamin.faliere@altairis.fr>
 * Copyright (C) 2024-2026  Frédéric France             <frederic.france@free.fr>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 *  \file       htdocs/product/list.php
 *  \ingroup    product
 *  \brief      Page to list products and services
 */


// Load Dolibarr environment
require '../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var ExtraFields $extrafields
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/product.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
if (isModEnabled('workstation')) {
	require_once DOL_DOCUMENT_ROOT.'/workstation/class/workstation.class.php';
}
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcategory.class.php';
}

// Load translation files required by the page
$langs->loadLangs(array('products', 'stocks', 'suppliers', 'companies', 'margins', 'other'));
if (isModEnabled('productbatch')) {
	$langs->load("productbatch");
}


// Get parameters
$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$show_files = GETPOSTINT('show_files');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$optioncss = GETPOST('optioncss', 'alpha');
$mode = GETPOST('mode', 'alpha');

$fourn_id = GETPOSTINT("fourn_id");

// Search Criteria
$search_all = trim(GETPOST('search_all', 'alphanohtml'));
$search_id = GETPOST("search_id", 'alpha');
$search_ref = GETPOST("search_ref", 'alpha');
$search_ref_ext = trim(GETPOST("search_ref_ext", 'alpha'));
$search_ref_supplier = GETPOST("search_ref_supplier", 'alpha');	// ref of supplier price
$search_barcode = GETPOST("search_barcode", 'alpha');
$search_label = GETPOST("search_label", 'alpha');
$search_default_workstation = GETPOST("search_default_workstation", 'alpha');
$search_note_public = GETPOST('search_note_public', 'alphanohtml');
$search_note_private = GETPOST('search_note_private', 'alphanohtml');
$search_type = GETPOST("search_type", "int");
$search_vatrate = GETPOST("search_vatrate", 'alpha');
$search_minbuyprice = GETPOST('search_minbuyprice', 'alpha');
$search_numbuyprice = GETPOST('search_numbuyprice', 'alpha');
$search_pmp = GETPOST('search_pmp', 'alpha');
$search_cost_price = GETPOST('search_cost_price', 'alpha');
$searchCategoryProductOperator = 0;
if (GETPOSTISSET('formfilteraction') || GETPOSTISSET('search_category_product_operator')) {
	$searchCategoryProductOperator = GETPOSTINT('search_category_product_operator');
} elseif (getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT')) {
	$searchCategoryProductOperator = getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT');
}
$searchCategoryProductList = GETPOST('search_category_product_list', 'array:int');
$canFilterByCategory = isModEnabled('category') && $user->hasRight('categorie', 'read');
$searchSubcategories = $canFilterByCategory && GETPOSTINT('search_category_product_subcategories', 0, GETPOSTISSET('formfilteraction') ? 1 : 0) == 1;
$catid = GETPOSTINT('catid');
if (!empty($catid) && empty($searchCategoryProductList)) {
	$searchCategoryProductList = array($catid);
}
$search_tosell = GETPOST("search_tosell");
$search_tobuy = GETPOST("search_tobuy");
$search_customscode = GETPOST("search_customscode");
$search_country = GETPOST("search_country", 'aZ09');
$search_state = GETPOST("state_id", 'intcomma');
$search_tobatch = GETPOST("search_tobatch");
$search_stockable_product = GETPOST('search_stockable_product', 'int');
$search_accountancy_code_sell = GETPOST("search_accountancy_code_sell", 'alpha');
$search_accountancy_code_sell_intra = GETPOST("search_accountancy_code_sell_intra", 'alpha');
$search_accountancy_code_sell_export = GETPOST("search_accountancy_code_sell_export", 'alpha');
$search_accountancy_code_buy = GETPOST("search_accountancy_code_buy", 'alpha');
$search_accountancy_code_buy_intra = GETPOST("search_accountancy_code_buy_intra", 'alpha');
$search_accountancy_code_buy_export = GETPOST("search_accountancy_code_buy_export", 'alpha');
$search_import_key = GETPOST("search_import_key", 'alpha');
$search_finished = GETPOST("search_finished");
$search_units = GETPOST('search_units', 'int');

$search_date_creation_startmonth = GETPOSTINT('search_date_creation_startmonth');
$search_date_creation_startyear = GETPOSTINT('search_date_creation_startyear');
$search_date_creation_startday = GETPOSTINT('search_date_creation_startday');
$search_date_creation_start = dol_mktime(0, 0, 0, $search_date_creation_startmonth, $search_date_creation_startday, $search_date_creation_startyear);	// Use tzserver
$search_date_creation_endmonth = GETPOSTINT('search_date_creation_endmonth');
$search_date_creation_endyear = GETPOSTINT('search_date_creation_endyear');
$search_date_creation_endday = GETPOSTINT('search_date_creation_endday');
$search_date_creation_end = dol_mktime(23, 59, 59, $search_date_creation_endmonth, $search_date_creation_endday, $search_date_creation_endyear);	// Use tzserver

$search_date_modif_startmonth = GETPOSTINT('search_date_modif_startmonth');
$search_date_modif_startyear = GETPOSTINT('search_date_modif_startyear');
$search_date_modif_startday = GETPOSTINT('search_date_modif_startday');
$search_date_modif_start = dol_mktime(0, 0, 0, $search_date_modif_startmonth, $search_date_modif_startday, $search_date_modif_startyear);	// Use tzserver
$search_date_modif_endmonth = GETPOSTINT('search_date_modif_endmonth');
$search_date_modif_endyear = GETPOSTINT('search_date_modif_endyear');
$search_date_modif_endday = GETPOSTINT('search_date_modif_endday');
$search_date_modif_end = dol_mktime(23, 59, 59, $search_date_modif_endmonth, $search_date_modif_endday, $search_date_modif_endyear);	// Use tzserver

$type = GETPOST("type", 'alpha');

// Show/hide child product variants
$show_childproducts = 0;
if (isModEnabled('variants')) {
	// An HTML checkbox does not submit anything when unchecked, so a hidden "search_show_childproducts_flag=1" companion field is emitted next to the
	// checkbox (see below). GETPOSTISSET() then let's us distinguish a resubmission with the checkbox off from a request that does not carry
	// the filter at all, and the value is read as a strict 0/1 flag taking account of possible default values or not.
	if (GETPOSTISSET('search_show_childproducts_flag')) {
		$show_childproducts = GETPOSTINT('search_show_childproducts', 0, 1);
	} else {
		$show_childproducts = GETPOSTINT('search_show_childproducts');
	}
}

$diroutputmassaction = $conf->product->dir_output.'/temp/massgeneration/'.$user->id;

// Load variable for pagination
$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT("page");
if (empty($page) || $page < 0 || GETPOST('button_search', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	// If $page is not defined, or '' or -1 or if we click on clear filters
	$page = 0;
}
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;
if (!$sortfield) {
	$sortfield = "p.ref";
}
if (!$sortorder) {
	$sortorder = "ASC";
}

// Initialize context for list
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'productservicelist';
if ((string) $type == '1') {
	$contextpage = 'servicelist';
	if ($search_type == '') {
		$search_type = '1';
	}
}
if ((string) $type == '0') {
	$contextpage = 'productlist';
	if ($search_type == '') {
		$search_type = '0';
	}
}

// Initialize a technical object to manage hooks. Note that conf->hooks_modules contains array of hooks
$object = new Product($db);
$hookmanager->initHooks(array('productservicelist'));
$form = new Form($db);
$formcompany = new FormCompany($db);
$formproduct = new FormProduct($db);
$formfile = new FormFile($db);


// fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);
$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

if (empty($action)) {
	$action = 'list';
}

// Get object canvas (By default, this is not defined, so standard usage of dolibarr)
$canvas = GETPOST("canvas");
$objcanvas = null;
if (!empty($canvas)) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/canvas.class.php';
	$objcanvas = new Canvas($db, $action);
	$objcanvas->getCanvas('product', 'list', $canvas);
}

// Define virtualdiffersfromphysical
$virtualdiffersfromphysical = 0;
if (getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT')
	|| getDolGlobalString('STOCK_CALCULATE_ON_SUPPLIER_DISPATCH_ORDER')
	|| getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT_CLOSE')
	|| getDolGlobalString('STOCK_CALCULATE_ON_RECEPTION')
	|| getDolGlobalString('STOCK_CALCULATE_ON_RECEPTION_CLOSE')
	|| isModEnabled('mrp')) {
	$virtualdiffersfromphysical = 1; // According to increase/decrease stock options, virtual and physical stock may differs.
}

// List of fields to search into when doing a "search in all"
$fieldstosearchall = array(
	'p.ref' => "Ref",
	'p.label' => "ProductLabel",
	'p.description' => "Description",
	"p.note" => "Note",
	'pfp.ref_fourn' => 'RefSupplier'
);
// multilang
if (getDolGlobalInt('MAIN_MULTILANGS')) {
	$fieldstosearchall['pl.label'] = 'ProductLabelTranslated';
	$fieldstosearchall['pl.description'] = 'ProductDescriptionTranslated';
	$fieldstosearchall['pl.note'] = 'ProductNoteTranslated';
}
if (isModEnabled('barcode')) {
	$fieldstosearchall['p.barcode'] = 'Gencod';
	$fieldstosearchall['pfp.barcode'] = 'GencodBuyPrice';
}
// Personalized search criteria. Example: getDolGlobalString('PRODUCT_QUICKSEARCH_ON_FIELDS') = 'p.ref=ProductRef;p.label=ProductLabel;p.description=Description;p.note=Note;'
if (getDolGlobalString('PRODUCT_QUICKSEARCH_ON_FIELDS')) {
	$fieldstosearchall = dolExplodeIntoArray(getDolGlobalString('PRODUCT_QUICKSEARCH_ON_FIELDS'));
}

if (!getDolGlobalString('PRODUIT_MULTIPRICES')) {
	$titlesellprice = $langs->trans("SellingPrice");
	if (getDolGlobalString('PRODUIT_CUSTOMER_PRICES') || !getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
		$titlesellprice = $form->textwithpicto($langs->trans("SellingPrice"), $langs->trans("DefaultPriceRealPriceMayDependOnCustomer"));
	}
}

$isInEEC = isInEEC($mysoc);

$alias_product_perentity = !getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED') ? "p" : "ppe";

$arraypricelevel = array();
// Definition of array of fields for columns
$arrayfields = array(
	'p.rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => '1', 'visible' => -2, 'noteditable' => 1, 'notnull' => 1, 'index' => 1, 'position' => 1, 'comment' => 'Id', 'css' => 'left'),
	'p.ref' => array('label' => 'ProductRef', 'checked' => '1', 'position' => 5),
	'p.label' => array('label' => "Label", 'checked' => '1', 'position' => 10),
	'p.ref_ext' => array('label' => 'RefExt', 'checked' => '-1', 'position' => 7, 'visible' => -1, 'enabled' => getDolGlobalInt('MAIN_LIST_SHOW_REF_EXT')),
	//'pfp.ref_fourn'=>array('label'=>$langs->trans("RefSupplier"), 'checked'=>1, 'enabled'=>(isModEnabled('barcode'))),
	'thumbnail' => array('label' => 'Photo', 'checked' => '0', 'position' => 9),
	'p.description' => array('label' => 'Description', 'checked' => '0', 'position' => 12),
	'p.fk_product_type' => array('label' => "Type", 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && isModEnabled("service")), 'position' => 11),
	'p.barcode' => array('label' => "Gencod", 'checked' => '1', 'enabled' => (string) (int) (isModEnabled('barcode')), 'position' => 13),
	'p.duration' => array('label' => "Duration", 'checked' => ($contextpage != 'productlist'), 'enabled' => (string) (int) (isModEnabled("service") && (string) $type == '1'), 'position' => 14),
	'pac.fk_product_parent' => array('label' => "ParentProductOfVariant", 'checked' => '-1', 'enabled' => (string) (int) (isModEnabled('variants')), 'position' => 15),
	'p.finished' => array('label' => "Nature", 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && $type != '1'), 'position' => 16),
	'p.weight' => array('label' => 'Weight', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && $type != '1'), 'position' => 17),
	'p.weight_units' => array('label' => 'WeightUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && $type != '1'), 'position' => 18),
	'p.length' => array('label' => 'Length', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 19),
	'p.length_units' => array('label' => 'LengthUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 20),
	'p.width' => array('label' => 'Width', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 21),
	'p.width_units' => array('label' => 'WidthUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 22),
	'p.height' => array('label' => 'Height', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 23),
	'p.height_units' => array('label' => 'HeightUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SIZE') && $type != '1'), 'position' => 24),
	'p.surface' => array('label' => 'Surface', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SURFACE') && $type != '1'), 'position' => 25),
	'p.surface_units' => array('label' => 'SurfaceUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_SURFACE') && $type != '1'), 'position' => 26),
	'p.volume' => array('label' => 'Volume', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_VOLUME') && $type != '1'), 'position' => 27),
	'p.volume_units' => array('label' => 'VolumeUnits', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && !getDolGlobalString('PRODUCT_DISABLE_VOLUME') && $type != '1'), 'position' => 28),
	'cu.label' => array('label' => "DefaultUnitToShow", 'checked' => '0', 'enabled' => (string) (int) (isModEnabled("product") && getDolGlobalString('PRODUCT_USE_UNITS')), 'position' => 29),
	'p.fk_default_workstation' => array('label' => 'DefaultWorkstation', 'checked' => '0', 'enabled' => (string) (int) (isModEnabled('workstation') && $type == 1), 'position' => 30),
	'p.sellprice' => array('label' => "SellingPrice", 'checked' => '1', 'enabled' => (string) (int) (!getDolGlobalString('PRODUIT_MULTIPRICES') && !getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')), 'position' => 40),
	'p.tva_tx' => array('label' => "VATRate", 'checked' => '0', 'enabled' => (string) (int) (!getDolGlobalString('PRODUIT_MULTIPRICES') && !getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')), 'position' => 44),
	'p.minbuyprice' => array('label' => "BuyingPriceMinShort", 'checked' => '1', 'enabled' => (string) (int) ($user->hasRight('fournisseur', 'lire')), 'position' => 42),
	'p.numbuyprice' => array('label' => "BuyingPriceNumShort", 'checked' => '0', 'enabled' => (string) (int) ($user->hasRight('fournisseur', 'lire')), 'position' => 43),
	'p.pmp' => array('label' => "PMPValueShort", 'checked' => '0', 'enabled' => (string) (int) ($user->hasRight('fournisseur', 'lire')), 'position' => 45),
	'p.cost_price' => array('label' => "CostPrice", 'checked' => '0', 'enabled' => (string) (int) ($user->hasRight('fournisseur', 'lire')), 'position' => 46),
	'p.seuil_stock_alerte' => array('label' => "StockLimit", 'checked' => '0', 'enabled' => (string) (int) (isModEnabled('stock') && $user->hasRight('stock', 'lire') && ($contextpage != 'servicelist' || getDolGlobalString('STOCK_SUPPORTS_SERVICES'))), 'position' => 50),
	'p.desiredstock' => array('label' => "DesiredStock", 'checked' => '1', 'enabled' => (string) (int) (isModEnabled('stock') && $user->hasRight('stock', 'lire') && ($contextpage != 'servicelist' || getDolGlobalString('STOCK_SUPPORTS_SERVICES'))), 'position' => 52),
	'p.stock' => array('label' => "PhysicalStock", 'checked' => '1', 'enabled' => (string) (int) (isModEnabled('stock') && $user->hasRight('stock', 'lire') && ($contextpage != 'servicelist' || getDolGlobalString('STOCK_SUPPORTS_SERVICES'))), 'position' => 53),
	'stock_virtual' => array('label' => "VirtualStock", 'checked' => '1', 'enabled' => (string) (int) (isModEnabled('stock') && $user->hasRight('stock', 'lire') && ($contextpage != 'servicelist' || getDolGlobalString('STOCK_SUPPORTS_SERVICES')) && $virtualdiffersfromphysical), 'position' => 54),
	'p.tobatch' => array('label' => "ManageLotSerial", 'checked' => '0', 'enabled' => (string) (int) (isModEnabled('productbatch')), 'position' => 60),
	'p.fk_country' => array('label' => "Country", 'checked' => '0', 'position' => 100),
	'p.fk_state' => array('label' => "State", 'checked' => '0', 'position' => 101),
	$alias_product_perentity . '.accountancy_code_sell' => array('label' => "ProductAccountancySellCode", 'checked' => '0', 'enabled' => (string) (int) !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING'), 'position' => 400),
	$alias_product_perentity . '.accountancy_code_sell_intra' => array('label' => "ProductAccountancySellIntraCode", 'checked' => '0', 'enabled' => (string) (int) ($isInEEC && !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING')), 'position' => 401),
	$alias_product_perentity . '.accountancy_code_sell_export' => array('label' => "ProductAccountancySellExportCode", 'checked' => '0', 'enabled' => (string) (int) !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING'), 'position' => 402),
	$alias_product_perentity . '.accountancy_code_buy' => array('label' => "ProductAccountancyBuyCode", 'checked' => '0', 'enabled' => (string) (int) !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING'), 'position' => 403),
	$alias_product_perentity . '.accountancy_code_buy_intra' => array('label' => "ProductAccountancyBuyIntraCode", 'checked' => '0', 'enabled' => (string) (int) ($isInEEC && !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING')), 'position' => 404),
	$alias_product_perentity . '.accountancy_code_buy_export' => array('label' => "ProductAccountancyBuyExportCode", 'checked' => '0', 'enabled' => (string) (int) !getDolGlobalString('PRODUCT_DISABLE_ACCOUNTING'), 'position' => 405),
	'p.datec' => array('label' => "DateCreation", 'checked' => '0', 'position' => 500),
	'p.tms' => array('label' => "DateModificationShort", 'checked' => '0', 'position' => 505),
	'p.note_public' => array('label' => 'NotePublic', 'checked' => '0', 'position' => 31, 'enabled' => (string) (int) (!getDolGlobalString('MAIN_LIST_HIDE_PUBLIC_NOTES'))),
	'p.note_private' => array('label' => 'NotePrivate', 'checked' => '0', 'position' => 32, 'enabled' => (string) (int) (!getDolGlobalString('MAIN_LIST_HIDE_PRIVATE_NOTES'))),
	'p.tosell' => array('label' => $langs->transnoentitiesnoconv("Status").' ('.$langs->transnoentitiesnoconv("Sell").')', 'checked' => '1', 'position' => 1000),
	'p.tobuy' => array('label' => $langs->transnoentitiesnoconv("Status").' ('.$langs->transnoentitiesnoconv("Buy").')', 'checked' => '1', 'position' => 1001),
	'p.import_key'    => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => '1', 'visible' => -2, 'notnull' => -1, 'index' => 0, 'checked' => '-1', 'position' => 510),
);

if (! empty($conf->stock->enabled)) {
	// service
	if ($type == 1) {
		if (getDolGlobalString('STOCK_SUPPORTS_SERVICES')) {
			$arrayfields['p.stockable_product'] = array('label' => $langs->trans('StockableProduct'), 'checked' => '0', 'position' => 51);
		}
	} else {
		//product
		$arrayfields['p.stockable_product'] = array('label' => $langs->trans('StockableProduct'), 'checked' => '0', 'position' => 51);
	}
}
if (!getDolGlobalString('PRODUCT_DISABLE_CUSTOMS_INFO') && empty($type)) {
	$arrayfields['p.customcode'] = array('label' => "CustomsCode", 'checked' => '0', 'position' => 90);
}

/*foreach ($object->fields as $key => $val) {
	// If $val['visible']==0, then we never show the field
	if (!empty($val['visible'])) {
		$visible = dol_eval((string) $val['visible'], 1, 1, '1');
		$arrayfields['p.'.$key] = array(
			'label'=>$val['label'],
			'checked'=>(($visible < 0) ? '0' : '1'),
			'enabled'=>(abs($visible) != 3 && (bool) dol_eval((string) $val['enabled'], 1)),
			'position'=>$val['position']
		);
	}
}*/


// MultiPrices
if (getDolGlobalString('PRODUIT_MULTIPRICES')) {
	$produit_multiprices_limit = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
	for ($i = 1; $i <= $produit_multiprices_limit; $i++) {
		$keyforlabel = 'PRODUIT_MULTIPRICES_LABEL'.$i;
		if (getDolGlobalString($keyforlabel)) {
			$labelp = $i.' - '.$langs->transnoentitiesnoconv(getDolGlobalString($keyforlabel));
		} else {
			$labelp = $langs->transnoentitiesnoconv("SellingPrice")." ".$i;
		}
		$arrayfields['p.sellprice'.$i] = array('label' => $labelp, 'checked' => ($i == 1 ? '1' : '0'), 'enabled' => getDolGlobalString('PRODUIT_MULTIPRICES'), 'position' => (float) ('40.'.sprintf('%03d', $i)));
		$arraypricelevel[$i] = array($i);
	}
}

$extrafieldspositionoffset = 450;	// To keep extrafields after the hardcoded fields by default
// Extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_array_fields.tpl.php';
// Add hook to complete $arrayfield
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('completeArrayFields', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

// Change position of fields in arrayfield and object
include DOL_DOCUMENT_ROOT.'/core/tpl/arrayfield_object_position_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields = dol_sort_array($arrayfields, 'position');
// Note: forcing int for position, but in reality it is a float here.

// Security check
if ($search_type == '0') {
	$result = restrictedArea($user, 'produit', '', '', '', '', '', 0);
} elseif ($search_type == '1') {
	$result = restrictedArea($user, 'service', '', '', '', '', '', 0);
} else {
	$result = restrictedArea($user, 'produit|service', '', '', '', '', '', 0);
}


/*
 * Actions
 */
$error = 0;

if (GETPOST('cancel', 'alpha')) {
	$action = 'list';
	$massaction = '';
}
if (!GETPOST('confirmmassaction', 'alpha') && $massaction != 'presend' && $massaction != 'confirm_presend') {
	$massaction = '';
}
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

$rightskey = 'produit';
if ($type == Product::TYPE_SERVICE) {
	$rightskey = 'service';
}

if (empty($reshook)) {
	// Selection of new fields
	include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

	// Purge search criteria
	if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) { // All tests are required to be compatible with all browsers
		$search_all = "";
		$search_id = '';
		$search_ref = "";
		$search_ref_ext = "";
		$search_ref_supplier = "";
		$search_label = "";
		$search_default_workstation = "";
		$search_note_public = '';
		$search_note_private = '';
		$search_barcode = "";
		$searchCategoryProductOperator = 0;
		$searchCategoryProductList = array();
		$searchSubcategories = false;
		$search_tosell = "";
		$search_tobuy = "";
		$search_tobatch = '';
		$search_customscode = '';
		$search_country = "";
		$search_state = "";
		$search_vatrate = "";
		$search_minbuyprice = '';
		$search_numbuyprice = '';
		$search_pmp = '';
		$search_cost_price = '';
		$search_finished = '';
		//$search_type='';						// There is 2 types of list: a list of product and a list of services. No list with both. So when we clear search criteria, we must keep the filter on type.

		$search_date_creation_startmonth = "";
		$search_date_creation_startyear = "";
		$search_date_creation_startday = "";
		$search_date_creation_start = "";
		$search_date_creation_endmonth = "";
		$search_date_creation_endyear = "";
		$search_date_creation_endday = "";
		$search_date_creation_end = "";
		$search_date_modif_startmonth = "";
		$search_date_modif_startyear = "";
		$search_date_modif_startday = "";
		$search_date_modif_start = "";
		$search_date_modif_endmonth = "";
		$search_date_modif_endyear = "";
		$search_date_modif_endday = "";
		$search_date_modif_end = "";

		$show_childproducts = 0;

		$search_import_key = '';
		$search_stockable_product = '';
		$search_accountancy_code_sell = '';
		$search_accountancy_code_sell_intra = '';
		$search_accountancy_code_sell_export = '';
		$search_accountancy_code_buy = '';
		$search_accountancy_code_buy_intra = '';
		$search_accountancy_code_buy_export = '';
		$search_array_options = array();
		$search_units = '';
	}

	// Mass actions
	$objectclass = 'Product';
	if ((string) $search_type == '1') {
		$objectlabel = 'Services';
	}
	if ((string) $search_type == '0') {
		$objectlabel = 'Products';
	}

	$permissiontoread = $user->hasRight($rightskey, 'lire');
	$permissiontodelete = $user->hasRight($rightskey, 'supprimer');
	$permissiontoadd = $user->hasRight($rightskey, 'creer');
	$uploaddir = $conf->product->dir_output;
	include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';

	if ($massaction == 'switchonsalestatus' && $permissiontoadd) {
		$product = new Product($db);
		foreach ($toselect as $toselectid) {
			$result = $product->fetch($toselectid);
			if ($result > 0 && $product->id > 0) {
				if ($product->setStatut($product->status ? 0 : 1, null, 'product', 'PRODUCT_MODIFY', 'tosell') < 0) {
					setEventMessages($product->error, $product->errors, 'errors');
				}
			}
		}
	}
	if ($massaction == 'switchonpurchasestatus' && $permissiontoadd) {
		$product = new Product($db);
		foreach ($toselect as $toselectid) {
			$result = $product->fetch($toselectid);
			if ($result > 0 && $product->id > 0) {
				if ($product->setStatut($product->status_buy ? 0 : 1, null, 'product', 'PRODUCT_MODIFY', 'tobuy') < 0) {
					setEventMessages($product->error, $product->errors, 'errors');
				}
			}
		}
	}
	if ($massaction == 'switchonstockstatus' && $permissiontoadd && isModEnabled('stock')) {
		$product = new Product($db);
		foreach ($toselect as $toselectid) {
			$result = $product->fetch($toselectid);
			if ($result > 0 && $product->id > 0) {
				$newstockable = $product->stockable_product ? 0 : 1;
				// A product tracked by batch or lot cannot leave stock management, same rule as the product card.
				if ($newstockable === 0 && $product->hasbatch() && isModEnabled('productbatch')) {
					$langs->load('productbatch');
					setEventMessages($langs->trans('ForceBatchesNeedStockManagement').' ('.$product->ref.')', null, 'warnings');
					continue;
				}
				if ($product->setStatut($newstockable, null, 'product', 'PRODUCT_MODIFY', 'stockable_product') < 0) {
					setEventMessages($product->error, $product->errors, 'errors');
				}
			}
		}
	}
}


/*
 * View
 */

$product_static = new Product($db);
$workstation_static = null;
if (isModEnabled('workstation')) {
	$workstation_static = new Workstation($db);
}
$product_fourn = new ProductFournisseur($db);

$title = $langs->trans("ProductsAndServices");

if ($search_type != '' && $search_type != '-1') {
	if ($search_type == 1) {
		$title = $langs->trans("Services");
	} else {
		$title = $langs->trans("Products");
	}
}

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$htmlofselectarray = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, $conf->main_checkbox_left_column, 1);  // This also change content of $arrayfields with user setup

// Sorting and filtering on buy prices must not reveal them to users who cannot read them
$usercanreadsupplierpricesinlist = $user->hasRight('fournisseur', 'lire');
if ((string) $type != '1' && isModEnabled('product')) {
	$usercanreadsupplierpricesinlist = $usercanreadsupplierpricesinlist && (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('product', 'product_advance', 'read_supplier_prices') : $user->hasRight('product', 'lire'));
}
if ((string) $type != '0' && isModEnabled('service')) {
	$usercanreadsupplierpricesinlist = $usercanreadsupplierpricesinlist && (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('service', 'service_advance', 'read_supplier_prices') : $user->hasRight('service', 'lire'));
}
// Dynamic supplier prices are computed in PHP, so they cannot be sorted or filtered in SQL
$cansortfilterminbuyprice = $usercanreadsupplierpricesinlist && !isModEnabled('dynamicprices');
if (!$usercanreadsupplierpricesinlist) {
	$search_pmp = '';
	$search_cost_price = '';
	$search_numbuyprice = '';
	if (preg_match('/p\.pmp|p\.cost_price|pfpnum\./', $sortfield)) {
		$sortfield = 'p.ref';
	}
}
if (!$cansortfilterminbuyprice) {
	$search_minbuyprice = '';
	if (preg_match('/pfpmin\./', $sortfield)) {
		$sortfield = 'p.ref';
	}
}

// Build and execute select
// --------------------------------------------------------------------
$sql = 'SELECT p.rowid, p.ref, p.ref_ext, p.description, p.label, p.fk_product_type, p.barcode, p.price, p.tva_tx, p.price_ttc, p.price_base_type, p.entity,';
$sql .= ' p.fk_product_type, p.duration, p.finished, p.tosell, p.tobuy, p.seuil_stock_alerte, p.desiredstock,';
$sql .= ' p.tobatch, ';
if (isModEnabled('workstation')) {
	$sql .= ' p.fk_default_workstation, ws.status as status_workstation, ws.ref as ref_workstation, ';
}
if (!getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED')) {
	$sql .= " p.accountancy_code_sell, p.accountancy_code_sell_intra, p.accountancy_code_sell_export, p.accountancy_code_buy, p.accountancy_code_buy_intra, p.accountancy_code_buy_export,";
} else {
	$sql .= " ppe.accountancy_code_sell, ppe.accountancy_code_sell_intra, ppe.accountancy_code_sell_export, ppe.accountancy_code_buy, ppe.accountancy_code_buy_intra, ppe.accountancy_code_buy_export,";
}
// For MultiCompany PMP per entity
$separatedPMP = (getDolGlobalString('MULTICOMPANY_PRODUCT_SHARING_ENABLED') && getDolGlobalString('MULTICOMPANY_PMP_PER_ENTITY_ENABLED'));
$sql .= ' p.datec as date_creation, p.tms as date_modification, p.stock, p.cost_price,';
if ($separatedPMP) {
	// COALESCE: a product may have no row yet in llx_product_perentity (rows are created on the
	// first stock movement), so fall back on the global p.pmp like Product::fetch() does.
	$sql .= ' COALESCE(pa.pmp, p.pmp) as pmp,';
} else {
	$sql .= ' p.pmp,';
}
$sql .= ' p.weight, p.weight_units, p.length, p.length_units, p.width, p.width_units, p.height, p.height_units, p.surface, p.surface_units, p.volume, p.volume_units,';
$sql .= ' p.customcode, p.fk_country, p.fk_state, p.stockable_product,';
$sql .= ' p.note_public, p.note as note_private,';
$sql .= ' p.import_key,';
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	$sql .= ' p.fk_unit, cu.label as cu_label,';
}
//$sql .= ' MIN(pfp.unitprice) as bestpurchaseprice';
if (!empty($arrayfields['p.minbuyprice']['checked'])) {
	$sql .= '(SELECT MIN(pfp.unitprice) FROM '.MAIN_DB_PREFIX.'product_fournisseur_price as pfp WHERE p.rowid = pfp.fk_product) as bestpurchaseprice';
} else {
	$sql .= 'NULL as bestpurchaseprice';	// Subquery is useless when column is not visible
}
if (getDolGlobalInt('MAIN_MULTILANGS')) {
	$sql .= ', pl.label as label_translated';	// Table product_lang is already joined, so no need of a request per line
}
if (isModEnabled('variants')) {
	$sql .= ', pac.rowid as prod_comb_id';
	$sql .= ', pac.fk_product_parent';
}
// Add fields from extrafields
if (!empty($extrafields->attributes[$object->table_element]['label'])) {
	foreach ($extrafields->attributes[$object->table_element]['label'] as $key => $val) {
		$sql .= ($extrafields->attributes[$object->table_element]['type'][$key] != 'separate' ? ", ef.".$key." as options_".$key : '');
	}
}
// Add fields from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSelect', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
$sql = preg_replace('/,\s*$/', '', $sql);

$sqlfields = $sql; // $sql fields to remove for count total

// List of LEFT JOIN returning at most 1 record per product (PK or unique key), so they can be removed from the count request when alias is not used
$sqljoinsremovableforcount = array();

$sql .= ' FROM '.MAIN_DB_PREFIX.'product as p';
if (isModEnabled('workstation')) {
	$sqljoinsremovableforcount['ws'] = " LEFT JOIN " . MAIN_DB_PREFIX . "workstation_workstation as ws ON (p.fk_default_workstation = ws.rowid)";
	$sql .= $sqljoinsremovableforcount['ws'];
}
if (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED')) {
	$sqljoinsremovableforcount['ppe'] = " LEFT JOIN " . MAIN_DB_PREFIX . "product_perentity as ppe ON ppe.fk_product = p.rowid AND ppe.entity = " . ((int) $conf->entity);
	$sql .= $sqljoinsremovableforcount['ppe'];
}
if ($separatedPMP) {
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "product_perentity as pa ON pa.fk_product = p.rowid AND pa.entity = " . ((int) $conf->entity);
}
if (!empty($extrafields->attributes[$object->table_element]['label']) && is_array($extrafields->attributes[$object->table_element]['label']) && count($extrafields->attributes[$object->table_element]['label'])) {
	$sqljoinsremovableforcount['ef'] = " LEFT JOIN ".MAIN_DB_PREFIX."product_extrafields as ef on (p.rowid = ef.fk_object)";
	$sql .= $sqljoinsremovableforcount['ef'];
}
//$linktopfp = " LEFT JOIN ".MAIN_DB_PREFIX."product_fournisseur_price as pfp ON p.rowid = pfp.fk_product";
//$sql .= $linktopfp;
// multilang
if (getDolGlobalInt('MAIN_MULTILANGS')) {
	$sqljoinsremovableforcount['pl'] = " LEFT JOIN ".MAIN_DB_PREFIX."product_lang as pl ON pl.fk_product = p.rowid AND pl.lang = '".$db->escape($langs->getDefaultLang())."'";
	$sql .= $sqljoinsremovableforcount['pl'];
}
if (isModEnabled('variants')) {
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product_attribute_combination pac ON pac.fk_product_child = p.rowid";
}
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	$sqljoinsremovableforcount['cu'] = " LEFT JOIN ".MAIN_DB_PREFIX."c_units cu ON cu.rowid = p.fk_unit";
	$sql .= $sqljoinsremovableforcount['cu'];
}
// Same selection rules as ProductFournisseur::find_min_price_product_fournisseur()
if (preg_match('/pfpmin\./', $sortfield) || $search_minbuyprice !== '') {
	$sql .= " LEFT JOIN (SELECT pfp.fk_product, MIN(pfp.unitprice * (1 - pfp.remise_percent / 100)) as minbuyprice";
	$sql .= " FROM ".$db->prefix()."product_fournisseur_price as pfp";
	$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = pfp.fk_soc";
	$sql .= " WHERE pfp.entity IN (".getEntity('productsupplierprice').")";
	$sql .= " AND s.entity IN (".getEntity('societe').")";
	$sql .= " AND s.status = 1";
	$sql .= " GROUP BY pfp.fk_product) as pfpmin ON pfpmin.fk_product = p.rowid AND p.tobuy = 1";
}
// Same selection rules as ProductFournisseur::list_product_fournisseur_price()
if (preg_match('/pfpnum\./', $sortfield) || $search_numbuyprice !== '') {
	$sql .= " LEFT JOIN (SELECT pfp.fk_product, COUNT(pfp.rowid) as numbuyprice";
	$sql .= " FROM ".$db->prefix()."product_fournisseur_price as pfp";
	$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = pfp.fk_soc";
	$sql .= " WHERE pfp.entity IN (".getEntity('productsupplierprice').")";
	$sql .= " AND s.status = 1";
	$sql .= " GROUP BY pfp.fk_product) as pfpnum ON pfpnum.fk_product = p.rowid AND p.tobuy = 1";
}

// Add table from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;

$sql .= ' WHERE p.entity IN ('.getEntity('product').')';
if ($search_all) {
	// Clean $fieldstosearchall
	$newfieldstosearchall = $fieldstosearchall;
	unset($newfieldstosearchall['pfp.ref_fourn']);
	unset($newfieldstosearchall['pfp.barcode']);

	$sql .= ' AND (';
	$sql .= natural_search(array_keys($newfieldstosearchall), $search_all, 0, 1);
	// Search also into a supplier reference 'pfp.ref_fourn'="RefSupplier"
	$sql .= ' OR EXISTS (SELECT rowid FROM '.MAIN_DB_PREFIX.'product_fournisseur_price as pfp WHERE pfp.fk_product = p.rowid';
	$sql .= ' AND ('.natural_search('pfp.ref_fourn', $search_all, 0, 1);
	if (isModEnabled('barcode')) {
		// Search also into a supplier barcode 'pfp.barcode'='GencodBuyPrice';
		$sql .= ' OR '.natural_search('pfp.barcode', $search_all, 0, 1);
	}
	$sql .= ')))';
}
// if the type is not 1, we show all products (type = 0,2,3)
if (dol_strlen($search_type) && $search_type != '-1') {
	if ($search_type == 1) {
		$sql .= " AND p.fk_product_type = 1";
	} else {
		$sql .= " AND p.fk_product_type <> 1";
	}
}

if (isModEnabled('variants') && !$show_childproducts) {
	$sql .= " AND pac.rowid IS NULL";
}

if ($search_id != '') {
	$sql .= natural_search('p.rowid', $search_id, 1);
}
if (empty($arrayfields['p.label']['checked'])) {
	// When label column is not visible, search_ref searches both ref and label
	if ($search_ref) {
		if (getDolGlobalInt('MAIN_MULTILANGS')) {
			$sql .= " AND (".natural_search(array('p.ref', 'p.label'), $search_ref, 0, 1)." OR ".natural_search('pl.label', $search_ref, 0, 1).")";
		} else {
			$sql .= natural_search(array('p.ref', 'p.label'), $search_ref);
		}
	}
} else {
	if ($search_ref) {
		$sql .= natural_search('p.ref', $search_ref);
	}
	if ($search_label) {
		if (getDolGlobalInt('MAIN_MULTILANGS')) {
			$sql .= " AND (".natural_search('p.label', $search_label, 0, 1)." OR ".natural_search('pl.label', $search_label, 0, 1).")";
		} else {
			$sql .= natural_search('p.label', $search_label);
		}
	}
}
if ($search_ref_ext) {
	$sql .= natural_search('p.ref_ext', $search_ref_ext);
}
if ($search_default_workstation) {
	$sql .= natural_search('ws.ref', $search_default_workstation);
}
if ($search_note_public != '') {
	$sql .= natural_search('p.note_public', $search_note_public);
}
if ($search_note_private != '') {
	$sql .= natural_search('p.note', $search_note_private);
}
if ($search_barcode) {
	$sql .= natural_search('p.barcode', $search_barcode);
}
if ($search_import_key) {
	$sql .= natural_search('p.import_key', $search_import_key);
}
if (isset($search_tosell) && dol_strlen($search_tosell) > 0 && $search_tosell != -1) {
	$sql .= " AND p.tosell = ".((int) $search_tosell);
}
if (isset($search_tobuy) && dol_strlen($search_tobuy) > 0 && $search_tobuy != -1) {
	$sql .= " AND p.tobuy = ".((int) $search_tobuy);
}
if (isset($search_stockable_product) && dol_strlen($search_stockable_product) > 0 && $search_stockable_product != -1) {
	$sql .= " AND p.stockable_product = ". ((int) $search_stockable_product);
}
if (isset($search_tobatch) && dol_strlen($search_tobatch) > 0 && $search_tobatch != -1) {
	$sql .= " AND p.tobatch = ".((int) $search_tobatch);
}
if ($search_vatrate) {
	$sql .= natural_search('p.tva_tx', $search_vatrate, 1);
}
if ($search_minbuyprice !== '') {
	$sql .= natural_search('pfpmin.minbuyprice', $search_minbuyprice, 1);
}
if ($search_numbuyprice !== '') {
	$sql .= natural_search('pfpnum.numbuyprice', $search_numbuyprice, 1);
}
if ($search_pmp !== '') {
	$sql .= natural_search('p.pmp', $search_pmp, 1);
}
if ($search_cost_price !== '') {
	$sql .= natural_search('p.cost_price', $search_cost_price, 1);
}
if (dol_strlen($canvas) > 0) {
	$sql .= " AND p.canvas = '".$db->escape($canvas)."'";
}
if ($search_date_creation_start) {
	$sql .= " AND p.datec >= '".$db->idate($search_date_creation_start)."'";
}
if ($search_date_creation_end) {
	$sql .= " AND p.datec <= '".$db->idate($search_date_creation_end)."'";
}
if ($search_date_modif_start) {
	$sql .= " AND p.tms >= '".$db->idate($search_date_modif_start)."'";
}
if ($search_date_modif_end) {
	$sql .= " AND p.tms <= '".$db->idate($search_date_modif_end)."'";
}

// Search for tag/category ($searchCategoryProductList is an array of ID)
if (!empty($searchCategoryProductList)) {
	$searchCategoryProductSqlList = array();
	$listofcategoryid = array();
	$categoryGroups = array();
	if ($searchSubcategories && max($searchCategoryProductList) > 0) {
		// Keep one group per selection: AND requires a match in each subtree, not in every child.
		$category = new Categorie($db);
		$tree = $category->get_full_arbo(Categorie::TYPE_PRODUCT, 0, 0, 'none');
		if (!is_array($tree)) {
			dol_print_error($db, $category->error);
			exit;
		}
		$categoryGroups = array_fill_keys($searchCategoryProductList, array());
		foreach ($tree as $node) {
			foreach (explode('_', $node['fullpath']) as $ancestorId) {
				if (isset($categoryGroups[$ancestorId], $tree[$ancestorId])) {
					$categoryGroups[$ancestorId][$node['id']] = (int) $node['id'];
				}
			}
		}
	}
	foreach ($searchCategoryProductList as $searchCategoryProduct) {
		if (intval($searchCategoryProduct) == -2) {
			$searchCategoryProductSqlList[] = "NOT EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck WHERE p.rowid = ck.fk_product)";
		} elseif (intval($searchCategoryProduct) > 0) {
			$categoryIds = $categoryGroups[$searchCategoryProduct] ?? array((int) $searchCategoryProduct => (int) $searchCategoryProduct);
			if (empty($categoryIds)) {
				$searchCategoryProductSqlList[] = "1 = 0";
			} elseif ($searchCategoryProductOperator == 0) {
				$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck WHERE p.rowid = ck.fk_product AND ck.fk_categorie IN (".$db->sanitize(implode(',', $categoryIds))."))";
			} else {
				$listofcategoryid += $categoryIds;
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck WHERE p.rowid = ck.fk_product AND ck.fk_categorie IN (".$db->sanitize(implode(',', $listofcategoryid))."))";
	}
	if ($searchCategoryProductOperator == 1) {
		if (!empty($searchCategoryProductSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryProductSqlList).")";
		}
	} else {
		if (!empty($searchCategoryProductSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryProductSqlList).")";
		}
	}
}
if ($fourn_id > 0) {
	// The join on product_fournisseur_price was removed (it duplicated lines), so filter with a subquery
	$sql .= " AND EXISTS (SELECT pfp.rowid FROM ".MAIN_DB_PREFIX."product_fournisseur_price as pfp";
	$sql .= " WHERE pfp.fk_product = p.rowid AND pfp.fk_soc = ".((int) $fourn_id)." AND pfp.entity IN (".getEntity('productsupplierprice')."))";
}
if ($search_customscode !== '') {
	$sql .= natural_search('p.customcode', $search_customscode);
}
if ($search_country) {
	$sql .= " AND p.fk_country = ".((int) $search_country);
}
if ($search_state) {
	$sql .= " AND p.fk_state = ".((int) $search_state);
}
if ($search_finished >= 0 && $search_finished !== '') {
	$sql .= " AND p.finished = ".((int) $search_finished);
}
if ($search_accountancy_code_sell) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_sell', clean_account($search_accountancy_code_sell));
}
if ($search_accountancy_code_sell_intra) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_sell_intra', clean_account($search_accountancy_code_sell_intra));
}
if ($search_accountancy_code_sell_export) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_sell_export', clean_account($search_accountancy_code_sell_export));
}
if ($search_accountancy_code_buy) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_buy', clean_account($search_accountancy_code_buy));
}
if ($search_accountancy_code_buy_intra) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_buy_intra', clean_account($search_accountancy_code_buy_intra));
}
if ($search_accountancy_code_buy_export) {
	$sql .= natural_search($alias_product_perentity . '.accountancy_code_buy_export', clean_account($search_accountancy_code_buy_export));
}
if (getDolGlobalString('PRODUCT_USE_UNITS') && !empty($search_units) && $search_units != '-1' && $search_units !== 'none') {
	$sql .= natural_search('cu.rowid', $search_units);
}

// Add where from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_sql.tpl.php';
// Add where from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;


$nbtotalofrecords = '';
if (!getDolGlobalInt('MAIN_DISABLE_FULL_SCANLIST')) {
	/* The fast and low memory method to get and count full list converts the sql into a sql count */
	$sqlforcount = preg_replace('/^'.preg_quote($sqlfields, '/').'/', 'SELECT COUNT(*) as nbtotalofrecords', $sql);
	//$sqlforcount = preg_replace('/'.preg_quote($linktopfp, '/').'/', '', $sqlforcount);
	$sqlforcount = preg_replace('/GROUP BY [^)]*$/', '', $sqlforcount);
	// Remove the LEFT JOIN that can't change the number of records when their alias is not used elsewhere (filters, hooks, ...)
	foreach ($sqljoinsremovableforcount as $tmpalias => $tmpval) {
		$sqltmpforcount = str_replace($tmpval, '', $sqlforcount);
		if (!preg_match('/\b'.preg_quote($tmpalias, '/').'\./', $sqltmpforcount)) {
			$sqlforcount = $sqltmpforcount;
		}
	}

	$resql = $db->query($sqlforcount);
	if ($resql) {
		$objforcount = $db->fetch_object($resql);
		$nbtotalofrecords = $objforcount->nbtotalofrecords;
	} else {
		dol_print_error($db);
	}

	if (($page * $limit) > (int) $nbtotalofrecords) {	// if total resultset is smaller than the paging size (filtering), goto and load page 0
		$page = 0;
		$offset = 0;
	}
	$db->free($resql);
}

// Complete request and execute it with limit
$sql .= $db->order($sortfield, $sortorder);
if ($limit) {
	$sql .= $db->plimit($limit + 1, $offset);
}

//print $sql;

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

$num = $db->num_rows($resql);


// Direct jump if only one record found
if ($num == 1 && getDolGlobalString('MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE') && $search_all) {
	$obj = $db->fetch_object($resql);
	$id = $obj->rowid;
	header("Location: ".DOL_URL_ROOT.'/product/card.php?id='.$id);
	exit;
}


// Output page
// --------------------------------------------------------------------

$helpurl = '';
if ($search_type != '') {
	if ($search_type == 0) {
		$helpurl = 'EN:Module_Products|FR:Module_Produits|ES:M&oacute;dulo_Productos';
	} elseif ($search_type == 1) {
		$helpurl = 'EN:Module_Services_En|FR:Module_Services|ES:M&oacute;dulo_Servicios';
	}
}

$paramsCat = '';
foreach ($searchCategoryProductList as $searchCategoryProduct) {
	$paramsCat .= "&search_category_product_list[]=".urlencode($searchCategoryProduct);
}

//llxHeader('', $title, $helpurl, '', 0, 0, array(), array(), $paramsCat, 'classforhorizontalscrolloftabs');
llxHeader('', $title, $helpurl, '', 0, 0, array(), array(), $paramsCat, 'bodyforlist mod-product page-list');

$arrayofselected = is_array($toselect) ? $toselect : array();

// Displays product removal confirmation
if (GETPOST('delprod')) {
	setEventMessages($langs->trans("ProductDeleted", GETPOST('delprod')), null, 'mesgs');
}

$param = '';
if (!empty($mode)) {
	$param .= '&mode='.urlencode($mode);
}
if (!empty($contextpage) && $contextpage != $_SERVER["PHP_SELF"]) {
	$param .= '&contextpage='.urlencode($contextpage);
}
if ($limit > 0 && $limit != $conf->liste_limit) {
	$param .= '&limit='.((int) $limit);
}
if ($optioncss != '') {
	$param .= '&optioncss='.urlencode($optioncss);
}
if ($search_all) {
	$param .= "&search_all=".urlencode($search_all);
}
if (!empty($searchCategoryProductList)) {
	$param .= "&search_category_product_operator=".((int) $searchCategoryProductOperator);
}
if ($searchSubcategories) {
	$param .= "&search_category_product_subcategories=1";
}
foreach ($searchCategoryProductList as $searchCategoryProduct) {
	$param .= "&search_category_product_list[]=".urlencode($searchCategoryProduct);
}
if ($search_id != '') {
	$param .= "&search_id=".urlencode($search_id);
}
if ($search_ref) {
	$param .= "&search_ref=".urlencode($search_ref);
}
if ($search_ref_ext) {
	$param .= "&search_ref_ext=".urlencode($search_ref_ext);
}
if ($search_ref_supplier) {
	$param .= "&search_ref_supplier=".urlencode($search_ref_supplier);
}
if ($search_barcode) {
	$param .= ($search_barcode ? "&search_barcode=".urlencode($search_barcode) : "");
}
if ($search_import_key) {
	$param .= "&search_import_key=".urlencode($search_import_key);
}
if ($search_label) {
	$param .= "&search_label=".urlencode($search_label);
}
if ($search_default_workstation) {
	$param .= "&search_default_workstation=".urlencode($search_default_workstation);
}
if ($search_note_public != '') {
	$param .= '&search_note_public='.urlencode($search_note_public);
}
if ($search_note_private != '') {
	$param .= '&search_note_private='.urlencode($search_note_private);
}
if ($search_tosell != '') {
	$param .= "&search_tosell=".urlencode($search_tosell);
}
if ($search_tobuy != '') {
	$param .= "&search_tobuy=".urlencode($search_tobuy);
}
if ($search_tobatch) {
	$param .= "&search_tobatch=".urlencode($search_tobatch);
}
if ($search_customscode != '') {
	$param .= "&search_customscode=".urlencode((string) ($search_customscode));
}
if ($search_country != '') {
	$param .= "&search_country=".urlencode((string) ($search_country));
}
if ($search_state != '') {
	$param .= "&search_state=".urlencode((string) ($search_state));
}
if ($search_vatrate) {
	$param .= "&search_vatrate=".urlencode($search_vatrate);
}
if ($search_minbuyprice !== '') {
	$param .= '&search_minbuyprice='.urlencode($search_minbuyprice);
}
if ($search_numbuyprice !== '') {
	$param .= '&search_numbuyprice='.urlencode($search_numbuyprice);
}
if ($search_pmp !== '') {
	$param .= '&search_pmp='.urlencode($search_pmp);
}
if ($search_cost_price !== '') {
	$param .= '&search_cost_price='.urlencode($search_cost_price);
}
if ($fourn_id > 0) {
	$param .= "&fourn_id=".urlencode((string) ($fourn_id));
}
if ($show_childproducts) {
	$param .= "&search_show_childproducts=".urlencode((string) $show_childproducts);
}
if ($type != '') {
	$param .= '&type='.urlencode((string) ($type));
}
if ($search_type != '') {
	$param .= '&search_type='.urlencode($search_type);
}
if ($search_accountancy_code_sell) {
	$param .= "&search_accountancy_code_sell=".urlencode($search_accountancy_code_sell);
}
if ($search_accountancy_code_sell_intra) {
	$param .= "&search_accountancy_code_sell_intra=".urlencode($search_accountancy_code_sell_intra);
}
if ($search_accountancy_code_sell_export) {
	$param .= "&search_accountancy_code_sell_export=".urlencode($search_accountancy_code_sell_export);
}
if ($search_accountancy_code_buy) {
	$param .= "&search_accountancy_code_buy=".urlencode($search_accountancy_code_buy);
}
if ($search_accountancy_code_buy_intra) {
	$param .= "&search_accountancy_code_buy_intra=".urlencode($search_accountancy_code_buy_intra);
}
if ($search_accountancy_code_buy_export) {
	$param .= "&search_accountancy_code_buy_export=".urlencode($search_accountancy_code_buy_export);
}
if ($search_finished) {
	$param .= "&search_finished=".urlencode($search_finished);
}
if ($search_stockable_product != '') {
	$param .= "&search_stockable_product=".urlencode($search_stockable_product);
}
if ($search_date_creation_startmonth) {
	$param .= '&search_date_creation_startmonth='.urlencode((string) ($search_date_creation_startmonth));
}
if ($search_date_creation_startyear) {
	$param .= '&search_date_creation_startyear='.urlencode((string) ($search_date_creation_startyear));
}
if ($search_date_creation_startday) {
	$param .= '&search_date_creation_startday='.urlencode((string) ($search_date_creation_startday));
}
if ($search_date_creation_start) {
	$param .= '&search_date_creation_start='.urlencode((string) $search_date_creation_start);
}
if ($search_date_creation_endmonth) {
	$param .= '&search_date_creation_endmonth='.urlencode((string) ($search_date_creation_endmonth));
}
if ($search_date_creation_endyear) {
	$param .= '&search_date_creation_endyear='.urlencode((string) ($search_date_creation_endyear));
}
if ($search_date_creation_endday) {
	$param .= '&search_date_creation_endday='.urlencode((string) ($search_date_creation_endday));
}
if ($search_date_creation_end) {
	$param .= '&search_date_creation_end='.urlencode((string) $search_date_creation_end);
}
if ($search_date_modif_startmonth) {
	$param .= '&search_date_modif_startmonth='.urlencode((string) ($search_date_modif_startmonth));
}
if ($search_date_modif_startyear) {
	$param .= '&search_date_modif_startyear='.urlencode((string) ($search_date_modif_startyear));
}
if ($search_date_modif_startday) {
	$param .= '&search_date_modif_startday='.urlencode((string) ($search_date_modif_startday));
}
if ($search_date_modif_start) {
	$param .= '&search_date_modif_start='.urlencode((string) $search_date_modif_start);
}
if ($search_date_modif_endmonth) {
	$param .= '&search_date_modif_endmonth='.urlencode((string) ($search_date_modif_endmonth));
}
if ($search_date_modif_endyear) {
	$param .= '&search_date_modif_endyear='.urlencode((string) ($search_date_modif_endyear));
}
if ($search_date_modif_endday) {
	$param .= '&search_date_modif_endday='.urlencode((string) ($search_date_modif_endday));
}
if ($search_date_modif_end) {
	$param .= '&search_date_modif_end=' . urlencode((string) $search_date_modif_end);
}
// Add $param from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_param.tpl.php';

// Add $param from hooks
$parameters = array('param' => &$param);
$reshook = $hookmanager->executeHooks('printFieldListSearchParam', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$param .= $hookmanager->resPrint;

// List of mass actions available
$arrayofmassactions = array(
	'edit_extrafields' => img_picto('', 'edit', 'class="pictofixedwidth"').$langs->trans("ModifyValueExtrafields"),
	//'presend'=>img_picto('', 'email', 'class="pictofixedwidth"').$langs->trans("SendByMail"),
);
if ($user->hasRight($rightskey, 'creer')) {
	if (getDolGlobalString('PRODUCT_PRICE_UNIQ')
		|| getDolGlobalString('PRODUIT_CUSTOMER_PRICES')
		|| getDolGlobalString('PRODUIT_MULTIPRICES')) {
		$arrayofmassactions['preupdateprice'] = img_picto('', 'edit', 'class="pictofixedwidth"').$langs->trans("UpdatePrice");
	}

	$arrayofmassactions['switchonsalestatus'] = img_picto('', 'stop-circle', 'class="pictofixedwidth"').$langs->trans("SwitchOnSaleStatus");
	$arrayofmassactions['switchonpurchasestatus'] = img_picto('', 'stop-circle', 'class="pictofixedwidth"').$langs->trans("SwitchOnPurchaseStatus");
	if (isModEnabled('stock')) {
		$arrayofmassactions['switchonstockstatus'] = img_picto('', 'stock', 'class="pictofixedwidth"').$langs->trans("SwitchOnStockStatus");
	}
}
if (isModEnabled('category') && $user->hasRight($rightskey, 'creer')) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
$arrayofmassactions['generate_doc'] = img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("ReGeneratePDF");
$arrayofmassactions['builddoc'] = img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("PDFMerge");

if ($user->hasRight($rightskey, 'supprimer')) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}

if (in_array($massaction, array('presend', 'predelete','preaffecttag', 'edit_extrafields', 'preupdateprice'))) {
	$arrayofmassactions = array();
}

$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$newcardbutton = '';
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $_SERVER["PHP_SELF"].'?mode=common'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ((empty($mode) || $mode == 'common') ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th-list imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanban'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ($mode == 'kanban' ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', DOL_URL_ROOT.'/product/stats/index.php?id=all&type='.$type.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'statistics' ? 2 : 1), array('morecss' => 'reposition'));

$perm = false;
if ($type === "") {
	$perm = ($user->hasRight('produit', 'creer') || $user->hasRight('service', 'creer'));
} elseif ($type == Product::TYPE_SERVICE) {
	$perm = $user->hasRight('service', 'creer');
} elseif ($type == Product::TYPE_PRODUCT) {
	$perm = $user->hasRight('produit', 'creer');
}
$oldtype = $type;
$params = array();
if ($type === "") {
	$params['forcenohideoftext'] = 1;
}
$newcardbutton .= dolGetButtonTitleSeparator();
if ((isModEnabled('product') && $type === "") || $type == Product::TYPE_PRODUCT) {
	$label = 'NewProduct';
	$newcardbutton .= dolGetButtonTitle($langs->trans($label), '', 'fa fa-plus-circle', DOL_URL_ROOT.'/product/card.php?action=create&type=0', '', (int) $perm, $params);
}
if ((isModEnabled('service') && $type === "") || $type == Product::TYPE_SERVICE) {
	$label = 'NewService';
	$newcardbutton .= dolGetButtonTitle($langs->trans($label), '', 'fa fa-plus-circle', DOL_URL_ROOT.'/product/card.php?action=create&type=1', '', (int) $perm, $params);
}

print '<form id="searchFormList" action="'.$_SERVER["PHP_SELF"].'" method="POST" name="formulaire">';
if ($optioncss != '') {
	print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
//print '<input type="hidden" name="page" value="'.$page.'">';
print '<input type="hidden" name="type" value="'.$type.'">';
print '<input type="hidden" name="page_y" value="">';
print '<input type="hidden" name="mode" value="'.$mode.'">';

if (empty($arrayfields['p.fk_product_type']['checked'])) {
	print '<input type="hidden" name="search_type" value="'.dol_escape_htmltag($search_type).'">';
}

$picto = 'product';
if ($type == 1) {
	$picto = 'service';
}

print_barre_liste($title, $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, $picto, 0, $newcardbutton, '', $limit, 0, 0, 1);

$topicmail = "Information";
$modelmail = "product";
$objecttmp = new Product($db);
$trackid = 'prod'.$object->id;
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

if (!empty($catid)) {
	print "<div id='ways'>";
	$c = new Categorie($db);
	$ways = $c->print_all_ways('auto', 'product/list.php');
	print " &gt; ".$ways[0]."<br>\n";
	print "</div><br>";
}

if ($search_all) {
	$setupstring = '';
	foreach ($fieldstosearchall as $key => $val) {
		$fieldstosearchall[$key] = $langs->trans($val);
		$setupstring .= $key."=".$val.";";
	}
	print '<!-- Search done like if PRODUCT_QUICKSEARCH_ON_FIELDS = '.$setupstring.' -->'."\n";
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_all).implode(', ', $fieldstosearchall).'</div>'."\n";
}

// Filter on categories
$moreforfilter = '';
if ($canFilterByCategory) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox(Categorie::TYPE_PRODUCT, $searchCategoryProductList, 'minwidth300', $searchCategoryProductOperator ? $searchCategoryProductOperator : 0);
	$moreforfilter .= '<div class="divsearchfield">';
	$moreforfilter .= '<input type="checkbox" id="search_category_product_subcategories" name="search_category_product_subcategories" value="1"'.($searchSubcategories ? ' checked="checked"' : '').'>';
	$moreforfilter .= ' <label for="search_category_product_subcategories">'.$langs->trans('SubCats').'</label>';
	$moreforfilter .= '</div>';
}

// Show/hide child variant products
if (isModEnabled('variants')) {
	$moreforfilter .= '<div class="divsearchfield">';
	// Companion hidden field ensures search_show_childproducts is always
	// posted, even when the checkbox below is unchecked, so the unchecked
	// state survives the filter/pagination submit and is parsed as 0/1.
	$moreforfilter .= '<input type="hidden" name="search_show_childproducts_flag" value="1">';
	$moreforfilter .= '<input type="checkbox" id="search_show_childproducts" name="search_show_childproducts" value="1"'.($show_childproducts ? ' checked="checked"' : '').'>';
	$moreforfilter .= ' <label for="search_show_childproducts">'.$langs->trans('ShowChildProducts').'</label>';
	$moreforfilter .= '</div>';
}

$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldPreListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) {
	$moreforfilter .= $hookmanager->resPrint;
} else {
	$moreforfilter = $hookmanager->resPrint;
}

if (!empty($moreforfilter)) {
	print '<div class="liste_titre liste_titre_bydiv centpercent">';
	print $moreforfilter;
	print '</div>';
}

$selectedfields = ($mode != 'kanban' ? $htmlofselectarray : '');
$selectedfields .= (count($arrayofmassactions) ? $form->showCheckAddButtons('checkforselect', 1) : '');

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste'.($moreforfilter ? " listwithfilterbefore" : "").'">'."\n";

// Fields title search
// --------------------------------------------------------------------
print '<tr class="liste_titre_filter">';
// Action column
if ($conf->main_checkbox_left_column) {
	print '<td class="liste_titre center maxwidthsearch">';
	$searchpicto = $form->showFilterButtons('left');
	print $searchpicto;
	print '</td>';
}
// Fields and extrafields with position ordered by user setup (fields of hooks are output after)
foreach ($arrayfields as $key => $val) {
	if (empty($val['checked'])) {
		continue;
	}
	// Extra fields
	$regkey = array();
	if (preg_match('/^ef\.(.+)$/', $key, $regkey)) {
		$extrafieldsonlykey = $regkey[1];
		include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_input.tpl.php';
		$extrafieldsonlykey = '';
		continue;
	}
	// Multiprices
	$regkey = array();
	if (preg_match('/^p\.sellprice(\d+)$/', $key, $regkey)) {
		print '<td class="liste_titre right">';
		print '</td>';
		continue;
	}
	switch ($key) {
		case 'p.rowid':
			print '<td class="liste_titre center">';
			print '<input class="searchstring width50" type="text" name="search_id" value="'.dolPrintLabelForAttribute($search_id).'">';
			print '</td>';
		break;
		case 'p.ref':
			print '<td class="liste_titre left" data-key="ref">';
			print '<input class="flat width75" type="text" name="search_ref" value="'.dol_escape_htmltag($search_ref).'">';
			print '</td>';
		break;
		case 'p.ref_ext':
			print '<td class="liste_titre left">';
			print '<input class="flat width75" type="text" name="search_ref_ext" value="'.dol_escape_htmltag($search_ref_ext).'">';
			print '</td>';
		break;
		case 'pfp.ref_fourn':
			print '<td class="liste_titre left">';
			print '<input class="flat width75" type="text" name="search_ref_supplier" value="'.dol_escape_htmltag($search_ref_supplier).'">';
			print '</td>';
		break;
		// Thumbnail
		case 'thumbnail':
			print '<td class="liste_titre center">';
			print '</td>';
		break;
		case 'p.label':
			print '<td class="liste_titre left">';
			print '<input class="flat width100" type="text" name="search_label" value="'.dol_escape_htmltag($search_label).'">';
			print '</td>';
		break;
		// Type
		case 'p.fk_product_type':
			print '<td class="liste_titre center">';
			$array = array('-1' => '&nbsp;', '0' => $langs->trans('Product'), '1' => $langs->trans('Service'));
			print $form->selectarray('search_type', $array, $search_type);
			print '</td>';
		break;
		// Description
		case 'p.description':
			print '<td class="liste_titre left">';
			print '</td>';
		break;
		// Barcode
		case 'p.barcode':
			print '<td class="liste_titre">';
			print '<input class="flat" type="text" name="search_barcode" size="6" value="'.dol_escape_htmltag($search_barcode).'">';
			print '</td>';
		break;
		// Duration
		case 'p.duration':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Parent
		case 'pac.fk_product_parent':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Finished
		case 'p.finished':
			print '<td class="liste_titre">';
			print $formproduct->selectProductNature('search_finished', $search_finished);
			print '</td>';
		break;
		// Weight
		case 'p.weight':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Weight units
		case 'p.weight_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Length
		case 'p.length':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Length units
		case 'p.length_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Width
		case 'p.width':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Width units
		case 'p.width_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Height
		case 'p.height':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Height units
		case 'p.height_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Surface
		case 'p.surface':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Surface units
		case 'p.surface_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Volume
		case 'p.volume':
			print '<td class="liste_titre">';
			print '</td>';
		break;
		// Volume units
		case 'p.volume_units':
			print '<td class="liste_titre">';
			print '</td>';
		break;

		// Unit
		case 'cu.label':
			print '<td class="liste_titre">';
			print $form->selectUnits($search_units, 'search_units', 1);
			print '</td>';
		break;

		// Default workstation
		case 'p.fk_default_workstation':
			print '<td class="liste_titre">';
			print '<input class="flat width75" type="text" name="search_default_workstation" value="'.dol_escape_htmltag($search_default_workstation).'">';
			print '</td>';
		break;
		// Note public
		case 'p.note_public':
			print '<td class="liste_titre">';
			print '<input class="flat width75" type="text" name="search_note_public" value="'.dolPrintHTMLForAttribute($search_note_public).'">';
			print '</td>';
		break;
		// Note private
		case 'p.note_private':
			print '<td class="liste_titre">';
			print '<input class="flat width75" type="text" name="search_note_private" value="'.dolPrintHTMLForAttribute($search_note_private).'">';
			print '</td>';
		break;

		// Sell price
		case 'p.sellprice':
			print '<td class="liste_titre right">';
			print '</td>';
		break;


		// Minimum buying Price
		case 'p.minbuyprice':
			print '<td class="liste_titre right">';
			if ($cansortfilterminbuyprice) {
				print '<input class="right flat maxwidth50" type="text" name="search_minbuyprice" value="'.dol_escape_htmltag($search_minbuyprice).'">';
			}
			print '</td>';
		break;
		// Number buying Price
		case 'p.numbuyprice':
			print '<td class="liste_titre right">';
			if ($usercanreadsupplierpricesinlist) {
				print '<input class="right flat maxwidth50" type="text" name="search_numbuyprice" value="'.dol_escape_htmltag($search_numbuyprice).'">';
			}
			print '</td>';
		break;
		// VAT or Sell Tax Rate
		case 'p.tva_tx':
			print '<td class="liste_titre right">';
			print '<input class="right flat maxwidth50" placeholder="%" type="text" name="search_vatrate" size="1" value="'.dol_escape_htmltag($search_vatrate).'">';
			print '</td>';
		break;
		// WAP
		case 'p.pmp':
			print '<td class="liste_titre right">';
			if ($usercanreadsupplierpricesinlist) {
				print '<input class="right flat maxwidth50" type="text" name="search_pmp" value="'.dol_escape_htmltag($search_pmp).'">';
			}
			print '</td>';
		break;
		// cost_price
		case 'p.cost_price':
			print '<td class="liste_titre right">';
			if ($usercanreadsupplierpricesinlist) {
				print '<input class="right flat maxwidth50" type="text" name="search_cost_price" value="'.dol_escape_htmltag($search_cost_price).'">';
			}
			print '</td>';
		break;
		// Limit for alert
		case 'p.seuil_stock_alerte':
			print '<td class="liste_titre">';
			print '&nbsp;';
			print '</td>';
		break;
		// Managed_in_stock
		case 'p.stockable_product':
			$array = array('-1' => '&nbsp;', '0' => $langs->trans('No'), '1' => $langs->trans('Yes'));
			print '<td class="liste_titre center">'.Form::selectarray('search_stockable_product', $array, $search_stockable_product).'</td>';
			break;
		// Desired stock
		case 'p.desiredstock':
			print '<td class="liste_titre">';
			print '&nbsp;';
			print '</td>';
		break;
		// Stock
		case 'p.stock':
			print '<td class="liste_titre">&nbsp;</td>';
		break;
		// Stock
		case 'stock_virtual':
			print '<td class="liste_titre">&nbsp;</td>';
		break;
		// To batch
		case 'p.tobatch':
			print '<td class="liste_titre center">';
			$statutarray = array(
				'-1' => '',
				'0' => $langs->trans("ProductStatusNotOnBatchShort"),
				'1' => $langs->trans("ProductStatusOnBatchShort"),
				'2' => $langs->trans("ProductStatusOnSerialShort")
			);
			print $form->selectarray('search_tobatch', $statutarray, $search_tobatch);
			print '</td>';
		break;
		// Customs code
		case 'p.customcode':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_customscode" value="'.dol_escape_htmltag($search_customscode).'"></td>';
		break;
		// Country
		case 'p.fk_country':
			print '<td class="liste_titre center">';
			print $form->select_country($search_country, 'search_country', '', 0, 'maxwidth125');
			print '</td>';
		break;
		// State
		case 'p.fk_state':
			print '<td class="liste_titre center">';
			print $formcompany->select_state((int) $search_state, $search_country, 'state_id', 'maxwidth200onsmartphone  minwidth300', 1);
			print '</td>';
		break;
		// Accountancy code sell
		case $alias_product_perentity . '.accountancy_code_sell':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_sell" value="'.dol_escape_htmltag($search_accountancy_code_sell).'"></td>';
		break;
		case $alias_product_perentity . '.accountancy_code_sell_intra':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_sell_intra" value="'.dol_escape_htmltag($search_accountancy_code_sell_intra).'"></td>';
		break;
		case $alias_product_perentity . '.accountancy_code_sell_export':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_sell_export" value="'.dol_escape_htmltag($search_accountancy_code_sell_export).'"></td>';
		break;
		// Accountancy code buy
		case $alias_product_perentity . '.accountancy_code_buy':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_buy" value="'.dol_escape_htmltag($search_accountancy_code_buy).'"></td>';
		break;
		case $alias_product_perentity . '.accountancy_code_buy_intra':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_buy_intra" value="'.dol_escape_htmltag($search_accountancy_code_buy_intra).'"></td>';
		break;
		case $alias_product_perentity . '.accountancy_code_buy_export':
			print '<td class="liste_titre"><input class="flat maxwidth75" type="text" name="search_accountancy_code_buy_export" value="'.dol_escape_htmltag($search_accountancy_code_buy_export).'"></td>';
		break;
		// Date creation
		case 'p.datec':
			print '<td class="liste_titre center nowraponall">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_start ? $search_date_creation_start : -1, 'search_date_creation_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_end ? $search_date_creation_end : -1, 'search_date_creation_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
		break;
		// Date modification
		case 'p.tms':
			print '<td class="liste_titre center nowraponall">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_start ? $search_date_modif_start : -1, 'search_date_modif_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_end ? $search_date_modif_end : -1, 'search_date_modif_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
		break;
		case 'p.import_key':
			print '<td class="liste_titre center">';
			print '<input class="flat maxwidth75" type="text" name="search_import_key" value="'.dol_escape_htmltag($search_import_key).'">';
			print '</td>';
		break;
		case 'p.tosell':
			print '<td class="liste_titre center parentonrightofpage">';
			print $form->selectarray('search_tosell', array('0' => $langs->trans('ProductStatusNotOnSellShort'), '1' => $langs->trans('ProductStatusOnSellShort')), $search_tosell, 1, 0, 0, '', 0, 0, 0, '', 'search_status width100 onrightofpage');
			print '</td>';
		break;
		case 'p.tobuy':
			print '<td class="liste_titre center parentonrightofpage">';
			print $form->selectarray('search_tobuy', array('0' => $langs->trans('ProductStatusNotOnBuyShort'), '1' => $langs->trans('ProductStatusOnBuyShort')), $search_tobuy, 1, 0, 0, '', 0, 0, 0, '', 'search_status width100 onrightofpage');
			print '</td>';
		break;
	}
}

// Fields from hook
$parameters = array('arrayfields' => $arrayfields);
$reshook = $hookmanager->executeHooks('printFieldListOption', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
// Action column
if (!$conf->main_checkbox_left_column) {
	print '<td class="liste_titre center maxwidthsearch">';
	$searchpicto = $form->showFilterButtons();
	print $searchpicto;
	print '</td>';
}
print '</tr>'."\n";

$totalarray = array();
$totalarray['nbfield'] = 0;

// Fields title label
// --------------------------------------------------------------------
print '<tr class="liste_titre">';
// Action column
if ($conf->main_checkbox_left_column) {
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
	$totalarray['nbfield']++;
}
// Fields and extrafields with position ordered by user setup (fields of hooks are output after)
foreach ($arrayfields as $key => $val) {
	if (empty($val['checked'])) {
		continue;
	}
	// Extra fields
	$regkey = array();
	if (preg_match('/^ef\.(.+)$/', $key, $regkey)) {
		$extrafieldsonlykey = $regkey[1];
		include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_title.tpl.php';
		$extrafieldsonlykey = '';
		continue;
	}
	// Multiprices
	$regkey = array();
	if (preg_match('/^p\.sellprice(\d+)$/', $key, $regkey)) {
		print_liste_field_titre($val['label'], $_SERVER["PHP_SELF"], "", "", $param, '', $sortfield, $sortorder, 'right ');
		$totalarray['nbfield']++;
		continue;
	}
	switch ($key) {
		case 'p.rowid':
			print_liste_field_titre($arrayfields['p.rowid']['label'], $_SERVER["PHP_SELF"], "p.rowid", "", $param, "", $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.ref':
			print_liste_field_titre($arrayfields['p.ref']['label'], $_SERVER["PHP_SELF"], "p.ref", "", $param, ' data-key="ref"', $sortfield, $sortorder, ' ');
			$totalarray['nbfield']++;
		break;
		case 'p.ref_ext':
			print_liste_field_titre($arrayfields['p.ref_ext']['label'], $_SERVER["PHP_SELF"], "p.ref_ext", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'pfp.ref_fourn':
			print_liste_field_titre($arrayfields['pfp.ref_fourn']['label'], $_SERVER["PHP_SELF"], "pfp.ref_fourn", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'thumbnail':
			print_liste_field_titre($arrayfields['thumbnail']['label'], $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.label':
			print_liste_field_titre($arrayfields['p.label']['label'], $_SERVER["PHP_SELF"], "p.label", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.fk_product_type':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['p.fk_product_type']['label'], $_SERVER["PHP_SELF"], "p.fk_product_type", "", $param, "", $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.description':
			print_liste_field_titre($arrayfields['p.description']['label'], $_SERVER["PHP_SELF"], "p.description", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.barcode':
			print_liste_field_titre($arrayfields['p.barcode']['label'], $_SERVER["PHP_SELF"], "p.barcode", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.duration':
			print_liste_field_titre($arrayfields['p.duration']['label'], $_SERVER["PHP_SELF"], "p.duration", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'pac.fk_product_parent':
			print_liste_field_titre($arrayfields['pac.fk_product_parent']['label'], $_SERVER["PHP_SELF"], "pac.fk_product_parent", "", $param, '', $sortfield, $sortorder, '', empty($arrayfields['pac.fk_product_parent']['help']) ? '' : $arrayfields['pac.fk_product_parent']['help']);
			$totalarray['nbfield']++;
		break;
		case 'p.finished':
			print_liste_field_titre($arrayfields['p.finished']['label'], $_SERVER["PHP_SELF"], "p.finished", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.weight':
			print_liste_field_titre($arrayfields['p.weight']['label'], $_SERVER['PHP_SELF'], 'p.weight', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.weight_units':
			print_liste_field_titre($arrayfields['p.weight_units']['label'], $_SERVER['PHP_SELF'], 'p.weight_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.length':
			print_liste_field_titre($arrayfields['p.length']['label'], $_SERVER['PHP_SELF'], 'p.length', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.length_units':
			print_liste_field_titre($arrayfields['p.length_units']['label'], $_SERVER['PHP_SELF'], 'p.length_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.width':
			print_liste_field_titre($arrayfields['p.width']['label'], $_SERVER['PHP_SELF'], 'p.width', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.width_units':
			print_liste_field_titre($arrayfields['p.width_units']['label'], $_SERVER['PHP_SELF'], 'p.width_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.height':
			print_liste_field_titre($arrayfields['p.height']['label'], $_SERVER['PHP_SELF'], 'p.height', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.height_units':
			print_liste_field_titre($arrayfields['p.height_units']['label'], $_SERVER['PHP_SELF'], 'p.height_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.surface':
			print_liste_field_titre($arrayfields['p.surface']['label'], $_SERVER['PHP_SELF'], "p.surface", '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.surface_units':
			print_liste_field_titre($arrayfields['p.surface_units']['label'], $_SERVER['PHP_SELF'], 'p.surface_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.volume':
			print_liste_field_titre($arrayfields['p.volume']['label'], $_SERVER['PHP_SELF'], 'p.volume', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.volume_units':
			print_liste_field_titre($arrayfields['p.volume_units']['label'], $_SERVER['PHP_SELF'], 'p.volume_units', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'cu.label':
			print_liste_field_titre($arrayfields['cu.label']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.fk_default_workstation':
			print_liste_field_titre($arrayfields['p.fk_default_workstation']['label'], $_SERVER['PHP_SELF'], 'ws.ref', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.note_public':
			print_liste_field_titre($arrayfields['p.note_public']['label'], $_SERVER["PHP_SELF"], "p.note_public", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
		break;
		case 'p.note_private':
			print_liste_field_titre($arrayfields['p.note_private']['label'], $_SERVER["PHP_SELF"], "p.note", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
		break;
		case 'p.sellprice':
			print_liste_field_titre($arrayfields['p.sellprice']['label'], $_SERVER["PHP_SELF"], "", "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;


		case 'p.minbuyprice':
			print_liste_field_titre($arrayfields['p.minbuyprice']['label'], $_SERVER["PHP_SELF"], ($cansortfilterminbuyprice ? 'pfpmin.minbuyprice' : ''), "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.numbuyprice':
			print_liste_field_titre($arrayfields['p.numbuyprice']['label'], $_SERVER["PHP_SELF"], ($usercanreadsupplierpricesinlist ? 'pfpnum.numbuyprice' : ''), "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.tva_tx':
			print_liste_field_titre($arrayfields['p.tva_tx']['label'], $_SERVER["PHP_SELF"], 'p.tva_tx', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.pmp':
			print_liste_field_titre($arrayfields['p.pmp']['label'], $_SERVER["PHP_SELF"], ($usercanreadsupplierpricesinlist ? 'p.pmp' : ''), "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.cost_price':
			print_liste_field_titre($arrayfields['p.cost_price']['label'], $_SERVER["PHP_SELF"], ($usercanreadsupplierpricesinlist ? 'p.cost_price' : ''), "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.seuil_stock_alerte':
			print_liste_field_titre($arrayfields['p.seuil_stock_alerte']['label'], $_SERVER["PHP_SELF"], "p.seuil_stock_alerte", "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.stockable_product':
			print_liste_field_titre($arrayfields['p.stockable_product']['label'], $_SERVER['PHP_SELF'], 'p.stockable_product', '', $param, '', $sortfield, $sortorder, 'center ');
		break;
		case 'p.desiredstock':
			print_liste_field_titre($arrayfields['p.desiredstock']['label'], $_SERVER["PHP_SELF"], "p.desiredstock", "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'p.stock':
			print_liste_field_titre($arrayfields['p.stock']['label'], $_SERVER["PHP_SELF"], "p.stock", "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
		break;
		case 'stock_virtual':
			print_liste_field_titre($arrayfields['stock_virtual']['label'], $_SERVER["PHP_SELF"], "", "", $param, '', $sortfield, $sortorder, 'right ', 'VirtualStockDesc');
			$totalarray['nbfield']++;
		break;
		case 'p.tobatch':
			print_liste_field_titre($arrayfields['p.tobatch']['label'], $_SERVER["PHP_SELF"], "p.tobatch", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.customcode':
			print_liste_field_titre($arrayfields['p.customcode']['label'], $_SERVER["PHP_SELF"], "p.customcode", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.fk_country':
			print_liste_field_titre($arrayfields['p.fk_country']['label'], $_SERVER["PHP_SELF"], "p.fk_country", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.fk_state':
			print_liste_field_titre($arrayfields['p.fk_state']['label'], $_SERVER["PHP_SELF"], "p.fk_state", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_sell':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_sell']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_sell", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_sell_intra':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_sell_intra']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_sell_intra", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_sell_export':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_sell_export']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_sell_export", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_buy':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_buy']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_buy", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_buy_intra':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_buy_intra']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_buy_intra", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case $alias_product_perentity . '.accountancy_code_buy_export':
			print_liste_field_titre($arrayfields[$alias_product_perentity . '.accountancy_code_buy_export']['label'], $_SERVER["PHP_SELF"], $alias_product_perentity . ".accountancy_code_buy_export", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
		break;
		case 'p.datec':
			print_liste_field_titre($arrayfields['p.datec']['label'], $_SERVER["PHP_SELF"], "p.datec", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
		break;
		case 'p.tms':
			print_liste_field_titre($arrayfields['p.tms']['label'], $_SERVER["PHP_SELF"], "p.tms", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
		break;
		case 'p.import_key':
			print_liste_field_titre($arrayfields['p.import_key']['label'], $_SERVER["PHP_SELF"], "p.import_key", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.tosell':
			print_liste_field_titre($arrayfields['p.tosell']['label'], $_SERVER["PHP_SELF"], "p.tosell", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
		case 'p.tobuy':
			print_liste_field_titre($arrayfields['p.tobuy']['label'], $_SERVER["PHP_SELF"], "p.tobuy", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
		break;
	}
}

// Hook fields
$parameters = array('arrayfields' => $arrayfields, 'param' => $param, 'sortfield' => $sortfield, 'sortorder' => $sortorder, 'totalarray' => &$totalarray);
$reshook = $hookmanager->executeHooks('printFieldListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
// Action column
if (!$conf->main_checkbox_left_column) {
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
	$totalarray['nbfield']++;
}
print '</tr>'."\n";


// Loop on record
// --------------------------------------------------------------------
$i = 0;
$savnbfield = $totalarray['nbfield'];
$totalarray = array();
$totalarray['nbfield'] = 0;
$imaxinloop = ($limit ? min($num, $limit) : $num);
$showcountrylabelinlist = getDolGlobalInt('MAIN_DISPLAY_COUNTRY_LABEL_IN_LIST');	// Hidden option to show country label instead of flag
$stockisvisible = ($mode == 'kanban' || !empty($arrayfields['p.stock']['checked']) || !empty($arrayfields['stock_virtual']['checked']));

// Fetch the records of the page first, so data of all products of the page can be loaded with 1 request instead of 1 request per line
$arrayofrecords = array();
$arrayofproductids = array();
while (count($arrayofrecords) < $imaxinloop && ($tmpobj = $db->fetch_object($resql))) {
	$arrayofrecords[] = $tmpobj;
	$arrayofproductids[] = (int) $tmpobj->rowid;
}

// Load the last price of each price level for all products of the page, only if a price level column is shown
$productpricescache = array();
if (getDolGlobalString('PRODUIT_MULTIPRICES') && !empty($arrayofproductids)) {
	$pricelevelisvisible = false;
	foreach ($arraypricelevel as $key => $value) {
		if (!empty($arrayfields['p.sellprice'.$key]['checked'])) {
			$pricelevelisvisible = true;
			break;
		}
	}
	if ($pricelevelisvisible) {
		// Records are sorted from the most recent, so the first record found for a product and a price level is the current price
		$sqlp = "SELECT p.rowid, p.fk_product, p.price, p.price_ttc, p.price_level, p.date_price, p.price_base_type";
		$sqlp .= " FROM ".MAIN_DB_PREFIX."product_price as p";
		$sqlp .= " WHERE p.fk_product IN (".$db->sanitize(implode(',', $arrayofproductids)).")";
		$sqlp .= " ORDER BY p.date_price DESC, p.rowid DESC, p.price_level ASC";
		$resultp = $db->query($sqlp);
		if ($resultp) {
			while ($objp = $db->fetch_object($resultp)) {
				if (empty($productpricescache[$objp->fk_product][$objp->price_level])) {
					$productpricescache[$objp->fk_product][$objp->price_level]['price'] = $objp->price;
					$productpricescache[$objp->fk_product][$objp->price_level]['price_ttc'] = $objp->price_ttc;
					$productpricescache[$objp->fk_product][$objp->price_level]['price_base_type'] = $objp->price_base_type;
				}
			}
			$db->free($resultp);
		} else {
			dol_print_error($db);
		}
	}
}
'@phan-var-force array<int,array<int,array{price:string,price_ttc:string,price_base_type:string}>> $productpricescache';

while ($i < $imaxinloop) {
	$obj = (isset($arrayofrecords[$i]) ? $arrayofrecords[$i] : null);
	if (empty($obj)) {
		break; // Should not happen
	}

	// Multilangs
	if (getDolGlobalInt('MAIN_MULTILANGS')) {  // If multilang is enabled
		// Translated label is retrieved by the main request with the join on product_lang
		if (!empty($obj->label_translated)) {
			$obj->label = $obj->label_translated;
		}
	}

	$parameters = array('staticdata' => $obj);
	// Note that $action and $object may have been modified by hook
	// do product_static fetch in hook if wanted or anything else
	$reshook = $hookmanager->executeHooks('loadStaticObject', $parameters, $product_static, $action);
	if (empty($reshook)) {
		$product_static->id = $obj->rowid;
		$product_static->ref = $obj->ref;
		$product_static->ref_ext = $obj->ref_ext;
		$product_static->description = $obj->description;
		$product_static->ref_fourn = empty($obj->ref_supplier) ? '' : $obj->ref_supplier; // deprecated
		$product_static->ref_supplier = empty($obj->ref_supplier) ? '' : $obj->ref_supplier;
		$product_static->label = $obj->label;
		$product_static->barcode = $obj->barcode;
		$product_static->finished = $obj->finished;
		$product_static->type = $obj->fk_product_type;
		$product_static->status_buy = $obj->tobuy;
		$product_static->status = $obj->tosell;
		$product_static->status_batch = $obj->tobatch;
		$product_static->entity = $obj->entity;
		$product_static->pmp = $obj->pmp;
		$product_static->accountancy_code_sell = $obj->accountancy_code_sell;
		$product_static->accountancy_code_sell_export = $obj->accountancy_code_sell_export;
		$product_static->accountancy_code_sell_intra = $obj->accountancy_code_sell_intra;
		$product_static->accountancy_code_buy = $obj->accountancy_code_buy;
		$product_static->accountancy_code_buy_intra = $obj->accountancy_code_buy_intra;
		$product_static->accountancy_code_buy_export = $obj->accountancy_code_buy_export;
		$product_static->length = $obj->length;
		$product_static->length_units = $obj->length_units;
		$product_static->width = $obj->width;
		$product_static->width_units = $obj->width_units;
		$product_static->height = $obj->height;
		$product_static->height_units = $obj->height_units;
		$product_static->weight = $obj->weight;
		$product_static->weight_units = $obj->weight_units;
		$product_static->volume = $obj->volume;
		$product_static->volume_units = $obj->volume_units;
		$product_static->surface = $obj->surface;
		$product_static->surface_units = $obj->surface_units;
		$product_static->stockable_product = $obj->stockable_product;
		$product_static->note_public = $obj->note_public;
		$product_static->note_private = $obj->note_private;
		if (getDolGlobalString('PRODUCT_USE_UNITS')) {
			$product_static->fk_unit = $obj->fk_unit;
		}
		$product_static->import_key = $obj->import_key;

		// STOCK_DISABLE_OPTIM_LOAD can be set to force load_stock whatever is permissions on stock or visible columns.
		if ((isModEnabled('stock') && $user->hasRight('stock', 'lire') && $search_type != 1 && $stockisvisible) || getDolGlobalString('STOCK_DISABLE_OPTIM_LOAD')) {	// To optimize call of load_stock
			if ($product_static->type != 1 || getDolGlobalString('STOCK_SUPPORTS_SERVICES')) {    // Not a service
				$option = 'nobatch';
				if (empty($arrayfields['stock_virtual']['checked'])) {
					$option .= ',novirtual';
				}
				$product_static->load_stock($option); // Load stock_reel + stock_warehouse. This can also call load_virtual_stock()
			}
		}
	}

	$product_static->price = $obj->price;
	$product_static->price_ttc = $obj->price_ttc; // Allows to use price_ttc in calculated extra fields (ex : price per kilo)

	$object = $product_static;

	$usercancreadprice = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('product', 'product_advance', 'read_prices') : $user->hasRight('product', 'lire');
	$usercancreadsupplierprice = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('product', 'product_advance', 'read_supplier_prices') : $user->hasRight('product', 'lire');
	if ($product_static->isService()) {
		$usercancreadprice = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('service', 'service_advance', 'read_prices') : $user->hasRight('service', 'lire');
		$usercancreadsupplierprice = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('service', 'service_advance', 'read_supplier_prices') : $user->hasRight('service', 'lire');
	}

	if ($mode == 'kanban') {
		if ($i == 0) {
			print '<tr class="trkanban"><td colspan="'.$savnbfield.'">';
			print '<div class="box-flex-container kanban">';
		}

		// Output Kanban
		$selected = -1;
		if ($massactionbutton || $massaction) { // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
			$selected = 0;
			if (in_array($object->id, $arrayofselected)) {
				$selected = 1;
			}
		}
		print $object->getKanbanView('', array('selected' => $selected));
		if ($i == ($imaxinloop - 1)) {
			print '</div>';
			print '</td></tr>';
		}
	} else {
		// Show line of result
		$j = 0;
		print '<tr data-rowid="'.$object->id.'" class="oddeven row-with-select">';

		// Action column
		if ($conf->main_checkbox_left_column) {
			print '<td class="nowrap center">';
			if ($massactionbutton || $massaction) {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
				$selected = 0;
				if (in_array($object->id, $arrayofselected)) {
					$selected = 1;
				}
				print '<input id="cb'.$object->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->rowid.'"'.($selected ? ' checked="checked"' : '').'>';
			}
			print '</td>';
			if (!$i) {
				$totalarray['nbfield']++;
			}
		}
		// Fields and extrafields with position ordered by user setup (fields of hooks are output after)
		foreach ($arrayfields as $key => $val) {
			if (empty($val['checked'])) {
				continue;
			}
			// Extra fields
			$regkey = array();
			if (preg_match('/^ef\.(.+)$/', $key, $regkey)) {
				$extrafieldsonlykey = $regkey[1];
				include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_print_fields.tpl.php';
				$extrafieldsonlykey = '';
				continue;
			}
			// Multiprices
			$regkey = array();
			if (preg_match('/^p\.sellprice(\d+)$/', $key, $regkey)) {
				// Multiprices (prices of all products of the page were loaded into $productpricescache before the loop)
				print '<td class="right nowraponall">';
				if ($product_static->status && $usercancreadprice && !empty($productpricescache[$obj->rowid]) && isset($productpricescache[$obj->rowid][(int) $regkey[1]]['price_base_type'])) {
					if ($productpricescache[$obj->rowid][(int) $regkey[1]]['price_base_type'] == 'TTC') {
						print '<span class="amount">'.price($productpricescache[$obj->rowid][(int) $regkey[1]]['price_ttc']).' '.$langs->trans("TTC").'</span>';
					} else {
						print '<span class="amount">'.price($productpricescache[$obj->rowid][(int) $regkey[1]]['price']).' '.$langs->trans("HT").'</span>';
					}
				}
				print '</td>';
				if (!$i) {
					$totalarray['nbfield']++;
				}
				continue;
			}
			switch ($key) {
				// Rowid
				case 'p.rowid':
					print '<td class="center nowraponall">';
					print $product_static->id;
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Ref
				case 'p.ref':
					print '<td class="tdlineheightsmall" data-key="ref">';
					print '<div class="tdoverflowmax250 inline-block lineheightsmall">';
					print $product_static->getNomUrl(1, '', 0, -1, 0, '', 0, ' - ', 1);
					if (empty($arrayfields['p.label']['checked'])) {
						print '<br><span class="spantitle">'.dolPrintHTML($product_static->label).'</span>';
					}
					print '</div>';
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Ref ext
				case 'p.ref_ext':
					print '<td class="tdoverflowmax250" title="'.dolPrintHTMLForAttribute($product_static->ref_ext).'">';
					print dolPrintHTML($product_static->ref_ext);
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Ref supplier
				case 'pfp.ref_fourn':
					print '<td class="tdoverflowmax200">';
					print $product_static->getNomUrl(1);
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Thumbnail
				case 'thumbnail':
					$product_thumbnail_html = '';
					if (!empty($product_static->entity)) {
						$product_thumbnail = $product_static->show_photos('product', $conf->product->multidir_output[$product_static->entity ?? $conf->entity], 1, 1, 0, 0, 0, 80);
						if ($product_static->nbphoto > 0) {
							$product_thumbnail_html = $product_thumbnail;
						}
					}

					print '<td class="center">' . $product_thumbnail_html . '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Label
				case 'p.label':
					print '<td class="tdoverflowmax250" title="'.dolPrintHTMLForAttribute($product_static->label).'">';
					print '<span class="spantitle">';
					print dolPrintHTML($product_static->label);
					print '</span>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Type
				case 'p.fk_product_type':
					print '<td class="center">';
					$s = '';
					if ($product_static->type == 0) {
						$s .= img_picto($langs->trans("Product"), 'product', 'class="paddingleftonly paddingrightonly colorgrey"');
					} else {
						$s .= img_picto($langs->trans("Service"), 'service', 'class="paddingleftonly paddingrightonly colorgrey"');
					}
					print $s;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Description
				case 'p.description':
					print '<td class="left">';
					// Since description can be very large (several pages of HTML-
					// code) we limit to the first two rows
					print '<div class="twolinesmax-normallineheight minwidth200onall maxwidth300 classfortooltip" title="'.dolPrintHTMLForAttribute(dolGetFirstLineOfText($product_static->description, 25)).'">';
					print dolGetFirstLineOfText($product_static->description, 2);
					print '</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Barcode
				case 'p.barcode':
					print '<td class="tdoverflowmax125" title="'.dol_escape_htmltag($product_static->barcode).'">'.dol_escape_htmltag($product_static->barcode).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Duration
				case 'p.duration':
					print '<td class="center nowraponall">';

					if (preg_match('/([^a-z]+)[a-z]$/i', $obj->duration)) {
						$duration_value = substr($obj->duration, 0, dol_strlen($obj->duration) - 1);
						$duration_unit = substr($obj->duration, -1);

						if ((float) $duration_value > 1) {
							$dur = array("i" => $langs->trans("Minutes"), "h" => $langs->trans("Hours"), "d" => $langs->trans("Days"), "w" => $langs->trans("Weeks"), "m" => $langs->trans("Months"), "y" => $langs->trans("Years"));
						} elseif ((float) $duration_value > 0) {
							$dur = array("i" => $langs->trans("Minute"), "h" => $langs->trans("Hour"), "d" => $langs->trans("Day"), "w" => $langs->trans("Week"), "m" => $langs->trans("Month"), "y" => $langs->trans("Year"));
						}
						print $duration_value;
						print((!empty($duration_unit) && isset($dur[$duration_unit]) && $duration_value != '') ? ' '.$langs->trans($dur[$duration_unit]) : '');
					} elseif (!preg_match('/^[a-z]$/i', $obj->duration)) {		// If duration is a simple char (like 's' of 'm'), we do not show value
						print $obj->duration;
					}

					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				case 'pac.fk_product_parent':
					print '<td class="nowraponall">';
					if ($obj->fk_product_parent > 0) {
						if (!empty($conf->cache['product'][$obj->fk_product_parent])) {
							$product_parent_static = $conf->cache['product'][$obj->fk_product_parent];
						} else {
							$product_parent_static = new Product($db);
							$product_parent_static->fetch($obj->fk_product_parent);
							$conf->cache['product'][$obj->fk_product_parent] = $product_parent_static;
						}
						print $product_parent_static->getNomUrl(1);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Finished
				case 'p.finished':
					print '<td class="center">';
					print $product_static->getLibFinished();
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Weight
				case 'p.weight':
					print '<td class="center">';
					print $product_static->weight;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Weight units
				case 'p.weight_units':
					print '<td class="center">';
					if ($product_static->weight != '') {
						print measuringUnitString(0, 'weight', $product_static->weight_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Length
				case 'p.length':
					print '<td class="center">';
					print $product_static->length;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Length units
				case 'p.length_units':
					print '<td class="center">';
					if ($product_static->length != '') {
						print measuringUnitString(0, 'size', $product_static->length_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Width
				case 'p.width':
					print '<td align="center">';
					print $product_static->width;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Width units
				case 'p.width_units':
					print '<td class="center">';
					if ($product_static->width != '') {
						print measuringUnitString(0, 'size', $product_static->width_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Height
				case 'p.height':
					print '<td align="center">';
					print $product_static->height;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Height units
				case 'p.height_units':
					print '<td class="center">';
					if ($product_static->height != '') {
						print measuringUnitString(0, 'size', $product_static->height_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Surface
				case 'p.surface':
					print '<td class="center">';
					print $product_static->surface;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Surface units
				case 'p.surface_units':
					print '<td class="center">';
					if ($product_static->surface != '') {
						print measuringUnitString(0, 'surface', $product_static->surface_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Volume
				case 'p.volume':
					print '<td class="center">';
					print $product_static->volume;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Volume units
				case 'p.volume_units':
					print '<td class="center">';
					if ($product_static->volume != '') {
						print measuringUnitString(0, 'volume', $product_static->volume_units);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Unit
				case 'cu.label':
					print '<td align="center">';
					if (!empty($obj->cu_label)) {
						print $langs->trans($obj->cu_label);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Default Workstation
				case 'p.fk_default_workstation':
					print '<td align="left">';
					if (isModEnabled('workstation') && !empty($obj->fk_default_workstation) && $workstation_static !== null) {
						$workstation_static->id = $obj->fk_default_workstation;
						$workstation_static->ref = $obj->ref_workstation;
						$workstation_static->status = $obj->status_workstation;

						print $workstation_static->getNomUrl(1);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Note public
				case 'p.note_public':
					print '<td class="flat maxwidth250imp">';
					print '<div class="small lineheightsmall twolinesmax-normallineheight">'.dolPrintHTML(dolGetFirstLineOfText($obj->note_public, 5)).'</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Note private
				case 'p.note_private':
					print '<td class="flat maxwidth250imp">';
					print '<div class="small lineheightsmall twolinesmax-normallineheight">'.dolPrintHTML(dolGetFirstLineOfText($obj->note_private, 5)).'</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Sell price
				case 'p.sellprice':
					print '<td class="right nowraponall">';
					if ($product_static->status && $usercancreadprice) {
						if ($obj->price_base_type == 'TTC') {
							print '<span class="amount">'.price($obj->price_ttc).' '.$langs->trans("TTC").'</span>';
						} else {
							print '<span class="amount">'.price($obj->price).' '.$langs->trans("HT").'</span>';
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;


				// Better buy price
				case 'p.minbuyprice':
					print  '<td class="right nowraponall">';
					if ($product_static->status_buy && $obj->bestpurchaseprice != '' && $usercancreadsupplierprice) {
						if ($product_fourn->find_min_price_product_fournisseur($obj->rowid) > 0) {
							if ($product_fourn->product_fourn_price_id > 0) {
								if ((isModEnabled("fournisseur") && $user->hasRight('fournisseur', 'lire') && !getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD')) || (isModEnabled("supplier_order") && $user->hasRight('supplier_order', 'lire')) || (isModEnabled("supplier_invoice") && $user->hasRight('supplier_invoice', 'lire'))) {
									$htmltext = $product_fourn->display_price_product_fournisseur(1, 1, 0, 1);
									print '<span class="amount">'.$form->textwithpicto(price($product_fourn->fourn_unitprice * (1 - $product_fourn->fourn_remise_percent / 100) - $product_fourn->fourn_remise).' '.$langs->trans("HT"), $htmltext).'</span>';
								} else {
									print '<span class="amount">'.price($product_fourn->fourn_unitprice).' '.$langs->trans("HT").'</span>';
								}
							}
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Number of buy prices - Vendor prices
				case 'p.numbuyprice':
					print  '<td class="right">';
					if ($product_static->status_buy && $usercancreadsupplierprice) {
						if (count($productFournList = $product_fourn->list_product_fournisseur_price($obj->rowid)) > 0) {
							$htmltext = $product_fourn->display_price_product_fournisseur(1, 1, 0, 1, $productFournList);
							print $form->textwithpicto((string) count($productFournList), $htmltext);
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// VAT or Sell Tax Rate
				case 'p.tva_tx':
					print '<td class="right">';
					print vatrate($obj->tva_tx, true);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// WAP
				case 'p.pmp':
					print '<td class="nowrap right">';
					if ($usercancreadsupplierprice) {
						print '<span class="amount">'.price($product_static->pmp, 1, $langs)."</span>";
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Cost price
				case 'p.cost_price':
					print '<td class="nowrap right">';
					//print $obj->cost_price;
					if ($usercancreadsupplierprice) {
						print '<span class="amount">'.price($obj->cost_price).' '.$langs->trans("HT").'</span>';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Limit alert
				case 'p.seuil_stock_alerte':
					print '<td class="right">';
					if ($product_static->type != 1) {
						print $obj->seuil_stock_alerte;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// not managed in stock
				case 'p.stockable_product':
					print '<td class="nowrap center">';
					print ($product_static->stockable_product == '1') ? $langs->trans('Yes') : $langs->trans('No');
					print '</td>';
				break;

				// Desired stock
				case 'p.desiredstock':
					print '<td class="right">';
					if ($product_static->type != 1) {
						print $obj->desiredstock;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Stock real
				case 'p.stock':
					print '<td class="right">';
					if ($product_static->type != 1) {
						if ($obj->seuil_stock_alerte != '' && $product_static->stock_reel < (float) $obj->seuil_stock_alerte) {
							print img_warning($langs->trans("StockLowerThanLimit", $obj->seuil_stock_alerte)).' ';
						}
						/* why ? if ($usercancreadprice) { */
						if ($product_static->stock_reel < 0) {
							print '<span class="warning">';
						}
							print price(price2num($product_static->stock_reel, 'MS'), 0, $langs, 1, 0);
						if ($product_static->stock_reel < 0) {
							print '</span>';
						}
						/* } */
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Stock virtual
				case 'stock_virtual':
					print '<td class="right">';
					if ($product_static->type != 1) {
						if ($obj->seuil_stock_alerte != '' && $product_static->stock_theorique < (float) $obj->seuil_stock_alerte) {
							print img_warning($langs->trans("StockLowerThanLimit", $obj->seuil_stock_alerte)).' ';
						}
						/* why ? if ($usercancreadprice) { */
						if ($product_static->stock_theorique < 0) {
							print '<span class="warning">';
						}
							print price(price2num($product_static->stock_theorique, 'MS'), 0, $langs, 1, 0);
						if ($product_static->stock_theorique < 0) {
							print '</span>';
						}
						/* } */
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Lot/Serial
				case 'p.tobatch':
					print '<td class="center">';
					print $product_static->getLibStatut(1, 2);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Custom's code
				case 'p.customcode':
					print '<td>'.dol_escape_htmltag($obj->customcode).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Country
				case 'p.fk_country':
					print '<td class="center">';
					if (!isset($conf->cache['country'][(int) $obj->fk_country])) {	// Cache to avoid a request per line
						$conf->cache['country'][(int) $obj->fk_country] = getCountry($obj->fk_country, 'all', $db);
					}
					$tmparray = $conf->cache['country'][(int) $obj->fk_country];
					if (!empty($tmparray['code']) && !$showcountrylabelinlist) {
						print picto_from_langcode($tmparray['code'], 'title="'.dolPrintHTMLForAttribute($tmparray['label']).'"', 1);
					} else {
						print dolPrintHTML($tmparray['label']);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// State
				case 'p.fk_state':
					print '<td>';
					if (!empty($obj->fk_state)) {
						print  getState($obj->fk_state, '0', $db);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Accountancy code sell
				case $alias_product_perentity . '.accountancy_code_sell':
					print '<td>'.length_accountg($product_static->accountancy_code_sell).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				case $alias_product_perentity . '.accountancy_code_sell_intra':
					print '<td>'.length_accountg($product_static->accountancy_code_sell_intra).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				case $alias_product_perentity . '.accountancy_code_sell_export':
					print '<td>'.length_accountg($product_static->accountancy_code_sell_export).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Accountancy code buy
				case $alias_product_perentity . '.accountancy_code_buy':
					print '<td>'.length_accountg($product_static->accountancy_code_buy).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				case $alias_product_perentity . '.accountancy_code_buy_intra':
					print '<td>'.length_accountg($product_static->accountancy_code_buy_intra).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				case $alias_product_perentity . '.accountancy_code_buy_export':
					print '<td>'.length_accountg($product_static->accountancy_code_buy_export).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Date creation
				case 'p.datec':
					print '<td class="center nowraponall celldateheight">';
					print dolPrintDates($db->jdate($obj->date_creation));
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Date modification
				case 'p.tms':
					print '<td class="center nowraponall celldateheight">';
					print dolPrintDates($db->jdate($obj->date_modification));
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Import ID
				case 'p.import_key':
					print '<td class="center nowrap">';
					print dol_escape_htmltag((string) $product_static->import_key);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;

				// Status (to sell)
				case 'p.tosell':
					print '<td class="center nowrap">';
					if (!empty($conf->use_javascript_ajax) && $user->hasRight("produit", "creer") && getDolGlobalString('MAIN_DIRECT_STATUS_UPDATE')) {
						print ajax_object_onoff($product_static, 'status', 'status', 'ProductStatusOnSell', 'ProductStatusNotOnSell');
					} else {
						print $product_static->LibStatut($product_static->status, 5, 0);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
				// Status (to buy)
				case 'p.tobuy':
					print '<td class="center nowrap">';
					if (!empty($conf->use_javascript_ajax) && $user->hasRight("produit", "creer") && getDolGlobalString('MAIN_DIRECT_STATUS_UPDATE')) {
						print ajax_object_onoff($product_static, 'status_buy', 'status_buy', 'ProductStatusOnBuy', 'ProductStatusNotOnBuy');
					} else {
						print $product_static->LibStatut($product_static->status_buy, 5, 1);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
				break;
			}
		}

		// Fields from hook
		$parameters = array('arrayfields' => $arrayfields, 'obj' => $obj, 'i' => $i, 'totalarray' => &$totalarray);
		$reshook = $hookmanager->executeHooks('printFieldListValue', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		print $hookmanager->resPrint;
		// Action column
		if (!$conf->main_checkbox_left_column) {
			print '<td class="nowrap center">';
			if ($massactionbutton || $massaction) {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
				$selected = 0;
				if (in_array($object->id, $arrayofselected)) {
					$selected = 1;
				}
				print '<input id="cb'.$object->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->rowid.'"'.($selected ? ' checked="checked"' : '').'>';
			}
			print '</td>';
			if (!$i) {
				$totalarray['nbfield']++;
			}
		}

		print '</tr>'."\n";
	}

	$i++;
}

// If no record found
if ($num == 0) {
	$colspan = 1;
	foreach ($arrayfields as $key => $val) {
		if (!empty($val['checked'])) {
			$colspan++;
		}
	}
	print '<tr><td colspan="'.$colspan.'"><span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span></td></tr>';
}

$db->free($resql);

print '</table>'."\n";
print '</div>'."\n";

print '</form>'."\n";


$hidegeneratedfilelistifempty = 1;
if ($massaction == 'builddoc' || $action == 'remove_file' || $show_files) {
	$hidegeneratedfilelistifempty = 0;
}

// Show list of available documents
$urlsource = $_SERVER['PHP_SELF'].'?sortfield='.$sortfield.'&sortorder='.$sortorder;
$urlsource .= str_replace('&amp;', '&', $param);

$filedir = $diroutputmassaction;
$genallowed = $user->hasRight('product', 'lire');
$delallowed = $user->hasRight('product', 'creer');

$formfile = new FormFile($db);
print $formfile->showdocuments('massfilesarea_product', '', $filedir, $urlsource, 0, $delallowed, '', 1, 1, 0, 48, 1, $param, $title, '', '', '', null, $hidegeneratedfilelistifempty);


// End of page
llxFooter();
$db->close();
