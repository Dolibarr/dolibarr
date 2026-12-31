<?php
/* Copyright (C) 2026		Guenter Lukas			<gl@gl.co.at>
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
 *	\file       htdocs/core/lib/passkey.lib.php
 * 	\ingroup	core
 *	\brief      Library of functions for the passkey (WebAuthn) authentication mode
 */


/**
 * Return if the server can verify passkeys (PHP version and extensions required by the WebAuthn library)
 *
 * @return	bool
 */
function passkeyIsAvailable()
{
	return (PHP_VERSION_ID >= 80000 && extension_loaded('openssl'));
}

/**
 * Return if the authentication mode 'passkey' is enabled into $dolibarr_main_authentication and can be used
 *
 * @return	bool
 */
function passkeyIsEnabled()
{
	global $conf;

	$authentication = defined('MAIN_AUTHENTICATION_MODE') ? constant('MAIN_AUTHENTICATION_MODE') : (empty($conf->file->main_authentication) ? '' : $conf->file->main_authentication);

	return (in_array('passkey', array_map('trim', explode(',', $authentication))) && passkeyIsAvailable());
}

/**
 * Return if a user can log in with a passkey: the authentication mode 'passkey' is enabled and the user has at least one passkey.
 * A login with a passkey is a two-factor authentication (the device, and its biometrics or PIN), so such a user fulfills
 * the two-factor authentication required by the security setup (see dolTotpMustEnroll() and dolTotpStartSecondFactor()).
 *
 * @param	DoliDB	$db			Database handler
 * @param	int		$fk_user	Id of the user
 * @return	bool				False also if the passkeys can't be counted, so the user is asked for a TOTP instead
 */
function passkeyUserHasPasskey($db, $fk_user)
{
	if (!passkeyIsEnabled() || empty($fk_user)) {
		return false;
	}

	require_once DOL_DOCUMENT_ROOT.'/user/class/userpasskey.class.php';
	$passkeystatic = new UserPasskey($db);

	return ($passkeystatic->countForUser($fk_user) > 0);
}

/**
 * Return the entity a login with a passkey is done in: the entity chosen on the login page, if any. When the login page
 * sends none (entity selector hidden by the module multicompany), the entity of the owner of the passkey outside the
 * transverse mode of multicompany, as his login is only found there. In transverse mode, the current entity if the
 * owner is a member of one of its groups, else the first active entity (not a template) where he is a member of a group, like
 * the login with a password of the module multicompany does. Otherwise the current entity.
 *
 * @param	DoliDB	$db				Database handler
 * @param	User	$owner			Owner of the passkey
 * @param	int		$postedentity	Entity sent by the login page, 0 if none
 * @return	int						Entity to log in
 */
function passkeyGetLoginEntity($db, $owner, $postedentity)
{
	global $conf;

	$currententity = (!empty($conf->entity) ? (int) $conf->entity : 1);

	if ($postedentity > 0) {
		return (int) $postedentity;
	}
	if (!isModEnabled('multicompany') || empty($owner->entity)) {
		return $currententity;
	}
	if (!getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
		return (int) $owner->entity;
	}

	if (!empty($owner->id)) {
		$sql = "SELECT DISTINCT uu.entity FROM ".$db->prefix()."usergroup_user as uu";
		$sql .= " INNER JOIN ".$db->prefix()."entity as e ON e.rowid = uu.entity AND e.visible < 2 AND e.active = 1";
		$sql .= " WHERE uu.fk_user = ".((int) $owner->id);
		$sql .= " ORDER BY uu.entity";
		$resql = $db->query($sql);
		if ($resql) {
			$entities = array();
			while ($obj = $db->fetch_object($resql)) {
				$entities[] = (int) $obj->entity;
			}
			$db->free($resql);
			if (!empty($entities) && !in_array($currententity, $entities)) {
				return $entities[0];
			}
		}
	}

	return $currententity;
}

/**
 * Return the origin (scheme://host[:port]) the browser must report in the WebAuthn client data.
 * It is built from $dolibarr_main_url_root of the conf.php file and not from the HTTP request,
 * so it is the public URL even when Dolibarr runs behind a reverse proxy.
 *
 * @return	string		Origin, '' if it can't be found
 */
