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
 * \file       test/phpunit/BookkeepingTemplateLineTest.php
 * \ingroup    test
 * \brief      PHPUnit test
 *	\remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/bookkeepingtemplate.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/bookkeepingtemplateline.class.php';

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
class BookkeepingTemplateLineTest extends CommonClassTest
{
	/**
	 * @var int		Template ID shared across tests
	 */
	private static $templateId = 0;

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
	 * testBookkeepingTemplateLineCreate
	 *
	 * @return int		the ID of the created object
	 */
	public function testBookkeepingTemplateLineCreate(): int
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// First create a parent template
		$template = new BookkeepingTemplate($db);
		$template->entity = $conf->entity;
		$template->code = 'PHPUNIT_TPL_LINE';
		$template->label = 'PHPUnit Template For Lines';
		$result = $template->create($user);
		$this->assertGreaterThan(0, $result, 'Cannot create parent template: '.implode(',', $template->errors));
		self::$templateId = $template->id;

		$line = new BookkeepingTemplateLine($db);
		$line->fk_transaction_template = self::$templateId;
		$line->general_account = '411000';
		$line->general_label = 'Customers';
		$line->subledger_account = '411CUST';
		$line->subledger_label = 'Customer A';
		$line->operation_label = 'Invoice payment';
		$line->debit = '100.00';
		$line->credit = '0.00';
		$result = $line->create($user);

		print __METHOD__." result=".$result." id=".$line->id."\n";
		$this->assertGreaterThan(0, $result, 'Cannot create bookkeeping template line: '.implode(',', $line->errors));

		return $line->id;
	}

	/**
	 * testBookkeepingTemplateLineFetch
	 *
	 * @param	int		$id			 Id of bookkeeping template line entry
	 * @return	BookkeepingTemplateLine    BookkeepingTemplateLine record object
	 *
	 * @depends	testBookkeepingTemplateLineCreate
	 */
	public function testBookkeepingTemplateLineFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line = new BookkeepingTemplateLine($db);
		$result = $line->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals(self::$templateId, (int) $line->fk_transaction_template);
		$this->assertEquals('411000', $line->general_account);
		$this->assertEquals('Customers', $line->general_label);
		$this->assertEquals('411CUST', $line->subledger_account);
		$this->assertEquals('100.00', $line->debit);

		return $line;
	}

	/**
	 * testBookkeepingTemplateLineFetchAll
	 *
	 * @param	BookkeepingTemplateLine	$line	BookkeepingTemplateLine object
	 * @return	void
	 *
	 * @depends	testBookkeepingTemplateLineFetch
	 */
	public function testBookkeepingTemplateLineFetchAll($line)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$lineObj = new BookkeepingTemplateLine($db);
		$result = $lineObj->fetchAll('ASC', 'rowid', 0, 0, array('customsql' => 'fk_transaction_template = '.((int) self::$templateId)));

		print __METHOD__." count=".(is_array($result) ? count($result) : $result)."\n";
		$this->assertIsArray($result);
		$this->assertCount(1, $result, 'Expected exactly one line for the template');

		$fetchedLine = reset($result);
		$this->assertEquals($line->id, $fetchedLine->id);
		$this->assertEquals('411000', $fetchedLine->general_account);
	}

	/**
	 * testBookkeepingTemplateLineUpdate
	 *
	 * @param	BookkeepingTemplateLine	$line	BookkeepingTemplateLine object
	 * @return	int								ID of the line
	 *
	 * @depends	testBookkeepingTemplateLineFetch
	 */
	public function testBookkeepingTemplateLineUpdate($line)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line->operation_label = 'Updated operation label';
		$line->debit = '150.00';
		$result = $line->update($user);

		print __METHOD__." id=".$line->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot update bookkeeping template line: '.implode(',', $line->errors));

		return $line->id;
	}

	/**
	 * testBookkeepingTemplateLineDelete
	 *
	 * @param	int		$id			 Id of the line
	 * @return	void
	 *
	 * @depends	testBookkeepingTemplateLineUpdate
	 */
	public function testBookkeepingTemplateLineDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line = new BookkeepingTemplateLine($db);
		$result = $line->fetch($id);
		$this->assertGreaterThan(0, $result);

		$result = $line->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot delete bookkeeping template line: '.implode(',', $line->errors));

		// Cleanup: also delete the parent template
		if (self::$templateId > 0) {
			$template = new BookkeepingTemplate($db);
			$template->fetch(self::$templateId);
			$template->delete($user);
		}

		// Verify it's gone
		$line2 = new BookkeepingTemplateLine($db);
		$result = $line2->fetch($id);
		$this->assertLessThan(1, $result, 'Line should not be found after deletion');
	}
}
