#!/usr/bin/env php
<?php
/* Copyright (C) 2026 Laurent Destailleur <eldy@users.sourceforge.net>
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
 *
 * DO NOT RUN THIS SCRIPT ON A PRODUCTION INSTANCE.
 */

/**
 * \file       test/other/certif.php
 * \ingroup    test
 * \brief      Tool to prepare environment and run certification tests of the
 *             Unalterable Log (blockedlog) and TakePOS, as described into
 *             test/other/plan.md.
 *
 * Usage: php test/other/certif.php actionname [blockedlog|blockedlogcert] [param=value ...]
 * Usage: php test/other/certif.php --help
 *
 * The parameter blockedlog or blockedlogcert, placed after the action name, is provided
 * only for the actions working on the unalterable log (see action help for the list).
 * It is mandatory for them and has no default value.
 *
 * Actions test0 to test7 are the steps of test/other/plan.md. Each one is
 * a chaining of unit actions that can also be run alone.
 */

$sapi_type = php_sapi_name();
$script_file = basename(__FILE__);
$path = dirname(__FILE__).'/';

// Test if batch mode
if (substr($sapi_type, 0, 3) == 'cgi') {
	echo "Error: You are using PHP for CGI. To execute ".$script_file." from command line, you must use PHP for CLI mode.\n";
	exit(1);
}

require __DIR__.'/../../htdocs/master.inc.php';

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/cashcontrol/class/cashcontrol.class.php';
require_once DOL_DOCUMENT_ROOT.'/blockedlog/class/blockedlog.class.php';
require_once DOL_DOCUMENT_ROOT.'/blockedlogcert/class/blockedlogcert.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/utils.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

$version = DOL_VERSION;

// Global variables provided by the Dolibarr environment
global $db, $conf, $langs, $user, $mysoc;

// Load a technical user with all permissions
$ret = $user->fetch('', 'admin');
if ($ret <= 0) {
	echo 'A user with login "admin" and all permissions must exist to use this script.'."\n";
	exit(1);
}
$user->getRights();

$langs->loadLangs(array('main', 'bills', 'cashdesk', 'admin'));


/*
 * Functions
 */

/**
 * Print a line to stdout
 *
 * @param string $s Content
 * @return void
 */
function output($s = '')
{
	print $s."\n";
}

/**
 * Print a result step line
 *
 * @param int|bool 	$ok		1=OK, 0=KO
 * @param string 	$label	Label of the step
 * @param string 	$detail	Detail of the step
 * @return int
 */
function printresult($ok, $label, $detail = '')
{
	print '['.($ok ? ' OK ' : 'FAIL').'] '.$label.($detail != '' ? ' - '.$detail : '')."\n";
	return $ok ? 0 : 1;
}

/**
 * Return value of a parameter received on command line
 *
 * @param array<string,string>	$params		Array of params
 * @param string				$key		Key
 * @param string				$default	Default value
 * @return string
 */
function getparam($params, $key, $default = '')
{
	return (isset($params[$key]) && $params[$key] !== '') ? $params[$key] : $default;
}

/**
 * Return the name of the unalterable log module to work on ('blockedlog' or 'blockedlogcert'),
 * from the command line parameter placed after the action name (or the param module=).
 * There is no default value: the module must be provided explicitly.
 *
 * @param array<string,string>	$params		Command line parameters
 * @return string							Module name or empty string if not provided or invalid
 */
function getBlockedLogModule($params)
{
	$module = getparam($params, 'module');
	if ($module != 'blockedlog' && $module != 'blockedlogcert') {
		output("Error: the module to work on must be provided explicitly, with the parameter");
		output("blockedlog or blockedlogcert placed after the action name (or with the param module=blockedlog|blockedlogcert).");
		return '';
	}
	return $module;
}

/**
 * Return a BlockedLog or BlockedLogCert object for the unalterable log module to work on
 *
 * @param string	$module	Module name ('blockedlog' or 'blockedlogcert')
 * @return BlockedLog|BlockedLogCert
 */
function getBlockedLogObject($module)
{
	global $db;

	if ($module == 'blockedlogcert') {
		return new BlockedLogCert($db);
	}
	return new BlockedLog($db);
}

/**
 * Return the registration number of the unalterable log module (hash of the registration of the instance)
 *
 * @param string	$module		Module name ('blockedlog' or 'blockedlogcert')
 * @return string		Registration number or empty string if module unknown
 */
function getRegistrationNumber($module)
{
	if ($module == 'blockedlogcert') {
		return getHashUniqueIdOfRegistrationCert();
	}
	if ($module == 'blockedlog') {
		return getHashUniqueIdOfRegistration();
	}
	return '';
}

/**
 * Return the parameters of a database operation, completed with the values of htdocs/conf/conf.php
 *
 * @param array<string,string>	$params		Command line parameters
 * @return array<string,string>				Parameters with keys db, port, login and pass set
 */
function getDatabaseParams($params)
{
	// $conf->db->pass is unset by master.inc.php, so the password is read from the conf.php variable
	global $conf, $dolibarr_main_db_pass;

	$newparams = $params;
	$newparams['db'] = getparam($params, 'db', (string) $conf->db->name);
	$newparams['port'] = getparam($params, 'port', (string) $conf->db->port);
	$newparams['login'] = getparam($params, 'login', (string) $conf->db->user);
	$newparams['pass'] = getparam($params, 'pass', empty($dolibarr_main_db_pass) ? '' : (string) $dolibarr_main_db_pass);

	return $newparams;
}

/**
 * Show a summary of the parameters of a database operation and ask for a confirmation
 *
 * @param string				$title		Title of the operation
 * @param array<string,string>	$params		Parameters returned by getDatabaseParams()
 * @param string[]				$extralines	Other lines to show into the summary
 * @return bool								True if the user confirmed
 */
function confirmDatabaseOperation($title, $params, $extralines = array())
{
	global $conf;

	output("--- ".$title);
	output("  Dump file : ".dirname(DOL_DOCUMENT_ROOT).'/dev/initdemo/'.getparam($params, 'dump'));
	output("  Database  : ".$params['db']);
	output("  Port      : ".($params['port'] != '' ? $params['port'] : '3306 (default)'));
	output("  Login     : ".$params['login']);
	output("  Password  : ".($params['pass'] != '' ? '*****' : '(none)'));
	foreach ($extralines as $extraline) {
		output("  ".$extraline);
	}
	// The shell scripts have no host parameter, they always connect to the local server
	if (!in_array($conf->db->host, array('', 'localhost', '127.0.0.1'))) {
		output("  Warning: the database server used is the local one, not the host '".$conf->db->host."' of conf.php");
	}
	print "Do you confirm ? (y/N) ";
	$answer = dol_strtolower(trim((string) fgets(STDIN)));

	return in_array($answer, array('y', 'yes', 'o', 'oui'));
}

/**
 * Execute an OS command using Dolibarr method and return number of errors
 *
 * @param string			$command			Command to execute
 * @param string			$label				Label of the command for output
 * @param string|string[]	$sensitivevalues	Value or array of values (password...) included into the command, to hide in the logs
 * @return int
 */
function execOSCommand($command, $label, $sensitivevalues = array())
{
	global $db, $conf;

	$utils = new Utils($db);
	$outputfile = (empty($conf->admin->dir_temp) ? DOL_DATA_ROOT.'/admin/temp' : $conf->admin->dir_temp);
	dol_mkdir($outputfile);
	$result = $utils->executeCLI($command, $outputfile.'/certif.out', 0, null, 1, null, $sensitivevalues);
	if (!is_array($result) || $result['result'] < 0) {
		return printresult(0, $label, (is_array($result) ? ((string) $result['error'] != '' ? $result['error'] : 'command failed') : 'command failed'));
	}
	$output = trim((string) $result['output']);
	printresult(1, $label, ($output != '' ? dol_trunc($output, 200) : ''));
	if ($output != '') {
		output($output);
	}
	return 0;
}

/**
 * Return the payment mode code (LIQ, CB, CHQ) from its common name
 *
 * @param string $paymentmode Payment mode name: cash, cheque, card
 * @return string	Code or empty string if unknown
 */
function getPaymentModeCode($paymentmode)
{
	if ($paymentmode == 'cash') {
		return 'LIQ';
	} elseif ($paymentmode == 'cheque') {
		return 'CHQ';
	} elseif ($paymentmode == 'card') {
		return 'CB';
	}
	return '';
}

/**
 * Return id of payment mode from its code
 *
 * @param string $code Payment mode code (LIQ, CB, CHQ)
 * @return int		Id or 0 if not found
 */
function getPaymentModeId($code)
{
	global $db;

	$sql = "SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code = '".$db->escape($code)."'";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return (int) $obj->id;
		}
	}
	return 0;
}

/**
 * Return bank account id to use for a payment mode and a POS terminal
 *
 * @param string $code			Payment mode code (LIQ, CB, CHQ)
 * @param int 	$terminalid		Id of POS terminal
 * @return int		Bank account id or 0
 */
function getBankAccountIdForPaymentMode($code, $terminalid)
{
	$constant = '';
	if ($code == 'LIQ') {
		$constant = 'CASHDESK_ID_BANKACCOUNT_CASH'.((int) $terminalid);
	} elseif ($code == 'CB') {
		$constant = 'CASHDESK_ID_BANKACCOUNT_CB'.((int) $terminalid);
	} elseif ($code == 'CHQ') {
		$constant = 'CASHDESK_ID_BANKACCOUNT_CHEQUE'.((int) $terminalid);
	}
	if ($constant != '') {
		return getDolGlobalInt($constant);
	}
	return 0;
}

/**
 * Return id of a default thirdparty for POS sales (the CASHDESK one or first customer)
 *
 * @param int $terminalid Id of POS terminal
 * @return int	Thirdparty id or 0 if not found
 */
function getDefaultThirdpartyForPos($terminalid)
{
	global $db, $conf;

	$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.((int) $terminalid));
	if ($socid > 0) {
		return (int) $socid;
	}

	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."societe";
	$sql .= " WHERE entity IN (".getEntity('societe').") AND client IN (1, 3)";
	$sql .= " ORDER BY rowid ASC";
	$sql = $db->plimit(1, 0, $sql);
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return (int) $obj->rowid;
		}
	}
	return 0;
}

/**
 * Return last blockedlog record signature for an object
 *
 * @param string	$module		Module name ('blockedlog' or 'blockedlogcert')
 * @param string	$element	Element ('facture', 'payment', ...)
 * @param int		$fk_object	Id of object
 * @return string	Signature or empty string
 */
function getBlockedLogSignature($module, $element, $fk_object)
{
	global $db, $conf;

	$sql = "SELECT signature FROM ".MAIN_DB_PREFIX.$module;
	$sql .= " WHERE element = '".$db->escape($element)."' AND fk_object = ".((int) $fk_object);
	$sql .= " AND entity = ".((int) $conf->entity);
	$sql .= " ORDER BY rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return $obj->signature;
		}
	}
	return '';
}

/**
 * Build the text content of a ticket for an invoice
 *
 * @param Facture	$invoice	Invoice object
 * @param string	$module		Module name ('blockedlog' or 'blockedlogcert'), empty to use the active module
 * @return string	Content of ticket
 */
function buildTicket($invoice, $module = '')
{
	global $conf, $langs, $mysoc;

	$ticket = '';

	$ticket .= $mysoc->name."\n";
	if ($mysoc->address) {
		$ticket .= $mysoc->address."\n";
	}
	$ticket .= "\n";
	$ticket .= dol_print_date($invoice->date, 'day')."\n";
	$ticket .= $langs->trans("Invoice")." ".$invoice->ref."\n";
	$ticket .= "------------------------------\n";
	foreach ($invoice->lines as $line) {
		$ticket .= $line->desc." x ".(empty($line->qty) ? 1 : $line->qty)." : ".price($line->total_ttc)."\n";
	}
	$ticket .= "------------------------------\n";
	$ticket .= $langs->trans("Total")." : ".price($invoice->total_ttc)."\n";
	$ticket .= $langs->trans("RemainToPay")." : ".price($invoice->getRemainToPay())."\n";

	if ($module == '') {
		if (isModEnabled('blockedlogcert')) {
			$module = 'blockedlogcert';
		} elseif (isModEnabled('blockedlog')) {
			$module = 'blockedlog';
		}
	}
	$signature = '';
	if ($module != '') {
		$signature = getBlockedLogSignature($module, 'facture', $invoice->id);
	}
	if ($signature != '' && isModEnabled($module)) {
		$registrationnumber = getRegistrationNumber($module);
		$ticket .= "------------------------------\n";
		$langs->load('blockedlog');
		$ticket .= $langs->trans("RegistrationNumber").": ".dol_trunc($registrationnumber, 10)."\n";
		$ticket .= "Log signature: ".$signature."\n";
	}

	return $ticket;
}

/**
 * Return path of directory where certif artifacts (tickets) are stored
 *
 * @return string
 */
function getCertifOutputDir()
{
	$dir = DOL_DATA_ROOT.'/certif';
	dol_mkdir($dir);
	return $dir;
}

/**
 * Return the CashControl object matching a year/month/day period
 *
 * @param int 	$year	Year
 * @param int 	$month	Month (0 for a whole year)
 * @param int 	$day	Day (0 for a whole month)
 * @return CashControl|null	Object or null if not found
 */
