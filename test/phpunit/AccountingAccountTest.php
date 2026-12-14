<?php
/* Copyright (C) 2018 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/AccountingAccountTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountingaccount.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/accounting.lib.php';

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
class AccountingAccountTest extends CommonClassTest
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
	 * testAccountingAccountCreate
	 *
	 * @return  int		Id of created object
	 */
	public function testAccountingAccountCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$localobject->fk_pcg_version = 'PCG99-ABREGE';
		$localobject->account_category = 0;
		$localobject->pcg_type = 'XXXXX';
		$localobject->pcg_subtype = 'XXXXX';
		$localobject->account_number = '411123456';
		$localobject->account_parent = 0;
		$localobject->label = 'Account specimen';
		$localobject->active = 0;
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testAccountingAccountFetch
	 *
	 * @param   int $id     Id accounting account
	 * @return  AccountingAccount
	 *
	 * @depends	testAccountingAccountCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject;
	}

	/**
	 * testAccountingAccountUpdate
	 *
	 * @param	AccountingAccount		$localobject	AccountingAccount
	 * @return	int							ID accounting account
	 *
	 * @depends	testAccountingAccountFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->label = 'New label';
		$result = $localobject->update($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject->id;
	}

	/**
	 * testAccountingAccountDelete
	 *
	 * @param   int $id         Id of accounting account
	 * @return  int				Result of delete
	 *
	 * @depends testAccountingAccountUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testAccountingAccountCheckUsageExpenseReport
	 * An account bound to an expense report line must not be deleted.
	 *
	 * @return  void
	 */
	public function testAccountingAccountCheckUsageExpenseReport()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$localobject->fk_pcg_version = 'PCG99-ABREGE';
		$localobject->pcg_type = 'XXXXX';
		$localobject->account_number = '625123456';
		$localobject->account_parent = 0;
		$localobject->label = 'Account bound to an expense report line';
		$id = $localobject->create($user);
		$this->assertGreaterThan(0, $id);

		$sql = "INSERT INTO ".$db->prefix()."expensereport_det (fk_expensereport, fk_c_type_fees, comments, qty, value_unit, date, fk_code_ventilation)";
		$sql .= " VALUES (0, 0, 'checkUsage test', 1, 10, '".$db->idate(dol_now())."', ".((int) $id).")";
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, (string) $db->lasterror());

		$result = $localobject->checkUsage();
		print __METHOD__." id=".$id." checkUsage=".$result."\n";
		$this->assertEquals(0, $result);

		$result = $localobject->delete($user);
		$this->assertLessThanOrEqual(0, $result);
		$this->assertGreaterThan(0, (new AccountingAccount($db))->fetch($id));
	}

	/**
	 * testGetCurrentPeriodOfFiscalYear
	 *
	 * @return  int				Result of delete
	 *
	 * @depends testAccountingAccountDelete
	 * The depends says test is run only if previous is ok
	 */
	public function testGetCurrentPeriodOfFiscalYear()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;


		$result = getCurrentPeriodOfFiscalYear($db, $conf, null, 'tzserver');
		var_dump($result);

		print __METHOD__." date_start = ".dol_print_date($result['date_start'], 'dayhour', 'gmt')."\n";
		print __METHOD__." date_end   = ".dol_print_date($result['date_end'], 'dayhour', 'gmt')."\n";

		$this->assertArrayHasKey('date_start', $result);
		$this->assertArrayHasKey('date_end', $result);


		$result = getCurrentPeriodOfFiscalYear($db, $conf, null, 'gmt');
		var_dump($result);

		print __METHOD__." date_start = ".dol_print_date($result['date_start'], 'dayhour', 'gmt')."\n";
		print __METHOD__." date_end   = ".dol_print_date($result['date_end'], 'dayhour', 'gmt')."\n";

		$this->assertArrayHasKey('date_start', $result);
		$this->assertArrayHasKey('date_end', $result);

		return $result;
	}

	/**
	 * testAccountingSplitAmountPerYear
	 *
	 * @return	void
	 */
	public function testAccountingSplitAmountPerYear()
	{
		$this->assertSame(array(), accountingSplitAmountPerYear(1200, '2026-02-01', '2026-11-30 12:00:00', 2026));

		$result = accountingSplitAmountPerYear(1200, '2026-07-01', '2027-06-30', 2026);
		$this->assertSame(array(
			2026 => array('days' => 184.0, 'percent' => 50.41, 'amount' => 604.93),
			2027 => array('days' => 181.0, 'percent' => 49.59, 'amount' => 595.07),
		), $result);

		$result = accountingSplitAmountPerYear(1000, '2025-07-01', '2027-06-30', 2026);
		$this->assertSame(array(
			2025 => array('days' => 184.0, 'percent' => 25.21, 'amount' => 252.05),
			2026 => array('days' => 365.0, 'percent' => 50.0, 'amount' => 500.0),
			2027 => array('days' => 181.0, 'percent' => 24.79, 'amount' => 247.95),
		), $result);

		$result = accountingSplitAmountPerYear(100, '2026-12-31', '2028-01-01', 2026);
		$this->assertSame(array(2026, 2027, 2028), array_keys($result));
		$this->assertEqualsWithDelta(100, array_sum(array_column($result, 'amount')), 0.001);

		$this->assertSame(array(), accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2026, 0.5));

		$result = accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2027, 0.5, 0.5);
		$this->assertSame(array(
			2026 => array('days' => 1.0, 'percent' => 1.1, 'amount' => 10.99),
			2027 => array('days' => 90.0, 'percent' => 98.9, 'amount' => 989.01),
		), $result);
		$this->assertSame($result, accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2027, 0.5, 1));

		$result = accountingSplitAmountPerYear(1000, '2026-10-01', '2027-04-30', 2026, 0.5);
		$this->assertSame(array(
			2026 => array('days' => 92.0, 'percent' => 86.79, 'amount' => 867.92),
			2027 => array('days' => 14.0, 'percent' => 13.21, 'amount' => 132.08),
		), $result);
	}

	/**
	 * testAccountingSplitLinesPerYear
	 *
	 * @return	void
	 */
	public function testAccountingSplitLinesPerYear()
	{
		global $langs;
		$langs->load('accountancy');

		$this->assertSame(array(), accountingSplitLinesPerYear(1200, '2026-02-01', '2026-11-30', 2026, '706', '7718', '487'));

		$this->assertSame(array(
			array('account' => '7718', 'subledger' => '706-2025', 'subledgeraccount' => '706', 'label' => '2025: 184 days (25.21 %)', 'amount' => 252.05),
			array('account' => '706', 'subledger' => '', 'subledgeraccount' => '', 'label' => '2026: 365 days (50 %)', 'amount' => 500.0),
			array('account' => '487', 'subledger' => '706-2027', 'subledgeraccount' => '706', 'label' => '2027: 181 days (24.79 %)', 'amount' => 247.95),
		), accountingSplitLinesPerYear(1000, '2025-07-01', '2027-06-30', 2026, '706', '7718', '487'));

		$result = accountingSplitLinesPerYear(1200, '2027-01-01', '2027-12-31', 2026, '706', '7718', '487');
		$this->assertSame(array(array('account' => '487', 'subledger' => '706-2027', 'subledgeraccount' => '706', 'label' => '2027: 365 days (100 %)', 'amount' => 1200.0)), $result);

		$this->assertSame(array(
			array('account' => '7718', 'subledger' => '706-2026', 'subledgeraccount' => '706', 'label' => '2026: 1 days (1.1 %)', 'amount' => 10.99),
			array('account' => '706', 'subledger' => '', 'subledgeraccount' => '', 'label' => '2027: 90 days (98.9 %)', 'amount' => 989.01),
		), accountingSplitLinesPerYear(1000, '2026-10-01', '2027-03-31', 2027, '706', '7718', '487', 0.5, 0.5));
	}

	/**
	 * testAccountingAccountIsExcludedFromSplit
	 *
	 * @return	void
	 */
	public function testAccountingAccountIsExcludedFromSplit()
	{
		global $conf;
		$conf = $this->savconf;

		$conf->global->ACCOUNTING_SPLIT_AMOUNT_EXCLUDED_ACCOUNTS = '';
		$this->assertFalse(accountingAccountIsExcludedFromSplit('1500'));

		$conf->global->ACCOUNTING_SPLIT_AMOUNT_EXCLUDED_ACCOUNTS = '1,20';
		$this->assertTrue(accountingAccountIsExcludedFromSplit('1'));
		$this->assertTrue(accountingAccountIsExcludedFromSplit('1500'));
		$this->assertTrue(accountingAccountIsExcludedFromSplit('2010'));
		$this->assertFalse(accountingAccountIsExcludedFromSplit('2300'));
		$this->assertFalse(accountingAccountIsExcludedFromSplit('3400'));
	}
}
