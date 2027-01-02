<?php
/* Copyright (C) 2018	Destailleur Laurent	<eldy@users.sourceforge.net>
 * Copyright (C) 2019	Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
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
 *
 * You can test with the WebDav client cadaver:
 * cadaver http://myurl/dav/fileserver.php
 */

/**
 *      \file       htdocs/dav/fileserver.php
 *      \ingroup    dav
 *      \brief      Server DAV
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1'); // If there is no menu to show
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1'); // If we don't need to load the html.form.class.php
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOLOGIN')) {
	define("NOLOGIN", 1); // This means this output page does not require to be logged.
}
if (!defined('NOCSRFCHECK')) {
	define("NOCSRFCHECK", 1); // We accept to go on this page from external web site.
}

require "../main.inc.php";
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/dav/dav.class.php';
require_once DOL_DOCUMENT_ROOT.'/dav/dav.lib.php';

require_once DOL_DOCUMENT_ROOT.'/includes/sabre/autoload.php';
//require_once DOL_DOCUMENT_ROOT.'/includes/autoload.php';

$user = new User($db);
if (isset($_SERVER['PHP_AUTH_USER']) && $_SERVER['PHP_AUTH_USER'] != '') {
	$user->fetch(0, $_SERVER['PHP_AUTH_USER']);
	$user->loadRights();
}

// Load translation files required by the page
$langs->loadLangs(array("main", "other"));


if (empty($conf->dav->enabled)) {
	accessforbidden();
}

// Restrict API to some IPs
if (getDolGlobalString('DAV_RESTRICT_ON_IP')) {
	$allowedip = explode(' ', getDolGlobalString('DAV_RESTRICT_ON_IP'));
	$ipremote = getUserRemoteIP(1);	// Trusted mode so the IP can not be forged by a X-Forwarded-For header
	if (!in_array($ipremote, $allowedip)) {
		dol_syslog('Remote ip is '.$ipremote.', not into list ' . getDolGlobalString('DAV_RESTRICT_ON_IP'));
		print 'DAV not allowed from the IP '.$ipremote;
		header('HTTP/1.1 503 DAV not allowed from your IP '.$ipremote);
		exit(0);
	}
}


$entity = (GETPOSTINT('entity') ? GETPOSTINT('entity') : (!empty($conf->entity) ? $conf->entity : 1));

// settings
$publicDir = DOL_DATA_ROOT.'/dav/public';
$privateDir = DOL_DATA_ROOT.'/dav/private';
$ecmDir = DOL_DATA_ROOT.'/ecm';
$tmpDir = DOL_DATA_ROOT.'/ecm/temp';
if (isModEnabled('dav')) {
	$publicDir = $conf->dav->multidir_output[$entity].'/public';
	$privateDir = $conf->dav->multidir_output[$entity].'/private';
}
if (isModEnabled('ecm')) {
	$ecmDir = $conf->ecm->multidir_output[$entity];
	$tmpDir = $conf->ecm->multidir_output[$entity]; // We need root dir, not a dir that can be deleted, so we use multidir_output
}
//var_dump($tmpDir);mkdir($tmpDir);exit;


// Authentication callback function
$authBackend = new \Sabre\DAV\Auth\Backend\BasicCallBack(
	/**
	 * @param string	$username	Username to validate as a login
	 * @param string	$password	Password to validate for $username
	 * @return bool					True if login ok, false if not
	 */
	static function ($username, $password) {
		global $user, $conf, $db;
		global $dolibarr_main_authentication, $dolibarr_auto_user;

		if (empty($user->login)) {
			dol_syslog("Failed to authenticate to DAV, login is not provided", LOG_WARNING);
			return false;
		}
		if ($user->socid > 0) {
			dol_syslog("Failed to authenticate to DAV, user is an external user", LOG_WARNING);
			return false;
		}
		if ($user->login != $username) {
			dol_syslog("Failed to authenticate to DAV, login does not match the login of loaded user", LOG_WARNING);
			return false;
		}

		// Authentication mode
		if (empty($dolibarr_main_authentication) || $dolibarr_main_authentication == 'openid_connect') {
			$dolibarr_main_authentication = 'dolibarr';
		}

		// Authentication mode: forceuser
		if ($dolibarr_main_authentication == 'forceuser') {
			if (empty($dolibarr_auto_user)) {
				$dolibarr_auto_user = 'auto';
			}
			if ($dolibarr_auto_user != $username) {
				dol_syslog("Warning: your instance is set to use the automatic forced login '".$dolibarr_auto_user."' that is not the requested login. DAV usage is forbidden in this mode.");
				return false;
			}
		}

		$authmode = explode(',', $dolibarr_main_authentication);
		$entity = (GETPOSTINT('entity') ? GETPOSTINT('entity') : (!empty($conf->entity) ? $conf->entity : 1));

		if (checkLoginPassEntity($username, $password, $entity, $authmode, 'dav') != $username) {
			return false;
		}

		// A password alone must not be enough for a user with a two-factor authentication, or who must set one up, and the DAV access has no other credential
		if (!dolTotpIsDisabledByConf() && (dolTotpGetEnrollment($db, $user->id) !== null || dolTotpIsRequired($db, $user))) {
			dol_syslog("DAV access refused for ".$username.": two-factor authentication is enabled or required", LOG_WARNING);
			return false;
		}

		// Check if user status is enabled
		if ($user->status != $user::STATUS_ENABLED) {
			// Status is disabled
			dol_syslog("The user has been disabled.");
			return false;
		}

		// Check if session was unvalidated by a password change
		if (($user->flagdelsessionsbefore && !empty($_SESSION["dol_logindate"]) && $user->flagdelsessionsbefore > $_SESSION["dol_logindate"])) {
			// Session is no more valid
			dol_syslog("The user has a date for session invalidation = ".$user->flagdelsessionsbefore." and a session date = ".$_SESSION["dol_logindate"].". We must invalidate its sessions.");
			return false;
		}

		// Check date validity
		if ($user->isNotIntoValidityDateRange()) {
			// User validity dates are no more valid
			dol_syslog("The user login has a validity between [".$user->datestartvalidity." and ".$user->dateendvalidity."], current date is ".dol_now());
			return false;
		}

		return true;
	}
);

