<?php
/* Copyright (C) 2015       Jean-François Ferry         <jfefe@aternatik.fr>
 * Copyright (C) 2019       Maxime Kohlhaas             <maxime@atm-consulting.fr>
 * Copyright (C) 2024-2025	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France             <frederic.france@free.fr>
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

use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/mrp/class/mo.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';


/**
 * \file    htdocs/mrp/class/api_mos.class.php
 * \ingroup mrp
 * \brief   File for API management of MO.
 */

/**
 * API class for MO
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Mos extends DolibarrApi
{
	/**
	 * @var Mo {@type Mo}
	 */
	public $mo;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db, $conf;
		$this->db = $db;
		$this->mo = new Mo($this->db);
	}

	/**
	 * Get properties of a MO object
	 *
	 * Return an array with MO information
	 *
	 * @param	int		$id				ID of MO (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 *
	 * @url	GET {id}
	 * @throws	RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'read')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->mo->initAsSpecimen();
		} else {
			$result = $this->mo->fetch($id);
		}
		if ($result <= 0) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($this->mo);
	}

	/**
	 * Get categories for a MO
	 *
	 * @since	24.0.0	Initial implementation
	 *
	 * @param int    $id        ID of MO
	 * @param string $sortfield Sort field
	 * @param string $sortorder Sort order
	 * @param int    $limit     Limit for list
	 * @param int    $page      Page number
	 *
	 * @return mixed
	 *
	 * @url GET {id}/categories
	 *
	 * @throws RestException
	 * @throws RestException 404 MO not found for a user with MO read permission
	 */
	public function getCategories($id, $sortfield = "s.rowid", $sortorder = 'ASC', $limit = 0, $page = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (DolibarrApiAccess::$user->hasRight('mrp', 'read')) {
			$result = $this->mo->fetch($id);
			if ($result <= 0 || !DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
				throw new RestException(404, 'MO not found');
			}
		}

		$categories = new Categorie($this->db);

		$result = $categories->getListForItem($id, Categorie::TYPE_MO, $sortfield, $sortorder, $limit, $page);

		if ($result < 0) {
			throw new RestException(503, 'Error when retrieve category list : ' . implode(',', array_merge(array($categories->error), $categories->errors)));
		}

		return $result;
	}


	/**
	 * List Mos
	 *
	 * Get a list of MOs
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string		   $sortfield			Sort field
	 * @param string		   $sortorder			Sort order
	 * @param int			   $limit				Limit for list
	 * @param int			   $page				Page number
	 * @param string           $sqlfilters          Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string		   $properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param int			$count					Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array                               Array of order objects
	 * @phan-return Mo[]|array{count:int}
	 * @phpstan-return Mo[]|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'read')) {
			throw new RestException(403);
		}

		$obj_ret = array();
		$tmpobject = new Mo($this->db);

		$socid = DolibarrApiAccess::$user->socid ?: 0;

		// Mo::$fields has a 'fk_soc' field, so the list is restricted on the thirdparty

		// If the internal user must only see his customers, force searching by him
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir') && !$socid) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX.$tmpobject->table_element." AS t";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX.$tmpobject->table_element."_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= " WHERE 1 = 1";
		if ($tmpobject->ismultientitymanaged) {
			$sql .= ' AND t.entity IN ('.getEntity($tmpobject->element).')';
		}
		if ($socid) {
			$sql .= " AND t.fk_soc = ".((int) $socid);
		}
		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				// t.fk_soc is optional on Mo (a manufacturing order is not necessarily linked to a thirdparty), so a Mo with no
				// thirdparty is not restricted by sales representative visibility (there is no customer data to protect on it).
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', (int) $search_sale, 0, 1);
			}
		}
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		// Return only the number of records matching the filters
		if ($count) {
			return $this->_getCountOfRecords($sql);
		}

		$sql .= $this->db->order($sortfield, $sortorder);
		if ($limit) {
			if ($page < 0) {
				$page = 0;
			}
			$offset = $limit * $page;

			$sql .= $this->db->plimit($limit + 1, $offset);
		}

		$result = $this->db->query($sql);
		if ($result) {
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$tmp_object = new Mo($this->db);
				if ($tmp_object->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($tmp_object), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve MO list');
		}

		return $obj_ret;
	}

	/**
	 * Create MO object
	 *
	 * @param array $request_data   Request datas
	 * @phan-param ?array<string,string>    $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return int  ID of MO
	 *
	 * @throws	RestException
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'write')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->mo->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$this->mo->$field = $this->_checkValForAPI($field, $value, $this->mo);
		}

		// Check permission on the thirdparty the new MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->checkRefNumbering();

		$result = $this->mo->create(DolibarrApiAccess::$user);
		//var_dump($result);exit;
		if ($result < 0) {
			throw new RestException(500, "Error creating MO", array_merge(array($this->mo->error), $this->mo->errors));
		}

		return $this->mo->id;
	}

	/**
	 * Update MO
	 *
	 * @param 	int   	$id             	Id of MO to update
	 * @param 	array 	$request_data   	Datas
	 * @phan-param ?array<string,string>    $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'write')) {
			throw new RestException(403);
		}

		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->mo->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->mo->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->mo);
				}
				continue;
			}

			if ($field == 'fk_soc' && (int) $value > 0 && !DolibarrApi::_checkAccessToResource('societe', (int) $value)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}

			$this->mo->$field = $this->_checkValForAPI($field, $value, $this->mo);
		}

		$this->checkRefNumbering();

		if ($this->mo->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->mo->errorsToString());
		}
	}

	/**
	 * Validate MO
	 *
	 * @param   int $id             MO ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 * @return  Object              Object with cleaned properties
	 *
	 * @url POST    {id}/validate
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function validate($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'write')) {
			throw new RestException(403);
		}

		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->mo->validate(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating MO: '.$this->mo->errorsToString());
		}
		$result = $this->mo->fetch($id);

		return $this->_cleanObjectDatas($this->mo);
	}

	/**
	 * Close=Confirm Produced MO
	 *
	 * @param   int $id             MO ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 * @return  Object              Object with cleaned properties
	 *
	 * @url POST    {id}/confirmproduced
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function confirmProduced($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'write')) {
			throw new RestException(403);
		}

		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->mo->setStatut($this->mo::STATUS_PRODUCED, 0, '', 'MRP_MO_PRODUCED');
		if ($result < 0) {
			throw new RestException(500, 'Error when setting MO Produced: '.$this->mo->errorsToString());
		}
		$result = $this->mo->fetch($id);

		return $this->_cleanObjectDatas($this->mo);
	}

	/**
	 * Delete MO
	 *
	 * @param   int     $id   MO ID
	 * @return  array
	 * @phan-return array<string,array{code:int,message:string}>
	 * @phpstan-return array<string,array{code:int,message:string}>
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('mrp', 'delete')) {
			throw new RestException(403);
		}
		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!$this->mo->delete(DolibarrApiAccess::$user)) {
			throw new RestException(500, 'Error when deleting MO : '.$this->mo->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'MO deleted'
			)
		);
	}


	/**
	 * Produce and consume all
	 *
	 * - If arraytoconsume and arraytoproduce are both filled, this fill an empty MO with the lines to consume and produce and record the consumption and production.
	 * - If arraytoconsume and arraytoproduce are not provided, it consumes and produces all existing lines.
	 *
	 * Example:
	 * {
	 *   "inventorylabel": "Produce and consume using API",
	 *   "inventorycode": "PRODUCEAPI-YY-MM-DD",
	 *   "autoclose": 1,
	 *   "arraytoconsume": [
	 *       "objectid": 123, -- ID_of_product
	 *       "qty": "2",
	 *       "fk_warehouse": "789"
	 *   ],
	 *   "arraytoproduce": [
	 *       "objectid": 456, -- ID_of_product
	 *       "qty": "1",
	 *       "fk_warehouse": "789"
	 *   ]
	 * }
	 *
	 * @param int       $id				ID of state
	 * @param array		$request_data   Request datas
	 * @phan-param ?array<string,string>    $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url     POST {id}/produceandconsumeall
	 *
	 * @return int  ID of MO
	 */
	public function produceAndConsumeAll($id, $request_data = null)
	{
		global $langs;

		$error = 0;

		if (!DolibarrApiAccess::$user->hasRight('mrp', 'write')) {
			throw new RestException(403, 'Not enough permission');
		}
		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->mo->status != Mo::STATUS_VALIDATED && $this->mo->status != Mo::STATUS_INPROGRESS) {
			throw new RestException(405, 'Error bad status of MO');
		}

		// Code for consume and produce...
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
		require_once DOL_DOCUMENT_ROOT.'/mrp/lib/mrp_mo.lib.php';

		$stockmove = new MouvementStock($this->db);

		$labelmovement = '';
		$codemovement = '';
		$autoclose = 1;
		$arraytoconsume = array();
		$arraytoproduce = array();

		foreach ($request_data as $field => $value) {
			if ($field == 'inventorylabel') {
				$labelmovement = $value;
			}
			if ($field == 'inventorycode') {
				$codemovement = $value;
			}
			if ($field == 'autoclose') {
				$autoclose = $value;
			}
			if ($field == 'arraytoconsume') {
				$arraytoconsume = $value;
			}
			if ($field == 'arraytoproduce') {
				$arraytoproduce = $value;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$stockmove->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
		}

		if (empty($labelmovement)) {
			throw new RestException(500, "Field inventorylabel not provided");
		}
		if (empty($codemovement)) {
			throw new RestException(500, "Field inventorycode not provided");
		}

		$consumptioncomplete = true;
		$productioncomplete = true;

		if (!empty($arraytoconsume) && !empty($arraytoproduce)) {
			$pos = 0;
			$arrayofarrayname = array("arraytoconsume", "arraytoproduce");
			foreach ($arrayofarrayname as $arrayname) {
				foreach (${$arrayname} as $value) {
					$tmpproduct = new Product($this->db);
					if (empty($value["objectid"])) {
						throw new RestException(500, "Field objectid required in ".$arrayname);
					}
					$tmpproduct->fetch($value["objectid"]);
					if (empty($value["qty"])) {
						throw new RestException(500, "Field qty required in ".$arrayname);
					}
					if ($value["qty"] != 0) {
						$qtytoprocess = $value["qty"];
						if (isset($value["fk_warehouse"])) {	// If there is a warehouse to set
							if (!($value["fk_warehouse"] > 0)) {	// If there is no warehouse set.
								$error++;
								throw new RestException(500, "Field fk_warehouse must be > 0 in ".$arrayname);
							}
							if ($tmpproduct->status_batch) {
								$error++;
								throw new RestException(500, "Product ".$tmpproduct->ref."must be in batch");
							}
						}
						$idstockmove = 0;
						if (!$error && $value["fk_warehouse"] > 0) {
							// Record consumption to do and stock movement
							$id_product_batch = 0;

							$stockmove->setOrigin($this->mo->element, $this->mo->id);

							// Record the stock movement first: the line below stores its ID, and
							// llx_mrp_production.fk_stock_movement is a foreign key on llx_stock_mouvement.
							if ($arrayname == 'arraytoconsume') {
								$idstockmove = $stockmove->livraison(DolibarrApiAccess::$user, $value["objectid"], $value["fk_warehouse"], $qtytoprocess, 0, $labelmovement, dol_now(), '', '', '', $id_product_batch, $codemovement);
							} else {
								$idstockmove = $stockmove->reception(DolibarrApiAccess::$user, $value["objectid"], $value["fk_warehouse"], $qtytoprocess, 0, $labelmovement, '', '', '', dol_now(), $id_product_batch, $codemovement);
							}
							if ($idstockmove < 0) {
								$error++;
								throw new RestException(500, $stockmove->errorsToString());
							}

							$moline = new MoLine($this->db);
							$moline->fk_mo = $this->mo->id;
							$moline->position = $pos;
							$moline->fk_product = $value["objectid"];
							$moline->fk_warehouse = (int) $value["fk_warehouse"];
							$moline->qty = $qtytoprocess;
							$moline->batch = '';
							$moline->role = ($arrayname == 'arraytoconsume' ? 'toproduce' : 'toconsume');
							$moline->fk_mrp_production = 0;
							$moline->fk_stock_movement = $idstockmove > 0 ? $idstockmove : null;
							$moline->fk_user_creat = DolibarrApiAccess::$user->id;

							$resultmoline = $moline->create(DolibarrApiAccess::$user);
							if ($resultmoline <= 0) {
								$error++;
								throw new RestException(500, $moline->errorsToString());
							}
						}
						if (!$error) {
							// Record consumption done
							$moline = new MoLine($this->db);
							$moline->fk_mo = $this->mo->id;
							$moline->position = $pos;
							$moline->fk_product = $value["objectid"];
							$moline->fk_warehouse = $value["fk_warehouse"];
							$moline->qty = $qtytoprocess;
							$moline->batch = '';
							if ($arrayname == "arraytoconsume") {
								$moline->role = 'consumed';
							} else {
								$moline->role = 'produced';
							}
							$moline->fk_mrp_production = 0;
							$moline->fk_stock_movement = $idstockmove > 0 ? $idstockmove : null;
							$moline->fk_user_creat = DolibarrApiAccess::$user->id;

							$resultmoline = $moline->create(DolibarrApiAccess::$user);
							if ($resultmoline <= 0) {
								$error++;
								throw new RestException(500, $moline->errorsToString());
							}

							$pos++;
						}
					}
				}
			}
			if (!$error) {
				if ($autoclose <= 0) {
					$consumptioncomplete = false;
					$productioncomplete = false;
				}
			}
		} else {
			$pos = 0;
			foreach ($this->mo->lines as $line) {
				if ($line->role == 'toconsume') {
					$tmpproduct = new Product($this->db);
					$tmpproduct->fetch($line->fk_product);
					if ($line->qty != 0) {
						$qtytoprocess = $line->qty;
						if (isset($line->fk_warehouse)) {	// If there is a warehouse to set
							if (!($line->fk_warehouse > 0)) {	// If there is no warehouse set.
								$langs->load("errors");
								$error++;
								throw new RestException(500, $langs->trans("ErrorFieldRequiredForProduct", $langs->transnoentitiesnoconv("Warehouse"), (string) $tmpproduct->ref));
							}
							if ($tmpproduct->status_batch) {
								$langs->load("errors");
								$error++;
								throw new RestException(500, $langs->trans("ErrorFieldRequiredForProduct", $langs->transnoentitiesnoconv("Batch"), (string) $tmpproduct->ref));
							}
						}
						$idstockmove = 0;
						if (!$error && $line->fk_warehouse > 0) {
							// Record stock movement
							$id_product_batch = 0;
							$stockmove->origin_type = 'mo';
							$stockmove->origin_id = $this->mo->id;
							if ($qtytoprocess >= 0) {
								$idstockmove = $stockmove->livraison(DolibarrApiAccess::$user, $line->fk_product, (int) $line->fk_warehouse, $qtytoprocess, 0, $labelmovement, dol_now(), '', '', '', $id_product_batch, $codemovement);
							} else {
								$idstockmove = $stockmove->reception(DolibarrApiAccess::$user, $line->fk_product, (int) $line->fk_warehouse, $qtytoprocess * -1, 0, $labelmovement, '', '', '', dol_now(), $id_product_batch, $codemovement);
							}
							if ($idstockmove < 0) {
								$error++;
								throw new RestException(500, $stockmove->errorsToString());
							}
						}
						if (!$error) {
							// Record consumption
							$moline = new MoLine($this->db);
							$moline->fk_mo = $this->mo->id;
							$moline->position = $pos;
							$moline->fk_product = $line->fk_product;
							$moline->fk_warehouse = $line->fk_warehouse;
							$moline->qty = $qtytoprocess;
							$moline->batch = '';
							$moline->role = 'consumed';
							$moline->fk_mrp_production = $line->id;
							$moline->fk_stock_movement = $idstockmove;
							$moline->fk_user_creat = DolibarrApiAccess::$user->id;

							$resultmoline = $moline->create(DolibarrApiAccess::$user);
							if ($resultmoline <= 0) {
								$error++;
								throw new RestException(500, $moline->errorsToString());
							}

							$pos++;
						}
					}
				}
			}
			$pos = 0;
			foreach ($this->mo->lines as $line) {
				if ($line->role == 'toproduce') {
					$tmpproduct = new Product($this->db);
					$tmpproduct->fetch($line->fk_product);
					if ($line->qty != 0) {
						$qtytoprocess = $line->qty;
						if (isset($line->fk_warehouse)) {	// If there is a warehouse to set
							if (!($line->fk_warehouse > 0)) {	// If there is no warehouse set.
								$langs->load("errors");
								$error++;
								throw new RestException(500, $langs->trans("ErrorFieldRequiredForProduct", $langs->transnoentitiesnoconv("Warehouse"), (string) $tmpproduct->ref));
							}
							if ($tmpproduct->status_batch) {
								$langs->load("errors");
								$error++;
								throw new RestException(500, $langs->trans("ErrorFieldRequiredForProduct", $langs->transnoentitiesnoconv("Batch"), (string) $tmpproduct->ref));
							}
						}
						$idstockmove = 0;
						if (!$error && $line->fk_warehouse > 0) {
							// Record stock movement
							$id_product_batch = 0;
							$stockmove->origin_type = 'mo';
							$stockmove->origin_id = $this->mo->id;
							if ($qtytoprocess >= 0) {
								// Entering the produced goods into stock is the only movement that may carry
								// a value: the manufacturing cost of one unit, that is the sum of qty * unit
								// cost over the lines to consume, divided by the quantity produced. Unit cost
								// follows the same priority chain as the web UI: cost_price, then pmp, then
								// the lowest supplier price. Computed here, inside the stock entry branch, so
								// it can never reach a stock exit.
								$mfgcost = 0;
								foreach ($this->mo->lines as $consumedline) {
									if ($consumedline->role == 'toconsume') {
										$consumedproduct = new Product($this->db);
										$consumedproduct->fetch($consumedline->fk_product);
										$consumedcost = price2num(is_null($consumedproduct->cost_price) ? $consumedproduct->pmp : $consumedproduct->cost_price);
										if (empty($consumedcost)) {
											require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
											$productFournisseur = new ProductFournisseur($this->db);
											if ($productFournisseur->find_min_price_product_fournisseur($consumedline->fk_product, $consumedline->qty) > 0) {
												$consumedcost = $productFournisseur->fourn_unitprice;
											}
										}
										$mfgcost += price2num(($consumedline->qty * $consumedcost) / ($this->mo->qty > 0 ? $this->mo->qty : 1), 'MU');
									}
								}
								$mfgcost = (float) price2num($mfgcost, 'MU');
								$idstockmove = $stockmove->reception(DolibarrApiAccess::$user, $line->fk_product, (int) $line->fk_warehouse, $qtytoprocess, $mfgcost, $labelmovement, '', '', '', dol_now(), $id_product_batch, $codemovement);
							} else {
								$idstockmove = $stockmove->livraison(DolibarrApiAccess::$user, $line->fk_product, (int) $line->fk_warehouse, $qtytoprocess * -1, 0, $labelmovement, dol_now(), '', '', '', $id_product_batch, $codemovement);
							}
							if ($idstockmove < 0) {
								$error++;
								throw new RestException(500, $stockmove->errorsToString());
							}
						}
						if (!$error) {
							// Record consumption
							$moline = new MoLine($this->db);
							$moline->fk_mo = $this->mo->id;
							$moline->position = $pos;
							$moline->fk_product = $line->fk_product;
							$moline->fk_warehouse = $line->fk_warehouse;
							$moline->qty = $qtytoprocess;
							$moline->batch = '';
							$moline->role = 'produced';
							$moline->fk_mrp_production = $line->id;
							$moline->fk_stock_movement = $idstockmove;
							$moline->fk_user_creat = DolibarrApiAccess::$user->id;

							$resultmoline = $moline->create(DolibarrApiAccess::$user);
							if ($resultmoline <= 0) {
								$error++;
								throw new RestException(500, $moline->errorsToString());
							}

							$pos++;
						}
					}
				}
			}

			if (!$error) {
				if ($autoclose > 0) {
					foreach ($this->mo->lines as $line) {
						if ($line->role == 'toconsume') {
							$arrayoflines = $this->mo->fetchLinesLinked('consumed', $line->id);
							$alreadyconsumed = 0;
							foreach ($arrayoflines as $line2) {
								$alreadyconsumed += $line2['qty'];
							}

							if ($alreadyconsumed < $line->qty) {
								$consumptioncomplete = false;
							}
						}
						if ($line->role == 'toproduce') {
							$arrayoflines = $this->mo->fetchLinesLinked('produced', $line->id);
							$alreadyproduced = 0;
							foreach ($arrayoflines as $line2) {
								$alreadyproduced += $line2['qty'];
							}

							if ($alreadyproduced < $line->qty) {
								$productioncomplete = false;
							}
						}
					}
				} else {
					$consumptioncomplete = false;
					$productioncomplete = false;
				}
			}
		}

		// Update status of MO
		dol_syslog("consumptioncomplete = ".json_encode($consumptioncomplete)." productioncomplete = ".json_encode($productioncomplete));
		if ($consumptioncomplete && $productioncomplete) {
			$result = $this->mo->setStatut(Mo::STATUS_PRODUCED, 0, '', 'MRP_MO_PRODUCED');
		} else {
			$result = $this->mo->setStatut(Mo::STATUS_INPROGRESS, 0, '', 'MRP_MO_PRODUCED');
		}
		if ($result <= 0) {
			throw new RestException(500, $this->mo->errorsToString());
		}

		return $this->mo->id;
	}

	/**
	 * Produce and consume
	 *
	 * Example:
	 * {
	 *   "inventorylabel": "Produce and consume using API",
	 *   "inventorycode": "PRODUCEAPI-YY-MM-DD",
	 *   "autoclose": 1,
	 *   "arraytoconsume": [
	 *     {
	 *       "objectid": "123",  -- rowid of MoLine
	 *       "qty": "2",
	 *       "fk_warehouse": "789" -- "0" or empty, if stock change is disabled.
	 *     }
	 *   ],
	 *   "arraytoproduce": [
	 *     {
	 *       "objectid": "456",  -- rowid of MoLine
	 *       "qty": "1",
	 *       "fk_warehouse": "789",
	 *       "pricetoproduce": "12.3"  -- optional
	 *     }
	 *   ]
	 * }
	 *
	 * @param int       $id				ID of state
	 * @param array		$request_data   Request datas
	 * @phan-param ?array<string,string>    $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url     POST {id}/produceandconsume
	 *
	 * @return int  ID of MO
	 */
	public function produceAndConsume($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight("mrp", "write")) {
			throw new RestException(403, 'Not enough permission');
		}
		$result = $this->mo->fetch($id);
		if (!$result) {
			throw new RestException(404, 'MO not found');
		}

		if (!DolibarrApi::_checkAccessToResource('mrp', $this->mo->id, 'mrp_mo')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check permission on the thirdparty the MO is linked to
		if ($this->mo->fk_soc > 0 && !DolibarrApi::_checkAccessToResource('societe', $this->mo->fk_soc)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->mo->status != Mo::STATUS_VALIDATED && $this->mo->status != Mo::STATUS_INPROGRESS) {
			throw new RestException(405, 'Error bad status of MO');
		}

		// Code for consume and produce...
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
		require_once DOL_DOCUMENT_ROOT.'/mrp/lib/mrp_mo.lib.php';

		$stockmove = new MouvementStock($this->db);

		$labelmovement = '';
		$codemovement = '';
		$autoclose = 1;
		$arraytoconsume = array();
		$arraytoproduce = array();

		foreach ($request_data as $field => $value) {
			if ($field == 'inventorylabel') {
				$labelmovement = $value;
			}
			if ($field == 'inventorycode') {
				$codemovement = $value;
			}
			if ($field == 'autoclose') {
				$autoclose = $value;
			}
			if ($field == 'arraytoconsume') {
				$arraytoconsume = $value;
			}
			if ($field == 'arraytoproduce') {
				$arraytoproduce = $value;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$stockmove->context['caller'] = $request_data['caller'];
				continue;
			}
		}

		if (empty($labelmovement)) {
			throw new RestException(500, "Field inventorylabel not provided");
		}
		if (empty($codemovement)) {
			throw new RestException(500, "Field inventorycode not provided");
		}

		$this->db->begin();

		$pos = 0;
		$arrayofarrayname = array("arraytoconsume", "arraytoproduce");
		foreach ($arrayofarrayname as $arrayname) {
			foreach (${$arrayname} as $value) {
				if (empty($value["objectid"])) {
					throw new RestException(500, "Field objectid required in " . $arrayname);
				}

				$molinetoprocess = new MoLine($this->db);
				$tmpmolineid = $molinetoprocess->fetch($value["objectid"]);
				if ($tmpmolineid <= 0) {
					throw new RestException(500, "MoLine with rowid " . $value["objectid"] . " not exist.");
				}

				$tmpproduct = new Product($this->db);
				$tmpproduct->fetch($molinetoprocess->fk_product);
				if ($tmpproduct->status_batch) {
					throw new RestException(500, "Product " . $tmpproduct->ref . " must be in batch, this API can't handle it currently.");
				}

				if (empty($value["qty"]) && $value["qty"] != 0) {
					throw new RestException(500, "Field qty with lower or higher then 0 required in " . $arrayname);
				}
				$qtytoprocess = $value["qty"];

				$fk_warehousetoprocess = 0;
				if ($molinetoprocess->disable_stock_change == false) {
					if (isset($value["fk_warehouse"])) {    // If there is a warehouse to set
						if (!($value["fk_warehouse"] > 0)) {    // If there is no warehouse set.
							throw new RestException(500, "Field fk_warehouse required in " . $arrayname);
						}
					}
					$fk_warehousetoprocess = (int) $value["fk_warehouse"];
				}

				$pricetoproduce = 0;
				if (isset($value["pricetoproduce"])) {    // If there is a price to produce set.
					if ($value["pricetoproduce"] > 0) {    // Only use prices grater then 0.
						$pricetoproduce = $value["pricetoproduce"];
					}
				}

				$idstockmove = 0;

				if ($molinetoprocess->disable_stock_change == false) {
					// Record stock movement
					$id_product_batch = 0;
					$stockmove->origin_type = 'mo';
					$stockmove->origin_id = $this->mo->id;
					if ($arrayname == "arraytoconsume") {
						if ($qtytoprocess >= 0) {
							$idstockmove = $stockmove->livraison(DolibarrApiAccess::$user, $molinetoprocess->fk_product, $fk_warehousetoprocess, $qtytoprocess, 0, $labelmovement, dol_now(), '', '', '', $id_product_batch, $codemovement);
						} else {
							$idstockmove = $stockmove->reception(DolibarrApiAccess::$user, $molinetoprocess->fk_product, $fk_warehousetoprocess, $qtytoprocess * -1, 0, $labelmovement, '', '', '', dol_now(), $id_product_batch, $codemovement);
						}
					} else {
						if ($qtytoprocess >= 0) {
							$idstockmove = $stockmove->reception(DolibarrApiAccess::$user, $molinetoprocess->fk_product, $fk_warehousetoprocess, $qtytoprocess, $pricetoproduce, $labelmovement, '', '', '', dol_now(), $id_product_batch, $codemovement);
						} else {
							$idstockmove = $stockmove->livraison(DolibarrApiAccess::$user, $molinetoprocess->fk_product, $fk_warehousetoprocess, $qtytoprocess * -1, 0, $labelmovement, dol_now(), '', '', '', $id_product_batch, $codemovement);
						}
					}
					if ($idstockmove <= 0) {
						throw new RestException(500, $stockmove->errorsToString());
					}
				}

				// Record consumption
				$moline = new MoLine($this->db);
				$moline->fk_mo = $this->mo->id;
				$moline->position = $pos;
				$moline->fk_product = $tmpproduct->id;
				$moline->fk_warehouse = $idstockmove > 0 ? $fk_warehousetoprocess : null;
				$moline->qty = $qtytoprocess;
				$moline->batch = '';
				$moline->fk_mrp_production = $molinetoprocess->id;
				$moline->fk_stock_movement = $idstockmove > 0 ? $idstockmove : null;
				$moline->fk_user_creat = DolibarrApiAccess::$user->id;

				if ($arrayname == "arraytoconsume") {
					$moline->role = 'consumed';
				} else {
					$moline->role = 'produced';
				}

				$resultmoline = $moline->create(DolibarrApiAccess::$user);
				if ($resultmoline <= 0) {
					throw new RestException(500, $moline->errorsToString());
				}

				$pos++;
			}
		}

		$consumptioncomplete = true;
		$productioncomplete = true;

		if ($autoclose > 0) {
			// Refresh Lines after consumptions.
			$this->mo->fetchLines();

			foreach ($this->mo->lines as $line) {
				if ($line->role == 'toconsume') {
					$arrayoflines = $this->mo->fetchLinesLinked('consumed', $line->id);
					$alreadyconsumed = 0;
					foreach ($arrayoflines as $line2) {
						$alreadyconsumed += $line2['qty'];
					}

					if ($alreadyconsumed < $line->qty) {
						$consumptioncomplete = false;
					}
				}
				if ($line->role == 'toproduce') {
					$arrayoflines = $this->mo->fetchLinesLinked('produced', $line->id);
					$alreadyproduced = 0;
					foreach ($arrayoflines as $line2) {
						$alreadyproduced += $line2['qty'];
					}

					if ($alreadyproduced < $line->qty) {
						$productioncomplete = false;
					}
				}
			}
		} else {
			$consumptioncomplete = false;
			$productioncomplete = false;
		}

		// Update status of MO
		dol_syslog("consumptioncomplete = " . (string) $consumptioncomplete . " productioncomplete = " . (string) $productioncomplete);
		//var_dump("consumptioncomplete = ".$consumptioncomplete." productioncomplete = ".$productioncomplete);
		if ($consumptioncomplete && $productioncomplete) {
			$result = $this->mo->setStatut(Mo::STATUS_PRODUCED, 0, '', 'MRP_MO_PRODUCED');
		} else {
			$result = $this->mo->setStatut(Mo::STATUS_INPROGRESS, 0, '', 'MRP_MO_PRODUCED');
		}
		if ($result <= 0) {
			throw new RestException(500, $this->mo->errorsToString());
		}

		$this->db->commit();
		return $this->mo->id;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Object  $object			Object to clean
	 * @return  Object					Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->rowid);
		unset($object->canvas);

		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->statut);
		unset($object->state);
		unset($object->state_id);
		unset($object->state_code);
		unset($object->region);
		unset($object->region_code);
		unset($object->country);
		unset($object->country_id);
		unset($object->country_code);
		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);
		unset($object->fk_account);
		unset($object->comments);
		unset($object->note);
		unset($object->mode_reglement_id);
		unset($object->cond_reglement_id);
		unset($object->cond_reglement);
		unset($object->shipping_method_id);
		unset($object->fk_incoterms);
		unset($object->label_incoterms);
		unset($object->location_incoterms);

		// If object has lines, remove $db property
		if (isset($object->lines) && is_array($object->lines) && count($object->lines) > 0) {
			$nboflines = count($object->lines);
			for ($i = 0; $i < $nboflines; $i++) {
				$this->_cleanObjectDatas($object->lines[$i]);

				unset($object->lines[$i]->lines);
				unset($object->lines[$i]->note);
			}
		}

		return $object;
	}

	/**
	 * Validate fields before creating or updating an object
	 *
	 * @param ?array<null|int|float|string> $data   Data to validate
	 * @return array<string,null|int|float|string>
	 *
	 * @throws	RestException
	 */
	private function _validate($data)
	{
		$myobject = array();
		foreach ($this->mo->fields as $field => $propfield) {
			if (in_array($field, array('rowid', 'entity', 'date_creation', 'tms', 'fk_user_creat')) || empty($propfield['notnull']) || $propfield['notnull'] != 1) {
				continue; // Not a mandatory field
			}
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$myobject[$field] = $data[$field];
		}
		return $myobject;
	}

	/**
	 * Validate the ref field and get the next Number if it's necessary.
	 *
	 * @return void
	 */
	private function checkRefNumbering()
	{
		$ref = substr($this->mo->ref, 1, 4);
		if ($this->mo->status > 0 && $ref == 'PROV') {
			throw new RestException(400, "Wrong naming scheme '(PROV%)' is only allowed on 'DRAFT' status. For automatic increment use 'auto' on the 'ref' field.");
		}

		if (strtolower($this->mo->ref) == 'auto') {
			if (empty($this->mo->id) && $this->mo->status == 0) {
				$this->mo->ref = ''; // 'ref' will auto incremented with '(PROV' + newID + ')'
			} else {
				$this->mo->fetch_product();
				$numref = $this->mo->getNextNumRef($this->mo->product);
				$this->mo->ref = $numref;
			}
		}
	}
}
