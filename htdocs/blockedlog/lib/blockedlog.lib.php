<?php
/* Copyright (C) 2017 ATM Consulting	  <contact@atm-consulting.fr>
 * Copyright (C) 2018 Destailleur Laurent <eldy@users.sourceforge.net>
 * Copyright (C) 2024 MDW				  <mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026 Frédéric France     <frederic.france@free.fr>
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
 *    \file       htdocs/blockedlog/lib/blockedlog.lib.php
 *    \ingroup    system
 *    \brief      Library for common blockedlog functions
 */

include_once DOL_DOCUMENT_ROOT.'/blockedlog/versionmod.inc.php';


/**
 *  Define head array for tabs of blockedlog tools setup pages
 *
 *  @return	string		Version
 */
function getBlockedLogVersionToShow()
{
	// Use the constants of module BlockedLog only, so the version is dissociated from the one of module BlockedLogCert.
	$versionbadge = constant('BLOCKEDLOG_VERSION');
	$versionname = constant('BLOCKEDLOG_NAME');

	if ($versionname != 'BlockedLog') {		// Can add a prefix name before version text for clarity.
		$versionbadge = $versionname.'-'.$versionbadge;
	}

	return $versionbadge;
}


/**
 *  Define head array for tabs of blockedlog tools setup pages
 *
 *  @param	int		$withtabsetup					Add also the tab "Setup"
 *  @return	array<array{0:string,1:string,2:string}>	Array of head
 */
function blockedlogadmin_prepare_head($withtabsetup)
{
	global $db, $langs, $conf, $mysoc;

	$langs->load("blockedlog");

	require_once DOL_DOCUMENT_ROOT.'/blockedlog/class/blockedlog.class.php';

	$param = '';
	$param .= ($withtabsetup? "?withtab=".$withtabsetup : "");
	$param .= (GETPOST('origin') ? ($param ? '&' : '?').'origin='.GETPOST('origin') : '');

	$h = 0;
	$head = array();

	if (!userIsTaxAuditor()) {
		$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/registration.php".$param;
		$head[$h][1] = $langs->trans("UserRegistration");
		$head[$h][2] = 'registration';
		$h++;
	}

	if (!userIsTaxAuditor()) {
		$b = new BlockedLog($db);
		$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/blockedlog_list.php".$param;
		$head[$h][1] = $langs->trans("BrowseBlockedLog");
		if ($b->alreadyUsed()) {
			$head[$h][1] .= (!getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER') ? '<span class="badge marginleftonlyshort">...</span>' : '');
		}
		$head[$h][2] = 'fingerprints';
		$h++;
	}

	$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/blockedlog_archives.php".$param;
	$head[$h][1] = $langs->trans("Archives");
	// Add badge on nb of files
	$block_static = new BlockedLog($db);
	$upload_dir = getMultidirOutput($block_static, 'blockedlog').'/archives';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
	$nbFiles = count(dol_dir_list($upload_dir, 'files', 0, '', '(\.meta|_preview.*\.png)$'));
	$nbLinks = 0;
	if (($nbFiles + $nbLinks) > 0) {
		$head[$h][1] .= '<span class="badge marginleftonlyshort">'.($nbFiles + $nbLinks).'</span>';
	}
	$head[$h][2] = 'archives';
	$h++;

	if (userIsTaxAuditor()) {
		$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/blockedlog_control.php".$param;
		$head[$h][1] = $langs->trans("OtherControl");
		$head[$h][2] = 'control';
		$h++;
	}

	if ($mysoc->country_code == 'FR') {
		$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/documentation.php".$param;
		$head[$h][1] = $langs->trans("Documentation");
		$head[$h][2] = 'documentation';
		$h++;
	}

	if ($withtabsetup && !userIsTaxAuditor()) {
		$head[$h][0] = DOL_URL_ROOT."/blockedlog/admin/blockedlog.php".$param;
		$head[$h][1] = $langs->trans("TechnicalInformation");
		$head[$h][2] = 'technicalinfo';
		$h++;
	}


	$object = new stdClass();

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	// $this->tabs = array('entity:+tabname:Title:@mymodule:/mymodule/mypage.php?id=__ID__');   to add new tab
	// $this->tabs = array('entity:-tabname);   												to remove a tab
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'blockedlog');

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'blockedlog', 'remove');

	return $head;
}


/**
 * Return if the KYC mandatory parameters are set
 * Must be the same fields than the one defined as mandatory into the registration form.
 *
 * @return boolean		True or false
 */
