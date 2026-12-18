<?php
/* Copyright (C) 2024       Francis Appels             <francis.appels@z-application.com>
 *
 * This program is free software; you can redistribute it and/or modify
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
 * \file    test/phpunit/IntracommReportTest.php
 * \ingroup intracommreport
 * \brief   PHPUnit test for IntracommReport class.
 */

global $conf, $user, $langs, $db, $mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/intracommreport/class/intracommreport.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$langs->load("main");


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class IntracommReportTest extends CommonClassTest
{
	/**
	 * Global test setup
	 *
	 * @return	void
	 */
	public static function setUpBeforeClass(): void
	{
		global $db;

		parent::setUpBeforeClass();

		// The new columns (label, period_month, ...) are introduced by the dedicated DB structure PR,
		// they may not exist yet in the database used to run the tests.
		if (is_object($db)) {
			$resql = $db->query("SHOW COLUMNS FROM ".MAIN_DB_PREFIX."intracommreport LIKE 'period_month'");
			if (!$resql || $db->num_rows($resql) == 0) {
				$db->rollback();
				static::markTestSkipped('Column period_month missing in table '.MAIN_DB_PREFIX.'intracommreport (DB structure PR not merged yet)');
			}
		}
	}

	/**
	 * testIntracommReportCreate
	 *
	 * @return	int
	 */
	public function testIntracommReportCreate()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new IntracommReport($db);
		$localobject->initAsSpecimen();
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);
		$this->assertEquals(0, $localobject->status);

		return $result;
	}

	/**
	 * testIntracommReportFetch
	 *
	 * @param	int		$id		Id of object
	 * @return	int
	 *
	 * @depends	testIntracommReportCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testIntracommReportFetch($id)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new IntracommReport($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		$this->assertEquals($id, $localobject->id);

		return $localobject->id;
	}

	/**
	 * testIntracommReportUpdate
	 *
	 * @param	int		$id		Id of object
	 * @return	int
	 *
	 * @depends	testIntracommReportFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testIntracommReportUpdate($id)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new IntracommReport($db);
		$result = $localobject->fetch($id);
		$localobject->label = 'Modified label';
		$localobject->note_public = 'Modified note';
		$result = $localobject->update($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		$checkobject = new IntracommReport($db);
		$result = $checkobject->fetch($id);
		$this->assertEquals('Modified label', $checkobject->label);
		$this->assertEquals('Modified note', $checkobject->note_public);

		return $localobject->id;
	}

	/**
	 * testIntracommReportDelete
	 *
	 * @param	int		$id		Id of object
	 * @return	int
	 *
	 * @depends	testIntracommReportUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testIntracommReportDelete($id)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new IntracommReport($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		$checkobject = new IntracommReport($db);
		$result = $checkobject->fetch($id);
		$this->assertLessThan($result, 1);

		return $result;
	}
}
