<?php
/* Copyright (C) 2010-2013	Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2010-2011	Laurent Destailleur	<eldy@users.sourceforge.net>
 * Copyright (C) 2012-2013	Christophe Battarel	<christophe.battarel@altairis.fr>
 * Copyright (C) 2012       Cédric Salvador     <csalvador@gpcsolutions.fr>
 * Copyright (C) 2012-2014  Raphaël Doursenaud  <rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2013		Florian Henry		<florian.henry@open-concept.pro>
 * Copyright (C) 2017		Juanjo Menent		<jmenent@2byte.es>
 * Copyright (C) 2022		OpenDSI				<support@open-dsi.fr>
 * Copyright (C) 2024-2025  Frédéric France     <frederic.france@free.fr>
 * Copyright (C) 2025       Lenin Rivas			<lenin.rivas777@gmail.com>
 * Copyright (C) 2026		MDW					<mdeweerd@users.noreply.github.com>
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
 * @var CommonObject|Facture $this
 * @var CommonObject $object
 * @var CommonObjectLine $line
 * @var Form $form
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var Conf $conf
 * @var User $user
 *
 * @var int<0,1> $disableedit
 * @var int<0,1> $inputalsopricewithtax (0 by default, 1 to also show column with unit price including tax)
 * @var int<0,1> $outputalsopricetotalwithtax
 * @var int<0,1> $usemargins (0 to disable all margins columns, 1 to show according to margin setup)
 * @var string   $action
 */

// Protection to avoid direct call of template
if (empty($object) || !is_object($object)) {
	print "Error, template page can't be called as URL";
	exit(1);
}

'
@phan-var-force CommonObject|Facture $this
@phan-var-force CommonObject $object
@phan-var-force int<0,1> $disableedit
@phan-var-force int<0,1> $inputalsopricewithtax
@phan-var-force int<0,1> $outputalsopricetotalwithtax
@phan-var-force int<0,1> $usemargins
@phan-var-force string   $action
';

print "<!-- BEGIN PHP TEMPLATE objectline_title.tpl.php -->\n";

// Title line
print "<thead>\n";

print '<tr class="liste_titre nodrag nodrop">';

// Adds a line numbering column
if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER')) {
	print '<th class="linecolnum center">&nbsp;</th>';
}

// Description
print '<th class="linecoldescription">'.$langs->trans('Description');
$constant = get_class($object)."::STATUS_DRAFT";
if (in_array($object->element, array('propal', 'commande', 'facture', 'order_supplier', 'invoice_supplier')) && defined($constant) && $object->status == constant($constant)) {
	if (empty($disableedit) && GETPOST('mode', 'aZ09') != 'servicedateforalllines') {
		print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=servicedateforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickvatforalllines opacitymedium paddingleft cursorpointer"').'</a>';
	}
	if (GETPOST('mode', 'aZ09') == 'servicedateforalllines') {
		print '&nbsp;&nbsp;<div class="classvatforalllines inline-block nowraponall">';
		$hourmin = getDolGlobalInt('MAIN_USE_HOURMIN_IN_DATE_RANGE');
		print '<span class="opacitymedium" title="'.dolPrintHTMLForAttribute($langs->transnoentities('ServiceLimitedDuration')).'">'.$langs->trans('From').'</span> ';
		print $form->selectDate('', 'alldate_start', $hourmin, $hourmin, 1, "updatealllines", 1, 0);
		print ' <span class="opacitymedium" title="'.dolPrintHTMLForAttribute($langs->transnoentities('ServiceLimitedDuration')).'">'.$langs->trans('to').'</span> ';
		print $form->selectDate('', 'alldate_end', $hourmin, $hourmin, 1, "updatealllines", 1, 0);
		print '<input class="inline-block button smallpaddingimp" type="submit" name="submitforalllines" value="'.$langs->trans("Update").'">';
		print '</div>';
	}
}
print '</th>';

// Supplier ref
if ($this->element == 'supplier_proposal' || $this->element == 'order_supplier' || $this->element == 'invoice_supplier' || $this->element == 'invoice_supplier_rec') {
	print '<th class="linecolrefsupplier maxwidth125"><span id="title_fourn_ref">'.$langs->trans("SupplierRef").'</span></th>';
}

