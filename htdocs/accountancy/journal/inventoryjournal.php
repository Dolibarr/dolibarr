<?php
/* Copyright (C) 2007-2010	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2013-2026	Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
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
 * \file		htdocs/accountancy/journal/inventoryjournal.php
 * \ingroup		Accountancy (Double entries)
 * \brief		Page with inventory / stock movements journal (Perpetual Inventory & COGS)
 */

// Load Dolibarr environment
require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/lib/report.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';

// Load translation files required by the page
$langs->loadLangs(array("commercial", "compta", "bills", "other", "accountancy", "products", "stocks", "sendings", "receptions"));

$id_journal = GETPOSTINT('id_journal');
$action = GETPOST('action', 'aZ09');

$date_startmonth = GETPOSTINT('date_startmonth');
$date_startday = GETPOSTINT('date_startday');
$date_startyear = GETPOSTINT('date_startyear');
$date_endmonth = GETPOSTINT('date_endmonth');
$date_endday = GETPOSTINT('date_endday');
$date_endyear = GETPOSTINT('date_endyear');
$in_bookkeeping = GETPOST('in_bookkeeping', 'aZ09');
if ($in_bookkeeping == '') {
	$in_bookkeeping = 'notyet';
}
$search_type_movement = GETPOST('search_type_movement', 'aZ09');
if ($search_type_movement == '') {
	$search_type_movement = 'all';
}

$now = dol_now();

$hookmanager->initHooks(array('inventoryjournal'));
$parameters = array();

// Security check
if (!isModEnabled('accounting')) {
	accessforbidden();
}
if ($user->socid > 0) {
	accessforbidden();
}
if (!$user->hasRight('accounting', 'bind', 'write')) {
	accessforbidden();
}

$error = 0;
$errorformovement = array();

$tabmov = array();
$tabdebit = array();
$tabcredit = array();


/*
 * Actions
 */

