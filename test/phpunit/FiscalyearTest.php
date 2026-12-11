<?php
/* Copyright (C) 2026		Vibe Code (Mistral AI)		<noreply@mistral.ai>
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
 *      \file       test/phpunit/FiscalyearTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/fiscalyear.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FiscalyearTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('accounting'), " module double party accounting must be enabled");
		parent::setUpBeforeClass();
	}

	/**
	 * testFiscalyearCreate
	 *
	 * @return  int		Id of created object
	 */
	public function testFiscalyearCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Fiscalyear($db);
		$localobject->label = '2096';
		$localobject->date_start = dol_stringtotime('2096-01-01');
		$localobject->date_end = dol_stringtotime('2096-12-31');
		$localobject->statut = Fiscalyear::STATUS_OPEN;
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$localobject->id."\n";

		return $localobject->id;
	}

	/**
	 * testFiscalyearCreateWithReversedDates
	 *
	 * @return  void
	 */
	public function testFiscalyearCreateWithReversedDates()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Fiscalyear($db);
		$localobject->label = '2097';
		$localobject->date_start = dol_stringtotime('2097-12-31');
		$localobject->date_end = dol_stringtotime('2097-01-01');
		$localobject->statut = Fiscalyear::STATUS_OPEN;
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);
		$this->assertEquals('ErrorDateEndBeforeDateStart', $localobject->error);
	}

	/**
	 * testFiscalyearUpdateWithReversedDates
	 *
	 * @param	int		$id		Id of object
	 * @return  void
	 *
	 * @depends	testFiscalyearCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testFiscalyearUpdateWithReversedDates($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Fiscalyear($db);
		$result = $localobject->fetch($id);

		print __METHOD__." fetch result=".$result."\n";
		$this->assertGreaterThan($result, 0);

		$oldstart = $localobject->date_start;
		$oldend = $localobject->date_end;

		$localobject->date_start = $oldend;
		$localobject->date_end = $oldstart;
		$result = $localobject->update($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);
		$this->assertEquals('ErrorDateEndBeforeDateStart', $localobject->error);

		$localobject->date_start = $oldstart;
		$localobject->date_end = $oldend;
		$result = $localobject->update($user);

		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan($result, 0);
	}

	/**
	 * testFiscalyearDelete
	 *
	 * @param	int		$id		Id of object
	 * @return  void
	 *
	 * @depends	testFiscalyearCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testFiscalyearDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Fiscalyear($db);
		$result = $localobject->fetch($id);

		print __METHOD__." fetch result=".$result."\n";
		$this->assertGreaterThan($result, 0);

		$result = $localobject->delete($user);

		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan($result, 0);
	}
}
