<?php
/* Copyright (C) 2026 Dolibarr contributors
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
use Luracast\Restler\Scope;
use PHPUnit\Framework\TestCase;

if (!defined('DOL_DOCUMENT_ROOT')) {
	define('DOL_DOCUMENT_ROOT', dirname(__DIR__, 2).'/htdocs');
}
if (!defined('MAIN_DB_PREFIX')) {
	define('MAIN_DB_PREFIX', 'llx_');
}
if (!defined('LOG_DEBUG')) {
	define('LOG_DEBUG', 7);
}
if (!defined('LOG_ERR')) {
	define('LOG_ERR', 3);
}

require_once DOL_DOCUMENT_ROOT.'/includes/restler/framework/Luracast/Restler/Defaults.php';
require_once DOL_DOCUMENT_ROOT.'/includes/restler/framework/Luracast/Restler/Scope.php';
require_once DOL_DOCUMENT_ROOT.'/includes/restler/framework/Luracast/Restler/RestException.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api_setup.class.php';

if (!class_exists('DolibarrApiAccess')) {
	/**
	 * Minimal DolibarrApiAccess stub for standalone unit testing.
	 */
	class DolibarrApiAccess
	{
		/** @var object|null */
		public static $user;
	}
}

/**
 * In-memory stub DB for testing Setup extrafields REST endpoints without a live database.
 */
class ApiSetupExtrafieldsStubDb
{
	/** @var array<int, string> */
	public $queries = array();

	/** @var array<string, array<string, object>> */
	public $rows = array();

	/** @var bool */
	public $failIdLookup = false;

	/** @var bool */
	public $emptyIdLookup = false;

	/** @var string */
	public $lastError = '';

	/**
	 * Return database table prefix.
	 *
	 * @return string Table prefix
	 */
	public function prefix()
	{
		return MAIN_DB_PREFIX;
	}

	/**
	 * Escape a string for SQL.
	 *
	 * @param string $str Input string
	 * @return string Escaped string
	 */
	public function escape($str)
	{
		return addslashes((string) $str);
	}

	/**
	 * Sanitize an identifier string.
	 *
	 * @param string $str Input string
	 * @return string Sanitized string
	 */
	public function sanitize($str)
	{
		return preg_replace('/[^a-zA-Z0-9_]/', '', (string) $str);
	}

	/**
	 * Free a query result handle.
	 *
	 * @param mixed $resql Query result handle
	 * @return void
	 */
	public function free($resql = null)
	{
	}

	/**
	 * Format a timestamp as an SQL datetime string.
	 *
	 * @param int $ts Unix timestamp
	 * @return string Formatted datetime
	 */
	public function idate($ts)
	{
		return gmdate('Y-m-d H:i:s', (int) $ts);
	}

	/**
	 * Return last database error message.
	 *
	 * @return string Last error message
	 */
	public function lasterror()
	{
		return $this->lastError;
	}

	/**
	 * Return last database error code.
	 *
	 * @return string Last error code
	 */
	public function lasterrno()
	{
		return '';
	}

	/**
	 * Begin a stub transaction.
	 *
	 * @return int Always 1
	 */
	public function begin()
	{
		return 1;
	}

	/**
	 * Commit a stub transaction.
	 *
	 * @return int Always 1
	 */
	public function commit()
	{
		return 1;
	}

	/**
	 * Roll back a stub transaction.
	 *
	 * @return int Always 1
	 */
	public function rollback()
	{
		return 1;
	}

	/**
	 * Stub DDL add field operation.
	 *
	 * @param string $table Table name
	 * @param string $field Field name
	 * @param array<string, mixed> $desc Field descriptor
	 * @return int Always 1
	 */
	public function DDLAddField($table, $field, $desc)
	{
		return 1;
	}

	/**
	 * Stub DDL update field operation.
	 *
	 * @param string $table Table name
	 * @param string $field Field name
	 * @param array<string, mixed> $desc Field descriptor
	 * @return int Always 1
	 */
	public function DDLUpdateField($table, $field, $desc)
	{
		return 1;
	}

	/**
	 * Stub DDL drop field operation.
	 *
	 * @param string $table Table name
	 * @param string $field Field name
	 * @return int Always 1
	 */
	public function DDLDropField($table, $field)
	{
		return 1;
	}

