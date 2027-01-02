<?php
/* Copyright (C) 2001-2005  Rodolphe Quiedeville 	<rodolphe@quiedeville.org>
 * Copyright (C) 2004-2013	Laurent Destailleur  	<eldy@users.sourceforge.net>
 * Copyright (C) 2005-2009	Regis Houssin        	<regis.houssin@capnetworks.com>
 * Copyright (C) 2013		Charles-Fr BENKE     	<charles.fr@benke.fr>
 * Copyright (C) 2015      	Jean-François Ferry		<jfefe@aternatik.fr>
 * Copyright (C) 2016      	Marcos García        	<marcosgdf@gmail.com>
 * Copyright (C) 2018      	Andreu Bisquerra		<jove@bisquerra.com>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France			<frederic.france@free.fr>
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
 *      \file       htdocs/compta/cashcontrol/cashcontrol_card.php
 *      \ingroup    cashdesk|takepos
 *      \brief      Page to show a cash fence
 */

// Load Dolibarr environment
require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 * @var Societe $mysoc
 */
require_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/cashcontrol/class/cashcontrol.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

$langs->loadLangs(array("install", "cashdesk", "admin", "banks", "blockedlog"));

$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'aZ09');

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$label = GETPOST("label");

$now = dol_now();

$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT("page");
if (empty($page) || $page == -1) {
	$page = 0;
}     // If $page is not defined, or '' or -1
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;
if (!$sortfield) {
	$sortfield = 'rowid';
}
if (!$sortorder) {
	$sortorder = 'ASC';
}
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'thirdpartylist';

if ($contextpage == 'takepos') {
	$optioncss = 'print';
}

$arrayofpaymentmode = array('cash' => 'Cash', 'cheque' => 'Cheque', 'card' => 'CreditCard');

$arrayofposavailable = array();
if (isModEnabled('cashdesk')) {
	$arrayofposavailable['cashdesk'] = $langs->trans('CashDesk').' (cashdesk)';
}
if (isModEnabled('takepos')) {
	$arrayofposavailable['takepos'] = $langs->trans('TakePOS').' (takepos)';
}
// TODO Add hook here to allow other POS to add themself

$blockedlogtable = '';
if (isModEnabled('blockedlogcert')) {
	$blockedlogtable = 'blockedlogcert';
} elseif (isModEnabled('blockedlog')) {
	$blockedlogtable = 'blockedlog';
}

$object = new CashControl($db);
$extrafields = new ExtraFields($db);

// fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$hookmanager->initHooks(array('cashcontrolcard', 'globalcard'));

// Load object
include DOL_DOCUMENT_ROOT.'/core/actions_fetchobject.inc.php'; // Must be 'include', not 'include_once'.

// Security check
if ($user->socid > 0) {	// Protection if external user
	//$socid = $user->socid;
	accessforbidden();
}
if (!$user->hasRight("cashdesk", "run") && !$user->hasRight("takepos", "run")) {
	accessforbidden();
}

$permissiontoadd = $user->hasRight("takepos", "run");
$permissiontodelete = $user->hasRight("takepos", "run") || ($permissiontoadd && $object->status == 0);
$permissiontoeditextra = $permissiontoadd;
if (GETPOST('attribute', 'aZ09') && isset($extrafields->attributes[$object->table_element]['perms'][GETPOST('attribute', 'aZ09')])) {
	// For action 'update_extras', is there a specific permission set for the attribute to update
	$permissiontoeditextra = dol_eval((string) $extrafields->attributes[$object->table_element]['perms'][GETPOST('attribute', 'aZ09')]);
}
$permissiontoreopen = $user->hasRight("takepos", "run");


$sqlfilteronopdate = '';

// Must be after the fetch
$datestart = null;
$dateend = null;
$syear = (GETPOSTISSET('closeyear') ? GETPOSTINT('closeyear') : dol_print_date($now, "%Y", 'tzuserrel'));
$smonth = (GETPOSTISSET('closemonth') ? GETPOSTINT('closemonth') : dol_print_date($now, "%m", 'tzuserrel'));
$sday = (GETPOSTISSET('closeday') ? GETPOSTINT('closeday') : dol_print_date($now, "%d", 'tzuserrel'));
// Offset in seconds of the local time of the point of sale ahead of the time of the server. Used to define the start and end of a new period.
$tzoffset = (int) round((float) getDolGlobalString('TAKEPOS_CASHCONTROL_TZ_OFFSET', '0') * 3600);

if ($object->id > 0) {
	// When object is known, the period is deduced from the end date stored in UTC in the 6 components year, month, day, hour, min and sec
	$tmparray = $object->getPeriodStartAndEnd();
	$datestart = $tmparray[0];
	$dateend = $tmparray[1];
} else {
	if ($syear) {
		// The period is defined in the time zone of the server, shifted by the offset of the point of sale
		$tmparray = CashControl::getPeriodDates((int) $syear, (int) $smonth, (int) $sday, $tzoffset);
		$datestart = $tmparray[0];
		$dateend = $tmparray[1];
	} else {
		setEventMessages($langs->trans('YearNotDefined'), null, 'errors');
	}
}
$sqlfilteronopdate .= " AND dateo < '".$db->idate((int) $datestart, 'tzserver')."'";		// Date in llx_bank, so in the time zone of the server
//var_dump(dol_print_date($datestart, 'dayhour', 'gmt'), dol_print_date($dateend, 'dayhour', 'gmt'));


// Define dates and terminal
$posmodule = '';
$terminalid = '';
$terminaltouse = '';
if ($action == "create" || $action == "start" || $action == 'valid' || $action == 'close') {
	if ($action == 'valid' || $action == 'close') {
		$posmodule = $object->posmodule;
		$terminalid = $object->posnumber;
		$terminaltouse = $terminalid;

		$syear = $object->year_close;
		$smonth = $object->month_close;
		$sday = $object->day_close;
	} elseif (GETPOST('posnumber', 'alpha') != '' && GETPOST('posnumber', 'alpha') != '-1') {
		$posmodule = GETPOST('posmodule', 'alpha');
		$terminalid = GETPOST('posnumber', 'alpha');
		$terminaltouse = $terminalid;

		if ($terminaltouse == '1' && $posmodule == 'cashdesk') {	// for compatibility with an old module
			$terminaltouse = '';
		}
	}
}


/*
 * Actions
 */

$error = 0;

if (empty($backtopage)) {
	$backtopage = DOL_URL_ROOT.'/compta/cashcontrol/cashcontrol_card.php?id='.(!empty($id) && $id > 0 ? $id : '__ID__');
}
$backurlforlist = DOL_URL_ROOT.'/compta/cashcontrol/cashcontrol_list.php';
$triggermodname = 'CACHCONTROL_MODIFY'; // Name of trigger action code to execute when we modify record

