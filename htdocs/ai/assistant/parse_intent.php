<?php
/* Copyright (C) 2026	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2026	Nick Fragoulis
 * Copyright (C) 2026	Jose Martinez			<jose.martinez@pichinov.com>
 * Copyright (C) 2026	Anthony Damhet			<a.damhet@progiseize.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY, without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 * \file    htdocs/ai/assistant/parse_intent.php
 * \ingroup ai
 * \brief   File to handle MCP (Model Context Protocol) Intent Parsing
 *			This service receive a prompt, format and complete it with list of tools, send it to AI service and return the answer
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', 1);
}
// The payload is read from the raw php://input body, so the CSRF token cannot be checked by
// main.inc.php. It is checked explicitly below by aiCheckCsrfToken().
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}

require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/ai/class/mcp.class.php';
require_once DOL_DOCUMENT_ROOT . '/ai/lib/ai.lib.php';
require_once DOL_DOCUMENT_ROOT . '/ai/class/llmadapter.class.php';
require_once DOL_DOCUMENT_ROOT . '/ai/class/privacy_guard.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';

// Security check
if (!isModEnabled('ai') || !getDolGlobalString('AI_ASSISTANT_ENABLED')) {
	http_response_code(403);
	accessforbidden('Module or feature not allowed');
}

global $db, $user, $conf, $langs;

// Same per-user gate as the Assistant page that calls this endpoint, so a
// user without 'ai/assistant/use' cannot reach the LLM through direct AJAX.
if (!$user->hasRight('ai', 'assistant', 'use')) {
	accessforbidden();
}

// This endpoint sends data to the LLM provider on behalf of the user and can chain tool
// executions, so it must not be reachable from another site.
aiCheckCsrfToken('ai/assistant/parse_intent.php');

// Start to capture output
ob_start();

top_httphead('application/json');

// Confirmation level: 0=no confirmation, 1=only create/update/delete, 2=all actions
$askForConfirmation = getDolGlobalInt('AI_ASK_FOR_CONFIRMATION');

// Confidence thresholds
define('HIGH_CONFIDENCE', 0.8);
define('MEDIUM_CONFIDENCE', 0.5);
define('LOW_CONFIDENCE', 0.3);

// Logging variables
$startTime = microtime(true);
$rawRequestLog = "";
$rawResponseLog = "";
$providerUsed = "offline";
$errorDetails = "";
$adapter = null;	// LLM adapter, set only when an AI API is called

$assistantEnabled = getDolGlobalInt('AI_ASSISTANT_ENABLED', 0);
$serviceKey = getDolGlobalString('AI_API_SERVICE');
$doRedact = getDolGlobalInt('AI_PRIVACY_REDACTION', 0);		// 0=no protection, 1=sensitive data masked, 2=third parties also replaced by socid:N
$doRedactNames = ($doRedact >= 2);
$timeout = getDolGlobalInt('AI_REQUEST_TIMEOUT', 120);

// Kill switch
if (!$assistantEnabled) {
	$response = [
		"tool" => "respond_to_user",
		"arguments" => [
			"message" => "AI assistant service is currently disabled. Please contact your administrator to enable it."
		]
	];
	ob_end_clean();
	echo json_encode($response);
	exit;
}

if (getDolGlobalString("AI_DEBUG")) {
	dol_syslog("parse_intent.php ***** BEGIN", LOG_INFO, 0, '_ai');
}

set_time_limit($timeout + 5);

try {
	// Input
	$raw_input = file_get_contents('php://input');
	$data = json_decode($raw_input, true);
	$query = isset($data['query']) ? trim($data['query']) : '';
	// Set by the chat when it calls back after running the read tool this
	// endpoint flagged with needs_followup: the result is the last history turn.
	// Value is the number of the followup round (1 or 2), 2 being the last one.
	$followupRound = isset($data['followup']) ? min(2, max(0, (int) $data['followup'])) : 0;
	$isFollowup = ($followupRound > 0);
	$isLastFollowup = ($followupRound >= 2);

	if (getDolGlobalString("AI_DEBUG")) {
		dol_syslog("parse_intent.php isFollowup=".($isFollowup ? 1 : 0)." followupRound=".$followupRound, LOG_DEBUG, 0, '_ai');
	}

	// --- Page context (optional): posted by the chat JS from the value the
	// printCommonFooter hook emitted on the page being viewed. The POST is
	// client-controlled, so nothing here is trusted: the element must be on
	// the whitelist, the object must fetch, and the user must hold the read
	// permission - otherwise the context is silently dropped. On success a
	// one-line description is added to the system prompt so the model can
	// resolve "this invoice" into real tool arguments.
	$aiPageContextLine = '';
	$aiPageContextElement = '';
	$ctxNamesToMask = array();
	if (!empty($data['context']) && is_array($data['context'])) {
		$ctxElement = isset($data['context']['element']) ? (string) $data['context']['element'] : '';
		$ctxId = isset($data['context']['id']) ? (int) $data['context']['id'] : 0;
		// element => [classfile, classname, label, rights module, rights perm(, rights subperm)]
		// External modules with their own objects opt in through the
		// AI_ASSISTANT_CONTEXT_ELEMENTS const: a JSON array of entries
		// {"element":..,"classfile":"/mymodule/class/x.class.php","classname":..,
		//  "label":..,"rights":["mymodule","myobject","read"]} - same shape,
		// same validation path (whitelist, fetch, hasRight, entity) as core
		// elements. Their card pages already emit context automatically via
		// the global hook; this const is the server-side acceptance half.
		$ctxMap = array(
			'facture' => array('/compta/facture/class/facture.class.php', 'Facture', 'customer invoice', 'facture', 'lire'),
			'invoice_supplier' => array('/fourn/class/fournisseur.facture.class.php', 'FactureFournisseur', 'supplier invoice', 'fournisseur', 'facture', 'lire'),
			'commande' => array('/commande/class/commande.class.php', 'Commande', 'sales order', 'commande', 'lire'),
			'order_supplier' => array('/fourn/class/fournisseur.commande.class.php', 'CommandeFournisseur', 'supplier order', 'fournisseur', 'commande', 'lire'),
			'propal' => array('/comm/propal/class/propal.class.php', 'Propal', 'commercial proposal', 'propal', 'lire'),
			'supplier_proposal' => array('/supplier_proposal/class/supplier_proposal.class.php', 'SupplierProposal', 'supplier proposal', 'supplier_proposal', 'lire'),
			'societe' => array('/societe/class/societe.class.php', 'Societe', 'thirdparty', 'societe', 'lire'),
			'product' => array('/product/class/product.class.php', 'Product', 'product or service', 'produit', 'lire'),
			'shipping' => array('/expedition/class/expedition.class.php', 'Expedition', 'shipment', 'expedition', 'lire'),
			'reception' => array('/reception/class/reception.class.php', 'Reception', 'reception', 'reception', 'lire'),
			'project' => array('/projet/class/project.class.php', 'Project', 'project', 'projet', 'lire'),
			'project_task' => array('/projet/class/task.class.php', 'Task', 'project task', 'projet', 'lire'),
			'contrat' => array('/contrat/class/contrat.class.php', 'Contrat', 'contract', 'contrat', 'lire'),
			'fichinter' => array('/fichinter/class/fichinter.class.php', 'Fichinter', 'intervention', 'ficheinter', 'lire'),
			'ticket' => array('/ticket/class/ticket.class.php', 'Ticket', 'support ticket', 'ticket', 'read'),
			'member' => array('/adherents/class/adherent.class.php', 'Adherent', 'member', 'adherent', 'lire'),
			'expensereport' => array('/expensereport/class/expensereport.class.php', 'ExpenseReport', 'expense report', 'expensereport', 'lire'),
			'holiday' => array('/holiday/class/holiday.class.php', 'Holiday', 'leave request', 'holiday', 'read'),
			'don' => array('/don/class/don.class.php', 'Don', 'donation', 'don', 'lire'),
			'action' => array('/comm/action/class/actioncomm.class.php', 'ActionComm', 'agenda event', 'agenda', 'myactions', 'read'),
			'bom' => array('/bom/class/bom.class.php', 'BOM', 'bill of materials', 'bom', 'read'),
			'mo' => array('/mrp/class/mo.class.php', 'Mo', 'manufacturing order', 'mrp', 'read'),
			'stock' => array('/product/stock/class/entrepot.class.php', 'Entrepot', 'warehouse', 'stock', 'lire'),
			'contact' => array('/contact/class/contact.class.php', 'Contact', 'contact', 'societe', 'contact', 'lire'),
			'bank_account' => array('/compta/bank/class/account.class.php', 'Account', 'bank account', 'banque', 'lire'),
			'category' => array('/categories/class/categorie.class.php', 'Categorie', 'category (tag)', 'categorie', 'lire'),
			'knowledgerecord' => array('/knowledgemanagement/class/knowledgerecord.class.php', 'KnowledgeRecord', 'knowledge article', 'knowledgemanagement', 'knowledgerecord', 'read'),
			'recruitmentjobposition' => array('/recruitment/class/recruitmentjobposition.class.php', 'RecruitmentJobPosition', 'job position', 'recruitment', 'recruitmentjobposition', 'read'),
			'websitepage' => array('/website/class/websitepage.class.php', 'WebsitePage', 'website page', 'website', 'read'),
			// Deliberately absent: user and salary (privacy/SEC precedent
			// #40313) - personal data cards never feed the prompt.
		);
		$ctxExtra = getDolGlobalString('AI_ASSISTANT_CONTEXT_ELEMENTS');	// Additional elements from external sources
		if ($ctxExtra) {
			$extraArr = json_decode($ctxExtra, true);
			if (is_array($extraArr)) {
				foreach ($extraArr as $extra) {
					if (!empty($extra['element']) && !empty($extra['classfile']) && !empty($extra['classname']) && !empty($extra['rights'][0]) && !isset($ctxMap[$extra['element']])) {
						$ctxMap[(string) $extra['element']] = array(
							(string) $extra['classfile'],
							(string) $extra['classname'],
							(string) ($extra['label'] ?? $extra['element']),
							(string) $extra['rights'][0],
							(string) ($extra['rights'][1] ?? 'read'),
							(string) ($extra['rights'][2] ?? '')
						);
					}
				}
			}
		}
		if ($ctxId > 0 && isset($ctxMap[$ctxElement]) && $user->hasRight($ctxMap[$ctxElement][3], $ctxMap[$ctxElement][4], $ctxMap[$ctxElement][5] ?? '')) {
			require_once DOL_DOCUMENT_ROOT.$ctxMap[$ctxElement][0];
			$ctxObj = new $ctxMap[$ctxElement][1]($db);
			if ($ctxObj->fetch($ctxId) > 0 && (empty($ctxObj->entity) || in_array((int) $ctxObj->entity, explode(',', getEntity($ctxElement))))) {
				$ctxThirdpartyName = '';
				if (empty($doRedactNames) && !empty($ctxObj->socid)) {
					// The counterparty NAME lets the model use name-based search
					// tools too; under redaction it is omitted - the ids suffice
					// and names must not travel to the provider.
					require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
					$ctxSoc = new Societe($db);
					if ($ctxSoc->fetch((int) $ctxObj->socid) > 0) {
						$ctxThirdpartyName = " (".dol_string_nohtmltag($ctxSoc->name).")";
					}
				}
				if (empty($doRedactNames) && $ctxElement === 'societe' && !empty($ctxObj->name)) {
					$ctxThirdpartyName = " (".dol_string_nohtmltag((string) $ctxObj->name).")";
				}
				// Under redaction, elements whose ref IS a personal/company name
				// (societe: ref = company name) must not leak it - the privacy
				// guard is pattern-based and cannot recognize arbitrary names.
				$ctxNamesToMask[] = (string) $ctxObj->ref;
				if (!empty($ctxObj->label)) {
					$ctxNamesToMask[] = (string) $ctxObj->label;
				}
				if (!empty($ctxObj->name)) {
					$ctxNamesToMask[] = (string) $ctxObj->name;
				}
				if (!empty($ctxObj->name_alias)) {
					$ctxNamesToMask[] = (string) $ctxObj->name_alias;	// the trade name is how people say it
				}
				$ctxRefPart = " with ref \"".$ctxObj->ref."\"";
				if (!empty($doRedactNames) && in_array($ctxElement, array('societe', 'contact'), true)) {
					$ctxRefPart = "";
				}
				$aiPageContextLine = "The user is currently viewing the ".$ctxMap[$ctxElement][2].$ctxRefPart." (id ".(int) $ctxObj->id.(!empty($ctxObj->socid) ? ", thirdparty id ".(int) $ctxObj->socid.$ctxThirdpartyName : $ctxThirdpartyName).").";
				$aiPageContextLine .= " When the user says \"this\"/\"it\" or refers to the current document, use these identifiers as tool arguments";
				if ($ctxElement === 'societe') {
					$aiPageContextLine .= " - in particular, this thirdparty id is the socid/customer id for any create or search tool";
				}
				$aiPageContextLine .= ". NEVER ask the user for ids already given here; pass names/refs the user wrote (products, etc.) directly in the matching ref arguments - tools resolve them.";
				if ($ctxElement === 'websitepage') {
					// A website page is known by its alias inside its website. The page has no entity: the website
					// fetch filters on it, so the context is dropped for a page of a website of another entity.
					$aiPageContextLine = '';
					require_once DOL_DOCUMENT_ROOT.'/website/class/website.class.php';
					$ctxWebsite = new Website($db);
					if ($ctxWebsite->fetch((int) $ctxObj->fk_website) > 0) {
						$aiPageContextLine = "The user is currently viewing the page with alias \"".$ctxObj->pageurl."\" (page id ".(int) $ctxObj->id.") of the website with ref \"".$ctxWebsite->ref."\" (website id ".(int) $ctxWebsite->id.").";
						$aiPageContextLine .= " When the user says \"this page\"/\"it\", use this page id as the pageid argument and this website id as the id argument of the website tools. NEVER ask the user for ids already given here.";
					}
				}
				if ($aiPageContextLine !== '') {
					$aiPageContextElement = $ctxElement;
				}
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("AI Pro: page context accepted: ".$ctxElement." #".$ctxId, LOG_INFO, 0, '_ai');
				}
			} else {
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("AI Pro: page context rejected (fetch/entity): ".$ctxElement." #".$ctxId, LOG_WARNING, 0, '_ai');
				}
			}
		} elseif ($ctxId > 0) {
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("AI Pro: page context rejected (whitelist/rights): ".$ctxElement." #".$ctxId, LOG_WARNING, 0, '_ai');
			}
		} elseif (!empty($data['context']['dashboard']) && is_string($data['context']['dashboard'])) {
			$dash = dol_string_nohtmltag(dol_substr($data['context']['dashboard'], 0, 60));
			if (preg_match('/^[a-z0-9 _-]+$/i', $dash)) {
				$aiPageContextLine = "The user is currently on the ".$dash." dashboard page. Questions about \"here\"/\"this page\" concern that module's data.";
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("AI Pro: dashboard context accepted: ".$dash, LOG_INFO, 0, '_ai');
				}
			}
		} elseif (!empty($data['context']['list']) && $ctxElement !== '' && (!empty($data['context']['filters']) || !empty($data['context']['ids']) || !empty($data['context']['selected']))) {
			// List context: the user's own search inputs on their own list
			// page, echoed back uninterpreted (sanitized + capped). Nothing is
			// fetched, so no rights question arises; the model maps these onto
			// tool arguments and the tools validate as always.
			$parts = array();
			$n = 0;
			foreach ((is_array($data['context']['filters'] ?? null) ? $data['context']['filters'] : array()) as $fk => $fv) {
				if (!is_string($fv) || !preg_match('/^(search_[a-z0-9_]+|sall|search_all|sortfield|sortorder)$/', (string) $fk)) {
					continue;
				}
				$parts[] = $fk."='".dol_string_nohtmltag(dol_substr($fv, 0, 120))."'";
				// Search values are names the user typed against real records:
				// same class of arbitrary string as a thirdparty name.
				$ctxNamesToMask[] = dol_string_nohtmltag(dol_substr($fv, 0, 120));
				if (++$n >= 12) {
					break;
				}
			}
			$idsPart = '';
			foreach (array('ids' => 100, 'selected' => 25) as $idkey => $cap) {
				if (!empty($data['context'][$idkey]) && is_array($data['context'][$idkey])) {
					$clean = array();
					foreach ($data['context'][$idkey] as $v) {
						if ((int) $v > 0) {
							$clean[] = (int) $v;
						}
						if (count($clean) >= $cap) {
							break;
						}
					}
					if (!empty($clean)) {
						$idsPart .= ($idkey === 'ids' ? " Visible row ids: " : " Checked/selected row ids (act on these when the user says the selected ones): ").implode(',', $clean).".";
					}
				}
			}
			if (!empty($parts) || $idsPart !== '') {
				$aiPageContextLine = "The user is currently viewing the \"".preg_replace('/[^a-z0-9_]/', '', $ctxElement)."\" list".(!empty($parts) ? " filtered by: ".implode(', ', $parts) : "").".".$idsPart;
				$aiPageContextLine .= " To act on \"this list\"/\"these records\"/\"the selected ones\", use these ids or translate the filters into the matching arguments of the list/report tools.";
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("AI Pro: list context accepted: ".$ctxElement." (".count($parts)." filters".($idsPart !== '' ? ", ids" : "").")", LOG_INFO, 0, '_ai');
				}
			}
		}
	}

	// This is to allow easy test of the parse_intent.php by calling the URL with param query=test
	if (empty($query) && in_array(GETPOST('query', 'alphanohtml'), array('/tools', '/toolsmcp'))) {
		$query = GETPOST('query', 'alphanohtml');
	}

	if (empty($query)) {
		ob_end_clean();
		echo json_encode(["status" => "ok"]);
		exit;
	}

	// Extract file attachments sent by the chat (paperclip flow). The JS embeds
	// cloud-parsed documents as "__FILE_ATTACHMENT__[mime]::<base64>" markers in
	// the query. They MUST be stripped here, before the privacy/thirdparty
	// candidate pipeline (which would run regexes over megabytes of base64), and
	// are handed to the LLM adapter as NATIVE multimodal parts — inlining base64
	// into the text prompt makes every provider fail or hallucinate.
	// Office documents (docx, odt, xlsx, xls, ods) are not taken natively by the LLM: they are
	// converted here into text with the bundled libraries, so the text is obfuscated like the prompt.
	// Every attached file is also kept on server side (ai_attachment_store()): the model gets its
	// reference (@attachmentN) to give to an upload tool, never has to copy its content.
	$aiCurrentAttachmentRefs = array();
	if (strpos($query, '__FILE_ATTACHMENT__[application/vnd.') !== false) {
		$officematches = array();
		preg_match_all('/__FILE_ATTACHMENT__\[(application\/vnd\.[^\]]*)\]::([A-Za-z0-9+\/=\r\n]+)/', $query, $officematches, PREG_SET_ORDER);
		foreach ($officematches as $officematch) {
			$officetype = ai_attachment_parse_marker_type($officematch[1]);
			$officeerror = '';
			$officetext = ai_convert_office_attachment_to_text($officetype['mime'], $officematch[2], $officeerror);
			if ($officetext === false) {
				ob_end_clean();
				echo json_encode(array(
					"tool" => "respond_to_user",
					"arguments" => array("message" => $officeerror)
				));
				exit;
			}
			$officeinfo = ai_attachment_store($officetype['mime'], $officetype['name'], $officematch[2]);
			if (!empty($officeinfo)) {
				$aiCurrentAttachmentRefs[] = $officeinfo['ref'];
			}
			$officepos = strpos($query, $officematch[0]);
			if ($officepos !== false) {
				$query = substr_replace($query, ai_attachment_describe($officeinfo)."\n".$officetext, $officepos, strlen($officematch[0]));
			}
		}
	}

	$attachments = array();
	if (strpos($query, '__FILE_ATTACHMENT__') !== false) {
		$query = preg_replace_callback(
			'/__FILE_ATTACHMENT__\[([^\]]*)\]::([A-Za-z0-9+\/=\r\n]+)/',
			/**
			 * @param string[] $m Regex matches: [1] = mime type (and name), [2] = base64 payload
			 * @return string
			 */
			static function (array $m) use (&$attachments, &$aiCurrentAttachmentRefs) {
				$type = ai_attachment_parse_marker_type($m[1]);
				$attachments[] = array(
					'mime' => $type['mime'],
					'data' => preg_replace('/\s+/', '', $m[2])
				);
				$info = ai_attachment_store($type['mime'], $type['name'], $m[2]);
				if (!empty($info)) {
					$aiCurrentAttachmentRefs[] = $info['ref'];
				}
				return ai_attachment_describe($info);
			},
			$query
		);
		$query = trim((string) $query);
		if ($query === '' || preg_match('/^\[attached document[^\]]*\]$/', $query)) {
			$query = 'Analyze the attached document and describe its content.';
		}
	}

	// Server-side gate on what the browser sent: MIME allowlist, size caps,
	// and the text conversion policy (binary documents cannot be masked, so when
	// attachments must be converted into text they must not go to a provider at all).
	$attachmenterror = '';
	if (!ai_validate_attachments($attachments, $attachmenterror)) {
		ob_end_clean();
		echo json_encode(array(
			"tool" => "respond_to_user",
			"arguments" => array("message" => $attachmenterror)
		));
		exit;
	}

	// Privacy (Name Resolution & Masking)
	$langs->loadLangs(array("main", "bills", "orders", "propal", "companies", "projects", "other"));

	// Translation key of Words we want to block in any language.
	$blockKeys = [
		// Objects (Nouns)
		'Bill',
		'Invoice',
		'Order',
		'Proposal',
		'Shipment',
		'Reception',
		'Contract',
		'SupplierInvoice',
		'SupplierOrder',
		'Project',
		'Task',
		'Product',
		'Service',
		'Ticket',
		'Event',
		'Agenda',
		'Member',
		'User',
		'ThirdParty',
		'Company',
		'Contact',
		// Actions (Verbs/Commands)
		'Search',
		'Find',
		'List',
		'Show',
		'Create',
		'Add',
		'Modify',
		'Delete',
		'Validate',
		'Send',
		// Other
		'Hello',
		'Test'
	];

	// Resolve keys to the actual current language
	$dynamicStopWords = [];
	foreach ($blockKeys as $key) {
		$word = $langs->transnoentities($key);
		if (!empty($word)) {
			$dynamicStopWords[] = dol_strtolower($word);
		}
	}

	// Additional stop words (for the moment hardcoded, to move in language files
	$additionalStopWords = ['proposition', 'devis'];

	// Add common short English/French/Spanish commands that users often type
	// regardless of the UI language.
	$commonCommands = ['show', 'find', 'search', 'list', 'get', 'voir', 'chercher', 'affiche', 'liste', 'montre', 'lista', 'buscar'];
	$dynamicStopWords = array_unique(array_merge($dynamicStopWords, $additionalStopWords, $commonCommands));		// $dynamicStopWords is an array of words

	if (getDolGlobalString("AI_DEBUG")) {
		dol_syslog("parse_intent.php We have dynamicStopWords: ".implode(',', $dynamicStopWords), LOG_DEBUG, 0, '_ai');
	}

	// Third parties named in the request, found by matching the text against
	// the words of their names and trade names in any order.
	// The phrase that names one is resolved to its id before the model is called.
	// Privacy guard level 2: the phrase becomes "socid:N" so the name never reaches the provider.
	// When several fit, or for a single word that is part of the whole name, the user chooses before anything
	// is sent: the answer is built locally and the choice comes back with the same request.
	// Privacy guard level 0 or 1: no lookup, the phrase is left as written and the model searches it (no question).
	$aiNamesToMask = array();	// names masked in everything sent: query, history, tool results
	$tpChoices = (!empty($data['thirdparty_choices']) && is_array($data['thirdparty_choices'])) ? $data['thirdparty_choices'] : array();
	// An attached document is data, not the request: the third parties it names
	// are not resolved to ids (that would rewrite the document the model is asked
	// to read), and the offsets below are taken on the request alone. Under the
	// privacy guard its names are still masked, like any other name.
	$aiDocuments = aiExtractDocumentBlocks($query, $langs);
	$query = $aiDocuments['text'];
	if (!empty($doRedactNames)) {
		foreach ($aiDocuments['blocks'] as $aiDocument) {
			$aiNamesToMask = array_merge($aiNamesToMask, aiThirdpartyNamesToMask($db, $user, $aiDocument, $dynamicStopWords));
		}
	}

	// Only under privacy guard level 2: below it, the request is sent as written (no "Name (socid:N)" added into
	// text the user wants written as is, like "add hello" when a third party is named "Hello").
	$tpFound = !empty($doRedactNames) ? aiFindThirdpartiesInText($db, $user, $query, aiThirdpartyNatureHint($query, $langs), $dynamicStopWords) : array();

	$tpAsk = null;
	$tpReplace = array();
	foreach ($tpFound as $mt) {
		$aiNamesToMask[] = $mt['raw'];
		$visibleIds = array();
		foreach ($mt['candidates'] as $cid => $c) {
			$aiNamesToMask[] = $c['name'];
			$aiNamesToMask[] = $c['name_alias'];
			if ($c['visible']) {
				$visibleIds[] = (int) $cid;
			}
		}
		$socidChosen = -1;
		if (isset($tpChoices[$mt['phrase']]) && is_numeric($tpChoices[$mt['phrase']])) {
			$chosen = (int) $tpChoices[$mt['phrase']];
			// Only one of the candidates offered for this phrase, or 0 (none).
			if ($chosen === 0 || in_array($chosen, $visibleIds, true)) {
				$socidChosen = $chosen;
			}
		}
		// A weak match (one word that is not the whole name) is confirmed by the
		// user, even when the word is not the start of the name ("Jensen" for "Jon Jensen LLC").
		// Under the guard the question is local.
		$weak = (!$mt['exact'] && $mt['words'] === 1 && !$mt['first']);
		if ($socidChosen < 0) {
			if (count($visibleIds) === 1 && !$weak) {
				$socidChosen = $visibleIds[0];
			} elseif (count($visibleIds) === 0) {
				$socidChosen = 0;	// nothing to offer: the name is masked
			} else {
				if ($tpAsk === null) {
					$tpAsk = $mt;
				}
				continue;
			}
		}
		if ($socidChosen > 0) {
			$tpReplace[] = array($mt['start'], $mt['end'], 'socid:'.$socidChosen);
		}
	}

	if ($tpAsk !== null) {
		$langs->loadLangs(array('companies', 'other'));
		$options = array();
		foreach ($tpAsk['candidates'] as $cid => $c) {
			if (!$c['visible']) {
				continue;
			}
			$nat = array();
			if (in_array($c['client'], array(1, 3))) {
				$nat[] = $langs->transnoentitiesnoconv('Customer');
			}
			if (in_array($c['client'], array(2, 3))) {
				$nat[] = $langs->transnoentitiesnoconv('Prospect');
			}
			if ($c['fournisseur'] == 1) {
				$nat[] = $langs->transnoentitiesnoconv('Supplier');
			}
			$options[] = array(
				'id' => (int) $cid,
				'label' => $c['name'].($c['name_alias'] !== '' ? ' ('.$c['name_alias'].')' : '').(!empty($nat) ? ' - '.implode(', ', $nat) : '').($c['town'] !== '' ? ' - '.$c['town'] : '')
			);
		}
		$finalResponse = array(
			'tool' => 'ask_for_clarification',
			'arguments' => array(
				'question' => $langs->transnoentitiesnoconv(count($options) === 1 ? 'AIIsThisThirdparty' : 'AIWhichThirdparty', $tpAsk['raw']),
				'thirdparty_choice' => array('phrase' => $tpAsk['phrase'], 'options' => $options)
			)
		);
		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog("parse_intent.php ".count($options)." third parties fit '".$tpAsk['phrase']."': the user chooses before anything is sent", LOG_DEBUG, 0, '_ai');
		}
		ai_log_request($db, $user, aiRestoreDocumentBlocks($query, $aiDocuments['blocks']), $finalResponse, 'local', microtime(true) - $startTime, 1.0, 'Confirm');
		ob_end_clean();
		echo json_encode($finalResponse);
		exit;
	}

	// Right to left, so the offsets of the earlier phrases stay valid.
	usort($tpReplace,
		/**
		 * @param array{0:int, 1:int, 2:string} $a Replacement
		 * @param array{0:int, 1:int, 2:string} $b Replacement
		 * @return int
		 */
		function ($a, $b) {
			return $b[0] - $a[0];
		});
	foreach ($tpReplace as $r) {
		$query = substr($query, 0, $r[0]).$r[2].substr($query, $r[1]);
	}
	$query = aiRestoreDocumentBlocks($query, $aiDocuments['blocks']);

	// Token usage of the LLM call, filled after the adapter answered.
	$usageContext = array();

	// Apply privacy guard if enabled
	$guard = null;
	if ($doRedact && class_exists('PrivacyGuard')) {
		$guard = new PrivacyGuard();
		$query = $guard->mask($doRedactNames ? $guard->maskNames($query, $aiNamesToMask) : $query);
	}
	// Text of the user only, for the intent classifier: the English notes appended to $query
	// (e.g. "the task" below) must not activate a category and filter out the tools really asked for.
	$queryForIntent = $query;	// Not an SQL request, it is the text of the user @phan-suppress-current-line SqlInjection
	// Files kept from earlier messages: the model can still give their reference to an upload tool
	$aiAttachmentsNote = ai_attachment_list_note($aiCurrentAttachmentRefs);
	if ($aiAttachmentsNote !== '') {
		$query .= "\n\n".($guard !== null ? $guard->mask($aiAttachmentsNote) : $aiAttachmentsNote);
	}
	if ($guard !== null) {
		// In-context reinforcement, adjacent to the placeholders themselves:
		// weak models weigh nearby text far more than distant system rules, and
		// the system-rule variant alone proved insufficient in the field.
		if (strpos($query, '[[') !== false) {
			$query .= "\n\n(Note: tokens like [[REF_1]] or [[ADDR_2]] above are privacy-masked real values. Use them verbatim as tool argument values - they are replaced with the real data before execution. Do not refuse the task because of them and do not ask the user to re-provide masked details.)";
		}
	}

	// AI Execution
	$intentJSON = null;
	$confidence = 0.0;
	$allToolsSchema = [];

	if ($serviceKey && $serviceKey !== '-1') {
		$providerUsed = $serviceKey;
		$mcp = new McpHandler($db, $user, $conf, McpHandler::CTX_ASSISTANT);
		$mcp->loadTools();		// This fill array ->loadedTools and ->toolsByName from tools found into ai/tools/

		// Two schemas are maintained:
		//   $allToolsSchema  — full list including system tools; used ONLY for post-LLM validation.
		//   $llmToolsBase   — system tools excluded (is_system=>true filtered out in McpHandler);
		// This separation guarantees ask_for_confirmation, respond_to_user, etc. are
		// never visible to the model, preventing the LLM from calling them directly.
		$allToolsSchema = $mcp->getToolsSchema();
		$llmToolsBase   = $mcp->getToolsSchemaForLLM();

		$s = '';
		// '/toolsmcp': the tools allowed to the MCP server (AI_MCP_SERVER_ALLOWED_TOOLS) instead of the assistant
		$isMcpServerList = ($query == '/toolsmcp');

		// Special case we ask debug info: the tool families found into ai/tools/
		if ($query == '/tools' || $query == '/toolsmcp') {
			if ($isMcpServerList) {
				$mcp = new McpHandler($db, $user, $conf, McpHandler::CTX_MCP_SERVER);
				$mcp->loadTools();
				$allToolsSchema = $mcp->getToolsSchema();
				$llmToolsBase   = $mcp->getToolsSchemaForLLM();
			}
			$s .= '<div class="ai-tools-debug">';
			$s .= '<strong>Tool families loaded ('.count($mcp->loadedTools).')</strong>';
			$s .= '<ul class="small">';
			// Tools allowed by the setup of the assistant or of the MCP server (system tools are always allowed)
			$allowedToolNames = McpHandler::resolveAllowList(getDolGlobalString($isMcpServerList ? 'AI_MCP_SERVER_ALLOWED_TOOLS' : 'AI_ASSISTANT_ALLOWED_TOOLS'), array_keys($mcp->toolsByName));
			// System families (conversation...) are shown last, like their tools in the list below
			$sortedToolFamilies = array();
			foreach ($mcp->loadedTools as $familyKey => $familyInstance) {
				if (!(method_exists($familyInstance, 'isSystem') && $familyInstance->isSystem())) {
					$sortedToolFamilies[$familyKey] = $familyInstance;
				}
			}
			foreach ($mcp->loadedTools as $familyKey => $familyInstance) {
				if (method_exists($familyInstance, 'isSystem') && $familyInstance->isSystem()) {
					$sortedToolFamilies[$familyKey] = $familyInstance;
				}
			}
			foreach ($sortedToolFamilies as $familyKey => $familyInstance) {
				/** @param object $instance */
				$toolNamesInFamily = array_keys(array_filter($mcp->toolsByName, function ($instance) use ($familyInstance): bool {
					return $instance === $familyInstance;
				}));
				$isSystemFamily = (method_exists($familyInstance, 'isSystem') && $familyInstance->isSystem());
				$nbDisabled = $isSystemFamily ? 0 : count(array_diff($toolNamesInFamily, $allowedToolNames));
				$nbInFamily = count($toolNamesInFamily) - $nbDisabled;
				$s .= '<li><strong>'.dol_escape_htmltag((string) $familyKey).'</strong> <span class="opacitymedium">'.dol_escape_htmltag(get_class($familyInstance)).' - '.$nbInFamily.' tool(s)</span>';
				if ($nbDisabled > 0) {
					$s .= '<br><span class="opacitymedium">... '.$nbDisabled.' other tool(s) are disabled in the '.($isMcpServerList ? 'MCP server' : 'AI assistant').' setup</span>';
				}
				$s .= '</li>';
			}
			$s .= '</ul>';
		}

		$histTurns = (!empty($data['history']) && is_array($data['history'])) ? aiChatHistoryTurns($db, $user, array_slice($data['history'], -aiChatContextMaxMessages())) : array();

		// Set by the chat after a load_tools answer, for every round of the question
		$loadedObjects = aiLoadToolsObjects($data['objects'] ?? null, $llmToolsBase, false);
		// Bytes of the JSON of the tools over which only the catalog of objects is sent (aiSelectTools()), 0 for no budget
		$toolsMaxSize = getDolGlobalInt('AI_ASSISTANT_TOOLS_MAX_SIZE', 32000);
		$detectedCategories = classifyIntentUniversal($queryForIntent, $langs);
		$toolSelection = aiSelectTools($llmToolsBase, array(
			'query' => $queryForIntent,
			'element' => $aiPageContextElement,
			'turns' => $histTurns,
			'latin' => !isComplexScript($queryForIntent),
			'requested' => $loadedObjects
		), $detectedCategories, $toolsMaxSize, $langs);
		$toolsSchema = $toolSelection['tools'];

		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog("AI Pro: categories ".json_encode($detectedCategories).", mode ".$toolSelection['mode'].", objects ".json_encode($toolSelection['objects']).". Filtered to ".count($toolsSchema)." tools.", LOG_DEBUG, 0, '_ai');
		}

		// Detect relevant tools that were filtered out (by rights or allow-list) so the
		// LLM can be told why a capability seems missing instead of guessing.
		$filteredToolsNote = '';
		$filteredOutTools = $mcp->getFilteredOutToolsInfo();
		if (!empty($filteredOutTools)) {
			// Use the unfiltered schema for object detection: the filtered-out tools
			// must still be visible to classifyQueryObjects(), otherwise a query about
			// an object whose only tools are filtered would detect no object at all.
			$allToolsUnfiltered = $mcp->getToolsSchemaUnfiltered();
			$unfilteredByName = array_column($allToolsUnfiltered, null, 'name');
			$detectedObjects = aiQueryObjects($queryForIntent, $aiPageContextElement, $histTurns, $langs, $allToolsUnfiltered, !isComplexScript($queryForIntent));
			$relevantFiltered = array();
			foreach ($filteredOutTools as $toolName => $reason) {
				if (!isset($unfilteredByName[$toolName])) {
					continue;
				}
				$toolDef = $unfilteredByName[$toolName];
				$toolObjects = (array) ($toolDef['objects'] ?? array());
				$toolCategories = (array) ($toolDef['categories'] ?? array());
				$matchesObject = !empty(array_intersect($toolObjects, $detectedObjects));
				$matchesCategory = !empty(array_intersect($toolCategories, array_merge(array('global'), $detectedCategories)));
				if ($matchesObject || $matchesCategory) {
					$relevantFiltered[$toolName] = $reason;
				}
			}
			if (!empty($relevantFiltered)) {
				$parts = array();
				foreach ($relevantFiltered as $toolName => $reason) {
					if (strpos($reason, 'rights:') === 0) {
						$right = substr($reason, 7);
						$parts[] = $toolName." (missing right: ".$right.")";
					} else {
						$parts[] = $toolName." (disabled in AI assistant setup allow-list)";
					}
				}
				$filteredToolsNote = "\n\n## Unavailable tools\nThe following tools exist but are NOT available to the current user. If the user asks for one of these actions, explain plainly that it is not allowed and why, and suggest contacting an administrator:\n- ".implode("\n- ", $parts)."\n";
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("AI Pro: filtered out relevant tools: ".json_encode($relevantFiltered), LOG_DEBUG, 0, '_ai');
				}
			}
		}

		// If we are sending a lot of tools (Non-Latin or Fallback), we strip descriptions.
		// The 20-tool threshold was likely chosen for GPT-3.5 (4K context window). Modern
		// LLMs handle the full schema trivially: Gemini 2.5 Flash has a 1M token context,
		// GPT-4o has 128K, Claude Sonnet has 1M. Compression hurts more than it helps
		// today because it also truncates tool *descriptions* (down to 3 words), which
		// breaks tool selection (e.g. "create_other_document" becomes "Create documents
		// other" -- the LLM then thinks supplier_invoice creation is not available).
		// We raise the threshold to 100 to effectively disable compression for the
		// default install (~30 tools), while still leaving a safety net for very large
		// custom installs that register dozens of additional addMcpTools hooks.
		$toolsSchema = sortAiToolsByObjectBlock($toolsSchema);
		$isLargeSchema = aiToolsAreLargeSchema($toolsSchema);
		$toolsForLLM = cleanToolSchemaForLLM($toolsSchema, $isLargeSchema);


		// Special case we ask debug info
		if ($query == '/tools' || $query == '/toolsmcp') {
			// Then the complete list of tools, one folded block per tool, its parameters as indented JSON:
			// the tools of the assistant, that may be sent to the LLM, then the system tools, that never are.
			// The query '/tools' or '/toolsmcp' matches no business object, so the selection it would give is not shown.
			$systemTools = array_values(array_filter($allToolsSchema, /** @param array<string,mixed> $toolDef */ static function (array $toolDef): bool {
				return !empty($toolDef['is_system']);
			}));
			$s .= '<strong>Tools of the '.($isMcpServerList ? 'MCP server' : 'assistant').' ('.count($llmToolsBase).')</strong>';
			foreach ($llmToolsBase as $toolDef) {
				$toolName = (string) ($toolDef['name'] ?? '');
				$s .= '<details class="ai-tools-tool">';
				$s .= '<summary><strong>'.dol_escape_htmltag($toolName).'</strong>';
				if (isset($mcp->toolsByName[$toolName])) {
					$s .= ' <span class="opacitymedium small">'.dol_escape_htmltag(get_class($mcp->toolsByName[$toolName])).'</span>';
				}
				$s .= '</summary>';
				$s .= '<div class="small">'.dol_nl2br(dol_escape_htmltag((string) ($toolDef['description'] ?? ''), 1, 1)).'</div>';
				$s .= '<pre class="small">'.dol_escape_htmltag((string) json_encode($toolDef['inputSchema'] ?? $toolDef['parameters'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, 1).'</pre>';
				$s .= '</details>';
			}
			// The MCP server never offers the system tools (answer channels of the chat only)
			if ($isMcpServerList) {
				$systemTools = array();
			} else {
				$s .= '<strong>'.dol_escape_htmltag($langs->trans('SystemTools')).' ('.count($systemTools).')</strong>';
			}
			foreach ($systemTools as $toolDef) {
				$toolName = (string) ($toolDef['name'] ?? '');
				$s .= '<details class="ai-tools-tool">';
				$s .= '<summary><strong>'.dol_escape_htmltag($toolName).'</strong>';
				if (isset($mcp->toolsByName[$toolName])) {
					$s .= ' <span class="opacitymedium small">'.dol_escape_htmltag(get_class($mcp->toolsByName[$toolName])).'</span>';
				}
				$s .= '</summary>';
				$s .= '<div class="small">'.dol_nl2br(dol_escape_htmltag((string) ($toolDef['description'] ?? ''), 1, 1)).'</div>';
				$s .= '<pre class="small">'.dol_escape_htmltag((string) json_encode($toolDef['inputSchema'] ?? $toolDef['parameters'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, 1).'</pre>';
				$s .= '</details>';
			}
			$s .= '</div>';

			// 'html': already escaped here, shown as is by the chat instead of
			// going through its markdown rendering.
			$finalResponse = [
				"tool" => "respond_to_user",
				"arguments" => [
					"message" => count($llmToolsBase)." tool(s)",
					"html" => $s
				]
			];

			// Log the low confidence response
			//ai_log_request($db, $user, $query, $finalResponse, $providerUsed, microtime(true) - $startTime, $confidence, 'low_confidence', $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);

			ob_end_clean();
			echo json_encode($finalResponse);
			exit;
		}



		// Build System Prompt
		$systemPrompt = getDolGlobalString('AI_INTENT_PROMPT') ?: getAiAssistantDefaultPrompt();
		$systemPrompt .= "\n\n";

		$systemRules = "## Rules:\n";
		$systemRules .= "* Respond ONLY JSON and ensure any json string does not contains special chars and are correctly json encoded.\n";
		$systemRules .= '* Answer a JSON message: {"type": "message", "content": "..."} or {"tool":..., "arguments":{...}}'."\n";
		$systemRules .= "* ALWAYS write user-facing text (the message/question/answer argument values) in the SAME LANGUAGE as the user's message. English context notes, tool names, or schemas never change the response language.\n";
		$systemRules .= "* When a tool matches the user request, use it to fulfill the user's request - never explain limitations, and never claim a capability is missing while a matching tool is listed.\n";
		// Pure LLM tasks need no tool: without this rule, the model refuses them because no tool "generates text".
		$systemRules .= "* When the request needs no Dolibarr data and no Dolibarr action (write or rewrite a text, an article or an email, translate, summarize, explain, answer a general question...), do it yourself and answer directly with {\"type\": \"message\", \"content\": \"...\"}. Never refuse such a request because no tool matches it.\n";
		$systemRules .= "* Only when the request needs Dolibarr data or a Dolibarr action that genuinely NO tool can do, use `respond_to_user` to say so plainly instead of guessing a business reason.\n";
		$systemRules .= "\n";

		$systemPrompt .= $systemRules;

		// If option is on, we disable all tools
		$catalogPrompt = '';
		if (getDolGlobalString('AI_ASSISTANT_DISABLE_TOOLS')) {
			$toolsForLLM = array();
		} elseif ($toolsMaxSize > 0) {
			$catalogPrompt = aiToolsCatalogPrompt($llmToolsBase);
			$systemPrompt .= $catalogPrompt;
		}

		$systemPrompt .= "## Tools:\n" . json_encode($toolsForLLM, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
		if ($filteredToolsNote !== '') {
			$systemPrompt .= $filteredToolsNote;
		}
		$systemPrompt .= "\n";

		$systemPrompt .= "### sqlfilters format\n";
		$systemPrompt .= "- Criterion: (field:operator:value). Each criterion has its own parentheses.\n";
		$systemPrompt .= "- field: [a-zA-Z0-9_.]+ (e.g. t.ref).\n";
		$systemPrompt .= "- operator: = != < > <= >= like notlike in notin is isnot.\n";
		$systemPrompt .= "- value:\n";
		$systemPrompt .= "  - 'text' or 'date' in single quotes, number, NULL, __NOW__ or __USER_ID__;\n";
		$systemPrompt .= "  - never ( ) or a quote inside;\n";
		$systemPrompt .= "  - like/notlike: % and _ wildcards;\n";
		$systemPrompt .= "  - in/notin: comma-separated list, no parentheses (1,2,3);\n";
		$systemPrompt .= "  - is/isnot: NULL only.\n";
		$systemPrompt .= "- Combining: terms joined only by AND or OR (uppercase, surrounded by spaces).\n";
		$systemPrompt .= "  Free nesting with balanced parentheses. No NOT.\n";
		$systemPrompt .= "  Do not mix AND and OR at the same level without parentheses.\n";
		// Disabled for the moment, as this could not be a generic rule of sqlfilters
		// Wait test to see why we need this. We should not need it if field fk_soc is defined on each tool.
		//$systemPrompt .= "- No sub-query (SELECT ...): to filter on a third party, use thirdparty_ids or (t.fk_soc:=:id) with its id.\n";
		$systemPrompt .= "\n";
		$systemPrompt .= "Valid:   ((t.client:=:1) OR (t.client:in:2,3)) AND (t.nom:like:'a%')\n";
		$systemPrompt .= "Invalid: t.ref:=:'A' | (t.ref = 'A') | (t.status:in:(1,2)) | NOT (t.status:=:1) | ((t.a:=:1)\n";
		$systemPrompt .= "\n";

		// When redaction is active, the model sees [[TYPE_N]] placeholders where
		// PII was. Without this rule it refuses tasks needing those values
		// with it, placeholders travel verbatim through tool arguments and are restored server-side
		// (unmaskAiResponse on the raw intent JSON) before execution, so the
		// cloud never sees the data and the task still completes.
		if ($doRedact) {
			$systemPrompt .= "## Privacy rules\n";
			$systemPrompt .= "Privacy masking is active: values like [[REF_1]], [[ADDR_2]], [[EMAIL_3]], [[PHONE_4]], [[ZIP_5]], [[NAME_6]] are masking real data, and socid:N is a third party given by its id. Treat them as valid values: when a tool argument needs such a datum, pass the placeholder exactly as written — it is replaced by the real value before execution. Never refuse a task because values look masked, and never invent replacements for them.";
			$systemPrompt .= "\n";
		}

		// What changes on every call goes after the history, at the end of the last user message:
		// a local model reuses only the prompt prefix shared with its previous call.
		$date = new DateTime('now', new DateTimeZone('UTC'));
		$promptTail = "\n\n## Date\n";
		$promptTail .= "Current UTC date: " . $date->format('Y-m-d\TH:i:sP')." and User timezone: ".($_SESSION['dol_tz_string'] ?? 'UTC').".\n";
		$systemPrompt .= "## Context\n";
		if (!empty($aiPageContextLine)) {
			// Masked like the query itself: under enforced redaction the ref
			// becomes a placeholder that is restored server-side in tool
			// arguments; the numeric ids the tools need stay usable.
			// Mask once, use for both the system line and the user anchor:
			// names first (dictionary - arbitrary strings the patterns cannot
			// see), then the pattern pass for refs, emails, IBANs and the rest.
			if (!empty($doRedact) && !empty($guard)) {
				$aiPageContextLine = $guard->mask($doRedactNames ? $guard->maskNames($aiPageContextLine, $ctxNamesToMask) : $aiPageContextLine);
			}
			$systemPrompt .= "Page context: ".$aiPageContextLine."\n";
			$systemPrompt .= "If the user asks which page or record they are on, answer from this page context with respond_to_user, without calling another tool.\n";
		}
		// The acting user's identity: the rowid alone lets the model resolve
		// 'me' in sqlfilters (__USER_ID__ covers it too) and in user fields of
		// write calls — no personal data sent to the provider for this.
		$systemPrompt .= "Current user rowid: ".((int) $user->id)."\n";
		// A bare date is not enough for weaker models: state explicitly that
		// relative periods are the assistant's job to resolve, not the user's.
		$systemPrompt .= "Resolve relative periods yourself from the current date — today, yesterday, this week, this month, last month, this quarter, this year — into explicit YYYY-MM-DD values for date parameters (e.g. this month = first day of the current month to the current date). Never ask the user for dates you can compute.\n";

		// Get API configuration
		$servicesList = getListOfAIServices();
		$apiKey = getDolGlobalString('AI_API_' . strtoupper($serviceKey) . '_KEY');

		if (preg_match('/^crypt:/', $apiKey)) {
			$apiKey = dolDecrypt($apiKey, $conf->file->instance_unique_id);
		}

		$defUrl = $servicesList[$serviceKey]['url'] ?? '';
		$url = getDolGlobalString('AI_API_' . strtoupper($serviceKey) . '_URL') ?: $defUrl;
		// The model defaults declared in getListOfAIServices() are nested:
		//   $servicesList[$key]['textgeneration'] = ['default' => 'model-name']
		// Reading 'textgeneration' without ['default'] returns the inner array, which
		// then fails the (string) type-hint of UniversalLLMAdapter's 4th argument with:
		//   "Argument #4 ($model) must be of type string, array given"
		//
		// The admin UI (htdocs/ai/admin/setup.php "Prompt and custom AI models" tab) also
		// stores the per-function model under AI_API_<SERVICE>_MODEL_TEXT (matching the
		// convention already used by Ai::generateContent() for the same data). The
		// previous lookup used AI_API_<SERVICE>_MODEL which is never written by that
		// form, so the user-configured model was silently ignored.
		$rawDefault = $servicesList[$serviceKey]['textgeneration'] ?? null;
		if (is_array($rawDefault)) {
			$defModel = $rawDefault['default'] ?? 'gpt-4o-mini';
		} else {
			$defModel = $rawDefault ?: 'gpt-4o-mini';
		}
		$prefix = 'AI_API_' . strtoupper($serviceKey);
		$model = getDolGlobalString($prefix . '_MODEL_TEXT')
			?: getDolGlobalString($prefix . '_MODEL')
			?: $defModel;
		// Defensive: coerce to string if anyone stored an array in this constant
		if (is_array($model)) {
			$model = $model['default'] ?? $defModel;
		}
		if (!is_string($model) || $model === '') {
			$model = (string) $defModel;
		}
		// Optional per-request model override sent by the chat model picker.
		// Sanitized to the provider model-id charset; empty/invalid = keep default.
		if (!empty($data['model']) && is_string($data['model'])) {
			$reqModel = preg_replace('/[^a-zA-Z0-9._:\/-]/', '', $data['model']);
			if ($reqModel !== '' && strlen($reqModel) <= 100) {
				$model = $reqModel;
			}
		}
		$adapterType = $servicesList[$serviceKey]['adapter_type'] ?? 'openai';


		// The request.
		// var_dump($query);

		if (!empty($apiKey)) {
			$adapter = new UniversalLLMAdapter($adapterType, $apiKey, $url, $model, $timeout);
			$adapter->setReasoningEffort(getAiReasoningEffort($serviceKey));
			$adapter->setTemperature(getAiTemperature($serviceKey));

			dol_syslog("parse_intent.php Prepare call AI API for model=".$model, LOG_DEBUG);
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("parse_intent.php Prepare call AI API for model=".$model, LOG_DEBUG, 0, '_ai');
			}

			// In-context page-context reinforcement: weak models ignore context
			// buried in the system prompt (same lesson as the privacy
			// placeholders) - a short line adjacent to the query is what
			// actually works. Masked like everything else under redaction.
			if (!empty($aiPageContextLine)) {
				// Keep the user-turn anchor MINIMAL: verbose instructions in
				// the user message destabilize weaker models (field-observed:
				// hallucinated tool names appeared with the long form). The
				// full coaching stays in the system Page-context line above.
				$aiPageContextShort = strtok($aiPageContextLine, ".").".";
				$query .= "\n\n(Context: ".$aiPageContextShort.")";
			}

			// Pinned context turns: past exchanges the user EXPLICITLY selected in
			// the chat (nothing is carried over by default - context is opt-in, so
			// its token cost is a visible, deliberate choice). Hard-sanitized here:
			// roles constrained, embedded attachment payloads stripped (attachments
			// stay one-shot), per-turn and global caps, privacy redaction applied.
			$history = array();
			if (!empty($histTurns)) {
				$histBudget = getDolGlobalInt('AI_CHAT_CONTEXT_MAX_SIZE', 250000);	// in characters
				$histTurnMaxSize = $histBudget;	// cap of one turn, same as the whole budget
				// Newest first, so the budget drops the oldest turns; put back in chronological order after.
				foreach (array_reverse($histTurns) as $turn) {
					$htext = preg_replace('/__FILE_ATTACHMENT__\[[^\]]*\]::[^\s]+/', '[attachment removed]', $turn['text']);
					$htext = trim((string) $htext);
					if ($htext === '') {
						continue;
					}
					if ($guard && $doRedactNames) {
						// Names before the cut: half a name would no longer match.
						$hdata = json_decode((string) preg_replace('/^\[[^\]]*\]\s*/', '', $htext), true);
						$htext = $guard->maskNames($htext, array_merge($aiNamesToMask, aiThirdpartyNamesToMask($db, $user, $htext, $dynamicStopWords, $hdata)));
					}
					if (dol_strlen($htext) > $histTurnMaxSize) {
						$htext = dol_substr($htext, 0, $histTurnMaxSize).' ...';
					}
					if ($guard) {
						$htext = $guard->mask($htext);
					}
					$histBudget -= dol_strlen($htext);
					if ($histBudget < 0) {
						break;
					}
					$history[] = array('role' => $turn['role'], 'text' => ($turn['role'] === 'assistant' ? aiHistoryTurnForModel($htext) : $htext));
				}
				$history = array_reverse($history);

				// The cut may start the history on an answer whose question was dropped: remove such
				// orphan answers (some providers want a user turn first), but never the search result of a followup.
				while (count($history) > ($isFollowup ? 1 : 0) && $history[0]['role'] === 'assistant') {
					array_shift($history);
				}
			}

			// Cross-conversation memory (opt-in, off by default): recent turns of
			// this same user in OTHER chats, so "the invoice I asked about on
			// Friday" resolves on Monday. Admin enables it with the constant
			// AI_CHAT_MEMORY_CROSS_CONVERSATIONS; per-turn privacy masking and a
			// hard budget apply exactly like for pinned history above.
			if (getDolGlobalInt('AI_CHAT_MEMORY_CROSS_CONVERSATIONS')) {
				$memSql = "SELECT m.role, m.content_raw FROM ".$db->prefix()."ai_chat_message AS m JOIN ".$db->prefix()."ai_chat_conversation AS c ON c.rowid = m.fk_conversation WHERE c.entity IN (".getEntity('ai_chat_conversation').") AND c.fk_user = ".((int) $user->id)." AND m.is_error = 0 AND m.content_raw <> ''";
				$memConvId = !empty($data['conversation_id']) ? (int) $data['conversation_id'] : 0;
				if ($memConvId > 0) {
					$memSql .= " AND c.rowid <> ".((int) $memConvId);
				}
				$memSql .= " ORDER BY m.rowid DESC LIMIT 24";
				$memRes = $db->query($memSql);
				if ($memRes) {
					$memTurns = array();
					$memHistory = array();
					while ($mobj = $db->fetch_object($memRes)) {
						$memTurns[] = $mobj;
					}
					$memBudget = 3000;
					foreach (array_reverse($memTurns) as $mobj) {
						$mtext = trim((string) $mobj->content_raw);
						if ($mtext === '') {
							continue;
						}
						if ($guard) {
							$mtext = $doRedactNames ? $guard->maskNames($mtext, $aiNamesToMask) : $mtext;
							$mtext = $guard->mask($mtext);
						}
						if (dol_strlen($mtext) > 800) {
							$mtext = dol_substr($mtext, 0, 800).' ...';
						}
						$memBudget -= dol_strlen($mtext);
						if ($memBudget < 0) {
							break;
						}
						$memHistory[] = ((string) $mobj->role === 'assistant') ? array('role' => 'assistant', 'text' => '[earlier conversation] '.aiHistoryTurnForModel($mtext)) : array('role' => 'user', 'text' => '[earlier conversation] '.$mtext);
					}
					// Older context goes first: cross-conversation turns before pinned.
					$history = array_merge($memHistory, $history);
					$db->free($memRes);
				}
			}

			// With past turns in the payload, the model must know what they are
			// for. Two consecutive user turns (a request whose action the user
			// cancelled, then a new one) read as "two things to do", and with a
			// single tool call per answer the model picks the older one - field
			// case: "set the phone of X" answered by creating "X bis".
			if (!empty($history)) {
				$systemPrompt .= "\n\nCONVERSATION CONTEXT: the earlier turns are context only, to resolve references needed for final action. The ONLY request to act on is the LAST user message. Never resume, redo or complete an earlier request, even one that looks unanswered or unfinished.";
			}
			if (!$isFollowup) {
				// The chat runs the search, then calls back with its result so the action can follow.
				$promptTail .= "\n## Rules\n* If you need to do a search before performing the action the user asked, answer with a search tool `api_theobjecttosearch_list` and add \"needs_followup\": true at the top level of the JSON, next to \"tool\", the result of the search is then sent back to you to perform the action. Do not add it if the requested search is itself the FINAL answer.\n";
			} elseif (!$isLastFollowup) {
				$promptTail .= "\n\nSTEP 2: the tool you chose for the last user message was already executed; its result is the last assistant turn. Now perform the action the user asked for in the last user message, with the ids found in that result.";
				$promptTail .= " Run another search only in these 2 cases: to find a DIFFERENT kind of object still needed for the action, or to retry ONE time a search that returned nothing, with less restrictive criteria. A search for the same objects must never be run more than 2 times in total, even with other or less restrictive criteria.";
				$promptTail .= " Add \"needs_followup\": true to such a search only if it is a step toward the action asked, not if it is itself the FINAL answer.";
				$promptTail .= " If the result does not identify one object with certainty, or the action cannot be done, answer with respond_to_user and say why.";
			} else {
				$promptTail .= "\n\nSTEP 3 (LAST STEP): the searches you chose for the last user message were already executed; their results are the last assistant turn. Now perform the action the user asked for in the last user message, with the ids found in these results, or give your final answer with respond_to_user.";
				$promptTail .= " Do NOT run any search again, even with other or less restrictive criteria, and do not add needs_followup. If the results do not identify one object with certainty, are empty, or the action cannot be done, answer with respond_to_user and say why.";
			}

			// The rules come before the long tools list. Small models weigh what is
			// near the question far more, and drift to another language when this
			// rule is only up there: repeat it last.
			$systemPrompt .= "\n\nREMINDER: write all user-facing text (message, question, answer) in the SAME LANGUAGE as the user's message.";

			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog('parse_intent.php systemPrompt = '.$systemPrompt, LOG_DEBUG, 0, '_ai');
				dol_syslog('parse_intent.php query = '.$query.$promptTail, LOG_DEBUG, 0, '_ai');
			}

			// Sent as separate messages, so not in the systemPrompt (masked when privacy masking is on).
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog('parse_intent.php history = '.json_encode($history, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOG_DEBUG, 0, '_ai');
			}

			// Call LLM and get answer string
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("parse_intent.php call LLM - ".($isFollowup ? "step ".($followupRound + 1).": followup with the result of the search sent back by the chat" : "step 1: initial request")." (history turns: ".count($history).")", LOG_INFO, 0, '_ai');
			}
			// Attachments of a kind the model rejected before in the session are not sent again
			$attachmentsForModel = ai_attachment_filter_for_model($attachments, $serviceKey, $model);
			$aiAttachmentsHiddenNote = "\n\n(Note: the content of the attached files is not visible to you, this model does not read this type of file. You can still give their reference to a tool.)";
			if (count($attachmentsForModel) < count($attachments)) {
				$query .= $aiAttachmentsHiddenNote;
			}
			$attachments = $attachmentsForModel;	// Only what is sent, for the error messages below
			// Releases the session lock during the long AI call: $_SESSION changes after this line are not saved unless the session is reopened.
			$sessionReleased = session_write_close();
			$rawResponse = $adapter->generate($systemPrompt, $query.$promptTail, 'text', $attachmentsForModel, $history);
			// The provider rejected the attachments (e.g. "Image input is not enabled for this model"):
			// remember it for the session and ask again without them, the model still has their references.
			if (!empty($attachmentsForModel) && is_string($rawResponse) && strpos($rawResponse, 'Error:') === 0
				&& !UniversalLLMAdapter::isModelUnavailableError($rawResponse)
				&& preg_match('/\b(?:file|files|pdf|document|image_url|image|images|attachment|content.?type|mime|multimodal|vision)\b/i', $rawResponse)) {
				dol_syslog("parse_intent.php attachments rejected by ".$serviceKey."/".$model.", ask again without them: ".dol_trunc($rawResponse, 200), LOG_WARNING);
				if ($sessionReleased) {
					dol_session_start();
				}
				ai_attachment_mark_rejected_by_model($attachmentsForModel, $serviceKey, $model);
				if ($sessionReleased) {
					session_write_close();
				}
				$attachments = array();
				$query .= $aiAttachmentsHiddenNote;
				$rawResponse = $adapter->generate($systemPrompt, $query.$promptTail, 'text', array(), $history);
			}

			// $rawResponse should be a json string with format '{"tool":..., "arguments":{text answer}}' but sometimes it is just 'text answer'
			// Commented for production version, the raw response can already be seen into dolibarr_curl.log
			//dol_syslog('parse_intent.php rawResponse='.var_export($rawResponse, true), LOG_DEBUG, 0, '_ai');
			//var_dump($rawResponse);exit;

			// Capture logs
			$rawRequestLog = $adapter->lastRequest;
			$rawResponseLog = $adapter->lastResponse;

			// Token usage for the cost columns of the request log: reported by
			// the provider inside the response, captured by the adapter.
			if (!empty($adapter->lastUsage)) {
				$usageContext = array(
					'tokens_input' => (int) ($adapter->lastUsage['input'] ?? 0),
					'tokens_output' => (int) ($adapter->lastUsage['output'] ?? 0),
					'model' => (string) ($adapter->lastUsage['model'] ?? $model),
				);
			}

			// Process response
			if (is_string($rawResponse) && strpos($rawResponse, 'Error:') === 0) {
				$errorDetails = $rawResponse;
			} elseif ($rawResponse) {
				// Clean JSON response
				$clean = preg_replace('/^```json|```$/s', '', $rawResponse);
				$clean = preg_replace('/^<glm_block>|<\/glm_block>$/s', '', $clean);
				$clean = preg_replace('/^_tool_call/s', '', $clean);
				$clean = trim($clean);

				$matches = array();
				if (preg_match('/^\{.*\}$/s', $clean, $matches)) {
					$clean = $matches[0];
				} elseif (preg_match('/\{.*\}/s', $clean, $matches) && strpos($matches[0], '"tool"') !== false) {
					// The model prefixed its tool call with a sentence ("I first need
					// to find the third party... {"tool":...}"): the call is the
					// answer, the sentence is not. Without this the whole text became
					// a respond_to_user and the tool never ran.
					$clean = $matches[0];
				}

				// Unmask the JSON string
				if ($guard) {
					$clean = $guard->unmaskAiResponse($clean);
				}

				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog('parse_intent.php response var clean='.$clean, LOG_DEBUG, 0, '_ai');
				}

				// If answer is a json string or not
				if (strpos($clean, '{') === 0 || strpos($clean, '[') === 0) {
					// This may be a json string
					// { "type": "message", "content": "... }
					// { "tool": "api_...", "arguments": { ... } }
					// [ "type": "function", "function": "name": "api_...", "arguments": { ... } ]

					$intentJSON = json_decode($clean, true);
					if ($intentJSON === null) {
						// Some models write real control characters (newlines, tabs...) inside the json strings, which is not valid: escape them
						// (and not remove them, the markdown of the answer needs its lines) and try again.
						$cleanescaped = preg_replace_callback(
							'/"(?:[^"\\\\]++|\\\\.)*+"/s',
							/**
							 * @param string[] $reg Matches
							 * @return string
							 */
							static function ($reg) {
								return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', strtr($reg[0], array("\r\n" => '\n', "\r" => '\n', "\n" => '\n', "\t" => '\t')));
							},
							$clean
						);
						$intentJSON = json_decode((string) $cleanescaped, true);
					}
					if (getDolGlobalString("AI_DEBUG")) {
						dol_syslog('parse_intent.php intentJSON = '.var_export($intentJSON, true), LOG_DEBUG, 0, '_ai');
					}

					if (is_array($intentJSON) && ($intentJSON['tool'] ?? '') === 'respond_to_user') {
						// Some models put the text under 'answer', 'response', 'text'... instead of 'message'
						if (empty($intentJSON['arguments']['message']) && isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) {
							foreach (array('content', 'answer', 'response', 'text', 'reply', 'output') as $altkey) {
								if (!empty($intentJSON['arguments'][$altkey]) && is_string($intentJSON['arguments'][$altkey])) {
									$intentJSON['arguments']['message'] = $intentJSON['arguments'][$altkey];
									break;
								}
							}
						}
						if (empty($intentJSON['arguments']['message']) && empty($intentJSON['arguments']['content'])) {
							// If answer is tool=respond_to_user but without message
							if (getDolGlobalString("AI_DEBUG")) {
								dol_syslog('parse_intent.php clean response is "respond_to_user" with a message', LOG_DEBUG, 0, '_ai');
							}
							$intentJSON['arguments']['message'] = "I don't understand the answer produced by the IA for this request. Please rephrase or add details.";
						} else {
							if (getDolGlobalString("AI_DEBUG")) {
								dol_syslog('parse_intent.php clean response is "respond_to_user" with a messageor content', LOG_DEBUG, 0, '_ai');
							}
							$intentJSON = [
								"tool" => "respond_to_user",
								'arguments' => [
									"message" => $intentJSON['arguments']['message'] ?? ($intentJSON['arguments']['content'] ?? '')
								]
							];
						}
					} elseif (is_array($intentJSON) && ($intentJSON['tool'] ?? '') === 'ask_for_clarification' && empty($intentJSON['arguments']['question'])) {
						// If answer is tool=ask_for_clarification but without message
						if (getDolGlobalString("AI_DEBUG")) {
							dol_syslog('parse_intent.php clean response is "ask_for_clarification" with a question', LOG_DEBUG, 0, '_ai');
						}

						$a = isset($intentJSON['arguments']) && is_array($intentJSON['arguments']) ? $intentJSON['arguments'] : array();
						$qparts = array();
						if (!empty($a['reason'])) {
							$qparts[] = (string) $a['reason'];
						}
						if (!empty($a['missing_argument']) && stripos(implode(' ', $qparts), (string) $a['missing_argument']) === false) {
							$qparts[] = "Missing: ".(string) $a['missing_argument'];
						}
						if (empty($qparts) && !empty($a['message'])) {
							$qparts[] = (string) $a['message'];
						}
						$intentJSON['arguments']['question'] = !empty($qparts) ? implode(' ', $qparts) : 'Could you provide the missing information?';
					} elseif (is_array($intentJSON) && ($intentJSON['type'] ?? '') === 'message') {
						// If answer is type=message.
						if (empty($intentJSON['content'])) {
							if (getDolGlobalString("AI_DEBUG")) {
								dol_syslog('parse_intent.php clean response is type="message" but no content for message', LOG_DEBUG, 0, '_ai');
							}

							$intentJSON = [
								"tool" => "respond_to_user",
								'arguments' => [
									"message" => 'I could not produce an answer for this request. Please rephrase or add details.'
								]
							];
						} else {
							if (getDolGlobalString("AI_DEBUG")) {
								dol_syslog('parse_intent.php clean response is type="message" with a content as message', LOG_DEBUG, 0, '_ai');
							}

							$intentJSON = [
								"tool" => "respond_to_user",
								'arguments' => [
									"message" => $intentJSON['content'] ?? ''
								]
							];
						}
					} elseif (is_array($intentJSON) && ($intentJSON['name'] ?? '') !== '' && ($intentJSON['arguments'] ?? '') !== '') {
						// If answer is array name: "nameoftool", "arguments": ...
						if (getDolGlobalString("AI_DEBUG")) {
							dol_syslog('parse_intent.php clean response is name="toolname" and arguments="arguments"', LOG_DEBUG, 0, '_ai');
						}

						$intentJSON = [
							"tool" => $intentJSON['name'],
							'arguments' => [
								"message" => $intentJSON['arguments'] ?? ''
							]
						];
					} elseif (is_array($intentJSON)) {
						// If answer is array of type=function.
						if (getDolGlobalString("AI_DEBUG")) {
							dol_syslog('parse_intent.php clean response is array', LOG_DEBUG, 0, '_ai');
						}

						// Only one tool runs per answer. When the model sent several calls, run the
						// first and ask a followup round, so the model can do the next one with its result.
						$nbFunctionCalls = 0;
						foreach ($intentJSON as $f) {
							if (is_array($f) && ($f['type'] ?? '') === 'function' && !empty($f['function']['name'])) {
								$nbFunctionCalls++;
							}
						}
						foreach ($intentJSON as $f) {
							if (($f['type'] ?? '') === 'function' && isset($f['function']) && !empty($f['function']['name']) && !empty($f['function']['arguments'])) {
								$intentJSON = [
									"tool" => $f['function']['name'] ?? '',
									'arguments' => json_decode($f['function']['arguments'], true) ?? []
								];
								if ($nbFunctionCalls > 1) {
									$intentJSON['needs_followup'] = true;
								}
								break;
							}
						}
					}
				} else {
					$intentJSON = [
						"tool" => "respond_to_user",
						'arguments' => [
							"message" => $clean
						]
					];
				}

				// Ensure no placeholders remain in the data structure.
				if ($guard && isset($intentJSON['arguments'])) {
					$intentJSON['arguments'] = recursiveUnmaskValues($intentJSON['arguments'], $guard);
				}

				if ($catalogPrompt !== '' && is_array($intentJSON) && ($intentJSON['tool'] ?? '') === 'load_tools') {
					$askedObjects = aiLoadToolsObjects($intentJSON['arguments']['objects'] ?? null, $llmToolsBase, !empty($loadedObjects));
					if (!empty($askedObjects)) {
						// The chat posts the question again with these objects, without counting a followup round.
						$finalResponse = array('tool' => 'load_tools', 'arguments' => array('objects' => $askedObjects));
						ai_log_request($db, $user, $query, $finalResponse, $providerUsed, microtime(true) - $startTime, 1.0, 'load_tools', $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);
						ob_end_clean();
						echo json_encode($finalResponse);
						exit;
					}
				}

				// Validation check: Check if the AI selected a tool that actually exists in our filtered schema.
				if ($intentJSON && isset($intentJSON['tool'])) {
					$validToolNames = array_column($allToolsSchema, 'name');
					if (!in_array($intentJSON['tool'], $validToolNames)) {
						// Near-miss name: recover only on a single match, same verb, all tokens present.
						$reqTokens = explode('_', dol_strtolower((string) $intentJSON['tool']));
						$candidates = array();
						foreach ($validToolNames as $realName) {
							if (strpos($realName, $reqTokens[0].'_') !== 0) {
								continue;
							}
							if (!array_diff($reqTokens, explode('_', $realName))) {
								$candidates[] = $realName;
							}
						}
						if (count($candidates) === 1) {
							dol_syslog("parse_intent.php AI Validation: tool '".$intentJSON['tool']."' recovered to '".$candidates[0]."'.", LOG_INFO);
							$intentJSON['tool'] = $candidates[0];
						}
					}
					if (!in_array($intentJSON['tool'], $validToolNames)) {
						$requestedTool = (string) $intentJSON['tool'];
						dol_syslog("parse_intent.php AI Validation: Tool '" . $requestedTool . "' not found in filtered schema. Send error message via respond_to_user.", LOG_WARNING);

						// Build a more helpful error message: distinguish between a rights issue
						// and a tool that is unknown or filtered out (allow-list, categories).
						if ($mcp->isToolDeniedByRights($requestedTool)) {
							$errorMessage = $langs->transnoentitiesnoconv('NotEnoughPermissions');
						} else {
							// The tool does not exist or was filtered out of the schema sent to the LLM.
							// Mention the requested action so the user can rephrase or ask an admin.
							$errorMessage = $langs->transnoentitiesnoconv('AIToolNotAvailableWithName', $requestedTool);
						}

						$intentJSON = [
							"tool" => "respond_to_user",
							"arguments" => [
								"message" => $errorMessage
							]
						];
						$confidence = 1.0;
					}
				}

				// Comment this line (too verbose, kept for debug need)
				if (getDolGlobalString("AI_DEBUG")) {
					dol_syslog("parse_intent.php AI Intent: " . json_encode(['query' => $query, 'intent' => $intentJSON]), LOG_DEBUG, 0, '_ai');
				}

				// Calculate confidence (only if not manually set to 1.0 above)
				if ($intentJSON && $confidence === 0.0) {
					$mappedToolsSchema = array_column($toolsSchema, null, 'name');
					$confidence = calculateConfidence($intentJSON, $mappedToolsSchema, $rawResponse);

					if (getDolGlobalString("AI_DEBUG")) {
						dol_syslog("parse_intent.php confidence => $confidence", LOG_DEBUG, 0, '_ai');
					}
				}
			}
		}
	}

	// Handle no AI Intent
	if (!$intentJSON || !isset($intentJSON['tool'])) {
		$message = $langs->transnoentitiesnoconv('AICannotUnderstandRequest');
		// A provider failure is not a misunderstanding: asking the user to
		// rephrase when Gemini answers "503 high demand" sends them the wrong
		// way. Say the service failed, with the provider's own reason, and
		// for the transient cases (overloaded, rate limited) say to retry.
		if (strpos($errorDetails, 'Error:') === 0) {
			$reason = trim(preg_replace('/^Error:\s*(API|cURL #\d+)?\s*/', '', $errorDetails));
			$reason = dol_trunc(preg_replace('/\s+/', ' ', $reason), 200);
			// The request carried a document and the provider refused it: say what to
			// do (many OpenAI compatible gateways do not read PDF files). Checked first:
			// "file parts are not supported by this model" is no unknown model.
			$hasPdf = false;
			foreach ($attachments as $att) {
				$hasPdf = $hasPdf || ($att['mime'] === 'application/pdf');
			}
			$attachmentWords = '/\b(?:file|files|pdf|document|image_url|image|attachment|content.?type|mime|multimodal|vision)\b/i';
			if ($adapter !== null && $adapter->lastTruncated) {
				// The answer was cut by the max tokens limit: retrying the same request gives the same cut answer
				$message = $langs->transnoentitiesnoconv('AIAnswerTruncated', $reason);
			} elseif (!empty($attachments) && preg_match($attachmentWords, $reason)) {
				$message = $langs->transnoentitiesnoconv($hasPdf ? 'AIProviderRejectedPdf' : 'AIProviderRejectedAttachment', getAiAssistantProviderLabel(), $reason);
			} elseif (preg_match('/temperature/i', $reason)) {
				// Reasoning models refuse a temperature other than 1: say which setup field fixes it. Checked before the
				// unknown model test, as "Unsupported value: 'temperature' ... with this model" is no unknown model.
				$message = $langs->transnoentitiesnoconv('AIModelRefusesTemperature', (isset($model) ? $model : ''), getAiAssistantProviderLabel(), $reason);
			} elseif (UniversalLLMAdapter::isModelUnavailableError($reason)) {
				// The chosen model is unknown or retired at the provider: rephrasing
				// will not help, choosing another model will.
				$message = $langs->transnoentitiesnoconv('AIModelNotAvailableAtProvider', (isset($model) ? $model : ''), getAiAssistantProviderLabel(), $reason);
			} elseif (preg_match('/high demand|overloaded|rate limit|quota|too many requests|try again|timed? ?out|HTTP (429|502|503|504)/i', $errorDetails)) {
				$message = $langs->transnoentitiesnoconv('AIProviderBusy', $reason);
			} elseif (!empty($attachments) && preg_match('/HTTP (?:400|415|422)/', $errorDetails)) {
				$message = $langs->transnoentitiesnoconv($hasPdf ? 'AIProviderRejectedPdf' : 'AIProviderRejectedAttachment', getAiAssistantProviderLabel(), $reason);
			} else {
				$message = $langs->transnoentitiesnoconv('AIProviderError', $reason);
			}
		}
		$finalResponse = [
			"tool" => "respond_to_user",
			"arguments" => [
				"message" => $message
			]
		];
		if (strpos($errorDetails, 'Error:') === 0) {
			// Lets the chat tell a failed call from a real answer (e.g. keep it
			// out of the conversation context by default).
			$finalResponse['status'] = 'error';
		}

		// Log the failure
		ai_log_request($db, $user, $query, $finalResponse, $providerUsed, microtime(true) - $startTime, 0.0, $langs->transnoentitiesnoconv('Error'), $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);

		ob_end_clean();
		echo json_encode($finalResponse);
		exit;
	}

	// Check if confirmation needed
	$needsConfirmation = false;
	$toolName = $intentJSON['tool'] ?? '';

	// Normalize the text answer key: some models (e.g. GPT-4o) fill
	// respond_to_user / reject_general_question under 'response', 'text',
	// 'answer'... instead of the 'message' key the frontend reads, which
	// otherwise surfaces as "Empty AI Response".
	if (in_array($toolName, array('respond_to_user', 'reject_general_question'), true) && isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) {
		if (empty($intentJSON['arguments']['message'])) {
			foreach (array('response', 'text', 'answer', 'content', 'reply', 'output') as $altkey) {
				if (!empty($intentJSON['arguments'][$altkey])) {
					$intentJSON['arguments']['message'] = $intentJSON['arguments'][$altkey];
					break;
				}
			}
		}
	}

	// The confirmation state of a write is issued by the tool and sent back by the chat
	// only once the user confirmed: one invented by the model is always refused as forged.
	if (is_array($intentJSON) && isset($intentJSON['arguments']) && is_array($intentJSON['arguments']) && array_key_exists('requestState', $intentJSON['arguments'])) {
		dol_syslog("parse_intent.php model sent a requestState inside the tool arguments for ".$toolName.", removed", LOG_WARNING);
		unset($intentJSON['arguments']['requestState']);
	}

	// Ask_for_confirmation is ours, built below around a real tool call; a model
	// that emits it by itself (it does, on a follow-up question: "do you really
	// want to update the phone of X?") sends the client a confirmation with
	// nothing to confirm, which it rejects as malformed. Hand the question to
	// the user as a plain answer instead: he replies, and the next turn acts.
	if ($toolName === 'ask_for_confirmation' && empty($intentJSON['arguments']['original_intent'])) {
		$question = '';
		foreach (array('message', 'action', 'question', 'text') as $altkey) {
			if (!empty($intentJSON['arguments'][$altkey]) && is_string($intentJSON['arguments'][$altkey])) {
				$question = $intentJSON['arguments'][$altkey];
				break;
			}
		}
		dol_syslog("parse_intent.php model emitted ask_for_confirmation without an action, downgraded to respond_to_user", LOG_WARNING);
		$toolName = 'respond_to_user';
		$intentJSON = array('tool' => 'respond_to_user', 'arguments' => array('message' => ($question !== '' ? $question : $langs->transnoentitiesnoconv('AICannotUnderstandRequest'))));
	}

	// Tools answered by the chat itself, never a step of a write.
	$systemTools = array('respond_to_user', 'reject_general_question', 'ask_for_clarification', 'ask_for_confirmation', 'navigate_to_page', 'generate_navigation_url');

	// Followup round: name the object the search resolved, so the confirmation
	// says "NLTechno (id 10)" and not only "socid 10". The search result is sent
	// back by the chat for this display only, it never goes to the model.
	$resolvedLabel = '';
	if ($isFollowup && !empty($data['followup_result']) && is_array($data['followup_result']) && isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) {
		$resolvedLabel = aiLabelOfResolvedObject($data['followup_result'], $intentJSON['arguments']);
	}

	if ($askForConfirmation > 0) {
		$isModifyOperation = preg_match('/(create|update|delete|add|remove|modify|edit)/i', $toolName);

		if ($askForConfirmation == 1 && $isModifyOperation) {
			$needsConfirmation = true;
		} elseif ($askForConfirmation == 2) {
			$needsConfirmation = true;
		}
	}

	// A write gated by its tool is confirmed whatever AI_ASK_FOR_CONFIRMATION
	// says: the tool will not run without the user's approval anyway, and
	// without this card the chat received the bare confirmation request and
	// nothing was ever written.
	if (!$needsConfirmation && is_array($intentJSON) && $toolName !== '' && isset($mcp) && is_object($mcp)) {
		$gatedTool = $mcp->toolsByName[$toolName] ?? null;
		$gatedArgs = (isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) ? $intentJSON['arguments'] : array();
		if (is_object($gatedTool) && method_exists($gatedTool, 'writeConfirmationPreview') && ((string) $gatedTool->writeConfirmationPreview($toolName, $gatedArgs)) !== McpTool::NO_WRITE) {
			$needsConfirmation = true;
		}
	}
	// A write the tool already refuses (its third party missing, unknown or
	// ambiguous) is answered now, with nothing to approve.
	if ($needsConfirmation && isset($mcp) && is_object($mcp)) {
		$gatedTool = $mcp->toolsByName[$toolName] ?? null;
		$gatedArgs = (isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) ? $intentJSON['arguments'] : array();
		$refusal = ($gatedTool instanceof McpTool) ? (string) $gatedTool->writePrecheck($toolName, $gatedArgs) : '';
		if ($refusal !== '') {
			$finalResponse = array('tool' => 'respond_to_user', 'arguments' => array('message' => $refusal));
			ai_log_request($db, $user, $query, $finalResponse, $providerUsed, microtime(true) - $startTime, $confidence, 'Error', $refusal, $rawRequestLog, $rawResponseLog, $usageContext);
			ob_end_clean();
			echo json_encode($finalResponse);
			exit;
		}
	}

	if (getDolGlobalString("AI_DEBUG")) {
		dol_syslog("parse_intent.php needsConfirmation=" . (string) $needsConfirmation, LOG_DEBUG, 0, '_ai');
	}

	// Handle confirmation
	if ($needsConfirmation) {
		$allToolsMap = !empty($allToolsSchema)
			? array_column($allToolsSchema, null, 'name')
			: [];
		$toolDescription = $allToolsMap[$toolName]['description'] ?? 'No description available';
		$arguments = $intentJSON['arguments'] ?? [];

		$details = formatArgumentsForDisplay($arguments);
		$action = extractActionFromTool($toolName);

		// A write tool describes its own effect in a sentence, which is what the
		// user has to act on: prefer it over the raw argument dump, and keep the
		// dump underneath for the detail.
		$toolInstance = $mcp->toolsByName[$toolName] ?? null;
		if (is_object($toolInstance) && method_exists($toolInstance, 'writeConfirmationPreview')) {
			$preview = (string) $toolInstance->writeConfirmationPreview($toolName, $arguments);
			if ($preview !== McpTool::NO_WRITE) {
				$action = $preview;
			}
		}
		if ($resolvedLabel !== '') {
			// The id came from a search the user never saw: say which object it is.
			$action .= ' - '.dol_escape_htmltag($resolvedLabel);
		}

		$confirmationResponse = [
			"tool" => "ask_for_confirmation",
			"arguments" => [
				"action" => $action,
				"details" => $details,
				"original_intent" => $intentJSON
			]
		];

		// Log the confirmation request
		ai_log_request($db, $user, $query, $confirmationResponse, $providerUsed, microtime(true) - $startTime, $confidence, $langs->transnoentitiesnoconv("Confirm"), $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);

		ob_end_clean();
		echo json_encode($confirmationResponse);
		exit;
	}

	// Handle low confidence
	if ($confidence < LOW_CONFIDENCE) {
		$finalResponse = [
			"tool" => "respond_to_user",
			"arguments" => [
				"message" => "I'm not confident about understanding your request. Please try rephrasing it with more specific details."
			]
		];

		// Log the low confidence response
		ai_log_request($db, $user, $query, $finalResponse, $providerUsed, microtime(true) - $startTime, $confidence, 'low_confidence', $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);

		ob_end_clean();
		echo json_encode($finalResponse);
		exit;
	}

	// Add confidence note
	if ($confidence < MEDIUM_CONFIDENCE && isset($intentJSON['arguments'])) {
		$intentJSON['arguments']['_confidence_note'] = "I'm moderately confident about this interpretation. Please verify the results.";
	}

	// The model answered with a read that is only a step toward the action
	// asked: either it says so itself (needs_followup in its JSON), or a write
	// was asked and it answered with a read (a search for the id of the object
	// to change), or it searched an object the question does not name (a native
	// tool call has no place for needs_followup). Tell the chat to send the result of that read back here, with
	// followup=1 (then 2), so the model can perform the action.
	// Never on the last followup call: two extra rounds at most, no loop.
	$llmAsksFollowup = !empty($intentJSON['needs_followup']);
	unset($intentJSON['needs_followup']);
	$isLookupStep = !$isLastFollowup && isset($llmToolsBase, $queryForIntent) && !isComplexScript($queryForIntent) && aiIsLookupStep((string) $toolName, $queryForIntent, $langs, $llmToolsBase);
	if (!$isLastFollowup && isset($mcp) && is_object($mcp)
		&& !in_array($toolName, $systemTools, true)
		&& !aiIsWriteTool($mcp, $toolName, (isset($intentJSON['arguments']) && is_array($intentJSON['arguments'])) ? $intentJSON['arguments'] : array())
		&& ($llmAsksFollowup || $isLookupStep || aiQueryAsksForWrite($query, $langs))) {
		$intentJSON['needs_followup'] = 1;
	}
	if (!empty($intentJSON['needs_followup'])) {
		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog("parse_intent.php needs_followup on ".$toolName." (".($llmAsksFollowup ? 'asked by the model' : ($isLookupStep ? 'search of an object not named in the question' : 'write asked, read answered')).")", LOG_DEBUG, 0, '_ai');
		}
	} else {
		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog("parse_intent.php needs_followup off ".$toolName, LOG_DEBUG, 0, '_ai');
		}
	}

	if ($resolvedLabel !== '') {
		// For the confirmation the chat shows when the write tool asks for it.
		$intentJSON['resolved_label'] = $resolvedLabel;
	}

	// Success!
	$finalResponse = $intentJSON;
	$execTime = microtime(true) - $startTime;
	ai_log_request($db, $user, $query, $finalResponse, $providerUsed, $execTime, $confidence, $langs->transnoentitiesnoconv("Success"), $errorDetails, $rawRequestLog, $rawResponseLog, $usageContext);

	ob_end_clean();
	echo json_encode($finalResponse);
} catch (Throwable $e) {
	$friendlyResponse = [
		"tool" => "respond_to_user",
		"arguments" => [
			"message" => "I'm experiencing technical difficulties. Please try again later or contact your administrator."
		]
	];

	$realErrorForLog = "PHP Exception: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine();

	dol_syslog("AI Critical Error: " . $realErrorForLog, LOG_ERR);
	if (getDolGlobalString("AI_DEBUG")) {
		dol_syslog("AI Critical Error: " . $realErrorForLog, LOG_ERR, 0, '_ai');
	}

	if (function_exists('ai_log_request') && is_object($db)) {
		ai_log_request(
			$db,
			$user,
			$query ?? 'unknown',
			$friendlyResponse,
			$providerUsed,
			microtime(true) - $startTime,
			0.0,
			'error',
			$realErrorForLog,
			$rawRequestLog ?? '',
			$rawResponseLog ?? '',
			$usageContext ?? array()
		);
	}

	ob_end_clean();
	echo json_encode($friendlyResponse);
}


