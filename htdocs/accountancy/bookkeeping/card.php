<?php
/* Copyright (C) 2013-2017	Olivier Geffroy			<jeff@jeffinfo.com>
 * Copyright (C) 2013-2017	Florian Henry			<florian.henry@open-concept.pro>
 * Copyright (C) 2013-2026	Alexandre Spangaro		<alexandre@inovea-conseil.com>
 * Copyright (C) 2017		Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2018-2026  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024-2025	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025		Nicolas Barrouillet		<nicolas@pragma-tech.fr>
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
 * \file		htdocs/accountancy/bookkeeping/card.php
 * \ingroup		Accountancy (Double entries)
 * \brief		Page to show book-entry
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/lettering.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeepingtemplate.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeepingtemplateline.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Load translation files required by the page
$langs->loadLangs(array("accountancy", "bills", "compta"));

$action = GETPOST('action', 'aZ09');
$cancel = GETPOST('cancel', 'alpha');
$confirm = GETPOST('confirm', 'alpha');

$type = GETPOST('type', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');
if (empty($backtopage)) {
	$backtopage = DOL_URL_ROOT . '/accountancy/bookkeeping/list.php';
}

$optioncss = GETPOST('optioncss', 'aZ'); // Option for the css output (always '' except when 'print')

$id = GETPOSTINT('id'); // id of record
$mode = GETPOST('mode', 'aZ09'); // '' or '_tmp'
$piece_num = GETPOSTINT("piece_num") ? GETPOSTINT("piece_num") : GETPOST('ref'); 	// id of transaction (several lines share the same transaction id)
$clonedate = (int) GETPOSTINT('clonedate');

$accountingaccount = new AccountingAccount($db);
$accountingjournal = new AccountingJournal($db);

$accountingaccount_number = GETPOST('accountingaccount_number', 'alphanohtml');
$accountingaccount->fetch(0, $accountingaccount_number, true);
$accountingaccount_label = $accountingaccount->label;

$journal_code = GETPOST('code_journal', 'alpha');
$accountingjournal->fetch(0, $journal_code);
$journal_label = $accountingjournal->label;

$subledger_account = GETPOST('subledger_account', 'alphanohtml');
if ($subledger_account == -1) {
	$subledger_account = null;
}
$subledger_label = GETPOST('subledger_label', 'alphanohtml');

$label_operation = GETPOST('label_operation', 'alphanohtml');
$debit = (float) price2num(GETPOST('debit', 'alpha'));
$credit = (float) price2num(GETPOST('credit', 'alpha'));

// Calculations like 1200/1.2 are done by accountancy/js/amountcalculation.js. If one is received here, it must be refused
// because price2num() ignores the operators and returns a wrong amount.
$fieldwithcalculation = '';
if (preg_match('/[*\/()x×]|.[+-]/iu', trim(GETPOST('debit', 'alpha')))) {
	$fieldwithcalculation = 'AccountingDebit';
} elseif (preg_match('/[*\/()x×]|.[+-]/iu', trim(GETPOST('credit', 'alpha')))) {
	$fieldwithcalculation = 'AccountingCredit';
}

$save = GETPOST('save', 'alpha');
if (!empty($save)) {
	$action = 'add';
}
$update = GETPOST('update', 'alpha');
if (!empty($update)) {
	$action = 'confirm_update';
}

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
$hookmanager->initHooks(array('bookkeepingcard', 'globalcard'));

$object = new BookKeeping($db);

// Security check
if (!isModEnabled('accounting')) {
	accessforbidden();
}
if ($user->socid > 0) {
	accessforbidden();
}
if (!$user->hasRight('accounting', 'mouvements', 'lire')) {
	accessforbidden();
}

$permissiontoadd = $user->hasRight('accounting', 'mouvements', 'creer');
$permissiontodelete = $user->hasRight('accounting', 'mouvements', 'supprimer');
$caneditalllabels = 0;
$numRefModel = getDolGlobalString('BOOKKEEPING_ADDON', 'mod_bookkeeping_neon');

/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}
if (empty($reshook)) {
	$error = 0;

	if ($cancel) {
		header("Location: ". $backtopage . (!empty($type) ? '?type=sub' : ''));
		exit;
	}

	if ($action == "confirm_update" && $permissiontoadd) {
		if ($fieldwithcalculation) {
			$error++;
			setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentitiesnoconv($fieldwithcalculation)), null, 'errors');
			$action = 'update';
		}
		if (((float) $debit != 0.0) && ((float) $credit != 0.0)) {
			$error++;
			setEventMessages($langs->trans('ErrorDebitCredit'), null, 'errors');
			$action = 'update';
		}
		if (empty($accountingaccount_number) || $accountingaccount_number == '-1') {
			$error++;
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv("AccountAccountingShort")), null, 'errors');
			$action = 'update';
		}

		if (!$error) {
			$object = new BookKeeping($db);

			$result = $object->fetch($id, null, $mode);
			if ($result < 0) {
				$error++;
				setEventMessages($object->error, $object->errors, 'errors');
			} else {
				$object->numero_compte = $accountingaccount_number;
				$object->subledger_account = $subledger_account;
				$object->subledger_label = $subledger_label;
				$object->label_compte = $accountingaccount_label;
				$object->label_operation = $label_operation;
				$object->debit = $debit;
				$object->credit = $credit;

				if ((float) $debit != 0.0) {
					$object->montant = $debit; // deprecated
					$object->amount = $debit;
					$object->sens = 'D';
				}
				if ((float) $credit != 0.0) {
					$object->montant = $credit; // deprecated
					$object->amount = $credit;
					$object->sens = 'C';
				}

				$result = $object->update($user, 0, $mode);
				if ($result < 0) {
					setEventMessages($object->error, $object->errors, 'errors');
				} else {
					if ($mode != '_tmp') {
						setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
					}

					$debit = 0;
					$credit = 0;

					$action = '';
				}
			}
		}
	} elseif ($action == "add" && $permissiontoadd) {
		if ($fieldwithcalculation) {
			$error++;
			setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentitiesnoconv($fieldwithcalculation)), null, 'errors');
			$action = '';
		}
		if (((float) $debit != 0.0) && ((float) $credit != 0.0)) {
			$error++;
			setEventMessages($langs->trans('ErrorDebitCredit'), null, 'errors');
			$action = '';
		}
		if (empty($accountingaccount_number) || $accountingaccount_number == '-1') {
			$error++;
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv("AccountAccountingShort")), null, 'errors');
			$action = '';
		}
		$subledger_account_str = is_array($subledger_account) ? reset($subledger_account) : (string) $subledger_account;
		if (!checkGeneralAccountAllowsAuxiliary($db, $accountingaccount_number, $subledger_account_str)) {
			$error++;
			setEventMessages($langs->trans("ErrorAccountNotCentralized"). ". " . $langs->trans("RemoveSubsidiaryAccountOrAdjustTheGeneralAccount"), null, 'errors');
		}

		if (!$error) {
			if (GETPOSTINT('doc_datemonth') && GETPOSTINT('doc_dateday') && GETPOSTINT('doc_dateyear')) {
				$datedoc = dol_mktime(0, 0, 0, GETPOSTINT('doc_datemonth'), GETPOSTINT('doc_dateday'), GETPOSTINT('doc_dateyear'));
			} else {
				$datedoc = (int) GETPOSTINT('doc_date');	// TODO Use instead the mode day-month-year
			}

			$object = new BookKeeping($db);

			$object->numero_compte = $accountingaccount_number;
			$object->subledger_account = $subledger_account;
			$object->subledger_label = $subledger_label;
			$object->label_compte = $accountingaccount_label;
			$object->label_operation = $label_operation;
			$object->debit = $debit;
			$object->credit = $credit;
			$object->doc_date = $datedoc;
			$object->doc_type = (string) GETPOST('doc_type', 'alpha');
			$object->piece_num = $piece_num;
			$object->doc_ref = (string) GETPOST('doc_ref', 'alpha');
			$object->ref = (string) GETPOST('ref', 'alpha');
			$object->code_journal = $journal_code;
			$object->journal_label = $journal_label;
			$object->fk_doc = GETPOSTINT('fk_doc');
			$object->fk_docdet = GETPOSTINT('fk_docdet');

			if ((float) $debit != 0.0) {
				$object->montant = $debit; // deprecated
				$object->amount = $debit;
				$object->sens = 'D';
			}

			if ((float) $credit != 0.0) {
				$object->montant = $credit; // deprecated
				$object->amount = $credit;
				$object->sens = 'C';
			}

			$result = $object->createStd($user, 0, $mode);

			if ($result < 0) {
				setEventMessages($object->error, $object->errors, 'errors');
			} else {
				if ($mode != '_tmp') {
					setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
				}

				$debit = 0;
				$credit = 0;

				$action = '';
			}
		}
	} elseif ($action == "confirm_delete" && $confirm == 'yes' && $permissiontoadd) {	// Delete line
		$object = new BookKeeping($db);

		$result = $object->fetch($id, null, $mode);
		$piece_num = (int) $object->piece_num;
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');

			$action = 'create';
		} elseif ($result > 0) {
			$object->oldcopy = dol_clone($object, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty
			$result = $object->delete($user, 0, $mode);
			if ($result < 0) {
				setEventMessages($object->error, $object->errors, 'errors');
			}
		}
		$action = '';
	} elseif ($action == "confirm_create" && $permissiontoadd) {
		$object = new BookKeeping($db);

		if (!$journal_code || $journal_code == '-1') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv("Journal")), null, 'errors');
			$action = 'create';
			$error++;
		}
		if (!GETPOST('doc_ref', 'alpha')) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Piece")), null, 'errors');
			$action = 'create';
			$error++;
		}
		if (dol_strlen(GETPOST('ref', 'alpha')) > 30) {	// Size of field ref in database
			$langs->load('errors');
			setEventMessages($langs->trans("ErrorFieldTooLong", $langs->transnoentitiesnoconv("Ref")), null, 'errors');
			$action = 'create';
			$error++;
		}

		if (!$error) {
			$date_start = dol_mktime(0, 0, 0, GETPOSTINT('doc_datemonth'), GETPOSTINT('doc_dateday'), GETPOSTINT('doc_dateyear'));

			$object->label_compte = '';
			$object->debit = 0;
			$object->credit = 0;
			$object->doc_date = $date_start;
			$object->doc_type = GETPOST('doc_type', 'alpha');
			$object->piece_num = GETPOSTINT('next_num_mvt');
			$object->doc_ref = GETPOST('doc_ref', 'alpha');
			$object->code_journal = $journal_code;
			$object->journal_label = $journal_label;
			$object->fk_doc = 0;
			$object->fk_docdet = 0;
			$object->ref = (GETPOST('ref', 'alpha') ? GETPOST('ref', 'alpha') : $object->getNextNumRef());
			$object->montant = 0; // deprecated
			$object->amount = 0;

			$result = $object->createStd($user, 0, $mode);

			if ($result < 0) {
				setEventMessages($object->error, $object->errors, 'errors');

				$action = 'create';
			} else {
				// Transaction created successfully
				$piece_num = $object->piece_num;

				// Check if a template was selected
				$template_id = GETPOSTINT('template_id');

				if ($template_id > 0) {
					require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeepingtemplate.class.php';
					require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeepingtemplateline.class.php';

					$template = new BookkeepingTemplate($db);
					$result_template = $template->fetch($template_id);

					if ($result_template > 0 && !empty($template->lines)) {
						$db->begin();
						$error_template = 0;

						foreach ($template->lines as $templateline) {
							$bookkeeping = new BookKeeping($db);

							// Set common fields from the form
							$bookkeeping->doc_date = $date_start;
							$bookkeeping->doc_type = GETPOST('doctype', 'alpha');
							$bookkeeping->piece_num = $piece_num;
							$bookkeeping->doc_ref = GETPOST('docref', 'alpha');
							$bookkeeping->code_journal = $journal_code;
							$bookkeeping->journal_label = $journal_label;
							$bookkeeping->fk_doc = 0;
							$bookkeeping->fk_docdet = 0;
							$bookkeeping->ref = GETPOST('ref', 'alpha') ? GETPOST('ref', 'alpha') : $object->ref;

							// Set fields from template line
							$bookkeeping->numero_compte = $templateline->general_account;
							$bookkeeping->label_compte = $templateline->general_label;
							$bookkeeping->subledger_account = $templateline->subledger_account;
							$bookkeeping->subledger_label = $templateline->subledger_label;
							$bookkeeping->label_operation = $templateline->operation_label;
							$bookkeeping->debit = (float) $templateline->debit;
							$bookkeeping->credit = (float) $templateline->credit;

							// Backward compatibility
							if ((float) $bookkeeping->debit != 0.0) {
								$bookkeeping->montant = $bookkeeping->debit;
								$bookkeeping->amount = $bookkeeping->debit;
								$bookkeeping->sens = 'D';
							}
							if ((float) $bookkeeping->credit != 0.0) {
								$bookkeeping->montant = $bookkeeping->credit;
								$bookkeeping->amount = $bookkeeping->credit;
								$bookkeeping->sens = 'C';
							}

							$result_line = $bookkeeping->createStd($user, 0, '_tmp');

							if ($result_line < 0) {
								$error_template++;
								setEventMessages($bookkeeping->error, $bookkeeping->errors, 'errors');
								break;
							}
						}

						if (!$error_template) {
							$db->commit();
							setEventMessages($langs->trans('TemplateLinesLoaded', count($template->lines)), null, 'mesgs');
						} else {
							$db->rollback();
						}
					}
				}

				// Redirect to the transaction
				header("Location: ".$_SERVER["PHP_SELF"]."?piece_num=".$piece_num."&mode=_tmp");
				exit;
			}
		}
	}

	// Update the operation label on all transaction lines.
	if ($action == 'confirm_setalllabels' && $confirm == 'yes' && $permissiontoadd) {
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			accessforbidden();
		}

		$newlabeloperation = trim(GETPOST('labeloperationforalllines', 'alphanohtml'));

		if ($newlabeloperation === '') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabelOperation')), null, 'errors');
		} else {
			$db->begin();

			$bookkeepinglabels = new BookKeeping($db);
			$result = $bookkeepinglabels->fetchAllPerMvt($piece_num, $mode);

			if ($result < 0) {
				$error++;
				setEventMessages($bookkeepinglabels->error, $bookkeepinglabels->errors, 'errors');
			} elseif (empty($bookkeepinglabels->linesmvt)) {
				$error++;
				setEventMessages($langs->trans('NoRecordFound'), null, 'errors');
			} else {
				// Refuse the whole operation if any line is locked.
				foreach ($bookkeepinglabels->linesmvt as $bookkeepingline) {
					if (!empty($bookkeepingline->date_validation)) {
						$error++;
						setEventMessages($langs->trans('ForbiddenTransactionAlreadyValidated'), null, 'errors');
						break;
					}

					if (!empty($bookkeepingline->date_export)) {
						$error++;
						setEventMessages($langs->trans('ForbiddenTransactionAlreadyExported'), null, 'errors');
						break;
					}
				}
			}

			if (!$error) {
				$result = $bookkeepinglabels->updateByMvt($piece_num, 'label_operation', $newlabeloperation, $mode);

				if ($result < 0) {
					$error++;
					setEventMessages($bookkeepinglabels->error, $bookkeepinglabels->errors, 'errors');
				}
			}

			if ($error) {
				$db->rollback();
			} else {
				$db->commit();

				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');

				header('Location: '.$_SERVER['PHP_SELF'].'?piece_num='.(int) $piece_num.'&mode='.urlencode($mode).'&type='.urlencode($type).'&backtopage='.urlencode($backtopage));
				exit;
			}
		}

		$action = '';
	}

	if ($action == 'setdate' && $permissiontoadd) {
		$datedoc = dol_mktime(0, 0, 0, GETPOSTINT('doc_datemonth'), GETPOSTINT('doc_dateday'), GETPOSTINT('doc_dateyear'));
		$result = $object->updateByMvt($piece_num, 'doc_date', $db->idate($datedoc), $mode);
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			if ($mode != '_tmp') {
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
			}
			$action = '';
		}
	}

	if ($action == 'setjournal' && $permissiontoadd) {
		$result = $object->updateByMvt($piece_num, 'code_journal', $journal_code, $mode);
		$result = $object->updateByMvt($piece_num, 'journal_label', $journal_label, $mode);
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			if ($mode != '_tmp') {
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
			}
			$action = '';
		}
	}

	if ($action == 'setdocref' && $permissiontoadd) {
		$refdoc = GETPOST('doc_ref', 'alpha');
		$result = $object->updateByMvt($piece_num, 'doc_ref', $refdoc, $mode);
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			if ($mode != '_tmp') {
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
			}
			$action = '';
		}
	}

	if ($action == 'setref' && $permissiontoadd && $numRefModel === 'mod_bookkeeping_neon') {
		$newref = GETPOST('ref', 'alpha');
		if (dol_strlen($newref) > 30) {	// Size of field ref in database
			$langs->load('errors');
			$result = -1;
			$object->error = $langs->trans("ErrorFieldTooLong", $langs->transnoentitiesnoconv("Ref"));
			$object->errors = array();
		} else {
			$result = $object->updateByMvt($piece_num, 'ref', $newref, $mode);
		}
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			if ($mode != '_tmp') {
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
			}
			$action = '';
		}
	}

	// Validate transaction
	if ($action == 'valid' && $permissiontoadd) {
		$result = $object->transformTransaction(0, $piece_num);
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			// Retrieve the actual final part number (not the temporary number)
			$piece_num = $object->piece_num;

			$linkEntry = '<a href="'.$_SERVER["PHP_SELF"].'?piece_num='.(int) $piece_num.'">'.$langs->trans('NumMvts').': '.(int) $piece_num.'</a>';
			setEventMessages($langs->trans('RecordSaved').' - '.$linkEntry, null, 'mesgs', '', 1);

			if (getDolGlobalInt('ACCOUNTANCY_VALID_REDIRECT_TO_CARD')) {
				// Redirection to the validated entry record
				header("Location: ".$_SERVER["PHP_SELF"]."?piece_num=".(int) $piece_num);
			} else {
				// Default behavior: return on journal view
				header("Location: ".$backtopage."?sortfield=t.piece_num&sortorder=asc".($type ? '&type='.$type : ''));
			}
			exit;
		}
	}

	// Delete all lines into the transaction
	$toselect_str = explode(',', GETPOST('toselect', 'alphanohtml'));
	$toselect = array();
	foreach ($toselect_str as $i) {
		$toselect[] = (int) $i;
	}

	if ($action == 'deletebookkeepingwriting' && $confirm == "yes" && $permissiontodelete) {
		$db->begin();

		if (getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING')) {
			$lettering = new Lettering($db);
			$nb_lettering = $lettering->bookkeepingLetteringAll($toselect, true);
			if ($nb_lettering < 0) {
				setEventMessages('', $lettering->errors, 'errors');
				$error++;
			}
		}

		$nbok = 0;
		$result = 0;
		if (!$error) {
			foreach ($toselect as $toselectid) {
				$result = $object->fetch($toselectid);
				if ($result >= 0 && (!isset($object->date_validation) || $object->date_validation === '')) {
					$result = $object->deleteMvtNum($object->piece_num);
					if ($result >= 0) {
						$nbok += $result;
					} else {
						setEventMessages($object->error, $object->errors, 'errors');
						$error++;
						break;
					}
				} elseif ($result < 0) {
					setEventMessages($object->error, $object->errors, 'errors');
					$error++;
					break;
				} elseif (isset($object->date_validation) && $object->date_validation != '') {
					setEventMessages($langs->trans("ValidatedRecordWhereFound"), null, 'errors');
					$error++;
					break;
				}
			}
		}

		if (!$error) {
			$db->commit();

			// Message for elements well deleted
			if ($nbok > 1) {
				setEventMessages($langs->trans("RecordsDeleted", $nbok), null, 'mesgs');
			} elseif ($nbok > 0) {
				setEventMessages($langs->trans("RecordDeleted", $nbok), null, 'mesgs');
			} else {
				setEventMessages($langs->trans("NoRecordDeleted"), null, 'mesgs');
			}

			header("Location: ".DOL_URL_ROOT.'/accountancy/bookkeeping/list.php?noreset=1');
			exit;
		} else {
			$db->rollback();
		}
	}

	if ($action == 'clonebookkeepingwriting' && $confirm == "yes" && $permissiontoadd) {
		// Reread the values sent by the validated form
		$piece_num = GETPOST('piece_num', 'alpha');
		$journal_code = GETPOST('code_journal', 'alpha');

		// Reconstruct the selected date
		$clonedate = dol_mktime(0, 0, 0, GETPOSTINT('clonedatemonth'), GETPOSTINT('clonedateday'), GETPOSTINT('clonedateyear'));

		$result = $object->newClone($piece_num, $journal_code, $clonedate);

		if ($result == -1) {
			$error++;
			setEventMessages($object->error, $object->errors, 'errors');
		}

		if (!$error) {
			$db->commit();
			header("Location: " . $_SERVER['PHP_SELF'] . "?piece_num=" . ($object->getNextNumMvt() - 1));
			exit();
		} else {
			$db->rollback();
		}
	}
}



/*
 * View
 */

