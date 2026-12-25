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
	 * Count the payments of a loan, and the terms of its schedule that are linked to a payment and to its bank line
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	int		$loanid		Loan ID
	 * @return	int[]				Number of payments, number of terms correctly linked
	 */
	private function countPayments($db, $loanid)
	{
		$counts = array();
		$sql = "SELECT COUNT(p.rowid) as nb, COUNT(ls.rowid) as nblinked";
		$sql .= " FROM ".MAIN_DB_PREFIX."payment_loan as p";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."loan_schedule as ls ON ls.fk_payment_loan = p.rowid AND ls.fk_bank = p.fk_bank AND ls.datep = p.datep AND p.fk_bank > 0";
		$sql .= " WHERE p.fk_loan = ".((int) $loanid);
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, $db->lasterror());
		$obj = $db->fetch_object($resql);
		$counts[] = (int) $obj->nb;
		$counts[] = (int) $obj->nblinked;

		return $counts;
	}

	/**
	 * testLoanScheduleCreatePaymentsOfDueTerms
	 *
	 * @return void
	 */
	public function testLoanScheduleCreatePaymentsOfDueTerms()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/core/lib/date.lib.php';
		require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
		require_once dirname(__FILE__).'/../../htdocs/loan/class/paymentloan.class.php';

		if (!isModEnabled('bank')) {
			$this->markTestSkipped('module bank must be enabled');
		}

		$typepaymentid = dol_getIdFromCode($db, 'PRE', 'c_paiement', 'code', 'id', 1);
		$now = dol_now();

		$account = new Account($db);
		$account->initAsSpecimen();
		$account->ref = 'LOAN'.dol_print_date($now, '%H%M%S');
		$account->label = $account->ref;
		$account->date_solde = $now;
		$accountid = $account->create($user);
		$this->assertGreaterThan(0, $accountid, $account->errorsToString());

		// One term too old for the limit of 30 days, two terms due (one of them today), one term to come
		$loan = new Loan($db);
		$loan->initAsSpecimen();
		$loan->fk_bank = $accountid;
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, $loan->errorsToString());
		$termids = array();
		foreach (array(-60, -29, 0, 5) as $nbdays) {
			$term = new LoanSchedule($db);
			$term->fk_loan = $loanid;
			$term->datep = dol_time_plus_duree($now, $nbdays, 'd');
			$term->amount_capital = 100;
			$term->amount_insurance = 5;
			$term->amount_interest = 10;
			$term->fk_typepayment = $typepaymentid;
			$termids[$nbdays] = $term->create($user);
			$this->assertGreaterThan(0, $termids[$nbdays], $term->errorsToString());
		}

		$cron = new LoanSchedule($db);
		$this->assertSame(0, $cron->createPaymentsOfDueTerms(30), $cron->error);
		$this->assertSame(array(2, 2), $this->countPayments($db, $loanid), 'Only the terms due within the limit must be paid');
		$this->assertEqualsWithDelta(-230.0, (float) $account->solde(0), 0.00001);
		$loan->fetch($loanid);
		$this->assertEquals(Loan::STATUS_STARTED, $loan->paid);

		// A second run must not pay the same terms again
		$this->assertSame(0, $cron->createPaymentsOfDueTerms(30), $cron->error);
		$this->assertSame(array(2, 2), $this->countPayments($db, $loanid));

		// A payment deleted by a user must not be created again
		$term = new LoanSchedule($db);
		$term->fetch($termids[0]);
		$payment = new PaymentLoan($db);
		$payment->fetch($term->fk_payment_loan);
		$this->assertGreaterThan(0, $payment->delete($user), $payment->errorsToString());
		$this->assertSame(0, $cron->createPaymentsOfDueTerms(30), $cron->error);
		$this->assertSame(array(1, 1), $this->countPayments($db, $loanid));

		// Without limit, the old term is paid too, but the loan still has unpaid terms
		$this->assertSame(0, $cron->createPaymentsOfDueTerms(0), $cron->error);
		$this->assertSame(array(2, 2), $this->countPayments($db, $loanid));
		$loan->fetch($loanid);
		$this->assertEquals(Loan::STATUS_STARTED, $loan->paid);

		// The loan is classified as paid with its last term
		$loan2 = new Loan($db);
		$loan2->initAsSpecimen();
		$loan2->fk_bank = $accountid;
		$loan2id = $loan2->create($user);
		$term = new LoanSchedule($db);
		$term->fk_loan = $loan2id;
		$term->datep = $now;
		$term->amount_capital = 100;
		$term->amount_insurance = 0;
		$term->amount_interest = 0;
		$term->fk_typepayment = $typepaymentid;
		$this->assertGreaterThan(0, $term->create($user), $term->errorsToString());
		$this->assertSame(0, $cron->createPaymentsOfDueTerms(30), $cron->error);
		$loan2->fetch($loan2id);
		$this->assertEquals(Loan::STATUS_PAID, $loan2->paid);

		// A loan without bank account is reported as an error, and nothing is created for it
		$loan3 = new Loan($db);
		$loan3->initAsSpecimen();
		$loan3->fk_bank = 0;
		$loan3id = $loan3->create($user);
		$term->fk_loan = $loan3id;
		$term->fk_bank = 0;
		$term->fk_payment_loan = 0;
		$this->assertGreaterThan(0, $term->create($user), $term->errorsToString());
		$this->assertNotSame(0, $cron->createPaymentsOfDueTerms(30));
		$this->assertNotEmpty($cron->error);
		$this->assertSame(array(0, 0), $this->countPayments($db, $loan3id));
	}
}
