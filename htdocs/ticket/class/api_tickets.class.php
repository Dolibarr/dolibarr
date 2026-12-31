<?php
/* Copyright (C) 2016		Jean-François Ferry     <hello@librethic.io>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2025	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
 * Copyright (C) 2026		Nick Fragoulis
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

require_once DOL_DOCUMENT_ROOT.'/ticket/class/ticket.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/ticket.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';


/**
 * API class for ticket object
 *
 * @since	8.0.0	Initial implementation
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Tickets extends DolibarrApi
{
	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'subject',
		'message'
	);

	/**
	 * @var string[]       Mandatory fields, checked when create and update object
	 */
	public static $FIELDS_MESSAGES = array(
		'message'
	);

	/**
	 * @var Ticket {@type Ticket}
	 */
	public $ticket;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		$this->ticket = new Ticket($this->db);
	}

	/**
	 * Get properties of a Ticket object.
	 *
	 * Return an array with ticket information
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param	int				$id				ID of ticket (use 0 to get a specimen record)
	 * @param   int         	$contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return  Object							Object with cleaned properties
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function get($id, $contact_list = 1)
	{
		return $this->getCommon($id, '', '', $contact_list);
	}

	/**
	 * Get properties of a Ticket object from track id
	 *
	 * Return an array with ticket information
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param	string			$track_id		Tracking ID of ticket
	 * @param   int         	$contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	array|mixed						Data without useless information
	 *
	 * @url GET track_id/{track_id}
	 *
	 * @throws RestException	401
	 * @throws RestException	403
	 * @throws RestException	404
	 */
	public function getByTrackId($track_id, $contact_list = 1)
	{
		return $this->getCommon(0, $track_id, '', $contact_list);
	}

	/**
	 * Get properties of a Ticket object from ref
	 *
	 * Return an array with ticket information
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param	string			$ref			Reference for ticket
	 * @param   int         	$contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	array|mixed						Data without useless information
	 *
	 * @url GET ref/{ref}
	 *
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 */
	public function getByRef($ref, $contact_list = 1)
	{
		return $this->getCommon(0, '', $ref, $contact_list);
	}

	/**
	 * Get properties of a Ticket object
	 * Return an array with ticket information
	 *
	 * @param	int				$id				ID of ticket
	 * @param	string			$track_id		Tracking ID of ticket
	 * @param	string			$ref			Reference for ticket
	 * @param   int         	$contact_list	0: Returned array of contacts/addresses contains all properties, 1: Return array contains just id, -1: Do not return contacts/adddesses
	 * @return	array|mixed						Data without useless information
	 */
	private function getCommon($id = 0, $track_id = '', $ref = '', $contact_list = 1)
	{
		global $conf;

		if (!DolibarrApiAccess::$user->hasRight('ticket', 'read')) {
			throw new RestException(403);
		}

		// Check parameters
		if ($id == 0 && $track_id == '' && $ref == '') {
			$result = $this->ticket->initAsSpecimen();
		} else {
			if (($id <= 0) && !$track_id && !$ref) {
				throw new RestException(400, 'Wrong parameters');
			}
			$result = $this->ticket->fetch($id, $ref, $track_id);
		}
		if ($result <= 0) {
			throw new RestException(404, 'Ticket not found');
		}

		// Messages of ticket
		$messages = array();

		$this->ticket->loadCacheMsgsTicket();

		if (is_array($this->ticket->cache_msgs_ticket) && count($this->ticket->cache_msgs_ticket) > 0) {
			$num = count($this->ticket->cache_msgs_ticket);
			$i = 0;
			while ($i < $num) {
				$iduseraction = $this->ticket->cache_msgs_ticket[$i]['fk_user_action'];
				if ($iduseraction > 0) {
					if (empty($conf->cache['user'][$iduseraction])) {
						$user_action = new User($this->db);
						$user_action->fetch($iduseraction);

						$conf->cache['user'][$iduseraction] = $user_action;
					} else {
						$user_action = $conf->cache['user'][$iduseraction];
					}
				} else {
					$user_action = null;
				}

				// Private messages must not be visible by external users (like the public ticket view does)
				if (!empty($this->ticket->cache_msgs_ticket[$i]['private']) && !empty(DolibarrApiAccess::$user->socid)) {
					$i++;
					continue;
				}

				// Now define messages
				$messages[] = array(
					'id' => $this->ticket->cache_msgs_ticket[$i]['id'],
					'fk_user_action' => $this->ticket->cache_msgs_ticket[$i]['fk_user_action'],		// Id of user owning the event
					'fk_user_action_socid' =>  $user_action === null ? '' : $user_action->socid,
					'fk_user_action_string' => $user_action === null ? '' : dolGetFirstLastname($user_action->firstname, $user_action->lastname),
					'datec' => $this->ticket->cache_msgs_ticket[$i]['datec'],
					'datep' => $this->ticket->cache_msgs_ticket[$i]['datep'],
					'subject' => $this->ticket->cache_msgs_ticket[$i]['subject'],
					'message' => $this->ticket->cache_msgs_ticket[$i]['message'],
					'private' => $this->ticket->cache_msgs_ticket[$i]['private']
				);
				$i++;
			}
			$this->ticket->messages = $messages;
		}

		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($contact_list > -1) {
			// Add external contacts ids
			$tmparray = $this->ticket->liste_contact(-1, 'external', $contact_list);
			if (is_array($tmparray)) {
				$this->ticket->contacts_ids = $tmparray;
			}
			$tmparray = $this->ticket->liste_contact(-1, 'internal', $contact_list);
			if (is_array($tmparray)) {
				$this->ticket->contacts_ids_internal = $tmparray;
			}
		}

		return $this->_cleanObjectDatas($this->ticket);
	}

	/**
	 * List tickets
	 *
	 * Get a list of tickets
	 *
	 * @since	8.0.0	Initial implementation
	 * @since	25.0.0	Parameter count
	 *
	 * @param int       $socid      		Filter list with thirdparty ID
	 * @param string	$sortfield			Sort field
	 * @param string	$sortorder			Sort order
	 * @param int		$limit				Limit for list
	 * @param int		$page				Page number
	 * @param string	$sqlfilters 		Other criteria to filter answers separated by a comma. Syntax example "(t.ref:like:'SO-%') and (t.date_creation:>:'20160101') and (t.fk_statut:=:1)"
	 * @param string    $properties			Restrict the data returned to these properties. Ignored if empty. Comma separated list of properties names
	 * @param int		$loadcontacts		Load also contacts/addresses (0=No, 1=Yes)
	 * @param bool      $pagination_data    If this parameter is set to true the response will include pagination data. Default value is false. Page starts from 0*
	 * @param int		$count				Set to 1 to return only the number of records matching the filters, as an array with the key 'count', instead of the list of records (limit and page are then ignored)
	 *
	 * @return array Array of ticket objects
	 * @phan-return Ticket[]|array{data:Ticket[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 * @phpstan-return Ticket[]|array{data:Ticket[],pagination:array{total:int,page:int,page_count:int,limit:int}}|array{count:int}
	 */
	public function index($socid = 0, $sortfield = "t.rowid", $sortorder = "ASC", $limit = 100, $page = 0, $sqlfilters = '', $properties = '', $loadcontacts = 0, $pagination_data = false, $count = 0)
	{
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'read')) {
			throw new RestException(403);
		}

		$obj_ret = array();

		$socid = DolibarrApiAccess::$user->socid ?: $socid;

		$search_sale = null;
		// If the internal user must only see his customers, force searching by him.
		// The filter also applies when the caller provides the socid filter, so the requested
		// thirdparties are intersected with the customers of the sale representative.
		$search_sale = 0;
		if (!DolibarrApiAccess::$user->socid && !DolibarrApiAccess::$user->hasRight('societe', 'client', 'voir')) {
			$search_sale = DolibarrApiAccess::$user->id;
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."ticket AS t";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe AS s ON (s.rowid = t.fk_soc)";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."ticket_extrafields AS ef ON (ef.fk_object = t.rowid)"; // Modification VMR Global Solutions to include extrafields as search parameters in the API GET call, so we will be able to filter on extrafields
		$sql .= ' WHERE t.entity IN ('.getEntity('ticket', 1).')';
		if ($socid > 0) {
			$sql .= " AND t.fk_soc = ".((int) $socid);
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
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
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

			$sql .= $this->db->plimit($limit, $offset);
		}

		$result = $this->db->query($sql);
		if ($result) {
			$i = 0;
			$num = $this->db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $this->db->fetch_object($result);
				$ticket_static = new Ticket($this->db);
				if ($ticket_static->fetch($obj->rowid) > 0) {
					if ($loadcontacts) {
						// Add external contacts ids
						$tmparray = $ticket_static->liste_contact(-1, 'external', 1);
						if (is_array($tmparray)) {
							$ticket_static->contacts_ids = $tmparray;
						}
						$tmparray = $ticket_static->liste_contact(-1, 'internal', 1);
						if (is_array($tmparray)) {
							$ticket_static->contacts_ids_internal = $tmparray;
						}
					}

					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($ticket_static), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve ticket list');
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
	 * Create ticket object
	 *
	 * Optional key "contacts": an array of objects to link on creation, each:
	 *   { "id": int (or "contactid"), "type": string (contact type code), "source": "external"|"internal" (default external) }
	 * The whole creation is atomic: if any contact is invalid, the ticket is not created (rollback + error).
	 *
	 * The fields set by core are ignored: id, entity, author (fk_user_create), status
	 * (status, fk_statut, statut), dates (datec, date_creation, date_read, date_close),
	 * ip, email_msgid and email_date. A new ticket always gets the default status;
	 * use the close and assign requests to change it.
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param array $request_data   Request data
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int  ID of ticket
	 */
	public function post($request_data = null)
	{
		$ticketstatic = new Ticket($this->db);
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'write')) {
			throw new RestException(403);
		}

		// Check mandatory fields
		$this->_validate($request_data);

		// The thirdparty can be given with socid or fk_soc, but only fk_soc is saved by create()
		$socid = (int) ($request_data['socid'] ?? 0);
		$fk_soc = (int) ($request_data['fk_soc'] ?? 0);
		if ($socid > 0 && $fk_soc > 0 && $socid != $fk_soc) {
			throw new RestException(400, 'socid='.$socid.' and fk_soc='.$fk_soc.' must not be different');
		}
		$socid = max($socid, $fk_soc, 0);
		// Same as the ticket card: an external user creates tickets for its own thirdparty
		if ($socid == 0 && DolibarrApiAccess::$user->socid > 0) {
			$socid = (int) DolibarrApiAccess::$user->socid;
		}
		unset($request_data['socid'], $request_data['fk_soc']);

		// Check thirdparty validity
		if ($socid > 0) {
			$thirdpartytmp = new Societe($this->db);
			$thirdparty_result = $thirdpartytmp->fetch($socid);
			if ($thirdparty_result < 1) {
				throw new RestException(404, 'Thirdparty with id='.$socid.' not found or not allowed');
			}
			if (!DolibarrApi::_checkAccessToResource('societe', $thirdpartytmp->id)) {
				throw new RestException(404, 'Thirdparty with id='.$thirdpartytmp->id.' not found or not allowed');
			}
		}

		// Extract contacts to link after ticket creation (not a Ticket property to assign in the loop below)
		$contacts = array();
		if (isset($request_data['contacts']) && is_array($request_data['contacts'])) {
			$contacts = $request_data['contacts'];
		}
		unset($request_data['contacts']);

		// Fields that are set by core and must not be given, like on the ticket card.
		// The status is changed with the close and assign requests, which run the triggers.
		foreach (array('id', 'entity', 'fk_user_create', 'status', 'fk_statut', 'statut', 'datec', 'date_creation', 'date_read', 'date_close', 'ip', 'email_msgid', 'email_date') as $field) {
			unset($request_data[$field]);
		}

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->ticket->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->ticket->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->ticket);
				}
				continue;
			}

			$this->ticket->$field = $this->_checkValForAPI($field, $value, $this->ticket);
		}
		$this->ticket->fk_soc = $socid;
		$this->ticket->socid = $socid;
		if (empty($this->ticket->ref)) {
			$this->ticket->ref = $ticketstatic->getDefaultRef();
		}
		if (empty($this->ticket->track_id)) {
			$this->ticket->track_id = generate_random_id(16);
		}

		// Pre-validate contacts (format + type) BEFORE creating the ticket, so a malformed payload
		// does not create a ticket (and fire its creation triggers) only to roll it back afterwards.
		$contactsToLink = array();
		if (!empty($contacts)) {
			foreach ($contacts as $contact) {
				$contactsToLink[] = $this->_normalizeAndValidateContact($contact);
			}
		}

		$this->db->begin();

		if ($this->ticket->create(DolibarrApiAccess::$user) < 0) {
			$this->db->rollback();
			throw new RestException(500, "Error creating ticket", array_merge(array($this->ticket->error), $this->ticket->errors));
		}

		if (!empty($contactsToLink)) {
			foreach ($contactsToLink as $contact) {
				$result = $this->ticket->add_contact($contact['id'], $contact['type'], $contact['source']);
				// Rolls back the transaction and throws a RestException on any failure
				$this->_addContactResultOrThrow($result, $contact['id'], $contact['type'], $contact['source']);
			}
		}

		$this->db->commit();

		return $this->ticket->id;
	}

	/**
	 * Add a new message to an existing ticket identified by property ->id, ->ref or ->track_id into request.
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param array $request_data   Request data
	 * @phan-param ?array<string,mixed> $request_data
	 * @phpstan-param ?array<string,mixed> $request_data
	 * @return int|array  ID of ticket, or ticket/action IDs when requested
	 * @phan-return int|array{ticket_id:int,action_id:int}
	 * @phpstan-return int|array{ticket_id:int,action_id:int}
	 *
	 * @throws RestException 400 Missing message, missing ticket identifier, identifiers of different tickets or bad attachment
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Ticket not found
	 * @throws RestException 500 Error when saving an attachment or creating the message
	 */
	public function postNewMessage($request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'write')) {
			throw new RestException(403);
		}

		// Check mandatory fields
		$result = $this->_validateMessage($request_data);

		$return_action_id = false;
		if (isset($request_data['return_action_id'])) {
			$return_action_id = !empty($request_data['return_action_id']);
			unset($request_data['return_action_id']);
		}

		$attachments = array();
		if (isset($request_data['attachments']) && is_array($request_data['attachments'])) {
			$attachments = $request_data['attachments'];
			unset($request_data['attachments']);
		}

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->ticket->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			$this->ticket->$field = $this->_checkValForAPI($field, $value, $this->ticket);
		}
		$ticketMessageText = $this->ticket->message;
		$requestedId = (int) $this->ticket->id;
		$requestedRef = (string) $this->ticket->ref;
		$requestedTrackId = (string) $this->ticket->track_id;
		// Allow targeting the ticket by id or ref, not only track_id
		if (!empty($requestedId)) {
			$result = $this->ticket->fetch($requestedId);
		} elseif ($requestedRef !== '') {
			$result = $this->ticket->fetch(0, $requestedRef);
		} else {
			$result = $this->ticket->fetch(0, '', $requestedTrackId);
		}
		if ($result <= 0) {
			throw new RestException(404, 'Ticket not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// When several identifiers are given, they must all point to the same ticket
		if ((!empty($requestedId) && $requestedRef !== '' && $requestedRef !== (string) $this->ticket->ref)
			|| ((!empty($requestedId) || $requestedRef !== '') && $requestedTrackId !== '' && $requestedTrackId !== (string) $this->ticket->track_id)) {
			throw new RestException(400, 'The id, ref and track_id given do not point to the same ticket');
		}

		$this->ticket->message = $ticketMessageText;

		$filename_list = array();
		$mimetype_list = array();
		$mimefilename_list = array();
		if (!empty($attachments)) {
			global $conf, $langs;
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

			$destdir = $conf->ticket->dir_output.'/'.$this->ticket->ref;
			if (!dol_is_dir($destdir) && dol_mkdir($destdir) < 0) {
				throw new RestException(500, 'Error while trying to create directory '.$destdir);
			}

			try {
				foreach ($attachments as $attachment) {
					if (!is_array($attachment) || empty($attachment['filename'])) {
						continue;
					}

					$filename = dol_sanitizeFileName($attachment['filename']);
					if (empty($filename)) {
						continue;
					}

					$filecontent = isset($attachment['filecontent']) ? $attachment['filecontent'] : '';
					$fileencoding = isset($attachment['fileencoding']) ? $attachment['fileencoding'] : '';
					$content = ($fileencoding === 'base64') ? base64_decode($filecontent) : $filecontent;
					if ($content === false) {
						throw new RestException(400, 'Failed to decode attachment '.$filename);
					}

					// Security: rename files with executable content, as the documents API does
					if (isAFileWithExecutableContent($filename) && !getDolGlobalString('MAIN_DOCUMENT_IS_OUTSIDE_WEBROOT_SO_NOEXE_NOT_REQUIRED')) {
						$filename .= '.noexe';
					}

					$destfile = $destdir.'/'.$filename;
					if (is_file($destfile)) {
						$pathinfo = pathinfo($filename);
						$suffix = ' - '.dol_print_date(dol_now(), 'dayhourlog');
						$extension = !empty($pathinfo['extension']) ? '.'.$pathinfo['extension'] : '';
						$basename = !empty($pathinfo['filename']) ? $pathinfo['filename'] : preg_replace('/\.[^.]+$/', '', $filename);
						$destfile = $destdir.'/'.$basename.$suffix.$extension;
					}

					// Security: refuse cache files/dirs, upload using .. and pipes into filenames
					if (preg_match('/^\./', basename($destfile)) || preg_match('/\.\./', $destfile) || preg_match('/[<>|]/', $destfile)) {
						dol_syslog("Refused to deliver file ".$destfile, LOG_WARNING);
						throw new RestException(400, 'Bad value for the filename of attachment '.$filename);
					}

					$destfiletmp = DOL_DATA_ROOT.'/admin/temp/'.basename($destfile);
					dol_delete_file($destfiletmp, 1, 1);
					if (!dol_is_dir(dirname($destfiletmp))) {
						dol_mkdir(dirname($destfiletmp));
					}

					$fhandle = @fopen($destfiletmp, 'w');
					if (!$fhandle) {
						throw new RestException(500, "Failed to open file '".$destfiletmp."' for write");
					}
					$nbofbyteswrote = fwrite($fhandle, $content);
					fclose($fhandle);
					if ($nbofbyteswrote === false) {
						throw new RestException(500, "Failed to write file '".$destfiletmp."'");
					}
					dolChmod($destfiletmp);

					// Security: virus scan, as the documents API does
					$checkvirusarray = dolCheckVirus($destfiletmp, $destfile);
					if (count($checkvirusarray)) {
						dol_syslog('Tickets::postNewMessage File "'.$destfiletmp.'" (target name "'.$destfile.'") KO with antivirus: errors='.implode(',', $checkvirusarray), LOG_WARNING);
						dol_delete_file($destfiletmp, 1, 1);
						// Differentiate based on the error key in the array
						$errorkey = array_keys($checkvirusarray)[0];
						$langs->load('errors');
						if (in_array($errorkey, array('ErrorFileIsInfectedKnownVirus', 'ErrorAntivirusNotAvailable', 'ErrorFileIsInfectedWithAVirus'))) {
							$restmsg = $langs->trans($errorkey);
						} else {
							$restmsg = $langs->trans('ErrorFileIsInfectedWithAVirus'); // fallback
						}
						throw new RestException(500, $restmsg.': '.implode(',', $checkvirusarray));
					}

					$moreinfo = array(
						'description' => 'File uploaded using ticket API',
						'src_object_type' => $this->ticket->element,
						'src_object_id' => $this->ticket->id,
						'gen_or_uploaded' => 'uploaded'
					);
					// Move the temporary file at its final emplacement, never overwriting an existing file
					$resultmove = dol_move($destfiletmp, $destfile, '0', 0, 1, 1, $moreinfo);
					if (!$resultmove) {
						dol_delete_file($destfiletmp, 1, 1);
						throw new RestException(500, "Failed to move file into '".$destfile."'");
					}

					$filename_list[] = $destfile;
					$mimefilename_list[] = basename($destfile);
					$mimetype_list[] = !empty($attachment['mimetype']) ? $attachment['mimetype'] : '';
				}
			} catch (RestException $e) {
				// Do not keep the attachments already saved for a message that is not created
				$this->_deleteMessageAttachments($filename_list);
				throw $e;
			}
		}

		$actionid = $this->ticket->createTicketMessage(DolibarrApiAccess::$user, 0, $filename_list, $mimetype_list, $mimefilename_list);
		if ($actionid <= 0) {
			// Do not keep the attachments saved for a message that is not created
			$this->_deleteMessageAttachments($filename_list);
			throw new RestException(500, 'Error when creating the ticket message: '.$this->ticket->errorsToString());
		}
		if ($return_action_id) {
			return array('ticket_id' => $this->ticket->id, 'action_id' => $actionid);
		}
		return $this->ticket->id;
	}

	/**
	 * Update ticket
	 *
	 * The thirdparty can be given with socid or fk_soc. The status and the assigned
	 * user can not be changed here: use the close and assign requests. The id, entity,
	 * ref, track id, author and dates set by core are ignored.
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param 	int   	$id             	Id of ticket to update
	 * @param 	array 	$request_data   	Data
	 * @phan-param ?array<string,string> $request_data
	 * @phpstan-param ?array<string,string> $request_data
	 * @return 	Object						Updated object
	 *
	 * @throws	RestException	400 socid and fk_soc are different, or status or assigned user changed
	 * @throws	RestException	403 Not allowed
	 * @throws	RestException	404 Ticket or thirdparty not found
	 * @throws	RestException	409 Ticket is closed or canceled
	 * @throws	RestException	500 Error when updating
	 */
	public function put($id, $request_data = null)
	{
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'write')) {
			throw new RestException(403);
		}

		if ($this->ticket->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Ticket not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Like the ticket card, a closed or canceled ticket can not be edited
		if (in_array((int) $this->ticket->status, array(Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED), true)) {
			throw new RestException(409, 'Ticket is closed or canceled');
		}

		if (!is_array($request_data)) {
			$request_data = array();
		}

		// Status and assignment have their own routes, which run the checks, the triggers and the contact update
		foreach (array('status', 'fk_statut', 'statut') as $field) {
			if (isset($request_data[$field]) && (int) $request_data[$field] != (int) $this->ticket->status) {
				throw new RestException(400, 'The status can not be changed with this request, use POST /tickets/{id}/close or POST /tickets/{id}/assign');
			}
		}
		if (isset($request_data['fk_user_assign']) && (int) $request_data['fk_user_assign'] != (int) $this->ticket->fk_user_assign) {
			throw new RestException(400, 'The assigned user can not be changed with this request, use POST /tickets/{id}/assign');
		}

		// Fields that are set by core and must not be changed
		foreach (array('id', 'entity', 'ref', 'track_id', 'fk_user_create', 'datec', 'date_creation', 'date_close', 'status', 'fk_statut', 'statut', 'fk_user_assign') as $field) {
			unset($request_data[$field]);
		}

		// The thirdparty can be given with socid or fk_soc, but only fk_soc is saved by update()
		$socid = null;
		if (isset($request_data['socid']) || isset($request_data['fk_soc'])) {
			$socid = (int) ($request_data['socid'] ?? $request_data['fk_soc']);
			if (isset($request_data['socid'], $request_data['fk_soc']) && (int) $request_data['socid'] != (int) $request_data['fk_soc']) {
				throw new RestException(400, 'socid='.((int) $request_data['socid']).' and fk_soc='.((int) $request_data['fk_soc']).' must not be different');
			}
			$socid = max($socid, 0);
		}
		unset($request_data['socid'], $request_data['fk_soc']);

		// Same as the ticket card: an external user can not change the thirdparty of a ticket
		if ($socid !== null && DolibarrApiAccess::$user->socid > 0 && $socid != (int) $this->ticket->fk_soc) {
			throw new RestException(403, 'Changing the thirdparty of a ticket is not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check thirdparty validity
		if ($socid > 0) {
			$thirdpartytmp = new Societe($this->db);
			$thirdparty_result = $thirdpartytmp->fetch($socid);
			if ($thirdparty_result < 1) {
				throw new RestException(404, 'Thirdparty with id='.$socid.' not found or not allowed');
			}
			if (!DolibarrApi::_checkAccessToResource('societe', $thirdpartytmp->id)) {
				throw new RestException(404, 'Thirdparty with id='.$thirdpartytmp->id.' not found or not allowed');
			}
		}

		$this->ticket->oldcopy = dol_clone($this->ticket, 2);  // @phan-suppress-current-line PhanTypeMismatchProperty

		foreach ($request_data as $field => $value) {
			if ($field === 'caller') {
				// Add a mention of caller so on trigger called after action, we can filter to avoid a loop if we try to sync back again with the caller
				$this->ticket->context['caller'] = sanitizeVal($request_data['caller'], 'aZ09');
				continue;
			}

			if ($field == 'array_options' && is_array($value)) {
				foreach ($value as $index => $val) {
					$this->ticket->array_options[$index] = $this->_checkValExtrafieldsForAPI($index, $val, $this->ticket);
				}
				continue;
			}

			$this->ticket->$field = $this->_checkValForAPI($field, $value, $this->ticket);
		}
		if ($socid !== null) {
			$this->ticket->fk_soc = $socid;
			$this->ticket->socid = $socid;
		}

		if ($this->ticket->update(DolibarrApiAccess::$user) > 0) {
			return $this->get($id);
		} else {
			throw new RestException(500, $this->ticket->errorsToString());
		}
	}

	/**
	 * Close a ticket, or cancel it
	 *
	 * Same as the Close and Abandon buttons of the ticket card: the status, the
	 * closing date and the progress are set by core, and the TICKET_CLOSE trigger
	 * runs (notifications, linked interventions).
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id			Ticket ID
	 * @param	int		$cancel		1 to cancel (abandon) the ticket instead of closing it
	 * @return	Object				Ticket after the change
	 *
	 * @url POST {id}/close
	 *
	 * @throws	RestException	403 Not allowed
	 * @throws	RestException	404 Ticket not found
	 * @throws	RestException	409 Ticket already closed or canceled
	 * @throws	RestException	500 Error when closing
	 */
	public function close($id, $cancel = 0)
	{
		if (!$this->canManage()) {
			throw new RestException(403);
		}
		if ($this->ticket->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Ticket not found');
		}
		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		if (in_array((int) $this->ticket->status, array(Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED), true)) {
			throw new RestException(409, 'Ticket is already closed or canceled');
		}
		if ($this->ticket->close(DolibarrApiAccess::$user, $cancel ? 1 : 0) <= 0) {
			throw new RestException(500, 'Error when closing the ticket: '.$this->ticket->errorsToString());
		}

		return $this->get((int) $id);
	}

	/**
	 * Assign a ticket to a user, or unassign it
	 *
	 * Same as the assignment of the ticket card: the status follows the
	 * assignment, the TICKET_ASSIGNED trigger runs (notification of the user) and
	 * the internal "SUPPORTTEC" contact of the ticket becomes the assigned user.
	 *
	 * @since	25.0.0	Initial implementation
	 *
	 * @param	int		$id					Ticket ID
	 * @param	int		$fk_user_assign		Rowid of an active user, 0 to unassign
	 * @return	Object						Ticket after the change
	 *
	 * @url POST {id}/assign
	 *
	 * @throws	RestException	400 Unknown or inactive user
	 * @throws	RestException	403 Not allowed
	 * @throws	RestException	404 Ticket not found
	 * @throws	RestException	409 Ticket closed or canceled
	 * @throws	RestException	500 Error when assigning
	 */
	public function assign($id, $fk_user_assign = 0)
	{
		if (!$this->canManage()) {
			throw new RestException(403);
		}
		if ($this->ticket->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Ticket not found');
		}
		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
		// As on the card, a closed or canceled ticket can not be assigned (assignUser() would reopen it).
		if (in_array((int) $this->ticket->status, array(Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED), true)) {
			throw new RestException(409, 'Ticket is closed or canceled');
		}
		$fk_user_assign = (int) $fk_user_assign;
		if ($fk_user_assign > 0) {
			$assignee = new User($this->db);
			if ($assignee->fetch($fk_user_assign) <= 0 || (int) $assignee->status !== 1) {
				throw new RestException(400, 'User '.$fk_user_assign.' not found or not active');
			}
		}

		$previous = (int) $this->ticket->fk_user_assign;
		$this->db->begin();
		$error = 0;
		if ($this->ticket->assignUser(DolibarrApiAccess::$user, $fk_user_assign) < 0) {
			$error++;
		}
		// The internal support contact follows the assignment, as on the card.
		if (!$error && $previous > 0) {
			foreach ($this->ticket->listeContact(-1, 'internal', 0, 'SUPPORTTEC') as $contact) {
				if ((int) $contact['id'] !== $fk_user_assign && $this->ticket->delete_contact($contact['rowid']) < 0) {
					$error++;
				}
			}
		}
		if (!$error && $fk_user_assign > 0 && $fk_user_assign !== $previous && $this->ticket->add_contact($fk_user_assign, 'SUPPORTTEC', 'internal') < 0) {
			$error++;
		}
		if ($error) {
			$this->db->rollback();
			throw new RestException(500, 'Error when assigning the ticket: '.$this->ticket->errorsToString());
		}
		$this->db->commit();

		return $this->get((int) $id);
	}

	/**
	 * Whether the API user may close and assign tickets, as on the ticket card.
	 *
	 * @return bool
	 */
	private function canManage()
	{
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return (bool) DolibarrApiAccess::$user->hasRight('ticket', 'manage_advance');
		}

		return (bool) DolibarrApiAccess::$user->hasRight('ticket', 'write');
	}

	/**
	 * Delete ticket
	 *
	 * @since	8.0.0	Initial implementation
	 *
	 * @param   int     $id   Ticket ID
	 * @return  array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 403 Access denied
	 * @throws RestException 404 Ticket not found
	 * @throws RestException 500 Error when deleting the ticket
	 */
	public function delete($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'delete')) {
			throw new RestException(403);
		}
		$result = $this->ticket->fetch((int) $id);
		if ($result <= 0) {
			throw new RestException(404, 'Ticket not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		if ($this->ticket->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when deleting the ticket: '.$this->ticket->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Ticket deleted'
			)
		);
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
		$ticket = array();
		foreach (Tickets::$FIELDS as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$ticket[$field] = $data[$field];
		}
		return $ticket;
	}

	/**
	 * Validate fields before create or update object message
	 *
	 * @param ?array<string,string> $data   Data to validate
	 * @return array<string,string>
	 *
	 * @throws RestException
	 */
	private function _validateMessage($data)
	{
		if ($data === null) {
			$data = array();
		}
		$ticket = array();
		foreach (Tickets::$FIELDS_MESSAGES as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$ticket[$field] = $data[$field];
		}
		// The ticket can be targeted by its id, ref or track_id, at least one of them is required
		$hasidentifier = false;
		foreach (array('id', 'ref', 'track_id') as $field) {
			if (isset($data[$field]) && (string) $data[$field] !== '' && (string) $data[$field] !== '0') {
				$hasidentifier = true;
				$ticket[$field] = $data[$field];
			}
		}
		if (!$hasidentifier) {
			throw new RestException(400, "id, ref or track_id field missing");
		}
		return $ticket;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Delete the attachment files saved for a message that could not be created, with their entries in the ECM index.
	 *
	 * @param	string[]	$files	Full paths of the files to delete
	 * @return	void			No return value
	 */
	private function _deleteMessageAttachments(array $files): void
	{
		// phpcs:enable
		foreach ($files as $file) {
			dol_delete_file($file, 1, 1, 0, $this->ticket);
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Check that an active contact type (code + source) exists for the ticket element.
	 *
	 * @param	string	$type	Contact type code (c_type_contact.code)
	 * @param	string	$source	'internal' or 'external'
	 * @return	bool			True if the active type exists for element 'ticket'
	 * @throws	RestException	500 if the query fails
	 */
	private function _ticketContactTypeExists(string $type, string $source): bool
	{
		// phpcs:enable
		$sql = "SELECT tc.rowid";
		$sql .= " FROM ".$this->db->prefix()."c_type_contact as tc";
		$sql .= " WHERE tc.element = 'ticket'";
		$sql .= " AND tc.source = '".$this->db->escape($source)."'";
		$sql .= " AND tc.code = '".$this->db->escape($type)."'";
		$sql .= " AND tc.active = 1";

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(500, 'Error when checking the contact type: '.$this->db->lasterror());
		}
		$exists = ($this->db->num_rows($resql) > 0);
		$this->db->free($resql);

		return $exists;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Validate and normalize one contact entry from the API payload.
	 * Called before any DB write, so it throws without rolling back.
	 *
	 * @param	mixed	$contact	Associative array {id|contactid:int, type:string, source?:string}
	 * @phan-param	array{id?:int,contactid?:int,type?:string,source?:string}|mixed	$contact
	 * @return	array				Normalized contact array{id:int,type:string,source:string}
	 * @phan-return	array{id:int,type:string,source:string}
	 * @throws	RestException
	 */
	private function _normalizeAndValidateContact($contact): array
	{
		// phpcs:enable
		if (!is_array($contact)) {
			throw new RestException(400, 'Each element of "contacts" must be an object with id, type and optional source');
		}

		$contactid = 0;
		if (isset($contact['id'])) {
			$contactid = (int) $contact['id'];
		} elseif (isset($contact['contactid'])) {
			$contactid = (int) $contact['contactid'];
		}
		$type = isset($contact['type']) ? trim((string) $contact['type']) : '';
		$source = isset($contact['source']) ? (string) $contact['source'] : 'external';

		if ($contactid <= 0) {
			throw new RestException(400, 'Contact "id" is required and must be a positive integer');
		}
		if ($type === '') {
			throw new RestException(400, 'Contact "type" (contact type code) is required');
		}
		if ($source !== 'internal' && $source !== 'external') {
			throw new RestException(400, 'Contact "source" must be "internal" or "external"');
		}
		// Validate the type upfront so add_contact()'s ambiguous "0" return can only mean "already linked"
		if (!$this->_ticketContactTypeExists($type, $source)) {
			throw new RestException(400, 'Contact type "'.$type.'" not found or inactive for source "'.$source.'"');
		}

		return array('id' => $contactid, 'type' => $type, 'source' => $source);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Map the return code of Ticket::add_contact() to an API response.
	 * Assumes a DB transaction is open: rolls it back and throws on any failure.
	 *
	 * @param	int		$result		Return code of add_contact()
	 * @param	int		$contactid	Contact id that was linked
	 * @param	string	$type		Contact type code
	 * @param	string	$source		'internal' or 'external'
	 * @return	void			No return value, throws a RestException on failure
	 * @throws	RestException
	 */
	private function _addContactResultOrThrow(int $result, int $contactid, string $type, string $source): void
	{
		// phpcs:enable
		if ($result > 0) {
			return;
		}

		$this->db->rollback();
		if ($result == 0) {
			// Type was validated upfront, so the only remaining 0 case is "already linked"
			throw new RestException(409, 'Contact id='.$contactid.' is already linked to the ticket as source='.$source.' type='.$type);
		} elseif ($result == -1) {
			throw new RestException(404, 'Contact id='.$contactid.' not found');
		} elseif ($result == -3 || $result == -4) {
			throw new RestException(403, 'Not allowed to link contact id='.$contactid);
		}
		throw new RestException(500, 'Error linking contact id='.$contactid, array_merge(array($this->ticket->error), $this->ticket->errors));
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Clean sensible object datas
	 * @phpstan-template T
	 *
	 * @param   Object  $object     Object to clean
	 * @return  Object              Object with cleaned properties
	 *
	 * @phpstan-param T $object
	 * @phpstan-return T
	 * @todo use an array for properties to clean
	 */
	protected function _cleanObjectDatas($object)
	{
		// phpcs:enable
		$object = parent::_cleanObjectDatas($object);

		// Other attributes to clean
		$attr2clean = array(
			"contact",
			"contact_id",
			"ref_previous",
			"ref_next",
			"ref_ext",
			"table_element_line",
			"statut",
			"country",
			"country_id",
			"country_code",
			"barcode_type",
			"barcode_type_code",
			"barcode_type_label",
			"barcode_type_coder",
			"mode_reglement_id",
			"cond_reglement_id",
			"cond_reglement",
			"fk_delivery_address",
			"shipping_method_id",
			"modelpdf",
			"fk_account",
			"note_public",
			"note_private",
			"note",
			"total_ht",
			"total_tva",
			"total_localtax1",
			"total_localtax2",
			"total_ttc",
			"fk_incoterms",
			"label_incoterms",
			"location_incoterms",
			"name",
			"lastname",
			"firstname",
			"civility_id",
			"canvas",
			"cache_msgs_ticket",
			"cache_logs_ticket",
			"cache_types_tickets",
			"regeximgext",
			"labelStatus",
			"labelStatusShort",
			"multicurrency_code",
			"multicurrency_tx",
			"multicurrency_total_ht",
			"multicurrency_total_ttc",
			"multicurrency_total_tva",
			"multicurrency_total_localtax1",
			"multicurrency_total_localtax2"
		);
		foreach ($attr2clean as $toclean) {
			unset($object->$toclean);
		}

		// If object has lines, remove $db property
		if (isset($object->lines) && count($object->lines) > 0) {
			$nboflines = count($object->lines);
			for ($i = 0; $i < $nboflines; $i++) {
				$this->_cleanObjectDatas($object->lines[$i]);
			}
		}

		// If object has linked objects, remove $db property
		if (isset($object->linkedObjects) && count($object->linkedObjects) > 0) {
			foreach ($object->linkedObjects as $type_object => $linked_object) {
				foreach ($linked_object as $object2clean) {
					$this->_cleanObjectDatas($object2clean);
				}
			}
		}
		return $object;
	}

	/**
	 * Add a contact type of given ticket
	 *
	 * @since	24.0.0	Initial implementation
	 *
	 * @param int    $id            Id of ticket to update
	 * @param int    $contactid     Id of contact to add
	 * @param string $type          Type (code in dictionary) of the contact (BILLING, SHIPPING, CUSTOMER + possibly your own)
	 * @param string $source		internal=Contact intern (llx_user), external=Contact extern (llx_socpeople)
	 * @param int    $notrigger		0=Enable all triggers (default), 1=Disable all triggers
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @url	POST {id}/contact/{contactid}/{type}
	 *
	 * @throws RestException 400 Invalid source or type
	 * @throws RestException 401
	 * @throws RestException 403 Not allowed to write tickets, to access the ticket or to link the contact
	 * @throws RestException 404 Ticket or contact not found
	 * @throws RestException 409 Contact already linked to the ticket with this type
	 * @throws RestException 500 System error
	 */
	public function postContact(int $id, int $contactid, string $type, string $source = "external", int $notrigger = 0): array
	{
		// Check permissions
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'write')) {
			throw new RestException(403);
		}

		// test source
		if (empty($source)) {
			throw new RestException(400, 'Source can not be empty');
		}
		if (!in_array($source, array('internal', 'external'), true)) {
			throw new RestException(400, 'Source must be internal or external');
		}
		// test type
		if (empty($type)) {
			throw new RestException(400, 'type can not be empty');
		}

		// Check type/source contact exists
		if (!$this->_ticketContactTypeExists($type, $source)) {
			throw new RestException(400, 'Contact type not found');
		}

		$result = $this->ticket->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Ticket not found');
		}
		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		// Check contact exists in an entity visible from the current one
		if ($source == 'external') {
			$sqlCheckContact = "SELECT t.rowid";
			$sqlCheckContact .= " FROM ".$this->db->prefix()."socpeople as t";
			$sqlCheckContact .= " WHERE t.rowid = ".((int) $contactid);
			$sqlCheckContact .= " AND t.entity IN (".getEntity('contact').")";
		} else {
			$sqlCheckContact = "SELECT t.rowid";
			$sqlCheckContact .= " FROM ".$this->db->prefix()."user as t";
			$sqlCheckContact .= " WHERE t.rowid = ".((int) $contactid);
			$sqlCheckContact .= " AND t.entity IN (".getEntity('user').")";
		}
		$resql = $this->db->query($sqlCheckContact);
		if (!$resql) {
			throw new RestException(500, 'Error when checking the contact: '.$this->db->lasterror());
		}
		$contactFound = ($this->db->num_rows($resql) > 0);
		$this->db->free($resql);
		if (!$contactFound) {
			throw new RestException(404, ($source == 'external' ? 'External' : 'Internal').' contact not found');
		}

		$result = $this->ticket->add_contact($contactid, $type, $source, $notrigger);

		if ($result == 0 || $result == -6) {
			// Type and contact were checked above, so 0 means the contact is already linked with this type
			throw new RestException(409, 'Contact='.$contactid.' is already linked to the ticket='.$id.' as source='.$source.' and type='.$type);
		} elseif ($result == -4) {
			throw new RestException(403, 'Not allowed to link contact='.$contactid.': '.$this->ticket->errorsToString());
		} elseif ($result < 0) {
			throw new RestException(500, 'Error when linking contact='.$contactid.' to the ticket='.$id.': '.$this->ticket->errorsToString());
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contact='.$contactid.' linked to the ticket='.$id.' as '.$source.' '.$type
			)
		);
	}

	/**
	 * Unlink a contact type of given ticket
	 *
	 * @since	24.0.0	Initial implementation
	 *
	 * @param int    $id             Id of ticket to update
	 * @param int    $contactid      Id of contact
	 * @param string $type           Type of the contact (BILLING, SHIPPING, CUSTOMER).
	 * @param string $source		internal=Contact intern (llx_user), external=Contact extern (llx_socpeople)
	 *
	 * @url	DELETE {id}/contact/{contactid}/{type}
	 *
	 * @return array
	 * @phan-return array{success:array{code:int,message:string}}
	 * @phpstan-return array{success:array{code:int,message:string}}
	 *
	 * @throws RestException 400
	 * @throws RestException 401
	 * @throws RestException 403
	 * @throws RestException 404
	 * @throws RestException 500 System error
	 */
	public function deleteContact(int $id, int $contactid, string $type, string $source = "external"): array
	{
		// Check permissions
		if (!DolibarrApiAccess::$user->hasRight('ticket', 'write')) {
			throw new RestException(403);
		}

		// test source
		if (empty($source)) {
			throw new RestException(400, 'Source can not be empty');
		}
		if (!in_array($source, array('internal', 'external'), true)) {
			throw new RestException(400, 'Source must be internal or external');
		}
		// test type
		if (empty($type)) {
			throw new RestException(400, 'type can not be empty');
		}

		$result = $this->ticket->fetch($id);
		if ($result <= 0) {
			throw new RestException(404, 'Ticket not found');
		}

		if (!DolibarrApi::_checkAccessToResource('ticket', $this->ticket->id)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$contacts = $this->ticket->liste_contact(-1, $source);
		if (!is_array($contacts)) {
			throw new RestException(500, 'Error when reading the contacts of the ticket: '.$this->ticket->errorsToString());
		}

		$found = false;
		foreach ($contacts as $contact) {
			if ($contact['id'] == $contactid && $contact['code'] == $type) {
				$found = true;
				$result = $this->ticket->delete_contact($contact['rowid']);

				if ($result <= 0) {
					throw new RestException(500, 'Error when deleting the contact '.$contact['rowid'].': '.$this->ticket->errorsToString());
				}
			}
		}

		if (!$found) {
			throw new RestException(404, 'Contact id='.$contactid.' with type='.$type.' and source='.$source.' not linked to ticket');
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Contact unlinked from ticket'
			)
		);
	}
}
