<?php
/* Copyright (C) 2012 Nicolas Villa aka Boyquotes http://informetic.fr
 * Copyright (C) 2013 Florian Henry <florian.henry@opn-concept.pro>
 * Copyright (C) 2024		MDW				<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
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
 *	\file       core/lib/oauth.lib.php
 *	\brief      Function for module Oauth
 *	\ingroup    oauth
 */


// API access parameters OAUTH

/**
 * Return array of possible OAUTH2 services
 *
 * @return 	array<string[]>				Array of services
 */
function getAllOauth2Array()
{
	$list = array(
		array(
			'OAUTH_AMAZON_NAME',
			'OAUTH_AMAZON_ID',
			'OAUTH_AMAZON_SECRET',
		),
		array(
			'OAUTH_BITBUCKET_NAME',
			'OAUTH_BITBUCKET_ID',
			'OAUTH_BITBUCKET_SECRET',
		),
		array(
			'OAUTH_BITLY_NAME',
			'OAUTH_BITLY_ID',
			'OAUTH_BITLY_SECRET',
		),
		array(
			'OAUTH_BITRIX24_NAME',
			'OAUTH_BITRIX24_ID',
			'OAUTH_BITRIX24_SECRET',
		),
		array(
			'OAUTH_BOX_NAME',
			'OAUTH_BOX_ID',
			'OAUTH_BOX_SECRET',
		),
		array(
			'OAUTH_BUFFER_NAME',
			'OAUTH_BUFFER_ID',
			'OAUTH_BUFFER_SECRET',
		),
		array(
			'OAUTH_DAILYMOTION_NAME',
			'OAUTH_DAILYMOTION_ID',
			'OAUTH_DAILYMOTION_SECRET',
		),
		array(
			'OAUTH_DEVIANTART_NAME',
			'OAUTH_DEVIANTART_ID',
			'OAUTH_DEVIANTART_SECRET',
		),
		array(
			'OAUTH_DROPBOX_NAME',
			'OAUTH_DROPBOX_ID',
			'OAUTH_DROPBOX_SECRET',
		),
		array(
			'OAUTH_ETSY_NAME',
			'OAUTH_ETSY_ID',
			'OAUTH_ETSY_SECRET',
		),
		array(
			'OAUTH_EVEONLINE_NAME',
			'OAUTH_EVEONLINE_ID',
			'OAUTH_EVEONLINE_SECRET',
		),
		array(
			'OAUTH_FACEBOOK_NAME',
			'OAUTH_FACEBOOK_ID',
			'OAUTH_FACEBOOK_SECRET',
		),
		array(
			'OAUTH_FITBIT_NAME',
			'OAUTH_FITBIT_ID',
			'OAUTH_FITBIT_SECRET',
		),
		array(
			'OAUTH_FIVEHUNDREDPX_NAME',
			'OAUTH_FIVEHUNDREDPX_ID',
			'OAUTH_FIVEHUNDREDPX_SECRET',
		),
		array(
			'OAUTH_FLICKR_NAME',
			'OAUTH_FLICKR_ID',
			'OAUTH_FLICKR_SECRET',
		),
		array(
			'OAUTH_FOURSQUARE_NAME',
			'OAUTH_FOURSQUARE_ID',
			'OAUTH_FOURSQUARE_SECRET',
		),
		array(
			'OAUTH_GITHUB_NAME',
			'OAUTH_GITHUB_ID',
			'OAUTH_GITHUB_SECRET',
			'OAUTH_GITHUB_DESC',
		),
		array(
			'OAUTH_GOOGLE_NAME',
			'OAUTH_GOOGLE_ID',
			'OAUTH_GOOGLE_SECRET',
			'OAUTH_GOOGLE_DESC',
		),
		array(
			'OAUTH_HUBIC_NAME',
			'OAUTH_HUBIC_ID',
			'OAUTH_HUBIC_SECRET',
		),
		array(
			'OAUTH_INSTAGRAM_NAME',
			'OAUTH_INSTAGRAM_ID',
			'OAUTH_INSTAGRAM_SECRET',
		),
		array(
			'OAUTH_LINKEDIN_NAME',
			'OAUTH_LINKEDIN_ID',
			'OAUTH_LINKEDIN_SECRET',
		),
		array(
			'OAUTH_MAILCHIMP_NAME',
			'OAUTH_MAILCHIMP_ID',
			'OAUTH_MAILCHIMP_SECRET',
		),
		array(
			'OAUTH_MICROSOFT_NAME',
			'OAUTH_MICROSOFT_ID',
			'OAUTH_MICROSOFT_SECRET',
		),
		array(
			'OAUTH_MICROSOFT2_NAME',
			'OAUTH_MICROSOFT2_ID',
			'OAUTH_MICROSOFT2_SECRET',
		),
		array(
			'OAUTH_MICROSOFT3_NAME',
			'OAUTH_MICROSOFT3_ID',
			'OAUTH_MICROSOFT3_SECRET',
			'OAUTH_MICROSOFT3_DESC',
		),
		array(
			'OAUTH_MICROSOFTAPP_NAME',
			'OAUTH_MICROSOFTAPP_ID',
			'OAUTH_MICROSOFTAPP_SECRET',
			'OAUTH_MICROSOFTAPP_DESC',
		),
		array(
			'OAUTH_NEST_NAME',
			'OAUTH_NEST_ID',
			'OAUTH_NEST_SECRET',
		),
		array(
			'OAUTH_NETATMO_NAME',
			'OAUTH_NETATMO_ID',
			'OAUTH_NETATMO_SECRET',
		),
		array(
			'OAUTH_PARROTFLOWERPOWER_NAME',
			'OAUTH_PARROTFLOWERPOWER_ID',
			'OAUTH_PARROTFLOWERPOWER_SECRET',
		),
		array(
			'OAUTH_PAYPAL_NAME',
			'OAUTH_PAYPAL_ID',
			'OAUTH_PAYPAL_SECRET',
		),
		array(
			'OAUTH_POCKET_NAME',
			'OAUTH_POCKET_ID',
			'OAUTH_POCKET_SECRET',
		),
		array(
			'OAUTH_QUICKBOOKS_NAME',
			'OAUTH_QUICKBOOKS_ID',
			'OAUTH_QUICKBOOKS_SECRET',
		),
		array(
			'OAUTH_REDDIT_NAME',
			'OAUTH_REDDIT_ID',
			'OAUTH_REDDIT_SECRET',
		),
		array(
			'OAUTH_REDMINE_NAME',
			'OAUTH_REDMINE_ID',
			'OAUTH_REDMINE_SECRET',
		),
		array(
			'OAUTH_RUNKEEPER_NAME',
			'OAUTH_RUNKEEPER_ID',
			'OAUTH_RUNKEEPER_SECRET',
		),
		array(
			'OAUTH_SCOOPIT_NAME',
			'OAUTH_SCOOPIT_ID',
			'OAUTH_SCOOPIT_SECRET',
		),
		array(
			'OAUTH_SOUNDCLOUD_NAME',
			'OAUTH_SOUNDCLOUD_ID',
			'OAUTH_SOUNDCLOUD_SECRET',
		),
		array(
			'OAUTH_SPOTIFY_NAME',
			'OAUTH_SPOTIFY_ID',
			'OAUTH_SPOTIFY_SECRET',
		),
		array(
			'OAUTH_STRAVA_NAME',
			'OAUTH_STRAVA_ID',
			'OAUTH_STRAVA_SECRET',
		),
		array(
			'OAUTH_STRIPETEST_NAME',
			'OAUTH_STRIPETEST_ID',
			'OAUTH_STRIPETEST_SECRET_KEY',
		),
		array(
			'OAUTH_STRIPELIVE_NAME',
			'OAUTH_STRIPELIVE_ID',
			'OAUTH_STRIPELIVE_SECRET_KEY',
		),
		array(
			'OAUTH_TUMBLR_NAME',
			'OAUTH_TUMBLR_ID',
			'OAUTH_TUMBLR_SECRET',
		),
		array(
			'OAUTH_TWITTER_NAME',
			'OAUTH_TWITTER_ID',
			'OAUTH_TWITTER_SECRET',
		),
		array(
			'OAUTH_USTREAM_NAME',
			'OAUTH_USTREAM_ID',
			'OAUTH_USTREAM_SECRET',
		),
		array(
			'OAUTH_VIMEO_NAME',
			'OAUTH_VIMEO_ID',
			'OAUTH_VIMEO_SECRET',
		),
		array(
			'OAUTH_YAHOO_NAME',
			'OAUTH_YAHOO_ID',
			'OAUTH_YAHOO_SECRET',
		),
		array(
			'OAUTH_YAMMER_NAME',
			'OAUTH_YAMMER_ID',
			'OAUTH_YAMMER_SECRET',
		),
		array(
			'OAUTH_GENERIC_NAME',
			'OAUTH_GENERIC_ID',
			'OAUTH_GENERIC_SECRET',
		)
	);

	return $list;
}


