<?php
/* Copyright (C) 2015   	Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016		Laurent Destailleur		<eldy@users.sourceforge.net>
/* Copyright (C) 2015       Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2016	    Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2020-2026  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024-2025	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025-2026	William Mead			<william@m34d.com>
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

use Luracast\Restler\Restler;
use Luracast\Restler\Defaults;
use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';


/**
 * Class for API REST v1
 */
class DolibarrApi
{
	/**
	 * @var \Luracast\Restler\Restler	Set by Restler (Scope::get()) on each API class instance
	 */
	public $restler;

	/**
	 * @var DoliDB        Database object
	 */
	protected $db;

	/**
	 * @var Restler    	Restler object
	 */
	public $r;

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		        Database handler
	 * @param   string  $cachedir       Cache dir
	 * @param   boolean $refreshCache   Update cache
	 */
	public function __construct($db, $cachedir = '', $refreshCache = false)
	{
		global $conf, $dolibarr_main_url_root;

		if (empty($cachedir)) {
			$cachedir = $conf->api->dir_temp;
		}
		Defaults::$cacheDirectory = $cachedir;

		$this->db = $db;

		$production_mode = getDolGlobalBool('API_PRODUCTION_MODE');

		if ($production_mode) {
			// Create the directory Defaults::$cacheDirectory if it does not exist. If dir does not exist, using production_mode generates an error 500.
			include_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			if (!dol_is_dir(Defaults::$cacheDirectory)) {
				dol_mkdir(Defaults::$cacheDirectory, DOL_DATA_ROOT);
			}
			if (getDolGlobalString('MAIN_API_DEBUG')) {
				dol_syslog("Debug API construct::cacheDirectory=".Defaults::$cacheDirectory, LOG_DEBUG, 0, '_api');
			}
		}

		$this->r = new Restler($production_mode, $refreshCache);

		$urlwithouturlroot = preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim($dolibarr_main_url_root));
		$urlwithroot = $urlwithouturlroot.DOL_URL_ROOT; // This is to use external domain name found into config file

