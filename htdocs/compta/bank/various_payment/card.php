<?php
/* Copyright (C) 2017-2026  Alexandre Spangaro      <alexandre@inovea-conseil.com>
 * Copyright (C) 2018-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2023       Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2023       Joachim Kueter          <git-jk@bloxera.com>
 * Copyright (C) 2024-2025  MDW                     <mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		Solution Libre SAS      <contact@solution-libre.fr>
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
 *  \file       htdocs/compta/bank/various_payment/card.php
 *  \ingroup    bank
 *  \brief      Page of various expenses
 */

// Load Dolibarr environment
require '../../../main.inc.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var ExtraFields $extrafields
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/bank.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/paymentvarious.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
if (isModEnabled('project')) {
	require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
}

// Load translation files required by the page
$langs->loadLangs(array("accountancy", "banks", "bills", "categories", "compta", "users"));

// Get parameters
$id = GETPOSTINT('id');
$action = GETPOST('action', 'alpha');
$confirm = GETPOST('confirm');
$cancel = GETPOST('cancel', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');

$accountid = GETPOSTINT("accountid") > 0 ? GETPOSTINT("accountid") : 0;
$label = GETPOST("label", "alpha");
$sens = GETPOSTINT("sens");
$amount = GETPOST("amount");
$multicurrency_code = GETPOST("multicurrency_code", "alpha");
$multicurrency_tx = GETPOSTFLOAT("multicurrency_tx");
$multicurrency_amount = GETPOSTFLOAT("multicurrency_amount");
$paymenttype = GETPOST("paymenttype", "aZ09");
$accountancy_code = GETPOST("accountancy_code", "alpha");
$fk_soc = GETPOSTINT('fk_soc');
$projectid = GETPOSTINT('projectid') ? GETPOSTINT('projectid') : GETPOSTINT('fk_project');
if (isModEnabled('accounting') && getDolGlobalString('ACCOUNTANCY_AUXACCOUNT_USE_SEARCH_TO_SELECT') > 0) {
	$subledger_account = GETPOST("subledger_account", "alpha") > 0 ? GETPOST("subledger_account", "alpha") : '';
} else {
	$subledger_account = GETPOST("subledger_account", "alpha");
}

// Security check
$socid = GETPOSTINT("socid");
if ($user->socid) {
	$socid = $user->socid;
}

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$hookmanager->initHooks(array('variouscard', 'globalcard'));

$result = restrictedArea($user, 'banque', '', '', '');
// PaymentVarious::fetch() returns a record regardless of entity (low-level primitive), so the entity
// restriction is enforced here in the caller: the various payment must belong to the current entity.
if ($id > 0) {
	$resqlent = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."payment_various WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('payment_various').")");
	if (!$resqlent || !$db->num_rows($resqlent)) {
		accessforbidden();
	}
}

$object = new PaymentVarious($db);

// Load object
include DOL_DOCUMENT_ROOT.'/core/actions_fetchobject.inc.php'; // Must be 'include', not 'include_once'.

$extrafields->fetch_name_optionals_label($object->table_element);

$permissiontoadd = $user->hasRight('banque', 'modifier');
$permissiontodelete = $user->hasRight('banque', 'modifier');