$form = new Form($db);
$formaccounting = new FormAccounting($db);

$title = $langs->trans("CreateMvts");
$help_url = 'EN:Module_Double_Entry_Accounting|FR:Module_Comptabilit&eacute;_en_Partie_Double';

llxHeader('', $title, $help_url, '', 0, 0, array('/accountancy/js/amountcalculation.js'), '', '', 'mod-accountancy accountancy-consultation page-card');

// Confirmation to delete the command
if ($action == 'delete') {
	$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"].'?id='.$id.'&mode='.$mode, $langs->trans('DeleteMvt'), $langs->trans('ConfirmDeleteMvt', $langs->transnoentitiesnoconv("RegistrationInAccounting")), 'confirm_delete', '', 0, 1);
	print $formconfirm;
}

// Update fields properties in realtime
if (!empty($conf->use_javascript_ajax)) {
	print "\n" . '<script type="text/javascript">';
	print '$(document).ready(function () {
			function toggleSubledger() {
			    var isCentral = $("#accountingaccount_number option:selected").data("centralized");
			    console.log("the selected general ledger account is centralised?", isCentral);

			    var isAjaxMode = $("#search_subledger_account").length > 0;
			    var $visibleSubledger = isAjaxMode
			        ? $("#search_subledger_account")
			        : $("#subledger_account");

			    if (isCentral) {
			        $visibleSubledger.prop("disabled", false);
			        if (!isAjaxMode) {
			            $("#subledger_account").prop("disabled", false).trigger("change");
			        }
			        $("#subledger_label").prop("disabled", false);
			    } else {
			        $visibleSubledger.prop("disabled", true).val("");
			        if (!isAjaxMode) {
			            $("#subledger_account").val("").prop("disabled", true).trigger("change");
			        } else {
			            $("#subledger_account").val("");
			        }
			        $("#subledger_label").val("").prop("disabled", true);
			    }
			}

			toggleSubledger();

			$("#accountingaccount_number").on("change", toggleSubledger);
			$("#accountingaccount_number").on("select2:select", toggleSubledger);
		';
	print '	});' . "\n";
	print '	</script>' . "\n";
}

