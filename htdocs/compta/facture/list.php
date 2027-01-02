<?php
/* Copyright (C) 2002-2006	Rodolphe Quiedeville	<rodolphe@quiedeville.org>
 * Copyright (C) 2004		Eric Seigne				<eric.seigne@ryxeo.com>
 * Copyright (C) 2004-2016	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2005		Marc Barilley / Ocebo	<marc@ocebo.com>
 * Copyright (C) 2005-2015	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2006		Andre Cianfarani		<acianfa@free.fr>
 * Copyright (C) 2010-2020	Juanjo Menent			<jmenent@2byte.es>
 * Copyright (C) 2012		Christophe Battarel		<christophe.battarel@altairis.fr>
 * Copyright (C) 2013		Florian Henry			<florian.henry@open-concept.pro>
 * Copyright (C) 2013		Cédric Salvador			<csalvador@gpcsolutions.fr>
 * Copyright (C) 2015		Jean-François Ferry		<jfefe@aternatik.fr>
 * Copyright (C) 2015-2022	Ferran Marcet			<fmarcet@2byte.es>
 * Copyright (C) 2017		Josep Lluís Amador		<joseplluis@lliuretic.cat>
 * Copyright (C) 2018		Charlene Benke			<charlie@patas-monkey.com>
 * Copyright (C) 2019-2026	Alexandre Spangaro		<alexandre@inovea-conseil.com>
 * Copyright (C) 2021-2024	Anthony Berton			<anthony.berton@bb2a.fr>
 * Copyright (C) 2023		Nick Fragoulis
 * Copyright (C) 2023		Joachim Kueter			<git-jk@bloxera.com>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024		Solution Libre SAS		<contact@solution-libre.fr>
 * Copyright (C) 2024		William Mead			<william.mead@manchenumerique.fr>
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
 *	\file       htdocs/compta/facture/list.php
 *	\ingroup    invoice
 *	\brief      List of customer invoices
 */

// Load Dolibarr environment
require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var ExtraFields $extrafields
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmargin.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/invoice.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/modules_facture.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture-rec.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
if (isModEnabled('order')) {
	require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
}
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcategory.class.php';
}

// Load translation files required by the page
$langs->loadLangs(array('banks', 'bills', 'companies', 'products', 'categories', 'cashdesk'));

$search_all = trim(GETPOST('search_all', 'alphanohtml'));

// Get Parameters
$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$show_files = GETPOSTINT('show_files');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$optioncss = GETPOST('optioncss', 'alpha');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'invoicelist';
$mode = GETPOST('mode', 'aZ'); // The output mode ('list', 'kanban', 'hierarchy', 'calendar', ...)

if ($contextpage == 'poslist') {
	$optioncss = 'print';
}

$id = (GETPOSTINT('id') ? GETPOSTINT('id') : GETPOSTINT('facid')); // For backward compatibility
$ref = GETPOST('ref', 'alpha');
$socid = GETPOSTINT('socid');

$userid = GETPOSTINT('userid');
$search_id = GETPOST('search_id', 'alpha');
$search_ref = GETPOST('sf_ref') ? GETPOST('sf_ref', 'alpha') : GETPOST('search_ref', 'alpha');
$search_refcustomer = GETPOST('search_refcustomer', 'alpha');
$search_type = GETPOST('search_type', 'intcomma');
$search_subtype = GETPOST('search_subtype', 'intcomma');
$search_project_ref = GETPOST('search_project_ref', 'alpha');
$search_project = GETPOST('search_project', 'alpha');
$search_company = GETPOST('search_company', 'alpha');
$search_company_alias = GETPOST('search_company_alias', 'alpha');
$search_parent_name = trim(GETPOST('search_parent_name', 'alphanohtml'));
$search_montant_ht = GETPOST('search_montant_ht', 'alpha');
$search_montant_vat = GETPOST('search_montant_vat', 'alpha');
$search_montant_localtax1 = GETPOST('search_montant_localtax1', 'alpha');
$search_montant_localtax2 = GETPOST('search_montant_localtax2', 'alpha');
$search_montant_ttc = GETPOST('search_montant_ttc', 'alpha');
$search_login = GETPOST('search_login', 'alpha');
$search_multicurrency_code = GETPOST('search_multicurrency_code', 'alpha');
$search_multicurrency_tx = GETPOST('search_multicurrency_tx', 'alpha');
$search_multicurrency_montant_ht = GETPOST('search_multicurrency_montant_ht', 'alpha');
$search_multicurrency_montant_vat = GETPOST('search_multicurrency_montant_vat', 'alpha');
$search_multicurrency_montant_ttc = GETPOST('search_multicurrency_montant_ttc', 'alpha');
$search_dispute_status = GETPOST('search_dispute_status', 'intcomma');
$search_status = GETPOST('search_status', 'array:intcomma');
// if (empty($search_status) && GETPOSTISSET('search_status')) {
// 	// The parameter exists in the URL but was not recognized as an array.
// 	$search_status = GETPOST('search_status', 'intcomma');
// 	if ($search_status !== '' && $search_status !== '-1') {
// 		$search_status = array($search_status);
// 	} else {
// 		$search_status = '';
// 	}
// } elseif (is_array($search_status) && count($search_status) == 0) {
// 	$search_status = '';
// }
$search_paymentmode = GETPOST('search_paymentmode', 'intcomma');
$search_paymentterms = GETPOST('search_paymentterms', 'intcomma');
$search_bankaccount = GETPOST('search_bankaccount', 'intcomma');
$search_fk_input_reason = GETPOSTINT('search_fk_input_reason');
$search_module_source = GETPOST('search_module_source', 'alpha');
$search_pos_source = GETPOST('search_pos_source', 'alpha');
$search_town = GETPOST('search_town', 'alpha');
$search_zip = GETPOST('search_zip', 'alpha');
$search_state = GETPOST("search_state");
$search_country = GETPOST("search_country", 'aZ09');
$search_customer_code = GETPOST("search_customer_code", 'alphanohtml');
$search_type_thirdparty = GETPOST("search_type_thirdparty", 'intcomma');
$search_user = GETPOST('search_user', 'intcomma');
$search_sale = GETPOST('search_sale', 'intcomma');

$search_date_startday = GETPOSTINT('search_date_startday');
$search_date_startmonth = GETPOSTINT('search_date_startmonth');
$search_date_startyear = GETPOSTINT('search_date_startyear');
$search_date_endday = GETPOSTINT('search_date_endday');
$search_date_endmonth = GETPOSTINT('search_date_endmonth');
$search_date_endyear = GETPOSTINT('search_date_endyear');
$search_date_start = GETPOSTDATE('search_date_start', 'getpost'); // Use tzserver because date invoice is a date without hour
$search_date_end = GETPOSTDATE('search_date_end', 'getpostend');

$search_date_valid_startday = GETPOSTINT('search_date_valid_startday');
$search_date_valid_startmonth = GETPOSTINT('search_date_valid_startmonth');
$search_date_valid_startyear = GETPOSTINT('search_date_valid_startyear');
$search_date_valid_endday = GETPOSTINT('search_date_valid_endday');
$search_date_valid_endmonth = GETPOSTINT('search_date_valid_endmonth');
$search_date_valid_endyear = GETPOSTINT('search_date_valid_endyear');
$search_date_valid_start = GETPOSTDATE('search_date_valid_start', 'getpost');
$search_date_valid_end = GETPOSTDATE('search_date_valid_end', 'getpostend');
$search_note_private = GETPOST('search_note_private', 'alpha');
$search_note_public = GETPOST('search_note_public', 'alpha');

$search_datelimit_startday = GETPOSTINT('search_datelimit_startday');
$search_datelimit_startmonth = GETPOSTINT('search_datelimit_startmonth');
$search_datelimit_startyear = GETPOSTINT('search_datelimit_startyear');
$search_datelimit_endday = GETPOSTINT('search_datelimit_endday');
$search_datelimit_endmonth = GETPOSTINT('search_datelimit_endmonth');
$search_datelimit_endyear = GETPOSTINT('search_datelimit_endyear');
$search_datelimit_start = GETPOSTDATE('search_datelimit_start', 'getpost'); // Use tzserver because date invoice is a date without hour
$search_datelimit_end = GETPOSTDATE('search_datelimit_end', 'getpostend');


$search_datec_start = GETPOSTDATE('search_datec_start', 'getpost', 'tzuserrel');
$search_datec_end = GETPOSTDATE('search_datec_end', 'getpostend', 'tzuserrel');
$search_datem_start = GETPOSTDATE('search_datem_start', 'getpost', 'tzuserrel');
$search_datem_end = GETPOSTDATE('search_datem_end', 'getpostend', 'tzuserrel');

$search_categ_cus = GETPOST("search_categ_cus", 'intcomma');
$searchCategoryInvoiceOperator = 0;
if (GETPOSTISSET('formfilteraction')) {
	$searchCategoryInvoiceOperator = GETPOSTINT('search_category_invoice_operator');
} elseif (getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT')) {
	$searchCategoryInvoiceOperator = getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT');
}
$searchCategoryInvoiceList = GETPOST('search_category_invoice_list', 'array:int');
// to dump type seen by phpstan during analyse
// \PHPStan\dumpType($searchCategoryInvoiceList);
$search_product_category = GETPOST('search_product_category', 'intcomma');
$search_fac_rec_source_title = GETPOST("search_fac_rec_source_title", 'alpha');
$search_fk_fac_rec_source = GETPOST('search_fk_fac_rec_source', 'int');
$search_import_key  = trim(GETPOST("search_import_key", "alpha"));
$search_situation_cycle_ref = GETPOST('search_situation_cycle_ref', 'alpha');
$search_situation_counter = GETPOST('search_situation_counter', 'alpha');
$search_situation_final = GETPOST('search_situation_final', 'intcomma');

$search_option = GETPOST('search_option');
if ($search_option == 'late') {
	$search_status = array('1');
}

