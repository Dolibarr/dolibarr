<?php
/* Copyright (C) 2001-2004	Rodolphe Quiedeville		<rodolphe@quiedeville.org>
 * Copyright (C) 2003		Eric Seigne					<erics@rycks.com>
 * Copyright (C) 2004-2012	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012	Regis Houssin				<regis.houssin@inodbox.com>
 * Copyright (C) 2013-2015	Raphaël Doursenaud			<rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2013		Cédric Salvador				<csalvador@gpcsolutions.fr>
 * Copyright (C) 2013-2026	Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2015		Jean-François Ferry			<jfefe@aternatik.fr>
 * Copyright (C) 2018		Nicolas ZABOURI				<info@inovea-conseil.com>
 * Copyright (C) 2018		Juanjo Menent				<jmenent@2byte.es>
 * Copyright (C) 2019-2025  Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2019		Josep Lluís Amador			<joseplluis@lliuretic.cat>
 * Copyright (C) 2020		Open-Dsi					<support@open-dsi.fr>
 * Copyright (C) 2024-2025	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024		Benjamin Falière			<benjamin.faliere@altairis.fr>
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
 *	    \file       htdocs/contact/list.php
 *      \ingroup    societe
 *		\brief      Page to list all contacts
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
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/phone.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';

// Load translation files required by the page
$langs->loadLangs(array("companies", "categories", "suppliers", "other"));

$socialnetworks = getArrayOfSocialNetworks();

// Get parameters
$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$show_files = GETPOSTINT('show_files');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'contactlist';
$optioncss = GETPOST('optioncss', 'alpha');
if ($contextpage == 'poslist') {
	$optioncss = 'print';
}
$mode = GETPOST('mode', 'alpha');

// Security check
$id = GETPOSTINT('id');
$contactid = GETPOSTINT('id');
$ref = ''; // There is no ref for contacts

// Search fields
$search_all = trim(GETPOST('search_all', 'alphanohtml'));
$search_cti = preg_replace('/^0+/', '', preg_replace('/[^0-9]/', '', GETPOST('search_cti', 'alphanohtml'))); // Phone number without any special chars
$search_phone = GETPOST("search_phone", 'alpha');

$search_id = trim(GETPOST("search_id", 'alpha'));	// Can contains a numeric test like ">10" or "!= 34"
$search_ref_ext = GETPOST("search_ref_ext", "alpha");
$search_firstlast_only = GETPOST("search_firstlast_only", 'alpha');
$search_lastname = GETPOST("search_lastname", 'alpha');
$search_firstname = GETPOST("search_firstname", 'alpha');
$search_societe = GETPOST("search_societe", 'alpha');
$search_societe_alias = GETPOST("search_societe_alias", 'alpha');
$search_poste = GETPOST("search_poste", 'alpha');
$search_phone_perso = GETPOST("search_phone_perso", 'alpha');
$search_phone_pro = GETPOST("search_phone_pro", 'alpha');
$search_phone_mobile = GETPOST("search_phone_mobile", 'alpha');
$search_fax = GETPOST("search_fax", 'alpha');
$search_email = GETPOST("search_email", 'alpha');
if (isModEnabled('mailing')) {
	$search_no_email = GETPOSTISSET("search_no_email") ? GETPOSTINT("search_no_email") : -1;
} else {
	$search_no_email = -1;
}

$search_ = array();

if (isModEnabled('socialnetworks')) {
	foreach ($socialnetworks as $key => $value) {
		if ($value['active']) {
			$search_[$key] = GETPOST("search_".$key, 'alpha');
		}
	}
}
$search_priv = GETPOST("search_priv", 'alpha');
$search_sale = GETPOST('search_sale', 'intcomma');
$search_categ = GETPOST("search_categ", 'intcomma');
$search_categ_thirdparty = GETPOST("search_categ_thirdparty", 'intcomma');
$search_categ_supplier = GETPOST("search_categ_supplier", 'intcomma');
$search_status = GETPOST("search_status", "intcomma");
$search_type = GETPOST('search_type', 'alpha');
$search_address = GETPOST('search_address', 'alpha');
$search_zip = GETPOST('search_zip', 'alpha');
$search_town = GETPOST('search_town', 'alpha');
$search_state = trim(GETPOST("search_state", 'alpha'));
$search_region = trim(GETPOST("search_region", 'alpha'));
$search_import_key = GETPOST("search_import_key", 'alpha');
$search_country = GETPOST("search_country", 'aZ09');
$search_roles = GETPOST("search_roles", 'array');
$search_level = GETPOST("search_level", 'array');
$search_stcomm = GETPOST('search_stcomm', 'intcomma');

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

$search_birthday_start = dol_mktime(0, 0, 0, GETPOSTINT('search_birthday_startmonth'), GETPOSTINT('search_birthday_startday'), GETPOSTINT('search_birthday_startyear'));
$search_birthday_end = dol_mktime(23, 59, 59, GETPOSTINT('search_birthday_endmonth'), GETPOSTINT('search_birthday_endday'), GETPOSTINT('search_birthday_endyear'));
$search_note_public = GETPOST('search_note_public', 'alphanohtml');
$search_note_private = GETPOST('search_note_private', 'alphanohtml');

if ($search_status === '') {
	$search_status = 1; // always display active customer first
}
if ($search_no_email === '') {
	$search_no_email = -1;
}

$optioncss = GETPOST('optioncss', 'alpha');

$place = GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : '0'; // $place is string id of table for Bar or Restaurant

$type = GETPOST("type", 'aZ');
$view = GETPOST("view", 'alpha');

$userid = GETPOSTINT('userid');
$begin = GETPOST('begin', 'alpha');

// Load variable for pagination
$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT("page");
if (!$sortorder) {
	$sortorder = "ASC";
}
if (!$sortfield) {
	$sortfield = "p.lastname";
}
if (empty($page) || $page < 0 || GETPOST('button_search', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	// If $page is not defined, or '' or -1 or if we click on clear filters
	$page = 0;
}
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;


$title = (getDolGlobalString('SOCIETE_ADDRESSES_MANAGEMENT') ? $langs->trans("Contacts") : $langs->trans("ContactsAddresses"));
if ($type == "p") {
	if (empty($contextpage) || $contextpage == 'contactlist') {
		$contextpage = 'contactprospectlist';
	}
	$title .= '  ('.$langs->trans("ThirdPartyProspects").')';
}
if ($type == "c") {
	if (empty($contextpage) || $contextpage == 'contactlist') {
		$contextpage = 'contactcustomerlist';
	}
	$title .= '  ('.$langs->trans("ThirdPartyCustomers").')';
} elseif ($type == "f") {
	if (empty($contextpage) || $contextpage == 'contactlist') {
		$contextpage = 'contactsupplierlist';
	}
	$title .= ' ('.$langs->trans("ThirdPartySuppliers").')';
} elseif ($type == "o") {
	if (empty($contextpage) || $contextpage == 'contactlist') {
		$contextpage = 'contactotherlist';
	}
	$title .= ' ('.$langs->trans("OthersNotLinkedToThirdParty").')';
}

// Initialize a technical object
$object = new Contact($db);
$extrafields = new ExtraFields($db);
$hookmanager->initHooks(array($contextpage));

if ($user->socid > 0) {
	$socid = $user->socid;
}
$result = restrictedArea($user, 'contact', $contactid, '');

// fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

// List of fields to search into when doing a "search in all"
$fieldstosearchall = array();
foreach ($object->fields as $key => $val) {
	// don't allow search in private notes for external users when doing "search in all"
	if (!empty($user->socid) && $key == "note_private") {
		continue;
	}

	if (empty($val['searchall'])) {
		continue;
	}

	$fieldstosearchall['p.'.$key] = $val['label'];
}

// Add none object fields for "search in all"
if (!getDolGlobalString('SOCIETE_DISABLE_CONTACTS')) {
	$fieldstosearchall['s.nom'] = "ThirdParty";
	$fieldstosearchall['s.name_alias'] = "AliasNames";
}

$parameters = array('fieldstosearchall' => $fieldstosearchall);
$reshook = $hookmanager->executeHooks('completeFieldsToSearchAll', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook > 0) {
	$fieldstosearchall = empty($hookmanager->resArray['fieldstosearchall']) ? array() : $hookmanager->resArray['fieldstosearchall'];
} elseif ($reshook == 0) {
	$fieldstosearchall = array_merge($fieldstosearchall, empty($hookmanager->resArray['fieldstosearchall']) ? array() : $hookmanager->resArray['fieldstosearchall']);
}

// Definition of array of fields for columns
$arrayfields = array();
foreach ($object->fields as $key => $val) {
	// If $val['visible']==0, then we never show the field
	if (!empty($val['visible'])) {
		$visible = (int) dol_eval((string) $val['visible'], 1);
		$arrayfields['p.'.$key] = array(
			'label' => $val['label'],
			'checked' => (($visible < 0) ? '0' : '1'),
			'enabled' => (string) (int) (abs($visible) != 3 && (bool) dol_eval((string) $val['enabled'], 1)),
			'position' => $val['position'],
			'help' => isset($val['help']) ? $val['help'] : ''
		);
	}
}

// Add none object fields to fields for list
$arrayfields['state.nom'] = array('label' => "State", 'position' => 66, 'checked' => '0');
$arrayfields['region.nom'] = array('label' => "Region", 'position' => 67, 'checked' => '0');
$arrayfields['country.code_iso'] = array('label' => "Country", 'position' => 68, 'checked' => '0');
if (!getDolGlobalString('SOCIETE_DISABLE_CONTACTS')) {
	$arrayfields['s.nom'] = array('label' => "ThirdParty", 'position' => 113, 'checked' => '1');
	$arrayfields['s.name_alias'] = array('label' => "AliasNameShort", 'position' => 114, 'checked' => '0');
}

$arrayfields['unsubscribed'] = array(
		'label' => 'No_Email',
		'checked' => '0',
		'enabled' => (string) (int) (isModEnabled('mailing')),
		'position' => 111);

if (isModEnabled('socialnetworks')) {
	foreach ($socialnetworks as $key => $value) {
		if ($value['active']) {
			$arrayfields['p.'.$key] = array(
				'label' => $value['label'],
				'checked' => '0',
				'position' => 299
			);
		}
	}
}

$arrayfields['p.note_public'] = array('label' => 'NotePublic', 'position' => 350, 'checked' => '-1');
$arrayfields['p.note_private'] = array('label' => 'NotePrivate', 'position' => 351, 'checked' => '-1');


// Extra fields
$extrafieldspositionoffset = 1000;	// To keep extrafields after the hardcoded fields by default
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_array_fields.tpl.php';
// By default, the status is the last column, after the extrafields
if (isset($arrayfields['p.statut'])) {
	$arrayfields['p.statut']['position'] = (int) max(array_column($arrayfields, 'position')) + 1;
}

// Add hook to complete $arrayfields
$parameters = array('arrayfields' => &$arrayfields);
$reshook = $hookmanager->executeHooks('completeArrayFields', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

// Change position of fields in arrayfield and object
include DOL_DOCUMENT_ROOT.'/core/tpl/arrayfield_object_position_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
//$arrayfields['anotherfield'] = array('type'=>'integer', 'label'=>'AnotherField', 'checked'=>1, 'enabled'=>1, 'position'=>90, 'csslist'=>'right');
$arrayfields = dol_sort_array($arrayfields, 'position');


if (($id > 0 || !empty($ref)) && $action != 'add') {
	$result = $object->fetch($id, $ref);
	if ($result < 0) {
		dol_print_error($db);
	}
}

$permissiontoread = $user->hasRight('societe', 'contact', 'lire');
$permissiontodelete = $user->hasRight('societe', 'contact', 'supprimer');
$permissiontoadd = $user->hasRight('societe', 'contact', 'creer');

if (!$permissiontoread) {
	accessforbidden();
}


/*
 * Actions
 */

