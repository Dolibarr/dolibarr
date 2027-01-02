<?php
/* Copyright (C) 2006-2008  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2012       Cedric Salvador         <csalvador@gpcsolutions.fr>
 * Copyright (C) 2024-2026  MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Lionel Vessiller		<lvessiller@open-dsi.fr>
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
 *	\file       htdocs/core/class/commonobjectline.class.php
 *  \ingroup    core
 *  \brief      File of the superclass of classes of lines of business objects (invoice, contract, proposal, orders, etc. ...)
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';


/**
 *  Parent class for class inheritance lines of business objects
 *  This class is useless for the moment so no inherit are done on it
 *
 *  TODO For the moment we use the extends on CommonObject until PHP min is 5.4 so we can use Traits.
 */
abstract class CommonObjectLine extends CommonObject
{
	/**
	 * @var string ID to identify parent CommonObject type (element name)
	 */
	public $parent_element = '';

	/**
	 * @var string Attribute related to parent CommonObject rowid (many2one)
	 */
	public $fk_parent_attribute = '';

	/**
	 * Id of the line
	 * @var int
	 */
	public $id;

	/**
	 * Id of the line
	 * @var int
	 * @deprecated Try to use id property as possible (even if field into database is still rowid)
	 * @see $id
	 */
	public $rowid;

	/**
	 * @var string String with name of icon for myobject. Must be the part after the 'object_' into object_myobject.png
	 */
	public $picto = 'line';

	/**
	 * @var ?int		ID of the unit of measurement (rowid in llx_c_units table)
	 * @see measuringUnitString()
	 * @see getLabelOfUnit()
	 */
	public $fk_unit;

	/**
	 * @var int|null		Line rank (position of the line into its parent object)
	 */
	public $rang;

	/**
	 * @var int|''
	 */
	public $date_debut_prevue;
	/**
	 * @var int|''
	 */
	public $date_debut_reel;
	/**
	 * @var int|''
	 */
	public $date_fin_prevue;
	/**
	 * @var int|''
	 */
	public $date_fin_reel;


	/**
	 * @var float|string
	 */
	public $weight;

	/**
	 * @var int|string
	 */
	public $weight_units;	// scale -3, 0, 3, 6
	/**
	 * @var float|string
	 */
	public $length;
	/**
	 * @var int|string
	 */
	public $length_units;	// scale -3, 0, 3, 6
	/**
	 * @var float|string
	 */
	public $width;
	/**
	 * @var int|string
	 */
	public $width_units;	// scale -3, 0, 3, 6
	/**
	 * @var float|string|null
	 */
	public $height;
	/**
	 * @var int|string|null
	 */
	public $height_units;	// scale -3, 0, 3, 6
	/**
	 * @var float|string|null
	 */
	public $surface;
	/**
	 * @var int|string|null
	 */
	public $surface_units;	// scale -3, 0, 3, 6
	/**
	 * @var float|string|null
	 */
	public $volume;
	/**
	 * @var int|string|null
	 */
	public $volume_units;	// scale -3, 0, 3, 6
	/**
	 * @var ?array<string,array{rowid?:int,label:string,description:string,note?:string,other?:string,array_options?:array<string,mixed>}>	Array for multilangs, same shape as Product::$multilangs it is usually copied from
	 */
	public $multilangs;

	/**
	 * @var int type in line
	 */
	public $product_type;

	/**
	 * @var int product id in line (when line is linked to a product or service)
	 */
	public $fk_product;

	/**
	 * Description of the line
	 * @var string
	 */
	public $desc;

	/**
	 * Description of the line
	 * @var string
	 * @deprecated
	 * @see $desc
	 */
	public $description;

	/**
	 * @var Product Object product to store full product object after a fetch_product() on a line
	 */
	public $product;

	/**
	 * @var string reference in product table
	 */
	public $product_ref;

	/**
	 * @var string label in product table
	 */
	public $product_label;

	/**
	 * @var string barcode in product table
	 */
	public $product_barcode;

	/**
	 * @var string description in product table
	 */
	public $product_desc;

	/**
	 * @var int tobatch in product table (1 if product is managed with batch or serial number)
	 */
	public $product_tobatch;

	/**
	 * @var ?string Product custom code
	 */
	public $product_custom_code;

	/**
	 * @var ?string Product custom country code
	 */
	public $product_custom_country_code;

	/**
	 * @var ?int Product custom country id
	 */
	public $product_custom_country_id;

	/**
	 * @var int type in product table
	 */
	public $fk_product_type;

	/**
	 * @var float Quantity
	 */
	public $qty;
	/**
	 * @var int
	 */
	public $duree;
	/**
	 * @var float|string
	 */
	public $remise_percent;

	/**
	 * List of cumulative options:
	 * Bit 0:	0 for common VAT - 1 if VAT french NPR
	 * Bit 1:	0 if standard line - 1 if discount (link to line into llx_remise_except)
	 * @var ?int
	 */
	public $info_bits;