function findCashControl($year, $month, $day)
{
	global $db, $conf;

	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."pos_cash_fence";
	$sql .= " WHERE year_close = ".((int) $year);
	$sql .= " AND month_close ".($month > 0 ? "= ".((int) $month) : "IS NULL");
	$sql .= " AND day_close ".($day > 0 ? "= ".((int) $day) : "IS NULL");
	$sql .= " AND entity = ".((int) $conf->entity);
	$sql .= " ORDER BY rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			$cashcontrol = new CashControl($db);
			if ($cashcontrol->fetch((int) $obj->rowid) > 0) {
				return $cashcontrol;
			}
		}
	}
	return null;
}

/**
 * Recalculate the cash/card/cheque amounts of a period and store them into the object
 *
 * @param CashControl $cashcontrol Object
 * @return int		0 if OK, >0 if KO
 */
function computeCashControlAmounts($cashcontrol)
{
	global $db, $conf;

	$period = $cashcontrol->getPeriodStartAndEnd();
	$dates = $period[0];
	$datee = $period[1];
	$posmodule = $cashcontrol->posmodule;
	$posnumber = $cashcontrol->posnumber;

	$arrayofmode = array('cash' => 'LIQ', 'card' => 'CB', 'cheque' => 'CHQ');

	$error = 0;
	foreach ($arrayofmode as $modename => $modecode) {
		$sql = "SELECT SUM(pf.amount) as total, COUNT(*) as nb";
		$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."facture as f,";
		$sql .= " ".MAIN_DB_PREFIX."paiement as p, ".MAIN_DB_PREFIX."c_paiement as cp";
		$sql .= " WHERE pf.fk_facture = f.rowid AND p.rowid = pf.fk_paiement AND cp.id = p.fk_paiement";
		$sql .= " AND f.module_source = '".$db->escape($posmodule)."'";
		$sql .= " AND f.pos_source = '".$db->escape($posnumber)."'";
		$sql .= " AND p.entity = ".((int) $conf->entity);
		$sql .= " AND p.datep >= '".$db->idate($dates, 'tzserver')."'";
		$sql .= " AND p.datep <= '".$db->idate($datee, 'tzserver')."'";
		$sql .= " AND cp.code = '".$db->escape($modecode)."'";

		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			$cashcontrol->$modename = (float) price2num((float) $obj->total);
		} else {
			$error++;
			dol_syslog("certif.php: SQL error ".$db->lasterror(), LOG_ERR);
		}
	}

	return $error;
}

/*
 * Unit actions
 */