/**
 * Does the user's message ask for a write (create / update / delete / ...)?
 * Translated keys of the current language plus the short verbs users type in
 * French and English whatever the UI language; whole words only.
 *
 * @param string    $query Message of the user
 * @param Translate $langs Translations
 * @return bool            True when a write verb is present
 */
function aiQueryAsksForWrite($query, $langs)
{
	$verbs = array();
	foreach (array('Create', 'Add', 'Modify', 'Update', 'Delete', 'Remove', 'Validate', 'Send') as $key) {
		$word = dol_strtolower((string) $langs->transnoentities($key));
		if ($word !== '' && $word !== dol_strtolower($key)) {
			$verbs[] = $word;
		}
	}
	$verbs = array_merge($verbs, array(
		'create', 'add', 'modify', 'update', 'delete', 'remove', 'validate', 'send', 'change', 'set', 'edit', 'rename', 'close', 'cancel', 'push', 'publish',
		'crée', 'cree', 'créer', 'creer', 'ajoute', 'ajouter', 'modifie', 'modifier', 'mets', 'met', 'mettre', 'change', 'changer', 'passe', 'passer',
		'supprime', 'supprimer', 'efface', 'effacer', 'retire', 'retirer', 'valide', 'valider', 'envoie', 'envoyer', 'enregistre', 'enregistrer', 'renomme', 'renommer', 'clôture', 'cloture', 'annule', 'annuler',
		'pousse', 'pousser', 'publie', 'publier'
	));
	$escaped = array();
	foreach (array_unique(array_filter($verbs)) as $verb) {
		$escaped[] = preg_quote($verb, '/');
	}
	$pattern = '/(^|[^\p{L}])('.implode('|', $escaped).')([^\p{L}]|$)/iu';
	return (bool) preg_match($pattern, dol_strtolower((string) $query));
}

