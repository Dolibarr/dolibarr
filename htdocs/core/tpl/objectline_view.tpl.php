<?php
/* Copyright (C) 2010-2013	Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2010-2011	Laurent Destailleur	<eldy@users.sourceforge.net>
 * Copyright (C) 2012-2013	Christophe Battarel	<christophe.battarel@altairis.fr>
 * Copyright (C) 2012       Cédric Salvador     <csalvador@gpcsolutions.fr>
 * Copyright (C) 2012-2014  Raphaël Doursenaud  <rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2013		Florian Henry		<florian.henry@open-concept.pro>
 * Copyright (C) 2017		Juanjo Menent		<jmenent@2byte.es>
 * Copyright (C) 2022		OpenDSI				<support@open-dsi.fr>
 * Copyright (C) 2024-2026	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Alexandre Spangaro  <alexandre@inovea-conseil.com>
 * Copyright (C) 2024-2025  Frédéric France		<frederic.france@free.fr>
 * Copyright (C) 2025       Lenin Rivas			<lenin.rivas777@gmail.com>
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
 *
 * Need to have the following variables defined:
 * $object (invoice, order, ...)
 * $dateSelector
 * $element     (used to test $user->rights->$element->creer)
 * $permtoedit  (used to replace test $user->rights->$element->creer)
 * $senderissupplier (0 by default, 1 for supplier invoices/orders)
 * $inputalsopricewithtax (0 by default, 1 to also show column with unit price including tax)
 * $outputalsopricetotalwithtax
 * $usemargins (0 to disable all margins columns, 1 to show according to margin setup)
 * $disableedit, $disablemove, $disableremove
 *
 * $text, $description, $line
 */
/**
 * @var Conf $conf
 * @var Form $form
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 *
 * @var CommonObject $object
 * @var CommonObject $this
 * @var CommonObjectLine $line
 * @var ?Product $product_static
 * @var string $action
 * @var int $i
 * @var int<0,1> $forceall
 * @var int $num
 * @var int $senderissupplier
 * @var string $text
 * @var string $description
 * @var Object $objp
 * @var int	$dateSelector
 * @var int	$inputalsopricewithtax
 * @var int	$outputalsopricetotalwithtax
 * @var int $disableremove
 */
// Protection to avoid direct call of template
if (empty($object) || !is_object($object)) {
	print "Error, template page can't be called as URL";
	exit(1);
}

'
@phan-var-force PropaleLigne|ContratLigne|CommonObjectLine|CommonInvoiceLine|CommonOrderLine|ExpeditionLigne|DeliveryLine|FactureFournisseurLigneRec|SupplierInvoiceLine|SupplierProposalLine $line
@phan-var-force CommonObject $this
@phan-var-force Propal|Contrat|Commande|Facture|Expedition|Delivery|CommandeFournisseur|FactureFournisseur|SupplierProposal $object
@phan-var-force 0|1 $forceall
@phan-var-force int $num
@phan-var-force ?Product $product_static
@phan-var-force string $text
@phan-var-force string $description
@phan-var-force Object $objp
@phan-var-force int $i
';

// Handle subtotals line view
if (defined('SUBTOTALS_SPECIAL_CODE') && $line->special_code == SUBTOTALS_SPECIAL_CODE) {
	return require DOL_DOCUMENT_ROOT.'/core/tpl/subtotal_view.tpl.php';
}

global $mysoc, $db;
global $forceall, $senderissupplier, $inputalsopricewithtax, $outputalsopricetotalwithtax;

$usemargins = 0;
if (isModEnabled('margin') && !empty($object->element) && in_array($object->element, array('facture', 'facturerec', 'propal', 'commande'))) {
	$usemargins = 1;
}

if (empty($dateSelector)) {
	$dateSelector = 0;
}
if (empty($forceall)) {
	$forceall = 0;
}
if (empty($senderissupplier)) {
	$senderissupplier = 0;
}
if (empty($inputalsopricewithtax)) {
	$inputalsopricewithtax = 0;
}
if (empty($outputalsopricetotalwithtax)) {
	$outputalsopricetotalwithtax = 0;
}

$situationinvoicelinewithparent = 0;
$situationinvoicelinewithchild = 0;

if (getDolGlobalInt('INVOICE_USE_SITUATION') && in_array($object->element, array('facture', 'facturedet'))) {
	/** @var CommonInvoice $object */
	// @phan-suppress-next-line PhanUndeclaredConstantOfClass

	// Set if invoice line has a parent
	if (isset($line->fk_prev_id)) {
		if ($object->isSituationInvoice()) {	// Method isSituationInvoice() exists only on invoices
			// Set constant to disallow editing during a situation cycle
			$situationinvoicelinewithparent = 1;
		}
	}
	// Set if invoice line has a child
	$sqlcheckchild = "SELECT COUNT(rowid) FROM ".MAIN_DB_PREFIX."facturedet WHERE fk_prev_id = ".((int) $line->id);
	$resqlcheckchild = $db->query($sqlcheckchild);
	if ($resqlcheckchild) {
		$objcheckchild = $db->fetch_object($resqlcheckchild);
		if ($objcheckchild->count > 0) {
			$situationinvoicelinewithchild = 1;
		}
	} else {
		dol_print_error($db);
	}
}


// add html5 elements
$domData  = ' data-element="'.$line->element.'"';
$domData .= ' data-id="'.$line->id.'"';
$domData .= ' data-qty="'.$line->qty.'"';
$domData .= ' data-product_type="'.$line->product_type.'"';