/**
 * Action: status - Show current status of the certification environment
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_status($params)
{
	global $db, $conf, $langs, $user, $mysoc;

	output("Dolibarr ".DOL_VERSION." - entity ".((int) $conf->entity));
	output("Server date: ".dol_print_date(dol_now(), 'dayhourrfc')." (this is the date seen by Dolibarr)");
	output("Database: ".$db->database_name);
	output("Documents dir: ".DOL_DATA_ROOT);
	output("Company: ".((!empty($mysoc->name)) ? $mysoc->name : '(no name)').", country: ".((!empty($mysoc->country_code)) ? $mysoc->country_code : '(not set)').((!empty($mysoc->country)) ? " (".$mysoc->country.")" : ""));
	output("Module takepos: ".(isModEnabled('takepos') ? "enabled" : "disabled"));

	// State of the unalterable log modules
	$arrayofmodules = array('blockedlog', 'blockedlogcert');
	foreach ($arrayofmodules as $module) {
		// Version of the unalterable log module (each module has its own constant, so the versions of the 2 modules are dissociated)
		if ($module == 'blockedlogcert') {
			include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/versionmod.inc.php';
			$versionofmodule = constant('BLOCKEDLOGCERT_VERSION');
		} else {
			include_once DOL_DOCUMENT_ROOT.'/blockedlog/versionmod.inc.php';
			$versionofmodule = constant('BLOCKEDLOG_VERSION');
		}

		output("");
		output("----- Module ".$module." -----");
		output("Module ".$module.": ".(isModEnabled($module) ? "enabled" : "disabled")." - ".($versionofmodule ?: 'unknown'));

		if ($module == 'blockedlogcert') {
			$block = new BlockedLogCert($db);
		} else {
			$block = new BlockedLog($db);
		}

		// State of the registration of the instance (data recorded locally and push to the registration server)
		$prefix = dol_strtoupper($module).'_REGISTRATION_';
		$suffix = ($module == 'blockedlogcert' ? 'REGISTRATIONCERT' : 'REGISTRATION');
		$registrationname = getDolGlobalString($prefix.'NAME');
		$registrationemail = getDolGlobalString($prefix.'EMAIL');
		$registrationidprof1 = getDolGlobalString($prefix.'IDPROF1');
		$registrationidprof2 = getDolGlobalString($prefix.'IDPROF2');
		$registrationokdate = getDolGlobalString('MAIN_FIRST_'.$suffix.'_OK_DATE');
		$registrationokid = getDolGlobalString('MAIN_FIRST_'.$suffix.'_OK_ID');
		$registrationkodate = getDolGlobalString('MAIN_LAST_'.$suffix.'_KO_DATE');
		$registrationdatadone = ($registrationname != '' && $registrationemail != '' && $registrationidprof1 != '');

		if ($registrationdatadone && $registrationokdate != '') {
			$registrationstate = 'done (data recorded and pushed to the registration server)';
		} elseif ($registrationdatadone) {
			$registrationstate = 'partially done (isRegistrationDataSaved is true, push to the registration server not done or in error)';
		} else {
			$registrationstate = 'not done';
		}
		output("Registration: ".$registrationstate);
		output("  - Registration number (hash of the registration): ".getRegistrationNumber($module));
		if ($registrationdatadone) {
			output("  - Name: ".$registrationname);
			output("  - Email: ".$registrationemail);
			output("  - IdProf1 (SIREN): ".$registrationidprof1.(($registrationidprof2 != '') ? " - IdProf2 (SIRET): ".$registrationidprof2 : ''));
			$registrationaddress = getDolGlobalString($prefix.'ADDRESS');
			$registrationzip = getDolGlobalString($prefix.'ZIP');
			$registrationtown = getDolGlobalString($prefix.'TOWN');
			$registrationcountrycode = getDolGlobalString($prefix.'COUNTRY_CODE');
			output("  - Address: ".(($registrationaddress != '') ? $registrationaddress.', ' : '').(($registrationzip != '') ? $registrationzip.' ' : '').$registrationtown.(($registrationcountrycode != '') ? ', '.$registrationcountrycode : ''));
			$registrationtel = getDolGlobalString($prefix.'TEL');
			output("  - Tel: ".(($registrationtel != '') ? $registrationtel : '(not recorded)'));
		}
		output("  - Push to the registration server: ".(($registrationokdate != '') ? "OK, accepted on ".$registrationokdate.(($registrationokid != '') ? " with id ".$registrationokid : '') : "not done"));
		if ($registrationkodate != '') {
			output("  - Last failed push to the registration server: ".$registrationkodate);
		}

		// Check the table of the module exists (it may not exist if module was never installed)
		$sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX.$module;
		$resql = $db->query($sql);
		if (!$resql) {
			output("Unalterable log: table ".MAIN_DB_PREFIX.$module." does not exist (module never installed)");
		} else {
			$obj = $db->fetch_object($resql);
			$nbofrecords = $obj->nb;
			$lastrecordinfo = '';
			if ($nbofrecords > 0) {
				$lastrecord = $block->getLastRecord();
				if (is_array($lastrecord) && $lastrecord['id'] > 0) {
					$lastrecordinfo = " (last record: rowid=".$lastrecord['id']." signature=".dol_trunc($lastrecord['signature'], 16)."...)";
				}
			}
			output("Unalterable log: ".$nbofrecords." records".$lastrecordinfo);
		}

		$lockfile = $block->getEndOfChainFlagFile();
		$lockcontent = '';
		if (dol_is_file($lockfile)) {
			$lockcontent = trim(file_get_contents($lockfile));
		}
		// The flag content is encrypted with the local dolcrypt key, so we decode it to make it readable
		$lockdecoded = (preg_match('/^dolcrypt/', $lockcontent) ? dolDecrypt($lockcontent) : $lockcontent);
		output("End of chain flag file: ".$lockfile." -> ".($lockcontent ? "exists, content: ".($lockdecoded ?: dol_trunc($lockcontent, 96)) : "does not exist"));

		// The end of chain flag can be stored into the database instead of a file
		$sql = "SELECT value FROM ".MAIN_DB_PREFIX."const";
		$sql .= " WHERE name = '".$db->escape(basename($lockfile))."' AND entity = ".((int) $conf->entity);
		$lockdbcontent = '';
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj) {
				$lockdbcontent = $obj->value;
			}
		}
		$lockdbdecoded = (preg_match('/^dolcrypt/', $lockdbcontent) ? dolDecrypt($lockdbcontent) : $lockdbcontent);
		output("End of chain flag db: ".($lockdbcontent ? "found, content: ".($lockdbdecoded ?: dol_trunc($lockdbcontent, 96)) : "not found"));
		output("Pour vérifier la chaine: certif.php checksignature ".$module);
	}

	// Last cash controls
	output("");
	output("----- Cash controls -----");
	$sql = "SELECT rowid, ref, status, year_close, month_close, day_close, date_creation";
	$sql .= " FROM ".MAIN_DB_PREFIX."pos_cash_fence";
	$sql .= " WHERE entity = ".((int) $conf->entity);
	$sql .= " ORDER BY rowid DESC";
	$sql .= $db->plimit(5);
	$resql = $db->query($sql);
	if (!$resql) {
		output("Cash controls: table ".MAIN_DB_PREFIX."pos_cash_fence does not exist or is not readable");
	} else {
		$i = 0;
		while ($obj = $db->fetch_object($resql)) {
			$i++;
			$period = $obj->year_close.(($obj->month_close > 0) ? '-'.sprintf("%02d", $obj->month_close) : '').(($obj->day_close > 0) ? '-'.sprintf("%02d", $obj->day_close) : '');
			output("Cash control: id=".$obj->rowid." ref=".$obj->ref." period=".$period." status=".($obj->status ? "closed" : "draft")." date=".dol_print_date($db->jdate($obj->date_creation), 'dayhourrfc'));
		}
		if (!$i) {
			output("No cash control found");
		}
	}

	return 0;
}

/**
 * Action: help - Show the usage and all available actions
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_help($params)
{
	output("certif.php - Tool to help certification testing of the Unalterable Log and TakePOS.");
	output("");
	output("Usage: php test/other/certif.php actionname [blockedlog|blockedlogcert] [param=value ...]");
	output("Usage: php test/other/certif.php --help");
	output("");
	output("The parameter blockedlog or blockedlogcert, placed after the action name, is provided only");
	output("for the actions working on the unalterable log. It is mandatory for them (no default):");
	output("purge_data, purge_log, forceyear_log, resetmodule, resetregistration, checksignature, checkcashcontrol,");
	output("exportarchive, controlarchive, test1. The composite actions test0 to testall need it too.");
	output("");
	output("Status:");
	output("  status                Show the current status of the environment (date, modules, log, cash controls).");
	output("");
	output("Environment preparation - database:");
	output("  reloaddemo            Reload the demo database. Params: dump=, db=, port=, login=, pass=, resetdocumentdir=0 (default)");
	output("  reloaddemo24          Reload the demo database of v24. Params: db=, port=, login=, pass=, resetdocumentdir=0 (default)");
	output("  savedemo              Save the current database into a dump. Params: dump=, db=, port=, login=, pass=");
	output("  purge_data            Delete all data created after a date. Params: date=YYYY-MM-DD");
	output("  genfilelist           Regenerate the file footprint list (dev/build/generate_filelist_xml.php release=auto).");
	output("");
	output("Environment preparation - immutable logs:");
	output("  purge_log             Delete all records of the unalterable log and its end of chain flag file.");
	output("  forceyear_log         Force the dates of the unalterable log records onto a given year (breaks signatures). Params: year=");
	output("  resetmodule           Disable the unalterable log module (modBlockedLog or modBlockedLogCert).");
	output("                        Params: force=0 (default, 1 to disable even if the log was already used)");
	output("  resetregistration     Delete the registration data of the unalterable log module (*_REGISTRATION_* constants).");
	output("  resetcountry          Change the country of the company (used to test the behaviors that depend on the country).");
	output("                        Params: country=XX (2 letters country code, mandatory).");
	output("");
	output("Environment preparation - server date:");
	output("  setdate               Force the date of the server (need root, stop NTP, restart web server).");
	output("                        Params: date=\"YYYY-MM-DD HH:MM:SS\", fixsessions=1 (default), restartapache=1 (default)");
	output("  restoredate           Restore the real date from NTP. Params: restartapache=1 (default)");
	output("                        When going in past, user sessions before date are invalidated by setdate (flagdelsessionsbefore).");
	output("");
	output("Business operations:");
	output("  createsale            Create n sales with optional payment like TakePOS or backoffice does.");
	output("                        Params: payment=cash|cheque|card (optional, no payment if absent), amount= (default 10), n= (default 1),");
	output("                        source=takepos|backoffice (default takepos), terminal= (default 1),");
	output("                        shortpay= (default 0, amount missing from the payment), socid= (optional)");
	output("                        The action fails if a cash control is closed for the period.");
	output("  addpayment            Add a payment on an existing invoice. Params: invoiceid=, payment=cash|cheque|card,");
	output("                        amount= (default = remain to pay)");
	output("  deletepayment         Reopen the invoice and delete a payment. Params: invoiceid=, paymentid=");
	output("  printticket           Generate the ticket of an invoice into a file for manual check. Params: invoiceid=");
	output("  sendticket            Send the ticket of an invoice by email. Params: invoiceid=, email=");
	output("  createcreditnote      Create a credit note on an invoice and convert it into a discount.");
	output("                        Params: invoiceid=, amount= (default = total of the source invoice),");
	output("                        convert=1 (default, also create the usable discount), validate=1 (default)");
	output("  creatediscount        Create a commercial discount for a third party.");
	output("                        Params: socid= (or invoiceid= for the invoice customer), amount= (default 10),");
	output("                        desc= (default Commercial discount), tva_tx= (default 0), price_base_type=HT|TTC (default TTC)");
	output("  consumediscount       Consume a commercial discount or a credit note on an invoice. Params: invoiceid=, discountid=");
	output("                        Commercial discount: draft invoice and invoice line; credit note: validated invoice and payment");
	output("  createcashcontrol     Create a cash control for a period. Params: year=, month= (0 for a year), day= (0 for a month),");
	output("                        posmodule=takepos (default), posnumber=1 (default), opening=0 (default)");
	output("  closecashcontrol      Compute the amounts of the period and close a cash control. Params: id= or year= month= day=");
	output("");
	output("Checks:");
	output("  checksignature        Check the whole chain of signatures of the unalterable log, and that");
	output("                        sum of payments = sum of invoiced. Params: checkbalance=1 (default)");
	output("  checkcashcontrol      Check the perpetual amounts of a cash control (fence vs payments vs blockedlog).");
	output("                        Params: id= or year= month= day=");
	output("");
	output("Archive:");
	output("  exportarchive         Export the unalterable log of a month into a CSV archive. Params: year=, month=");
	output("  controlarchive        Read an exported archive file and check it. Params: file=");
	output("");
	output("Composite actions (steps of test/other/plan.md, each one chains the unit actions above):");
	output("  test0                 Load demo database and delete all data from 2025-01-01.");
	output("                        Params: dump=, db=, port=, login=, pass=, date=2025-01-01 (default),");
	output("                        cleanblockedlog=1 (default, 0 to skip the purge of the unalterable log done with purge_log)");
	output("  test1                 Set date to 2025-01-15 and enable the Unalterable Log.");
	output("  test2                 Set date to 2025-01-16, create sales, print and send tickets, check log.");
	output("                        Params: n=3 (nb of sales of each type), email= (to send the ticket)");
	output("  test3                 Set date to 2025-02-05, cash controls closed, sales refused on closed period, reopen, reclose.");
	output("  test4                 Set date to 2025-03-05, sale paid minus 0.01, credit note consumed into the sale.");
	output("  test5                 Set date to 2025-03-15, sale paid by card, delete payment, pay by cash, export archive.");
	output("  test6                 Set date to 2025-04-05, redo a cash control.");
	output("  test7                 Set date to 2025-04-15, create a sale and do a full credit note.");
	output("  testall               Run test0 to test7 in sequence. Stops at first failure. Params: force=1 to continue on failure.");
	output("");
	output("Example: php test/other/certif.php createsale payment=cash amount=15 n=3 source=takepos");
	output("");
	return 0;
}

/**
 * Action: setdate - Force the date of the server
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_setdate($params)
{
	global $db, $conf;

	$date = getparam($params, 'date');
	if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $date)) {
		output("Error: param date= is required with format YYYY-MM-DD or \"YYYY-MM-DD HH:MM:SS\".");
		return 1;
	}
	$fixsessions = (getparam($params, 'fixsessions', '1') != '0');
	$restartapache = (getparam($params, 'restartapache', '1') != '0');

	$nbko = 0;

	output("--- Setting server date to ".$date." (root privileges required)");
	$nbko += execOSCommand('timedatectl set-ntp false', 'Stop NTP');
	$nbko += execOSCommand('timedatectl set-time "'.$date.'"', 'Set date to '.$date);
	$nbko += execOSCommand('timedatectl status', 'Date status');

	if ($fixsessions) {
		$sql = "UPDATE ".MAIN_DB_PREFIX."user SET flagdelsessionsbefore = NULL WHERE flagdelsessionsbefore IS NOT NULL";
		$resql = $db->query($sql);
		$nbko += printresult(($resql ? 1 : 0), 'Invalidate user sessions before date removed (flagdelsessionsbefore)');
	}

	if ($restartapache) {
		$nbko += execOSCommand('systemctl restart apache2', 'Restart web server');
	}

	output("--- Reminder: reload the TakePOS page in the browser after a setdate (old session may be cached).");
	return $nbko;
}

/**
 * Action: restoredate - Restore the real date from NTP
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_restoredate($params)
{
	$restartapache = (getparam($params, 'restartapache', '1') != '0');

	$nbko = 0;
	output("--- Restoring server date from NTP");
	$nbko += execOSCommand('timedatectl set-ntp true', 'Restart NTP');
	$nbko += execOSCommand('timedatectl status', 'Date status');
	if ($restartapache) {
		$nbko += execOSCommand('systemctl restart apache2', 'Restart web server');
	}
	return $nbko;
}

/**
 * Action: reloaddemo - Reload the demo database
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_reloaddemo($params)
{
	$resetdocumentdir = (getparam($params, 'resetdocumentdir', '0') != '0');

	$dbparams = getDatabaseParams($params);
	$dump = getparam($dbparams, 'dump');

	if ($dump == '' || $dbparams['db'] == '') {
		output("Error: param dump= is required, and db= if no database is defined into htdocs/conf/conf.php.");
		output("Example: php test/other/certif.php reloaddemo dump=mysqldump_dolibarr_24.0.0.sql");
		return 1;
	}

	if ($resetdocumentdir) {
		$extraline = "Documents : ".DOL_DATA_ROOT." will be DELETED and recreated with the demo files";
	} else {
		$extraline = "Documents : ".DOL_DATA_ROOT." is kept (add resetdocumentdir=1 to recreate it with the demo files)";
	}
	if (!confirmDatabaseOperation("Reload of the demo database", $dbparams, array($extraline))) {
		output("Canceled.");
		return 1;
	}

	$script = dirname(DOL_DOCUMENT_ROOT).'/dev/initdemo/initdemo.sh';

	// Arguments of the script are positional, so they are all given, even if empty
	$command = 'bash '.escapeshellarg($script).' confirm '.escapeshellarg($dump).' '.escapeshellarg($dbparams['db']);
	$command .= ' '.escapeshellarg($dbparams['port']).' '.escapeshellarg($dbparams['login']).' '.escapeshellarg($dbparams['pass']);
	$command .= ' '.($resetdocumentdir ? 'yes' : 'no');

	output("--- Reloading demo database (dump ".$dump.")");
	return execOSCommand($command, 'Reload demo database', $dbparams['pass']);
}

/**
 * Action: reloaddemo24 - Reload the demo database from the dump of v24
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_reloaddemo24($params)
{
	$newparams = $params;
	$newparams['dump'] = 'mysqldump_dolibarr_24.0.0.sql';

	return action_reloaddemo($newparams);
}

/**
 * Action: savedemo - Save the current database into a dump
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_savedemo($params)
{
	$dbparams = getDatabaseParams($params);
	$dump = getparam($dbparams, 'dump');

	if ($dump == '' || $dbparams['db'] == '') {
		output("Error: param dump= is required, and db= if no database is defined into htdocs/conf/conf.php.");
		return 1;
	}

	if (!confirmDatabaseOperation("Save of the database into a dump", $dbparams)) {
		output("Canceled.");
		return 1;
	}

	$script = dirname(DOL_DOCUMENT_ROOT).'/dev/initdemo/savedemo.sh';

	// Arguments of the script are positional, so they are all given, even if empty
	$command = 'bash '.escapeshellarg($script).' '.escapeshellarg($dump).' '.escapeshellarg($dbparams['db']);
	$command .= ' '.escapeshellarg($dbparams['port']).' '.escapeshellarg($dbparams['login']).' '.escapeshellarg($dbparams['pass']);

	output("--- Saving demo database into dump ".$dump);
	return execOSCommand($command, 'Save demo database', $dbparams['pass']);
}

/**
 * Action: purge_data - Delete all data created after a date
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_purge_data($params)
{
	global $db, $conf;

	$date = getparam($params, 'date');
	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		output("Error: param date= is required with format YYYY-MM-DD.");
		return 1;
	}
	$datestart = dol_stringtotime($date.' 00:00:00', 1);

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}

	$nbko = 0;

	// Delete in reverse dependency order
	$arrayofsql = array(
		$module => "DELETE FROM ".MAIN_DB_PREFIX.$module." WHERE date_creation >= '".$db->idate($datestart)."'",
		'pos_cash_fence' => "DELETE FROM ".MAIN_DB_PREFIX."pos_cash_fence WHERE entity = ".((int) $conf->entity)." AND date_creation >= '".$db->idate($datestart)."'",
		'bank_url' => "DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank IN (SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE dateo >= '".$db->idate($datestart)."')",
		'bank' => "DELETE FROM ".MAIN_DB_PREFIX."bank WHERE dateo >= '".$db->idate($datestart)."'",
		'paiement_facture' => "DELETE FROM ".MAIN_DB_PREFIX."paiement_facture WHERE fk_paiement IN (SELECT rowid FROM ".MAIN_DB_PREFIX."paiement WHERE entity = ".((int) $conf->entity)." AND datep >= '".$db->idate($datestart)."')",
		'paiement' => "DELETE FROM ".MAIN_DB_PREFIX."paiement WHERE entity = ".((int) $conf->entity)." AND datep >= '".$db->idate($datestart)."'",
		'facturedet_extrafields' => "DELETE FROM ".MAIN_DB_PREFIX."facturedet_extrafields WHERE fk_object IN (SELECT fd.rowid FROM ".MAIN_DB_PREFIX."facturedet as fd, ".MAIN_DB_PREFIX."facture as f WHERE fd.fk_facture = f.rowid AND f.entity = ".((int) $conf->entity)." AND f.datec >= '".$db->idate($datestart)."')",
		'facturedet' => "DELETE FROM ".MAIN_DB_PREFIX."facturedet WHERE fk_facture IN (SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity = ".((int) $conf->entity)." AND datec >= '".$db->idate($datestart)."')",
		'facture_extrafields' => "DELETE FROM ".MAIN_DB_PREFIX."facture_extrafields WHERE fk_object IN (SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity = ".((int) $conf->entity)." AND datec >= '".$db->idate($datestart)."')",
		'facture' => "DELETE FROM ".MAIN_DB_PREFIX."facture WHERE entity = ".((int) $conf->entity)." AND datec >= '".$db->idate($datestart)."'",
		'discounts' => "DELETE FROM ".MAIN_DB_PREFIX."discounts WHERE fk_facture_source IN (SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity = ".((int) $conf->entity)." AND datec >= '".$db->idate($datestart)."')",
	);

	output("--- Purging data created after ".$date);
	foreach ($arrayofsql as $table => $sql) {
		$resql = $db->query($sql);
		if ($resql) {
			$nbdeleted = $db->affected_rows($resql);
			printresult(1, 'Purge table '.$table, $nbdeleted.' records deleted');
		} else {
			$nbko += printresult(0, 'Purge table '.$table, $db->lasterror());
		}
	}

	return $nbko;
}

/**
 * Action: purge_log - Delete all records of the unalterable log
 * The module worked on is the one of the parameter blockedlog or blockedlogcert, placed after the action name
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_purge_log($params)
{
	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}
	return purgeBlockedLog($module);
}

/**
 * Delete all records of the unalterable log of a module and its end of chain flag
 *
 * @param string	$module		Module name ('blockedlog' or 'blockedlogcert')
 * @return int
 */
function purgeBlockedLog($module)
{
	global $db, $conf;

	$nbko = 0;

	$sql = "DELETE FROM ".MAIN_DB_PREFIX.$module;
	$resql = $db->query($sql);
	if ($resql) {
		printresult(1, 'Delete '.$module.' records', $db->affected_rows($resql).' records deleted');
	} else {
		$nbko += printresult(0, 'Delete '.$module.' records', $db->lasterror());
	}

	$block = getBlockedLogObject($module);
	$nbko += cleanEndOfChainFlag($block->getEndOfChainFlagFile());

	return $nbko;
}

/**
 * Delete the end of chain flag of a blockedlog chain.
 * The flag is stored into the .end file if option BLOCKEDLOG_END_FLAG_IN_A_FILE (or BLOCKEDLOGCERT_...)
 * is defined, else into a constant of llx_const named with the basename of the .end file.
 * Both storages are cleaned to cover the 2 cases.
 *
 * @param string $lockfile Path of end of chain flag file
 * @return int
 */
function cleanEndOfChainFlag($lockfile)
{
	global $db, $conf;

	$nbko = 0;

	if (dol_is_file($lockfile)) {
		$result = dol_delete_file($lockfile);
		$nbko += printresult($result, 'Delete end of chain flag file', $lockfile);
	}

	// When the *_END_FLAG_IN_A_FILE option is not defined, the flag is stored into a llx_const constant
	$result = dolibarr_del_const($db, dol_basename($lockfile), $conf->entity);
	if ($result < 0) {
		$nbko += printresult(0, 'Delete end of chain flag constant', dol_basename($lockfile));
	} elseif ($result > 0) {
		printresult(1, 'Delete end of chain flag constant', dol_basename($lockfile));
	}

	return $nbko;
}

