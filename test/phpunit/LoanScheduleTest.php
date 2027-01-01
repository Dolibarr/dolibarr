<?php
/* Copyright (C) 2026  Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/LoanScheduleTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/loan/class/loan.class.php';
require_once dirname(__FILE__).'/../../htdocs/loan/class/loanschedule.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/loan.lib.php';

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
class LoanScheduleTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $db, $conf;

		if (!isModEnabled('loan')) {
			// Activating a module re-runs its SQL install scripts (CREATE/ALTER TABLE), which causes an
			// implicit commit in MySQL/InnoDB: this activation is real and is NOT undone by the
			// rollback in tearDownAfterClass, exactly like an admin enabling it from Setup > Modules
			// would be (see also FactureTest::setUpBeforeClass(), which similarly disables the
			// blockedlog module for real, outside of any transaction). Do this before starting the
			// test transaction below, so the transaction-open counter stays consistent.
			require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
			$result = activateModule('modLoan');
			self::assertEmpty($result['errors'], 'Failed to activate module loan: '.implode(', ', $result['errors']));
			$conf->setValues($db);
		}

		self::assertTrue(isModEnabled('loan'), 'module loan must be enabled');

		parent::setUpBeforeClass();
	}

	/**
	 * testLoanScheduleCreate
	 *
	 * @return int
	 */
	public function testLoanScheduleCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$loan = new Loan($db);
		$loan->initAsSpecimen();
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, $loan->errorsToString());

		$typepaymentid = dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$this->assertGreaterThan(0, $typepaymentid, 'VIR must be a known active payment type in this environment');

		$localobject = new LoanSchedule($db);
		$localobject->fk_loan = $loanid;
		$localobject->datep = dol_now();
		$localobject->amount_capital = 100;
		$localobject->amount_insurance = 5;
		$localobject->amount_interest = 10;
		$localobject->fk_typepayment = $typepaymentid;
		$result = $localobject->create($user);

		$this->assertGreaterThan(0, $result, $localobject->errorsToString());
		print __METHOD__." result=".$result." fk_loan=".$loanid."\n";
		return $result;
	}

	/**
	 * testLoanScheduleFetch
	 *
	 * @param	int		$id		Id of object
	 * @return	LoanSchedule
	 *
	 * @depends	testLoanScheduleCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testLoanScheduleFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new LoanSchedule($db);
		$result = $localobject->fetch($id);

		$this->assertGreaterThan(0, $result, $localobject->errorsToString());
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertEqualsWithDelta(100.0, (float) $localobject->amount_capital, 0.00001);
		$this->assertEqualsWithDelta(5.0, (float) $localobject->amount_insurance, 0.00001);
		$this->assertEqualsWithDelta(10.0, (float) $localobject->amount_interest, 0.00001);
		$this->assertSame('VIR', $localobject->type_code);

		return $localobject;
	}

	/**
	 * testLoanScheduleUpdate
	 *
	 * @param	LoanSchedule	$localobject	Loan schedule line
	 * @return	LoanSchedule
	 *
	 * @depends	testLoanScheduleFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testLoanScheduleUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->amount_capital = 120;
		$localobject->note_private = 'New note private after update';
		$result = $localobject->update($user);

		$this->assertGreaterThan(0, $result, $localobject->errorsToString());
		print __METHOD__." id=".$localobject->id." result=".$result."\n";

		$localobject->fetch($localobject->id);
		$this->assertEqualsWithDelta(120.0, (float) $localobject->amount_capital, 0.00001);
		$this->assertSame('New note private after update', $localobject->note_private);

		return $localobject;
	}

	/**
	 * testLoanScheduleCalcMonthlyPayments
	 *
	 * Pure calculation, no database access.
	 *
	 * @return void
	 */
	public function testLoanScheduleCalcMonthlyPayments()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new LoanSchedule($db);

		// With no rate, the monthly payment is simply the capital spread evenly over the term
		$this->assertEqualsWithDelta(100.0, (float) $localobject->calcMonthlyPayments(1200, 0, 12), 0.00001);

		// With a rate, standard amortization formula: capital=1200, annual rate=12% (0.01/month), 12 terms
		$this->assertEqualsWithDelta(106.6185464140, (float) $localobject->calcMonthlyPayments(1200, 0.12, 12), 0.0001);

		// No capital or no term: nothing to calculate
		$this->assertSame('', $localobject->calcMonthlyPayments(0, 0.12, 12));
		$this->assertSame('', $localobject->calcMonthlyPayments(1200, 0.12, 0));
	}

	/**
	 * testLoanCalcMonthlyPaymentWithGracePeriod
	 *
	 * Pure calculation testing grace period and amortization handling.
	 *
	 * @return void
	 */
	public function testLoanCalcMonthlyPaymentWithGracePeriod()
	{
		// 12,000 capital, 10% annual rate (0.1), 12 terms, 3 terms of grace period
		$res = loanCalcMonthlyPayment(0, 12000, 0.1, 1, 12, 0, 'amort', 3);

		$this->assertCount(12, $res);

		// Term 1: 0 amort, 100 interest, 12000 remaining capital
		$this->assertEqualsWithDelta(0.0, $res[1]['amort_num'], 0.01);
		$this->assertEqualsWithDelta(100.0, $res[1]['interet'], 0.01);
		$this->assertEqualsWithDelta(100.0, $res[1]['mens_num'], 0.01);
		$this->assertEqualsWithDelta(12000.0, $res[1]['cap_rest'], 0.01);

		// Term 2: 0 amort, 100 interest, 12000 remaining capital
		$this->assertEqualsWithDelta(0.0, $res[2]['amort_num'], 0.01);
		$this->assertEqualsWithDelta(100.0, $res[2]['interet'], 0.01);
		$this->assertEqualsWithDelta(12000.0, $res[2]['cap_rest'], 0.01);

		// Term 3: 0 amort, 100 interest, 12000 remaining capital
		$this->assertEqualsWithDelta(0.0, $res[3]['amort_num'], 0.01);
		$this->assertEqualsWithDelta(100.0, $res[3]['interet'], 0.01);
		$this->assertEqualsWithDelta(12000.0, $res[3]['cap_rest'], 0.01);

		// Term 4: capital 12000 begins amortizing over 9 terms (12 - 4 + 1 = 9)
		$this->assertGreaterThan(0.0, $res[4]['amort_num']);
		$this->assertLessThan(12000.0, $res[4]['cap_rest']);

		// Term 12: final remaining capital is 0
		$this->assertEqualsWithDelta(0.0, $res[12]['cap_rest'], 0.01);

		// Total amortized over all 12 terms must equal initial capital 12000
		$totalAmort = 0;
		foreach ($res as $termData) {
			$totalAmort += $termData['amort_num'];
		}
		$this->assertEqualsWithDelta(12000.0, $totalAmort, 0.05);

		// Also test single term amort update directly without grace_period parameter
		$resSingle = loanCalcMonthlyPayment(0, 12000, 0.1, 1, 12, 0, 'amort');
		$this->assertEqualsWithDelta(0.0, $resSingle[1]['amort_num'], 0.01);
		$this->assertEqualsWithDelta(12000.0, $resSingle[1]['cap_rest'], 0.01);
	}

	/**
	 * testLoanScheduleDelete
	 *
	 * @param	LoanSchedule	$localobject	Loan schedule line
	 * @return	int
	 *
	 * @depends	testLoanScheduleUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testLoanScheduleDelete($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$id = $localobject->id;
		$result = $localobject->delete($user);

		$this->assertGreaterThan(0, $result, $localobject->errorsToString());
		print __METHOD__." id=".$id." result=".$result."\n";
		return $result;
	}

	/**
	 * testLoanRecalculateScheduleSpreadsCharge
	 *
	 * After a rate change, the charge (insurance) of all the payments must still add up to the total entered on the
	 * loan, even when the number of payments changes and when some payments are already paid (issue #44785).
	 *
	 * @return void
	 */
	public function testLoanRecalculateScheduleSpreadsCharge()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// charge, per payment, payments before, rate before, payments paid, rate after, what is kept, payments after,
		// expected charges: paid payments, first recalculated payment, each of the next ones
		$cases = array(
			'longer, none paid' => array(120, 0, 12, 5, 0, 31, 'payment', 15, array(), 8, 8),
			'longer, 3 paid' => array(120, 0, 12, 5, 3, 47, 'payment', 15, array(10, 10, 10), 7.5, 7.5),
			'shorter, none paid' => array(240, 0, 24, 20, 0, 0.5, 'payment', 20, array(), 12, 12),
			'shorter, 6 paid' => array(240, 0, 24, 20, 6, 0.5, 'payment', 22, array(10, 10, 10, 10, 10, 10), 11.25, 11.25),
			'rounding, none paid' => array(100, 0, 12, 5, 0, 31, 'payment', 15, array(), 6.62, 6.67),
			'rounding, 3 paid' => array(100, 0, 12, 5, 3, 47, 'payment', 15, array(8.37, 8.33, 8.33), 6.22, 6.25),
			'same number of payments, 3 paid' => array(100, 0, 12, 5, 3, 8, 'term', 12, array(8.37, 8.33, 8.33), 8.33, 8.33),
			'charge due with every payment, 3 paid' => array(10, 1, 12, 5, 3, 47, 'payment', 15, array(10, 10, 10), 10, 10),
		);

		foreach ($cases as $label => $case) {
			list($amount, $perpayment, $nbterm, $rate, $nbpaid, $newrate, $keep, $newnbterm, $paid, $first, $next) = $case;

			$loan = $this->createLoanWithSchedule($amount, $perpayment, $nbterm, $rate, $nbpaid);

			$schedule = new LoanSchedule($db);
			$this->assertGreaterThan(0, $schedule->fetchAll($loan->id), $label.': '.$schedule->errorsToString());
			$this->assertCount($nbterm, $schedule->lines, $label);
			$capital = (float) $loan->capital;
			for ($i = 0; $i < $nbpaid; $i++) {
				$capital -= (float) $schedule->lines[$i]->amount_capital;
			}

			$result = loanRecalculateSchedule($db, $user, $loan, $schedule->lines, $nbpaid, (float) price2num($capital, 'MT'), $newrate, $keep);
			$this->assertSame('', $result['error'], $label);
			$this->assertEquals($newnbterm, $result['nbterm_new'], $label);

			// Read again what was saved
			$schedule = new LoanSchedule($db);
			$this->assertGreaterThan(0, $schedule->fetchAll($loan->id), $label.': '.$schedule->errorsToString());
			$this->assertCount($newnbterm, $schedule->lines, $label);

			$charges = array();
			$totalcapital = 0.0;
			foreach ($schedule->lines as $line) {
				$charges[(int) $line->datep] = (float) $line->amount_insurance;
				$totalcapital += (float) $line->amount_capital;
			}
			ksort($charges);	// fetchAll() does not sort the lines
			$totalcharge = array_sum($charges);
			foreach (array_values($charges) as $i => $charge) {
				$expected = ($i < $nbpaid ? $paid[$i] : ($i == $nbpaid ? $first : $next));
				$this->assertEqualsWithDelta($expected, $charge, 0.001, $label.': charge of payment '.($i + 1));
			}
			$this->assertCount($newnbterm, $charges, $label.': one payment per date');
			$this->assertEqualsWithDelta($perpayment ? $amount * $newnbterm : $amount, $totalcharge, 0.001, $label.': total charge');
			$this->assertEqualsWithDelta((float) $loan->capital, $totalcapital, 0.001, $label.': total capital');

			foreach ($schedule->lines as $line) {
				$this->assertGreaterThan(0, $line->delete($user), $label.': '.$line->errorsToString());
			}
			$this->assertGreaterThan(0, $loan->delete($user), $label.': '.$loan->errorsToString());
			print __METHOD__." ".$label." nbterm=".$newnbterm." totalcharge=".$totalcharge."\n";
		}
	}

	/**
	 * Create a monthly loan of 12000 and its schedule, the same way as htdocs/loan/schedule.php
	 *
	 * @param	float	$amount			Charge (insurance) of the loan
	 * @param	int		$perpayment		1 = the charge is due with every payment, 0 = it is a total spread over the payments
	 * @param	int		$nbterm			Number of payments
	 * @param	float	$rate			Annual rate in percent
	 * @param	int		$nbpaid			Number of payments already paid
	 * @return	Loan
	 */
	private function createLoanWithSchedule($amount, $perpayment, $nbterm, $rate, $nbpaid)
	{
		global $user, $db;

		$typepaymentid = dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$this->assertGreaterThan(0, $typepaymentid, 'VIR must be a known active payment type in this environment');

		$loan = new Loan($db);
		$loan->initAsSpecimen();
		$loan->capital = 12000;
		$loan->insurance_amount = $amount;
		$loan->charge_per_payment = $perpayment;
		$loan->nbterm = $nbterm;
		$loan->rate = $rate;
		$loan->datestart = dol_mktime(0, 0, 0, 1, 15, 2026);
		$loan->dateend = loanTermDate($loan->datestart, $nbterm - 1);
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, $loan->errorsToString());
		$this->assertGreaterThan(0, $loan->fetch($loanid), $loan->errorsToString());

		$charge = loanChargePerPayment($amount, $perpayment, $nbterm);
		$capital = 12000.0;
		for ($i = 0; $i < $nbterm; $i++) {
			$line = new LoanSchedule($db);
			$payment = (float) price2num($line->calcMonthlyPayments($capital, $rate / 100, $nbterm - $i), 'MT');
			$interest = (float) price2num($capital * $rate / 100 / 12, 'MT');
			$line->fk_loan = $loanid;
			$line->datep = loanTermDate($loan->datestart, $i);
			$line->amount_capital = ($i == $nbterm - 1 ? $capital : (float) price2num($payment - $interest, 'MT'));
			$line->amount_interest = $interest;
			$line->amount_insurance = $charge[0] + ($i == 0 ? $charge[1] : 0);
			$line->fk_typepayment = $typepaymentid;
			$line->fk_bank = ($i < $nbpaid ? 1 : 0);	// A payment is seen as paid when it is linked to a bank line
			$capital = (float) price2num($capital - $line->amount_capital, 'MT');
			$this->assertGreaterThan(0, $line->create($user), $line->errorsToString());
		}

		return $loan;
	}
}
