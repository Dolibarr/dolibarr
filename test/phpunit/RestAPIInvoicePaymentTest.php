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
 *      \file       test/phpunit/RestAPIInvoicePaymentTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the payment of a customer invoice with the REST API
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
class RestAPIInvoicePaymentTest extends AbstractRestAPITest
{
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
	 * Call the API and check the error code
	 *
	 * @param string		$endpoint 	Endpoint - "invoices/id"
	 * @param string		$test_title	Text to be added to output
	 * @param 'GET'|'POST'|'PUT'|'DELETE'	$method		Call Method
	 * @param mixed			$data		Data that will be JSON encoded (POST/PUT) or sent as query params (GET/DELETE)
	 * @param int			$expected_error	Expected error code
	 *
	 * @return mixed	Decodes JSON value returned by the service
	 */
	private function getUrl($endpoint, $test_title = "", $method = "GET", $data = null, $expected_error = 0)
	{
		$params = '';
		$body = null;
		if ($method === 'POST' || $method === 'PUT') {
			$body = json_encode($data);
		} elseif (!empty($data)) {
			$params = '?'.http_build_query($data);
		}

		$addheaders = array(
			'Content-Type: application/json', 'Accept: application/json', "DOLAPIKEY: {$this->api_key}"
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
	 * Create a customer invoice with one line of 100 without VAT
	 *
	 * @param string	$test		Text to be added to output
	 * @param bool		$validate	True to validate the invoice
	 * @param int		$type		Type of invoice
	 * @param int		$source_id	Id of the source invoice of a credit note
	 *
	 * @return int		Id of the invoice
	 */
	private function createInvoice($test, $validate = true, $type = 0, $source_id = 0)
	{
		$data = array("socid" => 1, "type" => $type);
		if ($source_id > 0) {
			$data["fk_facture_source"] = $source_id;
		}
		$result = $this->getUrl('invoices', "$test (create)", 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		$data = array(
			"desc" => "RestAPIInvoicePaymentTest line",
			"subprice" => 100,
			"qty" => 1,
			"tva_tx" => 0,
			"localtax1_tx" => 0,
			"localtax2_tx" => 0,
			"product_type" => 0,
		);
		$this->getUrl('invoices/'.$invoice_id.'/lines', "$test (add line)", 'POST', $data);

		if ($validate) {
			$this->getUrl('invoices/'.$invoice_id.'/validate', "$test (validate)", 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		}

		return $invoice_id;
	}

	/**
	 * Get the id of a bank account to record payments into
	 *
	 * @param string	$test	Text to be added to output
	 *
	 * @return int		Id of the bank account, or 1 when the bank module is disabled (the account is then not used)
	 */
	private function getBankAccountId($test)
	{
		if (!isModEnabled('bank')) {
			return 1;
		}
		$ref = "TI".mt_rand(0, 99999999);	// ref is 12 chars max, ref and label must be unique
		$data = array(
			"ref" => $ref,
			"label" => "RestAPIInvoicePaymentTest ".$ref,
			"type" => 1,
			"currency_code" => getDolCurrency(),
			"country_id" => 1,
		);
		$result = $this->getUrl('bankaccounts', "$test (create bank account)", 'POST', $data);
		$this->assertGreaterThan(0, (int) $result['content'], "$test Id of bank account is not > 0");

		return (int) $result['content'];
	}

	/**
	 * Get the data to post a payment of the remain to pay
	 *
	 * @param int		$account_id	Id of the bank account
	 * @param string	$code		Code of the payment mode
	 *
	 * @return array<string,mixed>	Data of the payment
	 */
	private function getPaymentData($account_id, $code = 'VIR')
	{
		global $db;

		return array(
			"datepaye" => dol_print_date(dol_now(), '%Y-%m-%d'),
			"paymentid" => (int) dol_getIdFromCode($db, $code, 'c_paiement', 'code', 'id', 1),
			"closepaidinvoices" => "yes",
			"accountid" => $account_id,
		);
	}

	/**
	 * Get the sum of the payments of an invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 *
	 * @return float	Sum of the payments
	 */
	private function getSumOfPayments($test, $invoice_id)
	{
		$result = $this->getUrl('invoices/'.$invoice_id.'/payments', "$test (get payments)", 'GET');
		$this->assertIsArray($result['content'], "$test Payments must be an array");

		$sum = 0;
		foreach ($result['content'] as $payment) {
			$sum += (float) $payment['amount'];
		}

		return (float) price2num($sum, 'MT');
	}

	/**
	 * A draft invoice can't be paid
	 *
	 * @return void
	 */
	public function testRestInvoiceAddPaymentOnDraftIsRefused()
	{
		$test = "Pay a draft invoice";

		$invoice_id = $this->createInvoice($test, false);
		$account_id = $this->getBankAccountId($test);

		$this->getUrl('invoices/'.$invoice_id.'/payments', $test, 'POST', $this->getPaymentData($account_id), 400);

		$this->assertEquals(0, $this->getSumOfPayments($test, $invoice_id), "$test No payment must be recorded");
	}

	/**
	 * The payment is the remain to pay, and a paid invoice can't be paid again
	 *
	 * @return void
	 */
	public function testRestInvoiceAddPaymentPaysTheRemainToPay()
	{
		$test = "Pay the remain to pay of an invoice";

		$invoice_id = $this->createInvoice($test);
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id);
		$data["arrayofamounts"] = array((string) $invoice_id => array("amount" => "30", "multicurrency_amount" => ""));
		$this->getUrl('invoices/paymentsdistributed', "$test (partial payment)", 'POST', $data);

		$this->getUrl('invoices/'.$invoice_id.'/payments', $test, 'POST', $this->getPaymentData($account_id));

		$this->assertEquals(100, $this->getSumOfPayments($test, $invoice_id), "$test Sum of payments must be the total of the invoice");

		$result = $this->getUrl('invoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(0, (float) $result['content']['remaintopay'], "$test Remain to pay");
		$this->assertEquals(1, (int) $result['content']['paye'], "$test Invoice must be paid");

		$this->getUrl('invoices/'.$invoice_id.'/payments', "$test (paid again)", 'POST', $this->getPaymentData($account_id), 400);
		$this->assertEquals(100, $this->getSumOfPayments($test, $invoice_id), "$test No other payment must be recorded");
	}

	/**
	 * The refund of a credit note already partly refunded is the remain to refund
	 *
	 * @return void
	 */
	public function testRestInvoiceAddPaymentRefundsTheRemainOfACreditNote()
	{
		$test = "Refund the remain of a credit note";

		$source_id = $this->createInvoice($test);
		$creditnote_id = $this->createInvoice($test, true, 2, $source_id);
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id);
		$data["arrayofamounts"] = array((string) $creditnote_id => array("amount" => "30", "multicurrency_amount" => ""));
		$this->getUrl('invoices/paymentsdistributed', "$test (partial refund)", 'POST', $data);
		$this->assertEquals(-30, $this->getSumOfPayments($test, $creditnote_id), "$test Sum of refunds after the partial refund");

		$this->getUrl('invoices/'.$creditnote_id.'/payments', $test, 'POST', $this->getPaymentData($account_id));

		$this->assertEquals(-100, $this->getSumOfPayments($test, $creditnote_id), "$test Sum of refunds must be the total of the credit note");

		$result = $this->getUrl('invoices/'.$creditnote_id, $test, 'GET');
		$this->assertEquals(0, (float) $result['content']['remaintopay'], "$test Remain to refund");
	}

	/**
	 * A payment by check without issuer is refused before anything is recorded
	 *
	 * @return void
	 */
	public function testRestInvoiceAddPaymentByCheckWithoutIssuerIsRefused()
	{
		if (!isModEnabled('bank')) {
			$this->markTestSkipped('The issuer of a check is only required with the bank module');
		}

		$test = "Pay by check without issuer";

		$invoice_id = $this->createInvoice($test);
		$account_id = $this->getBankAccountId($test);

		$this->getUrl('invoices/'.$invoice_id.'/payments', $test, 'POST', $this->getPaymentData($account_id, 'CHQ'), 400);

		$this->assertEquals(0, $this->getSumOfPayments($test, $invoice_id), "$test No payment must be recorded");
		$result = $this->getUrl('invoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(100, (float) $result['content']['remaintopay'], "$test Remain to pay must be unchanged");
	}
}
