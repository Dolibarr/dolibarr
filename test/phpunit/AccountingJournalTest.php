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
 * \file       test/phpunit/AccountingJournalTest.php
 * \ingroup    test
 * \brief      PHPUnit test
 *	\remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountingjournal.class.php';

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
class AccountingJournalTest extends CommonClassTest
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
	 * testAccountingJournalCreate
	 *
	 * @return int		the ID of the created object
	 */
	public function testAccountingJournalCreate(): int
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$journal = new AccountingJournal($db);
		$journal->entity = $conf->entity;
		$journal->code = 'PHPUNIT_OD';
		$journal->label = 'PHPUnit Miscellaneous Journal';
		$journal->nature = 1; // various operations
		$journal->active = 1;
		$result = $journal->create($user);

		print __METHOD__." result=".$result." id=".$journal->id."\n";
		$this->assertGreaterThan(0, $result, 'Cannot create accounting journal: '.$journal->error);

		return $journal->id;
	}

	/**
	 * testAccountingJournalCreateInvalidNature
	 *
	 * @return void
	 */
	public function testAccountingJournalCreateInvalidNature()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$journal = new AccountingJournal($db);
		$journal->entity = $conf->entity;
		$journal->code = 'PHPUNIT_INVALID';
		$journal->label = 'PHPUnit Invalid Nature';
		$journal->nature = 99; // invalid nature
		$journal->active = 1;
		$result = $journal->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan(0, $result, 'Creating a journal with invalid nature must fail');
	}

	/**
	 * testAccountingJournalFetch
	 *
	 * @param	int		$id			 Id of accounting journal entry
	 * @return	AccountingJournal    AccountingJournal record object
	 *
	 * @depends	testAccountingJournalCreate
	 */
	public function testAccountingJournalFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$journal = new AccountingJournal($db);
		$result = $journal->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals('PHPUNIT_OD', $journal->code);
		$this->assertEquals('PHPUnit Miscellaneous Journal', $journal->label);
		$this->assertEquals(1, (int) $journal->nature);
		$this->assertEquals(1, (int) $journal->active);

		return $journal;
	}

	/**
	 * testAccountingJournalFetchByCode
	 *
	 * @param	AccountingJournal	$journal	AccountingJournal object
	 * @return	void
	 *
	 * @depends	testAccountingJournalFetch
	 */
	public function testAccountingJournalFetchByCode($journal)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$journal2 = new AccountingJournal($db);
		$result = $journal2->fetch(0, 'PHPUNIT_OD');
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals($journal->id, $journal2->id);
		$this->assertEquals('PHPUNIT_OD', $journal2->code);
	}

	/**
	 * testAccountingJournalGetLibType
	 *
	 * @return void
	 */
	public function testAccountingJournalGetLibType()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$journal = new AccountingJournal($db);
		$journal->nature = 1;
		$label = $journal->getLibType();
		$this->assertIsString($label);
		$this->assertNotEmpty($label);

		$journal->nature = 2;
		$label = $journal->getLibType();
		$this->assertIsString($label);
		$this->assertNotEmpty($label);
	}

	/**
	 * testAccountingJournalDelete
	 *
	 * @param	AccountingJournal	$journal	AccountingJournal object
	 * @return	void
	 *
	 * @depends	testAccountingJournalFetch
	 */
	public function testAccountingJournalDelete($journal)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_journal WHERE rowid = ".((int) $journal->id));
		$this->assertNotFalse($result, 'Failed to delete test journal: '.$db->lasterror());

		// Verify it's gone
		$journal2 = new AccountingJournal($db);
		$result = $journal2->fetch($journal->id);
		$this->assertEquals(0, $result, 'Journal should not be found after deletion');
	}
}