/**
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	if ($cancel) {
		if ($action != 'addlink' && $action != 'setaccountancy_code' && $action != 'setsubledger_account') {
			$urltogo = $backtopage ? $backtopage : dol_buildpath('/compta/bank/various_payment/list.php', 1);
			header("Location: ".$urltogo);
			exit;
		}
		$action = '';
	}

	// Link to a project
	if ($action == 'classin' && $permissiontoadd) {
		$object->setProject(GETPOSTINT('projectid'));
	}

	if ($action == 'add' && $permissiontoadd) {
		$error = 0;

		$datep = dol_mktime(12, 0, 0, GETPOSTINT("datepmonth"), GETPOSTINT("datepday"), GETPOSTINT("datepyear"));
		$datev = dol_mktime(12, 0, 0, GETPOSTINT("datevmonth"), GETPOSTINT("datevday"), GETPOSTINT("datevyear"));
		if (empty($datev)) {
			$datev = $datep;
		}

		$object->ref = ''; // TODO
		$object->fk_account = GETPOSTINT("accountid") > 0 ? GETPOSTINT("accountid") : 0;
		$object->accountid = $object->fk_account;
		$object->datev = $datev;
		$object->datep = $datep;
		$object->amount = GETPOSTFLOAT("amount");
		$object->multicurrency_code = GETPOST("multicurrency_code", "alpha");
		$object->multicurrency_tx = GETPOSTFLOAT("multicurrency_tx");
		$object->multicurrency_amount = GETPOSTFLOAT("multicurrency_amount");
		$object->label = GETPOST("label", 'restricthtml');
		$object->note_private = GETPOST("note", 'restricthtml');
		$object->note = $object->note_private;
		$object->type_payment = dol_getIdFromCode($db, GETPOST('paymenttype'), 'c_paiement', 'code', 'id', 1);
		$object->num_payment = GETPOST("num_payment", 'alpha');
		$object->chqemetteur = GETPOST("chqemetteur", 'alpha');
		$object->chqbank = GETPOST("chqbank", 'alpha');
		$object->fk_user_author = $user->id;
		$object->category_transaction = GETPOSTINT("category_transaction");

		$object->accountancy_code = (GETPOST("accountancy_code") != '-1' ? GETPOST("accountancy_code", "alpha") : "");
		$object->subledger_account = $subledger_account;

		$object->sens = GETPOSTINT('sens');
		$object->fk_project = GETPOSTINT('fk_project');

		if (getDolGlobalString('BANK_VARIOUS_PAYMENT_USE_THIRDPARTY')) {
			$object->fk_soc = ($fk_soc > 0 ? $fk_soc : 0);
			$object->socid = $object->fk_soc;
		}

		// Fill array 'array_options' with data from add form
		$ret = $extrafields->setOptionalsFromPost(null, $object);
		if ($ret < 0) {
			$error++;
		}

		if (!checkGeneralAccountAllowsAuxiliary($db, $object->accountancy_code, $object->subledger_account)) {
			setEventMessages($langs->trans("ErrorAccountNotCentralized"). ". " . $langs->trans("RemoveSubsidiaryAccountOrAdjustTheGeneralAccount"), null, 'errors');
			$error++;
		}
		if (empty($datep) || empty($datev)) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Date")), null, 'errors');
			$error++;
		}
		if (empty($object->amount)) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Amount")), null, 'errors');
			$error++;
		}
		if (isModEnabled("bank") && !$object->accountid > 0) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("BankAccount")), null, 'errors');
			$error++;
		}
		if (empty($object->type_payment) || $object->type_payment < 0) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("PaymentMode")), null, 'errors');
			$error++;
		}
		if (isModEnabled('accounting') && !$object->accountancy_code) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("AccountAccounting")), null, 'errors');
			$error++;
		}
		if ($object->sens < 0) {
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Sens")), null, 'errors');
			$error++;
		}

		$bankaccount = new Account($db);
		if ($object->fk_account > 0) {
			$bankaccount->fetch((int) $object->fk_account);
		}

		// Check currency - if multicurrency is enabled, validate the conversion rate
		if (isModEnabled('multicurrency') && $bankaccount->currency_code && $bankaccount->currency_code != $conf->currency) {
			if (empty($object->multicurrency_code)) {
				$object->multicurrency_code = $conf->currency;
			}
			if (empty($object->multicurrency_tx)) {
				// Auto-fetch the conversion rate
				require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
				if ($object->multicurrency_code == $conf->currency) {
					// Payment in company currency, get rate for bank account currency
					$tmparray = MultiCurrency::getIdAndTxFromCode($db, $bankaccount->currency_code, $datep);
					if ($tmparray[0] > 0 && $tmparray[1] > 0) {
						$object->multicurrency_tx = $tmparray[1];
						$object->multicurrency_amount = $object->amount;
						$object->amount = (float) price2num($object->amount / $tmparray[1], 'MU');
					}
				} else {
					// Payment in foreign currency, get rate for payment currency
					$tmparray = MultiCurrency::getIdAndTxFromCode($db, $object->multicurrency_code, $datep);
					if ($tmparray[0] > 0 && $tmparray[1] > 0) {
						$object->multicurrency_tx = $tmparray[1];
						if (empty($object->multicurrency_amount)) {
							$object->multicurrency_amount = $object->amount;
						}
						$object->amount = (float) price2num($object->multicurrency_amount / $tmparray[1], 'MU');
					}
				}
			}
			if (empty($object->multicurrency_tx) || $object->multicurrency_tx <= 0) {
				$langs->load('multicurrency');
				setEventMessages($langs->trans("ErrorFailedToGetCurrencyRate", $object->multicurrency_code), null, 'errors');
				$error++;
			}
		}

		if (!$error) {
			$db->begin();

			$ret = $object->create($user);
			if ($ret > 0) {
				$db->commit();
				$urltogo = ($backtopage ? $backtopage : dolBuildUrl(DOL_URL_ROOT.'/compta/bank/various_payment/list.php'));
				header("Location: ".$urltogo);
				exit;
			} else {
				$db->rollback();
				setEventMessages($object->error, $object->errors, 'errors');
				$action = "create";
			}
		}

		$action = 'create';
	}

	if ($action == 'confirm_delete' && $confirm == 'yes' && $permissiontodelete) {
		if ($object->rappro == 0) {
			$db->begin();

			$object->oldcopy = dol_clone($object, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty
			$ret = $object->delete($user);
			if ($ret > 0) {
				$accountline = null;
				if ($object->fk_bank) {
					$accountline = new AccountLine($db);
					$result = $accountline->fetch($object->fk_bank);
					if ($result > 0) {
						$result = $accountline->delete($user); // $result may be 0 if not found (when bank entry was deleted manually and fk_bank point to nothing)
					}
				}

				if ($result >= 0) {
					$db->commit();
					header("Location: ".dolBuildUrl(DOL_URL_ROOT.'/compta/bank/various_payment/list.php'));
					exit;
				} else {
					$object->error = $accountline ? $accountline->error : 'No AccountLine';
					$db->rollback();
					setEventMessages($object->error, $object->errors, 'errors');
				}
			} else {
				$db->rollback();
				setEventMessages($object->error, $object->errors, 'errors');
			}
		} else {
			setEventMessages('Error try do delete a line linked to a conciliated bank transaction', null, 'errors');
		}
	}

	if ($action == 'setaccountancy_code' && $permissiontodelete) {
		$db->begin();

		$object->accountancy_code = GETPOST('accountancy_code', 'alphanohtml');

		$res = $object->update($user);
		if ($res > 0) {
			$db->commit();
		} else {
			$db->rollback();
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}

	if ($action == 'setsubledger_account' && $permissiontodelete) {
		$db->begin();

		$object->subledger_account = $subledger_account;

		$res = $object->update($user);
		if ($res > 0) {
			$db->commit();
		} else {
			$db->rollback();
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

// Action clone object
if ($action == 'confirm_clone' && $confirm != 'yes') {	// Test on permission not required
	$action = '';
}

if ($action == 'confirm_clone' && $confirm == 'yes' && $permissiontoadd) {
	$db->begin();

	$originalId = $id;

	if ($object->id > 0) {
		unset($object->id);
		unset($object->ref);

		if (GETPOST('clone_label', 'alphanohtml')) {
			$object->label = GETPOST('clone_label', 'alphanohtml');
		} else {
			$object->label = $langs->trans("CopyOf").' '.$object->label;
		}

		$newdatepayment = dol_mktime(0, 0, 0, GETPOSTINT('clone_date_paymentmonth'), GETPOSTINT('clone_date_paymentday'), GETPOSTINT('clone_date_paymentyear'));
		$newdatevalue = dol_mktime(0, 0, 0, GETPOSTINT('clone_date_valuemonth'), GETPOSTINT('clone_date_valueday'), GETPOSTINT('clone_date_valueyear'));
		if ($newdatepayment) {
			$object->datep = $newdatepayment;
		}
		if (!empty($newdatevalue)) {
			$object->datev = $newdatevalue;
		} else {
			$object->datev = $newdatepayment;
		}

		if (GETPOSTINT('selectclone_accountid') > 0) {
			$object->fk_account = GETPOSTINT('selectclone_accountid');
			$object->accountid = $object->fk_account;
		}

		if (GETPOSTISSET("clone_sens")) {
			$object->sens = GETPOSTINT("clone_sens");
		} // else { $object->sens = $object->sens; }

		if (GETPOSTISSET("clone_amount")) {
			$object->amount = GETPOSTFLOAT("clone_amount");
		} else {
			$object->amount = (float) price2num($object->amount);
		}

		if ($object->check()) {
			$id = $object->create($user);
			if ($id > 0) {
				$db->commit();
				$db->close();

				header("Location: ".dolBuildUrl($_SERVER["PHP_SELF"], ["id" => $id]));
				exit;
			} else {
				$id = $originalId;
				$db->rollback();

				setEventMessages($object->error, $object->errors, 'errors');
			}
		} else {
			$id = $originalId;
			$db->rollback();

			setEventMessages($object->error, $object->errors, 'errors');
		}
	} else {
		$db->rollback();
		dol_print_error($db, $object->error);
	}
}


/*
 *	View
 */