/**
 * Action: forceyear_log - Force the dates of the unalterable log records onto a given year
 * The module worked on is the one of the parameter blockedlog or blockedlogcert, placed after the action name
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_forceyear_log($params)
{
	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}
	return forceYearBlockedLogTable($module, $module, $params);
}

/**
 * Force the dates of the records of a blockedlog table onto a given year
 *
 * @param string	$table		Table name without prefix ('blockedlog' or 'blockedlogcert')
 * @param string	$label		Label of table for output
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function forceYearBlockedLogTable($table, $label, $params)
{
	global $db;

	$year = (int) getparam($params, 'year');
	if ($year < 2000) {
		output("Error: param year= is required.");
		return 1;
	}

	$sql = "UPDATE ".MAIN_DB_PREFIX.$db->escape($table)." SET";
	$sql .= " date_object = STR_TO_DATE(CONCAT('".$db->escape((string) $year)."-', DATE_FORMAT(date_object, '%m-%d')), '%Y-%m-%d'),";
	$sql .= " date_creation = STR_TO_DATE(CONCAT('".$db->escape((string) $year)."-', DATE_FORMAT(date_creation, '%m-%d')), '%Y-%m-%d')";

	$resql = $db->query($sql);
	if ($resql) {
		printresult(1, 'Force '.$label.' dates to year '.$year, $db->affected_rows($resql).' records updated');
	} else {
		printresult(0, 'Force '.$label.' dates to year '.$year, $db->lasterror());
		return 1;
	}

	output("Warning: changing dates breaks the stored signatures of modified lines.");
	output("Use this only to prepare test data, then clean the log with action purge_log.");
	return 0;
}

/**
 * Action: resetmodule - Disable the unalterable log module
 * The module worked on is the one of the parameter blockedlog or blockedlogcert, placed after the action name
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_resetmodule($params)
{
	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}
	$modulename = ($module == 'blockedlogcert' ? 'modBlockedLogCert' : 'modBlockedLog');
	$options = (getparam($params, 'force', '0') != '0' ? 'forcedisable' : '');

	$result = unActivateModule($modulename, 1, $options);
	return printresult(($result == ''), 'Disable module '.$modulename, ($result == '' ? '' : $result));
}

/**
 * Action: resetregistration - Delete the registration data of the unalterable log module
 * Also delete the result of the push of registration (MAIN_FIRST_REGISTRATION[CERT]_OK_*, MAIN_LAST_REGISTRATION[CERT]_KO_DATE).
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_resetregistration($params)
{
	global $db, $conf;

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}

	$suffix = ($module == 'blockedlogcert' ? 'REGISTRATIONCERT' : 'REGISTRATION');

	$sql = "DELETE FROM ".MAIN_DB_PREFIX."const";
	$sql .= " WHERE entity = ".((int) $conf->entity);
	$sql .= " AND (name LIKE '".$db->escape(dol_strtoupper($module))."\\_REGISTRATION\\_%'";
	$sql .= " OR name IN ('MAIN_FIRST_".$suffix."_OK_DATE', 'MAIN_FIRST_".$suffix."_OK_ID', 'MAIN_LAST_".$suffix."_KO_DATE'))";
	$resql = $db->query($sql);
	if (!$resql) {
		return printresult(0, 'Delete registration data of '.$module, $db->lasterror());
	}
	return printresult(1, 'Delete registration data of '.$module, $db->affected_rows($resql).' constants deleted');
}

/**
 * Action: resetcountry - Change the country of the company
 * The country is used to test the behaviors that depend on the country (registration, LNE restrictions)
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_resetcountry($params)
{
	global $db, $conf;

	$countrycode = dol_strtoupper(getparam($params, 'country'));
	if (!preg_match('/^[A-Z]{2}$/', $countrycode)) {
		output("Error: param country= is required with a 2 letters country code (example: country=FR).");
		return 1;
	}

	$sql = "SELECT rowid, code, label FROM ".MAIN_DB_PREFIX."c_country";
	$sql .= " WHERE code = '".$db->escape($countrycode)."'";
	$resql = $db->query($sql);
	if (!$resql) {
		return printresult(0, 'Search country '.$countrycode, $db->lasterror());
	}
	$obj = $db->fetch_object($resql);
	if (!$obj) {
		output("Error: country code ".$countrycode." not found into table ".MAIN_DB_PREFIX."c_country.");
		return 1;
	}

	// The country of the company is stored into the constant MAIN_INFO_SOCIETE_COUNTRY with format 'id:code:label'
	// (same update than the one done by the page blockedlog/admin/registration.php)
	$result = dolibarr_set_const($db, "MAIN_INFO_SOCIETE_COUNTRY", $obj->rowid.':'.$obj->code.':'.$obj->label, 'chaine', 0, '', $conf->entity);
	if ($result <= 0) {
		return printresult(0, 'Set country of the company to '.$countrycode, $db->lasterror());
	}
	return printresult(1, 'Set country of the company to '.$countrycode, $obj->rowid.':'.$obj->code.':'.$obj->label);
}

/**
 * Action: genfilelist - Regenerate the file footprint list
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_genfilelist($params)
{
	$script = dirname(DOL_DOCUMENT_ROOT).'/dev/build/generate_filelist_xml.php';
	$release = getparam($params, 'release', 'auto');
	output("--- Regenerating file footprints list");
	return execOSCommand('php '.$script.' release='.$release, 'Generate filelist');
}

/**
 * Action: createsale - Create a sale with optional payment like TakePOS or backoffice does
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_createsale($params)
{
	global $db, $conf, $user, $langs;

	$paymentmode = getparam($params, 'payment');
	$paymentcode = getPaymentModeCode($paymentmode);
	if ($paymentmode != '' && $paymentcode == '') {
		output("Error: param payment= must be cash, cheque or card.");
		return 1;
	}
	$withpayment = ($paymentcode != '');
	$paymentlabel = ($withpayment ? $paymentmode : 'no payment');
	$amount = (float) price2num(getparam($params, 'amount', '10'));
	$n = max(1, (int) getparam($params, 'n', '1'));
	$source = getparam($params, 'source', 'takepos');
	$terminalid = (int) getparam($params, 'terminal', '1');
	$shortpay = (float) price2num(getparam($params, 'shortpay', '0'));
	$socid = (int) getparam($params, 'socid', '0');

	if ($source != 'takepos' && $source != 'backoffice') {
		output("Error: param source= must be takepos or backoffice.");
		return 1;
	}
	if ($socid <= 0) {
		$socid = getDefaultThirdpartyForPos($terminalid);
	}
	if ($socid <= 0) {
		output("Error: no thirdparty found. Set param socid= or constant CASHDESK_ID_THIRDPARTY".$terminalid.".");
		return 1;
	}

	$paiementid = 0;
	$bankaccount = 0;
	if ($withpayment) {
		$paiementid = getPaymentModeId($paymentcode);
		if ($paiementid <= 0) {
			output("Error: payment mode code ".$paymentcode." not found into table c_paiement.");
			return 1;
		}
		$bankaccount = getBankAccountIdForPaymentMode($paymentcode, $terminalid);
		if ($bankaccount <= 0) {
			output("Error: no bank account found for payment mode ".$paymentcode.". Set constant CASHDESK_ID_BANKACCOUNT_".strtoupper($paymentcode).$terminalid.".");
			return 1;
		}
	}

	$nbko = 0;
	$idscreated = array();

	for ($i = 1; $i <= $n; $i++) {
		$error = 0;

		$soc = new Societe($db);
		if ($soc->fetch($socid) <= 0) {
			output("Error: thirdparty ".$socid." not found.");
			return 1;
		}

		// Create draft invoice
		$invoice = new Facture($db);
		$invoice->socid = $socid;
		$invoice->type = Facture::TYPE_STANDARD;
		$invoice->date = dol_now();
		if ($source == 'takepos') {
			$invoice->module_source = 'takepos';
			$invoice->pos_source = (string) $terminalid;
		}
		$invoiceid = $invoice->create($user);
		if ($invoiceid <= 0) {
			$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - create invoice', $invoice->error.' '.implode(', ', $invoice->errors));
			continue;
		}
		$invoice->fetch($invoiceid);

		// Add a free line
		$desc = ($source == 'takepos' ? 'TakePOS certification sale' : 'Backoffice certification sale');
		$result = $invoice->addline($desc, $amount, 1, 0);
		if ($result <= 0) {
			$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - add line', $invoice->error.' '.implode(', ', $invoice->errors));
			continue;
		}
		$invoice->fetch($invoiceid);

		// Validate
		$result = $invoice->validate($user);
		if ($result < 0) {
			$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - validate invoice', $invoice->error.' '.implode(', ', $invoice->errors));
			continue;
		}
		$invoice->fetch($invoiceid);

		// Add the payment
		$remaintopay = $invoice->getRemainToPay();
		$amountofpayment = price2num($remaintopay - $shortpay);
		if ($withpayment && $amountofpayment > 0) {
			$payment = new Paiement($db);
			$payment->datepaye = dol_now();
			$payment->fk_account = $bankaccount;
			$payment->amounts[$invoice->id] = $amountofpayment;
			$payment->paiementid = $paiementid;
			$payment->paiementcode = $paymentcode;
			$payment->num_payment = '';
			$result = $payment->create($user);
			if ($result <= 0) {
				$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - create payment', $payment->error.' '.implode(', ', $payment->errors));
				$error++;
			} else {
				$result = $payment->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankaccount, '', '');
				if ($result < 0) {
					$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - record payment into bank', $payment->error.' '.implode(', ', $payment->errors));
					$error++;
				}
			}
		}

		if (!$error && $withpayment) {
			$invoice->fetch($invoiceid);
			$remaintopay = $invoice->getRemainToPay();
			if (abs($remaintopay) < 0.001) {
				$result = $invoice->setPaid($user);
				if ($result < 0) {
					$nbko += printresult(0, 'Sale '.$i.'/'.$n.' - set paid', $invoice->error.' '.implode(', ', $invoice->errors));
					$error++;
				}
			}
		}

		if (!$error) {
			$invoice->fetch($invoiceid);
			$idscreated[] = $invoice->id;
			$invoiceurl = dol_buildpath('/compta/facture/card.php', 3).'?id='.((int) $invoice->id);
			printresult(1, 'Sale '.$i.'/'.$n.' ('.$source.', '.$paymentlabel.')', $invoice->ref.' - '.$invoiceurl.' id='.$invoice->id.' paid='.price($invoice->total_ttc).' remain='.price($invoice->getRemainToPay()));
		}
	}

	output("IDs of invoices created: ".(count($idscreated) > 0 ? implode(', ', $idscreated) : 'none'));
	return $nbko;
}

/**
 * Action: addpayment - Add a payment on an existing invoice
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_addpayment($params)
{
	global $db, $user;

	$invoiceid = (int) getparam($params, 'invoiceid');
	if ($invoiceid <= 0) {
		output("Error: param invoiceid= is required.");
		return 1;
	}
	$paymentmode = getparam($params, 'payment', 'cash');
	$paymentcode = getPaymentModeCode($paymentmode);
	$terminalid = (int) getparam($params, 'terminal', '1');

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}

	$paiementid = getPaymentModeId($paymentcode);
	$bankaccount = (int) getparam($params, 'bankaccount', (string) getBankAccountIdForPaymentMode($paymentcode, $terminalid));
	if ($paiementid <= 0 || $bankaccount <= 0) {
		output("Error: payment mode or bank account not found for payment mode ".$paymentcode.".");
		return 1;
	}

	$amountofpayment = (float) price2num(getparam($params, 'amount', (string) $invoice->getRemainToPay()));
	if ($amountofpayment <= 0) {
		output("Error: amount must be positive.");
		return 1;
	}

	$payment = new Paiement($db);
	$payment->datepaye = dol_now();
	$payment->fk_account = $bankaccount;
	$payment->amounts[$invoice->id] = $amountofpayment;
	$payment->paiementid = $paiementid;
	$payment->paiementcode = $paymentcode;
	$result = $payment->create($user);
	if ($result <= 0) {
		return printresult(0, 'Add payment on invoice '.$invoice->ref, $payment->error.' '.implode(', ', $payment->errors));
	}
	$result = $payment->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankaccount, '', '');
	if ($result < 0) {
		return printresult(0, 'Record payment into bank', $payment->error.' '.implode(', ', $payment->errors));
	}

	$invoice->fetch($invoiceid);
	$remaintopay = $invoice->getRemainToPay();
	if (abs($remaintopay) < 0.001) {
		$result = $invoice->setPaid($user);
		if ($result < 0) {
			return printresult(0, 'Set invoice paid', $invoice->error.' '.implode(', ', $invoice->errors));
		}
		$invoice->fetch($invoiceid);
	}
	$invoiceurl = dol_buildpath('/compta/facture/card.php', 3).'?id='.((int) $invoice->id);
	return printresult(1, 'Add payment on invoice '.$invoice->ref.' - '.$invoiceurl, 'paymentid='.$payment->id.' amount='.price($amountofpayment).' remain='.price($invoice->getRemainToPay()));
}

/**
 * Action: deletepayment - Reopen the invoice and delete a payment
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_deletepayment($params)
{
	global $db, $user;

	$paymentid = (int) getparam($params, 'paymentid');
	if ($paymentid <= 0) {
		output("Error: param paymentid= is required.");
		return 1;
	}
	$invoiceid = (int) getparam($params, 'invoiceid');

	$nbko = 0;

	if ($invoiceid > 0) {
		$invoice = new Facture($db);
		if ($invoice->fetch($invoiceid) <= 0) {
			output("Error: invoice ".$invoiceid." not found.");
			return 1;
		}
		if ($invoice->paye || $invoice->status == $invoice::STATUS_CLOSED) {
			$result = $invoice->setUnpaid($user);
			$nbko += printresult(($result >= 0), 'Reopen invoice '.$invoice->ref);
		}
	}

	$payment = new Paiement($db);
	if ($payment->fetch($paymentid) <= 0) {
		output("Error: payment ".$paymentid." not found.");
		return 1 + $nbko;
	}
	$result = $payment->delete($user);
	$nbko += printresult(($result > 0), 'Delete payment '.$paymentid, ($result > 0 ? '' : $payment->error.' '.implode(', ', $payment->errors)));

	return $nbko;
}

/**
 * Action: printticket - Generate the ticket of an invoice into a file
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_printticket($params)
{
	global $db, $user;

	$invoiceid = (int) getparam($params, 'invoiceid');
	if ($invoiceid <= 0) {
		output("Error: param invoiceid= is required.");
		return 1;
	}

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}

	$ticket = buildTicket($invoice);

	$result = $invoice->call_trigger('DOC_PREVIEW', $user);
	if ($result < 0) {
		return printresult(0, 'Print ticket of invoice '.$invoice->ref, $invoice->error.' '.implode(', ', $invoice->errors));
	}
	if ($invoice->status == Facture::STATUS_CLOSED) {
		$sql = "UPDATE ".MAIN_DB_PREFIX."facture SET pos_print_counter = pos_print_counter + 1";
		$sql .= " WHERE rowid = ".((int) $invoice->id);
		$resql = $db->query($sql);
		if (!$resql) {
			return printresult(0, 'Update print counter of invoice '.$invoice->ref, $db->lasterror());
		}
		$invoice->pos_print_counter += 1;
	}

	$dir = getCertifOutputDir();
	$file = $dir.'/ticket-'.dol_sanitizeFileName($invoice->ref).'.txt';
	file_put_contents($file, $ticket);
	dolChmod($file, '0664');

	output($ticket);
	output("Ticket written into file: ".$file);
	output("MANUAL CHECK: check the mentions on the ticket (company, registration number, signature) and that event DOC_PREVIEW appears into the log.");
	return 0;
}

/**
 * Action: sendticket - Send the ticket of an invoice by email
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_sendticket($params)
{
	global $db, $conf, $langs, $user;

	$invoiceid = (int) getparam($params, 'invoiceid');
	$email = getparam($params, 'email');
	if ($invoiceid <= 0 || $email == '') {
		output("Error: params invoiceid= and email= are required.");
		return 1;
	}

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}

	$ticket = buildTicket($invoice);
	$from = getDolGlobalString('MAIN_MAIL_EMAIL_FROM', 'noreply@localhost');
	$subject = $langs->trans("Invoice")." ".$invoice->ref;

	$mailfile = new CMailFile($subject, $email, $from, $ticket);
	$result = $mailfile->sendfile();
	if (!$result) {
		return printresult(0, 'Send ticket by email to '.$email, $mailfile->error.' '.implode(', ', $mailfile->errors));
	}

	$invoice->context['email_from'] = $from;
	$invoice->context['email_to'] = $email;
	$invoice->context['email_msgid'] = $mailfile->msgid;

	$sql = "UPDATE ".MAIN_DB_PREFIX."facture SET email_sent_counter = email_sent_counter + 1";
	$sql .= " WHERE rowid = ".((int) $invoice->id);
	$resql = $db->query($sql);
	if ($resql) {
		$invoice->email_sent_counter += 1;
	}

	$result = $invoice->call_trigger('BILL_SENTBYMAIL', $user);
	if ($result < 0) {
		return printresult(0, 'Send ticket by email to '.$email, $invoice->error.' '.implode(', ', $invoice->errors));
	}
	printresult(1, 'Send ticket by email to '.$email, $invoice->ref);
	output("MANUAL CHECK: check the email is received and that event BILL_SENTBYMAIL appears into the log.");
	return 0;
}

/**
 * Action: createcreditnote - Create a credit note on an invoice
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_createcreditnote($params)
{
	global $db, $user, $langs;

	$invoiceid = (int) getparam($params, 'invoiceid');
	if ($invoiceid <= 0) {
		output("Error: param invoiceid= is required.");
		return 1;
	}
	$validate = (getparam($params, 'validate', '1') != '0');
	$convert = (getparam($params, 'convert', '1') != '0');

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}
	$amount = (float) price2num(getparam($params, 'amount', (string) abs((float) $invoice->total_ttc)));

	$nbko = 0;

	// Create the credit note with one free line
	$creditnote = new Facture($db);
	$creditnote->socid = $invoice->socid;
	$creditnote->type = Facture::TYPE_CREDIT_NOTE;
	$creditnote->fk_facture_source = $invoice->id;
	$creditnote->pos_source = $invoice->pos_source;
	$creditnote->module_source = $invoice->module_source;
	$creditnote->date = dol_now();
	$creditnoteid = $creditnote->create($user);
	if ($creditnoteid <= 0) {
		return printresult(0, 'Create credit note on invoice '.$invoice->ref, $creditnote->error.' '.implode(', ', $creditnote->errors));
	}
	$creditnote->fetch($creditnoteid);

	$result = $creditnote->addline('Credit note from '.$invoice->ref, $amount, 1, 0);
	if ($result <= 0) {
		return printresult(0, 'Add line into credit note', $creditnote->error.' '.implode(', ', $creditnote->errors));
	}
	$creditnote->fetch($creditnoteid);

	if ($validate) {
		$result = $creditnote->validate($user);
		if ($result < 0) {
			return printresult(0, 'Validate credit note', $creditnote->error.' '.implode(', ', $creditnote->errors));
		}
		$creditnote->fetch($creditnoteid);
	}
	$creditnoteurl = dol_buildpath('/compta/facture/card.php', 3).'?id='.((int) $creditnote->id);
	printresult(1, 'Create credit note on invoice '.$invoice->ref, $creditnote->ref.' - '.$creditnoteurl.' id='.$creditnote->id.' total='.price($creditnote->total_ttc));

	// Convert the credit note into a usable discount
	if ($convert && $validate) {
		$discount = new DiscountAbsolute($db);
		$discount->description = '(CREDIT_NOTE)';
		$discount->fk_soc = $creditnote->socid;
		$discount->socid = $creditnote->socid;
		$discount->fk_facture_source = $creditnote->id;
		$discount->amount_ht = abs((float) $creditnote->total_ht);
		$discount->amount_tva = abs((float) $creditnote->total_tva);
		$discount->amount_ttc = abs((float) $creditnote->total_ttc);
		$discount->total_ht = abs((float) $creditnote->total_ht);
		$discount->total_tva = abs((float) $creditnote->total_tva);
		$discount->total_ttc = abs((float) $creditnote->total_ttc);
		$discount->tva_tx = 0;
		$discountid = $discount->create($user);
		if ($discountid <= 0) {
			return printresult(0, 'Convert credit note into discount', $discount->error.' '.implode(', ', $discount->errors));
		}
		printresult(1, 'Convert credit note into discount', 'discountid='.$discountid);

		// Close the credit note
		$result = $creditnote->setPaid($user);
		$nbko += printresult(($result >= 0), 'Set credit note paid', $creditnote->ref);
		output("IDs: creditnoteid=".$creditnote->id." discountid=".$discountid);
	} else {
		output("IDs: creditnoteid=".$creditnote->id);
	}

	return $nbko;
}

/**
 * Action: creatediscount - Create a commercial discount for a third party
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_creatediscount($params)
{
	global $db, $user;

	$socid = (int) getparam($params, 'socid', '0');
	$invoiceid = (int) getparam($params, 'invoiceid', '0');
	$invoice = null;
	if ($invoiceid > 0) {
		$invoice = new Facture($db);
		if ($invoice->fetch($invoiceid) <= 0) {
			output("Error: invoice ".$invoiceid." not found.");
			return 1;
		}
		if ($socid <= 0) {
			$socid = (int) $invoice->socid;
		} elseif ($invoice->socid != $socid) {
			output("Error: invoice customer does not match the requested thirdparty.");
			return 1;
		}
	}
	if ($socid <= 0) {
		output("Error: param socid= or invoiceid= is required.");
		return 1;
	}

	$amount = (float) price2num(getparam($params, 'amount', '10'));
	if ($amount <= 0) {
		output("Error: amount must be positive.");
		return 1;
	}
	$desc = getparam($params, 'desc', 'Commercial discount');
	$vatrate = getparam($params, 'tva_tx', '0');
	$pricebasetype = dol_strtoupper(getparam($params, 'price_base_type', 'TTC'));
	if (!in_array($pricebasetype, array('HT', 'TTC'), true)) {
		output("Error: param price_base_type= must be HT or TTC.");
		return 1;
	}

	$soc = new Societe($db);
	if ($soc->fetch($socid) <= 0) {
		output("Error: thirdparty ".$socid." not found.");
		return 1;
	}
	$discountid = $soc->set_remise_except($amount, $user, $desc, $vatrate, 0, $pricebasetype);
	if ($discountid <= 0) {
		return printresult(0, 'Create commercial discount for thirdparty '.$socid, $soc->error.' '.implode(', ', $soc->errors));
	}

	$detail = 'discountid='.$discountid;
	if (is_object($invoice)) {
		$invoiceurl = dol_buildpath('/compta/facture/card.php', 3).'?id='.((int) $invoice->id);
		$detail .= ' invoice='.$invoice->ref.' - '.$invoiceurl;
	}
	$detail .= ' amount='.price($amount).' '.$pricebasetype.' description='.$desc;
	return printresult(1, 'Create commercial discount for thirdparty '.$socid, $detail);
}

/**
 * Action: consumediscount - Consume a commercial discount or a credit note on an invoice
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_consumediscount($params)
{
	global $db, $user;

	$invoiceid = (int) getparam($params, 'invoiceid');
	$discountid = (int) getparam($params, 'discountid');
	if ($invoiceid <= 0 || $discountid <= 0) {
		output("Error: params invoiceid= and discountid= are required.");
		return 1;
	}

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}
	$discount = new DiscountAbsolute($db);
	if ($discount->fetch($discountid) <= 0 || !empty($discount->discount_type)) {
		output("Error: discount ".$discountid." not found.");
		return 1;
	}
	if ($discount->fk_soc != $invoice->socid) {
		output("Error: credit does not belong to the customer of the invoice.");
		return 1;
	}
	$isdepositcredit = (strpos((string) $discount->description, '(DEPOSIT)') === 0 && !getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS'));
	$iscommercialdiscount = (empty($discount->fk_facture_source) || $isdepositcredit);
	if ($iscommercialdiscount) {
		if ($invoice->status != Facture::STATUS_DRAFT || $invoice->type == Facture::TYPE_CREDIT_NOTE || $invoice->type == Facture::TYPE_DEPOSIT) {
			output("Error: invoice must be a draft and not a credit note or a down payment invoice.");
			return 1;
		}
	} elseif ($invoice->status != Facture::STATUS_VALIDATED || $invoice->type == Facture::TYPE_CREDIT_NOTE) {
		output("Error: invoice must be validated, unpaid and not a credit note.");
		return 1;
	}
	if (!empty($discount->fk_facture) || !empty($discount->fk_facture_line)) {
		output("Error: discount ".$discountid." is already consumed.");
		return 1;
	}

	$remaintopay = (float) price2num($invoice->getRemainToPay(0), 'MT');
	$creditamount = (float) price2num($discount->amount_ttc, 'MT');

	if ($remaintopay <= 0) {
		output("Error: invoice ".$invoice->ref." has no remain to pay.");
		return 1;
	}

	$discounttoapply = $discount;
	if ($creditamount > $remaintopay) {
		// Split the discount (same logic than takepos/creditnote_apply.php)
		$remainder = (float) price2num($creditamount - $remaintopay, 'MT');
		$newDiscounts = $discount->splitAmount($remaintopay, $remainder);
		$newDiscount1 = $newDiscounts[0];
		$newDiscount2 = $newDiscounts[1];
		$discount->fk_facture_source = 0;
		$discount->fk_invoice_supplier_source = 0;
		if ($discount->delete($user) <= 0) {
			return printresult(0, 'Split discount before consumption', $discount->error.' '.implode(', ', $discount->errors));
		}
		$newid1 = $newDiscount1->create($user);
		$newid2 = $newDiscount2->create($user);
		if ($newid1 <= 0 || $newid2 <= 0) {
			return printresult(0, 'Create split discounts', $newDiscount1->error.' '.$newDiscount2->error);
		}
		$discounttoapply = $newDiscount1;
		printresult(1, 'Split discount '.$discountid.' into '.$newid1.' ('.price($remaintopay).') and '.$newid2.' ('.price($remainder).')');
	}

	$db->begin();
	if ($iscommercialdiscount) {
		$result = $invoice->insert_discount($discounttoapply->id);
		if ($result < 0) {
			$db->rollback();
			return printresult(0, 'Consume commercial discount into invoice '.$invoice->ref, $invoice->error.' '.implode(', ', $invoice->errors));
		}
	} else {
		$result = $discounttoapply->link_to_invoice(0, $invoice->id);
		if ($result < 0) {
			$db->rollback();
			return printresult(0, 'Consume credit note in payment of invoice '.$invoice->ref, $discounttoapply->error.' '.implode(', ', $discounttoapply->errors));
		}
	}

	$invoice->fetch($invoiceid);
	$remaintopay = $invoice->getRemainToPay();
	if ($invoice->status == Facture::STATUS_VALIDATED && abs($remaintopay) < 0.001) {
		$result = $invoice->setPaid($user);
		if ($result < 0) {
			$db->rollback();
			return printresult(0, 'Set invoice paid', $invoice->error.' '.implode(', ', $invoice->errors));
		}
		$invoice->fetch($invoiceid);
	}
	$db->commit();
	return printresult(1, 'Consume discount on invoice '.$invoice->ref, 'remain='.price($invoice->getRemainToPay()).' status='.($invoice->paye ? 'paid' : 'open'));
}

/**
 * Action: createcashcontrol - Create a cash control for a period
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_createcashcontrol($params)
{
	global $db, $conf, $user;

	$year = (int) getparam($params, 'year');
	if ($year <= 0) {
		output("Error: param year= is required.");
		return 1;
	}
	$month = (int) getparam($params, 'month');
	$day = (int) getparam($params, 'day');
	$posmodule = getparam($params, 'posmodule', 'takepos');
	$posnumber = getparam($params, 'posnumber', '1');
	$opening = (float) price2num(getparam($params, 'opening', '0'));

	$cashcontrol = new CashControl($db);
	$cashcontrol->posmodule = $posmodule;
	$cashcontrol->posnumber = $posnumber;
	$cashcontrol->opening = $opening;
	$cashcontrol->year_close = $year;
	$cashcontrol->month_close = ($day > 0 ? $month : ($month > 0 ? $month : null));
	$cashcontrol->day_close = ($day > 0 ? $day : null);
	$cashcontrol->hour_close = 23;
	$cashcontrol->min_close = 59;
	$cashcontrol->sec_close = 59;

	$cashcontrolid = $cashcontrol->create($user);
	if ($cashcontrolid <= 0) {
		return printresult(0, 'Create cash control for '.$year.($month > 0 ? '-'.$month : '').($day > 0 ? '-'.$day : ''), $cashcontrol->error.' '.implode(', ', $cashcontrol->errors));
	}

	// Validate the fence (status = validated)
	$result = $cashcontrol->valid($user);
	if ($result < 0) {
		return printresult(0, 'Validate cash control', $cashcontrol->error.' '.implode(', ', $cashcontrol->errors));
	}

	printresult(1, 'Create cash control for '.$year.($month > 0 ? '-'.$month : '').($day > 0 ? '-'.$day : ''), 'id='.$cashcontrolid.' posmodule='.$posmodule.' terminal='.$posnumber);
	output("IDs: cashcontrolid=".$cashcontrolid);
	return 0;
}

/**
 * Action: closecashcontrol - Compute amounts and close a cash control
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_closecashcontrol($params)
{
	global $db, $user;

	$cashcontrol = null;
	$id = (int) getparam($params, 'id');
	if ($id > 0) {
		$cashcontrol = new CashControl($db);
		if ($cashcontrol->fetch($id) <= 0) {
			$cashcontrol = null;
		}
	} else {
		$year = (int) getparam($params, 'year');
		$month = (int) getparam($params, 'month');
		$day = (int) getparam($params, 'day');
		if ($year > 0) {
			$cashcontrol = findCashControl($year, $month, $day);
		}
	}
	if (!is_object($cashcontrol)) {
		output("Error: cash control not found. Set param id= or year= [month=] [day=].");
		return 1;
	}

	$nbko = 0;

	// Recalculate amounts of the period
	$nbko += computeCashControlAmounts($cashcontrol);

	$result = $cashcontrol->update($user);
	$nbko += printresult(($result >= 0), 'Update amounts of cash control '.$cashcontrol->id, 'cash='.price($cashcontrol->cash).' card='.price($cashcontrol->card).' cheque='.price($cashcontrol->cheque));

	$result = $cashcontrol->close($user);
	$nbko += printresult(($result >= 0), 'Close cash control '.$cashcontrol->id, ($result >= 0 ? 'status=closed' : $cashcontrol->error.' '.implode(', ', $cashcontrol->errors)));

	return $nbko;
}

/**
 * Reopen a closed cash control (used by composite actions)
 *
 * @param array<string,string> $params Command line parameters (id= or year= month= day=)
 * @return int
 */