/**
 * Does the tool write (create / update / delete / ...)?
 *
 * @param McpHandler          $mcp  MCP handler with tools loaded
 * @param string              $name Tool name
 * @param array<string,mixed> $args Tool arguments
 * @return bool                     True when the tool writes
 */
function aiIsWriteTool($mcp, $name, array $args)
{
	if (preg_match('/(create|update|delete|add|remove|modify|edit|validate|pay|send)/i', $name)) {
		return true;
	}
	$inst = $mcp->toolsByName[$name] ?? null;
	if (is_object($inst) && method_exists($inst, 'writeConfirmationPreview')) {
		return ((string) $inst->writeConfirmationPreview($name, $args)) !== McpTool::NO_WRITE;
	}
	return false;
}

/**
 * Name of the object a write targets, taken from the read result that
 * produced its id (so the confirmation names "Dupont SA (id 2305)", not "socid 2305").
 *
 * @param array<mixed> $readResult Result of the read tool (a row, a list of rows, or {data:[...]})
 * @param array<mixed> $writeArgs  Arguments of the write tool
 * @return string                  Name / ref / label of the matching row followed by its id, '' when not found
 */
function aiLabelOfResolvedObject(array $readResult, array $writeArgs)
{
	$ids = aiIdsOfArguments($writeArgs);
	if (empty($ids)) {
		return '';
	}
	$rows = $readResult;
	if (isset($rows['data']) && is_array($rows['data'])) {
		$rows = $rows['data'];
	}
	if (isset($rows['id']) || isset($rows['rowid'])) {
		$rows = array($rows);
	}
	foreach ($rows as $row) {
		if (!is_array($row)) {
			continue;
		}
		$rowid = (int) ($row['id'] ?? $row['rowid'] ?? 0);
		if ($rowid > 0 && in_array($rowid, $ids, true)) {
			foreach (array('name', 'nom', 'ref', 'label', 'subject', 'title', 'login') as $key) {
				if (!empty($row[$key]) && is_string($row[$key])) {
					return dol_trunc($row[$key], 80).' (id '.$rowid.')';
				}
			}
		}
	}
	return '';
}

