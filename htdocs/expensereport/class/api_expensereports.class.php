<?php
/* Copyright (C) 2015   Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016   Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2020-2025  Frédéric France		<frederic.france@free.fr>
 * Copyright (C) 2025		MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025	William Mead			<william@m34d.com>
 * Copyright (C) 2025	Kowal Jessica			<jessicakowal69@gmail.com>
 * Copyright (C) 2026	Charlene Benke			<charlene@patas-monkey.com>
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

require_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
require_once DOL_DOCUMENT_ROOT.'/expensereport/class/paymentexpensereport.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';

/**
 * API class for Expense Reports
 *
 * @since	5.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class ExpenseReports extends DolibarrApi
{
	/**
	 * @var string[]	Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'fk_user_author',
		'date_debut',
		'date_fin',
	);

	/**
	 * @var string[]	Mandatory fields, checked when create and update object
	 */
	public static $FIELDSLINE = array(
		'date',
		'fk_c_type_fees',
		'qty',
		'value_unit',
		'vatrate'
	);

	/**
	 * @var string[]	Mandatory fields, checked when create and update object
	 */
	public static $FIELDSPAYMENT = array(
		"fk_typepayment",
		'datep',
		'amounts',
	);

	/**
	 * @var ExpenseReport {@type ExpenseReport}
	 */
	public $expensereport;

	/**
	 * @var string[]	Properties never taken from the request by post() and put(): set by the workflow methods or computed from the lines
	 */
	public static $FIELDSNOTUPDATABLE = array(
		'fk_statut', 'status', 'statut', 'paid',
		'fk_user_valid', 'fk_user_approve', 'fk_user_refuse', 'fk_user_cancel', 'fk_user_creat', 'fk_user_modif',
		'date_valid', 'date_approve', 'date_refuse', 'date_cancel', 'detail_refuse', 'detail_cancel',
		'total_ht', 'total_tva', 'total_ttc', 'total_localtax1', 'total_localtax2',
		'ref', 'entity',
	);

	/**
	 * @var string[]	Properties never taken from the request by addPayment(): set from the route or by the server
	 */
	public static $FIELDSPAYMENTNOTUPDATABLE = array(
		'id', 'rowid', 'fk_expensereport', 'fk_bank', 'fk_user_creat', 'fk_user_modif', 'datec', 'tms',
	);


	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;

		$this->db = $db;
		$this->expensereport = new ExpenseReport($this->db);
	}

	/**
	 * Get an expense report
	 *
	 * Return an array with Expense Report information
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of Expense Report (use 0 to get a specimen record)
	 * @return	Object			Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->expensereport->initAsSpecimen();
		} else {
			$result = $this->expensereport->fetch($id);
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->expensereport->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->expensereport);
	}

	/**
	 * List expense reports
	 *
	 * Get a list of Expense Reports
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	19.0.0	Added parameter $properties
	 * @since	21.0.0	Added parameter $pagination_data
	 * @since	25.0.0	Parameter count
	 *
	 * @param	string		$sortfield			Sort field
	 * @param	string		$sortorder			Sort order
	 * @param	int			$limit				List limit
	 * @param	int			$page				Page number
	 * @param	string		$user_ids   		User ids filter field. Example: '1' or '1,2,3'          {@pattern /^[0-9,]*$/i}
	 * @param	string		$sqlfilters 		Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param	string		$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param	bool		$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param	int			$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return	array							Array of order objects
	 * @phan-return ExpenseReport[]|array{count:int}
	 * @phpstan-return ExpenseReport[]|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $user_ids = '', $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'lire')) {
			throw new RestException(403);
		}

		$obj_ret = array();

		// case of external user, $societe param is ignored and replaced by user's socid
		//$socid = DolibarrApiAccess::$user->socid ?: $societe;

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."expensereport AS t LEFT JOIN ".MAIN_DB_PREFIX."expensereport_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('expensereport').')';
		if ($user_ids) {
			$sql .= " AND t.fk_user_author IN (".$this->db->sanitize($user_ids).")";
		}
		// $user_ids is provided by the caller, so it can not be the only owner filter. Narrow the result
		// set on the hierarchy of the caller, with the same condition as expensereport/list.php.
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'readall')
			&& (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') || !DolibarrApiAccess::$user->hasRight('expensereport', 'writeall_advance'))) {
			$childids = DolibarrApiAccess::$user->getAllChildIds(1);
			$sql .= " AND t.fk_user_author IN (".$this->db->sanitize(implode(',', $childids)).")";
		}

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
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
				$expensereport_static = new ExpenseReport($this->db);
				if ($expensereport_static->fetch($obj->rowid) > 0) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($expensereport_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve Expense Report list : '.$this->db->lasterror());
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
	 * Create an expense report
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of Expense Report
	 *
	 * @throws RestException
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}

		// Check mandatory fields
		$result = $this->_validate($request_data);

		$fk_user_author = (int) ($request_data['fk_user_author'] ?? 0);
		if ($fk_user_author > 0) {
			$this->checkUserAuthorAllowed($fk_user_author);
		}
		// Exclude properties that must be set by the workflow methods or computed from the lines
		foreach (ExpenseReports::$FIELDSNOTUPDATABLE as $field) {
			unset($request_data[$field]);
		}

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->expensereport->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->expensereport->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->expensereport);
				}
				continue;
			}

			if (!in_array($field, array('fk_statut', 'fk_user_approve'))) {	// Exclude properties that must be set by other workflow methods
				$this->expensereport->$field = $this->_checkValForAPI($field, $value, $this->expensereport);
			}
		}
		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->expensereport->lines = $lines;
		}*/
		if ($this->expensereport->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating expensereport", array_merge(array($this->expensereport->error), $this->expensereport->errors));
		}

		return $this->expensereport->id;
	}

	/**
	 * Get lines of an expense report
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of the expense report
	 *
	 * @url	GET {id}/lines
	 *
	 * @return array
	 * @phan-return ExpenseReportLine[]
	 * @phpstan-return ExpenseReportLine[]
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function getLines($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$this->expensereport->fetch_lines();
		$result = array();
		foreach ($this->expensereport->lines as $line) {
			$result[] = $this->_cleanObjectDatas($line);
		}
		return $result;
	}

	/**
	 * Add a line to an expense report
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of the expense report to update
	 * @param	array	$request_data	Expense Report line data
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 *
	 * @url	POST {id}/line
	 *
	 * @return int
	 *
	 * @throws RestException
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->_validateLine($request_data);

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->expensereport->status != ExpenseReport::STATUS_DRAFT) {
			throw new RestException(403, 'Expense report must be in draft status to add lines');
		}

		$request_data = (object) $request_data;

		$request_data->comments = sanitizeVal($request_data->comments ?? '', 'restricthtml');

		$result = $this->expensereport->addline(
			$request_data->qty,
			$request_data->value_unit,
			(int) $request_data->fk_c_type_fees,
			$request_data->vatrate,
			$request_data->date,
			$request_data->comments,
			$request_data->fk_project ?? 0,
			(int) ($request_data->fk_c_exp_tax_cat ?? 0),
			$request_data->type ?? 0,
			$request_data->fk_ecm_files ?? 0
		);

		if ($result > 0) {
			return $result;
		} else {
			throw new RestException(500, 'Error adding line to expense report: '.$this->expensereport->errorsToString());
		}
	}

	/**
	 * Update a line of an expense report
	 *
	 * @since	23.0.0		Initial implementation
	 *
	 * @param	int		$id				ID of the expense report
	 * @param	int		$lineid			ID of the line to update
	 * @param	array	$request_data	Expense Report data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	PUT {id}/lines/{lineid}
	 *
	 * @return	Object					Object with cleaned properties
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->expensereport->status != ExpenseReport::STATUS_DRAFT) {
			throw new RestException(403, 'Expense report must be in draft status to update lines');
		}

		$line = new ExpenseReportLine($this->db);
		$result = $line->fetch($lineid);
		if ($result <= 0 || (int) $line->fk_expensereport != (int) $this->expensereport->id) {
			throw new RestException(404, 'Expense report line not found');
		}

		// Fields not sent in the request keep the current value of the line
		$request_data = (object) $request_data;

		$comments = isset($request_data->comments) ? sanitizeVal($request_data->comments, 'restricthtml') : $line->comments;

		$updateRes = $this->expensereport->updateline(
			$lineid,
			(int) ($request_data->fk_c_type_fees ?? $line->fk_c_type_fees),
			(int) ($request_data->fk_project ?? $line->fk_project),
			$request_data->vatrate ?? $line->vatrate.(empty($line->vat_src_code) ? '' : ' ('.$line->vat_src_code.')'),
			$comments,
			$request_data->qty ?? $line->qty,
			$request_data->value_unit ?? $line->value_unit,
			$request_data->date ?? $line->dates,
			$id,
			(int) ($request_data->fk_c_exp_tax_cat ?? $line->fk_c_exp_tax_cat),
			(int) ($request_data->fk_ecm_files ?? $line->fk_ecm_files)
		);

		if ($updateRes > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, 'Error updating line: '.$this->expensereport->errorsToString());
		}
	}

	/**
	 * Delete a line from an expense report
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of the expense report to update
	 * @param	int		$lineid			ID of line to delete
	 *
	 * @url	DELETE {id}/lines/{lineid}
	 *
	 * @return object
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 */
	public function deleteLine($id, $lineid)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->expensereport->status != ExpenseReport::STATUS_DRAFT) {
			throw new RestException(403, 'Expense report must be in draft status to delete lines');
		}

		// deleteLine() checks that the line belongs to this expense report
		$result = $this->expensereport->deleteLine($lineid, DolibarrApiAccess::$user);
		if ($result > 0) {
			return $this->get($id);
		} elseif ($this->expensereport->error == 'ErrorLineIDDoesNotMatchWithObjectID') {
			throw new RestException(404, 'Line not found');
		} else {
			throw new RestException(500, 'Error deleting line: '.$this->expensereport->errorsToString());
		}
	}

	/**
	 * Update expense report general fields
	 *
	 * Does not touch lines of the expense report
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id					ID of Expense Report to update
	 * @param	array	$request_data		Expense report data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @param	int		$notrigger			1=Does not execute triggers, 0=Execute triggers
	 * @return	Object						Updated object
	 *
	 * @throws	RestException	400		User given in fk_user_author not found
	 * @throws	RestException	403		Not allowed
	 * @throws  RestException	404		Expense report not found
	 * @throws	RestException	500		System error
	 */
	public function put($id, $request_data = null, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// Same rule as expensereport/card.php: only a draft or a refused report can be modified
		if (!in_array($this->expensereport->status, array(ExpenseReport::STATUS_DRAFT, ExpenseReport::STATUS_REFUSED))) {
			throw new RestException(403, 'Only a draft or refused expense report can be modified');
		}
		// The user the expense report is for can be changed only to a user allowed by the same rule as post()
		$userofexpensereport = null;
		$fk_user_author = (int) ($request_data['fk_user_author'] ?? 0);
		if ($fk_user_author > 0 && $fk_user_author != $this->expensereport->fk_user_author) {
			$userofexpensereport = new User($this->db);
			if ($userofexpensereport->fetch($fk_user_author) <= 0) {
				throw new RestException(400, 'User '.$fk_user_author.' not found');
			}
			$this->checkUserAuthorAllowed($fk_user_author);
		}
		// Exclude properties that must be set by the workflow methods or computed from the lines
		foreach (ExpenseReports::$FIELDSNOTUPDATABLE as $field) {
			unset($request_data[$field]);
		}
		foreach ($request_data as $field => $value) {
			if ($field == 'id' || $field == 'notrigger') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->expensereport->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->expensereport->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->expensereport);
				}
				continue;
			}

			$this->expensereport->$field = $this->_checkValForAPI($field, $value, $this->expensereport);
		}

		if ($this->expensereport->update(DolibarrApiAccess::$user, $notrigger, $userofexpensereport) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->expensereport->errorsToString());
		}
	}

	/**
	 * Check the API user can have an expense report for a given user.
	 * Same rule as expensereport/card.php: the user himself or a user of his hierarchy,
	 * or anybody with the advanced permission to write the expense reports of everybody.
	 *
	 * @param	int		$fk_user_author		Id of the user the expense report is for
	 * @return	void
	 *
	 * @throws	RestException	403		User not allowed
	 */
	private function checkUserAuthorAllowed($fk_user_author)
	{
		if ($fk_user_author != DolibarrApiAccess::$user->id
			&& (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') || !DolibarrApiAccess::$user->hasRight('expensereport', 'writeall_advance'))
			&& !in_array($fk_user_author, DolibarrApiAccess::$user->getAllChildIds(1))) {
			throw new RestException(403, 'User '.$fk_user_author.' is not in the hierarchy of login '.DolibarrApiAccess::$user->login);
		}
	}

	/**
	 * Delete expense report
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id		Expense Report ID
	 * @return	array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'supprimer')) {
			throw new RestException(403);
		}

		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->expensereport->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete Expense Report : '.$this->expensereport->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Expense Report deleted'
			)
		);
	}

	/**
	 * Set an expense report to draft
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id		Expense report ID
	 *
	 * @url		POST	{id}/settodraft
	 *
	 * @return	Object
	 *
	 * @throws RestException 304
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function setToDraft($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same users as the confirm_setdraft action of expensereport/card.php: the author, the user who validated the report, or a supervisor of the author
		$apiuser = DolibarrApiAccess::$user;
		if ($apiuser->id != $this->expensereport->fk_user_author && $apiuser->id != $this->expensereport->fk_user_valid && !in_array($this->expensereport->fk_user_author, $apiuser->getAllChildIds(1))) {
			throw new RestException(403, 'Only the author of the expense report, the user who validated it or a supervisor of the author can set it to draft');
		}

		// Same source statuses as the confirm_setdraft action of expensereport/card.php (a draft report is left to the 304 below)
		$allowedstatus = array(ExpenseReport::STATUS_DRAFT, ExpenseReport::STATUS_VALIDATED);
		if (DolibarrApiAccess::$user->hasRight('expensereport', 'to_paid')) {
			$allowedstatus[] = ExpenseReport::STATUS_APPROVED;
		}
		if (!in_array($this->expensereport->status, $allowedstatus)) {
			throw new RestException(403, 'Expense report must be in validated'.(in_array(ExpenseReport::STATUS_APPROVED, $allowedstatus) ? ' or approved' : '').' status to be set to draft');
		}

		$result = $this->expensereport->setStatut(ExpenseReport::STATUS_DRAFT);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already draft');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when setting to draft expense report: '.$this->expensereport->errorsToString());
		}

		return $this->_cleanObjectDatas($this->expensereport);
	}

	/**
	 * Validate an expense report
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id				Expense report ID
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/validate
	 *
	 * @return	Object
	 *
	 * @throws RestException
	 */
	public function validate($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same source statuses as the confirm_validate and confirm_save_from_refuse actions of expensereport/card.php (a validated report is left to the 304 below)
		if (!in_array($this->expensereport->status, array(ExpenseReport::STATUS_DRAFT, ExpenseReport::STATUS_REFUSED, ExpenseReport::STATUS_VALIDATED))) {
			throw new RestException(403, 'Expense report must be in draft or refused status to be validated');
		}

		$result = $this->expensereport->setValidate(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating expense report: '.$this->expensereport->errorsToString());
		}

		return $this->_cleanObjectDatas($this->expensereport);
	}


	/**
	 * Approve an expense report
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id				Expense report ID
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/approve
	 *
	 * @return	Object
	 *
	 * @throws RestException
	 */
	public function approve($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'approve')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same source status as the confirm_approve action of expensereport/card.php (an approved report is left to the 304 below)
		if (!in_array($this->expensereport->status, array(ExpenseReport::STATUS_VALIDATED, ExpenseReport::STATUS_APPROVED))) {
			throw new RestException(403, 'Expense report must be in validated status to be approved');
		}

		$result = $this->expensereport->setApproved(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already approved');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when approving expense report: '.$this->expensereport->errorsToString());
		}

		return $this->_cleanObjectDatas($this->expensereport);
	}


	/**
	 * Deny an expense report
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id				Expense report ID
	 * @param	string	$details		Comments for denial
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/deny
	 *
	 * @return	Object
	 *
	 * @throws RestException
	 */
	public function deny($id, $details, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'approve')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same source statuses as the confirm_refuse action of expensereport/card.php (a refused report is left to the 304 below)
		if (!in_array($this->expensereport->status, array(ExpenseReport::STATUS_VALIDATED, ExpenseReport::STATUS_APPROVED, ExpenseReport::STATUS_REFUSED))) {
			throw new RestException(403, 'Expense report must be in validated or approved status to be denied');
		}

		$result = $this->expensereport->setDeny(DolibarrApiAccess::$user, $details, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already denied');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when denying expense report: '.$this->expensereport->errorsToString());
		}



		return $this->_cleanObjectDatas($this->expensereport);
	}

	/**
	 * Set to paid an expense report
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @since	24.0.0	Initial implementation
	 *
	 * @param	int		$id				Expense report ID
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/setpaid
	 *
	 * @return	Object
	 *
	 * @throws RestException
	 */
	public function setPaid($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'to_paid')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->expensereport->setPaid($id, DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is not approved or is already paid');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when setting expense report to paid: '.$this->expensereport->errorsToString());
		}

		return $this->_cleanObjectDatas($this->expensereport);
	}

	/**
	 * Cancel an expense report
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of the expense report
	 * @param	string	$detail			Comments for cancellation
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/cancel
	 *
	 * @return	Object
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 */
	public function cancel($id, $detail, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->expensereport->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same users as the confirm_cancel action of expensereport/card.php: the author or the user who validated the report
		$apiuser = DolibarrApiAccess::$user;
		if ($apiuser->id != $this->expensereport->fk_user_author && $apiuser->id != $this->expensereport->fk_user_valid) {
			throw new RestException(403, 'Only the author of the expense report or the user who validated it can cancel it');
		}

		if ($this->expensereport->status == ExpenseReport::STATUS_CANCELED) {
			throw new RestException(403, 'Expense report already canceled');
		}
		// Same source statuses as the confirm_cancel action of expensereport/card.php
		$allowedstatus = array(ExpenseReport::STATUS_VALIDATED, ExpenseReport::STATUS_APPROVED);
		if (DolibarrApiAccess::$user->hasRight('expensereport', 'approve') || DolibarrApiAccess::$user->hasRight('expensereport', 'to_paid')) {
			$allowedstatus[] = ExpenseReport::STATUS_CLOSED;
		}
		if (!in_array($this->expensereport->status, $allowedstatus)) {
			throw new RestException(403, 'Expense report must be in validated'.(in_array(ExpenseReport::STATUS_CLOSED, $allowedstatus) ? ', approved or paid' : ' or approved').' status to be canceled');
		}
		$result = $this->expensereport->set_cancel(DolibarrApiAccess::$user, $detail, $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error when cancelling expense report: '.$this->expensereport->errorsToString());
		}

		$result = $this->expensereport->fetch($id);
		return $this->_cleanObjectDatas($this->expensereport);
	}

	/**
	 * Get the list of payments of an expense report
	 *
	 * @since	20.0.0	Initial implementation
	 *
	 * @param	string	$sortfield		Sort field
	 * @param	string	$sortorder		Sort order
	 * @param	int		$limit			List limit
	 * @param	int		$page			Page number
	 * @return	array					List of paymentExpenseReport objects
	 * @phan-return PaymentExpenseReport[]
	 * @phpstan-return PaymentExpenseReport[]
	 *
	 * @url     GET /payments
	 *
	 * @throws RestException
	 */
	public function getAllPayments($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0)
	{
		$list = array();

		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid FROM " . MAIN_DB_PREFIX . "payment_expensereport as t, ".MAIN_DB_PREFIX."expensereport as e";
		$sql .= " WHERE e.rowid = t.fk_expensereport";
		$sql .= ' AND e.entity IN ('.getEntity('expensereport').')';

		// Restrict to payments of expense reports the user is allowed to see
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'readall')) {
			$childids = DolibarrApiAccess::$user->getAllChildIds(1);
			$sql .= " AND e.fk_user_author IN (".$this->db->sanitize(implode(',', $childids)).")";
		}

		$sql .= $this->db->order($sortfield, $sortorder);
		if ($limit) {
			if ($page < 0) {
				$page = 0;
			}
			$offset = $limit * $page;

			$sql .= $this->db->plimit($limit + 1, $offset);
		}

		dol_syslog("API Rest request");
		$result = $this->db->query($sql);

		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			for ($i = 0; $i < $min; $i++) {
				$obj = $this->db->fetch_object($result);
				$paymentExpenseReport = new PaymentExpenseReport($this->db);
				if ($paymentExpenseReport->fetch($obj->rowid) > 0) {
					$list[] = $this->_cleanObjectDatas($paymentExpenseReport);
				}
			}
		} else {
			throw new RestException(503, 'Error when retrieving list of paymentexpensereport: ' . $this->db->lasterror());
		}

		return $list;
	}

	/**
	 * Get an expense report payment
	 *
	 * @since	20.0.0	Initial implementation
	 *
	 * @param	int		$pid	Payment ID
	 * @return	object			PaymentExpenseReport object
	 *
	 * @url     GET /payments/{pid}
	 *
	 * @throws RestException
	 */
	public function getPayment($pid)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'lire')) {
			throw new RestException(403);
		}

		$paymentExpenseReport = new PaymentExpenseReport($this->db);
		$result = $paymentExpenseReport->fetch($pid);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving payment of expense report: '.$paymentExpenseReport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'paymentExpenseReport not found');
		}

		// Check access to the parent expense report
		$result = $this->expensereport->fetch($paymentExpenseReport->fk_expensereport);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($paymentExpenseReport);
	}

	/**
	 * Create a payment for an expense report
	 *
	 * The amounts are in the currency of the expense report. multicurrency_tx is the rate of the reimbursement, taken by the expense report at its first payment. From a bank account in neither the currency of the expense report nor the company one, bank_amount is the amount debited from the account, in its currency.
	 *
	 * @since	20.0.0	Initial implementation
	 *
	 * @param	int		$id								ID of an expense report
	 * @param	array	$request_data   {@from body}	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int									ID of paymentExpenseReport
	 *
	 * @url     POST {id}/payments
	 * @throws RestException
	 */
	public function addPayment($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'to_paid')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validatepayment($request_data);

		if (isModEnabled("bank") && !((int) ($request_data['accountid'] ?? 0) > 0)) {
			throw new RestException(400, "accountid field missing");
		}

		// Check access to the parent expense report
		$result = $this->expensereport->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Exclude properties set from the route or by the server, so the payment is always created on the report checked above
		foreach (ExpenseReports::$FIELDSPAYMENTNOTUPDATABLE as $field) {
			unset($request_data[$field]);
		}

		$paymentExpenseReport = new PaymentExpenseReport($this->db);
		foreach ($request_data as $field => $value) {
			$paymentExpenseReport->$field = $this->_checkValForAPI($field, $value, $paymentExpenseReport);
		}
		$paymentExpenseReport->fk_expensereport = $this->expensereport->id;

		// Same checks as expensereport/payment/payment.php: only an approved report is paid, never more than the remainder
		if ($this->expensereport->status != ExpenseReport::STATUS_APPROVED) {
			throw new RestException(400, 'Expense report must be approved to be paid');
		}
		$totalpayment = 0;
		foreach ((array) $paymentExpenseReport->amounts as $value) {
			if (!is_numeric($value)) {
				throw new RestException(400, 'amounts must be numbers');
			}
			$totalpayment += (float) price2num($value, 'MT');
		}
		$totalpayment = (float) price2num($totalpayment, 'MT');
		$remaintopay = (float) price2num($this->expensereport->total_ttc - $this->expensereport->getSumPayments(), 'MT');
		if ($this->expensereport->isInForeignCurrency()) {
			$multicurrency_remaintopay = (float) price2num($this->expensereport->multicurrency_total_ttc - $this->expensereport->getSumPayments(1), 'MT');
			if ($totalpayment > $multicurrency_remaintopay) {
				throw new RestException(400, 'Payment higher than remainder to pay ('.$multicurrency_remaintopay.' '.$this->expensereport->multicurrency_code.')');
			}
		} elseif ($totalpayment > $remaintopay) {
			throw new RestException(400, 'Payment higher than remainder to pay ('.$remaintopay.')');
		}
		if (isset($request_data['bank_amount']) && !(is_numeric($request_data['bank_amount']) && (float) $request_data['bank_amount'] > 0)) {
			throw new RestException(400, 'bank_amount must be a positive number');
		}
		if (isset($request_data['multicurrency_tx']) && !(is_numeric($request_data['multicurrency_tx']) && (float) $request_data['multicurrency_tx'] > 0)) {
			throw new RestException(400, 'multicurrency_tx must be a positive number');
		}
		$paymentExpenseReport->multicurrency_amount = $totalpayment;
		$paymentExpenseReport->multicurrency_code = $this->expensereport->multicurrency_code;
		$paymentExpenseReport->bank_amount = (float) price2num($request_data['bank_amount'] ?? 0, 'MT');

		// Same sequence as expensereport/payment/payment.php: all or nothing
		$this->db->begin();

		if ($this->expensereport->isInForeignCurrency()) {
			if (isset($request_data['multicurrency_tx']) && (float) $request_data['multicurrency_tx'] != $this->expensereport->getMulticurrencyRate()
				&& $this->expensereport->setMulticurrencyRateAtPayment((float) $request_data['multicurrency_tx']) < 0) {
				$this->db->rollback();
				throw new RestException(400, $this->expensereport->error);
			}
			$remaintopay = (float) price2num($this->expensereport->total_ttc - $this->expensereport->getSumPayments(), 'MT');
			foreach ($paymentExpenseReport->amounts as $key => $value) {
				$paymentExpenseReport->amounts[$key] = ($totalpayment == $multicurrency_remaintopay ? $remaintopay : (float) price2num((float) $value / $this->expensereport->getMulticurrencyRate(), 'MT'));
			}
		}

		if ($paymentExpenseReport->create(DolibarrApiAccess::$user) < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : '.$paymentExpenseReport->errorsToString());
		}
		if (isModEnabled("bank")) {
			$result = $paymentExpenseReport->addPaymentToBank(
				DolibarrApiAccess::$user,
				'payment_expensereport',
				'(ExpenseReportPayment)',
				(int) $request_data['accountid'],
				'',
				''
			);
			if ($result <= 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : '.$paymentExpenseReport->errorsToString());
			}
		}

		if ($this->expensereport->isInForeignCurrency()) {
			$remaintopay = price2num($this->expensereport->multicurrency_total_ttc - $this->expensereport->getSumPayments(1), 'MT');
		} else {
			$remaintopay = price2num($this->expensereport->total_ttc - $this->expensereport->getSumPayments(), 'MT');
		}
		if ($remaintopay == 0 && $this->expensereport->setPaid($this->expensereport->id, DolibarrApiAccess::$user) < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Set paid error : '.$this->expensereport->errorsToString());
		}

		$this->db->commit();

		return $paymentExpenseReport->id;
	}

	/**
	 * Update a payment of an expense report
	 *
	 * @since	20.0.0	Initial implementation
	 * @since	24.0.2	Route changed from PUT {id}/payments to PUT {id}/payments/{idp}
	 *
	 * @param	int		$id				ID of ExpenseReport
	 * @param	int		$idp			ID of paymentExpenseReport
	 * @param	array	$request_data	data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	object
	 *
	 * @url     PUT {id}/payments/{idp}
	 * @throws RestException
	 */
	public function updatePayment($id, $idp, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('expensereport', 'to_paid')) {
			throw new RestException(403);
		}

		$paymentExpenseReport = new PaymentExpenseReport($this->db);
		$result = $paymentExpenseReport->fetch($idp);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving payment of expense report: '.$paymentExpenseReport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Payment of expense report not found');
		}

		// Check ids
		if ($id != $paymentExpenseReport->fk_expensereport) {
			throw new RestException(404, 'Payment id does not belongs to the Expense id');
		}

		// Check access to the parent expense report
		$result = $this->expensereport->fetch($paymentExpenseReport->fk_expensereport);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving expense report: '.$this->expensereport->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Expense report not found');
		}

		if (!DolibarrApi::_checkAccessToResource('expensereport', $this->expensereport)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// The payment card (expensereport/payment/card.php) edits nothing once the payment is created.
		// Only the date, the number and the note can change here. The amount and the payment type are also
		// on the bank line and decide the paid status of the report, so a change of them is refused.
		// Other fields (fk_bank, fk_user_creat, datec...) are set by the server and are ignored.
		$notepublic = $paymentExpenseReport->note_public;
		foreach ($request_data as $field => $value) {
			if ($field == 'amount') {
				if ((float) price2num($value, 'MT') != (float) price2num($paymentExpenseReport->amount, 'MT')) {
					throw new RestException(400, 'The amount of a payment can not be changed, delete the payment and create a new one');
				}
				continue;
			}
			if ($field == 'fk_typepayment') {
				if ((int) $value != (int) $paymentExpenseReport->fk_typepayment) {
					throw new RestException(400, 'The type of a payment can not be changed, delete the payment and create a new one');
				}
				continue;
			}
			if ($field == 'note' || $field == 'note_public') {	// fetch() loads the note into note_public, update() saves note
				$notepublic = $this->_checkValForAPI($field, $value, $paymentExpenseReport);
				continue;
			}
			if (!in_array($field, array('datep', 'num_payment'))) {
				continue;
			}
			$paymentExpenseReport->$field = $this->_checkValForAPI($field, $value, $paymentExpenseReport);
		}
		$paymentExpenseReport->note_public = $notepublic;
		$paymentExpenseReport->note = $notepublic;
		$paymentExpenseReport->fk_user_modif = DolibarrApiAccess::$user->id;

		if ($paymentExpenseReport->update(DolibarrApiAccess::$user) > 0) {
			return $this->getPayment($idp);
		} else {
			throw new RestException(500, $paymentExpenseReport->errorsToString());
		}
	}

	/**
	 * Delete paymentExpenseReport
	 *
	 * @param 	int    $id    ID of payment ExpenseReport
	 * @return 	array
	 *
	 * @url     DELETE {id}/payments/{idp}
	 */
	/*public function delete($id, $idp)
	 {
		 if (!DolibarrApiAccess::$user->hasRight('expensereport', 'creer') {
		 throw new RestException(403);
		 }
		 $paymentExpenseReport = new PaymentExpenseReport($this->db);
		 $result = $paymentExpenseReport->fetch($idp);
		 if (!$result) {
			 throw new RestException(404, 'paymentExpenseReport not found');
		 }

		 if ($paymentExpenseReport->delete(DolibarrApiAccess::$user) < 0) {
			 throw new RestException(403, 'error when deleting paymentExpenseReport');
		 }

		 return array(
			 'success' => array(
				 'code' => 200,
				 'message' => 'paymentExpenseReport deleted'
			 )
		 );
	 }*/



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

		unset($object->fk_statut);
		unset($object->statut);
		unset($object->user);
		unset($object->thirdparty);

		unset($object->cond_reglement);
		unset($object->shipping_method_id);

		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);

		unset($object->code_paiement);
		unset($object->code_statut);
		unset($object->fk_c_paiement);
		unset($object->fk_incoterms);
		unset($object->label_incoterms);
		unset($object->location_incoterms);
		unset($object->mode_reglement_id);
		unset($object->cond_reglement_id);

		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->cond_reglement_id);
		unset($object->contact);
		unset($object->contact_id);

		unset($object->state);
		unset($object->state_id);
		unset($object->state_code);
		unset($object->country);
		unset($object->country_id);
		unset($object->country_code);

		unset($object->note); // We already use note_public and note_pricate
		unset($object->line); // Work buffer of addline()/updateline(), it embeds the db handler (a resource with pgsql)

		return $object;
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
		$expensereport = array();
		foreach (ExpenseReports::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$expensereport[$field] = $data[$field];
		}
		return $expensereport;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,string> $data   Array with data to verify
	 * @return array<string,string>
	 * @throws  RestException
	 */
	private function _validatepayment($data)
	{
		if ($data === null) {
			$data = array();
		}
		$expensereport = array();
		foreach (ExpenseReports::$FIELDSPAYMENT as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$expensereport[$field] = $data[$field];
		}
		return $expensereport;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,null|int|float|string>	$data	Data to validate
	 * @return array<string,null|int|float|string>			Return array with validated mandatory fields and their value
	 *
	 * @throws RestException
	 */
	private function _validateLine($data)
	{
		if ($data === null) {
			$data = array();
		}
		$expenseReport = array();
		foreach (ExpenseReports::$FIELDSLINE as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$expenseReport[$field] = $data[$field];
		}
		return $expenseReport;
	}
}
