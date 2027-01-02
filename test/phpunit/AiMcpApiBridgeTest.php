<?php
/* Copyright (C) 2026 Morgan Demoulin <morgan.demoulin@gmail.com>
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
 *      \file       test/phpunit/AiMcpApiBridgeTest.php
 *      \ingroup    test
 *      \brief      PHPUnit tests for the MCP API bridge (ai/tools/api_bridge.class.php):
 *                  translation of Restler's inline validation tags ({@min}, {@max},
 *                  {@choice}, {@pattern}) into JSON Schema constraints, and their
 *                  removal from the parameter descriptions sent to the model.
 */

global $conf,$user,$langs,$db,$mysoc;
//require_once 'PHPUnit/Autoload.php';
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/class/mcptool.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/tools/api_bridge.class.php';

if (empty($user->id) && is_object($db)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class AiMcpApiBridgeTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class AiMcpApiBridgeTest extends CommonClassTest
{
	/**
	 * Call the private tag lifter.
	 *
	 * The method has no public caller yet: every whitelisted parameter carrying
	 * a tag also carries a hand-written description that replaces the docblock,
	 * so the translation only starts running when an endpoint without hand
	 * written parameter docs is whitelisted. Reflection is what lets the guard
	 * be verified before that day rather than after.
	 *
	 * @param  string                $desc        Description as written in the docblock
	 * @param  string                $ptype       JSON Schema type of the parameter
	 * @param  array<string, mixed>  $constraints Filled with the constraints found
	 * @return string                             Description with the tags removed
	 */
	private function lift($desc, $ptype, &$constraints)
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);

		$method = new ReflectionMethod('ToolApiBridge', 'liftInlineTags');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		$args = array($desc, $ptype, &$constraints);

		return $method->invokeArgs($bridge, $args);
	}

	/**
	 * A description holding no tag must come back untouched.
	 *
	 * @return void
	 */
	public function testDescriptionWithoutTagIsUnchanged()
	{
		$constraints = array();
		$desc = "Sort field";

		$this->assertSame($desc, $this->lift($desc, 'string', $constraints));
		$this->assertSame(array(), $constraints);
	}

	/**
	 * The real case in the API today: {@pattern} on thirdparty_ids.
	 *
	 * @return void
	 */
	public function testPatternBecomesAConstraintAndLeavesTheText()
	{
		$constraints = array();
		$desc = $this->lift(
			"Thirdparty ids to filter orders of (example '1' or '1,2,3') {@pattern /^[0-9,]*$/i}",
			'string',
			$constraints
		);

		$this->assertSame("Thirdparty ids to filter orders of (example '1' or '1,2,3')", $desc);
		$this->assertSame('^[0-9,]*$', $constraints['pattern']);
	}

	/**
	 * A flag that changes what the regexp accepts cannot be carried to JSON
	 * Schema. Dropping the constraint is right; tightening it silently is not.
	 *
	 * @return void
	 */
	public function testPatternWithASemanticFlagIsDropped()
	{
		$constraints = array();
		$desc = $this->lift("Reference {@pattern /^ref-[a-z]+$/i}", 'string', $constraints);

		$this->assertSame("Reference", $desc);
		$this->assertArrayNotHasKey('pattern', $constraints);
	}

	/**
	 * {@min} and {@max} become numbers, not strings.
	 *
	 * @return void
	 */
	public function testMinAndMaxBecomeNumbers()
	{
		$constraints = array();
		$desc = $this->lift("Page number {@min 0} {@max 100}", 'integer', $constraints);

		$this->assertSame("Page number", $desc);
		$this->assertSame(0, $constraints['minimum']);
		$this->assertSame(100, $constraints['maximum']);
	}

	/**
	 * A numeric choice list on an integer parameter must not reach the model as
	 * strings: an enum of "0","1" would invite the wrong JSON type back.
	 *
	 * @return void
	 */
	public function testChoiceFollowsTheParameterType()
	{
		$constraints = array();
		$this->lift("Mode {@choice 0,1}", 'integer', $constraints);
		$this->assertSame(array(0, 1), $constraints['enum']);

		$constraints = array();
		$this->lift("Answer {@choice yes,no}", 'string', $constraints);
		$this->assertSame(array('yes', 'no'), $constraints['enum']);
	}

	/**
	 * Tags JSON Schema cannot express are still removed from the sentence:
	 * {@type} names a PHP class and {@from} names the HTTP source, neither of
	 * which means anything to a model calling the tool.
	 *
	 * @return void
	 */
	public function testUntranslatableTagsAreStrippedWithoutConstraint()
	{
		$constraints = array();
		$desc = $this->lift("Category object {@type Categorie} {@from body}", 'string', $constraints);

		$this->assertSame("Category object", $desc);
		$this->assertSame(array(), $constraints);
	}

	/**
	 * Build a minimal DB stub that records SQL queries and returns a single
	 * third party row only when the exact-match query checks name_alias.
	 *
	 * @return object
	 */
	private function makeNameAliasDbStub()
	{
		return new class {
			/** @var string[] */
			public $queries = array();

			/**
			 * @return string
			 */
			public function prefix()
			{
				return 'llx_';
			}

			/**
			 * @param  string $str Input string
			 * @return string
			 */
			public function escape($str)
			{
				return addslashes((string) $str);
			}

			/**
			 * @param  string $str Input string
			 * @return string
			 */
			public function escapeforlike($str)
			{
				return addslashes((string) $str);
			}

			/**
			 * @param  string $sql SQL query string
			 * @return array<int, object>
			 */
			public function query($sql)
			{
				$this->queries[] = $sql;
				if (strpos($sql, "name_alias = 'Anthropic'") !== false) {
					return array((object) array('rowid' => 42));
				}
				return array();
			}

			/**
			 * @param  array<int, object> $resql Query result handle
			 * @return int
			 */
			public function num_rows($resql) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
			{
				return is_array($resql) ? count($resql) : 0;
			}

			/**
			 * @param  array<int, object> $resql Query result handle
			 * @return object|null
			 */
			public function fetch_object($resql) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
			{
				return (is_array($resql) && isset($resql[0])) ? $resql[0] : null;
			}

			/**
			 * @param  mixed $resql Query result handle
			 * @return void
			 */
			public function free($resql)
			{
			}

			/**
			 * @return string
			 */
			public function lasterror()
			{
				return '';
			}
		};
	}

	/**
	 * Exact-match third party lookup in normaliseWriteArgs() must also search name_alias.
	 *
	 * @return void
	 */
	public function testNormaliseWriteArgsExactMatchSearchesNameAlias()
	{
		global $conf, $user;

		$fakeDb = $this->makeNameAliasDbStub();
		$bridge = new ToolApiBridge($fakeDb, $user, $conf);
		$fakeDb->queries = array();	// The constructor may run its own queries (social contribution types)

		$method = new ReflectionMethod('ToolApiBridge', 'normaliseWriteArgs');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		$result = $method->invoke($bridge, array('socid' => 'Anthropic'), array());

		$this->assertNotEmpty($fakeDb->queries);
		$this->assertStringContainsString("name_alias = 'Anthropic'", $fakeDb->queries[0]);
		$this->assertSame(42, $result['socid']);
	}

	/**
	 * Exact-match supplier lookup in resolveSupplierId() must also search name_alias.
	 *
	 * @return void
	 */
	public function testResolveSupplierIdExactMatchSearchesNameAlias()
	{
		global $conf, $user;

		$fakeDb = $this->makeNameAliasDbStub();
		$bridge = new ToolApiBridge($fakeDb, $user, $conf);
		$fakeDb->queries = array();	// The constructor may run its own queries (social contribution types)

		$method = new ReflectionMethod('ToolApiBridge', 'resolveSupplierId');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		$method->invoke($bridge, 'Anthropic');

		$this->assertNotEmpty($fakeDb->queries);
		$this->assertStringContainsString("name_alias = 'Anthropic'", $fakeDb->queries[0]);
	}

	/**
	 * Call the private default-projection helper.
	 *
	 * @param  array<string, mixed> $args Tool arguments
	 * @param  array<string, mixed> $meta Whitelist entry of the method
	 * @return array<string, mixed>       Arguments after defaulting
	 */
	private function applyDefaultProperties($args, $meta)
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);

		$method = new ReflectionMethod('ToolApiBridge', 'applyDefaultProperties');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		return $method->invoke($bridge, $args, $meta);
	}

	/**
	 * An explicit withLines=true must survive the compact default projection
	 * of a list tool, while withLines=false, an omitted withLines and an
	 * explicit properties choice keep the projection unchanged.
	 *
	 * @return void
	 */
	public function testExplicitWithLinesKeepsLinesInDefaultProperties()
	{
		$meta = array('default_properties' => 'id,ref,total_ht,total_tva,total_ttc');

		$result = $this->applyDefaultProperties(array('withLines' => true), $meta);
		$this->assertSame('id,ref,total_ht,total_tva,total_ttc,lines', $result['properties']);

		$result = $this->applyDefaultProperties(array('withLines' => 'true'), $meta);
		$this->assertSame('id,ref,total_ht,total_tva,total_ttc,lines', $result['properties']);

		$result = $this->applyDefaultProperties(array('withLines' => false), $meta);
		$this->assertSame('id,ref,total_ht,total_tva,total_ttc', $result['properties']);

		$result = $this->applyDefaultProperties(array(), $meta);
		$this->assertSame('id,ref,total_ht,total_tva,total_ttc', $result['properties']);

		$result = $this->applyDefaultProperties(array('withLines' => true, 'properties' => 'ref'), $meta);
		$this->assertSame('ref', $result['properties']);
	}

	/**
	 * The sqlfilters examples shown in tool descriptions must use columns
	 * that exist on the listed table, otherwise copying the example into a
	 * call is rejected by the same tool (issue #45076).
	 *
	 * @return void
	 */
	public function testSqlfiltersExamplesUseRealColumns()
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);
		$map = array();
		foreach ($bridge->getDefinitions() as $def) {
			if (!empty($def['name'])) {
				$map[$def['name']] = $def;
			}
		}

		if (isset($map['api_thirdparties_list'])) {
			$desc = $map['api_thirdparties_list']['description'];
			$this->assertStringContainsString("(t.name_alias:like:'%acme%')", $desc);
			$this->assertStringNotContainsString('t.alias_name', $desc);
			$this->assertStringContainsString('- t.town : string (thirdparty town)', $desc);
			$this->assertStringContainsString('- t.zip : string (thirdparty zip code)', $desc);
		}
		foreach (array('api_invoices_list', 'api_warehouses_list', 'api_stockmovements_list', 'api_users_list', 'api_projects_list', 'api_tasks_list') as $toolname) {
			if (!isset($map[$toolname]['inputSchema']['properties']['sqlfilters']['description'])) {
				continue;
			}
			$desc = $map[$toolname]['inputSchema']['properties']['sqlfilters']['description'];
			$this->assertStringNotContainsString('t.date_creation', $desc, $toolname.' sqlfilters example must not use the non-existent t.date_creation column');
		}
	}
}
