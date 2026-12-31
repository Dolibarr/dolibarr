<?php
/* Copyright (C) 2005-2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 *
 * This file is a modified version of datepicker.php from phpBSM to fix some
 * bugs, to add new features and to dramatically increase speed.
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
 *       \file       htdocs/core/bookmarks_page.php
 *       \brief      File to return a page with the complete list of bookmarks
 */

//if (! defined('NOREQUIREUSER'))   define('NOREQUIREUSER','1');	// Not disabled cause need to load personalized language
//if (! defined('NOREQUIREDB'))   define('NOREQUIREDB','1');		// Not disabled cause need to load personalized language
//if (! defined('NOREQUIRESOC'))    define('NOREQUIRESOC','1');
//if (! defined('NOREQUIRETRAN')) define('NOREQUIRETRAN','1');		// Not disabled cause need to do translations
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
//if (! defined('NOREQUIREHTML'))  define('NOREQUIREHTML',1);

require_once '../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

if (GETPOST('lang', 'aZ09')) {
	$langs->setDefaultLang(GETPOST('lang', 'aZ09')); // If language was forced on URL by the main.inc.php
}

$langs->loadLangs(array("main"));

$right = ($langs->trans("DIRECTION") == 'rtl' ? 'left' : 'right');
$left = ($langs->trans("DIRECTION") == 'rtl' ? 'right' : 'left');


/*
 * View
 */

// Important: Following code is to avoid page request by browser and PHP CPU at each Dolibarr page access.
if (GETPOSTINT('cache')) {
	header('Cache-Control: max-age='.GETPOSTINT('cache').', public');
	// For a .php, we must set an Expires to avoid to have it forced to an expired value by the web server
	header('Expires: '.gmdate('D, d M Y H:i:s', dol_now('gmt') + GETPOSTINT('cache')).' GMT');
	// HTTP/1.0
	header('Pragma: token=public');
} else {
	// HTTP/1.0
	header('Cache-Control: no-cache');
}

$title = $langs->trans("Bookmarks");

// URL http://mydolibarr/core/bookmarks_page?dol_use_jmobile=1 can be used for tests
$head = '<!-- Bookmarks -->'."\n";	// This is used by DoliDroid to know page is a bookmark selection page
$arrayofjs = array('/core/js/lib_foot_search_tool.js');
$arrayofcss = array();
top_htmlhead($head, $title, 0, 0, $arrayofjs, $arrayofcss);



print '<body>'."\n";
print '<div>';
//print '<br>';

// Instantiate hooks of thirdparty module
$hookmanager->initHooks(array('bookmarks'));

// Define $bookmarks
$bookmarkList = '';
$searchForm = '';
$newbtn = '';
$listbtn = '';
$bookmarkNb = 0;


if (!isModEnabled('bookmark')) {
	$langs->load("admin");
	$bookmarkList .= '<br><span class="opacitymedium">'.$langs->trans("WarningModuleNotActive", $langs->transnoentitiesnoconv("Bookmarks")).'</span>';
	$bookmarkList .= '<br><br>';
} else {
	// Menu with list of bookmarks
	$sql = "SELECT rowid, title, url, target FROM ".MAIN_DB_PREFIX."bookmark";
	$sql .= " WHERE (fk_user = ".((int) $user->id)." OR fk_user is NULL OR fk_user = 0)";
	$sql .= " AND entity IN (".getEntity('bookmarks').")";
	$sql .= " ORDER BY position";
	if ($resql = $db->query($sql)) {
		$bookmarkList = '<div id="dropdown-bookmarks-list" class="start">';
		$i = 0;
		while ((!getDolGlobalString('BOOKMARKS_SHOW_IN_MENU') || $i < getDolGlobalInt('BOOKMARKS_SHOW_IN_MENU')) && $obj = $db->fetch_object($resql)) {
			$bookmarkList .= '<a class="dropdown-item bookmark-item'.(strpos($obj->url, 'http') === 0 ? ' bookmark-item-external' : '').'" id="bookmark-item-'.$obj->rowid.'" data-id="'.$obj->rowid.'" '.($obj->target == 1 ? ' target="_blank" rel="noopener noreferrer"' : '').' href="'.dol_escape_htmltag($obj->url).'" >';
			$bookmarkList .= dol_escape_htmltag($obj->title);
			$bookmarkList .= '</a>';
			$i++;
			$bookmarkNb++;
		}
		$bookmarkList .= '</div>';


		// Url to go on the create new bookmark page, with the url of the page to bookmark
		// preset when it is known (url provided for example by DoliDroid that knows the page we were on before opening this bookmarks page)
		if ($user->hasRight('bookmark', 'creer')) {
			$urlofpage = GETPOST('url', 'alpha');
			$newbtn .= '<a class="top-menu-dropdown-link" title="'.dol_escape_htmltag($langs->trans('AddThisPageToBookmarks')).'" href="'.dol_escape_htmltag(DOL_URL_ROOT.'/bookmarks/card.php?action=create'.($urlofpage ? '&url='.urlencode($urlofpage) : '').'&backtopage='.urlencode(DOL_URL_ROOT.'/bookmarks/list.php')).'" >';
			$newbtn .= img_picto('', 'add', '', 0, 0, 0, '', 'pictofixedwidth paddingright').dol_escape_htmltag($langs->trans('AddThisPageToBookmarks')).'</a>';
		}

		// Url to list/edit bookmarks
		$listbtn = '<a class="top-menu-dropdown-link" title="'.dol_escape_htmltag($langs->trans('EditBookmarks')).'" href="'.DOL_URL_ROOT.'/bookmarks/list.php" >';
		$listbtn .= img_picto('', 'edit', 'class="pictofixedwidth paddingright opacitymedium"').$langs->trans('EditBookmarks').'</a>';


		$searchForm .= '<input name="bookmark" id="top-bookmark-search-input" class="dropdown-search-input" placeholder="'.$langs->trans('Bookmarks').'" autocomplete="off"';
		$searchForm .= ' data-search-tool-target="#dropdown-bookmarks-list .bookmark-item"';
		$searchForm .= ' data-no-item-target="#top-bookmark-search-nothing-found"';
		$searchForm .= ' >';
	} else {
		dol_print_error($db);
	}
}

