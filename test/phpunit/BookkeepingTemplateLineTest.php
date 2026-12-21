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
	 * @return array{lineid:int, templateid:int}		IDs of created objects
	 */
	public function testBookkeepingTemplateLineCreate(): array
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
		$templateId = $template->id;

		$line = new BookkeepingTemplateLine($db);
		$line->fk_transaction_template = $templateId;
		$line->general_account = '411000';
		$line->general_label = 'Customers';
		$line->subledger_account = '411CUST';
		$line->subledger_label = 'Customer A';
		$line->operation_label = 'Invoice payment';
		$line->debit = '100.00';
		$line->credit = '0.00';
		$result = $line->create($user);

		print __METHOD__." result=".$result." id=".$line->id." templateid=".$templateId."\n";
		$this->assertGreaterThan(0, $result, 'Cannot create bookkeeping template line: '.implode(',', $line->errors));

		return array('lineid' => $line->id, 'templateid' => $templateId);
	}

	/**
	 * testBookkeepingTemplateLineFetch
	 *
	 * @param	array{lineid:int, templateid:int}	$ids		IDs of created objects
	 * @return	array{line:BookkeepingTemplateLine, templateid:int}
	 *
	 * @depends	testBookkeepingTemplateLineCreate
	 */
	public function testBookkeepingTemplateLineFetch($ids)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line = new BookkeepingTemplateLine($db);
		$result = $line->fetch($ids['lineid']);
		print __METHOD__." id=".$ids['lineid']." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals($ids['templateid'], (int) $line->fk_transaction_template);
		$this->assertEquals('411000', $line->general_account);
		$this->assertEquals('Customers', $line->general_label);
		$this->assertEquals('411CUST', $line->subledger_account);
		$this->assertEquals('100.00', $line->debit);

		return array('line' => $line, 'templateid' => $ids['templateid']);
	}

	/**
	 * testBookkeepingTemplateLineFetchAll
	 *
	 * @param	array{line:BookkeepingTemplateLine, templateid:int}	$data		Data from previous test
	 * @return	array{line:BookkeepingTemplateLine, templateid:int}
	 *
	 * @depends	testBookkeepingTemplateLineFetch
	 */
	public function testBookkeepingTemplateLineFetchAll($data)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$lineObj = new BookkeepingTemplateLine($db);
		$result = $lineObj->fetchAll('ASC', 'rowid', 0, 0, array('customsql' => 'fk_transaction_template = '.((int) $data['templateid'])));

		print __METHOD__." count=".(is_array($result) ? count($result) : $result)."\n";
		$this->assertIsArray($result);
		$this->assertCount(1, $result, 'Expected exactly one line for the template');

		$fetchedLine = reset($result);
		$this->assertEquals($data['line']->id, $fetchedLine->id);
		$this->assertEquals('411000', $fetchedLine->general_account);

		return $data;
	}

	/**
	 * testBookkeepingTemplateLineUpdate
	 *
	 * @param	array{line:BookkeepingTemplateLine, templateid:int}	$data		Data from previous test
	 * @return	array{lineid:int, templateid:int}
	 *
	 * @depends	testBookkeepingTemplateLineFetchAll
	 */
	public function testBookkeepingTemplateLineUpdate($data)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line = $data['line'];
		$line->operation_label = 'Updated operation label';
		$line->debit = '150.00';
		$result = $line->update($user);

		print __METHOD__." id=".$line->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot update bookkeeping template line: '.implode(',', $line->errors));

		return array('lineid' => $line->id, 'templateid' => $data['templateid']);
	}

	/**
	 * testBookkeepingTemplateLineDelete
	 *
	 * @param	array{lineid:int, templateid:int}	$ids		IDs from previous test
	 * @return	void
	 *
	 * @depends	testBookkeepingTemplateLineUpdate
	 */
	public function testBookkeepingTemplateLineDelete($ids)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$line = new BookkeepingTemplateLine($db);
		$result = $line->fetch($ids['lineid']);
		$this->assertGreaterThan(0, $result);

		$result = $line->delete($user);

		print __METHOD__." id=".$ids['lineid']." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot delete bookkeeping template line: '.implode(',', $line->errors));

		// Cleanup: also delete the parent template
		$template = new BookkeepingTemplate($db);
		$template->fetch($ids['templateid']);
		$template->delete($user);

		// Verify it's gone
		$line2 = new BookkeepingTemplateLine($db);
		$result = $line2->fetch($ids['lineid']);
		$this->assertLessThan(1, $result, 'Line should not be found after deletion');
	}
}
