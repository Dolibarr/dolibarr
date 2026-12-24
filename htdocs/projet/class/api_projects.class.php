<?php
/* Copyright (C) 2015   Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2024-2026	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025	Charlene Benke			<charlene@patas-monkey.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025       Jessica Kowal        <jessicakowal69@gmail.com>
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

require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';

/**
 * API class for projects
 *
 * @since	5.0.0	Initial implementation
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Projects extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'ref',
		'title'
	);

	/**
	 * @var Project {@type Project}
	 */
	public $project;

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
		$this->project = new Project($this->db);
		$this->task = new Task($this->db);
	}

	/**
	 * Get properties of a project object
	 *
	 * Return an array with project information
	 *
	 * @since	5.0.0	Initial implementation
	 * @param   int         $id         ID of project (use 0 to get a specimen record)
	 * @return  Object					Object with cleaned properties
	 *
	 * @throws	RestException
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->project->initAsSpecimen();
		} else {
			$result = $this->project->fetch($id);
		}
		if ($result <= 0) {
			throw new RestException(404, 'Project with supplied id not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$this->project->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * Get properties of a project object
	 *
	 * Return an array with project information
	 *
	 * @since	20.0.0	Initial implementation
	 * @param	string	$ref			Ref of project
	 * @return  Object					Object with cleaned properties
	 *
	 * @url GET ref/{ref}
	 *
	 * @throws	RestException
	 */
	public function getByRef($ref)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch(0, $ref);
		if ($result <= 0) {
			throw new RestException(404, 'Project with supplied ref not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$this->project->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * Get properties of a project object
	 *
	 * Return an array with project information
	 *
	 * @since	20.0.0	Initial implementation
	 * @param	string	$ref_ext			Ref_Ext of project
	 * @return  Object					Object with cleaned properties
	 *
	 * @url GET ref_ext/{ref_ext}
	 *
	 * @throws	RestException
	 */
	public function getByRefExt($ref_ext)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch(0, '', $ref_ext);
		if ($result <= 0) {
			throw new RestException(404, 'Project with supplied ref_ext not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$this->project->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * Get properties of a project object
	 *
	 * Return an array with project information
	 *
	 * @since	20.0.0	Initial implementation
	 * @param	string	$email_msgid	Email msgid of project
	 * @return  Object					Object with cleaned properties
	 *
	 * @url GET email_msgid/{email_msgid}
	 *
	 * @throws	RestException
	 */
	public function getByMsgId($email_msgid)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch(0, '', '', $email_msgid);
		if ($result <= 0) {
			throw new RestException(404, 'Project with supplied email_msgid not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$this->project->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * List projects
	 *
	 * Get a list of projects
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 * @param string		   $sortfield			Sort field
	 * @param string		   $sortorder			Sort order
	 * @param int			   $limit				Limit for list
	 * @param int			   $page				Page number
	 * @param string		   $thirdparty_ids		Thirdparty ids to filter projects of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param  int    $category   Use this param to filter list by category
	 * @param string           $sqlfilters          Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    $properties	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool             $pagination_data     If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int			$count					Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array                               Array of project objects
	 * @phan-return array{data:Project[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return array{data:Project[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $category = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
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
		$sql .= " FROM " . MAIN_DB_PREFIX . "projet as t";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "projet_extrafields AS ef ON ef.fk_object = t.rowid";	// So we will be able to filter on extrafields
		if ($category > 0) {
			$sql .= ", " . MAIN_DB_PREFIX . "categorie_project as c";
		}
		$sql .= ' WHERE t.entity IN (' . getEntity('project') . ')';
		if ($socids) {
			$sql .= " AND t.fk_soc IN (" . $this->db->sanitize($socids) . ")";
		}
		// If user has no permission to see all projects, we force the search on projects he is allowed to see only (public projects or projects he is a contact of), like the list.php page does
		if (!DolibarrApiAccess::$user->hasRight('projet', 'all', 'lire')) {
			$projectsListId = $this->project->getProjectsAuthorizedForUser(DolibarrApiAccess::$user, 0, 1, 0);
			$sql .= " AND t.rowid IN (" . $this->db->sanitize($projectsListId) . ")";
		}
		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('t.fk_soc', (int) $search_sale);
			}
		}
		// Select projects of given category
		if ($category > 0) {
			$sql .= " AND c.fk_categorie = " . ((int) $category) . " AND c.fk_project = t.rowid ";
		}
		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> ' . $errormessage);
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

		dol_syslog("API Rest request");
		$result = $this->db->query($sql);

		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			$i = 0;
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$project_static = new Project($this->db);
				if ($project_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($project_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve project list : ' . $this->db->lasterror());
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
	 * Create project object
	 *
	 * @since	5.0.0	Initial implementation
	 * @param   array   $request_data   Request data
	 * @phan-param array<string,mixed> $request_data
	 * @phpstan-param array<string,mixed> $request_data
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
				$this->project->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$this->project->$field = $this->_checkValForAPI($field, $value, $this->project);
		}
		/*if (isset($request_data["lines"])) {
		  $lines = array();
		  foreach ($request_data["lines"] as $line) {
			array_push($lines, (object) $line);
		  }
		  $this->project->lines = $lines;
		}*/

		// Auto-generate the "ref" field if it is set to "auto"
		if ($this->project->ref == -1 || $this->project->ref === 'auto') {
			$reldir = '';
			$defaultref = '';
			$file = '';
			$classname = '';
			$filefound = 0;
			$modele = getDolGlobalString('PROJECT_ADDON', 'mod_project_simple');

			$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);
			foreach ($dirmodels as $reldir) {
				$file = dol_buildpath($reldir . "core/modules/project/" . $modele . '.php', 0);
				if (file_exists($file)) {
					$filefound = 1;
					$classname = $modele;
					break;
				}
			}
			if ($filefound && !empty($classname)) {
				$result = dol_include_once($reldir . "core/modules/project/" . $modele . '.php');
				if ($result !== false && class_exists($classname)) {
					$modProject = new $classname();
					'@phan-var-force ModeleNumRefProjects $modProject';
					$defaultref = $modProject->getNextValue(null, $this->project);
				} else {
					dol_syslog("Failed to include module file or invalid classname: " . $reldir . "core/modules/project/" . $modele . '.php', LOG_ERR);
				}
			} else {
				dol_syslog("Module file not found or classname is empty: " . $modele, LOG_ERR);
			}

			if (is_numeric($defaultref) && $defaultref <= 0) {
				$defaultref = '';
			}

			if (empty($defaultref)) {
				$defaultref = 'PJ' . dol_print_date(dol_now(), 'dayrfc');
			}

			$this->project->ref = $defaultref;
		}

		if ($this->project->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating project", array_merge(array($this->project->error), $this->project->errors));
		}

		return $this->project->id;
	}

	/**
	 * Adds a contact to an project
	 *
	 * @since	23.0.0	Initial implementation
	 * @param   int		$id					project ID
	 * @param   int		$fk_socpeople		Id of thirdparty contact (if source = 'external') or id of user (if source = 'internal') to link
	 * @param   string	$type_contact       Type of contact (code). Must a code found into table llx_c_type_contact. For example: BILLING
	 * @param   string  $source				external=Contact extern (llx_socpeople), internal=Contact intern (llx_user)
	 * @param   int     $notrigger          Disable all triggers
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
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->project->add_contact($fk_socpeople, $type_contact, $source, $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error : ' . $this->project->errorsToString());
		}

		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * Delete a contact type of given project
	 *
	 * @since	23.0.0	Initial implementation
	 * @param	int    $id             Id of project to update
	 * @param	int    $contactid      Row key of the contact in the array contact_ids.
	 * @param	string $type           Type of the contact (BILLING, SHIPPING, CUSTOMER).
	 * @return	Object				   Object with cleaned properties
	 *
	 * @url	DELETE {id}/contact/{contactid}/{type}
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

		$result = $this->project->fetch($id);

		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		foreach (array('internal', 'external') as $source) {
			$contacts = $this->project->liste_contact(-1, $source);

			foreach ($contacts as $contact) {
				if ($contact['id'] == $contactid && $contact['code'] == $type) {
					$result = $this->project->delete_contact($contact['rowid']);
					if (!$result) {
						throw new RestException(500, 'Error when deleted the contact');
					}
				}
			}
		}
		return $this->_cleanObjectDatas($this->project);
	}
	/**
	 * Get tasks of a project.
	 * See also API /tasks
	 *
	 * @since	5.0.0	Initial implementation
	 * @param int   $id                     Id of project
	 * @param int   $includetimespent       0=Return only list of tasks. 1=Include a summary of time spent, 2=Include details of time spent lines
	 * @return array
	 * @phan-return Object[]
	 * @phpstan-return Object[]
	 *
	 * @url	GET {id}/tasks
	 */
	public function getLines($id, $includetimespent = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		$this->project->getLinesArray(DolibarrApiAccess::$user);
		$result = array();
		foreach ($this->project->lines as $line) {      // $line is a task
			if ($includetimespent == 1) {
				$timespent = $line->getSummaryOfTimeSpent(0);
			}
			if ($includetimespent == 2) {
				$timespent = $line->fetchTimeSpentOnTask();
			}
			array_push($result, $this->_cleanObjectDatas($line));
		}
		return $result;
	}


	/**
	 * Get roles a user is assigned to a project with
	 *
	 * @since	5.0.0	Initial implementation
	 * @param   int   $id             Id of project
	 * @param   int   $userid         Id of user (0 = connected user)
	 * @return array
	 * @phan-return string[]
	 * @phpstan-return string[]
	 *
	 * @url	GET {id}/roles
	 */
	public function getRoles($id, $userid = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
		$taskstatic = new Task($this->db);
		$userp = DolibarrApiAccess::$user;
		if ($userid > 0) {
			$userp = new User($this->db);
			$userp->fetch($userid);
		}
		$this->project->roles = $taskstatic->getUserRolesForProjectsOrTasks($userp, null, (string) $id, 0);
		$result = array();
		foreach ($this->project->roles as $line) {
			array_push($result, $this->_cleanObjectDatas($line));
		}

		return $result;
	}


	/**
	 * Add a task to given project
	 *
	 * @param int   $id             Id of project to update
	 * @param array $request_data   Projectline data
	 * @phan-param array<string,mixed> $request_data
	 * @phpstan-param array<string,mixed> $request_data
	 *
	 * @url	POST {id}/tasks
	 *
	 * @return int
	 */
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

	/**
	 * Update a task to given project
	 *
	 * @param int   $id             Id of project to update
	 * @param int   $taskid         Id of task to update
	 * @param array $request_data   Projectline data
	 * @phan-param array<string,mixed> $request_data
	 * @phpstan-param array<string,mixed> $request_data
	 *
	 * @url	PUT {id}/tasks/{taskid}
	 *
	 * @return object
	 */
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
	 * Update project general fields (won't touch lines of project)
	 *
	 * @since	5.0.0	Initial implementation
	 * @param 	int   	$id             	Id of project to update
	 * @param 	array 	$request_data   	Datas
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return 	Object						Updated object
	 * @phan-return Object|false
	 * @phpstan-return Object|false
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->project->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->project->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->project);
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

			$this->project->$field = $this->_checkValForAPI($field, $value, $this->project);
		}

		if ($this->project->update(DolibarrApiAccess::$user) >= 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->project->errorsToString());
		}
	}

	/**
	 * Delete project
	 *
	 * @since	5.0.0	Initial implementation
	 * @param   int     $id         Project ID
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'supprimer')) {
			throw new RestException(403);
		}
		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		if (!$this->project->delete(DolibarrApiAccess::$user)) {
			throw new RestException(500, 'Error when delete project : ' . $this->project->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Project deleted'
			)
		);
	}

	/**
	 * Validate a project.
	 * You can test this API with the following input message
	 * { "notrigger": 0 }
	 *
	 * @since	5.0.0	Initial implementation
	 * @param   int $id             Project ID
	 * @param   int $notrigger      1=Does not execute triggers, 0= execute triggers
	 * @phan-param int<0,1> $notrigger
	 * @phpstan-param int<0,1> $notrigger
	 *
	 * @url POST    {id}/validate
	 *
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * FIXME An error 403 is returned if the request has an empty body.
	 * Error message: "Forbidden: Content type `text/plain` is not supported."
	 * Workaround: send this in the body
	 * {
	 *   "notrigger": 0
	 * }
	 */
	public function validate($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$result = $this->project->setValid(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			throw new RestException(304, 'Error nothing done. May be object is already validated');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating Project: ' . $this->project->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Project validated'
			)
		);
	}

	/**
	 * Get all timespent
	 *
	 * @since	23.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 * @param string		   $sortfield			Sort field
	 * @param string		   $sortorder			Sort order
	 * @param int			   $limit				Limit for list
	 * @param int			   $page				Page number
	 * @param string		   $thirdparty_ids		Thirdparty ids to filter projects of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param  int    		   $category   		Use this param to filter list by category
	 * @param string           $sqlfilters          Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    	   $properties		Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool             $pagination_data     If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int			$count					Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return  array                               Array of project objects
	 * @phan-return array{data:Project[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return array{data:Project[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @url	GET /alltimespent
	 */
	public function listTimespent($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $category = 0, $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		// case of external user, $thirdparty_ids param is ignored and replaced by user's socid
		$socids = DolibarrApiAccess::$user->socid ?: $thirdparty_ids;

		// If the internal user must only see his customers, force searching by him.
		// The filter also applies when the caller provides thirdparty_ids, so the requested
		// thirdparties are intersected with the customers of the sale representative.
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->socid && !DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir')) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		// The hourly rate thm is sensitive payroll data, so it is returned only if the caller has permission to read salaries (same rule as for the users API)
		$canreadsalary = ((isModEnabled('salaries') && DolibarrApiAccess::$user->hasRight('salaries', 'read')) || !isModEnabled('salaries'));

		$sql = "SELECT et.rowid, et.element_duration, et.element_datehour, et.fk_user, et.note as time_note,";
		if ($canreadsalary) {
			$sql .= " et.thm,";
		}
		$sql .= " u.login as user_login, u.firstname as user_firstname, u.lastname as user_lastname,";
		$sql .= " p.rowid as project_id, p.ref as project_ref, p.title as project_title,";
		$sql .= " t.rowid as task_id, t.ref as task_ref, t.label as task_label,";
		$sql .= " s.rowid as soc_id, s.nom as soc_name";
		$sql .= " FROM ".MAIN_DB_PREFIX."projet as p";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."projet_task as t ON (t.fk_projet = p.rowid)";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."element_time as et ON (et.fk_element = t.rowid AND et.elementtype = 'task')";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = p.fk_soc)";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user AS u ON (u.rowid = et.fk_user)";
		$sql .= ' WHERE t.entity IN ('.getEntity('project').')';
		if ($socids) {
			$sql .= " AND p.fk_soc IN (".$this->db->sanitize($socids).")";
		}
		// If user has no permission to see all projects, we force the search on projects he is allowed to see only (public projects or projects he is a contact of), like the list.php page does
		if (!DolibarrApiAccess::$user->hasRight('projet', 'all', 'lire')) {
			$projectsListId = $this->project->getProjectsAuthorizedForUser(DolibarrApiAccess::$user, 0, 1, 0);
			$sql .= " AND p.rowid IN (".$this->db->sanitize($projectsListId).")";
		}

		// Search on sale representative
		if ($search_sale && $search_sale != '-1') {
			if ($search_sale == -2) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('p.fk_soc', 0, 1);
			} elseif ($search_sale > 0) {
				$sql .= " AND ".getSalesRepresentativeSqlFilter('p.fk_soc', (int) $search_sale);
			}
		}
		// Select projects of given category
		if ($category > 0) {
			$sql .= " AND c.fk_categorie = ".((int) $category)." AND c.fk_project = t.rowid ";
		}

		// List of properties we can't filter or sort on, whatever are permissions (to avoid guess by search binary attack).
		// This includes sensitive properties of table llx_user joined by the request
		$forbiddenfilterfields = array(
			'pass',
			'pass_crypted',
			'pass_temp',
			'api_key',
			'openid',
			'national_registration_number',
			'birth',
			'address',
			'personal_mobile',
			'personal_email',
			'note_private',
			'iplastlogin',
			'ippreviouslogin'
		);
		// Salary data of user is sensitive payroll data, so it is forbidden if the caller has no permission to read salaries (same rule as for the users API)
		if (!$canreadsalary) {
			$forbiddenfilterfields[] = 'salary';
			$forbiddenfilterfields[] = 'salaryextra';
			$forbiddenfilterfields[] = 'thm';
			$forbiddenfilterfields[] = 'tjm';
		}
		// Test that sort fields are not forbidden fields
		foreach (explode(',', (string) $sortfield) as $tmpsortfield) {
			$tmpsortfield = preg_replace('/^.*\./', '', preg_replace('/[^a-z0-9_\.]/i', '', $tmpsortfield));	// Remove prefix like t. or ef.
			if (in_array(dol_strtolower($tmpsortfield), $forbiddenfilterfields)) {
				throw new RestException(403, 'Sorting on field '.$tmpsortfield.' is not allowed');
			}
		}

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage, 0, 0, 0, $forbiddenfilterfields);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		//this query will return total orders with the filters given
		$sqlTotals = $sql; // Without ORDER BY and LIMIT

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
		$obj_ret = array();
		if ($result) {
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			$i = 0;
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($obj), $properties);
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve timestamp list : '.$this->db->lasterror());
		}


		//if $pagination_data is true the response will contain element data with all values and element pagination with pagination data(total,page,limit)
		if ($pagination_data) {
			$total = $this->_getCountOfRecords($sqlTotals)['count'];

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

		unset($object->datec);
		unset($object->datem);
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

	/**
	 * Validate fields before create or update object
	 *
	 * @param   array<string,mixed>	$data   Array with data to verify
	 * @return  array<string,mixed>
	 * @throws  RestException
	 */
	private function _validate($data)
	{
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
	 * Get contacts of given project
	 *
	 * Return an array with contact information
	 *
	 * @since	23.0.0	Initial implementation
	 * @param int    $id     ID of project
	 * @param string $type   Type of the contact
	 * @return array<int,mixed>         Array with cleaned properties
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

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$contacts = $this->project->liste_contact(-1, 'external', 0, $type);
		$socpeoples = $this->project->liste_contact(-1, 'internal', 0, $type);

		$contacts = array_merge($contacts, $socpeoples);

		return $contacts;
	}

	/**
	 * Adds a contact to a project
	 *
	 * @since	23.0.0	Initial implementation
	 * @param int    $id             Project ID
	 * @param int    $fk_socpeople   Id of thirdparty contact (if source = 'external') or id of user (if source = 'internal') to link
	 * @param string $type_contact   Type of contact (code). Must a code found into table llx_c_type_contact. For example: BILLING
	 * @param string $source         external=Contact extern (llx_socpeople), internal=Contact intern (llx_user)
	 * @param int    $notrigger      Disable all triggers
	 * @param int[]		$affect_to_tasks	Array of task IDs to also add the contact to (empty array = all tasks, null = no tasks)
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
	public function addToContact($id, $fk_socpeople, $type_contact, $source, $notrigger = 0, $affect_to_tasks = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		// Ajouter le contact au projet
		$result = $this->project->add_contact($fk_socpeople, $type_contact, $source, $notrigger);
		if ($result <= 0) {
			throw new RestException(500, 'Error : ' . $this->project->error . 'result :' . $result);
		}

		// If requested, add the contact to tasks
		if ($affect_to_tasks !== null) {
			$this->project->getLinesArray(DolibarrApiAccess::$user);
			$taskContactType = ($type_contact == 'PROJECTLEADER' ? 'TASKEXECUTIVE' : 'TASKCONTRIBUTOR');

			foreach ($this->project->lines as $task) {
				// If $affect_to_tasks is empty, assign to all tasks
				// Otherwise, check if the task is in the list
				if (empty($affect_to_tasks) || in_array($task->id, $affect_to_tasks)) {
					$result = $task->add_contact($fk_socpeople, $taskContactType, $source, $notrigger);
					if ($result < 0) {
						throw new RestException(500, 'Error adding contact to task '.$task->id.': '.$task->errorsToString());
					}
				}
			}
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		return $this->_cleanObjectDatas($this->project);
	}
	/**
	 * Delete a contact type of given project
	 *
	 * @since	23.0.0	Initial implementation
	 * @param int    $id         Id of project to update
	 * @param int    $contactid  Row key of the contact in the array contact_ids.
	 * @param string $type       Type of the contact (BILLING, SHIPPING, CUSTOMER).
	 * @return Object            Object with cleaned properties
	 *
	 * @url DELETE {id}/contact/{contactid}/{type}
	 *
	 * @throws RestException 401
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function deleteToContact($id, $contactid, $type)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		foreach (array('internal', 'external') as $source) {
			$contacts = $this->project->liste_contact(-1, $source);

			foreach ($contacts as $contact) {
				if ($contact['id'] == $contactid && $contact['code'] == $type) {
					$result = $this->project->delete_contact($contact['rowid']);
					if (!$result) {
						throw new RestException(500, 'Error when deleted the contact');
					}
					break 2;
				}
			}
		}

		return $this->_cleanObjectDatas($this->project);
	}

	/**
	 * Get timespent of a project (from all its tasks)
	 *
	 * @since	23.0.0	Initial implementation
	 * @param int   $id         ID of project
	 * @return array<int,mixed>            Array of timespent objects
	 *
	 * @url GET {id}/timespent
	 *
	 * @throws RestException
	 */
	public function getTimespent($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}

		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}


		$this->project->getLinesArray(DolibarrApiAccess::$user);
		$allTimespent = array();
		foreach ($this->project->lines as $task) {
			$allTimespent[] = $task->getSummaryOfTimeSpent();
			//var_dump($taskTimespent);
			//foreach ($taskTimespent as $time) {
			// $this->_cleanObjectDatas($time);

			//}
		}

		return $allTimespent;
	}
	// TODO
	// getSummaryOfTimeSpent

	/**
	 * Generate an invoice from time spent lines of a project
	 *
	 * Same feature as the mass action "Generate invoice" of the "Time spent" screen of a project.
	 * A draft customer invoice is created for the third party of the project (or lines are added to an existing
	 * draft invoice given by invoice_id), and each time spent line is flagged as invoiced (invoice_id and
	 * invoice_line_id of the time spent line are set), so it is shown as "Billed" and can not be invoiced twice.
	 * All the lines are checked before any change and the whole operation runs in one transaction.
	 * Use GET /tasks/{id}/timespent to get the IDs of the time spent lines (timespent_line_id) and see if they are
	 * already invoiced (timespent_line_invoice_id).
	 *
	 * @param int		$id						ID of project
	 * @param int[]		$timespent_ids			IDs of the time spent lines to invoice. They must be recorded on tasks of this project, on billable tasks, and not already invoiced {@from body} {@required true} {@type int} {@min 1}
	 * @param string	$mode					How to group time into invoice lines: 'onelineperuser' (1 line per user and service), 'onelineperperiod' (1 line per time spent line) or 'onelinepertask' (1 line per task and service) {@from body} {@choice onelineperuser,onelineperperiod,onelinepertask}
	 * @param int		$product_id				ID of the service used to sell the time (its duration and price are used). 0 = no service, the hourly rate of the user or the value recorded with the time is used {@from body}
	 * @param int		$invoice_id				ID of an existing draft invoice of the same third party to add the lines to. 0 = create a new invoice {@from body}
	 * @param string	$date					Date of the new invoice (timestamp or YYYY-MM-DD). Empty = today {@from body}
	 * @param int		$cond_reglement_id		ID of the payment term of the new invoice. 0 = payment term of the third party {@from body}
	 * @param float		$remise_percent			Discount in percent applied to each line {@from body}
	 * @param int		$detail_time_duration	With mode 'onelineperperiod', 1 = add the date and the duration of the time spent into the line description {@from body}
	 * @return array
	 * @phan-return array{invoice_id:int,invoice_ref:string,timespent_ids:int[]}
	 * @phpstan-return array{invoice_id:int,invoice_ref:string,timespent_ids:int[]}
	 *
	 * @throws RestException 400 Bad parameters, no third party on project, or a time spent line that can not be invoiced
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Project not found
	 * @throws RestException 500 Error when generating the invoice
	 *
	 * @url POST {id}/invoicetimespent
	 *
	 * @since 25.0.0 Initial implementation
	 */
	public function invoiceTimespent($id, $timespent_ids, $mode = 'onelineperuser', $product_id = 0, $invoice_id = 0, $date = '', $cond_reglement_id = 0, $remise_percent = 0, $detail_time_duration = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire') || !DolibarrApiAccess::$user->hasRight('facture', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->project->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Project not found');
		}
		if (!DolibarrApi::_checkAccessToResource('project', $this->project->id)) {
			throw new RestException(403, 'Access not allowed for login ' . DolibarrApiAccess::$user->login);
		}
		if (!is_array($timespent_ids) || empty($timespent_ids)) {
			throw new RestException(400, 'timespent_ids field missing or empty');
		}
		if ($invoice_id > 0 && !DolibarrApi::_checkAccessToResource('facture', (int) $invoice_id)) {
			throw new RestException(403, 'Access to invoice not allowed for login ' . DolibarrApiAccess::$user->login);
		}

		$options = array(
			'fk_product' => (int) $product_id,
			'fk_invoice' => (int) $invoice_id,
			'date' => $date,
			'cond_reglement_id' => (int) $cond_reglement_id,
			'remise_percent' => $remise_percent,
			'detail_time_duration' => (int) $detail_time_duration,
		);
		$result = $this->project->generateInvoiceFromTimeSpent(DolibarrApiAccess::$user, $timespent_ids, $mode, $options);
		if ($result < 0) {
			$code = ($result == -4 ? 500 : 400);
			throw new RestException($code, 'Error when generating invoice from time spent: ' . $this->project->errorsToString());
		}

		require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
		$invoice = new Facture($this->db);
		$invoice->fetch($result);

		return array(
			'invoice_id' => (int) $invoice->id,
			'invoice_ref' => (string) $invoice->ref,
			'timespent_ids' => array_values(array_unique(array_map('intval', $timespent_ids))),
		);
	}
}
