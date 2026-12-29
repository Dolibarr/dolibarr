<?php
/* Copyright (C) 2026		Quentin VIAL--GOUTEYRON	<quentin.vial-gouteyron@atm-consulting.fr>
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
 *      \file       test/phpunit/FormSetupTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for FormSetup
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.form.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.formsetup.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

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
 * @remarks backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FormSetupTest extends CommonClassTest
{
	/**
	 * Build a setup item whose value is always posted and whose save returns $saveResult.
	 *
	 * @param	string	$confKey		Constant name
	 * @param	int		$saveResult		Value returned by saveConfValue()
	 * @return	FormSetupItem
	 */
	private function buildItem($confKey, $saveResult)
	{
		$item = new class ($confKey) extends FormSetupItem {
			/** @var int */
			public $saveResult = 1;
			/** @var int */
			public $saveCalls = 0;

			/**
			 * @return int
			 */
			public function setValueFromPost()
			{
				$this->fieldValue = 'x';
				return 1;
			}

			/**
			 * @return int
			 */
			public function saveConfValue()
			{
				$this->saveCalls++;
				return $this->saveResult;
			}
		};
		$item->saveResult = $saveResult;

		return $item;
	}

	/**
	 * A failed save of one item must make saveConfFromPost() fail and stop the loop.
	 *
	 * @return	void
	 */
	public function testSaveConfFromPostFailsWhenAnItemIsNotSaved()
	{
		global $db, $langs;

		$formSetup = new FormSetup($db, $langs);
		$failing = $this->buildItem('PHPUNIT_FORMSETUP_FAILING', -1);
		$next = $this->buildItem('PHPUNIT_FORMSETUP_NEXT', 1);
		$formSetup->items = array($failing->confKey => $failing, $next->confKey => $next);

		$result = $formSetup->saveConfFromPost(true);

		$this->assertSame(-1, $result);
		$this->assertSame(1, $failing->saveCalls);
		$this->assertSame(0, $next->saveCalls);
	}

	/**
	 * When every item is saved, saveConfFromPost() succeeds.
	 *
	 * @return	void
	 */
	public function testSaveConfFromPostSucceedsWhenAllItemsAreSaved()
	{
		global $db, $langs;

		$formSetup = new FormSetup($db, $langs);
		$first = $this->buildItem('PHPUNIT_FORMSETUP_FIRST', 1);
		$second = $this->buildItem('PHPUNIT_FORMSETUP_SECOND', 1);
		$formSetup->items = array($first->confKey => $first, $second->confKey => $second);

		$result = $formSetup->saveConfFromPost(true);

		$this->assertSame(1, $result);
		$this->assertSame(1, $first->saveCalls);
		$this->assertSame(1, $second->saveCalls);
	}
}
