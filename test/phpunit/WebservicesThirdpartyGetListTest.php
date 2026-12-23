<?php
/* Copyright (C) 2026      Alex Castillo           <alex.castillog33@gmail.com>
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
 * \file       test/phpunit/WebservicesThirdpartyGetListTest.php
 * \ingroup    test
 * \brief      Unit tests for permission and external user checks in getListOfThirdParties()
 */

namespace DolibarrTestWebservicesThirdparty {
	if (!defined('MAIN_DB_PREFIX')) {
		define('MAIN_DB_PREFIX', 'llx_');
	}
	if (!defined('LOG_DEBUG')) {
		define('LOG_DEBUG', 7);
	}

	/**
	 * Minimal User stub for SOAP getListOfThirdParties tests.
	 */
	class FakeUser
	{
		public $socid = 0;
		public $rightsLoaded = false;
		private $canReadThirdparty = false;

		/**
		 * Constructor.
		 *
		 * @param bool $canReadThirdparty Whether the user has societe->lire permission
		 * @param int  $socid             Thirdparty ID for external users (0 for internal)
		 */
		public function __construct($canReadThirdparty, $socid = 0)
		{
			$this->canReadThirdparty = (bool) $canReadThirdparty;
			$this->socid = (int) $socid;
		}

		/**
		 * Mark user rights as loaded.
		 *
		 * @return void
		 */
		public function loadRights()
		{
			$this->rightsLoaded = true;
		}

		/**
		 * Check whether the user has a given permission.
		 *
		 * @param string $module Module name
		 * @param string $perm   Permission name
		 * @return bool
		 */
		public function hasRight($module, $perm)
		{
			return $module === 'societe' && $perm === 'lire' && $this->canReadThirdparty;
		}
	}

	/**
	 * Minimal ExtraFields stub for SOAP getListOfThirdParties tests.
	 */
	class ExtraFields
	{
		public $attributes = array();

		/**
		 * Constructor.
		 *
		 * @param object $db Database handler stub
		 */
		public function __construct($db)
		{
		}

		/**
		 * Fetch optional extrafield labels.
		 *
		 * @param string $elementtype Element type
		 * @param bool   $forceload   Force reload
		 * @return array
		 */
		public function fetch_name_optionals_label($elementtype, $forceload = false) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the ExtraFields method name.
		{
			return array();
		}
	}

	/**
	 * Minimal database handler stub recording executed SQL queries.
	 */
	class FakeDB
	{
		public $queries = array();
		public $rows = array();
		private $cursor = 0;

		/**
		 * Escape a string for SQL.
		 *
		 * @param string $str Input string
		 * @return string
		 */
		public function escape($str)
		{
			return addslashes((string) $str);
		}

		/**
		 * Record and execute a SQL query.
		 *
		 * @param string $sql SQL query string
		 * @return bool
		 */
		public function query($sql)
		{
			$this->queries[] = $sql;
			$this->cursor = 0;
			return true;
		}

		/**
		 * Return the number of stubbed result rows.
		 *
		 * @param mixed $resql Query result handle
		 * @return int
		 */
		public function num_rows($resql) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
		{
			return count($this->rows);
		}

		/**
		 * Fetch the next stubbed result row object.
		 *
		 * @param mixed $resql Query result handle
		 * @return object|null
		 */
		public function fetch_object($resql) // phpcs:ignore PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- Implements the DoliDB method name.
		{
			if ($this->cursor < count($this->rows)) {
				return $this->rows[$this->cursor++];
			}
			return null;
		}

		/**
		 * Return last error number.
		 *
		 * @return string
		 */
		public function lasterrno()
		{
			return '';
		}

		/**
		 * Return last error message.
		 *
		 * @return string
		 */
		public function lasterror()
		{
			return '';
		}
	}

	/**
	 * Shared test harness state for stubbed authentication.
	 */
	class TestHarness
	{
		/** @var FakeUser|null */
		public static $authUser = null;
	}

	/**
	 * No-op dol_syslog stub.
	 *
	 * @param string $message Log message
	 * @param int    $level   Log level
	 * @return void
	 */
	function dol_syslog($message, $level = 0)
	{
	}

	/**
	 * Stub check_authentication returning the configured FakeUser.
	 *
	 * @param array  $authentication Authentication parameters
	 * @param int    $error          Error counter
	 * @param string $errorcode      Error code
	 * @param string $errorlabel     Error label
	 * @return FakeUser|null
	 */
	function check_authentication($authentication, &$error, &$errorcode, &$errorlabel)
	{
		return TestHarness::$authUser;
	}
}

namespace {
	use DolibarrTestWebservicesThirdparty\FakeDB;
	use DolibarrTestWebservicesThirdparty\FakeUser;
	use DolibarrTestWebservicesThirdparty\TestHarness;