if ($action == "change" && $user->hasRight('takepos', 'run')) {	// Change customer for TakePOS
	$idcustomer = GETPOSTINT('idcustomer');
	$idcontact = GETPOSTINT('idcontact');

	// Check if draft invoice already exists, if not create it
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture where ref='(PROV-POS".$_SESSION["takeposterminal"]."-".$place.")' AND entity IN (".getEntity('invoice').")";
	$result = $db->query($sql);
	$num_lines = $db->num_rows($result);
	if ($num_lines == 0) {
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$invoice = new Facture($db);
		$constforthirdpartyid = 'CASHDESK_ID_THIRDPARTY'.$_SESSION["takeposterminal"];
		$invoice->socid = getDolGlobalInt($constforthirdpartyid);
		$invoice->date = dol_now();
		$invoice->module_source = 'takepos';
		$invoice->pos_source = $_SESSION["takeposterminal"];
		$placeid = $invoice->create($user);
		$sql = "UPDATE ".MAIN_DB_PREFIX."facture set ref='(PROV-POS".$_SESSION["takeposterminal"]."-".$place.")' where rowid = ".((int) $placeid);
		$db->query($sql);
	}

	$sql = "UPDATE ".MAIN_DB_PREFIX."facture set fk_soc=".((int) $idcustomer)." where ref='(PROV-POS".$_SESSION["takeposterminal"]."-".$place.")'";
	$resql = $db->query($sql);

	// set contact on invoice
	if (!isset($invoice)) {
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$invoice = new Facture($db);
		$invoice->fetch(0, "(PROV-POS".$_SESSION["takeposterminal"]."-".$place.")");
		$invoice->delete_linked_contact('external', 'BILLING');
	}
	$invoice->add_contact($idcontact, 'BILLING'); ?>
		<script>
		console.log("Reload page invoice.php with place=<?php print $place; ?>");
		parent.$("#poslines").load("invoice.php?place=<?php print $place; ?>", function() {
			//parent.$("#poslines").scrollTop(parent.$("#poslines")[0].scrollHeight);
			<?php if (!$resql) { ?>
				alert('Error failed to update customer on draft invoice.');
			<?php } ?>
			parent.$("#idcustomer").val(<?php echo $idcustomer; ?>);
			parent.$.colorbox.close(); /* Close the popup */
		});
		</script>
	<?php
	exit;
}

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

if (empty($reshook)) {
	// Selection of new fields
	include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

	// Purge search criteria
	if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {	// All tests are required to be compatible with all browsers
		$search_all = "";
		$search_id = '';
		$search_ref_ext = '';
		$search_firstlast_only = "";
		$search_lastname = "";
		$search_firstname = "";
		$search_societe = "";
		$search_societe_alias = "";
		$search_town = "";
		$search_address = "";
		$search_zip = "";
		$search_state = "";
		$search_region = "";
		$search_country = "";
		$search_poste = "";
		$search_phone = "";
		$search_phone_perso = "";
		$search_phone_pro = "";
		$search_phone_mobile = "";
		$search_fax = "";
		$search_email = "";
		$search_no_email = -1;
		if (isModEnabled('socialnetworks')) {
			foreach ($socialnetworks as $key => $value) {
				if ($value['active']) {
					$search_[$key] = "";
				}
			}
		}
		$search_priv = "";
		$search_stcomm = '';
		$search_level = '';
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
		$search_status = -1;
		$search_sale = '';
		$search_categ = '';
		$search_categ_thirdparty = '';
		$search_categ_supplier = '';
		$search_import_key = '';
		$toselect = array();
		$search_array_options = array();
		$search_roles = array();
		$search_birthday_start = '';
		$search_birthday_end = '';
		$search_note_public = "";
		$search_note_private = "";
	}

	// Mass actions
	$objectclass = 'Contact';
	$objectlabel = 'Contact';
	$uploaddir = $conf->societe->dir_output;
	include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';

	if ($action == 'setstcomm' && $permissiontoadd) {
		$object = new Contact($db);
		$result = $object->fetch(GETPOSTINT('stcommcontactid'));
		$object->stcomm_id = dol_getIdFromCode($db, GETPOST('stcomm', 'alpha'), 'c_stcommcontact');
		$result = $object->update($object->id, $user);
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		}

		$action = '';
	}
}

if ($search_priv < 0) {
	$search_priv = '';
}

// The user has no rights to see other third-party than their own
if (!$user->hasRight('societe', 'client', 'voir')) {
	$socid = $user->socid;
}


/*
 * View
 */

$form = new Form($db);
$formother = new FormOther($db);
$formcompany = new FormCompany($db);
$contactstatic = new Contact($db);

$title = $langs->trans("ContactsAddresses");
$help_url = 'EN:Module_Third_Parties|FR:Module_Tiers|ES:M&oacute;dulo_Empresas';
$morejs = array();
$morecss = array();

if (getDolGlobalString('THIRDPARTY_ENABLE_PROSPECTION_ON_ALTERNATIVE_ADRESSES')) {
	$contactstatic->loadCacheOfProspStatus();
}

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage); // This also change content of $arrayfields

