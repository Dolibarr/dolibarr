<?php
/* Copyright (C) 2016	    Xebax Christy	        <xebax@wanadoo.fr>
 * Copyright (C) 2017	    Regis Houssin	        <regis.houssin@inodbox.com>
 * Copyright (C) 2020	    Thibault FOUCART        <support@ptibogxiv.net>
 * Copyright (C) 2020-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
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

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
require_once DOL_DOCUMENT_ROOT.'/adherents/class/subscription.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent_type.class.php';
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherentstats.class.php';


/**
 * API class for members
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Members extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'morphy',
		'typeid'
	);

	/**
	 * @var AdherentStats
	 */
	public $memberstats;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->memberstats = new AdherentStats($this->db, DolibarrApiAccess::$user->socid, DolibarrApiAccess::$user->id);
	}

	/**
	 * Get properties of a member object
	 *
	 * Return an array with member information
	 *
	 * @param   int     $id				ID of member (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$member = new Adherent($this->db);
		if ($id == 0) {
			$result = $member->initAsSpecimen();
		} else {
			$result = $member->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id) && $id > 0) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($member);
	}

	/**
	 * Get properties of a member object by linked thirdparty
	 *
	 * Return an array with member information
	 *
	 * @param     int     $thirdparty	ID of third party
	 *
	 * @return Object					Data without useless information
	 *
	 * @url GET thirdparty/{thirdparty}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 */
	public function getByThirdparty($thirdparty)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$member = new Adherent($this->db);
		$result = $member->fetch(0, '', $thirdparty);
		if (!$result) {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($member);
	}

	/**
	 * Get properties of a member object by linked thirdparty account
	 *
	 * @param string $site Site key
	 * @param string $key_account Key of account
	 *
	 * @return array|mixed
	 * @throws RestException 401 Unauthorized: User does not have permission to read members
	 * @throws RestException 404 Not Found: Member not found or several thirdparties attached to the same account
	 *
	 * @url GET thirdparty/accounts/{site}/{key_account}
	 */
	public function getByThirdpartyAccounts($site, $key_account)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT rowid, fk_soc as socid, key_account, site, date_creation, tms FROM ".MAIN_DB_PREFIX."societe_account";
		$sql .= " WHERE site = '".$this->db->escape($site)."' AND key_account = '".$this->db->escape($key_account)."'";
		$sql .= " AND entity IN (".getEntity('adherent').")";

		$result = $this->db->query($sql);

		if ($result && $this->db->num_rows($result) > 1) {
			// Should not happen: several thirdparties attached to the same account (data anomaly)
			throw new RestException(404, 'This account is attached to several thirdparties');
		}

		// All other not-found cases return the same 404 message so the response does not disclose whether the thirdparty or account exists (enumeration oracle)
		if ($result && $this->db->num_rows($result) == 1) {
			$obj = $this->db->fetch_object($result);
			$thirdparty = new Societe($this->db);
			$result = $thirdparty->fetch($obj->socid);

			if ($result <= 0) {
				throw new RestException(404, "can't find member from the thirdparty");
			}

			$member = new Adherent($this->db);
			$result = $member->fetch(0, '', $thirdparty->id);
			if (!$result) {
				throw new RestException(404, "can't find member from the thirdparty");
			}
		} else {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($member);
	}

	/**
	 * Get properties of a member object by linked thirdparty email
	 *
	 * Return an array with member information
	 *
	 * @param  string $email            Email of third party
	 *
	 * @return Object					Data without useless information
	 *
	 * @url GET thirdparty/email/{email}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 */
	public function getByThirdpartyEmail($email)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		// All not-found cases return the same 404 message so the response does not disclose whether the thirdparty exists (enumeration oracle)
		$thirdparty = new Societe($this->db);
		$result = $thirdparty->fetch(0, '', '', '', '', '', '', '', '', '', $email);
		if (!$result) {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		$member = new Adherent($this->db);
		$result = $member->fetch(0, '', $thirdparty->id);
		if (!$result) {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($member);
	}

	/**
	 * Get properties of a member object by linked thirdparty barcode
	 *
	 * Return an array with member information
	 *
	 * @param  string $barcode			Barcode of third party
	 *
	 * @return Object					Data without useless information
	 *
	 * @url GET thirdparty/barcode/{barcode}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 */
	public function getByThirdpartyBarcode($barcode)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		// All not-found cases return the same 404 message so the response does not disclose whether the thirdparty exists (enumeration oracle)
		$thirdparty = new Societe($this->db);
		$result = $thirdparty->fetch(0, '', '', $barcode);
		if (!$result) {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		$member = new Adherent($this->db);
		$result = $member->fetch(0, '', $thirdparty->id);
		if (!$result) {
			throw new RestException(404, "can't find member from the thirdparty");
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($member);
	}

	/**
	 * List members
	 *
	 * Get a list of members
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string    $sortfield  		Sort field
	 * @param string    $sortorder  		Sort order
	 * @param int       $limit      		Limit for list
	 * @param int       $page       		Page number
	 * @param string    $typeid     		ID of the type of member
	 * @param int		$category   		Use this param to filter list by category
	 * @param string    $sqlfilters 		Other criteria to filter answers separated by a comma.
	 *                              		Example: "(t.ref:like:'SO-%') and ((t.date_creation:>:'20160101') or (t.nature:is:NULL))"
	 * @param string	$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool      $pagination_data    If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array    					Array of member objects
	 * @phan-return array<array<string,null|int|float|string>>|array{count:int}
	 * @phpstan-return array<array<string,null|int|float|string>>|array{count:int}
	 *
	 * @throws	RestException	400		Error on SQL filters
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		No Member found
	 * @throws	RestException	503		Error when retrieving Member list
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $typeid = '', $category = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		global $hookmanager;

		$obj_ret = array();

		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."adherent AS t LEFT JOIN ".MAIN_DB_PREFIX."adherent_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call
		if ($category > 0) {
			$sql .= ", ".MAIN_DB_PREFIX."categorie_member as c";
		}
		$sql .= ' WHERE t.entity IN ('.getEntity('adherent').')';
		if (!empty(DolibarrApiAccess::$user->socid)) {	// External user: only members of his own third party
			$sql .= ' AND t.fk_soc = '.((int) DolibarrApiAccess::$user->socid);
		}
		if (!empty($typeid)) {
			$sql .= ' AND t.fk_adherent_type='.((int) $typeid);
		}
		// Select members of given category
		if ($category > 0) {
			$sql .= " AND c.fk_categorie = ".((int) $category);
			$sql .= " AND c.fk_member = t.rowid";
		}
		// Add where from hooks
		$parameters = array('sqlfilters' => $sqlfilters, 'apiroute' => 'members', 'apimethod' => __METHOD__);
		$object = new Adherent($this->db);
		$action = 'list';
		$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		if ($reshook > 0) {
			$sql = $hookmanager->resPrint;
		} elseif ($reshook == 0) {
			$sql .= $hookmanager->resPrint;
		}
		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'adherent', 'ef' => 'adherent_extrafields'));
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
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$member = new Adherent($this->db);
				if ($member->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($member), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving member list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving member list');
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
	 * Create member object
	 *
	 * @param array	$request_data   Request data
	 * @phan-param ?array<string,string>	$request_data
	 * @phpstan-param ?array<string,string>	$request_data
	 * @return int  ID of member
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	500		Error when creating Member
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		// Handle socid specifically, because linking the new member to a third party
		// must be validated like on the member card: the third party must exist,
		// the user must have access to it, and the third party must not already
		// be linked to another member (a third party can only be linked to one member).
		// The link is applied with setThirdPartyId() after the member is created.
		$newthirdpartyid = null;
		if (is_array($request_data) && array_key_exists('socid', $request_data) && $request_data['socid'] !== null) {
			$value = $request_data['socid'];
			if (!is_numeric($value)) {
				throw new RestException(400, 'socid must be an integer (0 or the id of an existing third party)');
			}
			$newthirdpartyid = (int) $value;
			if ($newthirdpartyid < 0) {
				throw new RestException(400, 'socid must be 0 or greater than 0, you specified socid='.$newthirdpartyid);
			}
			if ($newthirdpartyid > 0) {
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch($newthirdpartyid);
				if (!$result) {
					throw new RestException(404, 'Thirdparty id='.$newthirdpartyid.' not found');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', $newthirdpartyid)) {
					throw new RestException(403, 'Access to thirdparty id='.$newthirdpartyid.' not allowed for login '.DolibarrApiAccess::$user->login);
				}
				// Check the third party is not already linked to another member
				$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."adherent";
				$sql .= " WHERE fk_soc = ".((int) $newthirdpartyid);
				$sql .= " AND entity IN (".getEntity('adherent').")";
				$resql = $this->db->query($sql);
				if (!$resql) {
					throw new RestException(500, 'Error when checking if the third party is already linked to a member: '.$this->db->lasterror());
				}
				$obj = $this->db->fetch_object($resql);
				if ($obj && $obj->rowid > 0) {
					// Show the name of the other member only if it can be fetched, the id must always be reported
					$othermember = new Adherent($this->db);
					global $langs;
					$othermembername = ($othermember->fetch($obj->rowid) > 0) ? $othermember->getFullName($langs).', ' : '';
					throw new RestException(400, 'Another member ('.$othermembername.'id='.$obj->rowid.') is already linked to thirdparty id='.$newthirdpartyid.' ('.$thirdparty->name.'). Remove this link first because a third party can only be linked to one single member.');
				}
			}
		}

		$member = new Adherent($this->db);
		foreach ($request_data as $field => $value) {
			if (in_array($field, array('pass', 'pass_crypted', 'pass_indatabase', 'pass_indatabase_crypted', 'pass_temp', 'api_key'))) {
				// This properties can't be set/modified with API
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs");
			}
			if (in_array($field, array('user_id')) && !DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
				// This properties can't be set/modified with API without permission user->user->creer
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs without permission user->user->create");
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$member->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'socid') {
				// The link to the third party is handled separately after the member creation,
				// with setThirdPartyId(), see the check done before the loop.
				continue;
			}

			if ($field == 'socid' && (int) $value > 0) {
				// The third party must exist and must be inside the scope allowed to the current user
				require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch((int) $value);
				if (!$result) {
					throw new RestException(404, 'Thirdparty id='.(int) $value.' not found');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', (int) $value)) {
					throw new RestException(403, 'Access to thirdparty id='.(int) $value.' not allowed for login '.DolibarrApiAccess::$user->login);
				}
			}

			$member->$field = $this->_checkValForAPI($field, $value, $member);
		}
		if ($member->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating member', array_merge(array($member->error), $member->errors));
		}
		if ($newthirdpartyid !== null) {
			// Set the link to the third party (socid=0 is accepted and does nothing more
			// than leaving the new member unlinked), done with setThirdPartyId() because
			// Adherent::create() does not remove the link of another member either.
			$result = $member->setThirdPartyId($newthirdpartyid);
			if ($result < 0) {
				throw new RestException(500, 'Error when setting the link to thirdparty id='.$newthirdpartyid.': '.$member->errorsToString());
			}
		}
		return $member->id;
	}

	/**
	 * Update member
	 *
	 * @param 	int   		$id             ID of member to update
	 * @param 	array 		$request_data   Datas
	 * @phan-param ?array<string,string>	$request_data
	 * @phpstan-param ?array<string,string>	$request_data
	 * @return 	Object						Updated object
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 * @throws	RestException	500		Error when resiliating, validating, excluding, updating a Member
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
			throw new RestException(403);
		}

		$member = new Adherent($this->db);
		$result = $member->fetch($id);
		if (!$result || empty($member->id)) {	// id 0 is the specimen
			throw new RestException(404, 'member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('member', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Handle socid specifically, because changing the link to a third party
		// must be validated like on the member card: the third party must exist,
		// the user must have access to it, and the third party must not already
		// be linked to another member (a third party can only be linked to one member).
		// Also note that the link is applied with setThirdPartyId() after the update,
		// because Adherent::update() never removes a link (setting socid to 0 is a no-op
		// in update()) and does not remove the link of another member either.
		$newthirdpartyid = null;
		if (is_array($request_data) && array_key_exists('socid', $request_data) && $request_data['socid'] !== null) {
			$value = $request_data['socid'];
			if (!is_numeric($value)) {
				throw new RestException(400, 'socid must be an integer (0 to remove the link to a third party, or the id of an existing third party)');
			}
			$newthirdpartyid = (int) $value;
			if ($newthirdpartyid < 0) {
				throw new RestException(400, 'socid must be 0 (remove the link to a third party) or greater than 0, you specified socid='.$newthirdpartyid);
			}
			if ($newthirdpartyid > 0 && $newthirdpartyid != $member->socid) {
				$thirdparty = new Societe($this->db);
				$result = $thirdparty->fetch($newthirdpartyid);
				if (!$result) {
					throw new RestException(404, 'Thirdparty id='.$newthirdpartyid.' not found');
				}
				if (!DolibarrApi::_checkAccessToResource('societe', $newthirdpartyid)) {
					throw new RestException(403, 'Access to thirdparty id='.$newthirdpartyid.' not allowed for login '.DolibarrApiAccess::$user->login);
				}
				// Check the third party is not already linked to another member
				$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."adherent";
				$sql .= " WHERE fk_soc = ".((int) $newthirdpartyid);
				$sql .= " AND entity IN (".getEntity('adherent').")";
				$sql .= " AND rowid != ".((int) $member->id);
				$resql = $this->db->query($sql);
				if (!$resql) {
					throw new RestException(500, 'Error when checking if the third party is already linked to a member: '.$this->db->lasterror());
				}
				$obj = $this->db->fetch_object($resql);
				if ($obj && $obj->rowid > 0) {
					// Show the name of the other member only if it can be fetched, the id must always be reported
					$othermember = new Adherent($this->db);
					global $langs;
					$othermembername = ($othermember->fetch($obj->rowid) > 0) ? $othermember->getFullName($langs).', ' : '';
					throw new RestException(400, 'Another member ('.$othermembername.'id='.$obj->rowid.') is already linked to thirdparty id='.$newthirdpartyid.' ('.$thirdparty->name.'). Remove this link first because a third party can only be linked to one single member.');
				}
			}
		}

		$sav_user_id = $member->user_id;

		foreach ($request_data as $field => $value) {
			if (in_array($field, array('pass', 'pass_crypted', 'pass_indatabase', 'pass_indatabase_crypted', 'pass_temp', 'api_key'))) {
				// This properties can't be set/modified with API
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs");
			}
			if (in_array($field, array('user_id')) && !DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
				// This properties can't be set/modified with API without permission user->user->creer
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs without the permission user->user->create");
			}
			if ($field == 'id') {
				continue;
			}
			if ($field == 'socid') {
				// The link to the third party is handled separately after the update,
				// with setThirdPartyId(), see the check done before the loop.
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$member->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$member->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $member);
				}
				continue;
			}
			// Process the status separately because it must be updated using
			// the validate(), resiliate() and exclude() methods of the class Adherent.
			if ($field == 'statut') {
				// Resiliating or excluding a member requires the permission to delete members, like on the member card
				if (in_array((string) $value, array('0', '-2'), true) && (string) $member->status !== (string) $value && !DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
					throw new RestException(403, 'Resiliating or excluding a member requires the permission to delete members');
				}
				if ($value == '0') {
					$result = $member->resiliate(DolibarrApiAccess::$user);
					if ($result < 0) {
						throw new RestException(500, 'Error when resiliating member: '.$member->errorsToString());
					}
				} elseif ($value == '1') {
					$result = $member->validate(DolibarrApiAccess::$user);
					if ($result < 0) {
						throw new RestException(500, 'Error when validating member: '.$member->errorsToString());
					}
				} elseif ($value == '-2') {
					$result = $member->exclude(DolibarrApiAccess::$user);
					if ($result < 0) {
						throw new RestException(500, 'Error when excluding member: '.$member->errorsToString());
					}
				}
			} else {
				if ($field == 'socid' && (int) $value > 0) {
					// The third party must exist and must be inside the scope allowed to the current user
					require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
					$thirdparty = new Societe($this->db);
					$result = $thirdparty->fetch((int) $value);
					if (!$result) {
						throw new RestException(404, 'Thirdparty id='.(int) $value.' not found');
					}
					if (!DolibarrApi::_checkAccessToResource('societe', (int) $value)) {
						throw new RestException(403, 'Access to thirdparty id='.(int) $value.' not allowed for login '.DolibarrApiAccess::$user->login);
					}
				}
				$member->$field = $this->_checkValForAPI($field, $value, $member);
			}
		}

		// If there is no error, update() returns the number of affected rows
		// so if the update is a no op, the return value is zero.
		$nosyncuser = 0;
		$nosyncpassword = 1;										// Disable password sync. Management of password must be done using the user API only.
		if ($member->update(DolibarrApiAccess::$user, 0, $nosyncuser, $nosyncpassword) >= 0) {
			if ($newthirdpartyid !== null) {
				// Set the link to the third party (or remove it with socid=0), done with setThirdPartyId()
				// because Adherent::update() never removes a link and does not remove
				// the link of another member either.
				$result = $member->setThirdPartyId($newthirdpartyid);
				if ($result < 0) {
					throw new RestException(500, 'Error when setting the link to thirdparty id='.$newthirdpartyid.': '.$member->errorsToString());
				}
			}
			return $this->get($id);
		} else {
			throw new RestException(500, 'Error when updating member: '.$member->errorsToString());
		}
	}

	/**
	 * Delete member
	 *
	 * @param int $id   member ID
	 * @return array
	 * @phan-return array<string,array{code:int,message:string}>
	 * @phpstan-return array<string,array{code:int,message:string}>
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 * @throws	RestException	500		Error when deleting a Member
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'supprimer')) {
			throw new RestException(403);
		}
		$member = new Adherent($this->db);
		$result = $member->fetch($id);
		if (!$result || empty($member->id)) {	// id 0 is the specimen
			throw new RestException(404, 'member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('member', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}


		$res = $member->delete(DolibarrApiAccess::$user);
		if ($res < 0) {
			throw new RestException(500, "Can't delete, error occurs");
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Member deleted'
			)
		);
	}

	/**
	 * Validate fields before creating an object
	 *
	 * @param ?array<string,null|int|float|string>	$data   Data to validate
	 * @return array<string,null|int|float|string>			Return array with validated mandatory fields and their value
	 * @phan-return array<string,?int|?float|?string>			Return array with validated mandatory fields and their value
	 *
	 * @throws RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$member = array();

		$mandatoryfields = array(
			'morphy',
			'typeid'
		);
		foreach ($mandatoryfields as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$member[$field] = $data[$field];
		}
		return $member;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Object  $object    	Object to clean
	 * @return  Object    			Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	public function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		// Remove the subscriptions because they are handled as a subresource.
		if ($object instanceof Adherent) {
			unset($object->subscriptions);
			unset($object->fk_incoterms);
			unset($object->label_incoterms);
			unset($object->location_incoterms);
			unset($object->fk_delivery_address);
			unset($object->shipping_method_id);

			unset($object->pass);
			unset($object->pass_crypted);

			unset($object->total_ht);
			unset($object->total_ttc);
			unset($object->total_tva);
			unset($object->total_localtax1);
			unset($object->total_localtax2);
		}

		if ($object instanceof AdherentType) {
			unset($object->linkedObjectsIds);
			unset($object->context);
			unset($object->canvas);
			unset($object->fk_project);
			unset($object->contact);
			unset($object->contact_id);
			unset($object->thirdparty);
			unset($object->user);
			unset($object->origin);
			unset($object->origin_id);
			unset($object->ref_ext);
			unset($object->country);
			unset($object->country_id);
			unset($object->country_code);
			unset($object->barcode_type);
			unset($object->barcode_type_code);
			unset($object->barcode_type_label);
			unset($object->barcode_type_coder);
			unset($object->mode_reglement_id);
			unset($object->cond_reglement_id);
			unset($object->cond_reglement);
			unset($object->fk_delivery_address);
			unset($object->shipping_method_id);
			unset($object->model_pdf);
			unset($object->fk_account);
			unset($object->note_public);
			unset($object->note_private);
			unset($object->fk_incoterms);
			unset($object->label_incoterms);
			unset($object->location_incoterms);
			unset($object->name);
			unset($object->lastname);
			unset($object->firstname);
			unset($object->civility_id);
			unset($object->total_ht);
			unset($object->total_tva);
			unset($object->total_localtax1);
			unset($object->total_localtax2);
			unset($object->total_ttc);
		}

		// Expose POST-friendly aliases on the Subscription GET response so the
		// payload returned by GET /members/{id}/subscriptions matches the field
		// names POST /members/{id}/subscriptions expects (see issue #38279).
		// $dateh / $datef stay in the response for backward compatibility with
		// existing consumers; date_start / date_end are the documented names
		// used by the rest of the codebase (e.g. tasks, expenses, holidays).
		if ($object instanceof Subscription) {
			$object->date_start = $object->dateh;
			$object->date_end = $object->datef;
		}

		return $object;
	}

	/**
	 * List subscriptions of a member
	 *
	 * Get a list of subscriptions
	 *
	 * @param int $id ID of member
	 * @return array Array of subscription objects
	 * @phan-return Object[]
	 * @phpstan-return Object[]
	 *
	 * @url GET {id}/subscriptions
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 */
	public function getSubscriptions($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'cotisation', 'lire')) {
			throw new RestException(403);
		}

		$member = new Adherent($this->db);
		$result = $member->fetch($id);
		if (!$result) {
			throw new RestException(404, 'member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$obj_ret = array();
		foreach ($member->subscriptions as $subscription) {
			$obj_ret[] = $this->_cleanObjectDatas($subscription);
		}
		return $obj_ret;
	}

	/**
	 * Add a subscription for a member
	 *
	 * @param int		$id             ID of member
	 * @param string	$start_date     Start date {@from body} {@type timestamp}
	 * @param string	$end_date       End date {@from body} {@type timestamp}
	 * @param float		$amount         Amount (may be 0) {@from body}
	 * @param string	$label			Label {@from body}
	 * @return int  ID of subscription
	 *
	 * @url POST {id}/subscriptions
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Member not found
	 * @throws	RestException	422		Malformed data
	 * @throws	RestException	500		server error
	 */
	public function createSubscription($id, $start_date, $end_date, $amount, $label = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'cotisation', 'creer')) {
			throw new RestException(403);
		}
		if (!is_numeric($start_date) || !is_numeric($end_date) || !is_numeric($amount)) {
			throw new RestException(422, 'Malformed data: subscription start or end date, or subscription amount, is not numeric');
		}
		if ($start_date > $end_date) {
			throw new RestException(422, 'Malformed data: subscription start is not larger than end date');
		}

		$member = new Adherent($this->db);
		$result = $member->fetch($id);
		if (!$result || empty($member->id)) {	// id 0 is the specimen
			throw new RestException(404, 'member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result =  $member->subscription((int) $start_date, (float) $amount, 0, '', $label, '', '', '', (int) $end_date);
		if ($result < 1) {
			throw new RestException(500, $member->errorsToString());
		} else {
			return $result;
		}
	}

	/**
	 * Get categories for a member
	 *
	 * @param int		$id         ID of member
	 * @param string		$sortfield	Sort field
	 * @param string		$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 *
	 * @return mixed
	 *
	 * @url GET {id}/categories
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Category not found
	 * @throws	RestException	503		Error when retrieving Category list
	 */
	public function getCategories($id, $sortfield = "s.rowid", $sortorder = 'ASC', $limit = 0, $page = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		$member = new Adherent($this->db);
		$result = $member->fetch($id);
		if (0 === $result) {
			throw new RestException(404, 'Member not found');
		}

		if (!DolibarrApi::_checkAccessToResource('adherent', $member->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$categories = new Categorie($this->db);

		$result = $categories->getListForItem($id, 'member', $sortfield, $sortorder, $limit, $page);

		if ($result < 0) {
			throw new RestException(503, 'Error when retrieve category list : '.$categories->errorsToString());
		}

		return $result;
	}




	/**
	 * Get properties of a member type object
	 *
	 * Return an array with member type information
	 *
	 * @param   int     $id				ID of member type (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 *
	 * @url GET /types/{id}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		No Member Type found
	 */
	public function getType($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$membertype = new AdherentType($this->db);
		if ($id == 0) {
			$result = $membertype->initAsSpecimen();
		} else {
			$result = $membertype->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'member type not found');
		}

		if (!DolibarrApi::_checkAccessToResource('member', $membertype->id, 'adherent_type')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return $this->_cleanObjectDatas($membertype);
	}

	/**
	 * List members types
	 *
	 * Get a list of members types
	 *
	 * @since 25.0.0 Parameter count
	 *
	 * @param string    $sortfield  		Sort field
	 * @param string    $sortorder  		Sort order
	 * @param int       $limit      		Limit for list
	 * @param int       $page       		Page number
	 * @param string    $sqlfilters 		Other criteria to filter answers separated by a comma. Syntax example "(t.libelle:like:'SO-%') and (t.subscription:=:'1')"
	 * @param string	$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool      $pagination_data    If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                		Array of member type objects
	 * @phan-return array<array<string,null|int|float|string>>|array{count:int}
	 * @phpstan-return array<array<string,null|int|float|string>>|array{count:int}
	 *
	 * @url GET /types/
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		No Member Type found
	 * @throws	RestException	503		Error when retrieving Member list
	 */
	public function indexType($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		$obj_ret = array();

		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."adherent_type AS t LEFT JOIN ".MAIN_DB_PREFIX."adherent_type_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('member_type').')';

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'adherent_type', 'ef' => 'adherent_type_extrafields'));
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
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$membertype = new AdherentType($this->db);
				if ($membertype->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($membertype), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving member type list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving member type list');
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
	 * Create member type object
	 *
	 * @param array $request_data   Request data
	 * @phan-param ?array<string,string>	$request_data
	 * @phpstan-param ?array<string,string>	$request_data
	 * @return int  ID of member type
	 *
	 * @url POST /types/
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	500		Error when creating Member Type
	 */
	public function postType($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'configurer')) {
			throw new RestException(403);
		}
		// Check mandatory fields
		$result = $this->_validateType($request_data);

		$membertype = new AdherentType($this->db);
		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$membertype->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$membertype->$field = $this->_checkValForAPI($field, $value, $membertype);
		}
		if ($membertype->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating member type', array_merge(array($membertype->error), $membertype->errors));
		}
		return $membertype->id;
	}

	/**
	 * Update member type
	 *
	 * @param 	int   		$id             ID of member type to update
	 * @param 	array 		$request_data   Datas
	 * @phan-param ?array<string,string>	$request_data
	 * @phpstan-param ?array<string,string>	$request_data
	 * @return 	Object						Updated object
	 *
	 * @url PUT /types/{id}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		No Member Type found
	 * @throws	RestException	500		Error when updating Member Type
	 */
	public function putType($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'configurer')) {
			throw new RestException(403);
		}

		$membertype = new AdherentType($this->db);
		$result = $membertype->fetch($id);
		if (!$result) {
			throw new RestException(404, 'member type not found');
		}

		if (!DolibarrApi::_checkAccessToResource('member', $membertype->id, 'adherent_type')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$membertype->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$membertype->array_options[$index] = $val;
				}
				continue;
			}
			// Process the status separately because it must be updated using
			// the validate(), resiliate() and exclude() methods of the class AdherentType.
			$membertype->$field = $this->_checkValForAPI($field, $value, $membertype);
		}

		// If there is no error, update() returns the number of affected rows
		// so if the update is a no op, the return value is zero.
		if ($membertype->update(DolibarrApiAccess::$user) >= 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, 'Error when updating member type: '.$membertype->errorsToString());
		}
	}

	/**
	 * Delete member type
	 *
	 * @param int $id   member type ID
	 * @return array
	 * @phan-return array<string,array{code:int,message:string}>
	 * @phpstan-return array<string,array{code:int,message:string}>
	 *
	 * @url DELETE /types/{id}
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		No Member Type found
	 * @throws	RestException	500		Error when deleting Member Type
	 */
	public function deleteType($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'configurer')) {
			throw new RestException(403);
		}
		$membertype = new AdherentType($this->db);
		$result = $membertype->fetch($id);
		if ($result < 1) {
			throw new RestException(404, 'member type not found');
		}

		if (!DolibarrApi::_checkAccessToResource('member', $membertype->id, 'adherent_type')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$res = $membertype->delete(DolibarrApiAccess::$user);
		if ($res < 0) {
			throw new RestException(500, "Can't delete, error occurs");
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Member type deleted'
			)
		);
	}

	/**
	 * Return an array with the number of members by month for a given year
	 *
	 * @param	int		$year       Year
	 * @param	int		$format		0=Label of abscissa is a translated text
	 *                              1=Label of abscissa is month number
	 *                              2=Label of abscissa is first letter of month
	 * @return array 			Array of statistics for last modified members
	 * @phan-return array<int<0,11>,array{0:int<1,12>,1:int}>	Array of nb each month
	 * @phpstan-return array<int<0,11>,array{0:int<1,12>,1:int}>	Array of nb each month
	 *
	 * @url GET stats/nbbymonth
	 * @throws	RestException	403		Access denied
	 */
	public function getNbByMonth($year, $format = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		return $this->memberstats->getNbByMonth($year, $format);
	}

	/**
	 * Return an array with the number of subscriptions by year
	 *
	 * @return array 			Array of statistics for last modified members
	 * @phan-return array<array{0:int,1:int}>		Array of nb each year
	 * @phpstan-return array<array{0:int,1:int}>	Array of nb each year
	 *
	 * @url GET stats/nbbyyear
	 * @throws	RestException	403		Access denied
	 */
	public function getNbByYear()
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		return $this->memberstats->getNbByYear();
	}

	/**
	 *  Return the number of subscriptions by month for a given year
	 *
	 * @param   int		$year       Year
	 * @param	int		$format		0=Label of abscissa is a translated text, 1=Label of abscissa is month number, 2=Label of abscissa is first letter of month
	 * @return array 				Array of statistics for last modified members
	 * @phan-return array<int<0,11>,array{0:int<1,12>,1:int|float}>		Array of values by month
	 * @phpstan-return array<int<0,11>,array{0:int<1,12>,1:int|float}>	Array of values by month
	 *
	 * @url GET stats/amountbymonth
	 * @throws	RestException	403		Access denied
	 */
	public function getAmountByMonth($year, $format = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		return $this->memberstats->getAmountByMonth($year, $format);
	}

	/**
	 *  Return the number, total amount and average amount of subscriptions by year
	 *
	 * @return array 				Array of statistics by year, most recent year first
	 * @phan-return array<array{year:string,nb:int,nb_diff?:float,total?:float,avg?:float,weighted?:float,total_diff?:float,avg_diff?:float,avg_weighted?:float}>
	 * @phpstan-return array<array{year:string,nb:int,nb_diff?:float,total?:float,avg?:float,weighted?:float,total_diff?:float,avg_diff?:float,avg_weighted?:float}>
	 *
	 * @url GET stats/amountbyyear
	 * @throws	RestException	403		Access denied
	 */
	public function getAmountByYear()
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		return $this->memberstats->getAllByYear();
	}

	/**
	 * Last Modified Members
	 *
	 * Get an array of statistics for last modified members
	 *
	 * @param int    $max  		Max numbers of members
	 * @return array 			Array of statistics for last modified members
	 * @phan-return array<int,array{id:int,ref:string,firstname:string,lastname:string,company:string,fk_soc:?int,datec:int|'',datem:int|'',status:int,date_end_subscription:int|'',photo:null|string,email:string,gender:string,morphy:string,typeid:int,need_subscription:0|1|null,subscription:'0'|'1'|null,label:string}>
	 * @phpstan-return array<int,array{id:int,ref:string,firstname:string,lastname:string,company:string,fk_soc:?int,datec:int|'',datem:int|'',status:int,date_end_subscription:int|'',photo:null|string,email:string,gender:string,morphy:string,typeid:int,need_subscription:0|1|null,subscription:'0'|'1'|null,label:string}>
	 *
	 * @url GET stats/lastmodifiedmembers
	 * @throws	RestException	403		Access denied
	 */
	public function getLastModifiedMembers($max)
	{
		if (!DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		}

		return $this->memberstats->getLastModifiedMembers($max);
	}

	/**
	 * Validate fields before creating an object
	 *
	 * @param ?array<string,null|int|float|string>	$data   Data to validate
	 * @return array<string,null|int|float|string>
	 *
	 * @throws RestException
	 */
	private function _validateType($data)
	{
		$membertype = array();

		$mandatoryfields = array('label');

		foreach ($mandatoryfields as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$membertype[$field] = $data[$field];
		}
		return $membertype;
	}
}
