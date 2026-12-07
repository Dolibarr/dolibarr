<?php
/* Copyright (C) 2015       Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2024       Jose Martinez           <jose.martinez@pichinov.com>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025       MDW                     <mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025       Charlene Benke          <charlene@patas-monkey.com>
 * Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
 * Copyright (C) 2026       William Mead            <william@m34d.com>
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

require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/client.class.php';
require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';

require_once DOL_DOCUMENT_ROOT.'/adherents/class/api_members.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/api_products.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/api_contacts.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/api_thirdparties.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/api_projects.class.php';
require_once DOL_DOCUMENT_ROOT.'/ticket/class/api_tickets.class.php';

/**
 * API class for categories
 *
 * @since	5.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Categories extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'label',
		'type'
	);

	/**
	 * @var Categorie {@type Categorie}
	 */
	public $category;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;

		$this->db = $db;
		$this->category = new Categorie($this->db);
	}

	/**
	 * Get properties of a category object
	 *
	 * Return an array with category information
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	11.0.0	Added include_childs parameter
	 *
	 * @param	int		$id ID of category (use 0 to get a specimen record)
	 * @param	bool	$include_childs Include child categories list (true or false)
	 * @return	array   Data without useless information
	 * @phan-return Categorie
	 * @phpstan-return Categorie
	 *
	 * @throws	RestException
	 */
	public function get($id, $include_childs = false)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if ($id == 0) {
			$result = $this->category->initAsSpecimen();
		} else {
			$result = $this->category->fetch($id);
		}
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($include_childs && $id > 0) {
			$cats = $this->category->get_filles();
			if (!is_array($cats)) {
				throw new RestException(500, 'Error when fetching child categories', array_merge(array($this->category->error), $this->category->errors));
			}
			$this->category->childs = array();
			foreach ($cats as $cat) {
				$this->category->childs[] = $this->_cleanObjectDatas($cat);
			}
		}

		return $this->_cleanObjectDatas($this->category);
	}

	/**
	 * List categories
	 *
	 * Get a list of categories according to filters
	 *
	 * @since	5.0.0	Initial implementation
	 * @since	19.0.0	Added properties parameter
	 * @since	25.0.0	Added pagination_data parameter
	 * @since	25.0.0	Parameter count
	 *
	 * @param string	$sortfield	Sort field
	 * @param string	$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 * @param string	$type		Type of category ('member', 'customer', 'supplier', 'product', 'contact', 'actioncomm')
	 * @param string    $sqlfilters Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101')"
	 * @param string    $properties	Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param bool		$pagination_data	If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 * @return array                Array of category objects
	 * @phan-return Categorie[]|array{data:Categorie[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return Categorie[]|array{data:Categorie[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 *
	 * @throws RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $type = '', $sqlfilters = '', $properties = '', $pagination_data = false, $count = 0)
	{
		$obj_ret = array();

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."categorie AS t LEFT JOIN ".MAIN_DB_PREFIX."categories_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('category').')';
		if (!empty($type)) {
			$category_static = new Categorie($this->db);
			if (is_numeric($type)) {
				$sql .= ' AND t.type = '.((int) $type);
			} else {
				$sql .= ' AND t.type = '.((int) (array_key_exists($type, $category_static->MAP_ID) ? $category_static->MAP_ID[$type] : -1));
			}
		}

		// Add sql filters
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}

		//this query will return total categories with the filters given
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
				$category_static = new Categorie($this->db);
				if ($category_static->fetch($obj->rowid)) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($category_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve category list : '.$this->db->lasterror());
		}

		//if $pagination_data is true the response will contain element data with all values and element pagination with pagination data(total,page,limit)
		if ($pagination_data) {
			$totalsResult = $this->db->query($sqlTotals);
			if (!$totalsResult) {
				throw new RestException(503, 'Error when retrieve category list total : '.$this->db->lasterror());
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
	 * List categories types
	 *
	 * Get a list of type of categories according to filters
	 *
	 * @since	24.0.0	Initial implementation
	 *
	 * @return array<string, string> Array of category types
	 * @url GET /types
	 *
	 * @throws RestException
	 */
	public function getTypes()
	{

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		return Categorie::$MAP_TYPE_TITLE_AREA;
	}

	/**
	 * Create category object
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param array $request_data   Request data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return int  ID of category
	 *
	 * @throws	RestException	409	A category with this label already exists at the same level for this type
	 */
	public function post($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'creer')) {
			throw new RestException(403);
		}

		// Check mandatory fields (throw an exception if wrong)
		$this->_validate($request_data);

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->category->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'type') {
				$this->category->type = $this->_getTypeId($value);
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				$this->category->fetch_optionals();	// To force the load of the extrafields definition by fetch_name_optionals_label()

				foreach ($value as $index => $val) {
					$this->category->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->category);
				}
				continue;
			}

			$this->category->$field = $this->_checkValForAPI($field, $value, $this->category);
		}
		$result = $this->category->create(DolibarrApiAccess::$user);
		if ($result == -4) {
			throw new RestException(409, 'A category with this label already exists at the same level for this type');
		} elseif ($result < 0) {
			throw new RestException(500, 'Error when creating category', array_merge(array($this->category->error), $this->category->errors));
		}
		return $this->category->id;
	}

	/**
	 * Update category
	 *
	 * The type of a category cannot be changed. A 'type' field is accepted only if it matches the current type.
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param 	int   		$id             Id of category to update
	 * @param 	array 		$request_data   Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 * @phan-return Categorie
	 * @phpstan-return Categorie
	 *
	 * @throws	RestException	409	A category with this label already exists at the same level for this type
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'creer')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		foreach ($request_data as $field => $value) {
			if ($field == 'id') {
				continue;
			}
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->category->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'type') {
				$type_id = $this->_getTypeId($value);
				if ((string) (int) $type_id !== (string) (int) $this->category->type) {
					throw new RestException(400, 'The type of a category cannot be changed');
				}
				$this->category->type = $type_id;
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->category->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->category);
				}
				continue;
			}

			$this->category->$field = $this->_checkValForAPI($field, $value, $this->category);
		}

		$result = $this->category->update(DolibarrApiAccess::$user);
		if ($result > 0) {
			return $this->get($id);
		} elseif ($result == -3) {
			throw new RestException(409, 'A category with this label already exists at the same level for this type');
		} else {
			throw new RestException(500, $this->category->errorsToString());
		}
	}

	/**
	 * Delete category
	 *
	 * @since	5.0.0	Initial implementation
	 *
	 * @param 	int 	$id   Category ID
	 * @return 	array
	 *
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'supprimer')) {
			throw new RestException(403);
		}
		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->category->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when delete category : ' . $this->category->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Category deleted'
			)
		);
	}

	/**
	 * List categories of an object
	 *
	 * Get the list of categories linked to an object
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int       $id         Object ID
	 * @param string	$type		Type of category ('member', 'customer', 'supplier', 'product', 'contact', 'project', 'actioncomm')
	 * @param string	$sortfield	Sort field
	 * @param string	$sortorder	Sort order
	 * @param int		$limit		Limit for list
	 * @param int		$page		Page number
	 * @return array                Array of category objects
	 * @phan-return array<int,array{id:int,fk_parent:int,label:string,description:string,color:string,position:int,socid:int,type:string,entity:int,array_options:array<string,mixed>,visible:int,ref_ext:string,multilangs?:array<string,array{label:string,description:string,note?:string}>}>
	 * @phpstan-return array<int,array{id:int,fk_parent:int,label:string,description:string,color:string,position:int,socid:int,type:string,entity:int,array_options:array<string,mixed>,visible:int,ref_ext:string,multilangs?:array<string,array{label:string,description:string,note?:string}>}>
	 *
	 * @throws RestException
	 *
	 * @url GET /object/{type}/{id}
	 */
	public function getListForObject($id, $type, $sortfield = "s.rowid", $sortorder = 'ASC', $limit = 0, $page = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (!in_array($type, [
			Categorie::TYPE_PRODUCT,
			Categorie::TYPE_CONTACT,
			Categorie::TYPE_CUSTOMER,
			Categorie::TYPE_SUPPLIER,
			Categorie::TYPE_MEMBER,
			Categorie::TYPE_PROJECT,
			Categorie::TYPE_KNOWLEDGEMANAGEMENT,
			Categorie::TYPE_ACTIONCOMM,
			Categorie::TYPE_USER,
			Categorie::TYPE_WAREHOUSE,
			Categorie::TYPE_TICKET,
			Categorie::TYPE_FICHINTER
		])) {
			throw new RestException(400, "this type is not recognized yet.");
		}

		if ($type == Categorie::TYPE_PRODUCT && !DolibarrApiAccess::$user->hasRight('produit', 'lire') && !DolibarrApiAccess::$user->hasRight('service', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_CONTACT && !DolibarrApiAccess::$user->hasRight('societe', 'contact', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_CUSTOMER && !DolibarrApiAccess::$user->hasRight('societe', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_SUPPLIER && !DolibarrApiAccess::$user->hasRight('societe', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_MEMBER && !DolibarrApiAccess::$user->hasRight('adherent', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_PROJECT && !DolibarrApiAccess::$user->hasRight('projet', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_KNOWLEDGEMANAGEMENT && !DolibarrApiAccess::$user->hasRight('knowledgemanagement', 'knowledgerecord', 'read')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_ACTIONCOMM && !DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'read')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_FICHINTER && !DolibarrApiAccess::$user->hasRight('ficheinter', 'lire')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_TICKET && !DolibarrApiAccess::$user->hasRight('ticket', 'read')) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_USER && !DolibarrApiAccess::$user->hasRight('user', 'user', 'lire') && empty(DolibarrApiAccess::$user->admin)) {
			throw new RestException(403);
		} elseif ($type == Categorie::TYPE_WAREHOUSE && !DolibarrApiAccess::$user->hasRight('stock', 'lire')) {
			throw new RestException(403);
		}

		// Check the user can access the object, with the same restrictions as on its own API
		if ($type == Categorie::TYPE_PRODUCT) {
			$allowed = DolibarrApi::_checkAccessToResource('product', $id);
		} elseif ($type == Categorie::TYPE_CUSTOMER || $type == Categorie::TYPE_SUPPLIER) {
			$allowed = DolibarrApi::_checkAccessToResource('societe', $id);
		} elseif ($type == Categorie::TYPE_CONTACT) {
			$allowed = DolibarrApi::_checkAccessToResource('contact', $id, 'socpeople&societe');
		} elseif ($type == Categorie::TYPE_MEMBER) {
			$allowed = DolibarrApi::_checkAccessToResource('adherent', $id);
		} elseif ($type == Categorie::TYPE_PROJECT) {
			$allowed = DolibarrApi::_checkAccessToResource('project', $id);
		} elseif ($type == Categorie::TYPE_KNOWLEDGEMANAGEMENT) {
			$allowed = DolibarrApi::_checkAccessToResource('knowledgerecord', $id, 'knowledgemanagement_knowledgerecord');
		} elseif ($type == Categorie::TYPE_ACTIONCOMM) {
			$allowed = DolibarrApi::_checkAccessToResource('agenda', $id, 'actioncomm', '', 'fk_soc', 'id');
		} elseif ($type == Categorie::TYPE_FICHINTER) {
			$allowed = DolibarrApi::_checkAccessToResource('fichinter', $id);
		} elseif ($type == Categorie::TYPE_TICKET) {
			$allowed = DolibarrApi::_checkAccessToResource('ticket', $id);
		} elseif ($type == Categorie::TYPE_USER) {
			$allowed = DolibarrApi::_checkAccessToResource('user', $id, 'user');
		} elseif ($type == Categorie::TYPE_WAREHOUSE) {
			$allowed = DolibarrApi::_checkAccessToResource('stock', $id, 'entrepot');
		} else {
			$allowed = false;
		}
		if (!$allowed) {
			throw new RestException(403, 'Access to '.$type.' '.((int) $id).' not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$categories = $this->category->getListForItem($id, $type, $sortfield, $sortorder, $limit, $page);

		if (!is_array($categories)) {
			throw new RestException(503, 'Error when fetching object categories', array_merge(array($this->category->error), $this->category->errors));
		}
		return $categories;
	}

	/**
	 * Link an object to a category by id
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int $id  ID of category
	 * @param string   $type Type of category ('member', 'customer', 'supplier', 'product', 'contact', 'actioncomm')
	 * @param int      $object_id ID of object
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * @throws RestException
	 *
	 * @url POST {id}/objects/{type}/{object_id}
	 */
	public function linkObjectById($id, $type, $object_id)
	{
		if (empty($type) || empty($object_id)) {
			throw new RestException(400, 'The "type" and "object_id" parameters are required.');
		}

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// An object can only be linked to a category of its own type
		$typeid = -1;
		foreach ($this->category->getMapList() as $map) {
			if ($map['code'] === $type) {
				$typeid = (int) $map['id'];
				break;
			}
		}
		if ($typeid < 0 || $typeid !== (int) $this->category->type) {
			throw new RestException(400, 'The category '.((int) $this->category->id).' is not a category of type '.$type);
		}

		if ($type === Categorie::TYPE_PRODUCT) {
			if (!DolibarrApiAccess::$user->hasRight('produit', 'creer') && !DolibarrApiAccess::$user->hasRight('service', 'creer')) {
				throw new RestException(403);
			}
			$object = new Product($this->db);
		} elseif ($type === Categorie::TYPE_CUSTOMER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_SUPPLIER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_CONTACT) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'contact', 'creer')) {
				throw new RestException(403);
			}
			$object = new Contact($this->db);
		} elseif ($type === Categorie::TYPE_MEMBER) {
			if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
				throw new RestException(403);
			}
			$object = new Adherent($this->db);
		} elseif ($type === Categorie::TYPE_ACTIONCOMM) {
			if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create')) {
				throw new RestException(403);
			}
			$object = new ActionComm($this->db);
		} elseif ($type === Categorie::TYPE_PROJECT) {
			if (!DolibarrApiAccess:: $user->hasRight('projet', 'creer')) {
				throw new RestException(403);
			}
			$object = new Project($this->db);
		} else {
			throw new RestException(400, "this type is not recognized yet.");
		}

		$result = $object->fetch($object_id);
		if ($result > 0) {
			$this->_checkAccessToLinkedObject($type, $object);
			$result = $this->category->add_type($object, $type);
			if ($result < 0) {
				if ($this->category->error != 'DB_ERROR_RECORD_ALREADY_EXISTS') {
					throw new RestException(500, 'Error when linking object', array_merge(array($this->category->error), $this->category->errors));
				}
			}
		} elseif ($result == 0) {
			throw new RestException(404, 'object not found');
		} else {
			throw new RestException(500, 'Error when fetching object', array_merge(array($object->error), $object->errors));
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Objects successfully linked to the category'
			)
		);
	}

	/**
	 * Link an object to a category by ref
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int 		$id  		ID of category
	 * @param string   	$type 		Type of category ('member', 'customer', 'supplier', 'product', 'contact')
	 * @param string   	$object_ref Reference of object (product, thirdparty, member, ...). For a contact, its external reference (ref_ext)
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * @throws RestException
	 *
	 * @url POST {id}/objects/{type}/ref/{object_ref}
	 */
	public function linkObjectByRef($id, $type, $object_ref)
	{
		if (empty($type) || empty($object_ref)) {
			throw new RestException(400, 'The "type" and "object_ref" parameters are required.');
		}

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// An object can only be linked to a category of its own type
		$typeid = -1;
		foreach ($this->category->getMapList() as $map) {
			if ($map['code'] === $type) {
				$typeid = (int) $map['id'];
				break;
			}
		}
		if ($typeid < 0 || $typeid !== (int) $this->category->type) {
			throw new RestException(400, 'The category '.((int) $this->category->id).' is not a category of type '.$type);
		}

		if ($type === Categorie::TYPE_PRODUCT) {
			if (!DolibarrApiAccess::$user->hasRight('produit', 'creer') && !DolibarrApiAccess::$user->hasRight('service', 'creer')) {
				throw new RestException(403);
			}
			$object = new Product($this->db);
		} elseif ($type === Categorie::TYPE_CUSTOMER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_SUPPLIER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_CONTACT) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'contact', 'creer')) {
				throw new RestException(403);
			}
			$object = new Contact($this->db);
		} elseif ($type === Categorie::TYPE_MEMBER) {
			if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
				throw new RestException(403);
			}
			$object = new Adherent($this->db);
		} elseif ($type === Categorie::TYPE_ACTIONCOMM) {
			if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create')) {
				throw new RestException(403);
			}
			$object = new ActionComm($this->db);
		} else {
			throw new RestException(400, "this type is not recognized yet.");
		}

		if ($object instanceof Contact) {
			// Contacts have no ref, so they are found by their external ref (ref_ext)
			$result = $object->fetch(0, null, (string) $object_ref);
		} else {
			$result = $object->fetch(0, (string) $object_ref);
		}
		if ($result > 0) {
			$this->_checkAccessToLinkedObject($type, $object);
			$result = $this->category->add_type($object, $type);
			if ($result < 0) {
				if ($this->category->error != 'DB_ERROR_RECORD_ALREADY_EXISTS') {
					throw new RestException(500, 'Error when linking object', array_merge(array($this->category->error), $this->category->errors));
				}
			}
		} elseif ($result == 0) {
			throw new RestException(404, 'object not found');
		} else {
			throw new RestException(500, 'Error when fetching object', array_merge(array($object->error), $object->errors));
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Objects successfully linked to the category'
			)
		);
	}

	/**
	 * Unlink an object from a category by id
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int      $id        ID of category
	 * @param string   $type      Type of category ('member', 'customer', 'supplier', 'product', 'contact', 'actioncomm')
	 * @param int      $object_id ID of the object
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * @throws RestException
	 *
	 * @url DELETE {id}/objects/{type}/{object_id}
	 */
	public function unlinkObjectById($id, $type, $object_id)
	{
		if (empty($type) || empty($object_id)) {
			throw new RestException(400, 'The "type" and "object_id" parameters are required.');
		}

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// An object can only be unlinked from a category of its own type
		$typeid = -1;
		foreach ($this->category->getMapList() as $map) {
			if ($map['code'] === $type) {
				$typeid = (int) $map['id'];
				break;
			}
		}
		if ($typeid < 0 || $typeid !== (int) $this->category->type) {
			throw new RestException(400, 'The category '.((int) $this->category->id).' is not a category of type '.$type);
		}

		if ($type === Categorie::TYPE_PRODUCT) {
			if (!DolibarrApiAccess::$user->hasRight('produit', 'creer') && !DolibarrApiAccess::$user->hasRight('service', 'creer')) {
				throw new RestException(403);
			}
			$object = new Product($this->db);
		} elseif ($type === Categorie::TYPE_CUSTOMER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_SUPPLIER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_CONTACT) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'contact', 'creer')) {
				throw new RestException(403);
			}
			$object = new Contact($this->db);
		} elseif ($type === Categorie::TYPE_MEMBER) {
			if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
				throw new RestException(403);
			}
			$object = new Adherent($this->db);
		} elseif ($type === Categorie::TYPE_ACTIONCOMM) {
			if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create')) {
				throw new RestException(403);
			}
			$object = new ActionComm($this->db);
		} else {
			throw new RestException(400, "this type is not recognized yet.");
		}

		$result = $object->fetch((int) $object_id);
		if ($result > 0) {
			$this->_checkAccessToLinkedObject($type, $object);
			$result = $this->category->del_type($object, $type);
			if ($result < 0) {
				throw new RestException(500, 'Error when unlinking object', array_merge(array($this->category->error), $this->category->errors));
			}
		} elseif ($result == 0) {
			throw new RestException(404, 'object not found');
		} else {
			throw new RestException(500, 'Error when fetching object', array_merge(array($object->error), $object->errors));
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Objects successfully unlinked from the category'
			)
		);
	}

	/**
	 * Unlink an object from a category by ref
	 *
	 * @since	11.0.0	Initial implementation
	 *
	 * @param int      $id         	ID of category
	 * @param string   $type 		Type  of category ('member', 'customer', 'supplier', 'product', 'contact', 'actioncomm')
	 * @param string   $object_ref 	Reference of the object (product, thirdparty, member, ...). For a contact, its external reference (ref_ext)
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 * @throws RestException
	 *
	 * @url DELETE {id}/objects/{type}/ref/{object_ref}
	 */
	public function unlinkObjectByRef($id, $type, $object_ref)
	{
		if (empty($type) || empty($object_ref)) {
			throw new RestException(400, 'The "type" and "object_ref" parameters are required.');
		}

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// An object can only be unlinked from a category of its own type
		$typeid = -1;
		foreach ($this->category->getMapList() as $map) {
			if ($map['code'] === $type) {
				$typeid = (int) $map['id'];
				break;
			}
		}
		if ($typeid < 0 || $typeid !== (int) $this->category->type) {
			throw new RestException(400, 'The category '.((int) $this->category->id).' is not a category of type '.$type);
		}

		if ($type === Categorie::TYPE_PRODUCT) {
			if (!DolibarrApiAccess::$user->hasRight('produit', 'creer') && !DolibarrApiAccess::$user->hasRight('service', 'creer')) {
				throw new RestException(403);
			}
			$object = new Product($this->db);
		} elseif ($type === Categorie::TYPE_CUSTOMER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_SUPPLIER) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'creer')) {
				throw new RestException(403);
			}
			$object = new Societe($this->db);
		} elseif ($type === Categorie::TYPE_CONTACT) {
			if (!DolibarrApiAccess::$user->hasRight('societe', 'contact', 'creer')) {
				throw new RestException(403);
			}
			$object = new Contact($this->db);
		} elseif ($type === Categorie::TYPE_MEMBER) {
			if (!DolibarrApiAccess::$user->hasRight('adherent', 'creer')) {
				throw new RestException(403);
			}
			$object = new Adherent($this->db);
		} elseif ($type === Categorie::TYPE_ACTIONCOMM) {
			if (!DolibarrApiAccess::$user->hasRight('agenda', 'allactions', 'create')) {
				throw new RestException(403);
			}
			$object = new ActionComm($this->db);
		} else {
			throw new RestException(400, "this type is not recognized yet.");
		}

		if ($object instanceof Contact) {
			// Contacts have no ref, so they are found by their external ref (ref_ext)
			$result = $object->fetch(0, null, (string) $object_ref);
		} else {
			$result = $object->fetch(0, (string) $object_ref);
		}
		if ($result > 0) {
			$this->_checkAccessToLinkedObject($type, $object);
			$result = $this->category->del_type($object, $type);
			if ($result < 0) {
				throw new RestException(500, 'Error when unlinking object', array_merge(array($this->category->error), $this->category->errors));
			}
		} elseif ($result == 0) {
			throw new RestException(404, 'object not found');
		} else {
			throw new RestException(500, 'Error when fetching object', array_merge(array($object->error), $object->errors));
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Objects successfully unlinked from the category'
			)
		);
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Categorie  $object  Object to clean
	 * @return  Object     			Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		// Remove fields not relevant to categories
		unset($object->MAP_ID);
		unset($object->MAP_CAT_FK);
		unset($object->MAP_CAT_TABLE);
		unset($object->MAP_OBJ_CLASS);
		unset($object->MAP_OBJ_TABLE);
		unset($object->country);
		unset($object->country_id);
		unset($object->country_code);
		unset($object->total_ht);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);
		unset($object->total_tva);

		unset($object->multicurrency_tx);
		unset($object->multicurrency_code);
		unset($object->multicurrency_total_ht);
		unset($object->multicurrency_total_localtax1);
		unset($object->multicurrency_total_localtax2);
		unset($object->multicurrency_total_ttc);
		unset($object->multicurrency_total_tva);

		unset($object->lines);
		unset($object->civility_id);
		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->shipping_method_id);
		unset($object->fk_delivery_address);
		unset($object->demand_reason_id);
		unset($object->transport_mode_id);
		unset($object->shipping_method);
		unset($object->cond_reglement);
		unset($object->cond_reglement_id);
		unset($object->mode_reglement_id);
		unset($object->barcode_type_coder);
		unset($object->barcode_type_label);
		unset($object->barcode_type_code);
		unset($object->barcode_type);
		unset($object->canvas);
		unset($object->cats);
		unset($object->motherof);
		unset($object->context);
		unset($object->socid);
		unset($object->thirdparty);
		unset($object->contact);
		unset($object->contact_id);
		unset($object->user);
		unset($object->fk_account);
		unset($object->fk_project);
		unset($object->note);
		unset($object->statut);
		unset($object->actiontypecode);
		unset($object->date_cloture);
		unset($object->user_closing_id);
		unset($object->totalpaid);
		unset($object->totalpaid_multicurrency);
		unset($object->warehouse_id);
		unset($object->state_id);
		unset($object->region_id);

		return $object;
	}

	/**
	 * Validate fields before create or update object
	 *
	 * @param ?array<string,string>    $data	Data to validate
	 * @return array<string,string>				Return array with validated mandatory fields and their value
	 *
	 * @throws RestException
	 */
	private function _validate($data)
	{
		if ($data === null) {
			$data = array();
		}
		$category = array();
		foreach (Categories::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$category[$field] = $data[$field];
		}
		return $category;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Get the id of a category type from a type id or a type code.
	 * The generic field check can't be used: as the type field is an integer, it empties a type code.
	 *
	 * @param	mixed	$type	Type id or type code (see Categorie::$MAP_ID, completed by modules)
	 * @return	string			Type id
	 * @throws	RestException	400
	 */
	private function _getTypeId($type)
	{
		// phpcs:enable
		$map_id = $this->category->getMapId();

		if (is_numeric($type) && in_array($type, $map_id)) {
			return (string) (int) $type;
		}
		if (is_string($type) && array_key_exists($type, $map_id)) {
			return (string) $map_id[$type];
		}

		throw new RestException(400, "this type is not recognized yet.");
	}

	/**
	 * Get the list of objects in a category.
	 *
	 * @since	10.0.0	Initial implementation
	 *
	 * @param int        $id         ID of category
	 * @param string     $type       Type of object ('member', 'customer', 'supplier', 'product', 'contact', 'project', 'ticket')
	 * @param int        $onlyids    Return only ids of objects (consume less memory)
	 *
	 * @return mixed
	 *
	 * @url GET {id}/objects
	 */
	public function getObjects($id, $type, $onlyids = 0)
	{
		dol_syslog("getObjects($id, $type, $onlyids)", LOG_DEBUG);

		if (!DolibarrApiAccess::$user->hasRight('categorie', 'lire')) {
			throw new RestException(403);
		}

		if (empty($type)) {
			throw new RestException(400, 'The "type" parameter is required.');
		}

		if (empty($id)) {
			throw new RestException(404, 'category not found');
		}
		$result = $this->category->fetch($id);
		if ($result < 0) {
			throw new RestException(500, 'Error when fetching category', array_merge(array($this->category->error), $this->category->errors));
		} elseif ($result == 0) {
			throw new RestException(404, 'category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('categorie', $this->category->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// The objects are returned only to a user who can read them: the permission of their module, and for each
		// object the same restrictions as on its own API (sales representative, external user, entity).
		$readaccess = array(
			'member' => array(DolibarrApiAccess::$user->hasRight('adherent', 'lire'), 'adherent', ''),
			'customer' => array(DolibarrApiAccess::$user->hasRight('societe', 'lire'), 'societe', ''),
			'supplier' => array(DolibarrApiAccess::$user->hasRight('societe', 'lire'), 'societe', ''),
			'product' => array(DolibarrApiAccess::$user->hasRight('produit', 'lire') || DolibarrApiAccess::$user->hasRight('service', 'lire'), 'product', ''),
			'contact' => array(DolibarrApiAccess::$user->hasRight('societe', 'contact', 'lire'), 'contact', 'socpeople&societe'),
			'project' => array(DolibarrApiAccess::$user->hasRight('projet', 'lire'), 'project', ''),
			'ticket' => array(DolibarrApiAccess::$user->hasRight('ticket', 'read'), 'ticket', ''),
		);
		if (!isset($readaccess[$type])) {
			throw new RestException(400, "this type is not recognized yet.");
		}
		if (isset($readaccess[$type]) && !$readaccess[$type][0]) {
			throw new RestException(403, 'Access to the objects of type '.$type.' not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$result = $this->category->getObjectsInCateg($type, $onlyids);

		if ($result < 0) {
			throw new RestException(503, 'Error when retrieving objects list : '.$this->category->errorsToString());
		}

		$objects = $result;
		$cleaned_objects = array();
		$objects_api = null;
		if ($type == 'member') {
			$objects_api = new Members();
		} elseif ($type == 'customer' || $type == 'supplier') {
			$objects_api = new Thirdparties();
		} elseif ($type == 'product') {
			$objects_api = new Products();
		} elseif ($type == 'contact') {
			$objects_api = new Contacts();
		} elseif ($type == 'project') {
			$objects_api = new Projects();
		} elseif ($type == 'ticket') {
			$objects_api = new Tickets();
		}

		if (is_object($objects_api)) {
			foreach ($objects as $obj) {
				$objid = is_object($obj) ? (int) $obj->id : (int) $obj;
				if (isset($readaccess[$type]) && !DolibarrApi::_checkAccessToResource($readaccess[$type][1], $objid, $readaccess[$type][2])) {
					continue;
				}
				$cleaned_objects[] = $objects_api->_cleanObjectDatas($obj);
			}
		}

		return $cleaned_objects;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check the user can access the object a category is linked to / unlinked from.
	 * Linking is a write on the target object, so the same restrictions as on its own API apply
	 * (sales representative and external user scoping, entity), not only the module permission.
	 *
	 * @param	string			$type		Category type (Categorie::TYPE_*)
	 * @param	CommonObject	$object		Fetched target object
	 * @return	void
	 * @throws	RestException	403
	 */
	private function _checkAccessToLinkedObject($type, $object)
	{
		// phpcs:enable
		if ($type === Categorie::TYPE_PRODUCT) {
			$allowed = DolibarrApi::_checkAccessToResource('product', $object->id);
		} elseif ($type === Categorie::TYPE_CUSTOMER || $type === Categorie::TYPE_SUPPLIER) {
			$allowed = DolibarrApi::_checkAccessToResource('societe', $object->id);
		} elseif ($type === Categorie::TYPE_CONTACT) {
			$allowed = DolibarrApi::_checkAccessToResource('contact', $object->id, 'socpeople&societe');
		} elseif ($type === Categorie::TYPE_MEMBER) {
			$allowed = DolibarrApi::_checkAccessToResource('adherent', $object->id);
		} elseif ($type === Categorie::TYPE_ACTIONCOMM) {
			$allowed = DolibarrApi::_checkAccessToResource('agenda', $object->id, 'actioncomm', '', 'fk_soc', 'id');
		} elseif ($type === Categorie::TYPE_PROJECT) {
			$allowed = DolibarrApi::_checkAccessToResource('project', $object->id);
		} else {
			$allowed = false;
		}
		if (!$allowed) {
			throw new RestException(403, 'Access to '.$type.' '.$object->id.' not allowed for login '.DolibarrApiAccess::$user->login);
		}
	}
}