if (!getDolGlobalString('CASHDESK_ID_BANKACCOUNT_CASH') && !getDolGlobalString('CASHDESK_ID_BANKACCOUNT_CASH1')) {
	setEventMessages($langs->trans("CashDesk")." - ".$langs->trans("NotConfigured"), null, 'errors');
}


if (GETPOST('cancel', 'alpha')) {
	if ($action == 'valid') {	// Test on permission not required here
		$action = 'view';
	} else {
		$action = 'create';
	}
}

if ($action == "reopen" && $permissiontoreopen) {
	$result = $object->setStatut($object::STATUS_DRAFT, null, '', 'CASHFENCE_MODIFY');
	if ($result < 0) {
		setEventMessages($object->error, $object->errors, 'errors');
	}

	$action = 'view';
}

if ($action == "start" && $permissiontoadd) {
	if (!GETPOST('posmodule', 'alpha') || GETPOST('posmodule', 'alpha') == '-1') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Module")), null, 'errors');
		$action = 'create';
		$error++;
	}
	if (GETPOSTINT('posnumber') <= 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Terminal")), null, 'warnings');
		$action = 'create';
		$error++;
	}
	if (!GETPOST('closeyear', 'alpha') || GETPOST('closeyear', 'alpha') == '-1') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Year")), null, 'errors');
		$action = 'create';
		$error++;
	}
} elseif ($action == "add" && $permissiontoadd) {
	if (GETPOST('opening', 'alpha') == '') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("InitialBankBalance")), null, 'errors');
		$action = 'start';
		$error++;
	}
	foreach ($arrayofpaymentmode as $key => $val) {
		$object->$key = (float) price2num(GETPOST($key.'_amount', 'alpha'));
	}

	if (!$error) {
		if (GETPOSTINT('closeday')) {
			$dateclosegmt = dol_mktime(GETPOSTISSET('closehour') ? GETPOSTINT('closehour') : 23, GETPOSTISSET('closemin') ? GETPOSTINT('closemin') : 59, GETPOSTISSET('closesec') ? GETPOSTINT('closesec') : 59, GETPOSTINT('closemonth') ? GETPOSTINT('closemonth') : 12, GETPOSTINT('closeday'), GETPOSTINT('closeyear'), 'gmt');
		} else {
			$dateclosegmt = dol_mktime(GETPOSTISSET('closehour') ? GETPOSTINT('closehour') : 23, GETPOSTISSET('closemin') ? GETPOSTINT('closemin') : 59, GETPOSTISSET('closesec') ? GETPOSTINT('closesec') : 59, GETPOSTINT('closemonth') ? GETPOSTINT('closemonth') : 12, 15, GETPOSTINT('closeyear'), 'gmt');
		}
		dol_syslog('The closing date will be '.dol_print_date($dateclosegmt, 'standard', 'gmt').' UTC');

		$tmparray = dol_getdate($dateclosegmt, false, 'gmt');

		$object->day_close = GETPOSTINT('closeday') ? $tmparray['mday'] : null;
		$object->month_close = GETPOSTINT('closemonth') ? $tmparray['mon'] : null;
		$object->year_close = $tmparray['year'];

		$object->hour_close = $tmparray['hours'];
		$object->min_close = $tmparray['minutes'];
		$object->sec_close = $tmparray['seconds'];
		if (!GETPOSTISSET('closehour')) {
			// By default, the period ends at $dateend (end of the day of the server, shifted by the offset of the point of sale).
			// It is stored relatively to 00:00:00 UTC of the last day of the period, so the hour may be < 0 or > 23.
			$secondsfromlastday = (int) $dateend - CashControl::getLastDayOfPeriod((int) $object->year_close, (int) $object->month_close, (int) $object->day_close);
			$object->hour_close = (int) floor($secondsfromlastday / 3600);
			$object->min_close = (int) floor(($secondsfromlastday - $object->hour_close * 3600) / 60);
			$object->sec_close = $secondsfromlastday - $object->hour_close * 3600 - $object->min_close * 60;
			dol_syslog('The closing date with the offset of the point of sale will be '.dol_print_date((int) $dateend, 'standard', 'gmt').' UTC');
		}

		$object->opening = (float) price2num(GETPOST('opening', 'alpha'));
		$object->posmodule = GETPOST('posmodule', 'alpha');
		$object->posnumber = GETPOST('posnumber', 'alpha');

		$db->begin();

		$id = $object->create($user);

		if ($id > 0) {
			$db->commit();
			$action = "view";
		} else {
			$db->rollback();
			$action = "view";
		}
	}
	if ($contextpage == 'takepos') {
		print "
		<script>
		parent.location.href='../../takepos/index.php?place='+parent.place;
		</script>";
		exit;
	}
}

