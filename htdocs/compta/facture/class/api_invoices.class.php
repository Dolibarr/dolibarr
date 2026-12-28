<?php
/* Copyright (C) 2015   	Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2020   	Thibault FOUCART		<support@ptibogxiv.net>
 * Copyright (C) 2023		Joachim Kueter			<git-jk@bloxera.com>
 * Copyright (C) 2024-2025  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025		Charlene Benke			<charlene@patas-monkey.com>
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

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture-rec.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';


/**
 * API class for invoices
 *
 * @since	5.0.0	Initial implementation
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Invoices extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'socid',
	);

	/**
	 * @var Facture {@type Facture}
	 */
	private $invoice;

	/**
	 * @var FactureRec {@type FactureRec}
	 */
	private $template_invoice;


	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->invoice = new Facture($this->db);
		$this->template_invoice = new FactureRec($this->db);
	}

	/**
	 * Get properties of a invoice object
	 *
	 * Return an array with invoice information
	 *
	 * @since	3.8.0	Initial implementation
	 *
	 * @param	int		$id				ID of invoice (use 0 to get a specimen record)
	 * @param   int     $contact_list	0:Return array contains all properties, 1:Return array contains just id, -1: Do not return contacts/adddesses
	 * @param 	string 	$properties 	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param 	bool 	$withLines 		true or false to display or hide lines
	 * @return	Object					Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	public function get($id, $contact_list = 1, $properties = '', $withLines = true)
	{
		$invoice = $this->_fetch($id, '', '', $contact_list);

		if (!$withLines) {
			unset($invoice->lines);
		}

		return $this->_filterObjectProperties($invoice, $properties);
	}

	/**
	 * Get properties of an invoice object by ref
	 *
	 * Return an array with invoice information
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param   string		$ref			Ref of object
	 * @param   int         $contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object						Object with cleaned properties
	 *
	 * @url GET    ref/{ref}
	 *
	 * @throws	RestException
	 */
	public function getByRef($ref, $contact_list = 1)
	{
		return $this->_fetch(0, $ref, '', $contact_list);
	}

	/**
	 * Get properties of an invoice object by ref_ext
	 *
	 * Return an array with invoice information
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param   string		$ref_ext		External reference of object
	 * @param   int         $contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object						Object with cleaned properties
	 *
	 * @url GET    ref_ext/{ref_ext}
	 *
	 * @throws	RestException
	 */
	public function getByRefExt($ref_ext, $contact_list = 1)
	{
		return $this->_fetch(0, '', $ref_ext, $contact_list);
	}

	/**
	 * Get properties of an invoice object
	 *
	 * Return an array with invoice information
	 *
	 * @param   int         $id				ID of order
	 * @param	string		$ref			Ref of object
	 * @param	string		$ref_ext		External reference of object
	 * @param   int         $contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object						Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	private function _fetch($id, $ref = '', $ref_ext = '', $contact_list = 1)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}
		if ($id == 0 && $ref == '' && $ref_ext == '') {
			$result = $this->invoice->initAsSpecimen();
		} else {
			if (empty($id) && empty($ref) && empty($ref_ext)) {
				throw new RestException(400, 'No invoice can be found with no criteria');
			}
			$result = $this->invoice->fetch($id, $ref, $ref_ext);
		}
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		// Get payment details
		$this->invoice->totalpaid = $this->invoice->getSommePaiement();
		$this->invoice->totalcreditnotes = $this->invoice->getSumCreditNotesUsed();
		$this->invoice->totaldeposits = $this->invoice->getSumDepositsUsed();
		$this->invoice->remaintopay = price2num($this->invoice->total_ttc - $this->invoice->totalpaid - $this->invoice->totalcreditnotes - $this->invoice->totaldeposits, 'MT');

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Retrieve credit note ids
		$this->invoice->getListIdAvoirFromInvoice();

		// Add external contacts ids
		if ($contact_list > -1) {
			$tmparray = $this->invoice->liste_contact(-1, 'external', $contact_list);
			if (is_array($tmparray)) {
				$this->invoice->contacts_ids = $tmparray;
			}
			// Add internal contacts ids
			$tmparray = $this->invoice->liste_contact(-1, 'internal', $contact_list);
			if (is_array($tmparray)) {
				$this->invoice->contacts_ids_internal = $tmparray;
			}
		}

		$this->invoice->fetchObjectLinked();

		// Add online_payment_url, copied from order
		require_once DOL_DOCUMENT_ROOT.'/core/lib/payments.lib.php';
		$this->invoice->online_payment_url = getOnlinePaymentUrl(0, 'invoice', (string) $this->invoice->ref);

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * List invoices
	 *
	 * Get a list of invoices
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param string	$sortfield		  	Sort field
	 * @param string	$sortorder		  	Sort order
	 * @param int		$limit			  	Limit for list
	 * @param int		$page			  	Page number
	 * @param string	$thirdparty_ids	  	Thirdparty ids to filter orders of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param string	$status			  	Filter by invoice status : draft | unpaid | paid | cancelled
	 * @param string    $sqlfilters       	Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    $properties	      	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool      $pagination_data  	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0
	 * @param int		$loadlinkedobjects	Load also linked object
	 * @param bool 		$withLines 			true or false to display or hide lines
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                      	Array of invoice objects
	 * @phan-return Facture[]|array{data:Facture[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return Facture[]|array{data:Facture[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException 404 Not found
	 * @throws RestException 503 Error
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $status = '', $sqlfilters = '', $properties = '', $pagination_data = false, $loadlinkedobjects = 0, $withLines = true, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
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
		$sql .= " FROM ".MAIN_DB_PREFIX."facture AS t";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."facture_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('invoice').')';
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
		// An unknown value used to be ignored, so the whole list came back as if it were the filtered one
		if ((string) $status !== '' && !in_array($status, array('draft', 'unpaid', 'paid', 'cancelled'), true)) {
			throw new RestException(400, "Bad value for parameter status. Expected one of: draft, unpaid, paid, cancelled");
		}
		// Filter by status
		if ($status == 'draft') {
			$sql .= " AND t.fk_statut IN (0)";
		}
		if ($status == 'unpaid') {
			$sql .= " AND t.fk_statut IN (1)";
		}
		if ($status == 'paid') {
			$sql .= " AND t.fk_statut IN (2)";
		}
		if ($status == 'cancelled') {
			$sql .= " AND t.fk_statut IN (3)";
		}
		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'facture', 's' => 'societe', 'ef' => 'facture_extrafields'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		//this query will return total invoices with the filters given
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
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$invoice_static = new Facture($this->db);
				if ($invoice_static->fetch($obj->rowid) > 0) {
					// Get payment details
					$invoice_static->totalpaid = $invoice_static->getSommePaiement();
					$invoice_static->totalcreditnotes = $invoice_static->getSumCreditNotesUsed();
					$invoice_static->totaldeposits = $invoice_static->getSumDepositsUsed();
					$invoice_static->remaintopay = price2num($invoice_static->total_ttc - $invoice_static->totalpaid - $invoice_static->totalcreditnotes - $invoice_static->totaldeposits, 'MT');

					// Retrieve credit note ids
					$invoice_static->getListIdAvoirFromInvoice();

					// Add external contacts ids
					$tmparray = $invoice_static->liste_contact(-1, 'external', 1);
					if (is_array($tmparray)) {
						$invoice_static->contacts_ids = $tmparray;
					}

					if ($loadlinkedobjects) {
						// retrieve linked objects
						$invoice_static->fetchObjectLinked();
					}

					if (!$withLines) {
						unset($invoice_static->lines);
					}

					// Add online_payment_url, copied from order
					require_once DOL_DOCUMENT_ROOT.'/core/lib/payments.lib.php';
					$invoice_static->online_payment_url = getOnlinePaymentUrl(0, 'invoice', (string) $invoice_static->ref);

					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($invoice_static), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving invoice list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving invoice list');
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
	 * Create invoice object
	 *
	 * @since	3.8.0	Initial implementation
	 *
	 * @param array $request_data   Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return int                  ID of invoice
	 */
	public function post($request_data = null)
	{
		global $conf;
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Check mandatory fields (not using output, only possible exception is important)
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
				$this->invoice->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'id') {
				throw new RestException(400, 'Creating with id field is forbidden');
			}
			if ($field == 'entity' && ((int) $value) != ((int) $conf->entity)) {
				throw new RestException(403, 'Creating with entity='.((int) $value).' MUST be the same entity='.((int) $conf->entity).' as your API user/key belongs to');
			}

			$this->invoice->$field = $this->_checkValForAPI($field, $value, $this->invoice);
		}
		if (!array_key_exists('date', $request_data)) {
			$this->invoice->date = dol_now();
		}
		/* We keep lines as an array
		 if (isset($request_data["lines"])) {
			$lines = array();
			foreach ($request_data["lines"] as $line) {
				array_push($lines, (object) $line);
			}
			$this->invoice->lines = $lines;
		}*/

		if ($this->invoice->create(DolibarrApiAccess::$user, 0, (empty($request_data["date_lim_reglement"]) ? 0 : $request_data["date_lim_reglement"])) < 0) {
			throw new RestException(500, "Error creating invoice", array_merge(array($this->invoice->error), $this->invoice->errors));
		}
		return ((int) $this->invoice->id);
	}

	/**
	 * Create an invoice using an existing order.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $orderid       Id of the order
	 * @return	Object				Object with cleaned properties
	 *
	 * @url     POST /createfromorder/{orderid}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 403		Access not allowed for login
	 * @throws RestException 404
	 * @throws RestException 405
	 */
	public function createInvoiceFromOrder($orderid)
	{
		require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';

		if (!DolibarrApiAccess::$user->hasRight('commande', 'lire')) {
			throw new RestException(403);
		}
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (empty($orderid)) {
			throw new RestException(400, 'Order ID is mandatory');
		}
		if (!DolibarrApi::_checkAccessToResource('commande', $orderid)) {
			throw new RestException(403, 'Access not allowed on order for login '.DolibarrApiAccess::$user->login);
		}

		$order = new Commande($this->db);
		$result = $order->fetch($orderid);
		if (!$result) {
			throw new RestException(404, 'Order not found');
		}

		// Refuse orders that cannot be billed, to mirror the GUI (order card "CreateBill" button and list mass action):
		// this excludes draft and canceled orders, as well as orders already classified as billed.
		if ($order->status <= Commande::STATUS_DRAFT || !empty($order->billed)) {
			throw new RestException(405, 'Order '.$order->ref.' is not eligible for invoicing: its status does not allow creating an invoice');
		}

		$result = $this->invoice->createFromOrder($order, DolibarrApiAccess::$user);
		if ($result < 0) {
			throw new RestException(405, $this->invoice->errorsToString());
		}
		$this->invoice->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Create an invoice using a contract.
	 *
	 * @since	20.0.0	Initial implementation
	 *
	 * @param int   $contractid       Id of the contract
	 * @return     Object                          Object with cleaned properties
	 *
	 * @url     POST /createfromcontract/{contractid}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 405
	 */
	public function createInvoiceFromContract($contractid)
	{
		require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';

		if (!DolibarrApiAccess::$user->hasRight('contrat', 'lire')) {
			throw new RestException(403);
		}
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (empty($contractid)) {
			throw new RestException(400, 'Contract ID is mandatory');
		}

		$contract = new Contrat($this->db);
		$result = $contract->fetch($contractid);
		if (!$result) {
			throw new RestException(404, 'Contract not found');
		}
		if (!DolibarrApi::_checkAccessToResource('contrat', $contract->id)) {
			throw new RestException(403, 'Access to contract '.$contract->id.' not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->createFromContract($contract, DolibarrApiAccess::$user);
		if ($result < 0) {
			throw new RestException(405, $this->invoice->errorsToString());
		}
		$this->invoice->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Get lines of an invoice
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param	int   $id				Id of invoice
	 * @return	array					Array of lines
	 * @phan-return CommonInvoiceLine[]
	 * @phpstan-return CommonInvoiceLine[]
	 *
	 * @url	GET {id}/lines
	 */
	public function getLines($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$this->invoice->getLinesArray();
		$result = array();
		foreach ($this->invoice->lines as $line) {
			array_push($result, $this->_cleanObjectDatas($line));
		}
		return $result;
	}

	/**
	 * Update a line to a given invoice
	 *
	 * @since	6.0.3	Initial implementation
	 *
	 * @param	int   $id             Id of invoice to update
	 * @param	int   $lineid         Id of line to update
	 * @param	array $request_data   InvoiceLine data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object				  Object with cleaned properties
	 *
	 * @url	PUT {id}/lines/{lineid}
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404 Invoice not found
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		if (isset($request_data->desc)) {
			$request_data->desc = sanitizeVal($request_data->desc, 'restricthtml');
		}
		if (isset($request_data->label)) {
			$request_data->label = sanitizeVal($request_data->label);
		}

		$invoiceline = new FactureLigne($this->db);
		$result = $invoiceline->fetch($lineid);
		if (!$result) {
			throw new RestException(404, 'Invoice line not found');
		}

		if ($invoiceline->fk_facture != $id) {
			throw new RestException(403, 'Line does not belong to this invoice');
		}

		// A field absent from the request keeps the value of the line
		$vatrate = $request_data->tva_tx ?? $invoiceline->tva_tx.(empty($invoiceline->vat_src_code) ? '' : ' ('.$invoiceline->vat_src_code.')');
		$price = $request_data->subprice ?? 0;
		$price_base_type = !empty($request_data->price_base_type) ? $request_data->price_base_type : 'HT';
		if (!isset($request_data->subprice) && empty($request_data->multicurrency_subprice)) {
			// No price sent: keep the price of the line, with tax if it was entered with tax
			$price_base_type = $invoiceline->getPriceBaseType();
			$price = (float) (($price_base_type == 'TTC') ? $invoiceline->subprice_ttc : $invoiceline->subprice);
		}

		$updateRes = $this->invoice->updateline(
			$lineid,
			$request_data->desc ?? $invoiceline->desc,
			$price,
			$request_data->qty ?? $invoiceline->qty,
			$request_data->remise_percent ?? $invoiceline->remise_percent,
			$request_data->date_start ?? $invoiceline->date_start,
			$request_data->date_end ?? $invoiceline->date_end,
			$vatrate,
			$request_data->localtax1_tx ?? $invoiceline->localtax1_tx,
			$request_data->localtax2_tx ?? $invoiceline->localtax2_tx,
			$price_base_type,
			$request_data->info_bits ?? $invoiceline->info_bits,
			$request_data->product_type ?? $invoiceline->product_type,
			$request_data->fk_parent_line ?? $invoiceline->fk_parent_line,
			0,
			$request_data->fk_fournprice ?? $invoiceline->fk_fournprice,
			$request_data->pa_ht ?? $invoiceline->pa_ht,
			$request_data->label ?? $invoiceline->label,
			$request_data->special_code ?? $invoiceline->special_code,
			$request_data->array_options ?? array(),
			$request_data->situation_percent ?? $invoiceline->situation_percent,
			$request_data->fk_unit ?? $invoiceline->fk_unit,
			$request_data->multicurrency_subprice ?? 0,
			0,
			$request_data->ref_ext ?? $invoiceline->ref_ext,
			$request_data->rang ?? $invoiceline->rang
		);

		if ($updateRes > 0) {
			$result = $this->get($id);
			unset($result->line);
			return $this->_cleanObjectDatas($result);
		} else {
			throw new RestException(304, $this->invoice->errorsToString());
		}
	}

	/**
	 * Add a contact type of given invoice
	 *
	 * @since	10.0.0	Initial implementation
	 *
	 * @param int    $id            Id of invoice to update
	 * @param int    $contactid     Id of contact to add
	 * @param string $type          Type (code in dictionary) of the contact (BILLING, SHIPPING, CUSTOMER + possibly your own)
	 * @param string $source		internal=Contact intern (llx_user), external=Contact extern (llx_socpeople)
	 * @param int    $notrigger		0=Enable all triggers (default), 1=Disable all triggers
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @url	POST {id}/contact/{contactid}/{type}
	 *
	 * @throws RestException 401
	 * @throws RestException 404
	 */
	public function postContact($id, $contactid, $type, $source = 'external', $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		// test source
		if (empty($source)) {
			throw new RestException(400, 'Source can not be empty');
		}
		$sql_distinct_source = "SELECT DISTINCT source";
		$sql_distinct_source .= " FROM ".MAIN_DB_PREFIX."c_type_contact";
		$sql_distinct_source .= " WHERE element LIKE 'facture'";
		$sql_distinct_source .= " AND source is NOT NULL";
		$sql_distinct_source .= " AND active != 0";
		$source_result = $this->db->query($sql_distinct_source);
		$source_array = array();

		if ($source_result) {
			$num = $this->db->num_rows($source_result);
			$i = 0;
			while ($i < $num) {
				$obj = $this->db->fetch_object($source_result);
				$source_kind = (string) $obj->source;
				array_push($source_array, $source_kind);
				dol_syslog("source_kind=".$source_kind);
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieving a list of invoice contact sources: '.$this->db->lasterror());
		}
		if (!in_array($source, (array) $source_array, true)) {
			throw new RestException(400, 'Combo of Source='.$source.' and Type='.$type.' not found in dictionary with active invoice contact types');
		}

		// test type
		if (empty($type)) {
			throw new RestException(400, 'type can not be empty');
		}
		// variable called type here, but code in dictionary and database
		$sql_distinct_type = "SELECT DISTINCT code";
		$sql_distinct_type .= " FROM ".MAIN_DB_PREFIX."c_type_contact";
		$sql_distinct_type .= " WHERE element LIKE 'facture'";
		$sql_distinct_type .= " AND source='".$this->db->escape($source)."'";
		$sql_distinct_type .= " AND code is NOT NULL";
		$sql_distinct_type .= " AND active != 0";
		$type_result = $this->db->query($sql_distinct_type);
		$type_array = array();

		if ($type_result) {
			$num = $this->db->num_rows($type_result);
			$i = 0;
			while ($i < $num) {
				$obj = $this->db->fetch_object($type_result);
				// variable called type here, but code in dictionary and database
				$type_kind = (string) $obj->code;
				array_push($type_array, $type_kind);
				dol_syslog("type_kind=".$type_kind);
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieving a list of invoice contact types: '.$this->db->lasterror());
		}
		if (!in_array($type, (array) $type_array, true)) {
			throw new RestException(400, 'Combo of Type='.$type.' and Source='.$source.' not found in dictionary with active invoice contact types');
		}

		// tests done, let's get it
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}
		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->add_contact($contactid, $type, $source, $notrigger);

		if ($result == 0) {
			throw new RestException(400, 'Already exists: Contact='.$contactid.' is already linked to the invoice='.$id.' as source='.$source.' and type='.$type);
		} elseif ($result == -1) {
			throw new RestException(400, 'Wrong contact='.$contactid);
		} elseif ($result == -2) {
			throw new RestException(400, 'Wrong type='.$type);
		} elseif ($result == -3) {
			throw new RestException(400, 'Not allowed contacts');
		} elseif ($result == -4) {
			throw new RestException(400, 'ErrorCommercialNotAllowedForThirdparty');
		} elseif ($result == -5) {
			throw new RestException(400, 'Trigger failed');
		} elseif ($result == -6) {
			throw new RestException(400, 'DB_ERROR_RECORD_ALREADY_EXISTS');
		} elseif ($result == -7) {
			throw new RestException(400, 'Some other error');
		}

		if (!$result) {
			throw new RestException(500, 'Error when added the contact');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contact='.$contactid.' linked to the invoice='.$id.' as '.$source.' '.$type
			)
		);
	}

	/**
	 * Get contacts of given invoice
	 *
	 * Return an array with contact information
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int					$id			ID of invoice
	 * @param	string				$type		Type of the contact (BILLING, SHIPPING, CUSTOMER)
	 * @return	array<int,mixed>				Array with contact and user associated
	 *
	 * @url	GET {id}/contacts
	 *
	 * @throws	RestException
	 */
	public function getContacts($id, $type = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contacts = $this->invoice->liste_contact(-1, 'external', 0, $type);
		$socpeoples = $this->invoice->liste_contact(-1, 'internal', 0, $type);

		$contacts = array_merge($contacts, $socpeoples);

		return $contacts;
	}

	/**
	 * Delete a contact type of given invoice
	 *
	 * @since	10.0.0	Initial implementation
	 *
	 * @param	int    $id             Id of invoice to update
	 * @param	int    $contactid      Id of the contact (llx_socpeople) or of the user (llx_user) linked to the invoice
	 * @param	string $type           Type of the contact (BILLING, SHIPPING, CUSTOMER, SALESREPFOLL...)
	 * @return	Object				   Object with cleaned properties
	 *
	 * @url	DELETE {id}/contact/{contactid}/{type}
	 *
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404 Invoice not found, or no contact linked to the invoice with this id and type
	 * @throws RestException 500 System error
	 */
	public function deleteContact($id, $contactid, $type)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);

		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Search external contacts (llx_socpeople) and internal contacts (llx_user)
		$found = false;
		foreach (array('external', 'internal') as $source) {
			$contacts = $this->invoice->liste_contact(-1, $source, 0, $type);
			if (!is_array($contacts)) {
				throw new RestException(500, 'Error when retrieving the contacts of the invoice: '.$this->invoice->error);
			}

			foreach ($contacts as $contact) {
				if ($contact['id'] == $contactid && $contact['code'] == $type) {
					$found = true;
					$result = $this->invoice->delete_contact($contact['rowid']);

					if ($result <= 0) {
						throw new RestException(500, 'Error when deleting the contact: '.$this->invoice->errorsToString());
					}
				}
			}
		}

		if (!$found) {
			throw new RestException(404, 'Contact='.$contactid.' with type='.$type.' not found on the invoice='.$id);
		}

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Deletes a line of a given invoice
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param	int   $id				Id of invoice
	 * @param	int   $lineid			Id of the line to delete
	 * @return	Object					Object with cleaned properties
	 *
	 * @url     DELETE {id}/lines/{lineid}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 405
	 */
	public function deleteLine($id, $lineid)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (empty($lineid)) {
			throw new RestException(400, 'Line ID is mandatory');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}
		if ($this->invoice->status != 0) {
			throw new RestException(403, 'Invoice not in Draft Status : '.$this->invoice->getLibStatut(1));
		}

		$updateRes = $this->invoice->deleteLine($lineid, $id);
		if ($updateRes > 0) {
			return $this->get($id);
		} else {
			throw new RestException(405, $this->invoice->errorsToString());
		}
	}

	/**
	 * Update invoice
	 *
	 * The ref, the status and the totals can't be changed with this method: use the dedicated routes (validate, settodraft,
	 * settopaid, lines...). Once the invoice is validated, the third party, the date, the type and the source invoice can't be
	 * changed either. These fields can be sent unchanged. Lines sent are ignored.
	 *
	 * @since	3.8.0	Initial implementation
	 *
	 * @param	int				$id             Id of invoice to update
	 * @param	array			$request_data   Datas
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object|false					Object with cleaned properties
	 *
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			throw new RestException(400, 'No invoice with id=0 can exist');
		}
		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Fields that are computed, or changed by dedicated routes, with the property of the invoice that holds them.
		// They can be sent back unchanged (for example from the result of a GET), but not changed.
		$protectedfields = array(
			'ref' => 'ref', 'status' => 'status', 'statut' => 'status', 'fk_statut' => 'status', 'paye' => 'paye',
			'total_ht' => 'total_ht', 'total_tva' => 'total_tva', 'total_localtax1' => 'total_localtax1', 'total_localtax2' => 'total_localtax2', 'total_ttc' => 'total_ttc',
			'multicurrency_total_ht' => 'multicurrency_total_ht', 'multicurrency_total_tva' => 'multicurrency_total_tva', 'multicurrency_total_ttc' => 'multicurrency_total_ttc',
			'multicurrency_total_localtax1' => 'multicurrency_total_localtax1', 'multicurrency_total_localtax2' => 'multicurrency_total_localtax2',
		);
		// Fields that can't be changed once the invoice is validated, as on the invoice card
		$fieldslockedifnotdraft = array('socid' => 'socid', 'date' => 'date', 'datef' => 'date', 'type' => 'type', 'fk_facture_source' => 'fk_facture_source');
		if ($this->invoice->status != Facture::STATUS_DRAFT) {
			$protectedfields = array_merge($protectedfields, $fieldslockedifnotdraft);
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->invoice->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'lines') {
				// Lines are not saved by update(), they are changed with the routes of lines
				continue;
			}
			if (array_key_exists($field, $protectedfields)) {
				$property = $protectedfields[$field];
				$currentvalue = $this->invoice->$property ?? null;
				if ($property == 'date') {
					$newdate = is_numeric($value) ? (int) $value : (int) dol_stringtotime((string) $value);
					$changed = ($newdate != (int) $currentvalue);
				} elseif (empty($value) && empty($currentvalue)) {
					$changed = false;	// For example 0 sent for a property that is null
				} elseif (is_numeric($value) && is_numeric($currentvalue)) {
					$changed = ((float) price2num($value, 'MT') != (float) price2num($currentvalue, 'MT'));
				} else {
					$changed = ((string) $value !== (string) $currentvalue);
				}
				if ($changed) {
					throw new RestException(400, "Field '".$field."' can't be changed with this method".(array_key_exists($field, $fieldslockedifnotdraft) ? ' once the invoice is validated' : ''));
				}
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->invoice->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->invoice);
				}
				continue;
			}


			if ($field == 'socid' && (int) $value > 0) {
				$new_socid = (int) $value;
				$thirdpartytmp = new Societe($this->db);
				$new_thirdparty_result = $thirdpartytmp->fetch($new_socid);
				if ($new_thirdparty_result < 1) {
					throw new RestException(404, 'Thirdparty with id='.$new_socid.' not found or not allowed');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', $new_socid)) {
					throw new RestException(403, 'Access to new thirdparty='.$new_socid.' is not allowed for login '.DolibarrApiAccess::$user->login);
				}
			}

			$this->invoice->$field = $this->_checkValForAPI($field, $value, $this->invoice);

			// If cond reglement => update date lim reglement
			if ($field == 'cond_reglement_id') {
				$this->invoice->date_lim_reglement = $this->invoice->calculate_date_lim_reglement();
			}
		}

		$this->db->begin();

		// update bank account
		if (!empty($this->invoice->fk_account)) {
			if ($this->invoice->setBankAccount((int) $this->invoice->fk_account) < 0) {
				$this->db->rollback();
				throw new RestException(400, $this->invoice->errorsToString());
			}
		}

		if ($this->invoice->update(DolibarrApiAccess::$user) <= 0) {
			$this->db->rollback();
			throw new RestException(500, $this->invoice->errorsToString());
		}

		$this->db->commit();

		return $this->get($id);
	}

	/**
	 * Delete invoice
	 *
	 * @since	3.8.0	Initial implementation
	 *
	 * @param	int		$id		Invoice ID
	 * @return	array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'supprimer')) {
			throw new RestException(403);
		}
		if ($id == 0) {
			throw new RestException(400, 'No invoice with id=0 can exist');
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->delete(DolibarrApiAccess::$user);
		if ($result < 0) {
			throw new RestException(500, 'Error when deleting invoice');
		} elseif ($result == 0) {
			throw new RestException(403, 'Invoice not erasable');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Invoice deleted'
			)
		);
	}

	/**
	 * Add a line to a given invoice
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * Example of POST query :
	 * {
	 *     "desc": "Desc", "subprice": "1.00000000", "qty": "1", "tva_tx": "20.000", "localtax1_tx": "0.000", "localtax2_tx": "0.000",
	 *     "fk_product": "1", "remise_percent": "0", "date_start": "", "date_end": "", "fk_code_ventilation": 0,  "info_bits": "0",
	 *     "fk_remise_except": null,  "product_type": "1", "rang": "-1", "special_code": "0", "fk_parent_line": null, "fk_fournprice": null,
	 *     "pa_ht": "0.00000000", "label": "", "array_options": [], "situation_percent": "100", "fk_prev_id": null, "fk_unit": null
	 * }
	 *
	 * @param int   $id             Id of invoice
	 * @param array $request_data   InvoiceLine data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url     POST {id}/lines
	 *
	 * @return int
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 400
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		$request_data->desc = sanitizeVal($request_data->desc ?? '', 'restricthtml');
		$request_data->label = sanitizeVal($request_data->label ?? '');

		// Reset fk_parent_line for no child products and special product
		if (($request_data->product_type != 9 && empty($request_data->fk_parent_line)) || $request_data->product_type == 9) {
			$request_data->fk_parent_line = 0;
		}

		// calculate pa_ht
		$marginInfos = getMarginInfos($request_data->subprice, $request_data->remise_percent ?? 0, $request_data->tva_tx, $request_data->localtax1_tx, $request_data->localtax2_tx, $request_data->fk_fournprice ?? 0, $request_data->pa_ht ?? 0);
		$pa_ht = $marginInfos[0];

		$updateRes = $this->invoice->addline(
			$request_data->desc,
			$request_data->subprice,
			$request_data->qty,
			$request_data->tva_tx,
			$request_data->localtax1_tx,
			$request_data->localtax2_tx,
			$request_data->fk_product ?? 0,
			$request_data->remise_percent ?? 0,
			$request_data->date_start ?? '',
			$request_data->date_end ?? '',
			$request_data->fk_code_ventilation ?? 0,
			$request_data->info_bits ?? 0,
			$request_data->fk_remise_except ?? 0,
			!empty($request_data->price_base_type) ? $request_data->price_base_type : 'HT',
			$request_data->subprice,
			$request_data->product_type,
			$request_data->rang ?? -1,
			$request_data->special_code ?? 0,
			$request_data->origin ?? '',
			$request_data->origin_id ?? 0,
			$request_data->fk_parent_line,
			empty($request_data->fk_fournprice) ? null : $request_data->fk_fournprice,
			$pa_ht,
			$request_data->label,
			$request_data->array_options ?? array(),
			$request_data->situation_percent ?? 100,
			$request_data->fk_prev_id ?? 0,
			$request_data->fk_unit ?? null,
			$request_data->multicurrency_subprice ?? 0,
			$request_data->ref_ext ?? ''
		);

		if ($updateRes < 0) {
			throw new RestException(400, 'Unable to insert the new line. Check your inputs. '.$this->invoice->errorsToString());
		}

		return $updateRes;
	}

	/**
	 * Adds a contact to an invoice
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param   int		$id					Order ID
	 * @param   int		$fk_socpeople			Id of thirdparty contact (if source = 'external') or id of user (if source = 'internal') to link
	 * @param   string	$type_contact           Type of contact (code). Must a code found into table llx_c_type_contact. For example: BILLING
	 * @param   string  $source					external=Contact extern (llx_socpeople), internal=Contact intern (llx_user)
	 * @param   int     $notrigger              Disable all triggers
	 *
	 * @url POST    {id}/contacts
	 *
	 * @return  object
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function addContact($id, $fk_socpeople, $type_contact, $source, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->add_contact($fk_socpeople, $type_contact, $source, $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error : '.$this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		// test already done
		// if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
		// 	throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		// }

		return $this->_cleanObjectDatas($this->invoice);
	}



	/**
	 * Sets an invoice as draft
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int $id             Order ID
	 * @param   int $idwarehouse    Warehouse ID
	 * @return	Object				Object with cleaned properties
	 *
	 * @url POST    {id}/settodraft
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function settodraft($id, $idwarehouse = -1)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->setDraft(DolibarrApiAccess::$user, $idwarehouse);
		if ($result == 0) {
			throw new RestException(304, 'Nothing done.');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error : '.$this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		return $this->_cleanObjectDatas($this->invoice);
	}


	/**
	 * Validate an invoice
	 *
	 * @since	6.0.0	Initial implementation
	 *
	 * If you get a bad value for param notrigger check that ou provide this in body
	 * {
	 *   "idwarehouse": 0,
	 *   "notrigger": 0
	 * }
	 *
	 * @param   int $id             	Invoice ID
	 * @param   string $force_number   	force ref invoice
	 * @param   int $idwarehouse    	Warehouse ID
	 * @param   int $notrigger      	1=Does not execute triggers, 0= execute triggers
	 * @return	Object|false			Object with cleaned properties
	 *
	 * @url POST    {id}/validate
	 */
	public function validate($id, $force_number = '', $idwarehouse = 0, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->validate(DolibarrApiAccess::$user, $force_number, $idwarehouse, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating Invoice: '.$this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		// test already done
		// if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
		// 	throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		// }

		// copy from order
		require_once DOL_DOCUMENT_ROOT.'/core/lib/payments.lib.php';
		$this->invoice->online_payment_url = getOnlinePaymentUrl(0, 'invoice', (string) $this->invoice->ref);

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Sets an invoice as paid
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int		$id            Order ID
	 * @param   string	$close_code    Code filled if we classify to 'Paid completely' when payment is not complete (for escompte for example)
	 * @param   string	$close_note    Comment defined if we classify to 'Paid' when payment is not complete (for escompte for example)
	 * @return	Object				   Object with cleaned properties
	 *
	 * @url POST    {id}/settopaid
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function settopaid($id, $close_code = '', $close_note = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->setPaid(DolibarrApiAccess::$user, $close_code, $close_note);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error : '.$this->invoice->errorsToString());
		}


		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		// test already done
		// if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
		// 	throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		// }

		return $this->_cleanObjectDatas($this->invoice);
	}


	/**
	 * Sets an invoice as unpaid
	 *
	 * Same conditions as the button "Reopen" of the invoice card: the invoice must be paid, or abandoned
	 * and not replaced by another invoice, and a credit note or deposit must not be converted into a discount.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param   int     $id				Order ID
	 * @return	Object					Object with cleaned properties
	 *
	 * @url POST    {id}/settounpaid
	 *
	 * @throws RestException 304 Invoice is already validated and unpaid
	 * @throws RestException 400 Invoice is a draft, is replaced by another invoice, or its type can't be reopened
	 * @throws RestException 401
	 * @throws RestException 403 Not allowed, or reopening invoices is disabled (INVOICE_DISALLOW_REOPEN)
	 * @throws RestException 404
	 * @throws RestException 409 A discount was already created from this credit note, deposit or situation invoice
	 * @throws RestException 500 System error
	 */
	public function settounpaid($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (getDolGlobalString('INVOICE_DISALLOW_REOPEN')) {
			throw new RestException(403, 'Reopening invoices is disabled (INVOICE_DISALLOW_REOPEN)');
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same conditions as the action "reopen" and the button "Reopen" of the invoice card
		// (status VALIDATED with paye = 1 should not happen but can be found with corrupted data)
		if ($this->invoice->status == Facture::STATUS_VALIDATED && empty($this->invoice->paye)) {
			throw new RestException(304, 'Invoice is already validated and unpaid');
		}
		if ($this->invoice->status != Facture::STATUS_CLOSED && $this->invoice->status != Facture::STATUS_ABANDONED && $this->invoice->status != Facture::STATUS_VALIDATED) {
			throw new RestException(400, 'Invoice must be paid or abandoned to be reopened');
		}
		if ($this->invoice->status == Facture::STATUS_ABANDONED && $this->invoice->close_code == 'replaced') {
			$idreplacinginvoice = $this->invoice->getIdReplacingInvoice();
			if ($idreplacinginvoice < 0) {
				throw new RestException(500, 'Error: '.$this->db->lasterror());
			}
			if ($idreplacinginvoice > 0) {
				throw new RestException(400, 'Invoice is replaced by another invoice and cannot be reopened');
			}
		}
		if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE || $this->invoice->type == Facture::TYPE_DEPOSIT || $this->invoice->type == Facture::TYPE_SITUATION) {
			$discountcheck = new DiscountAbsolute($this->db);
			$discountcheck->fetch(0, $this->invoice->id);
			if (!empty($discountcheck->id)) {
				throw new RestException(409, 'A discount was already created from this invoice');
			}
		} elseif ($this->invoice->type != Facture::TYPE_STANDARD && $this->invoice->type != Facture::TYPE_REPLACEMENT) {
			throw new RestException(400, 'Cannot reopen an invoice of this type');
		}

		$result = $this->invoice->setUnpaid(DolibarrApiAccess::$user);
		if ($result == 0) {
			throw new RestException(304, 'Nothing done');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error : '.$this->invoice->errorsToString());
		}


		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		// test already done
		// if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
		// 	throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		// }

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Get discount from invoice
	 *
	 * @since	13.0.0	Initial implementation
	 *
	 * @param int   $id             Id of invoice
	 * @return	Object				Object with cleaned properties
	 *
	 * @url	GET {id}/discount
	 */
	public function getDiscount($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$discountcheck = new DiscountAbsolute($this->db);
		$result = $discountcheck->fetch(0, $this->invoice->id);

		if ($result == 0) {
			throw new RestException(404, 'Discount not found');
		}
		if ($result < 0) {
			throw new RestException(500, $discountcheck->errorsToString());
		}

		return parent::_cleanObjectDatas($discountcheck);
	}

	/**
	 * Create a discount (credit available) for a credit note, a deposit or the excess received on an invoice.
	 *
	 * The conditions are the ones of the invoice card: a deposit must be validated and paid, a credit note must be
	 * validated and not refunded, a standard or situation invoice must be validated with an excess received.
	 *
	 * @since	10.0.0	Initial implementation
	 *
	 * @param   int		$id				Invoice ID
	 * @return	Object					Object with cleaned properties
	 *
	 * @url POST    {id}/markAsCreditAvailable
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500 System error
	 */
	public function markAsCreditAvailable($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->invoice->fetch_thirdparty();

		// Check if there is already a discount (protection to avoid duplicate creation when resubmit post)
		$discountcheck = new DiscountAbsolute($this->db);
		$result = $discountcheck->fetch(0, $this->invoice->id);
		if ($result < 0) {
			throw new RestException(500, $discountcheck->errorsToString());
		}
		if ($result > 0) {
			throw new RestException(409, 'Invoice is already converted into credit');
		}

		// The conditions are the same as the ones of compta/facture/card.php (action confirm_converttoreduc and button converttoreduc)
		$sumofpayment = (float) $this->invoice->getSommePaiement();
		$excessreceived = 0.0;
		if ($this->invoice->type == Facture::TYPE_DEPOSIT) {
			// A down payment can be converted if it is paid, unless the hidden option is set
			if ($this->invoice->status == Facture::STATUS_DRAFT) {
				throw new RestException(400, 'Down payment invoice must be validated');
			}
			$sumofpaymentall = $sumofpayment + (float) $this->invoice->getSumCreditNotesUsed() + (float) $this->invoice->getSumDepositsUsed();
			if (price2num($this->invoice->total_ttc, 'MT') > price2num($sumofpaymentall, 'MT') && !getDolGlobalInt('DEPOSIT_CAN_BE_CONVERTED_AS_AVAILABLE_CREDIT_EVEN_IF_NOT_YET_PAID')) {
				throw new RestException(400, 'Amount paid must match the amount of the down payment invoice');
			}
		} elseif ($this->invoice->type == Facture::TYPE_CREDIT_NOTE || $this->invoice->type == Facture::TYPE_STANDARD || $this->invoice->type == Facture::TYPE_SITUATION) {
			if ($this->invoice->status != Facture::STATUS_VALIDATED || !empty($this->invoice->paye)) {
				throw new RestException(400, 'Invoice must be validated and unpaid');
			}
			if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
				// A credit note already partially refunded can be converted only if INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED is set (the remaining amount only is converted)
				if (price2num($sumofpayment, 'MT') != 0 && !getDolGlobalString('INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED')) {
					throw new RestException(400, 'Credit note is already partially refunded');
				}
			} else {
				// A standard or situation invoice can be converted only for the excess received
				$excessreceived = (float) price2num(-1 * (float) $this->invoice->getRemainToPay(0), 'MT');
				if ($excessreceived <= 0) {
					throw new RestException(400, 'No excess received on this invoice');
				}
			}
		} else {
			throw new RestException(400, 'An invoice of this type can not be converted into credit');
		}

		$this->db->begin();

		$amount_ht = $amount_tva = $amount_ttc = array();
		$multicurrency_amount_ht = $multicurrency_amount_tva = $multicurrency_amount_ttc = array();
		'
		@phan-var-force array<string,float> $amount_ht
		@phan-var-force array<string,float> $amount_tva
		@phan-var-force array<string,float> $amount_ttc
		@phan-var-force array<string,float> $multicurrency_amount_ht
		@phan-var-force array<string,float> $multicurrency_amount_tva
		@phan-var-force array<string,float> $multicurrency_amount_ttc
		';

		// Loop on each vat rate, with its vat code as in compta/facture/card.php
		foreach ($this->invoice->lines as $line) {
			if ($line->product_type < 9 && $line->total_ht != 0) { // Remove lines with product_type greater than or equal to 9
				$keyforvatrate = $line->tva_tx.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : '');
				if (!array_key_exists($keyforvatrate, $amount_ht)) {
					$amount_ht[$keyforvatrate] = 0.0;
					$amount_tva[$keyforvatrate] = 0.0;
					$amount_ttc[$keyforvatrate] = 0.0;
					$multicurrency_amount_ht[$keyforvatrate] = 0.0;
					$multicurrency_amount_tva[$keyforvatrate] = 0.0;
					$multicurrency_amount_ttc[$keyforvatrate] = 0.0;
				}
				// no need to create discount if amount is null
				$amount_ht[$keyforvatrate] += $line->total_ht;
				$amount_tva[$keyforvatrate] += $line->total_tva;
				$amount_ttc[$keyforvatrate] += $line->total_ttc;
				$multicurrency_amount_ht[$keyforvatrate] += $line->multicurrency_total_ht;
				$multicurrency_amount_tva[$keyforvatrate] += $line->multicurrency_total_tva;
				$multicurrency_amount_ttc[$keyforvatrate] += $line->multicurrency_total_ttc;
			}
		}

		// If a credit note was already partially refunded, only the remaining amount is converted, with the same prorate on each vat rate
		if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE && $sumofpayment != 0 && abs($sumofpayment) < abs((float) $this->invoice->total_ttc)) {
			$ratio = abs(((float) $this->invoice->total_ttc - $sumofpayment) / (float) $this->invoice->total_ttc);
			foreach ($amount_ht as $vatrate => $val) {
				$amount_ht[$vatrate] = (float) price2num($amount_ht[$vatrate] * $ratio, 'MU');
				$amount_tva[$vatrate] = (float) price2num($amount_tva[$vatrate] * $ratio, 'MU');
				$amount_ttc[$vatrate] = (float) price2num($amount_ttc[$vatrate] * $ratio, 'MU');
				$multicurrency_amount_ht[$vatrate] = (float) price2num($multicurrency_amount_ht[$vatrate] * $ratio, 'MU');
				$multicurrency_amount_tva[$vatrate] = (float) price2num($multicurrency_amount_tva[$vatrate] * $ratio, 'MU');
				$multicurrency_amount_ttc[$vatrate] = (float) price2num($multicurrency_amount_ttc[$vatrate] * $ratio, 'MU');
			}
		}

		// Insert one discount by VAT rate category
		$discount = new DiscountAbsolute($this->db);
		if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
			$discount->description = '(CREDIT_NOTE)';
		} elseif ($this->invoice->type == Facture::TYPE_DEPOSIT) {
			$discount->description = '(DEPOSIT)';
		} else {
			$discount->description = '(EXCESS RECEIVED)';
		}

		$discount->fk_soc = $this->invoice->socid;
		$discount->socid = $this->invoice->socid;
		$discount->fk_facture_source = $this->invoice->id;

		$error = 0;

		if ($this->invoice->type == Facture::TYPE_STANDARD || $this->invoice->type == Facture::TYPE_SITUATION) {
			// If we're on a standard invoice, we create a discount of the excess received, in TTC without VAT
			$discount->amount_ht = $discount->amount_ttc = $excessreceived;
			$discount->total_ht = $discount->total_ttc = $excessreceived;
			$discount->amount_tva = 0;
			$discount->total_tva = 0;
			$discount->tva_tx = 0;
			$discount->vat_src_code = '';

			$result = $discount->create(DolibarrApiAccess::$user);
			if ($result < 0) {
				$error++;
			}
		}
		if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE || $this->invoice->type == Facture::TYPE_DEPOSIT) {
			foreach ($amount_ht as $tva_tx => $xxx) {
				$discount->amount_ht = abs($amount_ht[$tva_tx]);
				$discount->amount_tva = abs($amount_tva[$tva_tx]);
				$discount->amount_ttc = abs($amount_ttc[$tva_tx]);
				$discount->total_ht = abs($amount_ht[$tva_tx]);
				$discount->total_tva = abs($amount_tva[$tva_tx]);
				$discount->total_ttc = abs($amount_ttc[$tva_tx]);
				$discount->multicurrency_amount_ht = abs($multicurrency_amount_ht[$tva_tx]);
				$discount->multicurrency_amount_tva = abs($multicurrency_amount_tva[$tva_tx]);
				$discount->multicurrency_amount_ttc = abs($multicurrency_amount_ttc[$tva_tx]);
				$discount->multicurrency_total_ht = abs($multicurrency_amount_ht[$tva_tx]);
				$discount->multicurrency_total_tva = abs($multicurrency_amount_tva[$tva_tx]);
				$discount->multicurrency_total_ttc = abs($multicurrency_amount_ttc[$tva_tx]);

				// Split the vat code from the vat rate
				$reg = array();
				$vat_src_code = '';
				if (preg_match('/\((.*)\)/', (string) $tva_tx, $reg)) {
					$vat_src_code = $reg[1];
					$tva_tx = preg_replace('/\s*\(.*\)/', '', (string) $tva_tx);
				}
				$discount->tva_tx = abs((float) $tva_tx);
				$discount->vat_src_code = $vat_src_code;

				$result = $discount->create(DolibarrApiAccess::$user);
				if ($result < 0) {
					$error++;
					break;
				}
			}
		}

		if ($error) {
			$this->db->rollback();
			throw new RestException(500, 'Discount creation error: '.$discount->errorsToString());
		}

		// Set the invoice as paid, unless it's a down payment converted to credit without any payment received
		$skipsetpaid = ($this->invoice->type == Facture::TYPE_DEPOSIT && getDolGlobalInt('DEPOSIT_CAN_BE_CONVERTED_AS_AVAILABLE_CREDIT_EVEN_IF_NOT_YET_PAID') && price2num($sumofpayment, 'MT') == 0);
		if (!$skipsetpaid) {
			$result = $this->invoice->setPaid(DolibarrApiAccess::$user);
			if ($result < 0) {
				$this->db->rollback();
				throw new RestException(500, 'Could not set paid: '.$this->invoice->errorsToString());
			}
		}

		$this->db->commit();

		$this->invoice->fetch($id);

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Remove a discount (credit available) for a credit note or a deposit.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param   int		$id				Invoice ID
	 * @return	Object					Object with cleaned properties
	 *
	 * @url POST    {id}/unmarkAsCreditAvailable
	 *
	 * @throws RestException 304
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500 System error
	 */
	public function unmarkAsCreditAvailable($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}


		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->invoice->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}


		$discountcheck = new DiscountAbsolute($this->db);
		$result = $discountcheck->fetch(0, $this->invoice->id);

		if ($result == 0) {
			throw new RestException(404, 'Discount not found');
		}
		if ($result < 0) {
			throw new RestException(500, $discountcheck->errorsToString());
		}

		if (!empty($discountcheck->fk_facture) || !empty($discountcheck->fk_facture_line)) {
			throw new RestException(409, 'Credit used');
		}

		$this->db->begin();

		$result = $discountcheck->delete(DolibarrApiAccess::$user);
		if ($result <= 0) {
			$this->db->rollback();
			throw new RestException(500, 'Discount deletion error');
		}

		if ($this->invoice->type != Facture::TYPE_DEPOSIT) {
			$result = $this->invoice->setUnpaid(DolibarrApiAccess::$user);
			if ($result <= 0) {
				$this->db->rollback();
				throw new RestException(500, 'Could not set unpaid');
			}
		}

		$this->db->commit();

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Add a discount line into an invoice (as an invoice line) using an existing absolute discount
	 *
	 * Note that this consume the discount.
	 * The invoice must be a draft and not be a credit note or a down payment invoice. The discount must be available
	 * and belong to the customer of the invoice. To use a credit on a validated invoice, use the usecreditnote route.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $id             Id of invoice
	 * @param int   $discountid     Id of discount
	 * @return int
	 *
	 * @url     POST {id}/usediscount/{discountid}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500
	 */
	public function useDiscount($id, $discountid)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}
		if (empty($discountid)) {
			throw new RestException(400, 'Discount ID is mandatory');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Invoice not found');
		}
		// As on the invoice card, a discount is added as a line only on a draft invoice, so the totals of an issued invoice never change
		// (on a validated invoice, a credit is used as a payment with the usecreditnote route)
		if ($this->invoice->status != Facture::STATUS_DRAFT || $this->invoice->type == Facture::TYPE_CREDIT_NOTE || $this->invoice->type == Facture::TYPE_DEPOSIT) {
			throw new RestException(400, 'Invoice must be a draft and not be a credit note or a down payment invoice');
		}

		$discount = new DiscountAbsolute($this->db);
		$result = $discount->fetch($discountid);
		if ($result <= 0 || !empty($discount->discount_type)) {
			throw new RestException(404, 'Discount not found');
		}

		$result = $this->invoice->insert_discount($discount->id);
		if ($result == -5) {
			throw new RestException(409, $this->invoice->errorsToString());
		} elseif ($result == -6) {
			throw new RestException(400, $this->invoice->errorsToString());
		} elseif ($result < 0) {
			throw new RestException(500, 'Could not add the discount: '.$this->invoice->errorsToString());
		}

		return $result;
	}

	/**
	 * Add an available credit note discount to payments of an existing invoice.
	 *
	 *  Note that this consume the credit note.
	 *  The invoice must be validated and not be a credit note. The credit must come from a credit note or an excess received,
	 *  be available, belong to the customer of the invoice and not be larger than the remain to pay.
	 *  The invoice is set to paid when nothing remains to pay.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int   $id            Id of invoice
	 * @param int   $discountid    Id of a discount coming from a credit note
	 * @return	int
	 *
	 * @url     POST {id}/usecreditnote/{discountid}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500
	 */
	public function useCreditNote($id, $discountid)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}
		if (empty($discountid)) {
			throw new RestException(400, 'Credit ID is mandatory');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Invoice not found');
		}
		// As on the invoice card, a credit is used to pay a validated invoice (on a draft, it is added as a line with the usediscount route)
		if ($this->invoice->status != Facture::STATUS_VALIDATED || $this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
			throw new RestException(400, 'Invoice must be validated, unpaid and not a credit note');
		}

		$discount = new DiscountAbsolute($this->db);
		$result = $discount->fetch($discountid);
		if ($result <= 0 || !empty($discount->discount_type)) {
			throw new RestException(404, 'Credit not found');
		}
		if ($discount->fk_soc != $this->invoice->socid) {
			throw new RestException(400, 'Credit does not belong to the customer of the invoice');
		}
		// As on the invoice card, only a credit coming from a credit note or an excess received can be used to pay.
		// A down payment is added as a line on a draft invoice, so the VAT of the final invoice is reduced.
		$isdepositcredit = (strpos((string) $discount->description, '(DEPOSIT)') === 0 && !getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS'));
		if (empty($discount->fk_facture_source) || $isdepositcredit) {
			throw new RestException(400, 'Credit does not come from a credit note or an excess received');
		}
		if (!empty($discount->fk_facture) || !empty($discount->fk_facture_line)) {
			throw new RestException(409, 'Credit already used');
		}
		if ((float) price2num($discount->amount_ttc, 'MT') > (float) price2num($this->invoice->getRemainToPay(0), 'MT')) {
			throw new RestException(400, 'Credit is larger than remain to pay, split it before');
		}

		$this->db->begin();

		$result = $discount->link_to_invoice(0, $this->invoice->id);
		if ($result < 0) {
			$this->db->rollback();
			throw new RestException(500, $discount->errorsToString());
		}

		if ((float) price2num($this->invoice->getRemainToPay(0), 'MT') == 0) {
			if ($this->invoice->setPaid(DolibarrApiAccess::$user) < 0) {
				$this->db->rollback();
				throw new RestException(500, 'Could not set paid: '.$this->invoice->errorsToString());
			}
		}

		$this->db->commit();

		return $result;
	}

	/**
	 * Get list of payments of a given invoice
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param	int   $id             Id of invoice
	 * @return	array
	 * @phan-return array<array{amount:int|float,date:string,num:string,ref:string,ref_ext?:string,fk_bank_line?:int,type:string,typeline:'payment'|'discount'}>
	 * @phpstan-return array<array{amount:int|float,date:string,num:string,ref:string,ref_ext?:string,fk_bank_line?:int,type:string,typeline:'payment'|'discount'}>
	 *
	 * @url     GET {id}/payments
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 405
	 */
	public function getPayments($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		$result = $this->invoice->getListOfPayments();
		if ($this->invoice->errorsToString() !== '') {
			throw new RestException(405, $this->invoice->errorsToString());
		}

		return $result;
	}


	/**
	 * Add payment line to a specific invoice with the remain to pay as amount.
	 * The invoice must be validated and not paid. For a credit note, the payment is the refund of the remain to refund.
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param int     $id                               Id of invoice
	 * @param string  $datepaye           {@from body}  Payment date
	 * @param int     $paymentid          {@from body}  Payment mode Id {@min 1}
	 * @param string  $closepaidinvoices  {@from body}  Close paid invoices {@choice yes,no}
	 * @param int     $accountid          {@from body}  Account Id {@min 1}
	 * @param string  $num_payment        {@from body}  Payment number (optional)
	 * @param string  $comment            {@from body}  Note private (optional)
	 * @param string  $chqemetteur        {@from body}  Payment issuer (mandatory if paymentcode = 'CHQ')
	 * @param string  $chqbank            {@from body}  Issuer bank name (optional)
	 *
	 * @url     POST {id}/payments
	 *
	 * @return int  Payment ID
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 404
	 */
	public function addPayment($id, $datepaye, $paymentid, $closepaidinvoices, $accountid, $num_payment = '', $comment = '', $chqemetteur = '', $chqbank = '')
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'paiement')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (isModEnabled("bank")) {
			if (empty($accountid)) {
				throw new RestException(400, 'Account ID is mandatory');
			}
		}

		if (empty($paymentid)) {
			throw new RestException(400, 'Payment ID or Payment Code is mandatory');
		}


		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Invoice not found');
		}

		if ($this->invoice->status != Facture::STATUS_VALIDATED || !empty($this->invoice->paye)) {
			throw new RestException(400, 'Invoice must be validated and unpaid');
		}

		$paymentcode = (string) dol_getIdFromCode($this->db, (string) $paymentid, 'c_paiement', 'id', 'code', 1);
		if (isModEnabled("bank") && $paymentcode == 'CHQ' && empty($chqemetteur)) {
			throw new RestException(400, 'Emetteur is mandatory when payment code is '.$paymentcode);
		}

		// The amount to pay is the remain to pay, in the main currency and in the currency of the invoice
		$resteapayer = (float) price2num($this->invoice->getRemainToPay(0), 'MT');
		$multicurrency_resteapayer = (float) price2num($this->invoice->getRemainToPay(1), 'MT');

		$amounts = array();
		$multicurrency_amounts = array();

		if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
			// Refund of a credit note: total_ttc and the refunds already done are negative, so the remain to refund is negative
			if ($resteapayer >= 0) {
				throw new RestException(400, 'Nothing remains to refund on this credit note');
			}
			$amounts[$id] = (float) price2num(-1 * abs($resteapayer), 'MT');
			$multicurrency_amounts[$id] = (float) price2num(-1 * abs($multicurrency_resteapayer), 'MT');
		} else {
			if ($resteapayer <= 0) {
				throw new RestException(400, 'Nothing remains to pay on this invoice');
			}
			$amounts[$id] = $resteapayer;
			$multicurrency_amounts[$id] = $multicurrency_resteapayer;
		}

		$this->db->begin();

		// Creation of payment line
		$paymentobj = new Paiement($this->db);
		if (is_numeric($datepaye)) {
			$paymentobj->datepaye = $datepaye;
		} else {
			$paymentobj->datepaye = dol_stringtotime($datepaye);
		}
		$paymentobj->amounts      = $amounts; // Array with all payments dispatching with invoice id
		$paymentobj->multicurrency_amounts = $multicurrency_amounts; // Array with all payments dispatching
		$paymentobj->paiementid = $paymentid;
		$paymentobj->paiementcode = $paymentcode;
		$paymentobj->num_payment = $num_payment;
		$paymentobj->note_private = $comment;

		$payment_id = $paymentobj->create(DolibarrApiAccess::$user, ($closepaidinvoices == 'yes' ? 1 : 0)); // This include closing invoices
		if ($payment_id < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : '.$paymentobj->errorsToString());
		}

		if (isModEnabled("bank")) {
			$label = '(CustomerInvoicePayment)';
			if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
				$label = '(CustomerInvoicePaymentBack)'; // Refund of a credit note
			}
			$result = $paymentobj->addPaymentToBank(DolibarrApiAccess::$user, 'payment', $label, $accountid, $chqemetteur, $chqbank);
			if ($result < 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : '.$paymentobj->errorsToString());
			}
		}

		$this->db->commit();

		return $payment_id;
	}

	/**
	 * Add a payment to pay partially or completely one or several invoices.
	 * Warning: Take care that all invoices are owned by the same customer.
	 * Example of value for parameter arrayofamounts: {"1": {"amount": "99.99", "multicurrency_amount": ""}, "2": {"amount": "", "multicurrency_amount": "10"}}
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param array   $arrayofamounts      {@from body}  Array with id of invoices with amount to pay for each invoice
	 * @phan-param array<string,array{amount:string,multicurrency_amount:string}> $arrayofamounts
	 * @phpstan-param array<string,array{amount:string,multicurrency_amount:string}> $arrayofamounts
	 * @param string  $datepaye            {@from body}  Payment date
	 * @param int     $paymentid           {@from body}  Payment mode Id {@min 1}
	 * @param string  $closepaidinvoices   {@from body}  Close paid invoices {@choice yes,no}
	 * @param int     $accountid           {@from body}  Account Id {@min 1}
	 * @param string  $num_payment         {@from body}  Payment number (optional)
	 * @param string  $comment             {@from body}  Note private (optional)
	 * @param string  $chqemetteur         {@from body}  Payment issuer (mandatory if paiementcode = 'CHQ')
	 * @param string  $chqbank             {@from body}  Issuer bank name (optional)
	 * @param string  $ref_ext             {@from body}  External reference (optional)
	 * @param bool    $accepthigherpayment {@from body}  Accept higher payments that it remains to be paid (optional)
	 *
	 * @url     POST /paymentsdistributed
	 *
	 * @return int  Payment ID
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function addPaymentDistributed($arrayofamounts, $datepaye, $paymentid, $closepaidinvoices, $accountid, $num_payment = '', $comment = '', $chqemetteur = '', $chqbank = '', $ref_ext = '', $accepthigherpayment = false)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'paiement')) {
			throw new RestException(403);
		}
		foreach ($arrayofamounts as $id => $amount) {
			if (empty($id)) {
				throw new RestException(400, 'Invoice ID is mandatory. Fill the invoice id and amount into arrayofamounts parameter. For example: {"1": "99.99", "2": "10"}');
			}
			if (!DolibarrApi::_checkAccessToResource('facture', (int) $id)) {
				throw new RestException(403, 'Access not allowed on invoice ID '.$id.' for login '.DolibarrApiAccess::$user->login);
			}
		}

		if (isModEnabled("bank")) {
			if (empty($accountid)) {
				throw new RestException(400, 'Account ID is mandatory');
			}
		}
		if (empty($paymentid)) {
			throw new RestException(400, 'Payment ID or Payment Code is mandatory');
		}

		$this->db->begin();

		$amounts = array();
		$multicurrency_amounts = array();

		// Loop on each invoice to pay
		foreach ($arrayofamounts as $id => $amountarray) {
			$id = (int) $id;  // Ensure $id is seen as int, required by function calls and array indexes.
			$result = $this->invoice->fetch($id);
			if (!$result) {
				$this->db->rollback();
				throw new RestException(404, 'Invoice ID '.$id.' not found');
			}

			if (($amountarray["amount"] == "remain" || $amountarray["amount"] > 0) && ($amountarray["multicurrency_amount"] == "remain" || $amountarray["multicurrency_amount"] > 0)) {
				$this->db->rollback();
				throw new RestException(400, 'Payment in both currency '.$id.' ( amount: '.$amountarray["amount"].', multicurrency_amount: '.$amountarray["multicurrency_amount"].')');
			}

			$is_multicurrency = 0;
			$total_ttc = $this->invoice->total_ttc;

			if ($amountarray["multicurrency_amount"] > 0 || $amountarray["multicurrency_amount"] == "remain") {
				$is_multicurrency = 1;
				$total_ttc = $this->invoice->multicurrency_total_ttc;
			}

			// Calculate amount to pay
			$totalpaid = $this->invoice->getSommePaiement($is_multicurrency);
			$totalcreditnotes = $this->invoice->getSumCreditNotesUsed($is_multicurrency);
			$totaldeposits = $this->invoice->getSumDepositsUsed($is_multicurrency);
			$remainstopay = $amount = (float) price2num($total_ttc - $totalpaid - $totalcreditnotes - $totaldeposits, 'MT');

			if (!$is_multicurrency && $amountarray["amount"] != 'remain') {
				$amount = (float) price2num($amountarray["amount"], 'MT');
			}

			if ($is_multicurrency && $amountarray["multicurrency_amount"] != 'remain') {
				$amount = (float) price2num($amountarray["multicurrency_amount"], 'MT');
			}

			if (abs($amount) > abs($remainstopay) && !$accepthigherpayment) {
				$this->db->rollback();
				throw new RestException(400, 'Payment amount on invoice ID '.$id.' ('.$amount.') is higher than remain to pay ('.$remainstopay.')');
			}

			if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
				$amount = (float) price2num(-1 * abs((float) $amount), 'MT');
			}

			if ($is_multicurrency) {
				$amounts[$id] = null;
				// Multicurrency
				$multicurrency_amounts[$id] = (float) $amount;
			} else {
				$amounts[$id] = (float) $amount;
				// Multicurrency
				$multicurrency_amounts[$id] = null;
			}
		}

		// Creation of payment line
		$paymentobj = new Paiement($this->db);
		if (is_numeric($datepaye)) {
			$paymentobj->datepaye = $datepaye;
		} else {
			$paymentobj->datepaye = dol_stringtotime($datepaye);
		}
		$paymentobj->amounts      = $amounts; // Array with all payments dispatching with invoice id
		$paymentobj->multicurrency_amounts = $multicurrency_amounts; // Array with all payments dispatching
		$paymentobj->paiementid   = $paymentid;
		$paymentobj->paiementcode = (string) dol_getIdFromCode($this->db, (string) $paymentid, 'c_paiement', 'id', 'code', 1);
		$paymentobj->num_payment  = $num_payment;
		$paymentobj->note_private = $comment;
		$paymentobj->ref_ext      = $ref_ext;
		$payment_id = $paymentobj->create(DolibarrApiAccess::$user, ($closepaidinvoices == 'yes' ? 1 : 0)); // This include closing invoices
		if ($payment_id < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : '.$paymentobj->errorsToString());
		}
		if (isModEnabled("bank")) {
			$label = '(CustomerInvoicePayment)';
			if ($paymentobj->paiementcode == 'CHQ' && empty($chqemetteur)) {
				throw new RestException(400, 'Emetteur is mandatory when payment code is '.$paymentobj->paiementcode);
			}
			if ($this->invoice->type == Facture::TYPE_CREDIT_NOTE) {
				$label = '(CustomerInvoicePaymentBack)'; // Refund of a credit note
			}
			$result = $paymentobj->addPaymentToBank(DolibarrApiAccess::$user, 'payment', $label, $accountid, $chqemetteur, $chqbank);
			if ($result < 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : '.$paymentobj->errorsToString());
			}
		}

		$this->db->commit();

		return $payment_id;
	}

	/**
	 * Update a payment
	 *
	 * @since	13.0.0	Initial implementation
	 *
	 * @param int       $id             Id of payment
	 * @param string    $num_payment    Payment number
	 *
	 * @url     PUT payments/{id}
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 400 Bad parameters
	 * @throws RestException 401 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function putPayment($id, $num_payment = '')
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';

		if (!DolibarrApiAccess::$user->hasRight('facture', 'paiement')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(400, 'Payment ID is mandatory');
		}

		$paymentobj = new Paiement($this->db);
		$result = $paymentobj->fetch($id);

		if (!$result) {
			throw new RestException(404, 'Payment not found');
		}

		// Check all invoices of the payment to see if the user has permission on them for the object level permission test
		$tmparray = $paymentobj->getBillsArray();
		foreach ($tmparray as $tmpinvoiceid) {
			if (!DolibarrApi::_checkAccessToResource('facture', $tmpinvoiceid)) {
				throw new RestException(403, 'Payment is on invoices that are not all allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if (!empty($num_payment)) {
			$result = $paymentobj->update_num($num_payment);
			if ($result < 0) {
				throw new RestException(500, 'Error when updating the payment num');
			}
		}

		return [
			'success' => [
				'code' => 200,
				'message' => 'Payment updated'
			]
		];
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

		unset($object->note);
		unset($object->address);
		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->canvas);

		return $object;
	}

	/**
	 * Validate fields before create or update object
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
		$invoice = array();
		foreach (Invoices::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$invoice[$field] = $data[$field];
		}
		return $invoice;
	}


	/**
	 * Get properties of a template invoice object
	 *
	 * Return an array with invoice information
	 *
	 * @since	16.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of template invoice
	 * @param   int     $contact_list	0:Return array contains all properties, 1:Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object					Object with cleaned properties
	 *
	 * @url GET    templates/{id}
	 *
	 * @throws	RestException
	 */
	public function getTemplateInvoice($id, $contact_list = 1)
	{
		return $this->_fetchTemplateInvoice($id, '', '', $contact_list);
	}


	/**
	 * List template invoices
	 *
	 * Get a list of template invoices
	 *
	 * @since	23.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param string	$sortfield			Sort field
	 * @param string	$sortorder			Sort order
	 * @param int		$limit				Limit for list
	 * @param int		$page				Page number
	 * @param string	$thirdparty_ids		Thirdparty ids to filter orders of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param string	$status				Filter by template status: draft | active | suspended
	 * @param string	$sqlfilters			Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string	$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool		$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0
	 * @param int		$loadlinkedobjects	Load also linked object
	 * @param bool		$withLines			true or false to display or hide lines
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array						Array of recurring invoice objects
	 * @phan-return FactureRec[]|array{data:FactureRec[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return FactureRec[]|array{data:FactureRec[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @url GET templates
	 *
	 * @throws RestException 404 Not found
	 * @throws RestException 503 Error
	 */
	public function indexTemplateInvoices($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $status = '', $sqlfilters = '', $properties = '', $pagination_data = false, $loadlinkedobjects = 0, $withLines = true, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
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
		$sql .= " FROM ".MAIN_DB_PREFIX."facture_rec AS t";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."facture_rec_extrafields AS ef ON (ef.fk_object = t.rowid)";
		$sql .= ' WHERE t.entity IN ('.getEntity('invoice').')';
		if ($socids) {
			$sql .= " AND t.fk_soc IN (".$this->db->sanitize($socids).")";
		}

		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND NOT EXISTS (SELECT sc.fk_soc FROM ".MAIN_DB_PREFIX."societe_commerciaux AS sc WHERE sc.fk_soc = t.fk_soc)";
			} elseif ($search_sale > 0) {
				$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".MAIN_DB_PREFIX."societe_commerciaux AS sc WHERE sc.fk_soc = t.fk_soc AND sc.fk_user = ".((int) $search_sale).")";
			}
		}

		// An unknown value used to be ignored, so the whole list came back as if it were the filtered one
		if ((string) $status !== '' && !in_array($status, array('draft', 'active', 'suspended'), true)) {
			throw new RestException(400, "Bad value for parameter status. Expected one of: draft, active, suspended");
		}
		// Filter by status
		if ($status == 'active') {
			$sql .= " AND t.suspended = 0 AND t.frequency IS NOT NULL";
		}
		if ($status == 'suspended') {
			$sql .= " AND t.suspended = 1 AND t.frequency IS NOT NULL";
		}
		if ($status == 'draft') {
			$sql .= " AND t.frequency IS NULL";
		}
		// add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'facture_rec', 's' => 'societe', 'ef' => 'facture_rec_extrafields'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		//this query will return total template invoices with the filters given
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
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$factureRec = new FactureRec($this->db);
				if ($factureRec->fetch($obj->rowid) > 0) {
					if ($loadlinkedobjects) {
						// retrieve linked objects
						$factureRec->fetchObjectLinked();
					}

					if (!$withLines) {
						unset($factureRec->lines);
					}

					$obj_ret[] = $this->_filterObjectProperties($this->_cleanTemplateObjectDatas($factureRec), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving recurring invoice templates: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving recurring invoice templates');
		}

		//if $pagination_data is true the response will contain element data with all values and element pagination with pagination data(total,page,limit)
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			$total = $this->db->fetch_object($totalsResult)->total;

			$tmp = $obj_ret;
			$obj_ret = array();

			$obj_ret['data'] = $tmp;
			$obj_ret['pagination'] = array(
				'total' => (int) $total,
				'page' => $page,
				'page_count' => ($limit > 0 ? (int) ceil((int) $total / $limit) : 1),
				'limit' => $limit
			);
		}

		return $obj_ret;
	}

	/**
	 * Get properties of an invoice object
	 *
	 * Return an array with invoice information
	 *
	 * @param   int         $id				ID of order
	 * @param	string		$ref			Ref of object
	 * @param	string		$ref_ext		External reference of object
	 * @param   int         $contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object						Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	private function _fetchTemplateInvoice($id, $ref = '', $ref_ext = '', $contact_list = 1)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->template_invoice->fetch($id, $ref, $ref_ext);
		if (!$result) {
			throw new RestException(404, 'Template invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('facture', $this->template_invoice->id, 'facture_rec')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Add external contacts ids
		if ($contact_list > -1) {
			$tmparray = $this->template_invoice->liste_contact(-1, 'external', $contact_list);
			if (is_array($tmparray)) {
				$this->template_invoice->contacts_ids = $tmparray;
			}
		}

		$this->template_invoice->fetchObjectLinked();
		return $this->_cleanTemplateObjectDatas($this->template_invoice);
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 *
	 * @param   Object  $object     Object to clean
	 * @return  Object              Object with cleaned properties
	 */
	protected function _cleanTemplateObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->note);
		unset($object->address);
		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->canvas);

		return $object;
	}
}