$reshook = $hookmanager->executeHooks('doActions', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks

$accountingaccount = new AccountingAccount($db);

// Get information of a journal
$accountingjournalstatic = new AccountingJournal($db);
$accountingjournalstatic->fetch($id_journal);
$journal = $accountingjournalstatic->code;
$journal_label = $accountingjournalstatic->label;

$date_start = dol_mktime(0, 0, 0, $date_startmonth, $date_startday, $date_startyear);
$date_end = dol_mktime(23, 59, 59, $date_endmonth, $date_endday, $date_endyear);

$pastmonth = null;
$pastmonthyear = null;

if (empty($date_startmonth)) {
	// Period by default on transfer
	$dates = getDefaultDatesForTransfer();
	$date_start = $dates['date_start'];
	$pastmonthyear = $dates['pastmonthyear'];
	$pastmonth = $dates['pastmonth'];
}
if (empty($date_endmonth)) {
	// Period by default on transfer
	$dates = getDefaultDatesForTransfer();
	$date_end = $dates['date_end'];
	$pastmonthyear = $dates['pastmonthyear'];
	$pastmonth = $dates['pastmonth'];
}

if (!GETPOSTISSET('date_startmonth') && (empty($date_start) || empty($date_end))) { // We define date_start and date_end, only if we did not submit the form
	$date_start = dol_get_first_day((int) $pastmonthyear, (int) $pastmonth, false);
	$date_end = dol_get_last_day((int) $pastmonthyear, (int) $pastmonth, false);
}

// AWP of the entity (column pmp of llx_product_perentity) is maintained only when MultiCompany per-entity AWP is enabled
$pmpperentity = (getDolGlobalString('MULTICOMPANY_PRODUCT_SHARING_ENABLED') && getDolGlobalString('MULTICOMPANY_PMP_PER_ENTITY_ENABLED'));

$sql = "SELECT m.rowid as mid, m.datem, m.value as qty, m.price, m.type_mouvement, m.label as movement_label,";
$sql .= " m.inventorycode, m.fk_origin, m.origintype,";
$sql .= " p.rowid as pid, p.ref as product_ref, p.label as product_label, p.pmp, p.cost_price,";
if ($pmpperentity) {
	$sql .= " ppe.pmp as ppe_pmp,";
}
if (!getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED')) {
	$sql .= " p.accountancy_code_buy, p.accountancy_code_buy_intra, p.accountancy_code_buy_export, p.accountancy_code_cogs, p.accountancy_code_cogs_intra, p.accountancy_code_cogs_export, p.accountancy_code_sell,";
} else {
	$sql .= " ppe.accountancy_code_buy, ppe.accountancy_code_buy_intra, ppe.accountancy_code_buy_export, ppe.accountancy_code_cogs, ppe.accountancy_code_cogs_intra, ppe.accountancy_code_cogs_export, ppe.accountancy_code_sell,";
}
$sql .= " e.rowid as warehouse_id, e.ref as warehouse_ref, e.lieu as warehouse_lieu,";
$sql .= " co.code as thirdparty_country_code";
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListSelect', $parameters);
$sql .= $hookmanager->resPrint;
$sql .= " FROM ".$db->prefix()."stock_mouvement as m";
$sql .= " JOIN ".$db->prefix()."product as p ON p.rowid = m.fk_product";
$sql .= " JOIN ".$db->prefix()."entrepot as e ON e.rowid = m.fk_entrepot";
if (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED') || $pmpperentity) {
	$sql .= " LEFT JOIN ".$db->prefix()."product_perentity as ppe ON ppe.fk_product = p.rowid AND ppe.entity = ".((int) $conf->entity);
}
$sql .= " LEFT JOIN ".$db->prefix()."expedition as exp ON (m.origintype = 'shipping' AND m.fk_origin = exp.rowid)";
$sql .= " LEFT JOIN ".$db->prefix()."facture as fac ON (m.origintype = 'facture' AND m.fk_origin = fac.rowid)";
$sql .= " LEFT JOIN ".$db->prefix()."commande as cmd ON (m.origintype = 'commande' AND m.fk_origin = cmd.rowid)";
$sql .= " LEFT JOIN ".$db->prefix()."societe as soc ON soc.rowid = COALESCE(exp.fk_soc, fac.fk_soc, cmd.fk_soc)";
$sql .= " LEFT JOIN ".$db->prefix()."c_country as co ON co.rowid = soc.fk_pays";
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListFrom', $parameters);
$sql .= $hookmanager->resPrint;
$sql .= " WHERE m.value <> 0";
$sql .= " AND e.entity IN (".getEntity('stock', 0).")";
// Exclude supplier receptions, purchase orders, supplier invoices/credit notes (recorded in Purchases Journal), and internal stock transfers
$sql .= " AND (m.origintype IS NULL OR m.origintype NOT IN ('reception', 'order_supplier', 'invoice_supplier', 'StockTransfer@product/stock/stocktransfer'))";
if ($date_start && $date_end) {
	$sql .= " AND m.datem >= '".$db->idate($date_start)."' AND m.datem <= '".$db->idate($date_end)."'";
}
// Define begin binding date
if (getDolGlobalInt('ACCOUNTING_DATE_START_BINDING')) {
	$sql .= " AND m.datem >= '".$db->idate(getDolGlobalInt('ACCOUNTING_DATE_START_BINDING'))."'";
}
// Movement direction filter
if ($search_type_movement == 'decrease') {
	$sql .= " AND m.value < 0";
} elseif ($search_type_movement == 'increase') {
	$sql .= " AND m.value > 0";
}
// Already in bookkeeping or not
if ($in_bookkeeping == 'already') {
	$sql .= " AND m.rowid IN (SELECT fk_doc FROM ".$db->prefix()."accounting_bookkeeping as ab WHERE ab.doc_type='stock_mouvement')";
}
if ($in_bookkeeping == 'notyet') {
	$sql .= " AND m.rowid NOT IN (SELECT fk_doc FROM ".$db->prefix()."accounting_bookkeeping as ab WHERE ab.doc_type='stock_mouvement')";
}
$parameters = array();
$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters);
$sql .= $hookmanager->resPrint;
$sql .= " ORDER BY m.datem ASC, m.rowid ASC";

