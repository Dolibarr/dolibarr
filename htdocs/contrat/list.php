<?php
/* Copyright (C) 2001-2004	Rodolphe Quiedeville		<rodolphe@quiedeville.org>
 * Copyright (C) 2004-2020	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012	Regis Houssin				<regis.houssin@inodbox.com>
 * Copyright (C) 2013		Cédric Salvador				<csalvador@gpcsolutions.fr>
 * Copyright (C) 2014-2019	Juanjo Menent				<jmenent@2byte.es>
 * Copyright (C) 2015		Claudio Aschieri			<c.aschieri@19.coop>
 * Copyright (C) 2015		Jean-François Ferry			<jfefe@aternatik.fr>
 * Copyright (C) 2016-2018	Ferran Marcet				<fmarcet@2byte.es>
 * Copyright (C) 2019		Nicolas Zabouri				<info@inovea-conseil.com>
 * Copyright (C) 2021-2024	Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2024-2026  Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024		Benjamin Falière			<benjamin.faliere@altairis.fr>
 * Copyright (C) 2025		Charlene Benke				<charlene@patas-monkey.com>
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
 *       \file       htdocs/contrat/list.php
 *       \ingroup    contrat
 *       \brief      Page to list contracts
 */

// Load Dolibarr environment
require '../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var ExtraFields $extrafields
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/phone.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
if (isModEnabled("category")) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
}

// Load translation files required by the page
$langs->loadLangs(array('contracts', 'products', 'companies', 'compta', 'projects'));

$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$show_files = GETPOSTINT('show_files');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'contractlist'; // To manage different context of search
$optioncss = GETPOST('optioncss', 'alpha');
$mode = GETPOST('mode', 'alpha');

$socid = GETPOSTINT('socid');

$search_name = GETPOST('search_name', 'alpha');
$search_alias = GETPOST('search_alias', 'alpha');
$search_phone = GETPOST('search_phone', 'alpha');
$search_phone_mobile = GETPOST('search_phone_mobile', 'alpha');
$search_email = GETPOST('search_email', 'alpha');
$search_town = GETPOST('search_town', 'alpha');
$search_zip = GETPOST('search_zip', 'alpha');
$search_state = GETPOST("search_state", 'alpha');
$search_country = GETPOST("search_country", 'aZ09');
$search_type_thirdparty = GETPOST("search_type_thirdparty", 'intcomma');
$search_id = GETPOST('search_id', 'alpha');
$search_contract = GETPOST('search_contract', 'alpha');
$search_ref_customer = GETPOST('search_ref_customer', 'alpha');
$search_ref_supplier = GETPOST('search_ref_supplier', 'alpha');
$search_label = GETPOST('search_label', 'alpha');
$search_project_ref = GETPOST('search_project_ref', 'alpha');
$search_project = GETPOST('search_project', 'alpha');
$search_type = (GETPOSTISSET('search_type') ? GETPOSTINT('search_type') : -1);
$search_all = GETPOST('search_all', 'alphanohtml');
$search_status = GETPOST('search_status', 'alpha');
$search_signed_status = GETPOST('search_signed_status', 'alpha');
$search_note_public = GETPOST('search_note_public', 'alpha');
$search_note_private = GETPOST('search_note_private', 'alpha');

$search_user = GETPOST('search_user', 'intcomma');
$search_sale = GETPOST('search_sale', 'intcomma');
$search_product_category = GETPOST('search_product_category', 'intcomma');
$search_dfmonth = GETPOSTINT('search_dfmonth');
$search_dfyear = GETPOSTINT('search_dfyear');
$search_op2df = GETPOST('search_op2df', 'alpha');
$search_date_startday = GETPOSTINT('search_date_startday');
$search_date_startmonth = GETPOSTINT('search_date_startmonth');
$search_date_startyear = GETPOSTINT('search_date_startyear');
$search_date_endday = GETPOSTINT('search_date_endday');
$search_date_endmonth = GETPOSTINT('search_date_endmonth');
$search_date_endyear = GETPOSTINT('search_date_endyear');
$search_date_start = dol_mktime(0, 0, 0, $search_date_startmonth, $search_date_startday, $search_date_startyear);	// Use tzserver
$search_date_end = dol_mktime(23, 59, 59, $search_date_endmonth, $search_date_endday, $search_date_endyear);
$searchCategoryCustomerOperator = 0;
if (GETPOSTISSET('formfilteraction')) {
	$searchCategoryCustomerOperator = GETPOSTINT('search_category_customer_operator');
} elseif (getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT')) {
	$searchCategoryCustomerOperator = getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT');
}
$searchCategoryCustomerList = GETPOST('search_category_customer_list', 'array');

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
	$sortfield = 'c.ref';
}
if (!$sortorder) {
	$sortorder = 'DESC';
}

// Security check
$id = GETPOSTINT('id');
if ($user->socid > 0) {
	$socid = $user->socid;
}

$hookmanager->initHooks(array('contractlist'));

$result = restrictedArea($user, 'contrat', $id);

$diroutputmassaction = $conf->contract->dir_output.'/temp/massgeneration/'.$user->id;

if ($search_status == '') {
	$search_status = 1;
}

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$object = new Contrat($db);
$staticcontratligne = new ContratLigne($db);
$projectstatic = new Project($db);

// fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');
// List of fields to search into when doing a "search in all"
$fieldstosearchall = array();
foreach ($object->fields as $key => $val) {
	if (!empty($val['searchall'])) {
		$fieldstosearchall['c.'.$key] = $val['label'];
	}
}
$fieldstosearchall["s.nom"] = "ThirdParty";
if (empty($user->socid)) {
	$fieldstosearchall["c.note_private"] = "NotePrivate";
}
$parameters = array('fieldstosearchall' => $fieldstosearchall);
$reshook = $hookmanager->executeHooks('completeFieldsToSearchAll', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook > 0) {
	$fieldstosearchall = $hookmanager->resArray['fieldstosearchall'];
} elseif ($reshook == 0) {
	if (!empty($hookmanager->resArray['fieldstosearchall'])) {
		$fieldstosearchall = array_merge($fieldstosearchall, $hookmanager->resArray['fieldstosearchall']);
	}
}