$sign = 1;
if (getDolGlobalString('INVOICE_POSITIVE_CREDIT_NOTE_SCREEN') && in_array($object->element, array('facture', 'invoice_supplier'))) {
	/** @var CommonInvoice $object */
	// @phan-suppress-next-line PhanUndeclaredConstantOfClass
	if ($object->type == $object::TYPE_CREDIT_NOTE) {
		$sign = -1;
	}
}


$coldisplay = 0;
?>
<!-- BEGIN PHP TEMPLATE objectline_view.tpl.php -->
<tr  id="row-<?php print $line->id?>" class="drag drop oddeven" <?php print $domData; ?> >
<?php if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER')) { ?>
	<td class="linecolnum center"><span class="opacitymedium"><?php $coldisplay++; ?><?php print($i + 1); ?></span></td>
<?php } ?>
	<td class="linecoldescription minwidth300imp"><?php $coldisplay++; ?><div id="line_<?php print $line->id; ?>"></div>
<?php


$parameters = ['line' => $line, 'i' => & $i, 'coldisplay' => & $coldisplay];
$reshook = $hookmanager->executeHooks('objectLineView_BeforeProduct', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;

if (($line->info_bits & 2) == 2) {
	print '<a href="'.DOL_URL_ROOT.'/comm/remx.php?id='.$this->socid.'">';
	$txt = '';
	print img_object($langs->trans("ShowReduc"), 'reduc').' ';
	if ($line->description == '(DEPOSIT)') {
		$txt = $langs->trans("Deposit");
	} elseif ($line->description == '(EXCESS RECEIVED)') {
		$txt = $langs->trans("ExcessReceived");
	} elseif ($line->description == '(EXCESS PAID)') {
		$txt = $langs->trans("ExcessPaid");
	}
	//else $txt=$langs->trans("Discount");
	print $txt;
	print '</a>';
	if ($line->description) {
		if ($line->description == '(CREDIT_NOTE)' && $line->fk_remise_except > 0) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
			$discount = new DiscountAbsolute($this->db);
			$discount->fetch($line->fk_remise_except);
			print($txt ? ' - ' : '').$langs->transnoentities("DiscountFromCreditNote", $discount->getNomUrl(0));
		} elseif ($line->description == '(DEPOSIT)' && $line->fk_remise_except > 0) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
			$discount = new DiscountAbsolute($this->db);
			$discount->fetch($line->fk_remise_except);
			print($txt ? ' - ' : '').$langs->transnoentities("DiscountFromDeposit", $discount->getNomUrl(0));
			// Add date of deposit
			if (getDolGlobalString('INVOICE_ADD_DEPOSIT_DATE')) {
				print ' ('.dol_print_date($discount->datec).')';
			}
		} elseif ($line->description == '(EXCESS RECEIVED)' && $objp->fk_remise_except > 0) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
			$discount = new DiscountAbsolute($this->db);
			$discount->fetch($line->fk_remise_except);
			print($txt ? ' - ' : '').$langs->transnoentities("DiscountFromExcessReceived", $discount->getNomUrl(0));
		} elseif ($line->description == '(EXCESS PAID)' && $objp->fk_remise_except > 0) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
			$discount = new DiscountAbsolute($this->db);
			$discount->fetch($line->fk_remise_except);
			print($txt ? ' - ' : '').$langs->transnoentities("DiscountFromExcessPaid", $discount->getNomUrl(0));
		} else {
			print($txt ? ' - ' : '').dol_htmlentitiesbr($line->description);
		}
	}
} else {
	$format = (getDolGlobalInt('MAIN_USE_HOURMIN_IN_DATE_RANGE') ? 'dayhour' : 'day');

	if ($line->fk_product > 0) {
		if (getDolGlobalInt('MAIN_ENABLE_AJAX_TOOLTIP')) {
			print (!empty($line->fk_parent_line) ? img_picto('', 'rightarrow.png') : '') . $text;
			if (!getDolGlobalInt('PRODUIT_DESC_IN_FORM')) {
				print $form->textwithpicto('', $description);
			}
		} else {
			print $form->textwithtooltip($text, $description, 3, 0, '', (string) $i, 0, (!empty($line->fk_parent_line) ? img_picto('', 'rightarrow.png') : ''));
		}
	} else {
		$type = (!empty($line->product_type) ? $line->product_type : $line->fk_product_type);
		if ($type == 1) {
			$text = img_object($langs->trans('Service'), 'service');
		} else {
			$text = img_object($langs->trans('Product'), 'product');
		}

		if (!empty($line->label)) {
			$text .= ' <strong>'.$line->label.'</strong>';
			print $form->textwithtooltip($text, dol_htmlentitiesbr($line->description), 3, 0, '', (string) $i, 0, (!empty($line->fk_parent_line) ? img_picto('', 'rightarrow') : ''));
		} else {
			if (!empty($line->fk_parent_line)) {
				print img_picto('', 'rightarrow.png');
			}
			if (preg_match('/^\(DEPOSIT\)/', $line->description)) {
				$newdesc = preg_replace('/^\(DEPOSIT\)/', $langs->trans("Deposit"), $line->description);
				print $text.' '.dol_htmlentitiesbr($newdesc);
			} else {
				print $text.' '.dol_htmlentitiesbr($line->description);
			}
		}
	}

	// Show date range
	if ($line->element == 'facturedetrec' || $line->element == 'invoice_supplier_det_rec') {
		if ($line->element == 'invoice_supplier_det_rec' && $line->product_type != Product::TYPE_PRODUCT) {
			$line->date_start_fill = $line->date_start;
			$line->date_end_fill = $line->date_end;
		}
		if ($line->date_start_fill || $line->date_end_fill) {
			print '<div class="clearboth nowraponall daterangeofline-facturedetrec">';
		}
		if ($line->date_start_fill) {
			print '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->trans("AutoFillDateFrom")).'">'.$langs->trans('AutoFillDateFromShort').':</span> '.yn($line->date_start_fill);
		}
		if ($line->date_start_fill && $line->date_end_fill) {
			print ' - ';
		}
		if ($line->date_end_fill) {
			print '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->trans("AutoFillDateTo")).'">'.$langs->trans('AutoFillDateToShort').':</span> '.yn($line->date_end_fill);
		}
		if ($line->date_start_fill || $line->date_end_fill) {
			print '</div>';
		}
	} else {
		if ($line->date_start || $line->date_end) {
			print '<div class="clearboth nowraponall opacitymedium daterangeofline">'.get_date_range($line->date_start, $line->date_end, $format).'</div>';
		}

		if (!$line->date_start || !$line->date_end) {
			// show warning under line
			// we need to fetch product associated to line for some test
			if ($object->element == 'propal' || $object->element == 'order' || $object->element == 'facture' || $object->element == 'propal_supplier' || $object->element == 'supplier_proposal' || $object->element == 'commande') {
				$res = $line->fetch_product();
				if ($res  > 0) {
					if ($line->product->isService() && $line->product->isMandatoryPeriod()) {
						print '<div><span class="clearboth nowraponall warning">'.$langs->trans("mandatoryPeriodNeedTobeSet").'</span></div>';
					}
				}
			}
		}

		// If we show the lines in a context to create a recurring sale invoice
		if (basename($_SERVER["PHP_SELF"]) == 'card-rec.php') {
			$default_start_fill = getDolGlobalInt('INVOICEREC_SET_AUTOFILL_DATE_START');
			$default_end_fill = getDolGlobalInt('INVOICEREC_SET_AUTOFILL_DATE_END');
			print '<div class="clearboth nowraponall daterangeofline-facturedetrec">';
			print '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->trans("AutoFillDateFrom")).'">'.$langs->trans('AutoFillDateFromShort').':</span> '.yn($default_start_fill);
			print ' - ';
			print '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->trans("AutoFillDateTo")).'">'.$langs->trans('AutoFillDateToShort').':</span> '.yn($default_end_fill);
			print '</div>';
		}
	}

	// Add description in form
	if ($line->fk_product > 0 && getDolGlobalInt('PRODUIT_DESC_IN_FORM_ACCORDING_TO_DEVICE')) {
		if ($line->element == 'facturedetrec') {
			print (!empty($line->description) && $line->description != $line->product_label) ? (($line->date_start_fill || $line->date_end_fill) ? '' : '<br>').'<br>'.dol_htmlentitiesbr($line->description) : '';
		} else {
			print (!empty($line->description) && $line->description != $line->product_label) ? (($line->date_start || $line->date_end) ? '' : '<br>').'<br>'.dol_htmlentitiesbr($line->description) : '';
		}
	}

	// Reference the customer gives to the line (line of its purchase order)
	if ($line instanceof OrderLine && !empty($line->ref_customer)) {
		print '<br><span class="opacitymedium">'.$langs->trans('RefCustomerLine').':</span> '.dol_escape_htmltag($line->ref_customer);
	}

	$parameters = ['line' => $line, 'i' => & $i, 'coldisplay' => & $coldisplay];
	$reshook = $hookmanager->executeHooks('objectLineView_BeforeProductExtrafield', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	print $hookmanager->resPrint;
	// Line extrafield
	if (!empty($extrafields) && empty($reshook)) {
		$temps = $line->showOptionals($extrafields, 'view', array(), '', '', '1', 'line');
		if (!empty($temps)) {
			print '<div style="padding-top: 10px" id="extrafield_lines_area_'.$line->id.'" name="extrafield_lines_area_'.$line->id.'">';
			print $temps;
			print '</div>';
		}
	}
}

$parameters = ['line' => $line, 'i' => & $i, 'coldisplay' => & $coldisplay];
$reshook = $hookmanager->executeHooks('objectLineView_ProductSupplier', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
print $hookmanager->resPrint;
if (empty($reshook)) {
	if ($user->hasRight('fournisseur', 'lire') && isset($line->fk_fournprice) && $line->fk_fournprice > 0 && !getDolGlobalString('SUPPLIER_HIDE_SUPPLIER_OBJECTLINES')) {
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
		$productfourn = new ProductFournisseur($this->db);
		$productfourn->fetch_product_fournisseur_price($line->fk_fournprice);
		print '<div class="clearboth"></div>';
		print '<span class="opacitymedium">'.$langs->trans('Supplier').' : </span>'.$productfourn->getSocNomUrl(1, 'supplier').' - <span class="opacitymedium">'.$langs->trans('Ref').' : </span>';
		// Supplier ref
		if ($user->hasRight('produit', 'creer') || $user->hasRight('service', 'creer')) { // change required right here
			print $productfourn->getNomUrl();
		} else {
			print $productfourn->ref_supplier;
		}
	}
}

if (isModEnabled('accounting') && !empty($line->fk_code_ventilation) && $line->fk_code_ventilation > 0) {
	$accountingaccount = new AccountingAccount($this->db);
	$accountingaccount->fetch($line->fk_code_ventilation);
	print '<div class="clearboth"></div><br><span class="opacitymedium">'.$langs->trans('AccountingAffectation').' : </span>'.$accountingaccount->getNomUrl(0, 1, 1);
}

print '</td>';

// Vendor price ref
if ($object->element == 'supplier_proposal' || $object->element == 'order_supplier' || $object->element == 'invoice_supplier' || $object->element == 'invoice_supplier_rec') {	// We must have same test in printObjectLines
	print '<td class="linecolrefsupplier">';
	print($line->ref_fourn ? $line->ref_fourn : $line->ref_supplier);
	print '</td>';
}

// Set the text for tooltip.
// The value of maount must be shown with price(..., 0, '', 0, 0) so value will be visible exactly like it is into database.
$tooltiponprice = '';
$tooltiponpricemultiprice = '';
$tooltiponpriceend = '';
$tooltiponpriceendmultiprice = '';
if (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
	$tooltiponprice .= $langs->transcountry("TotalHT", $mysoc->country_code).' = '.price($line->total_ht, 0, '', 0, 0);
	$tooltiponpricemultiprice .= $langs->transcountry("TotalHT", $mysoc->country_code).' = '.price($line->multicurrency_total_ht, 0, '', 0, 0);
	$tooltiponprice .= '<br>'.$langs->transcountry("TotalVAT", ($senderissupplier ? $object->thirdparty->country_code : $mysoc->country_code)).' = '.price($line->total_tva, 0, '', 0, 0);
	$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalVAT", ($senderissupplier ? $object->thirdparty->country_code : $mysoc->country_code)).' = '.price($line->multicurrency_total_tva, 0, '', 0, 0);
	if (is_object($object->thirdparty)) {
		if ($senderissupplier) {
			$seller = $object->thirdparty;
			$buyer = $mysoc;
		} else {
			$seller = $mysoc;
			$buyer = $object->thirdparty;
		}

		if ($mysoc->useLocalTax(1, 1, $mysoc)) {
			if (($seller->country_code == $buyer->country_code) || $line->total_localtax1 || $seller->useLocalTax(1)) {
				$tooltiponprice .= '<br>'.$langs->transcountry("TotalLT1", $seller->country_code).' = '.price($line->total_localtax1, 0, '', 0, 0);
				$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalLT1", $seller->country_code).' = '.price($line->multicurrency_total_localtax1, 0, '', 0, 0);
			} else {
				$tooltiponprice .= '<br>'.$langs->transcountry("TotalLT1", $seller->country_code).' = <span class="opacitymedium">'.$langs->trans($senderissupplier ? "NotUsedForThisVendor" : "NotUsedForThisCustomer").'</span>';
				$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalLT1", $seller->country_code).' = <span class="opacitymedium">'.$langs->trans($senderissupplier ? "NotUsedForThisVendor" : "NotUsedForThisCustomer").'</span>';
			}
		}
		if ($mysoc->useLocalTax(2, 1, $mysoc)) {
			if ((isset($seller->country_code) && isset($buyer->thirdparty->country_code) && $seller->country_code == $buyer->thirdparty->country_code) || $line->total_localtax2 || $seller->useLocalTax(2)) {
				$tooltiponprice .= '<br>'.$langs->transcountry("TotalLT2", $seller->country_code).' = '.price($line->total_localtax2, 0, '', 0, 0);
				$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalLT2", $seller->country_code).' = '.price($line->multicurrency_total_localtax2, 0, '', 0, 0);
			} else {
				$tooltiponprice .= '<br>'.$langs->transcountry("TotalLT2", $seller->country_code).' = <span class="opacitymedium">'.$langs->trans($senderissupplier ? "NotUsedForThisVendor" : "NotUsedForThisCustomer").'</span>';
				$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalLT2", $seller->country_code).' = <span class="opacitymedium">'.$langs->trans($senderissupplier ? "NotUsedForThisVendor" : "NotUsedForThisCustomer").'</span>';
			}
		}
	}
	$tooltiponprice .= '<br>'.$langs->transcountry("TotalTTC", $mysoc->country_code).' = '.price($line->total_ttc, 0, '', 0, 0);
	$tooltiponpricemultiprice .= '<br>'.$langs->transcountry("TotalTTC", $mysoc->country_code).' = '.price($line->multicurrency_total_ttc, 0, '', 0, 0);

	if (!empty($line->special_code) || $line->product_type == 9) {
		$tooltiponprice .= '<br>';
		$tooltiponpricemultiprice .= '<br>';
		if (!empty($line->special_code)) {
			$tooltiponprice .= '<br>'.$langs->trans("SpecialLine").' : '.getLabelSpecialCode($line->special_code);
			$tooltiponpricemultiprice .= '<br>'.$langs->trans("SpecialLine").' : '.getLabelSpecialCode($line->special_code);
		}
		if ($line->product_type == 9) {
			$tooltiponprice .= '<br>'.$langs->trans("SpecialLine").' : '.$langs->trans("GroupingLine");
			$tooltiponpricemultiprice .= '<br>'.$langs->trans("SpecialLine").' : '.$langs->trans("GroupingLine");
		}
	}

	$tooltiponprice = '<span class="classfortooltip" title="'.dol_escape_htmltag($tooltiponprice).'">';
	$tooltiponpricemultiprice = '<span class="classfortooltip" title="'.dol_escape_htmltag($tooltiponpricemultiprice).'">';

	$tooltiponpriceend = '</span>';
	$tooltiponpriceendmultiprice = '</span>';
}

// VAT Rate
print '<td class="linecolvat nowrap right">';
$coldisplay++;
$positiverates = '';
if (price2num($line->tva_tx)) {
	$positiverates .= ($positiverates ? '/' : '').price2num($line->tva_tx);
}
if (price2num($line->localtax1_tx)) {
	$positiverates .= ($positiverates ? '/' : '').price2num($line->localtax1_tx);
}
if (price2num($line->localtax2_tx)) {
	$positiverates .= ($positiverates ? '/' : '').price2num($line->localtax2_tx);
}
if (empty($positiverates)) {
	$positiverates = '0';
}
print $tooltiponprice;
print vatrate($positiverates.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : ''), true, $line->info_bits);
print $tooltiponpriceend;
print '</td>';
?>

<td class="linecoluht nowraponall right">
	<?php
	$coldisplay++;
	if (empty($line->fk_remise_except)) {
		print price($sign * $line->subprice);
	} else {
		print '<!-- '.price($sign * $line->subprice).' -->';
	}
	?>
</td>

<?php
if (!empty($inputalsopricewithtax) && !getDolGlobalInt('MAIN_NO_INPUT_PRICE_WITH_TAX')) { ?>
	<td class="linecoluttc nowraponall right"><?php $coldisplay++; ?><?php
	$upinctax = isset($line->subprice_ttc) ? $line->subprice_ttc : null;
	if (!$upinctax && $line->total_ttc && $line->qty) {		// The unit price including tax was not saved, so we try to guess it
		// Note that unit price is always for 100% of line, it is not prorata of situation percent, when total_ttc is.
		$upinctax = price2num($line->total_ttc * ($line->situation_percent ? 100 / abs((float) $line->situation_percent) : 1) / (float) $line->qty, 'MU');
	}
	if (!$upinctax) {
		$upinctax = price2num($line->subprice * (1 + ((($line->info_bits & 1) ? 0 : (float) $line->tva_tx) / 100)), 'MU'); // one tax
	}
	if (empty($line->fk_remise_except)) {
		print(isset($upinctax) ? price($sign * $upinctax) : price($sign * $line->subprice));
	}	// if upinctax can't be known, we show subprice excl ta
	?>
	</td>
<?php }

// Multicurrency unit price excluding tax - HT
if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency) { ?>
	<td class="linecoluht_currency nowraponall right">
	<?php $coldisplay++;
	if (empty($line->fk_remise_except)) {
		print price($sign * $line->multicurrency_subprice);
	} else {
		// Credit line (deposit, credit note, discount): show its value in the invoice currency. Its company-currency unit
		// price stays hidden like for any credit line, so the rate it was paid at - which may differ from the invoice
		// rate - is shown in a tooltip, to keep the column as narrow as it is today.
		print '<span class="opacitymedium">'.price($sign * $line->multicurrency_subprice).'</span>';
		if (!empty($line->subprice) && !empty($line->multicurrency_subprice)) {
			// The tooltip carries what the cells cannot show for a credit line: its unit price in the company currency,
			// hidden by design, and the rate it was paid at.
			$creditlinetooltip = $langs->trans("PriceUHT").': '.price($sign * $line->subprice, 0, $langs, 1, -1, -1, $conf->currency);
			$creditlinetooltip .= '<br>'.$langs->trans("Rate").': '.price2num(abs((float) $line->multicurrency_subprice / (float) $line->subprice), 'CR').' '.$this->multicurrency_code.'/'.$conf->currency;
			print ' '.$form->textwithpicto('', $creditlinetooltip, 1, 'help', '', 1);
		}
	}
	?>
	</td>
<?php }

