<?php
/* Copyright (C) 2005-2017  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024-2025  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 *
 * This file is a modified version of datepicker.php from phpBSM to fix some
 * bugs, to add new features and to dramatically increase speed.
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
 *       \file       htdocs/core/upload_page.php
 *       \brief      Page to show a generic upload file feature
 */

require_once '../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var Societe $mysoc
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/ai/class/ai.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
require_once DOL_DOCUMENT_ROOT.'/salaries/class/salary.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/sociales/class/chargesociales.class.php';
require_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';	// Needed by ExpenseReport::addline()

$langs->loadLangs(array("main", "exports", "other"));

$action = GETPOST('action', 'aZ09');
$modulepart = GETPOST('modulepart', 'aZ09');
$socid = GETPOSTINT('socid');
// The product selector returns the product id, hidden fields and backtopage urls return 'idprod_X' (X = product id), so we convert it into a product id
$prodid = 0;
$reg = array();
if (preg_match('/^idprod_(\d+)$/', GETPOST('prodid', 'alpha'), $reg)) {
	$prodid = (int) $reg[1];
} elseif (GETPOSTINT('prodid') > 0) {
	$prodid = GETPOSTINT('prodid');
}
// The selector of type of fees of the upload form returns the code of the type, the one of the summary page returns the id, so we convert it into an id
$feetypeid = 0;
if (preg_match('/^\d+$/', GETPOST('feetypeid', 'aZ09'))) {
	$feetypeid = GETPOSTINT('feetypeid');
} elseif (GETPOST('feetypeid', 'aZ09') && GETPOST('feetypeid', 'aZ09') != '-1') {
	$sql = "SELECT id FROM ".$db->prefix()."c_type_fees WHERE code = '".$db->escape(GETPOST('feetypeid', 'aZ09'))."'";
	$resql = $db->query($sql);
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$feetypeid = (int) $obj->id;
	}
}


// users/temp/import
$upload_dir = $conf->user->dir_temp.'/import';
dol_mkdir($upload_dir);

$file = GETPOST('file');

$originalfilename = $file;
$uid = $thiid = $pid = $erid = $salid = 0;
$reg = array();
if (preg_match('/-uid([\d+])/', $file, $reg)) {
	$uid = $reg[1];
	$originalfilename = preg_replace('/-uid\d+/', '', $originalfilename);
}
if (preg_match('/-thiid([\d+])/', $file, $reg)) {
	$thiid = $reg[1];
	$originalfilename = preg_replace('/-thiid\d+/', '', $originalfilename);
}
if (preg_match('/-pid([\d+])/', $file, $reg)) {
	$pid = $reg[1];
	$originalfilename = preg_replace('/-pid\d+/', '', $originalfilename);
}
if (preg_match('/-erid([\d+])/', $file, $reg)) {
	$erid = $reg[1];
	$originalfilename = preg_replace('/-erid\d+/', '', $originalfilename);
}
if (preg_match('/-salid([\d+])/', $file, $reg)) {
	$salid = $reg[1];
	$originalfilename = preg_replace('/-salid\d+/', '', $originalfilename);
}
$originalfilename = preg_replace('/^upload_page-[a-z_]+-/', '', $originalfilename);

$error = 0;

$ai = new Ai($db);
$ajaxFileUrl = '';
$fullnewname = '';
$uploadedfilename = '';

// Name of the model or local tool used to convert the file into text, and name of the model used to analyze it
// (used to show the progress of the processing during the "uploadfile" action).
// For the 'custom' service, the hardcoded defaults have no meaning for an unknown provider, so a missing constant means the model is not configured.
$converternamefortext = '';
$modelforanalysis = '';
$arrayofaiservices = getListOfAIServices();
$apiservice = $ai->getApiService();
if (getDolGlobalString('AI_USED_FOR_FILE_TO_TEXT_CONVERTION')) {
	$defaultmodel = ($apiservice != 'custom' && !empty($arrayofaiservices[$apiservice]['docparsing']['default']) && $arrayofaiservices[$apiservice]['docparsing']['default'] != 'na') ? $arrayofaiservices[$apiservice]['docparsing']['default'] : '';
	$converternamefortext = getDolGlobalString('AI_API_'.strtoupper($apiservice).'_MODEL_DOCPARSING', $defaultmodel);
} elseif (preg_match('/\.pdf$/i', $originalfilename)) {
	$converternamefortext = 'pdftotext';
} elseif (preg_match('/\.(png|jpe?g|gif|bmp|tiff?|webp)$/i', $originalfilename)) {
	$converternamefortext = 'docling';
}
$defaultmodelfortext = ($apiservice != 'custom' && !empty($arrayofaiservices[$apiservice]['textgeneration']['default'])) ? $arrayofaiservices[$apiservice]['textgeneration']['default'] : '';
$modelforanalysis = getDolGlobalString('AI_API_'.strtoupper($apiservice).'_MODEL_TEXT', $defaultmodelfortext);
// Show "Not configured" when no model or converter is defined
if (empty($converternamefortext)) {
	$converternamefortext = $langs->trans("AIModelNotConfigured");
}
if (empty($modelforanalysis)) {
	$modelforanalysis = $langs->trans("AIModelNotConfigured");
}


/*
 * Actions
 */

if (getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE') && !is_numeric(getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE'))) {
	$urlforuploadpage = getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE');

	header("Location: ".$urlforuploadpage);
	exit(1);
}

// Access control: this page uses the AI module to parse the uploaded files, so it is blocked when the module is not enabled.
// Note: the redirect to a custom url defined into MAIN_USE_TOP_MENU_IMPORT_FILE must stay reachable.
if (!isModEnabled('ai')) {
	accessforbidden('ErrorAIModuleNotActive', 1, 1, 1);
}

$canUploadSupplierInvoice = isModEnabled('supplier_invoice') && ($user->hasRight('fournisseur', 'facture', 'creer') || $user->hasRight('supplier_invoice', 'creer'));
$canUploadExpenseReport = isModEnabled('expensereport') && ($user->hasRight('expensereport', 'creer') || (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('expensereport', 'writeall_advance')));
$canUploadSalaries = isModEnabled('salaries') && $user->hasRight('salaries', 'write');
$canUploadTax = isModEnabled('tax') && $user->hasRight('tax', 'charges', 'creer');

if ($action == 'displayfile') {	// Test on permission not required here. Only files uploaded by the current user are returned: the file name embeds the user id.
	$filetodisplay = dol_sanitizeFileName(GETPOST('originalfilename', 'alphanohtml'));
	$mimetodisplay = dol_mimetype($filetodisplay);
	if (!preg_match('/^upload_page-[a-z_]+-uid'.((int) $user->id).'-/', $filetodisplay)
		|| !preg_match('/^(application\/pdf|image\/(png|jpeg|gif|webp|bmp))$/', $mimetodisplay)
		|| !dol_is_file($upload_dir.'/'.$filetodisplay)) {
		httponly_accessforbidden('File not found or not allowed', 404);
	}

	top_httphead($mimetodisplay);
	header('Content-Disposition: inline; filename="'.dol_escape_htmltag($filetodisplay).'"');
	header('Content-Length: '.dol_filesize($upload_dir.'/'.$filetodisplay));
	readfileLowMemory($upload_dir.'/'.$filetodisplay);

	$db->close();
	exit(0);
}

if ($action == 'uploadfile') {	// Test on permission is done later, according to modulepart
	if (!$modulepart) {			// Should not happen
		print 'Error, modulepart param is empty';
		exit(1);
	}

	// The zones of a user without permission are not usable, but the request may still be forged
	$permissiontoupload = array('fournisseur' => $canUploadSupplierInvoice, 'invoice_supplier' => $canUploadSupplierInvoice, 'expensereport' => $canUploadExpenseReport, 'salaries' => $canUploadSalaries, 'chargesociales' => $canUploadTax);
	if (isset($permissiontoupload[$modulepart]) && !$permissiontoupload[$modulepart]) {
		accessforbidden();
	}

	// $modulepart can be 'invoice_supplier', ...
	$arrayobject = getElementProperties($modulepart);

	$module = $arrayobject['module'];
	$element = $arrayobject['element'];
	$dir_output = $arrayobject['dir_output'];
	$dir_temp = $arrayobject['dir_temp'];

	$permlevel1 = 'read';
	$permlevel2 = '';
	$fileprefix = 'unknown';
	if (in_array($modulepart, array('fournisseur', 'invoice_supplier'))) {
		$permlevel1 = 'facture';
		$permlevel2 = 'read';
		$fileprefix = 'upload_page-'.$modulepart.'-uid'.$user->id.'-thiid'.(GETPOSTINT('socid') > 0 ? GETPOSTINT('socid') : 0).'-pid'.(GETPOSTINT('search_prodid') > 0 ? GETPOSTINT('search_prodid') : 0);
	} elseif ($modulepart == 'expensereport') {
		$permlevel1 = 'lire';
		$fileprefix = 'upload_page-'.$modulepart.'-uid'.$user->id.'-erid'.(GETPOSTINT('userexpensereportid') > 0 ? GETPOSTINT('userexpensereportid') : 0).'-pid'.(GETPOSTINT('search_prodid') > 0 ? GETPOSTINT('search_prodid') : 0);
	} elseif ($modulepart == 'salaries') {
		$fileprefix = 'upload_page-'.$modulepart.'-uid'.$user->id.'-salid'.(GETPOSTINT('usersalaryid') > 0 ? GETPOSTINT('usersalaryid') : 0);
	} elseif ($modulepart == 'chargesociales') {
		$permlevel1 = 'charges';
		$permlevel2 = 'lire';
		$fileprefix = 'upload_page-'.$modulepart.'-uid'.$user->id;
	}

	if ($permlevel2) {
		$permissiontoadd = $user->hasRight($module, $permlevel1, $permlevel2);	// Used by actions_linkedfiles
	} else {
		$permissiontoadd = $user->hasRight($module, $permlevel1);				// Used by actions_linkedfiles
	}
	$forceFullTextIndexation = '0';												// Used by actions_linkedfiles


	if (!empty($_FILES['userfile']['name'])) {
		$uploadedfilename = $_FILES['userfile']['name'];
		$fullnewname = $fileprefix.'-'.$_FILES['userfile']['name'];
		// Use the same name than the one used by dol_add_file_process() to save the file (sanitized, with a lowercase extension)
		$tmpfileinfo = pathinfo($fullnewname);
		$fullnewname = dol_sanitizeFileName($tmpfileinfo['filename'].(empty($tmpfileinfo['extension']) ? '' : '.'.strtolower($tmpfileinfo['extension'])));
		$_FILES['userfile']['name'] = $fullnewname;

		// Delete the JSON cache file of a previous import of the same file, so the AI service result is always refreshed
		dol_delete_file($upload_dir.'/'.dol_sanitizeFileName($fullnewname).'.json');

		// $dir_output = output dir of object
		// $dir_temp = temp dir of object
		// $upload_dir is "users/temp/import"
		$result = 0;
		include DOL_DOCUMENT_ROOT.'/core/actions_linkedfiles.inc.php';		// Save uploaded file into $upload_dir (with overwrite if file already exists)
		// The file may have been refused (antivirus not available, virus found, ...): the error is already shown, we must not analyze it
		if ($result <= 0 || !dol_is_file($upload_dir.'/'.$fullnewname)) {
			$error++;
		}

		// Call AI to decrypt the file
		// Use AJAX call instead of redirect
		// @phpstan-ignore-next-line $error may have been modified by actions_linkedfiles.inc.php
		if (!$error) {
			// Remove the success messages (like "FileTransferComplete" set by dol_add_file_process()), useless here
			// because the page immediately shows the progress of the processing of the file
			unset($_SESSION['dol_events']['mesgs']);

			// We will make the AJAX call from the bottom of the page
			$ajaxFileUrl = DOL_URL_ROOT.'/core/ajax/ajaxuploadpage.php?file='.urlencode($fullnewname);
		}
	}
} else {
	// Delete the temporary files that are used when uploading files
	dol_delete_file($upload_dir.'/upload_page-by'.$user->id.'-*');
}

