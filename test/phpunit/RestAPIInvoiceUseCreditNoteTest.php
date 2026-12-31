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
 *      \file       test/phpunit/RestAPIInvoiceUseCreditNoteTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the use of a credit note or a discount on a customer invoice with the REST API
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
class RestAPIInvoiceUseCreditNoteTest extends AbstractRestAPITest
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
		$result = $this->getUrl('thirdparties', "$test (create third party)", 'POST', array("name" => "RestAPIInvoiceUseCreditNoteTest".mt_rand()));
		$socid = (int) $result['content'];
		$this->assertGreaterThan(0, $socid, "$test Id of third party is not > 0");

		return $socid;
	}

	/**
	 * Create a customer invoice with one line without VAT
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$socid		Id of the customer
	 * @param float		$amount		Amount of the line
	 * @param bool		$validate	True to validate the invoice
	 * @param int		$type		Type of invoice
	 * @param int		$source_id	Id of the source invoice of a credit note
	 *
	 * @return int		Id of the invoice
	 */
	private function createInvoice($test, $socid, $amount, $validate = true, $type = 0, $source_id = 0)
	{
		$data = array("socid" => $socid, "type" => $type);
		if ($source_id > 0) {
			$data["fk_facture_source"] = $source_id;
		}
		$result = $this->getUrl('invoices', "$test (create invoice)", 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		$data = array(
			"desc" => "RestAPIInvoiceUseCreditNoteTest line",
			"subprice" => $amount,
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
	 * Create an available credit from a credit note
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$socid		Id of the customer
	 * @param float		$amount		Amount of the credit
	 *
	 * @return int		Id of the credit
	 */
	private function createCredit($test, $socid, $amount)
	{
		$source_id = $this->createInvoice($test, $socid, $amount);
		$creditnote_id = $this->createInvoice($test, $socid, $amount, true, 2, $source_id);

		$this->getUrl('invoices/'.$creditnote_id.'/markAsCreditAvailable', "$test (convert credit note)", 'POST', array());

		$result = $this->getUrl('invoices/'.$creditnote_id.'/discount', "$test (get credit)", 'GET');
		$discount_id = (int) $result['content']['id'];
		$this->assertGreaterThan(0, $discount_id, "$test Id of credit is not > 0");
		$this->assertEquals($amount, (float) $result['content']['amount_ttc'], "$test Amount of credit");

		return $discount_id;
	}

	/**
	 * Create an available fixed amount discount without VAT
	 *
	 * @param string	$test			Text to be added to output
	 * @param int		$socid			Id of the third party
	 * @param float		$amount			Amount of the discount
	 * @param int		$discount_type	0 = customer discount, 1 = supplier discount
	 *
	 * @return int		Id of the discount
	 */
	private function createDiscount($test, $socid, $amount, $discount_type = 0)
	{
		$data = array(
			"amount" => $amount,
			"description" => "RestAPIInvoiceUseCreditNoteTest discount",
			"tva_tx" => 0,
			"price_base_type" => "TTC",
			"discount_type" => $discount_type,
		);
		$result = $this->getUrl('thirdparties/'.$socid.'/fixedamountdiscounts', "$test (create discount)", 'POST', $data);
		$discount_id = (int) $result['content'];
		$this->assertGreaterThan(0, $discount_id, "$test Id of discount is not > 0");

		return $discount_id;
	}

	/**
	 * Get the remain to pay of an invoice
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
	 * A credit note reduces the remain to pay, and the invoice is paid when nothing remains to pay
	 *
	 * @return void
	 */
	public function testRestInvoiceUseCreditNote()
	{
		$test = "Use credit notes on an invoice";

		$socid = $this->createThirdparty($test);
		$invoice_id = $this->createInvoice($test, $socid, 100);
		$first_id = $this->createCredit($test, $socid, 40);
		$second_id = $this->createCredit($test, $socid, 60);

		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$first_id, $test, 'POST', array());
		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(60, (float) $invoice['remaintopay'], "$test Remain to pay after the first credit");
		$this->assertEquals(0, (int) $invoice['paye'], "$test Invoice must not be paid yet");

		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$second_id, $test, 'POST', array());
		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(0, (float) $invoice['remaintopay'], "$test Remain to pay after the second credit");
		$this->assertEquals(1, (int) $invoice['paye'], "$test Invoice must be paid");
	}

	/**
	 * A credit that can't be used on the invoice is refused and stays available
	 *
	 * @return void
	 */
	public function testRestInvoiceUseCreditNoteIsRefused()
	{
		$test = "Use a credit that can't be used on the invoice";

		$socid = $this->createThirdparty($test);
		$othersocid = $this->createThirdparty($test);
		$invoice_id = $this->createInvoice($test, $socid, 100);
		$draft_id = $this->createInvoice($test, $socid, 100, false);
		$creditnote_id = $this->createInvoice($test, $socid, 100, true, 2, $invoice_id);
		$credit_id = $this->createCredit($test, $socid, 40);
		$large_credit_id = $this->createCredit($test, $socid, 150);
		$other_credit_id = $this->createCredit($test, $othersocid, 40);

		$this->getUrl('invoices/999999999/usecreditnote/'.$credit_id, "$test (invoice not found)", 'POST', array(), 404);
		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/999999999', "$test (credit not found)", 'POST', array(), 404);
		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$other_credit_id, "$test (credit of another customer)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$draft_id.'/usecreditnote/'.$credit_id, "$test (draft invoice)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$creditnote_id.'/usecreditnote/'.$credit_id, "$test (credit note)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$large_credit_id, "$test (credit larger than remain to pay)", 'POST', array(), 400);

		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(100, (float) $invoice['remaintopay'], "$test Remain to pay must be unchanged");

		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$credit_id, "$test (use credit)", 'POST', array());
		$this->getUrl('invoices/'.$invoice_id.'/usecreditnote/'.$credit_id, "$test (credit already used)", 'POST', array(), 409);

		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(60, (float) $invoice['remaintopay'], "$test Credit must be counted once");
	}

	/**
	 * A discount is added as a line of a draft invoice, and can't be used twice
	 *
	 * @return void
	 */
	public function testRestInvoiceUseDiscount()
	{
		$test = "Use a discount on a draft invoice";

		$socid = $this->createThirdparty($test);
		$invoice_id = $this->createInvoice($test, $socid, 100, false);
		$other_invoice_id = $this->createInvoice($test, $socid, 100, false);
		$discount_id = $this->createDiscount($test, $socid, 30);

		$this->getUrl('invoices/'.$invoice_id.'/usediscount/'.$discount_id, $test, 'POST', array());
		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(70, (float) $invoice['total_ttc'], "$test Total after the discount");

		$this->getUrl('invoices/'.$invoice_id.'/usediscount/'.$discount_id, "$test (same invoice, discount already used)", 'POST', array(), 409);
		$this->getUrl('invoices/'.$other_invoice_id.'/usediscount/'.$discount_id, "$test (other invoice, discount already used)", 'POST', array(), 409);

		$invoice = $this->getInvoice($test, $invoice_id);
		$this->assertEquals(70, (float) $invoice['total_ttc'], "$test Discount must be counted once");
		$invoice = $this->getInvoice($test, $other_invoice_id);
		$this->assertEquals(100, (float) $invoice['total_ttc'], "$test Total of the other invoice must be unchanged");
	}

	/**
	 * A discount that can't be added to the invoice is refused and stays available
	 *
	 * @return void
	 */
	public function testRestInvoiceUseDiscountIsRefused()
	{
		$test = "Use a discount that can't be added to the invoice";

		$socid = $this->createThirdparty($test);
		$othersocid = $this->createThirdparty($test);
		$draft_id = $this->createInvoice($test, $socid, 100, false);
		$validated_id = $this->createInvoice($test, $socid, 100);
		$creditnote_id = $this->createInvoice($test, $socid, 100, false, 2, $validated_id);
		$discount_id = $this->createDiscount($test, $socid, 30);
		$supplier_discount_id = $this->createDiscount($test, $socid, 30, 1);
		$other_discount_id = $this->createDiscount($test, $othersocid, 30);

		$this->getUrl('invoices/999999999/usediscount/'.$discount_id, "$test (invoice not found)", 'POST', array(), 404);
		$this->getUrl('invoices/'.$draft_id.'/usediscount/999999999', "$test (discount not found)", 'POST', array(), 404);
		$this->getUrl('invoices/'.$draft_id.'/usediscount/'.$supplier_discount_id, "$test (supplier discount)", 'POST', array(), 404);
		$this->getUrl('invoices/'.$draft_id.'/usediscount/'.$other_discount_id, "$test (discount of another customer)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$validated_id.'/usediscount/'.$discount_id, "$test (validated invoice)", 'POST', array(), 400);
		$this->getUrl('invoices/'.$creditnote_id.'/usediscount/'.$discount_id, "$test (credit note)", 'POST', array(), 400);

		$invoice = $this->getInvoice($test, $draft_id);
		$this->assertEquals(100, (float) $invoice['total_ttc'], "$test Total of the draft invoice must be unchanged");
		$invoice = $this->getInvoice($test, $validated_id);
		$this->assertEquals(100, (float) $invoice['total_ttc'], "$test Total of the validated invoice must be unchanged");

		$this->getUrl('invoices/'.$draft_id.'/usediscount/'.$discount_id, "$test (discount is still available)", 'POST', array());
		$invoice = $this->getInvoice($test, $draft_id);
		$this->assertEquals(70, (float) $invoice['total_ttc'], "$test Total after the discount");
	}
}