/**
 * Ids passed to a tool: values of the id-like keys (id, *_id, socid, fk_*),
 * also inside nested arrays and JSON encoded arguments (request_data).
 *
 * @param array<mixed> $args Arguments of the tool
 * @return int[]             Ids found
 */
function aiIdsOfArguments(array $args)
{
	$ids = array();
	foreach ($args as $k => $v) {
		if (is_string($v) && preg_match('/^\s*\{/', $v)) {
			$decoded = json_decode($v, true);
			if (is_array($decoded)) {
				$v = $decoded;
			}
		}
		if (is_array($v)) {
			$ids = array_merge($ids, aiIdsOfArguments($v));
		} elseif ((is_int($v) || (is_string($v) && ctype_digit($v))) && preg_match('/(^id$|_id$|^socid$|^fk_)/', (string) $k)) {
			$ids[] = (int) $v;
		}
	}
	return $ids;
}

/**
 * Recursively unmask values in a dataset.
 *
 * This helper walks through an array structure and applies the appropriate
 * unmasking method on all string values. It ensures that any masked or
 * placeholder data is restored before being used in actual tool execution.
 *
 * Supported guard methods:
 * - unmask(string $value): string
 * - unmaskAiResponse(string $value): string
 *
 * If both methods exist, `unmask()` takes precedence.
 *
 * @param mixed $data  The input data (array, string, or scalar) to process.
 * @param PrivacyGuard|null $guard An object providing unmasking methods.
 *
 * @return mixed The data with all string values unmasked.
 */