	/**
	 * @var int special code
	 */
	public $special_code;

	/**
	 * Unit price before taxes
	 * @var float
	 */
	public $subprice;

	/**
	 * Unit price including taxes
	 * @var float|null
	 */
	public $subprice_ttc;

	/**
	 * @var float|string
	 */
	public $tva_tx;

	/**
	 * @var int multicurrency id
	 */
	public $fk_multicurrency;

	/**
	 * @var string Multicurrency code
	 */
	public $multicurrency_code;

	/**
	 * @var float Multicurrency unit price without taxes
	 */
	public $multicurrency_subprice;

	/**
	 * @var float|null Multicurrency unit price including taxes
	 */
	public $multicurrency_subprice_ttc;

	/**
	 * @var float Multicurrency total without tax
	 */
	public $multicurrency_total_ht;

	/**
	 * @var float Multicurrency total vat
	 */
	public $multicurrency_total_tva;

	/**
	 * @var float|string Multicurrency total localtax1
	 */
	public $multicurrency_total_localtax1;	// not in database

	/**
	 * @var float|string Multicurrency total localtax2
	 */
	public $multicurrency_total_localtax2;	// not in database

	/**
	 * @var float Multicurrency total with tax
	 */
	public $multicurrency_total_ttc;


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Reads the units dictionary to return the translation code of a unit (if type='code'), or translated long label (if type='long') or short label (if type='short').
	 * TODO Duplicate of getLabelOfUnit() in product.class.php
	 *
	 * @param  	string 			$type 			Code type ('code', 'long' or 'short')
	 * @param	Translate|null	$outputlangs	Language to use for long label translation
	 * @param	int				$noentities		No entities
	 * @return 	string|int 						Return integer <0 if KO, code or label of unit if OK.
	 */
	public function getLabelOfUnit($type = 'long', $outputlangs = null, $noentities = 0)
	{
		global $langs;

		if (empty($this->fk_unit)) {
			return '';
		}
		if (empty($outputlangs)) {
			$outputlangs = $langs;
		}

		$outputlangs->load('products');
		$label = '';

		$sql = "SELECT code, label, short_label FROM ".$this->db->prefix()."c_units where rowid = ".((int) $this->fk_unit);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->error();
			dol_syslog(get_class($this)."::getLabelOfUnit Error ".$this->error, LOG_ERR);
			return -1;
		} elseif ($this->db->num_rows($resql) > 0 && $res = $this->db->fetch_array($resql)) {
			if ($type == 'short') {
				if ($noentities) {
					$label = $outputlangs->transnoentitiesnoconv($res['short_label']);
				} else {
					$label = $outputlangs->trans($res['short_label']);
				}
			} elseif ($type == 'code') {
				$label = $res['code'];
			} else {
				if ($outputlangs->trans('unit'.$res['code']) == 'unit'.$res['code']) {
					// No translation available
					$label = $res['label'];
				} else {
					// Return the translated value
					if ($noentities) {
						$label = $outputlangs->transnoentitiesnoconv('unit'.$res['code']);
					} else {
						$label = $outputlangs->trans('unit'.$res['code']);
					}
				}
			}
		}
		$this->db->free($resql);

