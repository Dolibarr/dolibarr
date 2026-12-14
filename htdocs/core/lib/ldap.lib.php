<?php
/* Copyright (C) 2006		Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2006-2026	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024		Frédéric France			<frederic.france@free.fr>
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
 * or see https://www.gnu.org/
 */

/**
 * \file       htdocs/core/lib/ldap.lib.php
 * \brief      Ensemble de functions de base pour le module LDAP
 * \ingroup    ldap
 */

/**
 * Initialize the array of tabs for customer invoice
 *
 * @return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function ldap_prepare_head()
{
	global $langs, $conf;

	$langs->load("ldap");

	// Onglets
	$head = array();
	$h = 0;

	$head[$h][0] = DOL_URL_ROOT."/admin/ldap.php";
	$head[$h][1] = $langs->trans("LDAPGlobalParameters");
	$head[$h][2] = 'ldap';
	$h++;

	if (getDolGlobalString('LDAP_SYNCHRO_ACTIVE')) {
		$head[$h][0] = DOL_URL_ROOT."/admin/ldap_users.php";
		$head[$h][1] = $langs->trans("LDAPUsersSynchro");
		$head[$h][2] = 'users';
		$h++;
	}

	if (getDolGlobalString('LDAP_SYNCHRO_ACTIVE')) {
		$head[$h][0] = DOL_URL_ROOT."/admin/ldap_groups.php";
		$head[$h][1] = $langs->trans("LDAPGroupsSynchro");
		$head[$h][2] = 'groups';
		$h++;
	}

	if (isModEnabled("societe") && getDolGlobalString('LDAP_CONTACT_ACTIVE')) {
		$head[$h][0] = DOL_URL_ROOT."/admin/ldap_contacts.php";
		$head[$h][1] = $langs->trans("LDAPContactsSynchro");
		$head[$h][2] = 'contacts';
		$h++;
	}

	if (isModEnabled('member') && getDolGlobalString('LDAP_MEMBER_ACTIVE')) {
		$head[$h][0] = DOL_URL_ROOT."/admin/ldap_members.php";
		$head[$h][1] = $langs->trans("LDAPMembersSynchro");
		$head[$h][2] = 'members';
		$h++;
	}

	if (isModEnabled('member') && getDolGlobalString('LDAP_MEMBER_TYPE_ACTIVE')) {
		$head[$h][0] = DOL_URL_ROOT."/admin/ldap_members_types.php";
		$head[$h][1] = $langs->trans("LDAPMembersTypesSynchro");
		$head[$h][2] = 'memberstypes';
		$h++;
	}

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	// $this->tabs = array('entity:+tabname:Title:@mymodule:/mymodule/mypage.php?id=__ID__');   to add new tab
	// $this->tabs = array('entity:-tabname);   												to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'ldap');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'ldap', 'remove');

	return $head;
}

/**
 *  Show button test LDAP synchro
 *
 *  @param	string	$butlabel		Label
 *  @param	string	$testlabel		Label
 *  @param	string	$key			Key
 *  @param	string	$dn				Dn
 *  @param	string	$objectclass	Class
 *  @return	void
 */
function show_ldap_test_button($butlabel, $testlabel, $key, $dn, $objectclass)
{
	global $langs;
	//print 'key='.$key.' dn='.$dn.' objectclass='.$objectclass;

	print '<br>';
	if (!function_exists("ldap_connect")) {
		print '<a class="butActionRefused classfortooltip" href="#" title="'.$langs->trans('LDAPFunctionsNotAvailableOnPHP').'">'.$butlabel.'</a>';
	} elseif (!getDolGlobalString('LDAP_SERVER_HOST')) {
		print '<a class="butActionRefused classfortooltip" href="#" title="'.$langs->trans('LDAPSetupNotComplete').'">'.$butlabel.'</a>';
	} elseif (empty($key) || empty($dn) || empty($objectclass)) {
		$langs->load("errors");
		print '<a class="butActionRefused classfortooltip" href="#" title="'.$langs->trans('ErrorLDAPSetupNotComplete').'">'.$butlabel.'</a>';
	} else {
		print '<a class="butAction reposition" href="'.$_SERVER["PHP_SELF"].'?action='.$testlabel.'">'.$butlabel.'</a>';
	}
	print '<br><br>';
}

/**
 * Show a LDAP array into an HTML output array.
 *
 * @param	array<'count'|int|string,int|string|mixed[]>	$result	Array to show. This array is already encoded into charset_output
 * @param   int			$level		Level
 * @param   int			$count		Count
 * @param   bool		$var		Var deprecated (replaced by css oddeven)
 * @param   int<0,1>	$hide		Hide
 * @param   int			$subcount	Subcount
 * @return  int
 */