if ($action == "valid" && $permissiontoadd) {	// validate = close
	$object->fetch($id);

	$db->begin();

	// Save the calculated amount
	// It will also be saved automatically into llx_blockedlog by the trigger in valid().
	$object->cash = (float) price2num(GETPOST('cash_calculated', 'alpha'));
	$object->card = (float) price2num(GETPOST('card_calculated', 'alpha'));
	$object->cheque = (float) price2num(GETPOST('cheque_calculated', 'alpha'));

	// Save the real amount in llx_pos_cash_fence.
	$object->cash_declared = (float) price2num(GETPOST('cash_amount', 'alpha'));
	$object->card_declared = (float) price2num(GETPOST('card_amount', 'alpha'));
	$object->cheque_declared = (float) price2num(GETPOST('cheque_amount', 'alpha'));

	// Add also perpetual amount into cash_lifetime, card_lifetime, cheque_lifetime
	$cash_lifetime = $card_lifetime = $cheque_lifetime = 0;

	//$dates = $datestart;
	$datee = $dateend;

	$datefilter = 'p.datep';
	$datefiltertz = 'tzserver';		// Dates of llx_paiement are stored in the time zone of the server
	$modulesourcefilter = 'f.module_source';
	$amountfield = 'pf.amount';
	$possource = 'f.pos_source';
	$fieldentity = 'p.entity';
	$paymenttypefield = 'cp.code';
	if ($blockedlogtable) {
		$datefilter = 'bl.date_creation';
		$datefiltertz = 'gmt';
		$modulesourcefilter = 'bl.module_source';
		$amountfield = 'bl.amounts';
		$possource = 'bl.pos_source';
		$fieldentity = 'bl.entity';
		$paymenttypefield = 'bl.type_code';
	}

	$lifetimeamount = array();
	$lifetimenb = array();

	// Calculate $theoricalamountforterminal at end of period
	// Sum of payment + Initial amount in bank
	foreach ($arrayofpaymentmode as $key => $val) {
		// NOTE: Must be same request than into report.php, except it does an aggregate and do the request 3 times, once per payment type.

		/*$sql = "SELECT p.rowid, p.ref as pref, p.datep as datep, cp.code,";
		$sql .= " f.rowid as facid, f.ref, f.datef as datef, pf.amount as amount,";
		$sql .= " b.fk_account as bankid,";
		$sql .= " bl.signature"; */
		$sql = "SELECT SUM(".$db->sanitize($amountfield).") as total, COUNT(*) as nb";
		if ($blockedlogtable) {
			$sql .= " FROM ".MAIN_DB_PREFIX.$db->sanitize($blockedlogtable)." as bl";
			$sql .= " WHERE bl.action = 'PAYMENT_CUSTOMER_CREATE'";
			$sql .= " AND bl.element = 'payment'";
		} else {
			$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."facture as f,";
			$sql .= " ".MAIN_DB_PREFIX."paiement as p, ".MAIN_DB_PREFIX."c_paiement as cp";
			$sql .= " WHERE pf.fk_facture = f.rowid AND p.rowid = pf.fk_paiement AND cp.id = p.fk_paiement";
		}
		$sql .= " AND ".$db->sanitize($modulesourcefilter)." = '".$db->escape($posmodule)."'";
		$sql .= " AND ".$db->sanitize($possource)." = '".$db->escape($terminalid)."'";
		$sql .= " AND ".$db->sanitize($fieldentity)." = ".((int) $conf->entity); // Never share entities for features related to accountancy
		$sql .= " AND ".$db->sanitize($datefilter)." <= '".$db->idate((int) $datee, $datefiltertz)."'";
		if ($key == 'cash') {
			$paymentcode = 'LIQ';
		} elseif ($key == 'cheque') {
			$paymentcode = 'CHQ';
		} elseif ($key == 'card') {
			$paymentcode = 'CB';
		} else {
			dol_print_error(null, 'Value for key = '.$key.' not supported');
			exit;
		}
		$sql .= " AND ".$db->sanitize($paymenttypefield)." = '".$db->escape($paymentcode)."'";
		//print $sql."<br>\n";

		$resql = $db->query($sql);
		if ($resql) {
			$lifetimeamount[$terminalid][$key] = 0;
			$lifetimenb[$terminalid][$key] = 0;

			$obj = $db->fetch_object($resql);
			if ($obj) {
				$lifetimeamount[$terminalid][$key] = price2num($lifetimeamount[$terminalid][$key] + $obj->total);
				$lifetimenb[$terminalid][$key] = $obj->nb;
			}
		} else {
			dol_print_error($db);
		}
	}

	$cash_lifetime = $lifetimeamount[$terminalid]['cash'];
	$card_lifetime = $lifetimeamount[$terminalid]['card'];
	$cheque_lifetime = $lifetimeamount[$terminalid]['cheque'];

	$object->cash_lifetime = $cash_lifetime;
	$object->card_lifetime = $card_lifetime;
	$object->cheque_lifetime = $cheque_lifetime;


	// Get the date of first record for the lifetime calculation
	$firstrecorddate = 0;
	if ($blockedlogtable) {
		$sql = "SELECT action, module_source, object_format, date_creation";
		$sql .= " FROM ".MAIN_DB_PREFIX.$db->sanitize($blockedlogtable);
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND action IN ('PAYMENT_CUSTOMER_CREATE')";	// Only this event
		$sql .= " AND module_source = '".$db->escape($posmodule)."'";
		//$sql .= " AND pos_source = '".$db->escape($terminalid)."'";
		$sql .= " AND pos_source = '".$db->escape($terminalid)."'";
		$sql .= $db->order("date_creation", "ASC");
		$sql .= $db->plimit(1);

		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj) {
				// Dates of llx_blockedlog are stored in UTC, except for the old format V1 that used the time zone of the server
				$firstrecorddate = $db->jdate($obj->date_creation, ((empty($obj->object_format) || $obj->object_format == 'V1') ? 'tzserver' : 'gmt'));
			}
		}
	} else {
		$sql = "SELECT MIN(p.datep) as date_creation";
		$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."facture as f, ".MAIN_DB_PREFIX."paiement as p";
		$sql .= " WHERE pf.fk_facture = f.rowid AND p.rowid = pf.fk_paiement";
		$sql .= " AND f.module_source = '".$db->escape($posmodule)."'";
		$sql .= " AND f.pos_source = '".$db->escape($terminalid)."'";
		$sql .= " AND p.entity = ".((int) $conf->entity);

		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj && $obj->date_creation) {
				// Dates of llx_paiement are stored in the time zone of the server
				$firstrecorddate = $db->jdate($obj->date_creation, 'tzserver');
			}
		}
	}
	if ($firstrecorddate) {
		$object->lifetime_start = $firstrecorddate;
	}

	$result = $object->update($user);

	$result2 = $object->close($user);	// This also save data into the Unalterable Log table by the trigger CASHCONTROL_CLOSE.


	// TODO
	// Add an entry into bank to fix difference between amount and declared and if user ask it with a checkbox ?


	if ($result <= 0 || $result2 <= 0) {
		setEventMessages($object->error, $object->errors, 'errors');
		$db->rollback();
	} else {
		setEventMessages($langs->trans("CashFenceDone"), null);
		$db->commit();
	}

	if ($contextpage == 'takepos') {
		print "
		<script>
		location.href='cashcontrol_card.php?id=".$id."&contextpage=takepos';
		</script>";
		exit;
	}
	$action = "view";
}

// Action to delete
if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' && !empty($permissiontodelete)) {
	$object->fetch($id);

	if (!($object->id > 0)) {
		dol_print_error(null, 'Error, object must be fetched before being deleted');
		exit;
	}

	$object->oldcopy = dol_clone($object, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty
	$result = $object->delete($user);
	if ($result > 0) {
		// Delete OK
		setEventMessages("RecordDeleted", null, 'mesgs');
		header("Location: ".$backurlforlist);
		exit;
	} else {
		if (!empty($object->errors)) {
			setEventMessages(null, $object->errors, 'errors');
		} else {
			setEventMessages($object->error, null, 'errors');
		}
	}
}

if ($action == 'update_extras' && $permissiontoeditextra) {
	$object->oldcopy = dol_clone($object, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty

	$attribute_name = GETPOST('attribute', 'aZ09');

	// Fill array 'array_options' with data from add form
	$ret = $extrafields->setOptionalsFromPost(null, $object, $attribute_name);
	if ($ret < 0) {
		$error++;
	}

	if (!$error) {
		// Actions on extra fields
		$result = $object->updateExtraField($attribute_name, 'CASHCONTROL_MODIFY');
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
			$error++;
		}
	}

	if ($error) {
		$action = 'edit_extras';
	}
}