function isRegistrationDataSaved()
{
	global $mysoc;

	$companyname = getDolGlobalString('BLOCKEDLOG_REGISTRATION_NAME', $mysoc->name);
	$companyemail = getDolGlobalString('BLOCKEDLOG_REGISTRATION_EMAIL', $mysoc->email);
	$companycountrycode = $mysoc->country_code;
	$companyidprof1 = getDolGlobalString('MAIN_INFO_SIREN', $mysoc->idprof1);
	$companyidprof2 = getDolGlobalString('MAIN_INFO_SIRET', $mysoc->idprof2);
	//$companytel = getDolGlobalString('BLOCKEDLOG_REGISTRATION_TEL', $mysoc->phone);

	if (empty($companyname) || empty($companycountrycode) || empty($companyidprof1) || empty($companyemail)) {
		return false;
	}
	// ProfId2 is the SIRET, it is mandatory for France only
	if ($companycountrycode == 'FR' && empty($companyidprof2)) {
		return false;
	}
	/*
	$providerset = getDolGlobalString('MAIN_INFO_ITPROVIDER_NAME');	// Can be 'myself'

	if (empty($providerset)) {
		return false;
	}
	*/

	return true;
}


/**
 * Return if the KYC mandatory parameters are set AND pushed/registered centralized server
 *
 * @return boolean		True or false
 */
function isRegistrationDataSavedAndPushed()
{
	return isRegistrationDataSaved() && (bool) getDolGlobalString('MAIN_FIRST_REGISTRATION_OK_DATE');
}


/**
 * Return a hash unique identifier of the registration (used to identify the registration of instance without disclosing personal data)
 * If module BlockedLogCert is enabled, this is a bridge to getHashUniqueIdOfRegistrationCert().
 *
 * @param	string	$algo		Algorithm to use for hash key
 * @return 	string				Hash unique ID
 */
function getHashUniqueIdOfRegistration($algo = 'sha256')
{
	global $conf;

	if (isModEnabled('blockedlogcert')) {
		include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';

		return getHashUniqueIdOfRegistrationCert($algo);
	}

	return dol_hash('dolibarr'.$conf->file->instance_unique_id.($conf->entity > 1 ? $conf->entity : ''), $algo, 1);
}


/**
 * Return if the version is a candidate version to get the LNE certification (see isALNEQualifiedVersionCert()).
 * This module is not the LNE certified one, so this is a bridge to the module BlockedLogCert, used by the core.
 *
 * @param   int<0,1>	$ignoredev			Set this to 1 to ignore the fact the version is an alpha or beta version (to avoid return false on such version)
 * @param   int<0,1>	$ignoremodule		Set this to 1 to not take into account if module BlockedLogCert is on, so function can be used during module activation.
 * @return 	string							'' if false (always if module BlockedLogCert is not enabled), or a string if true
 */
function isALNEQualifiedVersion($ignoredev = 0, $ignoremodule = 0)
{
	if (!isModEnabled('blockedlogcert')) {
		return '';
	}
	include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';

	return isALNEQualifiedVersionCert($ignoredev, $ignoremodule);
}

/**
 * Return if the application is executed with the LNE requirements on (see isALNERunningVersionCert()).
 * This module is not the LNE certified one, so this is a bridge to the module BlockedLogCert, used by the core.
 *
 * @param	int		$blockedlogusagealreadychecked		Test on blockedlog used already done and we suppose it is true.
 * @param	int		$blockedlogmoduleonalreadychecked	Test on blockedlog module already done and we suppose it is true.
 * @return 	boolean										True or false (always false if module BlockedLogCert is not enabled)
 */
function isALNERunningVersion($blockedlogusagealreadychecked = 0, $blockedlogmoduleonalreadychecked = 0)
{
	if (!isModEnabled('blockedlogcert')) {
		return false;
	}
	include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';

	return isALNERunningVersionCert($blockedlogusagealreadychecked, $blockedlogmoduleonalreadychecked);
}

/**
 *      Add legal mention (see pdfCertifMentionblockedLogCert()).
 *      This module is not the LNE certified one, so this is a bridge to the module BlockedLogCert, used by the core.
 *
 *      @param	TCPDF      			$pdf            	Object PDF
 *      @param  Translate			$outputlangs		Object lang
 *      @param  Societe				$seller         	Seller company
 *      @param  int					$default_font_size  Default font size
 *      @param  float				$posy            	Y position
 *      @param  CommonDocGenerator	$pdftemplate    	PDF template
 *      @return	int                                 	0 if nothing done (always if module BlockedLogCert is not enabled), 1 if a mention was printed
 */
function pdfCertifMentionblockedLog(&$pdf, $outputlangs, $seller, $default_font_size, &$posy, $pdftemplate)
{
	if (!isModEnabled('blockedlogcert')) {
		return 0;
	}
	include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';

	return pdfCertifMentionblockedLogCert($pdf, $outputlangs, $seller, $default_font_size, $posy, $pdftemplate);
}

