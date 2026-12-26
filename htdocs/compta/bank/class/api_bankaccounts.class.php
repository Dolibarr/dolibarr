<?php
/*
 * Copyright (C) 2016 Xebax Christy 			<xebax@wanadoo.fr>
 * Copyright (C) 2024-2026	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France     <frederic.france@free.fr>
 * Copyright (C) 2025       Charlene Benke      <charlene@patas-monkey.com>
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

require_once DOL_DOCUMENT_ROOT . '/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT . '/compta/bank/class/bankcateg.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

/**
 * API class for accounts
 *
 * @property DoliDB $db
 * @access protected
 * @class DolibarrApiAccess {@requires user,external}
 */
class BankAccounts extends DolibarrApi
{
	/**
	 * @var string[] Mandatory fields, checked when creating an object
	 */
	public static $FIELDS = array(
		'ref',
		'label',
		'type',
		'currency_code',
		'country_id'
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
	 * Get the list of accounts.
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string    $sortfield  Sort field
	 * @param string    $sortorder  Sort order
	 * @param int       $limit      Limit for list
	 * @param int       $page       Page number
	 * @param int		$category   Use this param to filter list by category
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.import_key:<:'20160101')"
	 * @param string    $properties	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param int		$count		Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                List of account objects
	 * @phan-return Account[]|array{count:int}
	 * @phpstan-return Account[]|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $category = 0, $sqlfilters = '', $properties = '', $count = 0)
	{
		$list = array();

		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid FROM ".MAIN_DB_PREFIX."bank_account AS t LEFT JOIN ".MAIN_DB_PREFIX."bank_account_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		if ($category > 0) {
			$sql .= ", " . MAIN_DB_PREFIX . "categorie_account as c";
		}
		$sql .= ' WHERE t.entity IN (' . getEntity('bank_account') . ')';
		// Select accounts of given category
		if ($category > 0) {
			$sql .= " AND c.fk_categorie = " . ((int) $category) . " AND c.fk_account = t.rowid";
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
				$account = new Account($this->db);
				if ($account->fetch($obj->rowid) > 0) {
					$account->balance = $account->solde(1);  // 1=Exclude future operation date
					$list[] = $this->_filterObjectProperties($this->_cleanObjectDatas($account), $properties);
				}
			}
		} else {
			throw new RestException(503, 'Error when retrieving list of accounts: ' . $this->db->lasterror());
		}

		return $list;
	}

	/**
	 * Get account by ID.
	 *
	 * @param	int			$id				ID of account (use 0 to get a specimen record)
	 * @param	int			$includebalance	1 to also return the current balance of the account into the property 'balance'
	 * @return  Object						Object with cleaned properties
	 *
	 * @throws RestException
	 */
	public function get($id, $includebalance = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		if ($id == 0) {
			$result = $account->initAsSpecimen();
		} else {
			$result = $account->fetch($id);
		}
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		if ($includebalance) {
			$account->balance = $account->solde(1);  // 1=Exclude future operation date (same as list and GET {id}/balance)
		}

		$account = $this->_cleanObjectDatas($account);
		if (!$includebalance) {
			unset($account->balance);	// Not computed: do not return the 0 set by the constructor as if it was the balance
		}

		return $account;
	}

	/**
	 * Create account object
	 *
	 * @param	array $request_data		Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of account
	 *
	 * @throws RestException 400 Bad Request: Duplicate ref or label
	 * @throws RestException 403 Forbidden: User does not have permission to configure bank accounts
	 * @throws RestException 500 Internal Server Error: Error creating bank account
	 */
	public function post($request_data = null)
	{
		global $langs;

		if (!DolibarrApiAccess::$user->hasRight('banque', 'configurer')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$this->_validate($request_data);

		$account = new Account($this->db);
		// Date of the initial balance (required to create an account).
		$account->date_solde = dol_now();
		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$account->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$account->$field = $this->_checkValForAPI($field, $value, $account);
		}

		if (!empty($account->ref)) {
			$existingaccount = new Account($this->db);
			$checkexisting = $existingaccount->fetch(0, $account->ref);
			if ($checkexisting > 0) {
				throw new RestException(400, 'Bank account with ref '.$account->ref.' already exists');
			}
		}

		if (is_object($langs)) {
			$langs->load('banks');
		}
		if ($account->create(DolibarrApiAccess::$user) < 0) {
			if ($this->db->lasterrno() === 'DB_ERROR_RECORD_ALREADY_EXISTS') {
				throw new RestException(400, !empty($account->error) ? $account->error : 'Bank account already exists');
			}
			throw new RestException(500, 'Error creating bank account', array_merge(array($account->error), $account->errors));
		}
		return $account->id;
	}

	/**
	 * Create an internal wire transfer between two bank accounts
	 *
	 * @param int     $bankaccount_from_id  BankAccount ID to use as the source of the internal wire transfer		{@from body}{@required true}
	 * @param int     $bankaccount_to_id    BankAccount ID to use as the destination of the internal wire transfer  {@from body}{@required true}
	 * @param string  $date					Date of the internal wire transfer (UNIX timestamp)						{@from body}{@required true}{@type timestamp}
	 * @param string  $description			Description of the internal wire transfer								{@from body}{@required true}
	 * @param float	  $amount				Amount to transfer from the source to the destination BankAccount		{@from body}{@required true}
	 * @param float	  $amount_to			Amount to transfer to the destination BankAccount (only when accounts does not share the same currency)		{@from body}{@required false}
	 * @param string  $cheque_number        Cheque numero                                                           {@from body}{@required false}
	 *
	 * @url POST    /transfer
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string,bank_id_from:int,bank_id_to:int}}
	 * @phpstan-return array{success:array{code:int,message:string,bank_id_from:int,bank_id_to:int}}
	 *
	 * @status 201
	 *
	 * @throws RestException 401 Unauthorized: User does not have permission to configure bank accounts
	 * @throws RestException 404 Not Found: Either the source or the destination bankaccount for the provided id does not exist
	 * @throws RestException 422 Unprocessable Entity: Refer to detailed exception message for the cause
	 * @throws RestException 500 Internal Server Error: Error(s) returned by the RDBMS
	 */
	public function transfer($bankaccount_from_id = 0, $bankaccount_to_id = 0, $date = null, $description = "", $amount = 0.0, $amount_to = 0.0, $cheque_number = "")
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'configurer')) {
			throw new RestException(403);
		}

		require_once DOL_DOCUMENT_ROOT . '/compta/bank/class/account.class.php';

		$accountfrom = new Account($this->db);
		$resultAccountFrom = $accountfrom->fetch($bankaccount_from_id);

		if ($resultAccountFrom <= 0) {
			throw new RestException(404, 'The BankAccount for bankaccount_from_id provided does not exist.');
		}

		$accountto = new Account($this->db);
		$resultAccountTo = $accountto->fetch($bankaccount_to_id);

		if ($resultAccountTo <= 0) {
			throw new RestException(404, 'The BankAccount for bankaccount_to_id provided does not exist.');
		}

		if ($accountto->currency_code == $accountfrom->currency_code) {
			$amount_to = $amount;
		} else {
			if (!$amount_to || empty($amount_to)) {
				throw new RestException(422, 'You must provide amount_to value since bankaccount_from and bankaccount_to does not share the same currency.');
			}
		}

		if ($amount_to < 0) {
			throw new RestException(422, 'You must provide a positive value for amount.');
		}

		if ($accountto->id == $accountfrom->id) {
			throw new RestException(422, 'bankaccount_from_id and bankaccount_to_id must be different !');
		}

		$this->db->begin();

		$error = 0;
		$bank_line_id_from = 0;
		$bank_line_id_to = 0;
		$result = 0;
		$user = DolibarrApiAccess::$user;

		// By default, electronic transfer from bank to bank
		$typefrom = 'PRE';
		$typeto = 'VIR';

		if ($accountto->type == Account::TYPE_CASH || $accountfrom->type == Account::TYPE_CASH) {
			// This is transfer of change
			$typefrom = 'LIQ';
			$typeto = 'LIQ';
		}

		// Clean data
		$description = sanitizeVal($description, 'alphanohtml');
		$cheque_number = sanitizeVal($cheque_number, 'alphanohtml');

		/**
		 * Creating bank line records
		 */

		if (!$error) {
			$bank_line_id_from = $accountfrom->addline((int) $date, $typefrom, $description, -1 * (float) price2num($amount), '', 0, $user, $cheque_number);
		}
		if (!($bank_line_id_from > 0)) {
			$error++;
		}

		if (!$error) {
			$bank_line_id_to = $accountto->addline((int) $date, $typeto, $description, (float) price2num($amount_to), '', 0, $user, $cheque_number);
		}
		if (!($bank_line_id_to > 0)) {
			$error++;
		}

		/**
		 * Creating links between bank line record and its source
		 */

		$url = DOL_URL_ROOT . '/compta/bank/line.php?rowid=';
		$label = '(banktransfert)';
		$type = 'banktransfert';

		if (!$error) {
			$result = $accountfrom->add_url_line($bank_line_id_from, $bank_line_id_to, $url, $label, $type);
		}
		if (!($result > 0)) {
			$error++;
		}

		if (!$error) {
			$result = $accountto->add_url_line($bank_line_id_to, $bank_line_id_from, $url, $label, $type);
		}
		if (!($result > 0)) {
			$error++;
		}

		if (!$error) {
			$this->db->commit();

			return array(
				'success' => array(
					'code' => 201,
					'message' => 'Internal wire transfer created successfully.',
					'bank_id_from' => $bank_line_id_from,
					'bank_id_to' => $bank_line_id_to,
				)
			);
		} else {
			$this->db->rollback();
			throw new RestException(500, $accountfrom->errorsToString() . ' ' . $accountto->errorsToString());
		}
	}

	/**
	 * Update account
	 *
	 * @param	int    $id              ID of account
	 * @param	array  $request_data    data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object					Object with cleaned properties
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'configurer')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$account->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$account->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $account);
				}
				continue;
			}
			$account->$field = $this->_checkValForAPI($field, $value, $account);
		}

		if ($account->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $account->errorsToString());
		}
	}

	/**
	 * Delete account
	 *
	 * @param int    $id    ID of account
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'configurer')) {
			throw new RestException(403);
		}
		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		if ($account->delete(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'error when deleting account');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'account deleted'
			)
		);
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
		$account = array();
		foreach (BankAccounts::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$account[$field] = $data[$field];
		}
		return $account;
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

	/**
	 * Get the list of lines of the account.
	 *
	 * @param int $id ID of account
	 * @return array Array of AccountLine objects
	 * @phan-return AccountLine[]
	 * @phpstan-return AccountLine[]
	 *
	 * @throws RestException
	 *
	 * @url GET {id}/lines
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.import_key:<:'20160101')"
	 */
	public function getLines($id, $sqlfilters = '')
	{
		$list = array();

		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$sql = "SELECT t.rowid FROM " . MAIN_DB_PREFIX . "bank AS t";
		$sql .= " WHERE t.fk_account = " . ((int) $id);

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		$sql .= " ORDER BY t.rowid";

		$result = $this->db->query($sql);

		if ($result) {
			$num = $this->db->num_rows($result);
			//$min = min($num, ($limit <= 0 ? $num : $limit));
			for ($i = 0; $i < $num; $i++) {
				$obj = $this->db->fetch_object($result);
				$accountLine = new AccountLine($this->db);
				if ($accountLine->fetch($obj->rowid) > 0) {
					$list[] = $this->_cleanObjectDatas($accountLine);
				}
			}
		} else {
			throw new RestException(503, 'Error when retrieving list of account lines: ' . $this->db->lasterror());
		}

		return $list;
	}

	/**
	 * Add a line to an account
	 *
	 * @param int    $id               ID of account
	 * @param string $date             Payment date (timestamp) {@from body} {@type timestamp}
	 * @param string $type             Payment mode (TYP,VIR,PRE,LIQ,VAD,CB,CHQ...) {@from body}
	 * @param string $label            Label {@from body}
	 * @param float  $amount           Amount (may be 0) {@from body}
	 * @param int    $category         Category
	 * @param string $cheque_number    Cheque numero {@from body}
	 * @param string $cheque_writer    Name of cheque writer {@from body}
	 * @param string $cheque_bank      Bank of cheque writer {@from body}
	 * @param string $accountancycode  Accountancy code {@from body}
	 * @param string $datev            Payment date value (timestamp) {@from body} {@type timestamp}
	 * @param string $num_releve       Bank statement numero {@from body}
	 * @return int					   ID of line
	 *
	 * @url POST {id}/lines
	 */
	public function addLine($id, $date, $type, $label, $amount, $category = 0, $cheque_number = '', $cheque_writer = '', $cheque_bank = '', $accountancycode = '', $datev = null, $num_releve = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'modifier')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$type = sanitizeVal($type);
		$label = sanitizeVal($label);
		$cheque_number = sanitizeVal($cheque_number);
		$cheque_writer = sanitizeVal($cheque_writer);
		$cheque_bank = sanitizeVal($cheque_bank);
		$accountancycode = sanitizeVal($accountancycode);
		$num_releve = sanitizeVal($num_releve);

		$result = $account->addline(
			(int) $date,
			$type,
			$label,
			$amount,
			$cheque_number,
			$category,
			DolibarrApiAccess::$user,
			$cheque_writer,
			$cheque_bank,
			$accountancycode,
			(int) $datev,
			$num_releve
		);
		if ($result < 0) {
			throw new RestException(503, 'Error when adding line to account: ' . $account->errorsToString());
		}
		return $result;
	}

	/**
	 * Add a link to an account line
	 *
	 * @param 	int    	$id				ID of account
	 * @param 	int    	$line_id       	ID of account line
	 * @param 	int    	$url_id        	ID to set in the URL {@from body}
	 * @param 	string 	$url           	URL of the link {@from body}
	 * @param 	string 	$label         	Label {@from body}
	 * @param 	string 	$type          	Type of link ('payment', 'company', 'member', ...) {@from body}
	 * @return 	int  					ID of link
	 *
	 * @url POST {id}/lines/{line_id}/links
	 */
	public function addLink($id, $line_id, $url_id, $url, $label, $type)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'modifier')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$accountLine = new AccountLine($this->db);
		$result = $accountLine->fetch($line_id);
		if ($result <= 0) {
			throw new RestException(404, 'account line not found');
		}

		if ($accountLine->fk_account != $id) {
			throw new RestException(400, 'Line does not belong to this account');
		}

		$url = sanitizeVal($url);
		$label = sanitizeVal($label);
		$type = sanitizeVal($type);

		$result = $account->add_url_line($line_id, $url_id, $url, $label, $type);
		if ($result < 0) {
			throw new RestException(503, 'Error when adding link to account line: ' . $account->errorsToString());
		}
		return $result;
	}

	/**
	 * Get the list of links for a line of the account.
	 *
	 * @param int    $id    		ID of account
	 * @param int    $line_id       ID of account line
	 * @return array Array of links
	 * @phan-return array<int,array{url:string,url_id:int,label:string,type:string,fk_bank:int}>
	 * @phpstan-return array<int,array{url:string,url_id:int,label:string,type:string,fk_bank:int}>
	 *
	 * @throws RestException
	 *
	 * @url GET {id}/lines/{line_id}/links
	 */
	public function getLinks($id, $line_id)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$links = $account->get_url($line_id); // Get an array('url'=>, 'url_id'=>, 'label'=>, 'type'=> 'fk_bank'=> )
		foreach ($links as &$link) {
			unset($link[0], $link[1], $link[2], $link[3]); // Remove the numeric keys
		}

		return $links;
	}

	/**
	 * List the category IDs assigned to an account line.
	 *
	 * @param int $id           ID of account
	 * @param int $line_id      ID of account line
	 * @return int[]            Category IDs
	 * @throws RestException
	 *
	 * @url GET {id}/lines/{line_id}/categories
	 */
	public function getLineCategories($id, $line_id)
	{
		$this->checkLineCategoryAccess($id, 'lire');
		$this->checkCategoryLine($id, $line_id);

		return $this->fetchLineCategoryIds($line_id);
	}

	/**
	 * Replace the categories assigned to an account line.
	 *
	 * @param int   $id           ID of account
	 * @param int   $line_id      ID of account line
	 * @param array $request_data Request body with a categories list, e.g. {"categories": [12, 34]}. Pass an empty list to remove all categories.
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @phan-param ?array<string,mixed> $request_data
	 * @return int[]              Assigned category IDs
	 * @throws RestException
	 *
	 * @url PUT {id}/lines/{line_id}/categories
	 */
	public function setLineCategories($id, $line_id, $request_data = null)
	{
		$this->checkLineCategoryAccess($id, 'modifier');
		$categories = $request_data['categories'] ?? null;
		if (!is_array($categories) || array_values($categories) !== $categories) {
			throw new RestException(400, 'categories must be a list of positive integer IDs');
		}
		if (!$categories && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
			// Restler decodes both an empty JSON object and an empty list as an empty PHP array.
			$body = json_decode((string) file_get_contents('php://input'));
			if (!is_array($body->categories ?? null)) {
				throw new RestException(400, 'categories must be a list of positive integer IDs');
			}
		}

		$categoryIds = array();
		foreach ($categories as $categoryId) {
			if (!is_int($categoryId) || $categoryId <= 0) {
				throw new RestException(400, 'categories must be a list of positive integer IDs');
			}
			$categoryIds[$categoryId] = $categoryId;
		}
		sort($categoryIds, SORT_NUMERIC);

		if (!$this->db->begin()) {
			throw new RestException(503, 'Error when starting category update');
		}
		try {
			// Serialize category replacements and check ownership after acquiring the line lock.
			$this->checkCategoryLine($id, $line_id, true);

			if ($categoryIds) {
				$sql = "SELECT c.rowid FROM ".$this->db->prefix()."categorie AS c";
				$sql .= " WHERE c.rowid IN (".implode(',', $categoryIds).")";
				$sql .= $this->lineCategoryScope();
				$sql .= " FOR UPDATE";
				$result = $this->db->query($sql);
				if (!$result) {
					throw new RestException(503, 'Error when checking categories');
				}
				$count = $this->db->num_rows($result);
				$this->db->free($result);
				if ($count !== count($categoryIds)) {
					throw new RestException(400, 'One or more bank transaction categories are invalid');
				}
			}

			$currentIds = $this->fetchLineCategoryIds($line_id, true);
			$removedIds = array_diff($currentIds, $categoryIds);
			if ($removedIds) {
				$sql = "DELETE FROM ".$this->db->prefix()."category_bankline WHERE lineid = ".((int) $line_id);
				$sql .= " AND fk_categ IN (".implode(',', $removedIds).")";
				if (!$this->db->query($sql)) {
					throw new RestException(503, 'Error when removing bank transaction categories');
				}
			}

			$values = array();
			foreach (array_diff($categoryIds, $currentIds) as $categoryId) {
				$values[] = "(".((int) $line_id).", ".((int) $categoryId).")";
			}
			if ($values) {
				$sql = "INSERT INTO ".$this->db->prefix()."category_bankline (lineid, fk_categ) VALUES ".implode(', ', $values);
				if (!$this->db->query($sql)) {
					throw new RestException(503, 'Error when assigning bank transaction categories');
				}
			}
			if (!$this->db->commit()) {
				throw new RestException(503, 'Error when saving bank transaction categories');
			}
		} catch (RestException $e) {
			$this->db->rollback();
			throw $e;
		}

		return $categoryIds;
	}

	/**
	 * Check access to categories on a bank account.
	 *
	 * @param int    $id          ID of account
	 * @param string $permission  Required bank permission
	 * @return void
	 * @throws RestException
	 */
	private function checkLineCategoryAccess($id, $permission)
	{
		$user = DolibarrApiAccess::$user;
		if (!isModEnabled('category') || !$user->hasRight('categorie', 'lire') || !$user->hasRight('banque', $permission)) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		if ($account->fetch($id) <= 0) {
			throw new RestException(404, 'account not found');
		}
		if (!self::_checkAccessToResource('banque', $account->id, 'bank_account&bank_account')) {
			throw new RestException(403);
		}
	}

	/**
	 * Check that a line belongs to the account, optionally locking the row for replacement.
	 *
	 * @param int  $id          ID of account
	 * @param int  $line_id     ID of account line
	 * @param bool $lock        Lock the line within an open transaction
	 * @return void
	 * @throws RestException
	 */
	private function checkCategoryLine($id, $line_id, $lock = false)
	{
		$sql = "SELECT b.rowid FROM ".$this->db->prefix()."bank AS b";
		$sql .= " WHERE b.rowid = ".((int) $line_id)." AND b.fk_account = ".((int) $id);
		if ($lock) {
			$sql .= " FOR UPDATE";
		}
		$result = $this->db->query($sql);
		if (!$result) {
			throw new RestException(503, 'Error when reading account line');
		}
		$line = $this->db->fetch_object($result);
		$this->db->free($result);
		if (!$line) {
			throw new RestException(404, 'account line not found');
		}
	}

	/**
	 * Get the SQL filter for visible bank transaction categories (alias c).
	 *
	 * @return string SQL filter
	 */
	private function lineCategoryScope()
	{
		$categorie = new Categorie($this->db);
		$types = $categorie->getMapId();

		return " AND c.type = ".((int) $types[Categorie::TYPE_BANK_LINE])." AND c.entity IN (".getEntity('category').")";
	}

	/**
	 * Read the visible category IDs already linked to a line.
	 *
	 * @param int  $line_id     ID of account line
	 * @param bool $lock        Lock existing associations within an open transaction
	 * @return int[]            Category IDs
	 * @throws RestException
	 */
	private function fetchLineCategoryIds($line_id, $lock = false)
	{
		$sql = "SELECT c.rowid FROM ".$this->db->prefix()."categorie AS c";
		$sql .= " INNER JOIN ".$this->db->prefix()."category_bankline AS cl ON cl.fk_categ = c.rowid";
		$sql .= " WHERE cl.lineid = ".((int) $line_id);
		$sql .= $this->lineCategoryScope();
		$sql .= " ORDER BY c.rowid";
		if ($lock) {
			$sql .= " FOR UPDATE";
		}
		$result = $this->db->query($sql);
		if (!$result) {
			throw new RestException(503, 'Error when reading bank transaction categories');
		}

		$categoryIds = array();
		while ($category = $this->db->fetch_object($result)) {
			$categoryIds[] = (int) $category->rowid;
		}
		$this->db->free($result);

		return $categoryIds;
	}

	/**
	 * Get the detail of a given line of the bank account.
	 *
	 * @param 	int 			$line_id 	ID of the account line
	 * @return	array|mixed					Data without useless information. Note: If we use here AccountLine as return type, we got error if xdebug is on, due to infinite loop parsing of doc by Restler, we can disable this we commenting line 228 to 323 in CommonObject)
	 * @url GET /lines/{line_id}
	 *
	 * @throws RestException
	 */
	public function getDetailAccountLine($line_id)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$accountLine = new AccountLine($this->db);
		$result = $accountLine->fetch($line_id);
		if ($result <= 0) {
			throw new RestException(404, 'account Line not found');
		}

		return $this->_cleanObjectDatas($accountLine);
	}

	/**
	 * Update an account line
	 *
	 * @param int    $id    		ID of account
	 * @param int    $line_id       ID of account line
	 * @param string $label         Label {@from body}
	 * @return int  ID of link
	 *
	 * @url PUT {id}/lines/{line_id}
	 */
	public function updateLine($id, $line_id, $label)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'modifier')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$accountLine = new AccountLine($this->db);
		$result = $accountLine->fetch($line_id);
		if ($result <= 0) {
			throw new RestException(404, 'account line not found');
		}

		if ($accountLine->fk_account != $id) {
			throw new RestException(400, 'Line does not belong to this account');
		}

		$accountLine->label = sanitizeVal($label);

		$result = $accountLine->updateLabel();
		if ($result < 0) {
			throw new RestException(503, 'Error when updating link to account line: ' . $accountLine->errorsToString());
		}
		return $accountLine->id;
	}

	/**
	 * Delete an account line
	 *
	 * @param int    $id    		ID of account
	 * @param int    $line_id       ID of account line
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @url DELETE {id}/lines/{line_id}
	 */
	public function deleteLine($id, $line_id)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'modifier')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$accountLine = new AccountLine($this->db);
		$result = $accountLine->fetch($line_id);
		if ($result <= 0) {
			throw new RestException(404, 'account line not found');
		}

		if ($accountLine->fk_account != $id) {
			throw new RestException(400, 'Line does not belong to this account');
		}

		if ($accountLine->delete(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'error when deleting account line');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => "account line $line_id deleted"
			)
		);
	}

	/**
	 * Reconcile account lines with a bank statement
	 *
	 * All lines are checked before any change and updated in one transaction, so a statement is
	 * never left half reconciled. A line already reconciled with the same statement is accepted,
	 * so the call can be replayed. A line reconciled with another statement is refused.
	 *
	 * @param int    $id            ID of account
	 * @param string $num_releve    Bank statement number {@from body} {@required true}
	 * @param int[]  $lines         IDs of the account lines to reconcile {@from body} {@required true} {@type int} {@min 1}
	 * @param int    $conciliated   1=Set lines as reconciled, 0=Only save the statement number {@from body}
	 * @param int    $catid         ID of a bank category to add to the lines {@from body}
	 * @return array
	 * @phan-return array{num_releve:string,conciliated:int,lines:int[]}
	 * @phpstan-return array{num_releve:string,conciliated:int,lines:int[]}
	 *
	 * @throws RestException 400 Bad statement number or category, empty list of lines or line of another account
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Account or line not found
	 * @throws RestException 409 Line already reconciled with another statement
	 * @throws RestException 503 Error when updating a line
	 *
	 * @url POST {id}/reconcile
	 *
	 * @since 25.0.0 Initial implementation
	 */
	public function reconcile($id, $num_releve, $lines, $conciliated = 1, $catid = 0)
	{
		global $langs;

		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire') || !DolibarrApiAccess::$user->hasRight('banque', 'consolidate')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}
		if (!DolibarrApi::_checkAccessToResource('banque', $account->id, 'bank_account&bank_account')) {
			throw new RestException(403, 'Access to this bank account not allowed for login '.DolibarrApiAccess::$user->login);
		}
		if ($account->canBeConciliated() <= 0) {
			throw new RestException(400, 'Account can not be reconciled (reconciliation disabled, cash account or closed account)');
		}

		$num_releve = trim(sanitizeVal($num_releve));
		if ($num_releve === '' || dol_strlen($num_releve) > 50) {
			throw new RestException(400, 'num_releve field missing or longer than 50 characters');
		}
		if (getDolGlobalString('BANK_STATEMENT_REGEX_RULE') && !preg_match('/'.getDolGlobalString('BANK_STATEMENT_REGEX_RULE').'/', $num_releve)) {
			$langs->load("errors");
			throw new RestException(400, $langs->transnoentitiesnoconv("ErrorBankStatementNameMustFollowRegex", getDolGlobalString('BANK_STATEMENT_REGEX_RULE')));
		}
		if (!is_array($lines) || empty($lines)) {
			throw new RestException(400, 'lines field missing or empty');
		}
		$conciliated = empty($conciliated) ? 0 : 1;
		$catid = (int) $catid;
		if ($catid > 0) {
			$bankcateg = new BankCateg($this->db);
			if ($bankcateg->fetch($catid) <= 0 || empty($bankcateg->id)) {
				throw new RestException(400, 'Bank category '.$catid.' not found');
			}
		}
		$categorie = new Categorie($this->db);

		// Check every line before the first write
		$lineids = array();
		$toupdate = array();
		foreach (array_unique(array_map('intval', $lines)) as $line_id) {
			$accountLine = new AccountLine($this->db);
			if ($line_id <= 0 || $accountLine->fetch($line_id) <= 0) {
				throw new RestException(404, 'account line '.$line_id.' not found');
			}
			if ($accountLine->fk_account != $id) {
				throw new RestException(400, 'Line '.$line_id.' does not belong to this account');
			}
			if ($accountLine->rappro && (string) $accountLine->num_releve !== $num_releve) {
				throw new RestException(409, 'Line '.$line_id.' is already reconciled with statement '.$accountLine->num_releve.', cannot reconcile it with '.$num_releve);
			}
			$lineids[] = $line_id;
			if (!$accountLine->rappro) {
				// update_conciliation() inserts the category link without checking it already exists
				$linecat = 0;
				if ($catid > 0) {
					$linecats = $categorie->containing($line_id, Categorie::TYPE_BANK_LINE, 'id');
					if (!is_array($linecats)) {
						throw new RestException(503, 'Error when reading categories of account line '.$line_id);
					}
					$linecat = in_array($catid, $linecats) ? 0 : $catid;
				}
				$toupdate[] = array($accountLine, $linecat);
			}
		}

		$this->db->begin();
		foreach ($toupdate as $tmparray) {
			$accountLine = $tmparray[0];
			$linecat = $tmparray[1];
			$accountLine->num_releve = $num_releve;
			if ($accountLine->update_conciliation(DolibarrApiAccess::$user, $linecat, $conciliated) < 0) {
				$errors = array_merge(array($accountLine->error, $this->db->lasterror()), $accountLine->errors);
				$this->db->rollback();
				throw new RestException(503, 'Error when reconciling account line '.$accountLine->id, $errors);
			}
		}
		if (!$this->db->commit()) {
			throw new RestException(503, 'Error when reconciling account lines: '.$this->db->lasterror());
		}

		return array(
			'num_releve' => $num_releve,
			'conciliated' => $conciliated,
			'lines' => $lineids
		);
	}

	/**
	 * Get the current account balance
	 *
	 * @param	int		$id				ID of account
	 * @return	float	$balance	 	balance
	 * @url GET {id}/balance
	 *
	 * @throws RestException
	 */
	public function getBalance($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('banque', 'lire')) {
			throw new RestException(403);
		}

		$account = new Account($this->db);
		$result = $account->fetch($id);

		if ($result <= 0) {
			throw new RestException(404, 'account not found');
		}

		$balance = $account->solde(1);  //1=Exclude future operation date (this is to exclude input made in advance and have real account sold)

		return $balance;
	}
}