if ($action == 'addobject') {	// Test on permission done later
	$mandatoryfieldsareko = 0;

	if ($modulepart == 'invoice_supplier' && GETPOSTINT('invoiceid') <= 0) {
		// Check mandatory fields for supplier invoice (not needed when the invoice already exists, as we only attach the file to it)
		if (GETPOSTINT('socid') <= 0 ) {
			$langs->load("companies");
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ThirdParty")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if ($prodid <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Product")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (GETPOSTFLOAT('amount_ttc') <= 0 ) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Amount")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!GETPOST('supplierref', 'alphanohtml')) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("RefSupplier")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		// Invoice subtype is mandatory when used (same rule than fourn/facture/card.php)
		if (getDolGlobalInt('INVOICE_SUBTYPE_ENABLED') && GETPOSTINT('subtype') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("InvoiceSubtype")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (GETPOST('supplierref', 'alphanohtml') && GETPOSTINT('socid') > 0) {
			// Check the supplier ref entered by user is not already used by another invoice of the same supplier
			$sql = "SELECT rowid FROM ".$db->prefix()."facture_fourn";
			$sql .= " WHERE ref_supplier = '".$db->escape(trim(GETPOST('supplierref', 'alphanohtml')))."'";
			$sql .= " AND fk_soc = ".((int) GETPOSTINT('socid'));
			$sql .= " AND entity IN (".getEntity('facture_fourn').")";
			$sql .= $db->plimit(1);
			$resql = $db->query($sql);
			if (!$resql) {
				setEventMessages($db->lasterror(), null, 'errors');
				$mandatoryfieldsareko = 1;
			} elseif ($db->num_rows($resql) > 0) {
				$langs->load("errors");
				setEventMessages($langs->trans("ErrorRefAlreadyExists", GETPOST('supplierref', 'alphanohtml')), null, 'errors');
				$mandatoryfieldsareko = 1;
			}
		}
	}
	if ($modulepart == 'invoice_supplier') {
		if (!$user->hasRight('fournisseur', 'facture', 'creer') && !$user->hasRight('supplier_invoice', 'creer')) {
			setEventMessages($langs->trans("NotEnoughPermissions"), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
	} elseif ($modulepart == 'salaries') {
		// Check mandatory fields for salary (same rules than salaries/card.php)
		$langs->load("salaries");
		$datesp = dol_mktime(12, 0, 0, GETPOSTINT("datespmonth"), GETPOSTINT("datespday"), GETPOSTINT("datespyear"));
		$dateep = dol_mktime(12, 0, 0, GETPOSTINT("dateepmonth"), GETPOSTINT("dateepday"), GETPOSTINT("dateepyear"));
		if (GETPOSTINT('usersalaryid') <= 0) {
			$langs->load("hrm");
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Employee")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!GETPOST('label', 'alphanohtml')) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Label")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (empty($datesp) || empty($dateep)) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Period")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (GETPOSTFLOAT('amount') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Amount")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!$mandatoryfieldsareko) {
			// Check there is not already a salary for the same employee and the same period
			$sql = "SELECT rowid FROM ".$db->prefix()."salary";
			$sql .= " WHERE fk_user = ".((int) GETPOSTINT('usersalaryid'));
			$sql .= " AND datesp = '".$db->escape(dol_print_date($datesp, 'dayrfc'))."'";
			$sql .= " AND dateep = '".$db->escape(dol_print_date($dateep, 'dayrfc'))."'";
			$sql .= " AND entity IN (".getEntity('salary').")";
			$sql .= $db->plimit(1);
			$resql = $db->query($sql);
			if (!$resql) {
				setEventMessages($db->lasterror(), null, 'errors');
				$mandatoryfieldsareko = 1;
			} elseif ($db->num_rows($resql) > 0) {
				$langs->load("errors");
				setEventMessages($langs->trans("ErrorSalaryAlreadyExistsForThisPeriod"), null, 'errors');
				$mandatoryfieldsareko = 1;
			}
		}
		if (!$user->hasRight('salaries', 'write')) {
			setEventMessages($langs->trans("NotEnoughPermissions"), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
	} elseif ($modulepart == 'chargesociales') {
		// Check mandatory fields for social or fiscal tax (same rules than compta/sociales/card.php)
		if (GETPOSTINT('socialcontrib') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Type")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!GETPOST('label', 'alphanohtml')) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Label")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!dol_mktime(12, 0, 0, GETPOSTINT("echmonth"), GETPOSTINT("echday"), GETPOSTINT("echyear"))) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("DateDue")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!dol_mktime(12, 0, 0, GETPOSTINT("periodmonth"), GETPOSTINT("periodday"), GETPOSTINT("periodyear"))) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("PeriodEndDate")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (GETPOSTFLOAT('amount') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Amount")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!$user->hasRight('tax', 'charges', 'creer')) {
			setEventMessages($langs->trans("NotEnoughPermissions"), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
	} elseif ($modulepart == 'expensereport') {
		// Check mandatory fields for a line of expense report (same rules than expensereport/card.php)
		$langs->loadLangs(array("trips", "hrm"));
		if (GETPOSTINT('userexpensereportid') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Employee")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if ($feetypeid <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Type")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (!dol_mktime(0, 0, 0, GETPOSTINT("datemonth"), GETPOSTINT("dateday"), GETPOSTINT("dateyear"))) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Date")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (GETPOSTFLOAT('amount_ttc') <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("AmountTTC")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		if (isModEnabled('project') && getDolGlobalString('EXPENSEREPORT_PROJECT_IS_REQUIRED')) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Project")), null, 'errors');
			$mandatoryfieldsareko = 1;
		}
		// Check that expense report is for a user inside the hierarchy, or that advanced permission for all is set (as in expensereport/card.php)
		if (!$user->hasRight('expensereport', 'creer') && !(getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('expensereport', 'writeall_advance'))) {
			setEventMessages($langs->trans("NotEnoughPermissions"), null, 'errors');
			$mandatoryfieldsareko = 1;
		} elseif (GETPOSTINT('userexpensereportid') > 0 && (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') || !$user->hasRight('expensereport', 'writeall_advance'))) {
			if (!in_array(GETPOSTINT('userexpensereportid'), $user->getAllChildIds(1))) {
				setEventMessages($langs->trans("UserNotInHierachy"), null, 'errors');
				$mandatoryfieldsareko = 1;
			}
		}
	}

	if ($mandatoryfieldsareko) {
		$action = 'showsummary';
	}
}

