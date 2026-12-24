<?php
/* Copyright (C) 2026 Keveen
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

require_once DOL_DOCUMENT_ROOT.'/loan/class/loan.class.php';
require_once DOL_DOCUMENT_ROOT.'/loan/class/loanschedule.class.php';
require_once DOL_DOCUMENT_ROOT.'/loan/class/paymentloan.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/loan.lib.php';

/**
 * API class for loans
 *
 * @since	25.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Loans extends DolibarrApi
{
	/**
	 * @var string[]	Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'label',
		'capital',
		'datestart',
		'dateend',
		'nbterm',
		'rate',
	);

	/**
	 * @var Loan {@type Loan}
	 */
	public $loan;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;

		$this->db = $db;
		$this->loan = new Loan($this->db);
	}

	/**
	 * Get a loan
	 *
	 * Return an array with loan information. The property totalpaid is the capital already repaid.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of loan (use 0 to get a specimen record)
	 * @return	Object			Object with cleaned properties
	 *
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	500		System error
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'read')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$this->loan->initAsSpecimen();
		} else {
			$this->_fetchLoan($id);
			$this->loan->totalpaid = (float) $this->loan->getSumPayment();
		}

		return $this->_cleanObjectDatas($this->loan);
	}

	/**
	 * List loans
	 *
	 * Get a list of loans
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	string		$sortfield			Sort field
	 * @param	string		$sortorder			Sort order
	 * @param	int			$limit				List limit
	 * @param	int			$page				Page number
	 * @param	string		$sqlfilters			Other criteria to filter answers separated by a comma. Syntax example "(t.label:like:'Car%') and (t.datestart:>:'20260101')"
	 * @param	string		$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param	bool		$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param	int			$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return	array							Array of loan objects
	 * @phan-return Loan[]|array{data:Loan[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return Loan[]|array{data:Loan[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws	RestException	400		Bad value for parameter sqlfilters
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	503		System error
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		// A loan is not linked to a third party, so an external user can not see any of them
		if (!DolibarrApiAccess::$user->hasRight('loan', 'read') || DolibarrApiAccess::$user->socid > 0) {
			throw new RestException(403);
		}

		$obj_ret = array();

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."loan as t";
		$sql .= " WHERE t.entity IN (".getEntity('loan').")";

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'loan'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		// This query will return the total number of loans with the filters given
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
		if (!$result) {
			dol_syslog(__METHOD__.' SQL error when retrieving loan list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving loan list');
		}

		$num = $this->db->num_rows($result);
		$min = min($num, ($limit <= 0 ? $num : $limit));
		$i = 0;
		while ($i < $min) {
			$obj = $this->db->fetch_object($result);
			$loan_static = new Loan($this->db);
			if ($loan_static->fetch($obj->rowid) > 0) {
				$loan_static->totalpaid = (float) $loan_static->getSumPayment();
				$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($loan_static), $properties);
			}
			$i++;
		}

		// If $pagination_data is true, the response contains the element data with all values and the element pagination
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			$total = $this->db->fetch_object($totalsResult)->total;

			$tmp = $obj_ret;
			$obj_ret = array();

			$obj_ret['data'] = $tmp;
			$obj_ret['pagination'] = array(
				'total' => (int) $total,
				'page' => $page, //count starts from 0
				'page_count' => ($limit > 0 ? (int) ceil((int) $total / $limit) : 1),
				'limit' => $limit
			);
		}

		return $obj_ret;
	}

	/**
	 * Create a loan
	 *
	 * Mandatory fields: label, capital, datestart (date of the first payment, timestamp), dateend (timestamp), nbterm (number of payments), rate (annual rate in percent, 0 allowed) and, if the bank module is enabled, fk_bank (id of the bank account).
	 * The accounting accounts account_capital, account_insurance and account_interest are the ones of the setup of the module when they are not provided.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of loan
	 *
	 * @throws	RestException	400		Missing or invalid field
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	500		System error
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'write') || DolibarrApiAccess::$user->socid > 0) {
			throw new RestException(403, "Insufficient rights");
		}

		// Check mandatory fields
		$this->_validate($request_data);

		// Same default values as loan/card.php
		$this->loan->account_capital = getDolGlobalString('LOAN_ACCOUNTING_ACCOUNT_CAPITAL');
		$this->loan->account_insurance = getDolGlobalString('LOAN_ACCOUNTING_ACCOUNT_INSURANCE');
		$this->loan->account_interest = getDolGlobalString('LOAN_ACCOUNTING_ACCOUNT_INTEREST');
		$this->loan->fk_bank = 0;

		$this->_setLoanFields($request_data);
		$this->_checkLoan();

		if ($this->loan->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error when creating loan: '.$this->loan->errorsToString());
		}

		return (int) $this->loan->id;
	}

	/**
	 * Update a loan
	 *
	 * The payments and the schedule of the loan are not modified. Use the route settopaid to change the status.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of loan
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object					Updated object
	 *
	 * @throws	RestException	400		Invalid field
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	500		System error
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'write')) {
			throw new RestException(403, "Insufficient rights");
		}

		$this->_fetchLoan($id);

		$this->_setLoanFields($request_data === null ? array() : $request_data);
		$this->_checkLoan();

		$this->db->begin();

		$result = $this->loan->update(DolibarrApiAccess::$user);
		// Loan::update() does not save the notes
		foreach (array('note_public' => '_public', 'note_private' => '_private') as $field => $suffix) {
			if ($result > 0 && isset($request_data[$field])) {
				$result = $this->loan->update_note($this->loan->$field, $suffix, 1);
			}
		}

		if ($result <= 0) {
			$this->db->rollback();
			throw new RestException(500, 'Error when updating loan: '.$this->loan->errorsToString());
		}

		$this->db->commit();

		return $this->get($id);
	}

	/**
	 * Delete a loan
	 *
	 * The payments of the loan are deleted too.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of loan
	 * @return	array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	500		System error
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'delete')) {
			throw new RestException(403, "Insufficient rights");
		}

		$this->_fetchLoan($id);

		// Same as loan/card.php, so triggers can read the deleted loan
		$this->loan->oldcopy = dol_clone($this->loan, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty
		if ($this->loan->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when deleting loan: '.$this->loan->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Loan deleted'
			)
		);
	}

	/**
	 * Classify a loan as paid
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of loan
	 * @return	Object			Updated object
	 *
	 * @url		POST {id}/settopaid
	 *
	 * @throws	RestException	400		Loan already paid
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	500		System error
	 */
	public function settopaid($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'write')) {
			throw new RestException(403, "Insufficient rights");
		}

		$this->_fetchLoan($id);

		if ($this->loan->paid == Loan::STATUS_PAID) {
			throw new RestException(400, 'The loan is already classified as paid');
		}
		if ($this->loan->setPaid(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when classifying loan as paid: '.$this->loan->errorsToString());
		}

		return $this->get($id);
	}

	/**
	 * Get the schedule of a loan
	 *
	 * The list is empty if no schedule was recorded for the loan.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of loan
	 * @return	array			List of the expected payments
	 * @phan-return array<int,array{id:int,datep:int|string,amount_capital:float,amount_insurance:float,amount_interest:float,fk_payment_loan:int}>
	 * @phpstan-return array<int,array{id:int,datep:int|string,amount_capital:float,amount_insurance:float,amount_interest:float,fk_payment_loan:int}>
	 *
	 * @url		GET {id}/schedule
	 *
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	500		System error
	 */
	public function getSchedule($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'read')) {
			throw new RestException(403);
		}

		$this->_fetchLoan($id);

		$schedule = new LoanSchedule($this->db);
		if ($schedule->fetchAll($this->loan->id) < 0) {
			throw new RestException(500, 'Error when retrieving the schedule of the loan: '.$schedule->errorsToString());
		}

		$list = array();
		foreach ($schedule->lines as $line) {
			$list[] = array(
				'id' => (int) $line->id,
				'datep' => $line->datep,
				'amount_capital' => (float) $line->amount_capital,
				'amount_insurance' => (float) $line->amount_insurance,
				'amount_interest' => (float) $line->amount_interest,
				'fk_payment_loan' => (int) $line->fk_payment_loan
			);
		}

		return $list;
	}

	/**
	 * Get the payments of a loan
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of loan
	 * @return	array			List of the payments done
	 * @phan-return array<int,array{id:int,datep:int|string,amount_capital:float,amount_insurance:float,amount_interest:float,fk_typepayment:int,num_payment:?string,fk_bank:int}>
	 * @phpstan-return array<int,array{id:int,datep:int|string,amount_capital:float,amount_insurance:float,amount_interest:float,fk_typepayment:int,num_payment:?string,fk_bank:int}>
	 *
	 * @url		GET {id}/payments
	 *
	 * @throws	RestException	403		Not allowed
	 * @throws	RestException	404		Loan not found
	 * @throws	RestException	503		System error
	 */
	public function getPayments($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('loan', 'read')) {
			throw new RestException(403);
		}

		$this->_fetchLoan($id);

		$sql = "SELECT p.rowid, p.datep, p.amount_capital, p.amount_insurance, p.amount_interest, p.fk_typepayment, p.num_payment, p.fk_bank";
		$sql .= " FROM ".MAIN_DB_PREFIX."payment_loan as p";
		$sql .= " WHERE p.fk_loan = ".((int) $this->loan->id);
		$sql .= " ORDER BY p.datep ASC, p.rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' SQL error when retrieving loan payments: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving loan payments');
		}

		$list = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$list[] = array(
				'id' => (int) $obj->rowid,
				'datep' => $this->db->jdate($obj->datep),
				'amount_capital' => (float) $obj->amount_capital,
				'amount_insurance' => (float) $obj->amount_insurance,
				'amount_interest' => (float) $obj->amount_interest,
				'fk_typepayment' => (int) $obj->fk_typepayment,
				'num_payment' => $obj->num_payment,
				'fk_bank' => (int) $obj->fk_bank
			);
		}
		$this->db->free($resql);

		return $list;
	}

	/**
	 * Load the loan into $this->loan and check that the user can access it
	 *
	 * @param	int		$id		ID of loan
	 * @return	void
	 *
	 * @throws	RestException
	 */
	private function _fetchLoan($id)
	{
		$result = $this->loan->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving loan: '.$this->loan->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Loan not found');
		}

		if (!DolibarrApi::_checkAccessToResource('loan', $this->loan->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
	}

	/**
	 * Set the properties of $this->loan from the data of the request
	 *
	 * @param	array<string,mixed>	$request_data	Request data
	 * @return	void
	 *
	 * @throws	RestException
	 */
	private function _setLoanFields($request_data)
	{
		foreach ($request_data as $field => $value) {
			if ($field === 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->loan->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field === 'paid' && (int) $value != (int) $this->loan->paid) {
				throw new RestException(400, "Field 'paid' can't be set here. Use the route settopaid to classify the loan as paid.");
			}

			$this->loan->$field = $this->_checkValForAPI($field, $value, $this->loan);
		}
	}

	/**
	 * Check the values of $this->loan before saving it
	 *
	 * @return	void
	 *
	 * @throws	RestException
	 */
	private function _checkLoan()
	{
		if (trim((string) $this->loan->label) === '') {
			throw new RestException(400, "Field 'label' must not be empty");
		}
		foreach (array('capital', 'nbterm') as $field) {
			if (!is_numeric($this->loan->$field) || $this->loan->$field <= 0) {
				throw new RestException(400, "Field '".$field."' must be a number greater than 0");
			}
		}
		if (!is_numeric($this->loan->rate) || $this->loan->rate < 0) {
			throw new RestException(400, "Field 'rate' must be a number, 0 or more");
		}
		foreach (array('insurance_amount', 'balloon_amount') as $field) {
			if (!empty($this->loan->$field) && (!is_numeric($this->loan->$field) || $this->loan->$field < 0)) {
				throw new RestException(400, "Field '".$field."' must be a number, 0 or more");
			}
		}
		if ((float) $this->loan->balloon_amount > (float) $this->loan->capital) {
			throw new RestException(400, "Field 'balloon_amount' must not be greater than the capital");
		}
		foreach (array('datestart', 'dateend') as $field) {
			if (!is_numeric($this->loan->$field)) {
				throw new RestException(400, "Field '".$field."' must be a timestamp");
			}
		}
		if ($this->loan->dateend < $this->loan->datestart) {
			throw new RestException(400, 'The end date of the loan is before its start date');
		}
		if (!array_key_exists((int) $this->loan->frequency, loanFrequencies())) {
			throw new RestException(400, "Field 'frequency' must be one of ".implode(', ', array_keys(loanFrequencies())));
		}
		if (!array_key_exists((int) $this->loan->charge_type, loanChargeTypes())) {
			throw new RestException(400, "Field 'charge_type' must be one of ".implode(', ', array_keys(loanChargeTypes())));
		}

		if (isModEnabled('bank')) {
			require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
			$account = new Account($this->db);
			if ((int) $this->loan->fk_bank <= 0 || $account->fetch((int) $this->loan->fk_bank) <= 0) {
				throw new RestException(400, "Field 'fk_bank' must be the id of a bank account");
			}
			if (!DolibarrApi::_checkAccessToResource('banque', $account->id, 'bank_account')) {
				throw new RestException(403, 'Access to this bank account is not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if (isModEnabled('accounting')) {
			foreach (array('account_capital', 'account_insurance', 'account_interest') as $field) {
				if (empty($this->loan->$field)) {
					throw new RestException(400, "Field '".$field."' is required when the accounting module is enabled");
				}
			}
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 *
	 * @param	Loan	$object		Object to clean
	 * @return	Object				Object with cleaned properties
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		// The parent method removes fk_bank, but here it is the bank account of the loan and not a bank transaction
		$fk_bank = (int) $object->fk_bank;
		$object = parent::_cleanObjectDatas($object);
		$object->fk_bank = $fk_bank;

		unset($object->labelStatus);
		unset($object->labelStatusShort);

		return $object;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Validate fields before creating an object
	 *
	 * @param ?array<string,string> $data   Data to validate
	 * @return array<string,string>
	 *
	 * @throws	RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$loan = array();
		foreach (Loans::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, $field." field missing");
			}
			$loan[$field] = $data[$field];
		}
		return $loan;
	}
}
