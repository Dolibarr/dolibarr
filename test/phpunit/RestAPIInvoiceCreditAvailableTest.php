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
 *      \file       test/phpunit/RestAPIInvoiceCreditAvailableTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the conversion of a customer invoice into credit with the REST API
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
class RestAPIInvoiceCreditAvailableTest extends AbstractRestAPITest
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
			"desc" => "RestAPIInvoiceCreditAvailableTest line",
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
			"label" => "RestAPIInvoiceCreditAvailableTest ".$ref,
			"type" => 1,
			"currency_code" => getDolCurrency(),
			"country_id" => 1,
		);
		$result = $this->getUrl('bankaccounts', "$test (create bank account)", 'POST', $data);
		$this->assertGreaterThan(0, (int) $result['content'], "$test Id of bank account is not > 0");

		return (int) $result['content'];
	}

	/**
	 * Get the data to post a payment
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
	 * Pay or refund an amount on an invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 * @param float		$amount		Amount to pay, or to refund for a credit note
	 * @param string	$close		'yes' to close the invoice when it is paid
	 *
	 * @return void
	 */
	private function pay($test, $invoice_id, $amount, $close = 'yes')
	{
		$data = $this->getPaymentData($this->getBankAccountId($test));
		$data["closepaidinvoices"] = $close;
		$data["accepthigherpayment"] = true;
		$data["arrayofamounts"] = array((string) $invoice_id => array("amount" => (string) $amount, "multicurrency_amount" => ""));
		$this->getUrl('invoices/paymentsdistributed', "$test (payment)", 'POST', $data);
	}

	/**
	 * Get an invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 *
	 * @return array<string,mixed>	Invoice
	 */
	private function getInvoice($test, $invoice_id)
	{
		$result = $this->getUrl('invoices/'.$invoice_id, "$test (get invoice)", 'GET');

		return $result['content'];
	}

	/**
	 * A validated credit note is converted once, and is then closed
	 *
	 * @return void
	 */
	public function testRestInvoiceMarkCreditNoteAsCreditAvailable()
	{
		$test = "Convert a credit note into credit";

		$source_id = $this->createInvoice($test);
		$draft_id = $this->createInvoice($test, false, 2, $source_id);
		$creditnote_id = $this->createInvoice($test, true, 2, $source_id);

		$this->getUrl('invoices/'.$draft_id.'/markAsCreditAvailable', "$test (draft)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$draft_id.'/discount', "$test (no credit for the draft)", 'GET', null, 404);

		$this->getUrl('invoices/'.$creditnote_id.'/markAsCreditAvailable', $test, 'POST', array());

		$result = $this->getUrl('invoices/'.$creditnote_id.'/discount', "$test (get credit)", 'GET');
		$this->assertEquals(100, (float) $result['content']['amount_ttc'], "$test Amount of credit");
		$this->assertEquals(1, (int) $this->getInvoice($test, $creditnote_id)['paye'], "$test Credit note must be closed");

		$this->getUrl('invoices/'.$creditnote_id.'/markAsCreditAvailable', "$test (again)", 'POST', array(), 409);
	}

	/**
	 * A credit note partially refunded can't be converted
	 *
	 * @return void
	 */
	public function testRestInvoiceMarkPartiallyRefundedCreditNoteAsCreditAvailableIsRefused()
	{
		if (getDolGlobalString('INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED')) {
			$this->markTestSkipped('INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED allows to convert a credit note partially refunded');
		}

		$test = "Convert a credit note partially refunded into credit";

		$source_id = $this->createInvoice($test);
		$creditnote_id = $this->createInvoice($test, true, 2, $source_id);
		$this->pay($test, $creditnote_id, 30);

		$this->getUrl('invoices/'.$creditnote_id.'/markAsCreditAvailable', $test, 'POST', array(), 400);
		$this->getUrl('invoices/'.$creditnote_id.'/discount', "$test (no credit)", 'GET', null, 404);
	}

	/**
	 * Only the excess received on a standard invoice is converted
	 *
	 * @return void
	 */
	public function testRestInvoiceMarkExcessReceivedAsCreditAvailable()
	{
		$test = "Convert the excess received on an invoice into credit";

		$invoice_id = $this->createInvoice($test);

		// Without excess received, nothing can be converted and the invoice must stay unpaid
		$this->getUrl('invoices/'.$invoice_id.'/markAsCreditAvailable', "$test (unpaid)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$invoice_id.'/discount', "$test (no credit)", 'GET', null, 404);
		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(0, (int) $invoice['paye'], "$test Invoice must stay unpaid");
		$this->assertEquals(100, (float) $invoice['remaintopay'], "$test Remain to pay must be unchanged");

		$this->pay($test, $invoice_id, 130, 'no');

		$this->getUrl('invoices/'.$invoice_id.'/markAsCreditAvailable', $test, 'POST', array());

		$result = $this->getUrl('invoices/'.$invoice_id.'/discount', "$test (get credit)", 'GET');
		$this->assertEquals(30, (float) $result['content']['amount_ttc'], "$test Amount of credit must be the excess received");
		$this->assertEquals(1, (int) $this->getInvoice($test, $invoice_id)['paye'], "$test Invoice must be closed");
	}

	/**
	 * A down payment is converted only once paid
	 *
	 * @return void
	 */
	public function testRestInvoiceMarkDepositAsCreditAvailable()
	{
		if (getDolGlobalInt('DEPOSIT_CAN_BE_CONVERTED_AS_AVAILABLE_CREDIT_EVEN_IF_NOT_YET_PAID')) {
			$this->markTestSkipped('DEPOSIT_CAN_BE_CONVERTED_AS_AVAILABLE_CREDIT_EVEN_IF_NOT_YET_PAID allows to convert a down payment not paid');
		}

		$test = "Convert a down payment into credit";

		$deposit_id = $this->createInvoice($test, true, 3);

		$this->getUrl('invoices/'.$deposit_id.'/markAsCreditAvailable', "$test (unpaid)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$deposit_id.'/discount', "$test (no credit)", 'GET', null, 404);

		// Once paid, the down payment can be converted, and is then closed.
		// It is paid without closing it, because closing a paid down payment already converts it.
		$this->pay($test, $deposit_id, 100, 'no');

		$this->getUrl('invoices/'.$deposit_id.'/markAsCreditAvailable', $test, 'POST', array());

		$result = $this->getUrl('invoices/'.$deposit_id.'/discount', "$test (get credit)", 'GET');
		$this->assertEquals(100, (float) $result['content']['amount_ttc'], "$test Amount of credit");
		$this->assertEquals(1, (int) $this->getInvoice($test, $deposit_id)['paye'], "$test Down payment must be closed");

		$this->getUrl('invoices/'.$deposit_id.'/markAsCreditAvailable', "$test (again)", 'POST', array(), 409);
	}
}
