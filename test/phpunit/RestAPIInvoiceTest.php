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
 *      \file       test/phpunit/RestAPIInvoiceTest.php
 *      \ingroup    test
 *      \brief      PHPUnit tests of the customer invoices REST API
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

require_once __DIR__."/AbstractRestAPITest.php";

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class RestAPIInvoiceTest extends AbstractRestAPITest
{
	/**
	 * @var string[] List of API paths to call with DELETE at end of the test
	 */
	private $objectstodelete = array();

	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('invoice'), 'module invoice must be enabled');
		parent::setUpBeforeClass();
	}

	/**
	 * End phpunit tests
	 *
	 * @return	void
	 */
	protected function tearDown(): void
	{
		$objectstodelete = $this->objectstodelete;
		$this->objectstodelete = array();
		foreach ($objectstodelete as $path) {
			$this->getUrl($path, "Delete $path at end of the test", 'DELETE');
		}

		parent::tearDown();
	}

	/**
	 * Call the API and check the error code
	 *
	 * @param string		$endpoint 	Endpoint - "invoices/id"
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
	 * Create a third party
	 *
	 * @param string	$test	Text to be added to output
	 *
	 * @return int		Id of the third party
	 */
	private function createThirdparty($test)
	{
		$result = $this->getUrl('thirdparties', "$test (create third party)", 'POST', array("name" => "RestAPIInvoiceTest".mt_rand()));
		$socid = (int) $result['content'];
		$this->assertGreaterThan(0, $socid, "$test Id of third party is not > 0");

		return $socid;
	}

	/**
	 * Create a draft customer invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$socid		Id of the customer
	 *
	 * @return int		Id of the invoice
	 */
	private function createInvoice($test, $socid)
	{
		$result = $this->getUrl('invoices', "$test (create invoice)", 'POST', array("socid" => $socid, "type" => 0));
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		return $invoice_id;
	}

	/**
	 * Create a contact of a third party
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$socid		Id of the third party
	 *
	 * @return int		Id of the contact
	 */
	private function createContact($test, $socid)
	{
		$result = $this->getUrl('contacts', "$test (create contact)", 'POST', array("lastname" => "RestAPIInvoiceTest".mt_rand(), "socid" => $socid));
		$contact_id = (int) $result['content'];
		$this->assertGreaterThan(0, $contact_id, "$test Id of contact is not > 0");

		return $contact_id;
	}

	/**
	 * Get the contacts linked to an invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 *
	 * @return string[]	List of "source/code/id" of the contacts
	 */
	private function getContacts($test, $invoice_id)
	{
		$result = $this->getUrl('invoices/'.$invoice_id.'/contacts', "$test (get contacts)", 'GET');

		$contacts = array();
		foreach ($result['content'] as $contact) {
			$contacts[] = $contact['source'].'/'.$contact['code'].'/'.$contact['id'];
		}
		sort($contacts);

		return $contacts;
	}

	/**
	 * Create an internal user that has only the given permissions. It is deleted at end of the test.
	 *
	 * @param string							$test	Text to be added to output
	 * @param array<array{0:string,1:string}>	$rights	List of array(module, perms) to add to the user
	 * @return array{0:int,1:string}					Id and API key of the user
	 */
	private function createRestrictedUser($test, $rights)
	{
		global $db, $user;

		$password = 'Ab1-'.bin2hex(random_bytes(8));

		$tmpuser = new User($db);
		$tmpuser->login = 'testrestinvoice'.mt_rand(0, 99999999);
		$tmpuser->lastname = $tmpuser->login;
		$tmpuser->entity = 1;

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
		array_unshift($this->objectstodelete, 'users/'.$id);

		$result = $this->getUrl('login', $test, 'GET', array("login" => $tmpuser->login, "password" => $password));

		return array($id, $result['content']['success']['token']);
	}

	/**
	 * Getting the discount of an invoice with id 0 returns a 400 error, not a 500
	 *
	 * @return void
	 */
	public function testRestInvoiceGetDiscountWithIdZeroIsRefused()
	{
		$test = "Get discount of invoice 0";

		$this->getUrl('invoices/0/discount', $test, 'GET', null, 400);
	}

	/**
	 * External and internal contacts are removed, and a contact that is not linked to the invoice is not found
	 *
	 * @return void
	 */
	public function testRestInvoiceDeleteContact()
	{
		global $user;

		$test = "Delete contacts of an invoice";

		$socid = $this->createThirdparty($test);
		$invoice_id = $this->createInvoice($test, $socid);
		$contact_id = $this->createContact($test, $socid);
		$user_id = (int) $user->id;

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/BILLING', "$test (add external contact)", 'POST', array("source" => "external"));
		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$user_id.'/SALESREPFOLL', "$test (add internal contact)", 'POST', array("source" => "internal"));
		$this->assertEquals(
			array('external/BILLING/'.$contact_id, 'internal/SALESREPFOLL/'.$user_id),
			$this->getContacts($test, $invoice_id),
			"$test Contacts must be linked to the invoice"
		);

		$this->getUrl('invoices/999999999/contact/'.$contact_id.'/BILLING', "$test (invoice not found)", 'DELETE', null, 404);
		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/SHIPPING', "$test (contact not linked with this type)", 'DELETE', null, 404);
		$this->getUrl('invoices/'.$invoice_id.'/contact/999999999/BILLING', "$test (contact not linked)", 'DELETE', null, 404);
		$this->assertCount(2, $this->getContacts($test, $invoice_id), "$test No contact must be removed");

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/BILLING', "$test (delete external contact)", 'DELETE');
		$this->assertEquals(array('internal/SALESREPFOLL/'.$user_id), $this->getContacts($test, $invoice_id), "$test External contact must be removed");

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$user_id.'/SALESREPFOLL', "$test (delete internal contact)", 'DELETE');
		$this->assertEquals(array(), $this->getContacts($test, $invoice_id), "$test Internal contact must be removed");

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/BILLING', "$test (contact already removed)", 'DELETE', null, 404);
	}

	/**
	 * A sales representative that can't see all third parties can remove a contact of an invoice of his customer only
	 *
	 * @return void
	 */
	public function testRestInvoiceDeleteContactSalesRepresentative()
	{
		$test = "Delete a contact of an invoice as a sales representative";

		$socid = $this->createThirdparty($test);
		$othersocid = $this->createThirdparty($test);
		$invoice_id = $this->createInvoice($test, $socid);
		$other_invoice_id = $this->createInvoice($test, $othersocid);
		$contact_id = $this->createContact($test, $socid);
		$other_contact_id = $this->createContact($test, $othersocid);

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/BILLING', "$test (add contact)", 'POST', array("source" => "external"));
		$this->getUrl('invoices/'.$other_invoice_id.'/contact/'.$other_contact_id.'/BILLING', "$test (add contact of other invoice)", 'POST', array("source" => "external"));

		// No permission societe->client->voir, so the user has access to the invoices of his customers only
		list($user_id, $api_key) = $this->createRestrictedUser($test, array(array('facture', 'lire'), array('facture', 'creer'), array('societe', 'lire')));
		$this->getUrl('thirdparties/'.$socid.'/representative/'.$user_id, "$test (add sales representative)", 'POST', array());
		array_unshift($this->objectstodelete, 'thirdparties/'.$socid.'/representative/'.$user_id);

		$this->getUrl('invoices/'.$other_invoice_id.'/contact/'.$other_contact_id.'/BILLING', "$test (invoice of another customer)", 'DELETE', null, 403, $api_key);
		$this->assertCount(1, $this->getContacts($test, $other_invoice_id), "$test Contact of the other invoice must not be removed");

		$this->getUrl('invoices/'.$invoice_id.'/contact/'.$contact_id.'/BILLING', "$test (invoice of his customer)", 'DELETE', null, 0, $api_key);
		$this->assertEquals(array(), $this->getContacts($test, $invoice_id), "$test Contact must be removed");
	}

	/**
	 * Add a line to a customer invoice and optionally validate it
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 * @param bool		$validate	Validate the invoice after adding the line
	 *
	 * @return void
	 */
	private function addLineAndValidate($test, $invoice_id, $validate = true)
	{
		$data = array("desc" => "RestAPIInvoiceTest line", "subprice" => 100, "qty" => 1, "tva_tx" => 0, "product_type" => 0);
		$this->getUrl('invoices/'.$invoice_id.'/lines', "$test (add line)", 'POST', $data);
		if ($validate) {
			$this->getUrl('invoices/'.$invoice_id.'/validate', "$test (validate)", 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		}
	}

	/**
	 * Reopening a draft invoice must be refused, it must not be validated without its definitive ref
	 *
	 * @return void
	 */
	public function testRestInvoiceSetToUnpaidDraftIsRefused()
	{
		$test = "Reopen a draft invoice";

		$invoice_id = $this->createInvoice($test, $this->createThirdparty($test));
		$this->addLineAndValidate($test, $invoice_id, false);

		$this->getUrl('invoices/'.$invoice_id.'/settounpaid', $test, 'POST', array(), 400);

		$result = $this->getUrl('invoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(0, $result['content']['status'] ?? null, "$test Invoice must still be a draft");
	}

	/**
	 * Reopening a paid invoice validates it again and sets it unpaid
	 *
	 * @return void
	 */
	public function testRestInvoiceSetToUnpaidPaidInvoice()
	{
		$test = "Reopen a paid invoice";

		$invoice_id = $this->createInvoice($test, $this->createThirdparty($test));
		$this->addLineAndValidate($test, $invoice_id);

		$this->getUrl('invoices/'.$invoice_id.'/settopaid', "$test (set to paid)", 'POST', array("close_code" => "discount_vat"));

		$result = $this->getUrl('invoices/'.$invoice_id.'/settounpaid', $test, 'POST', array());
		$this->assertEquals(1, $result['content']['status'] ?? null, "$test Invoice must be validated again");
		$this->assertEmpty($result['content']['paye'] ?? null, "$test Invoice must be unpaid");
	}
}
