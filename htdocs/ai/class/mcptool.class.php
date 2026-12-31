<?php
/* Copyright (C) 2026	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2026	Nick Fragoulis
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
 */

/**
 * \file    htdocs/ai/class/mcptool.class.php
 * \ingroup ai
 * \brief   File of class to manage MCP Tools.
 */

/**
 * Abstract base class for all MCP (Model Context Protocol) tools.
 *
 * All AI tools must extend this class. It provides a standard interface for defining
 * tool capabilities and executing them, along with common utility methods for interacting
 * with Dolibarr.
 */
abstract class McpTool
{
	const RIGHTS_ENFORCED_DOWNSTREAM = 'downstream';

	/**
	 * Default of getRequiredRights(): the class never declared anything, deny.
	 */
	const RIGHTS_UNDECLARED = 'undeclared';

	/**
	 * Returned by writeConfirmationPreview() when the tool writes nothing.
	 */
	const NO_WRITE = '';

	/** @var DoliDB Database handler */
	protected $db;

	/** @var User User object */
	protected $user;

	/** @var Conf Configuration object */
	protected $conf;

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db   Database handler object
	 * @param User   $user User object
	 * @param Conf   $conf Configuration object
	 */
	public function __construct($db, $user, $conf)
	{
		$this->db = $db;
		$this->user = $user;
		$this->conf = $conf;
	}

	/**
	 * Return the list of tools provided by this class.
	 *
	 * This method must be implemented by child classes to define their capabilities.
	 * It should return an array of tool definitions, typically in a JSON schema format.
	 *
	 * @return list<array<string, mixed>> Array of tool definitions.
	 */
	abstract public function getDefinitions(): array;

	/**
	 * Execute a specific tool.
	 *
	 * This method must be implemented by child classes to contain the logic for
	 * executing the tools defined in `getDefinitions`.
	 *
	 * @param string               $toolName The name of the tool to execute.
	 * @param array<string, mixed> $args     Associative array of arguments for the tool.
	 *
	 * @return mixed The result of the tool execution.
	 */
	abstract public function execute(string $toolName, array $args);

	/**
	 * Return categories this tool belongs to.
	 * Used by the intent parser to filter available tools.
	 *
	 * @return array<string> List of categories (e.g., ['billing', 'commercial'])
	 */
	public function getCategories(): array
	{
		return ['global']; // Default
	}

	/**
	 * Return true if this is a system/infrastructure tool that must always
	 * remain visible and executable regardless of the admin allow-list.
	 *
	 * The default is false. Override and return true in any tool class that
	 * provides core assistant communication functions (clarification,
	 * confirmation, responses, etc.).
	 *
	 * McpHandler calls this method at runtime — no tool names are hardcoded
	 * anywhere. Adding a new system tool class in the future requires only
	 * overriding this method in that class; no changes to McpHandler are needed.
	 *
	 * @return bool
	 */
	public function isSystem()
	{
		return false;
	}

	/**
	 * Rights the caller must hold to run a tool of this class.
	 *
	 * Returns a list of [module, permission, sub-permission] triples; all of
	 * them must hold. Three answers are meaningful:
	 *  - array()                            the tool reads no business data
	 *  - array(array('facture', 'lire'))    checked before the tool runs
	 *  - self::RIGHTS_ENFORCED_DOWNSTREAM   the callee checks (REST API classes)
	 *
	 * Tools that do not override this are denied: a caller authenticates as a
	 * real user since #40425, so a missing declaration must fail closed.
	 *
	 * @param string $toolName Tool being executed, for classes exposing several.
	 * @return array<int,array<int,string>>|string Triples, or RIGHTS_ENFORCED_DOWNSTREAM.
	 */
	public function getRequiredRights(string $toolName)
	{
		return self::RIGHTS_UNDECLARED;
	}
	/**
	 * Preview of what a call would write, or NO_WRITE for a read tool.
	 *
	 * A tool returning a preview does not execute on the first call: the handler
	 * answers with that text and a confirmation state, and runs the tool only when
	 * the caller comes back with it. The text is what a human is asked to approve,
	 * so it names the records and amounts involved rather than dumping arguments.
	 *
	 * @param string $toolName Tool that would run.
	 * @param array<string,mixed> $args Arguments it would run with.
	 * @return string Preview text, or self::NO_WRITE when nothing is written.
	 */
	public function writeConfirmationPreview(string $toolName, array $args)
	{
		return self::NO_WRITE;
	}

	/**
	 * Reason why a write cannot run at all, checked before any confirmation.
	 *
	 * A write bound to fail (target record missing, in a status that refuses the
	 * change, product not found) is refused here, so the user is not asked to
	 * approve something that would only fail afterwards.
	 *
	 * @param string $toolName Tool that would run.
	 * @param array<string,mixed> $args Arguments it would run with.
	 * @return string Error message, or '' when the write may proceed to confirmation.
	 */
	public function writePrecheck(string $toolName, array $args)
	{
		return '';
	}

	/**
	 * Canonical arguments a confirmation binds, so the gate hashes what the
	 * write does rather than the spelling the caller chose.
	 *
	 * The base returns the arguments unchanged: a tool that resolves names and
	 * references into rowids overrides it to bind the resolved write.
	 *
	 * @param string $toolName Tool that would run.
	 * @param array<string,mixed> $args Arguments as received.
	 * @return array<string,mixed> Arguments to bind.
	 */
	public function writeConfirmationArgs(string $toolName, array $args)
	{
		return $args;
	}

	/**
	 * Normalize a tool input schema to ensure broad compatibility with LLM
	 * function-calling APIs (e.g. Google Gemini, Claude, OpenAI).
	 *
	 * Gemini rejects schemas containing the JSON Schema "const" keyword with
	 * HTTP 400 (Invalid JSON payload received. Unknown name "const" ...).
	 * This method recursively converts "const": value to "enum": [value],
	 * infers missing "type" from the const value, and drops unsupported keywords.
	 *
	 * @param array<string, mixed> $schema Input schema to normalize
	 * @return array<string, mixed> Normalized input schema
	 */
	public static function normalizeInputSchema(array $schema): array
	{
		if (array_key_exists('const', $schema)) {
			$val = $schema['const'];
			if (!isset($schema['enum'])) {
				$schema['enum'] = is_array($val) ? array_values($val) : array($val);
			}
			if (empty($schema['type'])) {
				if (is_int($val)) {
					$schema['type'] = 'integer';
				} elseif (is_float($val)) {
					$schema['type'] = 'number';
				} elseif (is_bool($val)) {
					$schema['type'] = 'boolean';
				} elseif (is_string($val)) {
					$schema['type'] = 'string';
				} elseif (is_array($val)) {
					$schema['type'] = (array_keys($val) === range(0, count($val) - 1)) ? 'array' : 'object';
				}
			}
			unset($schema['const']);
		}

		// Drop keywords known to be rejected by strict LLM function-calling schemas
		unset($schema['$schema'], $schema['$id']);

		foreach ($schema as $key => $value) {
			if (is_array($value)) {
				$schema[$key] = self::normalizeInputSchema($value);
			}
		}

		return $schema;
	}
}
