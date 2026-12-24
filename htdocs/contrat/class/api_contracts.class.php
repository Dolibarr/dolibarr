<?php
/* Copyright (C) 2015		Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016		Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2018-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		William Mead			<william@m34d.com>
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

require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';

/**
 * API class for contracts
 *
 * @since	7.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Contracts extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'socid',
		'date_contrat'
	);

	/**
	 * @var Contrat {@type Contrat}
	 */
	public $contract;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->contract = new Contrat($this->db);
	}

	/**
	 * Get properties of a contract object
	 *
	 * Return an array with contract information
	 *
	 * @since	7.0.0	Initial implementation
	 * @since	23.0.0	Added properties and withLines parameters
	 *
	 * @param   int         $id         ID of contract (use 0 to get a specimen record)
	 * @param 	string 		$properties Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param 	bool 		$withLines 	true or false to display or hide lines
	 * @return  Object					Object with cleaned properties
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 503 Error
	 */
	public function get($id, $properties = '', $withLines = true)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'lire')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			$result = $this->contract->initAsSpecimen();
		} else {
			$result = $this->contract->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Only linkedObjectsIds is returned (_cleanObjectDatas() removes linkedObjects), so do not load the linked objects
		if ($this->contract->id > 0) {
			$resultlinked = $this->contract->fetchObjectLinked(null, '', null, '', 'OR', 1, 'sourcetype', 0);
			if ($resultlinked < 0) {
				dol_syslog(__METHOD__.' Error when retrieving objects linked to contract: '.$this->db->lasterror(), LOG_ERR);
				throw new RestException(503, 'Error when retrieving objects linked to contract');
			}
		}

		if (!$withLines) {
			unset($this->contract->lines);
		}

		return $this->_filterObjectProperties($this->_cleanObjectDatas($this->contract), $properties);
	}

	/**
	 * List contracts
	 *
	 * Get a list of contracts
	 *
	 * @since	7.0.0	Initial implementation
	 * @since	19.0.0	Added properties parameter
	 * @since	21.0.0	Added pagination_data parameter
	 * @since	23.0.0	Added withLines parameter
	 * @since	25.0.0	Parameter count
	 *
	 * @param string		   $sortfield			Sort field
	 * @param string		   $sortorder			Sort order
	 * @param int			   $limit				Limit for list
	 * @param int			   $page				Page number
	 * @param string		   $thirdparty_ids		Thirdparty ids to filter contracts of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param string           $sqlfilters          Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string		   $properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool             $pagination_data     If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param bool 			   $withLines 			true or false to display or hide lines
	 * @param int			$count					Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array                               Array of order objects
	 * @phan-return Contrat[]|array{data:Contrat[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return Contrat[]|array{data:Contrat[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Access denied
	 * @throws RestException 503 Error
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $sqlfilters = '', $properties = '', $pagination_data = false, $withLines = true, $count = 0)
	{
		global $db, $conf;

		if (!DolibarrApiAccess::$user->hasRight('contrat', 'lire')) {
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
		$sql .= " FROM ".MAIN_DB_PREFIX."contrat AS t";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."contrat_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('contrat').')';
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
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'contrat', 's' => 'societe', 'ef' => 'contrat_extrafields'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		//this query will return total orders with the filters given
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
				$contrat_static = new Contrat($this->db);
				if ($contrat_static->fetch($obj->rowid)) {
					if (!$withLines) {
						unset($contrat_static->lines);
					}
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($contrat_static), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving contrat list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving contrat list');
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
	 * Create contract object
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   array   $request_data   Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return  int     ID of contrat
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error
	 */
	public function post($request_data = null)
	{
		global $conf;
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403, "Missing permission: Create/modify contracts/subscriptions");
		}

		// Check mandatory fields
		$this->_validate($request_data);

		// Check thirdparty validity
		$socid = (int) $request_data['socid'];
		$thirdpartytmp = new Societe($this->db);
		$thirdparty_result = $thirdpartytmp->fetch($socid);
		if ($thirdparty_result < 1) {
			throw new RestException(404, 'Thirdparty with id='.$socid.' not found or not allowed');
		}
		if (!DolibarrApi::_checkAccessToResource('societe', $thirdpartytmp->id)) {
			throw new RestException(404, 'Thirdparty with id='.$thirdpartytmp->id.' not found or not allowed');
		}

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->contract->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'id') {
				throw new RestException(400, 'Creating with id field is forbidden');
			}
			if ($field == 'entity' && ((int) $value) != ((int) $conf->entity)) {
				throw new RestException(403, 'Creating with entity='.((int) $value).' MUST be the same entity='.((int) $conf->entity).' as your API user/key belongs to');
			}

			if ($field == 'socid') {
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch((int) $value);
				if ($result < 1) {
					throw new RestException(404, 'Thirdparty with id='.((int) $value).' not found');
				}
			}

			if ($field == 'array_options' && is_array($value)) {
				$this->contract->fetch_optionals();	// To force the load of the extrafields definition by fetch_name_optionals_label()

				foreach ($value as $index => $val) {
					$this->contract->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->contract);
				}
				continue;
			}

			$this->contract->$field = $this->_checkValForAPI($field, $value, $this->contract);
		}
		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->contract->lines = $lines;
		}*/
		if ($this->contract->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating contract", array_merge(array($this->contract->error), $this->contract->errors));
		}

		return $this->contract->id;
	}

	/**
	 * Get lines of a contract
	 *
	 * @since	7.0.0	Initial implementation
	 * @since	22.0.0	Added sortfield, sortorder, limit, page, sqlfilters, properties and pagination_data parameters
	 *
	 * @param int   	$id             	Id of contract
	 * @param string 	$sortfield			Sort field
	 * @param string	$sortorder			Sort order
	 * @param int		$limit				Limit for list
	 * @param int		$page				Page number
	 * @param string	$sqlfilters			Other criteria to filter answers separated by a comma. d is the alias for contract lines table, c is the alias for contract table. Syntax example "(d.fk_product:=:1) and (d.statut:=:4)"
	 * @param string 	$properties 		Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool 		$pagination_data 	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @return array						Array of contrat det objects
	 * @phan-return ContratLigne[]
	 * @phpstan-return ContratLigne[]
	 *
	 * @url	GET {id}/lines
	 *
	 * @throws RestException 404 Not Found
	 * @throws RestException 503 Error
	 */
	public function getLines($id, $sortfield = "d.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $pagination_data = false)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$obj_ret = [];

		$sql = "SELECT d.rowid";
		$sql .= " FROM ".$this->db->prefix()."contratdet AS d";
		$sql .= " LEFT JOIN ".$this->db->prefix()."contrat AS c ON (c.rowid = d.fk_contrat)";
		$sql .= " LEFT JOIN ".$this->db->prefix()."contratdet_extrafields AS ef ON (ef.fk_object = d.rowid)";
		$sql .= " WHERE d.fk_contrat = ".((int) $id);
		$sql .= ' AND c.entity IN ('.getEntity('contrat').')';

		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('d' => 'contratdet', 'c' => 'contrat', 'ef' => 'contratdet_extrafields'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		$sqlTotals = str_replace('SELECT d.rowid', 'SELECT count(d.rowid) as total', $sql);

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
				$contratdet_static = new ContratLigne($this->db);
				if ($contratdet_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($contratdet_static), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving contratdet list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving contratdet list');
		}

		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			$total = $this->db->fetch_object($totalsResult)->total;

			$tmp = $obj_ret;
			$obj_ret = [];
			$obj_ret['data'] = $tmp;
			$obj_ret['pagination'] = [
				'total' => (int) $total,
				'page' => $page,
				'page_count' => ($limit > 0 ? (int) ceil((int) $total / $limit) : 1),
				'limit' => $limit
			];
		}

		return $obj_ret;
	}

	/**
	 * Add a line to given contract
	 *
	 * Unit price: give 'subprice' (excl. tax) with price_base_type 'HT' (default),
	 * or 'subprice_inc_tax' (incl. tax) with price_base_type 'TTC'.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $id             Id of contrat to update
	 * @param array $request_data   Contractline data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	POST {id}/lines
	 *
	 * @return int  Id of the new contract line
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Contract not found
	 * @throws RestException 500 Error when adding the line
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		$request_data->desc = sanitizeVal($request_data->desc ?? '', 'restricthtml');
		$request_data->price_base_type = sanitizeVal($request_data->price_base_type ?? '');

		// Unit price including tax, used when price_base_type is TTC.
		$subprice_inc_tax = $request_data->subprice_inc_tax ?? 0;

		$updateRes = $this->contract->addline(
			$request_data->desc,
			$request_data->subprice ?? 0,
			$request_data->qty ?? 1,
			$request_data->tva_tx ?? 0,
			$request_data->localtax1_tx ?? 0,
			$request_data->localtax2_tx ?? 0,
			$request_data->fk_product ?? 0,
			$request_data->remise_percent ?? 0,
			$request_data->date_start ?? 0,
			$request_data->date_end ?? 0,
			$request_data->price_base_type ? $request_data->price_base_type : 'HT',
			$subprice_inc_tax,
			$request_data->info_bits ?? 0,
			$request_data->fk_fournprice ?? null,
			$request_data->pa_ht ?? 0,
			$request_data->array_options ?? array(),
			$request_data->fk_unit ?? null,
			$request_data->rang ?? 0
		);

		if ($updateRes > 0) {
			return $updateRes;
		}

		throw new RestException(500, 'Error when adding contract line: '.$this->contract->errorsToString());
	}

	/**
	 * Update a line to given contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $id             Id of contrat to update
	 * @param int   $lineid         Id of line to update
	 * @param array $request_data   Contractline data. Omit rang to keep the line position.
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	PUT {id}/lines/{lineid}
	 *
	 * @return Object
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error when updating the line
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contrat not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contractline = new ContratLigne($this->db);
		// ContratLigne::fetch() also returns 1 when no line is found, so the id must be checked too
		if ($contractline->fetch($lineid) <= 0 || empty($contractline->id)) {
			throw new RestException(404, 'Contract line not found');
		}
		if ($contractline->fk_contrat != $this->contract->id) {
			throw new RestException(403, 'Line does not belong to this contract');
		}

		$request_data = (object) $request_data;

		// Fields omitted from the request keep the current value of the line (partial update)
		$desc = isset($request_data->desc) ? sanitizeVal($request_data->desc, 'restricthtml') : $contractline->description;

		// Without price_base_type, keep the entry mode of the line, unless a new unit price is sent (it is then HT)
		if (!empty($request_data->price_base_type)) {
			$price_base_type = sanitizeVal($request_data->price_base_type);
		} else {
			$price_base_type = (!isset($request_data->subprice) && $contractline->wasEnteredIncludingTax()) ? 'TTC' : 'HT';
		}
		$subprice = $request_data->subprice ?? null;
		if ($subprice === null) {
			if ($price_base_type == 'TTC' && $contractline->wasEnteredIncludingTax()) {
				$subprice = $contractline->subprice_ttc;
			} else {
				$subprice = $contractline->subprice;
				$price_base_type = 'HT';
			}
		}

		// For dates, an explicit null or empty value clears the date; only an omitted key keeps it
		$date_start = property_exists($request_data, 'date_start') ? $request_data->date_start : $contractline->date_start;
		$date_end = property_exists($request_data, 'date_end') ? $request_data->date_end : $contractline->date_end;
		$date_start_real = property_exists($request_data, 'date_start_real') ? $request_data->date_start_real : $contractline->date_start_real;
		$date_end_real = property_exists($request_data, 'date_end_real') ? $request_data->date_end_real : $contractline->date_end_real;

		$updateRes = $this->contract->updateline(
			$lineid,
			$desc,
			$subprice,
			$request_data->qty ?? $contractline->qty,
			$request_data->remise_percent ?? $contractline->remise_percent,
			$date_start,
			$date_end,
			$request_data->tva_tx ?? $contractline->tva_tx,
			$request_data->localtax1_tx ?? $contractline->localtax1_tx,
			$request_data->localtax2_tx ?? $contractline->localtax2_tx,
			$date_start_real,
			$date_end_real,
			$price_base_type,
			$request_data->info_bits ?? $contractline->info_bits,
			$request_data->fk_fourn_price ?? $contractline->fk_fournprice,
			$request_data->pa_ht ?? $contractline->pa_ht,
			$request_data->array_options ?? array(),	// updateline() only replaces the extrafields given, so others are kept
			$request_data->fk_unit ?? $contractline->fk_unit,
			$request_data->rang ?? $contractline->rang
		);

		if ($updateRes > 0) {
			if (getDolGlobalInt('API_CONTRAT_PUTLINE_OUTPUT_LINE_ONLY')) {
				$result = new ContratLigne($this->db);
				$result->fetch($lineid);
				foreach (array(
					'array_languages',
					'contacts_ids',
					'linked_objects',
					'linkedObjectsIds',
					'actiontypecode',
					'module',
					'canvas',
					'user',
					'origin',
					'origin_id',
					'ref_ext',
					'status',
					'country_id',
					'country_code',
					'state_id',
					'region_id',
					'barcode_type',
					'barcode_type_coder',
					'mode_reglement_id',
					'cond_reglement_id',
					'demand_reason_id',
					'transport_mode_id',
					'shipping_method',
					'shipping_method_id',
					'model_pdf',
					'last_main_doc',
					'fk_bank',
					'fk_account',
					'lines',
					'name',
					'firstname',
					'lastname',
					'date_creation',
					'date_validation',
					'date_modification',
					'date_cloture',
					'user_author',
					'user_creation',
					'user_creation_id',
					'user_valid',
					'user_validation',
					'user_validation_id',
					'user_modification',
					'user_modification_id',
					'cond_reglement_supplier_id',
					'deposit_percent',
					'retained_warranty_fk_cond_reglement',
					'date_commande',
					'fk_user_creat',
					'fk_user_modif',
					'specimen',
					'fk_unit',
					'date_debut_prevue',
					'date_debut_reel',
					'date_fin_prevue',
					'date_fin_reel',
					'weight',
					'weight_units',
					'width',
					'width_units',
					'length',
					'length_units',
					'height',
					'height_units',
					'surface',
					'surface_units',
					'volume',
					'volume_units',
					'multilangs',
					'desc',
					'product',
					'fk_product_type',
					'warehouse_id',
					'totalpaid',
					'type',
					'libelle'
						 ) as $fieldToUnset) {
					unset($result->{$fieldToUnset});
				}
			} else {
				$result = $this->get($id);
				unset($result->line);
			}
			return $this->_cleanObjectDatas($result);
		} else {
			throw new RestException(500, 'Error when updating contract line: '.$this->contract->errorsToString());
		}
	}

	/**
	 * Activate a service line of a given contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int		$id             Id of contract to activate
	 * @param int		$lineid         Id of line to activate
	 * @param string	$datestart		{@from body}  Date start        {@type timestamp}
	 * @param string    $dateend		{@from body}  Date end, the current planned end date of the line is kept if omitted          {@type timestamp}
	 * @param string    $comment		{@from body}  Comment
	 *
	 * @url	PUT {id}/lines/{lineid}/activate
	 *
	 * @return Object
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error when activating the line
	 */
	public function activateLine($id, $lineid, $datestart, $dateend = null, $comment = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'activer')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contrat not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contractline = new ContratLigne($this->db);
		// ContratLigne::fetch() also returns 1 when no line is found, so the id must be checked too
		if ($contractline->fetch($lineid) <= 0 || empty($contractline->id)) {
			throw new RestException(404, 'Contract line not found');
		}
		if ($contractline->fk_contrat != $this->contract->id) {
			throw new RestException(403, 'Line does not belong to this contract');
		}

		// Without a new end date, pass the current one: null would erase it, and -1 would not refresh denormalized_lower_planned_end_date of the contract
		if ($dateend === null || $dateend === '') {
			$dateend = $contractline->date_end;
		}

		$updateRes = $this->contract->active_line(DolibarrApiAccess::$user, $lineid, (int) $datestart, $dateend, $comment);

		if ($updateRes > 0) {
			$result = $this->get($id);
			unset($result->line);
			return $this->_cleanObjectDatas($result);
		}

		throw new RestException(500, 'Error when activating contract line: '.$this->contract->errorsToString());
	}

	/**
	 * Unactivate a service line of a given contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int		$id             Id of contract
	 * @param int		$lineid         Id of line to unactivate
	 * @param string	$datestart		{@from body}  Date the line is closed (real end date)        {@type timestamp}
	 * @param string    $comment		{@from body}  Comment
	 *
	 * @url	PUT {id}/lines/{lineid}/unactivate
	 *
	 * @return Object
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error when unactivating the line
	 */
	public function unactivateLine($id, $lineid, $datestart, $comment = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'desactiver')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contrat not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contractline = new ContratLigne($this->db);
		// ContratLigne::fetch() also returns 1 when no line is found, so the id must be checked too
		if ($contractline->fetch($lineid) <= 0 || empty($contractline->id)) {
			throw new RestException(404, 'Contract line not found');
		}
		if ($contractline->fk_contrat != $this->contract->id) {
			throw new RestException(403, 'Line does not belong to this contract');
		}

		$updateRes = $this->contract->close_line(DolibarrApiAccess::$user, $lineid, (int) $datestart, $comment);

		if ($updateRes > 0) {
			$result = $this->get($id);
			unset($result->line);
			return $this->_cleanObjectDatas($result);
		}

		throw new RestException(500, 'Error when unactivating contract line: '.$this->contract->errorsToString());
	}

	/**
	 * Delete a line to given contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $id             Id of contract to update
	 * @param int   $lineid         Id of line to delete
	 *
	 * @url	DELETE {id}/lines/{lineid}
	 *
	 * @return array|mixed
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 405 Error when deleting the line
	 */
	public function deleteLine($id, $lineid)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contrat not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contractline = new ContratLigne($this->db);
		// ContratLigne::fetch() also returns 1 when no line is found, so the id must be checked too
		if ($contractline->fetch($lineid) <= 0 || empty($contractline->id)) {
			throw new RestException(404, 'Contract line not found');
		}
		if ($contractline->fk_contrat != $this->contract->id) {
			throw new RestException(403, 'Line does not belong to this contract');
		}

		$updateRes = $this->contract->deleteLine($lineid, DolibarrApiAccess::$user);
		if ($updateRes > 0) {
			return $this->get($id);
		} else {
			throw new RestException(405, $this->contract->errorsToString());
		}
	}

	/**
	 * Update contract general fields (won't touch lines of contract)
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param 	int   	$id             	Id of contract to update
	 * @param 	array 	$request_data   	Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			throw new RestException(400, 'No contract with id=0 can exist');
		}

		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contrat not found');
		}

		$old_socid = $this->contract->socid;
		$oldthirdpartytmp = new Societe($this->db);
		$old_thirdparty_result = $oldthirdpartytmp->fetch($old_socid);
		if ($old_thirdparty_result < 1) {
			throw new RestException(404, 'Thirdparty with id='.$old_socid.' not found or not allowed');
		}
		if (!DolibarrApi::_checkAccessToResource('societe', $old_socid)) {
			throw new RestException(403, 'Access to old thirdparty='.$old_socid.' is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				throw new RestException(400, 'Updating with id field is forbidden');
			}
			if ($field == 'entity' && $value != $this->contract->entity) {
				throw new RestException(400, 'Changing entity of a contract using the APIs is not possible');
			}
			// The status has its own routes, which run the checks, the ref numbering and the triggers
			if (($field == 'statut' || $field == 'status') && (int) $value != (int) $this->contract->status) {
				throw new RestException(400, 'Changing the status of a contract is not possible with this method, use the dedicated routes');
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->contract->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'socid') {
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch((int) $value);
				if ($result < 1) {
					throw new RestException(404, 'Thirdparty with id='.((int) $value).' not found');
				}
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->contract->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->contract);
				}
				continue;
			}

			if ($field == 'socid') {
				$new_socid = (int) $value;
				$loopthirdpartytmp = new Societe($this->db);
				$new_thirdparty_result = $loopthirdpartytmp->fetch($new_socid);
				if ($new_thirdparty_result < 1) {
					throw new RestException(404, 'Thirdparty with id='.$new_socid.' not found or not allowed');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', $new_socid)) {
					throw new RestException(403, 'Access to new thirdparty='.$new_socid.' is not allowed for login '.DolibarrApiAccess::$user->login);
				}
			}

			$this->contract->$field = $this->_checkValForAPI($field, $value, $this->contract);
		}

		if ($this->contract->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->contract->errorsToString());
		}
	}

	/**
	 * Delete contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int     $id         Contract ID
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'supprimer')) {
			throw new RestException(403, 'Missing permission: Delete contracts/subscriptions');
		}
		if ($id == 0) {
			throw new RestException(400, 'No contract with id=0 can exist');
		}
		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->contract->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete contract : '.$this->contract->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contract deleted'
			)
		);
	}

	/**
	 * Validate a contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int $id             Contract ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 *
	 * @url POST    {id}/validate
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * FIXME An error 403 is returned if the request has an empty body.
	 * Error message: "Forbidden: Content type `text/plain` is not supported."
	 * Workaround: send this in the body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @throws RestException 304 Not Modified if the contract is not a draft
	 * @throws RestException 400 Bad Request if the contract ID is 0
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error
	 */
	public function validate($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'creer')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			throw new RestException(400, 'No contract with id=0 can exist');
		}
		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Contrat::validate() does not check the status: it would fire the CONTRACT_VALIDATE trigger again
		if ($this->contract->status != Contrat::STATUS_DRAFT) {
			throw new RestException(304, 'Error nothing done. Contract is not a draft');
		}

		$result = $this->contract->validate(DolibarrApiAccess::$user, '', $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error when validating Contract: '.$this->contract->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contract validated (Ref='.$this->contract->ref.')'
			)
		);
	}

	/**
	 * Close all services of a contract
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int $id             Contract ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 *
	 * @url POST    {id}/close
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * FIXME An error 403 is returned if the request has an empty body.
	 * Error message: "Forbidden: Content type `text/plain` is not supported."
	 * Workaround: send this in the body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @throws RestException 304 Not Modified if the contract is not a draft and has no service left to close
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error
	 */
	public function close($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('contrat', 'desactiver')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			throw new RestException(400, 'No contract with id=0 can exist');
		}
		$result = $this->contract->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}

		if (!DolibarrApi::_checkAccessToResource('contrat', $this->contract->id)) {
			throw new RestException(403, 'Access to this contract is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// closeAll() succeeds even when nothing is left to close, and it also validates draft contracts
		if ($this->contract->status != Contrat::STATUS_DRAFT) {
			$nothingToClose = true;
			foreach ($this->contract->lines as $line) {
				if ($line->status != ContratLigne::STATUS_CLOSED) {
					$nothingToClose = false;
					break;
				}
			}
			if ($nothingToClose) {
				throw new RestException(304, 'Error nothing done. Contract has no service left to close');
			}
		}

		$result = $this->contract->closeAll(DolibarrApiAccess::$user, $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error when closing Contract: '.$this->contract->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contract closed (Ref='.$this->contract->ref.'). All services were closed.'
			)
		);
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

		unset($object->address);
		unset($object->civility_id);

		return $object;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,string> $data   Array with data to verify
	 * @return array<string,string>
	 *
	 * @throws RestException 400 Bad Request
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$contrat = array();
		foreach (Contracts::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$contrat[$field] = $data[$field];
		}
		return $contrat;
	}
}