$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT("page");
if (empty($page) || $page < 0 || GETPOST('button_search', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	// If $page is not defined, or '' or -1 or if we click on clear filters
	$page = 0;
}

if ($contextpage == 'poslist' && !GETPOSTISSET('limit')) {
	$limit = 5;
}

$offset = $limit * $page;
if (!$sortorder && getDolGlobalString('INVOICE_DEFAULT_UNPAYED_SORT_ORDER') && $search_status == '1') {
	$sortorder = getDolGlobalString('INVOICE_DEFAULT_UNPAYED_SORT_ORDER');
}
if (!$sortorder) {
	$sortorder = 'DESC';
}
if (!$sortfield) {
	$sortfield = 'f.datef,f.rowid';
}
$pageprev = $page - 1;
$pagenext = $page + 1;

$diroutputmassaction = isModEnabled('invoice') ? $conf->invoice->dir_output.'/temp/massgeneration/'.$user->id : '';

$now = dol_now();
$error = 0;
$sql = '';

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$object = new Facture($db);
$hookmanager->initHooks(array($contextpage));

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_') ?: [];

// List of fields to search into when doing a "search in all"
$fieldstosearchall = array(
	'f.ref' => 'Ref',
	'f.ref_client' => 'RefCustomer',
	'f.note_public' => 'NotePublic',
	's.nom' => "ThirdParty",
	's.code_client' => "CustomerCodeShort",
	's.name_alias' => "AliasNameShort",
	's.zip' => "Zip",
	's.town' => "Town",
	'pd.description' => 'ProductDescription',
);
if (empty($user->socid)) {
	$fieldstosearchall["f.note_private"] = "NotePrivate";
}

// Show POS fields if cashdesk or takepos module enabled or if global configuration to show POS fields on order list is enabled
$showpos = (isModEnabled('cashdesk') || isModEnabled('takepos') || getDolGlobalInt('INVOICE_SHOW_POS')) ? '1' : '0';

$checkedtypetiers = '0';
$arrayfields = array(
	'f.rowid' => array('label' => "TechnicalID", 'checked' => (getDolGlobalInt('MAIN_SHOW_TECHNICAL_ID') ? '1' : '-1'), 'enabled' => '1', 'position' => 1),
	'f.ref' => array('label' => "Ref", 'checked' => '1', 'position' => 5),
	'f.ref_client' => array('label' => "RefCustomer", 'checked' => '-1', 'position' => 10),
	'f.type' => array('label' => "Type", 'checked' => '0', 'position' => 15),
	'f.subtype' => array('label' => "InvoiceSubtype", 'checked' => '0', 'position' => 17),
	'f.datef' => array('label' => "DateInvoice", 'checked' => '1', 'position' => 20),
	'f.date_valid' => array('label' => "DateValidation", 'checked' => '0', 'position' => 22),
	'f.date_lim_reglement' => array('label' => "DateDue", 'checked' => '1', 'position' => 25),
	'f.date_closing' => array('label' => "DateClosing", 'checked' => '0', 'position' => 30),
	'p.ref' => array('label' => "ProjectRef", 'langfile' => 'projects', 'checked' => '1', 'enabled' => (isModEnabled('project') ? '1' : '0'), 'position' => 40),
	'p.title' => array('label' => "ProjectLabel", 'langfile' => 'projects', 'checked' => '0', 'enabled' => (isModEnabled('project') ? '1' : '0'), 'position' => 41),
	's.nom' => array('label' => "ThirdParty", 'checked' => '1', 'position' => 50),
	's.name_alias' => array('label' => "AliasNameShort", 'checked' => '-1', 'position' => 51),
	's.code_client' => array('label' => "CustomerCodeShort", 'checked' => '-1', 'position' => 52),
	's2.nom' => array('label' => 'ParentCompany', 'position' => 32, 'checked' => '0'),
	's.town' => array('label' => "Town", 'checked' => '-1', 'position' => 55),
	's.zip' => array('label' => "Zip", 'checked' => '-1', 'position' => 60),
	'state.nom' => array('label' => "StateShort", 'checked' => '0', 'position' => 65),
	'country.code_iso' => array('label' => "Country", 'checked' => '0', 'position' => 70),
	'typent.code' => array('label' => "ThirdPartyType", 'checked' => $checkedtypetiers, 'position' => 75),
	'f.fk_mode_reglement' => array('label' => "PaymentMode", 'checked' => '1', 'position' => 80),
	'f.fk_cond_reglement' => array('label' => "PaymentConditionsShort", 'checked' => '0', 'position' => 85),
	'ba.label' => array('label' => "DefaultBankAccount", 'langfile' => 'banks', 'checked' => '0', 'enabled' => (isModEnabled('bank') ? '1' : '0'), 'position' => 192),
	'f.fk_input_reason' => array('label' => "Source", 'checked' => 0, 'enabled' => 1, 'position' => 88),
	'f.module_source' => array('label' => "POSModule", 'langfile' => 'cashdesk', 'checked' => ($contextpage == 'poslist' ? '1' : '0'), 'enabled' => $showpos, 'position' => 90),
	'f.pos_source' => array('label' => "POSTerminal", 'langfile' => 'cashdesk', 'checked' => ($contextpage == 'poslist' ? '1' : '0'), 'enabled' => $showpos, 'position' => 91),
	'f.total_ht' => array('label' => "AmountHT", 'checked' => '1', 'position' => 95),
	'f.total_tva' => array('label' => "AmountVAT", 'checked' => '0', 'position' => 100),
	'f.total_localtax1' => array('label' => $langs->transcountry("AmountLT1", $mysoc->country_code), 'checked' => '0', 'enabled' => ($mysoc->localtax1_assuj == "1"), 'position' => 110),
	'f.total_localtax2' => array('label' => $langs->transcountry("AmountLT2", $mysoc->country_code), 'checked' => '0', 'enabled' => ($mysoc->localtax2_assuj == "1"), 'position' => 120),
	'f.total_ttc' => array('label' => "AmountTTC", 'checked' => '0', 'position' => 130),
	'dynamount_payed' => array('label' => "AlreadyPaid", 'checked' => '0', 'position' => 140),
	'rtp' => array('label' => "RemainderToPay", 'checked' => '0', 'position' => 150), // Not enabled by default because slow
	'f.multicurrency_code' => array('label' => 'Currency', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 280),
	'f.multicurrency_tx' => array('label' => 'CurrencyRate', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 285),
	'f.multicurrency_total_ht' => array('label' => 'MulticurrencyAmountHT', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 290),
	'f.multicurrency_total_vat' => array('label' => 'MulticurrencyAmountVAT', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 291),
	'f.multicurrency_total_ttc' => array('label' => 'MulticurrencyAmountTTC', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 292),
	'multicurrency_dynamount_payed' => array('label' => 'MulticurrencyAlreadyPaid', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 295),
	'multicurrency_rtp' => array('label' => 'MulticurrencyRemainderToPay', 'checked' => '0', 'enabled' => (!isModEnabled('multicurrency') ? '0' : '1'), 'position' => 296), // Not enabled by default because slow
	'total_pa' => array('label' => ((getDolGlobalString('MARGIN_TYPE') == '1') ? 'BuyingPrice' : 'CostPrice'), 'checked' => '0', 'position' => 300, 'enabled' => (!isModEnabled('margin') || !$user->hasRight('margins', 'liretous') ? '0' : '1')),
	'total_margin' => array('label' => 'Margin', 'langfile' => 'margins', 'checked' => '0', 'position' => 301, 'enabled' => (!isModEnabled('margin') || !$user->hasRight('margins', 'liretous') ? '0' : '1')),
	'total_margin_rate' => array('label' => 'MarginRate', 'langfile' => 'margins', 'checked' => '0', 'position' => 302, 'enabled' => (!isModEnabled('margin') || !$user->hasRight('margins', 'liretous') || !getDolGlobalString('DISPLAY_MARGIN_RATES') ? '0' : '1')),
	'total_mark_rate' => array('label' => 'MarkRate', 'langfile' => 'margins', 'checked' => '0', 'position' => 303, 'enabled' => (!isModEnabled('margin') || !$user->hasRight('margins', 'liretous') || !getDolGlobalString('DISPLAY_MARK_RATES') ? '0' : '1')),
	'f.datec' => array('label' => "DateCreation", 'checked' => '0', 'position' => 500),
	'f.tms' => array('type' => 'timestamp', 'label' => 'DateModificationShort', 'enabled' => '1', 'visible' => -1, 'notnull' => 1, 'position' => 502),
	'u.login' => array('label' => "UserAuthor", 'checked' => '0', 'visible' => -1, 'position' => 504),
	'sale_representative' => array('label' => "SaleRepresentativesOfThirdParty", 'checked' => '0', 'position' => 506),
	//'f.fk_user_author' =>array('type'=>'integer:User:user/class/user.class.php', 'label'=>'UserAuthor', 'enabled'=>1, 'visible'=>-1, 'position'=>506),
	//'f.fk_user_modif' =>array('type'=>'integer:User:user/class/user.class.php', 'label'=>'UserModif', 'enabled'=>1, 'visible'=>-1, 'notnull'=>-1, 'position'=>508),
	//'f.fk_user_valid' =>array('type'=>'integer:User:user/class/user.class.php', 'label'=>'UserValidation', 'enabled'=>1, 'visible'=>-1, 'position'=>510),
	//'f.fk_user_closing' =>array('type'=>'integer:User:user/class/user.class.php', 'label'=>'UserClosing', 'enabled'=>1, 'visible'=>-1, 'position'=>512),
	'f.note_public' => array('label' => 'NotePublic', 'checked' => '0', 'position' => 520, 'enabled' => (!getDolGlobalInt('MAIN_LIST_HIDE_PUBLIC_NOTES'))),
	'f.note_private' => array('label' => 'NotePrivate', 'checked' => '0', 'position' => 521, 'enabled' => (!getDolGlobalInt('MAIN_LIST_HIDE_PRIVATE_NOTES'))),
	'f.fk_fac_rec_source' => array('label' => 'GeneratedFromTemplate', 'checked' => '0', 'position' => 530, 'enabled' => '1'),
	'f.import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => '1', 'visible' => -2, 'position' => 990),
	'f.dispute_status' => array('label' => "DisputeStatus", 'checked' => '-1', 'position' => 999),
	'f.fk_statut' => array('label' => "Status", 'checked' => '1', 'position' => 1000),
);
if ($user->socid) {
	unset($arrayfields['f.note_private']);
}
if (getDolGlobalString("INVOICE_USE_SITUATION") && getDolGlobalString('INVOICE_USE_RETAINED_WARRANTY')) {
	$arrayfields['f.retained_warranty'] = array('label' => $langs->trans("RetainedWarranty"), 'checked' => '0', 'position' => 86);
}
if (getDolGlobalString("INVOICE_USE_SITUATION")) {
	$arrayfields['f.situation_cycle_ref'] = array('label' => "SituationCycleRef", 'checked' => '0', 'position' => 230);
	$arrayfields['f.situation_counter'] = array('label' => "SituationCounter", 'checked' => '0', 'position' => 235);
	$arrayfields['f.situation_final'] = array('label' => "SituationFinal", 'checked' => '0', 'position' => 240);
}

$subtypearray = $object->getArrayOfInvoiceSubtypes(0);
if (empty($subtypearray)) {
	unset($arrayfields['f.subtype']);
}

// Overwrite $arrayfields from columns into ->fields (transition before removal of $arrayoffields)
foreach ($object->fields as $key => $val) {
	// If $val['visible']==0, then we never show the field

	if (!empty($val['visible'])) {
		$visible = (int) dol_eval((string) $val['visible'], 1, 1, '1');
		$newkey = '';
		if (array_key_exists($key, $arrayfields)) {
			$newkey = $key;
		} elseif (array_key_exists('f.'.$key, $arrayfields)) {
			$newkey = 'f.'.$key;
		} elseif (array_key_exists('s.'.$key, $arrayfields)) {
			$newkey = 's.'.$key;
		}
		if ($newkey) {
			$arrayfields[$newkey] = array(
				'label' => $val['label'],
				'checked' => (($visible < 0) ? '0' : '1'),
				'enabled' => (string) (int) (abs($visible) != 3 && (bool) dol_eval((string) $val['enabled'], 1)),
				'position' => $val['position'],
				'help' => empty($val['help']) ? '' : $val['help'],
			);
		}
	}
}
// Extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_array_fields.tpl.php';
// Add hook to complete $arrayfield
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('completeArrayFields', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

// For POS context, we force some fields
if ($contextpage == 'poslist') {
	$arrayfields["f.module_source"]['checked'] = 1;
	$arrayfields["f.pos_source"]['checked'] = 1;
	$arrayfields["f.date_lim_reglement"]['checked'] = 0;
	$arrayfields["f.total_ttc"]['checked'] = 1;
	$arrayfields["f.tms"]['checked'] = 1;
	$arrayfields["p.ref"]['checked'] = 0;
}

// Change position of fields in arrayfield and object
include DOL_DOCUMENT_ROOT.'/core/tpl/arrayfield_object_position_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields = dol_sort_array($arrayfields, 'position');


// Check only if it's an internal user, external users are already filtered by $socid
if (empty($user->socid) && !$user->hasRight('societe', 'client', 'voir')) {
	$search_sale = $user->id;
}

// Security check
$fieldid = (!empty($ref) ? 'ref' : 'rowid');
if (!empty($user->socid)) {
	$socid = $user->socid;
}
if (empty($user->socid) && !$user->hasRight('societe', 'client', 'voir')) {
	$search_sale = $user->id;
}

$result = restrictedArea($user, 'facture', $id, '', '', 'fk_soc', $fieldid);


/*
 * Actions
 */

if (GETPOST('cancel', 'alpha')) {
	$action = 'list';
	$massaction = '';
}
$massactionstoclearmassactionvalue = array('presend', 'confirm_presend');
$parameters = array();
$reshook = $hookmanager->executeHooks('addMoreMassActionsToClearMassActionValue', $parameters, $object, $action);

if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
} else {
	if (!empty($hookmanager->resArray)) {
		if (isset($hookmanager->resArray['massactionstoclearmassactionvalue'])) {
				$massactionstoclearmassactionvalue = array_merge($massactionstoclearmassactionvalue, $hookmanager->resArray['massactionstoclearmassactionvalue']);
		}
	}
}

if (!GETPOST('confirmmassaction', 'alpha') && !in_array($massaction, $massactionstoclearmassactionvalue)) {
		$massaction = '';
}


$parameters = array('socid' => $socid, 'arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}


include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

// Do we click on purge search criteria ?
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) { // All tests are required to be compatible with all browsers
	$search_user = '';
	$search_sale = '';
	$search_product_category = '';
	$searchCategoryInvoiceList = array();
	$search_id = '';
	$search_ref = '';
	$search_refcustomer = '';
	$search_type = '';
	$search_subtype = '';
	$search_project_ref = '';
	$search_project = '';
	$search_company = '';
	$search_company_alias = '';
	$search_parent_name = '';
	$search_montant_ht = '';
	$search_montant_vat = '';
	$search_montant_localtax1 = '';
	$search_montant_localtax2 = '';
	$search_montant_ttc = '';
	$search_login = '';
	$search_multicurrency_code = '';
	$search_multicurrency_tx = '';
	$search_multicurrency_montant_ht = '';
	$search_multicurrency_montant_vat = '';
	$search_multicurrency_montant_ttc = '';
	$search_dispute_status = '';
	$search_status = [];
	$search_paymentmode = '';
	$search_paymentterms = '';
	$search_bankaccount = '';
	$search_fk_input_reason = '';
	$search_module_source = '';
	$search_pos_source = '';
	$search_town = '';
	$search_zip = '';
	$search_state = '';
	$search_country = '';
	$search_type_thirdparty = '';
	$search_customer_code = '';
	$search_date_startday = '';
	$search_date_startmonth = '';
	$search_date_startyear = '';
	$search_date_endday = '';
	$search_date_endmonth = '';
	$search_date_endyear = '';
	$search_date_start = '';
	$search_date_end = '';
	$search_date_valid_startday = '';
	$search_date_valid_startmonth = '';
	$search_date_valid_startyear = '';
	$search_date_valid_endday = '';
	$search_date_valid_endmonth = '';
	$search_date_valid_endyear = '';
	$search_date_valid_start = '';
	$search_date_valid_end = '';
	$search_datelimit_startday = '';
	$search_datelimit_startmonth = '';
	$search_datelimit_startyear = '';
	$search_datelimit_endday = '';
	$search_datelimit_endmonth = '';
	$search_datelimit_endyear = '';
	$search_datelimit_start = '';
	$search_datelimit_end = '';

	$search_datec_start = '';
	$search_datec_end = '';

	$search_datem_start = '';
	$search_datem_end = '';

	$search_fac_rec_source_title = '';
	$search_option = '';
	$search_import_key = '';
	$search_situation_cycle_ref = '';
	$search_situation_counter = '';
	$search_situation_final = '';
	$search_categ_cus = 0;

	$search_all = '';
	$toselect = array();
	$search_array_options = array();
}

if (empty($reshook)) {
	$objectclass = 'Facture';
	$objectlabel = 'Invoices';
	$permissiontoread = $user->hasRight("facture", "lire");
	$permissiontoadd = $user->hasRight("facture", "creer");
	$permissiontodelete = $user->hasRight("facture", "supprimer");
	$uploaddir = $conf->invoice->dir_output;
	include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';
}

if ($action == 'makepayment_confirm' && $confirm == 'yes' && $user->hasRight('facture', 'paiement')) {
	require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
	$arrayofselected = is_array($toselect) ? $toselect : array();
	if (!empty($arrayofselected)) {
		$bankid = GETPOSTINT('bankid');
		$paiementid = GETPOSTINT('paiementid');
		$note_private = GETPOST('note_private', 'restricthtml');
		$paiementdate = dol_mktime(12, 0, 0, GETPOSTINT('datepaimentmonth'), GETPOSTINT('datepaimentday'), GETPOSTINT('datepaimentyear'));
		if (empty($paiementdate)) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Date")), null, 'errors');
			$error++;
			$action = 'makepayment';
		}

		if (!$error) {
			foreach ($arrayofselected as $toselectid) {
				$errorpayment = 0;
				$facture = new Facture($db);
				$result = $facture->fetch($toselectid);

				$db->begin();

				if ($result < 0) {
					setEventMessage($facture->error, 'errors');
					$errorpayment++;
				} elseif (!checkUserAccessToObject($user, array('facture'), $facture, 'facture', '', 'fk_soc', 'rowid')) {
					// Check the user can access this invoice (external users, sales representatives restrictions)
					setEventMessages($langs->trans("ErrorForbidden"), null, 'errors');
					$errorpayment++;
				} else {
					if ($facture->type != Facture::TYPE_CREDIT_NOTE && $facture->status == Facture::STATUS_VALIDATED && $facture->paye == 0) {
						// Get both the base-currency and invoice-currency paid amount in a single query
						$sommePaiement = $facture->getSommePaiement(-1);
						$paiementAmount = $sommePaiement['alreadypaid'];

						$totalcreditnotes = $facture->getSumCreditNotesUsed();
						$totaldeposits = $facture->getSumDepositsUsed();

						$totalallpayments = $paiementAmount + $totalcreditnotes + $totaldeposits;
						$remaintopay = (float) price2num($facture->total_ttc - $totalallpayments);

						// Remain to pay in the invoice currency (may differ from $remaintopay when multicurrency is used)
						$multicurrency_remaintopay = (float) price2num($facture->multicurrency_total_ttc - $sommePaiement['alreadypaid_multicurrency']);

						// hook to finalize the remaining amount, considering e.g. cash discount agreements
						$parameters = array('remaintopay' => $remaintopay, 'multicurrency_remaintopay' => $multicurrency_remaintopay);
						$reshook = $hookmanager->executeHooks('finalizeAmountOfInvoice', $parameters, $facture, $action); // Note that $action and $object may have been modified by some hooks
						if ($reshook > 0) {
							if (!empty($remain = (float) $hookmanager->resArray['remaintopay'])) {
								$remaintopay = $remain;
							}
							if (!empty($multicurrency_remain = $hookmanager->resArray['multicurrency_remaintopay'])) {
								$multicurrency_remaintopay = $multicurrency_remain;
							}
						} elseif ($reshook < 0) {
							$error++;
							setEventMessages($facture->ref.' '.$langs->trans("ProcessingError"), $hookmanager->errors, 'errors');
						}

						if ($remaintopay != 0) {
							$resultBank = $facture->setBankAccount($bankid);
							if ($resultBank < 0) {
								setEventMessages($facture->error, null, 'errors');
								$errorpayment++;
							} else {
								$paiement = new Paiement($db);
								$paiement->datepaye = $paiementdate;
								$paiement->amounts[$facture->id] = $remaintopay; // Array with all payments dispatching with invoice id
								$paiement->multicurrency_amounts[$facture->id] = (float) $multicurrency_remaintopay;
								$paiement->paiementid = $paiementid;
								$paiement->note_private = $note_private;
								$paiement_id = $paiement->create($user, 1, $facture->thirdparty);
								if ($paiement_id < 0) {
									$langs->load("errors");
									setEventMessages($facture->ref.' '.$langs->trans($paiement->error), $paiement->errors, 'errors');
									$errorpayment++;
								} else {
									$result = $paiement->addPaymentToBank($user, 'payment', '', $bankid, '', '');
									if ($result < 0) {
										$langs->load("errors");
										setEventMessages($facture->ref.' '.$langs->trans($paiement->error), $paiement->errors, 'errors');
										$errorpayment++;
									}
								}
							}
						} else {
							setEventMessage($langs->trans('NoPaymentAvailable', $facture->ref), 'warnings');
							$errorpayment++;
						}
					} else {
						setEventMessage($langs->trans('BulkPaymentNotPossibleForInvoice', $facture->ref), 'warnings');
						$errorpayment++;
					}
				}

				if (empty($errorpayment)) {
					setEventMessage($langs->trans('PaymentRegisteredAndInvoiceSetToPaid', $facture->ref));
					$db->commit();
				} else {
					$db->rollback();
				}
			}
		}
	}
} elseif ($massaction == 'withdrawrequest') {
	$langs->load("withdrawals");

	if (!$user->hasRight('prelevement', 'bons', 'creer')) {
		$error++;
		setEventMessages($langs->trans("NotEnoughPermissions"), null, 'errors');
	} else {
		//Checking error
		$error = 0;

		$arrayofselected = is_array($toselect) ? $toselect : array();
		$listofbills = array();
		foreach ($arrayofselected as $toselectid) {
			$objecttmp = new Facture($db);
			$result = $objecttmp->fetch($toselectid);
			if ($result > 0) {
				$totalpaid = $objecttmp->getSommePaiement();
				$totalcreditnotes = $objecttmp->getSumCreditNotesUsed();
				$totaldeposits = $objecttmp->getSumDepositsUsed();
				$objecttmp->resteapayer = price2num($objecttmp->total_ttc - $totalpaid - $totalcreditnotes - $totaldeposits, 'MT');

				// hook to finalize the remaining amount, considering e.g. cash discount agreements
				$parameters = array('remaintopay' => $objecttmp->resteapayer);
				$reshook = $hookmanager->executeHooks('finalizeAmountOfInvoice', $parameters, $objecttmp, $action); // Note that $action and $object may have been modified by some hooks
				if ($reshook > 0) {
					if (!empty($remaintopay = $hookmanager->resArray['remaintopay'])) {
						$objecttmp->resteapayer = $remaintopay;
					}
				} elseif ($reshook < 0) {
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("ProcessingError"), $hookmanager->errors, 'errors');
				}

				if ($objecttmp->statut == Facture::STATUS_DRAFT) {
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("Draft"), $objecttmp->errors, 'errors');
				} elseif ($objecttmp->paye || $objecttmp->resteapayer == 0) {
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("AlreadyPaid"), $objecttmp->errors, 'errors');
				} elseif ($objecttmp->resteapayer < 0) {
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("AmountMustBePositive"), $objecttmp->errors, 'errors');
				}

				$rsql = "SELECT pfd.rowid, pfd.traite, pfd.date_demande as date_demande";
				$rsql .= " , pfd.date_traite as date_traite";
				$rsql .= " , pfd.amount";
				$rsql .= " , u.rowid as user_id, u.lastname, u.firstname, u.login";
				$rsql .= " FROM ".MAIN_DB_PREFIX."prelevement_demande as pfd";
				$rsql .= " , ".MAIN_DB_PREFIX."user as u";
				$rsql .= " WHERE fk_facture = ".((int) $objecttmp->id);
				$rsql .= " AND pfd.fk_user_demande = u.rowid";
				$rsql .= " AND pfd.traite = 0";
				$rsql .= " ORDER BY pfd.date_demande DESC";

				$numprlv = 0;
				$result_sql = $db->query($rsql);
				if ($result_sql) {
					$numprlv = $db->num_rows($result_sql);
				}

				if ($numprlv > 0) {
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("RequestAlreadyDone"), $objecttmp->errors, 'warnings');
				} elseif (!empty($objecttmp->mode_reglement_code) && $objecttmp->mode_reglement_code != 'PRE') {
					$langs->load("errors");
					$error++;
					setEventMessages($objecttmp->ref.' '.$langs->trans("ErrorThisPaymentModeIsNotDirectDebit"), $objecttmp->errors, 'errors');
				} else {
					$listofbills[] = $objecttmp; // $listofbills will only contains invoices with good payment method and no request already done
				}
			}
		}

		//Massive withdraw request for request with no errors
		if (!empty($listofbills)) {
			$nbwithdrawrequestok = 0;
			foreach ($listofbills as $aBill) {
				// Note: The 2 following SQL requests are wrong but it works because we have one record into pfd for one record into pl and for into p for the same fk_facture_fourn.
				// The table prelevement and prelevement_lignes must be removed in future and merged into prelevement_demande
				// Step 1: Move field fk_... of llx_prelevement into llx_prelevement_lignes
				// Step 2: Move field fk_... + status into prelevement_demande.
				$pending = 0;
				// Get pending requests open with no transfer receipt yet
				$sql = "SELECT SUM(pfd.amount) as amount";
				$sql .= " FROM ".MAIN_DB_PREFIX."prelevement_demande as pfd";
				//if ($type == 'bank-transfer') {
				//$sql .= " WHERE pfd.fk_facture_fourn = ".((int) $aBill->id);
				//} else {
				$sql .= " WHERE pfd.fk_facture = ".((int) $aBill->id);
				//}
				$sql .= " AND pfd.traite = 0";
				//$sql .= " AND pfd.type = 'ban'";
				$resql = $db->query($sql);
				if ($resql) {
					$obj = $db->fetch_object($resql);
					if ($obj) {
						$pending += (float) $obj->amount;
					}
				} else {
					dol_print_error($db);
				}
				// Get pending request with a transfer receipt generated but not yet processed
				$sqlPending = "SELECT SUM(pl.amount) as amount";
				$sqlPending .= " FROM ".$db->prefix()."prelevement_lignes as pl";
				$sqlPending .= " INNER JOIN ".$db->prefix()."prelevement as p ON p.fk_prelevement_lignes = pl.rowid";
				//if ($type == 'bank-transfer') {
				//$sqlPending .= " WHERE p.fk_facture_fourn = ".((int) $aBill->id);
				//} else {
				$sqlPending .= " WHERE p.fk_facture = ".((int) $aBill->id);
				//}
				$sqlPending .= " AND (pl.statut IS NULL OR pl.statut = 0)";
				$resPending = $db->query($sqlPending);
				if ($resPending) {
					if ($objPending = $db->fetch_object($resPending)) {
						$pending += (float) $objPending->amount;
					}
				}
				$db->free($resPending);

				$requestAmount = $aBill->resteapayer - $pending;

				$db->begin();
				$result = $aBill->demande_prelevement($user, $requestAmount, 'direct-debit', 'facture');
				if ($requestAmount > 0) {
					if ($result > 0) {
						$db->commit();
						$nbwithdrawrequestok++;
					} else {
						$db->rollback();
						setEventMessages($aBill->error, $aBill->errors, 'errors');
					}
				} else {
					$aBill->error = 'WithdrawRequestErrorNilAmount';
					$aBill->errors[] = $aBill->error;
					setEventMessages($aBill->error, $aBill->errors, 'errors');
				}
			}
			if ($nbwithdrawrequestok > 0) {
				setEventMessages($langs->trans("WithdrawRequestsDone", $nbwithdrawrequestok), null, 'mesgs');
			}
		}
	}
}



