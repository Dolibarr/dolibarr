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
 *      \file       test/phpunit/RestAPIInvoicePaymentDistributedTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the payment of several customer invoices with the REST API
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
class RestAPIInvoicePaymentDistributedTest extends AbstractRestAPITest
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
	 * Create a third party
	 *
	 * @param string	$test	Text to be added to output
	 *
	 * @return int		Id of the third party
	 */
	private function createThirdparty($test)
	{
		$result = $this->getUrl('thirdparties', "$test (create third party)", 'POST', array("name" => "RestAPIInvoicePaymentDistributedTest".mt_rand()));
		$socid = (int) $result['content'];
		$this->assertGreaterThan(0, $socid, "$test Id of third party is not > 0");

		return $socid;
	}

	/**
	 * Create a customer invoice with one line of 100 without VAT
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$socid		Id of the customer
	 * @param bool		$validate	True to validate the invoice
	 * @param int		$type		Type of invoice
	 * @param int		$source_id	Id of the source invoice of a credit note
	 *
	 * @return int		Id of the invoice
	 */
	private function createInvoice($test, $socid = 1, $validate = true, $type = 0, $source_id = 0)
	{
		$data = array("socid" => $socid, "type" => $type);
		if ($source_id > 0) {
			$data["fk_facture_source"] = $source_id;
		}
		$result = $this->getUrl('invoices', "$test (create)", 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		$data = array(
			"desc" => "RestAPIInvoicePaymentDistributedTest line",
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
	 * Get the id of a new bank account to record payments into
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
		$ref = "TD".mt_rand(0, 99999999);	// ref is 12 chars max, ref and label must be unique
		$data = array(
			"ref" => $ref,
			"label" => "RestAPIInvoicePaymentDistributedTest ".$ref,
			"type" => 1,
			"currency_code" => getDolCurrency(),
			"country_id" => 1,
		);
		$result = $this->getUrl('bankaccounts', "$test (create bank account)", 'POST', $data);
		$this->assertGreaterThan(0, (int) $result['content'], "$test Id of bank account is not > 0");

		return (int) $result['content'];
	}

	/**
	 * Get the data to post a distributed payment
	 *
	 * @param int					$account_id		Id of the bank account
	 * @param array<int,string>		$amounts		Amount to pay for each invoice id
	 * @param string				$code			Code of the payment mode
	 *
	 * @return array<string,mixed>	Data of the payment
	 */
	private function getPaymentData($account_id, $amounts, $code = 'VIR')
	{
		global $db;

		$arrayofamounts = array();
		foreach ($amounts as $invoice_id => $amount) {
			$arrayofamounts[(string) $invoice_id] = array("amount" => $amount, "multicurrency_amount" => "");
		}

		return array(
			"arrayofamounts" => $arrayofamounts,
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
	 * Get the labels of the lines of a bank account
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$account_id	Id of the bank account
	 *
	 * @return string[]	Labels of the lines
	 */
	private function getBankLineLabels($test, $account_id)
	{
		$result = $this->getUrl('bankaccounts/'.$account_id.'/lines', "$test (get bank lines)", 'GET');
		$this->assertIsArray($result['content'], "$test Bank lines must be an array");

		$labels = array();
		foreach ($result['content'] as $line) {
			$labels[] = (string) $line['label'];
		}

		return $labels;
	}

	/**
	 * A draft invoice can't be paid, and nothing is paid on the other invoices
	 *
	 * @return void
	 */
	public function testRestInvoicePaymentDistributedOnDraftIsRefused()
	{
		$test = "Pay a validated and a draft invoice";

		$invoice_id = $this->createInvoice($test);
		$draft_id = $this->createInvoice($test, 1, false);
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id, array($invoice_id => "remain", $draft_id => "50"));
		$this->getUrl('invoices/paymentsdistributed', $test, 'POST', $data, 400);

		$this->assertEquals(0, $this->getSumOfPayments($test, $invoice_id), "$test No payment must be recorded on the validated invoice");
		$this->assertEquals(0, $this->getSumOfPayments($test, $draft_id), "$test No payment must be recorded on the draft invoice");
	}

	/**
	 * A paid invoice can't be paid again
	 *
	 * @return void
	 */
	public function testRestInvoicePaymentDistributedOnPaidInvoiceIsRefused()
	{
		$test = "Pay a paid invoice";

		$invoice_id = $this->createInvoice($test);
		$account_id = $this->getBankAccountId($test);

		$this->getUrl('invoices/paymentsdistributed', "$test (first payment)", 'POST', $this->getPaymentData($account_id, array($invoice_id => "remain")));
		$result = $this->getUrl('invoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(1, (int) $result['content']['paye'], "$test Invoice must be paid");

		$data = $this->getPaymentData($account_id, array($invoice_id => "10"));
		$data["accepthigherpayment"] = true;
		$this->getUrl('invoices/paymentsdistributed', "$test (paid again)", 'POST', $data, 400);

		$this->assertEquals(100, $this->getSumOfPayments($test, $invoice_id), "$test No other payment must be recorded");
	}

	/**
	 * Invoices of different thirdparties can't be paid together
	 *
	 * @return void
	 */
	public function testRestInvoicePaymentDistributedOnDifferentThirdpartiesIsRefused()
	{
		if (getDolGlobalString('FACTURE_PAYMENTS_ON_DIFFERENT_THIRDPARTIES_BILLS') || getDolGlobalString('FACTURE_PAYMENTS_ON_SUBSIDIARY_COMPANIES')) {
			$this->markTestSkipped('Payments of invoices of other thirdparties are allowed by an option');
		}

		$test = "Pay invoices of different thirdparties";

		$invoice_id = $this->createInvoice($test);
		$other_id = $this->createInvoice($test, $this->createThirdparty($test));
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id, array($invoice_id => "remain", $other_id => "remain"));
		$this->getUrl('invoices/paymentsdistributed', $test, 'POST', $data, 400);

		$this->assertEquals(0, $this->getSumOfPayments($test, $invoice_id), "$test No payment must be recorded on the first invoice");
		$this->assertEquals(0, $this->getSumOfPayments($test, $other_id), "$test No payment must be recorded on the other invoice");
	}

	/**
	 * A payment by check without issuer is refused before anything is recorded
	 *
	 * @return void
	 */
	public function testRestInvoicePaymentDistributedByCheckWithoutIssuerIsRefused()
	{
		if (!isModEnabled('bank')) {
			$this->markTestSkipped('The issuer of a check is only required with the bank module');
		}

		$test = "Pay by check without issuer";

		$invoice_id = $this->createInvoice($test);
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id, array($invoice_id => "remain"), 'CHQ');
		$this->getUrl('invoices/paymentsdistributed', $test, 'POST', $data, 400);

		$this->assertEquals(0, $this->getSumOfPayments($test, $invoice_id), "$test No payment must be recorded");
		$result = $this->getUrl('invoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(100, (float) $result['content']['remaintopay'], "$test Remain to pay must be unchanged");
	}

	/**
	 * The label of the bank line depends on all paid invoices, not on the last one
	 *
	 * @return void
	 */
	public function testRestInvoicePaymentDistributedBankLineLabel()
	{
		if (!isModEnabled('bank')) {
			$this->markTestSkipped('No bank line is recorded without the bank module');
		}

		$test = "Label of the bank line";

		// An invoice and a credit note: the credit note is the last one, but this is a payment
		$invoice_id = $this->createInvoice($test);
		$source_id = $this->createInvoice($test);
		$creditnote_id = $this->createInvoice($test, 1, true, 2, $source_id);
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id, array($invoice_id => "remain", $creditnote_id => "30"));
		$this->getUrl('invoices/paymentsdistributed', "$test (invoice and credit note)", 'POST', $data);

		$this->assertEquals(100, $this->getSumOfPayments($test, $invoice_id), "$test Sum of payments of the invoice");
		$this->assertEquals(-30, $this->getSumOfPayments($test, $creditnote_id), "$test Sum of refunds of the credit note");
		$this->assertEquals(array('(CustomerInvoicePayment)'), $this->getBankLineLabels($test, $account_id), "$test Label of a payment");

		// Only credit notes: this is a refund
		$account_id = $this->getBankAccountId($test);

		$data = $this->getPaymentData($account_id, array($creditnote_id => "remain"));
		$this->getUrl('invoices/paymentsdistributed', "$test (credit note only)", 'POST', $data);

		$this->assertEquals(-100, $this->getSumOfPayments($test, $creditnote_id), "$test Sum of refunds of the credit note");
		$this->assertEquals(array('(CustomerInvoicePaymentBack)'), $this->getBankLineLabels($test, $account_id), "$test Label of a refund");
	}
}