/*
 * View
 */

$form = new Form($db);

$initialbalanceforterminal = array();
$theoricalamountforterminal = array();
$theoricalnbofinvoiceforterminal = array();


llxHeader('', $langs->trans("CashControl"));

// Confirmation to delete
if ($action == 'delete') {
	print $form->formconfirm($_SERVER["PHP_SELF"].'?id='.((int) $id), $langs->trans('Delete'), $langs->trans('ConfirmDeleteObject'), 'confirm_delete', '', 0, 1);
}


// Calculate initial amount estimation and final amount
if ($action == "create" || $action == "start" || $action == 'close') {
	if ($action == 'close') {
		$posmodule = $object->posmodule;
		$terminalid = $object->posnumber;
		$terminaltouse = $terminalid;

		$syear = $object->year_close;
		$smonth = $object->month_close;
		$sday = $object->day_close;
	} elseif (GETPOST('posnumber', 'alpha') != '' && GETPOST('posnumber', 'alpha') != '-1') {
		$posmodule = GETPOST('posmodule', 'alpha');
		$terminalid = GETPOST('posnumber', 'alpha');
		$terminaltouse = $terminalid;

		if ($terminaltouse == '1' && $posmodule == 'cashdesk') {
			$terminaltouse = '';
		}

		if ($posmodule == 'cashdesk' && $terminaltouse != '' && $terminaltouse != '1') {
			$terminaltouse = '';
			setEventMessages($langs->trans("OnlyTerminal1IsAvailableForCashDeskModule"), null, 'errors');
			$error++;
		}
	}

	if (isset($terminalid) && $terminalid != '' && isset($posmodule)) {
		// Calculate $initialbalanceforterminal for terminal 0
		foreach ($arrayofpaymentmode as $key => $val) {
			if ($key != 'cash') {
				$initialbalanceforterminal[$terminalid][$key] = 0;
				continue;
			}

			// Get the bank account dedicated to this point of sale module/terminal
			$vartouse = 'CASHDESK_ID_BANKACCOUNT_CASH'.$terminaltouse;
			$bankid = getDolGlobalInt($vartouse);

			// Get the amount in bank before the period date to pre-fill the suggested "initial amount".
			// The user is still free to prefill with the correct value. This is just to save time to user.
			if ($bankid > 0) {
				$sql = "SELECT SUM(amount) as total FROM ".MAIN_DB_PREFIX."bank";
				$sql .= " WHERE fk_account = ".((int) $bankid);
				$sql .= $sqlfilteronopdate;

				$resql = $db->query($sql);
				if ($resql) {
					$obj = $db->fetch_object($resql);
					if ($obj) {
						$initialbalanceforterminal[$terminalid][$key] = $obj->total;
					}
				} else {
					dol_print_error($db);
				}
			} else {
				setEventMessages($langs->trans("SetupOfTerminalNotComplete", $terminaltouse), null, 'errors');
				$error++;
			}
		}

		$dates = $datestart;
		$datee = $dateend;
		$datefilter = 'p.datep';
		$datefiltertz = 'tzserver';		// Dates of llx_paiement are stored in the time zone of the server
		$modulesourcefilter = 'f.module_source';
		$amountfield = 'pf.amount';
		$possource = 'f.pos_source';
		$fieldentity = 'p.entity';
		$paymenttypefield = 'cp.code';
		if ($blockedlogtable) {
			$datefilter = 'bl.date_creation';
			$datefiltertz = 'gmt';
			$modulesourcefilter = 'bl.module_source';
			$amountfield = 'bl.amounts';
			$possource = 'bl.pos_source';
			$fieldentity = 'bl.entity';
			$paymenttypefield = 'bl.type_code';
		}

		// Calculate $theoricalamountforterminal at end of period
		// Sum of payment + Initial amount in bank
		foreach ($arrayofpaymentmode as $key => $val) {
			// NOTE: Must be same request than into report.php, except it does an aggregate and do the request 3 times, once per payment type.

			// TODO
			/*$sql = "SELECT p.rowid, p.datep as datep, cp.code,";
			$sql .= " f.rowid as facid, f.ref, f.datef as datef, pf.amount as amount,";
			$sql .= " b.fk_account as bankid,";
			$sql .= " bl.signature"; */
			$sql = "SELECT SUM(".$db->sanitize($amountfield).") as total, COUNT(*) as nb";
			if ($blockedlogtable) {
				$sql .= " FROM ".MAIN_DB_PREFIX.$db->sanitize($blockedlogtable)." as bl";
				$sql .= " WHERE bl.action = 'PAYMENT_CUSTOMER_CREATE'";
				$sql .= " AND bl.element = 'payment'";
			} else {
				$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."facture as f,";
				$sql .= " ".MAIN_DB_PREFIX."paiement as p";
				//$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."blockedlog as bl ON bl.ref_object = p.ref AND bl.entity = ".((int) $conf->entity).",";
				//$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."bank as b ON p.fk_bank = b.rowid,";
				$sql .= " ".MAIN_DB_PREFIX."c_paiement as cp";
				$sql .= " WHERE pf.fk_facture = f.rowid AND p.rowid = pf.fk_paiement AND cp.id = p.fk_paiement";
			}
			$sql .= " AND ".$db->sanitize($modulesourcefilter)." = '".$db->escape($posmodule)."'";
			$sql .= " AND ".$db->sanitize($possource)." = '".$db->escape($terminalid)."'";
			$sql .= " AND ".$db->sanitize($fieldentity)." = ".((int) $conf->entity); // Never share entities for features related to accountancy
			$sql .= " AND ".$db->sanitize($datefilter)." BETWEEN '".$db->idate((int) $dates, $datefiltertz)."' AND '".$db->idate((int) $datee, $datefiltertz)."'";
			if ($key == 'cash') {
				$paymentcode = 'LIQ';
			} elseif ($key == 'cheque') {
				$paymentcode = 'CHQ';
			} elseif ($key == 'card') {
				$paymentcode = 'CB';
			} else {
				dol_print_error(null, 'Value for key = '.$key.' not supported');
				exit;
			}
			$sql .= " AND ".$db->sanitize($paymenttypefield)." = '".$db->escape($paymentcode)."'";

			$resql = $db->query($sql);
			if ($resql) {
				$obj = $db->fetch_object($resql);
				if ($obj) {
					// $theoricalamountforterminal and $theoricalnbofinvoiceforterminal will be used to get the amount for period (cash_calculated, cheque_calculated and card_calculated)
					$theoricalamountforterminal[$terminalid][$key] = $obj->total;
					$theoricalnbofinvoiceforterminal[$terminalid][$key] = $obj->nb;
				}
			} else {
				dol_print_error($db);
			}
		}
	}
}