/*
 * View
 */

$form = new Form($db);
$formother = new FormOther($db);
$formfile = new FormFile($db);
$formmargin = new FormMargin($db);
$facturestatic = new Facture($db);
$facrecstatic = new FactureRec($db);
$accountstatic = new Account($db);
$formcompany = new FormCompany($db);
$companystatic = new Societe($db);
$companyparent = new Societe($db);

$company_url_list = array();

if ($socid > 0) {
	$soc = new Societe($db);
	$soc->fetch($socid);
	if (empty($search_company)) {
		$search_company = $soc->name;
	}
} else {
	$soc = null;
}

$title = $langs->trans('BillsCustomers').' '.(($socid > 0 && $soc !== null) ? ' - '.$soc->name : '');
$help_url = 'EN:Customers_Invoices|FR:Factures_Clients|ES:Facturas_a_clientes';

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage); // This also change content of $arrayfields

// Build and execute select
// --------------------------------------------------------------------
$sql = 'SELECT';
$sql .= ' f.rowid as id, f.ref, f.ref_client, f.fk_soc, f.type, f.subtype, f.note_private, f.note_public, f.increment, f.fk_mode_reglement, f.fk_cond_reglement, ba.rowid as bid, ba.ref as bref, ba.label as blabel, ba.number as bnumber, ba.account_number as baccount_number, ba.fk_accountancy_journal as baccountancy_journal, f.total_ht, f.total_tva, f.total_ttc,';
$sql .= ' f.localtax1 as total_localtax1, f.localtax2 as total_localtax2,';
$sql .= ' f.fk_user_author,';
$sql .= ' f.fk_multicurrency, f.multicurrency_code, f.multicurrency_tx, f.multicurrency_total_ht, f.multicurrency_total_tva as multicurrency_total_vat, f.multicurrency_total_ttc,';
$sql .= ' f.datef, f.date_valid, f.date_lim_reglement as datelimite,';
$sql .= " f.fk_input_reason,";
$sql .= " f.module_source, f.pos_source,";
$sql .= ' f.paye as paye, f.fk_statut as status, f.import_key, f.close_code,';
$sql .= ' f.datec as date_creation, f.tms as date_modification, f.date_closing as date_closing,';
$sql .= ' f.retained_warranty, f.retained_warranty_date_limit, f.situation_final, f.situation_cycle_ref, f.situation_counter,';
$sql .= ' f.payment_reference, f.dispute_status,';
$sql .= ' s.rowid as socid, s.nom as name, s.name_alias as alias, s.email, s.phone, s.fax, s.address, s.town, s.zip, s.fk_pays, s.client, s.fournisseur, s.code_client, s.code_fournisseur, s.code_compta as code_compta_client, s.code_compta_fournisseur,';
$sql .= " s.parent as fk_parent,";
$sql .= " s2.nom as name2,";
$sql .= ' typent.code as typent_code,';
$sql .= ' state.code_departement as state_code, state.nom as state_name,';
$sql .= ' country.code as country_code,';
$sql .= ' f.fk_fac_rec_source,';
if (!empty($arrayfields['f.fk_fac_rec_source']['checked'])) {
	$sql .= ' facrec.rowid as facrec_id, facrec.titre as facrec_title,';
}
$sql .= ' p.rowid as project_id, p.ref as project_ref, p.title as project_label,';
$sql .= ' u.login, u.lastname, u.firstname, u.email as user_email, u.statut as user_statut, u.entity, u.photo, u.office_phone, u.office_fax, u.user_mobile, u.job, u.gender';
// We need dynamount_payed to be able to sort on status (value is surely wrong because we can count several lines several times due to other left join or link with contacts. But what we need is just 0 or > 0).
// A Better solution to be able to sort on already paid or remain to pay is to store amount_payed in a denormalized field.
// We disable this. It create a bug when searching with search_all and sorting on status. Also it create performance troubles.
/*
if (!$search_all) {
	$sql .= ', SUM(pf.amount) as dynamount_payed, SUM(pf.multicurrency_amount) as multicurrency_dynamount_payed';
}
*/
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

$sql .= ' FROM '.MAIN_DB_PREFIX.'societe as s';
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s2 ON s2.rowid = s.parent";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_country as country on (country.rowid = s.fk_pays)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_typent as typent on (typent.id = s.fk_typent)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_departements as state on (state.rowid = s.fk_departement)";
$sql .= ', '.MAIN_DB_PREFIX.'facture as f';
// Add a special index hint if we sort on datef. But only if there is not search filter set to avoid bad query plan
if ($sortfield == "f.datef") {
	$hasAnotherfilter = false;
	foreach ($search_array_options as $v) {
		if ($v !== '' && (string) $v !== '-1') {
			$hasAnotherfilter = true;
			break;
		}
	}
	if (!$hasAnotherfilter) {
		$sql .= $db->hintindex('idx_facture_datef');
	}
}
if (isset($extrafields->attributes[$object->table_element]['label']) && is_array($extrafields->attributes[$object->table_element]['label']) && count($extrafields->attributes[$object->table_element]['label'])) {
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX.$object->table_element."_extrafields as ef on (f.rowid = ef.fk_object)";
}
// 1:1 join on facture_rec.rowid. A deleted template leaves facrec columns NULL.
if (!empty($arrayfields['f.fk_fac_rec_source']['checked']) || !empty($search_fac_rec_source_title) || strpos((string) $sortfield, 'facrec.') !== false) {
	$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'facture_rec as facrec ON f.fk_fac_rec_source = facrec.rowid';
}
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."projet as p ON p.rowid = f.fk_projet";
$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'user AS u ON f.fk_user_author = u.rowid';
$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'bank_account as ba ON ba.rowid = f.fk_account';
// Add table from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;

$sql .= ' WHERE f.fk_soc = s.rowid';
$sql .= ' AND f.entity IN ('.getEntity('invoice').')';
if ($socid > 0) {
	$sql .= ' AND s.rowid = '.((int) $socid);
}
if ($userid) {
	if ($userid == -1) {
		$sql .= ' AND f.fk_user_author IS NULL';
	} else {
		$sql .= ' AND f.fk_user_author = '.((int) $userid);
	}
}
if ($search_id != '') {
	$sql .= natural_search('f.rowid', $search_id, 1);
}
if ($search_ref) {
	// When the customer ref column is hidden, the customer ref is shown under the ref, so the search applies to both ($arrayfields already contains the user selection)
	$sql .= natural_search(empty($arrayfields['f.ref_client']['checked']) ? array('f.ref', 'f.ref_client') : 'f.ref', $search_ref);
}
if ($search_refcustomer) {
	$sql .= natural_search('f.ref_client', $search_refcustomer);
}
if ($search_type != '' && $search_type != '-1') {
	$sql .= " AND f.type IN (".$db->sanitize($db->escape($search_type)).")";
}
if ($search_subtype != '' && $search_subtype != '-1') {
	$sql .= " AND f.subtype IN (".$db->sanitize($db->escape($search_subtype)).")";
}
if ($search_project_ref) {
	if (empty($arrayfields['p.title']['checked'])) {
		// The project label is shown into the ref column, so search on both
		$sql .= natural_search(array('p.ref', 'p.title'), $search_project_ref);
	} else {
		$sql .= natural_search('p.ref', $search_project_ref);
	}
}
if ($search_project) {
	$sql .= natural_search('p.title', $search_project);
}
if (empty($arrayfields['s.name_alias']['checked']) && $search_company) {
	$sql .= natural_search(array("s.nom", "s.name_alias"), $search_company);
} else {
	if ($search_company) {
		$sql .= natural_search('s.nom', $search_company);
	}
	if ($search_company_alias) {
		$sql .= natural_search('s.name_alias', $search_company_alias);
	}
}
if ($search_parent_name) {
	$sql .= natural_search('s2.nom', $search_parent_name);
}
if ($search_customer_code) {
	$sql .= natural_search('s.code_client', $search_customer_code);
}
if ($search_town) {
	$sql .= natural_search('s.town', $search_town);
}
if ($search_zip) {
	$sql .= natural_search("s.zip", $search_zip);
}
if ($search_state) {
	$sql .= natural_search("state.nom", $search_state);
}
if (strlen(trim($search_country))) {
	$arrayofcode = getCountriesInEEC();
	$country_code_in_EEC = $country_code_in_EEC_without_me = '';
	foreach ($arrayofcode as $key => $value) {
		$country_code_in_EEC .= ($country_code_in_EEC ? "," : "")."'".$value."'";
		if ($value != $mysoc->country_code) {
			$country_code_in_EEC_without_me .= ($country_code_in_EEC_without_me ? "," : "")."'".$value."'";
		}
	}
	if ($search_country == 'special_allnotme') {
		$sql .= " AND country.code <> '".$db->escape($mysoc->country_code)."'";
	} elseif ($search_country == 'special_eec') {
		$sql .= " AND country.code IN (".$db->sanitize($country_code_in_EEC, 1).")";
	} elseif ($search_country == 'special_eecnotme') {
		$sql .= " AND country.code IN (".$db->sanitize($country_code_in_EEC_without_me, 1).")";
	} elseif ($search_country == 'special_noteec') {
		$sql .= " AND country.code NOT IN (".$db->sanitize($country_code_in_EEC, 1).")";
	} else {
		$sql .= natural_search("country.code", $search_country);
	}
}
if ($search_type_thirdparty != '' && $search_type_thirdparty != '-1') {
	$sql .= " AND s.fk_typent IN (".$db->sanitize($db->escape($search_type_thirdparty)).')';
}
if ($search_montant_ht != '') {
	$sql .= natural_search('f.total_ht', $search_montant_ht, 1);
}
if ($search_montant_vat != '') {
	$sql .= natural_search('f.total_tva', $search_montant_vat, 1);
}
if ($search_montant_localtax1 != '') {
	$sql .= natural_search('f.localtax1', $search_montant_localtax1, 1);
}
if ($search_montant_localtax2 != '') {
	$sql .= natural_search('f.localtax2', $search_montant_localtax2, 1);
}
if ($search_montant_ttc != '') {
	$sql .= natural_search('f.total_ttc', $search_montant_ttc, 1);
}
if ($search_multicurrency_code != '') {
	$sql .= " AND f.multicurrency_code = '".$db->escape($search_multicurrency_code)."'";
}
if ($search_multicurrency_tx != '') {
	$sql .= natural_search('f.multicurrency_tx', $search_multicurrency_tx, 1);
}
if ($search_multicurrency_montant_ht != '') {
	$sql .= natural_search('f.multicurrency_total_ht', $search_multicurrency_montant_ht, 1);
}
if ($search_multicurrency_montant_vat != '') {
	$sql .= natural_search('f.multicurrency_total_tva', $search_multicurrency_montant_vat, 1);
}
if ($search_multicurrency_montant_ttc != '') {
	$sql .= natural_search('f.multicurrency_total_ttc', $search_multicurrency_montant_ttc, 1);
}
if ($search_login) {
	$sql .= natural_search(array('u.login', 'u.firstname', 'u.lastname'), $search_login);
}
if ($search_dispute_status != '-1' && $search_dispute_status != '') {
	if ($search_dispute_status == '0') {
		$sql .= " AND (f.dispute_status IS NULL OR f.dispute_status = 0)";
	} else {
		$sql .= " AND f.dispute_status IN (".$db->sanitize($search_dispute_status).")";
	}
}
if (is_array($search_status) && count($search_status) > 0) {
	// 99 is not a real status but a filter for partially paid invoices
	$search_statusArray = array_diff($search_status, ['99']);
	$sqlstatus = [];
	if (count($search_statusArray) > 0) {
		$sqlstatus[] = "f.fk_statut IN (" . $db->sanitize(implode(',', array_map('intval', $search_statusArray))) . ")";
	}
	if (in_array('99', $search_status)) {
		// Partially paid: validated invoice with at least one payment recorded
		$sqlstatus[] = "(f.fk_statut = ".Facture::STATUS_VALIDATED." AND EXISTS (SELECT pf.rowid FROM ".MAIN_DB_PREFIX."paiement_facture as pf WHERE pf.fk_facture = f.rowid))";
	}
	$sql .= " AND (".implode(" OR ", $sqlstatus).")";
}

