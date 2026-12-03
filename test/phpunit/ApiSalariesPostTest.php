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
 *      \file       test/phpunit/ApiSalariesPostTest.php
 *      \ingroup    test
 *      \brief      POST /salaries asks for the salary period dates it needs,
 *                  instead of failing in the database with a 500.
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
			require_once DOL_DOCUMENT_ROOT.'/salaries/class/api_salaries.class.php';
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
 * Class ApiSalariesPostTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ApiSalariesPostTest extends CommonClassTest
{
	/**
	 * @var User|null API user before the test
	 */
	private $previousUser;

	/**
	 * Run the endpoint as the admin user.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $user;

		parent::setUp();
		$this->previousUser = DolibarrApiAccess::$user;
		DolibarrApiAccess::$user = $user;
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
	 * A salary needs its period start and end dates: without them the
	 * request is a 400 naming the missing field, not a database error.
	 *
	 * @return void
	 */
	public function testPostWithoutPeriodDatesIsRefused()
	{
		$data = array('fk_user' => '1', 'label' => 'API salary', 'amount' => '1000');
		foreach (array('datesp', 'dateep') as $missing) {
			$request = $data;
			if ($missing == 'dateep') {
				$request['datesp'] = (string) dol_now();
			}
			try {
				(new Salaries())->post($request);
				$this->fail('POST /salaries without '.$missing.' should be refused');
			} catch (RestException $e) {
				$this->assertSame(400, $e->getCode(), $e->getMessage());
				$this->assertStringContainsString($missing.' field missing', $e->getMessage());
			}
		}
	}

	/**
	 * With the period dates, the salary is created.
	 *
	 * @return void
	 */
	public function testPostWithPeriodDatesCreatesSalary()
	{
		$now = dol_now();
		$id = (new Salaries())->post(array(
			'fk_user' => '1',
			'label' => 'API salary',
			'amount' => '1000',
			'datesp' => (string) $now,
			'dateep' => (string) ($now + 86400),
		));
		$this->assertGreaterThan(0, $id);
	}
}