function reopenCashControl($params)
{
	global $db, $user;

	$cashcontrol = null;
	$id = (int) getparam($params, 'id');
	if ($id > 0) {
		$cashcontrol = new CashControl($db);
		if ($cashcontrol->fetch($id) <= 0) {
			$cashcontrol = null;
		}
	} else {
		$year = (int) getparam($params, 'year');
		$month = (int) getparam($params, 'month');
		$day = (int) getparam($params, 'day');
		if ($year > 0) {
			$cashcontrol = findCashControl($year, $month, $day);
		}
	}
	if (!is_object($cashcontrol)) {
		output("Error: cash control not found. Set param id= or year= [month=] [day=].");
		return 1;
	}

	$result = $cashcontrol->setStatut($cashcontrol::STATUS_DRAFT, null, '', 'CASHFENCE_MODIFY');
	return printresult(($result >= 0), 'Reopen cash control '.$cashcontrol->id, ($result >= 0 ? 'status=draft' : $cashcontrol->error.' '.implode(', ', $cashcontrol->errors)));
}

/**
 * Action: checksignature - Check the whole chain of the unalterable log
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_checksignature($params)
{
	global $db, $conf;

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}
	$checkbalance = (getparam($params, 'checkbalance', '1') != '0');

	$nbko = 0;

	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$module;
	$sql .= " WHERE entity = ".((int) $conf->entity);
	$sql .= " ORDER BY date_creation ASC, rowid ASC";
	$resql = $db->query($sql);
	if (!$resql) {
		output("Error: ".$db->lasterror());
		return 1;
	}

	$block = getBlockedLogObject($module);
	$previoushash = '';
	$nbrecords = 0;
	$nbok = 0;
	$nbko_sign = 0;
	$firstko = 0;
	$suminvoiced = 0;
	$sumpaid = 0;
	$sumarray = array();

	while ($obj = $db->fetch_object($resql)) {
		$nbrecords++;
		$result = $block->fetch((int) $obj->rowid);
		if ($result <= 0) {
			$nbko_sign++;
			if (empty($firstko)) {
				$firstko = (int) $obj->rowid;
			}
			continue;
		}
		$checkresult = $block->checkSignature($previoushash, 1);
		if (empty($checkresult['checkresult'])) {
			$nbko_sign++;
			if (empty($firstko)) {
				$firstko = (int) $obj->rowid;
			}
		} else {
			$nbok++;
		}
		$previoushash = $block->signature;

		if (!isset($sumarray[$block->action])) {
			$sumarray[$block->action] = 0;
		}
		$sumarray[$block->action] += (float) $block->amounts;
		if ($block->action == 'BILL_VALIDATE') {
			$suminvoiced += (float) $block->amounts;
		}
		if ($block->action == 'PAYMENT_CUSTOMER_CREATE' || $block->action == 'PAYMENT_CUSTOMER_DELETE') {
			// The amount of a delete is stored with a negative sign into the log, so we add it like a create
			$sumpaid += (float) $block->amounts;
		}
	}

	// Check the end of chain: the flag must match the last record of the log
	$lastrecord = $block->getLastRecord();
	$lockfile = $block->getEndOfChainFlagFile();
	$lockline = '';
	if (defined(dol_strtoupper($module).'_END_FLAG_IN_A_FILE')) {
		if (dol_is_file($lockfile)) {
			$lockline = trim((string) file_get_contents($lockfile));
		}
	} else {
		$sqlflag = "SELECT value FROM ".MAIN_DB_PREFIX."const";
		$sqlflag .= " WHERE name = '".$db->escape(dol_basename($lockfile))."' AND entity = ".((int) $conf->entity);
		$resqlflag = $db->query($sqlflag);
		if ($resqlflag) {
			$objflag = $db->fetch_object($resqlflag);
			if ($objflag) {
				$lockline = $objflag->value;
			}
		}
	}

	$headstring = (preg_match('/^dolcrypt/', $lockline) ? dolDecrypt($lockline, '', 'BLOCKEDLOGHEAD') : $lockline);
	$reg = array();
	if (preg_match('/^BLOCKEDLOGHEAD (\d+) ([^\s]+) ([a-zA-Z0-9\-]+)/', $headstring, $reg)) {
		$endofchainok = ($reg[1] <= $lastrecord['id'] && $reg[3] == $lastrecord['signature']);
		$endofchaindetail = 'flag rowid='.$reg[1].' signature='.dol_trunc($reg[3], 12).'..., last record rowid='.$lastrecord['id'].' signature='.dol_trunc($lastrecord['signature'], 12).'...';
	} else {
		// No flag and no record is the normal state of an empty chain
		$endofchainok = ($lastrecord['id'] == 0 && $lockline == '');
		$endofchaindetail = ($lockline == '' ? 'end of chain flag not found'.($lastrecord['id'] > 0 ? ' (protection on end of chain was removed)' : '') : 'failed to decode the end of chain flag');
	}
	$nbko += printresult($endofchainok, 'Check the end of chain (flag of '.$module.' vs last record)', $endofchaindetail);

	printresult(($nbko_sign == 0), 'Check signatures of the unalterable log ('.$module.')', $nbok.'/'.$nbrecords.' records valid'.($firstko > 0 ? ', first record in error: rowid='.$firstko : ''));
	if ($nbko_sign > 0) {
		$nbko++;
	}

	if ($checkbalance) {
		printresult(1, 'Sum of invoiced (BILL_VALIDATE)', price($suminvoiced));
		printresult(1, 'Sum of payments (PAYMENT_CUSTOMER_CREATE minus PAYMENT_CUSTOMER_DELETE)', price($sumpaid));
		if (abs($suminvoiced - $sumpaid) < 0.005) {
			$nbko += printresult(1, 'Balance: sum of payments = sum of invoiced');
		} else {
			output('[WARN] Balance: sum of payments != sum of invoiced');
			$nbko++;
		}
	}

	foreach ($sumarray as $action => $total) {
		output("  - ".$action." : ".price($total));
	}

	return $nbko;
}

/**
 * Action: checkcashcontrol - Check the perpetual amounts of a cash control
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_checkcashcontrol($params)
{
	global $db, $conf;

	$cashcontrol = null;
	$id = (int) getparam($params, 'id');
	if ($id > 0) {
		$cashcontrol = new CashControl($db);
		if ($cashcontrol->fetch($id) <= 0) {
			$cashcontrol = null;
		}
	} else {
		$year = (int) getparam($params, 'year');
		$month = (int) getparam($params, 'month');
		$day = (int) getparam($params, 'day');
		if ($year > 0) {
			$cashcontrol = findCashControl($year, $month, $day);
		}
	}
	if (!is_object($cashcontrol)) {
		output("Error: cash control not found. Set param id= or year= [month=] [day=].");
		return 1;
	}

	$nbko = 0;
	$period = $cashcontrol->getPeriodStartAndEnd();
	output("Cash control id=".$cashcontrol->id." period=".dol_print_date($period[0], 'day', 'gmt')." -> ".dol_print_date($period[1], 'dayhour', 'gmt')." UTC");
	output("Status: ".($cashcontrol->status ? "closed" : "draft"));
	output("Amounts into the fence: cash=".price($cashcontrol->cash)." card=".price($cashcontrol->card)." cheque=".price($cashcontrol->cheque));
	if (property_exists($cashcontrol, 'cash_lifetime')) {
		output("Lifetime amounts into the fence: cash=".price($cashcontrol->cash_lifetime)." card=".price($cashcontrol->card_lifetime)." cheque=".price($cashcontrol->cheque_lifetime));
	}

	// Recalculate the amounts of the period
	$cashcontrol2 = dol_clone($cashcontrol, 1);
	$nbko += computeCashControlAmounts($cashcontrol2);
	output("Recalculated amounts of the period: cash=".price($cashcontrol2->cash)." card=".price($cashcontrol2->card)." cheque=".price($cashcontrol2->cheque));
	$nbko += printresult((abs((float) $cashcontrol->cash - (float) $cashcontrol2->cash) < 0.005 && abs((float) $cashcontrol->card - (float) $cashcontrol2->card) < 0.005 && abs((float) $cashcontrol->cheque - (float) $cashcontrol2->cheque) < 0.005), 'Fence amounts = recalculation of payments of the period');

	// Compare with the unalterable log
	$module = getBlockedLogModule($params);
	$block = getBlockedLogObject($module);
	$sql = "SELECT SUM(amounts) as total FROM ".MAIN_DB_PREFIX.$module;
	$sql .= " WHERE entity = ".((int) $conf->entity)." AND action = 'PAYMENT_CUSTOMER_CREATE'";
	$sql .= " AND date_creation >= '".$db->idate($period[0])."' AND date_creation <= '".$db->idate($period[1])."'";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		$sumblockedlog = (float) $obj->total;
		$sumfence = (float) $cashcontrol->cash + (float) $cashcontrol->card + (float) $cashcontrol->cheque;
		$nbko += printresult((abs($sumfence - $sumblockedlog) < 0.005), 'Fence perpetual amount = amount cumulated into the '.$module, price($sumfence).' vs '.price($sumblockedlog));
	}

	return $nbko;
}

/**
 * Check the status and the remain to pay of an invoice (used by composite actions)
 *
 * @param int 		$invoiceid		Id of invoice
 * @param string	$expect_status	Expected status: draft|validated|paid|closed ('' to skip)
 * @param string	$expect_remain	Expected remain to pay ('' to skip)
 * @return int
 */