if ($search_paymentmode > 0) {
	$sql .= " AND f.fk_mode_reglement = ".((int) $search_paymentmode);
}
if ($search_paymentterms > 0) {
	$sql .= " AND f.fk_cond_reglement = ".((int) $search_paymentterms);
}
if ($search_bankaccount > 0) {
	$sql .= " AND ba.rowid = ".((int) $search_bankaccount);
}
if ($search_fk_input_reason > 0) {
	$sql .= " AND f.fk_input_reason = ".((int) $search_fk_input_reason);
}
if ($search_module_source) {
	$sql .= natural_search("f.module_source", $search_module_source);
}
if ($search_pos_source) {
	$sql .= natural_search("f.pos_source", $search_pos_source);
}
if ($search_date_start) {
	$sql .= " AND f.datef >= '".$db->idate($search_date_start)."'";
}
if ($search_date_end) {
	$sql .= " AND f.datef <= '".$db->idate($search_date_end)."'";
}
if ($search_date_valid_start) {
	$sql .= " AND f.date_valid >= '".$db->idate($search_date_valid_start)."'";
}
if ($search_date_valid_end) {
	$sql .= " AND f.date_valid <= '".$db->idate($search_date_valid_end)."'";
}
if ($search_datelimit_start) {
	$sql .= " AND f.date_lim_reglement >= '".$db->idate($search_datelimit_start)."'";
}
if ($search_datelimit_end) {
	$sql .= " AND f.date_lim_reglement <= '".$db->idate($search_datelimit_end)."'";
}
if ($search_note_public) {
	$sql .= " AND f.note_public LIKE '%".$db->escape($db->escapeforlike($search_note_public))."%'";
}
if ($search_note_private) {
	$sql .= " AND f.note_private LIKE '%".$db->escape($db->escapeforlike($search_note_private))."%'";
}
if ($search_datec_start) {
	$sql .= " AND f.datec >= '".$db->idate($search_datec_start)."'";
}
if ($search_datec_end) {
	$sql .= " AND f.datec <= '".$db->idate($search_datec_end)."'";
}
if ($search_datem_start) {
	$sql .= " AND f.tms >= '".$db->idate($search_datem_start)."'";
}
if ($search_datem_end) {
	$sql .= " AND f.tms <= '".$db->idate($search_datem_end)."'";
}
if ($search_option == 'late') {
	$sql .= " AND f.date_lim_reglement < '".$db->idate(dol_now() - $conf->invoice->client->warning_delay)."'";
}
/*if ($search_sale > 0) {
	$sql .= " AND s.rowid = sc.fk_soc AND sc.fk_user = ".((int) $search_sale);
}*/
if (!empty($search_fac_rec_source_title)) {
	$sql .= natural_search('facrec.titre', $search_fac_rec_source_title);
}
if ($search_fk_fac_rec_source) {
	$sql .= ' AND f.fk_fac_rec_source = ' . (int) $search_fk_fac_rec_source;
}
if ($search_import_key) {
	$sql .= natural_search("f.import_key", $search_import_key);
}
if ($search_situation_cycle_ref != '') {
	$sql .= natural_search('f.situation_cycle_ref', $search_situation_cycle_ref, 1);
}
if ($search_situation_counter != '') {
	$sql .= natural_search('f.situation_counter', $search_situation_counter, 1);
}
if ($search_situation_final == '1') {
	$sql .= ' AND f.situation_final = 1';
} elseif ($search_situation_final == '0') {
	$sql .= ' AND f.situation_cycle_ref > 0 AND (f.situation_final IS NULL OR f.situation_final = 0)';
}
// Search on user
if ($search_user > 0) {
	$sql .= " AND EXISTS (";
	$sql .= " SELECT ec.fk_c_type_contact, ec.element_id, ec.fk_socpeople";
	$sql .= " FROM ".MAIN_DB_PREFIX."element_contact as ec";
	$sql .= " INNER JOIN ".MAIN_DB_PREFIX."c_type_contact as tc";
	$sql .= " ON ec.fk_c_type_contact = tc.rowid AND tc.element = 'facture' AND tc.source = 'internal'";
	$sql .= " WHERE ec.element_id = f.rowid AND ec.fk_socpeople = ".((int) $search_user).")";
}
// Search on sale representative
if ($search_sale && $search_sale != '-1') {
	if ($search_sale == -2) {
		$sql .= " AND ".getSalesRepresentativeSqlFilter('f.fk_soc', 0, 1);
	} elseif ($search_sale > 0) {
		$sql .= " AND ".getSalesRepresentativeSqlFilter('f.fk_soc', (int) $search_sale);
	}
}

// Search for tag/category ($searchCategoryInvoiceList is an array of ID)
if (!empty($searchCategoryInvoiceList)) {
	$searchCategoryInvoiceSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryInvoiceList as $searchCategoryInvoice) {
		if (intval($searchCategoryInvoice) == -2) {
			$searchCategoryInvoiceSqlList[] = "NOT EXISTS (SELECT ck.fk_invoice FROM ".MAIN_DB_PREFIX."categorie_invoice as ck WHERE f.rowid = ck.fk_invoice)";
		} elseif (intval($searchCategoryInvoice) > 0) {
			if ($searchCategoryInvoiceOperator == 0) {
				$searchCategoryInvoiceSqlList[] = " EXISTS (SELECT ck.fk_invoice FROM ".MAIN_DB_PREFIX."categorie_invoice as ck WHERE f.rowid = ck.fk_invoice AND ck.fk_categorie = ".((int) $searchCategoryInvoice).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryInvoice);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryInvoiceSqlList[] = " EXISTS (SELECT ck.fk_invoice FROM ".MAIN_DB_PREFIX."categorie_invoice as ck WHERE f.rowid = ck.fk_invoice AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategoryInvoiceOperator == 1) {
		if (!empty($searchCategoryInvoiceSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryInvoiceSqlList).")";
		}
	} else {
		if (!empty($searchCategoryInvoiceSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryInvoiceSqlList).")";
		}
	}
}

// Search for tag/category ($searchCategoryProductList is an array of ID)
$searchCategoryProductList = $search_product_category ? array($search_product_category) : array();
$searchCategoryProductOperator = 0;
if (!empty($searchCategoryProductList)) {
	$searchCategoryProductSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryProductList as $searchCategoryProduct) {
		if (intval($searchCategoryProduct) == -2) {
			$searchCategoryProductSqlList[] = "NOT EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."facturedet as fd WHERE fd.fk_facture = f.rowid AND fd.fk_product = ck.fk_product)";
		} elseif (intval($searchCategoryProduct) > 0) {
			if ($searchCategoryProductOperator == 0) {
				$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."facturedet as fd WHERE fd.fk_facture = f.rowid AND fd.fk_product = ck.fk_product AND ck.fk_categorie = ".((int) $searchCategoryProduct).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryProduct);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryProductSqlList[] = " EXISTS (SELECT ck.fk_product FROM ".MAIN_DB_PREFIX."categorie_product as ck, ".MAIN_DB_PREFIX."facturedet as fd WHERE fd.fk_facture = f.rowid AND fd.fk_product = ck.fk_product AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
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
$searchCategoryCustomerList = $search_categ_cus ? array($search_categ_cus) : array();
$searchCategoryCustomerOperator = 0;
// Search for tag/category ($searchCategoryCustomerList is an array of ID)
if (!empty($searchCategoryCustomerList)) {
	$searchCategoryCustomerSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
		if (intval($searchCategoryCustomer) == -2) {
			$searchCategoryCustomerSqlList[] = "NOT EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_societe as ck WHERE s.rowid = ck.fk_soc)";
		} elseif (intval($searchCategoryCustomer) > 0) {
			if ($searchCategoryCustomerOperator == 0) {
				$searchCategoryCustomerSqlList[] = " EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_societe as ck WHERE s.rowid = ck.fk_soc AND ck.fk_categorie = ".((int) $searchCategoryCustomer).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryCustomer);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryCustomerSqlList[] = " EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_societe as ck WHERE s.rowid = ck.fk_soc AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategoryCustomerOperator == 1) {
		if (!empty($searchCategoryCustomerSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryCustomerSqlList).")";
		}
	} else {
		if (!empty($searchCategoryCustomerSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryCustomerSqlList).")";
		}
	}
}
// Add where from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_sql.tpl.php';
// Add where from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;

if ($search_all) {
	// Prepare the $sqltoadd for fields pd.* that need a test by doing a "or exits"
	$sqltoadd = '';
	$fieldstosearchallwithoutpd = array();
	$fieldstosearchallwithpd = array();
	foreach ($fieldstosearchall as $key => $val) {
		if (!preg_match('/^pd\./', $key)) {
			$fieldstosearchallwithoutpd[$key] = $val;
		} else {
			$fieldstosearchallwithpd[$key] = $val;
		}
	}

	if (count($fieldstosearchallwithpd) > 0) {
		$sqltoadd .= " OR EXISTS (SELECT pd.rowid FROM ".MAIN_DB_PREFIX."facturedet as pd WHERE pd.fk_facture = f.rowid";
		$sqltoadd .= natural_search(array_keys($fieldstosearchallwithpd), '__KEYTOSEARCH__');
		$sqltoadd .= ')';
	}

	$sql .= natural_search(array_keys($fieldstosearchallwithoutpd), $search_all, 0, 0, $sqltoadd);
}
// Add HAVING from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListHaving', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) {
	$sql .= empty($hookmanager->resPrint) ? "" : " HAVING 1=1 ".$hookmanager->resPrint;
} else {
	$sql = $hookmanager->resPrint;
}

