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
	 * The same write spelled two ways must bind the same confirmation: the
	 * gate hashes the normalized arguments — the resolved order, the resolved
	 * line, the canonical body — not the spelling the caller chose.
	 *
	 * @return void
	 */
	public function testConfirmationBindsTheResolvedWrite()
	{
		$bridge = new AiSupplierOrderLineBridgeFixture(null, new AiSupplierOrderLineUserFixture());

		$byid = $bridge->writeConfirmationArgs('api_supplier_orders_update_line', array('id' => 42, 'lineid' => 9, 'qty' => 3));
		$byref = $bridge->writeConfirmationArgs('api_supplier_orders_update_line', array('ref' => 'PO-42', 'line' => 1, 'request_data' => array('qty' => 3)));

		$this->assertSame($byid, $byref);
		$this->assertSame(42, $byid['id']);
		$this->assertSame(9, $byid['lineid']);
		$this->assertSame(array('qty' => 3.0), $byid['_body']);
	}

	/**
	 * "The order named PO-42" resolving to another record at confirmation
	 * time must change what is bound: a state confirmed on one rowid cannot
	 * run the write on another.
	 *
	 * @return void
	 */
	public function testConfirmationFollowsTheTargetTheNameResolves()
	{
		$bridge = new AiSupplierOrderLineBridgeFixture(null, new AiSupplierOrderLineUserFixture());

		$before = $bridge->writeConfirmationArgs('api_supplier_orders_update_line', array('ref' => 'PO-42', 'lineid' => 9, 'qty' => 3));
		$other = $bridge->sampleOrder();
		$other->id = 77;
		$bridge->order = $other;
		$after = $bridge->writeConfirmationArgs('api_supplier_orders_update_line', array('ref' => 'PO-42', 'lineid' => 9, 'qty' => 3));

		$this->assertNotSame($before, $after);
		$this->assertSame(77, $after['id']);
	}

	/**
	 * A payment without a date keeps the injected 'today' in the binding: the
	 * confirmation is refused when midnight lies between preview and answer.
	 * Only second-precision defaults (intervention _body.date) stay out.
	 *
	 * @return void
	 */
	public function testConfirmationBindsTheInjectedPaymentDay()
	{
		$bridge = new AiSupplierOrderLineBridgeFixture(new AiBridgeEmptyDbStub(), new AiSupplierOrderLineUserFixture());

		$bound = $bridge->writeConfirmationArgs('api_invoices_payment_create', array('id' => 42));

		$this->assertArrayHasKey('datepaye', $bound);
		$this->assertSame(dol_print_date(dol_now(), 'dayrfc'), $bound['datepaye']);
	}
}

/** Rights fixture. */
class AiSupplierOrderLineUserFixture
{
	/** @var int */
	public $id = 1;
	/** @var int */
	public $socid = 0;
	/** @var int */
	public $entity = 1;
	/** @var int */
	public $admin = 1;
	/** @var string */
	public $denied = '';

	/**
	 * @param string $module Module name.
	 * @param string $object Permission group.
	 * @param string $right Permission name.
	 * @return bool
	 */
	public function hasRight($module, $object, $right)
	{
		return $right !== $this->denied;
	}
}

/** Isolate record lookup and endpoint discovery, retaining bridge logic. */
class AiSupplierOrderLineBridgeFixture extends ToolApiBridge
{
	/** @var object|false|null */
	public $order;
	/** @var bool */
	public $allowAccess = true;

	/** @return object */
	public function sampleOrder()
	{
		return (object) array('id' => 42, 'ref' => 'PO-42', 'socid' => 0, 'status' => 0, 'lines' => array((object) array(
			'id' => 9, 'product_ref' => 'ROOM', 'product_label' => 'Overnight stay', 'desc' => 'Double room',
			'qty' => 2, 'subprice' => 50, 'remise_percent' => 0, 'tva_tx' => 10, 'vat_src_code' => 'KEEP',
			'multicurrency_subprice' => 45, 'fk_unit' => 0, 'total_ht' => 100
		)));
	}

	/**
	 * @param string $class Business class.
	 * @param int $id Order ID.
	 * @param string $ref Order reference.
	 * @return object|null
	 */
	protected function fetchRecord($class, $id, $ref = '')
	{
		if ($this->order === false || ($id != 42 && $ref !== 'PO-42')) {
			return null;
		}
		return $this->order ?? $this->sampleOrder();
	}

	/**
	 * @param array $access Access configuration.
	 * @param int $id Order ID.
	 * @return bool
	 */
	protected function canAccessWriteObject(array $access, $id)
	{
		return $this->allowAccess;
	}

	/** @return array */
	public function getDefinitions(): array
	{
		foreach (array('routes' => array('api_supplier_orders_update_line' => array('supplier_orders', 'putLine'), 'api_invoices_payment_create' => array('invoices', 'addPaymentDistributed')), 'endpoints' => array('supplier_orders' => array('path' => __FILE__, 'class' => AiSupplierOrderLineEndpointFixture::class), 'invoices' => array('path' => __FILE__, 'class' => AiSupplierOrderLineEndpointFixture::class))) as $name => $value) {
			$p = new ReflectionProperty(ToolApiBridge::class, $name);
			if (PHP_VERSION_ID < 80100) {
				$p->setAccessible(true);
			}
			$p->setValue($this, $value);
		}
		return array();
	}
}

/** Capture exactly what is delegated to REST. */
class AiSupplierOrderLineEndpointFixture
{
	/** @var array */
	public static $received = array();

	/**
	 * Update one line.
	 * @param int $id Order ID
	 * @param int $lineid Line ID
	 * @param array $request_data Partial changes
	 * @return array
	 */
	public function putLine($id, $lineid, $request_data = null)
	{
		self::$received = array('id' => $id, 'lineid' => $lineid, 'body' => $request_data);
		return array('id' => $lineid);
	}
}

/** Database stub answering with empty result sets. */
class AiBridgeEmptyDbStub
{
	/** @var string[] */
	public $queries = array();

	/**
	 * @param string $value Value to escape.
	 * @return string
	 */
	public function escape($value)
	{
		return addslashes($value);
	}

	/**
	 * @param string $table Table name without prefix.
	 * @return string
	 */
	public function prefix($table = '')
	{
		return 'llx_'.$table;
	}

	/**
	 * @param string $sql SQL statement.
	 * @return bool
	 */
	public function query($sql)
	{
		$this->queries[] = $sql;
		return true;
	}

	/**
	 * @param mixed $result Result of query().
	 * @return null
	 */
	public function fetch_object($result) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
	{
		return null;
	}

	/**
	 * @param mixed $result Result of query().
	 * @return int
	 */
	public function num_rows($result) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
	{
		return 0;
	}

	/**
	 * @param mixed $result Result of query().
	 * @return void
	 */
	public function free($result = null)
	{
	}
}