/**
 * Return array of tabs to use on pages to setup cron module.
 *
 * @return 	array<string,array<string,string>>		Array of tabs
 */
function getSupportedOauth2Array()
{
	// Supported OAUTH (a provider is supported when a file xxx_oauthcallback.php is available into htdocs/core/modules/oauth)
	$supportedoauth2array = array(
		'OAUTH_GOOGLE_NAME' => array(
			'callbackfile' => 'google',		// used to generate the filename: google_oauthcallback.php
			'picto' => 'google',
			'urlforapp' => 'OAUTH_GOOGLE_DESC',
			'name' => 'Google',
			'urlforcredentials' => 'https://console.developers.google.com/',
			'availablescopes' => 'userinfo_email,userinfo_profile,openid,email,profile,cloud_print,admin_directory_user,gmail_full,contact,https://www.googleapis.com/auth/contacts,https://www.googleapis.com/auth/calendar',
			'returnurl' => '/core/modules/oauth/google_oauthcallback.php'
		),
	);
	if (isModEnabled('stripe')) {
		$supportedoauth2array['OAUTH_STRIPETEST_NAME'] = array(
			'callbackfile' => 'stripetest',
			'picto' => 'stripe',
			'urlforapp' => '',
			'name' => 'StripeTest',
			'urlforcredentials' => 'https://dashboard.stripe.com/settings/connect',
			'availablescopes' => 'read_write',
			'returnurl' => '/core/modules/oauth/stripetest_oauthcallback.php'
		);
		$supportedoauth2array['OAUTH_STRIPELIVE_NAME'] = array(
			'callbackfile' => 'stripelive',
			'picto' => 'stripe',
			'urlforapp' => '',
			'name' => 'StripeLive',
			'urlforcredentials' => 'https://dashboard.stripe.com/settings/connect',
			'availablescopes' => 'read_write',
			'returnurl' => '/core/modules/oauth/stripelive_oauthcallback.php'
		);
	}
	$supportedoauth2array['OAUTH_GITHUB_NAME'] = array(
		'callbackfile' => 'github',
		'picto' => 'github',
		'urlforapp' => 'OAUTH_GITHUB_DESC',
		'name' => 'GitHub',
		'urlforcredentials' => 'https://github.com/settings/developers',
		'availablescopes' => 'user,public_repo',
		'returnurl' => '/core/modules/oauth/github_oauthcallback.php'
	);
	// See https://learn.microsoft.com/fr-fr/azure/active-directory/develop/quickstart-register-app#register-an-application
	$supportedoauth2array['OAUTH_MICROSOFT_NAME'] = array(
		'callbackfile' => 'microsoft',
		'picto' => 'microsoft',
		'urlforapp' => 'OAUTH_MICROSOFT_DESC',
		'name' => 'Microsoft [outlook.office365]',
		'urlforcredentials' => 'https://portal.azure.com/',
		// User.Read is a microsoftgraph scope, if it's not working, do not select it
		'availablescopes' => 'openid,offline_access,profile,email,User.Read,https://outlook.office365.com/IMAP.AccessAsUser.All,https://outlook.office365.com/SMTP.Send',
		'returnurl' => '/core/modules/oauth/microsoft_oauthcallback.php'
	);
	$supportedoauth2array['OAUTH_MICROSOFT2_NAME'] = array(
		'callbackfile' => 'microsoft2',
		'picto' => 'microsoft',
		'urlforapp' => 'OAUTH_MICROSOFT2_DESC',
		'name' => 'Microsoft [outlook.office]',
		'urlforcredentials' => 'https://portal.azure.com/',
		// User.Read is a microsoftgraph scope, if it's not working, do not select it
		'availablescopes' => 'openid,offline_access,profile,email,User.Read,https://outlook.office.com/.default',
		'returnurl' => '/core/modules/oauth/microsoft2_oauthcallback.php'
	);
	$supportedoauth2array['OAUTH_MICROSOFT3_NAME'] = array(
		'callbackfile' => 'microsoft3',
		'picto' => 'microsoft',
		'urlforapp' => 'OAUTH_MICROSOFT3_DESC',
		'name' => 'Microsoft Exchange Online [SMTP/IMAP]',
		'urlforcredentials' => 'https://portal.azure.com/',
		// CRITICAL: Use ONLY outlook.office.com scopes here, do NOT mix with Graph scopes (openid/profile/email).
		// Mixing two resource namespaces in one token request causes AADSTS28000 error.
		// offline_access is a neutral scope (no resource prefix) and is allowed alongside any resource.
		// Azure delegated permissions must be declared on the 'Office 365 Exchange Online' API (service principal 00000002-0000-0ff1-ce00-000000000000), NOT on Microsoft Graph.
		// Both APIs expose permissions named SMTP.Send and IMAP.AccessAsUser.All: granting the Graph ones leaves the token request for outlook.office.com without any matching consent.
		'availablescopes' => 'offline_access,https://outlook.office.com/SMTP.Send,https://outlook.office.com/IMAP.AccessAsUser.All',
		'returnurl' => '/core/modules/oauth/microsoft3_oauthcallback.php'
	);
	$supportedoauth2array['OAUTH_MICROSOFTAPP_NAME'] = array(
		'callbackfile' => 'microsoftapp',
		'picto' => 'microsoft',
		'urlforapp' => 'OAUTH_MICROSOFTAPP_DESC',
		'name' => 'Microsoft Exchange Online App-only [SMTP/IMAP, client credentials]',
		'urlforcredentials' => 'https://portal.azure.com/',
		// App-only mode (client credentials grant flow): the token is requested with the application
		// credentials only, without any user login/consent dance and without refresh token.
		// The scope must be the ".default" scope of the Exchange Online resource.
		// Azure permissions required: Office 365 Exchange Online > Application > IMAP.AccessAsApp (and/or
		// POP.AccessAsApp, SMTP.SendAsApp) with admin consent, and the application service principal
		// registered into Exchange Online with access granted on the mailboxes to poll
		// (New-ServicePrincipal + Add-MailboxPermission).
		'availablescopes' => 'https://outlook.office365.com/.default',
		'returnurl' => '/core/modules/oauth/microsoftapp_oauthcallback.php'
	);

	// Add a generic Oauth token handler. Tested with Mastodon.
	$supportedoauth2array['OAUTH_GENERIC_NAME'] = array(
		'callbackfile' => 'generic',
		'picto' => 'generic',
		'urlforapp' => 'OAUTH_GENERIC_DESC',
		'name' => 'Generic',
		'urlforcredentials' => '',
		'availablescopes' => 'Standard',
		'returnurl' => '/core/modules/oauth/generic_oauthcallback.php'
	);

	return $supportedoauth2array;
}


