<?php
/* Copyright (C) 2015   	Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016   	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025   	Jessica Kowal			<jessicakowal69@gmail.com>
 * Copyright (C) 2025   	Charlene Benke			<charlene@patas-monkey.com>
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

require_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/timespent.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';

/**
 * API class for projects
 *
 * @since	5.0.0	Initial implementation
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Tasks extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'ref',
		'label',
		'fk_project'
	);

	/**
	 * @var Task {@type Task}
	 */
	public $task;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db, $conf;
		$this->db = $db;
		$this->task = new Task($this->db);
	}

	/**
	 * Get properties of a task object
	 *
	 * Return an array with task information
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int         $id                     ID of task (use 0 to get a specimen record)
	 * @param   int         $includetimespent       0=Return only task. 1=Include a summary of time spent, 2=Include details of time spent lines
	 * @return	array|mixed                         data without useless information
	 *
	 * @throws	RestException
	 */
	public function get($id, $includetimespent = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->task->initAsSpecimen();
		} else {
			$result = $this->task->fetch($id);
		}
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		if ($includetimespent == 1) {
			$timespent = $this->task->getSummaryOfTimeSpent(0);
		}
		if ($includetimespent == 2) {
			$timespent = $this->task->fetchTimeSpentOnTask();
		}

		return $this->_cleanObjectDatas($this->task);
	}



	/**
	 * List tasks
	 *
	 * Get a list of tasks
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param	string			$sortfield			Sort field
	 * @param	string			$sortorder			Sort order
	 * @param	int				$limit				Limit for list
	 * @param	int				$page				Page number
	 * @param	string			$sqlfilters			Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param	string			$properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param	bool			$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0
	 * @param	int				$includetimespent	0=Return only task. 1=Include a summary of time spent, 2=Include details of time spent lines
	 * @param	int				$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return	array								Array of project objects
	 * @phan-return Task[]|array{count:int}
	 * @phpstan-return Task[]|array{count:int}
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $includetimespent = 0, $count = 0)
	{
		global $db, $conf;

		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$obj_ret = array();

		// case of external user, $thirdparty_ids param is ignored and replaced by user's socid
		$socids = DolibarrApiAccess::$user->socid ?: 0;

		// If the internal user must only see his customers, force searching by him
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir') && !$socids) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "projet_task AS t";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "projet_task_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "projet AS p ON p.rowid = t.fk_projet";
		$sql .= ' WHERE t.entity IN (' . getEntity('project') . ')';
		if ($socids) {
			$sql .= " AND p.fk_soc IN (" . $this->db->sanitize((string) $socids) . ")";
		}
		// If user has no permission to see all projects, we force the search on tasks of projects he is allowed to see only (public projects or projects he is a contact of), like the api_projects list does
		if (!DolibarrApiAccess::$user->hasRight('projet', 'all', 'lire')) {
			$project_static = new Project($this->db);
			$projectsListId = $project_static->getProjectsAuthorizedForUser(DolibarrApiAccess::$user, 0, 1, 0);
			$sql .= " AND p.rowid IN (" . $this->db->sanitize($projectsListId) . ")";
		}
		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('p.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('p.fk_soc', (int) $search_sale);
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

		//this query will return total tasks with the filters given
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

		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			$i = 0;
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$task_static = new Task($this->db);
				if ($task_static->fetch($obj->rowid)) {
					if ($includetimespent == 1) {
						$task_static->getSummaryOfTimeSpent(0);
					}
					if ($includetimespent == 2) {
						$task_static->fetchTimeSpentOnTask();
					}
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($task_static), $properties);
				}
				$i++;
			}
		} else {
			$errorcol = $this->checkSortFieldColumnsAgainstDb($sortfield, array('t' => 'projet_task', 'ef' => 'projet_task_extrafields', 'p' => 'projet'));
			if ($errorcol !== '') {
				throw new RestException(400, 'Error when validating parameter sortfield -> '.$errorcol);
			}
			dol_syslog(__METHOD__.' SQL error when retrieving task list: '.$this->db->lasterror(), LOG_ERR);
			throw new RestException(503, 'Error when retrieve task list');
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
	 * Create task object
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   array   $request_data   Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return  int     ID of project
	 */
	public function post($request_data = null)
	{
		global $conf;
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->task->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$this->task->$field = $this->_checkValForAPI($field, $value, $this->task);
		}
		// Check access to the project the task is attached to before creating it (a project is mandatory, 0 would skip the project check)
		if ((int) $this->task->fk_project < 1) {
			throw new RestException(400, 'fk_project must be a valid project id');
		}
		if (!DolibarrApi::_checkAccessToResource('project', (int) $this->task->fk_project)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->project->lines = $lines;
		}*/

		// Auto-generate the "ref" field if it is set to "auto"
		if ($this->task->ref == -1 || $this->task->ref === 'auto') {
			$reldir = '';
			$defaultref = '';
			$file = '';
			$classname = '';
			$filefound = 0;
			$modele = getDolGlobalString('PROJECT_TASK_ADDON', 'mod_task_simple');

			$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);
			foreach ($dirmodels as $reldir) {
				$file = dol_buildpath($reldir."core/modules/project/task/".$modele.'.php', 0);
				if (file_exists($file)) {
					$filefound = 1;
					$classname = $modele;
					break;
				}
			}
			if ($filefound && !empty($classname)) {
				$result = dol_include_once($reldir . "core/modules/project/task/" . $modele . '.php');
				if ($result !== false && class_exists($classname)) {
					$modTask = new $classname();
					'@phan-var-force ModeleNumRefTask $modTask';
					$defaultref = $modTask->getNextValue(null, $this->task);
				} else {
					dol_syslog("Failed to include module file or invalid classname: " . $reldir . "core/modules/project/task/" . $modele . '.php', LOG_ERR);
				}
			} else {
				dol_syslog("Module file not found or classname is empty: " . $modele, LOG_ERR);
			}

			if (is_numeric($defaultref) && $defaultref <= 0) {
				$defaultref = '';
			}

			if (empty($defaultref)) {
				$defaultref = 'TK' . dol_print_date(dol_now(), 'dayrfc');
			}

			$this->task->ref = $defaultref;
		}

		if ($this->task->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating task", array_merge(array($this->task->error), $this->task->errors));
		}

		return $this->task->id;
	}

	/**
	 * Get time spent of a task
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param 	int   				$id         Id of task
	 * @return	array<int,mixed>				Array of timespent lines
	 *
	 * @url	GET {id}/timespent
	 */
	public function getTimespent($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$this->task->fetchTimeSpentOnTask();

		$result = array();
		foreach ($this->task->lines as $line) {
			array_push($result, $this->_cleanObjectDatas($line));
		}

		return $result;
	}

	/**
	 * Get roles a user is assigned to a task with
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int   $id           Id of task
	 * @param   int   $userid       Id of user (0 = connected user)
	 * @return	array				Array of roles
	 * @phan-return array<int,string>
	 * @phpstan-return array<int,string>
	 *
	 * @url	GET {id}/roles
	 */
	public function getRoles($id, $userid = 0)
	{
		global $db;

		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$usert = DolibarrApiAccess::$user;
		if ($userid > 0) {
			$usert = new User($this->db);
			$usert->fetch($userid);
		}
		$this->task->roles = $this->task->getUserRolesForProjectsOrTasks(null, $usert, '0', $id);
		$result = array();
		foreach ($this->task->roles as $line) {
			array_push($result, $this->_cleanObjectDatas($line));
		}

		return $result;
	}


	// /**
	//  * Add a task to given project
	//  *
	//  * @param int   $id             Id of project to update
	//  * @param array $request_data   Projectline data
	//  * @phan-param ?array<string,string> $request_data
	//  * @phpstan-param ?array<string,string> $request_data
	//  *
	//  * @url	POST {id}/tasks
	//  *
	//  * @return int
	//  */
	/*
	public function postLine($id, $request_data = null)
	{
		if(! DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if( ! $result ) {
			throw new RestException(404, 'Project not found');
		}

		if( ! DolibarrApi::_checkAccessToResource('project',$this->project->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		$request_data->desc = sanitizeVal($request_data->desc, 'restricthtml');

		$updateRes = $this->project->addline(
						$request_data->desc,
						$request_data->subprice,
						$request_data->qty,
						$request_data->tva_tx,
						$request_data->localtax1_tx,
						$request_data->localtax2_tx,
						$request_data->fk_product,
						$request_data->remise_percent,
						$request_data->info_bits,
						$request_data->fk_remise_except,
						'HT',
						0,
						$request_data->date_start,
						$request_data->date_end,
						$request_data->product_type,
						$request_data->rang,
						$request_data->special_code,
						$fk_parent_line,
						$request_data->fk_fournprice,
						$request_data->pa_ht,
						$request_data->label,
						$request_data->array_options,
						$request_data->fk_unit,
						$this->element,
						$request_data->id
		);

		if ($updateRes > 0) {
			return $updateRes;

		}
		return false;
	}
	*/

	// /**
	//  * Update a task of a given project
	//  *
	//  * @param int   $id             Id of project to update
	//  * @param int   $taskid         Id of task to update
	//  * @param array $request_data   Projectline data
	//  * @phan-param ?array<string,string> $request_data
	//  * @phpstan-param ?array<string,string> $request_data
	//  *
	//  * @url	PUT {id}/tasks/{taskid}
	//  *
	//  * @return object
	//  */
	/*
	public function putLine($id, $lineid, $request_data = null)
	{
		if(! DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if( ! $result ) {
			throw new RestException(404, 'Project not found');
		}

		if( ! DolibarrApi::_checkAccessToResource('project',$this->project->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$request_data = (object) $request_data;

		$request_data->desc = sanitizeVal($request_data->desc, 'restricthtml');

		$updateRes = $this->project->updateline(
						$lineid,
						$request_data->desc,
						$request_data->subprice,
						$request_data->qty,
						$request_data->remise_percent,
						$request_data->tva_tx,
						$request_data->localtax1_tx,
						$request_data->localtax2_tx,
						'HT',
						$request_data->info_bits,
						$request_data->date_start,
						$request_data->date_end,
						$request_data->product_type,
						$request_data->fk_parent_line,
						0,
						$request_data->fk_fournprice,
						$request_data->pa_ht,
						$request_data->label,
						$request_data->special_code,
						$request_data->array_options,
						$request_data->fk_unit
		);

		if ($updateRes > 0) {
			$result = $this->get($id);
			unset($result->line);
			return $this->_cleanObjectDatas($result);
		}
		return false;
	}*/


	/**
	 * Update task general fields (won't touch time spent of task)
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param 	int   	$id             	Id of task to update
	 * @param 	array 	$request_data   	Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		$previous_project_id = $this->task->fk_project;
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->task->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->task->array_options[$index] = $this->_checkValForAPI($field, $val, $this->task);
				}
				continue;
			}

			$this->task->$field = $this->_checkValForAPI($field, $value, $this->task);
		}

		// Check access also to the new project when it was changed
		if ($this->task->fk_project != $previous_project_id) {
			if ((int) $this->task->fk_project < 1) {
				throw new RestException(400, 'fk_project must be a valid project id');
			}
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->task->fk_project)) {
				throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
			}
		}

		if ($this->task->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->task->errorsToString());
		}
	}

	/**
	 * Delete task
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int     $id         Task ID
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * @throws RestException
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'supprimer')) {
			throw new RestException(403);
		}
		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		if ($this->task->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete task : ' . $this->task->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Task deleted'
			)
		);
	}

	/**
	 * Get time spent of a task
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param int   $id                     Id of task
	 * @param int   $timespent_id           Id of timespent
	 *
	 * @url	GET {id}/getTimeSpent/{timespent_id}
	 *
	 * @return	Object                      data without useless information
	 *
	 * @throws	RestException
	 */
	public function getTimeSpentByID($id, $timespent_id)
	{
		dol_syslog("API Rest request::getTimeSpent", LOG_DEBUG);
		if (! DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$taskresult = $this->task->fetch($id);
		if (!$taskresult ) {
			throw new RestException(404, 'Task with id='.$id.' not found');
		}
		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$timespent = new TimeSpent($this->db);
		$timeresult = $timespent->fetch($timespent_id);
		if ($timeresult <= 0 || $timespent->elementtype !== 'task' || $timespent->fk_element != $this->task->id) {
			throw new RestException(404, 'Timespent with id='.$timespent_id.' not found');
		}
		return $this->_cleanTimeSpentObjectDatas($timespent);
	}

	/**
	 * Add time spent to a task of a project.
	 * You can test this API with the following input message
	 * { "date": "2016-12-31 23:15:00", "duration": 1800, "user_id": 1, "note": "My time test" }
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param   int         	$id                 Task ID
	 * @param   datetime    	$date               Date (YYYY-MM-DD HH:MI:SS in GMT)
	 * @phan-param string $date
	 * @param   int         	$duration           Duration in seconds (3600 = 1h)
	 * @param   int         	$product_id         The product id that is used, default is null
	 * @param   int         	$user_id            User (Use 0 for connected user)
	 * @param   string      	$note               Note
	 * @param   int         	$progress           Progress percentage (0-100). Use -1 to leave progress unchanged
	 *
	 * @url POST    {id}/addtimespent
	 *      NOTE: Should be "POST {id}/timespent", since POST already implies "add"
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function addTimeSpent($id, $date, $duration, $product_id = null, $user_id = 0, $note = '', $progress = -1)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->task->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', (int) $this->task->fk_project)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$uid = $user_id;
		if (empty($uid)) {
			$uid = DolibarrApiAccess::$user->id;
		}

		$newdate = dol_stringtotime($date, 1);

		$this->task->timespent_date = $newdate;
		$this->task->timespent_datehour = $newdate;
		$this->task->timespent_withhour = 1;
		$this->task->timespent_duration = $duration;
		$this->task->timespent_fk_product  = $product_id;
		$this->task->timespent_fk_user  = $uid;
		$this->task->timespent_note     = $note;
		if (!empty($progress) && $progress >= 0 && $progress <= 100) {
			$this->task->progress  		= $progress;
		}

		$result = $this->task->addTimeSpent(DolibarrApiAccess::$user, 0);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when adding time: ' . $this->task->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Time spent added'
			)
		);
	}

	/**
	 * Update time spent for a task of a project.
	 * You can test this API with the following input message
	 * { "date": "2016-12-31 23:15:00", "duration": 1800, "user_id": 1, "note": "My time test" }
	 *
	 * @since	17.0.0	Initial implementation
	 *
	 * @param   int         $id                 Task ID
	 * @param   int         $timespent_id       Time spent ID (llx_element_time.rowid)
	 * @param   datetime    $date               Date (YYYY-MM-DD HH:MI:SS in GMT)
	 * @phan-param string $date
	 * @param   int         $duration           Duration in seconds (3600 = 1h)
	 * @param   int         $product_id         The product id that is used, default is null
	 * @param   int         $user_id            User (Use 0 for connected user)
	 * @param   string      $note               Note
	 *
	 * @url PUT    {id}/timespent/{timespent_id}
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function putTimeSpent($id, $timespent_id, $date, $duration, $product_id = null, $user_id = 0, $note = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}
		$this->timespentRecordChecks($id, $timespent_id);

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$newdate = dol_stringtotime($date, 1);
		$this->task->timespent_date = $newdate;
		$this->task->timespent_datehour = $newdate;
		$this->task->timespent_withhour = 1;
		$this->task->timespent_duration = $duration;
		$this->task->timespent_fk_product  = $product_id;
		$this->task->timespent_fk_user  = $user_id ?? DolibarrApiAccess::$user->id;
		$this->task->timespent_note     = $note;

		$result = $this->task->updateTimeSpent(DolibarrApiAccess::$user, 0);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done.');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when updating time spent: ' . $this->task->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Time spent updated'
			)
		);
	}

	/**
	 * Delete time spent for a task of a project.
	 *
	 * @since	17.0.0	Initial implementation
	 *
	 * @param   int         $id                 Task ID
	 * @param   int         $timespent_id       Time spent ID (llx_element_time.rowid)
	 *
	 * @url DELETE    {id}/timespent/{timespent_id}
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function deleteTimeSpent($id, $timespent_id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'supprimer')) {
			throw new RestException(403);
		}
		$this->timespentRecordChecks($id, $timespent_id);

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		if ($this->task->delTimeSpent(DolibarrApiAccess::$user, 0) < 0) {
			throw new RestException(500, 'Error when deleting time spent: ' . $this->task->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Time spent deleted'
			)
		);
	}

	/**
	 * Validate task & timespent IDs for timespent API methods.
	 * Loads the selected task & timespent records.
	 *
	 * @param   int         $id                 Task ID
	 * @param   int         $timespent_id       Time spent ID (llx_element_time.rowid)
	 *
	 * @return void
	 */
	private function timespentRecordChecks($id, $timespent_id)
	{
		dol_syslog("API Rest request::timespentRecordChecks", LOG_DEBUG);
		if ($this->task->fetch($id) <= 0) {
			throw new RestException(404, 'Task not found');
		}
		if ($this->task->fetchTimeSpent($timespent_id) <= 0) {
			throw new RestException(404, 'Timespent not found');
		} elseif ($this->task->id != $id) {
			throw new RestException(404, 'Timespent not found in selected task');
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensitive object data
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

		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->cond_reglement_id);
		unset($object->cond_reglement);
		unset($object->fk_delivery_address);
		unset($object->shipping_method_id);
		unset($object->fk_account);
		unset($object->note);
		unset($object->fk_incoterms);
		unset($object->label_incoterms);
		unset($object->location_incoterms);
		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->mode_reglement_id);
		unset($object->country);
		unset($object->country_id);
		unset($object->country_code);

		unset($object->weekWorkLoad);

		//unset($object->lines);            // for task we use timespent_lines, but for project we use lines

		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);

		unset($object->comments);

		return $object;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensitive object data
	 * @phpstan-template T of Object
	 *
	 * @param   Object  $object     Object to clean
	 * @return  Object              Object with cleaned properties
	 *
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanTimeSpentObjectDatas($object)
	{
		if (!$object->note_private) {
			$object->note_private = $object->note;
			// unsure if we should use note_private or note_public, but note_private should be more secure
		}
		$saving_fk_element = $object->fk_element;
		// because calling parent::_cleanObjectDatas clears fk_element

		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->cond_reglement_id);
		unset($object->cond_reglement);
		unset($object->fk_delivery_address);
		unset($object->shipping_method_id);
		unset($object->fk_account);
		unset($object->fk_incoterms);
		unset($object->label_incoterms);
		unset($object->location_incoterms);
		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->mode_reglement_id);
		unset($object->country);
		unset($object->country_id);
		unset($object->country_code);

		unset($object->weekWorkLoad);

		unset($object->actiontypecode);
		unset($object->array_languages);
		unset($object->array_options);
		unset($object->canvas);
		unset($object->civility_code);
		unset($object->cond_reglement_supplier_id);
		unset($object->contact_id);
		unset($object->contacts_ids);
		unset($object->contacts_ids_internal);
		unset($object->date_cloture);
		unset($object->date_validation);
		unset($object->demand_reason_id);
		unset($object->deposit_percent);
		unset($object->entity);
		unset($object->extraparams);
		unset($object->fk_multicurrency);
		unset($object->fk_project);
		unset($object->fk_user_creat);
		unset($object->fk_user_modif);
		unset($object->last_main_doc);
		unset($object->lines);
		unset($object->linkedObjectsIds);
		unset($object->module);
		unset($object->multicurrency_code);
		unset($object->multicurrency_total_ht);
		unset($object->multicurrency_total_localtax1);
		unset($object->multicurrency_total_localtax2);
		unset($object->multicurrency_total_ttc);
		unset($object->multicurrency_total_tva);
		unset($object->multicurrency_tx);
		unset($object->note_public);
		unset($object->origin_id);
		unset($object->origin_type);
		unset($object->product);
		unset($object->ref);
		unset($object->region_id);
		unset($object->retained_warranty_fk_cond_reglement);
		unset($object->rowid);
		unset($object->shipping_method);
		unset($object->specimen);
		unset($object->state_id);
		unset($object->status);
		unset($object->statut);
		unset($object->totalpaid);
		unset($object->transport_mode_id);
		unset($object->user);
		unset($object->user_author);
		unset($object->user_closing_id);
		unset($object->user_creation);
		unset($object->user_creation_id);
		unset($object->user_modification);
		unset($object->user_modification_id);
		unset($object->user_valid);
		unset($object->user_validation);
		unset($object->user_validation_id);
		unset($object->warehouse_id);

		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);

		unset($object->comments);

		if (!$object->date_creation) {
			$object->date_creation = $object->datec;
		}
		if (!$object->date_modification) {
			$object->date_modification = $object->tms;
		}
		if (!$object->fk_element) {
			$object->fk_element = $saving_fk_element;
			// because calling parent::_cleanObjectDatas clears fk_element
		}

		return $object;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,string> $data   Data to validate
	 * @return array<string,string>
	 * @throws  RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$object = array();
		foreach (self::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$object[$field] = $data[$field];
		}
		return $object;
	}

	/**
	 * Get contacts of given task
	 *
	 * Return an array with contact information
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param int    $id     ID of task
	 * @param string $type   Type of the contact
	 * @return array<int,mixed>		Array with cleaned properties
	 *
	 * @url GET {id}/contacts
	 *
	 * @throws RestException
	 */
	public function getContacts($id, $type = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$contacts = $this->task->liste_contact(-1, 'external', 0, $type);
		$socpeoples = $this->task->liste_contact(-1, 'internal', 0, $type);

		$contacts = array_merge($contacts, $socpeoples);

		return $contacts;	// Return array
	}

	/**
	 * Adds a contact to a task
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param int    $id             Task ID
	 * @param int    $fk_socpeople   Id of thirdparty contact (if source = 'external') or id of user (if source = 'internal') to link
	 * @param string $type_contact   Type of contact (code). Must a code found into table llx_c_type_contact. For example: BILLING
	 * @param string $source         external=Contact extern (llx_socpeople), internal=Contact intern (llx_user)
	 * @param int    $notrigger      Disable all triggers
	 *
	 * @url POST {id}/contacts
	 *
	 * @return object
	 *
	 * @throws RestException 304
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function addContact($id, $fk_socpeople, $type_contact, $source, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->task->add_contact($fk_socpeople, $type_contact, $source, $notrigger);
		if ($result <= 0) {
			throw new RestException(500, 'Error : ' . $this->task->errorsToString());
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		return $this->_cleanObjectDatas($this->task);
	}


	/**
	 * Delete a contact type of given task
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param int    $id         Id of task to update
	 * @param int    $contactid  Row key of the contact in the array contact_ids.
	 * @param string $type       Type of the contact (BILLING, SHIPPING, CUSTOMER).
	 * @return Object            Object with cleaned properties
	 *
	 * @url DELETE {id}/contacts/{contactid}/{type}
	 *
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function deleteContact($id, $contactid, $type)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->task->fetch($id);
		if (!$result) {
			throw new RestException(404, 'Task not found');
		}

		if (!DolibarrApi::_checkAccessToResource('task', $this->task->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		foreach (array('internal', 'external') as $source) {
			$contacts = $this->task->liste_contact(-1, $source);

			foreach ($contacts as $contact) {
				if ($contact['id'] == $contactid && $contact['code'] == $type) {
					$result = $this->task->delete_contact($contact['rowid']);
					if (!$result) {
						throw new RestException(500, 'Error when deleted the contact');
					}
					break 2;
				}
			}
		}

		return $this->_cleanObjectDatas($this->task);
	}
}
