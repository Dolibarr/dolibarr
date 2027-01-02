<?php
/* Copyright (C) 2026   Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2026	Nick Fragoulis
 * Copyright (C) 2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026	Jose Martinez			<jose.martinez@pichinov.com>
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
 * \file    htdocs/ai/class/mcp.class.php
 * \ingroup ai
 * \brief   File of class to handle MCP (Model Context Protocol).
 */

require_once DOL_DOCUMENT_ROOT . "/ai/class/mcptool.class.php";

/**
 * Class to handle MCP (Model Context Protocol).
 *
 * This class is responsible for discovering, loading, and executing tools that implement
 * the Model Context Protocol. It supports both native tools from the ai/tools directory
 * and external tools registered via hooks.
 *
 * Context-aware: pass McpHandler::CTX_ASSISTANT (default) or McpHandler::CTX_MCP_SERVER
 * to the constructor so that the correct allow-list constant is applied.
 */
class McpHandler
{
	const CTX_ASSISTANT = 'assistant';

	const CTX_MCP_SERVER = 'mcp_server';

	/** @var DoliDB Database handler */
	private $db;

	/** @var User User object */
	private $user;

	/** @var Conf Configuration object */
	private $conf;

	/**
	 * @var McpTool[] Array of loaded tool instances, keyed by their base filename or class name.
	 */
	public $loadedTools = [];

	/**
	 * @var McpTool[] Associative array mapping tool *names* (from schema) to their instances.
	 * This provides O(1) lookup for execution.
	 */
	public $toolsByName = [];


	/**
	 * The active tool context. Determines which allow-list constant is read.
	 * @var string
	 */
	private $toolcontext;

	/**
	 * Constructor.
	 *
	 * @param DoliDB    $db      Database handler object
	 * @param User      $user    User object
	 * @param Conf|null $conf_obj	Configuration object. Falls back to global $conf when null.
	 * @param string    $toolcontext Pass McpHandler::CTX_ASSISTANT or McpHandler::CTX_MCP_SERVER.
	 *                               Defaults to CTX_ASSISTANT when empty.
	 */
	public function __construct($db, $user, $conf_obj = null, $toolcontext = '')
	{
		$this->db = $db;
		$this->user = $user;

		if ($conf_obj === null) {
			global $conf;
			$conf_obj = $conf;
		}
		$this->conf = $conf_obj;

		$this->toolcontext = (!empty($toolcontext)) ? $toolcontext : self::CTX_ASSISTANT;
	}

	/**
	 * Returns true if the given tool instance declares itself as a system tool.
	 *
	 * Detection is entirely delegated to the tool class via isSystem() — no tool
	 * names are hardcoded here. Any tool class that overrides isSystem() returning
	 * true is treated as a system tool automatically.
	 *
	 * @param McpTool $toolInstance The tool instance to evaluate.
	 * @return bool
	 */
	private function isSystemTool($toolInstance)
	{
		return (method_exists($toolInstance, 'isSystem') && $toolInstance->isSystem());
	}

	/**
	 * Returns the configured allow-list for the current context as an array of
	 * tool names.
	 *
	 * Logic:
	 *   constant not set / empty string → no restriction → returns array()
	 *   constant = 'NONE'               → all blocked    → returns array('__blocked__')
	 *   otherwise                       → returns the list of allowed names
	 *
	 * The sentinel '__blocked__' will never match any real tool name so
	 * in_array() checks against it always return false.
	 *
	 * @return string[]
	 */
	private function getAllowedToolsList()
	{
		if ($this->toolcontext === self::CTX_MCP_SERVER) {
			$constName = 'AI_MCP_SERVER_ALLOWED_TOOLS';
		} else {
			$constName = 'AI_ASSISTANT_ALLOWED_TOOLS';
		}

		$raw = getDolGlobalString($constName);		// Return the list (separated by coma) of all enabled tools

		if ($raw === '') {
			// Constant not yet configured — allow everything
			return array();
		}

		if ($raw === 'NONE') {
			// Admin explicitly disabled all tools via the preset button
			return array('__blocked__');
		}

		return array_values(array_filter(array_map('trim', explode(',', $raw))));
	}

