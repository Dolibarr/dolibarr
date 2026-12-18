<?php
/* Copyright (C) 2003       Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2012  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012  Regis Houssin           <regis.houssin@capnetworks.com>
 * Copyright (C) 2019       Open-DSI                <support@open-dsi.fr>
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
 *  \file       htdocs/core/modules/modIntracommreport.class.php
 * 	\ingroup    Intracomm report
 *	\brief      Description and activation file for the module intracomm report
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';


/**
 *  Description and activation class for module intracommreport
 */
class modIntracommreport extends DolibarrModules
{
	/**
	 *   Constructor. Define names, constants, directories, boxes, permissions
	 *
	 *   @param      DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;
		$this->numero = 68000;

		$this->family = "financial";
		$this->module_position = '64';
		// Module label (no space allowed), used if translation string 'ModuleXXXName' not found (where XXX is value of numeric property 'numero' of module)
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "Intracomm report management (Support for French DEB/DES format)";

		// Possible values for version are: 'development', 'experimental', 'dolibarr' or 'dolibarr_deprecated' or version
		$this->version = 'development';

		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'intracommreport';

		// Data directories to create when module is enabled
		$this->dirs = array('/intracommreport/temp');

		// Config pages
		$this->config_page_url = array("intracommreport.php@intracommreport");

		// Dependencies
		$this->depends = array("modFacture", "modTax", "modCategorie"); // List of modules id that must be enabled if this module is enabled
		$this->requiredby = array(); // List of modules id to disable if this one is disabled
		$this->conflictwith = array(); // List of modules id this module is in conflict with
		$this->phpmin = array(7, 0); // Minimum version of PHP required by module
		$this->need_dolibarr_version = array(13, 0, -5); // Minimum version of Dolibarr required by module
		$this->langfiles = array("intracommreport");

		// Constants
		// List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
		$this->const = array(
			1 => array('INTRACOMMREPORT_ADDON', 'chaine', 'mod_intracommreport_standard', 'Numbering module for intracomm report', 1),
		);

		// Tabs
		$this->tabs = array();

		// Css
		$this->module_parts = array();

		// Boxes
		$this->boxes = array();

		// Dictionaries
		if (!isset($conf->intracommreport->enabled)) {
			$conf->intracommreport = new stdClass();
			$conf->intracommreport->enabled = 0;
		}

		// Dictionaries
		$this->dictionaries = array(
			'langs'=>'intracommreport',
			'tabname'=>array(MAIN_DB_PREFIX."c_intracommreport_mode_transport"),
			'tablib'=>array("c_intracommreport_mode_transport"),
			'tabsql'=>array('SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'c_intracommreport_mode_transport as f'),
			'tabsqlsort'=>array("label ASC"),
			'tabfield'=>array("code,label"),
			'tabfieldvalue'=>array("code,label"),
			'tabfieldinsert'=>array("code,label"),
			'tabrowid'=>array("rowid"),
			'tabcond'=>array(isModEnabled('intracommreport')),
			'tabhelp'=>array(array('code' => 'TransportModeCodeHelp'))
		);

		// Permissions
		$this->rights = array();
		$this->rights_class = 'intracommreport';
		$r = 0;

		$r++;
		$this->rights[$r][0] = 68001;
		$this->rights[$r][1] = 'Read intracomm report';
		$this->rights[$r][2] = 'r';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'read';

		$r++;
		$this->rights[$r][0] = 68002;
		$this->rights[$r][1] = 'Create/modify intracomm report';
		$this->rights[$r][2] = 'w';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'write';

		$r++;
		$this->rights[$r][0] = 68004;
		$this->rights[$r][1] = 'Delete intracomm report';
		$this->rights[$r][2] = 'd';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'delete';

		// Main menu entries
		$this->menu = array(); // List of menus to add
		$r = 0;

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=accountancy',
			'type' => 'left',
			'titre' => 'IntraCommReport',
			'prefix' => img_picto('', $this->picto, 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu' => 'accountancy',
			'leftmenu' => 'intracommreport',
			'url' => '/intracommreport/list.php',
			'langs' => 'intracommreport',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("intracommreport")',
			'perms' => '$user->hasRight("intracommreport", "read")',
			'target' => '',
			'user' => 2,
			'object' => 'IntraCommReport'
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=intracommreport',
			'type' => 'left',
			'titre' => 'IntraCommReportList',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'intracommreport_list',
			'url' => '/intracommreport/list.php',
			'langs' => 'intracommreport',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("intracommreport")',
			'perms' => '$user->hasRight("intracommreport", "read")',
			'target' => '',
			'user' => 2,
			'object' => 'IntraCommReport'
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=intracommreport',
			'type' => 'left',
			'titre' => 'NewDeclaration',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'intracommreport_new',
			'url' => '/intracommreport/card.php?action=create',
			'langs' => 'intracommreport',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("intracommreport")',
			'perms' => '$user->hasRight("intracommreport", "write")',
			'target' => '',
			'user' => 2,
			'object' => 'IntraCommReport'
		);

		// Exports
		$r = 1;
	}

	/**
	 *		Function called when module is enabled.
	 *		The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *		It also creates data directories
	 *
	 *      @param      string	$options    Options when enabling module ('', 'noboxes')
	 *      @return     int             	1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf, $mysoc;

		$result = $this->_load_tables('/install/mysql/', 'intracommreport');
		if ($result < 0) {
			return -1; // Do not activate module if error 'not allowed' returned when loading module SQL queries (the _load_table run sql with run_sql with the error allowed parameter set to 'default')
		}

		// Set default constants on first enable
		if ($mysoc->state_code == '2A' || $mysoc->state_code == '2B') {
			$state = '20';
		} else {
			$state = $mysoc->state_code;
		}
		if (!getDolGlobalString('INTRACOMMREPORT_RECEIVE_REGION_CODE')) {
			dolibarr_set_const($this->db, 'INTRACOMMREPORT_RECEIVE_REGION_CODE', $state, 'chaine', 0, '', $conf->entity);
		}
		if (!getDolGlobalString('INTRACOMMREPORT_SHIP_REGION_CODE')) {
			dolibarr_set_const($this->db, 'INTRACOMMREPORT_SHIP_REGION_CODE', $state, 'chaine', 0, '', $conf->entity);
		}

		// Create extrafields during init
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$extrafields->addExtraField(
			'mode_transport', // Code of attribute
			"ModeTransport", // label of attribute
			'sellist', // Type of attribute
			1, // Position of attribute
			'0', // Size/length of attribute
			'facture', // Element type
			0, // Is field unique or not
			0, // Is field required or not
			'3', // Defaulted value
			array('options' => array('c_intracommreport_mode_transport:label:code::(active:=:1)' => 'Mode Transport table')), // Params for field
			1, // Is attribute always editable regardless of the document status
			'', // Permission to check
			'1', // Visibility
			'0', // Deprecated. Use visibility instead.
			'', // Computed value
			'0', // Entity of extrafields (for multicompany modules)
			'intracommreport', // Language file
			'isModEnabled("intracommreport")', // Condition to have the field enabled or not
			0,
			0 // printable
		);
		$extrafields->addExtraField(
			'mode_transport', // Code of attribute
			"ModeTransport", // label of attribute
			'sellist', // Type of attribute
			1, // Position of attribute
			'0', // Size/length of attribute
			'facture_fourn', // Element type
			0, // Is field unique or not
			0, // Is field required or not
			'3', // Defaulted value
			array('options' => array('c_intracommreport_mode_transport:label:code::(active:=:1)' => 'Mode Transport table')), // Params for field
			1, // Is attribute always editable regardless of the document status
			'', // Permission to check
			'1', // Visibility
			'0', // Deprecated. Use visibility instead.
			'', // Computed value
			'0', // Entity of extrafields (for multicompany modules)
			'intracommreport', // Language file
			'isModEnabled("intracommreport")', // Condition to have the field enabled or not
			0,
			0 // printable
		);

		// Add type of contact
		$sql = array();
		$sql[] = "INSERT INTO ".MAIN_DB_PREFIX."c_type_contact (element, source, code, libelle, active) SELECT 'intracommreport', 'internal', 'INTRACOMMREPORTRESP', 'Responsible for the intracomm report', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."c_type_contact WHERE element = 'intracommreport' AND code = 'INTRACOMMREPORTRESP')";

		return $this->_init($sql, $options);
	}
}
