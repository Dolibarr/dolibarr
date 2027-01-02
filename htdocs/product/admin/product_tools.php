<?php
/* Copyright (C) 2012	   Regis Houssin       <regis.houssin@inodbox.com>
 * Copyright (C) 2013-2015 Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France             <frederic.france@free.fr>
 * Copyright (C) 2025-2026	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		Jose Martinez		<jose.martinez@pichinov.com>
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
 *  \file       htdocs/product/admin/product_tools.php
 *  \ingroup    product
 *  \brief      Setup page of product module
 */

// TODO We must add a confirmation on button because this will make a mass change
// FIXME Should also change table product_price for price levels

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/product.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */

// Load translation files required by the page
$langs->loadLangs(array('admin', 'products', 'stocks'));

// Security check
if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$oldvatrate = GETPOST('oldvatrate', 'alpha');
$newvatrate = GETPOST('newvatrate', 'alpha');
//$price_base_type=GETPOST('price_base_type');

$hookmanager->initHooks(array('productvatadmin'));

/*
 * Actions
 */

if ($action == 'convert') {
	$error = 0;

	if ($oldvatrate == $newvatrate) {
		$langs->load("errors");
		setEventMessages($langs->trans("ErrorNewValueCantMatchOldValue"), null, 'errors');
		$error++;
	}

	if (!$error) {
		$country_id = $mysoc->country_id; // TODO Allow to choose country into form

		$nbrecordsmodified = 0;

		if (!getDolGlobalInt('VATUPDATE_NO_TRANSACTION')) {
			$db->begin();
		}

		// Clean vat code old. A rate without code is either "20" (code NULL) or "20 ()" (code stored
		// as an empty string): both are kept apart so one can be converted onto the other.
		$vat_src_code_old = '';
		$vat_src_code_old_isempty = false;
		if (preg_match('/\((.*)\)/', $oldvatrate, $reg)) {
			$vat_src_code_old = $reg[1];
			$vat_src_code_old_isempty = ($reg[1] === '');
			$oldvatrateclean = preg_replace('/\s*\(.*\)/', '', $oldvatrate); // Remove code into vatrate.
		} else {
			$oldvatrateclean = $oldvatrate;
		}
		if ($vat_src_code_old) {
			$sqloldvatcode = " AND default_vat_code = '".$db->escape($vat_src_code_old)."'";
		} elseif ($vat_src_code_old_isempty) {
			$sqloldvatcode = " AND default_vat_code = ''";
		} else {
			$sqloldvatcode = " AND default_vat_code IS NULL";
		}

		// Clean vat code new
		$vat_src_code_new = '';
		if (preg_match('/\((.*)\)/', $newvatrate, $reg)) {
			$vat_src_code_new = $reg[1];
			$newvatrateclean = preg_replace('/\s*\(.*\)/', '', $newvatrate); // Remove code into vatrate.
		} else {
			$newvatrateclean = $newvatrate;
		}

		// If country to edit is my country, so we change customer prices
		if ($country_id == $mysoc->country_id) {
			$sql = 'SELECT rowid';
			$sql .= ' FROM '.MAIN_DB_PREFIX.'product';
			$sql .= ' WHERE entity IN ('.getEntity('product').')';
			$sql .= " AND tva_tx = '".$db->escape($oldvatrateclean)."'";
			$sql .= $sqloldvatcode;

			$resql = $db->query($sql);
			if ($resql) {
				$num = $db->num_rows($resql);

				$i = 0;
				while ($i < $num) {
					$obj = $db->fetch_object($resql);

					$objectstatic = new Product($db); // Object init must be into loop to avoid to get value of previous step
					$ret = $objectstatic->fetch($obj->rowid);
					if ($ret > 0) {
						$ret = 0;
						$retm = 0;
						$updatelevel1 = false;

						// Update multiprice
						$listofmulti = array_reverse($objectstatic->multiprices, true); // To finish with level 1
						foreach ($listofmulti as $level => $multiprices) {
							$price_base_type = $objectstatic->multiprices_base_type[$level]; // Get price_base_type of product/service to keep the same for update
							if (empty($price_base_type)) {
								continue; // Discard not defined price levels
							}

							if ($price_base_type == 'TTC') {
								$newprice = price2num($objectstatic->multiprices_ttc[$level], 'MU'); // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
								$newminprice = $objectstatic->multiprices_min_ttc[$level];
							} else {
								$newprice = price2num($objectstatic->multiprices[$level], 'MU'); // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
								$newminprice = $objectstatic->multiprices_min[$level];
							}
							if ($newminprice > $newprice) {
								$newminprice = $newprice;
							}

							$newvat = str_replace('*', '', $newvatrate);
							$localtaxes_type = getLocalTaxesFromRate($newvat, 0, $mysoc, $mysoc);
							$newnpr = $objectstatic->multiprices_recuperableonly[$level];
							$newdefaultvatcode = $vat_src_code_new;
							$newlevel = $level;

							//print "$objectstatic->id $newprice, $price_base_type, $newvat, $newminprice, $newlevel, $newnpr<br>\n";
							$retm = $objectstatic->updatePrice((float) $newprice, $price_base_type, $user, (float) $newvatrateclean, $newminprice, $newlevel, $newnpr, 0, 0, $localtaxes_type, $newdefaultvatcode);
							if ($retm < 0) {
								$error++;
								break;
							}

							if ($newlevel == 1) {
								$updatelevel1 = true;
							}
						}

						// Update single price
						$price_base_type = $objectstatic->price_base_type; // Get price_base_type of product/service to keep the same for update
						if ($price_base_type == 'TTC') {
							$newprice = price2num($objectstatic->price_ttc, 'MU'); // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
							$newminprice = $objectstatic->price_min_ttc;
						} else {
							$newprice = price2num($objectstatic->price, 'MU'); // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
							$newminprice = $objectstatic->price_min;
						}
						if ($newminprice > $newprice) {
							$newminprice = $newprice;
						}
						$newvat = str_replace('*', '', $newvatrate);
						$localtaxes_type = getLocalTaxesFromRate($newvat, 0, $mysoc, $mysoc);
						$newnpr = $objectstatic->tva_npr;
						$newdefaultvatcode = $vat_src_code_new;
						$newlevel = 0;
						if (!empty($price_base_type) && !$updatelevel1) {
							//print "$objectstatic->id $newprice, $price_base_type, $newvat, $newminprice, $newlevel, $newnpr<br>\n";
							$ret = $objectstatic->updatePrice((float) $newprice, $price_base_type, $user, (float) $newvatrateclean, $newminprice, $newlevel, $newnpr, 0, 0, $localtaxes_type, $newdefaultvatcode);
						}

						if ($ret < 0 || $retm < 0) {
							$error++;
						} else {
							$nbrecordsmodified++;
						}
					}
					unset($objectstatic);

					$i++;
				}
			} else {
				dol_print_error($db);
			}

			// Sweep: updatePrice() above only reaches products that have a defined price. Set the target
			// rate and VAT code directly on any product/price row still matching the old value (products
			// without a price, and historical price rows), so the mass change is complete.
			$sweepwhere = " AND tva_tx = '".$db->escape($oldvatrateclean)."'";
			$sweepwhere .= $sqloldvatcode;
			$db->query("UPDATE ".MAIN_DB_PREFIX."product SET tva_tx = '".$db->escape($newvatrateclean)."', default_vat_code = ".($vat_src_code_new ? "'".$db->escape($vat_src_code_new)."'" : "NULL")." WHERE entity IN (".getEntity('product').")".$sweepwhere);
			$db->query("UPDATE ".MAIN_DB_PREFIX."product_price SET tva_tx = '".$db->escape($newvatrateclean)."', default_vat_code = ".($vat_src_code_new ? "'".$db->escape($vat_src_code_new)."'" : "NULL")." WHERE 1 = 1".$sweepwhere);
		}

		$fourn = new Fournisseur($db);

		// Change supplier prices
		$sql = 'SELECT pfp.rowid, pfp.fk_soc, pfp.price as price, pfp.quantity as qty, pfp.fk_availability, pfp.ref_fourn';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'product_fournisseur_price as pfp, '.MAIN_DB_PREFIX.'societe as s';
		$sql .= ' WHERE pfp.fk_soc = s.rowid AND pfp.entity IN ('.getEntity('product').')';
		$sql .= " AND tva_tx = '".$db->escape($oldvatrate)."'";
		$sql .= $sqloldvatcode;
		$sql .= " AND s.fk_pays = ".((int) $country_id);

		$resql = $db->query($sql);
		if ($resql) {
			$num = $db->num_rows($resql);

			$i = 0;
			while ($i < $num) {
				$obj = $db->fetch_object($resql);

				$objectstatic2 = new ProductFournisseur($db); // Object init must be into loop to avoid to get value of previous step
				$ret = $objectstatic2->fetch_product_fournisseur_price($obj->rowid);
				if ($ret > 0) {
					$ret = 0;
					$retm = 0;
					$updatelevel1 = false;

					$price_base_type = 'HT';
					//$price_base_type = $objectstatic2->price_base_type;	// Get price_base_type of product/service to keep the same for update
					//if ($price_base_type == 'TTC')
					//{
					//	$newprice=price2num($objectstatic2->price_ttc,'MU');    // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
					//	$newminprice=$objectstatic2->price_min_ttc;
					//}
					//else
					//{
					$newprice = price2num($obj->price, 'MU'); // Second param must be MU (we want a unit price so 'MU'. If unit price was on 4 decimal, we must keep 4 decimals)
					//$newminprice=$objectstatic2->fourn_price_min;
					//}
					//if ($newminprice > $newprice) $newminprice=$newprice;
					$newvat = str_replace('*', '', $newvatrate);
					$localtaxes_type = getLocalTaxesFromRate($newvat, 0, $mysoc, $mysoc);
					//$newnpr=$objectstatic2->tva_npr;
					$newnpr = 0;
					$newdefaultvatcode = $vat_src_code_new;

					$newpercent = $objectstatic2->fourn_remise_percent;
					$newdeliverydelay = $objectstatic2->delivery_time_days;
					$newsupplierreputation = $objectstatic2->supplier_reputation;

					// When the multicurrency module is on, update_buyprice() always recomputes the base price from
					// the currency price it receives. Passing nothing here means the defaults (price 0, rate 1) are
					// used and the price of every line is rewritten to 0, so the values read by
					// fetch_product_fournisseur_price() above have to be given back. A line recorded before the
					// module was enabled has no currency: it keeps its own price, at rate 1.
					$newmulticurrencyprice = 0;
					$newmulticurrencytx = 1;
					$newmulticurrencycode = '';
					if (isModEnabled("multicurrency")) {
						$newmulticurrencycode = (string) $objectstatic2->fourn_multicurrency_code;
						if (!empty($newmulticurrencycode)) {
							$newmulticurrencyprice = (float) $objectstatic2->fourn_multicurrency_price;
							$newmulticurrencytx = (float) $objectstatic2->fourn_multicurrency_tx;
						} else {
							$newmulticurrencyprice = (float) $newprice;
						}
						if (empty($newmulticurrencytx)) {
							$newmulticurrencytx = 1;
						}
					}

					$newlevel = 0;
					if (!empty($price_base_type) && !$updatelevel1) {
						//print "$objectstatic2->id $newprice, $price_base_type, $newvat, $newminprice, $newlevel, $newnpr<br>\n";
						$fourn->id = $obj->fk_soc;
						$ret = $objectstatic2->update_buyprice($obj->qty, (float) $newprice, $user, $price_base_type, $fourn, $obj->fk_availability, $obj->ref_fourn, (float) $newvat, '', $newpercent, 0, $newnpr, $newdeliverydelay, $newsupplierreputation, $localtaxes_type, $newdefaultvatcode, $newmulticurrencyprice, 'HT', $newmulticurrencytx, $newmulticurrencycode);
					}

					if ($ret < 0 || $retm < 0) {
						$error++;
					} else {
						$nbrecordsmodified++;
					}
				}
				unset($objectstatic2);

				$i++;
			}
		} else {
			dol_print_error($db);
		}


		// add hook for external modules
		$parameters = array('oldvatrate' => $oldvatrate, 'newvatrate' => $newvatrate);
		$reshook = $hookmanager->executeHooks('hookAfterVatUpdate', $parameters);
		if ($reshook < 0) {
			setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
			$error++;
		}

		if (!getDolGlobalInt('VATUPDATE_NO_TRANSACTION')) {
			if (!$error) {
				$db->commit();
			} else {
				$db->rollback();
			}
		}

		// Output result
		if (!$error) {
			if ($nbrecordsmodified > 0) {
				setEventMessages($langs->trans("RecordsModified", $nbrecordsmodified), null, 'mesgs');
			} else {
				setEventMessages($langs->trans("NoRecordFound"), null, 'warnings');
			}
		} else {
			setEventMessages($langs->trans("Error"), null, 'errors');
		}
	}
}

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans('ProductVatMassChange');

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-product page-admin_product_tools');