/**
 * Return a human readable diagnostic of the setup of an OAuth2 provider entry, to append to an
 * error message or a log line. Only tells whether each constant is filled, never their value.
 *
 * @param	string	$genericstring		Provider key in uppercase used to build the constants (example: 'MICROSOFT3')
 * @param	string	$keyforprovider		Label of the provider entry, empty for the unnamed one
 * @return	string						Example: "service=Microsoft3-mylabel, entity=1, OAUTH_MICROSOFT3-mylabel_ID=set, OAUTH_MICROSOFT3-mylabel_SCOPE=MISSING"
 */
function getOauthSetupDiagnostic($genericstring, $keyforprovider = '')
{
	global $conf;

	$prefix = 'OAUTH_'.$genericstring.($keyforprovider ? '-'.$keyforprovider : '');

	$found = array();
	foreach ($conf->global as $constname => $constvalue) {
		if (strpos($constname, $prefix.'_') === 0) {
			$found[$constname] = empty($constvalue) ? 'EMPTY' : 'set';
		}
	}
	// _SCOPE feeds the 'state' parameter, so a provider entry never saved with scopes has no such constant at all.
	if (!isset($found[$prefix.'_SCOPE'])) {
		$found[$prefix.'_SCOPE'] = 'MISSING';
	}
	ksort($found);

	$out = 'service='.ucfirst(strtolower($genericstring)).($keyforprovider ? '-'.$keyforprovider : '');
	$out .= ', entity='.$conf->entity;
	foreach ($found as $constname => $status) {
		$out .= ', '.$constname.'='.$status;
	}

	return $out;
}