// Select every potentials, and note each potentials which fit in search parameters
$tab_level = array();
$sql = "SELECT code, label, sortorder";
$sql .= " FROM ".MAIN_DB_PREFIX."c_prospectcontactlevel";
$sql .= " WHERE active > 0";
$sql .= " ORDER BY sortorder";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		// Compute level text
		$level = $langs->trans($obj->code);
		if ($level == $obj->code) {
			$level = $langs->trans($obj->label);
		}
		$tab_level[$obj->code] = $level;
	}
} else {
	dol_print_error($db);
}

// Build and execute select
// --------------------------------------------------------------------
$sql = "SELECT s.rowid as socid, s.nom as name, s.name_alias as alias, s.address as soc_address, s.zip as soc_zip, s.town as soc_town, s.fk_pays as soc_country_id, s.fk_departement as soc_state_id,";
$sql .= " p.rowid, p.ref_ext, p.lastname as lastname, p.statut, p.firstname, p.name_alias, p.address, p.zip, p.town, p.poste, p.email, p.birthday,";
$sql .= " p.socialnetworks, p.photo,";
$sql .= " p.phone as phone_pro, p.phone_mobile, p.phone_perso, p.fax, p.fk_pays, p.fk_departement, p.use_thirdparty_address, p.priv, p.ip, p.datec as date_creation, p.tms as date_modification,";
$sql .= " p.import_key, p.fk_stcommcontact as stcomm_id, p.fk_prospectlevel, p.note_public, p.note_private,";
$sql .= " st.libelle as stcomm, st.picto as stcomm_picto,";
$sql .= " co.label as country, co.code as country_code,";
$sql .= " state.code_departement as state_code, state.nom as state_name,";
$sql .= " sco.label as soc_country, sco.code as soc_country_code, sstate.code_departement as soc_state_code, sstate.nom as soc_state_name,";
$sql .= " region.code_region as region_code, region.nom as region_name";
// Add fields from extrafields
if (!empty($extrafields->attributes[$object->table_element]['label'])) {
	foreach ($extrafields->attributes[$object->table_element]['label'] as $key => $val) {
		$sql .= ($extrafields->attributes[$object->table_element]['type'][$key] != 'separate' ? ", ef.".$key." as options_".$key : '');
	}
}
if (isModEnabled('mailing')) {
	$sql .= ", (SELECT count(*) FROM ".MAIN_DB_PREFIX."mailing_unsubscribe WHERE email = p.email) as unsubscribed";
}

// Add fields from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSelect', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
$sql = preg_replace('/,\s*$/', '', $sql);

$sqlfields = $sql; // $sql fields to remove for count total

$sql .= " FROM ".MAIN_DB_PREFIX."socpeople as p";
if (isset($extrafields->attributes[$object->table_element]['label']) && is_array($extrafields->attributes[$object->table_element]['label']) && count($extrafields->attributes[$object->table_element]['label'])) {
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX.$object->table_element."_extrafields as ef on (p.rowid = ef.fk_object)";
}
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_country as co ON co.rowid = p.fk_pays";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = p.fk_soc";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_country as sco ON sco.rowid = s.fk_pays";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_departements as state on (state.rowid = p.fk_departement)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_departements as sstate on (sstate.rowid = s.fk_departement)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_regions as region on (region.code_region = state.fk_region)";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_stcommcontact as st ON st.id = p.fk_stcommcontact";

// Add fields from hooks - ListFrom
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters, $object, $action);    // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
$sql .= ' WHERE p.entity IN ('.getEntity('contact').')';
if (!empty($userid)) {    // propre au commercial
	$sql .= " AND p.fk_user_creat=".((int) $userid);
}
if ($search_level) {
	$sql .= natural_search("p.fk_prospectlevel", implode(',', $search_level), 3);
}
if ($search_stcomm != '' && $search_stcomm != -2) {
	$sql .= natural_search("p.fk_stcommcontact", $search_stcomm, 2);
}

// Filter to exclude not owned private contacts
if ($search_priv != '0' && $search_priv != '1') {
	$sql .= " AND (p.priv='0' OR (p.priv='1' AND p.fk_user_creat=".((int) $user->id)."))";
} else {
	if ($search_priv == '0') {
		$sql .= " AND p.priv='0'";
	}
	if ($search_priv == '1') {
		$sql .= " AND (p.priv='1' AND p.fk_user_creat=".((int) $user->id).")";
	}
}
// An internal user who cannot see all third parties sees only contacts without third party or contacts of its third parties
if (!$user->hasRight('societe', 'client', 'voir') && empty($socid)) {
	$sql .= " AND (p.fk_soc IS NULL OR EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ".((int) $user->id)."))";
}
// Search on sale representative
if (!empty($search_sale) && $search_sale != '-1') {
	if ($search_sale == -2) {
		$sql .= " AND NOT EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc)";
	} elseif ($search_sale > 0) {
		$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ".((int) $search_sale).")";
	}
}

// Search Contact Categories
$searchCategoryContactList = $search_categ ? array($search_categ) : array();
$searchCategoryContactOperator = 0;
// Search for tag/category ($searchCategoryContactList is an array of ID)
if (!empty($searchCategoryContactList)) {
	$searchCategoryContactSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategoryContactList as $searchCategoryContact) {
		if (intval($searchCategoryContact) == -2) {
			$searchCategoryContactSqlList[] = "NOT EXISTS (SELECT ck.fk_socpeople FROM ".MAIN_DB_PREFIX."categorie_contact as ck WHERE p.rowid = ck.fk_socpeople)";
		} elseif (intval($searchCategoryContact) > 0) {
			if ($searchCategoryContactOperator == 0) {
				$searchCategoryContactSqlList[] = " EXISTS (SELECT ck.fk_socpeople FROM ".MAIN_DB_PREFIX."categorie_contact as ck WHERE p.rowid = ck.fk_socpeople AND ck.fk_categorie = ".((int) $searchCategoryContact).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategoryContact);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategoryContactSqlList[] = " EXISTS (SELECT ck.fk_socpeople FROM ".MAIN_DB_PREFIX."categorie_contact as ck WHERE p.rowid = ck.fk_socpeople AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategoryContactOperator == 1) {
		if (!empty($searchCategoryContactSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategoryContactSqlList).")";
		}
	} else {
		if (!empty($searchCategoryContactSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategoryContactSqlList).")";
		}
	}
}

// Search Customer Categories
$searchCategoryCustomerList = $search_categ_thirdparty ? array($search_categ_thirdparty) : array();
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

// Search Supplier Categories
$searchCategorySupplierList = $search_categ_supplier ? array($search_categ_supplier) : array();
$searchCategorySupplierOperator = 0;
// Search for tag/category ($searchCategorySupplierList is an array of ID)
if (!empty($searchCategorySupplierList)) {
	$searchCategorySupplierSqlList = array();
	$listofcategoryid = '';
	foreach ($searchCategorySupplierList as $searchCategorySupplier) {
		if (intval($searchCategorySupplier) == -2) {
			$searchCategorySupplierSqlList[] = "NOT EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_fournisseur as ck WHERE s.rowid = ck.fk_soc)";
		} elseif (intval($searchCategorySupplier) > 0) {
			if ($searchCategorySupplierOperator == 0) {
				$searchCategorySupplierSqlList[] = " EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_fournisseur as ck WHERE s.rowid = ck.fk_soc AND ck.fk_categorie = ".((int) $searchCategorySupplier).")";
			} else {
				$listofcategoryid .= ($listofcategoryid ? ', ' : '') .((int) $searchCategorySupplier);
			}
		}
	}
	if ($listofcategoryid) {
		$searchCategorySupplierSqlList[] = " EXISTS (SELECT ck.fk_soc FROM ".MAIN_DB_PREFIX."categorie_fournisseur as ck WHERE s.rowid = ck.fk_soc AND ck.fk_categorie IN (".$db->sanitize($listofcategoryid)."))";
	}
	if ($searchCategorySupplierOperator == 1) {
		if (!empty($searchCategorySupplierSqlList)) {
			$sql .= " AND (".implode(' OR ', $searchCategorySupplierSqlList).")";
		}
	} else {
		if (!empty($searchCategorySupplierSqlList)) {
			$sql .= " AND (".implode(' AND ', $searchCategorySupplierSqlList).")";
		}
	}
}

if ($search_all) {
	$sql .= natural_search(array_keys($fieldstosearchall), $search_all);
}
if (strlen($search_phone)) {
	$sql .= dol_natural_search_phone($db, array('p.phone', 'p.phone_perso', 'p.phone_mobile'), $search_phone);
}
if (strlen($search_cti)) {
	$sql .= dol_natural_search_phone($db, array('p.phone', 'p.phone_perso', 'p.phone_mobile'), $search_cti);
}
if (strlen($search_firstlast_only)) {
	$sql .= natural_search(array('p.lastname', 'p.firstname'), $search_firstlast_only);
}