dol_syslog('accountancy/journal/inventoryjournal.php', LOG_DEBUG);
$result = $db->query($sql);
if ($result) {
	$num = $db->num_rows($result);

	$rawMovements = array();
	$productIds = array();
	$i = 0;
	while ($i < $num) {
		$obj = $db->fetch_object($result);
		if ($obj) {
			$rawMovements[] = $obj;
			$productIds[(int) $obj->pid] = (int) $obj->pid;
		}
		$i++;
	}
	$db->free($result);

	// Replay chronological stock history once in batch to compute historical WAC (PMP) at each movement date and detect matched warehouse transfers
	$historicalPmpByMovement = array();
	$internalTransferKeys = array();
	if (!empty($productIds)) {
		$stockUpdateAwpOnNull = getDolGlobalString('STOCK_UPDATE_AWP_EVEN_WHEN_ENTRY_PRICE_IS_NULL');
		$runningQty = array();
		$runningPmp = array();
		$transferStats = array();

		$sqlHistory = "SELECT m.rowid as mid, m.fk_product, m.fk_entrepot, m.value as qty, m.price, m.type_mouvement, m.inventorycode, m.origintype";
		$sqlHistory .= " FROM ".$db->prefix()."stock_mouvement as m";
		$sqlHistory .= " JOIN ".$db->prefix()."entrepot as e ON e.rowid = m.fk_entrepot";
		$sqlHistory .= " WHERE m.fk_product IN (".$db->sanitize(implode(',', $productIds)).")";
		$sqlHistory .= " AND e.entity IN (".getEntity('stock', 0).")";
		if ($date_end) {
			$sqlHistory .= " AND m.datem <= '".$db->idate($date_end)."'";
		}
		$sqlHistory .= " ORDER BY m.fk_product ASC, m.datem ASC, m.rowid ASC";

		dol_syslog('accountancy/journal/inventoryjournal.php history replay', LOG_DEBUG);
		$resqlHistory = $db->query($sqlHistory);
		if ($resqlHistory) {
			$numHistory = $db->num_rows($resqlHistory);
			$j = 0;
			while ($j < $numHistory) {
				$hObj = $db->fetch_object($resqlHistory);
				if ($hObj) {
					$hMid = (int) $hObj->mid;
					$hPid = (int) $hObj->fk_product;
					$hQty = (float) $hObj->qty;
					$hPrice = (float) $hObj->price;
					$hType = (int) $hObj->type_mouvement;
					$hOriginType = (string) $hObj->origintype;

					if (!isset($runningQty[$hPid])) {
						$runningQty[$hPid] = 0.0;
						$runningPmp[$hPid] = 0.0;
					}

					if ($hType == 0 || $hType == 3) {
						if ($hPrice > 0 || ($stockUpdateAwpOnNull && $hPrice == 0 && in_array($hOriginType, array('order_supplier', 'invoice_supplier')))) {
							$oldQtyToUse = ($runningQty[$hPid] >= 0 ? $runningQty[$hPid] : 0.0);
							if ($runningPmp[$hPid] > 0 && ($oldQtyToUse + $hQty) != 0) {
								$newPmp = (float) price2num((($oldQtyToUse * $runningPmp[$hPid]) + ($hQty * $hPrice)) / ($oldQtyToUse + $hQty), 'MU');
							} else {
								$newPmp = $hPrice;
							}
							if ($hQty < 0 && (($oldQtyToUse + $hQty) <= 0 || $newPmp < 0)) {
								$newPmp = $runningPmp[$hPid];
							}
							$runningPmp[$hPid] = $newPmp;
						}
					}

					$runningQty[$hPid] += $hQty;
					$historicalPmpByMovement[$hMid] = $runningPmp[$hPid];

					if (!empty($hObj->inventorycode) && empty($hOriginType)) {
						$tKey = $hPid.'|'.$hObj->inventorycode;
						if (!isset($transferStats[$tKey])) {
							$transferStats[$tKey] = array('count' => 0, 'net' => 0.0, 'warehouses' => array());
						}
						$transferStats[$tKey]['count']++;
						$transferStats[$tKey]['net'] += $hQty;
						$transferStats[$tKey]['warehouses'][(int) $hObj->fk_entrepot] = true;
					}
				}

				$j++;
			}
			$db->free($resqlHistory);
		} else {
			dol_print_error($db);
		}

		foreach ($transferStats as $tKey => $stat) {
			if (count($stat['warehouses']) >= 2 && $stat['count'] >= 2 && abs($stat['net']) < 1e-9) {
				$internalTransferKeys[$tKey] = true;
			}
		}
	}

	// Default accounts fallback
	$default_account_buy = getDolGlobalString('ACCOUNTING_PRODUCT_BUY_ACCOUNT', 'NotDefined');
	if (empty($default_account_buy) || $default_account_buy == '-1') {
		$default_account_buy = 'NotDefined';
	}
	$default_account_cogs = getDolGlobalString('ACCOUNTING_PRODUCT_COGS_ACCOUNT', 'NotDefined');
	if (empty($default_account_cogs) || $default_account_cogs == '-1') {
		$default_account_cogs = 'NotDefined';
	}
	$default_account_cogs_intra = getDolGlobalString('ACCOUNTING_PRODUCT_COGS_INTRA_ACCOUNT');
	if ($default_account_cogs_intra == '-1') {
		$default_account_cogs_intra = '';
	}
	$default_account_cogs_export = getDolGlobalString('ACCOUNTING_PRODUCT_COGS_EXPORT_ACCOUNT');
	if ($default_account_cogs_export == '-1') {
		$default_account_cogs_export = '';
	}
	$isSellerInEEC = isInEEC($mysoc);
	$country_code_in_EEC = getCountriesInEEC();

	foreach ($rawMovements as $obj) {
		$mid = (int) $obj->mid;
		$qty = (float) $obj->qty;

		// Skip matched warehouse-to-warehouse transfer pairs (massstockmove)
		if (!empty($obj->inventorycode) && empty($obj->origintype) && !empty($internalTransferKeys[((int) $obj->pid).'|'.$obj->inventorycode])) {
			continue;
		}

		// Resolve Inventory / Purchase account
		if (!empty($obj->accountancy_code_buy) && $obj->accountancy_code_buy != '-1') {
			$compta_stock = $obj->accountancy_code_buy;
		} else {
			$compta_stock = $default_account_buy;
		}

		// Resolve COGS / Stock variation account based on destination (Domestic / Intra-EEC / Export)
		$thirdpartyCountry = (string) $obj->thirdparty_country_code;
		$isForeign = (!empty($thirdpartyCountry) && !empty($mysoc->country_code) && $thirdpartyCountry != $mysoc->country_code);
		$productCogsDomestic = (!empty($obj->accountancy_code_cogs) && $obj->accountancy_code_cogs != '-1') ? $obj->accountancy_code_cogs : '';
		$productCogsIntra = (!empty($obj->accountancy_code_cogs_intra) && $obj->accountancy_code_cogs_intra != '-1') ? $obj->accountancy_code_cogs_intra : '';
		$productCogsExport = (!empty($obj->accountancy_code_cogs_export) && $obj->accountancy_code_cogs_export != '-1') ? $obj->accountancy_code_cogs_export : '';
		if ($isForeign && $isSellerInEEC && in_array($thirdpartyCountry, $country_code_in_EEC, true)) {
			if (!empty($productCogsIntra)) {
				$compta_cogs = $productCogsIntra;
			} elseif (!empty($default_account_cogs_intra)) {
				$compta_cogs = $default_account_cogs_intra;
			} elseif (!empty($productCogsDomestic)) {
				$compta_cogs = $productCogsDomestic;
			} else {
				$compta_cogs = $default_account_cogs;
			}
		} elseif ($isForeign) {
			if (!empty($productCogsExport)) {
				$compta_cogs = $productCogsExport;
			} elseif (!empty($default_account_cogs_export)) {
				$compta_cogs = $default_account_cogs_export;
			} elseif (!empty($productCogsDomestic)) {
				$compta_cogs = $productCogsDomestic;
			} else {
				$compta_cogs = $default_account_cogs;
			}
		} else {
			$compta_cogs = !empty($productCogsDomestic) ? $productCogsDomestic : $default_account_cogs;
		}

		// Determine unit cost for valuation:
		// Customer-facing movements (shipments, sales, customer returns/reversals) and all stock exits MUST be valued at COST (historical WAC/PMP or cost price), never at selling price.
		$historical_pmp = !empty($historicalPmpByMovement[$mid]) ? (float) $historicalPmpByMovement[$mid] : 0.0;
		$product_pmp = (float) (!empty($obj->ppe_pmp) ? $obj->ppe_pmp : $obj->pmp);
		$effective_pmp = ($historical_pmp > 0 ? $historical_pmp : $product_pmp);
		$product_cost_price = (float) $obj->cost_price;	// There is no cost price per entity (no such column in llx_product_perentity)
		$isCustomerOrigin = in_array((string) $obj->origintype, array('shipping', 'facture', 'commande'));

		$unit_cost = 0.0;
		if ($qty < 0 || $isCustomerOrigin) {
			if ($effective_pmp > 0) {
				$unit_cost = $effective_pmp;
			} elseif ($product_cost_price > 0) {
				$unit_cost = $product_cost_price;
			} elseif ((float) $obj->price > 0 && empty($obj->fk_origin)) {
				$unit_cost = (float) $obj->price;
			}
		} else {
			if ((float) $obj->price > 0) {
				$unit_cost = (float) $obj->price;
			} elseif ($effective_pmp > 0) {
				$unit_cost = $effective_pmp;
			} elseif ($product_cost_price > 0) {
				$unit_cost = $product_cost_price;
			}
		}

		$valuation_amount = (float) price2num(abs($qty) * $unit_cost, 'MT');

		$doc_ref = 'SM'.$mid.'-'.$obj->product_ref;
		if (!empty($obj->inventorycode)) {
			$doc_ref = $obj->inventorycode.'-SM'.$mid;
		}

		$tabmov[$mid] = array(
			'id' => $mid,
			'date' => $db->jdate($obj->datem),
			'qty' => $qty,
			'unit_cost' => $unit_cost,
			'amount' => $valuation_amount,
			'type_mouvement' => (int) $obj->type_mouvement,
			'label' => $obj->movement_label,
			'inventorycode' => $obj->inventorycode,
			'doc_ref' => $doc_ref,
			'fk_origin' => (int) $obj->fk_origin,
			'origintype' => (string) $obj->origintype,
			'fk_product' => (int) $obj->pid,
			'product_ref' => (string) $obj->product_ref,
			'product_label' => (string) $obj->product_label,
			'warehouse_id' => (int) $obj->warehouse_id,
			'warehouse_ref' => (string) $obj->warehouse_ref,
			'compta_stock' => $compta_stock,
			'compta_cogs' => $compta_cogs,
		);

		if ($qty < 0) {
			// Stock decrease (Shipment, Sale, Adjustment out): Debit COGS, Credit Inventory Asset
			$tabdebit[$mid][$compta_cogs] = $valuation_amount;
			$tabcredit[$mid][$compta_stock] = $valuation_amount;
		} else {
			// Stock increase (Customer return, Adjustment in): Debit Inventory Asset, Credit COGS / Stock Variation
			$tabdebit[$mid][$compta_stock] = $valuation_amount;
			$tabcredit[$mid][$compta_cogs] = $valuation_amount;
		}

		if ($compta_stock == 'NotDefined' || $compta_cogs == 'NotDefined') {
			$errorformovement[$mid] = 'accountnotdefined';
		}
	}
} else {
	dol_print_error($db);
}