		return $label;
	}

	/**
	 * Empty function to prevent errors on call of this function. Must be overload if useful
	 *
	 * @param  string      		$sortorder    	Sort Order
	 * @param  string      		$sortfield    	Sort field
	 * @param  int         		$limit        	Limit the number of lines returned
	 * @param  int         		$offset       	Offset
	 * @param  string|string[]	$filter       	Filter as an Universal Search string.
	 * 											Example: '((client:=:1) OR ((client:>=:2) AND (client:<=:3))) AND (client:!=:8) AND (nom:like:'a%')'
	 * @param  string      		$filtermode   	No more used
	 * @return self[]|int<-1,-1>        	         	int <0 if KO, array of pages if OK
	 */
	public function fetchAll($sortorder = '', $sortfield = '', $limit = 0, $offset = 0, $filter = '', $filtermode = 'AND')
	{
		return -1;  // NOK because nothing done.
	}

	/**
	 * Return clickable link of object line (optionally with picto)
	 * May (should) also return information about the associated "parent" object.
	 * To overload
	 *
	 * @param      int			$withpicto                Add picto into link
	 * @return     string          			          String with URL
	 */
	public function getNomUrl($withpicto = 0)
	{
		$parentattribute = $this->fk_parent_attribute;

		/*
		if ($parentattribute) {
			return 'Parent #'.$this->$parentattribute.' - Line #'.$this->id;
		} else {
			return 'Line #'.$this->id;
		}
		*/

		$parent_element_properties = getElementProperties($this->parent_element);
		$parent_classname = $parent_element_properties['classname'];
		$parent_element = new $parent_classname($this->db);
		/** @var CommonObject $parent_element */
		$parentattribute = $this->fk_parent_attribute;
		if ($parentattribute && method_exists($parent_element, 'fetch')) {
			$parent_element->fetch($this->$parentattribute); // @phan-suppress-current-line PhanPluginUnknownObjectMethodCall
		}

		return $parent_element->getNomUrl($withpicto).' - Line #'.$this->id; // @phan-suppress-current-line PhanPluginUnknownObjectMethodCall
	}

	/**
	 *	Return true if the unit price was originally entered including tax (TTC mode).
	 *	Useful to preserve the entry mode on no-op edits and to avoid total drift.
	 *	Note: cannot use !empty() because MySQL returns doubles as strings like "0.00000000"
	 *	which empty() treats as non-empty.
	 *
	 *	@return	bool
	 */
	public function wasEnteredIncludingTax()
	{
		return isset($this->subprice_ttc) && (float) $this->subprice_ttc != 0;
	}

	/**
	 *	Return the price base type ('TTC' or 'HT') matching how the unit price was entered.
	 *	Shortcut over wasEnteredIncludingTax() to keep the entry mode when re-adding a line
	 *	(clone, conversion, bulk action) so the total is recomputed from the typed value.
	 *
	 *	@return	string	'TTC' if entered including tax, 'HT' otherwise
	 */
	public function getPriceBaseType()
	{
		return $this->wasEnteredIncludingTax() ? 'TTC' : 'HT';
	}

	/**
	 *	Return the unit price, and its base, to give back to updateline() when a bulk action recalculates the line,
	 *	for example a new VAT rate for all lines. The base says which amount is kept: the other one is recalculated.
	 *
	 *	@param	string	$recalcbase		'AUTO' or '' = as entered (see getPriceBaseType()), 'HT' or 'TTC' = unit price of the line,
	 *									'PRODUCT_HT' or 'PRODUCT_TTC' = price of the product (a line without product price keeps its own)
	 *	@param	int		$pricelevel		Price level of the product, used when prices per customer segment are enabled
	 *	@return	array{pu:float,price_base_type:string,pu_devise:float,source:string}	Unit price, its base, unit price in currency
	 *									(0 = computed), and its source: 'line', 'product' or 'noproductprice'
	 */
	public function getUnitPriceForRecalc($recalcbase = '', $pricelevel = 1)
	{
		if (!in_array($recalcbase, array('HT', 'TTC', 'PRODUCT_HT', 'PRODUCT_TTC'))) {
			// As the line was entered: keep the typed value so the total does not drift with rounding
			$price_base_type = $this->getPriceBaseType();
			return array(
				'pu' => ($price_base_type === 'TTC') ? (float) $this->subprice_ttc : (float) $this->subprice,
				'price_base_type' => $price_base_type,
				'pu_devise' => (float) $this->multicurrency_subprice,
				'source' => 'line',
			);
		}

		$price_base_type = ($recalcbase === 'TTC' || $recalcbase === 'PRODUCT_TTC') ? 'TTC' : 'HT';
		$source = 'line';

		if (($recalcbase === 'PRODUCT_HT' || $recalcbase === 'PRODUCT_TTC') && $this->fk_product > 0) {
			$source = 'noproductprice';
			if ($this->fetch_product() > 0) {
				$product = $this->product;
				if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES')) {
					$level = min(max(1, (int) $pricelevel), max(1, getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT')));
					$productprice = ($price_base_type === 'TTC') ? ($product->multiprices_ttc[$level] ?? 0) : ($product->multiprices[$level] ?? 0);
				} else {
					$productprice = ($price_base_type === 'TTC') ? $product->price_ttc : $product->price;
				}
				// A price at 0 is taken as "no price": the line keeps its own price instead of becoming free
				if ((float) $productprice != 0) {
					return array('pu' => (float) $productprice, 'price_base_type' => $price_base_type, 'pu_devise' => 0.0, 'source' => 'product');
				}
			}
		}

		if ($price_base_type === 'HT') {
			return array('pu' => (float) $this->subprice, 'price_base_type' => 'HT', 'pu_devise' => (float) $this->multicurrency_subprice, 'source' => $source);
		}

		// Unit price incl. tax of the line: the typed value, or the unit price excl. tax with the VAT of the line
		// (local taxes are not part of it: they are added on top of a unit price incl. tax, see calcul_price_total())
		if ($this->wasEnteredIncludingTax()) {
			$pu = (float) $this->subprice_ttc;
		} else {
			$pu = (float) price2num((float) $this->subprice * (1 + ((((int) $this->info_bits & 1) ? 0 : (float) $this->tva_tx) / 100)), 'MU');
		}

		return array('pu' => $pu, 'price_base_type' => 'TTC', 'pu_devise' => 0.0, 'source' => $source);
	}
}