if ($search_id != '') {
	$sql .= natural_search('p.rowid', $search_id, 1);
}
if ($search_ref_ext) {
	$sql .= natural_search('p.ref_ext', $search_ref_ext);
}
if ($search_lastname) {
	if (empty($arrayfields['p.firstname']['checked'])) {
		// Firstname is shown into the lastname column, so search on both
		$sql .= natural_search(array('p.lastname', 'p.firstname'), $search_lastname);
	} else {
		$sql .= natural_search('p.lastname', $search_lastname);
	}
}
if ($search_firstname) {
	$sql .= natural_search('p.firstname', $search_firstname);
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
if ($search_country) {
	$sql .= " AND p.fk_pays IN (".$db->sanitize($search_country).')';
}
if (strlen($search_poste)) {
	$sql .= natural_search('p.poste', $search_poste);
}
if (strlen($search_phone_perso)) {
	$sql .= dol_natural_search_phone($db, 'p.phone_perso', $search_phone_perso);
}
if (strlen($search_phone_pro)) {
	$sql .= dol_natural_search_phone($db, 'p.phone', $search_phone_pro);
}
if (strlen($search_phone_mobile)) {
	$sql .= dol_natural_search_phone($db, 'p.phone_mobile', $search_phone_mobile);
}
if (strlen($search_fax)) {
	$sql .= dol_natural_search_phone($db, 'p.fax', $search_fax);
}
if (isModEnabled('socialnetworks')) {
	foreach ($socialnetworks as $key => $value) {
		if ($value['active'] && strlen($search_[$key])) {
			$searchkeyinjsonformat = preg_replace('/"$/', '', preg_replace('/^"/', '', json_encode($search_[$key])));
			if (in_array($db->type, array('mysql', 'mysqli'))) {
				$sql .= " AND p.socialnetworks REGEXP '".$db->escape("\"".$db->escapeforlike($key)."\":\"[^\"]*".$db->escapeforlike($searchkeyinjsonformat))."'";
			} elseif ($db->type == 'pgsql') {
				$sql .= " AND p.socialnetworks ~ '".$db->escape("\"".$db->escapeforlike($key)."\":\"[^\"]*".$db->escapeforlike($searchkeyinjsonformat))."'";
			} else {
				// Works with all database but not reliable because search only for social network code starting with searched value
				$sql .= " AND p.socialnetworks LIKE '".$db->escape("%\"".$db->escapeforlike($key."\":\"".$searchkeyinjsonformat)."%")."'";
			}
		}
	}
}
//print $sql;

if (strlen($search_email)) {
	$sql .= natural_search('p.email', $search_email);
}
if (strlen($search_address)) {
	$sql .= natural_search("p.address", $search_address);
}
if (strlen($search_zip)) {
	$sql .= natural_search("p.zip", $search_zip);
}
if (strlen($search_town)) {
	$sql .= natural_search("p.town", $search_town);
}
if ($search_state) {
	$sql .= natural_search("state.nom", $search_state);
}
if ($search_region) {
	$sql .= natural_search("region.nom", $search_region);
}
if (count($search_roles) > 0) {
	$sql .= " AND EXISTS (SELECT sc.rowid FROM ".MAIN_DB_PREFIX."societe_contacts as sc WHERE p.rowid = sc.fk_socpeople AND sc.fk_c_type_contact IN (".$db->sanitize(implode(',', $search_roles))."))";
}
if ($search_no_email != -1 && $search_no_email > 0) {
	$sql .= " AND (SELECT count(*) FROM ".MAIN_DB_PREFIX."mailing_unsubscribe WHERE email = p.email) > 0";
}
if ($search_no_email != -1 && $search_no_email == 0) {
	$sql .= " AND (SELECT count(*) FROM ".MAIN_DB_PREFIX."mailing_unsubscribe WHERE email = p.email) = 0 AND p.email IS NOT NULL  AND p.email <> ''";
}
if ($search_note_public != '') {
	$sql .= natural_search('p.note_public', $search_note_public);
}
if ($search_note_private != '') {
	$sql .= natural_search('p.note_private', $search_note_private);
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
if ($search_status != '' && $search_status >= 0) {
	$sql .= " AND p.statut = ".((int) $search_status);
}
if ($search_import_key) {
	$sql .= natural_search("p.import_key", $search_import_key);
}
if ($type == "o") {        // filter on type
	$sql .= " AND p.fk_soc IS NULL";
} elseif ($type == "f") {        // filter on type
	$sql .= " AND s.fournisseur = 1";
} elseif ($type == "c") {        // filter on type
	$sql .= " AND s.client IN (1, 3)";
} elseif ($type == "p") {        // filter on type
	$sql .= " AND s.client IN (2, 3)";
}
if (!empty($socid)) {
	$sql .= " AND s.rowid = ".((int) $socid);
}
if ($search_birthday_start) {
	$sql .= " AND p.birthday >= '".$db->idate($search_birthday_start)."'";
}
if ($search_birthday_end) {
	$sql .= " AND p.birthday <= '".$db->idate($search_birthday_end)."'";
}

// Add where from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_sql.tpl.php';

// Add where from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
//print $sql;

// Add GroupBy from hooks
$parameters = array('fieldstosearchall' => $fieldstosearchall);
$reshook = $hookmanager->executeHooks('printFieldListGroupBy', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
$sql .= $hookmanager->resPrint;
//print $sql;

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
if ($view == "recent") {
	$sql .= $db->order("p.datec", "DESC");
} else {
	$sql .= $db->order($sortfield, $sortorder);
}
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
if ($num == 1 && getDolGlobalString('MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE') && ($search_all != '' || $search_cti != '') && !$page) {
	$obj = $db->fetch_object($resql);
	$id = $obj->rowid;
	header("Location: ".DOL_URL_ROOT.'/contact/card.php?id='.$id);
	exit;
}


// Output page
// --------------------------------------------------------------------

llxHeader('', $title, $help_url, '', 0, 0, $morejs, $morecss, '', 'mod-societe page-contact-list bodyforlist');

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
$param .= '&userid='.urlencode((string) $userid).'&contactname='.urlencode((string) $search_all);
$param .= '&type='.urlencode($type).'&view='.urlencode($view);
if (!empty($search_sale) && $search_sale != '-1') {
	$param .= '&search_sale='.urlencode($search_sale);
}
if (!empty($search_categ) && $search_categ != '-1') {
	$param .= '&search_categ='.urlencode((string) ($search_categ));
}
if (!empty($search_categ_thirdparty) && $search_categ_thirdparty != '-1') {
	$param .= '&search_categ_thirdparty='.urlencode((string) ($search_categ_thirdparty));
}
if (!empty($search_categ_supplier) && $search_categ_supplier != '-1') {
	$param .= '&search_categ_supplier='.urlencode((string) ($search_categ_supplier));
}
if ($search_all != '') {
	$param .= '&search_all='.urlencode($search_all);
}
if ($search_id != '') {
	$param .= "&search_id=".urlencode($search_id);
}
if ($search_ref_ext) {
	$param .= "&search_ref_ext=".urlencode($search_ref_ext);
}
if ($search_lastname != '') {
	$param .= '&search_lastname='.urlencode($search_lastname);
}
if ($search_firstname != '') {
	$param .= '&search_firstname='.urlencode($search_firstname);
}
if ($search_societe != '') {
	$param .= '&search_societe='.urlencode($search_societe);
}
if ($search_societe_alias != '') {
	$param .= '&search_societe_alias='.urlencode($search_societe_alias);
}
if ($search_address != '') {
	$param .= '&search_address='.urlencode($search_address);
}
if ($search_zip != '') {
	$param .= '&search_zip='.urlencode($search_zip);
}
if ($search_town != '') {
	$param .= '&search_town='.urlencode($search_town);
}
if ($search_state != '') {
	$param .= "&search_state=".urlencode($search_state);
}
if ($search_region != '') {
	$param .= "&search_region=".urlencode($search_region);
}
if ($search_country != '') {
	$param .= "&search_country=".urlencode($search_country);
}
if ($search_poste != '') {
	$param .= '&search_poste='.urlencode($search_poste);
}
if ($search_phone_pro != '') {
	$param .= '&search_phone_pro='.urlencode($search_phone_pro);
}
if ($search_phone_perso != '') {
	$param .= '&search_phone_perso='.urlencode($search_phone_perso);
}
if ($search_phone_mobile != '') {
	$param .= '&search_phone_mobile='.urlencode($search_phone_mobile);
}
if ($search_fax != '') {
	$param .= '&search_fax='.urlencode($search_fax);
}
if ($search_email != '') {
	$param .= '&search_email='.urlencode($search_email);
}
if ($search_no_email != '') {
	$param .= '&search_no_email='.urlencode((string) ($search_no_email));
}
if ($search_note_private != '') {
	$param .= '&search_note_private='.urlencode((string) ($search_note_private));
}
if ($search_note_public != '') {
	$param .= '&search_note_public='.urlencode((string) ($search_note_public));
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
if ($search_stcomm != '') {
	$param .= '&search_stcomm='.urlencode((string) ($search_stcomm));
}
if ($search_status != '') {
	$param .= '&search_status='.urlencode((string) ($search_status));
}
if ($search_priv == '0' || $search_priv == '1') {
	$param .= "&search_priv=".urlencode($search_priv);
}
if ($search_stcomm != '') {
	$param .= '&search_stcomm='.urlencode((string) ($search_stcomm));
}
if (is_array($search_level) && count($search_level)) {
	foreach ($search_level as $slevel) {
		$param .= '&search_level[]='.urlencode($slevel);
	}
}
if ($search_import_key != '') {
	$param .= '&search_import_key='.urlencode($search_import_key);
}
if (count($search_roles) > 0) {
	foreach ($search_roles as $search_role) {
		$param .= '&search_roles[]='.urlencode($search_role);
	}
}
if ($search_birthday_start) {
	$param .= '&search_birthday_start='.urlencode(dol_print_date($search_birthday_start, '%d')).'&search_birthday_startmonth='.urlencode(dol_print_date($search_birthday_start, '%m')).'&search_birthday_startyear='.urlencode(dol_print_date($search_birthday_start, '%Y'));
}
if ($search_birthday_end) {
	$param .= '&search_birthday_end='.urlencode(dol_print_date($search_birthday_end, '%d')).'&search_birthday_endmonth='.urlencode(dol_print_date($search_birthday_end, '%m')).'&search_birthday_endyear='.urlencode(dol_print_date($search_birthday_end, '%Y'));
}
// Add $param from extra fields
include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_list_search_param.tpl.php';

// Add $param from hooks
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSearchParam', $parameters, $object, $action);	// Note that $action and $object may have been modified by hook
$param .= $hookmanager->resPrint;

// List of mass actions available
$arrayofmassactions = array(
	'presend' => img_picto('', 'email', 'class="pictofixedwidth"').$langs->trans("SendByMail"),
//    'builddoc'=>img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans("PDFMerge"),
);
//if($user->rights->societe->creer) $arrayofmassactions['createbills']=$langs->trans("CreateInvoiceForThisCustomer");
if (!empty($permissiontodelete)) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}
if (isModEnabled('category') && $user->hasRight('societe', 'creer')) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
if (GETPOSTINT('nomassaction') || in_array($massaction, array('presend', 'predelete','preaffecttag'))) {
	$arrayofmassactions = array();
}

$massactionbutton = '';
if ($contextpage != 'poslist') {
	$massactionbutton = $form->selectMassAction('', $arrayofmassactions);
}

print '<form method="POST" id="searchFormList" action="'.$_SERVER["PHP_SELF"].'" name="formfilter">';
if ($optioncss != '') {
	print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="view" value="'.dolPrintHTMLForAttribute($view).'">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
//print '<input type="hidden" name="page" value="'.$page.'">';
print '<input type="hidden" name="type" value="'.$type.'">';
print '<input type="hidden" name="contextpage" value="'.$contextpage.'">';
print '<input type="hidden" name="page_y" value="">';
print '<input type="hidden" name="mode" value="'.$mode.'">';


$newcardbutton = '';
$parameters = array();
$reshook = $hookmanager->executeHooks('printNewCardButton', $parameters, $object);
if (empty($reshook)) {
	$newcardbutton .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $_SERVER["PHP_SELF"].'?mode=common'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ((empty($mode) || $mode == 'common') ? 2 : 1), array('morecss' => 'reposition'));
	$newcardbutton .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th-list imgforviewmode', $_SERVER["PHP_SELF"].'?mode=kanban'.preg_replace('/(&|\?)*mode=[^&]+/', '', $param), '', ($mode == 'kanban' ? 2 : 1), array('morecss' => 'reposition'));
	if (empty($user->socid) && $contextpage != 'poslist') {	// Statistics are on all the contacts, so they are not available to external users
		$newcardbutton .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', dolBuildUrl(DOL_URL_ROOT.'/contact/stats/geo.php', ['mode' => 'contactbycountry']), '', 1, array('morecss' => 'reposition'));
	}
	$newcardbutton .= dolGetButtonTitleSeparator();
	if ($contextpage != 'poslist') {
		$newcardbutton .= dolGetButtonTitle($langs->trans('NewContactAddress'), '', 'fa fa-plus-circle', DOL_URL_ROOT.'/contact/card.php?action=create', '', $permissiontoadd);
	} elseif ($user->hasRight('societe', 'contact', 'creer')) {
		$url = DOL_URL_ROOT . '/contact/card.php?action=create&type=t&contextpage=poslist&optioncss=print&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?token=' . newToken() . 'type=t&contextpage=poslist&nomassaction=1&optioncss=print&place='.$place);
		$label = 'MenuNewCustomer';
		$newcardbutton .= dolGetButtonTitle($langs->trans($label), '', 'fa fa-plus-circle', $url);
	}
} else {
	$newcardbutton = $hookmanager->resPrint;
}

print_barre_liste($title, $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, (string) $massactionbutton, $num, $nbtotalofrecords, 'address', 0, $newcardbutton, '', $limit, 0, 0, 1);

$topicmail = "Information";
$modelmail = "contact";
$objecttmp = new Contact($db);
$trackid = 'ctc'.$object->id;
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

if ($search_all) {
	$setupstring = '';
	foreach ($fieldstosearchall as $key => $val) {
		$fieldstosearchall[$key] = $langs->trans($val);
		$setupstring .= $key."=".$val.";";
	}
	print '<!-- Search done like if CONTACT_QUICKSEARCH_ON_FIELDS = '.$setupstring.' -->'."\n";
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_all).implode(', ', $fieldstosearchall).'</div>';
}
if ($search_firstlast_only) {
	print '<div class="divsearchfieldfilter">'.$langs->trans("FilterOnInto", $search_firstlast_only).$langs->trans("Lastname").", ".$langs->trans("Firstname").'</div>';
}

$moreforfilter = '';

// If the user can view third-party other than their own
if ($user->hasRight('societe', 'client', 'voir')) {
	$langs->load('commercial');
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('ThirdPartiesOfSaleRepresentative');
	$moreforfilter .= img_picto($tmptitle, 'user', 'class="pictofixedwidth"').$formother->select_salesrepresentatives($search_sale, 'search_sale', $user, 0, $tmptitle, 'maxwidth250 widthcentpercentminusx', 1);
	$moreforfilter .= '</div>';
}

if (isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	$moreforfilter .= '<div class="divsearchfield">';
	$tmptitle = $langs->trans('ContactCategoriesShort');
	$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"');
	$moreforfilter .= $formother->select_categories(Categorie::TYPE_CONTACT, (int) $search_categ, 'search_categ', 1, $tmptitle);
	$moreforfilter .= '</div>';
	if (empty($type) || $type == 'c' || $type == 'p') {
		$moreforfilter .= '<div class="divsearchfield">';
		$tmptitle = '';
		if ($type == 'c') {
			$tmptitle .= $langs->trans('CustomersCategoriesShort');
		} elseif ($type == 'p') {
			$tmptitle .= $langs->trans('ProspectsCategoriesShort');
		} else {
			$tmptitle .= $langs->trans('CustomersProspectsCategoriesShort');
		}
		$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"');
		$moreforfilter .= $formother->select_categories(Categorie::TYPE_CUSTOMER, (int) $search_categ_thirdparty, 'search_categ_thirdparty', 1, $tmptitle);
		$moreforfilter .= '</div>';
	}

	if (isModEnabled("fournisseur") && (empty($type) || $type == 'f')) {
		$moreforfilter .= '<div class="divsearchfield">';
		$tmptitle = $langs->trans('SuppliersCategoriesShort');
		$moreforfilter .= img_picto($tmptitle, 'category', 'class="pictofixedwidth"');
		$moreforfilter .= $formother->select_categories(Categorie::TYPE_SUPPLIER, (int) $search_categ_supplier, 'search_categ_supplier', 1, $tmptitle);
		$moreforfilter .= '</div>';
	}
}

// Filter on contact roles is shown only if option is set (or if a filter on roles is already active, so it can be removed)
if (getDolGlobalString('CONTACT_SHOW_FILTER_CONTACT_HAS_ROLE') || count($search_roles) > 0) {
	$moreforfilter .= '<div class="divsearchfield">';
	$moreforfilter .= $formcompany->showRoles("search_roles", $objecttmp, 'edit', $search_roles, 'minwidth500', $langs->transnoentitiesnoconv('ContactRoles'));
	$moreforfilter .= '</div>';
}

print '<div class="liste_titre liste_titre_bydiv centpercent">';
print $moreforfilter;
$parameters = array('type' => $type);
$reshook = $hookmanager->executeHooks('printFieldPreListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
print '</div>';

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, $conf->main_checkbox_left_column, 1); // This also change content of $arrayfields
$selectedfields .= ((count($arrayofmassactions) && $contextpage != 'poslist') ? $form->showCheckAddButtons('checkforselect', 1) : '');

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
		case 'p.rowid':
			print '<td class="liste_titre center">';
			print '<input class="searchstring width50" type="text" name="search_id" value="'.dolPrintLabelForAttribute($search_id).'">';
			print '</td>';
			break;
		case 'p.lastname':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth75imp" type="text" name="search_lastname" value="'.dolPrintHTMLForAttribute($search_lastname).'">';
			print '</td>';
			break;
		case 'p.firstname':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth75imp" type="text" name="search_firstname" value="'.dolPrintHTMLForAttribute($search_firstname).'">';
			print '</td>';
			break;
		case 'p.ref_ext':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_ref_ext" value="'.dolPrintHTMLForAttribute($search_ref_ext).'">';
			print '</td>';
			break;
		case 'p.poste':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_poste" value="'.dolPrintHTMLForAttribute($search_poste).'">';
			print '</td>';
			break;
		case 'p.address':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_address" value="'.dolPrintHTMLForAttribute($search_address).'">';
			print '</td>';
			break;
		case 'p.zip':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_zip" value="'.dolPrintHTMLForAttribute($search_zip).'">';
			print '</td>';
			break;
		case 'p.town':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_town" value="'.dolPrintHTMLForAttribute($search_town).'">';
			print '</td>';
			break;
		// State
		case 'state.nom':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_state" value="'.dolPrintHTMLForAttribute($search_state).'">';
			print '</td>';
			break;
		// Region
		case 'region.nom':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_region" value="'.dolPrintHTMLForAttribute($search_region).'">';
			print '</td>';
			break;
		// Country
		case 'country.code_iso':
			print '<td class="liste_titre center">';
			print $form->select_country($search_country, 'search_country', '', 0, 'minwidth100imp maxwidth100');
			print '</td>';
			break;
		case 'p.phone':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_phone_pro" size="6" value="'.dolPrintHTMLForAttribute($search_phone_pro).'">';
			print '</td>';
			break;
		case 'p.phone_perso':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_phone_perso" size="6" value="'.dolPrintHTMLForAttribute($search_phone_perso).'">';
			print '</td>';
			break;
		case 'p.phone_mobile':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_phone_mobile" size="6" value="'.dolPrintHTMLForAttribute($search_phone_mobile).'">';
			print '</td>';
			break;
		case 'p.fax':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth50imp" type="text" name="search_fax" size="6" value="'.dolPrintHTMLForAttribute($search_fax).'">';
			print '</td>';
			break;
		case 'p.email':
			print '<td class="liste_titre">';
			print '<input class="flat searchemail maxwidth50imp" type="text" name="search_email" size="6" value="'.dolPrintHTMLForAttribute($search_email).'">';
			print '</td>';
			break;
		case 'unsubscribed':
			print '<td class="liste_titre center">';
			print $form->selectarray('search_no_email', array('-1' => '', '0' => $langs->trans('No'), '1' => $langs->trans('Yes')), $search_no_email);
			print '</td>';
			break;
		case 'p.fk_soc':
		case 's.nom':
			print '<td class="liste_titre">';
			print '<input class="flat searchstring maxwidth75imp" type="text" name="search_societe" size="8" value="'.dolPrintHTMLForAttribute($search_societe).'">';
			print '</td>';
			break;
		// Alias of ThirdParty
		case 's.name_alias':
			print '<td class="liste_titre left">';
			print '<input class="flat searchstring maxwidth75imp" type="text" name="search_societe_alias" value="'.dolPrintHTMLForAttribute($search_societe_alias).'">';
			print '</td>';
			break;
		case 'p.priv':
			print '<td class="liste_titre center">';
			$selectarray = array('0' => $langs->trans("ContactPublic"), '1' => $langs->trans("ContactPrivate"));
			print $form->selectarray('search_priv', $selectarray, $search_priv, 1);
			print '</td>';
			break;
		// Prospect level
		case 'p.fk_prospectlevel':
			print '<td class="liste_titre center">';
			print $form->multiselectarray('search_level', $tab_level, $search_level, 0, 0, 'width75', 0, 0, '', '', '', 2);
			print '</td>';
			break;
		// Prospect status
		case 'p.fk_stcommcontact':
			print '<td class="liste_titre maxwidthonsmartphone center">';
			$arraystcomm = array();
			foreach ($contactstatic->cacheprospectstatus as $statuskey => $statusval) {
				$arraystcomm[$statusval['id']] = ($langs->trans("StatusProspect".$statusval['id']) != "StatusProspect".$statusval['id'] ? $langs->trans("StatusProspect".$statusval['id']) : $statusval['label']);
			}
			print $form->selectarray('search_stcomm', $arraystcomm, $search_stcomm, -2, 0, 0, '', 0, 0, 0, '', 'nowrap ');
			print '</td>';
			break;
		case 'p.birthday':
			print '<td class="liste_titre center">';
			print '<div class="nowrap">';
			print $form->selectDate($search_birthday_start ? $search_birthday_start : -1, 'search_birthday_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
			print '</div>';
			print '<div class="nowrap">';
			print $form->selectDate($search_birthday_end ? $search_birthday_end : -1, 'search_birthday_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
			print '</div>';
			print '</td>';
			break;

		// IP
		case 'p.ip':
			print '<td class="liste_titre center nowraponall">';
			print '</td>';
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
		// Note public and private
		case 'p.note_public':
		case 'p.note_private':
			print '<td class="liste_titre"></td>';
			break;
		// Status
		case 'p.statut':
			print '<td class="liste_titre center minwidth75imp parentonrightofpage">';
			print $form->selectarray('search_status', array('-1' => '', '0' => $langs->trans('ActivityCeased'), '1' => $langs->trans('InActivity')), $search_status, 0, 0, 0, '', 0, 0, 0, '', 'search_status width100 onrightofpage');
			print '</td>';
			break;
		case 'p.import_key':
			print '<td class="liste_titre center">';
			print '<input class="flat searchstring maxwidth50" type="text" name="search_import_key" size="3" value="'.dolPrintHTMLForAttribute($search_import_key).'">';
			print '</td>';
			break;
		default:
			// Social networks
			$socialnetworkkey = preg_replace('/^p\./', '', $key);
			if (isModEnabled('socialnetworks') && $socialnetworkkey != $key && !empty($socialnetworks[$socialnetworkkey]['active'])) {
				print '<td class="liste_titre">';
				print '<input class="flat" type="text" name="search_'.$socialnetworkkey.'" size="6" value="'.dolPrintHTMLForAttribute($search_[$socialnetworkkey]).'">';
				print '</td>';
			}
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
if ($conf->main_checkbox_left_column) {
	print getTitleFieldOfList(($mode != 'kanban' ? $selectedfields : ''), 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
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
		case 'p.lastname':
			print_liste_field_titre($arrayfields['p.lastname']['label'], $_SERVER["PHP_SELF"], "p.lastname", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.firstname':
			print_liste_field_titre($arrayfields['p.firstname']['label'], $_SERVER["PHP_SELF"], "p.firstname", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.ref_ext':
			print_liste_field_titre($arrayfields['p.ref_ext']['label'], $_SERVER["PHP_SELF"], "p.ref_ext", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.poste':
			print_liste_field_titre($arrayfields['p.poste']['label'], $_SERVER["PHP_SELF"], "p.poste", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.address':
			print_liste_field_titre($arrayfields['p.address']['label'], $_SERVER["PHP_SELF"], "p.address", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.zip':
			print_liste_field_titre($arrayfields['p.zip']['label'], $_SERVER["PHP_SELF"], "p.zip", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.town':
			print_liste_field_titre($arrayfields['p.town']['label'], $_SERVER["PHP_SELF"], "p.town", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'state.nom':
			print_liste_field_titre($arrayfields['state.nom']['label'], $_SERVER["PHP_SELF"], "state.nom", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'region.nom':
			print_liste_field_titre($arrayfields['region.nom']['label'], $_SERVER["PHP_SELF"], "region.nom", "", $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'country.code_iso':
			print_liste_field_titre($arrayfields['country.code_iso']['label'], $_SERVER["PHP_SELF"], "co.code_iso", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.phone':
			print_liste_field_titre($arrayfields['p.phone']['label'], $_SERVER["PHP_SELF"], "p.phone", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.phone_perso':
			print_liste_field_titre($arrayfields['p.phone_perso']['label'], $_SERVER["PHP_SELF"], "p.phone_perso", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.phone_mobile':
			print_liste_field_titre($arrayfields['p.phone_mobile']['label'], $_SERVER["PHP_SELF"], "p.phone_mobile", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.fax':
			print_liste_field_titre($arrayfields['p.fax']['label'], $_SERVER["PHP_SELF"], "p.fax", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.email':
			print_liste_field_titre($arrayfields['p.email']['label'], $_SERVER["PHP_SELF"], "p.email", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'unsubscribed':
			print_liste_field_titre($arrayfields['unsubscribed']['label'], $_SERVER["PHP_SELF"], "unsubscribed", $begin, $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.fk_soc':
			print_liste_field_titre($arrayfields['p.fk_soc']['label'], $_SERVER["PHP_SELF"], "p.fk_soc", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.nom':
			print_liste_field_titre($arrayfields['s.nom']['label'], $_SERVER["PHP_SELF"], "s.nom", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 's.name_alias':
			// False positive @phan-suppress-next-line PhanTypeInvalidDimOffset
			print_liste_field_titre($arrayfields['s.name_alias']['label'], $_SERVER["PHP_SELF"], "s.name_alias", $begin, $param, '', $sortfield, $sortorder);
			$totalarray['nbfield']++;
			break;
		case 'p.priv':
			print_liste_field_titre($arrayfields['p.priv']['label'], $_SERVER["PHP_SELF"], "p.priv", $begin, $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.fk_prospectlevel':
			print_liste_field_titre($arrayfields['p.fk_prospectlevel']['label'], $_SERVER["PHP_SELF"], "p.fk_prospectlevel", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.fk_stcommcontact':
			print_liste_field_titre($arrayfields['p.fk_stcommcontact']['label'], $_SERVER["PHP_SELF"], "p.fk_stcommcontact", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.birthday':
			print_liste_field_titre($arrayfields['p.birthday']['label'], $_SERVER["PHP_SELF"], "p.birthday", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		// IP
		case 'p.ip':
			print_liste_field_titre($arrayfields['p.ip']['label'], $_SERVER["PHP_SELF"], "p.ip", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
			break;
		// Date creation
		case 'p.datec':
			print_liste_field_titre($arrayfields['p.datec']['label'], $_SERVER["PHP_SELF"], "p.datec", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
			$totalarray['nbfield']++;
			break;
		case 'p.tms':
			print_liste_field_titre($arrayfields['p.tms']['label'], $_SERVER["PHP_SELF"], "p.tms", "", $param, '', $sortfield, $sortorder, 'center nowrap ');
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
		case 'p.statut':
			print_liste_field_titre($val['label'], $_SERVER["PHP_SELF"], "p.statut", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		case 'p.import_key':
			print_liste_field_titre($arrayfields['p.import_key']['label'], $_SERVER["PHP_SELF"], "p.import_key", "", $param, '', $sortfield, $sortorder, 'center ');
			$totalarray['nbfield']++;
			break;
		default:
			// Social networks
			$socialnetworkkey = preg_replace('/^p\./', '', $key);
			if (isModEnabled('socialnetworks') && $socialnetworkkey != $key && !empty($socialnetworks[$socialnetworkkey]['active'])) {
				print_liste_field_titre($val['label'], $_SERVER["PHP_SELF"], "p.".$socialnetworkkey, $begin, $param, '', $sortfield, $sortorder);
				$totalarray['nbfield']++;
			}
	}
}

// Hook fields
$parameters = array('arrayfields' => $arrayfields, 'param' => $param, 'sortfield' => $sortfield, 'sortorder' => $sortorder, 'totalarray' => &$totalarray);
$reshook = $hookmanager->executeHooks('printFieldListTitle', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
if (!$conf->main_checkbox_left_column) {
	print_liste_field_titre($selectedfields, $_SERVER["PHP_SELF"], "", '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
	$totalarray['nbfield']++;
}
print "</tr>\n";


// Loop on record
// --------------------------------------------------------------------
$i = 0;
$savnbfield = $totalarray['nbfield'];
$totalarray = array();
$totalarray['nbfield'] = 0;
$imaxinloop = ($limit ? min($num, $limit) : $num);
$showcountrylabelinlist = getDolGlobalInt('MAIN_DISPLAY_COUNTRY_LABEL_IN_LIST');	// Hidden option to show country label instead of flag
while ($i < $imaxinloop) {
	$obj = $db->fetch_object($resql);
	if (empty($obj)) {
		break; // Should not happen
	}

	$arraysocialnetworks = (array) json_decode($obj->socialnetworks, true);
	$contactstatic->id = $obj->rowid;
	$contactstatic->ref_ext = $obj->ref_ext;
	$contactstatic->lastname = $obj->lastname;
	$contactstatic->firstname = $obj->firstname;
	$contactstatic->status = $obj->statut;
	$contactstatic->statut = $obj->statut;
	$contactstatic->poste = $obj->poste;
	$contactstatic->email = $obj->email;
	$contactstatic->phone_pro = $obj->phone_pro;
	$contactstatic->phone_perso = $obj->phone_perso;
	$contactstatic->phone_mobile = $obj->phone_mobile;
	$contactstatic->fk_soc = $obj->socid;
	$contactstatic->socid = $obj->socid;
	$contactstatic->address = $obj->address;
	$contactstatic->zip = $obj->zip;
	$contactstatic->town = $obj->town;
	$contactstatic->country_id = $obj->fk_pays;
	$contactstatic->state_id = $obj->fk_departement;
	$contactstatic->state = $obj->state_name;
	$contactstatic->region = $obj->region_name;
	$contactstatic->socialnetworks = $arraysocialnetworks;
	$contactstatic->country = $obj->country;
	$contactstatic->country_code = $obj->country_code;
	$contactstatic->photo = $obj->photo;
	$contactstatic->import_key = $obj->import_key;
	$contactstatic->photo = $obj->photo;
	$contactstatic->fk_prospectlevel = $obj->fk_prospectlevel;
	$contactstatic->use_thirdparty_address = isset($obj->use_thirdparty_address) && !is_null($obj->use_thirdparty_address) ? (int) $obj->use_thirdparty_address : null;

	$object = $contactstatic;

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
		if ($obj->socid > 0) {
			$contactstatic->fetch_thirdparty($obj->socid);
		}
		print $contactstatic->getKanbanView('', array('selected' => in_array($contactstatic->id, $arrayofselected)));
		if ($i == ($imaxinloop - 1)) {
			print '</div>';
			print '</td></tr>';
		}
	} else {
		$thirdpartyaddressobject = null;
		if ($obj->socid > 0) {
			$thirdpartyaddressobject = new Societe($db);
			$thirdpartyaddressobject->id = (int) $obj->socid;
			$thirdpartyaddressobject->address = $obj->soc_address;
			$thirdpartyaddressobject->zip = $obj->soc_zip;
			$thirdpartyaddressobject->town = $obj->soc_town;
			$thirdpartyaddressobject->state_id = (int) $obj->soc_state_id;
			$thirdpartyaddressobject->state = $obj->soc_state_name;
			$thirdpartyaddressobject->state_code = $obj->soc_state_code;
			$thirdpartyaddressobject->country_id = (int) $obj->soc_country_id;
			$thirdpartyaddressobject->country = $obj->soc_country;
			$thirdpartyaddressobject->country_code = $obj->soc_country_code;
		}
		$effectiveaddressfields = $contactstatic->getEffectiveAddressFields($thirdpartyaddressobject);

		// Show here line of result
		print '<tr data-rowid="'.$object->id.'" class="oddeven row-with-select"';
		if ($contextpage == 'poslist') {
			print ' onclick="location.href=\'list.php?action=change&token='.newToken().'&contextpage=poslist&idcustomer='.$obj->socid.'&idcontact='.$obj->rowid.'&place='.urlencode($place).'\'"';
		}
		print '>';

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
				// ID
				case 'p.rowid':
					print '<td class="center tdoverflowmax50">';
					print dolPrintHTML($obj->rowid);
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// (Last) Name
				case 'p.lastname':
					print '<td class="middle tdlineheightsmall" title="'.dolPrintHTMLForAttribute($contactstatic->lastname).'">';
					print '<div class="tdoverflowmax150 inline-block lineheightsmall">';
					if ($contextpage == 'poslist') {
						print $contactstatic->lastname;
					} elseif (empty($arrayfields['p.firstname']['checked'])) {
						// Show only lastname in link and firstname under it when firstname column is not enabled
						$contactstatic->firstname = '';
						print $contactstatic->getNomUrl(1);
						$contactstatic->firstname = $obj->firstname;
						if (!empty($obj->firstname)) {
							print '<br><span class="spantitle">'.dolPrintHTML($obj->firstname).'</span>';
						}
					} else {
						print $contactstatic->getNomUrl(1);
					}
					print '</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Firstname
				case 'p.firstname':
					print '<td class="tdoverflowmax150" title="'.dolPrintHTMLForAttribute($obj->firstname).'">';
					print dolPrintHTML($obj->firstname);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Ref ext
				case 'p.ref_ext':
					print '<td class="middle tdoverflowmax100" title="'.dolPrintHTMLForAttribute($contactstatic->ref_ext).'">';
					print dolPrintHTML($contactstatic->ref_ext);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Job position
				case 'p.poste':
					print '<td class="tdoverflowmax100">'.dolPrintHTML($obj->poste).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Address
				case 'p.address':
					print '<td>'.dolPrintHTML($effectiveaddressfields['address']).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Zip
				case 'p.zip':
					print '<td>'.dolPrintHTML($effectiveaddressfields['zip']).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Town
				case 'p.town':
					print '<td class="tdoverflowmax100" title="'.dolPrintHTMLForAttribute($effectiveaddressfields['town']).'">'.dolPrintHTML($effectiveaddressfields['town']).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// State
				case 'state.nom':
					print "<td>".dolPrintHTML($effectiveaddressfields['state'])."</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Region
				case 'region.nom':
					print "<td>".dolPrintHTML($obj->region_name)."</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				// Country
				case 'country.code_iso':
					print '<td class="center">';
					if (!empty($effectiveaddressfields['country_code']) && !$showcountrylabelinlist) {
						print picto_from_langcode($effectiveaddressfields['country_code'], 'title="'.dolPrintHTMLForAttribute($effectiveaddressfields['country']).'"', 1);
					} else {
						print dolPrintHTML($effectiveaddressfields['country']);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Phone pro
				case 'p.phone':
					print '<td class="nowraponall tdoverflowmax150">'.dol_print_phone($obj->phone_pro, $obj->country_code, $obj->rowid, $obj->socid, 'AC_TEL', ' ', 'phone', '', 0, '', 2).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Phone perso
				case 'p.phone_perso':
					print '<td class="nowraponall tdoverflowmax150">'.dol_print_phone($obj->phone_perso, $obj->country_code, $obj->rowid, $obj->socid, 'AC_TEL', ' ', 'phone', '', 0, '', 2).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Phone mobile
				case 'p.phone_mobile':
					print '<td class="nowraponall tdoverflowmax150">'.dol_print_phone($obj->phone_mobile, $obj->country_code, $obj->rowid, $obj->socid, 'AC_TEL', ' ', 'mobile', '', 0, '', 2).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Fax
				case 'p.fax':
					print '<td class="nowraponall tdoverflowmax150">'.dol_print_phone($obj->fax, $obj->country_code, $obj->rowid, $obj->socid, 'AC_TEL', ' ', 'fax', '', 0, '', 2).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// EMail
				case 'p.email':
					print '<td class="nowraponall tdoverflowmax200" title="'.dolPrintHTMLForAttribute((string) $obj->email).'">';
					if ($contextpage == 'poslist') {
						print $obj->email;
					} else {
						$showinvalidemail = getDolGlobalInt('MAIN_SHOW_INVALID_EMAIL_IN_LIST', 1); // in list, we check only syntax of emails
						print dol_print_email((string) $obj->email, $obj->rowid, $obj->socid, 1, 18, $showinvalidemail, 1);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// No EMail Subscription
				case 'unsubscribed':
					print '<td class="center">';
					if (empty($obj->email)) {
						//print '<span class="opacitymedium">'.$langs->trans("NoEmail").'</span>';
					} else {
						print yn(($obj->unsubscribed > 0) ? 1 : 0);
					}
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Company / Third Party
				case 'p.fk_soc':
				case 's.nom':
					print '<td class="tdlineheightsmall">';
					print '<div class="tdoverflowmax150 inline-block lineheightsmall">';
					if ($obj->socid) {
						$objsoc = new Societe($db);
						$objsoc->fetch($obj->socid);
						$option_link = 'customer';
						if ($objsoc->client == 0 && $objsoc->fournisseur > 0) {
							$option_link = 'supplier';
						} elseif ($objsoc->client == 0 && $objsoc->fournisseur == 0) {
							$option_link = '';
						}
						if ($contextpage == 'poslist') {
							print $objsoc->name;
						} else {
							print $objsoc->getNomUrl(1, $option_link, 100, 0, 1, 1);
							// Show alias name under the third party name when alias column is not enabled
							if (empty($arrayfields['s.name_alias']['checked']) && !empty($obj->alias)) {
								print '<br><span class="spantitle">'.dolPrintHTML($obj->alias).'</span>';
							}
						}
					} else {
						print '&nbsp;';
					}
					print '</div>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Alias name
				case 's.name_alias':
					print '<td class="tdoverflowmax100" title="'.dolPrintHTMLForAttribute($obj->alias).'">';
					print '<span class="spantitle">';
					print dolPrintHTML($obj->alias);
					print '</span>';
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Private/Public
				case 'p.priv':
					print '<td class="center">';
					print $contactstatic->LibPubPriv($obj->priv, 2);
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Prospect Level
				case 'p.fk_prospectlevel':
					print '<td class="center">';
					$labelprospectlevel = $contactstatic->getLibProspLevel();
					if ($labelprospectlevel) {
						print '<span class="badge badgeneutral">'.$labelprospectlevel.'</span>';
					}
					print "</td>";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Prospect status
				case 'p.fk_stcommcontact':
					print '<td class="center nowrap"><div class="nowrap">';
					print '<div class="inline-block">'.$contactstatic->libProspCommStatut($obj->stcomm_id, 2, $contactstatic->cacheprospectstatus[$obj->stcomm_id]['label'] ?? '', $obj->stcomm_picto);
					print '</div> - <div class="inline-block">';
					foreach ($contactstatic->cacheprospectstatus as $statuskey => $statusval) {
						$titlealt = 'default';
						if (!empty($statusval['code']) && !in_array($statusval['code'], array('ST_NO', 'ST_NEVER', 'ST_TODO', 'ST_PEND', 'ST_DONE'))) {
							$titlealt = $statusval['label'];
						}
						if ($obj->stcomm_id != $statusval['id']) {
							print '<a class="pictosubstatus" href="'.$_SERVER["PHP_SELF"].'?stcommcontactid='.$obj->rowid.'&stcomm='.urlencode((string) ($statusval['code'])).'&action=setstcomm&token='.newToken().$param.($page ? '&page='.urlencode((string) ($page)) : '').'">'.img_action($titlealt, $statusval['code'], $statusval['picto']).'</a>';
						}
					}
					print '</div></div></td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Birthday
				case 'p.birthday':
					print '<td class="center nowraponall">';
					print dol_print_date($db->jdate($obj->birthday), 'day', 'tzuser');
					print '</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// IP creation
				case 'p.ip':
					print '<td class="center nowraponall">';
					print dol_print_ip($obj->ip);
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

				// Status
				case 'p.statut':
					print '<td class="center">'.$contactstatic->getLibStatut(5).'</td>';
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;

				// Import key
				case 'p.import_key':
					print '<td class="tdoverflowmax100">';
					print dolPrintHTML($obj->import_key);
					print "</td>\n";
					if (!$i) {
						$totalarray['nbfield']++;
					}
					break;
				default:
					// Social networks
					$socialnetworkkey = preg_replace('/^p\./', '', $key);
					if (isModEnabled('socialnetworks') && $socialnetworkkey != $key && !empty($socialnetworks[$socialnetworkkey]['active'])) {
						print '<td class="tdoverflowmax100">'.(empty($arraysocialnetworks[$socialnetworkkey]) ? '' : dol_print_socialnetworks($arraysocialnetworks[$socialnetworkkey], $obj->rowid, $obj->socid, $socialnetworkkey, $socialnetworks)).'</td>';
						if (!$i) {
							$totalarray['nbfield']++;
						}
					}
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

// End of page
llxFooter();
$db->close();
