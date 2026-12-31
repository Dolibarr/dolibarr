<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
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
 *
 * \file       test/phpunit/LetteringTest.php
 * \ingroup    test
 * \brief      PHPUnit test
 *	\remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/lettering.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/fiscalyear.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/date.lib.php';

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
class LetteringTest extends CommonClassTest
{
	/**
	 * Lettering on an auxiliary account (subledger) with lines in the same fiscal year must succeed.
	 *
	 * @return	void
	 */
	public function testLetteringAuxiliaryAccountSameFiscalYear()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$fiscalyear1 = $this->createFiscalPeriod('2098', '2098-01-01', '2098-12-31');

		$ids = array();
		try {
			$ids = $this->createBookkeepingLines('2098-06-15', '411PHPUNIT', 100);

			$lettering = new Lettering($db);
			$result = $lettering->updateLettering($ids);
			print __METHOD__." result=".$result."\n";
			$this->assertGreaterThan(0, $result, 'Lettering on auxiliary account in same fiscal year must succeed: '.$lettering->errorsToString());

			$line1 = $this->fetchBookkeepingLine($ids[0]);
			$line2 = $this->fetchBookkeepingLine($ids[1]);
			$this->assertNotEmpty($line1->lettering_code, 'First line must get a lettering code');
			$this->assertSame($line1->lettering_code, $line2->lettering_code, 'Both lines must share the same lettering code');
			$this->assertEquals(0, (int) $line1->matching_general, 'Subledger lettering must not be a general matching');
			$this->assertNotEmpty($line1->date_lettering, 'Lettering date must be set');
		} finally {
			$this->deleteBookkeepingLines($ids);
			$fiscalyear1->delete($user);
			$this->reloadFiscalPeriods();
		}
	}

	/**
	 * Lettering on an auxiliary account with lines on two different fiscal years must be refused by default.
	 *
	 * @return	void
	 */
	public function testLetteringAuxiliaryAccountCrossFiscalYearRefusedByDefault()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savcrossvalue = isset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR) ? $conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR : null;
		unset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR);

		$fiscalyear1 = $this->createFiscalPeriod('2098', '2098-01-01', '2098-12-31');
		$fiscalyear2 = $this->createFiscalPeriod('2099', '2099-01-01', '2099-12-31');

		$ids = array();
		try {
			$ids = array_merge(
				$this->createBookkeepingLines('2098-06-15', '411PHPUNIT', 100),
				$this->createBookkeepingLines('2099-06-15', '411PHPUNIT', 100)
			);

			$lettering = new Lettering($db);
			$result = $lettering->updateLettering($ids);
			print __METHOD__." result=".$result."\n";
			$this->assertLessThan(0, $result, 'Cross-fiscal-year lettering on auxiliary account must be refused by default');

			$founderror = 0;
			foreach ($lettering->errors as $errmsg) {
				if (preg_match('/Cross-fiscal-year matching is not allowed/i', $errmsg)) {
					$founderror++;
				}
			}
			$this->assertEquals(1, $founderror, 'A cross-fiscal-year error must be reported: '.implode(', ', $lettering->errors));

			$alllineslettered = 0;
			foreach ($ids as $id) {
				$line = $this->fetchBookkeepingLine($id);
				if (!empty($line->lettering_code)) {
					$alllineslettered++;
				}
			}
			$this->assertEquals(0, $alllineslettered, 'No line must be lettered when cross-fiscal-year lettering is refused');
		} finally {
			if (isset($savcrossvalue)) {
				$conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR = $savcrossvalue;
			}
			$this->deleteBookkeepingLines($ids);
			$fiscalyear1->delete($user);
			$fiscalyear2->delete($user);
			$this->reloadFiscalPeriods();
		}
	}

	/**
	 * Lettering on an auxiliary account across two fiscal years must be allowed when constant
	 * ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR is set.
	 *
	 * @return	void
	 */
	public function testLetteringAuxiliaryAccountCrossFiscalYearAllowedWithConstant()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savcrossvalue = isset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR) ? $conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR : null;
		$conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR = 1;

		$fiscalyear1 = $this->createFiscalPeriod('2098', '2098-01-01', '2098-12-31');
		$fiscalyear2 = $this->createFiscalPeriod('2099', '2099-01-01', '2099-12-31');

		$ids = array();
		try {
			$ids = array_merge(
				$this->createBookkeepingLines('2098-06-15', '411PHPUNIT', 100),
				$this->createBookkeepingLines('2099-06-15', '411PHPUNIT', 100)
			);

			$lettering = new Lettering($db);
			$result = $lettering->updateLettering($ids);
			print __METHOD__." result=".$result."\n";
			$this->assertGreaterThan(0, $result, 'Cross-fiscal-year lettering on auxiliary account must be allowed with constant ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR set: '.$lettering->errorsToString());

			$line1 = $this->fetchBookkeepingLine($ids[0]);
			$line3 = $this->fetchBookkeepingLine($ids[2]);
			$this->assertNotEmpty($line1->lettering_code, 'First line must get a lettering code');
			$this->assertSame($line1->lettering_code, $line3->lettering_code, 'Lines of both fiscal years must share the same lettering code');
		} finally {
			if (isset($savcrossvalue)) {
				$conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR = $savcrossvalue;
			} else {
				unset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR);
			}
			$this->deleteBookkeepingLines($ids);
			$fiscalyear1->delete($user);
			$fiscalyear2->delete($user);
			$this->reloadFiscalPeriods();
		}
	}

	/**
	 * Lettering on a general account (matching_general) with lines in the same fiscal year must succeed.
	 *
	 * @return	void
	 */
	public function testLetteringGeneralAccountSameFiscalYear()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$chartid = $this->getChartOfAccountsId();
		if ($chartid <= 0) {
			$this->markTestSkipped('No chart of accounts defined into database, test skipped.');
		}

		$savchart = isset($conf->global->CHARTOFACCOUNTS) ? $conf->global->CHARTOFACCOUNTS : null;
		$conf->global->CHARTOFACCOUNTS = $chartid;

		$accountcreated = 0;
		$ids = array();
		$fiscalyear1 = $this->createFiscalPeriod('2098', '2098-01-01', '2098-12-31');
		try {
			$accountcreated = $this->createReconcilableAccount($chartid, '585PHPUNIT');

			$ids = $this->createBookkeepingLines('2098-06-15', '585PHPUNIT', 100, false);

			$lettering = new Lettering($db);
			$result = $lettering->updateGeneralMatching($ids);
			print __METHOD__." result=".$result."\n";
			$this->assertGreaterThan(0, $result, 'Lettering on general account in same fiscal year must succeed: '.$lettering->errorsToString());

			$line1 = $this->fetchBookkeepingLine($ids[0]);
			$line2 = $this->fetchBookkeepingLine($ids[1]);
			$this->assertNotEmpty($line1->lettering_code, 'First line must get a lettering code');
			$this->assertSame($line1->lettering_code, $line2->lettering_code, 'Both lines must share the same lettering code');
			$this->assertEquals(1, (int) $line1->matching_general, 'Lettering on general account must set matching_general to 1');
		} finally {
			if (isset($savchart)) {
				$conf->global->CHARTOFACCOUNTS = $savchart;
			}
			$this->deleteBookkeepingLines($ids);
			if ($accountcreated) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_account WHERE account_number = '".$db->escape('585PHPUNIT')."' AND label = 'PHPUnit test'");
			}
			$fiscalyear1->delete($user);
			$this->reloadFiscalPeriods();
		}
	}

	/**
	 * Lettering on a general account with lines on two different fiscal years must be refused by default.
	 *
	 * @return	void
	 */
	public function testLetteringGeneralAccountCrossFiscalYearRefusedByDefault()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$chartid = $this->getChartOfAccountsId();
		if ($chartid <= 0) {
			$this->markTestSkipped('No chart of accounts defined into database, test skipped.');
		}

		$savcrossvalue = isset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR) ? $conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR : null;
		$savchart = isset($conf->global->CHARTOFACCOUNTS) ? $conf->global->CHARTOFACCOUNTS : null;
		unset($conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR);
		$conf->global->CHARTOFACCOUNTS = $chartid;

		$accountcreated = 0;
		$ids = array();
		$fiscalyear1 = $this->createFiscalPeriod('2098', '2098-01-01', '2098-12-31');
		$fiscalyear2 = $this->createFiscalPeriod('2099', '2099-01-01', '2099-12-31');
		try {
			$accountcreated = $this->createReconcilableAccount($chartid, '585PHPUNIT');

			$ids = array_merge(
				$this->createBookkeepingLines('2098-06-15', '585PHPUNIT', 100, false),
				$this->createBookkeepingLines('2099-06-15', '585PHPUNIT', 100, false)
			);

			$lettering = new Lettering($db);
			$result = $lettering->updateGeneralMatching($ids);
			print __METHOD__." result=".$result."\n";
			$this->assertLessThan(0, $result, 'Cross-fiscal-year lettering on general account must be refused by default');

			$founderror = 0;
			foreach ($lettering->errors as $errmsg) {
				if (preg_match('/Cross-fiscal-year matching is not allowed/i', $errmsg)) {
					$founderror++;
				}
			}
			$this->assertEquals(1, $founderror, 'A cross-fiscal-year error must be reported: '.implode(', ', $lettering->errors));

			$alllineslettered = 0;
			foreach ($ids as $id) {
				$line = $this->fetchBookkeepingLine($id);
				if (!empty($line->lettering_code)) {
					$alllineslettered++;
				}
			}
			$this->assertEquals(0, $alllineslettered, 'No line must be lettered when cross-fiscal-year lettering is refused');
		} finally {
			if (isset($savcrossvalue)) {
				$conf->global->ACCOUNTING_LETTERING_ALLOW_CROSS_FISCAL_YEAR = $savcrossvalue;
			}
			if (isset($savchart)) {
				$conf->global->CHARTOFACCOUNTS = $savchart;
			}
			$this->deleteBookkeepingLines($ids);
			if ($accountcreated) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_account WHERE account_number = '".$db->escape('585PHPUNIT')."' AND label = 'PHPUnit test'");
			}
			$fiscalyear1->delete($user);
			$fiscalyear2->delete($user);
			$this->reloadFiscalPeriods();
		}
	}

	/**
	 * Create an open fiscal period and reload the active fiscal periods cache.
	 *
	 * @param	string	$label		Label
	 * @param	string	$datestart	Start date (YYYY-MM-DD)
	 * @param	string	$dateend	End date (YYYY-MM-DD)
	 * @return	Fiscalyear
	 */
	private function createFiscalPeriod($label, $datestart, $dateend)
	{
		global $db, $user;

		$fiscalperiod = new Fiscalyear($db);
		$fiscalperiod->label = $label;
		$fiscalperiod->date_start = dol_stringtotime($datestart);
		$fiscalperiod->date_end = dol_stringtotime($dateend);
		$fiscalperiod->entity = 1;
		$fiscalperiod->statut = Fiscalyear::STATUS_OPEN;
		$this->assertGreaterThan(0, $fiscalperiod->create($user), 'Fiscalyear::create failed: '.$fiscalperiod->error);

		$this->reloadFiscalPeriods();

		return $fiscalperiod;
	}

	/**
	 * Force reload of active and closed fiscal periods cache.
	 *
	 * @return	void
	 */
	private function reloadFiscalPeriods()
	{
		global $db;

		$bookkeeping = new BookKeeping($db);
		$bookkeeping->getCanModifyBookkeepingSQL('', true);
	}

	/**
	 * Create two balanced bookkeeping lines (one debit, one credit of same amount) sharing the same piece number.
	 *
	 * @param	string	$docdate			Date of the transaction (YYYY-MM-DD)
	 * @param	string	$accountnumber		Account number (numero_compte, and subledger_account when auxiliary)
	 * @param	float	$amount				Amount of each line
	 * @param	bool	$usesubledger		True to set subledger_account (auxiliary account), false for general account only
	 * @return	int[]	Array of created bookkeeping rowids
	 */
	private function createBookkeepingLines($docdate, $accountnumber, $amount, $usesubledger = true)
	{
		global $db, $user;

		$ids = array();
		$piecenum = (new BookKeeping($db))->getNextNumMvt('');
		$date = dol_stringtotime($docdate);
		$lines = array(
			array('sens' => 'D', 'debit' => $amount, 'credit' => 0),
			array('sens' => 'C', 'debit' => 0, 'credit' => $amount)
		);

		foreach ($lines as $lineinfo) {
			$line = new BookKeeping($db);
			$line->doc_date = $date;
			$line->doc_type = '';
			$line->doc_ref = 'PHPUNIT-LETTERING';
			$line->numero_compte = $accountnumber;
			$line->label_compte = 'PHPUnit test';
			$line->label_operation = 'PHPUnit lettering test';
			if ($usesubledger) {
				$line->subledger_account = $accountnumber;
				$line->subledger_label = 'PHPUnit test';
			}
			$line->debit = $lineinfo['debit'];
			$line->credit = $lineinfo['credit'];
			$line->montant = $amount;
			$line->sens = $lineinfo['sens'];
			$line->code_journal = 'OD';
			$line->journal_label = 'Miscellaneous';
			$line->piece_num = $piecenum;
			$result = $line->createStd($user, 1, '');
			$this->assertGreaterThan(0, $result, 'BookKeeping::createStd failed: '.$line->errorsToString());
			$ids[] = $line->id;
		}

		return $ids;
	}

	/**
	 * Fetch a bookkeeping line
	 *
	 * @param	int		$id		Rowid of the bookkeeping line
	 * @return	object
	 */
	private function fetchBookkeepingLine($id)
	{
		global $db;

		$resql = $db->query("SELECT lettering_code, date_lettering, matching_general FROM ".MAIN_DB_PREFIX."accounting_bookkeeping WHERE rowid = ".((int) $id));
		$this->assertNotFalse($resql, 'Failed to fetch bookkeeping line '.$id.': '.$db->lasterror());
		$obj = $db->fetch_object($resql);
		$this->assertNotNull($obj, 'Bookkeeping line '.$id.' not found');
		$db->free($resql);

		return $obj;
	}

	/**
	 * Delete bookkeeping lines
	 *
	 * @param	int[]	$ids	Rowids of the bookkeeping lines
	 * @return	void
	 */
	private function deleteBookkeepingLines($ids)
	{
		global $db;

		if (empty($ids)) {
			return;
		}
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_bookkeeping WHERE rowid IN (".$db->sanitize(implode(',', array_map('intval', $ids))).")");
	}

	/**
	 * Return id of the first chart of accounts found into database, 0 if none.
	 *
	 * @return	int
	 */
	private function getChartOfAccountsId()
	{
		global $db;

		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."accounting_system ORDER BY rowid ASC LIMIT 1");
		if (!$resql) {
			return 0;
		}
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		if (!$obj) {
			return 0;
		}

		return (int) $obj->rowid;
	}

	/**
	 * Create a reconcilable account into the current chart of accounts. Delete any previous one first.
	 *
	 * @param	int		$chartid			Id of the chart (accounting_system)
	 * @param	string	$accountnumber		Account number
	 * @return	int		1 if created, 0 if failed
	 */
	private function createReconcilableAccount($chartid, $accountnumber)
	{
		global $db, $conf;

		$resql = $db->query("SELECT s.pcg_version FROM ".MAIN_DB_PREFIX."accounting_system AS s WHERE s.rowid = ".((int) $chartid));
		if (!$resql) {
			return 0;
		}
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		if (!$obj) {
			return 0;
		}

		$pcgversion = $obj->pcg_version;
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_account WHERE account_number = '".$db->escape($accountnumber)."' AND label = 'PHPUnit test'");

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_account (entity, fk_pcg_version, pcg_type, account_number, label, reconcilable)";
		$sql .= " VALUES (".((int) $conf->entity).", '".$db->escape($pcgversion)."', 'XXXX', '".$db->escape($accountnumber)."', 'PHPUnit test', 1)";
		if ($db->query($sql)) {
			return 1;
		}

		return 0;
	}
}
