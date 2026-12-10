<?php
/* Copyright (C) 2010       Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2023       Alexandre Janniaux      <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026       Lionel Vessiller        <lvessiller@open-dsi.fr>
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
 *      \file       test/phpunit/ExpeditionTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the Expedition code
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;

require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/expedition/class/expedition.class.php';

$langs->load("dict");

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->getrights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ExpeditionTest extends PHPUnit\Framework\TestCase
{
	protected $savconf;
	protected $savuser;
	protected $savlangs;
	protected $savdb;

	/**
	 * Create a validated shipment for a new thirdparty
	 *
	 * @return Expedition	Validated shipment, fetched from database
	 */
	private function createValidatedShipment()
	{
		global $user, $db;

		$soc = new Societe($db);
		$soc->name = "ExpeditionTest Unittest";
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, "Cannot create Societe object: ".$soc->errorsToString());

		$object = new Expedition($db);
		$object->socid = $socid;
		// Properties read by create() (not declared in the v18 class)
		$object->weight = '';
		$object->sizeS = '';
		$object->sizeW = '';
		$object->sizeH = '';
		$object->weight_units = '';
		$object->size_units = '';
		$id = $object->create($user);
		$this->assertGreaterThan(0, $id, "Cannot create Expedition object: ".$object->errorsToString());

		// In v18, valid() requires a source order (it sets the order to "shipment in process"):
		// validation is not under test here, so the shipment is set to validated directly.
		$sql = "UPDATE ".$db->prefix()."expedition SET fk_statut = ".Expedition::STATUS_VALIDATED;
		$sql .= " WHERE rowid = ".((int) $id);
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, (string) $db->lasterror());

		$shipment = new Expedition($db);
		$shipment->fetch($id);
		$this->assertEquals(Expedition::STATUS_VALIDATED, $shipment->statut);

		return $shipment;
	}

	/**
	 * Constructor
	 * We save global variables into local variables
	 *
	 * @param 	string	$name		Name
	 * @return ExpeditionTest
	 */
	public function __construct($name = '')
	{
		parent::__construct($name);

		global $conf,$user,$langs,$db;
		$this->savconf = $conf;
		$this->savuser = $user;
		$this->savlangs = $langs;
		$this->savdb = $db;

		print __METHOD__." db->type=".$db->type." user->id=".$user->id;
		print "\n";
	}

	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $conf,$user,$langs,$db;
		$db->begin(); // This is to have all actions inside a transaction even if test launched without suite.

		if (!isModEnabled('expedition')) {
			print __METHOD__." module shipping must be enabled.\n";
			die(1);
		}

		print __METHOD__."\n";
	}

	/**
	 * tearDownAfterClass
	 *
	 * @return	void
	 */
	public static function tearDownAfterClass(): void
	{
		global $conf,$user,$langs,$db;
		$db->rollback();

		print __METHOD__."\n";
	}

	/**
	 * Init phpunit tests
	 *
	 * @return  void
	 */
	protected function setUp(): void
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		print __METHOD__."\n";
	}

	/**
	 * End phpunit tests
	 *
	 * @return  void
	 */
	protected function tearDown(): void
	{
		print __METHOD__."\n";
	}

	/**
	 * testExpeditionReOpenKeepsBilled
	 *
	 * A billed shipment that is reopened stays billed (like Dolibarr 19+),
	 * in memory and in database.
	 *
	 * @return void
	 */
	public function testExpeditionReOpenKeepsBilled()
	{
		global $db;

		$shipment = $this->createValidatedShipment();

		$result = $shipment->setBilled();
		$this->assertGreaterThan(0, $result, "Cannot set Expedition billed: ".$shipment->errorsToString());

		$check = new Expedition($db);
		$check->fetch($shipment->id);
		$this->assertEquals(Expedition::STATUS_CLOSED, $check->statut);
		$this->assertEquals(1, $check->billed);

		$result = $check->reOpen();
		$this->assertGreaterThan(0, $result, "Cannot reOpen Expedition object: ".$check->errorsToString());
		$this->assertEquals(Expedition::STATUS_VALIDATED, $check->statut);
		$this->assertEquals(1, $check->billed, "In memory, billed must not be reset by reOpen()");

		$check = new Expedition($db);
		$check->fetch($shipment->id);
		$this->assertEquals(Expedition::STATUS_VALIDATED, $check->statut);
		$this->assertEquals(1, $check->billed, "In database, billed must not be reset by reOpen()");
	}
}
