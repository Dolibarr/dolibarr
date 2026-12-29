<?php
/* Copyright (C) 2026 William Mead <william@m34d.com>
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
 *      \file       test/phpunit/RestAPIHolidayTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

require_once __DIR__."/AbstractRestAPITest.php";
require_once __DIR__."/../../htdocs/holiday/class/holiday.class.php";

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class RestAPIHolidayTest extends AbstractRestAPITest
{
	/**
	 * @var int[]	Ids of the leave requests created by the test, to delete at end of the test
	 */
	private $holidaystodelete = array();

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
		self::assertTrue(isModEnabled('holiday'), 'module holiday must be enabled');
		parent::setUpBeforeClass();
	}

	/**
	 * Delete the users and leave requests created by the test. The API server does not see the transaction
	 * of the test class, so what is created for it is committed and is not removed by the final rollback.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $db, $user;

		$holidaystodelete = $this->holidaystodelete;
		$userstodelete = $this->userstodelete;
		$this->holidaystodelete = array();
		$this->userstodelete = array();
		$db->commit();
		foreach ($holidaystodelete as $id) {
			$holiday = new Holiday($db);
			$holiday->id = $id;
			$holiday->delete($user);
		}
		$db->begin();
		foreach ($userstodelete as $id) {
			$this->getUrl('users/'.$id, "Delete user $id at end of the test", 'DELETE');
		}

		parent::tearDown();
	}

	/**
	 * Call the API and check the error code
	 *
	 * @param string		$endpoint 	Endpoint - "holidays/id"
	 * @param string		$test_title	Text to be added to output
	 * @param 'GET'|'POST'|'PUT'|'DELETE'	$method		Call Method
	 * @param mixed			$data		Data that will be JSON encoded (POST/PUT) or sent as query params (GET/DELETE)
	 * @param int			$expected_error	Expected error code
	 * @param ?string		$api_key	API key to use instead of the one of the admin user
	 *
	 * @return mixed	Decodes JSON value returned by the service
	 */
	private function getUrl($endpoint, $test_title = "", $method = "GET", $data = null, $expected_error = 0, $api_key = null)
	{
		$params = '';
		$body = null;
		if ($method === 'POST' || $method === 'PUT') {
			$body = json_encode($data);
		} elseif (!empty($data)) {
			$params = '?'.http_build_query($data);
		}

		$addheaders = array(
			'Content-Type: application/json', 'Accept: application/json', "DOLAPIKEY: ".($api_key ?? $this->api_key)
		);

		$url = $this->api_url.'/'.$endpoint.$params;

		$httpmethod = ($method === 'PUT') ? 'PUTALREADYFORMATED' : $method;
		$result = getURLContent($url, $httpmethod, $body, 1, $addheaders, array('http', 'https'), 2);

		$this->assertEquals(0, $result['curl_error_no'], $test_title." Should not have a curl error");

		$object = json_decode($result['content'], true);

		$dbg_info = PHP_EOL.json_encode($result, JSON_PRETTY_PRINT);

		$this->assertNotNull($object, $test_title." - Parsing of JSON result must not be null ".$dbg_info);

		$result['content'] = $object;
		$dbg_info = PHP_EOL.json_encode($result, JSON_PRETTY_PRINT);

		$resultcode = (empty($object['error']['code']) ? 0 : $object['error']['code']);
		$this->assertEquals($expected_error, $resultcode, $test_title." Error code is ".$resultcode." so not ".$expected_error.$dbg_info);

		return $result;
	}

	/**
	 * Create an internal user. The user is deleted at end of the test.
	 *
	 * @param string							$test			Text to be added to output
	 * @param array<array{0:string,1:string}>	$rights			List of array(module, perms) to add to the user
	 * @param int								$fk_user		Id of the supervisor of the user, 0=no supervisor
	 * @return array{0:int,1:string}							Id and API key of the user
	 */
	private function createUserWithRights($test, $rights, $fk_user = 0)
	{
		global $db, $user;

		$password = 'Ab1-'.bin2hex(random_bytes(8));

		$tmpuser = new User($db);
		$tmpuser->login = 'testrestholiday'.mt_rand(0, 99999999);
		$tmpuser->lastname = $tmpuser->login;
		$tmpuser->entity = 1;
		$tmpuser->fk_user = $fk_user;

		// The API server reads the user with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$id = $tmpuser->create($user);
		$resultpassword = ($id > 0 ? $tmpuser->setPassword($user, $password) : '');
		$tmpuser->addrights(0, 'user', 'self');		// Needed by the login API to generate the API key
		foreach ($rights as $right) {
			$tmpuser->addrights(0, $right[0], $right[1]);
		}
		$db->begin();

		$this->assertGreaterThan(0, $id, "$test Creation of user failed: ".$tmpuser->error);
		$this->assertNotEmpty($resultpassword, "$test Password of user not set: ".$tmpuser->error);
		array_unshift($this->userstodelete, $id);

		$result = $this->getUrl('login', $test, 'GET', array("login" => $tmpuser->login, "password" => $password));

		return array($id, (string) $result['content']['success']['token']);
	}

	/**
	 * Create a draft leave request. It is deleted at end of the test.
	 *
	 * @param string	$test			Text to be added to output
	 * @param int		$fk_user		Id of the employee of the leave request
	 * @param int		$fk_validator	Id of the user who must approve the leave request
	 * @return int						Id of the leave request
	 */
	private function createHoliday($test, $fk_user, $fk_validator)
	{
		global $db, $user;

		$holiday = new Holiday($db);
		$holiday->fk_user = $fk_user;
		$holiday->fk_validator = $fk_validator;
		$holiday->fk_type = 1;
		$holiday->date_debut = dol_now();
		$holiday->date_fin = dol_now();
		$holiday->halfday = 0;
		$holiday->description = "Created by ".get_class($this);

		// The API server reads the leave request with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$id = $holiday->create($user);
		$db->begin();

		$this->assertGreaterThan(0, $id, "$test Creation of leave request failed: ".$holiday->error);
		array_unshift($this->holidaystodelete, $id);

		return $id;
	}

	/**
	 * A user can read a leave request if he can read all leave requests, or he is its approver (same rule as holiday/card.php)
	 *
	 * @return void
	 */
	public function testRestHolidayGetReadallOrApprover()
	{
		$test = "Get a leave request with readall or approve right";

		list($employeeid) =$this->createUserWithRights($test, array());
		list($approverid, $approverkey) = $this->createUserWithRights($test, array(array('holiday', 'approve')));
		list(, $readallkey) = $this->createUserWithRights($test, array(array('holiday', 'readall')));
		list(, $otherkey) = $this->createUserWithRights($test, array(array('holiday', 'read'), array('holiday', 'approve')));

		$id = $this->createHoliday($test, $employeeid, $approverid);

		$result = $this->getUrl('holidays/'.$id, "$test (readall)", 'GET', null, 0, $readallkey);
		$this->assertEquals($id, (int) $result['content']['id'], "$test (readall) Wrong leave request");

		$result = $this->getUrl('holidays/'.$id, "$test (approver)", 'GET', null, 0, $approverkey);
		$this->assertEquals($id, (int) $result['content']['id'], "$test (approver) Wrong leave request");

		// Neither the approver of the leave request nor a supervisor of its employee
		$this->getUrl('holidays/'.$id, "$test (other user)", 'GET', null, 403, $otherkey);
	}

	/**
	 * Return the id of an active leave type of the dictionary
	 *
	 * @return int		Id of the leave type
	 */
	private function getActiveHolidayTypeId()
	{
		global $db;

		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_holiday_types WHERE active = 1 ORDER BY rowid");
		$obj = ($resql ? $db->fetch_object($resql) : null);
		if (empty($obj)) {
			$this->markTestSkipped('No active leave type in the dictionary');
		}

		return (int) $obj->rowid;
	}

	/**
	 * Creating a leave request applies the same checks as holiday/card.php
	 *
	 * @return void
	 */
	public function testRestHolidayPostChecks()
	{
		$test = "Create a leave request";

		list($employeeid) = $this->createUserWithRights($test, array());
		list($approverid) = $this->createUserWithRights($test, array(array('holiday', 'approve')));
		list(, $writerkey) = $this->createUserWithRights($test, array(array('holiday', 'write'), array('holiday', 'writeall')));

		// Noon, so it is the same day in the timezone of the API server
		$saturday = dol_mktime(12, 0, 0, 1, 5, 2030);
		$sunday = dol_mktime(12, 0, 0, 1, 6, 2030);
		$monday = dol_mktime(12, 0, 0, 1, 7, 2030);
		$wednesday = dol_mktime(12, 0, 0, 1, 9, 2030);
		$friday = dol_mktime(12, 0, 0, 1, 11, 2030);
		$nextmonday = dol_mktime(12, 0, 0, 1, 14, 2030);

		$data = array(
			'fk_user' => $employeeid,
			'fk_type' => $this->getActiveHolidayTypeId(),
			'fk_validator' => $approverid,
			'date_debut' => $monday,
			'date_fin' => $friday,
			'halfday' => 0,
			'description' => "Created by ".get_class($this),
		);

		foreach (array('fk_type', 'fk_validator') as $field) {
			$baddata = $data;
			unset($baddata[$field]);
			$this->getUrl('holidays', "$test without $field", 'POST', $baddata, 400, $writerkey);
		}
		$this->getUrl('holidays', "$test with a ref", 'POST', array_merge($data, array('ref' => 'TESTREF')), 400, $writerkey);
		$this->getUrl('holidays', "$test with a bad halfday", 'POST', array_merge($data, array('halfday' => 3)), 400, $writerkey);
		$this->getUrl('holidays', "$test ending before its start", 'POST', array_merge($data, array('date_debut' => $friday, 'date_fin' => $monday)), 400, $writerkey);
		$this->getUrl('holidays', "$test with no working day", 'POST', array_merge($data, array('date_debut' => $saturday, 'date_fin' => $sunday)), 400, $writerkey);
		$this->getUrl('holidays', "$test with an approver who can't approve", 'POST', array_merge($data, array('fk_validator' => $employeeid)), 400, $writerkey);

		$result = $this->getUrl('holidays', $test, 'POST', $data, 0, $writerkey);
		$id = (int) $result['content'];
		$this->assertGreaterThan(0, $id, "$test Creation of leave request failed");
		array_unshift($this->holidaystodelete, $id);

		$this->getUrl('holidays', "$test overlapping another leave", 'POST', array_merge($data, array('date_debut' => $wednesday, 'date_fin' => $nextmonday)), 400, $writerkey);
	}

	/**
	 * Create an approved leave request. It is deleted at end of the test.
	 *
	 * @param string	$test			Text to be added to output
	 * @param int		$fk_user		Id of the employee of the leave request
	 * @param int		$fk_approver	Id of the user who must approve and who approved the leave request
	 * @param int		$date_debut		Start date of the leave request
	 * @param int		$date_fin		End date of the leave request
	 * @return int						Id of the leave request
	 */
	private function createApprovedHoliday($test, $fk_user, $fk_approver, $date_debut, $date_fin)
	{
		global $db, $user;

		$id = $this->createHoliday($test, $fk_user, $fk_approver);

		$holiday = new Holiday($db);
		$holiday->fetch($id);
		$holiday->date_debut = $date_debut;
		$holiday->date_fin = $date_fin;
		$holiday->status = Holiday::STATUS_APPROVED;
		$holiday->date_valid = dol_now();
		$holiday->fk_user_valid = $fk_approver;
		$holiday->date_approval = dol_now();
		$holiday->fk_user_approve = $fk_approver;

		// The API server reads the leave request with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$result = $holiday->update($user, 1);
		$db->begin();

		$this->assertGreaterThan(0, $result, "$test Approval of leave request failed: ".$holiday->error);

		return $id;
	}

	/**
	 * Create a canceled leave request. It is deleted at end of the test.
	 *
	 * @param string	$test			Text to be added to output
	 * @param int		$fk_user		Id of the employee of the leave request
	 * @param int		$fk_validator	Id of the user who must approve the leave request
	 * @return int						Id of the leave request
	 */
	private function createCanceledHoliday($test, $fk_user, $fk_validator)
	{
		global $db, $user;

		$id = $this->createHoliday($test, $fk_user, $fk_validator);

		// The API server reads the leave request with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$sql = "UPDATE ".MAIN_DB_PREFIX."holiday SET statut = ".((int) Holiday::STATUS_CANCELED);
		$sql .= ", date_cancel = '".$db->idate(dol_now())."', fk_user_cancel = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $id);
		$resql = $db->query($sql);
		$db->begin();

		$this->assertNotFalse($resql, "$test Cancel of leave request failed: ".$db->lasterror());

		return $id;
	}

	/**
	 * The approver of a leave request can cancel it without the write right (same rule as holiday/card.php)
	 *
	 * @return void
	 */
	public function testRestHolidayCancelWithoutWriteRight()
	{
		$test = "Cancel a leave request without the write right";

		list($employeeid, $employeekey) = $this->createUserWithRights($test, array(array('holiday', 'read')));
		list($approverid, $approverkey) = $this->createUserWithRights($test, array(array('holiday', 'approve')));

		// Noon, so it is the same day in the timezone of the API server
		$id = $this->createApprovedHoliday($test, $employeeid, $approverid, dol_mktime(12, 0, 0, 1, 7, 2030), dol_mktime(12, 0, 0, 1, 11, 2030));

		// The employee can read their leave request but can't cancel it
		$this->getUrl('holidays/'.$id.'/cancel', "$test (employee with read right)", 'POST', array('notrigger' => 0), 403, $employeekey);

		$result = $this->getUrl('holidays/'.$id.'/cancel', "$test (approver)", 'POST', array('notrigger' => 0), 0, $approverkey);
		$this->assertEquals(Holiday::STATUS_CANCELED, (int) $result['content']['status'], "$test (approver) Wrong status");
	}

	/**
	 * A leave request can be reopened only by a user allowed to edit the leave requests of its owner (same rule as confirm_draft in holiday/card.php)
	 *
	 * @return void
	 */
	public function testRestHolidayReopenHierarchy()
	{
		$test = "Reopen a canceled leave request";

		list($approverid) = $this->createUserWithRights($test, array(array('holiday', 'approve')));
		list($managerid, $managerkey) = $this->createUserWithRights($test, array(array('holiday', 'read'), array('holiday', 'write')));
		list($employeeid, $employeekey) = $this->createUserWithRights($test, array(array('holiday', 'read'), array('holiday', 'write')), $managerid);
		list(, $otherkey) = $this->createUserWithRights($test, array(array('holiday', 'readall'), array('holiday', 'write')));

		$id = $this->createCanceledHoliday($test, $employeeid, $approverid);

		// Can read all leave requests and write, but is not a supervisor of the employee
		$this->getUrl('holidays/'.$id.'/reopen', "$test (user not in hierarchy)", 'POST', array("notrigger" => 0), 403, $otherkey);

		$result = $this->getUrl('holidays/'.$id.'/reopen', "$test (owner)", 'POST', array("notrigger" => 0), 0, $employeekey);
		$this->assertEquals($id, (int) $result['content']['id'], "$test (owner) Wrong leave request");

		$id = $this->createCanceledHoliday($test, $employeeid, $approverid);

		$result = $this->getUrl('holidays/'.$id.'/reopen', "$test (supervisor)", 'POST', array("notrigger" => 0), 0, $managerkey);
		$this->assertEquals($id, (int) $result['content']['id'], "$test (supervisor) Wrong leave request");
	}

	/**
	 * An approved leave that is already over can be canceled only by an approver (same rule as holiday/card.php)
	 *
	 * @return void
	 */
	public function testRestHolidayCancelPastApprovedLeave()
	{
		$test = "Cancel an approved leave request that is over";

		list($employeeid, $employeekey) = $this->createUserWithRights($test, array(array('holiday', 'write')));
		list($approverid, $approverkey) = $this->createUserWithRights($test, array(array('holiday', 'write')));

		// Noon, so it is the same day in the timezone of the API server
		$pastid = $this->createApprovedHoliday($test, $employeeid, $approverid, dol_mktime(12, 0, 0, 1, 6, 2020), dol_mktime(12, 0, 0, 1, 10, 2020));
		$futureid = $this->createApprovedHoliday($test, $employeeid, $approverid, dol_mktime(12, 0, 0, 1, 7, 2030), dol_mktime(12, 0, 0, 1, 11, 2030));

		$this->getUrl('holidays/'.$pastid.'/cancel', "$test (employee)", 'POST', array('notrigger' => 0), 403, $employeekey);

		$result = $this->getUrl('holidays/'.$futureid.'/cancel', "Cancel an approved leave request not over (employee)", 'POST', array('notrigger' => 0), 0, $employeekey);
		$this->assertEquals(Holiday::STATUS_CANCELED, (int) $result['content']['status'], "Cancel an approved leave request not over (employee) Wrong status");

		// The user who approved the leave request
		$result = $this->getUrl('holidays/'.$pastid.'/cancel', "$test (approver)", 'POST', array('notrigger' => 0), 0, $approverkey);
		$this->assertEquals(Holiday::STATUS_CANCELED, (int) $result['content']['status'], "$test (approver) Wrong status");
	}

	/**
	 * Canceling an approved leave request credits its working days back to the balance of the employee
	 *
	 * @return void
	 */
	public function testRestHolidayCancelCreditsBalance()
	{
		global $db;

		$test = "Cancel an approved leave request";

		list($employeeid, $employeekey) = $this->createUserWithRights($test, array(array('holiday', 'write')));
		list($approverid) = $this->createUserWithRights($test, array(array('holiday', 'approve')));

		// From Monday to Friday, at noon so it is the same day in the timezone of the API server
		$id = $this->createApprovedHoliday($test, $employeeid, $approverid, dol_mktime(12, 0, 0, 3, 11, 2030), dol_mktime(12, 0, 0, 3, 15, 2030));

		$holiday = new Holiday($db);
		$holiday->fetch($id);
		$balancebefore = (float) $holiday->getCPforUser($employeeid, $holiday->fk_type);

		$result = $this->getUrl('holidays/'.$id.'/cancel', $test, 'POST', array('notrigger' => 0), 0, $employeekey);
		$this->assertEquals(Holiday::STATUS_CANCELED, (int) $result['content']['status'], "$test Wrong status");

		// The balance was updated by the API server, so it is read out of the transaction of the test class
		$db->commit();
		$balanceafter = (float) $holiday->getCPforUser($employeeid, $holiday->fk_type);
		$db->begin();

		$this->assertEquals($balancebefore + 5, $balanceafter, "$test The 5 days of the leave must be credited back");
	}

	/**
	 * The reason of a refusal is required and is stored without HTML (same rule as confirm_refuse in holiday/card.php)
	 *
	 * @return void
	 */
	public function testRestHolidayRefuseReason()
	{
		global $db, $user;

		$test = "Refuse a leave request";

		list($employeeid) = $this->createUserWithRights($test, array());
		list($approverid, $approverkey) = $this->createUserWithRights($test, array(array('holiday', 'approve')));

		$id = $this->createHoliday($test, $employeeid, $approverid);

		$holiday = new Holiday($db);
		$holiday->fetch($id);
		$holiday->status = Holiday::STATUS_VALIDATED;
		$holiday->date_valid = dol_now();
		$holiday->fk_user_valid = $approverid;

		// The API server reads the leave request with its own connection, so it must be committed out of the transaction of the test class
		$db->commit();
		$result = $holiday->update($user, 1);
		$db->begin();

		$this->assertGreaterThan(0, $result, "$test Validation of leave request failed: ".$holiday->error);

		// Empty reason, or reason that is empty once HTML is removed
		$this->getUrl('holidays/'.$id.'/refuse', "$test (empty reason)", 'POST', array('detail_refuse' => '', 'notrigger' => 0), 400, $approverkey);
		$this->getUrl('holidays/'.$id.'/refuse', "$test (HTML only reason)", 'POST', array('detail_refuse' => '<img src=x onerror=alert(1)>', 'notrigger' => 0), 400, $approverkey);

		$result = $this->getUrl('holidays/'.$id.'/refuse', "$test (HTML in reason)", 'POST', array('detail_refuse' => 'Not <b>enough</b> staff<script>alert(1)</script>', 'notrigger' => 0), 0, $approverkey);
		$this->assertEquals(Holiday::STATUS_REFUSED, (int) $result['content']['status'], "$test (HTML in reason) Wrong status");

		// The leave request was updated by the API server, so it is read out of the transaction of the test class
		$db->commit();
		$holiday = new Holiday($db);
		$holiday->fetch($id);
		$db->begin();

		$this->assertEquals('Not enough staffalert(1)', $holiday->detail_refuse, "$test (HTML in reason) HTML must be removed from the stored reason");
	}

	/**
	 * Only a draft, canceled or refused leave request can be deleted, and a deleted leave request is gone
	 *
	 * @return void
	 */
	public function testRestHolidayDelete()
	{
		$test = "Delete a leave request";

		list($employeeid) = $this->createUserWithRights($test, array());
		list($approverid) = $this->createUserWithRights($test, array(array('holiday', 'approve')));
		list(, $deleterkey) = $this->createUserWithRights($test, array(array('holiday', 'readall'), array('holiday', 'delete')));

		// Noon, so it is the same day in the timezone of the API server
		$approvedid = $this->createApprovedHoliday($test, $employeeid, $approverid, dol_mktime(12, 0, 0, 1, 7, 2030), dol_mktime(12, 0, 0, 1, 11, 2030));
		$this->getUrl('holidays/'.$approvedid, "$test (approved)", 'DELETE', null, 400, $deleterkey);
		$this->getUrl('holidays/'.$approvedid, "$test (approved) still exists", 'GET', null, 0, $deleterkey);

		$id = $this->createHoliday($test, $employeeid, $approverid);
		$result = $this->getUrl('holidays/'.$id, "$test (draft)", 'DELETE', null, 0, $deleterkey);
		$this->assertEquals(200, (int) $result['content']['success']['code'], "$test (draft) Wrong result");
		$this->getUrl('holidays/'.$id, "$test (draft) is gone", 'GET', null, 404, $deleterkey);
	}
}