/**
 * Return array of tabs to used on pages to setup cron module.
 *
 * @return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function oauthadmin_prepare_head()
{
	global $langs, $conf;
	$h = 0;
	$head = array();

	$head[$h][0] = DOL_URL_ROOT.'/admin/oauth.php';
	$head[$h][1] = $langs->trans("OAuthServices");
	$head[$h][2] = 'services';
	$h++;

	$head[$h][0] = DOL_URL_ROOT.'/admin/oauthlogintokens.php';
	$head[$h][1] = $langs->trans("TokenManager");
	$head[$h][2] = 'tokengeneration';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'oauthadmin');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'oauthadmin', 'remove');


	return $head;
}

/**
 * Return whether a mobile OAuth state nonce has the expected format.
 *
 * @param	mixed	$nonce	Nonce to check
 * @return	bool			True for 64 lowercase hexadecimal characters
 */
function isValidMobileAppOAuthStateNonce($nonce)
{
	return is_string($nonce) && preg_match('/^[a-f0-9]{64}$/', $nonce) === 1;
}

/**
 * Check the state binding of a mobile handoff token.
 *
 * @param	mixed	$tokenstate		State stored with the token
 * @param	mixed	$sessionstate	State saved in the login session
 * @param	mixed	$nonce			Nonce supplied by the app
 * @return	bool					True when all values match
 */