	/**
	 * Resolves a raw allow-list constant value into an explicit PHP array of tool names.
	 *
	 * @param string   $raw                Raw value of the constant from getDolGlobalString().
	 * @param string[] $allDiscoveredTools Full list of all non-system tool names discovered.
	 * @return string[] Explicit list of currently allowed tool names.
	 */
	public static function resolveAllowList($raw, $allDiscoveredTools)
	{
		if ($raw === '') {
			// Not yet configured → implicitly all tools are allowed
			return $allDiscoveredTools;
		}
		if ($raw === 'NONE') {
			// Admin explicitly disabled everything
			return array();
		}
		// Explicit list stored by a previous save
		return array_values(array_filter(array_map('trim', explode(',', $raw))));
	}


	/**
	 * Load all available MCP tools.
	 *
	 * This method scans the ai/tools directory for native tools and executes the
	 * 'addMcpTools' hook to allow external modules to register their own tools.
	 * This fill array ->loadedTools and ->toolsByName
	 *
	 * @return void
	 */
	public function loadTools()
	{
		$this->loadNativeTools();		// Tools found into directory ai/tools/
		$this->loadExternalTools();		// Tools provided by external module and hook addMcpTools
	}

	/**
	 * Load native tools from the specific tools directory.
	 *
	 * Scans the ai/tools/ directory for PHP files. It validates the file paths
	 * for security, attempts to load the corresponding class (following the
	 * convention "Tool" + PascalCase filename), and registers the tool if it
	 * is a valid instance of McpTool.
	 *
	 * @return void
	 */
	private function loadNativeTools()
	{
		$toolsDir = DOL_DOCUMENT_ROOT . '/ai/tools/';
		if (!is_dir($toolsDir)) {
			dol_syslog('[McpHandler] MCP tools directory not found: ' . $toolsDir, LOG_INFO);
			return;
		}

		$files = glob($toolsDir . '*.php');
		foreach ($files as $file) {
			try {
				// Validate the file path before inclusion
				$realFilePath = realpath($file);
				if ($realFilePath === false || strpos($realFilePath, realpath($toolsDir)) !== 0) {
					dol_syslog('[McpHandler] Attempted to load tool outside of allowed directory: ' . $file, LOG_WARNING);
					continue;
				}

				require_once $realFilePath;

				$basename = basename($file, '.class.php');
				$className = 'Tool' . str_replace(' ', '', ucwords(str_replace('_', ' ', $basename)));

				if (!class_exists($className)) {
					dol_syslog("[McpHandler] Tool class '{$className}' not found in file '{$file}'.", LOG_WARNING);
					continue;
				}

				$toolInstance = new $className($this->db, $this->user, $this->conf);

				if ($toolInstance instanceof McpTool) {
					// When the API bridge is on, it replaces the other native tools (they would
					// duplicate what the API endpoints already offer). System tools are kept
					// because parse_intent.php needs them to drive the conversation.
					if (!in_array($basename, ['api_bridge', 'coffeemaker', 'conversation', 'email_cleaner', 'navigation'])
						&& !$this->isSystemTool($toolInstance)) {
						continue;
					}
					// Easter egg tool family is loaded only when its hidden option is set
					if ($basename == 'coffeemaker' && !getDolGlobalInt('AI_COFFEE_EASTER_EGG')) {
						continue;
					}
					// The EmailCollector AI cleaner tools are loaded only when their option is set
					if ($basename == 'email_cleaner' && (!isModEnabled('emailcollector') || !getDolGlobalInt('AI_EMAILCLEANER_ENABLED'))) {
						continue;
					}
					$this->registerTool($basename, $toolInstance);
				} else {
					dol_syslog("[McpHandler] Tool class '{$className}' does not extend McpTool.", LOG_ERR);
				}
			} catch (\Throwable $e) {
				dol_syslog("[McpHandler] Failed to load tool from file '{$file}': " . $e->getMessage(), LOG_ERR);
			}
		}
	}
	/**
	 * Loads external tools registered via the 'addMcpTools' hook.
	 *
	 * Initializes the HookManager for the 'aimcp' context and executes the
	 * 'addMcpTools' hook. It expects modules to populate the result array
	 * with arrays containing valid McpTool instances.
	 *
	 * @return void
	 */
	private function loadExternalTools()
	{
		global $hookmanager;
		if (!is_object($hookmanager)) {
			require_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($this->db);
		}

		$hookmanager->initHooks(['aimcp']);

		$parameters = ['db' => $this->db, 'user' => $this->user, 'conf' => $this->conf];
		$action = '';

		try {
			$hookmanager->executeHooks('addMcpTools', $parameters, $this, $action);

			if (!is_array($hookmanager->resArray)) {
				return;
			}

			foreach ($hookmanager->resArray as $moduleTools) {
				if ($moduleTools instanceof McpTool) {
					// Tolerance: a module that set results = array($tool)
					// instead of array(array($tool)) still works - the
					// HookManager flattens results into resArray, so bare
					// instances are the natural mistake to make.
					$this->registerTool(get_class($moduleTools), $moduleTools);
					continue;
				}
				if (!is_array($moduleTools)) {
					continue;
				}
				foreach ($moduleTools as $toolInstance) {
					if ($toolInstance instanceof McpTool) {
						$this->registerTool(get_class($toolInstance), $toolInstance);
					} else {
						dol_syslog('[McpHandler] A module provided a tool that is not an instance of McpTool.', LOG_WARNING);
					}
				}
			}
		} catch (\Throwable $e) {
			dol_syslog('[McpHandler] Error during \'addMcpTools\' hook execution: ' . $e->getMessage(), LOG_ERR);
		}
	}

