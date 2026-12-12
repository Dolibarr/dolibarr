<?php
/* Copyright (C) 2014-2017  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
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
 * or see https://www.gnu.org/
 */

/**
 * @var CommonObject $this
 * @var Propal|Contrat|Commande|Facture|Expedition|Delivery|CommandeFournisseur|FactureFournisseur|SupplierProposal|Fichinter $object
 * @var PropaleLigne|ContratLigne|OrderLine|FactureLigne|ExpeditionLigne|DeliveryLine|CommandeFournisseurLigne|SupplierInvoiceLine|SupplierProposalLine|FichinterLigne $line
 * @var Form $form
 * @var Translate $langs
 * @var User $user
 * @var Conf $conf
 * @var int $i
 */

'
@phan-var-force CommonObject $this
@phan-var-force Propal|Contrat|Commande|Facture|Expedition|Delivery|CommandeFournisseur|FactureFournisseur|SupplierProposal|Fichinter $object
@phan-var-force CommonObjectLine|CommonInvoiceLine|CommonOrderLine|ExpeditionLigne|PropaleLigne|FichinterLigne $line
@phan-var-force int $i
';

// Options for subtotal
$sub_options = $line->extraparams["subtotal"] ?? array();

$titleshowuponpdf = !empty($sub_options['titleshowuponpdf']);
$titleshowtotalexludingvatonpdf = !empty($sub_options['titleshowtotalexludingvatonpdf']);
$titleforcepagebreak = !empty($sub_options['titleforcepagebreak']);
$subtotalshowtotalexludingvatonpdf = !empty($sub_options['subtotalshowtotalexludingvatonpdf']);

$line_options = array(
	'titleshowuponpdf' => array('type' => array('title'), 'value' => 'on', 'checked' => $titleshowuponpdf, 'trans_key' => 'ShowUPOnPDF'),
	'titleshowtotalexludingvatonpdf' => array('type' => array('title'), 'value' => 'on', 'checked' => $titleshowtotalexludingvatonpdf, 'trans_key' => 'ShowTotalExludingVATOnPDF'),
	'titleforcepagebreak' => array('type' => array('title'), 'value' => 'on', 'checked' => $titleforcepagebreak, 'trans_key' => 'ForcePageBreak'),
	'subtotalshowtotalexludingvatonpdf' => array('type' => array('subtotal'), 'value' => 'on', 'checked' => $subtotalshowtotalexludingvatonpdf, 'trans_key' => 'ShowTotalExludingVATOnPDF'),
);

// Line type
$line_type = $line->qty > 0 ? 'title' : ($line->qty < 0 ? 'subtotal' : 'text');

print "<!-- BEGIN PHP TEMPLATE subtotal_edit.tpl.php -->\n";

echo '<tr class="oddeven tredited">';

if (getDolGlobalString('MAIN_VIEW_LINE_NUMBER')) {
	echo '<td class="linecolnum center">' . ($i + 1) . '</td>';
}

// Base colspan if there is no module activated to display line correctly
$colspan = 4;

// Handling colspan if margin module is enabled
if (!empty($object->element) && in_array($object->element, array('facture', 'facturerec', 'propal', 'commande')) && isModEnabled('margin') && empty($user->socid)) {
	if ($user->hasRight('margins', 'creer')) {
		$colspan += 1;
	}
	if (getDolGlobalString('DISPLAY_MARGIN_RATES') && $user->hasRight('margins', 'liretous')) {
		$colspan += 1;
	}
	if (getDolGlobalString('DISPLAY_MARK_RATES') && $user->hasRight('margins', 'liretous')) {
		$colspan += 1;
	}
}

// Handling colspan if multicurrency module is enabled
if (isModEnabled('multicurrency') && $object->multicurrency_code != $conf->currency) {
	$colspan += 1;
}

// Handling colspan if MAIN_NO_INPUT_PRICE_WITH_TAX conf is enabled
if (!getDolGlobalInt('MAIN_NO_INPUT_PRICE_WITH_TAX')) {
	$colspan += 1;
}

// Handling colspan if PRODUCT_USE_UNITS conf is enabled
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	$colspan += 1;
}

// Handling colspan if supplier object
if (in_array($object->element, ['supplier_proposal', 'order_supplier', 'invoice_supplier', 'invoice_supplier_rec'])) {
	$colspan += 1;
}

?>

