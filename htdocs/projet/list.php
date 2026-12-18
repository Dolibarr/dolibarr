<?php
/* Copyright (C) 2001-2005 Rodolphe Quiedeville <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2019 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2005      Marc Bariley / Ocebo <marc@ocebo.com>
 * Copyright (C) 2005-2010 Regis Houssin        <regis.houssin@inodbox.com>
 * Copyright (C) 2013      Cédric Salvador      <csalvador@gpcsolutions.fr>
 * Copyright (C) 2015 	   Claudio Aschieri     <c.aschieri@19.coop>
 * Copyright (C) 2018 	   Ferran Marcet	    <fmarcet@2byte.es>
 * Copyright (C) 2019 	   Juanjo Menent	    <jmenent@2byte.es>
 * Copyright (C) 2020	   Tobias Sean			<tobias.sekan@startmail.com>
 * Copyright (C) 2024-2026	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France             <frederic.france@free.fr>
 * Copyright (C) 2024		Benjamin Falière	<benjamin.faliere@altairis.fr>
 * Copyright (C) 2024		William Mead		<william.mead@manchenumerique.fr>
 * Copyright (C) 2025		Jon Bendtsen            <jon.bendtsen.github@jonb.dk>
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
 *	\file       htdocs/projet/list.php
 *	\ingroup    project
 *	\brief      Page to list projects
 */

// Load Dolibarr environment
require '../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcategory.class.php';
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
}

// Load translation files required by the page
$langs->loadLangs(array('projects', 'companies', 'commercial'));
if (isModEnabled('eventorganization') && $conf->eventorganization->enabled) {
	$langs->loadLangs(array('eventorganization'));
}

$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$show_files = GETPOSTINT('show_files');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$optioncss = GETPOST('optioncss', 'alpha');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'projectlist';
$mode = GETPOST('mode', 'alpha');
$groupby = GETPOST('groupby', 'aZ09');	// Example: $groupby = 'p.fk_opp_status' or $groupby = 'p.fk_statut'. Must be a field into $object->fields

$title = $langs->trans("Projects");


$diroutputmassaction = $conf->project->dir_output.'/temp/massgeneration/'.$user->id;