// Count total nb of records
$nbtotalofrecords = '';
if (!getDolGlobalInt('MAIN_DISABLE_FULL_SCANLIST')) {
	/* The fast and low memory method to get and count full list converts the sql into a sql count */
	$sqlforcount = preg_replace('/^'.preg_quote($sqlfields, '/').'/', 'SELECT COUNT(*) as nbtotalofrecords', $sql);
	$sqlforcount = preg_replace('/GROUP BY .*$/', '', $sqlforcount);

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

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

$num = $db->num_rows($resql);

$arrayofselected = is_array($toselect) ? $toselect : array();

if ($num == 1 && getDolGlobalString('MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE') && $search_all) {
	$obj = $db->fetch_object($resql);
	$id = $obj->id;

	header("Location: ".DOL_URL_ROOT.'/compta/facture/card.php?id='.$id);
	exit;
}

// Output page
// --------------------------------------------------------------------

llxHeader('', $title, $help_url, '', 0, 0, '', '', '', 'bodyforlist'.($contextpage == 'poslist' ? ' '.$contextpage : ''));


if ($search_fk_fac_rec_source) {
	$object = new FactureRec($db);
	$object->fetch((int) $search_fk_fac_rec_source);

	$head = invoice_rec_prepare_head($object);

	print dol_get_fiche_head($head, 'generated', $langs->trans('InvoicesGeneratedFromRec'), -1, $object->picto); // Add a div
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
if ($show_files) {
	$param .= '&show_files='.urlencode((string) ($show_files));
}
if ($search_all) {
	$param .= '&search_all='.urlencode($search_all);
}
if ($socid > 0) {
	$param .= '&socid='.((int) $socid);
}
if ($search_date_startday) {
	$param .= '&search_date_startday='.urlencode((string) ($search_date_startday));
}
if ($search_date_startmonth) {
	$param .= '&search_date_startmonth='.urlencode((string) ($search_date_startmonth));
}
if ($search_date_startyear) {
	$param .= '&search_date_startyear='.urlencode((string) ($search_date_startyear));
}
if ($search_date_endday) {
	$param .= '&search_date_endday='.urlencode((string) ($search_date_endday));
}
if ($search_date_endmonth) {
	$param .= '&search_date_endmonth='.urlencode((string) ($search_date_endmonth));
}
if ($search_date_endyear) {
	$param .= '&search_date_endyear='.urlencode((string) ($search_date_endyear));
}
if ($search_date_valid_startday) {
	$param .= '&search_date_valid_startday='.urlencode((string) ($search_date_valid_startday));
}
if ($search_date_valid_startmonth) {
	$param .= '&search_date_valid_startmonth='.urlencode((string) ($search_date_valid_startmonth));
}
if ($search_date_valid_startyear) {
	$param .= '&search_date_valid_startyear='.urlencode((string) ($search_date_valid_startyear));
}
if ($search_date_valid_endday) {
	$param .= '&search_date_valid_endday='.urlencode((string) ($search_date_valid_endday));
}
if ($search_date_valid_endmonth) {
	$param .= '&search_date_valid_endmonth='.urlencode((string) ($search_date_valid_endmonth));
}
if ($search_date_valid_endyear) {
	$param .= '&search_date_valid_endyear='.urlencode((string) ($search_date_valid_endyear));
}
if ($search_datelimit_startday) {
	$param .= '&search_datelimit_startday='.urlencode((string) ($search_datelimit_startday));
}
if ($search_datelimit_startmonth) {
	$param .= '&search_datelimit_startmonth='.urlencode((string) ($search_datelimit_startmonth));
}
if ($search_datelimit_startyear) {
	$param .= '&search_datelimit_startyear='.urlencode((string) ($search_datelimit_startyear));
}
if ($search_datelimit_endday) {
	$param .= '&search_datelimit_endday='.urlencode((string) ($search_datelimit_endday));
}
if ($search_datelimit_endmonth) {
	$param .= '&search_datelimit_endmonth='.urlencode((string) ($search_datelimit_endmonth));
}
if ($search_datelimit_endyear) {
	$param .= '&search_datelimit_endyear='.urlencode((string) ($search_datelimit_endyear));
}
// The 4 date filters above are read by GETPOSTDATE from their day/month/year/hour/min parts, so the parts are what must be kept
foreach (array('search_datec_start', 'search_datec_end', 'search_datem_start', 'search_datem_end') as $tmpprefix) {
	foreach (array('day', 'month', 'year', 'hour', 'min') as $tmpsuffix) {
		if (GETPOSTISSET($tmpprefix.$tmpsuffix)) {
			$param .= '&'.$tmpprefix.$tmpsuffix.'='.urlencode((string) GETPOSTINT($tmpprefix.$tmpsuffix));
		}
	}
}
if ($search_id != '') {
	$param .= '&search_id='.urlencode($search_id);
}
if ($search_ref) {
	$param .= '&search_ref='.urlencode($search_ref);
}
if ($search_note_private) {
	$param .= '&search_note_private='.urlencode($search_note_private);
}
if ($search_note_public) {
	$param .= '&search_note_public='.urlencode($search_note_public);
}
if ($search_refcustomer) {
	$param .= '&search_refcustomer='.urlencode($search_refcustomer);
}
if ($search_project_ref) {
	$param .= '&search_project_ref='.urlencode($search_project_ref);
}
if ($search_project) {
	$param .= '&search_project='.urlencode($search_project);
}
if ($search_type != '') {
	$param .= '&search_type='.urlencode($search_type);
}
if ($search_subtype != '') {
	$param .= '&search_subtype='.urlencode($search_subtype);
}
if ($search_company) {
	$param .= '&search_company='.urlencode($search_company);
}
if ($search_company_alias) {
	$param .= '&search_company_alias='.urlencode($search_company_alias);
}
if ($search_parent_name != '') {
	$param .= '&search_parent_name='.urlencode($search_parent_name);
}
if ($search_town) {
	$param .= '&search_town='.urlencode($search_town);
}
if ($search_zip) {
	$param .= '&search_zip='.urlencode($search_zip);
}
if ($search_state) {
	$param .= '&search_state='.urlencode($search_state);
}
if ($search_country) {
	$param .= "&search_country=".urlencode($search_country);
}
if ($search_type_thirdparty != '') {
	$param .= '&search_type_thirdparty='.urlencode($search_type_thirdparty);
}
if ($search_customer_code) {
	$param .= '&search_customer_code='.urlencode($search_customer_code);
}
if ($search_sale > 0) {
	$param .= '&search_sale='.urlencode((string) $search_sale);
}
if ($search_user > 0) {
	$param .= '&search_user='.urlencode((string) $search_user);
}
if ($search_login) {
	$param .= '&search_login='.urlencode($search_login);
}
if ($searchCategoryInvoiceOperator == 1) {
	$param .= "&search_category_invoice_operator=".urlencode((string) ($searchCategoryInvoiceOperator));
}
foreach ($searchCategoryInvoiceList as $searchCategoryInvoice) {
	$param .= "&search_category_invoice_list[]=".urlencode($searchCategoryInvoice);
}
if ($search_product_category > 0) {
	$param .= '&search_product_category='.urlencode((string) $search_product_category);
}
if ($search_montant_ht != '') {
	$param .= '&search_montant_ht='.urlencode($search_montant_ht);
}
if ($search_montant_vat != '') {
	$param .= '&search_montant_vat='.urlencode($search_montant_vat);
}
if ($search_montant_localtax1 != '') {
	$param .= '&search_montant_localtax1='.urlencode($search_montant_localtax1);
}
if ($search_montant_localtax2 != '') {
	$param .= '&search_montant_localtax2='.urlencode($search_montant_localtax2);
}
if ($search_montant_ttc != '') {
	$param .= '&search_montant_ttc='.urlencode($search_montant_ttc);
}
if ($search_multicurrency_code != '') {
	$param .= '&search_multicurrency_code='.urlencode($search_multicurrency_code);
}
if ($search_multicurrency_tx != '') {
	$param .= '&search_multicurrency_tx='.urlencode($search_multicurrency_tx);
}
if ($search_multicurrency_montant_ht != '') {
	$param .= '&search_multicurrency_montant_ht='.urlencode($search_multicurrency_montant_ht);
}
if ($search_multicurrency_montant_vat != '') {
	$param .= '&search_multicurrency_montant_vat='.urlencode($search_multicurrency_montant_vat);
}
if ($search_multicurrency_montant_ttc != '') {
	$param .= '&search_multicurrency_montant_ttc='.urlencode($search_multicurrency_montant_ttc);
}
if ($search_dispute_status != '') {
	$param .= '&search_dispute_status='.urlencode($search_dispute_status);
}
if (count($search_status) > 0) {
	foreach ($search_status as $key => $val) {
		$param .= '&search_status[]='.urlencode($val);
	}
}
if ($search_paymentmode > 0) {
	$param .= '&search_paymentmode='.urlencode((string) ($search_paymentmode));
}
if ($search_paymentterms > 0) {
	$param .= '&search_paymentterms='.urlencode((string) ($search_paymentterms));
}
if ($search_bankaccount > 0) {
	$param .= '&search_bankaccount='.urlencode((string) ($search_bankaccount));
}
if ($search_fk_input_reason > 0) {
	$param .= '&search_fk_input_reason='.urlencode((string) $search_fk_input_reason);
}
if ($search_module_source) {
	$param .= '&search_module_source='.urlencode($search_module_source);
}
if ($search_pos_source) {
	$param .= '&search_pos_source='.urlencode($search_pos_source);
}
if ($search_option) {
	$param .= "&search_option=".urlencode($search_option);
}
if ($search_categ_cus > 0) {
	$param .= '&search_categ_cus='.urlencode((string) ($search_categ_cus));
}
if (!empty($search_fac_rec_source_title)) {
	$param .= '&search_fac_rec_source_title='.urlencode($search_fac_rec_source_title);
}
if ($search_fk_fac_rec_source) {
	$param .= '&search_fk_fac_rec_source=' . (int) $search_fk_fac_rec_source;
}
if ($search_import_key != '') {
	$param .= '&search_import_key='.urlencode($search_import_key);
}
if ($search_situation_cycle_ref != '') {
	$param .= '&search_situation_cycle_ref='.urlencode($search_situation_cycle_ref);
}
if ($search_situation_counter != '') {
	$param .= '&search_situation_counter='.urlencode($search_situation_counter);
}
if ($search_situation_final != '' && $search_situation_final >= 0) {
	$param .= '&search_situation_final='.urlencode($search_situation_final);
}

// Add $param from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_param.tpl.php';
// Add $param from hooks
$parameters = array('param' => &$param);
$reshook = $hookmanager->executeHooks('printFieldListSearchParam', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$param .= $hookmanager->resPrint;

$arrayofmassactions = array(
	'validate' => img_picto('', 'check', 'class="pictofixedwidth"').$langs->trans("Validate"),
	'generate_doc' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("ReGeneratePDF"),
	'builddoc' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("PDFMerge"),
	'presend' => img_picto('', 'email', 'class="pictofixedwidth"').$langs->trans("SendByMail"),
);

if (isModEnabled('category') && $user->hasRight('facture', 'creer')) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
if ($user->hasRight('facture', 'paiement')) {
	$arrayofmassactions['makepayment'] = img_picto('', 'payment', 'class="pictofixedwidth"').$langs->trans("MakePaymentAndClassifyPayed");
}
if (isModEnabled('prelevement') && $user->hasRight('prelevement', 'bons', 'creer')) {
	$langs->load("withdrawals");
	$arrayofmassactions['withdrawrequest'] = img_picto('', 'payment', 'class="pictofixedwidth"').$langs->trans("MakeWithdrawRequest");
}
if ($user->hasRight('facture', 'supprimer')) {
	if (!getDolGlobalString('INVOICE_DIABLE_MASS_DELETION_ON_DRAFT_INVOICES')) {
		$arrayofmassactions['predeletedraft'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Deletedraft");
	}
}
if ($user->hasRight("facture", "creer")) {
	if (!getDolGlobalInt('STOCK_CALCULATE_ON_BILL')) {
		$arrayofmassactions['precreatecreditnote'] = img_picto('', 'undo', 'class="pictofixedwidth"').$langs->trans("cancelByCreditNote");
	}
}
$parameters = array();
$massactionstohidemassactionsbutton = array('presend', 'predelete', 'makepayment');
$reshook = $hookmanager->executeHooks('addMoreMassActionsToHideMassActionsButton', $parameters, $object, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
} else {
	if (!empty($hookmanager->resArray)) {
		if (isset($hookmanager->resArray['massactionstohidemassactionsbutton'])) {
				$massactionstohidemassactionsbutton = array_merge($massactionstohidemassactionsbutton, $hookmanager->resArray['massactionstohidemassactionsbutton']);
		}
	}
}

if (in_array($massaction, $massactionstohidemassactionsbutton)) {
	$arrayofmassactions = array();
}
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);


// Show the new button only when this page is not opened from the Extended POS
$newcardbutton = '';
if ($contextpage != 'poslist') {
	$url = DOL_URL_ROOT.'/compta/facture/card.php?action=create';
	if (!empty($object->socid)) {
		$url .= '&socid='.urlencode((string) $object->socid);
	}
	if (!empty($object->id)) {
		$url .= '&fac_rec='.urlencode((string) $object->id);
	}
	$newcardbutton  = '';
	$newcardbutton .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $_SERVER["PHP_SELF"].'?mode=common'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ((empty($mode) || $mode == 'common') ? 2 : 1), array('morecss' => 'reposition'));
	$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th-list imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanban'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ($mode == 'kanban' ? 2 : 1), array('morecss' => 'reposition'));
	$newcardbutton .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', DOL_URL_ROOT.'/compta/facture/stats/index.php?'.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'statistics' ? 2 : 1), array('morecss' => 'reposition'));
	$newcardbutton .= dolGetButtonTitleSeparator();
	$newcardbutton .= dolGetButtonTitle($langs->trans('NewBill'), '', 'fa fa-plus-circle', $url, '', $user->hasRight("facture", "creer"));
}


// Lines of title fields
$i = 0;
print '<form method="POST" id="searchFormList" name="searchFormList" action="'.$_SERVER["PHP_SELF"].'">'."\n";
if ($optioncss != '') {
	print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
if (!in_array($massaction, array('makepayment'))) {
	print '<input type="hidden" name="action" value="list">';
}
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
// print '<input type="hidden" name="search_status" value="'.$search_status.'">';
print '<input type="hidden" name="contextpage" value="'.$contextpage.'">';
print '<input type="hidden" name="socid" value="'.$socid.'">';
print '<input type="hidden" name="mode" value="'.$mode.'">';

print_barre_liste($title, $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'bill', 0, $newcardbutton, '', $limit, 0, 0, 1);

$topicmail = "SendBillRef";
$modelmail = "facture_send";
$objecttmp = new Facture($db);
$trackid = 'inv'.$object->id;
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

if ($massaction == 'makepayment') {
	$formconfirm = '';
	$formquestion = array(
		// 'text' => $langs->trans("ConfirmClone"),
		// array('type' => 'checkbox', 'name' => 'clone_content', 'label' => $langs->trans("CloneMainAttributes"), 'value' => 1),
		// array('type' => 'checkbox', 'name' => 'update_prices', 'label' => $langs->trans("PuttingPricesUpToDate"), 'value' => 1),
		array('type' => 'date', 'name' => 'datepaiment', 'label' => $langs->trans("Date"), 'datenow' => 1),
		array('type' => 'other', 'name' => 'paiementid', 'label' => $langs->trans("PaymentMode"), 'value' => $form->select_types_paiements(GETPOST('search_paymentmode'), 'paiementid', '', 0, 0, 1, 0, 1, '', 1)),
		array('type' => 'other', 'name' => 'bankid', 'label' => $langs->trans("BankAccount"), 'value' => $form->select_comptes('', 'bankid', 0, '', 0, '', 0, '', 1)),
		array('type' => 'other', 'name' => 'note_private', 'label' => $langs->trans("Comments"), 'value' => '<textarea name="note_private" id="note_private" class="minwidth200" rows="3"></textarea>'),
		//array('type' => 'other', 'name' => 'invoicesid', 'label' => '', 'value'=>'<input type="hidden" id="invoicesid" name="invoicesid" value="'.implode('#',GETPOST('toselect','array')).'">'),
	);
	$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"], $langs->trans('MakePaymentAndClassifyPayed'), $langs->trans('EnterPaymentReceivedFromCustomer'), 'makepayment_confirm', $formquestion, 1, 0, 200, 500, 1);
	print $formconfirm;
}

if ($search_all) {
	foreach ($fieldstosearchall as $key => $val) {
		$fieldstosearchall[$key] = $langs->trans($val);
	}
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_all).implode(', ', $fieldstosearchall).'</div>';
}

// If the user can view prospects other than his'
$moreforfilter = '';

if (isModEnabled('category') && $user->hasRight('categorie', 'read')) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox(Categorie::TYPE_INVOICE, $searchCategoryInvoiceList, 'minwidth300', $searchCategoryInvoiceOperator ? $searchCategoryInvoiceOperator : 0);
}
if ($user->hasRight("user", "user", "lire")) {
	$langs->load("commercial");
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('ThirdPartiesOfSaleRepresentative');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$formother->select_salesrepresentatives($search_sale, 'search_sale', $user, 0, $tmptitle, 'maxwidth200');
	$moreforfilter .= '</div>';
}
// If the user can view other users
if ($user->hasRight("user", "user", "lire")) {
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('LinkedToSpecificUsers');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$form->select_dolusers($search_user, 'search_user', $tmptitle, null, 0, '', '', '0', 0, 0, '', 0, '', 'maxwidth200');
	$moreforfilter .= '</div>';
}
// Filter on product tags
if (isModEnabled('category') && $user->hasRight("categorie", "lire") && ($user->hasRight("produit", "lire") || $user->hasRight("service", "lire"))) {
	include_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('IncludingProductWithTag');
	$cate_arbo = $form->select_all_categories(Categorie::TYPE_PRODUCT, '', 'parent', 0, 0, 1);
	$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"').$form->selectarray('search_product_category', $cate_arbo, $search_product_category, $tmptitle, 0, 0, '', 0, 0, 0, '', 'maxwidth300 widthcentpercentminusx', 1);
	$moreforfilter .= '</div>';
}
if (isModEnabled('category') && $user->hasRight("categorie", "lire")) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('CustomersProspectsCategoriesShort');
	$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"').$formother->select_categories('customer', $search_categ_cus, 'search_categ_cus', 1, $tmptitle);
	$moreforfilter .= '</div>';
}
// alert on due date
$moreforfilter .= '<div class="divsearchfield">';
$moreforfilter .= '<label for="search_option" class="opacitymedium valignmiddle">'.$langs->trans('Alert').' </label><input type="checkbox" name="search_option" id="search_option" class="opacitymedium valignmiddle" value="late"'.($search_option == 'late' ? ' checked' : '').'>';
$moreforfilter .= '</div>';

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

// Show the massaction checkboxes only when this page is not opened from the Extended POS
if ($massactionbutton && $contextpage != 'poslist') {
	$selectedfields .= $form->showCheckAddButtons('checkforselect', 1);
}

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste'.($moreforfilter ? " listwithfilterbefore" : "").'">'."\n";

// Fields title search
// --------------------------------------------------------------------
print '<tr class="liste_titre_filter">';

// Action column
if ($conf->main_checkbox_left_column) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn">';
	$searchpicto = $form->showFilterButtons('left');
	print $searchpicto;
	print '</td>';
}

