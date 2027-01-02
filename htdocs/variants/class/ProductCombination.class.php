<?php
/* Copyright (C) 2016		Marcos García			<marcosgdf@gmail.com>
 * Copyright (C) 2018		Juanjo Menent			<jmenent@2byte.es>
 * Copyright (C) 2022   	Open-Dsi				<support@open-dsi.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025       William Mead            <william@m34d.com>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
 * Copyright (C) 2026		Clarisse Ferand			<clarisse.ferand@pichinov.com>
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
 *	\file       htdocs/variants/class/ProductCombination.class.php
 *	\ingroup    variants
 *	\brief      File of the ProductCombination class
 */

/**
 * Class ProductCombination
 * Used to represent the relation between a product and one of its variants.
 *
 * Example: a product "shirt" has two variants "shirt XL white" and "shirt XL grey".
 * This is represented with two ProductCombination objects:
 * - One for "shirt XL white":
 *     * $object->fk_product_parent     ID of the Product object "shirt"
 *     * $object->fk_product_child      ID of the Product object "shirt XL white"
 * - Another for "shirt XL grey":
 *     * $object->fk_product_parent     ID of the Product object "shirt"
 *     * $object->fk_product_child      ID of the Product object "shirt XL grey"
 */
class ProductCombination
{
	/**
	 * Database handler
	 * @var DoliDB
	 */
	public $db;

	/**
	 * Rowid of this ProductCombination
	 * @var int
	 */
	public $id;

	/**
	 * @var int		Alias of id, written by the import engine on the object it hands to the triggers
	 */
	public $rowid;

	/**
	 * @var string	Key of the import run that created or updated the row
	 */
	public $import_key;

	/**
	 * @var array<string,mixed>	Context of the current operation, set by the import engine
	 */
	public $context = array();

	/**
	 * Rowid of the parent Product
	 * @var int
	 */
	public $fk_product_parent;

	/**
	 * Rowid of the variant Product
	 * @var int
	 */
	public $fk_product_child;

	/**
	 * Price variation
	 * @var float
	 */
	public $variation_price;

	/**
	 * Is the price variation a relative variation?
	 * Can be an array if multiprice feature per level is enabled.
	 * @var bool
	 */
	public $variation_price_percentage = false;

	/**
	 * Weight variation
	 * @var float
	 */
	public $variation_weight;

	/**
	 * Combination entity
	 * @var int
	 */
	public $entity;

	/**
	 * Combination price level
	 * @var ProductCombinationLevel[]
	 */
	public $combination_price_levels;

	/**
	 * External ref
	 * @var string
	 */
	public $variation_ref_ext = '';

	/**
	 * Attributes of the combination, filled by the API to return the attribute value pairs
	 * @var ProductCombination2ValuePair[]
	 */
	public $attributes;

	/**
	 * Stock per warehouse of the combination child product, filled by the API when stock is requested
	 * @var array<int,stdClass>
	 */
	public $stock_warehouse;

	/**
	 * Error message
	 * @var string
	 */
	public $error;

	/**
	 * Array of error messages
	 * @var string[]
	 */
	public $errors = array();

	/**
	 * Constructor
	 *
	 * @param   DoliDB $db     Database handler
	 */
	public function __construct(DoliDB $db)
	{
		global $conf;

		$this->db = $db;
		$this->entity = $conf->entity;
	}

	/**
	 * Retrieves a ProductCombination by its rowid or by the ref of its child product
	 *
	 * Note: $rowid must not be typed as int. The import engine resolves a foreign key by
	 * calling fetch('', $ref) and an empty string is not a numeric string in PHP 8.
	 *
	 * @param	int|string	$rowid				ID of the ProductCombination
	 * @param	string		$ref_product_child	Ref of the child (variant) product, used when $rowid is empty
	 * @return	int<-1,1>						-1 if KO, 0 if not found, 1 if OK
	 */
	public function fetch($rowid, $ref_product_child = '')
	{
		$rowid = $rowid > 0 ? (int) $rowid : 0;
		$ref_product_child = trim((string) $ref_product_child);

		if (empty($rowid) && $ref_product_child === '') {
			$this->error = 'ErrorFieldRequired';
			dol_syslog(__METHOD__.' called without rowid nor ref of child product', LOG_ERR);
			return -1;
		}

		$sql = "SELECT pac.rowid, pac.fk_product_parent, pac.fk_product_child, pac.variation_price,";
		$sql .= " pac.variation_price_percentage, pac.variation_weight, pac.variation_ref_ext";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_attribute_combination as pac";
		if (empty($rowid)) {
			$sql .= " INNER JOIN ".MAIN_DB_PREFIX."product as p ON p.rowid = pac.fk_product_child";
			$sql .= " WHERE p.ref = '".$this->db->escape($ref_product_child)."'";
			$sql .= " AND p.entity IN (".getEntity('product').")";
		} else {
			$sql .= " WHERE pac.rowid = ".((int) $rowid);
		}
		$sql .= " AND pac.entity IN (".getEntity('product').")";
		if (empty($rowid)) {
			// A product ref is only unique per entity: with shared products several rows can match,
			// so make the choice deterministic instead of depending on the storage order.
			$sql .= $this->db->order('p.entity', 'ASC');
			$sql .= $this->db->plimit(1);
		}

		$resql = $this->db->query($sql);

		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}

