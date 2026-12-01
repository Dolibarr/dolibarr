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
// The client is the bundled nusoap, which ships with Dolibarr and needs no PHP extension. The check is
// still kept, on the bundled client rather than on ext-soap: an incomplete or damaged installation would
// otherwise raise an Error that no handler here could turn into a message.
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

	$WS_DOL_URL_WSDL = "https://www1.gsis.gr/webtax2/wsgsis/RgWsPublic/RgWsPublicPort?WSDL";
	$WS_METHOD = 'rgWsPublicAfmMethod';

	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	$params = getSoapParams();
	$soapclient = new nusoap_client($WS_DOL_URL_WSDL, true, $params['proxy_host'], $params['proxy_port'], $params['proxy_login'], $params['proxy_password'], $params['connection_timeout'], $params['response_timeout']);

	$soapclient->soap_defencoding = 'utf-8';
	$soapclient->xml_encoding = 'utf-8';
	$soapclient->decode_utf8 = false;

	// WS-Security UsernameToken header expected by the GSIS service. nusoap takes it as an XML
	// string, where ext-soap took a SoapHeader object.
	$soapclient->setHeaders(
		'<wsse:Security xmlns:wsse="https://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd"><wsse:UsernameToken><wsse:Username>'
		.dol_escape_xml($username)
		.'</wsse:Username><wsse:Password>'
		.dol_escape_xml($password)
		.'</wsse:Password></wsse:UsernameToken></wsse:Security>'
	);

	// The parameters belong inside the input part: nusoap matches them against the WSDL part names and
	// drops any key that is not one, without an error.
	$result = $soapclient->call($WS_METHOD, array(
		'RgWsPublicInputRt_in' => array(
			'afmCalledBy' => $AFMcalledby,
			'afmCalledFor' => $AFMcalledfor,
		),
	));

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