// Bookkeeping Write
if ($action == 'writebookkeeping' && !$error && $user->hasRight('accounting', 'bind', 'write')) {
	$now = dol_now();
	$error = 0;

	foreach ($tabmov as $key => $val) {
		$errorforline = 0;

		$totalcredit = 0;
		$totaldebit = 0;

		// Skip movements with 0 valuation amount
		if (empty($val['amount'])) {
			continue;
		}

		$db->begin();

		if (!empty($errorformovement[$key]) && $errorformovement[$key] == 'accountnotdefined') {
			$error++;
			$errorforline++;
			setEventMessages($langs->trans('ErrorFieldAccountNotDefinedForLine', $val['doc_ref']), null, 'errors');
		}

		// Record Debit line(s)
		if (!$errorforline) {
			foreach ($tabdebit[$key] as $k => $mt) {
				if ($mt) {
					if (empty($conf->cache['accountingaccountincurrententity'][$k])) {
						$accountingaccount = new AccountingAccount($db);
						$accountingaccount->fetch(0, $k, true);
						$conf->cache['accountingaccountincurrententity'][$k] = $accountingaccount;
					} else {
						$accountingaccount = $conf->cache['accountingaccountincurrententity'][$k];
					}

					$account_label = !empty($accountingaccount->label) ? $accountingaccount->label : $k;

					$bookkeeping = new BookKeeping($db);
					$bookkeeping->doc_date = $val['date'];
					$bookkeeping->doc_date_hour = $val['date'];
					$bookkeeping->doc_ref = $val['doc_ref'];
					$bookkeeping->date_creation = $now;
					$bookkeeping->doc_type = 'stock_mouvement';
					$bookkeeping->fk_doc = (int) $key;
					$bookkeeping->fk_docdet = (int) $val['fk_product'];

					$bookkeeping->subledger_account = '';
					$bookkeeping->subledger_label = '';

					$bookkeeping->numero_compte = $k;
					$bookkeeping->label_compte = $account_label;

					$opLabel = $val['product_ref'].' ('.($val['qty'] > 0 ? '+' : '').$val['qty'].' x '.price($val['unit_cost']).') - '.$val['label'];
					$bookkeeping->label_operation = dol_trunc($opLabel, 128);

					$bookkeeping->montant = $mt;
					$bookkeeping->sens = 'D';
					$bookkeeping->debit = $mt;
					$bookkeeping->credit = 0;
					$bookkeeping->code_journal = $journal;
					$bookkeeping->journal_label = $langs->transnoentities($journal_label);
					$bookkeeping->fk_user_author = $user->id;
					$bookkeeping->entity = $conf->entity;

					$totaldebit += $bookkeeping->debit;
					$totalcredit += $bookkeeping->credit;

					$result = $bookkeeping->create($user);
					if ($result < 0) {
						if ($bookkeeping->error == 'BookkeepingRecordAlreadyExists') {
							$error++;
							$errorforline++;
							$errorformovement[$key] = 'alreadyjournalized';
						} else {
							$error++;
							$errorforline++;
							$errorformovement[$key] = 'other';
							setEventMessages($bookkeeping->error, $bookkeeping->errors, 'errors');
						}
					}
				}
			}
		}

		// Record Credit line(s)
		if (!$errorforline) {
			foreach ($tabcredit[$key] as $k => $mt) {
				if ($mt) {
					if (empty($conf->cache['accountingaccountincurrententity'][$k])) {
						$accountingaccount = new AccountingAccount($db);
						$accountingaccount->fetch(0, $k, true);
						$conf->cache['accountingaccountincurrententity'][$k] = $accountingaccount;
					} else {
						$accountingaccount = $conf->cache['accountingaccountincurrententity'][$k];
					}

					$account_label = !empty($accountingaccount->label) ? $accountingaccount->label : $k;

					$bookkeeping = new BookKeeping($db);
					$bookkeeping->doc_date = $val['date'];
					$bookkeeping->doc_date_hour = $val['date'];
					$bookkeeping->doc_ref = $val['doc_ref'];
					$bookkeeping->date_creation = $now;
					$bookkeeping->doc_type = 'stock_mouvement';
					$bookkeeping->fk_doc = (int) $key;
					$bookkeeping->fk_docdet = (int) $val['fk_product'];

					$bookkeeping->subledger_account = '';
					$bookkeeping->subledger_label = '';

					$bookkeeping->numero_compte = $k;
					$bookkeeping->label_compte = $account_label;

					$opLabel = $val['product_ref'].' ('.($val['qty'] > 0 ? '+' : '').$val['qty'].' x '.price($val['unit_cost']).') - '.$val['label'];
					$bookkeeping->label_operation = dol_trunc($opLabel, 128);

					$bookkeeping->montant = $mt;
					$bookkeeping->sens = 'C';
					$bookkeeping->debit = 0;
					$bookkeeping->credit = $mt;
					$bookkeeping->code_journal = $journal;
					$bookkeeping->journal_label = $langs->transnoentities($journal_label);
					$bookkeeping->fk_user_author = $user->id;
					$bookkeeping->entity = $conf->entity;

					$totaldebit += $bookkeeping->debit;
					$totalcredit += $bookkeeping->credit;

					$result = $bookkeeping->create($user);
					if ($result < 0) {
						if ($bookkeeping->error == 'BookkeepingRecordAlreadyExists') {
							$error++;
							$errorforline++;
							$errorformovement[$key] = 'alreadyjournalized';
						} else {
							$error++;
							$errorforline++;
							$errorformovement[$key] = 'other';
							setEventMessages($bookkeeping->error, $bookkeeping->errors, 'errors');
						}
					}
				}
			}
		}

		// Protection against unbalanced entries
		if (!$errorforline && (price2num($totaldebit, 'MT') != price2num($totalcredit, 'MT'))) {
			$error++;
			$errorforline++;
			$errorformovement[$key] = 'amountsnotbalanced';
			setEventMessages('We tried to insert a non balanced transaction in book for '.$val['doc_ref'].'. Canceled.', null, 'errors');
		}

		if (!$errorforline) {
			$db->commit();
		} else {
			$db->rollback();

			if ($error >= 10) {
				$langs->load('errors');
				setEventMessages($langs->trans("ErrorTooManyErrorsProcessStopped"), null, 'errors');
				break;
			}
		}
	}

	if (empty($error) && count($tabmov) > 0) {
		setEventMessages($langs->trans("GeneralLedgerIsWritten"), null, 'mesgs');
	} elseif (count($tabmov) == $error) {
		setEventMessages($langs->trans("NoNewRecordSaved"), null, 'warnings');
	} else {
		setEventMessages($langs->trans("GeneralLedgerSomeRecordWasNotRecorded"), null, 'warnings');
	}

	$action = '';

	// Reload data after redirect
	if (count($tabmov) != $error) {
		$param = 'id_journal='.$id_journal;
		$param .= '&date_startday='.$date_startday;
		$param .= '&date_startmonth='.$date_startmonth;
		$param .= '&date_startyear='.$date_startyear;
		$param .= '&date_endday='.$date_endday;
		$param .= '&date_endmonth='.$date_endmonth;
		$param .= '&date_endyear='.$date_endyear;
		$param .= '&in_bookkeeping='.$in_bookkeeping;
		$param .= '&search_type_movement='.$search_type_movement;

		header("Location: ".$_SERVER['PHP_SELF'].($param ? '?'.$param : ''));
		exit;
	}
}