		$urlwithouturlrootautodetect = preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim(DOL_MAIN_URL_ROOT));
		$urlwithrootautodetect = $urlwithouturlroot.DOL_URL_ROOT; // This is to use local domain autodetected by dolibarr from url

		$this->r->setBaseUrls($urlwithouturlroot, $urlwithouturlrootautodetect);
		$this->r->setAPIVersion(1);
		//$this->r->setSupportedFormats('json');
		//$this->r->setSupportedFormats('jsonFormat');
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check and convert a string depending on its type/name.
	 *
	 * @param	string			$field		Field name
	 * @param	string|string[]	$value		Value to check/clean
	 * @param	Object			$object		Object
	 * @return 	string|array<string,mixed>	Value cleaned
	 * @throws	RestException 400 Bad parameters
	 */
	protected function _checkValForAPI($field, $value, $object)
	{
		// phpcs:enable
		if (!preg_match('/^[a-zA-Z0-9_]+$/', $field)) {
			throw new RestException(400, 'Parameter '.$field.' is not allowed in request');
		}

		if (!is_array($value)) {
			// Make protected values for forbidden properties
			if (in_array($field, array(
				'db', 'table_element', 'table_rowid', 'table_ref_field', 'table_element_line', 'element', 'fk_element', 'element_for_permission', 'class_element_line',
				'fields', 'TRIGGER_PREFIX', 'picto',
				'restrictiononfksoc', 'ismultientitymanaged', 'isextrafieldmanaged',
				'module', 'error', 'errorhidden', 'errors', 'warning', 'warnings', 'validateFieldsErrors',
				'oldcopy', 'oldref', 'newref', 'context',
				'actionmsg', 'actionmsg2', 'thirdparty', 'user',
				'tpl', 'extraparams',
				'childtables', 'childtablesoncascade'
			))) {
				throw new RestException(400, 'Parameter '.$field.' is not allowed in request');
			}

			if (in_array($field, array('specimen'))) {
				// Allowed but not used
				dol_syslog('Debug API _checkValForAPI, found use of field specimen', LOG_DEBUG, 0, '_api');
			}

			// Never allow to change the entity of an existing record with the API
			if ($field == 'entity' && !empty($object->entity) && (int) $value != (int) $object->entity) {
				throw new RestException(403, 'Changing entity of an object using the APIs is not possible');
			}

			// An external user can't set or change the private note
			if ($field == 'note_private' && is_object(DolibarrApiAccess::$user) && DolibarrApiAccess::$user->socid > 0 && (string) $value !== (string) (isset($object->note_private) ? $object->note_private : '')) {
				throw new RestException(403, 'Setting the private note is not allowed for an external user');
			}

			// Sanitize the value using its type declared into ->fields of $object
			if (!empty($object->fields) && !empty($object->fields[$field]) && !empty($object->fields[$field]['type'])) {
				if (strpos($object->fields[$field]['type'], 'int') === 0 || strpos($object->fields[$field]['type'], 'double') === 0 || in_array($object->fields[$field]['type'], array('real', 'price', 'stock'))) {
					return sanitizeVal($value, 'int');
				}
				if ($object->fields[$field]['type'] == 'html') {
					return sanitizeVal($value, 'restricthtml');
				}
				if ($object->fields[$field]['type'] == 'select') {
					// Check values are in the list of possible 'options'
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($object->fields[$field]['type'] == 'sellist' || $object->fields[$field]['type'] == 'checkbox') {
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($object->fields[$field]['type'] == 'boolean' || $object->fields[$field]['type'] == 'radio') {
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($object->fields[$field]['type'] == 'email') {
					return sanitizeVal($value, 'email');
				}
				if ($object->fields[$field]['type'] == 'password') {
					return sanitizeVal($value, 'password');
				}
				// Others will use 'alphanohtml'
			}

			// In case of a field with unknown type (legacy code), we use other tricks to guess a more accurate type

			// We try to use its name to have a chance to sanitize it
			if (preg_match('/^fk_/i', $field)) {
				// We accept only integer
				return sanitizeVal($value, 'int');
			}
			if (in_array($field, array('note', 'note_private', 'note_public', 'desc', 'description'))) {
				return sanitizeVal($value, 'restricthtml');
			}

			return sanitizeVal($value, 'alphanohtml');
		} else {	// Example when $field = 'extrafields' and $value = content of $object->array_options
			$newarrayvalue = array();
			foreach ($value as $tmpkey => $tmpvalue) {
				$newarrayvalue[$tmpkey] = $this->_checkValForAPI($tmpkey, $tmpvalue, $object);
			}

			return $newarrayvalue;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check and convert a string depending on its type/name.
	 *
	 * @param	string			$field		Field name
	 * @param	string|string[]	$value		Value to check/clean
	 * @param	Object			$object		Object
	 * @return 	string|array<string,mixed>	Value cleaned
	 */
	protected function _checkValExtrafieldsForAPI($field, $value, $object)
	{
		// phpcs:enable
		global $extrafields;

		if (!preg_match('/^[a-zA-Z0-9_]+$/', $field)) {
			throw new RestException(400, 'Parameter '.$field.' is not allowed in request');
		}

		if (!is_array($value)) {
			// Sanitize the value using its type declared into ->fields of $object
			$attrname = (strpos($field, 'options_') === 0) ? substr($field, 8) : $field;
			$typeOfExtraField = '';
			if (!empty($extrafields->attributes) && !empty($extrafields->attributes[$object->table_element])
				&& !empty($extrafields->attributes[$object->table_element]['type'])
				&& !empty($extrafields->attributes[$object->table_element]['type'][$attrname])) {
				$typeOfExtraField = $extrafields->attributes[$object->table_element]['type'][$attrname];
			}

			if ($typeOfExtraField) {
				if (strpos($typeOfExtraField, 'int') === 0 || strpos($typeOfExtraField, 'double') === 0 || in_array($typeOfExtraField, array('real', 'price', 'stock'))) {
					return sanitizeVal($value, 'int');
				}
				if ($typeOfExtraField == 'html') {
					return sanitizeVal($value, 'restricthtml');
				}
				if ($typeOfExtraField == 'select') {
					// TODO Check values are in the list of possible 'options'
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($typeOfExtraField == 'sellist' || $typeOfExtraField == 'checkbox') {
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($typeOfExtraField == 'boolean' || $typeOfExtraField == 'radio') {
					return sanitizeVal($value, 'alphanohtml');
				}
				if ($typeOfExtraField == 'email') {
					return sanitizeVal($value, 'email');
				}
				if ($typeOfExtraField == 'password') {
					return sanitizeVal($value, 'password');
				}
				// Others will use 'alphanohtml'
			}

			return sanitizeVal($value, 'alphanohtml');
		} else {	// Example when $field = 'extrafields' and $value = content of $object->array_options
			$newarrayvalue = array();
			foreach ($value as $tmpkey => $tmpvalue) {
				$newarrayvalue[$tmpkey] = $this->_checkValExtrafieldsForAPI($tmpkey, $tmpvalue, $object);
			}

			return $newarrayvalue;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Filter properties that will be returned on object
	 *
	 * @phpstan-template T
	 *
	 * @param   Object  $object			Object to clean
	 * @param   string  $properties		Comma separated list of properties names
	 * @return	Object					Object with cleaned properties
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _filterObjectProperties($object, $properties)
	{
		// phpcs:enable
		// If properties is empty, we return all properties
		if (empty($properties)) {
			return $object;
		}

		// Copy of exploded array for efficiency
		$arr_properties = explode(',', $properties);
		$magic_properties = array();
		$real_properties = get_object_vars($object);

		// Unsetting real properties may unset magic properties.
		// We keep a copy of the requested magic properties
		foreach ($arr_properties as $key) {
			if (!array_key_exists($key, $real_properties)) {
				// Not a real property,
				// check if $key is a magic property (we want to keep '$obj->$key')
				if (property_exists($object, $key) && isset($object->$key)) {
					$magic_properties[$key] = $object->$key;
				}
			}
		}

		// Filter real properties (may indirectly unset magic properties)
		foreach (get_object_vars($object) as $key => $value) {
			if (!in_array($key, $arr_properties)) {
				unset($object->$key);
			}
		}

		// Restore the magic properties
		foreach ($magic_properties as $key => $value) {
			$object->$key = $value;
		}

		return $object;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensitive object data
	 * @phpstan-template T
	 *
	 * @param   Object  $object		Object to clean
	 * @return	Object				Object with cleaned properties
	 *
	 * @phpstan-param T $object
	 * @phpstan-return T
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		// Keep table_element before it is removed, to know later if comments must be kept
		$tableelement = isset($object->table_element) ? $object->table_element : '';

		// Remove $db object property for object
		unset($object->db);
		unset($object->isextrafieldmanaged);
		unset($object->ismultientitymanaged);
		unset($object->restrictiononfksoc);
		unset($object->table_rowid);
		unset($object->childtablesoncascade);
		unset($object->picto);
		unset($object->element);
		unset($object->element_for_permission);
		unset($object->fk_element);
		unset($object->table_element);
		unset($object->table_element_line);
		unset($object->class_element_line);
		unset($object->rowid);				// Property must be id

		unset($object->pass);
		unset($object->pass_indatabase);
		unset($object->pass_indatabase_crypted);

		// Remove linkedObjects. We should already have and keep only linkedObjectsIds that avoid huge responses
		unset($object->linkedObjects);
		//unset($object->lines[$i]->linked_objects);		// This is the array to create linked object during create

		unset($object->fields);
		unset($object->oldline);
		unset($object->oldcopy);

		unset($object->error);
		unset($object->errors);
		unset($object->errorhidden);
		unset($object->warning);
		unset($object->warnings);
		unset($object->TRIGGER_PREFIX);
		unset($object->errorsstring);

		unset($object->ref_previous);
		unset($object->ref_next);
		unset($object->imgWidth);
		unset($object->imgHeight);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);

		unset($object->mode_reglement);		// We use mode_reglement_id now
		unset($object->cond_reglement);		// We use cond_reglement_id now
		unset($object->note);				// We use note_public or note_private now
		// The private note must never be returned to an external user
		if (is_object(DolibarrApiAccess::$user) && DolibarrApiAccess::$user->socid > 0) {
			unset($object->note_private);
		}
		unset($object->contact);			// We use contact_id now
		unset($object->thirdparty);			// We use thirdparty_id or fk_soc or socid now
		unset($object->warehouse);			// We use warehouse_id now

		unset($object->project); // Should be fk_project
		unset($object->fk_projet); // Should be fk_project
		unset($object->author); // Should be fk_user_author
		unset($object->timespent_old_duration);
		unset($object->timespent_id);
		unset($object->timespent_duration);
		unset($object->timespent_date);
		unset($object->timespent_datehour);
		unset($object->timespent_withhour);
		unset($object->timespent_fk_user);
		unset($object->timespent_note);
		unset($object->fk_delivery_address);
		unset($object->fk_multicurrency);
		//unset($object->model_pdf);
		unset($object->sendtoid);
		unset($object->name_bis);
		unset($object->newref);
		unset($object->oldref);
		unset($object->alreadypaid);
		unset($object->openid);
		unset($object->fk_bank);
		unset($object->showphoto_on_popup);
		unset($object->nb);
		unset($object->nbphoto);
		unset($object->output);
		unset($object->tpl);
		//unset($object->libelle);

		unset($object->stats_propale);
		unset($object->stats_commande);
		unset($object->stats_contrat);
		unset($object->stats_facture);
		unset($object->stats_commande_fournisseur);
		unset($object->stats_reception);
		unset($object->stats_mrptoconsume);
		unset($object->stats_mrptoproduce);
		unset($object->stats_bom);
		unset($object->stats_mo);
		unset($object->stats_expedition);
		unset($object->stats_facturerec);
		unset($object->stats_facture_fournisseur);
		unset($object->stats_facturefournrec);
		unset($object->stats_proposal_supplier);

		unset($object->fieldsforcombobox);
		unset($object->regeximgext);

		unset($object->skip_update_total);
		unset($object->context);
		unset($object->next_prev_filter);

		unset($object->region);
		unset($object->region_code);
		unset($object->country);
		unset($object->state);
		unset($object->state_code);
		unset($object->departement);
		unset($object->departement_code);

		unset($object->libelle_statut);
		unset($object->libelle_paiement);
		unset($object->labelStatus);
		unset($object->labelStatusShort);

		unset($object->actionmsg);
		unset($object->actionmsg2);

		unset($object->prefix_comm);

		if (!in_array($tableelement, array('expensereport_det', 'ticket'))) {
			unset($object->comments);
		}

		unset($object->module);
		unset($object->origin_object);
		unset($object->origin);
		unset($object->linked_objects);


		// If object has lines, remove $db property
		if (isset($object->lines) && is_array($object->lines) && count($object->lines) > 0) {
			$nboflines = count($object->lines);
			for ($i = 0; $i < $nboflines; $i++) {
				$this->_cleanObjectDatas($object->lines[$i]);

				unset($object->lines[$i]->contact);
				unset($object->lines[$i]->contact_id);
				unset($object->lines[$i]->country);
				unset($object->lines[$i]->country_id);
				unset($object->lines[$i]->country_code);
				unset($object->lines[$i]->deposit_percent);
				unset($object->lines[$i]->mode_reglement_id);
				unset($object->lines[$i]->mode_reglement_code);
				unset($object->lines[$i]->mode_reglement);
				unset($object->lines[$i]->cond_reglement_id);
				unset($object->lines[$i]->cond_reglement_supplier_id);
				unset($object->lines[$i]->cond_reglement_code);
				unset($object->lines[$i]->cond_reglement);
				unset($object->lines[$i]->fk_delivery_address);
				unset($object->lines[$i]->fk_projet);
				unset($object->lines[$i]->fk_project);

				unset($object->lines[$i]->thirdparty);
				unset($object->lines[$i]->user);
				unset($object->lines[$i]->product);

				unset($object->lines[$i]->model_pdf);
				unset($object->lines[$i]->note_public);
				unset($object->lines[$i]->note_private);
				unset($object->lines[$i]->fk_incoterms);
				unset($object->lines[$i]->label_incoterms);
				unset($object->lines[$i]->location_incoterms);
				unset($object->lines[$i]->name);
				unset($object->lines[$i]->lastname);
				unset($object->lines[$i]->firstname);
				unset($object->lines[$i]->civility_id);
				unset($object->lines[$i]->fk_multicurrency);
				unset($object->lines[$i]->multicurrency_code);
				unset($object->lines[$i]->shipping_method_id);
			}
		}

		if (!empty($object->thirdparty) && is_object($object->thirdparty)) {
			$this->_cleanObjectDatas($object->thirdparty);
		}

		if (!empty($object->product) && is_object($object->product)) {
			$this->_cleanObjectDatas($object->product);
		}

		return $object;
	}

	/**
	 * Check the columns referenced in a sqlfilters string (alias.column) against the real database, using one zero-row SELECT per involved
	 * table (LIMIT 0 costs nothing: the planner stops immediately, see EXPLAIN "Zero limit"). Used when a list query has failed to decide
	 * whether the failure was caused by an unknown column in sqlfilters (client error, answer 400) instead of leaking the raw database
	 * error (server error, answer 503).
	 *
	 * Note: not an API route. The "@access private" tag keeps Restler from publishing this helper as GET /<class>/checksqlfilterscolumnsagainstdb.
	 * This helper uses a plain SELECT on the application tables like any other endpoint does: no information_schema metadata access, no
	 * special privileges, portable between databases and safe inside a transaction.
	 *
	 * @access private
	 *
	 * @param  string               $sqlfilters  The sqlfilters string as received from the client
	 * @param  array<string,string> $aliasTables Map of SQL alias => table name (without MAIN_DB_PREFIX), e.g. array('t' => 'product', 'ef' => 'product_extrafields')
	 * @return string                            '' when every referenced column exists (the failure had another cause),
	 *                                           else a message "Unknown column: ..." with the database error message naming the offending column
	 */
	protected function checkSqlFiltersColumnsAgainstDb($sqlfilters, array $aliasTables)
	{
		// If a column is wrong, an error will already be reported by the main query.
		// No need to add several extra calls for nothing (when call is correct this is useless and when call is not, the error will already be reported)
		// So test is added only if API_CHECK_DB_COLUMNS_AT_EACH_CALL is set.
		if (!getDolGlobalString('API_CHECK_DB_COLUMNS_AT_EACH_CALL')) {
			return '';
		}

		$matches = array();
		if (!preg_match_all('/\b([a-zA-Z][a-zA-Z0-9_]*)\.([a-zA-Z][a-zA-Z0-9_]*)/', (string) $sqlfilters, $matches)) {
			return '';
		}

		// Collect alias => list of referenced columns, ignoring unknown aliases
		$aliasColumns = array();
		$nb = count($matches[1]);
		for ($i = 0; $i < $nb; $i++) {
			$tablealiastouse = strtolower($matches[1][$i]);
			if (!isset($aliasTables[$tablealiastouse])) {
				continue; // Alias not managed by this endpoint
			}
			$aliasColumns[$tablealiastouse][] = $matches[2][$i];
		}

		return $this->probeColumnsAgainstDb($aliasColumns, $aliasTables);
	}

	/**
	 * Check the columns referenced in a sortfield string (alias.column)
	 * against the real database, using one zero-row SELECT per involved
	 * table (LIMIT 0 costs nothing: the planner stops immediately, see
	 * EXPLAIN "Zero limit"). Used when a list query has failed to decide
	 * whether the failure was caused by an unknown column in sortfield
	 * (client error, answer 400) instead of leaking the raw database
	 * error (server error, answer 503).
	 *
	 * Unlike sqlfilters, every entry of a sortfield is an explicit
	 * alias.column reference, so an alias not managed by the endpoint or
	 * a malformed entry can never be honored by the query and is reported
	 * as a client error.
	 *
	 * Note: not an API route. The "@access private" tag keeps Restler from
	 * publishing this helper as GET /<class>/checksortfieldcolumnsagainstdb.
	 * This helper uses a plain SELECT on the application tables like any
	 * other endpoint does: no information_schema metadata access, no
	 * special privileges, portable between databases and safe inside a
	 * transaction.
	 *
	 * @access private
	 *
	 * @param  string               $sortfield   The sortfield string as received from the client, e.g. "t.rowid" or "t.ref, t.date_creation"
	 * @param  array<string,string> $aliasTables Map of SQL alias => table name (without MAIN_DB_PREFIX), e.g. array('t' => 'societe', 'ef' => 'societe_extrafields')
	 * @return string                            '' when every referenced column exists (the failure had another cause),
	 *                                           else a message "Unknown column: ..." with the database error message naming the offending column
	 */
	protected function checkSortFieldColumnsAgainstDb($sortfield, array $aliasTables)
	{
		// Collect alias => list of referenced columns; unmapped aliases and malformed entries are client errors
		$aliasColumns = array();
		$parts = explode(',', (string) $sortfield);
		foreach ($parts as $part) {
			$part = trim($part);
			if (preg_match('/^([a-zA-Z][a-zA-Z0-9_]*)\.([a-zA-Z][a-zA-Z0-9_]*)$/', $part, $reg)) {
				$tablealiastouse = strtolower($reg[1]);
				if (!isset($aliasTables[$tablealiastouse])) {
					return "Unknown column '".$tablealiastouse.'.'.$reg[2]."'";
				}
				$aliasColumns[$tablealiastouse][] = $reg[2];
			} else {
				return "Unknown column '".$part."'";
			}
		}

		return $this->probeColumnsAgainstDb($aliasColumns, $aliasTables);
	}

	/**
	 * Zero-row probe of columns for a set of SQL aliases. Shared core of
	 * checkSqlFiltersColumnsAgainstDb() and checkSortFieldColumnsAgainstDb().
	 * Runs one zero-row SELECT per involved table (LIMIT 0 costs nothing:
	 * the planner stops immediately, see EXPLAIN "Zero limit") and reports
	 * the first unknown column it finds.
	 *
	 * @access private
	 *
	 * @param  array<string,string[]> $aliasColumns Map of SQL alias => list of referenced column names
	 * @param  array<string,string>   $aliasTables  Map of SQL alias => table name (without MAIN_DB_PREFIX)
	 * @return string                               '' when every referenced column exists (the failure had another cause),
	 *                                              else a message "Unknown column: ..." with the database error message naming the offending column
	 */
	private function probeColumnsAgainstDb(array $aliasColumns, array $aliasTables)
	{
		// One zero-row probe per involved table
		foreach ($aliasColumns as $tablealiastouse => $columns) {
			$tablename = $aliasTables[$tablealiastouse];
			// $tablealiastouse is matched by [a-zA-Z0-9_]+ and must be a key of the in-code $aliasTables allowlist;
			// $tablename comes exclusively from that in-code map, never from user input.
			$sql = "SELECT ";
			// @phan-suppress-next-line SqlInjection
			$sql .= $tablealiastouse.".".implode(", ".$tablealiastouse.".", array_unique($columns));
			// @phan-suppress-next-line SqlInjection
			$sql .= " FROM ".$this->db->prefix().$tablename." AS ".$tablealiastouse;
			$sql .= ' LIMIT 0';

			// usesavepoint = 1 so a probe in error does not abort the surrounding transaction: on PostgreSQL, once a probe fails,
			// the next probes would fail with DB_ERROR_25P02 and lasterror() would keep the previous probe error message.
			$resql = $this->db->query($sql, 1);
			if ($resql) {
				$this->db->free($resql);
				continue; // All referenced columns of this alias exist
			}

			// The probe failed: lasterrno() returns the error code translated by the database driver, common to all drivers
			if ($this->db->lasterrno() == 'DB_ERROR_NOSUCHFIELD') {
				// The error message of the database names the offending column, so we return it as is with a generic prefix
				return "Unknown column: ".$this->db->lasterror();
			}
			// Unexpected probe error (not an unknown-column problem): do not block, let the caller report the original failure
			dol_syslog(__METHOD__.' Probe query failed on table '.$tablename.': '.$this->db->lasterror(), LOG_WARNING);
			return '';
		}

		return '';
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Return the number of records found by the SQL request of a list method. Used by list methods called with count=1.
	 *
	 * @param	string		$sql	SQL request of the list, with its filters but without its ORDER BY and LIMIT
	 * @return	array{count:int}	Array with the number of records found into the key 'count'
	 * @throws	RestException 503
	 */
	protected function _getCountOfRecords($sql)
	{
		// phpcs:enable
		// A sub-request counts the records whatever the SELECT of the list is (several fields, DISTINCT, GROUP BY)
		$sqlcount = "SELECT COUNT(*) as total FROM (".$sql.") as tmpcount";

		$resql = $this->db->query($sqlcount);
		if (!$resql) {
			throw new RestException(503, 'Error when counting records: '.$this->db->lasterror());
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);

		return array('count' => ($obj ? (int) $obj->total : 0));
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check access by user to a given resource
	 *
	 * @param 	string				$resource				Element code to check
	 * @param 	int|string|Object	$resource_id			Full object or object ID or list of object id. For example if we want to check a particular record (optional) is linked to a owned thirdparty (optional).
	 * @param 	string				$dbtablename			'TableName&SharedElement' with Tablename is table where object is stored. SharedElement is an optional key to define where to check entity. Not used if objectid is null (optional)
	 * @param 	string				$feature2				Feature to check, second level of permission (optional). Can be or check with 'level1|level2'.
	 * @param 	string				$dbt_keyfield   		Field name for socid foreign key if not fk_soc. Not used if objectid is null (optional)
	 * @param 	string				$dbt_select     		Field name for select if not rowid. Not used if objectid is null (optional)
	 * @param 	string				$parenttableforentity  	Parent table for entity. Example 'fk_website@website'
	 * @return 	bool
	 */
	protected static function _checkAccessToResource($resource, $resource_id = 0, $dbtablename = '', $feature2 = '', $dbt_keyfield = 'fk_soc', $dbt_select = 'rowid', $parenttableforentity = '')
	{
		// phpcs:enable
		// Features/modules to check
		$featuresarray = array($resource);
		if (preg_match('/&/', $resource)) {
			$featuresarray = explode("&", $resource);
		} elseif (preg_match('/\|/', $resource)) {
			$featuresarray = explode("|", $resource);
		}

		// More subfeatures to check
		if (!empty($feature2)) {
			$feature2 = explode("|", $feature2);
		}

		return checkUserAccessToObject(DolibarrApiAccess::$user, $featuresarray, $resource_id, $dbtablename, $feature2, $dbt_keyfield, $dbt_select, $parenttableforentity);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Return if a $sqlfilters parameter is valid
	 * Function no more used. Kept for backward compatibility with old APIs of modules
	 *
	 * @param  	string   		$sqlfilters     sqlfilter string
	 * @param	string			$error			Error message
	 * @return 	boolean|string   				True if valid, False if not valid
	 */
	protected function _checkFilters($sqlfilters, &$error = '')
	{
		// phpcs:enable
		$firstandlastparenthesis = 0;
		return dolCheckFilters($sqlfilters, $error, $firstandlastparenthesis);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Function to forge a SQL criteria from a Generic filter string.
	 * Function no more used. Kept for backward compatibility with old APIs of modules
	 *
	 * @param  string[]	$matches    Array of found string by regex search.
	 * 								Each entry is 1 and only 1 criteria.
	 * 								Example: "t.ref:like:'SO-%'", "t.date_creation:>:'20160101'", "t.date_creation:<:'2016-01-01 12:30:00'", "t.nature:is:NULL", "t.field2:isnot:NULL"
	 * @return string               Forged criteria. Example: "t.field like 'abc%'"
	 */
	protected static function _forge_criteria_callback($matches)
	{
		return dolForgeSQLCriteriaCallback($matches);
	}
}