// VAT
print '<th class="linecolvat right nowraponall">';
if (getDolGlobalString('FACTURE_LOCAL_TAX1_OPTION') || getDolGlobalString('FACTURE_LOCAL_TAX2_OPTION')) {
	print $langs->trans('Taxes');
} else {
	print $langs->trans('VAT');
}

// @phan-suppress-next-line PhanUndeclaredConstantOfClass
if (in_array($object->element, array('propal', 'commande', 'facture', 'supplier_proposal', 'order_supplier', 'invoice_supplier')) && $object->status == $object::STATUS_DRAFT) {
	global $mysoc;

	if (empty($disableedit) && GETPOST('mode', 'aZ09') != 'vatforalllines') {
		print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=vatforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickvatforalllines opacitymedium paddingleft cursorpointer"').'</a>';
	}
	//print '<script>$(document).ready(function() { $(".clickvatforalllines").click(function() { jQuery(".classvatforalllines").toggle(); }); });</script>';
	if (GETPOST('mode', 'aZ09') == 'vatforalllines') {
		print '<div class="classvatforalllines inline-block nowraponall">';
		$societe_vendeuse = strpos($object->element, 'supplier') === false ? $mysoc : $object->thirdparty;
		$societe_acheteuse = strpos($object->element, 'supplier') === false ? $object->thirdparty : $mysoc;
		$vat_mode = strpos($object->element, 'supplier') === false ? 1 : 2;
		print $form->load_tva('vatforalllines', '', $societe_vendeuse, $societe_acheteuse, 0, 0, '', false, 1, $vat_mode);
		if (in_array($object->element, array('propal', 'commande', 'facture'))) {
			// Amount to keep when the rate changes (see CommonObjectLine::getUnitPriceForRecalc())
			$arrayofrecalcbase = array(
				'AUTO' => $langs->trans('RecalcBaseAsEntered'),
				'HT' => $langs->trans('RecalcBaseLineHT'),
				'TTC' => $langs->trans('RecalcBaseLineTTC'),
				'PRODUCT_HT' => $langs->trans('RecalcBaseProductHT'),
				'PRODUCT_TTC' => $langs->trans('RecalcBaseProductTTC'),
			);
			print ' '.$form->selectarray('recalcbaseforalllines', $arrayofrecalcbase, 'AUTO', 0, 0, 0, 'title="'.dol_escape_htmltag($langs->trans('RecalcBaseHelp')).'"', 0, 0, 0, '', 'maxwidth200 valignmiddle', 0);
			if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES')) {
				$arrayofpricelevel = array();
				$nbpricelevel = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
				for ($i = 1; $i <= $nbpricelevel; $i++) {
					$arrayofpricelevel[$i] = $langs->trans('RecalcBasePriceLevel', $i).(getDolGlobalString('PRODUIT_MULTIPRICES_LABEL'.$i) ? ' - '.$langs->trans(getDolGlobalString('PRODUIT_MULTIPRICES_LABEL'.$i)) : '');
				}
				$defaultpricelevel = (is_object($object->thirdparty) && !empty($object->thirdparty->price_level)) ? (int) $object->thirdparty->price_level : 1;
				print '<span id="pricelevelforalllines_span"> '.$form->selectarray('pricelevelforalllines', $arrayofpricelevel, $defaultpricelevel, 0, 0, 0, '', 0, 0, 0, '', 'maxwidth200 valignmiddle', 0).'</span>';
				if (!empty($conf->use_javascript_ajax)) {
					print '<script>
					$(document).ready(function() {
						function showPriceLevelForAllLines() {
							$("#pricelevelforalllines_span").toggle($("#recalcbaseforalllines").val().indexOf("PRODUCT_") === 0);
						}
						$("#recalcbaseforalllines").on("change", showPriceLevelForAllLines);
						showPriceLevelForAllLines();
					});
					</script>';
				}
			}
		}
		print '<input class="inline-block button smallpaddingimp valignmiddle" type="submit" name="submitforalllines" value="'.$langs->trans("Update").'">';
		print '</div>';
	}
}
print '</th>';

// Price HT / excl tax
print '<th class="linecoluht right nowraponall">'.$langs->trans('PriceUHT').'</th>';

// Price TTC / incl tax
if (!empty($inputalsopricewithtax) && !getDolGlobalInt('MAIN_NO_INPUT_PRICE_WITH_TAX')) {
	print '<th class="linecoluttc right nowraponall">'.$langs->trans('PriceUTTC').'</th>';
}