/*
 * View
 */

$form = new Form($db);

// Export CSV
if ($action == 'exportcsv' && !$error) {
	$sep = getDolGlobalString('ACCOUNTING_EXPORT_SEPARATORCSV');

	$filename = 'journal';
	$type_export = 'journal';
	include DOL_DOCUMENT_ROOT.'/accountancy/tpl/export_journal.tpl.php';

	// CSV header line
	print '"'.$langs->transnoentitiesnoconv("Date").'"'.$sep;
	print '"'.$langs->transnoentitiesnoconv("Piece").'"'.$sep;
	print '"'.$langs->transnoentitiesnoconv("AccountAccounting").'"'.$sep;
	print '"'.$langs->transnoentitiesnoconv("LabelOperation").'"'.$sep;
	print '"'.$langs->transnoentitiesnoconv("AccountingDebit").'"'.$sep;
	print '"'.$langs->transnoentitiesnoconv("AccountingCredit").'"'.$sep;
	print "\n";

	foreach ($tabmov as $key => $val) {
		if (empty($val['amount'])) {
			continue;
		}
		$date = dol_print_date($val['date'], 'day');
		$opLabel = $val['product_ref'].' ('.($val['qty'] > 0 ? '+' : '').$val['qty'].' x '.price($val['unit_cost']).') - '.$val['label'];

		// Debit
		foreach ($tabdebit[$key] as $k => $mt) {
			if ($mt) {
				print '"'.$date.'"'.$sep;
				print '"'.$val['doc_ref'].'"'.$sep;
				print '"'.length_accountg(html_entity_decode($k)).'"'.$sep;
				print '"'.csvClean($opLabel).'"'.$sep;
				print '"'.price($mt).'"'.$sep;
				print '""';
				print "\n";
			}
		}

		// Credit
		foreach ($tabcredit[$key] as $k => $mt) {
			if ($mt) {
				print '"'.$date.'"'.$sep;
				print '"'.$val['doc_ref'].'"'.$sep;
				print '"'.length_accountg(html_entity_decode($k)).'"'.$sep;
				print '"'.csvClean($opLabel).'"'.$sep;
				print '""'.$sep;
				print '"'.price($mt).'"';
				print "\n";
			}
		}
	}
}