function show_ldap_content($result, $level, $count, $var, $hide = 0, $subcount = 0)
{
	$count--;
	if ($count == 0) {
		return -1; // To stop loop
	}
	if (!is_array($result)) {
		return -1;
	}

	$lastkey = array();

	foreach ($result as $key => $val) {
		if ("$key" == "objectclass") {
			continue;
		}
		if ("$key" == "count") {
			continue;
		}
		if ("$key" == "dn") {
			continue;
		}
		if (!is_array($val) && "$val" == "objectclass") {
			continue;
		}

		$lastkey[$level] = $key;

		if (is_array($val)) {
			$hide = 0;
			if (!is_numeric($key)) {
				print '<tr class="oddeven">';
				print '<td>';
				print $key;
				print '</td><td>';
				if (strtolower($key) == 'userpassword') {
					$hide = 1;
				}
			}
			show_ldap_content($val, $level + 1, $count, $var, $hide, $val["count"]);
		} elseif ($subcount) {
			$subcount--;
			$newstring = dol_htmlentitiesbr($val);
			if ($hide) {
				print preg_replace('/./i', '*', $newstring);
			} else {
				print $newstring;
			}
			print '<br>';
		}
		if (!is_array($val) && "$val" != $lastkey[$level] && !$subcount) {
			print '</td></tr>';
		}
	}
	return 1;
}

/**
 * Read the state of an account in the LDAP directory of the authentication mode 'ldap', for a login that did not ask
 * the directory (a passkey). The directory is the one of the parameters $dolibarr_main_auth_ldap_* of conf.php, read
 * with its service account ($dolibarr_main_auth_ldap_admin_login), anonymously when none is set (the attributes of
 * state are then often hidden by the directory).
 *
 * Refused states: no entry (or several) for the login; Active Directory userAccountControl ACCOUNTDISABLE,
 * account locked (msDS-User-Account-Control-Computed UF_LOCKOUT, or lockoutTime when this one can't be read),
 * accountExpires over; OpenLDAP ppolicy pwdAccountLockedTime; 389 Directory Server nsAccountLock.
 *
 * @param	string	$login		Login of the user (attribute $dolibarr_main_auth_ldap_login_attribute)
 * @return	array{status:string,detail:string}	status is 'ok', 'missing', 'disabled', 'locked', 'expired' or 'error' (directory not reachable or not readable)
 */
function ldapGetAccountState($login)
{
	global $dolibarr_main_auth_ldap_host, $dolibarr_main_auth_ldap_port;
	global $dolibarr_main_auth_ldap_version, $dolibarr_main_auth_ldap_servertype;
	global $dolibarr_main_auth_ldap_login_attribute, $dolibarr_main_auth_ldap_dn;
	global $dolibarr_main_auth_ldap_admin_login, $dolibarr_main_auth_ldap_admin_pass;
	global $dolibarr_main_auth_ldap_filter;

	if (!function_exists('ldap_connect')) {
		return array('status' => 'error', 'detail' => 'LDAP functions are disabled on this PHP');
	}
	if ((string) $login === '') {
		return array('status' => 'missing', 'detail' => 'empty login');
	}
	if (empty($dolibarr_main_auth_ldap_host) || empty($dolibarr_main_auth_ldap_dn)) {
		return array('status' => 'error', 'detail' => 'no LDAP server or no users DN in conf.php');
	}

	return ldapReadAccountState(array(
		'host' => $dolibarr_main_auth_ldap_host,
		'port' => $dolibarr_main_auth_ldap_port,
		'version' => $dolibarr_main_auth_ldap_version,
		'servertype' => (empty($dolibarr_main_auth_ldap_servertype) ? 'openldap' : $dolibarr_main_auth_ldap_servertype),
		'login_attribute' => $dolibarr_main_auth_ldap_login_attribute,
		'dn' => $dolibarr_main_auth_ldap_dn,
		'filter' => (empty($dolibarr_main_auth_ldap_filter) ? '' : $dolibarr_main_auth_ldap_filter),
		'admin_login' => (empty($dolibarr_main_auth_ldap_admin_login) ? '' : $dolibarr_main_auth_ldap_admin_login),
		'admin_pass' => (empty($dolibarr_main_auth_ldap_admin_pass) ? '' : $dolibarr_main_auth_ldap_admin_pass),
	), $login);
}

/**
 * Connect to the directory and read the state of an account. See ldapGetAccountState().
 *
 * @param	array<string,mixed>	$params		LDAP parameters (host, port, version, servertype, login_attribute, dn, filter, admin_login, admin_pass)
 * @param	string				$login		Login
 * @return	array{status:string,detail:string}
 */
