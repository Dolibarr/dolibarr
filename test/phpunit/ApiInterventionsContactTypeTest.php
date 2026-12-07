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

/**
 *      \file       test/phpunit/ApiInterventionsContactTypeTest.php
 *      \ingroup    test
 *      \brief      GET /interventions refuses a contact_type it does not know,
 *                  instead of running a broken contact query per intervention.
 */

use Luracast\Restler\RestException;

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
// Restler unregisters existing loaders; keep PHPUnit's Composer loader available.
call_user_func(
	/** @return void */
	static function () {
		$autoloaders = spl_autoload_functions();
		try {
			require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';
			require_once DOL_DOCUMENT_ROOT.'/fichinter/class/api_interventions.class.php';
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
 * Class ApiInterventionsContactTypeTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ApiInterventionsContactTypeTest extends CommonClassTest
{
	/**
	 * @var User|null API user before the test
	 */
	private $previousUser;

	/**
	 * Run the endpoint as a user allowed to read everything.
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
	 * A value liste_contact() does not handle is a 400 that names the
	 * accepted ones. It used to reach a query selecting from an alias that
	 * was never joined.
	 *
	 * @return void
	 */
	public function testUnknownContactTypeIsRefused()
	{
		foreach (array('abc', 'INTERNAL') as $value) {
			try {
				(new Interventions())->index('t.rowid', 'ASC', 100, 0, '', '', '', $value);
				$this->fail('contact_type='.$value.' should be refused');
			} catch (RestException $e) {
				$this->assertSame(400, $e->getCode(), 'contact_type='.$value);
				$this->assertStringContainsString('thirdparty, internal, external', $e->getMessage());
			}
		}
	}

	/**
	 * Every documented value, and no value at all, still returns the list.
	 *
	 * @return void
	 */
	public function testKnownContactTypeAndNoContactTypeAreAccepted()
	{
		foreach (array('', 'thirdparty', 'internal', 'external') as $value) {
			try {
				$result = (new Interventions())->index('t.rowid', 'ASC', 100, 0, '', '', '', $value);
				$this->assertIsArray($result, 'contact_type='.$value);
			} catch (RestException $e) {
				$this->assertNotSame(400, $e->getCode(), 'contact_type='.$value.' is valid: '.$e->getMessage());
			}
		}
	}
}