// Execute hook printBookmarks
$parameters = array('bookmarks'=>$bookmarkList);
$reshook = $hookmanager->executeHooks('printBookmarks', $parameters); // Note that $action and $object may have been modified by some hooks
if (empty($reshook)) {
	$bookmarkList .= $hookmanager->resPrint;
} else {
	$bookmarkList = $hookmanager->resPrint;
}


print "\n";
print "<!-- Begin Bookmarks list -->\n";
print '<div class="center"><div class="center" style="padding: 30px 0;">';
print '<style>
.menu_titre { padding-top: 7px; }
/* Style to render this page like the bookmark dropdown of the top menu */
/* The tools area uses the full page width, so the side margins are set on the other areas only */
#blockvmenusearch { display: block; width: auto; margin: 0; padding-left: 0; padding-right: 0; }
.bookmark-header { padding: 8px 12px 8px 16px; margin: 0 30px 15px 30px; }
.bookmark-footer { border-top: 1px solid #f0f0f0; background-color: #f9f9f9; padding: 10px 50px; text-align: start; }
.bookmark-footer a.top-menu-dropdown-link { display: block; margin: 5px 0px; padding-left: 0; padding-right: 0; white-space: normal; word-break: break-word; }
.bookmark-body { margin: 0 30px; padding: 20px; max-height: none; overflow-y: visible; }
/* Same picto size and offset for tools and bookmarks, so all texts are aligned */
.bookmark-body .dropdown-item.bookmark-item { padding-left: 0; padding-right: 0; }
.bookmark-footer .pictofixedwidth, .bookmark-body .bookmark-item:before { box-sizing: content-box; width: 20px; padding: 0 0 0 2px; margin: 0; margin-inline-end: 5px; text-align: center; }
</style>';
print '<div id="blockvmenusearch" class="tagtable center searchpage">'."\n";

if (isModEnabled('bookmark')) {
	print "\n";
	print '<!-- Search input -->'."\n";
	print '<div class="dropdown-header bookmark-header">'.$searchForm.'</div>'."\n";

	print "\n";
	print '<!-- Menu bookmark tools: add bookmark and edit bookmarks -->'."\n";
	print '<div class="bookmark-footer">'.$newbtn.$listbtn."\n";
	print '<div class="clearboth"></div></div>'."\n";
}

print "\n";
print '<!-- Menu body: list of bookmarks -->'."\n";
print '<div class="bookmark-body dropdown-body">'."\n";
print $bookmarkList."\n";
if (isModEnabled('bookmark')) {
	print '<span id="top-bookmark-search-nothing-found" class="'.($bookmarkNb ? 'hidden-search-result ' : '').'opacitymedium">'.$langs->trans("NoBookmarkFound").'</span>'."\n";
}
print '</div>'."\n";

print '</div>'."\n";
print '</div></div>';
print "\n<!-- End SearchForm -->\n";

print '</div>';
print '</body></html>'."\n";

$db->close();
