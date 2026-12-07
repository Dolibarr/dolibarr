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
 *      \file       test/phpunit/fixtures/checkvatgr-router.php
 *      \ingroup    test
 *      \brief      Router for `php -S`, used by CheckVatGrTest
 *
 * GET /wsdl returns the WSDL whose service address points back at this server.
 * POST /soap writes the request body to $CHECKVATGR_DIR/request.xml and returns a SOAP reply.
 */

$dir = getenv('CHECKVATGR_DIR');
if ($dir === false || $dir === '') {
	http_response_code(500);
	echo 'CHECKVATGR_DIR is not set';
	return;
}

$uri = isset($_SERVER['REQUEST_URI']) ? (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '/';

if ($uri === '/wsdl') {
	header('Content-Type: text/xml; charset=utf-8');
	readfile($dir.'/wsdl.xml');
	return;
}

if ($uri === '/soap') {
	file_put_contents($dir.'/request.xml', (string) file_get_contents('php://input'));
	header('Content-Type: text/xml; charset=utf-8');
	// A recorded response wins when present, so tests can replay bytes the real service produced.
	if (is_file($dir.'/response.xml')) {
		readfile($dir.'/response.xml');
		return;
	}
	echo <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <rgWsPublicAfmMethodResponse>
      <pCallSeqId_out>1</pCallSeqId_out>
      <pErrorRec_out><errorCode>0</errorCode></pErrorRec_out>
    </rgWsPublicAfmMethodResponse>
  </soap:Body>
</soap:Envelope>
XML;
	return;
}

http_response_code(404);
echo 'not found';