if ($action == "create" || $action == "start") {
	print load_fiche_titre($langs->trans("CashControl")." - ".$langs->trans("New"), '', 'cash-register');

	if ($action == 'start') {
		// The period ($datestart and $dateend) was defined with the offset of the point of sale
		if (empty(GETPOSTINT('closeday'))) {
			$endperiod = $dateend;
			if ($endperiod >= dol_now()) {
				setEventMessages($langs->trans("CashControlEndDateMustBeBeforeNow"), null, 'errors');
				$action = 'create';
			}
		} else {
			$endperiod = $datestart;
			if ($endperiod >= dol_now() && $mysoc->country_code == 'FR') {	// For other countries we may need to make 2 cash control in the same day (one at opening and one at closing)
				setEventMessages($langs->trans("CashControlEndDayMustNotBeInPast"), null, 'errors');
				$action = 'create';
			}
		}
	}

	print '<form method="POST" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	if ($contextpage == 'takepos') {
		print '<input type="hidden" name="contextpage" value="takepos">';
	}
	if ($action == 'start' && GETPOST('posnumber') != '' && GETPOSTINT('posnumber') != 0 && GETPOSTINT('posnumber') != -1) {
		print '<input type="hidden" name="action" value="add">';
	} elseif ($action == 'close') {
		print '<input type="hidden" name="action" value="valid">';
		print '<input type="hidden" name="id" value="'.$id.'">';
	} else {
		print '<input type="hidden" name="action" value="start">';
	}

	print '<!-- Table to start cash control -->'."\n";
	print '<div class="div-table-responsive-no-min">'."\n";
	print '<table class="noborder centpercent">'."\n";
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans("Module").'</td>';
	print '<td>'.$langs->trans("Terminal").'</td>';
	print '<td>'.$langs->trans("Year").'</td>';
	print '<td>'.$langs->trans("Month").'</td>';
	print '<td>'.$langs->trans("Day").'</td>';
	print '<td>'.$form->textwithpicto($langs->trans("CashControlTZOffset"), $langs->trans("CashControlTZOffsetHelp", getServerTimeZoneString()).'<br><br>'.$langs->trans("CashControlTZOffsetHelpModify")).'</td>';
	print '<td></td>';
	print "</tr>\n";

	$disabled = 0;
	$prefix = 'close';

	print '<tr class="oddeven nohover">';
	print '<td>'.$form->selectarray('posmodule', $arrayofposavailable, GETPOST('posmodule', 'alpha'), (count($arrayofposavailable) > 1 ? 1 : 0)).'</td>';
	print '<td>';

	$arrayofpos = array();
	$numterminals = max(1, getDolGlobalString('TAKEPOS_NUM_TERMINALS'));
	for ($i = 1; $i <= $numterminals; $i++) {
		$nameofterminal = getDolGlobalString("TAKEPOS_TERMINAL_NAME_".$i);
		$arrayofpos[$i] = array('id' => $i, 'label' => (($nameofterminal != "TAKEPOS_TERMINAL_NAME_".$i) ? '#'.$i.' '.$nameofterminal : $i), 'data-html' => (($nameofterminal != "TAKEPOS_TERMINAL_NAME_".$i) ? '#'.$i.' - '.$nameofterminal : $i));
	}
	$selectedposnumber = 0;
	$showempty = 1;
	if (getDolGlobalString('TAKEPOS_NUM_TERMINALS') == '1') {
		$selectedposnumber = 1;
		$showempty = 0;
	} elseif ($contextpage == 'takepos' && !empty($_SESSION['takeposterminal'])) {
		// When opened from TakePOS, the terminal currently used by TakePOS is the default one
		$selectedposnumber = (int) $_SESSION['takeposterminal'];
	}
	print $form->selectarray('posnumber', $arrayofpos, GETPOSTISSET('posnumber') ? GETPOSTINT('posnumber') : $selectedposnumber, $showempty);
	//print '<input name="posnumber" type="text" class="maxwidth50" value="'.(GETPOSTISSET('posnumber')?GETPOST('posnumber', 'alpha'):'0').'">';
	print '</td>';

	// Year
	print '<td>';
	$retstring = '<select'.($disabled ? ' disabled' : '').' class="flat valignmiddle maxwidth75imp" id="'.$prefix.'year" name="'.$prefix.'year">';
	for ($year = $syear - 10; $year < $syear + 10; $year++) {
		$retstring .= '<option value="'.$year.'"'.($year == $syear ? ' selected' : '').'>'.$year.'</option>';
	}
	$retstring .= "</select>\n";
	print $retstring;
	print '</td>';

	// Month
	print '<td>';
	$retstring = '<select'.($disabled ? ' disabled' : '').' class="flat valignmiddle maxwidth75imp" id="'.$prefix.'month" name="'.$prefix.'month">';
	$retstring .= '<option value="0"></option>';
	for ($month = 1; $month <= 12; $month++) {
		$retstring .= '<option value="'.$month.'"'.($month == $smonth ? ' selected' : '').'>';
		$retstring .= dol_print_date(mktime(12, 0, 0, $month, 1, 2000), "%b");
		$retstring .= "</option>";
	}
	$retstring .= "</select>";
	print $retstring;
	print ' '.$form->textwithpicto('', $langs->trans("KeepEmptyForAYearlyControl"));
	print '</td>';

	// Day
	print '<td>';
	$retstring = '<select'.($disabled ? ' disabled' : '').' class="flat valignmiddle maxwidth50imp" id="'.$prefix.'day" name="'.$prefix.'day">';
	$retstring .= '<option value="0" selected>&nbsp;</option>';
	for ($day = 1; $day <= 31; $day++) {
		$retstring .= '<option value="'.$day.'"'.($day == $sday ? ' selected' : '').'>'.$day.'</option>';
	}
	$retstring .= "</select>";
	print $retstring;
	print ' '.$form->textwithpicto('', $langs->trans("KeepEmptyForAMonthlyControl"));
	print '</td>';

	// Offset relative to the time of the server (defined into the setup of the TakePOS module, so not editable here)
	print '<td class="nowraponall">';
	print ($tzoffset < 0 ? '-' : '+').intdiv(abs($tzoffset), 3600).((abs($tzoffset) % 3600) ? ':'.sprintf("%02d", intdiv(abs($tzoffset) % 3600, 60)) : '');
	print '</td>';

	// Button Start
	print '<td>';
	if ($action == 'start' && GETPOST('posnumber') != '' && GETPOSTINT('posnumber') != 0 && GETPOSTINT('posnumber') != -1) {
		print '';
	} else {
		print '<input type="submit" name="add" class="button" value="'.$langs->trans("Start").'">';
	}
	print '</td>';
	print '</table>';
	print '</div>';


	// Table to see/enter balance
	if ($action == 'start' && GETPOST('posnumber') != '' && GETPOSTINT('posnumber') != 0 && GETPOSTINT('posnumber') != -1) {
		$posmodule = GETPOST('posmodule', 'alpha');
		$terminalid = GETPOST('posnumber', 'alpha');

		print '<br>';

		print '<div class="div-table-responsive-no-min">';
		print '<table class="noborder centpercent">';

		print '<tr class="liste_titre">';
		print '<td></td>';
		print '<td class="center">'.$langs->trans("InitialBankBalance");
		print '<br>';
		print '<span class="small opacitymedium">'.$langs->trans("at").' '.dol_print_date($datestart, 'standard', 'gmt').' UTC</span>';
		//print '<br>'.$langs->trans("TheoricalAmount").'<br>'.$langs->trans("RealAmount");
		print '</td>';

		/*
		print '<td align="center" class="hide0" colspan="'.count($arrayofpaymentmode).'">';
		print $langs->trans("AmountAtEndOfPeriod");
		print '</td>';
		*/
		print '<td></td>';
		print '</tr>';

		print '<tr class="liste_titre">';
		print '<td></td>';
		print '<td class="center">'.$langs->trans("Cash");
		//print '<br>'.$langs->trans("TheoricalAmount").'<br>'.$langs->trans("RealAmount");
		print '</td>';
		/*
		$i = 0;
		foreach ($arrayofpaymentmode as $key => $val)
		{
			print '<td align="center"'.($i == 0 ? ' class="hide0"' : '').'>'.$langs->trans($val);
			//print '<br>'.$langs->trans("TheoricalAmount").'<br>'.$langs->trans("RealAmount");
			print '</td>';
			$i++;
		}*/
		print '<td></td>';
		print '</tr>';

		/*print '<tr>';
		// Initial amount
		print '<td>'.$langs->trans("NbOfInvoices").'</td>';
		print '<td class="center">';
		print '</td>';
		// Amount per payment type
		$i = 0;
		foreach ($arrayofpaymentmode as $key => $val)
		{
			print '<td align="center"'.($i == 0 ? ' class="hide0"' : '').'>';
			print $theoricalnbofinvoiceforterminal[$terminalid][$key];
			print '</td>';
			$i++;
		}
		// Save
		print '<td align="center"></td>';
		print '</tr>';
		*/

		print '<tr>';
		// Initial amount
		print '<td>';
		print $form->textwithpicto($langs->trans("TheoricalAmount"), $langs->trans("TheoricalAmountAtOpening"));
		print '</td>';
		print '<td class="center">';
		print price($initialbalanceforterminal[$terminalid]['cash']).'<br>';
		print '</td>';
		// Amount per payment type
		/*$i = 0;
		foreach ($arrayofpaymentmode as $key => $val)
		{
			print '<td align="center"'.($i == 0 ? ' class="hide0"' : '').'>';
			print price($theoricalamountforterminal[$terminalid][$key]).'<br>';
			print '</td>';
			$i++;
		}*/
		// Save
		print '<td></td>';
		print '</tr>';

		print '<tr>';
		print '<td>'.$langs->trans("RealAmount").'</td>';
		// Initial amount
		print '<td class="center">';
		print '<input ';
		if ($action == 'close') {
			print 'disabled '; // To close cash user can't set opening cash
		}
		print 'name="opening" type="text" class="maxwidth100 center" value="';
		if ($action == 'close') {
			$object->fetch($id);
			print $object->opening;
		} else {
			print(GETPOSTISSET('opening') ? price2num(GETPOST('opening', 'alpha')) : price($initialbalanceforterminal[$terminalid]['cash']));
		}
		print '">';
		print '</td>';
		// Amount per payment type
		/*$i = 0;
		foreach ($arrayofpaymentmode as $key => $val)
		{
			print '<td align="center"'.($i == 0 ? ' class="hide0"' : '').'>';
			print '<input ';
			if ($action == 'start') print 'disabled '; // To start cash user only can set opening cash
			print 'name="'.$key.'_amount" type="text"'.($key == 'cash' ? ' autofocus' : '').' class="maxwidth100 center" value="'.GETPOST($key.'_amount', 'alpha').'">';
			print '</td>';
			$i++;
		}*/
		// Save
		print '<td class="center">';
		print '<input type="submit" name="cancel" class="button button-cancel" value="'.$langs->trans("Cancel").'">';
		if ($action == 'start') {
			print '<input type="submit" name="add" class="button button-save" value="'.$langs->trans("Start").'">';
		} elseif ($action == 'close') {
			print '<input type="submit" name="valid" class="button" value="'.$langs->trans("Validate").'">';
		}
		print '</td>';
		print '</tr>';

		print '</table>';
		print '</div>';
	}

	print '</form>';
}