		if (!$this->db->num_rows($resql)) {
			$this->db->free($resql);
			return 0;
		}

		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);

		$this->id = $obj->rowid;
		$this->fk_product_parent = $obj->fk_product_parent;
		$this->fk_product_child = $obj->fk_product_child;
		$this->variation_price = $obj->variation_price;
		$this->variation_price_percentage = $obj->variation_price_percentage;
		$this->variation_weight = $obj->variation_weight;
		$this->variation_ref_ext = $obj->variation_ref_ext;

		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$this->fetchCombinationPriceLevels();
		}

		return 1;
	}


	/**
	 * Retrieves combination price levels
	 *
	 * @param 	int 		$fk_price_level 	The price level to fetch, use 0 for all
	 * @param 	bool 		$useCache 			To use cache or not
	 * @return 	int<-1,1> 						-1 if KO, 1 if OK
	 */
	public function fetchCombinationPriceLevels($fk_price_level = 0, $useCache = true)
	{
		// Check cache
		if (!empty($this->combination_price_levels) && $useCache) {
			if ((!empty($fk_price_level) && isset($this->combination_price_levels[$fk_price_level])) || empty($fk_price_level)) {
				return 1;
			}
		}

		if (!is_array($this->combination_price_levels)
			|| empty($fk_price_level) // if fetch an unique level don't erase all already fetched
		) {
			$this->combination_price_levels = array();
		}

		$staticProductCombinationLevel = new ProductCombinationLevel($this->db);
		$combination_price_levels = $staticProductCombinationLevel->fetchAll($this->id, $fk_price_level);

		if (!is_array($combination_price_levels)) {
			return -1;
		}

		if (empty($combination_price_levels)) {
			/**
			 * for auto retrocompatibility with last behavior
			 */
			if ($fk_price_level > 0) {
				$combination_price_levels[$fk_price_level] = ProductCombinationLevel::createFromParent($this->db, $this, $fk_price_level);
			} else {
				$produit_multiprices_limit = getDolGlobalString('PRODUIT_MULTIPRICES_LIMIT');
				for ($i = 1; $i <= $produit_multiprices_limit; $i++) {
					$combination_price_levels[$i] = ProductCombinationLevel::createFromParent($this->db, $this, $i);
				}
			}
		}

		$this->combination_price_levels = $combination_price_levels;

		return 1;
	}

	/**
	 * Retrieves combination price levels
	 *
	 * @param 	int 	$clean 		Levels of PRODUIT_MULTIPRICES_LIMIT
	 * @return 	int 				Return integer <0 KO, >0 OK
	 */
	public function saveCombinationPriceLevels($clean = 1)
	{
		global $conf;

		$error = 0;

		$staticProductCombinationLevel = new ProductCombinationLevel($this->db);

		// Delete all
		if (empty($this->combination_price_levels)) {
			return $staticProductCombinationLevel->deleteAllForCombination($this->id);
		}

		// Clean not needed price levels (level higher than number max defined into setup)
		if ($clean) {
			$res = $staticProductCombinationLevel->clean($this->id);
			if ($res < 0) {
				$this->errors[] = 'Fail to clean not needed price levels';
				return -1;
			}
		}

		foreach ($this->combination_price_levels as $fk_price_level => $combination_price_level) {
			$res = $combination_price_level->save();
			if ($res < 1) {
				$this->error = 'Error saving combination price level '.$fk_price_level.' : '.$combination_price_level->error;
				$this->errors[] = $this->error;
				$error++;
				break;
			}
		}

		if ($error) {
			return $error * -1;
		} else {
			return 1;
		}
	}

	/**
	 * Retrieves information of a variant product and ID of its parent product.
	 *
	 * @param 	int 	$productid 				Product ID of variant
	 * @param	int		$donotloadpricelevel	Avoid loading price impact for each level. If PRODUIT_MULTIPRICES is not set, this has no effect.
	 * @return 	int 							Return integer <0 if KO, 0 if product ID is not ID of a variant product (so parent not found), >0 if OK (ID of parent)
	 */
	public function fetchByFkProductChild($productid, $donotloadpricelevel = 0)
	{
		global $conf;

		$sql = "SELECT rowid, fk_product_parent, fk_product_child, variation_price, variation_price_percentage, variation_weight";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_attribute_combination WHERE fk_product_child = ".((int) $productid)." AND entity IN (".getEntity('product').")";

		$query = $this->db->query($sql);

		if (!$query) {
			return -1;
		}

		if (!$this->db->num_rows($query)) {
			return 0;
		}

		$result = $this->db->fetch_object($query);

		$this->id = $result->rowid;
		$this->fk_product_parent = $result->fk_product_parent;
		$this->fk_product_child = $result->fk_product_child;
		$this->variation_price = $result->variation_price;
		$this->variation_price_percentage = $result->variation_price_percentage;
		$this->variation_weight = $result->variation_weight;

		if (empty($donotloadpricelevel) && (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES'))) {
			$this->fetchCombinationPriceLevels();
		}

		return (int) $this->fk_product_parent;
	}

	/**
	 * Retrieves all product combinations by the product parent row id
	 *
	 * @param	int							$fk_product_parent	Rowid of parent product
	 * @param	bool						$sort_by_ref		Sort result by product child reference
	 * @return	int|ProductCombination[]						Return integer <0 KO
	 */
	public function fetchAllByFkProductParent($fk_product_parent, $sort_by_ref = false)
	{
		$sql = "SELECT pac.rowid, pac.fk_product_parent, pac.fk_product_child, pac.variation_price, pac.variation_price_percentage, pac.variation_ref_ext, pac.variation_weight";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_attribute_combination AS pac";
		if ($sort_by_ref) {
			$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product AS p ON p.rowid = pac.fk_product_child";
		}
		$sql .= " WHERE pac.fk_product_parent = ".((int) $fk_product_parent)." AND pac.entity IN (".getEntity('product').")";
		if ($sort_by_ref) {
			$sql .= $this->db->order('p.ref', 'ASC');
		}

		$query = $this->db->query($sql);

		if (!$query) {
			return -1;
		}

		$return = array();

		while ($result = $this->db->fetch_object($query)) {
			$tmp = new ProductCombination($this->db);
			$tmp->id = $result->rowid;
			$tmp->fk_product_parent = $result->fk_product_parent;
			$tmp->fk_product_child = $result->fk_product_child;
			$tmp->variation_price = $result->variation_price;
			$tmp->variation_price_percentage = $result->variation_price_percentage;
			$tmp->variation_weight = $result->variation_weight;
			$tmp->variation_ref_ext = $result->variation_ref_ext;

			if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
				$tmp->fetchCombinationPriceLevels();
			}

			$return[] = $tmp;
		}

		return $return;
	}

	/**
	 * Retrieves all product combinations by the product parent row id
	 *
	 * @param  int     $fk_product_parent  Id of parent product
	 * @return int                         Nb of record
	 */
	public function countNbOfCombinationForFkProductParent($fk_product_parent)
	{
		$nb = 0;
		$sql = "SELECT count(rowid) as nb FROM ".MAIN_DB_PREFIX."product_attribute_combination WHERE fk_product_parent = ".((int) $fk_product_parent)." AND entity IN (".getEntity('product').")";

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$nb = (int) $obj->nb;
			}
		}

		return $nb;
	}

	/**
	 * Creates a product attribute combination
	 *
	 * @param	User	$user	Object user
	 * @return 	int				Return integer <0 if KO, >0 if OK
	 */
	public function create($user)
	{
		/* $this->fk_product_child may be empty and will be filled later after subproduct has been created */

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."product_attribute_combination";
		$sql .= " (fk_product_parent, fk_product_child, variation_price, variation_price_percentage, variation_weight, variation_ref_ext, entity)";
		$sql .= " VALUES (".((int) $this->fk_product_parent).", ".((int) $this->fk_product_child).",";
		$sql .= (float) $this->variation_price.", ".(int) $this->variation_price_percentage.",";
		$sql .= (float) $this->variation_weight.", '".$this->db->escape($this->variation_ref_ext)."', ".(int) $this->entity.")";

		$resql = $this->db->query($sql);
		if ($resql) {
			$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.'product_attribute_combination');
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}

		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$res = $this->saveCombinationPriceLevels();
			if ($res < 0) {
				return -2;
			}
		}

		return 1;
	}

	/**
	 * Updates a product combination
	 *
	 * @param	User	$user		Object user
	 * @return 						int Return integer <0 KO, >0 OK
	 */
	public function update(User $user)
	{
		$sql = "UPDATE ".MAIN_DB_PREFIX."product_attribute_combination";
		$sql .= " SET fk_product_parent = ".(int) $this->fk_product_parent.", fk_product_child = ".(int) $this->fk_product_child.",";
		$sql .= " variation_price = ".(float) $this->variation_price.", variation_price_percentage = ".(int) $this->variation_price_percentage.",";
		$sql .= " variation_ref_ext = '".$this->db->escape($this->variation_ref_ext)."',";
		$sql .= " variation_weight = ".(float) $this->variation_weight." WHERE rowid = ".((int) $this->id);

		$resql = $this->db->query($sql);
		if (!$resql) {
			return -1;
		}

		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$res = $this->saveCombinationPriceLevels();
			if ($res < 0) {
				return -2;
			}
		}

		$parent = new Product($this->db);
		$parent->fetch($this->fk_product_parent);

		// Propagate failure of updateProperties (otherwise an update where the variant
		// percentage drives the new price below the parent product's price_min returns
		// success but leaves the variant product at the price=0 it had right after
		// createProductCombination, see issue #32372).
		$result = $this->updateProperties($parent, $user);
		if ($result < 0) {
			return $result;
		}

		return 1;
	}

	/**
	 * Deletes a product combination
	 *
	 * @param 	User 	$user	Object user
	 * @return 	int 			Return integer <0 if KO, >0 if OK
	 */
	public function delete(User $user)
	{
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductCombination2ValuePair.class.php';

		$this->db->begin();

		$comb2val = new ProductCombination2ValuePair($this->db);
		$comb2val->deleteByFkCombination($this->id);

		// remove combination price levels
		if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."product_attribute_combination_price_level WHERE fk_product_attribute_combination = ".(int) $this->id)) {
			$this->db->rollback();
			return -1;
		}

		$sql = "DELETE FROM ".MAIN_DB_PREFIX."product_attribute_combination WHERE rowid = ".(int) $this->id;

		if ($this->db->query($sql)) {
			$this->db->commit();
			return 1;
		}

		$this->db->rollback();
		return -1;
	}

	/**
	 * Delete every combination row referencing a product, without deleting any product.
	 *
	 * Used when the product is removed while the variants module is disabled: the rows would
	 * otherwise be refused by the foreign key on fk_product_parent.
	 *
	 * @param	int			$fk_product		Id of the product, as a parent or as a child
	 * @return	int<-1,1>					-1 if KO, 1 if OK
	 */
	public function deleteLinksByProduct($fk_product)
	{
		// The satellite rows are removed through a subquery rather than through a list of ids read
		// in PHP: no id list to assemble, and the combinations of the product are the only rows
		// matched. Both columns are indexed, so the subquery is resolved by an index merge.
		$whereproduct = " WHERE fk_product_parent = ".((int) $fk_product)." OR fk_product_child = ".((int) $fk_product);

		$resql = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."product_attribute_combination".$whereproduct.$this->db->plimit(1));
		if (!$resql) {
			// The tables are created when the module is enabled, never by the installer, which
			// skips every file whose name holds a dash (install/step2.php). On an instance where
			// the module was never enabled there is nothing to clean, and failing here would make
			// every product undeletable.
			if ($this->db->lasterrno() === 'DB_ERROR_NOSUCHTABLE') {
				return 1;
			}
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		// num_rows() and not fetch_object(): pg_fetch_object() returns false, never null
		$hascombination = ($this->db->num_rows($resql) > 0);
		$this->db->free($resql);

		// Deleting a product is a frequent operation on instances that carry no variant at all
		if (!$hascombination) {
			return 1;
		}

		$sqls = array(
			"DELETE FROM ".MAIN_DB_PREFIX."product_attribute_combination2val WHERE fk_prod_combination IN (SELECT rowid FROM ".MAIN_DB_PREFIX."product_attribute_combination".$whereproduct.")",
			"DELETE FROM ".MAIN_DB_PREFIX."product_attribute_combination_price_level WHERE fk_product_attribute_combination IN (SELECT rowid FROM ".MAIN_DB_PREFIX."product_attribute_combination".$whereproduct.")",
			"DELETE FROM ".MAIN_DB_PREFIX."product_attribute_combination".$whereproduct,
		);
		foreach ($sqls as $sqltorun) {
			if (!$this->db->query($sqltorun)) {
				$this->error = $this->db->lasterror();
				dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Deletes all product combinations of a parent product
	 *
	 * @param User		$user 				Object user
	 * @param int 		$fk_product_parent 	Rowid of parent product
	 * @return int 							Return integer <0 if KO, >0 if OK
	 */
	public function deleteByFkProductParent($user, $fk_product_parent)
	{
		$arrayofparent = $this->fetchAllByFkProductParent($fk_product_parent);

		if (!is_array($arrayofparent)) { // No combinations found, return success
			return 1;
		}

		$this->db->begin();

		foreach ($arrayofparent as $prodcomb) {
			// Delete the combination first and unconditionally: when the child product has already
			// disappeared, leaving the row behind would keep the parent product undeletable.
			$res = $prodcomb->delete($user);

			if ($res > 0) {
				$prodstatic = new Product($this->db);
				if ($prodstatic->fetch($prodcomb->fk_product_child) > 0 && !$prodstatic->isObjectUsed($prodstatic->id)) {
					$res = $prodstatic->delete($user);
				}
			}

			if ($res < 0) {
				$this->db->rollback();
				return -1;
			}
		}

		$this->db->commit();
		return 1;
	}

	/**
	 * Updates the weight of the child product. The price must be updated using Product::updatePrices.
	 * This method is called by the update() of a product.
	 *
	 * @param	Product $parent 		Parent product
	 * @param	User	$user			Object user
	 * @param	int		$keepchildprices	1 to keep the prices, the VAT rate and the sale/purchase status of the child product:
	 *										only its weight (and its label at creation) follow the parent. Used by Product::update()
	 *										when the option VARIANT_INDEPENDENT_PRICES is enabled.
	 * @return 	int 					>0 if OK, <0 if KO
	 */
	public function updateProperties(Product $parent, User $user, $keepchildprices = 0)
	{
		$this->db->begin();

		$child = new Product($this->db);
		$child->fetch($this->fk_product_child);

		if (!$keepchildprices) {
			$child->price_autogen = $parent->price_autogen;
		}
		$child->weight = $parent->weight;
		// Only when Parent Status are updated, and not when the variant keeps its own prices and status
		if (!$keepchildprices && is_object($parent->oldcopy) && !empty($parent->oldcopy->id) && ($parent->status != $parent->oldcopy->status)) {
			$child->status = $parent->status;
		}
		if (!$keepchildprices && is_object($parent->oldcopy) && !empty($parent->oldcopy->id) && ($parent->status_buy != $parent->oldcopy->status_buy)) {
			$child->status_buy = $parent->status_buy;
		}

		if ($this->variation_weight) {	// If we must add a delta on weight
			$child->weight = ($child->weight ? $child->weight : 0) + $this->variation_weight;
		}
		$child->weight_units = $parent->weight_units;

		// Don't update the child label if the user has already modified it.
		if ($child->label == $parent->label) {
			// This will trigger only at variant creation time
			$varlabel               = $this->getCombinationLabel($this->fk_product_child);
			$child->label           = $parent->label.$varlabel;
		}


		if ($child->update($child->id, $user) > 0) {
			// The variant keeps its own prices and VAT rate (option VARIANT_INDEPENDENT_PRICES): nothing is recalculated from the parent
			if ($keepchildprices) {
				$this->db->commit();
				return 1;
			}

			// The price of the variant is calculated here from its parent, so its price impact must not be recalculated from it
			$child->context['variant_price_set_by_parent'] = 1;

			$new_vat = $parent->tva_tx;
			$new_npr = $parent->tva_npr;

			// MultiPrix
			if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
				$produit_multiprices_limit = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
				for ($i = 1; $i <= $produit_multiprices_limit; $i++) {
					if ((isset($parent->multiprices[$i]) && $parent->multiprices[$i] != '') || isset($this->combination_price_levels[$i]->variation_price)) {
						$new_type = empty($parent->multiprices_base_type[$i]) ? 'HT' : $parent->multiprices_base_type[$i];
						$variation_price = (float) (!isset($this->combination_price_levels[$i]->variation_price) ? $this->variation_price : $this->combination_price_levels[$i]->variation_price);
						$variation_price_percentage = (bool) (!isset($this->combination_price_levels[$i]->variation_price_percentage) ? $this->variation_price_percentage : $this->combination_price_levels[$i]->variation_price_percentage);

						if (!empty($parent->prices_by_qty_list[$i])) {
							$new_psq = 1;
						} else {
							$new_psq = 0;
						}

						// updatePrice() reads the minimum price in the same base (HT or TTC) as the price
						if ($new_type == 'TTC') {
							$new_price = isset($parent->multiprices_ttc[$i]) ? $parent->multiprices_ttc[$i] : 0;
							$new_min_price = isset($parent->multiprices_min_ttc[$i]) ? $parent->multiprices_min_ttc[$i] : 0;
						} else {
							$new_price = isset($parent->multiprices[$i]) ? $parent->multiprices[$i] : 0;
							$new_min_price = isset($parent->multiprices_min[$i]) ? $parent->multiprices_min[$i] : 0;
						}

						if ($variation_price_percentage) {
							if ($new_price != 0) {
								$new_price *= 1 + ($variation_price / 100);
							}
						} else {
							$new_price += $variation_price;
						}
						$ret = $child->updatePrice($new_price, $new_type, $user, $new_vat, $new_min_price, $i, $new_npr, $new_psq, 0, array(), $parent->default_vat_code);

						if ($ret < 0) {
							$this->db->rollback();
							$this->error = $child->error;
							$this->errors = $child->errors;
							return $ret;
						}
					}
				}
			} else {
				$new_type = $parent->price_base_type;
				$new_psq = $parent->price_by_qty;

				// updatePrice() reads the minimum price in the same base (HT or TTC) as the price
				if ($new_type == 'TTC') {
					$new_price = $parent->price_ttc;
					$new_min_price = $parent->price_min_ttc;
				} else {
					$new_price = $parent->price;
					$new_min_price = $parent->price_min;
				}

				if ($this->variation_price_percentage) {
					if ($new_price != 0) {
						$new_price *= 1 + ($this->variation_price / 100);
					}
				} else {
					$new_price += $this->variation_price;
				}

				$ret = $child->updatePrice($new_price, $new_type, $user, $new_vat, $new_min_price, 1, $new_npr, $new_psq, 0, [], $parent->default_vat_code);

				if ($ret < 0) {
					$this->db->rollback();
					$this->error = $child->error;
					$this->errors = $child->errors;
					return $ret;
				}
			}

			$this->db->commit();

			return 1;
		}

		$this->db->rollback();
		$this->error = $child->error;
		$this->errors = $child->errors;
		return -1;
	}

	/**
	 * Set the price impact of a variant from a price set directly on the variant, so that the next update of its parent,
	 * which recalculates the price of the variant from the price of the parent and the price impact, keeps this price.
	 * A price impact in percent stays in percent, unless the price of the parent is 0.
	 * This method is called by Product::updatePrice(), but not when the price is set by the parent (updateProperties()).
	 *
	 * @param	Product	$child		Variant product whose price has just been updated
	 * @param	int		$level		Price level updated (0 or 1 when multiprices are disabled)
	 * @return	int					0 if nothing to do (not a variant or same price impact), 1 if the price impact was updated, <0 if KO
	 */
	public function setVariationFromChildPrice(Product $child, $level)
	{
		$fk_parent = $this->fetchByFkProductChild($child->id, 1);
		if ($fk_parent < 0) {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->error;
			return -1;
		}
		if ($fk_parent == 0) {
			return 0;
		}

		$parent = new Product($this->db);
		if ($parent->fetch($fk_parent) <= 0) {
			$this->error = $parent->error;
			$this->errors[] = $this->error;
			return -1;
		}

		// Same prices as the ones used by updateProperties(): the price of the parent in its price base type
		$level = max(1, (int) $level);
		$pricelevel = null;
		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$basetype = empty($parent->multiprices_base_type[$level]) ? 'HT' : $parent->multiprices_base_type[$level];
			$parentprice = (float) ($basetype == 'TTC' ? ($parent->multiprices_ttc[$level] ?? 0) : ($parent->multiprices[$level] ?? 0));
			$childprice = (float) ($basetype == 'TTC' ? ($child->multiprices_ttc[$level] ?? 0) : ($child->multiprices[$level] ?? 0));

			// Each level has its own price impact (a level without its own impact uses the one of the combination, which must not change for the other levels)
			if ($this->fetchCombinationPriceLevels($level) < 0 || empty($this->combination_price_levels[$level])) {
				$this->error = 'Error fetching combination price level '.$level;
				$this->errors[] = $this->error;
				return -1;
			}
			$pricelevel = $this->combination_price_levels[$level];
			$oldvariation = (float) $pricelevel->variation_price;
			$percentage = (bool) $pricelevel->variation_price_percentage;
		} else {
			$basetype = $parent->price_base_type;
			$parentprice = (float) ($basetype == 'TTC' ? $parent->price_ttc : $parent->price);
			$childprice = (float) ($basetype == 'TTC' ? $child->price_ttc : $child->price);
			$oldvariation = (float) $this->variation_price;
			$percentage = (bool) $this->variation_price_percentage;
		}

		if ($percentage && $parentprice != 0) {
			$variation = (float) price2num(($childprice / $parentprice - 1) * 100, 8);
		} else {
			$percentage = false;
			$variation = (float) price2num($childprice - $parentprice, 'MU');
		}

		if ($pricelevel === null) {
			if ($variation == $oldvariation && $percentage == (bool) $this->variation_price_percentage) {
				return 0;
			}
			$sql = "UPDATE ".$this->db->prefix()."product_attribute_combination";
			$sql .= " SET variation_price = ".((float) $variation).", variation_price_percentage = ".((int) $percentage);
			$sql .= " WHERE rowid = ".((int) $this->id);
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->errors[] = $this->error;
				return -1;
			}
			$this->variation_price = $variation;
			$this->variation_price_percentage = $percentage;
		} else {
			if ($variation == $oldvariation && $percentage == (bool) $pricelevel->variation_price_percentage) {
				return 0;
			}
			$pricelevel->variation_price = $variation;
			$pricelevel->variation_price_percentage = $percentage;
			if ($pricelevel->save() < 0) {
				$this->error = $pricelevel->error;
				$this->errors[] = $this->error;
				return -1;
			}
		}

		dol_syslog(__METHOD__." price impact of variant ".$child->id." set to ".$variation.($percentage ? '%' : '')." for level ".$level);

		return 1;
	}

	/**
	 * Retrieves the combination that matches the given features.
	 *
	 * @param 	int 						$prodid 	Id of parent product
	 * @param 	array<int|string,int|string> 		$features 	Format: [$attr] => $attr_val
	 * @return 	false|ProductCombination 				False if not found
	 */
	public function fetchByProductCombination2ValuePairs($prodid, array $features)
	{
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductCombination2ValuePair.class.php';

		$actual_comp = array();

		$prodcomb2val = new ProductCombination2ValuePair($this->db);
		$prodcomb = new ProductCombination($this->db);

		$features = array_filter(
			$features,
			/**
			 * @param mixed $v Feature information of a product.
			 * @return bool
			 */
			static function ($v) {
				return !empty($v);
			}
		);

		foreach ($features as $attr => $attr_val) {
			$actual_comp[$attr] = $attr_val;
		}

		foreach ($prodcomb->fetchAllByFkProductParent($prodid) as $prc) {
			$values = array();

			foreach ($prodcomb2val->fetchByFkCombination($prc->id) as $value) {
				$values[$value->fk_prod_attr] = $value->fk_prod_attr_val;
			}

			$check1 = count(array_diff_assoc($values, $actual_comp));
			$check2 = count(array_diff_assoc($actual_comp, $values));

			if (!$check1 && !$check2) {
				return $prc;
			}
		}

		return false;
	}

	/**
	 * Resolves the id of an attribute value from its ref, for the 'compute' rule of the import
	 * of the attribute/value links.
	 *
	 * A value ref is only unique for a given attribute, and the fetchidfromref rule of the
	 * import engine resolves every column without any context, so the attribute ref has to be
	 * read from the same file line. The 'pac2v.fk_prod_attr' alias is hard coded here on
	 * purpose: it is the alias declared by the import dataset of modVariants, and the engine
	 * has no way to pass it.
	 *
	 * @param	array<int,array{val:string,type:int}>	$arrayrecord	Line read from the file, by reference (the signature of the engine requires it)
	 * @param	array<string,int>						$arrayfield		Field alias => column index of the line
	 * @param	int										$pos			Column index of the value ref
	 * @return	int														Id of the attribute value, 0 on error
	 */
	public function resolveAttributeValueId(&$arrayrecord, $arrayfield, $pos)
	{
		global $langs;

		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttribute.class.php';
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttributeValue.class.php';

		$this->error = '';
		$this->errors = array();

		$valueref = isset($arrayrecord[$pos]['val']) ? trim((string) $arrayrecord[$pos]['val']) : '';
		$attributecolumn = isset($arrayfield['pac2v.fk_prod_attr']) ? (int) $arrayfield['pac2v.fk_prod_attr'] : -1;
		$attributeref = ($attributecolumn >= 0 && isset($arrayrecord[$attributecolumn]['val'])) ? trim((string) $arrayrecord[$attributecolumn]['val']) : '';

		if ($valueref === '') {
			$this->error = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('VariantValueRef'));
			dol_syslog(__METHOD__.' called without value ref', LOG_ERR);
			return 0;
		}
		if ($attributeref === '') {
			$this->error = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('VariantAttributeRef'));
			dol_syslog(__METHOD__.' called without attribute ref', LOG_ERR);
			return 0;
		}

		// Same convention as the fetchidfromref rule of the engine: a numeric value or a value
		// prefixed with id: is an id, anything else is a ref.
		$attributeisid = (preg_match('/^id:/i', $attributeref) || is_numeric($attributeref)) && !preg_match('/^ref:/i', $attributeref);
		$valueisid = (preg_match('/^id:/i', $valueref) || is_numeric($valueref)) && !preg_match('/^ref:/i', $valueref);
		$attributeref = preg_replace('/^(id|ref):/i', '', $attributeref);
		$valueref = preg_replace('/^(id|ref):/i', '', $valueref);

		$attribute = new ProductAttribute($this->db);
		$result = $attributeisid ? $attribute->fetch((int) $attributeref) : $attribute->fetch('', $attributeref);
		if ($result <= 0) {
			$this->error = $langs->trans('ErrorVariantAttributeRefNotFound', $attributeref);
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return 0;
		}

		$attributevalue = new ProductAttributeValue($this->db);
		$fkproductattribute = $attribute->id;
		$result = $valueisid ? $attributevalue->fetch((int) $valueref) : $attributevalue->fetch('', $valueref, $fkproductattribute);
		if ($result <= 0) {
			$this->error = $langs->trans('ErrorVariantAttributeValueRefNotFound', $valueref, $attributeref);
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return 0;
		}

		// An id given by the file must still belong to the attribute of the same line.
		if ($valueisid && $attributevalue->fk_product_attribute != $attribute->id) {
			$this->error = $langs->trans('ErrorVariantAttributeValueRefNotFound', $valueref, $attributeref);
			dol_syslog(__METHOD__.' value '.$valueref.' does not belong to attribute '.$attribute->id, LOG_ERR);
			return 0;
		}

		return (int) $attributevalue->id;
	}

	/**
	 * Retrieves all unique attributes for a parent product
	 * (filtered on its 'to sell' variants)
	 *
	 * @param	int $productid			Parent Product rowid
	 * @return	array<object{id:int,ref:string,label:string,values:ProductAttributeValue[]}>		Array of attributes
	 */
	public function getUniqueAttributesAndValuesByFkProductParent($productid)
	{
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttribute.class.php';
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttributeValue.class.php';

		// Attribute values used by the variants (which are to sell) of this parent product
		$usedvalues = array();
		$sql = "SELECT DISTINCT c2v.fk_prod_attr_val";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_attribute_combination2val c2v";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."product_attribute_combination c ON c2v.fk_prod_combination = c.rowid";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."product p ON p.rowid = c.fk_product_child";
		$sql .= " WHERE c.fk_product_parent = ".((int) $productid);
		$sql .= " AND p.tosell = 1";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$usedvalues[(int) $obj->fk_prod_attr_val] = true;
			}
		}

		// Attributes
		// Select all unique attributes of the variants (which are to sell) of a given parent product.
		$sql = "SELECT DISTINCT c2v.fk_prod_attr, a.position";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_attribute_combination2val c2v";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product_attribute_combination c";
		$sql .= "   ON c2v.fk_prod_combination = c.rowid";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product p";
		$sql .= "   ON p.rowid = c.fk_product_child";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product_attribute a";
		$sql .= "   ON a.rowid = fk_prod_attr";
		$sql .= " WHERE c.fk_product_parent = ".((int) $productid);
		$sql .= " AND p.tosell = 1";
		$sql .= $this->db->order('a.position', 'asc');

		$resql = $this->db->query($sql);

		// Values
		$variants = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$attr = new ProductAttribute($this->db);
			$attr->fetch($obj->fk_prod_attr);

			$tmp = new stdClass();
			$tmp->id = $attr->id;
			$tmp->ref = $attr->ref;
			$tmp->label = $attr->label;
			$tmp->values = array();

			$attrval = new ProductAttributeValue($this->db);
			// fetch only the used values of this attribute
			foreach ($attrval->fetchAllByProductAttribute($attr->id, true) as $val) {
				if (empty($usedvalues[(int) $val->id])) {
					continue;
				}
				$tmpValue = new stdClass();
				$tmpValue->id = $val->id;
				$tmpValue->fk_product_attribute = $val->fk_product_attribute;
				$tmpValue->ref = $val->ref;
				$tmpValue->value = $val->value;
				$tmp->values[] = $tmpValue;
			}

			$variants[] = $tmp;
		}

		return $variants;
	}

	/**
	 * Creates a product combination. Check usages to find more about its use
	 * Format of $combinations array:
	 * array(
	 * 	0 => array(
	 * 		attr => value,
	 * 		attr2 => value
	 * 		[...]
	 * 		),
	 * [...]
	 * )
	 *
	 * @param User                      $user                   User
	 * @param Product                   $product                Parent Product
	 * @param array<int,int>            $combinations           Attribute and value combinations.
	 * @param array<int,array<int,array{weight:string|float,price:string|float}>> $variations 	Price and weight variations (example: $variations[fk_product_attribute][fk_product_attribute_value]['weight'])
	 * @param bool|bool[]               $price_var_percent      Is the price variation value a relative variation (in %)? (it is an array if global constant "PRODUIT_MULTIPRICES" is on)
	 * @param false|float|float[]       $forced_pricevar        Value of the price variation if it is forced ; in currency or percent. (it is an array if global constant "PRODUIT_MULTIPRICES" is on)
	 * @param false|float               $forced_weightvar       Value of the weight variation if it is forced
	 * @param false|string              $forced_refvar          Value of the reference if it is forced
	 * @param string                    $ref_ext                External reference
	 * @param bool                      $clone_categories       Add parent product categories to the created variant
	 * @param ?ProductCombination       $forcedcombination      Combination to reconcile. Without it, the combination is looked up from its value set, which is ambiguous as long as the set is partial.
	 * @return int                                              Return integer <0 KO, >0 OK (id of the child product)
	 */
	public function createProductCombination(User $user, Product $product, array $combinations, array $variations, $price_var_percent = false, $forced_pricevar = false, $forced_weightvar = false, $forced_refvar = false, $ref_ext = '', $clone_categories = false, $forcedcombination = null)
	{
		global $conf, $langs;

		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttribute.class.php';
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductAttributeValue.class.php';
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductCombination2ValuePair.class.php';

		$this->db->begin();

		$price_impact = array(1 => 0); // init level price impact
		$variantdescription = '';
		$expectedblockprefixes = array();

		$forced_refvar = trim((string) $forced_refvar);

		if ($forced_refvar !== '' && $forced_refvar === (string) $product->ref) {
			// Would silently fall back to the automatic ref mode and create a clone of the parent.
			// Strict comparison: '123' and '0123' are two different refs, not the same number.
			$this->error = $langs->trans('ErrorVariantRefIsParentRef');
			dol_syslog(__METHOD__.' refused: the variant ref is the ref of its parent product', LOG_ERR);
			$this->db->rollback();
			return -1;
		}

		// Not empty(): a ref of '0' is a ref, and falling back to the automatic mode here would
		// create a clone of the parent product. Same strict test as the guard above.
		if ($forced_refvar !== '') {
			$existingProduct = new Product($this->db);
			$result = $existingProduct->fetch(0, $forced_refvar);
			if ($result > 0) {
				$newproduct = $existingProduct;
			} else {
				$existingProduct = false;
				$newproduct = clone $product;
				$newproduct->ref = $forced_refvar;
			}
		} else {
			$forced_refvar = false;
			$existingProduct = false;
			$newproduct = clone $product;
		}

		// To avoid warning with unique extrafields values
		$newproduct->context['createproductcombination'] = 'createproductcombination';

		//Final weight impact
		$weight_impact = (float) $forced_weightvar; // If false, return 0

		//Final price impact
		if (!is_array($forced_pricevar)) {
			$price_impact[1] = (float) $forced_pricevar; // If false, return 0
		} else {
			$price_impact = $forced_pricevar;
		}

		if (!is_array($price_var_percent)) {
			$price_var_percent = array(1 => (bool) $price_var_percent);
		}

		// Init all price levels before the loops below read or increment them, otherwise PHP 8
		// raises "Undefined array key". Level 1 is initialised whatever the configuration: it is
		// read unconditionally below, and PRODUIT_MULTIPRICES_LIMIT may be 0.
		if (!isset($price_impact[1])) {
			$price_impact[1] = 0;
		}
		if (!isset($price_var_percent[1])) {
			$price_var_percent[1] = false;
		}
		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$multipriceslimit = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
			for ($i = 1; $i <= $multipriceslimit; $i++) {
				if (!isset($price_impact[$i])) {
					$price_impact[$i] = 0;
				}
				if (!isset($price_var_percent[$i])) {
					$price_var_percent[$i] = false;
				}
			}
		}

		// A caller that already knows which combination it reconciles must impose it: looking a
		// combination up from its value set returns the first combination of the parent whose set
		// matches, and an imported set is partial until the last line of the variant has been read,
		// so the lookup could match another variant and repoint its child product.
		if ($forcedcombination instanceof ProductCombination && $forcedcombination->id > 0) {
			if ($forcedcombination->fk_product_parent != $product->id) {
				// Would silently reparent the combination and propagate the prices of another parent
				$this->error = $langs->trans('ErrorVariantCombinationOfAnotherParent');
				dol_syslog(__METHOD__.' combination '.$forcedcombination->id.' belongs to product '.$forcedcombination->fk_product_parent.', not to '.$product->id, LOG_ERR);
				$this->db->rollback();
				return -1;
			}
			$newcomb = $forcedcombination;
			$existingCombination = $forcedcombination;
		} else {
			$newcomb = new ProductCombination($this->db);
			$existingCombination = $newcomb->fetchByProductCombination2ValuePairs($product->id, $combinations);
		}

		if ($existingCombination) {
			$newcomb = $existingCombination;
		} else {
			$newcomb->fk_product_parent = $product->id;

			// Create 1 entry into product_attribute_combination (1 entry for each combinations). This init also $newcomb->id
			$result = $newcomb->create($user);
			if ($result < 0) {
				$this->error = $newcomb->error;
				$this->errors = $newcomb->errors;
				$this->db->rollback();
				return -1;
			}
		}

		// Value pairs already attached to the combination, so that an imposed combination gets the
		// missing ones without duplicating those the caller has already written. Read after the
		// combination has been resolved, so that $newcomb->id is the final one.
		$existingpairs = array();
		if ($existingCombination) {
			$tmppair = new ProductCombination2ValuePair($this->db);
			$tmppairs = $tmppair->fetchByFkCombination($newcomb->id);
			if (!is_array($tmppairs)) {
				$this->error = $tmppair->error;
				$this->db->rollback();
				return -1;
			}
			foreach ($tmppairs as $tmpvalue) {
				$existingpairs[(int) $tmpvalue->fk_prod_attr] = (int) $tmpvalue->fk_prod_attr_val;
			}
		}

		$prodattr = new ProductAttribute($this->db);
		$prodattrval = new ProductAttributeValue($this->db);

		// $combination contains list of attributes pairs key->value. Example: array('id Color'=>id Blue, 'id Size'=>id Small, 'id Option'=>id val a, ...)
		foreach ($combinations as $currcombattr => $currcombval) {
			// The label and the value feed the description of the child product, and both objects
			// are reused from one iteration to the next, so a failed fetch would silently reinject
			// the label of the previous attribute.
			if ($prodattr->fetch($currcombattr) <= 0 || $prodattrval->fetch($currcombval) <= 0) {
				$this->error = $langs->trans('ErrorVariantAttributeValueNotFound', $currcombattr, $currcombval);
				dol_syslog(__METHOD__.' attribute '.$currcombattr.' or value '.$currcombval.' not found', LOG_ERR);
				$this->db->rollback();
				return -1;
			}

			// Don't duplicate a value pair the combination already carries
			if (!isset($existingpairs[(int) $currcombattr])) {
				$tmp = new ProductCombination2ValuePair($this->db);
				$tmp->fk_prod_attr = $currcombattr;
				$tmp->fk_prod_attr_val = $currcombval;
				$tmp->fk_prod_combination = $newcomb->id;

				if ($tmp->create($user) < 0) {		// Create 1 entry into product_attribute_combination2val
					$this->error = $tmp->error;
					$this->errors = $tmp->errors;
					$this->db->rollback();
					return -1;
				}
			}
			if ($forced_weightvar === false) {
				$weight_impact += (float) price2num($variations[$currcombattr][$currcombval]['weight']);
			}
			if ($forced_pricevar === false) {
				$price_impact[1] += (float) price2num($variations[$currcombattr][$currcombval]['price']);

				// Manage Price levels
				if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
					$multipriceslimit = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
					for ($i = 2; $i <= $multipriceslimit; $i++) {
						$price_impact[$i] += (float) price2num($variations[$currcombattr][$currcombval]['price']);
					}
				}
			}

			if ($forced_refvar === false) {
				$newproduct->ref .= getDolGlobalString('PRODUIT_ATTRIBUTES_SEPARATOR', '_') . $prodattrval->ref;
			}

			// Build the variant part of the description apart, so that replaying the creation
			// on an existing child product does not append the same block again and again.
			if ($variantdescription !== '') {
				$variantdescription .= '<br>';
			}
			$blockprefix = '<strong>'.dol_escape_htmltag($prodattr->label).':</strong> ';
			$expectedblockprefixes[] = $blockprefix;
			$variantdescription .= $blockprefix.dol_escape_htmltag($prodattrval->value);
		}

		$generateddescription = (string) $product->description;
		if ($generateddescription !== '' && $variantdescription !== '') {
			$generateddescription .= '<br>';
		}
		$generateddescription .= $variantdescription;

		// Write the description when the child carries none (the usual case of an import, where the
		// child product has been created by its own dataset), and refresh it as long as the user
		// has not modified it. Same rule as the label in updateProperties().
		// An import reads one attribute per file line, so the description written by a previous
		// line holds only part of the blocks: such a description has to be recognised as generated
		// too, otherwise the last attribute of every multi attribute variant would be lost. The
		// comparison is made block by block rather than with a pattern, so that a description
		// written by the user is never mistaken for a generated one.
		$currentdescription = (string) $newproduct->description;
		$isgenerateddescription = ($currentdescription === '' || $currentdescription === (string) $product->description || $currentdescription === $generateddescription);
		if (!$isgenerateddescription) {
			// A description generated by a previous line starts with the description of the parent
			// and is made of nothing but expected feature blocks.
			$remainder = $currentdescription;
			$prefix = (string) $product->description;
			$isgenerateddescription = true;
			if ($prefix !== '') {
				if (strpos($remainder, $prefix) === 0) {
					$remainder = (string) substr($remainder, strlen($prefix));
				} else {
					$isgenerateddescription = false;
				}
			}
			if ($isgenerateddescription) {
				$notempty = static function (string $block): bool {
					return $block !== '';
				};
				foreach (array_filter(explode('<br>', $remainder), $notempty) as $block) {
					// A block is recognised by the attribute label it opens with, not by the value
					// it holds: correcting a value by re-import must refresh the description, and
					// comparing whole blocks would classify the outdated one as user content.
					$isknownblock = false;
					foreach ($expectedblockprefixes as $blockprefix) {
						if (strpos($block, $blockprefix) === 0) {
							$isknownblock = true;
							break;
						}
					}
					if (!$isknownblock) {
						$isgenerateddescription = false;
						break;
					}
				}
			}
		}
		if ($existingProduct === false || $isgenerateddescription) {
			$newproduct->description = $generateddescription;
		}

		$newcomb->variation_price_percentage = (bool) $price_var_percent[1];
		$newcomb->variation_price = $price_impact[1];
		$newcomb->variation_weight = $weight_impact;
		// No escape here: create() and update() escape variation_ref_ext themselves.
		$newcomb->variation_ref_ext = $ref_ext;

		// Init price level
		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$multipriceslimit = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
			for ($i = 1; $i <= $multipriceslimit; $i++) {
				$productCombinationLevel = new ProductCombinationLevel($this->db);
				$productCombinationLevel->fk_product_attribute_combination = $newcomb->id;
				$productCombinationLevel->fk_price_level = $i;
				$productCombinationLevel->variation_price = $price_impact[$i];

				$productCombinationLevel->variation_price_percentage = (bool) $price_var_percent[$i] ;

				$newcomb->combination_price_levels[$i] = $productCombinationLevel;
			}
		}
		//var_dump($newcomb->combination_price_levels);

		$newproduct->weight += $weight_impact;

		// Now create the product
		//print 'Create prod '.$newproduct->ref.'<br>'."\n";
		if ($existingProduct === false) {
			//To avoid wrong information in price history log
			$newproduct->price = 0;
			$newproduct->price_ttc = 0;
			$newproduct->price_min = 0;
			$newproduct->price_min_ttc = 0;

			// A new variant must use a new barcode (not same product)
			$newproduct->barcode = -1;
			$result = $newproduct->create($user);

			if ($result < 0) {
				//In case the error is not related with an already existing product
				if ($newproduct->error != 'ErrorProductAlreadyExists') {
					$this->error = $newproduct->error;
					$this->errors = $newproduct->errors;
					$this->db->rollback();
					return -1;
				}

				/**
				 * If there is an existing combination, then we update the prices and weight
				 * Otherwise, we try adding a random number to the ref
				 */

				if ($newcomb->fk_product_child) {
					$res = $newproduct->fetch($existingCombination->fk_product_child);
				} else {
					$orig_prod_ref = $newproduct->ref;
					$i = 1;

					do {
						$newproduct->ref = $orig_prod_ref.$i;
						$res = $newproduct->create($user);

						if ($newproduct->error != 'ErrorProductAlreadyExists') {
							$this->errors[] = $newproduct->error;
							break;
						}

						$i++;
					} while ($res < 0);
				}

				if ($res < 0) {
					$this->db->rollback();
					return -1;
				}
			}
		} else {
			$result = $newproduct->update($newproduct->id, $user);
			if ($result < 0) {
				$this->db->rollback();
				return -1;
			}
		}

		$newcomb->fk_product_child = $newproduct->id;

		if ($clone_categories) {
			$clone_result = $newproduct->cloneCategories($product->id, $newproduct->id);
			if ($clone_result < 0) {
				$this->error = $newproduct->error;
				$this->errors = $newproduct->errors;
				$this->db->rollback();
				return -1;
			}
		}

		if ($newcomb->update($user) < 0) {
			$this->error = $newcomb->error;
			$this->errors = $newcomb->errors;
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		return $newproduct->id;
	}

	/**
	 * Copies all product combinations from the origin product to the destination product
	 *
	 * @param 	User 	$user	Object user
	 * @param   int     $origProductId  Origin product id
	 * @param   Product $destProduct    Destination product
	 * @return  int                     >0 OK <0 KO
	 */
	public function copyAll(User $user, $origProductId, Product $destProduct)
	{
		require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductCombination2ValuePair.class.php';

		//To prevent a loop
		if ($origProductId == $destProduct->id) {
			return -1;
		}

		$prodcomb2val = new ProductCombination2ValuePair($this->db);

		//Retrieve all product combinations
		$combinationObjects = $this->fetchAllByFkProductParent($origProductId);

		foreach ($combinationObjects as $combinationObject) {
			$combinations = array();

			foreach ($prodcomb2val->fetchByFkCombination($combinationObject->id) as $tmp_pc2v) {
				$combinations[$tmp_pc2v->fk_prod_attr] = $tmp_pc2v->fk_prod_attr_val;
			}

			$variation_price_percentage = $combinationObject->variation_price_percentage;
			$variation_price = $combinationObject->variation_price;

			if ((getDolGlobalInt('PRODUIT_MULTIPRICES') || getDolGlobalInt('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES') || getDolGlobalInt('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) && getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT') > 1) {
				$variation_price_percentage = [ ];
				$variation_price = [ ];

				foreach ($combinationObject->combination_price_levels as $productCombinationLevel) {
					$variation_price_percentage[$productCombinationLevel->fk_price_level] = $productCombinationLevel->variation_price_percentage;
					$variation_price[$productCombinationLevel->fk_price_level] = $productCombinationLevel->variation_price;
				}
			}

			if ($this->createProductCombination(
				$user,
				$destProduct,
				$combinations,
				array(),
				$variation_price_percentage,
				$variation_price,
				$combinationObject->variation_weight
			) < 0) {
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Return label for combinations
	 * @param   int 	$prod_child		id of child
	 * @return  string					combination label
	 */
	public function getCombinationLabel($prod_child)
	{
		$label = '';
		$sql = 'SELECT pav.value AS label';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'product_attribute_combination pac';
		$sql .= ' INNER JOIN '.MAIN_DB_PREFIX.'product_attribute_combination2val pac2v ON pac2v.fk_prod_combination=pac.rowid';
		$sql .= ' INNER JOIN '.MAIN_DB_PREFIX.'product_attribute_value pav ON pav.rowid=pac2v.fk_prod_attr_val';
		$sql .= ' WHERE pac.fk_product_child='.((int) $prod_child);

		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);

			$i = 0;

			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);

				if ($obj->label) {
					$label .= ' '.$obj->label;
				}
				$i++;
			}
		}
		return $label;
	}
}



