<?php
/* Copyright (C) 2026		Aurélien Arqué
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
 *      \file       test/phpunit/RejetPrelevementTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/prelevement/class/bonprelevement.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/prelevement/class/rejetprelevement.class.php';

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
class RejetPrelevementTest extends CommonClassTest
{
	/**
	 * testRejectTwice
	 *
	 * The reject of a line sent twice must reverse the payment of the supplier invoice only once.
	 *
	 * @return	void
	 */
	public function testRejectTwice()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$now = dol_now();

		$soc = new Societe($db);
		$soc->name = 'RejetPrelevementTest '.dol_print_date($now, 'dayhourlog');
		$soc->fournisseur = 1;
		$soc->code_fournisseur = 'auto';
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->error.implode(',', $soc->errors));

		$account = new Account($db);
		$account->ref = 'REJECTTWICE';
		$account->label = 'RejetPrelevementTest twice';
		$account->country_id = 1;
		$account->date_solde = $now;
		$account->currency_code = 'EUR';
		$accountid = $account->create($user);
		$this->assertGreaterThan(0, $accountid, (string) $account->error);

		$savaccount = getDolGlobalString('PAYMENTBYBANKTRANSFER_ID_BANKACCOUNT');
		$conf->global->PAYMENTBYBANKTRANSFER_ID_BANKACCOUNT = $accountid;

		$invoice = new FactureFournisseur($db);
		$invoice->ref_supplier = 'REJECTTWICE-'.$socid;
		$invoice->socid = $socid;
		$invoice->type = 0;		// Standard invoice
		$invoice->date = $now;
		$invoiceid = $invoice->create($user);
		$this->assertGreaterThan(0, $invoiceid, (string) $invoice->error);
		$this->assertGreaterThan(0, $invoice->addline('Test', 100, 20, 0, 0, 1), (string) $invoice->error);
		$this->assertGreaterThan(0, $invoice->validate($user), (string) $invoice->error);

		// A credit transfer order already sent to the bank
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."prelevement_bons (ref, entity, datec, amount, statut, date_trans, type, fk_bank_account)";
		$sql .= " VALUES ('REJTWICE', ".((int) $conf->entity).", '".$db->idate($now)."', 120, ".((int) BonPrelevement::STATUS_TRANSFERED);
		$sql .= ", '".$db->idate($now - 3600)."', 'bank-transfer', ".((int) $accountid).")";
		$this->assertNotFalse($db->query($sql), $db->lasterror());
		$order = new BonPrelevement($db);
		$order->fetch($db->last_insert_id(MAIN_DB_PREFIX."prelevement_bons"));
		$result = $order->addWithdrawDetail($invoiceid, $socid, 'Test', 120, '', '', '', '', 'bank-transfer');
		$this->assertEquals(0, $result, $order->error.implode(',', $order->errors));
		$this->assertEquals(0, $order->set_infocredit($user, $now), (string) $order->error);
		$invoice->fetch($invoiceid);
		$this->assertEqualsWithDelta(120, (float) $invoice->getSommePaiement(), 0.001);

		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_lignes WHERE fk_prelevement_bons = ".((int) $order->id));
		$obj = $db->fetch_object($resql);

		$reject = new RejetPrelevement($db, $user, 'bank-transfer');
		$this->assertGreaterThan(0, $reject->create($user, (int) $obj->rowid, 2, $now, $order->id));
		$this->assertEqualsWithDelta(0, (float) $invoice->getSommePaiement(), 0.001);

		$reject = new RejetPrelevement($db, $user, 'bank-transfer');
		$this->assertLessThan(0, $reject->create($user, (int) $obj->rowid, 2, $now, $order->id));
		$this->assertEqualsWithDelta(0, (float) $invoice->getSommePaiement(), 0.001, 'Payment must be reversed only once');

		$conf->global->PAYMENTBYBANKTRANSFER_ID_BANKACCOUNT = $savaccount;
	}
}
