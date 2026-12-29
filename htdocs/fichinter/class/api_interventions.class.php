<?php
/* Copyright (C) 2015		Jean-François Ferry		<jfefe@aternatik.fr>
 * Copyright (C) 2016		Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2025-2026	William Mead			<william@m34d.com>
 * Copyright (C) 2025-2026	Charlene Benke			<charlene@patas-monkey.com>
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

/**
 *       \file       htdocs/fichinter/class/api_interventions.class.php
 *       \ingroup    fichinter
 *       \brief      File of API to manage intervention
 */
use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
include_once DOL_DOCUMENT_ROOT."/fichinter/class/fichinterligne.class.php";
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';



/**
 * API class for Interventions
 *
 * @since	7.0.0	Initial implementation
 *
 * @access	protected
 * @class	DolibarrApiAccess {@requires user,external}
 */
class Interventions extends DolibarrApi
{
	/**
	 * @var string[]	Mandatory fields, checked when creating an intervention
	 */
	public static $FIELDS = array(
		'socid',
	);

	/**
	 * @var string[]	Mandatory fields, checked when create and update object
	 */
	public static $FIELDSLINE = array(
		'description',
		'date',
		'duration',
	);

	/**
	 * @var Fichinter {@type fichinter}
	 */
	public $fichinter;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->fichinter = new Fichinter($this->db);
	}

	/**
	 * Get an intervention
	 * Return an array with intervention information
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param	int			$id				ID of intervention (use 0 to get a specimen record)
	 * @param	string		$ref			Ref of object
	 * @param	string		$ref_ext		External reference of object
	 * @param   int         $contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	Object						Cleaned intervention object
	 *
	 * @throws		RestException
	 */
	public function get($id, $ref = '', $ref_ext = '', $contact_list = 1)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0 && $ref == '' && $ref_ext == '') {
			$result = $this->fichinter->initAsSpecimen();
		} else {
			$result = $this->fichinter->fetch($id, $ref, $ref_ext);
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($contact_list > -1) {
			// Add external contacts ids
			$tmparray = $this->fichinter->liste_contact(-1, 'external', $contact_list);
			if (is_array($tmparray)) {
				$this->fichinter->contacts_ids = $tmparray;
			}
			$tmparray = $this->fichinter->liste_contact(-1, 'internal', $contact_list);
			if (is_array($tmparray)) {
				$this->fichinter->contacts_ids_internal = $tmparray;
			}
		}

		$this->fichinter->fetchObjectLinked();

		return $this->_cleanObjectDatas($this->fichinter);
	}

	/**
	 * List interventions
	 *
	 * Get a list of interventions
	 *
	 * @since	7.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param	string	$sortfield				Sort field
	 * @param	string	$sortorder				Sort order
	 * @param	int		$limit					Limit for list
	 * @param	int		$page					Page number
	 * @param	string	$thirdparty_ids			Thirdparty ids to filter orders of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}
	 * @param	string	$sqlfilters				Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param	string	$properties				Restrict the data returned to these properties. Ignored if empty. Comma separated list of property names
	 * @param	string	$contact_type			Type of contacts: thirdparty, internal or external
	 * @param	bool	$pagination_data		If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param	int		$loadlinkedobjects		Load also linked objects
	 * @param	int		$count					Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return	array							Array of order objects
	 * @phan-return array<object>|array{count:int}
	 * @phpstan-return array<object>|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $thirdparty_ids = '', $sqlfilters = '', $properties = '', $contact_type = '', $pagination_data = false, $loadlinkedobjects = 0, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'lire')) {
			throw new RestException(403);
		}

		// liste_contact() only builds a valid query for these sources, any other value broke the SQL
		if ((string) $contact_type !== '' && !in_array($contact_type, array('thirdparty', 'internal', 'external'), true)) {
			throw new RestException(400, "Bad value for parameter contact_type. Expected one of: thirdparty, internal, external");
		}

		global $hookmanager;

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
		$sql .= " FROM ".MAIN_DB_PREFIX."fichinter AS t";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."fichinter_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('fichinter').')';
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

		if ($sqlfilters) {
			$parameters = array('sqlfilters' => $sqlfilters, 'apiroute' => 'interventions', 'apimethod' => __METHOD__);
			$action = 'list';
			$reshook = $hookmanager->executeHooks('printFieldListWhere', $parameters, $this->fichinter, $action); // Note that $action and $object may have been modified by hook
			if ($reshook > 0) {
				$sql = $hookmanager->resPrint;
			} elseif ($reshook == 0) {
				$sql .= $hookmanager->resPrint;
			}

			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		//this query will return total interventions with the filters given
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
				$fichinter_static = new Fichinter($this->db);
				$result_fetch = $fichinter_static->fetch($obj->rowid);
				if ($result_fetch < 0) {
					throw new RestException(500, 'Error when retrieving intervention : '.$fichinter_static->errorsToString());
				}
				if ($result_fetch > 0) {
					if ($contact_type) {
						$fichinter_static->contacts_ids = $fichinter_static->liste_contact(-1, $contact_type, 1);
					}

					if ($loadlinkedobjects) {
						// retrieve linked objects
						$fichinter_static->fetchObjectLinked();
					}

					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($fichinter_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve intervention list : '.$this->db->lasterror());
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
	 * Create an intervention
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param			array	$request_data	Request data
	 * @phan-param		?array<string,string>	$request_data
	 * @phpstan-param	?array<string,string>	$request_data
	 * @return			int						ID of created intervention
	 *
	 * @throws	RestException	400		Mandatory field missing or parameter not allowed
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	500		Error when creating the intervention
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);
		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->fichinter->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				$this->fichinter->fetch_optionals();	// To force the load of the extrafields definition by fetch_name_optionals_label()

				foreach ($value as $index => $val) {
					$this->fichinter->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->fichinter);
				}
				continue;
			}

			$this->fichinter->$field = $this->_checkValForAPI($field, $value, $this->fichinter);
		}

		// Check access also to the project when one was provided into request data
		if ((int) $this->fichinter->fk_project > 0) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->fichinter->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if ($this->fichinter->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, "Error creating intervention", array_merge(array($this->fichinter->error), $this->fichinter->errors));
		}

		return $this->fichinter->id;
	}

	/**
	 * Update intervention general fields (won't touch lines of fichinter)
	 *
	 * @since	22.0.0	Initial implementation
	 *
	 * @param			int		$id				ID of fichinter to update
	 * @param			array	$request_data	Request data
	 * @phan-param		?array<string,string>	$request_data
	 * @phpstan-param	?array<string,string>	$request_data
	 * @return			Object					Updated object
	 *
	 * @throws	RestException	400		Empty request body
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when retrieving or updating the intervention
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Fichinter not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		if (!is_array($request_data) || empty($request_data)) {
			throw new RestException(400, 'A non-empty object of intervention changes is required');
		}
		$previous_project_id = $this->fichinter->fk_project;
		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->fichinter->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}
			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->fichinter->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->fichinter);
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

			$this->fichinter->$field = $this->_checkValForAPI($field, $value, $this->fichinter);
		}

		// Check access also to the new project when it was changed
		if ($this->fichinter->fk_project != $previous_project_id && (int) $this->fichinter->fk_project > 0) {
			if (!DolibarrApi::_checkAccessToResource('project', (int) $this->fichinter->fk_project)) {
				throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
			}
		}

		if ($this->fichinter->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->fichinter->errorsToString());
		}
	}

	/**
	 * Get lines of intervention
	 *
	 * @param int   $id             Id of intervention
	 *
	 * @url	GET {id}/lines
	 *
	 * @return array
	 * @phan-return FichinterLigne[]
	 * @phpstan-return FichinterLigne[]
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when retrieving the intervention
	 */
	public function getLines($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->fichinter->fetch_lines();
		$result = array();
		foreach ($this->fichinter->lines as $line) {
			$result[] = $this->_cleanObjectDatas($line);
		}
		return $result;
	}

	/**
	 * Add a line to an intervention
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param			int		$id				ID of intervention to update
	 * @param			array	$request_data	Request data
	 * @phan-param		?array<string,string>	$request_data
	 * @phpstan-param	?array<string,string>	$request_data
	 *
	 * @url		POST	{id}/lines
	 *
	 * @return	int		ID of the new line
	 *
	 * @throws	RestException	400		Mandatory field missing
	 * @throws	RestException	403		Access denied or intervention not in draft status
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when adding the line
	 */
	public function postLine($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->fichinter->status != Fichinter::STATUS_DRAFT) {
			throw new RestException(403, 'Intervention not in draft status : '.$this->fichinter->getLibStatut(1));
		}

		// Check mandatory fields
		$this->_validateLine($request_data);

		$objectline = new FichinterLigne($this->db);

		if (isset($request_data['caller'])) {
			// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
			$this->fichinter->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
		}

		$desc = $this->_checkValForAPI('description', $request_data['description'], $objectline);
		$date = (int) sanitizeVal($request_data['date'], 'int');
		$duration = (int) sanitizeVal($request_data['duration'], 'int');
		$rang = isset($request_data['rang']) ? (int) sanitizeVal($request_data['rang'], 'int') : -1;

		$array_options = array();
		if (isset($request_data['array_options']) && is_array($request_data['array_options'])) {
			foreach ($request_data['array_options'] as $index => $val) {
				$array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $objectline);
			}
		}

		$updateRes = $this->fichinter->addline(
			DolibarrApiAccess::$user,
			$this->fichinter->id,
			$desc,
			$date,
			$duration,
			$array_options,
			0,
			$rang
		);

		if ($updateRes > 0) {
			return $updateRes;
		} else {
			throw new RestException(500, 'Error when adding line to intervention : '.$this->fichinter->errorsToString());
		}
	}

	/**
	 * Delete an intervention
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param	int		$id		Intervention ID
	 * @return	array
	 * @phan-return array<string,array{code:int,message:string}>
	 * @phpstan-return array<string,array{code:int,message:string}>
	 *
	 * @throws	RestException	403		Access denied
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when deleting the intervention
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'supprimer')) {
			throw new RestException(403);
		}
		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->fichinter->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete intervention : '.$this->fichinter->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Intervention deleted'
			)
		);
	}

	/**
	 * Validate an intervention
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 * {
	 *   "notrigger": 0
	 * }
	 *
	 * @since	7.0.0	Initial implementation
	 *
	 * @param	int		$id				Intervention ID
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
	 *
	 * @url		POST	{id}/validate
	 *
	 * @return	Object
	 *
	 * @throws	RestException	304		Intervention already validated
	 * @throws	RestException	403		Access denied or intervention not in draft status
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when validating the intervention
	 */
	public function validate($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->fichinter->setValid(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			if ($this->fichinter->status == Fichinter::STATUS_VALIDATED) {
				throw new RestException(304, 'Error nothing done. May be object is already validated');
			}
			throw new RestException(403, 'Intervention not in draft status : '.$this->fichinter->getLibStatut(1));
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when validating Intervention: '.$this->fichinter->errorsToString());
		}

		$this->fichinter->fetchObjectLinked();

		return $this->_cleanObjectDatas($this->fichinter);
	}

	/**
	 * Close an intervention
	 *
	 * If you get a bad value for param notrigger check, provide this in body
	 *  {
	 *    "notrigger": 0
	 *  }
	 *
	 * @since	7.0.0	Initial implementation
	 * @since	23.0.0	Added notrigger parameter
	 *
	 * @param	int		$id				Intervention ID
	 * @param	int		$notrigger		1=Does not execute triggers, 0= execute triggers {@required true}
	 *
	 * @url		POST	{id}/close
	 *
	 * @return	Object
	 *
	 * @throws	RestException	304		Intervention already closed
	 * @throws	RestException	403		Access denied or intervention in draft status
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when closing the intervention
	 */
	public function close($id, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('fichinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->fichinter->setClose(DolibarrApiAccess::$user, $notrigger);
		if ($result == 0) {
			if ($this->fichinter->status == Fichinter::STATUS_CLOSED) {
				throw new RestException(304, 'Error nothing done. May be object is already closed');
			}
			throw new RestException(403, 'Intervention in draft status, it must be validated before being closed');
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when closing Intervention: '.$this->fichinter->errorsToString());
		}

		$this->fichinter->fetchObjectLinked();

		return $this->_cleanObjectDatas($this->fichinter);
	}


	/**
	 * Delete the line of the intervention
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id			ID of the intervention
	 * @param	int		$lineid		ID of the line to delete
	 * @return	Object				Object with cleaned properties
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 *
	 * @url DELETE /{id}/lines/{lineid}
	 */
	public function deleteLine($id, $lineid)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->fichinter->status != 0) {
			throw new RestException(403, 'Intervention not in draft status : '.$this->fichinter->getLibStatut(1));
		}

		$objectline = new FichinterLigne($this->db);
		if ($objectline->fetch($lineid) <= 0) {
			throw new RestException(404, 'Intervention line not found');
		}
		if ($objectline->fk_fichinter != $this->fichinter->id) {
			throw new RestException(403, 'Line does not belong to this intervention');
		}

		$updateRes = $objectline->deleteLine(DolibarrApiAccess::$user);

		if ($updateRes >= 0) {
			$result = $this->fichinter->fetch($id);
			if ($result > 0) {
				return $this->_cleanObjectDatas($this->fichinter);
			} else {
				throw new RestException(500, $this->fichinter->errorsToString());
			}
		} else {
			throw new RestException(500, $objectline->errorsToString());
		}
	}

	/**
	 * Sets an intervention as draft
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id			ID of intervention
	 *
	 * @return	Object				Object with cleaned properties
	 *
	 * @url		POST	{id}/settodraft
	 *
	 * @throws	RestException	304		Intervention already in draft status
	 * @throws	RestException	403		Access denied or intervention not in validated status
	 * @throws	RestException	404		Intervention not found
	 * @throws	RestException	500		Error when setting the intervention to draft
	 */
	public function settodraft($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403, "Insufficiant rights");
		}
		// Same permission as the "Modify" button of the intervention card
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !DolibarrApiAccess::$user->hasRight('ficheinter', 'ficheinter_advance', 'unvalidate')) {
			throw new RestException(403, "Insufficiant rights");
		}
		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->fichinter->setDraft(DolibarrApiAccess::$user);
		if ($result == 0) {
			if ($this->fichinter->status == Fichinter::STATUS_DRAFT) {
				throw new RestException(304, 'Nothing done. Intervention is already in draft status');
			}
			throw new RestException(403, 'Intervention not in validated status : '.$this->fichinter->getLibStatut(1));
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when setting intervention to draft: '.$this->fichinter->errorsToString());
		}

		$this->fichinter->fetchObjectLinked();
		return $this->_cleanObjectDatas($this->fichinter);
	}

	/**
	 * Adds a contact to an interventional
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
	 * @throws RestException 400 Contact already linked with this type, or type of contact not valid
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function addContact($id, $fk_socpeople, $type_contact, $source, $notrigger = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403);
		}
		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Interventional not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->fichinter->add_contact($fk_socpeople, $type_contact, $source, $notrigger);
		if ($result < 0) {
			throw new RestException(500, 'Error : '.$this->fichinter->errorsToString());
		}
		if ($result == 0) {
			// add_contact() returns 0 both when the contact is already linked with this type and when the type code is not valid
			throw new RestException(400, 'Contact='.$fk_socpeople.' is already linked to the intervention='.$id.' as source='.$source.' and type='.$type_contact.', or this type is not valid');
		}

		$result = $this->fichinter->fetch($id);
		if ($result <= 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		}

		return $this->_cleanObjectDatas($this->fichinter);
	}

	/**
	 * Get contacts of given interventional
	 *
	 * Return an array with contact information
	 *
	 * @param	int					$id			ID of interventional
	 * @param	string				$type		Type of the interventional
	 * @param	string				$source		Source of the contact (internal, external)
	 * @return	array<int,mixed>				Object with cleaned properties
	 *
	 * @url	GET {id}/contacts
	 *
	 * @throws	RestException
	 */
	public function getContacts($id, $type = '', $source = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'lire')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Interventional not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if (empty($source) || $source == 'external') {
			$contacts = $this->fichinter->liste_contact(-1, 'external', 0, $type);
		} else {
			$contacts = array();
		}
		if (empty($source) || $source == 'internal') {
			$socpeoples = $this->fichinter->liste_contact(-1, 'internal', 0, $type);
		} else {
			$socpeoples = array();
		}
		if (!is_array($contacts) || !is_array($socpeoples)) {
			throw new RestException(500, 'Error when reading contacts: '.$this->fichinter->errorsToString());
		}

		$contacts = array_merge($contacts, $socpeoples);

		return $contacts;
	}


	/**
	 * Delete a contact type of given interventional
	 *
	 * @param	int    				$id             Id of interventional to update
	 * @param	int    				$contactid      Row key of the contact in the array contact_ids.
	 * @param	string 				$type           Type of the contact (BILLING, SHIPPING, CUSTOMER).
	 * @return	Object								Object deleted
	 *
	 * @url	DELETE {id}/contact/{contactid}/{type}
	 *
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function deleteContact($id, $contactid, $type)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);

		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Interventional not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		$found = false;
		foreach (array('internal', 'external') as $source) {
			$contacts = $this->fichinter->liste_contact(-1, $source);
			if (!is_array($contacts)) {
				throw new RestException(500, 'Error when reading contacts: '.$this->fichinter->errorsToString());
			}

			foreach ($contacts as $contact) {
				if ($contact['id'] == $contactid && $contact['code'] == $type) {
					$found = true;
					$result = $this->fichinter->delete_contact($contact['rowid']);
					if ($result < 0) {
						throw new RestException(500, 'Error when deleted the contact');
					}
				}
			}
		}
		if (!$found) {
			throw new RestException(404, 'Contact not found');
		}

		$result = $this->fichinter->fetch($id);
		if ($result <= 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		}

		return $this->_cleanObjectDatas($this->fichinter);
	}

	/**
	 * Update a line of an intervention
	 *
	 * @since	23.0.0	Initial implementation
	 *
	 * @param	int		$id					ID of intervention to update
	 * @param	int		$lineid				ID of line to update
	 * @param	array	$request_data		Intervention line data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return	Object						Object with cleaned properties
	 *
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500
	 *
	 * @url PUT /{id}/lines/{lineid}
	 */
	public function putLine($id, $lineid, $request_data)
	{
		if (!DolibarrApiAccess::$user->hasRight('ficheinter', 'creer')) {
			throw new RestException(403);
		}

		$result = $this->fichinter->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when retrieving intervention : '.$this->fichinter->errorsToString());
		} elseif ($result == 0) {
			throw new RestException(404, 'Intervention not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ficheinter', $this->fichinter->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->fichinter->status != 0) {
			throw new RestException(403, 'Intervention not in draft status : '.$this->fichinter->getLibStatut(1));
		}

		$objectline = new FichinterLigne($this->db);
		if ($objectline->fetch($lineid) <= 0) {
			throw new RestException(404, 'Intervention line not found');
		}
		if ($objectline->fk_fichinter != $this->fichinter->id) {
			throw new RestException(403, 'Line does not belong to this intervention');
		}
		$request_data = (object) $request_data;

		if (isset($request_data->desc) || isset($request_data->description)) {
			$objectline->desc = sanitizeVal($request_data->desc ?? $request_data->description, 'restricthtml');
		}
		if (isset($request_data->date)) {
			$objectline->date = (int) sanitizeVal($request_data->date);
		}
		if (isset($request_data->duration)) {
			$objectline->duration = (int) sanitizeVal($request_data->duration);
		}
		if (isset($request_data->rang)) {
			$objectline->rang = (int) sanitizeVal($request_data->rang);
		}

		$updateRes = $objectline->update(DolibarrApiAccess::$user);

		if ($updateRes >= 0) {
			$result = $this->fichinter->fetch($id);
			if ($result > 0) {
				return $this->_cleanObjectDatas($this->fichinter);
			} else {
				throw new RestException(500, $this->fichinter->errorsToString());
			}
		} else {
			throw new RestException(500, $objectline->errorsToString());
		}
	}


	/**
	 * Validate fields before creating an intervention
	 *
	 * @param ?array<null|int|float|string> $data   Data to validate
	 * @return array<string,null|int|float|string>
	 *
	 * @throws RestException
	 */
	private function _validate($data)
	{
		$fichinter = array();
		foreach (Interventions::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$fichinter[$field] = $data[$field];
		}
		return $fichinter;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object data
	 * @phpstan-template T
	 *
	 * @param	Object	$object		Object to clean
	 * @return	Object				Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		unset($object->labelStatus);
		unset($object->labelStatusShort);

		return $object;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,null|int|float|string>   $data   Data to validate
	 * @return array<string,null|int|float|string>          Return array with validated mandatory fields and their value
	 *
	 * @throws RestException
	 */
	private function _validateLine($data)
	{
		if ($data === null) {
			$data = array();
		}
		$fichinter = array();
		foreach (Interventions::$FIELDSLINE as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$fichinter[$field] = $data[$field];
		}
		return $fichinter;
	}
}
