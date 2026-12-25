<?php
/* Copyright (C) 2026 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/RestAPIThirdpartyTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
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
class RestAPIThirdpartyTest extends AbstractRestAPITest
{
	/**
	 * testRestGetThirdparty
	 *
	 * Get a non existing thirdparty, then create one and get it back.
	 *
	 * @return void
	 */
	public function testRestGetThirdparty()
	{
		$addheaders = array('Content-Type: application/json');

		// Get a non existing thirdparty
		$url = $this->api_url.'/thirdparties/999999999?api_key='.$this->api_key;
		print __METHOD__." Request GET url=".$url."\n";
		$result = getURLContent($url, 'GET', '', 1, array(), array('http', 'https'), 2);
		$this->assertEquals(0, $result['curl_error_no']);
		$object = json_decode($result['content'], true);
		$this->assertNotNull($object, "Parsing of json result must not be null");
		$this->assertEquals(404, $object['error']['code'], 'Error code is not 404');

		// Create a thirdparty, then get it back
		$name = 'testRestGetThirdparty'.mt_rand();
		$body = json_encode(array('name' => $name, 'email' => 'testrestgetthirdparty'.mt_rand().'@example.com'));
		$result = getURLContent($this->api_url.'/thirdparties?api_key='.$this->api_key, 'POST', $body, 1, $addheaders, array('http', 'https'), 2);
		$this->assertEquals(0, $result['curl_error_no']);
		$object = json_decode($result['content'], true);
		$this->assertIsNumeric($object, 'Thirdparty must be created: '.$result['content']);
		$thirdpartyid = (int) $object;

		try {
			$url = $this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key;
			print __METHOD__." Request GET url=".$url."\n";
			$result = getURLContent($url, 'GET', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertEquals($thirdpartyid, $object['id'], 'Get of the created thirdparty failed: '.$result['content']);
			$this->assertEquals($name, $object['name'], 'Bad name for the thirdparty');
		} finally {
			// Clean up
			getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'DELETE', '', 1, array(), array('http', 'https'), 2);
		}
	}

	/**
	 * testRestCreateThirdparty
	 *
	 * Create a thirdparty with a missing mandatory field, then create it, update it and delete it.
	 *
	 * @return void
	 */
	public function testRestCreateThirdparty()
	{
		$addheaders = array('Content-Type: application/json');
		$url = $this->api_url.'/thirdparties?api_key='.$this->api_key;

		// Creation without the mandatory field must be refused
		$body = json_encode(array('address' => 'A street without name'));
		$result = getURLContent($url, 'POST', $body, 1, $addheaders, array('http', 'https'), 2);
		$this->assertEquals(0, $result['curl_error_no']);
		$object = json_decode($result['content'], true);
		$this->assertNotNull($object, "Parsing of json result must not be null");
		$this->assertEquals(400, (empty($object['error']['code']) ? 0 : $object['error']['code']), 'Error'.(empty($object['error']['message']) ? '' : ' '.$object['error']['message']));

		$thirdpartyid = 0;
		try {
			// Create a thirdparty
			$name = 'testRestCreateThirdparty'.mt_rand();
			$body = json_encode(array('name' => $name, 'email' => 'testrestcreatethirdparty'.mt_rand().'@example.com'));
			$result = getURLContent($url, 'POST', $body, 1, $addheaders, array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertIsNumeric($object, 'Thirdparty must be created: '.$result['content']);
			$this->assertGreaterThan(0, (int) $object, 'ID return is no > 0');
			$thirdpartyid = (int) $object;

			// Update the thirdparty
			$newname = $name.' Updated';
			$body = json_encode(array('name' => $newname, 'note_public' => 'A public note'));
			$result = getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'PUTALREADYFORMATED', $body, 1, $addheaders, array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertArrayNotHasKey('error', $object, 'Update of the thirdparty failed: '.$result['content']);

			// Check the update was saved
			$result = getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'GET', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertEquals($newname, $object['name'], 'Bad name after update');

			// Delete the thirdparty, then check it is gone
			$result = getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'DELETE', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertArrayNotHasKey('error', $object, 'Delete of the thirdparty failed: '.$result['content']);
			$deletedthirdpartyid = $thirdpartyid;
			$thirdpartyid = 0;

			$result = getURLContent($this->api_url.'/thirdparties/'.$deletedthirdpartyid.'?api_key='.$this->api_key, 'GET', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertEquals(404, (empty($object['error']['code']) ? 0 : $object['error']['code']), 'Error code is not 404');
		} finally {
			// Clean up
			if ($thirdpartyid > 0) {
				getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'DELETE', '', 1, array(), array('http', 'https'), 2);
			}
		}
	}

	/**
	 * testRestGetThirdpartyByEmail
	 *
	 * Get a thirdparty by a unique email, then by an unknown email.
	 *
	 * @return	void
	 */
	public function testRestGetThirdpartyByEmail()
	{
		$addheaders = array('Content-Type: application/json');
		$email = 'testrestthirdpartybyemail'.mt_rand().'@example.com';
		$emailurl = $this->api_url.'/thirdparties/email/'.rawurlencode($email).'?api_key='.$this->api_key;
		$thirdpartyid = 0;

		try {
			// Create a thirdparty with a unique email
			$body = json_encode(array('name' => 'testRestThirdpartyByEmail'.mt_rand(), 'email' => $email));
			$result = getURLContent($this->api_url.'/thirdparties?api_key='.$this->api_key, 'POST', $body, 1, $addheaders, array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertIsNumeric($object, 'Thirdparty creation failed: '.$result['content']);
			$thirdpartyid = (int) $object;

			// Get the thirdparty by its email
			print __METHOD__." Request GET url=".$emailurl."\n";
			$result = getURLContent($emailurl, 'GET', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertEquals($thirdpartyid, $object['id'] ?? null, 'Get by unique email failed: '.$result['content']);
			$this->assertEquals($email, $object['email'] ?? null);

			// Get a thirdparty by an unknown email
			$url = $this->api_url.'/thirdparties/email/'.rawurlencode('unknown'.$email).'?api_key='.$this->api_key;
			print __METHOD__." Request GET url=".$url."\n";
			$result = getURLContent($url, 'GET', '', 1, array(), array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no']);
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, "Parsing of json result must not be null");
			$this->assertEquals(404, $object['error']['code'] ?? null, 'Get by unknown email must return 404: '.$result['content']);
		} finally {
			// Clean up
			if ($thirdpartyid > 0) {
				getURLContent($this->api_url.'/thirdparties/'.$thirdpartyid.'?api_key='.$this->api_key, 'DELETE', '', 1, $addheaders, array('http', 'https'), 2);
			}
		}
	}

	/**
	 * testRestThirdpartyCategories
	 *
	 * Link a customer category to a thirdparty, unlink it, then check the errors
	 * for an unknown category and an unknown thirdparty.
	 *
	 * @return void
	 */
	public function testRestThirdpartyCategories()
	{
		$addheaders = array('Content-Type: application/json', 'Accept: application/json', 'DOLAPIKEY: '.$this->api_key);
		$api_url = $this->api_url;
		$call = function ($method, $endpoint, $body = '') use ($api_url, $addheaders) {
			$result = getURLContent($api_url.$endpoint, $method, $body, 1, $addheaders, array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no'], $method.' '.$endpoint.' must not have a curl error');
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, $method.' '.$endpoint.' - Parsing of json result must not be null: '.$result['content']);
			return $object;
		};

		$thirdpartyid = 0;
		$categoryid = 0;
		try {
			$thirdpartyid = (int) $call('POST', '/thirdparties', json_encode(array('name' => 'testRestThirdpartyCategories'.mt_rand())));
			$this->assertGreaterThan(0, $thirdpartyid, 'Thirdparty must be created');

			$categoryid = (int) $call('POST', '/categories', json_encode(array('label' => 'testRestThirdpartyCategories '.mt_rand(), 'type' => 2)));	// 2 = customer
			$this->assertGreaterThan(0, $categoryid, 'Customer category must be created');

			// Link the category, then find it into the thirdparty's categories
			$object = $call('PUTALREADYFORMATED', '/thirdparties/'.$thirdpartyid.'/categories/'.$categoryid);
			$this->assertArrayNotHasKey('error', $object, 'Linking the category must succeed');
			$object = $call('GET', '/thirdparties/'.$thirdpartyid.'/categories');
			$this->assertContains($categoryid, array_map('intval', array_column($object, 'id')), 'The linked category must be returned');

			// Unlink the category, then check it is gone
			$object = $call('DELETE', '/thirdparties/'.$thirdpartyid.'/categories/'.$categoryid);
			$this->assertArrayNotHasKey('error', $object, 'Unlinking the category must succeed');
			$object = $call('GET', '/thirdparties/'.$thirdpartyid.'/categories');
			$this->assertSame(array(), $object, 'The thirdparty must have no category left');

			// Unknown category
			$object = $call('PUTALREADYFORMATED', '/thirdparties/'.$thirdpartyid.'/categories/999999999');
			$this->assertEquals(404, $object['error']['code'] ?? 0, 'Linking an unknown category must return 404');
			$object = $call('DELETE', '/thirdparties/'.$thirdpartyid.'/categories/999999999');
			$this->assertEquals(404, $object['error']['code'] ?? 0, 'Unlinking an unknown category must return 404');

			// Unknown thirdparty
			$object = $call('GET', '/thirdparties/999999999/categories');
			$this->assertEquals(404, $object['error']['code'] ?? 0, 'Categories of an unknown thirdparty must return 404');
			$object = $call('PUTALREADYFORMATED', '/thirdparties/999999999/categories/'.$categoryid);
			$this->assertEquals(404, $object['error']['code'] ?? 0, 'Linking to an unknown thirdparty must return 404');
		} finally {
			// Clean up
			if ($thirdpartyid > 0) {
				getURLContent($api_url.'/thirdparties/'.$thirdpartyid, 'DELETE', '', 1, $addheaders, array('http', 'https'), 2);
			}
			if ($categoryid > 0) {
				getURLContent($api_url.'/categories/'.$categoryid, 'DELETE', '', 1, $addheaders, array('http', 'https'), 2);
			}
		}
	}

	/**
	 * testRestListThirdpartiesByCategory
	 *
	 * Filter the list by category without mode: a thirdparty linked to the category
	 * must be returned once, whatever the number of links to supplier categories.
	 *
	 * @return void
	 */
	public function testRestListThirdpartiesByCategory()
	{
		$addheaders = array('Content-Type: application/json', 'Accept: application/json', 'DOLAPIKEY: '.$this->api_key);
		$api_url = $this->api_url;
		$call = function ($method, $endpoint, $body = '') use ($api_url, $addheaders) {
			$result = getURLContent($api_url.$endpoint, $method, $body, 1, $addheaders, array('http', 'https'), 2);
			$this->assertEquals(0, $result['curl_error_no'], $method.' '.$endpoint.' must not have a curl error');
			$object = json_decode($result['content'], true);
			$this->assertNotNull($object, $method.' '.$endpoint.' - Parsing of json result must not be null: '.$result['content']);
			return $object;
		};

		$thirdpartyid = 0;
		$categoryids = array();
		try {
			$thirdpartyid = (int) $call('POST', '/thirdparties', json_encode(array('name' => 'testRestListThirdpartiesByCategory'.mt_rand(), 'client' => 1, 'fournisseur' => 1, 'code_client' => 'auto', 'code_fournisseur' => 'auto')));
			$this->assertGreaterThan(0, $thirdpartyid, 'Thirdparty must be created');

			// One customer category (type 2) and two supplier categories (type 1)
			foreach (array(2, 1, 1) as $type) {
				$categoryid = (int) $call('POST', '/categories', json_encode(array('label' => 'testRestListThirdpartiesByCategory '.mt_rand(), 'type' => $type)));
				$this->assertGreaterThan(0, $categoryid, 'Category must be created');
				$categoryids[] = $categoryid;
				$object = $call('PUTALREADYFORMATED', '/thirdparties/'.$thirdpartyid.'/'.($type == 2 ? 'categories' : 'supplier_categories').'/'.$categoryid);
				$this->assertArrayNotHasKey('error', $object, 'Linking the category must succeed');
			}

			foreach ($categoryids as $categoryid) {
				$object = $call('GET', '/thirdparties?category='.$categoryid.'&pagination_data=true');
				$this->assertArrayNotHasKey('error', $object, 'List by category must succeed');
				$this->assertEquals(array($thirdpartyid), array_column($object['data'], 'id'), 'The thirdparty must be returned once');
				$this->assertEquals(1, $object['pagination']['total'], 'Bad total');
			}
		} finally {
			// Clean up
			if ($thirdpartyid > 0) {
				getURLContent($api_url.'/thirdparties/'.$thirdpartyid, 'DELETE', '', 1, $addheaders, array('http', 'https'), 2);
			}
			foreach ($categoryids as $categoryid) {
				getURLContent($api_url.'/categories/'.$categoryid, 'DELETE', '', 1, $addheaders, array('http', 'https'), 2);
			}
		}
	}
}
