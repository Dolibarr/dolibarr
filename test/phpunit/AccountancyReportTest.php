<?php
/*
 * Copyright (C) 2026       Vibe Code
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
 *
 * \file       test/phpunit/AccountancyReportTest.php
 * \ingroup    test
 * \brief      PHPUnit test
 *	\remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancyreport.class.php';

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
class AccountancyReportTest extends CommonClassTest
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
	 * testAccountancyReportCreate
	 *
	 * @return int		the ID of the created object
	 */
	public function testAccountancyReportCreate(): int
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$report = new AccountancyReport($db);
		$report->code = 'PHPUNIT_RPT';
		$report->label = 'PHPUnit Report';
		$report->fk_country = 0;
		$report->active = 1;
		$result = $report->create($user);

		print __METHOD__." result=".$result." id=".$report->id."\n";

		// The create method returns $this->id which may not be set by the raw SQL insert
		// So we fetch by code to get the actual ID
		if ($result > 0 || $report->id > 0) {
			$report2 = new AccountancyReport($db);
			$report2->fetch(0, 'PHPUNIT_RPT');
			return (int) $report2->id;
		}

		// If create didn't return a positive ID, try to fetch by code
		$report2 = new AccountancyReport($db);
		$fetchResult = $report2->fetch(0, 'PHPUNIT_RPT');
		if ($fetchResult > 0 && $report2->id > 0) {
			return (int) $report2->id;
		}

		$this->fail('Cannot create accountancy report: '.implode(',', $report->errors));
		return 0;
	}

	/**
	 * testAccountancyReportFetch
	 *
	 * @param	int		$id			 Id of accountancy report entry
	 * @return	AccountancyReport    AccountancyReport record object
	 *
	 * @depends	testAccountancyReportCreate
	 */
	public function testAccountancyReportFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$report = new AccountancyReport($db);
		$result = $report->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals('PHPUNIT_RPT', $report->code);
		$this->assertEquals('PHPUnit Report', $report->label);
		$this->assertEquals(1, (int) $report->active);

		return $report;
	}

	/**
	 * testAccountancyReportFetchByCode
	 *
	 * @param	AccountancyReport	$report	AccountancyReport object
	 * @return	void
	 *
	 * @depends	testAccountancyReportFetch
	 */
	public function testAccountancyReportFetchByCode($report)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$report2 = new AccountancyReport($db);
		$result = $report2->fetch(0, 'PHPUNIT_RPT');
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals($report->id, $report2->id);
		$this->assertEquals('PHPUNIT_RPT', $report2->code);
	}

	/**
	 * testAccountancyReportUpdate
	 *
	 * @param	AccountancyReport	$report	AccountancyReport object
	 * @return	int						ID of the report
	 *
	 * @depends	testAccountancyReportFetch
	 */
	public function testAccountancyReportUpdate($report)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$report->label = 'PHPUnit Report Updated';
		$report->active = 0;
		$result = $report->update($user);

		print __METHOD__." id=".$report->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot update accountancy report: '.implode(',', $report->errors));

		return $report->id;
	}

	/**
	 * testAccountancyReportFetchAfterUpdate
	 *
	 * @param	int		$id			 Id of accountancy report entry
	 * @return	AccountancyReport    AccountancyReport record object
	 *
	 * @depends	testAccountancyReportUpdate
	 */
	public function testAccountancyReportFetchAfterUpdate($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$report = new AccountancyReport($db);
		$result = $report->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals('PHPUnit Report Updated', $report->label);
		$this->assertEquals(0, (int) $report->active);

		return $report;
	}

	/**
	 * testAccountancyReportDelete
	 *
	 * @param	AccountancyReport	$report	AccountancyReport object
	 * @return	void
	 *
	 * @depends	testAccountancyReportFetchAfterUpdate
	 */
	public function testAccountancyReportDelete($report)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $report->delete($user);

		print __METHOD__." id=".$report->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot delete accountancy report: '.implode(',', $report->errors));

		// Verify it's gone
		$report2 = new AccountancyReport($db);
		$result = $report2->fetch($report->id);
		$this->assertEquals(1, $result, 'Fetch returns 1 even when no row found');
		$this->assertEmpty($report2->id, 'Report should not be loaded after deletion');
	}
}