	/**
	 * Helper method to register a tool instance and populate lookup arrays.
	 *
	 * @param string   $key          A unique key for the tool (e.g., filename or class name).
	 * @param McpTool  $toolInstance The instantiated tool object.
	 *
	 * @return void
	 */
	private function registerTool(string $key, McpTool $toolInstance)
	{
		$this->loadedTools[$key] = $toolInstance;

		// Populate the lookup map
		foreach ($toolInstance->getDefinitions() as $def) {
			if (isset($def['name'])) {
				if (isset($this->toolsByName[$def['name']])) {
					dol_syslog(
						"[McpHandler] Tool name conflict: '{$def['name']}' is already registered by '" . get_class($this->toolsByName[$def['name']]) . "'. Skipping registration from '" . get_class($toolInstance) . "'.",
						LOG_WARNING
					);
				} else {
					$this->toolsByName[$def['name']] = $toolInstance;
				}
			}
		}
		dol_syslog('[McpHandler] Successfully registered MCP tool: ' . get_class($toolInstance), LOG_INFO);
	}

	/**
	 * Returns the full schema of every loaded tool with no allow-list filtering.
	 * Adds is_system and class_name metadata needed by admin/configure_tools.php.
	 *
	 * Must not be called from any user-facing entry point — admin use only.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getToolsSchemaUnfiltered()
	{
		$schema = array();

		foreach ($this->loadedTools as $tool) {
			$isSystem  = $this->isSystemTool($tool);
			$className = get_class($tool);

			foreach ($tool->getDefinitions() as $def) {
				$def['is_system']  = $isSystem;
				$def['class_name'] = $className;
				if (empty($def['categories'])) {
					$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
				}
				if (!empty($def['inputSchema']) && is_array($def['inputSchema'])) {
					$def['inputSchema'] = self::normalizeInputSchema($def['inputSchema']);
				}
				$schema[] = $def;
			}
		}

		return $schema;
	}

	/**
	 * Returns the schema of all tools permitted in the current context.
	 *
	 * System tools (isSystem() = true) are always included and tagged with
	 * is_system = true so callers can identify and exclude them from the schema
	 * sent to the LLM (system tools are parse_intent.php infrastructure —
	 * they must never be called directly by the model).
	 *
	 * All other tools are filtered against the tool context allow-list.
	 *
	 * @return array<int, array<string, mixed>> Array of tool schemas
	 */
	public function getToolsSchema(): array
	{
		$allowed = $this->getAllowedToolsList();	// Return list of "allowed" tools for the current context $this->toolcontext (Chat or MCP)
		$schema  = [];

		foreach ($this->loadedTools as $tool) {
			$isSystem = $this->isSystemTool($tool);

			foreach ($tool->getDefinitions() as $def) {
				$name = isset($def['name']) ? $def['name'] : '';

				if (!empty($def['inputSchema']) && is_array($def['inputSchema'])) {
					$def['inputSchema'] = self::normalizeInputSchema($def['inputSchema']);
				}

				if ($isSystem) {
					// Always include system tools but tag them so parse_intent.php
					// can strip them from $toolsForLLM while keeping them available
					// for the validation check (executeTool must still be able to
					// run respond_to_user, ask_for_clarification, etc.).
					$def['is_system']  = true;
					if (empty($def['categories'])) {
						$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
					}
					$schema[] = $def;
					continue;
				}

				$def['is_system'] = false;

				// Same rule as getToolsSchemaForLLM(): this is what tools/list on the
				// MCP server returns, so a caller must not be offered what it cannot run.
				if ($this->checkToolRights($tool, $name) !== '') {
					continue;
				}

				if (empty($allowed)) {
					// No restriction configured — include everything
					if (empty($def['categories'])) {
						$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
					}
					$schema[] = $def;
					continue;
				}

				if (in_array($name, $allowed, true)) {
					if (empty($def['categories'])) {
						$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
					}
					$schema[] = $def;
				}
				// Not in $allowed — silently omitted; LLM never sees this tool
			}
		}

		return $schema;
	}

