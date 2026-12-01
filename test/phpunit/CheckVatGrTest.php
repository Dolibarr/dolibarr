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
 *      \brief      Request built by checkVATGR() for the Greek VAT service
 *      \remarks    Needs neither a database nor network access
 */

// Nothing is defined or required at file scope: AllTests.php loads every test file in one process before
// any of them runs, so a constant defined or a library loaded here becomes global state for the whole
// suite. The docroot is computed where it is needed and nusoap is loaded in setUpBeforeClass().

/**
 * SOAP request built for the Greek VAT lookup.
 *
 * A local server serves the WSDL and records the POST body, so the assertions are on the request bytes.
 */
class CheckVatGrTest extends \PHPUnit\Framework\TestCase
{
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
	 * Start the server on a free port.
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

		$wsdl = (string) file_get_contents(dirname(__FILE__).'/fixtures/rgwspublic.wsdl');
		if ($wsdl === '' || file_put_contents(self::$dir.'/wsdl.xml', str_replace('__ENDPOINT__', self::endpoint(), $wsdl)) === false) {
			self::fail('cannot write the WSDL');
		}

		// -n: the router only uses core functions, and skipping the ini files makes the server start and
		// answer within milliseconds instead of loading every extension the host has enabled.
		// exec: proc_open runs a string command through /bin/sh, and exec replaces that shell with php so
		// proc_terminate() in tearDownAfterClass signals the server itself rather than a wrapper.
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
			// A server that outlives the test holds the port and the next run talks to it instead of its
			// own fixture, which fails in a way that points at the code under test.
			$deadline = microtime(true) + 5;
			while (microtime(true) < $deadline) {
				list($open) = self::quietCall(static function () {
					return fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);
				});
				if (!is_resource($open)) {
					break;
				}
				fclose($open);
				usleep(50000);
			}
		}
		foreach (array('wsdl.xml', 'request.xml', 'server.log') as $file) {
			if (file_exists(self::$dir.'/'.$file)) {
				unlink(self::$dir.'/'.$file);
			}
		}
		if (is_dir(self::$dir)) {
			rmdir(self::$dir);
		}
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
	 * Client pointed at the local server.
	 *
	 * @return nusoap_client
	 */
	private function client(): nusoap_client
	{
		$client = new nusoap_client('http://127.0.0.1:'.self::$port.'/wsdl', true);
		$client->soap_defencoding = 'utf-8';
		$client->xml_encoding = 'utf-8';
		$client->decode_utf8 = false;
		$client->setEndpoint(self::endpoint());

		return $client;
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
	 * Arguments must be present in the request body.
	 *
	 * The AFM is 090000045 (ΔΕΗ, Public Power Corporation), a published real example of a valid
	 * 9-digit Greek AFM.
	 *
	 * @source https://www.lookuptax.com/validate/greece/vat
	 * @return void
	 */
	public function testArgumentsAreSent(): void
	{
		$client = $this->client();
		$client->call('rgWsPublicAfmMethod', array(
			'RgWsPublicInputRt_in' => array(
				'afmCalledBy' => '090000045',
				'afmCalledFor' => '090000045',
			),
		));
		$this->assertSame('', (string) $client->getError());

		$request = $this->lastRequest();
		$this->assertStringContainsString('090000045', $request, 'afmCalledBy is not in the request');
	}

	/**
	 * Arguments must be inside the declared input part.
	 *
	 * @return void
	 */
	public function testArgumentsAreInsideTheInputPart(): void
	{
		$client = $this->client();
		$client->call('rgWsPublicAfmMethod', array(
			'RgWsPublicInputRt_in' => array(
				'afmCalledBy' => '999888777',
				'afmCalledFor' => '666555444',
			),
		));

		$request = $this->lastRequest();
		// assertSame(1|0, preg_match()) instead of the regex assertions, which exist only since PHPUnit
		// 9.1 while CI also runs 7.5 and 8; CodingPhpTest enforces this.
		$this->assertSame(1, preg_match('#<[a-zA-Z0-9]*:?RgWsPublicInputRt_in[^>]*>.+?afmCalledBy#s', $request));
		$this->assertSame(0, preg_match('#<[a-zA-Z0-9]*:?RgWsPublicInputRt_in\s*/>#', $request), 'The input part is empty');
	}

	/**
	 * A recorded error response from the live service is parsed, not treated as a transport failure.
	 *
	 * The fixture is the SOAP envelope captured from www1.gsis.gr on 2026-12-01 with a probe username:
	 * errorCode RG_WS_PUBLIC_TOKEN_USERNAME_NOT_AUTHENTICATED. It is an array, so checkVATGR() must return it
	 * rather than replace it, and the page must be able to read errorDescr.
	 *
	 * The service authenticates before it reads the payload, so a response about a specific AFM cannot be
	 * obtained without AADE credentials: the same error comes back for a valid AFM and a malformed one alike.
	 * The request-shape assertions above are what pin the payload.
	 *
	 * @return void
	 */
	public function testRecordedErrorResponseIsReturnedToTheCaller(): void
	{
		$this->replay('rgwspublic-response-error.xml');
		try {
			$client = $this->client();
			$result = $client->call('rgWsPublicAfmMethod', array(
				'RgWsPublicInputRt_in' => array('afmCalledBy' => '999999999', 'afmCalledFor' => '999999999'),
			));
		} finally {
			$this->stopReplay();
		}

		$this->assertFalse((bool) $client->fault, 'a business error is not a transport fault');
		$this->assertIsArray($result, 'checkVATGR() replaces a non-array result with an error, so an array is required');
		$this->assertArrayHasKey('pErrorRec_out', $result);
		$this->assertSame('RG_WS_PUBLIC_TOKEN_USERNAME_NOT_AUTHENTICATED', $result['pErrorRec_out']['errorCode']);
		$this->assertNotSame('', (string) $result['pErrorRec_out']['errorDescr'], 'the page displays errorDescr, it must be present');
		$this->assertIsNumeric($result['pCallSeqId_out'], 'the service returns a call sequence id');
		$this->assertArrayHasKey('RgWsPublicBasicRt_out', $result, 'the caller reads afm from this key');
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
			$result = $client->call('rgWsPublicAfmMethod', array(
				'RgWsPublicInputRt_in' => array('afmCalledBy' => '090000045', 'afmCalledFor' => '222222222'),
			));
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
	 * The same arguments through ext-soap, to compare both implementations.
	 *
	 * Skipped when the soap extension is absent, which is the case this lookup has to keep working in.
	 *
	 * @requires extension soap
	 * @return void
	 */
	public function testSoapExtensionSendsTheSameArguments(): void
	{
		$client = new \SoapClient('http://127.0.0.1:'.self::$port.'/wsdl', array(
			'trace' => true,
			'exceptions' => true,
			'connection_timeout' => 5,
		));
		// ext-soap maps a flat array onto the input part; nesting it produces xsi:nil elements instead.
		$client->rgWsPublicAfmMethod(array(
			'afmCalledBy' => '111222333',
			'afmCalledFor' => '444555666',
		));

		$request = $this->lastRequest();
		$this->assertStringContainsString('111222333', $request);
		$this->assertStringContainsString('444555666', $request);
	}

	/**
	 * Parameters outside the input part are dropped, which is the reported failure.
	 *
	 * @return void
	 */
	public function testArgumentsOutsideTheInputPartAreNotSent(): void
	{
		$client = $this->client();
		$client->call('rgWsPublicAfmMethod', array(
			'afmCalledBy' => '111222333',
			'afmCalledFor' => '444555666',
		));

		$request = $this->lastRequest();
		$this->assertStringNotContainsString('111222333', $request);
		$this->assertStringNotContainsString('444555666', $request);
	}

	/**
	 * checkVATGR() must pass the arguments inside the declared input part.
	 *
	 * The page script requires main.inc.php, so it cannot be included without a configured Dolibarr and the
	 * call cannot be observed any other way. This reads the source instead: it is the only assertion here
	 * that fails on the reported bug, because the tests above describe what nusoap does, not what
	 * checkVATGR() asks it to do.
	 *
	 * @return void
	 */
	public function testCheckVatGrCallUsesTheInputPart(): void
	{
		$source = file_get_contents(self::docroot().'/societe/checkvat/checkVatGr.php');
		$this->assertIsString($source);
		$pattern = '/->call\(\s*\$WS_METHOD\s*,\s*array\(\s*\'RgWsPublicInputRt_in\'\s*=>\s*array\(/s';
		$this->assertSame(1, preg_match($pattern, $source), 'checkVATGR() must pass the AFM numbers inside RgWsPublicInputRt_in, otherwise nusoap drops them');
	}

	/**
	 * The WS-Security header travels with the call, with credentials escaped once.
	 *
	 * @return void
	 */
	public function testWsSecurityHeaderIsSent(): void
	{
		$client = $this->client();
		$username = 'user&amp;name';
		$password = 'p&amp;ss';
		$client->setHeaders(implode('', array(
			'<wsse:Security xmlns:wsse="https://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">',
			'<wsse:UsernameToken><wsse:Username>',
			$username,
			'</wsse:Username><wsse:Password>',
			$password,
			'</wsse:Password></wsse:UsernameToken></wsse:Security>',
		)));
		$client->call('rgWsPublicAfmMethod', array(
			'RgWsPublicInputRt_in' => array('afmCalledBy' => '123', 'afmCalledFor' => '456'),
		));

		$request = $this->lastRequest();
		$this->assertStringContainsString('wsse:UsernameToken', $request);
		$this->assertStringContainsString('user&amp;name', $request);
		$this->assertStringNotContainsString('user&name', $request);
	}

	/**
	 * A failed call is reported through fault or getError(), never as an exception.
	 *
	 * @return void
	 */
	public function testUnreachableServiceIsReported(): void
	{
		$client = new nusoap_client('http://127.0.0.1:1/wsdl', true);
		$client->response_timeout = 2;
		$client->connection_timeout = 2;

		$result = $client->call('rgWsPublicAfmMethod', array(
			'RgWsPublicInputRt_in' => array('afmCalledBy' => '1', 'afmCalledFor' => '2'),
		));

		$failed = $client->fault || !is_array($result) || (string) $client->getError() !== '';
		$this->assertTrue($failed, 'A failed call must be detectable');
	}
}
