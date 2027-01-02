<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2017 Juanjo Menent        <jmenent@2byte.es>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026       Joachim Kueter          <git-jk@bloxera.com>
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
 *      \file       test/phpunit/FactureFournisseurTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture-rec.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/action/class/actioncomm.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/paiementfourn.class.php';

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
class FactureFournisseurTest extends CommonClassTest
{
	/**
	 * Create an index line (llx_ecm_files) for a file attached to an object
	 *
	 * @param	DoliDB		$db			Database handler
	 * @param	User		$user		User
	 * @param	string		$filepath	Path relative to DOL_DATA_ROOT, as stored by the index
	 * @param	string		$filename	File name
	 * @param	CommonObject	$object		Object the file is attached to
	 * @return	int						Id of the index line
	 */
	private function createEcmFileIndex($db, $user, $filepath, $filename, $object)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmfiles.class.php';

		$ecmfile = new EcmFiles($db);
		$ecmfile->filepath = $filepath;
		$ecmfile->filename = $filename;
		$ecmfile->label = md5($filepath.'/'.$filename);
		$ecmfile->fullpath_orig = $filename;
		$ecmfile->gen_or_uploaded = 'uploaded';
		$ecmfile->entity = $conf->entity;
		$ecmfile->src_object_type = $object->table_element;
		$ecmfile->src_object_id = $object->id;
		$result = $ecmfile->create($user);
		$this->assertGreaterThan(0, $result, $ecmfile->errorsToString());

