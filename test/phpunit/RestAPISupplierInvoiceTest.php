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
 *      \file       test/phpunit/RestAPISupplierInvoiceTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

require_once __DIR__."/AbstractRestAPITest.php";
require_once __DIR__."/../../htdocs/fourn/class/fournisseur.facture-rec.class.php";

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class RestAPISupplierInvoiceTest extends AbstractRestAPITest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('supplier_invoice'), 'module supplier invoice must be enabled');
		parent::setUpBeforeClass();
	}

	/**
	 * Call the API and check the error code
	 *
	 * @param string		$endpoint 	Endpoint - "supplierinvoices/id"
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
	 * Create a draft supplier invoice
	 *
	 * @param string	$test	Text to be added to output
	 *
	 * @return int		Id of the invoice
	 */
	private function createInvoice($test)
	{
		$data = array(
			"socid" => 1,
			"ref_supplier" => "TEST".mt_rand(0, 99999999),
		);
		$result = $this->getUrl('supplierinvoices', $test, 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		return $invoice_id;
	}

	/**
	 * Get the data of a line, with a unit price of 10 and no VAT, to POST or PUT
	 *
	 * @param float		$qty	Quantity
	 *
	 * @return array<string,mixed>	Data of the line
	 */
	private function getLineData($qty)
	{
		return array(
			"description" => "RestAPISupplierInvoiceTest line",
			"pu_ht" => 10,
			"tva_tx" => 0,
			"localtax1_tx" => 0,
			"localtax2_tx" => 0,
			"qty" => $qty,
			"fk_product" => 0,
			"remise_percent" => 0,
			"date_start" => "",
			"date_end" => "",
			"fk_code_ventilation" => 0,
			"info_bits" => 0,
			"price_base_type" => "HT",
			"product_type" => 0,
			"rang" => 1,
			"array_options" => array(),
			"fk_unit" => null,
			"origin_id" => 0,
			"multicurrency_subprice" => 0,
			"ref_supplier" => "",
			"special_code" => 0,
		);
	}

	/**
	 * Add a line to a supplier invoice
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 * @param float		$qty		Quantity
	 *
	 * @return int		Id of the line
	 */
	private function addLine($test, $invoice_id, $qty)
	{
		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'POST', $this->getLineData($qty));
		$line_id = (int) $result['content'];
		$this->assertGreaterThan(0, $line_id, "$test Id of line is not > 0");

		return $line_id;
	}

	/**
	 * Add a payment to a supplier invoice, on a new bank account
	 *
	 * @param string	$test		Text to be added to output
	 * @param int		$invoice_id	Id of the invoice
	 * @param float		$amount		Amount of payment, or null to pay the remain to pay
	 *
	 * @return int		Id of the payment
	 */
	private function addPayment($test, $invoice_id, $amount = null)
	{
		$ref = "TS".mt_rand(0, 99999999);	// ref is 12 chars max, ref and label must be unique
		$data = array(
			"ref" => $ref,
			"label" => "RestAPISupplierInvoiceTest ".$ref,
			"type" => 1,
			"currency_code" => "EUR",
			"country_id" => 1,
		);
		$result = $this->getUrl('bankaccounts', "$test (create bank account)", 'POST', $data);
		$account_id = (int) $result['content'];
		$this->assertGreaterThan(0, $account_id, "$test Id of bank account is not > 0");

		$data = array(
			"datepaye" => dol_now(),
			"payment_mode_id" => 2,	// VIR
			"closepaidinvoices" => "no",
			"accountid" => $account_id,
		);
		if ($amount !== null) {
			$data["amount"] = $amount;
		}
		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/payments', "$test (add payment)", 'POST', $data);
		$payment_id = (int) $result['content'];
		$this->assertGreaterThan(0, $payment_id, "$test Id of payment is not > 0");

		return $payment_id;
	}

	/**
	 * Remove a template created by the API outside the transaction of the test class.
	 *
	 * @param int $id Template ID
	 * @return void
	 */
	private function deleteTemplate($id)
	{
		global $db, $user;

		$template = new FactureFournisseurRec($db);
		$template->id = $id;
		$db->commit();
		$result = $template->delete($user);
		$db->begin();
		$this->assertGreaterThan(0, $result, $template->errorsToString());
	}

	/**
	 * A price change on a template applies to the next draft only.
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceTemplateGeneration()
	{
		$test = "Generate a supplier invoice from a revised template";
		$invoice_id = $this->createInvoice($test);
		$template_id = 0;
		try {
			$this->addLine($test, $invoice_id, 2);
			$ref = 'RENT'.mt_rand();
			$result = $this->getUrl('supplierinvoices/templates', $test, 'POST', array(
				'invoice_id' => $invoice_id, 'title' => $ref, 'ref_supplier' => $ref, 'label' => 'Warehouse rent',
				'frequency' => 1, 'unit_frequency' => 'm', 'date_when' => dol_now(), 'nb_gen_max' => 1,
			));
			$template_id = (int) $result['content'];
			$this->assertGreaterThan(0, $template_id);
			$path = 'supplierinvoices/templates/'.$template_id;
			$result = $this->getUrl($path, $test);
			$this->assertCount(1, $result['content']['lines']);
			$line = $result['content']['lines'][0];
			$this->getUrl($path, $test, 'PUT', array('title' => $ref.' revised'));
			$this->getUrl($path.'/lines/'.$line['id'], $test, 'PUT', array('pu_ht' => 12));
			$result = $this->getUrl($path, $test);
			$this->assertEquals($ref.' revised', $result['content']['title']);
			$this->assertEquals(2, $result['content']['lines'][0]['qty']);
			$this->assertEquals($line['description'], $result['content']['lines'][0]['description']);
			$this->assertEquals(24, $result['content']['total_ht']);

			$this->getUrl('supplierinvoices/templates/0/generate', $test, 'POST', array(), 404);
			$this->getUrl($path.'/generate?note_public=override', $test, 'POST', array(), 400);
			$result = $this->getUrl($path.'/generate', $test, 'POST', array());
			$this->assertEquals(1, $result['content']['nb_gen_done']);
			$this->assertEquals('Warehouse rent', $result['content']['label']);
			$this->getUrl($path.'/generate', $test, 'POST', array(), 409);
			$result = $this->getUrl('supplierinvoices', $test, 'GET', array('sqlfilters' => '(t.fk_fac_rec_source:=:'.$template_id.')'));
			$this->assertCount(1, $result['content']);
			$draft = $result['content'][0];
			$this->assertEquals($template_id, $draft['fk_fac_rec_source']);
			$this->getUrl('supplierinvoices/'.$draft['id'], $test, 'DELETE');
			$this->assertEquals($line['description'], $draft['lines'][0]['description']);
			$this->assertEquals(24, $draft['total_ht']);
			$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test);
			$this->assertEquals(20, $result['content']['total_ht'], 'The source invoice must not change');
		} finally {
			if ($template_id > 0) {
				$this->deleteTemplate($template_id);
			}
			$this->getUrl('supplierinvoices/'.$invoice_id, $test, 'DELETE');
		}
	}

	/**
	 * Create a template with its own lines without a source invoice.
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceTemplateWithoutInvoice()
	{
		$test = "Create a supplier invoice template from scratch";
		$result = $this->getUrl('supplierinvoices/templates', $test, 'POST', array(
			'socid' => 1, 'title' => 'Lease '.mt_rand(),
			'lines' => array(array('description' => 'Rent', 'qty' => 3, 'pu_ht' => 10, 'tva_tx' => 0)),
		));
		$template_id = (int) $result['content'];
		$this->assertGreaterThan(0, $template_id);
		try {
			$path = 'supplierinvoices/templates/'.$template_id;
			$this->getUrl('supplierinvoices/templates', $test, 'GET', array('limit' => 1));
			$this->getUrl($path, $test, 'PUT', array('nb_gen_done' => 2), 400);
			$this->getUrl($path.'/lines', $test, 'POST', array('label' => 'Fee', 'qty' => 1, 'pu_ht' => 5, 'tva_tx' => 0), 400);
			$added = $this->getUrl($path.'/lines', $test, 'POST', array('description' => 'Fee', 'qty' => 1, 'pu_ht' => 4, 'tva_tx' => 7.7));
			$this->getUrl($path.'/lines/'.$added['content'], $test, 'PUT', array('pu_ht' => 5));
			$result = $this->getUrl($path, $test);
			$this->assertEquals($result['content']['title'], $result['content']['ref_supplier']);
			$this->assertCount(2, $result['content']['lines']);
			$this->assertContains('Rent', array_column($result['content']['lines'], 'description'));
			$this->assertContains(7.7, array_map('floatval', array_column($result['content']['lines'], 'tva_tx')));
			$this->assertEquals(35, $result['content']['total_ht']);
		} finally {
			$this->deleteTemplate($template_id);
		}
	}

	/**
	 * testRestSupplierInvoiceGetLines
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceGetLines()
	{
		$test = "Get lines of supplier invoice";

		$data = array(
			"socid" => 1,
			"ref_supplier" => "TEST".mt_rand(0, 99999999),
		);
		$result = $this->getUrl('supplierinvoices', $test, 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		$data = array(
			"description" => "testRestSupplierInvoiceGetLines line",
			"pu_ht" => 10,
			"tva_tx" => 0,
			"localtax1_tx" => 0,
			"localtax2_tx" => 0,
			"qty" => 2,
			"fk_product" => 0,
			"remise_percent" => 0,
			"date_start" => 0,
			"date_end" => 0,
			"fk_code_ventilation" => 0,
			"info_bits" => 0,
			"price_base_type" => "HT",
			"product_type" => 0,
			"rang" => -1,
			"array_options" => array(),
			"fk_unit" => null,
			"origin_id" => 0,
			"multicurrency_subprice" => 0,
			"ref_supplier" => "",
			"special_code" => 0,
		);
		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'POST', $data);
		$line_id = (int) $result['content'];
		$this->assertGreaterThan(0, $line_id, "$test Id of line is not > 0");

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$this->assertIsArray($result['content'], "$test Lines must be an array");
		$this->assertCount(1, $result['content'], "$test Invoice must have one line");
		$this->assertEquals($line_id, $result['content'][0]['id'] ?? null, "$test Line returned must be the line added");
		$this->assertEquals(2, $result['content'][0]['qty'] ?? null, "$test Quantity of line");
	}

	/**
	 * testRestSupplierInvoiceCreateThirdpartyChecks
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceCreateThirdpartyChecks()
	{
		global $conf;

		$test = "Create a supplier invoice with an invalid thirdparty";

		$data = array(
			"socid" => 999999999,
			"ref_supplier" => "TEST".mt_rand(0, 99999999),
		);
		$this->getUrl('supplierinvoices', "$test (thirdparty not found)", 'POST', $data, 404);

		// Thirdparty 4 of the demo data is a prospect, not a supplier
		$data["socid"] = 4;
		$this->getUrl('supplierinvoices', "$test (thirdparty not a supplier)", 'POST', $data, 400);

		$data["socid"] = 1;
		$this->getUrl('supplierinvoices', "$test (id field)", 'POST', array_merge($data, array("id" => 999999999)), 400);
		$this->getUrl('supplierinvoices', "$test (other entity)", 'POST', array_merge($data, array("entity" => ((int) $conf->entity) + 1)), 403);
	}

	/**
	 * testRestSupplierInvoiceGetLinesNotFound
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceGetLinesNotFound()
	{
		$test = "Get lines of a supplier invoice that does not exist";

		$this->getUrl('supplierinvoices/999999999/lines', $test, 'GET', null, 404);
	}

	/**
	 * testRestSupplierInvoiceIdZero
	 *
	 * Id 0 returns a specimen invoice, as for members, thirdparties or users.
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceIdZero()
	{
		$test = "Supplier invoice with id 0";

		$result = $this->getUrl('supplierinvoices/0', $test, 'GET');
		$this->assertEquals('SPECIMEN', $result['content']['ref'], $test." must return the specimen");
	}

	/**
	 * testRestSupplierInvoiceDraftLinesCanBeChanged
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceDraftLinesCanBeChanged()
	{
		$test = "Change the lines of a draft supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$line_id = $this->addLine($test, $invoice_id, 2);
		$other_line_id = $this->addLine($test, $invoice_id, 1);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', $this->getLineData(3));

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(40, $result['content']['total_ht'] ?? null, "$test Total after updating a line");

		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$other_line_id, $test, 'DELETE');

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$this->assertCount(1, $result['content'], "$test Invoice must have one line left");
		$this->assertEquals($line_id, $result['content'][0]['id'] ?? null, "$test Line left must be the line updated");
		$this->assertEquals(3, $result['content'][0]['qty'] ?? null, "$test Quantity of line");

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(30, $result['content']['total_ht'] ?? null, "$test Total after deleting a line");
	}

	/**
	 * testRestSupplierInvoicePartialLineUpdateKeepsOtherFields
	 *
	 * @return void
	 */
	public function testRestSupplierInvoicePartialLineUpdateKeepsOtherFields()
	{
		global $db;

		$test = "Update only some fields of a supplier invoice line";

		$invoice_id = $this->createInvoice($test);
		$data = array_merge($this->getLineData(3), array(
			"description" => "Line to update",
			"ref_supplier" => "REF-A",
			"tva_tx" => 20,
			"remise_percent" => 10,
			"date_start" => 1700000000,
			"date_end" => 1700086400,
			"info_bits" => 2,
			"product_type" => 1,
			"fk_unit" => 5,
		));
		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'POST', $data);
		$line_id = (int) $result['content'];
		$this->assertGreaterThan(0, $line_id, "$test Id of line is not > 0");

		// The line is created with no local tax, as the company has none: set them by SQL, committed because the API server does not see the transaction of the test class
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture_fourn_det SET localtax1_tx = 5, localtax2_tx = 3 WHERE rowid = ".((int) $line_id));
		$db->commit();

		// Only the quantity is sent: all the other fields keep the value of the line
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', array("qty" => 2));
		$db->begin();

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$this->assertCount(1, $result['content'], "$test Invoice must have one line");
		$line = $result['content'][0];
		$this->assertEquals(2, $line['qty'] ?? null, "$test Quantity must be updated");
		$this->assertEquals(10, $line['subprice'] ?? null, "$test Unit price not sent must not change");
		$this->assertEquals(10, $line['remise_percent'] ?? null, "$test Discount not sent must not change");
		$this->assertEquals(20, $line['tva_tx'] ?? null, "$test VAT rate not sent must not change");
		$this->assertEquals(5, $line['localtax1_tx'] ?? null, "$test Local tax 1 not sent must not change");
		$this->assertEquals(3, $line['localtax2_tx'] ?? null, "$test Local tax 2 not sent must not change");
		$this->assertEquals(18, $line['total_ht'] ?? null, "$test Total of the line");
		$this->assertEquals("Line to update", $line['description'] ?? null, "$test Description not sent must not change");
		$this->assertEquals("REF-A", $line['ref_supplier'] ?? null, "$test Supplier reference not sent must not change");
		$this->assertEquals(1700000000, $line['date_start'] ?? null, "$test Start date not sent must not change");
		$this->assertEquals(1700086400, $line['date_end'] ?? null, "$test End date not sent must not change");
		$this->assertEquals(2, $line['info_bits'] ?? null, "$test Info bits not sent must not change");
		$this->assertEquals(1, $line['product_type'] ?? null, "$test Product type not sent must not change");
		$this->assertEquals(5, $line['fk_unit'] ?? null, "$test Unit not sent must not change");

		// A value sent is used, even 0
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', array("pu_ht" => 100, "remise_percent" => 0));

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$line = $result['content'][0];
		$this->assertEquals(100, $line['subprice'] ?? null, "$test Unit price must be updated");
		$this->assertEquals(0, $line['remise_percent'] ?? null, "$test Discount sent as 0 must be 0");
		$this->assertEquals(2, $line['qty'] ?? null, "$test Quantity not sent must not change");
		$this->assertEquals(200, $line['total_ht'] ?? null, "$test Total of the line");

		$this->getUrl('supplierinvoices/'.$invoice_id, $test, 'DELETE');
	}

	/**
	 * testRestSupplierInvoiceLineUpdateKeepsVatCode
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceLineUpdateKeepsVatCode()
	{
		global $db;

		$test = "Update a supplier invoice line with a VAT code";

		$invoice_id = $this->createInvoice($test);
		$line_id = $this->addLine($test, $invoice_id, 3);

		// Set a rate with a VAT code by SQL, committed because the API server does not see the transaction of the test class
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture_fourn_det SET tva_tx = 20, vat_src_code = 'TESTCODE' WHERE rowid = ".((int) $line_id));
		$db->commit();

		// tva_tx not sent: the rate and the VAT code of the line are kept
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', array("qty" => 2));
		$db->begin();

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$line = $result['content'][0];
		$this->assertEquals(2, $line['qty'] ?? null, "$test Quantity must be updated");
		$this->assertEquals(20, $line['tva_tx'] ?? null, "$test VAT rate not sent must not change");
		$this->assertEquals('TESTCODE', $line['vat_src_code'] ?? null, "$test VAT code must be kept when tva_tx is not sent");

		// tva_tx sent without code, with a separate vat_src_code field
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', array("tva_tx" => 10, "vat_src_code" => "TESTCODE2"));

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$line = $result['content'][0];
		$this->assertEquals(10, $line['tva_tx'] ?? null, "$test VAT rate must be updated");
		$this->assertEquals('TESTCODE2', $line['vat_src_code'] ?? null, "$test VAT code sent must be used");

		// tva_tx sent without code and no vat_src_code field: the code is cleared
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, $test, 'PUT', array("tva_tx" => 10));

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$line = $result['content'][0];
		$this->assertEquals('', $line['vat_src_code'] ?? '', "$test VAT code must be cleared when a rate without code is sent");

		$this->getUrl('supplierinvoices/'.$invoice_id, $test, 'DELETE');
	}

	/**
	 * testRestSupplierInvoiceValidatedLinesCannotBeChanged
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceValidatedLinesCannotBeChanged()
	{
		$test = "Change the lines of a validated supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$line_id = $this->addLine($test, $invoice_id, 2);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));

		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, "$test (update)", 'PUT', $this->getLineData(3), 405);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/lines/'.$line_id, "$test (delete)", 'DELETE', null, 405);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/lines', $test, 'GET');
		$this->assertCount(1, $result['content'], "$test Invoice must still have its line");
		$this->assertEquals($line_id, $result['content'][0]['id'] ?? null, "$test Line must be unchanged");
		$this->assertEquals(2, $result['content'][0]['qty'] ?? null, "$test Quantity of line must be unchanged");

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(20, $result['content']['total_ht'] ?? null, "$test Total must be unchanged");
		$this->assertEquals(20, $result['content']['total_ttc'] ?? null, "$test Total with tax must be unchanged");
	}

	/**
	 * Computed fields, or fields changed by dedicated routes, can't be changed with a PUT of the supplier invoice
	 *
	 * @return void
	 */
	public function testRestSupplierInvoicePutProtectedFieldsAreRefused()
	{
		$test = "Change protected fields of a supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 2);
		$before = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET')['content'];

		$changes = array(
			"ref" => "RestAPISupplierInvoiceTest",
			"status" => 2,
			"statut" => 2,
			"fk_statut" => 2,
			"paid" => 1,
			"paye" => 1,
			"total_ht" => 1,
			"total_tva" => 1,
			"total_ttc" => 1,
			"multicurrency_total_ttc" => 1,
		);
		foreach ($changes as $field => $value) {
			$this->getUrl('supplierinvoices/'.$invoice_id, "$test ($field)", 'PUT', array($field => $value, "note_public" => "changed"), 400);
		}

		$after = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET')['content'];
		foreach (array('ref', 'status', 'paid', 'total_ht', 'total_tva', 'total_ttc', 'multicurrency_total_ttc', 'note_public') as $field) {
			$this->assertEquals($before[$field] ?? null, $after[$field] ?? null, "$test Field $field must be unchanged");
		}
	}

	/**
	 * A validated supplier invoice can't change of third party or type, but other fields can be edited
	 *
	 * @return void
	 */
	public function testRestSupplierInvoicePutValidated()
	{
		$test = "Update a validated supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 2);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		$before = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET')['content'];

		$result = $this->getUrl('thirdparties', "$test (create third party)", 'POST', array("name" => "RestAPISupplierInvoiceTest".mt_rand()));
		$othersocid = (int) $result['content'];
		$this->assertGreaterThan(0, $othersocid, "$test Id of third party is not > 0");

		$this->getUrl('supplierinvoices/'.$invoice_id, "$test (socid)", 'PUT', array("socid" => $othersocid), 400);
		$this->getUrl('supplierinvoices/'.$invoice_id, "$test (type)", 'PUT', array("type" => 2), 400);

		// Fields that can be edited on a validated supplier invoice, with the protected fields sent back unchanged
		$data = array(
			"ref" => $before['ref'],
			"status" => $before['status'],
			"socid" => $before['socid'],
			"total_ttc" => $before['total_ttc'],
			"lines" => $before['lines'] ?? array(),
			"fk_facture_source" => 0,	// Sent as 0 while the invoice has none
			"ref_supplier" => "RestAPISupplierInvoiceTest".mt_rand(0, 99999999),
			"label" => "RestAPISupplierInvoiceTest label",
			"note_public" => "RestAPISupplierInvoiceTest public",
		);
		$this->getUrl('supplierinvoices/'.$invoice_id, $test, 'PUT', $data);

		$after = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET')['content'];
		$this->assertEquals($data['ref_supplier'], $after['ref_supplier'] ?? null, "$test Supplier ref");
		$this->assertEquals($data['label'], $after['label'] ?? null, "$test Label");
		$this->assertEquals($data['note_public'], $after['note_public'] ?? null, "$test Public note");
		foreach (array('ref', 'status', 'socid', 'type', 'total_ttc') as $field) {
			$this->assertEquals($before[$field] ?? null, $after[$field] ?? null, "$test Field $field must be unchanged");
		}
	}

	/**
	 * testRestSupplierInvoiceSetToUnpaidDraftIsRefused
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToUnpaidDraftIsRefused()
	{
		$test = "Reopen a draft supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 1);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/settounpaid', $test, 'POST', array(), 400);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(0, $result['content']['status'] ?? null, "$test Invoice must still be a draft");
	}

	/**
	 * testRestSupplierInvoiceSetToUnpaidPaidInvoice
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToUnpaidPaidInvoice()
	{
		$test = "Reopen a paid supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 1);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		$this->addPayment($test, $invoice_id);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', $test, 'POST', array());

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/settounpaid', $test, 'POST', array());
		$this->assertEquals(1, $result['content']['status'] ?? null, "$test Invoice must be validated again");
		$this->assertEmpty($result['content']['paid'] ?? null, "$test Invoice must be unpaid");
	}

	/**
	 * testRestSupplierInvoiceSetToUnpaidDepositWithCreditIsRefused
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToUnpaidDepositWithCreditIsRefused()
	{
		$test = "Reopen a supplier deposit converted into a credit";

		$data = array(
			"socid" => 1,
			"ref_supplier" => "TEST".mt_rand(0, 99999999),
			"type" => 3,
		);
		$result = $this->getUrl('supplierinvoices', $test, 'POST', $data);
		$invoice_id = (int) $result['content'];
		$this->assertGreaterThan(0, $invoice_id, "$test Id of invoice is not > 0");

		$this->addLine($test, $invoice_id, 1);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		$this->addPayment($test, $invoice_id);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', $test, 'POST', array());
		$this->getUrl('supplierinvoices/'.$invoice_id.'/markAsCreditAvailable', $test, 'POST', array());

		$this->getUrl('supplierinvoices/'.$invoice_id.'/settounpaid', $test, 'POST', array(), 409);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(2, $result['content']['status'] ?? null, "$test Deposit must stay paid");
	}

	/**
	 * testRestSupplierInvoiceSetToDraft
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToDraft()
	{
		$test = "Set a supplier invoice back to draft";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 1);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/settodraft', $test, 'POST', array());
		$this->assertEquals(0, $result['content']['status'] ?? null, "$test Invoice must be a draft again");
	}

	/**
	 * testRestSupplierInvoiceSetToDraftClosedIsRefused
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToDraftClosedIsRefused()
	{
		$test = "Set a paid supplier invoice back to draft";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 1);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));
		$this->addPayment($test, $invoice_id);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', $test, 'POST', array());

		$this->getUrl('supplierinvoices/'.$invoice_id.'/settodraft', $test, 'POST', array(), 400);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(2, $result['content']['status'] ?? null, "$test Invoice must stay paid");
	}

	/**
	 * A draft supplier invoice can't be classified as paid
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToPaidDraftIsRefused()
	{
		$test = "Classify paid a draft supplier invoice";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 1);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', $test, 'POST', array(), 400);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(0, $result['content']['status'] ?? null, "$test Invoice must still be a draft");
	}

	/**
	 * A supplier invoice with a remain to pay can be closed only with an allowed close code, once partially paid
	 *
	 * @return void
	 */
	public function testRestSupplierInvoiceSetToPaidPartially()
	{
		$test = "Classify paid a supplier invoice partially paid";

		$invoice_id = $this->createInvoice($test);
		$this->addLine($test, $invoice_id, 2);	// 20 to pay
		$this->getUrl('supplierinvoices/'.$invoice_id.'/validate', $test, 'POST', array("idwarehouse" => 0, "notrigger" => 0));

		// No payment yet: nothing can close it (abandon is another action)
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', "$test (no payment)", 'POST', array(), 400);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', "$test (no payment, close code)", 'POST', array("close_code" => "other"), 400);

		$this->addPayment($test, $invoice_id, 5);

		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', "$test (no close code)", 'POST', array(), 400);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', "$test (close code replaced)", 'POST', array("close_code" => "replaced"), 400);
		$this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', "$test (close code abandon)", 'POST', array("close_code" => "abandon"), 400);

		$result = $this->getUrl('supplierinvoices/'.$invoice_id, $test, 'GET');
		$this->assertEquals(1, $result['content']['status'] ?? null, "$test Invoice must still be validated");

		$result = $this->getUrl('supplierinvoices/'.$invoice_id.'/settopaid', $test, 'POST', array("close_code" => "discount_vat", "close_note" => "RestAPISupplierInvoiceTest"));
		$this->assertEquals(2, $result['content']['status'] ?? null, "$test Invoice must be closed");
		$this->assertEquals("discount_vat", $result['content']['close_code'] ?? null, "$test Close code");
	}
}
