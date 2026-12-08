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
 *      \file       test/phpunit/ApiInvoicesSqlFiltersTest.php
 *      \ingroup    test
 *      \brief      The invoices API list endpoints must reject a sqlfilters
 *                  parameter referencing an unknown column with a clean 400
 *                  error, not let the query fail with a leaked database error.
 */

use Luracast\Restler\RestException;

global $conf, $user, $langs, $db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
// Restler unregisters existing loaders; keep PHPUnit's Composer loader available.
call_user_func(
	/** @return void */
	static function () {
		$autoloaders = spl_autoload_functions();
		try {
			require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';
			require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/api_invoices.class.php';
		} finally {
			foreach (array_reverse($autoloaders) as $autoloader) {
				if (!in_array($autoloader, spl_autoload_functions(), true)) {
					spl_autoload_register($autoloader, true, true);
				}
			}
		}
	}
);

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class ApiInvoicesSqlFiltersTest
 *
 * Checks the sqlfilters column validation of the invoices API list
 * endpoints: an unknown column must answer RestException 400 with a
 * message naming the column and without raw database internals, while a
 * valid column must not be rejected by the validator.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ApiInvoicesSqlFiltersTest extends CommonClassTest
{
	/**
	 * @var User|null API user before the test
	 */
	private $previousUser;

	/**
	 * Run the endpoints as a user allowed to read everything.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();

		$this->previousUser = DolibarrApiAccess::$user;
		$actingUser = $this->createMock(User::class);
		$actingUser->method('hasRight')->willReturn(true);
		$actingUser->id = 1;
		$actingUser->socid = 0;
		DolibarrApiAccess::$user = $actingUser;
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		DolibarrApiAccess::$user = $this->previousUser;

		parent::tearDown();
	}

	/**
	 * Call a list method of the invoices API with named arguments, the other ones keeping their default value.
	 *
	 * @param	string						$method	Method of the Invoices API class
	 * @param	array<string, mixed>		$named	Arguments by name
	 * @return	mixed									What the API method returns
	 */
	private function callInvoices($method, array $named)
	{
		$api = new Invoices();
		$rm = new ReflectionMethod('Invoices', $method);
		$args = array();
		foreach ($rm->getParameters() as $p) {
			$args[] = array_key_exists($p->getName(), $named) ? $named[$p->getName()] : $p->getDefaultValue();
		}

		return $rm->invokeArgs($api, $args);
	}

	/**
	 * An unknown column in sqlfilters of /invoices must be refused with 400
	 * and a message that names the column but contains no database error.
	 *
	 * @return void
	 */
	public function testIndexUnknownColumnIsRefusedWith400()
	{
		try {
			$this->callInvoices('index', array('sqlfilters' => "(t.nosuchcolumn:=:'1')"));
			$this->fail('An unknown column in sqlfilters should be refused');
		} catch (RestException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringContainsString("Unknown column 't.nosuchcolumn'", $e->getMessage());
			$this->assertStringNotContainsStringIgnoringCase('mysql', $e->getMessage());
			$this->assertStringNotContainsStringIgnoringCase('syntax', $e->getMessage());
			$this->assertStringNotContainsStringIgnoringCase('sql error', $e->getMessage());
		}
	}

	/**
	 * An unknown column in sqlfilters of the recurring invoice templates endpoint must also be refused with 400.
	 *
	 * @return void
	 */
	public function testTemplatesUnknownColumnIsRefusedWith400()
	{
		try {
			$this->callInvoices('indexTemplateInvoices', array('sqlfilters' => "(t.nosuchcolumn:=:'1')"));
			$this->fail('An unknown column in sqlfilters should be refused');
		} catch (RestException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringContainsString("Unknown column 't.nosuchcolumn'", $e->getMessage());
		}
	}

	/**
	 * A valid column must pass the column validation (any 400 raised must not
	 * be an unknown-column rejection).
	 *
	 * @return void
	 */
	public function testIndexValidColumnIsNotRejectedByColumnValidation()
	{
		try {
			$this->callInvoices('index', array('sqlfilters' => "(t.paye:=:'0')"));
		} catch (RestException $e) {
			$this->assertNotSame(400, $e->getCode(), 'Valid sqlfilters should not be refused with 400: '.$e->getMessage());
		}
	}
}