$arrayfields = array(
	'c.rowid' => array('label' => $langs->trans("TechnicalID"), 'checked' => (getDolGlobalInt('MAIN_SHOW_TECHNICAL_ID') ? '1' : '-1'), 'enabled' => '1', 'position' => 1),
	'c.ref' => array('label' => $langs->trans("Ref"), 'checked' => '1', 'position' => 10),
	'c.ref_customer' => array('label' => $langs->trans("RefCustomer"), 'checked' => '1', 'position' => 12),
	'c.ref_supplier' => array('label' => $langs->trans("RefSupplier"), 'checked' => '1', 'position' => 14),
	'c.label' => array('label' => $langs->trans("Label"), 'checked' => '0', 'position' => 15),
	'c.fk_contract_type' => array('label' => $langs->trans("ContractType"), 'checked' => '1', 'position' => 16),
	'p.ref' => array('label' => $langs->trans("ProjectRef"), 'checked' => '0', 'enabled' => (isModEnabled('project') ? '1' : '0'), 'position' => 18),
	'p.title' => array('label' => $langs->trans("ProjectLabel"), 'checked' => '0', 'enabled' => (isModEnabled('project') ? '1' : '0'), 'position' => 19),
	's.nom' => array('label' => $langs->trans("ThirdParty"), 'checked' => '1', 'position' => 30),
	's.name_alias' => array('label' => $langs->trans("AliasNameShort"), 'checked' => '0', 'position' => 30),
	's.town' => array('label' => $langs->trans("Town"), 'checked' => '0', 'position' => 31),
	's.zip' => array('label' => $langs->trans("Zip"), 'checked' => '1', 'position' => 32),
	'state.nom' => array('label' => $langs->trans("StateShort"), 'checked' => '0', 'position' => 33),
	'country.code_iso' => array('label' => $langs->trans("Country"), 'checked' => '0', 'position' => 34),
	's.phone' => array('label' => $langs->trans("Phone"), 'checked' => '1', 'position' => 100),
	's.phone_mobile' => array('label' => $langs->trans("PhoneMobile"), 'checked' => '1', 'position' => 102),
	's.email' => array('label' => $langs->trans("ThirdPartyEmail"), 'checked' => '0', 'position' => 115),
	'sale_representative' => array('label' => $langs->trans("SaleRepresentativesOfThirdParty"), 'checked' => '-1', 'position' => 130),
	'c.date_contrat' => array('label' => $langs->trans("DateContract"), 'checked' => '1', 'position' => 140),
	'c.datec' => array('label' => $langs->trans("DateCreation"), 'checked' => '0', 'position' => 500),
	'c.tms' => array('label' => $langs->trans("DateModificationShort"), 'checked' => '0', 'position' => 500),
	'c.note_public' => array('label' => $langs->trans("NotePublic"), 'checked' => '0', 'position' => 520, 'enabled' => (string) (!getDolGlobalInt('MAIN_LIST_HIDE_PUBLIC_NOTES'))),
	'c.note_private' => array('label' => $langs->trans("NotePrivate"), 'checked' => '0', 'position' => 521, 'enabled' => (string) (!getDolGlobalInt('MAIN_LIST_HIDE_PRIVATE_NOTES'))),
	'lower_planned_end_date' => array('label' => $langs->trans("LowerDateEndPlannedShort"), 'checked' => '1', 'position' => 900, 'help' => $langs->trans("LowerDateEndPlannedShort")),
	'status' => array('label' => $langs->trans("Status"), 'checked' => '1', 'position' => 1000),
	'c.signed_status' => array('label' => $langs->trans('SignedStatus'), 'checked' => '0', 'position' => 1001),
);
// Extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_array_fields.tpl.php';
// Add hook to complete $arrayfield
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('completeArrayFields', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

// Change position of fields in arrayfield and object
include DOL_DOCUMENT_ROOT.'/core/tpl/arrayfield_object_position_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields = dol_sort_array($arrayfields, 'position');

if (empty($user->socid) && !$user->hasRight('societe', 'client', 'voir')) {
	$search_sale = $user->id;
}

$permissiontoread = $user->hasRight('contrat', 'lire');
$permissiontoadd = $user->hasRight('contrat', 'creer');
$permissiontodelete = $user->hasRight('contrat', 'supprimer');

$result = restrictedArea($user, 'contrat', 0);



/*
 * Actions
 */

if (GETPOST('cancel', 'alpha')) {
	$action = 'list';
	$massaction = '';
}
if (!GETPOST('confirmmassaction', 'alpha') && $massaction != 'presend' && $massaction != 'confirm_presend') {
	$massaction = '';
}

$parameters = array('socid' => $socid, 'arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';
// Purge search criteria
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) { // All test are required to be compatible with all browsers
	$search_dfmonth = '';
	$search_dfyear = '';
	$search_op2df = '';
	$search_name = "";
	$search_alias = "";
	$search_town = '';
	$search_zip = "";
	$search_state = "";
	$search_country = '';
	$search_phone = "";
	$search_phone_mobile = "";
	$search_email = "";
	$search_type_thirdparty = '';
	$search_id = '';
	$search_contract = "";
	$search_ref_customer = "";
	$search_ref_supplier = "";
	$search_label = "";
	$search_project_ref = '';
	$search_project = '';
	$search_type = -1;
	$search_user = '';
	$search_sale = '';
	$search_product_category = '';
	$search_date_startday = '';
	$search_date_startmonth = '';
	$search_date_startyear = '';
	$search_date_endday = '';
	$search_date_endmonth = '';
	$search_date_endyear = '';
	$search_date_start = '';
	$search_date_end = '';
	$search_all = "";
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
	$search_status = "";
	$search_signed_status = '';
	$search_note_public = "";
	$search_note_private = "";
	$toselect = array();
	$searchCategoryCustomerList = array();
	$search_array_options = array();
}

if (empty($reshook)) {
	$objectclass = 'Contrat';
	$objectlabel = 'Contracts';
	$uploaddir = $conf->contract->dir_output;
	include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';
}


/*
 * View
 */

$form = new Form($db);
$formfile = new FormFile($db);
$formother = new FormOther($db);
$socstatic = new Societe($db);
$formcompany = new FormCompany($db);
$contracttmp = new Contrat($db);

$now = dol_now();

$title = "";

$sql = 'SELECT';
$sql .= " c.rowid, c.ref, c.datec as date_creation, c.tms as date_modification, c.date_contrat, c.statut, c.ref_customer, c.ref_supplier, c.libelle as label, c.fk_contract_type, c.note_private, c.note_public, c.entity, c.signed_status,";
$sql .= " p.rowid as project_id, p.ref as project_ref, p.title as project_label,";
$sql .= ' s.rowid as socid, s.nom as name, s.name_alias, s.email, s.town, s.zip, s.fk_pays as country_id, s.phone, s.phone_mobile, s.client, s.code_client, s.status as company_status, s.logo as company_logo,';
$sql .= " typent.code as typent_code, c.note_public, c.note_private,";
$sql .= " state.code_departement as state_code, state.nom as state_name";
// Subrequest to get the lowest expiration date among open service lines (kept into the main request because the field can be sorted)
// TODO Add a denormalized field "denormalized_lower_planned_end_date" so we can remove this subrequests ?
$sanitizedsqllowerplannedenddate = "(SELECT MIN(".$db->ifsql("cd.statut=4", "cd.date_fin_validite", "null").") FROM ".MAIN_DB_PREFIX."contratdet as cd WHERE cd.fk_contrat = c.rowid)";
if ($arrayfields['lower_planned_end_date']['checked'] || ($search_dfyear > 0 && $search_op2df)) {
	$sql .= ", ".$sanitizedsqllowerplannedenddate." as lower_planned_end_date";	// lowest expiration date among open service lines
}
// Note: The number of service lines per status (nb_initial, nb_running, ...) is loaded later, with one request, for the records of the page only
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

$sql .= " FROM ".MAIN_DB_PREFIX."contrat as c";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON (c.fk_soc = s.rowid)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_country as country on (country.rowid = s.fk_pays)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_typent as typent on (typent.id = s.fk_typent)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_departements as state on (state.rowid = s.fk_departement)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."projet as p ON p.rowid = c.fk_projet";
if (!empty($extrafields->attributes[$object->table_element]['label']) && is_array($extrafields->attributes[$object->table_element]['label']) && count($extrafields->attributes[$object->table_element]['label'])) {
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX.$object->table_element."_extrafields as ef on (c.rowid = ef.fk_object)";
}
// Add table from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
$sql .= " WHERE c.entity IN (".getEntity('contract').")";
if ($search_type_thirdparty != '' && $search_type_thirdparty > 0) {
	$sql .= " AND s.fk_typent IN (".$db->sanitize($db->escape($search_type_thirdparty)).')';
}
if ($socid > 0) {
	$sql .= " AND s.rowid = ".((int) $socid);
}
if ($search_date_start) {
	$sql .= " AND c.date_contrat >= '".$db->idate($search_date_start)."'";
}
if ($search_date_end) {
	$sql .= " AND c.date_contrat <= '".$db->idate($search_date_end)."'";
}
if ($search_name) {
	$sql .= natural_search('s.nom', $search_name);
}
if ($search_alias) {
	$sql .= natural_search('s.name_alias', $search_alias);
}
if ($search_email) {
	$sql .= natural_search('s.email', $search_email);
}
if ($search_phone) {
	$sql .= dol_natural_search_phone($db, array('s.phone', 's.phone_mobile'), $search_phone);
}
if ($search_phone_mobile) {
	$sql .= dol_natural_search_phone($db, array('s.phone', 's.phone_mobile'), $search_phone_mobile);
}
if ($search_id != '') {
	$sql .= natural_search('c.rowid', $search_id, 1);
}
if ($search_contract) {
	$sql .= natural_search(array('c.rowid', 'c.ref'), $search_contract);
}
if (!empty($search_ref_customer)) {
	$sql .= natural_search(array('c.ref_customer'), $search_ref_customer);
}
if (!empty($search_ref_supplier)) {
	$sql .= natural_search(array('c.ref_supplier'), $search_ref_supplier);
}
if ($search_label) {
	$sql .= natural_search('c.libelle', $search_label);
}
if ($search_project_ref != '') {
	if (empty($arrayfields['p.title']['checked'])) {
		// The project label is shown into the ref column, so search on both
		$sql .= natural_search(array('p.ref', 'p.title'), $search_project_ref);
	} else {
		$sql .= natural_search('p.ref', $search_project_ref);
	}
}
if ($search_project != '') {
	$sql .= natural_search('p.title', $search_project);
}
if ($search_type >= 0) {
	$sql .= " AND c.fk_contract_type = ".((int) $search_type);
}
if ($search_zip) {
	$sql .= natural_search(array('s.zip'), $search_zip);
}
if ($search_town) {
	$sql .= natural_search(array('s.town'), $search_town);
}
if ($search_state) {
	$sql .= natural_search(array('state.nom'), $search_state);
}
if ($search_country && $search_country != '-1') {
	$sql .= " AND s.fk_pays IN (".$db->sanitize($search_country).')';
}
if (!empty($search_note_private)) {
	$sql .= natural_search(array('c.note_private'), $search_note_private);
}
if (!empty($search_note_public)) {
	$sql .= natural_search(array('c.note_public'), $search_note_public);
}

/*if ($search_sale > 0) {
	$sql .= " AND s.rowid = sc.fk_soc AND sc.fk_user = ".((int) $search_sale);
}*/
if ($search_all) {
	$sql .= natural_search(array_keys($fieldstosearchall), $search_all);
}
// Search on user. Done with an EXISTS so a contract is not returned twice if the user has several roles on it.
if ($search_user > 0) {
	$sql .= " AND EXISTS (";
	$sql .= " SELECT ec.rowid FROM ".MAIN_DB_PREFIX."element_contact as ec";
	$sql .= " INNER JOIN ".MAIN_DB_PREFIX."c_type_contact as tc ON ec.fk_c_type_contact = tc.rowid AND tc.element = 'contrat' AND tc.source = 'internal'";
	$sql .= " WHERE ec.element_id = c.rowid AND ec.fk_socpeople = ".((int) $search_user).")";
}
// Search on sale representative
if ($search_sale && $search_sale != '-1') {
	if ($search_sale == -2) {
		$sql .= " AND ".getSalesRepresentativeSqlFilter('c.fk_soc', 0, 1);
	} elseif ($search_sale > 0) {
		$sql .= " AND ".getSalesRepresentativeSqlFilter('c.fk_soc', (int) $search_sale);
	}
}
// Search for tag/category ($searchCategoryProductList is an array of ID)
$searchCategoryProductOperator = GETPOSTINT('search_category_product_operator');
$searchCategoryProductList = array($search_product_category);
if (!empty($searchCategoryProductList)) {
	$searchCategoryProductSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryProductList as $searchCategoryProduct) {
		if (intval($searchCategoryProduct) == -2) {
			$searchCategoryProductSqlList[] = "NOT EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."contratdet as cd WHERE cd.fk_contrat = c.rowid AND cd.fk_product = ck.fk_product)";
		} elseif (intval($searchCategoryProduct) > 0) {
			if ($searchCategoryProductOperator == 0) {
				$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."contratdet as cd WHERE cd.fk_contrat = c.rowid AND cd.fk_product = ck.fk_product AND ck.fk_categorie = ".((int) $searchCategoryProduct).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryProduct);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."contratdet as cd WHERE cd.fk_contrat = c.rowid AND cd.fk_product = ck.fk_product AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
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
$searchCategoryCustomerSqlList = array();
if ($searchCategoryCustomerOperator == 1) {
	$existsCategoryCustomerList = array();
	foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
		if (intval($searchCategoryCustomer) == -2) {
			$sqlCategoryCustomerNotExists  = " NOT EXISTS (";
			$sqlCategoryCustomerNotExists .= " SELECT cat_cus.fk_soc";
			$sqlCategoryCustomerNotExists .= " FROM ".$db->prefix()."categorie_societe AS cat_cus";
			$sqlCategoryCustomerNotExists .= " WHERE cat_cus.fk_soc = s.rowid";
			$sqlCategoryCustomerNotExists .= " )";
			$searchCategoryCustomerSqlList[] = $sqlCategoryCustomerNotExists;
		} elseif (intval($searchCategoryCustomer) > 0) {
			$existsCategoryCustomerList[] = $db->escape($searchCategoryCustomer);
		}
	}
	if (!empty($existsCategoryCustomerList)) {
		$sqlCategoryCustomerExists = " EXISTS (";
		$sqlCategoryCustomerExists .= " SELECT cat_cus.fk_soc";
		$sqlCategoryCustomerExists .= " FROM ".$db->prefix()."categorie_societe AS cat_cus";
		$sqlCategoryCustomerExists .= " WHERE cat_cus.fk_soc = s.rowid";
		$sqlCategoryCustomerExists .= " AND cat_cus.fk_categorie IN (".$db->sanitize(implode(',', $existsCategoryCustomerList)).")";
		$sqlCategoryCustomerExists .= " )";
		$searchCategoryCustomerSqlList[] = $sqlCategoryCustomerExists;
	}
	if (!empty($searchCategoryCustomerSqlList)) {
		$sql .= " AND (".implode(' OR ', $searchCategoryCustomerSqlList).")";
	}
} else {
	foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
		if (intval($searchCategoryCustomer) == -2) {
			$sqlCategoryCustomerNotExists = " NOT EXISTS (";
			$sqlCategoryCustomerNotExists .= " SELECT cat_cus.fk_soc";
			$sqlCategoryCustomerNotExists .= " FROM ".$db->prefix()."categorie_societe AS cat_cus";
			$sqlCategoryCustomerNotExists .= " WHERE cat_cus.fk_soc = s.rowid";
			$sqlCategoryCustomerNotExists .= " )";
			$searchCategoryCustomerSqlList[] = $sqlCategoryCustomerNotExists;
		} elseif (intval($searchCategoryCustomer) > 0) {
			$searchCategoryCustomerSqlList[] = "s.rowid IN (SELECT fk_soc FROM ".$db->prefix()."categorie_societe WHERE fk_categorie = ".((int) $searchCategoryCustomer).")";
		}
	}
	if (!empty($searchCategoryCustomerSqlList)) {
		$sql .= " AND (".implode(' AND ', $searchCategoryCustomerSqlList).")";
	}
}

