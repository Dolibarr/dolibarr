<?php
/* Copyright (C) 2026 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 *	\file       htdocs/versionmod.inc.php
 * 	\ingroup	core
 *  \brief      File included by main files of the Unalterable Log module
 */

// The name of the module to manage the Unalterable Log.
// If you develop a different application, your can change this name.
if (!defined('BLOCKEDLOG_NAME')) {
	define('BLOCKEDLOG_NAME', 'BlockedLog');		// BlockedLog = "Log inalterable" in french.
}

// The version of the POS system (Immutable Log system)
// This is the constant used to build answer of function getBlockedLogVersionToShow().
if (!defined('BLOCKEDLOG_VERSION')) {
	define('BLOCKEDLOG_VERSION', DOL_VERSION);
}

// Note: The constant CERTIF_LNE is no more defined here. It is defined by htdocs/blockedlogcert/versionmod.inc.php.
// When it is not defined, the LNE features are disabled (same behaviour than CERTIF_LNE = '0').

// Array of dir/files to include in the signature of the scope of the certification files.
// This array will be used by the script: dev/buikd/generate_filelist_xml.php release=auto
// to generate the filelist.xml file.
$arrayofunalterablefiles = array(
	//array('dir' => dirname(__FILE__).'/../../htdocs/', 'file' => 'version.inc.php'),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/blockedlog', 'file' => 'all', 'regextoinclude' => '(\.php|\.sql)$', 'regextoexclude' => ''),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/compta/cashcontrol/class', 'file' => 'cashcontrol.class.php'),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/core/class', 'file' => 'all', 'regextoinclude' => '(interfaces.class.php|commontrigger.class.php)$', 'regextoexclude' => ''),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/core/modules', 'file' => 'modBlockedLog.class.php'),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/core/triggers', 'file' => 'interface_99_modBlockedlog_ActionsBlockedLog.class.php'),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/install/mysql/tables', 'file' => 'all', 'regextoinclude' => 'llx_blockedlog\..*(php|sql)$', 'regextoexclude' => ''),
	array('dir' => dirname(dirname(dirname(__FILE__))).'/htdocs/takepos', 'file' => 'all', 'regextoinclude' => '(receipt|send.php).php')
);
