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
 * \file       test/phpunit/BookkeepingTemplateTest.php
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
class BookkeepingTemplateTest extends CommonClassTest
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
	 * testBookkeepingTemplateCreate
	 *
	 * @return int		the ID of the created object
	 */
	public function testBookkeepingTemplateCreate(): int
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$template = new BookkeepingTemplate($db);
		$template->entity = $conf->entity;
		$template->code = 'PHPUNIT_TPL';
		$template->label = 'PHPUnit Template';
		$result = $template->create($user);

		print __METHOD__." result=".$result." id=".$template->id."\n";
		$this->assertGreaterThan(0, $result, 'Cannot create bookkeeping template: '.implode(',', $template->errors));

		return $template->id;
	}

	/**
	 * testBookkeepingTemplateFetch
	 *
	 * @param	int		$id			 Id of bookkeeping template entry
	 * @return	BookkeepingTemplate    BookkeepingTemplate record object
	 *
	 * @depends	testBookkeepingTemplateCreate
	 */
	public function testBookkeepingTemplateFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$template = new BookkeepingTemplate($db);
		$result = $template->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals('PHPUNIT_TPL', $template->code);
		$this->assertEquals('PHPUnit Template', $template->label);

		return $template;
	}

	/**
	 * testBookkeepingTemplateUpdate
	 *
	 * @param	BookkeepingTemplate	$template	BookkeepingTemplate object
	 * @return	int								ID of the template
	 *
	 * @depends	testBookkeepingTemplateFetch
	 */
	public function testBookkeepingTemplateUpdate($template)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$template->label = 'PHPUnit Template Updated';
		$result = $template->update($user);

		print __METHOD__." id=".$template->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot update bookkeeping template: '.implode(',', $template->errors));

		return $template->id;
	}

	/**
	 * testBookkeepingTemplateFetchAfterUpdate
	 *
	 * @param	int		$id			 Id of bookkeeping template entry
	 * @return	BookkeepingTemplate    BookkeepingTemplate record object
	 *
	 * @depends	testBookkeepingTemplateUpdate
	 */
	public function testBookkeepingTemplateFetchAfterUpdate($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$template = new BookkeepingTemplate($db);
		$result = $template->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$this->assertEquals('PHPUnit Template Updated', $template->label);

		return $template;
	}

	/**
	 * testBookkeepingTemplateDelete
	 *
	 * @param	BookkeepingTemplate	$template	BookkeepingTemplate object
	 * @return	void
	 *
	 * @depends	testBookkeepingTemplateFetchAfterUpdate
	 */
	public function testBookkeepingTemplateDelete($template)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $template->delete($user);

		print __METHOD__." id=".$template->id." result=".$result."\n";
		$this->assertGreaterThan(0, $result, 'Cannot delete bookkeeping template: '.implode(',', $template->errors));

		// Verify it's gone
		$template2 = new BookkeepingTemplate($db);
		$result = $template2->fetch($template->id);
		$this->assertLessThan(1, $result, 'Template should not be found after deletion');
	}
}