	/**
	 * Returns the schema of tools permitted in the current context, with system
	 * tools completely excluded. This is the exact list sent to the LLM.
	 *
	 * System tools (ask_for_confirmation, respond_to_user, etc.) must NEVER be
	 * visible to the model. If the LLM sees ask_for_confirmation in its schema
	 * it will call it directly with wrong arguments instead of the real action
	 * tool, causing an infinite confirmation loop on the client side.
	 *
	 * parse_intent.php uses this method to build $toolsForLLM, and keeps
	 * getToolsSchema() separately only for the post-LLM validation step
	 * (where system tools must still be accepted as valid responses).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getToolsSchemaForLLM()
	{
		$allowed = $this->getAllowedToolsList();
		$schema  = array();

		foreach ($this->loadedTools as $tool) {
			// Check isSystem() class method first (requires conversation.class.php
			// to implement it). This is the preferred path for future extensibility.
			if ($this->isSystemTool($tool)) {
				continue;
			}

			foreach ($tool->getDefinitions() as $def) {
				$name = isset($def['name']) ? $def['name'] : '';

				if (!empty($def['inputSchema']) && is_array($def['inputSchema'])) {
					$def['inputSchema'] = self::normalizeInputSchema($def['inputSchema']);
				}

				// Check is_system flag in the definition array itself.
				// This is set directly in conversation.class.php getDefinitions()
				// and works even if the isSystem() class method is not yet deployed.
				if (!empty($def['is_system'])) {
					continue;
				}

				// Do not advertise what this user cannot run.
				if ($this->checkToolRights($tool, $name) !== '') {
					continue;
				}

				if (empty($allowed)) {
					// No restriction configured — include everything
					if (empty($def['categories'])) {
						$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
					}
					$schema[] = $def;
					continue;
				}

				if (in_array($name, $allowed, true)) {
					if (empty($def['categories'])) {
						$def['categories'] = $tool->getCategories();	// class-level fallback; a tool may set finer per-definition categories
					}
					$schema[] = $def;
				}
			}
		}

		return $schema;
	}

	/**
	 * Return the list of tools that were filtered out of getToolsSchemaForLLM(),
	 * with the reason why each was excluded. Used to build a helpful message
	 * when the LLM claims a capability is missing: the tool may exist but be
	 * denied by rights or by the allow-list setup.
	 *
	 * @return array<string, string> Map of tool name => reason ('rights:module/perm' or 'allowlist')
	 */
	public function getFilteredOutToolsInfo(): array
	{
		$allowed = $this->getAllowedToolsList();
		$filtered = array();

		foreach ($this->loadedTools as $tool) {
			if ($this->isSystemTool($tool)) {
				continue;
			}

			foreach ($tool->getDefinitions() as $def) {
				$name = isset($def['name']) ? $def['name'] : '';
				if ($name === '' || !empty($def['is_system'])) {
					continue;
				}

				$missingRight = $this->checkToolRights($tool, $name);
				if ($missingRight !== '') {
					$filtered[$name] = 'rights:'.$missingRight;
					continue;
				}

				if (!empty($allowed) && !in_array($name, $allowed, true)) {
					$filtered[$name] = 'allowlist';
				}
			}
		}

		return $filtered;
	}

