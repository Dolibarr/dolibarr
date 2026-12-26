<?php
/* Copyright (C) 2002-2007  Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2003       Xavier Dutoit           <doli@sydesy.com>
 * Copyright (C) 2004-2021  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2004       Sebastien Di Cintio     <sdicintio@ressource-toi.org>
 * Copyright (C) 2004       Benoit Mortier          <benoit.mortier@opensides.be>
 * Copyright (C) 2005-2021  Regis Houssin           <regis.houssin@inodbox.com>
 * Copyright (C) 2011-2014  Philippe Grand          <philippe.grand@atoo-net.com>
 * Copyright (C) 2008       Matteli
 * Copyright (C) 2011-2016  Juanjo Menent           <jmenent@2byte.es>
 * Copyright (C) 2012       Christophe Battarel     <christophe.battarel@altairis.fr>
 * Copyright (C) 2014-2015  Marcos García           <marcosgdf@gmail.com>
 * Copyright (C) 2015       Raphaël Doursenaud      <rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2020       Demarest Maxime         <maxime@indelog.fr>
 * Copyright (C) 2020-2024  Charlene Benke          <charlene@patas-monkey.com>
 * Copyright (C) 2021-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2021       Alexandre Spangaro      <aspangaro@open-dsi.fr>
 * Copyright (C) 2023       Joachim Küter      		<git-jk@bloxera.com>
 * Copyright (C) 2023       Eric Seigne      		<eric.seigne@cap-rel.fr>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		William Mead			<william@m34d.com>
 * Copyright (C) 2026		Jose MARTINEZ			<jose.martinez@pichinov.com>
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
 *	\file       htdocs/main.inc.php
 *	\ingroup	core
 *	\brief      File that defines environment for Dolibarr GUI pages only (file not required by scripts)
 */

//@ini_set('memory_limit', '128M');	// This may be useless if memory is hard limited by your PHP

// For optional tuning. Enabled if environment variable MAIN_SHOW_TUNING_INFO is defined.
$micro_start_time = 0;	// Used as global var into printCommonFooter()
if (!empty($_SERVER['MAIN_SHOW_TUNING_INFO'])) {
	[$usec, $sec] = explode(" ", microtime());
	$micro_start_time = ((float) $usec + (float) $sec);
	// Add Xdebug code coverage
	//define('XDEBUGCOVERAGE',1);
	if (defined('XDEBUGCOVERAGE')) {
		xdebug_start_code_coverage();
	}
}

require __DIR__.'/waf.inc.php';

// Check consistency of NOREQUIREXXX DEFINES
if ((defined('NOREQUIREDB') || defined('NOREQUIRETRAN')) && !defined('NOREQUIREMENU')) {
	print 'If define NOREQUIREDB or NOREQUIRETRAN are set, you must also set NOREQUIREMENU or not set them.';
	exit;
}
if (defined('NOREQUIREUSER') && !defined('NOREQUIREMENU')) {
	print 'If define NOREQUIREUSER is set, you must also set NOREQUIREMENU or not set it.';
	exit;
}

// This is to make Dolibarr working with Plesk
if (!empty($_SERVER['DOCUMENT_ROOT']) && substr($_SERVER['DOCUMENT_ROOT'], -6) !== 'htdocs') {
	set_include_path($_SERVER['DOCUMENT_ROOT'].'/htdocs');
}

// Include the conf.php and functions.lib.php and security.lib.php. This defined the constants like DOL_DOCUMENT_ROOT, DOL_DATA_ROOT, DOL_URL_ROOT...
require_once 'filefunc.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 *
 * @var ?string $php_session_save_handler
 * @var ?string $dolibarr_main_force_https
 * @var ?string $dolibarr_main_restrict_ip
 * @var ?string $dolibarr_nocsrfcheck
 * @var ?string $dolibarr_main_demo
 */

include_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/securitycore.lib.php';

// If there is a POST parameter to tell to save automatically some POST parameters into cookies, we do it.
// This is used for example by form of boxes to save personalization of some options.
// DOL_AUTOSET_COOKIE=cookiename:val1,val2 and  cookiename_val1=aaa cookiename_val2=bbb will set cookie_name with value json_encode(array('val1'=> , ))
if (GETPOST("DOL_AUTOSET_COOKIE")) {
	$tmpautoset = explode(':', GETPOST("DOL_AUTOSET_COOKIE"), 2);
	$cookiename = $tmpautoset[0];
	// Security: restrict the cookie name to the DOLUSER* prefix (only names used by core code) to avoid
	// cookie tossing against other applications sharing the same host. Also check the : separator exists.
	if (count($tmpautoset) == 2 && preg_match('/^DOLUSER[A-Za-z0-9_]*$/', $cookiename)) {
		$tmplist = explode(',', $tmpautoset[1]);
		$cookiearrayvalue = array();
		foreach ($tmplist as $tmpkey) {
			$postkey = $cookiename.'_'.$tmpkey;
			//var_dump('tmpkey='.$tmpkey.' postkey='.$postkey.' value='.GETPOST($postkey);
			if (GETPOST($postkey)) {
				$cookiearrayvalue[$tmpkey] = GETPOST($postkey);
			}
		}
		$cookievalue = json_encode($cookiearrayvalue);

		dolSetCookie($cookiename, $cookievalue);
	}
}

// Set the handler of session
// if (ini_get('session.save_handler') == 'user')
if (!empty($php_session_save_handler) && $php_session_save_handler == 'db') {
	require_once 'core/lib/phpsessionin'.$php_session_save_handler.'.lib.php';
}

// Init session. Name of session is specific to Dolibarr instance.
// Must be done after the include of filefunc.inc.php so global variables of conf file are defined (like $dolibarr_main_instance_unique_id or $dolibarr_main_force_https).
// Note: the function dol_getprefix() is defined into functions.lib.php but may have been defined to return a different key to manage another area to protect.
$prefix = dol_getprefix('');
$sessionname = 'DOLSESSID_'.$prefix;
// Use another name in HTTP, so a Secure session cookie with the same name, set by a previous HTTPS access, can't prevent login in HTTP
if (empty($dolibarr_main_force_https) && isHTTPS() === false) {
	$sessionname .= '_http';
}
$sessiontimeout = 'DOLSESSTIMEOUT_'.$prefix;
if (!empty($_COOKIE[$sessiontimeout])) {
	ini_set('session.gc_maxlifetime', max(120, min(3600 * 24, (int) $_COOKIE[$sessiontimeout])));	// Between 120 and 86400
}

// This create lock, released by session_write_close() or end of page.
// We need this lock as long as we read/write $_SESSION ['vars']. We can remove lock when finished.
if (!defined('NOSESSION')) {
	if (PHP_VERSION_ID < 70300) {
		session_set_cookie_params(0, '/', null, !(empty($dolibarr_main_force_https) && isHTTPS() === false), true); // Add tag secure and httponly on session cookie (same as setting session.cookie_httponly into php.ini). Must be called before the session_start.
	} else {
		// Only available for php >= 7.3
		$sessioncookieparams = array(
			'lifetime' => 0,
			'path' => '/',
			//'domain' => '.mywebsite.com', // the dot at the beginning allows compatibility with subdomains
			'secure' => !(empty($dolibarr_main_force_https) && isHTTPS() === false),
			'httponly' => true,
			'samesite' => 'Lax'	// None || Lax  || Strict
		);
		session_set_cookie_params($sessioncookieparams);
	}
	session_name($sessionname);
	dol_session_start();	// This call the open and read of session handler
	//exit;	// this exist generates a call to write and close
}


// Init the 7 global objects, this include will make the 'new Xxx()' and set properties for: $conf, $db, $langs, $user, $mysoc, $hookmanager, $extrafields
require_once 'master.inc.php';
/**
 * The master.inc.php has been included so the following variable are now defined:
 * @var Conf $conf
 * @var ?DoliDB $db                 May be null if NOREQUIREDB is defined
 * @var ?ExtraFields $extrafields   May be null if NOREQUIREDB is defined
 * @var ?HookManager $hookmanager   May be null if NOHOOKMANAGER is defined
 * @var ?Translate $langs           May be null if NOREQUIRETRAN is defined
 * @var ?User $user                 May be null if NOREQUIREUSER is defined
 * @var Societe $mysoc
 */

'
@phan-var-force Conf $conf
@phan-var-force ?DoliDB $db
@phan-var-force ?HookManager $hookmanager
@phan-var-force ?Translate $langs
@phan-var-force ?User $user
';

// Uncomment this and set session.save_handler = user to use local session storing
// include DOL_DOCUMENT_ROOT.'/core/lib/phpsessionindb.inc.php

