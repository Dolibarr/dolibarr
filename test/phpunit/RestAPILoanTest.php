<?php
/* Copyright (C) 2026 Keveen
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
 *      \file       test/phpunit/RestAPILoanTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

require_once __DIR__."/AbstractRestAPITest.php";
require_once __DIR__."/../../htdocs/compta/bank/class/account.class.php";
require_once __DIR__."/../../htdocs/loan/class/loan.class.php";

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class RestAPILoanTest extends AbstractRestAPITest
{
	/**
	 * @var int[]	Ids of the loans created by the test, to delete at end of the test
	 */
	private $loanstodelete = array();

	/**
	 * @var int[]	Ids of the users created by the test, to delete at end of the test
	 */
	private $userstodelete = array();

	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('loan'), 'module loan must be enabled');
		parent::setUpBeforeClass();
	}

	/**
	 * Delete the users and loans created by the test through the API
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		foreach ($this->loanstodelete as $id) {
			$this->callApi('loans/'.$id, "Delete loan $id at end of the test", 'DELETE');
		}
		foreach ($this->userstodelete as $id) {
			$this->callApi('users/'.$id, "Delete user $id at end of the test", 'DELETE');
		}
		$this->loanstodelete = array();
		$this->userstodelete = array();

		parent::tearDown();
	}

	/**
	 * Call the API and check the error code
	 *
	 * @param string						$endpoint		Endpoint - "loans/id"
	 * @param string						$test_title		Text to be added to output
	 * @param 'GET'|'POST'|'PUT'|'DELETE'	$method			Call method
	 * @param ?array<string,mixed>			$data			Data that will be JSON encoded (POST/PUT) or sent as query params (GET/DELETE)
	 * @param int							$expected_error	Expected error code
	 * @param ?string						$api_key		API key to use instead of the one of the admin user
	 * @return mixed										Decoded JSON value returned by the service
	 */
	private function callApi($endpoint, $test_title, $method = 'GET', $data = null, $expected_error = 0, $api_key = null)
	{
		$params = '';
		$body = '';
		if ($method === 'POST' || $method === 'PUT') {
			$body = json_encode($data);
		} elseif (!empty($data)) {
			$params = '?'.http_build_query($data);
		}
		$addheaders = array('Content-Type: application/json', 'Accept: application/json', 'DOLAPIKEY: '.($api_key ?? $this->api_key));

		$httpmethod = ($method === 'PUT') ? 'PUTALREADYFORMATED' : $method;
		$result = getURLContent($this->api_url.'/'.$endpoint.$params, $httpmethod, $body, 1, $addheaders, array('http', 'https'), 2);
		$this->assertEquals(0, $result['curl_error_no'], $test_title.' Should not have a curl error');

		$object = json_decode($result['content'], true);
		$this->assertNotNull($object, $test_title.' Parsing of JSON result must not be null '.$result['content']);
		$resultcode = (is_array($object) && !empty($object['error']['code']) ? $object['error']['code'] : 0);
		$this->assertEquals($expected_error, $resultcode, $test_title.' '.$result['content']);

		return $object;
	}

	/**
	 * Return valid data to create a loan
	 *
	 * @return array<string,mixed>
	 */
	private function getLoanData()
	{
		global $db;

		$resql = $db->query("SELECT MIN(rowid) as rowid FROM ".MAIN_DB_PREFIX."bank_account WHERE entity = 1");
		$obj = $db->fetch_object($resql);
		$this->assertGreaterThan(0, (int) $obj->rowid, 'A bank account is needed');

		return array(
			'label' => 'Loan of RestAPILoanTest',
			'fk_bank' => (int) $obj->rowid,
			'capital' => 1200.50,
			'datestart' => dol_mktime(12, 0, 0, 1, 15, 2030),	// Noon, so it is the same day in the timezone of the API server
			'dateend' => dol_mktime(12, 0, 0, 12, 15, 2030),
			'nbterm' => 12,
			'rate' => 0,
			'account_capital' => '164',
			'account_insurance' => '6162',
			'account_interest' => '6611',
			'note_public' => 'Public note',
		);
	}

	/**
	 * Create, read, list, update, classify as paid and delete a loan
	 *
	 * @return void
	 */
	public function testRestLoanLifeCycle()
	{
		$data = $this->getLoanData();

		$id = (int) $this->callApi('loans', 'Create', 'POST', $data);
		$this->assertGreaterThan(0, $id, 'Create must return the id');
		$this->loanstodelete[$id] = $id;

		$loan = $this->callApi('loans/'.$id, 'Get');
		$this->assertEquals($data['label'], $loan['label']);
		$this->assertEquals($data['capital'], (float) $loan['capital']);
		$this->assertEquals($data['fk_bank'], (int) $loan['fk_bank']);
		$this->assertEquals('2030-01-15', dol_print_date($loan['datestart'], '%Y-%m-%d'));
		$this->assertEquals('2030-12-15', dol_print_date($loan['dateend'], '%Y-%m-%d'));
		$this->assertEquals(0, (float) $loan['rate']);
		$this->assertEquals(12, (int) $loan['frequency'], 'A loan is monthly by default');
		$this->assertEquals('164', $loan['account_capital']);
		$this->assertEquals('Public note', $loan['note_public']);
		$this->assertEquals(Loan::STATUS_UNPAID, (int) $loan['paid']);

		$list = $this->callApi('loans', 'List', 'GET', array('sqlfilters' => '(t.rowid:=:'.$id.')'));
		$this->assertCount(1, $list);
		$this->assertEquals($id, (int) $list[0]['id']);
		$count = $this->callApi('loans', 'Count', 'GET', array('sqlfilters' => '(t.rowid:=:'.$id.')', 'count' => 1));
		$this->assertEquals(1, (int) $count['count']);

		$this->assertSame(array(), $this->callApi('loans/'.$id.'/schedule', 'Schedule'));
		$this->assertSame(array(), $this->callApi('loans/'.$id.'/payments', 'Payments'));

		$loan = $this->callApi('loans/'.$id, 'Update', 'PUT', array('label' => 'New label', 'rate' => 2.5, 'note_private' => 'Private note'));
		$this->assertEquals('New label', $loan['label']);
		$this->assertEquals(2.5, (float) $loan['rate']);
		$this->assertEquals('Private note', $loan['note_private']);
		$this->assertEquals('Public note', $loan['note_public'], 'A field that is not sent must not change');
		$this->assertEquals($data['capital'], (float) $loan['capital'], 'A field that is not sent must not change');

		$this->callApi('loans/'.$id, 'Update of the status', 'PUT', array('paid' => 1), 400);
		$loan = $this->callApi('loans/'.$id.'/settopaid', 'Classify as paid', 'POST', array());
		$this->assertEquals(Loan::STATUS_PAID, (int) $loan['paid']);
		$this->callApi('loans/'.$id.'/settopaid', 'Classify as paid twice', 'POST', array(), 400);

		$result = $this->callApi('loans/'.$id, 'Delete', 'DELETE');
		unset($this->loanstodelete[$id]);
		$this->assertEquals(200, (int) $result['success']['code']);
		$this->callApi('loans/'.$id, 'Get a deleted loan', 'GET', null, 404);
	}

	/**
	 * Bad values must be refused with a code 400 and nothing must be created
	 *
	 * @return void
	 */
	public function testRestLoanBadValues()
	{
		$data = $this->getLoanData();
		$before = $this->callApi('loans', 'Count before', 'GET', array('count' => 1));

		foreach (array('label', 'capital', 'datestart', 'dateend', 'nbterm', 'rate') as $field) {
			$baddata = $data;
			unset($baddata[$field]);
			$this->callApi('loans', "Create without $field", 'POST', $baddata, 400);
		}

		$badvalues = array(
			'label' => ' ',
			'capital' => 0,
			'nbterm' => 'abc',
			'rate' => -1,
			'datestart' => '2030-01-15',
			'dateend' => $data['datestart'] - 86400,
			'frequency' => 5,
			'charge_type' => 9,
			'balloon_amount' => 5000,
			'insurance_amount' => 'abc',
			'fk_bank' => 99999999,
			'paid' => 1,
		);
		foreach ($badvalues as $field => $value) {
			$this->callApi('loans', "Create with bad $field", 'POST', array_merge($data, array($field => $value)), 400);
		}

		$after = $this->callApi('loans', 'Count after', 'GET', array('count' => 1));
		$this->assertEquals($before['count'], $after['count'], 'No loan must be created');
	}

	/**
	 * Each route needs its own permission
	 *
	 * @return void
	 */
	public function testRestLoanRights()
	{
		$data = $this->getLoanData();
		$id = (int) $this->callApi('loans', 'Create', 'POST', $data);
		$this->loanstodelete[$id] = $id;

		$norightkey = $this->createUserWithRights(array());
		$this->callApi('loans', 'List without right', 'GET', null, 403, $norightkey);
		foreach (array('', '/schedule', '/payments') as $route) {
			$this->callApi('loans/'.$id.$route, 'Get without right', 'GET', null, 403, $norightkey);
		}

		$readkey = $this->createUserWithRights(array('read'));
		$loan = $this->callApi('loans/'.$id, 'Get with right read', 'GET', null, 0, $readkey);
		$this->assertEquals($id, (int) $loan['id']);
		$this->callApi('loans', 'Create with right read', 'POST', $data, 403, $readkey);
		$this->callApi('loans/'.$id, 'Update with right read', 'PUT', array('label' => 'x'), 403, $readkey);
		$this->callApi('loans/'.$id.'/settopaid', 'Classify as paid with right read', 'POST', array(), 403, $readkey);
		$this->callApi('loans/'.$id, 'Delete with right read', 'DELETE', null, 403, $readkey);
	}

	/**
	 * Create an internal user. The user is deleted at end of the test.
	 *
	 * @param string[]	$perms		List of permissions of the module loan to add to the user
	 * @return string				API key of the user
	 */
	private function createUserWithRights($perms)
	{
		global $db, $user;

		$password = 'Ab1-'.bin2hex(random_bytes(8));

		$tmpuser = new User($db);
		$tmpuser->login = 'testrestloan'.mt_rand(0, 99999999);
		$tmpuser->lastname = $tmpuser->login;
		$tmpuser->entity = 1;

		// The API server reads the user with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$id = $tmpuser->create($user);
		$resultpassword = ($id > 0 ? $tmpuser->setPassword($user, $password) : '');
		$tmpuser->addrights(0, 'user', 'self');		// Needed by the login API to generate the API key
		foreach ($perms as $perm) {
			$tmpuser->addrights(0, 'loan', $perm);
		}
		$db->begin();

		$this->assertGreaterThan(0, $id, 'Creation of user failed: '.$tmpuser->error);
		$this->assertNotEmpty($resultpassword, 'Password of user not set: '.$tmpuser->error);
		$this->userstodelete[] = $id;

		$result = $this->callApi('login', 'Login', 'GET', array('login' => $tmpuser->login, 'password' => $password));

		return (string) $result['success']['token'];
	}
}