function recursiveUnmaskValues($data, ?PrivacyGuard $guard)
{
	if ($guard === null) {
		return $data;
	}

	if (is_array($data)) {
		return array_map(
			/**
			* @param mixed $item
			* @return mixed
			*/
			function ($item) use ($guard) {
				return recursiveUnmaskValues($item, $guard);
			},
			$data
		);
	}

	if (is_string($data)) {
		return $guard->unmask($data);
	}

	return $data;
}

/**
 * Detects if the query uses Non-Latin Scripts.
 *
 * Supports all Dolibarr Core Non-Latin languages:
 * - CJK (Chinese, Japanese, Korean)
 * - Cyrillic (Russian, Ukrainian, Serbian, Bulgarian)
 * - Greek, Arabic, Hebrew, Thai
 *
 *
 * @param string $text The input text to be checked.
 * @return bool True if the text contains complex scripts, false otherwise.
 */
function isComplexScript(string $text)
{
	// CJK (Chinese, Japanese, Korean)
	if (preg_match('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', $text)) {
		return true;
	}

	// Cyrillic (Russian, Ukrainian, Bulgarian, Serbian)
	if (preg_match('/\p{Cyrillic}/u', $text)) {
		return true;
	}

	// Greek
	if (preg_match('/\p{Greek}/u', $text)) {
		return true;
	}

	// Arabic
	if (preg_match('/\p{Arabic}/u', $text)) {
		return true;
	}

	// Hebrew
	if (preg_match('/\p{Hebrew}/u', $text)) {
		return true;
	}

	// Thai
	if (preg_match('/\p{Thai}/u', $text)) {
		return true;
	}

	return false;
}