if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER_IN_LIST')) {
	print '<td class="liste_titre">';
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
		// Technical ID
		case 'f.rowid':
			print '<td class="liste_titre center">';
			print '<input class="searchstring width50" type="text" name="search_id" value="'.dolPrintLabelForAttribute($search_id).'">';
			print '</td>';
			break;
		// Ref
		case 'f.ref':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth75imp" type="text" name="search_ref" value="'.dol_escape_htmltag($search_ref).'">';
			print '</td>';
			break;
		// Ref customer
		case 'f.ref_client':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth50imp" type="text" name="search_refcustomer" value="'.dol_escape_htmltag($search_refcustomer).'">';
			print '</td>';
			break;
		// Type
		case 'f.type':
			print '<td class="liste_titre maxwidthonsmartphone">';
			$listtype = array(
				Facture::TYPE_STANDARD => $langs->trans("InvoiceStandard"),
				Facture::TYPE_DEPOSIT => $langs->trans("InvoiceDeposit"),
				Facture::TYPE_CREDIT_NOTE => $langs->trans("InvoiceAvoir"),
				Facture::TYPE_REPLACEMENT => $langs->trans("InvoiceReplacement"),
			);
			if (getDolGlobalString('INVOICE_USE_SITUATION')) {
				$listtype[Facture::TYPE_SITUATION] = $langs->trans("InvoiceSituation");
			}
			//$listtype[Facture::TYPE_PROFORMA]=$langs->trans("InvoiceProForma");     // A proformat invoice is not an invoice but must be an order.
			// @phan-suppress-next-line PhanPluginSuspiciousParamOrder
			print $form->selectarray('search_type', $listtype, $search_type, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth75');
			print '</td>';
			break;
		// Invoice Subtype
		case 'f.subtype':
			print '<td class="liste_titre maxwidthonsmartphone center">';
			print $form->selectarray('search_subtype', $subtypearray, $search_subtype, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth100');
			print '</td>';
			break;
		// Date invoice
		case 'f.datef':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_start ? $search_date_start : -1, 'search_date_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_end ? $search_date_end : -1, 'search_date_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Date valid
		case 'f.date_valid':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_valid_start ? $search_date_valid_start : -1, 'search_date_valid_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_valid_end ? $search_date_valid_end : -1, 'search_date_valid_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Date due
		case 'f.date_lim_reglement':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datelimit_start ? $search_datelimit_start : -1, 'search_datelimit_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datelimit_end ? $search_datelimit_end : -1, 'search_datelimit_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Project ref
		case 'p.ref':
			print '<td class="liste_titre"><input class="flat maxwidth50imp" type="text" name="search_project_ref" value="'.dol_escape_htmltag($search_project_ref).'"></td>';
			break;
		// Project label
		case 'p.title':
			print '<td class="liste_titre"><input class="flat maxwidth50imp" type="text" name="search_project" value="'.dol_escape_htmltag($search_project).'"></td>';
			break;
		// Thirdparty
		case 's.nom':
			print '<td class="liste_titre"><input class="flat maxwidth75imp" type="text" name="search_company" value="'.dol_escape_htmltag((string) $search_company).'"'.($socid > 0 ? " disabled" : "").'></td>';
			break;
		// Alias
		case 's.name_alias':
			print '<td class="liste_titre"><input class="flat maxwidth75imp" type="text" name="search_company_alias" value="'.dol_escape_htmltag($search_company_alias).'"></td>';
			break;
		// Parent company
		case 's2.nom':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth100" type="text" name="search_parent_name" value="'.dol_escape_htmltag($search_parent_name).'">';
			print '</td>';
			break;
		// Customer Code
		case 's.code_client':
			print '<td class="liste_titre"><input class="flat maxwidth75imp" type="text" name="search_customer_code" value="'.dol_escape_htmltag($search_customer_code).'"></td>';
			break;
		// Town
		case 's.town':
			print '<td class="liste_titre"><input class="flat maxwidth75imp" type="text" name="search_town" value="'.dol_escape_htmltag($search_town).'"></td>';
			break;
		// Zip
		case 's.zip':
			print '<td class="liste_titre"><input class="flat maxwidth50imp" type="text" name="search_zip" value="'.dol_escape_htmltag($search_zip).'"></td>';
			break;
		// State
		case 'state.nom':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth50imp" type="text" name="search_state" value="'.dol_escape_htmltag($search_state).'">';
			print '</td>';
			break;
		// Country
		case 'country.code_iso':
			print '<td class="liste_titre center">';
			print $form->select_country($search_country, 'search_country', '', 0, 'minwidth150imp maxwidth150', 'code2', 1, 0, 1, array(), 1);
			print '</td>';
			break;
		// Company type
		case 'typent.code':
			print '<td class="liste_titre maxwidthonsmartphone center">';
			print $form->selectarray("search_type_thirdparty", $formcompany->typent_array(0), $search_type_thirdparty, 1, 0, 0, '', 0, 0, 0, getDolGlobalString('SOCIETE_SORT_ON_TYPEENT', 'ASC'), 'maxwidth100', 1);
			print '</td>';
			break;
		// Payment mode
		case 'f.fk_mode_reglement':
			print '<td class="liste_titre">';
			print $form->select_types_paiements($search_paymentmode, 'search_paymentmode', '', 0, 1, 1, 0, 1, 'minwidth100 maxwidth100', 1);
			print '</td>';
			break;
		// Payment terms
		case 'f.fk_cond_reglement':
			print '<td class="liste_titre left">';
			print $form->getSelectConditionsPaiements((int) $search_paymentterms, 'search_paymentterms', -1, 1, 1, 'minwidth100 maxwidth100');
			print '</td>';
			break;
		// Bank account
		case 'ba.label':
			print '<td class="liste_titre">';
			$form->select_comptes($search_bankaccount, 'search_bankaccount', 0, '', 1, '', 0, 'maxwidth125');
			print '</td>';
			break;
		// Channel
		case 'f.fk_input_reason':
			print '<td class="liste_titre">';
			$form->selectInputReason($search_fk_input_reason, 'search_fk_input_reason', '', 1, '', 1);
			print '</td>';
			break;
		// Module source
		case 'f.module_source':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth75" type="text" name="search_module_source" value="'.dol_escape_htmltag($search_module_source).'">';
			print '</td>';
			break;
		// POS Terminal
		case 'f.pos_source':
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth50" type="text" name="search_pos_source" value="'.dol_escape_htmltag($search_pos_source).'">';
			print '</td>';
			break;
		case 'f.total_ht':
			// Amount without tax
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_montant_ht" value="'.dol_escape_htmltag($search_montant_ht).'">';
			print '</td>';
			break;
		case 'f.total_tva':
			// Amount vat
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_montant_vat" value="'.dol_escape_htmltag($search_montant_vat).'">';
			print '</td>';
			break;
		case 'f.total_localtax1':
			// Localtax1
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_montant_localtax1" value="'.dol_escape_htmltag($search_montant_localtax1).'">';
			print '</td>';
			break;
		case 'f.total_localtax2':
			// Localtax2
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_montant_localtax2" value="'.dol_escape_htmltag($search_montant_localtax2).'">';
			print '</td>';
			break;
		case 'f.total_ttc':
			// Amount inc tax
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_montant_ttc" value="'.dol_escape_htmltag($search_montant_ttc).'">';
			print '</td>';
			break;
		case 'u.login':
			// Author
			print '<td class="liste_titre center">';
			print '<input class="flat" size="4" type="text" name="search_login" value="'.dol_escape_htmltag($search_login).'">';
			print '</td>';
			break;
		case 'sale_representative':
			print '<td class="liste_titre"></td>';
			break;
		case 'f.situation_cycle_ref':
			print '<td class="liste_titre center">';
			print '<input class="flat searchstring maxwidth50" type="text" name="search_situation_cycle_ref" value="'.dolPrintHTMLForAttribute($search_situation_cycle_ref).'">';
			print '</td>';
			break;
		case 'f.situation_counter':
			print '<td class="liste_titre center">';
			print '<input class="flat searchstring maxwidth50" type="text" name="search_situation_counter" value="'.dolPrintHTMLForAttribute($search_situation_counter).'">';
			print '</td>';
			break;
		case 'f.situation_final':
			print '<td class="liste_titre center">';
			print $form->selectyesno('search_situation_final', $search_situation_final, 1, false, 1, 1);
			print '</td>';
			break;
		case 'f.retained_warranty':
			print '<td class="liste_titre" align="right">';
			print '</td>';
			break;
		case 'dynamount_payed':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		case 'rtp':
			print '<td class="liste_titre">';
			print '</td>';
			break;
		case 'f.multicurrency_code':
			// Currency
			print '<td class="liste_titre">';
			print $form->selectMultiCurrency($search_multicurrency_code, 'search_multicurrency_code', 1);
			print '</td>';
			break;
		case 'f.multicurrency_tx':
			// Currency rate
			print '<td class="liste_titre">';
			print '<input class="flat" type="text" size="4" name="search_multicurrency_tx" value="'.dol_escape_htmltag($search_multicurrency_tx).'">';
			print '</td>';
			break;
		case 'f.multicurrency_total_ht':
			// Amount
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_multicurrency_montant_ht" value="'.dol_escape_htmltag($search_multicurrency_montant_ht).'">';
			print '</td>';
			break;
		case 'f.multicurrency_total_vat':
			// Amount
			print '<td class="liste_titre right">';
			print '<input class="flat" type="text" size="4" name="search_multicurrency_montant_vat" value="'.dol_escape_htmltag($search_multicurrency_montant_vat).'">';
			print '</td>';
			break;
		case 'f.multicurrency_total_ttc':
			// Amount
			print '<td class="liste_titre right">';
			print '<input class="flat width75" type="text" name="search_multicurrency_montant_ttc" value="'.dol_escape_htmltag($search_multicurrency_montant_ttc).'">';
			print '</td>';
			break;
		case 'multicurrency_dynamount_payed':
			print '<td class="liste_titre">';
			print '</td>';
			break;
		case 'multicurrency_rtp':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		case 'total_pa':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		case 'total_margin':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		case 'total_margin_rate':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		case 'total_mark_rate':
			print '<td class="liste_titre right">';
			print '</td>';
			break;
		// Date creation
		case 'f.datec':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datec_start ? $search_datec_start : -1, 'search_datec_start', 1, 1, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'), 'tzuserrel');
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datec_end ? $search_datec_end : -1, 'search_datec_end', 1, 1, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'), 'tzuserrel');
			print '</div>';
			print '</td>';
			break;
		// Date modification
		case 'f.tms':
			print '<td class="liste_titre center">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datem_start ? $search_datem_start : -1, 'search_datem_start', 1, 1, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'), 'tzuserrel');
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_datem_end ? $search_datem_end : -1, 'search_datem_end', 1, 1, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'), 'tzuserrel');
			print '</div>';
			print '</td>';
			break;
		// Date closing
		case 'f.date_closing':
			print '<td class="liste_titre">';
			print '</td>';
			break;
		case 'f.note_public':
			// Note public
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth75" type="text" name="search_note_public" value="'.dol_escape_htmltag($search_note_public).'">';
			print '</td>';
			break;
		case 'f.note_private':
			// Note private
			print '<td class="liste_titre">';
			print '<input class="flat maxwidth75" type="text" name="search_note_private" value="'.dol_escape_htmltag($search_note_private).'">';
			print '</td>';
			break;
		case 'f.fk_fac_rec_source':
			// Template Invoice
			print '<td class="liste_titre maxwidthonsmartphone right">';
			print '<input class="flat maxwidth50imp" type="text" name="search_fac_rec_source_title" id="search_fac_rec_source_title" value="'.dol_escape_htmltag($search_fac_rec_source_title).'">';
			print '</td>';
			break;
		// Import key
		case 'f.import_key':
			print '<td class="liste_titre maxwidthonsmartphone center">';
			print '<input class="flat searchstring maxwidth50" type="text" name="search_import_key" value="'.dol_escape_htmltag($search_import_key).'">';
			print '</td>';
			break;
		// Dispute status
		case 'f.dispute_status':
			print '<td class="liste_titre center parentonrightofpage">';
			$liststatus = Facture::ARRAY_OF_DISPUTE_STATUS;
			// @phan-suppress-next-line PhanPluginSuspiciousParamOrder
			print $form->selectarray('search_dispute_status', $liststatus, $search_dispute_status, 1, 0, 0, '', 1, 0, 0, '', 'search_status width100 onrightofpage', 1);
			print '</td>';
			break;
		// Status
		case 'f.fk_statut':
			print '<td class="liste_titre center parentonrightofpage">';
			$liststatus = array(
				'0' => $langs->trans("BillShortStatusDraft"),
				'1' => $langs->trans("BillShortStatusNotPaid"),
				'99' => $langs->trans("BillStatusStarted"),
				'2' => $langs->trans("BillShortStatusPaid"),
				'3' => $langs->trans("BillShortStatusCanceled")
			);
			// @phan-suppress-next-line PhanPluginSuspiciousParamOrder
			print $form->multiselectarray('search_status', $liststatus, $search_status, 0, 0, 'search_status width100 onrightofpage', 1, 0);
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
	print '<td class="liste_titre center maxwidthsearch actioncolumn">';
	$searchpicto = $form->showFilterButtons();
	print $searchpicto;
	print '</td>';
} elseif ($contextpage == 'poslist') {
	print '<td class="liste_titre center actioncolumn"></td>';
}
print "</tr>\n";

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
if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER_IN_LIST')) {
	print_liste_field_titre('#', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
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
	switch ($key) {
		case 'f.rowid':
			print_liste_field_titre($arrayfields['f.rowid']['label'], $_SERVER['PHP_SELF'], 'f.rowid', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.ref':
			print_liste_field_titre($arrayfields['f.ref']['label'], $_SERVER['PHP_SELF'], 'f.ref', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.ref_client':
			print_liste_field_titre($arrayfields['f.ref_client']['label'], $_SERVER["PHP_SELF"], 'f.ref_client', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.type':
			print_liste_field_titre($arrayfields['f.type']['label'], $_SERVER["PHP_SELF"], 'f.type', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.subtype':
			print_liste_field_titre($arrayfields['f.subtype']['label'], $_SERVER["PHP_SELF"], 'f.subtype', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.datef':
			print_liste_field_titre($arrayfields['f.datef']['label'], $_SERVER['PHP_SELF'], 'f.datef', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.date_valid':
			print_liste_field_titre($arrayfields['f.date_valid']['label'], $_SERVER['PHP_SELF'], 'f.date_valid', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.date_lim_reglement':
			print_liste_field_titre($arrayfields['f.date_lim_reglement']['label'], $_SERVER['PHP_SELF'], "f.date_lim_reglement", '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.ref':
			$langs->load("projects");
			print_liste_field_titre($arrayfields['p.ref']['label'], $_SERVER['PHP_SELF'], "p.ref", '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.title':
			print_liste_field_titre($arrayfields['p.title']['label'], $_SERVER['PHP_SELF'], "p.title", '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.nom':
			print_liste_field_titre($arrayfields['s.nom']['label'], $_SERVER['PHP_SELF'], 's.nom', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.name_alias':
			// False positive @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['s.name_alias']['label'], $_SERVER['PHP_SELF'], 's.name_alias', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's2.nom':
			print_liste_field_titre($arrayfields['s2.nom']['label'], $_SERVER['PHP_SELF'], 's2.nom', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.code_client':
			print_liste_field_titre($arrayfields['s.code_client']['label'], $_SERVER['PHP_SELF'], 's.code_client', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.town':
			print_liste_field_titre($arrayfields['s.town']['label'], $_SERVER["PHP_SELF"], 's.town', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.zip':
			print_liste_field_titre($arrayfields['s.zip']['label'], $_SERVER["PHP_SELF"], 's.zip', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'state.nom':
			print_liste_field_titre($arrayfields['state.nom']['label'], $_SERVER["PHP_SELF"], "state.nom", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'country.code_iso':
			print_liste_field_titre($arrayfields['country.code_iso']['label'], $_SERVER["PHP_SELF"], "country.code_iso", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'typent.code':
			print_liste_field_titre($arrayfields['typent.code']['label'], $_SERVER["PHP_SELF"], "typent.code", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.fk_mode_reglement':
			print_liste_field_titre($arrayfields['f.fk_mode_reglement']['label'], $_SERVER["PHP_SELF"], "f.fk_mode_reglement", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.fk_cond_reglement':
			print_liste_field_titre($arrayfields['f.fk_cond_reglement']['label'], $_SERVER["PHP_SELF"], "f.fk_cond_reglement", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'ba.label':
			print_liste_field_titre($arrayfields['ba.label']['label'], $_SERVER["PHP_SELF"], "ba.label", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.fk_input_reason':
			print_liste_field_titre($arrayfields['f.fk_input_reason']['label'], $_SERVER['PHP_SELF'], 'f.fk_input_reason', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.module_source':
			print_liste_field_titre($arrayfields['f.module_source']['label'], $_SERVER["PHP_SELF"], "f.module_source", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.pos_source':
			print_liste_field_titre($arrayfields['f.pos_source']['label'], $_SERVER["PHP_SELF"], "f.pos_source", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.total_ht':
			print_liste_field_titre($arrayfields['f.total_ht']['label'], $_SERVER['PHP_SELF'], 'f.total_ht', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.total_tva':
			print_liste_field_titre($arrayfields['f.total_tva']['label'], $_SERVER['PHP_SELF'], 'f.total_tva', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.total_localtax1':
			print_liste_field_titre($arrayfields['f.total_localtax1']['label'], $_SERVER['PHP_SELF'], 'f.localtax1', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.total_localtax2':
			print_liste_field_titre($arrayfields['f.total_localtax2']['label'], $_SERVER['PHP_SELF'], 'f.localtax2', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.total_ttc':
			print_liste_field_titre($arrayfields['f.total_ttc']['label'], $_SERVER['PHP_SELF'], 'f.total_ttc', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'u.login':
			print_liste_field_titre($arrayfields['u.login']['label'], $_SERVER["PHP_SELF"], 'u.login', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'sale_representative':
			print_liste_field_titre($arrayfields['sale_representative']['label'], $_SERVER["PHP_SELF"], "", "", "$param", '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.situation_cycle_ref':
			print_liste_field_titre($arrayfields['f.situation_cycle_ref']['label'], $_SERVER['PHP_SELF'], 'f.situation_cycle_ref', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.situation_counter':
			print_liste_field_titre($arrayfields['f.situation_counter']['label'], $_SERVER['PHP_SELF'], 'f.situation_counter', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.situation_final':
			print_liste_field_titre($arrayfields['f.situation_final']['label'], $_SERVER['PHP_SELF'], 'f.situation_final', '', $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'f.retained_warranty':
			print_liste_field_titre($arrayfields['f.retained_warranty']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'dynamount_payed':
			print_liste_field_titre($arrayfields['dynamount_payed']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'rtp':
			print_liste_field_titre($arrayfields['rtp']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.multicurrency_code':
			print_liste_field_titre($arrayfields['f.multicurrency_code']['label'], $_SERVER['PHP_SELF'], 'f.multicurrency_code', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.multicurrency_tx':
			print_liste_field_titre($arrayfields['f.multicurrency_tx']['label'], $_SERVER['PHP_SELF'], 'f.multicurrency_tx', '', $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'f.multicurrency_total_ht':
			print_liste_field_titre($arrayfields['f.multicurrency_total_ht']['label'], $_SERVER['PHP_SELF'], 'f.multicurrency_total_ht', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.multicurrency_total_vat':
			print_liste_field_titre($arrayfields['f.multicurrency_total_vat']['label'], $_SERVER['PHP_SELF'], 'f.multicurrency_total_tva', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.multicurrency_total_ttc':
			print_liste_field_titre($arrayfields['f.multicurrency_total_ttc']['label'], $_SERVER['PHP_SELF'], 'f.multicurrency_total_ttc', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'multicurrency_dynamount_payed':
			print_liste_field_titre($arrayfields['multicurrency_dynamount_payed']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'multicurrency_rtp':
			print_liste_field_titre($arrayfields['multicurrency_rtp']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'total_pa':
			print_liste_field_titre($arrayfields['total_pa']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'total_margin':
			print_liste_field_titre($arrayfields['total_margin']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'total_margin_rate':
			print_liste_field_titre($arrayfields['total_margin_rate']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'total_mark_rate':
			print_liste_field_titre($arrayfields['total_mark_rate']['label'], $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'f.datec':
			print_liste_field_titre($arrayfields['f.datec']['label'], $_SERVER["PHP_SELF"], "f.datec", "", $param, '', $sortfield, $sortorder, 'nowraponall center ');
			$totalarray['nbfield']++;
			break;
		case 'f.tms':
			print_liste_field_titre($arrayfields['f.tms']['label'], $_SERVER["PHP_SELF"], "f.tms", "", $param, '', $sortfield, $sortorder, 'nowraponall center ');
			$totalarray['nbfield']++;
			break;
		case 'f.date_closing':
			print_liste_field_titre($arrayfields['f.date_closing']['label'], $_SERVER["PHP_SELF"], "f.date_closing", "", $param, '', $sortfield, $sortorder, 'nowraponall center ');
			$totalarray['nbfield']++;
			break;
		case 'f.note_public':
			print_liste_field_titre($arrayfields['f.note_public']['label'], $_SERVER["PHP_SELF"], "f.note_public", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
			break;
		case 'f.note_private':
			print_liste_field_titre($arrayfields['f.note_private']['label'], $_SERVER["PHP_SELF"], "f.note_private", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
			break;
		case 'f.fk_fac_rec_source':
			print_liste_field_titre($arrayfields['f.fk_fac_rec_source']['label'], $_SERVER["PHP_SELF"], "facrec.titre", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		// Import key
		case 'f.import_key':
			print_liste_field_titre($arrayfields['f.import_key']['label'], $_SERVER["PHP_SELF"], "f.import_key", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		// Dispute status
		case 'f.dispute_status':
			print_liste_field_titre($arrayfields['f.dispute_status']['label'], $_SERVER["PHP_SELF"], "f.dispute_status,f.ref", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		// Status
		case 'f.fk_statut':
			print_liste_field_titre($arrayfields['f.fk_statut']['label'], $_SERVER["PHP_SELF"], "f.fk_statut,f.paye,f.type", "", $param, '', $sortfield, $sortorder, 'center ');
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
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', $param, '', $sortfield, $sortorder, 'maxwidthsearch center ');
	$totalarray['nbfield']++;
} elseif ($contextpage == 'poslist') {
	print_liste_field_titre("Action", $_SERVER["PHP_SELF"], "", '', $param, '', $sortfield, $sortorder, 'center actioncolumn ');
	$totalarray['nbfield']++;
}

print "</tr>\n";

$projectstatic = new Project($db);
$discount = new DiscountAbsolute($db);
$userstatic = new User($db);

// Loop on record
// --------------------------------------------------------------------
if ($num > 0) {
	$i = 0;
	$savnbfield = $totalarray['nbfield'];
	$totalarray = array();
	$totalarray['nbfield'] = 0;
	$totalarray['val'] = array();
	$totalarray['val']['f.total_ht'] = 0;
	$totalarray['val']['f.total_tva'] = 0;
	$totalarray['val']['f.total_localtax1'] = 0;
	$totalarray['val']['f.total_localtax2'] = 0;
	$totalarray['val']['f.total_ttc'] = 0;
	$totalarray['val']['dynamount_payed'] = 0;
	$totalarray['val']['rtp'] = 0;

	$typenArray = $formcompany->typent_array(1);

	$with_margin_info = false;
	if (isModEnabled('margin') && (
		!empty($arrayfields['total_pa']['checked'])
		|| !empty($arrayfields['total_margin']['checked'])
		|| !empty($arrayfields['total_margin_rate']['checked'])
		|| !empty($arrayfields['total_mark_rate']['checked'])
	)
	) {
		$with_margin_info = true;
	}
	$total_ht = 0;
	$total_margin = 0;

	$imaxinloop = ($limit ? min($num, $limit) : $num);
	$showcountrylabelinlist = getDolGlobalInt('MAIN_DISPLAY_COUNTRY_LABEL_IN_LIST');	// Hidden option to show country label instead of flag
	while ($i < $imaxinloop) {
		$obj = $db->fetch_object($resql);
		if (empty($obj)) {
			break; // Should not happen
		}

		$datelimit = $db->jdate($obj->datelimite);

		$facturestatic->id = $obj->id;
		$facturestatic->ref = $obj->ref;
		$facturestatic->ref_client = $obj->ref_client;		// deprecated
		$facturestatic->ref_customer = $obj->ref_client;
		$facturestatic->type = $obj->type;
		$facturestatic->subtype = $obj->subtype;
		$facturestatic->total_ht = $obj->total_ht;
		$facturestatic->total_tva = $obj->total_tva;
		$facturestatic->total_ttc = $obj->total_ttc;
		$facturestatic->multicurrency_code = $obj->multicurrency_code;
		$facturestatic->multicurrency_tx = $obj->multicurrency_tx;
		$facturestatic->multicurrency_total_ht = $obj->multicurrency_total_ht;
		$facturestatic->multicurrency_total_tva = $obj->multicurrency_total_vat;
		$facturestatic->multicurrency_total_ttc = $obj->multicurrency_total_ttc;
		$facturestatic->status = $obj->status;
		$facturestatic->close_code = $obj->close_code;
		$facturestatic->total_ttc = $obj->total_ttc;
		$facturestatic->paye = $obj->paye;
		$facturestatic->socid = $obj->fk_soc;

		$facturestatic->date = $db->jdate($obj->datef);
		$facturestatic->date_validation = $db->jdate($obj->date_valid);
		$facturestatic->date_lim_reglement = $db->jdate($obj->datelimite);

		$facturestatic->note_public = $obj->note_public;
		$facturestatic->note_private = $obj->note_private;

		if (getDolGlobalString('INVOICE_USE_SITUATION') && getDolGlobalString('INVOICE_USE_RETAINED_WARRANTY')) {
			$facturestatic->retained_warranty = $obj->retained_warranty;
			$facturestatic->retained_warranty_date_limit = $obj->retained_warranty_date_limit;
			$facturestatic->situation_final = $obj->situation_final;
			$facturestatic->situation_cycle_ref = $obj->situation_cycle_ref;
			$facturestatic->situation_counter = $obj->situation_counter;
		}

		$facturestatic->payment_reference = $obj->payment_reference;
		$facturestatic->dispute_status = $obj->dispute_status;

		$companystatic->id = $obj->socid;
		$companystatic->name = $obj->name;
		$companystatic->name_alias = $obj->alias;
		$companystatic->client = $obj->client;
		$companystatic->fournisseur = $obj->fournisseur;
		$companystatic->code_client = $obj->code_client;
		$companystatic->code_compta_client = $obj->code_compta_client;
		$companystatic->code_fournisseur = $obj->code_fournisseur;
		$companystatic->code_compta_fournisseur = $obj->code_compta_fournisseur;
		$companystatic->email = $obj->email;
		$companystatic->phone = $obj->phone;
		$companystatic->fax = $obj->fax;
		$companystatic->address = $obj->address;
		$companystatic->zip = $obj->zip;
		$companystatic->town = $obj->town;
		$companystatic->country_code = $obj->country_code;

		$projectstatic->id = $obj->project_id;
		$projectstatic->ref = $obj->project_ref;
		$projectstatic->title = $obj->project_label;

		// Get amounts in main currency and in foreign currency with one call for each
		$tmppaiement = $facturestatic->getSommePaiement(-1);
		$tmpcreditnotes = $facturestatic->getSumCreditNotesUsed(-1);
		$tmpdeposits = $facturestatic->getSumDepositsUsed(-1);

		$paiement = is_array($tmppaiement) ? $tmppaiement['alreadypaid'] : 0;
		$totalcreditnotes = is_array($tmpcreditnotes) ? $tmpcreditnotes['totalcreditnotes'] : 0;
		$totaldeposits = is_array($tmpdeposits) ? $tmpdeposits['totaldeposits'] : 0;
		$totalallpayments = $paiement + $totalcreditnotes + $totaldeposits;
		$remaintopay = $obj->total_ttc - $totalallpayments;

		$multicurrency_paiement = is_array($tmppaiement) ? $tmppaiement['alreadypaid_multicurrency'] : 0;
		$multicurrency_totalcreditnotes = is_array($tmpcreditnotes) ? $tmpcreditnotes['totalcreditnotes_multicurrency'] : 0;
		$multicurrency_totaldeposits = is_array($tmpdeposits) ? $tmpdeposits['totaldeposits_multicurrency'] : 0;

		$totalallpayments = $paiement + $totalcreditnotes + $totaldeposits;
		$remaintopay = (float) price2num($facturestatic->total_ttc - $totalallpayments, 'MT');

		$multicurrency_totalpay = $multicurrency_paiement + $multicurrency_totalcreditnotes + $multicurrency_totaldeposits;
		$multicurrency_remaintopay = (float) price2num($facturestatic->multicurrency_total_ttc - $multicurrency_totalpay);

		if (in_array($facturestatic->status, [Facture::STATUS_CLOSED, Facture::STATUS_ABANDONED])) {
			$remaintopay = 0;
			$multicurrency_remaintopay = 0;
		}
		if ($facturestatic->type == Facture::TYPE_CREDIT_NOTE && $obj->paye == 1) {		// If credit note closed, we take into account the amount not yet consumed
			$remaincreditnote = $discount->getAvailableDiscounts($companystatic, null, 'rc.fk_facture_source='.$facturestatic->id);
			$remaintopay = -$remaincreditnote;
			$totalallpayments = price2num($facturestatic->total_ttc - $remaintopay);
			$multicurrency_remaincreditnote = $discount->getAvailableDiscounts($companystatic, null, 'rc.fk_facture_source='.$facturestatic->id, 0, 0, 1);
			$multicurrency_remaintopay = -$multicurrency_remaincreditnote;
			$multicurrency_totalpay = (float) price2num($facturestatic->multicurrency_total_ttc - $multicurrency_remaintopay);
		}

		$facturestatic->alreadypaid = $paiement;
		$facturestatic->totalpaid = $paiement;
		$facturestatic->totalcreditnotes = $totalcreditnotes;
		$facturestatic->totaldeposits = $totaldeposits;

		$marginInfo = array();
		if ($with_margin_info) {
			$facturestatic->fetch_lines();
			$marginInfo = $formmargin->getMarginInfosArray($facturestatic);
			$total_ht += $obj->total_ht;
			$total_margin += $marginInfo['total_margin'];
		}

		$object = $facturestatic;

		if ($mode == 'kanban') {
			if ($i == 0) {
				print '<tr class="trkanban"><td colspan="'.$savnbfield.'">';
				print '<div class="box-flex-container kanban">';
			}
			// Output Kanban
			if ($massactionbutton || $massaction) { // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
				$selected = 0;
				if (in_array($object->id, $arrayofselected)) {
					$selected = 1;
				}
			}

			$arraydata = array('alreadypaid' => $paiement, 'thirdparty' => $companystatic->getNomUrl(1, '', 12), 'userauthor' => $userstatic->getNomUrl(1), 'selected' => in_array($object->id, $arrayofselected));
			print $facturestatic->getKanbanView('', $arraydata);
			if ($i == ($imaxinloop - 1)) {
				print '</div>';
				print '</td></tr>';
			}
		} else {
			// Show line of result
			$j = 0;
			print '<tr data-rowid="'.$object->id.'" class="oddeven row-with-select status'.$object->status.((getDolGlobalInt('MAIN_FINISHED_LINES_OPACITY') == 1 && $obj->status > 1) ? ' opacitymedium' : '').'"';
			if ($contextpage == 'poslist') {
				print ' onclick="if (event.target.closest(\'.dropdown, .actioncolumn, a, input\')) return; parent.$(\'#poslines\').load(\'invoice.php?action=history&placeid='.$obj->id.'\', function() {parent.$.colorbox.close();';
				if (strpos($obj->ref, 'PROV') !== false) {
					//If is a draft invoice, load var to be able to add products
					$place = str_replace(")", "", str_replace("(PROV-POS".$_SESSION["takeposterminal"]."-", "", $obj->ref));
					print 'parent.place=\''.dol_escape_js($place).'\'';
				}
				print '});"';
			}
			print '>';

			// Action column
			if ($conf->main_checkbox_left_column) {
				print '<td class="nowrap center">';
				if (($massactionbutton || $massaction) && $contextpage != 'poslist') {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
					$selected = 0;
					if (in_array($obj->id, $arrayofselected)) {
						$selected = 1;
					}
					print '<input id="cb'.$obj->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->id.'"'.($selected ? ' checked="checked"' : '').'>';
				}
				print '</td>';
				if (!$i) {
					$totalarray['nbfield']++;
				}
			}

			// No
			if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER_IN_LIST')) {
				print '<td>'.(($offset * $limit) + $i).'</td>';
				if (!$i) {
					$totalarray['nbfield']++;
				}
			}

			$currencykey = !empty($obj->multicurrency_code) ? $obj->multicurrency_code : $conf->currency;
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
					case 'f.rowid':
						print '<td class="center" data-key="id">'.((int) $obj->id).'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Ref
					case 'f.ref':
						// When the customer ref column is not displayed, we show the customer ref under the ref
						$showrefcustomerunderref = (empty($arrayfields['f.ref_client']['checked']) && (string) $obj->ref_client !== '');
						print '<td class="nowraponall'.($showrefcustomerunderref ? ' tdlineheightsmall' : '').'">';

						// No overflow hidden on this div, so the dropdown of documents is not cut. Only the customer ref is truncated.
						print '<div class="inline-block lineheightsmall">';
						if ($contextpage == 'poslist') {
							print dolPrintHTML($obj->ref);
						} else {
							print $facturestatic->getNomUrl(1, '', 200, 0, '', 0, 1);
						}

						$filename = dol_sanitizeFileName($obj->ref);
						$filepath = $conf->invoice->multidir_output[$obj->entity] ?? $conf->invoice->dir_output;
						$filedir = $filepath.'/'.$filename;

						$urlsource = $_SERVER['PHP_SELF'].'?id='.$obj->id;
						print $formfile->getDocumentsLink($facturestatic->element, $filename, $filedir);
						if ($showrefcustomerunderref) {
							print '<div class="tdoverflowmax200"><span class="spantitle" title="'.dolPrintHTMLForAttribute($obj->ref_client).'">'.dolPrintHTML($obj->ref_client).'</span></div>';
						}
						print '</div>';

						print "</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Customer ref
					case 'f.ref_client':
						$tdcss = (getDolGlobalInt('MAIN_SHOW_GLOBAL_REF_CUSTOMER_SUPPLIER') ? 'class="minwidth400 maxwidth400"' : 'class="nowrap tdoverflowmax200"');
						print '<td title="'.dolPrintHTMLForAttribute($obj->ref_client).'" '.$tdcss.'>';
						print '<span class="doltext opacitymedium">';
						print dolPrintHTML($obj->ref_client);
						print '</span>';
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Type
					case 'f.type':
						print '<td class="nowraponall tdoverflowmax100" title="'.$facturestatic->getLibType().'">';
						print $facturestatic->getLibType(2);
						print "</td>";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Invoice Subtype
					case 'f.subtype':
						$labeltoshow = '';
						if ($facturestatic->subtype > 0) {
							$labeltoshow = $facturestatic->getSubtypeLabel('facture');
						}
						print '<td class="nowraponall tdoverflowmax300" title="'.$labeltoshow.'">';
						print $labeltoshow;
						print "</td>";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Date
					case 'f.datef':
						print '<td class="nowraponall center">';
						print dol_print_date($db->jdate($obj->datef), 'day');
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Date
					case 'f.date_valid':
						print '<td class="nowraponall center">';
						print dol_print_date($db->jdate($obj->date_valid), 'day');
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Date limit
					case 'f.date_lim_reglement':
						print '<td class="nowraponall center">'.dol_print_date($datelimit, 'day');
						if ($facturestatic->hasDelay()) {
							print img_warning($langs->trans('Alert').' - '.$langs->trans('Late'));
						}
						print '</td>';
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
						print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($projectstatic->title).'">';
						if ($obj->project_id > 0) {
							print '<span class="spantitle">'.dol_escape_htmltag($projectstatic->title).'</span>';
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Third party
					case 's.nom':
						print '<td class="tdoverflowmax150">';
						if ($contextpage == 'poslist') {
							print dol_escape_htmltag($companystatic->name);
						} else {
							print $companystatic->getNomUrl(1, 'customer', 0, 0, -1, empty($arrayfields['s.name_alias']['checked']) ? 0 : 1);
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Alias name
					case 's.name_alias':
						print '<td class="tdoverflowmax150" title="'.dol_escape_htmltag($companystatic->name_alias).'">';
						print '<span class="spantitle">'.dol_escape_htmltag($companystatic->name_alias).'</span>';
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Parent company
					case 's2.nom':
						print '<td class="tdoverflowmax200">';
						if ($obj->fk_parent > 0) {
							if (!isset($company_url_list[$obj->fk_parent])) {
								$companyparent = new Societe($db);
								$res = $companyparent->fetch($obj->fk_parent);
								if ($res > 0) {
									$company_url_list[$obj->fk_parent] = $companyparent->getNomUrl(1);
								}
							}
							if (isset($company_url_list[$obj->fk_parent])) {
								print $company_url_list[$obj->fk_parent];
							}
						}
						print "</td>";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Customer Code
					case 's.code_client':
						print '<td class="tdoverflowmax150" title="'.dol_escape_htmltag($companystatic->code_client).'">';
						print dol_escape_htmltag($companystatic->code_client);
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Town
					case 's.town':
						print '<td class="tdoverflowmax100" title="'.dol_escape_htmltag($obj->town).'">';
						print dolPrintLabel($obj->town);
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Zip
					case 's.zip':
						print '<td class="nowraponall">';
						print dolPrintLabel($obj->zip);
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// State
					case 'state.nom':
						print '<td class="tdoverflowmax100" title="'.dol_escape_htmltag($obj->state_name).'">'.dol_escape_htmltag($obj->state_name)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Country
					case 'country.code_iso':
						$tmparray = getCountry($obj->fk_pays, 'all');
						print '<td class="center tdoverflowmax100" title="'.dol_escape_htmltag($tmparray['label']).'">';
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
					// Type ent
					case 'typent.code':
						if (!is_array($typenArray) || count($typenArray) == 0) {
							$typenArray = $formcompany->typent_array(1);
						}
						print '<td class="center tdoverflowmax100" title="'.dolPrintHTMLForAttribute($typenArray[$obj->typent_code] ?? '').'">';
						if (!empty($obj->typent_code)) {
							print $typenArray[$obj->typent_code] ?? '';
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Staff
					case 'staff.code':
						if (!is_array($conf->cache['staff']) || count($conf->cache['staff']) == 0) {
							$conf->cache['staff'] = $formcompany->effectif_array(1);
						}
						print '<td class="center tdoverflowmax100" title="'.dolPrintHTML($conf->cache['staff'][$obj->staff_code]).'">';
						print $conf->cache['staff'][$obj->staff_code];
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Payment mode
					case 'f.fk_mode_reglement':
						$s = $form->form_modes_reglement($_SERVER['PHP_SELF'], $obj->fk_mode_reglement, 'none', '', -1, 0, '', 1);
						print '<td class="tdoverflowmax100" title="'.dol_escape_htmltag($s).'">';
						print $s;
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Payment terms
					case 'f.fk_cond_reglement':
						$s = $form->form_conditions_reglement($_SERVER['PHP_SELF'], $obj->fk_cond_reglement, 'none', 0, '', -1, -1, 1);
						print '<td class="tdoverflowmax100" title="'.dol_escape_htmltag($s).'">';
						print $s;
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Bank account
					case 'ba.label':
						print '<td class="tdoverflowmax150">';
						if (!empty($obj->bid)) {
							$accountstatic->id = $obj->bid;
							$accountstatic->ref = $obj->bref;
							$accountstatic->label = $obj->blabel;
							$accountstatic->number = $obj->bnumber;
							$accountstatic->account_number = $obj->baccount_number;
							$accountstatic->accountancy_journal = $obj->baccountancy_journal;
							print $accountstatic->getNomUrl(1);
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Input channel
					case 'f.fk_input_reason':
						print '<td>';
						$form->formInputReason($_SERVER['PHP_SELF'], (string) $obj->fk_input_reason, 'none');
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Module Source
					case 'f.module_source':
						print '<td>';
						print dol_escape_htmltag($obj->module_source);
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// POS Terminal
					case 'f.pos_source':
						print '<td>';
						print dol_escape_htmltag($obj->pos_source);
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Amount HT
					case 'f.total_ht':
						print '<td class="right nowraponall"><span class="amount">'.price($obj->total_ht)."</span></td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'f.total_ht';
						}
						$totalarray['val']['f.total_ht'] += $obj->total_ht;
						break;
					// Amount VAT
					case 'f.total_tva':
						print '<td class="right nowraponall amount">'.price($obj->total_tva)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'f.total_tva';
						}
						$totalarray['val']['f.total_tva'] += $obj->total_tva;
						break;
					// Amount LocalTax1
					case 'f.total_localtax1':
						print '<td class="right nowraponall amount">'.price($obj->total_localtax1)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'f.total_localtax1';
						}
						$totalarray['val']['f.total_localtax1'] += $obj->total_localtax1;
						break;
					// Amount LocalTax2
					case 'f.total_localtax2':
						print '<td class="right nowraponall amount">'.price($obj->total_localtax2)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'f.total_localtax2';
						}
						$totalarray['val']['f.total_localtax2'] += $obj->total_localtax2;
						break;
					// Amount TTC
					case 'f.total_ttc':
						print '<td class="right nowraponall amount">'.price($obj->total_ttc)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'f.total_ttc';
						}
						$totalarray['val']['f.total_ttc'] += $obj->total_ttc;
						break;
					// Author
					case 'u.login':
						$userstatic->id = $obj->fk_user_author;
						$userstatic->login = $obj->login;
						$userstatic->lastname = $obj->lastname;
						$userstatic->firstname = $obj->firstname;
						$userstatic->email = $obj->user_email;
						$userstatic->status = $obj->user_statut;
						$userstatic->entity = $obj->entity;
						$userstatic->photo = $obj->photo;
						$userstatic->office_phone = $obj->office_phone;
						$userstatic->office_fax = $obj->office_fax;
						$userstatic->user_mobile = $obj->user_mobile;
						$userstatic->job = $obj->job;
						$userstatic->gender = $obj->gender;
						print '<td class="tdoverflowmax100">';
						if ($userstatic->id) {
							print $userstatic->getNomUrl(-1);
						} else {
							print '&nbsp;';
						}
						print "</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'sale_representative':
						// Sales representatives
						print '<td class="nowraponall">';
						if ($obj->socid > 0) {
							$listsalesrepresentatives = $companystatic->getSalesRepresentatives($user);
							if ($listsalesrepresentatives < 0) {
								dol_print_error($db);
							}
							$nbofsalesrepresentative = count($listsalesrepresentatives);
							if ($nbofsalesrepresentative > 6) {
								// We print only number
								print $nbofsalesrepresentative;
							} elseif ($nbofsalesrepresentative > 0) {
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
									$userstatic->office_phone = $salesrep['office_phone'];
									$userstatic->office_fax = $salesrep['office_fax'];
									$userstatic->user_mobile = $salesrep['user_mobile'];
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
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'f.situation_cycle_ref':
						print '<td class="center">'.(!empty($obj->situation_cycle_ref) ? ((int) $obj->situation_cycle_ref) : '').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'f.situation_counter':
						print '<td class="center">'.(!empty($obj->situation_cycle_ref) ? ((int) $obj->situation_counter) : '').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'f.situation_final':
						print '<td class="center">'.(!empty($obj->situation_cycle_ref) ? yn($obj->situation_final) : '').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'f.retained_warranty':
						print '<td align="right">'.(!empty($obj->retained_warranty) ? price($obj->retained_warranty).'%' : '&nbsp;').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					case 'dynamount_payed':
						print '<td class="right nowraponall amount">'.(!empty($totalallpayments) ? price($totalallpayments, 0, $langs) : '&nbsp;').'</td>'; // TODO Use a denormalized field
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'dynamount_payed';
						}
						$totalarray['val']['dynamount_payed'] += $totalallpayments;
						break;
					// Pending amount
					case 'rtp':
						print '<td class="right nowraponall amount">';
						print(!empty($remaintopay) ? price($remaintopay, 0, $langs) : '&nbsp;');
						print '</td>'; // TODO Use a denormalized field
						if (!$i) {
							$totalarray['nbfield']++;
						}
						if (!$i) {
							$totalarray['pos'][$totalarray['nbfield']] = 'rtp';
						}
						$totalarray['val']['rtp'] += $remaintopay;
						break;
					// Currency
					case 'f.multicurrency_code':
						if (!getDolGlobalString('MAIN_SHOW_ONLY_CODE_MULTICURRENCY') && !empty($obj->multicurrency_code)) {
							$title = $obj->multicurrency_code.' - '.$langs->transnoentitiesnoconv('Currency'.$obj->multicurrency_code);
							$label = $langs->transnoentitiesnoconv('Currency'.$obj->multicurrency_code);
						} else {
							$title = $obj->multicurrency_code;
							$label = $obj->multicurrency_code;
						}
						print '<td class="nowraponall tdoverflowmax125" title="'.dolPrintHTMLForAttribute($title).'">';
						print dolPrintHTML($label);
						print "</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Currency rate
					case 'f.multicurrency_tx':
						print '<td class="nowraponall">';
						$form->form_multicurrency_rate($_SERVER['PHP_SELF'].'?id='.$obj->id, $obj->multicurrency_tx, 'none', $obj->multicurrency_code);
						print "</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Amount HT
					case 'f.multicurrency_total_ht':
						print '<td class="right nowraponall amount">'.price($obj->multicurrency_total_ht)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pospercurrency'][$totalarray['nbfield']] = 'f.multicurrency_total_ht';
						}
						$totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_ht'] = ($totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_ht'] ?? 0) + $obj->multicurrency_total_ht;
						break;
					// Amount VAT
					case 'f.multicurrency_total_vat':
						print '<td class="right nowraponall amount">'.price($obj->multicurrency_total_vat)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pospercurrency'][$totalarray['nbfield']] = 'f.multicurrency_total_vat';
						}
						$totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_vat'] = ($totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_vat'] ?? 0) + $obj->multicurrency_total_vat;
						break;
					// Amount TTC
					case 'f.multicurrency_total_ttc':
						print '<td class="right nowraponall amount">'.price($obj->multicurrency_total_ttc)."</td>\n";
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pospercurrency'][$totalarray['nbfield']] = 'f.multicurrency_total_ttc';
						}
						$totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_ttc'] = ($totalarray['valpercurrency'][$currencykey]['f.multicurrency_total_ttc'] ?? 0) + $obj->multicurrency_total_ttc;
						break;
					// Dyn amount
					case 'multicurrency_dynamount_payed':
						print '<td class="right nowraponall amount">'.(!empty($multicurrency_totalpay) ? price($multicurrency_totalpay, 0, $langs) : '&nbsp;').'</td>'; // TODO Use a denormalized field
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Pending amount
					case 'multicurrency_rtp':
						print '<td class="right nowraponall amount">';
						print(!empty($multicurrency_remaintopay) ? price($multicurrency_remaintopay, 0, $langs) : '&nbsp;');
						print '</td>'; // TODO Use a denormalized field ?
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Total buying or cost price
					case 'total_pa':
						print '<td class="right nowrap">'.price($marginInfo['pa_total'], 0, $langs, 1, -1, 'MT').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pos'][$totalarray['nbfield']] = 'total_pa';
						}
						if (empty($totalarray['val']['total_pa'])) {
							$totalarray['val']['total_pa'] = 0;
						}
						$totalarray['val']['total_pa'] += $marginInfo['pa_total'];
						break;
					// Total margin
					case 'total_margin':
						print '<td class="right nowrap">'.price($marginInfo['total_margin'], 0, $langs, 1, -1, 'MT').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pos'][$totalarray['nbfield']] = 'total_margin';
						}
						if (empty($totalarray['val']['total_margin'])) {
							$totalarray['val']['total_margin'] = 0;
						}
						$totalarray['val']['total_margin'] += $marginInfo['total_margin'];
						break;
					// Total margin rate
					case 'total_margin_rate':
						print '<td class="right nowrap">'.(($marginInfo['total_margin_rate'] == '') ? '' : price($marginInfo['total_margin_rate'], 0, '', 0, 0, 2).'%').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Total mark rate
					case 'total_mark_rate':
						print '<td class="right nowrap">'.(($marginInfo['total_mark_rate'] == '') ? '' : price($marginInfo['total_mark_rate'], 0, '', 0, 0, 2).'%').'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
							$totalarray['pos'][$totalarray['nbfield']] = 'total_mark_rate';
						}
						if ($i >= $imaxinloop - 1) {
							if (!empty($total_ht)) {
								$totalarray['val']['total_mark_rate'] = price2num($total_margin * 100 / $total_ht, 'MT');
							} else {
								$totalarray['val']['total_mark_rate'] = '';
							}
						}
						break;
					// Date creation
					case 'f.datec':
						print '<td class="nowraponall center celldateheight">';
						print dolPrintDates($db->jdate($obj->date_creation));
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Date modification
					case 'f.tms':
						print '<td class="nowraponall center celldateheight">';
						print dolPrintDates($db->jdate($obj->date_modification));
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Date closing
					case 'f.date_closing':
						print '<td class="nowraponall center celldateheight">';
						print dolPrintDates($db->jdate($obj->date_closing));
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Note public
					case 'f.note_public':
						print '<td class="sensiblehtmlcontent center">';
						print '<div class="small lineheightsmall twolinesmax-normallineheight">'.dolPrintHTML(dolGetFirstLineOfText($obj->note_public, 5)).'</div>';
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Note private
					case 'f.note_private':
						print '<td class="sensiblehtmlcontent center">';
						print '<div class="small lineheightsmall twolinesmax-normallineheight">'.dolPrintHTML(dolGetFirstLineOfText($obj->note_private, 5)).'</div>';
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Template Invoice
					case 'f.fk_fac_rec_source':
						print '<td class="center">';
						if (!empty($obj->fk_fac_rec_source)) {
							if (!empty($obj->facrec_id)) {
								$facrecstatic->id = $obj->facrec_id;
								$facrecstatic->ref = $obj->facrec_title;
								$facrecstatic->title = $obj->facrec_title;
								print $facrecstatic->getNomUrl();
							} else {
								print '<span class="opacitymedium">'.$langs->trans('ObjectDeleted').'</span>';
							}
						}
						print '</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Import key
					case 'f.import_key':
						print '<td class="nowrap center">'.dol_escape_htmltag($obj->import_key).'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Dispute status
					case 'f.dispute_status':
						print '<td class="nowrap center">';
						if ($facturestatic->dispute_status) {
							$liststatus = Facture::ARRAY_OF_DISPUTE_STATUS;
							print $langs->trans($liststatus[$facturestatic->dispute_status]['label']);
						}
						print "</td>";
						if (!$i) {
							$totalarray['nbfield']++;
						}
						break;
					// Status
					case 'f.fk_statut':
						print '<td class="nowrap center">';
						print $facturestatic->getLibStatut(5, $totalallpayments);
						print "</td>";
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
			// Action column (Show the massaction button only when this page is not opened from the Extended POS)

			if (!$conf->main_checkbox_left_column) {
				print '<td class="nowrap center">';
				if (($massactionbutton || $massaction) && $contextpage != 'poslist') {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
					$selected = 0;
					if (in_array($obj->id, $arrayofselected)) {
						$selected = 1;
					}
					print '<input id="cb'.$obj->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$obj->id.'"'.($selected ? ' checked="checked"' : '').'>';
				}
				if ($contextpage == 'poslist') {
					// Button to preview the full ticket detail in a colorbox without leaving the history list
					print '<a href="#" onclick="parent.$.colorbox({href: \''.DOL_URL_ROOT.'/takepos/receipt.php?facid='.$obj->id.'&token='.newToken().'\', width: \'40%\', height: \'90%\', transition: \'none\', iframe: \'true\', title: \''.dol_escape_js($langs->trans('TakeposTicketDetail')).'\'}); return false;" class="butActionSmall" title="'.dol_escape_htmltag($langs->trans('TakeposTicketDetail')).'">'
						. img_picto($langs->trans('TakeposTicketDetail'), 'search')
						. '</a>';
				}
				print '</td>';
				if (!$i) {
					$totalarray['nbfield']++;
				}
			} elseif ($contextpage == 'poslist') {
				print '<td class="nowrap center actioncolumn">';
				if ($obj->module_source == 'takepos' && in_array($obj->status, array(Facture::STATUS_VALIDATED, Facture::STATUS_CLOSED)) && $obj->type != Facture::TYPE_CREDIT_NOTE && $user->hasRight('takepos', 'run')) {
					print '<a class="valignmiddle" href="#" onclick="event.stopPropagation(); parent.CloneTicket('.((int) $obj->id).'); parent.$.colorbox.close(); return false;" title="'.dol_escape_htmltag($langs->trans('CloneTicket')).'">'.img_picto($langs->trans('CloneTicket'), 'clone').'</a>';
				}
				print '</td>';
				if (!$i) {
					$totalarray['nbfield']++;
				}
			}

			print "</tr>\n";
		}

		$i++;
	}

	// Use correct digits number for totals
	foreach (array('f.total_ht', 'f.total_tva', 'f.total_localtax1', 'f.total_localtax2', 'f.total_ttc', 'dynamount_payed', 'rtp') as $tmpkey) {
		$totalarray['val'][$tmpkey] = price2num($totalarray['val'][$tmpkey], 'MT');
	}
	$totalarray['val']['total_pa'] = (isset($totalarray['val']['total_pa']) ? price2num($totalarray['val']['total_pa'], 'MT') : null);
	$totalarray['val']['total_margin'] = (isset($totalarray['val']['total_margin']) ? price2num($totalarray['val']['total_margin'], 'MT') : null);

	// Show total line
	include DOL_DOCUMENT_ROOT.'/core/tpl/list_print_total.tpl.php';
}

// If no record found
if ($num == 0) {
	$colspan = 1;
	foreach ($arrayfields as $key => $val) {
		if (!empty($val['checked'])) {
			$colspan++;
		}
	}
	if ($contextpage == 'poslist' && $conf->main_checkbox_left_column) {
		$colspan++;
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

// Show the file area only when this page is not opened from the Extended POS
if ($contextpage != 'poslist') {
	$hidegeneratedfilelistifempty = 1;
	if ($massaction == 'builddoc' || $action == 'remove_file' || $show_files) {
		$hidegeneratedfilelistifempty = 0;
	}

	// Show list of available documents
	$urlsource = $_SERVER['PHP_SELF'].'?sortfield='.$sortfield.'&sortorder='.$sortorder;
	$urlsource .= str_replace('&amp;', '&', $param);

	$filedir = $diroutputmassaction;
	$genallowed = $user->hasRight("facture", "lire");
	$delallowed = $user->hasRight("facture", "creer");
	$title = '';

	print $formfile->showdocuments('massfilesarea_invoices', '', $filedir, $urlsource, 0, $delallowed, '', 1, 1, 0, 48, 1, $param, $title, '', '', '', null, $hidegeneratedfilelistifempty);
}

// End of page
llxFooter();
$db->close();