// If software has been locked. Only login getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED') is allowed.
if (getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')) {
	$ok = 0;
	if ((!session_id() || !isset($_SESSION["dol_login"])) && !isset($_POST["username"]) && !empty($_SERVER["GATEWAY_INTERFACE"])) {
		$ok = 1; // We let working pages if not logged and inside a web browser (login form, to allow login by admin)
	} elseif (isset($_POST["username"]) && in_array($_POST["username"], explode(';', getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')))) {
		$ok = 1; // We let working pages that is a login submission (login submit, to allow login by admin)
	} elseif (defined('NOREQUIREDB')) {
		$ok = 1; // We let working pages that don't need database access (xxx.css.php)
	} elseif (defined('EVEN_IF_ONLY_LOGIN_ALLOWED')) {
		$ok = 1; // We let working pages that ask to work even if only login enabled (logout.php)
	} elseif (session_id() && isset($_SESSION["dol_login"]) && in_array($_SESSION["dol_login"], explode(';', getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')))) {
		$ok = 1; // We let working if user is allowed admin
	}
	if (!$ok) {
		if (session_id() && isset($_SESSION["dol_login"]) && !in_array($_SESSION["dol_login"], explode(';', getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')))) {
			print 'Sorry, your application is offline.'."\n";
			print 'You are logged with user "'.$_SESSION["dol_login"].'" and only administrator users (' . str_replace(';', ', ', getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')).') is allowed to connect for the moment.'."\n";
			$nexturl = dolBuildUrl(DOL_URL_ROOT . '/user/logout.php', [], true);
			print 'Please try later or <a href="'.$nexturl.'">click here to disconnect and change login user</a>...'."\n";
		} else {
			print 'Sorry, your application is offline. Only administrator users (' . str_replace(';', ', ', getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')).') is allowed to connect for the moment.'."\n";
			$nexturl = dolBuildUrl(DOL_URL_ROOT . '/');
			print 'Please try later or <a href="'.$nexturl.'">click here to change login user</a>...'."\n";
		}
		exit;
	}
}


// Activate end of page function
register_shutdown_function('dol_shutdown');

// Load debugbar
if (isModEnabled('debugbar') && !GETPOST('dol_use_jmobile') && empty($_SESSION['dol_use_jmobile'])) {
	global $debugbar;
	include_once DOL_DOCUMENT_ROOT.'/debugbar/class/DebugBar.php';
	$debugbar = new DolibarrDebugBar();
	$renderer = $debugbar->getJavascriptRenderer();
	if (!getDolGlobalString('MAIN_HTML_HEADER')) {
		$conf->global->MAIN_HTML_HEADER = '';
	}
	$conf->global->MAIN_HTML_HEADER .= $renderer->renderHead();

	'@phan-var-force array{time:DebugBar\DataCollector\TimeDataCollector} $debugbar';
	$debugbar['time']->startMeasure('pageaftermaster', 'Page generation (after environment init)');
}

// Detection browser. A request without User-Agent header (script, monitoring tool...) gets the
// default values ('unknown' browser, 'classic' layout), so $conf->browser is always complete.
$tmp = getBrowserInfo((string) ($_SERVER["HTTP_USER_AGENT"] ?? ''));
$conf->browser->name = $tmp['browsername'];
$conf->browser->os = $tmp['browseros'];
$conf->browser->version = $tmp['browserversion'];
$conf->browser->ua = $tmp['browserua'];
$conf->browser->layout = $tmp['layout']; // 'classic', 'phone', 'tablet'
//var_dump($conf->browser);

if ($conf->browser->layout == 'phone') {
	$conf->dol_no_mouse_hover = 1;
}

// If theme is forced
if (GETPOST('theme', 'aZ09')) {
	$conf->theme = GETPOST('theme', 'aZ09');
	$conf->css = "/theme/".$conf->theme."/style.css.php";
}

// Set global MAIN_OPTIMIZEFORTEXTBROWSER (must be before login part)
if (GETPOSTINT('textbrowser') || (!empty($conf->browser->name) && $conf->browser->name == 'textbrowser')) {   // If we must enable text browser
	$conf->global->MAIN_OPTIMIZEFORTEXTBROWSER = 2;
	// A detected text browser (w3m, lynx...) has no javascript engine, so we disable javascript and ajax features
	if (!empty($conf->browser->name) && $conf->browser->name == 'textbrowser') {
		$conf->use_javascript_ajax = 0;
		unset($conf->global->PRODUIT_USE_SEARCH_TO_SELECT);
		unset($conf->global->COMPANY_USE_SEARCH_TO_SELECT);
		unset($conf->global->CONTACT_USE_SEARCH_TO_SELECT);
		unset($conf->global->PROJECT_USE_SEARCH_TO_SELECT);
	}
}

// Force HTTPS if required ($conf->file->main_force_https is 0/1 or 'https dolibarr root url')
// $_SERVER["HTTPS"] is 'on' when link is https, otherwise $_SERVER["HTTPS"] is empty or 'off'
if (!empty($conf->file->main_force_https) && !isHTTPS() && !defined('NOHTTPSREDIRECT')) {
	$newurl = '';
	if (is_numeric($conf->file->main_force_https)) {
		if ($conf->file->main_force_https == '1' && !empty($_SERVER["SCRIPT_URI"])) {	// If SCRIPT_URI supported by server
			if (preg_match('/^http:/i', $_SERVER["SCRIPT_URI"]) && !preg_match('/^https:/i', $_SERVER["SCRIPT_URI"])) {	// If link is http
				$newurl = preg_replace('/^http:/i', 'https:', $_SERVER["SCRIPT_URI"]);
			}
		} else {
			// If HTTPS is not defined in DOL_MAIN_URL_ROOT,
			// Check HTTPS environment variable (Apache/mod_ssl only)
			$newurl = preg_replace('/^http:/i', 'https:', DOL_MAIN_URL_ROOT).$_SERVER["REQUEST_URI"];
		}
	} else {
		// Check HTTPS environment variable (Apache/mod_ssl only)
		$newurl = $conf->file->main_force_https.$_SERVER["REQUEST_URI"];
	}
	// Start redirect
	if ($newurl) {
		header_remove(); // Clean header already set to be sure to remove any header like "Set-Cookie: DOLSESSID_..." from non HTTPS answers
		dol_syslog("main.inc: dolibarr_main_force_https is on, we make a redirect to ".$newurl);
		header("Location: ".$newurl);
		exit;
	} else {
		dol_syslog("main.inc: dolibarr_main_force_https is on but we failed to forge new https url so no redirect is done", LOG_WARNING);
	}
}

if (!defined('NOLOGIN') && !defined('NOIPCHECK') && !empty($dolibarr_main_restrict_ip)) {
	$listofip = explode(',', $dolibarr_main_restrict_ip);
	$found = false;
	$user_ip = $_SERVER['REMOTE_ADDR'];
	foreach ($listofip as $ip) {
		$authorized_ip = trim($ip);
		if (strpos($authorized_ip, '/')) { // Check if IP with CIDR notation
			if (checkIPInCidr($user_ip, $authorized_ip) > 0) {
				$found = true;
				break;
			}
		} elseif ($user_ip == $authorized_ip) {
			$found = true;
			break;
		}
	}
	if (!$found) {
		print 'Access refused by IP protection. Your detected IP is: '.dol_escape_htmltag($user_ip);
		exit;
	}
}

// Loading of additional presentation includes
if (!defined('NOREQUIREHTML')) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php'; // Need 660ko memory (800ko in 2.2)
}
if (!defined('NOREQUIREAJAX')) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php'; // Need 22ko memory
}

// If install or upgrade process not done or not completely finished, we call the install page.
if (getDolGlobalString('MAIN_NOT_INSTALLED') || getDolGlobalString('MAIN_NOT_UPGRADED')) {
	dol_syslog("main.inc: A previous install or upgrade was not complete. Redirect to install page.", LOG_WARNING);
	header("Location: ".DOL_URL_ROOT."/install/index.php");
	exit;
}
// If an upgrade process is required, we call the install page.
$checkifupgraderequired = false;
if (getDolGlobalString('MAIN_VERSION_LAST_UPGRADE') && getDolGlobalString('MAIN_VERSION_LAST_UPGRADE') != DOL_VERSION) {
	$checkifupgraderequired = true;
}
if (!getDolGlobalString('MAIN_VERSION_LAST_UPGRADE') && getDolGlobalString('MAIN_VERSION_LAST_INSTALL') && getDolGlobalString('MAIN_VERSION_LAST_INSTALL') != DOL_VERSION) {
	$checkifupgraderequired = true;
}
if ($checkifupgraderequired && !defined('MAIN_VERSION_DISABLE_DB_CHECK')) {
	$versiontocompare = getDolGlobalString('MAIN_VERSION_LAST_UPGRADE', getDolGlobalString('MAIN_VERSION_LAST_INSTALL'));
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$dolibarrversionlastupgrade = preg_split('/[.-]/', $versiontocompare);
	$dolibarrversionprogram = preg_split('/[.-]/', DOL_VERSION);
	$rescomp = versioncompare($dolibarrversionprogram, $dolibarrversionlastupgrade);
	if ($rescomp > 0) {   // Programs have a version higher than database.
		if (!getDolGlobalString('MAIN_NO_UPGRADE_REDIRECT_ON_LEVEL_3_CHANGE') || $rescomp < 3) {
			// We did not add "&& $rescomp < 3" because we want upgrade process for build upgrades
			dol_syslog("main.inc: database version ".$versiontocompare." is lower than programs version ".DOL_VERSION.". Redirect to install/upgrade page.", LOG_WARNING);
			if (php_sapi_name() === "cli") {
				print "main.inc: database version ".$versiontocompare." is lower than programs version ".DOL_VERSION.". Try to run upgrade process.\n";
			} else {
				header("Location: ".DOL_URL_ROOT."/install/index.php");
			}
			exit;
		}
	}
}

// Creation of a token against CSRF vulnerabilities
if (!defined('NOTOKENRENEWAL') && !defined('NOSESSION')) {
	// No token renewal on .css.php, .js.php and .json.php (even if the NOTOKENRENEWAL was not provided)
	if (!preg_match('/\.(css|js|json)\.php$/', $_SERVER["PHP_SELF"])) {
		// Rolling token at each call ($_SESSION['token'] contains token of previous page)
		if (isset($_SESSION['newtoken'])) {
			$_SESSION['token'] = $_SESSION['newtoken'];
		}

		if (!isset($_SESSION['newtoken']) || getDolGlobalInt('MAIN_SECURITY_CSRF_TOKEN_RENEWAL_ON_EACH_CALL')) {
			// Note: Using MAIN_SECURITY_CSRF_TOKEN_RENEWAL_ON_EACH_CALL is not recommended: if a user succeed in entering a data from
			// a public page with a link that make a token regeneration, it can make use of the backoffice no more possible !
			// Save in $_SESSION['newtoken'] what will be next token. Into forms, we will add param token = $_SESSION['newtoken']
			$token = bin2hex(random_bytes(32));
			$_SESSION['newtoken'] = $token;
			dol_syslog("NEW TOKEN generated by : ".$_SERVER['PHP_SELF'], LOG_DEBUG);
		}
	}
}

//dol_syslog("CSRF info: ".defined('NOCSRFCHECK')." - ".$dolibarr_nocsrfcheck." - ".getDolGlobalString('MAIN_SECURITY_CSRF_WITH_TOKEN')." - ".$_SERVER['REQUEST_METHOD']." - ".GETPOST('token', 'alpha'));

// Check validity of token, only if option MAIN_SECURITY_CSRF_WITH_TOKEN enabled or if constant CSRFCHECK_WITH_TOKEN is set into page
if ((!defined('NOCSRFCHECK') && empty($dolibarr_nocsrfcheck) && getDolGlobalInt('MAIN_SECURITY_CSRF_WITH_TOKEN')) || defined('CSRFCHECK_WITH_TOKEN')) {
	$tmpaction = GETPOST('action', 'aZ09');
	// Array of action code where CSRFCHECK with token will be forced (so token must be provided on url request)
	$sensitiveget = false;
	if ((GETPOSTISSET('massaction') || $tmpaction) && getDolGlobalInt('MAIN_SECURITY_CSRF_WITH_TOKEN') >= 3) {
		// All GET actions (except the listed exceptions that are usually post for pre-actions and not real action) and mass actions are processed as sensitive.
		// We exclude some action that are not sensitive so legitimate
		$legitimate_actions = array(
			'check',
			'create',
			'create2',
			'createsite',
			'createcard',
			'edit',
			'editcss',
			'editcontract',
			'editfile',
			'editsecurity',
			'editvalidator',
			'file_manager',
			'getCategories',
			'history',
			'presend',
			'presend_addmessage',
			'preview',
			'reconcile',
			'showsummary',
			'specimen',
			'testsetup',
			'undeployconfirmed',
			'validatenewpassword',
			'view'
		);
		if (GETPOSTISSET('massaction') || (strpos($tmpaction, 'display') !== 0 && !in_array($tmpaction, $legitimate_actions))) {
			// Note: 'create' is for form to ask creattion, realcreation is action 'add'
			// Note: 'check' if for the feature to control an archive.
			$sensitiveget = true;
		}
	} elseif (getDolGlobalInt('MAIN_SECURITY_CSRF_WITH_TOKEN') >= 2) {
		// We need a valid token for action that are strictly equals to these values.
		$arrayofactiontoforcetokencheck = array(
			'activate',
			'doprev', 'donext', 'dvprev', 'dvnext',
			'freezone', 'install',
			'reopen', 'swapstatut'
		);
		if (in_array($tmpaction, $arrayofactiontoforcetokencheck)) {
			$sensitiveget = true;
		}
		// We also need a valid token for actions matching one of these values
		if (preg_match('/^(confirm_)?(add|classify|close|confirm|copy|del|disable|enable|remove|set|unset|update|save)/', $tmpaction)) {
			$sensitiveget = true;
		}
	}

	// Check a token is provided for all cases that need a mandatory token
	// (all POST actions + all sensitive GET actions + all mass actions + all login/actions/logout on pages with CSRFCHECK_WITH_TOKEN set)
	if (
		(!empty($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST') ||
		$sensitiveget ||
		GETPOSTISSET('massaction') ||
		((GETPOSTISSET('actionlogin') || GETPOSTISSET('action')) && defined('CSRFCHECK_WITH_TOKEN'))
	) {
		// If token is not provided or empty, error (we are in case it is mandatory)
		if (!GETPOST('token', 'alpha') || GETPOST('token', 'alpha') == 'notrequired') {
			top_httphead();
			if (GETPOSTINT('uploadform')) {
				dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"]." refused. File size too large or not provided.");
				$langs->loadLangs(array("errors", "install"));
				print $langs->trans("ErrorFileSizeTooLarge").' ';
				print $langs->trans("ErrorGoBackAndCorrectParameters");
			} else {
				http_response_code(403);
				if (defined('CSRFCHECK_WITH_TOKEN')) {
					dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"]." refused by CSRF protection (CSRFCHECK_WITH_TOKEN protection) in main.inc.php. Token not provided.", LOG_WARNING);
					print "Access to a page that needs a token (constant CSRFCHECK_WITH_TOKEN is defined) is refused by CSRF protection in main.inc.php. Token not provided.\n";
				} else {
					dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"]." refused by CSRF protection (POST method or GET with a sensible value for 'action' parameter) in main.inc.php. Token not provided.", LOG_WARNING);
					print "Access to this page this way (POST method or GET with a sensible value for 'action' parameter) is refused by CSRF protection in main.inc.php. Token not provided.\n";
					print "If you access your server behind a proxy using url rewriting and the parameter is provided by caller, you might check that all HTTP header are propagated (or add the line \$dolibarr_nocsrfcheck=1 into your conf.php file or MAIN_SECURITY_CSRF_WITH_TOKEN to 0";
					if (getDolGlobalString('MAIN_SECURITY_CSRF_WITH_TOKEN')) {
						print " instead of " . getDolGlobalString('MAIN_SECURITY_CSRF_WITH_TOKEN');
					}
					print " into setup).\n";
				}
			}
			die;
		}
	}

	$sessiontokenforthisurl = (empty($_SESSION['token']) ? '' : $_SESSION['token']);
	// TODO Get the sessiontokenforthisurl into an array of session token (one array per base URL so we can use the CSRF per page and we keep ability for several tabs per url in a browser)
	if (GETPOSTISSET('token') && GETPOST('token') != 'notrequired' && !hash_equals((string) $sessiontokenforthisurl, (string) GETPOST('token', 'alpha'))) {
		dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"]." refused by CSRF protection (invalid token), so we disable POST and some GET parameters - referrer=".(empty($_SERVER['HTTP_REFERER']) ? '' : $_SERVER['HTTP_REFERER']).", action=".GETPOST('action', 'aZ09').", _GET|POST['token']=".GETPOST('token', 'alpha'), LOG_WARNING);
		//dol_syslog("_SESSION['token']=".$sessiontokenforthisurl, LOG_DEBUG);
		// Do not output anything on standard output because this create problems when using the BACK button on browsers. So we just set a message into session.
		if (!defined('NOTOKENRENEWAL')) {
			// If the page is not a page that disable the token renewal, we report a warning message to explain token has expired.
			setEventMessages('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry', null, 'warnings', '', 1);
		}
		$savid = null;
		if (isset($_POST['id'])) {
			$savid = ((int) $_POST['id']);
		}
		unset($_POST);
		unset($_GET['confirm']);
		unset($_GET['action']);
		unset($_GET['confirmmassaction']);
		unset($_GET['massaction']);
		unset($_GET['token']);			// TODO Make a redirect if we have a token in url to remove it ?
		if (isset($savid)) {
			$_POST['id'] = ((int) $savid);
		}
		// So rest of code can know something was wrong here
		$_GET['errorcode'] = 'InvalidToken';
	}

	// Note: There is another CSRF protection into the filefunc.inc.php
}

if (!empty($dolibarr_main_demo)) {
	// Disable modules (this must be after session_start and after conf has been loaded)
	if (GETPOSTISSET('disablemodules')) {
		$_SESSION["disablemodules"] = GETPOST('disablemodules', 'alpha');
	}
	if (!empty($_SESSION["disablemodules"])) {
		$modulepartkeys = array('css', 'js', 'tabs', 'triggers', 'login', 'substitutions', 'menus', 'theme', 'sms', 'tpl', 'barcode', 'models', 'societe', 'hooks', 'dir', 'syslog', 'tpllinkable', 'contactelement', 'moduleforexternal', 'websitetemplates');

		$disabled_modules = explode(',', $_SESSION["disablemodules"]);
		foreach ($disabled_modules as $module) {
			if ($module) {
				if (empty($conf->$module)) {
					$conf->$module = new stdClass(); 	// To avoid warnings
				}

				$conf->$module->enabled = false;		// Old usage
				unset($conf->modules[$module]);

				foreach ($modulepartkeys as $modulepartkey) {
					unset($conf->modules_parts[$modulepartkey][$module]);
				}
				if ($module == 'fournisseur') {		// Special case
					$conf->supplier_order->enabled = 0;		// Old usage
					$conf->supplier_invoice->enabled = 0;	// Old usage
					unset($conf->modules['supplier_order']);
					unset($conf->modules['supplier_invoice']);
				}
			}
		}
	}
}

// Set current modulepart
$modulepart = explode("/", $_SERVER["PHP_SELF"]);
if (is_array($modulepart) && count($modulepart) > 0) {
	foreach ($conf->modules as $module) {
		if (in_array($module, $modulepart)) {
			$modulepart = $module;
			break;
		}
	}
}
if (is_array($modulepart)) {
	$modulepart = '';
}


/*
 * Phase authentication / login
 */

$login = '';
$error = 0;
if (!defined('NOLOGIN')) {
	// $authmode lists the different method of identification to be tested in order of preference.
	// Example: 'http', 'dolibarr', 'ldap', 'http,forceuser', '...'

	if (defined('MAIN_AUTHENTICATION_MODE')) {
		$dolibarr_main_authentication = constant('MAIN_AUTHENTICATION_MODE');
	} else {
		// Authentication mode
		if (empty($dolibarr_main_authentication)) {
			$dolibarr_main_authentication = 'dolibarr';
		}
		// Authentication mode: forceuser
		if ($dolibarr_main_authentication == 'forceuser' && empty($dolibarr_auto_user)) {
			$dolibarr_auto_user = 'auto';
		}
	}
	// Set authmode
	$authmode = explode(',', $dolibarr_main_authentication);

	// No authentication mode
	if (!count($authmode)) {
		$langs->load('main');
		dol_print_error(null, $langs->trans("ErrorConfigParameterNotDefined", 'dolibarr_main_authentication'));
		exit;
	}

	// If login request was already post, we retrieve login from the session
	// Call module if not realized that his request.
	// At the end of this phase, the variable $login is defined.
	$resultFetchUser = '';
	$test = true;
	$dol_authmode = null;

	if (!isset($_SESSION["dol_login"])) {
		// It is not already authenticated and it requests the login / password
		include_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';

		// Link "Cancel" shown when a two-factor authentication code is asked, or 2FA disabled in conf.php: back to the login and password form
		if (GETPOST('actionlogin', 'aZ09') == 'canceltotp' || dolTotpIsDisabledByConf()) {
			unset($_SESSION['dol_totp_pending']);
		}

		$dol_dst_observed = GETPOSTINT("dst_observed", 3);
		$dol_dst_first = GETPOSTINT("dst_first", 3);
		$dol_dst_second = GETPOSTINT("dst_second", 3);
		$dol_screenwidth = GETPOSTINT("screenwidth", 3);
		$dol_screenheight = GETPOSTINT("screenheight", 3);
		$dol_hide_topmenu = GETPOSTINT('dol_hide_topmenu', 3);
		$dol_hide_leftmenu = GETPOSTINT('dol_hide_leftmenu', 3);
		$dol_optimize_smallscreen = GETPOSTINT('dol_optimize_smallscreen', 3);
		$dol_no_mouse_hover = GETPOSTINT('dol_no_mouse_hover', 3);
		$dol_use_jmobile = GETPOSTINT('dol_use_jmobile', 3); // 0=default, 1=to say we use app from a webview app, 2=to say we use app from a webview app and keep ajax

		// If in demo mode, we check we go to home page through the public/demo/index.php page
		if (!empty($dolibarr_main_demo) && $_SERVER['PHP_SELF'] == DOL_URL_ROOT.'/index.php') {  // We ask index page
			if (empty($_SERVER['HTTP_REFERER']) || !preg_match('/public/', $_SERVER['HTTP_REFERER'])) {
				dol_syslog("Call index page from another url than demo page (call is done from page ".(empty($_SERVER['HTTP_REFERER']) ? '' : $_SERVER['HTTP_REFERER']).")");
				$query = [];
				if ($dol_hide_topmenu) {
					$query += ['dol_hide_topmenu' => $dol_hide_topmenu];
				}
				if ($dol_hide_leftmenu) {
					$query += ['dol_hide_leftmenu' => $dol_hide_leftmenu];
				}
				if ($dol_optimize_smallscreen) {
					$query += ['dol_optimize_smallscreen' => $dol_optimize_smallscreen];
				}
				if ($dol_no_mouse_hover) {
					$query += ['dol_no_mouse_hover='.$dol_no_mouse_hover];
				}
				if ($dol_use_jmobile) {
					$query += ['dol_use_jmobile='.$dol_use_jmobile];
				}
				header("Location: " . dolBuildUrl(DOL_URL_ROOT . '/public/demo/index.php', $query));
				exit;
			}
		}

		// Hooks for security access
		$action = '';
		$hookmanager->initHooks(array('login'));
		$parameters = array();
		$reshook = $hookmanager->executeHooks('beforeLoginAuthentication', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook < 0) {
			$test = false;
			$error++;
		}

		// Get the username to test, whatever its source (POST, GET or the login_dolibarr cookie), so that
		// the captcha check below can not be bypassed by sending the username outside the POST body.
		$allowedmethodtopostusername = 3;
		if (defined('MAIN_AUTHENTICATION_POST_METHOD')) {
			$allowedmethodtopostusername = constant('MAIN_AUTHENTICATION_POST_METHOD');	// Note a value of 2 is not compatible with some authentication methods that put username as GET parameter
		}
		// Here, we are not already logged
		// TODO Remove use of $_COOKIE['login_dolibarr'] by replacing line with $usertotest = GETPOST("username", "alpha", $allowedmethodtopostusername); ?
		$usertotest = (!empty($_COOKIE['login_dolibarr']) ? preg_replace('/[^a-zA-Z0-9_@\-\.]/', '', $_COOKIE['login_dolibarr']) : GETPOST("username", "alpha", $allowedmethodtopostusername));
		if (!is_string($usertotest)) {
			// An array-shaped username (ex: ?username[]=x) is not sanitized by GETPOST('alpha')
			// (sanitizeVal only processes scalars for this check) and would otherwise flow unchanged into
			// checkLoginPassEntity() -> User::fetch(), crashing on trim() with a TypeError (see user.class.php).
			$usertotest = '';
		}

		// True when this request is the return of an OAuth login and the identity has already been validated
		// by the OAuth provider callback page (google_oauthcallback.php or generic_oauthcallback.php).
		$validatedbyoauthprovider = false;
		if (GETPOST('afteroauthloginreturn')) {
			$validatedbyoauthprovider = (!empty($_SESSION['googleoauth_receivedlogin']) && dol_verifyHash($conf->file->instance_unique_id.$usertotest, $_SESSION['googleoauth_receivedlogin'], '0'))
				|| (!empty($_SESSION['genericoauth_receivedlogin']) && dol_verifyHash($conf->file->instance_unique_id.$usertotest, $_SESSION['genericoauth_receivedlogin'], '0'));
		}

		// Verification security graphic code
		// Not done for the return of a passkey login: only the mode 'passkey' is then tested (see later), with a login already validated by the passkey.
		if ($test && GETPOST('actionlogin', 'aZ09') == 'login' && $usertotest && !$validatedbyoauthprovider && !(GETPOSTINT('afterpasskeyloginreturn') && in_array('passkey', $authmode)) && getDolGlobalString('MAIN_SECURITY_ENABLECAPTCHA') && !isset($_SESSION['dol_bypass_antispam'])) {
			$ok = false;

			// Use the captcha handler to validate
			require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
			$captcha = getDolGlobalString('MAIN_SECURITY_ENABLECAPTCHA_HANDLER', 'standard');

			// List of directories where we can find captcha handlers
			$dirModCaptcha = array_merge(array('main' => '/core/modules/security/captcha/'), isset($conf->modules_parts['captcha']) && is_array($conf->modules_parts['captcha']) ? $conf->modules_parts['captcha'] : array());
			$fullpathclassfile = '';
			foreach ($dirModCaptcha as $dir) {
				$fullpathclassfile = dol_buildpath($dir."modCaptcha".ucfirst($captcha).'.class.php', 0, 2);
				if ($fullpathclassfile) {
					break;
				}
			}

			// The file for captcha check has been found
			if ($fullpathclassfile) {
				include_once $fullpathclassfile;
				$captchaobj = null;

				// Charging the numbering class
				$classname = "modCaptcha".ucfirst($captcha);
				if (class_exists($classname)) {
					/** @var ModeleCaptcha $captchaobj */
					$captchaobj = new $classname($db, $conf, $langs, $user);
					'@phan-var-force ModeleCaptcha $captchaobj';

					if (is_object($captchaobj) && method_exists($captchaobj, 'validateCodeAfterLoginSubmit')) {
						$ok = $captchaobj->validateCodeAfterLoginSubmit(); // @phan-suppress-current-line PhanUndeclaredMethod
					} else {
						$_SESSION["dol_loginmesg"] =  'Error, the captcha handler '.get_class($captchaobj).' does not have any method validateCodeAfterLoginSubmit()';
						$test = false;
						$error++;
					}
				} else {
					$_SESSION["dol_loginmesg"] =  'Error, the captcha handler class '.$classname.' was not found after the include';
					$test = false;
					$error++;
				}
			} else {
				$_SESSION["dol_loginmesg"] = 'Error, the captcha handler '.$captcha.' has no class file found modCaptcha'.ucfirst($captcha);
				$test = false;
				$error++;
			}

			// Process error of captcha validation
			if (!$ok) {
				dol_syslog('--- Security warning: Bad value for code, connection refused', LOG_NOTICE);
				// Load translation files required by page
				$langs->loadLangs(array('main', 'errors'));

				$_SESSION["dol_loginmesg"] = (empty($_SESSION["dol_loginmesg"]) ? "" : $_SESSION["dol_loginmesg"]."<br>\n").$langs->transnoentitiesnoconv("ErrorBadValueForCode");
				$test = false;

				// Call trigger for the "security events" log
				$user->context['audit'] = 'ErrorBadValueForCode - login='.$usertotest;

				// Call trigger
				$result = $user->call_trigger('USER_LOGIN_FAILED', $user);
				if ($result < 0) {
					$error++;
				}
				// End call triggers

				// Hooks on failed login
				$action = '';
				$hookmanager->initHooks(array('login'));
				$parameters = array('dol_authmode' => $authmode, 'dol_loginmesg' => $_SESSION["dol_loginmesg"]);
				$reshook = $hookmanager->executeHooks('afterLoginFailed', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
				if ($reshook < 0) {
					$error++;
				}

				// Note: exit is done later ($test is false)
			}
		}

		$passwordtotest = GETPOST('password', 'password', $allowedmethodtopostusername);
		$entitytotest = (GETPOSTINT('entity') ? GETPOSTINT('entity') : (!empty($conf->entity) ? $conf->entity : 1));

		// Define if we received the correct data to go into the test of the login with the checkLoginPassEntity().
		$goontestloop = false;
		if (isset($_SERVER["REMOTE_USER"]) && in_array('http', $authmode)) {	// For http basic login test
			$goontestloop = true;
		}
		if ($dolibarr_main_authentication == 'forceuser' && !empty($dolibarr_auto_user)) {	// For automatic login with a forced user
			$goontestloop = true;
		}
		if (GETPOST("username", "alpha", $allowedmethodtopostusername)) {	// For posting the login form
			$goontestloop = true;
		}
		if (GETPOST('openid_mode', 'alpha')) {	// For openid_connect ?
			$goontestloop = true;
		}
		if (GETPOST('beforeoauthloginredirect') || GETPOST('afteroauthloginreturn')) {	// For oauth login
			$goontestloop = true;
		}
		if (GETPOSTINT('afterpasskeyloginreturn')) {	// For passkey login
			$goontestloop = true;
		}
		if (!empty($_COOKIE['login_dolibarr'])) {	// TODO For ? Remove this ?
			$goontestloop = true;
		}

		if (!is_object($langs)) { // This can occurs when calling page with NOREQUIRETRAN defined, however we need langs for error messages.
			include_once DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
			$langs = new Translate("", $conf);
			$langcode = (GETPOST('lang', 'aZ09', 1) ? GETPOST('lang', 'aZ09', 1) : getDolGlobalString('MAIN_LANG_DEFAULT', 'auto'));
			if (defined('MAIN_LANG_DEFAULT')) {
				$langcode = constant('MAIN_LANG_DEFAULT');
			}
			$langs->setDefaultLang($langcode);
		}

		// Test HTTP header
		if (!empty($_SERVER['HTTP_EXPOSED_CREDENTIAL_CHECK'])) {
			// TODO Read option $dolibarr_main_no_leaked_credentials with value 1, 2, ... and return
			//dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"].' refused by option $dolibarr_main_no_leaked_credentials='.$dolibarr_main_no_leaked_credentials, LOG_NOTICE);
			dol_syslog('--- Security warning: credentials reported as leaked were used to try to login. HTTP_EXPOSED_CREDENTIAL_CHECK='.((int) $_SERVER['HTTP_EXPOSED_CREDENTIAL_CHECK']), LOG_NOTICE);
		}

		// Refuse a login submission that carries a password in a GET query string.
		// This avoids the password ending up in web server access logs,
		// the browser history, the Referrer header or any HTTP proxy log (CWE-598).
		// OAuth callbacks legitimately use GET but use afteroauthloginreturn.
		// Other external pluginn using login_hashin GET are also legitimate.
		if (GETPOST('actionlogin', 'aZ09') == 'login' && !GETPOST('afteroauthloginreturn', 'alphanohtml', 1) && GETPOST('password', 'password', 1)) {
			dol_syslog("--- Login submission with credentials in the query string refused for ".$_SERVER["PHP_SELF"], LOG_WARNING);
			$langs->loadLangs(array('main', 'errors'));
			$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorLoginMustBePostMethod");
			$test = false;
		}

		// Validation of login/pass/entity
		// If ok, the variable login will be returned
		// If error, we will put error message in session under the name dol_loginmesg
		if ($test && $goontestloop && GETPOST('actionlogin', 'aZ09') != 'disabled' && (GETPOST('actionlogin', 'aZ09') == 'login' || $dolibarr_main_authentication != 'dolibarr')) {
			// Loop on each test mode defined into $authmode
			// $authmode is an array for example: array('0'=>'dolibarr', '1'=>'googleoauth');
			$oauthmodetotestarray = array('google');
			foreach ($oauthmodetotestarray as $oauthmodetotest) {
				if (in_array($oauthmodetotest.'oauth', $authmode)) {	// This is an authmode that is currently qualified. Do we have to remove it ?
					// If we click on the link to use OAuth authentication or if we go here after a callback return, we do nothing
					if (GETPOST('beforeoauthloginredirect') == $oauthmodetotest || GETPOST('afteroauthloginreturn') == $oauthmodetotest) {
						continue;
					}
					dol_syslog("User did not click on link for OAuth mode ".$oauthmodetotest.", param beforeoauthloginredirect is ".GETPOST('beforeoauthloginredirect')." and param afteroauthloginreturn is ".GETPOST('afteroauthloginreturn')." so we disable check of login for mode ".$oauthmodetotest);
					foreach ($authmode as $tmpkey => $tmpval) {
						if ($tmpval == $oauthmodetotest.'oauth') {
							unset($authmode[$tmpkey]);
							break;
						}
					}
				}
			}

			// The mode 'passkey' is tested alone, and only when the login page submits a login validated by a passkey.
			// A passkey is a two-factor authentication on its own: no TOTP code is asked after it (see dolTotpStartSecondFactor() below).
			if (in_array('passkey', $authmode)) {
				if (GETPOSTINT('afterpasskeyloginreturn')) {
					$authmode = array('passkey');
				} else {
					$authmode = array_values(array_diff($authmode, array('passkey')));
				}
			}

			// Check login for all qualified modes in array $authmode.
			if (!empty($_SESSION['dol_totp_pending']) && GETPOSTISSET('totpcode')) {
				// Second step of a two-factor authentication: the password was validated in the previous request, only the code is checked, against the login and entity kept in session
				$entitytotest = (int) $_SESSION['dol_totp_pending']['entity'];
				$login = dolTotpCheckPendingLogin($db);
				$totpsecondstepdone = ($login ? 1 : 0);
				$totpsecondstepfailed = ($login ? 0 : 1);
			} else {
				unset($_SESSION['dol_totp_pending']);	// A new password step cancels any pending second step
				$login = checkLoginPassEntity($usertotest, $passwordtotest, $entitytotest, $authmode);
				if ($login === '--bad-login-validity--') {
					$login = '';
				}
				if ($login && dolTotpIsAskedAfterAuthMode($conf->authmode)) {
					// The password is right, but a user with a two-factor authentication needs a code before any session is opened. Only the modes with a password typed in the form are concerned: dolibarr, ldap and the ones of modules.
					$login = dolTotpStartSecondFactor($db, $login, $entitytotest);
					$totpaskingforcode = ($login ? 0 : 1);
				}
			}

			if ($login) {
				$dol_authmode = $conf->authmode; // This property is defined only when logged, to say what mode was successfully used
				// Check POST first, then GET (for OIDC callback redirect), then SESSION
				$dol_tz = empty($_POST["tz"]) ? (empty($_GET["tz"]) ? (empty($_SESSION["tz"]) ? '' : $_SESSION["tz"]) : (int) $_GET["tz"]) : $_POST["tz"];
				$dol_tz_string = empty($_POST["tz_string"]) ? (empty($_GET["tz_string"]) ? (empty($_SESSION["tz_string"]) ? '' : $_SESSION["tz_string"]) : $_GET["tz_string"]) : $_POST["tz_string"];
				$dol_tz_string = preg_replace('/\s*\(.+\)$/', '', $dol_tz_string);
				$dol_tz_string = preg_replace('/,/', '/', $dol_tz_string);
				$dol_tz_string = preg_replace('/\s/', '_', $dol_tz_string);
				$dol_dst = 0;
				// Check POST first, then GET (for OIDC callback redirect), then SESSION
				$dol_dst_first = empty($_POST["dst_first"]) ? (empty($_GET["dst_first"]) ? (empty($_SESSION["dst_first"]) ? '' : $_SESSION["dst_first"]) : (int) $_GET["dst_first"]) : $_POST["dst_first"];
				$dol_dst_second = empty($_POST["dst_second"]) ? (empty($_GET["dst_second"]) ? (empty($_SESSION["dst_second"]) ? '' : $_SESSION["dst_second"]) : (int) $_GET["dst_second"]) : $_POST["dst_second"];
				if ($dol_dst_first && $dol_dst_second) {
					include_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
					$datenow = dol_now();
					$datefirst = dol_stringtotime($dol_dst_first);
					$datesecond = dol_stringtotime($dol_dst_second);
					if ($datenow >= $datefirst && $datenow < $datesecond) {
						$dol_dst = 1;
					}
				}
				$dol_screenheight = empty($_POST["screenheight"]) ? (empty($_GET["screenheight"]) ? (empty($_SESSION["dol_screenheight"]) ? '' : $_SESSION["dol_screenheight"]) : (int) $_GET["screenheight"]) : $_POST["screenheight"];
				$dol_screenwidth = empty($_POST["screenwidth"]) ? (empty($_GET["screenwidth"]) ? (empty($_SESSION["dol_screenwidth"]) ? '' : $_SESSION["dol_screenwidth"]) : (int) $_GET["screenwidth"]) : $_POST["screenwidth"];
				//print $datefirst.'-'.$datesecond.'-'.$datenow.'-'.$dol_tz.'-'.$dol_tzstring.'-'.$dol_dst.'-'.sdol_screenheight.'-'.sdol_screenwidth; exit;
			}

			if (!$login && empty($totpaskingforcode)) {		// A password accepted but waiting for a 2FA code is not a failed authentication. A wrong code is one.
				dol_syslog('Bad password, connection refused (see a previous notice message for more info)', LOG_NOTICE);
				// Load translation files required by page
				$langs->loadLangs(array('main', 'errors'));

				// Bad password. No authmode has found a good password.
				// We set a generic message if not defined inside function checkLoginPassEntity or subfunctions
				if (empty($_SESSION["dol_loginmesg"])) {
					$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorBadLoginPassword");
				}

				// Call trigger for the "security events" log
				$user->context['audit'] = (empty($totpsecondstepfailed) ? $langs->trans("ErrorBadLoginPassword") : $langs->trans("TOTPCodeRefused")).' - login='.GETPOST("username", "alpha", 2);

				// Call trigger
				$result = $user->call_trigger('USER_LOGIN_FAILED', $user);
				if ($result < 0) {
					$error++;
				}
				// End call triggers

				// Hooks on failed login
				$action = '';
				$hookmanager->initHooks(array('login'));
				$parameters = array('dol_authmode' => $dol_authmode, 'dol_loginmesg' => $_SESSION["dol_loginmesg"]);
				$reshook = $hookmanager->executeHooks('afterLoginFailed', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
				if ($reshook < 0) {
					$error++;
				}

				// Note: exit is done in next chapter
			}
		}

		// End test login / passwords
		if (!$login || (empty($totpsecondstepdone) && in_array('ldap', $authmode) && !in_array('openid_connect', $authmode) && empty($passwordtotest))) {     // With LDAP we refused empty password because some LDAP are "opened" for anonymous access so connection is a success. The second step of a 2FA posts no password, so it is excluded from this test.
			// No data to test login, so we show the login page.
			dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"]." - action=".GETPOST('action', 'aZ09')." - actionlogin=".GETPOST('actionlogin', 'aZ09')." - showing the login form and exit", LOG_NOTICE);
			if (defined('NOREDIRECTBYMAINTOLOGIN')) {
				// When used with NOREDIRECTBYMAINTOLOGIN set, the http header must already be set when including the main.
				// See example with selectsearchbox.php. This case is reserved for the selectesearchbox.php so we can
				// report a message to ask to login when search ajax component is used after a timeout.
				//top_httphead();
				return 'ERROR_NOT_LOGGED';
			} else {
				if (!empty($_SERVER["HTTP_USER_AGENT"]) && $_SERVER["HTTP_USER_AGENT"] == 'securitytest') {
					http_response_code(401); // It makes easier to understand if session was broken during security tests
				}

				// Show login form
				dol_loginfunction($langs, $conf, (!empty($mysoc) ? $mysoc : ''));	// This include http headers
			}
			exit;
		}

		$resultFetchUser = $user->fetch(0, $login, '', 1, ($entitytotest > 0 ? $entitytotest : -1)); // value for $login was retrieved previously when checking password.

		if ($resultFetchUser <= 0 || $user->isNotIntoValidityDateRange()) {
			dol_syslog('User not found or not valid, connection refused');
			session_destroy();
			session_set_cookie_params(0, '/', null, !(empty($dolibarr_main_force_https) && isHTTPS() === false), true); // Add tag secure and httponly on session cookie (same logic than the initial session cookie setup)
			session_name($sessionname);
			dol_session_start();

			if ($resultFetchUser == 0) {
				// Load translation files required by page
				$langs->loadLangs(array('main', 'errors'));

				$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorCantLoadUserFromDolibarrDatabase", $login);

				$user->context['audit'] = 'ErrorCantLoadUserFromDolibarrDatabase - login='.$login;
			} elseif ($resultFetchUser < 0) {
				$_SESSION["dol_loginmesg"] = $user->error;

				$user->context['audit'] = $user->error;
			} else {
				// Load translation files required by the page
				$langs->loadLangs(array('main', 'errors'));

				$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorLoginDateValidity");

				$user->context['audit'] = $langs->trans("ErrorLoginDateValidity").' - login='.$login;
			}

			// Call trigger
			$result = $user->call_trigger('USER_LOGIN_FAILED', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers


			// Hooks on failed login
			$action = '';
			$hookmanager->initHooks(array('login'));
			$parameters = array('dol_authmode' => $dol_authmode, 'dol_loginmesg' => $_SESSION["dol_loginmesg"]);
			$reshook = $hookmanager->executeHooks('afterLoginFailed', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
			if ($reshook < 0) {
				$error++;
			}

			$paramsurl = [];
			if (GETPOSTINT('textbrowser')) {
				$paramsurl += ['textbrowser' => GETPOSTINT('textbrowser')];
			}
			if (GETPOSTINT('nojs')) {
				$paramsurl += ['nojs' => GETPOSTINT('nojs')];
			}
			if (GETPOST('lang', 'aZ09')) {
				$paramsurl += ['lang' => (string) GETPOST('lang', 'aZ09')];
			}
			header('Location: '.dolBuildUrl(DOL_URL_ROOT . '/index.php', $paramsurl));
			exit;
		} else {
			// User is loaded, we may need to change language for him according to its choice
			if (!empty($user->conf->MAIN_LANG_DEFAULT)) {
				$langs->setDefaultLang($user->conf->MAIN_LANG_DEFAULT);
			}

			if ($entitytotest > 0 && $conf->entity != $entitytotest) {
				// We asked to force login to $entitytotest that differs from default $conf->entity, and we succeed, so
				// we must force conf->entity to the new value, so the rest of the code that load $user->loadRights() and
				// set $_SESSION['dol_entity'] will be done in correct environment.
				$conf->entity = $entitytotest;
			}
		}
	} else {
		// We are already into an authenticated session
		$login = $_SESSION["dol_login"];
		$entity = isset($_SESSION["dol_entity"]) ? $_SESSION["dol_entity"] : 0;
		dol_syslog("- This is an already logged session. _SESSION['dol_login']=".$login." _SESSION['dol_entity']=".$entity, LOG_DEBUG);

		$resultFetchUser = $user->fetch(0, $login, '', 1, ($entity > 0 ? $entity : -1));

		//var_dump(dol_print_date($user->flagdelsessionsbefore, 'dayhour', 'gmt')." ".dol_print_date($_SESSION["dol_logindate"], 'dayhour', 'gmt'));

		if ($resultFetchUser <= 0
			|| ($user->flagdelsessionsbefore && !empty($_SESSION["dol_logindate"]) && $user->flagdelsessionsbefore > $_SESSION["dol_logindate"])
			|| ($user->status != $user::STATUS_ENABLED)
			|| ($user->isNotIntoValidityDateRange())) {
			if ($resultFetchUser <= 0) {
				// Account has been removed after login
				dol_syslog("Can't load user even if session logged. _SESSION['dol_login']=".$login, LOG_WARNING);
			} elseif ($user->flagdelsessionsbefore && !empty($_SESSION["dol_logindate"]) && $user->flagdelsessionsbefore > $_SESSION["dol_logindate"]) {
				// Session is no more valid
				dol_syslog("The user has a date for session invalidation = ".$user->flagdelsessionsbefore." and a session date = ".$_SESSION["dol_logindate"].". We must invalidate its sessions.");
			} elseif ($user->status != $user::STATUS_ENABLED) {
				// User is not enabled
				dol_syslog("The user login is disabled");
			} else {
				// User validity dates are no more valid
				dol_syslog("The user login has a validity between [".$user->datestartvalidity." and ".$user->dateendvalidity."], current date is ".dol_now());
			}
			session_destroy();
			session_set_cookie_params(0, '/', null, !(empty($dolibarr_main_force_https) && isHTTPS() === false), true); // Add tag secure and httponly on session cookie (same logic than the initial session cookie setup)
			session_name($sessionname);
			dol_session_start();

			if ($resultFetchUser == 0) {
				if (is_object($langs)) {	// $langs is null when the page defines NOREQUIRETRAN (ajax pages)
					$langs->loadLangs(array('main', 'errors'));

					$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorCantLoadUserFromDolibarrDatabase", $login);
				} else {
					$_SESSION["dol_loginmesg"] = 'ErrorCantLoadUserFromDolibarrDatabase';
				}

				$user->context['audit'] = 'ErrorCantLoadUserFromDolibarrDatabase - login='.$login;
			} elseif ($resultFetchUser < 0) {
				$_SESSION["dol_loginmesg"] = $user->error;

				$user->context['audit'] = $user->error;
			} else {
				if (is_object($langs)) {	// $langs is null when the page defines NOREQUIRETRAN (ajax pages)
					$langs->loadLangs(array('main', 'errors'));

					$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorSessionInvalidatedAfterPasswordChange");
				} else {
					$_SESSION["dol_loginmesg"] = 'ErrorSessionInvalidatedAfterPasswordChange';
				}

				$user->context['audit'] = 'ErrorUserSessionWasInvalidated - login='.$login;
			}

			// Call trigger
			$result = $user->call_trigger('USER_LOGIN_FAILED', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers

			// Hooks on failed login
			$action = '';
			$hookmanager->initHooks(array('login'));
			$parameters = array('dol_authmode' => (string) $dol_authmode, 'dol_loginmesg' => $_SESSION["dol_loginmesg"]);
			$reshook = $hookmanager->executeHooks('afterLoginFailed', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
			if ($reshook < 0) {
				$error++;
			}

			$paramsurl = array();
			if (GETPOSTINT('textbrowser')) {
				$paramsurl[] = 'textbrowser='.GETPOSTINT('textbrowser');
			}
			if (GETPOSTINT('nojs')) {
				$paramsurl[] = 'nojs='.GETPOSTINT('nojs');
			}
			if (GETPOST('lang', 'aZ09')) {
				$paramsurl[] = 'lang='.GETPOST('lang', 'aZ09');
			}

			header('Location: '.DOL_URL_ROOT.'/index.php'.(count($paramsurl) ? '?'.implode('&', $paramsurl) : ''));
			exit;
		} else {
			// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
			$hookmanager->initHooks(array('main'));

			// Code for search criteria persistence.
			if (!empty($_GET['save_lastsearch_values']) && !empty($_SERVER["HTTP_REFERER"])) {    // We must use $_GET here
				$relativepathstring = preg_replace('/\?.*$/', '', $_SERVER["HTTP_REFERER"]);
				$relativepathstring = preg_replace('/^https?:\/\/[^\/]*/', '', $relativepathstring); // Get full path except host server
				// Clean $relativepathstring
				if (constant('DOL_URL_ROOT')) {
					$relativepathstring = preg_replace('/^'.preg_quote(constant('DOL_URL_ROOT'), '/').'/', '', $relativepathstring);
				}
				$relativepathstring = preg_replace('/^\//', '', $relativepathstring);
				$relativepathstring = preg_replace('/^custom\//', '', $relativepathstring);
				//var_dump($relativepathstring);

				// We click on a link that leave a page we have to save search criteria, contextpage, limit and page and mode. We save them from tmp to no tmp
				if (!empty($_SESSION['lastsearch_values_tmp_'.$relativepathstring])) {
					$_SESSION['lastsearch_values_'.$relativepathstring] = $_SESSION['lastsearch_values_tmp_'.$relativepathstring];
					unset($_SESSION['lastsearch_values_tmp_'.$relativepathstring]);
				}
				if (!empty($_SESSION['lastsearch_contextpage_tmp_'.$relativepathstring])) {
					$_SESSION['lastsearch_contextpage_'.$relativepathstring] = $_SESSION['lastsearch_contextpage_tmp_'.$relativepathstring];
					unset($_SESSION['lastsearch_contextpage_tmp_'.$relativepathstring]);
				}
				if (!empty($_SESSION['lastsearch_limit_tmp_'.$relativepathstring]) && $_SESSION['lastsearch_limit_tmp_'.$relativepathstring] != $conf->liste_limit) {
					$_SESSION['lastsearch_limit_'.$relativepathstring] = $_SESSION['lastsearch_limit_tmp_'.$relativepathstring];
					unset($_SESSION['lastsearch_limit_tmp_'.$relativepathstring]);
				}
				if (!empty($_SESSION['lastsearch_page_tmp_'.$relativepathstring]) && $_SESSION['lastsearch_page_tmp_'.$relativepathstring] > 0) {
					$_SESSION['lastsearch_page_'.$relativepathstring] = $_SESSION['lastsearch_page_tmp_'.$relativepathstring];
					unset($_SESSION['lastsearch_page_tmp_'.$relativepathstring]);
				}
				if (!empty($_SESSION['lastsearch_mode_tmp_'.$relativepathstring])) {
					$_SESSION['lastsearch_mode_'.$relativepathstring] = $_SESSION['lastsearch_mode_tmp_'.$relativepathstring];
					unset($_SESSION['lastsearch_mode_tmp_'.$relativepathstring]);
				}
			}
			if (!empty($_GET['save_pageforbacktolist']) && !empty($_SERVER["HTTP_REFERER"])) {    // We must use $_GET here
				if (empty($_SESSION['pageforbacktolist'])) {
					$pageforbacktolistarray = array();
				} else {
					$pageforbacktolistarray = $_SESSION['pageforbacktolist'];
				}
				$tmparray = explode(':', $_GET['save_pageforbacktolist'], 2);
				if (!empty($tmparray[0]) && !empty($tmparray[1])) {
					$pageforbacktolistarray[$tmparray[0]] = $tmparray[1];
					$_SESSION['pageforbacktolist'] = $pageforbacktolistarray;
				}
			}

			$action = '';
			$parameters = array();
			$reshook = $hookmanager->executeHooks('updateSession', $parameters, $user, $action);
			if ($reshook < 0) {
				setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
			}
		}
	}

	// Is it a new session that has started ?
	// If we are here, this means authentication was successful.
	if (!isset($_SESSION["dol_login"])) {
		// New session for this login has started.
		$error = 0;

		// The authentication has just succeeded: a fresh session id, so an id known before the login (session fixation) is worth nothing
		if (session_status() === PHP_SESSION_ACTIVE && !session_regenerate_id(true)) {
			dol_syslog("Session id could not be regenerated after the login", LOG_WARNING);
		}

		// Store value into session (values always stored)
		$_SESSION["dol_login"] = $user->login;
		$_SESSION["dol_logindate"] = dol_now('gmt');
		$_SESSION["dol_authmode"] = isset($dol_authmode) ? $dol_authmode : '';
		$_SESSION["dol_tz"] = isset($dol_tz) ? $dol_tz : '';
		$_SESSION["dol_tz_string"] = isset($dol_tz_string) ? $dol_tz_string : '';
		$_SESSION["dol_dst"] = isset($dol_dst) ? $dol_dst : '';
		$_SESSION["dol_dst_observed"] = isset($dol_dst_observed) ? $dol_dst_observed : '';
		$_SESSION["dol_dst_first"] = isset($dol_dst_first) ? $dol_dst_first : '';
		$_SESSION["dol_dst_second"] = isset($dol_dst_second) ? $dol_dst_second : '';
		$_SESSION["dol_screenwidth"] = isset($dol_screenwidth) ? $dol_screenwidth : '';
		$_SESSION["dol_screenheight"] = isset($dol_screenheight) ? $dol_screenheight : '';
		$_SESSION["dol_company"] = getDolGlobalString("MAIN_INFO_SOCIETE_NOM");
		$_SESSION["dol_entity"] = $conf->entity;
		// Store value into session (values stored only if defined)
		// Note: do not store the hide-menu flags when the login was done from inside a dialog popup iframe
		// (dol_openinpopup set, for example after a session timeout inside a popup opened by
		// dolButtonToOpenUrlInDialogPopup()), otherwise the whole session loses its menus.
		if (!empty($dol_hide_topmenu) && !GETPOST('dol_openinpopup', 'aZ09')) {
			$_SESSION['dol_hide_topmenu'] = $dol_hide_topmenu;
		}
		if (!empty($dol_hide_leftmenu) && !GETPOST('dol_openinpopup', 'aZ09')) {
			$_SESSION['dol_hide_leftmenu'] = $dol_hide_leftmenu;
		}
		if (!empty($dol_optimize_smallscreen)) {
			$_SESSION['dol_optimize_smallscreen'] = $dol_optimize_smallscreen;
		}
		if (!empty($dol_no_mouse_hover)) {
			$_SESSION['dol_no_mouse_hover'] = $dol_no_mouse_hover;
		}
		if (!empty($dol_use_jmobile)) {
			$_SESSION['dol_use_jmobile'] = $dol_use_jmobile;
		}

		dol_syslog("This is a new started user session. _SESSION['dol_login']=".$_SESSION["dol_login"]." Session id=".session_id());

		// With sessions stored in database nothing locks the session during a request (the file handler
		// of PHP does). The id of this session is new, and the browser gets it with the first bytes of
		// the page: the stylesheets and scripts of the page are then asked with it while this request
		// still runs. If the login is only saved at the end of the request, they read a session that is
		// not authenticated yet and may save it back after this request has saved the login, which
		// logs the user out on the next page. So save the authenticated session now, before any output.
		if (!empty($php_session_save_handler) && $php_session_save_handler == 'db' && session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
			dol_session_start();
		}

		// Enforce the max number of concurrent sessions per user (only when sessions are stored in database).
		// Opening this new session evicts the user's oldest sessions above the limit, logging those browsers out.
		if (!empty($php_session_save_handler) && $php_session_save_handler == 'db' && !empty($conf->file->main_limit_sessions_per_user) && (int) $conf->file->main_limit_sessions_per_user > 0) {
			dolSessionsLimitForUser($user->id, (int) $conf->file->main_limit_sessions_per_user, session_id());
		}

		$db->begin();

		$user->update_last_login_date();

		$loginfo = 'TZ='.$_SESSION["dol_tz"].';TZString='.$_SESSION["dol_tz_string"].';Screen='.$_SESSION["dol_screenwidth"].'x'.$_SESSION["dol_screenheight"];
		$loginfo .= ' - authmode='.$dol_authmode.' - entity='.$conf->entity;

		// Call triggers for the "security events" log
		$user->context['audit'] = $loginfo;
		$user->context['authentication_method'] = $dol_authmode;

		// Call trigger
		$result = $user->call_trigger('USER_LOGIN', $user);
		if ($result < 0) {
			$error++;
		}
		// End call triggers

		// Hooks on successful login
		$action = '';
		$hookmanager->initHooks(array('login'));
		$parameters = array('dol_authmode' => $dol_authmode, 'dol_loginfo' => $loginfo);
		$reshook = $hookmanager->executeHooks('afterLogin', $parameters, $user, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook < 0) {
			$error++;
		}

		if ($error) {
			$db->rollback();
			session_destroy();
			dol_print_error($db, 'Error in some triggers USER_LOGIN or in some hooks afterLogin');
			exit;
		} else {
			$db->commit();
		}

		// Change landing page if defined.
		$landingpage = getDolUserString('MAIN_LANDING_PAGE', getDolGlobalString('MAIN_LANDING_PAGE'));
		if (!empty($landingpage)) {    // Example: /index.php
			$newpath = dol_buildpath($landingpage, 1);
			if ($_SERVER["PHP_SELF"] != $newpath) {   // not already on landing page (avoid infinite loop)
				header('Location: '.$newpath);
				exit;
			}
		}
	}

	// Check if user must change password at next login. The mode is read from the session: $dol_authmode is set only by the login request.
	if (!empty($user->force_pass_change) && (empty($_SESSION['dol_authmode']) ? '' : $_SESSION['dol_authmode']) == 'dolibarr') {
		// redirect to a simple page with only one action is possible : change your password
		$allowedpages = array('/user/changepassword.php', '/user/logout.php');
		$currentpage = $_SERVER['SCRIPT_NAME'];	// Not PHP_SELF, which ends with the path info anybody can add to the URL (/societe/list.php/user/logout.php)
		$isallowed = false;
		foreach ($allowedpages as $page) {
			if (preg_match('/'.preg_quote($page, '/').'$/', $currentpage)) {
				$isallowed = true;
				break;
			}
		}
		if (!$isallowed) {
			header('Location: '.DOL_URL_ROOT.'/user/changepassword.php');
			exit;
		}
	}

	// Check if user must set up a two-factor authentication before going further: when the security setup requires one and it is not done yet,
	// only the setup page of the user, the logout and the page of a password to change (asked for first) can be reached. Checked on every page.
	if (getDolGlobalString('MAIN_SECURITY_ALLOW_TOTP') && (getDolGlobalInt('MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL') || getDolGlobalInt('MAIN_SECURITY_TOTP_REQUIRED_FOR_EXTERNAL') || getDolGlobalString('MAIN_SECURITY_TOTP_REQUIRED_FOR_GROUPS'))) {
		include_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
		if (dolTotpMustEnroll($db, $user)) {
			// SCRIPT_NAME and not PHP_SELF, which ends with the path info anybody can add to the URL (/societe/list.php/user/logout.php)
			$isallowed = ((preg_match('/\/user\/credentials\.php$/', $_SERVER['SCRIPT_NAME']) && GETPOSTINT('id') == $user->id) || preg_match('/\/user\/(logout|changepassword)\.php$/', $_SERVER['SCRIPT_NAME']));
			// A passkey fulfills the requirement too: the page to add one and its ajax component can also be reached
			include_once DOL_DOCUMENT_ROOT.'/core/lib/passkey.lib.php';
			if (!$isallowed && passkeyIsEnabled()) {
				$isallowed = ((preg_match('/\/user\/passkeys\.php$/', $_SERVER['SCRIPT_NAME']) && (!GETPOSTINT('id') || GETPOSTINT('id') == $user->id)) || preg_match('/\/core\/ajax\/passkeyregister\.php$/', $_SERVER['SCRIPT_NAME']));
			}
			if (!$isallowed) {
				header('Location: '.DOL_URL_ROOT.'/user/credentials.php?id='.((int) $user->id));
				exit;
			}
		}
	}

	// If user admin, we force the rights-based modules
	if ($user->admin) {
		$user->rights->user->user->lire = 1;
		$user->rights->user->user->creer = 1;
		$user->rights->user->user->password = 1;
		$user->rights->user->user->supprimer = 1;
		$user->rights->user->self->creer = 1;
		$user->rights->user->self->password = 1;

		//Required if advanced permissions are used with MAIN_USE_ADVANCED_PERMS
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			if (!$user->hasRight('user', 'user_advance')) {
				$user->rights->user->user_advance = new stdClass(); // To avoid warnings
			}
			if (!$user->hasRight('user', 'self_advance')) {
				$user->rights->user->self_advance = new stdClass(); // To avoid warnings
			}
			if (!$user->hasRight('user', 'group_advance')) {
				$user->rights->user->group_advance = new stdClass(); // To avoid warnings
			}

			$user->rights->user->user_advance->readperms = 1;
			$user->rights->user->user_advance->write = 1;
			$user->rights->user->self_advance->readperms = 1;
			$user->rights->user->self_advance->writeperms = 1;
			$user->rights->user->group_advance->read = 1;
			$user->rights->user->group_advance->readperms = 1;
			$user->rights->user->group_advance->write = 1;
			$user->rights->user->group_advance->delete = 1;
		}
	}

	/*
	 * Overwrite some configs globals (try to avoid this and have code to use instead $user->conf->xxx)
	 */

	// Set liste_limit from user setup
	if (isset($user->conf->MAIN_SIZE_LISTE_LIMIT)) {	// If a user setup exists
		$conf->liste_limit = getDolUserInt('MAIN_SIZE_LISTE_LIMIT'); // Can be 0
	}
	if ((int) $conf->liste_limit <= 0) {
		// Mode automatic.
		$conf->liste_limit = getListLimitFromScreenHeight();
	}
	// Overwrite main_checkbox_left_column from user setup
	if (isset($user->conf->MAIN_CHECKBOX_LEFT_COLUMN)) {	// If a user setup exists
		$conf->main_checkbox_left_column = getDolUserInt('MAIN_CHECKBOX_LEFT_COLUMN'); // Can be 0
	}

	// Replace conf->css by personalized value if theme not forced
	if (!getDolGlobalString('MAIN_FORCETHEME') && getDolUserString('MAIN_THEME')) {
		$conf->theme = getDolUserString('MAIN_THEME');
		$conf->css = "/theme/".$conf->theme."/style.css.php";
	}
} else {
	// We may have NOLOGIN set, but NOREQUIREUSER not
	if (!empty($user) && method_exists($user, 'loadDefaultValues') && !defined('NODEFAULTVALUES')) {
		$user->loadDefaultValues();		// Load default values for everybody (works even if $user->id = 0
	}
}


// Case forcing style from url
if (GETPOST('theme', 'aZ09')) {
	$conf->theme = GETPOST('theme', 'aZ09', 1);
	$conf->css = "/theme/".$conf->theme."/style.css.php";
}

// Set javascript option
if (GETPOSTINT('nojs')) {  // If javascript was not disabled on URL
	$conf->use_javascript_ajax = 0;
} else {
	if (getDolUserString('MAIN_DISABLE_JAVASCRIPT')) {
		$conf->use_javascript_ajax = !getDolUserString('MAIN_DISABLE_JAVASCRIPT') ? 1 : 0;
	}
}

// Set MAIN_OPTIMIZEFORTEXTBROWSER for user (must be after login part)
if (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') && getDolUserString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
	$conf->global->MAIN_OPTIMIZEFORTEXTBROWSER = getDolUserString('MAIN_OPTIMIZEFORTEXTBROWSER');
	if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') == 1) {
		$conf->global->THEME_TOPMENU_DISABLE_IMAGE = 1;
	}
}
//var_dump($conf->global->THEME_TOPMENU_DISABLE_IMAGE);
//var_dump($user->conf->THEME_TOPMENU_DISABLE_IMAGE);

// set MAIN_OPTIMIZEFORCOLORBLIND for user
$conf->global->MAIN_OPTIMIZEFORCOLORBLIND = getDolUserString('MAIN_OPTIMIZEFORCOLORBLIND');

// Set terminal output option according to conf->browser.
if (GETPOSTINT('dol_hide_leftmenu') || !empty($_SESSION['dol_hide_leftmenu'])) {
	$conf->dol_hide_leftmenu = 1;
}
if (GETPOSTINT('dol_hide_topmenu') || !empty($_SESSION['dol_hide_topmenu'])) {
	$conf->dol_hide_topmenu = 1;
}
if (GETPOSTINT('dol_optimize_smallscreen') || !empty($_SESSION['dol_optimize_smallscreen'])) {
	$conf->dol_optimize_smallscreen = 1;
}
if (GETPOSTINT('dol_no_mouse_hover') || !empty($_SESSION['dol_no_mouse_hover'])) {
	$conf->dol_no_mouse_hover = 1;
}
if (GETPOSTINT('dol_use_jmobile') || !empty($_SESSION['dol_use_jmobile'])) {
	$conf->dol_use_jmobile = 1;
}
// If not on Desktop
if (!empty($conf->browser->layout) && $conf->browser->layout != 'classic') {
	$conf->dol_no_mouse_hover = 1;
}

// If on smartphone or optimized for small screen
if ((!empty($conf->browser->layout) && $conf->browser->layout == 'phone')
			|| (!empty($_SESSION['dol_screenwidth']) && $_SESSION['dol_screenwidth'] < 400)
			|| (!empty($_SESSION['dol_screenheight']) && $_SESSION['dol_screenheight'] < 400
				|| getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER'))
) {
	$conf->dol_optimize_smallscreen = 1;

	if (getDolGlobalInt('PRODUIT_DESC_IN_FORM') == 1) {
		$conf->global->PRODUIT_DESC_IN_FORM_ACCORDING_TO_DEVICE = 0;	// This was set to PRODUIT_DESC_IN_FORM and is forced to 0 if smartphone in this case
	}
}
// Replace themes bugged with jmobile with eldy
if (!empty($conf->dol_use_jmobile) && in_array($conf->theme, array('bureau2crea', 'cameleo', 'amarok'))) {
	$conf->theme = 'eldy';
	$conf->css = "/theme/".$conf->theme."/style.css.php";
}

if (!defined('NOREQUIRETRAN')) {
	if (!GETPOST('lang', 'aZ09')) {	// If language was not forced on URL
		// If user has chosen its own language
		if (!empty($user->conf->MAIN_LANG_DEFAULT)) {
			// If different than current language
			//print ">>>".$langs->getDefaultLang()."-".$user->conf->MAIN_LANG_DEFAULT;
			if ($langs->getDefaultLang() != $user->conf->MAIN_LANG_DEFAULT) {
				$langs->setDefaultLang($user->conf->MAIN_LANG_DEFAULT);
			}
		}
	}
}

if (!defined('NOLOGIN')) {
	// If the login is not recovered, it is identified with an account that does not exist.
	// Hacking attempt?
	if (!$user->login) {
		accessforbidden();
	}

	// Check if user is active
	if ($user->status < 1) {
		// If not active, we refuse the user
		$langs->loadLangs(array("errors", "other"));
		dol_syslog("Authentication KO as login is disabled", LOG_NOTICE);
		accessforbidden("ErrorLoginDisabled");
	}

	// Load permissions for entity = $conf->entity
	$user->loadRights();
}

dol_syslog("--- Access to ".(empty($_SERVER["REQUEST_METHOD"]) ? '' : $_SERVER["REQUEST_METHOD"].' ').$_SERVER["PHP_SELF"].' - action='.GETPOST('action', 'aZ09').', massaction='.GETPOST('massaction', 'aZ09').(defined('NOTOKENRENEWAL') ? ' NOTOKENRENEWAL='.constant('NOTOKENRENEWAL') : ''), LOG_NOTICE);
//Another call for easy debug
//dol_syslog("Access to ".$_SERVER["PHP_SELF"].' '.$_SERVER["HTTP_REFERER"].' GET='.join(',',array_keys($_GET)).'->'.join(',',$_GET).' POST:'.join(',',array_keys($_POST)).'->'.join(',',$_POST));

// Load main languages files
if (!defined('NOREQUIRETRAN')) {
	// Load translation files required by page
	$langs->loadLangs(array('main', 'dict'));

	// accesskey is for Windows or Linux:  ALT + key for chrome, ALT + SHIFT + KEY for firefox
	// accesskey is for Mac:               CTRL + Option + key for all browsers

	// Note: $con->browser->os and $conf->browser->name may not be defined if we are in CLI mode.
	$conf->browser->stringforfirstkey = $langs->transnoentities("KeyboardShortcut");
	if (!empty($conf->browser->os) && $conf->browser->os == 'macintosh') {
		$conf->browser->stringforfirstkey .= ' CTRL + Option +';
	} else {
		if (!empty($conf->browser->name) && $conf->browser->name == 'chrome') {
			$conf->browser->stringforfirstkey .= ' ALT +';
		} elseif (!empty($conf->browser->name) && $conf->browser->name == 'firefox') {
			$conf->browser->stringforfirstkey .= ' ALT + SHIFT +';
		} else {
			$conf->browser->stringforfirstkey .= ' CTL +';
		}
	}
}

// Define some constants used for style of arrays
$bc = array(0 => 'class="impair"', 1 => 'class="pair"');
$bcdd = array(0 => 'class="drag drop oddeven"', 1 => 'class="drag drop oddeven"');
$bcnd = array(0 => 'class="nodrag nodrop nohover"', 1 => 'class="nodrag nodrop nohoverpair"'); // Used for tr to add new lines

// Define messages variables
$mesg = '';
$warning = '';
$error = 0;
// deprecated, see setEventMessages() and dol_htmloutput_events()
$mesgs = array();
$warnings = array();
$errors = array();

// Constants used to defined number of lines in textarea
if (empty($conf->browser->firefox)) {
	define('ROWS_1', 1);
	define('ROWS_2', 2);
	define('ROWS_3', 3);
	define('ROWS_4', 4);
	define('ROWS_5', 5);
	define('ROWS_6', 6);
	define('ROWS_7', 7);
	define('ROWS_8', 8);
	define('ROWS_9', 9);
} else {
	define('ROWS_1', 0);
	define('ROWS_2', 1);
	define('ROWS_3', 2);
	define('ROWS_4', 3);
	define('ROWS_5', 4);
	define('ROWS_6', 5);
	define('ROWS_7', 6);
	define('ROWS_8', 7);
	define('ROWS_9', 8);
}

$heightforframes = 52;	// Used by frames.php page

// Run monthly leave accrual on the first authenticated application access of the month.
// Public pages, asset/Ajax requests and settings submissions must not trigger this update.
if (!defined('NOLOGIN') && !defined('NOREQUIREDB') && !defined('NOREQUIREUSER') && !defined('NOREQUIREHTML')
	&& !defined('NOREQUIRETRAN') && $_SERVER['REQUEST_METHOD'] === 'GET'
	&& $user->id > 0 && empty($user->socid) && isModEnabled('holiday')
	&& in_array(getDolGlobalInt('HOLIDAY_BALANCE_UPDATE_BY_CRON'), array(0, 2), true)) {
	// Session caching belongs to the application entry point, not the business object.
	$holidayBalanceUpdateMonth = dol_print_date(dol_now(), '%Y%m');
	if (!isset($_SESSION['holiday_balance_update_month'][$conf->entity])
		|| $_SESSION['holiday_balance_update_month'][$conf->entity] !== $holidayBalanceUpdateMonth) {
		require_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';
		$holidayBalanceUpdater = new Holiday($db);
		if ($holidayBalanceUpdater->updateBalance(true) < 0) {
			dol_syslog('Monthly leave balance update on application access failed: '.$holidayBalanceUpdater->error, LOG_ERR);
		} else {
			$_SESSION['holiday_balance_update_month'][$conf->entity] = $holidayBalanceUpdateMonth;
		}
	}
}

// Init menu manager
if (!defined('NOREQUIREMENU')) {
	if (empty($user->socid)) {    // If internal user or not defined
		$conf->standard_menu = getDolGlobalString('MAIN_MENU_STANDARD_FORCED', getDolGlobalString('MAIN_MENU_STANDARD', 'eldy_menu.php'));
	} else {
		// If external user
		$conf->standard_menu = getDolGlobalString('MAIN_MENUFRONT_STANDARD_FORCED', getDolGlobalString('MAIN_MENUFRONT_STANDARD', 'eldy_menu.php'));
	}

	// Load the menu manager (only if not already done)
	$file_menu = $conf->standard_menu;
	if (GETPOST('menu', 'alpha')) {
		$file_menu = GETPOST('menu', 'alpha'); // example: menu=eldy_menu.php
	}

	if (!class_exists('MenuManager')) {
		$menufound = 0;
		$dirmenus = array_merge(array("/core/menus/"), (array) $conf->modules_parts['menus']);
		foreach ($dirmenus as $dirmenu) {
			$menufound = dol_include_once($dirmenu."standard/".$file_menu);
			if (class_exists('MenuManager')) {
				break;
			}
		}
		if (!class_exists('MenuManager')) {	// If failed to include, we try with standard eldy_menu.php
			dol_syslog("You define a menu manager '".$file_menu."' that can not be loaded.", LOG_WARNING);
			$file_menu = 'eldy_menu.php';
			include_once DOL_DOCUMENT_ROOT."/core/menus/standard/".$file_menu;
		}
	}
	// @phan-suppress-next-line PhanRedefinedClassReference
	$menumanager = new MenuManager($db, empty($user->socid) ? 0 : 1);
	// @phan-suppress-next-line PhanRedefinedClassReference
	$menumanager->loadMenu();
}

if (!empty(GETPOST('seteventmessages', 'alpha'))) {
	$message = GETPOST('seteventmessages', 'alpha');
	$messages  = explode(',', $message);
	foreach ($messages as $key => $msg) {
		$tmp = explode(':', $msg);
		setEventMessages($tmp[0], null, !empty($tmp[1]) ? $tmp[1] : 'mesgs');
	}
}

// Functions

if (!function_exists("llxHeader")) {
	/**
	 *	Show HTML header HTML + BODY + Top menu + left menu + DIV
	 *
	 * Note: also called by functions.lib:recordNotFound
	 *
	 * @param 	string 			$head				Optional head lines
	 * @param 	string 			$title				HTML title
	 * @param	string			$help_url			Url links to help page
	 * 		                            			Syntax is: For a wiki page: EN:EnglishPage|FR:FrenchPage|ES:SpanishPage|DE:GermanPage
	 *                                  			For other external page: http://server/url
	 * @param	string			$target				Target to use on links
	 * @param 	int<0,1>		$disablejs			More content into html header
	 * @param 	int<0,1>		$disablehead		More content into html header
	 * @param 	string[]|string  	$arrayofjs			Array of complementary js files
	 * @param 	string[]|string  	$arrayofcss			Array of complementary css files
	 * @param	string			$morequerystring	Query string to add to the link "print" to get same parameters (use only if autodetect fails)
	 * @param   string  		$morecssonbody      More CSS on body tag. For example 'classforhorizontalscrolloftabs'.
	 * @param	string			$replacemainareaby	Replace call to main_area() by a print of this string
	 * @param	int				$disablenofollow	Disable the "nofollow" on meta robot header
	 * @param	int				$disablenoindex		Disable the "noindex" on meta robot header
	 * @return	void
	 * @phan-suppress PhanRedefineFunction
	 */
	function llxHeader($head = '', $title = '', $help_url = '', $target = '', $disablejs = 0, $disablehead = 0, $arrayofjs = '', $arrayofcss = '', $morequerystring = '', $morecssonbody = '', $replacemainareaby = '', $disablenofollow = 0, $disablenoindex = 0)
	{
		global $conf, $hookmanager;

		$parameters = array(
			'head' => & $head,
			'title' => & $title,
			'help_url' => & $help_url,
			'target' => & $target,
			'disablejs' => & $disablejs,
			'disablehead' => & $disablehead,
			'arrayofjs' => & $arrayofjs,
			'arrayofcss' => & $arrayofcss,
			'morequerystring' => & $morequerystring,
			'morecssonbody' => & $morecssonbody,
			'replacemainareaby' => & $replacemainareaby,
			'disablenofollow' => & $disablenofollow,
			'disablenoindex' => & $disablenoindex

		);
		$reshook = $hookmanager->executeHooks('llxHeader', $parameters);
		if ($reshook > 0) {
			print $hookmanager->resPrint;
			return;
		}

		// html header
		top_htmlhead($head, $title, $disablejs, $disablehead, $arrayofjs, $arrayofcss, 0, $disablenofollow, $disablenoindex);

		$tmpcsstouse = 'sidebar-collapse'.($morecssonbody ? ' '.$morecssonbody : '');
		// If theme MD and classic layer, we open the menulayer by default.
		if ($conf->theme == 'md' && !in_array($conf->browser->layout, array('phone', 'tablet')) && !getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			global $mainmenu;
			if ($mainmenu != 'website') {
				$tmpcsstouse = $morecssonbody; // We do not use sidebar-collpase by default to have menuhider open by default.
			}
		}

		if (getDolGlobalString('MAIN_OPTIMIZEFORCOLORBLIND')) {
			$tmpcsstouse .= ' colorblind-'.strip_tags(getDolGlobalString('MAIN_OPTIMIZEFORCOLORBLIND'));
		}

		if (GETPOST('dol_openinpopup', 'aZ09')) {
			$tmpcsstouse .= ' dol_openinpopup';
		}

		// The spell checker of the browser is disabled for the whole page (the attribute is inherited by all the
		// fields of all the forms). It is enabled back only on the fields where it is useful (free text, see DolEditor).
		print '<body id="mainbody" class="'.$tmpcsstouse.'" spellcheck="false">'."\n";

		// top menu and left menu area
		if ((empty($conf->dol_hide_topmenu) || GETPOSTINT('dol_invisible_topmenu')) && !GETPOST('dol_openinpopup', 'aZ09')) {
			top_menu($head, $title, $target, $disablejs, $disablehead, $arrayofjs, $arrayofcss, $morequerystring, $help_url);
		}

		if (empty($conf->dol_hide_leftmenu) && !GETPOST('dol_openinpopup', 'aZ09')) {
			left_menu('', $help_url, '', array(), 1, $title, 1); // $menumanager is retrieved with a global $menumanager inside this function
		}

		// main area
		if ($replacemainareaby) {
			print $replacemainareaby;
			return;
		}

		main_area($title);
	}
}


/**
 *  Show HTTP header. Called by top_htmlhead().
 *
 *  @param  string  	$contenttype    Content type. For example, 'text/html'
 *  @param	int<0,1>	$forcenocache	Force disabling of cache for the page
 *  @return	void
 */
function top_httphead($contenttype = 'text/html', $forcenocache = 0)
{
	global $db, $conf, $hookmanager;

	if ($contenttype != 'none') {
		if ($contenttype == 'text/html') {
			header("Content-Type: text/html; charset=".$conf->file->character_set_client);
		} else {
			header("Content-Type: ".$contenttype);
		}
	}

	// Security options

	// X-Content-Type-Options
	header("X-Content-Type-Options: nosniff"); // With the nosniff option, if the server says the content is text/html, the browser will render it as text/html (note that most browsers now force this option to on)

	// X-Frame-Options
	if (!defined('XFRAMEOPTIONS_ALLOWALL')) {
		header("X-Frame-Options: SAMEORIGIN"); // By default, frames allowed only if on same domain (stop some XSS attacks)
	} else {
		header("X-Frame-Options: ALLOWALL");
	}

	if (getDolGlobalString('MAIN_SECURITY_FORCE_ACCESS_CONTROL_ALLOW_ORIGIN')) {
		$tmpurl = constant('DOL_MAIN_URL_ROOT');
		$tmpurl = preg_replace('/^(https?:\/\/[^\/]+)\/.*$/', '\1', $tmpurl);
		header('Access-Control-Allow-Origin: '.$tmpurl);
		header('Vary: Origin');
	}

	// X-XSS-Protection
	//header("X-XSS-Protection: 1");      		// XSS filtering protection of some browsers (note: use of Content-Security-Policy is more efficient). Disabled as deprecated.

	// Content-Security-Policy-Report-Only
	if (!defined('MAIN_SECURITY_FORCECSPRO')) {
		// If CSP not forced from the page

		// A default security policy that keep usage of js external component like ckeditor, stripe, google, working
		// For example: to restrict to only local resources, except for css (cloudflare+google), and js (transifex + google tags) and object/iframe (youtube)
		// default-src 'self'; style-src: https://cdnjs.cloudflare.com https://fonts.googleapis.com; script-src: https://cdn.transifex.com https://www.googletagmanager.com; object-src https://youtube.com; frame-src https://youtube.com; img-src: *;
		// For example, to restrict everything to itself except img that can be on other servers:
		// default-src 'self'; img-src *;
		// Pre-existing site that uses too much js code to fix but wants to ensure resources are loaded only over https and disable plugins:
		// default-src https: 'unsafe-inline' 'unsafe-eval'; object-src 'none'
		//
		// $contentsecuritypolicy = "frame-ancestors 'self'; img-src * data:; font-src *; default-src 'self' 'unsafe-inline' 'unsafe-eval' *.paypal.com *.stripe.com *.google.com *.googleapis.com *.google-analytics.com *.googletagmanager.com;";
		// $contentsecuritypolicy = "frame-ancestors 'self'; img-src * data:; font-src *; default-src *; script-src 'self' 'unsafe-inline' *.paypal.com *.stripe.com *.google.com *.googleapis.com *.google-analytics.com *.googletagmanager.com; style-src 'self' 'unsafe-inline'; connect-src 'self';";
		$contentsecuritypolicy = getDolGlobalString('MAIN_SECURITY_FORCECSPRO');

		if (!is_object($hookmanager)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($db);
		}
		$hookmanager->initHooks(array("main"));

		$parameters = array('contentsecuritypolicy' => $contentsecuritypolicy, 'mode' => 'reportonly');
		$result = $hookmanager->executeHooks('setContentSecurityPolicy', $parameters); // Note that $action and $object may have been modified by some hooks
		if ($result > 0) {
			$contentsecuritypolicy = $hookmanager->resPrint; // Replace CSP
		} else {
			$contentsecuritypolicy .= $hookmanager->resPrint; // Concat CSP
		}

		// Add Dolibarr to Content-Security-Policy
		if (!preg_match('/dolibarr\.org/', $contentsecuritypolicy)) {
			$contentsecuritypolicy = preg_replace('/default-src \'self\'/', 'default-src \'self\' *.dolibarr.org', $contentsecuritypolicy);
		}
		// Add Gravatar to Content-Security-Policy when module Gravatar is enabled (images are loaded from www.gravatar.com)
		if (isModEnabled('gravatar') && !preg_match('/gravatar\.com/', $contentsecuritypolicy)) {
			if (preg_match('/img-src /', $contentsecuritypolicy)) {
				$contentsecuritypolicy = preg_replace('/img-src /', 'img-src *.gravatar.com ', $contentsecuritypolicy);
			} else {
				$contentsecuritypolicy = preg_replace('/default-src \'self\'/', 'default-src \'self\' *.gravatar.com', $contentsecuritypolicy);
			}
		}

		if (!empty($contentsecuritypolicy)) {
			header("Content-Security-Policy-Report-Only: ".$contentsecuritypolicy);
		}
	} else {
		header("Content-Security-Policy-Report-Only: ".constant('MAIN_SECURITY_FORCECSPRO'));
	}

	// Content-Security-Policy
	if (!defined('MAIN_SECURITY_FORCECSP')) {
		// If CSP not forced from the page

		// A default security policy that keep usage of js external component like ckeditor, stripe, google, working
		// For example: to restrict to only local resources, except for css (cloudflare+google), and js (transifex + google tags) and object/iframe (youtube)
		// default-src 'self'; style-src: https://cdnjs.cloudflare.com https://fonts.googleapis.com; script-src: https://cdn.transifex.com https://www.googletagmanager.com; object-src https://youtube.com; frame-src https://youtube.com; img-src: *;
		// For example, to restrict everything to itself except img that can be on other servers:
		// default-src 'self'; img-src *;
		// Pre-existing site that uses too much js code to fix but wants to ensure resources are loaded only over https and disable plugins:
		// default-src https: 'unsafe-inline' 'unsafe-eval'; object-src 'none'
		//
		// $contentsecuritypolicy = "frame-ancestors 'self'; img-src * data:; font-src *; default-src 'self' 'unsafe-inline' 'unsafe-eval' *.paypal.com *.stripe.com *.google.com *.googleapis.com *.google-analytics.com *.googletagmanager.com;";
		// $contentsecuritypolicy = "frame-ancestors 'self'; img-src * data:; font-src *; default-src *; script-src 'self' 'unsafe-inline' *.paypal.com *.stripe.com *.google.com *.googleapis.com *.google-analytics.com *.googletagmanager.com; style-src 'self' 'unsafe-inline'; connect-src 'self';";
		$contentsecuritypolicy = getDolGlobalString('MAIN_SECURITY_FORCECSP');

		if (!is_object($hookmanager)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($db);
		}
		$hookmanager->initHooks(array("main"));

		$parameters = array('contentsecuritypolicy' => $contentsecuritypolicy, 'mode' => 'active');
		$result = $hookmanager->executeHooks('setContentSecurityPolicy', $parameters); // Note that $action and $object may have been modified by some hooks
		if ($result > 0) {
			$contentsecuritypolicy = $hookmanager->resPrint; // Replace CSP
		} else {
			$contentsecuritypolicy .= $hookmanager->resPrint; // Concat CSP
		}

		// Add Dolibarr to Content-Security-Policy
		if (!preg_match('/dolibarr\.org/', $contentsecuritypolicy)) {
			$contentsecuritypolicy = preg_replace('/default-src \'self\'/', 'default-src \'self\' *.dolibarr.org', $contentsecuritypolicy);
		}
		// Add Gravatar to Content-Security-Policy when module Gravatar is enabled (images are loaded from www.gravatar.com)
		if (isModEnabled('gravatar') && !preg_match('/gravatar\.com/', $contentsecuritypolicy)) {
			if (preg_match('/img-src /', $contentsecuritypolicy)) {
				$contentsecuritypolicy = preg_replace('/img-src /', 'img-src *.gravatar.com ', $contentsecuritypolicy);
			} else {
				$contentsecuritypolicy = preg_replace('/default-src \'self\'/', 'default-src \'self\' *.gravatar.com', $contentsecuritypolicy);
			}
		}

		if (!empty($contentsecuritypolicy)) {
			header("Content-Security-Policy: ".$contentsecuritypolicy);
		}
	} else {
		header("Content-Security-Policy: ".constant('MAIN_SECURITY_FORCECSP'));
	}

	// Referrer-Policy
	// Say if we must provide the referrer when we jump onto another web page.
	// Default browser are 'strict-origin-when-cross-origin' (only domain is sent on other domain switching), we want more so we use 'same-origin' so browser doesn't send any referrer at all when going into another web site domain.
	// Note that we do not use 'strict-origin' as this breaks feature to restore filters when clicking on "back to page" link on some cases.
	if (!defined('MAIN_SECURITY_FORCERP')) {
		$referrerpolicy = getDolGlobalString('MAIN_SECURITY_FORCERP', "same-origin");
		if (!empty($referrerpolicy)) {
			header("Referrer-Policy: ".$referrerpolicy);
		}
	} else {
		header("Referrer-Policy: ".constant('MAIN_SECURITY_FORCERP'));
	}

	// Strict-Transport-Security
	if (!defined('MAIN_SECURITY_FORCESTS')) {
		$sts = getDolGlobalString('MAIN_SECURITY_FORCESTS', "");
		if (!empty($sts)) {
			header("Strict-Transport-Security: ".$sts);
		}
	} else {
		header("Strict-Transport-Security: ".constant('MAIN_SECURITY_FORCESTS'));
	}

	// Permissions-Policy (old name was Feature-Policy)
	if (!defined('MAIN_SECURITY_FORCEPP')) {
		$pp = getDolGlobalString('MAIN_SECURITY_FORCEPP', "");
		if (!empty($pp)) {
			header("Permissions-Policy: ".$pp);
		}
	} else {
		header("Permissions-Policy: ".constant('MAIN_SECURITY_FORCEPP'));
	}

	// Cache
	if ($forcenocache) {
		header("Cache-Control: no-cache, no-store, must-revalidate, max-age=0");
	}

	// No need to add this token in header, we use instead the one into the forms.
	//header("anti-csrf-token: ".newToken());
}

/**
 * Output html header of a page. It calls also top_httphead()
 * This code is also duplicated into security2.lib.php::dol_loginfunction
 *
 * @param 	string		$head			 Optional head lines
 * @param 	string		$title			 HTML title
 * @param 	int<0,2>   	$disablejs		 Disable js output (1) or disable output except jquery (2)
 * @param 	int<0,1>   	$disablehead	 Disable head output
 * @param 	string[]	$arrayofjs		 Array of complementary js files
 * @param 	string[]	$arrayofcss		 Array of complementary css files
 * @param 	int<0,1>	$disableforlogin Do not load heavy js and css for login pages
 * @param   int<0,1>	$disablenofollow Disable nofollow tag for meta robots
 * @param   int<0,1>	$disablenoindex  Disable noindex tag for meta robots
 * @return	void
 */
function top_htmlhead($head, $title = '', $disablejs = 0, $disablehead = 0, $arrayofjs = array(), $arrayofcss = array(), $disableforlogin = 0, $disablenofollow = 0, $disablenoindex = 0)
{
	global $db, $conf, $langs, $user, $mysoc, $hookmanager;

	top_httphead();

	if (empty($conf->css)) {
		$conf->css = '/theme/eldy/style.css.php'; // If not defined, eldy by default
	}

	print '<!doctype html>'."\n";

	// Same value as the one given to the css file (THEME_DARKMODEENABLED can be forced on URL)
	$darkmode = GETPOSTISSET('THEME_DARKMODEENABLED') ? GETPOSTINT('THEME_DARKMODEENABLED') : getDolGlobalInt('THEME_DARKMODEENABLED');
	$thememode = ($darkmode == 2 ? 'dark' : ($darkmode == 1 ? 'auto' : 'light'));
	print '<html lang="'.substr($langs->defaultlang, 0, 2).'" data-theme-mode="'.$thememode.'">'."\n";

	//print '<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="fr">'."\n";
	if (empty($disablehead)) {
		if (!is_object($hookmanager)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($db);
		}
		$hookmanager->initHooks(array("main"));

		$ext = 'layout='.(empty($conf->browser->layout) ? '' : $conf->browser->layout).'&version='.urlencode(getDolVersionForUrl());

		print "<head>\n";

		if (GETPOST('dol_basehref', 'alpha')) {
			print '<base href="'.dol_escape_htmltag(GETPOST('dol_basehref', 'alpha')).'">'."\n";
		}

		// Displays meta
		print '<meta charset="utf-8">'."\n";
		print '<meta name="robots" content="'.($disablenoindex ? 'index' : 'noindex').($disablenofollow ? ',follow' : ',nofollow').'">'."\n"; // Do not index
		print '<meta name="viewport" content="width=device-width, initial-scale=1.0">'."\n"; // Scale for mobile device
		print '<meta name="author" content="Dolibarr Development Team">'."\n";
		print '<meta name="anti-csrf-newtoken" content="'.newToken().'">'."\n";
		print '<meta name="anti-csrf-currenttoken" content="'.currentToken().'">'."\n";
		if (getDolGlobalInt('MAIN_FEATURES_LEVEL')) {
			print '<meta name="MAIN_FEATURES_LEVEL" content="'.getDolGlobalInt('MAIN_FEATURES_LEVEL').'">'."\n";
		}
		// Read by lib_head.js.php, which is cached by the browser so can't contain the value of the option
		if (getDolGlobalInt('MAIN_ROW_SINGLECLICK_TOSELECT')) {
			print '<meta name="MAIN_ROW_SINGLECLICK_TOSELECT" content="1">'."\n";
		}
		// Favicon
		$favicon = DOL_URL_ROOT.'/theme/dolibarr_256x256_color.png';
		$appletouchicon = DOL_URL_ROOT.'/theme/apple-touch-icon.png';
		if (!empty($mysoc->logo_squarred_mini)) {
			$favicon = DOL_URL_ROOT.'/viewimage.php?cache=1&modulepart=mycompany&file='.urlencode('logos/thumbs/'.$mysoc->logo_squarred_mini);
		}
		if (!empty($mysoc->logo_squarred)) {
			$appletouchicon = DOL_URL_ROOT.'/viewimage.php?cache=1&modulepart=mycompany&file='.urlencode('logos/'.$mysoc->logo_squarred);
		}
		if (getDolGlobalString('MAIN_FAVICON_URL')) {
			$favicon = getDolGlobalString('MAIN_FAVICON_URL');
		}
		if (empty($conf->dol_use_jmobile)) {
			print '<link rel="shortcut icon" type="image/x-icon" href="'.$favicon.'"/>'."\n"; // Not required into an Android webview
			print '<link rel="apple-touch-icon" href="'.$appletouchicon.'"/>'."\n";
		}

		// Mobile appli like icon
		$manifest = DOL_URL_ROOT.'/theme/manifest.json.php';
		$parameters = array('manifest' => $manifest);
		$resHook = $hookmanager->executeHooks('hookSetManifest', $parameters); // Note that $action and $object may have been modified by some hooks
		if ($resHook > 0) {
			$manifest = $hookmanager->resPrint; // Replace manifest.json
		} else {
			$manifest .= $hookmanager->resPrint; // Concat to actual manifest declaration
		}
		if (!empty($manifest)) {
			print '<link rel="manifest" href="'.$manifest.'" />'."\n";
		}

		if (getDolGlobalString('THEME_ELDY_TOPMENU_BACK1')) {
			print '<meta name="theme-color" content="rgb(' . getDolGlobalString('THEME_ELDY_TOPMENU_BACK1').')">'."\n";
		}

		// Auto refresh page
		if (GETPOSTINT('autorefresh') > 0) {
			print '<meta http-equiv="refresh" content="'.GETPOSTINT('autorefresh').'">';
		}

		// Displays title
		$appli = constant('DOL_APPLICATION_TITLE');
		$applicustom = getDolGlobalString('MAIN_APPLICATION_TITLE');
		if ($applicustom) {
			$appli = (preg_match('/^\+/', $applicustom) ? $appli : '').$applicustom;
		}

		print '<title>';
		$titletoshow = '';
		if ($title && preg_match('/showapp/', getDolGlobalString('MAIN_HTML_TITLE'))) {
			$titletoshow = dol_htmlentities($appli.' - '.$title);
		} elseif ($title) {
			$titletoshow = dol_htmlentities($title);
		} else {
			$titletoshow = dol_htmlentities($appli);
		}

		// Name of some modules are added into title of login and home pages only (used by native applications to detect them)
		$showmodulesintitle = ((!empty($disableforlogin) || $_SERVER["PHP_SELF"] == DOL_URL_ROOT.'/index.php') ? 1 : 0);

		$parameters = array('title' => $titletoshow, 'showmodulesintitle' => $showmodulesintitle);
		$result = $hookmanager->executeHooks('setHtmlTitle', $parameters); // Note that $action and $object may have been modified by some hooks
		if ($result > 0) {
			$titletoshow = $hookmanager->resPrint; // Replace Title to show
		} else {
			$titletoshow .= $hookmanager->resPrint; // Concat to Title to show
		}

		// Add ' + ai' to the title of login and home pages if the AI module is enabled (like multicompany module does with its own hook)
		if ($showmodulesintitle && isModEnabled('ai')) {
			$titletoshow .= ' + ai';
		}

		print $titletoshow;
		print '</title>';

		print "\n";

		if (GETPOSTINT('version')) {
			$ext = 'version='.GETPOSTINT('version'); // useful to force no cache on css/js
		}
		// Refresh value of MAIN_IHM_PARAMS_REV before forging the parameter line.
		if (GETPOST('dol_resetcache')) {
			include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
			dolibarr_set_const($db, "MAIN_IHM_PARAMS_REV", getDolGlobalInt('MAIN_IHM_PARAMS_REV') + 1, 'chaine', 0, '', $conf->entity);
		}

		$themeparam = '?lang='.$langs->defaultlang.'&amp;theme='.$conf->theme.(GETPOST('optioncss', 'aZ09') ? '&amp;optioncss='.GETPOST('optioncss', 'aZ09', 1) : '').(empty($user->id) ? '' : ('&amp;userid='.$user->id)).'&amp;entity='.$conf->entity;

		$themeparam .= '&' .$ext . '&revision='.getDolGlobalInt("MAIN_IHM_PARAMS_REV");
		if (GETPOSTISSET('dol_hide_topmenu')) {
			$themeparam .= '&amp;dol_hide_topmenu='.GETPOSTINT('dol_hide_topmenu');
		}
		if (GETPOSTISSET('dol_hide_leftmenu')) {
			$themeparam .= '&amp;dol_hide_leftmenu='.GETPOSTINT('dol_hide_leftmenu');
		}
		if (GETPOSTISSET('dol_openinpopup')) {
			$themeparam .= '&amp;dol_openinpopup='.GETPOST('dol_openinpopup', 'aZ09');
		}
		if (GETPOSTISSET('dol_optimize_smallscreen')) {
			$themeparam .= '&amp;dol_optimize_smallscreen='.GETPOSTINT('dol_optimize_smallscreen');
		}
		if (GETPOSTISSET('dol_no_mouse_hover')) {
			$themeparam .= '&amp;dol_no_mouse_hover='.GETPOSTINT('dol_no_mouse_hover');
		}
		if (GETPOSTISSET('dol_use_jmobile')) {
			$themeparam .= '&amp;dol_use_jmobile='.GETPOSTINT('dol_use_jmobile');
			$conf->dol_use_jmobile = GETPOSTINT('dol_use_jmobile');
		}
		if (GETPOSTISSET('THEME_DARKMODEENABLED')) {
			$themeparam .= '&amp;THEME_DARKMODEENABLED='.GETPOSTINT('THEME_DARKMODEENABLED');
		}
		if (GETPOSTISSET('THEME_SATURATE_RATIO')) {
			$themeparam .= '&amp;THEME_SATURATE_RATIO='.GETPOSTINT('THEME_SATURATE_RATIO');
		}


		/**
		 * ====================================
		 * DEFINE DOLIBARR JS CONTEXT AND TOOLS
		 * ====================================
		 * see Documentation at admin/tools/ui/dolibarr-context/index.php
		 */
		$jsContextVars = [
			'DOL_VERSION' => getDolVersionForUrl(),
			'DOL_URL_ROOT' => DOL_URL_ROOT,
		];

		$jsContextPathUrl = DOL_URL_ROOT . '/public/includes/dolibarr-js-context';
		$jsContextFiles = [
			'dolibarr-context.umd.js', // The js Dolibarr context definition
		];

		// COMPAT-JSCONTEXT @deprecated since 25.0, remove in 27.0 : backward compatibility layer, must be loaded right after the context definition
		if (!getDolGlobalInt('MAIN_JS_CONTEXT_DISABLE_COMPAT')) {
			$jsContextFiles[] = 'dolibarr-context.compat.js';
		}

		$jsContextFiles[] = 'dolibarr-tool.seteventmessage.js'; // The first tools to help dev for easy event in js
		$jsContextFiles[] = 'dolibarr-tool.fetch.js'; // Ajax requests with anti CSRF token and error handling
		$jsContextFiles[] = 'dolibarr-tool.replacecontent.js'; // Replace content of the page with html received in ajax
		$jsContextFiles[] = 'dolibarr-tool.object.js'; // Read and update an object in ajax (data, no change of the page)
		$jsContextFiles[] = 'dolibarr-tool.card.js'; // Controller of the card of an object: refresh fields, lines and sections of the page

		if (! defined('NOREQUIRETRAN')) {
			// Langs tool see Documentation at admin/tools/ui/dolibarr-context/index.php
			$jsContextFiles[] = 'dolibarr-tool.langs.js';
			$jsContextVars['MAIN_LANG_DEFAULT'] = $langs->getDefaultLang();// For langs tool
			$jsContextVars['DOL_URL_ROOT'] = DOL_URL_ROOT;
			$jsContextVars['DOL_LANG_INTERFACE_URL'] = dol_buildpath('public/langs/langs-tool-interface.php', 1);// For langs tool
		}

		// Hook contexts of the page, sent back by the ajax requests printing parts of the page (ex: core/ajax/objectline.php),
		// so modules hooking them render these parts as in the page. The hook context is the one of the page, not of an object.
		if (is_object($hookmanager)) {
			$jsContextVars['HOOK_CONTEXTS'] = implode(',', array_diff($hookmanager->contextarray, array('main', 'login'))); // Context vars are scalar
		}

		// Context vars added by modules : the hook returns them into ->results, ex: $this->results = array('MYMODULE_VAR' => 'value');
		$parameters = array('jsContextVars' => $jsContextVars);
		$reshook = $hookmanager->executeHooks('addJsContextVars', $parameters);
		if ($reshook >= 0 && !empty($hookmanager->resArray)) {
			foreach ($hookmanager->resArray as $key => $value) {
				if (array_key_exists($key, $jsContextVars)) {
					dol_syslog("JS context var '".$key."' added by a module is already defined, it is ignored", LOG_WARNING);
				} elseif (!is_scalar($value)) {
					dol_syslog("JS context var '".$key."' added by a module must be a string, a number or a boolean, it is ignored", LOG_WARNING);
				} else {
					$jsContextVars[$key] = $value;
				}
			}
		}

		// Load context and all js tools
		foreach ($jsContextFiles as $jsContextFile) {
			print '<script nonce="'.getNonce().'" src="'.$jsContextPathUrl.'/'.$jsContextFile.'?' . $ext . '" ></script>'."\n";
		}

		// DEFINE FIRST NEEDED JS CONTEXT VARS
		print '<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($jsContextVars).');</script>'."\n";

		// -- END OF DEFINITION OF DOLIBARR JS CONTEXT AND TOOLS


		if (getDolGlobalString('MAIN_ENABLE_FONT_ROBOTO')) {
			print '<link rel="preconnect" href="https://fonts.gstatic.com">'."\n";
			print '<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@200;300;400;500;600&display=swap" rel="stylesheet">'."\n";
		}

		if (!defined('DISABLE_JQUERY') && (!$disablejs || $disablejs == 2) && $conf->use_javascript_ajax) {
			print '<!-- Includes CSS for JQuery (Ajax library) -->'."\n";
			if (!defined('DISABLE_JQUERY_UI')) {
				$jquerytheme = 'base';
				if (getDolGlobalString('MAIN_USE_JQUERY_THEME')) {
					$jquerytheme = getDolGlobalString('MAIN_USE_JQUERY_THEME');
				}
				if (constant('JS_JQUERY_UI')) {
					print '<link rel="stylesheet" type="text/css" href="' . JS_JQUERY_UI . 'css/' . $jquerytheme . '/jquery-ui.min.css?' . $ext . '">' . "\n"; // Forced JQuery
				} else {
					print '<link rel="stylesheet" type="text/css" href="' . DOL_URL_ROOT . '/public/includes/jquery/css/' . $jquerytheme . '/jquery-ui.css?' . $ext . '">' . "\n"; // JQuery
				}
			}
			if (!defined('DISABLE_JQUERY_JNOTIFY')) {
				print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jnotify/jquery.jnotify-alt.min.css?' . $ext . '">'."\n"; // JNotify
			}
			if (!defined('DISABLE_SELECT2') && (getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT') || defined('REQUIRE_JQUERY_MULTISELECT'))) {     // jQuery plugin "mutiselect", "multiple-select", "select2"...
				$tmpplugin = !getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT') ? constant('REQUIRE_JQUERY_MULTISELECT') : getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT');
				print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/'.$tmpplugin.'/dist/css/'.$tmpplugin.'.css?' . $ext . '">'."\n";
			}
		}

		if (!defined('DISABLE_FONT_AWSOME')) {
			print '<!-- Includes CSS for font awesome -->'."\n";
			$fontawesome_directory = getDolGlobalString('MAIN_FONTAWESOME_DIRECTORY', '/theme/common/fontawesome-5');
			print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.$fontawesome_directory.'/css/all.min.css?' . $ext . '">'."\n";
		}

		// Output style sheets (optioncss='print' or ''). Note: $conf->css looks like '/theme/eldy/style.css.php'
		$themepath = dol_buildpath($conf->css, 1);
		$themesubdir = '';
		if (!empty($conf->modules_parts['theme'])) {	// This slow down
			foreach ($conf->modules_parts['theme'] as $reldir) {
				if (file_exists(dol_buildpath($reldir.$conf->css, 0))) {
					$themepath = dol_buildpath($reldir.$conf->css, 1);
					$themesubdir = $reldir;
					break;
				}
			}
		}

		if (!defined('DISABLE_CSS_DEFAULT_THEME')) {
			print '<!-- Includes CSS for Dolibarr theme -->'."\n";
			print '<link rel="stylesheet" type="text/css" href="' . $themepath . $themeparam . '">' . "\n";
		}

		// To fix old chrome bug
		/*
		if (getDolGlobalString('MAIN_FIX_FLASH_ON_CHROME')) {
			print '<!-- Includes CSS that does not exists as a workaround of flash bug of chrome -->'."\n".'<link rel="stylesheet" type="text/css" href="filethatdoesnotexiststosolvechromeflashbug">'."\n";
		}
		*/

		// LEAFLET AND GEOMAN
		if (getDolGlobalString('MAIN_USE_GEOPHP')) {
			print '<link rel="stylesheet" href="'.DOL_URL_ROOT.'/includes/leaflet/leaflet.css?' . $ext . "\">\n";
			print '<link rel="stylesheet" href="'.DOL_URL_ROOT.'/includes/leaflet/leaflet-geoman.css?' . $ext . "\">\n";
		}

		// CSS forced by modules (relative url starting with /)
		if (!empty($conf->modules_parts['css'])) {
			$arraycss = (array) $conf->modules_parts['css'];
			foreach ($arraycss as $modcss => $filescss) {
				$filescss = (array) $filescss; // To be sure filecss is an array
				foreach ($filescss as $cssfile) {
					if (empty($cssfile)) {
						dol_syslog("Warning: module ".$modcss." declared a css path file into its descriptor that is empty.", LOG_WARNING);
					}
					// cssfile is a relative path
					$urlforcss = dol_buildpath($cssfile, 1);
					if ($urlforcss && $urlforcss != '/') {
						print '<!-- Includes CSS added by module '.$modcss.' -->'."\n".'<link rel="stylesheet" type="text/css" href="'.$urlforcss;
						// We add params only if page is not static, because some web server setup does not return content type text/css if url has parameters, so browser cache is not used.
						if (!preg_match('/\.css$/i', $cssfile)) {
							print $themeparam;
						}
						print '">'."\n";
					} else {
						dol_syslog("Warning: module ".$modcss." declared a css path file for a file we can't find.", LOG_WARNING);
					}
				}
			}
		}
		// CSS forced by page in top_htmlhead call (relative url starting with /)
		if (is_array($arrayofcss)) {
			foreach ($arrayofcss as $cssfile) {
				if (preg_match('/^(http|\/\/)/i', $cssfile)) {
					$urltofile = $cssfile;
				} else {
					$urltofile = dol_buildpath($cssfile, 1);
				}
				print '<!-- Includes CSS added by page -->'."\n".'<link rel="stylesheet" type="text/css" title="default" href="'.$urltofile;
				// We add params only if page is not static, because some web server setup does not return content type text/css if url has parameters and browser cache is not used.
				if (!preg_match('/\.css$/i', $cssfile)) {
					print $themeparam;
				}
				print '">'."\n";
			}
		}

		// Custom CSS
		if (getDolGlobalString('MAIN_IHM_CUSTOM_CSS')) {
			// If a custom CSS was set, we add link to the custom css php file
			print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.'/theme/custom.css.php?' . $ext . '&amp;revision='.getDolGlobalInt("MAIN_IHM_PARAMS_REV").'">'."\n";
		}

		// Output standard javascript links
		if (!defined('DISABLE_JQUERY') && (!$disablejs || $disablejs == 2) && !empty($conf->use_javascript_ajax)) {
			// JQuery. Must be before other includes
			print '<!-- Includes JS for JQuery -->'."\n";
			if (defined('JS_JQUERY') && constant('JS_JQUERY')) {
				print '<script nonce="'.getNonce().'" src="'.JS_JQUERY.'jquery.min.js?' . $ext . '"></script>'."\n";
			} else {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/js/jquery.min.js?' . $ext . '"></script>'."\n";
			}
			if (!defined('DISABLE_JQUERY_UI')) {
				if (defined('JS_JQUERY_UI') && constant('JS_JQUERY_UI')) {
					print '<script nonce="' . getNonce() . '" src="' . JS_JQUERY_UI . 'jquery-ui.min.js?' . $ext . '"></script>' . "\n";
				} else {
					print '<script nonce="' . getNonce() . '" src="' . DOL_URL_ROOT . '/public/includes/jquery/js/jquery-ui.min.js?' . $ext . '"></script>' . "\n";
				}
			}
			// jQuery jnotify
			if (!getDolGlobalString('MAIN_DISABLE_JQUERY_JNOTIFY') && !defined('DISABLE_JQUERY_JNOTIFY')) {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jnotify/jquery.jnotify.min.js?' . $ext . '"></script>'."\n";
			}
			// Table drag and drop lines
			if (empty($disableforlogin) && !defined('DISABLE_JQUERY_TABLEDND')) {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/tablednd/jquery.tablednd.min.js?' . $ext . '"></script>'."\n";
			}
			// Chart
			if (empty($disableforlogin) && (!getDolGlobalString('MAIN_JS_GRAPH') || getDolGlobalString('MAIN_JS_GRAPH') == 'chart') && !defined('DISABLE_JS_GRAPH')) {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/includes/nnnick/chartjs/dist/chart.min.js?' . $ext . '"></script>'."\n";
			}

			// jQuery jeditable for Edit In Place features
			/*if (getDolGlobalString('MAIN_USE_EDIT_IN_PLACE') && !defined('DISABLE_JQUERY_JEDITABLE')) {
				print '<!-- JS to manage editInPlace feature -->'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jeditable/jquery.jeditable.js?' . $ext . '"></script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jeditable/jquery.jeditable.ui-datepicker.js?' . $ext . '"></script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jeditable/jquery.jeditable.ui-autocomplete.js?' . $ext . '"></script>'."\n";
				print '<script nonce="'.getNonce().'" >'."\n";
				print 'var urlSaveInPlace = \''.DOL_URL_ROOT.'/core/ajax/saveinplace.php\';'."\n";
				print 'var urlLoadInPlace = \''.DOL_URL_ROOT.'/core/ajax/loadinplace.php\';'."\n";
				print 'var tooltipInPlace = \''.$langs->transnoentities('ClickToEdit').'\';'."\n"; // Added in title attribute of span
				print 'var placeholderInPlace = \'&nbsp;\';'."\n"; // If we put another string than $langs->trans("ClickToEdit") here, nothing is shown. If we put empty string, there is error, Why ?
				print 'var cancelInPlace = \''.$langs->trans("Cancel").'\';'."\n";
				print 'var submitInPlace = \''.$langs->trans('Ok').'\';'."\n";
				print 'var indicatorInPlace = \'<img src="'.DOL_URL_ROOT."/theme/".$conf->theme."/img/working.gif".'">\';'."\n";
				print 'var withInPlace = 300;'; // width in pixel for default string edit
				print '</script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/core/js/editinplace.js'.($ext ? '?'.$ext : '').'"></script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/jeditable/jquery.jeditable.ckeditor.js'.($ext ? '?'.$ext : '').'"></script>'."\n";
			}*/
			if (!defined('DISABLE_SELECT2') && (getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT') || defined('REQUIRE_JQUERY_MULTISELECT'))) {
				// jQuery plugin "mutiselect", "multiple-select", "select2", ...
				$tmpplugin = !getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT') ? constant('REQUIRE_JQUERY_MULTISELECT') : getDolGlobalString('MAIN_USE_JQUERY_MULTISELECT');
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/'.$tmpplugin.'/dist/js/'.$tmpplugin.'.full.min.js?' . $ext . '"></script>'."\n"; // We include full because we need the support of containerCssClass
			}
			if (!defined('DISABLE_MULTISELECT')) {     // jQuery plugin "mutiselect" to select with checkboxes. Can be removed once we have an enhanced search tool
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/public/includes/jquery/plugins/multiselect/jquery.multi-select.js?' . $ext . '"></script>'."\n";
			}
		}

		if (!$disablejs && !empty($conf->use_javascript_ajax)) {
			// CKEditor
			if (empty($disableforlogin) && (isModEnabled('fckeditor') && (!getDolGlobalString('FCKEDITOR_EDITORNAME') || getDolGlobalString('FCKEDITOR_EDITORNAME') == 'ckeditor') && !defined('DISABLE_CKEDITOR')) || defined('FORCE_CKEDITOR')) {
				print '<!-- Includes JS for CKEditor -->'."\n";
				$pathckeditor = DOL_URL_ROOT.'/public/includes/ckeditor/ckeditor/';
				$jsckeditor = 'ckeditor.js';
				if (constant('JS_CKEDITOR')) {
					// To use external ckeditor 4 js lib
					$pathckeditor = constant('JS_CKEDITOR');
				}
				print '<script nonce="'.getNonce().'">';
				print '/* enable ckeditor by main.inc.php */';
				print 'var CKEDITOR_BASEPATH = \''.dol_escape_js($pathckeditor).'\';'."\n";
				print 'var ckeditorConfig = \''.dol_escape_js(dol_buildpath($themesubdir.'/theme/'.$conf->theme.'/ckeditor/config.js?' . $ext, 1)).'\';'."\n"; // $themesubdir='' in standard usage
				print 'var ckeditorFilebrowserBrowseUrl = \''.DOL_URL_ROOT.'/core/filemanagerdol/browser/default/browser.php?Connector='.DOL_URL_ROOT.'/core/filemanagerdol/connectors/php/connector.php\';'."\n";
				print 'var ckeditorFilebrowserImageBrowseUrl = \''.DOL_URL_ROOT.'/core/filemanagerdol/browser/default/browser.php?Type=Image&Connector='.DOL_URL_ROOT.'/core/filemanagerdol/connectors/php/connector.php\';'."\n";
				print '</script>'."\n";
				print '<script src="'.$pathckeditor.$jsckeditor. '?' . $ext . '"></script>'."\n";
				print '<script>';
				if (GETPOST('mode', 'aZ09') == 'Full_inline') {
					print 'CKEDITOR.disableAutoInline = false;'."\n";
				} else {
					print 'CKEDITOR.disableAutoInline = true;'."\n";
				}
				print '</script>'."\n";
			}

			// TinyMCE (alternative WYSIWYG backend, selected by FCKEDITOR_EDITORNAME='tinymce')
			if (empty($disableforlogin) && (isModEnabled('fckeditor') && getDolGlobalString('FCKEDITOR_EDITORNAME') == 'tinymce' && !defined('DISABLE_TINYMCE')) || defined('FORCE_TINYMCE')) {
				print '<!-- Includes JS for TinyMCE -->'."\n";
				$pathtinymce = DOL_URL_ROOT.'/public/includes/tinymce/tinymce/';
				$jstinymce = 'tinymce.min.js';
				if (defined('JS_TINYMCE') && constant('JS_TINYMCE')) {
					$pathtinymce = constant('JS_TINYMCE');
				}
				print '<script src="'.$pathtinymce.$jstinymce.'?'.$ext.'"></script>'."\n";
				print '<script nonce="'.getNonce().'">';
				print '/* enable tinymce by main.inc.php */';
				print 'var tinymceBasePath = \''.dol_escape_js($pathtinymce).'\';'."\n";
				print 'var tinymceFilebrowserBrowseUrl = \''.DOL_URL_ROOT.'/core/filemanagerdol/browser/default/browser.php?Connector='.DOL_URL_ROOT.'/core/filemanagerdol/connectors/php/connector.php\';'."\n";
				print 'var tinymceFilebrowserImageBrowseUrl = \''.DOL_URL_ROOT.'/core/filemanagerdol/browser/default/browser.php?Type=Image&Connector='.DOL_URL_ROOT.'/core/filemanagerdol/connectors/php/connector.php\';'."\n";
				print '</script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.dol_buildpath($themesubdir.'/theme/'.$conf->theme.'/tinymce/config.js?'.$ext, 1).'"></script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/core/js/tinymce-ckeditor-compat.js?'.$ext.'"></script>'."\n";
			}

			// Browser notifications (if NOREQUIREMENU is on, it is mostly a page for popup, so we do not enable notif too. We hide also for public pages).
			if (!defined('NOBROWSERNOTIF') && !defined('NOREQUIREMENU') && !defined('NOLOGIN')) {
				$enablebrowsernotif = false;
				if (isModEnabled('agenda') && getDolGlobalString('AGENDA_REMINDER_BROWSER')) {
					$enablebrowsernotif = true;
				}
				if ($conf->browser->layout == 'phone') {
					$enablebrowsernotif = false;
				}
				if ($enablebrowsernotif) {
					print '<!-- Includes JS of Dolibarr (browser layout = '.$conf->browser->layout.')-->'."\n";
					print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/core/js/lib_notification.js.php?lang='.$langs->defaultlang. '&' . $ext . '"></script>'."\n";
				}
			}

			// Global js function
			print '<!-- Includes JS of Dolibarr -->'."\n";
			if (!defined('DISABLE_LIB_HEAD_JS')) {
				print '<script nonce="' . getNonce() . '" src="' . DOL_URL_ROOT . '/core/js/lib_head.js.php?lang=' . $langs->defaultlang . '&' . $ext . '"></script>' . "\n";
			}

			// Leaflet
			if (getDolGlobalString('MAIN_USE_GEOPHP')) {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/includes/leaflet/leaflet.js?' . $ext . '"></script>'."\n";
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/includes/leaflet/leaflet-geoman.min.js?' . $ext . '"></script>'."\n";
			}

			// JS forced by modules (relative url starting with /)
			if (!empty($conf->modules_parts['js'])) {		// $conf->modules_parts['js'] is array('module'=>array('file1','file2'))
				$arrayjs = (array) $conf->modules_parts['js'];
				foreach ($arrayjs as $modjs => $filesjs) {
					$filesjs = (array) $filesjs; // To be sure filejs is an array
					foreach ($filesjs as $jsfile) {
						// jsfile is a relative path
						$urlforjs = dol_buildpath($jsfile, 1);
						if ($urlforjs && $urlforjs != '/') {
							print '<!-- Include JS added by module '.$modjs.'-->'."\n";
							print '<script nonce="'.getNonce().'" src="'.$urlforjs.((strpos($jsfile, '?') === false) ? '?' : '&amp;').'lang='.$langs->defaultlang.'"></script>'."\n";
						} else {
							dol_syslog("Warning: module ".$modjs." declared a js path file for a file we can't find.", LOG_WARNING);
						}
					}
				}
			}
			// JS forced by page in top_htmlhead (relative url starting with /)
			if (is_array($arrayofjs)) {
				print '<!-- Includes JS added by page -->'."\n";
				foreach ($arrayofjs as $jsfile) {
					if (preg_match('/^(http|\/\/)/i', $jsfile)) {
						print '<script nonce="'.getNonce().'" src="'.$jsfile.((strpos($jsfile, '?') === false) ? '?' : '&amp;').'lang='.$langs->defaultlang.'"></script>'."\n";
					} else {
						print '<script nonce="'.getNonce().'" src="'.dol_buildpath($jsfile, 1).((strpos($jsfile, '?') === false) ? '?' : '&amp;').'lang='.$langs->defaultlang.'"></script>'."\n";
					}
				}
			}
		}

		//If you want to load custom javascript file from your selected theme directory
		if (getDolGlobalString('ALLOW_THEME_JS')) {
			$theme_js = dol_buildpath('/theme/'.$conf->theme.'/'.$conf->theme.'.js', 0);
			if (file_exists($theme_js)) {
				print '<script nonce="'.getNonce().'" src="'.DOL_URL_ROOT.'/theme/'.$conf->theme.'/'.$conf->theme.'.js?' . $ext . '"></script>'."\n";
			}
		}

		if (!empty($head)) {
			print $head."\n";
		}
		if (getDolGlobalString('MAIN_HTML_HEADER')) {
			print getDolGlobalString('MAIN_HTML_HEADER') . "\n";
		}

		$parameters = array();
		$result = $hookmanager->executeHooks('addHtmlHeader', $parameters); // Note that $action and $object may have been modified by some hooks
		print $hookmanager->resPrint; // Replace Title to show

		print "</head>\n\n";
	}

	$conf->headerdone = 1; // To tell header was output
}


/**
 *  Show an HTML header + a BODY + The top menu bar
 *
 *  @param      string			$head    			Lines in the HEAD
 *  @param      string			$title   			Title of web page
 *  @param      string			$target  			Target to use in menu links (Example: '' or '_top')
 *	@param		int<0,1>		$disablejs			Do not output links to js (Ex: when function used by an ajax subform)
 *	@param		int<0,1>		$disablehead		Do not output head section
 *	@param		string[]		$arrayofjs			Array of js files to add in header
 *	@param		string[]		$arrayofcss			Array of css files to add in header
 *  @param		string			$morequerystring	Query string to add to the link "print" to get same parameters (use only if autodetect fails)
 *  @param      string			$helppagename    	Name of wiki page for help ('' by default).
 * 				     		    		            Syntax is: For a wiki page: EN:EnglishPage|FR:FrenchPage|ES:SpanishPage|DE:GermanPage
 * 						                		    For other external page: http://server/url
 *  @return		void
 */
function top_menu($head, $title = '', $target = '', $disablejs = 0, $disablehead = 0, $arrayofjs = array(), $arrayofcss = array(), $morequerystring = '', $helppagename = '')
{
	global $user, $conf, $langs, $db, $form;
	global $dolibarr_main_authentication, $dolibarr_main_demo;
	global $hookmanager, $menumanager;

	$searchform = '';

	// Instantiate hooks for external modules
	$hookmanager->initHooks(array('toprightmenu'));

	$toprightmenu = '';

	// For backward compatibility with old modules
	if (empty($conf->headerdone)) {
		$disablenofollow = 0;
		top_htmlhead($head, $title, $disablejs, $disablehead, $arrayofjs, $arrayofcss, 0, $disablenofollow);
		print '<body id="mainbody" spellcheck="false">';
	}

	/*
	 * Top menu
	 */
	if ((empty($conf->dol_hide_topmenu) || GETPOSTINT('dol_invisible_topmenu')) && (!defined('NOREQUIREMENU') || !constant('NOREQUIREMENU'))) {
		if (!isset($form) || !is_object($form)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
			$form = new Form($db);
		}

		print "\n".'<!-- Start top horizontal -->'."\n";

		print '<header id="id-top" class="side-nav-vert'.(GETPOSTINT('dol_invisible_topmenu') ? ' hidden' : '').'">'; // dol_invisible_topmenu differs from dol_hide_topmenu: dol_invisible_topmenu means we output menu but we make it invisible.

		// Show menu entries
		print '<div id="tmenu_tooltip'.(!getDolGlobalString('MAIN_MENU_INVERT') ? '' : 'invert').'" class="tmenu">'."\n";
		// @phan-suppress-next-line PhanRedefinedClassReference
		$menumanager->atarget = $target;
		// @phan-suppress-next-line PhanRedefinedClassReference
		$menumanager->showmenu('top', array('searchform' => $searchform)); // This contains a \n
		print "</div>\n";

		// Define link to login card
		$appli = constant('DOL_APPLICATION_TITLE');
		$applicustom = getDolGlobalString('MAIN_APPLICATION_TITLE');
		if ($applicustom) {
			$appli = (preg_match('/^\+/', $applicustom) ? $appli : '').$applicustom;
		} else {
			$appli .= " ".DOL_VERSION;
		}

		if (getDolGlobalInt('MAIN_FEATURES_LEVEL')) {
			$appli .= "<br>".$langs->trans("LevelOfFeature").': '.getDolGlobalInt('MAIN_FEATURES_LEVEL');
		}

		$logouttext = '';
		$logouthtmltext = '';
		if (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			$authmode = (empty($_SESSION["dol_authmode"]) ? '' : $_SESSION["dol_authmode"]);
			if ($authmode != 'forceuser' && $authmode != 'http') {
				$logouthtmltext .= $langs->trans("Logout").'<br>';
				$logouttext .= '<a accesskey="l" href="'.DOL_URL_ROOT.'/user/logout.php?token='.newToken().'">';
				$logouttext .= img_picto($langs->trans('Logout').' ('.$conf->browser->stringforfirstkey.' l)', 'sign-out', '', 0, 0, 0, '', 'atoplogin valignmiddle');
				$logouttext .= '</a>';
			} else {
				$logouthtmltext .= $langs->trans("NoLogoutProcessWithAuthMode", $_SESSION["dol_authmode"]);
				$logouttext .= img_picto($langs->trans('Logout').' ('.$conf->browser->stringforfirstkey.' l)', 'sign-out', '', 0, 0, 0, '', 'atoplogin valignmiddle opacitymedium');
			}
		}


		print '<div class="login_block usedropdown">'."\n";


		// Add block for tools
		$toprightmenu .= '<div class="login_block_tools valignmiddle">';

		$mode = -1;
		$toprightmenu .= '<div class="inline-block nowrap" style="padding: 0px;">';

		if (getDolGlobalString('MAIN_USE_TOP_MENU_SEARCH_DROPDOWN')) {
			// Add search dropdown
			$toprightmenu .= top_menu_search();
		}

		// Add AI picto
		$toprightmenu .= top_menu_ai();

		if (getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE')) {
			// Add the import file link
			$toprightmenu .= top_menu_importfile();
		}

		// Add bookmark dropdown
		$toprightmenu .= top_menu_bookmark();

		if (getDolGlobalString('MAIN_USE_TOP_MENU_QUICKADD_DROPDOWN')) {
			// Add the quick add object dropdown
			$toprightmenu .= top_menu_quickadd();
		}

		$toprightmenu .= '</div>';

		$toprightmenu .= '</div>'."\n";		 // end div class="login_block_tools"


		// Add block for other tools
		$toprightmenu .= '<div class="login_block_other valignmiddle">';

		// Execute hook printTopRightMenu (hooks should output string like '<div class="login"><a href="">mylink</a></div>')
		$parameters = array();
		$result = $hookmanager->executeHooks('printTopRightMenu', $parameters); // Note that $action and $object may have been modified by some hooks
		if (is_numeric($result)) {
			if ($result == 0) {
				$toprightmenu .= $hookmanager->resPrint; // add
			} else {
				$toprightmenu = $hookmanager->resPrint; // replace
			}
		} else {
			$toprightmenu .= $result; // For backward compatibility
		}

		// Link to module builder
		if (isModEnabled('modulebuilder')) {
			$text = '<a href="' . dolBuildUrl(DOL_URL_ROOT . '/modulebuilder/index.php', ['mainmenu' => 'home', 'leftmenu' => 'admintools']) .'" target="modulebuilder">';
			//$text.= img_picto(":".$langs->trans("ModuleBuilder"), 'printer_top.png', 'class="printer"');
			$text .= '<span class="fa fa-bug atoplogin valignmiddle"></span>';
			$text .= '</a>';
			// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
			$toprightmenu .= $form->textwithtooltip('', $langs->trans("ModuleBuilder"), 2, 1, $text, 'login_block_elem', 2);
		}

		// Link to print main content area (optioncss=print)
		if (!getDolGlobalString('MAIN_PRINT_DISABLELINK') && !getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			$qs = dol_escape_htmltag($_SERVER["QUERY_STRING"]);

			if (!empty($_POST)) {
				foreach ($_POST as $key => $value) {
					$key = preg_replace('/[^a-z0-9_\.\-\[\]]/i', '', $key);
					if (in_array($key, array('action', 'massaction', 'password'))) {
						continue;
					}
					if (!is_array($value)) {
						if ($value !== '') {
							$qs .= '&'.urlencode($key).'='.urlencode($value);
						}
					} else {
						foreach ($value as $value2) {
							if (($value2 !== '') && (!is_array($value2))) {
								$qs .= '&'.urlencode($key).'[]='.urlencode($value2);
							}
						}
					}
				}
			}
			$qs .= (($qs && $morequerystring) ? '&' : '').$morequerystring;
			$text = '<a href="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'?'.$qs.($qs ? '&' : '').'optioncss=print" target="_blank" rel="noopener noreferrer">';
			//$text.= img_picto(":".$langs->trans("PrintContentArea"), 'printer_top.png', 'class="printer"');
			$text .= '<span class="fa fa-print atoplogin valignmiddle"></span>';
			$text .= '</a>';
			// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
			$toprightmenu .= $form->textwithtooltip('', $langs->trans("PrintContentArea"), 2, 1, $text, 'login_block_elem', 2);
		}

		// Link to Dolibarr wiki pages
		if (!getDolGlobalString('MAIN_HELP_DISABLELINK') && !getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			$helpbaseurl = '';
			$helppage = '';
			$mode = '';
			$helppresent = '';

			if (empty($helppagename)) {
				$helppagename = 'EN:User_documentation|FR:Documentation_utilisateur|ES:Documentación_usuarios|DE:Benutzerdokumentation';
			} else {
				$helppresent = 'helppresent';
			}

			// Get helpbaseurl, helppage and mode from helppagename and langs
			$arrayres = getHelpParamFor($helppagename, $langs);
			$helpbaseurl = $arrayres['helpbaseurl'];
			$helppage = $arrayres['helppage'];
			$mode = $arrayres['mode'];

			// Link to help pages
			if ($helpbaseurl && $helppage) {
				$text = '';
				$title = $langs->trans($mode == 'wiki' ? 'GoToWikiHelpPage' : 'GoToHelpPage').', ';
				if ($mode == 'wiki') {
					$title .= '<br>'.img_picto('', 'globe', 'class="pictofixedwidth"').$langs->trans("PageWiki").' '.dol_escape_htmltag('"'.strtr($helppage, '_', ' ').'"');
					if ($helppresent) {
						$title .= ' <span class="opacitymedium">('.$langs->trans("DedicatedPageAvailable").')</span>';
					} else {
						$title .= ' <span class="opacitymedium">('.$langs->trans("HomePage").')</span>';
					}
				}
				$text .= '<a class="help" target="_blank" rel="noopener noreferrer" href="';
				if ($mode == 'wiki') {
					// @phan-suppress-next-line PhanPluginPrintfVariableFormatString
					$text .= sprintf($helpbaseurl, urlencode(html_entity_decode($helppage)));
				} else {
					// @phan-suppress-next-line PhanPluginPrintfVariableFormatString
					$text .= sprintf($helpbaseurl, $helppage);
				}
				$text .= '">';
				$text .= '<span class="fa fa-question-circle atoplogin valignmiddle'.($helppresent ? ' '.$helppresent : '').'"></span>';
				$text .= '<span class="fa fa-long-arrow-alt-up helppresentcircle'.($helppresent ? '' : ' unvisible').'"></span>';
				$text .= '</a>';
				// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
				$toprightmenu .= $form->textwithtooltip('', $title, 2, 1, $text, 'login_block_elem', 2);
			}

			// Version
			if (getDolGlobalString('MAIN_SHOWDATABASENAMEINHELPPAGESLINK')) {
				$langs->load('admin');
				$appli .= '<br>'.$langs->trans("Database").': '.$db->database_name;
			}
		}

		// Version
		if (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') && getDolGlobalInt('MAIN_HIDE_VERSION') == 0) {
			$text = '<span class="aversion"><span class="hideonsmartphone small">'.DOL_VERSION.'</span></span>';
			// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
			$toprightmenu .= $form->textwithtooltip('', $appli, 2, 1, $text, 'login_block_elem', 2);
		}

		// Logout link
		if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			$toprightmenu .= $form->textwithtooltip('', $logouthtmltext, 2, 1, $logouttext, 'login_block_elem logout-btn', 2);
		}

		$toprightmenu .= '</div>'; // end div class="login_block_other"


		// Add block for user photo and name
		$toprightmenu .= '<div class="login_block_user">';

		$mode = -1;
		$toprightmenu .= '<div class="inline-block login_block_elem login_block_elem_name nowrap centpercent" style="padding: 0px;">';

		// Add user dropdown
		$toprightmenu .= top_menu_user();

		$toprightmenu .= '</div>';

		$toprightmenu .= '</div>'."\n";


		print $toprightmenu;

		print "</div>\n"; // end div class="login_block"

		print '</header>';
		//print '<header class="header2">&nbsp;</header>';

		print '<div style="clear: both;"></div>';
		print "<!-- End top horizontal menu -->\n\n";
	}

	if (empty($conf->dol_hide_leftmenu) && empty($conf->dol_use_jmobile)) {
		print '<!-- Begin div id-container --><div id="id-container" class="id-container">';
	}
}


/**
 * Build the tooltip on user login
 *
 * @param	int<0,1>	$hideloginname		Hide login name. Show only the image.
 * @param	string		$urllogout			URL for logout (Will use DOL_URL_ROOT.'/user/logout.php?token=...' if empty)
 * @return  string                  		HTML content
 */
function top_menu_user($hideloginname = 0, $urllogout = '')
{
	global $langs, $conf, $db, $hookmanager, $user, $mysoc;
	global $dolibarr_main_authentication, $dolibarr_main_demo;
	global $menumanager, $form;

	// Return empty in some case
	if ($conf->browser->name == 'textbrowser') {
		return '';
	}

	$langs->load('companies');

	$userImage = $userDropDownImage = '';
	if (!empty($user->photo) || isModEnabled('gravatar')) {
		$userImage          = Form::showphoto('userphoto', $user, 0, 0, 0, 'photouserphoto userphoto', 'small', 0, 1);
		$userDropDownImage  = Form::showphoto('userphoto', $user, 0, 0, 0, 'dropdown-user-image', 'small', 0, 1);
	} else {
		$nophoto = '/public/theme/common/user_anonymous.png';
		if ($user->gender == 'man') {
			$nophoto = '/public/theme/common/user_man.png';
		}
		if ($user->gender == 'woman') {
			$nophoto = '/public/theme/common/user_woman.png';
		}

		$userImage = img_picto('', 'user', 'class="photo photouserphoto userphoto"');
		//$userImage = '<img class="photo photouserphoto userphoto" alt="" src="'.DOL_URL_ROOT.$nophoto.'" aria-hidden="true">';
		$userDropDownImage = '<img class="photo dropdown-user-image" alt="" src="'.DOL_URL_ROOT.$nophoto.'" aria-hidden="true">';
	}

	$dropdownBody = '';
	$dropdownBody .= '<span id="topmenulogincompanyinfo-btn"><i class="fa fa-caret-right"></i> '.$langs->trans("ShowCompanyInfos").'</span>';
	$dropdownBody .= '<div id="topmenulogincompanyinfo" >';

	// $mysoc may not be loaded (pages defining NOREQUIRESOC)
	$mysocname = (is_object($mysoc) ? $mysoc->name : '');
	$mysoccountrycode = (is_object($mysoc) ? $mysoc->country_code : '');

	$dropdownBody .= '<br><b>'.$langs->trans("Company").'</b>: <span>'.dol_escape_htmltag($mysocname).'</span>';
	$idprofcursor = 0;
	while ($idprofcursor < 10) {
		$idprofcursor++;
		$constkeyforprofid = 'MAIN_INFO_PROFID'.$idprofcursor;
		if ($idprofcursor == 1) {
			$constkeyforprofid = 'MAIN_INFO_SIREN';
		}
		if ($idprofcursor == 2) {
			$constkeyforprofid = 'MAIN_INFO_SIRET';
		}
		if ($idprofcursor == 3) {
			$constkeyforprofid = 'MAIN_INFO_APE';
		}
		if ($idprofcursor == 4) {
			$constkeyforprofid = 'MAIN_INFO_RCS';
		}
		$showprofid = (($idprofcursor <= 6) && $langs->transcountry("ProfId".$idprofcursor, $mysoccountrycode) != '-');
		if ($idprofcursor > 6 && getDolGlobalString($constkeyforprofid)) {
			$showprofid = true;
		}
		if ($showprofid) {
			$dropdownBody .= '<br><b>'.$langs->transcountry("ProfId".$idprofcursor, $mysoccountrycode).'</b>: <span>'.dol_print_profids(getDolGlobalString($constkeyforprofid), '1').'</span>';
		}
	}
	$dropdownBody .= '<br><b>'.$langs->trans("VATIntraShort").'</b>: <span>'.dol_print_profids(getDolGlobalString("MAIN_INFO_TVAINTRA"), 'VAT').'</span>';
	$langFlag = picto_from_langcode($langs->getDefaultLang(), 'class="none"');
	$dropdownBody .= '<br><b>'.$langs->trans("Country").'</b>: <span>'.($mysoccountrycode ? $langs->trans("Country".$mysoccountrycode).' '.$langFlag : '').'</span>';
	if (isModEnabled('multicurrency')) {
		$dropdownBody .= '<br><b>'.$langs->trans("Currency").'</b>: <span>'.getDolCurrency().'</span>';
	}
	$dropdownBody .= '</div>';

	$dropdownBody .= '<br>';
	$dropdownBody .= '<span id="topmenuloginmoreinfo-btn"><i class="fa fa-caret-right"></i> '.$langs->trans("ShowMoreInfos").'</span>';
	$dropdownBody .= '<div id="topmenuloginmoreinfo" >';

	// login infos
	if (!empty($user->admin)) {
		$dropdownBody .= '<br><b>'.$langs->trans("Administrator").'</b>: '.yn($user->admin).' '.img_picto('', 'admin');
	}
	$company = '';
	if (!empty($user->socid)) {	// Add third party for external users
		$thirdpartystatic = new Societe($db);
		$thirdpartystatic->fetch($user->socid);
		$companylink = ' '.$thirdpartystatic->getNomUrl(2); // picto only of company
		$company = ' ('.$langs->trans("Company").': '.$thirdpartystatic->name.')';
	}
	$type = ($user->socid ? $langs->trans("External").$company : $langs->trans("Internal"));
	$dropdownBody .= '<br><b>'.$langs->trans("Type").':</b> '.$type;
	$dropdownBody .= '<br><b>'.$langs->trans("Status").'</b>: '.$user->getLibStatut(0);
	$dropdownBody .= '<br>';

	$dropdownBody .= '<br><u>'.$langs->trans("Session").'</u>';
	$dropdownBody .= '<br><b>'.$langs->trans("IPAddress").'</b>: '.dol_escape_htmltag($_SERVER["REMOTE_ADDR"]);
	if (getDolGlobalString('MAIN_MODULE_MULTICOMPANY')) {
		$dropdownBody .= '<br><b>'.$langs->trans("ConnectedOnMultiCompany").':</b> '.$conf->entity.' (user entity '.$user->entity.')';
	}
	$dropdownBody .= '<br><b>'.$langs->trans("AuthenticationMode").':</b> '.(empty($_SESSION["dol_authmode"]) ? '' : $_SESSION["dol_authmode"]).(empty($dolibarr_main_demo) ? '' : ' (demo)');
	$dropdownBody .= '<br><b>'.$langs->trans("ConnectedSince").':</b> '.dol_print_date($user->datelastlogin, "dayhour", 'tzuser');
	$dropdownBody .= '<br><b>'.$langs->trans("PreviousConnexion").':</b> '.dol_print_date($user->datepreviouslogin, "dayhour", 'tzuser');
	$dropdownBody .= '<br><b>'.$langs->trans("CurrentTheme").':</b> '.$conf->theme;
	// @phan-suppress-next-line PhanRedefinedClassReference
	$dropdownBody .= '<br><b>'.$langs->trans("CurrentMenuManager").':</b> '.(isset($menumanager) ? $menumanager->name : 'unknown');
	$langFlag = picto_from_langcode($langs->getDefaultLang(), 'class="none"');
	$dropdownBody .= '<br><b>'.$langs->trans("CurrentUserLanguage").':</b> '.$langs->getDefaultLang().($langFlag ? ' '.$langFlag : '');;

	$tz = (int) (empty($_SESSION['dol_tz']) ? 0 : $_SESSION['dol_tz']) + (int) (empty($_SESSION['dol_dst']) ? 0 : $_SESSION['dol_dst']);
	$dropdownBody .= '<br><b>'.$langs->trans("ClientTZ").':</b> '.($tz ? ($tz >= 0 ? '+' : '').$tz : '');
	$dropdownBody .= ' <span class="opacitymedium">('.(empty($_SESSION['dol_tz_string']) ? '' : $_SESSION['dol_tz_string']).')</span>';
	//$dropdownBody .= ' &nbsp; &nbsp; &nbsp; '.$langs->trans("DaylingSavingTime").': ';
	//if ($_SESSION['dol_dst'] > 0) $dropdownBody .= yn(1);
	//else $dropdownBody .= yn(0);

	$dropdownBody .= '<br><b>'.$langs->trans("Browser").':</b> '.ucfirst($conf->browser->name).($conf->browser->version ? ' '.$conf->browser->version : '');
	$dropdownBody .= $form->textwithpicto('', dol_escape_htmltag($_SERVER['HTTP_USER_AGENT'] ?? ''), 1, 'help', 'valignmiddle', 0, 3, 'useragent');
	$dropdownBody .= '<br><b>'.$langs->trans("Screen").':</b> '.(empty($_SESSION['dol_screenwidth']) ? '' : $_SESSION['dol_screenwidth']).' x '.(empty($_SESSION['dol_screenheight']) ? '' : $_SESSION['dol_screenheight']);
	$dropdownBody .= ' <span class="opacitymedium">('.$conf->browser->layout.')</span>';
	if (!empty($_SESSION["disablemodules"])) {
		$dropdownBody .= '<br><b>'.$langs->trans("DisabledModules").':</b> <br>'.implode(', ', explode(',', $_SESSION["disablemodules"]));
	}
	$dropdownBody .= '</div>';

	// Execute hook
	$parameters = array('user' => $user, 'langs' => $langs);
	$result = $hookmanager->executeHooks('printTopRightMenuLoginDropdownBody', $parameters); // Note that $action and $object may have been modified by some hooks
	if (is_numeric($result)) {
		if ($result == 0) {
			$dropdownBody .= $hookmanager->resPrint; // add
		} else {
			$dropdownBody = $hookmanager->resPrint; // replace
		}
	}

	if (empty($urllogout)) {
		$urllogout = dolBuildUrl(DOL_URL_ROOT . '/user/logout.php', [], true);
	}

	// Defined the links for bottom of card
	$profilLink = '<a accesskey="u" href="'.DOL_URL_ROOT.'/user/card.php?id='.$user->id.'" class="button-top-menu-dropdown" title="'.dol_escape_htmltag($langs->trans("YourUserFile").' ('.$conf->browser->stringforfirstkey.' u)').'"><i class="fa fa-user"></i>  '.$langs->trans("Card").'</a>';
	$urltovirtualcard = '/user/virtualcard.php?id='.((int) $user->id);
	$jsonopen = "closeTopMenuLoginDropdown()";
	$virtuelcardLink = dolButtonToOpenUrlInDialogPopup('publicvirtualcardmenu', $langs->transnoentitiesnoconv("PublicVirtualCardUrl").(is_object($user) ? ' - '.$user->getFullName($langs) : '').' ('.$conf->browser->stringforfirstkey.' v)', img_picto($langs->trans("PublicVirtualCardUrl").' ('.$conf->browser->stringforfirstkey.' v)', 'card', ''), $urltovirtualcard, '', 'button-top-menu-dropdown marginleftonly nohover', $jsonopen, '', 'v');
	$logoutLink = '<a accesskey="l" href="'.$urllogout.'" class="button-top-menu-dropdown" title="'.dol_escape_htmltag($langs->trans("Logout").' ('.$conf->browser->stringforfirstkey.' l)').'"><i class="fa fa-sign-out-alt pictofixedwidth"></i><span class="hideonsmartphone">'.$langs->trans("Logout").'</span></a>';

	$profilName = $user->getFullName($langs).' ('.$user->login.')';
	if (!empty($user->admin)) {
		$profilName = img_picto($langs->trans("Administrator"), 'admin').' '.$profilName;
	}

	// Define version to show
	$appli = constant('DOL_APPLICATION_TITLE');
	$applicustom = getDolGlobalString('MAIN_APPLICATION_TITLE');
	if ($applicustom) {
		$appli = (preg_match('/^\+/', $applicustom) ? $appli : '').$applicustom;
	} else {
		$appli .= " ".DOL_VERSION;
	}

	if (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
		$btnUser = '<!-- div for user link -->
	    <div id="topmenu-login-dropdown" class="userimg atoplogin dropdown user user-menu inline-block">
	        <a href="'.DOL_URL_ROOT.'/user/card.php?id='.$user->id.'" class="dropdown-toggle login-dropdown-a valignmiddle" data-toggle="dropdown">
	            '.$userImage.(empty($user->photo) ? '<!-- no photo so show also the login --><span class="hidden-xs maxwidth200 atoploginusername hideonsmartphone paddingleft valignmiddle small">'.dol_trunc($user->firstname ? $user->firstname : $user->login, 10).'</span>' : '').'
	        </a>
	        <div class="dropdown-menu">
	            <!-- User image -->
	            <div class="user-header">
	                '.$userDropDownImage.'
	                <p>
	                    '.$profilName.'<br>';
		$title = '';
		if ($user->datelastlogin) {
			$title = $langs->trans("ConnectedSince").' : '.dol_print_date($user->datelastlogin, "dayhour", 'tzuser');
			if ($user->datepreviouslogin) {
				$title .= '<br>'.$langs->trans("PreviousConnexion").' : '.dol_print_date($user->datepreviouslogin, "dayhour", 'tzuser');
			}
		}
		$btnUser .= '<small class="classfortooltip" title="'.dol_escape_htmltag($title).'" ><i class="fa fa-user-clock"></i> '.dol_print_date($user->datelastlogin, "dayhour", 'tzuser').'</small><br>';
		if ($user->datepreviouslogin) {
			$btnUser .= '<small class="classfortooltip" title="'.dol_escape_htmltag($title).'" ><i class="fa fa-user-clock opacitymedium"></i> '.dol_print_date($user->datepreviouslogin, "dayhour", 'tzuser').'</small><br>';
		}

		//$btnUser .= '<small class="classfortooltip"><i class="fa fa-cog"></i> '.$langs->trans("Version").' '.$appli.'</small>';
		$btnUser .= '
	                </p>
	            </div>

	            <!-- Menu Body user-->
	            <div class="user-body">'.$dropdownBody.'</div>

	            <!-- Menu Footer-->
	            <div class="user-footer">
	                <div class="pull-left">
	                    '.$profilLink.'
	                </div>
	                <div class="pull-left">
	                    '.$virtuelcardLink.'
	                </div>
	                <div class="pull-right">
	                    '.$logoutLink.'
	                </div>
	                <div class="clearboth"></div>
	            </div>

	        </div>
	    </div>';
	} else {
		$btnUser = '<!-- div for user link text browser -->
	    <div id="topmenu-login-dropdown" class="userimg atoplogin dropdown user user-menu inline-block">
	    	<a href="'.DOL_URL_ROOT.'/user/card.php?id='.$user->id.'" class="valignmiddle" alt="'.$langs->trans("MyUserCard").'">
	    	'.$userImage.(empty($user->photo) ? '<span class="hidden-xs maxwidth200 atoploginusername hideonsmartphone paddingleft small valignmiddle">'.dol_trunc($user->firstname ? $user->firstname : $user->login, 10).'</span>' : '').'
	    	</a>
		</div>';
	}

	if (!defined('JS_JQUERY_DISABLE_DROPDOWN') && !empty($conf->use_javascript_ajax)) {    // This may be set by some pages that use different jquery version to avoid errors
		$btnUser .= '
        <!-- Code to show/hide the user drop-down -->
        <script>
		function closeTopMenuLoginDropdown() {
			console.log("close login dropdown");	// This is called at each click on page, so we disable the log
			// Hide the menus.
            jQuery("#topmenu-login-dropdown").removeClass("open");
		}
        jQuery(document).ready(function() {
            jQuery(document).on("click", function(event) {
				if (jQuery("#topmenu-login-dropdown").hasClass("open")) {
	                if (!$(event.target).closest("#topmenu-login-dropdown").length) {
						console.log("click close login - we click outside");
	                    // Hide the dropdown.
						closeTopMenuLoginDropdown();
	                }
				}
            });
		';


		$btnUser .= '
	            jQuery("#topmenu-login-dropdown .dropdown-toggle").on("click", function(event) {
					console.log("Click on #topmenu-login-dropdown .dropdown-toggle");
					event.preventDefault();
	                jQuery("#topmenu-login-dropdown").toggleClass("open");
	            });

	            jQuery("#topmenulogincompanyinfo-btn").on("click", function() {
					console.log("Click on #topmenulogincompanyinfo-btn");
					if (!jQuery("#topmenuloginmoreinfo").is(\':hidden\')) {
	                	jQuery("#topmenuloginmoreinfo").slideToggle();
					}
	                jQuery("#topmenulogincompanyinfo").slideToggle();
	            });

	            jQuery("#topmenuloginmoreinfo-btn").on("click", function() {
					console.log("Click on #topmenuloginmoreinfo-btn");
					if (!jQuery("#topmenulogincompanyinfo").is(\':hidden\')) {
		                jQuery("#topmenulogincompanyinfo").slideToggle();
					}
	                jQuery("#topmenuloginmoreinfo").slideToggle();
	            });';

		$btnUser .= '
        });
        </script>
        ';
	}

	return $btnUser;
}

/**
 * Build the HTML for the AI Assistant entry of the top menu: a toggle icon and
 * a floating popover panel (vanilla JS + CSS) whose chat content is loaded once
 * via AJAX from /ai/assistant/popover.php, then kept in the DOM so the
 * conversation persists across open/close while staying on the same page.
 *
 * @return  string                  HTML content
 */
function top_menu_ai()
{
	global $conf, $langs, $user;

	$html = '';

	if (!isModEnabled('ai') || !getDolGlobalString('AI_ASSISTANT_ENABLED') || empty($conf->use_javascript_ajax)) {
		return $html;
	}
	// Per-user gate: same right as the assistant page and its endpoints.
	// Without the right, show a greyed non clickable icon so the user knows the feature exists.
	if (!$user->hasRight('ai', 'assistant', 'use')) {
		$html .= '<!-- div for AI Assistant link (disabled, no permission) -->
	<div id="topmenu-ai-dropdown" class="atoplogin dropdown inline-block">
	<a class="login-dropdown-a nofocusvisible opacitymedium cursornotallowed classfortooltip" title="'.dol_escape_htmltag($langs->trans('AIAssistant').' - '.$langs->trans('NotEnoughPermissions')).'"><i class="fa fa-magic"></i></a>
	</div>';
		return $html;
	}

	$ailabel = $langs->trans('AIAssistant').' ('.$conf->browser->stringforfirstkey.' a)';

	// On smartphone, no popover: the icon is a direct link to the standalone assistant page.
	if (!empty($conf->dol_optimize_smallscreen)) {
		$html .= '<!-- div for AI Assistant link (opens the AI assistant page) -->
	<div id="topmenu-ai-dropdown" class="atoplogin dropdown inline-block">
	<a accesskey="a" href="'.DOL_URL_ROOT.'/ai/assistant/index.php?mainmenu=tools&amp;leftmenu=ai" id="topmenu-ai-toggle" class="login-dropdown-a nofocusvisible" title="'.dol_escape_htmltag($ailabel).'"><i class="fa fa-magic"></i></a>
	</div>';
		return $html;
	}

	// Chat CSS is needed on every page showing the icon (link-in-body is valid HTML5,
	// the standalone page ai/assistant/index.php uses the same pattern). Same
	// filemtime cache-busting as the JS module below: a stylesheet cached for
	// 15 minutes otherwise hides every CSS change of the chat behind a reload.
	$aicssver = @filemtime(DOL_DOCUMENT_ROOT.'/ai/css/ai_assistant.css');
	$html .= '<link rel="stylesheet" href="'.DOL_URL_ROOT.'/ai/css/ai_assistant.css?v='.urlencode((string) ($aicssver ? $aicssver : DOL_VERSION)).'">';

	// Toggle icon. The accesskey "a" keeps the Alt+A shortcut: its browser
	// activation fires the click handler below, so it toggles the popover.
	$html .= '<!-- div for AI Assistant link (opens the AI chat popover) -->
	<div id="topmenu-ai-dropdown" class="atoplogin dropdown inline-block">
	<a accesskey="a" href="#" id="topmenu-ai-toggle" class="login-dropdown-a nofocusvisible" title="'.dol_escape_htmltag($ailabel).'"><i class="fa fa-magic"></i></a>
	</div>';

	// Popover shell (hidden by CSS until .open). The chat fragment is fetched on
	// first open; afterwards open/close only toggles visibility so the
	// conversation survives. Moved to <body> on first use by the script below.
	$html .= '<div id="topmenu-ai-popover" class="ai-popover" role="dialog" aria-modal="false" aria-label="'.dol_escape_htmltag($langs->trans('AIAssistant')).'">
	<div class="ai-popover-body"><div class="ai-popover-loading"><i class="fa fa-circle-notch fa-spin"></i></div></div>
	</div>';

	// Cache-busting version for the JS module: filemtime invalidates the browser
	// cache whenever the file actually changes (e.g. after a branch switch),
	// avoiding a stale module without the initAiAssistant() export.
	$aijsfile = DOL_DOCUMENT_ROOT.'/ai/js/ai_assistant.js';
	$aijsver = @filemtime($aijsfile);
	$aijsurl = DOL_URL_ROOT.'/ai/js/ai_assistant.js?v='.urlencode((string) ($aijsver ? $aijsver : DOL_VERSION));

	$html .= '<script nonce="'.getNonce().'">
        jQuery(document).ready(function() {
	        jQuery(document).on("click", function(event) {
				if (jQuery("#topmenu-ai-popover").hasClass("open")) {
					// A click on a node removed from the DOM while the event was bubbling
					// (e.g. a chat action button like "Yes, continue" that removes its own
					// message bubble) must not be mistaken for a click outside the popover:
					// .closest() cannot reach the popover from a detached node.
					if (event.target instanceof Element && !event.target.isConnected) {
						return;
					}
		    		if (!$(event.target).closest("#topmenu-ai-toggle").length && !$(event.target).closest("#topmenu-ai-popover").length) {
						console.log("click close ai dropdown - we click outside");
		                // Hide the dropdown.
						jQuery("#topmenu-ai-popover").removeClass("open");
		            }
				}
	        });
		});

	// Clear the AI chat conversations kept in sessionStorage when the user logs out.
	document.addEventListener("click", function (event) {
		var link = event.target.closest("a[href*=\"/user/logout.php\"]");
		if (!link) { return; }
		try {
			for (var i = sessionStorage.length - 1; i >= 0; i--) {
				var key = sessionStorage.key(i);
				if (key && key.indexOf("aiChatHistory_") === 0) { sessionStorage.removeItem(key); }
			}
		} catch (e) { /* storage not available */ }
	});

	(function () {
		var toggle = document.getElementById("topmenu-ai-toggle");
		var popover = document.getElementById("topmenu-ai-popover");
		if (!toggle || !popover) { return; }
		var body = popover.querySelector(".ai-popover-body");
		var loaded = false;
		var loading = false;

		function positionPopover() {
			var top = document.getElementById("id-top");
			var anchor = (top ? top.getBoundingClientRect().bottom : 44) + 4;
			popover.style.setProperty("--ai-popover-top", anchor + "px");
		}

		function loadChat() {
			if (loaded || loading) { return; }
			loading = true;
			// Resolved against location.origin: fetch() rejects a URL inheriting user:pass@ from the page URL.
			fetch(new URL("'.DOL_URL_ROOT.'/ai/assistant/popover.php", window.location.origin).href, { credentials: "same-origin" })
				.then(function (resp) {
					if (!resp.ok) { throw new Error("HTTP " + resp.status); }
					return resp.text();
				})
				.then(function (htmlcontent) {
					body.innerHTML = htmlcontent;
					return import(\''.dol_escape_js($aijsurl).'\').then(function (mod) {
						mod.initAiAssistant(body.querySelector(".ai-chat-container"));
					});
				})
				.then(function () {
					loaded = true;
					focusInput();
				})
				.catch(function (e) {
					console.error("AI Assistant popover load failed", e);
					body.innerHTML = \'<div class="ai-popover-loading">'.dol_escape_js($langs->trans('Error')).'</div>\';
				})
				.finally(function () { loading = false; });
		}

		function focusInput() {
			var input = body.querySelector("#user-input");
			if (input) { input.focus(); }
		}

		// The expand button always opens the standalone full page
		// (/ai/assistant/index.php) in the current tab. There is no small mode:
		// the popover opens and stays in the large ("expanded") state.
		toggle.addEventListener("click", function (event) {
			console.log("Click on #topmenu-ai-toggle");
			event.preventDefault();
			// position:fixed can be hijacked by a transformed ancestor: hosting the
			// panel directly under <body> guarantees viewport coordinates.
			if (popover.parentNode !== document.body) { document.body.appendChild(popover); }
			positionPopover();
			var isOpen = popover.classList.toggle("open");
			if (isOpen) {
				// Always open in the large ("expanded") state.
				popover.classList.add("expanded");
				loadChat();
				if (loaded) { focusInput(); }
			}
		});

		popover.addEventListener("click", function (event) {
			console.log("Click on #topmenu-ai-popover");
			var closeBtn = event.target.closest("#ai-close-btn");
			var expandBtn = event.target.closest("#ai-expand-btn");
			if (closeBtn) {
				popover.classList.remove("open");
			} else if (expandBtn) {
				// Open the standalone full page in the current tab.
				var url = expandBtn.dataset.fullscreenUrl;
				if (url) { window.location.href = url; }
			}
		});

		document.addEventListener("keydown", function (event) {
			if (event.key === "Escape" && popover.classList.contains("open")) {
				popover.classList.remove("open");
			}
		});
	})();
	</script>';

	return $html;
}

/**
 * Build the tooltip on top menu quick add.
 * Called when option MAIN_USE_TOP_MENU_QUICKADD_DROPDOWN is set
 *
 * @return  string                  HTML content
 */
function top_menu_quickadd()
{
	global $conf, $langs;

	// Button disabled on text browser
	if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
		return '';
	}

	$html = '';

	if (!empty($conf->use_javascript_ajax)) {
		$html .= '<!-- div for quick add link -->
    <div id="topmenu-quickadd-dropdown" class="atoplogin dropdown inline-block">
        <a accesskey="c" class="dropdown-toggle login-dropdown-a nofocusvisible" data-toggle="dropdown" href="#" title="'.$langs->trans('QuickAdd').' ('.$conf->browser->stringforfirstkey.' c)"><i class="fa fa-plus-circle"></i></a>
        <div class="dropdown-menu">'.printDropdownQuickadd().'</div>
    </div>';
		if (!defined('JS_JQUERY_DISABLE_DROPDOWN')) {    // This may be set by some pages that use different jquery version to avoid errors
			$html .= '
        <!-- Code to show/hide the user drop-down for the quick add -->
        <script nonce="'.getNonce().'">
        jQuery(document).ready(function() {
            jQuery(document).on("click", function(event) {
				if (jQuery("#topmenu-quickadd-dropdown").hasClass("open")) {
	                if (!$(event.target).closest("#topmenu-quickadd-dropdown").length) {
	                    console.log("click close quick add - we click outside");
						// Hide the dropdown.
	                    $("#topmenu-quickadd-dropdown").removeClass("open");
	                }
				}
            });
            $("#topmenu-quickadd-dropdown .dropdown-toggle").on("click", function(event) {
				console.log("Click on #topmenu-quickadd-dropdown .dropdown-toggle");
                openQuickAddDropDown(event);
            });

            // Key map shortcut
            $(document).keydown(function(event){
				var ostype = \''.dol_escape_js($conf->browser->os).'\';
				if (ostype === "macintosh") {
					if ( event.which === 65 && event.ctrlKey ) {
						console.log(\'control + a : trigger open quick add dropdown\');
						openQuickAddDropDown(event);
					}
				} else {
					if ( event.which === 65 && event.ctrlKey && event.shiftKey ) {
						console.log(\'control + shift + a : trigger open quick add dropdown\');
						openQuickAddDropDown(event);
					}
				}
            });

            var openQuickAddDropDown = function(event) {
                event.preventDefault();
                $("#topmenu-quickadd-dropdown").toggleClass("open");
            }
        });
        </script>
        ';
		}
	}

	return $html;
}


/**
 * Build the tooltip on top menu quick add.
 * Called when MAIN_USE_TOP_MENU_IMPORT_FILE is set to 1 or to an URL string.
 *
 * @return  string                  HTML content
 */
function top_menu_importfile()
{
	global $conf, $langs, $user;

	// Button disabled on text browser
	if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
		return '';
	}

	$html = '';

	if (!empty($conf->use_javascript_ajax)) {
		$aimodulenotenabled = false;
		$urlforuploadpage = DOL_URL_ROOT.'/core/upload_page.php';
		if (!is_numeric(getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE'))) {
			$urlforuploadpage = getDolGlobalString('MAIN_USE_TOP_MENU_IMPORT_FILE');
		} elseif (!isModEnabled('supplier_invoice') && !isModEnabled('salaries') && !isModEnabled('expensereport') && !isModEnabled('tax')) {
			// The native upload page can only create supplier invoices, salaries, expense reports or social/fiscal taxes
			return '';
		} elseif (!isModEnabled('ai')) {
			// The native upload page uses the AI module to parse the files, so a click on the button shows a popup to explain how to enable it
			$aimodulenotenabled = true;
		}

		$html .= '<!-- div for link to upload file -->
    <div id="topmenu-uploadfile-dropdown" class="atoplogin dropdown inline-block">
        <a accesskey="i" id="topmenu-uploadfile-link" class="dropdown-togglex login-dropdown-a nofocusvisible" data-toggle="dropdown" href="'.$urlforuploadpage.'" title="'.$langs->trans('UploadFile').' ('.$conf->browser->stringforfirstkey.' i)"><i class="fa fa-upload"></i></a>
    </div>';

		if ($aimodulenotenabled) {
			// Content of the popup. The link to the setup of modules is shown to admin users only.
			$urltoenablemodule = DOL_URL_ROOT.'/admin/modules.php?mainmenu=home&search_keyword='.urlencode('Intelligence Artificial');
			$html .= '<!-- div for popup shown on click on the upload file link when the AI module is not enabled -->
    <div id="topmenu-uploadfile-dialog" class="hideobject">';
			$html .= '<p>'.$langs->trans('FeatureNeedAIModuleEnabledAndConfigured').'</p>';
			if ($user->admin) {
				$html .= '<p><a href="'.dolPrintHTMLForAttributeUrl($urltoenablemodule).'">'.img_picto('', 'setup', 'class="pictofixedwidth"').$langs->trans('GoToModulesSetupPage').'</a></p>';
			} else {
				$html .= '<p>'.$langs->trans('AskYourAdministratorToEnableIt').'</p>';
			}
			$html .= '</div>';
			$html .= '
        <script nonce="'.getNonce().'">
        jQuery(document).ready(function() {
            jQuery("#topmenu-uploadfile-link").on("click", function(event) {
                if (typeof jQuery.fn.dialog !== "function") {
                    // No jQuery UI: we follow the link, the upload page shows the error message
                    return true;
                }
                event.preventDefault();
                console.log("Click on #topmenu-uploadfile-link while the AI module is not enabled, we show a popup");
                jQuery("#topmenu-uploadfile-dialog").dialog({
                    title: \''.dol_escape_js($langs->transnoentitiesnoconv('UploadFile')).'\',
                    modal: true,
                    resizable: false,
                    width: Math.min(500, jQuery(window).width() - 20),
                    buttons: [{
                        text: \''.dol_escape_js($langs->transnoentitiesnoconv('Close')).'\',
                        click: function() { jQuery(this).dialog("close"); }
                    }]
                });
            });
        });
        </script>
        ';
		}
	}

	return $html;
}


/**
 * Generate list of quickadd items
 *
 * @param	int		$mode		1=No scroll
 * @return 	string 				HTML output
 */
function printDropdownQuickadd($mode = 0)
{
	global $user, $langs, $hookmanager;

	$items = array(
		'items' => array(
			array(
				"url" => "/adherents/card.php?action=create&amp;mainmenu=members",
				"title" => "MenuNewMember@members",
				"name" => "Adherent@members",
				"picto" => "object_member",
				"activation" => isModEnabled('member') && $user->hasRight("adherent", "write"), // vs hooking
				"position" => 5,
			),
			array(
				"url" => "/societe/card.php?action=create&amp;mainmenu=companies",
				"title" => "MenuNewThirdParty@companies",
				"name" => "ThirdParty@companies",
				"picto" => "object_company",
				"activation" => isModEnabled("societe") && $user->hasRight("societe", "write"), // vs hooking
				"position" => 10,
			),
			array(
				"url" => "/contact/card.php?action=create&amp;mainmenu=companies",
				"title" => "NewContactAddress@companies",
				"name" => "Contact@companies",
				"picto" => "object_contact",
				"activation" => isModEnabled("societe") && $user->hasRight("societe", "contact", "write"), // vs hooking
				"position" => 20,
			),
			array(
				"url" => "/comm/propal/card.php?action=create&amp;mainmenu=commercial",
				"title" => "NewPropal@propal",
				"name" => "Proposal@propal",
				"picto" => "object_propal",
				"activation" => isModEnabled("propal") && $user->hasRight("propal", "write"), // vs hooking
				"position" => 30,
			),

			array(
				"url" => "/commande/card.php?action=create&amp;mainmenu=commercial",
				"title" => "NewOrder@orders",
				"name" => "Order@orders",
				"picto" => "object_order",
				"activation" => isModEnabled('order') && $user->hasRight("commande", "write"), // vs hooking
				"position" => 40,
			),
			array(
				"url" => "/compta/facture/card.php?action=create&amp;mainmenu=billing",
				"title" => "NewBill@bills",
				"name" => "Bill@bills",
				"picto" => "object_bill",
				"activation" => isModEnabled('invoice') && $user->hasRight("facture", "write"), // vs hooking
				"position" => 50,
			),
			array(
				"url" => "/contrat/card.php?action=create&amp;mainmenu=commercial",
				"title" => "NewContractSubscription@contracts",
				"name" => "Contract@contracts",
				"picto" => "object_contract",
				"activation" => isModEnabled('contract') && $user->hasRight("contrat", "write"), // vs hooking
				"position" => 60,
			),
			array(
				"url" => "/supplier_proposal/card.php?action=create&amp;mainmenu=commercial",
				"title" => "SupplierProposalNew@supplier_proposal",
				"name" => "SupplierProposal@supplier_proposal",
				"picto" => "supplier_proposal",
				"activation" => isModEnabled('supplier_proposal') && $user->hasRight("supplier_invoice", "write"), // vs hooking
				"position" => 70,
			),
			array(
				"url" => "/fourn/commande/card.php?action=create&amp;mainmenu=commercial",
				"title" => "NewSupplierOrderShort@orders",
				"name" => "SupplierOrder@orders",
				"picto" => "supplier_order",
				"activation" => (isModEnabled("fournisseur") && !getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD') && $user->hasRight("fournisseur", "commande", "write")) || (isModEnabled("supplier_order") && $user->hasRight("supplier_invoice", "write")), // vs hooking
				"position" => 80,
			),
			array(
				"url" => "/fourn/facture/card.php?action=create&amp;mainmenu=billing",
				"title" => "NewBill@bills",
				"name" => "SupplierBill@bills",
				"picto" => "supplier_invoice",
				"activation" => (isModEnabled("fournisseur") && !getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD') && $user->hasRight("fournisseur", "facture", "write")) || (isModEnabled("supplier_invoice") && $user->hasRight("supplier_invoice", "write")), // vs hooking
				"position" => 90,
			),
			array(
				"url" => "/ticket/card.php?action=create&amp;mainmenu=ticket",
				"title" => "NewTicket@ticket",
				"name" => "Ticket@ticket",
				"picto" => "ticket",
				"activation" => isModEnabled('ticket') && $user->hasRight("ticket", "write"), // vs hooking
				"position" => 100,
			),
			array(
				"url" => "/fichinter/card.php?action=create&mainmenu=commercial",
				"title" => "NewIntervention@interventions",
				"name" => "Intervention@interventions",
				"picto" => "intervention",
				"activation" => isModEnabled('intervention') && $user->hasRight("ficheinter", "creer"), // vs hooking
				"position" => 110,
			),
			array(
				"url" => "/product/card.php?action=create&amp;type=0&amp;mainmenu=products",
				"title" => "NewProduct@products",
				"name" => "Product@products",
				"picto" => "object_product",
				"activation" => isModEnabled("product") && $user->hasRight("produit", "write"), // vs hooking
				"position" => 400,
			),
			array(
				"url" => "/product/card.php?action=create&amp;type=1&amp;mainmenu=products",
				"title" => "NewService@products",
				"name" => "Service@products",
				"picto" => "object_service",
				"activation" => isModEnabled("service") && $user->hasRight("service", "write"), // vs hooking
				"position" => 410,
			),
			array(
				"url" => "/product/stock/stocktransfer/stocktransfer_card.php?action=create&amp;mainmenu=products",
				"title" => "StockTransferNew@stocks",
				"name" => "StockTransfer@stocks",
				"picto" => "stock",
				"activation" => isModEnabled("stocktransfer") && $user->hasRight("stocktransfer", "stocktransfer", "write"), // vs hooking
				"position" => 415,
			),
			array(
				"url" => "/user/card.php?action=create&amp;type=1&amp;mainmenu=home",
				"title" => "AddUser@users",
				"name" => "User@users",
				"picto" => "user",
				"activation" => $user->hasRight("user", "user", "write"), // vs hooking
				"position" => 500,
			),
		),
	);

	$dropDownQuickAddHtml = '';

	// Define $dropDownQuickAddHtml
	if (empty($mode)) {
		$dropDownQuickAddHtml .= '<div class="quickadd-body dropdown-body">';
	}
	$dropDownQuickAddHtml .= '<div class="dropdown-quickadd-list">';

	// Allow the $items of the menu to be manipulated by modules
	$parameters = array();
	$hook_items = $items;
	$reshook = $hookmanager->executeHooks('menuDropdownQuickaddItems', $parameters, $hook_items); // Note that $action and $object may have been modified by some hooks @phan-suppress-current-line PhanTypeMismatchArgument
	if (is_numeric($reshook) && !empty($hookmanager->resArray) && is_array($hookmanager->resArray)) {
		if ($reshook == 0) {
			$items['items'] = array_merge($items['items'], $hookmanager->resArray); // add
		} else {
			$items = $hookmanager->resArray; // replace
		}

		// Sort menu items by 'position' value
		$position = array();
		foreach ($items['items'] as $key => $row) {
			$position[$key] = $row['position'];
		}
		$array1_sort_order = SORT_ASC;
		array_multisort($position, $array1_sort_order, $items['items']);
	}

	foreach ($items['items'] as $item) {
		if (!$item['activation']) {
			continue;
		}
		$langs->load(explode('@', $item['title'])[1]);
		$langs->load(explode('@', $item['name'])[1]);
		$dropDownQuickAddHtml .= '
			<a class="dropdown-item quickadd-item" href="'.DOL_URL_ROOT.$item['url'].'" title="'.$langs->trans(explode('@', $item['title'])[0]).'">
			'. img_picto('', $item['picto'], 'style="width:18px;"') . ' ' . $langs->trans(explode('@', $item['name'])[0]) . '</a>
		';
	}

	if (empty($mode)) {
		$dropDownQuickAddHtml .= '</div>';
	}
	$dropDownQuickAddHtml .= '</div>';

	return $dropDownQuickAddHtml;
}

/**
 * Build the tooltip on top menu bookmark
 *
 * @return  string                  HTML content
 */
function top_menu_bookmark()
{
	global $langs, $conf, $user;

	$html = '';

	// Return empty in some case
	if (!isModEnabled('bookmark') || !$user->hasRight('bookmark', 'lire')) {
		return '';
	}
	/*
	if ($conf->browser->name == 'textbrowser') {
		return $html;
	}
	*/

	if (!defined('JS_JQUERY_DISABLE_DROPDOWN') && !empty($conf->use_javascript_ajax)) {	    // This may be set by some pages that use different jquery version to avoid errors
		include_once DOL_DOCUMENT_ROOT.'/bookmarks/bookmarks.lib.php';

		if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			$html .= '<div id="topmenu-bookmark-dropdown" class="atoplogin dropdown inline-block">';
			$html .= printDropdownBookmarksList();
			$html .= '</div>';
		} else {
			$html .= '<!-- div for bookmark link -->
	        <div id="topmenu-bookmark-dropdown" class="atoplogin dropdown inline-block">
	            <a accesskey="b" class="dropdown-toggle login-dropdown-a nofocusvisible" data-toggle="dropdown" href="#" title="'.$langs->trans('Bookmarks').' ('.$conf->browser->stringforfirstkey.' b)"><i class="fa fa-star"></i></a>
	            <div class="dropdown-menu">
	                '.printDropdownBookmarksList().'
	            </div>
	        </div>';

			$html .= '
	        <!-- Code to show/hide the bookmark drop-down -->
	        <script>
	        jQuery(document).ready(function() {
	            jQuery(document).on("click", function(event) {
					if (jQuery("#topmenu-bookmark-dropdown").hasClass("open")) {
		                if (!$(event.target).closest("#topmenu-bookmark-dropdown").length) {
							console.log("close bookmark dropdown - we click outside");
		                    // Hide the menus.
		                    $("#topmenu-bookmark-dropdown").removeClass("open");
		                }
					}
	            });

	            jQuery("#topmenu-bookmark-dropdown .dropdown-toggle").on("click", function(event) {
					console.log("Click on #topmenu-bookmark-dropdown .dropdown-toggle");
					openBookMarkDropDown(event);
	            });

	            // Key map shortcut
	            jQuery(document).keydown(function(event) {
					var ostype = \''.dol_escape_js($conf->browser->os).'\';
					if (ostype === "macintosh") {
						if ( event.which === 66 && event.ctrlKey ) {
							console.log("Click on control + b : trigger open bookmark dropdown");
							openBookMarkDropDown(event);
						}
					} else {
						if ( event.which === 66 && event.ctrlKey && event.shiftKey ) {
							console.log("Click on control + shift + b : trigger open bookmark dropdown");
							openBookMarkDropDown(event);
						}
					}
	            });

	            var openBookMarkDropDown = function(event) {
					console.log("toggle #topmenu-bookmark-dropdown and force focus");
	                event.preventDefault();
	                jQuery("#topmenu-bookmark-dropdown").toggleClass("open");
	                jQuery("#top-bookmark-search-input").focus();
	            }

	        });
	        </script>
	        ';
		}
	}
	return $html;
}

/**
 * Build the tooltip on top menu search
 *
 * @return  string                  HTML content
 */
function top_menu_search()
{
	global $langs, $conf, $db, $user, $hookmanager;	// used by htdocs/core/ajax/selectsearchbox.php

	$html = '';

	$usedbyinclude = 1;		// Used by selectsearchbox.php
	$arrayresult = array();
	include DOL_DOCUMENT_ROOT.'/core/ajax/selectsearchbox.php'; // This sets $arrayresult

	$searchInput = '<input type="search" name="search_all" title="'.dol_escape_htmltag($conf->browser->stringforfirstkey.' s').'" id="top-global-search-input" class="dropdown-search-input search_component_input" placeholder="'.$langs->trans('Search').'" autocomplete="off">';

	$defaultAction = '';
	$buttonList = '<div class="dropdown-global-search-button-list" >';
	// Menu with all searchable items
	// @phan-suppress-next-line PhanEmptyForeach // array is really empty
	foreach ($arrayresult as $keyItem => $item) {
		if (empty($defaultAction)) {
			$defaultAction = $item['url'];
		}
		$buttonList .= '<button class="dropdown-item global-search-item '.(empty($conf->dol_optimize_smallscreen) ? 'tdoverflowmax400' : 'tdoverflowmax300').'" data-target="'.dol_escape_htmltag($item['url']).'" >';
		$buttonList .= $item['text'];
		$buttonList .= '</button>';
	}
	$buttonList .= '</div>';

	$dropDownHtml = '<form role="search" id="top-menu-action-search" name="actionsearch" method="GET" action="'.$defaultAction.'">';

	$dropDownHtml .= '
        <!-- search input -->
        <div class="dropdown-header search-dropdown-header">
            ' . $searchInput.'
        </div>
    ';

	$dropDownHtml .= '
        <!-- Menu Body search -->
        <div class="dropdown-body search-dropdown-body">
        '.$buttonList.'
        </div>
        ';

	$dropDownHtml .= '</form>';

	$html .= '<!-- div for Global Search -->
    <div id="topmenu-global-search-dropdown" class="atoplogin dropdown inline-block">
        <a accesskey="s" class="dropdown-toggle login-dropdown-a nofocusvisible" data-toggle="dropdown" href="#" title="'.$langs->trans('Search').' ('.$conf->browser->stringforfirstkey.' s)">
            <i class="fa fa-search" aria-hidden="true" ></i>
        </a>
        <div class="dropdown-menu dropdown-search">
            '.$dropDownHtml.'
        </div>
    </div>';

	$html .= '
    <!-- Code to show/hide the user drop-down -->
    <script>
    jQuery(document).ready(function() {

        // prevent submitting form on press ENTER
        jQuery("#top-global-search-input").keydown(function (e) {
            if (e.keyCode == 13 || e.keyCode == 40) {
                var inputs = $(this).parents("form").eq(0).find(":button");
                if (inputs[inputs.index(this) + 1] != null) {
					console.log("Force focus after keydow on #top-global-search-input");
                    inputs[inputs.index(this) + 1].focus();
					 if (e.keyCode == 13){
						 inputs[inputs.index(this) + 1].trigger("click");
					 }

                }
                e.preventDefault();
                return false;
            }
        });

        // arrow key nav
        jQuery(document).keydown(function(e) {
			// Get the focused element:
			var $focused = $(":focus");
			if($focused.length && $focused.hasClass("global-search-item")){

           		// UP - move to the previous line
				if (e.keyCode == 38) {
				    e.preventDefault();
					console.log("Force focus after keycode 38");
					$focused.prev().focus();
				}

				// DOWN - move to the next line
				if (e.keyCode == 40) {
				    e.preventDefault();
					console.log("Force focus after keycode 40");
					$focused.next().focus();
				}
			}
        });


        // submit form action
        jQuery(".dropdown-global-search-button-list .global-search-item").on("click", function(event) {
            jQuery("#top-menu-action-search").attr("action", $(this).data("target"));
            jQuery("#top-menu-action-search").submit();
        });

        // Close drop down
        jQuery(document).on("click", function(event) {
			if (jQuery("#topmenu-global-search-dropdown").hasClass("open")) {
				if (!$(event.target).closest("#topmenu-global-search-dropdown").length) {
					console.log("click close search - we click outside");
	                // Hide the dropdown.
	                jQuery("#topmenu-global-search-dropdown").removeClass("open");
	            }
			}
        });

        // Open drop down
        jQuery("#topmenu-global-search-dropdown .dropdown-toggle").on("click", function(event) {
			console.log("click on toggle #topmenu-global-search-dropdown .dropdown-toggle");
            openGlobalSearchDropDown();
        });

        // Key map shortcut
        jQuery(document).keydown(function(e){
              if ( e.which === 70 && e.ctrlKey && e.shiftKey ) {
                 console.log(\'control + shift + f : trigger open global-search dropdown\');
                 openGlobalSearchDropDown();
              }
              if ( e.which === 70 && e.alKey ) {
                 console.log(\'alt + f : trigger open global-search dropdown\');
                 openGlobalSearchDropDown();
              }
        });

        var openGlobalSearchDropDown = function() {
            jQuery("#topmenu-global-search-dropdown").toggleClass("open");
            jQuery("#top-global-search-input").focus();
        }

    });
    </script>
    ';

	return $html;
}

/**
 *  Show left menu bar
 *
 *  @param  ''			$menu_array_before 	       	Table of menu entries to show before entries of menu handler. This param is deprecated and must be provided to ''.
 *  @param  string		$helppagename    	       	Name of wiki page for help ('' by default).
 *                                                  Syntax is: For a wiki page: EN:EnglishPage|FR:FrenchPage|ES:SpanishPage|DE:GermanPage
 *                                                  For other external page: http://server/url
 *  @param  string		$notused             		Deprecated. Used in past to add content into left menu. Hooks can be used now.
 *  @param  array<array{rowid:string,fk_menu:string,langs:string,enabled:int<0,2>,type:string,fk_mainmenu:string,fk_leftmenu:string,url:string,titre:string,perms:string,target:string,mainmenu:string,leftmenu:string,position:int,showtopmenuinframe:int,level?:int,prefix:string}>	$menu_array_after           Table of menu entries to show after entries of menu handler
 *  @param  int			$leftmenuwithoutmainarea    Must be set to 1. 0 by default for backward compatibility with old modules.
 *  @param  string		$title                      Title of web page
 *  @param  int<0,1>	$acceptdelayedhtml          1 if caller request to have html delayed content not returned but saved into global $delayedhtmlcontent (so caller can show it at end of page to avoid flash FOUC effect)
 *  @return	void
 */
function left_menu($menu_array_before, $helppagename = '', $notused = '', $menu_array_after = array(), $leftmenuwithoutmainarea = 0, $title = '', $acceptdelayedhtml = 0)
{
	global $user, $conf, $langs, $db, $form;
	global $hookmanager, $menumanager;

	$searchform = '';

	if (!empty($menu_array_before)) {
		dol_syslog("Deprecated parameter menu_array_before was used when calling main::left_menu function. Menu entries of module should now be defined into module descriptor and not provided when calling left_menu.", LOG_WARNING);
	}

	if (empty($conf->dol_hide_leftmenu) && (!defined('NOREQUIREMENU') || !constant('NOREQUIREMENU'))) {
		// Instantiate hooks for external modules
		$hookmanager->initHooks(array('leftblock'));

		print "\n".'<!-- Begin side-nav id-left -->'."\n".'<div class="side-nav"><div id="id-left">'."\n";
		print "\n";

		if (!is_object($form)) {
			$form = new Form($db);
		}
		$selected = -1;
		if (!getDolGlobalString('MAIN_USE_TOP_MENU_SEARCH_DROPDOWN')) {
			// Select with select2 is awful on smartphone. TODO Is this still true with select2 v4 ?
			if ($conf->browser->layout == 'phone') {
				$conf->global->MAIN_USE_OLD_SEARCH_FORM = 1;
			}

			$usedbyinclude = 1;
			$arrayresult = array();
			include DOL_DOCUMENT_ROOT.'/core/ajax/selectsearchbox.php'; // This make initHooks('searchform') then set $arrayresult

			if (!empty($conf->use_javascript_ajax) && !getDolGlobalString('MAIN_USE_OLD_SEARCH_FORM')) {
				//$textsearch = $langs->trans("Search");
				$textsearch = '<span class="fa fa-search paddingright pictofixedwidth"></span>'.$langs->trans("Search");
				$searchform .= $form->selectArrayFilter('searchselectcombo', $arrayresult, (string) $selected, 'accesskey="s"', 1, 0, (getDolGlobalString('MAIN_SEARCHBOX_CONTENT_LOADED_BEFORE_KEY') ? 0 : 1), 'vmenusearchselectcombo', 1, $textsearch, 1, $conf->browser->stringforfirstkey.' s');
			} else {
				if (is_array($arrayresult)) {
					// @phan-suppress-next-line PhanEmptyForeach // array is really empty in else case.
					foreach ($arrayresult as $key => $val) {
						$searchform .= printSearchForm($val['url'], $val['url'], $val['label'], 'maxwidth125', 'search_all', (empty($val['shortcut']) ? '' : $val['shortcut']), 'searchleft'.$key, $val['img']);
					}
				}
			}

			// Execute hook printSearchForm
			$parameters = array('searchform' => $searchform);
			$reshook = $hookmanager->executeHooks('printSearchForm', $parameters); // Note that $action and $object may have been modified by some hooks
			if (empty($reshook)) {
				$searchform .= $hookmanager->resPrint;
			} else {
				$searchform = $hookmanager->resPrint;
			}

			// Force special value for $searchform for text browsers or very old search form
			if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') || empty($conf->use_javascript_ajax)) {
				$urltosearch = DOL_URL_ROOT.'/core/search_page.php?showtitlebefore=1';
				$searchform = '<div class="blockvmenuimpair blockvmenusearchphone"><div id="divsearchforms1"><a href="'.$urltosearch.'" accesskey="s" alt="'.dol_escape_htmltag($langs->trans("ShowSearchFields")).'">'.$langs->trans("Search").'...</a></div></div>';
			} elseif ($conf->use_javascript_ajax && getDolGlobalString('MAIN_USE_OLD_SEARCH_FORM')) {
				$searchform = '<div class="blockvmenuimpair blockvmenusearchphone"><div id="divsearchforms1"><a href="#" alt="'.dol_escape_htmltag($langs->trans("ShowSearchFields")).'">'.$langs->trans("Search").'...</a></div><div id="divsearchforms2" style="display: none">'.$searchform.'</div>';
				$searchform .= '<script>
            	jQuery(document).ready(function () {
            		jQuery("#divsearchforms1").click(function(){
	                   jQuery("#divsearchforms2").toggle();
	               });
            	});
                </script>' . "\n";
				$searchform .= '</div>';
			}

			// Key map shortcut
			$searchform .= '<script>
				jQuery(document).keydown(function(e){
					if( e.which === 70 && e.ctrlKey && e.shiftKey ){
						console.log(\'control + shift + f : trigger open global-search dropdown\');
		                openGlobalSearchDropDown();
		            }
		            if( (e.which === 83 || e.which === 115) && e.altKey ){
		                console.log(\'alt + s : trigger open global-search dropdown\');
		                openGlobalSearchDropDown();
		            }
		        });

		        var openGlobalSearchDropDown = function() {
		            jQuery("#searchselectcombo").select2(\'open\');
		        }
			</script>';
		}

		// Left column
		print '<!-- Begin left menu -->'."\n";

		print '<div class="vmenu"'.(getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') ? ' alt="Left menu"' : '').'>'."\n\n";

		// Show left menu with other forms
		// @phan-suppress-next-line PhanRedefinedClassReference
		$menumanager->menu_array = $menu_array_before;
		// @phan-suppress-next-line PhanRedefinedClassReference
		$menumanager->menu_array_after = $menu_array_after;
		if (getDolGlobalInt('MAIN_MENU_LEFT_DROPDOWN')) {
			// @phan-suppress-next-line PhanRedefinedClassReference
			$menumanager->showmenu('leftdropdown', array('searchform' => $searchform)); // output menu_array and menu found in database
		} else {
			// @phan-suppress-next-line PhanRedefinedClassReference
			$menumanager->showmenu('left', array('searchform' => $searchform)); // output menu_array and menu found in database
		}

		// Dolibarr version + help + bug report link
		if (getDolGlobalString('MAIN_SHOW_VERSION') || getDolGlobalString('MAIN_BUGTRACK_ENABLELINK')) {
			print "\n";
			print "<!-- Begin Help Block-->\n";
			print '<div id="blockvmenuhelp" class="blockvmenuhelp">'."\n";

			// Version
			if (getDolGlobalString('MAIN_SHOW_VERSION')) {    // Version is already on help picto and on login page.
				$doliurl = 'https://www.dolibarr.org';
				//local communities
				if (preg_match('/fr/i', $langs->defaultlang)) {
					$doliurl = 'https://www.dolibarr.fr';
				}
				if (preg_match('/es/i', $langs->defaultlang)) {
					$doliurl = 'https://www.dolibarr.es';
				}
				if (preg_match('/de/i', $langs->defaultlang)) {
					$doliurl = 'https://www.dolibarr.de';
				}
				if (preg_match('/it/i', $langs->defaultlang)) {
					$doliurl = 'https://www.dolibarr.it';
				}
				if (preg_match('/gr/i', $langs->defaultlang)) {
					$doliurl = 'https://www.dolibarr.gr';
				}

				$appli = constant('DOL_APPLICATION_TITLE');
				$applicustom = getDolGlobalString('MAIN_APPLICATION_TITLE');
				if ($applicustom) {
					$appli = (preg_match('/^\+/', $applicustom) ? $appli : '').$applicustom;
				} else {
					$appli .= " ".DOL_VERSION;
				}

				// Clean doliurl if we use a custom application name
				if ($applicustom) {
					$doliurl = '';
				}

				print '<div id="blockvmenuhelpapp" class="blockvmenuhelp">';
				if ($doliurl) {
					print '<a class="help" target="_blank" rel="noopener noreferrer" href="'.$doliurl.'">';
				} else {
					print '<span class="help">';
				}
				print $appli;
				if ($doliurl) {
					print '</a>';
				} else {
					print '</span>';
				}
				print '</div>'."\n";
			}

			// Link to bugtrack
			if (getDolGlobalString('MAIN_BUGTRACK_ENABLELINK')) {
				require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

				if (getDolGlobalString('MAIN_BUGTRACK_ENABLELINK') == 'github') {
					$bugbaseurl = 'https://github.com/Dolibarr/dolibarr/issues/new?labels=Bug';
					$bugbaseurl .= '&title=';
					$bugbaseurl .= urlencode("Bug: ");
					$bugbaseurl .= '&body=';
					$bugbaseurl .= urlencode("# Instructions\n");
					$bugbaseurl .= urlencode("*This is a template to help you report good issues. You may use [Github Markdown](https://help.github.com/articles/getting-started-with-writing-and-formatting-on-github/) syntax to format your issue report.*\n");
					$bugbaseurl .= urlencode("*Please:*\n");
					$bugbaseurl .= urlencode("- *replace the bracket enclosed texts with meaningful information*\n");
					$bugbaseurl .= urlencode("- *remove any unused sub-section*\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("# Bug\n");
					$bugbaseurl .= urlencode("[*Short description*]\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("## Environment\n");
					$bugbaseurl .= urlencode("- **Version**: ".DOL_VERSION."\n");
					$bugbaseurl .= urlencode("- **OS**: ".php_uname('s')."\n");
					$bugbaseurl .= urlencode("- **Web server**: ".$_SERVER["SERVER_SOFTWARE"]."\n");
					$bugbaseurl .= urlencode("- **PHP**: ".php_sapi_name().' '.phpversion()."\n");
					$bugbaseurl .= urlencode("- **Database**: ".$db::LABEL.' '.$db->getVersion()."\n");
					$bugbaseurl .= urlencode("- **URL(s)**: ".$_SERVER["REQUEST_URI"]."\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("## Expected and actual behavior\n");
					$bugbaseurl .= urlencode("[*Verbose description*]\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("## Steps to reproduce the behavior\n");
					$bugbaseurl .= urlencode("[*Verbose description*]\n");
					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("## [Attached files](https://help.github.com/articles/issue-attachments) (Screenshots, screencasts, dolibarr.log, debugging information…)\n");
					$bugbaseurl .= urlencode("[*Files*]\n");
					$bugbaseurl .= urlencode("\n");

					$bugbaseurl .= urlencode("\n");
					$bugbaseurl .= urlencode("## Report\n");
				} elseif (getDolGlobalString('MAIN_BUGTRACK_ENABLELINK')) {
					$bugbaseurl = getDolGlobalString('MAIN_BUGTRACK_ENABLELINK');
				} else {
					$bugbaseurl = "";
				}

				// Execute hook printBugtrackInfo
				$parameters = array('bugbaseurl' => $bugbaseurl);
				$reshook = $hookmanager->executeHooks('printBugtrackInfo', $parameters); // Note that $action and $object may have been modified by some hooks
				if (empty($reshook)) {
					$bugbaseurl .= $hookmanager->resPrint;
				} else {
					$bugbaseurl = $hookmanager->resPrint;
				}

				print '<div id="blockvmenuhelpbugreport" class="blockvmenuhelp">';
				print '<a class="help" target="_blank" rel="noopener noreferrer" href="'.$bugbaseurl.'"><i class="fas fa-bug"></i> '.$langs->trans("FindBug").'</a>';
				print '</div>';
			}

			print "</div>\n";
			print "<!-- End Help Block-->\n";
			print "\n";
		}

		print "</div>\n";
		print "<!-- End left menu -->\n";
		print "\n";

		// Execute hook printLeftBlock
		$parameters = array();
		$reshook = $hookmanager->executeHooks('printLeftBlock', $parameters); // Note that $action and $object may have been modified by some hooks
		print $hookmanager->resPrint;

		print '</div></div> <!-- End side-nav id-left -->'; // End div id="side-nav" div id="id-left"
	}

	print "\n";
	print '<!-- Begin right area -->'."\n";

	if (empty($leftmenuwithoutmainarea)) {
		main_area($title);
	}
}


/**
 *  Begin main area
 *
 *  @param	string	$title		Title
 *  @return	void
 */
function main_area($title = '')
{
	global $conf, $langs, $hookmanager;

	if (empty($conf->dol_hide_leftmenu) && !GETPOST('dol_openinpopup', 'aZ09')) {
		print '<div id="id-right">';
	}

	print "\n";

	print '<!-- Begin div class="fiche" -->'."\n".'<div class="fiche">'."\n";

	$hookmanager->initHooks(array('main'));
	$parameters = array();
	$reshook = $hookmanager->executeHooks('printMainArea', $parameters); // Note that $action and $object may have been modified by some hooks
	print $hookmanager->resPrint;

	if (getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')) {
		print info_admin($langs->trans("WarningYouAreInMaintenanceMode", getDolGlobalString('MAIN_ONLY_LOGIN_ALLOWED')), 0, 0, '1', 'warning maintenancemode');
	}

	// Permit to add user company information on each printed document by setting SHOW_SOCINFO_ON_PRINT
	if (getDolGlobalString('SHOW_SOCINFO_ON_PRINT') && GETPOST('optioncss', 'aZ09') == 'print' && empty(GETPOST('disable_show_socinfo_on_print', 'aZ09'))) {
		$parameters = array();
		$reshook = $hookmanager->executeHooks('showSocinfoOnPrint', $parameters);
		if (empty($reshook)) {
			print '<!-- Begin show mysoc info header -->'."\n";
			print '<div id="mysoc-info-header">'."\n";
			print '<table class="centpercent div-table-responsive">'."\n";
			print '<tbody>';
			print '<tr><td rowspan="0" class="width20p">';
			if (getDolGlobalString('MAIN_SHOW_LOGO') && !getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') && getDolGlobalString('MAIN_INFO_SOCIETE_LOGO')) {
				print '<img id="mysoc-info-header-logo" style="max-width:100%" alt="" src="'.DOL_URL_ROOT.'/viewimage.php?cache=1&modulepart=mycompany&file='.urlencode('logos/'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_LOGO'))).'">';
			}
			print '</td><td  rowspan="0" class="width50p"></td></tr>'."\n";
			print '<tr><td class="titre bold">'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_NOM')).'</td></tr>'."\n";
			print '<tr><td>'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS')).'<br>'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_ZIP')).' '.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_TOWN')).'</td></tr>'."\n";
			if (getDolGlobalString('MAIN_INFO_SOCIETE_TEL')) {
				print '<tr><td style="padding-left: 1em" class="small">'.$langs->trans("Phone").' : '.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_TEL')).'</td></tr>';
			}
			if (getDolGlobalString('MAIN_INFO_SOCIETE_MAIL')) {
				print '<tr><td style="padding-left: 1em" class="small">'.$langs->trans("Email").' : '.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_MAIL')).'</td></tr>';
			}
			if (getDolGlobalString('MAIN_INFO_SOCIETE_WEB')) {
				print '<tr><td style="padding-left: 1em" class="small">'.$langs->trans("Web").' : '.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_WEB')).'</td></tr>';
			}
			print '</tbody>';
			print '</table>'."\n";
			print '</div>'."\n";
			print '<!-- End show mysoc info header -->'."\n";
		}
	}
}


/**
 *  Return helpbaseurl, helppage and mode
 *
 *  @param	string		$helppagename		Page name ('EN:xxx,ES:eee,FR:fff,DE:ddd...' or 'http://localpage')
 *  @param  Translate	$langs				Language
 *  @return	array{helpbaseurl:string,helppage:string,mode:string}	Array of help urls
 */
function getHelpParamFor($helppagename, $langs)
{
	$helpbaseurl = '';
	$helppage = '';
	$mode = '';

	if (preg_match('/^http/i', $helppagename)) {
		// If complete URL
		$helpbaseurl = '%s';
		$helppage = $helppagename;
		$mode = 'local';
	} else {
		// If WIKI URL
		$reg = array();
		if (preg_match('/^es/i', $langs->defaultlang)) {
			$helpbaseurl = 'http://wiki.dolibarr.org/index.php/%s';
			if (preg_match('/ES:([^|]+)/i', $helppagename, $reg)) {
				$helppage = $reg[1];
			}
		}
		if (preg_match('/^fr/i', $langs->defaultlang)) {
			$helpbaseurl = 'http://wiki.dolibarr.org/index.php/%s';
			if (preg_match('/FR:([^|]+)/i', $helppagename, $reg)) {
				$helppage = $reg[1];
			}
		}
		if (preg_match('/^de/i', $langs->defaultlang)) {
			$helpbaseurl = 'http://wiki.dolibarr.org/index.php/%s';
			if (preg_match('/DE:([^|]+)/i', $helppagename, $reg)) {
				$helppage = $reg[1];
			}
		}
		if (empty($helppage)) {	// If help page not already found
			$helpbaseurl = 'http://wiki.dolibarr.org/index.php/%s';
			if (preg_match('/EN:([^|]+)/i', $helppagename, $reg)) {
				$helppage = $reg[1];
			}
		}
		$mode = 'wiki';
	}
	return array('helpbaseurl' => $helpbaseurl, 'helppage' => $helppage, 'mode' => $mode);
}


/**
 *  Show a search area.
 *  Used when the javascript quick search is not used.
 *
 *  @param  string	$urlaction          Url post
 *  @param  string	$urlobject          Url of the link under the search box
 *  @param  string	$title              Title search area
 *  @param  string	$htmlmorecss        Add more css
 *  @param  string	$htmlinputname      Field Name input form
 *  @param	string	$accesskey			Accesskey
 *  @param  string  $prefhtmlinputname  Complement for id to avoid multiple same id in the page
 *  @param	string	$img				Image to use
 *  @param	int		$showtitlebefore	Show title before input text instead of into placeholder. This can be set when output is dedicated for text browsers.
 *  @param	int		$autofocus			Set autofocus on field
 *  @return	string
 */
function printSearchForm($urlaction, $urlobject, $title, $htmlmorecss, $htmlinputname, $accesskey = '', $prefhtmlinputname = '', $img = '', $showtitlebefore = 0, $autofocus = 0)
{
	global $langs, $user;

	$ret = '';
	$ret .= '<form action="'.$urlaction.'" method="post" class="searchform nowraponall tagtr">';
	$ret .= '<input type="hidden" name="token" value="'.newToken().'">';
	$ret .= '<input type="hidden" name="savelogin" value="'.dol_escape_htmltag($user->login).'">';
	if ($showtitlebefore) {
		$ret .= '<div class="tagtd left">'.$title.'</div> ';
	}
	$ret .= '<div class="tagtd">';
	$ret .= img_picto('', $img, '', 0, 0, 0, '', 'paddingright width20');
	$ret .= '<input type="text" class="flat '.$htmlmorecss.'"';
	$ret .= ' style="background-repeat: no-repeat; background-position: 3px;"';
	$ret .= ($accesskey ? ' accesskey="'.$accesskey.'"' : '');
	$ret .= ' placeholder="'.strip_tags($title).'"';
	$ret .= ($autofocus ? ' autofocus' : '');
	$ret .= ' name="'.$htmlinputname.'" id="'.$prefhtmlinputname.$htmlinputname.'" />';
	$ret .= '<button type="submit" class="button bordertransp nohover" style="padding-top: 4px; padding-bottom: 4px; padding-left: 6px; padding-right: 6px">';
	$ret .= '<span class="fa fa-search"></span>';
	$ret .= '</button>';
	$ret .= '</div>';
	$ret .= "</form>\n";
	return $ret;
}


if (!function_exists("llxFooter")) {
	/**
	 * Show HTML footer
	 * Close div /DIV class=fiche + /DIV id-right + /DIV id-container + /BODY + /HTML.
	 * If global var $delayedhtmlcontent was filled, we output it just before closing the body.
	 *
	 * Note: also called by functions.lib:recordNotFound
	 *
	 * @param	string	$comment    				A text to add as HTML comment into HTML generated page
	 * @param	string	$zone						'private' (for private pages) or 'public' (for public pages)
	 * @param	int		$disabledoutputofmessages	Clear all messages stored into session without displaying them
	 * @return	void
	 * @phan-suppress PhanRedefineFunction
	 */
	function llxFooter($comment = '', $zone = 'private', $disabledoutputofmessages = 0)
	{
		global $conf, $db, $langs, $user, $mysoc, $object, $hookmanager, $action;
		global $delayedhtmlcontent;
		global $contextpage, $page, $limit, $mode;
		global $dolibarr_distrib;

		$ext = 'layout='.urlencode($conf->browser->layout).'&version='.urlencode(getDolVersionForUrl());

		// Hook to add more things on all pages within fiche DIV
		$llxfooter = '';
		$parameters = array();
		$reshook = $hookmanager->executeHooks('llxFooter', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		if (empty($reshook)) {
			$llxfooter .= $hookmanager->resPrint;
		} elseif ($reshook > 0) {
			$llxfooter = $hookmanager->resPrint;
		}
		if ($llxfooter) {
			print $llxfooter;
		}

		// Global html output events ($mesgs, $errors, $warnings)
		// A page loaded in background by an ajax tool (noflusheventmessages=1) keeps them in session:
		// they are returned to the ajax tool by the next JsonResponse (JsonResponse::addSessionEventMessages()).
		if (!GETPOSTINT('noflusheventmessages')) {
			dol_htmloutput_events($disabledoutputofmessages);
		}

		// Code for search criteria persistence.
		// $user->lastsearch_values was set by the GETPOST when form field search_xxx exists
		if (is_object($user) && !empty($user->lastsearch_values_tmp) && is_array($user->lastsearch_values_tmp)) {
			// Clean and save data
			foreach ($user->lastsearch_values_tmp as $key => $val) {
				unset($_SESSION['lastsearch_values_tmp_'.$key]); // Clean array to rebuild it just after
				if (count($val) && empty($_POST['button_removefilter']) && empty($_POST['button_removefilter_x'])) {
					if (empty($val['sortfield'])) {
						unset($val['sortfield']);
					}
					if (empty($val['sortorder'])) {
						unset($val['sortorder']);
					}
					dol_syslog('Save lastsearch_values_tmp_'.$key.'='.json_encode($val, 0)." (systematic recording of last search criteria)");
					$_SESSION['lastsearch_values_tmp_'.$key] = json_encode($val);
					unset($_SESSION['lastsearch_values_'.$key]);
				} elseif (!empty($_POST['button_removefilter']) || !empty($_POST['button_removefilter_x'])) {
					unset($_SESSION['lastsearch_values_'.$key]);	// Filters were removed, so previously saved criteria must not be restored later
				}
			}
		}

		$relativepathstring = $_SERVER["PHP_SELF"];
		// Clean $relativepathstring
		if (constant('DOL_URL_ROOT')) {
			$relativepathstring = preg_replace('/^'.preg_quote(constant('DOL_URL_ROOT'), '/').'/', '', $relativepathstring);
		}
		$relativepathstring = preg_replace('/^\//', '', $relativepathstring);
		$relativepathstring = preg_replace('/^custom\//', '', $relativepathstring);
		if (preg_match('/list\.php$/', $relativepathstring)) {
			unset($_SESSION['lastsearch_contextpage_tmp_'.$relativepathstring]);
			unset($_SESSION['lastsearch_page_tmp_'.$relativepathstring]);
			unset($_SESSION['lastsearch_limit_tmp_'.$relativepathstring]);
			unset($_SESSION['lastsearch_mode_tmp_'.$relativepathstring]);

			if (!empty($contextpage)) {
				$_SESSION['lastsearch_contextpage_tmp_'.$relativepathstring] = $contextpage;
			}
			if (!empty($page) && $page > 0) {
				$_SESSION['lastsearch_page_tmp_'.$relativepathstring] = $page;
			}
			if (!empty($limit) && $limit != $conf->liste_limit) {
				$_SESSION['lastsearch_limit_tmp_'.$relativepathstring] = $limit;
			}
			if (!empty($mode)) {
				$_SESSION['lastsearch_mode_tmp_'.$relativepathstring] = $mode;
			}

			unset($_SESSION['lastsearch_contextpage_'.$relativepathstring]);
			unset($_SESSION['lastsearch_page_'.$relativepathstring]);
			unset($_SESSION['lastsearch_limit_'.$relativepathstring]);
			unset($_SESSION['lastsearch_mode_'.$relativepathstring]);
		}

		// Core error message
		if (getDolGlobalString('MAIN_CORE_ERROR')) {
			// Ajax version
			if ($conf->use_javascript_ajax) {
				$title = img_warning().' '.$langs->trans('CoreErrorTitle');
				print ajax_dialog($title, $langs->trans('CoreErrorMessage'));
			} else {
				// html version
				$msg = img_warning().' '.$langs->trans('CoreErrorMessage');
				print '<div class="error">'.$msg.'</div>';
			}

			//define("MAIN_CORE_ERROR",0);      // Constant was defined and we can't change value of a constant
		}

		print "\n\n";

		print '</div> <!-- End div class="fiche" -->'."\n"; // End div fiche

		if (empty($conf->dol_hide_leftmenu) && !GETPOST('dol_openinpopup', 'aZ09')) {
			print '</div> <!-- End div id-right -->'."\n"; // End div id-right
		}

		if (empty($conf->dol_hide_leftmenu) && empty($conf->dol_use_jmobile)) {
			print '</div> <!-- End div id-container -->'."\n"; // End div container
		}

		print "\n";
		if ($comment) {
			print '<!-- '.$comment.' -->'."\n";
		}

		printCommonFooter($zone);

		if (!empty($delayedhtmlcontent)) {
			print $delayedhtmlcontent;
		}

		if (!empty($conf->use_javascript_ajax)) {
			print "\n".'<!-- Includes JS Footer of Dolibarr -->'."\n";
			print '<script src="'.DOL_URL_ROOT.'/core/js/lib_foot.js.php?lang='.$langs->defaultlang . '&' . $ext .'"></script>'."\n";
		}

		// A div for the #dialogforpopup popup
		print "\n<!-- A div to allow dialog popup by jQuery('#dialogforpopup').dialog() -->\n";
		print '<div id="dialogforpopup" style="display: none;"></div>'."\n";

		// A div for the #uiblock
		print "\n<!-- A div to allow uiblock by dolBlockUI(message) -->\n";
		print '<div id="dol-block-ui" style="display: none;"><div class="message">Loading...</div></div>'."\n";


		// Add code for the asynchronous anonymous first ping (for telemetry)
		// You can use &forceping=1 in parameters to force the ping if the ping was already sent.
		// The ping prints the hash of the instance unique id, so forcing it is reserved to a logged admin
		// and is ignored for anonymous visitors, for example on public pages.
		$forceping = (GETPOSTINT('forceping') && !empty($user->id) && !empty($user->admin)) ? 1 : 0;

		if (($_SERVER["PHP_SELF"] == DOL_URL_ROOT.'/index.php') || $forceping) {
			require_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';

			$hash_unique_id_ping = getHashUniqueIdOfRegistration('sha256');

			$constanttosavelastko = 'MAIN_LAST_PING_KO_DATE';
			$constanttosavefirstok = 'MAIN_FIRST_PING_OK_DATE';
			$constanttosavefirstokid = 'MAIN_FIRST_PING_OK_ID';

			if (!getDolGlobalString($constanttosavefirstok)
				|| (!empty($conf->file->instance_unique_id) && (($hash_unique_id_ping.' - '.DOL_VERSION) != getDolGlobalString($constanttosavefirstokid)) && (getDolGlobalString($constanttosavefirstokid) != 'disabled'))
			|| $forceping) {
				// No ping done if we are into an alpha version
				if (strpos('alpha', DOL_VERSION) > 0 && !$forceping) {
					print "\n<!-- NO JS CODE TO ENABLE the anonymous Ping. It is an alpha version -->\n";
				} elseif (empty($_COOKIE['DOLINSTALLNOPING_'.$hash_unique_id_ping]) || $forceping) {	// Cookie is set when we uncheck the checkbox in the installation wizard.
					// Output code for ping
					include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

					$arrayofmoredata = array(
						'action' => 'dolibarrping',
						'datesys' => dol_print_date(dol_now(), 'standard', 'gmt'),

						'country_code' => ($mysoc->country_code ? $mysoc->country_code : 'unknown'),
						'company_state' => ($mysoc->state ? $mysoc->state : '')		// Label of the state/department, not its id
					);
					printCodeForPing($constanttosavelastko, $constanttosavefirstok, $arrayofmoredata, $forceping);
				} else {
					$now = dol_now();
					print "\n<!-- NO JS CODE TO ENABLE the anonymous Ping. It was disabled -->\n";
					include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
					dolibarr_set_const($db, $constanttosavefirstok, dol_print_date($now, 'dayhourlog', 'gmt'), 'chaine', 0, '', $conf->entity);
					dolibarr_set_const($db, $constanttosavefirstokid, 'disabled', 'chaine', 0, '', $conf->entity);
				}
			} else {
					print "\n<!-- NO JS CODE TO call the ping. It was already done for this couple uniqueid and version -->\n";
			}
		}

		// Add code for the asynchronous registration of the use of the BlockedLog module if not yet done but ready (in case past submission failed)
		// You can use &forceregistration=1 in parameters to force also the recall if the call was already sent.
		$forceregistration = GETPOSTINT('forceregistration');

		if ((isModEnabled('blockedlog') || isModEnabled('blockedlogcert')) && (($_SERVER["PHP_SELF"] == DOL_URL_ROOT.'/index.php') || $forceregistration)) {
			require_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';

			// Registration data are checked into BLOCKEDLOGCERT_REGISTRATION_* by module BlockedLogCert and into BLOCKEDLOG_REGISTRATION_* by module BlockedLog
			// Conditions must be the same than the conditions to push the registration from the page admin/registration.php of the module enabled
			$isregistrationpossible = false;
			if (isModEnabled('blockedlogcert')) {
				// Same conditions than the page blockedlogcert/admin/registration.php
				require_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';
				$isregistrationpossible = isRegistrationDataSavedCert();
			} elseif (isModEnabled('blockedlog')) {
				// Same conditions than the page blockedlog/admin/registration.php
				$isregistrationpossible = isRegistrationDataSaved();
			}

			if (!$isregistrationpossible) {
				print "\n<!-- NO JS CODE TO ENABLE the registration. Registration data not saved -->\n";
			} else {
				$hash_unique_id_registration = getHashUniqueIdOfRegistration();
				// Status of the registration is saved into MAIN_*_REGISTRATIONCERT_* by module BlockedLogCert and into MAIN_*_REGISTRATION_* by module BlockedLog
				$suffixregistration = (isModEnabled('blockedlogcert') ? 'REGISTRATIONCERT' : 'REGISTRATION');
				$constanttosavelastko = 'MAIN_LAST_'.$suffixregistration.'_KO_DATE';
				$constanttosavefirstok = 'MAIN_FIRST_'.$suffixregistration.'_OK_DATE';
				$constanttosavefirstokid = 'MAIN_FIRST_'.$suffixregistration.'_OK_ID';

				if (!getDolGlobalString($constanttosavefirstok)
					|| (!empty($conf->file->instance_unique_id) && ($hash_unique_id_registration.' - '.DOL_VERSION != getDolGlobalString($constanttosavefirstokid)) && (getDolGlobalString($constanttosavefirstokid) != 'disabled'))
				|| $forceregistration) {
					// No registration done if we are into an alpha or beta version
					if ((strpos('alpha', DOL_VERSION) > 0 || strpos('beta', DOL_VERSION) > 0) && !$forceregistration) {
						print "\n<!-- NO JS CODE TO ENABLE the registration. It is an alpha or beta version -->\n";
					} elseif (empty($_COOKIE['DOLINSTALLNOPING_'.$hash_unique_id_registration]) || $forceregistration) {	// Cookie is set when we uncheck the checkbox in the installation wizard.
						// Output code for ping
						include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

						// Registration data are saved into BLOCKEDLOGCERT_REGISTRATION_* by module BlockedLogCert and into BLOCKEDLOG_REGISTRATION_* by module BlockedLog
						$prefixregistration = (isModEnabled('blockedlogcert') ? 'BLOCKEDLOGCERT_REGISTRATION_' : 'BLOCKEDLOG_REGISTRATION_');
						$company_state = $mysoc->state;
						if (getDolGlobalString($prefixregistration.'STATE')) {	// The state is saved as an id
							include_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
							$company_state = getState(getDolGlobalInt($prefixregistration.'STATE'));
						}

						$arrayofdata = array(
							'action' => (isModEnabled('blockedlogcert') ? 'dolibarrregistrationcert' : 'dolibarrregistration'),	// To distinguish registrations of module BlockedLogCert from those of BlockedLog
							'datesys' => dol_print_date(dol_now(), 'standard', 'gmt'),

							'company_name' => getDolGlobalString($prefixregistration.'NAME', $mysoc->name),
							'company_email' => getDolGlobalString($prefixregistration.'EMAIL', $mysoc->email),
							'company_idprof1' => getDolGlobalString('MAIN_INFO_SIREN', $mysoc->idprof1),
							'company_idprof2' => getDolGlobalString('MAIN_INFO_SIRET', $mysoc->idprof2),
							'company_address' => getDolGlobalString($prefixregistration.'ADDRESS', $mysoc->address),
							'company_state' => $company_state,
							'company_zip' => getDolGlobalString($prefixregistration.'ZIP', $mysoc->zip),
							'company_town' => getDolGlobalString($prefixregistration.'TOWN', $mysoc->town),
							'country_code' => $mysoc->country_code,

							'provider_name' => getDolGlobalString('MAIN_INFO_ITPROVIDER_NAME'),
							'provider_email' => getDolGlobalString('MAIN_INFO_ITPROVIDER_MAIL'),
							'provider_phone' => getDolGlobalString('MAIN_INFO_ITPROVIDER_PHONE'),
							'provider_address' => getDolGlobalString('MAIN_INFO_ITPROVIDER_ADDRESS'),
							'provider_state' => getDolGlobalString('MAIN_INFO_ITPROVIDER_STATE'),
							'provider_zip' => getDolGlobalString('MAIN_INFO_ITPROVIDER_ZIP'),
							'provider_town' => getDolGlobalString('MAIN_INFO_ITPROVIDER_TOWN'),
							'provider_country' => getDolGlobalString('MAIN_INFO_ITPROVIDER_COUNTRY'),
							'provider_idprof1' => getDolGlobalString('MAIN_INFO_ITPROVIDER_IDPROF1'),
							'provider_idprof2' => getDolGlobalString('MAIN_INFO_ITPROVIDER_IDPROF2')
						);
						printCodeForPing($constanttosavelastko, $constanttosavefirstok, $arrayofdata, $forceregistration);
					} else {
						$now = dol_now();
						print "\n<!-- NO JS CODE TO ENABLE the registration. It was disabled -->\n";
						include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
						dolibarr_set_const($db, $constanttosavefirstok, dol_print_date($now, 'dayhourlog', 'gmt'), 'chaine', 0, '', $conf->entity);
						dolibarr_set_const($db, $constanttosavefirstokid, 'disabled', 'chaine', 0, '', $conf->entity);
					}
				} else {
					print "\n<!-- NO JS CODE TO call the registration. It was already done for this couple uniqueid and version -->\n";
				}
			}
		}

		// Add code for the asynchronous emulation of pushing a tracking counter of the use of the BlockedLog module trigger(for test purposes)
		// You can use &forceregistration=1 in parameters to force also the recall if the call was already sent.
		/*
		$forcepushcounter = GETPOSTINT('forcepushcounter');

		if (isModEnabled('blockedlogcert') && ($_SERVER["PHP_SELF"] == DOL_URL_ROOT.'/index.php') && $forcepushcounter) {
			include_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';
			$islne = isALNEQualifiedVersion(1, 1);
			if (!$islne) {
				print "\n<!-- NO CALL TO API TO PUSH COUNTER. Not a LNE qualified version -->\n";
			} elseif (!isRegistrationDataSaved()) {
				print "\n<!-- NO CALL TO API TO PUSH COUNTER. Registration data not saved -->\n";
			} else {
				// Get last ID and hash into $tmpresult
				include_once DOL_DOCUMENT_ROOT.'/blockedlog/class/blockedlog.class.php';
				$tmpblockedlog = new BlockedLog($db);
				$tmpresult = $tmpblockedlog->getPreviousHash(0, 0);

				if ((int) $tmpresult['previousid']) {
					$tmpresult2 = $tmpblockedlog->getPreviousHash(0, (int) $tmpresult['previousid']);	// Get previous record

					if ((int) $tmpresult2['previousid']) {
						// Call remote API service to record the last counter
						$resultcall = callApiToPushCounter((int) $tmpresult['previousid'], $tmpresult['previoushash'], $tmpresult['previousdatecreation'], 1, (int) $tmpresult2['previousid'], $tmpresult2['previoushash'], $tmpresult2['previousdatecreation']);

						$algo = 'sha256';
						$hash_unique_id = getHashUniqueIdOfRegistration($algo);		// The hash of the unique IDof instance

						print "\n<!-- API TO PUSH COUNTER WAS CALLED. Result is ".$resultcall.". You may have log into dolibarr_dolibarrpushcounter.log for hash_unique_id=".dol_trunc($hash_unique_id, 10)." -->\n";
					}
				} else {
					print "\n<!-- NO CALL TO API TO PUSH COUNTER. Last rowid and signature not found -->\n";
				}
			}
		}
		*/



		$parameters = array();
		$reshook = $hookmanager->executeHooks('beforeBodyClose', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook > 0) {
			print $hookmanager->resPrint;
		}

		print "</body>\n";
		print "</html>\n";
	}
}