// Multicurrency unit price including tax - TTC
if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency && !empty($inputalsopricewithtax) && !getDolGlobalInt('MAIN_NO_INPUT_PRICE_WITH_TAX')) { ?>
	<td class="linecoluttc_currency nowraponall right"><?php $coldisplay++; ?><?php
	$multicurrency_upinctax = isset($line->multicurrency_subprice_ttc) ? $line->multicurrency_subprice_ttc : null;
	if (!$multicurrency_upinctax && empty((float) $line->localtax1_tx) && empty((float) $line->localtax2_tx) && !empty((float) $line->multicurrency_subprice)) {
		// With only VAT, the unit price excl. tax gives an exact value, not rounded to the precision of totals like an estimate from total_ttc
		$multicurrency_upinctax = price2num($line->multicurrency_subprice * (1 + ((($line->info_bits & 1) ? 0 : (float) $line->tva_tx) / 100)), 'MU');
	}
	if (!$multicurrency_upinctax && $line->multicurrency_total_ttc && $line->qty) {
		$multicurrency_upinctax = price2num($line->multicurrency_total_ttc / (float) $line->qty, 'MU');
	}
	if (!$multicurrency_upinctax) {
		$multicurrency_upinctax = price2num($line->multicurrency_subprice * (1 + ($line->tva_tx / 100)), 'MU'); // one tax
	}
	if (empty($line->fk_remise_except)) {
		print(isset($multicurrency_upinctax) ? price($sign * $multicurrency_upinctax) : price($sign * $line->multicurrency_subprice));		// if upinctax can't be known, we show subprice excl ta
	} else {
		// Credit line: its value in the invoice currency, tax included (see the excl. tax cell for the rate it was paid at)
		print '<span class="opacitymedium">'.(isset($multicurrency_upinctax) ? price($sign * $multicurrency_upinctax) : price($sign * $line->multicurrency_subprice)).'</span>';
	}
	?></td>
<?php } ?>
	<td class="linecolqty nowraponall right"><?php $coldisplay++; ?>
