<?php
/* Copyright (C) 2010       Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2018-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2023       Alexandre Janniaux      <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		Joachim Kueter			<git-jk@bloxera.com>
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
 *      \file       test/phpunit/FactureTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/commande/class/commande.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/workboardresponse.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/action/class/actioncomm.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/modules/modBlockedLog.class.php';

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
class FactureTest extends CommonClassTest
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
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('invoice'), " module customer invoice must be enabled");
		self::assertFalse(isModEnabled('ecotaxdeee'), " module ecotaxdeee must not be enabled");
		parent::setUpBeforeClass();

		// We disable module blocked log to avoid interference with tests
		global $db;
		$blockedlogmodule = new modBlockedLog($db);
		$blockedlogmodule->remove();
	}


	/**
	 * testFactureCreate
	 *
	 * @return int
	 */
	public function testFactureCreate()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$result = $localobject->create($user);
		$this->assertLessThan($result, 0);
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testSendEmailsRemindersTemplateNotFound
	 *
	 * @return  void
	 */
	public function testSendEmailsRemindersTemplateNotFound()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->MAIN_MAIL_EMAIL_FROM = 'test@example.com';
		$db->query("INSERT INTO ".$db->prefix()."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'facture_send', 0, '".$db->idate(dol_now())."', 'TestRemindFound', 990, '1', 1, 'Topic', 0, 'Content')");

		// An invoice due today, for a third party with an email
		$soc = new Societe($db);
		$soc->name = 'TESTREMIND template '.dol_now();
		$soc->email = 'customer@example.com';
		$soc->client = 1;
		$soc->code_client = -1;
		$socid = $soc->create($user);
		$invoice = new Facture($db);
		$invoice->socid = $socid;
		$invoice->date = dol_now();
		$invoice->cond_reglement_id = 1;
		$id = $invoice->create($user);
		$invoice->addline('Test', 100, 1, 20);
		$duedate = dol_get_first_hour(dol_now(), 'gmt');
		$db->query("UPDATE ".$db->prefix()."facture SET fk_statut = 1, paye = 0, date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $id));

		// Mails are disabled here, so an email that is prepared fails to be sent and the failure is recorded as an event of the invoice
		$sql = "SELECT count(*) as nb FROM ".$db->prefix()."actioncomm WHERE elementtype = 'invoice' AND fk_element = ".((int) $id)." AND label = 'sendEmailsRemindersOnInvoiceDueDateKO'";

		// The template does not exist: no email is prepared (it was the generic text of an invoice that was sent), and the error is reported
		$localobject = new Facture($db);
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate(0, 'all', 'TestRemindMissing');
		$this->assertGreaterThan(0, $result);
		$this->assertStringContainsString('TestRemindMissing', $localobject->error);
		$this->assertEquals(0, $db->fetch_object($db->query($sql))->nb, 'An email was prepared with a template that does not exist');

		// The template exists: the email is prepared
		$localobject->sendEmailsRemindersOnInvoiceDueDate(0, 'all', 'TestRemindFound');
		$this->assertEquals(1, $db->fetch_object($db->query($sql))->nb, 'No email was prepared with a template that exists');

		// No template set: the generic text is still used, as before
		$localobject->sendEmailsRemindersOnInvoiceDueDate(0, 'all', '');
		$this->assertEquals(2, $db->fetch_object($db->query($sql))->nb, 'No email was prepared without a template');

		// The placeholder of the default parameters means no template too
		$localobject->sendEmailsRemindersOnInvoiceDueDate(0, 'all', 'EmailTemplateCode');
		$this->assertEquals(3, $db->fetch_object($db->query($sql))->nb, 'No email was prepared with the placeholder of the default parameters');

		$db->query("DELETE FROM ".$db->prefix()."actioncomm WHERE fk_soc = ".((int) $socid));
		$db->query("DELETE FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $id));
		$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $id));
		$db->query("DELETE FROM ".$db->prefix()."societe WHERE rowid = ".((int) $socid));
		$db->query("DELETE FROM ".$db->prefix()."c_email_templates WHERE label = 'TestRemindFound'");
	}

	/**
	 * Test that a payment term that cannot compute a due date gives a readable error at invoice creation
	 *
	 * @return void
	 */
	public function testInvoiceCreationWithPaymentTermThatCannotComputeDueDate()
	{
		global $conf, $db, $langs, $user;

		// On PostgreSQL, the rowid of a dictionary table created by pgloader has no default value, so we must provide it
		$sql = "SELECT MAX(rowid) as maxrowid FROM ".$db->prefix()."c_payment_term";
		$resql = $db->query($sql);
		$this->assertNotFalse($resql);
		$obj = $db->fetch_object($resql);
		$paymenttermid = ((int) $obj->maxrowid) + 1;

		$sql = "INSERT INTO ".$db->prefix()."c_payment_term (rowid, entity, code, libelle, type_cdr, nbjour, decalage)";
		$sql .= " VALUES (".((int) $paymenttermid).", ".((int) $conf->entity).", 'TESTDUEDATE', 'Day of month without a day', 2, 7, 0)";
		$this->assertNotFalse($db->query($sql));
		$this->assertGreaterThan(0, $paymenttermid);

		try {
			$invoice = new Facture($db);
			$invoice->initAsSpecimen('nolines');
			$invoice->cond_reglement_code = '';
			$invoice->cond_reglement_id = $paymenttermid;
			$this->assertIsString($invoice->calculate_date_lim_reglement(), 'the payment term returns an error message');

			$langs->load('errors');
			$this->assertSame(-1, $invoice->create($user));
			$this->assertSame($langs->trans('ErrorPaymentTermCannotComputeDueDate'), $invoice->error);
			$this->assertEmpty($invoice->id, 'no invoice is created');

			$olddate = dol_mktime(0, 0, 0, 12, 31, 1969, 'tzserver');
			$this->assertLessThan(0, $olddate);
			$result = $invoice->create($user, 0, $olddate);
			$this->assertGreaterThan(0, $result, 'a due date given by the caller is still accepted, even before 1970');
			$this->assertEquals($olddate, $invoice->date_lim_reglement);
			$invoice->delete($user);
		} finally {
			$db->query("DELETE FROM ".$db->prefix()."c_payment_term WHERE rowid = ".((int) $paymenttermid));
		}
	}

	/**
	 * testFactureFetch
	 *
	 * @param   int $id     Id invoice
	 * @return  int
	 *
	 * @depends testFactureCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureFetch($id)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject = new Facture($db);
		$result = $localobject->fetch($id);

		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$id." result=".$result."\n";

		// Specimen lines are built from real products picked at random (see Facture::initAsSpecimen), so the
		// exact line count is not stable (a kit/BOM product can expand into extra lines) - only check totals coherence.
		$this->assertNotEmpty($localobject->lines);
		$this->assertLineTotalsMatchHeader($localobject, 'after fetch');

		return $localobject;
	}

	/**
	 * testFactureFetch
	 *
	 * @param   Facture $localobject Invoice
	 * @return  int
	 *
	 * @depends testFactureFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureUpdate($localobject)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$this->changeProperties($localobject);
		$result = $localobject->update($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $localobject;
	}

	/**
	 * testFactureAddLine
	 *
	 * @param	Facture	$localobject	Invoice
	 * @return	array{0:Facture,1:int}	Invoice and id of the line added
	 *
	 * @depends testFactureUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureAddLine($localobject)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject->fetch_thirdparty();
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$lineid = $localobject->addline('PHPUnit addline test', 100, 2, 20);	// 2 x 100 HT at 20% VAT = 200 HT / 40 VAT / 240 TTC

		print __METHOD__." id=".$localobject->id." lineid=".$lineid."\n";
		$this->assertGreaterThan(0, $lineid, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertCount($beforelinecount + 1, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht + 200, (float) $localobject->total_ht, 0.01, 'total_ht not updated after addline');
		$this->assertLineTotalsMatchHeader($localobject, 'after addline');

		return array($localobject, $lineid);
	}

	/**
	 * testFactureUpdateLine
	 *
	 * @param	array{0:Facture,1:int}	$params	Invoice and id of the line to update
	 * @return	array{0:Facture,1:int}			Invoice and id of the line updated
	 *
	 * @depends testFactureAddLine
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureUpdateLine($params)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject = $params[0];
		$lineid = $params[1];
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$result = $localobject->updateline($lineid, 'PHPUnit addline test', 100, 3, 0, '', '', 20);	// qty 2 -> 3, so +100 HT / +20 VAT / +120 TTC

		print __METHOD__." id=".$localobject->id." lineid=".$lineid." result=".$result."\n";
		$this->assertGreaterThan(0, $result, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertCount($beforelinecount, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht + 100, (float) $localobject->total_ht, 0.01, 'total_ht not updated after updateline');
		$this->assertLineTotalsMatchHeader($localobject, 'after updateline');

		return array($localobject, $lineid);
	}

	/**
	 * testFactureDeleteLine
	 *
	 * @param	array{0:Facture,1:int}	$params	Invoice and id of the line to delete
	 * @return	Facture
	 *
	 * @depends testFactureUpdateLine
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureDeleteLine($params)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject = $params[0];
		$lineid = $params[1];
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$result = $localobject->deleteLine($lineid);

		print __METHOD__." id=".$localobject->id." lineid=".$lineid." result=".$result."\n";
		$this->assertGreaterThan(0, $result, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		// Back to the original specimen lines, with the same totals
		$this->assertCount($beforelinecount - 1, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht - 300, (float) $localobject->total_ht, 0.01, 'total_ht not updated after deleteLine');
		$this->assertLineTotalsMatchHeader($localobject, 'after deleteLine');

		return $localobject;
	}

	/**
	 * testFactureValid
	 *
	 * @param   Facture $localobject Invoice
	 * @return  Facture
	 *
	 * @depends testFactureDeleteLine
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureValid($localobject)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		// Force to default setup
		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;

		$result = $localobject->validate($user);
		print __METHOD__." id=".$localobject->id." result=".$result."\n";

		$this->assertLessThan($result, 0);

		// Test everything is still the same as a freshly built specimen with the same mutation applied
		// (catches unwanted field changes introduced by update()/validate())
		$this->assertMatchesFreshSpecimen(
			$localobject,
			function ($specimen) {
				$this->changeProperties($specimen);
			},
			array(
				'newref', 'oldcopy', 'oldref', 'id', 'lines', 'line', 'client', 'thirdparty', 'brouillon', 'fk_user_author', 'fk_user_modif', 'user_modification_id', 'date_creation', 'date_validation', 'datem', 'date_modification',
				'ref', 'statut', 'status', 'paye', 'ref', 'actiontypecode', 'actionmsg2', 'actionmsg', 'mode_reglement', 'cond_reglement',
				'cond_reglement_doc', 'cond_reglement_label', 'modelpdf',
				// Totals are ignored here: specimen lines reference random real products, and a kit/BOM product can
				// expand into extra lines with a different amount - total correctness is checked by assertLineTotalsMatchHeader() instead.
				'total_ht', 'total_tva', 'total_ttc',
				'multicurrency_total_ht', 'multicurrency_total_tva',	'multicurrency_total_ttc', 'fk_multicurrency', 'multicurrency_code', 'multicurrency_tx',
				'retained_warranty', 'retained_warranty_date_limit', 'retained_warranty_fk_cond_reglement', 'specimen', 'situation_cycle_ref', 'situation_counter', 'situation_final',
				'trackid', 'user_creat', 'user_valid', 'note'
			)
		);

		return $localobject;
	}

	/**
	 * testFactureValidPointOfTaxMandatory
	 *
	 * With option INVOICE_POINTOFTAX_DATE_MANDATORY, an invoice without point of tax date can't be validated,
	 * a deposit invoice can.
	 *
	 * @return void
	 */
	public function testFactureValidPointOfTaxMandatory()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;
		$conf->global->INVOICE_POINTOFTAX_DATE = 1;
		$conf->global->INVOICE_POINTOFTAX_DATE_MANDATORY = 1;
		$langs->loadLangs(array("main", "bills"));

		try {
			// Own thirdparty and free text lines, so the test doesn't depend on demo data
			$soc = new Societe($db);
			$soc->name = 'Test point of tax '.dol_print_date(dol_now(), 'dayhourlog');
			$soc->client = 1;
			$soc->code_client = -1;
			$this->assertGreaterThan(0, $soc->create($user), $soc->errorsToString());

			$invoices = array();
			foreach (array(Facture::TYPE_STANDARD, Facture::TYPE_DEPOSIT) as $type) {
				$invoice = new Facture($db);
				$invoice->socid = $soc->id;
				$invoice->type = $type;
				$invoice->date = dol_mktime(0, 0, 0, 10, 15, 2026);
				$invoice->date_pointoftax = null;
				$invoice->cond_reglement_id = 1;
				$this->assertGreaterThan(0, $invoice->create($user), $invoice->errorsToString());
				$this->assertGreaterThan(0, $invoice->addline('Service', 100, 1, 19), $invoice->errorsToString());
				$invoices[$type] = $invoice;
			}

			$result = $invoices[Facture::TYPE_STANDARD]->validate($user);
			print __METHOD__." result=".$result." error=".$invoices[Facture::TYPE_STANDARD]->error."\n";
			$this->assertEquals(-1, $result);
			$this->assertStringContainsString($langs->transnoentitiesnoconv("DatePointOfTax"), $invoices[Facture::TYPE_STANDARD]->errorsToString());

			$invoices[Facture::TYPE_STANDARD]->date_pointoftax = dol_mktime(0, 0, 0, 9, 30, 2026);
			$this->assertGreaterThan(0, $invoices[Facture::TYPE_STANDARD]->validate($user), $invoices[Facture::TYPE_STANDARD]->errorsToString());

			$this->assertGreaterThan(0, $invoices[Facture::TYPE_DEPOSIT]->validate($user), $invoices[Facture::TYPE_DEPOSIT]->errorsToString());

			// Delete the validated invoices, so the invoice of testFactureValid is again the last one for testFactureDelete
			$this->assertGreaterThan(0, $invoices[Facture::TYPE_DEPOSIT]->delete($user), $invoices[Facture::TYPE_DEPOSIT]->errorsToString());
			$this->assertGreaterThan(0, $invoices[Facture::TYPE_STANDARD]->delete($user), $invoices[Facture::TYPE_STANDARD]->errorsToString());
		} finally {
			$conf->global->INVOICE_POINTOFTAX_DATE = 0;
			$conf->global->INVOICE_POINTOFTAX_DATE_MANDATORY = 0;
		}
	}

	/**
	 * testFactureOther
	 *
	 * @param   Facture $localobject Invoice
	 * @return  int
	 *
	 * @depends testFactureValid
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureOther($localobject)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$localobject->info($localobject->id);
		print __METHOD__." localobject->date_creation=".$localobject->date_creation."\n";
		$this->assertNotEquals($localobject->date_creation, '');

		$result = $localobject->demande_prelevement($user);
		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject->id;
	}

	/**
	 * testSendEmailsRemindersSkipSettled
	 *
	 * @return  void
	 */
	public function testSendEmailsRemindersSkipSettled()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/compta/paiement/class/paiement.class.php';

		$conf->global->MAIN_MAIL_EMAIL_FROM = 'test@example.com';
		$db->query("INSERT INTO ".$db->prefix()."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'facture_send', 0, '".$db->idate(dol_now())."', 'TestRemindSettled', 990, '1', 1, 'Topic', 0, 'Content')");

		// Invoices of 120 due today, for third parties with an email: with a reminder expected (1) or not (0)
		$cases = array('unpaid' => 1, 'partial' => 1, 'exact' => 0, 'overpaid' => 0, 'disputeopen' => 0, 'disputewon' => 1);
		$paid = array('partial' => 50, 'exact' => 120, 'overpaid' => 150);
		$dispute = array('disputeopen' => 1, 'disputewon' => 9);
		$duedate = dol_get_first_hour(dol_now(), 'gmt');
		$items = array();
		$paymentids = array();
		foreach ($cases as $key => $expected) {
			$soc = new Societe($db);
			$soc->name = 'TESTREMIND settled '.$key.' '.dol_now();
			$soc->email = 'customer@example.com';
			$soc->client = 1;
			$soc->code_client = -1;
			$socid = $soc->create($user);
			$invoice = new Facture($db);
			$invoice->socid = $socid;
			$invoice->date = dol_now();
			$invoice->cond_reglement_id = 1;
			$id = $invoice->create($user);
			$invoice->addline('Test', 100, 1, 20);
			$db->query("UPDATE ".$db->prefix()."facture SET fk_statut = 1, paye = 0, dispute_status = ".(empty($dispute[$key]) ? 0 : $dispute[$key]).", date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $id));
			if (isset($paid[$key])) {
				$payment = new Paiement($db);
				$payment->datepaye = dol_now();
				$payment->amounts = array($id => $paid[$key]);
				$payment->paiementid = dol_getIdFromCode($db, 'LIQ', 'c_paiement', 'code', 'id', 1);
				$paymentids[] = $payment->create($user, 0);
			}
			$items[$key] = array('socid' => $socid, 'id' => $id);
		}

		// Mails are disabled here, so an email that is prepared fails to be sent and the failure is recorded as an event of the invoice
		$localobject = new Facture($db);
		$localobject->sendEmailsRemindersOnInvoiceDueDate(0, 'all', 'TestRemindSettled');
		foreach ($cases as $key => $expected) {
			$sql = "SELECT count(*) as nb FROM ".$db->prefix()."actioncomm WHERE elementtype = 'invoice' AND fk_element = ".((int) $items[$key]['id'])." AND label = 'sendEmailsRemindersOnInvoiceDueDateKO'";
			$this->assertEquals($expected, $db->fetch_object($db->query($sql))->nb, 'Reminders of the invoice '.$key);
		}

		foreach ($items as $item) {
			$db->query("DELETE FROM ".$db->prefix()."actioncomm WHERE fk_soc = ".((int) $item['socid']));
			$db->query("DELETE FROM ".$db->prefix()."paiement_facture WHERE fk_facture = ".((int) $item['id']));
			$db->query("DELETE FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $item['id']));
			$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $item['id']));
			$db->query("DELETE FROM ".$db->prefix()."societe WHERE rowid = ".((int) $item['socid']));
		}
		foreach ($paymentids as $paymentid) {
			$db->query("DELETE FROM ".$db->prefix()."paiement WHERE rowid = ".((int) $paymentid));
		}
		$db->query("DELETE FROM ".$db->prefix()."c_email_templates WHERE label = 'TestRemindSettled'");
	}

	/**
	 * testFactureDelete
	 *
	 * @param   int $id     Id of invoice
	 * @return  int
	 *
	 * @depends testFactureOther
	 * The depends says test is run only if previous is ok
	 */
	public function testFactureDelete($id)
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		// Force default setup
		unset($conf->global->INVOICE_CAN_ALWAYS_BE_REMOVED);
		unset($conf->global->INVOICE_CAN_NEVER_BE_REMOVED);

		$localobject = new Facture($db);
		$result = $localobject->fetch($id);

		// Create another invoice and validate it after $localobject
		$localobject2 = new Facture($db);
		$result = $localobject2->initAsSpecimen();
		$result = $localobject2->create($user);
		$result = $localobject2->validate($user);
		print 'Invoice $localobject ref = '.$localobject->ref."\n";
		print 'Invoice $localobject2 created with ref = '.$localobject2->ref."\n";

		$conf->global->INVOICE_CAN_NEVER_BE_REMOVED = 1;

		$result = $localobject2->delete($user);					// Deletion is KO, option INVOICE_CAN_NEVER_BE_REMOVED is on
		print __METHOD__." id=".$localobject2->id." ref=".$localobject2->ref." result=".$result."\n";
		$this->assertEquals(0, $result, 'Deletion should fail, option INVOICE_CAN_NEVER_BE_REMOVED is on');

		unset($conf->global->INVOICE_CAN_NEVER_BE_REMOVED);

		$result = $localobject->delete($user);					// Deletion is KO, it is not last invoice
		print __METHOD__." id=".$localobject->id." ref=".$localobject->ref." result=".$result."\n";
		$this->assertEquals(0, $result, 'Deletion should fail, it is not last invoice');

		var_dump($localobject2->is_erasable());

		$result = $localobject2->delete($user);					// Deletion is OK, it is last invoice
		print __METHOD__." id=".$localobject2->id." ref=".$localobject2->ref." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Deletion should work, it is last invoice');

		$result = $localobject->delete($user);					// Deletion is KO, it is not last invoice
		print __METHOD__." id=".$localobject->id." ref=".$localobject->ref." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Deletion should work, it is again last invoice');

		return $result;
	}

	/**
	 * testFacturePointOfTaxLockedAfterValidation
	 *
	 * The point of tax date of a validated invoice can't be changed by update(), other updates still work,
	 * and it can be changed again once the invoice is back to draft.
	 *
	 * @return void
	 */
	public function testFacturePointOfTaxLockedAfterValidation()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;
		$langs->loadLangs(array("main", "bills"));

		// Own thirdparty and free text line, so the test doesn't depend on demo data
		$soc = new Societe($db);
		$soc->name = 'Test point of tax lock '.dol_print_date(dol_now(), 'dayhourlog');
		$soc->client = 1;
		$soc->code_client = -1;
		$this->assertGreaterThan(0, $soc->create($user), $soc->errorsToString());

		$localobject = new Facture($db);
		$localobject->socid = $soc->id;
		$localobject->type = Facture::TYPE_STANDARD;
		$localobject->date = dol_mktime(0, 0, 0, 10, 15, 2026);
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 9, 30, 2026);
		$localobject->cond_reglement_id = 1;
		$this->assertGreaterThan(0, $localobject->create($user), $localobject->errorsToString());
		$this->assertGreaterThan(0, $localobject->addline('Service', 100, 1, 19), $localobject->errorsToString());

		// Draft: the date can be changed
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 9, 29, 2026);
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());
		$this->assertGreaterThan(0, $localobject->validate($user), $localobject->errorsToString());

		// Validated: the date can't be changed nor removed, other fields can
		$localobject->fetch($localobject->id);
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$result = $localobject->update($user);
		print __METHOD__." result=".$result." error=".$localobject->error."\n";
		$this->assertLessThan(0, $result);
		$this->assertEquals($langs->trans("ErrorPointOfTaxOfValidatedInvoiceCantBeChanged", $localobject->ref), $localobject->error);

		$localobject->fetch($localobject->id);
		$localobject->date_pointoftax = null;
		$this->assertLessThan(0, $localobject->update($user));

		// Status set to draft only on the object (as a PUT on the API can do): still refused
		$localobject->fetch($localobject->id);
		$localobject->status = Facture::STATUS_DRAFT;
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$this->assertLessThan(0, $localobject->update($user));

		$localobject->fetch($localobject->id);
		$this->assertEquals('2026-09-29', dol_print_date($localobject->date_pointoftax, '%Y-%m-%d'));
		$localobject->ref_customer = 'REF-POINTOFTAX';
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());

		// Back to draft: the date can be changed again
		$this->assertGreaterThan(0, $localobject->setDraft($user), $localobject->errorsToString());
		$localobject->date_pointoftax = dol_mktime(0, 0, 0, 10, 31, 2026);
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());
	}

	/**
	 * testFactureLoadBoard
	 *
	 * load_board() of customer and supplier invoices computes its count, total and number of late invoices with one aggregate
	 * query. Check it against the reference rule applied row by row (hasDelay() on each unpaid validated invoice), on synthetic
	 * invoices with due dates spread around the warning delay, some without due date. Inserted in a transaction that is rolled
	 * back. Independent of the other tests of this class.
	 *
	 * @return void
	 */
	/*
	public function testFactureLoadBoard()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$now = dol_now();
		$db->begin();

		foreach (['facture', 'facture_fourn'] as $table) {
			for ($i = 1; $i <= 60; $i++) {
				// Due dates from 40 days ago to 19 days ahead, one invoice in ten without due date
				$due = ($i % 10 == 0) ? 'NULL' : "'".$db->idate($now + (($i % 60) - 40) * 86400)."'";
				if ($table == 'facture') {
					$sql = "INSERT INTO ".$db->prefix()."facture (ref, entity, fk_soc, fk_statut, paye, type, datec, datef, date_lim_reglement, total_ht)";
					$sql .= " VALUES ('(PROVBOARD".$i.")', ".((int) $conf->entity).", 1, ".Facture::STATUS_VALIDATED.", 0, 0, '".$db->idate($now)."', '".$db->idate($now)."', ".$due.", ".($i * 10).".5)";
				} else {
					$sql = "INSERT INTO ".$db->prefix()."facture_fourn (ref, ref_supplier, entity, fk_soc, fk_user_author, fk_statut, paye, type, datec, datef, date_lim_reglement, total_ht)";
					$sql .= " VALUES ('(PROVBOARD".$i.")', 'BOARD".$i."', ".((int) $conf->entity).", 1, ".((int) $user->id).", ".FactureFournisseur::STATUS_VALIDATED.", 0, 0, '".$db->idate($now)."', '".$db->idate($now)."', ".$due.", ".($i * 10).".5)";
				}
				$this->assertTrue((bool) $db->query($sql), $table.' insert '.$db->lasterror());
			}
		}

		foreach ([['facture', 'Facture', 'f', 'date_lim_reglement'], ['facture_fourn', 'FactureFournisseur', 'ff', 'date_echeance']] as [$table, $class, $alias, $property]) {
			// Reference: the rule of hasDelay() applied to each unpaid validated invoice the user can see
			$expected = ['nbtodo' => 0, 'nbtodolate' => 0, 'total' => 0.0];
			$sql = "SELECT ".$alias.".date_lim_reglement as datefin, ".$alias.".fk_statut as status, ".$alias.".total_ht FROM ".$db->prefix().$table." as ".$alias;
			// Same scope as load_board(): entities of the invoice element for customer invoices, current entity for supplier invoices
			$sql .= " WHERE ".$alias.".paye = 0 AND ".$alias.".fk_statut = ".constant($class.'::STATUS_VALIDATED');
			$sql .= ($table == 'facture' ? " AND f.entity IN (".getEntity('invoice').")" : " AND ff.entity = ".((int) $conf->entity));
			$resql = $db->query($sql);
			$this->assertNotFalse($resql, $db->lasterror());
			$reference = new $class($db);
			while ($obj = $db->fetch_object($resql)) {
				$reference->$property = $db->jdate($obj->datefin);
				$reference->status = $obj->status;
				$reference->statut = $obj->status;
				$expected['nbtodo']++;
				$expected['total'] += (float) $obj->total_ht;
				if ($reference->hasDelay()) {
					$expected['nbtodolate']++;
				}
			}
			$this->assertGreaterThanOrEqual(60, $expected['nbtodo'], $class.' the synthetic invoices must be counted');
			$this->assertGreaterThan(0, $expected['nbtodolate'], $class.' some synthetic invoices must be late');
			$this->assertLessThan($expected['nbtodo'], $expected['nbtodolate'], $class.' some synthetic invoices must not be late');

			$invoice = new $class($db);
			$board = $invoice->load_board($user);

			print __METHOD__." ".$class." nbtodo=".$board->nbtodo." nbtodolate=".$board->nbtodolate." total=".$board->total."\n";

			$this->assertInstanceOf('WorkboardResponse', $board);
			$this->assertSame($expected['nbtodo'], $board->nbtodo, $class.' nbtodo');
			$this->assertSame($expected['nbtodolate'], $board->nbtodolate, $class.' nbtodolate');
			$this->assertEqualsWithDelta($expected['total'], $board->total, 0.001, $class.' total');
			$this->assertNotEmpty($board->url_late, $class.' url_late must be set when there are late invoices');
			$this->assertNotEmpty($board->url);
		}

		$db->rollback();
	}
	*/

	/**
	 * Deposit created from an order with the hidden option MAIN_DEPOSIT_MULTI_TVA (one line per VAT rate).
	 * Check the amount, and that an order whose total is 0 does not make a division by zero.
	 * Done in a transaction that is rolled back.
	 *
	 * @return void
	 */
	public function testFactureDepositMultiVat()
	{
		global $conf, $user, $langs, $db, $mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		$db->begin();

		// A payment term with a deposit percent (restored by the rollback)
		$sql = "SELECT rowid FROM ".$db->prefix()."c_payment_term ORDER BY rowid LIMIT 1";
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, $db->lasterror());
		$obj = $db->fetch_object($resql);
		$this->assertNotEmpty($obj, 'No payment term in the database');
		$db->query("UPDATE ".$db->prefix()."c_payment_term SET deposit_percent = '30' WHERE rowid = ".((int) $obj->rowid));

		$soc = new Societe($db);
		$soc->name = 'Test deposit multi vat '.dol_print_date(dol_now(), 'dayhourlog');
		$soc->client = 1;
		$soc->code_client = -1;
		$this->assertGreaterThan(0, $soc->create($user), (string) $soc->error);

		$savmulti = getDolGlobalString('MAIN_DEPOSIT_MULTI_TVA');
		$conf->global->MAIN_DEPOSIT_MULTI_TVA = '1';

		// Order with 2 VAT rates: 100 at 20% and 50 at 5.5%, so 120 + 52.75 = 172.75
		$order = new Commande($db);
		$order->socid = $soc->id;
		$order->date = dol_now();
		$order->cond_reglement_id = (int) $obj->rowid;
		$this->assertGreaterThan(0, $order->create($user), (string) $order->error);
		$this->assertGreaterThan(0, $order->addline('Line 20', 100, 1, 20));
		$this->assertGreaterThan(0, $order->addline('Line 5.5', 50, 1, 5.5));
		$order->fetch($order->id);
		$order->fetch_lines();
		$order->deposit_percent = '30';
		$this->assertEquals(172.75, (float) price2num($order->total_ttc, 'MT'));

		$deposit = Facture::createDepositFromOrigin($order, dol_now(), (int) $obj->rowid, $user);
		$this->assertNotNull($deposit, (string) $order->error);
		$this->assertEquals(2, count($deposit->lines), 'One line per VAT rate');
		$this->assertEqualsWithDelta(51.825, (float) $deposit->total_ttc, 0.011, 'The deposit is 30% of the TTC of the order (to the cent)');

		// Order with a total of 0: 100 and -100 at 20%
		$order2 = new Commande($db);
		$order2->socid = $soc->id;
		$order2->date = dol_now();
		$order2->cond_reglement_id = (int) $obj->rowid;
		$this->assertGreaterThan(0, $order2->create($user), (string) $order2->error);
		$this->assertGreaterThan(0, $order2->addline('Line +', 100, 1, 20));
		$this->assertGreaterThan(0, $order2->addline('Line -', -100, 1, 20));
		$order2->fetch($order2->id);
		$order2->fetch_lines();
		$order2->deposit_percent = '30';
		$this->assertEquals(0, (float) price2num($order2->total_ttc, 'MT'));

		$deposit2 = Facture::createDepositFromOrigin($order2, dol_now(), (int) $obj->rowid, $user);
		$this->assertNotNull($deposit2, 'No division by zero when the total of the order is 0');

		$conf->global->MAIN_DEPOSIT_MULTI_TVA = $savmulti;
		$db->rollback();
	}

	/**
	 * testSendEmailsRemindersOncePerDay
	 *
	 * @return  void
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
		$thirdparty = new Societe($db);
		$thirdparty->name = 'Thirdparty of the reminders test';
		$thirdparty->email = 'customer@example.com';
		$thirdparty->client = 1;
		$thirdparty->code_client = -1;
		$this->assertGreaterThan(0, $thirdparty->create($user), (string) $thirdparty->error);

		// Validated and unpaid invoice, due 7 days ago
		$invoice = new Facture($db);
		$invoice->socid = $thirdparty->id;
		$invoice->date = dol_now();
		$invoice->cond_reglement_id = 1;
		$this->assertGreaterThan(0, $invoice->create($user), (string) $invoice->error);
		$this->assertGreaterThan(0, $invoice->addline('Line', 100, 1, 20));
		$duedate = dol_get_first_hour(dol_time_plus_duree(dol_now(), -7, 'd'), 'gmt');
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET fk_statut = ".Facture::STATUS_VALIDATED.", paye = 0, date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $invoice->id));

		// The reminder was already sent today: its event has a label longer than 128 characters, so it is truncated when saved, and with a quote, so it is sanitized
		$template = 'Reminder "template" with a very long name to check that the event of a reminder already sent is still found';
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'facture_send', 0, '".$db->idate(dol_now())."', '".$db->escape($template)."', 990, '1', 1, 'Topic', 0, 'Content')");
		$event = new ActionComm($db);
		$event->type_code = 'AC_OTH_AUTO';
		$event->code = 'AC_EMAIL';
		$event->label = 'sendEmailsRemindersOnInvoiceDueDateOK (nbdays=-7 paymentmode=all datetouse=duedate forcerecipient= template='.$template.')';
		$event->socid = $thirdparty->id;
		$event->elementtype = 'invoice';
		$event->elementid = $invoice->id;
		$event->datep = dol_now();
		$event->datef = $event->datep;
		$event->percentage = -1;
		$event->authorid = $user->id;
		$event->userownerid = $user->id;
		$this->assertGreaterThan(128, dol_strlen($event->label));
		$this->assertGreaterThan(0, $event->create($user), (string) $event->error);

		// Mails are disabled here: a reminder sent again would be recorded as a failed sending of the same invoice
		$localobject = new Facture($db);
		$localobject->sendEmailsRemindersOnInvoiceDueDate(-7, 'all', $template);
		$resql = $db->query("SELECT count(*) as nb FROM ".MAIN_DB_PREFIX."actioncomm WHERE elementtype = 'invoice' AND fk_element = ".((int) $invoice->id)." AND code = 'AC_EMAIL'");
		$obj = $db->fetch_object($resql);
		$this->assertEquals(1, $obj->nb, 'The reminder was sent again');

		// Another job that differs only by the recipient has its own memory, even if the label is truncated: its reminder is sent
		$localobject->sendEmailsRemindersOnInvoiceDueDate(-7, 'all', $template, 'duedate', 'other@example.com');
		$resql = $db->query("SELECT count(*) as nb FROM ".MAIN_DB_PREFIX."actioncomm WHERE elementtype = 'invoice' AND fk_element = ".((int) $invoice->id)." AND code = 'AC_EMAIL'");
		$obj = $db->fetch_object($resql);
		$this->assertEquals(2, $obj->nb, 'The reminder of a job with another recipient was not sent');
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."c_email_templates WHERE label = '".$db->escape($template)."'");
		$conf->global->MAIN_MAIL_EMAIL_FROM = $savmailfrom;
	}

	/**
	 * testSendEmailsRemindersSeveralLevels
	 *
	 * @return  void
	 */
	public function testSendEmailsRemindersSeveralLevels()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Facture($db);

		// One delay and one template per level (delays far in the future so that no invoice matches)
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate('36500;36501;36502', 'all', 'Reminder1;Reminder2;Reminder3');
		$this->assertEquals(0, $result, $localobject->error);
		$this->assertEquals(3, substr_count($localobject->output, 'Nb of emails sent'));

		// Spaces around the values are accepted
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate(' 36500 ; 36501 ', 'all', 'Reminder1 ; Reminder2');
		$this->assertEquals(0, $result, $localobject->error);

		// Not the same number of delays and templates
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate('10;0', 'all', 'Reminder1');
		$this->assertEquals(1, $result);

		// A delay that is not a number is refused, it must not be read as 0 (the due date) and send the reminder of the day
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate('10;O', 'all', 'Reminder1;Reminder2');
		$this->assertEquals(1, $result);

		// A delay that is not an integer is refused too, it would be truncated to 5
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate('10;5.5', 'all', 'Reminder1;Reminder2');
		$this->assertEquals(1, $result);
	}

	/**
	 * testSendEmailsRemindersSeveralLevelsError
	 *
	 * @return  void
	 */
	public function testSendEmailsRemindersSeveralLevelsError()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->MAIN_MAIL_EMAIL_FROM = 'test@example.com';
		$db->query("INSERT INTO ".$db->prefix()."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'facture_send', 0, '".$db->idate(dol_now())."', 'TestLevels', 990, '1', 1, 'Topic', 0, 'Content')");

		// An invoice that is due today, for a third party without email: its reminder fails
		$soc = new Societe($db);
		$soc->name = 'TESTLEVELS '.dol_now();
		$soc->client = 1;
		$soc->code_client = -1;
		$socid = $soc->create($user);
		$invoice = new Facture($db);
		$invoice->socid = $socid;
		$invoice->date = dol_now();
		$invoice->cond_reglement_id = 1;
		$id = $invoice->create($user);
		$invoice->addline('Test', 100, 1, 20);
		$duedate = dol_get_first_hour(dol_now(), 'gmt');
		$db->query("UPDATE ".$db->prefix()."facture SET fk_statut = 1, paye = 0, date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $id));

		// The error of the level of today is returned, even if the other level has nothing to send
		$localobject = new Facture($db);
		$result = $localobject->sendEmailsRemindersOnInvoiceDueDate('0;36500', 'all', 'TestLevels;TestLevels');
		$this->assertEquals(1, $result);
		$this->assertStringContainsString('thirdparty id='.$socid.'.', $localobject->error);

		// Clean
		$db->query("DELETE FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $id));
		$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $id));
		$db->query("DELETE FROM ".$db->prefix()."societe WHERE rowid = ".((int) $socid));
		$db->query("DELETE FROM ".$db->prefix()."c_email_templates WHERE label = 'TestLevels'");
	}

	/**
	 * testSendEmailsRemindersSeveralLevelsTemplates
	 *
	 * @return  void
	 */
	public function testSendEmailsRemindersSeveralLevelsTemplates()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->MAIN_MAIL_EMAIL_FROM = 'test@example.com';
		foreach (array('TestLevelA' => 'TopicOfLevelA', 'TestLevelB' => 'TopicOfLevelB') as $label => $topic) {
			$db->query("INSERT INTO ".$db->prefix()."c_email_templates (entity, type_template, private, datec, label, position, enabled, active, topic, joinfiles, content) VALUES (1, 'facture_send', 0, '".$db->idate(dol_now())."', '".$label."', 990, '1', 1, '".$topic."', 0, 'Content')");
		}

		// An invoice due today and an invoice due 3 days ago, for third parties with an email
		$items = array();
		foreach (array('today' => 0, 'threedaysago' => -3) as $key => $shift) {
			$soc = new Societe($db);
			$soc->name = 'TESTLEVELS '.$key.' '.dol_now();
			$soc->email = 'customer@example.com';
			$soc->client = 1;
			$soc->code_client = -1;
			$socid = $soc->create($user);
			$invoice = new Facture($db);
			$invoice->socid = $socid;
			$invoice->date = dol_now();
			$invoice->cond_reglement_id = 1;
			$id = $invoice->create($user);
			$invoice->addline('Test', 100, 1, 20);
			$duedate = dol_get_first_hour(dol_time_plus_duree(dol_now(), $shift, 'd'), 'gmt');
			$db->query("UPDATE ".$db->prefix()."facture SET fk_statut = 1, paye = 0, date_lim_reglement = '".$db->idate($duedate, 'gmt')."' WHERE rowid = ".((int) $id));
			$items[$key] = array('socid' => $socid, 'id' => $id);
		}

		// Each level uses its own template (with spaces around the values). Mails are disabled here, so each reminder is recorded as a failed sending, with the subject of its template
		$localobject = new Facture($db);
		$localobject->sendEmailsRemindersOnInvoiceDueDate('0 ; -3', 'all', 'TestLevelA ; TestLevelB');
		foreach (array('today' => 'TopicOfLevelA', 'threedaysago' => 'TopicOfLevelB') as $key => $topic) {
			$resql = $db->query("SELECT email_subject FROM ".$db->prefix()."actioncomm WHERE elementtype = 'invoice' AND fk_element = ".((int) $items[$key]['id'])." AND label = 'sendEmailsRemindersOnInvoiceDueDateKO'");
			$this->assertEquals(1, $db->num_rows($resql), 'Reminders of the invoice '.$key);
			$this->assertStringContainsString($topic, $db->fetch_object($resql)->email_subject);
		}

		foreach ($items as $item) {
			$db->query("DELETE FROM ".$db->prefix()."actioncomm WHERE fk_soc = ".((int) $item['socid']));
			$db->query("DELETE FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $item['id']));
			$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $item['id']));
			$db->query("DELETE FROM ".$db->prefix()."societe WHERE rowid = ".((int) $item['socid']));
		}
		$db->query("DELETE FROM ".$db->prefix()."c_email_templates WHERE label IN ('TestLevelA', 'TestLevelB')");
	}

	/**
	 * Check HT weighting, discounts, zero progress and the native storage modes.
	 *
	 * @return void
	 */
	public function testSituationWeightedProgress()
	{
		global $conf, $db;

		$savedconf = $conf;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
		$conf->global->MAIN_APPLY_DISCOUNT_ON_UNIT_PRICE_THEN_ROUND_BEFORE_MULTIPLICATION_BY_QTY = '';
		try {
			// Each line is [unit price HT, quantity, discount %, progress %, product type].
			$cases = array(
				array(19.0, array(array(9000, 1, 0, 10, 0), array(1000, 1, 0, 100, 1))),
				array(10.0, array(array(9000, 1, 0, 0, 0), array(1000, 1, 0, 100, 1))),
				array(50.0, array(array(2000, 1, 50, 0, 0), array(1000, 1, 0, 100, 1))),
				array(25.0, array(array(1000, 3, 0, 0, 0), array(1000, 1, 0, 100, 1))),
				array(0.0, array(array(1000, 1, 0, 0, 0))),
				array(100.0, array(array(1000, 1, 0, 100, 0))),
				array(25.0, array(array(-1000, 1, 0, 25, 0))),
				array(50.0, array(array(2000, 1, 0, 50, 0), array(-1000, 1, 0, 50, 1))),
				array(20.0, array(array(1000, 1, 0, 20, 0), array(9999, 1, 0, 100, 9))),
				array(null, array()),
				array(null, array(array(0, 1, 0, 100, 0))),
				array(null, array(array(1000, 1, 100, 50, 0))),
				array(null, array(array(1000, 1, 0, 50, 0), array(-1000, 1, 0, 50, 1))),
			);
			foreach (array(1, 2) as $mode) {
				$conf->global->INVOICE_USE_SITUATION = $mode;
				foreach ($cases as $case) {
					$invoice = new Facture($db);
					$invoice->lines = array();
					foreach ($case[1] as $values) {
						$line = new FactureLigne($db);
						$line->subprice = $values[0];
						$line->qty = $values[1];
						$line->remise_percent = $values[2];
						$line->situation_percent = $values[3];
						$line->product_type = $values[4];
						$invoice->lines[] = $line;
					}
					if ($case[0] === null) {
						$this->assertSame(null, $invoice->getSituationProgress());
					} else {
						$this->assertEqualsWithDelta($case[0], $invoice->getSituationProgress(), 0.000001);
					}
				}
			}
		} finally {
			$conf = $savedconf;
		}
	}

	/**
	 * Check global progress against the full HT base, independently of the storage mode.
	 *
	 * @return void
	 */
	public function testSituationGlobalProgress()
	{
		global $conf, $db;

		$savedconf = $conf;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		try {
			foreach (array(1, 2) as $mode) {
				$conf->global->INVOICE_USE_SITUATION = $mode;
				$invoice = new Facture($db);
				$invoice->lines = array();
				foreach (array(array(2000, 85), array(1000, 90)) as $values) {
					$line = new FactureLigne($db);
					$line->subprice = $values[0];
					$line->qty = 1;
					$line->remise_percent = 0;
					$line->situation_percent = $values[1];
					$line->product_type = 0;
					$invoice->lines[] = $line;
				}
				$this->assertEqualsWithDelta(100 * 400 / 3000, $invoice->getSituationProgress(400.0), 0.000001);
				$this->assertEqualsWithDelta(100.0, $invoice->getSituationProgress(3000.0), 0.000001);
				$this->assertEqualsWithDelta(0.0, $invoice->getSituationProgress(0.0), 0.000001);
				// A credit note reduces the billed total without changing the situation's base.
				$this->assertEqualsWithDelta(90.0, $invoice->getSituationProgress(2700.0), 0.000001);
				// A revised full amount changes the denominator, not the amount already billed.
				$invoice->lines[0]->subprice = 3000;
				$this->assertEqualsWithDelta(75.0, $invoice->getSituationProgress(3000.0), 0.000001);
				$invoice->lines = array();
				$this->assertSame(null, $invoice->getSituationProgress(0.0));
			}
		} finally {
			$conf = $savedconf;
		}
	}

	/**
	 * Validating a draft customer invoice must rename the index lines of its attached files,
	 * also outside the first entity, where the indexed path starts with the entity number.
	 *
	 * @return	void
	 */
	public function testFactureValidRenamesEcmFilesIndexOutsideFirstEntity()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmfiles.class.php';

		// Simulate an entity other than the first one: its documents are stored under DOL_DATA_ROOT/<entity>/
		$savdiroutput = $conf->invoice->dir_output;
		$conf->invoice->dir_output = DOL_DATA_ROOT.'/2/facture';

		try {
			$localobject = new Facture($db);
			$localobject->initAsSpecimen();
			$result = $localobject->create($user);
			$this->assertGreaterThan(0, $result, $localobject->errorsToString());

			$provref = $localobject->ref;
			$idprefixed = $this->createEcmFileIndex($db, $user, '2/facture/'.$provref, $provref.'-repro.txt', $localobject);
			$idother = $this->createEcmFileIndex($db, $user, '2/facture/'.$provref, 'other.txt', $localobject);

			$result = $localobject->validate($user);
			$this->assertGreaterThan(0, $result, $localobject->errorsToString());
			$newref = $localobject->ref;
			$this->assertNotEquals($provref, $newref);

			$ecmfile = new EcmFiles($db);
			$ecmfile->fetch($idprefixed);
			$this->assertEquals('2/facture/'.$newref, $ecmfile->filepath);
			$this->assertEquals($newref.'-repro.txt', $ecmfile->filename);

			$ecmfile = new EcmFiles($db);
			$ecmfile->fetch($idother);
			$this->assertEquals('2/facture/'.$newref, $ecmfile->filepath);
			$this->assertEquals('other.txt', $ecmfile->filename);
		} finally {
			$conf->invoice->dir_output = $savdiroutput;
		}
	}

	/**
	 * Edit an object to test updates
	 *
	 * @param   Facture $localobject        Object Facture
	 * @return  void
	 */
	public function changeProperties(&$localobject)
	{
		$localobject->note_private = 'New note';
		//$localobject->note='New note after update';
	}
}
