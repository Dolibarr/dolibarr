<?php
/* Copyright (C) 2026 W&S Technik GmbH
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
 */

/**
 *      \file       test/phpunit/ApiKeyPrefixTest.php
 *      \ingroup    test
 *      \brief      PHPUnit tests of the API keys managed by modules (hooks apiKeyPrefixes and apiKeyLookup)
 */

global $conf,$user,$langs,$db;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/hookmanager.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/commonhookactions.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/api.lib.php';
require_once dirname(__FILE__).'/../../htdocs/api/class/api_access.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

/**
 * Hook class of a module that answers to apiKeyPrefixes
 */
class ActionsApiKeyPrefixTest extends CommonHookActions
{
	/**
	 * @var mixed Answer to give
	 */
	public $answer;

	/**
	 * @var int Return code to give
	 */
	public $return = 0;

	/**
	 * Constructor
	 *
	 * @param	mixed	$answer		Answer to give
	 * @param	int		$return		Return code to give
	 */
	public function __construct($answer, $return = 0)
	{
		$this->answer = $answer;
		$this->return = $return;
	}

	/**
	 * Hook apiKeyPrefixes
	 *
	 * @return	int		Return code
	 */
	public function apiKeyPrefixes()
	{
		if ($this->answer instanceof Exception) {
			throw $this->answer;
		}
		$this->results = array('apiKeyPrefixes' => $this->answer);
		return $this->return;
	}
}

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ApiKeyPrefixTest extends CommonClassTest
{
	/**
	 * Return the prefixes found when modules give some answers
	 *
	 * @param	ActionsApiKeyPrefixTest[]	$actions	Hook classes of modules
	 * @return	string[]|null							Prefixes
	 */
	private function getPrefixes($actions)
	{
		global $db;

		$hookmanager = new HookManager($db);
		foreach ($actions as $key => $action) {
			$hookmanager->hooks['api']['module'.$key] = $action;
			$hookmanager->hooksSorted['api']['50:module'.$key] = $action;
		}

		return dolGetApiKeyPrefixesOfModules($hookmanager);
	}

	/**
	 * testDolGetApiKeyPrefixesOfModules
	 *
	 * @return void
	 */
	public function testDolGetApiKeyPrefixesOfModules()
	{
		$this->assertSame(array(), dolGetApiKeyPrefixesOfModules(null));
		$this->assertSame(array(), $this->getPrefixes(array()));

		$hookmanager = new HookManager($GLOBALS['db']);
		$hookmanager->resArray = array('apiKeyPrefixes' => array('old_'));	// Answer of a previous call
		$this->assertSame(array(), dolGetApiKeyPrefixesOfModules($hookmanager));

		$this->assertSame(array('abc_'), $this->getPrefixes(array(new ActionsApiKeyPrefixTest(array('abc_')))));
		$this->assertSame(array('abc_', 'xyz1_'), $this->getPrefixes(array(new ActionsApiKeyPrefixTest(array('abc_')), new ActionsApiKeyPrefixTest(array('xyz1_', 'abc_')))));
	}

	/**
	 * testDolGetApiKeyPrefixesOfModulesBadAnswer
	 *
	 * @return void
	 */
	public function testDolGetApiKeyPrefixesOfModulesBadAnswer()
	{
		foreach (array(null, new Exception('Test'), 'abc_', array(''), array('_'), array('ab_'), array('abc'), array("abc_\n"), array('a c_'), array(123), array(null)) as $answer) {
			$this->assertTrue($this->getPrefixes(array(new ActionsApiKeyPrefixTest($answer))) === null, 'Answer '.json_encode($answer));
		}
		$this->assertTrue($this->getPrefixes(array(new ActionsApiKeyPrefixTest(array('abc_'), -1))) === null);
		$this->assertTrue($this->getPrefixes(array(new ActionsApiKeyPrefixTest(array('abc_'), 1))) === null);
	}

	/**
	 * testDolIsApiKeyOfModule
	 *
	 * @return void
	 */
	public function testDolIsApiKeyOfModule()
	{
		$this->assertTrue(dolIsApiKeyOfModule('abc_0123', array('xyz_', 'abc_')));
		$this->assertTrue(dolIsApiKeyOfModule('ABC_0123', array('abc_')));
		$this->assertTrue(dolIsApiKeyOfModule(' abc_0123', array('abc_')));
		$this->assertTrue(dolIsApiKeyOfModule('Bearer abc_0123', array('abc_')));
		$this->assertTrue(dolIsApiKeyOfModule('"abc_0123', array('abc_')));
		$this->assertTrue(dolIsApiKeyOfModule('Bearer%20abc_0123', array('abc_')));
		$this->assertFalse(dolIsApiKeyOfModule('abc', array('abc_')));
		$this->assertFalse(dolIsApiKeyOfModule('abc_0123', array()));
	}

	/**
	 * testEvaluateApiKeyLookup
	 *
	 * @return void
	 */
	public function testEvaluateApiKeyLookup()
	{
		$match = array('result' => 'match', 'user_id' => 7, 'entity' => 1);

		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(0, array());
		$this->assertSame('none', $lookup['result']);
		$this->assertSame($match, DolibarrApiAccess::evaluateApiKeyLookup(0, array('apiKeyLookup' => array($match))));
		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(0, array('apiKeyLookup' => array($match, $match)));
		$this->assertSame('ambiguous', $lookup['result']);
		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(0, array('apiKeyLookup' => array($match, array('result' => 'error'))));
		$this->assertSame('error', $lookup['result']);
		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(0, array('apiKeyLookup' => array('user_id' => 7)));
		$this->assertSame('error', $lookup['result']);
		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(-1, array('apiKeyLookup' => array($match)));
		$this->assertSame('error', $lookup['result']);
		$lookup = DolibarrApiAccess::evaluateApiKeyLookup(1, array('apiKeyLookup' => array($match)));
		$this->assertSame('error', $lookup['result']);
	}
}
