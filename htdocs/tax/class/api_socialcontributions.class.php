<?php
/*
 * Copyright (C) 2026 Xabier Trigo Losada <xabi@galicloud.com>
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

require_once DOL_DOCUMENT_ROOT.'/compta/sociales/class/chargesociales.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/sociales/class/paymentsocialcontribution.class.php';
// PaymentSocialContribution::delete() instantiates AccountLine without requiring
// it; load it here so deleting a bank-linked payment via the API does not fatal.
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

/**
 * API class for social/fiscal contributions (taxes) and their payments
 *
 * @property DoliDB $db
 * @access protected
 * @class DolibarrApiAccess {@requires user,external}
 */
class SocialContributions extends DolibarrApi
{
	/**
	 * @var string[] Mandatory fields, checked when creating a social contribution
	 */
	public static $FIELDS = array(
		'fk_type',
		'date_ech',
		'period',
		'amount',
		'label',
	);

	/**
	 * @var string[] Mandatory fields, checked when creating a payment
	 */
	public static $PAYMENT_FIELDS = array(
		'datepaye',
		'amount',
		'paiementtype',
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
	 * Get properties of a social contribution object.
	 *
	 * @param	int		$id		ID of the social contribution (use 0 to get a specimen record)
	 * @return  Object			Object with cleaned properties
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Social contribution not found
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'lire')) {
			throw new RestException(403);
		}

		$contrib = new ChargeSociales($this->db);
		if ($id == 0) {
			$result = $contrib->initAsSpecimen();
		} else {
			$result = $contrib->fetch($id);
		}
		if ($result <= 0 || ($id != 0 && empty($contrib->id))) {
			throw new RestException(404, 'Social contribution not found');
		}

		return $this->_cleanObjectDatas($contrib);
	}

	/**
	 * List social contributions.
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string	$sortfield			Sort field
	 * @param string	$sortorder			Sort order
	 * @param int		$limit				Limit for list
	 * @param int		$page				Page number
	 * @param string	$sqlfilters			Other criteria to filter answers separated by a comma. Syntax example "(t.date_ech:>=:'20240101') and (t.amount:<:100)"
	 * @param string	$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool		$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array						Array of social contribution objects
	 * @phan-return ChargeSociales[]|array{data:ChargeSociales[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return ChargeSociales[]|array{data:ChargeSociales[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException 400 Bad value for sqlfilters
	 * @throws RestException 403 Access denied
	 * @throws RestException 503 Error when retrieving list
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'lire')) {
			throw new RestException(403);
		}

		$obj_ret = array();

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."chargesociales AS t";
		$sql .= " WHERE t.entity IN (".getEntity('chargesociales').")";

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		// This query will count total records matching the filters (before pagination)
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

		dol_syslog("API Rest request");
		$result = $this->db->query($sql);

		if (!$result) {
			throw new RestException(503, 'Error when retrieving list of social contributions: '.$this->db->lasterror());
		}

		$num = $this->db->num_rows($result);
		$min = min($num, ($limit <= 0 ? $num : $limit));
		for ($i = 0; $i < $min; $i++) {
			$obj = $this->db->fetch_object($result);
			$contrib = new ChargeSociales($this->db);
			if ($contrib->fetch($obj->rowid) > 0) {
				$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($contrib), $properties);
			}
		}

		// If $pagination_data is true, the response will contain the element data with all values
		// and the element pagination with pagination data (total, page, page_count, limit)
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			$total = $this->db->fetch_object($totalsResult)->total;

			$tmp = $obj_ret;
			$obj_ret = array();

			$obj_ret['data'] = $tmp;
			$obj_ret['pagination'] = array(
				'total' => (int) $total,
				'page' => $page, // count starts from 0
				'page_count' => ($limit > 0 ? (int) ceil((int) $total / $limit) : 1),
				'limit' => $limit
			);
		}

		return $obj_ret;
	}

	/**
	 * Create a social contribution.
	 *
	 * The type can be given with fk_type (rowid) or type_code (code of an active type of the country of the company).
	 *
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of the created social contribution
	 *
	 * @throws RestException 400 Missing mandatory field or unknown type code
	 * @throws RestException 403 Access denied
	 * @throws RestException 500 Error when creating the social contribution
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'creer')) {
			throw new RestException(403);
		}

		$request_data = $this->_resolveTypeCode($request_data);

		// Check mandatory fields
		$this->_validate($request_data);

		$contrib = new ChargeSociales($this->db);
		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$contrib->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			// The business class stores the contribution type id in property "type" (int)
			if ($field == 'fk_type') {
				$contrib->type = (int) $value;
				continue;
			}

			$contrib->$field = $this->_checkValForAPI($field, $value, $contrib);
		}

		if ($contrib->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error when creating social contribution: '.$contrib->errorsToString());
		}

		return $contrib->id;
	}

	/**
	 * Update a social contribution.
	 *
	 * @param	int		$id				ID of the social contribution
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return  Object					Updated object with cleaned properties
	 *
	 * @throws RestException 400 Unknown type code
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Social contribution not found
	 * @throws RestException 500 Error when updating the social contribution
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'creer')) {
			throw new RestException(403);
		}

		$request_data = $this->_resolveTypeCode($request_data);

		$contrib = new ChargeSociales($this->db);
		$result = $contrib->fetch($id);
		if ($result <= 0 || empty($contrib->id)) {
			throw new RestException(404, 'Social contribution not found');
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$contrib->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$contrib->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $contrib);
				}
				continue;
			}
			// The business class stores the contribution type id in property "type" (int)
			if ($field == 'fk_type') {
				$contrib->type = (int) $value;
				continue;
			}

			$contrib->$field = $this->_checkValForAPI($field, $value, $contrib);
		}

		if ($contrib->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, 'Error when updating social contribution: '.$contrib->errorsToString());
		}
	}

	/**
	 * Delete a social contribution.
	 *
	 * @param	int		$id		ID of the social contribution
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 403 Access denied, or social contribution with payments
	 * @throws RestException 404 Social contribution not found
	 * @throws RestException 500 Error when deleting the social contribution
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'supprimer')) {
			throw new RestException(403);
		}

		$contrib = new ChargeSociales($this->db);
		$result = $contrib->fetch($id);
		if ($result <= 0 || empty($contrib->id)) {
			throw new RestException(404, 'Social contribution not found');
		}

		// As the card does, and as DELETE /invoices/{id}: not once something is paid
		if (!empty($contrib->getSommePaiement())) {
			throw new RestException(403, 'Social contribution not erasable, it has payments');
		}

		if ($contrib->delete(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error when deleting social contribution: '.$contrib->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Social contribution deleted'
			)
		);
	}

	/**
	 * List all social contribution payments.
	 *
	 * @param string	$sortfield	Sort field
	 * @param string	$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 * @return  array			List of PaymentSocialContribution objects
	 * @phan-return PaymentSocialContribution[]
	 * @phpstan-return PaymentSocialContribution[]
	 *
	 * @url     GET /payments
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 503 Error when retrieving list
	 */
	public function getAllPayments($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'lire')) {
			throw new RestException(403);
		}

		$list = array();

		$sql = "SELECT t.rowid FROM ".MAIN_DB_PREFIX."paiementcharge AS t, ".MAIN_DB_PREFIX."chargesociales AS s";
		$sql .= " WHERE t.fk_charge = s.rowid AND s.entity IN (".getEntity('chargesociales').")";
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
			throw new RestException(503, 'Error when retrieving list of payments: '.$this->db->lasterror());
		}

		$num = $this->db->num_rows($result);
		$min = min($num, ($limit <= 0 ? $num : $limit));
		for ($i = 0; $i < $min; $i++) {
			$obj = $this->db->fetch_object($result);
			$payment = new PaymentSocialContribution($this->db);
			if ($payment->fetch($obj->rowid) > 0) {
				$list[] = $this->_cleanObjectDatas($payment);
			}
		}

		return $list;
	}

	/**
	 * Get the list of payments of a given social contribution.
	 *
	 * @param	int		$id		ID of the social contribution
	 * @return  array			List of PaymentSocialContribution objects
	 * @phan-return PaymentSocialContribution[]
	 * @phpstan-return PaymentSocialContribution[]
	 *
	 * @url     GET {id}/payments
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 503 Error when retrieving list
	 */
	public function getPayments($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'lire')) {
			throw new RestException(403);
		}

		$list = array();

		$sql = "SELECT t.rowid FROM ".MAIN_DB_PREFIX."paiementcharge AS t";
		$sql .= " WHERE t.fk_charge = ".((int) $id);
		$sql .= $this->db->order('t.rowid', 'ASC');

		$result = $this->db->query($sql);
		if (!$result) {
			throw new RestException(503, 'Error when retrieving list of payments: '.$this->db->lasterror());
		}

		$num = $this->db->num_rows($result);
		for ($i = 0; $i < $num; $i++) {
			$obj = $this->db->fetch_object($result);
			$payment = new PaymentSocialContribution($this->db);
			if ($payment->fetch($obj->rowid) > 0) {
				$list[] = $this->_cleanObjectDatas($payment);
			}
		}

		return $list;
	}

	/**
	 * Get a given social contribution payment.
	 *
	 * @param	int		$pid	ID of the payment
	 * @return  Object			PaymentSocialContribution object with cleaned properties
	 *
	 * @url     GET payments/{pid}
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Payment not found
	 */
	public function getPayment($pid)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'lire')) {
			throw new RestException(403);
		}

		$payment = new PaymentSocialContribution($this->db);
		$result = $payment->fetch($pid);
		if ($result <= 0 || empty($payment->id)) {
			throw new RestException(404, 'Payment not found');
		}

		return $this->_cleanObjectDatas($payment);
	}

	/**
	 * Add a payment to a social contribution.
	 *
	 * @param	int		$id				ID of the social contribution
	 * @param	array	$request_data	Request data (datepaye, amount, paiementtype, accountid if module bank is on, [num_payment], [note], [closepaidcontrib])
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of the created payment
	 *
	 * @url     POST {id}/payments
	 *
	 * @throws RestException 400 Missing mandatory field, bad date, or payment refused
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Social contribution not found
	 */
	public function addPayment($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'creer')) {
			throw new RestException(403);
		}

		// Check mandatory fields
		$this->_validatePayment($request_data);
		if (isModEnabled("bank") && !((int) ($request_data['accountid'] ?? 0) > 0)) {
			throw new RestException(400, 'accountid field missing');
		}
		// A day alone is taken at noon, as the payment form does
		$datepaye = is_numeric($request_data['datepaye']) ? (int) $request_data['datepaye'] : dol_stringtotime((string) $request_data['datepaye'], 1, 1);
		if (empty($datepaye)) {
			throw new RestException(400, 'datepaye must be a timestamp or a date YYYY-MM-DD');
		}

		$contrib = new ChargeSociales($this->db);
		if ($contrib->fetch($id) <= 0 || empty($contrib->id)) {
			throw new RestException(404, 'Social contribution not found');
		}

		$payment = new PaymentSocialContribution($this->db);
		$payment->chid = $contrib->id;
		$payment->datepaye = $datepaye;
		$payment->amounts = array($contrib->id => (float) $request_data['amount']);
		$payment->paiementtype = $request_data['paiementtype'];
		if (isset($request_data['num_payment'])) {
			$payment->num_payment = $request_data['num_payment'];
		}
		if (isset($request_data['note'])) {
			$payment->note = $request_data['note'];
		}
		// Same default as the payment form: a contribution paid in full is closed
		$closepaidcontrib = isset($request_data['closepaidcontrib']) ? (int) $request_data['closepaidcontrib'] : 1;

		// Payment and bank line are written together, or not at all
		$this->db->begin();

		if ($payment->create(DolibarrApiAccess::$user, $closepaidcontrib) < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : '.$payment->errorsToString());
		}

		if (isModEnabled("bank")) {
			if ($payment->addPaymentToBank(DolibarrApiAccess::$user, 'payment_sc', '(SocialContributionPayment)', (int) $request_data['accountid'], '', '') <= 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : '.$payment->errorsToString());
			}
		}

		$this->db->commit();

		return $payment->id;
	}

	/**
	 * Delete a social contribution payment.
	 *
	 * @param	int		$pid	ID of the payment
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @url     DELETE payments/{pid}
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Payment not found
	 * @throws RestException 500 Error when deleting the payment
	 */
	public function deletePayment($pid)
	{
		if (!DolibarrApiAccess::$user->hasRight('tax', 'charges', 'supprimer')) {
			throw new RestException(403);
		}

		$payment = new PaymentSocialContribution($this->db);
		$result = $payment->fetch($pid);
		if ($result <= 0 || empty($payment->id)) {
			throw new RestException(404, 'Payment not found');
		}

		if ($payment->delete(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error when deleting payment: '.$payment->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Payment deleted'
			)
		);
	}

	/**
	 * Replace the field type_code of the request data by the field fk_type, the rowid of
	 * the active social contribution type with this code for the country of the company.
	 *
	 * @param	?array<string,string>	$data	Request data
	 * @return	?array<string,string>			Request data with fk_type instead of type_code
	 *
	 * @throws RestException 400 Unknown type code
	 */
	private function _resolveTypeCode($data)
	{
		global $mysoc;

		if (!is_array($data) || !isset($data['type_code'])) {
			return $data;
		}
		$code = (string) $data['type_code'];
		unset($data['type_code']);

		$sql = "SELECT c.id FROM ".$this->db->prefix()."c_chargesociales as c";
		$sql .= " WHERE c.active = 1";
		$sql .= " AND c.code = '".$this->db->escape($code)."'";
		$sql .= " AND c.fk_pays = ".((int) $mysoc->country_id);
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, 'Error when retrieving the social contribution type: '.$this->db->lasterror());
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			throw new RestException(400, 'Unknown or inactive social contribution type code for the country of the company: '.$code);
		}
		$data['fk_type'] = (string) $obj->id;

		return $data;
	}

	/**
	 * Validate fields before creating a social contribution
	 *
	 * @param	?array<string,string>	$data	Data to validate
	 * @return	array<string,string>
	 *
	 * @throws RestException 400 Missing mandatory field
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$contrib = array();
		foreach (SocialContributions::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$contrib[$field] = $data[$field];
		}
		return $contrib;
	}

	/**
	 * Validate fields before creating a payment
	 *
	 * @param	?array<string,string>	$data	Data to validate
	 * @return	array<string,string>
	 *
	 * @throws RestException 400 Missing mandatory field
	 */
	private function _validatePayment($data)
	{
		if ($data === null) {
			$data = array();
		}
		$payment = array();
		foreach (SocialContributions::$PAYMENT_FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$payment[$field] = $data[$field];
		}
		return $payment;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensitive object data
	 *
	 * @param	Object	$object		Object to clean
	 * @return	Object				Object with cleaned properties
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->statut);
		unset($object->labelStatus);
		unset($object->labelStatusShort);

		return $object;
	}
}