<?php
if ((($line->info_bits & 2) != 2) && $line->special_code != 3) {
	// I comment this because it shows info even when not required
	// for example always visible on invoice but must be visible only if stock module on and stock decrease option is on invoice validation and status is not validated
	// must also not be output for most entities (proposal, intervention, ...)
	//if($line->qty > $line->stock) print img_picto($langs->trans("StockTooLow"),"warning", 'style="vertical-align: bottom;"')." ";
	print price($line->qty, 0, '', 0, 0); // Yes, it is a quantity, not a price, but we just want the formatting role of function price
} else {
	print '&nbsp;';
	print '<!-- '.price($line->qty, 0, '', 0, 0).' -->';	// discount may be aggregation of several lines, so showing qty may lead to misunderstanding, but we put it in comment for information
}
print '</td>';
//Shippable Status
if ($object->element == 'commande' && isModEnabled('stock') && isModEnabled('shipping') && !getDolGlobalString('ORDER_DISABLE_SHIPPABLE_ICON_ON_CARD') && ($object->status > 0 && $object->status < 3)) {
	$coldisplay++;
	print '<td class="linecolstock center nowraponall">';

	if ($line->fk_product > 0 && $line->product_type == 0) {
		static $productstatcache = array();

		if (empty($productstatcache[$line->fk_product])) {
			$prod = new Product($this->db);
			$prod->fetch($line->fk_product);
			$prod->load_stock('nobatch,warehouseopen'); // Virtual stock is loaded too
			$productstatcache[$line->fk_product]['stockreel'] = $prod->stock_reel;
			$productstatcache[$line->fk_product]['stockvirtual'] = $prod->stock_theorique;
		}
		$stock = $productstatcache[$line->fk_product]['stockreel'];
		$stockvirtual = $productstatcache[$line->fk_product]['stockvirtual'];
		$reliquat = $line->qty;
		if (!empty($object->expeditions[$line->id])) {
			$reliquat -= $object->expeditions[$line->id];
		}
		if ($reliquat > 0) {
			if ($stock >= $reliquat) {
				print img_picto($langs->trans("Stock").': '.$stock, 'dolly', '', 0, 0, 0, '', 'green');
			} else {
				print img_picto($langs->trans("Stock").': '.$stock, 'dolly', '', 0, 0, 0, '', 'error');
			}
			// The real and the virtual stock quantities next to the icon: already computed, shown at no cost
			$langs->load("stocks");
			$tooltip = $langs->trans("Stock").': '.$stock.' - '.$langs->trans("VirtualStock").': '.$stockvirtual;
			print ' <span class="small nowraponall" title="'.dol_escape_htmltag($tooltip).'">';
			print '<span class="'.($stock >= $reliquat ? 'ok' : 'error').'">'.price2num($stock, 'MS').'</span>';
			print ' <span class="opacitymedium">/</span> ';
			print '<span class="'.($stockvirtual >= $reliquat ? 'ok' : 'error').'">'.price2num($stockvirtual, 'MS').'</span>';
			print '</span>';
		} else {
			print img_picto($langs->trans("Shipped"), 'statut5');
		}
	} else {
		print '&nbsp;';
	}
	print '</td>';
}
// Received / to receive on a supplier order being or already received (received completely too, so a quantity
// received over the ordered one stays visible): quantities of the validated or closed receptions (and of the
// dispatches without reception), drafts shown apart. One query per order, cached for the other lines.
if ($object->element == 'order_supplier' && isModEnabled('stock') && in_array((int) $object->status, array(CommandeFournisseur::STATUS_ORDERSENT, CommandeFournisseur::STATUS_RECEIVED_PARTIALLY, CommandeFournisseur::STATUS_RECEIVED_COMPLETELY))) {
	$coldisplay++;
	print '<td class="linecolreceived right nowraponall">';
	if ($line->fk_product > 0 && $line->product_type == 0 && !($line->info_bits & 2) && $line->qty > 0) {
		static $receivedcache = array();
		if (!isset($receivedcache[$object->id])) {
			$receivedcache[$object->id] = array();
			$sqlreceived = "SELECT rb.fk_elementdet,";
			$sqlreceived .= " SUM(CASE WHEN r.rowid IS NULL OR r.fk_statut > 0 THEN rb.qty ELSE 0 END) as qty_received,";
			$sqlreceived .= " SUM(CASE WHEN r.fk_statut = 0 THEN rb.qty ELSE 0 END) as qty_draft";
			$sqlreceived .= " FROM ".$this->db->prefix()."receptiondet_batch as rb";
			$sqlreceived .= " LEFT JOIN ".$this->db->prefix()."reception as r ON r.rowid = rb.fk_reception";
			$sqlreceived .= " WHERE rb.fk_element = ".((int) $object->id)." AND rb.element_type = 'supplier_order'";
			$sqlreceived .= " GROUP BY rb.fk_elementdet";
			$resqlreceived = $this->db->query($sqlreceived);
			if ($resqlreceived) {
				while ($objreceived = $this->db->fetch_object($resqlreceived)) {
					$receivedcache[$object->id][(int) $objreceived->fk_elementdet] = array('received' => (float) $objreceived->qty_received, 'draft' => (float) $objreceived->qty_draft);
				}
				$this->db->free($resqlreceived);
			}
		}
		$langs->load("sendings");
		$qtyreceived = isset($receivedcache[$object->id][$line->id]) ? $receivedcache[$object->id][$line->id]['received'] : 0;
		$qtydraft = isset($receivedcache[$object->id][$line->id]) ? $receivedcache[$object->id][$line->id]['draft'] : 0;
		$qtytoreceive = $line->qty - $qtyreceived;
		$receivedcompletely = ((int) $object->status == CommandeFournisseur::STATUS_RECEIVED_COMPLETELY);
		if ($receivedcompletely && empty($receivedcache[$object->id])) {
			// Order set received completely without any reception or dispatch recorded (e.g. imported): nothing to say
			print '&nbsp;';
		} else {
			print '<span title="'.dol_escape_htmltag($langs->trans("QtyReceived")).'">'.price2num($qtyreceived, 'MS').'</span>';
			if ($qtytoreceive > 0) {
				// Nothing is expected any more on an order received completely
				if (!$receivedcompletely) {
					print '<br><span class="small warning nowraponall">'.$langs->trans("QtyToReceive").' : '.price2num($qtytoreceive, 'MS').'</span>';
				}
			} elseif ($qtytoreceive < 0) {
				// More received than ordered (a reception line may go over the order line): shown, nothing is blocked
				print '<br><span class="small warning nowraponall">'.$langs->trans("QtyReceivedInExcess", price2num(-$qtytoreceive, 'MS')).'</span>';
			} else {
				print ' '.img_picto($langs->trans("Received"), 'check', 'class="valignmiddle opacitymedium"');
			}
			if ($qtydraft > 0) {
				print '<br><span class="small opacitymedium nowraponall">+'.price2num($qtydraft, 'MS').' ('.$langs->trans("Draft").')</span>';
			}
		}
	} else {
		print '&nbsp;';
	}
	print '</td>';
}
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	print '<td class="linecoluseunit nowrap left">';
	$label = $line->getLabelOfUnit('short', $langs);
	print $label;
	print '</td>';
}
if (!empty($line->remise_percent) && $line->special_code != 3) {
	print '<td class="linecoldiscount right">';
	$coldisplay++;
	include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	print dol_print_reduction((float) $line->remise_percent, $langs);
	print '</td>';
} else {
	print '<td class="linecoldiscount">&nbsp;</td>';
	$coldisplay++;
}

