<?php
/* Copyright (C) 2015   Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016   Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024-2025	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025	William Mead			<william@m34d.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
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

require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';


/**
 * API class for Agenda Events
 *
 * @since	5.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class AgendaEvents extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'userownerid',
		'type_code'
	);

	/**
	 * @var ActionComm {@type ActionActionCom}
	 */
	public $actioncomm;


	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db, $conf;
		$this->db = $db;
		$this->actioncomm = new ActionComm($this->db);
	}

	/**
	 * Get agenda event
	 *
	 * Return an array with agenda event information
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int			$id			ID of Agenda Event to get (use 0 to get a specimen record)
	 * @return	Object					Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'read')) {
			throw new RestException(403, "Insufficient rights to read an event");
		}
		if ($id === 0) {
			$result = $this->actioncomm->initAsSpecimen();
		} else {
			$result = $this->actioncomm->fetch($id);
			if ($result > 0) {
				$this->actioncomm->fetch_optionals();
				$this->actioncomm->fetchObjectLinked();
			}
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching Agenda Event : '.$this->actioncomm->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Agenda Events not found');
		}

		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'read') && $this->actioncomm->userownerid != DolibarrApiAccess::$user->id) {
			throw new RestException(403, 'Insufficient rights to read event of this owner id. Your id is '.DolibarrApiAccess::$user->id);
		}

		if (!DolibarrApi::_checkAccessToResource('agenda', $this->actioncomm->id, 'actioncomm', '', 'fk_soc', 'id')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// Check access also to the project the event is attached to
		if (!empty($this->actioncomm->fk_project)) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->actioncomm->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}
		return $this->_cleanObjectDatas($this->actioncomm);
	}

	/**
	 * List agenda events
	 *
	 * Get a list of agenda events
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	21.0.0	Added data pagination
	 * @since	25.0.0	Parameter count
	 *
	 * @param	string	$sortfield			Sort field
	 * @param	string	$sortorder			Sort order
	 * @param	int		$limit				Limit for list
	 * @param	int		$page				Page number
	 * @param	string	$user_ids			User ids filter field (owners of event). Example: '1' or '1,2,3'          {@pattern /^[0-9,]*$/i}
	 * @param	string	$sqlfilters			Other criteria to filter answers separated by a comma. Syntax example "(t.label:like:'%dol%') and (t.datec:<:'20160101')"
	 * @param	string	$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param	bool	$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param	int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return	array						Array of order objects
	 * @phan-return ActionComm[]|array{data:ActionComm[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return ActionComm[]|array{data:ActionComm[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.id", $sortorder = 'ASC', $limit = 100, $page = 0, $user_ids = '', $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		$obj_ret = array();

		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'read')) {
			throw new RestException(403, "Insufficient rights to read events");
		}

		// case of external user
		$socid = DolibarrApiAccess::$user->socid ?: 0;

		// If the internal user must only see his customers, force searching by him
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir') && !$socid) {
			$search_sale = DolibarrApiAccess::$user->id;
		}
		if (!isModEnabled('societe')) {
			$search_sale = 0; // If module thirdparty not enabled, sale representative is something that does not exists
		}

		$sql = "SELECT t.id";
		$sql .= " FROM ".MAIN_DB_PREFIX."actioncomm AS t";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."actioncomm_extrafields AS ef ON (ef.fk_object = t.id)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('agenda').')';
		if ($user_ids) {
			$sql .= " AND t.fk_user_action IN (".$this->db->sanitize($user_ids).")";
		}
		// $user_ids is provided by the caller, so it can not be the only owner filter. A user without the
		// "read all actions" right must never see the events of somebody else, whatever it asks for.
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'read')) {
			$childids = DolibarrApiAccess::$user->getAllChildIds(1);
			$sql .= " AND t.fk_user_action IN (".$this->db->sanitize(implode(',', $childids)).")";
		}
		// A user must not see the events linked to a project he has no access to,
		// the list must apply the same rule than the get() method.
		if (isModEnabled('project') && !DolibarrApiAccess::$user->hasRight('projet', 'all', 'lire')) {
			$projectstatic = new Project($this->db);
			$tmpprojects = $projectstatic->getProjectsAuthorizedForUser(DolibarrApiAccess::$user, 0, 1, 0);
			$sql .= " AND (t.fk_project IS NULL OR t.fk_project = 0 OR t.fk_project IN (".$this->db->sanitize($tmpprojects)."))";
		}
		if ($socid > 0) {
			$sql .= " AND t.fk_soc = ".((int) $socid);
		}
		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				$sql .= " AND (t.fk_soc IS NULL OR ".getSalesRepresentativeSqlFilter('t.fk_soc', (int) $search_sale).")";
			}
		}
		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
			$columnerrormessage = $this->checkSqlFiltersColumnsAgainstDb($sqlfilters, array('t' => 'actioncomm', 'ef' => 'actioncomm_extrafields'));
			if ($columnerrormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$columnerrormessage);
			}
		}

		//this query will return total orders with the filters given
		$sqlTotals = str_replace('SELECT t.id', 'SELECT count(t.id) as total', $sql);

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
				$actioncomm_static = new ActionComm($this->db);
				if ($actioncomm_static->fetch($obj->id)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($actioncomm_static), $properties);
				}
				$i++;
			}
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving Agenda Event list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieving Agenda Event list');
		}

		//if $pagination_data is true the response will contain element data with all values and element pagination with pagination data(total,page,limit)
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			if (!$totalsResult) {
				dol_syslog(__METHOD__.' SQL error when counting Agenda Event list: '.$this->db->lasterror(), LOG_ERR);
				throw new RestException(503, 'Error when retrieving Agenda Event list');
			}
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
	 * Create an agenda event
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	array	$request_data	Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	int						ID of Agenda Event
	 *
	 * @throws RestException
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'create')) {
			throw new RestException(403, "Insufficient rights to create your Agenda Event");
		}

		// Check mandatory fields
		$this->_validate($request_data);

		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create') && DolibarrApiAccess::$user->id != $request_data['userownerid']) {
			throw new RestException(403, "Insufficient rights to create an Agenda Event for owner id ".$request_data['userownerid'].' Your id is '.DolibarrApiAccess::$user->id);
		}

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->actioncomm->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->actioncomm->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->actioncomm);
				}
				continue;
			}
			$this->actioncomm->$field = $this->_checkValForAPI($field, $value, $this->actioncomm);
		}

		// Check on the sanitized value, because it is the one that create() stores into fk_soc
		$socid = (int) $this->actioncomm->socid;
		// External user can only create events of its own thirdparty, so link the event to it when socid is not provided
		if (DolibarrApiAccess::$user->socid > 0 && $socid <= 0) {
			$socid = (int) DolibarrApiAccess::$user->socid;
			$this->actioncomm->socid = $socid;
		}
		if ($socid > 0 && !DolibarrApi::_checkAccessToResource('societe', $socid)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->expensereport->lines = $lines;
		}*/

		// Check access to the project the event is attached to before creating it (when a project is provided)
		if (!empty($this->actioncomm->fk_project)) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->actioncomm->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if ($this->actioncomm->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating event", array_merge(array($this->actioncomm->error), $this->actioncomm->errors));
		}

		return $this->actioncomm->id;
	}


	/**
	 * Update an agenda event
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param	int			$id				ID of Agenda Event to update
	 * @param	array		$request_data	Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object						Object with cleaned properties
	 *
	 * @throws RestException
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'create')) {
			throw new RestException(403, "Insufficient rights to create your Agenda Event");
		}

		$result = $this->actioncomm->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching Agenda Event : '.$this->actioncomm->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Agenda Event not found');
		}
		$this->actioncomm->fetch_optionals();
		$this->actioncomm->fetch_userassigned();
		$this->actioncomm->oldcopy = clone $this->actioncomm;  // @phan-suppress-current-line PhanTypeMismatchProperty

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Without allactions->create, both the current owner and the new owner (if one is sent) must be the API user
		$newuserownerid = isset($request_data['userownerid']) ? (int) $request_data['userownerid'] : (int) $this->actioncomm->userownerid;
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create') && (DolibarrApiAccess::$user->id != $this->actioncomm->userownerid || DolibarrApiAccess::$user->id != $newuserownerid)) {
			throw new RestException(403, "Insufficient rights to update an Agenda Event of owner id ".$this->actioncomm->userownerid.' for owner id '.$newuserownerid.' Your id is '.DolibarrApiAccess::$user->id);
		}

		if (!DolibarrApi::_checkAccessToResource('agenda', $this->actioncomm->id, 'actioncomm', '', 'fk_soc', 'id')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$previous_project_id = $this->actioncomm->fk_project;
		// Check access also to the current project of the event, even when the project is left unchanged
		if (!empty($previous_project_id)) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $previous_project_id)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->actioncomm->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->actioncomm->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->actioncomm);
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

			$this->actioncomm->$field = $this->_checkValForAPI($field, $value, $this->actioncomm);
		}

		// Check access also to the new project when it was changed
		if ($this->actioncomm->fk_project != $previous_project_id && !empty($this->actioncomm->fk_project)) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->actioncomm->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if ($this->actioncomm->update(DolibarrApiAccess::$user, 1) <= 0) {
			throw new RestException(500, 'Error when updating Agenda Event : '.$this->actioncomm->errorsToString());
		}

		return $this->get($id);
	}

	/**
	 * Add a reminder to an agenda event
	 *
	 * Like on the event card, a reminder is created for each user assigned to the event,
	 * and replaces the reminder of the same type not sent yet. It is sent only if its type
	 * is enabled in the agenda setup.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id					ID of Agenda Event
	 * @param	string	$typeremind			{@from body} Type of reminder {@choice email,browser,sms}
	 * @param	int		$offsetvalue		{@from body} Delay before the event date {@min 0}
	 * @param	string	$offsetunit			{@from body} Unit of the delay: i=minute, h=hour, d=day, w=week {@choice i,h,d,w}
	 * @param	int		$fk_email_template	{@from body} ID of the email template, for an email reminder (optional)
	 * @return	int[]						IDs of the created reminders
	 *
	 * @url	POST {id}/reminders
	 *
	 * @throws RestException
	 */
	public function postReminder($id, $typeremind, $offsetvalue, $offsetunit, $fk_email_template = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'create')) {
			throw new RestException(403, "Insufficient rights to update your Agenda Event");
		}

		$result = $this->actioncomm->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching Agenda Event : '.$this->actioncomm->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Agenda Event not found');
		}
		$this->actioncomm->fetch_userassigned();

		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create') && DolibarrApiAccess::$user->id != $this->actioncomm->userownerid) {
			throw new RestException(403, "Insufficient rights to update an Agenda Event of owner id ".$this->actioncomm->userownerid.' Your id is '.DolibarrApiAccess::$user->id);
		}

		if (!DolibarrApi::_checkAccessToResource('agenda', $this->actioncomm->id, 'actioncomm', '', 'fk_soc', 'id')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$reminder = new ActionCommReminder($this->db);
		$reminder->dateremind = dol_time_plus_duree((int) $this->actioncomm->datep, -1 * $offsetvalue, $offsetunit);
		$reminder->typeremind = $typeremind;
		$reminder->offsetvalue = $offsetvalue;
		$reminder->offsetunit = $offsetunit;
		$reminder->status = ActionCommReminder::STATUS_TODO;
		$reminder->fk_actioncomm = $this->actioncomm->id;
		if ($typeremind == 'email') {
			$reminder->fk_email_template = $fk_email_template;
		}

		$reminderids = array();
		$this->db->begin();
		$sqldelete = "DELETE FROM ".$this->db->prefix()."actioncomm_reminder";
		$sqldelete .= " WHERE fk_actioncomm = ".((int) $this->actioncomm->id)." AND typeremind = '".$this->db->escape($typeremind)."' AND status = ".((int) ActionCommReminder::STATUS_TODO);
		if (!$this->db->query($sqldelete)) {
			$this->db->rollback();
			throw new RestException(500, 'Error when replacing the reminder : '.$this->db->lasterror());
		}
		foreach ($this->actioncomm->userassigned as $userassigned) {
			$reminder->fk_user = $userassigned['id'];
			if ($reminder->create(DolibarrApiAccess::$user) <= 0) {
				$this->db->rollback();
				throw new RestException(500, 'Error when creating the reminder : '.$reminder->errorsToString());
			}
			$reminderids[] = (int) $reminder->id;
		}
		$this->db->commit();

		return $reminderids;
	}

	/**
	 * Delete an agenda event
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param	int		$id		ID of Agenda Event to delete
	 *
	 * @return	array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('agenda', 'myactions', 'delete')) {
			throw new RestException(403, "Insufficient rights to delete your Agenda Event");
		}

		$result = $this->actioncomm->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching Agenda Event : '.$this->actioncomm->errorsToString());
		}
		if (!$result) {
			throw new RestException(404, 'Agenda Event not found');
		}
		$this->actioncomm->fetch_optionals();
		$this->actioncomm->fetch_userassigned();
		$this->actioncomm->oldcopy = clone $this->actioncomm;  // @phan-suppress-current-line PhanTypeMismatchProperty

		if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'delete') && DolibarrApiAccess::$user->id != $this->actioncomm->userownerid) {
			throw new RestException(403, "Insufficient rights to delete an Agenda Event of owner id ".$this->actioncomm->userownerid.' Your id is '.DolibarrApiAccess::$user->id);
		}

		if (!DolibarrApi::_checkAccessToResource('agenda', $this->actioncomm->id, 'actioncomm', '', 'fk_soc', 'id')) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// Check access also to the project the event is attached to
		if (!empty($this->actioncomm->fk_project)) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->actioncomm->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		// delete() is documented int<-2,1> and returns -1 or -2 on an error, and !(-1) is false, so a failed
		// delete went past this test and the API answered 200 "Agenda Event deleted" with the event still there.
		if ($this->actioncomm->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete Agenda Event : '.$this->actioncomm->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Agenda Event deleted'
			)
		);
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
		$event = array();
		foreach (AgendaEvents::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$event[$field] = $data[$field];
		}
		return $event;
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

		unset($object->note); // already in note_private or note_public
		unset($object->usermod);
		unset($object->libelle);
		unset($object->context);
		unset($object->canvas);
		unset($object->contact);
		unset($object->contact_id);
		unset($object->thirdparty);
		unset($object->user);
		unset($object->origin);
		unset($object->origin_id);
		unset($object->ref_ext);
		unset($object->statut);
		unset($object->state_code);
		unset($object->state_id);
		unset($object->state);
		unset($object->region);
		unset($object->region_code);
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
		unset($object->fk_account);
		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);
		unset($object->fk_incoterms);
		unset($object->label_incoterms);
		unset($object->location_incoterms);
		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->contact);
		unset($object->societe);
		unset($object->demand_reason_id);
		unset($object->transport_mode_id);
		unset($object->region_id);
		unset($object->actions);
		unset($object->lines);

		return $object;
	}
}
