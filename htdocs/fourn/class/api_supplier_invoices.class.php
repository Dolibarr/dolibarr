<?php
/* Copyright (C) 2015	Jean-François Ferry		<jfefe@aternatik.fr>
 * Copyright (C) 2016	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2023-2026	Joachim Kueter		<git-jk@bloxera.com>
 * Copyright (C) 2024-2025	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France			<frederic.france@free.fr>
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

require_once DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture-rec.class.php';
require_once DOL_DOCUMENT_ROOT . '/fourn/class/paiementfourn.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

/**
 * API class for supplier invoices
 *
 * @since	5.0.0	Initial implementation
 *
 * @property DoliDB $db
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class SupplierInvoices extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'socid',
	);

	/**
	 * @var FactureFournisseur {@type FactureFournisseur}
	 */
	public $invoice;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->invoice = new FactureFournisseur($this->db);
	}

	/**
	 * Get properties of a supplier invoice object
	 *
	 * Return an array with supplier invoice information
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of supplier invoice (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 *
	 * @throws 	RestException 403
	 * @throws 	RestException 404
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "lire")) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture') && $id > 0) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		if ($id == 0) {
			$result = $this->invoice->initAsSpecimen();
		} else {
			$result = $this->invoice->fetch($id);
		}
		if ($result <= 0) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		// Retrieve credit note ids
		$this->invoice->getListIdAvoirFromInvoice();

		$this->invoice->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * List invoices
	 *
	 * Get a list of supplier invoices
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	19.0.0	Added properties parameter
	 * @since	21.0.0	Added pagination_data parameter
	 * @since	25.0.0	Parameter count
	 *
	 * @param string	$sortfield		  Sort field
	 * @param string	$sortorder		  Sort order
	 * @param int		$limit			  Limit for list
	 * @param int		$page			  Page number
	 * @param string	$thirdparty_ids	  Thirdparty ids to filter invoices of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param string	$status			  Filter by invoice status : draft | unpaid | paid | cancelled
	 * @param string    $sqlfilters       Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.datec:<:'20160101')"
	 * @param string    $properties		  Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool      $pagination_data  If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int		$count			Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                      Array of invoice objects
	 * @phan-return FactureFournisseur[]|array{data:FactureFournisseur[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return FactureFournisseur[]|array{data:FactureFournisseur[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $status = '', $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "lire")) {
			throw new RestException(403);
		}

		$obj_ret = array();

		// case of external user, $thirdparty_ids param is ignored and replaced by user's socid
		$socids = DolibarrApiAccess::$user->socid ?: $thirdparty_ids;

		// If the internal user must only see his customers, force searching by him.
		// The filter also applies when the caller provides thirdparty_ids, so the requested
		// thirdparties are intersected with the customers of the sale representative.
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->socid && !DolibarrApiAccess::$user->hasRight("societe", "client", "voir")) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "facture_fourn AS t";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "facture_fourn_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN (' . getEntity('supplier_invoice') . ')';
		if ($socids) {
			$sql .= " AND t.fk_soc IN (" . $this->db->sanitize($socids) . ")";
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
				throw new RestException(400, 'Error when validating parameter sqlfilters -> ' . $errormessage);
			}
		}

		//this query will return total supplier invoices with the filters given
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
				$invoice_static = new FactureFournisseur($this->db);
				if ($invoice_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($invoice_static), $properties);
				}
				$i++;
			}
		} else {
			$errorcol = $this->checkSortFieldColumnsAgainstDb($sortfield, array('t' => 'facture_fourn', 'ef' => 'facture_fourn_extrafields'));
			if ($errorcol !== '') {
				throw new RestException(400, 'Error when validating parameter sortfield -> '.$errorcol);
			}
			dol_syslog(__METHOD__.' SQL error when retrieving supplier invoice list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieve supplier invoice list');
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
	 * Create supplier invoice object
	 *
	 * Note: soc_id = dolibarr_order_id
	 *
	 * Example: {'ref': 'auto', 'ref_supplier': '7985630', 'socid': 1, 'note': 'Inserted with Python', 'order_supplier': 1, 'date': '2021-07-28'}
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param array $request_data Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @return int  ID of supplier invoice
	 *
	 * @throws RestException 400	Mandatory field missing, id field given or thirdparty is not a supplier
	 * @throws RestException 403	Insufficient rights or entity not allowed
	 * @throws RestException 404	Thirdparty not found or not allowed
	 * @throws RestException 500	System error
	 */
	public function post($request_data = null)
	{
		global $conf;

		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403, "Insufficiant rights");
		}

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Check mandatory fields (not using output, only possible exception is important)
		$this->_validate($request_data);

		// Check thirdparty validity and access, with the same answer in both cases to not leak its existence
		$socid = (int) $request_data['socid'];
		$thirdparty = new Societe($this->db);
		if ($thirdparty->fetch($socid) < 1 || !DolibarrApi::_checkAccessToResource('societe', $thirdparty->id)) {
			throw new RestException(404, 'Thirdparty with id='.$socid.' not found or not allowed');
		}
		if (empty($thirdparty->fournisseur)) {
			throw new RestException(400, 'Thirdparty with id='.$socid.' is not a supplier');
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

		if ($this->invoice->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating invoice ", array_merge(array($this->invoice->error), $this->invoice->errors));
		}
		return $this->invoice->id;
	}

	/**
	 * Update supplier invoice
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param 	int   	$id             	Id of supplier invoice to update
	 * @param 	array 	$request_data  		Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object|false				Updated object
	 *
	 * @throws RestException 400	A protected or locked field was changed
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Keep the previous values so triggers on BILL_SUPPLIER_MODIFY can see what changed
		$this->invoice->oldcopy = dol_clone($this->invoice, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty

		// Fields that are computed, or changed by dedicated routes, with the property of the invoice that holds them.
		// They can be sent back unchanged (for example from the result of a GET), but not changed.
		$protectedfields = array(
			'ref' => 'ref', 'status' => 'status', 'statut' => 'status', 'fk_statut' => 'status', 'paid' => 'paid', 'paye' => 'paid',
			'total_ht' => 'total_ht', 'total_tva' => 'total_tva', 'total_localtax1' => 'total_localtax1', 'total_localtax2' => 'total_localtax2', 'total_ttc' => 'total_ttc',
			'multicurrency_total_ht' => 'multicurrency_total_ht', 'multicurrency_total_tva' => 'multicurrency_total_tva', 'multicurrency_total_ttc' => 'multicurrency_total_ttc',
			'multicurrency_total_localtax1' => 'multicurrency_total_localtax1', 'multicurrency_total_localtax2' => 'multicurrency_total_localtax2',
		);
		// Fields that can't be changed once the invoice is validated, as on the supplier invoice card (the date stays editable until the invoice is closed)
		$fieldslockedifnotdraft = array('socid' => 'socid', 'type' => 'type', 'fk_facture_source' => 'fk_facture_source');
		if ($this->invoice->status >= FactureFournisseur::STATUS_CLOSED) {
			$fieldslockedifnotdraft = array_merge($fieldslockedifnotdraft, array('date' => 'date', 'datef' => 'date'));
		}
		if ($this->invoice->status != FactureFournisseur::STATUS_DRAFT) {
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
			if ($field == 'socid' && (int) $value != $this->invoice->socid) {
				// Check access to the new thirdparty to avoid a cross-customer supplier invoice reassignment
				$new_socid = (int) $value;
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch($new_socid);
				if ($result < 1) {
					throw new RestException(404, 'Thirdparty with id='.$new_socid.' not found or not allowed');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', $new_socid)) {
					throw new RestException(403, 'Access to new thirdparty='.$new_socid.' is not allowed for login '.DolibarrApiAccess::$user->login);
				}
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->invoice->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->invoice);
				}
				continue;
			}

			$this->invoice->$field = $this->_checkValForAPI($field, $value, $this->invoice);
		}

		if ($this->invoice->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->invoice->errorsToString());
		}
	}

	/**
	 * Delete supplier invoice
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param int   $id Supplier invoice ID
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500	System error
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "supprimer")) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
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
				'message' => 'Supplier invoice deleted'
			)
		);
	}

	/**
	 * Validate an invoice
	 *
	 * @since	6.0.0	Initial implementation
	 *
	 * @param   int $id             Invoice ID
	 * @param   int $idwarehouse    Warehouse ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 *
	 * @url POST    {id}/validate
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 304
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 405
	 * @throws RestException 500	System error
	 */
	public function validate($id, $idwarehouse = 0, $notrigger = 0)
	{
		global $langs;

		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if ($this->invoice->status <= FactureFournisseur::STATUS_DRAFT
			&& !preg_match('/^'.preg_quote($langs->trans("CopyOf").' ', '/').'/', $this->invoice->ref_supplier)
			&& count($this->invoice->lines) <= 0) {
			$langs->load("errors");
			$errorMessage = $langs->trans("ErrorObjectMustHaveLinesToBeValidated", $this->invoice->ref);
			dol_syslog(__METHOD__.' '.$errorMessage, LOG_WARNING);
			throw new RestException(400, $errorMessage);
		}

		$result = $this->invoice->validate(DolibarrApiAccess::$user, '', $idwarehouse, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. The invoice is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating Invoice: ' . $this->invoice->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Invoice validated (Ref=' . $this->invoice->ref . ')'
			)
		);
	}

	/**
	 * Sets an invoice as draft
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param   int     $id             Id of supplier invoice
	 * @param   int     $idwarehouse    Warehouse ID used to reverse the stock movements. Mandatory when stock is changed on supplier invoice validation and the invoice has products
	 * @param   int     $notrigger      1=Does not execute triggers, 0= execute triggers
	 * @return  Object                  Object with cleaned properties
	 *
	 * @url POST    {id}/settodraft
	 *
	 * @throws RestException 304	Invoice already draft
	 * @throws RestException 400	Invoice not validated, with payments, exported to accounting, or warehouse missing
	 * @throws RestException 403
	 * @throws RestException 404	Invoice or warehouse not found
	 * @throws RestException 500 System error
	 */
	public function settodraft($id, $idwarehouse = -1, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}
		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		// Same checks as action confirm_edit of fourn/facture/card.php
		if ($this->invoice->status == FactureFournisseur::STATUS_DRAFT) {
			throw new RestException(304, 'Nothing done. The invoice is already draft');
		}
		if ($this->invoice->status != FactureFournisseur::STATUS_VALIDATED) {
			throw new RestException(400, 'Only a validated invoice can be set back to draft');
		}
		if (price2num($this->invoice->getSommePaiement(), 'MT') != 0) {
			throw new RestException(400, 'An invoice with payments can not be set back to draft');
		}
		if ($this->invoice->getVentilExportCompta()) {
			throw new RestException(400, 'An invoice with lines exported in accountancy can not be set back to draft');
		}

		if (isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SUPPLIER_BILL')) {
			$qualified_for_stock_change = $this->invoice->hasProductsOrServices(getDolGlobalString('STOCK_SUPPORTS_SERVICES') ? 1 : 2);
			if ($qualified_for_stock_change) {
				if ($idwarehouse <= 0) {
					throw new RestException(400, 'Warehouse ID is mandatory to reverse stock movements');
				}
				require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
				$warehouse = new Entrepot($this->db);
				if ($warehouse->fetch((int) $idwarehouse) <= 0) {
					throw new RestException(404, 'Warehouse not found');
				}
			}
		}

		$result = $this->invoice->setDraft(DolibarrApiAccess::$user, $idwarehouse, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Nothing done.');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error : ' . $this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Get list of payments of a given supplier invoice
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int   $id             Id of SupplierInvoice
	 *
	 * @url     GET {id}/payments
	 *
	 * @return array
	 * @phan-return array<array{amount:int|float,date:string,num:string,ref:string,ref_ext?:string,fk_bank_line?:int,type:string,typeline:'payment'|'discount'}>
	 * @phpstan-return array<array{amount:int|float,date:string,num:string,ref:string,ref_ext?:string,fk_bank_line?:int,type:string,typeline:'payment'|'discount'}>
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 405
	 */
	public function getPayments($id)
	{
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}

		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "lire")) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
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
	 * Add payment line to a specific supplier invoice with the remain to pay as amount.
	 *
	 * @since	11.0.0	Initial implementation
	 * @since	19.0.0	Added amount parameter
	 *
	 * @param int     $id                               Id of invoice
	 * @param int     $datepaye           {@from body}  Payment date        {@type timestamp}
	 * @param int     $payment_mode_id    {@from body}  Payment mode ID (look it up via REST GET to /setup/dictionary/payment_types) {@min 1}
	 * @param string  $closepaidinvoices  {@from body}  Close paid invoices {@choice yes,no}
	 * @param int     $accountid          {@from body}  Bank account ID (look it up via REST GET to /bankaccounts) {@min 1}
	 * @param string  $num_payment        {@from body}  Payment number (optional)
	 * @param string  $comment            {@from body}  Note (optional)
	 * @param string  $chqemetteur        {@from body}  Payment issuer (mandatory if payment_mode_id corresponds to 'CHQ'-payment type)
	 * @param string  $chqbank            {@from body}  Issuer bank name (optional)
	 * @param float   $amount			  {@from body}  Amount of payment if we don't want to use the remain to pay
	 *
	 * @url     POST {id}/payments
	 *
	 * @return int  Payment ID
	 *
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function addPayment($id, $datepaye, $payment_mode_id, $closepaidinvoices, $accountid, $num_payment = '', $comment = '', $chqemetteur = '', $chqbank = '', $amount = null)
	{
		if (empty($id)) {
			throw new RestException(400, 'Invoice ID is mandatory');
		}

		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Invoice not found');
		}

		if (isModEnabled("bank")) {
			if (empty($accountid)) {
				throw new RestException(400, 'Bank account ID is mandatory');
			}
		}

		if (empty($payment_mode_id)) {
			throw new RestException(400, 'Payment mode ID is mandatory');
		}

		if (null !== $amount && $amount > 0) {
			// We use the amount given in parameter
			$paymentamount = $amount;
		} else {
			// We calculate the remain to pay, and use it as amount
			$totalpaid = $this->invoice->getSommePaiement();
			$totaldeposits = $this->invoice->getSumDepositsUsed();
			$paymentamount = price2num($this->invoice->total_ttc - $totalpaid - $totaldeposits, 'MT');
		}

		$this->db->begin();

		$amounts = array();
		$multicurrency_amounts = array();

		$paymentamount = (float) price2num($paymentamount, 'MT');

		$amounts[$id] = $paymentamount;

		// Multicurrency
		// getWay() switches the payment to the invoice currency as soon as a multicurrency amount is set, so
		// this value must match the partial amount, not always the full invoice TTC. When a partial amount was
		// requested, convert it at the invoice rate (multicurrency_total_ttc / total_ttc); otherwise use the
		// full multicurrency TTC (full payment).
		if (null !== $amount && $amount > 0 && !empty($this->invoice->total_ttc)) {
			$newvalue = (float) price2num($paymentamount * $this->invoice->multicurrency_total_ttc / $this->invoice->total_ttc, 'MT');
		} else {
			$newvalue = (float) price2num($this->invoice->multicurrency_total_ttc, 'MT');
		}
		$multicurrency_amounts[$id] = $newvalue;

		// Creation of payment line
		$paiement = new PaiementFourn($this->db);
		$paiement->datepaye     = $datepaye;
		$paiement->amounts      = $amounts; // Array with all payments dispatching with invoice id
		$paiement->multicurrency_amounts = $multicurrency_amounts; // Array with all payments dispatching
		$paiement->paiementid = $payment_mode_id;
		$paiement->paiementcode = (string) dol_getIdFromCode($this->db, (string) $payment_mode_id, 'c_paiement', 'id', 'code', 1);
		$paiement->num_payment = $num_payment;
		$paiement->note_private = $comment;

		$paiement_id = $paiement->create(DolibarrApiAccess::$user, ($closepaidinvoices == 'yes' ? 1 : 0)); // This include closing invoices
		if ($paiement_id < 0) {
			$this->db->rollback();
			throw new RestException(400, 'Payment error : ' . $paiement->errorsToString());
		}

		if (isModEnabled("bank")) {
			$result = $paiement->addPaymentToBank(DolibarrApiAccess::$user, 'payment_supplier', '(SupplierInvoicePayment)', $accountid, $chqemetteur, $chqbank);
			if ($result < 0) {
				$this->db->rollback();
				throw new RestException(400, 'Add payment to bank error : ' . $paiement->errorsToString());
			}
		}

		$this->db->commit();

		return $paiement_id;
	}

	/**
	 * Sets a supplier invoice as paid
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param   int     $id             Supplier invoice ID
	 * @param   string  $close_code     Close code, only to close an invoice partially paid: 'discount_vat', 'badsupplier' or 'other'. Leave empty if the invoice has no remain to pay.
	 * @param   string  $close_note     Optional close note/comment
	 * @return  Object                  Object with cleaned properties
	 *
	 * @url POST {id}/settopaid
	 *
	 * @throws RestException 304 Invoice is already paid
	 * @throws RestException 400 Invoice is not validated, still has an amount to pay without close code, or close code is not allowed
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function settopaid($id, $close_code = '', $close_note = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $this->invoice->id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		// Same conditions as the buttons "Classify paid" and "Classify paid partially" of the supplier invoice card
		if ($this->invoice->paid == 1 || $this->invoice->status == FactureFournisseur::STATUS_CLOSED) {
			throw new RestException(304, 'Supplier invoice is already paid');
		}
		if ($this->invoice->status != FactureFournisseur::STATUS_VALIDATED) {
			throw new RestException(400, 'Supplier invoice must be validated to be classified as paid');
		}

		$totalpaid = $this->invoice->getSommePaiement();
		$totalcreditnotes = $this->invoice->getSumCreditNotesUsed();
		$totaldeposits = $this->invoice->getSumDepositsUsed();
		$resteapayer = (float) price2num($this->invoice->total_ttc - $totalpaid - $totalcreditnotes - $totaldeposits, 'MT');
		$canpaidevenifpartially = (getDolGlobalString('SUPPLIER_INVOICE_CAN_SET_PAID_EVEN_IF_PARTIALLY_PAID') && $this->invoice->total_ttc == $resteapayer);

		if (empty($close_code)) {
			if ($this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE) {
				$canbepaid = ($resteapayer >= 0);
			} elseif ($this->invoice->type == FactureFournisseur::TYPE_DEPOSIT) {
				$canbepaid = ($this->invoice->total_ttc > 0 && ($resteapayer == 0 || $canpaidevenifpartially));
			} else {
				$canbepaid = ($resteapayer <= 0 || $canpaidevenifpartially);
			}
			if (!$canbepaid) {
				throw new RestException(400, 'Supplier invoice still has an amount to pay. Give a close_code (discount_vat, badsupplier or other) to close it partially paid');
			}
		} else {
			$allowedclosecodes = array(FactureFournisseur::CLOSECODE_DISCOUNTVAT, FactureFournisseur::CLOSECODE_BADCREDIT, FactureFournisseur::CLOSECODE_OTHER);
			if (!in_array($close_code, $allowedclosecodes, true)) {
				throw new RestException(400, 'Bad value for close_code. Allowed values are: '.implode(', ', $allowedclosecodes));
			}
			if ($resteapayer <= 0 || $canpaidevenifpartially) {
				throw new RestException(400, 'A close_code can be given only for a supplier invoice partially paid');
			}
			if ($totalpaid <= 0 && $totalcreditnotes <= 0) {
				throw new RestException(400, 'Supplier invoice has no payment nor credit note. It can be abandoned instead of classified as paid');
			}
		}
		$close_note = sanitizeVal($close_note, 'restricthtml');

		$result = $this->invoice->setPaid(DolibarrApiAccess::$user, $close_code, $close_note);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. Maybe object is already paid or not payable.');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error: ' . $this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Sets a supplier invoice as unpaid
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param   int     $id             Supplier invoice ID
	 * @return  Object                  Object with cleaned properties
	 *
	 * @url POST {id}/settounpaid
	 *
	 * @throws RestException 304 Invoice is already validated and unpaid
	 * @throws RestException 400 Invoice is a draft, is replaced or closed as replaced, or its type can't be reopened
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 409 A credit (discount) was already created from this credit note or deposit
	 * @throws RestException 500 System error
	 */
	public function settounpaid($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $this->invoice->id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		// Same conditions as the button "Reopen" of the supplier invoice card
		if ($this->invoice->status == FactureFournisseur::STATUS_VALIDATED) {
			throw new RestException(304, 'Supplier invoice is already validated and unpaid');
		}
		if ($this->invoice->status != FactureFournisseur::STATUS_CLOSED && $this->invoice->status != FactureFournisseur::STATUS_ABANDONED) {
			throw new RestException(400, 'Supplier invoice must be paid or abandoned to be reopened');
		}
		$idreplacinginvoice = $this->invoice->getIdReplacingInvoice();
		if ($idreplacinginvoice < 0) {
			throw new RestException(500, 'Error: ' . $this->db->lasterror());
		}
		if ($this->invoice->close_code == 'replaced' || $idreplacinginvoice > 0) {
			throw new RestException(400, 'Supplier invoice is replaced by another invoice and cannot be reopened');
		}
		if ($this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE || $this->invoice->type == FactureFournisseur::TYPE_DEPOSIT) {
			$discountcheck = new DiscountAbsolute($this->db);
			$discountcheck->fetch(0, 0, $this->invoice->id);
			if (!empty($discountcheck->id)) {
				throw new RestException(409, 'A credit was already created from this supplier invoice');
			}
		} elseif ($this->invoice->type != FactureFournisseur::TYPE_STANDARD && $this->invoice->type != FactureFournisseur::TYPE_REPLACEMENT) {
			throw new RestException(400, 'Cannot reopen a supplier invoice of this type');
		}

		$result = $this->invoice->setUnpaid(DolibarrApiAccess::$user);
		if ($result == 0) {
			throw new RestException(304, 'Nothing done.');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error: ' . $this->invoice->errorsToString());
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Create a discount (credit available) from a supplier credit note, a supplier deposit or the excess paid on a supplier invoice
	 * A supplier credit note or invoice must be validated (not paid nor abandoned), a supplier deposit must not be draft
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param   int		$id				Supplier invoice ID
	 * @return	Object					Object with cleaned properties
	 *
	 * @url POST    {id}/markAsCreditAvailable
	 *
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500 System error
	 */
	public function markAsCreditAvailable($id)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $this->invoice->id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check if there is already a discount (protection to avoid duplicate creation)
		$discountcheck = new DiscountAbsolute($this->db);
		$discountcheck->fetch(0, 0, $this->invoice->id);
		if (!empty($discountcheck->id)) {
			throw new RestException(409, 'A credit already exists for this supplier invoice');
		}

		// Same conditions as the button "Convert into credit" of the supplier invoice card
		$remaintopay = (float) $this->invoice->getRemainToPay(0);
		if ($this->invoice->status == FactureFournisseur::STATUS_DRAFT) {
			throw new RestException(400, 'Supplier invoice must be validated');
		}
		// A standard invoice or a credit note must be validated (not abandoned nor closed), a deposit only needs to be not draft
		if (($this->invoice->type == FactureFournisseur::TYPE_STANDARD || $this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE) && $this->invoice->status != FactureFournisseur::STATUS_VALIDATED) {
			throw new RestException(400, 'Supplier invoice must be validated and not paid or abandoned');
		}
		if ($this->invoice->type == FactureFournisseur::TYPE_STANDARD) {
			if (!empty($this->invoice->paid) || $remaintopay >= 0) {
				throw new RestException(400, 'No excess paid on this supplier invoice');
			}
			$discountdesc = '(EXCESS PAID)';
		} elseif ($this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE) {
			if (!empty($this->invoice->paid)) {
				throw new RestException(400, 'Supplier credit note is already refunded or converted');
			}
			if (!getDolGlobalString('SUPPLIER_INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED') && $this->invoice->getSommePaiement() != 0) {
				throw new RestException(400, 'Supplier credit note is partially refunded');
			}
			$discountdesc = '(CREDIT_NOTE)';
		} elseif ($this->invoice->type == FactureFournisseur::TYPE_DEPOSIT) {
			$discountdesc = '(DEPOSIT)';
		} else {
			throw new RestException(400, 'Cannot convert into credit a supplier invoice of this type');
		}

		$this->db->begin();

		$discount = new DiscountAbsolute($this->db);
		$discount->description = $discountdesc;
		$discount->discount_type = 1; // Supplier discount
		$discount->fk_soc = $this->invoice->socid;
		$discount->socid = $this->invoice->socid;
		$discount->fk_invoice_supplier_source = $this->invoice->id;
		$discount->multicurrency_code = $this->invoice->multicurrency_code;
		$discount->multicurrency_tx = $this->invoice->multicurrency_tx;

		$error = 0;

		if ($this->invoice->type == FactureFournisseur::TYPE_STANDARD) {
			// Excess paid: one credit with tax included and no VAT
			$discount->amount_ht = $discount->amount_ttc = -$remaintopay;
			$discount->amount_tva = 0;
			$discount->tva_tx = 0;
			$discount->vat_src_code = '';
			$discount->multicurrency_total_ht = $discount->multicurrency_total_ttc = (float) price2num((float) $discount->amount_ttc * (float) $this->invoice->multicurrency_tx, 'MT');
			$discount->multicurrency_total_tva = 0;
			$discount->multicurrency_amount_ht = $discount->multicurrency_amount_ttc = $discount->multicurrency_total_ttc;
			$discount->multicurrency_amount_tva = 0;

			if ($discount->create(DolibarrApiAccess::$user) < 0) {
				$error++;
			}
		} else {
			// One credit per VAT rate
			$amounts = array();
			foreach ($this->invoice->lines as $line) {
				if ($line->product_type < 9 && $line->total_ht != 0) {
					$keyforvatrate = $line->tva_tx.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : '');
					if (!array_key_exists($keyforvatrate, $amounts)) {
						$amounts[$keyforvatrate] = array('ht' => 0.0, 'tva' => 0.0, 'ttc' => 0.0, 'mht' => 0.0, 'mtva' => 0.0, 'mttc' => 0.0);
					}
					$amounts[$keyforvatrate]['ht'] += (float) $line->total_ht;
					$amounts[$keyforvatrate]['tva'] += (float) $line->total_tva;
					$amounts[$keyforvatrate]['ttc'] += (float) $line->total_ttc;
					$amounts[$keyforvatrate]['mht'] += (float) $line->multicurrency_total_ht;
					$amounts[$keyforvatrate]['mtva'] += (float) $line->multicurrency_total_tva;
					$amounts[$keyforvatrate]['mttc'] += (float) $line->multicurrency_total_ttc;
				}
			}

			// If some payments were already done on the credit note, the credit is reduced with the same prorata
			if (getDolGlobalString('SUPPLIER_INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED') && $this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE) {
				$alreadypaid = $this->invoice->getSommePaiement();
				if ($alreadypaid && abs($alreadypaid) < abs($this->invoice->total_ttc)) {
					$ratio = abs(($this->invoice->total_ttc - $alreadypaid) / $this->invoice->total_ttc);
					foreach ($amounts as $keyforvatrate => $vals) {
						foreach ($vals as $k => $val) {
							$amounts[$keyforvatrate][$k] = (float) price2num($val * $ratio, 'MU');
						}
					}
				}
			}

			foreach ($amounts as $keyforvatrate => $vals) {
				$discount->amount_ht = abs($vals['ht']);
				$discount->amount_tva = abs($vals['tva']);
				$discount->amount_ttc = abs($vals['ttc']);
				$discount->multicurrency_total_ht = $discount->multicurrency_amount_ht = abs($vals['mht']);
				$discount->multicurrency_total_tva = $discount->multicurrency_amount_tva = abs($vals['mtva']);
				$discount->multicurrency_total_ttc = $discount->multicurrency_amount_ttc = abs($vals['mttc']);

				$reg = array();
				$discount->vat_src_code = '';
				if (preg_match('/\((.*)\)/', (string) $keyforvatrate, $reg)) {
					$discount->vat_src_code = $reg[1];
				}
				$discount->tva_tx = abs((float) preg_replace('/\s*\(.*\)/', '', (string) $keyforvatrate));

				if ($discount->create(DolibarrApiAccess::$user) < 0) {
					$error++;
					break;
				}
			}
		}

		if ($error) {
			$this->db->rollback();
			throw new RestException(500, 'Discount creation error: '.$discount->errorsToString());
		}

		if ($this->invoice->type != FactureFournisseur::TYPE_DEPOSIT) {
			if ($this->invoice->setPaid(DolibarrApiAccess::$user) < 0) {
				$this->db->rollback();
				throw new RestException(500, 'Could not set paid: '.$this->invoice->errorsToString());
			}
		}

		$this->db->commit();

		$this->invoice->fetch($id);

		return $this->_cleanObjectDatas($this->invoice);
	}

	/**
	 * Use an available supplier credit (coming from a credit note, a deposit or an excess paid) to pay a supplier invoice
	 *
	 * Note that this consumes the credit. The invoice is set to paid when nothing remains to pay.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param int   $id            Id of supplier invoice
	 * @param int   $discountid    Id of the available supplier credit
	 * @return	int
	 *
	 * @url     POST {id}/usecreditnote/{discountid}
	 *
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500 System error
	 */
	public function useCreditNote($id, $discountid)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $this->invoice->id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$discount = new DiscountAbsolute($this->db);
		$result = $discount->fetch($discountid);
		if ($result <= 0 || empty($discount->discount_type)) {
			throw new RestException(404, 'Supplier credit not found');
		}
		if ($discount->fk_soc != $this->invoice->socid) {
			throw new RestException(400, 'Credit does not belong to the supplier of the invoice');
		}
		if (!empty($discount->fk_invoice_supplier) || !empty($discount->fk_invoice_supplier_line)) {
			throw new RestException(409, 'Credit already used');
		}
		if ($this->invoice->status != FactureFournisseur::STATUS_VALIDATED) {
			throw new RestException(400, 'Supplier invoice must be validated and unpaid');
		}
		if (price2num($discount->amount_ttc) > price2num($this->invoice->getRemainToPay(0))) {
			throw new RestException(400, 'Credit is larger than remain to pay, split it before');
		}

		$this->db->begin();

		$result = $discount->link_to_invoice(0, $this->invoice->id);
		if ($result < 0) {
			$this->db->rollback();
			throw new RestException(500, $discount->errorsToString());
		}

		if (price2num($this->invoice->getRemainToPay(0)) == 0) {
			if ($this->invoice->setPaid(DolibarrApiAccess::$user) < 0) {
				$this->db->rollback();
				throw new RestException(500, 'Could not set paid: '.$this->invoice->errorsToString());
			}
		}

		$this->db->commit();

		return $result;
	}

	/**
	 * Get lines of a supplier invoice
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier invoice
	 *
	 * @url	GET {id}/lines
	 *
	 * @return array
	 * @phan-return CommonInvoiceLine[]
	 * @phpstan-return CommonInvoiceLine[]
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function getLines($id)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "lire")) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		$this->invoice->fetch_lines();
		$result = array();
		foreach ($this->invoice->lines as $line) {
			array_push($result, $this->_cleanObjectDatas($line));
		}
		return $result;
	}

	/**
	 * Add a line to given supplier invoice
	 *
	 * Note: socid = dolibarr_order_id, pu_ht = net price, remise = discount
	 *
	 * Example: {'socid': 1, 'qty': 1, 'pu_ht': 21.0, 'tva_tx': 25.0, 'fk_product': '1189', 'product_type': 0, 'remise_percent': 1.0, 'vat_src_code': None}
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier invoice to update
	 * @param array $request_data   supplier invoice line data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	POST {id}/lines
	 *
	 * @return int|bool
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		$request_data = (object) $request_data;

		$request_data->description = sanitizeVal($request_data->description, 'restricthtml');
		$request_data->ref_supplier = sanitizeVal($request_data->ref_supplier);

		$updateRes = $this->invoice->addline(
			$request_data->description,
			$request_data->pu_ht,
			$request_data->tva_tx,
			$request_data->localtax1_tx,
			$request_data->localtax2_tx,
			$request_data->qty,
			$request_data->fk_product,
			$request_data->remise_percent,
			$request_data->date_start,
			$request_data->date_end,
			$request_data->fk_code_ventilation,
			$request_data->info_bits,
			$request_data->price_base_type ? $request_data->price_base_type : 'HT',
			$request_data->product_type,
			// -1 is the "append at the end" value of addline(). An absent rang is null, which empty() turns into 0,
			// so without this every line added through the API is stored with rang 0 instead of being appended.
			$request_data->rang ?? -1,
			0,
			$request_data->array_options,
			$request_data->fk_unit,
			$request_data->origin_id,
			$request_data->multicurrency_subprice,
			$request_data->ref_supplier,
			$request_data->special_code
		);

		if ($updateRes < 0) {
			throw new RestException(400, 'Unable to insert the new line. Check your inputs. ' . $this->invoice->errorsToString());
		}

		return $updateRes;
	}

	/**
	 * Update a line to a given supplier invoice
	 *
	 * A field absent from the request keeps the value of the line. If tva_tx is absent, the VAT code of the line is kept.
	 * A tva_tx without code (e.g. '20' instead of '20 (CODE)') can be completed with a vat_src_code field.
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier invoice to update
	 * @param int   $lineid         Id of line to update
	 * @param array $request_data   InvoiceLine data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url	PUT {id}/lines/{lineid}
	 *
	 * @return object
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 405 Supplier invoice is not in draft status
	 * @throws RestException 304 Error
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		$invoiceline = new SupplierInvoiceLine($this->db);
		if ($invoiceline->fetch($lineid) <= 0) {
			throw new RestException(404, 'Supplier invoice line not found');
		}
		if ($invoiceline->fk_facture_fourn != $this->invoice->id) {
			throw new RestException(403, 'Line does not belong to this supplier invoice');
		}
		if ((int) $this->invoice->status !== FactureFournisseur::STATUS_DRAFT) {
			throw new RestException(405, 'Supplier invoice must be in draft status to update lines');
		}

		$request_data = (object) $request_data;

		if (isset($request_data->description)) {
			$request_data->description = sanitizeVal($request_data->description, 'restricthtml');
		}
		if (isset($request_data->ref_supplier)) {
			$request_data->ref_supplier = sanitizeVal($request_data->ref_supplier);
		}

		// Keep the VAT code: if tva_tx is absent, reuse the rate and code of the line; a vat_src_code field is appended to a tva_tx without code
		if (isset($request_data->tva_tx)) {
			$vatrate = (string) $request_data->tva_tx;
			$vat_src_code = isset($request_data->vat_src_code) ? sanitizeVal($request_data->vat_src_code, 'alphanohtml') : '';
		} else {
			$vatrate = (string) $invoiceline->tva_tx;
			$vat_src_code = isset($request_data->vat_src_code) ? sanitizeVal($request_data->vat_src_code, 'alphanohtml') : (string) $invoiceline->vat_src_code;
		}
		if ($vat_src_code !== '' && !preg_match('/\(.*\)/', $vatrate)) {
			$vatrate .= ' ('.$vat_src_code.')';
		}

		$array_options = array();
		if (isset($request_data->array_options) && is_array($request_data->array_options)) {
			foreach ($request_data->array_options as $index => $val) {
				$array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $invoiceline);
			}
		}

		// A field absent from the request keeps the value of the line
		$updateRes = $this->invoice->updateline(
			$lineid,
			$request_data->description ?? $invoiceline->description,
			$request_data->pu_ht ?? $invoiceline->subprice,
			$vatrate,
			$request_data->localtax1_tx ?? $invoiceline->localtax1_tx,
			$request_data->localtax2_tx ?? $invoiceline->localtax2_tx,
			$request_data->qty ?? $invoiceline->qty,
			$request_data->fk_product ?? 0,
			!empty($request_data->price_base_type) ? $request_data->price_base_type : 'HT',
			$request_data->info_bits ?? $invoiceline->info_bits,
			$request_data->product_type ?? $invoiceline->product_type,
			$request_data->remise_percent ?? $invoiceline->remise_percent,
			0,
			$request_data->date_start ?? $this->db->jdate($invoiceline->date_start),
			$request_data->date_end ?? $this->db->jdate($invoiceline->date_end),
			$array_options,
			$request_data->fk_unit ?? $invoiceline->fk_unit,
			$request_data->multicurrency_subprice ?? 0,
			$request_data->ref_supplier ?? $invoiceline->ref_supplier,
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
	 * Deletes a line of a given supplier invoice
	 *
	 * @since	12.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier invoice
	 * @param int   $lineid			Id of the line to delete
	 *
	 * @url     DELETE {id}/lines/{lineid}
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 400 Bad parameters
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 405 Supplier invoice is not in draft status
	 * @throws RestException 405 Error
	 */
	public function deleteLine($id, $lineid)
	{
		if (empty($lineid)) {
			throw new RestException(400, 'Line ID is mandatory');
		}

		if (!DolibarrApiAccess::$user->hasRight("fournisseur", "facture", "creer")) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->invoice->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		$invoiceline = new SupplierInvoiceLine($this->db);
		if ($invoiceline->fetch($lineid) <= 0) {
			throw new RestException(404, 'Supplier invoice line not found');
		}
		if ($invoiceline->fk_facture_fourn != $this->invoice->id) {
			throw new RestException(403, 'Line does not belong to this supplier invoice');
		}
		if ((int) $this->invoice->status !== FactureFournisseur::STATUS_DRAFT) {
			throw new RestException(405, 'Supplier invoice must be in draft status to delete lines');
		}

		$updateRes = $this->invoice->deleteLine($lineid);
		if ($updateRes > 0) {
			return array(
				'success' => array(
					'code' => 200,
					'message' => 'line '.$lineid.' deleted'
				)
			);
		} else {
			throw new RestException(405, $this->invoice->errorsToString());
		}
	}

	/**
	 * Add a discount line into a draft supplier invoice using an available supplier discount
	 *
	 * Note that this consumes the discount. A discount larger than the invoice must be split before, see POST thirdparties/{id}/splitdiscount/{discountid}.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param int   $id             Id of supplier invoice
	 * @param int   $discountid     Id of the available supplier discount
	 * @return int
	 *
	 * @url     POST {id}/usediscount/{discountid}
	 *
	 * @throws RestException 400
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 409
	 * @throws RestException 500 System error
	 */
	public function useDiscount($id, $discountid)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

		if (!DolibarrApiAccess::$user->hasRight('fournisseur', 'facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->invoice->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Supplier invoice not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fournisseur', $this->invoice->id, 'facture_fourn', 'facture')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Same conditions as the discount selector of the supplier invoice card
		if ($this->invoice->status != FactureFournisseur::STATUS_DRAFT) {
			throw new RestException(400, 'Supplier invoice must be a draft');
		}
		if ($this->invoice->type == FactureFournisseur::TYPE_CREDIT_NOTE || $this->invoice->type == FactureFournisseur::TYPE_DEPOSIT) {
			throw new RestException(400, 'A discount cannot be used on a supplier credit note or deposit');
		}

		$discount = new DiscountAbsolute($this->db);
		$result = $discount->fetch($discountid);
		if ($result <= 0 || empty($discount->discount_type)) {
			throw new RestException(404, 'Supplier discount not found');
		}
		if ($discount->fk_soc != $this->invoice->socid) {
			throw new RestException(400, 'Discount does not belong to the supplier of the invoice');
		}
		if (!empty($discount->fk_invoice_supplier) || !empty($discount->fk_invoice_supplier_line)) {
			throw new RestException(409, 'Discount already used');
		}
		if (price2num($discount->amount_ttc) > price2num($this->invoice->total_ttc)) {
			throw new RestException(400, 'Discount is larger than the invoice, split it before');
		}

		$result = $this->invoice->insert_discount($discount->id);
		if ($result < 0) {
			throw new RestException(500, $this->invoice->errorsToString());
		}

		return $result;
	}

	/**
	 * List supplier invoice templates. Use the template ID to get its lines.
	 *
	 * @param int $limit Maximum number of templates
	 * @param int $page  Page number, starting at zero
	 * @return array List of template summaries
	 * @phpstan-return array<int,stdClass>
	 * @url GET templates
	 * @throws RestException
	 */
	public function getTemplates($limit = 100, $page = 0)
	{
		global $conf;
		$user = DolibarrApiAccess::$user;
		if (!$user->hasRight('fournisseur', 'facture', 'lire')) {
			throw new RestException(403);
		}
		if ($limit < 1 || $page < 0) {
			throw new RestException(400, 'Invalid limit or page');
		}

		$sql = "SELECT t.rowid as id, t.titre as title, t.fk_soc as socid, t.ref_supplier, t.suspended, t.date_when, t.nb_gen_done, t.nb_gen_max";
		$sql .= " FROM ".$this->db->prefix()."facture_fourn_rec as t WHERE t.entity = ".((int) $conf->entity);
		if ($user->socid) {
			$sql .= " AND t.fk_soc = ".((int) $user->socid);
		} elseif (!$user->hasRight('societe', 'client', 'voir')) {
			$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', getDolGlobalInt('MAIN_SEE_SUBORDINATES') ? $user->getAllChildIds(1) : (int) $user->id);
		}
		$sql .= " ORDER BY t.rowid".$this->db->plimit($limit, $limit * $page);
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Unable to list supplier invoice templates');
		}
		$templates = array();
		while ($row = $this->db->fetch_object($resql)) {
			$row->date_when = $this->db->jdate($row->date_when);
			$templates[] = $row;
		}
		return $templates;
	}

	/**
	 * Load a template within the current entity, with the same access checks as its card.
	 *
	 * @param int $id Template ID
	 * @param bool $forUpdate Lock the template for editing within the caller's transaction
	 * @return FactureFournisseurRec
	 * @throws RestException
	 */
	private function loadTemplate($id, $forUpdate = false)
	{
		global $conf;
		$user = DolibarrApiAccess::$user;
		if (!$user->hasRight('fournisseur', 'facture', 'lire') || ($forUpdate && !$user->hasRight('fournisseur', 'facture', 'creer'))) {
			throw new RestException(403);
		}
		if ($forUpdate) {
			// Lock before reading the schedule or merging a partial line update.
			$sql = "SELECT rowid FROM ".$this->db->prefix()."facture_fourn_rec WHERE rowid = ".((int) $id)." AND entity = ".((int) $conf->entity)." FOR UPDATE";
			$resql = $this->db->query($sql);
			if (!$resql) {
				throw new RestException(500, 'Unable to lock supplier invoice template');
			}
			if (!$this->db->fetch_object($resql)) {
				throw new RestException(404, 'Supplier invoice template not found');
			}
		}
		$template = new FactureFournisseurRec($this->db);
		if ($id <= 0 || !DolibarrApi::_checkAccessToResource('fournisseur', $id, 'facture_fourn_rec', 'facture')
			|| $template->fetch($id) <= 0 || $template->entity != $conf->entity) {
			throw new RestException(404, 'Supplier invoice template not found');
		}
		return $template;
	}

	/**
	 * Get a supplier invoice template with its lines.
	 *
	 * @param int $id Template ID
	 * @return object
	 * @url GET templates/{id}
	 * @throws RestException
	 */
	public function getTemplate($id)
	{
		return $this->_cleanObjectDatas($this->loadTemplate($id));
	}

	/**
	 * Apply editable fields only. Generated counts and last execution are managed by the scheduler.
	 *
	 * @param FactureFournisseurRec $template Template
	 * @param array<string,mixed> $data Submitted fields
	 * @return void
	 * @throws RestException
	 */
	private function setTemplateFields($template, $data)
	{
		foreach ($data as $field => $value) {
			if (in_array($field, array('title', 'ref_supplier', 'label'), true) && is_string($value)) {
				$template->$field = trim(sanitizeVal($value, 'alphanohtml'));
			} elseif (in_array($field, array('frequency', 'date_when', 'nb_gen_max'), true) && is_int($value) && $value >= 0) {
				$template->$field = (int) $value;
			} elseif ($field === 'unit_frequency' && in_array($value, array('d', 'm', 'y'), true)) {
				$template->unit_frequency = $value;
			} elseif ($field === 'suspended' && in_array($value, array(0, 1), true)) {
				$template->suspended = $value;
			} else {
				throw new RestException(400, 'Invalid supplier invoice template field: '.$field);
			}
		}
		if (empty($data) || empty($template->title) || ($template->frequency > 0 && (empty($template->date_when) || empty($template->unit_frequency)))) {
			throw new RestException(400, 'A title is required and a recurring template needs a start date and frequency unit');
		}
		if (isset($data['ref_supplier']) && empty($template->ref_supplier)) {
			throw new RestException(400, 'Supplier reference cannot be blank');
		}
	}

	/**
	 * Create a template from an invoice (kept) or from a supplier and lines.
	 *
	 * @param array $request_data title, invoice_id or socid and lines, optional label, ref_supplier (defaults to title), frequency, unit_frequency (d/m/y), date_when (timestamp), nb_gen_max, suspended
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int Template ID
	 * @url POST templates
	 * @throws RestException
	 */
	public function postTemplate($request_data = null)
	{
		global $conf;
		$user = DolibarrApiAccess::$user;
		if (!$user->hasRight('fournisseur', 'facture', 'creer') || !$user->hasRight('fournisseur', 'facture', 'lire')) {
			throw new RestException(403);
		}
		$template = new FactureFournisseurRec($this->db);
		$template->unit_frequency = 'm';
		$sourceId = 0;
		$lines = array();
		if (isset($request_data['invoice_id'])) {
			$sourceId = is_int($request_data['invoice_id']) ? $request_data['invoice_id'] : 0;
			if ($sourceId <= 0 || !DolibarrApi::_checkAccessToResource('fournisseur', $sourceId, 'facture_fourn', 'facture')
				|| $this->invoice->fetch($sourceId) <= 0 || $this->invoice->entity != $conf->entity) {
				throw new RestException(404, 'Source supplier invoice not found');
			}
			if (empty($this->invoice->lines)) {
				throw new RestException(400, 'Source supplier invoice has no lines');
			}
			$template->socid = $this->invoice->socid;
			unset($request_data['invoice_id']);
		} else {
			$template->socid = is_int($request_data['socid'] ?? null) ? $request_data['socid'] : 0;
			$lines = $request_data['lines'] ?? array();
			if ($template->socid <= 0 || !is_array($lines) || empty($lines)) {
				throw new RestException(400, 'Provide invoice_id or a supplier and lines');
			}
			unset($request_data['socid'], $request_data['lines']);
		}
		if (!DolibarrApi::_checkAccessToResource('societe', $template->socid) || $template->fetch_thirdparty() <= 0 || empty($template->thirdparty->fournisseur)) {
			throw new RestException(404, 'Supplier not found');
		}
		$this->setTemplateFields($template, $request_data);
		// The scheduler appends a sequence number to this reference for each supplier.
		if (empty($template->ref_supplier)) {
			$template->ref_supplier = $template->title;
		}

		$this->db->begin();
		try {
			$id = $template->create($user, $sourceId);
			if ($id <= 0) {
				throw new RestException(500, 'Unable to create supplier invoice template');
			}
			foreach ($lines as $line) {
				$this->saveTemplateLine($template, $line);
			}
			$this->db->commit();
			return $id;
		} catch (Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
	}

	/**
	 * Update the title, label, supplier reference or schedule of a template.
	 *
	 * @param int $id Template ID
	 * @param array $request_data Fields to change (title, label, ref_supplier, frequency, unit_frequency, date_when, nb_gen_max, suspended)
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return object Updated template
	 * @url PUT templates/{id}
	 * @throws RestException
	 */
	public function putTemplate($id, $request_data = null)
	{
		$this->db->begin();
		try {
			$template = $this->loadTemplate($id, true);
			$this->setTemplateFields($template, $request_data ?? array());
			$template->libelle = $template->label;
			if ($template->update(DolibarrApiAccess::$user) <= 0) {
				throw new RestException(500, 'Unable to update supplier invoice template');
			}
			$updated = $this->getTemplate($id);
			$this->db->commit();
			return $updated;
		} catch (Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
	}

	/**
	 * Add a free line or merge a partial update with the stored template line.
	 *
	 * @param FactureFournisseurRec $template Template
	 * @param array<string,mixed> $data Line fields
	 * @param int $lineid Existing line ID, zero for a new line
	 * @return int Line ID
	 * @throws RestException
	 */
	private function saveTemplateLine($template, $data, $lineid = 0)
	{
		global $mysoc;
		if (!is_array($data) || empty($data)) {
			throw new RestException(400, 'Missing line data');
		}
		$line = new FactureFournisseurLigneRec($this->db);
		if ($lineid) {
			foreach ($template->lines as $existing) {
				if ($existing->id == $lineid) {
					$line = $existing;
					break;
				}
			}
			if (empty($line->id)) {
				throw new RestException(404, 'Line not found on this template');
			}
		} elseif (!isset($data['pu_ht'], $data['qty'], $data['tva_tx'])) {
			throw new RestException(400, 'A new line requires pu_ht, qty and tva_tx');
		}
		$oldVat = $line->tva_tx;
		foreach ($data as $field => $value) {
			if (in_array($field, array('description', 'label', 'ref_supplier'), true) && is_string($value)) {
				$line->$field = sanitizeVal($value, $field === 'description' ? 'restricthtml' : 'alphanohtml');
			} elseif (in_array($field, array('pu_ht', 'qty', 'remise_percent', 'tva_tx'), true) && is_numeric($value) && is_finite((float) $value)) {
				$line->$field = (float) price2num($value);
			} elseif (!$lineid && $field === 'product_type' && in_array($value, array(0, 1), true)) {
				$line->product_type = $value;
			} else {
				throw new RestException(400, 'Invalid template line field: '.$field);
			}
		}
		if ($line->qty <= 0 || $line->remise_percent < 0 || $line->remise_percent > 100 || $line->tva_tx < 0) {
			throw new RestException(400, 'Invalid quantity, discount or VAT rate');
		}
		if (empty($line->fk_product) && trim((string) $line->description) === '') {
			throw new RestException(400, 'A free line requires a description');
		}
		if (empty($template->thirdparty->id) && $template->fetch_thirdparty() <= 0) {
			throw new RestException(404, 'Supplier not found');
		}
		if (!empty($line->fk_product) && (isset($data['pu_ht']) || isset($data['remise_percent']))
			&& (!getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') || !DolibarrApiAccess::$user->hasRight('produit', 'ignore_price_min_advance'))) {
			$product = new Product($this->db);
			if ($product->fetch($line->fk_product) <= 0) {
				throw new RestException(404, 'Product not found');
			}
			$minimum = $product->price_min;
			if (getDolGlobalInt('PRODUIT_MULTIPRICES') && !empty($template->thirdparty->price_level)) {
				$minimum = $product->multiprices_min[$template->thirdparty->price_level];
			}
			if ($minimum && $line->pu_ht * (1 - $line->remise_percent / 100) < $minimum) {
				throw new RestException(400, 'Price below product minimum');
			}
		}
		if (!$lineid || $oldVat != $line->tva_tx) {
			$npr = (int) $line->info_bits & 1;
			$line->localtax1_tx = get_localtax($line->tva_tx, 1, $mysoc, $template->thirdparty, $npr);
			$line->localtax2_tx = get_localtax($line->tva_tx, 2, $mysoc, $template->thirdparty, $npr);
		}
		if ($lineid) {
			$vat = $line->tva_tx;
			if ($oldVat == $line->tva_tx && !empty($line->vat_src_code)) {
				$vat .= ' ('.$line->vat_src_code.')';
			}
			$result = $template->updateline(
				$lineid, (int) $line->fk_product, (string) $line->ref_supplier, (string) $line->label, (string) $line->description,
				(float) $line->pu_ht, (float) $line->qty, (float) $line->remise_percent, $vat, $line->localtax1_tx, $line->localtax2_tx,
				'HT', $line->product_type, $line->date_start, $line->date_end, $line->info_bits, $line->special_code, $line->rang, $line->fk_unit,
				isset($data['pu_ht']) ? 0 : $line->multicurrency_subprice
			);
		} else {
			$result = $template->addline(
				0, (string) $line->ref_supplier, (string) $line->label, (string) $line->description, (float) $line->pu_ht, 0,
				(float) $line->qty, (float) $line->remise_percent, (string) $line->tva_tx, $line->localtax1_tx, $line->localtax2_tx, 'HT', (int) $line->product_type
			);
		}
		if ($result <= 0) {
			throw new RestException(500, 'Unable to save supplier invoice template line');
		}
		return $lineid ?: $result;
	}

	/**
	 * Read and write the line in one transaction so concurrent edits retain omitted fields.
	 *
	 * @param int $id Template ID
	 * @param int $lineid Template line ID, zero for a new line
	 * @param array<string,mixed> $data Line fields
	 * @return int Line ID
	 * @throws RestException
	 */
	private function editTemplateLine($id, $lineid, $data)
	{
		$this->db->begin();
		try {
			$template = $this->loadTemplate($id, true);
			$result = $this->saveTemplateLine($template, $data, $lineid);
			$this->db->commit();
			return $result;
		} catch (Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
	}

	/**
	 * Add a free line to a supplier invoice template.
	 *
	 * @param int $id Template ID
	 * @param array $request_data description, pu_ht, qty, tva_tx and optional label, ref_supplier, remise_percent, product_type
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int New line ID
	 * @url POST templates/{id}/lines
	 * @throws RestException
	 */
	public function postTemplateLine($id, $request_data = null)
	{
		return $this->editTemplateLine($id, 0, $request_data ?? array());
	}

	/**
	 * Update a line without changing previously generated supplier invoices.
	 *
	 * @param int $id Template ID
	 * @param int $lineid Template line ID
	 * @param array $request_data Fields to change (pu_ht, qty, tva_tx, description, label, ref_supplier, remise_percent)
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int Updated line ID
	 * @url PUT templates/{id}/lines/{lineid}
	 * @throws RestException
	 */
	public function putTemplateLine($id, $lineid, $request_data = null)
	{
		if ($lineid <= 0) {
			throw new RestException(400, 'Invalid template line ID');
		}
		return $this->editTemplateLine($id, $lineid, $request_data ?? array());
	}

	/**
	 * Run the scheduled generation for one due supplier invoice template.
	 *
	 * @param int $id Template ID
	 * @return object Template with updated generation count and next date
	 * @url POST templates/{id}/generate
	 * @throws RestException
	 */
	public function generateFromTemplate($id)
	{
		// FactureFournisseur::create() also accepts form overrides on the invoice card.
		foreach (array('projectid', 'note_public', 'note_private', 'model', 'cond_reglement_id', 'mode_reglement_id', 'fk_account') as $field) {
			if (GETPOSTISSET($field)) {
				throw new RestException(400, 'Generation uses the saved template fields');
			}
		}
		$this->db->begin();
		try {
			$template = $this->loadTemplate($id, true);
			if ($template->auto_validate && getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('fournisseur', 'supplier_invoice_advance', 'validate')) {
				throw new RestException(403);
			}
			if ($template->createRecurringInvoices($template->id) != 0) {
				throw new RestException(500, 'Unable to generate supplier invoice');
			}
			$updated = $this->getTemplate($template->id);
			if ($updated->nb_gen_done <= $template->nb_gen_done) {
				throw new RestException(409, 'No invoice is due for this template');
			}
			$this->db->commit();
			return $updated;
		} catch (Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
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
		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);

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
		foreach (SupplierInvoices::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$invoice[$field] = $data[$field];
		}
		return $invoice;
	}
}