// Fields for situation invoices
// situation_cycle_ref is declared into the Facture class only: @phan-suppress-next-line PhanUndeclaredProperty
if (isset($this->situation_cycle_ref) && $this->situation_cycle_ref) {
	include_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';
	$coldisplay++;
	if (getDolGlobalInt('INVOICE_USE_SITUATION') > 1) {
		$previous_progress = $line->getAllPrevProgress($object->id);
		$current_progress = $previous_progress + (float) $line->situation_percent;
		print '<td  class="nowrap right">'.$line->situation_percent.'%</td>';
		$coldisplay++;
		print '<td class="linecolcycleref nowraponall right">'.$current_progress.'%</td>';
		$coldisplay++;
		$locataxes_array = getLocalTaxesFromRate($line->tva_tx.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : ''), 0, ($senderissupplier ? $mysoc : $object->thirdparty), ($senderissupplier ? $object->thirdparty : $mysoc));
		$tmp = calcul_price_total($line->qty, $line->subprice, $line->remise_percent, $line->tva_tx, -1, -1, 0, 'HT', $line->info_bits, $line->type, ($senderissupplier ? $object->thirdparty : $mysoc), $locataxes_array, 100, $object->multicurrency_tx, $line->multicurrency_subprice);
		print '<td class="linecolcycleref2 right nowraponall">'.price($sign * (float) $tmp[0]).'</td>';
	} else {
		print '<td class="linecolcycleref nowraponall right">'.$line->situation_percent.'%</td>';
		$coldisplay++;
		$locataxes_array = getLocalTaxesFromRate($line->tva_tx.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : ''), 0, ($senderissupplier ? $mysoc : $object->thirdparty), ($senderissupplier ? $object->thirdparty : $mysoc));
		$tmp = calcul_price_total($line->qty, $line->subprice, $line->remise_percent, $line->tva_tx, -1, -1, 0, 'HT', $line->info_bits, $line->type, ($senderissupplier ? $object->thirdparty : $mysoc), $locataxes_array, 100, $object->multicurrency_tx, $line->multicurrency_subprice);
		print '<td class="linecolcycleref2 right nowraponall">'.price($sign * (float) $tmp[0]).'</td>';
	}
}

