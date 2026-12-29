<?php
/* Copyright (C) 2026       William Desportes  <williamdes@wdes.fr>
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
 *      \file       test/phpunit/CheckVatGrTest.php
 *      \ingroup    test
 *      \brief      SOAP request and response handling of the Greek VAT lookup
 *      \remarks    Needs neither a database nor network access
 */

// No define() or require at file scope: AllTests.php loads every test file in one process before any test
// runs, so both become global state for the suite.

/**
 * SOAP request and response handling of the Greek VAT lookup.
 *
 * A local server records the POST body, so the assertions are on the bytes that would be sent, and on the
 * parsed result of recorded responses.
 *
 * checkVatGr.php requires main.inc.php and cannot be included here. The tests call in the same non-WSDL
 * mode with the same input part; the function body is not executed.
 *
 * Not run on Windows: the server is started with a POSIX shell command, in a temp dir outside the open_basedir of Win CI.
 *
 * @group WindowsWaitingForFix
 */
class CheckVatGrTest extends \PHPUnit\Framework\TestCase
{
	/** Namespace of the service, as declared by its WSDL. */
	private const WS_NAMESPACE = 'http://gr/gsis/rgwspublic/RgWsPublic.wsdl';

	/** Namespace checkVATGR() must use for the WS-Security header. */
	private const WSSE_NAMESPACE = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

	/** @var resource|null */
	private static $server = null;

	/** @var int */
	private static $port = 0;

	/** @var string */
	private static $dir = '';

	/**
	 * Path to the Dolibarr htdocs directory.
	 *
	 * @return string
	 */
	private static function docroot(): string
	{
		return dirname(__FILE__).'/../../htdocs';
	}

	/**
	 * Run a callable with warnings captured.
	 *
	 * @param  callable $fn Callable
	 * @return array{0: mixed, 1: string} Result, last error message
	 */
	private static function quietCall(callable $fn): array
	{
		$error = '';
		set_error_handler(static function (int $no, string $message) use (&$error) {
			$error = $message;
			return true;
		});
		try {
			$result = $fn();
		} catch (Throwable $e) {
			$error = $e->getMessage();
			$result = false;
		} finally {
			restore_error_handler();
		}

		return array($result, $error);
	}

	/**
	 * Address of the local SOAP endpoint.
	 *
	 * @return string
	 */
	private static function endpoint(): string
	{
		return 'http://127.0.0.1:'.self::$port.'/soap';
	}

	/**
	 * Start the recording server.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		require_once self::docroot().'/includes/nusoap/lib/nusoap.php';

		self::$dir = sys_get_temp_dir().'/dolibarr-checkvatgr-'.getmypid().'-'.bin2hex(random_bytes(4));
		if (!mkdir(self::$dir, 0700)) {
			self::fail('cannot create '.self::$dir);
		}

		$probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
		if ($probe === false) {
			self::fail('cannot allocate a port: '.$errstr);
		}
		$name = (string) stream_socket_get_name($probe, false);
		self::$port = (int) substr($name, strrpos($name, ':') + 1);
		fclose($probe);

		// exec replaces the /bin/sh wrapper so proc_terminate() signals the server. -n skips the ini files:
		// the router only uses core functions.
		$command = 'CHECKVATGR_DIR='.escapeshellarg(self::$dir).' exec '
			.escapeshellarg(PHP_BINARY).' -n -S 127.0.0.1:'.self::$port.' '
			.escapeshellarg(dirname(__FILE__).'/fixtures/checkvatgr-router.php');
		$descriptors = array(
			0 => array('pipe', 'r'),
			1 => array('file', self::$dir.'/server.log', 'a'),
			2 => array('file', self::$dir.'/server.log', 'a'),
		);
		self::$server = proc_open($command, $descriptors, $pipes);
		if (!is_resource(self::$server)) {
			self::fail('cannot start the server');
		}

		$deadline = microtime(true) + 10;
		while (microtime(true) < $deadline) {
			list($socket) = self::quietCall(static function () {
				return fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.2);
			});
			if (is_resource($socket)) {
				fclose($socket);
				break;
			}
			usleep(50000);
		}
	}

	/**
	 * Stop the server and remove its files.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void
	{
		if (is_resource(self::$server)) {
			proc_terminate(self::$server);
			proc_close(self::$server);
		}
		// A closed resource breaks the static attributes backup of later tests (ModulesTest)
		self::$server = null;
		foreach (array('request.xml', 'response.xml', 'server.log') as $file) {
			if (file_exists(self::$dir.'/'.$file)) {
				unlink(self::$dir.'/'.$file);
			}
		}
		if (is_dir(self::$dir)) {
			rmdir(self::$dir);
		}
	}

	/**
	 * Input part of the request, built the way checkVatGr.php builds it.
	 *
	 * @param  string $calledBy  AFM of the company the lookup is made by
	 * @param  string $calledFor AFM being looked up
	 * @return string
	 */
	private function inputPayload(string $calledBy, string $calledFor): string
	{
		$rg = 'xmlns:rg="'.self::WS_NAMESPACE.'"';

		return implode('', array(
			'<RgWsPublicInputRt_in '.$rg.'>',
			'<rg:afmCalledBy>'.htmlspecialchars($calledBy, ENT_QUOTES, 'UTF-8').'</rg:afmCalledBy>',
			'<rg:afmCalledFor>'.htmlspecialchars($calledFor, ENT_QUOTES, 'UTF-8').'</rg:afmCalledFor>',
			'</RgWsPublicInputRt_in>',
		));
	}

