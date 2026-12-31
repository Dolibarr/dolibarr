<?php
/* Copyright (C) 2015   Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016   Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2025		MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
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

require_once DOL_DOCUMENT_ROOT.'/supplier_proposal/class/supplier_proposal.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';


/**
 * API class for supplier proposal
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class SupplierProposals extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'socid'
	);

	/**
	 * @var SupplierProposal {@type SupplierProposal}
	 */
	public $supplier_proposal;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->supplier_proposal = new SupplierProposal($this->db);
	}

	/**
	 * Delete commercial proposal
	 *
	 * @param   int     $id         Supplier proposal ID
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'supprimer')) {
			throw new RestException(403);
		}
		$result = $this->supplier_proposal->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier Proposal not found');
		}

		if (!DolibarrApi::_checkAccessToResource('supplier_proposal', $this->supplier_proposal->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!$this->supplier_proposal->delete(DolibarrApiAccess::$user)) {
			throw new RestException(500, 'Error when delete Supplier Proposal : '.$this->supplier_proposal->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Supplier Proposal deleted'
			)
		);
	}

	/**
	 * Get properties of a supplier proposal (price request) object
	 *
	 * Return an array with supplier proposal information
	 *
	 * @param       int         $id         ID of supplier proposal (use 0 to get a specimen record)
	 * @return		Object					Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->supplier_proposal->initAsSpecimen();
		} else {
			$result = $this->supplier_proposal->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'Supplier Proposal not found');
		}

		if (!DolibarrApi::_checkAccessToResource('supplier_proposal', $this->supplier_proposal->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->supplier_proposal->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->supplier_proposal);
	}

	/**
	 * Create supplier proposal (price request) object
	 *
	 * @param   array   $request_data   Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return  int     ID of supplier proposal
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->supplier_proposal->context['caller'] = $request_data['caller'];
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				$this->supplier_proposal->fetch_optionals();	// To force the load of the extrafields definition by fetch_name_optionals_label()

				foreach ($value as $index => $val) {
					$this->supplier_proposal->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->supplier_proposal);
				}
				continue;
			}
			$this->supplier_proposal->$field = $this->_checkValForAPI($field, $value, $this->supplier_proposal);
		}

		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->propal->lines = $lines;
		}*/

		if ($this->supplier_proposal->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating supplier proposal", array_merge(array($this->supplier_proposal->error), $this->supplier_proposal->errors));
		}

		return $this->supplier_proposal->id;
	}

	/**
	 * Update supplier proposal general fields (won't touch lines of supplier proposal)
	 *
	 * @param	int		$id             Id of supplier proposal to update
	 * @param	array	$request_data   Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object					Object with cleaned properties
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->supplier_proposal->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier proposal not found');
		}

		if (!DolibarrApi::_checkAccessToResource('supplier_proposal', $this->supplier_proposal->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->supplier_proposal->context['caller'] = $request_data['caller'];
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->supplier_proposal->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->supplier_proposal);
				}
				continue;
			}
			$this->supplier_proposal->$field = $this->_checkValForAPI($field, $value, $this->supplier_proposal);
		}

		if ($this->supplier_proposal->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->supplier_proposal->errorsToString());
		}
	}

	/**
	 * Add a line to a supplier proposal (price request)
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier proposal to update
	 * @param array $request_data   Supplier proposal line data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	POST {id}/line
	 *
	 * @return int
	 *
	 * @throws	RestException
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->supplier_proposal->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier proposal not found');
		}

		if (!DolibarrApi::_checkAccessToResource('supplier_proposal', $this->supplier_proposal->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		$request_data->desc = sanitizeVal($request_data->desc, 'restricthtml');
		$request_data->label = sanitizeVal($request_data->label);

		$updateRes = $this->supplier_proposal->addline(
			$request_data->desc,
			$request_data->subprice,
			$request_data->qty,
			$request_data->tva_tx,
			$request_data->localtax1_tx,
			$request_data->localtax2_tx,
			$request_data->fk_product,
			$request_data->remise_percent,
			$request_data->price_base_type ? $request_data->price_base_type : 'HT',
			$request_data->subprice,
			$request_data->info_bits,
			$request_data->product_type,
			$request_data->rang,
			$request_data->special_code,
			$request_data->fk_parent_line,
			$request_data->fk_fournprice,
			$request_data->pa_ht,
			$request_data->label,
			$request_data->array_options,
			$request_data->ref_fourn,
			$request_data->fk_unit,
			$request_data->origin,
			$request_data->origin_id,
			$request_data->multicurrency_subprice,
			$request_data->date_start,
			$request_data->date_end
		);

		if ($updateRes > 0) {
			return $updateRes;
		} else {
			throw new RestException(400, $this->supplier_proposal->errorsToString());
		}
	}

	/**
	 * Update a line of a supplier proposal
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int				$id					Id of supplier proposal
	 * @param	int				$lineid				Id of line to update
	 * @param	array			$request_data		Fields of the line to change
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return  Object								Object with cleaned properties
	 *
	 * @url	PUT {id}/lines/{lineid}
	 *
	 * @throws	RestException
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		$line = $this->_fetchDraftLine($id, $lineid);

		$this->supplier_proposal->fetch_thirdparty();

		$request_data = (object) $request_data;

		if (isset($request_data->desc)) {
			$request_data->desc = sanitizeVal($request_data->desc, 'restricthtml');
		}
		if (isset($request_data->label)) {
			$request_data->label = sanitizeVal($request_data->label);
		}

		// The price in foreign currency takes priority over subprice, so don't keep the old one when a new subprice is provided
		$multicurrency_subprice = isset($request_data->subprice) ? 0 : $line->multicurrency_subprice;

		$updateRes = $this->supplier_proposal->updateline(
			$lineid,
			isset($request_data->subprice) ? $request_data->subprice : $line->subprice,
			isset($request_data->qty) ? $request_data->qty : $line->qty,
			isset($request_data->remise_percent) ? $request_data->remise_percent : $line->remise_percent,
			isset($request_data->tva_tx) ? $request_data->tva_tx : $line->tva_tx,
			isset($request_data->localtax1_tx) ? $request_data->localtax1_tx : $line->localtax1_tx,
			isset($request_data->localtax2_tx) ? $request_data->localtax2_tx : $line->localtax2_tx,
			isset($request_data->desc) ? $request_data->desc : $line->desc,
			isset($request_data->price_base_type) ? $request_data->price_base_type : 'HT',
			isset($request_data->info_bits) ? $request_data->info_bits : $line->info_bits,
			isset($request_data->special_code) ? $request_data->special_code : $line->special_code,
			isset($request_data->fk_parent_line) ? $request_data->fk_parent_line : $line->fk_parent_line,
			0,
			isset($request_data->fk_fournprice) ? $request_data->fk_fournprice : $line->fk_fournprice,
			isset($request_data->pa_ht) ? $request_data->pa_ht : $line->pa_ht,
			isset($request_data->label) ? $request_data->label : $line->label,
			isset($request_data->product_type) ? $request_data->product_type : $line->product_type,
			isset($request_data->array_options) ? $request_data->array_options : array(),
			isset($request_data->ref_fourn) ? $request_data->ref_fourn : $line->ref_fourn,
			isset($request_data->fk_unit) ? $request_data->fk_unit : $line->fk_unit,
			isset($request_data->multicurrency_subprice) ? $request_data->multicurrency_subprice : $multicurrency_subprice
		);

		if ($updateRes <= 0) {
			throw new RestException(400, $this->supplier_proposal->errorsToString());
		}

		$result = $this->get($id);
		unset($result->line);
		return $this->_cleanObjectDatas($result);
	}

	/**
	 * Delete a line of a supplier proposal
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id			Id of supplier proposal
	 * @param	int		$lineid		Id of line to delete
	 * @return  Object				Object with cleaned properties
	 *
	 * @url	DELETE {id}/lines/{lineid}
	 *
	 * @throws	RestException
	 */
	public function deleteLine($id, $lineid)
	{
		$this->_fetchDraftLine($id, $lineid);

		if ($this->supplier_proposal->deleteLine($lineid) <= 0) {
			throw new RestException(405, $this->supplier_proposal->errorsToString());
		}

		return $this->get($id);
	}

	/**
	 * Check that a line of a draft supplier proposal can be changed by the user, and load both
	 *
	 * @param	int		$id			Id of supplier proposal
	 * @param	int		$lineid		Id of line
	 * @return  SupplierProposalLine	The line
	 *
	 * @throws	RestException
	 */
	private function _fetchDraftLine($id, $lineid)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->supplier_proposal->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier Proposal not found');
		}

		if (!DolibarrApi::_checkAccessToResource('supplier_proposal', $this->supplier_proposal->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->supplier_proposal->status != SupplierProposal::STATUS_DRAFT) {
			throw new RestException(405, 'Supplier Proposal is not a draft');
		}

		$line = new SupplierProposalLine($this->db);
		$result = $line->fetch($lineid);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier Proposal line not found');
		}

		if ((int) $line->fk_supplier_proposal !== (int) $id) {
			throw new RestException(403, 'Line does not belong to this supplier proposal');
		}

		return $line;
	}

	/**
	 * List supplier proposals
	 *
	 * Get a list of supplier proposals
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string	$sortfield			Sort field
	 * @param string	$sortorder			Sort order
	 * @param int		$limit				Limit for list
	 * @param int		$page				Page number
	 * @param string	$thirdparty_ids		Thirdparty ids to filter supplier proposals (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param string    $sqlfilters         Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.datec:<:'20160101')"
	 * @param string    $properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool      $pagination_data    If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array                       Array of order objects
	 * @phan-return SupplierProposal[]|array{data:SupplierProposal[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return SupplierProposal[]|array{data:SupplierProposal[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('supplier_proposal', 'lire')) {
			throw new RestException(403);
		}

		$obj_ret = array();

		// case of external user, $thirdparty_ids param is ignored and replaced by user's socid
		$socids = DolibarrApiAccess::$user->socid ?: $thirdparty_ids;

		// If the internal user must only see his customers, force searching by him.
		// The filter also applies when the caller provides thirdparty_ids, so the requested
		// thirdparties are intersected with the customers of the sale representative.
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->socid && !DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir')) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."supplier_proposal AS t";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."supplier_proposal_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('supplier_proposal').')';
		if ($socids) {
			$sql .= " AND t.fk_soc IN (".$this->db->sanitize($socids).")";
		}
		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', (int) $search_sale);
			}
		}
		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		//this query will return total supplier proposals with the filters given
		$sqlTotals = str_replace('SELECT t.rowid', 'SELECT count(t.rowid) as total', $sql);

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
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			$i = 0;
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$propal_static = new SupplierProposal($this->db);
				if ($propal_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($propal_static), $properties);
				}
				$i++;
			}
		} else {
			$errorcol = $this->checkSortFieldColumnsAgainstDb($sortfield, array('t' => 'supplier_proposal', 'ef' => 'supplier_proposal_extrafields'));
			if ($errorcol !== '') {
				throw new RestException(400, 'Error when validating parameter sortfield -> '.$errorcol);
			}
			dol_syslog(__METHOD__.' SQL error when retrieving supplier proposal list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving supplier proposal list');
		}

		//if $pagination_data is true the response will contain element data with all values and element pagination with pagination data(total,page,limit)
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			$total = $this->db->fetch_object($totalsResult)->total;

			$tmp = $obj_ret;
			$obj_ret = [];

			$obj_ret['data'] = $tmp;
			$obj_ret['pagination'] = [
				'total' => (int) $total,
				'page' => $page, //count starts from 0
				'page_count' => ($limit > 0 ? (int) ceil((int) $total / $limit) : 1),
				'limit' => $limit
			];
		}

		return $obj_ret;
	}


	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,string> $data   Array with data to verify
	 * @return array<string,string>
	 * @throws  RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$propal = array();
		foreach (SupplierProposals::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$propal[$field] = $data[$field];
		}
		return $propal;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Object  $object     Object to clean
	 * @return  Object              Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->address);
		unset($object->datec);
		unset($object->datev);

		return $object;
	}
}
