<?php
/* Copyright (C) 2026      Dolibarr Contributors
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

use PHPUnit\Framework\TestCase;

/**
 * Behavioral security tests for htdocs/compta/bank/line.php
 */
class BankLineSecurityTest extends TestCase
{
	/**
	 * Run htdocs/compta/bank/line.php in an isolated PHP subprocess with stubbed Dolibarr globals.
	 *
	 * @param array<string, mixed> $params   Request parameters (GETPOST/GETPOSTINT)
	 * @param array<string, mixed> $scenario Test scenario configuration
	 * @return array<string, mixed>          JSON-decoded trace from the subprocess
	 */
	private function runLinePhp(array $params, array $scenario): array
	{
		$linePhpPath = dirname(__DIR__, 2).'/htdocs/compta/bank/line.php';
		$code = file_get_contents($linePhpPath);
		$this->assertNotFalse($code, 'Failed to read htdocs/compta/bank/line.php');

		// Stop before the HTML view section unless testing view output
		$includeView = !empty($scenario['include_view']);
		if (!$includeView) {
			$viewMarker = "/*\n * View\n */";
			$pos = strpos($code, $viewMarker);
			$this->assertNotFalse($pos, 'Could not locate View section in line.php');
			$code = substr($code, 0, $pos);
		}

		// Strip opening <?php and replace require '../../main.inc.php' with our harness
		$code = preg_replace('/^<\?php\s*/', '', $code, 1);
		$code = preg_replace("/require\s+'\.\.\/\.\.\/main\.inc\.php';/", '', $code, 1);
		$code = preg_replace("/require_once\s+DOL_DOCUMENT_ROOT\.[^;]+;/", '', $code);

		$tmpFile = tempnam(sys_get_temp_dir(), 'dolibarr_line_test_');
		$this->assertNotFalse($tmpFile);

		$harness = <<<'PHP'
<?php
define('MAIN_DB_PREFIX', 'llx_');
define('DOL_DOCUMENT_ROOT', '/tmp');
define('DOL_URL_ROOT', '');
if (!defined('LOG_WARNING')) {
	define('LOG_WARNING', 4);
}
if (!defined('LOG_DEBUG')) {
	define('LOG_DEBUG', 7);
}

$__params = json_decode(getenv('TEST_PARAMS'), true);
$__scenario = json_decode(getenv('TEST_SCENARIO'), true);
$__trace = array(
	'events' => array(),
	'restrictedArea' => array(),
	'queries' => array(),
	'errors' => array(),
	'accessforbidden' => false,
);

function GETPOST($name, $check = '') {
	global $__params;
	if ($check === 'array') {
		return isset($__params[$name]) && is_array($__params[$name]) ? $__params[$name] : array();
	}
	return isset($__params[$name]) ? $__params[$name] : '';
}
function GETPOSTINT($name) {
	global $__params;
	return isset($__params[$name]) ? (int) $__params[$name] : 0;
}
function GETPOSTISSET($name) {
	global $__params;
	return array_key_exists($name, $__params);
}
function isModEnabled($mod) { return false; }
function dol_syslog($msg, $level = 0) {}
function dol_print_error($db = null) {}
function price2num($val) { return $val; }
function dol_mktime($h, $m, $s, $mo, $d, $y) { return 0; }
function dol_escape_htmltag($s, $no = 0) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function setEventMessages($mesg, $mesgs = null, $style = 'mesgs') {
	global $__trace;
	if ($style === 'errors') {
		$__trace['errors'][] = $mesg;
	}
}
function accessforbidden() {
	global $__trace;
	$__trace['accessforbidden'] = true;
	echo json_encode($__trace);
	exit(0);
}
function restrictedArea($user, $features, $objectid = 0, $tableandshare = '') {
	global $__trace;
	$__trace['events'][] = 'restrictedArea:'.((int) $objectid);
	$__trace['restrictedArea'][] = array('features' => $features, 'objectid' => (int) $objectid, 'table' => $tableandshare);
	return 1;
}

class FakeDB {
	public function begin() {}
	public function commit() {
		global $__trace;
		$__trace['events'][] = 'db::commit';
	}
	public function rollback() {
		global $__trace;
		$__trace['events'][] = 'db::rollback';
	}
	public function escape($s) { return addslashes((string) $s); }
	public function idate($t) { return '2026-01-01'; }
	public function query($sql) {
		global $__trace;
		$__trace['queries'][] = $sql;
		return true;
	}
	public function affected_rows($res) {
		global $__scenario;
		if (isset($__scenario['affected_rows'])) {
			return (int) $__scenario['affected_rows'];
		}
		return 1;
	}
}
class FakeLangs {
	public function loadLangs($arr) {}
	public function load($s) {}
	public function trans($s, $a = '') { return $s; }
	public function transnoentitiesnoconv($s) { return $s; }
}
class FakeUser {
	public $socid = 0;
	public function hasRight($mod, $perm) {
		global $__scenario;
		if (isset($__scenario['rights'][$perm])) {
			return (bool) $__scenario['rights'][$perm];
		}
		return true;
	}
}
class FakeHookManager {
	public $error = '';
	public $errors = array();
	public function initHooks($arr) {}
	public function executeHooks($action, $params, &$obj, &$act) { return 0; }
}
class FakeExtraFields {
	public function fetch_name_optionals_label($el) {}
	public function setOptionalsFromPost($a, $b, $c) {}
}
class Account {
	const TYPE_CASH = 2;
	public $id = 0;
	public $type = 1;
	public function __construct($db) {}
	public function fetch($id) {
		global $__scenario;
		$allowed = isset($__scenario['entity_accounts']) ? $__scenario['entity_accounts'] : array();
		if (in_array((int) $id, $allowed, true)) {
			$this->id = (int) $id;
			return 1;
		}
		$this->id = 0;
		return 0;
	}
}
class AccountLine {
	public $element = 'bank';
	public $id = 0;
	public $fk_account = 0;
	public $fk_type = 'VIR';
	public $rappro = 0;
	public $num_releve = '';
	public function __construct($db) {}
	public function fetch($id) {
		global $__scenario, $__trace;
		$__trace['events'][] = 'AccountLine::fetch:'.((int) $id);
		$lines = isset($__scenario['entity_lines']) ? $__scenario['entity_lines'] : array();
		if (isset($lines[(int) $id])) {
			$this->id = (int) $id;
			$this->fk_account = (int) $lines[(int) $id];
			return 1;
		}
		return 0;
	}
	public function getVentilExportCompta() { return 0; }
	public function insertExtraFields() {
		global $__trace;
		$__trace['events'][] = 'AccountLine::insertExtraFields';
		return 1;
	}
	public function call_trigger($name, $user) {
		global $__trace;
		$__trace['events'][] = 'AccountLine::call_trigger:'.$name;
		return 1;
	}
	public function hasValidTransferLink() { return true; }
}

$db = new FakeDB();
$langs = new FakeLangs();
$user = new FakeUser();
$hookmanager = new FakeHookManager();
$extrafields = new FakeExtraFields();
$conf = new stdClass();

PHP;

		$footer = "\necho json_encode(\$__trace);\n";
		file_put_contents($tmpFile, $harness.$code.$footer);

		$env = array(
			'TEST_PARAMS' => json_encode($params),
			'TEST_SCENARIO' => json_encode($scenario),
		);
		$descriptors = array(
			0 => array('pipe', 'r'),
			1 => array('pipe', 'w'),
			2 => array('pipe', 'w'),
		);
		$proc = proc_open(array(PHP_BINARY, $tmpFile), $descriptors, $pipes, null, $env);
		$this->assertIsResource($proc);
		fclose($pipes[0]);
		$stdout = stream_get_contents($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$exitCode = proc_close($proc);
		@unlink($tmpFile);

		$this->assertSame(0, $exitCode, "Subprocess failed: $stderr");
		$decoded = json_decode($stdout, true);
		$this->assertIsArray($decoded, "Invalid JSON output: $stdout (stderr: $stderr)");
		return $decoded;
	}

	/**
	 * restrictedArea() must be called after AccountLine::fetch() using the fetched line's fk_account,
	 * and an UPDATE with mismatched account param must be refused.
	 *
	 * @return void
	 */
	public function testUpdateRefusesMismatchedAccountAndChecksActualLineAccount(): void
	{
		$trace = $this->runLinePhp(
			array(
				'action' => 'update',
				'rowid' => 200,
				'account' => 10,
				'accountid' => 20,
				'label' => 'Tampered',
			),
			array(
				'entity_accounts' => array(10, 20),
				'entity_lines' => array(200 => 20),
			)
		);

		// fetch() must run before restrictedArea()
		$this->assertSame(
			array('AccountLine::fetch:200', 'restrictedArea:20'),
			array_slice($trace['events'], 0, 2),
			'restrictedArea() must run after AccountLine::fetch() against the line fk_account (20), not request account (10)'
		);

		// UPDATE on llx_bank must be refused when request account (10) != line fk_account (20)
		$bankUpdates = array_values(array_filter($trace['queries'], function ($sql) {
			return stripos($sql, 'UPDATE llx_bank') === 0;
		}));
		$this->assertSame(array(), $bankUpdates, 'UPDATE must not run when request account does not match line fk_account');
	}

	/**
	 * Cross-entity UPDATE (line not found in current entity) must never update a non-null fk_account row
	 * or execute follow-up category/extrafield/trigger mutations when 0 rows are affected.
	 *
	 * @return void
	 */
	public function testCrossEntityUpdateCannotTouchOtherEntityLine(): void
	{
		$trace = $this->runLinePhp(
			array(
				'action' => 'update',
				'rowid' => 300,
				'account' => 10,
				'accountid' => 10,
				'label' => 'CrossEntity',
				'custcats' => array(5),
			),
			array(
				'entity_accounts' => array(10),
				// rowid 300 belongs to entity 2, so fetch() in entity 1 returns 0 and UPDATE affects 0 rows
				'entity_lines' => array(),
				'affected_rows' => 0,
			)
		);

		$bankUpdates = array_values(array_filter($trace['queries'], function ($sql) {
			return stripos($sql, 'UPDATE llx_bank') === 0;
		}));
		foreach ($bankUpdates as $sql) {
			$this->assertStringContainsString(
				'fk_account IS NULL',
				$sql,
				'Fallback UPDATE when line was not fetched in current entity must restrict to NULL/0 fk_account'
			);
		}

		$categQueries = array_values(array_filter($trace['queries'], function ($sql) {
			return stripos($sql, 'category_bankline') !== false;
		}));
		$this->assertSame(array(), $categQueries, 'Category mutations must not run when fallback UPDATE affects 0 rows');
		$this->assertNotContains('AccountLine::insertExtraFields', $trace['events']);
		$this->assertNotContains('AccountLine::call_trigger:BANKACCOUNTLINE_MODIFY', $trace['events']);
		$this->assertContains('ErrorFailedToLoadBankAccount', $trace['errors']);
		$this->assertContains('db::rollback', $trace['events']);
	}

	/**
	 * Cross-entity reconciliation (setreconcile / num_releve) must be refused when line is not in current entity.
	 *
	 * @return void
	 */
	public function testCrossEntityReconcileIsRefused(): void
	{
		$trace = $this->runLinePhp(
			array(
				'action' => 'setreconcile',
				'rowid' => 300,
				'account' => 10,
				'num_rel' => '202601',
				'reconciled' => 1,
			),
			array(
				'entity_accounts' => array(10),
				'entity_lines' => array(),
			)
		);

		$bankUpdates = array_values(array_filter($trace['queries'], function ($sql) {
			return stripos($sql, 'UPDATE llx_bank') === 0;
		}));
		$this->assertSame(array(), $bankUpdates, 'Reconcile UPDATE must not run for a line not fetched in current entity');
	}

	/**
	 * Legitimate update of a line in the current entity succeeds and scopes WHERE by fk_account.
	 *
	 * @return void
	 */
	public function testLegitimateUpdateScopesWhereByFkAccount(): void
	{
		$trace = $this->runLinePhp(
			array(
				'action' => 'update',
				'rowid' => 100,
				'account' => 10,
				'accountid' => 11,
				'label' => 'Valid',
			),
			array(
				'entity_accounts' => array(10, 11),
				'entity_lines' => array(100 => 10),
			)
		);

		$bankUpdates = array_values(array_filter($trace['queries'], function ($sql) {
			return stripos($sql, 'UPDATE llx_bank') === 0;
		}));
		$this->assertCount(1, $bankUpdates);
		$this->assertStringContainsString('WHERE rowid = 100 AND fk_account = 10', $bankUpdates[0]);
	}

	/**
	 * Read-only output of emetteur must escape HTML to prevent XSS.
	 *
	 * @return void
	 */
	public function testReadOnlyEmetteurIsHtmlEscaped(): void
	{
		$linePhpPath = dirname(__DIR__, 2).'/htdocs/compta/bank/line.php';
		$code = file_get_contents($linePhpPath);
		$this->assertNotFalse($code);
		$this->assertFalse(
			strpos($code, "print '<td>'.\$objp->emetteur.'</td>';"),
			'Read-only emetteur output must be escaped with dol_escape_htmltag()'
		);
		$this->assertNotFalse(
			strpos($code, "print '<td>'.dol_escape_htmltag(\$objp->emetteur).'</td>';"),
			'Read-only emetteur output must use dol_escape_htmltag()'
		);
	}
}