	/**
	 * Client in non-WSDL mode, as checkVATGR() uses it.
	 *
	 * @return nusoap_client
	 */
	private function client()
	{
		$client = new nusoap_client(self::endpoint(), false);
		$client->soap_defencoding = 'utf-8';
		$client->xml_encoding = 'utf-8';
		$client->decode_utf8 = false;

		return $client;
	}

	/**
	 * Send the lookup request and return the body the server received.
	 *
	 * @param  string $header WS-Security header XML, or '' for none
	 * @return string
	 */
	private function send(string $header = ''): string
	{
		$client = $this->client();
		if ($header !== '') {
			$client->setHeaders($header);
		}
		$client->call(
			'rgWsPublicAfmMethod',
			$this->inputPayload('090000045', '222222222'),
			self::WS_NAMESPACE,
			self::WS_NAMESPACE.'/rgWsPublicAfmMethod',
			false,
			null,
			'rpc',
			'literal'
		);

		return $this->lastRequest();
	}

	/**
	 * Body of the last request received by the server.
	 *
	 * @return string
	 */
	private function lastRequest(): string
	{
		$file = self::$dir.'/request.xml';
		$this->assertFileExists($file, 'No request was received');
		$body = (string) file_get_contents($file);
		unlink($file);

		return $body;
	}

	/**
	 * Serve a recorded response for the next call.
	 *
	 * @param  string $fixture File name under fixtures/
	 * @return void
	 */
	private function replay(string $fixture): void
	{
		$file = dirname(__FILE__).'/fixtures/'.$fixture;
		$this->assertFileExists($file);
		copy($file, self::$dir.'/response.xml');
	}

	/**
	 * Remove the recorded response so later calls get the default reply.
	 *
	 * @return void
	 */
	private function stopReplay(): void
	{
		if (file_exists(self::$dir.'/response.xml')) {
			unlink(self::$dir.'/response.xml');
		}
	}

