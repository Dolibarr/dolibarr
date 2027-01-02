<?php
/* Copyright (C) 2026	Jose Martinez			<jose.martinez@pichinov.com>
 * Copyright (C) 2026	Nick Fragoulis
 * Copyright (C) 2026	Carlos Herrera			<cehojac@gmail.com>
 * Copyright (C) 2026	Clarisse Ferand			<clarisse.ferand@pichinov.com>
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
 * \file htdocs/ai/tools/api_bridge.class.php
 * \ingroup ai
 * \brief WIP MCP tool bridge that derives AI tools from the enabled REST API classes.
 *
 * Proof of concept for the direction discussed in issue #38356 ("reuse the existing
 * API with a dynamic scan to detect which api is enabled so which tool must be
 * enabled"). Instead of hand-writing one tool definition per object, this bridge:
 *   1. detects which REST API endpoint classes are available AND whose module is
 *      enabled (isModEnabled), and
 *   2. converts their read methods into MCP tool definitions (JSON Schema built
 *      from reflection + docblock parsing), and
 *   3. executes calls IN-PROCESS on the API class (no HTTP self-call), behind a
 *      central authentication bridge (DolibarrApiAccess::$user = the acting user),
 *      catching RestException.
 *
 * Exposure model (per review feedback on the PR):
 *   - Explicit whitelist: a method is exposed ONLY if it is listed under the
 *     'methods' key of its endpoint entry below — nothing is exposed just
 *     because reflection finds it. The current whitelist is read-only
 *     (index/get + a few product read helpers); any write method will have to
 *     be consciously whitelisted later, behind a confirmation gate + body
 *     schemas harvested from each object's ->fields.
 *   - Enrichment: reflection + docblock parsing give the skeleton (route, main
 *     params); each whitelisted method can carry a hand-written complement
 *     ('description' appended to the tool description, 'params' overriding
 *     per-parameter docs) merged over the derived schema, in the spirit of the
 *     hand-written getDefinitions() of the legacy ai/tools/*.class.php — but
 *     only as a complement, never a full rewrite.
 *
 * Remaining WIP limitations (POC scope):
 *   - Schemas come from a light docblock parser; reusing Restler's
 *     CommentParser/Routes metadata was measured and rejected (see the
 *     discussion in #38356).
 *
 * Tool definitions are cached across requests in the module temp directory
 * (see defsCacheFile(): keyed on the enabled-modules list, so a module
 * (de)activation switches to a fresh cache file; editing this file - where
 * the enrichments live - invalidates it too). AI_MCP_BRIDGE_DEFS_CACHE_TTL
 * tunes the lifetime in seconds (default 86400, 0 disables the cache).
 */

/**
 * Class ToolApiBridge
 *
 * Exposes enabled REST API endpoints as MCP tools (read-only POC).
 */
class ToolApiBridge extends McpTool
{

	/**
	 * Endpoint key -> intent categories of the assistant's query classifier
	 * (classifyIntentUniversal() in parse_intent.php: billing, commercial,
	 * thirdparty, stock, project, reporting). On Latin-script queries the
	 * classifier prefilters which tools the model sees, so bridge tools MUST
	 * carry this vocabulary — anything else gets every bridge tool filtered
	 * out of the prompt. Endpoints absent from this map (external modules)
	 * fall back to all categories so they stay selectable.
	 * A query naming objects is narrowed first to their tools: give its $enrichments entry 'langs', 'keys' and 'synonyms' (classifyQueryObjects()),
	 * and 'combines' (object found => keys) when another object plus one of these words names it ("pedidos de proveedores").
	 * With these words, 'element' (the element of its card, as sent in the page context) keeps its tools while that card is open,
	 * and 'fields' (CONTACT_FIELDS) gives its tools to a query that names only these fields (aiQueryFieldObjects()).
	 * Its 'label' names it in the catalog of objects the model asks the tools of (aiToolsCatalog()), even without these words.
	 */
	const ENDPOINT_CATEGORIES = array(
		'thirdparties' => array('thirdparty', 'billing', 'commercial'),
		'categories' => array('thirdparty', 'stock'),
		'invoices' => array('billing', 'thirdparty'),
		'supplier_invoices' => array('billing', 'thirdparty'),
		'supplier_orders' => array('commercial', 'thirdparty'),
		'supplier_proposals' => array('commercial', 'thirdparty'),
		'proposals' => array('commercial', 'thirdparty'),
		'orders' => array('commercial', 'thirdparty'),
		'products' => array('stock', 'commercial'),
		'stockmovements' => array('stock'),
		'warehouses' => array('stock'),
		'projects' => array('project'),
		'project_tasks' => array('project'),
		'project' => array('project'),
		'project_tasks_timespent' => array('project'),
		'agendaevents' => array('thirdparty', 'project'),
		'interventions' => array('project', 'commercial'),
		'contracts' => array('commercial', 'billing'),
		'members' => array('thirdparty', 'billing'),
		'subscriptions' => array('thirdparty', 'billing'),
		'expensereports' => array('billing'),
		'tickets' => array('thirdparty', 'project'),
		'shipments' => array('stock', 'commercial', 'thirdparty'),
		'receptions' => array('stock', 'thirdparty'),
		'contacts' => array('thirdparty', 'commercial'),
		'bankaccounts' => array('billing', 'reporting'),
		'variouspayments' => array('billing', 'reporting'),
		'socialcontributions' => array('billing', 'reporting'),
		'vatdeclarations' => array('billing', 'reporting'),
		'donations' => array('billing', 'thirdparty'),
		'holidays' => array('project', 'reporting'),
		'boms' => array('stock'),
		'mos' => array('stock'),
		'productlots' => array('stock'),
		'workstations' => array('stock'),
		'knowledgemanagement' => array('thirdparty', 'project'),
		'memberstypes' => array('thirdparty', 'billing'),
		'partnerships' => array('thirdparty', 'commercial'),
		'multicurrencies' => array('billing', 'reporting'),
		'websites' => array('commercial'),
		'mailings' => array('commercial', 'thirdparty'),
		'users' => array('thirdparty', 'project')
	);

	/**
	 * Endpoint key -> list methods whose table stores the creation date in a
	 * 'date_creation' column instead of the usual 'datec': their sortfield doc
	 * tells to use 't.date_creation' (the common doc says 't.datec').
	 */
	const DATE_CREATION_LISTS = array(
		'categories' => array('index'),
		'orders' => array('index'),
		'supplier_orders' => array('index'),
		'shipments' => array('index'),
		'receptions' => array('index'),
		'expensereports' => array('index'),
		'holidays' => array('index'),
		'socialcontributions' => array('index'),
		'boms' => array('index'),
		'mos' => array('index'),
		'workstations' => array('index'),
		'knowledgemanagement' => array('index'),
		'partnerships' => array('index'),
		'websites' => array('index', 'indexAllPages'),
		'mailings' => array('index')
	);

	/**
	 * Fields of a person or a company, as named by the user: translation keys and words matched as they are
	 */
	const CONTACT_FIELDS = array(
		'keys' => array('Phone', 'PhoneMobile', 'EMail', 'Address', 'Zip', 'Town'),
		'synonyms' => array('mail', 'e-mail'),
	);

	/**
	 * Default and ceiling applied to list 'limit' parameters when called
	 * through the bridge. API methods default to 100 full objects — too much
	 * model context for a single call; everything stays reachable via 'page'.
	 */
	const BRIDGE_DEFAULT_LIMIT = 25;
	const BRIDGE_MAX_LIMIT = 100;

	/**
	 * Generic tools replacing all the api_<endpoint>_<suffix> tools of a suffix: one
	 * tool with an 'object' argument naming the endpoint, instead of one per object.
	 * 'params' gives a description valid for any object to some arguments.
	 * 'via' (optional): a tool run for the objects with no tool of their own, its argument
	 * 'arg' set from 'object' (object => array(value of 'arg', module that must be enabled)).
	 * The same mechanism merges the status change tools of ONE endpoint ('endpoint') into
	 * a single tool: 'statuses' maps every value of its 'status' argument to the suffix of
	 * the tool that performs the change, 'arg' names the argument ('status').
	 */
	const MERGED_TOOLS = array(
		'api_objects_contacts_list' => array(
			'suffix' => 'contacts_list',
			'method' => 'getContacts',
			'description' => "Contacts of one object with their role. Set 'object' to the type of the object and 'id' to its rowid.",
			'object' => 'Type of the object whose contacts are listed.',
			'params' => array(
				'id' => 'Rowid of the object.',
				'type' => "Role code to restrict to, e.g. BILLING, SHIPPING, CUSTOMER. For a project: 'internal' or 'external', empty for both."
			)
		),
		'api_objects_contacts_link' => array(
			'suffix' => 'add_contact',
			'method' => 'postContact',
			'description' => "Link a contact (person of a third party) or a user to one object, with a role. Set 'object' to the type of the object. The user confirms before anything is written.",
			'object' => 'Type of the object to link the contact to.',
			'params' => array(
				'id' => 'The object: rowid, or its ref (required).'
			)
		),
		'api_objects_contacts_unlink' => array(
			'suffix' => 'remove_contact',
			'method' => 'deleteContact',
			'description' => "Unlink a contact (person of a third party) or a user from one object, for a role. Set 'object' to the type of the object. The user confirms before anything is written.",
			'object' => 'Type of the object to unlink the contact from.',
			'params' => array(
				'id' => 'The object: rowid, or its ref (required).'
			)
		),
		'api_objects_line_create' => array(
			'suffix' => 'add_line',
			'method' => 'postLine',
			'description' => "Add ONE line to a DRAFT document. Set 'object' to the type of the document and 'id' to the document. The user confirms before anything is written.",
			'object' => 'Type of the draft document to add the line to.',
			'params' => array(
				'id' => 'The draft document: rowid (required). For an intervention or an expense report, its ref is accepted too.',
				'date' => 'Date of the line, YYYY-MM-DD: the day of the work done (intervention) or of the expense (expense report).'
			)
		),
		'api_objects_line_update' => array(
			'suffix' => 'update_line',
			'method' => 'putLine',
			'description' => "Change ONE line of a DRAFT document. Set 'object' to the type of the document. The user confirms before anything is written.",
			'object' => 'Type of the draft document whose line is changed.',
			'params' => array(
				'id' => 'The draft document: rowid, or its ref (required).',
				'date' => 'New date of the line, YYYY-MM-DD: the day of the work done (intervention) or of the expense (expense report).'
			)
		),
		'api_objects_line_delete' => array(
			'suffix' => 'delete_line',
			'method' => 'deleteLine',
			'description' => "Delete ONE line of a DRAFT document. Set 'object' to the type of the document. The user confirms before anything is written.",
			'object' => 'Type of the draft document whose line is deleted.',
			'params' => array(
				'id' => 'The draft document: rowid, or its ref (required).'
			)
		),
		'api_objects_categories_list' => array(
			'suffix' => 'categories_list',
			'method' => 'getCategories',
			'description' => "Tags (categories) of one object. Set 'object' to the type of the object and 'id' to its rowid. To list or search the tags themselves, use api_categories_list.",
			'object' => 'Type of the object whose tags are listed.',
			'params' => array(
				'id' => 'Rowid of the object.'
			),
			'via' => array(
				'tool' => 'api_categories_of_object_list',
				'arg' => 'type',
				'description' => "tags of this kind of object (for a third party, suppliers gives its supplier tags and thirdparties its customer tags).",
				'objects' => array(
					'suppliers' => array('supplier', 'societe'),
					'members' => array('member', 'member'),
					'projects' => array('project', 'project'),
					'users' => array('user', 'user'),
					'warehouses' => array('warehouse', 'stock'),
					'agendaevents' => array('actioncomm', 'agenda'),
					'tickets' => array('ticket', 'ticket'),
					'knowledgemanagement' => array('knowledgemanagement', 'knowledgemanagement'),
					'interventions' => array('fichinter', 'intervention')
				)
			)
		),
		// The status changes of a sale order, one tool instead of one per status
		'api_orders_set_status' => array(
			'endpoint' => 'orders',
			'arg' => 'status',
			'statuses' => array(
				'draft' => 'set_draft',
				'validated' => 'validate',
				'delivered' => 'close',
				'billed' => 'set_billed',
				'reopened' => 'reopen'
			),
			'description' => "Change the lifecycle status of a sale order, as the buttons of the order card do.",
			'status' => "Lifecycle status to force on the order: 'draft' (set a validated order back to draft, so it can be edited again), 'validated' (validate a draft: it gets its definitive reference and can no longer be edited), 'delivered' (classify a validated or in-process order as delivered), 'billed' (classify a validated order not billed yet as billed), 'reopened' (reopen a delivered or canceled order: it becomes validated again).",
			'params' => array(
				'id' => "The sale order: rowid, or its ref.",
				'warehouse' => "Warehouse the stock leaves from (validating), or goes back into (back to draft): name or rowid. Only needed when the change moves stock and there are several warehouses."
			)
		)
	);

	/**
	 * Generated tool definitions cache (per request).
	 *
	 * @var null|list<array<string, mixed>>
	 */
	private $defs = null;

	/**
	 * Map tool name => [endpoint key, api method name].
	 *
	 * @var array<string, array{0:string, 1:string}>
	 */
	private $routes = [];

	/**
	 * Lines of the REST API source files read by toolApiRights(), keyed by file path.
	 *
	 * @var array<string, array<int, string>>
	 */
	private $apiSourceCache = array();

	/**
	 * Endpoints found by discoverEndpoints(), keyed by name. Filled on the first
	 * getDefinitions() call.
	 *
	 * @var array<string, array{module:string, path:string, candidate:string, class:string, label:string}>
	 */
	private $endpoints = [];

	/**
	 * Active social contribution types of the country of the company, as "CODE: label", built by addReadEndpoints().
	 * Shown in the description of api_socialcontributions_create, so part of the signature of the definitions cache.
	 *
	 * @var string
	 */
	private $socialContributionTypes = '';

	/**
	 * Endpoint map + method whitelist: endpoint key => module condition, api class
	 * file/class, and the EXPLICIT list of exposed methods with their optional
	 * hand-written enrichment. A method absent from 'methods' is never exposed.
	 * Per method: 'suffix' (tool name suffix, defaults to list/get/lowercased),
	 * 'description' (appended to the derived tool description), 'params'
	 * (per-parameter doc overriding what the docblock parser guessed),
	 * 'fixed_params' (arguments forced on the call and hidden from the schema).
	 * 'get_by' (argument => API method: a get by rowid also reachable by ref, email...).
	 * 'id_me' (true: the argument 'id' also accepts 'me', the rowid of the user running the tool).
	 * 'with_lines' (true: a boolean argument withLines, true by default, false removes the lines from the record returned).
	 * 'dispatch_by' (argument => (value => API method or array{method:string, set?:array<string,mixed>}): one tool for several API methods, the first value is the default. An array value also forces extra args set on the call).
	 * 'param_defaults' (argument => value used when the caller omits it, instead of the API default).
	 * An entry may set 'endpoint' to call the REST class of another key, so
	 * several groups of tools can share one REST class (documents_*).
	 * TODO Replace path/class discovery with the dynamic scan of api_*.class.php
	 * used by api/index.php.
	 *
	 * Endpoints are discovered at runtime by discoverEndpoints(); this map only
	 * carries the hand-written complement for the ones we know well, keyed by
	 * the same name the scan derives from the file (api_<key>.class.php). An
	 * endpoint absent from this map is still exposed, with the description and
	 * parameter docs reflection gives — that is the whole point of scanning.
	 *
	 * @var array<string, array{endpoint?:string, label?:string, methods?:array<string, array{suffix?:string, description?:string, params?:array<string,string>, fixed_params?:array<string,string>, get_by?:array<string,string>, id_me?:bool, with_lines?:bool, dispatch_by?:array<string,array<string,string|array{method:string, set?:array<string,mixed>}>>, param_defaults?:array<string,mixed>}>}>
	 */
	private $enrichments = [];

	/**
	 * Product names given by the last normaliseWriteArgs() call that matched no
	 * product, or several: name => close references found for it (may be empty).
	 *
	 * @var array<string,string[]>
	 */
	private $unresolvedProducts = [];

	/**
	 * Record the last normaliseWriteArgs() call found for a write on an existing
	 * record (or the order a shipment is made from), null when none.
	 *
	 * @var CommonObject|null
	 */
	private $writeTarget = null;

	/**
	 * Why the last normaliseWriteArgs() call could not prepare the write: a
	 * warehouse, a bank account, a payment mode or a project that is missing or
	 * ambiguous. Said to the user by writePrecheck().
	 *
	 * @var string[]
	 */
	private $writeProblems = [];

	/**
	 * Mandatory fields the last normaliseWriteArgs() call of a create found
	 * missing (an extra field, the invoice subtype), each with what it takes:
	 * all of them are asked for at once by writePrecheck().
	 *
	 * @var string[]
	 */
	private $writeMissing = [];

	/**
	 * Fields of the last update that may not be changed through the chat.
	 *
	 * @var string[]
	 */
	private $writeRefusedFields = [];

	/**
	 * Expense types of the dictionary, read once per request: rowid => code, label and nature.
	 *
	 * @var null|array<int,array{code:string,label:string,type:int}>
	 */
	private $expenseTypes = null;

	/**
	 * VAT rates an expense line may carry, read once per request: the rates of the VAT dictionary for the country of the company.
	 *
	 * @var null|float[]
	 */
	private $expenseVatRates = null;

	/**
	 * Line of the last line write: the line found, its position, the changes.
	 *
	 * @var array{line:?object,position:int,changes:array<string,mixed>}
	 */
	private $writeLine = array('line' => null, 'position' => 0, 'changes' => array());

	/**
	 * Fallback docs for parameters shared by most API index()/get() methods, used
	 * when neither the per-method 'params' enrichment nor the docblock provides a
	 * usable description. Kept in one place so every bridged list tool documents
	 * the pagination/filter contract the same way.
	 *
	 * @var array<string, string>
	 */
	private $commonParamDocs = [
		'sortfield' => "Field to sort on, prefixed with 't.' (e.g. 't.rowid', 't.ref', 't.datec'). Use the SQL column names: creation date is 't.datec' (NEVER 'date_creation') and last modification 't.tms' (never 'date_modification').",
		'sortorder' => "Sort direction: 'ASC' or 'DESC'.",
		'limit' => "Maximum number of records to return.",
		'page' => "Zero-based page index for pagination.",
		'sqlfilters' => "Dolibarr Universal Search Filter (see 'sqlfilters format' in instructions): (t.field:operator:'value') combined with AND/OR and parentheses. E.g. \"(t.ref:like:'AB%') AND (t.datefield:>=:'2026-01-01')\"",
		'properties' => "Comma-separated list of properties to include in the response, to reduce its size (e.g. 'id,ref,label').",
		'count' => "Set to 1 to get only the number of records matching the filters, as {\"count\": N}, instead of the records (limit, page and sort are then ignored). Use it to answer a 'how many' question.",
		'id' => "Integer technical ID of the record."
	];

	/**
	 * 	Constructor
	 *
	 * 	@param	DoliDB		$db			Database handler
	 * 	@param	User|null	$user		Acting user provided by McpHandler (the caller; tool calls run with this user's rights)
	 * 	@param	Conf|null	$conf		Dolibarr config (optional)
	 */
	public function __construct($db, $user = null, $conf = null)
	{
		$this->db = $db;
		$this->user = $user;
		if ($conf !== null) {
			$this->conf = $conf;
		}

		// Note: the list of parameters for each tool is described into "params" to overload the one found into the API.
		// They are completed with descriptions like for searchfields, pagination_data, ... if the parameter exists in the API. using the content
		// found into $this->commonParamDocs.


		// Third parties
		$descriptioncreate = "Create a third party (customer, prospect or supplier) with what is known of it: address, country, phone, email, VAT number, professional ids. From a supplier document (delivery note, invoice), set fournisseur to 1 and give what its header shows. The customer or supplier code is numbered by Dolibarr unless one is given. A third party that already exists under this name is refused: use it. The user must confirm before anything is written.";

		$descriptionlist = "List third parties (prospects, customers, suppliers,...).";
		$descriptionlist .= "Use parameter 'mode' to restrict to a nature of third party (0=all, 1=only customers, 2=only prospects, 3=neither customer nor prospect, 4=suppliers).\n";
		$descriptionlist .= "To find one company by name use sqlfilters on t.nom or t.name_alias (e.g. \"((t.nom:like:'%acme%') OR (t.alias_name:like:'%acme%'))\").\n";
		$descriptionlist .= "Prefer a small 'limit' and 'properties' (e.g. 'id,name,code_client,code_fournisseur,email,town,client,fournisseur,status') to keep answers short.\n";
		$descriptionlist .= "List of useful sqlfilters or output fields with type:\n";
		$descriptionlist .= "- t.nom : string (thirdparty name)\n";
		$descriptionlist .= "- t.name_alias : string (thirdparty alternative name)\n";
		$descriptionlist .= "- t.email : string (thirdparty email)\n";
		$descriptionlist .= "- t.town : string (thirdparty email)\n";
		$descriptionlist .= "- t.zip : string (thirdparty email)\n";
		$descriptionlist .= "- t.fk_pays : integer (thirdparty country ID)\n";
		$descriptionlist .= "- t.status : integer enum (status ID) among 1=open, 0=closed.";
		$descriptionlist .= "\n";

		$descriptionfetch = "Fetch the full record of a given thirdparty with main properties (name, name_alias, email, address, status, contact channels, customer/supplier codes, VAT number, default payment terms/modes, outstanding limit), by its rowid (id), by its exact company email address (email, not contact emails) or by its barcode (barcode).";
		$descriptionfetch .= "Fetch is done from ID.\n";
		$descriptionfetch .= "In the result 'client' is 1=customer, 2=prospect, 3=both; 'fournisseur' is 1 when supplier.";

		$this->enrichments['thirdparties'] = [
			'label' => 'third parties (customers, prospects, suppliers)',
			'element' => 'societe',
			'fields' => self::CONTACT_FIELDS,
			'langs' => array('companies', 'commercial', 'suppliers'),
			'keys' => array('ThirdParty', 'ThirdParties', 'Customer', 'Prospect', 'Supplier', 'Company', 'Customers', 'Prospects', 'Suppliers', 'Companies'),
			'synonyms' => array('client', 'customer', 'prospect', 'supplier', 'vendor', 'company'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => $descriptioncreate,
					'write' => [
						'preview' => 'AIPreviewCreateThirdparty',
						'required' => ['name'],
						'object' => 'Societe',
						'args' => ['name'],
						'party_create' => true,
						// The country is said by its name or code, the REST class stores its rowid.
						'rename' => ['country' => 'country_id'],
						'right' => ['societe', 'creer']
					],
					'params' => [
						"name" => "Company or person name.",
						"client" => "1 customer, 2 prospect, 3 both, 0 none.",
						"fournisseur" => "1 when the third party is a supplier.",
						"name_alias" => "Trade name, the name people use.",
						"address" => "Street address.",
						"zip" => "Postal code.",
						"town" => "Town.",
						"country" => "Country: its ISO code (FR, ES, DE...) or its name. Omit for the country of the company.",
						"phone" => "Phone.",
						"email" => "Email of the company.",
						"url" => "Website.",
						"tva_intra" => "Intra-community VAT number.",
						"idprof1" => "First professional id of the country (SIREN in France).",
						"idprof2" => "Second professional id of the country (SIRET in France).",
						"code_client" => "Customer code. Omit to let Dolibarr number it.",
						"code_fournisseur" => "Supplier code. Omit to let Dolibarr number it."
					]
				],
				'index' => [
					'default_properties' => 'id,name,name_alias,code_client,code_fournisseur,email,town,client,fournisseur,status',
					'description' => $descriptionlist,
					'params' => [
						'mode' => "Nature filter: 0=all (default), 1=customers/prospects, 2=prospects only, 3=neither customer nor prospect, 4=suppliers.",
						'category' => "Rowid of a third-party category (tag) to restrict the list to.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}} instead of a bare list. To know only how many third parties match, use count=1 instead."
					]
				],
				'get' => [
					'description' => $descriptionfetch,
					'get_by' => ['email' => 'getByEmail', 'barcode' => 'getByBarcode'],
					'params' => [
						'id' => "Rowid of the third party (use 0 when identifying by email or barcode).",
						'email' => "Exact email address of the company (not contact emails), alternative to id.",
						'barcode' => "Barcode value of the third party, alternative to id."
					]
				],
				'getStats' => [
					'suffix' => 'stats',
					'description' => "Statistics on third parties: count by country, region, state, town, or by creation month/year. Use 'dimension' to choose the grouping. With dimension='month', omit 'year' for counts per year or set it for counts per month of that year.",
					'right' => ['societe', 'lire'],
					'params' => [
						'dimension' => "Grouping: 'country' (default), 'region', 'state', 'town' or 'month'.",
						'year' => "Only with dimension='month': year to get monthly counts. Omit it to get counts per year.",
						'format' => "Only with dimension='month' and year given. Label of each month: 1 (default) month number, 0 translated month name, 2 first letter of the month."
					],
					'param_defaults' => ['dimension' => 'country', 'format' => 1]
				],
				// One tool for the outstanding amounts: 'outstanding' selects the API method and the mode.
				'getOutStandingInvoices' => [
					'suffix' => 'outstanding',
					'description' => "Outstanding amount of one third party, in the company currency. Returns {opened: amount}. Use 'outstanding' to choose what is summed: 'customer_invoices' (default) = amount still due on validated unpaid customer invoices, 'supplier_invoices' = same for supplier invoices, 'customer_orders' = open customer orders not yet invoiced, 'supplier_orders' = open supplier orders not yet invoiced, 'customer_proposals' = open customer commercial proposals, 'supplier_proposals' = open supplier proposals.",
					'dispatch_by' => ['outstanding' => [
						'customer_invoices' => ['method' => 'getOutStandingInvoices', 'set' => ['mode' => 'customer']],
						'supplier_invoices' => ['method' => 'getOutStandingInvoices', 'set' => ['mode' => 'supplier']],
						'customer_orders' => ['method' => 'getOutStandingOrder', 'set' => ['mode' => 'customer']],
						'supplier_orders' => ['method' => 'getOutStandingOrder', 'set' => ['mode' => 'supplier']],
						'customer_proposals' => ['method' => 'getOutStandingProposals', 'set' => ['mode' => 'customer']],
						'supplier_proposals' => ['method' => 'getOutStandingProposals', 'set' => ['mode' => 'supplier']]
					]],
					'params' => [
						'outstanding' => "What is summed: 'customer_invoices' (default), 'supplier_invoices', 'customer_orders', 'supplier_orders', 'customer_proposals' or 'supplier_proposals'."
					]
				]
			]
		];

		$this->enrichments['categories'] = [
			'label' => 'categories / tags',
			'element' => 'category',
			'langs' => array('main'),
			'keys' => array('Category', 'Categories'),
			'synonyms' => array('category', 'categorie', 'tag'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a category (tag). The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateCategory',
						'required' => ['label', 'type'],
						'args' => ['type', 'label'],
						'right' => ['categorie', 'creer']
					],
					'params' => [
						"label" => "Category label.", "type" => "What it classifies: product, customer, supplier, member, contact, project."
					]
				],
				'index' => [
					'default_properties' => 'id,label,description,type,fk_parent,color',
					'description' => "Categories form a tree per type (fk_parent = parent rowid, 0 for root). Always pass 'type' to restrict to one kind of object. Search by name with sqlfilters on t.label.",
					'params' => [
						'type' => "Kind of object the category applies to: 'product', 'customer', 'supplier', 'contact', 'member', 'project', 'user', 'bank_account', 'warehouse', 'actioncomm', 'website_page', 'ticket', 'knowledgemanagement'."
					]
				],
				'get' => [
					'params' => ['include_childs' => "Set to true to also return the sub-categories (children). The parameter name 'include_childs' is fixed by the REST API."]
				],
				'getObjects' => [
					'suffix' => 'objects_list',
					'description' => "Objects tagged with one category (e.g. all products in category 12, all customers tagged 'VIP').",
					'params' => [
						'id' => "Rowid of the category.",
						'type' => "Object type to list: 'product', 'customer', 'supplier', 'contact', 'member', 'project', 'user', 'warehouse', 'actioncomm', 'ticket'.",
						'onlyids' => "1 to return only rowids (faster, use it for counting), 0 (default) for full objects."
					]
				]
			]
		];

		$this->enrichments['supplier_invoices'] = [
			'label' => 'supplier invoices (vendor bills)',
			'element' => 'invoice_supplier',
			'langs' => array('bills', 'companies', 'suppliers'),
			'keys' => array('SupplierInvoice', 'BillsSuppliers'),
			'synonyms' => array('supplier invoice'),
			'combines' => array('invoices' => array('Supplier', 'Suppliers')),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,ref_supplier,label,socid,date,date_echeance,total_ht,total_ttc,paye,status',
					'description' => "List supplier invoices (vendor bills). Filter with sqlfilters, for example to restrict to one supplier.",
					'params' => [
						'sqlfilters' => "Universal filter, e.g. (t.fk_soc:=:2)",
						'limit' => "Rows to return."
					]
				],
				'get' => [
					'description' => "Get one supplier invoice by rowid, with its lines."
				],
				// The REST endpoint names the line fields description and pu_ht.
				'postLine' => $this->addLineMethod('supplier invoice', 'api_supplier_invoices_list', 'FactureFournisseur', ['fournisseur', 'facture', 'creer'], true, ['desc' => 'description', 'subprice' => 'pu_ht']),
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT supplier invoice (vendor bill). Nothing is validated or paid: the draft is created and the user finishes it in Dolibarr. Give socid, or simply the supplier name, plus ref_supplier (the vendor's own invoice number) and the lines; a line may name its product with product_ref and the catalogue price is used. Do not call a search tool first. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateSupplierInvoice',
						'required' => ['socid', 'ref_supplier'],
						'object' => 'FactureFournisseur',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['fournisseur', 'facture', 'creer'],
						'buy' => true,
						'defaults' => ['date' => 'now']
					],
					'params' => [
						'socid' => "Rowid of the supplier, or its name: a name is resolved here, so no separate lookup call is needed.",
						'ref_supplier' => "The vendor's own invoice number, as printed on the bill.",
						'lines' => "Array of lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				]
			]
		];

		$this->enrichments['supplier_orders'] = [
			'label' => 'supplier order (purchase order)',
			'element' => 'order_supplier',
			'langs' => array('orders', 'companies', 'suppliers'),
			'keys' => array('SupplierOrder', 'SuppliersOrders'),
			'synonyms' => array('purchase order', 'supplier order'),
			'combines' => array('orders' => array('Supplier', 'Suppliers')),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT supplier order (purchase order). Nothing is validated or sent: the draft is created and the user finishes it in Dolibarr, or asks for the next step explicitly. The third party is mandatory: give socid, or simply the third party name as the user said it (it is resolved here, do not call a search tool first); ask the user only when no third party is named at all. Give the lines; a line may name its product with product_ref and the catalogue price is used. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateSupplierOrder',
						'required' => ['socid'],
						'object' => 'CommandeFournisseur',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['fournisseur', 'commande', 'creer'],
						'buy' => true,
						'defaults' => ['date' => 'now']
					],
					'params' => [
						'socid' => "Rowid of the third party, or its name: a name is resolved here, so no separate lookup call is needed.",
						'lines' => "Array of lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,ref_supplier,socid,date_commande,delivery_date,total_ht,total_ttc,billed,status',
					'description' => "List supplier order (purchase order). Filter with sqlfilters.",
					'params' => ['sqlfilters' => "Universal filter, e.g. (t.fk_soc:=:2)", 'limit' => "Rows to return."]
				],
				'get' => ['description' => "Get one record by rowid, with its lines."],
				'postLine' => $this->addLineMethod('supplier order', 'api_supplier_orders_list', 'CommandeFournisseur', ['fournisseur', 'commande', 'creer'], true),
				'put' => [
					'suffix' => 'update',
					'description' => 'Update selected supplier order header fields after confirmation. Identify the order by id or exact ref. Omitted fields are preserved. Status, totals, supplier and lines cannot be changed.',
					'write' => [
						'parent' => 'id', 'ref' => 'ref', 'object' => 'CommandeFournisseur',
						'right' => ['fournisseur', 'commande', 'creer'], 'read_right' => ['fournisseur', 'commande', 'lire'],
						'access' => ['fournisseur', 'commande_fournisseur', 'commande'],
						'preview' => 'AIPreviewUpdateRecord',
						'update' => [
							'ref_supplier' => ['type' => 'string'], 'note_private' => ['type' => 'string'], 'note_public' => ['type' => 'string'],
							'delivery_date' => ['type' => ['integer', 'null'], 'minimum' => 0, 'description' => 'Unix timestamp, or null to clear.'],
							'fk_project' => ['type' => ['integer', 'null'], 'minimum' => 1, 'description' => 'Rowid of the project, or null to unlink it.'],
							'array_options' => ['type' => 'object', 'description' => 'Extra fields by their options_ code, e.g. {"options_mycode": "value"}.']
						],
						'preview_labels' => ['ref_supplier' => 'RefSupplier', 'note_private' => 'NotePrivate', 'note_public' => 'NotePublic', 'delivery_date' => 'DeliveryDate', 'fk_project' => 'Project'],
						'preview_dates' => ['delivery_date'],
						// Named in the confirmation by ref and label, not by rowid.
						'preview_objects' => ['fk_project' => 'Project'],
						// Extra fields the order really has: a misspelt one is refused
						// before the confirmation rather than silently ignored.
						'extrafields' => 'commande_fournisseur',
						'references' => ['fk_project' => ['projet', 'projet', '']]
					]
				]
			]
		];

		$this->enrichments['supplier_proposals'] = [
			'label' => 'supplier proposal (price request)',
			'element' => 'supplier_proposal',
			'langs' => array('supplier_proposal', 'companies', 'suppliers'),
			'keys' => array('SupplierProposalShort', 'SupplierProposalsShort', 'SupplierProposal'),
			'synonyms' => array('price request', 'supplier proposal'),
			'combines' => array('proposals' => array('Supplier', 'Suppliers')),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT supplier proposal (price request). Nothing is validated or sent: the draft is created and the user finishes it in Dolibarr, or asks for the next step explicitly. Give socid, or simply the third party name, and the lines; a line may name its product with product_ref and the catalogue price is used. Do not call a search tool first. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateSupplierProposal',
						'required' => ['socid'],
						'object' => 'SupplierProposal',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['supplier_proposal', 'creer'],
						'buy' => true,
						'defaults' => ['date' => 'now']
					],
					'params' => [
						'socid' => "Rowid of the third party, or its name: a name is resolved here, so no separate lookup call is needed.",
						'lines' => "Array of lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,date_creation,delivery_date,total_ht,total_ttc,status',
					'description' => "List supplier proposal (price request). Filter with sqlfilters.",
					'params' => ['sqlfilters' => "Universal filter, e.g. (t.fk_soc:=:2)", 'limit' => "Rows to return."]
				],
				'get' => ['description' => "Get one record by rowid, with its lines."],
				'postLine' => $this->addLineMethod('supplier proposal', 'api_supplier_proposals_list', 'SupplierProposal', ['supplier_proposal', 'creer'], true)
			]
		];

		$this->enrichments['invoices'] = [
			'label' => 'customer invoices',
			'element' => 'facture',
			'langs' => array('bills'),
			'keys' => array('Invoice', 'Invoices', 'Bill'),
			'synonyms' => array('invoice', 'bill'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT customer invoice. Nothing is validated, sent or paid: the draft is created and the user finishes it in Dolibarr, or asks for the next step explicitly. Give socid, or simply the third party name, and the lines; a line may name its product with product_ref and the catalogue price is used. Do not call a search tool first. The user confirms before anything is written.",
					'write' => [
						// Hand-written: a preview cannot be derived from a method
						// signature, and it is the sentence a human approves.
						'preview' => 'AIPreviewCreateInvoice',
						'required' => ['socid'],
						'object' => 'Facture',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						// The REST method checks this itself, but declaring it
						// here refuses the call before a confirmation is issued:
						// no preview for a write the user could never perform.
						'right' => ['facture', 'creer']
					],
					'params' => [
						'socid' => "Rowid of the customer, or its name: a name is resolved here, so no separate lookup call is needed.",
						'lines' => "Array of lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,date,date_lim_reglement,total_ht,total_ttc,paye,remaintopay',
					'description' => "Use 'status' for the usual questions (unpaid, paid, drafts). Oldest first: sortfield 't.datef' with sortorder 'ASC' (due-date order: 't.date_lim_reglement'). Set withLines=false for lists: lines are large and rarely needed. Amounts: total_ht (excl. tax), total_tva, total_ttc (incl. tax), paye (1=paid). Dates are unix timestamps: date (invoice date), date_lim_reglement (due date). Overdue unpaid invoices: status='unpaid' plus sqlfilters \"(t.date_lim_reglement:<:'YYYY-MM-DD')\". Useful sqlfilters fields: t.ref, t.datef, t.total_ttc, t.fk_soc, t.type (0=standard, 1=replacement, 2=credit note, 3=deposit, 4=proforma), t.fk_statut (0=draft, 1=validated, 2=paid, 3=abandoned).",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5'). Look the rowid up with api_thirdparties_list first when only a name is known.",
						'status' => "One of 'draft', 'unpaid' (validated and not fully paid), 'paid', 'cancelled'. Empty = all.",
						'withLines' => "false to omit invoice lines from each record (recommended for lists).",
						'loadlinkedobjects' => "1 to include linked objects (orders, proposals, shipments) — slower, default 0.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many invoices match, use count=1 instead."
					]
				],
				'get' => [
					'description' => "One invoice with its lines (product, qty, unit price, VAT rate, line totals), status, remaining amount to pay and linked contacts, by its rowid (id) or by its exact reference (ref, e.g. 'FA2401-0001').",
					'get_by' => ['ref' => 'getByRef'],
					'params' => [
						'id' => "Rowid of the invoice (use 0 when identifying by ref).",
						'ref' => "Exact invoice reference, alternative to id.",
						'contact_list' => "0 = no contacts, 1 (default) = contact rowids, 2 = full contact records.",
						'withLines' => "false to omit the lines (only with id)."
					]
				],
				'getPayments' => [
					'suffix' => 'payments_list',
					'description' => "Payments already recorded on one invoice: amount, date, payment mode, bank reference.",
					'params' => ['id' => "Rowid of the invoice."]
				],
				'postLine' => $this->addLineMethod('customer invoice', 'api_invoices_get', 'Facture', ['facture', 'creer'])
			]
		];

		// Sale orders
		$descriptioncreate = "Create a DRAFT sale order (customer order). Nothing is validated or sent: the draft is created and the user finishes it in Dolibarr, or asks for the next step explicitly. The third party is mandatory: give socid, or simply the third party name as the user said it (it is resolved here, do not call a search tool first); ask the user only when no third party is named at all. Give the lines; a line may name its product with product_ref and the catalogue price is used. The user confirms before anything is written.";

		$descriptionlist = "Return a list of sale orders with properties: id, ref, socid, date_commande, delivery_date, total_ht, total_ttc, statut. ";
		$descriptionlist .= "Useful sqlfilters fields with type:\n";
		$descriptionlist .= "- t.ref : string (sale order ref)\n";
		$descriptionlist .= "- t.fk_soc : integer (thirdparty ID),\n";
		$descriptionlist .= "- t.date_commande : timestamp (order date),\n";
		$descriptionlist .= "- t.total_ht : float, t.total_ttc : float,\n";
		$descriptionlist .= "- t.fk_statut : integer enum (status ID) among -1=cancelled, 0=draft, 1=validated (open), 2=shipment in progress, 3=closed (delivered / billed).";

		$descriptionfetch = "Fetch one order with its lines (product, qty, unit price, discount, line totals), status and dates. Fetch is done from its rowid (id) or from its exact reference (ref, e.g. 'CO2401-0001').";

		$this->enrichments['orders'] = [
			'label' => 'sale orders',
			'element' => 'commande',
			'langs' => array('orders'),
			'keys' => array('Order', 'Orders'),
			'synonyms' => array('order'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => $descriptioncreate,
					'write' => [
						'preview' => 'AIPreviewCreateOrder',
						'required' => ['socid'],
						'object' => 'Commande',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['commande', 'creer'],
						// Commande::create() refuses without one, and a draft
						// created today is what the user means.
						'defaults' => ['date' => 'now']
					],
					'params' => [
						'socid' => "Rowid of the customer, or its name: a name is resolved here, so a separate lookup call can be avoided here.",
						'lines' => "Array of order lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,date_commande,delivery_date,total_ht,total_ttc,status',
					'description' => $descriptionlist,
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5'). Look the rowid up with api_thirdparties_list first when only a name is known.",
						'loadlinkedobjects' => "1 to include linked objects (proposals, shipments, invoices) — slower, default 0.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many orders match, use count=1 instead."
					]
				],
				'get' => [
					'description' => $descriptionfetch,
					'get_by' => ['ref' => 'getByRef'],
					'params' => [
						'id' => "Rowid of the order (use 0 when identifying by ref).",
						'ref' => "Exact order reference, alternative to id.",
						'contact_list' => "0 = no need of contacts, 1 (default) = need contact rowids, 2 = need full contact records."
					]
				],
				'postLine' => $this->addLineMethod('sale order', 'api_orders_get', 'Commande', ['commande', 'creer'])
			]
		];

		$this->enrichments['proposals'] = [
			'label' => 'commercial proposals (quotes / devis)',
			'element' => 'propal',
			'langs' => array('propal'),
			'keys' => array('Proposal', 'Proposals'),
			'synonyms' => array('proposal', 'quote', 'propal', 'propale', 'devis'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT commercial proposal (quote). Nothing is validated or sent: the draft is created and the user finishes it in Dolibarr, or asks for the next step explicitly. Give socid, or simply the third party name, and the lines; a line may name its product with product_ref and the catalogue price is used. Do not call a search tool first. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateProposal',
						'required' => ['socid'],
						'object' => 'Propal',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['propal', 'creer'],
						'defaults' => ['date' => 'now']
					],
					'params' => [
						'socid' => "Rowid of the third party, or its name: a name is resolved here, so no separate lookup call is needed.",
						'lines' => "Array of lines: desc, qty, subprice (unit price excl. tax), tva_tx (VAT rate). A line may instead give product_ref, and the catalogue product and price are used."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,datep,fin_validite,total_ht,total_ttc,status',
					'description' => "Statuses (t.fk_statut): 0=draft, 1=validated (open, awaiting answer), 2=signed/accepted, 3=not signed/refused, 4=billed. Dates are unix timestamps: datep (proposal date), fin_validite (validity end — expired open proposals: fk_statut=1 plus sqlfilters \"(t.fin_validite:<:'YYYY-MM-DD')\"). Useful sqlfilters fields: t.ref, t.datep, t.total_ht, t.total_ttc, t.fk_soc, t.fk_statut.",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5'). Look the rowid up with api_thirdparties_list first when only a name is known.",
						'loadlinkedobjects' => "1 to include linked objects (orders, invoices) — slower, default 0.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many proposals match, use count=1 instead."
					]
				],
				'get' => [
					'description' => "One proposal with its lines (product, qty, unit price, discount, line totals), status and validity date, by its rowid (id) or by its exact reference (ref, e.g. 'PR2401-0001').",
					'get_by' => ['ref' => 'getByRef'],
					'params' => [
						'id' => "Rowid of the proposal (use 0 when identifying by ref).",
						'ref' => "Exact proposal reference, alternative to id.",
						'contact_list' => "0 = no contacts, 1 (default) = contact rowids, 2 = full contact records."
					]
				],
				'postLine' => $this->addLineMethod('commercial proposal', 'api_proposals_get', 'Propal', ['propal', 'creer'])
			]
		];

		$this->enrichments['tickets'] = [
			'label' => 'support tickets',
			'element' => 'ticket',
			'langs' => array('ticket'),
			'keys' => array('Ticket', 'Tickets'),
			'synonyms' => array('ticket', 'incident', 'support'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a support ticket. The user confirms before anything is written. subject and message are mandatory; socid is optional (a ticket may belong to no third party).",
					'write' => [
						'preview' => 'AIPreviewCreateTicket',
						'required' => ['subject', 'message'],
						'object' => 'Ticket',
						'thirdparty' => 'socid',
						'right' => ['ticket', 'write'],
						'args' => ['subject', 'message'],
						// The ticket API validates 'socid' but the object persists
						// 'fk_soc'; the status column reads 'status'.
						'copy' => ['socid' => 'fk_soc'],
						'rename' => ['fk_statut' => 'status'],
						// Silent by default: the assistant must not turn a
						// creation the human approved into an emailed
						// notification nobody saw coming.
						'defaults' => ['notify_tiers_at_create' => 0],
					],
					'params' => [
						'subject' => "Ticket subject (required).",
						'message' => "First message describing the request (required).",
						'socid' => "Rowid of the customer the ticket belongs to, or its name as said (resolved here). Omit or 0 for a ticket not linked to a third party.",
						'fk_user_assign' => "Rowid of the user to assign the ticket to.",
						'type_code' => "Nature of the request, e.g. COM=commercial question, ISSUE=incident, HELP=request, OTHER.",
						'category_code' => "Ticket group/category code.",
						'severity_code' => "Severity: LOW, NORMAL, HIGH or BLOCKING.",
						'fk_project' => "Rowid of a project the ticket relates to.",
						'notify_tiers_at_create' => "1 to notify the third party by email on creation, 0 (default) silent."
					]
				],
				'postNewMessage' => [
					'suffix' => 'reply',
					'description' => "Post a message on an existing support ticket, given by its rowid or its ref. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewReplyTicket',
						'required' => ['message'],
						'object' => 'Ticket',
						'label' => 'ticket',
						'right' => ['ticket', 'write'],
						'args' => ['track_id', 'message'],
						// The ticket by rowid or ref; its tracking id is filled in here,
						// so the model never has to read or repeat that credential.
						'target' => 'id',
						'lookup' => 'ref',
						'target_or' => 'track_id',
						'track_from_target' => true,
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref (e.g. TS2401-0001).",
						'track_id' => "Public tracking id of the ticket, only when neither the rowid nor the ref is known.",
						'message' => "Message text to post on the ticket (required).",
						'private' => "1 for an internal note the customer never sees, 0 (default) for a public message."
					]
				],
				'put' => [
					'suffix' => 'update',
					'description' => "Update fields of an existing support ticket: subject, status, severity, type, category, project, third party. Only the fields given are changed. To close, cancel or assign it use api_tickets_close / api_tickets_assign. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewUpdateTicket',
						'required' => ['id'],
						'object' => 'Ticket',
						'label' => 'ticket',
						'right' => ['ticket', 'write'],
						'args' => ['id'],
						'target' => 'id',
						'lookup' => 'ref',
						// Closing and assigning go through their own tools, which run
						// what the card runs (closing date, triggers, notifications).
						'refuse_values' => [
							'fk_statut' => ['values' => [8, 9], 'tool' => 'api_tickets_close'],
							'status' => ['values' => [8, 9], 'tool' => 'api_tickets_close'],
							'fk_user_assign' => ['values' => null, 'tool' => 'api_tickets_assign'],
						],
						// Same name mismatch as the create: the API validates
						// 'socid' while Ticket::update persists 'fk_soc', and
						// the status column reads 'status' (fk_statut is a
						// read-only backward-compatible alias).
						'copy' => ['socid' => 'fk_soc'],
						'rename' => ['fk_statut' => 'status'],
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref (required).",
						'subject' => "New subject.",
						'socid' => "Rowid of the customer to link the ticket to, or its name as said.",
						'fk_statut' => "New status: 0=not read, 1=read, 3=in progress, 5=needs more info, 7=waiting. To close or cancel use api_tickets_close, to assign use api_tickets_assign.",
						'severity_code' => "New severity: LOW, NORMAL, HIGH or BLOCKING.",
						'type_code' => "New nature: COM, ISSUE, HELP or OTHER.",
						'category_code' => "New group/category code.",
						'fk_project' => "Rowid of a project to relate the ticket to."
					]
				],
				'postContact' => [
					'suffix' => 'add_contact',
					'description' => "Link a contact to a support ticket. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewAddTicketContact',
						'required' => ['id', 'contactid', 'type'],
						'object' => 'Ticket',
						'label' => 'ticket',
						'right' => ['ticket', 'write'],
						'args' => ['contactid', 'id'],
						'target' => 'id',
						'lookup' => 'ref',
						'contact' => 'ticket',
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref (required).",
						'contactid' => "Rowid of the contact (a person of a third party), or of the user when source is 'internal' (required).",
						'type' => "Role on the ticket (required): SUPPORTCLI (customer contact following it) or CONTRIBUTOR for a contact; SUPPORTTEC (in charge) or CONTRIBUTOR for a user.",
						'source' => "'external' (default) for a third-party contact, 'internal' for a Dolibarr user."
					]
				],
				'deleteContact' => [
					'suffix' => 'remove_contact',
					'description' => "Unlink a contact from a support ticket. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewRemoveTicketContact',
						'required' => ['id', 'contactid', 'type'],
						'object' => 'Ticket',
						'label' => 'ticket',
						'right' => ['ticket', 'write'],
						'args' => ['contactid', 'id'],
						'target' => 'id',
						'lookup' => 'ref',
						'contact' => 'ticket',
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref (required).",
						'contactid' => "Rowid of the contact, or of the user when source is 'internal' (required).",
						'type' => "Role to remove (required): SUPPORTCLI, CONTRIBUTOR or SUPPORTTEC.",
						'source' => "'external' (default) or 'internal'."
					]
				],
				'close' => [
					'suffix' => 'close',
					'description' => "Close a support ticket, or cancel it (cancel: 1), as the Close and Abandon buttons of the card do: closing date, progress and notifications included. Give 'id' (rowid, or its ref). The user confirms before anything is written.",
					'write' => [
						'kind' => 'action',
						'preview' => 'AIPreviewCloseTicket',
						'preview_cancel' => 'AIPreviewCancelTicket',
						'object' => 'Ticket',
						'label' => 'ticket',
						'target' => 'id',
						'lookup' => 'ref',
						// Every status but closed (8) and canceled (9).
						'states' => [0, 1, 2, 3, 5, 6, 7],
						'state_error' => 'AIWriteTicketClosed',
						'pass' => ['cancel'],
						'right' => ['ticket', 'write'],
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref.",
						'cancel' => "1 to cancel (abandon) the ticket instead of closing it."
					]
				],
				'assign' => [
					'suffix' => 'assign',
					'description' => "Assign a support ticket to a user, or unassign it (fk_user_assign: 0), as the card does: the status follows and the user is notified. Give 'id' (rowid, or its ref) and fk_user_assign (rowid of the user, or 'me'). The user confirms before anything is written.",
					'write' => [
						'kind' => 'action',
						'preview' => 'AIPreviewAssignTicket',
						'preview_unassign' => 'AIPreviewUnassignTicket',
						'object' => 'Ticket',
						'label' => 'ticket',
						'target' => 'id',
						'lookup' => 'ref',
						'states' => [0, 1, 2, 3, 5, 6, 7],
						'state_error' => 'AIWriteTicketClosed',
						'pass' => ['fk_user_assign'],
						'right' => ['ticket', 'write'],
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref.",
						'fk_user_assign' => "Rowid of the user to assign it to, 'me' for yourself, or 0 to unassign."
					]
				],
				'delete' => [
					'suffix' => 'delete',
					'description' => "Delete a support ticket for good, whatever its status: its linked contacts, links and extra fields go with it. Give 'id' (rowid, or its ref, e.g. TS2401-0001). The user confirms before anything is written.",
					'write' => [
						'kind' => 'delete',
						'preview' => 'AIPreviewDelete',
						'object' => 'Ticket',
						'label' => 'ticket',
						'target' => 'id',
						'lookup' => 'ref',
						// A ticket is not an accounting document: it can be
						// deleted at any status, like the card allows it.
						'any_status' => true,
						'right' => ['ticket', 'delete'],
					],
					'params' => [
						'id' => "The ticket: rowid, or its ref (e.g. TS2401-0001)."
					]
				],
				'index' => [
					// track_id stays out of list results on purpose: it is the
					// bearer credential of the public ticket interface, and api_tickets_get
					// still returns it when the reply flow needs it.
					'default_properties' => 'id,ref,subject,fk_soc,fk_statut,severity_code,type_code,datec',
					'description' => "Statuses (t.fk_statut): 0=not read, 1=read, 2=assigned, 3=in progress, 5=needs more info, 7=waiting, 8=closed, 9=canceled. Open tickets = fk_statut < 8. Severity in severity_code (LOW, NORMAL, HIGH, BLOCKING), nature in type_code (COM=commercial, ISSUE=incident, ...). Useful sqlfilters fields: t.subject, t.fk_statut, t.severity_code, t.type_code, t.datec (creation), t.fk_user_assign (assigned user rowid).",
					'params' => [
						'socid' => "Third-party rowid to restrict tickets to one customer (0 = all).",
						'loadcontacts' => "1 to include linked contacts per ticket, 0 (default, faster) without.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One ticket with its subject, full message, status, severity, assigned user and linked third party, by its rowid (id), by its exact internal reference (ref, e.g. 'TS2401-0001') or by its public tracking id (track_id). The public tracking id is in track_id.",
					'get_by' => ['ref' => 'getByRef', 'track_id' => 'getByTrackId'],
					'params' => [
						'id' => "Rowid of the ticket (use 0 when identifying by ref or track_id).",
						'ref' => "Exact ticket reference, alternative to id.",
						'track_id' => "Public tracking id of the ticket (the hash customers receive by email), alternative to id."
					]
				]
			]
		];

		$this->enrichments['projects'] = [
			'label' => 'projects (including opportunities/leads)',
			'element' => 'project',
			'langs' => array('main'),
			'keys' => array('Project', 'Projects'),
			'synonyms' => array('project'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,title,socid,public,date_start,date_end,status,opp_status,opp_amount',
					'description' => "Statuses (t.fk_statut): 0=draft, 1=open, 2=closed. A project used as a sales opportunity (lead) carries opp_status (pipeline step rowid, sqlfilters field t.fk_opp_status; standard steps: 1=prospection, 2=qualification, 3=proposal, 4=negotiation, 5=pending, 6=won, 7=lost), opp_percent (probability) and opp_amount. A question about opportunities/leads MUST filter on t.fk_opp_status, else plain projects are returned: open opportunities = \"(t.fk_opp_status:>:0) AND (t.fk_opp_status:notin:6,7) AND (t.fk_statut:!=:2)\", won = \"(t.fk_opp_status:=:6)\", lost = \"(t.fk_opp_status:=:7)\". Late (overdue) projects or opportunities: add \"(t.datee:<:'YYYY-MM-DD')\" with today's date. Dates are unix timestamps: date_start (dateo), date_end (datee). Useful sqlfilters fields: t.ref, t.title, t.fk_soc, t.fk_statut, t.fk_opp_status, t.opp_amount, t.opp_percent, t.dateo, t.datee, t.public (1=visible to everyone). Tasks of a project: use api_project_tasks_list with sqlfilters \"(t.fk_projet:=:'ID')\".",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5').",
						'category' => "Rowid of a project category (tag) to restrict the list to.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One project with its dates, status, budget, opportunity data and linked third party, by its rowid (id) or by its exact reference (ref, e.g. 'PJ2401-0001').",
					'get_by' => ['ref' => 'getByRef'],
					'params' => [
						'id' => "Rowid of the project (use 0 when identifying by ref).",
						'ref' => "Exact project reference, alternative to id."
					]
				],
				'put' => $this->projectUpdateMethod()
			]
		];

		// Group calling the REST class of tasks, so the tools are named api_project_tasks_xxx
		$this->enrichments['project_tasks'] = [
			'endpoint' => 'tasks',
			'label' => 'project tasks',
			'element' => 'project_task',
			'langs' => array('projects'),
			'keys' => array('Task', 'Tasks'),
			'synonyms' => array('task'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,label,fk_project,progress,planned_workload,duration_effective,date_start,date_end',
					'description' => "Tasks belong to a project (fk_projet — filter one project with sqlfilters \"(t.fk_projet:=:'ID')\"). progress is a percentage (0-100); planned_workload and duration_effective (time already spent) are in SECONDS — divide by 3600 for hours. fk_task_parent > 0 for subtasks. Useful sqlfilters fields: t.label, t.fk_projet, t.progress, t.dateo (start), t.datee (end).",
					'params' => [
						'includetimespent' => "1 to also load the time-spent summary per task (slower).",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One task with its project, planned workload, progress and dates (durations in seconds).",
					'params' => ['includetimespent' => "1 to include the detail of time spent records."]
				],
				'put' => [
					'suffix' => 'update',
					'description' => "Update fields of an existing task: label, description, progress percent, planned workload, dates. Only the fields given are changed. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewChangeTask',
						'required' => ['id'],
						'object' => 'Task',
						'label' => 'task',
						'right' => ['projet', 'creer'],
						'args' => ['id'],
						'target' => 'id',
						'lookup' => 'ref',
						'dates' => ['date_start', 'date_end'],
						'hours' => ['planned_workload'],
						'trim_fields' => ['label', 'description'],
					],
					'params' => [
						'id' => "The task: rowid, or its ref (required).",
						'label' => "New label.",
						'description' => "New description.",
						'progress' => "New progress percent 0-100.",
						'planned_workload' => "New planned workload in hours.",
						'date_start' => "New start date YYYY-MM-DD.",
						'date_end' => "New end date YYYY-MM-DD."
					]
				],
				'getContacts' => [
					'suffix' => 'contacts_list',
					'description' => "Contacts linked to a task and their role. Roles (type code): TASKEXECUTIVE (person in charge) or TASKCONTRIBUTOR (contributor); each entry is a third-party contact (source 'external') or a Dolibarr user (source 'internal').",
					'params' => [
						'id' => "Rowid of the task.",
						'type' => "Optional role code to restrict the list to: TASKEXECUTIVE or TASKCONTRIBUTOR."
					]
				],
				'addContact' => [
					'suffix' => 'add_contact',
					'description' => "Link a contact to a task. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewAddTaskContact',
						'required' => ['id', 'contactid', 'type'],
						'object' => 'Task',
						'label' => 'task',
						'right' => ['projet', 'creer'],
						'args' => ['contactid', 'id'],
						'target' => 'id',
						'lookup' => 'ref',
						'contact' => 'project_task',
						// The task REST method calls the contact fk_socpeople
						// and the role type_contact; the flat schema keeps the
						// names tickets already taught (contactid, type).
						'rename_args' => ['fk_socpeople' => 'contactid', 'type_contact' => 'type'],
					],
					'params' => [
						'id' => "The task: rowid, or its ref (required).",
						'contactid' => "Rowid of the contact (a person of a third party) when source is 'external', of the user when 'internal', or 'me' (required).",
						'type' => "Role on the task (required): TASKEXECUTIVE (person in charge) or TASKCONTRIBUTOR (contributor).",
						'source' => "'external' for a third-party contact, 'internal' (default 'external') for a Dolibarr user."
					]
				],
				'deleteContact' => [
					'suffix' => 'remove_contact',
					'description' => "Unlink a contact or a user from a task, given by the task rowid or ref and the linked person + role. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewRemoveTaskContact',
						'required' => ['id', 'contactid', 'type'],
						'object' => 'Task',
						'label' => 'task',
						'right' => ['projet', 'creer'],
						'args' => ['contactid', 'id'],
						'target' => 'id',
						'lookup' => 'ref',
						// The pair (contactid, type) must be linked to the task,
						// or the REST method silently unlinks nothing.
						'contact_link' => true,
					],
					'params' => [
						'id' => "The task: rowid, or its ref (required).",
						'contactid' => "Rowid of the linked person — a third-party contact or a user, 'me' for yourself (required).",
						'type' => "Role the person has on the task (required): TASKEXECUTIVE or TASKCONTRIBUTOR."
					]
				]
			]
		];

		// Own group calling the REST class of tasks, so the tool is named api_project_tasks_timespent_create
		$this->enrichments['project'] = [
			'endpoint' => 'tasks',
			'label' => 'project tasks',
			'langs' => array('projects'),
			'keys' => array('Task', 'TimeSpent', 'Tasks'),
			'synonyms' => array('task', 'timesheet', 'time spent'),
			'methods' => [
				'addTimeSpent' => [
					'suffix' => 'tasks_timespent_create',
					'description' => "Log a time-spent record on a task: date, duration in hours, optional note and a new progress percent. The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewAddTimespent',
						'required' => ['id', 'date', 'duration'],
						'object' => 'Task',
						'label' => 'task',
						'right' => ['projet', 'creer'],
						'target' => 'id',
						'lookup' => 'ref',
						'args' => ['duration', 'date', 'id'],
						// No 'dates' entry: the REST method parses the text
						// itself — a timestamp would be re-parsed into garbage.
						// It is checked as text instead.
						'text_dates' => ['date'],
						'hours' => ['duration'],
					],
					'params' => [
						'id' => "The task: rowid, or its ref (required).",
						'date' => "Date of the work YYYY-MM-DD or 'today' (required).",
						'duration' => "Duration in hours, e.g. 1.5 (required).",
						'note' => "Optional note for the record.",
						'user_id' => "Rowid of the user who did the work, or 'me' for yourself. Omit to use the acting user.",
						'progress' => "New task progress percent 0-100 (optional)."
					]
				]
			]
		];

		$this->enrichments['agendaevents'] = [
			'label' => 'agenda / calendar events (meetings, calls)',
			'element' => 'action',
			'langs' => array('main', 'agenda', 'commercial'),
			'keys' => array('Event', 'Events', 'Agenda', 'ActionAC_RDV'),
			'synonyms' => array('event', 'meeting', 'appointment', 'rdv'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Schedule an agenda event (meeting, phone call, to-do): label and start (datep) are mandatory. The owner is the acting user unless userownerid names another (which requires allactions->create). The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewCreateEvent',
						'required' => ['label', 'datep'],
						'object' => 'ActionComm',
						'label' => 'agenda event',
						'thirdparty' => 'socid',
						'right' => ['agenda', 'myactions', 'create'],
						'args' => ['label', 'datep'],
						'dates' => ['datep', 'datef'],
						// The API makes userownerid and type_code mandatory: the
						// acting user owns the event, a generic type by default.
						'defaults' => ['userownerid' => 'me', 'type_code' => 'AC_OTH'],
					],
					'params' => [
						'label' => "Title of the event (required).",
						'datep' => "Start date-time, 'YYYY-MM-DD HH:MM' or a unix timestamp (required).",
						'datef' => "End date-time (defaults to the start when omitted).",
						'type_code' => "Nature of the event (default AC_OTH): AC_RDV=meeting, AC_TEL=phone call, AC_EMAIL=email, AC_OTH=other.",
						'fulldayevent' => "1 for an all-day event, 0 (default) otherwise.",
						'percentage' => "-1 for a plain event (default), 0-99 for a to-do in progress, 100 when done.",
						'location' => "Where the event happens.",
						'socid' => "Rowid of the third party the event relates to, or its name as said.",
						'contact_id' => "Rowid of the contact the event relates to.",
						'userownerid' => "Rowid of the owning user, or 'me' (default) for the acting user.",
						'fk_project' => "Rowid of a project the event relates to.",
						'note_public' => "Note visible on the event.",
						'note_private' => "Internal note."
					]
				],
				'put' => [
					'suffix' => 'update',
					'description' => "Update an existing agenda event — rename it, move it (datep/datef), change its type, progress, third party or owner. Give 'id' (rowid, or its ref) plus only the fields to change. The user confirms before anything is written.",
					'write' => [
						'kind' => 'update',
						'preview' => 'AIPreviewUpdateRecord',
						'required' => ['id'],
						'object' => 'ActionComm',
						'label' => 'agenda event',
						'right' => ['agenda', 'myactions', 'create'],
						'target' => 'id',
						'lookup' => 'ref',
						'fields' => ['label', 'type_code', 'datep', 'datef', 'fulldayevent', 'percentage', 'location', 'priority', 'transparency', 'socid', 'contact_id', 'userownerid', 'fk_project', 'note_public', 'note_private'],
						'dates' => ['datep', 'datef'],
						// The API insists on userownerid in the body: the acting user.
						'defaults' => ['userownerid' => 'me'],
					],
					'params' => [
						'id' => "The event: rowid, or its ref (required).",
						'label' => "New title of the event.",
						'type_code' => "New nature: AC_RDV=meeting, AC_TEL=phone call, AC_EMAIL=email, AC_OTH=other.",
						'datep' => "New start date-time, 'YYYY-MM-DD HH:MM' or a unix timestamp.",
						'datef' => "New end date-time.",
						'fulldayevent' => "1 for an all-day event, 0 otherwise.",
						'percentage' => "New progress: -1 = plain event, 0-99 = to-do in progress, 100 = done.",
						'location' => "New place.",
						'socid' => "Rowid of the third party to relate the event to, or its name as said.",
						'contact_id' => "Rowid of the contact to relate the event to.",
						'userownerid' => "Rowid of the user the event goes to, or 'me' (default).",
						'fk_project' => "Rowid of a project to relate the event to.",
						'note_public' => "New note visible on the event.",
						'note_private' => "New internal note."
					]
				],
				'delete' => [
					'suffix' => 'delete',
					'description' => "Delete an agenda event, given by its rowid or its ref. The user confirms before anything is written.",
					'write' => [
						'kind' => 'delete',
						'preview' => 'AIPreviewDelete',
						'required' => ['id'],
						'object' => 'ActionComm',
						'label' => 'agenda event',
						'right' => ['agenda', 'myactions', 'delete'],
						'target' => 'id',
						'lookup' => 'ref',
						// An event has no draft state: it may be deleted whatever its progress.
						'any_status' => true,
					],
					'params' => [
						'id' => "The event: rowid, or its ref (required)."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,label,type_code,datep,datef,fulldayevent,percentage,socid,userownerid',
					'description' => "Default sortfield is t.id — pass sortfield 't.datep' with sortorder 'ASC' for chronological order. Nature in type_code (AC_RDV=meeting, AC_TEL=phone call, AC_EMAIL=email, AC_OTH=other, AC_OTH_AUTO=automatic log). percentage: -1 = plain event, 0-99 = to-do in progress, 100 = done. Dates are unix timestamps: datep (start), datef (end). Upcoming events: sqlfilters \"(t.datep:>=:'YYYY-MM-DD')\". Other useful fields: t.label, t.fk_soc, t.fk_element/t.elementtype (linked business object).",
					'params' => [
						'user_ids' => "Comma-separated user rowids to restrict to events owned by these users (e.g. '1,3').",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One event with its type, start/end dates, owner, linked third party/contact and note."
				]
			]
		];

		$this->enrichments['interventions'] = [
			'label' => 'field service interventions',
			'element' => 'fichinter',
			'langs' => array('interventions'),
			'keys' => array('Intervention', 'Interventions'),
			'synonyms' => array('intervention'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,socid,status,description,datec,duration',
					'description' => "Statuses (t.fk_statut): 0=draft, 1=validated, 2=billed, 3=done/closed. duration is in SECONDS (divide by 3600 for hours). Useful sqlfilters fields: t.ref, t.fk_soc, t.fk_statut, t.datec, t.description.",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5').",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One intervention with its lines (each line = one on-site work entry with date, duration in seconds and description)."
				]
			]
		];

		$this->enrichments['contracts'] = [
			'label' => 'contracts (recurring services)',
			'element' => 'contrat',
			'langs' => array('contracts'),
			'keys' => array('Contract', 'Contracts'),
			'synonyms' => array('contract'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,socid,date_contrat,statut',
					'description' => "Contract statuses (t.statut): 0=draft, 1=validated. What matters is usually the LINE status (each line is one service): 0=inactive/draft, 4=active/running, 5=closed. Set withLines=false for lists (lines are large), then read one contract with api_contracts_get or its lines with api_contracts_lines_list. Useful sqlfilters fields: t.ref, t.fk_soc, t.statut, t.date_contrat.",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5').",
						'withLines' => "false to omit the service lines from each record (recommended for lists).",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One contract with its service lines: per line fk_product, description, date_start/date_end (unix timestamps) and statut (0=inactive, 4=active, 5=closed).",
					'params' => ['withLines' => "false to omit the lines."]
				],
				'getLines' => [
					'default_properties' => 'id,fk_product,product_ref,product_label,description,qty,subprice,total_ht,total_ttc,date_start,date_end,statut',
					'suffix' => 'lines_list',
					'description' => "Service lines of one contract, with their own pagination and sqlfilters (fields prefixed 'd.', e.g. \"(d.statut:=:'4')\" for active services).",
					'params' => ['id' => "Rowid of the contract."]
				]
			]
		];

		$this->enrichments['members'] = [
			'label' => 'foundation/association members',
			'element' => 'member',
			'langs' => array('members'),
			'keys' => array('Member', 'Members'),
			'synonyms' => array('member', 'adherent', 'membership'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,firstname,lastname,societe,email,typeid,statut,datefin',
					'description' => "Statuses (t.statut): -1=draft, 1=validated (member), 0=membership terminated (resiliated), -2=excluded. Whether the subscription is up to date is in datefin (unix timestamp of the paid-up end date): late members = statut 1 plus sqlfilters \"(t.datefin:<:'YYYY-MM-DD')\" (or datefin null). Useful sqlfilters fields: t.firstname, t.lastname, t.societe, t.email, t.statut, t.datefin.",
					'params' => [
						'typeid' => "Rowid of a member type to restrict the list to.",
						'category' => "Rowid of a member category (tag) to restrict the list to.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One member with identity, member type, status, linked third party and paid-up end date (datefin), by its rowid (id) or by the rowid of its linked third party (thirdparty).",
					'get_by' => ['thirdparty' => 'getByThirdparty'],
					'params' => [
						'id' => "Rowid of the member (use 0 when identifying by third party).",
						'thirdparty' => "Rowid of the third party linked to the member, alternative to id."
					]
				],
				'getSubscriptions' => [
					'suffix' => 'subscriptions_list',
					'description' => "Subscription (membership fee) history of one member: period start/end and amount per payment.",
					'params' => ['id' => "Rowid of the member."]
				]
			]
		];

		$this->enrichments['subscriptions'] = [
			'label' => 'subscriptions',
			'langs' => array('members'),
			'keys' => array('Subscription', 'Subscriptions'),
			'synonyms' => array('subscription', 'cotisation', 'adhesion', 'membership'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,fk_adherent,member_firstname,member_lastname,member_company,fk_type,dateh,datef,amount',
					'description' => "All membership subscriptions (with fee payments or not) across members: fk_adherent (member rowid), dateh (period start), datef (period end), amount. NB: the default sortfield here is 'dateadh' WITHOUT the 't.' prefix (API quirk). To get the fees of one member prefer api_members_subscriptions_list.",
					'params' => [
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One subscription payment with its member, period and amount."
				]
			]
		];

		$this->enrichments['stockmovements'] = [
			'label' => 'stock movements (in/out/transfer history)',
			'langs' => array('stocks'),
			'keys' => array('StockMovement', 'StockMovements'),
			'synonyms' => array('stock movement', 'stock'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,product_id,warehouse_id,qty,date,type,label,inventorycode',
					'description' => "History of physical stock changes; each movement carries product_id, warehouse_id, qty (SIGNED: positive=in, negative=out), date and label. Movements of one product: sqlfilters \"(t.fk_product:=:'ID')\"; of one warehouse: \"(t.fk_entrepot:=:'ID')\"; over a period: \"(t.datem:>=:'YYYY-MM-DD')\". The source document (reception, shipment, inventory...) is in origintype/fk_origin when set.",
					'params' => [
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => []
			]
		];

		$this->enrichments['warehouses'] = [
			'label' => 'warehouses',
			'element' => 'stock',
			'langs' => array('stocks'),
			'keys' => array('Warehouse', 'Warehouses'),
			'synonyms' => array('warehouse'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,label,description,lieu,zip,town,statut',
					'description' => "Warehouses/locations: ref (name), lieu (short location), statut (1=open, 0=closed). Search by name with sqlfilters on t.ref. Per-product stock by warehouse is NOT here — use api_products_get with includestockdata=1.",
					'params' => [
						'category' => "Rowid of a warehouse category (tag) to restrict the list to.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One warehouse with its address, status and description."
				]
			]
		];

		$this->enrichments['shipments'] = [
			'label' => 'customer shipments (expéditions, goods sent)',
			'element' => 'shipping',
			'langs' => array('sendings'),
			'keys' => array('Shipment', 'Shipments', 'Sending'),
			'synonyms' => array('shipment', 'shipping', 'delivery'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT customer shipment (delivery note) WITHOUT a source order, as the shipment card allows when standalone shipments are enabled. Nothing is validated and no stock moves: like the lines added on the shipment card, these lines carry no warehouse, and a product tracked by lot or serial number cannot be shipped this way. The customer is mandatory: give socid, or simply the customer name. Each line names a catalogue product (product_ref or fk_product) or carries a free desc, with a qty and an optional unit. To ship an existing order, do not use this tool: tell the user to create the shipment from the order card.",
					'write' => [
						'preview' => 'AIPreviewCreateShipment',
						'required' => ['socid'],
						'object' => 'Expedition',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['expedition', 'creer'],
						'kind' => 'shipment',
						'line_fields' => [
							'product_ref' => ['type' => 'string', 'description' => 'Ref or label of a catalogue product.'],
							'desc' => ['type' => 'string', 'description' => 'Free text, for a line with no product.'],
							'qty' => ['type' => 'number'],
							'unit' => ['type' => 'string', 'description' => 'Unit as said, e.g. pieces, kg. Omit to use the product unit.']
						]
					],
					'params' => [
						'socid' => "Rowid of the customer, or its name: a name is resolved here, so no separate lookup call is needed.",
						'ref_customer' => "Customer's own reference for this delivery (optional).",
						'date_delivery' => "Planned delivery date, YYYY-MM-DD (optional).",
						'lines' => "Array of lines: product_ref (or fk_product) or desc for a free line, qty, unit (optional)."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,ref_customer,date_delivery,date_shipping,statut',
					'description' => "Statuses (t.fk_statut): 0=draft (reference '(PROVnn)' until validated), 1=validated (goods left), 2=closed (billed / processed). Dates are unix timestamps: date_shipping (sent), date_delivery (planned delivery). Useful sqlfilters fields: t.ref, t.ref_customer, t.fk_soc, t.fk_statut, t.date_delivery.",
					'params' => [
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5'). Look the rowid up with api_thirdparties_list first when only a name is known.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many shipments match, use count=1 instead."
					]
				],
				'get' => [
					'description' => "One shipment: customer, source order, dates, status, tracking number, and its lines (product, quantity shipped, warehouse, batch/lot when the product is tracked). Set withLines=false when the lines are not needed.",
					'with_lines' => true,
					'params' => ['withLines' => "false to omit the lines of the shipment (default true)."]
				]
			]
		];

		$this->enrichments['receptions'] = [
			'label' => 'supplier receptions (réceptions, goods received)',
			'element' => 'reception',
			'langs' => array('receptions'),
			'keys' => array('Reception', 'Receptions'),
			'synonyms' => array('reception', 'receive'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => "Create a DRAFT supplier reception (goods received, typically from a supplier delivery note) WITHOUT a supplier order, as the reception card allows when standalone receptions are enabled. Nothing is validated: stock does not move until the user validates the reception in Dolibarr. The supplier is mandatory: give socid, or simply the supplier name. Each line names a catalogue product (product_ref or fk_product) and a qty; optional: warehouse (name or rowid, else the default warehouse), cost_price (unit purchase price excl. tax, else the supplier price of the product), batch with eatby/sellby for a lot-tracked product. To receive an existing supplier order, do not use this tool: tell the user to create the reception from the order card.",
					'write' => [
						'preview' => 'AIPreviewCreateReception',
						'required' => ['socid'],
						'object' => 'Reception',
						'thirdparty' => 'socid',
						'lines' => 'lines',
						'right' => ['reception', 'creer'],
						'buy' => true,
						'kind' => 'reception',
						'line_fields' => [
							'product_ref' => ['type' => 'string', 'description' => 'Ref or label of a catalogue product. Mandatory: a reception line moves the stock of a product.'],
							'qty' => ['type' => 'number'],
							'warehouse' => ['type' => 'string', 'description' => 'Warehouse receiving the goods, by name or rowid. Omit to use the default warehouse.'],
							'cost_price' => ['type' => 'number', 'description' => 'Unit purchase price excl. tax. Omit to use the supplier price of the product.'],
							'batch' => ['type' => 'string', 'description' => 'Lot or serial number, for a lot-tracked product.'],
							'eatby' => ['type' => 'string', 'description' => 'Eat-by date YYYY-MM-DD (lot-tracked product).'],
							'sellby' => ['type' => 'string', 'description' => 'Sell-by date YYYY-MM-DD (lot-tracked product).']
						]
					],
					'params' => [
						'socid' => "Rowid of the supplier, or its name: a name is resolved here, so no separate lookup call is needed.",
						'ref_supplier' => "Supplier's reference printed on the delivery note (optional).",
						'date_delivery' => "Delivery date, YYYY-MM-DD (optional).",
						'lines' => "Array of lines: product_ref (or fk_product), qty, warehouse (optional), cost_price (optional), batch/eatby/sellby (optional)."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,socid,ref_supplier,date_reception,date_delivery,statut',
					'description' => "Statuses (t.fk_statut): 0=draft (reference '(PROVnn)' until validated), 1=validated (goods received into stock), 2=closed / processed. Dates are unix timestamps: date_reception (received), date_delivery (planned). Useful sqlfilters fields: t.ref, t.ref_supplier, t.fk_soc, t.fk_statut, t.date_delivery. A draft created by the chat keeps its '(PROVnn)' reference: search it by id or with sqlfilters on t.ref_supplier.",
					'params' => [
						'thirdparty_ids' => "Comma-separated supplier rowids to restrict to (e.g. '1,5'). Look the rowid up with api_thirdparties_list first when only a name is known.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many receptions match, use count=1 instead."
					]
				],
				'get' => [
					'description' => "One reception: supplier, supplier reference, dates, status, and its lines (product, quantity received, warehouse, cost price, batch/lot when tracked). Set withLines=false when the lines are not needed.",
					'with_lines' => true,
					'params' => ['withLines' => "false to omit the lines of the reception (default true)."]
				]
			]
		];

		$this->enrichments['expensereports'] = [
			'label' => 'employee expense reports (notes de frais)',
			'element' => 'expensereport',
			'langs' => array('main'),
			'keys' => array('ExpenseReport', 'ExpenseReports'),
			'synonyms' => array('expense report', 'expense'),
			'methods' => [
				'index' => [
					'default_properties' => 'id,ref,fk_user_author,date_debut,date_fin,total_ht,total_ttc,status',
					'description' => "Statuses (t.fk_statut): 0=draft, 2=validated (waiting approval), 4=canceled, 5=approved, 6=paid, 99=refused. The employee is fk_user_author (a USER rowid, not a third party). Period: date_debut/date_fin (unix timestamps). Useful sqlfilters fields: t.ref, t.fk_user_author, t.fk_statut, t.date_debut, t.total_ttc.",
					'params' => [
						'user_ids' => "Comma-separated user rowids to restrict to the reports of these employees (e.g. '1,3').",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => "One expense report with its lines: per line the date, expense type code (type_fees_code: TRA_TRIP=transport, TRA_MEAL=meal, ...), VAT and amounts. Set withLines=false when the lines are not needed.",
					'with_lines' => true,
					'params' => ['withLines' => "false to omit the lines of the expense report (default true)."]
				]
			]
		];

		// Sale orders
		$descriptioncreate = "Create a product or service in the catalog with what is known of it: description, barcode, weight, unit, VAT rate, selling price, lot or serial tracking, default warehouse. It is on sale and on purchase unless said otherwise. A reference or a barcode already used by a product is refused, naming that product: use it. For a product bought from a supplier, record afterwards what the supplier charges and the reference the supplier uses with api_products_purchase_price_create. The user must confirm before anything is written.";

		$descriptionlist = "Search products using the sqlfilters (e.g. \"(t.label:like:'%screw%')\").\n";
		$descriptionlist .= "Prefer 'properties' (e.g. 'id,ref,label,type,price,price_ttc,tva_tx,status,status_buy') and a small 'limit'.\n";

		$descriptionlist .= "Useful sqlfilters fields with type:\n";
		$descriptionlist .= "- t.ref : string (sale order ref)\n";
		$descriptionlist .= "- t.label : string (product label)\n";
		$descriptionlist .= "- t.fk_soc : integer (thirdparty ID),\n";
		$descriptionlist .= "- t.date_commande : timestamp (order date),\n";
		$descriptionlist .= "- t.price_ttc : float (default customer price), t.tva_tx : float (default vat rate),\n";
		$descriptionlist .= "- t.status : integer (status For Sale) among 0=not for sale, 1=for sale\n";
		$descriptionlist .= "- t.status_buy : integer (status For purchase) among 0=not for purchase, 1=for purchase\n";
		$descriptionlist .= "- t.stock_reel : float (qty in stock, output only when param includestockdata=1)\n";

		$descriptionfetch = "Fetch full product record (description, prices, VAT, barcode, weight/dimensions, accounting codes, optional stock and sub-products), status and dates. Fetch is done from its rowid (id), its exact reference (ref, e.g. 'PROD-001') or its barcode (barcode, EAN/UPC).";

		$this->enrichments['products'] = [
			'label' => 'products and services catalog',
			'element' => 'product',
			'langs' => array('products'),
			'keys' => array('Product', 'Products', 'Service'),
			'synonyms' => array('product', 'item', 'sku', 'stock'),
			'methods' => [
				'post' => [
					'suffix' => 'create',
					'description' => $descriptioncreate,
					'write' => [
						'preview' => 'AIPreviewCreateProduct',
						'required' => ['ref', 'label'],
						'object' => 'Product',
						'args' => ['label'],
						'product_create' => true,
						// As the creation form proposes: on sale, on purchase, a weight in kilograms.
						'defaults' => ['status' => 1, 'status_buy' => 1, 'weight_units' => 0],
						// Said by name, stored by rowid. The type of the barcode is read by the product class as barcode_type.
						'rename' => ['unit' => 'fk_unit', 'default_warehouse' => 'fk_default_warehouse', 'fk_barcode_type' => 'barcode_type'],
						'right' => ['produit', 'creer']
					],
					'params' => [
						"ref" => "Internal reference.", "label" => "Product label.", "price" => "Selling price excl. tax.", "type" => "0 product, 1 service.",
						"tva_tx" => "VAT rate in percent (e.g. 20). Omit it to use the default VAT rate of the company.",
						"description" => "Description.",
						"barcode" => "Barcode (EAN, UPC...).",
						"fk_barcode_type" => "Rowid of the barcode type. Omit for the default type of this Dolibarr.",
						"weight" => "Weight, in kilograms.",
						"unit" => "Unit, by name (piece, kg, litre, hour...).",
						"status" => "On sale: 1 yes (default), 0 no.",
						"status_buy" => "On purchase: 1 yes (default), 0 no.",
						"status_batch" => "Tracking: 0 none (default), 1 by lot, 2 by serial number.",
						"default_warehouse" => "Default warehouse, by name or rowid."
					]
				],
				'index' => [
					'default_properties' => 'id,ref,label,type,price,price_ttc,tva_tx,status,status_buy',
					'description' => $descriptionlist,
					'params' => [
						'mode' => "0=all (default), 1=products only, 2=services only.",
						'category' => "Rowid of a product category to restrict the list to.",
						'variant_filter' => "0=all (default), 1=products without variants, 2=parents of variants only, 3=variants only.",
						'ids_only' => "true to return only rowids (fast). To know only how many products match, use count=1 instead.",
						'includestockdata' => "1 to add stock_reel / stock_theorique per product (slower; requires the Stock module).",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}}."
					]
				],
				'get' => [
					'description' => $descriptionfetch,
					'get_by' => ['ref' => 'getByRef', 'barcode' => 'getByBarcode'],
					'params' => [
						'id' => "Rowid of the product (use 0 when identifying by ref or barcode).",
						'ref' => "Exact product reference, alternative to id.",
						'barcode' => "Barcode value as printed, alternative to id.",
						'includestockdata' => "1 to load stock_reel, stock_theorique and per-warehouse stock (requires the Stock module).",
						'includesubproducts' => "true to load the kit/BOM components (sub-products).",
						'includeparentid' => "true to add fk_product_parent for a variant.",
						'includetrans' => "true to load multilingual labels/descriptions."
					]
				],
				'getPurchasePrices' => [
					'suffix' => 'purchase_prices_list',
					'description' => "Supplier prices of one product: for each supplier, the supplier reference, minimum quantity, unit purchase price and VAT. Identify the product by id, ref or barcode.",
					'params' => ['id' => "Rowid of the product (use 0 when identifying by ref or barcode).", 'ref' => "Product reference, alternative to id.", 'barcode' => "Product barcode, alternative to id."]
				],
				'getAttributes' => [
					'default_properties' => 'id,ref,label,position',
					'suffix' => 'attributes_list',
					'module' => 'variants',
					'description' => "Variant attributes (e.g. Size, Color) defined in the catalog."
				],
				'getVariants' => [
					'suffix' => 'variants_list',
					'module' => 'variants',
					'description' => "Variants of one parent product.",
					'params' => ['id' => 'Rowid of the PARENT product.', 'includestock' => "1 to add stock data on each variant."]
				],
				'getStock' => [
					'suffix' => 'stock',
					// Needs the Stock module on top of Products: when it is off
					// the tool does not exist, instead of the bare 403 the API
					// method throws.
					'module' => 'stock',
					// Declared so a caller without stock/lire neither sees the
					// tool in tools/list nor hits the API's bare 403; the
					// endpoint's own produit/lire check stays downstream.
					'right' => [['produit', 'lire'], ['stock', 'lire']],
					'description' => "Physical stock of one product: per-warehouse quantities in stock_warehouses (keyed by warehouse rowid, signed qty, with batch detail when lot tracking is on) plus the stock_reel and stock_theorique totals. Answers \"how much of product X do we have\" and \"where is it stored\". Identify the product by rowid — look it up first with api_products_list when only the ref is known.",
					'params' => [
						'id' => "Rowid of the product.",
						'selected_warehouse_id' => "Rowid of a warehouse to return its stock only; omitted for every warehouse."
					]
				]
			]
		];

		// NB: stock inventories have no REST API class in core yet (no api_inventories) —
		// they cannot be bridged until one exists.
		// The REST class documents serves three different file areas, each one
		// exposed as its own group of tools so the model never mixes them: the
		// files of business objects, the free tree of the ECM module, and the
		// public medias of the website module. 'endpoint' names the REST class
		// they all call, 'fixed_params' the arguments forced on the call.
		$uploadParams = [
			'filename' => "Name of the file to create (e.g. 'photo.jpg').",
			'filecontent' => "Content of the file. For a file attached to the current chat, give only its reference (e.g. '@attachment1'), never its content: the reference is resolved into the content on execution. This works only inside the chat session that received the file (an MCP client must instead send the content, base64-encoded with fileencoding='base64'). Omit to create an empty file.",
			'fileencoding' => "'base64' when filecontent is base64-encoded, empty (default) for plain text.",
			'overwriteifexists' => "1 to overwrite a file that already exists with the same name, 0 (default) to fail instead.",
			'createdirifnotexists' => "1 (default) to create the subdirectories when they do not exist, 0 to fail."
		];
		$this->enrichments['documents_objects'] = [
			'endpoint' => 'documents',
			'label' => 'documents attached to business objects',
			'methods' => [
				'getDocumentsListByElement' => [
					'suffix' => 'list',
					'description' => "List the files attached to a business object (invoice, proposal, order, third party, product, project...). Answers \"what files does this invoice have\", \"show the documents of that order\", \"is there anything attached to this third party\". Returns each file name, size, date and a download link, never the content. Give the object by id or by ref; search for it first when neither is known. A draft ref is written in parentheses, like (PROV42): pass it with them. Not for the free directory tree of the DMS (use the api_documents_manual tools) nor for the public medias of the website (use the api_documents_medias tools).",
					'params' => [
						'modulepart' => "Object type: invoice, supplier_invoice, order, supplier_order, propal (proposal), supplier_proposal, shipment, societe (third party), product, contract, ficheinter (intervention), project, project_task, ticket, expensereport, holiday, member, actioncomm (event), category, user.",
						'id' => "Rowid of the object, when known.",
						'ref' => "Reference of the object, when the id is unknown."
					]
				],
				// GET /documents/download of the same REST class: the answer carries
				// the file content base64-encoded, so keep it for small files only.
				'index' => [
					'suffix' => 'download',
					'description' => "Download one file attached to a business object and return its content base64-encoded. Give modulepart (the object type) and original_file, the path relative to that area. List the files of the object with api_documents_objects_list first to learn the path, or build it from the object (e.g. 'FA2401-0001/FA2401-0001.pdf'). Only for small files: the whole content travels in the answer.",
					'params' => [
						'modulepart' => "Object type: same values as api_documents_objects_list modulepart.",
						'original_file' => "Relative path with filename, relative to the area (e.g. 'FA2401-0001/FA2401-0001.pdf')."
					]
				],
				// POST /documents/upload of the same REST class. No 'right' is
				// declared: the API checks the access per modulepart, and no single
				// Dolibarr right covers every area (an invoice needs facture/...).
				'post' => [
					'suffix' => 'upload',
					'description' => "Attach a file to a business object. Give modulepart (the object type), the ref of the object (its directory is derived from it; for a third party or a contact use the rowid instead) and filecontent: the content base64-encoded with fileencoding='base64', or, for a file attached to the current chat, only its reference (e.g. '@attachment1'). The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewUploadDocument',
						'required' => ['filename', 'modulepart', 'ref'],
						'args' => ['filename', 'modulepart']
					],
					'params' => [
						'filename' => $uploadParams['filename'],
						'modulepart' => "Object type: same values as api_documents_objects_list modulepart.",
						'ref' => "Reference of the business object the file is attached to (rowid for a third party or a contact).",
						'filecontent' => $uploadParams['filecontent'],
						'fileencoding' => $uploadParams['fileencoding'],
						'overwriteifexists' => $uploadParams['overwriteifexists']
					]
				]
			]
		];
		$this->enrichments['documents_manual'] = [
			'endpoint' => 'documents',
			'label' => 'documents of the DMS free directory tree',
			'methods' => [
				'getDocumentsListByDirectory' => [
					'suffix' => 'list',
					'module' => 'ecm',
					'fixed_params' => ['modulepart' => 'ecm'],
					'description' => "List the files and subdirectories of a directory of the DMS (ECM module) manual area, the free directory tree where users file documents not linked to a business object. Answers \"what is in the Contracts folder\", \"find the file named agreement\". Returns for each entry its type (dir or file), its path to give to api_documents_manual_download, size, date and a download link, never the content. Start at the root (empty subdir), then go down.",
					'params' => [
						'subdir' => "Directory to list, relative to the root of the DMS manual tree (e.g. 'Contracts/2024'). Empty for the root.",
						'recursive' => "1 to also list the content of the subdirectories, 0 (default) for this directory only.",
						'search' => "Return only the files and directories whose name contains this text.",
						'sortfield' => "Sort on 'name' (default), 'date' or 'size'.",
						'sortorder' => "'asc' (default) or 'desc'."
					]
				],
				'index' => [
					'suffix' => 'download',
					'module' => 'ecm',
					'fixed_params' => ['modulepart' => 'ecm'],
					'description' => "Download one file of the DMS (ECM module) manual area, the free directory tree where users file documents not linked to a business object, and return its content base64-encoded. Give original_file, the path relative to the root of that tree (e.g. 'MyDirectory/MySubDirectory/agreement.pdf'): the path api_documents_manual_list returns. Only for small files: the whole content travels in the answer.",
					'params' => [
						'original_file' => "Relative path with filename, relative to the root of the DMS manual tree (e.g. 'Contracts/2024/agreement.pdf')."
					]
				],
				'post' => [
					'suffix' => 'upload',
					'module' => 'ecm',
					'fixed_params' => ['modulepart' => 'ecm'],
					'description' => "Upload a file into the DMS (ECM module) manual area, the free directory tree where users file documents not linked to a business object. Give subdir (the directory inside the tree, preferably an existing one) and filecontent: the content base64-encoded with fileencoding='base64', or, for a file attached to the current chat, only its reference (e.g. '@attachment1'). The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewUploadDocument',
						'required' => ['filename'],
						'args' => ['filename', 'modulepart']
					],
					'params' => [
						'filename' => $uploadParams['filename'],
						'subdir' => "Directory inside the DMS manual tree (e.g. 'Contracts/2024'). Empty for the root.",
						'filecontent' => $uploadParams['filecontent'],
						'fileencoding' => $uploadParams['fileencoding'],
						'overwriteifexists' => $uploadParams['overwriteifexists'],
						'createdirifnotexists' => $uploadParams['createdirifnotexists']
					]
				]
			]
		];
		// No 'right' declared on medias: the API checks it (website/write to upload).
		$this->enrichments['documents_medias'] = [
			'endpoint' => 'documents',
			'label' => 'public medias of the website module',
			'methods' => [
				'getDocumentsListByDirectory' => [
					'suffix' => 'list',
					'fixed_params' => ['modulepart' => 'medias'],
					'description' => "List the files and subdirectories of a directory of the public medias directory, the files (images, videos, documents) published and reachable from the websites of the website module. Answers \"which images does the website mywebsite use\", \"is there a logo in the medias\". Returns for each entry its type (dir or file), its path to give to api_documents_medias_download, size, date and a download link, never the content. The images of a website are usually in 'image/<website ref>'.",
					'params' => [
						'subdir' => "Directory to list, relative to the medias directory (e.g. 'image/mywebsite'). Empty for the root.",
						'recursive' => "1 to also list the content of the subdirectories, 0 (default) for this directory only.",
						'search' => "Return only the files and directories whose name contains this text.",
						'sortfield' => "Sort on 'name' (default), 'date' or 'size'.",
						'sortorder' => "'asc' (default) or 'desc'."
					]
				],
				'index' => [
					'suffix' => 'download',
					'fixed_params' => ['modulepart' => 'medias'],
					'description' => "Download one file of the public medias directory, the files (images, videos, documents) published and reachable from the websites of the website module, and return its content base64-encoded. Give original_file, the path inside that directory (e.g. 'image/mywebsite/picture.png'): the path api_documents_medias_list returns. Only for small files: the whole content travels in the answer.",
					'params' => [
						'original_file' => "Relative path with filename inside the medias directory (e.g. 'image/mywebsite/picture.png')."
					]
				],
				'post' => [
					'suffix' => 'upload',
					'fixed_params' => ['modulepart' => 'medias'],
					'description' => "Upload a file into the public medias directory, where the images, videos and documents of the websites of the website module are stored: the file becomes publicly reachable. Give subdir (e.g. 'image/mywebsite' for the images of the website mywebsite) and filecontent: the content base64-encoded with fileencoding='base64', or, for a file attached to the current chat, only its reference (e.g. '@attachment1'). The user confirms before anything is written.",
					'write' => [
						'preview' => 'AIPreviewUploadDocument',
						'required' => ['filename', 'subdir'],
						'args' => ['filename', 'modulepart']
					],
					'params' => [
						'filename' => $uploadParams['filename'],
						'subdir' => "Directory inside the medias directory (e.g. 'image/mywebsite' for the images of the website mywebsite).",
						'filecontent' => $uploadParams['filecontent'],
						'fileencoding' => $uploadParams['fileencoding'],
						'overwriteifexists' => $uploadParams['overwriteifexists'],
						'createdirifnotexists' => $uploadParams['createdirifnotexists']
					]
				]
			]
		];

		$this->addReadEndpoints();
		$this->addWritesOnExistingRecords();
		$this->addStatusChanges($this->setupValue('MAIN_USE_ADVANCED_PERMS'));
		$this->addCreateFields();
		// Modules answer last so their enrichment keys can never shadow a core one.
		$this->loadExternalEnrichments();
	}

	/**
	 * Merge endpoint enrichments declared by external modules through the
	 * 'addMcpApiBridgeEnrichments' hook (aimcp context).
	 *
	 * An external module declares the part of the whitelist that core cannot
	 * know: which methods of its own api_*.class.php files are exposed, with
	 * the parameter docs and 'write' blocks they carry. The declaration is
	 * what makes an external endpoint exposed at all — the scan only decides
	 * what is reachable — and a module can never shadow a core entry: keys
	 * already populated here are kept, the module's own are appended.
	 *
	 * Every other layer stays in place for module endpoints: the endpoint is
	 * discovered only while its module is enabled, the tools pass the
	 * per-context allow-lists, their 'right' blocks are checked per call, and
	 * every 'write' goes through the confirmation gate.
	 *
	 * Expected module return (in $this->results of its actions class), nested
	 * under the module name since the results of all modules are merged:
	 *   array('mymodule' => array('endpointkey' => array('label' => ..., 'methods' => array(...))))
	 * where 'endpointkey' is the X of the module's api_X.class.php file.
	 * Optional 'langs' (lang files, e.g. 'mymodule@mymodule'), 'keys', 'synonyms' and 'combines' (see ENDPOINT_CATEGORIES) name the object in a query:
	 * the assistant then sends its tools only when the query names it, as for the core endpoints; 'element' also when its card is open.
	 *
	 * @return void
	 */
	private function loadExternalEnrichments()
	{
		global $hookmanager;
		if (!is_object($hookmanager)) {
			if (!defined('DOL_DOCUMENT_ROOT')) {
				return;	// No Dolibarr bootstrap (unit tests): no module can answer anyway
			}
			require_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($this->db);
		}

		$hookmanager->initHooks(array('aimcp'));

		try {
			$action = '';
			$hookmanager->executeHooks('addMcpApiBridgeEnrichments', array('db' => $this->db, 'user' => $this->user, 'conf' => isset($this->conf) ? $this->conf : null), $this, $action);

			if (!is_array($hookmanager->resArray)) {
				return;
			}

			foreach ($hookmanager->resArray as $moduleEnrichments) {
				if (!is_array($moduleEnrichments)) {
					continue;
				}
				foreach ($moduleEnrichments as $key => $entry) {
					$key = strtolower((string) $key);
					if (isset($this->enrichments[$key]) || !is_array($entry)) {
						continue;	// core entries win; non-array garbage ignored
					}
					if (empty($entry['methods']) || !is_array($entry['methods'])) {
						$entry['methods'] = $this->defaultMethods();
					}
					$this->enrichments[$key] = $entry;
				}
			}
		} catch (\Throwable $e) {
			dol_syslog("[ToolApiBridge] Error during 'addMcpApiBridgeEnrichments' hook execution: ".$e->getMessage(), LOG_ERR);
		}
	}

	/**
	 * Active social contribution types of the country of the company, for the description of the create tool.
	 *
	 * @return string	"CODE: label" separated by "; ", empty if the module is disabled or none is active
	 */
	private function loadSocialContributionTypes()
	{
		global $mysoc;

		if (empty($this->db) || !isModEnabled('tax') || empty($mysoc->country_id)) {
			return '';
		}
		$types = array();
		$sql = "SELECT c.code, c.libelle as label FROM ".$this->db->prefix()."c_chargesociales as c";
		$sql .= " WHERE c.active = 1 AND c.fk_pays = ".((int) $mysoc->country_id);
		$sql .= " ORDER BY c.code ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__." ".$this->db->lasterror(), LOG_ERR);
			return '';
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$types[] = $obj->code.': '.$obj->label;
		}
		$this->db->free($resql);

		return implode('; ', $types);
	}

	/**
	 * Read-only tools the whitelist did not reach yet: new endpoints (bank,
	 * donations, leave, manufacturing, lots, knowledge base, member types,
	 * partnerships, workstations, taxes, currencies, contacts) and the read
	 * methods of endpoints already exposed (stock per warehouse, prices,
	 * time spent, contacts of a document, discounts, tags...). Each REST class
	 * checks its own read right. Salaries, recruitment candidates and event
	 * attendees stay out: they are personal data about people.
	 *
	 * @return void
	 */
	private function addReadEndpoints()
	{
		global $mysoc, $dolibarr_website_allow_custom_php;

		// pagination_data of the list methods, that also accept count=1 to only count the records
		$pagination = "Set to true to get {data, pagination:{total,page,page_count,limit}}. To know only how many records match, use count=1 instead.";
		// pagination_data of the list methods with no parameter count
		$paginationnocount = "Set to true to get {data, pagination:{total,page,page_count,limit}}; use it to know how many records match.";

		$this->enrichments['bankaccounts'] = array(
			'label' => 'bank and cash accounts',
			'element' => 'bank_account',
			'langs' => array('banks'),
			'keys' => array('BankAccount', 'BankAccounts', 'Bank'),
			'synonyms' => array('bank'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,bank,currency_code,clos,courant',
					'description' => "Bank and cash accounts: ref, label, bank, currency. clos: 0 open, 1 closed. courant: 0 savings, 1 current, 2 cash. The current balance of one account is given by api_bankaccounts_get with includebalance=1, the transactions by api_bankaccounts_lines_list."
				),
				'get' => array(
					'description' => "One bank account with its bank details and currency. Set includebalance to 1 to also get its current balance (operations dated in the future excluded) in the field 'balance'.",
					'params' => array(
						'id' => "Rowid of the bank account.",
						'includebalance' => "1 to also return the current balance of the account in the field 'balance', 0 (default) otherwise."
					)
				),
				'getLines' => array(
					'suffix' => 'lines_list',
					'description' => "Transactions of one bank account: date (dateo), value date (datev), amount (signed: positive is money in), label, payment type, reconciliation (rappro 1 when reconciled). Only the most recent 50 are returned: restrict the period with sqlfilters. Here the field names have NO 't.' prefix, e.g. \"(dateo:>=:'2026-01-01')\" or \"(label:like:'%rent%')\".",
					'params' => array('id' => "Rowid of the bank account."),
					// The REST method has no limit: a real account would send its whole history.
					// Oldest first there, so the end is the most recent.
					'max_items' => 50,
					'keep' => 'last'
				)
			)
		);

		$this->enrichments['variouspayments'] = array(
			'label' => 'miscellaneous bank payments',
			'langs' => array('banks'),
			'keys' => array('VariousPayment', 'VariousPayments'),
			'synonyms' => array('various payment'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,datep,datev,sens,amount,type_payment,accountancy_code,fk_account',
					'description' => "Payments recorded directly on a bank account, outside invoices: date (datep), amount, sens (0 money out, 1 money in), label, accounting account.",
					'params' => array('pagination_data' => $pagination)
				),
				'get' => array('description' => "One miscellaneous payment.")
			)
		);

		$this->socialContributionTypes = $this->loadSocialContributionTypes();
		$this->enrichments['socialcontributions'] = array(
			'label' => 'social and fiscal contributions (taxes, charges)',
			'langs' => array('compta'),
			'keys' => array('SocialContribution', 'SocialContributions'),
			'synonyms' => array('social contribution'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,type_label,period,date_ech,amount,paye',
					'description' => "Social and fiscal charges to pay: label, type, period, amount, paye (1 paid). Unpaid ones: sqlfilters \"(t.paye:=:0)\".",
					'params' => array('pagination_data' => $pagination),
					'right' => array('tax', 'charges', 'lire')
				),
				'get' => array(
					'description' => "One social or fiscal charge.",
					'right' => array('tax', 'charges', 'lire')
				),
				'getPayments' => array(
					'suffix' => 'payments_list',
					'description' => "Payments made on one social or fiscal charge.",
					'params' => array('id' => "Rowid of the charge."),
					'right' => array('tax', 'charges', 'lire')
				),
				'getAllPayments' => array(
					'suffix' => 'all_payments',
					'description' => "All payments made on social or fiscal charges, across every charge: payment date, amount, payment reference and the charge each settles.",
					'right' => array('tax', 'charges', 'lire')
				),
				'getPayment' => array(
					'suffix' => 'payment_get',
					'description' => "One payment of a social or fiscal charge, by its payment rowid.",
					'params' => array('pid' => "Rowid of the payment."),
					'right' => array('tax', 'charges', 'lire')
				),
				'post' => array(
					'suffix' => 'create',
					'description' => "Create an unpaid social or fiscal charge (tax, contribution). Give label, type_code, amount, date_ech (due date) and period. The user confirms before anything is written. Codes of type_code (code: label): ".($this->socialContributionTypes !== '' ? $this->socialContributionTypes : 'none active for the country of the company').".",
					'write' => array(
						'preview' => 'AIPreviewCreateSocialContribution',
						'required' => array('label', 'type_code', 'amount', 'date_ech', 'period'),
						'args' => array('label', 'amount'),
						'dates' => array('date_ech', 'period'),
						'right' => array('tax', 'charges', 'creer')
					),
					'params' => array(
						'label' => "Label of the charge.",
						'type_code' => "Code of the type of the charge, one of the codes listed in the description of this tool.",
						'amount' => "Amount to pay.",
						'date_ech' => "Due date YYYY-MM-DD.",
						'period' => "Period the charge relates to, as a date YYYY-MM-DD (usually the end of the period).",
						'fk_account' => "Rowid of the bank account it is planned to be paid from. Optional.",
						'fk_project' => "Rowid of a related project. Optional."
					)
				)
			)
		);

		$this->enrichments['vatdeclarations'] = array(
			'label' => 'VAT declarations and payments',
			'langs' => array('compta', 'main'),
			'keys' => array('VATDeclaration', 'VATDeclarations', 'VATPayment', 'VAT'),
			'synonyms' => array('vat'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,datep,datev,amount,paye',
					'description' => "VAT to pay or refund per period: label, period end (datev), amount, paye (1 paid).",
					'params' => array('pagination_data' => $pagination),
					'right' => array('tax', 'charges', 'lire')
				),
				'get' => array(
					'description' => "One VAT declaration.",
					'right' => array('tax', 'charges', 'lire')
				),
				'getPayments' => array(
					'suffix' => 'payments_list',
					'description' => "Payments made on one VAT declaration.",
					'params' => array('id' => "Rowid of the VAT declaration."),
					'right' => array('tax', 'charges', 'lire')
				),
				'getAllPayments' => array(
					'suffix' => 'all_payments',
					'description' => "All payments made on VAT declarations, across every declaration: payment date, amount, payment reference and the declaration each settles.",
					'right' => array('tax', 'charges', 'lire')
				),
				'getPayment' => array(
					'suffix' => 'payment_get',
					'description' => "One payment of a VAT declaration, by its payment rowid.",
					'params' => array('pid' => "Rowid of the payment."),
					'right' => array('tax', 'charges', 'lire')
				)
			)
		);

		$this->enrichments['donations'] = array(
			'label' => 'donations',
			'element' => 'don',
			'langs' => array('donations'),
			'keys' => array('Donation', 'Donations'),
			'synonyms' => array('donation'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,socid,societe,firstname,lastname,date,amount,fk_project,status',
					'description' => "Donations received: donor, amount, date, project. Statuses (t.fk_statut): 0 draft, 1 validated (promised), 2 paid, -1 canceled.",
					'params' => array(
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5').",
						'pagination_data' => $pagination
					)
				),
				'get' => array('description' => "One donation with its donor, amount and status.")
			)
		);

		$this->enrichments['holidays'] = array(
			'label' => 'leave requests (holidays, days off)',
			'element' => 'holiday',
			'langs' => array('holiday'),
			'keys' => array('Holiday', 'Holidays', 'Leave'),
			'synonyms' => array('leave', 'holiday'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,fk_user,fk_type,date_debut,date_fin,halfday,status',
					'description' => "Leave requests of employees: fk_user (the employee, a USER rowid), date_debut / date_fin (start / end), leave type (fk_type). Statuses (t.statut): 1 draft, 2 waiting for approval, 3 approved, 4 canceled, 5 refused. Who is off on a day: approved ones with sqlfilters \"(t.date_debut:<=:'YYYY-MM-DD') AND (t.date_fin:>=:'YYYY-MM-DD')\".",
					'params' => array(
						'user_ids' => "Comma-separated user rowids to restrict to the requests of these employees.",
						'pagination_data' => $pagination
					),
					// The reason of a leave is free text, sometimes medical: it stays here.
					'drop_fields' => array('description', 'note_private', 'note_public')
				),
				'get' => array(
					'description' => "One leave request with its employee, dates, type and status.",
					'drop_fields' => array('description', 'note_private', 'note_public')
				)
			)
		);

		$this->enrichments['boms'] = array(
			'label' => 'bills of materials (BOM)',
			'element' => 'bom',
			'langs' => array('mrp'),
			'keys' => array('BillOfMaterials', 'Bom', 'BOM'),
			'synonyms' => array('bom'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,bomtype,fk_product,qty,total_cost,status',
					'description' => "Bills of materials: ref, label, the product it makes (fk_product), quantity made. Statuses (t.status): 0 draft, 1 validated, 9 canceled. The components are in api_boms_lines_list."
				),
				'get' => array('description' => "One bill of materials."),
				'getLines' => array(
					'suffix' => 'lines_list',
					'description' => "Components of one bill of materials: product, quantity, efficiency.",
					'params' => array('id' => "Rowid of the bill of materials.")
				)
			)
		);

		$this->enrichments['mos'] = array(
			'label' => 'manufacturing orders (MO)',
			'element' => 'mo',
			'langs' => array('mrp'),
			'keys' => array('ManufacturingOrder', 'MOs'),
			'synonyms' => array('manufacturing order'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,mrptype,fk_product,fk_bom,qty,socid,date_start_planned,date_end_planned,status',
					'description' => "Manufacturing orders: ref, product to make (fk_product), quantity, bill of materials (fk_bom), planned dates. Statuses (t.status): 0 draft, 1 validated (to produce), 2 in progress, 3 produced, 9 canceled."
				),
				'get' => array('description' => "One manufacturing order with what it consumes and produces.")
			)
		);

		$this->enrichments['productlots'] = array(
			'label' => 'product lots and serial numbers',
			'langs' => array('productbatch'),
			'keys' => array('Batch'),
			'synonyms' => array('lot', 'batch', 'serial'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,batch,fk_product,eatby,sellby,manufacturing_date',
					'description' => "Lots and serial numbers of products: batch (the number), fk_product, eat-by date (eatby), sell-by date (sellby). Lots of one product: sqlfilters \"(t.fk_product:=:ID)\".",
					'params' => array('pagination_data' => $pagination)
				),
				'get' => array('description' => "One lot or serial number with its dates.")
			)
		);

		$this->enrichments['workstations'] = array(
			'label' => 'workstations (manufacturing)',
			'langs' => array('mrp'),
			'keys' => array('Workstation', 'Workstations'),
			'synonyms' => array('workstation'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,label,type,nb_operators_required,thm_operator_estimated,thm_machine_estimated,status',
					'description' => "Workstations used in manufacturing: ref, label, type, hourly costs."
				),
				'get' => array(
					'description' => "One workstation, by its rowid (id) or by its exact reference (ref).",
					'get_by' => array('ref' => 'getByRef'),
					'params' => array('id' => "Rowid of the workstation (use 0 when identifying by ref).", 'ref' => "Exact workstation reference, alternative to id.")
				)
			)
		);

		$this->enrichments['knowledgemanagement'] = array(
			'label' => 'knowledge base articles',
			'element' => 'knowledgerecord',
			'synonyms' => array('knowledge'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,question,answer,lang,status',
					'description' => "Knowledge base articles: ref, question, answer, language. Statuses (t.status): 0 draft, 1 validated, 9 canceled. Search the question with sqlfilters \"(t.question:like:'%word%')\".",
					'params' => array(
						'category' => "Rowid of a knowledge category to restrict the list to.",
						'pagination_data' => $pagination
					)
				),
				'get' => array('description' => "One knowledge base article with its question and answer.")
			)
		);

		$this->enrichments['memberstypes'] = array(
			'label' => 'member types',
			'langs' => array('members'),
			'keys' => array('MemberType', 'MembersTypes'),
			'synonyms' => array('member type'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,label,subscription,amount,caneditamount,duration,vote,status',
					'description' => "Types of members: label, whether a subscription is due, its amount and duration."
				),
				'get' => array('description' => "One member type.")
			)
		);

		$this->enrichments['partnerships'] = array(
			'label' => 'partnerships',
			'langs' => array('partnership'),
			'keys' => array('Partnership', 'Partnerships'),
			'synonyms' => array('partner', 'partnership'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,ref,type_label,fk_soc,fk_member,date_partnership_start,date_partnership_end,status',
					'description' => "Partnerships with third parties or members: type, dates. Statuses (t.status): 0 draft, 1 validated, 2 approved, 3 refused, 9 canceled."
				),
				'get' => array('description' => "One partnership.")
			)
		);

		$this->enrichments['multicurrencies'] = array(
			'label' => 'currencies and exchange rates',
			'langs' => array('main'),
			'keys' => array('Currency'),
			'synonyms' => array('currency'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,code,name,rate',
					'description' => "Currencies in use, with their code and current rate."
				),
				'get' => array(
					'description' => "One currency, by its rowid (id) or by its ISO code (code, e.g. 'USD').",
					'get_by' => array('code' => 'getByCode'),
					'params' => array('id' => "Rowid of the currency (use 0 when identifying by code).", 'code' => "ISO code of the currency, alternative to id.")
				),
				'getRates' => array(
					'suffix' => 'rates',
					'description' => "Exchange rates of one currency, the most recent 30.",
					'params' => array('id' => "Rowid of the currency."),
					'max_items' => 30,
					'keep' => 'first'
				)
			)
		);

		// Websites of the website module, with their pages and blog posts. The page content is
		// left out of the lists (it can be large): read one page with api_websites_pages_get (by the page rowid only).
		// PHP code in pages can be added or changed through the API only if $dolibarr_website_allow_custom_php is 3.
		$websitephpallowed = (!empty($dolibarr_website_allow_custom_php) && (int) $dolibarr_website_allow_custom_php >= 3);
		$websitephpcreate = ($websitephpallowed ? "PHP code (<?php ... ?>) only if the user has the permission to edit PHP content" : "no PHP code");
		$websitephprule = ($websitephpallowed ? "PHP blocks (<?php ... ?>) can be added or changed only if the user has the permission to edit PHP content, and dangerous PHP functions are refused." : "PHP blocks (<?php ... ?>) of the current content must stay unchanged, or the change is refused.");
		$websitephpcontent = ($websitephpallowed ? "PHP code (<?php ... ?>) is allowed only if the user has the permission to edit PHP content." : "Never add or change PHP code: keep the existing PHP blocks (<?php ... ?>) exactly as they are.");
		$this->enrichments['websites'] = array(
			'label' => 'websites (website module)',
			'element' => 'websitepage',
			'langs' => array('main'),
			'keys' => array('WebSite'),
			'synonyms' => array('website', 'webpage', 'blog'),
			'methods' => array(
				'index' => array(
					'description' => "Websites built with the website module: ref, description, main language, virtual host, home page (fk_default_home). Statuses (t.status): 0 offline, 1 online.",
					'default_properties' => 'id,ref,description,lang,otherlang,status,virtualhost'
				),
				'get' => array(
					'description' => "One website, by its rowid (id) or by its exact reference (ref).",
					'get_by' => array('ref' => 'getByRef'),
					'params' => array('id' => "Rowid of the website (use 0 when identifying by ref).", 'ref' => "Exact website reference, alternative to id.")
				),
				'indexAllPages' => array(
					'suffix' => 'pages_list',
					'description' => "Pages of all websites: fk_website (rowid of the website), pageurl (alias), title, type_container ('page', 'blogpost', 'menu', 'other', 'header', 'footer'...), lang, status (0 offline, 1 online). Blog posts are the pages with type_container 'blogpost'. Pages of one website: sqlfilters \"(t.fk_website:=:1)\". Blog posts: sqlfilters \"(t.type_container:=:'blogpost')\". To read one page or blog post known by its number, use api_websites_pages_get instead.",
					'default_properties' => 'id,fk_website,pageurl,title,description,type_container,lang,status,date_creation,author_alias'
				),
				'getPageById' => array(
					'suffix' => 'pages_get',
					'description' => "Read one page or blog post of a website, with its HTML content, by the rowid of the page.",
					'params' => array('pageid' => "Rowid of the page or blog post.")
				),
				'postPage' => array(
					'suffix' => 'pages_create',
					'description' => "Create a page (type_container 'page') or a blog post (type_container 'blogpost') in a website. Give id (rowid of the website, or its exact ref), pageurl (alias, only a-z, 0-9, - and _), title and content (HTML, put inside a <section> tag, ".$websitephpcreate."). A blog post gets the header and footer of its language (or else of the main language of the website) found automatically; give header and/or footer (alias of a page of type 'header' or 'footer' of the website) only to choose them, never inside content. It is created offline (status 0) unless status 1 is given. The user confirms before anything is written.",
					'write' => array(
						'preview' => 'AIPreviewCreateWebsitePage',
						'required' => array('id', 'pageurl', 'title'),
						'object' => 'WebsitePage',
						'args' => array('title', 'pageurl', 'id'),
						'args_objects' => array('id' => 'Website'),
						'right' => array('website', 'write')
					),
					'params' => array(
						'id' => "Rowid of the website, or its exact ref.",
						'pageurl' => "Alias of the page, used in its URL: only a-z, 0-9, - and _.",
						'title' => "Title of the page.",
						'type_container' => "Kind of page: 'page' (default) or 'blogpost' for an article of a blog.",
						'content' => "HTML content of the page, inside a <section> tag. ".dol_ucfirst($websitephpcreate).".",
						'description' => "Short description (meta description), 255 characters max.",
						'keywords' => "Keywords, separated by commas.",
						'lang' => "Language code of the page, e.g. 'en' or 'fr'. Omit for the website language.",
						'author_alias' => "Name of the author to show.",
						'status' => "0 offline (default), 1 online.",
						'header' => "Alias (pageurl) of a page of type 'header' of the website, included at the top of the page instead of the one found automatically. Pages of type header: api_websites_pages_list with sqlfilters \"(t.type_container:=:'header')\". Omit it to keep the automatic one.",
						'footer' => "Alias (pageurl) of a page of type 'footer' of the website, included at the bottom of the page instead of the one found automatically. Pages of type footer: api_websites_pages_list with sqlfilters \"(t.type_container:=:'footer')\". Omit it to keep the automatic one."
					)
				),
				'putPage' => array(
					'suffix' => 'pages_update',
					'description' => "Change fields of an existing page or blog post of a website. Give 'pageid' (rowid of the page, from api_websites_pages_list) and ONLY the fields to change, with their new value: title, description, keywords, content, lang, author_alias, status. To change only parts of the content (move, add, remove or fix elements), read the page first with api_websites_pages_get, then give content_replacements: a list of {old, new} applied in order in ONE call, where 'old' is an exact fragment of the content (long enough to be found only once) and 'new' its replacement (empty to remove it). To MOVE an element, give 2 replacements in the same call: one that removes it, one that adds it at its new place. Do not send the whole content for that. Give 'content' only to replace the whole content (HTML, inside a <section> tag). Never give both. ".$websitephprule." The alias (pageurl) cannot be changed here. The user confirms before anything is written.",
					'write' => array(
						'kind' => 'update',
						'preview' => 'AIPreviewChangeRecord',
						'object' => 'WebsitePage',
						'label' => 'website page',
						'target' => 'pageid',
						'lookup' => '',
						// The website of the page is read from the page itself
						'target_parent' => array('id' => 'fk_website'),
						'fields' => array('title', 'description', 'keywords', 'content', 'content_replacements', 'lang', 'author_alias', 'status'),
						// Fields given as a list of objects instead of a string
						'list_fields' => array('content_replacements' => array(
							'old' => array('type' => 'string', 'description' => 'Exact fragment of the content to replace, found only once.'),
							'new' => array('type' => 'string', 'description' => 'Replacement, empty to remove the fragment.')
						)),
						'required' => array('pageid'),
						'right' => array('website', 'write')
					),
					'params' => array(
						'pageid' => "Rowid of the page to change.",
						'id' => "Rowid of the website of the page. Optional: it is found from the page.",
						'title' => "New title of the page.",
						'description' => "New short description (meta description), 255 characters max.",
						'keywords' => "New keywords, separated by commas.",
						'content' => "New full HTML content of the page, inside a <section> tag. ".$websitephpcontent,
						'content_replacements' => "Partial changes of the content, applied in order in one call (all or nothing): list of {\"old\": exact fragment of the current content copied character for character and found only once, \"new\": its replacement, empty string to remove it}. To move an element: [{\"old\": element, \"new\": \"\"}, {\"old\": fragment where to put it, \"new\": same fragment + element}]. Never with content. ".($websitephpallowed ? "PHP code allowed only with the permission to edit PHP content." : "Never add or change PHP code."),
						'lang' => "New language code of the page, e.g. 'en' or 'fr'.",
						'author_alias' => "New name of the author to show.",
						'status' => "0 offline, 1 online."
					)
				)
			)
		);

		// Mass emailings. Only the content of drafts is written: validation, recipients, deletion and sending stay in the hands of the user.
		$mailingfrom = $this->setupValue('MAILING_EMAIL_FROM');
		$mailingfields = array(
			'title' => "Internal title of the emailing, not seen by the recipients.",
			'sujet' => "Subject of the email.",
			'body' => "Body of the email, in HTML or plain text. Scripts and javascript events are removed. It may contain substitution variables such as __FIRSTNAME__ or __LASTNAME__.",
			'email_from' => "Email address of the sender.",
			'email_replyto' => "Email address for the replies.",
			'email_errorsto' => "Email address that receives the delivery errors."
		);
		$this->enrichments['mailings'] = array(
			'label' => 'mass emailings',
			'element' => 'mailing',
			'langs' => array('mails'),
			'keys' => array('Mailing', 'EMailings'),
			'synonyms' => array('mailing', 'emailing', 'mass email', 'newsletter'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,title,sujet,status,email_from,nbemail,date_creation,date_envoi',
					'description' => "Mass emailings: title, subject (sujet), sender, number of recipients (nbemail). Statuses: 0 draft, 1 validated, 2 sent partially, 3 sent completely. In sqlfilters the title is t.titre and the status is t.statut, e.g. \"(t.titre:like:'%news%') AND (t.statut:=:0)\". Other useful fields: t.sujet, t.date_creation, t.date_envoi (sending date).",
					'params' => array(
						'fk_projects' => "Rowids of projects, separated by commas, to restrict the list to their emailings.",
						'pagination_data' => "Set to true to get {data, pagination:{total,page,page_count,limit}} instead of a bare list."
					),
					'right' => array('mailing', 'lire')
				),
				'get' => array(
					'description' => "One mass emailing, with its body, by its rowid.",
					'params' => array('id' => "Rowid of the mass emailing."),
					'right' => array('mailing', 'lire')
				),
				'post' => array(
					'suffix' => 'create',
					'description' => "Create a DRAFT mass emailing. Give title, sujet (subject) and body (HTML or plain text). It has no recipient and nothing is validated or sent: the user does it in Dolibarr. The user confirms before anything is written.",
					'write' => array(
						'preview' => 'AIPreviewCreateMailing',
						'required' => ($mailingfrom === '' ? array('title', 'sujet', 'body', 'email_from') : array('title', 'sujet', 'body')),
						'object' => 'Mailing',
						'args' => array('title', 'sujet'),
						'defaults' => ($mailingfrom === '' ? array() : array('email_from' => $mailingfrom)),
						'right' => array('mailing', 'creer')
					),
					'params' => array_merge($mailingfields, array('email_from' => "Email address of the sender.".($mailingfrom === '' ? '' : " Omit for the default sender of the setup.")))
				),
				'put' => $this->updateMethod('mass emailing', 'Mailing', array('mailing', 'creer'), $mailingfields, '')
			)
		);
		// Once validated, an emailing may be being sent: its content is changed only on a draft
		$this->enrichments['mailings']['methods']['put']['description'] .= " Only a DRAFT can be changed.";
		$this->enrichments['mailings']['methods']['put']['write']['states'] = array(0);
		$this->enrichments['mailings']['methods']['put']['write']['state_error'] = 'AIWriteMailingNotDraft';

		// Contacts (people of third parties), read side.
		$this->enrichments['contacts'] = array(
			'label' => 'contacts (people of third parties)',
			'element' => 'contact',
			'fields' => self::CONTACT_FIELDS,
			'langs' => array('companies'),
			'keys' => array('Contact', 'Contacts'),
			'synonyms' => array('contact'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,firstname,lastname,poste,email,phone_pro,phone_mobile,socid,statut',
					'description' => "Contacts are the people of a third party. Contacts of one third party: thirdparty_ids. Search by name with sqlfilters on t.lastname or t.firstname. statut: 1 active, 0 inactive.",
					'params' => array(
						'thirdparty_ids' => "Comma-separated third-party rowids to restrict to (e.g. '1,5').",
						'pagination_data' => $pagination
					)
				),
				'get' => array(
					'description' => "One contact with name, job title, phones, email and third party, by its rowid (id) or by its exact email address (email).",
					'get_by' => array('email' => 'getByEmail'),
					'params' => array('id' => "Rowid of the contact (use 0 when identifying by email).", 'email' => "Exact email address of the contact, alternative to id."),
					// The REST method by email returns an empty contact when several share the address.
					'needs_id' => "No single contact has this email (none, or several): search with api_contacts_list and sqlfilters on t.email."
				),
				'getCategories' => array(
					'suffix' => 'categories_list',
					'description' => "Tags (categories) of one contact.",
					'params' => array('id' => "Rowid of the contact.")
				)
			)
		);

		// Object links (llx_element_element): which record is linked to which.
		// Rights are dynamic - the REST class checks lire/read on the module of
		// EACH side of the link - so everything is enforced downstream. The
		// write side (create/delete links) needs rights on both element types
		// too and is left for a follow-up.
		$this->enrichments['objects_links'] = array(
			'endpoint' => 'objectlinks',
			'label' => 'links between records',
			'methods' => array(
				'getById' => array(
					'suffix' => 'get',
					'description' => "One object link: the pair it joins, (fk_source, sourcetype) to (fk_target, targettype). Give its rowid (id), or, to know whether two records are linked, the rowid and element type of each side (fk_source, sourcetype, fk_target, targettype). Answers 'is invoice X linked to proposal Y'. Element types are names like 'propal' (proposal), 'commande' (customer order), 'facture' (customer invoice), 'contrat', 'project', 'task', 'ticket', 'actioncomm' (agenda event), 'subscription' (membership), 'shipping', 'reception'.",
					'get_by' => array('fk_source' => 'getByValues'),
					'params' => array(
						'id' => "Rowid of the object link (use 0 when identifying by the two linked records).",
						'fk_source' => "Rowid of the record the link starts from.",
						'sourcetype' => "Element type of the source record (e.g. 'propal', 'facture', 'project').",
						'fk_target' => "Rowid of the record the link points to.",
						'targettype' => "Element type of the target record (e.g. 'commande', 'task', 'ticket').",
						'relationtype' => "Relation qualifier, usually left empty."
					)
				)
			)
		);

		// Users (staff accounts) and their groups, read side. Lookups by id,
		// login, email and self stay downstream-gated so a user may still read
		// his own record without the user/user/lire right. Write side (user
		// creation, password, group assignment) is left out on purpose.
		$this->enrichments['users'] = array(
			'label' => 'users (staff accounts) and user groups',
			'langs' => array('main'),
			'keys' => array('User', 'Users', 'Group'),
			'synonyms' => array('user', 'employee'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,login,firstname,lastname,email,job,statut,admin,employee',
					'description' => "Users of the ERP (staff accounts): login, name, email, job, employee flag. statut: 1 active, 0 inactive. Search by name with sqlfilters on t.lastname, t.firstname or t.login. Useful when you need the rowid of a user to assign him somewhere (project, task, ticket).",
					'params' => array(
						'user_ids' => "Comma-separated user rowids to restrict to (e.g. '1,5').",
						'category' => "Rowid of a user category (tag) to restrict to its members."
					),
					'right' => array('user', 'user', 'lire')
				),
				'get' => array(
					'description' => "One user with login, name, email, phones, job and status, by its rowid (id), by its exact login (login) or by its exact email address (email). Set includegroups=1 to also get the groups he belongs to. For the user currently connected ('who am I', 'my email', 'my permissions'), set id to 'me'.",
					'get_by' => array('login' => 'getByLogin', 'email' => 'getByEmail'),
					'id_me' => true,
					'params' => array(
						'id' => "Rowid of the user, or 'me' for the user currently connected (use 0 when identifying by login or email).",
						'login' => "Exact login of the user, alternative to id.",
						'email' => "Exact email address of the user, alternative to id.",
						'includepermissions' => "1 to also load his permission set (heavy, default 0).",
						'includegroups' => "1 to also load the groups the user belongs to, in user_group_list (default 0)."
					)
				),
				'listGroups' => array(
					'default_properties' => 'id,name,note_private',
					'suffix' => 'groups_list',
					'description' => "All user groups (e.g. administrators, sales): name, note. Members of one group come from api_users_group_get with load_members=1.",
					'params' => array(
						'group_ids' => "Comma-separated group rowids to restrict to (e.g. '1,5')."
					)
				),
				'infoGroups' => array(
					'suffix' => 'group_get',
					'description' => "One user group: name, note; set load_members=1 to include its members.",
					'params' => array('group' => "Rowid of the user group.", 'load_members' => "1 to include the members of the group (default 0).", 'includepermissions' => "1 to also load its permission set (heavy, default 0).")
				)
			)
		);

		// Local tax payments (llx_localtax): country-specific extra taxes
		// recorded by the company (RE/IRPF in Spain, empty elsewhere). The
		// records are entity-scoped, not country-scoped, so no country
		// filter applies; the tools are registered only when the company
		// country actually uses local taxes, the table is empty otherwise.
		// Write side is left out on purpose.
		if (is_object($mysoc) && $mysoc->useLocalTax(0)) {
			$this->enrichments['localtaxes'] = array(
				'label' => 'local tax payments (second/third country taxes)',
				'methods' => array(
					'index' => array(
						'default_properties' => 'id,ltt,label,amount,datep,datev,paymenttype,rappro',
						'description' => "Local tax payments recorded by the company (country-specific extra taxes, e.g. RE and IRPF in Spain). ltt: 1 = localtax1, 2 = localtax2. datep = payment date, datev = value date, rappro = 1 when bank-reconciled. Search with sqlfilters on t.label or t.amount (e.g. \"(t.datep:>=:'20250101')\").",
						'params' => array('pagination_data' => $pagination),
						'right' => array('tax', 'charges', 'lire')
					),
					'get' => array(
						'description' => "One local tax payment by its rowid: type (ltt), label, amount, dates and bank reconciliation state.",
						'params' => array('id' => "Rowid of the local tax payment."),
						'right' => array('tax', 'charges', 'lire')
					)
				)
			);
		}

		// Cron jobs (llx_cronjob): read side, plus run which launches a job
		// already defined by an admin. post/put stay out on purpose: they can
		// edit command, classesname, methodename and params, which is arbitrary
		// code execution as the web user — not a power the bridge should hand
		// to a model, even behind a confirmation. delete stays out too.
		$this->enrichments['cronjobs'] = array(
			'label' => 'scheduled cron jobs',
			'synonyms' => array('cron', 'scheduled job'),
			'methods' => array(
				'index' => array(
					'default_properties' => 'id,label,jobtype,module_name,command,classesname,methodename,frequency,unitfrequency,status,datelastrun,datenextrun,lastresult,nbrun',
					'description' => "Scheduled cron jobs: label, what they run (jobtype 'method' = a PHP method on a class, 'command' = a CLI command), schedule as frequency + unitfrequency (unit in seconds or 'd'/'m'), status (0 disabled, 1 enabled, 2 archived), last/next run dates and last result. Filter by status with the status parameter (1 = enabled only). Search with sqlfilters on t.label or t.module_name.",
					'params' => array(
						'status' => "Filter on status: 0 disabled, 1 enabled, 2 archived, -1 (default) all.",
						'pagination_data' => $pagination
					),
					'right' => array('cron', 'read')
				),
				'get' => array(
					'description' => "One cron job with its full definition, schedule, last output and result.",
					'params' => array('id' => "Rowid of the cron job."),
					'right' => array('cron', 'read')
				),
				'run' => array(
					'suffix' => 'run',
					'description' => "Run a cron job now, as the Run button of the cron list does. The job was defined by an administrator; only admin users may launch it. The user confirms before anything is executed.",
					'write' => array(
						'kind' => 'action',
						'preview' => 'AIPreviewRunCronjob',
						'object' => 'Cronjob',
						'label' => 'cron job',
						'target' => 'id',
						'args' => array('id'),
						'right' => array('cron', 'write')
					),
					'params' => array('id' => "Rowid of the cron job to run.")
				)
			)
		);

		// Own group calling the REST class of projects, so the tool is named api_project_tasks_timespent_list
		$this->enrichments['project_tasks_timespent'] = array(
			'endpoint' => 'projects',
			'label' => 'time spent on project tasks',
			'langs' => array('projects'),
			'keys' => array('Task', 'TimeSpent', 'Tasks'),
			'synonyms' => array('task', 'timesheet', 'time spent'),
			'methods' => array(
				'listTimespent' => array(
					'default_properties' => 'project_id,project_ref,project_title,task_id,task_ref,task_label,soc_name,fk_user,user_firstname,user_lastname,element_datehour,element_duration,time_note',
					'suffix' => 'list',
					'description' => "Time spent records, one per line: project, task, user, date (element_datehour), duration in seconds (element_duration, sum it for a total) and note. Restrict with thirdparty_ids or sqlfilters: one project with \"(p.rowid:=:ID)\", one task with \"(t.rowid:=:ID)\", one user with \"(et.fk_user:=:ID)\", a period with \"(et.element_datehour:>=:'2026-01-01')\".",
					'params' => array('thirdparty_ids' => "Comma-separated third-party rowids.", 'pagination_data' => $pagination)
				)
			)
		);

		// Read methods of endpoints already exposed.
		$more = array(
			'warehouses' => array(
				'listProducts' => array(
					'default_properties' => 'id,ref,label,type,price,price_ttc,stock_reel,stock_warehouse,status,status_buy',
					'suffix' => 'products_list',
					'description' => "Products stored in one warehouse, with their stock there when includestockdata=1. Answers \"what is in warehouse X\".",
					'params' => array('id' => "Rowid of the warehouse.", 'includestockdata' => "1 to add the stock of each product.", 'pagination_data' => $paginationnocount)
				)
			),
			'products' => array(
				'getSubproducts' => array(
					'suffix' => 'subproducts',
					// Only when the kit (virtual product) feature is on
					'setup' => array('PRODUIT_SOUSPRODUITS'),
					'description' => "Components of a kit (virtual product): each sub-product with its quantity.",
					'params' => array('id' => "Rowid of the kit product.")
				),
				'getCustomerPricesPerSegment' => array(
					'suffix' => 'prices_per_segment',
					// Only in that price mode: elsewhere the REST method refuses.
					'setup' => array('PRODUIT_MULTIPRICES', 'PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES'),
					'description' => "Selling prices of one product per price level (segment), when several price levels are used.",
					'params' => array('id' => "Rowid of the product.")
				),
				'getCustomerPricesPerCustomer' => array(
					'suffix' => 'prices_per_customer',
					'setup' => array('PRODUIT_CUSTOMER_PRICES', 'PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES'),
					'description' => "Selling prices of one product negotiated per customer, when customer prices are used.",
					'params' => array('id' => "Rowid of the product.", 'thirdparty_id' => "Rowid of one customer to restrict to.")
				),
				'getCustomerPricesPerQuantity' => array(
					'suffix' => 'prices_per_quantity',
					'setup' => array('PRODUIT_CUSTOMER_PRICES_BY_QTY'),
					'description' => "Selling prices of one product by quantity, when prices by quantity are used.",
					'params' => array('id' => "Rowid of the product.")
				),
				'getSupplierProducts' => array(
					'suffix' => 'supplier_products_list',
					'description' => "Products with their supplier prices: for each, the suppliers that sell it, their reference and price. Restrict to one supplier with 'supplier'.",
					'params' => array('supplier' => "Rowid of one supplier to restrict to.", 'mode' => "0 all, 1 products only, 2 services only.", 'category' => "Rowid of a product category.")
				),
				'getCategories' => array(
					'suffix' => 'categories_list',
					'description' => "Tags (categories) of one product.",
					'params' => array('id' => "Rowid of the product.")
				)
			),
			'projects' => array(
				'getContacts' => array(
					'suffix' => 'contacts_list',
					'description' => "People of one project: internal users and external contacts, with their role (project leader, contributor...).",
					'params' => array('id' => "Rowid of the project.", 'type' => "'internal' or 'external' to restrict, empty for both.")
				)
			),
			'orders' => array(
				'getOrderShipments' => array(
					'suffix' => 'shipments_list',
					'description' => "Shipments made for one sale order, with what each shipped.",
					'params' => array('id' => "Rowid of the sale order.")
				),
				'getContacts' => array(
					'suffix' => 'contacts_list',
					'description' => "Contacts of one sale order with their role (billing, shipping, follow-up...).",
					'params' => array('id' => "Rowid of the sale order.", 'type' => "Role code to restrict to, e.g. BILLING, SHIPPING, CUSTOMER.")
				)
			),
			'proposals' => array(
				'getContacts' => array(
					'suffix' => 'contacts_list',
					'description' => "Contacts of one commercial proposal with their role.",
					'params' => array('id' => "Rowid of the proposal.", 'type' => "Role code to restrict to.")
				)
			),
			'invoices' => array(
				'getContacts' => array(
					'suffix' => 'contacts_list',
					'description' => "Contacts of one customer invoice with their role.",
					'params' => array('id' => "Rowid of the invoice.", 'type' => "Role code to restrict to.")
				),
				'indexTemplateInvoices' => array(
					'default_properties' => 'id,title,socid,frequency,unit_frequency,date_when,date_last_gen,nb_gen_done,nb_gen_max,suspended,total_ht,total_ttc',
					'suffix' => 'templates_list',
					'description' => "Recurring invoice templates: customer, frequency, next generation date, amounts. Set withLines=false for lists.",
					'params' => array('thirdparty_ids' => "Comma-separated third-party rowids.", 'withLines' => "false to omit the lines.", 'pagination_data' => $pagination)
				),
				'getTemplateInvoice' => array(
					'suffix' => 'template_get',
					'description' => "One recurring invoice template with its lines and frequency.",
					'params' => array('id' => "Rowid of the template.")
				)
			),
			'supplier_invoices' => array(
				'getPayments' => array(
					'suffix' => 'payments_list',
					'description' => "Payments already made on one supplier invoice: amount, date, payment mode, bank account.",
					'params' => array('id' => "Rowid of the supplier invoice.")
				)
			),
			'expensereports' => array(
				'getAllPayments' => array(
					'suffix' => 'payments_list',
					'description' => "Payments of expense reports: amount, date, payment mode."
				)
			),
			'interventions' => array(
				'getContacts' => array(
					'suffix' => 'contacts_list',
					'description' => "Contacts of one intervention with their role.",
					'params' => array('id' => "Rowid of the intervention.", 'type' => "Role code to restrict to.")
				)
			),
			'thirdparties' => array(
				'getFixedAmountDiscounts' => array(
					'suffix' => 'discounts_list',
					'description' => "Fixed-amount discounts and credits of one third party: available, or already used on an invoice.",
					'params' => array('id' => "Rowid of the third party.", 'mode' => "'customer' (default) or 'supplier'.", 'filter' => "'none' (all), 'available' or 'used'.")
				),
				'getSalesRepresentatives' => array(
					'suffix' => 'sales_representatives_list',
					'description' => "Sales representatives (users) following one third party.",
					'params' => array('id' => "Rowid of the third party.", 'mode' => "0 full records, 1 rowids only.")
				),
				'getCategories' => array(
					'suffix' => 'categories_list',
					'description' => "Customer tags (categories) of one third party.",
					'params' => array('id' => "Rowid of the third party.")
				)
			),
			'categories' => array(
				'getListForObject' => array(
					'suffix' => 'of_object_list',
					'description' => "Tags (categories) of any object: give its rowid and type.",
					'params' => array('id' => "Rowid of the object.", 'type' => "Its type: 'product', 'customer', 'supplier', 'contact', 'member', 'project', 'user', 'warehouse', 'actioncomm', 'ticket'.")
				)
			),
			'members' => array(
				// One tool for both statistics: per year, or per month of the year when one is given
				'getNbByYear' => array(
					'suffix' => 'stats',
					'description' => "Number of new members: per year, or per month of one year when 'year' is given.",
					'get_by' => array('year' => 'getNbByMonth'),
					'params' => array(
						'year' => "Year, e.g. 2026, to get the count per month of this year. Omit it to get the count per year.",
						'format' => "Only with year. Label of each month: 1 (default) month number, 0 translated month name, 2 first letter of the month."
					),
					// Month numbers: the translated labels are meant for a graph, not for a model
					'param_defaults' => array('format' => 1)
				),
				// One tool for both statistics: per year, or per month of the year when one is given
				'getAmountByYear' => array(
					'suffix' => 'subscriptions_stats',
					'description' => "Amount of the subscriptions of members: per year (with the number of subscriptions, the total, the average and the change in % from the year before), or per month of one year when 'year' is given.",
					'get_by' => array('year' => 'getAmountByMonth'),
					'params' => array(
						'year' => "Year, e.g. 2026, to get the amount per month of this year. Omit it to get the amounts per year.",
						'format' => "Only with year. Label of each month: 1 (default) month number, 0 translated month name, 2 first letter of the month."
					),
					// Month numbers: the translated labels are meant for a graph, not for a model
					'param_defaults' => array('format' => 1)
				)
			)
		);
		foreach ($more as $key => $methods) {
			if (!isset($this->enrichments[$key])) {
				continue;
			}
			foreach ($methods as $method => $meta) {
				$this->enrichments[$key]['methods'][$method] = $meta;
			}
		}
	}

	/**
	 * Enrichment of the postLine method of a document (order, proposal, invoice,
	 * and their supplier counterparts): add ONE line to an existing draft.
	 *
	 * @param  string                $label      Document name, as the model reads it (e.g. 'sale order').
	 * @param  string                $lookupTool Tool to find the rowid when only the ref is known.
	 * @param  string                $class      Business class of the document.
	 * @param  string[]              $right      Right needed to write.
	 * @param  bool                  $buy        True for a supplier document: purchase price and VAT.
	 * @param  array<string,string>  $rename     Line fields the REST endpoint names differently.
	 * @param  array<string,mixed>   $defaults   Line fields always sent, unless given.
	 * @return array<string,mixed>               Method enrichment.
	 */
	private function addLineMethod($label, $lookupTool, $class, array $right, $buy = false, array $rename = array(), array $defaults = array())
	{
		if (substr($lookupTool, -7) === '_by_ref') {
			$lookup = $lookupTool;
		} elseif (substr($lookupTool, -4) === '_get') {
			$lookup = $lookupTool." with ref";	// a get that also accepts a ref ('get_by')
		} else {
			$lookup = $lookupTool." with sqlfilters (t.ref:=:'THEREF')";
		}

		$description = "Add ONE line to an existing ".$label.". Only a DRAFT ".$label." (status 0) accepts new lines. ";
		$description .= "Give 'id' (".$label." rowid; when only the ref is known, look it up with ".$lookup.") and the line fields: product_ref (product ref or exact label) and qty, ";
		$description .= "optionally subprice (unit price excl. tax, ".($buy ? "supplier purchase price" : "catalogue price")." when omitted), remise_percent (discount %), tva_tx (VAT rate, default rate when omitted), desc (text of a free line without product). ";
		$description .= "Call it once per line to add. The user confirms before anything is written.";

		$write = array(
			// One sentence for every document: the ref names it.
			'preview' => 'AIPreviewAddDocumentLine',
			'object' => $class,
			// The line is written into an existing record, named by this
			// argument, instead of creating a new one.
			'parent' => 'id',
			'right' => $right
		);
		if ($buy) {
			$write['buy'] = true;
		}
		if ($rename) {
			$write['rename'] = $rename;
		}
		if ($defaults) {
			$write['defaults'] = $defaults;
		}

		return array(
			'suffix' => 'add_line',
			'description' => $description,
			'write' => $write,
			'params' => array(
				'id' => "Rowid of the draft ".$label." to add the line to.",
				'request_data' => "The line, as an object: {\"product_ref\": \"PINKDRESS\", \"qty\": 2}, optionally with subprice, remise_percent, tva_tx, desc. The fields may also be given flat, next to 'id'."
			)
		);
	}

	/**
	 * Writes on records that already exist, and the creates that need more than
	 * a third party and lines: edits, validation, payment, deletion of drafts,
	 * contacts, interventions, contracts, projects and tasks. Each one is a
	 * whitelisted REST method with its own preview
	 * and precheck, behind the same confirmation as the other writes.
	 *
	 * @return void
	 */
	private function addWritesOnExistingRecords()
	{
		$advanced = $this->setupValue('MAIN_USE_ADVANCED_PERMS');

		// Edits: only the listed fields, so a model cannot change a status, an
		// entity or an amount behind a sentence about a phone number.
		$this->enrichments['thirdparties']['methods']['put'] = $this->updateMethod('third party', 'Societe', array('societe', 'creer'), array(
			'name' => "Company or person name.",
			'name_alias' => "Trade name, the name people use.",
			'address' => "Street address.",
			'zip' => "Postal code.",
			'town' => "Town.",
			'phone' => "Phone.",
			'phone_mobile' => "Mobile phone.",
			'fax' => "Fax.",
			'email' => "Email of the company.",
			'url' => "Website.",
			'tva_intra' => "Intra-community VAT number.",
			'idprof1' => "First professional id of the country (SIREN in France).",
			'idprof2' => "Second professional id of the country (SIRET in France).",
			'note_public' => "Public note.",
			'note_private' => "Private note.",
			'client' => "1 customer, 2 prospect, 3 both, 0 none.",
			'fournisseur' => "1 supplier, 0 not a supplier.",
			'status' => "1 open, 0 closed."
		), 'thirdparty');

		$productfields = array(
			'label' => "Label.",
			'description' => "Description.",
			'status' => "On sale: 1 yes, 0 no.",
			'status_buy' => "On purchase: 1 yes, 0 no.",
			'weight' => "Weight.",
			'barcode' => "Barcode (EAN, UPC...).",
			'note_public' => "Public note.",
			'note_private' => "Private note."
		);
		// The REST update writes a price only in these price modes: elsewhere the
		// change would be silently ignored, so it is not offered.
		if ($this->setupValue('PRODUCT_PRICE_UNIQ') || $this->setupValue('PRODUIT_CUSTOMER_PRICES')) {
			$productfields['price'] = "Selling price excl. tax.";
		}
		$this->enrichments['products']['methods']['put'] = $this->updateMethod('product', 'Product', array('produit', 'creer'), $productfields, 'ref');

		// What a supplier charges for a product and the reference the supplier knows it by:
		// the tab "Buying prices" of the product, and what lets a delivery note name the
		// product by the supplier's own reference. Same right as the REST method.
		$this->enrichments['products']['methods']['addPurchasePrice'] = array(
			'suffix' => 'purchase_price_create',
			'module' => 'fournisseur',
			'description' => "Record what a supplier charges for a product and the reference the supplier uses for it, as the Buying prices tab of the product does. This is what lets a later delivery note, order or invoice of that supplier name the product by the supplier's own reference. Give 'id' (the product: rowid, or its ref), supplier (name or rowid), ref_fourn (the supplier's reference) and buyprice (unit purchase price excl. tax); qty is the minimum quantity the price applies to (1 by default). The same supplier and quantity again updates the price. The user confirms before anything is written.",
			'write' => array(
				'kind' => 'action',
				'supplier_price' => true,
				'preview' => 'AIPreviewSupplierPrice',
				'object' => 'Product',
				'label' => 'product',
				'target' => 'id',
				'lookup' => 'ref',
				// Whatever its status on sale (0 or 1): a product bought is not always sold.
				'states' => array(0, 1),
				'state_error' => 'AIWriteRecordNotFound',
				'right' => array('produit', 'creer')
			),
			'params' => array(
				'id' => "The product: rowid, or its ref.",
				'supplier' => "The supplier: its name or its rowid.",
				'ref_fourn' => "Reference the supplier uses for this product.",
				'buyprice' => "Unit purchase price excl. tax, for the quantity given.",
				'qty' => "Minimum quantity this price applies to. 1 by default.",
				'tva_tx' => "VAT rate of the purchase, in percent. Omit for the default rate with this supplier.",
				'delivery_time_days' => "Delivery time, in days.",
				'desc_fourn' => "Description the supplier gives of the product."
			)
		);

		$this->enrichments['contacts']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Add a contact (a person), usually at a third party. Give lastname, and socid or simply the third party name when the person belongs to a company: it is resolved here. The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewAddContact',
				'required' => array('lastname'),
				'object' => 'Contact',
				'thirdparty' => 'socid',
				'thirdparty_optional' => true,
				'args' => array('_name', '_at'),
				'right' => array('societe', 'contact', 'creer')
			),
			'params' => array(
				'lastname' => "Last name.",
				'firstname' => "First name.",
				'socid' => "Third party: rowid, or its name. Omit for a contact with no company.",
				'poste' => "Job title.",
				'email' => "Email.",
				'phone_pro' => "Work phone.",
				'phone_mobile' => "Mobile phone."
			)
		);
		$this->enrichments['contacts']['methods']['put'] = $this->updateMethod('contact', 'Contact', array('societe', 'contact', 'creer'), array(
			'firstname' => "First name.",
			'lastname' => "Last name.",
			'poste' => "Job title.",
			'email' => "Email.",
			'phone_pro' => "Work phone.",
			'phone_perso' => "Personal phone.",
			'phone_mobile' => "Mobile phone.",
			'address' => "Street address.",
			'zip' => "Postal code.",
			'town' => "Town.",
			'note_public' => "Public note.",
			'note_private' => "Private note.",
			'statut' => "1 active, 0 inactive."
		), '');

		// Validation. The trigger and the numbering stay core's: a model can
		// never skip the triggers or force a number.
		$this->enrichments['invoices']['methods']['validate'] = $this->validateMethod('customer invoice', 'Facture', 'AIPreviewValidateInvoice', $advanced ? array('facture', 'invoice_advance', 'validate') : array('facture', 'creer'), array('force_number' => '', 'notrigger' => 0), 'STOCK_CALCULATE_ON_BILL');
		$this->enrichments['orders']['methods']['validate'] = $this->validateMethod('sale order', 'Commande', 'AIPreviewValidateOrder', $advanced ? array('commande', 'order_advance', 'validate') : array('commande', 'creer'), array('notrigger' => 0), 'STOCK_CALCULATE_ON_VALIDATE_ORDER');
		$this->enrichments['proposals']['methods']['validate'] = $this->validateMethod('commercial proposal', 'Propal', 'AIPreviewValidateProposal', $advanced ? array('propal', 'propal_advance', 'validate') : array('propal', 'creer'), array('notrigger' => 0), '');
		// Logistic documents. Each line carries its own warehouse, so none is asked
		// here; whether validating moves the stock is a setup choice of the instance
		// (STOCK_CALCULATE_ON_RECEPTION / _SHIPMENT), and the confirmation says so.
		$receptionMovesStock = isModEnabled('stock') && getDolGlobalInt('STOCK_CALCULATE_ON_RECEPTION');
		$shipmentMovesStock = isModEnabled('stock') && getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT');
		$this->enrichments['receptions']['methods']['validate'] = $this->validateMethod('supplier reception', 'Reception', $receptionMovesStock ? 'AIPreviewValidateReceptionStock' : 'AIPreviewValidateReception', $advanced ? array('reception', 'reception_advance', 'validate') : array('reception', 'creer'), array('notrigger' => 0), '');
		$this->enrichments['shipments']['methods']['validate'] = $this->validateMethod('shipment', 'Expedition', $shipmentMovesStock ? 'AIPreviewValidateShipmentStock' : 'AIPreviewValidateShipment', $advanced ? array('expedition', 'shipping_advance', 'validate') : array('expedition', 'creer'), array('notrigger' => 0), '');
		if ($receptionMovesStock) {
			$this->enrichments['receptions']['methods']['validate']['description'] .= " On this Dolibarr, validating a reception brings the received goods into the stock of their warehouses.";
		}
		if ($shipmentMovesStock) {
			$this->enrichments['shipments']['methods']['validate']['description'] .= " On this Dolibarr, validating a shipment takes the shipped goods out of stock.";
		}
		// Close a validated reception or shipment (processed, delivered), or set it back to
		// draft to correct it: the two other status moves of the cards, same rights as the
		// cards, confirmed. Core reverses the stock movements of a reopened document itself.
		foreach (array(
			'receptions' => array('supplier reception', 'Reception', array('reception', 'creer'), $advanced ? array('reception', 'reception_advance', 'validate') : array('reception', 'creer'), array(1, 2), 'AIPreviewCloseReception', 'AIPreviewReopenReception', $receptionMovesStock),
			'shipments' => array('shipment', 'Expedition', array('expedition', 'creer'), array('expedition', 'creer'), array(1), 'AIPreviewCloseShipment', 'AIPreviewReopenShipment', $shipmentMovesStock)
		) as $key => $a) {
			$this->enrichments[$key]['methods']['close'] = array(
				'suffix' => 'close',
				'description' => "Close a VALIDATED ".$a[0]." (mark it processed), as the Close button of the card does. Give 'id' (rowid, or its ref). The user confirms before anything is written.",
				'write' => array(
					'kind' => 'action',
					'preview' => $a[5],
					'object' => $a[1],
					'label' => $a[0],
					'target' => 'id',
					'lookup' => 'ref',
					'states' => array(1),
					'state_error' => 'AIWriteNotValidatedClose',
					'fixed' => array('notrigger' => 0),
					'right' => $a[2]
				),
				'params' => array('id' => "The validated ".$a[0].": rowid, or its ref.")
			);
			$this->enrichments[$key]['methods']['setToDraft'] = array(
				'suffix' => 'set_to_draft',
				'description' => "Set a validated ".$a[0]." back to DRAFT so its lines and header can be corrected, as the Modify button of the card does. Give 'id' (rowid, or its ref). The user confirms before anything is written.".($a[7] ? " On this Dolibarr the stock movements of its validation are reversed." : ""),
				'write' => array(
					'kind' => 'action',
					'preview' => $a[6],
					'object' => $a[1],
					'label' => $a[0],
					'target' => 'id',
					'lookup' => 'ref',
					'states' => $a[4],
					'state_error' => 'AIWriteNotValidatedReopen',
					'right' => $a[3]
				),
				'params' => array('id' => "The validated ".$a[0].": rowid, or its ref.")
			);
		}

		// A payment: the distributed method, the only one that takes an amount.
		$this->enrichments['invoices']['methods']['addPaymentDistributed'] = array(
			'suffix' => 'payment_create',
			'description' => "Record a payment received on a VALIDATED customer invoice. Give 'id' (rowid, or its ref), and 'amount' only for a partial payment: by default what remains is paid. payment_mode is how it was paid (cash, cheque, transfer, card, or a code like LIQ, CHQ, VIR, CB); bank_account is the account it went into (name or rowid, may be omitted when there is only one). The user confirms before anything is written.",
			'write' => array(
				'kind' => 'payment',
				'preview' => 'AIPreviewPayInvoice',
				'object' => 'Facture',
				'label' => 'customer invoice',
				'target' => 'id',
				'lookup' => 'ref',
				'fixed' => array('closepaidinvoices' => 'yes', 'accepthigherpayment' => false, 'ref_ext' => ''),
				'right' => array('facture', 'paiement')
			),
			'params' => array(
				'id' => "The invoice: rowid, or its ref.",
				'amount' => "Amount received, incl. tax. Omit to pay what remains.",
				'payment_mode' => "How it was paid: cash, cheque, transfer, card, or a payment code.",
				'bank_account' => "Bank account it was paid into: name, ref or rowid. Omit when there is only one.",
				'date' => "Payment date YYYY-MM-DD. Omit for today.",
				'num_payment' => "Cheque or transfer number.",
				'issuer' => "Who wrote the cheque, needed for a cheque.",
				'comment' => "Note."
			)
		);

		// Deletion, of drafts only: a validated document has a number and an
		// accounting life, it is cancelled in Dolibarr, never deleted from a chat.
		$deletes = array(
			'invoices' => array('customer invoice', 'Facture', array('facture', 'supprimer')),
			'orders' => array('sale order', 'Commande', array('commande', 'supprimer')),
			'proposals' => array('commercial proposal', 'Propal', array('propal', 'supprimer')),
			'supplier_invoices' => array('supplier invoice', 'FactureFournisseur', array('fournisseur', 'facture', 'supprimer')),
			'supplier_proposals' => array('supplier proposal', 'SupplierProposal', array('supplier_proposal', 'supprimer')),
			'contracts' => array('contract', 'Contrat', array('contrat', 'supprimer')),
			'interventions' => array('intervention', 'Fichinter', array('ficheinter', 'supprimer')),
			'receptions' => array('supplier reception', 'Reception', array('reception', 'supprimer')),
			'shipments' => array('shipment', 'Expedition', array('expedition', 'supprimer'))
		);
		foreach ($deletes as $key => $d) {
			$this->enrichments[$key]['methods']['delete'] = $this->deleteMethod($d[0], $d[1], $d[2]);
		}

		$receiptRight = isModEnabled('reception') ? array('reception', 'creer') : array('fournisseur', 'commande', 'receptionner');
		foreach (array('makeOrder' => 'make_order', 'receiveOrder' => 'receive_order') as $method => $suffix) {
			$receive = $method === 'receiveOrder';
			$this->enrichments['supplier_orders']['methods'][$method] = array(
				'suffix' => $suffix, 'module' => $receive ? 'stock' : 'supplier_order',
				'description' => $receive ? 'Receive ONE supplier order line into a warehouse. The user confirms the quantity, warehouse and whether to close when fully received. Batch/serial tracked products and returns are not supported.' : 'Record an approved supplier order as placed with the supplier, with its date and ordering method. This records the action; it does not send an email. The user confirms first.',
				'write' => array(
					'kind' => 'action', 'supplier_workflow' => $method, 'object' => 'CommandeFournisseur',
					'label' => 'supplier order', 'target' => 'id', 'lookup' => 'ref',
					'right' => array('fournisseur', 'commande', $receive ? 'creer' : 'commander'), 'read_right' => array('fournisseur', 'commande', 'lire'),
					'additional_rights' => $receive ? array($receiptRight) : array(),
					'access' => array('fournisseur', 'commande_fournisseur', 'commande'),
					'states' => $receive ? array(3, 4) : array(2),
					'state_error' => $receive ? 'AIReceiveSupplierOrderStatus' : 'AIMakeSupplierOrderStatus',
					'preview' => $receive ? 'AIPreviewReceiveSupplierOrder' : 'AIPreviewMakeSupplierOrder',
					'required' => $receive ? array('id', 'lineid', 'qty', 'warehouse', 'closeopenorder') : array('id', 'date', 'method')
				),
				'params' => array('id' => 'Supplier order ID or exact reference.', 'comment' => 'Optional comment recorded with the action.') + ($receive ? array(
					'lineid' => 'ID of one line belonging to this order.', 'qty' => 'Positive quantity received, no more than the remaining quantity.',
					'warehouse' => 'Open warehouse ID, reference or name.', 'closeopenorder' => '0 to keep open, 1 to close only if everything has been received.'
				) : array('date' => 'Date placed: Unix timestamp or YYYY-MM-DD in your time zone.', 'method' => 'Active ordering method ID, code or label, for example OrderByEMail.'))
			);
		}

		// Lines of a draft: changed or removed, never on a validated document.
		$lines = array(
			'proposals' => array('commercial proposal', 'Propal', array('propal', 'creer'), 'product'),
			'orders' => array('sale order', 'Commande', array('commande', 'creer'), 'product'),
			'invoices' => array('customer invoice', 'Facture', array('facture', 'creer'), 'product'),
			'supplier_invoices' => array('supplier invoice', 'FactureFournisseur', array('fournisseur', 'facture', 'creer'), 'supplier'),
			'contracts' => array('contract', 'Contrat', array('contrat', 'creer'), 'contract'),
			'interventions' => array('intervention', 'Fichinter', array('ficheinter', 'creer'), 'intervention'),
			'receptions' => array('supplier reception', 'Reception', array('reception', 'creer'), 'logistic'),
			'shipments' => array('shipment', 'Expedition', array('expedition', 'creer'), 'logistic')
		);
		foreach ($lines as $key => $l) {
			$this->enrichments[$key]['methods']['putLine'] = $this->lineMethod('update', $l[0], $l[1], $l[2], $l[3]);
			$this->enrichments[$key]['methods']['deleteLine'] = $this->lineMethod('delete', $l[0], $l[1], $l[2], $l[3]);
		}
		$supplierOrderLine = $this->lineMethod('update', 'supplier order', 'CommandeFournisseur', array('fournisseur', 'commande', 'creer'), 'supplier_order');
		$supplierOrderLine['write']['read_right'] = array('fournisseur', 'commande', 'lire');
		$supplierOrderLine['write']['access'] = array('fournisseur', 'commande_fournisseur', 'commande');
		$this->enrichments['supplier_orders']['methods']['putLine'] = $supplierOrderLine;
		$supplierOrderDeleteLine = $this->lineMethod('delete', 'supplier order', 'CommandeFournisseur', array('fournisseur', 'commande', 'creer'), 'product');
		$supplierOrderDeleteLine['write']['read_right'] = array('fournisseur', 'commande', 'lire');
		$supplierOrderDeleteLine['write']['access'] = array('fournisseur', 'commande_fournisseur', 'commande');
		$this->enrichments['supplier_orders']['methods']['deleteLine'] = $supplierOrderDeleteLine;
		// The REST postLine() of a contract reads every field: none is left unset.
		$this->enrichments['contracts']['methods']['postLine'] = $this->addLineMethod('contract', 'api_contracts_list', 'Contrat', array('contrat', 'creer'), false, array(), array('price_base_type' => 'HT', 'localtax1_tx' => 0, 'localtax2_tx' => 0, 'remise_percent' => 0, 'date_start' => '', 'date_end' => '', 'subprice_inc_tax' => 0, 'info_bits' => 0, 'fk_fournprice' => null, 'pa_ht' => 0, 'array_options' => array(), 'fk_unit' => null, 'rang' => -1));
		$this->enrichments['interventions']['methods']['postLine'] = $this->lineMethod('add', 'intervention', 'Fichinter', array('ficheinter', 'creer'), 'intervention');

		// Header of a draft: the fields a user corrects, by their old and new value.
		$project = array('type' => array('integer', 'null'), 'minimum' => 1, 'description' => 'Rowid of the project, or null to unlink it.');
		$date = array('type' => array('integer', 'null'), 'minimum' => 0, 'description' => 'Unix timestamp, or null to clear.');
		$text = array('type' => 'string');
		$this->enrichments['proposals']['methods']['put'] = $this->headerUpdateMethod('commercial proposal', 'Propal', array('propal', 'creer'), array('propal', 'lire'), array('propal', '', ''), 'propal', array(
			'ref_client' => array($text, 'RefCustomer'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'fk_project' => array($project, 'Project')
		));
		$this->enrichments['orders']['methods']['put'] = $this->headerUpdateMethod('sale order', 'Commande', array('commande', 'creer'), array('commande', 'lire'), array('commande', '', ''), 'commande', array(
			'ref_client' => array($text, 'RefCustomer'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'delivery_date' => array($date, 'DeliveryDate'), 'fk_project' => array($project, 'Project')
		));
		$this->enrichments['invoices']['methods']['put'] = $this->headerUpdateMethod('customer invoice', 'Facture', array('facture', 'creer'), array('facture', 'lire'), array('facture', '', ''), 'facture', array(
			'ref_client' => array($text, 'RefCustomer'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'date_lim_reglement' => array($date, 'DateMaxPayment'), 'fk_project' => array($project, 'Project')
		));
		$this->enrichments['supplier_invoices']['methods']['put'] = $this->headerUpdateMethod('supplier invoice', 'FactureFournisseur', array('fournisseur', 'facture', 'creer'), array('fournisseur', 'facture', 'lire'), array('fournisseur', 'facture_fourn', 'facture'), 'facture_fourn', array(
			'ref_supplier' => array($text, 'RefSupplier'), 'label' => array($text, 'Label'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'date_echeance' => array($date, 'DateMaxPayment'), 'fk_project' => array($project, 'Project')
		));
		$this->enrichments['supplier_proposals']['methods']['put'] = $this->headerUpdateMethod('supplier proposal', 'SupplierProposal', array('supplier_proposal', 'creer'), array('supplier_proposal', 'lire'), array('supplier_proposal', '', ''), 'supplier_proposal', array(
			'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'delivery_date' => array($date, 'DeliveryDate'), 'fk_project' => array($project, 'Project')
		));
		$this->enrichments['contracts']['methods']['put'] = $this->headerUpdateMethod('contract', 'Contrat', array('contrat', 'creer'), array('contrat', 'lire'), array('contrat', '', ''), 'contrat', array(
			'ref_customer' => array($text, 'RefCustomer'), 'ref_supplier' => array($text, 'RefSupplier'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'fk_project' => array($project, 'Project')
		));
		$this->enrichments['interventions']['methods']['put'] = $this->headerUpdateMethod('intervention', 'Fichinter', array('ficheinter', 'creer'), array('ficheinter', 'lire'), array('ficheinter', '', ''), 'fichinter', array(
			'description' => array($text, 'Description'), 'ref_client' => array($text, 'RefCustomer'), 'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate'),
			'fk_project' => array($project, 'Project')
		));
		// Logistic documents: the supplier's or customer's reference, the carrier's tracking number, the planned date, the notes.
		$this->enrichments['receptions']['methods']['put'] = $this->headerUpdateMethod('supplier reception', 'Reception', array('reception', 'creer'), array('reception', 'lire'), array('reception', '', ''), 'reception', array(
			'ref_supplier' => array($text, 'RefSupplier'), 'tracking_number' => array($text, 'TrackingNumber'), 'date_delivery' => array($date, 'DateDeliveryPlanned'),
			'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate')
		));
		$this->enrichments['shipments']['methods']['put'] = $this->headerUpdateMethod('shipment', 'Expedition', array('expedition', 'creer'), array('expedition', 'lire'), array('expedition', '', ''), 'expedition', array(
			'ref_customer' => array($text, 'RefCustomer'), 'tracking_number' => array($text, 'TrackingNumber'), 'date_delivery' => array($date, 'DateDeliveryPlanned'),
			'note_public' => array($text, 'NotePublic'), 'note_private' => array($text, 'NotePrivate')
		));

		$this->enrichments['interventions']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Create a DRAFT intervention (field service) for a third party. Give socid (rowid, or simply the name: it is resolved here) and description; fk_project (rowid or ref) is optional. The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewCreateIntervention',
				'required' => array('socid', 'description'),
				'object' => 'Fichinter',
				'thirdparty' => 'socid',
				'project' => 'fk_project',
				'args' => array('_who', 'description'),
				// Mandatory for the REST endpoint, even without a project.
				'defaults' => array('fk_project' => 0),
				'right' => array('ficheinter', 'creer')
			),
			'params' => array(
				'socid' => "Third party: rowid, or its name.",
				'description' => "What the intervention is about.",
				'fk_project' => "Project: rowid or ref. Optional."
			)
		);

		$this->enrichments['contracts']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Create a DRAFT contract for a third party; its services are added in Dolibarr. Give socid (rowid, or simply the name: it is resolved here). The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewCreateContract',
				'required' => array('socid'),
				'object' => 'Contrat',
				'thirdparty' => 'socid',
				'args' => array('_who'),
				'dates' => array('date_contrat'),
				// Contrat::create() refuses without them; the card proposes the user.
				'defaults' => array('date_contrat' => 'now', 'commercial_signature_id' => 'me', 'commercial_suivi_id' => 'me'),
				'right' => array('contrat', 'creer')
			),
			'params' => array(
				'socid' => "Third party: rowid, or its name.",
				'ref_customer' => "The customer's own reference.",
				'date_contrat' => "Date of the contract YYYY-MM-DD. Omit for today.",
				'note_public' => "Public note."
			)
		);

		$this->enrichments['projects']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Create a project, with its reference from the numbering. Give title; socid (rowid or simply the name) when the project is for a third party. The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewCreateProject',
				'required' => array('title'),
				'object' => 'Project',
				'thirdparty' => 'socid',
				'thirdparty_optional' => true,
				'args' => array('title', '_who'),
				'dates' => array('date_start', 'date_end'),
				'defaults' => array('ref' => 'auto', 'date_start' => 'now'),
				// The card makes its creator the project leader; without it a user
				// who cannot see every project could not see the one just made.
				'creator_contact' => 'PROJECTLEADER',
				'right' => array('projet', 'creer')
			),
			'params' => array(
				'title' => "Project title.",
				'socid' => "Third party: rowid, or its name. Optional.",
				'description' => "Description.",
				'date_start' => "Start date YYYY-MM-DD. Omit for today.",
				'date_end' => "End date YYYY-MM-DD.",
				'budget_amount' => "Budget."
			)
		);

		$this->enrichments['project_tasks']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Create a task in a project, with its reference from the numbering. Give label and fk_project (rowid, ref or exact title of the project). The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewCreateTask',
				'required' => array('label', 'fk_project'),
				'object' => 'Task',
				'project' => 'fk_project',
				'args' => array('label', '_project'),
				'dates' => array('date_start', 'date_end'),
				'hours' => array('planned_workload'),
				'defaults' => array('ref' => 'auto'),
				'right' => array('projet', 'creer')
			),
			'params' => array(
				'label' => "Task label.",
				'fk_project' => "Project: rowid, ref or exact title.",
				'description' => "Description.",
				'planned_workload' => "Planned workload in hours.",
				'date_start' => "Start date YYYY-MM-DD.",
				'date_end' => "End date YYYY-MM-DD."
			)
		);

		// Expense reports: the report for a period, then its expenses one by one, as the card does.
		$this->enrichments['expensereports']['methods']['post'] = array(
			'suffix' => 'create',
			'description' => "Create a DRAFT expense report for a period. It is created empty: add its expenses one by one with the line tool (object: expensereports). Give date_debut and date_fin, the first and last day the expenses cover. It is for the acting user unless fk_user_author names an employee of his team. The user confirms before anything is written.",
			'write' => array(
				'preview' => 'AIPreviewCreateExpenseReport',
				'required' => array('date_debut', 'date_fin'),
				'object' => 'ExpenseReport',
				'employee' => 'fk_user_author',
				'args' => array('_employee', '_period'),
				'dates' => array('date_debut', 'date_fin'),
				'right' => array('expensereport', 'creer')
			),
			'params' => array(
				'date_debut' => "First day of the period, YYYY-MM-DD.",
				'date_fin' => "Last day of the period, YYYY-MM-DD.",
				'fk_user_author' => "Employee the report is for: rowid or login, 'me' for yourself (default).",
				'fk_user_validator' => "Rowid of the user who will approve it. Default: the approver set on the employee, else his manager.",
				'note_public' => "Public note.",
				'note_private' => "Private note."
			)
		);
		foreach (array('postLine' => 'add', 'putLine' => 'update', 'deleteLine' => 'delete') as $method => $action) {
			$this->enrichments['expensereports']['methods'][$method] = $this->lineMethod($action, 'expense report', 'ExpenseReport', array('expensereport', 'creer'), 'expense');
		}

		// The life of an expense report after its draft: submitted by the employee, approved
		// or refused, then paid. Each step in the statuses and with the right of its button
		// on the card; who may reach the report is the hierarchy rule of core.
		$this->enrichments['expensereports']['methods']['validate'] = $this->validateMethod('expense report', 'ExpenseReport', 'AIPreviewSubmitExpenseReport', array('expensereport', 'creer'), array('notrigger' => 0), '');
		$this->enrichments['expensereports']['methods']['validate']['description'] = "Submit a DRAFT expense report for approval, as the Save and validate button of the card does: it gets its definitive reference, its expenses can no longer be changed and it waits for its approver. Give 'id' (rowid, or its ref, e.g. (PROV12)). Unlike the card, this does not email the approver. The user confirms before anything is written.";
		$steps = array(
			'approve' => array('approve', "Approve an expense report that waits for approval, as the Approve button of the card does. Give 'id' (rowid, or its ref).", array(2), 'AIWriteExpenseReportNotSubmitted', 'AIPreviewApproveExpenseReport', array('expensereport', 'approve'), array()),
			'deny' => array('deny', "Refuse an expense report that waits for approval or is already approved, as the Deny button of the card does. Give 'id' (rowid, or its ref) and 'details', the reason the employee will read.", array(2, 5), 'AIWriteExpenseReportNotDeniable', 'AIPreviewDenyExpenseReport', array('expensereport', 'approve'), array('details' => "Reason of the refusal, read by the employee.")),
			'setPaid' => array('set_paid', "Classify an APPROVED expense report as paid WITHOUT recording a payment, as the Classify paid button of the card does. To record the payment itself (amount, bank account), use api_expensereports_payment_create, which classifies the report paid once nothing remains. Give 'id' (rowid, or its ref).", array(5), 'AIWriteExpenseReportNotApproved', 'AIPreviewSetPaidExpenseReport', array('expensereport', 'to_paid'), array()),
			'setToDraft' => array('set_to_draft', "Set an expense report that waits for approval back to DRAFT, so that its expenses can be corrected and it can be submitted again. A refused report is corrected on its card. Give 'id' (rowid, or its ref).", array(2), 'AIWriteExpenseReportNotReopenable', 'AIPreviewReopenExpenseReport', array('expensereport', 'creer'), array())
		);
		foreach ($steps as $method => $s) {
			$this->enrichments['expensereports']['methods'][$method] = array(
				'suffix' => $s[0],
				'description' => $s[1]." The user confirms before anything is written.",
				'write' => array(
					'kind' => 'action',
					'preview' => $s[4],
					'object' => 'ExpenseReport',
					'label' => 'expense report',
					'target' => 'id',
					'lookup' => 'ref',
					'states' => $s[2],
					'state_error' => $s[3],
					'pass' => array_keys($s[6]),
					'needs' => array_keys($s[6]),
					'right' => $s[5]
				) + ($method === 'setToDraft' ? array() : array('fixed' => array('notrigger' => 0))),
				'params' => array('id' => "The expense report: rowid, or its ref.") + $s[6]
			);
		}
		// Its payment to the employee: what remains by default, the report classified paid by core once nothing does.
		$this->enrichments['expensereports']['methods']['addPayment'] = array(
			'suffix' => 'payment_create',
			'description' => "Record the payment of an APPROVED expense report to its employee. Give 'id' (rowid, or its ref), and 'amount' only for a partial payment: by default what remains is paid, and the report is classified paid once nothing remains. payment_mode is how it was paid (transfer, cheque, cash, or a code like VIR, CHQ, LIQ); bank_account is the account the money left (name or rowid, may be omitted when there is only one). The user confirms before anything is written.",
			'write' => array(
				'kind' => 'payment',
				'preview' => 'AIPreviewPayExpenseReport',
				'object' => 'ExpenseReport',
				'label' => 'expense report',
				'target' => 'id',
				'lookup' => 'ref',
				'right' => array('expensereport', 'to_paid')
			),
			'params' => array(
				'id' => "The approved expense report: rowid, or its ref.",
				'amount' => "Amount paid. Omit to pay what remains.",
				'payment_mode' => "How it was paid: transfer, cheque, cash, or a payment code.",
				'bank_account' => "Bank account the money left: name, ref or rowid. Omit when there is only one.",
				'date' => "Payment date YYYY-MM-DD. Omit for today.",
				'num_payment' => "Cheque or transfer number.",
				'comment' => "Note."
			)
		);
	}

	/**
	 * Status changes of the sale documents, as the buttons of their cards: each
	 * one is refused before the confirmation when the card would not offer it
	 * (status, setup, rights and the other conditions of the button).
	 *
	 * @param  string $advanced Value of MAIN_USE_ADVANCED_PERMS.
	 * @return void
	 */
	private function addStatusChanges($advanced)
	{
		// Commercial proposals.
		$this->enrichments['proposals']['methods']['settodraft'] = $this->statusMethod(
			'set_draft', 'commercial proposal', 'Propal', 'AIPreviewProposalToDraft',
			array(1), 'AIWriteNotValidatedToDraft', array(), array('propal', 'creer'), array(),
			"Set a VALIDATED commercial proposal back to draft, so its lines and header can be edited again, as the Modify button of the proposal does."
		);
		// Signed or refused: the confirmation says which, and the model may say it in words.
		$this->enrichments['proposals']['methods']['close'] = $this->statusMethod(
			'close', 'commercial proposal', 'Propal', 'AIPreviewProposalSigned',
			array(1), 'AIWriteProposalNotOpen', array('close_status'),
			$advanced ? array('propal', 'propal_advance', 'close') : array('propal', 'creer'), $advanced ? array('propal', 'creer') : array(),
			"Close a VALIDATED commercial proposal as signed (status 2) or refused (status 3), as the \"Accept/Refuse\" button of the proposal does. Give 'status' (2 or 3, or the words signed or refused), and 'note_private' for a note on why.",
			array(
				'status' => "2 signed (accepted), 3 refused (not signed).",
				'note_private' => "Private note on the closing, optional."
			),
			array('status', 'note_private'),
			array('notrigger' => 0, 'note_public' => ''),
			array('PROPAL_SKIP_ACCEPT_REFUSE'), '',
			array(
				'preview_by' => array('status' => array(3 => 'AIPreviewProposalRefused')),
				'pass_words' => array('status' => array('signed' => 2, 'accepted' => 2, 'refused' => 3, 'notsigned' => 3, 'not signed' => 3))
			)
		);
		$this->enrichments['proposals']['methods']['setinvoiced'] = $this->statusMethod(
			'set_billed', 'commercial proposal', 'Propal', 'AIPreviewProposalBilled',
			array(2), 'AIWriteProposalNotSignedToBill', array('proposal_invoice'),
			$advanced ? array('propal', 'propal_advance', 'close') : array('propal', 'creer'), $advanced ? array('propal', 'creer') : array(),
			"Classify a SIGNED commercial proposal as billed, as the \"Classify billed\" button of the proposal does.",
			array(), array(), array(),
			array('PROPOSAL_ARE_NOT_BILLABLE')
		);

		// Sale orders.
		$this->enrichments['orders']['methods']['settodraft'] = $this->statusMethod(
			'set_draft', 'sale order', 'Commande', 'AIPreviewOrderToDraft',
			array(1, 2), 'AIWriteNotValidatedToDraft', array('order_editable'), array('commande', 'creer'), array(),
			"Set a VALIDATED sale order back to draft, so its lines and header can be edited again, as the Modify button of the order does. When validating the order moved stock, the stock goes back: give 'warehouse' (name or rowid) unless there is only one.",
			array('warehouse' => "Warehouse the stock goes back into: name or rowid. Only needed when the order moved stock and there are several warehouses."),
			array(), array(), array(), 'STOCK_CALCULATE_ON_VALIDATE_ORDER'
		);
		$this->enrichments['orders']['methods']['close'] = $this->statusMethod(
			'close', 'sale order', 'Commande', 'AIPreviewOrderDelivered',
			array(1, 2), 'AIWriteOrderNotDeliverable', array(),
			$advanced ? array('commande', 'order_advance', 'close') : array('commande', 'creer'), $advanced ? array('commande', 'creer') : array(),
			"Classify a VALIDATED or in-process sale order as delivered (closed), as the \"Classify delivered\" button of the order does.",
			array(), array(), array('notrigger' => 0)
		);
		$this->enrichments['orders']['methods']['setinvoiced'] = $this->statusMethod(
			'set_billed', 'sale order', 'Commande', 'AIPreviewOrderBilled',
			array(1, 2, 3), 'AIWriteOrderNotBillableStatus', array('not_billed', 'not_negative'), array('commande', 'creer'), array(),
			"Classify a validated sale order not billed yet as billed, as the \"Classify billed\" button of the order does.",
			array(), array(), array(),
			array('ORDER_DISABLE_CLASSIFY_BILLED_FROM_ORDER', 'WORKFLOW_BILL_ON_SHIPMENT')
		);
		$this->enrichments['orders']['methods']['reopen'] = $this->statusMethod(
			'reopen', 'sale order', 'Commande', 'AIPreviewOrderReopen',
			array(3, -1), 'AIWriteOrderNotClosed', array('order_reopen'), array('commande', 'creer'), array(),
			"Reopen a delivered (closed) or canceled sale order, as the ReOpen button of the order does: it is validated again and no longer classified billed.",
			array(), array(), array(),
			array('ORDER_REOPEN_TO_DRAFT')
		);

		// Customer invoices. Paid here means nothing is left to pay: closing an
		// invoice partially paid or abandoned needs a reason and stays on its card.
		$this->enrichments['invoices']['methods']['settodraft'] = $this->statusMethod(
			'set_draft', 'customer invoice', 'Facture', 'AIPreviewInvoiceToDraft',
			array(1), 'AIWriteNotValidatedToDraft', array('invoice_editable'),
			$advanced ? array('facture', 'invoice_advance', 'unvalidate') : array('facture', 'creer'), $advanced ? array('facture', 'creer') : array(),
			"Set a VALIDATED customer invoice with no payment back to draft, so it can be edited again, as the Modify button of the invoice does. When validating the invoice moved stock, the stock goes back: give 'warehouse' (name or rowid) unless there is only one.",
			array('warehouse' => "Warehouse the stock goes back into: name or rowid. Only needed when the invoice moved stock and there are several warehouses."),
			array(), array(),
			array('INVOICE_CAN_NEVER_BE_EDITED'), 'STOCK_CALCULATE_ON_BILL'
		);
		$this->enrichments['invoices']['methods']['settopaid'] = $this->statusMethod(
			'set_paid', 'customer invoice', 'Facture', 'AIPreviewInvoicePaid',
			array(1), 'AIWriteInvoiceNotOpen', array('invoice_settled'), array('facture', 'paiement'), array('facture', 'creer'),
			"Classify paid a VALIDATED customer invoice on which nothing is left to pay, as the \"Classify paid\" button of the invoice does. To record a payment, use the payment tool instead.",
			array(), array(), array('close_code' => '', 'close_note' => '')
		);
		$this->enrichments['invoices']['methods']['settounpaid'] = $this->statusMethod(
			'reopen', 'customer invoice', 'Facture', 'AIPreviewInvoiceReopen',
			array(1, 2, 3), 'AIWriteInvoiceNotClosed', array('invoice_reopen'),
			$advanced ? array('facture', 'invoice_advance', 'reopen') : array('facture', 'creer'), $advanced ? array('facture', 'creer') : array(),
			"Reopen a paid or abandoned customer invoice, as the ReOpen button of the invoice does: it is unpaid again.",
			array(), array(), array(),
			array('INVOICE_DISALLOW_REOPEN')
		);
	}

	/**
	 * What every create may also carry: the extra fields of the record, and on
	 * an invoice its subtype. The card asks for the mandatory ones before it
	 * creates anything, so the create tools do the same: a required extra field
	 * or subtype that is missing is asked for before the confirmation, never
	 * left empty on a record that the card could not have saved.
	 *
	 * @return void
	 */
	private function addCreateFields()
	{
		$elements = array(
			'Facture' => 'facture',
			'FactureFournisseur' => 'facture_fourn',
			'Commande' => 'commande',
			'CommandeFournisseur' => 'commande_fournisseur',
			'Propal' => 'propal',
			'SupplierProposal' => 'supplier_proposal',
			'Societe' => 'societe',
			'Contact' => 'socpeople',
			'Product' => 'product',
			'Project' => 'projet',
			'Task' => 'projet_task',
			'Ticket' => 'ticket',
			'Contrat' => 'contrat',
			'Fichinter' => 'fichinter',
			'Expedition' => 'expedition',
			'Reception' => 'reception'
		);
		foreach ($this->enrichments as $key => $entry) {
			foreach ((array) ($entry['methods'] ?? array()) as $method => $meta) {
				$write = (array) ($meta['write'] ?? array());
				$class = (string) ($write['object'] ?? '');
				if (!isset($elements[$class]) || empty($meta['params']) || !empty($write['parent']) || !empty($write['update'])
					|| in_array((string) ($write['kind'] ?? ''), array('update', 'action', 'delete', 'payment', 'line'), true)) {
					continue;	// not a create
				}
				$write['extrafields'] = $elements[$class];
				$meta['params']['array_options'] = "Extra fields of the record, by their code or label, e.g. {\"po_number\": \"PO-12\"}. Give only the ones the user named: a mandatory one that is missing is asked for before anything is written.";
				if ($class === 'Facture' || $class === 'FactureFournisseur') {
					$write['subtype'] = true;
					$meta['params']['subtype'] = "Invoice subtype, where the company uses them (Greece): its code, e.g. 1.1, or its label. Omit it when the user did not say: it is asked for when it is mandatory.";
				}
				$meta['write'] = $write;
				$this->enrichments[$key]['methods'][$method] = $meta;
			}
		}
	}

	/**
	 * A setup constant read while the tools are declared. The tools are also
	 * declared outside a full Dolibarr environment (unit tests), where no
	 * setup is loaded: the constant then reads as not set.
	 *
	 * @param  string $name Constant name.
	 * @return string       Its value, or '' when not set or not loaded.
	 */
	private function setupValue($name)
	{
		return function_exists('getDolGlobalString') ? getDolGlobalString($name) : '';
	}

	/**
	 * Forget what the previous normaliseWriteArgs() call found, so a problem of
	 * one call is never reported for the next one.
	 *
	 * @return void
	 */
	private function resetWriteState()
	{
		$this->writeProblems = array();
		$this->writeMissing = array();
		$this->writeRefusedFields = array();
		$this->writeTarget = null;
		$this->writeLine = array('line' => null, 'position' => 0, 'changes' => array());
	}

	/**
	 * Enrichment of the put method of a record: change some of its fields.
	 *
	 * @param  string               $label  Record name, as the model reads it.
	 * @param  string               $class  Business class of the record.
	 * @param  string[]             $right  Right needed to write.
	 * @param  array<string,string> $fields Fields that may be changed, with their doc.
	 * @param  string               $lookup How a non numeric id is found: 'thirdparty' (by name), 'ref', or '' (rowid only).
	 * @return array<string,mixed>          Method enrichment.
	 */
	private function updateMethod($label, $class, array $right, array $fields, $lookup)
	{
		$how = array('thirdparty' => "rowid, or its name", 'ref' => "rowid, or its exact ref", '' => "rowid");

		return array(
			'suffix' => 'update',
			'description' => "Change fields of an existing ".$label.". Give 'id' (".$how[$lookup].") and ONLY the fields to change, with their new value: ".implode(', ', array_keys($fields)).". No other field can be changed here. The user confirms before anything is written.",
			'write' => array(
				'kind' => 'update',
				'preview' => 'AIPreviewChangeRecord',
				'object' => $class,
				'label' => $label,
				'target' => 'id',
				'lookup' => $lookup,
				'fields' => array_keys($fields),
				'right' => $right
			),
			'params' => array_merge(array('id' => "The ".$label." to change: ".$how[$lookup]."."), $fields)
		);
	}

	/**
	 * Enrichment of the validate method of a document.
	 *
	 * @param  string               $label      Document name, as the model reads it.
	 * @param  string               $class      Business class of the document.
	 * @param  string               $preview    Translation key of the confirmation.
	 * @param  string[]             $right      Right needed to validate. With advanced permissions (a module, perm, subperm triple) the REST method still checks the module's 'creer', which is then required too.
	 * @param  array<string,mixed>  $fixed      Arguments the call always carries, whatever the model sends.
	 * @param  string               $stockconst Constant that makes the validation move stock, '' for none.
	 * @return array<string,mixed>              Method enrichment.
	 */
	private function validateMethod($label, $class, $preview, array $right, array $fixed, $stockconst)
	{
		$description = "Validate a DRAFT ".$label.": it gets its definitive reference and can no longer be edited. Give 'id' (rowid, or its ref, e.g. (PROV12)).";
		$params = array('id' => "The draft ".$label.": rowid, or its ref.");
		if ($stockconst !== '') {
			$description .= " When the validation moves stock, give 'warehouse' (name or rowid) unless there is only one.";
			$params['warehouse'] = "Warehouse the stock leaves from: name or rowid. Only needed when validating moves stock and there are several warehouses.";
		}
		$description .= " The user confirms before anything is written.";

		return array(
			'suffix' => 'validate',
			'description' => $description,
			'write' => array(
				'kind' => 'action',
				'preview' => $preview,
				'object' => $class,
				'label' => $label,
				'target' => 'id',
				'lookup' => 'ref',
				'fixed' => $fixed,
				'stock' => $stockconst,
				'right' => $right
			) + (count($right) === 3 ? array('read_right' => array($right[0], 'creer')) : array()),
			'params' => $params
		);
	}

	/**
	 * Enrichment of the delete method of a document, for its drafts only.
	 *
	 * @param  string              $label Document name, as the model reads it.
	 * @param  string              $class Business class of the document.
	 * @param  string[]            $right Right needed to delete.
	 * @return array<string,mixed>        Method enrichment.
	 */
	private function deleteMethod($label, $class, array $right)
	{
		return array(
			'suffix' => 'delete',
			'description' => "Delete a DRAFT ".$label." for good. Only a draft can be deleted here. Give 'id' (rowid, or its ref, e.g. (PROV12)). The user confirms before anything is written.",
			'write' => array(
				'kind' => 'delete',
				'preview' => 'AIPreviewDeleteDraft',
				'object' => $class,
				'label' => $label,
				'target' => 'id',
				'lookup' => 'ref',
				'right' => $right
			),
			'params' => array('id' => "The draft ".$label.": rowid, or its ref.")
		);
	}

	/**
	 * Enrichment of a status change of a document (back to draft, signed,
	 * billed, delivered, paid, reopened), refused before the confirmation when
	 * the card of the document would not offer its button.
	 *
	 * @param  string               $suffix      Tool name suffix.
	 * @param  string               $label       Document name, as the model reads it.
	 * @param  string               $class       Business class of the document.
	 * @param  string               $preview     Translation key of the confirmation.
	 * @param  int[]                $states      Statuses in which the card offers the button.
	 * @param  string               $stateError  Translation key of the refusal in another status.
	 * @param  string[]             $card        Other conditions of the button, checked by precheckStatusChange().
	 * @param  string[]             $right       Right the card asks for.
	 * @param  string[]             $readright   Right the REST method checks too, when not the same.
	 * @param  string               $description Description for the model.
	 * @param  array<string,string> $params      Arguments other than the document.
	 * @param  string[]             $pass        Arguments given to the REST method as the model sends them.
	 * @param  array<string,mixed>  $fixed       Arguments the call always carries, whatever the model sends.
	 * @param  string[]             $setupOff    Setup constants that remove the button from the card, so the tool too.
	 * @param  string               $stock       Constant that makes the validation move stock (the stock goes back), '' for none.
	 * @param  array<string,mixed>  $extra       Other keys of the write: 'preview_by' (a confirmation per value of an argument), 'pass_words' (values said in words).
	 * @return array<string,mixed>               Method enrichment.
	 */
	private function statusMethod($suffix, $label, $class, $preview, array $states, $stateError, array $card, array $right, array $readright, $description, array $params = array(), array $pass = array(), array $fixed = array(), array $setupOff = array(), $stock = '', array $extra = array())
	{
		$write = array(
			'kind' => 'action',
			'preview' => $preview,
			'object' => $class,
			'label' => $label,
			'target' => 'id',
			'lookup' => 'ref',
			'states' => $states,
			'state_error' => $stateError,
			'card' => $card,
			'pass' => $pass,
			'fixed' => $fixed,
			'right' => $right
		);
		if ($readright) {
			$write['read_right'] = $readright;
		}
		if ($stock !== '') {
			$write['stock'] = $stock;
			$write['stock_back'] = true;
		}
		$write = array_merge($write, $extra);

		return array(
			'suffix' => $suffix,
			'setup_off' => $setupOff,
			'description' => $description." Give 'id' (the ".$label.": rowid, or its ref). The user confirms before anything is written.",
			'write' => $write,
			'params' => array_merge(array('id' => "The ".$label.": rowid, or its ref."), $params)
		);
	}

	/**
	 * Enrichment of a line method of a draft document: change, delete or, for an
	 * intervention, add one line.
	 *
	 * @param  string   $action  'update', 'delete' or 'add'.
	 * @param  string   $label   Document name, as the model reads it.
	 * @param  string   $class   Business class of the document.
	 * @param  string[] $right   Right needed to write.
	 * @param  string   $profile Line shape: 'product', 'supplier', 'supplier_order', 'contract' or 'intervention'.
	 * @return array{suffix:string,description:string,write:array<string,mixed>,params:array<string,string>} Method enrichment.
	 */
	private function lineMethod($action, $label, $class, array $right, $profile)
	{
		$fields = ($profile === 'intervention') ? array(
			'desc' => "Text of the line.",
			'date' => "Date of the work, YYYY-MM-DD.",
			'duration' => "Time spent, in hours (1.5 for 1h30)."
		) : array(
			'qty' => "New quantity.",
			'subprice' => "New unit price excl. tax.",
			'remise_percent' => "New discount, in %.",
			'tva_tx' => "New VAT rate.",
			'desc' => "New text of the line.",
			'unit' => "New unit, by name (piece, kg, hour...)."
		);
		if ($profile === 'supplier') {
			unset($fields['desc']);	// FactureFournisseur::updateline() keeps the old text
		}
		if ($profile === 'expense') {
			// A line of an expense report: what was spent, when, how much, tax included.
			$fields = array(
				'date' => "Date of the expense, YYYY-MM-DD.",
				'type' => "Kind of expense: a code or a name of the expense types of this Dolibarr (e.g. TF_LUNCH, hotel, toll, mileage).",
				'qty' => "Quantity: 1 by default, the kilometres for a mileage line.",
				'value_unit' => "Unit amount INCLUDING tax. On a receipt with several VAT rates, the amount including tax of the one rate of this line.",
				'vatrate' => "VAT rate shown on the receipt for this amount, in % (0 when there is none). One rate per line, among the rates of the VAT dictionary of the company: another rate is refused with the list.",
				'comments' => "Free text: supplier, place, reason.",
				'project' => "Project the expense is for: rowid or ref."
			);
		}
		if ($profile === 'logistic') {
			// A reception or shipment line moves stock: its quantity and its warehouse, nothing priced.
			$fields = array(
				'qty' => "New quantity.",
				'warehouse' => "New warehouse, by name or rowid."
			);
		}
		$which = array(
			'line' => ($profile === 'expense') ? "The line: its position on the report (1 = first), or words of its type or comment." : "The line: its position as shown on the document (1 = first), or its product ref or label.",
			'lineid' => "Rowid of the line, when known from a read of the document."
		);
		$params = array('id' => "The draft ".$label.": rowid, or its ref.");
		if ($action === 'add') {
			$description = "Add ONE line (work done) to a DRAFT ".$label.". Give 'id', desc, and date and duration. The user confirms before anything is written.";
			if ($profile === 'expense') {
				$description = "Add ONE expense to a DRAFT ".$label.": one call per receipt, and one per VAT rate when a receipt shows several (a restaurant bill with food and drinks: one line per rate, each with the amount INCLUDING tax of that rate, the lines adding up to the total paid). Give 'id', date, type and value_unit (the amount INCLUDING tax), plus qty and vatrate when they are not 1 and 0. The user confirms before anything is written.";
			}
			$params += $fields;
		} elseif ($action === 'update') {
			$description = "Change ONE line of a DRAFT ".$label.". Give 'id', the line ('line' or 'lineid') and ONLY what changes: ".implode(', ', array_keys($fields)).".".($profile === 'expense' ? "" : " The product of a line cannot be changed: delete the line and add another.")." The user confirms before anything is written.";
			$params += $which + $fields;
		} else {
			$description = "Delete ONE line of a DRAFT ".$label.". Give 'id' and the line ('line' or 'lineid'). The user confirms before anything is written.";
			$params += $which;
		}

		return array(
			'suffix' => $action.'_line',
			'description' => $description,
			'write' => array(
				'kind' => 'line',
				'line_action' => $action,
				'line_profile' => $profile,
				'preview' => ($action === 'add') ? 'AIPreviewAddInterventionLine' : ($action === 'update' ? 'AIPreviewChangeDocumentLine' : 'AIPreviewDeleteDocumentLine'),
				'object' => $class,
				'label' => $label,
				'target' => 'id',
				'lookup' => 'ref',
				'fields' => ($action === 'delete') ? array() : array_keys($fields),
				'right' => $right
			),
			'params' => $params
		);
	}

	/**
	 * Enrichment of the put method of a document header: the listed fields of a
	 * draft, confirmed with their old and new value.
	 *
	 * @param  string   $label       Document name, as the model reads it.
	 * @param  string   $class       Business class of the document.
	 * @param  string[] $right       Right needed to write.
	 * @param  string[] $readright   Right needed to read.
	 * @param  string[] $access      Feature, table and subfeature, as the REST class checks them.
	 * @param  string   $extrafields Element of its extra fields.
	 * @param  array<string,array{0:array<string,mixed>,1:string}> $fields Field => schema and label key.
	 * @return array<string,mixed> Method enrichment.
	 */
	private function headerUpdateMethod($label, $class, array $right, array $readright, array $access, $extrafields, array $fields)
	{
		$update = array();
		$labels = array();
		$dates = array();
		foreach ($fields as $name => $f) {
			$update[$name] = $f[0];
			$labels[$name] = $f[1];
			if (strpos((string) ($f[0]['description'] ?? ''), 'timestamp') !== false) {
				$dates[] = $name;
			}
		}
		$update['array_options'] = array('type' => 'object', 'description' => 'Extra fields by their options_ code, e.g. {"options_mycode": "value"}.');

		return array(
			'suffix' => 'update',
			'description' => "Update header fields of a DRAFT ".$label." after confirmation: ".implode(', ', array_keys($update)).". Identify it by id or exact ref. Omitted fields are preserved. Status, totals, third party and lines cannot be changed here.",
			'write' => array(
				'parent' => 'id', 'ref' => 'ref', 'object' => $class, 'label' => $label,
				'right' => $right, 'read_right' => $readright, 'access' => $access,
				'draft_only' => true,
				'preview' => 'AIPreviewUpdateRecord',
				'update' => $update,
				'preview_labels' => $labels,
				'preview_dates' => $dates,
				'preview_objects' => isset($update['fk_project']) ? array('fk_project' => 'Project') : array(),
				'extrafields' => $extrafields,
				'references' => isset($update['fk_project']) ? array('fk_project' => array('projet', 'projet', '')) : array()
			)
		);
	}

	/**
	 * Describe bounded edits of an existing project.
	 *
	 * @return array<string,mixed> Method enrichment
	 */
	private function projectUpdateMethod()
	{
		return [
			'suffix' => 'update',
			'description' => 'Partially update a draft or open project by exactly one positive id or exact ref. Omitted fields stay unchanged; empty text clears it, null clears a date. Project dates have day precision in the server timezone. The user confirms old-to-new values. No status, sharing, ownership, contacts, tasks or extrafield changes.',
			'write' => [
				'preview' => 'AIPreviewUpdateProject',
				'right' => ['projet', 'creer'], 'read_right' => ['projet', 'lire'],
				'parent' => 'id', 'ref' => 'ref', 'object' => 'Project',
				'access' => ['project', '', ''], 'project_update' => true,
				'trim_fields' => ['title', 'description', 'note_public', 'note_private'],
				'sanitize_fields' => ['title' => 'alphanohtml', 'description' => 'restricthtml', 'note_public' => 'restricthtml', 'note_private' => 'restricthtml'],
				'preview_labels' => ['title' => 'Label', 'description' => 'Description', 'note_public' => 'NotePublic', 'note_private' => 'NotePrivate', 'date_start' => 'DateStart', 'date_end' => 'DateEnd'],
				'preview_dates' => ['date_start', 'date_end'], 'preview_dateonly' => true,
				'compact_result' => true,
				'update' => [
					'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
					'description' => ['type' => 'string'], 'note_public' => ['type' => 'string'], 'note_private' => ['type' => 'string'],
					'date_start' => ['type' => ['integer', 'null'], 'minimum' => 1, 'description' => 'Unix timestamp, or null to clear. Day precision in the server timezone.'],
					'date_end' => ['type' => ['integer', 'null'], 'minimum' => 1, 'description' => 'Unix timestamp, or null to clear. Must not precede the resulting start date.']
				]
			]
		];
	}

	/**
	 * Load the REST API runtime (Restler autoloader + DolibarrApi base classes),
	 * mirroring the bootstrap sequence of htdocs/api/index.php, so that the
	 * endpoint classes (which extend DolibarrApi and throw RestException) can be
	 * loaded and executed outside the Restler HTTP runtime.
	 *
	 * @return void
	 */
	private function loadApiRuntime()
	{
		require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';	// dolGetModulesDirs(), getModuleDirForApiClass() — main.inc.php loads this only conditionally; api/index.php requires it explicitly for the same reason
		require_once DOL_DOCUMENT_ROOT . '/includes/restler/framework/Luracast/Restler/AutoLoader.php';
		$previousloaders = spl_autoload_functions();
		$loader = Luracast\Restler\AutoLoader::instance();
		spl_autoload_register($loader);
		require_once DOL_DOCUMENT_ROOT . '/api/class/api.class.php';
		require_once DOL_DOCUMENT_ROOT . '/api/class/api_access.class.php';
		// Luracast\Restler\AutoLoader::instance() (called here and by api_access.class.php) unregisters all the other autoloaders
		// (the Composer one, the one of PHPUnit...). Put them back: outside of the Restler HTTP runtime, the rest of the code still
		// needs them to load the classes that are not loaded yet.
		foreach ($previousloaders as $previousloader) {
			spl_autoload_register($previousloader);
		}
	}

	/**
	 * Discover the REST API endpoints of every enabled module.
	 *
	 * The walk itself lives in dolGetApiEndpoints(), shared with
	 * htdocs/api/index.php, so the bridge exposes exactly the API surface the REST
	 * layer exposes - external modules included - instead of a copy of that scan
	 * kept in step by hand.
	 *
	 * What stays here is what is the bridge's own: the key is the file suffix and
	 * not the class name, because it is the tool name the model sees; the framework
	 * endpoints are left out; and the class is still resolved lazily by
	 * resolveEndpointClass(), which is also where the label is taken from the class
	 * docblock.
	 *
	 * @return array<string, array{module:string, path:string, candidate:string, class:string, label:string}> Endpoints keyed by name
	 */
	private function discoverEndpoints(): array
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/api.lib.php';

		$endpoints = [];

		foreach (dolGetApiEndpoints(true, true) as $endpoint) {
			$regapi = [];
			$file = basename($endpoint['path']);
			if (in_array($file, ['api_setup.class.php', 'api_login.class.php', 'api_status.class.php'], true)) {
				continue;	// Framework plumbing, not business endpoints. api_access is left out by the shared scan.
			}
			if (!preg_match("/^api_(.*)\\.class\\.php$/i", $file, $regapi)) {
				continue;
			}

			$key = strtolower($regapi[1]);
			if (isset($endpoints[$key])) {
				continue;	// First module wins, as in the REST layer.
			}

			$endpoints[$key] = [
				// The name isModEnabled() answers to, which is not always the name of the
				// module directory: see dolGetModuleNameForEnabled().
				'module' => dolGetModuleNameForEnabled($endpoint['module']),
				'path' => $endpoint['path'],
				'candidate' => str_replace('_', '', ucwords($regapi[1])),
				'class' => '',	// resolved lazily by resolveEndpointClass()
				'label' => $this->enrichments[$key]['label'] ?? $key,
			];
		}

		return $endpoints;
	}

	/**
	 * Load an endpoint's api file and resolve its real class name (lazy, cached
	 * in $this->endpoints). class_exists() is case-insensitive, so the candidate
	 * "Agendaevents" matches the declared AgendaEvents; reflection then recovers
	 * the real spelling.
	 *
	 * @param string $key Endpoint key
	 * @return bool True when the class is resolved
	 */
	private function resolveEndpointClass(string $key): bool
	{
		if ($this->endpoints[$key]['class'] !== '') {
			return true;
		}
		require_once $this->endpoints[$key]['path'];
		$candidate = $this->endpoints[$key]['candidate'];
		$classname = '';
		if (class_exists($candidate.'Api')) {
			$classname = $candidate.'Api';
		} elseif (class_exists($candidate)) {
			$classname = $candidate;
		}
		if ($classname === '') {
			return false;	// api_xxx file without the matching class.
		}
		// $classname passed class_exists() above, so the constructor cannot throw.
		$reflection = new ReflectionClass($classname);
		$this->endpoints[$key]['class'] = $reflection->getName();

		// A key-only label ("paiements") is poor guidance for the model; take
		// the first line of the class docblock when no enrichment names it.
		if ($this->endpoints[$key]['label'] === $key) {
			$classdoc = (string) $reflection->getDocComment();
			if (preg_match('/\*\s+([^@\s\/*][^\n]*)/', $classdoc, $mlabel)) {
				// "API class for contacts" -> "contacts": keep the object, drop the boilerplate.
				$this->endpoints[$key]['label'] = trim(preg_replace('/^API class (for|of)\s+(the\s+)?/i', '', trim($mlabel[1])));
			}
		}

		return true;
	}

	/**
	 * Methods exposed for an endpoint carrying no hand-written entry.
	 *
	 * Deliberately the read-only pair, per the review that merged this bridge
	 * ("we must start with only few methods exposed"). Discovery widens which
	 * endpoints are reachable, never what may be done to them: a write method
	 * still has to be whitelisted consciously, behind a confirmation gate.
	 *
	 * @return array<string, array{}> Method name => empty enrichment
	 */
	private function defaultMethods(): array
	{
		return ['index' => [], 'get' => []];
	}

	/**
	 * Groups of tools to build: enrichment key => key of the discovered endpoint
	 * whose REST class it calls. An enrichment calls the endpoint of the same
	 * name, unless it names another one with 'endpoint' (several groups of tools
	 * can share one REST class). Ordered by endpoint, as discovered.
	 *
	 * @return array<string, string> Enrichment key => endpoint key
	 */
	private function toolGroups(): array
	{
		$groups = [];
		foreach (array_keys($this->endpoints) as $epkey) {
			foreach ($this->enrichments as $key => $enrichment) {
				if (($enrichment['endpoint'] ?? $key) === $epkey) {
					$groups[$key] = $epkey;
				}
			}
		}

		return $groups;
	}

	/**
	 * Arguments a tool forces on its call ('fixed_params' of its enrichment),
	 * whatever the caller sent: the documents area of a group of documents tools.
	 *
	 * @param  string              $toolName Tool name.
	 * @param  array<string,mixed> $args     Tool arguments as sent.
	 * @return array<string,mixed>           Arguments with the fixed ones set.
	 */
	private function applyFixedParams(string $toolName, array $args)
	{
		$meta = $this->methodMetaFor($toolName);
		foreach ((array) ($meta['fixed_params'] ?? array()) as $pname => $value) {
			$args[$pname] = $value;
		}

		return $args;
	}

	/**
	 * Apply the AI_MCP_API_BRIDGE_METHODS restriction. Intersection only: the
	 * constant can narrow what the whitelist exposes — on every endpoint,
	 * enriched or not — but can never add a method to it, so it can never turn
	 * on a write method behind the whitelist's back.
	 *
	 * @param array<string, array{suffix?:string, description?:string, params?:array<string,string>}> $methods Whitelisted methods
	 * @return array<string, array{suffix?:string, description?:string, params?:array<string,string>}> Restricted methods
	 */
	private function applyMethodRestriction(array $methods): array
	{
		$configured = getDolGlobalString('AI_MCP_API_BRIDGE_METHODS');
		if ($configured === '') {
			return $methods;
		}
		$allowed = array_map('trim', explode(',', $configured));
		return array_intersect_key($methods, array_flip($allowed));
	}

	/**
	 * Returns tool definitions derived from the enabled REST API endpoints.
	 *
	 * @return list<array<string, mixed>> Array of tool definitions.
	 */
	public function getDefinitions(): array
	{
		if ($this->defs !== null) {
			return $this->defs;
		}

		// Cross-request cache of the generated definitions: the directory scans
		// and the per-method reflection/docblock work below produce the same
		// result for a given set of enabled modules, so it is generated once
		// and reread from a JSON file until something relevant changes. The
		// routes and the endpoint map ride along because execute() needs them
		// (the endpoint class itself is still required lazily at call time).
		$cachettl = getDolGlobalInt('AI_MCP_BRIDGE_DEFS_CACHE_TTL', 86400);
		$cachefile = ($cachettl > 0) ? $this->defsCacheFile() : '';
		if ($cachefile !== '' && is_readable($cachefile) && (dol_now() - (int) filemtime($cachefile)) < $cachettl) {
			$payload = json_decode((string) file_get_contents($cachefile), true);
			if (is_array($payload) && isset($payload['defs'], $payload['routes'], $payload['endpoints'])
				&& is_array($payload['defs']) && is_array($payload['routes']) && is_array($payload['endpoints'])) {
				$this->defs = $payload['defs'];
				$this->routes = $payload['routes'];
				$this->endpoints = $payload['endpoints'];

				return $this->defs;
			}
		}

		$this->loadApiRuntime();

		$this->defs = [];
		$this->routes = [];
		$this->endpoints = $this->discoverEndpoints();

		foreach ($this->toolGroups() as $key => $epkey) {
			// Endpoint whitelist, per the review that merged the bridge in
			// #39856 ("we should add a whitelist of api we think it is enable
			// for ai"): a discovered endpoint is exposed only when it carries a
			// hand-written $enrichments entry. Discovery decides what is
			// reachable; the enrichment entry is the conscious line that makes
			// it exposed. Removing this guard means auto-exposing every enabled
			// module's endpoints — an explicit decision to make, not a default.
			if (!isset($this->enrichments[$key])) {
				continue;
			}
			// Method whitelist: only the listed methods are exposed — nothing
			// else, whatever reflection could find on the API class. Enriched
			// endpoints without a 'methods' key fall back to the read-only pair.
			$methods = $this->applyMethodRestriction($this->enrichments[$key]['methods'] ?? $this->defaultMethods());
			if (empty($methods) || !$this->resolveEndpointClass($epkey)) {
				continue;	// nothing left to expose, or api file without its class
			}
			$ep = $this->endpoints[$epkey];	// re-read: 'class' is now resolved
			$ep['label'] = $this->enrichments[$key]['label'] ?? $ep['label'];

			foreach ($methods as $method => $meta) {
				// A method may need an optional module beyond its endpoint's own
				// (e.g. products getVariants needs Variants): skip when off, so
				// the tool does not exist instead of failing opaquely.
				if (!empty($meta['module']) && !isModEnabled($meta['module'])) {
					continue;
				}
				// A method that only works in a mode of the setup (a price mode)
				// does not exist when that mode is off.
				if (!empty($meta['setup']) && !$this->setupAllows((array) $meta['setup'])) {
					continue;
				}
				// A button the setup removes from the card: no tool either.
				if (!empty($meta['setup_off']) && $this->setupAllows((array) $meta['setup_off'])) {
					continue;
				}
				if (!method_exists($ep['class'], $method)) {
					continue;	// whitelisted method absent in this Dolibarr version
				}
				$suffix = $meta['suffix'] ?? ($method === 'index' ? 'list' : strtolower($method));
				$toolname = 'api_' . $key . '_' . $suffix;
				$def = $this->buildToolDefinition($ep, $key, $method, $toolname, $meta);
				if ($def) {
					$def['categories'] = self::ENDPOINT_CATEGORIES[$key] ?? array('billing', 'commercial', 'thirdparty', 'stock', 'project', 'reporting');
					$def['objects'] = array($key);
					$def['objectlabel'] = (string) $ep['label'];
					$words = array_intersect_key($this->enrichments[$key], array_flip(array('langs', 'keys', 'synonyms', 'combines')));
					if (!empty($words)) {
						$def['vocabulary'] = array($key => $words + array_intersect_key($this->enrichments[$key], array('element' => 1, 'fields' => 1, 'label' => 1)));
					}
					$this->defs[] = $def;
					$this->routes[$toolname] = [$key, $method];
				}
			}
		}

		foreach (array_keys(self::MERGED_TOOLS) as $mergedName) {
			if (!empty(self::MERGED_TOOLS[$mergedName]['statuses'])) {
				$this->mergeStatusTool($mergedName);
			} else {
				$this->mergeTools($mergedName);
			}
		}

		// Alphabetical order of the tool names (merged tools are appended at the end by mergeTools()).
		$toolnames = array_map('strval', array_column($this->defs, 'name'));
		array_multisort($toolnames, SORT_STRING, $this->defs);

		if ($cachefile !== '') {
			$this->writeDefsCache($cachefile);
		}

		return $this->defs;
	}

	/**
	 * Replace every api_<endpoint>_<suffix> definition of a MERGED_TOOLS entry by the
	 * single generic tool. The routes of the original tools are kept: execute() and
	 * the write gate dispatch the generic tool to them according to its 'object' argument.
	 *
	 * @param  string $mergedName Name of the generic tool, key of MERGED_TOOLS.
	 * @return void
	 */
	private function mergeTools($mergedName)
	{
		$mconf = self::MERGED_TOOLS[$mergedName];
		$viaconf = $mconf['via'] ?? array();
		$viadef = null;
		$merged = array();
		$kept = array();
		foreach ((array) $this->defs as $def) {
			$name = (string) ($def['name'] ?? '');
			if (!empty($viaconf) && $name === $viaconf['tool']) {
				$viadef = $def;
			} elseif (isset($this->routes[$name]) && $name === 'api_'.$this->routes[$name][0].'_'.$mconf['suffix']) {
				$merged[$this->routes[$name][0]] = $def;
			} else {
				$kept[] = $def;
			}
		}

		// Objects with no tool of their own run the 'via' tool, its 'arg' argument given by 'object'.
		$viaobjects = array();
		if ($viadef !== null) {
			foreach ($viaconf['objects'] as $obj => $typeandmodule) {
				// @phan-suppress-next-line PhanTypeInvalidDimOffset
				if (!isset($merged[$obj]) && isModEnabled($typeandmodule[1])) {
					$viaobjects[] = $obj;
				}
			}
			if (empty($viaobjects)) {
				$kept[] = $viadef;
			} else {
				unset($viadef['inputSchema']['properties'][$viaconf['arg']]);
				$viadef['inputSchema']['required'] = array_values(array_diff((array) ($viadef['inputSchema']['required'] ?? array()), array($viaconf['arg'])));
			}
		}
		if (empty($merged) && empty($viaobjects)) {
			return;
		}
		$sources = $merged;
		foreach ($viaobjects as $obj) {
			$sources[$obj] = $viadef;
		}

		// Arguments: the union of those of the merged tools, required when required by all.
		$properties = array('object' => array('type' => 'string', 'enum' => array_keys($sources), 'description' => $mconf['object']));
		$required = null;
		$objectsOf = array();
		$categories = array();
		$descriptions = array();
		$vocabulary = array();
		foreach ($sources as $key => $def) {
			foreach ((array) ($def['inputSchema']['properties'] ?? array()) as $pname => $pdef) {
				$objectsOf[$pname][] = $key;
				if (!isset($properties[$pname])) {
					$properties[$pname] = $pdef;
				} elseif (isset($pdef['type']) && isset($properties[$pname]['type']) && $pdef['type'] !== $properties[$pname]['type']) {
					// Typed differently by the merged tools (a rowid, or a rowid or ref): a string carries both.
					$properties[$pname]['type'] = 'string';
				}
			}
			$required = ($required === null) ? (array) ($def['inputSchema']['required'] ?? array()) : array_intersect($required, (array) ($def['inputSchema']['required'] ?? array()));
			$categories = array_merge($categories, (array) ($def['categories'] ?? array()));
			if (isset($merged[$key])) {
				$descriptions[] = $key.': '.(string) ($def['description'] ?? '');
				$vocabulary = array_merge($vocabulary, (array) ($def['vocabulary'] ?? array()));
			}
		}
		if (!empty($viaobjects)) {
			$descriptions[] = implode(', ', $viaobjects).': '.$viaconf['description'];
		}
		foreach ($mconf['params'] as $pname => $pdesc) {
			$properties[$pname] = array_merge(array('type' => 'string'), $properties[$pname] ?? array(), array('description' => $pdesc));
		}
		// An argument only some objects take says which.
		foreach ($objectsOf as $pname => $keys) {
			if (!isset($mconf['params'][$pname]) && count($keys) < count($sources)) {
				$properties[$pname]['description'] = trim(rtrim((string) ($properties[$pname]['description'] ?? ''), '. ').'. Only for: '.implode(', ', $keys).'.');
			}
		}

		$kept[] = array(
			'name' => $mergedName,
			'description' => $mconf['description'].' '.implode(' ', $descriptions),
			'inputSchema' => array('type' => 'object', 'properties' => $properties, 'required' => array_values(array_unique(array_merge(array('object'), (array) $required)))),
			'categories' => array_values(array_unique($categories)),
			'objects' => array_keys($sources),
			'vocabulary' => $vocabulary
		);
		$this->defs = $kept;
	}

	/**
	 * Replace every status change tool of one endpoint (validate, set back to
	 * draft, classify billed...) by a single tool whose 'status' argument
	 * chooses the change. The routes of the original tools are kept: execute()
	 * and the write gate dispatch the merged tool to them according to its
	 * 'status' argument.
	 *
	 * @param  string $mergedName Name of the merged tool, key of MERGED_TOOLS.
	 * @return void
	 */
	private function mergeStatusTool($mergedName)
	{
		$mconf = self::MERGED_TOOLS[$mergedName];
		$endpoint = (string) $mconf['endpoint'];
		$byName = array();
		foreach ((array) $mconf['statuses'] as $status => $suffix) {
			$byName['api_'.$endpoint.'_'.$suffix] = (string) $status;
		}

		$merged = array();
		$kept = array();
		foreach ((array) $this->defs as $def) {
			$name = (string) ($def['name'] ?? '');
			if (isset($byName[$name]) && (($this->routes[$name][0] ?? '') === $endpoint)) {
				$merged[$byName[$name]] = $def;
			} else {
				$kept[] = $def;
			}
		}
		if (empty($merged)) {
			return;
		}
		$this->defs = $kept;

		// The statuses in the order they are declared, the arguments: the union
		// of those of the merged tools, required when required by all.
		$sources = array();
		foreach ($byName as $status) {
			if (isset($merged[$status])) {
				$sources[$status] = $merged[$status];
			}
		}
		$arg = (string) ($mconf['arg'] ?? 'status');
		$properties = array($arg => array('type' => 'string', 'enum' => array_keys($sources), 'description' => (string) $mconf[$arg]));
		$required = null;
		$statusesOf = array();
		$categories = array();
		$descriptions = array();
		$vocabulary = array();
		foreach ($sources as $status => $def) {
			foreach ((array) ($def['inputSchema']['properties'] ?? array()) as $pname => $pdef) {
				$statusesOf[$pname][] = $status;
				if (!isset($properties[$pname])) {
					$properties[$pname] = $pdef;
				} elseif (isset($pdef['type']) && isset($properties[$pname]['type']) && $pdef['type'] !== $properties[$pname]['type']) {
					$properties[$pname]['type'] = 'string';
				}
			}
			$required = ($required === null) ? (array) ($def['inputSchema']['required'] ?? array()) : array_intersect($required, (array) ($def['inputSchema']['required'] ?? array()));
			$categories = array_merge($categories, (array) ($def['categories'] ?? array()));
			$descriptions[] = $status.': '.(string) ($def['description'] ?? '');
			$vocabulary = array_merge($vocabulary, (array) ($def['vocabulary'] ?? array()));
		}
		foreach ((array) $mconf['params'] as $pname => $pdesc) {
			$properties[$pname] = array_merge(array('type' => 'string'), $properties[$pname] ?? array(), array('description' => $pdesc));
		}
		// An argument only some statuses take says which.
		foreach ($statusesOf as $pname => $statuses) {
			if ($pname !== $arg && !isset($mconf['params'][$pname]) && count($statuses) < count($sources)) {
				$properties[$pname]['description'] = trim(rtrim((string) ($properties[$pname]['description'] ?? ''), '. ').'. Only for: '.implode(', ', $statuses).'.');
			}
		}

		$this->defs[] = array(
			'name' => $mergedName,
			'description' => $mconf['description'].' '.implode(' ', $descriptions),
			'inputSchema' => array('type' => 'object', 'properties' => $properties, 'required' => array_values(array_unique(array_merge(array($arg), (array) $required)))),
			'categories' => array_values(array_unique($categories)),
			'objects' => array($endpoint),
			'vocabulary' => $vocabulary
		);
	}

	/**
	 * Original tool a generic tool of MERGED_TOOLS runs, from its 'object' argument.
	 *
	 * @param  string              $name Tool name.
	 * @param  array<string,mixed> $args Tool arguments.
	 * @return string|null                Original tool name, '' when 'object' names none, null when not a generic tool.
	 */
	private function mergedToolTarget($name, array $args)
	{
		if (!isset(self::MERGED_TOOLS[$name])) {
			return null;
		}
		$this->getDefinitions();	// ensure routes are built
		$mconf = self::MERGED_TOOLS[$name];
		// A merge of the status changes of one endpoint: the value of the
		// 'status' argument names the tool that performs the change.
		if (!empty($mconf['statuses'])) {
			$status = (string) ($args[$this->mergedToolArg($name)] ?? '');
			if (!isset($mconf['statuses'][$status])) {
				return '';
			}
			$target = 'api_'.$mconf['endpoint'].'_'.$mconf['statuses'][$status];

			return !empty($this->routes[$target]) ? $target : '';
		}
		$object = (string) ($args['object'] ?? '');
		$target = 'api_'.$object.'_'.self::MERGED_TOOLS[$name]['suffix'];
		if (!preg_match('/^[a-z0-9_]+$/', $object)) {
			return '';
		}
		if (empty($this->routes[$target])) {
			// No tool of its own: the 'via' tool, when it serves this object.
			$via = self::MERGED_TOOLS[$name]['via'] ?? array();
			// @phan-suppress-next-line PhanTypeInvalidDimOffset
			if (!empty($via['objects'][$object]) && isModEnabled($via['objects'][$object][1]) && !empty($this->routes[$via['tool']])) {
				return $via['tool'];
			}
			return '';
		}

		return $target;
	}

	/**
	 * Whether a generic tool of MERGED_TOOLS writes: its original tools do.
	 *
	 * @param  string $name Generic tool name.
	 * @return bool
	 */
	private function mergedToolWrites($name)
	{
		$mconf = self::MERGED_TOOLS[$name];
		if (!empty($mconf['statuses'])) {
			foreach ((array) $mconf['statuses'] as $suffix) {
				$toolName = 'api_'.$mconf['endpoint'].'_'.$suffix;
				if (!empty($this->routes[$toolName])) {
					return !empty($this->writeMetaFor($toolName));
				}
			}

			return false;
		}
		foreach (array_keys($this->routes) as $toolName) {
			if ($toolName === 'api_'.$this->routes[$toolName][0].'_'.$mconf['suffix']) {
				return !empty($this->writeMetaFor($toolName));
			}
		}

		return false;
	}

	/**
	 * The argument a generic tool of MERGED_TOOLS dispatches on: 'object' for
	 * a merge across endpoints, the lifecycle status for a merge of the status
	 * changes of one endpoint.
	 *
	 * @param  string $name Generic tool name, key of MERGED_TOOLS.
	 * @return string       Argument name.
	 */
	private function mergedToolArg($name)
	{
		return (string) (self::MERGED_TOOLS[$name]['arg'] ?? 'object');
	}

	/**
	 * The rights an original tool declares, checked when a generic tool runs it:
	 * the generic tool itself declares none since they depend on the object.
	 *
	 * @param  string $target Original tool name.
	 * @return string         Error message, or '' when the user holds the rights.
	 */
	private function mergedToolRightsRefusal($target)
	{
		global $langs;

		$declared = $this->getRequiredRights($target);
		if (!is_array($declared)) {
			return '';
		}
		foreach ($declared as $right) {
			$right = array_values((array) $right);
			if (empty($right[0]) || !$this->user->hasRight($right[0], $right[1] ?? '', $right[2] ?? '')) {
				$langs->load('errors');

				return $langs->transnoentitiesnoconv('NotEnoughPermissions');
			}
		}

		return '';
	}

	/**
	 * Whether one of these setup constants is on.
	 *
	 * @param  string[] $consts Constant names.
	 * @return bool
	 */
	private function setupAllows(array $consts)
	{
		foreach ($consts as $const) {
			if (getDolGlobalString($const)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Path of the definitions cache file for the CURRENT state, or '' when no
	 * writable temp directory exists. The state signature is part of the file
	 * name, so any relevant change - a module (de)activated, a Dolibarr
	 * upgrade, another entity, an edit of this file (which holds the
	 * enrichments), or a change of the DB-driven restrictions
	 * (AI_MCP_API_BRIDGE_METHODS) - simply points to a
	 * different file: no explicit invalidation hook to maintain, and an
	 * administrator RESTRICTING what the AI may reach takes effect on the
	 * very next request (review sonikf). External-module API updates that
	 * change none of these are covered by the TTL.
	 *
	 * @return string Absolute cache file path, or '' to skip caching
	 */
	private function defsCacheFile()
	{
		global $conf;

		$dir = '';
		if (!empty($conf->ai->multidir_temp[$conf->entity])) {
			$dir = $conf->ai->multidir_temp[$conf->entity];
		} elseif (!empty($conf->ai->dir_temp)) {
			$dir = $conf->ai->dir_temp;
		}
		if (empty($dir) || dol_mkdir($dir) < 0) {
			return '';
		}

		$modules = array_map('strval', array_values((array) $conf->modules));
		sort($modules);
		$signature = implode(',', $modules).'|'.DOL_VERSION.'|'.((int) $conf->entity).'|'.((int) @filemtime(__FILE__)).'|'.DOL_DOCUMENT_ROOT;
		// Security-relevant runtime restrictions live in the DATABASE, not in
		// this file: they must be part of the signature too, or restricting
		// them would silently keep serving the wider cached toolset for up to
		// a full TTL (review sonikf on the initial version).
		$signature .= '|'.getDolGlobalString('AI_MCP_API_BRIDGE_METHODS');
		// Dictionary content shown in a tool description: editing the dictionary switches to a fresh cache file.
		$signature .= '|'.$this->socialContributionTypes;
		// The setup the writes are declared with: the validation right and the
		// product fields an edit offers.
		foreach (array('MAIN_USE_ADVANCED_PERMS', 'PRODUCT_PRICE_UNIQ', 'PRODUIT_CUSTOMER_PRICES') as $const) {
			$signature .= '|'.$const.'='.getDolGlobalString($const);
		}
		// The setup modes some methods depend on: turning one on (or off) shows or hides its tools at once.
		foreach ($this->enrichments as $meta) {
			foreach (($meta['methods'] ?? array()) as $mmeta) {
				foreach (array_merge((array) ($mmeta['setup'] ?? array()), (array) ($mmeta['setup_off'] ?? array())) as $const) {
					$signature .= '|'.$const.'='.getDolGlobalString($const);
				}
			}
		}

		return rtrim($dir, '/').'/bridge_tooldefs_'.md5($signature).'.json';
	}

	/**
	 * Persist the generated definitions/routes/endpoints, pruning cache files
	 * of previous states so stale signatures do not pile up. Written to a
	 * temporary name then renamed, so a concurrent reader never sees a
	 * truncated file.
	 *
	 * @param string $cachefile Target file from defsCacheFile()
	 * @return void
	 */
	private function writeDefsCache(string $cachefile)
	{
		$payload = json_encode(array('defs' => $this->defs, 'routes' => $this->routes, 'endpoints' => $this->endpoints));
		if (!is_string($payload)) {
			return;
		}
		foreach ((array) glob(dirname($cachefile).'/bridge_tooldefs_*.json') as $old) {
			if (is_string($old) && $old !== $cachefile) {
				@unlink($old);
			}
		}
		$tmpfile = $cachefile.'.tmp.'.getmypid();
		if (file_put_contents($tmpfile, $payload) !== false) {
			@rename($tmpfile, $cachefile);
		}
	}

	/**
	 * Delete every bridge_tooldefs_*.json cache file of the ai temp directories
	 * (current entity and the other ones), so the tool definitions are rebuilt
	 * from scratch on the next request. Called by the /reload command of the
	 * assistant chat.
	 *
	 * @return int Number of cache files deleted
	 */
	public function purgeDefsCache(): int
	{
		global $conf;

		$dirs = array();
		if (!empty($conf->ai->multidir_temp) && is_array($conf->ai->multidir_temp)) {
			foreach ($conf->ai->multidir_temp as $dir) {
				if (is_string($dir) && $dir !== '') {
					$dirs[] = rtrim($dir, '/');
				}
			}
		}
		if (!empty($conf->ai->dir_temp) && is_string($conf->ai->dir_temp)) {
			$dirs[] = rtrim($conf->ai->dir_temp, '/');
		}

		$count = 0;
		foreach (array_unique($dirs) as $dir) {
			// Same @unlink as writeDefsCache() pruning the previous states: no
			// dol_delete_file() here, files.lib.php is not loaded in every context.
			foreach ((array) glob($dir.'/bridge_tooldefs_*.json') as $file) {
				if (is_string($file) && @unlink($file)) {
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Build one MCP tool definition from an API class method: reflection + docblock
	 * give the skeleton, then the hand-written per-method enrichment is merged over
	 * it ('description' appended, 'params' overriding parameter docs, shared
	 * common docs as last fallback).
	 *
	 * @param array{module:string, path:string, class:string, label:string} $ep Endpoint entry
	 * @param string $key      Endpoint key (e.g. 'thirdparties')
	 * @param string $method   Whitelisted API method name (e.g. 'index', 'get')
	 * @param string $toolname Generated tool name
	 * @param array{suffix?:string, description?:string, params?:array<string,string>} $meta Hand-written enrichment for this method
	 * @return array<string, mixed>|null Tool definition, or null on reflection failure
	 */
	private function buildToolDefinition(array $ep, string $key, string $method, string $toolname, array $meta = [])
	{
		try {
			$rm = new ReflectionMethod($ep['class'], $method);
		} catch (ReflectionException $e) {
			return null;
		}

		$doc = (string) $rm->getDocComment();

		// First docblock line = human description of the endpoint. The leading
		// asterisk of the line is excluded so "/**\n * Foo" yields "Foo", not "* Foo".
		$summary = '';
		if (preg_match('/\*\s+([^@\s\/*][^\n]*)/', $doc, $m)) {
			$summary = trim($m[1]);
		}

		// @param <type> $<name> <description>
		$paramDocs = [];
		if (preg_match_all('/@param\s+(\S+)\s+\$(\w+)\s+([^\n]*)/', $doc, $mm, PREG_SET_ORDER)) {
			foreach ($mm as $pm) {
				$paramDocs[$pm[2]] = ['type' => $pm[1], 'desc' => trim($pm[3])];
			}
		}

		$properties = [];
		$required = [];
		foreach ($rm->getParameters() as $p) {
			$pname = $p->getName();
			$ptype = isset($paramDocs[$pname]) ? $this->docTypeToJson($paramDocs[$pname]['type']) : 'string';
			// Parameter doc priority: hand-written per-method enrichment, then the
			// description guessed from the docblock, then the shared common docs.
			// Exception for the two syntax-bearing params (sqlfilters, sortfield):
			// their API docblocks carry a thin per-endpoint example that would win
			// over — and hide — the full syntax contract (operators, and/or, the
			// unsupported IN, the datec/tms column names), so there the common doc
			// is APPENDED to the docblock description instead of being shadowed.
			$commondesc = (string) ($this->commonParamDocs[$pname] ?? '');
			if ($pname === 'sortfield' && in_array($method, self::DATE_CREATION_LISTS[$key] ?? array(), true)) {
				$commondesc = "Field to sort on, prefixed with 't.' (e.g. 't.rowid', 't.date_creation'). Use the SQL column names: here the creation date is 't.date_creation' (NEVER 't.datec', it does not exist on this table, also in sqlfilters) and last modification 't.tms' (never 'date_modification').";
			}
			if (isset($meta['params'][$pname])) {
				$pdesc = $meta['params'][$pname];
			} elseif (!empty($paramDocs[$pname]['desc'])) {
				$pdesc = $paramDocs[$pname]['desc'];
				if ($pname === 'sqlfilters' && $commondesc !== '') {
					$keptdesc = preg_replace('/.*Syntax example/', 'Example', rtrim($pdesc));
					$pdesc = $commondesc;
					if ($keptdesc) {
						$pdesc .= "\n".$keptdesc;
					}
				}
				if ($pname === 'sortfield' && $commondesc !== '') {
					$pdesc = rtrim((string) $pdesc, '. ').'. '.$commondesc;
				}
			} else {
				$pdesc = $commondesc;
			}
			// The API docblocks carry Restler's inline validation tags. They are
			// markup, not prose: left in place they reach the model as noise
			// ("... (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}"). Lift the
			// ones JSON Schema can express into real constraints, and drop the
			// rest from the text.
			$constraints = [];
			$pdesc = $this->liftInlineTags($pdesc, $ptype, $constraints);

			$prop = [
				'type' => $ptype,
				'description' => $pdesc
			];
			$prop += $constraints;
			if ($pname === 'id' && !empty($meta['id_me'])) {
				$prop['type'] = array('integer', 'string');	// a rowid or 'me', resolved by execute()
			}
			if ($p->isOptional()) {
				try {
					$prop['default'] = ($pname == 'limit') ? self::BRIDGE_DEFAULT_LIMIT : $p->getDefaultValue();
				} catch (ReflectionException $e) {
					// keep without default
				}
			} else {
				$required[] = $pname;
			}
			$properties[$pname] = $prop;
		}

		// A create receives one request_data body, which tells the model nothing:
		// show the fields it accepts instead, flat, as the call is made. A line
		// added to an existing record ('parent') keeps the API's own parameters.
		if (!empty($meta['write']) && empty($meta['write']['parent']) && !empty($meta['params'])) {
			$properties = [];
			$required = [];
			foreach ($meta['params'] as $pname => $pdesc) {
				if ($pname === 'lines') {
					// Lines of a commercial document, unless the write declares its own
					// line fields (a reception names a warehouse and a cost price, not a VAT rate).
					$lineFields = !empty($meta['write']['line_fields']) ? $meta['write']['line_fields'] : [
						'product_ref' => ['type' => 'string', 'description' => 'Ref or label of a catalogue product.'],
						'desc' => ['type' => 'string', 'description' => 'Free text, for a line with no product.'],
						'qty' => ['type' => 'number'],
						'unit' => ['type' => 'string', 'description' => 'Unit as said, e.g. pieces, kg, hour. Omit to use the product unit.'],
						'subprice' => ['type' => 'number', 'description' => 'Unit price excl. tax. Omit to use the catalogue price.'],
						'tva_tx' => ['type' => 'number', 'description' => 'VAT rate. Omit to use the default rate.']
					];
					$properties[$pname] = [
						'type' => 'array',
						'description' => $pdesc,
						'items' => [
							'type' => 'object',
							'properties' => $lineFields
						]
					];
					continue;
				}
				if ($pname === 'array_options') {
					// Code => value: the codes are the instance's own, so none is listed.
					$properties[$pname] = ['type' => 'object', 'description' => $pdesc];
					continue;
				}
				if (!empty($meta['write']['list_fields'][$pname])) {
					// A list of objects (e.g. the replacements of a content)
					$properties[$pname] = ['type' => 'array', 'description' => $pdesc, 'items' => ['type' => 'object', 'properties' => $meta['write']['list_fields'][$pname]]];
					continue;
				}
				$properties[$pname] = ['type' => 'string', 'description' => $pdesc];
			}
			foreach ((array) ($meta['write']['required'] ?? array()) as $pname) {
				$required[] = $pname;
			}
		}

		// One tool for a get by rowid or by another key ('get_by' maps an argument
		// such as ref or email to the API method used when no id is given): id
		// becomes optional and the parameters of that method are added (all
		// optional, the API method checks them). A method without id (a statistic) gets the parameters too.
		foreach ((array) ($meta['get_by'] ?? array()) as $byarg => $bymethod) {
			if (method_exists($ep['class'], (string) $bymethod)) {
				if (isset($properties['id'])) {
					$properties['id']['default'] = 0;
					$required = array_values(array_diff($required, array('id')));
				}
				$byrm = new ReflectionMethod($ep['class'], (string) $bymethod);
				$bydoc = (string) $byrm->getDocComment();
				foreach ($byrm->getParameters() as $byp) {
					$bypname = $byp->getName();
					if (isset($properties[$bypname])) {
						continue;
					}
					$bytype = preg_match('/@param\s+(\S+)\s+\$'.$bypname.'\b/', $bydoc, $bym) ? $this->docTypeToJson($bym[1]) : 'string';
					$properties[$bypname] = ['type' => $bytype, 'description' => (string) ($meta['params'][$bypname] ?? "Exact ".$bypname.", alternative to id.")];
				}
			}
		}

		// 'with_lines': an argument of the bridge only (the REST method always returns the lines), applied by execute().
		if (!empty($meta['with_lines']) && !isset($properties['withLines'])) {
			$properties['withLines'] = ['type' => 'boolean', 'description' => (string) ($meta['params']['withLines'] ?? "false to omit the lines (default true)."), 'default' => true];
		}

		// One tool for several API methods ('dispatch_by'): the argument choosing the method is an enum, first value by default.
		// A value can be a string (the method name) or an array with 'method' and optional 'set' (extra args forced on the call, hidden from the schema).
		$dispatchSetArgs = [];
		foreach ((array) ($meta['dispatch_by'] ?? array()) as $byarg => $bymethods) {
			$properties[$byarg] = [
				'type' => 'string',
				'description' => (string) ($meta['params'][$byarg] ?? ''),
				'enum' => array_map('strval', array_keys((array) $bymethods)),
				'default' => (string) (array_keys((array) $bymethods)[0] ?? '')
			];
			foreach ((array) $bymethods as $target) {
				if (is_array($target)) {
					$dispatchSetArgs = array_merge($dispatchSetArgs, array_keys((array) ($target['set'] ?? array())));
				}
			}
		}
		if ($dispatchSetArgs) {
			$properties = array_diff_key($properties, array_flip($dispatchSetArgs));
			$required = array_values(array_diff($required, $dispatchSetArgs));
		}

		// Defaults of the bridge replacing the API ones (also for the parameters of a 'get_by' method).
		foreach ((array) ($meta['param_defaults'] ?? array()) as $pname => $pvalue) {
			if (isset($properties[$pname])) {
				$properties[$pname]['default'] = $pvalue;
			}
		}

		// Arguments the tool forces on the call are not the caller's to give.
		$fixed = array_keys((array) ($meta['fixed_params'] ?? array()));
		if ($fixed) {
			$properties = array_diff_key($properties, array_flip($fixed));
			$required = array_values(array_diff($required, $fixed));
		}

		if (!empty($meta['write'])) {
			$verb = 'Write to';
		} elseif ($method === 'index') {
			$verb = 'List / search';
		} elseif ($method === 'get') {
			$verb = 'Get one record of';
		} else {
			$verb = 'Read from';	// other whitelisted read helpers (e.g. product variants)
		}
		$schema = ['type' => 'object', 'properties' => $properties];
		if ($required) {
			$schema['required'] = $required;
		}
		if (!empty($meta['write']['update'])) {
			$schema = $this->updateInputSchema($meta['write']);
		}

		// A write runs only once confirmed: the first call answers input_required
		// with a requestState (see McpHandler::checkWriteConfirmation()), and the
		// caller runs it by calling again with the same arguments plus it.
		if (!empty($meta['write'])) {
			$schema['properties']['requestState'] = array(
				'type' => 'string',
				'description' => 'Confirmation state returned with the input_required answer of a first call. Call again with the same arguments plus this value to run the write. Short-lived, one use.'
			);
		}

		$schema = self::normalizeInputSchema($schema);

		$description = $verb . ' ' . $ep['label'] . ' through the Dolibarr REST API (auto-generated tool). ' . $summary;
		// When an explicit description is given, it has priority on auto-generated description
		if (!empty($meta['description'])) {
			$description = $meta['description'];
		}

		return [
			'name' => $toolname,
			'description' => $description,
			'inputSchema' => $schema
		];
	}

	/**
	 * Lift Restler's inline validation tags out of a parameter description.
	 *
	 * The REST API documents constraints the way Restler reads them to build
	 * swagger.json: {@min 1}, {@max 100}, {@choice yes,no}, {@pattern /re/flags},
	 * {@const value}.
	 * Those carry exactly what JSON Schema calls minimum, maximum, enum and
	 * pattern, so they are translated instead of being shown to the model as
	 * part of the sentence. Tags with no JSON Schema equivalent ({@type} names a
	 * PHP class, {@from} names the HTTP source, which in-process calls have no
	 * use for) are removed from the text and otherwise ignored.
	 *
	 * @param ?string $desc Parameter description, as written in the docblock (may be null)
	 * @param string $ptype JSON Schema type already determined for this parameter
	 * @param array<string, mixed> $constraints Filled with the JSON Schema constraints found
	 * @return string The description with every inline tag removed
	 */
	private function liftInlineTags($desc, string $ptype, array &$constraints): string
	{
		$desc = (string) $desc;

		if (strpos($desc, '{@') === false) {
			return $desc;
		}

		$matches = [];
		if (preg_match_all('/\{@(\w[\w-]*)\s*([^}]*)\}/', $desc, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $tag) {
				$name = strtolower($tag[1]);
				$value = trim($tag[2]);

				if ($name === 'min' && is_numeric($value)) {
					$constraints['minimum'] = $this->tagValueToNumber($value);
				} elseif ($name === 'max' && is_numeric($value)) {
					$constraints['maximum'] = $this->tagValueToNumber($value);
				} elseif ($name === 'choice' && $value !== '') {
					$choices = array_map('trim', explode(',', $value));
					if ($ptype === 'integer' || $ptype === 'number') {
						foreach ($choices as $i => $choice) {
							if (is_numeric($choice)) {
								$choices[$i] = $this->tagValueToNumber($choice);
							}
						}
					}
					$constraints['enum'] = array_values($choices);
				} elseif (($name === 'const' || $name === 'constant') && $value !== '') {
					$val = $value;
					if ($ptype === 'integer' || $ptype === 'number') {
						if (is_numeric($val)) {
							$val = $this->tagValueToNumber($val);
						}
					} elseif ($ptype === 'boolean') {
						$val = filter_var($val, FILTER_VALIDATE_BOOLEAN);
					}
					// JSON Schema const is rejected by Gemini and some LLM function-calling APIs;
					// normalize to a single-element enum instead.
					$constraints['enum'] = array($val);
				} elseif ($name === 'pattern' && $value !== '') {
					$pattern = $this->restlerPatternToJsonSchema($value);
					if ($pattern !== '') {
						$constraints['pattern'] = $pattern;
					}
				}
			}
		}

		// Remove every tag, including the ones left untranslated, then tidy the
		// whitespace the removal leaves behind.
		$desc = preg_replace('/\s*\{@\w[\w-]*[^}]*\}/', '', $desc);

		return trim(preg_replace('/\s{2,}/', ' ', (string) $desc));
	}

	/**
	 * Convert a numeric tag value to the PHP number JSON encodes as a number.
	 *
	 * {@min 0} must reach the model as 0, not "0": a JSON Schema minimum given
	 * as a string is not a minimum.
	 *
	 * @param string $value Numeric tag value, already checked with is_numeric()
	 * @return int|float
	 */
	private function tagValueToNumber(string $value)
	{
		return (strpos($value, '.') === false) ? (int) $value : (float) $value;
	}

	/**
	 * Convert a Restler {@pattern} value to a JSON Schema pattern.
	 *
	 * JSON Schema patterns are ECMA-262 regexps with no delimiters and no flags,
	 * so the PCRE delimiters are stripped. A flag that changes what the regexp
	 * accepts cannot be carried over; rather than silently tightening the
	 * constraint, the pattern is then dropped and only the description keeps the
	 * information. The one exception is /i on a regexp holding no letter, where
	 * the flag has nothing to act on.
	 *
	 * @param string $value Raw tag value, e.g. "/^[0-9,]*$/i"
	 * @return string JSON Schema pattern, or '' when it cannot be expressed
	 */
	private function restlerPatternToJsonSchema(string $value): string
	{
		$reg = [];
		if (!preg_match('/^(.)(.*)\1([a-zA-Z]*)$/s', $value, $reg)) {
			return '';	// not delimited: not a PCRE literal, leave it in the description
		}

		$expression = $reg[2];
		$flags = $reg[3];

		if ($flags !== '' && !($flags === 'i' && !preg_match('/[a-zA-Z]/', $expression))) {
			return '';
		}

		return $expression;
	}

	/**
	 * Convert a docblock type to a JSON Schema type.
	 *
	 * @param string $type Docblock type (may be a union like int|string)
	 * @return string JSON Schema type
	 */
	private function docTypeToJson(string $type): string
	{
		$t = strtolower(trim(explode('|', $type)[0]));
		if (in_array($t, ['int', 'integer'], true)) {
			return 'integer';
		}
		if (in_array($t, ['float', 'double'], true)) {
			return 'number';
		}
		if ($t === 'bool' || $t === 'boolean') {
			return 'boolean';
		}
		return 'string';
	}

	/**
	 * Rights are enforced by the REST API classes themselves.
	 *
	 * @param string $toolName Tool being executed.
	 * @return array<int,array<int,string>>|string Rights triples for a write, or RIGHTS_ENFORCED_DOWNSTREAM for a read.
	 */
	public function getRequiredRights(string $toolName)
	{
		// A generic tool: the rights of the original tool it runs are checked then.
		if (isset(self::MERGED_TOOLS[$toolName])) {
			return self::RIGHTS_ENFORCED_DOWNSTREAM;
		}

		// A write declares its right here as well as relying on the REST class,
		// so the call is refused before the gate issues a confirmation: no
		// preview for a write the user could never perform.
		$meta = $this->methodMetaFor($toolName);
		$write = isset($meta['write']) ? $meta['write'] : array();
		if (!empty($write['right'])) {
			return array_merge(empty($write['read_right']) ? array($write['right']) : array($write['right'], $write['read_right']), $write['additional_rights'] ?? array());
		}

		// A read method may declare the rights it needs on top of the
		// endpoint's own base checks (products.getStock also needs
		// stock/lire). Declaring them keeps the tool out of tools/list for a
		// caller who lacks them, and refuses the call with a named right
		// instead of the bare 403 the API class would throw. Both shapes are
		// accepted: a single triple ['module','perm'] or a list of triples.
		if (!empty($meta['right'])) {
			$declared = (isset($meta['right'][0]) && is_array($meta['right'][0])) ? $meta['right'] : array($meta['right']);
			$rights = array();
			foreach ($declared as $triple) {
				if (!is_array($triple)) {
					continue;
				}
				$strings = array();
				foreach (array_values($triple) as $v) {
					$strings[] = (string) $v;
				}
				if ($strings) {
					$rights[] = $strings;
				}
			}
			if ($rights) {
				return $rights;
			}
		}

		return self::RIGHTS_ENFORCED_DOWNSTREAM;
	}

	/**
	 * VAT rate core would apply to a line, when the caller gave none.
	 *
	 * @param  int  $socid      Third party of the document.
	 * @param  int  $fk_product Product of the line, 0 for a free line.
	 * @param  bool $buy        True for a supplier document: the third party sells to us.
	 * @return float            Rate to write.
	 */
	private function defaultVatRate($socid, $fk_product, $buy = false)
	{
		global $mysoc;

		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$soc = new Societe($this->db);
		if ($socid <= 0 || $soc->fetch($socid) <= 0 || !is_object($mysoc)) {
			return 0;
		}

		return (float) ($buy ? get_default_tva($soc, $mysoc, $fk_product) : get_default_tva($mysoc, $soc, $fk_product));
	}

	/**
	 * Unit purchase price of a product, for a supplier document line given by
	 * product ref: the sale price would be wrong there.
	 *
	 * @param  Product $prod  Product of the line.
	 * @param  int     $socid Supplier of the document, 0 if unknown.
	 * @param  float   $qty   Quantity of the line, for the price by quantity.
	 * @return float          Cheapest price of this supplier, else the cost price, else 0.
	 */
	private function defaultBuyPrice($prod, $socid, $qty)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
		$pf = new ProductFournisseur($this->db);
		if ($socid > 0 && $pf->find_min_price_product_fournisseur($prod->id, $qty, $socid) > 0) {
			return (float) $pf->fourn_unitprice;
		}

		return (float) $prod->cost_price;
	}

	/**
	 * Load a business record of one of the classes the writes declare.
	 *
	 * @param  string $class Business class declared by the write.
	 * @param  int    $id    Rowid of the record.
	 * @param  string $ref   Exact reference when no rowid was supplied.
	 * @return Facture|Commande|Propal|FactureFournisseur|CommandeFournisseur|SupplierProposal|Societe|Product|Reception|Expedition|Project|Contrat|Fichinter|null Record, or null when it cannot be read.
	 */
	protected function fetchBusinessObject($class, $id, $ref = '')
	{
		$paths = array(
			'Facture' => '/compta/facture/class/facture.class.php',
			'Commande' => '/commande/class/commande.class.php',
			'Propal' => '/comm/propal/class/propal.class.php',
			'FactureFournisseur' => '/fourn/class/fournisseur.facture.class.php',
			'CommandeFournisseur' => '/fourn/class/fournisseur.commande.class.php',
			'SupplierProposal' => '/supplier_proposal/class/supplier_proposal.class.php',
			'Societe' => '/societe/class/societe.class.php',
			'Product' => '/product/class/product.class.php',
			'Reception' => '/reception/class/reception.class.php',
			'Expedition' => '/expedition/class/expedition.class.php',
			'Ticket' => '/ticket/class/ticket.class.php',
			'Project' => '/projet/class/project.class.php',
			'Contrat' => '/contrat/class/contrat.class.php',
			'Fichinter' => '/fichinter/class/fichinter.class.php'
		);
		if (empty($paths[$class]) || ((int) $id <= 0 && $ref === '')) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.$paths[$class];
		$obj = new $class($this->db);
		'@phan-var-force Facture|Commande|Propal|FactureFournisseur|CommandeFournisseur|SupplierProposal|Societe|Product|Reception|Expedition|Project|Contrat|Fichinter $obj';
		$result = $ref === '' ? $obj->fetch((int) $id) : $obj->fetch((int) $id, $ref);
		if ($result > 0) {
			return $obj;
		}

		return null;
	}

	/**
	 * Ref of a record just created, for the confirmation shown to the user.
	 *
	 * @param  string $class Business class declared by the write.
	 * @param  int    $id    Rowid returned by the API.
	 * @return string        Ref, or empty when it cannot be read.
	 */
	private function refOfCreatedObject($class, $id)
	{
		$obj = $this->fetchRecord($class, $id);

		return $obj ? (string) $obj->ref : '';
	}

	/**
	 * A record linked by a header field, as the confirmation names it: its ref
	 * and label, or null (as the other fields print it) when the field is empty.
	 *
	 * @param  string $class Business class of the linked record.
	 * @param  mixed  $id    Rowid, or null.
	 * @return string        Readable name.
	 */
	private function previewObjectName($class, $id)
	{
		if (empty($id) || !is_numeric($id)) {
			return json_encode($id);
		}
		$obj = $this->fetchBusinessObject($class, (int) $id);
		if (!$obj) {
			return '#'.((int) $id);
		}
		$name = (string) ($obj->title ?? ($obj->label ?? ($obj->name ?? '')));

		return $obj->ref.($name !== '' ? ' - '.$name : '');
	}

	/**
	 * Record a line write goes into, for a write declaring a 'parent'.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  array<string,mixed> $args  Arguments of the call.
	 * @return Facture|Commande|Propal|FactureFournisseur|CommandeFournisseur|SupplierProposal|Societe|Product|Project|Contrat|Fichinter|null Record, or null when not found.
	 */
	private function fetchWriteParent(array $write, array $args)
	{
		if (!empty($write['ref']) && !empty($write['object'])) {
			return $this->fetchBusinessObject($write['object'], (int) ($args[$write['parent']] ?? 0), (string) ($args[$write['ref']] ?? ''));
		}
		if (empty($write['parent']) || empty($write['object']) || !is_numeric($args[$write['parent']] ?? '')) {
			return null;
		}

		return $this->fetchBusinessObject($write['object'], (int) $args[$write['parent']]);
	}

	/**
	 * Schema of a partial update declared by an endpoint's write metadata.
	 *
	 * @param array<string,mixed> $write Write metadata
	 * @return array<string,mixed> JSON Schema
	 */
	private function updateInputSchema(array $write)
	{
		$properties = $write['update'];
		$properties[$write['parent']] = ['type' => 'integer', 'minimum' => 1];
		$properties[$write['ref']] = ['type' => 'string', 'minLength' => 1];
		$properties['request_data'] = ['oneOf' => [
			['type' => 'object', 'additionalProperties' => false, 'properties' => $write['update'], 'minProperties' => 1],
			['type' => 'string', 'description' => 'A JSON object containing only the permitted update fields: '.implode(', ', array_keys($write['update'])).'.']
		]];
		$changes = [['required' => ['request_data']]];
		foreach (array_keys($write['update']) as $field) {
			$changes[] = ['required' => [$field]];
		}
		return ['type' => 'object', 'additionalProperties' => false, 'properties' => $properties,
			'oneOf' => [['required' => [$write['parent']]], ['required' => [$write['ref']]]], 'anyOf' => $changes];
	}

	/**
	 * Check object visibility with the same resource arguments as REST.
	 *
	 * @param array<int,string> $access Resource, table and subfeature
	 * @param int $id Object ID
	 * @return bool Whether the acting user can access the object
	 */
	protected function canAccessWriteObject(array $access, $id)
	{
		return checkUserAccessToObject($this->user, [$access[0]], $id, $access[1], $access[2] === '' ? '' : [$access[2]], 'fk_soc');
	}

	/**
	 * Apply native project write authorization, not merely read-all visibility.
	 *
	 * @param Project $project Project already checked for visibility and entity
	 * @return bool Whether the acting user can edit the project
	 */
	protected function canWriteProject($project)
	{
		return $project->restrictedProjectArea($this->user, 'write') > 0;
	}

	/**
	 * Check resulting dates, project write access and native update side effects.
	 *
	 * @param array<string,mixed> $args Normalized update arguments
	 * @param Project $parent Existing record
	 * @return void
	 * @throws InvalidArgumentException When the edit is not safe
	 */
	private function validateProjectUpdate(array $args, $parent)
	{
		$project = $parent;
		if (!$project || !$this->canAccessWriteObject(['project', '', ''], (int) $project->id) || !$this->canWriteProject($project)) {
			throw new InvalidArgumentException('Access denied to project');
		}
		if (!in_array($project->status ?? null, [0, 1, '0', '1'], true)) {
			throw new InvalidArgumentException('Only draft or open projects can be edited by this tool');
		}
		$start = array_key_exists('date_start', $args) ? $args['date_start'] : $parent->date_start;
		$end = array_key_exists('date_end', $args) ? $args['date_end'] : $parent->date_end;
		if ($start && $end && $end < $start) {
			throw new InvalidArgumentException('End date must not precede start date');
		}
	}

	/**
	 * Normalise and validate partial updates without creation defaults.
	 *
	 * @param array<string,mixed> $args Incoming arguments
	 * @param array<string,mixed> $write Write metadata
	 * @return array<string,mixed> Flat arguments, with a resolved parent ID
	 * @throws InvalidArgumentException When the update cannot be applied
	 */
	private function normaliseUpdateArgs(array $args, array $write)
	{
		if (array_key_exists('request_data', $args)) {
			$body = $args['request_data'];
			if (is_string($body)) {
				$decoded = json_decode($body);
				$body = $decoded instanceof stdClass ? json_decode($body, true) : null;
			}
			if (!is_array($body) || !$body || array_filter(array_keys($body), 'is_int')) {
				throw new InvalidArgumentException('request_data must be a non-empty object');
			}
			if (array_diff_key($body, $write['update'])) {
				throw new InvalidArgumentException('request_data must contain only the permitted update fields');
			}
			unset($args['request_data']);
			foreach ($body as $key => $value) {
				if (array_key_exists($key, $args) && $args[$key] !== $value) {
					throw new InvalidArgumentException('Conflicting value for '.$key);
				}
			}
			$args = array_merge($body, $args);
		}
		$idkey = $write['parent'];
		$refkey = $write['ref'];
		$hasid = array_key_exists($idkey, $args);
		$hasref = array_key_exists($refkey, $args);
		if ($hasid === $hasref || ($hasid && (!is_int($args[$idkey]) || $args[$idkey] <= 0)) || ($hasref && (!is_string($args[$refkey]) || trim($args[$refkey]) === ''))) {
			throw new InvalidArgumentException('Supply one positive integer id or one exact ref');
		}
		$changes = array_diff_key($args, array_flip([$idkey, $refkey, 'requestState']));
		if (!$changes || array_diff_key($changes, $write['update'])) {
			throw new InvalidArgumentException('Supply only the permitted update fields, with at least one change');
		}
		foreach ($changes as $field => $value) {
			if (is_string($value) && in_array($field, $write['trim_fields'] ?? [], true)) {
				$value = trim($value);
				$changes[$field] = $args[$field] = $value;
			}
			if (is_string($value) && !empty($write['sanitize_fields'][$field]) && sanitizeVal($value, $write['sanitize_fields'][$field]) !== $value) {
				throw new InvalidArgumentException('Text would be changed by API sanitization: '.$field);
			}
			$types = (array) $write['update'][$field]['type'];
			$valid = ($value === null && in_array('null', $types, true))
				|| (is_string($value) && in_array('string', $types, true))
				|| (is_int($value) && in_array('integer', $types, true) && $value >= ($write['update'][$field]['minimum'] ?? 0))
				|| (is_array($value) && in_array('object', $types, true) && !array_filter(array_keys($value), 'is_int'));
			$definition = $write['update'][$field];
			if (is_string($value)) {
				$valid = $valid && dol_strlen($value) >= ($definition['minLength'] ?? 0) && dol_strlen($value) <= ($definition['maxLength'] ?? PHP_INT_MAX);
			}
			if (!$valid) {
				throw new InvalidArgumentException('Invalid value for '.$field);
			}
		}
		foreach ([$write['right'], $write['read_right']] as $right) {
			if (!$this->user || !call_user_func_array([$this->user, 'hasRight'], $right)) {
				throw new InvalidArgumentException('Not enough permissions');
			}
		}
		$parent = $this->fetchWriteParent($write, $args);
		if (!$parent) {
			throw new InvalidArgumentException('Record not found');
		}
		if (!$this->canAccessWriteObject($write['access'], (int) $parent->id)) {
			throw new InvalidArgumentException('Access denied to record');
		}
		if (!empty($write['draft_only']) && (int) $parent->status !== 0) {
			global $langs;
			$langs->load('other');
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteNotDraftEdit', (string) $write['label'], (string) $parent->ref));
		}
		if (!empty($write['project_update'])) {
			$this->validateProjectUpdate($args, $parent);
		}
		foreach (($write['references'] ?? []) as $field => $access) {
			if (!empty($changes[$field]) && !$this->canAccessWriteObject($access, (int) $changes[$field])) {
				throw new InvalidArgumentException('Access denied to '.$field);
			}
		}
		if (!empty($write['extrafields']) && isset($changes['array_options']) && !empty($this->db)) {
			require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
			$extrafields = new ExtraFields($this->db);
			$extrafields->fetch_name_optionals_label((string) $write['extrafields']);
			$known = array_keys((array) ($extrafields->attributes[$write['extrafields']]['label'] ?? []));
			foreach (array_keys($changes['array_options']) as $key) {
				if (strpos((string) $key, 'options_') !== 0 || !in_array(substr((string) $key, 8), $known, true)) {
					throw new InvalidArgumentException('Unknown extra field '.$key.($known ? ' (known: options_'.implode(', options_', $known).')' : ' (this record has no extra fields)'));
				}
			}
		}
		unset($args[$refkey]);
		$args[$idkey] = (int) $parent->id;
		return $args;
	}

	/**
	 * Unit id from the word a user used for it: code, short label or label, in the
	 * user's language, singular or plural ("piece", "pieces", "pcs").
	 *
	 * @param	string	$name	Unit as written
	 * @return	int				Rowid of the unit, 0 when none or several match
	 */
	private function unitIdFromName($name)
	{
		require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';

		return aiUnitIdFromName($this->db, $name);
	}

	/**
	 * Normalise the arguments of a write before they are previewed or executed.
	 *
	 * A model may send the record as a request_data body (sometimes a JSON
	 * string) instead of flat fields, and may name line fields the way the
	 * custom tools do. Both are accepted here so the preview describes what the
	 * API will actually write.
	 *
	 * @param  array<string,mixed> $args  Arguments as received.
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @return array<string,mixed>        Flat arguments with REST field names.
	 */
	private function normaliseWriteArgs(array $args, array $write = array())
	{
		$this->unresolvedProducts = array();
		if (!empty($write['supplier_workflow'])) {
			return $this->normaliseSupplierOrderWorkflow($args, $write);
		}
		if (($write['line_profile'] ?? '') === 'supplier_order') {
			global $langs;
			$langs->load('other');
			if (!$this->user || !$this->user->hasRight('fournisseur', 'commande', 'lire') || !$this->user->hasRight('fournisseur', 'commande', 'creer')) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('NotEnoughPermissions'));
			}
			if (array_key_exists('request_data', $args)) {
				$body = is_string($args['request_data']) ? json_decode($args['request_data'], true) : $args['request_data'];
				if (!is_array($body)) {
					throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineArgument', 'request_data'));
				}
				unset($args['request_data']);
				$args = array_merge($body, $args);
			}
		}
		if (($write['object'] ?? '') === 'CommandeFournisseur' && ($write['line_action'] ?? '') === 'delete') {
			return $this->normaliseSupplierOrderLineDeletion($args, $write);
		}
		if (!empty($write['update'])) {
			return $this->normaliseUpdateArgs($args, $write);
		}

		if (isset($args['request_data'])) {
			$body = $args['request_data'];
			if (is_string($body)) {
				$decoded = json_decode($body, true);
				$body = is_array($decoded) ? $decoded : array();
			}
			if (is_array($body)) {
				// A model may nest the record under a key of its own naming
				// ({"thirdparty": {...}}): unwrap a lone array value rather than
				// passing the wrapper to the API, which sees no fields at all.
				if (count($body) === 1) {
					$only = reset($body);
					if (is_array($only) && !isset($body[0])) {
						$body = $only;
					}
				}
				unset($args['request_data']);
				$args = array_merge($body, $args);
			}
		}

		// A line added to an existing record: its fields come flat, next to the
		// record id. A model used to the create tools may still wrap it in a
		// one-line 'lines' array. The third party, needed for the default VAT
		// rate, is the record's.
		if (!empty($write['parent'])) {
			if (!empty($args['lines']) && is_array($args['lines']) && count($args['lines']) === 1 && is_array(reset($args['lines']))) {
				$line = reset($args['lines']);
				unset($args['lines']);
				$args = array_merge($line, $args);
			}
			if (!isset($args['qty']) && !isset($args['quantity'])) {
				$args['qty'] = 1;	// "add product X to the order" means one
			}
			$parent = $this->fetchWriteParent($write, $args);
			$this->resetWriteState();

			return $this->normaliseWriteLine($args, $this->socidOf($parent), !empty($write['buy']));
		}

		// A write on a record that exists.
		$this->resetWriteState();
		$kind = (string) ($write['kind'] ?? '');
		if (in_array($kind, array('update', 'action', 'delete', 'payment', 'line'), true)) {
			return $this->normaliseTargetArgs($args, $write);
		}
		if (!empty($write['lookup']) && $kind === '') {
			$args = $this->normaliseOneRecordArgs($args, $write);
		}

		// Record fields under the names a model is likely to use: the database
		// column (nom) rather than the API field (name), or the obvious synonym.
		$fieldAliases = array('nom' => 'name', 'company' => 'name', 'mail' => 'email', 'tel' => 'phone', 'telephone' => 'phone', 'libelle' => 'label', 'title' => 'label');
		foreach ($fieldAliases as $from => $to) {
			// A field the write itself names is never renamed (a project has a title).
			if (in_array($from, (array) ($write['required'] ?? array()), true) || in_array($from, (array) ($write['args'] ?? array()), true)) {
				continue;
			}
			if (isset($args[$from]) && !isset($args[$to]) && !is_array($args[$from])) {
				$args[$to] = $args[$from];
				unset($args[$from]);
			}
		}

		// The third party may arrive as a name: resolve it here rather than making
		// the model spend a turn on a lookup, which with one tool call per answer
		// means the write never happens.
		if (empty($args['socid']) || !is_numeric($args['socid'])) {
			$named = '';
			foreach (array('socid', 'thirdparty', 'company', 'customer', 'supplier') as $key) {
				if (!empty($args[$key]) && !is_numeric($args[$key])) {
					$named = (string) $args[$key];
					break;
				}
			}
			if ($named !== '') {
				$sql = "SELECT rowid FROM ".$this->db->prefix()."societe";
				$sql .= " WHERE entity IN (".getEntity('societe').")";
				$sql .= " AND (nom = '".$this->db->escape($named)."' OR name_alias = '".$this->db->escape($named)."' OR code_client = '".$this->db->escape($named)."' OR code_fournisseur = '".$this->db->escape($named)."')";
				$sql .= " LIMIT 2";
				$resql = $this->db->query($sql);
				if ($resql && $this->db->num_rows($resql) === 1) {
					// One match only: several would mean guessing which company the
					// user meant, and the guess would only surface in the preview.
					$obj = $this->db->fetch_object($resql);
					$args['socid'] = (int) $obj->rowid;
				} else {
					// The name as people say it: the trade name, or some words of the
					// legal name in any order ("Anthropic" for "Anthropic Ireland,
					// Limited"). One match only, and only when the whole name given
					// is that phrase.
					global $user;
					require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';
					$named = trim($named);
					// No narrowing to customers or suppliers here: a company the user
					// may mean is never dropped silently. Several fit -> nothing is
					// resolved and writePrecheck() lists them for the user.
					$found = aiFindThirdpartiesInText($this->db, $user, $named);
					if (count($found) === 1 && $found[0]['start'] === 0 && $found[0]['end'] === strlen($named) && count($found[0]['candidates']) === 1) {
						$args['socid'] = (int) key($found[0]['candidates']);
					}
				}
			}
		}

		// A logistic document (reception, shipment): the header names a model is
		// likely to use, dates as text, and a warehouse given once for every line.
		$kind = (string) ($write['kind'] ?? '');
		$headerWarehouse = 0;
		if ($kind !== '') {
			$logisticAliases = array('supplier_ref' => 'ref_supplier', 'ref_fournisseur' => 'ref_supplier', 'delivery_note' => 'ref_supplier', 'customer_ref' => 'ref_customer', 'ref_client' => 'ref_customer', 'delivery_date' => 'date_delivery', 'date' => 'date_delivery');
			foreach ($logisticAliases as $from => $to) {
				if (isset($args[$from]) && !isset($args[$to]) && !is_array($args[$from])) {
					$args[$to] = $args[$from];
					unset($args[$from]);
				}
			}
			// The business classes want timestamps, a model writes dates as text.
			foreach (array('date_delivery', 'date_reception') as $datefield) {
				if (isset($args[$datefield]) && !is_numeric($args[$datefield])) {
					$args[$datefield] = $this->writeDate($datefield, $args[$datefield]);
					if ($args[$datefield] === null) {
						unset($args[$datefield]);
					}
				}
			}
			foreach (array('warehouse', 'warehouse_id', 'fk_warehouse', 'entrepot') as $key) {
				if (!empty($args[$key]) && !is_array($args[$key]) && $kind === 'reception') {
					// A warehouse that was named must exist and be open: never the default instead.
					$headerWarehouse = $this->resolveWarehouse((string) $args[$key]);
				}
				unset($args[$key]);	// the API reads the warehouse on each line, never on the header
			}
		}

		if (!empty($args['lines']) && is_array($args['lines'])) {
			foreach ($args['lines'] as $i => $line) {
				if (is_array($line)) {
					$args['lines'][$i] = $this->normaliseWriteLine($line, is_numeric($args['socid'] ?? '') ? (int) $args['socid'] : 0, !empty($write['buy']), $kind, $headerWarehouse);
				}
			}
		}

		$args = $this->normaliseCreateExtras($args, $write);

		// Names for the confirmation sentence; '_' arguments never reach the API.
		if (!empty($write['thirdparty'])) {
			global $langs;
			$args['_who'] = '';
			$args['_at'] = '';
			$socid = (int) (is_numeric($args[$write['thirdparty']] ?? '') ? $args[$write['thirdparty']] : 0);
			// No database when the tools are only declared (unit tests): nothing to name.
			$soc = ($socid > 0 && $this->db) ? $this->fetchRecord('Societe', $socid) : null;
			if ($soc instanceof Societe) {
				$langs->load('other');
				$args['_who'] = ' '.$langs->trans('AIPreviewForThirdparty', $soc->name);
				$args['_at'] = ' '.$langs->trans('AIPreviewAtThirdparty', $soc->name);
			}
		}
		if (($write['object'] ?? '') === 'Contact') {
			$args['_name'] = trim(((string) ($args['firstname'] ?? '')).' '.((string) ($args['lastname'] ?? '')));
		}

		// Writes without an 'update' spec (kind '') never reach normaliseUpdateArgs;
		// apply the same declared text fixes here or they silently do nothing.
		foreach ((array) ($write['trim_fields'] ?? array()) as $field) {
			if (isset($args[$field]) && is_string($args[$field])) {
				$args[$field] = trim($args[$field]);
			}
		}
		foreach ((array) ($write['sanitize_fields'] ?? array()) as $field => $check) {
			if (isset($args[$field]) && is_string($args[$field]) && sanitizeVal($args[$field], $check) !== $args[$field]) {
				throw new InvalidArgumentException('Text would be changed by API sanitization: '.$field);
			}
		}

		return $args;
	}

	/**
	 * Normalise one document line: field names, product given by ref or label,
	 * default VAT rate.
	 *
	 * @param  array<string,mixed> $line             Line as received.
	 * @param  int                 $socid            Third party of the document, 0 if unknown.
	 * @param  bool                $buy              True for a supplier document: purchase price and VAT.
	 * @param  string              $kind             '' for a commercial document, 'reception' or 'shipment' for a logistic one (warehouse, batch, cost price; no VAT).
	 * @param  int                 $defaultWarehouse Warehouse given on the header, for the lines that name none.
	 * @return array<string,mixed>                   Line with REST field names.
	 */
	private function normaliseWriteLine(array $line, $socid, $buy = false, $kind = '', $defaultWarehouse = 0)
	{
		$aliases = array('quantity' => 'qty', 'unit_price' => 'subprice', 'price' => 'subprice', 'description' => 'desc', 'vat_rate' => 'tva_tx', 'product_id' => 'fk_product');
		if ($kind !== '') {
			$aliases += array('warehouse' => 'fk_entrepot', 'warehouse_id' => 'fk_entrepot', 'fk_warehouse' => 'fk_entrepot', 'entrepot' => 'fk_entrepot', 'entrepot_id' => 'fk_entrepot', 'lot' => 'batch', 'serial' => 'batch', 'lot_number' => 'batch');
		}
		foreach ($aliases as $from => $to) {
			if (isset($line[$from]) && !isset($line[$to])) {
				$line[$to] = $line[$from];
				unset($line[$from]);
			}
		}
		if ($kind === 'reception') {
			// The price of a received line is what it cost: whatever the model
			// called it, the API reads cost_price.
			foreach (array('subprice', 'buy_price', 'purchase_price', 'cost') as $from) {
				if (isset($line[$from]) && !isset($line['cost_price'])) {
					$line['cost_price'] = $line[$from];
				}
				unset($line[$from]);
			}
		}
		// A line given by product ref carries no price: resolve it so the
		// preview and the write use the catalogue product, as the REST
		// endpoint expects an id.
		if (empty($line['fk_product']) && !empty($line['product_ref'])) {
			require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
			$prod = new Product($this->db);
			$wanted = (string) $line['product_ref'];
			$found = ($prod->fetch(0, $wanted) > 0);
			if (!$found) {
				// A user names a product the way it appears on screen, which is
				// its label: accept that too, and only when it is not ambiguous,
				// so nothing is billed off a guess.
				$sql = "SELECT rowid FROM ".$this->db->prefix()."product";
				$sql .= " WHERE entity IN (".getEntity('product').")";
				$sql .= " AND (label = '".$this->db->escape($wanted)."' OR ref = '".$this->db->escape($wanted)."')";
				$sql .= " LIMIT 2";
				$resql = $this->db->query($sql);
				if ($resql && $this->db->num_rows($resql) === 1) {
					$obj = $this->db->fetch_object($resql);
					$found = ($prod->fetch((int) $obj->rowid) > 0);
				}
			}
			if (!$found && $buy && $socid > 0) {
				// A supplier document carries the SUPPLIER's references - a delivery
				// note almost never shows ours. Look the ref up in that supplier's
				// catalogue, and only there, so another supplier's "33303" never fits.
				$sql = "SELECT DISTINCT pfp.fk_product FROM ".$this->db->prefix()."product_fournisseur_price as pfp";
				$sql .= " WHERE pfp.entity IN (".getEntity('productsupplierprice').")";
				$sql .= " AND pfp.fk_soc = ".((int) $socid);
				$sql .= " AND pfp.ref_fourn = '".$this->db->escape($wanted)."'";
				$sql .= " LIMIT 2";
				$resql = $this->db->query($sql);
				if ($resql && $this->db->num_rows($resql) === 1) {
					$obj = $this->db->fetch_object($resql);
					$found = ($prod->fetch((int) $obj->fk_product) > 0);
				}
			}
			if ($found) {
				$line['fk_product'] = $prod->id;
				if (empty($line['fk_unit']) && !isset($line['unit']) && !empty($prod->fk_unit)) {
					$line['fk_unit'] = (int) $prod->fk_unit;	// the product is in hand: its unit costs nothing more
				}
				if (!isset($line['desc'])) {
					$line['desc'] = $prod->label;
				}
				if (!isset($line['subprice'])) {
					$line['subprice'] = $buy ? $this->defaultBuyPrice($prod, $socid, (float) ($line['qty'] ?? 1)) : $prod->price;
				}
			}
			if (!$found && !isset($line['desc'])) {
				// Unknown or ambiguous: keep what the user called it, so the
				// line reads "popularpt" instead of appearing blank.
				$line['desc'] = $wanted;
			}
			if (!$found) {
				$this->unresolvedProducts[$wanted] = $this->closeProductRefs($wanted, $buy ? $socid : 0);
			}
			unset($line['product_ref']);
		}
		// Unit: the one the user named else the product's own,
		// as the card would. A name matching no unit, or several, is dropped
		// rather than guessed.
		if (isset($line['unit']) || (isset($line['fk_unit']) && !is_numeric($line['fk_unit']))) {
			$unit = $this->unitIdFromName((string) ($line['unit'] ?? $line['fk_unit']));
			unset($line['unit'], $line['fk_unit']);
			if ($unit > 0) {
				$line['fk_unit'] = $unit;
			}
		}
		if (empty($line['fk_unit']) && !empty($line['fk_product'])) {
			$unitprod = $this->fetchBusinessObject('Product', (int) $line['fk_product']);
			if ($unitprod instanceof Product && !empty($unitprod->fk_unit)) {
				$line['fk_unit'] = (int) $unitprod->fk_unit;
			}
		}
		if ($kind !== '') {
			// A logistic line moves stock: it needs a warehouse, by name or rowid,
			// else the one given on the header, else the default one. No VAT, no
			// selling price on such a line.
			if ($kind === 'shipment') {
				// A shipment line without a source order is a free line, which core
				// records with no warehouse (as the shipment card does): none is
				// given, so none is announced in the confirmation either.
				unset($line['fk_entrepot']);
				$lotprod = empty($line['fk_product']) ? null : $this->fetchBusinessObject('Product', (int) $line['fk_product']);
				if (isModEnabled('productbatch') && $lotprod instanceof Product && $lotprod->hasbatch()) {
					global $langs;
					$langs->load('other');
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteShipmentLotProduct', $lotprod->ref);
				}
			} else {
				if (isset($line['fk_entrepot']) && (string) $line['fk_entrepot'] !== '' && !is_array($line['fk_entrepot'])) {
					// Named on the line, by name or rowid: an open warehouse, or refused.
					$line['fk_entrepot'] = $this->resolveWarehouse((string) $line['fk_entrepot']);
				}
				if (empty($line['fk_entrepot'])) {
					$line['fk_entrepot'] = $defaultWarehouse > 0 ? $defaultWarehouse : $this->defaultWarehouseId();
				}
				if (empty($line['fk_entrepot'])) {
					unset($line['fk_entrepot']);
				}
			}
			// No VAT and no selling price on a logistic line: a shipment line carries
			// no amount at all, a received line is valued by its cost price.
			unset($line['tva_tx'], $line['subprice']);
			if ($kind === 'reception') {
				// A received line without a price is valued at the supplier price of
				// the product, as the card would propose.
				if (!isset($line['cost_price']) && !empty($line['fk_product'])) {
					$costprod = $this->fetchBusinessObject('Product', (int) $line['fk_product']);
					if ($costprod instanceof Product) {
						$line['cost_price'] = $this->defaultBuyPrice($costprod, $socid, (float) ($line['qty'] ?? 1));
					}
				}
				// Lot dates arrive as text: the line class wants timestamps.
				foreach (array('eatby', 'sellby') as $datefield) {
					if (isset($line[$datefield]) && !is_numeric($line[$datefield])) {
						$line[$datefield] = $this->writeDate($datefield, $line[$datefield]);
						if ($line[$datefield] === null) {
							unset($line[$datefield]);
						}
					}
				}
			}

			return $line;
		}
		// A line with no rate is written at 0 %: ask core for the rate that
		// applies between the two companies for this product, which is what
		// the card would have filled in.
		if (!isset($line['tva_tx']) && $socid > 0) {
			$line['tva_tx'] = $this->defaultVatRate($socid, (int) ($line['fk_product'] ?? 0), $buy);
		}

		return $line;
	}

	/**
	 * A date written as text, as a timestamp. A date that cannot be read is
	 * refused before the confirmation, never dropped or replaced by today.
	 *
	 * @param  string $field Field name, for the message.
	 * @param  mixed  $value Date as written.
	 * @param  int    $gmt   1 to read it in GMT (logistic dates), 0 in the server time zone.
	 * @return int|null      Timestamp, or null when empty or unreadable.
	 */
	private function writeDate($field, $value, $gmt = 1)
	{
		global $langs;

		$text = trim((string) $value);
		if ($text === '') {
			return null;
		}
		$ts = dol_stringtotime($text, $gmt);
		if ($ts > 0) {
			return $ts;
		}
		$langs->load('other');
		$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteUnreadableDate', $text, $field);

		return null;
	}

	/**
	 * The lines of a reception or shipment as the confirmation lists them:
	 * quantity, product, and for a reception the warehouse and the cost.
	 *
	 * @param  array<int,mixed> $lines Normalised lines.
	 * @param  string           $kind  'reception' or 'shipment'.
	 * @return string                  Lines, separated by semicolons.
	 */
	private function previewLogisticLines(array $lines, $kind)
	{
		global $langs;

		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
		$warehouses = array();
		$out = array();
		foreach (array_slice($lines, 0, 10) as $line) {
			if (!is_array($line)) {
				continue;
			}
			$product = empty($line['fk_product']) ? null : $this->fetchBusinessObject('Product', (int) $line['fk_product']);
			$name = ($product instanceof Product) ? $product->ref.' - '.$product->label : (string) ($line['desc'] ?? '');
			$text = price2num($line['qty'] ?? 1).' × '.dol_trunc($name, 50);
			if ($kind === 'reception') {
				$wid = (int) ($line['fk_entrepot'] ?? 0);
				if ($wid > 0 && !isset($warehouses[$wid])) {
					$warehouse = new Entrepot($this->db);
					$warehouses[$wid] = ($warehouse->fetch($wid) > 0) ? $warehouse->ref : '#'.$wid;
				}
				if ($wid > 0) {
					$text .= ' '.$langs->transnoentitiesnoconv('AIPreviewIntoWarehouse', $warehouses[$wid]);
				}
				$text .= (isset($line['cost_price']) && (float) $line['cost_price'] > 0) ? ' @ '.price($line['cost_price']) : ' ('.$langs->transnoentitiesnoconv('AIPreviewNoCostPrice').')';
				if (!empty($line['batch'])) {
					$text .= ', '.$langs->transnoentitiesnoconv('Batch').' '.$line['batch'];
				}
			}
			$out[] = $text;
		}
		if (count($lines) > 10) {
			$out[] = '…';
		}

		return implode('; ', $out);
	}

	/**
	 * Warehouse a logistic line goes to when none is named: the user's default
	 * warehouse, else the one set up for the company, else the only active one.
	 *
	 * @return int Rowid, 0 when there is no obvious default.
	 */
	private function defaultWarehouseId()
	{
		if (!empty($this->user->fk_warehouse)) {
			return (int) $this->user->fk_warehouse;
		}
		if (getDolGlobalInt('MAIN_DEFAULT_WAREHOUSE') > 0) {
			return getDolGlobalInt('MAIN_DEFAULT_WAREHOUSE');
		}
		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."entrepot WHERE entity IN (".getEntity('stock').") AND statut = 1 LIMIT 2");
		if ($resql && $this->db->num_rows($resql) === 1) {
			$obj = $this->db->fetch_object($resql);

			return (int) $obj->rowid;
		}

		return 0;
	}

	/**
	 * Preview of what a bridge write would do, for the confirmation gate.
	 *
	 * Read tools return NO_WRITE and run as before. A method declaring a
	 * 'write' block in its enrichment is gated: the sentence below is what the
	 * user approves, so it names the third party and the lines rather than
	 * echoing arguments.
	 *
	 * @param  string             $toolName Tool being called.
	 * @param  array<string,mixed> $args    Arguments as received.
	 * @return string                       Preview sentence, or McpTool::NO_WRITE.
	 */
	public function writeConfirmationPreview(string $toolName, array $args)
	{
		global $langs;

		$langs->load("other");

		// A generic tool: the preview of the original tool it runs.
		$target = $this->mergedToolTarget($toolName, $args);
		if ($target !== null) {
			if ($target === '') {
				return $this->mergedToolWrites($toolName) ? "Unknown or missing value for '".$this->mergedToolArg($toolName)."'." : McpTool::NO_WRITE;
			}
			unset($args[$this->mergedToolArg($toolName)]);

			return $this->writeConfirmationPreview($target, $args);
		}

		$write = $this->writeMetaFor($toolName);
		if (empty($write)) {
			return McpTool::NO_WRITE;
		}
		$args = $this->applyFixedParams($toolName, $args);
		if (!empty($write['update'])) {
			try {
				$args = $this->normaliseWriteArgs($args, $write);
			} catch (InvalidArgumentException $e) {
				return dol_escape_htmltag($e->getMessage());
			}
			$parent = $this->fetchWriteParent($write, $args);
			if (!$parent) {
				return 'Record not found';
			}
			if (!empty($write['project_update'])) {
				$context = (string) $parent->title;
			} else {
				$supplier = $this->fetchBusinessObject('Societe', (int) $parent->socid);
				$context = $supplier ? $supplier->name : '';
			}
			$langs->load('sendings');
			$langs->load('bills');
			$changes = [];
			foreach ($write['update'] as $field => $definition) {
				if (array_key_exists($field, $args)) {
					$old = $parent->$field ?? null;
					$label = isset($write['preview_labels'][$field]) ? $langs->transnoentitiesnoconv($write['preview_labels'][$field]) : $field;
					if (is_array($args[$field])) {
						foreach ($args[$field] as $key => $value) {
							$changes[] = $label.'.'.$key.': '.json_encode($old[$key] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).' → '.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
						}
					} elseif (!empty($write['preview_objects'][$field])) {
						// A linked record by its ref and label, "none" when unlinked.
						$changes[] = $label.': '.$this->previewObjectName((string) $write['preview_objects'][$field], $old).' → '.$this->previewObjectName((string) $write['preview_objects'][$field], $args[$field]);
					} else {
						$isdate = in_array($field, $write['preview_dates'] ?? [], true);
						$dateonly = !empty($write['preview_dateonly']);
						$format = $dateonly ? 'dayrfc' : 'standard';
						$tz = $dateonly ? 'tzserver' : 'gmt';
						$suffix = $dateonly ? '' : ' UTC';
						$oldvalue = $isdate && is_numeric($old) ? dol_print_date($old, $format, $tz).$suffix : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
						$newvalue = $isdate && is_numeric($args[$field]) ? dol_print_date($args[$field], $format, $tz).$suffix : json_encode($args[$field], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
						$changes[] = $label.': '.$oldvalue.' → '.$newvalue;
					}
				}
			}
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $parent->ref, (string) $context, implode('; ', $changes)));
		}

		$args = $this->normaliseWriteArgs($args, $write);

		$kind = (string) ($write['kind'] ?? '');
		if (in_array($kind, array('update', 'action', 'delete', 'payment', 'line'), true)) {
			return $this->previewTargetWrite($write, $args);
		}

		// A line added to an existing record names the product, the record and
		// the amount of the line.
		if (!empty($write['parent'])) {
			$parent = $this->fetchWriteParent($write, $args);
			$what = (string) ($args['desc'] ?? '');
			$product = $this->fetchBusinessObject('Product', (int) ($args['fk_product'] ?? 0));
			if ($product instanceof Product) {
				$what = $product->ref.' - '.$product->label;
			}
			$qty = (float) ($args['qty'] ?? 1);
			$total = $qty * (float) ($args['subprice'] ?? 0) * (1 - (float) ($args['remise_percent'] ?? 0) / 100);

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], (string) $qty, dol_trunc($what, 60), ($parent ? $parent->ref : ''), price(price2num($total, 'MT'))));
		}

		// A single record (third party, product, category, ticket) has no lines:
		// it names the arguments that make up its sentence, then every other
		// argument the call will write, so the human approves nothing they did
		// not get to see. Language keys opt in to that extra list with a
		// trailing %s; keys without it simply ignore the appended value.
		if (!empty($write['args'])) {
			$values = array();
			foreach ($write['args'] as $argname) {
				$values[] = dol_trunc($this->previewValue($write, $argname, $args[$argname] ?? '', $args), 80);
			}
			// Only the declared parameters reach the REST call (see execute()): an
			// internal '_' argument or one the call drops is never shown as written.
			$declared = (array) ($this->methodMetaFor($toolName)['params'] ?? array());
			$extra = array();
			foreach ($args as $argname => $argvalue) {
				// The subtype is named by previewCreateFields(), not by its rowid.
				if (in_array($argname, $write['args'], true) || !array_key_exists($argname, $declared) || is_array($argvalue) || (string) $argvalue === '' || $argname === 'subtype') {
					continue;
				}
				$extra[] = $argname.'='.dol_trunc($this->previewValue($write, $argname, $argvalue, $args), 40);
			}
			$values[] = empty($extra) ? '' : ' ('.implode(', ', $extra).')';
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], ...$values).$this->previewCreateFields($args));
		}

		$who = '';
		$socid = (int) ($args[$write['thirdparty']] ?? 0);
		if ($socid > 0) {
			require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$soc = new Societe($this->db);
			if ($soc->fetch($socid) > 0) {
				$who = ' '.$langs->transnoentitiesnoconv("AIPreviewForThirdparty", $soc->name);
			}
		}

		$lines = isset($args[$write['lines']]) && is_array($args[$write['lines']]) ? $args[$write['lines']] : array();
		$total = 0.0;
		$priced = false;
		foreach ($lines as $line) {
			// A received line is valued at its cost price, a sold one at its selling price.
			$unitprice = $line['subprice'] ?? ($line['cost_price'] ?? '');
			if ($unitprice === '' || is_null($unitprice)) {
				continue;
			}
			$priced = true;
			$total += ((float) ($line['qty'] ?? 1)) * ((float) $unitprice);
		}
		$what = $langs->transnoentitiesnoconv(count($lines) === 1 ? "AIPreviewLine" : "AIPreviewLines", (string) count($lines));
		if ($priced) {
			$what .= ', '.price($total);
		} elseif (($write['kind'] ?? '') !== 'shipment') {
			$what .= ', '.$langs->transnoentitiesnoconv("AIPreviewFromCatalogue");	// a shipment line carries no price at all
		}
		if (($write['kind'] ?? '') !== '' && $lines) {
			// Goods are confirmed line by line: what, how many, and where they go.
			$what .= ': '.$this->previewLogisticLines($lines, (string) $write['kind']);
		}

		return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $who, $what).$this->previewCreateFields($args));
	}

	/**
	 * One value of a confirmation sentence, the way the user knows it: the record
	 * an id stands for, hours rather than the seconds the API takes, a date as
	 * a date. Anything else is shown as given.
	 *
	 * @param  array<string,mixed> $write   The 'write' enrichment of the tool.
	 * @param  string              $argname Argument name.
	 * @param  mixed               $value   Its value, after normaliseWriteArgs().
	 * @param  array<string,mixed> $args    All the arguments (the source of a contact).
	 * @return string                       Text for the sentence.
	 */
	private function previewValue(array $write, $argname, $value, array $args)
	{
		global $langs;

		if (is_array($value)) {
			return '';
		}
		// An argument resolved to a rowid (a country, a unit, a warehouse) is shown by the name kept next to it.
		if (isset($args['_label_'.$argname]) && is_scalar($args['_label_'.$argname]) && (string) $args['_label_'.$argname] !== '') {
			return (string) $args['_label_'.$argname];
		}
		$value = (string) $value;
		if ($value !== '' && in_array($argname, (array) ($write['hours'] ?? array()), true) && is_numeric($value)) {
			return convertSecondToTime((int) $value, 'allhourmin');
		}
		if ($value !== '' && in_array($argname, (array) ($write['dates'] ?? array()), true) && is_numeric($value)) {
			return dol_print_date((int) $value, 'day');
		}
		$class = (string) ($write['object'] ?? '');
		// An argument naming a record other than the written one (the website a
		// page is created in) is resolved to what the user knows it by.
		$argsObjects = (array) ($write['args_objects'] ?? array());
		if (isset($argsObjects[$argname]) && is_numeric($value) && (int) $value > 0 && !empty($this->db)) {
			$obj = $this->fetchRecord((string) $argsObjects[$argname], (int) $value);
			return ($obj && $this->userCanReach((string) $argsObjects[$argname], (int) $obj->id)) ? $this->describeRecord($obj) : $value;
		}
		// The record the write is about, named only to a user who may see it.
		if ($class !== '' && $argname === (string) ($write['target'] ?? 'id') && is_numeric($value) && (int) $value > 0 && !empty($this->db)) {
			$obj = $this->fetchRecord($class, (int) $value);
			return ($obj && $this->userCanReach($class, (int) $obj->id)) ? $this->describeRecord($obj) : $value;
		}
		if ($argname === (string) ($write['thirdparty'] ?? '') && is_numeric($value) && (int) $value > 0 && !empty($this->db)) {
			$soc = $this->fetchRecord('Societe', (int) $value);
			return ($soc && $this->userCanReach('Societe', (int) $soc->id)) ? $this->describeRecord($soc) : $value;
		}
		if ($class === 'Ticket' && $argname === 'track_id' && $value !== '' && !empty($this->db)) {
			require_once DOL_DOCUMENT_ROOT.'/ticket/class/ticket.class.php';
			$ticket = new Ticket($this->db);
			if ($ticket->fetch(0, '', $value) > 0 && $this->userCanReach('Ticket', (int) $ticket->id)) {
				return $this->describeRecord($ticket);
			}
		}
		if ($argname === 'contactid' && is_numeric($value) && (int) $value > 0 && !empty($this->db)) {
			if ((string) ($args['source'] ?? 'external') === 'internal') {
				$u = new User($this->db);
				return ($u->fetch((int) $value) > 0) ? $u->getFullName($langs) : $value;
			}
			$contact = $this->fetchRecord('Contact', (int) $value);
			return ($contact && $this->userCanReach('Contact', (int) $contact->id)) ? $this->describeRecord($contact) : $value;
		}

		return $value;
	}

	/**
	 * Refuse, before any confirmation, a write that could only fail, so the user
	 * is never asked to approve it:
	 * - a document for a third party that is missing, unknown, or that several
	 *   third parties fit (the API would answer "Thirdparty with id=0 not found");
	 * - a line for a record that is missing or no longer a draft, or for an
	 *   unknown product;
	 * - a create that misses a mandatory extra field or invoice subtype.
	 *
	 * @param  string             $toolName Tool being called.
	 * @param  array<string,mixed> $args    Arguments as received.
	 * @return string                       Error message, or '' to proceed.
	 */
	public function writePrecheck(string $toolName, array $args)
	{
		// A generic tool: the checks of the original tool it runs, and its rights.
		$target = $this->mergedToolTarget($toolName, $args);
		if ($target !== null) {
			if ($target === '') {
				return $this->mergedToolWrites($toolName) ? "Unknown or missing value for '".$this->mergedToolArg($toolName)."'." : '';
			}
			$refused = $this->mergedToolRightsRefusal($target);
			if ($refused !== '') {
				return $refused;
			}
			unset($args[$this->mergedToolArg($toolName)]);

			return $this->writePrecheck($target, $args);
		}

		// The checks of core first, then the ones of the modules.
		$refused = $this->precheckWrite($toolName, $args);
		if ($refused !== '') {
			return $refused;
		}

		return $this->precheckByModules($toolName, $args);
	}

	/**
	 * The checks of writePrecheck() core makes itself.
	 *
	 * @param  string             $toolName Tool being called.
	 * @param  array<string,mixed> $args    Arguments as received.
	 * @return string                       Error message, or '' to proceed.
	 */
	private function precheckWrite(string $toolName, array $args)
	{
		global $langs, $user;

		$write = $this->writeMetaFor($toolName);
		if (empty($write)) {
			return '';
		}
		$args = $this->applyFixedParams($toolName, $args);

		try {
			$args = $this->normaliseWriteArgs($args, $write);
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}
		if (!empty($write['update'])) {
			return '';
		}

		$kind = (string) ($write['kind'] ?? '');
		if (in_array($kind, array('update', 'action', 'delete', 'payment', 'line'), true)) {
			return $this->precheckTargetWrite($write, $args);
		}
		// What the arguments already showed: a project that cannot be found, a
		// required field left empty (the third party is checked below).
		if (!empty($this->writeProblems)) {
			return $this->writeProblems[0];
		}
		foreach ((array) ($write['required'] ?? array()) as $field) {
			if ($field !== ($write['thirdparty'] ?? '') && (!isset($args[$field]) || $args[$field] === '' || $args[$field] === array())) {
				$langs->load('other');
				return $langs->transnoentitiesnoconv('AIWriteMissingField', $field);
			}
		}

		if (!empty($write['thirdparty'])) {
			$field = (string) $write['thirdparty'];
			$named = false;
			foreach (array($field, 'thirdparty', 'company', 'customer', 'supplier') as $key) {
				if (!empty($args[$key])) {
					$named = true;
				}
			}
			// A contact, a project or a ticket may be for no third party at all:
			// a third party the write does not require is checked only when one
			// was given. When it is required, any missing, non-numeric or
			// non-positive value stays refused.
			$optional = !empty($write['thirdparty_optional']) || !in_array($field, (array) ($write['required'] ?? array()), true);
			if ($optional && !$named) {
				$field = '';
			}
			// A rowid the user may not see is refused like an unknown one, before
			// a confirmation sentence could name it (the REST class would refuse
			// the write itself, but only after the user read the sentence).
			if ($field !== '' && is_numeric($args[$field] ?? '') && (int) $args[$field] > 0 && $this->user instanceof User && !$this->userCanReach('Societe', (int) $args[$field])) {
				$langs->load('other');
				return $langs->transnoentitiesnoconv('AIWriteThirdpartyNotFound', (string) ((int) $args[$field]));
			}
			if ($field !== '' && (empty($args[$field]) || !is_numeric($args[$field]) || (int) $args[$field] <= 0)) {
				$langs->load('other');
				$named = '';
				foreach (array($field, 'thirdparty', 'company', 'customer', 'supplier') as $key) {
					if (!empty($args[$key]) && is_string($args[$key]) && !is_numeric($args[$key])) {
						$named = trim($args[$key]);
						break;
					}
				}
				if ($named === '') {
					return $langs->transnoentitiesnoconv('AIWriteNoThirdparty');
				}

				require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';
				$names = array();
				foreach (aiFindThirdpartiesInText($this->db, $user, $named) as $mt) {
					foreach ($mt['candidates'] as $c) {
						if ($c['visible']) {
							$names[] = $c['name'].' (id '.$c['id'].')';
						}
					}
				}
				if (count($names) > 1) {
					return $langs->transnoentitiesnoconv('AIWriteSeveralThirdparties', $named, implode(', ', $names));
				}
				if (count($names) === 1) {
					// Part of the name fits one company, the rest does not: ask, never assume.
					return $langs->transnoentitiesnoconv('AIWriteThirdpartyDidYouMean', $named, $names[0]);
				}

				return $langs->transnoentitiesnoconv('AIWriteThirdpartyNotFound', $named);
			}
		}

		// Every mandatory field left out, asked for at once.
		if (!empty($this->writeMissing)) {
			$langs->load('other');
			return $langs->transnoentitiesnoconv('AIWriteRequiredFieldsMissing', implode('; ', $this->writeMissing));
		}

		// A logistic document: nothing is asked of the user when the write would
		// fail anyway - standalone documents switched off, no line, a line with
		// no product to move, or no warehouse to receive into.
		$kind = (string) ($write['kind'] ?? '');
		if ($kind !== '') {
			$langs->load('other');
			$standaloneConst = ($kind === 'reception') ? 'RECEPTION_STANDALONE' : 'SHIPMENT_STANDALONE';
			if (!empty($args['origin_id']) || !empty($args['origin_type'])) {
				// These tools write free lines: from an order, the card is the way.
				return $langs->transnoentitiesnoconv('AIWriteLogisticFromOrder', $kind);
			}
			if (!getDolGlobalString($standaloneConst)) {
				return $langs->transnoentitiesnoconv('AIWriteStandaloneOff', $kind, $standaloneConst);
			}
			$lines = isset($args[$write['lines']]) && is_array($args[$write['lines']]) ? $args[$write['lines']] : array();
			if (empty($lines)) {
				return $langs->transnoentitiesnoconv('AIWriteNoLines');
			}
			if (!empty($this->unresolvedProducts)) {
				return $this->unresolvedProductsMessage();
			}
			if ($kind === 'reception') {
				foreach ($lines as $line) {
					if (!is_array($line) || empty($line['fk_product'])) {
						return $langs->transnoentitiesnoconv('AIWriteReceptionLineNeedsProduct', (string) (is_array($line) ? ($line['desc'] ?? '') : ''));
					}
					if (empty($line['fk_entrepot']) && !getDolGlobalString('STOCK_WAREHOUSE_NOT_REQUIRED_FOR_RECEPTIONS')) {
						return $langs->transnoentitiesnoconv('AIWriteNoWarehouse');
					}
				}
			}
			if ($kind === 'shipment' && (!getDolGlobalInt('SHIPMENTS_ALLOW_FREE_LINES') || getDolGlobalString('MAIN_DISABLE_FREE_LINES'))) {
				// The REST create refuses a line with no product unless free lines
				// are allowed on shipments: say it before the user is asked to approve.
				foreach ($lines as $line) {
					if (!is_array($line) || empty($line['fk_product'])) {
						return $langs->transnoentitiesnoconv('AIWriteShipmentLineNeedsProduct', (string) (is_array($line) ? ($line['desc'] ?? '') : ''));
					}
				}
			}

			return '';
		}

		if (empty($write['parent'])) {
			return '';
		}

		$parent = $this->fetchWriteParent($write, $args);
		// A document the user may not see is answered like a missing one: no ref,
		// no status, no sentence naming it.
		if (!$parent || ($this->user instanceof User && !$this->userCanReach((string) $write['object'], (int) $parent->id))) {
			return "No record found with ".$write['parent']."=".((string) ($args[$write['parent']] ?? '')).". Look its rowid up by ref first.";
		}
		// Core only adds lines to a draft, and otherwise fails with no message.
		if ((int) $parent->status !== 0) {
			return "Record ".$parent->ref." is not a draft (status ".((int) $parent->status)."): lines can only be added to a draft. Nothing was written.";
		}
		if (!empty($this->unresolvedProducts)) {
			return $this->unresolvedProductsMessage();
		}

		return '';
	}

	/**
	 * Let the modules refuse a write before the user is asked to approve it,
	 * the way their doActions hook refuses the same record on the card: hook
	 * 'checkMcpApiBridgeWrite' of the 'aimcp' context. The hook receives the
	 * record as it will be after the write (a new, unsaved one for a create),
	 * and in $parameters:
	 * - 'tool': name of the tool;
	 * - 'operation': 'create', 'addline', 'update', 'action', 'delete',
	 *   'payment' or 'line';
	 * - 'class': business class of the record;
	 * - 'args': the arguments the write will be made with.
	 * It returns a negative value, with its message in ->error or ->errors,
	 * to refuse: the message is what the user reads, and nothing is written.
	 *
	 * @param  string             $toolName Tool being called.
	 * @param  array<string,mixed> $args    Arguments as received.
	 * @return string                       Message of the module that refuses, or '' to proceed.
	 */
	private function precheckByModules(string $toolName, array $args)
	{
		global $hookmanager, $langs;

		$write = $this->writeMetaFor($toolName);
		if (empty($write) || empty($this->db)) {
			return '';
		}
		if (!is_object($hookmanager)) {
			require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($this->db);
		}
		$hookmanager->initHooks(array('aimcp'));
		if (empty($hookmanager->hooks['aimcp'])) {
			return '';	// no module listens: the arguments are not prepared twice for nothing
		}
		$args = $this->applyFixedParams($toolName, $args);
		try {
			$args = $this->normaliseWriteArgs($args, $write);
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}
		foreach (array_keys($args) as $name) {
			if ($name === 'requestState' || substr((string) $name, 0, 1) === '_') {
				unset($args[$name]);
			}
		}

		$class = (string) ($write['object'] ?? '');
		$kind = (string) ($write['kind'] ?? '');
		$object = null;
		if (!empty($write['update']) || $kind === 'update') {
			$operation = 'update';
			$current = !empty($write['update']) ? $this->fetchWriteParent($write, $args) : $this->writeTarget;
			if ($current instanceof CommonObject) {
				// The record as the write leaves it.
				$object = clone $current;
				$changes = !empty($write['update']) ? array_intersect_key($args, $write['update']) : array_intersect_key($args, array_flip((array) ($write['fields'] ?? array())));
				$this->applyWriteFields($object, $changes);
			}
		} elseif (in_array($kind, array('action', 'delete', 'payment', 'line'), true)) {
			$operation = $kind;
			$object = $this->writeTarget;
		} elseif (!empty($write['parent'])) {
			$operation = 'addline';
			$object = $this->fetchWriteParent($write, $args);
		} else {
			$operation = 'create';
			$object = ($class !== '') ? $this->newWriteObject($class) : null;
			if ($object instanceof CommonObject) {
				$this->applyWriteFields($object, $args);
			}
		}

		// The hook manager keeps the errors of every hook run before: only the
		// ones this run adds are the refusal. ->error is set by the run that fails.
		$knownErrors = count($hookmanager->errors);
		$parameters = array('tool' => $toolName, 'operation' => $operation, 'class' => $class, 'args' => $args);
		$action = $operation;
		$reshook = $hookmanager->executeHooks('checkMcpApiBridgeWrite', $parameters, $object, $action);
		if ($reshook >= 0) {
			return '';
		}
		$newErrors = array_slice($hookmanager->errors, $knownErrors);
		$message = trim($hookmanager->error.' '.implode(' ', array_filter($newErrors)));
		dol_syslog(get_class($this).'::precheckByModules '.$toolName.' refused by a module: '.$message, LOG_INFO);
		if ($message === '') {
			$langs->load('other');
			$message = $langs->transnoentitiesnoconv('AIWriteRefusedByModule');
		}

		return $message;
	}

	/**
	 * Copy the fields of a write onto a record, for a module to check it: only
	 * the properties the class has, the extra fields merged.
	 *
	 * @param  CommonObject        $object Record.
	 * @param  array<string,mixed> $fields Field => value.
	 * @return void
	 */
	private function applyWriteFields($object, array $fields)
	{
		foreach ($fields as $field => $value) {
			if ($field === 'array_options') {
				$object->array_options = array_merge((array) $object->array_options, (array) $value);
			} elseif ($field !== 'lines' && property_exists($object, (string) $field)) {
				$object->$field = $value;
			}
		}
	}

	/**
	 * References close to one that matched no product, for the user to pick from:
	 * the supplier's references when the document is a supplier one (the note
	 * says "33303", the catalogue has "33303-6"), else our own references.
	 *
	 * @param  string   $wanted Reference as written on the document.
	 * @param  int      $socid  Supplier whose catalogue is searched, 0 for a customer document.
	 * @return string[]         Up to five "ref = our ref (label)" strings, closest first.
	 */
	private function closeProductRefs($wanted, $socid)
	{
		$wanted = trim((string) $wanted);
		if (dol_strlen($wanted) < 3) {
			return array();
		}
		// "5553-987" on the note, "5553-12" and "5553-14" in the catalogue (a size
		// the note omits): try the stem before the last separator too. Then the
		// stem before a trailing number ("SEAFXR20" -> the SEAFXR family), so a
		// missing size still shows its siblings.
		$stems = array($wanted);
		if (preg_match('/^(.{3,})[-\/ .][^-\/ .]+$/', $wanted, $reg)) {
			$stems[] = $reg[1];
		}
		if (preg_match('/^(.{3,}?)\d+$/', $wanted, $reg)) {
			$stems[] = $reg[1];
		}
		$found = array();
		foreach ($stems as $stem) {
			if ($socid > 0) {
				$sql = "SELECT DISTINCT pfp.ref_fourn, p.ref, p.label FROM ".$this->db->prefix()."product_fournisseur_price as pfp";
				$sql .= " INNER JOIN ".$this->db->prefix()."product as p ON p.rowid = pfp.fk_product";
				$sql .= " WHERE pfp.entity IN (".getEntity('productsupplierprice').") AND pfp.fk_soc = ".((int) $socid);
				$sql .= " AND pfp.ref_fourn LIKE '".$this->db->escape($this->db->escapeforlike($stem))."%' ORDER BY pfp.ref_fourn LIMIT 6";
				$resql = $this->db->query($sql);
				while ($resql && ($obj = $this->db->fetch_object($resql))) {
					$found[$obj->ref_fourn] = $obj->ref_fourn.' = '.$obj->ref.' ('.dol_trunc((string) $obj->label, 30).')';
				}
			}
			if (empty($found)) {
				$sql = "SELECT ref, label FROM ".$this->db->prefix()."product";
				$sql .= " WHERE entity IN (".getEntity('product').") AND ref LIKE '".$this->db->escape($this->db->escapeforlike($stem))."%' ORDER BY ref LIMIT 6";
				$resql = $this->db->query($sql);
				while ($resql && ($obj = $this->db->fetch_object($resql))) {
					$found[$obj->ref] = $obj->ref.' ('.dol_trunc((string) $obj->label, 30).')';
				}
			}
			if (!empty($found)) {
				break;
			}
		}

		return array_slice(array_values($found), 0, 5);
	}

	/**
	 * Message refusing a write whose products could not be resolved, with the
	 * close references found for each, so the user (or the model) can pick one.
	 *
	 * @return string Message for the caller.
	 */
	private function unresolvedProductsMessage()
	{
		$parts = array();
		foreach ($this->unresolvedProducts as $wanted => $close) {
			$parts[] = "'".((string) $wanted)."'".(empty($close) ? '' : ' (close refs: '.implode(', ', $close).')');
		}

		return "Product ".implode(', ', $parts)." not found, or several products match it. A supplier reference is looked up in the catalogue of the resolved supplier only. Use a close ref if it is the right product, search with api_products_list, or create it with api_products_create first and record its supplier reference with api_products_purchase_price_create, so that the next document of this supplier finds it.";
	}

	/**
	 * Files of the business classes the writes name, by class.
	 *
	 * @return array<string,string> Class => path under DOL_DOCUMENT_ROOT.
	 */
	private function recordClassFiles()
	{
		return array(
			'Facture' => '/compta/facture/class/facture.class.php',
			'Commande' => '/commande/class/commande.class.php',
			'Propal' => '/comm/propal/class/propal.class.php',
			'FactureFournisseur' => '/fourn/class/fournisseur.facture.class.php',
			'CommandeFournisseur' => '/fourn/class/fournisseur.commande.class.php',
			'SupplierProposal' => '/supplier_proposal/class/supplier_proposal.class.php',
			'Societe' => '/societe/class/societe.class.php',
			'Product' => '/product/class/product.class.php',
			'Contact' => '/contact/class/contact.class.php',
			'Project' => '/projet/class/project.class.php',
			'Task' => '/projet/class/task.class.php',
			'Ticket' => '/ticket/class/ticket.class.php',
			'Fichinter' => '/fichinter/class/fichinter.class.php',
			'Contrat' => '/contrat/class/contrat.class.php',
			'Reception' => '/reception/class/reception.class.php',
			'Expedition' => '/expedition/class/expedition.class.php',
			'WebsitePage' => '/website/class/websitepage.class.php',
			'Website' => '/website/class/website.class.php',
			'Cronjob' => '/cron/class/cronjob.class.php',
			'ExpenseReport' => '/expensereport/class/expensereport.class.php',
			'Mailing' => '/comm/mailing/class/mailing.class.php',
			'ActionComm' => '/comm/action/class/actioncomm.class.php'
		);
	}

	/**
	 * A new, unsaved record of one of the classes the writes name.
	 *
	 * @param  string $class Business class.
	 * @return CommonObject|null Record, or null for a class the writes do not name.
	 */
	private function newWriteObject($class)
	{
		$paths = $this->recordClassFiles();
		if (empty($paths[$class])) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.$paths[$class];
		$obj = new $class($this->db);
		'@phan-var-force CommonObject $obj';

		return $obj;
	}

	/**
	 * Record of a write on an existing record, by rowid or by ref: the business
	 * documents of fetchBusinessObject() and the records only these writes use
	 * (contacts, projects, tasks, interventions, contracts, tickets).
	 *
	 * @param  string $class Business class declared by the write.
	 * @param  int    $id    Rowid of the record, 0 to look it up by ref.
	 * @param  string $ref   Ref of the record, used when no rowid is given.
	 * @return CommonObject|null Record, or null when it cannot be read.
	 */
	protected function fetchRecord($class, $id, $ref = '')
	{
		$paths = $this->recordClassFiles();
		$ref = trim((string) $ref);
		if (empty($paths[$class]) || ((int) $id <= 0 && $ref === '')) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.$paths[$class];
		$obj = new $class($this->db);
		'@phan-var-force Facture|Commande|Propal|FactureFournisseur|CommandeFournisseur|SupplierProposal|Societe|Product|Contact|Project|Task|Ticket|Fichinter|Contrat|Reception|Expedition|WebsitePage|Website|Cronjob|ExpenseReport|Mailing|ActionComm $obj';
		if ((int) $id > 0) {
			$found = ($obj->fetch((int) $id) > 0);
		} elseif ($obj instanceof Contact || $obj instanceof Societe) {
			$found = false;	// no ref: found by name elsewhere, or by rowid
		} else {
			$found = ($obj->fetch(0, $ref) > 0);
		}

		return ($found && (int) $obj->id > 0) ? $obj : null;
	}

	/**
	 * Record a targeted write is about, from the id or the words the model sent.
	 *
	 * @param  array<string,mixed> $write 	The 'write' enrichment of the tool. Only 3 keys are used:
	 *                                    	'object' (business class of the record, e.g. 'Website'),
	 *                                    	'lookup' (how a non numeric value is found: 'ref', 'thirdparty' for a name, or '' for rowid only),
	 *                                    	'label' (name of the record in messages, 'object' when not set).
	 * @param  mixed               $value 	Rowid, ref or name given by the model.
	 * @return CommonObject|null          	Record, or null when none or several fit (the reason is in writeProblems).
	 */
	private function resolveWriteTarget(array $write, $value)
	{
		global $langs, $user;

		$class = (string) ($write['object'] ?? '');
		$label = (string) ($write['label'] ?? $class);
		if (is_numeric($value) && (int) $value > 0) {
			return $this->fetchRecord($class, (int) $value);
		}
		$value = trim((string) $value);
		if ($value === '') {
			return null;
		}

		$lookup = (string) ($write['lookup'] ?? '');
		if ($lookup === 'thirdparty') {
			// The same matching as the documents: trade name, words in any order.
			require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';
			$names = array();
			$ids = array();
			foreach (aiFindThirdpartiesInText($this->db, $user, $value) as $mt) {
				foreach ($mt['candidates'] as $cid => $c) {
					if ($c['visible'] && !isset($ids[$cid])) {
						$ids[$cid] = true;
						$names[] = $c['name'].' (id '.$cid.')';
					}
				}
			}
			if (count($ids) === 1) {
				return $this->fetchRecord($class, (int) key($ids));
			}
			if (count($ids) > 1) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteSeveralThirdparties', $value, implode(', ', $names));
			}

			return null;
		}
		if ($lookup === 'ref') {
			return $this->fetchRecord($class, 0, $value);
		}

		return null;
	}

	/**
	 * Whether the acting user may reach a record, with the same check the REST
	 * class makes before touching it (sales representative restriction, entity).
	 *
	 * @param  string $class Business class of the record.
	 * @param  int    $id    Rowid of the record.
	 * @return bool
	 */
	private function userCanReach($class, $id)
	{
		// Feature, table&shared element, second level feature: as each REST class passes them.
		$map = array(
			'Task' => array('task', '', ''),
			'Ticket' => array('ticket', '', ''),
			'ActionComm' => array('actioncomm', 'actioncomm', ''),
			'Facture' => array('facture', '', ''),
			'Commande' => array('commande', '', ''),
			'Propal' => array('propal', '', ''),
			'FactureFournisseur' => array('fournisseur', 'facture_fourn', 'facture'),
			'CommandeFournisseur' => array('fournisseur', 'commande_fournisseur', 'commande'),
			'SupplierProposal' => array('supplier_proposal', '', ''),
			'Societe' => array('societe', '', ''),
			'Product' => array('product', '', ''),
			'Contact' => array('contact', 'socpeople&societe', ''),
			'Project' => array('project', '', ''),
			'Reception' => array('reception', '', ''),
			'Expedition' => array('expedition', '', ''),
			'Contrat' => array('contrat', '', ''),
			'Fichinter' => array('ficheinter', '', ''),
			'Website' => array('website', '', ''),
			'Mailing' => array('mailing', '', '')
		);
		// An expense report is reached by its employee, his managers and its approver: the
		// hierarchy rule of core needs the record itself, as the REST class passes it.
		if ($class === 'ExpenseReport') {
			$report = $this->fetchRecord('ExpenseReport', (int) $id);
			require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

			return ($report instanceof ExpenseReport) && (bool) checkUserAccessToObject($this->user, array('expensereport'), $report, '', '', 'fk_soc', 'rowid');
		}
		// A website page has no entity: it is reached through its website, as the REST class checks it.
		if ($class === 'WebsitePage') {
			$page = $this->fetchRecord('WebsitePage', (int) $id);
			if (!($page instanceof WebsitePage)) {
				return false;
			}
			$class = 'Website';
			$id = (int) $page->fk_website;
		}
		if (!isset($map[$class])) {
			return true;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
		$m = $map[$class];

		return (bool) checkUserAccessToObject($this->user, array($m[0]), (int) $id, $m[1], ($m[2] !== '' ? array($m[2]) : ''), 'fk_soc', 'rowid');
	}

	/**
	 * Third party of a record, 0 for a record that has none (product, third party).
	 *
	 * @param  CommonObject|null $obj Record.
	 * @return int
	 */
	private function socidOf($obj)
	{
		$vars = is_object($obj) ? get_object_vars($obj) : array();

		return (int) ($vars['socid'] ?? 0);
	}

	/**
	 * Short description of a document for a confirmation: ref, third party, amount.
	 *
	 * @param  CommonObject $obj Record.
	 * @return string
	 */
	private function describeRecord($obj)
	{
		global $conf, $langs;

		if ($obj instanceof Societe) {
			return (string) $obj->name;
		}
		if ($obj instanceof Product) {
			return $obj->ref.' - '.$obj->label;
		}
		if ($obj instanceof Contact) {
			return $obj->getFullName($langs);
		}
		$parts = array((string) $obj->ref);
		// A task or a ticket is known by its label or subject more than its ref.
		if ($obj instanceof Task && (string) $obj->label !== '') {
			$parts[] = (string) $obj->label;
		}
		if ($obj instanceof Ticket && (string) $obj->subject !== '') {
			$parts[] = (string) $obj->subject;
		}
		// An expense report belongs to an employee, not to a third party.
		if ($obj instanceof ExpenseReport && (int) $obj->fk_user_author > 0) {
			$employee = new User($this->db);
			if ($employee->fetch((int) $obj->fk_user_author) > 0) {
				$parts[] = $employee->getFullName($langs);
			}
		}
		if ($obj instanceof Mailing && (string) $obj->title !== '') {
			$parts[] = (string) $obj->title;
		}
		if ($this->socidOf($obj) > 0) {
			require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$soc = new Societe($this->db);
			if ($soc->fetch($this->socidOf($obj)) > 0) {
				$parts[] = $soc->name;
			}
		}
		if (!empty($obj->total_ttc)) {
			$parts[] = price((float) $obj->total_ttc, 0, $langs, 1, -1, -1, $conf->currency);
		}

		return implode(' - ', $parts);
	}

	/**
	 * Name of a warehouse for a confirmation sentence: its ref, or the rowid when unknown.
	 *
	 * @param  int    $id Rowid of the warehouse, 0 for none.
	 * @return string
	 */
	private function warehouseLabel($id)
	{
		if ((int) $id <= 0) {
			return '-';
		}
		$resql = $this->db->query("SELECT ref, lieu FROM ".$this->db->prefix()."entrepot WHERE rowid = ".((int) $id));
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (string) ($obj->ref !== '' ? $obj->ref : $obj->lieu);
		}

		return (string) $id;
	}

	/**
	 * Open warehouse from the words of the user, or the only one there is.
	 *
	 * @param  mixed $value Name, ref or rowid given; empty when none was said.
	 * @return int          Rowid, 0 when none or several fit (the reason is in writeProblems).
	 */
	private function resolveWarehouse($value)
	{
		global $langs;

		$list = array();
		$sql = "SELECT rowid, ref, lieu FROM ".$this->db->prefix()."entrepot";
		$sql .= " WHERE entity IN (".getEntity('stock').") AND statut = 1";
		$sql .= " ORDER BY ref LIMIT 100";
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$list[(int) $obj->rowid] = array((string) $obj->ref, (string) $obj->lieu);
		}
		$names = array();
		foreach ($list as $id => $w) {
			$names[] = $w[0].' (id '.$id.')';
		}

		return $this->pickOne($list, $value, $names, 'AIWriteWhichWarehouse', 'AIWriteWarehouseNotFound', 'AIWriteNoOpenWarehouse');
	}

	/**
	 * Open bank account from the words of the user, or the only one there is.
	 *
	 * @param  mixed $value Label, ref or rowid given; empty when none was said.
	 * @return int          Rowid, 0 when none or several fit (the reason is in writeProblems).
	 */
	private function resolveBankAccount($value)
	{
		$list = array();
		$sql = "SELECT rowid, ref, label FROM ".$this->db->prefix()."bank_account";
		$sql .= " WHERE entity IN (".getEntity('bank_account').") AND clos = 0";
		$sql .= " ORDER BY label LIMIT 100";
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$list[(int) $obj->rowid] = array((string) $obj->label, (string) $obj->ref);
		}
		$names = array();
		foreach ($list as $id => $b) {
			$names[] = $b[0].' (id '.$id.')';
		}

		return $this->pickOne($list, $value, $names, 'AIWriteWhichBankAccount', 'AIWriteBankAccountNotFound', 'AIWriteNoBankAccount');
	}

	/**
	 * Active payment mode from the words of the user: its code, its label in the
	 * dictionary or in the user's language, or the usual words for it.
	 *
	 * @param  mixed $value Code, label, words or rowid given.
	 * @return int          Rowid in c_paiement, 0 when none fits (the reason is in writeProblems).
	 */
	private function resolvePaymentMode($value)
	{
		global $langs;

		$langs->load('bills');
		$synonyms = array('cash' => 'LIQ', 'espèces' => 'LIQ', 'check' => 'CHQ', 'cheque' => 'CHQ', 'chèque' => 'CHQ', 'transfer' => 'VIR', 'bank transfer' => 'VIR', 'wire' => 'VIR', 'virement' => 'VIR', 'card' => 'CB', 'credit card' => 'CB', 'debit card' => 'CB', 'carte' => 'CB', 'direct debit' => 'PRE');
		$list = array();
		$sql = "SELECT id, code, libelle FROM ".$this->db->prefix()."c_paiement";
		$sql .= " WHERE active = 1 AND entity IN (".getEntity('c_paiement').")";
		$sql .= " ORDER BY id LIMIT 100";
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$list[(int) $obj->id] = array((string) $obj->code, (string) $obj->libelle, $langs->transnoentitiesnoconv('PaymentType'.$obj->code), $langs->transnoentitiesnoconv('PaymentTypeShort'.$obj->code));
		}
		$names = array();
		foreach ($list as $p) {
			$names[] = $p[2].' ('.$p[0].')';
		}
		$want = dol_strtolower(trim((string) $value));
		if (isset($synonyms[$want])) {
			$value = $synonyms[$want];
		}

		return $this->pickOne($list, $value, $names, 'AIWriteWhichPaymentMode', 'AIWritePaymentModeNotFound', '', false);
	}

	/**
	 * One entry of a short list from what the user said: its rowid, one of its
	 * names said in full, else the only entry whose name contains the words.
	 *
	 * @param  array<int,string[]> $list       Rowid => names it is known by.
	 * @param  mixed               $value      What the user said, empty when nothing.
	 * @param  string[]            $names      Names to list when asking.
	 * @param  string              $askKey     Translation key when nothing was said and several exist.
	 * @param  string              $missingKey Translation key when nothing fits what was said.
	 * @param  string              $noneKey    Translation key when the list is empty, '' to never refuse for that.
	 * @param  bool                $onlyOne    Take the only entry when nothing was said.
	 * @return int                             Rowid, 0 when none or several fit.
	 */
	private function pickOne(array $list, $value, array $names, $askKey, $missingKey, $noneKey, $onlyOne = true)
	{
		global $langs;

		$langs->load('other');
		if (empty($list)) {
			if ($noneKey !== '') {
				$this->writeProblems[] = $langs->transnoentitiesnoconv($noneKey);
			}
			return 0;
		}
		$value = trim((string) $value);
		if ($value === '') {
			if ($onlyOne && count($list) === 1) {
				return (int) key($list);
			}
			$this->writeProblems[] = $langs->transnoentitiesnoconv($askKey, implode(', ', $names));
			return 0;
		}
		if (is_numeric($value) && isset($list[(int) $value])) {
			return (int) $value;
		}
		$want = dol_strtolower($value);
		$contains = array();
		foreach ($list as $id => $known) {
			foreach ($known as $knownname) {
				$haystack = dol_strtolower((string) $knownname);
				if ($haystack === '') {
					continue;
				}
				if ($haystack === $want) {
					return (int) $id;
				}
				if (strpos($haystack, $want) !== false) {
					$contains[$id] = true;
				}
			}
		}
		if (count($contains) === 1) {
			return (int) key($contains);
		}
		$this->writeProblems[] = $langs->transnoentitiesnoconv($missingKey, $value, implode(', ', $names));

		return 0;
	}

	/**
	 * Arguments of a write on one existing record that is not a targeted write
	 * (a ticket reply, a ticket or task edit, a ticket contact): the record given
	 * by rowid or ref is found here, with the user's access, so a ref works as
	 * the id and an unknown record is refused before the confirmation. A
	 * contact is checked the same way, and a value another tool handles (a
	 * ticket closed or assigned) is pointed to that tool.
	 *
	 * @param  array<string,mixed> $args  Arguments as sent.
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @return array<string,mixed>        Arguments with the record rowid.
	 */
	private function normaliseOneRecordArgs(array $args, array $write)
	{
		global $langs;

		$langs->load('other');
		$class = (string) ($write['object'] ?? '');
		$label = (string) ($write['label'] ?? $class);
		$field = (string) ($write['target'] ?? 'id');
		$given = $args[$field] ?? ($args['ref'] ?? '');
		unset($args['ref']);
		$canCheck = !empty($this->db) && $this->user instanceof User;
		if ((string) $given !== '') {
			$obj = $canCheck ? $this->resolveWriteTarget($write, $given) : null;
			if ($canCheck && (!$obj || !$this->userCanReach($class, (int) $obj->id))) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', $label, (string) $given);
			} elseif ($obj) {
				$args[$field] = (int) $obj->id;
				if (!empty($write['track_from_target']) && empty($args['track_id']) && $obj instanceof Ticket) {
					$args['track_id'] = (string) $obj->track_id;
				}
			}
		} elseif (!empty($write['target_or']) && (string) ($args[$write['target_or']] ?? '') !== '') {
			if ($class === 'Ticket' && $canCheck) {
				require_once DOL_DOCUMENT_ROOT.'/ticket/class/ticket.class.php';
				$ticket = new Ticket($this->db);
				if ($ticket->fetch(0, '', (string) $args[$write['target_or']]) <= 0 || !$this->userCanReach('Ticket', (int) $ticket->id)) {
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', $label, (string) $args[$write['target_or']]);
				}
			}
		} elseif (!empty($write['target_or'])) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteMissingField', $field);
		}

		foreach ((array) ($write['refuse_values'] ?? array()) as $name => $rule) {
			if (!array_key_exists($name, $args) || (string) $args[$name] === '') {
				continue;
			}
			if ($rule['values'] === null || in_array((int) $args[$name], (array) $rule['values'], true)) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteUseOtherTool', $name, (string) $args[$name], (string) $rule['tool']);
			}
		}

		if (!empty($write['contact']) && $canCheck) {
			$source = ((string) ($args['source'] ?? 'external') === 'internal') ? 'internal' : 'external';
			$args['source'] = $source;
			if (($args['contactid'] ?? '') === 'me' && $source === 'internal') {
				$args['contactid'] = (int) $this->user->id;
			}
			$cid = (int) ($args['contactid'] ?? 0);
			if ($cid > 0) {
				if ($source === 'internal') {
					$u = new User($this->db);
					if ($u->fetch($cid) <= 0 || (int) $u->status !== 1) {
						$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'user', (string) $cid);
					}
				} else {
					$contact = $this->fetchRecord('Contact', $cid);
					if (!$contact || !$this->userCanReach('Contact', $cid)) {
						$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'contact', (string) $cid);
					}
				}
			}
			// The role by its code, as the dictionary of contact types has it.
			$type = strtoupper(trim((string) ($args['type'] ?? '')));
			if ($type !== '') {
				$codes = array();
				$sql = "SELECT code FROM ".$this->db->prefix()."c_type_contact";
				$sql .= " WHERE element = '".$this->db->escape((string) $write['contact'])."' AND source = '".$this->db->escape($source)."' AND active = 1";
				$resql = $this->db->query($sql);
				while ($resql && ($o = $this->db->fetch_object($resql))) {
					$codes[] = (string) $o->code;
				}
				if (!in_array($type, $codes, true)) {
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteUnknownRole', (string) $args['type'], implode(', ', $codes));
				}
				$args['type'] = $type;
			}
		}

		// A write that unlinks a contact must name a link that exists, or the
		// confirmation approves a no-op (the REST method silently finds none).
		if (!empty($write['contact_link']) && $canCheck && isset($obj) && $obj instanceof CommonObject) {
			if (($args['contactid'] ?? '') === 'me') {
				$args['contactid'] = (int) $this->user->id;
			}
			$cid = (int) ($args['contactid'] ?? 0);
			$type = strtoupper(trim((string) ($args['type'] ?? '')));
			$args['type'] = $type;
			$linked = false;
			foreach (array('internal', 'external') as $linksource) {
				foreach ((array) $obj->liste_contact(-1, $linksource) as $linkedcontact) {
					if ((int) ($linkedcontact['id'] ?? 0) === $cid && (string) ($linkedcontact['code'] ?? '') === $type) {
						$linked = true;
						break 2;
					}
				}
			}
			if (!$linked) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteContactNotLinked', (string) $cid, $label, (string) $obj->ref, $type);
			}
		}

		return $args;
	}

	/**
	 * Prepare one supplier workflow action, including all pre-confirmation checks.
	 *
	 * @param array<string,mixed> $args User arguments.
	 * @param array<string,mixed> $write Method metadata.
	 * @return array<string,mixed> Arguments rebuilt for REST.
	 */
	private function normaliseSupplierOrderWorkflow(array $args, array $write)
	{
		global $langs;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

		$langs->loadLangs(array('main', 'other', 'orders'));
		$this->resetWriteState();
		$receive = $write['supplier_workflow'] === 'receiveOrder';
		if ($receive && !isModEnabled('stock')) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierReceiptStockRequired'));
		}
		$rights = array_merge(array($write['right'], $write['read_right']), $write['additional_rights']);
		foreach ($rights as $right) {
			if (!$this->user || !$this->user->hasRight($right[0], $right[1], $right[2] ?? '')) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('NotEnoughPermissions'));
			}
		}
		$allowed = $receive ? array('id', 'lineid', 'qty', 'warehouse', 'closeopenorder', 'comment', 'requestState') : array('id', 'date', 'method', 'comment', 'requestState');
		foreach ($args as $argumentName => $value) {
			if (!in_array($argumentName, $allowed, true) || (!is_string($value) && !is_int($value) && !is_float($value))) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', $argumentName));
			}
		}
		foreach ($write['required'] as $field) {
			if (!isset($args[$field]) || trim((string) $args[$field]) === '') {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteMissingField', $field));
			}
		}
		$id = $args['id'];
		if ((!is_string($id) && !is_int($id)) || (is_numeric($id) && (!ctype_digit((string) $id) || (int) $id <= 0)) || (isset($args['comment']) && !is_string($args['comment']))) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', 'id / comment'));
		}
		$this->writeTarget = $this->resolveWriteTarget($write, $id);
		$out = array('id' => $this->writeTarget ? (int) $this->writeTarget->id : $id, 'comment' => $args['comment'] ?? '');
		$error = $this->precheckTargetWrite($write, $out);
		if ($error !== '') {
			throw new InvalidArgumentException($error);
		}
		if (!$receive) {
			$date = $args['date'];
			$out['date'] = ctype_digit((string) $date) ? (int) $date : $this->writeDate('date', $date, 0);
			if (empty($out['date']) || $out['date'] <= 0) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', 'date'));
			}
			$matches = array();
			foreach ($this->supplierOrderInputMethods() as $method) {
				if ((string) $args['method'] === (string) $method['id'] || dol_strtolower((string) $args['method']) === dol_strtolower($method['code']) || dol_strtolower((string) $args['method']) === dol_strtolower($method['label'])) {
					$matches[] = $method;
				}
			}
			if (count($matches) !== 1) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', 'method'));
			}
			$out['method'] = $matches[0]['id'];
			$out['_method_label'] = $matches[0]['label'];

			return $out;
		}
		if (!ctype_digit((string) $args['lineid']) || (int) $args['lineid'] <= 0 || !is_numeric($args['qty']) || !is_finite((float) $args['qty']) || (float) $args['qty'] <= 0 || !in_array($args['closeopenorder'], array(0, 1, '0', '1'), true)) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', 'lineid / qty / closeopenorder'));
		}
		$line = null;
		foreach ($this->writeTarget->lines as $candidate) {
			if ((int) $candidate->id === (int) $args['lineid']) {
				$line = $candidate;
				break;
			}
		}
		if (!$line || empty($line->fk_product)) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierReceiptLine'));
		}
		$product = $this->fetchBusinessObject('Product', (int) $line->fk_product);
		if (!$product || !$this->canAccessWriteObject(array('product', '', ''), (int) $product->id) || !empty($product->status_batch) || ((int) $product->type !== 0 && (!getDolGlobalString('STOCK_SUPPORTS_SERVICES') || empty($product->stockable_product)))) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierReceiptProduct'));
		}
		$remaining = (float) $line->qty - $this->supplierOrderReceivedQuantity((int) $out['id'], (int) $line->id);
		if ((float) $args['qty'] > $remaining) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierReceiptRemaining', (string) $remaining));
		}
		$warehouse = $this->supplierOrderWarehouse($args['warehouse']);
		if (!$warehouse || (int) $warehouse->status !== 1 || !$this->canAccessWriteObject(array('stock', 'entrepot', ''), (int) $warehouse->id)) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierWorkflowArgument', 'warehouse'));
		}
		$cost = (float) $line->subprice;
		if (!getDolGlobalString('STOCK_EXCLUDE_DISCOUNT_FOR_PMP')) {
			$cost = (float) price2num($cost * (100 - (float) $line->remise_percent) / 100, 'MU');
		}
		$out['lines'] = array(array('id' => (int) $line->id, 'fk_product' => (int) $line->fk_product, 'qty' => (float) $args['qty'], 'warehouse' => (int) $warehouse->id, 'price' => $cost, 'comment' => $out['comment'], 'eatby' => 0, 'sellby' => 0, 'batch' => '', 'notrigger' => 0));
		$out['closeopenorder'] = (int) $args['closeopenorder'];
		$out['_line_label'] = $this->lineName($line);
		$out['_warehouse_label'] = $warehouse->ref;

		return $out;
	}

	/**
	 * Active ordering methods, matching the supplier order card dictionary.
	 *
	 * @return array<int,array{id:int,code:string,label:string}>
	 */
	protected function supplierOrderInputMethods()
	{
		global $langs;

		$langs->load('orders');

		$result = $this->db->query('SELECT rowid, code, libelle FROM '.$this->db->prefix().'c_input_method WHERE active = 1');
		$methods = array();
		while ($result && ($row = $this->db->fetch_object($result))) {
			$label = $langs->transnoentitiesnoconv($row->code);
			$methods[] = array('id' => (int) $row->rowid, 'code' => (string) $row->code, 'label' => $label === $row->code ? (string) $row->libelle : $label);
		}

		return $methods;
	}

	/**
	 * Count pending and accepted receipts of this particular order line.
	 *
	 * @param int $orderid Order ID, already checked for access.
	 * @param int $lineid Line belonging to that order.
	 * @return float
	 */
	protected function supplierOrderReceivedQuantity($orderid, $lineid)
	{
		global $langs;

		$result = $this->db->query('SELECT SUM(qty) AS qty FROM '.$this->db->prefix().'receptiondet_batch WHERE fk_element = '.((int) $orderid).' AND fk_elementdet = '.((int) $lineid).' AND status IN (0, 1)');
		$row = $result ? $this->db->fetch_object($result) : null;
		if (!$row) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AISupplierReceiptReadFailed'));
		}

		return (float) $row->qty;
	}

	/**
	 * Resolve an open warehouse by ID, reference or label in the current entities.
	 *
	 * @param mixed $value Warehouse selector.
	 * @return Entrepot|null
	 */
	protected function supplierOrderWarehouse($value)
	{
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
		$id = $this->resolveWarehouse($value);
		$warehouse = new Entrepot($this->db);

		return $id > 0 && $warehouse->fetch($id) > 0 ? $warehouse : null;
	}

	/**
	 * Arguments of a write on an existing record (update, validation, deletion,
	 * payment): the record found from what the user said, and only what the
	 * REST method may receive.
	 *
	 * @param  array<string,mixed> $args  Arguments, request_data already unwrapped.
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @return array<string,mixed>        Arguments for the REST method.
	 */
	private function normaliseTargetArgs(array $args, array $write)
	{
		global $langs;

		$kind = (string) $write['kind'];
		$field = (string) ($write['target'] ?? 'id');
		$given = $args[$field] ?? ($args['ref'] ?? '');
		if (($write['line_profile'] ?? '') === 'supplier_order' && ((!is_int($given) && !is_string($given)) || (is_numeric($given) && (!ctype_digit((string) $given) || (int) $given <= 0)))) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineArgument', 'id'));
		}
		$this->writeTarget = $this->resolveWriteTarget($write, $given);
		if (($write['line_profile'] ?? '') === 'supplier_order' && (!$this->writeTarget || !$this->canAccessWriteObject($write['access'], (int) $this->writeTarget->id))) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'supplier order', (string) $given));
		}
		$out = array($field => ($this->writeTarget ? (int) $this->writeTarget->id : $given));

		// Arguments read from the target record (the website of a page): a different value given is refused.
		$targetparent = (array) ($write['target_parent'] ?? array());
		foreach ($targetparent as $name => $property) {
			if (!$this->writeTarget) {
				continue;
			}
			$out[$name] = (int) $this->writeTarget->$property;
			if (isset($args[$name]) && $args[$name] !== '' && (int) $args[$name] !== $out[$name]) {
				$langs->load('other');
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', (string) ($write['label'] ?? $write['object']), (string) $given.' ('.$name.' '.$args[$name].')');
			}
		}

		if ($kind === 'update') {
			$aliases = array('nom' => 'name', 'company' => 'name', 'mail' => 'email', 'tel' => 'phone', 'telephone' => 'phone', 'mobile' => 'phone_mobile', 'job' => 'poste', 'libelle' => 'label', 'title' => 'label');
			$this->writeRefusedFields = array();
			foreach ($args as $name => $value) {
				if (in_array($name, array($field, 'ref', 'requestState'), true) || isset($targetparent[$name]) || substr((string) $name, 0, 1) === '_') {
					continue;
				}
				if (isset($aliases[$name]) && in_array($aliases[$name], $write['fields'], true) && !isset($args[$aliases[$name]])) {
					$name = $aliases[$name];
				}
				if (in_array($name, $write['fields'], true) && (!is_array($value) || !empty($write['list_fields'][$name]))) {
					$out[$name] = $value;
				} else {
					$this->writeRefusedFields[] = (string) $name;
				}
			}
			// The business classes want timestamps, a model writes dates as text ("move it to friday 10:00").
			foreach ((array) ($write['dates'] ?? array()) as $datefield) {
				if (isset($out[$datefield]) && $out[$datefield] !== 'now' && !is_numeric($out[$datefield])) {
					$out[$datefield] = $this->writeDate($datefield, $out[$datefield], 0);
					if ($out[$datefield] === null) {
						unset($out[$datefield]);
					}
				}
			}

			return $out;
		}

		if ($kind === 'action' && !empty($write['supplier_price'])) {
			return $this->normaliseSupplierPrice($args, $out);
		}

		if ($kind === 'action') {
			// A value the model may say in words (signed, refused): its code.
			foreach ((array) ($write['pass_words'] ?? array()) as $name => $words) {
				if (isset($args[$name]) && !is_array($args[$name]) && isset($words[dol_strtolower(trim((string) $args[$name]))])) {
					$args[$name] = $words[dol_strtolower(trim((string) $args[$name]))];
				}
			}
			// An action taking more than its record (who to assign it to, cancel).
			foreach ((array) ($write['pass'] ?? array()) as $name) {
				if (array_key_exists($name, $args) && !is_array($args[$name])) {
					$out[$name] = ($args[$name] === 'me' && $this->user instanceof User) ? (int) $this->user->id : $args[$name];
				}
			}
			if (!empty($write['stock']) && $this->writeTarget && $this->validationMovesStock($write, $this->writeTarget)) {
				$out['idwarehouse'] = $this->resolveWarehouse($args['warehouse'] ?? ($args['idwarehouse'] ?? ''));
			}

			return $out;
		}

		if ($kind === 'payment' && ($write['object'] ?? '') === 'ExpenseReport') {
			// The payment of an expense report: the REST method takes it as one body,
			// the amount under the rowid of the report, the date as a timestamp.
			$report = $this->writeTarget;
			$remain = ($report instanceof ExpenseReport) ? (float) price2num((float) $report->total_ttc - (float) $report->getSumPayments(), 'MT') : 0.0;
			$amount = (isset($args['amount']) && $args['amount'] !== '') ? (float) price2num($args['amount'], 'MT') : $remain;
			// How and from where are only asked for a report that can be paid (approved, 5):
			// another one is refused for that reason first.
			$payable = ($report instanceof ExpenseReport) && (int) $report->status === 5 && $remain > 0;
			$mode = $payable ? $this->resolvePaymentMode($args['payment_mode'] ?? ($args['fk_typepayment'] ?? '')) : 0;
			$account = ($payable && isModEnabled('bank')) ? $this->resolveBankAccount($args['bank_account'] ?? ($args['accountid'] ?? '')) : 0;
			if ($mode > 0 && $account > 0) {
				// Core refuses it once the payment is written: a cash account takes cash only.
				require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
				$bank = new Account($this->db);
				if ($bank->fetch($account) > 0 && (int) $bank->type === Account::TYPE_CASH && dol_getIdFromCode($this->db, (string) $mode, 'c_paiement', 'id', 'code', 1) !== 'LIQ') {
					$langs->load('errors');
					$this->writeProblems[] = $langs->transnoentitiesnoconv('ErrorCashAccountAcceptsOnlyCashMoney');
				}
			}
			$date = trim((string) ($args['date'] ?? ($args['datep'] ?? '')));
			$stamp = ($date !== '') ? $this->writeDate('date', $date, 0) : null;
			if ($stamp === null) {
				$stamp = dol_now();	// today when none was given; an unreadable one is already refused
			}
			$out['paymentid'] = $mode;
			$out['accountid'] = $account;
			$out['datepaye'] = dol_print_date($stamp, 'dayrfc');
			$out['_amount'] = $amount;
			$out['_remain'] = $remain;
			$out['_body'] = array(
				'fk_typepayment' => $mode,
				'datep' => $stamp,
				'amounts' => array((string) $out[$field] => (string) $amount),
				'accountid' => $account,
				'num_payment' => (string) ($args['num_payment'] ?? ''),
				'note_public' => (string) ($args['comment'] ?? ($args['note_public'] ?? ''))
			);

			return $out;
		}

		if ($kind === 'payment') {
			$invoice = $this->writeTarget;
			$remain = ($invoice instanceof Facture) ? (float) $invoice->getRemainToPay() : 0.0;
			$amount = (isset($args['amount']) && $args['amount'] !== '') ? (float) price2num($args['amount'], 'MT') : $remain;
			$mode = $this->resolvePaymentMode($args['payment_mode'] ?? ($args['paymentid'] ?? ''));
			$account = isModEnabled('bank') ? $this->resolveBankAccount($args['bank_account'] ?? ($args['accountid'] ?? '')) : 0;
			$date = trim((string) ($args['date'] ?? ($args['datepaye'] ?? '')));
			$out['arrayofamounts'] = array((string) $out[$field] => array('amount' => (string) $amount, 'multicurrency_amount' => ''));
			$out['datepaye'] = ($date !== '' && dol_stringtotime($date) > 0) ? $date : dol_print_date(dol_now(), 'dayrfc');
			$out['paymentid'] = $mode;
			$out['accountid'] = $account;
			$out['num_payment'] = (string) ($args['num_payment'] ?? '');
			$out['comment'] = (string) ($args['comment'] ?? '');
			$out['chqemetteur'] = (string) ($args['issuer'] ?? ($args['chqemetteur'] ?? ''));
			$out['chqbank'] = (string) ($args['issuer_bank'] ?? ($args['chqbank'] ?? ''));
			$out['_amount'] = $amount;
			$out['_remain'] = $remain;
			if ($mode > 0 && dol_getIdFromCode($this->db, (string) $mode, 'c_paiement', 'id', 'code', 1) === 'CHQ' && $out['chqemetteur'] === '') {
				$langs->load('other');
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteChequeIssuer');
			}

			return $out;
		}

		if ($kind === 'line') {
			$out = $this->normaliseLineArgs($args, $write, $out);
			if (($write['line_profile'] ?? '') === 'supplier_order') {
				$error = $this->precheckTargetWrite($write, $out);
				if ($error !== '') {
					throw new InvalidArgumentException($error);
				}
			}
			return $out;
		}

		return $out;	// delete: the record alone
	}

	/**
	 * Validate a supplier order line deletion before preview and execution.
	 *
	 * @param array<string,mixed> $args Arguments as received.
	 * @param array<string,mixed> $write Method metadata.
	 * @return array<string,mixed> REST arguments.
	 */
	private function normaliseSupplierOrderLineDeletion(array $args, array $write)
	{
		global $langs;

		$langs->load('other');
		$this->resetWriteState();
		foreach (array($write['right'], $write['read_right']) as $right) {
			if (!$this->user || !$this->user->hasRight($right[0], $right[1], $right[2])) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('NotEnoughPermissions'));
			}
		}
		$ids = array('lineid', 'line_id', 'rowid');
		$selectors = array('line', 'position', 'product_ref', 'product');
		foreach ($args as $name => $value) {
			if ($name === 'requestState') {
				continue;
			}
			if (!in_array($name, array_merge(array('id', 'ref'), $ids, $selectors), true)
				|| (!is_string($value) && !is_int($value))
				|| trim((string) $value) === ''
				|| ((in_array($name, $ids, true) || (is_numeric($value) && $name !== 'ref')) && (!ctype_digit((string) $value) || (int) $value <= 0))) {
				throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineDeletionArgument', $name));
			}
		}
		if (count(array_intersect(array_keys($args), array('id', 'ref'))) !== 1) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineDeletionArgument', 'id / ref'));
		}
		// Do not silently prefer one line selector over another for a deletion.
		if (count(array_intersect(array_keys($args), array_merge($ids, $selectors))) !== 1) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineDeletionArgument', 'line / lineid'));
		}
		$given = $args['id'] ?? ($args['ref'] ?? '');
		$this->writeTarget = $this->resolveWriteTarget($write, $given);
		if (!$this->writeTarget || !$this->canAccessWriteObject($write['access'], (int) $this->writeTarget->id)) {
			throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'supplier order', (string) $given));
		}
		$out = $this->normaliseLineArgs($args, $write, array('id' => (int) $this->writeTarget->id));
		$error = $this->precheckTargetWrite($write, $out);
		if ($error !== '') {
			throw new InvalidArgumentException($error);
		}

		return $out;
	}

	/**
	 * Arguments of a line write on a draft: the line found from what the user
	 * said, and the full body the REST method needs, its unchanged values kept.
	 *
	 * @param  array<string,mixed> $args  Arguments as received.
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  array<string,mixed> $out   Arguments already resolved (the document id).
	 * @return array<string,mixed>        Arguments for the REST method.
	 */
	private function normaliseLineArgs(array $args, array $write, array $out)
	{
		global $langs;

		$action = (string) $write['line_action'];
		$profile = (string) $write['line_profile'];
		$doc = $this->writeTarget;
		if ($profile === 'logistic' && $doc) {
			// A reception line is loaded without the ref of its product: name it, so the
			// line can be found by its product and the confirmation says which one it is.
			foreach ((array) $doc->lines as $l) {
				if (empty($l->product_ref) && !empty($l->fk_product)) {
					$prod = $this->fetchBusinessObject('Product', (int) $l->fk_product);
					if ($prod instanceof Product) {
						$l->product_ref = $prod->ref;
						$l->product_label = $prod->label;
					}
				}
			}
		}
		$aliases = array('quantity' => 'qty', 'unit_price' => 'subprice', 'price' => 'subprice', 'pu_ht' => 'subprice', 'description' => 'desc', 'label' => 'desc', 'vat_rate' => 'tva_tx', 'discount' => 'remise_percent', 'fk_unit' => 'unit', 'line_id' => 'lineid', 'rowid' => 'lineid', 'position' => 'line', 'product_ref' => 'line', 'product' => 'line', 'warehouse_id' => 'warehouse', 'fk_entrepot' => 'warehouse', 'entrepot' => 'warehouse');
		if ($profile === 'expense') {
			// An expense is said differently: an amount including tax, a comment, a kind of expense.
			$aliases = array('quantity' => 'qty', 'amount' => 'value_unit', 'total' => 'value_unit', 'total_ttc' => 'value_unit', 'price' => 'value_unit', 'unit_price' => 'value_unit', 'subprice' => 'value_unit', 'description' => 'comments', 'desc' => 'comments', 'label' => 'comments', 'comment' => 'comments', 'vat_rate' => 'vatrate', 'tva_tx' => 'vatrate', 'vat' => 'vatrate', 'fee_type' => 'type', 'type_fees_code' => 'type', 'fk_c_type_fees' => 'type', 'category' => 'type', 'fk_project' => 'project', 'line_id' => 'lineid', 'rowid' => 'lineid', 'position' => 'line');
		}
		$changes = array();
		foreach ($args as $name => $value) {
			if (in_array($name, array('id', 'ref', 'requestState'), true) || substr((string) $name, 0, 1) === '_') {
				continue;
			}
			$name = (isset($aliases[$name]) && !isset($args[$aliases[$name]])) ? $aliases[$name] : $name;
			if ($profile === 'supplier_order') {
				$numeric = in_array($name, array('qty', 'subprice', 'remise_percent', 'tva_tx'), true);
				if (($numeric && (!is_numeric($value) || !is_finite((float) $value)))
					|| ($name === 'desc' && !is_string($value))
					|| (in_array($name, array('line', 'lineid', 'unit'), true) && (!is_string($value) && !is_int($value)))
					|| ($name === 'lineid' && (!ctype_digit((string) $value) || (int) $value <= 0))
					|| ($name === 'line' && is_numeric($value) && (!ctype_digit((string) $value) || (int) $value <= 0))) {
					throw new InvalidArgumentException($langs->transnoentitiesnoconv('AIWriteInvalidLineArgument', $name));
				}
			}
			if (in_array($name, array('line', 'lineid'), true) && $action !== 'add') {
				continue;
			}
			if (in_array($name, (array) $write['fields'], true) && !is_array($value)) {
				$changes[$name] = $value;
			} elseif ($name !== 'request_data') {
				$this->writeRefusedFields[] = (string) $name;
			}
		}

		$langs->load('other');
		$line = null;
		$position = 0;
		if ($action !== 'add' && $doc && (int) $doc->status === 0) {
			$wanted = $args['lineid'] ?? ($args['line_id'] ?? ($args['rowid'] ?? ''));
			$byid = ((string) $wanted !== '');
			if (!$byid) {
				$wanted = $args['line'] ?? ($args['position'] ?? ($args['product_ref'] ?? ($args['product'] ?? '')));
			}
			$w = dol_strtolower(trim((string) $wanted));
			$found = array();
			$exact = array();
			foreach (array_values((array) $doc->lines) as $i => $l) {
				if ($byid || is_numeric($wanted)) {
					// By rowid, or by its position on the document (1 = first).
					if ($byid ? ((int) ($l->id ?? $l->rowid) === (int) $wanted) : ((int) $wanted === $i + 1)) {
						$found[$i + 1] = $l;
					}
					continue;
				}
				// By product: its ref exactly, else words of its label or text.
				$ref = dol_strtolower((string) ($l->product_ref ?? ($l->ref ?? '')));
				$words = dol_strtolower($this->lineName($l).' '.dol_string_nohtmltag((string) ($l->desc ?? ($l->description ?? ''))));
				if ($w !== '' && $ref === $w) {
					$exact[$i + 1] = $l;
				} elseif ($w !== '' && strpos($words, $w) !== false) {
					$found[$i + 1] = $l;
				}
			}
			if ($exact) {
				$found = $exact;
			}
			if ((string) $wanted === '') {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteLineNotGiven', $this->linesSummary($doc));
			} elseif (count($found) === 1) {
				$position = (int) key($found);
				$line = reset($found);
			} else {
				$this->writeProblems[] = $langs->transnoentitiesnoconv(count($found) ? 'AIWriteLineSeveral' : 'AIWriteLineNotFound', (string) $wanted, $this->linesSummary($doc));
			}
		}

		// Values as the line stores them: hours in seconds, dates as timestamps, a unit by its rowid.
		if (isset($changes['unit'])) {
			$unit = $this->unitIdFromName((string) $changes['unit']);
			if ($unit <= 0) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteUnknownUnit', (string) $changes['unit']);
			}
			$changes['unit'] = $unit;
		}
		foreach (array('qty', 'subprice', 'remise_percent', 'tva_tx') as $num) {
			if (isset($changes[$num])) {
				$changes[$num] = (float) price2num($changes[$num]);
			}
		}
		if (isset($changes['duration'])) {
			$changes['duration'] = (int) round((float) price2num($changes['duration']) * 3600);
		}
		if (isset($changes['date']) && !is_numeric($changes['date'])) {
			$changes['date'] = $this->writeDate('date', $changes['date'], 0);
			if ($changes['date'] === null) {
				unset($changes['date']);
			}
		}
		if ($profile === 'expense') {
			foreach (array('value_unit', 'vatrate') as $num) {
				if (isset($changes[$num])) {
					// A rate may come as it is printed: "5,5 %".
					$changes[$num] = (float) price2num(is_string($changes[$num]) ? trim(str_replace('%', '', $changes[$num])) : $changes[$num]);
				}
			}
			if (isset($changes['vatrate']) && !$this->isExpenseVatRate($changes['vatrate'])) {
				// As on the card, which only offers the rates of the dictionary: a restaurant bill
				// with several rates is several lines, never one line at a rate made up for it.
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteExpenseVatRateUnknown', (string) $changes['vatrate'], implode(', ', array_map('strval', $this->expenseVatRates())));
			}
			if (isset($changes['type'])) {
				$changes['type'] = $this->resolveExpenseType($changes['type']);
			}
			if (isset($changes['project']) && (string) $changes['project'] !== '') {
				$project = $this->resolveWriteTarget(array('object' => 'Project', 'lookup' => 'ref'), $changes['project']);
				if ($project instanceof Project && $this->userCanReach('Project', (int) $project->id)) {
					$changes['project'] = (int) $project->id;
				} else {
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteProjectNotFound', (string) $changes['project']);
					unset($changes['project']);
				}
			}
		}
		$this->writeLine = array('line' => $line, 'position' => $position, 'changes' => $changes);

		if ($action === 'delete') {
			$out['lineid'] = $line ? (int) ($line->id ?? $line->rowid) : 0;
			return $out;
		}
		if ($profile === 'expense') {
			// The REST methods read every field of the line: what the user did not
			// change is sent back as the line has it, a VAT code with its rate.
			$typeid = (int) ($changes['type'] ?? ($line ? $line->fk_c_type_fees : 0));
			$types = $this->expenseTypes();
			$vatrate = $changes['vatrate'] ?? ($line ? (float) $line->vatrate : 0);
			if (!array_key_exists('vatrate', $changes) && $line && !empty($line->vat_src_code)) {
				$vatrate = $vatrate.' ('.$line->vat_src_code.')';
			}
			$out['_body'] = array(
				'date' => $changes['date'] ?? ($line ? (int) $line->dates : null),
				'fk_c_type_fees' => $typeid,
				'qty' => $changes['qty'] ?? ($line ? (float) $line->qty : 1),
				'value_unit' => $changes['value_unit'] ?? ($line ? (float) $line->value_unit : null),
				'vatrate' => $vatrate,
				'comments' => (string) ($changes['comments'] ?? ($line ? $line->comments : '')),
				'fk_project' => (int) ($changes['project'] ?? ($line ? $line->fk_project : 0)),
				'fk_c_exp_tax_cat' => (int) ($line ? $line->fk_c_exp_tax_cat : 0),
				'type' => (int) ($types[$typeid]['type'] ?? 0),
				'fk_ecm_files' => (int) ($line ? $line->fk_ecm_files : 0)
			);
			if ($action !== 'add') {
				$out['lineid'] = $line ? (int) $line->id : 0;
			}
			return $out;
		}
		if ($profile === 'intervention') {
			$body = array();
			foreach (array('desc' => 'description', 'date' => 'date', 'duration' => 'duration') as $from => $to) {
				if (array_key_exists($from, $changes)) {
					$body[$to] = $changes[$from];
				}
			}
			if ($action === 'add') {
				$body += array('date' => dol_now(), 'duration' => 0);
			} else {
				$out['lineid'] = $line ? (int) ($line->id ?? $line->rowid) : 0;
			}
			$out['_body'] = $body;
			return $out;
		}
		if ($profile === 'logistic') {
			// Reception and shipment lines: the REST putLine() takes the quantity and the
			// warehouse as positional parameters; what is not given stays as it is.
			$out['lineid'] = $line ? (int) ($line->id ?? $line->rowid) : 0;
			$out['qty'] = array_key_exists('qty', $changes) ? (float) $changes['qty'] : (float) ($line->qty ?? ($line->qty_shipped ?? 0));
			$warehouse = (int) ($line->fk_entrepot ?? ($line->entrepot_id ?? 0));
			if (array_key_exists('warehouse', $changes)) {
				$warehouse = $this->resolveWarehouse($changes['warehouse']);
				$changes['warehouse'] = $warehouse;	// the preview names it from its rowid
				$this->writeLine['changes'] = $changes;
			}
			$out['warehouse_id'] = $warehouse;
			return $out;
		}

		// Supplier orders already implement partial updates in REST. Sending old
		// prices or tax fields would override its TTC, currency and VAT preservation.
		if ($profile === 'supplier_order') {
			$out['lineid'] = $line ? (int) $line->id : 0;
			$body = $changes;
			if (array_key_exists('unit', $body)) {
				$body['fk_unit'] = $body['unit'];
				unset($body['unit']);
			}
			$out['_body'] = $body;
			return $out;
		}

		// Every value the REST updateline() reads, from the line itself, so only what
		// the user changed is changed (most REST putLine() pass absent fields as null).
		$out['lineid'] = $line ? (int) ($line->id ?? $line->rowid) : 0;
		$body = array();
		if ($line) {
			$keep = array('desc', 'label', 'subprice', 'qty', 'remise_percent', 'tva_tx', 'localtax1_tx', 'localtax2_tx', 'info_bits', 'date_start', 'date_end', 'product_type', 'fk_parent_line', 'fk_fournprice', 'pa_ht', 'special_code', 'fk_unit', 'ref_ext', 'rang', 'situation_percent', 'fk_product', 'ref_supplier', 'date_start_real', 'date_end_real');
			foreach ($keep as $field) {
				$body[$field] = $line->$field ?? null;
			}
			if ($profile === 'supplier') {
				$body['subprice'] = $line->pu_ht ?? ($line->subprice ?? null);
				$body['desc'] = $line->description ?? ($line->desc ?? null);
			} elseif ($profile === 'contract') {
				$body['desc'] = $line->description ?? ($line->desc ?? null);
				$body['fk_fourn_price'] = $line->fk_fournprice ?? null;
			}
			$body['array_options'] = is_array($line->array_options ?? null) ? $line->array_options : array();
			// A VAT code stays with its rate, else updateline() drops it.
			if (!array_key_exists('tva_tx', $changes) && !empty($line->vat_src_code) && strpos((string) $body['tva_tx'], '(') === false) {
				$body['tva_tx'] = $body['tva_tx'].' ('.$line->vat_src_code.')';
			}
		}
		foreach (array('qty', 'subprice', 'remise_percent', 'tva_tx', 'desc') as $field) {
			if (array_key_exists($field, $changes)) {
				$body[$field] = $changes[$field];
			}
		}
		if (array_key_exists('unit', $changes)) {
			$body['fk_unit'] = $changes['unit'];
		}
		$body['price_base_type'] = 'HT';
		$body['multicurrency_subprice'] = 0;	// recomputed from the unit price
		if ($profile === 'supplier') {
			$body['pu_ht'] = $body['subprice'] ?? null;
			$body['description'] = $body['desc'] ?? null;
			unset($body['subprice'], $body['desc']);
		}
		$out['_body'] = $body;

		return $out;
	}

	/**
	 * Employee of a new expense report, and the words naming it in the confirmation.
	 *
	 * The report is for the acting user unless another employee is named, by rowid
	 * or login. The REST create only accepts oneself or a user of one's hierarchy:
	 * anyone else is refused here, before the user is asked to approve.
	 *
	 * @param  array<string,mixed> $args  Arguments, dates already read.
	 * @param  string              $field Field carrying the employee.
	 * @return array<string,mixed>        Arguments with the employee rowid, the default approver and the '_' words of the sentence.
	 */
	private function normaliseExpenseReportEmployee(array $args, $field)
	{
		global $langs;

		$langs->load('other');
		$me = ($this->user instanceof User) ? (int) $this->user->id : 0;
		$given = $args[$field] ?? ($args['user'] ?? ($args['employee'] ?? ''));
		unset($args['user'], $args['employee']);
		$employee = null;
		if ($given === '' || $given === 'me' || (is_numeric($given) && (int) $given === $me)) {
			$employee = ($me > 0) ? $this->user : null;
		} elseif ($this->db) {
			$employee = new User($this->db);
			$found = is_numeric($given) ? $employee->fetch((int) $given) : $employee->fetch(0, (string) $given);
			if ($found <= 0 || (int) $employee->status !== 1) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'user', (string) $given);
				$employee = null;
			}
		}
		if ($employee instanceof User) {
			$args[$field] = (int) $employee->id;
			if ((int) $employee->id !== $me
				&& !(getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $this->user->hasRight('expensereport', 'writeall_advance'))
				&& !in_array((int) $employee->id, $this->user->getAllChildIds(1))) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteExpenseReportNotYourTeam', $employee->getFullName($langs));
			}
			// The approver the card proposes: the one set on the employee, else his manager.
			if (empty($args['fk_user_validator'])) {
				$approver = !empty($employee->fk_user_expense_validator) ? (int) $employee->fk_user_expense_validator : (int) $employee->fk_user;
				if ($approver > 0) {
					$args['fk_user_validator'] = $approver;
				}
			}
			$args['_employee'] = $employee->getFullName($langs);
		}
		$from = is_numeric($args['date_debut'] ?? '') ? dol_print_date((int) $args['date_debut'], 'day') : '';
		$to = is_numeric($args['date_fin'] ?? '') ? dol_print_date((int) $args['date_fin'], 'day') : '';
		$args['_period'] = $from.' - '.$to;
		if ($from !== '' && $to !== '' && (int) $args['date_fin'] < (int) $args['date_debut']) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteExpenseReportPeriod');
		}

		return $args;
	}

	/**
	 * Expense types of the dictionary, as the user reads them.
	 *
	 * @return array<int,array{code:string,label:string,type:int}> Rowid => code, label, nature (0 product, 1 service).
	 */
	private function expenseTypes()
	{
		global $langs;

		if ($this->expenseTypes === null) {
			$this->expenseTypes = array();
			if ($this->db) {
				$langs->load('trips');
				$resql = $this->db->query("SELECT id, code, label, type FROM ".$this->db->prefix()."c_type_fees WHERE active = 1 ORDER BY code");
				while ($resql && ($obj = $this->db->fetch_object($resql))) {
					// Translated by its code, as the card shows it, else its own label.
					$label = $langs->transnoentitiesnoconv((string) $obj->code);
					if ($label === (string) $obj->code) {
						$label = $langs->transnoentitiesnoconv((string) $obj->label);
					}
					$this->expenseTypes[(int) $obj->id] = array('code' => (string) $obj->code, 'label' => $label, 'type' => (int) $obj->type);
				}
			}
		}

		return $this->expenseTypes;
	}

	/**
	 * VAT rates an expense line may carry: those of the VAT dictionary for the
	 * country of the company, as the expense report card offers them, and 0.
	 *
	 * @return float[] Rates in percent, ascending.
	 */
	private function expenseVatRates()
	{
		global $mysoc;

		if ($this->expenseVatRates === null) {
			$rates = array('0' => 0.0);
			if ($this->db && is_object($mysoc) && !empty($mysoc->country_code)) {
				require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
				$form = new Form($this->db);
				$form->load_cache_vatrates("'".$this->db->escape($mysoc->country_code)."'");
				foreach ($form->cache_vatrates as $rate) {
					$rates[(string) (float) $rate['txtva']] = (float) $rate['txtva'];
				}
			}
			sort($rates);
			$this->expenseVatRates = $rates;
		}

		return $this->expenseVatRates;
	}

	/**
	 * Whether a VAT rate is one an expense line may carry.
	 *
	 * @param  float $rate Rate in percent.
	 * @return bool
	 */
	private function isExpenseVatRate($rate)
	{
		foreach ($this->expenseVatRates() as $known) {
			if (abs($known - (float) $rate) < 0.0001) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Label of an expense type.
	 *
	 * @param  int    $id Rowid of the type, 0 for none.
	 * @return string
	 */
	private function expenseTypeLabel($id)
	{
		$types = $this->expenseTypes();

		return isset($types[(int) $id]) ? $types[(int) $id]['label'] : '';
	}

	/**
	 * Expense type from the words of the user: its rowid, its code, or its name.
	 *
	 * @param  mixed $value What was said.
	 * @return int          Rowid, 0 when none or several fit (the reason is in writeProblems).
	 */
	private function resolveExpenseType($value)
	{
		$list = array();
		$names = array();
		foreach ($this->expenseTypes() as $id => $t) {
			$list[$id] = array($t['code'], $t['label']);
			$names[] = $t['label'].' ('.$t['code'].')';
		}

		return $this->pickOne($list, $value, $names, 'AIWriteWhichExpenseType', 'AIWriteExpenseTypeNotFound', 'AIWriteNoExpenseType', false);
	}

	/**
	 * Lines of a document, as a numbered list for a message: position, product, quantity.
	 *
	 * @param  CommonObject $doc Document with its lines.
	 * @return string
	 */
	private function linesSummary($doc)
	{
		$list = array();
		foreach (array_values((array) $doc->lines) as $i => $l) {
			if ($i >= 15) {
				$list[] = '...';
				break;
			}
			$list[] = ($i + 1).': '.dol_trunc($this->lineName($l), 40).(isset($l->qty) ? ' x '.((float) $l->qty) : '');
		}

		return $list ? implode('; ', $list) : '-';
	}

	/**
	 * A line as the user knows it: product ref and label, else its text.
	 *
	 * @param  object $l Line.
	 * @return string
	 */
	private function lineName($l)
	{
		if (isset($l->fk_c_type_fees)) {
			// An expense: its kind, then what the employee wrote about it.
			return trim($this->expenseTypeLabel((int) $l->fk_c_type_fees).' '.dol_string_nohtmltag((string) ($l->comments ?? '')));
		}
		$ref = (string) ($l->product_ref ?? ($l->ref ?? ''));
		$label = (string) ($l->product_label ?? '');
		$text = trim(dol_string_nohtmltag((string) ($l->desc ?? ($l->description ?? ''))));

		return $ref !== '' ? $ref.($label !== '' ? ' - '.$label : '') : $text;
	}

	/**
	 * Whether validating this document moves stock, so a warehouse is needed.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  CommonObject        $obj   Document to validate.
	 * @return bool
	 */
	private function validationMovesStock(array $write, $obj)
	{
		if (!isModEnabled('stock') || !getDolGlobalString((string) $write['stock'])) {
			return false;
		}
		foreach ((array) $obj->lines as $line) {
			if (!empty($line->fk_product) && (int) $line->product_type === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A third party to create, as the card would save it: the country by its
	 * rowid (the one of the company when none is said), a code numbered by
	 * Dolibarr, and never a second record under a name that exists already.
	 *
	 * @param  array<string,mixed> $args Arguments as received.
	 * @return array<string,mixed>       Arguments for the REST create.
	 */
	private function normaliseThirdpartyCreate(array $args)
	{
		global $langs, $mysoc;

		$langs->loadLangs(array('other', 'dict'));
		$aliases = array('alias' => 'name_alias', 'trade_name' => 'name_alias', 'postcode' => 'zip', 'postal_code' => 'zip', 'zipcode' => 'zip', 'cp' => 'zip', 'city' => 'town', 'ville' => 'town', 'country_code' => 'country', 'country_id' => 'country', 'pays' => 'country', 'website' => 'url', 'vat_number' => 'tva_intra', 'vat' => 'tva_intra', 'tva' => 'tva_intra', 'siren' => 'idprof1', 'siret' => 'idprof2', 'supplier_code' => 'code_fournisseur', 'customer_code' => 'code_client');
		foreach ($aliases as $from => $to) {
			if (isset($args[$from]) && !isset($args[$to]) && !is_array($args[$from])) {
				$args[$to] = $args[$from];
			}
			unset($args[$from]);
		}

		// The same company twice is the usual accident of a creation asked from a document.
		$name = trim((string) ($args['name'] ?? ''));
		if ($name !== '' && $this->db) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."societe";
			$sql .= " WHERE entity IN (".getEntity('societe').") AND nom = '".$this->db->escape($name)."'";
			$sql .= " LIMIT 1";
			$resql = $this->db->query($sql);
			$obj = $resql ? $this->db->fetch_object($resql) : null;
			if ($obj) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteThirdpartyExists', $name, $this->userCanReach('Societe', (int) $obj->rowid) ? ' (id '.((int) $obj->rowid).')' : '');
			}
		}

		$given = $args['country'] ?? '';
		if (is_scalar($given) && trim((string) $given) !== '') {
			$country = $this->resolveCountry((string) $given);
			if ($country !== null) {
				$args['country'] = $country['id'];
				$args['_label_country'] = $country['label'];
			} else {
				unset($args['country']);
			}
		} elseif (is_object($mysoc) && (int) $mysoc->country_id > 0) {
			// As the creation form does: the country of the company unless another is said.
			$args['country'] = (int) $mysoc->country_id;
			$args['_label_country'] = $langs->transnoentitiesnoconv('Country'.$mysoc->country_code).' ('.$mysoc->country_code.')';
		} else {
			unset($args['country']);
		}

		// A code left empty is refused by most numbering rules: Dolibarr gives the next one.
		if (!empty($args['client']) && trim((string) ($args['code_client'] ?? '')) === '') {
			$args['code_client'] = 'auto';
		}
		if (!empty($args['fournisseur']) && trim((string) ($args['code_fournisseur'] ?? '')) === '') {
			$args['code_fournisseur'] = 'auto';
		}

		// The codes, checked as the creation will check them. A numbering rule that leaves the code free
		// does not number it: when the code is mandatory, core refuses the creation once the user has
		// approved, with nothing that says why. Asked for now instead.
		if ($this->db && (!empty($args['client']) || !empty($args['fournisseur']))) {
			require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$probe = new Societe($this->db);
			$probe->name = $name;
			$probe->client = (int) ($args['client'] ?? 0);
			$probe->fournisseur = empty($args['fournisseur']) ? 0 : 1;
			$probe->country_id = (int) ($args['country'] ?? 0);
			if ($probe->client) {
				$probe->code_client = is_scalar($args['code_client']) ? trim((string) $args['code_client']) : '';
				$numbered = in_array($probe->code_client, array('auto', '-1'), true);
				if ($numbered) {
					$probe->get_codeclient($probe, 0);
				}
				$this->thirdpartyCodeProblem($probe->check_codeclient(), $numbered, (string) $probe->code_client, 'code_client', 'CustomerCode', array(-1 => 'ErrorBadCustomerCodeSyntax', -3 => 'ErrorCustomerCodeAlreadyUsed', -4 => 'ErrorPrefixRequired'));
			}
			if ($probe->fournisseur) {
				$probe->code_fournisseur = is_scalar($args['code_fournisseur']) ? trim((string) $args['code_fournisseur']) : '';
				$numbered = in_array($probe->code_fournisseur, array('auto', '-1'), true);
				if ($numbered) {
					$probe->get_codefournisseur($probe, 1);
				}
				$this->thirdpartyCodeProblem($probe->check_codefournisseur(), $numbered, (string) $probe->code_fournisseur, 'code_fournisseur', 'SupplierCode', array(-1 => 'ErrorBadSupplierCodeSyntax', -3 => 'ErrorSupplierCodeAlreadyUsed', -4 => 'ErrorPrefixRequired'));
			}
		}

		return $args;
	}

	/**
	 * Say why the code of a third party to create would be refused, from the answer of the numbering rule.
	 *
	 * @param  int               $rescode  Answer of Societe::check_codeclient() or check_codefournisseur() (0 or -5 = accepted).
	 * @param  bool              $numbered True when the code was left to Dolibarr.
	 * @param  string            $code     Code checked.
	 * @param  string            $field    Argument that carries the code.
	 * @param  string            $labelkey Translation key of the name of the code.
	 * @param  array<int,string> $errors   Translation key of the reason, by answer.
	 * @return void
	 */
	private function thirdpartyCodeProblem($rescode, $numbered, $code, $field, $labelkey, array $errors)
	{
		global $langs;

		if ($rescode == 0 || $rescode == -5) {
			return;
		}
		$langs->loadLangs(array('other', 'errors', 'companies'));
		$label = dol_strtolower($langs->transnoentitiesnoconv($labelkey));
		if ($rescode == -2 || ($numbered && $code === '')) {
			// A mandatory code that the numbering rule does not give.
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteThirdpartyCodeRequired', $label, $field);
		} else {
			$reason = isset($errors[$rescode]) ? $langs->transnoentitiesnoconv($errors[$rescode]) : $langs->transnoentitiesnoconv('Error').' '.$rescode;
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteThirdpartyCodeRefused', $label, $code, $reason);
		}
	}

	/**
	 * Country from the words of the user: its rowid, its ISO code or its name.
	 *
	 * @param  string $value What was said.
	 * @return array{id:int,label:string}|null Country, null when none fits (the reason is in writeProblems).
	 */
	private function resolveCountry($value)
	{
		global $langs;

		$langs->loadLangs(array('dict', 'other'));
		$value = trim($value);
		$want = dol_strtolower($value);
		$found = array();
		$resql = $this->db ? $this->db->query("SELECT rowid, code, code_iso, label FROM ".$this->db->prefix()."c_country WHERE active = 1") : false;
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$code = (string) $obj->code;
			$translated = $langs->transnoentitiesnoconv('Country'.$code);
			if (in_array($want, array((string) $obj->rowid, dol_strtolower($code), dol_strtolower((string) $obj->code_iso), dol_strtolower((string) $obj->label), dol_strtolower($translated)), true)) {
				$found[(int) $obj->rowid] = (($translated !== 'Country'.$code) ? $translated : (string) $obj->label).' ('.$code.')';
			}
		}
		if (count($found) === 1) {
			return array('id' => (int) key($found), 'label' => (string) reset($found));
		}
		$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteCountryNotFound', $value);

		return null;
	}

	/**
	 * A product to create, as the card would save it: numbers as numbers, the
	 * unit and the default warehouse by their rowid, and never a reference or a
	 * barcode another product already has.
	 *
	 * @param  array<string,mixed> $args Arguments as received.
	 * @return array<string,mixed>       Arguments for the REST create.
	 */
	private function normaliseProductCreate(array $args)
	{
		global $langs;

		$langs->load('other');
		$aliases = array('reference' => 'ref', 'desc' => 'description', 'ean' => 'barcode', 'ean13' => 'barcode', 'gtin' => 'barcode', 'upc' => 'barcode', 'code_barre' => 'barcode', 'vat_rate' => 'tva_tx', 'vat' => 'tva_tx', 'selling_price' => 'price', 'price_ht' => 'price', 'tosell' => 'status', 'on_sale' => 'status', 'tobuy' => 'status_buy', 'on_purchase' => 'status_buy', 'tobatch' => 'status_batch', 'batch' => 'status_batch', 'lot' => 'status_batch', 'fk_unit' => 'unit', 'warehouse' => 'default_warehouse', 'fk_default_warehouse' => 'default_warehouse');
		foreach ($aliases as $from => $to) {
			if (isset($args[$from]) && !isset($args[$to]) && !is_array($args[$from])) {
				$args[$to] = $args[$from];
			}
			unset($args[$from]);
		}
		foreach (array('price', 'weight', 'tva_tx') as $num) {
			// A VAT rate given with its code ("20 (XYZ)") is left as it is.
			$raw = $args[$num] ?? '';
			if (is_scalar($raw) && (string) $raw !== '' && strpos((string) $raw, '(') === false) {
				$args[$num] = (float) price2num(trim(str_replace('%', '', (string) $raw)));
			}
		}
		foreach (array('status', 'status_buy') as $flag) {
			if (isset($args[$flag]) && is_scalar($args[$flag]) && (string) $args[$flag] !== '') {
				$args[$flag] = empty($args[$flag]) ? 0 : 1;
			}
		}

		// A reference or a barcode another product has: core would refuse it once the
		// user has approved. Said now, with the product, which is often the one wanted.
		foreach (array('ref' => 'AIWriteProductRefExists', 'barcode' => 'AIWriteBarcodeExists') as $field => $key) {
			$value = trim((string) (is_scalar($args[$field] ?? '') ? ($args[$field] ?? '') : ''));
			if ($value === '' || !$this->db) {
				continue;
			}
			$sql = "SELECT rowid, ref, label FROM ".$this->db->prefix()."product";
			$sql .= " WHERE entity IN (".getEntity('product').") AND ".$this->db->sanitize($field)." = '".$this->db->escape($value)."'";
			$sql .= " LIMIT 1";
			$resql = $this->db->query($sql);
			$obj = $resql ? $this->db->fetch_object($resql) : null;
			if ($obj) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv($key, $value, ((string) $obj->ref).' - '.((string) $obj->label));
			}
		}
		if (trim((string) ($args['barcode'] ?? '')) !== '' && empty($args['fk_barcode_type']) && getDolGlobalInt('PRODUIT_DEFAULT_BARCODE_TYPE') > 0) {
			$args['fk_barcode_type'] = getDolGlobalInt('PRODUIT_DEFAULT_BARCODE_TYPE');
		}

		if (isset($args['status_batch']) && is_scalar($args['status_batch']) && (string) $args['status_batch'] !== '') {
			$words = array('none' => 0, 'no' => 0, 'lot' => 1, 'batch' => 1, 'serial' => 2, 'serial number' => 2);
			$said = dol_strtolower(trim((string) $args['status_batch']));
			$tracking = isset($words[$said]) ? $words[$said] : (int) $said;
			if ($tracking > 0 && !isModEnabled('productbatch')) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteLotTrackingOff');
			}
			$args['status_batch'] = in_array($tracking, array(0, 1, 2), true) ? $tracking : 0;
		} else {
			unset($args['status_batch']);
		}
		if (isset($args['unit']) && is_scalar($args['unit']) && trim((string) $args['unit']) !== '') {
			$said = trim((string) $args['unit']);
			$unit = ctype_digit($said) ? (int) $said : $this->unitIdFromName($said);
			if ($unit > 0) {
				$args['unit'] = $unit;
				$args['_label_unit'] = $this->unitLabel($unit);
			} else {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteUnknownUnit', $said);
				unset($args['unit']);
			}
		} else {
			unset($args['unit']);
		}
		if (isset($args['default_warehouse']) && is_scalar($args['default_warehouse']) && trim((string) $args['default_warehouse']) !== '') {
			$warehouse = $this->resolveWarehouse((string) $args['default_warehouse']);	// says itself when none or several fit
			if ($warehouse > 0) {
				$args['default_warehouse'] = $warehouse;
				$args['_label_default_warehouse'] = $this->warehouseLabel($warehouse);
			} else {
				unset($args['default_warehouse']);
			}
		} else {
			unset($args['default_warehouse']);
		}

		return $args;
	}

	/**
	 * Supplier from the words of the user: its rowid, its exact name or code, or
	 * words that fit one third party only. It must be flagged as a supplier.
	 *
	 * @param  mixed $value What was said.
	 * @return int          Rowid, 0 when none fits (the reason is in writeProblems).
	 */
	private function resolveSupplierId($value)
	{
		global $langs, $user;

		$langs->load('other');
		$said = is_scalar($value) ? trim((string) $value) : '';
		if ($said === '' || !$this->db) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteMissingField', 'supplier');
			return 0;
		}
		$id = 0;
		if (ctype_digit($said)) {
			$id = (int) $said;
		} else {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."societe";
			$sql .= " WHERE entity IN (".getEntity('societe').")";
			$sql .= " AND (nom = '".$this->db->escape($said)."' OR name_alias = '".$this->db->escape($said)."' OR code_fournisseur = '".$this->db->escape($said)."')";
			$sql .= " LIMIT 2";
			$resql = $this->db->query($sql);
			$obj = ($resql && $this->db->num_rows($resql) === 1) ? $this->db->fetch_object($resql) : null;
			if ($obj) {
				$id = (int) $obj->rowid;
			} else {
				require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';
				$found = aiFindThirdpartiesInText($this->db, $user, $said);
				if (count($found) === 1 && $found[0]['start'] === 0 && $found[0]['end'] === strlen($said) && count($found[0]['candidates']) === 1) {
					$id = (int) key($found[0]['candidates']);
				}
			}
		}
		$soc = ($id > 0) ? $this->fetchRecord('Societe', $id) : null;
		if (!($soc instanceof Societe) || !$this->userCanReach('Societe', $id)) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteThirdpartyNotFound', $said);
			return 0;
		}
		if (empty($soc->fournisseur)) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteNotASupplier', (string) $soc->name);
			return 0;
		}

		return $id;
	}

	/**
	 * What a supplier charges for a product: the positional arguments of the REST
	 * method, the supplier by its rowid, the VAT rate of a purchase from it when
	 * none is said.
	 *
	 * @param  array<string,mixed> $args Arguments as received.
	 * @param  array<string,mixed> $out  Arguments so far: the product by its rowid.
	 * @return array<string,mixed>       Arguments for the REST method, and the supplier name for the sentence.
	 */
	private function normaliseSupplierPrice(array $args, array $out)
	{
		global $conf, $langs;

		$langs->load('other');
		$aliases = array('supplier_ref' => 'ref_fourn', 'ref_supplier' => 'ref_fourn', 'reference' => 'ref_fourn', 'price' => 'buyprice', 'buy_price' => 'buyprice', 'purchase_price' => 'buyprice', 'cost_price' => 'buyprice', 'unit_price' => 'buyprice', 'quantity' => 'qty', 'min_qty' => 'qty', 'vat_rate' => 'tva_tx', 'socid' => 'supplier', 'fourn_id' => 'supplier', 'thirdparty' => 'supplier', 'delivery_days' => 'delivery_time_days', 'description' => 'desc_fourn');
		foreach ($aliases as $from => $to) {
			if (isset($args[$from]) && !isset($args[$to]) && !is_array($args[$from])) {
				$args[$to] = $args[$from];
			}
		}
		$product = $this->writeTarget;
		$supplier = $this->resolveSupplierId($args['supplier'] ?? '');
		$soc = ($supplier > 0) ? $this->fetchRecord('Societe', $supplier) : null;
		$out['fourn_id'] = $supplier;
		$out['_supplier'] = ($soc instanceof Societe) ? (string) $soc->name : '';
		$out['ref_fourn'] = is_scalar($args['ref_fourn'] ?? '') ? trim((string) ($args['ref_fourn'] ?? '')) : '';
		$qty = $args['qty'] ?? '';
		$out['qty'] = (is_scalar($qty) && (string) $qty !== '') ? (float) price2num((string) $qty) : 1.0;
		$price = $args['buyprice'] ?? '';
		$out['buyprice'] = (is_scalar($price) && (string) $price !== '') ? (float) price2num((string) $price) : -1.0;
		$out['price_base_type'] = 'HT';
		$out['availability'] = 0;
		if (isModEnabled('multicurrency')) {
			// With several currencies core derives the price from the amount in currency, and stores
			// zero when none is given: the amount is said in the currency of the company, at rate 1.
			$out['multicurrency_buyprice'] = max(0.0, $out['buyprice']);
			$out['multicurrency_price_base_type'] = 'HT';
			$out['multicurrency_tx'] = 1;
			$out['multicurrency_code'] = (string) $conf->currency;
		}
		$vat = $args['tva_tx'] ?? '';
		if (is_scalar($vat) && trim((string) $vat) !== '') {
			$out['tva_tx'] = (float) price2num(trim(str_replace('%', '', (string) $vat)));
		} else {
			$out['tva_tx'] = ($product && $supplier > 0) ? $this->defaultVatRate($supplier, (int) $product->id, true) : 0.0;
		}
		if (isset($args['delivery_time_days']) && is_numeric($args['delivery_time_days'])) {
			$out['delivery_time_days'] = (int) $args['delivery_time_days'];
		}
		if (isset($args['desc_fourn']) && is_string($args['desc_fourn'])) {
			$out['desc_fourn'] = $args['desc_fourn'];
		}

		// What the price cannot go without, asked before the confirmation.
		if ($supplier > 0 && $out['ref_fourn'] === '') {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteMissingField', 'ref_fourn');
		}
		if ($supplier > 0 && $out['buyprice'] < 0) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteMissingField', 'buyprice');
		}
		if ($out['qty'] <= 0) {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteLineQtyZero');
		}
		// The same reference of this supplier on another product: core refuses it, and
		// that product is usually the one the document meant.
		if ($supplier > 0 && $out['ref_fourn'] !== '' && $product && $this->db) {
			$sql = "SELECT p.ref, p.label FROM ".$this->db->prefix()."product_fournisseur_price as pfp, ".$this->db->prefix()."product as p";
			$sql .= " WHERE p.rowid = pfp.fk_product AND pfp.fk_soc = ".((int) $supplier);
			$sql .= " AND pfp.ref_fourn = '".$this->db->escape($out['ref_fourn'])."' AND pfp.fk_product <> ".((int) $product->id);
			$sql .= " AND pfp.entity IN (".getEntity('productsupplierprice').")";
			$sql .= " LIMIT 1";
			$resql = $this->db->query($sql);
			$obj = $resql ? $this->db->fetch_object($resql) : null;
			if ($obj) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteSupplierRefTaken', $out['_supplier'], $out['ref_fourn'], ((string) $obj->ref).' - '.((string) $obj->label));
			}
		}

		return $out;
	}

	/**
	 * Arguments of a create that names a project, or gives dates or hours.
	 *
	 * @param  array<string,mixed> $args  Arguments, third party already resolved.
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @return array<string,mixed>        Arguments for the REST create.
	 */
	private function normaliseCreateExtras(array $args, array $write)
	{
		global $langs;

		if (!empty($write['party_create'])) {
			$args = $this->normaliseThirdpartyCreate($args);
		}
		if (!empty($write['product_create'])) {
			$args = $this->normaliseProductCreate($args);
		}
		if (!empty($write['project'])) {
			$field = (string) $write['project'];
			$given = $args[$field] ?? ($args['project'] ?? '');
			unset($args['project']);
			if ($given !== '' && $given !== 0 && $given !== '0') {
				$project = $this->resolveWriteTarget(array('object' => 'Project', 'lookup' => 'ref'), $given);
				if (!$project && !is_numeric($given)) {
					// A project is often named by its title.
					$sql = "SELECT rowid FROM ".$this->db->prefix()."projet";
					$sql .= " WHERE entity IN (".getEntity('project').") AND title = '".$this->db->escape((string) $given)."'";
					$sql .= " LIMIT 2";
					$resql = $this->db->query($sql);
					if ($resql && $this->db->num_rows($resql) === 1) {
						$obj = $this->db->fetch_object($resql);
						$project = $this->fetchRecord('Project', (int) $obj->rowid);
					}
				}
				if ($project instanceof Project && $this->userCanReach('Project', (int) $project->id)) {
					$args[$field] = (int) $project->id;
					$args['_project'] = $project->ref.' - '.$project->title;
				} else {
					$langs->load('other');
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteProjectNotFound', (string) $given);
				}
			}
		}
		// A record named by an argument (the website a page is created in) may be given by its ref:
		// resolved to its rowid here, or refused before the confirmation when not found.
		$canCheck = !empty($this->db) && $this->user instanceof User;
		foreach ((array) ($write['args_objects'] ?? array()) as $field => $class) {		// Loop on each arguments that designate an object that is not the object we want to create
			$given = $args[$field] ?? '';
			if (!$canCheck || is_array($given) || (string) $given === '' || (string) $given === '0') {
				continue;
			}
			$obj = $this->resolveWriteTarget(array('object' => (string) $class, 'lookup' => 'ref'), $given);	// If $given is already an id, nothing is done, if a ref, it is converted in id if possible.
			if ($obj && $this->userCanReach((string) $class, (int) $obj->id)) {
				$args[$field] = (int) $obj->id;
			} else {
				$langs->load('other');
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', dol_strtolower((string) $class), (string) $given);
			}
		}
		foreach ((array) ($write['dates'] ?? array()) as $field) {
			if (isset($args[$field]) && $args[$field] !== 'now' && !is_numeric($args[$field])) {
				$args[$field] = $this->writeDate($field, $args[$field], 0);
				if ($args[$field] === null) {
					unset($args[$field]);
				}
			}
		}
		// Dates the REST method reads as text itself: checked here, 'today' as a date.
		foreach ((array) ($write['text_dates'] ?? array()) as $field) {
			if (!isset($args[$field]) || is_numeric($args[$field])) {
				continue;
			}
			if (in_array(dol_strtolower(trim((string) $args[$field])), array('today', 'now'), true)) {
				$args[$field] = dol_print_date(dol_now(), 'dayrfc', 'tzuserrel');
			} elseif ($this->writeDate($field, $args[$field]) === null) {
				unset($args[$field]);
			}
		}
		foreach ((array) ($write['hours'] ?? array()) as $field) {
			if (isset($args[$field]) && is_numeric($args[$field])) {
				$args[$field] = (int) round((float) $args[$field] * 3600);
			}
		}
		if (!empty($write['employee'])) {
			$args = $this->normaliseExpenseReportEmployee($args, (string) $write['employee']);
		}
		if (!empty($write['subtype'])) {
			$args = $this->normaliseInvoiceSubtype($args, (string) $write['object']);
		}
		if (!empty($write['extrafields'])) {
			$args = $this->normaliseCreateExtrafields($args, (string) $write['extrafields']);
		}

		return $args;
	}

	/**
	 * Subtype of an invoice created where the company uses subtypes (Greece):
	 * given by its code or label, mandatory as on the card.
	 *
	 * @param  array<string,mixed> $args  Arguments of the create.
	 * @param  string              $class Facture or FactureFournisseur.
	 * @return array<string,mixed>        Arguments, with the subtype as a rowid and '_subtype' for the confirmation.
	 */
	private function normaliseInvoiceSubtype(array $args, $class)
	{
		global $langs;

		$given = trim((string) (is_array($args['subtype'] ?? null) ? '' : ($args['subtype'] ?? '')));
		unset($args['subtype']);
		// Not used here: nothing is written, as on the card. No database when the
		// tools are only declared (unit tests).
		if (!getDolGlobalInt('INVOICE_SUBTYPE_ENABLED') || empty($this->db)) {
			return $args;
		}
		$invoice = $this->newWriteObject($class);
		if (!$invoice instanceof CommonInvoice) {
			return $args;
		}
		$labels = $invoice->getArrayOfInvoiceSubtypes(0);	// rowid => label
		$codes = $invoice->getArrayOfInvoiceSubtypes(1);	// code => rowid
		if (empty($codes)) {
			return $args;	// no subtype for the country of the company: none to ask for
		}
		$choices = array();
		$found = 0;
		foreach ($codes as $code => $rowid) {
			$label = (string) ($labels[$rowid] ?? '');
			$choices[] = $code.' '.$label;
			$named = dol_strtolower($given);
			if ($given !== '' && ((string) $code === $given || dol_strtolower($label) === $named || dol_strtolower($code.' '.$label) === $named || dol_strtolower($code.' - '.$label) === $named)) {
				$found = (int) $rowid;
				$args['_subtype'] = $code.' '.$label;
				break;
			}
		}
		// A rowid, the way the record shows it, when it is not also a code.
		if (!$found && preg_match('/^\d+$/', $given) && isset($labels[(int) $given])) {
			$found = (int) $given;
			$args['_subtype'] = array_search($found, $codes).' '.$labels[$found];
		}
		$langs->load('other');
		if ($found) {
			$args['subtype'] = $found;
		} elseif ($given === '') {
			$this->writeMissing[] = $langs->transnoentitiesnoconv('InvoiceSubtype').' ('.$langs->transnoentitiesnoconv('AIWriteOneOf', implode(', ', $choices)).')';
		} else {
			$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteSubtypeUnknown', $given, implode(', ', $choices));
		}

		return $args;
	}

	/**
	 * Extra fields of a record created: given by their code or label, the
	 * values the way a user says them, and the mandatory ones the create form
	 * shows checked as the card checks them. A mandatory field with a default
	 * value gets it, as the form proposes it.
	 *
	 * @param  array<string,mixed> $args    Arguments of the create.
	 * @param  string              $element Element the extra fields belong to (facture, societe...).
	 * @return array<string,mixed>          Arguments, with array_options under their options_ codes and '_extrafields' for the confirmation.
	 */
	private function normaliseCreateExtrafields(array $args, $element)
	{
		global $langs;

		$given = $args['array_options'] ?? array();
		if (is_string($given)) {
			$decoded = json_decode($given, true);
			$given = is_array($decoded) ? $decoded : array();
		}
		$given = is_array($given) ? $given : array();
		unset($args['array_options']);
		// A model may also send them flat, next to the other fields.
		foreach (array_keys($args) as $name) {
			if (strpos((string) $name, 'options_') === 0) {
				$given[$name] = $args[$name];
				unset($args[$name]);
			}
		}
		if (empty($this->db) || getDolGlobalString('MAIN_EXTRAFIELDS_DISABLED')) {
			return $args;
		}

		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$extrafields->fetch_name_optionals_label($element);
		$attributes = (array) ($extrafields->attributes[$element] ?? array());
		$labels = (array) ($attributes['label'] ?? array());
		$langs->load('other');
		foreach ((array) ($attributes['langfile'] ?? array()) as $langfile) {
			if (!empty($langfile)) {
				$langs->load((string) $langfile);
			}
		}

		$options = array();
		$known = array();
		foreach ($labels as $code => $label) {
			if (($attributes['type'][$code] ?? '') !== 'separate' && empty($attributes['computed'][$code])) {
				$known[] = $code.' ('.$langs->transnoentitiesnoconv((string) $label).')';
			}
		}
		foreach ($given as $name => $value) {
			$code = $this->extrafieldCode((string) $name, $attributes);
			if ($code === '') {
				$this->writeProblems[] = $known ? $langs->transnoentitiesnoconv('AIWriteUnknownExtrafield', (string) $name, implode(', ', $known)) : $langs->transnoentitiesnoconv('AIWriteNoExtrafields', (string) $name);
				continue;
			}
			$converted = $this->extrafieldValue($attributes, $code, $value);
			if ($converted === null) {
				$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteBadExtrafieldValue', $langs->transnoentitiesnoconv((string) $labels[$code]), is_array($value) ? implode(',', $value) : (string) $value, $this->extrafieldHint($attributes, $code));
				continue;
			}
			$options['options_'.$code] = $converted;
		}

		// The mandatory fields of the create form, as setOptionalsFromPost() checks them.
		foreach ($labels as $code => $label) {
			$type = (string) ($attributes['type'][$code] ?? '');
			if (empty($attributes['required'][$code]) || $type === 'separate' || !empty($attributes['computed'][$code]) || !$this->extrafieldOnCreateForm($attributes, $code)) {
				continue;
			}
			$label = $langs->transnoentitiesnoconv((string) $label);
			if (array_key_exists('options_'.$code, $options)) {
				if (ExtraFields::isEmptyValue($options['options_'.$code], $type)) {
					$this->writeProblems[] = $langs->transnoentitiesnoconv('AIWriteExtrafieldRequiredEmpty', $label);
				}
				continue;
			}
			$default = (string) ($attributes['default'][$code] ?? '');
			if ($default !== '' && !ExtraFields::isEmptyValue($default, $type)) {
				$options['options_'.$code] = $default;
				continue;
			}
			$this->writeMissing[] = $label.' ('.$this->extrafieldHint($attributes, $code).')';
		}

		if ($options) {
			$args['array_options'] = $options;
			$shown = array();
			foreach ($options as $key => $value) {
				$code = substr($key, 8);
				$shown[] = $langs->transnoentitiesnoconv((string) $labels[$code]).': '.$this->extrafieldDisplay($attributes, $code, $value);
			}
			$args['_extrafields'] = implode('; ', $shown);
		}

		return $args;
	}

	/**
	 * Code of an extra field named by its code, with or without the options_
	 * prefix, or by its label, in any case.
	 *
	 * @param  string              $name       Name given.
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @return string                          Code, or '' when none fits.
	 */
	private function extrafieldCode($name, array $attributes)
	{
		global $langs;

		$name = trim($name);
		if (strpos($name, 'options_') === 0) {
			$name = substr($name, 8);
		}
		$wanted = dol_strtolower($name);
		foreach ((array) ($attributes['label'] ?? array()) as $code => $label) {
			if (($attributes['type'][$code] ?? '') === 'separate' || !empty($attributes['computed'][$code])) {
				continue;	// nothing to give
			}
			if (dol_strtolower((string) $code) === $wanted || dol_strtolower((string) $label) === $wanted || dol_strtolower($langs->transnoentitiesnoconv((string) $label)) === $wanted) {
				return (string) $code;
			}
		}

		return '';
	}

	/**
	 * Whether the create form of the card shows an extra field to this user.
	 *
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @param  string              $code       Code of the field.
	 * @return bool
	 */
	private function extrafieldOnCreateForm(array $attributes, $code)
	{
		foreach (array('enabled', 'perms') as $condition) {
			if (isset($attributes[$condition][$code]) && $attributes[$condition][$code] !== '' && empty(dol_eval((string) $attributes[$condition][$code], 1, 1, '2'))) {
				return false;
			}
		}
		$visibility = isset($attributes['list'][$code]) ? (int) dol_eval((string) $attributes['list'][$code], 1, 1, '2') : 1;

		return in_array(abs($visibility), array(1, 3), true);
	}

	/**
	 * Value of an extra field, from the way a user says it: the key or the label
	 * of a choice, yes or no, a date as text.
	 *
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @param  string              $code       Code of the field.
	 * @param  mixed               $value      Value given.
	 * @return string|int|float|null           Value to store, null when it is not one the field takes.
	 */
	private function extrafieldValue(array $attributes, $code, $value)
	{
		global $langs;

		$type = (string) ($attributes['type'][$code] ?? '');
		if (is_array($value)) {
			if ($type !== 'checkbox' && $type !== 'chkbxlst') {
				return null;
			}
			$value = implode(',', $value);
		}
		$text = trim((string) $value);
		if ($text === '') {
			return '';
		}
		$said = dol_strtolower($text);
		switch ($type) {
			case 'boolean':
				if (in_array($said, array('1', 'yes', 'true', 'on', dol_strtolower($langs->transnoentitiesnoconv('Yes'))), true)) {
					return 1;
				}
				if (in_array($said, array('0', 'no', 'false', 'off', dol_strtolower($langs->transnoentitiesnoconv('No'))), true)) {
					return 0;
				}
				return null;
			case 'int':
				return preg_match('/^-?\d+$/', $text) ? (int) $text : null;
			case 'double':
			case 'price':
			case 'pricecy':
				$number = price2num($text);
				return is_numeric($number) ? (float) $number : null;
			case 'date':
			case 'datetime':
			case 'datetimegmt':
				return is_numeric($text) ? (int) $text : $this->writeDate($code, $text, 0);
			case 'select':
			case 'radio':
				return $this->extrafieldChoice($attributes, $code, $text);
			case 'checkbox':
				$keys = array();
				foreach (explode(',', $text) as $one) {
					$key = $this->extrafieldChoice($attributes, $code, trim($one));
					if ($key === null) {
						return null;
					}
					$keys[] = $key;
				}
				return implode(',', $keys);
			case 'sellist':
			case 'chkbxlst':
			case 'link':
				// A record of another table: its rowid, which the confirmation shows as given.
				return preg_match('/^\d+(,\d+)*$/', $text) ? $text : null;
		}

		return $text;
	}

	/**
	 * Key of the choice of a select, radio or checkbox extra field, named by
	 * its key or its label.
	 *
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @param  string              $code       Code of the field.
	 * @param  string              $said       Choice given.
	 * @return string|null                     Key, or null when no choice fits.
	 */
	private function extrafieldChoice(array $attributes, $code, $said)
	{
		global $langs;

		$choices = (array) ($attributes['param'][$code]['options'] ?? array());
		foreach ($choices as $key => $label) {
			if ((string) $key === $said) {
				return (string) $key;
			}
		}
		foreach ($choices as $key => $label) {
			if (dol_strtolower((string) $label) === dol_strtolower($said) || dol_strtolower($langs->transnoentitiesnoconv((string) $label)) === dol_strtolower($said)) {
				return (string) $key;
			}
		}

		return null;
	}

	/**
	 * What an extra field takes, said to the user who has to give it.
	 *
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @param  string              $code       Code of the field.
	 * @return string
	 */
	private function extrafieldHint(array $attributes, $code)
	{
		global $langs;

		$type = (string) ($attributes['type'][$code] ?? '');
		if (in_array($type, array('select', 'radio', 'checkbox'), true)) {
			$names = array();
			foreach ((array) ($attributes['param'][$code]['options'] ?? array()) as $key => $label) {
				if ((string) $key !== '') {
					$names[] = $langs->transnoentitiesnoconv((string) $label);
				}
			}
			return $langs->transnoentitiesnoconv($type === 'checkbox' ? 'AIWriteSomeOf' : 'AIWriteOneOf', implode(', ', $names));
		}
		$hints = array(
			'boolean' => 'AIWriteTakesYesNo',
			'int' => 'AIWriteTakesNumber',
			'double' => 'AIWriteTakesNumber',
			'price' => 'AIWriteTakesNumber',
			'pricecy' => 'AIWriteTakesNumber',
			'date' => 'AIWriteTakesDate',
			'datetime' => 'AIWriteTakesDate',
			'datetimegmt' => 'AIWriteTakesDate',
			'sellist' => 'AIWriteTakesRowid',
			'chkbxlst' => 'AIWriteTakesRowid',
			'link' => 'AIWriteTakesRowid'
		);

		return $langs->transnoentitiesnoconv($hints[$type] ?? 'AIWriteTakesText');
	}

	/**
	 * Value of an extra field the way the confirmation shows it.
	 *
	 * @param  array<string,mixed> $attributes Extra fields of the element.
	 * @param  string              $code       Code of the field.
	 * @param  mixed               $value      Value to store.
	 * @return string
	 */
	private function extrafieldDisplay(array $attributes, $code, $value)
	{
		global $langs;

		$type = (string) ($attributes['type'][$code] ?? '');
		if ($type === 'boolean') {
			return $langs->transnoentitiesnoconv(empty($value) ? 'No' : 'Yes');
		}
		if (in_array($type, array('date', 'datetime', 'datetimegmt'), true) && is_numeric($value)) {
			return dol_print_date((int) $value, $type === 'date' ? 'day' : 'dayhour');
		}
		if (in_array($type, array('select', 'radio', 'checkbox'), true)) {
			$names = array();
			foreach (explode(',', (string) $value) as $key) {
				$names[] = $langs->transnoentitiesnoconv((string) ($attributes['param'][$code]['options'][$key] ?? $key));
			}
			return implode(', ', $names);
		}

		return (string) $value;
	}

	/**
	 * Fields of a create the confirmation sentence does not name itself: the
	 * invoice subtype and the extra fields. Raw text: the caller escapes it
	 * with the rest of the sentence.
	 *
	 * @param  array<string,mixed> $args Normalised arguments.
	 * @return string                    Sentence to append, '' when there are none.
	 */
	private function previewCreateFields(array $args)
	{
		global $langs;

		$parts = array();
		if (!empty($args['_subtype'])) {
			$parts[] = $langs->transnoentitiesnoconv('InvoiceSubtype').': '.$args['_subtype'];
		}
		if (!empty($args['_extrafields'])) {
			$parts[] = (string) $args['_extrafields'];
		}

		return $parts ? ' '.$langs->transnoentitiesnoconv('AIPreviewCreateFields', implode('; ', $parts)) : '';
	}

	/**
	 * Confirmation sentence of a write on an existing record.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  array<string,mixed> $args  Normalised arguments.
	 * @return string
	 */
	private function previewTargetWrite(array $write, array $args)
	{
		global $langs;

		$obj = $this->writeTarget;
		$what = $obj ? $this->describeRecord($obj) : (string) ($args[$write['target'] ?? 'id'] ?? '');
		$kind = (string) $write['kind'];

		// A status change saying which way it goes (signed or refused).
		foreach ((array) ($write['preview_by'] ?? array()) as $name => $keys) {
			if (isset($args[$name]) && !is_array($args[$name]) && isset($keys[(int) $args[$name]])) {
				$write['preview'] = $keys[(int) $args[$name]];
			}
		}

		if (!empty($write['supplier_workflow'])) {
			if ($write['supplier_workflow'] === 'makeOrder') {
				return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, dol_print_date($args['date'], 'dayhour', 'tzuser'), $args['_method_label'], $args['comment']));
			}
			$line = $args['lines'][0];
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, $args['_line_label'], $line['qty'], $args['_warehouse_label'], price($line['price'])).' '.$langs->transnoentitiesnoconv('AIPreviewSupplierReceiptOptions', $langs->transnoentitiesnoconv($args['closeopenorder'] ? 'Yes' : 'No'), $args['comment'], $langs->transnoentitiesnoconv(isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SUPPLIER_DISPATCH_ORDER') ? 'Yes' : 'No')));
		}

		if ($kind === 'update') {
			$changes = array();
			// Partial changes of a content: show each fragment replaced and its replacement
			if (isset($args['content_replacements']) && is_array($args['content_replacements'])) {
				foreach ($args['content_replacements'] as $replacement) {
					if (is_array($replacement)) {
						$changes[] = 'content "'.dol_trunc((string) ($replacement['old'] ?? ''), 80).'" → "'.dol_trunc((string) ($replacement['new'] ?? ''), 80).'"';
					}
				}
			}
			foreach ((array) $write['fields'] as $name) {
				if (!array_key_exists($name, $args) || is_array($args[$name])) {
					continue;
				}
				$old = ($obj && isset($obj->$name) && !is_array($obj->$name)) ? (string) $obj->$name : '';
				$changes[] = $name.' "'.dol_trunc($old, 40).'" → "'.dol_trunc((string) $args[$name], 40).'"';
			}

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $write['label'], $what, implode(', ', $changes)));
		}
		if ($kind === 'delete') {
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $write['label'], $what));
		}
		if ($kind === 'line') {
			return $this->previewLineWrite($write, $what);
		}
		if ($kind === 'payment') {
			$mode = (int) ($args['paymentid'] ?? 0);
			$code = $mode > 0 ? (string) dol_getIdFromCode($this->db, (string) $mode, 'c_paiement', 'id', 'code', 1) : '';
			$account = '';
			if ((int) ($args['accountid'] ?? 0) > 0) {
				require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
				$acc = new Account($this->db);
				if ($acc->fetch((int) $args['accountid']) > 0) {
					$account = $acc->label;
				}
			}

			// Money received goes into the account, money paid to an employee leaves it.
			$how = $langs->transnoentitiesnoconv($write['object'] === 'ExpenseReport' ? 'AIPreviewPaymentHowOut' : 'AIPreviewPaymentHow', ($code !== '' ? $langs->transnoentitiesnoconv('PaymentType'.$code) : ''), $account, dol_print_date(dol_stringtotime((string) $args['datepaye']), 'day'));

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], price((float) ($args['_amount'] ?? 0)), $what, $how));
		}

		// A supplier price: who sells it, under which reference, how much and from which quantity.
		if (!empty($write['supplier_price'])) {
			// Five values at most in a translated sentence: the quantity and the VAT rate make one.
			$terms = $langs->transnoentitiesnoconv('AIPreviewSupplierPriceTerms', (string) ((float) ($args['qty'] ?? 1)), (string) ((float) ($args['tva_tx'] ?? 0)));

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, (string) ($args['_supplier'] ?? ''), (string) ($args['ref_fourn'] ?? ''), price((float) ($args['buyprice'] ?? 0)), $terms));
		}

		// An action said with the words it carries: the reason of a refusal.
		$needs = array_values((array) ($write['needs'] ?? array()));
		if (!empty($needs)) {
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, dol_trunc(dol_string_nohtmltag((string) ($args[(string) $needs[0]] ?? '')), 200)));
		}
		// An expense report submitted: who will approve it.
		if ($obj instanceof ExpenseReport && $write['preview'] === 'AIPreviewSubmitExpenseReport' && (int) $obj->fk_user_validator > 0) {
			$approver = new User($this->db);
			if ($approver->fetch((int) $obj->fk_user_validator) > 0) {
				return dol_escape_htmltag($langs->transnoentitiesnoconv('AIPreviewSubmitExpenseReportTo', $what, $approver->getFullName($langs)));
			}
		}

		// Other actions: who the record goes to, or the other way to end it.
		if (array_key_exists('fk_user_assign', $args) && !empty($write['preview_unassign'])) {
			if ((int) $args['fk_user_assign'] <= 0) {
				return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview_unassign'], $what));
			}
			$assignee = new User($this->db);
			$name = ($assignee->fetch((int) $args['fk_user_assign']) > 0) ? $assignee->getFullName($langs) : (string) $args['fk_user_assign'];

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, $name));
		}
		if (!empty($args['cancel']) && !empty($write['preview_cancel'])) {
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview_cancel'], $what));
		}

		// Validation: the warehouse is said when the stock moves.
		if (!empty($args['idwarehouse'])) {
			require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
			$wh = new Entrepot($this->db);
			if ($wh->fetch((int) $args['idwarehouse']) > 0) {
				if (!empty($write['stock_back'])) {
					// Back to draft: the stock the validation took goes back.
					return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what).' '.$langs->transnoentitiesnoconv('AIPreviewStockBackTo', (string) $wh->ref));
				}
				$what .= ', '.$langs->transnoentitiesnoconv('AIPreviewStockFrom', (string) $wh->ref);
			}
		}

		return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what));
	}

	/**
	 * Confirmation sentence of a line write: the line by its position and product,
	 * each change from its old to its new value, and the new line total.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  string              $what  The document, as describeRecord() names it.
	 * @return string
	 */
	private function previewLineWrite(array $write, $what)
	{
		global $langs;

		$langs->load('main');
		$langs->load('products');
		$langs->load('interventions');
		$line = $this->writeLine['line'];
		$changes = $this->writeLine['changes'];
		$position = (string) $this->writeLine['position'];
		$langs->load('stocks');
		$labels = array('qty' => 'Qty', 'subprice' => 'PriceUHT', 'remise_percent' => 'Discount', 'tva_tx' => 'VAT', 'desc' => 'Description', 'unit' => 'Unit', 'date' => 'Date', 'duration' => 'Duration', 'value_unit' => 'PriceUTTC', 'vatrate' => 'VAT', 'comments' => 'Comments', 'type' => 'Type', 'project' => 'Project', 'warehouse' => 'Warehouse');
		$text = array();
		foreach ($changes as $name => $new) {
			if ($write['line_profile'] === 'expense') {
				// An expense line: its kind and its project by name, its date as stored, amounts including tax.
				if ($name === 'type') {
					$old = $line ? $this->expenseTypeLabel((int) $line->fk_c_type_fees) : '';
					$new = $this->expenseTypeLabel((int) $new);
				} elseif ($name === 'project') {
					$old = $line ? (string) ($line->projet_ref ?? '') : '';
					$project = $this->fetchRecord('Project', (int) $new);
					$new = ($project instanceof Project) ? (string) $project->ref : (string) $new;
				} elseif ($name === 'date') {
					$old = ($line && !empty($line->dates)) ? dol_print_date((int) $line->dates, 'day') : '';
					$new = dol_print_date((int) $new, 'day');
				} elseif ($name === 'value_unit') {
					$old = $line ? price((float) $line->value_unit) : '';
					$new = price((float) $new);
				} elseif ($name === 'comments') {
					$old = $line ? dol_trunc(dol_string_nohtmltag((string) $line->comments), 40) : '';
					$new = dol_trunc(dol_string_nohtmltag((string) $new), 40);
				} else {
					$old = $line ? (string) ((float) ($line->$name ?? 0)) : '';
					$new = (string) ((float) $new);
				}
				$text[] = $langs->transnoentitiesnoconv($labels[$name]).' '.($write['line_action'] === 'add' ? '' : $old.' → ').$new;
				continue;
			}
			$old = $line ? ($line->{$name === 'unit' ? 'fk_unit' : ($name === 'subprice' && isset($line->pu_ht) ? 'pu_ht' : $name)} ?? null) : null;
			if ($name === 'desc') {
				$old = $line ? ($line->desc ?? ($line->description ?? '')) : '';
			}
			if ($name === 'warehouse') {
				// A reception or shipment line: the warehouse it is in, by name.
				$old = $this->warehouseLabel((int) ($line ? ($line->fk_entrepot ?? ($line->entrepot_id ?? 0)) : 0));
				$new = $this->warehouseLabel((int) $new);
				$text[] = $langs->transnoentitiesnoconv($labels[$name]).' '.$old.' → '.$new;
				continue;
			}
			if ($name === 'unit') {
				$old = $this->unitLabel((int) $old);
				$new = $this->unitLabel((int) $new);
			} elseif ($name === 'subprice') {
				$old = ($old === null) ? '' : price((float) $old);
				$new = price((float) $new);
			} elseif ($name === 'duration') {
				$old = ($old === null) ? '' : convertSecondToTime((int) $old, 'allhourmin');
				$new = convertSecondToTime((int) $new, 'allhourmin');
			} elseif ($name === 'date') {
				$old = empty($old) ? '' : dol_print_date((int) $old, 'day');
				$new = dol_print_date((int) $new, 'day');
			} elseif (in_array($name, array('qty', 'remise_percent', 'tva_tx'), true)) {
				$old = ($old === null) ? '' : (string) ((float) $old);
				$new = (string) ((float) $new);
			} else {
				$old = dol_trunc(dol_string_nohtmltag((string) $old), 40);
				$new = dol_trunc(dol_string_nohtmltag((string) $new), 40);
			}
			$text[] = $langs->transnoentitiesnoconv($labels[$name]).' '.($write['line_action'] === 'add' ? '' : $old.' → ').$new;
		}

		if ($write['line_action'] === 'add') {
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $what, implode(', ', $text)));
		}
		$name = $line ? dol_trunc($this->lineName($line), 60) : '';
		if ($write['line_action'] === 'delete') {
			$amount = ($line && isset($line->total_ht)) ? ', '.price((float) $line->total_ht) : '';
			if ($line && $write['line_profile'] === 'expense') {
				$amount = ', '.price((float) $line->total_ttc);	// an expense is known by what was paid
			}
			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $position, $what, $name.(isset($line->qty) ? ' x '.((float) $line->qty) : '').$amount));
		}
		if ($line && $write['line_profile'] === 'expense') {
			// The new total of the expense, tax included.
			if (array_key_exists('qty', $changes) || array_key_exists('value_unit', $changes)) {
				$text[] = $langs->transnoentitiesnoconv('TotalTTC').' '.price((float) $line->total_ttc).' → '.price(price2num(((float) ($changes['qty'] ?? $line->qty)) * ((float) ($changes['value_unit'] ?? $line->value_unit)), 'MT'));
			}

			return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $position, $what, $name, implode(', ', $text)));
		}
		// The new total of the line, as core will compute it before taxes (a logistic line has no amount).
		if ($line && $write['line_profile'] !== 'logistic' && (array_key_exists('qty', $changes) || array_key_exists('subprice', $changes) || array_key_exists('remise_percent', $changes))) {
			$qty = (float) ($changes['qty'] ?? $line->qty);
			$pu = (float) ($changes['subprice'] ?? ($line->pu_ht ?? $line->subprice));
			$rem = (float) ($changes['remise_percent'] ?? $line->remise_percent);
			$text[] = $langs->transnoentitiesnoconv('TotalHT').' '.price((float) ($line->total_ht ?? 0)).' → '.price(price2num($qty * $pu * (1 - $rem / 100), 'MT'));
		}

		return dol_escape_htmltag($langs->transnoentitiesnoconv($write['preview'], $position, $what, $name, implode(', ', $text)));
	}

	/**
	 * Label of a unit, as the user reads it.
	 *
	 * @param  int    $id Rowid of the unit, 0 for none.
	 * @return string
	 */
	private function unitLabel($id)
	{
		global $langs;

		if ($id <= 0 || empty($this->db)) {
			return '-';
		}
		$resql = $this->db->query("SELECT label, short_label FROM ".$this->db->prefix()."c_units WHERE rowid = ".((int) $id));
		$obj = $resql ? $this->db->fetch_object($resql) : null;

		return $obj ? $langs->transnoentitiesnoconv((string) $obj->label) : (string) $id;
	}

	/**
	 * Why a write on an existing record cannot run, or '' when it can.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  array<string,mixed> $args  Normalised arguments.
	 * @return string
	 */
	private function precheckTargetWrite(array $write, array $args)
	{
		global $langs;

		$langs->load('other');
		$obj = $this->writeTarget;
		$label = (string) $write['label'];
		$given = (string) ($args[$write['target'] ?? 'id'] ?? '');
		if (!empty($this->writeProblems)) {
			return $this->writeProblems[0];
		}
		if (!$obj || (!empty($write['access']) ? !$this->canAccessWriteObject($write['access'], (int) $obj->id) : !$this->userCanReach((string) $write['object'], (int) $obj->id))) {
			return $langs->transnoentitiesnoconv('AIWriteRecordNotFound', $label, $given);
		}
		$kind = (string) $write['kind'];

		if ($kind === 'update') {
			if (isset($write['states']) && !in_array((int) $obj->status, (array) $write['states'], true)) {
				return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, (string) $obj->ref);
			}
			if (!empty($this->writeRefusedFields)) {
				return $langs->transnoentitiesnoconv('AIWriteFieldsNotAllowed', implode(', ', $this->writeRefusedFields), implode(', ', (array) $write['fields']));
			}
			if (!array_intersect_key($args, array_flip((array) $write['fields']))) {
				return $langs->transnoentitiesnoconv('AIWriteNothingToChange');
			}
			// Partial changes of a content: checked here so a fragment not found is refused before the confirmation
			if (array_key_exists('content_replacements', $args)) {
				if (array_key_exists('content', $args)) {
					return $langs->transnoentitiesnoconv('AIWriteContentFragmentIncomplete');
				}
				if (property_exists($obj, 'content')) {
					require_once DOL_DOCUMENT_ROOT.'/core/lib/website.lib.php';
					// @phan-suppress-next-line PhanUndeclaredProperty  The property's existence is tested above.
					$replacement = dolApplyReplacementsToPageContent((string) $obj->content, $args['content_replacements']);
					if ($replacement['error'] == 'badformat') {
						return $langs->transnoentitiesnoconv('AIWriteContentFragmentIncomplete');
					}
					if ($replacement['error'] == 'notfound') {
						return $langs->transnoentitiesnoconv('AIWriteContentFragmentNotFound', (string) ($replacement['index'] + 1));
					}
					if ($replacement['error'] == 'notunique') {
						return $langs->transnoentitiesnoconv('AIWriteContentFragmentNotUnique', (string) ($replacement['index'] + 1), (string) $replacement['nbfound']);
					}
				}
			}

			return '';
		}
		if ($kind === 'action' && isset($write['states'])) {
			// An action other than a validation: allowed in the statuses it lists.
			if (!in_array((int) $obj->status, (array) $write['states'], true)) {
				return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, (string) $obj->ref);
			}
			// What the action cannot go without: the reason of a refusal.
			foreach ((array) ($write['needs'] ?? array()) as $needed) {
				if (trim((string) ($args[(string) $needed] ?? '')) === '') {
					return $langs->transnoentitiesnoconv('AIWriteMissingField', (string) $needed);
				}
			}
			if (array_key_exists('fk_user_assign', $args) && (int) $args['fk_user_assign'] > 0) {
				$assignee = new User($this->db);
				if ($assignee->fetch((int) $args['fk_user_assign']) <= 0 || (int) $assignee->status !== 1) {
					return $langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'user', (string) $args['fk_user_assign']);
				}
			}

			return $this->precheckStatusChange($write, $obj, $args);
		}
		if ($kind === 'line') {
			if ((int) $obj->status !== 0) {
				return $langs->transnoentitiesnoconv('AIWriteNotDraftLines', $label, (string) $obj->ref);
			}
			if (!empty($this->writeRefusedFields)) {
				return $langs->transnoentitiesnoconv('AIWriteFieldsNotAllowed', implode(', ', $this->writeRefusedFields), implode(', ', (array) $write['fields']));
			}
			$changes = $this->writeLine['changes'];
			if ($write['line_action'] === 'update' && !$changes) {
				return $langs->transnoentitiesnoconv('AIWriteNothingToChange');
			}
			if ($write['line_action'] === 'add' && $write['line_profile'] === 'expense') {
				// The REST method demands them, and none has a default worth guessing.
				foreach (array('date', 'type', 'value_unit') as $needed) {
					if (!isset($changes[$needed]) || $changes[$needed] === '') {
						return $langs->transnoentitiesnoconv('AIWriteMissingField', $needed);
					}
				}
			} elseif ($write['line_action'] === 'add' && trim((string) ($changes['desc'] ?? '')) === '') {
				return $langs->transnoentitiesnoconv('AIWriteMissingField', 'desc');
			}
			if (array_key_exists('qty', $changes) && (float) $changes['qty'] <= 0) {
				return $langs->transnoentitiesnoconv('AIWriteLineQtyZero');
			}

			return '';
		}
		if ($kind === 'action' || $kind === 'delete') {
			// Most writes here act on documents a draft state protects; a
			// record with none (a ticket, an event) opts out with 'any_status'.
			if (empty($write['any_status']) && (int) $obj->status !== 0) {
				return $langs->transnoentitiesnoconv($kind === 'action' ? 'AIWriteNotDraftValidate' : 'AIWriteNotDraftDelete', $label, (string) $obj->ref);
			}
			if ($kind === 'action' && count((array) $obj->lines) === 0) {
				return $langs->transnoentitiesnoconv('AIWriteValidateNoLines', $label, (string) $obj->ref);
			}

			return '';
		}
		if ($kind === 'payment') {
			$remain = (float) ($args['_remain'] ?? 0);
			$report = ($write['object'] === 'ExpenseReport');
			// An invoice is paid once validated, an expense report once approved (5).
			if ($report ? ((int) $obj->status !== 5 || $remain <= 0) : ((int) $obj->status !== 1 || !empty($obj->paye) || $remain <= 0)) {
				return $langs->transnoentitiesnoconv($report ? 'AIWriteExpenseReportNotPayable' : 'AIWriteInvoiceNotPayable', (string) $obj->ref);
			}
			$amount = (float) ($args['_amount'] ?? 0);
			if ($amount <= 0) {
				return $langs->transnoentitiesnoconv('AIWritePaymentAmountInvalid');
			}
			if ($amount > $remain) {
				return $langs->transnoentitiesnoconv($report ? 'AIWriteExpensePaymentTooHigh' : 'AIWritePaymentTooHigh', price($amount), (string) $obj->ref, price($remain));
			}
		}

		return '';
	}

	/**
	 * The 'write' enrichment of a tool, when it has one.
	 *
	 * @param  string $toolName Tool name as exposed.
	 * @return array<string,mixed> Empty when the tool is a read.
	 */
	private function writeMetaFor($toolName)
	{
		$meta = $this->methodMetaFor($toolName);

		return isset($meta['write']) ? $meta['write'] : array();
	}

	/**
	 * The conditions besides its status that the card puts on the button of a
	 * status change, as listed in the 'card' of the write.
	 *
	 * @param  array<string,mixed> $write The 'write' enrichment of the tool.
	 * @param  CommonObject        $obj   The document.
	 * @param  array<string,mixed> $args  Normalised arguments.
	 * @return string                     Why the status cannot change, or '' when it can.
	 */
	private function precheckStatusChange(array $write, $obj, array $args)
	{
		global $langs;

		$label = (string) $write['label'];
		$ref = (string) $obj->ref;
		foreach ((array) ($write['card'] ?? array()) as $check) {
			if ($check === 'close_status' && !in_array((int) ($args['status'] ?? 0), array(2, 3), true)) {
				return $langs->transnoentitiesnoconv('AIWriteProposalCloseHow', $ref);
			}
			if ($check === 'proposal_invoice' && $obj instanceof Propal && getDolGlobalString('WORKFLOW_PROPAL_NEED_INVOICE_TO_BE_CLASSIFIED_BILLED')) {
				$invoices = $obj->getInvoiceArrayList();
				if (!is_array($invoices) || count($invoices) === 0) {
					return $langs->transnoentitiesnoconv('AIWriteProposalNoInvoice', $ref);
				}
			}
			if ($check === 'order_editable' && (int) $obj->status === 2 && !getDolGlobalString('EDIT_ORDER_SHIPMENT_ON_PROCESS')) {
				return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, $ref);
			}
			if ($check === 'not_billed' && !empty($obj->billed)) {
				return $langs->transnoentitiesnoconv('AIWriteStatusAlreadyBilled', $label, $ref);
			}
			if ($check === 'not_negative' && (float) $obj->total_ttc < 0) {
				return $langs->transnoentitiesnoconv('AIWriteStatusNegativeTotal', $label, $ref);
			}
			if ($check === 'order_reopen' && !empty($obj->billed) && getDolGlobalInt('ORDER_DONT_REOPEN_BILLED')) {
				return $langs->transnoentitiesnoconv('AIWriteOrderBilledNoReopen', $ref);
			}
			if (!$obj instanceof Facture) {
				continue;
			}
			if ($check === 'invoice_editable') {
				// The Modify button: not in accounting, no payment, last of its cycle, not replaced.
				if ($obj->getVentilExportCompta() != 0) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceInAccounting', $ref);
				}
				if (!getDolGlobalString('INVOICE_CAN_BE_EDITED_EVEN_IF_PAYMENT_DONE') && (price2num($obj->getRemainToPay(), 'MT') != price2num($obj->total_ttc, 'MT', 1) || !empty($obj->paye))) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceHasPayment', $ref);
				}
				if (!$obj->is_last_in_cycle()) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceNotLastInCycle', $ref);
				}
				if ($obj->getIdReplacingInvoice() > 0) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceReplaced', $ref);
				}
			}
			if ($check === 'invoice_settled') {
				// Nothing left to pay. A balance closed without its payment needs a reason, on the card.
				$remain = (float) price2num($obj->getRemainToPay(), 'MT');
				if (!empty($obj->paye) || ((int) $obj->type === Facture::TYPE_DEPOSIT && (float) $obj->total_ttc <= 0)) {
					return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, $ref);
				}
				if ($remain != 0) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceRemainToPay', $ref, price($remain));
				}
			}
			if ($check === 'invoice_reopen') {
				if ((int) $obj->status === 1 && empty($obj->paye)) {
					return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, $ref);
				}
				if ((string) $obj->close_code === Facture::CLOSECODE_REPLACED && $obj->getIdReplacingInvoice() > 0) {
					return $langs->transnoentitiesnoconv('AIWriteInvoiceReplaced', $ref);
				}
				if (in_array((int) $obj->type, array(Facture::TYPE_CREDIT_NOTE, Facture::TYPE_DEPOSIT, Facture::TYPE_SITUATION), true)) {
					// Turned into a discount: reopening it would count the money twice.
					require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
					$discount = new DiscountAbsolute($this->db);
					if ($discount->fetch(0, (int) $obj->id) > 0) {
						return $langs->transnoentitiesnoconv('AIWriteInvoiceDiscountUsed', $ref);
					}
				} elseif (!in_array((int) $obj->type, array(Facture::TYPE_STANDARD, Facture::TYPE_REPLACEMENT), true)) {
					return $langs->transnoentitiesnoconv((string) $write['state_error'], $label, $ref);
				}
			}
		}

		return '';
	}

	/**
	 * Find the enrichment of the method a tool name maps to.
	 *
	 * @param  string $toolName Tool name (api_<endpoint>_<suffix>).
	 * @return array<string,mixed>              Method enrichment, or array() when unknown.
	 */
	private function methodMetaFor($toolName)
	{
		foreach ($this->enrichments as $key => $meta) {
			foreach (($meta['methods'] ?? array()) as $method => $mmeta) {
				$suffix = $mmeta['suffix'] ?? ($method === 'index' ? 'list' : strtolower($method));
				if ($toolName === 'api_'.$key.'_'.$suffix) {
					return $mmeta;
				}
			}
		}

		return array();
	}

	/**
	 * Resolve 'me' sent as an argument value on user-referencing fields.
	 *
	 * The model may answer "assign this task to me" with
	 * fk_user_assign: 'me' — the same sentinel the write defaults already
	 * expand to the acting user. Only fields whose name references a user
	 * are touched: a literal 'me' in a text field (subject, label, note)
	 * is left alone.
	 *
	 * @param  array<string,mixed> $args Tool arguments as sent.
	 * @return array<string,mixed>      Arguments with 'me' resolved on user fields.
	 */
	private function resolveUserSentinels(array $args)
	{
		foreach ($args as $name => $value) {
			if ($value === 'me' && stripos((string) $name, 'user') !== false) {
				$args[$name] = (int) $this->user->id;
			} elseif (is_array($value)) {
				$args[$name] = $this->resolveUserSentinels($value);
			}
		}

		return $args;
	}

	/**
	 * Return categories this tool belongs to.
	 *
	 * @return array<string> List of categories
	 */
	public function getCategories(): array
	{
		// Union of the classifier categories of the whitelisted endpoints —
		// derived so it cannot drift, expressed in the classifier vocabulary
		// so query filtering keeps working (see ENDPOINT_CATEGORIES).
		$all = array();
		foreach (array_keys($this->enrichments) as $key) {
			$all = array_merge($all, self::ENDPOINT_CATEGORIES[$key] ?? array());
		}

		return array_values(array_unique($all));
	}
	/**
	 * Map a bridge endpoint key to the element type ExtraFields uses.
	 *
	 * @param string $key Endpoint key from the enrichment map.
	 * @return string ExtraFields element type, '' when the objects carry none.
	 */
	private function extrafieldsElementForEndpoint($key)
	{
		$map = array(
			'thirdparties' => 'societe',
			'contacts' => 'socpeople',
			'invoices' => 'facture',
			'supplier_invoices' => 'facture_fourn',
			'supplierinvoices' => 'facture_fourn',
			'orders' => 'commande',
			'supplier_orders' => 'commande_fournisseur',
			'supplierorders' => 'commande_fournisseur',
			'proposals' => 'propal',
			'supplier_proposals' => 'supplier_proposal',
			'supplierproposals' => 'supplier_proposal',
			'products' => 'product',
			'contracts' => 'contrat',
			'interventions' => 'fichinter',
			'tickets' => 'ticket',
			'projects' => 'projet',
			'tasks' => 'project_task',
			'members' => 'adherent',
			'expensereports' => 'expensereport',
			'shipments' => 'expedition',
			'receptions' => 'reception',
			'agendaevents' => 'actioncomm',
			'warehouses' => 'stock',
			'categories' => 'categorie',
			'bankaccounts' => 'bank_account',
			'donations' => 'don',
			'holidays' => 'holiday',
			'boms' => 'bom_bom',
			'mos' => 'mrp_mo',
			'productlots' => 'product_lot',
			'knowledgemanagement' => 'knowledgemanagement_knowledgerecord',
			'memberstypes' => 'adherent_type',
			'partnerships' => 'partnership',
			'workstations' => 'workstation_workstation',
			'socialcontributions' => 'chargesociales',
			'variouspayments' => 'payment_various',
			'vatdeclarations' => 'tva',
			'users' => 'user',
			'websites' => 'website',
			'stockmovements' => 'stock_mouvement'
		);

		return $map[$key] ?? '';
	}

	/**
	 * Keep what the chat shows of a file list: name, size, date and a link.
	 *
	 * @param	mixed	$output		Result of getDocumentsListByElement()
	 * @param	string	$modulepart	Object type the caller asked for
	 * @return	mixed				Projected list, or $output unchanged if it is not a list
	 */
	private function projectDocumentList($output, $modulepart)
	{
		// document.php does not know every alias the API accepts
		$aliases = array('contrat' => 'contract', 'projet' => 'project', 'categorie' => 'category', 'adherent' => 'member');
		$part = $aliases[$modulepart] ?? $modulepart;
		$paginated = is_array($output) && isset($output['data']) && is_array($output['data']);
		$files = $paginated ? $output['data'] : $output;
		if (!is_array($files)) {
			return $output;
		}
		$list = array();
		foreach ($files as $file) {
			$level1 = (string) ($file['level1name'] ?? '');
			$list[] = array(
				'name' => (string) ($file['name'] ?? ''),
				'size' => dol_print_size((int) ($file['size'] ?? 0), 1),
				'modified' => dol_print_date((int) ($file['date'] ?? 0), 'dayhour'),
				'url' => DOL_URL_ROOT.'/document.php?modulepart='.urlencode($part).'&file='.urlencode(($level1 !== '' ? $level1.'/' : '').(string) ($file['relativename'] ?? $file['name'] ?? ''))
			);
		}
		if ($paginated) {
			$output['data'] = $list;
			return $output;
		}
		return $list;
	}

	/**
	 * Keep what the chat shows of the content of a directory: type, name, path,
	 * size, date, and a link for a file.
	 *
	 * @param	mixed	$output		Result of getDocumentsListByDirectory()
	 * @param	string	$modulepart	Area listed ('ecm' or 'medias')
	 * @return	mixed				Projected list, or $output unchanged if it is not a list
	 */
	private function projectDirectoryList($output, $modulepart)
	{
		$paginated = is_array($output) && isset($output['data']) && is_array($output['data']);
		$entries = $paginated ? $output['data'] : $output;
		if (!is_array($entries)) {
			return $output;
		}
		$list = array();
		foreach ($entries as $entry) {
			$isdir = (($entry['type'] ?? '') === 'dir');
			$item = array(
				'type' => $isdir ? 'dir' : 'file',
				'name' => (string) ($entry['name'] ?? ''),
				'path' => (string) ($entry['relativename'] ?? ''),
				'modified' => dol_print_date((int) ($entry['date'] ?? 0), 'dayhour')
			);
			if (!$isdir) {
				$item['size'] = dol_print_size((int) ($entry['size'] ?? 0), 1);
				$item['url'] = DOL_URL_ROOT.'/document.php?modulepart='.urlencode($modulepart).'&file='.urlencode($item['path']);
			}
			$list[] = $item;
		}
		if ($paginated) {
			$output['data'] = $list;
			return $output;
		}
		return $list;
	}

	/**
	 * Whether the object a file list was asked for exists.
	 *
	 * @param	array<string,mixed>	$args	Tool arguments (modulepart, id, ref)
	 * @return	bool
	 */
	private function documentObjectExists(array $args)
	{
		$object = fetchObjectByElement((int) ($args['id'] ?? 0), (string) ($args['modulepart'] ?? ''), (string) ($args['ref'] ?? ''));
		return is_object($object) && $object->id > 0;
	}

	/**
	 * Shape a read result as its enrichment asks: drop the fields that must not
	 * leave the server, and cap a list the REST method returns unbounded.
	 *
	 * @param  array<mixed>        $output Result of the REST method.
	 * @param  array<string,mixed> $meta   Enrichment of the method.
	 * @return array<mixed>                Shaped result.
	 */
	private function shapeReadOutput(array $output, array $meta)
	{
		$paginated = isset($output['data']) && is_array($output['data']);
		$isList = $paginated || array_key_exists(0, $output);
		$records = $paginated ? $output['data'] : ($isList ? $output : array($output));

		$drop = array_flip((array) ($meta['drop_fields'] ?? array()));
		if (!empty($drop)) {
			foreach ($records as $i => $record) {
				if (is_array($record)) {
					$records[$i] = array_diff_key($record, $drop);
				}
			}
		}
		if (!$isList) {
			return $records[0];
		}

		$max = (int) ($meta['max_items'] ?? 0);
		$total = count($records);
		if ($max > 0 && $total > $max) {
			$records = (($meta['keep'] ?? 'first') === 'last') ? array_slice($records, -$max) : array_slice($records, 0, $max);

			return array(
				'data' => array_values($records),
				'pagination' => array('total' => $total, 'shown' => $max),
				'note' => 'Only '.$max.' of '.$total.' are shown: narrow the request (a period, a filter) to see the others.'
			);
		}
		if ($paginated) {
			$output['data'] = $records;

			return $output;
		}

		return $records;
	}

	/**
	 * Link the acting user to a record just created, with the role the card
	 * gives its creator (the leader of a project). A role missing from the
	 * dictionary is logged, not fatal: the record exists, as on the card.
	 *
	 * @param  string $class Business class of the record.
	 * @param  int    $id    Rowid of the record.
	 * @param  string $code  Internal contact type code.
	 * @return void
	 */
	private function addCreatorContact($class, $id, $code)
	{
		$obj = $this->fetchRecord($class, $id);
		if (!$obj || !$this->user instanceof User) {
			return;
		}
		$result = $obj->add_contact((int) $this->user->id, $code, 'internal');
		if ($result < 0) {
			dol_syslog(get_class($this).'::addCreatorContact '.$class.' '.$id.' '.$code.' result='.$result.' '.$obj->error, LOG_WARNING);
		}
	}

	/**
	 * Execute a bridged tool: authenticate the acting user, call the API method
	 * in-process with positional arguments, catch RestException.
	 *
	 * @param string $name The tool name (e.g. 'api_thirdparties_list').
	 * @param array<string, mixed> $args The tool arguments (named).
	 * @return mixed Result array, or ["error" => ...] on failure.
	 */
	public function execute(string $name, array $args)
	{
		global $langs;

		// A generic tool runs the original tool of the object it names.
		$target = $this->mergedToolTarget($name, $args);
		if ($target !== null) {
			if ($target === '') {
				return ['error' => "Unknown or missing value for '".$this->mergedToolArg($name)."'."];
			}
			$refused = $this->mergedToolRightsRefusal($target);
			if ($refused !== '') {
				return ['error' => $refused, 'http_status' => 403];
			}
			// The 'via' tool gets its argument (e.g. the category type) from 'object'.
			$via = self::MERGED_TOOLS[$name]['via'] ?? array();
			if (!empty($via) && $target === $via['tool']) {
				// @phan-suppress-next-line PhanTypeInvalidDimOffset
				$args[$via['arg']] = $via['objects'][(string) $args['object']][0];
			}
			unset($args[$this->mergedToolArg($name)]);

			return $this->execute($target, $args);
		}

		$args = $this->applyFixedParams($name, $args);

		// A model may send the record as a request_data body, or name line fields
		// the way the custom tools do: accept both, so the write receives what the
		// preview described.
		$writemeta = $this->writeMetaFor($name);
		if ($writemeta) {
			try {
				$args = $this->normaliseWriteArgs($args, $writemeta);
			} catch (InvalidArgumentException $e) {
				return ['error' => $e->getMessage()];
			}
		}

		$args = $this->resolveUserSentinels($args);

		$this->getDefinitions();	// ensure routes are built
		if (empty($this->routes[$name])) {
			return ["error" => "Tool function '$name' not found."];
		}
		$tmparray = $this->routes[$name];
		$key = $tmparray[0];
		$method = $tmparray[1];
		$epkey = (string) ($this->enrichments[$key]['endpoint'] ?? $key);	// REST endpoint the tool group calls
		$ep = $this->endpoints[$epkey];

		// A write on a record that exists: what the call always carries, whatever
		// the model sent (the triggers run and core gives the number), and the
		// ref of a record to delete, only known before.
		$writekind = '';
		$refbefore = '';
		if ($writemeta) {
			$writekind = (string) ($writemeta['kind'] ?? '');
			foreach ((array) ($writemeta['fixed'] ?? array()) as $field => $value) {
				$args[$field] = $value;
			}
			if ($writekind === 'delete' && $this->writeTarget) {
				$refbefore = (string) $this->writeTarget->ref;
			}
		}

		// Server-side guarantee of compact list results: doc-strings recommend
		// 'properties', but a model that ignores them would otherwise pull full
		// ~130-column objects — unreadable in the chat table and in the PDF
		// report. When the whitelist entry declares default_properties and the
		// caller did not choose, the default applies; an explicit 'properties'
		// from the model always wins.
		$methodmeta = isset($this->enrichments[$key]['methods'][$method]) ? $this->enrichments[$key]['methods'][$method] : array();
		// 'me' as id: the user running the tool.
		if (!empty($methodmeta['id_me']) && isset($args['id']) && is_string($args['id']) && dol_strtolower(trim($args['id'])) === 'me') {
			if (!($this->user instanceof User) || empty($this->user->id)) {
				return ['error' => "No user is connected: 'me' cannot be resolved."];
			}
			$args['id'] = (int) $this->user->id;
		}
		// A get by rowid or by another key: no id but a ref (or email...) calls the matching method of the API.
		foreach ((array) ($methodmeta['get_by'] ?? array()) as $byarg => $bymethod) {
			if (empty($args['id']) && (string) ($args[$byarg] ?? '') !== '') {
				$method = (string) $bymethod;
				unset($args['id']);
				break;
			}
		}
		// One tool for several API methods: the value of the 'dispatch_by' argument chooses the method (first one by default).
		// A value can be a string (the method name) or an array with 'method' and optional 'set' (extra args forced on the call).
		foreach ((array) ($methodmeta['dispatch_by'] ?? array()) as $byarg => $bymethods) {
			$byvalue = (string) ($args[$byarg] ?? '');
			if ($byvalue === '') {
				$byvalue = (string) (array_keys((array) $bymethods)[0] ?? '');
			}
			if (!isset($bymethods[$byvalue])) {
				return ['error' => "Unknown value '".$byvalue."' for '".$byarg."'. Allowed values: ".implode(', ', array_keys((array) $bymethods))."."];
			}
			$target = $bymethods[$byvalue];
			if (is_array($target)) {
				$method = (string) ($target['method'] ?? '');
				foreach ((array) ($target['set'] ?? array()) as $setarg => $setvalue) {
					$args[$setarg] = $setvalue;
				}
			} else {
				$method = (string) $target;
			}
			unset($args[$byarg]);
		}
		if (!empty($methodmeta['default_properties']) && !array_key_exists('properties', $args)) {
			$args['properties'] = $methodmeta['default_properties'];
		}
		// The rowid of an object is its property 'id': a model that asks 'rowid' (the SQL name) would get no identifier.
		if (isset($args['properties']) && is_string($args['properties'])) {
			$propertynames = array_map('trim', explode(',', $args['properties']));
			if (in_array('rowid', $propertynames, true) && !in_array('id', $propertynames, true)) {
				array_unshift($propertynames, 'id');
				$args['properties'] = implode(',', $propertynames);
			}
		}
		foreach ((array) ($methodmeta['param_defaults'] ?? array()) as $pname => $pvalue) {
			if (!array_key_exists($pname, $args)) {
				$args[$pname] = $pvalue;
			}
		}

		// --- Authentication bridge (in-process replacement of DolibarrApiAccess::__isAllowed) ---
		// The API endpoint methods read the authenticated user from DolibarrApiAccess::$user
		// and their permission checks (hasRight) run against it. TODO: replicate entity
		// switching for multicompany setups.
		$this->loadApiRuntime();
		// Establish the caller's permission context, the same way the REST entry
		// point does in api_access.class.php ("Set also the global variable $user
		// to the $user of API"): the API layer authenticates via
		// DolibarrApiAccess::$user, and API/business code reads the global.
		// Unlike a REST request, this runs in-process mid-request, so both are
		// restored at the single exit point below — nothing after a tool call
		// (hooks, triggers, log attribution, another handler) may inherit the
		// tool's user.
		$saveduserapi = DolibarrApiAccess::$user;
		$saveduserglobal = empty($GLOBALS['user']) ? null : $GLOBALS['user'];
		DolibarrApiAccess::$user = $this->user;
		$GLOBALS['user'] = $this->user;

		require_once $ep['path'];
		$api = new $ep['class']();

		// Map named MCP args onto the method's positional signature.
		$rm = new ReflectionMethod($ep['class'], $method);
		$callArgs = [];
		$output = null;
		foreach ($rm->getParameters() as $p) {
			$pname = $p->getName();
			// A write method takes the record as one body parameter. The tool
			// advertises the fields flat, because that is what a model fills
			// in, so the body is rebuilt here from everything it sent.
			if ($pname === 'request_data') {
				// A line write: the body normaliseLineArgs() built, unchanged values included.
				// A payment taken as one body by its REST method: the one normaliseTargetArgs() built.
				if ($writekind === 'line' || ($writekind === 'payment' && isset($args['_body']))) {
					$callArgs[] = (array) ($args['_body'] ?? array());
					continue;
				}
				if (!empty($writemeta['update'])) {
					$callArgs[] = array_intersect_key($args, $writemeta['update']);
					continue;
				}
				$body = $args;
				unset($body['requestState']);
				// Only the fields the tool advertised may be written: the human
				// approved a preview of those, not of arbitrary object properties
				// (a ticket update must not rewrite track_id, fk_user_create,
				// origin_email, dates...). 'parent' writes keep the flat line
				// fields, which are not individually declared in 'params'.
				if (!empty($writemeta) && empty($writemeta['parent']) && !empty($methodmeta['params'])) {
					$body = array_intersect_key($body, $methodmeta['params']);
				}
				// An update writes the allowed fields it was given, nothing else.
				if ($writekind === 'update') {
					$body = array_intersect_key($args, array_flip((array) $writemeta['fields']));
				}
				foreach (array_keys($body) as $field) {
					if (substr((string) $field, 0, 1) === '_') {
						unset($body[$field]);
					}
				}
				foreach (($writemeta['defaults'] ?? array()) as $field => $default) {
					if (!isset($body[$field])) {
						if ($default === 'now') {
							$default = dol_now();
						} elseif ($default === 'me') {
							$default = (int) $this->user->id;
						}
						$body[$field] = $default;
					}
				}
				// Fields named the common way up to here, renamed for an
				// endpoint that reads them under another name.
				foreach (($writemeta['rename'] ?? array()) as $from => $to) {
					if (array_key_exists($from, $body) && !isset($body[$to])) {
						$body[$to] = $body[$from];
						unset($body[$from]);
					}
				}
				// Fields the object persists under another name while the API
				// still validates the documented one (the ticket API checks
				// access on 'socid' but Ticket::create/update write 'fk_soc').
				foreach (($writemeta['copy'] ?? array()) as $from => $to) {
					if (isset($body[$from])) {
						$body[$to] = $body[$from];
					}
				}
				$callArgs[] = $body;
				continue;
			}
			// A write tool advertises a flat schema: only the declared arguments
			// may reach a positional parameter (a caller must not fill
			// 'notrigger' or any other option the schema never showed). A write
			// on an existing record is the exception: its arguments were rebuilt
			// from scratch by normaliseTargetArgs(), with the options fixed there.
			// 'rename_args' lets the schema keep the name a model knows
			// ('contactid') when the REST parameter is called something else
			// ('fk_socpeople'): it maps the parameter name to the declared one.
			$argkey = $pname;
			if (!array_key_exists($argkey, $args) && isset($writemeta['rename_args'][$pname])) {
				$argkey = (string) $writemeta['rename_args'][$pname];
			}
			if (array_key_exists($argkey, $args)
				&& (empty($writemeta) || empty($methodmeta['params']) || array_key_exists($argkey, $methodmeta['params'])
					|| isset($methodmeta['fixed_params'][$pname])
					|| in_array($writekind, array('update', 'action', 'delete', 'payment', 'line'), true))) {
				// Cap an explicit 'limit': one call must not pull thousands of full objects.
				$callArgs[] = ($pname == 'limit') ? min((int) $args[$argkey], self::BRIDGE_MAX_LIMIT) : $args[$argkey];
			} elseif ($p->isOptional()) {
				// Bridge default for an omitted 'limit' is smaller than the API's 100.
				$callArgs[] = ($pname == 'limit') ? self::BRIDGE_DEFAULT_LIMIT : $p->getDefaultValue();
			} else {
				$output = ["error" => "Missing required parameter '$pname'."];
				break;
			}
		}

		if ($output === null) {
			// Core can print an error page while refusing access (reproducible on
			// the REST route): keep it out of the JSON answer, in the log instead.
			ob_start();
			$receiveTransaction = ($writemeta['supplier_workflow'] ?? '') === 'receiveOrder';
			try {
				if ($receiveTransaction && !$this->db->begin()) {
					throw new RuntimeException($langs->transnoentitiesnoconv('AISupplierReceiptTransactionFailed'));
				}
				$result = call_user_func_array([$api, $method], $callArgs);
				// Serialize API return (cleaned objects) into plain arrays for the MCP client.
				$output = json_decode(json_encode($result), true);
				if (in_array($writekind, array('update', 'action', 'delete', 'payment', 'line'), true)) {
					// The record the user named, under its ref (a new one once
					// validated), rather than the whole object the API returns.
					$targetid = (int) ($args[$writemeta['target'] ?? 'id'] ?? 0);
					// Some REST writes report failure without throwing: no answer, a
					// false, a non-positive number or an array with an error.
					// Reporting success for one would tell the user a write that
					// did not happen went through.
					$failed = ($result === false || $result === null
						|| (is_numeric($result) && !is_bool($result) && (float) $result <= 0)
						|| (is_array($output) && (isset($output['error']) || !empty($output['errors']))));
					if ($failed) {
						$output = array('error' => 'The write on the '.$writemeta['label'].' '.$targetid.' failed.', 'http_status' => 500);
						dol_syslog(get_class($this).'::execute '.$name.' returned a failure without throwing: '.json_encode($result), LOG_ERR);
					} else {
						$done = array('success' => true, 'id' => $targetid);
						if ($writekind === 'payment') {
							$done['payment_id'] = (int) $result;
						}
						$ref = ($writekind === 'delete') ? $refbefore : $this->refOfCreatedObject((string) $writemeta['object'], $targetid);
						// Some REST deletes answer success when core failed: check.
						if ($writekind === 'delete' && $this->fetchRecord((string) $writemeta['object'], $targetid)) {
							$done = array('error' => 'The '.$writemeta['label'].' '.$refbefore.' could not be deleted.', 'http_status' => 500);
							dol_syslog(get_class($this).'::execute '.$name.' reported success but the record is still there', LOG_ERR);
						}
						if ($ref !== '') {
							$done['ref'] = $ref;
						}
						$output = $done;
					}
				} elseif (!empty($writemeta['compact_result'])) {
					if (!is_array($output) || (int) ($output['id'] ?? 0) !== (int) $args[$writemeta['parent']] || !is_string($output['ref'] ?? null) || $output['ref'] === '') {
						throw new RuntimeException('The API did not return the updated record');
					}
					$output = ['success' => true, 'id' => (int) $output['id'], 'ref' => $output['ref']];
				} elseif ($epkey === 'documents' && !is_array($output)) {
					// The upload REST method answers with the file name it wrote, not a rowid.
					$output = array('success' => true, 'filename' => (string) $output);
				} elseif (!is_array($output)) {
					// A create returns the new rowid as a scalar: name it, so the
					// caller gets the same shape as any other tool result.
					$output = array('success' => true, 'id' => (int) $output);
					// A line write returns the rowid of the new line: the record it
					// went into is what the user knows.
					if (!empty($writemeta['parent'])) {
						$output = array('success' => true, 'line_id' => (int) $output['id'], 'id' => (int) ($args[$writemeta['parent']] ?? 0));
					}
					// Name what was written: an id alone tells the user nothing, and
					// the ref is what they see on the document itself.
					if (!empty($writemeta['object']) && $output['id'] > 0) {
						$ref = $this->refOfCreatedObject($writemeta['object'], $output['id']);
						if ($ref !== '') {
							$output['ref'] = $ref;
						}
						if (!empty($writemeta['creator_contact'])) {
							$this->addCreatorContact((string) $writemeta['object'], (int) $output['id'], (string) $writemeta['creator_contact']);
						}
					}
				}
				if ($epkey === 'documents' && $method === 'getDocumentsListByElement') {
					$output = $this->projectDocumentList($output, (string) ($args['modulepart'] ?? ''));
				}
				if ($epkey === 'documents' && $method === 'getDocumentsListByDirectory') {
					$output = $this->projectDirectoryList($output, (string) ($args['modulepart'] ?? ''));
				}
				if ($receiveTransaction) {
					if (!$this->db->commit()) {
						throw new RuntimeException($langs->transnoentitiesnoconv('AISupplierReceiptTransactionFailed'));
					}
				}
			} catch (Throwable $e) {
				if ($receiveTransaction) {
					$this->db->rollback();
				}
				$code = (int) $e->getCode();
				$message = $e->getMessage();
				if ($message === '') {
					// Core throws bare RestException(403) in places: give the model
					// something to reason on instead of an empty string.
					$message = 'Access denied or resource error (HTTP '.($code > 0 ? $code : 500).').';
				}
				if (strpos($message, 'Error when validating parameter sqlfilters') === 0) {
					// The API's own wording ("Bad syntax of the search string: ...")
					// shows the user a query they never wrote: say what went wrong
					// and what to do instead.
					global $langs;
					dol_syslog(get_class($this).'::execute '.$name.' '.$message, LOG_WARNING);
					$langs->load('other');
					$message = $langs->transnoentitiesnoconv('AIBadSearchFilter');
				} elseif (in_array($code, array(401, 403, 404), true)) {
					// The API answers in English ("Workstation not found"): show the
					// user a message in their language, the API wording goes to the log.
					global $langs;
					dol_syslog(get_class($this).'::execute '.$name.' '.$message, LOG_DEBUG);
					$langs->loadLangs(array('main', 'errors'));
					// A 403 that explains itself (e.g. PHP code of a website page changed) becomes the error, so the caller can correct its call.
					if ($code == 403 && $e->getMessage() !== '' && !preg_match('/^(Forbidden|Access not allowed)/i', $e->getMessage())) {
						$message = $e->getMessage();
					} else {
						$message = $langs->transnoentitiesnoconv($code == 404 ? 'ErrorRecordNotFound' : 'NotEnoughPermissions');
					}
				}
				$output = [
					"error" => $message,
					"http_status" => ($code > 0 ? $code : 500)
				];
				// The API answers 404 for an object with no files: that is an empty
				// list, unless the object itself does not exist. For a download,
				// 404 means the file itself is missing: keep the error.
				if ($epkey === 'documents' && $method === 'getDocumentsListByElement' && $code == 404 && $this->documentObjectExists($args)) {
					$output = [];
				}
			}
			$printed = ob_get_clean();
			if ($printed !== '' && $printed !== false) {
				dol_syslog(get_class($this).'::execute '.$name.' printed output: '.dol_trunc(strip_tags($printed), 200), LOG_WARNING);
			}
		}

		// A record read that came back empty is no record.
		if (!empty($methodmeta['needs_id']) && is_array($output) && !isset($output['error']) && empty($output['id'])) {
			$output = array('error' => (string) $methodmeta['needs_id'], 'http_status' => 404);
		}

		// withLines=false on a method returning the lines anyway: they are removed here.
		$withlines = $args['withLines'] ?? true;
		if (!is_bool($withlines)) {
			$withlines = !in_array(dol_strtolower(trim((string) $withlines)), array('false', '0', 'no', ''), true);
		}
		if (!empty($methodmeta['with_lines']) && !$withlines) {
			$methodmeta['drop_fields'] = array_merge((array) ($methodmeta['drop_fields'] ?? array()), array('lines'));
		}
		// A list the REST method does not bound, and fields that stay on the server.
		if (is_array($output) && !isset($output['error']) && (!empty($methodmeta['max_items']) || !empty($methodmeta['drop_fields']))) {
			$output = $this->shapeReadOutput($output, $methodmeta);
		}

		// Extrafields flagged as personal data (GDPR) must not reach an AI provider,
		// when the privacy protection of the AI module is enabled (any level).
		// The element type of an endpoint of an external module is not known: the
		// extrafields flagged on any element type are dropped.
		$elementForExtrafields = $this->extrafieldsElementForEndpoint($epkey);
		if ($elementForExtrafields === '') {
			$elementForExtrafields = '*';
		}
		if (getDolGlobalInt('AI_PRIVACY_REDACTION', 0) && empty($writemeta['compact_result'])) {
			require_once DOL_DOCUMENT_ROOT.'/ai/lib/ai.lib.php';
			$output = aiStripPersonalExtrafields($this->db, $output, $elementForExtrafields);
		}

		// Restore the caller's context (single exit point).
		DolibarrApiAccess::$user = $saveduserapi;
		if ($saveduserglobal !== null) {
			$GLOBALS['user'] = $saveduserglobal;
		}

		return $output;
	}

	/**
	 * Endpoint and method a bridge tool calls, for a page that shows the tool to
	 * a person (the palette of the chat) under a plain name.
	 *
	 * @param  string $name Tool name.
	 * @return array{endpoint:string,method:string,suffix:string,label:string}|null Route, or null when the name is not a bridge tool.
	 */
	public function toolRoute(string $name)
	{
		$this->getDefinitions();
		if (isset(self::MERGED_TOOLS[$name])) {
			// A merge of the status changes of one endpoint: the endpoint, the
			// merged tool names what happens to it.
			if (!empty(self::MERGED_TOOLS[$name]['statuses'])) {
				$endpoint = (string) self::MERGED_TOOLS[$name]['endpoint'];

				return array(
					'endpoint' => $endpoint,
					'method' => '',
					'suffix' => (string) substr($name, strlen('api_'.$endpoint.'_')),
					'label' => (string) ($this->enrichments[$endpoint]['label'] ?? $endpoint)
				);
			}
			return array('endpoint' => 'objects', 'method' => self::MERGED_TOOLS[$name]['method'], 'suffix' => self::MERGED_TOOLS[$name]['suffix'], 'label' => 'objects');
		}
		if (empty($this->routes[$name])) {
			return null;
		}
		$tmparray = $this->routes[$name];
		$key = $tmparray[0];
		$method = $tmparray[1];

		return array(
			'endpoint' => (string) $key,
			'method' => (string) $method,
			'suffix' => (string) substr($name, strlen('api_'.$key.'_')),
			'label' => (string) ($this->enrichments[$key]['label'] ?? ($this->endpoints[$this->enrichments[$key]['endpoint'] ?? $key]['label'] ?? $key))
		);
	}

	/**
	 * REST API route a bridge tool calls (e.g. 'GET /websites/pages/{pageid}'), read from the @url tag
	 * of the API method, or from the Restler convention for index/get/post/put/delete.
	 *
	 * @param  string $name Tool name.
	 * @return string       HTTP verb and path, or '' when the tool calls no identifiable API route (generic tool...).
	 */
	public function toolApiUrl(string $name)
	{
		$found = $this->toolApiMethod($name);
		if ($found === null) {
			return '';
		}
		$epkey = $found[0];
		$method = $found[1];
		$rm = $found[2];
		if (preg_match('/@url\s+(GET|POST|PUT|PATCH|DELETE)\s+(\S*)/i', (string) $rm->getDocComment(), $reg)) {
			$path = trim($reg[2], '/');
			return dol_strtoupper($reg[1]).' /'.$epkey.($path !== '' ? '/'.$path : '');
		}
		$conventions = array('index' => 'GET', 'get' => 'GET {id}', 'post' => 'POST', 'put' => 'PUT {id}', 'delete' => 'DELETE {id}');
		if (isset($conventions[$method])) {
			$parts = explode(' ', $conventions[$method]);
			return $parts[0].' /'.$epkey.(isset($parts[1]) ? '/'.$parts[1] : '');
		}
		// Restler auto routing: verb prefix + rest of the method name in lower case (postNewMessage => POST newmessage)
		if (preg_match('/^(get|post|put|patch|delete)([A-Z]\w*)$/', $method, $reg)) {
			return dol_strtoupper($reg[1]).' /'.$epkey.'/'.dol_strtolower($reg[2]);
		}

		return '';
	}

	/**
	 * Rights the REST API method of a bridge tool tests, read from its source code: the checks
	 * "if (!DolibarrApiAccess::$user->hasRight(...)) { throw" of the method and of the methods of its class it calls.
	 *
	 * @param  string $name Tool name.
	 * @return array<int,array<int,string>> Rights triples found, empty when none can be identified (generic tool...).
	 */
	public function toolApiRights(string $name)
	{
		$found = $this->toolApiMethod($name);
		if ($found === null) {
			return array();
		}
		$class = $found[2]->getDeclaringClass();

		$rights = array();
		$todo = array($found[2]);
		$done = array();
		while (!empty($todo)) {
			$rm = array_shift($todo);
			$file = (string) $rm->getFileName();
			if (isset($done[$rm->getName()]) || $file === '') {
				continue;
			}
			$done[$rm->getName()] = 1;
			if (!isset($this->apiSourceCache[$file])) {
				$this->apiSourceCache[$file] = (array) file($file);
			}
			$src = implode('', array_slice($this->apiSourceCache[$file], $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));

			preg_match_all('/if\s*\(\s*!\s*DolibarrApiAccess::\$user->hasRight\(\s*[\'"]([\w@]+)[\'"]\s*,\s*[\'"](\w+)[\'"]\s*(?:,\s*[\'"](\w*)[\'"]\s*)?\)\s*\)\s*\{\s*throw\b/', $src, $regs, PREG_SET_ORDER);
			foreach ($regs as $reg) {
				$triple = empty($reg[3]) ? array($reg[1], $reg[2]) : array($reg[1], $reg[2], $reg[3]);
				$rights[implode('/', $triple)] = $triple;
			}
			// Follow the methods of the class called by the API method itself (get() calls _fetch() that tests the right)
			if (count($done) == 1 && preg_match_all('/\$this->(\w+)\(/', $src, $calls)) {
				foreach (array_unique($calls[1]) as $callee) {
					if ($class->hasMethod($callee)) {
						$todo[] = $class->getMethod($callee);
					}
				}
			}
		}

		return array_values($rights);
	}

	/**
	 * REST API method a bridge tool calls.
	 *
	 * @param  string $name Tool name.
	 * @return array{0:string,1:string,2:ReflectionMethod}|null Endpoint key, method name and its reflection, or null when the tool calls no identifiable API method.
	 */
	private function toolApiMethod(string $name)
	{
		$this->getDefinitions();	// ensure routes are built
		if (empty($this->routes[$name])) {
			return null;
		}
		$tmparray = $this->routes[$name];
		$key = $tmparray[0];
		$method = $tmparray[1];
		$epkey = (string) ($this->enrichments[$key]['endpoint'] ?? $key);
		if (empty($this->endpoints[$epkey]) || !$this->resolveEndpointClass($epkey)) {
			return null;
		}
		// With definitions read from the cache, the class name is known but its file (and the API base classes) are not loaded yet
		$this->loadApiRuntime();
		require_once $this->endpoints[$epkey]['path'];
		if (!method_exists($this->endpoints[$epkey]['class'], $method)) {
			return null;
		}

		return array($epkey, $method, new ReflectionMethod($this->endpoints[$epkey]['class'], $method));
	}
}
