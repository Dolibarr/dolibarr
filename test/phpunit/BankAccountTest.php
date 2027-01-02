<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/BankAccounrTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/bank.lib.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$langs->load("main");


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class BankAccountTest extends CommonClassTest
{
	/**
	 * Test country-specific bank account fields and labels.
	 *
	 * @return void
	 */
	public function testNorthAmericanBankAccountFieldsAndLabels()
	{
		global $db;

		$account = new Account($db);
		$account->country_code = 'CA';

		$this->assertSame(3, $account->useDetailedBBAN());
		$this->assertSame(array('BankCode', 'DeskCode', 'BankAccountNumber'), $account->getFieldsToShow());
		$this->assertSame('InstitutionNumber', $account->getBankFieldLabel('BankCode'));
		$this->assertSame('TransitNumber', $account->getBankFieldLabel('DeskCode'));

		$account->country_code = 'FR';
		$this->assertSame(1, $account->useDetailedBBAN());

		$account->country_code = 'US';
		$this->assertSame(2, $account->useDetailedBBAN());
		$this->assertSame(array('BankCode', 'BankAccountNumber'), $account->getFieldsToShow());
		$this->assertSame('ABARoutingNumber', $account->getBankFieldLabel('BankCode'));
	}

	/**
	 * testBankAccountCreate
	 *
	 * @return  int
	 */
	public function testBankAccountCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Account($db);
		$localobject->initAsSpecimen();
		$localobject->date_solde = dol_now();
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testSepaTransferSchemaVersion
	 *
	 * The credit transfer file format of an account is stored with it, and the one of the setup is used when it has none.
	 *
	 * @return void
	 */
	public function testSepaTransferSchemaVersion()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Account($db);
		$localobject->initAsSpecimen();
		$localobject->ref = 'SEPAVERSION';
		$localobject->label = 'Credit transfer file format';
		$localobject->date_solde = dol_now();
		$localobject->sepa_transfer_schema_version = '9';
		$this->assertGreaterThan(0, $localobject->create($user), $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertSame('9', $localobject->getSepaTransferSchemaVersion());

		$localobject->sepa_transfer_schema_version = '';
		$this->assertGreaterThan(0, $localobject->update($user), $localobject->errorsToString());
		$localobject->fetch($localobject->id);
		$this->assertSame('', $localobject->sepa_transfer_schema_version);

		$savversion = getDolGlobalString('PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION');
		$conf->global->PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION = '';
		$this->assertSame('3', $localobject->getSepaTransferSchemaVersion());
		$conf->global->PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION = '9';
		$this->assertSame('9', $localobject->getSepaTransferSchemaVersion());
		$conf->global->PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION = $savversion;

		$localobject->delete($user);
	}

	/**
	 * testBankAccountFetch
	 *
	 * @param   int $id     Id of contract
	 * @return  int
	 *
	 * @depends testBankAccountCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testBankAccountFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Account($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject;
	}

	/**
	 * testBankAccountOther
	 *
	 * @param   Account  $localobject    Account
	 * @return  int
	 *
	 * @depends testBankAccountFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testBankAccountOther($localobject)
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

		$result = $localobject->needIBAN();
		//print __METHOD__." localobject->date_creation=".$localobject->date_creation."\n";
		$this->assertEquals(1, $result);

		// Test checkIbanForAccount for FR account
		$result = checkIbanForAccount($localobject);
		print __METHOD__." checkIbanForAccount(".$localobject->iban.") = ".$result."\n";
		$this->assertTrue($result);

		// Test checkIbanForAccount for CI account
		$localobject2 = new Account($db);
		$localobject2->country = 'CI';
		$localobject2->iban = 'CI77A12312341234123412341234';
		$result = checkIbanForAccount($localobject2);
		print __METHOD__." checkIbanForAccount(".$localobject2->iban.") = ".$result."\n";
		$this->assertTrue($result);

		return $localobject;
	}

	/**
	 * testCheckSwiftForAccount
	 *
	 * @param   Account  $localobject    Account
	 * @return  int
	 *
	 * @depends testBankAccountOther
	 * The depends says test is run only if previous is ok
	 */
	public function testCheckSwiftForAccount($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->bic = 'PSSTFRPPMARBIDON';

		$result = checkSwiftForAccount($localobject);
		print __METHOD__." checkSwiftForAccount ".$localobject->bic." = ".$result."\n";
		$this->assertFalse($result);


		$localobject->bic = 'PSSTFRPPMAR';

		$result = checkSwiftForAccount($localobject);
		print __METHOD__." checkSwiftForAccount ".$localobject->bic." = ".$result."\n";
		$this->assertTrue($result);

		return $localobject->id;
	}

	/**
	 * testBankAccountDelete
	 *
	 * @param   int $id     Id of contract
	 * @return  int
	 *
	 * @depends testCheckSwiftForAccount
	 * The depends says test is run only if previous is ok
	 */
	public function testBankAccountDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Account($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $result;
	}

	/**
	 * testInternalTransferIntegrity
	 *
	 * Check that a line of an internal transfer can not be deleted alone,
	 * that a line whose counterpart is missing can not be reconciled,
	 * and that deleteTransferPair() deletes both lines of the pair.
	 *
	 * @return  void
	 */
	public function testInternalTransferIntegrity()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();
		try {
			// Create 2 bank accounts with one line each
			$accounts = array();
			$lines = array();
			foreach (array(-25, 25) as $index => $amount) {
				$account = new Account($db);
				$account->initAsSpecimen();
				$account->ref = 'TRTEST'.$index;
				$account->label = 'TRTEST'.$index;
				$account->date_solde = dol_now();
				$result = $account->create($user);
				$this->assertGreaterThan(0, $result);
				$accounts[] = $account;

				$idline = $account->addline(dol_now(), 'VIR', 'Internal transfer test', $amount, '', 0, $user);
				$this->assertGreaterThan(0, $idline);
				$line = new AccountLine($db);
				$this->assertGreaterThan(0, $line->fetch($idline));
				$lines[] = $line;
			}

			// Link the 2 lines as an internal transfer (links are created in both directions)
			$result = $accounts[0]->add_url_line($lines[0]->id, $lines[1]->id, '/compta/bank/line.php?rowid=', '(banktransfert)', 'banktransfert');
			$this->assertGreaterThan(0, $result);
			$result = $accounts[1]->add_url_line($lines[1]->id, $lines[0]->id, '/compta/bank/line.php?rowid=', '(banktransfert)', 'banktransfert');
			$this->assertGreaterThan(0, $result);

			// Each line detects its counterpart
			$this->assertSame((int) $lines[1]->id, $lines[0]->getTransferPeerId());
			$this->assertSame((int) $lines[0]->id, $lines[1]->getTransferPeerId());

			// A line of the pair can not be deleted alone
			$this->assertLessThan(0, $lines[0]->delete($user));

			// Deletion of the pair is refused when one line is reconciled
			$lines[1]->num_releve = '202601';
			$this->assertGreaterThan(0, $lines[1]->update_conciliation($user, 0));
			$this->assertLessThan(0, $lines[0]->deleteTransferPair($user));
			$this->assertGreaterThan(0, $lines[1]->update_conciliation($user, 0, 0));	// Unreconcile

			// A second instance reconciles the initiating line after it was loaded.
			$current = new AccountLine($db);
			$this->assertGreaterThan(0, $current->fetch($lines[0]->id));
			$current->num_releve = '202601';
			$this->assertGreaterThan(0, $current->update_conciliation($user, 0));
			$this->assertLessThan(0, $lines[0]->deleteTransferPair($user));
			$this->assertGreaterThan(0, $current->fetch($lines[0]->id));
			$this->assertSame(1, (int) $current->rappro);
			$this->assertGreaterThan(0, $current->update_conciliation($user, 0, 0));

			// A points to B, but B also points to C.
			$thirdid = $accounts[0]->addline(dol_now(), 'VIR', 'Conflicting transfer', -25, '', 0, $user);
			$this->assertGreaterThan(0, $thirdid);
			$result = $accounts[1]->add_url_line($lines[1]->id, $thirdid, '/compta/bank/line.php?rowid=', '(banktransfert)', 'banktransfert');
			$this->assertGreaterThan(0, $result);
			$current->num_releve = '202601';
			$this->assertLessThan(0, $current->update_conciliation($user, 0));
			$this->assertSame('ErrorBankTransferLink', $current->error);
			$this->assertGreaterThan(0, $current->fetch($lines[0]->id));
			$this->assertSame(0, (int) $current->rappro);
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".((int) $lines[1]->id)." AND url_id = ".((int) $thirdid)." AND type = 'banktransfert'";
			$this->assertNotFalse($db->query($sql));

			// Deletion of the pair succeeds and removes both lines
			$this->assertGreaterThan(0, $lines[0]->deleteTransferPair($user));
			$this->assertSame(0, $lines[0]->fetch($lines[0]->id));
			$this->assertSame(0, $lines[1]->fetch($lines[1]->id));

			// A line whose counterpart was deleted can not be reconciled
			$idline = $accounts[0]->addline(dol_now(), 'VIR', 'Orphan test', -25, '', 0, $user);
			$this->assertGreaterThan(0, $idline);
			// Simulate a dangling link left by an old one-sided deletion
			$result = $accounts[0]->add_url_line($idline, $lines[1]->id, '/compta/bank/line.php?rowid=', '(banktransfert)', 'banktransfert');
			$this->assertGreaterThan(0, $result);
			$orphan = new AccountLine($db);
			$this->assertGreaterThan(0, $orphan->fetch($idline));
			$this->assertSame(-1, $orphan->getTransferPeerId());
			$orphan->num_releve = '202601';
			$this->assertLessThan(0, $orphan->update_conciliation($user, 0));
		} finally {
			$db->rollback();
		}
	}
}