/**
 * Normalize a keyword or query for inflection-tolerant non-Latin matching.
 *
 * Translators translate UI keys as natural dictionary
 * words - as they should. Inflected languages then break exact substring
 * matching so the code derives a match-friendly form instead of asking humans for
 * stems: lowercase, strip combining accents (Unicode NFD marks, when the
 * intl Normalizer is available), and for keywords drop the trailing
 * inflection-bearing characters. No language is special-cased.
 *
 * @param string $word    Word to normalize
 * @param bool   $asStem  True to also truncate the inflected tail (keywords); false for the query
 * @return string Normalized form ('' when too short to stem safely)
 */
function aiNormalizeForMatch($word, $asStem = false)
{
	$w = dol_strtolower(trim($word), 'UTF-8');
	if (class_exists('Normalizer')) {
		$decomposed = Normalizer::normalize($w, Normalizer::FORM_D);
		if ($decomposed !== false) {
			$w = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
		}
	}
	if ($asStem) {
		$len = dol_strlen($w);
		if ($len >= 6) {
			$w = dol_substr($w, 0, $len - 2);	// drop the inflected tail
		} elseif ($len == 5) {
			$w = dol_substr($w, 0, 4);
		} elseif ($len < 3) {
			return '';	// too short to stem: matching it would be noise
		}
	}
	return $w;
}