<td class="linecoldesc minwidth250onall">
	<div id="line_<?php echo $line->id; ?>"></div>

	<input type="hidden" name="lineid" value="<?php echo $line->id; ?>">
	<input type="hidden" id="product_type" name="type" value="<?php echo $line->product_type; ?>">
	<input type="hidden" id="special_code" name="special_code" value="<?php echo $line->special_code; ?>">
	<input type="hidden" id="fk_parent_line" name="fk_parent_line" value="<?php echo $line->fk_parent_line; ?>">
	<input type="hidden" name="action" value="update<?php echo $line_type ?>line">

	<?php

	$situationinvoicelinewithparent = 0;
	if ($line->fk_prev_id != null && in_array($object->element, array('facture', 'facturedet'))) {
		/** @var CommonInvoice $object */
		// @phan-suppress-next-line PhanUndeclaredConstantOfClass
		if ($object->type == $object::TYPE_SITUATION) {    // The constant TYPE_SITUATION exists only for object invoice
			// Set constant to disallow editing during a situation cycle
			$situationinvoicelinewithparent = 1;
		}
	}

	// Do not allow editing during a situation cycle
	// but in some situations that is required (update legal information for example)
	if (getDolGlobalString('INVOICE_SITUATION_CAN_FORCE_UPDATE_DESCRIPTION')) {
		$situationinvoicelinewithparent = 0;
	}

	$langs->load('subtotals');


	if (!$situationinvoicelinewithparent) {
		if ($line_type == 'text') {
			print '<textarea name="line_desc" class="marginrightonly" id="line_desc" rows="4" cols="40">';
			print dol_escape_htmltag(GETPOSTISSET('product_desc') ? GETPOST('product_desc', 'restricthtml') : $line->description, 0, 1);
			print '</textarea>';

			$predefinedtexts = $this->getPredefinedTexts();  // @phan-suppress-current-line PhanUndeclaredMethod
			if (!empty($predefinedtexts)) {
				$predefinedtextvalues = array();
				$predefinedtextsmap = array();
				foreach ($predefinedtexts as $rowid => $text) {
					$predefinedtextvalues[$rowid] = $text['label'];
					$predefinedtextsmap[$rowid] = $text['content'];
				}
				print '<script>var subtotalEditPredefinedTextsMap = ' . json_encode($predefinedtextsmap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
				print $form->selectarray('line_predefinedtext', $predefinedtextvalues, '', 1, 0, 0, 'onchange="var v = subtotalEditPredefinedTextsMap[jQuery(this).val()]; if (v !== undefined) { jQuery(\'#line_desc\').val(v); }"', 0, 0, 0, '', 'minwidth100');
			}
			$disabled = 0;
		} else {
			$disabled = 0;
			if (getDolGlobalString("SUBTOTAL_CAN_USE_LONG_TITLE")) {
				print '<textarea name="line_desc" class="marginrightonly width200" rows="3" id="line_desc"';
				if ($line_type == 'subtotal') {
					print ' readonly="readonly"';
					$disabled = 1;
				}
				print '>';
				print dolPrintHTMLForTextArea(GETPOSTISSET('product_desc') ? GETPOST('product_desc', 'restricthtml') : $line->description);
				print '</textarea>';
			} else {
				print '<input type="text" name="line_desc" class="marginrightonly minwidth300 valignmiddle" id="line_desc" value="';
				print dolPrintHTMLForAttribute(GETPOSTISSET('product_desc') ? GETPOST('product_desc', 'restricthtml') : $line->description, 1).'"';
				if ($line_type == 'subtotal') {
					print ' readonly="readonly"';
					$disabled = 1;
				}
				print '>';
			}
			if ($line_type == 'title') {
				$predefinedtitles = $this->getPredefinedTitles();  // @phan-suppress-current-line PhanUndeclaredMethod
				if (!empty($predefinedtitles)) {
					// The visible option label is exactly the title to insert, so read it from the selected
					// option (already escaped by selectarray, decoded by the browser) instead of shipping a map.
					print $form->selectarray('line_predefinedtitle', $predefinedtitles, '', 1, 0, 0, 'onchange="var o = this.options[this.selectedIndex]; if (o.value && o.value != \'-1\') { jQuery(\'#line_desc\').val(o.text); }"', 0, 0, 0, '', 'minwidth100');
				}
			}
		}
		if ($line_type != 'text') {
			$depth_array = $this->getPossibleLevels($langs);  // Suppose CommonSubtotal trait @phan-suppress-current-line PhanUndeclaredMethod
			print '<div class="margintoponly">';
			print $form->selectarray('line_depth', $depth_array, abs($line->qty), 0, 0, 0, '', 0, 0, $disabled, '', 'minwidth75 valignmiddle');
			print '</div>';
		}
		if ($disabled) {
			print '<input type="hidden" name="line_depth" value="' . $line->qty . '">';
		}
		print '<div class="margintoponly">';
		foreach ($line_options as $key => $value) {
			if (in_array($line_type, $value['type'])) {
				if ($line_type == 'title') {
					print '<label for="' . $key . '" class="inline-block valignmiddle marginrightonly nowraponall">';
					print '<input class="valignmiddle marginrightonlyshort" id="' . $key . '" type="checkbox" name="' . $key . '" value="' . $value['value'] . '"';
					print $value['checked'] ? ' checked' : '';
					print '>';
					print '<span class="valignmiddle">' . $langs->trans($value['trans_key']) . '</span>';
					print '</label>';
				}
				if ($line_type == 'subtotal') {
					print '<input style="float: left;margin-top: 9px;" id="' . $key . '" type="hidden" name="' . $key . '" value="' . $value['value'] . '">';
				}
			}
		}
		print '</div></td>';
		print '<td colspan="' . $colspan . '" class="right"></td>';
	} else {
		print '<input type="text" readonly name="line_desc" id="line_desc" value="';
		print dolPrintHTMLForAttribute(GETPOSTISSET('product_desc') ? GETPOST('product_desc', 'restricthtml') : $line->description, 1);
		print '"></td>';
	}
	?>


<td class="center valignmiddle" colspan="4">
	<input type="submit" class="reposition button buttongen button-save" id="savelinebutton marginbottomonly" name="save" value="<?php echo $langs->trans("Save"); ?>"><br>
	<input type="submit" class="reposition button buttongen button-cancel" id="cancellinebutton" name="cancel" value="<?php echo $langs->trans("Cancel"); ?>">
</td>
</tr>

<!-- END PHP TEMPLATE objectline_edit.tpl.php -->
