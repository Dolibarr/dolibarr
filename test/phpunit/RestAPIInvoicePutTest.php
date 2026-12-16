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
 *      \file       test/phpunit/RestAPIInvoicePutTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the update of a customer invoice with the REST API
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
class RestAPIInvoicePutTest extends AbstractRestAPITest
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
			"desc" => "RestAPIInvoicePutTest line",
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
	 * The ref, the status and the totals can't be changed
	 *
	 * @return void
	 */
	public function testRestInvoicePutProtectedFieldsAreRefused()
	{
		$test = "Change protected fields of an invoice";

		$invoice_id = $this->createInvoice($test, false);
		$before = $this->getInvoice($test, $invoice_id);

		$changes = array(
			"ref" => "RestAPIInvoicePutTest",
			"status" => 2,
			"statut" => 2,
			"fk_statut" => 2,
			"paye" => 1,
			"total_ht" => 1,
			"total_tva" => 1,
			"total_ttc" => 1,
			"multicurrency_total_ttc" => 1,
		);
		foreach ($changes as $field => $value) {
			$this->getUrl('invoices/'.$invoice_id, "$test ($field)", 'PUT', array($field => $value, "note_public" => "changed"), 400);
		}

		$after = $this->getInvoice($test, $invoice_id);
		foreach (array('ref', 'status', 'paye', 'total_ht', 'total_tva', 'total_ttc', 'multicurrency_total_ttc', 'note_public') as $field) {
			$this->assertEquals($before[$field] ?? null, $after[$field] ?? null, "$test Field $field must be unchanged");
		}
	}

	/**
	 * A draft invoice can be updated, sending back unchanged protected fields
	 *
	 * @return void
	 */
	public function testRestInvoicePutDraft()
	{
		$test = "Update a draft invoice";

		$invoice_id = $this->createInvoice($test, false);
		$before = $this->getInvoice($test, $invoice_id);

		// The date is a day saved and returned in the timezone of the web server, that may differ from the one of this process:
		// we send noon GMT (the same day in nearly all timezones) and we check the day saved in database.
		$newdate = dol_mktime(12, 0, 0, 1, 15, 2026, 'gmt');
		$data = array(
			"ref" => $before['ref'],
			"status" => $before['status'],
			"total_ttc" => $before['total_ttc'],
			"lines" => $before['lines'] ?? array(),
			"date" => $newdate,
			"note_public" => "RestAPIInvoicePutTest draft",
		);
		$this->getUrl('invoices/'.$invoice_id, $test, 'PUT', $data);

		global $db;
		// The API server saved the invoice with its own connection, so the transaction of the test class is closed to read it
		$db->commit();
		$resql = $db->query("SELECT datef FROM ".MAIN_DB_PREFIX."facture WHERE rowid = ".((int) $invoice_id));
		$obj = ($resql ? $db->fetch_object($resql) : null);
		$db->begin();
		$this->assertEquals('2026-01-15', ($obj ? dol_print_date($db->jdate($obj->datef), 'dayrfc') : ''), "$test Date of a draft can be changed");

		$after = $this->getInvoice($test, $invoice_id);
		$this->assertEquals("RestAPIInvoicePutTest draft", $after['note_public'], "$test Public note");
		$this->assertEquals(100, (float) $after['total_ttc'], "$test Total must be unchanged");
		$this->assertCount(1, $after['lines'], "$test Lines must be unchanged");
	}

	/**
	 * Once the invoice is validated, the third party and the date can't be changed, other fields can
	 *
	 * @return void
	 */
	public function testRestInvoicePutValidated()
	{
		$test = "Update a validated invoice";

		$invoice_id = $this->createInvoice($test);
		$before = $this->getInvoice($test, $invoice_id);

		$result = $this->getUrl('thirdparties', "$test (create third party)", 'POST', array("name" => "RestAPIInvoicePutTest".mt_rand()));
		$othersocid = (int) $result['content'];
		$this->assertGreaterThan(0, $othersocid, "$test Id of third party is not > 0");

		$this->getUrl('invoices/'.$invoice_id, "$test (socid)", 'PUT', array("socid" => $othersocid), 400);
		$this->getUrl('invoices/'.$invoice_id, "$test (date)", 'PUT', array("date" => (int) $before['date'] - 86400), 400);

		// Fields that can be edited on a validated invoice, with the protected fields sent back unchanged
		$data = array(
			"ref" => $before['ref'],
			"status" => $before['status'],
			"socid" => $before['socid'],
			"date" => $before['date'],
			"total_ttc" => $before['total_ttc'],
			"fk_facture_source" => 0,	// Sent as 0 while the invoice has none
			"ref_customer" => "RestAPIInvoicePutTest",
			"note_public" => "RestAPIInvoicePutTest public",
			"note_private" => "RestAPIInvoicePutTest private",
		);
		$this->getUrl('invoices/'.$invoice_id, $test, 'PUT', $data);

		$after = $this->getInvoice($test, $invoice_id);
		$this->assertEquals($before['socid'], $after['socid'], "$test Third party must be unchanged");
		$this->assertEquals($before['date'], $after['date'], "$test Date must be unchanged");
		$this->assertEquals($before['ref'], $after['ref'], "$test Ref must be unchanged");
		$this->assertEquals("RestAPIInvoicePutTest", $after['ref_customer'], "$test Ref of customer");
		$this->assertEquals("RestAPIInvoicePutTest public", $after['note_public'], "$test Public note");
		$this->assertEquals("RestAPIInvoicePutTest private", $after['note_private'], "$test Private note");
	}
}