	/**
	 * Normalize a tool input schema to ensure broad compatibility with LLM
	 * function-calling APIs (e.g. Google Gemini, Claude, OpenAI).
	 *
	 * Delegates to McpTool::normalizeInputSchema().
	 *
	 * @param array<string, mixed> $schema Input schema to normalize
	 * @return array<string, mixed> Normalized input schema
	 */
	public static function normalizeInputSchema(array $schema): array
	{
		return McpTool::normalizeInputSchema($schema);
	}

	/**
	 * Check that the arguments a model sent have the scalar types of the tool schema.
	 * A one-value list (["ACME"]) is unwrapped and an empty one removed. A 'string' may stand for a PHP array
	 * (ToolApiBridge::docTypeToJson()), so only an integer, number or boolean refuses a longer list, and objects are kept.
	 *
	 * @param array<string,mixed> $args   Arguments sent by the model
	 * @param array<string,mixed> $schema Input schema of the tool
	 * @return array{args:array<string,mixed>,error:string} Arguments to run with, or the error to return
	 */
	public static function checkArgumentTypes(array $args, array $schema): array
	{
		foreach ((array) ($schema['properties'] ?? array()) as $name => $property) {
			$type = is_array($property) ? ($property['type'] ?? '') : '';
			if (!in_array($type, array('string', 'integer', 'number', 'boolean'), true) || !isset($args[$name]) || !is_array($args[$name])) {
				continue;
			}
			$values = array_values($args[$name]);
			if ($values !== $args[$name]) {
				continue;	// An object ({"product_ref": ...}) is left to the tool
			}
			if (count($values) === 0) {
				unset($args[$name]);
			} elseif (count($values) === 1 && is_scalar($values[0])) {
				$args[$name] = $values[0];
			} elseif ($type !== 'string') {
				return array('args' => $args, 'error' => "Argument '".$name."' must be a ".$type.", not a list or an object.");
			}
		}

		return array('args' => $args, 'error' => '');
	}

	/**
	 * Tell whether a tool exists in this tool context but the acting user lacks a right it declares.
	 *
	 * @param string $toolName Tool name.
	 * @return bool True if the tool exists but the acting user lacks a right it declares.
	 */
	public function isToolDeniedByRights(string $toolName): bool
	{
		if (!isset($this->toolsByName[$toolName]) || $this->isSystemTool($this->toolsByName[$toolName])) {
			return false;
		}
		$allowed = $this->getAllowedToolsList();
		if (!empty($allowed) && !in_array($toolName, $allowed, true)) {
			return false;
		}
		$missingRight = $this->checkToolRights($this->toolsByName[$toolName], $toolName);

		return $missingRight !== '' && $missingRight !== 'undeclared';
	}

