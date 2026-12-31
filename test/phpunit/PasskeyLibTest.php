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
 * or see https://www.gnu.org/
 */

/**
 *      \file       test/phpunit/PasskeyLibTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the passkey (WebAuthn) authentication mode
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/passkey.lib.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/ldap.lib.php';
require_once dirname(__FILE__).'/../../htdocs/user/class/user.class.php';
require_once dirname(__FILE__).'/../../htdocs/user/class/userpasskey.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class PasskeyLibTest extends CommonClassTest
{
	/**
	 * @var array<string,mixed>	Values of $conf->file and $conf->global modified by the tests
	 */
	private $savedconf = array();

	/**
	 * Save the setup modified by the tests
	 *
	 * @return  void
	 */
	protected function setUp(): void
	{
		global $conf;

		parent::setUp();

		$this->savedconf = array(
			'main_authentication' => $conf->file->main_authentication,
			'dol_main_url_root' => $conf->file->dol_main_url_root,
			'main_force_https' => $conf->file->main_force_https,
			'MAIN_AUTHENTICATION_PASSKEY_RPID' => getDolGlobalString('MAIN_AUTHENTICATION_PASSKEY_RPID'),
		);
	}

	/**
	 * Restore the setup modified by the tests
	 *
	 * @return  void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$conf->file->main_authentication = $this->savedconf['main_authentication'];
		$conf->file->dol_main_url_root = $this->savedconf['dol_main_url_root'];
		$conf->file->main_force_https = $this->savedconf['main_force_https'];
		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = $this->savedconf['MAIN_AUTHENTICATION_PASSKEY_RPID'];

		parent::tearDown();
	}

	/**
	 * testPasskeyGetOriginAndRpId
	 *
	 * @return  void
	 */
	public function testPasskeyGetOriginAndRpId()
	{
		global $conf;

		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = '';
		$conf->file->main_force_https = '';

		$conf->file->dol_main_url_root = 'https://ERP.example.com/dolibarr/htdocs';
		$this->assertEquals('https://erp.example.com', passkeyGetOrigin(), 'Origin must not contain the path and must be lower case');
		$this->assertEquals('erp.example.com', passkeyGetRpId());

		$conf->file->dol_main_url_root = 'http://localhost:8000 ';
		$this->assertEquals('http://localhost:8000', passkeyGetOrigin(), 'Origin must keep the port and ignore spaces');
		$this->assertEquals('localhost', passkeyGetRpId());

		$conf->file->dol_main_url_root = 'http://erp.example.com';
		$conf->file->main_force_https = '1';
		$this->assertEquals('https://erp.example.com', passkeyGetOrigin(), 'Origin must use https when https is forced');

		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = 'Example.com';
		$this->assertEquals('example.com', passkeyGetRpId(), 'RP ID must use the setup when defined');

		$conf->file->dol_main_url_root = 'auto';
		$this->assertEquals('', passkeyGetOrigin(), 'Origin must be empty when the URL root is not a full URL');
	}

	/**
	 * testPasskeyCheckClientOrigin
	 *
	 * @return  void
	 */
	public function testPasskeyCheckClientOrigin()
	{
		global $conf;

		$conf->file->main_force_https = '';
		$conf->file->dol_main_url_root = 'https://erp.example.com';

		$this->assertTrue(passkeyCheckClientOrigin('{"origin":"https://erp.example.com"}'));
		$this->assertFalse(passkeyCheckClientOrigin('{"origin":"https://evil.erp.example.com"}'), 'A subdomain must be refused');
		$this->assertFalse(passkeyCheckClientOrigin('{"origin":"https://evil-erp.example.com"}'), 'A similar domain must be refused');
		$this->assertFalse(passkeyCheckClientOrigin('{"origin":"http://erp.example.com"}'), 'Another scheme must be refused');
		$this->assertFalse(passkeyCheckClientOrigin('{"origin":["https://erp.example.com"]}'), 'A non string origin must be refused');
		$this->assertFalse(passkeyCheckClientOrigin('not a json'));
	}

	/**
	 * testPasskeyCheckSetup
	 *
	 * @return  void
	 */
	public function testPasskeyCheckSetup()
	{
		global $conf, $langs;

		$langs->load("users");
		$conf->file->main_force_https = '';
		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = '';

		// Without PHP 8.0+ and openssl, the setup check stops on the PHP requirements, so URL checks can't be tested
		if (!passkeyIsAvailable()) {
			$this->assertEquals($langs->trans("PasskeyErrorPHPRequirements", '8.0', 'openssl'), passkeyCheckSetup());
			$this->markTestSkipped('The WebAuthn library needs PHP 8.0 or higher with openssl');
		}

		$conf->file->dol_main_url_root = 'https://erp.example.com';
		$this->assertEquals('', passkeyCheckSetup());

		$conf->file->dol_main_url_root = 'http://localhost:8080';
		$this->assertEquals('', passkeyCheckSetup(), 'http://localhost must be accepted for tests');

		$conf->file->dol_main_url_root = 'http://erp.example.com';
		$this->assertEquals($langs->trans("PasskeyErrorHttpsRequired"), passkeyCheckSetup());

		$conf->file->dol_main_url_root = 'https://192.168.88.218:8043';
		$this->assertEquals($langs->trans("PasskeyErrorIpAddress", '192.168.88.218'), passkeyCheckSetup(), 'An IPv4 address must be refused');

		$conf->file->dol_main_url_root = 'https://[2001:db8::1]';
		$this->assertEquals($langs->trans("PasskeyErrorIpAddress", '[2001:db8::1]'), passkeyCheckSetup(), 'An IPv6 address must be refused');

		$conf->file->dol_main_url_root = 'https://erp.example.com';
		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = 'example.com';
		$this->assertEquals('', passkeyCheckSetup(), 'A parent domain must be accepted');

		$conf->global->MAIN_AUTHENTICATION_PASSKEY_RPID = 'other.com';
		$this->assertEquals($langs->trans("PasskeyErrorBadRpId", 'other.com', 'erp.example.com'), passkeyCheckSetup());
	}

	/**
	 * testPasskeyBase64UrlDecode
	 *
	 * @return  void
	 */
	public function testPasskeyBase64UrlDecode()
	{
		$this->assertEquals("\xfb\xff\xbf", passkeyBase64UrlDecode('-_-_'));
		$this->assertEquals('abc', passkeyBase64UrlDecode('YWJj'));
		$this->assertEquals('', passkeyBase64UrlDecode(''));
		$this->assertEquals('', passkeyBase64UrlDecode('YW+j'), 'Standard base64 characters must be refused');
		$this->assertEquals('', passkeyBase64UrlDecode('YW J'));
	}

	/**
	 * testPasskeyUserHasPasskey
	 *
	 * @return  void
	 */
	public function testPasskeyUserHasPasskey()
	{
		global $conf, $db;

		$conf->file->main_authentication = 'dolibarr';
		$this->assertFalse(passkeyUserHasPasskey($db, 1), 'Never true when the mode passkey is not enabled');

		if (!passkeyIsAvailable()) {
			$this->markTestSkipped('The WebAuthn library needs PHP 8.0 or higher with openssl');
		}

		$conf->file->main_authentication = 'dolibarr,passkey';
		$this->assertFalse(passkeyUserHasPasskey($db, 0), 'False without user');
		$this->assertFalse(passkeyUserHasPasskey($db, 999999999), 'False for a user without passkey');
	}

	/**
	 * testLdapEvaluateAccountEntry
	 *
	 * @return  void
	 */
	public function testLdapEvaluateAccountEntry()
	{
		$this->assertEquals('ok', ldapEvaluateAccountEntry(array('dn' => 'uid=a'))['status'], 'An entry without attribute of state is valid');
		$this->assertEquals('ok', ldapEvaluateAccountEntry(array('useraccountcontrol' => array('512')))['status'], 'Active Directory normal account');
		$this->assertEquals('disabled', ldapEvaluateAccountEntry(array('useraccountcontrol' => array('514')))['status'], 'Active Directory ACCOUNTDISABLE');
		$this->assertEquals('locked', ldapEvaluateAccountEntry(array('lockouttime' => array('133500000000000000')))['status'], 'Active Directory lockoutTime without the computed value');
		$this->assertEquals('ok', ldapEvaluateAccountEntry(array('lockouttime' => array('133500000000000000')), 0)['status'], 'Active Directory lockout over, from the computed value');
		$this->assertEquals('locked', ldapEvaluateAccountEntry(array('lockouttime' => array('0')), 16)['status'], 'Active Directory UF_LOCKOUT');
		$this->assertEquals('ok', ldapEvaluateAccountEntry(array('accountexpires' => array('9223372036854775807')))['status'], 'Active Directory account that never expires');
		$this->assertEquals('expired', ldapEvaluateAccountEntry(array('accountexpires' => array('130000000000000000')))['status'], 'Active Directory account expired in 2012');
		$this->assertEquals('locked', ldapEvaluateAccountEntry(array('pwdaccountlockedtime' => array('000001010000Z')))['status'], 'OpenLDAP ppolicy lock');
		$this->assertEquals('disabled', ldapEvaluateAccountEntry(array('nsaccountlock' => array('TRUE')))['status'], '389 Directory Server lock');
		$this->assertEquals('ok', ldapEvaluateAccountEntry(array('nsaccountlock' => array('false')))['status'], '389 Directory Server unlocked');
	}

	/**
	 * testPasskeyGetLoginEntity
	 *
	 * @return  void
	 */
	public function testPasskeyGetLoginEntity()
	{
		global $conf;

		$savedentity = $conf->entity;
		$conf->entity = 1;

		$owner = new User($this->savdb);
		$owner->entity = 3;

		$this->assertEquals(2, passkeyGetLoginEntity($this->savdb, $owner, 2), 'The entity chosen on the login page is used');
		if (!isModEnabled('multicompany')) {
			$this->assertEquals(1, passkeyGetLoginEntity($this->savdb, $owner, 0), 'Without multicompany, the current entity is used');
		} elseif (!getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
			$this->assertEquals(3, passkeyGetLoginEntity($this->savdb, $owner, 0), 'Without entity chosen, the entity of the owner is used');
		} else {
			$this->assertEquals(1, passkeyGetLoginEntity($this->savdb, $owner, 0), 'In transverse mode, without group found, the current entity is used');
		}

		$conf->entity = $savedentity;
	}

	/**
	 * testUserPasskeyUpdateAfterLogin
	 *
	 * @return  void
	 */
	public function testUserPasskeyUpdateAfterLogin()
	{
		global $user;

		$passkey = new UserPasskey($this->savdb);
		$passkey->fk_user = $user->id;
		$passkey->label = 'PHPUnit';
		$passkey->credential_id = bin2hex(random_bytes(16));
		$passkey->user_handle = bin2hex(random_bytes(32));
		$passkey->public_key = 'PHPUnit';
		$passkey->sign_count = 5;
		$this->assertGreaterThan(0, $passkey->create($user));

		$this->assertEquals(1, $passkey->updateAfterLogin(6, 0), 'A greater counter must be accepted');
		$this->assertEquals(0, $passkey->updateAfterLogin(6, 0), 'The same counter used twice (cloned authenticator) must be refused');
		$this->assertEquals(0, $passkey->updateAfterLogin(3, 0), 'A lower counter must be refused');
		$this->assertEquals(1, $passkey->updateAfterLogin(0, 1), 'A synced passkey returns a counter 0');

		$check = new UserPasskey($this->savdb);
		$this->assertEquals(1, $check->fetch($passkey->id));
		$this->assertEquals(6, $check->sign_count, 'The counter must keep the highest value accepted');
		$this->assertEquals(1, $check->backup_state);

		$this->assertEquals(1, $passkey->delete($user));
	}
}
