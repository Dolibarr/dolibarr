<?php
/* Copyright (C) 2015		Jean-François Ferry		<jfefe@aternatik.fr>
 * Copyright (C) 2024-2025  Frédéric France			<frederic.france@free.fr>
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

dol_include_once('/compta/paiement/class/paiement.class.php');



/**
 * \file    compta/paiement/class/api_paiement.class.php
 * \ingroup paiement
 * \brief   File for API management of paiement.
 */

/**
 * API class for paiement
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Paiements extends DolibarrApi
{
	/**
	 * @var Paiement {@type Paiement}
	 */
	public $paiement;

	/**
	 * Constructor
	 *
	 * @url     GET /
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->paiement = new Paiement($this->db);
	}

	/* BEGIN MODULEBUILDER API PAIEMENT */

	/**
	 * Get properties of a paiement object
	 *
	 * Return paiement information, with amounts for visible invoices keyed by invoice ID.
	 *
	 * @param	int		$id				ID of paiement (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 * @phan-return	Paiement			Object with cleaned properties
	 * @phpstan-return	Paiement			Object with cleaned properties
	 *
	 * @phan-return  Paiement
	 *
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 503 System error
	 */
	public function get($id)
	{
		$apiUser = DolibarrApiAccess::$user;
		if (!$apiUser->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		if ($id < 0) {
			throw new RestException(404, 'Paiement not found');
		}

		if ($id == 0) {
			$result = $this->paiement->initAsSpecimen();
		} else {
			$result = $this->paiement->fetch($id);
			if ($result < 0) {
				throw new RestException(503, 'Error when retrieving payment');
			}
		}
		if (!$result) {
			throw new RestException(404, 'Paiement not found');
		}
		if ($id > 0 && !$this->_checkAccessToPaymentForExternalUser((int) $this->paiement->id)) {
			throw new RestException(403, 'Access to this payment not allowed for this user');
		}

		if ($id > 0) {
			$sql = 'SELECT pf.fk_facture, pf.amount, pf.multicurrency_amount';
			$sql .= ' FROM '.$this->db->prefix().'paiement_facture AS pf';
			$sql .= ' INNER JOIN '.$this->db->prefix().'facture AS f ON f.rowid = pf.fk_facture';
			$sql .= ' WHERE pf.fk_paiement = '.((int) $id);
			$sql .= ' AND f.entity IN ('.getEntity('invoice').')';
			if ($apiUser->socid > 0) {
				$sql .= ' AND f.fk_soc = '.((int) $apiUser->socid);
			} elseif (isModEnabled('societe') && !$apiUser->hasRight('societe', 'client', 'voir')) {
				// Use the same sales representative scope as checkUserAccessToObject() for invoice details.
				$salesRepresentativeIds = getDolGlobalInt('MAIN_SEE_SUBORDINATES') ? $apiUser->getAllChildIds(1) : array((int) $apiUser->id);
				$sql .= ' AND EXISTS (SELECT sc.fk_soc FROM '.$this->db->prefix().'societe_commerciaux AS sc';
				$sql .= ' WHERE sc.fk_soc = f.fk_soc AND sc.fk_user IN ('.$this->db->sanitize(implode(',', $salesRepresentativeIds)).'))';
			}
			$resql = $this->db->query($sql);
			if (!$resql) {
				throw new RestException(503, 'Error when retrieving payment amounts');
			}
			$this->paiement->amounts = array();
			$this->paiement->multicurrency_amounts = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$this->paiement->amounts[$obj->fk_facture] = $obj->amount;
				$this->paiement->multicurrency_amounts[$obj->fk_facture] = $obj->multicurrency_amount;
			}
			$this->db->free($resql);
		}

		return $this->_cleanObjectDatas($this->paiement);
	}


	/**
	 * List paiements
	 *
	 * Get a list of paiements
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
	 * @return  array                               Array of paiements objects
	 * @phan-return array<int,Paiement>|array{count:int}
	 * @phpstan-return array<int,Paiement>|array{count:int}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 503 System error
	 *
	*/
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $count = 0)
	{
		$obj_ret = array();
		$tmpobject = new Paiement($this->db);

		if (!DolibarrApiAccess::$user->hasRight('facture', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".$this->db->prefix().$tmpobject->table_element." AS t";
		$sql .= " WHERE 1 = 1";
		if ($tmpobject->ismultientitymanaged) {
			$sql .= ' AND t.entity IN ('.getEntity($tmpobject->element).')';
		}
		// Case of external user: restrict to payments linked only to invoices of the user's thirdparty
		$socid = (int) DolibarrApiAccess::$user->socid;
		if ($socid > 0) {
			$sql .= " AND EXISTS (SELECT pf.rowid FROM ".$this->db->prefix()."paiement_facture as pf, ".$this->db->prefix()."facture as f";
			$sql .= " WHERE pf.fk_paiement = t.rowid AND pf.fk_facture = f.rowid AND f.fk_soc = ".((int) $socid).")";
			$sql .= " AND NOT EXISTS (SELECT pf2.rowid FROM ".$this->db->prefix()."paiement_facture as pf2, ".$this->db->prefix()."facture as f2";
			$sql .= " WHERE pf2.fk_paiement = t.rowid AND pf2.fk_facture = f2.rowid AND f2.fk_soc <> ".((int) $socid).")";
		} elseif (isModEnabled('societe') && !DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir')) {
			// Case of internal user that is sales representative: restrict to payments linked only to invoices of his thirdparties
			$apiUser = DolibarrApiAccess::$user;
			$salesRepresentativeIds = getDolGlobalInt('MAIN_SEE_SUBORDINATES') ? $apiUser->getAllChildIds(1) : array((int) $apiUser->id);
			$sql .= " AND EXISTS (SELECT pf.rowid FROM ".$this->db->prefix()."paiement_facture as pf, ".$this->db->prefix()."facture as f";
			$sql .= " WHERE pf.fk_paiement = t.rowid AND pf.fk_facture = f.rowid";
			$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc";
			$sql .= " WHERE sc.fk_soc = f.fk_soc AND sc.fk_user IN (".$this->db->sanitize(implode(',', $salesRepresentativeIds)).")))";
			$sql .= " AND NOT EXISTS (SELECT pf2.rowid FROM ".$this->db->prefix()."paiement_facture as pf2, ".$this->db->prefix()."facture as f2";
			$sql .= " WHERE pf2.fk_paiement = t.rowid AND pf2.fk_facture = f2.rowid";
			$sql .= " AND NOT EXISTS (SELECT sc2.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc2";
			$sql .= " WHERE sc2.fk_soc = f2.fk_soc AND sc2.fk_user IN (".$this->db->sanitize(implode(',', $salesRepresentativeIds)).")))";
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
		$i = 0;
		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$tmp_object = new Paiement($this->db);
				if ($tmp_object->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($tmp_object), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieving Paiement list: '.$this->db->lasterror());
		}

		return $obj_ret;
	}


	/**
	 * Update paiement
	 *
	 * @param 	int   		$id             Id of paiement to update
	 * @param 	array 		$request_data   Data
	 * @phan-param ?array<string,mixed>	$request_data
	 * @phpstan-param ?array<string,mixed>	$request_data
	 * @return 	Object						Object after update
	 * @phan-return Paiement
	 * @phpstan-return Paiement
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 500 System error
	 *
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->paiement->fetch($id);
		if (!$result) {
			throw new RestException(404, 'paiement not found');
		}
		if (!$this->_checkAccessToPaymentForExternalUser((int) $this->paiement->id)) {
			throw new RestException(403, 'Access to this payment not allowed for this user');
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->paiement->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$this->paiement->$field = $this->_checkValForAPI($field, $value, $this->paiement);
		}

		// Clean data
		// $this->paiement->abc = sanitizeVal($this->paiement->abc, 'alphanohtml');

		if ($this->paiement->update(DolibarrApiAccess::$user, 0) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->paiement->errorsToString());
		}
	}

	/**
	 * Delete payment
	 *
	 * @param   int     $id   Paiement ID
	 * @return  array
	 * @phan-return array<string,array{code:int,message:string}>
	 * @phpstan-return array<string,array{code:int,message:string}>
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Nothing to do
	 * @throws RestException 500 System error
	 *
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('facture', 'paiement')) {
			throw new RestException(403);
		}

		$result = $this->paiement->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Paiement not found');
		}
		if (!$this->_checkAccessToPaymentForExternalUser((int) $this->paiement->id)) {
			throw new RestException(403, 'Access to this payment not allowed for this user');
		}

		$result = $this->paiement->delete(DolibarrApiAccess::$user);
		if ($result == 0) {
			throw new RestException(409, 'Error when deleting Paiement : '.$this->paiement->errorsToString());
		} elseif ($result < 0) {
			throw new RestException(500, 'Error when deleting Paiement : '.$this->paiement->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Paiement deleted'
			)
		);
	}


	/* END MODULEBUILDER API PAIEMENT */


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check that an external user can access a payment: all invoices of the payment must belong to the user's thirdparty
	 *
	 * @param	int		$paymentid		ID of payment
	 * @return	bool					True if access is allowed (always true for internal users)
	 */
	protected function _checkAccessToPaymentForExternalUser($paymentid)
	{
		// phpcs:enable
		$socid = (int) DolibarrApiAccess::$user->socid;
		if ($socid <= 0) {
			// Internal user without the permission to see all thirdparties: the payment
			// must be linked only to invoices of thirdparties the user is sales representative of
			$apiUser = DolibarrApiAccess::$user;
			if (isModEnabled('societe') && !$apiUser->hasRight('societe', 'client', 'voir')) {
				$salesRepresentativeIds = getDolGlobalInt('MAIN_SEE_SUBORDINATES') ? $apiUser->getAllChildIds(1) : array((int) $apiUser->id);
				$sql = "SELECT COUNT(*) as nb";
				$sql .= " FROM ".$this->db->prefix()."paiement_facture as pf, ".$this->db->prefix()."facture as f";
				$sql .= " WHERE pf.fk_facture = f.rowid AND pf.fk_paiement = ".((int) $paymentid);
				$sql .= " AND NOT EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc";
				$sql .= " WHERE sc.fk_soc = f.fk_soc AND sc.fk_user IN (".$this->db->sanitize(implode(',', $salesRepresentativeIds))."))";
				$resql = $this->db->query($sql);
				if (!$resql) {
					throw new RestException(503, 'Error when checking access to payment: '.$this->db->lasterror());
				}
				$obj = $this->db->fetch_object($resql);
				$this->db->free($resql);
				if ($obj && (int) $obj->nb > 0) {
					return false;
				}
			}
			return true;
		}

		$sql = "SELECT SUM(CASE WHEN f.fk_soc = ".((int) $socid)." THEN 1 ELSE 0 END) as nbok, SUM(CASE WHEN f.fk_soc = ".((int) $socid)." THEN 0 ELSE 1 END) as nbko";
		$sql .= " FROM ".$this->db->prefix()."paiement_facture as pf, ".$this->db->prefix()."facture as f";
		$sql .= " WHERE pf.fk_facture = f.rowid AND pf.fk_paiement = ".((int) $paymentid);

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, 'Error when checking access to payment: '.$this->db->lasterror());
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);

		return ($obj && (int) $obj->nbok > 0 && (int) $obj->nbko == 0);
	}



	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensitive object data fields
	 * @phpstan-template T
	 *
	 * @param   Object  $object     Object to clean
	 * @return  Object              Object with cleaned properties
	 *
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->rowid);
		unset($object->canvas);

		return $object;
	}
}