	/**
	 * Execute a stub SQL query.
	 *
	 * @param string $sql SQL statement
	 * @return object|false Result object or false on simulated error
	 */
	public function query($sql)
	{
		$this->queries[] = $sql;

		if (preg_match('/^SELECT t\.rowid as id FROM /', $sql)) {
			if ($this->failIdLookup) {
				$this->lastError = 'Simulated SQL error';
				return false;
			}
			if ($this->emptyIdLookup) {
				return (object) array('rows' => array(), 'pos' => 0);
			}
			if (preg_match("/WHERE elementtype = '([^']+)' AND name = '([^']+)'/", $sql, $m)) {
				$key = $m[1].':'.$m[2];
				if (isset($this->rows[$key])) {
					return (object) array('rows' => array((object) array('id' => $this->rows[$key]->rowid)), 'pos' => 0);
				}
			}
			return (object) array('rows' => array(), 'pos' => 0);
		}

		if (preg_match('/^SELECT rowid, name, label, type,/', $sql)) {
			$matched = array();
			$et = null;
			$nm = null;
			if (preg_match("/WHERE elementtype = '([^']+)'/", $sql, $m)) {
				$et = $m[1];
			}
			if (preg_match("/AND name = '([^']+)'/", $sql, $m)) {
				$nm = $m[1];
			}
			foreach ($this->rows as $row) {
				if ($et !== null && $row->elementtype !== $et) {
					continue;
				}
				if ($nm !== null && $row->name !== $nm) {
					continue;
				}
				$matched[] = $row;
			}
			return (object) array('rows' => $matched, 'pos' => 0);
		}

		if (preg_match('/^INSERT INTO .*extrafields\s*\(([^)]+)\)\s*VALUES\s*\((.+)\)$/is', $sql, $m)) {
			$cols = array_map('trim', explode(',', $m[1]));
			$vals = str_getcsv($m[2], ',', "'", '\\');
			$map = array();
			foreach ($cols as $idx => $col) {
				if (isset($vals[$idx])) {
					$map[$col] = trim($vals[$idx]);
				}
			}
			if (!empty($map['name']) && !empty($map['elementtype'])) {
				$key = $map['elementtype'].':'.$map['name'];
				$this->rows[$key] = (object) array(
					'rowid' => 42,
					'name' => $map['name'],
					'entity' => isset($map['entity']) ? (int) $map['entity'] : 1,
					'label' => isset($map['label']) ? $map['label'] : '',
					'type' => isset($map['type']) ? $map['type'] : '',
					'size' => isset($map['size']) ? $map['size'] : '',
					'elementtype' => $map['elementtype'],
					'fieldunique' => 0,
					'fieldrequired' => 0,
					'param' => '',
					'pos' => 0,
					'alwayseditable' => 0,
					'emptyonclone' => 0,
					'perms' => '',
					'langs' => '',
					'list' => '-1',
					'printable' => 0,
					'showintooltip' => 0,
					'totalizable' => 0,
					'fielddefault' => '',
					'fieldcomputed' => '',
					'enabled' => '1',
					'help' => '',
					'aiprompt' => '',
					'css' => '',
					'cssview' => '',
					'csslist' => '',
					'personal_data' => 0,
					'module' => '',
				);
			}
			return (object) array('rows' => array(), 'pos' => 0);
		}

		return (object) array('rows' => array(), 'pos' => 0);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Return number of rows in a stub result object.
	 *
	 * @param object $resql Stub result object
	 * @return int Number of rows
	 */
	public function num_rows($resql)
	{
		return count($resql->rows);
	}

	/**
	 * Fetch the next row object from a stub result set.
	 *
	 * @param object $resql Stub result object
	 * @return object|false Next row object or false when exhausted
	 */
	public function fetch_object($resql)
	{
		if ($resql->pos >= count($resql->rows)) {
			return false;
		}
		return $resql->rows[$resql->pos++];
	}
	// phpcs:enable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
}

/**
 * Minimal Restler stub for unit testing.
 */
class ApiSetupExtrafieldsStubRestler
{
	/**
	 * Return registered Restler events.
	 *
	 * @return array<int, string> Empty event list
	 */
	public function getEvents()
	{
		return array();
	}
}

/**
 * Testable subclass exposing protected _checkValExtrafieldsForAPI().
 */
class TestableSetupApi extends Setup
{
	/**
	 * Construct testable Setup API with a stub database.
	 *
	 * @param object $stubDb Stub database handler
	 */
	public function __construct($stubDb)
	{
		$this->db = $stubDb;
	}

	/**
	 * Expose protected _checkValExtrafieldsForAPI() for unit testing.
	 *
	 * @param string $field Extrafield name
	 * @param mixed $value Value to sanitize
	 * @param object $object Target object
	 * @return mixed Sanitized value
	 */
	public function checkValExtrafields($field, $value, $object)
	{
		return $this->_checkValExtrafieldsForAPI($field, $value, $object);
	}
}

/**
 * Unit tests for /setup/extrafields POST, PUT and _checkValExtrafieldsForAPI() (issue #44851).
 */
class ApiSetupExtrafieldsTest extends TestCase
{
	/** @var ApiSetupExtrafieldsStubDb */
	private $stubDb;

	/** @var TestableSetupApi */
	private $api;

	/** @var mixed */
	private $prevUser;

	/** @var mixed */
	private $prevConf;

	/** @var mixed */
	private $prevGlobalUser;