$form = new Form($db);
if (isModEnabled('accounting')) {
	$formaccounting = new FormAccounting($db);
} else {
	$formaccounting = null;
}
if (isModEnabled('project')) {
	$formproject = new FormProjets($db);
} else {
	$formproject = null;
}

if ($action != 'create' && ! $object->id) {
	recordNotFound();
}

$title = $object->ref." - ".$langs->trans('Card');
if ($action == 'create') {
	$title = $langs->trans("NewVariousPayment");
}
$help_url = 'EN:Module_Suppliers_Invoices|FR:Module_Fournisseurs_Factures|ES:Módulo_Facturas_de_proveedores|DE:Modul_Lieferantenrechnungen';
llxHeader('', $title, $help_url);

$options = array();

// Load bank groups
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/bankcateg.class.php';
$bankcateg = new BankCateg($db);

$arrayofbankcategs = $bankcateg->fetchAll();

foreach ($arrayofbankcategs as $bankcategory) {
	$options[$bankcategory->id] = $bankcategory->label;
}

// Create mode
if ($action == 'create') {
	// Update fields properties in realtime
	if (!empty($conf->use_javascript_ajax)) {
		?>
		<script type="text/javascript">
			$(document).ready(function() {
				setPaymentType();
				$("#selectpaymenttype").change(function() {
					setPaymentType();
				});

				function setPaymentType() {
					console.log("setPaymentType");
					var code = $("#selectpaymenttype option:selected").val();
					if (code == "CHQ" || code == "VIR") {
						if (code == 'CHQ') {
							$('.fieldrequireddyn').addClass('fieldrequired');
						}
						if ($('#fieldchqemetteur').val() == '') {
							var emetteur = jQuery('#thirdpartylabel').val();
							$('#fieldchqemetteur').val(emetteur);
						}
					} else {
						$(".fieldrequireddyn").removeClass("fieldrequired");
						$("#fieldchqemetteur").val("");
					}
				}

				function toggleSubledger() {
					var isCentral = $("#accountancy_code option:selected").data("centralized");
					console.log("the selected general ledger account is centralised?", isCentral);
					if (isCentral) {
						$("#subledger_account").prop("disabled", false);
					} else {
						$("#subledger_account").prop("disabled", true);
					}
				}
				toggleSubledger();

				$("#accountancy_code").on("change", toggleSubledger);
				$("#accountancy_code").on("select2:select", toggleSubledger);
			});
		</script>
		<?php
	}

	print '<form action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'" method="POST">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
	print '<input type="hidden" name="action" value="add">';

	print load_fiche_titre($langs->trans("NewVariousPayment"), '', 'object_payment');

	print dol_get_fiche_head([], '');

	print '<table class="border centpercent">';

	// Date payment
	print '<tr><td class="titlefieldcreate">';
	print $form->editfieldkey('DatePayment', 'datep', '', $object, 0, 'string', '', 1).'</td><td>';
	print $form->selectDate((empty($datep) ? -1 : $datep), "datep", 0, 0, 0, 'add', 1, 1);
	print '</td></tr>';

	// Date value for bank
	print '<tr><td>';
	print $form->editfieldkey('DateValue', 'datev', '', $object, 0).'</td><td>';
	print $form->selectDate((empty($datev) ? -1 : $datev), "datev", 0, 0, 0, 'add', 1, 1);
	print '</td></tr>';

	// Label
	print '<tr><td>';
	print $form->editfieldkey('Label', 'label', '', $object, 0, 'string', '', 1).'</td><td>';
	print '<input name="label" id="label" class="minwidth300 maxwidth150onsmartphone" value="'.($label ? $label : $langs->trans("VariousPayment")).'">';
	print '</td></tr>';

	// Amount
	print '<tr><td>';
	print $form->editfieldkey('Amount', 'amount', '', $object, 0, 'string', '', 1).'</td><td>';
	print '<input name="amount" id="amount" class="minwidth50 maxwidth100" value="'.$amount.'">';

	// Currency selector (if multicurrency module is enabled)
	if (isModEnabled('multicurrency')) {
		print ' ';
		print $form->selectMultiCurrency((empty($multicurrency_code) ? $conf->currency : $multicurrency_code), 'multicurrency_code', 0, '', false, 'maxwidth100');
		print '<input type="hidden" name="multicurrency_tx" id="multicurrency_tx" value="'.$multicurrency_tx.'">';
		print '<input type="hidden" name="multicurrency_amount" id="multicurrency_amount" value="'.$multicurrency_amount.'">';
	} else {
		print ' '.$langs->getCurrencySymbol();
	}
	print '</td></tr>';

	// Bank
	if (isModEnabled("bank")) {
		print '<tr><td>';
		print $form->editfieldkey('BankAccount', 'selectaccountid', '', $object, 0, 'string', '', 1).'</td><td>';
		print img_picto('', 'bank_account', 'class="pictofixedwidth"');
		print $form->select_comptes($accountid, "accountid", 0, '', 2, '', (isModEnabled('multicurrency') ? 1 : 0), '', 1); // Show list of main accounts (comptes courants)
		print '</td></tr>';
	}

	// Type payment
	print '<tr><td><span class="fieldrequired">'.$langs->trans('PaymentMode').'</span></td><td>';
	$form->select_types_paiements($paymenttype, 'paymenttype', '', 2);
	print "</td>\n";
	print '</tr>';

	// Number
	if (isModEnabled("bank")) {
		print '<tr><td><label for="num_payment">'.$langs->trans('Numero');
		print ' <em class="opacitymedium">('.$langs->trans("ChequeOrTransferNumber").')</em>';
		print '</label></td>';
		print '<td><input name="num_payment" class="maxwidth150onsmartphone" id="num_payment" type="text" value="'.GETPOST("num_payment").'"></td></tr>'."\n";

		// Check transmitter
		print '<tr><td class="'.(GETPOST('paymenttype') == 'CHQ' ? 'fieldrequired ' : '').'fieldrequireddyn"><label for="fieldchqemetteur">'.$langs->trans('CheckTransmitter');
		print ' <em class="opacitymedium">('.$langs->trans("ChequeMaker").')</em>';
		print '</label></td>';
		print '<td><input id="fieldchqemetteur" name="chqemetteur" size="30" type="text" value="'.GETPOST('chqemetteur', 'alphanohtml').'"></td></tr>';

		// Bank name
		print '<tr><td><label for="chqbank">'.$langs->trans('Bank');
		print ' <em class="opacitymedium">('.$langs->trans("ChequeBank").')</em>';
		print '</label></td>';
		print '<td><input id="chqbank" name="chqbank" size="30" type="text" value="'.GETPOST('chqbank', 'alphanohtml').'"></td></tr>';
	}

	// Third party
	if (getDolGlobalString('BANK_VARIOUS_PAYMENT_USE_THIRDPARTY')) {
		print '<tr><td>'.$langs->trans("ThirdParty").'</td><td>';
		print img_picto('', 'company', 'class="pictofixedwidth"');
		print $form->select_company($fk_soc, 'fk_soc', '', 'SelectThirdParty', 0, 0, array(), 0, 'minwidth300 widthcentpercentminusx maxwidth500');
		print '</td></tr>';
	}

	// Project
	if (isModEnabled('project')) {
		$formproject = new FormProjets($db);

		// Associated project
		$langs->load("projects");

		print '<tr><td>'.$langs->trans("Project").'</td><td>';
		print img_picto('', 'project', 'class="pictofixedwidth"');
		print $formproject->select_projects(-1, (string) $projectid, 'fk_project', 0, 0, 1, 1, 0, 0, 0, '', 1);
		print '</td></tr>';
	}

	// Other attributes
	print $object->showOptionals($extrafields, 'create');

	$parameters = array();
	$reshook = $hookmanager->executeHooks('formObjectOptions', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	print $hookmanager->resPrint;

	// Category
	if (is_array($options) && count($options) && isModEnabled('category')) {
		print '<tr><td>'.$langs->trans("RubriquesTransactions").'</td><td>';
		print img_picto('', 'category', 'class="pictofixedwidth"') . Form::selectarray('category_transaction', $options, GETPOST('category_transaction'), 1, 0, 0, '', 0, 0, 0, '', 'minwidth300', 1);
		print '</td></tr>';
	}

	print '<tr><td colspan="2"><hr></td></tr>';

	// Accountancy account
	if (isModEnabled('accounting')) {
		/** @var FormAccounting $formaccounting */
		// TODO Remove the fieldrequired and allow instead to edit a various payment to enter accounting code
		print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans("AccountAccounting").'</td>';
		print '<td>';
		print $formaccounting->select_account($accountancy_code, 'accountancy_code', 1, array(), 1, 1);
		print '</td></tr>';
	} else { // For external software
		print '<tr><td class="titlefieldcreate">'.$langs->trans("AccountAccounting").'</td>';
		print '<td><input class="minwidth100 maxwidthonsmartphone" name="accountancy_code" value="'.$accountancy_code.'">';
		print '</td></tr>';
	}

	// Subledger account
	if (isModEnabled('accounting')) {
		/** @var FormAccounting $formaccounting */
		print '<tr><td>'.$langs->trans("SubledgerAccount").'</td>';
		print '<td>';
		print $formaccounting->select_auxaccount($subledger_account, 'subledger_account', 1, '');
		print '</td></tr>';
	} else { // For external software
		print '<tr><td>'.$langs->trans("SubledgerAccount").'</td>';
		print '<td><input class="minwidth100 maxwidthonsmartphone" name="subledger_account" value="'.$subledger_account.'">';
		print '</td></tr>';
	}

	// Sens
	print '<tr><td>';
	$labelsens = $form->textwithpicto($langs->trans('Sens'), $langs->trans("AccountingDirectionHelp"));
	print $form->editfieldkey($labelsens, 'sens', '', $object, 0, 'string', '', 1).'</td><td>';
	$sensarray = array(
		'0' => array('label' => $langs->trans("Debit")),
		'1' => array('label' => $langs->trans("Credit"))
	);
	// We can't use this module to enter customer payments
	include_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';
	if (isALNERunningVersion()) {
		$sensarray['1']['disabled'] = 1;
	}

	print $form->selectarray('sens', $sensarray, $sens, 1, 0, 0, '', 0, 0, 0, '', 'minwidth100', 1);
	print '</td></tr>';

	print '</table>';

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel();

	print '</form>';
}

// View in read or edit mode
if ($object->id > 0) {
	$alreadyaccounted = $object->getVentilExportCompta();

	$head = various_payment_prepare_head($object);

	$formconfirm = '';

	// Clone confirmation
	if ($action === 'clone') {
		$set_value_help = $form->textwithpicto('', $langs->trans($langs->trans("AccountingDirectionHelp")));
		$sensarray = array('0' => $langs->trans("Debit"), '1' => $langs->trans("Credit"));

		$formquestion = array(
			array('type' => 'text', 'name' => 'clone_label', 'label' => $langs->trans("Label"), 'value' => $langs->trans("CopyOf").' '.$object->label),
			array('type' => 'date', 'tdclass' => 'fieldrequired', 'name' => 'clone_date_payment', 'label' => $langs->trans("DatePayment"), 'value' => -1),
			array('type' => 'date', 'name' => 'clone_date_value', 'label' => $langs->trans("DateValue"), 'value' => -1),
			array('type' => 'other', 'tdclass' => 'fieldrequired', 'name' => 'selectclone_accountid', 'label' => $langs->trans("BankAccount"), 'value' => $form->select_comptes($object->fk_account, "clone_accountid", 0, '', 1, '', 0, 'minwidth200', 1)),
			array('type' => 'text', 'name' => 'clone_amount', 'label' => $langs->trans("Amount"), 'value' => price($object->amount)),
			array('type' => 'select', 'name' => 'clone_sens', 'label' => $langs->trans("Sens").' ' . $set_value_help, 'values' => $sensarray, 'default' => (string) $object->sens),
		);

		$formconfirm = $form->formconfirm(dolBuildUrl($_SERVER["PHP_SELF"], ['id' => $object->id]), $langs->trans('ToClone'), $langs->trans('ConfirmCloneVariousPayment', $object->ref), 'confirm_clone', $formquestion, 'yes', 1, 350);
	}

	// Confirmation of the removal of the Various Payment
	if ($action == 'delete') {
		$text = $langs->trans('ConfirmDeleteVariousPayment');
		$formconfirm = $form->formconfirm(dolBuildUrl($_SERVER["PHP_SELF"], ['id' => $object->id]), $langs->trans('DeleteVariousPayment'), $text, 'confirm_delete', '', '', 2);
	}

	// Call Hook formConfirm
	$parameters = array('formConfirm' => $formconfirm);
	$reshook = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	if (empty($reshook)) {
		$formconfirm .= $hookmanager->resPrint;
	} elseif ($reshook > 0) {
		$formconfirm = $hookmanager->resPrint;
	}

	// Print form confirm
	print $formconfirm;

	print dol_get_fiche_head($head, 'card', $langs->trans("VariousPayment"), -1, $object->picto, 0, '', '', 0, '', 1);

	$morehtmlref = '<div class="refidno">';
	// Project
	if (isModEnabled('project') && $formproject !== null) {
		$langs->load("projects");
		//$morehtmlref .= '<br>';
		if ($permissiontoadd) {
			$morehtmlref .= img_picto($langs->trans("Project"), 'project', 'class="pictofixedwidth"');
			if ($action != 'classify') {
				$morehtmlref .= '<a class="editfielda" href="' . dolBuildUrl($_SERVER['PHP_SELF'], ['action' => 'classify', 'id' => $object->id], true).'">' . img_edit($langs->transnoentitiesnoconv('SetProject')).'</a> ';
			}
			if ($action == 'classify') {
				//$morehtmlref.=$form->form_project($_SERVER['PHP_SELF'] . '?id=' . $object->id, $object->socid, $object->fk_project, 'projectid', 0, 0, 1, 1);
				$morehtmlref .= '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'">';
				$morehtmlref .= '<input type="hidden" name="action" value="classin">';
				$morehtmlref .= '<input type="hidden" name="token" value="'.newToken().'">';
				$morehtmlref .= $formproject->select_projects(-1, (string) $object->fk_project, 'projectid', 0, 0, 1, 1, 0, 0, 0, '', 1, 0, 'maxwidth500 widthcentpercentminusxx');
				$morehtmlref .= '<input type="submit" class="button valignmiddle" value="'.$langs->trans("Modify").'">';
				$morehtmlref .= '</form>';
			} else {
				$morehtmlref .= $form->form_project($_SERVER['PHP_SELF'].'?id='.$object->id, (int) $object->socid, (string) $object->fk_project, ($action == 'classify' ? 'projectid' : 'none'), 0, 0, 0, 1, '', 'maxwidth300');
			}
		} else {
			if (!empty($object->fk_project)) {
				$proj = new Project($db);
				$proj->fetch($object->fk_project);
				$morehtmlref .= $proj->getNomUrl(1);
				if ($proj->title) {
					$morehtmlref .= '<span class="opacitymedium"> - '.dol_escape_htmltag($proj->title).'</span>';
				}
			}
		}
	}

	$morehtmlref .= '</div>';
	$linkback = '<a href="' . DOL_URL_ROOT . '/compta/bank/various_payment/list.php?restore_lastsearch_values=1' . (!empty($socid) ? '&socid=' . $socid : '').'">'.$langs->trans("BackToList").'</a>';

	$morehtmlstatus = '';

	dol_banner_tab($object, 'id', $linkback, 1, 'rowid', 'ref', $morehtmlref, '', 0, '', $morehtmlstatus);

	print '<div class="fichecenter">';
	print '<div class="underbanner clearboth"></div>';

	print '<table class="border centpercent tableforfield">';

	// Label
	print '<tr><td class="titlefield">'.$langs->trans("Label").'</td><td>'.$object->label.'</td></tr>';

	// Thirdparty - optional
	if (getDolGlobalString('BANK_VARIOUS_PAYMENT_USE_THIRDPARTY')) {
		print '<tr><td>'.$langs->trans("ThirdParty").'</td><td>';
		if ($object->fk_soc > 0) {
			$thirdparty = new Societe($db);
			if ($thirdparty->fetch($object->fk_soc) > 0) {
				print $thirdparty->getNomUrl(1);
			}
		}
		print '</td></tr>';
	}

	// Payment date
	print "<tr>";
	print '<td>'.$langs->trans("DatePayment").'</td><td>';
	print dol_print_date($object->datep, 'day');
	print '</td></tr>';

	// Value date
	print '<tr><td>'.$langs->trans("DateValue").'</td><td>';
	print dol_print_date($object->datev, 'day');
	print '</td></tr>';

	// Debit / Credit
	if ($object->sens == '1') {
		$sens = $langs->trans("Credit");
	} else {
		$sens = $langs->trans("Debit");
	}
	print '<tr><td>'.$langs->trans("Sens").'</td><td>'.$sens.'</td></tr>';

	print '<tr><td>'.$langs->trans("Amount").'</td><td><span class="amount">' . price($object->amount, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
	if (isModEnabled('multicurrency') && !empty($object->multicurrency_code) && $object->multicurrency_code != $conf->currency) {
		print ' <span class="opacitymedium">(' . price($object->multicurrency_amount, 0, $langs, 1, -1, -1, $object->multicurrency_code) . ' @ ' . price($object->multicurrency_tx, 0, $langs, 0, 0, 6) . ')</span>';
	}
	print '</td></tr>';

	// Account of Chart of account
	$editvalue = '';
	if (isModEnabled('accounting')) {
		/** @var FormAccounting $formaccounting */
		print '<tr><td class="nowrap">';
		print $form->editfieldkey('AccountAccounting', 'accountancy_code', $object->accountancy_code, $object, (int) (!$alreadyaccounted && $permissiontoadd), 'string', '', 0);
		print '</td><td>';
		if ($action == 'editaccountancy_code' && (!$alreadyaccounted && $permissiontoadd)) {
			//print $form->editfieldval('AccountAccounting', 'accountancy_code', $object->accountancy_code, $object, (!$alreadyaccounted && $user->hasRight('banque', 'modifier')), 'string', '', 0);
			print $formaccounting->formAccountingAccount($_SERVER['PHP_SELF'] . '?id=' . $object->id, $object->accountancy_code, 'accountancy_code', 0, 1, '', 1);
		} else {
			$accountingaccount = new AccountingAccount($db);
			$accountingaccount->fetch(0, $object->accountancy_code, 1);

			print $accountingaccount->getNomUrl(0, 1, 1, '', 1);
		}
		print '</td></tr>';
	} else {
		print '<tr><td class="nowrap">';
		print $langs->trans("AccountAccounting");
		print '</td><td>';
		print $object->accountancy_code;
		print '</td></tr>';
	}

	// Subledger account
	print '<tr><td class="nowrap">';
	print $form->editfieldkey('SubledgerAccount', 'subledger_account', $object->subledger_account, $object, (int) (!$alreadyaccounted && $permissiontoadd), 'string', '', 0);
	print '</td><td>';
	if ($action == 'editsubledger_account' && (!$alreadyaccounted && $permissiontoadd)) {
		if (getDolGlobalString('ACCOUNTANCY_AUXACCOUNT_USE_SEARCH_TO_SELECT') > 0) {
			/** @var FormAccounting $formaccounting */
			print $formaccounting->formAccountingAccount($_SERVER['PHP_SELF'] . '?id=' . $object->id, $object->subledger_account, 'subledger_account', 1, 1, '', 1);
		} else {
			print $form->editfieldval('SubledgerAccount', 'subledger_account', $object->subledger_account, $object, (!$alreadyaccounted && $permissiontoadd), 'string', '', null, null, '', 1, 'lengthAccounta');
		}
	} else {
		print length_accounta($object->subledger_account);
	}
	print '</td></tr>';

	$bankaccountnotfound = 0;

	if (isModEnabled('bank')) {
		print '<tr>';
		print '<td>'.$langs->trans('BankTransactionLine').'</td>';
		print '<td colspan="3">';
		if ($object->fk_bank > 0) {
			$bankline = new AccountLine($db);
			$result = $bankline->fetch($object->fk_bank);

			if ($result <= 0) {
				$bankaccountnotfound = 1;
			} else {
				print $bankline->getNomUrl(1, 0, 'showall');
			}
		} else {
			$bankaccountnotfound = 1;

			print '<span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span>';
		}
		print '</td>';
		print '</tr>';
	}

	// Other attributes
	$parameters = array('socid' => $object->id);
	include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_view.tpl.php';

	print '</table>';

	print '</div>';

	print '<div class="clearboth"></div>';

	print dol_get_fiche_end();


	/*
	 * Action bar
	 */
	print '<div class="tabsAction">' . "\n";

	$parameters = array();
	$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	if ($reshook < 0) {
		setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
	}

	if (empty($reshook)) {
		// TODO
		// Add button modify

		// Clone
		if ($permissiontoadd) {
			print '<div class="inline-block divButAction">'.dolGetButtonAction($langs->trans("ToClone"), $langs->trans("ToClone"), 'clone', dolBuildUrl(DOL_URL_ROOT."/compta/bank/various_payment/card.php", ['id' => $object->id, 'action' => 'clone'], true), '', true, array('attr' => array('class' => 'reposition'))).'</div>';
		}

		// Delete
		if (empty($object->rappro) || $bankaccountnotfound) {
			if ($permissiontoadd) {
				if ($alreadyaccounted) {
					print dolGetButtonAction($langs->trans("Accounted"), $langs->trans("Delete"), 'delete', '', '', -1);
				} else {
					print '<div class="inline-block divButAction">'.dolGetButtonAction($langs->trans("Delete"), $langs->trans("Delete"), 'delete', 'card.php?id='.$object->id.'&action=delete&token=' . newToken(), '', true, array('attr' => array('class' => 'reposition'))).'</div>'."\n";
				}
			} else {
				print dolGetButtonAction($langs->trans("NotAllowed"), $langs->trans("Delete"), 'delete', '', '', -1);
			}
		} else {
			print dolGetButtonAction($langs->trans("LinkedToAConciliatedTransaction"), $langs->trans("Delete"), 'delete', '', '', -1);
		}
	}

	print "</div>";
}

// End of page
llxFooter();
$db->close();