function isValidMobileAppOAuthHandoffTokenState($tokenstate, $sessionstate, $nonce)
{
	if (!is_string($tokenstate) || !is_string($sessionstate) || !isValidMobileAppOAuthStateNonce($nonce)) {
		return false;
	}
	return hash_equals($tokenstate, $sessionstate.'~'.$nonce);
}

/**
 * Split the optional DoliDroid nonce from a mobile OAuth state.
 *
 * @param	mixed	$state	OAuth state
 * @return	array{stateforoauth:string,stateforparsing:string,ismobileapphandoff:bool,mobileappstate:string,valid:bool}
 */
function parseMobileAppOAuthState($state)
{
	$state = is_string($state) ? $state : '';
	$result = array(
		'stateforoauth' => $state,
		'stateforparsing' => $state,
		'ismobileapphandoff' => false,
		'mobileappstate' => '',
		'valid' => true,
	);
	if ($state === '' || strpos($state, '-mobileapp') === false || !preg_match('/-mobileapp(?:~|$)/', $state)) {
		return $result;
	}

	$result['ismobileapphandoff'] = true;
	$parts = explode('~', $state);
	if (count($parts) === 1 && preg_match('/-mobileapp$/', $parts[0])) {
		// The initial request has no nonce yet; DoliDroid adds it to the Google URL.
		$result['stateforparsing'] = preg_replace('/-mobileapp$/', '', $parts[0]);
		return $result;
	}
	if (count($parts) !== 2 || !preg_match('/-mobileapp$/', $parts[0]) || !isValidMobileAppOAuthStateNonce($parts[1])) {
		$result['valid'] = false;
		$result['stateforparsing'] = preg_replace('/-mobileapp(?:~.*)?$/', '', $state);
		return $result;
	}

	$result['stateforoauth'] = $parts[0];
	$result['stateforparsing'] = preg_replace('/-mobileapp$/', '', $parts[0]);
	$result['mobileappstate'] = $parts[1];
	return $result;
}

/**
 * Return the Google OAuth handoff status of the client from its user agent:
 * 'browser' (standard web browser), 'unsupported' (mobile app without handoff support,
 * old version without version token) or 'supported' (mobile app >= 3.0.72 with Custom Tab,
 * deep link and OAuth state binding, token "DoliDroid/x.y.z" in user agent).
 *
 * @return	string		'browser', 'unsupported' or 'supported'
 */
function getMobileAppOAuthHandoffStatus()
{
	global $conf;

	$useragent = empty($conf->browser->ua) ? '' : $conf->browser->ua;
	if (strpos($useragent, 'DoliDroid') === false) {
		return 'browser';
	}
	if (preg_match('/DoliDroid\/(\d+\.\d+\.\d+)/', $useragent, $reg) && version_compare($reg[1], '3.0.72', '>=')) {
		return 'supported';
	}
	return 'unsupported';
}