	/**
	 * Set up test fixtures and global stubs.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $user;

		$this->prevUser = DolibarrApiAccess::$user;
		$this->prevConf = $conf;
		$this->prevGlobalUser = $user;

		$adminUser = (object) array('admin' => 1, 'entity' => 1, 'id' => 1);
		DolibarrApiAccess::$user = $adminUser;
		$user = $adminUser;
		$conf = (object) array('entity' => 1);

		Scope::set('Restler', new ApiSetupExtrafieldsStubRestler());

		$this->stubDb = new ApiSetupExtrafieldsStubDb();
		$this->api = new TestableSetupApi($this->stubDb);
	}

	/**
	 * Restore global state after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $user;

		DolibarrApiAccess::$user = $this->prevUser;
		$conf = $this->prevConf;
		$user = $this->prevGlobalUser;
	}

	/**
	 * Verify POST normalizes thirdparty alias and forwards trailing parameters.
	 *
	 * @return void
	 */
	public function testPostExtrafieldsNormalizesThirdpartyAliasAndPassesTrailingParams(): void
	{
		$id = $this->api->postExtrafields('myattr', 'thirdparty', array(
			'label' => 'My Attr',
			'type' => 'varchar',
			'size' => '100',
			'aiprompt' => 'Summarize this',
			'emptyonclone' => 1,
			'showintooltip' => 1,
			'personal_data' => 1,
		));

		$this->assertSame(42, $id);

		$insertQueries = array_values(array_filter($this->stubDb->queries, static function ($q) {
			return strpos($q, 'INSERT INTO') === 0;
		}));
		$this->assertNotEmpty($insertQueries);
		$insertSql = $insertQueries[0];
		$this->assertStringContainsString("'Summarize this', 1 , 1 , 1,", $insertSql);
	}

	/**
	 * Verify partial PUT preserves existing extrafield properties.
	 *
	 * @return void
	 */
	public function testPutExtrafieldsPartialBodyPreservesExistingProperties(): void
	{
		$this->stubDb->rows['societe:myattr'] = (object) array(
			'rowid' => 77,
			'name' => 'myattr',
			'entity' => 1,
			'label' => 'Original Label',
			'type' => 'varchar',
			'size' => '128',
			'elementtype' => 'societe',
			'fieldunique' => 0,
			'fieldrequired' => 1,
			'param' => '',
			'pos' => 55,
			'alwayseditable' => 1,
			'emptyonclone' => 1,
			'perms' => '$user->admin',
			'langs' => 'mymodule@mymodule',
			'list' => '1',
			'printable' => 1,
			'showintooltip' => 1,
			'totalizable' => 0,
			'fielddefault' => 'defval',
			'fieldcomputed' => '',
			'enabled' => '1',
			'help' => 'Helpful text',
			'aiprompt' => 'Existing prompt',
			'css' => '',
			'cssview' => '',
			'csslist' => '',
			'personal_data' => 1,
			'module' => '',
		);

		$id = $this->api->updateExtrafields('myattr', 'thirdparty', array(
			'label' => 'Updated Label',
		));

		$this->assertSame(42, $id);

		$insertQueries = array_values(array_filter($this->stubDb->queries, static function ($q) {
			return strpos($q, 'INSERT INTO') === 0;
		}));
		$this->assertNotEmpty($insertQueries);
		$insertSql = $insertQueries[0];
		$this->assertStringContainsString("'Updated Label'", $insertSql);
		$this->assertStringContainsString("'varchar'", $insertSql);
		$this->assertStringContainsString("'128'", $insertSql);
		$this->assertStringContainsString(" 55,", $insertSql);
		$this->assertStringContainsString("'Helpful text'", $insertSql);
		$this->assertStringContainsString("'Existing prompt', 1 , 1 , 1,", $insertSql);
	}

	/**
	 * Verify POST throws RestException 503 when ID lookup query fails.
	 *
	 * @return void
	 */
	public function testPostExtrafieldsThrowsRestExceptionOnIdLookupFailure(): void
	{
		$this->stubDb->failIdLookup = true;

		$this->expectException(RestException::class);
		$this->expectExceptionCode(503);

		$this->api->postExtrafields('myattr', 'societe', array(
			'label' => 'My Attr',
			'type' => 'varchar',
		));
	}

	/**
	 * Verify POST throws RestException 500 when ID lookup returns no rows.
	 *
	 * @return void
	 */
	public function testPostExtrafieldsThrowsRestExceptionWhenIdNotFound(): void
	{
		$this->stubDb->emptyIdLookup = true;

		$this->expectException(RestException::class);
		$this->expectExceptionCode(500);

		$this->api->postExtrafields('myattr', 'societe', array(
			'label' => 'My Attr',
			'type' => 'varchar',
		));
	}

	/**
	 * Verify _checkValExtrafieldsForAPI() strips options_ prefix before type lookup.
	 *
	 * @return void
	 */
	public function testCheckValExtrafieldsForApiHandlesOptionsPrefixIdentically(): void
	{
		global $extrafields;
		$prevExtrafields = $extrafields;
		try {
			$extrafields = (object) array(
				'attributes' => array(
					'societe' => array(
						'type' => array(
							'richnote' => 'html',
						),
					),
				),
			);
			$obj = (object) array('table_element' => 'societe');
			$input = '<b>hello</b>';

			$bare = $this->api->checkValExtrafields('richnote', $input, $obj);
			$prefixed = $this->api->checkValExtrafields('options_richnote', $input, $obj);

			$this->assertSame('<b>hello</b>', $bare);
			$this->assertSame($bare, $prefixed);
		} finally {
			$extrafields = $prevExtrafields;
		}
	}
}
