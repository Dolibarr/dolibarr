<?php
/* Copyright (C) 2026 ATM Consulting <contact@atm-consulting.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    test/phpunit/ConfTest.php
 * \ingroup core
 * \brief   PHPUnit test for the Conf class.
 */

global $conf, $user, $langs, $db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/admin.lib.php';

/**
 * Class ConfTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ConfTest extends CommonClassTest
{
	/**
	 * Remove the server variables set by the tests
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $db, $conf;

		dolibarr_del_const($db, 'PHPUNIT_FORCED_IN_DB', $conf->entity);
		foreach (['DOLIBARR_PHPUNIT_FORCED_NOT_IN_DB', 'DOLIBARR_PHPUNIT_FORCED_IN_DB', 'DOLIBARR_PHPUNIT_FORCED_ENV', 'DOLIBARR_MAIN_MODULE_PHPUNITFORCED', 'DOLIBARR_phpunit_lowercase'] as $name) {
			unset($_SERVER[$name], $_ENV[$name]);
		}
		parent::tearDown();
	}

	/**
	 * Load the constants into a new Conf object
	 *
	 * @return Conf
	 */
	private function loadNewConf()
	{
		global $db, $conf;

		$newconf = new Conf();
		$newconf->entity = $conf->entity;
		$newconf->setValues($db);

		return $newconf;
	}

	/**
	 * A server variable forces a constant that was never saved in database
	 *
	 * @return void
	 */
	public function testServerVariableForcesConstantNotInDatabase()
	{
		$_SERVER['DOLIBARR_PHPUNIT_FORCED_NOT_IN_DB'] = 'forced';

		$newconf = $this->loadNewConf();

		$this->assertSame('forced', $newconf->global->PHPUNIT_FORCED_NOT_IN_DB);
	}

	/**
	 * A server variable still wins over the value saved in database
	 *
	 * @return void
	 */
	public function testServerVariableForcesConstantInDatabase()
	{
		global $db, $conf;

		dolibarr_set_const($db, 'PHPUNIT_FORCED_IN_DB', 'database', 'chaine', 0, '', $conf->entity);
		$_SERVER['DOLIBARR_PHPUNIT_FORCED_IN_DB'] = 'forced';

		$newconf = $this->loadNewConf();

		$this->assertSame('forced', $newconf->global->PHPUNIT_FORCED_IN_DB);
	}

	/**
	 * $_SERVER wins over $_ENV, and $_ENV is used alone
	 *
	 * @return void
	 */
	public function testServerVariableWinsOverEnvironment()
	{
		$_ENV['DOLIBARR_PHPUNIT_FORCED_NOT_IN_DB'] = 'env';
		$_SERVER['DOLIBARR_PHPUNIT_FORCED_NOT_IN_DB'] = 'server';
		$_ENV['DOLIBARR_PHPUNIT_FORCED_ENV'] = 'env';

		$newconf = $this->loadNewConf();

		$this->assertSame('server', $newconf->global->PHPUNIT_FORCED_NOT_IN_DB);
		$this->assertSame('env', $newconf->global->PHPUNIT_FORCED_ENV);
	}

	/**
	 * Module constants and names out of [A-Z0-9_] are not forced
	 *
	 * @return void
	 */
	public function testModuleConstantAndInvalidNameAreNotForced()
	{
		$_SERVER['DOLIBARR_MAIN_MODULE_PHPUNITFORCED'] = '1';
		$_SERVER['DOLIBARR_phpunit_lowercase'] = '1';

		$newconf = $this->loadNewConf();

		$this->assertFalse(isset($newconf->global->MAIN_MODULE_PHPUNITFORCED));
		$this->assertFalse(isset($newconf->global->phpunit_lowercase));
		$this->assertArrayNotHasKey('phpunitforced', $newconf->modules);
	}
}