if ($usemargins && isModEnabled('margin') && empty($user->socid)) {
	if ($user->hasRight('margins', 'creer')) { ?>
		<td class="linecolmargin1 nowrap margininfos right"><?php $coldisplay++; ?><?php print price($line->pa_ht); ?></td>
	<?php }
	if (getDolGlobalString('DISPLAY_MARGIN_RATES') && $user->hasRight('margins', 'liretous')) { ?>
		<td class="linecolmargin2 nowrap margininfos right"><?php $coldisplay++; ?><?php print(($line->pa_ht == 0) ? 'n/a' : price(price2num($line->marge_tx, 'MT')).'%'); ?></td>
	<?php }
	if (getDolGlobalString('DISPLAY_MARK_RATES') && $user->hasRight('margins', 'liretous')) {?>
		<td class="linecolmark1 nowrap margininfos right"><?php $coldisplay++; ?><?php print price(price2num($line->marque_tx, 'MT')).'%'; ?></td>
	<?php }
}

// Price total without tax
if ($line->special_code == 3) {
	$coldisplay++;
	$colspanOptions	= '';
	if (isModEnabled('multicurrency') && $object->multicurrency_code != $conf->currency) {
		$coldisplay++;
		$colspanOptions	= ' colspan="2"';
	}
	print '<td class="linecoloption nowrap right"'.$colspanOptions.'>'.$langs->trans('Option').'</td>';
} else {
	print '<td class="linecolht nowrap right">';
	$coldisplay++;
	print $tooltiponprice;
	print price($sign * $line->total_ht);
	print $tooltiponpriceend;
	print '</td>';
	if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency) {
		print '<td class="linecoltotalht_currency nowrap right">';
		print $tooltiponpricemultiprice;
		print price($sign * $line->multicurrency_total_ht);
		print $tooltiponpriceendmultiprice;
		print '</td>';
		$coldisplay++;
	}
}