$createdobject = null;
$destdir = '';	// Directory where to move the uploaded file once object is created
$destfilename = '';	// Name of the attached file once moved into $destdir
$dateexpense = '';	// Date of expense, defined when adding a line into an expense report
$attachtoexistinginvoice = 0;	// Set to 1 when the file is attached to an existing supplier invoice instead of creating a new one
if ($action == 'addobject' && in_array($modulepart, array('invoice_supplier', 'salaries', 'chargesociales', 'expensereport'))) {	// Test on permission already done
	$error = 0;

	$db->begin();
}
if ($action == 'addobject' && $modulepart == 'invoice_supplier' && GETPOSTINT('invoiceid') > 0) {	// Test on permission already done
	// The invoice already exists, so we do not create a new one, we just attach the file to it
	$createdobject = new FactureFournisseur($db);
	$result = $createdobject->fetch(GETPOSTINT('invoiceid'));
	if ($result <= 0 || !in_array($createdobject->entity, explode(',', getEntity('facture_fourn')))) {
		$error++;
		$langs->load("errors");
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	} else {
		$attachtoexistinginvoice = 1;
		$destdir = getMultidirOutput($createdobject).'/'.get_exdir($createdobject->id, 2, 0, 0, $createdobject, 'invoice_supplier').dol_sanitizeFileName($createdobject->ref);
	}
} elseif ($action == 'addobject' && $modulepart == 'invoice_supplier') {	// Test on permission already done
	$tmpthirdparty = new Societe($db);
	$tmpthirdparty->fetch(GETPOSTINT('socid'));
	$tmpproduct = new Product($db);
	$tmpproduct->fetch($prodid);

	$amount_ttc = GETPOSTFLOAT('amount_ttc');
	$vat_rate = GETPOST('vat_rate', 'alphanohtml');
	if ($vat_rate === '') {
		$vat_rate = get_default_tva($tmpthirdparty, $mysoc, $tmpproduct->id);
	}
	$vat_rate = price2num($vat_rate);
	$currency_code = GETPOST('currency_code', 'aZ09');

	$createdobject = new FactureFournisseur($db);
	$createdobject->socid = $tmpthirdparty->id;
	$createdobject->type = FactureFournisseur::TYPE_STANDARD;
	$createdobject->ref_supplier = GETPOST('supplierref', 'alphanohtml');
	if (getDolGlobalInt('INVOICE_SUBTYPE_ENABLED')) {
		$createdobject->subtype = GETPOSTINT('subtype');
	}
	// Dates found in document are timestamps of the day in user timezone. Invoice dates are "date only" fields, so we convert them into the same day in server timezone (as in fourn/facture/card.php).
	$dateinvoice = dol_now();
	$datedue = 0;
	$reg = array();
	if (GETPOSTINT('issue_date') > 0 && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', dol_print_date(GETPOSTINT('issue_date'), '%Y-%m-%d', 'tzuserrel'), $reg)) {
		$dateinvoice = dol_mktime(0, 0, 0, (int) $reg[2], (int) $reg[3], (int) $reg[1], 'tzserver');
	}
	if (GETPOSTINT('due_date') > 0 && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', dol_print_date(GETPOSTINT('due_date'), '%Y-%m-%d', 'tzuserrel'), $reg)) {
		$datedue = dol_mktime(0, 0, 0, (int) $reg[2], (int) $reg[3], (int) $reg[1], 'tzserver');
	}
	$createdobject->date = $dateinvoice;
	$createdobject->label = GETPOST('invoice_label', 'alphanohtml');
	$createdobject->libelle = $createdobject->label;	// deprecated
	$createdobject->cond_reglement_id = $tmpthirdparty->cond_reglement_supplier_id;
	$createdobject->mode_reglement_id = $tmpthirdparty->mode_reglement_supplier_id;
	$createdobject->fk_account = $tmpthirdparty->fk_account;
	$pu_devise = 0;
	if (isModEnabled('multicurrency') && $currency_code && $currency_code != $conf->currency) {
		$createdobject->multicurrency_code = $currency_code;
		$pu_devise = $amount_ttc;
	}
	$createdobject->date_echeance = $datedue;
	if (empty($createdobject->date_echeance)) {
		$createdobject->date_echeance = $createdobject->calculate_date_lim_reglement();
	}

	$result = $createdobject->create($user);
	if ($result <= 0) {
		$error++;
		setEventMessages($createdobject->error, $createdobject->errors, 'errors');
	}

	// Add one line with the product and the total amount including tax
	if (!$error) {
		$localtax1 = get_localtax($vat_rate, 1, $mysoc, $tmpthirdparty);
		$localtax2 = get_localtax($vat_rate, 2, $mysoc, $tmpthirdparty);
		$result = $createdobject->addline('', $amount_ttc, $vat_rate, $localtax1, $localtax2, 1, $tmpproduct->id, 0, 0, 0, 0, 0, 'TTC', $tmpproduct->type, -1, 0, array(), null, 0, $pu_devise);
		if ($result <= 0) {
			$error++;
			setEventMessages($createdobject->error, $createdobject->errors, 'errors');
		}
	}

	if (!$error) {
		$destdir = getMultidirOutput($createdobject).'/'.get_exdir($createdobject->id, 2, 0, 0, $createdobject, 'invoice_supplier').dol_sanitizeFileName($createdobject->ref);
	}
}
if ($action == 'addobject' && $modulepart == 'salaries') {	// Test on permission already done
	$fuser = new User($db);
	$fuser->fetch(GETPOSTINT('usersalaryid'));

	$createdobject = new Salary($db);
	$createdobject->fk_user = $fuser->id;
	$createdobject->label = GETPOST('label', 'alphanohtml');
	$createdobject->datesp = dol_mktime(12, 0, 0, GETPOSTINT("datespmonth"), GETPOSTINT("datespday"), GETPOSTINT("datespyear"));
	$createdobject->dateep = dol_mktime(12, 0, 0, GETPOSTINT("dateepmonth"), GETPOSTINT("dateepday"), GETPOSTINT("dateepyear"));
	$createdobject->amount = price2num(GETPOST('amount', 'alpha'), 'MT', 2);
	$createdobject->salary = $fuser->salary;	// Set user current salary as ref salary, as in salaries/card.php
	$createdobject->type_payment = 0;
	$createdobject->fk_user_author = $user->id;
	if (GETPOSTFLOAT('gross_salary') > 0) {
		$createdobject->note = $langs->transnoentitiesnoconv("GrossSalary").': '.price(GETPOSTFLOAT('gross_salary'), 0, $langs, 1, -1, -1, $conf->currency);
	}

	$result = $createdobject->create($user);
	if ($result <= 0) {
		$error++;
		setEventMessages($createdobject->error, $createdobject->errors, 'errors');
	} else {
		$createdobject->fetch($createdobject->id);	// To get properties like ref, used by getNomUrl()
		$destdir = $conf->salaries->dir_output.'/'.dol_sanitizeFileName((string) $createdobject->id);
	}
}
if ($action == 'addobject' && $modulepart == 'chargesociales') {	// Test on permission already done
	$createdobject = new ChargeSociales($db);
	$createdobject->type = GETPOSTINT('socialcontrib');
	$createdobject->label = GETPOST('label', 'alphanohtml');
	$createdobject->date_ech = dol_mktime(12, 0, 0, GETPOSTINT("echmonth"), GETPOSTINT("echday"), GETPOSTINT("echyear"));
	$createdobject->period = dol_mktime(12, 0, 0, GETPOSTINT("periodmonth"), GETPOSTINT("periodday"), GETPOSTINT("periodyear"));
	$createdobject->amount = price2num(GETPOST('amount', 'alpha'), 'MT');
	$createdobject->fk_user = (GETPOSTINT('usertaxid') > 0 ? GETPOSTINT('usertaxid') : 0);
	$createdobject->paye = ChargeSociales::STATUS_UNPAID;

	$result = $createdobject->create($user);
	if ($result <= 0) {
		$error++;
		setEventMessages($createdobject->error, $createdobject->errors, 'errors');
	} else {
		$createdobject->fetch($createdobject->id);	// To get properties like ref, used by getNomUrl()
		$destdir = $conf->tax->dir_output.'/'.dol_sanitizeFileName((string) $createdobject->ref);
	}
}
if ($action == 'addobject' && $modulepart == 'expensereport') {	// Test on permission already done
	$dateexpense = dol_mktime(0, 0, 0, GETPOSTINT("datemonth"), GETPOSTINT("dateday"), GETPOSTINT("dateyear"));
	$fuser = new User($db);
	$fuser->fetch(GETPOSTINT('userexpensereportid'));

	// Search a draft expense report of the employee whose period includes the date of expense
	$createdobject = new ExpenseReport($db);
	$sql = "SELECT rowid FROM ".$db->prefix()."expensereport";
	$sql .= " WHERE fk_user_author = ".((int) $fuser->id);
	$sql .= " AND fk_statut = ".((int) ExpenseReport::STATUS_DRAFT);
	$sql .= " AND date_debut <= '".$db->escape(dol_print_date($dateexpense, 'dayrfc'))."' AND date_fin >= '".$db->escape(dol_print_date($dateexpense, 'dayrfc'))."'";
	$sql .= " AND entity IN (".getEntity('expensereport').")";
	$sql .= " ORDER BY rowid DESC";
	$sql .= $db->plimit(1);
	$resql = $db->query($sql);
	$obj = ($resql ? $db->fetch_object($resql) : null);
	if (!$resql) {
		$error++;
		setEventMessages($db->lasterror(), null, 'errors');
	} elseif ($obj) {
		$createdobject->fetch($obj->rowid);
	} else {
		// No draft found, so we create a new expense report for the month of the expense
		$tmpdate = dol_getdate($dateexpense);
		$createdobject->date_debut = dol_get_first_day($tmpdate['year'], $tmpdate['mon']);
		$createdobject->date_fin = dol_get_last_day($tmpdate['year'], $tmpdate['mon']);
		$createdobject->fk_user_author = $fuser->id;
		$createdobject->fk_user_validator = $fuser->fk_user_expense_validator;
		$createdobject->status = ExpenseReport::STATUS_DRAFT;

		if (!getDolGlobalString('EXPENSEREPORT_ALLOW_OVERLAPPING_PERIODS') && $createdobject->periodExists($fuser, $createdobject->date_debut, $createdobject->date_fin) > 0) {
			$error++;
			setEventMessages($langs->trans("ErrorDoubleDeclaration"), null, 'errors');
		} else {
			$result = $createdobject->create($user);
			if ($result <= 0) {
				$error++;
				setEventMessages($createdobject->error, $createdobject->errors, 'errors');
			} else {
				$createdobject->fetch($result);
			}
		}
	}
	if (!$error) {
		$destdir = $conf->expensereport->dir_output.'/'.dol_sanitizeFileName($createdobject->ref);
	}
}
if ($action == 'addobject' && in_array($modulepart, array('invoice_supplier', 'salaries', 'chargesociales', 'expensereport'))) {	// Test on permission already done
	// Move the uploaded file as an attached file of the created object
	if (!$error && $destdir) {
		$filetoattach = dol_sanitizeFileName(GETPOST('originalfilename', 'alphanohtml'));
		if (preg_match('/^upload_page-[a-z_]+-uid'.((int) $user->id).'-/', $filetoattach) && dol_is_file($upload_dir.'/'.$filetoattach)) {
			$destfilename = preg_replace('/^upload_page-[a-z_]+-uid\d+(-(thiid|pid|erid|salid)\d+)*-/', '', $filetoattach);	// Markers can be in any order
			dol_mkdir($destdir);
			$result = dol_move($upload_dir.'/'.$filetoattach, $destdir.'/'.$destfilename, '0', 1, 0, 1, array('gen_or_uploaded' => 'uploaded'));
			if (!$result) {
				$error++;
				$langs->load("errors");
				setEventMessages($langs->trans("ErrorFailToRenameFile", $filetoattach, $destfilename), null, 'errors');
			} else {
				dol_delete_file($upload_dir.'/'.$filetoattach.'.json');
			}
		}
	}

	// For an expense report, we add the line of expense, linked to the file we just attached (as done by expensereport/card.php)
	if (!$error && $createdobject instanceof ExpenseReport) {
		$fk_ecm_files = 0;
		if (!empty($destfilename)) {
			include_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmfiles.class.php';
			$ecmfiles = new EcmFiles($db);
			$ecmfiles->fetch(0, '', 'expensereport/'.dol_sanitizeFileName($createdobject->ref).'/'.$destfilename);
			$fk_ecm_files = (int) $ecmfiles->id;
		}
		$vatrate = (GETPOST('vat_rate', 'alpha') !== '' ? price2num(GETPOST('vat_rate', 'alpha')) : 0);
		$result = $createdobject->addline(1, (float) price2num(GETPOST('amount_ttc', 'alpha'), 'MU'), $feetypeid, $vatrate, $dateexpense, GETPOST('comments', 'alphanohtml'), 0, 0, 0, $fk_ecm_files);
		if ($result <= 0) {
			$error++;
			setEventMessages($createdobject->error, $createdobject->errors, 'errors');
		}
	}

	if (!$error) {
		$db->commit();

		// Redirect to the card of the created object (or of the invoice the file has been attached to).
		// The confirmation message is shown on the card by setEventMessages().
		$urltocreatedobject = '/fourn/facture/card.php?id='.$createdobject->id;
		if ($createdobject instanceof Salary) {
			$urltocreatedobject = '/salaries/card.php?id='.$createdobject->id;
			setEventMessages($langs->trans("SalaryCreatedFromFile"), null, 'mesgs');
		} elseif ($createdobject instanceof ChargeSociales) {
			$urltocreatedobject = '/compta/sociales/card.php?id='.$createdobject->id;
			setEventMessages($langs->trans("SocialContributionCreatedFromFile"), null, 'mesgs');
		} elseif ($createdobject instanceof ExpenseReport) {
			$urltocreatedobject = '/expensereport/card.php?id='.$createdobject->id;
			setEventMessages($langs->trans("ExpenseAddedFromFile"), null, 'mesgs');
		} elseif ($attachtoexistinginvoice) {
			setEventMessages($langs->trans("FileAttachedToExistingInvoice"), null, 'mesgs');
		} else {
			setEventMessages($langs->trans("DraftInvoiceCreatedFromFile"), null, 'mesgs');
		}
		header("Location: ".dol_buildpath($urltocreatedobject, 1));
		$db->close();
		exit;
	} else {
		$db->rollback();
		$createdobject = null;
		$action = 'showsummary';
	}
}


/*
 * View
 */

$form = new Form($db);

// Important: Following code is to avoid page request by browser and PHP CPU at each Dolibarr page access.
/*
if (GETPOSTINT('cache')) {
	header('Cache-Control: max-age='.GETPOSTINT('cache').', public');
	// For a .php, we must set an Expires to avoid to have it forced to an expired value by the web server
	header('Expires: '.gmdate('D, d M Y H:i:s', dol_now('gmt') + GETPOSTINT('cache')).' GMT');
	// HTTP/1.0
	header('Pragma: token=public');
} else {
	// HTTP/1.0
	header('Cache-Control: no-cache');
}
*/

$title = $langs->trans("UploadFile");
$help_url = '';

$arrayofjs = array();
$arrayofcss = array();

llxHeader('', $title, $help_url, '', 0, 0, $arrayofjs, $arrayofcss, '', 'mod-upload page-card');

print load_fiche_titre('', '', '', 0, '', '', '<h2>'.img_picto('', 'upload').' '.$title.'</h2>');


// Instantiate hooks of thirdparty module
$hookmanager->initHooks(array('uploadform'));

// Define $uploadform
$uploadform = '';


// Form to upload a supplier invoice
if (empty($action)) {
	$uploadform = '<div class="display-flex">';

	if ($canUploadSupplierInvoice) {
		$prodtext = $langs->trans("RefOrLabel");

		$langs->load("bills");
		$uploadform .= '
		<div id="supplierinvoice" class="flex-item flex-item-uploadfile">'.img_picto('', 'bill', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("SupplierInvoice").'<br><br>';

		//$uploadform .= '<div class="disableautoopen paddingbottom">';
		//$uploadform .= '<input type="checkbox" name="newsupplierinvoice" id="newsupplierinvoice" value="1" checked="checked" class="disableautoopen"><label for="newsupplierinvoice" class="disableautoopen">'.$langs->trans("NewInvoice").'</label><br>';
		//$uploadform .= '</div>';

		$uploadform .= img_picto('', 'company', 'class="pictofixedwidth"');
		$uploadform .= $form->select_company($socid, 'socid', '(statut:=:0)', $langs->transnoentitiesnoconv("Supplier"), 0, 0, array(), 0, 'maxwidth200 disableautoopen');

		$uploadform .= '<br>';

		//$uploadform .= $form->select_produits_fournisseurs(0, $prodid, 'prodid', '', '', 0, 1, 2, $prodtext, 0, array(), GETPOSTINT('socid'), '1', 0, 'maxwidth200 disableautoopen', 0, '', null, 1);
		$uploadform .= img_picto('', 'product', 'class="pictofixedwidth"');
		// One line per product (not one per supplier price), restricted to products on purchase
		$uploadform .= $form->select_produits($prodid, 'prodid', '', 0, 0, -1, 2, '', 1, array(), 0, $prodtext, 0, 'maxwidth200 disableautoopen', 1, '', null, 1, 1);

		$uploadform .= '<br>';

		$uploadform .= '<br>
		<small class="opacitymedium">'.$langs->trans("OrClickToSelectAFile").'...</small>
		</div>
		</div>';
	} elseif (isModEnabled('supplier_invoice')) {
		$langs->load("bills");
		$uploadform .= '
		<div class="flex-item flex-item-uploadfile opacitymedium cursornotallowed">'.img_picto('', 'bill', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("SupplierInvoice").'<br><br>
		<small>'.$langs->trans("NotEnoughPermissions").'</small>
		</div>
		</div>';
	}

	// Form to upload an expense report
	if ($canUploadExpenseReport) {
		$langs->load("trips");
		$uploadform .= '
		<div id="userexpensereport" class="flex-item flex-item-uploadfile">'.img_picto('', 'expensereport', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("ExpenseReport").'<br><br>';

		$uploadform .= img_picto('', 'user', 'class="pictofixedwidth"');
		//$uploadform .= '<span class="disableautoopen">';
		$uploadform .= $form->select_dolusers(GETPOSTINT('userexpensereportid') > 0 ? GETPOSTINT('userexpensereportid') : $user->id, 'userexpensereportid', $langs->transnoentitiesnoconv("User"), null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);
		//$uploadform .= '</span>';

		$uploadform .= '<br>';

		$uploadform .= img_picto('', 'invoice', 'class="pictofixedwidth"');
		$uploadform .= $form->select_type_fees(GETPOSTINT('feetypeid') > 0 ? GETPOSTINT('feetypeid') : -1, 'feetypeid', $langs->transnoentitiesnoconv("TypeFees"), 'maxwidth200 disableautoopen', 1, 1);

		$uploadform .= '<br>';

		$uploadform .= '<br>
		<small class="opacitymedium">'.$langs->trans("OrClickToSelectAFile").'...</small>
		</div>
		</div>';
	} elseif (isModEnabled('expensereport')) {
		$langs->load("trips");
		$uploadform .= '
		<div class="flex-item flex-item-uploadfile opacitymedium cursornotallowed">'.img_picto('', 'expensereport', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("ExpenseReport").'<br><br>
		<small>'.$langs->trans("NotEnoughPermissions").'</small>
		</div>
		</div>';
	}


	// Form to upload a salary document
	if ($canUploadSalaries) {
		$langs->load("salaries");
		$uploadform .= '
		<div id="userpayroll" class="flex-item flex-item-uploadfile">'.img_picto('', 'salary', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("Salaries").'<br><br>';

		$uploadform .= img_picto('', 'user', 'class="pictofixedwidth"');
		$uploadform .= $form->select_dolusers(GETPOSTINT('usersalaryid') > 0 ? GETPOSTINT('usersalaryid') : -1, 'usersalaryid', $langs->transnoentitiesnoconv("Employee"), null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);

		$uploadform .= '<br>';

		$uploadform .= '<br>
		<small class="opacitymedium">'.$langs->trans("OrClickToSelectAFile").'...</small>
		</div>
		</div>';
	} elseif (isModEnabled('salaries')) {
		$langs->load("salaries");
		$uploadform .= '
		<div class="flex-item flex-item-uploadfile opacitymedium cursornotallowed">'.img_picto('', 'salary', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("Salaries").'<br><br>
		<small>'.$langs->trans("NotEnoughPermissions").'</small>
		</div>
		</div>';
	}

	// Form to upload a salary document
	if ($canUploadTax) {
		$langs->loadLangs(array("compta"));
		$uploadform .= '
		<div id="socialcontribution" class="flex-item flex-item-uploadfile">'.img_picto('', 'invoice', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("SocialContribution").'<br><br>';

		include_once DOL_DOCUMENT_ROOT.'/core/class/html.formsocialcontrib.class.php';
		$formsocialcontrib = new FormSocialContrib($db);

		$uploadform .= img_picto('', 'invoice', 'class="pictofixedwidth"');
		$uploadform .= $formsocialcontrib->select_type_socialcontrib(GETPOST('socialcontrib', 'alpha') ? GETPOSTINT('socialcontrib') : -1, 'socialcontrib', $langs->transnoentities("TypeContrib"), 0, 0, 'minwidth150 maxwidth200 disableautoopen', 0, 1);

		$uploadform .= '<br>';

		$uploadform .= img_picto('', 'user', 'class="pictofixedwidth"');
		$uploadform .= $form->select_dolusers(GETPOSTINT('usertaxid') > 0 ? GETPOSTINT('usertaxid') : -1, 'usertaxid', $langs->transnoentitiesnoconv("Employee"), null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);

		$uploadform .= '<br>
		<small class="opacitymedium">'.$langs->trans("OrClickToSelectAFile").'...</small>
		</div>
		</div>';
	} elseif (isModEnabled('tax')) {
		$langs->loadLangs(array("compta"));
		$uploadform .= '
		<div class="flex-item flex-item-uploadfile opacitymedium cursornotallowed">'.img_picto('', 'invoice', 'class="fa-2x"').'<br>
		<div>'.$langs->trans("SocialContribution").'<br><br>
		<small>'.$langs->trans("NotEnoughPermissions").'</small>
		</div>
		</div>';
	}

	$uploadform .= '</div>';
}