if ($search_date_creation_start) {
	$sql .= " AND c.datec >= '".$db->idate($search_date_creation_start)."'";
}
if ($search_date_creation_end) {
	$sql .= " AND c.datec <= '".$db->idate($search_date_creation_end)."'";
}

if ($search_date_modif_start) {
	$sql .= " AND c.tms >= '".$db->idate($search_date_modif_start)."'";
}
if ($search_date_modif_end) {
	$sql .= " AND c.tms <= '".$db->idate($search_date_modif_end)."'";
}
if ($search_signed_status != '' && $search_signed_status >= 0) {
	$sql .= " AND c.signed_status = ".((int) $search_signed_status);
}
// Search on the lowest planned end date. Done into the WHERE (and not into a HAVING) so the request to count records can be a simple COUNT(*).
if ($search_dfyear > 0 && $search_op2df) {
	if ($search_op2df == '<=') {
		//$sql .= " HAVING MIN(".$db->ifsql("cd.statut=4", "cd.date_fin_validite", "null").") <= '".$db->idate(dol_get_last_day($search_dfyear, $search_dfmonth, false))."'";
		$sql .= " AND ".$sanitizedsqllowerplannedenddate." <= '".$db->idate(dol_get_last_day($search_dfyear, $search_dfmonth, false))."'";
	} elseif ($search_op2df == '>=') {
		//$sql .= " HAVING MIN(".$db->ifsql("cd.statut=4", "cd.date_fin_validite", "null").") >= '".$db->idate(dol_get_first_day($search_dfyear, $search_dfmonth, false))."'";
		$sql .= " AND ".$sanitizedsqllowerplannedenddate." >= '".$db->idate(dol_get_first_day($search_dfyear, $search_dfmonth, false))."'";
	} else {
		//$sql .= " HAVING MIN(".$db->ifsql("cd.statut=4", "cd.date_fin_validite", "null").") <= '".$db->idate(dol_get_last_day($search_dfyear, $search_dfmonth, false))."' AND MIN(".$db->ifsql("cd.statut=4", "cd.date_fin_validite", "null").") >= '".$db->idate(dol_get_first_day($search_dfyear, $search_dfmonth, false))."'";
		$sql .= " AND ".$sanitizedsqllowerplannedenddate." BETWEEN '".$db->idate(dol_get_first_day($search_dfyear, $search_dfmonth, false))."' AND '".$db->idate(dol_get_last_day($search_dfyear, $search_dfmonth, false))."'";
	}
}