$authBackend->setRealm(constant('DOL_APPLICATION_TITLE').' - WebDAV');





/*
 * Actions and View
 */

// Create the root node
// Setting up the directory tree //
$nodes = array();

// Enable directories and features according to DAV setup
// Public dir
if (getDolGlobalString('DAV_ALLOW_PUBLIC_DIR')) {
	$nodes[] = new \Sabre\DAV\FS\Directory($publicDir);
}
// Private dir
$nodes[] = new \Sabre\DAV\FS\Directory($privateDir);
// ECM dir
if (isModEnabled('ecm') && getDolGlobalString('DAV_ALLOW_ECM_DIR')) {
	// Check ECM rights like the ECM web interface does: read for read methods, upload for write methods
	$ecmpermissiontoread = $user->hasRight('ecm', 'read');
	$ecmpermissiontoupload = $user->hasRight('ecm', 'upload');
	$readmethod = in_array($_SERVER['REQUEST_METHOD'], array('GET', 'HEAD', 'OPTIONS', 'PROPFIND'));
	if (($readmethod && $ecmpermissiontoread) || (!$readmethod && $ecmpermissiontoread && $ecmpermissiontoupload)) {
		$nodes[] = new \Sabre\DAV\FS\Directory($ecmDir);
	}
}



// Principals Backend
//$principalBackend = new \Sabre\DAVACL\PrincipalBackend\Dolibarr($user,$db);
// /principals
//$nodes[] = new \Sabre\DAVACL\PrincipalCollection($principalBackend);
// CardDav & CalDav Backend
//$carddavBackend   = new \Sabre\CardDAV\Backend\Dolibarr($user,$db,$langs);
//$caldavBackend    = new \Sabre\CalDAV\Backend\Dolibarr($user,$db,$langs, $cdavLib);
// /addressbook
//$nodes[] = new \Sabre\CardDAV\AddressBookRoot($principalBackend, $carddavBackend);
// /calendars
//$nodes[] = new \Sabre\CalDAV\CalendarRoot($principalBackend, $caldavBackend);


// The rootnode needs in turn to be passed to the server class
$server = new \Sabre\DAV\Server($nodes);

// If you want to run the SabreDAV server in a custom location (using mod_rewrite for instance)
// You can override the baseUri here.
$baseUri = DOL_URL_ROOT.'/dav/fileserver.php/';
$server->setBaseUri($baseUri);