// Execute hook printSearchForm
$parameters = array('uploadform' => $uploadform);
$reshook = $hookmanager->executeHooks('printUploadForm', $parameters); // Note that $action and $object may have been modified by some hooks
if (empty($reshook)) {
	$uploadform .= $hookmanager->resPrint;
} else {
	$uploadform = $hookmanager->resPrint;
}

$uploadform .= '<br>';


if ($action == 'uploadfile' || $action == 'showsummary') {
	//print '<b>'.$langs->trans("ImportingFile", $originalfilename).'</b><br>';
	//print '<br>';

	// Blinking dots shown after the progress messages (the blinking is stopped by removing the span)
	print '<style>
.blink { animation: blinkerdots 1s linear infinite; }
@keyframes blinkerdots { 50% { opacity: 0; } }
</style>';

	print '<div class="'.($action == 'showsummary' ? 'green' : 'neutral').'" style="padding-left: 20px; padding-right: 20px;'.($action == 'showsummary' ? ' border-left: solid 5px #118822;' : '').'">';

	print '<div class="marginbottom">';
	if ($action == 'showsummary') {
		// Name of the original file to show: the value posted by the form of the "uploadfile" action, or the posted
		// originalfilename cleaned of the prefix and ids added during the upload (so the prefix is never shown)
		$filenamefordisplay = (string) GETPOST('displayedfilename', 'alphanohtml');
		if ($filenamefordisplay === '' || preg_match('/^upload_page-/', $filenamefordisplay)) {
			$filenamefordisplay = preg_replace('/^upload_page-[a-z_]+(-uid\d+|-thiid\d+|-pid\d+|-erid\d+|-salid\d+)+-/', '', (string) GETPOST('originalfilename', 'alphanohtml'));
		}
		print $langs->trans("AIProcessingDocumentPleaseWait", dol_trunc($filenamefordisplay, 32, 'middle'), $ai->getApiService());
		// Duration of the processing, posted by the form of the "uploadfile" action, or computed from the
		// modification times of the uploaded file and of its JSON cache file saved at the end of the processing
		$processingduration = GETPOSTFLOAT('processingduration');
		if ($processingduration <= 0) {
			$fileforduration = dol_sanitizeFileName(GETPOST('originalfilename', 'alphanohtml'));
			if (preg_match('/^upload_page-[a-z_]+-uid'.((int) $user->id).'-/', $fileforduration)
				&& dol_is_file($upload_dir.'/'.$fileforduration) && dol_is_file($upload_dir.'/'.$fileforduration.'.json')) {
				$processingduration = dol_filemtime($upload_dir.'/'.$fileforduration.'.json') - dol_filemtime($upload_dir.'/'.$fileforduration);
			}
		}
		if ($processingduration > 0) {
			print '<br><span id="ajax-progress-message">'.$langs->trans("AIProcessingDocumentAnalyzingComplete", sprintf('%.1f', $processingduration)).'</span>';
		}
	} else {
		print $langs->trans("AIProcessingDocumentPleaseWait", dol_trunc($uploadedfilename, 32, 'middle'), $ai->getApiService());
		print '<br><span id="ajax-progress-message">'.$langs->trans("AIProcessingDocumentConvertingIntoText", $converternamefortext).'</span><span class="blink"> ...</span>';
	}
	print '</div>';
	print '<br>';

	print '<div class="progress" title="80%">
	    <div class="progress-bar" role="progressbar" style="width: '.($action == 'showsummary' ? '100' : '0').'%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
	</div>';

	print '</div>';
	print '<br>';
}