// Multicurrency HT / excl tax
if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency) {
	print '<th class="linecoluht_currency right" style="width: 80px">'.$langs->trans('PriceUHT');
	print '&nbsp;<span class="opacitymedium">('.$langs->getCurrencySymbol($this->multicurrency_code).')</span></th>';
}

// Multicurrency TTC / incl tax
if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency && !empty($inputalsopricewithtax) && !getDolGlobalInt('MAIN_NO_INPUT_PRICE_WITH_TAX')) {
	print '<th class="linecoluttc_currency right " style="width: 80px">'.$langs->trans('PriceUTTC');
	print '&nbsp;<span class="opacitymedium">('.$langs->getCurrencySymbol($this->multicurrency_code).')<span></th>';
}

// Qty
print '<th class="linecolqty right">'.$langs->trans('Qty').'</th>';

//ShippableStatus
if ($object->element == 'commande' && isModEnabled('stock') && isModEnabled('shipping') && !getDolGlobalString('ORDER_DISABLE_SHIPPABLE_ICON_ON_CARD') && ($object->status > 0 && $object->status < 3)) {
	$langs->load("stocks");
	print '<th class="linecolstock center nowraponall" title="'.dol_escape_htmltag($langs->trans("Stock").' / '.$langs->trans("VirtualStock")).'">'.$langs->trans("ShippableStatus").'</th>';
}

// Unit
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	print '<th class="linecoluseunit left">'.$langs->trans('Unit').'</th>';
}

// Reduction short
print '<th class="linecoldiscount right nowraponall">';
print $langs->trans('ReductionShort');

// @phan-suppress-next-line PhanUndeclaredConstantOfClass
if (in_array($object->element, array('propal', 'commande', 'facture', 'order_supplier', 'invoice_supplier')) && $object->status == $object::STATUS_DRAFT) {
	global $mysoc;

	if (empty($disableedit) && GETPOST('mode', 'aZ09') != 'remiseforalllines') {
		print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=remiseforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickvatforalllines opacitymedium paddingleft cursorpointer"').'</a>';
	}
	//print '<script>$(document).ready(function() { $(".clickremiseforalllines").click(function() { jQuery(".classremiseforalllines").toggle(); }); });</script>';
	if (GETPOST('mode', 'aZ09') == 'remiseforalllines') {
		print '<div class="remiseforalllines inline-block nowraponall">';
		print '<input class="inline-block smallpaddingimp width50 right" name="remiseforalllines" value="" placeholder="%">';
		print '<input class="inline-block button smallpaddingimp" type="submit" name="submitforalllines" value="'.$langs->trans("Update").'">';
		print '</div>';
	}
}
print '</th>';

// Fields for situation invoice
if (property_exists($this, 'situation_cycle_ref') && isset($this->situation_cycle_ref) && $this->situation_cycle_ref) {
	if (getDolGlobalInt('INVOICE_USE_SITUATION') > 1) {
		print '<th class="linecolcycleref2 right" title="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv('SituationInvoiceProgressCurrent')).'">' . $langs->trans('SituationInvoiceProgressCurrentShort') . '</th>';
	}
	print '<th class="linecolcycleref right" title="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv('CumulativeProgression')).'">';
	print $langs->trans('CumulativeProgressionShort');

	// @phan-suppress-next-line PhanUndeclaredConstantOfClass,PhanUndeclaredProperty
	if ($object->element == 'facture' && $object->status == $object::STATUS_DRAFT && $object->type != $object::TYPE_CREDIT_NOTE) {	// No mass update of progress on a credit note
		if (empty($disableedit) && GETPOST('mode', 'aZ09') != 'progressforalllines') {
			print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=progressforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickprogressforalllines opacitymedium paddingleft cursorpointer"').'</a>';
		}
		if (GETPOST('mode', 'aZ09') == 'progressforalllines') {
			print '<div class="progressforalllines inline-block nowraponall">';
			print '<input class="inline-block smallpaddingimp width50 right" name="progressforalllines" value="" placeholder="%">';
			print '<input class="inline-block button smallpaddingimp" type="submit" name="submitforalllines" value="'.$langs->trans("Update").'">';
			print '</div>';
		}
	}
	print '</th>';
	print '<th class="linecolcycleref2 right">'.$form->textwithpicto($langs->trans('TotalHT100Short'), $langs->trans('UnitPriceXQtyLessDiscount')).'</th>';
}