// Add authentication function
// Exception for URL of Sabre browser resources (assets of the browser view), so they can be served
// without authentication. Allowed only for a GET request on the root of the file server, and only
// when the public dir can be browsed anonymously, so the exception can not be used to bypass authentication.
$browserAssetWithoutAuth = false;
if (getDolGlobalString('DAV_ALLOW_PUBLIC_DIR')
	&& !getDolGlobalString('DAV_DISABLE_BROWSER')
	&& ($_SERVER['REQUEST_METHOD'] === 'GET')
	&& preg_match('/^'.preg_quote(DOL_URL_ROOT.'/dav/fileserver.php', '/').'\/?$/', Sabre\Uri\normalize($_SERVER["PHP_SELF"]))
	&& preg_match('/^sabreAction=asset&assetName=[a-zA-Z0-9%\-\/]+\.(png|css|woff|ico|ttf)$/', $_SERVER["QUERY_STRING"])
) {
	$browserAssetWithoutAuth = true;
}

// Decode the request path and the Destination header to get their canonical form before they are
// resolved by Sabre: percent-encoded dot segments (%2e%2e) survive the Sabre normalization and are
// decoded only when Sabre resolves the path into the tree, so they could else escape their directory.
$decodedRequestPath = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
$decodedDestinationPath = '';
if (in_array($_SERVER['REQUEST_METHOD'], array('MOVE', 'COPY')) && !empty($_SERVER['HTTP_DESTINATION'])) {
	$decodedDestinationPath = rawurldecode((string) parse_url((string) $_SERVER['HTTP_DESTINATION'], PHP_URL_PATH));
}

// Refuse any dot segment ('.' or '..') in the request path or in the Destination header, whatever
// the authentication, so a path can not escape the directory of its node.
if (preg_match('#(?:^|/)\.(?:\.)?(?:/|$)#', $decodedRequestPath)
	|| ($decodedDestinationPath !== '' && preg_match('#(?:^|/)\.(?:\.)?(?:/|$)#', $decodedDestinationPath))
) {
	dol_syslog("Failed to process DAV request, the path or the destination contains a dot segment", LOG_WARNING);
	header('HTTP/1.1 403 DAV request not allowed');
	exit(0);
}

// Anonymous access is allowed only on the public directory: an anonymous request can not reach
// another directory, and a MOVE or COPY made from the public directory can not write outside it.
$publicPathPrefix = DOL_URL_ROOT.'/dav/fileserver.php/public';
$anonymousRequestOnPublicDir = (getDolGlobalString('DAV_ALLOW_PUBLIC_DIR')
	&& strpos($decodedRequestPath, $publicPathPrefix) === 0
	&& (dol_strlen($decodedRequestPath) == dol_strlen($publicPathPrefix) || $decodedRequestPath[dol_strlen($publicPathPrefix)] == '/'));
if ($anonymousRequestOnPublicDir && $decodedDestinationPath !== ''
	&& !(strpos($decodedDestinationPath, $publicPathPrefix) === 0
		&& (dol_strlen($decodedDestinationPath) == dol_strlen($publicPathPrefix) || $decodedDestinationPath[dol_strlen($publicPathPrefix)] == '/'))
) {
	dol_syslog("Failed to process DAV request anonymously, the destination is outside the public directory", LOG_WARNING);
	header('HTTP/1.1 403 DAV request not allowed');
	exit(0);
}
if (!$anonymousRequestOnPublicDir && !$browserAssetWithoutAuth) {	// URL for Sabre browser resources
	$server->addPlugin(new \Sabre\DAV\Auth\Plugin($authBackend));
}
// Support for LOCK and UNLOCK
$lockBackend = new \Sabre\DAV\Locks\Backend\File($tmpDir.'/.locksdb');
$lockPlugin = new \Sabre\DAV\Locks\Plugin($lockBackend);
$server->addPlugin($lockPlugin);

// Support for the html browser
if (!getDolGlobalString('DAV_DISABLE_BROWSER')) {
	$browser = new \Sabre\DAV\Browser\Plugin();
	$server->addPlugin($browser);
}

// Automatically guess (some) contenttypes, based on extension
//$server->addPlugin(new \Sabre\DAV\Browser\GuessContentType());

//$server->addPlugin(new \Sabre\CardDAV\Plugin());
//$server->addPlugin(new \Sabre\CalDAV\Plugin());
//$server->addPlugin(new \Sabre\DAVACL\Plugin());

// Temporary file filter
/*$tempFF = new \Sabre\DAV\TemporaryFileFilterPlugin($tmpDir);
$server->addPlugin($tempFF);
*/

// And off we go!
$server->start();

if (is_object($db)) {
	$db->close();
}