		return $result;
	}

	/**
	 * testFactureFournisseurCreate
	 *
	 * @return int
	 */
	public function testFactureFournisseurCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new FactureFournisseur($db);
		$localobject->initAsSpecimen();
		$result = $localobject->create($user);

		$this->assertLessThan($result, 0, $localobject->errorsToString());
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testFactureFournisseurFetch
	 *
	 * @param	int		$id		If supplier invoice
	 * @return	void
	 *
	 * @depends	testFactureFournisseurCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFournisseurFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new FactureFournisseur($db);
		$result = $localobject->fetch($id);

		$this->assertLessThan($result, 0, $localobject->errorsToString());
		print __METHOD__." id=".$id." result=".$result."\n";
		return $localobject;
	}

	/**
	 * testFactureFournisseurUpdate
	 *
	 * @param	FactureFournisseur	$localobject	Supplier invoice
	 * @return	int
	 *
	 * @depends	testFactureFournisseurFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFournisseurUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->note = 'New note after update';
		$result = $localobject->update($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0, $localobject->errorsToString());
		return $localobject;
	}

	/**
	 * testFactureFournisseurValid
	 *
	 * @param	FactureFournisseur	$localobject	Supplier invoice
	 * @return	void
	 *
	 * @depends	testFactureFournisseurUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFournisseurValid($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $localobject->validate($user);
		print __METHOD__." id=".$localobject->id." result=".$result."\n";

		$this->assertLessThan($result, 0, $localobject->errorsToString());
		return $localobject;
	}

	/**
	 * Check the supplier payment reference at trigger time and after creation.
	 *
	 * @param	FactureFournisseur	$invoice	Validated supplier invoice
	 * @return	void
	 *
	 * @depends testFactureFournisseurValid
	 */
	public function testSupplierPaymentCreateReference($invoice)
	{
		global $db, $user;

		$triggerRef = null;
		$payment = $this->createPartialMock(PaiementFourn::class, array('call_trigger'));
		$payment->db = $db;
		$payment->expects($this->once())->method('call_trigger')
			->with('PAYMENT_SUPPLIER_CREATE', $user)
			->willReturnCallback(function () use ($payment, &$triggerRef) {
				$triggerRef = $payment->ref;
				return 0;
			});
		$payment->datepaye = dol_now();
		$payment->amounts = array($invoice->id => $invoice->total_ttc);
		$payment->paiementid = dol_getIdFromCode($db, 'LIQ', 'c_paiement', 'code', 'id', 1);
		$paymentid = $payment->create($user);
		$this->assertGreaterThan(0, $paymentid, $payment->errorsToString());

		try {
			$storedPayment = new PaiementFourn($db);
			$this->assertGreaterThan(0, $storedPayment->fetch($paymentid));
			$this->assertNotEmpty($payment->ref);
			$this->assertSame($storedPayment->ref, $payment->ref);
			$this->assertSame($storedPayment->ref, $triggerRef);
		} finally {
			$payment->delete($user, 1);
		}
	}

	/**
	 * testFactureFournisseurOther
	 *
	 * @param	FactureFournisseur	$localobject		Supplier invoice
	 * @return	void
	 *
	 * @depends testFactureFournisseurValid
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFournisseurOther($localobject)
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

		return $localobject->id;
	}

	/**
	 * testFactureFournisseurDelete
	 *
	 * @param	int		$id		Id of supplier invoice
	 * @return	void
	 *
	 * @depends	testFactureFournisseurOther
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFournisseurDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new FactureFournisseur($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0, $localobject->errorsToString());
		return $result;
	}

	/**
	 * testFactureFournisseurPointOfTaxLockedAfterValidation
	 *
	 * The point of tax date of a validated supplier invoice can't be changed by update(), other updates still work,
	 * and it can be changed again once the invoice is back to draft.
	 *
	 * @return void
	 */
	public function testFactureFournisseurPointOfTaxLockedAfterValidation()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$langs->loadLangs(array("main", "bills"));

		// Own supplier and free text line, so the test doesn't depend on demo data
		$soc = new Societe($db);
		$soc->name = 'Test supplier point of tax lock '.dol_print_date(dol_now(), 'dayhourlog');
		$soc->fournisseur = 1;
		$soc->code_fournisseur = -1;
		$this->assertGreaterThan(0, $soc->create($user), $soc->errorsToString());

		$localobject = new FactureFournisseur($db);
		$localobject->socid = $soc->id;
		$localobject->ref_supplier = 'SUPPLIER-POINTOFTAX-'.dol_print_date(dol_now(), 'dayhourlog');
		$localobject->type = FactureFournisseur::TYPE_STANDARD;
		$localobject->date = dol_mktime(0, 0, 0, 10, 15, 2026);
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 9, 30, 2026);
		$this->assertGreaterThan(0, $localobject->create($user), $localobject->errorsToString());
		$this->assertGreaterThan(0, $localobject->addline('Service', 100, 19, 0, 0, 1), $localobject->errorsToString());
		$this->assertGreaterThan(0, $localobject->validate($user), $localobject->errorsToString());

		// Validated: the date can't be changed, other fields can
		$localobject->fetch($localobject->id);
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$result = $localobject->update($user);
		print __METHOD__." result=".$result." error=".$localobject->error."\n";
		$this->assertLessThan(0, $result);
		$this->assertEquals($langs->trans("ErrorPointOfTaxOfValidatedInvoiceCantBeChanged", $localobject->ref), $localobject->error);

		// Status set to draft only on the object (as a PUT on the API can do): still refused
		$localobject->fetch($localobject->id);
		$localobject->status = FactureFournisseur::STATUS_DRAFT;
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$this->assertLessThan(0, $localobject->update($user));

		$localobject->fetch($localobject->id);
		$this->assertEquals('2026-09-30', dol_print_date($localobject->date_pointoftax, '%Y-%m-%d'));
		$localobject->label = 'Point of tax lock';
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());

		// Back to draft: the date can be changed again
		$this->assertGreaterThan(0, $localobject->setDraft($user), $localobject->errorsToString());
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());
	}

	/**
	 * testSendEmailsRemindersOncePerDay
	 *
	 * The reminder of a supplier invoice already sent today is not sent again, even if the label of its event is longer than 128 characters
	 * (it is truncated when saved). A job that differs only by the recipient has its own memory.
	 *
	 * @return void
	 */
	public function testSendEmailsRemindersOncePerDay()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savmailfrom = getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
		$conf->global->MAIN_MAIL_EMAIL_FROM = 'noreply@example.com';

		$soc = new Societe($db);
		$soc->name = 'Test supplier reminder '.dol_print_date(dol_now(), 'dayhourlog');
		$soc->fournisseur = 1;
		$soc->code_fournisseur = -1;
		$this->assertGreaterThan(0, $soc->create($user), $soc->errorsToString());

		// Validated and unpaid invoice, due 7 days ago
		$invoice = new FactureFournisseur($db);
		$invoice->socid = $soc->id;
		$invoice->ref_supplier = 'SUPPLIER-REMINDER-'.dol_print_date(dol_now(), 'dayhourlog');
		$invoice->type = FactureFournisseur::TYPE_STANDARD;
		$invoice->date = dol_now();
		$this->assertGreaterThan(0, $invoice->create($user), $invoice->errorsToString());
		$this->assertGreaterThan(0, $invoice->addline('Service', 100, 19, 0, 0, 1), $invoice->errorsToString());
		$this->assertGreaterThan(0, $invoice->validate($user), $invoice->errorsToString());
		$duedate = dol_get_first_hour(dol_time_plus_duree(dol_now(), -7, 'd'), 'gmt');
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture_fourn SET paye = 0, date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $invoice->id));

		// The reminder was already sent today: its event has a label longer than 128 characters, so it is truncated when saved, and with a quote, so it is sanitized
		$template = '"Reminder" template with a very long name to check that the event of a reminder already sent is still found';
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'invoice_supplier_send', 0, '".$db->idate(dol_now())."', '".$db->escape($template)."', 990, '1', 1, 'Topic', 0, 'Content')");
		$event = new ActionComm($db);
		$event->type_code = 'AC_OTH_AUTO';
		$event->code = 'AC_EMAIL';
		$event->label = 'sendEmailsRemindersOnInvoiceDueDateOK (nbdays=-7 paymentmode=all datetouse=duedate forcerecipient=a@b.co template='.$template.')';
		$event->socid = $soc->id;
		$event->elementtype = 'invoice_supplier';
		$event->elementid = $invoice->id;
		$event->datep = dol_now();
		$event->datef = $event->datep;
		$event->percentage = -1;
		$event->authorid = $user->id;
		$event->userownerid = $user->id;
		$this->assertGreaterThan(128, dol_strlen($event->label));
		$this->assertGreaterThan(0, $event->create($user), (string) $event->error);

		// Mails are disabled here: a reminder sent again fails to be sent and the job returns the error
		$localobject = new FactureFournisseur($db);
		$localobject->sendEmailsRemindersOnSupplierInvoiceDueDate(-7, 'all', $template, 'duedate', 'a@b.co');
		$this->assertEquals('', $localobject->error, 'The reminder was sent again');

		// Another job that differs only by the recipient has its own memory, even if the label is truncated: its reminder is sent
		$localobject->sendEmailsRemindersOnSupplierInvoiceDueDate(-7, 'all', $template, 'duedate', 'c@b.co');
		$this->assertNotEquals('', $localobject->error, 'The reminder of a job with another recipient was not sent');

		$db->query("DELETE FROM ".MAIN_DB_PREFIX."c_email_templates WHERE label = '".$db->escape($template)."'");
		$conf->global->MAIN_MAIL_EMAIL_FROM = $savmailfrom;
	}

	/**
	 * testFactureFournisseurPaymentReference
	 *
	 * The payment reference given by the supplier is checked (QR reference or RF), then stored and read back.
	 *
	 * @return void
	 */
	public function testFactureFournisseurPaymentReference()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertSame('', FactureFournisseur::checkPaymentReference(''));
		$this->assertSame('', FactureFournisseur::checkPaymentReference('210000000003139471430009017'));
		$this->assertSame('', FactureFournisseur::checkPaymentReference('RF18539007547034'));
		$this->assertSame('ErrorQRReferenceNotValid', FactureFournisseur::checkPaymentReference('210000000003139471430009018'));
		$this->assertSame('ErrorPaymentReferenceOfAccountNotValid', FactureFournisseur::checkPaymentReference('RF19539007547034'));

		$localobject = new FactureFournisseur($db);
		$localobject->initAsSpecimen();
		$this->assertGreaterThan(0, $localobject->create($user), $localobject->errorsToString());
		$localobject->fetch($localobject->id);

		$localobject->payment_reference = '210000000003139471430009017';
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertSame('210000000003139471430009017', $localobject->payment_reference);
	}

	/**
	 * testFactureFournisseurRecGetNextDate
	 *
	 * @return	void
	 */
	public function testFactureFournisseurRecGetNextDate()
	{
		global $db;

		$savtz = date_default_timezone_get();
		date_default_timezone_set('Europe/Paris');

		try {
			$localobject = new FactureFournisseurRec($db);
			$localobject->frequency = 1;
			$localobject->unit_frequency = 'm';

			// Midnight of the 1st after a month of 30 days is the last day of the previous month in UTC
			foreach (array('2026-10-01' => '2026-11-01', '2026-12-01' => '2027-01-01', '2026-03-01' => '2026-04-01') as $day => $expected) {
				$localobject->date_when = dol_stringtotime($day.' 00:00:00', 0);
				$result = dol_print_date($localobject->getNextDate(), '%Y-%m-%d %H:%M:%S', 'tzserver');
				print __METHOD__." day=".$day." result=".$result."\n";
				$this->assertEquals($expected.' 00:00:00', $result);
			}
		} finally {
			date_default_timezone_set($savtz);
		}
	}

	/**
	 * A payment in the invoice currency that settles its whole remaining amount closes the supplier invoice,
	 * even when converting that amount gives one cent less than the sum of the converted lines.
	 *
	 * @return	void
	 */
	public function testFactureFournisseurPaidInInvoiceCurrencyIsClosed()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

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

		$invoice = new FactureFournisseur($db);
		$invoice->initAsSpecimen();
		$invoice->lines = array();
		$invoice->ref_supplier = 'PAIDININVOICECURRENCY'.dol_now();
		$invoice->multicurrency_code = 'USD';
		$invoice->multicurrency_tx = $rate;
		$this->assertLessThan($invoice->create($user), 0, 'FactureFournisseur::create failed: '.$invoice->error);
		for ($i = 0; $i < 2; $i++) {
			$result = $invoice->addline('Line in invoice currency', 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 'HT', 0, -1, 0, array(), null, 0, $unitpriceininvoicecurrency);
			$this->assertLessThan($result, 0, 'FactureFournisseur::addline failed: '.$invoice->error);
		}
		$this->assertLessThan($invoice->validate($user), 0, 'FactureFournisseur::validate failed: '.$invoice->error);
		$invoice->fetch($invoice->id);

		$amountininvoicecurrency = (float) price2num($invoice->multicurrency_total_ttc, 'MT');
		$this->assertNotEquals((float) price2num($amountininvoicecurrency / $rate, 'MT'), (float) price2num($invoice->total_ttc, 'MT'), 'Test needs lines whose converted sum differs from the converted total');

		$payment = new PaiementFourn($db);
		$payment->datepaye = dol_now();
		$payment->multicurrency_amounts = array($invoice->id => $amountininvoicecurrency);
		$payment->multicurrency_code = array($invoice->id => 'USD');
		$payment->multicurrency_tx = array($invoice->id => $rate);
		$payment->paiementcode = 'LIQ';
		$payment->paiementid = dol_getIdFromCode($db, $payment->paiementcode, 'c_paiement', 'code', 'id', 1);
		$paymentid = $payment->create($user, 1);
		$this->assertLessThan($paymentid, 0, 'PaiementFourn::create failed: '.$payment->error);

		$invoice->fetch($invoice->id);
		$this->assertEquals((float) price2num($invoice->total_ttc, 'MT'), (float) price2num($payment->amount, 'MT'), 'Payment amount in company currency differs from the invoice total');
		$this->assertEquals(FactureFournisseur::STATUS_CLOSED, $invoice->status, 'Supplier invoice fully paid in its currency is not closed');

		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}

	/**
	 * testUpdatePriceKeepsSupplierInvoiceLineEnteredIncludingTax
	 *
	 * @return	void
	 */
	public function testUpdatePriceKeepsSupplierInvoiceLineEnteredIncludingTax()
	{
		global $conf;
		$conf = $this->savconf;

		$savdecimals = getDolGlobalString('MAIN_MAX_DECIMALS_UNIT');
		$conf->global->MAIN_MAX_DECIMALS_UNIT = 2;
		try {
			$invoice = $this->createDraftSupplierInvoice();
			$lineid = $invoice->addline('Line entered including tax', 35.01, 20, 0, 0, 1, 0, 0, 0, 0, 0, 0, 'TTC');
			$this->assertGreaterThan(0, $lineid, $invoice->errorsToString());

			$this->assertGreaterThan(0, $invoice->update_price(1));

			$this->assertEquals([5.83, 35.01], $this->fetchLineVatAndTotalInclTax('facture_fourn_det', 'tva', $lineid));
		} finally {
			$conf->global->MAIN_MAX_DECIMALS_UNIT = $savdecimals;
		}
	}

	/**
	 * testUpdatePriceStillFixesCorruptedSupplierInvoiceLine
	 *
	 * @return	void
	 */
	public function testUpdatePriceStillFixesCorruptedSupplierInvoiceLine()
	{
		global $conf;
		$conf = $this->savconf;
		$db = $this->savdb;

		$savdecimals = getDolGlobalString('MAIN_MAX_DECIMALS_UNIT');
		$conf->global->MAIN_MAX_DECIMALS_UNIT = 2;
		try {
			$invoice = $this->createDraftSupplierInvoice();
			$lineid = $invoice->addline('Line entered excluding tax', 29.18, 20, 0, 0, 1);
			$this->assertGreaterThan(0, $lineid, $invoice->errorsToString());

			// Total incl. tax matches neither the unit price excl. tax nor the unit price incl. tax
			$sql = "UPDATE ".$db->prefix()."facture_fourn_det SET tva = 5.83, total_ttc = 35.01 WHERE rowid = ".((int) $lineid);
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());

			$this->assertGreaterThan(0, $invoice->update_price(1));

			$this->assertEquals([5.84, 35.02], $this->fetchLineVatAndTotalInclTax('facture_fourn_det', 'tva', $lineid));
		} finally {
			$conf->global->MAIN_MAX_DECIMALS_UNIT = $savdecimals;
		}
	}

	/**
	 * testUpdatePriceKeepsSupplierInvoiceTemplateLineEnteredIncludingTax
	 *
	 * @return	void
	 */
	public function testUpdatePriceKeepsSupplierInvoiceTemplateLineEnteredIncludingTax()
	{
		global $conf;
		$conf = $this->savconf;
		$user = $this->savuser;
		$db = $this->savdb;

		$savdecimals = getDolGlobalString('MAIN_MAX_DECIMALS_UNIT');
		$conf->global->MAIN_MAX_DECIMALS_UNIT = 2;
		try {
			$invoice = $this->createDraftSupplierInvoice();

			$template = new FactureFournisseurRec($db);
			$template->title = 'Template '.dol_print_date(dol_now(), 'dayhourlog').' '.mt_rand();
			$templateid = $template->create($user, $invoice->id);
			$this->assertGreaterThan(0, $templateid, $template->errorsToString());

			$lineid = $template->addline(0, '', '', 'Line entered including tax', 0, 35.01, 1, 0, 20, 0, 0, 'TTC');
			$this->assertGreaterThan(0, $lineid, $template->errorsToString());

			$this->assertGreaterThan(0, $template->update_price(1));

			$this->assertEquals([5.83, 35.01], $this->fetchLineVatAndTotalInclTax('facture_fourn_det_rec', 'total_tva', $lineid));
		} finally {
			$conf->global->MAIN_MAX_DECIMALS_UNIT = $savdecimals;
		}
	}

	/**
	 * Create a draft supplier invoice from the specimen
	 *
	 * @return	FactureFournisseur
	 */
	private function createDraftSupplierInvoice()
	{
		$user = $this->savuser;
		$db = $this->savdb;

		$invoice = new FactureFournisseur($db);
		$invoice->initAsSpecimen();
		$invoice->ref_supplier = 'TTC-'.dol_print_date(dol_now(), 'dayhourlog').'-'.mt_rand();
		$this->assertGreaterThan(0, $invoice->create($user), $invoice->errorsToString());

		return $invoice;
	}

	/**
	 * Read the stored VAT and total including tax of a line
	 *
	 * @param	string	$table		Line table without prefix
	 * @param	string	$fieldvat	VAT amount column of this table
	 * @param	int		$lineid		Line id
	 * @return	float[]				[VAT amount, total including tax]
	 */
	private function fetchLineVatAndTotalInclTax($table, $fieldvat, $lineid)
	{
		$db = $this->savdb;

		$sql = "SELECT ".$db->sanitize($fieldvat)." as total_tva, total_ttc FROM ".$db->prefix().$db->sanitize($table)." WHERE rowid = ".((int) $lineid);
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, (string) $db->lasterror());
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		$this->assertNotEmpty($obj, 'Line '.$lineid.' not found in '.$table);

		return [(float) $obj->total_tva, (float) $obj->total_ttc];
	}

	/**
	 * testUpdatePriceKeepsSupplierInvoiceLineEnteredIncludingTax
	 *
	 * Validating a draft supplier invoice must rename the index lines of its attached files,
	 * also outside the first entity, where the indexed path starts with the entity number.
	 *
	 * @return	void
	 */
	public function testFactureFournisseurValidRenamesEcmFilesIndexOutsideFirstEntity()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmfiles.class.php';

		// Simulate an entity other than the first one: its documents are stored under DOL_DATA_ROOT/<entity>/
		$savdiroutput = $conf->fournisseur->facture->dir_output;
		$conf->fournisseur->facture->dir_output = DOL_DATA_ROOT.'/2/fournisseur/facture';

		try {
			$localobject = new FactureFournisseur($db);
			$localobject->initAsSpecimen();
			$localobject->ref_supplier = 'SUPPLIER_REF_ECM_INDEX_'.dol_print_date(dol_now(), 'dayhourlog');
			$result = $localobject->create($user);
			$this->assertGreaterThan(0, $result, $localobject->errorsToString());

			$provref = $localobject->ref;
			$exdir = get_exdir($localobject->id, 2, 0, 0, $localobject, 'invoice_supplier');
			$idprefixed = $this->createEcmFileIndex($db, $user, '2/fournisseur/facture/'.$exdir.$provref, $provref.'-repro.txt', $localobject);
			$idother = $this->createEcmFileIndex($db, $user, '2/fournisseur/facture/'.$exdir.$provref, 'other.txt', $localobject);

			$result = $localobject->validate($user);
			$this->assertGreaterThan(0, $result, $localobject->errorsToString());
			$newref = $localobject->ref;
			$this->assertNotEquals($provref, $newref);

			$ecmfile = new EcmFiles($db);
			$ecmfile->fetch($idprefixed);
			$this->assertEquals('2/fournisseur/facture/'.$exdir.$newref, $ecmfile->filepath);
			$this->assertEquals($newref.'-repro.txt', $ecmfile->filename);

			$ecmfile = new EcmFiles($db);
			$ecmfile->fetch($idother);
			$this->assertEquals('2/fournisseur/facture/'.$exdir.$newref, $ecmfile->filepath);
			$this->assertEquals('other.txt', $ecmfile->filename);
		} finally {
			$conf->fournisseur->facture->dir_output = $savdiroutput;
		}
	}

	/**
	 * Create and validate a supplier invoice of 110 USD including tax, that is 100 in company currency at the invoice rate of 1.1.
	 *
	 * @param	int		$type	Type of invoice (FactureFournisseur::TYPE_STANDARD or FactureFournisseur::TYPE_DEPOSIT)
	 * @return	FactureFournisseur			Validated invoice
	 */
	private function createSupplierInvoiceOf110Usd($type)
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		$invoice = new FactureFournisseur($db);
		$invoice->initAsSpecimen();
		$invoice->lines = array();
		$invoice->ref_supplier = 'REALAMOUNTS'.dol_now().mt_rand();
		$invoice->type = $type;
		$invoice->multicurrency_code = 'USD';
		$invoice->multicurrency_tx = 1.1;
		$this->assertGreaterThan(0, $invoice->create($user), 'FactureFournisseur::create failed: '.$invoice->error);
		$result = $invoice->addline('Line in invoice currency', 0, 10, 0, 0, 1, 0, 0, 0, 0, 0, 0, 'HT', 0, -1, 0, array(), null, 0, 100);
		$this->assertGreaterThan(0, $result, 'FactureFournisseur::addline failed: '.$invoice->error);
		$this->assertGreaterThan(0, $invoice->validate($user), 'FactureFournisseur::validate failed: '.$invoice->error);
		$invoice->fetch($invoice->id);

		$this->assertEquals(110, (float) $invoice->multicurrency_total_ttc, 'Total of the test invoice in USD');
		$this->assertEquals(100, (float) $invoice->total_ttc, 'Total of the test invoice in company currency');

		return $invoice;
	}

	/**
	 * Pay an invoice in USD with an amount entered in both currencies.
	 *
	 * @param	FactureFournisseur	$invoice			Invoice to pay
	 * @param	float	$amount				Amount in company currency
	 * @param	float	$multicurrency_amount	Amount in USD
	 * @return	PaiementFourn				Payment, with an id only if it was created
	 */
	private function paySupplierRealAmounts($invoice, $amount, $multicurrency_amount)
	{
		global $user, $db;

		$payment = new PaiementFourn($db);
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
	public function testFactureFournisseurPaymentRealAmounts()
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

			$invoice = $this->createSupplierInvoiceOf110Usd(FactureFournisseur::TYPE_STANDARD);
			$payment = $this->paySupplierRealAmounts($invoice, $case[1], $case[2]);
			$this->assertGreaterThan(0, $payment->id, $label.' PaiementFourn::create failed: '.$payment->error);

			$resql = $db->query("SELECT amount, multicurrency_amount, multicurrency_code, multicurrency_tx FROM ".MAIN_DB_PREFIX."paiementfourn_facturefourn WHERE fk_paiementfourn = ".((int) $payment->id)." AND fk_facturefourn = ".((int) $invoice->id));
			$this->assertNotFalse($resql, $db->lasterror());
			$obj = $db->fetch_object($resql);
			$db->free($resql);
			$this->assertIsObject($obj, $label);
			print __METHOD__.' '.$label.' stored='.$obj->amount.'/'.$obj->multicurrency_amount.' tx='.$obj->multicurrency_tx.' status='.$invoice->status."\n";

			$this->assertEquals($case[3], (float) $obj->amount, $label.' amount');
			$this->assertEquals($case[2], (float) $obj->multicurrency_amount, $label.' multicurrency_amount');
			$this->assertEquals('USD', $obj->multicurrency_code, $label.' multicurrency_code');
			$this->assertEqualsWithDelta($case[4], (float) $obj->multicurrency_tx, 0.00000001, $label.' multicurrency_tx');
			$this->assertEquals($case[5] ? FactureFournisseur::STATUS_CLOSED : FactureFournisseur::STATUS_VALIDATED, $invoice->status, $label.' status of invoice');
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
	public function testFactureFournisseurPaymentRealAmountsWithOppositeSigns()
	{
		global $conf;
		$conf = $this->savconf;
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;

		$invoice = $this->createSupplierInvoiceOf110Usd(FactureFournisseur::TYPE_STANDARD);
		$payment = $this->paySupplierRealAmounts($invoice, -104, 110);

		$this->assertEmpty($payment->id, 'The payment must be refused');
		$this->assertNotEmpty($payment->error);
		$this->assertEquals(0, (float) $invoice->getSommePaiement(), 'Nothing must be paid');
		$this->assertEquals(FactureFournisseur::STATUS_VALIDATED, $invoice->status);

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
	public function testFactureFournisseurPaymentRealAmountsOfDeposit()
	{
		global $conf, $db;
		$conf = $this->savconf;
		$db = $this->savdb;
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;

		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
		$invoice = $this->createSupplierInvoiceOf110Usd(FactureFournisseur::TYPE_DEPOSIT);
		$payment = $this->paySupplierRealAmounts($invoice, 104, 110);
		$this->assertGreaterThan(0, $payment->id, 'PaiementFourn::create failed: '.$payment->error);
		$this->assertEquals(FactureFournisseur::STATUS_CLOSED, $invoice->status, 'The deposit must be closed');

		$discount = new DiscountAbsolute($db);
		$this->assertGreaterThan(0, $discount->fetch(0, 0, $invoice->id), 'No discount was created for the deposit');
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