function ldapReadAccountState($params, $login)
{
	require_once DOL_DOCUMENT_ROOT.'/core/class/ldap.class.php';

	$ldap = new Ldap();
	$ldap->server = explode(',', (string) $params['host']);
	$ldap->serverPort = $params['port'];
	$ldap->ldapProtocolVersion = $params['version'];
	$ldap->serverType = $params['servertype'];
	$ldap->searchUser = (string) $params['admin_login'];
	$ldap->searchPassword = (string) $params['admin_pass'];

	try {
		$result = $ldap->connectBind();
	} catch (Throwable $e) {
		// connectBind() can fail with a fatal error after a refused StartTLS
		$ldap->error = $e->getMessage();
		$result = -1;
	}
	if ($result <= 0) {
		return array('status' => 'error', 'detail' => 'connection failed: '.$ldap->error);
	}
	if ($ldap->searchUser !== '' && $result != 2) {
		// connectBind() falls back to an anonymous bind when the service account is refused: what it reads is not reliable
		$ldap->unbind();
		return array('status' => 'error', 'detail' => 'the service account was refused by the directory');
	}

	$escapedlogin = ldap_escape((string) $login, '', LDAP_ESCAPE_FILTER);
	if (!empty($params['filter'])) {
		$filter = str_replace('%1%', $escapedlogin, (string) $params['filter']);
	} else {
		$filter = '('.$params['login_attribute'].'='.$escapedlogin.')';
	}
	// Operational attributes (pwdAccountLockedTime, nsAccountLock) are only returned when asked by their name
	$attributes = array('dn', 'useraccountcontrol', 'lockouttime', 'accountexpires', 'pwdaccountlockedtime', 'nsaccountlock');

	$search = @ldap_search($ldap->connection, (string) $params['dn'], $filter, $attributes);
	if ($search === false) {
		$detail = 'search failed: '.ldap_errno($ldap->connection).' '.ldap_error($ldap->connection);
		$ldap->unbind();
		return array('status' => 'error', 'detail' => $detail);
	}
	$entries = ldap_get_entries($ldap->connection, $search);
	if (!is_array($entries) || $entries['count'] == 0) {
		$ldap->unbind();
		return array('status' => 'missing', 'detail' => 'no entry for this login');
	}
	if ($entries['count'] > 1) {
		$ldap->unbind();
		return array('status' => 'missing', 'detail' => 'several entries for this login');
	}
	$entry = $entries[0];

	// Active Directory: the computed attribute tells if the lockout is still in force, it is only returned by a read of the entry itself
	$computed = null;
	if (isset($entry['useraccountcontrol'][0])) {
		$read = @ldap_read($ldap->connection, $entry['dn'], '(objectClass=*)', array('msds-user-account-control-computed'));
		if ($read !== false) {
			$readentries = ldap_get_entries($ldap->connection, $read);
			if (is_array($readentries) && $readentries['count'] > 0 && isset($readentries[0]['msds-user-account-control-computed'][0])) {
				$computed = (int) $readentries[0]['msds-user-account-control-computed'][0];
			}
		}
	}
	$ldap->unbind();

	return ldapEvaluateAccountEntry($entry, $computed);
}

/**
 * State of an account from the attributes of its entry, as returned by ldap_get_entries() (lower case names).
 *
 * @param	array<string,mixed>	$entry		Entry
 * @param	int|null			$computed	Value of msDS-User-Account-Control-Computed (Active Directory), null if unknown
 * @return	array{status:string,detail:string}
 */
function ldapEvaluateAccountEntry($entry, $computed = null)
{
	// Active Directory: ACCOUNTDISABLE
	if (isset($entry['useraccountcontrol'][0]) && ((int) $entry['useraccountcontrol'][0] & 0x0002)) {
		return array('status' => 'disabled', 'detail' => 'userAccountControl ACCOUNTDISABLE');
	}
	// Active Directory: UF_LOCKOUT, or a lockout time when the computed value can't be read
	if ($computed !== null) {
		if ($computed & 0x0010) {
			return array('status' => 'locked', 'detail' => 'msDS-User-Account-Control-Computed UF_LOCKOUT');
		}
	} elseif (isset($entry['lockouttime'][0]) && (int) $entry['lockouttime'][0] > 0) {
		return array('status' => 'locked', 'detail' => 'lockoutTime');
	}
	// Active Directory: accountExpires, in 100 ns intervals since 1601-01-01 (0 or 0x7FFFFFFFFFFFFFFF = never)
	if (isset($entry['accountexpires'][0])) {
		$expires = (string) $entry['accountexpires'][0];
		if ($expires !== '0' && $expires !== '9223372036854775807' && is_numeric($expires)) {
			$expiresunix = (int) floor(((float) $expires) / 10000000) - 11644473600;
			if ($expiresunix <= dol_now()) {
				return array('status' => 'expired', 'detail' => 'accountExpires');
			}
		}
	}
	// OpenLDAP password policy (ppolicy): account locked by too many failures or by an administrator
	if (!empty($entry['pwdaccountlockedtime'][0])) {
		return array('status' => 'locked', 'detail' => 'pwdAccountLockedTime');
	}
	// 389 Directory Server / Red Hat Directory Server / FreeIPA
	if (isset($entry['nsaccountlock'][0]) && dol_strtolower((string) $entry['nsaccountlock'][0]) === 'true') {
		return array('status' => 'disabled', 'detail' => 'nsAccountLock');
	}

	return array('status' => 'ok', 'detail' => '');
}