$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT("page");
if (empty($page) || $page < 0 || GETPOST('button_search', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	// If $page is not defined, or '' or -1 or if we click on clear filters
	$page = 0;
}
if (!$sortfield) {
	$sortfield = "p.ref";
}
if (!$sortorder) {
	$sortorder = "ASC";
}
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

$search_all = GETPOST('search_all', 'alphanohtml');
$search_entity = GETPOSTINT('search_entity');
$search_id = GETPOST("search_id", 'alpha');
$search_ref = GETPOST("search_ref", 'alpha');
$search_label = GETPOST("search_label", 'alpha');
$search_note_public = GETPOST('search_note_public', 'alphanohtml');
$search_note_private = GETPOST('search_note_private', 'alphanohtml');
$search_societe = GETPOST("search_societe", 'alpha');
$search_societe_alias = GETPOST("search_societe_alias", 'alpha');
$search_societe_country = GETPOST("search_societe_country", 'alpha');
$search_societe_ref_customer = GETPOST("search_societe_ref_customer", 'alpha');
$search_societe_ref_supplier = GETPOST("search_societe_ref_supplier", 'alpha');
$search_opp_status = GETPOST("search_opp_status", 'alpha');
$search_opp_percent = GETPOST("search_opp_percent", 'alpha');
$search_opp_amount = GETPOST("search_opp_amount", 'alpha');
$search_budget_amount = GETPOST("search_budget_amount", 'alpha');
$search_parent_ref = GETPOST('search_parent_ref', 'alpha');
$search_parent_label = GETPOST('search_parent_label', 'alpha');
$search_public = GETPOST("search_public", 'intcomma');
$search_project_user = GETPOSTINT('search_project_user');
$search_project_contact = GETPOSTINT('search_project_contact');
$search_sale = GETPOSTINT('search_sale');
$search_usage_opportunity = GETPOST('search_usage_opportunity', 'intcomma');
$search_usage_task = GETPOST('search_usage_task', 'intcomma');
$search_usage_bill_time = GETPOST('search_usage_bill_time', 'intcomma');
$search_usage_event_organization = GETPOST('search_usage_event_organization', 'intcomma');
$search_accept_conference_suggestions = GETPOST('search_accept_conference_suggestions', 'intcomma');
$search_accept_booth_suggestions = GETPOST('search_accept_booth_suggestions', 'intcomma');
$search_price_registration = GETPOST("search_price_registration", 'alpha');
$search_price_booth = GETPOST("search_price_booth", 'alpha');
$search_login = GETPOST('search_login', 'alpha');
$search_import_key = GETPOST('search_import_key', 'alpha');

$searchCategoryUserOperator = 0;
if (GETPOSTISSET('formfilteraction')) {
	$searchCategoryUserOperator = GETPOSTINT('search_category_user_operator');
} elseif (getDolGlobalString('MAIN_SEARCH_CAT_USER_OR_BY_DEFAULT')) {
	$searchCategoryUserOperator = getDolGlobalString('MAIN_SEARCH_CAT_USER_OR_BY_DEFAULT');
}

$searchCategoryProjectOperator = 0;
if (GETPOSTISSET('formfilteraction')) {
	$searchCategoryProjectOperator = GETPOSTINT('search_category_project_operator');
} elseif (getDolGlobalString('MAIN_SEARCH_CAT_PROJECT_OR_BY_DEFAULT')) {
	$searchCategoryProjectOperator = getDolGlobalString('MAIN_SEARCH_CAT_PROJECT_OR_BY_DEFAULT');
}

// Filter on tags of customers is available only with option MAIN_SEARCH_CATEGORY_CUSTOMER_ON_PROJECT_LIST (to avoid confusion with tags of projects)
$searchCategoryCustomerOperator = 0;
$searchCategoryCustomerList = array();
if (getDolGlobalString('MAIN_SEARCH_CATEGORY_CUSTOMER_ON_PROJECT_LIST') && isModEnabled('category')) {
	if (GETPOSTISSET('formfilteraction')) {
		$searchCategoryCustomerOperator = GETPOSTINT('search_category_customer_operator');
	} elseif (getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT')) {
		$searchCategoryCustomerOperator = getDolGlobalString('MAIN_SEARCH_CAT_OR_BY_DEFAULT');
	}
	$searchCategoryCustomerList = GETPOST('search_category_customer_list', 'array:int');
}

$search_omitChildren = 0;
if (getDolGlobalInt('PROJECT_ENABLE_SUB_PROJECT')) {
	$search_omitChildren = GETPOST('search_omitChildren', 'alpha') == 'on' ? 1 : 0;
}

// Default to no permissions
$permissiontoread = 0;
$permissiontoadd = 0;


$mine = ((GETPOST('mode') == 'mine') ? 1 : 0);
if ($mine) {
	$search_project_user = $user->id;
	$mine = 0;
}

$search_sday	= GETPOSTINT('search_sday');
$search_smonth	= GETPOSTINT('search_smonth');
$search_syear	= GETPOSTINT('search_syear');
$search_eday	= GETPOSTINT('search_eday');
$search_emonth	= GETPOSTINT('search_emonth');
$search_eyear	= GETPOSTINT('search_eyear');

$search_date_start_startmonth = GETPOSTINT('search_date_start_startmonth');
$search_date_start_startyear = GETPOSTINT('search_date_start_startyear');
$search_date_start_startday = GETPOSTINT('search_date_start_startday');
$search_date_start_start = GETPOSTDATE('search_date_start_start');	// Use tzserver
$search_date_start_endmonth = GETPOSTINT('search_date_start_endmonth');
$search_date_start_endyear = GETPOSTINT('search_date_start_endyear');
$search_date_start_endday = GETPOSTINT('search_date_start_endday');
$search_date_start_end = GETPOSTDATE('search_date_start_end', 'end');	// Use tzserver

$search_date_end_startmonth = GETPOSTINT('search_date_end_startmonth');
$search_date_end_startyear = GETPOSTINT('search_date_end_startyear');
$search_date_end_startday = GETPOSTINT('search_date_end_startday');
$search_date_end_start = GETPOSTDATE('search_date_end_start');	// Use tzserver
$search_date_end_endmonth = GETPOSTINT('search_date_end_endmonth');
$search_date_end_endyear = GETPOSTINT('search_date_end_endyear');
$search_date_end_endday = GETPOSTINT('search_date_end_endday');
$search_date_end_end = GETPOSTDATE('search_date_end_end', 'end');
;	// Use tzserver

$search_date_creation_startmonth = GETPOSTINT('search_date_creation_startmonth');
$search_date_creation_startyear = GETPOSTINT('search_date_creation_startyear');
$search_date_creation_startday = GETPOSTINT('search_date_creation_startday');
$search_date_creation_start = GETPOSTDATE('search_date_creation_start');	// Use tzserver
$search_date_creation_endmonth = GETPOSTINT('search_date_creation_endmonth');
$search_date_creation_endyear = GETPOSTINT('search_date_creation_endyear');
$search_date_creation_endday = GETPOSTINT('search_date_creation_endday');
$search_date_creation_end = GETPOSTDATE('search_date_creation_end', 'end');	// Use tzserver

$search_date_modif_startmonth = GETPOSTINT('search_date_modif_startmonth');
$search_date_modif_startyear = GETPOSTINT('search_date_modif_startyear');
$search_date_modif_startday = GETPOSTINT('search_date_modif_startday');
$search_date_modif_start = GETPOSTDATE('search_date_modif_start');	// Use tzserver
$search_date_modif_endmonth = GETPOSTINT('search_date_modif_endmonth');
$search_date_modif_endyear = GETPOSTINT('search_date_modif_endyear');
$search_date_modif_endday = GETPOSTINT('search_date_modif_endday');
$search_date_modif_end = GETPOSTDATE('search_date_modif_end', 'end');	// Use tzserver

$search_category_array = array();
$search_category_user_array = array();

if (isModEnabled('category')) {
	$search_category_array = GETPOST("search_category_".Categorie::TYPE_PROJECT."_list", "array");
	$search_category_user_array = GETPOST("search_category_".Categorie::TYPE_USER."_list", "array");
}

if (GETPOSTISARRAY('search_status') || GETPOST('search_status_multiselect')) {
	$search_status = implode(',', GETPOST('search_status', 'array:intcomma'));
} else {
	$search_status = (GETPOST('search_status', 'intcomma') != '' ? GETPOST('search_status', 'intcomma') : (GETPOSTISSET('search_all') ? '' : '0,1'));
}

$search_option = GETPOST('search_option', 'alpha');
if ($search_option == 'late') {
	$search_status = '1';
}
// Initialize technical objects
$object = new Project($db);
$hookmanager->initHooks(array('projectlist'));
$extrafields = new ExtraFields($db);

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

$fieldstosearchall = array();
// List of fields to search into when doing a "search in all"
foreach ($object->fields as $key => $val) {
	if (empty($val['searchall'])) {
		continue;
	}

	// Don't allow search in private notes for external users when doing "search in all"
	if (!empty($user->socid) && $key == "note_private") {
		continue;
	}

	$fieldstosearchall['p.'.$key] = $val['label'];
}

// Add name object fields to "search in all"
$fieldstosearchall['s.nom'] = "ThirdPartyName";
$fieldstosearchall['s.name_alias'] = "AliasNameShort";
$fieldstosearchall['s.code_client'] = "CustomerCode";

// Definition of array of fields for columns
$tableprefix = 'p';
$arrayfields = array();
foreach ($object->fields as $key => $val) {
	// If $val['visible']==0, then we never show the field
	if (!empty($val['visible'])) {
		$visible = (int) dol_eval((string) $val['visible'], 1);
		$arrayfields[$tableprefix.'.'.$key] = array(
			'label' => $val['label'],
			'checked' => (($visible < 0) ? '0' : '1'),
			'enabled' => (string) (int) (abs($visible) != 3 && (bool) dol_eval((string) $val['enabled'], 1)),
			'position' => $val['position'],
			'help' => isset($val['help']) ? $val['help'] : ''
		);
	}
}
// Extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_array_fields.tpl.php';

// Add non object fields to fields for list
if (!isset($arrayfields[$tableprefix.'.rowid'])) {	// Technical ID is hidden by the object when MAIN_SHOW_TECHNICAL_ID is off, but must remain selectable
	$arrayfields[$tableprefix.'.rowid'] = array('label' => "TechnicalID", 'checked' => '-1', 'enabled' => '1', 'position' => 10);
}
$arrayfields['s.nom'] = array('label' => "ThirdParty", 'checked' => '1', 'position' => 21, 'enabled' => (!isModEnabled('societe') ? '0' : '1'));
$arrayfields['s.name_alias'] = array('label' => "AliasNameShort", 'checked' => '0', 'position' => 22);
$arrayfields['s.code_client'] = array('label' => "RefCustomer", 'checked' => '0', 'position' => 23);
$arrayfields['s.code_fournisseur'] = array('label' => "RefSupplier", 'checked' => '0', 'position' => 24);
$arrayfields['co.country_code'] = array('label' => "Country", 'checked' => '-1', 'position' => 25);
$arrayfields['commercial'] = array('label' => "SaleRepresentativesOfThirdParty", 'checked' => '0', 'position' => 26);
$arrayfields['c.assigned'] = array('label' => "AssignedTo", 'checked' => '1', 'position' => 120);
$arrayfields['opp_weighted_amount'] = array('label' => 'OpportunityWeightedAmountShort', 'checked' => '0', 'enabled' => (!getDolGlobalString('PROJECT_USE_OPPORTUNITIES') ? '0' : '1'), 'position' => 106);
$arrayfields['u.login'] = array('label' => "Author", 'checked' => '-1', 'position' => 165);
$arrayfields['p.note_public'] = array('label' => 'NotePublic', 'checked' => '0', 'position' => 170, 'enabled' => (string) (int) (!getDolGlobalString('MAIN_LIST_HIDE_PUBLIC_NOTES')));
$arrayfields['p.note_private'] = array('label' => 'NotePrivate', 'checked' => '0', 'position' => 171, 'enabled' => (string) (int) (!getDolGlobalString('MAIN_LIST_HIDE_PRIVATE_NOTES')));
// Force some fields according to search_usage filter...
//if (GETPOST('search_usage_opportunity')) {
//$arrayfields['p.usage_opportunity']['visible'] = 1;	// Not required, filter on search_opp_status is enough
//$arrayfields['p.usage_opportunity']['checked'] = 1;	// Not required, filter on search_opp_status is enough
//}
if (GETPOST('search_usage_event_organization')) {
	if (array_key_exists('p.fk_opp_status', $arrayfields)) {
		$arrayfields['p.fk_opp_status']['enabled'] = '0';
	}
	if (array_key_exists('p.fk_opp_amount', $arrayfields)) {
		$arrayfields['p.opp_amount']['enabled'] = '0';
	}
	if (array_key_exists('p.fk_opp_percent', $arrayfields)) {
		$arrayfields['p.opp_percent']['enabled'] = '0';
	}
	$arrayfields['opp_weighted_amount']['enabled'] = '0';
	if (array_key_exists('p.usage_organize_event', $arrayfields)) {
		$arrayfields['p.usage_organize_event']['visible'] = '1';
		$arrayfields['p.usage_organize_event']['checked'] = '1';
	}
}

// Force this field to be visible
if ($contextpage == 'lead') {
	if (array_key_exists('p.fk_opp_status', $arrayfields)) {
		$arrayfields['p.fk_opp_status']['enabled'] = '1';
		$arrayfields['p.fk_opp_status']['visible'] = '1';
	}
	// Budget is a project concept, irrelevant for opportunities
	if (array_key_exists('p.budget_amount', $arrayfields)) {
		$arrayfields['p.budget_amount']['enabled'] = '0';
	}
}
// On the project view, opportunity columns are not relevant
if ($contextpage == 'project') {
	foreach (array('p.fk_opp_status', 'p.opp_amount', 'p.opp_percent', 'opp_weighted_amount') as $oppfield) {
		if (array_key_exists($oppfield, $arrayfields)) {
			$arrayfields[$oppfield]['enabled'] = '0';
		}
	}
}

// Add hook to complete $arrayfields
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('completeArrayFields', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

// Change position of fields in arrayfield and object
include DOL_DOCUMENT_ROOT.'/core/tpl/arrayfield_object_position_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields = dol_sort_array($arrayfields, 'position');

// Set $groupbyvalues with array of all possible dictionary values (even if no data for this value exists).
// TODO Move this into a inc file
$groupbyvalues = array();
$groupofcollpasedvalues = array();
$groupbyold = null;
if ($mode == 'kanbangroupby' && $groupby) {
	$groupbyfield = preg_replace('/[a-z]+\./', '', $groupby);
	if (!empty($object->fields[$groupbyfield]['alias'])) {
		$groupbyfield = $object->fields[$groupbyfield]['alias'];
	}
	if (!in_array(preg_replace('/[a-z]+\./', '', $groupby), array_keys($object->fields))) {
		$groupby = '';
	} else {
		if (!empty($object->fields[$groupby]['arrayofkeyval'])) {
			$groupbyvalues = $object->fields[$groupby]['arrayofkeyval'];
		} elseif (!empty($object->fields[preg_replace('/[a-z]\./', '', $groupby)]['arrayofkeyval'])) {
			$groupbyvalues = $object->fields[preg_replace('/[a-z]\./', '', $groupby)]['arrayofkeyval'];
		} else {
			// var_dump($object->fields[$groupby]['type']);
			// If type is 'integer:Object:classpath', for example "integer:CLeadStatus:core/class/cleadstatus.class.php"
			// TODO
			// $groupbyvalues = ...

			$sql = "SELECT cls.rowid, cls.code, cls.percent, cls.label, cls.position";
			$sql .= " FROM ".MAIN_DB_PREFIX."c_lead_status as cls";
			$sql .= " WHERE active = 1";
			//$sql .= " AND cls.code <> 'LOST'";
			//$sql .= " AND cls.code <> 'WON'";
			$sql .= $db->order('cls.position,cls.rowid', 'ASC');	// Must use the same order key than the key in $groupby
			$resql = $db->query($sql);
			if ($resql) {
				$num = $db->num_rows($resql);

				$i = 1;
				while ($i < ($num + 1)) {	// $num + 1 because we added the undefined entry so we start with $i=1;
					$objp = $db->fetch_object($resql);
					// Same label as in the lead status selector: translation of OppStatus<code>, else label of dictionary
					$labeloppstatus = ($langs->transnoentitiesnoconv("OppStatus".$objp->code) != "OppStatus".$objp->code ? $langs->transnoentitiesnoconv("OppStatus".$objp->code) : $objp->label);
					$groupbyvalues[$i] = array('id' => (string) $objp->rowid, 'label' => $labeloppstatus);
					// If this is a group code that need to be collapsed
					if ($objp->code == 'WON') {
						$groupofcollpasedvalues[$i] = array('id' => (string) $objp->rowid, 'label' => $labeloppstatus);
					} elseif ($objp->code == 'LOST') {
						$groupofcollpasedvalues[$i] = array('id' => (string) $objp->rowid, 'label' => $labeloppstatus);
					}

					$i++;
				}
			}
		}
		/*var_dump($groupbyvalues);
		var_dump($groupofcollpasedvalues);
		*/
	}

	// Add a filter on the group by if not yet included first
	$groupbystringforsql = $groupby;
	// Special case
	if ($groupby == 'p.fk_opp_status') {
		$groupbystringforsql = 'cls.position,p.fk_opp_status';
	}

	if ($groupbystringforsql && !preg_match('/^'.preg_quote($db->sanitize($groupbystringforsql), '/').'/', $sortfield)) {
		$sortfield = $db->sanitize($groupbystringforsql).($sortfield ? ",".$sortfield : "");
		$sortorder = "ASC".($sortfield ? ",".$sortorder : "");
	}
}

// Security check
$socid = GETPOSTINT('socid');
//if ($user->socid > 0) $socid = $user->socid;    // For external user, no check is done on company because readability is managed by public status of project and assignment.
if ($socid > 0) {
	$soc = new Societe($db);
	$soc->fetch($socid);
	$title .= ' (<a href="list.php">'.$soc->name.'</a>)';
}

if (!$user->hasRight('project', 'read')) {
	accessforbidden();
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

$parameters = array('socid' => $socid, 'arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	// Selection of new fields
	include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

	// Purge search criteria
	if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) { // All tests are required to be compatible with all browsers
		$search_all = '';
		$search_id = "";
		$search_ref = "";
		$search_label = "";
		$search_note_public = '';
		$search_note_private = '';
		$search_societe = "";
		$search_societe_ref_customer = "";
		$search_societe_ref_supplier = "";
		$search_societe_alias = '';
		$search_societe_country = '';
		$search_status = -1;
		$search_option = '';
		$search_opp_status = -1;
		$search_opp_amount = '';
		$search_opp_percent = '';
		$search_budget_amount = '';
		$search_parent_ref = '';
		$search_parent_label = '';
		$search_public = "";
		$search_sale = "";
		$search_project_user = '';
		$search_project_contact = '';
		$search_sday = "";
		$search_smonth = "";
		$search_syear = "";
		$search_eday = "";
		$search_emonth = "";
		$search_eyear = "";
		$search_date_start_startmonth = "";
		$search_date_start_startyear = "";
		$search_date_start_startday = "";
		$search_date_start_start = "";
		$search_date_start_endmonth = "";
		$search_date_start_endyear = "";
		$search_date_start_endday = "";
		$search_date_start_end = "";
		$search_date_end_startmonth = "";
		$search_date_end_startyear = "";
		$search_date_end_startday = "";
		$search_date_end_start = "";
		$search_date_end_endmonth = "";
		$search_date_end_endyear = "";
		$search_date_end_endday = "";
		$search_date_end_end = "";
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
		$search_usage_opportunity = '';
		$search_usage_task = '';
		$search_usage_bill_time = '';
		$search_usage_event_organization = '';
		$search_accept_conference_suggestions = '';
		$search_accept_booth_suggestions = '';
		$search_price_registration = '';
		$search_price_booth = '';
		$search_login = '';
		$search_import_key = '';
		$search_entity = '';
		$toselect = array();
		$search_array_options = array();
		$search_category_array = array();
		$search_category_user_array = array();
		$searchCategoryCustomerList = array();
	}


	// Mass actions
	$objectclass = 'Project';
	$objectlabel = 'Project';
	$permissiontoread = $user->hasRight('projet', 'lire');
	$permissiontodelete = $user->hasRight('projet', 'supprimer');
	$permissiontoadd = $user->hasRight('projet', 'creer');
	$uploaddir = $conf->project->dir_output;

	global $error;
	include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';

	// Close records
	if (!$error && $massaction == 'close' && $user->hasRight('projet', 'creer')) {
		$db->begin();

		$objecttmp = new $objectclass($db);
		$nbok = 0;
		foreach ($toselect as $toselectid) {
			$result = $objecttmp->fetch($toselectid);
			if ($result > 0) {
				$userWrite = $object->restrictedProjectArea($user, 'write');
				if ($userWrite > 0 && $objecttmp->statut == 1) {
					$result = $objecttmp->setClose($user);
					if ($result <= 0) {
						setEventMessages($objecttmp->error, $objecttmp->errors, 'errors');
						$error++;
						break;
					} else {
						$nbok++;
					}
				} elseif ($userWrite <= 0) {
					setEventMessages($langs->trans("DontHavePermissionForCloseProject", $objecttmp->ref), null, 'warnings');
				} else {
					setEventMessages($langs->trans("DontHaveTheValidateStatus", $objecttmp->ref), null, 'warnings');
				}
			} else {
				setEventMessages($objecttmp->error, $objecttmp->errors, 'errors');
				$error++;
				break;
			}
		}

		if (!$error) {
			setEventMessages($langs->trans("RecordsClosed", $nbok), null, 'mesgs');
			$db->commit();
		} else {
			$db->rollback();
		}
	}
}


/*
 * View
 */

unset($_SESSION['pageforbacktolist']['project']);

$form = new Form($db);
$formcompany = new FormCompany($db);
$companystatic = new Societe($db);
$taskstatic = new Task($db);
$formother = new FormOther($db);
$formproject = new FormProjets($db);
$userstatic = new User($db);

$now = dol_now();

$help_url = "EN:Module_Projects|FR:Module_Projets|ES:M&oacute;dulo_Proyectos";
$title = $langs->trans("LeadsOrProjects");
if (!getDolGlobalString('PROJECT_USE_OPPORTUNITIES')) {
	$title = $langs->trans("Projects");
}
if (getDolGlobalInt('PROJECT_USE_OPPORTUNITIES') == 2) {	// 2 = leads only
	$title = $langs->trans("Leads");
}
$morejs = array();
$morecss = array();


// Get list of project id allowed to user (in a string list separated by comma)
$projectsListId = '';
if (!$user->hasRight('projet', 'all', 'lire')) {
	$projectsListId = $object->getProjectsAuthorizedForUser($user, 0, 1, $socid);
}

// Get id of types of contacts for projects (This list never contains a lot of elements)
$listofprojectcontacttype = array();
$listofprojectcontacttypeexternal = array();
if ($search_project_user > 0 || $search_project_contact > 0) {	// Only the filters on user or contact of project need them
	$sql = "SELECT ctc.rowid, ctc.code, ctc.source FROM ".MAIN_DB_PREFIX."c_type_contact as ctc";
	$sql .= " WHERE ctc.element = '".$db->escape($object->element)."'";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			if ($obj->source == 'internal') {
				$listofprojectcontacttype[$obj->rowid] = $obj->code;
			} else {
				$listofprojectcontacttypeexternal[$obj->rowid] = $obj->code;
			}
		}
	} else {
		dol_print_error($db);
	}
}
if (count($listofprojectcontacttype) == 0) {
	$listofprojectcontacttype[0] = '0'; // To avoid sql syntax error if not found
}
if (count($listofprojectcontacttypeexternal) == 0) {
	$listofprojectcontacttypeexternal[0] = '0'; // To avoid sql syntax error if not found
}

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$htmlofselectarray = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, $conf->main_checkbox_left_column, 1); // This also change content of $arrayfields

