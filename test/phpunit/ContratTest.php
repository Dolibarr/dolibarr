<?php
/* Copyright (C) 2010-2014 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023      Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/ContratTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/contrat/class/contrat.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/workboardresponse.class.php';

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
class ContratTest extends CommonClassTest
{
	/**
	 * testContratCreate
	 *
	 * @return	int
	 */
	public function testContratCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = "ContratTest Unittest";
		$socid = $soc->create($user);
		$this->assertLessThan($socid, 0, $soc->errorsToString());

		$localobject = new Contrat($db);
		$localobject->initAsSpecimen();
		$localobject->socid = $socid;
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0, $localobject->errorsToString());

		return $result;
	}

	/**
	 * testContratFetch
	 *
	 * @param	int		$id		Id of contract
	 * @return	int
	 *
	 * @depends	testContratCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testContratFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Contrat($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject;
	}

	/**
	 * testContratOther
	 *
	 * @param	Contrat		$localobject	Object contract
	 * @return	int
	 *
	 * @depends testContratFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testContratOther($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		/*$result=$localobject->setstatus(0);
		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		*/

		$localobject->info($localobject->id);
		print __METHOD__." localobject->date_creation=".$localobject->date_creation."\n";
		$this->assertNotEquals('', $localobject->date_creation);

		return $localobject;
	}

	/**
	 * testGetListOfContractsNoFetch
	 *
	 * @return	void
	 */
	public function testGetListOfContractsNoFetch()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = "ContratTest getListOfContracts";
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		$ids = array();
		for ($i = 0; $i < 2; $i++) {
			$contract = new Contrat($db);
			$contract->initAsSpecimen();
			$contract->socid = $socid;
			$ids[$i] = $contract->create($user);
			$this->assertGreaterThan(0, $ids[$i], $contract->errorsToString());
		}

		$current = new Contrat($db);
		$current->fetch($ids[0]);

		$full = $current->getListOfContracts('others');
		$light = $current->getListOfContracts('others', [], [], [], 1);

		// nofetch mode must return the same contracts as full mode, with id and ref loaded
		$this->assertIsArray($light);
		$this->assertSame(array_keys($full), array_keys($light));
		$this->assertSame(array($ids[1]), array_keys($light));
		$this->assertSame($full[$ids[1]]->ref, $light[$ids[1]]->ref);
		$this->assertSame($socid, $light[$ids[1]]->socid);
		$this->assertEmpty($light[$ids[1]]->lines);
	}

	/**
	 * testContratUpdate
	 *
	 * @param	Contrat		$localobject	Object contract
	 * @return	int
	 *
	 * @depends	testContratOther
	 * The depends says test is run only if previous is ok
	 */
	public function testContratUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->note_private = 'New private note';

		$result = $localobject->update($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		// Check that the user of last modification has been recorded
		$sql = "SELECT fk_user_modif FROM ".MAIN_DB_PREFIX."contrat WHERE rowid = ".((int) $localobject->id);
		$resql = $db->query($sql);
		$objcheck = $db->fetch_object($resql);
		$this->assertEquals($user->id, $objcheck->fk_user_modif, 'fk_user_modif must be set to the user doing the update');

		return $result;
	}

	/**
	 * testContratDelete
	 *
	 * @param	int		$id		Id of contract
	 * @return	int
	 *
	 * @depends	testContratUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testContratDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Contrat($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $result;
	}

	/**
	 * testContratLoadBoardLateLink
	 *
	 * The late counter only has services with the status of the board, so its link must filter on that status too.
	 *
	 * @return	void
	 */
	public function testContratLoadBoardLateLink()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Contrat($db);

		foreach (array('inactive' => '0', 'expired' => '4', 'active' => '4') as $mode => $status) {
			$board = $localobject->load_board($user, $mode);
			$this->assertInstanceOf('WorkboardResponse', $board);

			$params = array();
			parse_str((string) parse_url($board->url_late, PHP_URL_QUERY), $params);
			print __METHOD__." mode=".$mode." url_late=".$board->url_late."\n";
			$this->assertSame('late', $params['search_option'], 'Late filter of board '.$mode);
			$this->assertArrayHasKey('search_status', $params, 'Status filter of board '.$mode);
			$this->assertSame($status, $params['search_status'], 'Status filter of board '.$mode);
		}
	}
}