function passkeyGetOrigin()
{
	global $conf;

	$urlroot = trim(empty($conf->file->dol_main_url_root) ? '' : $conf->file->dol_main_url_root);
	if (!empty($conf->file->main_force_https)) {
		$urlroot = preg_replace('/^http:/i', 'https:', $urlroot);
	}

	$scheme = strtolower((string) parse_url($urlroot, PHP_URL_SCHEME));
	$host = strtolower((string) parse_url($urlroot, PHP_URL_HOST));
	$port = parse_url($urlroot, PHP_URL_PORT);
	if (!in_array($scheme, array('http', 'https')) || $host === '') {
		return '';
	}

	return $scheme.'://'.$host.($port ? ':'.((int) $port) : '');
}

/**
 * Return the WebAuthn relying party ID: the domain the passkeys are bound to.
 * It is the host of $dolibarr_main_url_root, or the value of MAIN_AUTHENTICATION_PASSKEY_RPID
 * (a parent domain of this host, to share passkeys between several instances).
 *
 * @return	string		Relying party ID, '' if it can't be found
 */
function passkeyGetRpId()
{
	$rpid = strtolower(trim(getDolGlobalString('MAIN_AUTHENTICATION_PASSKEY_RPID')));
	if ($rpid !== '') {
		return $rpid;
	}

	return strtolower((string) parse_url(passkeyGetOrigin(), PHP_URL_HOST));
}

/**
 * Return the reason why passkeys can't be used with the current setup
 *
 * @return	string		Translated error message, '' if the setup is correct
 */
function passkeyCheckSetup()
{
	global $langs;

	$langs->load("users");

	if (!passkeyIsAvailable()) {
		return $langs->trans("PasskeyErrorPHPRequirements", '8.0', 'openssl');
	}

	$origin = passkeyGetOrigin();
	$rpid = passkeyGetRpId();
	if ($origin === '' || $rpid === '') {
		return $langs->trans("PasskeyErrorBadUrlRoot");
	}

	$host = (string) parse_url($origin, PHP_URL_HOST);
	// WebAuthn refuses an IP address as relying party ID: browsers fail with "This is an invalid domain"
	foreach (array($host, $rpid) as $domain) {
		if (filter_var(trim($domain, '[]'), FILTER_VALIDATE_IP) !== false) {
			return $langs->trans("PasskeyErrorIpAddress", $domain);
		}
	}
	if (strpos($origin, 'https://') !== 0 && $host !== 'localhost') {
		return $langs->trans("PasskeyErrorHttpsRequired");
	}
	if ($host !== $rpid && substr($host, -strlen('.'.$rpid)) !== '.'.$rpid) {
		return $langs->trans("PasskeyErrorBadRpId", $rpid, $host);
	}

	return '';
}

/**
 * Return a WebAuthn server object for the current instance
 *
 * @return	\ReportUri\Passkeys\WebAuthn
 * @throws	\ReportUri\Passkeys\WebAuthnException
 */
function passkeyGetServer()
{
	global $mysoc;

	require_once DOL_DOCUMENT_ROOT.'/includes/report-uri/passkeys-php/src/WebAuthn.php';

	$rpname = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : 'Dolibarr';

	// true = binary values are exchanged with the browser as base64url strings
	return new \ReportUri\Passkeys\WebAuthn($rpname, passkeyGetRpId(), true);
}

/**
 * Check that the origin reported by the browser is exactly the expected origin.
 * The WebAuthn library also accepts subdomains of the relying party ID, this is stricter.
 *
 * @param	string	$clientdatajson		Client data JSON (binary string) returned by the browser
 * @return	bool
 */
function passkeyCheckClientOrigin($clientdatajson)
{
	$clientdata = json_decode($clientdatajson);
	if (!is_object($clientdata) || empty($clientdata->origin) || !is_string($clientdata->origin)) {
		return false;
	}

	$expectedorigin = passkeyGetOrigin();

	return ($expectedorigin !== '' && strtolower(rtrim($clientdata->origin, '/')) === $expectedorigin);
}

/**
 * Decode a base64url string sent by the browser
 *
 * @param	string	$data		Base64url encoded string
 * @return	string				Binary string, '' if invalid
 */
function passkeyBase64UrlDecode($data)
{
	if (!is_string($data) || $data === '' || !preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $data)) {
		return '';
	}
	$result = base64_decode(strtr($data, '-_', '+/'), true);

	return ($result === false ? '' : $result);
}
