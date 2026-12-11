<?php
/*
 * Copyright (C) 2023 Marc Chenebaux <marc.chenebaux@maj44.com>
 * Copyright (C) 2025-2026	MDW			<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025-2026  Frédéric France         <frederic.france@free.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/salaries/class/salary.class.php';
require_once DOL_DOCUMENT_ROOT.'/salaries/class/paymentsalary.class.php';


/**
 * API class for salaries
 *
 * @access protected
 * @class DolibarrApiAccess {@requires user,external}
 */
class Salaries extends DolibarrApi
{
	/**
	 * @var string[] Mandatory fields, checked when creating an object
	 */
	public static $FIELDS = array(
		'fk_user',
		'label',
		'amount',
	);

	/**
	 * @var string[] Mandatory fields for mayment, checked when creating an object
	 */
	public static $FIELDSPAYMENT = array(
		"paiementtype",
		'datepaye',
		'chid',
		'amounts',
	);


	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
	}

	/**
	 * Get the list of salaries.
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string    $sortfield  Sort field
	 * @param string    $sortorder  Sort order
	 * @param int       $limit      Limit for list
	 * @param int       $page       Page number
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.fk_user:=:6) and (t.datep:>:'20250101')"
	 * @param int		$count		Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                List of salary objects
	 * @phan-return Salary[]|array{count:int}
	 * @phpstan-return Salary[]|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $count = 0)
	{
		$list = array();

		if (!DolibarrApiAccess::$user->hasRight('salaries', 'read')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readchild')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			throw new RestException(403);
		}

		$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "salary as t";
		$sql .= ' WHERE t.entity IN ('.getEntity('user').')';
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			if (!DolibarrApiAccess::$user->hasRight('salaries', 'readchild')) {
				$sql .= ' AND t.fk_user = '.((int) DolibarrApiAccess::$user->id);
			} else {
				$childids = DolibarrApiAccess::$user->getAllChildIds(1);
				$sql .= ' AND t.fk_user IN ('.$this->db->sanitize(implode(',', $childids)).')';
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

		dol_syslog("API Rest request");
		$result = $this->db->query($sql);

		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			for ($i = 0; $i < $min; $i++) {
				$obj = $this->db->fetch_object($result);
				$salary = new Salary($this->db);
				if ($salary->fetch($obj->rowid) > 0) {
					$list[] = $this->_cleanObjectDatas($salary);
				}
			}
		} else {
			$errorcol = $this->checkSortFieldColumnsAgainstDb($sortfield, array('t' => 'salary'));
			if ($errorcol !== '') {
				throw new RestException(400, 'Error when validating parameter sortfield -> '.$errorcol);
			}
			dol_syslog(__METHOD__.' SQL error when retrieving list of salaries: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving list of salaries');
		}

		return $list;
	}

	/**
	 * Get salary by ID.
	 *
	 * @param 	int    $id    	ID of salary (use 0 to get a specimen record)
	 * @return 	Object			Salary object
	 *
	 * @throws RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'read')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readchild')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			throw new RestException(403);
		}

		$salary = new Salary($this->db);
		if ($id == 0) {
			$result = $salary->initAsSpecimen();
		} else {
			$result = $salary->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'salary not found');
		}

		if ($id > 0 && !DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			if (!DolibarrApiAccess::$user->hasRight('salaries', 'readchild')) {
				if ($salary->fk_user != DolibarrApiAccess::$user->id) {
					throw new RestException(404, 'salary not found');
				}
			} else {
				$childids = DolibarrApiAccess::$user->getAllChildIds(1);
				if (!in_array($salary->fk_user, $childids)) {
					throw new RestException(404, 'salary not found');
				}
			}
		}

		return $this->_cleanObjectDatas($salary);
	}

	/**
	 * Create salary object
	 *
	 * @param 	array $request_data    	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	int 					ID of salary
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'write')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		$salary = new Salary($this->db);
		foreach ($request_data as $field => $value) {
			$salary->$field = $this->_checkValForAPI($field, $value, $salary);
		}

		if ($salary->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating salary', array_merge(array($salary->error), $salary->errors));
		}
		return $salary->id;
	}

	/**
	 * Update salary
	 *
	 * @param 	int    	$id              	ID of salary
	 * @param 	array  	$request_data    	Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'write')) {
			throw new RestException(403);
		}

		$salary = new Salary($this->db);
		$result = $salary->fetch($id);
		if (!$result) {
			throw new RestException(404, 'salary not found');
		}

		$this->_checkAccessToSalary($salary);

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			$salary->$field = $this->_checkValForAPI($field, $value, $salary);
		}

		// If the fk_user attribute is used to attach the salary to another employee, this employee
		// must also be inside the scope allowed to the current user
		$this->_checkAccessToSalary($salary);

		if ($salary->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $salary->errorsToString());
		}
	}

	/**
	 * Delete salary
	 *
	 * @param int    $id    ID of salary
	 * @return array
	 */
	/*public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'delete')) {
			throw new RestException(403);
		}
		$salary = new Salary($this->db);
		$result = $salary->fetch($id);
		if (!$result) {
			throw new RestException(404, 'salary not found');
		}

		if ($salary->delete(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'error when deleting salary');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'salary deleted'
			)
		);
	}*/


	/**
	 * Get the list of payment of salaries.
	 *
	 * @param string    $sortfield  Sort field
	 * @param string    $sortorder  Sort order
	 * @param int       $limit      Limit for list
	 * @param int       $page       Page number
	 * @return array                List of paymentsalary objects
	 * @phan-return PaymentSalary[]
	 * @phpstan-return PaymentSalary[]
	 *
	 * @url     GET /payments
	 *
	 * @throws RestException
	 */
	public function getAllPayments($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0)
	{
		$list = array();

		if (!DolibarrApiAccess::$user->hasRight('salaries', 'read')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readchild')
			&& !DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid FROM " . MAIN_DB_PREFIX . "payment_salary as t, ".MAIN_DB_PREFIX."salary as s";
		$sql .= ' WHERE s.rowid = t.fk_salary AND t.entity IN ('.getEntity('salary').')';
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			if (!DolibarrApiAccess::$user->hasRight('salaries', 'readchild')) {
				$sql .= ' AND s.fk_user = '.((int) DolibarrApiAccess::$user->id);
			} else {
				$childids = DolibarrApiAccess::$user->getAllChildIds(1);
				$sql .= ' AND s.fk_user IN ('.$this->db->sanitize(implode(',', $childids)).')';
			}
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
				$paymentsalary = new PaymentSalary($this->db);
				if ($paymentsalary->fetch($obj->rowid) > 0) {
					$list[] = $this->_cleanObjectDatas($paymentsalary);
				}
			}
		} else {
			$errorcol = $this->checkSortFieldColumnsAgainstDb($sortfield, array('t' => 'payment_salary', 's' => 'salary'));
			if ($errorcol !== '') {
				throw new RestException(400, 'Error when validating parameter sortfield -> '.$errorcol);
			}
			dol_syslog(__METHOD__.' SQL error when retrieving list of paymentsalaries: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving list of paymentsalaries');
		}

		return $list;
	}

	/**
	 * Get a given payment.
	 *
	 * @param 	int    $pid    	ID of payment salary
	 * @return 	Object 			PaymentSalary object
	 *
	 * @url     GET /payments/{pid}
	 *
	 * @throws RestException
	 */
	public function getPayments($pid)
	{
		// A payment of salary can be done on different salaries of different users, so only users with permission
		// to read all area allowed.
		// TODO To support read or readchild case, the get must be done with a SQL that include the paid user with
		// a where on current user and childids of current user.
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			throw new RestException(403);
		}

		$paymentsalary = new PaymentSalary($this->db);
		$result = $paymentsalary->fetch($pid);
		if ($result <= 0 || empty($paymentsalary->id)) {
			throw new RestException(404, 'paymentsalary not found');
		}

		return $this->_cleanObjectDatas($paymentsalary);
	}

	/**
	 * Create payment salary on a salary
	 *
	 * @param 	int		$id					Id of salary
	 * @param 	array 	$request_data    	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	int 						ID of paymentsalary
	 *
	 * @url     POST {id}/payments
	 *
	 * @throws RestException
	 */
	public function addPayment($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'write')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validatepayments($request_data);

		$salary = new Salary($this->db);
		if ($salary->fetch($id) <= 0 || empty($salary->id)) {
			throw new RestException(404, 'Salary not found');
		}
		$this->_checkAccessToSalary($salary);
		// create() pays the salaries that are the keys of amounts, not {id}
		if (!is_array($request_data['amounts']) || array_diff(array_keys($request_data['amounts']), array($salary->id))) {
			throw new RestException(400, 'amounts must be keyed by the salary id '.$salary->id);
		}

		$paymentsalary = new PaymentSalary($this->db);
		$paymentsalary->fk_salary = $id;
		foreach ($request_data as $field => $value) {
			$paymentsalary->$field = $this->_checkValForAPI($field, $value, $paymentsalary);
		}
		// create() and addPaymentToBank() read fk_typepayment, the mandatory field is paiementtype
		if (empty($paymentsalary->fk_typepayment)) {
			$paymentsalary->fk_typepayment = (int) $request_data['paiementtype'];
		}

		// Payment and bank line are written together, or not at all
		$this->db->begin();

		if ($paymentsalary->create(DolibarrApiAccess::$user, 1) < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : '.$paymentsalary->errorsToString());
		}
		if (isModEnabled("bank")) {
			$result = $paymentsalary->addPaymentToBank(
				DolibarrApiAccess::$user,
				'payment_salary',
				'(SalaryPayment)',
				(int) $request_data['accountid'],
				'',
				''
			);
			if ($result <= 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : '.$paymentsalary->errorsToString());
			}
		}

		$this->db->commit();

		return $paymentsalary->id;
	}

	/**
	 * Update paymentsalary
	 *
	 * @param 	int    $id              ID of paymentsalary
	 * @param 	array  $request_data    data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object					PaymentSalary object
	 *
	 * @url     PUT {id}/payments
	 *
	 * @throws RestException
	 */
	public function updatePayment($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('salaries', 'write')) {
			throw new RestException(403);
		}

		$paymentsalary = new PaymentSalary($this->db);
		$result = $paymentsalary->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Payment salary not found');
		}

		// Check the salary the payment is attached to is inside the scope of the current user
		$salary = new Salary($this->db);
		if ($salary->fetch($paymentsalary->fk_salary) <= 0) {
			throw new RestException(404, 'Salary not found');
		}
		$this->_checkAccessToSalary($salary);

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			$paymentsalary->$field = $this->_checkValForAPI($field, $value, $paymentsalary);
		}

		// If the fk_salary attribute is used to attach the payment to another salary, this salary
		// must also be inside the scope allowed to the current user
		if ((int) $paymentsalary->fk_salary != (int) $salary->id) {
			$salarytarget = new Salary($this->db);
			if ($salarytarget->fetch($paymentsalary->fk_salary) <= 0) {
				throw new RestException(404, 'Salary not found');
			}
			$this->_checkAccessToSalary($salarytarget);
		}

		if ($paymentsalary->update(DolibarrApiAccess::$user) > 0) {
			return $this->_cleanObjectDatas($paymentsalary);
		} else {
			throw new RestException(500, $paymentsalary->errorsToString());
		}
	}

	/**
	 * Delete a payment salary
	 *
	 * @param int    $id    ID of payment salary
	 * @return array
	 *
	 * @url     DELETE {id}/payments
	 */
	/*public function delete($id)
	 {
	 if (!DolibarrApiAccess::$user->hasRight('salaries', 'delete')) {
	 throw new RestException(403);
	 }
	 $paymentsalary = new PaymentSalary($this->db);
	 $result = $paymentsalary->fetch($id);
	 if (!$result) {
	 throw new RestException(404, 'paymentsalary not found');
	 }

	 if ($paymentsalary->delete(DolibarrApiAccess::$user) < 0) {
	 throw new RestException(500, 'error when deleting paymentsalary');
	 }

	 return array(
	 'success' => array(
	 'code' => 200,
	 'message' => 'paymentsalary deleted'
	 )
	 );
	 }*/


	/**
	 * Check the current user can access the salary record of another user.
	 * Same three-tier rule as salaries/card.php and the get() method:
	 * readall allows all, readchild allows salaries of user and subordinates,
	 * otherwise only salaries of the current user are allowed.
	 * Throw 404 (and not 403) to avoid disclosing existence of the salary.
	 *
	 * @param   Salary  $salary     Salary object (with property fk_user loaded)
	 * @return  void
	 *
	 * @throws RestException
	 */
	private function _checkAccessToSalary($salary)
	{
		if (DolibarrApiAccess::$user->hasRight('salaries', 'readall')) {
			return;
		}
		if (DolibarrApiAccess::$user->hasRight('salaries', 'readchild')) {
			$childids = DolibarrApiAccess::$user->getAllChildIds(1);
			if (!in_array($salary->fk_user, $childids)) {
				throw new RestException(404, 'salary not found');
			}
			return;
		}
		if ((int) $salary->fk_user != (int) DolibarrApiAccess::$user->id) {
			throw new RestException(404, 'salary not found');
		}
	}

	/**
	 * Validate fields before creating an object
	 *
	 * @param ?array<string,string> $data   Data to validate
	 * @return array<string,string>
	 *
	 * @throws RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$salary = array();
		foreach (Salaries::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$salary[$field] = $data[$field];
		}
		return $salary;
	}

	/**
	 * Validate fields before creating an object
	 *
	 * @param ?array<string,string> $data   Data to validate
	 * @return array<string,string>
	 *
	 * @throws RestException
	 */
	private function _validatepayments($data)
	{
		if ($data === null) {
			$data = array();
		}
		$paymentsalary = array();
		$fields = Salaries::$FIELDSPAYMENT;
		if (isModEnabled("bank")) {
			array_push($fields, "accountid");
		}
		foreach ($fields as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$paymentsalary[$field] = $data[$field];
		}
		return $paymentsalary;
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

		unset($object->rowid);

		return $object;
	}
}