if (empty($action) || $action == 'view') {
	$title = $langs->trans("GenerationOfAccountingEntries").' - '.$accountingjournalstatic->getNomUrl(0, 2, 1, '', 1);
	$help_url = 'EN:Module_Double_Entry_Accounting|FR:Module_Comptabilit&eacute;_en_Partie_Double#G&eacute;n&eacute;ration_des_&eacute;critures_en_comptabilit&eacute;';
	llxHeader('', dol_string_nohtmltag($title), $help_url, '', 0, 0, '', '', '', 'mod-accountancy accountancy-generation page-inventoryjournal');

	$nom = $title;
	$nomlink = '';
	$periodlink = '';
	$exportlink = '';
	$builddate = dol_now();
	$description = $langs->trans("DescInventoryJournal").'<br>';

	$listofchoices = array(
		'notyet' => $langs->trans("NotYetInGeneralLedger"),
		'already' => $langs->trans("AlreadyInGeneralLedger")
	);
	$array_movement = array(
		'all' => $langs->trans("AllStockMovements"),
		'decrease' => $langs->trans("StockDecreasesOnly"),
		'increase' => $langs->trans("StockIncreasesOnly")
	);
	$period = $form->selectDate($date_start ? $date_start : -1, 'date_start', 0, 0, 0, '', 1, 0).' - '.$form->selectDate($date_end ? $date_end : -1, 'date_end', 0, 0, 0, '', 1, 0);
	$period .= ' -  '.$langs->trans("JournalizationInLedgerStatus").' '.$form->selectarray('in_bookkeeping', $listofchoices, $in_bookkeeping, 1);
	$period .= ' -  '.$langs->trans("Movement").' '.$form->selectarray('search_type_movement', $array_movement, $search_type_movement, 0);

	$varlink = 'id_journal='.$id_journal;

	journalHead($nom, $nomlink, $period, $periodlink, $description, $builddate, $exportlink, array('action' => ''), '', $varlink);

	if (!getDolGlobalString('ACCOUNTING_INVENTORY_MODE') || getDolGlobalString('ACCOUNTING_INVENTORY_MODE') == 'none') {
		print '<br><div class="info">'.img_info().' '.$langs->trans("InventoryJournalDisabledHelp", dol_buildpath('/accountancy/admin/index.php?mainmenu=accountancy&leftmenu=accountancy_admin', 1)).'</div>';
	}

	if (getDolGlobalString('ACCOUNTANCY_FISCAL_PERIOD_MODE') != 'blockedonclosed') {
		$sql = "SELECT COUNT(rowid) as nb FROM ".$db->prefix()."accounting_fiscalyear WHERE entity = ".((int) $conf->entity);
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj->nb == 0) {
				print '<br><div class="warning">'.img_warning().' '.$langs->trans("TheFiscalPeriodIsNotDefined");
				$desc = ' : '.$langs->trans("AccountancyAreaDescFiscalPeriod", 4, '{link}');
				$desc = str_replace('{link}', '<strong>'.$langs->transnoentitiesnoconv("MenuAccountancy").'-'.$langs->transnoentitiesnoconv("Setup")."-".$langs->transnoentitiesnoconv("FiscalPeriod").'</strong>', $desc);
				print $desc;
				print '</div>';
			}
		} else {
			dol_print_error($db);
		}
	}

	print '<br><div class="tabsAction tabsActionNoBottom centerimp">';

	if (getDolGlobalString('ACCOUNTING_ENABLE_EXPORT_DRAFT_JOURNAL') && $in_bookkeeping == 'notyet') {
		print '<input type="button" class="butAction" name="exportcsv" value="'.$langs->trans("ExportDraftJournal").'" onclick="launch_export();" />';
	}
	if ($in_bookkeeping == 'notyet') {
		print '<input type="button" class="butAction" name="writebookkeeping" value="'.$langs->trans("WriteBookKeeping").'" onclick="writebookkeeping();" />';
	} else {
		print '<a href="#" class="butActionRefused classfortooltip" name="writebookkeeping">'.$langs->trans("WriteBookKeeping").'</a>';
	}
	print '</div>';

	print '
	<script type="text/javascript">
		function launch_export() {
			$("div.fiche form input[name=\"action\"]").val("exportcsv");
			$("div.fiche form input[type=\"submit\"]").click();
			$("div.fiche form input[name=\"action\"]").val("");
		}
		function writebookkeeping() {
			console.log("click on writebookkeeping");
			$("div.fiche form input[name=\"action\"]").val("writebookkeeping");
			$("div.fiche form input[type=\"submit\"]").click();
			$("div.fiche form input[name=\"action\"]").val("");
		}
	</script>';

	/*
	 * Show result array
	 */
	print '<br>';

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans("Date").'</td>';
	print '<td>'.$langs->trans("Piece").' ('.$langs->trans("StockMovement").')</td>';
	print '<td>'.$langs->trans("Product").' / '.$langs->trans("Warehouse").'</td>';
	print '<td>'.$langs->trans("AccountAccounting").'</td>';
	print '<td>'.$langs->trans("LabelOperation").'</td>';
	print '<td class="right">'.$langs->trans("AccountingDebit").'</td>';
	print '<td class="right">'.$langs->trans("AccountingCredit").'</td>';
	print "</tr>\n";

	$i = 0;

	$mouvementstockstatic = new MouvementStock($db);
	$productstatic = new Product($db);
	$warehousestatic = new Entrepot($db);

	foreach ($tabmov as $key => $val) {
		$date = dol_print_date($val['date'], 'day');

		$mouvementstockstatic->id = (int) $val['id'];
		$mouvementstockstatic->qty = (float) $val['qty'];
		$mouvementstockstatic->type = (int) $val['type_mouvement'];

		$productstatic->id = (int) $val['fk_product'];
		$productstatic->ref = $val['product_ref'];
		$productstatic->label = $val['product_label'];

		$warehousestatic->id = (int) $val['warehouse_id'];
		$warehousestatic->ref = $val['warehouse_ref'];
		$warehousestatic->label = $val['warehouse_ref'];

		$originLink = '';
		if (!empty($val['fk_origin']) && !empty($val['origintype'])) {
			$originCacheKey = $val['origintype'].'_'.((int) $val['fk_origin']);
			if (!isset($conf->cache['stock_mouvement_origin'][$originCacheKey])) {
				$conf->cache['stock_mouvement_origin'][$originCacheKey] = $mouvementstockstatic->get_origin($val['fk_origin'], $val['origintype']);
			}
			$originLink = $conf->cache['stock_mouvement_origin'][$originCacheKey];
		}

		$pieceHtml = $mouvementstockstatic->getNomUrl(1, 'movements').' '.$mouvementstockstatic->getTypeMovement(0);
		if (!empty($originLink)) {
			$pieceHtml .= ' - '.$originLink;
		}
		$productWarehouseHtml = $productstatic->getNomUrl(1).' <span class="opacitymedium">('.$warehousestatic->getNomUrl(1).')</span>';
		$opLabel = dolPrintHTML($val['product_ref']).' ('.($val['qty'] > 0 ? '+' : '').$val['qty'].' &times; '.price($val['unit_cost']).') - '.dolPrintHTML($val['label']);

		// Debit line
		foreach ($tabdebit[$key] as $k => $mt) {
			if (empty($conf->cache['accountingaccountincurrententity'][$k])) {
				$accountingaccount = new AccountingAccount($db);
				$accountingaccount->fetch(0, $k, true);
				$conf->cache['accountingaccountincurrententity'][$k] = $accountingaccount;
			} else {
				$accountingaccount = $conf->cache['accountingaccountincurrententity'][$k];
			}

			print '<tr class="oddeven">';
			print '<td>'.$date.'</td>';
			print '<td>'.$pieceHtml.'</td>';
			print '<td>'.$productWarehouseHtml.'</td>';
			print '<td>';
			$accountoshow = length_accountg($k);
			if (empty($accountoshow) || $accountoshow == 'NotDefined') {
				print '<span class="error">'.($val['qty'] < 0 ? $langs->trans("CogsAccountNotDefined") : $langs->trans("StockAccountNotDefined")).'</span>';
			} else {
				print $accountoshow.(!empty($accountingaccount->label) ? ' - <span class="opacitymedium">'.dolPrintHTML($accountingaccount->label).'</span>' : '');
			}
			print '</td>';
			print '<td>'.$opLabel.'</td>';
			print '<td class="right nowraponall amount">'.price($mt).'</td>';
			print '<td class="right nowraponall amount"></td>';
			print '</tr>';

			$i++;
		}

		// Credit line
		foreach ($tabcredit[$key] as $k => $mt) {
			if (empty($conf->cache['accountingaccountincurrententity'][$k])) {
				$accountingaccount = new AccountingAccount($db);
				$accountingaccount->fetch(0, $k, true);
				$conf->cache['accountingaccountincurrententity'][$k] = $accountingaccount;
			} else {
				$accountingaccount = $conf->cache['accountingaccountincurrententity'][$k];
			}

			print '<tr class="oddeven">';
			print '<td>'.$date.'</td>';
			print '<td>'.$pieceHtml.'</td>';
			print '<td>'.$productWarehouseHtml.'</td>';
			print '<td>';
			$accountoshow = length_accountg($k);
			if (empty($accountoshow) || $accountoshow == 'NotDefined') {
				print '<span class="error">'.($val['qty'] < 0 ? $langs->trans("StockAccountNotDefined") : $langs->trans("CogsAccountNotDefined")).'</span>';
			} else {
				print $accountoshow.(!empty($accountingaccount->label) ? ' - <span class="opacitymedium">'.dolPrintHTML($accountingaccount->label).'</span>' : '');
			}
			print '</td>';
			print '<td>'.$opLabel.'</td>';
			print '<td class="right nowraponall amount"></td>';
			print '<td class="right nowraponall amount">'.price($mt).'</td>';
			print '</tr>';

			$i++;
		}
	}

	if (!$i) {
		$colspan = 7;
		print '<tr class="oddeven"><td colspan="'.$colspan.'"><span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span></td></tr>';
	}

	print "</table>";
	print '</div>';

	// End of page
	llxFooter();
}

$db->close();