function checkInvoiceStatus($invoiceid, $expect_status = '', $expect_remain = '')
{
	global $db;

	if ($invoiceid <= 0) {
		output("Error: param invoiceid= is required.");
		return 1;
	}

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceid) <= 0) {
		output("Error: invoice ".$invoiceid." not found.");
		return 1;
	}

	$remaintopay = $invoice->getRemainToPay();
	output('Check invoice '.$invoice->ref.' id='.$invoice->id.' status='.$invoice->getLibStatut(0).' paid='.price($invoice->getSommePaiement()).' remain='.price($remaintopay));

	$nbko = 0;
	if ($expect_status != '') {
		$statusok = 0;
		if ($expect_status == 'draft') {
			$statusok = ($invoice->status == Facture::STATUS_DRAFT);
		} elseif ($expect_status == 'validated') {
			$statusok = ($invoice->status == Facture::STATUS_VALIDATED);
		} elseif ($expect_status == 'paid') {
			$statusok = ($invoice->status == Facture::STATUS_VALIDATED && $invoice->paye);
		} elseif ($expect_status == 'closed') {
			$statusok = ($invoice->status == Facture::STATUS_CLOSED);
		}
		$nbko += printresult($statusok, 'Status is '.$expect_status, 'real status='.$invoice->getLibStatut(0));
	}
	if ($expect_remain != '') {
		$nbko += printresult((abs((float) price2num($expect_remain) - $remaintopay) < 0.005), 'Remain to pay is '.$expect_remain, 'real remain='.price($remaintopay));
	}

	return $nbko;
}