if ($action == 'uploadfile') {
	// Add AJAX call script ($ajaxFileUrl is core/ajax/ajaxuploadpage.php?filename=...) where filename is into $conf->user->dir_temp.'/import';
	// ajaxuploadpage returns a JSON string also saved as filename.json.
	if (!empty($ajaxFileUrl)) {
		print '<script>
		$(document).ready(function() {
			$("#form-result-back").on("click", function() {
				window.location.href = $(this).data("url");
			});

			var ajaxUrlBase = \''.dol_escape_js($ajaxFileUrl).'\';
			var timestartprocessing = Date.now();

			console.log(\'Call ajaxFileUrl (step converttotext): \'.concat(ajaxUrlBase, "&step=converttotext"));
			$.ajax({
				url: ajaxUrlBase.concat("&step=converttotext"),
				type: "GET",
				dataType: "json",
				beforeSend: function() {
					$(".progress-bar").css("width", "25%");
				},
				success: function(data, textStatus, jqXHR) {
					if (jqXHR.status === 200) {
						// The conversion of the file into text is complete, we can ask the AI to analyze it
						console.log("Conversion of the file into text complete, call the analysis");
						$("#ajax-progress-message").text(\''.dol_escape_js($langs->transnoentitiesnoconv("AIProcessingDocumentAskingAnalyze", $modelforanalysis)).'\');
						$(".progress-bar").css("width", "60%");
						$.ajax({
							url: ajaxUrlBase.concat("&step=analyze"),
							type: "GET",
							dataType: "json",
							success: function(data, textStatus, jqXHR) {
								if (jqXHR.status === 200) {
									// Display the JSON content
									console.log("Fill the #ajax-result with json result");
									console.log(data);
									// Store the JSON encoded in base64 (UTF-8 safe) so it is not altered when posted
									$("#ajax-result").val(btoa(Array.from(new TextEncoder().encode(JSON.stringify(data, null, 2)), function (c) { return String.fromCharCode(c); }).join("")));
									$(".progress-bar").css("width", "100%");

									$("span.blink").remove();
									var durationofprocessing = ((Date.now() - timestartprocessing) / 1000).toFixed(1);
									// The translation is made with "%s" as parameter, so the %s of the template survives the sprintf() done by transnoentitiesnoconv(). Not encoded because .text() is used
									$("#ajax-progress-message").text(\''.dol_escape_js($langs->transnoentitiesnoconv("AIProcessingDocumentAnalyzingComplete", '%s')).'\'.replace("%s", durationofprocessing));
									$("#processing-duration").val(durationofprocessing);

									// Submit the form directly to show the summary of the analysis (instead of showing the button Next)
									$("#form-result").submit();
								} else {
									console.log("We received an error");
									$("span.blink").remove();

									// Display error if status is not 200
									$("#ajax-result-message").html("<div class=\"error\">Error: HTTP status " + jqXHR.status + "</div>");
									// Replace the button Next by the button to go back to restart
									$("#form-result-submit").hide();
									$("#form-result-back").show();
								}
							},
							error: function(jqXHR, textStatus, errorThrown) {
								// Display error
								console.log("We received an error");
								$("span.blink").remove();
								// Show the messages of the JSON answer {"errors": [...]} as text, or the raw answer if it is not this format
								var errormsg = (jqXHR.responseJSON && jqXHR.responseJSON.errors) ? jqXHR.responseJSON.errors.join(" - ") : (jqXHR.responseText || errorThrown || "Unknown error");
								$("#ajax-result-message").html($("<div class=\"error\"></div>").text("Error: " + errormsg));
								$(".progress-bar").css("width", "100%");
								// Replace the button Next by the button to go back to restart
								$("#form-result-submit").hide();
								$("#form-result-back").show();
							}
						});
					} else {
						console.log("We received an error");
						$("span.blink").remove();

						// Display error if status is not 200
						$("#ajax-result-message").html("<div class=\"error\">Error: HTTP status " + jqXHR.status + "</div>");
						// Replace the button Next by the button to go back to restart
						$("#form-result-submit").hide();
						$("#form-result-back").show();
					}
				},
				error: function(jqXHR, textStatus, errorThrown) {
					// Display error
					console.log("We received an error");
					$("span.blink").remove();
					// Show the messages of the JSON answer {"errors": [...]} as text, or the raw answer if it is not this format
					var errormsg = (jqXHR.responseJSON && jqXHR.responseJSON.errors) ? jqXHR.responseJSON.errors.join(" - ") : (jqXHR.responseText || errorThrown || "Unknown error");
					$("#ajax-result-message").html($("<div class=\"error\"></div>").text("Error: " + errormsg));
					$(".progress-bar").css("width", "100%");
					// Replace the button Next by the button to go back to restart
					$("#form-result-submit").hide();
					$("#form-result-back").show();
				}
			});
		});
		</script>';
	}

	// Example of JSON result when importing a supplier PDF invoice
	/* {
		  "document_info": {
			"type": "Facture",
			"invoice_number": "MSTRL-API-1234-001",
			"invoice_reference": "Pro - Annual",
			"issue_date": "2026-08-21",
			"due_date": "2026-08-21",
			"payment_terms": {
			  "days": 0,
			  "description": "0 jours"
			},
			"organization": "MyBigCompany"
		  },
		  "vendor": {
			"name": "Mistral AI SAS",
			"address": {
			  "street": "15, rue des Halles",
			  "postal_code": "75001",
			  "city": "Paris",
			  "country": "France"
			},
			"vat_number": "FR95952418325",
			"professional_id": {
			  "siren": "952 418 325",
			  "capital": "19,189.04 €",
			  "rcs": "Paris"
			},
			"email": "no-reply@mistral.ai",
			"contact_url": "https://help.mistral.ai/en"
		  },
		  "recipient": {
			"name": "MyBigCompany",
			"address": {
			  "street": "1 rue de la paix",
			  "postal_code": "75000",
			  "city": "Paris",
			  "country": "France"
			},
			"vat_number": "FR012345678901",
			"email": "contact@mybigcompany.com"
		  },
		  "items": [
			{
			  "description": "Fee for use- August",
			  "service": "Pro - Annual",
			  "quantity": 1,
			  "unit_price": 143.9,
			  "vat_rate": 20,
			  "total_excluding_tax": 143.9,
			  "total_including_tax": 172.68,
			  "period_start": "2026-08-21",
			  "period_end": "2027-08-20"
			}
		  ],
		  "summary": {
			"subtotal_excluding_tax": 143.9,
			"tax": {
			  "rate": 20,
			  "amount": 28.78,
			  "description": "EU FR Standard (20.0% sur 143,90 €)"
			},
			"total_including_tax": 172.68
		  },
		  "payment_info": {
			"due_date": "2026-08-21",
			"amount_due": 172.68,
			"currency": "EUR"
		  },
		  "other": {
			"notes": [
			  {
				"type": "legal",
				"content": "Mistral AI - SAS au capital de 19,189.04€ - 952 418 325 R.C.S. Paris"
			  },
			  {
				"type": "contact",
				"content": "For any inquiry, please refer to https://help.mistral.ai/en"
			  }
			]
		  }
		}
	 */

	print '<form class="" id="form-result" method="POST" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="showsummary">';
	print '<input type="hidden" name="modulepart" value="'.$modulepart.'">';
	print '<input type="hidden" name="socid" value="'.$socid.'">';
	print '<input type="hidden" name="prodid" value="'.($prodid > 0 ? 'idprod_'.$prodid : '').'">';
	print '<input type="hidden" name="usersalaryid" value="'.GETPOSTINT('usersalaryid').'">';
	print '<input type="hidden" name="socialcontrib" value="'.GETPOSTINT('socialcontrib').'">';
	print '<input type="hidden" name="usertaxid" value="'.GETPOSTINT('usertaxid').'">';
	print '<input type="hidden" name="userexpensereportid" value="'.GETPOSTINT('userexpensereportid').'">';
	print '<input type="hidden" name="feetypeid" value="'.$feetypeid.'">';
	print '<input type="hidden" name="originalfilename" value="'.$fullnewname.'">';
	print '<input type="hidden" name="jsonstring" id="ajax-result" value="">';	// Fill by the ajax answer with the JSON encoded in base64
	print '<input type="hidden" name="displayedfilename" value="'.dolPrintHTMLForAttribute($uploadedfilename).'">';
	print '<input type="hidden" name="processingduration" id="processing-duration" value="">';	// Fill by the JS at the end of the processing
	print '<div id="ajax-result-message"></div>';
	if ($action == 'uploadfile') {
		print '<br>';
		// The buttons are hidden until the end of the ajax call: Next is shown on success, Go back on error
		print '<input type="submit" name="form-result-submit" id="form-result-submit" class="button" style="display: none" value="'.$langs->trans("Next").'">';
		print '<input type="button" name="form-result-back" id="form-result-back" class="button" style="display: none" value="'.$langs->trans("GoBack").'" data-url="'.dolPrintHTMLForAttributeUrl($_SERVER["PHP_SELF"]).'">';
	}
	print '</form>'."\n";
	print "\n";
}

if ($action == 'showsummary') {
	print '<form class="" id="summary-result" method="POST" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
	// On wide screens (>= 1280), the summary and the preview of the file are shown side by side,
	// both stretched to the height of the tallest one
	print '<style>
@media (min-width: 1600px) {
	#summary-result { display: flex; flex-wrap: wrap; align-items: stretch; }
	#divsummary { flex: 1 1 58%; display: flex; }
	#divpreview { flex: 1 1 40%; }
}
@media (min-width: 1280px) {
	#summary-result { display: flex; flex-wrap: wrap; align-items: stretch; }
	#divsummary { flex: 1 1 35%; display: flex; }
	#divpreview { flex: 1 1 40%; }
}
</style>';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="addobject">';
	print '<input type="hidden" name="modulepart" value="'.$modulepart.'">';
	print '<input type="hidden" name="originalfilename" value="'.dolPrintHTMLForAttribute(GETPOST('originalfilename', 'alphanohtml')).'">';
	print '<div id="ajax-result-message"></div>';
	//print '<br>';

	//print load_fiche_titre('Summary', '', 'upload');

	print '<div id="divsummary">';
	print '<div class="neutral" style="margin-top: 0px; margin-bottom: 0px">';

	print '<input type="hidden" name="token" value="'.newToken().'">';

	// Read the result of the AI service from the JSON cache file saved by ajaxuploadpage.php, or from the posted value as fallback
	$jsonstring = (string) base64_decode(GETPOST('jsonstring', 'alpha'), true);	// The posted JSON is encoded in base64. Strict mode returns false (so '') on invalid chars.
	$filejsoncache = dol_sanitizeFileName(GETPOST('originalfilename', 'alphanohtml'));
	if (preg_match('/^upload_page-[a-z_]+-uid'.((int) $user->id).'-/', $filejsoncache) && dol_is_file($upload_dir.'/'.$filejsoncache.'.json')) {
		$jsonstring = (string) file_get_contents($upload_dir.'/'.$filejsoncache.'.json');
	}

	$json = null;
	if (!empty($jsonstring)) {		// This can happen if we resubmit a page after doc was created, both jsonsting and cache file does not exists anymore.
		$json = json_decode($jsonstring, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			print '<!-- JSON string -->';
			// Insert a space between consecutive dashes so content can't close the HTML comment ("-->" or "--!>")
			print '<!-- '.preg_replace('/-(?=-)/', '- ', $jsonstring).' -->';
			//print '<!-- '.$jsonstring.' -->';
		} else {
			print 'Failed to decode the result of the AI service. Error: '.dolPrintHTML(json_last_error_msg());
			print '<br>';
			print 'Result: '.dolPrintHTML($jsonstring);
			print '<br>';
			print '<br>';
			$json = null;
		}
	}

	if ($modulepart == 'invoice_supplier') {
		$langs->loadLangs(array("bills", "companies", "products"));

		// Parse JSON to get information for an invoice
		$invoiceindoc = $ai->decodeJsonIntoArray(is_array($json) ? $json : array(), 'supplier_invoice');

		// If the document has a due date but no invoice date, we use the due date as invoice date
		if (empty($invoiceindoc['issue_date']) && !empty($invoiceindoc['due_date'])) {
			$invoiceindoc['issue_date'] = $invoiceindoc['due_date'];
		}

		//var_dump($json, $invoiceindoc);

		print "\n\n";
		print '<div id="supplierinvoice" class="">';

		//print '<div class="inline-block">'.img_picto('', 'bill', '').' '.$langs->trans("SupplierInvoice").'</div>';
		//print '<br><br>';

		$nameindoc = (string) $invoiceindoc['vendor_name'];
		$addressindoc = (string) $invoiceindoc['vendor_address'];
		$idprof1indoc = (string) $invoiceindoc['vendor_profid1'];
		$idprof2indoc = (string) $invoiceindoc['vendor_profid2'];
		$emailindoc = (string) $invoiceindoc['vendor_email'];
		$vatnumberindoc = (string) $invoiceindoc['vendor_vat_number'];
		$phoneindoc = (string) $invoiceindoc['vendor_phone'];
		$zipindoc = (string) $invoiceindoc['vendor_zip'];
		$townindoc = (string) $invoiceindoc['vendor_town'];
		$countryindoc = (string) $invoiceindoc['vendor_country'];


		// Thirdparty
		$tmpthirdparty = new Societe($db);
		print img_picto('', 'company', 'class="pictofixedwidth"').$langs->trans("ThirdParty").'<br>';
		$resultfindthirdparty = 0;
		if (GETPOSTINT('socid')) {
			$tmpthirdparty->fetch(GETPOSTINT('socid'));
			// TODO We can show a warning if we find a diff with autodetected value $nameindoc
		} else {
			// Try to find thirdparty
			$resultfindthirdparty = $tmpthirdparty->findNearest(0, $nameindoc, '', '', $idprof1indoc, $idprof2indoc, '', '', '', '', $emailindoc, $nameindoc, 0, 1, $vatnumberindoc);	// Filter on supplier only (is_client not filtered) because we are importing a supplier invoice

			if ($resultfindthirdparty > 0) {
				$tmpthirdparty->fetch($resultfindthirdparty);
			}
		}

		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$s = $nameindoc;
		if (!empty($addressindoc)) {
			$s .= ', &nbsp;'.$addressindoc;
		}
		if (!$s) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';
		if (empty($tmpthirdparty->id)) {
			if ($resultfindthirdparty == -2) {
				// Several thirdparties match the data extracted from the document (often a duplicate name, the search is case-insensitive)
				print '<span class="warning">'.dolPrintHTML($langs->trans("SeveralThirdPartiesMatchDataFoundInDocument", $nameindoc)).'</span><br>';
			} elseif ($s) {
				print '<span class="warning">'.$langs->trans("NotFoundInDatabase").'</span><br>';
			}
			print $form->select_company($socid, 'socid', '((s.fournisseur:=:1) AND (s.status:=:1))', 'ChooseTheThirdPartyTouse', 1, 0, array(), 0, 'minwidth300 maxwidth400 disableautoopen', '', '', 1, array(), false, array(), 'supplier');
			//print ' &nbsp; '.$langs->trans("or").' &nbsp; <input type="checkbox" name="createthirdparty" id="createthirdparty" value="1" checked><label for="createthirdparty"> '.$langs->trans("CreateIt").'</label>';
			if ($user->hasRight('societe', 'creer')) {
				$langs->load("companies");
				// Back to the summary (the result of the AI analysis is read again from its JSON cache file), with the new thirdparty id
				$paramsbacktosummary = array('action' => 'showsummary', 'modulepart' => $modulepart, 'originalfilename' => GETPOST('originalfilename', 'alphanohtml'), 'socid' => '--IDFORBACKTOPAGE--');
				if (GETPOST('prodid', 'alpha') !== '') {
					$paramsbacktosummary['prodid'] = GETPOST('prodid', 'alpha');
				}
				if (GETPOST('supplierref', 'alphanohtml') !== '') {
					$paramsbacktosummary['supplierref'] = GETPOST('supplierref', 'alphanohtml');
				}
				// Prefill the thirdparty creation form with the vendor data detected into the document
				$paramstocreatethirdparty = array();
				if ($nameindoc !== '') {
					$paramstocreatethirdparty['name'] = $nameindoc;
				}
				if ($addressindoc !== '') {
					$paramstocreatethirdparty['address'] = $addressindoc;
				}
				if ($phoneindoc !== '') {
					$paramstocreatethirdparty['phone'] = $phoneindoc;
				}
				if ($emailindoc !== '') {
					$paramstocreatethirdparty['email'] = $emailindoc;
				}
				if ($vatnumberindoc !== '') {
					$paramstocreatethirdparty['tva_intra'] = $vatnumberindoc;
				}
				if ($idprof1indoc !== '') {
					$paramstocreatethirdparty['idprof1'] = $idprof1indoc;
				}
				if ($idprof2indoc !== '') {
					$paramstocreatethirdparty['idprof2'] = $idprof2indoc;
				}
				if ($zipindoc !== '') {
					$paramstocreatethirdparty['zipcode'] = $zipindoc;
				}
				if ($townindoc !== '') {
					$paramstocreatethirdparty['town'] = $townindoc;
				}
				if ($countryindoc !== '') {
					$countryidindoc = (int) dol_getIdFromCode($db, $countryindoc, 'c_country', 'code', 'rowid');
					if (empty($countryidindoc)) {
						$countryidindoc = (int) dol_getIdFromCode($db, $countryindoc, 'c_country', 'label', 'rowid');
					}
					if (!empty($countryidindoc)) {
						$paramstocreatethirdparty['country_id'] = $countryidindoc;
					}
				}
				$paramstocreatethirdparty = array_merge(array('action' => 'create', 'client' => 0, 'fournisseur' => 1, 'backtopage' => dolBuildUrl($_SERVER["PHP_SELF"], $paramsbacktosummary)), $paramstocreatethirdparty);
				print ' <a href="'.dolBuildUrl(DOL_URL_ROOT.'/societe/card.php', $paramstocreatethirdparty).'"><span class="fa fa-plus-circle valignmiddle paddingleft" title="'.$langs->trans("AddThirdParty").'"></span></a>';
			}
		} else {
			print '<span class="valignmiddle">'.$langs->trans("WillUse").'</span> ';
			print $tmpthirdparty->getNomUrl(1);
			print '<input type="hidden" name="socid" value="'.$tmpthirdparty->id.'">';
		}


		print "\n";
		print '<br><br><hr style="margin: 0px"><br>';
		print "\n";


		// @phan-suppress-next-line PhanTypeMismatchDimFetch
		$nameprodindoc = $invoiceindoc['items'][0]['description'];
		if (empty($nameprodindoc) && !empty($invoiceindoc['items'][0]['service'])) {
			$nameprodindoc = $invoiceindoc['items'][0]['service'];
		}
		$nbofitems = 0;
		if (!empty($invoiceindoc['lines']) && is_array($invoiceindoc['lines'])) {
			$nbofitems = count($invoiceindoc['lines']);
		}

		// Product ($prodid was already converted into a product id at top of page)

		$tmpproduct = new Product($db);
		print img_picto('', 'product', 'class="pictofixedwidth"').$langs->trans("Product").'<br>';

		$amount_ttc = (GETPOSTFLOAT('amount_ttc', '', 2) ? price(GETPOSTFLOAT('amount_ttc', '', 2)) : ($invoiceindoc['total_ttc'] ?? ''));
		$vat_rate = (GETPOSTFLOAT('vat_rate', '', 2) ? price(GETPOSTFLOAT('vat_rate', '', 2)) : ($invoiceindoc['vat_rate'] ?? ''));

		if ($prodid) {
			$tmpproduct->fetch($prodid);
			if (empty($amount_ttc)) {
				// TODO get price of product
			}
		} else {
			//$tmpproduct->ref = $json['ref'];
			// Try to find product
			//$result = $tmpproduct->findNearest(...);
		}


		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$s = $nameprodindoc;
		if (!empty($nbofitems)) {
			$s .= ($s ? ', &nbsp;' : '').$langs->trans("NbOfLines").': '.$nbofitems;
		}
		if (!$s) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';
		if (empty($tmpproduct->id)) {
			// One line per product (not one per supplier price), restricted to products on purchase
			print $form->select_produits(($prodid > 0 ? $prodid : 0), 'prodid', '', 0, 0, -1, 2, '', 1, array(), 0, $langs->trans("ChooseTheProductOrServiceTouse"), 0, 'minwidth300 maxwidth400 disableautoopen', 1, '', null, 1, 1);

			// TODO On selection of product, refresh next section with the product price ref

			$addproducton = (isModEnabled('product') && $user->hasRight('produit', 'creer'));
			$addserviceon = (isModEnabled('service') && $user->hasRight('service', 'creer'));
			// Back to the summary (the result of the AI analysis is read again from its JSON cache file).
			// After creation, product card replaces --IDFORBACKTOPAGE-- with the new product id so it is preselected in the form
			$paramsbacktosummary = array('action' => 'showsummary', 'modulepart' => $modulepart, 'originalfilename' => GETPOST('originalfilename', 'alphanohtml'));
			if (GETPOSTINT('socid') > 0) {
				$paramsbacktosummary['socid'] = GETPOSTINT('socid');
			}
			if (GETPOST('supplierref', 'alphanohtml') !== '') {
				$paramsbacktosummary['supplierref'] = GETPOST('supplierref', 'alphanohtml');
			}
			$urlbacktocancel = dolBuildUrl($_SERVER["PHP_SELF"], $paramsbacktosummary);
			$paramsbacktosummary['prodid'] = 'idprod_--IDFORBACKTOPAGE--';
			$urlbacktoobject = dolBuildUrl($_SERVER["PHP_SELF"], $paramsbacktosummary);
			if ($addproducton || $addserviceon) {
				$langs->load("products");
				if ($addproducton && $addserviceon) {
					print ' <div id="dropdownAddProductAndService" class="dropdown inline-block">';
					print '<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" id="dropdownAddProductAndServiceLink" aria-haspopup="true" aria-expanded="false">';
					print '<span class="fa fa-plus-circle valignmiddle paddingleft"></span>';
					print '</a>';
					print '<div class="dropdown-menu" aria-labelledby="dropdownAddProductAndServiceLink" style="top:auto; left:auto;">';
					print '<a class="dropdown-item" href="'.DOL_URL_ROOT.'/product/card.php?action=create&type=0&backtopage='.urlencode($urlbacktoobject).'&backtopageforcancel='.urlencode($urlbacktocancel).'"> '.$langs->trans("NewProduct").'</a>';
					print '<a class="dropdown-item" href="'.DOL_URL_ROOT.'/product/card.php?action=create&type=1&backtopage='.urlencode($urlbacktoobject).'&backtopageforcancel='.urlencode($urlbacktocancel).'"> '.$langs->trans("NewService").'</a>';
					print '</div>';
					print '</div>';
					print '<script nonce="'.getNonce().'">
					jQuery(document).ready(function() {
						jQuery("#dropdownAddProductAndService .dropdown-toggle").on("click", function(event) {
							console.log("toggle addproduct dropdown");
							event.preventDefault();
							jQuery("#dropdownAddProductAndService").toggleClass("open");
						});
						// Close the dropdown when clicking outside of it
						jQuery(document).on("click", function(event) {
							if (jQuery(event.target).closest("#dropdownAddProductAndService").length == 0) {
								jQuery("#dropdownAddProductAndService").removeClass("open");
							}
						});
					});
					</script>';
				} elseif ($addproducton) {
					print ' <a href="'.DOL_URL_ROOT.'/product/card.php?action=create&type=0&backtopage='.urlencode($urlbacktoobject).'&backtopageforcancel='.urlencode($urlbacktocancel).'" title="'.dol_escape_htmltag($langs->trans("NewProduct")).'"><span class="fa fa-plus-circle valignmiddle paddingleft"></span></a>';
				} else {
					print ' <a href="'.DOL_URL_ROOT.'/product/card.php?action=create&type=1&backtopage='.urlencode($urlbacktoobject).'&backtopageforcancel='.urlencode($urlbacktocancel).'" title="'.dol_escape_htmltag($langs->trans("NewService")).'"><span class="fa fa-plus-circle valignmiddle paddingleft"></span></a>';
				}
			}
		} else {
			print $langs->trans("WillUse").' ';
			print $tmpproduct->getNomUrl(1);
			print '<input type="hidden" name="prodid" value="idprod_'.$tmpproduct->id.'">';
		}

		print '<br>';
		print $langs->trans("VATRate").' ';
		print '<input type="text" class="width75 right" name="vat_rate" id="vat_rate" value="'.$vat_rate.'"> %';

		print '<br>';
		print $langs->trans("TotalTTC").' ';
		print '<input type="text" class="width100 right" name="amount_ttc" id="amount_ttc" value="'.$amount_ttc.'">';

		print "\n";
		print '<br><br><hr style="margin: 0px"><br>';
		print "\n";


		// Supplier invoice
		$tmpinvoice = new FactureFournisseur($db);

		print img_picto('', 'supplier_invoice', 'class="pictofixedwidth"').$langs->trans("SupplierInvoice").'<br>';

		if (!empty($invoiceindoc['supplierref'])) {
			// Try to find supplier invoice

			// Exact match. Always tried first, and always enough on its own.
			$sql = "SELECT rowid, total_ttc FROM " . $db->prefix() . "facture_fourn";
			$sql .= " WHERE ref_supplier = '" . $db->escape($invoiceindoc['supplierref']) . "'";
			$sql .= " AND fk_soc = " . ((int) $tmpthirdparty->id);
			$sql .= " AND entity IN (" . getEntity('facture_fourn') . ")";
			$sql .= " LIMIT 1";
			$resql = $db->query($sql);
			if (!$resql) {
				dol_syslog("SQL Error " . $db->lasterror(), LOG_ERR);
				return -1;
			}
			$obj = $db->fetch_object($resql);
			if ($obj) {
				$tmpinvoice->fetch($obj->rowid);
			}
		}

		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$tmpvalue = array();
		(!empty($invoiceindoc['supplierref']) && !empty($tmpinvoice->id)) ? $tmpvalue[] = $langs->transnoentitiesnoconv("InvoiceRef").': '.$invoiceindoc['supplierref'] : '';
		$invoiceindoc['issue_date'] ? $tmpvalue[] = $langs->transnoentitiesnoconv("DateInvoice").': '.dol_print_date($invoiceindoc['issue_date'], 'day', 'tzuserrel') : '';
		$invoiceindoc['due_date'] ? $tmpvalue[] = $langs->transnoentitiesnoconv("DateDue").': '.dol_print_date($invoiceindoc['due_date'], 'day', 'tzuserrel') : '';
		$invoiceindoc['currency_code'] ? $tmpvalue[] = $langs->transnoentitiesnoconv("Currency").': '.$invoiceindoc['currency_code'] : '';
		$invoiceindoc['invoice_label'] ? $tmpvalue[] = $langs->transnoentitiesnoconv("Label").': '.$invoiceindoc['invoice_label'] : '';

		$s = implode(', ', $tmpvalue);
		// No warning if the only data found is the supplier ref, displayed below for edition
		if (!$s && empty($invoiceindoc['supplierref'])) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';

		print "\n";
		print "\n";
		if (empty($tmpinvoice->id)) {
			// Supplier ref is editable, prefilled with the posted value (when back after an error) or with the value detected in document
			$supplierref = (GETPOSTISSET('supplierref') ? GETPOST('supplierref', 'alphanohtml') : (string) $invoiceindoc['supplierref']);

			print '<br>'.$langs->trans("RefSupplier").' ';
			print '<input type="text" class="minwidth150" name="supplierref" id="supplierref" value="'.dolPrintHTMLForAttribute($supplierref).'">';

			// Invoice subtype, mandatory when used (as on fourn/facture/card.php)
			if (getDolGlobalInt('INVOICE_SUBTYPE_ENABLED')) {
				print '<br><span class="fieldrequired">'.$langs->trans("InvoiceSubtype").'</span> ';
				print $form->getSelectInvoiceSubtype(GETPOSTINT('subtype'), 'subtype', 1, 0, 'minwidth200');
			}

			print '<input type="hidden" name="due_date" value="'.$invoiceindoc['due_date'].'">';
			print '<input type="hidden" name="issue_date" value="'.$invoiceindoc['issue_date'].'">';
			print '<input type="hidden" name="currency_code" value="'.$invoiceindoc['currency_code'].'">';
			print '<input type="hidden" name="invoice_label" value="'.$invoiceindoc['invoice_label'].'">';
		} else {
			// The link is inserted after the translation, because trans() encodes the HTML of its parameters
			print str_replace('__INVOICELINK__', $tmpinvoice->getNomUrl(1), $langs->trans("InvoiceSeemsToAlreadyExist", $tmpinvoice->ref_supplier, '__INVOICELINK__'));
			print '<input type="hidden" name="invoiceid" value="'.$tmpinvoice->id.'">';
		}

		print '<br>
		</div>';
		print "\n";

		print '<br><br><center><input type="submit" name="submit" class="button" value="'.$langs->trans(empty($tmpinvoice->id) ? "CreateBill" : "AttachFileToExistingInvoice").'"></center>';
		print "\n";
	} elseif ($modulepart == 'salaries') {
		$langs->loadLangs(array("salaries", "hrm", "compta", "bills"));

		// Parse JSON to get information for a salary
		$salaryindoc = $ai->decodeJsonIntoArray(is_array($json) ? $json : array(), 'salary');

		// Dates found in document are timestamps of the day in user timezone. We convert them into the same day at noon, as dates of salaries/card.php.
		$arrayofdates = array();
		foreach (array('period_start', 'period_end', 'payment_date') as $keydate) {
			$arrayofdates[$keydate] = '';
			$reg = array();
			if (!empty($salaryindoc[$keydate]) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', dol_print_date($salaryindoc[$keydate], '%Y-%m-%d', 'tzuserrel'), $reg)) {
				$arrayofdates[$keydate] = dol_mktime(12, 0, 0, (int) $reg[2], (int) $reg[3], (int) $reg[1]);
			}
		}
		// Values posted (when back after an error) have priority on values found in document
		$datesp = GETPOSTISSET('datespday') ? dol_mktime(12, 0, 0, GETPOSTINT("datespmonth"), GETPOSTINT("datespday"), GETPOSTINT("datespyear")) : $arrayofdates['period_start'];
		$dateep = GETPOSTISSET('dateepday') ? dol_mktime(12, 0, 0, GETPOSTINT("dateepmonth"), GETPOSTINT("dateepday"), GETPOSTINT("dateepyear")) : $arrayofdates['period_end'];
		$amount = GETPOSTISSET('amount') ? GETPOST('amount', 'alpha') : (is_numeric($salaryindoc['net_to_pay'] ?? null) ? price((float) $salaryindoc['net_to_pay']) : '');
		$label = GETPOSTISSET('label') ? GETPOST('label', 'alphanohtml') : $langs->transnoentitiesnoconv("Salary").($datesp ? ' '.dol_print_date($datesp, '%m/%Y') : '');

		// Search the user matching the employee name found in document, without the civility at the beginning of the name
		$usersalaryidfound = 0;
		$employeename = trim((string) ($salaryindoc['employee_name'] ?? ''));
		do {
			$employeenamebefore = $employeename;
			$employeename = trim((string) preg_replace('/^(monsieur|madame|mademoiselle|messieurs|mesdames|mister|mistress|miss|mrs|mr|ms|mme|mlle|mmes|mm|m|sir|herr|frau|señor|señora|señorita|sr|sra|srta|signora|signor|sig\.ra|sig|dott|dr|doctor|docteur|pr|prof|professeur|professor)(\.|\s|$)+/iu', '', $employeename));
		} while ($employeename != $employeenamebefore && $employeename != '');
		$employeename = (string) preg_replace('/\s+/u', ' ', $employeename);
		if ($employeename != '') {
			// Search first on "Lastname Firstname", then on "Firstname Lastname"
			foreach (array("CONCAT(CONCAT(u.lastname, ' '), u.firstname)", "CONCAT(CONCAT(u.firstname, ' '), u.lastname)") as $sanitizedSqlfullname) {
				$sql = "SELECT u.rowid FROM ".MAIN_DB_PREFIX."user as u";
				$sql .= " WHERE ".$sanitizedSqlfullname." = '".$db->escape($employeename)."'";
				$sql .= " AND u.entity IN (".getEntity('user').")";
				$sql .= $db->plimit(2);
				$resql = $db->query($sql);
				if (!$resql) {
					dol_syslog("SQL Error ".$db->lasterror(), LOG_ERR);
					break;
				}
				// Use the user only if there is no ambiguity
				if ($db->num_rows($resql) == 1) {
					$obj = $db->fetch_object($resql);
					$usersalaryidfound = (int) $obj->rowid;
				}
				$db->free($resql);
				if ($usersalaryidfound > 0) {
					break;
				}
			}
		}

		print "\n\n";
		print '<div id="userpayroll" class="">';

		// Employee
		print img_picto('', 'user', 'class="pictofixedwidth"').$langs->trans("Employee").'<br>';
		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		if (empty($salaryindoc['employee_name'])) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		} else {
			print dolPrintLabel($salaryindoc['employee_name']);
		}
		print '<br><br>';
		print $langs->trans("WillUse").' ';
		print $form->select_dolusers(GETPOSTINT('usersalaryid') > 0 ? GETPOSTINT('usersalaryid') : ($usersalaryidfound > 0 ? $usersalaryidfound : -1), 'usersalaryid', $langs->transnoentitiesnoconv("Employee"), null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);

		print "\n";
		print '<br><br><hr style="margin: 0px"><br>';
		print "\n";

		// Salary
		print img_picto('', 'salary', 'class="pictofixedwidth"').$langs->trans("Salary").'<br>';
		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$tmpvalue = array();
		if ($arrayofdates['period_start'] && $arrayofdates['period_end']) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Period").': '.dol_print_date($arrayofdates['period_start'], 'day').' - '.dol_print_date($arrayofdates['period_end'], 'day');
		}
		if ($arrayofdates['payment_date']) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("DatePayment").': '.dol_print_date($arrayofdates['payment_date'], 'day');
		}
		if (is_numeric($salaryindoc['gross_salary'] ?? null)) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("GrossSalary").': '.price((float) $salaryindoc['gross_salary']);
		}
		if (is_numeric($salaryindoc['net_to_pay'] ?? null)) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("NetToBePaid").': '.price((float) $salaryindoc['net_to_pay']);
		}
		if (!empty($salaryindoc['currency_code'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Currency").': '.dolPrintLabel($salaryindoc['currency_code']);
		}
		$s = implode(', ', $tmpvalue);
		if (!$s) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';
		print $langs->trans("SalaryWillBeCreated").'<br>';

		print $langs->trans("Label").' ';
		print '<input type="text" class="minwidth300" name="label" id="label" value="'.dolPrintHTMLForAttribute($label).'"><br>';
		print $langs->trans("DateStartPeriod").' ';
		print $form->selectDate($datesp, 'datesp', 0, 0, 1, 'summary-result', 1, 0);
		print '<br>';
		print $langs->trans("DateEndPeriod").' ';
		print $form->selectDate($dateep, 'dateep', 0, 0, 1, 'summary-result', 1, 0);
		print '<br>';
		print $langs->trans("NetToBePaid").' ';
		print '<input type="text" class="width100 right" name="amount" id="amount" value="'.dolPrintHTMLForAttribute((string) $amount).'">';
		if (is_numeric($salaryindoc['gross_salary'] ?? null)) {
			print '<input type="hidden" name="gross_salary" value="'.((float) $salaryindoc['gross_salary']).'">';
		}

		print '<br>
		</div>';
		print "\n";

		print '<br><br><center><input type="submit" name="submit" class="button" value="'.$langs->trans("Create").'"></center>';
		print "\n";
	} elseif ($modulepart == 'chargesociales') {
		$langs->loadLangs(array("compta", "hrm", "bills"));
		include_once DOL_DOCUMENT_ROOT.'/core/class/html.formsocialcontrib.class.php';
		$formsocialcontrib = new FormSocialContrib($db);

		// Parse JSON to get information for a social or fiscal tax
		$taxindoc = $ai->decodeJsonIntoArray(is_array($json) ? $json : array(), 'social_contribution');

		// Dates found in document are timestamps of the day in user timezone. We convert them into the same day at noon, as dates of compta/sociales/card.php.
		$arrayofdates = array();
		foreach (array('period_start', 'period_end', 'due_date') as $keydate) {
			$arrayofdates[$keydate] = '';
			$reg = array();
			if (!empty($taxindoc[$keydate]) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', dol_print_date($taxindoc[$keydate], '%Y-%m-%d', 'tzuserrel'), $reg)) {
				$arrayofdates[$keydate] = dol_mktime(12, 0, 0, (int) $reg[2], (int) $reg[3], (int) $reg[1]);
			}
		}
		// Values posted (when back after an error) have priority on values found in document
		$dateech = GETPOSTISSET('echday') ? dol_mktime(12, 0, 0, GETPOSTINT("echmonth"), GETPOSTINT("echday"), GETPOSTINT("echyear")) : $arrayofdates['due_date'];
		$dateperiod = GETPOSTISSET('periodday') ? dol_mktime(12, 0, 0, GETPOSTINT("periodmonth"), GETPOSTINT("periodday"), GETPOSTINT("periodyear")) : $arrayofdates['period_end'];
		$amount = GETPOSTISSET('amount') ? GETPOST('amount', 'alpha') : (is_numeric($taxindoc['amount'] ?? null) ? price((float) $taxindoc['amount']) : '');
		$label = GETPOSTISSET('label') ? GETPOST('label', 'alphanohtml') : trim((string) ($taxindoc['label'] ?? '').(!empty($taxindoc['organization']) && ($taxindoc['organization'] != ($taxindoc['label'] ?? '')) ? ' - '.$taxindoc['organization'] : ''));

		print "\n\n";
		print '<div id="socialcontribution" class="">';

		print img_picto('', 'bill', 'class="pictofixedwidth"').$langs->trans("SocialContribution").'<br>';
		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$tmpvalue = array();
		if (!empty($taxindoc['organization'])) {
			$tmpvalue[] = dolPrintLabel($taxindoc['organization']);
		}
		if (!empty($taxindoc['label'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Label").': '.dolPrintLabel($taxindoc['label']);
		}
		if (!empty($taxindoc['reference'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Ref").': '.dolPrintLabel($taxindoc['reference']);
		}
		if ($arrayofdates['period_start'] || $arrayofdates['period_end']) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Period").': '.dol_print_date($arrayofdates['period_start'], 'day').' - '.dol_print_date($arrayofdates['period_end'], 'day');
		}
		if ($arrayofdates['due_date']) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("DateDue").': '.dol_print_date($arrayofdates['due_date'], 'day');
		}
		if (is_numeric($taxindoc['amount'] ?? null)) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Amount").': '.price((float) $taxindoc['amount']);
		}
		if (!empty($taxindoc['currency_code'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Currency").': '.dolPrintLabel($taxindoc['currency_code']);
		}
		if (!empty($taxindoc['employee_name'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Employee").': '.dolPrintLabel($taxindoc['employee_name']);
		}
		$s = implode(', ', $tmpvalue);
		if (!$s) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';
		print $langs->trans("SocialContributionWillBeCreated").'<br>';

		print $langs->trans("Type").' ';
		print $formsocialcontrib->select_type_socialcontrib(GETPOSTINT('socialcontrib') > 0 ? GETPOSTINT('socialcontrib') : 0, 'socialcontrib', 1, 0, 1, 'minwidth200 maxwidth300', 0, 1);
		print '<br>';
		print $langs->trans("Label").' ';
		print '<input type="text" class="minwidth300" name="label" id="label" value="'.dolPrintHTMLForAttribute($label).'"><br>';
		print $langs->trans("DateDue").' ';
		print $form->selectDate($dateech, 'ech', 0, 0, 1, 'summary-result', 1, 0);
		print '<br>';
		print $langs->trans("PeriodEndDate").' ';
		print $form->selectDate($dateperiod, 'period', 0, 0, 1, 'summary-result', 1, 0);
		print '<br>';
		print $langs->trans("Amount").' ';
		print '<input type="text" class="width100 right" name="amount" id="amount" value="'.dolPrintHTMLForAttribute((string) $amount).'"><br>';
		print $langs->trans("Employee").' ';
		print $form->select_dolusers(GETPOSTINT('usertaxid') > 0 ? GETPOSTINT('usertaxid') : -1, 'usertaxid', 1, null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);

		print '<br>
		</div>';
		print "\n";

		print '<br><br><center><input type="submit" name="submit" class="button" value="'.$langs->trans("Create").'"></center>';
		print "\n";
	} elseif ($modulepart == 'expensereport') {
		$langs->loadLangs(array("trips", "hrm", "bills"));

		// Parse JSON to get information for an expense
		$expenseindoc = $ai->decodeJsonIntoArray(is_array($json) ? $json : array(), 'expense');

		// Date found in document is a timestamp of the day in user timezone. We convert it into the same day, as dates of expensereport/card.php.
		$dateindoc = '';
		$reg = array();
		if (!empty($expenseindoc['date']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', dol_print_date($expenseindoc['date'], '%Y-%m-%d', 'tzuserrel'), $reg)) {
			$dateindoc = dol_mktime(0, 0, 0, (int) $reg[2], (int) $reg[3], (int) $reg[1]);
		}
		// Values posted (when back after an error) have priority on values found in document
		$dateexpense = GETPOSTISSET('dateday') ? dol_mktime(0, 0, 0, GETPOSTINT("datemonth"), GETPOSTINT("dateday"), GETPOSTINT("dateyear")) : $dateindoc;
		$amount_ttc = GETPOSTISSET('amount_ttc') ? GETPOST('amount_ttc', 'alpha') : (is_numeric($expenseindoc['total_ttc'] ?? null) ? price((float) $expenseindoc['total_ttc']) : '');
		$vat_rate = GETPOSTISSET('vat_rate') ? GETPOST('vat_rate', 'alpha') : (is_numeric($expenseindoc['vat_rate'] ?? null) ? price((float) $expenseindoc['vat_rate']) : '');
		$comments = GETPOSTISSET('comments') ? GETPOST('comments', 'alphanohtml') : trim((string) ($expenseindoc['merchant'] ?? '').(!empty($expenseindoc['label']) ? ' - '.$expenseindoc['label'] : ''), ' -');
		$expenseuserid = GETPOSTINT('userexpensereportid');

		print "\n\n";
		print '<div id="userexpensereport" class="">';

		// Employee
		print img_picto('', 'user', 'class="pictofixedwidth"').$langs->trans("Employee").'<br>';
		print $langs->trans("WillUse").' ';
		print $form->select_dolusers($expenseuserid > 0 ? $expenseuserid : -1, 'userexpensereportid', 1, null, 0, 'hierarchyme', '', '', 0, 0, '', 0, '', 'maxwidth200 disableautoopen', 1);

		print "\n";
		print '<br><br><hr style="margin: 0px"><br>';
		print "\n";

		// Expense
		print img_picto('', 'expensereport', 'class="pictofixedwidth"').$langs->trans("ExpenseReportLine").'<br>';
		print '<span class="opacitymedium">'.$langs->trans("KeyDataFoundInDocument").' :</span> ';
		$tmpvalue = array();
		if (!empty($expenseindoc['merchant'])) {
			$tmpvalue[] = dolPrintLabel($expenseindoc['merchant']);
		}
		if (!empty($expenseindoc['label'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Label").': '.dolPrintLabel($expenseindoc['label']);
		}
		if (!empty($expenseindoc['category'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Type").': '.dolPrintLabel($expenseindoc['category']);
		}
		if ($dateindoc) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Date").': '.dol_print_date($dateindoc, 'day');
		}
		if (is_numeric($expenseindoc['vat_rate'] ?? null)) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("VATRate").': '.vatrate((string) $expenseindoc['vat_rate'], true);
		}
		if (is_numeric($expenseindoc['total_ttc'] ?? null)) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("AmountTTC").': '.price((float) $expenseindoc['total_ttc']);
		}
		if (!empty($expenseindoc['currency_code'])) {
			$tmpvalue[] = $langs->transnoentitiesnoconv("Currency").': '.dolPrintLabel($expenseindoc['currency_code']);
		}
		$s = implode(', ', $tmpvalue);
		if (!$s) {
			print '<span class="warning">'.$langs->trans("NoDataRelatedTo").'</span>';
		}
		print $s;
		print '<br><br>';

		// Show the draft expense report the line will be added to, if there is one for this employee and this date
		$tmpexpensereport = new ExpenseReport($db);
		if ($expenseuserid > 0 && $dateexpense) {
			$sql = "SELECT rowid FROM ".$db->prefix()."expensereport";
			$sql .= " WHERE fk_user_author = ".((int) $expenseuserid);
			$sql .= " AND fk_statut = ".((int) ExpenseReport::STATUS_DRAFT);
			$sql .= " AND date_debut <= '".$db->escape(dol_print_date($dateexpense, 'dayrfc'))."' AND date_fin >= '".$db->escape(dol_print_date($dateexpense, 'dayrfc'))."'";
			$sql .= " AND entity IN (".getEntity('expensereport').")";
			$sql .= " ORDER BY rowid DESC";
			$sql .= $db->plimit(1);
			$resql = $db->query($sql);
			if ($resql && ($obj = $db->fetch_object($resql))) {
				$tmpexpensereport->fetch($obj->rowid);
			}
		}
		if ($tmpexpensereport->id > 0) {
			print $langs->trans("ExpenseWillBeAddedToDraftExpenseReport").' '.$tmpexpensereport->getNomUrl(1).'<br>';
		} else {
			print $langs->trans("NewExpenseReportWillBeCreated").'<br>';
		}

		print $langs->trans("Type").' ';
		include_once DOL_DOCUMENT_ROOT.'/core/class/html.formexpensereport.class.php';
		$formexpensereport = new FormExpenseReport($db);
		print $formexpensereport->selectTypeExpenseReport($feetypeid > 0 ? $feetypeid : '', 'feetypeid', 1);
		print '<br>';
		print $langs->trans("Date").' ';
		print $form->selectDate($dateexpense, 'date', 0, 0, 1, 'summary-result', 1, 0);
		print '<br>';
		print $langs->trans("Description").' ';
		print '<input type="text" class="minwidth300" name="comments" id="comments" value="'.dolPrintHTMLForAttribute($comments).'"><br>';
		print $langs->trans("VATRate").' ';
		print '<input type="text" class="width50 right" name="vat_rate" id="vat_rate" value="'.dolPrintHTMLForAttribute((string) $vat_rate).'">%<br>';
		print $langs->trans("AmountTTC").' ';
		print '<input type="text" class="width100 right" name="amount_ttc" id="amount_ttc" value="'.dolPrintHTMLForAttribute((string) $amount_ttc).'">';

		print '<br>
		</div>';
		print "\n";

		print '<br><br><center><input type="submit" name="submit" class="button" value="'.$langs->trans("Create").'"></center>';
		print "\n";
	}
	print '</div>';		// end of div neutral
	print '</div>';		// end of div summary

	print '<br><br>';
	print '<div id="divpreview">';

	// Preview of the uploaded file (PDF is shown with the native viewer of the browser)
	$filetopreview = dol_sanitizeFileName(GETPOST('originalfilename', 'alphanohtml'));
	if ($filetopreview && dol_is_file($upload_dir.'/'.$filetopreview)) {
		$mimetopreview = dol_mimetype($filetopreview);
		$urltopreview = $_SERVER["PHP_SELF"].'?action=displayfile&originalfilename='.urlencode($filetopreview);
		print "\n";
		if ($mimetopreview == 'application/pdf' && !empty($conf->dol_use_jmobile)) {
			// Webviews of smartphone apps can't show a PDF, so we show its first page converted into an image (no preview if conversion fails)
			$fileimagetopreview = $filetopreview.'_preview.png';
			$ret = 1;
			if (!dol_is_file($upload_dir.'/'.$fileimagetopreview) || (dol_filemtime($upload_dir.'/'.$fileimagetopreview) < dol_filemtime($upload_dir.'/'.$filetopreview))) {
				$ret = getDolGlobalString('MAIN_DISABLE_PDF_THUMBS') ? 0 : dol_convert_file($upload_dir.'/'.$filetopreview, 'png', $upload_dir.'/'.$fileimagetopreview, '0');
			}
			if ($ret > 0) {
				$urlimagetopreview = $_SERVER["PHP_SELF"].'?action=displayfile&originalfilename='.urlencode($fileimagetopreview);
				print '<div class="center">';
				print '<img src="'.dolPrintHTMLForAttributeUrl($urlimagetopreview).'" alt="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Preview")).'" style="max-width: 100%;">';
				print '</div>';
			}
		} elseif ($mimetopreview == 'application/pdf') {
			print '<div class="center">';
			print '<iframe src="'.dolPrintHTMLForAttributeUrl($urltopreview).'" title="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Preview")).'" style="width: 100%; height: 800px; border: none;"></iframe>';
			print '</div>';
		} elseif (preg_match('/^image\/(png|jpeg|gif|webp|bmp)$/', $mimetopreview)) {
			print '<div class="center">';
			print '<img src="'.dolPrintHTMLForAttributeUrl($urltopreview).'" alt="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Preview")).'" style="max-width: 100%;">';
			print '</div>';
		}
		print "\n";
	}

	print '<input type="hidden" name="jsonstring" value="'.base64_encode($jsonstring).'">';

	print '</div>';
	print '</form>';
	print "\n";
} elseif ($action == 'objectcreated' && is_object($createdobject)) {
	//print load_fiche_titre('Summary', '', 'upload');

	print '<div class="neutral">';
	print '<br>';
	if ($createdobject instanceof Salary) {
		print $langs->trans("SalaryCreatedFromFile").' ';
	} elseif ($createdobject instanceof ChargeSociales) {
		print $langs->trans("SocialContributionCreatedFromFile").' ';
	} elseif ($createdobject instanceof ExpenseReport) {
		print $langs->trans("ExpenseAddedFromFile").' ';
	} elseif ($attachtoexistinginvoice) {
		print $langs->trans("FileAttachedToExistingInvoice").' ';
	} else {
		print $langs->trans("DraftInvoiceCreatedFromFile").' ';
	}
	print $createdobject->getNomUrl(1);
	print '<br>';
	print '<br>';
	print '</div>';
	print "\n";
} else {
	// Show all forms
	print "\n";
	print "<!-- Begin UploadForm -->\n";
	print '<form id="uploadform" enctype="multipart/form-data" method="POST" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="uploadfile">';
	print '<input type="hidden" name="sendit" value="1">';
	print '<input type="hidden" name="modulepart" id="modulepart" value="">';
	print '<input type="hidden" name="overwritefile" value="1">';

	print '<div class="center"><div class="center" style="padding: 10px;">';
	print '<style>.menu_titre { padding-top: 7px; }</style>';
	print '<div id="blockupload" class="center">'."\n";
	//print '<input name="filenamePDF" id="filenamePDF" type="hideobject">';
	print $uploadform;


	$accept = '.pdf,image/*';
	$disablemulti = 1;
	$perm = 1;
	$capture = 1;

	$maxfilesizearray = getMaxFileSizeArray();
	$max = $maxfilesizearray['max'];
	$maxmin = $maxfilesizearray['maxmin'];
	$maxphptoshow = $maxfilesizearray['maxphptoshow'];
	$maxphptoshowparam = $maxfilesizearray['maxphptoshowparam'];
	$out = '';
	if ($maxmin > 0) {
		$out .= '<input type="hidden" name="MAX_FILE_SIZE" value="'.($maxmin * 1024).'">';	// MAX_FILE_SIZE must precede the field type=file
	}
	$out .= '<input class="hideobject" type="file" id="fileInput" value=""';
	// @phpstan-ignore-next-line
	$out .= ((getDolGlobalString('MAIN_DISABLE_MULTIPLE_FILEUPLOAD') || $disablemulti) ? ' name="userfile"' : ' name="userfile[]" multiple');
	// @phpstan-ignore-next-line
	$out .= (!getDolGlobalString('MAIN_UPLOAD_DOC') || empty($perm) ? ' disabled' : '');
	// @phpstan-ignore-next-line
	$out .= (!empty($accept) ? ' accept="'.$accept.'"' : ' accept=""');
	// @phpstan-ignore-next-line
	$out .= (!empty($capture) ? ' capture="capture"' : '');
	$out .= '>';

	print $out;


	print "<script>
	$(document).ready(function() {
		jQuery('#supplierinvoice:not(.disableautoopen)').on('click', function(event) {
			console.log('Click on link supplierinvoice to open input file');
			console.log(event);
			if (!event.target.closest('.disableautoopen')) {
				$('#modulepart').val('invoice_supplier');
				$('#fileInput').click();
			}
		});

		jQuery('#userexpensereport:not(.disableautoopen)').on('click', function(event) {
			console.log('Click on link userexpensereport to open input file');
			console.log(event);
			if (!event.target.closest('.disableautoopen')) {
				$('#modulepart').val('expensereport');
				$('#fileInput').click();
			}
		});

		jQuery('#userpayroll:not(.disableautoopen)').on('click', function(event) {
			console.log('Click on link userpayroll to open input file');
			console.log(event);
			if (!event.target.closest('.disableautoopen')) {
				$('#modulepart').val('salaries');
				$('#fileInput').click();
			}
		});

		jQuery('#socialcontribution:not(.disableautoopen)').on('click', function(event) {
			console.log('Click on link socialcontribution to open input file');
			console.log(event);
			if (!event.target.closest('.disableautoopen')) {
				$('#modulepart').val('chargesociales');
				$('#fileInput').click();
			}
		});

		jQuery('#fileInput').on('change', function(event) {
			console.log(event);
			console.log('A file was selected, we submit the form');
			$('#uploadform').submit();
		});

		// Drag and drop of a file on an upload zone. A counter is used because dragenter/dragleave are also fired by child elements.
		var modulepartforzone = {'supplierinvoice': 'invoice_supplier', 'userexpensereport': 'expensereport', 'userpayroll': 'salaries', 'socialcontribution': 'chargesociales'};
		jQuery('.flex-item-uploadfile:not(.cursornotallowed)').each(function() {
			var zone = $(this);
			var dragcounter = 0;
			zone.on('dragenter', function(ev) {
				var dataTypes = ev.originalEvent.dataTransfer.types;
				if (!dataTypes || $.inArray('Files', dataTypes) === -1) {
					return;
				}
				ev.preventDefault();
				dragcounter++;
				zone.addClass('highlightDragDropArea');
			});
			zone.on('dragover', function(ev) {
				ev.preventDefault();
			});
			zone.on('dragleave', function(ev) {
				dragcounter--;
				if (dragcounter <= 0) {
					dragcounter = 0;
					zone.removeClass('highlightDragDropArea');
				}
			});
			zone.on('drop', function(ev) {
				ev.preventDefault();
				dragcounter = 0;
				zone.removeClass('highlightDragDropArea');
				var files = ev.originalEvent.dataTransfer.files;
				if (!files || !files.length || !modulepartforzone[zone.attr('id')]) {
					return;
				}
				console.log('A file was dropped on '+zone.attr('id')+', we submit the form');
				var dt = new DataTransfer();
				dt.items.add(files[0]);
				$('#fileInput')[0].files = dt.files;
				$('#modulepart').val(modulepartforzone[zone.attr('id')]);
				$('#uploadform').submit();
			});
		});
	});
	</script>";

	print '</div>'."\n";
	print '</div></div>';

	print '</form>';
	print "\n<!-- End UploadForm -->\n";
}


// End of page
llxFooter();
$db->close();