// Price inc tax
if ($outputalsopricetotalwithtax) {
	print '<td class="linecolttc nowrap right">'.price($sign * $line->total_ttc).'</td>';
	$coldisplay++;
}

$tmppermtoedit = $this->hasUserPermission($user, 'write');

if ($this->status == 0 && $tmppermtoedit && $action != 'selectlines') {
	// Asset info
	if (isModEnabled('asset') && $object->element == 'invoice_supplier') {
		print '<td class="linecolasset center">';
		$coldisplay++;
		if (
			$product_static !== null
			&&
			(
				!empty($product_static->accountancy_code_buy) ||
				!empty($product_static->accountancy_code_buy_intra) ||
				!empty($product_static->accountancy_code_buy_export)
			)
		) {
			$accountancy_category_asset = getDolGlobalString('ASSET_ACCOUNTANCY_CATEGORY');
			$sanitized_filters = array();
			if (!empty($product_static->accountancy_code_buy)) {
				$sanitized_filters[] = "account_number = '" . $this->db->escape($product_static->accountancy_code_buy) . "'";
			}
			if (!empty($product_static->accountancy_code_buy_intra)) {
				$sanitized_filters[] = "account_number = '" . $this->db->escape($product_static->accountancy_code_buy_intra) . "'";
			}
			if (!empty($product_static->accountancy_code_buy_export)) {
				$sanitized_filters[] = "account_number = '" . $this->db->escape($product_static->accountancy_code_buy_export) . "'";
			}
			$sql = "SELECT COUNT(*) AS found";
			$sql .= " FROM " . MAIN_DB_PREFIX . "accounting_account";
			$sql .= " WHERE pcg_type = '" . $this->db->escape(getDolGlobalString('ASSET_ACCOUNTANCY_CATEGORY')) . "'";
			$sql .= " AND (" . implode(' OR ', $sanitized_filters). ")";
			$resql_asset = $this->db->query($sql);
			if (!$resql_asset) {
				print 'Error SQL: ' . $this->db->lasterror();
			} elseif ($obj = $this->db->fetch_object($resql_asset)) {
				if (!empty($obj->found)) {
					print '<a class="reposition" href="' . DOL_URL_ROOT . '/asset/card.php?action=create&token='.newToken().'&supplier_invoice_id='.$object->id.'">';
					print img_edit_add() . '</a>';
				}
			}
		}
		print '</td>';
	}

	// Edit picto
	print '<td class="linecoledit center">';
	$coldisplay++;
	if (($line->info_bits & 2) == 2 || !empty($disableedit)) {
	} else { ?>
		<a class="editfielda reposition" data-dol-action="editline" href="<?php print $_SERVER["PHP_SELF"].'?id='.$this->id.'&action=editline&token='.newToken().'&lineid='.$line->id; ?>">
		<?php print img_edit().'</a>';
	}
	print '</td>';

	// Delete picto
	print '<td class="linecoldelete center">';
	$coldisplay++;
	if (!$situationinvoicelinewithchild && empty($disableremove)) { // For situation invoice, deletion is not possible if there is a child line.
		print '<a class="reposition" data-dol-action="deleteline" href="'.$_SERVER["PHP_SELF"].'?id='.$this->id.'&action=ask_deleteline&token='.newToken().'&lineid='.$line->id.'">';
		print img_delete();
		print '</a>';
	}
	print '</td>';

	// Move up-down picto
	// situation_counter and situation_cycle_ref are declared into the Facture class only: @phan-suppress-next-line PhanUndeclaredProperty
	if ($num > 1 && $conf->browser->layout != 'phone' && ((property_exists($this, 'situation_counter') && $this->situation_counter == 1) || empty($this->situation_cycle_ref)) && empty($disablemove)) {
		print '<td class="linecolmove tdlineupdown center">';
		$coldisplay++;
		if ($i > 0) { ?>
			<a class="lineupdown" data-dol-action="lineup" href="<?php print $_SERVER["PHP_SELF"].'?id='.$this->id.'&action=up&token='.newToken().'&rowid='.$line->id; ?>">
			<?php print img_up('default', 0, 'imgupforline'); ?>
			</a>
		<?php }
		if ($i < $num - 1) { ?>
			<a class="lineupdown" data-dol-action="linedown" href="<?php print $_SERVER["PHP_SELF"].'?id='.$this->id.'&action=down&token='.newToken().'&rowid='.$line->id; ?>">
			<?php print img_down('default', 0, 'imgdownforline'); ?>
			</a>
		<?php }
		print '</td>';
	} else {
		print '<td '.(($conf->browser->layout != 'phone' && empty($disablemove)) ? ' class="linecolmove tdlineupdown center"' : ' class="linecolmove center"').'></td>';
		$coldisplay++;
	}
} else {
	$colspan = 3;
	if (isModEnabled('asset') && $object->element == 'invoice_supplier') {
		$colspan++;
	}
	print '<td colspan="'.$colspan.'"></td>';
	$coldisplay += $colspan;
}

if ($action == 'selectlines') { ?>
	<td class="linecolcheck center"><input type="checkbox" class="linecheckbox" name="line_checkbox[<?php print $i + 1; ?>]" value="<?php print $line->id; ?>" ></td>
<?php }

print "</tr>\n";

print "<!-- END PHP TEMPLATE objectline_view.tpl.php -->\n";
