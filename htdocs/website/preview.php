<?php
/* Copyright (C) 2027 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 *     \file       htdocs/website/preview.php
 *     \ingroup    website
 *     \brief      Page to preview a page of a website from the backoffice.
 *                 Unlike htdocs/public/website/index.php, this page requires to be logged in
 *                 with a user that has read permission on the Website module, and it outputs the page
 *                 whatever its status is (online or offline), so draft pages can be previewed.
 */

// Load Dolibarr environment (this requires to be logged in)
require '../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/website/class/website.class.php';
require_once DOL_DOCUMENT_ROOT.'/website/class/websitepage.class.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 * @var string $dolibarr_main_data_root
 */

// Load translation files required by the page
$langs->loadLangs(array('errors', 'website'));

// Security check
if (!$user->hasRight('website', 'read')) {
	accessforbidden();
}

/*
 * View
 */

$websitekey = GETPOST('website', 'alpha');
$pageid = GETPOSTINT('pageid');
$pageref = GETPOST('pageref', 'alphanohtml');
// If page is xx/pagename, xx is a language, we set $pageref to pagename
$reg = array();
if (preg_match('/^(\w\w)\/(.*)$/', $pageref, $reg)) {
	$pageref = $reg[2];
}

// Fetch the website (the fetch filters on entity)
$object = new Website($db);
$result = $object->fetch(0, $websitekey);
if ($result <= 0) {
	http_response_code(404);
	print $langs->trans('ErrorRecordNotFound');
	exit;
}

// Fetch the page. We must check the page belongs to the website, as the fetch on id does not filter on website.
$objectpage = new WebsitePage($db);
$result = 0;
if ($pageid > 0) {
	$result = $objectpage->fetch($pageid);
	if ($result > 0 && $objectpage->fk_website != $object->id) {
		$result = 0; // Page found but it belongs to another website
	}
} elseif ($pageref) {
	// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
	$result = $objectpage->fetch(0, (string) $object->id, $pageref);
	if ($result == 0) {
		// Page not found from ref=pageurl, we try using alternative alias
		// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
		$result = $objectpage->fetch(0, (string) $object->id, null, $pageref);
	}
}
if ($result <= 0) {
	http_response_code(404);
	print $langs->trans('ErrorRecordNotFound');
	exit;
}
$pageid = (int) $objectpage->id;

// Build path of the tpl file of the page
$original_file = $dolibarr_main_data_root.($conf->entity > 1 ? '/'.$conf->entity : '').'/website/'.$object->ref.'/page'.$pageid.'.tpl.php';

// Security: We forbid directory traversal as well as pipes in file names.
if (preg_match('/\.\./', $original_file) || preg_match('/[<>|]/', $original_file)) {
	dol_syslog('Refused to deliver file '.$original_file, LOG_WARNING);
	http_response_code(404);
	print $langs->trans('ErrorRecordNotFound');
	exit;
}

$original_file_osencoded = dol_osencode($original_file); // New file name encoded in OS encoding charset

if (!dol_is_file($original_file_osencoded)) {
	http_response_code(404);
	print $langs->trans('RequestedPageHasNoContentYet', $pageid);
	exit;
}

// Output page content.
// The constant USEDOLIBARRSERVER makes core/website.inc.php bypass the check on the page status,
// so a logged user can preview a page whatever its status (online or offline).
// We do not define USEDOLIBARREDITOR, to keep the same rendering as when page is served publicly.
define('USEDOLIBARRSERVER', 1);

print '<!-- Page content '.$original_file.' rendered with DOLIBARR SERVER in preview mode from backoffice -->'."\n";
include_once $original_file_osencoded; // Note: The pageXXX.tpl.php shown here contains a formatting with dolWebsiteOutput() at end of page.