	/**
	 * The request must be well-formed XML.
	 *
	 * A malformed envelope is rejected as a whole.
	 *
	 * @return void
	 */
	public function testRequestIsWellFormedXml(): void
	{
		$request = $this->send();

		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($request), 'the request is not well-formed XML');
	}

	/**
	 * The AFM elements must be qualified in the namespace the WSDL declares.
	 *
	 * The schema sets elementFormDefault="qualified": an element in the default namespace only is not the
	 * element it declares, and the service sees no input parameters. Presence of the digits is not enough.
	 *
	 * @return void
	 */
	public function testAfmElementsAreQualifiedInTheServiceNamespace(): void
	{
		$request = $this->send();

		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($request));

		$found = array();
		foreach ($document->getElementsByTagName('*') as $element) {
			if (in_array($element->localName, array('afmCalledBy', 'afmCalledFor'), true)) {
				$found[$element->localName] = array($element->namespaceURI, $element->textContent);
			}
		}

		$this->assertArrayHasKey('afmCalledBy', $found, 'afmCalledBy is missing from the request');
		$this->assertArrayHasKey('afmCalledFor', $found, 'afmCalledFor is missing from the request');
		$this->assertSame(self::WS_NAMESPACE, $found['afmCalledBy'][0], 'afmCalledBy must be in the service namespace');
		$this->assertSame(self::WS_NAMESPACE, $found['afmCalledFor'][0], 'afmCalledFor must be in the service namespace');
		$this->assertSame('090000045', trim($found['afmCalledBy'][1]));
		$this->assertSame('222222222', trim($found['afmCalledFor'][1]));
	}

	/**
	 * The WS-Security header must use the http:// form of the oasis namespace.
	 *
	 * https:// is a different namespace, so a service matching the declared one ignores the header.
	 *
	 * @return void
	 */
	public function testWsSecurityHeaderUsesTheHttpNamespace(): void
	{
		$request = $this->send(implode('', array(
			'<wsse:Security xmlns:wsse="'.self::WSSE_NAMESPACE.'">',
			'<wsse:UsernameToken><wsse:Username>user</wsse:Username>',
			'<wsse:Password>secret</wsse:Password></wsse:UsernameToken>',
			'</wsse:Security>',
		)));

		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($request), 'the request carrying the header is not well-formed');

		$security = null;
		foreach ($document->getElementsByTagName('*') as $element) {
			if ($element->localName === 'Security') {
				$security = $element;
				break;
			}
		}

		$this->assertNotNull($security, 'the WS-Security header was not attached to the request');
		$this->assertSame(self::WSSE_NAMESPACE, $security->namespaceURI, 'the security header must be in the http:// oasis namespace');
		$this->assertStringContainsString('wsse:UsernameToken', $request);
		$this->assertStringNotContainsString('https://docs.oasis-open.org', $request, 'the https:// form is a different namespace, ignored by the service');
	}

	/**
	 * A recorded successful response is parsed into what the page reads.
	 *
	 * Fixture: https://github.com/marios88/php-gsis/blob/0.3.1/tests/Fixtures/responses/rgwspublic-success.xml
	 * (MIT, Copyright (c) 2019 Marios Kaintatzis, see fixtures/README.md). It is a reply for AFM 222222222,
	 * so the assertions are on the fields card.php reads and on the error block being nil.
	 *
	 * @return void
	 */
	public function testRecordedSuccessResponseIsParsed(): void
	{
		$this->replay('rgwspublic-response-success.xml');
		try {
			$client = $this->client();
			$result = $client->call(
				'rgWsPublicAfmMethod',
				$this->inputPayload('090000045', '222222222'),
				self::WS_NAMESPACE,
				self::WS_NAMESPACE.'/rgWsPublicAfmMethod',
				false,
				null,
				'rpc',
				'literal'
			);
		} finally {
			$this->stopReplay();
		}

		$this->assertFalse((bool) $client->fault);
		$this->assertIsArray($result);
		$this->assertSame('222222222', trim((string) $result['RgWsPublicBasicRt_out']['afm']));
		$this->assertNotSame('', trim((string) $result['RgWsPublicBasicRt_out']['onomasia']));
		$this->assertNull($result['pErrorRec_out']['errorCode'], 'a successful reply carries no errorCode');
		$this->assertIsNumeric($result['pCallSeqId_out']);
		$this->assertNotEmpty($result['arrayOfRgWsPublicFirmActRt_out']);
	}

	/**
	 * A recorded error response is returned to the caller, not treated as a transport failure.
	 *
	 * The fixture is the envelope captured from www1.gsis.gr on 2026-12-01 with a probe username:
	 * errorCode RG_WS_PUBLIC_TOKEN_USERNAME_NOT_AUTHENTICATED. It is an array, so checkVATGR() must return
	 * it rather than replace it, and the page must be able to read errorDescr.
	 *
	 * @return void
	 */
	public function testRecordedErrorResponseIsReturnedToTheCaller(): void
	{
		$this->replay('rgwspublic-response-error.xml');
		try {
			$client = $this->client();
			$result = $client->call(
				'rgWsPublicAfmMethod',
				$this->inputPayload('999999999', '999999999'),
				self::WS_NAMESPACE,
				self::WS_NAMESPACE.'/rgWsPublicAfmMethod',
				false,
				null,
				'rpc',
				'literal'
			);
		} finally {
			$this->stopReplay();
		}

		$this->assertFalse((bool) $client->fault, 'a business error is not a transport fault');
		$this->assertIsArray($result, 'checkVATGR() replaces a non-array result with an error, so an array is required');
		$this->assertArrayHasKey('pErrorRec_out', $result);
		$this->assertSame('RG_WS_PUBLIC_TOKEN_USERNAME_NOT_AUTHENTICATED', $result['pErrorRec_out']['errorCode']);
		$this->assertNotSame('', (string) $result['pErrorRec_out']['errorDescr'], 'the page displays errorDescr, it must be present');
	}

	/**
	 * A failed call is reported through fault or getError(), never as an exception.
	 *
	 * nusoap does not throw; checkVATGR() relies on that to return an error instead of a 500.
	 *
	 * @return void
	 */
	public function testUnreachableServiceIsReported(): void
	{
		$client = new nusoap_client('http://127.0.0.1:1/soap', false);
		$client->response_timeout = 2;
		$client->connection_timeout = 2;

		$result = $client->call('rgWsPublicAfmMethod', $this->inputPayload('1', '2'), self::WS_NAMESPACE, '', false, false, 'rpc', 'literal');

		$failed = $client->fault || !is_array($result) || (string) $client->getError() !== '';
		$this->assertTrue($failed, 'a failed call must be detectable');
	}
}