/**
 * Action: exportarchive - Export the unalterable log of a month into a CSV archive
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_exportarchive($params)
{
	global $db, $conf, $langs, $user;

	$year = (int) getparam($params, 'year');
	$month = (int) getparam($params, 'month');
	if ($year <= 0 || $month <= 0) {
		output("Error: params year= and month= are required.");
		return 1;
	}

	$dates = dol_mktime(0, 0, 0, $month, 1, $year, 'gmt');
	$datee = CashControl::getLastDayOfPeriod($year, $month, 0);

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}

	$registrationnumber = getRegistrationNumber($module);
	$block = getBlockedLogObject($module);

	$archivedir = DOL_DATA_ROOT.'/'.$module.'/archives';
	dol_mkdir($archivedir);
	$nameofdownoadedfile = "immutable-log-archive-".$db->database_name."-".$year.sprintf("%02d", $month)."-".dol_print_date(dol_now(), 'dayhourlog', 'gmt')."UTC-month.csv";
	$tmpfile = $archivedir.'/'.$nameofdownoadedfile;

	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$module;
	$sql .= " WHERE entity = ".((int) $conf->entity);
	$sql .= " AND date_creation >= '".$db->idate($dates, 'gmt')."' AND date_creation <= '".$db->idate($datee, 'gmt')."'";
	$sql .= " ORDER BY date_creation ASC, rowid ASC";
	$resql = $db->query($sql);
	if (!$resql) {
		output("Error: ".$db->lasterror());
		return 1;
	}

	$nbrecords = 0;
	$previoushash = '';
	$nbko = 0;
	$fh = fopen($tmpfile, 'w');
	if (!$fh) {
		output("Error: failed to open file ".$tmpfile." for writing.");
		return 1;
	}
	fwrite($fh, "BEGIN - regnumber=".dol_trunc($registrationnumber, 10)." - date=".dol_print_date(dol_now(), 'dayhourrfc', 'gmt')." - period=".$year.'-'.sprintf("%02d", $month)." - entity=".((int) $conf->entity)." - user=".$user->getFullName($langs)."\n");
	fwrite($fh, "Id;DateCreation;Action;Origin;Terminal;AmountHT;AmountTTC;Ref;Date;User;LinkTo;LinkType;FullData;Version;FingerprintDatabase;Status\n");

	while ($obj = $db->fetch_object($resql)) {
		$nbrecords++;
		if ($block->fetch((int) $obj->rowid) <= 0) {
			$nbko++;
			continue;
		}
		if ($nbrecords == 1) {
			$tmparray = $block->getPreviousHash(0, $block->id);
			$previoushash = $tmparray['previoushash'];
			fwrite($fh, ";NOTE - previoushash=".$previoushash."\n");
		}
		$checkresult = $block->checkSignature($previoushash, 1);
		$status = ($checkresult['checkresult'] ? 'OK' : 'KO');
		if (!$checkresult['checkresult']) {
			$nbko++;
		}
		$previoushash = $block->signature;

		fwrite($fh, $block->id.';'
			.dol_print_date($block->date_creation, 'dayhourrfc').';'
			.$block->action.';'
			.$block->module_source.';'
			.$block->pos_source.';'
			.price($block->amounts_taxexcl).';'
			.price($block->amounts).';'
			.$block->ref_object.';'
			.dol_print_date($block->date_object, 'dayhourrfc').';'
			.$block->user_fullname.';'
			.$block->linktoref.';'
			.$block->linktype.';'
			.preg_replace('/[\r\n;]/', ' ', (string) $block->object_data).';'
			.$block->object_version.';'
			.$block->signature.';'
			.$status."\n");
	}
	fclose($fh);
	dolChmod($tmpfile, '0664');

	printresult(($nbko == 0 && $nbrecords > 0), 'Export archive of '.$year.'-'.sprintf("%02d", $month), $nbrecords.' records'.($nbko > 0 ? ', '.$nbko.' records with bad signature' : ''));
	output("File: ".$tmpfile);
	output("MANUAL CHECK: keep this file, it is the legal archive of the month.");
	return ($nbko > 0 || $nbrecords == 0) ? 1 : 0;
}

/**
 * Action: controlarchive - Read an exported archive file and check it
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_controlarchive($params)
{
	global $db, $conf;

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}

	$file = getparam($params, 'file');
	if ($file == '') {
		output("Error: param file= is required (file into ".DOL_DATA_ROOT.'/'.$module."/archives).");
		return 1;
	}
	$filepath = DOL_DATA_ROOT.'/'.$module.'/archives/'.dol_sanitizeFileName($file);
	if (!dol_is_file($filepath)) {
		output("Error: file ".$filepath." not found.");
		return 1;
	}

	$content = file_get_contents($filepath);
	$lines = explode("\n", $content);

	$nbko = 0;
	$previoushash = '';
	$previoussignaturecsv = '';
	$nbrecords = 0;
	$nbvalid = 0;
	$beginline = '';

	$block = getBlockedLogObject($module);

	foreach ($lines as $line) {
		if (strpos($line, 'BEGIN -') === 0) {
			$beginline = $line;
			continue;
		}
		if (strpos($line, ';NOTE - previoushash=') === 0) {
			$previoushash = preg_replace('/^;NOTE - previoushash=/', '', $line);
			continue;
		}
		if ($line == '') {
			continue;
		}
		$nbrecords++;
		$tab = explode(';', $line);
		if (count($tab) < 16) {
			$nbko++;
			continue;
		}
		$signatureincsv = $tab[14];
		$statusincsv = $tab[15];

		// Check the record into the database and the continuity of the chain
		if ($block->fetch((int) $tab[0]) <= 0) {
			$nbko++;
			continue;
		}
		$checkresult = $block->checkSignature($previoushash, 1);
		$signatureok = ($checkresult['calculatedsignature'] === $signatureincsv && $checkresult['checkresult']);
		if ($signatureok) {
			$nbvalid++;
		} else {
			$nbko++;
		}
		$previoushash = $signatureincsv;
		$previoussignaturecsv = $signatureincsv;
	}

	output("Archive file: ".$filepath);
	output($beginline);
	printresult(($nbko == 0 && $nbrecords > 0), 'Control of the archive', $nbrecords.' records, '.$nbvalid.' valid signatures'.($previoussignaturecsv != '' ? ', last fingerprint='.dol_trunc($previoussignaturecsv, 20).'...' : ''));
	output("MANUAL CHECK: verify the amounts into the archive file match what you expect for the month.");
	return ($nbko > 0 || $nbrecords == 0) ? 1 : 0;
}


/*
 * Composite actions (steps of test/other/plan.md)
 */

