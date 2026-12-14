<?php
/* Copyright (C) 2016       Spiros Ioannou
 * Copyright (C) 2017       Marios Kaintatzis
 * Copyright (C) 2023       Nick Fragoulis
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
 */

/**
 *  \file       htdocs/societe/checkvat/checkVatGr.php
 *  \ingroup    societe
 *  \brief      Request VAT details from the Greek Ministry of Finance GSIS SOAP web service
 */

require "../../main.inc.php";
require_once NUSOAP_PATH.'/nusoap.php';

/**
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('errors'));

if (!$user->hasRight('societe', 'creer')) {
	accessforbidden();
}

$username = getDolGlobalString('AADE_WEBSERVICE_USER'); // Get username from request
$password = getDolGlobalString('AADE_WEBSERVICE_KEY'); // Get password from request
$myafm = preg_replace('/\D/', '', getDolGlobalString('MAIN_INFO_TVAINTRA')); // Get Vat from request after removing non-digit characters
$afm = preg_replace('/\D/', '', GETPOST('afm', 'alphanohtml')); // Get client Vat from request

// Make call to check VAT for Greek client
// The client is the bundled nusoap, which needs no PHP extension. The check guards an incomplete
// installation, which would otherwise raise an Error no handler here turns into a message.
if (!class_exists('nusoap_client')) {
	dol_syslog("checkVatGr.php: the bundled nusoap client is not available", LOG_ERR);
	$result = checkVATGRError(dol_string_nohtmltag($langs->transnoentitiesnoconv('ErrorServiceUnavailableTryLater')));
} else {
	$result = checkVATGR($username, $password, $myafm, $afm);
}

top_httphead('application/json');
echo json_encode($result); // Encode the result as JSON and output

/**
 * Build an error answer with the same structure as the web service, so the caller displays the message
 *
 * @param	string					$message	Error message
 * @return	array<string,mixed>
 */
function checkVATGRError(string $message): array
{
	return array(
		'RgWsPublicBasicRt_out' => array('afm' => null),
		'pErrorRec_out' => array('errorDescr' => $message),
	);
}

/**
* Request VAT details
* @param 	string 	$username 			Company AADE username
* @param 	string 	$password 			Company AADE password
* @param 	string 	$AFMcalledby 		Company vat number
* @param 	string 	$AFMcalledfor 		Client vat number
* @return   array<string,mixed>		Response of the web service, or the error array built by checkVATGRError()
*/
function checkVATGR($username, $password, $AFMcalledby, $AFMcalledfor)
{
	global $langs;

	$WS_DOL_URL = "https://www1.gsis.gr/webtax2/wsgsis/RgWsPublic/RgWsPublicPort";
	$WS_NAMESPACE = 'http://gr/gsis/rgwspublic/RgWsPublic.wsdl';
	$WS_METHOD = 'rgWsPublicAfmMethod';

	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	$params = getSoapParams();
	// Non-WSDL mode: the body is built below because nusoap's WSDL serializer does not qualify the child
	// elements the schema declares with elementFormDefault="qualified", and the service rejects the call.
	$soapclient = new nusoap_client($WS_DOL_URL, false, $params['proxy_host'], $params['proxy_port'], $params['proxy_login'], $params['proxy_password'], $params['connection_timeout'], $params['response_timeout']);

	$soapclient->soap_defencoding = 'utf-8';
	$soapclient->xml_encoding = 'utf-8';
	$soapclient->decode_utf8 = false;

	// WS-Security UsernameToken header expected by the GSIS service. nusoap takes it as an XML
	// string, where ext-soap took a SoapHeader object. The namespace is an identifier, not a URL:
	// it must stay http:// exactly as published by OASIS, or the service ignores the header.
	$soapclient->setHeaders(
		'<wsse:Security xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd"><wsse:UsernameToken><wsse:Username>'
		.dol_escape_xml($username)
		.'</wsse:Username><wsse:Password>'
		.dol_escape_xml($password)
		.'</wsse:Password></wsse:UsernameToken></wsse:Security>'
	);

	// rgWsPublicAfmMethod is rpc/literal. The part accessors (RgWsPublicInputRt_in, ...) are unqualified,
	// their children are qualified in the service namespace. The in/out parts are sent empty, as in the
	// GSIS reference request. nusoap wraps this payload in the rgWsPublicAfmMethod element.
	$rg = 'xmlns:rg="'.$WS_NAMESPACE.'"';
	// Built as a list rather than a chain of literals: phpcs rejects concatenating two string literals,
	// and almost every line here is one. implode() keeps each element visible on its own line.
	$body = implode('', array(
		'<RgWsPublicInputRt_in '.$rg.'>',
		'<rg:afmCalledBy>'.dol_escape_xml($AFMcalledby).'</rg:afmCalledBy>',
		'<rg:afmCalledFor>'.dol_escape_xml($AFMcalledfor).'</rg:afmCalledFor>',
		'</RgWsPublicInputRt_in>',
		'<RgWsPublicBasicRt_out '.$rg.'>',
		'<rg:afm xsi:nil="true"/><rg:stopDate xsi:nil="true"/><rg:postalAddressNo xsi:nil="true"/>',
		'<rg:doyDescr xsi:nil="true"/><rg:doy xsi:nil="true"/><rg:onomasia xsi:nil="true"/>',
		'<rg:legalStatusDescr xsi:nil="true"/><rg:registDate xsi:nil="true"/><rg:deactivationFlag xsi:nil="true"/>',
		'<rg:deactivationFlagDescr xsi:nil="true"/><rg:postalAddress xsi:nil="true"/><rg:firmFlagDescr xsi:nil="true"/>',
		'<rg:commerTitle xsi:nil="true"/><rg:postalAreaDescription xsi:nil="true"/><rg:INiFlagDescr xsi:nil="true"/>',
		'<rg:postalZipCode xsi:nil="true"/>',
		'</RgWsPublicBasicRt_out>',
		'<arrayOfRgWsPublicFirmActRt_out/>',
		'<pCallSeqId_out>0</pCallSeqId_out>',
		'<pErrorRec_out '.$rg.'>',
		'<rg:errorDescr xsi:nil="true"/><rg:errorCode xsi:nil="true"/>',
		'</pErrorRec_out>',
	));

	$result = $soapclient->call($WS_METHOD, $body, $WS_NAMESPACE, $WS_NAMESPACE.'/'.$WS_METHOD, false, false, 'rpc', 'literal');

	dol_syslog("checkVatGr.php: GSIS response: ".$soapclient->responseData, LOG_DEBUG);

	// nusoap does not throw: it reports the failure in fault and getError()
	if ($soapclient->fault || !is_array($result)) {
		$errorstring = $soapclient->getError();
		if (empty($errorstring)) {
			$errorstring = 'Unknown error';
		}
		dol_syslog("checkVatGr.php: call to the GSIS web service failed: ".$errorstring, LOG_ERR);
		return checkVATGRError($langs->transnoentitiesnoconv('ErrorServiceUnavailableTryLater'));
	}

	return $result;
}