	/**
	 * Check the rights a tool declared for the acting user.
	 *
	 * @param McpTool $tool     Tool instance.
	 * @param string  $toolName Tool being checked.
	 * @return string '' when allowed, otherwise the missing right as "module/perm".
	 */
	private function checkToolRights($tool, $toolName)
	{
		if ($this->isSystemTool($tool)) {
			return '';
		}

		$declared = method_exists($tool, 'getRequiredRights') ? $tool->getRequiredRights($toolName) : McpTool::RIGHTS_UNDECLARED;

		if ($declared === McpTool::RIGHTS_ENFORCED_DOWNSTREAM) {
			return '';	// REST API classes check DolibarrApiAccess::$user themselves
		}
		if ($declared === McpTool::RIGHTS_UNDECLARED) {
			dol_syslog("[McpHandler] Tool '".$toolName."' declares no rights: denied.", LOG_WARNING);

			return 'undeclared';
		}
		foreach ((array) $declared as $right) {
			$right = (array) $right;
			$module = isset($right[0]) ? $right[0] : '';
			$perm = isset($right[1]) ? $right[1] : '';
			$subperm = isset($right[2]) ? $right[2] : '';
			if ($module === '' || !$this->user->hasRight($module, $perm, $subperm)) {
				return $module.'/'.$perm.($subperm !== '' ? '/'.$subperm : '');
			}
		}

		return '';
	}
	/**
	 * Stop a write until it is confirmed, on the MCP multi-round-trip pattern.
	 *
	 * Returns null when the call may proceed: the tool writes nothing, or the
	 * caller presented a valid confirmation. Otherwise returns what the caller
	 * gets instead of the write.
	 *
	 * @param McpTool $tool     Tool instance.
	 * @param string  $toolName Tool being executed.
	 * @param array<string,mixed> $args Arguments, carrying requestState on the second leg.
	 * @return array<string,mixed>|null Response to return, or null to proceed.
	 */
	private function checkWriteConfirmation($tool, $toolName, array $args)
	{
		if (!method_exists($tool, 'writeConfirmationPreview')) {
			return null;
		}
		$preview = (string) $tool->writeConfirmationPreview($toolName, $args);
		if ($preview === McpTool::NO_WRITE) {
			return null;	// read tool
		}

		// A write bound to fail is refused before the user is asked to approve it.
		if (method_exists($tool, 'writePrecheck')) {
			$refused = (string) $tool->writePrecheck($toolName, $args);
			if ($refused !== '') {
				return array('error' => $refused);
			}
		}

		require_once DOL_DOCUMENT_ROOT.'/ai/class/writeconfirmation.class.php';
		$gate = new AiWriteConfirmation($this->db);

		// The confirmation binds what the write will do — arguments normalized
		// with their resolved targets — not just what the caller sent. A tool
		// without writeConfirmationArgs() keeps binding the arguments as received.
		$boundargs = method_exists($tool, 'writeConfirmationArgs') ? $tool->writeConfirmationArgs($toolName, $args) : $args;

		$state = isset($args['requestState']) ? (string) $args['requestState'] : '';
		if ($state !== '') {
			if ($gate->consume($this->user, $toolName, $boundargs, $state)) {
				return null;	// confirmed: the write runs
			}

			return array('error' => $gate->error);
		}

		$issued = $gate->issue($this->user, $toolName, $boundargs, $preview);
		if ($issued === '') {
			return array('error' => $gate->error);
		}

		return array(
			'resultType' => 'input_required',
			'inputRequests' => array(
				array(
					'type' => 'confirmation',
					// The chat shows the sentence as HTML, an MCP client as text:
					// no "&rarr;" or "&euro;" there, and accented names as written.
					'prompt' => ($this->toolcontext === self::CTX_MCP_SERVER) ? dol_html_entity_decode($preview, ENT_QUOTES | ENT_HTML5) : $preview
				)
			),
			'requestState' => $issued
		);
	}

