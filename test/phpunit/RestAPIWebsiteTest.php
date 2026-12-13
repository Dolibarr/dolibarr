<?php
/* Copyright (C) 2026		Tanguy Chénier			<22911157+tanguychenier@users.noreply.github.com>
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
 *      \file       test/phpunit/RestAPIWebsiteTest.php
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
class RestAPIWebsiteTest extends AbstractRestAPITest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('website'), 'module website must be enabled');
		parent::setUpBeforeClass();
	}

	/**
	 *
	 * @param string		$endpoint 	Endpoint - "websites/pages/id"
	 * @param string		$test_title	Text to be added to output
	 * @param 'GET'|'POST'|'PUT'	$method		Call Method
	 * @param mixed			$data		Data that will be JSON encoded (POST/PUT) or sent as query params (GET)
	 * @param int			$expected_error	Expected error code
	 *
	 * @return mixed	Decoded JSON value returned by the service
	 */
	private function getUrl($endpoint, $test_title = "", $method = "GET", $data = null, $expected_error = 0)
	{
		$params = '';
		$body = '';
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
	 * Check that the call answers 404 because of the page id, and not because the page found is in another website
	 *
	 * @param string		$endpoint 	Endpoint - "websites/id/pages/pageid"
	 * @param string		$test_title	Text to be added to output
	 * @param 'GET'|'PUT'	$method		Call Method
	 * @param mixed			$data		Data that will be JSON encoded (PUT)
	 *
	 * @return void
	 */
	private function checkPageNotFound($endpoint, $test_title, $method = "GET", $data = null)
	{
		$result = $this->getUrl($endpoint, $test_title, $method, $data, 404);

		$this->assertStringEndsWith('Page not found', $result['content']['error']['message'] ?? '', $test_title." The page id must be the reason of the 404");
	}

	/**
	 * testRestWebsitePageByIdZeroIsSpecimen
	 *
	 * @return void
	 */
	public function testRestWebsitePageByIdZeroIsSpecimen()
	{
		$test = "Get page with id 0";

		$result = $this->getUrl('websites/pages/0', $test, 'GET');

		$this->assertEquals(1, $result['content']['specimen'], $test." should return a specimen");
		$this->assertEquals('specimen', $result['content']['pageurl'], $test." should return a specimen");
	}

	/**
	 * testRestWebsitePageCreate
	 *
	 * @return array{websiteid:int,pageid:int,title:string}	Ids of the website and of the page created, title of the page
	 */
	public function testRestWebsitePageCreate()
	{
		global $db, $user;

		$test = "Create a page";

		$result = $this->getUrl('websites', $test, 'GET', array('sortfield' => 't.rowid', 'sortorder' => 'ASC', 'limit' => 1));
		$websiteid = (int) ($result['content'][0]['id'] ?? 0);
		if (empty($websiteid)) {
			// The database can be without any website (like the one migrated from an old dump), so create one to test the pages on
			require_once DOL_DOCUMENT_ROOT.'/website/class/website.class.php';
			$website = new Website($db);
			$website->ref = 'restapiwebsitetest-'.mt_rand(1, 999999);
			$website->title = 'Website of RestAPIWebsiteTest';
			$website->lang = 'en';
			// The API server reads the website with its own connection, so it must be committed out of the transaction of the test class
			$db->commit();
			$websiteid = $website->create($user);
			$db->begin();
			$this->assertGreaterThan(0, $websiteid, $test." At least one website is required and the creation failed: ".$website->errorsToString());
		}

		$title = 'Page of RestAPIWebsiteTest';
		$data = array(
			'pageurl' => 'restapiwebsitetest-'.mt_rand(),
			'title' => $title,
		);
		$result = $this->getUrl('websites/'.$websiteid.'/pages', $test, 'POST', $data);

		$this->assertTrue(is_int($result['content']), $test." Result data is expected to be integer");
		$this->assertGreaterThan(0, $result['content'], $test." Id returned is not > 0");

		return array('websiteid' => $websiteid, 'pageid' => $result['content'], 'title' => $title);
	}

	/**
	 * testRestWebsitePageByNegativeIdIsNotFound
	 *
	 * @depends testRestWebsitePageCreate
	 *
	 * @param array{websiteid:int,pageid:int,title:string} $page Website and page created
	 * @return void
	 */
	public function testRestWebsitePageByNegativeIdIsNotFound($page)
	{
		$test = "Get page with a negative id";

		$this->checkPageNotFound('websites/pages/-1', $test, 'GET');
	}

	/**
	 * testRestWebsitePageOfWebsiteByIdZeroOrNegativeIsNotFound
	 *
	 * @depends testRestWebsitePageCreate
	 *
	 * @param array{websiteid:int,pageid:int,title:string} $page Website and page created
	 * @return void
	 */
	public function testRestWebsitePageOfWebsiteByIdZeroOrNegativeIsNotFound($page)
	{
		$test = "Get page of a website with page id 0";
		$this->checkPageNotFound('websites/'.$page['websiteid'].'/pages/0', $test, 'GET');

		$test = "Get page of a website with a negative page id";
		$this->checkPageNotFound('websites/'.$page['websiteid'].'/pages/-1', $test, 'GET');
	}

	/**
	 * testRestWebsitePutPageByIdZeroOrNegativeIsNotFound
	 *
	 * @depends testRestWebsitePageCreate
	 *
	 * @param array{websiteid:int,pageid:int,title:string} $page Website and page created
	 * @return void
	 */
	public function testRestWebsitePutPageByIdZeroOrNegativeIsNotFound($page)
	{
		$test = "Update page of a website with page id 0";
		$this->checkPageNotFound('websites/'.$page['websiteid'].'/pages/0', $test, 'PUT', array('title' => 'Updated through page id 0'));

		$test = "Update page of a website with a negative page id";
		$this->checkPageNotFound('websites/'.$page['websiteid'].'/pages/-1', $test, 'PUT', array('title' => 'Updated through a negative page id'));

		$test = "Get the page created after the updates";
		$result = $this->getUrl('websites/'.$page['websiteid'].'/pages/'.$page['pageid'], $test, 'GET');
		$this->assertEquals($page['title'], $result['content']['title'], $test." The title of the page must not have changed");
	}
}
