<?php
/* Copyright (C) 2026		Jon Bendtsen			<jon.bendtsen@jonb.dk>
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
 * or see https://www.gnu.org/
 */

/**
 *      \file       test/phpunit/ApiColumnValidationTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test of the shared DolibarrApi::checkSqlFiltersColumnsAgainstDb()
 *                  helper that probes sqlfilters columns against the real database with
 *                  zero-row SELECT queries.
 */

global $conf, $user, $langs, $db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Minimal concrete DolibarrApi used to expose the protected
 * checkSqlFiltersColumnsAgainstDb() method for direct testing. It overrides the
 * heavy Restler-based constructor: the helper under test only relies on
 * $this->db (provided by the base class), so a plain instance with the
 * test database handler is enough.
 */
class ApiColumnValidationTestInstance extends DolibarrApi
{
	/**
	 * Constructor (only sets the database handler of the base class)
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
	}
}


/**
 * Class ApiColumnValidationTest
 *
 * Tests of DolibarrApi::checkSqlFiltersColumnsAgainstDb(): it must return ''
 * when every alias.column reference of a sqlfilters string exists in the real
 * tables mapped to each alias (verified with a zero-row SELECT probe), and
 * return the database error message naming the offending column otherwise. Aliases not present in the map
 * are ignored, and an unexpected probe failure must not block (fail open).
 * The sqlfilters probe runs only when API_CHECK_DB_COLUMNS_AT_EACH_CALL is set, so setUp() sets it.
 *
 * Unlike the previous in-code-definition variant, this probe needs a live
 * database connection, which the PHPUnit test setup provides in $db.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ApiColumnValidationTest extends CommonClassTest
{
	/**
	 * @var ApiColumnValidationTestInstance API instance used for the calls
	 */
	private $api;

	/**
	 * Init test
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;

		parent::setUp();

		// The sqlfilters probe is done only when this option is set
		$conf->global->API_CHECK_DB_COLUMNS_AT_EACH_CALL = 1;

		$this->api = new ApiColumnValidationTestInstance();
	}

	/**
	 * End test
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		unset($conf->global->API_CHECK_DB_COLUMNS_AT_EACH_CALL);

		parent::tearDown();
	}


	/**
	 * Without API_CHECK_DB_COLUMNS_AT_EACH_CALL, the sqlfilters probe is skipped and returns ''
	 * even for an unknown column (the error is then reported by the main query).
	 *
	 * @return void
	 */
	public function testDisabledCheckReturnsEmpty()
	{
		global $conf;

		unset($conf->global->API_CHECK_DB_COLUMNS_AT_EACH_CALL);

		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(t.nosuchcolumn:=:'1')", array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * A valid column of the mapped table returns '' (no error).
	 *
	 * @return void
	 */
	public function testValidColumnReturnsEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(t.rowid:=:'1')", array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * An unknown column of a mapped table returns the database error message
	 * naming the offending column (the message syntax depends on the database driver).
	 *
	 * @return void
	 */
	public function testUnknownColumnReturnsMessage()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(t.nosuchcolumn:=:'1')", array('t' => 'product'))
		);

		$this->assertNotSame('', $result);
		$this->assertStringContainsString('t.nosuchcolumn', $result);
	}

	/**
	 * Several clauses are validated: one unknown column is enough to fail.
	 *
	 * @return void
	 */
	public function testMixedFiltersWithUnknownColumnFail()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("((t.ref:like:'X%') and (t.nosuchcolumn:=:'1'))", array('t' => 'product'))
		);

		$this->assertNotSame('', $result);
		$this->assertStringContainsString('Unknown column: ', $result);
		$this->assertStringContainsString('t.nosuchcolumn', $result);
	}

	/**
	 * The extrafields alias (ef, joined by API list endpoints) is probed on
	 * its own table: an unknown extrafield column fails with its alias named.
	 *
	 * @return void
	 */
	public function testAliasMapForExtrafieldsTable()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(ef.nosuchcolumn:=:'1')", array('t' => 'product', 'ef' => 'product_extrafields'))
		);

		$this->assertNotSame('', $result);
		$this->assertStringContainsString('ef.nosuchcolumn', $result);
	}

	/**
	 * An alias that is not in the map is ignored: the checker must not probe
	 * tables this endpoint does not manage.
	 *
	 * @return void
	 */
	public function testUnmappedAliasIsIgnored()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(zzz.nosuchcolumn:=:'1')", array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * A filter with no alias.column reference at all returns '' without any probe.
	 *
	 * @return void
	 */
	public function testFilterWithoutColumnReferencesReturnsEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array('(1:=:1)', array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * Several columns of the same alias are probed with one single query and
	 * all pass when they exist.
	 *
	 * @return void
	 */
	public function testMultipleValidColumnsOfSameAliasReturnEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("((t.ref:like:'X%') and (t.label:like:'Y%'))", array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * A mapped table that does not exist makes the probe fail with an
	 * unexpected error: the helper must fail open and return ''.
	 *
	 * @return void
	 */
	public function testUnexpectedProbeFailureFailsOpen()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSqlFiltersColumnsAgainstDb',
			array("(t.rowid:=:'1')", array('t' => 'table_that_does_not_exist_anywhere'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * A valid sortfield column of the mapped table returns '' (no error).
	 *
	 * @return void
	 */
	public function testSortFieldValidColumnReturnsEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.rowid', array('t' => 'product'))
		);

		$this->assertSame('', $result);
	}

	/**
	 * An unknown sortfield column returns the database error message naming
	 * the offending column (the message syntax depends on the database driver).
	 *
	 * @return void
	 */
	public function testSortFieldUnknownColumnReturnsMessage()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.nosuchcolumn', array('t' => 'product'))
		);

		$this->assertNotSame('', $result);
		$this->assertStringContainsString('t.nosuchcolumn', $result);
	}

	/**
	 * A comma separated sortfield is validated as a whole: one unknown
	 * column among valid ones is enough to fail.
	 *
	 * @return void
	 */
	public function testSortFieldMixedColumnsWithUnknownColumnFail()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.ref, t.nosuchcolumn', array('t' => 'product'))
		);

		$this->assertNotSame('', $result);
		$this->assertStringContainsString('t.nosuchcolumn', $result);
	}

	/**
	 * Sortfield entries on an alias not in the map can never be honored by
	 * the query and are reported as client errors.
	 *
	 * @return void
	 */
	public function testSortFieldUnmappedAliasReturnsMessage()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.ref, zzz.nosuchcolumn', array('t' => 'product'))
		);

		$this->assertSame("Unknown column 'zzz.nosuchcolumn'", $result);
	}

	/**
	 * A malformed sortfield entry (no alias.column form) can never be
	 * honored by the query and is reported as a client error.
	 *
	 * @return void
	 */
	public function testSortFieldMalformedEntryReturnsMessage()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.ref, garbage-with-no-dot', array('t' => 'product'))
		);

		$this->assertSame("Unknown column 'garbage-with-no-dot'", $result);
	}

	/**
	 * A mapped table that does not exist makes the sortfield probe fail
	 * with an unexpected error: the helper must fail open and return ''.
	 *
	 * @return void
	 */
	public function testSortFieldUnexpectedProbeFailureFailsOpen()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'checkSortFieldColumnsAgainstDb',
			array('t.rowid', array('t' => 'table_that_does_not_exist_anywhere'))
		);

		$this->assertSame('', $result);
	}
}