// Build and execute select
// --------------------------------------------------------------------
$sql = "SELECT";
$sql .= " p.rowid as id, p.ref, p.title, p.fk_statut as status, cls.position, p.fk_project, ";
$sql .= $db->ifsql("p.fk_opp_status IS NULL", "0", "p.fk_opp_status")." as fk_opp_status, p.public, p.fk_user_creat,";
$sql .= " p.datec as date_creation, p.dateo as date_start, p.datee as date_end, p.opp_amount, p.opp_percent, (p.opp_amount * p.opp_percent / 100) as opp_weighted_amount, p.tms as date_modification, p.budget_amount,";
$sql .= " p.usage_opportunity, p.usage_task, p.usage_bill_time, p.usage_organize_event,";
$sql .= " p.email_msgid, p.import_key,";
$sql .= " p.accept_conference_suggestions, p.accept_booth_suggestions, p.price_registration, p.price_booth,";
// Notes are TEXT fields, loaded only if shown: into their column or into the tooltip of the note picto of the ref (see Project::getNomUrl())
if (!empty($arrayfields['p.note_public']['checked']) || ($user->socid > 0 && !empty($arrayfields['p.ref']['checked']))) {
	$sql .= " p.note_public,";
}
if (!empty($arrayfields['p.note_private']['checked']) || ($user->socid <= 0 && !empty($arrayfields['p.ref']['checked']))) {
	$sql .= " p.note_private,";
}
$sql .= " s.rowid as socid, s.nom as name, s.name_alias as alias, s.email, s.phone, s.fax, s.address, s.town, s.zip, s.fk_pays, s.client, s.code_client, s.code_fournisseur,";
$sql .= " country.code as country_code,";
$sql .= " cls.code as opp_status_code,";
$sql .= ' u.login, u.lastname, u.firstname, u.email as user_email, u.statut as user_statut, u.entity, u.photo, u.office_phone, u.office_fax, u.user_mobile, u.job, u.gender,';
$sql .= ' pa.ref as parent_ref, pa.title as parent_title, pa.entity as parent_entity, pa.public as parent_public, pa.fk_statut as parent_status, pa.dateo as parent_date_start, pa.datee as parent_date_end';
// Add fields from extrafields
if (!empty($extrafields->attributes[$object->table_element]['label'])) {
	foreach ($extrafields->attributes[$object->table_element]['label'] as $key => $val) {
		$sql .= ($extrafields->attributes[$object->table_element]['type'][$key] != 'separate' ? ", ef.".$key." as options_".$key : "");
	}
}
// Add fields from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSelect', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
$sql = preg_replace('/,\s*$/', '', $sql);

$sqlfields = $sql; // $sql fields to remove for count total

$sql .= " FROM ".$db->prefix().$object->table_element." as p";
// Joins on a unique key (alias => join): they do not change the number of records, so the count can skip the ones not used by filters
$sqljoinsonuniquekey = array();
if (!empty($extrafields->attributes[$object->table_element]['label']) && is_array($extrafields->attributes[$object->table_element]['label']) && count($extrafields->attributes[$object->table_element]['label'])) {
	$sqljoinsonuniquekey['ef'] = " LEFT JOIN ".$db->prefix().$object->table_element."_extrafields as ef on (p.rowid = ef.fk_object)";
}
$sqljoinsonuniquekey['s'] = " LEFT JOIN ".MAIN_DB_PREFIX."societe as s on p.fk_soc = s.rowid";
$sqljoinsonuniquekey['country'] = " LEFT JOIN ".MAIN_DB_PREFIX."c_country as country on country.rowid = s.fk_pays";
$sqljoinsonuniquekey['cls'] = " LEFT JOIN ".MAIN_DB_PREFIX."c_lead_status as cls on p.fk_opp_status = cls.rowid";
$sqljoinsonuniquekey['u'] = ' LEFT JOIN '.MAIN_DB_PREFIX.'user AS u ON p.fk_user_creat = u.rowid';
$sqljoinsonuniquekey['pa'] = ' LEFT JOIN '.MAIN_DB_PREFIX.$object->table_element.' AS pa ON p.fk_project = pa.rowid';
$sql .= implode('', $sqljoinsonuniquekey);
// We'll need this table joined to the select in order to filter by sale
// No check is done on company permission because readability is managed by public status of project and assignment.
//if ($search_sale > 0 || (! $user->rights->societe->client->voir && ! $socid)) $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe_commerciaux as sc ON sc.fk_soc = s.rowid";
// Add table from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
if ($search_entity > 0) {
	$sql .= " WHERE p.entity = ".((int) $search_entity);
} else {
	$sql .= " WHERE p.entity IN (".getEntity('project').')';
}
if (!$user->hasRight('projet', 'all', 'lire')) {
	$sql .= " AND p.rowid IN (".$db->sanitize($projectsListId).")"; // public and assigned to, or restricted to company for external users
}
// No need to check if company is external user, as filtering of projects must be done by getProjectsAuthorizedForUser
if ($socid > 0) {
	$sql .= " AND (p.fk_soc = ".((int) $socid).")"; // This filter if when we use a hard coded filter on company on url (not related to filter for external users)
}
if ($search_id != '') {
	$sql .= natural_search('p.rowid', $search_id, 1);
}
if ($search_ref) {
	// When the label column is not displayed, the label is shown under the ref, so we search into both
	if (empty($arrayfields['p.title']['checked'])) {
		$sql .= natural_search(array('p.ref', 'p.title'), $search_ref);
	} else {
		$sql .= natural_search('p.ref', $search_ref);
	}
}
if ($search_label) {
	$sql .= natural_search('p.title', $search_label);
}
if ($search_note_public != '') {
	$sql .= natural_search('p.note_public', $search_note_public);
}
if ($search_note_private != '') {
	$sql .= natural_search('p.note_private', $search_note_private);
}
if ($search_parent_ref) {
	$sql .= natural_search('pa.ref', $search_parent_ref);
}
if ($search_parent_label) {
	$sql .= natural_search('pa.title', $search_parent_label);
}
if (empty($arrayfields['s.name_alias']['checked']) && $search_societe) {
	$sql .= natural_search(array("s.nom", "s.name_alias"), $search_societe);
} else {
	if ($search_societe) {
		$sql .= natural_search('s.nom', $search_societe);
	}
	if ($search_societe_alias) {
		$sql .= natural_search('s.name_alias', $search_societe_alias);
	}
}
if ($search_societe_ref_customer) {
	$sql .= natural_search('s.code_client', $search_societe_ref_customer);
}
if ($search_societe_ref_supplier) {
	$sql .= natural_search('s.code_fournisseur', $search_societe_ref_supplier);
}
if ($search_societe_country) {
	$sql .= natural_search('country.code', $search_societe_country);
}
if ($search_opp_amount) {
	$sql .= natural_search('p.opp_amount', $search_opp_amount, 1);
}
if ($search_opp_percent) {
	$sql .= natural_search('p.opp_percent', $search_opp_percent, 1);
}
$sql .= dolSqlDateFilter('p.dateo', $search_sday, $search_smonth, $search_syear);
$sql .= dolSqlDateFilter('p.datee', $search_eday, $search_emonth, $search_eyear);

if ($search_date_start_start) {
	$sql .= " AND p.dateo >= '".$db->idate($search_date_start_start)."'";
}
if ($search_date_start_end) {
	$sql .= " AND p.dateo <= '".$db->idate($search_date_start_end)."'";
}

if ($search_date_end_start) {
	$sql .= " AND p.datee >= '".$db->idate($search_date_end_start)."'";
}
if ($search_date_end_end) {
	$sql .= " AND p.datee <= '".$db->idate($search_date_end_end)."'";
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

if ($search_all) {
	$sql .= natural_search(array_keys($fieldstosearchall), $search_all);
}
if ($search_status != '' && $search_status != '-1') {
	if ($search_status == 99) {
		$sql .= " AND p.fk_statut IN (0,1)";
	} else {
		$sql .= " AND p.fk_statut IN (".$db->sanitize($db->escape($search_status)).")";
	}
}
if ($search_option == 'late') {
	$sql .= " AND p.datee < '".$db->idate(dol_now() - $conf->project->warning_delay)."'";
}
if ($search_opp_status) {
	if (is_numeric($search_opp_status) && $search_opp_status > 0) {
		$sql .= " AND p.fk_opp_status = ".((int) $search_opp_status);
	}
	if ($search_opp_status == 'all') {
		$sql .= " AND (p.fk_opp_status IS NOT NULL AND p.fk_opp_status <> -1)";
	}
	if ($search_opp_status == 'openedopp') {
		$sql .= " AND p.fk_opp_status IS NOT NULL AND p.fk_opp_status <> -1 AND p.fk_opp_status NOT IN (SELECT rowid FROM ".MAIN_DB_PREFIX."c_lead_status WHERE code IN ('WON','LOST'))";
	}
	if ($search_opp_status == 'notopenedopp') {
		$sql .= " AND (p.fk_opp_status IS NULL OR p.fk_opp_status = -1 OR p.fk_opp_status IN (SELECT rowid FROM ".MAIN_DB_PREFIX."c_lead_status WHERE code = 'WON'))";
	}
	if ($search_opp_status == 'none') {
		$sql .= " AND (p.fk_opp_status IS NULL OR p.fk_opp_status = -1)";
	}
}
if ($search_public != '') {
	$sql .= " AND p.public = ".((int) $search_public);
}
// No check is done on company permission because readability is managed by public status of project and assignment.
//if (! $user->rights->societe->client->voir && ! $socid) $sql.= " AND ((s.rowid = sc.fk_soc AND sc.fk_user = ".((int) $user->id).") OR (s.rowid IS NULL))";
// Search on sale representative
if ($search_sale && $search_sale != '-1') {
	if ($search_sale == -2) {
		$sql .= " AND NOT EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc)";
	} elseif ($search_sale > 0) {
		$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ".((int) $search_sale).")";
	}
}
if ($search_project_user > 0) {
	$sql .= " AND EXISTS (SELECT ecp.rowid FROM ".MAIN_DB_PREFIX."element_contact as ecp WHERE ecp.fk_c_type_contact IN (".$db->sanitize(implode(',', array_keys($listofprojectcontacttype))).") AND ecp.element_id = p.rowid AND ecp.fk_socpeople = ".((int) $search_project_user).")";
}
if ($search_project_contact > 0) {
	$sql .= " AND EXISTS (SELECT ecp_contact.rowid FROM ".MAIN_DB_PREFIX."element_contact as ecp_contact WHERE ecp_contact.fk_c_type_contact IN (".$db->sanitize(implode(',', array_keys($listofprojectcontacttypeexternal))).") AND ecp_contact.element_id = p.rowid AND ecp_contact.fk_socpeople = ".((int) $search_project_contact).")";
}
if ($search_opp_amount != '') {
	$sql .= natural_search('p.opp_amount', $search_opp_amount, 1);
}
if ($search_budget_amount != '') {
	$sql .= natural_search('p.budget_amount', $search_budget_amount, 1);
}
if ($search_usage_opportunity != '' && $search_usage_opportunity >= 0) {
	$sql .= natural_search('p.usage_opportunity', $search_usage_opportunity, 2);
}
// Opportunity (lead) vs project view partition (issue #23821)
if ($contextpage == 'lead') {
	$sql .= " AND ";
	$sql .= $object->getViewFilterSQL('openedopp', 'p');
} elseif ($contextpage == 'project') {
	$sql .= " AND ";
	$sql .= $object->getViewFilterSQL('notopenedopp', 'p');
}
if ($search_usage_task != '' && $search_usage_task >= 0) {
	$sql .= natural_search('p.usage_task', $search_usage_task, 2);
}
if ($search_usage_bill_time != '' && $search_usage_bill_time >= 0) {
	$sql .= natural_search('p.usage_bill_time', $search_usage_bill_time, 2);
}
if ($search_usage_event_organization != '' && $search_usage_event_organization >= 0) {
	$sql .= natural_search('p.usage_organize_event', $search_usage_event_organization, 2);
}
if ($search_accept_conference_suggestions != '' && $search_accept_conference_suggestions >= 0) {
	$sql .= natural_search('p.accept_conference_suggestions', $search_accept_conference_suggestions, 2);
}
if ($search_accept_booth_suggestions != '' && $search_accept_booth_suggestions >= 0) {
	$sql .= natural_search('p.accept_booth_suggestions', $search_accept_booth_suggestions, 2);
}
if ($search_price_registration != '') {
	$sql .= natural_search('p.price_registration', $search_price_registration, 1);
}
if ($search_price_booth != '') {
	$sql .= natural_search('p.price_booth', $search_price_booth, 1);
}
if ($search_login) {
	$sql .= natural_search(array('u.login', 'u.firstname', 'u.lastname'), $search_login);
}
if ($search_import_key) {
	$sql .= natural_search(array('p.import_key'), $search_import_key);
}
if (getDolGlobalInt('PROJECT_ENABLE_SUB_PROJECT')) {
	if ($search_omitChildren == 1) {
		$sql .= " AND p.fk_project IS NULL";
	}
}