/**
 *   	Add some information from the blockedlog module (see pdfWriteBlockedLogCertSignature()).
 *      This module is not the LNE certified one, so this is a bridge to the module BlockedLogCert, kept for compatibility.
 *
 *   	@param	TCPDF		$pdf     		Object PDF
 *      @param	Translate	$outputlangs	Object lang for output
 * 		@param	float		$page_height	Height of page
 * 		@param	Facture		$object			Object invoice
 * 		@param	int			$w				Width for text
 * 		@param	float		$posx			Pos x
 * 		@param	float		$posy			Pos y
 *      @return	void
 */
function pdfWriteBlockedLogSignature(&$pdf, $outputlangs, $page_height, $object, &$w, &$posx, &$posy)
{
	if (!isModEnabled('blockedlogcert')) {
		return;
	}
	include_once DOL_DOCUMENT_ROOT.'/blockedlogcert/lib/blockedlog.lib.php';

	pdfWriteBlockedLogCertSignature($pdf, $outputlangs, $page_height, $object, $w, $posx, $posy);
}

/**
 * Return if the blocked log was already used to block some events.
 *
 * @param   int<0,1>	$ignoresystem       Ignore system events for the test
 * @return 	boolean							True if blocked log was already used, false if not
 */
function isBlockedLogUsed($ignoresystem = 0)
{
	global $conf, $db;

	$result = true;	// by default restrictions are on, so we can't disable them

	// Note: if module on, we suppose it is used, if not, we check in case of it was disabled.
	if (!isModEnabled('blockedlog')) {
		// Test the cache key
		if (array_key_exists('isblockedlogused', $conf->cache)) {
			return $conf->cache['isblockedlogused'.$ignoresystem];
		}

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."blockedlog";
		$sql .= " WHERE entity = ".((int) $conf->entity);	// Sharing entity in blocked log will never be allowed
		if ($ignoresystem) {
			$sql .= " AND action NOT IN ('MODULE_SET', 'MODULE_RESET')";
		}
		$sql .= $db->plimit(1);

		$resql = $db->query($sql);
		if ($resql !== false) {
			$obj = $db->fetch_object($resql);
			if (!$obj) {
				$result = false;
			}
		} else {
			dol_print_error($db);
		}

		$conf->cache['isblockedlogused'.$ignoresystem] = $result;
	}

	dol_syslog("isBlockedLogUsed: ignoresystem=".$ignoresystem." returns ".(string) $result);

	return $result;
}


/**
 *      sumAmountsForUnalterableEvent
 *
 *      @param	BlockedLog			$block								Object BlockedLog
 *      @param	array<string,int>	$refinvoicefound					Array of ref of invoice already found (to avoid duplicates. Should be useless but just in case of)
 *      @param  array<string,array<string,float>>	$totalhtamount		Array of total per code event and module
 *      @param  array<string,array<string,float>>	$totalvatamount		Array of total per code event and module
 *      @param  array<string,array<string,float>>	$totalamount		Array of total per code event and module
 *      @param  float				$total_ht							Total HT
 *      @param  float				$total_vat							Total VAT
 *      @param  float				$total_ttc							Total TTC
 *      @return	int                                 					Return > 0
 */
function sumAmountsForUnalterableEvent($block, &$refinvoicefound, &$totalhtamount, &$totalvatamount, &$totalamount, &$total_ht, &$total_vat, &$total_ttc)
{
	if ($block->action == 'BILL_VALIDATE') {
		$total_ht = $block->object_data->total_ht;
		$total_vat = $block->object_data->total_tva;
		$total_ttc = $block->object_data->total_ttc;

		// Init to avoid warnings if not initialized yet
		if (!isset($totalamount[$block->action][$block->module_source])) {
			$totalhtamount[$block->action][$block->module_source] = 0;
			$totalvatamount[$block->action][$block->module_source] = 0;
			$totalamount[$block->action][$block->module_source] = 0;
		}

		// We add total for the invoice if "invoice validate event" not yet met.
		// If we already met the event for this object, we keep only first one but this should not happen because edition of validated invoice is not allowed on secured versions.
		if (empty($refinvoicefound[$block->ref_object])) {
			$totalhtamount[$block->action][$block->module_source] += $total_ht;
			$totalvatamount[$block->action][$block->module_source] += $total_vat;
			$totalamount[$block->action][$block->module_source] += $total_ttc;
		}
		$refinvoicefound[$block->ref_object] = 1;
	} elseif ($block->action == 'PAYMENT_CUSTOMER_CREATE' || $block->action == 'PAYMENT_CUSTOMER_DELETE') {
		$total_ht = $block->object_data->amount;
		$total_vat = 0;
		$total_ttc = $block->object_data->amount;

		//$actionkey = $block->action;
		$actionkey = 'PAYMENT_CUSTOMER';

		// Init to avoid warnings if not initialized yet
		if (!isset($totalamount[$actionkey][$block->module_source])) {
			$totalhtamount[$actionkey][$block->module_source] = 0;
			$totalvatamount[$actionkey][$block->module_source] = 0;
			$totalamount[$actionkey][$block->module_source] = 0;
		}

		$totalhtamount[$actionkey][$block->module_source] += $total_ht;
		$totalvatamount[$actionkey][$block->module_source] += $total_vat;
		$totalamount[$actionkey][$block->module_source] += $total_ttc;
	} else {
		$total_ttc = $block->amounts;
	}

	return 1;
}


