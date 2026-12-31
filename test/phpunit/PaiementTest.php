<?php
/* Copyright (C) 2010       Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2023       Alexandre Janniaux      <alexandre.janniaux@gmail.com>
 * Copyright (C) 2026       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 *      \file       test/phpunit/PaiementTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the customer payment (Paiement) class.
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */


//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
global $conf, $user, $langs, $db, $mysoc;
require_once dirname(__FILE__) . '/CommonClassTest.class.php';
/**
 * @var DoliDB $db
 * @var Conf $conf
 * @var Translate $langs
 * @var User $user
 */
require_once dirname(__FILE__) . '/../../htdocs/compta/paiement/class/paiement.class.php';
require_once dirname(__FILE__) . '/../../htdocs/compta/facture/class/facture.class.php';
require_once dirname(__FILE__) . '/../../htdocs/compta/bank/class/account.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests on the Paiement (customer payment) class.
 *
 * The tests are chained: a validated invoice is created, then a payment that
 * covers its full TTC amount is created and reconciled with the bank, fetched,
 * its date/reference updated, and finally deleted.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class PaiementTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('invoice'), " module customer invoice must be enabled");
		parent::setUpBeforeClass();
	}

	/**
	 * Create and validate the invoice that the payment will settle.
	 *
	 * @return	int		Id of the validated invoice
	 */
	public function testPaiementPrepareInvoice()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// Force to default setup so validation is not blocked by date controls
		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;

		$invoice = new Facture($db);
		$invoice->initAsSpecimen();
		$result = $invoice->create($user);
		$this->assertLessThan($result, 0, 'Facture::create failed');

		$result = $invoice->validate($user);
		$this->assertLessThan($result, 0, 'Facture::validate failed');

		print __METHOD__ . " invoiceid=" . $invoice->id . " total_ttc=" . $invoice->total_ttc . "\n";
		$this->assertGreaterThan(0, $invoice->total_ttc, 'Specimen invoice should have a positive TTC amount');

		return $invoice->id;
	}

	/**
	 * Create a payment that settles the full TTC of the invoice.
	 *
	 * @param	int		$invoiceid		Id of the invoice to pay
	 * @return	array{paymentid:int,invoiceid:int,amount:float}
	 *
	 * @depends	testPaiementPrepareInvoice
	 */
	public function testPaiementCreate($invoiceid)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$invoice = new Facture($db);
		$invoice->fetch($invoiceid);
		$amount = (float) price2num($invoice->total_ttc, 'MT');

		$payment = new Paiement($db);
		$payment->datepaye     = dol_now();
		$payment->amounts      = array($invoiceid => $amount); // Dispatch the whole amount on the invoice
		$payment->paiementcode = 'LIQ'; // Cash
		$payment->paiementid   = dol_getIdFromCode($db, $payment->paiementcode, 'c_paiement', 'code', 'id', 1);
		$payment->num_payment  = '';
		$payment->note_private = 'Created by PaiementTest';

		// closepaidinvoices=0 on purpose: keep the invoice validated (status 1) so that the
		// deletion test below is allowed (a payment linked to a closed invoice cannot be deleted).
		$paymentid = $payment->create($user, 0);
		print __METHOD__ . " paymentid=" . $paymentid . "\n";
		$this->assertLessThan($paymentid, 0, 'Paiement::create failed: ' . $payment->error);

		// create() must have computed ->amount from the ->amounts array
		$this->assertEquals($amount, (float) price2num($payment->amount, 'MT'), 'Payment amount differs from dispatched amount');

		return array('paymentid' => $paymentid, 'invoiceid' => (int) $invoiceid, 'amount' => $amount);
	}

	/**
	 * Reconcile the payment with a bank account (creates the llx_bank entry).
	 *
	 * @param	array{paymentid:int,invoiceid:int,amount:float}	$data	Data from previous test
	 * @return	array{paymentid:int,invoiceid:int,amount:float}
	 *
	 * @depends	testPaiementCreate
	 */
	public function testPaiementAddToBank($data)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		if (!isModEnabled('bank')) {
			$this->assertTrue(true, 'Bank module disabled, skipping addPaymentToBank');
			return $data;
		}

		// Create a bank account to receive the payment
		$account = new Account($db);
		$account->initAsSpecimen();
		$account->date_solde = dol_now(); // Date of initial balance is required by Account::create
		$accountid = $account->create($user);
		$this->assertLessThan($accountid, 0, 'Account::create failed: ' . $account->error);

		$payment = new Paiement($db);
		$payment->fetch($data['paymentid']);
		$payment->paiementcode = $payment->type_code;
		$payment->amounts = $payment->getAmountsArray();

		$bankline = $payment->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $accountid, '', '');
		print __METHOD__ . " bankline=" . $bankline . "\n";
		$this->assertLessThan($bankline, 0, 'Paiement::addPaymentToBank failed: ' . $payment->error);

		return $data;
	}

	/**
	 * Reload the payment from database and check stored values.
	 *
	 * @param	array{paymentid:int,invoiceid:int,amount:float}	$data	Data from previous test
	 * @return	array{paymentid:int,invoiceid:int,amount:float}
	 *
	 * @depends	testPaiementAddToBank
	 */
	public function testPaiementFetch($data)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$payment = new Paiement($db);
		$result = $payment->fetch($data['paymentid']);
		print __METHOD__ . " result=" . $result . "\n";
		$this->assertLessThan($result, 0, 'Paiement::fetch failed');

		$this->assertEquals($data['paymentid'], $payment->id);
		$this->assertEquals($data['amount'], (float) price2num($payment->amount, 'MT'), 'Stored amount differs');

		return $data;
	}

	/**
	 * The invoice must report the payment in its paid sum (getSommePaiement).
	 *
	 * @param	array{paymentid:int,invoiceid:int,amount:float}	$data	Data from previous test
	 * @return	array{paymentid:int,invoiceid:int,amount:float}
	 *
	 * @depends	testPaiementFetch
	 */
	public function testPaiementInvoiceSommePaiement($data)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$invoice = new Facture($db);
		$invoice->fetch($data['invoiceid']);
		$sum = (float) price2num($invoice->getSommePaiement(), 'MT');
		print __METHOD__ . " sommePaiement=" . $sum . "\n";

		$this->assertEquals($data['amount'], $sum, 'getSommePaiement does not match the payment amount');

		return $data;
	}

	/**
	 * Update the payment date and reference number.
	 *
	 * @param	array{paymentid:int,invoiceid:int,amount:float}	$data	Data from previous test
	 * @return	array{paymentid:int,invoiceid:int,amount:float}
	 *
	 * @depends	testPaiementInvoiceSommePaiement
	 */
	public function testPaiementUpdateDateAndNum($data)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$payment = new Paiement($db);
		$payment->fetch($data['paymentid']);

		// Both updaters return 0 on success
		$result = $payment->update_date(dol_now() - 86400);
		print __METHOD__ . " update_date=" . $result . "\n";
		$this->assertEquals(0, $result, 'Paiement::update_date failed');

		$result = $payment->update_num('CHK-TEST-001');
		print __METHOD__ . " update_num=" . $result . "\n";
		$this->assertEquals(0, $result, 'Paiement::update_num failed');

		return $data;
	}

	/**
	 * Delete the payment and check the invoice is no longer reported as paid.
	 *
	 * @param	array{paymentid:int,invoiceid:int,amount:float}	$data	Data from previous test
	 * @return	void
	 *
	 * @depends	testPaiementUpdateDateAndNum
	 */
	public function testPaiementDelete($data)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$payment = new Paiement($db);
		$payment->fetch($data['paymentid']);
		$result = $payment->delete($user);
		print __METHOD__ . " result=" . $result . "\n";
		$this->assertLessThan($result, 0, 'Paiement::delete failed: ' . $payment->error);

		// After deletion the invoice must report nothing paid anymore
		$invoice = new Facture($db);
		$invoice->fetch($data['invoiceid']);
		$sum = (float) price2num($invoice->getSommePaiement(), 'MT');
		$this->assertEquals(0, $sum, 'Invoice still reports a paid amount after payment deletion');
	}

	/**
	 * Without id, ref or bank line, fetch() must find nothing, not the first payment of the entity.
	 *
	 * @return	void
	 */
	public function testPaiementFetchWithoutIdentifier()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// A payment must exist, otherwise there is no first row to load by mistake
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
		$sql .= " VALUES ('PHPUNIT-FETCH0', ".((int) $conf->entity).", '".$db->idate(dol_now())."', '".$db->idate(dol_now())."', 1,";
		$sql .= " ".((int) dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1)).", 987654, 'PHPUnit fetch without identifier')";
		$this->assertNotFalse($db->query($sql), $db->lasterror());
		$rowid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
		$this->assertGreaterThan(0, $rowid);

		$payment = new Paiement($db);
		$this->assertSame(0, $payment->fetch(0), 'fetch(0) must not load a payment');
		$this->assertSame(0, $payment->fetch(-1), 'fetch(-1) must not load a payment');

		// The lookups by id, by ref and by bank line must still work
		$this->assertGreaterThan(0, $payment->fetch($rowid));
		$this->assertEquals($rowid, $payment->id);
		$payment = new Paiement($db);
		$this->assertGreaterThan(0, $payment->fetch(0, 'PHPUNIT-FETCH0'));
		$this->assertEquals($rowid, $payment->id);
		$payment = new Paiement($db);
		$this->assertGreaterThan(0, $payment->fetch(0, '', 987654));
		$this->assertEquals($rowid, $payment->id);

		$this->assertNotFalse($db->query("DELETE FROM ".MAIN_DB_PREFIX."paiement WHERE rowid = ".((int) $rowid)), $db->lasterror());
	}

	/**
	 * A payment in the invoice currency that settles its whole remaining amount closes the invoice,
	 * even when converting that amount gives one cent less than the sum of the converted lines.
	 *
	 * @return	void
	 */
	public function testPaiementCreateInInvoiceCurrencyClosesInvoice()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;

		// The test needs the multicurrency module and a currency USD declared
		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		$rate = 1.0862009;
		$unitpriceininvoicecurrency = 100.10;

		$invoice = new Facture($db);
		$invoice->initAsSpecimen('nolines');
		$invoice->multicurrency_code = 'USD';
		$invoice->multicurrency_tx = $rate;
		$this->assertLessThan($invoice->create($user), 0, 'Facture::create failed: '.$invoice->error);
		for ($i = 0; $i < 2; $i++) {
			$result = $invoice->addline('Line in invoice currency', 0, 1, 0, 0, 0, 0, 0, '', '', 0, 0, 0, 'HT', 0, Facture::TYPE_STANDARD, -1, 0, '', 0, 0, null, 0, '', array(), 100, 0, null, $unitpriceininvoicecurrency);
			$this->assertLessThan($result, 0, 'Facture::addline failed: '.$invoice->error);
		}
		$this->assertLessThan($invoice->validate($user), 0, 'Facture::validate failed: '.$invoice->error);
		$invoice->fetch($invoice->id);

		$amountininvoicecurrency = (float) price2num($invoice->multicurrency_total_ttc, 'MT');
		$this->assertNotEquals((float) price2num($amountininvoicecurrency / $rate, 'MT'), (float) price2num($invoice->total_ttc, 'MT'), 'Test needs lines whose converted sum differs from the converted total');

		$payment = new Paiement($db);
		$payment->datepaye = dol_now();
		$payment->multicurrency_amounts = array($invoice->id => $amountininvoicecurrency);
		$payment->multicurrency_code = array($invoice->id => 'USD');
		$payment->multicurrency_tx = array($invoice->id => $rate);
		$payment->paiementcode = 'LIQ';
		$payment->paiementid = dol_getIdFromCode($db, $payment->paiementcode, 'c_paiement', 'code', 'id', 1);
		$paymentid = $payment->create($user, 1);
		$this->assertLessThan($paymentid, 0, 'Paiement::create failed: '.$payment->error);

		$invoice->fetch($invoice->id);
		$this->assertEquals((float) price2num($invoice->total_ttc, 'MT'), (float) price2num($payment->amount, 'MT'), 'Payment amount in company currency differs from the invoice total');
		$this->assertEquals(Facture::STATUS_CLOSED, $invoice->status, 'Invoice fully paid in its currency is not closed');

		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}

	/**
	 * Protect payment dates from diverging from reconciled or linked bank lines.
	 *
	 * @return	void
	 */
	public function testPaiementUpdateDateProtection()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';

		$fk_paiement = (int) dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$origdate = dol_mktime(12, 0, 0, 6, 15, 2026);
		$newdate = dol_mktime(12, 0, 0, 6, 20, 2026);
		$origymd = dol_print_date($origdate, '%Y-%m-%d');
		$newymd = dol_print_date($newdate, '%Y-%m-%d');

		$paymentids = array();
		$supplierpaymentids = array();
		$bankids = array();

		try {
			// 1. Unlinked payment: update_date() succeeds and updates datep
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-UNLINKED', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", 0, 'PHPUnit date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$pid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
			$paymentids[] = $pid;

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($pid));
			$this->assertSame(0, $payment->update_date($newdate), 'Paiement::update_date failed: '.$payment->error);
			$this->assertSame($newymd, $this->fetchDateYmd('paiement', 'datep', $pid));

			// 2. Legacy pending bank line (rappro IS NULL): both datep and bank dates update
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank (datec, datev, dateo, amount, fk_account, rappro, label)";
			$sql .= " VALUES ('".$db->idate($origdate)."', '".$db->escape($origymd)."', '".$db->escape($origymd)."', 10, 0, NULL, 'PHPUnit legacy null rappro')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$bidnull = (int) $db->last_insert_id(MAIN_DB_PREFIX.'bank');
			$bankids[] = $bidnull;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-NULL', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bidnull.", 'PHPUnit date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$pidnull = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
			$paymentids[] = $pidnull;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bidnull.", ".$pidnull.", '', '(paiement)', 'payment')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($pidnull));
			$this->assertSame(0, $payment->update_date($newdate), 'Paiement::update_date failed: '.$payment->error);
			$this->assertSame($newymd, $this->fetchDateYmd('paiement', 'datep', $pidnull));
			$this->assertSame($newymd, $this->fetchDateYmd('bank', 'dateo', $bidnull));
			$this->assertSame($newymd, $this->fetchDateYmd('bank', 'datev', $bidnull));

			// 3. Reconciled bank line (rappro = 1): refused with -3, nothing modified
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank (datec, datev, dateo, amount, fk_account, rappro, label)";
			$sql .= " VALUES ('".$db->idate($origdate)."', '".$db->escape($origymd)."', '".$db->escape($origymd)."', 10, 0, 1, 'PHPUnit reconciled')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$bidrec = (int) $db->last_insert_id(MAIN_DB_PREFIX.'bank');
			$bankids[] = $bidrec;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-REC', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bidrec.", 'PHPUnit date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$pidrec = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
			$paymentids[] = $pidrec;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bidrec.", ".$pidrec.", '', '(paiement)', 'payment')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($pidrec));
			$this->assertSame(-3, $payment->update_date($newdate));
			$this->assertSame('ErrorCantUpdatePaymentDateReconciliated', $payment->error);
			$this->assertSame($origymd, $this->fetchDateYmd('paiement', 'datep', $pidrec));
			$this->assertSame($origymd, $this->fetchDateYmd('bank', 'dateo', $bidrec));
			$this->assertSame($origymd, $this->fetchDateYmd('bank', 'datev', $bidrec));

			// 4. Legacy fk_bank-only link (no llx_bank_url) reconciled: still refused with -3
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-FKONLY', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bidrec.", 'PHPUnit date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$pidfk = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
			$paymentids[] = $pidfk;

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($pidfk));
			$this->assertSame(-3, $payment->update_date($newdate));
			$this->assertSame('ErrorCantUpdatePaymentDateReconciliated', $payment->error);
			$this->assertSame($origymd, $this->fetchDateYmd('paiement', 'datep', $pidfk));

			// 5. Multiple linked bank lines (1 pending + 1 reconciled): refused, pending line untouched
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank (datec, datev, dateo, amount, fk_account, rappro, label)";
			$sql .= " VALUES ('".$db->idate($origdate)."', '".$db->escape($origymd)."', '".$db->escape($origymd)."', 10, 0, 0, 'PHPUnit pending sibling')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$bidpend = (int) $db->last_insert_id(MAIN_DB_PREFIX.'bank');
			$bankids[] = $bidpend;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-MULTI', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bidpend.", 'PHPUnit date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$pidmulti = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
			$paymentids[] = $pidmulti;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bidpend.", ".$pidmulti.", '', '(paiement)', 'payment')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bidrec.", ".$pidmulti.", '', '(paiement)', 'payment')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($pidmulti));
			$this->assertSame(-3, $payment->update_date($newdate));
			$this->assertSame('ErrorCantUpdatePaymentDateReconciliated', $payment->error);
			$this->assertSame($origymd, $this->fetchDateYmd('paiement', 'datep', $pidmulti));
			$this->assertSame($origymd, $this->fetchDateYmd('bank', 'dateo', $bidpend));

			// 6. Supplier payment (PaiementFourn inherits update_date): reconciled link refused with -3
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiementfourn (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-FDATE-REC', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bidrec.", 'PHPUnit supplier date protection')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$spid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiementfourn');
			$supplierpaymentids[] = $spid;

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bidrec.", ".$spid.", '', '(paiement)', 'payment_supplier')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());

			$spayment = new PaiementFourn($db);
			$this->assertGreaterThan(0, $spayment->fetch($spid));
			$this->assertSame(-3, $spayment->update_date($newdate));
			$this->assertSame('ErrorCantUpdatePaymentDateReconciliated', $spayment->error);
			$this->assertSame($origymd, $this->fetchDateYmd('paiementfourn', 'datep', $spid));
		} finally {
			if (!empty($bankids)) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank IN (".$db->sanitize(implode(',', $bankids)).")");
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank WHERE rowid IN (".$db->sanitize(implode(',', $bankids)).")");
			}
			if (!empty($paymentids)) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."paiement WHERE rowid IN (".$db->sanitize(implode(',', $paymentids)).")");
			}
			if (!empty($supplierpaymentids)) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."paiementfourn WHERE rowid IN (".$db->sanitize(implode(',', $supplierpaymentids)).")");
			}
		}
	}

	/**
	 * Refuse payment date edits when a linked bank transaction is already in accounting.
	 *
	 * @return	void
	 */
	public function testPaiementUpdateDateBlockedWhenInAccounting()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		if (!isModEnabled('accounting')) {
			$this->markTestSkipped('Accounting module is disabled');
		}

		$fk_paiement = (int) dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$origdate = dol_mktime(12, 0, 0, 6, 15, 2026);
		$newdate = dol_mktime(12, 0, 0, 6, 20, 2026);
		$origymd = dol_print_date($origdate, '%Y-%m-%d');

		$bankid = 0;
		$paymentid = 0;
		$bookkeepingid = 0;

		try {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank (datec, datev, dateo, amount, fk_account, rappro, label)";
			$sql .= " VALUES ('".$db->idate($origdate)."', '".$db->escape($origymd)."', '".$db->escape($origymd)."', 10, 0, 0, 'PHPUnit accounted')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$bankid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'bank');

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, note)";
			$sql .= " VALUES ('PHPUNIT-DATE-ACCT', ".((int) $conf->entity).", '".$db->idate($origdate)."', '".$db->idate($origdate)."', 10, ".$fk_paiement.", ".$bankid.", 'PHPUnit accounting lock')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$paymentid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'paiement');

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bank_url (fk_bank, url_id, url, label, type)";
			$sql .= " VALUES (".$bankid.", ".$paymentid.", '', '(paiement)', 'payment')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_bookkeeping (entity, piece_num, doc_date, doc_type, doc_ref, fk_doc, fk_docdet, numero_compte, label_compte, debit, credit, fk_user_author, code_journal)";
			$sql .= " VALUES (".((int) $conf->entity).", 999999, '".$db->escape($origymd)."', 'bank', 'PHPUNIT-DATE-ACCT', ".$bankid.", 0, '512', 'Bank', 10, 0, ".((int) $user->id).", 'BQ')";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
			$bookkeepingid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'accounting_bookkeeping');

			$payment = new Paiement($db);
			$this->assertGreaterThan(0, $payment->fetch($paymentid));
			$this->assertSame(-4, $payment->update_date($newdate));
			$this->assertSame('ErrorCantUpdatePaymentDateInAccounting', $payment->error);
			$this->assertSame($origymd, $this->fetchDateYmd('paiement', 'datep', $paymentid));
			$this->assertSame($origymd, $this->fetchDateYmd('bank', 'dateo', $bankid));
			$this->assertSame($origymd, $this->fetchDateYmd('bank', 'datev', $bankid));
		} finally {
			if ($bookkeepingid > 0) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_bookkeeping WHERE rowid = ".((int) $bookkeepingid));
			}
			if ($bankid > 0) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".((int) $bankid));
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank WHERE rowid = ".((int) $bankid));
			}
			if ($paymentid > 0) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."paiement WHERE rowid = ".((int) $paymentid));
			}
		}
	}

	/**
	 * Fetch a date column formatted as YYYY-MM-DD for assertions.
	 *
	 * @param	string	$table	Table name without prefix
	 * @param	string	$column	Date column name
	 * @param	int		$rowid	Row ID
	 * @return	string
	 */
	private function fetchDateYmd($table, $column, $rowid)
	{
		global $db;

		$sql = "SELECT ".$column." as d FROM ".MAIN_DB_PREFIX.$table." WHERE rowid = ".((int) $rowid);
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, $db->lasterror());
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		$this->assertIsObject($obj);
		return dol_print_date($db->jdate($obj->d), '%Y-%m-%d');
	}

	/**
	 * Create and validate a customer invoice of 110 USD including tax, that is 100 in company currency at the invoice rate of 1.1.
	 *
	 * @param	int		$type	Type of invoice (Facture::TYPE_STANDARD or Facture::TYPE_DEPOSIT)
	 * @return	Facture			Validated invoice
	 */
	private function createInvoiceOf110Usd($type)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;
		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		$invoice = new Facture($db);
		$invoice->initAsSpecimen('nolines');
		$invoice->type = $type;
		$invoice->multicurrency_code = 'USD';
		$invoice->multicurrency_tx = 1.1;
		$this->assertGreaterThan(0, $invoice->create($user), 'Facture::create failed: '.$invoice->error);
		$result = $invoice->addline('Line in invoice currency', 0, 1, 10, 0, 0, 0, 0, '', '', 0, 0, 0, 'HT', 0, Facture::TYPE_STANDARD, -1, 0, '', 0, 0, null, 0, '', array(), 100, 0, null, 100);
		$this->assertGreaterThan(0, $result, 'Facture::addline failed: '.$invoice->error);
		$this->assertGreaterThan(0, $invoice->validate($user), 'Facture::validate failed: '.$invoice->error);
		$invoice->fetch($invoice->id);

		$this->assertEquals(110, (float) $invoice->multicurrency_total_ttc, 'Total of the test invoice in USD');
		$this->assertEquals(100, (float) $invoice->total_ttc, 'Total of the test invoice in company currency');

		return $invoice;
	}

	/**
	 * Pay an invoice in USD with an amount entered in both currencies.
	 *
	 * @param	Facture	$invoice			Invoice to pay
	 * @param	float	$amount				Amount in company currency
	 * @param	float	$multicurrency_amount	Amount in USD
	 * @return	Paiement				Payment, with an id only if it was created
	 */
	private function payRealAmounts($invoice, $amount, $multicurrency_amount)
	{
		global $user, $db;

		$payment = new Paiement($db);
		$payment->datepaye = dol_now();
		$payment->amounts = array($invoice->id => $amount);
		$payment->multicurrency_amounts = array($invoice->id => $multicurrency_amount);
		$payment->multicurrency_code = array($invoice->id => 'USD');
		$payment->multicurrency_tx = array($invoice->id => $invoice->multicurrency_tx);
		$payment->paiementcode = 'LIQ';
		$payment->paiementid = dol_getIdFromCode($db, $payment->paiementcode, 'c_paiement', 'code', 'id', 1);
		$payment->create($user, 1);
		$invoice->fetch($invoice->id);

		return $payment;
	}

	/**
	 * With the option MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS, a payment keeps the two amounts entered, stores the rate they give
	 * and the invoice is closed on its balance in its own currency. Without the option, nothing changes.
	 *
	 * @return	void
	 */
	public function testPaiementRealAmounts()
	{
		global $conf, $db;
		$conf = $this->savconf;
		$db = $this->savdb;
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');

		// array(option, amount entered in company currency, amount entered in USD, expected amount in company currency, expected rate, expected to be closed)
		$cases = array(
			array(1, 104, 110, 104, 1.05769231, true),	// Exchange loss: the balance in company currency is -4
			array(1, 96, 110, 96, 1.14583333, true),	// Exchange gain: the balance in company currency is 4
			array(1, 100, 55, 100, 0.55, false),		// Half paid in USD, whatever the amount in company currency is
			array(0, 104, 110, 100, 1.1, true),			// Without the option, the amount is converted at the invoice rate
		);

		foreach ($cases as $case) {
			$label = 'option='.$case[0].' amounts='.$case[1].'/'.$case[2].' USD';
			$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = $case[0];

			$invoice = $this->createInvoiceOf110Usd(Facture::TYPE_STANDARD);
			$payment = $this->payRealAmounts($invoice, $case[1], $case[2]);
			$this->assertGreaterThan(0, $payment->id, $label.' Paiement::create failed: '.$payment->error);

			$resql = $db->query("SELECT amount, multicurrency_amount, multicurrency_code, multicurrency_tx FROM ".MAIN_DB_PREFIX."paiement_facture WHERE fk_paiement = ".((int) $payment->id)." AND fk_facture = ".((int) $invoice->id));
			$this->assertNotFalse($resql, $db->lasterror());
			$obj = $db->fetch_object($resql);
			$db->free($resql);
			$this->assertIsObject($obj, $label);
			print __METHOD__.' '.$label.' stored='.$obj->amount.'/'.$obj->multicurrency_amount.' tx='.$obj->multicurrency_tx.' status='.$invoice->status."\n";

			$this->assertEquals($case[3], (float) $obj->amount, $label.' amount');
			$this->assertEquals($case[2], (float) $obj->multicurrency_amount, $label.' multicurrency_amount');
			$this->assertEquals('USD', $obj->multicurrency_code, $label.' multicurrency_code');
			$this->assertEqualsWithDelta($case[4], (float) $obj->multicurrency_tx, 0.00000001, $label.' multicurrency_tx');
			$this->assertEquals($case[5] ? Facture::STATUS_CLOSED : Facture::STATUS_VALIDATED, $invoice->status, $label.' status of invoice');
		}

		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = $savoption;
		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}

	/**
	 * With the option MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS, two amounts with opposite signs are refused and nothing is paid.
	 *
	 * @return	void
	 */
	public function testPaiementRealAmountsWithOppositeSigns()
	{
		global $conf;
		$conf = $this->savconf;
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;

		$invoice = $this->createInvoiceOf110Usd(Facture::TYPE_STANDARD);
		$payment = $this->payRealAmounts($invoice, -104, 110);

		$this->assertEmpty($payment->id, 'The payment must be refused');
		$this->assertNotEmpty($payment->error);
		$this->assertEquals(0, (float) $invoice->getSommePaiement(), 'Nothing must be paid');
		$this->assertEquals(Facture::STATUS_VALIDATED, $invoice->status);

		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = $savoption;
		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}

	/**
	 * With the option MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS, the discount created when a deposit is paid is worth the amount
	 * really paid in company currency, and keeps the currency, the amount in currency and the real rate.
	 *
	 * @return	void
	 */
	public function testPaiementRealAmountsOfDeposit()
	{
		global $conf, $db;
		$conf = $this->savconf;
		$db = $this->savdb;
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;

		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
		$invoice = $this->createInvoiceOf110Usd(Facture::TYPE_DEPOSIT);
		$payment = $this->payRealAmounts($invoice, 104, 110);
		$this->assertGreaterThan(0, $payment->id, 'Paiement::create failed: '.$payment->error);
		$this->assertEquals(Facture::STATUS_CLOSED, $invoice->status, 'The deposit must be closed');

		$discount = new DiscountAbsolute($db);
		$this->assertGreaterThan(0, $discount->fetch(0, $invoice->id), 'No discount was created for the deposit');
		$this->assertEquals(104, (float) price2num($discount->amount_ttc, 'MT'), 'amount_ttc');
		$this->assertEquals(94.55, (float) price2num($discount->amount_ht, 'MT'), 'amount_ht');
		$this->assertEquals(110, (float) price2num($discount->multicurrency_amount_ttc, 'MT'), 'multicurrency_amount_ttc');

		// Read in database, because the properties are not all loaded by fetch()
		$resql = $db->query("SELECT multicurrency_code, multicurrency_tx FROM ".MAIN_DB_PREFIX."societe_remise_except WHERE rowid = ".((int) $discount->id));
		$this->assertNotFalse($resql, $db->lasterror());
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		$this->assertIsObject($obj);
		$this->assertEquals('USD', $obj->multicurrency_code, 'multicurrency_code');
		$this->assertEqualsWithDelta(1.05769231, (float) $obj->multicurrency_tx, 0.00000001, 'multicurrency_tx');

		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = $savoption;
		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}
}