// Search for tag/category of User ($searchCategoryUserList is an array of ID)
$searchCategoryUserList = $search_category_user_array;
if (!empty($searchCategoryUserList)) {
	$searchCategoryUserSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryUserList as $searchCategoryUser) {
		if (intval($searchCategoryUser) == -2) {
			$searchCategoryUserSqlList[] = "NOT EXISTS (SELECT ck.fk_user FROM ".MAIN_DB_PREFIX."categorie_user as ck WHERE u.rowid = ck.fk_user)";
		} elseif (intval($searchCategoryUser) > 0) {
			if ($searchCategoryUserOperator == 0) {
				$searchCategoryUserSqlList[] = " EXISTS (SELECT ck.fk_user FROM ".MAIN_DB_PREFIX."categorie_user as ck WHERE u.rowid = ck.fk_user AND ck.fk_categorie = ".((int) $searchCategoryUser).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryUser);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryUserSqlList[] = " EXISTS (SELECT ck.fk_user FROM ".MAIN_DB_PREFIX."categorie_user as ck WHERE u.rowid = ck.fk_User AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategoryUserOperator == 1) {
		if (!empty($searchCategoryUserSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryUserSqlList).")";
		}
	} else {
		if (!empty($searchCategoryUserSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryUserSqlList).")";
		}
	}
}

// Search for tag/category or Project ($searchCategoryProjectList is an array of ID)
$searchCategoryProjectList = $search_category_array;
if (!empty($searchCategoryProjectList)) {
	$searchCategoryProjectSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryProjectList as $searchCategoryProject) {
		if (intval($searchCategoryProject) == -2) {
			$searchCategoryProjectSqlList[] = "NOT EXISTS (SELECT ck.fk_project FROM ".MAIN_DB_PREFIX."categorie_project as ck WHERE p.rowid = ck.fk_project)";
		} elseif (intval($searchCategoryProject) > 0) {
			if ($searchCategoryProjectOperator == 0) {
				$searchCategoryProjectSqlList[] = " EXISTS (SELECT ck.fk_project FROM ".MAIN_DB_PREFIX."categorie_project as ck WHERE p.rowid = ck.fk_project AND ck.fk_categorie = ".((int) $searchCategoryProject).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryProject);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryProjectSqlList[] = " EXISTS (SELECT ck.fk_project FROM ".MAIN_DB_PREFIX."categorie_project as ck WHERE p.rowid = ck.fk_project AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategoryProjectOperator == 1) {
		if (!empty($searchCategoryProjectSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryProjectSqlList).")";
		}
	} else {
		if (!empty($searchCategoryProjectSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryProjectSqlList).")";
		}
	}
}

// Search for tag/category of Customer Third party ($searchCategoryCustomerList is an array of ID, empty if option MAIN_SEARCH_CATEGORY_CUSTOMER_ON_PROJECT_LIST is off)
$searchCategoryCustomerSqlList = array();
if ($searchCategoryCustomerOperator == 1) {
	$existsCategoryCustomerList = array();
	foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
		if (intval($searchCategoryCustomer) == -2) {
			$sqlCategoryCustomerNotExists  = " NOT EXISTS (";
			$sqlCategoryCustomerNotExists .= " SELECT cat_cus.fk_soc";
			$sqlCategoryCustomerNotExists .= " FROM ".$db->prefix()."categorie_societe AS cat_cus";
			$sqlCategoryCustomerNotExists .= " WHERE cat_cus.fk_soc = p.fk_soc";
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
		$sqlCategoryCustomerExists .= " WHERE cat_cus.fk_soc = p.fk_soc";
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
			$sqlCategoryCustomerNotExists .= " WHERE cat_cus.fk_soc = p.fk_soc";
			$sqlCategoryCustomerNotExists .= " )";
			$searchCategoryCustomerSqlList[] = $sqlCategoryCustomerNotExists;
		} elseif (intval($searchCategoryCustomer) > 0) {
			$searchCategoryCustomerSqlList[] = "p.fk_soc IN (SELECT fk_soc FROM ".$db->prefix()."categorie_societe WHERE fk_categorie = ".((int) $searchCategoryCustomer).")";
		}
	}
	if (!empty($searchCategoryCustomerSqlList)) {
		$sql .= " AND (".implode(' AND ', $searchCategoryCustomerSqlList).")";
	}
}

// Add where from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_sql.tpl.php';
// Add where from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
//print $sql;