/**
 * Detect intent categories from a user query.
 *
 * This function analyzes a natural language query and attempts to classify it
 * into one or more predefined intent categories (e.g., billing, commercial,
 * thirdparty, stock, project, reporting).
 *
 * It leverages Dolibarr translations (`$langs->trans()`) to match localized
 * keywords in the user's language and in the en_US reference.
 * For non-Latin scripts, it performs a simpler substring search.
 *
 * Matching strategy:
 * - Latin queries: normalized (lowercase + unaccent) and matched using regex word boundaries.
 * - Non-Latin queries: matched using case-insensitive substring search.
 *
 * Each category is detected if at least one keyword matches.
 *
 * @param string    $query The user input query to analyze.
 * @param Translate $langs The Dolibarr translation object used to resolve localized keywords.
 *
 * @return string[] Array of detected intent categories (e.g., ['billing', 'stock']).
 */
function classifyIntentUniversal(string $query, Translate $langs)
{
	$isLatin = !isComplexScript($query);
	$searchQuery = $isLatin ? strtolower(dol_string_unaccent($query)) : $query;

	$langs->loadLangs(array("main", "bills", "orders", "propal", "companies", "products", "projects", "dict", "sendings", "receptions", "ticket", "members", "agenda", "interventions", "website", "trips"));

	// Vocabulary rule: every object family whose tools exist must light up the
	// categories those tools carry (see ApiBridge::ENDPOINT_CATEGORIES), or the
	// prompt filter drops them and the model claims the feature does not exist
	// (that is how receptions were lost before). Families WITHOUT any bridged
	// tool (bank accounts, donations, holidays) are deliberately absent: their
	// words would activate categories that hold no matching tool and only
	// narrow the prompt wrongly - add the endpoint first, the vocabulary second.
	$intentMap = [
		'billing' => [
			// Member/Subscription: members and subscriptions tools are
			// categorized ['thirdparty', 'billing'].
			// Expense report ('Trips' is its UI key): the expense reports tools
			// are categorized ['billing'], and "add this lunch with a customer to
			// my expense report" must not be left to the 'thirdparty' tools alone.
			'keys'     => ['Bill', 'Invoice', 'Payment', 'Cheque', 'VAT', 'BillStatusUnpaid', 'BillStatusPaid', 'BillStatusDraft', 'Member', 'Subscription', 'Trips'],
			// 'bill' and 'vat': their keys translate to 'Invoice' and 'Sales tax' in en_US.
			'synonyms' => ['paid', 'unpaid', 'pay', 'money', 'cost', 'amount', 'overdue', 'member', 'membership', 'subscription', 'cotisation', 'adhesion', 'bill', 'vat', 'expense', 'frais']
		],
		'commercial' => [
			// 'Reception' and 'Shipment' matter: create_other_document (the tool
			// that creates receptions/shipments) is categorized 'commercial', so a
			// query like "create a reception from this delivery note" must light
			// this category up or the creation tool is filtered out of the prompt
			// and the model honestly answers it cannot create receptions.
			// Intervention: interventions tools are ['project', 'commercial'].
			// WebSite/WebsitePage/BlogPost: websites tools (pages, blog posts) are ['commercial'].
			'keys'     => ['Order', 'Proposal', 'Quote', 'SupplierOrder', 'OrderStatusDraft', 'Reception', 'Shipment', 'Delivery', 'Intervention', 'WebSite', 'WebsitePage', 'BlogPost'],
			// 'Proposal' translates to a 2-word label ("commercial proposal"), so the short words users type are listed too.
			'synonyms' => ['sale', 'buy', 'purchase', 'contract', 'shipping', 'quote', 'reception', 'shipment', 'delivery', 'receive', 'intervention', 'website', 'webpage', 'blog', 'proposal', 'propal', 'propale', 'proposition', 'devis']
		],
		'thirdparty' => [
			// Ticket and agenda-event tools are ['thirdparty', 'project'];
			// members/subscriptions are ['thirdparty', 'billing']; the
			// categories endpoint is ['thirdparty', 'stock'] (its 'Category'
			// UI key translates to 'Tag/category' - unusable as a keyword,
			// hence plain synonyms).
			'keys'     => ['ThirdParty', 'Customer', 'Supplier', 'Contact', 'Company', 'Ticket', 'Member', 'Subscription', 'Event', 'Agenda'],
			// 'supplier' and 'contact': their keys translate to 'Vendor' and 'Contact/Address' in en_US.
			'synonyms' => ['client', 'partner', 'address', 'phone', 'vendor', 'ticket', 'support', 'incident', 'member', 'adherent', 'membership', 'meeting', 'appointment', 'rdv', 'category', 'categorie', 'tag', 'supplier', 'contact']
		],
		'stock' => [
			'keys'     => ['Product', 'Service', 'Stock', 'Warehouse'],
			'synonyms' => ['item', 'inventory', 'sku', 'location', 'qty', 'warehouse', 'category', 'categorie', 'tag']
		],
		'project' => [
			'keys'     => ['Project', 'Task', 'Ticket', 'Event', 'Agenda', 'Intervention'],
			'synonyms' => ['task', 'team', 'deadline', 'planning', 'milestone', 'ticket', 'event', 'meeting', 'appointment', 'rdv', 'intervention']
		],
		'reporting' => [
			'keys'     => ['Report', 'Statistics', 'Turnover', 'Revenue', 'Income'],
			'synonyms' => ['report', 'statistics', 'analytics', 'chart', 'total', 'turnover']
		]
	];

	$langsEnUs = getAiTranslatorEnUs(array('main', 'bills', 'companies', 'products', 'projects', 'orders', 'propal', 'stocks', 'other', 'ticket', 'members', 'agenda', 'interventions', 'website', 'trips'));

	$detectedCategories = [];
	foreach ($intentMap as $category => $data) {
		$keywords = getAiQueryKeywords($data['keys'], $data['synonyms'], $langs, $langsEnUs, $isLatin);

		$normalizedQuery = aiNormalizeForMatch($searchQuery, false);
		foreach ($keywords as $word) {
			if (empty($word)) {
				continue;
			}
			if ($isLatin) {
				if (preg_match('/\b' . preg_quote($word, '/') . 's?\b/u', $searchQuery)) {
					$detectedCategories[] = $category;
					break;
				}
			} else {
				// Inflection-tolerant: stem the keyword, normalize the query,
				// then substring-match. Natural-word translations work as-is.
				$stem = aiNormalizeForMatch($word, true);
				$needleStem = $stem;
				if ($needleStem !== '' && mb_strpos($normalizedQuery, $needleStem) !== false) {
					$detectedCategories[] = $category;
					break;
				}
			}
		}
	}
	return $detectedCategories;
}