	/**
	 * Execute a specific tool by its name.
	 *
	 * Enforces the tool context allow-list as a second gate so that even a crafted
	 * direct request cannot run a tool that was disabled in the admin UI.
	 *
	 * @param string               $toolName The name of the tool to execute.
	 * @param array<string, mixed> $args     The arguments to pass to the tool.
	 *
	 * @return array<string, mixed> The result of the tool execution or an error array.
	 */
	public function executeTool(string $toolName, array $args): array
	{
		if (!isset($this->toolsByName[$toolName])) {
			// LLMs routinely emit near-miss tool names (create_invoice for
			// create_customer_invoice). Recover when the real name is
			// UNAMBIGUOUS: same action verb (segment before the first '_')
			// and every underscore token of the requested name appears in the
			// candidate. Exactly one match executes (logged); zero or several
			// keep the clean error - never guess between candidates.
			$reqTokens = explode('_', dol_strtolower($toolName));
			$verb = $reqTokens[0];
			$candidates = array();
			foreach (array_keys($this->toolsByName) as $realName) {
				if (strpos($realName, $verb.'_') !== 0 || $this->isSystemTool($this->toolsByName[$realName])) {
					continue;
				}
				$realTokens = explode('_', $realName);
				if (!array_diff($reqTokens, $realTokens)) {
					$candidates[] = $realName;
				}
			}
			if (count($candidates) === 1) {
				dol_syslog("[McpHandler] Tool name '".$toolName."' recovered to '".$candidates[0]."'.", LOG_INFO);
				$toolName = $candidates[0];
			} else {
				return ["error" => "Tool '{$toolName}' not found."];
			}
		}

		$toolInstance = $this->toolsByName[$toolName];

		// enforce tool context allow-list (system tools always pass through)
		if (!$this->isSystemTool($toolInstance)) {
			$allowed = $this->getAllowedToolsList();

			if (!empty($allowed) && !in_array($toolName, $allowed, true)) {
				dol_syslog(
					"[McpHandler] Blocked execution of tool '$toolName' in tool context '{$this->toolcontext}' (not in allow-list).",
					LOG_WARNING
				);
				return array('error' => "Tool '" . $toolName . "' is not available in this tool context.");
			}
		} elseif ($this->toolcontext === self::CTX_MCP_SERVER) {
			// The system tools are the answer channels of the chat of Dolibarr. They are not
			// listed to an MCP client, so they are not run for it either.
			dol_syslog("[McpHandler] Blocked execution of system tool '$toolName' in tool context '{$this->toolcontext}'.", LOG_WARNING);
			return array('error' => "Tool '" . $toolName . "' is not available in this tool context.");
		}

		// A tool may receive the reference of a file attached to the chat ('@attachment1')
		// instead of its content. The assistant endpoint (execute_tool.php) resolves it before
		// calling this method, but an MCP client does not, and a reference that reaches this
		// point unresolved would be written as the literal content (a corrupted file of a
		// dozen bytes). Resolve it when the attachment is known, refuse the call otherwise.
		if (!function_exists('ai_attachment_resolve_args')) {
			require_once DOL_DOCUMENT_ROOT . '/ai/lib/ai.lib.php';
		}
		$attachmenterror = '';
		$resolvedargs = ai_attachment_resolve_args($args, $attachmenterror);
		if ($resolvedargs === false) {
			dol_syslog("[McpHandler] Blocked execution of tool '$toolName': " . $attachmenterror, LOG_WARNING);
			return array('error' => $attachmenterror);
		}
		$args = $resolvedargs;

		// execute
		try {
			dol_syslog('[McpHandler] Executing tool \'' . $toolName . '\' with args: ' . json_encode($args), LOG_INFO);
			$missingRight = $this->checkToolRights($toolInstance, $toolName);
			if ($missingRight !== '') {
				return array('error' => ($missingRight === 'undeclared')
					? "Tool '".$toolName."' cannot run: it declares no required rights."
					: "Permission denied: '".$toolName."' requires the right ".$missingRight.".");
			}

			foreach ($toolInstance->getDefinitions() as $def) {
				if (($def['name'] ?? '') === $toolName) {
					$checked = self::checkArgumentTypes($args, (array) ($def['inputSchema'] ?? $def['parameters'] ?? array()));
					if ($checked['error'] !== '') {
						return array('error' => $checked['error']);
					}
					$args = $checked['args'];
					break;
				}
			}

			// Writes do not execute on the first call: the caller gets a preview and
			// a confirmation state, and comes back with it. Reads are unaffected.
			$pending = $this->checkWriteConfirmation($toolInstance, $toolName, $args);
			if ($pending !== null) {
				return $pending;
			}

			$result = $toolInstance->execute($toolName, $args);
			dol_syslog('[McpHandler] Tool \'' . $toolName . '\' executed successfully.', LOG_INFO);
			return $result;
		} catch (\Throwable $e) {
			dol_syslog('[McpHandler] Error executing tool \'' . $toolName . '\': ' . $e->getMessage(), LOG_ERR);
			return ["error" => "An internal error occurred while executing the tool '{$toolName}'. Details have been logged."];
		}
	}
}