// Add where from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_sql.tpl.php';
// Add where from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
// Add where from hooks
$parameters = array('search_dfyear' => $search_dfyear, 'search_op2df' => $search_op2df);
$reshook = $hookmanager->executeHooks('printFieldListGroupBy', $parameters, $object); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
// Add HAVING from hooks
$parameters = array('search_dfyear' => $search_dfyear, 'search_op2df' => $search_op2df);
$reshook = $hookmanager->executeHooks('printFieldListHaving', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) {
	$sql .= empty($hookmanager->resPrint) ? "" : " HAVING 1=1 ".$hookmanager->resPrint;
} else {
	$sql = $hookmanager->resPrint;
}

// Count total nb of records
$nbtotalofrecords = '';
if (!getDolGlobalInt('MAIN_DISABLE_FULL_SCANLIST')) {
	//$result = $db->query($sql);
	//$nbtotalofrecords = $db->num_rows($result);

	if (preg_match('/\sHAVING\s/i', $sql)) {	// A HAVING (added by a hook) can't be kept into a request converted into a COUNT(*)
		$resql = $db->query($sql, 0, 'auto', 1);
		if ($resql) {
			while ($db->fetch_object($resql)) {
				if (empty($nbtotalofrecords)) {
					$nbtotalofrecords = 1;    // We can't make +1 because init value is ''
				} else {
					$nbtotalofrecords++;
				}
			}
		} else {
			dol_print_error($db);
		}
	} else {
		/* The fast and low memory method to get and count full list converts the sql into a sql count */
		$sqlforcount = preg_replace('/^'.preg_quote($sqlfields, '/').'/', 'SELECT COUNT(*) as nbtotalofrecords', $sql);

		$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'c_country as country on (country.rowid = s.fk_pays)', '', $sqlforcount);
		$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'c_typent as typent on (typent.id = s.fk_typent)', '', $sqlforcount);
		if (!$search_state) {	// The join is required by the filter on the state name
			$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'c_departements as state on (state.rowid = s.fk_departement)', '', $sqlforcount);
		}
		$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'contratdet as cd ON c.rowid = cd.fk_contrat', '', $sqlforcount);
		if ($search_project_ref == '' && $search_project == '') {	// The join is required by the filters on project
			$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'projet as p ON p.rowid = c.fk_projet', '', $sqlforcount);
		}
		//$sqlforcount = str_replace('LEFT JOIN '.MAIN_DB_PREFIX.'contrat_extrafields as ef on (c.rowid = ef.fk_object)', '', $sqlforcount);	// We my need this if there is filters on extrafields
		$sqlforcount = preg_replace('/GROUP BY.*$/', '', $sqlforcount);

		$resql = $db->query($sqlforcount);
		if ($resql) {
			$objforcount = $db->fetch_object($resql);
			$nbtotalofrecords = $objforcount->nbtotalofrecords;
		} else {
			dol_print_error($db);
		}
	}

	if (($page * $limit) > (int) $nbtotalofrecords) {	// if total resultset is smaller then paging size (filtering), goto and load page 0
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

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

$num = $db->num_rows($resql);

// Direct jump if only one record found
if ($num == 1 && getDolGlobalString('MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE') && $search_all && !$page) {
	$obj = $db->fetch_object($resql);
	$id = $obj->rowid;
	header("Location: ".DOL_URL_ROOT.'/contrat/card.php?id='.$id);
	exit;
}


// Output page
// --------------------------------------------------------------------
$title = $langs->trans("Contracts");
$help_url = 'EN:Module_Contracts|FR:Module_Contrat|ES:Contratos_de_servicio';

llxHeader('', $title, $help_url, '', 0, 0, '', '', '', 'mod-contrat page-list bodyforlist');

$i = 0;

$arrayofselected = is_array($toselect) ? $toselect : array();

if ($socid > 0) {
	$soc = new Societe($db);
	$soc->fetch($socid);
	if (empty($search_name)) {
		$search_name = $soc->name;
	}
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
if ($socid > 0) {
	$param .= '&socid='.((int) $socid);
}
if ($search_all != '') {
	$param .= '&search_all='.urlencode($search_all);
}
if ($search_id != '') {
	$param .= '&search_id='.urlencode($search_id);
}
if ($search_contract != '') {
	$param .= '&search_contract='.urlencode($search_contract);
}
if ($search_name != '') {
	$param .= '&search_name='.urlencode($search_name);
}
if ($search_alias != '') {
	$param .= '&search_alias='.urlencode($search_alias);
}
if ($search_phone != '') {
	$param .= '&search_phone='.urlencode($search_phone);
}
if ($search_phone_mobile != '') {
	$param .= '&search_phone_mobile='.urlencode($search_phone_mobile);
}
if ($search_email != '') {
	$param .= '&search_email='.urlencode($search_email);
}
if ($search_ref_customer != '') {
	$param .= '&search_ref_customer='.urlencode($search_ref_customer);
}
if ($search_ref_supplier != '') {
	$param .= '&search_ref_supplier='.urlencode($search_ref_supplier);
}
if ($search_label) {
	$param .= '&search_label='.urlencode($search_label);
}
if ($search_project_ref != '') {
	$param .= '&search_project_ref='.urlencode($search_project_ref);
}
if ($search_project != '') {
	$param .= '&search_project='.urlencode($search_project);
}
if ($search_type >= 0) {
	$param .= '&search_type='.$search_type;
}
if ($search_note_private != '') {
	$param .= '&search_note_private='.urlencode($search_note_private);
}
if ($search_note_public != '') {
	$param .= '&search_note_public='.urlencode($search_note_public);
}
if ($search_op2df != '') {
	$param .= '&search_op2df='.urlencode($search_op2df);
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
if ($search_date_startday > 0) {
	$param .= '&search_date_startday='.urlencode((string) ($search_date_startday));
}
if ($search_date_startmonth > 0) {
	$param .= '&search_date_startmonth='.urlencode((string) ($search_date_startmonth));
}
if ($search_date_startyear > 0) {
	$param .= '&search_date_startyear='.urlencode((string) ($search_date_startyear));
}
if ($search_date_endday > 0) {
	$param .= '&search_date_endday='.urlencode((string) ($search_date_endday));
}
if ($search_date_endmonth > 0) {
	$param .= '&search_date_endmonth='.urlencode((string) ($search_date_endmonth));
}
if ($search_date_endyear > 0) {
	$param .= '&search_date_endyear='.urlencode((string) ($search_date_endyear));
}
if ($search_dfyear > 0) {
	$param .= '&search_dfyear='.urlencode((string) ($search_dfyear));
}
if ($search_dfmonth > 0) {
	$param .= '&search_dfmonth='.urlencode((string) ($search_dfmonth));
}
if ($search_signed_status != '' && $search_signed_status >= 0) {
	$param .= '&search_signed_status='.urlencode($search_signed_status);
}
if ($search_sale > 0) {
	$param .= '&search_sale='.urlencode($search_sale);
}
if ($search_user > 0) {
	$param .= '&search_user='.urlencode((string) ($search_user));
}
if ($search_type_thirdparty > 0) {
	$param .= '&search_type_thirdparty='.urlencode((string) ($search_type_thirdparty));
}
if ($search_town != '') {
	$param .= '&search_town='.urlencode($search_town);
}
if ($search_zip != '') {
	$param .= '&search_zip='.urlencode($search_zip);
}
if ($search_state != '') {
	$param .= '&search_state='.urlencode($search_state);
}
if ($search_country != '') {
	$param .= "&search_country=".urlencode($search_country);
}
if ($search_product_category > 0) {
	$param .= '&search_product_category='.urlencode((string) ($search_product_category));
}
if ($show_files) {
	$param .= '&show_files='.urlencode((string) ($show_files));
}
if ($optioncss != '') {
	$param .= '&optioncss='.urlencode($optioncss);
}
foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
	$param .= "&search_category_customer_list[]=".urlencode($searchCategoryCustomer);
}
// Add $param from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_param.tpl.php';
// Add $param from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSearchParam', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$param .= $hookmanager->resPrint;

// List of mass actions available
$arrayofmassactions = array(
	'generate_doc' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("ReGeneratePDF"),
	'builddoc' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("PDFMerge"),
	'presend' => img_picto('', 'email', 'class="pictofixedwidth"').$langs->trans("SendByMail"),
);
if (!empty($permissiontodelete)) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}
if (GETPOSTINT('nomassaction') || in_array($massaction, array('presend', 'predelete'))) {
	$arrayofmassactions = array();
}
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$url = DOL_URL_ROOT.'/contrat/card.php?action=create';
if (!empty($socid)) {
	$url .= '&socid='.((int) $socid);
}
$newcardbutton = '';
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $_SERVER["PHP_SELF"].'?mode=common'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ((empty($mode) || $mode == 'common') ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th-list imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanban'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ($mode == 'kanban' ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', DOL_URL_ROOT.'/contrat/stats/index.php?'.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'statistics' ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitleSeparator();
$newcardbutton .= dolGetButtonTitle($langs->trans('NewContractSubscription'), '', 'fa fa-plus-circle', $url, '', $user->hasRight('contrat', 'creer'));

print '<form method="POST" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">'."\n";
if ($optioncss != '') {
	print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
print '<input type="hidden" name="page" value="'.$page.'">';
print '<input type="hidden" name="contextpage" value="'.$contextpage.'">';
print '<input type="hidden" name="page_y" value="">';
print '<input type="hidden" name="mode" value="'.$mode.'">';

// @phan-suppress-next-line PhanPluginSuspiciousParamOrder
print_barre_liste($langs->trans("Contracts"), $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'contract', 0, $newcardbutton, '', $limit, 0, 0, 1);

$topicmail = "SendContractRef";
$modelmail = "contract";
$objecttmp = new Contrat($db);
$trackid = 'con'.$object->id;
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

if ($search_all) {
	$setupstring = '';
	foreach ($fieldstosearchall as $key => $val) {
		$fieldstosearchall[$key] = $langs->trans($val);
		$setupstring .= $key."=".$val.";";
	}
	print '<!-- Search done like if CONTRACT_QUICKSEARCH_ON_FIELDS = '.$setupstring.' -->'."\n";
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_all).implode(', ', $fieldstosearchall).'</div>'."\n";
}

$moreforfilter = '';

// If the user can view prospects other than his'
if ($user->hasRight('user', 'user', 'lire')) {
	$langs->load("commercial");
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('ThirdPartiesOfSaleRepresentative');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$formother->select_salesrepresentatives($search_sale, 'search_sale', $user, 0, $tmptitle, 'widthcentpercentminusx maxwidth300');
	$moreforfilter .= '</div>';
}
// If the user can view other users
if ($user->hasRight('user', 'user', 'lire')) {
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('LinkedToSpecificUsers');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$form->select_dolusers($search_user, 'search_user', $tmptitle, null, 0, '', '', '0', 0, 0, '', 0, '', 'widthcentpercentminusx maxwidth300');
	$moreforfilter .= '</div>';
}
// If the user can view categories of products
if (isModEnabled('category') && $user->hasRight('categorie', 'lire') && ($user->hasRight('produit', 'lire') || $user->hasRight('service', 'lire'))) {
	include_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('IncludingProductWithTag');
	$cate_arbo = $form->select_all_categories(Categorie::TYPE_PRODUCT, '', 'parent', 64, 0, 2);
	$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"').$form->selectarray('search_product_category', $cate_arbo, $search_product_category, $tmptitle, 0, 0, '', 0, 0, 0, '', 'widthcentpercentminusx maxwidth300', 1);
	$moreforfilter .= '</div>';
}
// Filter on customer categories
if (getDolGlobalString('MAIN_SEARCH_CATEGORY_CUSTOMER_ON_CONTRACT_LIST') && isModEnabled("category") && $user->hasRight('categorie', 'lire')) {
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->transnoentities('CustomersProspectsCategoriesShort');
	$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"');
	$categoriesArr = $form->select_all_categories(Categorie::TYPE_CUSTOMER, '', '', 64, 0, 2);
	$categoriesArr[-2] = '- '.$langs->trans('NotCategorized').' -';
	$moreforfilter .= Form::multiselectarray('search_category_customer_list', $categoriesArr, $searchCategoryCustomerList, 0, 0, 'minwidth300', 0, 0, '', 'category', $tmptitle);
	$moreforfilter .= ' <input type="checkbox" class="valignmiddle" id="search_category_customer_operator" name="search_category_customer_operator" value="1"'.($searchCategoryCustomerOperator == 1 ? ' checked="checked"' : '').'/>';
	$moreforfilter .= $form->textwithpicto('', $langs->trans('UseOrOperatorForCategories') . ' : ' . $tmptitle, 1, 'help', '', 0, 2, 'tooltip_cat_cus'); // Tooltip on click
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

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, $conf->main_checkbox_left_column, 1); // This also change content of $arrayfields
if ($massactionbutton) {
	$selectedfields .= $form->showCheckAddButtons('checkforselect', 1);
}

print '<div class="div-table-responsive">';
print '<table class="tagtable liste'.($moreforfilter ? " listwithfilterbefore" : "").'">'."\n";

// Fields title search
// --------------------------------------------------------------------
print '<tr class="liste_titre_filter">';
// Action column
if ($conf->main_checkbox_left_column) {
	print '<td class="liste_titre maxwidthsearch center">';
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
	switch ($key) {
		case 'c.rowid':
			print '<td class="liste_titre center">';
			print '<input class="searchstring width50" type="text" name="search_id" value="'.dolPrintLabelForAttribute($search_id).'">';
			print '</td>';
			break;
		case 'c.ref':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat" size="3" name="search_contract" value="'.dol_escape_htmltag($search_contract).'">';
			print '</td>';
			break;
		case 'c.ref_customer':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat" size="6" name="search_ref_customer" value="'.dol_escape_htmltag($search_ref_customer).'">';
			print '</td>';
			break;
		case 'c.ref_supplier':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat" size="6" name="search_ref_supplier" value="'.dol_escape_htmltag($search_ref_supplier).'">';
			print '</td>';
			break;
		case 'c.label':
			print '<td class="liste_titre"><input class="flat maxwidth75imp" type="text" name="search_label" value="'.dol_escape_htmltag($search_label).'"></td>';
			break;
		case 'c.fk_contract_type':
			print '<td class="liste_titre">';
			print $form->selectarray('search_type', array('-1' => '', '0' => $langs->trans('CustomerContract'), '1' => $langs->trans('SupplierContract')), $search_type, 0, 0, 0, '', 0, 0, 0, '', 'flat maxwidth100');
			print '</td>';
			break;
		// Project ref
		case 'p.ref':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat maxwidth75" name="search_project_ref" value="'.dol_escape_htmltag($search_project_ref).'">';
			print '</td>';
			break;
		// Project label
		case 'p.title':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat maxwidth100" name="search_project" value="'.dol_escape_htmltag($search_project).'">';
			print '</td>';
			break;
		case 's.nom':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat" size="8" name="search_name" value="'.dol_escape_htmltag($search_name).'"'.($user->socid > 0 ? " disabled" : "").'>';
			print '</td>';
			break;
		// Alias name
		case 's.name_alias':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat maxwidth75" name="search_alias" value="'.dolPrintHTMLForAttribute($search_alias).'">';
			print '</td>';
			break;
		// Town
		case 's.town':
			print '<td class="liste_titre"><input class="flat" type="text" size="6" name="search_town" value="'.dol_escape_htmltag($search_town).'"></td>';
			break;
		// Zip
		case 's.zip':
			print '<td class="liste_titre"><input class="flat" type="text" size="6" name="search_zip" value="'.dol_escape_htmltag($search_zip).'"></td>';
			break;
		// State
		case 'state.nom':
			print '<td class="liste_titre">';
			print '<input class="flat" size="4" type="text" name="search_state" value="'.dol_escape_htmltag($search_state).'">';
			print '</td>';
			break;
		// Country
		case 'country.code_iso':
			print '<td class="liste_titre center">';
			print $form->select_country($search_country, 'search_country', '', 0, 'minwidth100imp maxwidth100');
			print '</td>';
			break;
		// Phone
		case 's.phone':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat width50" name="search_phone" value="'.dol_escape_htmltag($search_phone).'">';
			print '</td>';
			break;
		// Phone mobile
		case 's.phone_mobile':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat width50" name="search_phone_mobile" value="'.dol_escape_htmltag($search_phone_mobile).'">';
			print '</td>';
			break;
		// Email
		case 's.email':
			print '<td class="liste_titre">';
			print '<input type="text" class="flat width75" name="search_email" value="'.dol_escape_htmltag($search_email).'">';
			print '</td>';
			break;
		// Company type
		case 'typent.code':
			print '<td class="liste_titre maxwidthonsmartphone center">';
			print $form->selectarray("search_type_thirdparty", $formcompany->typent_array(0), $search_type_thirdparty, 1, 0, 0, '', 0, 0, 0, getDolGlobalString('SOCIETE_SORT_ON_TYPEENT', 'ASC'), '', 1);
			print '</td>';
			break;
		case 'sale_representative':
			print '<td class="liste_titre"></td>';
			break;
		case 'c.date_contrat':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_start ? $search_date_start : -1, 'search_date_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_end ? $search_date_end : -1, 'search_date_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Signed status
		case 'c.signed_status':
			print '<td class="liste_titre center">';
			$list_signed_status = $object->getSignedStatusLocalisedArray();
			print $form->selectarray('search_signed_status', $list_signed_status, $search_signed_status, 1, 0, 0, '', 1, 0, 0, '', 'search_status');
			print '</td>';
			break;
		// Public note
		case 'c.note_public':
			print '<td class="liste_titre center">';
			print '<input class="flat" size="10" type="text" name="search_note_public" value="'.dol_escape_htmltag($search_note_public).'">';
			print '</td>';
			break;
		// Private note
		case 'c.note_private':
			print '<td class="liste_titre center">';
			print '<input class="flat" size="10" type="text" name="search_note_private" value="'.dol_escape_htmltag($search_note_private).'">';
			print '</td>';
			break;
		// Creation date
		case 'c.datec':
			print '<td class="liste_titre center nowraponall">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_start ? $search_date_creation_start : -1, 'search_date_creation_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_end ? $search_date_creation_end : -1, 'search_date_creation_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Modification date
		case 'c.tms':
			print '<td class="liste_titre center nowraponall">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_start ? $search_date_modif_start : -1, 'search_date_modif_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_end ? $search_date_modif_end : -1, 'search_date_modif_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// First end date
		case 'lower_planned_end_date':
			print '<td class="liste_titre nowraponall center">';
			$arrayofoperators = array('0' => '', '=' => '=', '<=' => '<=', '>=' => '>=');
			print $form->selectarray('search_op2df', $arrayofoperators, $search_op2df, 0, 0, 0, '', 0, 0, 0, '', 'maxwidth50imp');
			print '<br>';
			print $formother->select_month($search_dfmonth, 'search_dfmonth', 1, 0);
			print ' ';
			print $formother->selectyear($search_dfyear, 'search_dfyear', 1, 20, 5, 0, 0, '');
			print '</td>';
			break;
		// Status
		case 'status':
			print '<td class="liste_titre right" colspan="4"></td>';
			break;
	}
}
// Fields from hook
$parameters = array('arrayfields' => $arrayfields);
$reshook = $hookmanager->executeHooks('printFieldListOption', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
// Action column
if (!$conf->main_checkbox_left_column) {
	print '<td class="liste_titre center">';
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
if ($conf->main_checkbox_left_column) {
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
	$totalarray['nbfield']++;	// For the column action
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
	switch ($key) {
		case 'c.rowid':
			print_liste_field_titre($arrayfields['c.rowid']['label'], $_SERVER["PHP_SELF"], 'c.rowid', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'c.ref':
			// False positive @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['c.ref']['label'], $_SERVER["PHP_SELF"], "c.ref", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.ref_customer':
			print_liste_field_titre($arrayfields['c.ref_customer']['label'], $_SERVER["PHP_SELF"], "c.ref_customer", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.ref_supplier':
			print_liste_field_titre($arrayfields['c.ref_supplier']['label'], $_SERVER["PHP_SELF"], "c.ref_supplier", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.label':
			print_liste_field_titre($arrayfields['c.label']['label'], $_SERVER['PHP_SELF'], "c.libelle,c.rowid", '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'c.fk_contract_type':
			print_liste_field_titre($arrayfields['c.fk_contract_type']['label'], $_SERVER["PHP_SELF"], "c.fk_contract_type", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.ref':
			print_liste_field_titre($arrayfields['p.ref']['label'], $_SERVER["PHP_SELF"], "p.ref", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.title':
			print_liste_field_titre($arrayfields['p.title']['label'], $_SERVER["PHP_SELF"], "p.title", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.nom':
			print_liste_field_titre($arrayfields['s.nom']['label'], $_SERVER["PHP_SELF"], "s.nom", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 's.name_alias':
			print_liste_field_titre($arrayfields['s.name_alias']['label'], $_SERVER["PHP_SELF"], "s.name_alias", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.town':
			print_liste_field_titre($arrayfields['s.town']['label'], $_SERVER["PHP_SELF"], 's.town', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 's.zip':
			print_liste_field_titre($arrayfields['s.zip']['label'], $_SERVER["PHP_SELF"], 's.zip', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'state.nom':
			print_liste_field_titre($arrayfields['state.nom']['label'], $_SERVER["PHP_SELF"], "state.nom", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'country.code_iso':
			print_liste_field_titre($arrayfields['country.code_iso']['label'], $_SERVER["PHP_SELF"], "country.code_iso", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 's.phone':
			print_liste_field_titre($arrayfields['s.phone']['label'], $_SERVER["PHP_SELF"], "s.phone", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 's.phone_mobile':
			print_liste_field_titre($arrayfields['s.phone_mobile']['label'], $_SERVER["PHP_SELF"], "s.phone_mobile", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 's.email':
			print_liste_field_titre($arrayfields['s.email']['label'], $_SERVER["PHP_SELF"], "s.email", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'typent.code':
			print_liste_field_titre($arrayfields['typent.code']['label'], $_SERVER["PHP_SELF"], "typent.code", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'sale_representative':
			print_liste_field_titre($arrayfields['sale_representative']['label'], $_SERVER["PHP_SELF"], "", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.date_contrat':
			print_liste_field_titre($arrayfields['c.date_contrat']['label'], $_SERVER["PHP_SELF"], "c.date_contrat", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.signed_status':
			print_liste_field_titre($arrayfields['c.signed_status']['label'], $_SERVER["PHP_SELF"], "c.signed_status", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'c.note_public':
			print_liste_field_titre($arrayfields['c.note_public']['label'], $_SERVER["PHP_SELF"], "c.note_public", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'c.note_private':
			print_liste_field_titre($arrayfields['c.note_private']['label'], $_SERVER["PHP_SELF"], "c.note_private", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'c.datec':
			print_liste_field_titre($arrayfields['c.datec']['label'], $_SERVER["PHP_SELF"], "c.datec", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'c.tms':
			print_liste_field_titre($arrayfields['c.tms']['label'], $_SERVER["PHP_SELF"], "c.tms", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'lower_planned_end_date':
			print_liste_field_titre($arrayfields['lower_planned_end_date']['label'], $_SERVER["PHP_SELF"], "lower_planned_end_date", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;	// For the column action
			break;
		case 'status':
			print_liste_field_titre($staticcontratligne->LibStatut(0, 3, -1, 'class="nochangebackground"'), '', '', '', '', 'width="16"');
			$totalarray['nbfield']++;	// For the column action
			print_liste_field_titre($staticcontratligne->LibStatut(4, 3, 0, 'class="nochangebackground"'), '', '', '', '', 'width="16"');
			$totalarray['nbfield']++;	// For the column action
			print_liste_field_titre($staticcontratligne->LibStatut(4, 3, 1, 'class="nochangebackground"'), '', '', '', '', 'width="16"');
			$totalarray['nbfield']++;	// For the column action
			print_liste_field_titre($staticcontratligne->LibStatut(5, 3, -1, 'class="nochangebackground"'), '', '', '', '', 'width="16"');
			$totalarray['nbfield']++;	// For the column action
			break;
	}
}
// Hook fields
$parameters = array('arrayfields' => $arrayfields, 'param' => $param, 'sortfield' => $sortfield, 'sortorder' => $sortorder, 'totalarray' => &$totalarray);
$reshook = $hookmanager->executeHooks('printFieldListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
if (!$conf->main_checkbox_left_column) {
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
	$totalarray['nbfield']++;	// For the column action
}
print "</tr>\n";

// Loop on record
// --------------------------------------------------------------------
$i = 0;
$savnbfield = $totalarray['nbfield'];
$totalarray = array();
$totalarray['nbfield'] = 0;
$typenArray = array();
$cacheCountryIDCode = array();
$imaxinloop = ($limit ? min($num, $limit) : $num);
$showinvalidemail = getDolGlobalInt('MAIN_SHOW_INVALID_EMAIL_IN_LIST', 1); // in list, we check only syntax of emails
$showcountrylabelinlist = getDolGlobalInt('MAIN_DISPLAY_COUNTRY_LABEL_IN_LIST');	// Hidden option to show country label instead of flag

// Load the records of the page first, so data needed by all lines are loaded with one request instead of one per line
$arrayofobj = array();
$listofcontractids = array();
for ($k = 0; $k < $imaxinloop; $k++) {
	$obj = $db->fetch_object($resql);
	if (empty($obj)) {
		break;
	}
	$arrayofobj[] = $obj;
	$listofcontractids[] = (int) $obj->rowid;
}
// Number of service lines per status of the contracts of the page
$nbofservicesbycontract = array();
if (!empty($listofcontractids)) {
	$sqlnbofservices = "SELECT cd.fk_contrat,";
	$sqlnbofservices .= " SUM(".$db->ifsql("cd.statut=0", '1', '0').") as nb_initial,";
	$sqlnbofservices .= " SUM(".$db->ifsql("cd.statut=4 AND (cd.date_fin_validite IS NULL OR cd.date_fin_validite >= '".$db->idate($now)."')", '1', '0').") as nb_running,";
	$sqlnbofservices .= " SUM(".$db->ifsql("cd.statut=4 AND (cd.date_fin_validite IS NOT NULL AND cd.date_fin_validite < '".$db->idate($now)."')", '1', '0').") as nb_expired,";
	$sqlnbofservices .= " SUM(".$db->ifsql("cd.statut=4 AND (cd.date_fin_validite IS NOT NULL AND cd.date_fin_validite < '".$db->idate($now - $conf->contract->services->expires->warning_delay)."')", '1', '0').") as nb_late,";
	$sqlnbofservices .= " SUM(".$db->ifsql("cd.statut=5", '1', '0').") as nb_closed";
	$sqlnbofservices .= " FROM ".MAIN_DB_PREFIX."contratdet as cd";
	$sqlnbofservices .= " WHERE cd.fk_contrat IN (".$db->sanitize(implode(',', $listofcontractids)).")";
	$sqlnbofservices .= " GROUP BY cd.fk_contrat";
	$resqlnbofservices = $db->query($sqlnbofservices);
	if ($resqlnbofservices) {
		while ($objnbofservices = $db->fetch_object($resqlnbofservices)) {
			$nbofservicesbycontract[(int) $objnbofservices->fk_contrat] = $objnbofservices;
		}
		$db->free($resqlnbofservices);
	} else {
		dol_print_error($db);
	}
}
// Sales representatives of the thirdparties of the page
$salesrepresentativesbysoc = array();
if (!empty($arrayfields['sale_representative']['checked']) && !empty($arrayofobj)) {
	$salesrepresentativesbysoc = $socstatic->getSalesRepresentativesOfThirdparties(array_column($arrayofobj, 'socid'));
	if (!is_array($salesrepresentativesbysoc)) {
		$salesrepresentativesbysoc = array();
	}
}

while ($i < $imaxinloop) {
	$obj = (empty($arrayofobj[$i]) ? null : $arrayofobj[$i]);
	if (empty($obj)) {
		break; // Should not happen
	}

	// Number of service lines per status (null if the contract has no line, like the previous subrequests did)
	$nbofservices = (empty($nbofservicesbycontract[(int) $obj->rowid]) ? null : $nbofservicesbycontract[(int) $obj->rowid]);
	$obj->nb_initial = ($nbofservices ? $nbofservices->nb_initial : null);
	$obj->nb_running = ($nbofservices ? $nbofservices->nb_running : null);
	$obj->nb_expired = ($nbofservices ? $nbofservices->nb_expired : null);
	$obj->nb_late = ($nbofservices ? $nbofservices->nb_late : null);
	$obj->nb_closed = ($nbofservices ? $nbofservices->nb_closed : null);

	$contracttmp->ref = $obj->ref;
	$contracttmp->id = $obj->rowid;
	$contracttmp->ref_customer = $obj->ref_customer;
	$contracttmp->ref_supplier = $obj->ref_supplier;

	$contracttmp->nbofserviceswait = $obj->nb_initial;
	$contracttmp->nbofservicesopened = $obj->nb_running;
	$contracttmp->nbofservicesexpired = $obj->nb_expired;
	$contracttmp->nbofservicesclosed = $obj->nb_closed;
	$contracttmp->signed_status = $obj->signed_status;

	$socstatic->id = $obj->socid;
	$socstatic->name = $obj->name;
	$socstatic->name_alias = $obj->name_alias;
	$socstatic->email = $obj->email;
	$socstatic->status = $obj->company_status;
	$socstatic->logo = $obj->company_logo;
	$socstatic->country_id = $obj->country_id;
	$socstatic->country_code = '';
	$socstatic->country = '';

	if ($obj->country_id > 0) {
		if (!isset($cacheCountryIDCode[$obj->country_id]['code'])) {
			$tmparray = getCountry($obj->country_id, 'all');
			$cacheCountryIDCode[$obj->country_id] = array('code' => empty($tmparray['code']) ? '' : $tmparray['code'], 'label' => empty($tmparray['label']) ? '' : $tmparray['label']);
		}
		$socstatic->country_code = $cacheCountryIDCode[$obj->country_id]['code'];
		$socstatic->country = $cacheCountryIDCode[$obj->country_id]['label'];
	}

	if ($mode == 'kanban') {
		if ($i == 0) {
			print '<tr class="trkanban"><td colspan="'.$savnbfield.'">';
			print '<div class="box-flex-container kanban">';
		}
		// Output Kanban
		$arraydata = array();
		$arraydata['thirdparty'] = $socstatic;
		$arraydata['selected'] = in_array($obj->rowid, $arrayofselected);
		$contracttmp->date_contrat = $obj->date_contrat;
		print $contracttmp->getKanbanView('', $arraydata);
		if ($i == ($imaxinloop - 1)) {
			print '</div>';
			print '</td></tr>';
		}
	} else {
		// Show here line of result
		print '<tr data-rowid="'.$object->id.'" class="oddeven row-with-select">';
		// Action column
		if ($conf->main_checkbox_left_column) {
			print '<td class="nowrap center">';
			if ($massactionbutton || $massaction) {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
				$selected = 0;
				if (in_array($obj->rowid, $arrayofselected)) {
					$selected = 1;
				}
				print '<input id="cb'.$obj->rowid.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->rowid.'"'.($selected ? ' checked="checked"' : '').'>';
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
			switch ($key) {
				// Technical ID
				case 'c.rowid':
					print '<td class="center" data-key="id">'.((int) $obj->rowid).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Ref
				case 'c.ref':
					print '<td class="nowraponall">';
					print $contracttmp->getNomUrl(1);
					if ($obj->nb_late) {
						print img_warning($langs->trans("Late"));
					}
					if (!empty($obj->note_private) || !empty($obj->note_public)) {
						print ' <span class="note">';
						print '<a href="'.DOL_URL_ROOT.'/core/note.php?element=contrat&id='.$obj->rowid.'&save_lastsearch_values=1">'.img_picto($langs->trans("ViewPrivateNote"), 'note').'</a>';
						print '</span>';
					}

					$filename = dol_sanitizeFileName($obj->ref);
					$filedir = $conf->contrat->multidir_output[$obj->entity].'/'.dol_sanitizeFileName($obj->ref);
					$urlsource = $_SERVER['PHP_SELF'].'?id='.$obj->rowid;
					print $formfile->getDocumentsLink($contracttmp->element, $filename, $filedir);
					print '</td>';

					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Ref thirdparty
				case 'c.ref_customer':
					print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag(dol_string_nohtmltag($contracttmp->getFormatedCustomerRef($obj->ref_customer))).'">'.$contracttmp->getFormatedCustomerRef($obj->ref_customer).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				case 'c.ref_supplier':
					print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->ref_supplier).'">'.dol_escape_htmltag($obj->ref_supplier).'</td>';
					break;
				case 'c.label':
					print '<td class="nowrap tdoverflowmax125" title="'.dol_escape_htmltag($obj->label).'">';
					print dol_escape_htmltag($obj->label);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				case 'c.fk_contract_type':
					$contractTypeLabels = array(0 => $langs->trans('CustomerContract'), 1 => $langs->trans('SupplierContract'));
					print '<td>'.dol_escape_htmltag($contractTypeLabels[(int) $obj->fk_contract_type] ?? '').'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Project ref
				case 'p.ref':
					// When the project label column is not displayed, we show the project label under the project ref
					$showprojectlabelunderref = (empty($arrayfields['p.title']['checked']) && (string) $obj->project_label !== '');
					print '<td class="tdoverflowmax150'.($showprojectlabelunderref ? ' tdlineheightsmall' : '').'">';
					if ($obj->project_id > 0) {
						$projectstatic->id = $obj->project_id;
						$projectstatic->ref = $obj->project_ref;
						$projectstatic->title = $obj->project_label;
						print $projectstatic->getNomUrl(1);
						if ($showprojectlabelunderref) {
							print '<div class="tdoverflowmax150 lineheightsmall" title="'.dolPrintLabelForAttribute($obj->project_label).'"><span class="spantitle">'.dolPrintLabel($obj->project_label).'</span></div>';
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Project label
				case 'p.title':
					print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->project_label).'">';
					if ($obj->project_id > 0) {
						print '<span class="spantitle">'.dol_escape_htmltag($obj->project_label).'</span>';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				case 's.nom':
					print '<td class="tdoverflowmax150">';
					if ($obj->socid > 0) {
						// TODO Use a cache for this string
						print $socstatic->getNomUrl(1, '');
					}
					print '</td>';
					break;
				// Alias name
				case 's.name_alias':
					print '<td class="tdoverflowmax150" title="'.dolPrintHTMLForAttribute($obj->name_alias).'">';
					print '<span class="spantitle">'.dolPrintHTML($obj->name_alias).'</span>';
					print '</td>';
					break;
				// Town
				case 's.town':
					print '<td class="nocellnopadd">';
					print $obj->town;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Zip
				case 's.zip':
					print '<td class="center nocellnopadd">';
					print $obj->zip;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// State
				case 'state.nom':
					print "<td>".$obj->state_name."</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Country
				case 'country.code_iso':
					print '<td class="center tdoverflowmax100" title="'.dolPrintHTMLForAttribute($socstatic->country).'">';
					if (!empty($socstatic->country_code) && !$showcountrylabelinlist) {
						print picto_from_langcode($socstatic->country_code, 'title="'.dolPrintHTMLForAttribute($socstatic->country).'"', 1);
					} else {
						print dolPrintHTML($socstatic->country);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Phone
				case 's.phone':
					print '<td class="nowraponall">'.dol_print_phone($obj->phone, $socstatic->country_code, 0, $socstatic->id, 'AC_TEL', ' ', 'phone', '', 0, '', 2).'</td>';
					break;
				// Phone mobile
				case 's.phone_mobile':
					print '<td class="nowraponall">'.dol_print_phone($obj->phone_mobile, $socstatic->country_code, 0, $socstatic->id, 'AC_TEL', ' ', 'mobile', '', 0, '', 2).'</td>';
					break;
				// Email
				case 's.email':
					print '<td class="tdoverflowmax200" title="'.dolPrintHTMLForAttribute((string) $obj->email).'">'.dol_print_email((string) $obj->email, 0, $obj->socid, 1, 0, $showinvalidemail, 1).'</td>';
					break;
				// Type ent
				case 'typent.code':
					print '<td class="center">';
					if (count($typenArray) == 0) {
						$typenArray = $formcompany->typent_array(1);
					}
					print $typenArray[$obj->typent_code] ?? '';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				case 'sale_representative':
					// Sales representatives
					print '<td>';
					if ($obj->socid > 0) {
						// Sales representatives were loaded before the loop for all thirdparties of the page
						$listsalesrepresentatives = (empty($salesrepresentativesbysoc[$obj->socid]) ? array() : $salesrepresentativesbysoc[$obj->socid]);
						$nbofsalesrepresentative = count($listsalesrepresentatives);
						if ($nbofsalesrepresentative > 6) {
							// We print only number
							print $nbofsalesrepresentative;
						} elseif ($nbofsalesrepresentative > 0) {
							$userstatic = new User($db);
							$j = 0;
							foreach ($listsalesrepresentatives as $salesrep) {
								$userstatic->id = $salesrep['id'];
								$userstatic->lastname = $salesrep['lastname'];
								$userstatic->firstname = $salesrep['firstname'];
								$userstatic->email = $salesrep['email'];
								$userstatic->status = $salesrep['statut'];
								$userstatic->entity = $salesrep['entity'];
								$userstatic->photo = $salesrep['photo'];
								$userstatic->login = $salesrep['login'];
								$userstatic->phone = $salesrep['phone'];
								$userstatic->job = $salesrep['job'];
								$userstatic->gender = $salesrep['gender'];

								//print '<div class="float">':
								print ($nbofsalesrepresentative < 2) ? $userstatic->getNomUrl(-1, '', 0, 0, 12) : $userstatic->getNomUrl(-2);
								$j++;
								if ($j < $nbofsalesrepresentative) {
									print ' ';
								}
								//print '</div>';
							}
						}
						//else print $langs->trans("NoSalesRepresentativeAffected");
					} else {
						print '&nbsp;';
					}
					print '</td>';
					break;
				// Date
				case 'c.date_contrat':
					print '<td class="center">'.dol_print_date($db->jdate($obj->date_contrat), 'day', 'tzserver').'</td>';
					break;
				// Signed Status
				case 'c.signed_status':
					print '<td class="center">'.$contracttmp->getLibSignedStatus(5).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// public note
				case 'c.note_public':
					print '<td class="center">'.$obj->note_public.'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// private note
				case 'c.note_private':
					print '<td class="center">'.$obj->note_private.'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Date creation
				case 'c.datec':
					print '<td class="center nowrap celldateheight">';
					print dolPrintDates($db->jdate($obj->date_creation));
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Date modification
				case 'c.tms':
					print '<td class="center nowrap celldateheight">';
					print dolPrintDates($db->jdate($obj->date_modification));
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Date lower end date
				case 'lower_planned_end_date':
					print '<td class="center nowrapforall">';
					print dol_print_date($db->jdate($obj->lower_planned_end_date), 'day', 'tzuser');
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Status
				case 'status':
					print '<td class="center">'.($obj->nb_initial > 0 ? $obj->nb_initial : '').'</td>';
					print '<td class="center">'.($obj->nb_running > 0 ? $obj->nb_running : '').'</td>';
					print '<td class="center">'.($obj->nb_expired > 0 ? $obj->nb_expired : '').'</td>';
					print '<td class="center">'.($obj->nb_closed > 0 ? $obj->nb_closed : '').'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
						$totalarray['nbfield']++;
						$totalarray['nbfield']++;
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
				if (in_array($obj->rowid, $arrayofselected)) {
					$selected = 1;
				}
				print '<input id="cb'.$obj->rowid.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->rowid.'"'.($selected ? ' checked="checked"' : '').'>';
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
	$colspan = 4;	// Include the 4 columns of status
	foreach ($arrayfields as $key => $val) {
		if (!empty($val['checked'])) {
			$colspan++;
		}
	}
	print '<tr><td colspan="'.$colspan.'"><span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span></td></tr>';
}

$db->free($resql);

$parameters = array('arrayfields' => $arrayfields, 'sql' => $sql);
$reshook = $hookmanager->executeHooks('printFieldListFooter', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;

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
$genallowed = $permissiontoread;
$delallowed = $permissiontoadd;

print $formfile->showdocuments('massfilesarea_contract', '', $filedir, $urlsource, 0, $delallowed, '', 1, 1, 0, 48, 1, $param, $title, '', '', '', null, $hidegeneratedfilelistifempty);


llxFooter();
$db->close();