/**
 * Action: test0 - Load the demo database and delete all data from a date
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test0($params)
{
	$cleanblockedlog = (getparam($params, 'cleanblockedlog', '1') != '0');
	$date = getparam($params, 'date', '2025-01-01');

	output("");
	output("***** test0: Load the demo database, delete all data from ".$date);
	output("");

	$nbko = 0;
	$result = action_reloaddemo($params);
	if ($result > 0) {
		output("Warning: reload of demo database failed, continue only if the database is already loaded.");
	}

	if ($cleanblockedlog) {
		// Purge of the unalterable log is a separate step, done with the action purge_log
		$nbko += action_purge_log($params);
	}

	$newparams = $params;
	$newparams['date'] = $date;
	$nbko += action_purge_data($newparams);
	return $nbko;
}

/**
 * Action: test1 - Set date to 2025-01-15 and enable the Unalterable Log
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test1($params)
{
	output("");
	output("***** test1: Set date to 2025-01-15 and enable the Unalterable Log");
	output("");

	$module = getBlockedLogModule($params);
	if ($module == '') {
		return 1;
	}

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-01-15 09:30:00';
	$nbko += action_setdate($newparams);

	$modulename = ($module == 'blockedlogcert' ? 'modBlockedLogCert' : 'modBlockedLog');
	$result = activateModule($modulename);
	$ok = (is_array($result) && empty($result['errors']));
	$nbko += printresult($ok, 'Enable module '.$modulename, ($ok ? '' : (is_array($result) ? implode(', ', $result['errors']) : 'failed')));
	return $nbko;
}

/**
 * Action: test2 - Create sales, print and send tickets, check the log
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test2($params)
{
	$n = (int) getparam($params, 'n', '3');
	$email = getparam($params, 'email');

	output("");
	output("***** test2: Create ".$n." sales in cash from TakePOS and ".$n." from backoffice, print and send tickets");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-01-16 10:00:00';
	$nbko += action_setdate($newparams);

	// Sales from TakePOS
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$newparams['n'] = (string) $n;
	$nbko += action_createsale($newparams);

	// Sales from backoffice
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'backoffice';
	$newparams['n'] = (string) $n;
	$nbko += action_createsale($newparams);

	// Check the log
	$nbko += action_checksignature($params);

	output("MANUAL CHECK: open TakePOS, check the sales, print the ticket and check the mentions.");
	if ($email != '') {
		// Find the last invoice created from takepos, print and send it
		$invoiceid = getLastInvoiceId('takepos');
		if ($invoiceid > 0) {
			$newparams = $params;
			$newparams['invoiceid'] = (string) $invoiceid;
			$newparams['email'] = $email;
			$nbko += action_sendticket($newparams);
			$newparams = $params;
			$newparams['invoiceid'] = (string) $invoiceid;
			$nbko += action_printticket($newparams);
		} else {
			$nbko += printresult(0, 'Find last TakePOS invoice to send the ticket');
		}
	} else {
		output("Param email= not provided: send the ticket by email manually from TakePOS, then check the event into the log.");
	}

	return $nbko;
}

/**
 * Action: test3 - Cash controls and sales refused on closed period
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test3($params)
{
	output("");
	output("***** test3: Cash control for past day and January, sales, close, refuse sale, reopen, reclose");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-02-05 09:30:00';
	$nbko += action_setdate($newparams);

	// Cash control for the past day (of January) and for the month January
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '1';
	$newparams['day'] = '4';
	$nbko += action_createcashcontrol($newparams);

	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '1';
	$nbko += action_createcashcontrol($newparams);

	// Check we can create a cash control for February
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '2';
	$nbko += action_createcashcontrol($newparams);

	// Create n sales with cash from takepos and n sales with cheque
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$newparams['n'] = getparam($params, 'n', '2');
	$nbko += action_createsale($newparams);

	$newparams = $params;
	$newparams['payment'] = 'cheque';
	$newparams['source'] = 'takepos';
	$newparams['n'] = getparam($params, 'n', '2');
	$nbko += action_createsale($newparams);

	// Close the cash control of the day and of the month
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '2';
	$newparams['day'] = '5';
	$nbko += action_closecashcontrol($newparams);

	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '1';
	$nbko += action_closecashcontrol($newparams);

	// Check the perpetual amounts
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '2';
	$newparams['day'] = '5';
	$nbko += action_checkcashcontrol($newparams);
	$nbko += action_checksignature($params);

	// Try to make another sale for the same day: should fail
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$newparams['n'] = '1';
	$resultko = action_createsale($newparams);
	if ($resultko > 0) {
		printresult(1, 'Sale on closed cash control was refused (expected)');
	} else {
		printresult(0, 'Sale on closed cash control was refused (expected)');
		$nbko++;
	}

	// Reopen the cash control of the day
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '2';
	$newparams['day'] = '5';
	$nbko += reopenCashControl($newparams);

	// Try to make another sale for the same day: should succeed
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$newparams['n'] = '1';
	$resultok = action_createsale($newparams);
	if ($resultok == 0) {
		printresult(1, 'Sale on reopened cash control was accepted (expected)');
	} else {
		printresult(0, 'Sale on reopened cash control was accepted (expected)');
		$nbko++;
	}

	// Reclose the cash control
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '2';
	$newparams['day'] = '5';
	$nbko += action_closecashcontrol($newparams);

	return $nbko;
}

/**
 * Action: test4 - Credit note on a sale paid minus 0.01
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test4($params)
{
	output("");
	output("***** test4: Sale paid minus 0.01, credit note created and consumed into the sale");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-03-05 09:30:00';
	$nbko += action_setdate($newparams);

	// Cash control of the past day
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '3';
	$newparams['day'] = '4';
	$nbko += action_createcashcontrol($newparams);

	// Sale with payment minus 0.01
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$newparams['shortpay'] = '0.01';
	$nbko += action_createsale($newparams);

	$invoiceid = getLastInvoiceId('takepos');
	if ($invoiceid <= 0) {
		$nbko += printresult(0, 'Find the invoice to credit');
		return $nbko;
	}

	// Create the credit note for the remain to pay
	$newparams = $params;
	$newparams['invoiceid'] = (string) $invoiceid;
	$newparams['amount'] = '0.01';
	$nbko += action_createcreditnote($newparams);

	$discountid = getDiscountIdFromCreditNote($invoiceid);
	if ($discountid <= 0) {
		$nbko += printresult(0, 'Find the discount created from the credit note');
		return $nbko;
	}
	printresult(1, 'Find the discount created from the credit note', 'discountid='.$discountid);

	// Consume the credit note into the invoice
	$newparams = $params;
	$newparams['invoiceid'] = (string) $invoiceid;
	$newparams['discountid'] = (string) $discountid;
	$nbko += action_consumediscount($newparams);

	// Check the invoice is closed
	$nbko += checkInvoiceStatus($invoiceid, 'closed', '0');

	// Check the balance into the log
	$newparams = $params;
	$newparams['checkbalance'] = '1';
	$nbko += action_checksignature($newparams);

	return $nbko;
}

/**
 * Action: test5 - Delete of a payment and archive of the month
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test5($params)
{
	output("");
	output("***** test5: Sale paid by card, delete payment, pay cash, export and control archive of March");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-03-15 09:30:00';
	$nbko += action_setdate($newparams);

	// Sale with payment by card
	$newparams = $params;
	$newparams['payment'] = 'card';
	$newparams['source'] = 'takepos';
	$nbko += action_createsale($newparams);

	$invoiceid = getLastInvoiceId('takepos');
	if ($invoiceid <= 0) {
		$nbko += printresult(0, 'Find the invoice to fix');
		return $nbko;
	}
	$paymentid = getLastPaymentId($invoiceid);
	if ($paymentid <= 0) {
		$nbko += printresult(0, 'Find the payment to delete');
		return $nbko;
	}

	// Reopen the invoice and delete the payment
	$newparams = $params;
	$newparams['invoiceid'] = (string) $invoiceid;
	$newparams['paymentid'] = (string) $paymentid;
	$nbko += action_deletepayment($newparams);

	// Add another payment by cash
	$newparams = $params;
	$newparams['invoiceid'] = (string) $invoiceid;
	$newparams['payment'] = 'cash';
	$nbko += action_addpayment($newparams);

	// Check the log
	$nbko += action_checksignature($params);

	// Export the archive of March and control it
	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '3';
	$nbko += action_exportarchive($newparams);
	$archivefile = getLastArchiveFile(getparam($params, 'module', ''));
	if ($archivefile != '') {
		$newparams = $params;
		$newparams['file'] = $archivefile;
		$nbko += action_controlarchive($newparams);
	}

	return $nbko;
}

/**
 * Action: test6 - Redo a cash control
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test6($params)
{
	output("");
	output("***** test6: Redo a cash control");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-04-05 09:30:00';
	$nbko += action_setdate($newparams);

	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '4';
	$newparams['day'] = '4';
	$nbko += action_createcashcontrol($newparams);

	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '3';
	$nbko += action_closecashcontrol($newparams);

	$newparams = $params;
	$newparams['year'] = '2025';
	$newparams['month'] = '3';
	$nbko += action_checkcashcontrol($newparams);

	return $nbko;
}

/**
 * Action: test7 - Sale and full credit note
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_test7($params)
{
	output("");
	output("***** test7: Create a sale and do a full credit note");
	output("");

	$nbko = 0;
	$newparams = $params;
	$newparams['date'] = '2025-04-15 09:30:00';
	$nbko += action_setdate($newparams);

	// Create a sale
	$newparams = $params;
	$newparams['payment'] = 'cash';
	$newparams['source'] = 'takepos';
	$nbko += action_createsale($newparams);

	$invoiceid = getLastInvoiceId('takepos');
	if ($invoiceid <= 0) {
		$nbko += printresult(0, 'Find the invoice to credit');
		return $nbko;
	}

	// Create a full credit note
	$newparams = $params;
	$newparams['invoiceid'] = (string) $invoiceid;
	$nbko += action_createcreditnote($newparams);

	$discountid = getDiscountIdFromCreditNote($invoiceid);
	if ($discountid > 0) {
		printresult(1, 'Find the discount created from the credit note', 'discountid='.$discountid);
	} else {
		printresult(0, 'Find the discount created from the credit note');
		$nbko++;
	}

	$nbko += action_checksignature($params);

	return $nbko;
}

/**
 * Action: testall - Run all the steps of the plan
 *
 * @param array<string,string> $params Command line parameters
 * @return int
 */
function action_testall($params)
{
	$force = (getparam($params, 'force', '0') != '0');

	output("*********************************************************************");
	output("* Certification plan of the Unalterable Log and TakePOS");
	output("* See test/other/plan.md");
	output("*********************************************************************");

	$nbko = 0;
	$arrayoftest = array('test0', 'test1', 'test2', 'test3', 'test4', 'test5', 'test6', 'test7');
	foreach ($arrayoftest as $test) {
		$function = 'action_'.$test;
		$nbkoforthistest = $function($params);
		if ($nbkoforthistest > 0) {
			$nbko += $nbkoforthistest;
			output("");
			output(">>> Test ".$test." returned ".$nbkoforthistest." error(s).");
			if (!$force) {
				output(">>> Plan stopped. Run action ".$test." again or use force=1 to continue.");
				return $nbko;
			}
		}
	}

	output("");
	output("*********************************************************************");
	output("* Plan finished with ".$nbko." error(s).");
	output("*********************************************************************");
	return $nbko;
}


/*
 * Helpers for composite actions
 */

/**
 * Return id of the last invoice created from a source module
 *
 * @param string	$module_source	'module_source' value of invoice, '' for all
 * @return int	Id of invoice or 0
 */
function getLastInvoiceId($module_source)
{
	global $db, $conf;

	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture";
	$sql .= " WHERE entity IN (".getEntity('invoice').")";
	if ($module_source != '') {
		$sql .= " AND module_source = '".$db->escape($module_source)."'";
	}
	$sql .= " AND type <> ".Facture::TYPE_CREDIT_NOTE;
	$sql .= " ORDER BY rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return (int) $obj->rowid;
		}
	}
	return 0;
}

/**
 * Return id of the last payment recorded on an invoice
 *
 * @param int $invoiceid Id of invoice
 * @return int	Id of payment or 0
 */
function getLastPaymentId($invoiceid)
{
	global $db;

	$sql = "SELECT p.rowid as paymentid";
	$sql .= " FROM ".MAIN_DB_PREFIX."paiement as p, ".MAIN_DB_PREFIX."paiement_facture as pf";
	$sql .= " WHERE p.rowid = pf.fk_paiement AND pf.fk_facture = ".((int) $invoiceid);
	$sql .= " ORDER BY p.rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return (int) $obj->paymentid;
		}
	}
	return 0;
}

/**
 * Return id of the discount created from the credit note of an invoice
 *
 * @param int $invoiceid Id of the source invoice
 * @return int	Id of discount or 0
 */
function getDiscountIdFromCreditNote($invoiceid)
{
	global $db, $conf;

	$sql = "SELECT d.rowid";
	$sql .= " FROM ".MAIN_DB_PREFIX."discounts as d, ".MAIN_DB_PREFIX."facture as f";
	$sql .= " WHERE d.fk_facture_source = f.rowid";
	$sql .= " AND f.fk_facture_source = ".((int) $invoiceid);
	$sql .= " AND f.type = ".Facture::TYPE_CREDIT_NOTE;
	$sql .= " AND d.fk_soc = f.fk_soc";
	$sql .= " ORDER BY d.rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			return (int) $obj->rowid;
		}
	}
	return 0;
}

/**
 * Return name of the last exported archive file
 *
 * @param string	$module		Module name ('blockedlog' or 'blockedlogcert'), no default
 * @return string	File name or empty string
 */
function getLastArchiveFile($module)
{
	if ($module != 'blockedlog' && $module != 'blockedlogcert') {
		return '';
	}

	$archivedir = DOL_DATA_ROOT.'/'.$module.'/archives';
	$arrayoffiles = dol_dir_list($archivedir, 'files', 0, '\.csv$');
	if (count($arrayoffiles) > 0) {
		return end($arrayoffiles)['name'];
	}
	return '';
}


/*
 * Main
 */

@set_time_limit(0);

// Get command line arguments (with a fallback for SAPI that does not provide argv)
$argv = (isset($_SERVER['argv']) && is_array($_SERVER['argv'])) ? $_SERVER['argv'] : array();

// Parse command line
$action = '';
$params = array();
$badargument = '';
for ($i = 1, $nbofargs = count($argv); $i < $nbofargs; $i++) {
	$arg = $argv[$i];
	if ($arg == '--help' || $arg == '-h' || $arg == 'help' || $arg == 'action=help') {
		$action = 'help';
		continue;
	}
	if (preg_match('/^([a-zA-Z0-9_]+)=(.*)$/', $arg, $regs)) {
		$params[$regs[1]] = $regs[2];
		continue;
	}
	if (in_array($arg, array('blockedlog', 'blockedlogcert'))) {
		// Parameter (placed after the action name) is the unalterable log module to work on
		$params['module'] = $arg;
		continue;
	}
	if (preg_match('/^[a-zA-Z0-9_]+$/', $arg)) {
		$action = $arg;
		continue;
	}
	$badargument = $arg;
	break;
}

// Print header. For business operations, we also show the unalterable log module currently enabled.
$headermodule = '';
if (in_array($action, array('createsale', 'addpayment', 'deletepayment', 'printticket', 'sendticket', 'createcreditnote', 'creatediscount', 'consumediscount', 'createcashcontrol', 'closecashcontrol'))) {
	$arrayofenabledlogmodule = array();
	if (isModEnabled('blockedlog')) {
		$arrayofenabledlogmodule[] = 'blockedlog';
	}
	if (isModEnabled('blockedlogcert')) {
		$arrayofenabledlogmodule[] = 'blockedlogcert';
	}
	$headermodule = (count($arrayofenabledlogmodule) > 0 ? implode(',', $arrayofenabledlogmodule) : 'none');
}
print "\n***** ".$script_file." (".$version.") pid=".dol_getmypid().($headermodule != '' ? " - unalterable log module: ".$headermodule : '')." *****\n";
dol_syslog($script_file." launched with arg ".implode(',', $argv));

if ($badargument != '') {
	output("Error: bad syntax for argument ".$badargument);
	exit(1);
}

if (empty($action)) {
	if (count($params) > 0) {
		output("Error: no action defined.");
	}
	action_help(array());
	exit((count($params) > 0) ? 1 : 0);
}

$handlers = array(
	// Unit actions
	'status' => 'action_status',
	'help' => 'action_help',
	'setdate' => 'action_setdate',
	'restoredate' => 'action_restoredate',
	'reloaddemo' => 'action_reloaddemo',
	'reloaddemo24' => 'action_reloaddemo24',
	'savedemo' => 'action_savedemo',
	'purge_data' => 'action_purge_data',
	'purge_log' => 'action_purge_log',
	'forceyear_log' => 'action_forceyear_log',
	'resetmodule' => 'action_resetmodule',
	'resetregistration' => 'action_resetregistration',
	'resetcountry' => 'action_resetcountry',
	'genfilelist' => 'action_genfilelist',
	'createsale' => 'action_createsale',
	'addpayment' => 'action_addpayment',
	'deletepayment' => 'action_deletepayment',
	'printticket' => 'action_printticket',
	'sendticket' => 'action_sendticket',
	'createcreditnote' => 'action_createcreditnote',
	'creatediscount' => 'action_creatediscount',
	'consumediscount' => 'action_consumediscount',
	'createcashcontrol' => 'action_createcashcontrol',
	'closecashcontrol' => 'action_closecashcontrol',
	'checksignature' => 'action_checksignature',
	'checkcashcontrol' => 'action_checkcashcontrol',
	'exportarchive' => 'action_exportarchive',
	'controlarchive' => 'action_controlarchive',
	// Composite actions
	'test0' => 'action_test0',
	'test1' => 'action_test1',
	'test2' => 'action_test2',
	'test3' => 'action_test3',
	'test4' => 'action_test4',
	'test5' => 'action_test5',
	'test6' => 'action_test6',
	'test7' => 'action_test7',
	'testall' => 'action_testall',
);

if (!isset($handlers[$action])) {
	output("Error: unknown action ".$action);
	output("");
	action_help(array());
	exit(1);
}

// Run the action
$function = $handlers[$action];
$nbko = $function($params);

output("");
exit($nbko > 0 ? 1 : 0);