// Count total nb of records
$nbtotalofrecords = '';
if (!getDolGlobalInt('MAIN_DISABLE_FULL_SCANLIST')) {
	/* The fast and low memory method to get and count full list converts the sql into a sql count */
	$sqlforcount = preg_replace('/^'.preg_quote($sqlfields, '/').'/', 'SELECT COUNT(*) as nbtotalofrecords', $sql);
	$sqlforcount = preg_replace('/GROUP BY .*$/', '', $sqlforcount);
	// Remove the joins whose alias is not used by filters (in reverse order, a join may use the alias of a previous one, like country with s)
	foreach (array_reverse($sqljoinsonuniquekey, true) as $tmpalias => $tmpval) {
		$sqltmpforcount = str_replace($tmpval, '', $sqlforcount);
		if (!preg_match('/\b'.preg_quote($tmpalias, '/').'\./i', $sqltmpforcount)) {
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
if ($num == 1 && getDolGlobalInt('MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE') && $search_all && !$page) {
	$obj = $db->fetch_object($resql);
	header("Location: ".DOL_URL_ROOT.'/projet/card.php?id='.$obj->id);
	exit;
}


// Output page
// --------------------------------------------------------------------

$arrayofselected = is_array($toselect) ? $toselect : array();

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
if ($search_all != '') {
	$param .= '&search_all='.urlencode($search_all);
}
if ($search_entity != '') {
	$param .= '&search_entity='.((int) $search_entity);
}
if ($groupby != '') {
	$param .= '&groupby='.urlencode($groupby);
}

if ($search_parent_ref != '') {
	$param .= '&search_parent_ref='.urlencode($search_parent_ref);
}
if ($search_parent_label != '') {
	$param .= '&search_parent_label='.urlencode($search_parent_label);
}

if ($socid) {
	$param .= '&socid='.urlencode((string) $socid);
}
if ($search_sday) {
	$param .= '&search_sday='.urlencode((string) ($search_sday));
}
if ($search_smonth) {
	$param .= '&search_smonth='.urlencode((string) ($search_smonth));
}
if ($search_syear) {
	$param .= '&search_syear='.urlencode((string) ($search_syear));
}
if ($search_eday) {
	$param .= '&search_eday='.urlencode((string) ($search_eday));
}
if ($search_emonth) {
	$param .= '&search_emonth='.urlencode((string) ($search_emonth));
}
if ($search_eyear) {
	$param .= '&search_eyear='.urlencode((string) ($search_eyear));
}
if ($search_date_start_startmonth) {
	$param .= '&search_date_start_startmonth='.urlencode((string) ($search_date_start_startmonth));
}
if ($search_date_start_startyear) {
	$param .= '&search_date_start_startyear='.urlencode((string) ($search_date_start_startyear));
}
if ($search_date_start_startday) {
	$param .= '&search_date_start_startday='.urlencode((string) ($search_date_start_startday));
}
if ($search_date_start_start) {
	$param .= '&search_date_start_start='.urlencode((string) $search_date_start_start);
}
if ($search_date_start_endmonth) {
	$param .= '&search_date_start_endmonth='.urlencode((string) ($search_date_start_endmonth));
}
if ($search_date_start_endyear) {
	$param .= '&search_date_start_endyear='.urlencode((string) ($search_date_start_endyear));
}
if ($search_date_start_endday) {
	$param .= '&search_date_start_endday='.urlencode((string) ($search_date_start_endday));
}
if ($search_date_start_end) {
	$param .= '&search_date_start_end='.urlencode($search_date_start_end);
}
if ($search_date_end_startmonth) {
	$param .= '&search_date_end_startmonth='.urlencode((string) ($search_date_end_startmonth));
}
if ($search_date_end_startyear) {
	$param .= '&search_date_end_startyear='.urlencode((string) ($search_date_end_startyear));
}
if ($search_date_end_startday) {
	$param .= '&search_date_end_startday='.urlencode((string) ($search_date_end_startday));
}
if ($search_date_end_start) {
	$param .= '&search_date_end_start='.urlencode((string) $search_date_end_start);
}
if ($search_date_end_endmonth) {
	$param .= '&search_date_end_endmonth='.urlencode((string) ($search_date_end_endmonth));
}
if ($search_date_end_endyear) {
	$param .= '&search_date_end_endyear='.urlencode((string) ($search_date_end_endyear));
}
if ($search_date_end_endday) {
	$param .= '&search_date_end_endday='.urlencode((string) ($search_date_end_endday));
}
if ($search_date_end_end) {
	$param .= '&search_date_end_end=' . urlencode((string) $search_date_end_end);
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
	$param .= '&search_date_creation_end='.urlencode($search_date_creation_end);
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
if (!empty($search_category_user_array)) {
	if ($searchCategoryUserOperator) {
		$param .= '&search_category_user_operator='.((int) $searchCategoryUserOperator);
	}
	foreach ($search_category_user_array as $tmpval) {
		$param .= '&search_category_user_list[]='.urlencode($tmpval);
	}
}
if (!empty($search_category_array)) {
	if ($searchCategoryProjectOperator) {
		$param .= '&search_category_project_operator='.((int) $searchCategoryProjectOperator);
	}
	foreach ($search_category_array as $tmpval) {
		$param .= '&search_category_project_list[]='.urlencode($tmpval);
	}
}
if (!empty($searchCategoryCustomerList)) {
	foreach ($searchCategoryCustomerList as $searchCategoryCustomer) {
		$param .= "&search_category_customer_list[]=".urlencode($searchCategoryCustomer);
	}
}
if ($search_id != '') {
	$param .= '&search_id='.urlencode($search_id);
}
if ($search_ref != '') {
	$param .= '&search_ref='.urlencode($search_ref);
}
if ($search_label != '') {
	$param .= '&search_label='.urlencode($search_label);
}
if ($search_note_public != '') {
	$param .= '&search_note_public='.urlencode($search_note_public);
}
if ($search_note_private != '') {
	$param .= '&search_note_private='.urlencode($search_note_private);
}
if ($search_societe != '') {
	$param .= '&search_societe='.urlencode($search_societe);
}
if ($search_societe_alias != '') {
	$param .= '&search_societe_alias='.urlencode($search_societe_alias);
}
if ($search_societe_country != '') {
	$param .= '&search_societe_country='.urlencode($search_societe_country);
}
if ($search_societe_ref_customer != '') {
	$param .= '&search_societe_ref_customer='.urlencode($search_societe_ref_customer);
}
if ($search_societe_ref_supplier != '') {
	$param .= '&search_societe_ref_supplier='.urlencode($search_societe_ref_supplier);
}
if ($search_status != '' && $search_status != '-1') {
	$param .= "&search_status=".urlencode($search_status);
}
if ($search_option) {
	$param .= "&search_option=".urlencode($search_option);
}
if ((is_numeric($search_opp_status) && $search_opp_status >= 0) || in_array($search_opp_status, array('all', 'openedopp', 'notopenedopp', 'none'))) {
	$param .= '&search_opp_status='.urlencode($search_opp_status);
}
if ($search_opp_percent != '') {
	$param .= '&search_opp_percent='.urlencode($search_opp_percent);
}
if ($search_public != '') {
	$param .= '&search_public='.urlencode($search_public);
}
if ($search_project_user > 0) {
	$param .= '&search_project_user='.urlencode((string) $search_project_user);
}
if ($search_project_contact > 0) {
	$param .= '&search_project_contact='.urlencode((string) ($search_project_contact));
}
if ($search_sale > 0) {
	$param .= '&search_sale='.urlencode((string) ($search_sale));
}
if ($search_opp_amount != '') {
	$param .= '&search_opp_amount='.urlencode($search_opp_amount);
}
if ($search_budget_amount != '') {
	$param .= '&search_budget_amount='.urlencode($search_budget_amount);
}
if ($search_usage_opportunity != '') {
	$param .= '&search_usage_opportunity='.urlencode($search_usage_opportunity);
}
if ($search_usage_task != '') {
	$param .= '&search_usage_task='.urlencode($search_usage_task);
}
if ($search_usage_bill_time != '') {
	$param .= '&search_usage_bill_time='.urlencode($search_usage_bill_time);
}
if ($search_usage_event_organization != '') {
	$param .= '&search_usage_event_organization='.urlencode($search_usage_event_organization);
}
if ($search_accept_conference_suggestions != '') {
	$param .= '&search_accept_conference_suggestions='.urlencode($search_accept_conference_suggestions);
}
if ($search_accept_booth_suggestions != '') {
	$param .= '&search_accept_booth_suggestions='.urlencode($search_accept_booth_suggestions);
}
if ($search_price_registration != '') {
	$param .= '&search_price_registration='.urlencode($search_price_registration);
}
if ($search_price_booth != '') {
	$param .= '&search_price_booth='.urlencode($search_price_booth);
}
if ($search_login) {
	$param .= '&search_login='.urlencode($search_login);
}
if ($search_import_key) {
	$param .= '&search_import_key='.urlencode($search_import_key);
}
if ($search_omitChildren) {
	$param .= '&search_omitChildren=on';
}
// Add $param from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_param.tpl.php';

// Add $param from hooks
$parameters = array('param' => &$param);
$reshook = $hookmanager->executeHooks('printFieldListSearchParam', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$param .= $hookmanager->resPrint;

// Use Post/Redirect/Get for filter submissions so browser history contains a
// reconstructible GET request instead of a POST that requires confirmation.
$filterSearchSubmitted = GETPOST('button_search_x', 'alpha') || GETPOST('button_search.x', 'alpha') || GETPOST('button_search', 'alpha');
$filterResetSubmitted = GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($filterSearchSubmitted || $filterResetSubmitted)) {
	$redirectUrl = dolBuildUrl($_SERVER['PHP_SELF'], array(
		'formfilteraction' => 'list',
		'sortfield' => $sortfield,
		'sortorder' => $sortorder,
	));
	$redirectUrl .= $param;
	if ($filterResetSubmitted && $search_status == -1) {
		$redirectUrl .= '&search_status=-1';
	}
	header('Location: '.$redirectUrl, true, 303);
	exit;
}

llxHeader('', $title, $help_url, '', 0, 0, $morejs, $morecss, '', 'mod-project page-list bodyforlist');

// List of mass actions available
$arrayofmassactions = array(
	'validate' => img_picto('', 'check', 'class="pictofixedwidth"').$langs->trans("Validate"),
	'generate_doc' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("ReGeneratePDF"),
	//'builddoc'=>img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("PDFMerge"),
	//'presend'=>img_picto('', 'email', 'class="pictofixedwidth"').$langs->trans("SendByMail"),
);
//if($user->rights->societe->creer) $arrayofmassactions['createbills']=$langs->trans("CreateInvoiceForThisCustomer");
if ($user->hasRight('projet', 'creer')) {
	$arrayofmassactions['close'] = img_picto('', 'close_title', 'class="pictofixedwidth"').$langs->trans("Close");
	$arrayofmassactions['preaffectuser'] = img_picto('', 'user', 'class="pictofixedwidth"').$langs->trans("AffectUser");
}
if ($user->hasRight('projet', 'supprimer')) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}
if (isModEnabled('category') && $user->hasRight('projet', 'creer')) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
if (in_array($massaction, array('presend', 'predelete', 'preaffecttag', 'preaffectuser'))) {
	$arrayofmassactions = array();
}

$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$url = DOL_URL_ROOT.'/projet/card.php?action=create';
if (!empty($socid)) {
	$url .= '&socid='.$socid;
}
if ($search_usage_event_organization == 1) {
	$url .= '&usage_organize_event=1';
	if (((int) $search_usage_opportunity) < 1) {
		$url .= '&usage_opportunity=0';
	}
}

$newcardbutton = '';
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $_SERVER["PHP_SELF"].'?mode=common'.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ((empty($mode) || $mode == 'common') ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th-list imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanban'.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'kanban' ? 2 : 1), array('morecss' => 'reposition'));
if ($contextpage == 'lead') {
	$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanbanGroupBy'), '', 'fa fa-grip-vertical imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanbangroupby&groupby=p.fk_opp_status'.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'kanbangroupby' ? 2 : 1), array('morecss' => 'reposition'));
}
$newcardbutton .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', DOL_URL_ROOT.'/projet/stats/index.php?mode=statistics&contextpage='.$contextpage.preg_replace('/(&|\?)*(mode|groupby)=[^&]+/', '', $param), '', ($mode == 'statistics' ? 2 : 1), array('morecss' => 'reposition'));
$newcardbutton .= dolGetButtonTitleSeparator();
$newcardbutton .= dolGetButtonTitle($langs->trans('NewProject'), '', 'fa fa-plus-circle', $url, '', $user->hasRight('projet', 'creer'));

print '<form method="POST" id="searchFormList" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
if ($optioncss != '') {
	print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
print '<input type="hidden" name="contextpage" value="'.$contextpage.'">';
print '<input type="hidden" name="mode" value="'.$mode.'">';
print '<input type="hidden" name="groupby" value="'.$groupby.'">';

// Show description of content
$htmltooltip = '';
if ($search_project_user == $user->id) {
	$htmltooltip .= $langs->trans("MyProjectsDesc");
} else {
	if ($user->hasRight('projet', 'all', 'lire') && !$socid) {
		$htmltooltip .= $langs->trans("ProjectsDesc");
	} else {
		$htmltooltip .= $langs->trans("ProjectsPublicDesc");
	}
}

print_barre_liste($form->textwithpicto($title, $htmltooltip), $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'project', 0, $newcardbutton, '', $limit, 0, 0, 1);


$topicmail = "Information";
$modelmail = "project";
$objecttmp = new Project($db);
$trackid = 'proj'.$object->id;
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

if ($search_all) {
	foreach ($fieldstosearchall as $key => $val) {
		$fieldstosearchall[$key] = $langs->trans($val);
	}
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_all).implode(', ', $fieldstosearchall).'</div>';
}

$moreforfilter = '';

// If the user can view user other than himself
$moreforfilter .= '<div class="divsearchfield">';
$tmptitle = $langs->trans('ProjectsWithThisUserAsContact');
//$includeonly = 'hierarchyme';
$includeonly = '';
if (!$user->hasRight('user', 'user', 'lire')) {
	$includeonly = array($user->id);
}
$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$form->select_dolusers($search_project_user ? $search_project_user : '', 'search_project_user', $tmptitle, null, 0, $includeonly, '', '0', 0, 0, '', 0, '', 'maxwidth300 widthcentpercentminusx');
$moreforfilter .= '</div>';

// Filter on user categories
if (isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
	$langs->load("categories");
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox(Categorie::TYPE_USER, $search_category_user_array, 'minwidth200imp minwidth200 widthcentpercentminusx', -1, 1, 1, $langs->transnoentitiesnoconv("UsersCategoryShort"));
}


$moreforfilter .= '<div class="divsearchfield">';
$tmptitle = $langs->trans('ProjectsWithThisContact');
$moreforfilter .= img_picto($tmptitle, 'contact', 'class="pictofixedwidth"').$form->select_contact(0, $search_project_contact ? $search_project_contact : '', 'search_project_contact', $tmptitle, '', '', 0, 'maxwidth300 widthcentpercentminusx');

$moreforfilter .= '</div>';

// If the user can view thirdparties other than his', we offer the filter assigned to
// TODO This must be moved on the dedicated column "Assigned to".
if ($user->hasRight('user', 'user', 'lire')) {
	$langs->load("commercial");
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('ThirdPartiesOfSaleRepresentative');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$formother->select_salesrepresentatives($search_sale, 'search_sale', $user, 0, $tmptitle, 'maxwidth300 widthcentpercentminusx');
	$moreforfilter .= '</div>';
}

// Filter on project categories
if (isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox(Categorie::TYPE_PROJECT, $search_category_array, 'minwidth200imp minwidth200 widthcentpercentminusx', -1, 1, 1, $langs->transnoentitiesnoconv("ProjectsCategoryShort"));
}

// Filter on customer categories
if (getDolGlobalString('MAIN_SEARCH_CATEGORY_CUSTOMER_ON_PROJECT_LIST') && isModEnabled("category") && $user->hasRight('categorie', 'lire')) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox(Categorie::TYPE_CUSTOMER, $searchCategoryCustomerList, 'minwidth200imp minwidth200 widthcentpercentminusx', $searchCategoryCustomerOperator ? $searchCategoryCustomerOperator : 0, 1, 1, $langs->transnoentitiesnoconv("CustomersProspectsCategoriesShort"));
}

// alert on late date
$moreforfilter .= '<div class="divsearchfield">';
$moreforfilter .= '<label for="search_option" title="'.$langs->trans("Late").'">'.$langs->trans('Alert').' </label><input type="checkbox" id="search_option" name="search_option" value="late"'.($search_option == 'late' ? ' checked' : '').'>';
$moreforfilter .= '</div>';

if (getDolGlobalInt('PROJECT_ENABLE_SUB_PROJECT')) {
	//Checkbox for omitting child projects filter
	$moreforfilter .= '<p style="display: inline-block; margin-left: 5px;">'.$langs->trans("Omit sub-projects").' </p><input type="checkbox" style="margin-left: 10px" class="valignmiddle" id="search_omitChildren" name="search_omitChildren"'.($search_omitChildren ? ' checked="checked"' : '').'"> ';
}

if (!empty($moreforfilter)) {
	print '<div class="liste_titre liste_titre_bydiv centpercent">';
	print $moreforfilter;
	$parameters = array();
	$reshook = $hookmanager->executeHooks('printFieldPreListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	print $hookmanager->resPrint;
	print '</div>';
}

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
// $htmlofselectarray was built before the request, when the setup of user was applied on $arrayfields
$selectedfields = (($mode != 'kanban' && $mode != 'kanbangroupby') ? $htmlofselectarray : '');
$selectedfields .= (count($arrayofmassactions) ? $form->showCheckAddButtons('checkforselect', 1) : '');


print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste'.($moreforfilter ? " listwithfilterbefore" : "").'">'."\n";

// Fields title search
// --------------------------------------------------------------------
print '<thead>';
print '<tr class="liste_titre_filter">';
// Action column left
if ($conf->main_checkbox_left_column) {
	print '<td class="liste_titre center maxwidthsearch" id="action_column_left">';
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
		// Project ID
		case 'p.rowid':
			print '<td class="liste_titre center" id="search_id">';
			print '<input class="searchstring width50" type="text" name="search_id" value="'.dolPrintLabelForAttribute($search_id).'">';
			print '</td>';
			break;
		// Project ref
		case 'p.ref':
			print '<td class="liste_titre" id="search_ref">';
			print '<input type="text" class="flat width75" name="search_ref" value="'.dol_escape_htmltag($search_ref).'">';
			print '</td>';
			break;
		// Project label
		case 'p.title':
			print '<td class="liste_titre" id="search_label">';
			print '<input type="text" class="flat width100" name="search_label" value="'.dol_escape_htmltag($search_label).'">';
			print '</td>';
			break;
		// Parent project
		case 'p.fk_project':
			print '<td class="liste_titre" id="parent_project">';
			print '<div class="nowrap">';
			$ref_placeholder = $langs->trans('Ref');
			print '<input id="search_parent_ref" placeholder="'.$ref_placeholder.'" type="text" class="flat width75" name="search_parent_ref" value="'.dol_escape_htmltag($search_parent_ref).'">';
			print '</div>';
			print '<div class="nowrap">';
			$label_placeholder = $langs->trans('Label');
			print '<input id="search_parent_label" placeholder="'.$label_placeholder.'" type="text" class="flat width75" name="search_parent_label" value="'.dol_escape_htmltag($search_parent_label).'">';
			print '</div>';
			print '</td>';
			break;
		// Third party
		case 's.nom':
			print '<td class="liste_titre" id="search_societe">';
			if ($socid > 0) {
				$tmpthirdparty = new Societe($db);
				$tmpthirdparty->fetch($socid);
				$search_societe = $tmpthirdparty->name;
			}
			print '<input type="text" class="flat width100" name="search_societe" value="'.dol_escape_htmltag((string) $search_societe).'">';
			print '</td>';
			break;
		// Alias
		case 's.name_alias':
			print '<td class="liste_titre" id="search_societe_alias">';
			if ($socid > 0) {
				$tmpthirdparty = new Societe($db);
				$tmpthirdparty->fetch($socid);
				$search_societe_alias = $tmpthirdparty->name_alias;
			}
			print '<input type="text" class="flat width100" name="search_societe_alias" value="'.dol_escape_htmltag($search_societe_alias).'">';
			print '</td>';
			break;
		// Ref customer
		case 's.code_client':
			print '<td class="liste_titre" id="search_societe_ref_customer">';
			print '<input type="text" class="flat width75" name="search_societe_ref_customer" value="'.dol_escape_htmltag($search_societe_ref_customer).'">';
			print '</td>';
			break;
		// Ref supplier
		case 's.code_fournisseur':
			print '<td class="liste_titre" id="search_societe_ref_supplier">';
			print '<input type="text" class="flat width75" name="search_societe_ref_supplier" value="'.dol_escape_htmltag($search_societe_ref_supplier).'">';
			print '</td>';
			break;
		// Country of thirdparty
		case 'co.country_code':
			print '<td class="liste_titre" id="search_societe_country">';
			print '<input type="text" class="flat width50" name="search_societe_country" value="'.dol_escape_htmltag($search_societe_country).'">';
			print '</td>';
			break;
		// Sale representative
		case 'commercial':
			print '<td class="liste_titre" id="sale_representative">&nbsp;</td>';
			break;
		// Start date
		case 'p.dateo':
			print '<td class="liste_titre center" id="search_date_start">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_start_start ? $search_date_start_start : -1, 'search_date_start_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_start_end ? $search_date_start_end : -1, 'search_date_start_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// End date
		case 'p.datee':
			print '<td class="liste_titre center" id="search_date_end">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_end_start ? $search_date_end_start : -1, 'search_date_end_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_end_end ? $search_date_end_end : -1, 'search_date_end_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Visibility
		case 'p.public':
			print '<td class="liste_titre center">';
			$array = array('' => '', 0 => $langs->trans("PrivateProject"), 1 => $langs->trans("SharedProject"));
			print $form->selectarray('search_public', $array, $search_public, 0, 0, 0, '', 0, 0, 0, '', 'maxwidth75');
			print '</td>';
			break;
		case 'c.assigned':
			print '<td class="liste_titre center">';
			print '</td>';
			break;
		// Opp status
		case 'p.fk_opp_status':
			print '<td class="liste_titre nowrap center">';
			print $formproject->selectOpportunityStatus('search_opp_status', $search_opp_status, 1, 1, 1, 0, 'maxwidth125 nowrapoption', 1, 1);
			print '</td>';
			break;
		case 'p.opp_amount':
			print '<td class="liste_titre nowrap right" id="search_opp_amount">';
			print '<input type="text" class="flat" name="search_opp_amount" size="3" value="'.$search_opp_amount.'">';
			print '</td>';
			break;
		case 'p.opp_percent':
			print '<td class="liste_titre nowrap right" id="search_opp_percent">';
			print '<input type="text" class="flat" name="search_opp_percent" size="2" value="'.$search_opp_percent.'">';
			print '</td>';
			break;
		case 'opp_weighted_amount':
			print '<td class="liste_titre nowrap right">';
			print '</td>';
			break;
		case 'p.budget_amount':
			print '<td class="liste_titre nowrap right" id="search_budget_amount">';
			print '<input type="text" class="flat" name="search_budget_amount" size="4" value="'.$search_budget_amount.'">';
			print '</td>';
			break;
		case 'p.usage_opportunity':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_usage_opportunity', $search_usage_opportunity, 1, false, 1, 1);
			print '';
			print '</td>';
			break;
		case 'p.usage_task':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_usage_task', $search_usage_task, 1, false, 1, 1);
			print '</td>';
			break;
		case 'p.usage_bill_time':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_usage_bill_time', $search_usage_bill_time, 1, false, 1, 1);
			print '</td>';
			break;
		case 'p.usage_organize_event':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_usage_event_organization', $search_usage_event_organization, 1, false, 1, 1);
			print '</td>';
			break;
		case 'p.accept_conference_suggestions':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_accept_conference_suggestions', $search_accept_conference_suggestions, 1, false, 1, 1);
			print '</td>';
			break;
		case 'p.accept_booth_suggestions':
			print '<td class="liste_titre nowrap">';
			print $form->selectyesno('search_accept_booth_suggestions', $search_accept_booth_suggestions, 1, false, 1, 1);
			print '</td>';
			break;
		case 'p.price_registration':
			print '<td class="liste_titre nowrap right" id="search_price_registration">';
			print '<input type="text" class="flat" name="search_price_registration" size="4" value="'.dol_escape_htmltag($search_price_registration).'">';
			print '</td>';
			break;
		case 'p.price_booth':
			print '<td class="liste_titre nowrap right" id="search_price_booth">';
			print '<input type="text" class="flat" name="search_price_booth" size="4" value="'.dol_escape_htmltag($search_price_booth).'">';
			print '</td>';
			break;
		case 'u.login':
			// Author
			print '<td class="liste_titre" align="center" id="search_login">';
			print '<input class="flat" size="4" type="text" name="search_login" value="'.dol_escape_htmltag($search_login).'">';
			print '</td>';
			break;
		case 'p.note_public':
			print '<td class="liste_titre">';
			print '<input class="flat width75" type="text" name="search_note_public" value="'.dolPrintHTMLForAttribute($search_note_public).'">';
			print '</td>';
			break;
		case 'p.note_private':
			print '<td class="liste_titre">';
			print '<input class="flat width75" type="text" name="search_note_private" value="'.dolPrintHTMLForAttribute($search_note_private).'">';
			print '</td>';
			break;
		// Creation date
		case 'p.datec':
			print '<td class="liste_titre center" id="search_date_creation">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_start ? $search_date_creation_start : -1, 'search_date_creation_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_creation_end ? $search_date_creation_end : -1, 'search_date_creation_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		// Modification date
		case 'p.tms':
			print '<td class="liste_titre center" id="search_date_modif">';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_start ? $search_date_modif_start : -1, 'search_date_modif_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrapfordate">';
			print $form->selectDate($search_date_modif_end ? $search_date_modif_end : -1, 'search_date_modif_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;
		case 'p.email_msgid':
			// Email msg id
			print '<td class="liste_titre">';
			print '</td>';
			break;
		case 'p.import_key':
			// Import key
			print '<td class="liste_titre" id="search_import_key">';
			print '<input class="flat width75" type="text" name="search_import_key" value="'.dol_escape_htmltag($search_import_key).'">';
			print '</td>';
			break;
		// Status - if you insert id here it doesn't work the way it should - so we don't
		case 'p.fk_statut':
			print '<td class="liste_titre center parentonrightofpage">';
			$formproject->selectProjectsStatus($search_status, 1, 'search_status');
			print '</td>';
			break;
	}
}
// Fields from hook
$parameters = array('arrayfields' => $arrayfields);
$reshook = $hookmanager->executeHooks('printFieldListOption', $parameters); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
// Action column right
if (!$conf->main_checkbox_left_column) {
	print '<td class="liste_titre maxwidthsearch" id="action_column_right">';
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
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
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
		case 'p.rowid':
			print_liste_field_titre($arrayfields['p.rowid']['label'], $_SERVER["PHP_SELF"], "p.rowid", "", $param, "", $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.ref':
			print_liste_field_titre($arrayfields['p.ref']['label'], $_SERVER["PHP_SELF"], "p.ref", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.title':
			print_liste_field_titre($arrayfields['p.title']['label'], $_SERVER["PHP_SELF"], "p.title", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.fk_project':
			print_liste_field_titre($arrayfields['p.fk_project']['label'], $_SERVER["PHP_SELF"], "p.fk_project", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.nom':
			print_liste_field_titre($arrayfields['s.nom']['label'], $_SERVER["PHP_SELF"], "s.nom", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.name_alias':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['s.name_alias']['label'], $_SERVER["PHP_SELF"], "s.name_alias", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.code_client':
			print_liste_field_titre($arrayfields['s.code_client']['label'], $_SERVER["PHP_SELF"], "s.code_client", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.code_fournisseur':
			print_liste_field_titre($arrayfields['s.code_fournisseur']['label'], $_SERVER["PHP_SELF"], "s.code_fournisseur", "", $param, "", $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'co.country_code':
			print_liste_field_titre($arrayfields['co.country_code']['label'], $_SERVER["PHP_SELF"], "country.code", "", $param, "", $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'commercial':
			print_liste_field_titre($arrayfields['commercial']['label'], $_SERVER["PHP_SELF"], "", "", $param, "", $sortfield, $sortorder, 'tdoverflowmax100imp ');
			$totalarray['nbfield']++;
			break;
		case 'p.dateo':
			print_liste_field_titre($arrayfields['p.dateo']['label'], $_SERVER["PHP_SELF"], "p.dateo", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.datee':
			print_liste_field_titre($arrayfields['p.datee']['label'], $_SERVER["PHP_SELF"], "p.datee", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.public':
			print_liste_field_titre($arrayfields['p.public']['label'], $_SERVER["PHP_SELF"], "p.public", "", $param, "", $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'c.assigned':
			print_liste_field_titre($arrayfields['c.assigned']['label'], $_SERVER["PHP_SELF"], "", '', $param, '', $sortfield, $sortorder, 'center ', '');
			$totalarray['nbfield']++;
			break;
		case 'p.fk_opp_status':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['p.fk_opp_status']['label'], $_SERVER["PHP_SELF"], 'p.fk_opp_status', "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.opp_amount':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['p.opp_amount']['label'], $_SERVER["PHP_SELF"], 'p.opp_amount', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'p.opp_percent':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['p.opp_percent']['label'], $_SERVER['PHP_SELF'], 'p.opp_percent', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'opp_weighted_amount':
			print_liste_field_titre($arrayfields['opp_weighted_amount']['label'], $_SERVER['PHP_SELF'], 'opp_weighted_amount', '', $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'p.budget_amount':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset - disabling budget_amount for the lead view above narrows phan's inferred array shape, the 'label' key still exists at runtime
			print_liste_field_titre($arrayfields['p.budget_amount']['label'], $_SERVER["PHP_SELF"], 'p.budget_amount', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'p.usage_opportunity':
			print_liste_field_titre($arrayfields['p.usage_opportunity']['label'], $_SERVER["PHP_SELF"], 'p.usage_opportunity', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.usage_task':
			print_liste_field_titre($arrayfields['p.usage_task']['label'], $_SERVER["PHP_SELF"], 'p.usage_task', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.usage_bill_time':
			print_liste_field_titre($arrayfields['p.usage_bill_time']['label'], $_SERVER["PHP_SELF"], 'p.usage_bill_time', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.usage_organize_event':
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['p.usage_organize_event']['label'], $_SERVER["PHP_SELF"], 'p.usage_organize_event', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.accept_conference_suggestions':
			print_liste_field_titre($arrayfields['p.accept_conference_suggestions']['label'], $_SERVER["PHP_SELF"], 'p.accept_conference_suggestions', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.accept_booth_suggestions':
			print_liste_field_titre($arrayfields['p.accept_booth_suggestions']['label'], $_SERVER["PHP_SELF"], 'p.accept_booth_suggestions', "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.price_registration':
			print_liste_field_titre($arrayfields['p.price_registration']['label'], $_SERVER["PHP_SELF"], 'p.price_registration', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'p.price_booth':
			print_liste_field_titre($arrayfields['p.price_booth']['label'], $_SERVER["PHP_SELF"], 'p.price_booth', "", $param, '', $sortfield, $sortorder, 'right ');
			$totalarray['nbfield']++;
			break;
		case 'u.login':
			print_liste_field_titre($arrayfields['u.login']['label'], $_SERVER["PHP_SELF"], 'u.login', '', $param, 'align="center"', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.note_public':
			print_liste_field_titre($arrayfields['p.note_public']['label'], $_SERVER["PHP_SELF"], "p.note_public", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
			break;
		case 'p.note_private':
			print_liste_field_titre($arrayfields['p.note_private']['label'], $_SERVER["PHP_SELF"], "p.note_private", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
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
		case 'p.email_msgid':
			print_liste_field_titre($arrayfields['p.email_msgid']['label'], $_SERVER["PHP_SELF"], "p.email_msgid", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.import_key':
			print_liste_field_titre($arrayfields['p.import_key']['label'], $_SERVER["PHP_SELF"], "p.import_key", "", $param, '', $sortfield, $sortorder, '');
			$totalarray['nbfield']++;
			break;
		case 'p.fk_statut':
			print_liste_field_titre($arrayfields['p.fk_statut']['label'], $_SERVER["PHP_SELF"], "p.fk_statut", "", $param, '', $sortfield, $sortorder, 'center ');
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
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
	$totalarray['nbfield']++;
}
print '</tr></thead>'."\n";


$i = 0;
$savnbfield = $totalarray['nbfield'];
$totalarray = array(
	'nbfield' => 0,
	'val' => array()
);
$imaxinloop = ($limit ? min($num, $limit) : $num);
$showcountrylabelinlist = getDolGlobalInt('MAIN_DISPLAY_COUNTRY_LABEL_IN_LIST');	// Hidden option to show country label instead of flag
$PROJECT_MAX_SALES_TO_SHOW_IN_LIST = getDolGlobalInt('PROJECT_MAX_SALES_TO_SHOW_IN_LIST', 5);

// Load the records of the page first, so data needed by all lines are loaded with one request instead of one per line
$arrayofobj = array();
for ($k = 0; $k < $imaxinloop; $k++) {
	$obj = $db->fetch_object($resql);
	if (empty($obj)) {
		break;
	}
	$arrayofobj[] = $obj;
}
// Assigned users and contacts of the projects of the page
$assignedcontactsbysource = array('internal' => array(), 'external' => array());
if (!empty($arrayfields['c.assigned']['checked']) && !empty($arrayofobj)) {
	foreach (array_keys($assignedcontactsbysource) as $source) {
		$tmpcontacts = $object->getContactsOfObjects(array_column($arrayofobj, 'id'), $source, 1);
		$assignedcontactsbysource[$source] = (is_array($tmpcontacts) ? $tmpcontacts : array());
	}
}
$assigneduserstatic = new User($db);
$assignedcontactstatic = new Contact($db);
// Sales representatives of the thirdparties of the page
$salesrepresentativesbysoc = array();
if (!empty($arrayfields['commercial']['checked']) && !empty($arrayofobj)) {
	$salesrepresentativesbysoc = $companystatic->getSalesRepresentativesOfThirdparties(array_column($arrayofobj, 'socid'));
	if (!is_array($salesrepresentativesbysoc)) {
		$salesrepresentativesbysoc = array();
	}
}
$salesrepstatic = new User($db);
// Parent projects: the access is checked once for the page, with the same rules than checkUserAccessToObject()
$parentprojectstatic = new Project($db);
$userhasrightreadallprojects = $user->hasRight('projet', 'all', 'lire');
$entitiesforproject = array();
$authorizedprojects = array();
if (!empty($arrayfields['p.fk_project']['checked'])) {
	if ($userhasrightreadallprojects) {
		$entitiesforproject = array_flip(explode(',', getEntity('project')));
	} else {
		// The list must not be restricted to the thirdparty of the filter, the parent project may be linked to another one
		$authorizedprojects = array_flip(explode(',', ($socid > 0 ? $object->getProjectsAuthorizedForUser($user, 0, 1, 0) : $projectsListId)));
	}
}

while ($i < $imaxinloop) {
	$obj = (empty($arrayofobj[$i]) ? null : $arrayofobj[$i]);
	if (empty($obj)) {
		break; // Should not happen
	}

	// Thirdparty
	$companystatic->id = $obj->socid;
	$companystatic->name = $obj->name;
	$companystatic->name_alias = $obj->alias;
	$companystatic->client = $obj->client;
	$companystatic->code_client = $obj->code_client;
	$companystatic->code_fournisseur = $obj->code_fournisseur;
	$companystatic->email = $obj->email;
	$companystatic->phone = $obj->phone;
	$companystatic->address = $obj->address;
	$companystatic->zip = $obj->zip;
	$companystatic->town = $obj->town;
	$companystatic->country_code = $obj->country_code;

	// Project
	$object->id = $obj->id;
	$object->ref = $obj->ref;
	$object->title = $obj->title;
	$object->fk_project = $obj->fk_project;
	$object->fk_opp_status = $obj->fk_opp_status;
	$object->user_author_id = $obj->fk_user_creat;
	$object->date_creation = $db->jdate($obj->date_creation);
	$object->date_start = $db->jdate($obj->date_start);
	$object->date_end = $db->jdate($obj->date_end);
	$object->status = $obj->status;
	$object->public = $obj->public;
	$object->opp_percent = $obj->opp_percent;
	$object->opp_status = $obj->fk_opp_status;
	$object->opp_status_code = $obj->opp_status_code;
	$object->opp_amount = !empty($obj->opp_amount) ? $obj->opp_amount : "";
	$object->opp_weighted_amount = $obj->opp_weighted_amount;
	$object->budget_amount = $obj->budget_amount;
	$object->usage_opportunity = $obj->usage_opportunity;
	$object->usage_task = $obj->usage_task;
	$object->usage_bill_time = $obj->usage_bill_time;
	$object->usage_organize_event = $obj->usage_organize_event;
	$object->email_msgid = $obj->email_msgid;
	$object->import_key = $obj->import_key;
	$object->note_public = (isset($obj->note_public) ? $obj->note_public : '');	// Notes are not always loaded by the request
	$object->note_private = (isset($obj->note_private) ? $obj->note_private : '');
	$object->thirdparty = $companystatic;

	//$userAccess = $object->restrictedProjectArea($user); // disabled, permission on project must be done by the select

	$stringassignedusers = '';

	if (!empty($arrayfields['c.assigned']['checked'])) {
		$ifisrt = 1;
		foreach ($assignedcontactsbysource as $source => $contactsbyproject) {
			$tab = (empty($contactsbyproject[$object->id]) ? array() : $contactsbyproject[$object->id]);
			$numcontact = count($tab);
			if (!empty($numcontact)) {
				foreach ($tab as $contactproject) {
					//var_dump($contacttask);
					// Objects are filled with data loaded before the loop, so no fetch is done
					if ($source == 'internal') {
						$assigneduserstatic->id = $contactproject['id'];
						$assigneduserstatic->socid = $contactproject['socid'];
						$assigneduserstatic->entity = $contactproject['entity'];
						$assigneduserstatic->login = $contactproject['login'];
						$assigneduserstatic->civility_code = $contactproject['civility'];
						$assigneduserstatic->lastname = $contactproject['lastname'];
						$assigneduserstatic->firstname = $contactproject['firstname'];
						$assigneduserstatic->email = $contactproject['email'];
						$assigneduserstatic->photo = $contactproject['photo'];
						$assigneduserstatic->gender = $contactproject['gender'];
						$assigneduserstatic->status = $contactproject['statuscontact'];
						$assigneduserstatic->job = $contactproject['job'];
						$assigneduserstatic->office_phone = $contactproject['phone'];
						$assigneduserstatic->office_fax = $contactproject['office_fax'];
						$assigneduserstatic->user_mobile = $contactproject['phone_mobile'];
						$stringassignedusers .= $assigneduserstatic->getNomUrl(-2, '', 0, 0, 24, 1, '', 'valignmiddle'.($ifisrt ? '' : ' notfirst'));
					} else {
						$assignedcontactstatic->id = $contactproject['id'];
						$assignedcontactstatic->socid = $contactproject['socid'];
						$assignedcontactstatic->entity = $contactproject['entity'];
						$assignedcontactstatic->civility_code = $contactproject['civility'];
						$assignedcontactstatic->lastname = $contactproject['lastname'];
						$assignedcontactstatic->firstname = $contactproject['firstname'];
						$assignedcontactstatic->email = $contactproject['email'];
						$assignedcontactstatic->photo = $contactproject['photo'];
						$assignedcontactstatic->status = $contactproject['statuscontact'];
						$assignedcontactstatic->poste = $contactproject['job'];
						$assignedcontactstatic->phone_pro = $contactproject['phone'];
						$assignedcontactstatic->phone_perso = $contactproject['phone_perso'];
						$assignedcontactstatic->phone_mobile = $contactproject['phone_mobile'];
						$stringassignedusers .= $assignedcontactstatic->getNomUrl(-2, '', 0, '', -1, 0, 'valignmiddle'.($ifisrt ? '' : ' notfirst'));
					}
					$ifisrt = 0;
				}
			}
		}
	}

	if ($mode == 'kanban' || $mode == 'kanbangroupby') {
		if ($i == 0) {
			print '<tr class="trkanban'.(empty($groupby) ? '' : ' trkanbangroupby').'"><td colspan="'.$savnbfield.'">';
		}

		$groupbyvalue = 'unset';
		$groupbyfield = 'unsetfield';
		//var_dump($groupbyvalues);

		if (!empty($groupby)) {
			$groupbyfield = preg_replace('/^[a-z]+\./', '', $groupby);
			// $groupbyold will be the value after the first pass to find break on the next pass.
			//var_dump("groupby=$groupby groupbyvalue=$groupbyvalue groupbyfield=$groupbyfield");

			if (is_null($groupbyold)) {
				print '<div class="box-flex-container-columns kanban">';	// Start div for all kanban columns
			}
			// Start kanban column
			if (is_null($obj->$groupbyfield)) {
				$groupbyvalue = 'undefined';
				// We found a null value, we add an undefined value in dictionary of values $groupbyvalues
				$groupbyvalues[0] = array('id' => '0', 'label' => 'Undefined');
			} else {
				$groupbyvalue = $obj->$groupbyfield;
			}

			if ($groupbyold !== $groupbyvalue) {	// We found a break on a new column
				if (!is_null($groupbyold)) {
					print '</div>';	// We need a new kanban column - end box-flex-container
				}

				$indexofgroupbyvalue = null;

				// We show column that we must show before the first current record
				//var_dump("groupbyold=".$groupbyold.", current record to show has group value groupbyvalue=".$groupbyvalue);
				foreach ($groupbyvalues as $tmpcursor => $tmpgroupbyvalue) {	// $tmpcursor is a i index like 0, 1, 2, ...
					// Is $tmpcursor a key before, equal or after the $groupbyvalue into the $groupbyvalues
					foreach ($groupbyvalues as $tmpcursor2 => $tmpgroupbyvalue2) {
						if ($tmpgroupbyvalue2['id'] == $groupbyvalue) {	// We found the index of $groupbyvalue
							$indexofgroupbyvalue = $tmpcursor2;
							break;
						}
					}
					//var_dump('indexofgroupbyvalue='.$indexofgroupbyvalue);

					if (!is_null($groupbyold)) {
						$indexofgroupbyold = null;
						foreach ($groupbyvalues as $tmpcursor2 => $tmpgroupbyvalue2) {
							if ($tmpgroupbyvalue2['id'] == $groupbyold) {	// We found the index of $groupbyold
								$indexofgroupbyold = $tmpcursor2;
								break;
							}
						}
						//var_dump('indexofgroupbyold='.$indexofgroupbyold);

						if ($tmpcursor <= $indexofgroupbyold) {
							continue;
						}
					}
					if ($tmpcursor >= $indexofgroupbyvalue) {	// We reach the column to show, so we stop
						continue;
					}

					// We found a possible column with no value, we output the empty column
					print '<!-- empty column before column of fetched value --><div class="box-flex-container-column kanban column';
					if (array_key_exists($tmpcursor, $groupofcollpasedvalues)) {
						print ' kanbancollapsed';
					}
					print '" data-groupbyid="'.preg_replace('/[^a-z0-9]/', '', $tmpgroupbyvalue['id']).'" data-groupbyfield="'.$groupbyfield.'">';
					print '<div class="kanbanlabel">'.$langs->trans($tmpgroupbyvalue['label']).'</div>';
					print '</div>';	// Start and end the new column
				}

				print '<!-- start column for value --><div class="box-flex-container-column kanban column" data-groupbyid="'.preg_replace('/[^a-z0-9]/i', '', $groupbyvalue).'" data-groupbyfield="'.$groupbyfield.'">';	// Start new column
				print '<div class="kanbanlabel">'.$langs->trans((is_null($indexofgroupbyvalue) || empty($groupbyvalues[$indexofgroupbyvalue]['label'])) ? 'Undefined' : $groupbyvalues[$indexofgroupbyvalue]['label']).'</div>';
			}
			$groupbyold = $groupbyvalue;
		} elseif ($i == 0) {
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
		$arrayofdata = array('assignedusers' => $stringassignedusers, 'thirdparty' => $companystatic, 'selected' => $selected, 'mode' => $mode);

		print $object->getKanbanView('', $arrayofdata, ($groupby ? 'small' : ''));

		// if no more elements to show
		if ($i == ($imaxinloop - 1)) {
			// Close kanban column
			if (!empty($groupby)) {
				print '</div>';	// end box-flex-container

				// We show column that we must show after the last current record
				//var_dump("groupbyold=".$groupbyold.", current record to show has group value groupbyvalue=".$groupbyvalue);
				foreach ($groupbyvalues as $tmpcursor => $tmpgroupbyvalue) {
					// Is $tmpcursor a key before, equal or after the $groupbyvalue into the $groupbyvalues
					$indexofgroupbyvalue = null;
					foreach ($groupbyvalues as $tmpcursor2 => $tmpgroupbyvalue2) {
						if ($tmpgroupbyvalue2['id'] == $groupbyvalue) {	// We found the index of $groupbyvalue
							$indexofgroupbyvalue = $tmpcursor2;
							break;
						}
					}
					//var_dump('indexofgroupbyvalue='.$indexofgroupbyvalue);

					if (!is_null($groupbyold)) {
						$indexofgroupbyold = null;
						foreach ($groupbyvalues as $tmpcursor2 => $tmpgroupbyvalue2) {
							if ($tmpgroupbyvalue2['id'] == $groupbyold) {	// We found the index of $groupbyold
								$indexofgroupbyold = $tmpcursor2;
								break;
							}
						}
						//var_dump('indexofgroupbyold='.$indexofgroupbyold);
					}

					//var_dump("tmpcursor=".$tmpcursor." groupbyold=".$groupbyold." groupbyvalue=".$groupbyvalue);
					if ($tmpcursor <= $indexofgroupbyvalue) {
						continue;
					}
					// We found a possible column with no value, we output the empty column
					print '<!-- empty column after column of fetched value --><div class="box-flex-container-column kanban column';
					if (array_key_exists($tmpcursor, $groupofcollpasedvalues)) {
						print ' kanbancollapsed';
					}
					print '" data-groupbyid="'.preg_replace('/[^a-z0-9]/', '', $tmpgroupbyvalue['id']).'" data-groupbyfield="'.$groupbyfield.'">';
					print '<div class="kanbanlabel">'.$langs->trans(empty($tmpgroupbyvalue['label']) ? 'Undefined' : $tmpgroupbyvalue['label']).'</div>';
					print '</div>';	// Start and end the new column
				}
				print '</div>';	// end box-flex-container-columns
			} else {
				print '</div>';	// end box-flex-container
			}

			print '</td></tr>';
		}
	} else {
		// Author
		$userstatic->id = $obj->fk_user_creat;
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

		// Show here line of result
		$j = 0;
		print '<tr data-rowid="'.$object->id.'" class="oddeven row-with-select '.((getDolGlobalInt('MAIN_FINISHED_LINES_OPACITY') == 1 && $object->status > 1) ? 'opacitymedium' : '').'">';
		// Action column
		if ($conf->main_checkbox_left_column) {
			print '<td class="nowrap center">';
			if ($massactionbutton || $massaction) {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
				$selected = 0;
				if (in_array($object->id, $arrayofselected)) {
					$selected = 1;
				}
				print '<input id="cb'.$object->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$object->id.'"'.($selected ? ' checked="checked"' : '').'>';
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
				// Project ID
				case 'p.rowid':
					print '<td class="center nowraponall">';
					print $object->id;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Project ref url
				case 'p.ref':
					// When the label column is not displayed, we show the label under the ref
					$showlabelunderref = (empty($arrayfields['p.title']['checked']) && (string) $obj->title !== '');
					print '<td class="nowraponall tdoverflowmax200'.($showlabelunderref ? ' tdlineheightsmall' : '').'">';
					print $object->getNomUrl(1, (!empty(GETPOSTINT('search_usage_event_organization')) ? 'eventorganization' : ''), 0, '', ' - ', 0, -1, '', '', 1);
					if ($object->hasDelay()) {
						print img_warning($langs->trans('Late'));
					}
					if ($showlabelunderref) {
						print '<div class="tdoverflowmax200 lineheightsmall" title="'.dolPrintHTMLForAttribute($obj->title).'"><span class="spantitle">'.dolPrintHTML($obj->title).'</span></div>';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Project title
				case 'p.title':
					print '<td class="" title="'.dolPrintHTMLForAttribute($obj->title).'">';
					print '<div class="twolinesmax-normallineheight minwidth200onall">';
					print '<span class="spantitle">';
					print dolPrintHTML($obj->title);
					print '</span>';
					print '</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Parent Project
				case 'p.fk_project':
					print '<td class="nowraponall">';
					if ($object->fk_project) {
						// The parent project is loaded by the main request (join on pa)
						if (!is_null($obj->parent_ref)) {
							if ($userhasrightreadallprojects) {
								$accessallowed = isset($entitiesforproject[$obj->parent_entity]);
							} else {
								$accessallowed = isset($authorizedprojects[$object->fk_project]);
							}
							if ($accessallowed) {
								$parentprojectstatic->id = $object->fk_project;
								$parentprojectstatic->ref = $obj->parent_ref;
								$parentprojectstatic->title = $obj->parent_title;
								$parentprojectstatic->entity = $obj->parent_entity;
								$parentprojectstatic->public = $obj->parent_public;
								$parentprojectstatic->status = $obj->parent_status;
								$parentprojectstatic->date_start = $db->jdate($obj->parent_date_start);
								$parentprojectstatic->date_end = $db->jdate($obj->parent_date_end);
								print $parentprojectstatic->getNomUrl(-1);
							} else {
								$parent_url = DOL_URL_ROOT.'/projet/card.php?id='.$object->fk_project;
								print '<a href="'.$parent_url.'">';
								print img_picto('', 'warning', 'class="pictofixedwidth error"');
								print '<del title="You do not have access to see parent project">ACCESS DENIED!</del>';
								print img_picto('', 'warning', 'class="pictofixedwidth error"');
								print '</a>';
							}
						} else {
							print((int) $object->fk_project);
						}
					}

					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Company
				case 's.nom':
					print '<td class="tdoverflowmax125">';
					if ($obj->socid) {
						print $companystatic->getNomUrl(1, '', 0, 0, -1, empty($arrayfields['s.name_alias']['checked']) ? 0 : 1);
					} else {
						print '&nbsp;';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Alias
				case 's.name_alias':
					print '<td class="tdoverflowmax100">';
					if ($obj->socid) {
						print '<span class="spantitle">';
						print $companystatic->name_alias;
						print '</span>';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Ref customer
				case 's.code_client':
					print '<td class="tdoverflowmax100">';
					if ($obj->socid) {
						print $companystatic->code_client;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Ref supplier
				case 's.code_fournisseur':
					print '<td class="tdoverflowmax100">';
					if ($obj->socid) {
						print $companystatic->code_fournisseur;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Country code
				case 'co.country_code':
					print '<td class="tdoverflowmax125 center">';
					if ($showcountrylabelinlist) {
						print dolPrintHTML($obj->country_code);
					} elseif (!empty($obj->country_code)) {
						print picto_from_langcode($obj->country_code, 'title="'.dolPrintHTMLForAttribute($langs->trans("Country".$obj->country_code)).'"', 1);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Sales Representatives
				case 'commercial':
					print '<td class="tdoverflowmax150">';
					if ($obj->socid) {
						$companystatic->id = $obj->socid;
						$companystatic->name = $obj->name;
						// Sales representatives were loaded before the loop for all thirdparties of the page
						$listsalesrepresentatives = (empty($salesrepresentativesbysoc[$obj->socid]) ? array() : $salesrepresentativesbysoc[$obj->socid]);
						$nbofsalesrepresentative = count($listsalesrepresentatives);
						if ($nbofsalesrepresentative > $PROJECT_MAX_SALES_TO_SHOW_IN_LIST) {
							// We print only number
							print $nbofsalesrepresentative;
						} elseif ($nbofsalesrepresentative > 0) {
							// Use a dedicated object, $userstatic contains the author of the project shown in another column
							$j = 0;
							foreach ($listsalesrepresentatives as $salesrep) {
								$salesrepstatic->id = $salesrep['id'];
								$salesrepstatic->lastname = $salesrep['lastname'];
								$salesrepstatic->firstname = $salesrep['firstname'];
								$salesrepstatic->email = $salesrep['email'];
								$salesrepstatic->status = $salesrep['statut'];
								$salesrepstatic->entity = $salesrep['entity'];
								$salesrepstatic->photo = $salesrep['photo'];
								$salesrepstatic->login = $salesrep['login'];
								$salesrepstatic->office_phone = $salesrep['office_phone'];
								$salesrepstatic->office_fax = $salesrep['office_fax'];
								$salesrepstatic->user_mobile = $salesrep['user_mobile'];
								$salesrepstatic->job = $salesrep['job'];
								$salesrepstatic->gender = $salesrep['gender'];
								print ($nbofsalesrepresentative < 2) ? $salesrepstatic->getNomUrl(-1, '', 0, 0, 12) : $salesrepstatic->getNomUrl(-2);
								$j++;
								if ($j < $nbofsalesrepresentative) {
									print ' ';
								}
							}
						}
						//else print $langs->trans("NoSalesRepresentativeAffected");
					} else {
						print '&nbsp;';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Date start project
				case 'p.dateo':
					print '<td class="center">';
					print dol_print_date($db->jdate($obj->date_start), 'day');
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Date end project
				case 'p.datee':
					print '<td class="center">';
					print dol_print_date($db->jdate($obj->date_end), 'day');
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Visibility
				case 'p.public':
					print '<td class="center">';
					if ($obj->public) {
						print img_picto($langs->trans('SharedProject'), 'world', 'class="paddingrightonly"');
						//print $langs->trans('SharedProject');
					} else {
						print img_picto($langs->trans('PrivateProject'), 'private', 'class="paddingrightonly"');
						//print $langs->trans('PrivateProject');
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Assigned contacts of project
				case 'c.assigned':
					print '<td class="center nowraponall tdoverflowmax150">';
					print $stringassignedusers;
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Opp Status
				case 'p.fk_opp_status':
					$s = '';
					if ($obj->opp_status_code) {
						$s = $langs->trans("OppStatus".$obj->opp_status_code);
						if (empty($arrayfields['p.opp_percent']['checked']) && $obj->opp_percent) {
							$s .= ' ('.dol_escape_htmltag(price2num($obj->opp_percent, 1)).'%)';
						}
					}
					print '<td class="center tdoverflowmax150" title="'.dolPrintHTMLForAttribute($s).'">';
					if ($s) {
						print '<span class="badge badge-oppstatus">';
						print dolPrintHTML($s);
						print '</span>';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Opp Amount
				case 'p.opp_amount':
					print '<td class="right">';
					//if ($obj->opp_status_code)
					if (isset($obj->opp_amount) && strcmp($obj->opp_amount, '')) {
						print '<span class="amount">'.price($obj->opp_amount, 1, $langs, 1, -1, -1, '').'</span>';
						if (!isset($totalarray['val']['p.opp_amount'])) {
							$totalarray['val']['p.opp_amount'] = $obj->opp_amount;
						} else {
							$totalarray['val']['p.opp_amount'] += $obj->opp_amount;
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					if (!$i) {
						$totalarray['pos'][$totalarray['nbfield']] = 'p.opp_amount';
					}
					break;
				// Opp percent
				case 'p.opp_percent':
					print '<td class="right">';
					if ($obj->opp_percent) {
						print price($obj->opp_percent, 1, $langs, 1, 0).'%';
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Opp weighted amount
				case 'opp_weighted_amount':
					if (!isset($totalarray['val']['opp_weighted_amount'])) {
						$totalarray['val']['opp_weighted_amount'] = 0;
					}
					print '<td align="right">';
					if ($obj->opp_weighted_amount) {
						print '<span class="amount">'.price($obj->opp_weighted_amount, 1, $langs, 1, -1, -1, '').'</span>';
						$totalarray['val']['opp_weighted_amount'] += $obj->opp_weighted_amount;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
						$totalarray['pos'][$totalarray['nbfield']] = 'opp_weighted_amount';
					}
					break;
				// Budget
				case 'p.budget_amount':
					print '<td class="right">';
					if ($obj->budget_amount != '') {
						print '<span class="amount">'.price($obj->budget_amount, 1, $langs, 1, -1, -1).'</span>';
						if (!isset($totalarray['val']['p.budget_amount'])) {
							$totalarray['val']['p.budget_amount'] = $obj->budget_amount;
						} else {
							$totalarray['val']['p.budget_amount'] += $obj->budget_amount;
						}
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
						$totalarray['pos'][$totalarray['nbfield']] = 'p.budget_amount';
					}
					break;
				// Usage opportunity
				case 'p.usage_opportunity':
					print '<td class="center">';
					if ($obj->usage_opportunity) {
						print yn($obj->usage_opportunity, 4);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Usage task
				case 'p.usage_task':
					print '<td class="center">';
					if ($obj->usage_task) {
						print yn($obj->usage_task, 4);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Usage bill time
				case 'p.usage_bill_time':
					print '<td class="center">';
					if ($obj->usage_bill_time) {
						print yn($obj->usage_bill_time, 4);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Usage event organization
				case 'p.usage_organize_event':
					print '<td class="center">';
					if ($obj->usage_organize_event) {
						print yn($obj->usage_organize_event, 4);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Allow unknown people to suggest conferences
				case 'p.accept_conference_suggestions':
					print '<td class="center">';
					if ($obj->accept_conference_suggestions) {
						print yn($obj->accept_conference_suggestions);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Allow unknown people to suggest booth
				case 'p.accept_booth_suggestions':
					print '<td class="">';
					if ($obj->accept_booth_suggestions) {
						print yn($obj->accept_booth_suggestions);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Price of registration
				case 'p.price_registration':
					print '<td class="right">';
					if ($obj->price_registration != '') {
						print '<span class="amount">'.price($obj->price_registration, 1, $langs, 1, -1, -1).'</span>';
						$totalarray['val']['p.price_registration'] += $obj->price_registration;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					if (!$i) {
						$totalarray['pos'][$totalarray['nbfield']] = 'p.price_registration';
					}
					break;
				// Price of booth
				case 'p.price_booth':
					print '<td class="right">';
					if ($obj->price_booth != '') {
						print '<span class="amount">'.price($obj->price_booth, 1, $langs, 1, -1, -1).'</span>';
						$totalarray['val']['p.price_booth'] += $obj->price_booth;
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					if (!$i) {
						$totalarray['pos'][$totalarray['nbfield']] = 'p.price_booth';
					}
					break;
				// Author
				case 'u.login':
					print '<td class="center tdoverflowmax150">';
					if ($userstatic->id) {
						print $userstatic->getNomUrl(-1);
					}
					print "</td>\n";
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
				// Email MsgID
				case 'p.email_msgid':
					print '<td class="tdoverflowmax125" title="'.dol_escape_htmltag($obj->email_msgid).'">';
					print dol_escape_htmltag($obj->email_msgid);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Import key
				case 'p.import_key':
					print '<td class="right">'.dol_escape_htmltag($obj->import_key).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Status
				case 'p.fk_statut':
					print '<td class="center">'.$object->getLibStatut(5).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
			}
		}
		// Fields from hook
		$parameters = array('arrayfields' => $arrayfields, 'object' => $object, 'obj' => $obj, 'i' => $i, 'totalarray' => &$totalarray);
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
				print '<input id="cb'.$object->id.'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.$object->id.'"'.($selected ? ' checked="checked"' : '').'>';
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

// Show total line
include DOL_DOCUMENT_ROOT.'/core/tpl/list_print_total.tpl.php';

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

$parameters = array('arrayfields' => $arrayfields, 'sql' => $sql);
$reshook = $hookmanager->executeHooks('printFieldListFooter', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;

print '</table>'."\n";
print '</div>'."\n";

print '</form>'."\n";

if (in_array('builddoc', array_keys($arrayofmassactions)) && ($nbtotalofrecords === '' || $nbtotalofrecords)) {
	$hidegeneratedfilelistifempty = 1;
	if ($massaction == 'builddoc' || $action == 'remove_file' || $show_files) {
		$hidegeneratedfilelistifempty = 0;
	}

	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
	$formfile = new FormFile($db);

	// Show list of available documents
	$urlsource = $_SERVER['PHP_SELF'].'?sortfield='.$sortfield.'&sortorder='.$sortorder;
	$urlsource .= str_replace('&amp;', '&', $param);

	$filedir = $diroutputmassaction;
	$genallowed = $permissiontoread;
	$delallowed = $permissiontoadd;

	print $formfile->showdocuments('massfilesarea_'.$object->module, '', $filedir, $urlsource, 0, $delallowed, '', 1, 1, 0, 48, 1, $param, $title, '', '', '', null, $hidegeneratedfilelistifempty);
}

// End of page
llxFooter();
$db->close();
