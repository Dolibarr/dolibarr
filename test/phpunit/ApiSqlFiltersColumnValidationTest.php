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
 *      \file       test/phpunit/ApiSqlFiltersColumnValidationTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test of the shared DolibarrApi::validateSqlFiltersColumns()
 *                  helper that rejects unknown columns in API sqlfilters parameters.
 */

global $conf, $user, $langs, $db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Minimal concrete DolibarrApi used to expose the protected
 * validateSqlFiltersColumns() method for direct testing. It overrides the
 * heavy Restler-based constructor: the helper under test only relies on
 * $this->db (provided by the base class), so a plain instance with the
 * test database handler is enough.
 */
class ApiSqlFiltersColumnValidationTestInstance extends DolibarrApi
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
 * Class ApiSqlFiltersColumnValidationTest
 *
 * Tests of DolibarrApi::validateSqlFiltersColumns(): it must return ''
 * when every alias.column reference of a sqlfilters string exists in the
 * tables mapped to each alias, and return a "Unknown column" message
 * otherwise. Aliases not present in the map are ignored (they belong to
 * joins managed elsewhere), and a failure to list the columns of a table
 * must not block valid filters.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ApiSqlFiltersColumnValidationTest extends CommonClassTest
{
	/**
	 * @var ApiSqlFiltersColumnValidationTestInstance API instance used for the calls
	 */
	private $api;

	/**
	 * Init test
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();

		$this->api = new ApiSqlFiltersColumnValidationTestInstance();
	}


	/**
	 * A valid column of the allowed list returns '' (no error).
	 *
	 * @return void
	 */
	public function testValidColumnReturnsEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array("(t.rowid:=:'1')", array('t' => array('rowid', 'ref')))
		);

		$this->assertSame('', $result);
	}

	/**
	 * An unknown column of a mapped alias returns the unknown-column message.
	 *
	 * @return void
	 */
	public function testUnknownColumnReturnsMessage()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array("(t.nosuchcolumn:=:'1')", array('t' => array('rowid', 'ref')))
		);

		$this->assertSame("Unknown column 't.nosuchcolumn'", $result);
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
			'validateSqlFiltersColumns',
			array("((t.ref:like:'X%') and (t.nosuchcolumn:=:'1'))", array('t' => array('rowid', 'ref')))
		);

		$this->assertSame("Unknown column 't.nosuchcolumn'", $result);
	}

	/**
	 * The extrafields alias (ef, joined by API list endpoints) is validated
	 * on its own column list: an extrafield column that is allowed passes,
	 * an unknown one fails.
	 *
	 * @return void
	 */
	public function testAliasMapForExtrafieldsColumns()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array("(ef.nosuchcolumn:=:'1')", array('t' => array('rowid'), 'ef' => array('fk_object', 'myoptionalfield')))
		);

		$this->assertSame("Unknown column 'ef.nosuchcolumn'", $result);
	}

	/**
	 * An alias that is not in the map is ignored: the checker must not
	 * validate columns of tables this endpoint does not manage.
	 *
	 * @return void
	 */
	public function testUnmappedAliasIsIgnored()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array("(zzz.nosuchcolumn:=:'1')", array('t' => array('rowid')))
		);

		$this->assertSame('', $result);
	}

	/**
	 * A filter with no alias.column reference at all returns ''.
	 *
	 * @return void
	 */
	public function testFilterWithoutColumnReferencesReturnsEmpty()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array('(1:=:1)', array('t' => array('rowid')))
		);

		$this->assertSame('', $result);
	}

	/**
	 * Column names are case-insensitive (like SQL): an uppercase spelling of
	 * an existing column passes.
	 *
	 * @return void
	 */
	public function testColumnNameCaseInsensitive()
	{
		$result = CommonClassTest::callMethod(
			$this->api,
			'validateSqlFiltersColumns',
			array("(t.ROWID:=:'1')", array('t' => array('rowid', 'ref')))
		);

		$this->assertSame('', $result);
	}

	/**
	 * buildAllowedColumnsForObject() must return the ->fields keys of the
	 * object, lowercased, including extrafields when requested.
	 *
	 * @return void
	 */
	public function testBuildAllowedColumnsForObject()
	{
		global $db;
		$product = new Product($db);
		$product->initAsSpecimen();

		$columns = CommonClassTest::callMethod(
			$this->api,
			'buildAllowedColumnsForObject',
			array($product, false)
		);

		$this->assertNotEmpty($columns);
		$this->assertContains('rowid', $columns);
		$this->assertContains('ref', $columns);
		// No extrafields unless requested
		$this->assertNotContains('findesikke', $columns);
	}
}