/**
 * Class ProductCombinationLevel
 * Used to represent a product combination Level
 */
class ProductCombinationLevel
{
	/**
	 * Database handler
	 * @var DoliDB
	 */
	public $db;

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'product_attribute_combination_price_level';

	/**
	 * @var int		Alias of id, written by the import engine on the object it hands to the triggers
	 */
	public $rowid;

	/**
	 * @var string	Key of the import run that created or updated the row
	 */
	public $import_key;

	/**
	 * @var array<string,mixed>	Context of the current operation, set by the import engine
	 */
	public $context = array();

	/**
	 * Rowid of combination
	 * @var int
	 */
	public $id;

	/**
	 * Rowid of parent product combination
	 * @var int
	 */
	public $fk_product_attribute_combination;

	/**
	 * Combination price level
	 * @var int
	 */
	public $fk_price_level;

	/**
	 * Price variation
	 * @var float
	 */
	public $variation_price;

	/**
	 * Is the price variation a relative variation?
	 * @var bool
	 */
	public $variation_price_percentage = false;

	/**
	 * @var string error
	 */
	public $error;

	/**
	 * @var string[] array of errors
	 */
	public $errors = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Retrieves a combination level by its rowid
	 *
	 * @param int $rowid Row id
	 * @return int Return integer <0 KO, >0 OK
	 */
	public function fetch($rowid)
	{
		$sql = "SELECT rowid, fk_product_attribute_combination, fk_price_level, variation_price, variation_price_percentage";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE rowid = ".(int) $rowid;

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				return $this->fetchFormObj($obj);
			}
		}

		return -1;
	}


	/**
	 * Retrieves combination price levels
	 *
	 * @param 	int 	$fk_product_attribute_combination		Id of product combination
	 * @param 	int 	$fk_price_level 						The price level to fetch, use 0 for all
	 * @return  mixed											self[] | -1 on KO
	 */
	public function fetchAll($fk_product_attribute_combination, $fk_price_level = 0)
	{
		$result = array();

		$sql = "SELECT rowid, fk_product_attribute_combination, fk_price_level, variation_price, variation_price_percentage";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE fk_product_attribute_combination = ".intval($fk_product_attribute_combination);
		if (!empty($fk_price_level)) {
			$sql .= ' AND fk_price_level = '.intval($fk_price_level);
		}

		$res = $this->db->query($sql);
		if ($res) {
			if ($this->db->num_rows($res) > 0) {
				while ($obj = $this->db->fetch_object($res)) {
					$productCombinationLevel = new ProductCombinationLevel($this->db);
					$productCombinationLevel->fetchFormObj($obj);
					$result[$obj->fk_price_level] = $productCombinationLevel;
				}
			}
		} else {
			return -1;
		}

		return $result;
	}

	/**
	 * Assign vars form an stdclass like sql obj
	 *
	 * @param 	Object 	$obj		Object resultset
	 * @return 	int 				Return integer <0 KO, >0 OK
	 */
	public function fetchFormObj($obj)
	{
		if (!$obj) {
			return -1;
		}

		$this->id = $obj->rowid;
		$this->fk_product_attribute_combination = (int) $obj->fk_product_attribute_combination;
		$this->fk_price_level = intval($obj->fk_price_level);
		$this->variation_price = (float) $obj->variation_price;
		$this->variation_price_percentage = (bool) $obj->variation_price_percentage;

		return 1;
	}


	/**
	 * Save a price impact of a product combination for a price level
	 *
	 * @return int 		Return integer <0 KO, >0 OK
	 */
	public function save()
	{
		if (($this->id > 0 && empty($this->fk_product_attribute_combination)) || empty($this->fk_price_level)) {
			return -1;
		}

		// Check if level exist in DB before add
		if ($this->fk_product_attribute_combination > 0 && empty($this->id)) {
			$sql = "SELECT rowid id";
			$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
			$sql .= " WHERE fk_product_attribute_combination = ".(int) $this->fk_product_attribute_combination;
			$sql .= ' AND fk_price_level = '.((int) $this->fk_price_level);

			$resql = $this->db->query($sql);
			if ($resql) {
				$obj = $this->db->fetch_object($resql);
				if ($obj) {
					$this->id = $obj->id;
				}
			}
		}

		// Update
		if (!empty($this->id)) {
			$sql = 'UPDATE '.MAIN_DB_PREFIX.$this->table_element;
			$sql .= ' SET variation_price = '.(float) $this->variation_price.' , variation_price_percentage = '.intval($this->variation_price_percentage);
			$sql .= ' WHERE rowid = '.((int) $this->id);

			$res = $this->db->query($sql);
			if ($res > 0) {
				return $this->id;
			} else {
				$this->error = $this->db->error();
				$this->errors[] = $this->error;
				return -1;
			}
		} else {
			// Add
			$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
			$sql .= "fk_product_attribute_combination, fk_price_level, variation_price, variation_price_percentage";
			$sql .= ") VALUES (";
			$sql .= (int) $this->fk_product_attribute_combination;
			$sql .= ", ".intval($this->fk_price_level);
			$sql .= ", ".(float) $this->variation_price;
			$sql .= ", ".intval($this->variation_price_percentage);
			$sql .= ")";

			$res = $this->db->query($sql);
			if ($res) {
				$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
			} else {
				$this->error = $this->db->error();
				$this->errors[] = $this->error;
				return -1;
			}
		}

		return $this->id;
	}


	/**
	 * delete
	 *
	 * @return int Return integer <0 KO, >0 OK
	 */
	public function delete()
	{
		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".(int) $this->id;
		$res = $this->db->query($sql);

		return $res ? 1 : -1;
	}


	/**
	 * delete all for a combination
	 *
	 * @param 	int		$fk_product_attribute_combination	Id of combination
	 * @return 	int 										Return integer <0 KO, >0 OK
	 */
	public function deleteAllForCombination($fk_product_attribute_combination)
	{
		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE fk_product_attribute_combination = ".(int) $fk_product_attribute_combination;
		$res = $this->db->query($sql);

		return $res ? 1 : -1;
	}


	/**
	 * Clean not needed price levels for a combination
	 *
	 * @param 	int		$fk_product_attribute_combination	Id of combination
	 * @return 	int 										Return integer <0 KO, >0 OK
	 */
	public function clean($fk_product_attribute_combination)
	{
		global $conf;

		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE fk_product_attribute_combination = ".(int) $fk_product_attribute_combination;
		$sql .= " AND fk_price_level > ".(int) getDolGlobalString('PRODUIT_MULTIPRICES_LIMIT');
		$res = $this->db->query($sql);

		return $res ? 1 : -1;
	}


	/**
	 * Create new Product Combination Price level from Parent
	 *
	 * @param DoliDB 				$db						Database handler
	 * @param ProductCombination 	$productCombination		Product combination
	 * @param int					$fkPriceLevel			Price level
	 * @return ProductCombinationLevel
	 */
	public static function createFromParent(DoliDB $db, ProductCombination $productCombination, $fkPriceLevel)
	{
		$productCombinationLevel = new self($db);
		$productCombinationLevel->fk_price_level = $fkPriceLevel;
		$productCombinationLevel->fk_product_attribute_combination = $productCombination->id;
		$productCombinationLevel->variation_price = $productCombination->variation_price;
		$productCombinationLevel->variation_price_percentage = (bool) $productCombination->variation_price_percentage;

		return $productCombinationLevel;
	}
}