	/**
	 * Class WebservicesThirdpartyGetListTest
	 *
	 * @backupGlobals disabled
	 * @backupStaticAttributes disabled
	 */
	class WebservicesThirdpartyGetListTest extends \PHPUnit\Framework\TestCase
	{
		private static $loaded = false;

		/**
		 * Load getListOfThirdParties() into the test namespace once.
		 *
		 * @return void
		 */
		public static function setUpBeforeClass(): void
		{
			if (self::$loaded) {
				return;
			}
			$file = dirname(__FILE__).'/../../htdocs/webservices/server_thirdparty.php';
			$code = file_get_contents($file);
			$tokens = token_get_all($code);
			$fnCode = '';
			$capturing = false;
			$braceDepth = 0;
			$seenOpenBrace = false;

			for ($i = 0, $n = count($tokens); $i < $n; $i++) {
				$tok = $tokens[$i];
				if (!$capturing && is_array($tok) && $tok[0] === T_FUNCTION) {
					// Look ahead for function name
					$j = $i + 1;
					while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
						$j++;
					}
					if ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === 'getListOfThirdParties') {
						$capturing = true;
					}
				}
				if ($capturing) {
					$text = is_array($tok) ? $tok[1] : $tok;
					$fnCode .= $text;
					if ($text === '{') {
						$braceDepth++;
						$seenOpenBrace = true;
					} elseif ($text === '}') {
						$braceDepth--;
						if ($seenOpenBrace && $braceDepth === 0) {
							break;
						}
					}
				}
			}

			if ($fnCode === '') {
				self::fail('Could not extract getListOfThirdParties() from server_thirdparty.php');
			}

			eval('namespace DolibarrTestWebservicesThirdparty; '.$fnCode);
			self::$loaded = true;
		}

		/**
		 * Test that a user without societe->lire permission is denied.
		 *
		 * @return void
		 */
		public function testGetListOfThirdPartiesDeniesUserWithoutReadPermission(): void
		{
			global $db, $conf;
			$db = new FakeDB();
			$conf = new \stdClass();
			$conf->entity = 1;

			TestHarness::$authUser = new FakeUser(false, 0);

			$result = \DolibarrTestWebservicesThirdparty\getListOfThirdParties(
				array('login' => 'noperm', 'password' => 'secret', 'entity' => 1, 'dolibarrkey' => 'key'),
				array()
			);

			$this->assertSame('PERMISSION_DENIED', $result['result']['result_code']);
			$this->assertSame(array(), $result['thirdparties']);
			$this->assertCount(0, $db->queries, 'Database must not be queried when permission is denied');
		}

		/**
		 * Test that an external user is restricted to their own thirdparty.
		 *
		 * @return void
		 */
		public function testGetListOfThirdPartiesRestrictsExternalUserToOwnThirdParty(): void
		{
			global $db, $conf;
			$db = new FakeDB();
			$db->rows = array(
				(object) array(
					'socRowid' => 42,
					'ref' => 'External Corp',
					'ref_ext' => '',
					'address' => '',
					'zip' => '',
					'town' => '',
					'country' => '',
					'phone' => '',
					'fax' => '',
					'url' => '',
				),
			);
			$conf = new \stdClass();
			$conf->entity = 1;

			TestHarness::$authUser = new FakeUser(true, 42);

			$result = \DolibarrTestWebservicesThirdparty\getListOfThirdParties(
				array('login' => 'extuser', 'password' => 'secret', 'entity' => 1, 'dolibarrkey' => 'key'),
				array()
			);

			$this->assertSame('OK', $result['result']['result_code']);
			$this->assertCount(1, $db->queries);
			$this->assertStringContainsString('AND s.rowid = 42', $db->queries[0]);
		}

		/**
		 * Test that an internal user with societe->lire permission can list thirdparties.
		 *
		 * @return void
		 */
		public function testGetListOfThirdPartiesAllowsInternalUserWithReadPermission(): void
		{
			global $db, $conf;
			$db = new FakeDB();
			$db->rows = array(
				(object) array(
					'socRowid' => 1,
					'ref' => 'Alpha',
					'ref_ext' => '',
					'address' => '',
					'zip' => '',
					'town' => '',
					'country' => '',
					'phone' => '',
					'fax' => '',
					'url' => '',
				),
			);
			$conf = new \stdClass();
			$conf->entity = 1;

			TestHarness::$authUser = new FakeUser(true, 0);

			$result = \DolibarrTestWebservicesThirdparty\getListOfThirdParties(
				array('login' => 'internal', 'password' => 'secret', 'entity' => 1, 'dolibarrkey' => 'key'),
				array()
			);

			$this->assertSame('OK', $result['result']['result_code']);
			$this->assertCount(1, $result['thirdparties']);
			$this->assertStringNotContainsString('AND s.rowid =', $db->queries[0]);
		}
	}
}