if ($action == 'create') {
	print load_fiche_titre($title);

	$object = new BookKeeping($db);
	$next_num_mvt = $object->getNextNumMvt('_tmp');

	if (empty($next_num_mvt)) {
		dol_print_error(null, 'Failed to get next piece number');
	}

	print '<form action="'.$_SERVER["PHP_SELF"].'" name="create_mvt" method="POST">';
	if ($optioncss != '') {
		print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
	}
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="confirm_create">'."\n";
	print '<input type="hidden" name="next_num_mvt" value="'.$next_num_mvt.'">'."\n";
	print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
	print '<input type="hidden" name="type" value="'.$type.'">';
	print '<input type="hidden" name="mode" value="_tmp">'."\n";

	print dol_get_fiche_head();

	print '<table class="border centpercent">';

	print '<tr>';
	print '<td class="fieldrequired">'.$langs->trans("Docdate").'</td>';
	print '<td>';
	print $form->selectDate('', 'doc_date', 0, 0, 0, "create_mvt", 1, 1);
	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td class="fieldrequired">'.$langs->trans("Codejournal").'</td>';
	print '<td>'.$formaccounting->select_journal($journal_code, 'code_journal', 0, 0, 1, 1).'</td>';
	print '</tr>';

	print '<tr>';
	print '<td class="fieldrequired">'.$form->textwithpicto($langs->trans("Piece"), $langs->trans("PieceDesc")).'</td>';
	print '<td><input type="text" class="minwidth200" name="doc_ref" value="'.GETPOST('doc_ref', 'alpha').'"></td>';
	print '</tr>';

	// Piece number
	print '<tr>';
	print '<td>'.$form->textwithpicto($langs->trans("Ref"), $langs->trans("BankTransactionRef")).'</td>';
	print '<td>';
	if ($numRefModel === 'mod_bookkeeping_neon') {
		print '<input type="text" class="minwidth200" name="ref" maxlength="30" value="">';
	} else {
		print '<span class="opacitymedium">'.$langs->trans("Automatic").'</span>';
	}
	print '</td>';

	// Template
	print '<tr>';
	print '<td>'.$langs->trans("BookkeepingTemplate").'</td>';
	print '<td>';
	require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeepingtemplate.class.php';

	$sql = "SELECT rowid, code, label";
	$sql .= " FROM ".MAIN_DB_PREFIX."accounting_transaction_template";
	$sql .= " WHERE entity IN (".getEntity('accounting').")";
	$sql .= " ORDER BY code ASC";

	$resql = $db->query($sql);
	$templates = array();

	if ($resql) {
		$num = $db->num_rows($resql);
		$i = 0;
		while ($i < $num) {
			$obj = $db->fetch_object($resql);
			$templates[$obj->rowid] = $obj->code.' - '.$obj->label;
			$i++;
		}
		$db->free($resql);
	}

	if (count($templates) > 0) {
		print '<select class="flat minwidth300" name="template_id" id="template_id">';
		print '<option value=""></option>';
		foreach ($templates as $key => $label) {
			print '<option value="'.$key.'">'.dol_escape_htmltag($label).'</option>';
		}
		print '</select>';
	} else {
		print '<span class="opacitymedium">'.$langs->trans("NoTemplateAvailable").'</span>';
	}

	print '</td>';
	print '</tr>';

	$reshookAddLine = $hookmanager->executeHooks('bookkeepingAddLine', $parameters, $object, $action);

	print '</table>';

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel("Create");

	print '</form>';
} else {
	$object = new BookKeeping($db);

	$result = $object->fetchPerMvt($piece_num, $mode);
	if ($result < 0) {
		setEventMessages($object->error, $object->errors, 'errors');
	}

	if (!empty($object->piece_num)) {
		$backlink = '<a href="'.DOL_URL_ROOT.'/accountancy/bookkeeping/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';

		/*if ($mode == '_tmp') {
			print load_fiche_titre($langs->trans("CreateMvts"), $backlink);
		} else {
			print load_fiche_titre($langs->trans("UpdateMvts"), $backlink);
		}*/

		$head = accounting_transaction_prepare_head($object, $mode, $type, $backtopage);

		print dol_get_fiche_head($head, 'transaction', '', -1);

		//$object->label = $object->doc_ref;
		if ($mode == '_tmp') {
			$object->context['mode'] = $mode;
			$object->next_prev_filter = '1=0';	// Add a test always false to disable navigation into the dol_banner_tab. In tmp mode, we just want to create/edit lines of bank transaction.
		}
		$object->label = $object->ref;

		$morehtmlref = '<div style="clear: both;"></div>';
		$morehtmlref .= '<div class="refidno opacitymedium">';
		$morehtmlref .= $object->label;
		$morehtmlref .= '</div>';

		dol_banner_tab($object, 'ref', $backlink, 1, 'piece_num', 'piece_num', $morehtmlref);


		if ($action == 'clonebookkeepingwriting' && $confirm != 'yes' && $permissiontoadd) {
			$piece_num = GETPOST('piece_num', 'alpha');
			$formaccounting = new FormAccounting($db);

			$form = new Form($db);
			$input1 = $form->selectDate('', 'clonedate', 0, 0, 0, "", 1, 1);
			$input2 = $formaccounting->select_journal($journal_code, 'code_journal', 0, 0, 1, 1);

			$formquestion = array(
				array(
					'type' => 'other',
					'name' => 'clonedate',
					'label' => '<span class="fieldrequired">' . $langs->trans("Docdate") . '</span>',
					'value' => $input1
				)
			);

			$formquestion[] = array('type' => 'hidden', 'name' => 'piece_num', 'value' => $piece_num);

			if (getDolGlobalString('ACCOUNTING_CLONING_ENABLE_INPUT_JOURNAL')) {
				$formquestion[] = array(
					'type' => 'text',
					'name' => 'code_journal',
					'label' => '<span class="fieldrequired">' . $langs->trans("Codejournal") . '</span>',
					'value' => $input2
				);
			}

			print $form->formconfirm(
				$_SERVER["PHP_SELF"],
				$langs->trans("ConfirmMassCloneBookkeepingWriting"),
				$langs->trans("ConfirmMassCloneBookkeepingWritingQuestion", 1),
				"clonebookkeepingwriting",
				$formquestion,
				'', 0, 300, 1000, 0
			);
		}


		print '<div class="fichecenter">';

		print '<div class="fichehalfleft">';

		print '<div class="underbanner clearboth"></div>';
		print '<table class="border tableforfield centpercent">';

		// Account movement
		/*
		print '<tr>';
		print '<td class="titlefieldmiddle">'.$langs->trans("NumMvts").'</td>';
		print '<td>'.($mode == '_tmp' ? '<span class="opacitymedium" title="Id tmp '.$object->piece_num.'">'.$langs->trans("Draft").'</span>' : $object->piece_num).'</td>';
		print '</tr>';
		*/

		// Account movement ref. Edit allowed only for free ref num model.
		print '<tr><td class="titlefieldmiddle">';
		print '<table class="nobordernopadding centpercent"><tr><td>';
		print $langs->trans('Ref');
		print '</td>';
		if ($action != 'editref' && empty($object->date_validation)) {
			print '<td class="right">';
			if ($permissiontoadd && $numRefModel === 'mod_bookkeeping_neon') {
				print '<a class="editfielda reposition" href="'.$_SERVER["PHP_SELF"].'?action=editref&token='.newToken().'&piece_num='.((int) $object->piece_num).'&mode='.urlencode((string) $mode).'">'.img_edit($langs->transnoentitiesnoconv('Edit'), 1).'</a>';
			}
			print '</td>';
		}
		print '</tr></table>';
		print '</td><td>';
		if ($action == 'editref' && empty($object->date_validation)) {
			print '<form name="setref" action="'.$_SERVER["PHP_SELF"].'?piece_num='.((int) $object->piece_num).'" method="POST">';
			if ($optioncss != '') {
				print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
			}
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="setref">';
			print '<input type="hidden" name="mode" value="'.$mode.'">';
			print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
			print '<input type="hidden" name="type" value="'.$type.'">';
			print '<input type="text" size="20" name="ref" maxlength="30" value="'.dol_escape_htmltag($object->ref).'">';
			print '<input type="submit" class="button button-edit smallpaddingimp" value="'.$langs->trans('Modify').'">';
			print '</form>';
		} else {
			print $object->ref;
		}
		print '</td>';
		print '</tr>';

		// Ref document
		print '<tr><td>';
		print '<table class="nobordernopadding centpercent"><tr><td>';
		print $form->textwithpicto($langs->trans('Piece'), $langs->trans('PieceDesc'));
		print '</td>';
		if ($action != 'editdocref') {
			print '<td class="right">';
			if ($permissiontoadd && empty($object->date_validation)) {
				print '<a class="editfielda reposition" href="'.$_SERVER["PHP_SELF"].'?action=editdocref&token='.newToken().'&piece_num='.((int) $object->piece_num).'&mode='.urlencode((string) $mode).'">'.img_edit($langs->transnoentitiesnoconv('Edit'), 1).'</a>';
			}
			print '</td>';
		}
		print '</tr></table>';
		print '</td><td>';
		if ($action == 'editdocref' && empty($object->date_validation)) {
			print '<form name="setdocref" action="'.$_SERVER["PHP_SELF"].'?piece_num='.((int) $object->piece_num).'" method="POST">';
			if ($optioncss != '') {
				print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
			}
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="setdocref">';
			print '<input type="hidden" name="mode" value="'.$mode.'">';
			print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
			print '<input type="hidden" name="type" value="'.$type.'">';
			print '<input type="text" size="20" name="doc_ref" value="'.dol_escape_htmltag($object->doc_ref).'">';
			print '<input type="submit" class="button button-edit smallpaddingimp" value="'.$langs->trans('Modify').'">';
			print '</form>';
		} else {
			// Get information of an element
			if ($object->doc_type === 'customer_invoice' && !empty($object->fk_doc)) {
				$invoicestatic = new Facture($db);
				$result = $invoicestatic->fetch($object->fk_doc);

				if ($result > 0) {
					$label_element = $invoicestatic->getNomUrl(1);
				} else {
					$label_element = $object->doc_ref;
				}
			} elseif ($object->doc_type === 'supplier_invoice' && !empty($object->fk_doc)) {
				$supplierinvoicestatic = new FactureFournisseur($db);
				$result = $supplierinvoicestatic->fetch($object->fk_doc);

				if ($result > 0) {
					$label_element = $supplierinvoicestatic->getNomUrl(1);
				} else {
					$label_element = $object->doc_ref;
				}
			} elseif ($object->doc_type === 'expense_report' && !empty($object->fk_doc)) {
				$expensereportstatic = new ExpenseReport($db);
				$result = $expensereportstatic->fetch($object->fk_doc);

				if ($result > 0) {
					$label_element = $expensereportstatic->getNomUrl(1);
				} else {
					$label_element = $object->doc_ref;
				}
			} elseif ($object->doc_type === 'stock_mouvement' && !empty($object->fk_doc)) {
				require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
				$mouvementstockstatic = new MouvementStock($db);
				$result = $mouvementstockstatic->fetch($object->fk_doc);

				if ($result > 0) {
					$label_element = $mouvementstockstatic->getNomUrl(1, 'movements').' ('.dolPrintHTML($object->doc_ref).')';
				} else {
					$label_element = $object->doc_ref;
				}
			} else {
				$label_element = $object->doc_ref;
			}
			print $label_element;
		}
		print '</td>';
		print '</tr>';

		// Date
		print '<tr><td>';
		print '<table class="nobordernopadding centpercent"><tr><td>';
		print $langs->trans('Docdate');
		print '</td>';
		if ($action != 'editdate') {
			print '<td class="right">';
			if ($permissiontoadd && empty($object->date_validation)) {
				print '<a class="editfielda reposition" href="'.$_SERVER["PHP_SELF"].'?action=editdate&token='.newToken().'&piece_num='.((int) $object->piece_num).'&mode='.urlencode((string) $mode).'">'.img_edit($langs->transnoentitiesnoconv('SetDate'), 1).'</a>';
			}
			print '</td>';
		}
		print '</tr></table>';
		print '</td><td colspan="3">';
		if ($action == 'editdate' && empty($object->date_validation)) {
			print '<form name="setdate" action="'.$_SERVER["PHP_SELF"].'?piece_num='.((int) $object->piece_num).'" method="POST">';
			if ($optioncss != '') {
				print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
			}
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="setdate">';
			print '<input type="hidden" name="mode" value="'.$mode.'">';
			print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
			print '<input type="hidden" name="type" value="'.$type.'">';
			print $form->selectDate($object->doc_date ? $object->doc_date : -1, 'doc_date', 0, 0, 0, "setdate");
			print '<input type="submit" class="button button-edit" value="'.$langs->trans('Modify').'">';
			print '</form>';
		} else {
			print $object->doc_date ? dol_print_date($object->doc_date, 'day') : '&nbsp;';
		}
		print '</td>';
		print '</tr>';

		// Journal
		print '<tr><td>';
		print '<table class="nobordernopadding centpercent"><tr><td>';
		print $langs->trans('Codejournal');
		print '</td>';
		if ($action != 'editjournal') {
			print '<td class="right">';
			if ($permissiontoadd && empty($object->date_validation)) {
				print '<a class="editfielda reposition" href="'.$_SERVER["PHP_SELF"].'?action=editjournal&token='.newToken().'&piece_num='.((int) $object->piece_num).'&mode='.urlencode((string) $mode).'">'.img_edit($langs->transnoentitiesnoconv('Edit'), 1).'</a>';
			}
			print '</td>';
		}
		print '</tr></table>';
		print '</td><td>';
		if ($action == 'editjournal' && empty($object->date_validation)) {
			print '<form name="setjournal" action="'.$_SERVER["PHP_SELF"].'?piece_num='.((int) $object->piece_num).'" method="POST">';
			if ($optioncss != '') {
				print '<input type="hidden" name="optioncss" value="'.$optioncss.'">';
			}
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="setjournal">';
			print '<input type="hidden" name="mode" value="'.$mode.'">';
			print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
			print '<input type="hidden" name="type" value="'.$type.'">';
			print $formaccounting->select_journal($object->code_journal, 'code_journal', 0, 0, 0, 1, '');
			print '<input type="submit" class="button button-edit" value="'.$langs->trans('Modify').'">';
			print '</form>';
		} else {
			// Get information of a journal
			$accountingjournalstatic = new AccountingJournal($db);
			$accountingjournalstatic->fetch(0, $object->code_journal);
			$journal = $accountingjournalstatic->code;
			$journal_label = $accountingjournalstatic->label;

			print $accountingjournalstatic->getNomUrl(1, 1, 1);
		}
		print '</td>';
		print '</tr>';

		print '</table>';

		print '</div>';


		print '<div class="fichehalfright">';

		print '<div class="underbanner clearboth"></div>';
		print '<table class="border tableforfield centpercent">';

		// Doc type
		if (!empty($object->doc_type)) {
			print '<tr>';
			print '<td class="titlefield">'.$langs->trans("Doctype").'</td>';
			print '<td>'.$object->doc_type.'</td>';
			print '</tr>';
		}

		// Date document creation
		print '<tr>';
		print '<td class="titlefield">'.$langs->trans("DateCreation").'</td>';
		print '<td>';
		print $object->date_creation ? dol_print_date($object->date_creation, 'day') : '&nbsp;';
		print '</td>';
		print '</tr>';

		// Due date (if invoice)
		//if (in_array($object->doc_type, array('customer_invoice', 'supplier_invoice'))) {
		print '<tr>';
		print '<td class="titlefield">' . $form->textwithpicto($langs->trans('DateDue'), $langs->trans("IfTransactionHasDueDate")) . '</td>';
		print '<td>';
		print $object->date_lim_reglement ? dol_print_date($object->date_lim_reglement, 'day') : '&nbsp;';
		print '</td>';
		print '</tr>';
		//}

		// Don't show in tmp mode, inevitably empty
		if ($mode != "_tmp") {
			// Date document export
			print '<tr>';
			print '<td class="titlefield">' . $langs->trans("DateExport") . '</td>';
			print '<td>';
			print $object->date_export ? img_picto($langs->trans("TransactionExportDesc"), 'fa-file-export', 'class="pictofixedwidth opacitymedium"').dol_print_date($object->date_export, 'dayhour') : '&nbsp;';
			print '</td>';
			print '</tr>';

			// Date document validation
			print '<tr>';
			print '<td class="titlefield">' . $langs->trans("DateValidation") . '</td>';
			print '<td>';
			print $object->date_validation ? img_picto($langs->trans("TransactionBlockedLockedDesc"), 'fa-lock', 'class="pictofixedwidth opacitymedium"').dol_print_date($object->date_validation, 'dayhour') : '&nbsp;';
			print '</td>';
			print '</tr>';

			// Id_import
			if (!empty($object->import_key)) {
				print '<tr>';
				print '<td class="titlefield">' . $langs->trans("ImportId") . '</td>';
				print '<td>';
				print $object->import_key;
				print '</td>';
				print '</tr>';
			}
		}

		// Validate
		/*
		print '<tr>';
		print '<td class="titlefield">' . $langs->trans("Status") . '</td>';
		print '<td>';
			if (empty($object->validated)) {
				print '<a class="reposition" href="' . $_SERVER["PHP_SELF"] . '?piece_num=' . $line->id . '&action=enable&token='.newToken().'">';
				print img_picto($langs->trans("Disabled"), 'switch_off');
				print '</a>';
			} else {
				print '<a class="reposition" href="' . $_SERVER["PHP_SELF"] . '?piece_num=' . $line->id . '&action=disable&token='.newToken().'">';
				print img_picto($langs->trans("Activated"), 'switch_on');
				print '</a>';
			}
			print '</td>';
		print '</tr>';
		*/

		// check data
		/*
		print '<tr>';
		print '<td class="titlefield">' . $langs->trans("Control") . '</td>';
		if ($object->doc_type == 'customer_invoice')
		{
		$sqlmid = 'SELECT rowid as ref';
			$sqlmid .= " FROM ".MAIN_DB_PREFIX."facture as fac";
			$sqlmid .= " WHERE fac.rowid=" . ((int) $object->fk_doc);
			dol_syslog("accountancy/bookkeeping/card.php::sqlmid=" . $sqlmid, LOG_DEBUG);
			$resultmid = $db->query($sqlmid);
			if ($resultmid) {
				$objmid = $db->fetch_object($resultmid);
				$invoicestatic = new Facture($db);
				$invoicestatic->fetch($objmid->ref);
				$ref=$langs->trans("Invoice").' '.$invoicestatic->getNomUrl(1);
			}
			else dol_print_error($db);
		}
		print '<td>' . $ref .'</td>';
		print '</tr>';
		*/
		print "</table>\n";

		print '</div>';

		print '</div>';
		print '<div class="clearboth"></div>';


		print dol_get_fiche_end();


		$result = $object->fetchAllPerMvt($piece_num, $mode);	// This load $object->linesmvt

		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			// Variable that contains all transaction lines
			$tmptoselect = array();
			$atleastonevalidated = 0;
			$atleastoneexported = 0;
			foreach ($object->linesmvt as $line) {
				$tmptoselect[] = $line->id;
				if (!empty($line->date_validation)) {
					$atleastonevalidated = 1;
				}
				if (!empty($line->date_export) || !empty($line->date_validation)) {
					$atleastoneexported = 1;
				}
			}

			if ($mode != '_tmp' && !$atleastonevalidated) {
				print "\n".'<div class="tabsAction">'."\n";

				$parameters = array();
				$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
				if (empty($reshook)) {
					if ($permissiontodelete) {
						if (!isset($hookmanager->resArray['no_button_edit']) || $hookmanager->resArray['no_button_edit'] != 1) {
							print dolGetButtonAction($langs->trans('Delete'), $langs->trans('Delete'), 'delete', DOL_URL_ROOT.'/accountancy/bookkeeping/card.php?action=deletebookkeepingwriting&confirm=yes&token='.newToken().'&piece_num='.((int) $object->piece_num).'&toselect='.implode(',', $tmptoselect), '', $permissiontodelete, array('attr' => array('class' => 'reposition')))."\n";
						}
					}
					if ($permissiontoadd) {
						print dolGetButtonAction($langs->trans('ToClone'), $langs->trans('ToClone'), 'clone', DOL_URL_ROOT.'/accountancy/bookkeeping/card.php?action=clonebookkeepingwriting&token=' . newToken() . '&piece_num=' . ((int) $object->piece_num) . '&toselect=' . implode(',', $tmptoselect), 'action-clone', $permissiontoadd, array('attr' => array('class' => 'reposition')));
					}
				}

				print '</div>';

				$caneditalllabels = $permissiontoadd && !$atleastonevalidated && !$atleastoneexported;

				// Display the bulk label editing dialog.
				if ($action == 'editalllabels' && $caneditalllabels) {
					$currentlabeloperation = '';

					foreach ($object->linesmvt as $bookkeepingline) {
						$currentlabeloperation = $bookkeepingline->label_operation;
						break;
					}

					$formquestion = array(
						array(
							'type' => 'text',
							'name' => 'labeloperationforalllines',
							'label' => $langs->trans('LabelOperation'),
							'value' => GETPOSTISSET('labeloperationforalllines') ? GETPOST('labeloperationforalllines', 'alphanohtml') : $currentlabeloperation,
						),
					);

					$confirm_url = $_SERVER['PHP_SELF'] .'?piece_num='.(int) $piece_num .'&mode='.urlencode($mode) .'&type='.urlencode($type) .'&backtopage='.urlencode($backtopage);

					print $form->formconfirm($confirm_url, $langs->trans('UpdateAllOperationLabels'), $langs->trans('ConfirmUpdateAllOperationLabels'), 'confirm_setalllabels', $formquestion, '', 0);
				}
			}

			// List of movements
			print load_fiche_titre($langs->trans("ListeMvts"), '', '');

			if (empty($object->date_validation)) {
				print '<form action="' . $_SERVER["PHP_SELF"] . '?piece_num=' . ((int) $object->piece_num) . ($id > 0 ? '#bookkeeping-line-'.((int) $id) : '') . '" method="POST">';
				if ($optioncss != '') {
					print '<input type="hidden" name="optioncss" value="' . $optioncss . '">';
				}
				print '<input type="hidden" name="token" value="' . newToken() . '">';
				print '<input type="hidden" name="doc_date" value="' . $object->doc_date . '">' . "\n";
				print '<input type="hidden" name="doc_type" value="' . $object->doc_type . '">' . "\n";
				print '<input type="hidden" name="doc_ref" value="' . $object->doc_ref . '">' . "\n";
				print '<input type="hidden" name="ref" value="' . $object->ref . '">' . "\n";
				print '<input type="hidden" name="code_journal" value="' . $object->code_journal . '">' . "\n";
				print '<input type="hidden" name="fk_doc" value="' . $object->fk_doc . '">' . "\n";
				print '<input type="hidden" name="fk_docdet" value="' . $object->fk_docdet . '">' . "\n";
				print '<input type="hidden" name="mode" value="' . $mode . '">' . "\n";
				print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
				print '<input type="hidden" name="type" value="' . $type . '">';
			}

			if (count($object->linesmvt) > 0) {
				print '<div class="div-table-responsive-no-min">';
				print '<table class="noborder centpercent">';

				$total_debit = 0;
				$total_credit = 0;

				print '<tr class="liste_titre">';

				print_liste_field_titre("AccountAccountingShort");
				print_liste_field_titre("SubledgerAccount");
				//print_liste_field_titre("LabelOperation");
				print '<th>';
				print $langs->trans('LabelOperation');
				if ($caneditalllabels) {
					$editalllabelsurl = $_SERVER['PHP_SELF'] .'?action=editalllabels&piece_num='.(int) $piece_num.'&mode='.urlencode($mode).'&type='.urlencode($type).'&backtopage='.urlencode($backtopage).'&token='.urlencode(newToken());
					print ' <a class="editfielda reposition" href="'.dol_escape_htmltag($editalllabelsurl).'">';
					print img_edit($langs->trans('UpdateAllOperationLabels'));
					print '</a>';
				}
				print '</th>';
				print_liste_field_titre("AccountingDebit", "", "", "", "", 'class="right"');
				print_liste_field_titre("AccountingCredit", "", "", "", "", 'class="right"');
				if (empty($object->date_validation)) {
					print_liste_field_titre("Action", "", "", "", "", 'width="60"', "", "", 'center ');
				} else {
					print_liste_field_titre("");
				}

				print "</tr>\n";

				// Add an empty line if there is not yet
				if (!empty($object->linesmvt[0]) && empty($object->date_validation)) {
					$tmpline = $object->linesmvt[0];
					if (!empty($tmpline->numero_compte)) {
						$line = new BookKeepingLine($db);
						$object->linesmvt[] = $line;
					}
				}

				foreach ($object->linesmvt as $line) {
					$total_debit += $line->debit;
					$total_credit += $line->credit;

					if ($action == 'update' && $line->id == $id && empty($object->date_validation)) {
						print '<tr class="oddeven" id="bookkeeping-line-'.((int) $line->id).'" style="scroll-margin-top: 150px;" data-lineid="'.((int) $line->id).'">';
						print '<!-- td columns in edit mode -->';
						print '<td>';
						print $formaccounting->select_account((GETPOSTISSET("accountingaccount_number") ? GETPOST("accountingaccount_number", "alpha") : $line->numero_compte), 'accountingaccount_number', 1, array(), 1, 1, 'minwidth200 maxwidth500');
						print '</td>';
						print '<td>';
						print $formaccounting->select_auxaccount((GETPOSTISSET("subledger_account") ? GETPOST("subledger_account", "alpha") : $line->subledger_account), 'subledger_account', 1, 'maxwidth250', '', 'subledger_label');
						// Add also input for subledger label
						print '<br><input type="text" class="maxwidth150" name="subledger_label" id="subledger_label" value="'.(GETPOSTISSET("subledger_label") ? GETPOST("subledger_label", "alpha") : $line->subledger_label).'" placeholder="'.dol_escape_htmltag($langs->trans("SubledgerAccountLabel")).'">';
						print '</td>';
						print '<td><input type="text" class="minwidth200" name="label_operation" value="'.(GETPOSTISSET("label_operation") ? GETPOST("label_operation", "alpha") : $line->label_operation).'"></td>';
						print '<td class="right"><input type="text" class="right width100 amountcalculation" title="'.dolPrintHTMLForAttribute($langs->trans("AmountCalculationHelp")).'" name="debit" value="'.(GETPOSTISSET("debit") ? GETPOST("debit", "alpha") : price($line->debit)).'"></td>';
						print '<td class="right"><input type="text" class="right width100 amountcalculation" title="'.dolPrintHTMLForAttribute($langs->trans("AmountCalculationHelp")).'" name="credit" value="'.(GETPOSTISSET("credit") ? GETPOST("credit", "alpha") : price($line->credit)).'"></td>';
						print '<td>';
						print '<input type="hidden" name="id" value="'.$line->id.'">'."\n";
						print '<input type="submit" class="button" name="update" value="'.$langs->trans("Update").'">';
						print '</td>';
						print "</tr>\n";
					} elseif ((empty($line->numero_compte) || (empty($line->debit) && empty($line->credit))) && empty($object->date_validation)) {
						if (($action == "" || $action == 'add') && $permissiontoadd) {
							print '<tr class="oddeven" id="bookkeeping-line-'.((int) $line->id).'" style="scroll-margin-top: 150px;" data-lineid="'.((int) $line->id).'">';
							print '<!-- td columns in add mode -->';
							print '<td>';
							print $formaccounting->select_account($action == 'add' ? GETPOST('accountingaccount_number') : '', 'accountingaccount_number', 1, array(), 1, 1, 'minwidth200 maxwidth500');
							print '</td>';
							print '<td>';
							print $formaccounting->select_auxaccount('', 'subledger_account', 1, 'maxwidth250', '', 'subledger_label');
							print '<br><input type="text" class="maxwidth150" name="subledger_label" id="subledger_label" value="" placeholder="' . dol_escape_htmltag($langs->trans("SubledgerAccountLabel")) . '">';
							print '</td>';
							print '<td><input type="text" class="minwidth200" name="label_operation" value="' . dol_escape_htmltag($label_operation) . '"/></td>';
							print '<td class="right"><input type="text" class="right width100 amountcalculation" title="'.dolPrintHTMLForAttribute($langs->trans("AmountCalculationHelp")).'" name="debit" value=""/></td>';
							print '<td class="right"><input type="text" class="right width100 amountcalculation" title="'.dolPrintHTMLForAttribute($langs->trans("AmountCalculationHelp")).'" name="credit" value=""/></td>';
							print '<td class="center"><input type="submit" class="button small" name="save" value="' . $langs->trans("Add") . '"></td>';
							print "</tr>\n";
						}
					} else {
						print '<tr class="oddeven" id="bookkeeping-line-'.((int) $line->id).'" style="scroll-margin-top: 150px;" data-lineid="'.((int) $line->id).'">';
						print '<!-- td columns in display mode -->';
						$resultfetch = $accountingaccount->fetch(0, $line->numero_compte, true);
						print '<td>';
						if ($resultfetch > 0) {
							print $accountingaccount->getNomUrl(0, 1, 1, '', 0);
						} else {
							print dol_escape_htmltag($line->numero_compte).' <span class="warning">('.$langs->trans("AccountRemovedFromCurrentChartOfAccount").')</span>';
						}
						print '</td>';
						print '<td>'.length_accounta($line->subledger_account);
						if ($line->subledger_label) {
							print ' - <span class="opacitymedium">'.dol_escape_htmltag($line->subledger_label).'</span>';
						}
						print '</td>';
						print '<td>'.$line->label_operation.'</td>';
						print '<td class="right nowraponall amount">'.($line->debit != 0 ? price($line->debit) : '').'</td>';
						print '<td class="right nowraponall amount">'.($line->credit != 0 ? price($line->credit) : '').'</td>';

						print '<td class="center nowraponall">';
						if ($permissiontoadd) {
							if (empty($line->date_export) && empty($line->date_validation)) {
								print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?action=update&id=' . $line->id . '&piece_num=' . ((int) $line->piece_num) . '&mode=' . urlencode((string) $mode) . '&token=' . urlencode(newToken()) . '#bookkeeping-line-'.((int) $line->id).'">';
								print img_edit('', 0, 'class="marginrightonly"');
								print '</a> &nbsp;';
							} else {
								print '<a class="editfielda nohover cursornotallowed reposition disabled" href="#" title="'.dol_escape_htmltag($langs->trans("ForbiddenTransactionAlreadyExported")).'">';
								print img_edit($langs->trans("ForbiddenTransactionAlreadyExported"), 0, 'class="marginrightonly"');
								print '</a> &nbsp;';
							}

							if (empty($line->date_validation)) {
								$actiontodelete = 'delete';
								if ($mode == '_tmp' || $action != 'delmouv') {
									$actiontodelete = 'confirm_delete';
								}

								print '<a href="' . $_SERVER["PHP_SELF"] . '?action=' . $actiontodelete . '&id=' . $line->id . '&piece_num=' . ((int) $line->piece_num) . '&mode=' . urlencode((string) $mode) . '&token=' . urlencode(newToken()) . '">';
								print img_delete();
								print '</a>';
							} else {
								print '<a class="editfielda nohover cursornotallowed disabled" href="#" title="'.dol_escape_htmltag($langs->trans("ForbiddenTransactionAlreadyExported")).'">';
								print img_delete($langs->trans("ForbiddenTransactionAlreadyValidated"));
								print '</a>';
							}
						}
						print '</td>';
						print "</tr>\n";
					}
				}

				$total_debit = price2num($total_debit, 'MT');
				$total_credit = price2num($total_credit, 'MT');

				if ($total_debit != $total_credit) {
					setEventMessages(null, array($langs->trans('MvtNotCorrectlyBalanced', $total_debit, $total_credit)), 'warnings');
				}

				print '</table>';
				print '</div>';

				if ($mode == '_tmp' && $action == '' && $permissiontoadd) {
					print '<br>';
					print '<div class="center">';
					if (empty($total_debit) && empty($total_credit)) {
						print '<a class="button disabled cursornotallowed" disabled="disabled" href="#" title="'.dol_escape_htmltag($langs->trans("EnterNonEmptyLinesFirst")).'">'.dol_escape_htmltag($langs->trans("ValidTransaction")).'</a>';
					} elseif ($total_debit == $total_credit) {
						print '<a class="button" href="'.$_SERVER["PHP_SELF"].'?piece_num='.((int) $object->piece_num).(!empty($type) ? '&type=sub' : '').'&backtopage='.urlencode($backtopage).'&action=valid&token='.newToken().'">'.$langs->trans("ValidTransaction").'</a>';
					} else {
						print '<a class="button disabled cursornotallowed" disabled="disabled" href="#" title="'.dol_escape_htmltag($langs->trans("MvtNotCorrectlyBalanced", $total_debit, $total_credit)).'">'.dol_escape_htmltag($langs->trans("ValidTransaction")).'</a>';
					}

					print ' &nbsp; ';
					print '<a class="button button-cancel" href="'.$backtopage.(!empty($type) ? '?type=sub' : '').'">'.$langs->trans("Cancel").'</a>';

					print "</div>";
				}
			}

			print '</form>';
		}
	} else {
		print $langs->trans("NoRecordFound");
	}
}

print dol_get_fiche_end();

// Data used by amountcalculation.js
$jsparams = array(
	'decimals' => getDolGlobalInt('MAIN_MAX_DECIMALS_TOT', 2),
	'decimalseparator' => $langs->transnoentitiesnoconv("SeparatorDecimal"),
	'thousandseparator' => $langs->transnoentitiesnoconv("SeparatorThousand"),
	'errormessage' => $langs->transnoentitiesnoconv("ErrorWrongValue")
);
print '<script type="application/json" id="amountcalculationparams">'.json_encode($jsparams, JSON_HEX_TAG | JSON_HEX_AMP).'</script>';

// End of page
llxFooter();
$db->close();