/**
 * Return if user is a tax auditor.
 * Must be an external user and BLOCKEDLOG_FOR_TAX_AUDITOR must be set to 1 OR
 * BLOCKEDLOG_FOR_TAX_AUDITOR must be set to 2
 *
 * @return	int		Return > 0 if user is an external user so must be restricted to archive control feature
 */
function userIsTaxAuditor()
{
	global $user;

	return (((getDolGlobalString('BLOCKEDLOG_FOR_TAX_AUDITOR') && $user->socid) || getDolGlobalString('BLOCKEDLOG_FOR_TAX_AUDITOR') == '2') ? 1 : 0);
}


/**
 * Migrate an old database to add the .end flag.
 *
 * @return  int		Return -1 if KO, 1 if OK
 */
function migrate_blockedlog_add_end_file()
{
	global $conf, $db, $langs, $mysoc;

	include_once DOL_DOCUMENT_ROOT.'/blockedlog/class/blockedlog.class.php';

	$blocklog_static = new BlockedLog($db);

	// Loop on all entities found in llx_blockedlog
	$listofentities = array();
	$sql = "SELECT DISTINCT entity FROM ".MAIN_DB_PREFIX."blockedlog";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$listofentities[] = $obj->entity;
		}
	} else {
		print '<tr class="trforrunsql"><td colspan="4">';
		print '<b>'.$langs->trans('InitEndFlagFile')."</b>:\n";
		print 'Error: Failed to get list of entities in blockedlog table';
		print '</td></tr>';
		return -1;
	}

	foreach ($listofentities as $entity) {
		print '<tr class="trforrunsql"><td colspan="4">';
		print '<b>'.$langs->trans('InitEndFlagFile')." (entity = ".$entity.")</b>:\n";

		// Load the data of company (country, ...). Erase current one so this function can be used by migration script only.
		$conf->setEntityValues($db, $entity);
		$mysoc = new Societe($db);
		$mysoc->setMysoc($conf);

		$maxid = 0;
		$sql = "SELECT MAX(rowid) as maxid FROM ".MAIN_DB_PREFIX."blockedlog WHERE entity = ".((int) $entity);
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj) {
				$maxid = $obj->maxid;
			}
		} else {
			print 'Error: Failed to get max id of blockedlog table';
			print '</td></tr>';
			return -1;
		}

		$blocklog_static->fetch($maxid);

		$lockfile = $blocklog_static->getEndOfChainFlagFile();

		// Lock acquired, we can now write the new .end file
		$stringtowrite = 'BLOCKEDLOGHEAD '.$blocklog_static->id." ".dol_print_date($blocklog_static->date_creation, 'dayhourrfc', 'gmt')." ".(string) $blocklog_static->signature;

		$stringtowriteencoded = dolEncrypt($stringtowrite, '', '', '', 'dolcrypt-'.$mysoc->idprof1.'-'.$blocklog_static->id);
		$flagnote = $blocklog_static->getObfuscationNote('dolcrypt');

		// Update or create the .end flag file.
		if (defined('BLOCKEDLOG_END_FLAG_IN_A_FILE')) {		// If we want to store the .end flag into a files instead of database (not used, may be for a future need)
			$resultofwrite = $blocklog_static->writeEndOfChainFlagFile($lockfile, $stringtowriteencoded."\n");
			if ($resultofwrite < 0) {
				print $blocklog_static->error;
				print '</td></tr>';
				return -1;
			}
		} else {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."const";
			$sql .= " WHERE name = '".$db->escape(basename($lockfile))."' AND entity = ".((int) $conf->entity);
			$resql = $db->query($sql);

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."const(name, value, type, visible, note, entity)";
			$noteofflag = 'Blockedlog end of chain flag - '.$flagnote;
			$sql .= " VALUES('".$db->escape(basename($lockfile))."', '".$db->escape($stringtowriteencoded)."', 'chaine', 0, '".$db->escape($noteofflag)."', ".((int) $conf->entity).")";
			$resql = $db->query($sql);
			if (!$resql) {
				print "Cannot open for writing the blockedlog .end file ".basename($lockfile);
				print '</td></tr>';
				return -1;
			}
		}

		print $langs->trans("Done");
		print '</td></tr>';
	}

	return 1;
}