// Purchase price
if ($usemargins && isModEnabled('margin') && empty($user->socid)) {
	if ($user->hasRight('margins', 'creer')) {
		if (getDolGlobalString('MARGIN_TYPE') == "1") {
			print '<th class="linecolmargin1 margininfos right width75">'.$langs->trans('BuyingPrice').'</th>';
		} else {
			print '<th class="linecolmargin1 margininfos right width75">'.$langs->trans('CostPrice').'</th>';
		}
	}

	if (getDolGlobalString('DISPLAY_MARGIN_RATES') && $user->hasRight('margins', 'liretous')) {
		print '<th class="linecolmargin2 margininfos right width75">'.$langs->trans('MarginRate');
		// @phan-suppress-next-line PhanUndeclaredConstantOfClass
		if (in_array($object->element, array('propal', 'commande', 'facture', 'supplier_proposal', 'order_supplier', 'invoice_supplier')) && $object->status == $object::STATUS_DRAFT) {
			print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=marginforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickmarginforalllines opacitymedium paddingleft cursorpointer"').'</a>';
			if (GETPOST('mode', 'aZ09') == 'marginforalllines') {
				print '<div class="classmarginforalllines inline-block nowraponall">';
				print '<input type="number" name="marginforalllines" min="0" max="999.9" value="20.0" step="0.1" class="width50"><label>%</label>';
				print '<input class="inline-block button smallpaddingimp" type="submit" name="submitforallmargins" value="'.$langs->trans("Update").'">';
				print '</div>';
			}
		}
		print '</th>';
	}
	if (getDolGlobalString('DISPLAY_MARK_RATES') && $user->hasRight('margins', 'liretous')) {
		print '<th class="linecolmargin2 margininfos right width75">'.$langs->trans('MarkRate');
		if (in_array($object->element, array('propal', 'commande', 'facture')) && $object->status == get_class($object)::STATUS_DRAFT) {
			print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?mode=markforalllines&id='.$object->id.'">'.img_edit($langs->trans("UpdateForAllLines"), 0, 'class="clickmarkforalllines opacitymedium paddingleft cursorpointer"').'</a>';
			if (GETPOST('mode', 'aZ09') == 'markforalllines') {
				print '<div class="classmarkforalllines inline-block nowraponall">';
				print '<input type="number" name="markforalllines" min="0" max="999.9" value="20.0" step="0.1" class="width50"><label>%</label>';
				print '<input class="inline-block button smallpaddingimp" type="submit" name="submitforallmark" value="'.$langs->trans("Update").'">';
				print '</div>';
			}
		}
		print '</th>';
	}
}

// Total HT
print '<th class="linecolht right">'.$langs->trans('TotalHTShort').'</th>';

// Multicurrency
if (isModEnabled("multicurrency") && $this->multicurrency_code && $this->multicurrency_code != $conf->currency) {
	print '<th class="linecoltotalht_currency right">'.$langs->trans('TotalHTShort');
	print '&nbsp;<span class="opacitymedium">('.$langs->getCurrencySymbol($this->multicurrency_code).')</span></th>';
}

if ($outputalsopricetotalwithtax) {
	print '<th class="linecolttc right" style="width: 80px">'.$langs->trans('TotalTTCShort').'</th>';
}

if (isModEnabled('asset') && $object->element == 'invoice_supplier') {
	print '<th class="linecolasset"></th>';
}

print '<th class="linecoledit"></th>'; // No width to allow autodim

print '<th class="linecoldelete" style="width: 10px"></th>';

print '<th class="linecolmove" style="width: 10px"></th>';

if ($action == 'selectlines') {
	print '<th class="linecolcheckall center">';
	print '<input type="checkbox" class="linecheckboxtoggle" />';
	print '<script>$(document).ready(function() {$(".linecheckboxtoggle").click(function() {var checkBoxes = $(".linecheckbox");checkBoxes.prop("checked", this.checked);})});</script>';
	print '</th>';
}

print "</tr>\n";
print "</thead>\n";

print "<!-- END PHP TEMPLATE objectline_title.tpl.php -->\n";