print load_fiche_titre($title, '', 'title_setup');

print '<div class="info">'.$langs->trans("ProductVatMassChangeDesc").'</div>';
print '<br>';

if (empty($mysoc->country_code)) {
	$langs->load("errors");
	$warnpicto = img_error($langs->trans("WarningMandatorySetupNotComplete"));
	print '<br><a href="'.DOL_URL_ROOT.'/admin/company.php?mainmenu=home">'.$warnpicto.' '.$langs->trans("WarningMandatorySetupNotComplete").'</a>';
} else {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'" />';
	print '<input type="hidden" name="action" value="convert" />';

	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans("From").'/'.$langs->trans("To").'</td>'."\n";
	print '<td class="right" width="60"></td>'."\n";
	print '</tr>'."\n";


	print '<tr class="oddeven">'."\n";
	print '<td>'.$langs->trans("OldVATRates").'</td>'."\n";
	print '<td width="60" class="right">'."\n";
	// Old VAT rate: distinct (rate, code) pairs present on products, with the count of products for
	// each -- so the source to convert (including rates without a VAT code) is visible and quantified.
	print '<select class="flat" name="oldvatrate" id="oldvatrate">';
	$sqloldvat = "SELECT tva_tx, default_vat_code, COUNT(*) as nb FROM ".MAIN_DB_PREFIX."product";
	$sqloldvat .= " WHERE entity IN (".getEntity('product').") AND tva_tx IS NOT NULL";
	$sqloldvat .= " GROUP BY tva_tx, default_vat_code ORDER BY tva_tx DESC, default_vat_code";
	$resqloldvat = $db->query($sqloldvat);
	while ($resqloldvat && $objoldvat = $db->fetch_object($resqloldvat)) {
		$rateclean = price2num($objoldvat->tva_tx);
		if ($objoldvat->default_vat_code === null) {
			$optval = $rateclean;
			$optcodelbl = $langs->trans("WithoutVATCode").' : NULL';
		} elseif ($objoldvat->default_vat_code === '') {
			$optval = $rateclean.' ()';
			$optcodelbl = $langs->trans("WithoutVATCode").' : \'\'';
		} else {
			$optval = $rateclean.' ('.$objoldvat->default_vat_code.')';
			$optcodelbl = dol_escape_htmltag($objoldvat->default_vat_code);
		}
		$optlbl = vatrate($rateclean, true).' ('.$optcodelbl.') &nbsp; ['.$objoldvat->nb.' '.$langs->trans("Products").']';
		print '<option value="'.dol_escape_htmltag($optval).'"'.((string) $oldvatrate === (string) $optval ? ' selected' : '').'>'.$optlbl.'</option>';
	}
	print '</select>';
	print ajax_combobox('oldvatrate');
	print '</td>'."\n";
	print '</tr>'."\n";


	print '<tr class="oddeven">'."\n";
	print '<td>'.$langs->trans("NewVATRates").'</td>'."\n";
	print '<td width="60" class="right">'."\n";
	print $form->load_tva('newvatrate', $newvatrate, $mysoc, null, 0, 0, '', false, 1);
	print ajax_combobox('newvatrate');
	print '</td>'."\n";
	print '</tr>'."\n";

	/*

	print '<tr class="oddeven">'."\n";
	print '<td>'.$langs->trans("PriceBaseTypeToChange").'</td>'."\n";
	print '<td width="60" class="right">'."\n";
	print $form->selectPriceBaseType($price_base_type);
	print '</td>'."\n";
	print '</tr>'."\n";
	*/

	print '</table>';

	print '<br>';

	// Buttons for actions

	print '<div class="center">';
	print '<input type="submit" id="convert_vatrate" name="convert_vatrate" value="'.$langs->trans("MassConvert").'" class="button" />';
	print '</div>';

	print '</form>';

	// The conversion loops over every matching product with updatePrice(): on a large
	// catalog the request runs for minutes with no feedback, which invites re-submits.
	// Show the native blocking overlay (dolBlockUI + working.gif) while it runs.
	print '<script>
	jQuery(function() {
		jQuery("#convert_vatrate").closest("form").on("submit", function() {
			dolBlockUI(\''.dol_escape_js($langs->transnoentities("MassConvertInProgress")).'\');
		});
	});
	</script>';
}

// End of page
llxFooter();
$db->close();