// View
if (empty($action) || $action == "view" || $action == "close") {
	$result = $object->fetch($id);

	if ($result <= 0) {
		$langs->load("errors");
		print $langs->trans("ErrorRecordNotFound");
	} else {
		$head = array();
		$head[0][0] = DOL_URL_ROOT.'/compta/cashcontrol/cashcontrol_card.php?id='.$object->id;
		$head[0][1] = $langs->trans("CashControl");
		$head[0][2] = 'cashcontrol';

		print dol_get_fiche_head($head, 'cashcontrol', $langs->trans("CashControl"), -1, 'account');

		$linkback = '<a href="'.DOL_URL_ROOT.'/compta/cashcontrol/cashcontrol_list.php?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';

		$morehtmlref = '<div class="refidno">';
		$morehtmlref .= '</div>';


		dol_banner_tab($object, 'id', $linkback, 1, 'rowid', 'rowid', $morehtmlref);

		print '<div class="fichecenter">';
		print '<div class="fichehalfleft">';
		print '<div class="underbanner clearboth"></div>';
		print '<table class="border tableforfield centpercent">';

		print '<tr><td class="titlefield nowrap">';
		print $langs->trans("Ref");
		print '</td><td>';
		print $id;
		print '</td></tr>';

		print '<tr><td valign="middle">'.$langs->trans("Module").'</td><td>';
		print $object->posmodule;
		print "</td></tr>";

		print '<tr><td valign="middle">'.$langs->trans("Terminal").'</td><td>';
		print $object->posnumber;
		print "</td></tr>";

		print '<tr><td class="titlefield nowrap">';
		print $langs->trans("DateCreationShort");
		print '</td><td colspan="3">';
		print dol_print_date($object->date_creation, 'dayhour');
		print '</td></tr>';

		print '<tr><td class="nowrap">';
		print $langs->trans("Period");
		print '</td><td>';
		$period = $object->year_close;
		$period .= ($object->month_close ? "-".sprintf("%02d", $object->month_close) : "");
		$period .= ($object->day_close ? "-".sprintf("%02d", $object->day_close) : "");
		print $period;

		//print ' &nbsp;  &nbsp; ';
		$htmltooltip = '';
		$htmltooltip .= '<span class="small opacitymedium">';
		$htmltooltip .= '<div class="width200 inline-block nowraponall">Server TZ ('.getServerTimeZoneString().') :</div>';
		$htmltooltip .= dol_print_date($datestart, 'standard', 'tzserver').' - ';
		$htmltooltip .= dol_print_date($dateend, 'standard', 'tzserver');
		$htmltooltip .= '<br><div class="width200 inline-block">UTC :</div>';
		$htmltooltip .= dol_print_date($datestart, 'standard', 'gmt').' - ';
		$htmltooltip .= dol_print_date($dateend, 'standard', 'gmt');
		$htmltooltip .= '<br><div class="width200 inline-block nowraponall">'.$langs->trans("CashControlLocalDateRange").'</div>';
		$htmltooltip .= dol_print_date($datestart, 'standard', 'tzuserrel').' - ';
		$htmltooltip .= dol_print_date($dateend, 'standard', 'tzuserrel');
		$htmltooltip .= '</span>';
		$htmltooltip .= '<br><br>';
		if ($blockedlogtable) {
			$blockedloglabel = $langs->transnoentitiesnoconv($blockedlogtable == 'blockedlogcert' ? 'Module3210Name' : 'Module3200Name');
			$htmltooltip .= $langs->trans("UsedToSeletRecordOn", $blockedloglabel, MAIN_DB_PREFIX.$db->sanitize($blockedlogtable), $langs->transnoentitiesnoconv("DateCreation"), "date_creation");
		} else {
			$htmltooltip .= $langs->trans("UsedToSeletRecordOn", $langs->transnoentitiesnoconv("Payment"), MAIN_DB_PREFIX."paiement", $langs->transnoentitiesnoconv("DatePayment"), "datep");
		}

		print $form->textwithpicto('', $htmltooltip, 1, 'help', '');
		print '</td></tr>';

		// Other attributes
		$parameters = array('colspan' => ' colspan="2"', 'cols' => '2');
		$reshook = $hookmanager->executeHooks('formObjectOptions', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		print $hookmanager->resPrint;
		if (empty($reshook)) {
			print $object->showOptionals($extrafields, 'create', $parameters);
		}

		if ($object->lifetime_start) {
			print '<tr><td class="titlefield nowrap">';
			print $langs->trans("LifetimeAmount", $langs->transnoentities("AllPaymentModes"));
			print '</td><td colspan="3">';
			print '<span class="amount">'.price($object->card_lifetime + $object->cheque_lifetime + $object->cash_lifetime, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
			print ' &nbsp; <span class="opacitymedium">'.$langs->trans("since").' '.dol_print_date($object->lifetime_start, 'dayhour').' ('.$langs->trans("CashControlClosingTerminal").' '.$object->posnumber.')</span>';
			print '</td></tr>';
		}

		print '</table>';
		print '</div>';

		print '<div class="fichehalfright">';
		print '<div class="underbanner clearboth"></div>';

		print '<table class="noborder paymenttable centpercent">';

		if ($object->status == $object::STATUS_CLOSED) {
			print '<tr class="liste_titre"><td class="liste_titre">'.$langs->trans("Summary").'</td>';
			print '<td class="liste_titre right">'.$langs->trans("InitialBankBalance").'</td>';
			print '<td class="liste_titre right">'.$langs->trans("Sales").'</td>';
			print '<td class="liste_titre right">'.$langs->trans("EndBankBalance").'</td>';
			print "</tr>";

			foreach ($arrayofpaymentmode as $key => $val) {
				$newkey = $key.'_declared';
				if (!property_exists($object, $key)) {
					continue;
				}

				$realamountforpaymentmode = $object->$key;
				$declaredamountforpaymentmode = $object->$newkey;

				print '<tr>';
				print '<td class="">'.$langs->trans($val).'</td>';
				print '<td class="right">';
				if ($key == 'cash') {
					print '<span class="amount">'.price($object->opening, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
				}
				print '</td>';
				print '<td class="right">';
				if ($realamountforpaymentmode) {
					print '<span class="amount">'.($realamountforpaymentmode >= 0 ? '+' : '').price($realamountforpaymentmode, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
				}
				print '</td>';
				print '<td class="right">';
				$calcamount = (($key == 'cash' ? $object->opening : 0) + $realamountforpaymentmode);
				print '<span class="amount">'.price($calcamount, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
				//print '</span>';
				//print '<span class="amount';
				if ($calcamount != $declaredamountforpaymentmode) {
					//print ' error';
					print img_picto($langs->trans("Declared").': '.$declaredamountforpaymentmode, 'warning');
				}
				//print '">';


				print '</td>';
				print '</tr>';
			}
		}

		print "</table>\n";

		print '</div></div>';
		print '<div class="clearboth"></div>';

		print dol_get_fiche_end();

		if ($action != 'close') {
			print '<div class="tabsAction">';

			// Print ticket
			print '<div class="inline-block divButAction"><a target="_blank" rel="noopener noreferrer" class="butAction" href="report.php?id='.((int) $id).'">'.$langs->trans('PrintReport').'</a></div>';

			// Print ticket (no detail)
			print '<div class="inline-block divButAction"><a target="_blank" rel="noopener noreferrer" class="butAction" href="report.php?id='.((int) $id).'&summaryonly=1">'.$langs->trans('PrintReportNoDetail').'</a></div>';

			// Close or logical deletion
			if ($object->status == CashControl::STATUS_DRAFT) {
				print '<div class="inline-block divButAction"><a class="butAction" href="'.$_SERVER["PHP_SELF"].'?id='.((int) $id).'&action=close&token='.newToken().'&contextpage='.$contextpage.'">'.$langs->trans('Close').'</a></div>';

				print '<div class="inline-block divButAction">'.dolGetButtonAction($langs->trans('Delete'), $langs->trans('Delete'), 'delete', $_SERVER["PHP_SELF"].'?id='.((int) $id).'&action=delete&token='.newToken(), '', true, array('attr' => array('class' => 'reposition'))).'</div>'."\n";
			} else {
				if (!isALNERunningVersion()) {
					if ($permissiontoreopen) {
						print '<div class="inline-block divButAction"><a class="butAction" href="'.$_SERVER["PHP_SELF"].'?id='.((int) $id).'&action=reopen&token='.newToken().'">'.$langs->trans('ReOpen').'</a></div>';
					} else {
						print '<div class="inline-block divButAction"><a class="butActionRefused" href="#" title="'.dolPrintHTMLForAttribute($langs->trans("NotEnoughPermissions")).'">'.$langs->trans('ReOpen').'</a></div>';
					}
				}
			}

			print '</div>';

			if ($contextpage != 'takepos') {
				// Add ifram of report
				print '<center><iframe src="'.DOL_URL_ROOT.'/compta/cashcontrol/report.php?id='.$id.'" width="60%" height="800"></iframe></center>';
			}
		} else {
			print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" name="formclose">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			if ($contextpage == 'takepos') {
				print '<input type="hidden" name="contextpage" value="takepos">';
			}
			if ($action == 'start' && GETPOST('posnumber') != '' && GETPOSTINT('posnumber') != 0 && GETPOSTINT('posnumber') != -1) {
				print '<input type="hidden" name="action" value="add">';
			} elseif ($action == 'close') {
				print '<input type="hidden" name="action" value="valid">';
				print '<input type="hidden" name="id" value="'.$id.'">';
			} else {
				print '<input type="hidden" name="action" value="start">';
			}

			// Table to see/enter balance
			if (($action == 'start' && GETPOST('posnumber') != '' && GETPOST('posnumber') != '' && GETPOST('posnumber') != '-1') || $action == 'close') {
				$posmodule = $object->posmodule;
				$terminalid = $object->posnumber;

				print '<br>';

				print '<!-- section to enter declared mount -->';
				print '<div class="div-table-responsive-no-min">';
				print '<table class="noborder centpercent">';

				print '<tr class="liste_titre">';
				print '<td></td>';
				print '<td class="center">'.$langs->trans("InitialBankBalance");
				print '<br>';
				print '<span class="small opacitymedium">'.$langs->trans("at").' '.dol_print_date($datestart, 'standard', 'gmt').' UTC</span>';
				print '</td>';

				print '<td align="center" class="hide0" colspan="'.count($arrayofpaymentmode).'">';
				print $langs->trans("AmountAtEndOfPeriod");
				print '<br>';
				print '<span class="small opacitymedium">'.$langs->trans("at").' '.dol_print_date($dateend, 'standard', 'gmt').' UTC</span>';
				print '</td>';
				print '<td></td>';
				print '</tr>';

				print '<tr class="liste_titre">';
				print '<td></td>';
				print '<td class="center">'.$langs->trans("Cash");
				//print '<br>'.$langs->trans("TheoricalAmount").'<br>'.$langs->trans("RealAmount");
				print '</td>';
				$i = 0;
				foreach ($arrayofpaymentmode as $key => $val) {
					print '<td class="center'.($i == 0 ? ' hide0' : '').'">'.$langs->trans($val);
					//print '<br>'.$langs->trans("TheoricalAmount").'<br>'.$langs->trans("RealAmount");
					print '</td>';
					$i++;
				}
				print '<td></td>';
				print '</tr>';

				print '<tr>';
				// Initial amount
				print '<td>'.$langs->trans("NbOfPayments").'</td>';
				print '<td class="center">';
				print '</td>';
				// Amount per payment type
				$i = 0;
				foreach ($arrayofpaymentmode as $key => $val) {
					print '<td class="center'.($i == 0 ? ' hide0' : '').'">';
					print $theoricalnbofinvoiceforterminal[$terminalid][$key];
					print '</td>';
					$i++;
				}
				// Save
				print '<td align="center"></td>';
				print '</tr>';

				print '<tr>';
				// Initial amount
				print '<td>'.$langs->trans("TheoricalAmount").'</td>';
				print '<td class="center">';
				print price($initialbalanceforterminal[$terminalid]['cash']).'<br>';
				print '</td>';

				// Amount calculated per payment type (field cash_calculated, cheque_calculated, card_calculated)
				$i = 0;
				foreach ($arrayofpaymentmode as $key => $val) {
					print '<td class="smallheight center'.($i == 0 ? ' hide0' : '').'">';
					if ($key == 'cash') {
						print price($object->opening + $theoricalamountforterminal[$terminalid][$key]).'<br>';
						print '<span class="opacitymedium small">('.price($object->opening).' + '.price($theoricalamountforterminal[$terminalid][$key]).')</span>';
					} else {
						print price($theoricalamountforterminal[$terminalid][$key]).'<br>';
					}
					print '<input type="hidden" name="'.$key.'_calculated" value="'.$theoricalamountforterminal[$terminalid][$key].'">';
					print '</td>';
					$i++;
				}

				// Save
				print '<td align="center"></td>';
				print '</tr>';


				print '<tr>';
				print '<td>'.$langs->trans("RealAmount").'</td>';

				// Initial amount
				print '<td class="center">';
				print '<input ';
				if ($action == 'close') {
					print 'disabled '; // To close cash user can't set opening cash
				}
				print 'name="opening" type="text" class="maxwidth100 center" value="';
				if ($action == 'close') {
					$object->fetch($id);
					print $object->opening;
				} else {
					print(GETPOSTISSET('opening') ? price2num(GETPOST('opening', 'alpha')) : price($initialbalanceforterminal[$terminalid]['cash']));
				}
				print '">';
				print '</td>';

				// Amount per payment type
				$i = 0;
				foreach ($arrayofpaymentmode as $key => $val) {
					print '<td class="center '.($i == 0 ? ' hide0' : '').'">';
					print '<input ';
					if ($action == 'start') {
						print 'disabled '; // To start cash user only can set opening cash
					}
					print 'name="'.$key.'_amount" type="text"'.($key == 'cash' ? ' autofocus' : '').' class="maxwidth100 center" value="';
					$suggestedvalue = '';
					if ($key == 'cash') {
						$suggestedvalue = price($object->opening + $theoricalamountforterminal[$terminalid][$key]);
					} else {
						$suggestedvalue = price($theoricalamountforterminal[$terminalid][$key]);
					}
					print GETPOSTISSET($key.'_amount') ? GETPOST($key.'_amount', 'alpha') : $suggestedvalue;
					print '">';
					print '</td>';
					$i++;
				}

				// Save
				print '<td class="center">';
				print '<input type="submit" name="cancel" class="button button-cancel" value="'.$langs->trans("Cancel").'">';
				if ($action == 'start') {
					print '<input type="submit" name="add" class="button button-save" value="'.$langs->trans("Save").'">';
				} elseif ($action == 'close') {
					print '<input type="submit" name="valid" class="button" value="'.$langs->trans("Close").'">';
				}
				print '</td>';
				print '</tr>';

				print '</table>';
				print '</div>';
			}

			print '</form>';
		}
	}
}

// End of page
llxFooter();
$db->close();
