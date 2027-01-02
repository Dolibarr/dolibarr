<?php
/* Copyright (C) 2015		Jean-François Ferry     	<jfefe@aternatik.fr>
 * Copyright (C) 2020-2025	Thibault FOUCART			<support@ptibogxiv.net>
 * Copyright (C) 2024-2025	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2025		William Mead				<william@m34d.com>
 * Copyright (C) 2025		Jean François Baillette		<jean-francois@swiiptel.net>
 * Copyright (C) 2026		Charlene Benke				<charlene@patas-monkey.com>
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

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/notify.class.php';


/**
 * API class for users
 *
 * @since	5.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Users extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'login',
	);

	/**
	 * @var User {@type User}
	 */
	public $useraccount;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;

		$this->db = $db;
		$this->useraccount = new User($this->db);
	}


	/**
	 * List users
	 *
	 * Get a list of Users
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param string	$sortfield	Sort field
	 * @param string	$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 * @param string	$user_ids   User ids filter field. Example: '1' or '1,2,3'          {@pattern /^[0-9,]*$/i}
	 * @param int       $category   Use this param to filter list by category
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    $properties	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param int		$count		Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array               Array of User objects
	 * @phan-return Object[]|array{count:int}
	 * @phpstan-return Object[]|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $user_ids = '0', $category = 0, $sqlfilters = '', $properties = '', $count = 0)
	{
		global $conf;

		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "You are not allowed to read list of users");
		}

		// List of properties we can't filter or sort on (to avoid guess by search binary attack)
		$forbiddenfilterfields = array(
			'pass',
			'pass_crypted',
			'pass_temp',
			'api_key',
			'openid'
		);
		// When the Salaries module is disabled, the salary fields are governed by the user module permissions
		$canreadsalary = (isModEnabled('salaries') && DolibarrApiAccess::$user->hasRight('salaries', 'read')) || (!isModEnabled('salaries') && (DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') || !empty(DolibarrApiAccess::$user->admin)));
		if (!$canreadsalary) {
			$forbiddenfilterfields[] = 'salary';
			$forbiddenfilterfields[] = 'salaryextra';
			$forbiddenfilterfields[] = 'thm';
			$forbiddenfilterfields[] = 'tjm';
		}
		// When the HRM module is disabled, the HR personal information fields are governed by the user module permissions
		$canreadhrpersonalinformation = (isModEnabled('hrm') && (DolibarrApiAccess::$user->hasRight('hrm', 'read_personal_information', 'read') || DolibarrApiAccess::$user->hasRight('hrm', 'write_personal_information', 'write'))) || (!isModEnabled('hrm') && (DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') || !empty(DolibarrApiAccess::$user->admin)));
		if (!$canreadhrpersonalinformation) {
			$forbiddenfilterfields[] = 'national_registration_number';
			$forbiddenfilterfields[] = 'birth';
			$forbiddenfilterfields[] = 'birth_place';
			$forbiddenfilterfields[] = 'personal_email';
			$forbiddenfilterfields[] = 'personal_mobile';
			$forbiddenfilterfields[] = 'iplastlogin';
			$forbiddenfilterfields[] = 'ippreviouslogin';
		}

		// Test that sort fields are not forbidden fields
		foreach (explode(',', (string) $sortfield) as $tmpsortfield) {
			$tmpsortfield = preg_replace('/^.*\./', '', preg_replace('/[^a-z0-9_\.]/i', '', $tmpsortfield));	// Remove prefix like t. or ef.
			if (in_array(dol_strtolower($tmpsortfield), $forbiddenfilterfields)) {
				throw new RestException(403, 'Sorting on field '.$tmpsortfield.' is not allowed');
			}
		}

		$obj_ret = array();

		// case of external user, $societe param is ignored and replaced by user's socid
		//$socid = DolibarrApiAccess::$user->socid ?: $societe;

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."user AS t LEFT JOIN ".MAIN_DB_PREFIX."user_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		if ($category > 0) {
			$sql .= ", ".$this->db->prefix()."categorie_user as c";
		}
		$sql .= ' WHERE t.entity IN ('.getEntity('user').')';
		if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE') && !(!empty(DolibarrApiAccess::$user->admin) && empty(DolibarrApiAccess::$user->entity) && $conf->entity == 1)) {
			// In transverse mode, all users are in entity 1, so filter on the membership to the current entity (same as User::fetchAll)
			$sql .= " AND (t.entity = 0 OR EXISTS (SELECT ug.rowid FROM ".MAIN_DB_PREFIX."usergroup_user as ug WHERE ug.fk_user = t.rowid AND ug.entity IN (".getEntity('usergroup').")))";
		}
		if ($user_ids) {
			$sql .= " AND t.rowid IN (".$this->db->sanitize($user_ids).")";
		}

		// Select products of given category
		if ($category > 0) {
			$sql .= " AND c.fk_categorie = ".((int) $category);
			$sql .= " AND c.fk_user = t.rowid";
		}

		// Add sql filters
		if ($sqlfilters) {
			// Use the same $forbiddenfilterfields as the sort check above (including salary and HR personal information fields)

			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage, 0, 0, 0, $forbiddenfilterfields);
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

		if ($result) {
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$user_static = new User($this->db);
				$resultfetch = $user_static->fetch($obj->rowid);
				if ($resultfetch > 0) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($user_static), $properties);
				} elseif ($resultfetch < 0) {
					throw new RestException(500, 'Error when fetching user id '.((int) $obj->rowid).': '.$user_static->errorsToString());
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve User list : '.$this->db->lasterror());
		}

		return $obj_ret;
	}

	/**
	 * Get a user
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id						ID of user (use 0 to get a specimen record)
	 * @param	int		$includepermissions		Set this to 1 to have the array of permissions loaded (not done by default for performance purpose)
	 * @param	int		$includegroups			Set this to 1 to have the list of groups of the user loaded into user_group_list (not done by default)
	 * @return	array|mixed						data without useless information
	 * @phan-return Object
	 * @phpstan-return Object
	 *
	 * @throws RestException 401 Insufficient rights
	 * @throws RestException 404 User or group not found
	 */
	public function get($id, $includepermissions = 0, $includegroups = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin) && DolibarrApiAccess::$user->id != $id) {
			throw new RestException(403, 'Not allowed');
		}

		if ($id == 0) {
			$result = $this->useraccount->initAsSpecimen();
		} else {
			$result = $this->useraccount->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		if ($id > 0 && !DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($includepermissions) {
			$this->useraccount->loadRights();
		}
		if ($includegroups) {
			$this->_loadUserGroupList();
		}

		return $this->_cleanObjectDatas($this->useraccount);
	}

	/**
	 * Get a user by login
	 *
	 * @since	13.0.0	Initial implementation
	 *
	 * @param	string	$login					Login of user
	 * @param	int		$includepermissions		Set this to 1 to have the array of permissions loaded (not done by default for performance purpose)
	 * @param	int		$includegroups			Set this to 1 to have the list of groups of the user loaded into user_group_list (not done by default)
	 * @return	array|mixed						Data without useless information
	 * @phan-return Object
	 * @phpstan-return Object
	 *
	 * @url GET login/{login}
	 *
	 * @throws RestException 400    Bad request
	 * @throws RestException 401	Insufficient rights
	 * @throws RestException 404	User or group not found
	 */
	public function getByLogin($login, $includepermissions = 0, $includegroups = 0)
	{
		if (empty($login)) {
			throw new RestException(400, 'Bad parameters');
		}

		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin) && DolibarrApiAccess::$user->login != $login) {
			throw new RestException(403, 'Not allowed');
		}

		$result = $this->useraccount->fetch(0, $login);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($includepermissions) {
			$this->useraccount->loadRights();
		}
		if ($includegroups) {
			$this->_loadUserGroupList();
		}

		return $this->_cleanObjectDatas($this->useraccount);
	}

	/**
	 * Get a user by email
	 *
	 * @since	13.0.0	Initial implementation
	 *
	 * @param	string	$email					Email of user
	 * @param	int		$includepermissions		Set this to 1 to have the array of permissions loaded (not done by default for performance purpose)
	 * @param	int		$includegroups			Set this to 1 to have the list of groups of the user loaded into user_group_list (not done by default)
	 * @return	array|mixed						Data without useless information
	 * @phan-return Object
	 * @phpstan-return Object
	 *
	 * @url GET email/{email}
	 *
	 * @throws RestException 400     Bad request
	 * @throws RestException 401     Insufficient rights
	 * @throws RestException 404     User or group not found
	 */
	public function getByEmail($email, $includepermissions = 0, $includegroups = 0)
	{
		if (empty($email)) {
			throw new RestException(400, 'Bad parameters');
		}

		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin) && DolibarrApiAccess::$user->email != $email) {
			throw new RestException(403, 'Not allowed');
		}

		$result = $this->useraccount->fetch(0, '', '', 0, -1, $email);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($includepermissions) {
			$this->useraccount->loadRights();
		}
		if ($includegroups) {
			$this->_loadUserGroupList();
		}

		return $this->_cleanObjectDatas($this->useraccount);
	}

	/**
	 * Get more properties of the current user (so user of API token).
	 *
	 * This route could also ave been named "/users/me".
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @url	GET /info
	 *
	 * @param	int			$includepermissions		Set this to 1 to have the array of permissions loaded (not done by default for performance purpose)
	 * @return  array|mixed							Data without useless information
	 *
	 * @throws RestException 401     Insufficient rights
	 * @throws RestException 404     User or group not found
	 */
	public function getInfo($includepermissions = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'self', 'creer') && !DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, 'Not allowed');
		}

		$apiUser = DolibarrApiAccess::$user;

		$result = $this->useraccount->fetch($apiUser->id);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed to current logged user');
		}

		if ($includepermissions) {
			$this->useraccount->loadRights();
		}

		$usergroup = new UserGroup($this->db);
		$userGroupList = $usergroup->listGroupsForUser($apiUser->id, false);
		if (!is_array($userGroupList)) {
			throw new RestException(404, 'User group not found');
		}

		$this->useraccount->user_group_list = $this->_cleanUserGroupListDatas($userGroupList);

		return $this->_cleanObjectDatas($this->useraccount);
	}

	/**
	 * Create a user
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param array $request_data New user data
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int
	 *
	 * @throws RestException 403 Not allowed
	 */
	public function post($request_data = null)
	{
		global $conf;

		// Check user authorization
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "User creation not allowed for login ".DolibarrApiAccess::$user->login);
		}
		$this->_checkManagedFromMasterEntity();

		$cansetentity = (!empty(DolibarrApiAccess::$user->admin) && empty(DolibarrApiAccess::$user->entity));

		if (!is_array($request_data)) {
			throw new RestException(400, "Request body is empty or invalid");
		}

		// check mandatory fields
		$this->_validate($request_data);
		/*if (!isset($request_data["password"]))
			throw new RestException(400, "password field missing");
		if (!isset($request_data["lastname"]))
			 throw new RestException(400, "lastname field missing");*/

		//assign field values
		foreach ($request_data as $field => $value) {
			if (in_array($field, array('pass_crypted', 'pass_indatabase', 'pass_indatabase_crypted', 'pass_temp', 'api_key', 'openid'))) {
				// This properties can't be set/modified with API
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs");
			}
			if ($field == 'pass') {
				if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'password')) {		// In creation, users is always a different user than the one who create it.
					throw new RestException(403, 'You are not allowed to modify/set password of other users');
				}
				if (!DolibarrApiAccess::$user->admin) {		// Only admin can set a password and knowing it. Others can reset with correct rights user->self->password but without knowing it.
					throw new RestException(403, 'As a non admin user, you are not allowed to set a password from this API. Use the /setPassword endpoint for this.');
				}
			}

			$canreadsalary = ((isModEnabled('salaries') && DolibarrApiAccess::$user->hasRight('salaries', 'read')) || !isModEnabled('salaries'));
			if (!$canreadsalary) {
				if (in_array($field, array('salary', 'salaryextra', 'thm', 'tjm'))) {
					// This properties can't be set/modified with API
					throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs with permission on salaries");
				}
			}

			// The national registration number is an HR personal information
			if ($field == 'national_registration_number' && !empty($value) && !(isModEnabled('hrm') && DolibarrApiAccess::$user->hasRight('hrm', 'write_personal_information', 'write'))) {
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs without permission to write HR personal information");
			}

			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->useraccount->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			// Same rule as the web form (user/card.php): only a superadmin (admin with no entity) can choose the entity.
			// Others can only send the entity the user would get by default (the current one).
			if ($field == 'entity') {
				if (!$cansetentity && (!is_numeric($value) || (int) $value != (int) $conf->entity)) {
					throw new RestException(403, 'Only a superadmin user can set the entity of a new user');
				}
				$this->useraccount->entity = (int) $value;
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->useraccount->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->useraccount);
				}
				continue;
			}

			if (DolibarrApiAccess::$user->admin) {	// If user for API is admin
				if ($field == 'admin' && $value != $this->useraccount->admin && empty($value)) {
					throw new RestException(403, 'Reseting the admin status of a user is not possible using the API');
				}
			} else {
				if ($field == 'admin' && $value != $this->useraccount->admin) {
					throw new RestException(403, 'Only an admin user can modify the admin status of another user');
				}
			}

			$this->useraccount->$field = $this->_checkValForAPI($field, $value, $this->useraccount);
		}

		// Creating a superadmin (admin with entity 0) is reserved to a superadmin
		if (empty($this->useraccount->entity) && !empty($this->useraccount->admin) && !$cansetentity) {
			throw new RestException(403, 'Only a superadmin user can create a superadmin user');
		}

		if ($this->useraccount->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating', array_merge(array($this->useraccount->error), $this->useraccount->errors));
		}
		return $this->useraccount->id;
	}


	/**
	 * Update a user
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int			$id					Id of account to update
	 * @param	array		$request_data		Datas
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return 	Object							Updated object
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 500 System error
	 */
	public function put($id, $request_data = null)
	{
		$isSelfUpdate = ((int) $id === (int) DolibarrApiAccess::$user->id);

		// Check user authorization
		if (
			!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')
			&& !DolibarrApiAccess::$user->hasRight('user', 'user', 'write')
			&& !(
				$isSelfUpdate
				&& (
					DolibarrApiAccess::$user->hasRight('user', 'self', 'creer')
					|| DolibarrApiAccess::$user->hasRight('user', 'self', 'write')
				)
			)
			&& empty(DolibarrApiAccess::$user->admin)
		) {
			throw new RestException(403, "User update not allowed");
		}
		if ($id != DolibarrApiAccess::$user->id) {
			$this->_checkManagedFromMasterEntity();
		}

		$result = $this->useraccount->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching user: '.$this->useraccount->errorsToString());
		}
		if ($result == 0) {
			throw new RestException(404, 'Account not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!is_array($request_data) || empty($request_data)) {
			throw new RestException(400, 'No data provided to update the user');
		}

		// A non-admin user cannot modify an admin user
		if (!empty($this->useraccount->admin) && empty(DolibarrApiAccess::$user->admin) && !$isSelfUpdate) {
			throw new RestException(403, 'Update of an admin user not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// The status change is stored here and applied only once all fields are validated
		$newstatus = null;

		// Fields a user can't change on their own account without permission to edit other users (as in htdocs/user/card.php)
		$canEditAllFields = (!empty(DolibarrApiAccess::$user->admin) || DolibarrApiAccess::$user->hasRight('user', 'user', 'creer') || DolibarrApiAccess::$user->hasRight('user', 'user', 'write'));
		$selfRestrictedFields = array('login', 'status', 'statut', 'socid', 'contact_id', 'fk_member', 'fk_user', 'fk_user_expense_validator', 'fk_user_holiday_validator', 'datestartvalidity', 'dateendvalidity', 'employee', 'salary', 'salaryextra', 'thm', 'tjm');

		$this->useraccount->oldcopy = clone $this->useraccount; // @phan-suppress-current-line PhanTypeMismatchProperty

		foreach ($request_data as $field => $value) {
			// Sending back an unchanged value is allowed
			if ($isSelfUpdate && !$canEditAllFields && in_array($field, $selfRestrictedFields, true)) {
				$currentvalue = (($field == 'statut') ? $this->useraccount->status : $this->useraccount->$field);
				if (!$this->isUnchangedValueForPut($value, $currentvalue)) {
					throw new RestException(403, 'The property '.$field." can't be modified on your own account without permission to edit users");
				}
			}

			if (in_array($field, array('pass_crypted', 'pass_indatabase', 'pass_indatabase_crypted', 'pass_temp', 'api_key', 'openid'))) {
				// This properties can't be set/modified with API
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs");
			}

			$canreadsalary = ((isModEnabled('salaries') && DolibarrApiAccess::$user->hasRight('salaries', 'read')) || !isModEnabled('salaries'));
			if (!$canreadsalary) {
				if (in_array($field, array('salary', 'salaryextra', 'thm', 'tjm'))) {
					// This properties can't be set/modified with API
					throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs with permission on salaries");
				}
			}

			// The national registration number is an HR personal information. We refuse only a change, so sending back unchanged value is ok.
			if ($field == 'national_registration_number' && (string) $value !== (string) $this->useraccount->national_registration_number && !(isModEnabled('hrm') && DolibarrApiAccess::$user->hasRight('hrm', 'write_personal_information', 'write'))) {
				throw new RestException(405, 'The property '.$field." can't be set/modified using the APIs without permission to write HR personal information");
			}

			if ($field == 'id') {
				continue;
			}
			if ($field == 'pass') {
				if ($this->useraccount->id != DolibarrApiAccess::$user->id && !DolibarrApiAccess::$user->hasRight('user', 'user', 'password')) {
					throw new RestException(403, 'You are not allowed to modify password of other users');
				}
				if ($this->useraccount->id == DolibarrApiAccess::$user->id && !DolibarrApiAccess::$user->hasRight('user', 'self', 'password')) {
					throw new RestException(403, 'You are not allowed to modify your own password');
				}
				if (!DolibarrApiAccess::$user->admin) {		// Only admin can set a password and knowing it. Others can reset with correct rights user->self->password but without knowing it.
					throw new RestException(403, 'As a non admin user, you are not allowed to set a password from this API. Use the /setPassword endpoint for this.');
				}
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->useraccount->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->useraccount->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->useraccount);
				}
				continue;
			}

			if (DolibarrApiAccess::$user->admin) {	// If user for API is admin
				if ($field == 'admin' && $value != $this->useraccount->admin && empty($value)) {
					throw new RestException(403, 'Reseting the admin status of a user is not possible using the API');
				}
			} else {
				if ($field == 'admin' && $value != $this->useraccount->admin) {
					throw new RestException(403, 'Only an admin user can modify the admin status of another user');
				}
			}
			if ($field == 'entity' && $value != $this->useraccount->entity) {
				throw new RestException(403, 'Changing entity of a user using the APIs is not possible');
			}

			// The status must be updated using setstatus() because it
			// is not handled by the update() method.
			if ($field == 'statut' || $field == 'status') {
				$newstatus = (int) $value;
			} else {
				$this->useraccount->$field = $this->_checkValForAPI($field, $value, $this->useraccount);
			}
		}

		// All fields are valid: save the status and the other fields in one transaction
		$this->db->begin();

		if ($newstatus !== null) {
			$result = $this->useraccount->setstatus($newstatus);
			if ($result < 0) {
				$this->db->rollback();
				throw new RestException(500, 'Error when updating status of user: '.$this->useraccount->errorsToString());
			}
		}

		// If there is no error, update() returns the number of affected
		// rows so if the update is a no op, the return value is zezo.
		if ($this->useraccount->update(DolibarrApiAccess::$user) >= 0) {
			$this->db->commit();
			return $this->get($id);
		} else {
			$this->db->rollback();
			// Do not return the raw error to the client, it can contain database internals
			dol_syslog('Error when updating user: '.$this->useraccount->error, LOG_ERR);
			throw new RestException(500, 'Error when updating user');
		}
	}

	/**
	 * Return true if a value sent to put() is the same as the current value of the property
	 *
	 * @param	mixed	$value			Value sent in the request
	 * @param	mixed	$currentvalue	Current value of the property
	 * @return	bool					True if unchanged
	 */
	private function isUnchangedValueForPut($value, $currentvalue)
	{
		// Empty values (null, '', 0) are equivalent, numbers are compared as numbers (ex: "10.00000000" and 10)
		if (empty($value) && empty($currentvalue)) {
			return true;
		}
		if (is_numeric($value) && is_numeric($currentvalue)) {
			return ((float) $value == (float) $currentvalue);
		}
		if (is_scalar($value) && is_scalar($currentvalue)) {
			return ((string) $value === (string) $currentvalue);
		}

		return false;
	}

	/**
	 * Update a user password
	 *
	 * @since	21.0.0	Initial implementation
	 *
	 * @param   int     $id        			User ID
	 * @param	bool	$send_password		Only if set to true, the new password will send to the user
	 * @return  int                			1 if password changed, 2 if password changed and sent
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 User not found
	 * @throws RestException 500 System error
	 *
	 * @url	GET {id}/setPassword
	 */
	public function setPassword($id, $send_password = false)
	{
		if (!getDolGlobalInt('API_ENABLE_LOGIN_API')) {
			throw new RestException(403, "Error: login and password reset APIs are disabled. You can get access token from the backoffice to get access permission but permission and password manipulation from APIs are forbidden.");
		}

		if (!getDolGlobalString('API_ALLOW_PASSWORD_RESET')) {
			throw new RestException(403, "Error: password reset APIs are disabled by default. To allow this, the option API_ALLOW_PASSWORD_RESET must be set.");
		}

		if ($id != DolibarrApiAccess::$user->id && !DolibarrApiAccess::$user->hasRight('user', 'user', 'password')) {
			throw new RestException(403, 'You are not allowed to modify password of other users');
		}
		if ($id == DolibarrApiAccess::$user->id && !DolibarrApiAccess::$user->hasRight('user', 'self', 'password')) {
			throw new RestException(403, 'You are not allowed to modify your own password');
		}
		if ($id != DolibarrApiAccess::$user->id) {
			$this->_checkManagedFromMasterEntity();
		}

		$result = $this->useraccount->fetch($id);
		if (!$result) {
			throw new RestException(404, 'User not found, no password changed');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// A non-admin user cannot modify the password of an admin user
		if (!empty($this->useraccount->admin) && empty(DolibarrApiAccess::$user->admin) && $id != DolibarrApiAccess::$user->id) {
			throw new RestException(403, 'Password change of an admin user not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$newpassword = $this->useraccount->setPassword($this->useraccount, '');	// This will generate a new password
		if (is_int($newpassword) && $newpassword < 0) {
			throw new RestException(500, 'ErrorFailedToSetNewPassword'.$this->useraccount->errorsToString());
		} else {
			// Success
			if ($send_password) {
				if ($this->useraccount->send_password($this->useraccount, $newpassword) > 0) {
					return 2;
				} else {
					throw new RestException(500, 'ErrorFailedSendingNewPassword - '.$this->useraccount->errorsToString());
				}
			} else {
				return 1;
			}
		}
	}

	/**
	 * List the groups of a user
	 *
	 * @since	10.0.0	Initial implementation
	 *
	 * @param int $id     Id of user
	 * @return array      Array of group objects
	 * @phan-return Object[]
	 * @phpstan-return Object[]
	 *
	 * @throws RestException 400 Bad request
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 *
	 * @url GET {id}/groups
	 */
	public function getGroups($id)
	{
		if ($id == 0) {
			throw new RestException(400, 'No user with id=0 can exist');
		}

		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403);
		}

		$user = new User($this->db);
		$result = $user->fetch($id);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}
		if (!DolibarrApi::_checkAccessToResource('user', $user->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$usergroup = new UserGroup($this->db);
		$groups = $usergroup->listGroupsForUser($id, false);
		$obj_ret = array();
		foreach ($groups as $group) {
			$obj_ret[] = $this->_cleanObjectDatas($group);
		}
		return $obj_ret;
	}


	/**
	 * Add a user to a group
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int     $id        User ID
	 * @param   int     $group     Group ID
	 * @param   int     $entity    Entity ID (valid only for superadmin in multicompany transverse mode)
	 * @return  int                1 if success
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 User not found
	 * @throws RestException 500 System error
	 *
	 * @url	GET {id}/setGroup/{group}
	 */
	public function setGroup($id, $group, $entity = 1)
	{
		global $conf;

		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, 'setGroup on users not allowed for login '.DolibarrApiAccess::$user->login);
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'write') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "Usergroup set not allowed for login ".DolibarrApiAccess::$user->login);
		}

		$result = $this->useraccount->fetch($id);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check the group exists, like the web page user/card.php does
		$usergroup = new UserGroup($this->db);
		if (!(int) $group || $usergroup->fetch((int) $group) <= 0) {
			throw new RestException(404, 'Group not found');
		}

		if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE') && !empty(DolibarrApiAccess::$user->admin) && empty(DolibarrApiAccess::$user->entity)) {
			$entity = (!empty($entity) ? (int) $entity : $conf->entity);
		} elseif (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
			// In transverse mode, all users are in entity 1, so we must use the current entity
			// to avoid creating a membership into another entity than the one the API is called into.
			$entity = $conf->entity;
		} else {
			// When using API, action is done on entity of logged user because a user of entity X with permission to create user should not be able to
			// hack the security by giving himself permissions on another entity.
			$entity = (((int) DolibarrApiAccess::$user->entity) > 0 ? (int) DolibarrApiAccess::$user->entity : $conf->entity);
		}

		$result = $this->useraccount->setInGroup($group, $entity);
		if (!($result > 0)) {
			throw new RestException(500, $this->useraccount->errorsToString());
		}

		return 1;
	}

	/**
	 * Create user group
	 *
	 * @param array $request_data New user group data
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int
	 *
	 * @url	POST /groups
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Not allowed
	 * @throws RestException 500 Server Error
	 */
	public function postGroups($request_data = null)
	{
		// Check user authorization
		if (!DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'write') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "Usergroup creation not allowed for login ".DolibarrApiAccess::$user->login);
		}
		$this->_checkManagedFromMasterEntity();
		$usergroup = new UserGroup($this->db);
		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$usergroup->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'id') {
				throw new RestException(400, 'Creating with id field is forbidden');
			}

			$usergroup->$field = $this->_checkValForAPI($field, $value, $usergroup);
		}

		if ($usergroup->create(1) < 0) {
			throw new RestException(500, 'Error creating', array_merge(array($usergroup->error), $usergroup->errors));
		}
		return $usergroup->id;
	}

	/**
	 * Update user group
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int			$group					Id of usergroup to update
	 * @param	array		$request_data		Datas
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return 	Object							Updated object
	 *
	 * @url	PUT /groups/{group}
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Not allowed
	 * @throws RestException 500 Server Error
	 */
	public function putGroups($group, $request_data = null)
	{
		// Check user authorization
		if (!DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'write') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "Usergroup update not allowed");
		}
		$this->_checkManagedFromMasterEntity();

		$usergroup = new UserGroup($this->db);

		$result = $usergroup->fetch($group);
		if ($result < 1) {
			throw new RestException(404, 'Usergroup not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $usergroup->id, 'usergroup&usergroup')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				throw new RestException(400, 'Updating with id field is forbidden');
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$usergroup->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'entity' && $value != $usergroup->entity) {
				throw new RestException(403, 'Changing entity of a user using the APIs is not possible');
			}

			$usergroup->$field = $this->_checkValForAPI($field, $value, $usergroup);
		}

		// If there is no error, update() returns the number of affected
		// rows so if the update is a no op, the return value is zezo.
		if ($usergroup->update() >= 0) {
			return $this->infoGroups($group);
		} else {
			throw new RestException(500, $usergroup->errorsToString());
		}
	}

	/**
	 * Remove user from group (only admin)
	 *
	 * @since    23.0.0    Initial implementation
	 *
	 * @url POST {id}/remove-group/{group}
	 *
	 * @param int $id User ID
	 * @param int $group Group ID
	 * @return  array{success:boolean,message:string}
	 *
	 * @throws RestException 403 Not allowed - only admin
	 * @throws RestException 503 Error
	 *
	 */
	public function removeUserFromGroup($id, $group)
	{
		global $conf;

		if (!DolibarrApiAccess::$user->admin) {
			throw new RestException(403, 'Only admin can remove users from groups');
		}

		$result = $this->useraccount->fetch($id);
		if (!$result) {
			throw new RestException(404, 'User not found');
		}

		// Same entity resolution as setGroup(): the action is done on the entity of the logged user, so an
		// admin of one entity can not remove the group link of a user in another entity.
		if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
			// In transverse mode, all users are in entity 1, so we must use the current entity
			// to avoid removing a membership into another entity than the one the API is called into.
			$entity = $conf->entity;
		} else {
			$entity = (((int) DolibarrApiAccess::$user->entity) > 0 ? (int) DolibarrApiAccess::$user->entity : $conf->entity);
		}

		$result = $this->useraccount->removeFromGroup($group, $entity);
		if (!($result > 0)) {
			throw new RestException(500, $this->useraccount->error);
		}

		return [
			'success' => true,
			'message' => "User $id removed from group $group"
		];
	}

	/**
	 * List groups of the current user (so user of API token)
	 *
	 * Return an array with a list of Groups
	 *
	 * @since	11.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @url	GET /groups
	 *
	 * @param string	$sortfield	Sort field
	 * @param string	$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 * @param string	$group_ids   Groups ids filter field. Example: '1' or '1,2,3'          {@pattern /^[0-9,]*$/i}
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    $properties	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param int		$count		Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array               Array of User objects
	 * @phan-return Object[]|array{count:int}
	 * @phpstan-return Object[]|array{count:int}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 User not found
	 * @throws RestException 503 Error
	 */
	public function listGroups($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $group_ids = '0', $sqlfilters = '', $properties = '', $count = 0)
	{
		$obj_ret = array();

		if ((!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) ||
			getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'read') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "You are not allowed to read groups");
		}

		// case of external user, $societe param is ignored and replaced by user's socid
		//$socid = DolibarrApiAccess::$user->socid ?: $societe;

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."usergroup AS t LEFT JOIN ".MAIN_DB_PREFIX."usergroup_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('usergroup').')';
		if ($group_ids) {
			$sql .= " AND t.rowid IN (".$this->db->sanitize($group_ids).")";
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

		$result = $this->db->query($sql);

		if ($result) {
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$group_static = new UserGroup($this->db);
				if ($group_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($group_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve Group list : '.$this->db->lasterror());
		}

		return $obj_ret;
	}

	/**
	 * Get properties of a user group
	 *
	 * Return an array with group information
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @url	GET /groups/{group}
	 *
	 * @param	int		$group				ID of group
	 * @param	int     $load_members		Load members list or not {@min 0} {@max 1}
	 * @param	int		$includepermissions		Set this to 1 to have the array of permissions loaded (not done by default for performance purpose)
	 * @return  Object				        object of User objects
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Not allowed (also when load_members=1 without permission to read users)
	 * @throws RestException 404 User not found
	 */
	public function infoGroups($group, $load_members = 0, $includepermissions = 0)
	{
		if ($group == 0) {
			throw new RestException(400, 'No usergroup with id=0 can exist');
		}

		if ((!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) ||
			getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'read') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "You are not allowed to read groups");
		}

		// Members are users, so reading them also requires the permission to read users
		if ($load_members && !DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, "You are not allowed to read the members of the group without permission to read users");
		}

		$group_static = new UserGroup($this->db);
		$result = $group_static->fetch($group, '', (bool) $load_members);

		if ($result < 1) {
			throw new RestException(404, 'Usergroup not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $group_static->id, 'usergroup&usergroup')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($includepermissions) {
			$group_static->loadRights();
		}

		if ($load_members > 0 && is_array($group_static->members) && count($group_static->members) > 0) {
			foreach ($group_static->members as &$member) {
				$member = $this->_cleanObjectDatas($member);
			}
			unset($member);
		}

		return $this->_cleanUserGroup($group_static, (bool) $includepermissions, (bool) $load_members);
	}

	/**
	 * Delete a user
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int     $id Account ID
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 User not found
	 * @throws RestException 500 Error when fetching or deleting the user
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'supprimer') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, 'Not allowed');
		}
		$this->_checkManagedFromMasterEntity();
		$result = $this->useraccount->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching user: '.$this->useraccount->errorsToString());
		}
		if ($result == 0) {
			throw new RestException(404, 'User not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $this->useraccount->id, 'user')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->useraccount->admin && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, 'Only admin users can delete admin users');
		}
		if ($this->useraccount->admin && empty($this->useraccount->entity) && !empty(DolibarrApiAccess::$user->entity)) {
			throw new RestException(403, 'Only superadmin users can delete superadmin users');
		}

		// @phan-suppress-next-line PhanTypeMismatchProperty
		$this->useraccount->oldcopy = clone $this->useraccount;

		// User::delete() returns -1 on error, which is truthy, so test the sign
		if ($this->useraccount->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when deleting user: '.$this->useraccount->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'User deleted'
			)
		);
	}

	/**
	 * Delete a usergroup
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param   int     $group usergroup ID
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @url	DELETE /groups/{group}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 User not found
	 */
	public function deleteGroups($group)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'group_advance', 'delete') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403, 'Not allowed');
		}
		$this->_checkManagedFromMasterEntity();

		$usergroup = new UserGroup($this->db);

		$result = $usergroup->fetch($group);
		if ($result < 0) {
			throw new RestException(404, 'Usergroup not found');
		}

		if (!DolibarrApi::_checkAccessToResource('user', $usergroup->id, 'usergroup&usergroup')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (!$usergroup->delete(DolibarrApiAccess::$user)) {
			throw new RestException(500);
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Usergroup deleted'
			)
		);
	}

	/**
	 * Get notifications for a user
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of the user
	 *
	 * @return	array
	 * @phan-return array<array{id:int,socid:int,event:string,contact_id:int,datec:int,tms:string,type:string}>
	 * @phpstan-return array<array{id:int,socid:int,event:string,contact_id:int,datec:int,tms:string,type:string}>
	 *
	 * @url		GET		{id}/notifications
	 *
	 * @throws RestException 400 Bad Request
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Not found
	 */
	public function getUserNotification($id)
	{
		if (empty($id)) {
			throw new RestException(400, 'No user with id=0 can exist');
		}
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403);
		}
		if (!DolibarrApi::_checkAccessToResource('user', $id)) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		/**
		 * We select all the records that match the socid
		 */

		$sql = "SELECT rowid as id, fk_action as event, fk_user, type, datec, tms";
		$sql .= " FROM ".MAIN_DB_PREFIX."notify_def";
		$sql .= " WHERE fk_user  = ".((int) $id);

		$result = $this->db->query($sql);
		if ($this->db->num_rows($result) == 0) {
			throw new RestException(404, 'Notification not found');
		}

		$i = 0;

		$notifications = array();

		if ($result) {
			$num = $this->db->num_rows($result);
			//$min = min($num, ($limit <= 0 ? $num : $limit));
			$min = $num;
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$notifications[] = $obj;
				$i++;
			}
		} else {
			throw new RestException(404, 'No notifications found');
		}

		$fields = array('id', 'fk_user', 'event', 'datec', 'tms', 'type');

		$returnNotifications = array();

		foreach ($notifications as $notification) {
			$object = array();
			foreach ($notification as $key => $value) {
				if (in_array($key, $fields)) {
					$object[$key] = $value;
				}
			}
			$returnNotifications[] = $object;
		}

		// Too complex for phan ?: @phan-suppress-next-line PhanTypeMismatchReturn
		return $returnNotifications;
	}

	/**
	 * Create a notification for a user
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of the user
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @return	array|mixed				Notification of the user
	 *
	 * @url		POST	{id}/notifications
	 *
	 * @throws RestException
	 */
	public function createUserNotification($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
			throw new RestException(403, "User has no right to update users");
		}
		if ($this->useraccount->fetch($id) <= 0) {
			throw new RestException(404, 'Error creating User Notification, User doesn\'t exists');
		}
		if (!DolibarrApi::_checkAccessToResource('user', $id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$notification = new Notify($this->db);

		$notification->fk_user = $id;

		foreach ($request_data as $field => $value) {
			$notification->$field = $this->_checkValForAPI($field, $value, $notification);
		}

		$event = $notification->event;
		if (!$event) {
			throw new RestException(500, 'Error creating User Notification, request_data missing event');
		}
		$fk_user = $notification->fk_user;

		$exists_sql = "SELECT rowid, fk_action as event, fk_user, type, datec, tms as datem";
		$exists_sql .= " FROM ".MAIN_DB_PREFIX."notify_def";
		$exists_sql .= " WHERE fk_action = '".$this->db->escape((string) $event)."'";
		$exists_sql .= " AND fk_user = '".$this->db->escape((string) $fk_user)."'";

		$exists_result = $this->db->query($exists_sql);
		if ($this->db->num_rows($exists_result) > 0) {
			throw new RestException(403, 'Notification already exists');
		}

		if ($notification->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating User Notification');
		}

		if ($notification->update(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error updating values');
		}

		return $this->_cleanObjectDatas($notification);
	}

	/**
	 * Create a notification for a user using action trigger code
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id				ID of the user
	 * @param	string	$code			Action Trigger code
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @return	array|mixed				Notification for the user
	 * @phan-return Notify
	 *
	 * @url		POST	{id}/notificationsbycode/{code}
	 *
	 * @throws RestException
	 */
	public function createUserNotificationByCode($id, $code, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
			throw new RestException(403, "User has no right to update users");
		}
		if ($this->useraccount->fetch($id) <= 0) {
			throw new RestException(404, 'Error creating User Notification, User doesn\'t exists');
		}
		if (!DolibarrApi::_checkAccessToResource('user', $id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$notification = new Notify($this->db);
		$notification->fk_user = $id;

		$sql = "SELECT t.rowid as id FROM ".MAIN_DB_PREFIX."c_action_trigger as t";
		$sql .= " WHERE t.code = '".$this->db->escape($code)."'";

		$result = $this->db->query($sql);
		if ($this->db->num_rows($result) == 0) {
			throw new RestException(404, 'Action Trigger code not found');
		}

		$notification->event = $this->db->fetch_row($result)[0];
		foreach ($request_data as $field => $value) {
			if ($field === 'event') {
				throw new RestException(500, 'Error creating User Notification, request_data contains event key');
			}
			if ($field === 'fk_action') {
				throw new RestException(500, 'Error creating User Notification, request_data contains fk_action key');
			}
			$notification->$field = $this->_checkValForAPI($field, $value, $notification);
		}

		$event = $notification->event;
		$fk_user = $notification->fk_user;

		$exists_sql = "SELECT rowid, fk_action as event, fk_user, type, datec, tms as datem";
		$exists_sql .= " FROM ".MAIN_DB_PREFIX."notify_def";
		$exists_sql .= " WHERE fk_action = '".$this->db->escape((string) $event)."'";
		$exists_sql .= " AND fk_user = '".$this->db->escape((string) $fk_user)."'";

		$exists_result = $this->db->query($exists_sql);
		if ($this->db->num_rows($exists_result) > 0) {
			throw new RestException(403, 'Notification already exists');
		}

		if ($notification->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating User Notification, are request_data well formed?');
		}

		if ($notification->update(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error updating values');
		}

		return $this->_cleanObjectDatas($notification);
	}

	/**
	 * Delete a notification attached to a user
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id					ID of the user
	 * @param	int		$notification_id	ID of UserNotification
	 *
	 * @return	int							-1 if error, 1 if correct deletion
	 *
	 * @url		DELETE	{id}/notifications/{notification_id}
	 *
	 * @throws RestException
	 */
	public function deleteUserNotification($id, $notification_id)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
			throw new RestException(403, "User has no right to update users");
		}
		if (!DolibarrApi::_checkAccessToResource('user', $id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$notification = new Notify($this->db);

		$notification->fetch($notification_id);

		$fk_user = (int) $notification->fk_user;

		if ($fk_user == $id) {
			return $notification->delete(DolibarrApiAccess::$user);
		} else {
			throw new RestException(403, "Not allowed due to bad consistency of input data");
		}
	}

	/**
	 * Update a notification for a user
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param	int		$id					ID of the User
	 * @param	int		$notification_id	ID of UserNotification
	 * @param	array	$request_data		Request data
	 * @return	array|mixed					Notification for the user
	 *
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 *
	 * @url		PUT		{id}/notifications/{notification_id}
	 *
	 * @throws RestException
	 */
	public function updateUserNotification($id, $notification_id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('user', 'user', 'creer')) {
			throw new RestException(403, "User has no right to update users");
		}
		if ($this->useraccount->fetch($id) <= 0) {
			throw new RestException(404, 'Error creating Notification, User doesn\'t exists');
		}
		if (!DolibarrApi::_checkAccessToResource('user', $id, 'user')) {
			throw new RestException(403, 'Access on this object not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$notification = new Notify($this->db);

		// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
		$notification->fetch($notification_id, $id);

		if ($notification->fk_user != $id) {
			throw new RestException(403, "Not allowed due to bad consistency of input data");
		}

		foreach ($request_data as $field => $value) {
			$notification->$field = $this->_checkValForAPI($field, $value, $notification);
		}

		if ($notification->update(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error updating values');
		}

		return $this->_cleanObjectDatas($notification);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Object	$object		Object to clean
	 * @return  Object				Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->default_values);
		unset($object->lastsearch_values);
		unset($object->lastsearch_values_tmp);

		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);

		unset($object->label_incoterms);
		unset($object->location_incoterms);

		unset($object->fk_delivery_address);
		unset($object->fk_incoterms);
		unset($object->all_permissions_are_loaded);
		unset($object->shipping_method_id);
		unset($object->nb_rights);
		unset($object->search_sid);
		unset($object->ldap_sid);
		unset($object->clicktodial_loaded);
		unset($object->flagdelsessionsbefore);	// Technical date used to invalidate the sessions of the user

		unset($object->lines);
		unset($object->model_pdf);

		// List of properties never returned by API, whatever are permissions
		unset($object->pass);
		unset($object->pass_indatabase);
		unset($object->pass_indatabase_crypted);
		unset($object->pass_temp);
		unset($object->api_key);
		unset($object->clicktodial_password);
		unset($object->openid);

		// When the Salaries module is disabled, the salary fields are governed by the user module permissions
		$canreadsalary = (isModEnabled('salaries') && DolibarrApiAccess::$user->hasRight('salaries', 'read')) || (!isModEnabled('salaries') && (DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') || !empty(DolibarrApiAccess::$user->admin)));
		if (!$canreadsalary) {
			unset($object->salary);
			unset($object->salaryextra);
			unset($object->thm);
			unset($object->tjm);
		}

		// The personal information fields are HR personal information. They are visible only to the record owner
		// or to the holders of the HRM read/write personal information right. When the HRM module is disabled,
		// they are governed by the user module permissions.
		$canreadhrpersonalinformation = (isModEnabled('hrm') && (DolibarrApiAccess::$user->hasRight('hrm', 'read_personal_information', 'read') || DolibarrApiAccess::$user->hasRight('hrm', 'write_personal_information', 'write'))) || (!isModEnabled('hrm') && (DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') || !empty(DolibarrApiAccess::$user->admin)));
		if (!$canreadhrpersonalinformation && $object->id != DolibarrApiAccess::$user->id) {
			unset($object->national_registration_number);
			unset($object->birth);
			unset($object->birth_place);
			unset($object->personal_email);
			unset($object->personal_mobile);
		}

		return $object;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible usergroup object datas
	 *
	 * @param   Object	$object			Object to clean
	 * @param   bool	$keeprights		True to keep the rights property (when permissions were requested)
	 * @param   bool	$keepmembers	True to keep the members property (when members were requested)
	 * @return  Object					Object with cleaned properties
	 */
	private function _cleanUserGroup($object, $keeprights = false, $keepmembers = false)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->actiontypecode);
		unset($object->all_permissions_are_loaded);
		unset($object->barcode_type_coder);
		unset($object->barcode_type);
		unset($object->canvas);
		unset($object->civility_code);
		unset($object->civility_id);
		unset($object->clicktodial_loaded);
		unset($object->cond_reglement_id);
		unset($object->cond_reglement_supplier_id);
		unset($object->contact_id);
		unset($object->contacts_ids_internal);
		unset($object->contacts_ids);
		unset($object->country_code);
		unset($object->country_id);
		unset($object->date_cloture);
		unset($object->date_creation);
		unset($object->date_modification);
		unset($object->date_validation);
		unset($object->default_values);
		unset($object->demand_reason_id);
		unset($object->deposit_percent);
		unset($object->extraparams);
		unset($object->firstname);
		unset($object->fk_account);
		unset($object->fk_delivery_address);
		unset($object->fk_incoterms);
		unset($object->fk_multicurrency);
		unset($object->fk_project);
		unset($object->fk_user_creat);
		unset($object->fk_user_modif);
		unset($object->globalgroup);
		unset($object->import_key);
		unset($object->last_main_doc);
		unset($object->lastname);
		unset($object->lastsearch_values_tmp);
		unset($object->lastsearch_values);
		unset($object->ldap_sid);
		unset($object->libelle_incoterms);
		unset($object->lines);
		unset($object->linkedObjectsIds);
		unset($object->location_incoterms);
		if (!$keepmembers) {
			unset($object->members);
		}
		unset($object->mode_reglement_id);
		unset($object->module);
		unset($object->multicurrency_code);
		unset($object->multicurrency_total_ht);
		unset($object->multicurrency_total_localtax1);
		unset($object->multicurrency_total_localtax2);
		unset($object->multicurrency_total_ttc);
		unset($object->multicurrency_total_tva);
		unset($object->multicurrency_tx);
		unset($object->nb_rights);
		unset($object->nb_users);
		unset($object->note_public);
		unset($object->origin_id);
		unset($object->origin_type);
		unset($object->product);
		unset($object->ref_ext);
		unset($object->ref);
		unset($object->region_id);
		unset($object->retained_warranty_fk_cond_reglement);
		if (!$keeprights) {
			unset($object->rights);
		}
		unset($object->search_sid);
		unset($object->shipping_method_id);
		unset($object->shipping_method);
		unset($object->specimen);
		unset($object->state_id);
		unset($object->status);
		unset($object->statut);
		unset($object->total_ht);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);
		unset($object->total_tva);
		unset($object->totalpaid_multicurrency);
		unset($object->totalpaid);
		unset($object->transport_mode_id);
		unset($object->TRIGGER_PREFIX);
		unset($object->user_closing_id);
		unset($object->user_creation_id);
		unset($object->user_modification_id);
		unset($object->user_validation_id);
		unset($object->user);
		unset($object->usergroup_entity);
		unset($object->warehouse_id);

		return $object;
	}

	/**
	 * Load the cleaned list of groups of the fetched user into user_group_list
	 *
	 * @return	void
	 *
	 * @throws RestException 404 User group not found
	 */
	private function _loadUserGroupList()
	{
		$usergroup = new UserGroup($this->db);
		$userGroupList = $usergroup->listGroupsForUser($this->useraccount->id, false);
		if (!is_array($userGroupList)) {
			throw new RestException(404, 'User group not found');
		}

		$this->useraccount->user_group_list = $this->_cleanUserGroupListDatas($userGroupList);
	}

	/**
	 * Clean sensible user group list datas
	 *
	 * @param   array<UserGroup>  $objectList   Array of object to clean
	 * @return  array<UserGroup>                Array of cleaned object properties
	 */
	private function _cleanUserGroupListDatas($objectList)
	{
		$cleanObjectList = array();

		foreach ($objectList as $object) {
			$cleanObject = parent::_cleanObjectDatas($object);

			unset($cleanObject->default_values);
			unset($cleanObject->lastsearch_values);
			unset($cleanObject->lastsearch_values_tmp);

			unset($cleanObject->total_ht);
			unset($cleanObject->total_tva);
			unset($cleanObject->total_localtax1);
			unset($cleanObject->total_localtax2);
			unset($cleanObject->total_ttc);

			unset($cleanObject->libelle_incoterms);
			unset($cleanObject->location_incoterms);

			unset($cleanObject->fk_delivery_address);
			unset($cleanObject->fk_incoterms);
			unset($cleanObject->all_permissions_are_loaded);
			unset($cleanObject->shipping_method_id);
			unset($cleanObject->nb_rights);
			unset($cleanObject->search_sid);
			unset($cleanObject->ldap_sid);
			unset($cleanObject->clicktodial_loaded);

			unset($cleanObject->datec);
			unset($cleanObject->tms);
			unset($cleanObject->members);
			unset($cleanObject->note);
			unset($cleanObject->note_private);

			$cleanObjectList[] = $cleanObject;
		}

		return $cleanObjectList;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param   ?array<string,mixed>     $data   Data to validate
	 * @return  array<string,mixed>
	 * @throws RestException
	 */
	private function _validate($data) // @phpstan-ignore-line
	{
		$account = array();
		foreach (Users::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$account[$field] = $data[$field];
		}
		return $account;
	}

	/**
	 * In multicompany transverse mode, users and groups are shared by all entities, so they can be managed only
	 * from the master entity (same rule as user/list.php and user/group/card.php).
	 *
	 * @return	void
	 * @throws	RestException	403 Not allowed
	 */
	private function _checkManagedFromMasterEntity()
	{
		global $conf;

		if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE') && $conf->entity > 1 && !empty(DolibarrApiAccess::$user->entity)) {
			throw new RestException(403, 'Users and groups can be managed from the master entity only');
		}
	}
}