/**
 * Calculate confidence score based on multiple factors.
 *
 * This function analyzes the AI's response to determine if the intent was
 * parsed correctly and if all required arguments were provided according to
 * the tool's schema.
 *
 * @param array<string, mixed> $intentJSON  The parsed intent (Keys: 'tool', 'arguments').
 * @param array<string, array<string, mixed>> $toolsSchema Available tools schema (Key=ToolName, Value=ToolDefinition).
 * @param string               $rawResponse Raw response string from the AI provider.
 * @return float Confidence score between 0.0 and 1.0.
 */
function calculateConfidence($intentJSON, $toolsSchema, $rawResponse)
{
	$confidence = 0.0;
	$factors = [];

	// Factor 1: JSON parsing success (Weight: 40%)
	// If we are here, the JSON generally parsed, but we check if the structure is valid.
	$factors['parse_success'] = 0.4;

	// Factor 2: Response completeness (Weight: 30%)
	// Check if we have a tool name and some arguments.
	$hasRequiredFields = !empty($intentJSON['tool']) && !empty($intentJSON['arguments']);
	$factors['completeness'] = $hasRequiredFields ? 0.3 : 0.0;

	// Factor 3: Schema validation (Weight: 20%)
	$isValidSchema = false;

	// Ensure the tool exists in our known schema
	if (isset($intentJSON['tool']) && isset($toolsSchema[$intentJSON['tool']])) {
		// Support both 'parameters' and 'inputSchema'
		$schema = $toolsSchema[$intentJSON['tool']]['parameters']
			?? $toolsSchema[$intentJSON['tool']]['inputSchema']
			?? [];

		// Extract parameters provided by the AI
		$providedParams = array_keys($intentJSON['arguments'] ?? []);

		// Standard JSON Schema structure uses 'properties' to list params and 'required' to list mandatory ones.
		$properties = $schema['properties'] ?? [];
		$requiredList = $schema['required'] ?? [];

		$missingParams = [];

		// Iterate through the schema properties to check required fields
		foreach ($properties as $paramKey => $paramDetails) {
			// Check if this specific parameter is marked as required in the schema
			if (in_array($paramKey, $requiredList)) {
				// If it is required but not in the AI's provided arguments, it's missing.
				if (!in_array($paramKey, $providedParams)) {
					$missingParams[] = $paramKey;
				}
			}
		}

		// If no required parameters are missing, schema validation passes.
		$isValidSchema = empty($missingParams);
	}

	$factors['schema_validation'] = $isValidSchema ? 0.2 : 0.0;

	// Factor 4: Response quality (Weight: 10%)
	$qualityScore = 0.0;
	if (is_string($rawResponse)) {
		// Check for error indicators in the raw text (e.g., "I'm sorry", "Error")
		if (!preg_match('/error|fail|unable|cannot|sorry/i', $rawResponse)) {
			$qualityScore += 0.05;
		}

		// Verify the tool actually exists in our registry (double check)
		if (isset($intentJSON['tool']) && isset($toolsSchema[$intentJSON['tool']])) {
			$qualityScore += 0.05;
		}
	}
	$factors['response_quality'] = $qualityScore;

	// Calculate Total Confidence
	$confidence = array_sum($factors);

	// Ensure confidence stays within bounds [0, 1]
	return max(0.0, min(1.0, $confidence));
}

/**
 * Format arguments for display in confirmation
 *
 * @param array<string, mixed> $arguments The arguments to format (Key=ParamName, Value=Value)
 * @return string Formatted arguments string
 */
function formatArgumentsForDisplay($arguments)
{
	$formattedArgs = [];
	foreach ($arguments as $key => $value) {
		if (is_array($value)) {
			// Plain text, escaped by the chat: no "\/" nor "é" so a HTML fragment stays readable
			$formattedArgs[] = "- {$key}: " . (empty($value) ? "(empty)" : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		} else {
			$formattedArgs[] = "- {$key}: {$value}";
		}
	}
	return implode("\n", $formattedArgs);
}

/**
 * Extract action from tool name
 *
 * @param string $toolName The tool name
 * @return string The extracted action
 */
function extractActionFromTool($toolName)
{
	$matches = array();
	if (preg_match('/^(create|update|delete|list|show|find|search|get|view|validate|send)/i', $toolName, $matches)) {
		return strtolower($matches[1]);
	}
	return 'perform this action';
}
