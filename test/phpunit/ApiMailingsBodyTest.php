<?php
/* Copyright (C) 2026	Laurent Destailleur		<eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/ApiMailingsBodyTest.php
 *      \ingroup    test
 *      \brief      The REST API of mass emailings keeps the HTML of the body and removes the javascript.
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
// Restler unregisters existing loaders; keep PHPUnit's Composer loader available.
call_user_func(
	/** @return void */
	static function () {
		$autoloaders = spl_autoload_functions();
		try {
			require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';
			require_once DOL_DOCUMENT_ROOT.'/comm/mailing/class/api_mailings.class.php';
		} finally {
			foreach (array_reverse($autoloaders) as $autoloader) {
				if (!in_array($autoloader, spl_autoload_functions(), true)) {
					spl_autoload_register($autoloader, true, true);
				}
			}
		}
	}
);

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ApiMailingsBodyTest extends CommonClassTest
{
	/**
	 * Create then update a mass emailing with a HTML body.
	 *
	 * @return void
	 */
	public function testBodyKeepsHtml()
	{
		global $db, $user;

		$saveduser = DolibarrApiAccess::$user;
		$savedrights = $user->rights;
		$user->rights = clone $user->rights;
		$user->rights->mailing = (object) array('lire' => 1, 'creer' => 1);
		DolibarrApiAccess::$user = $user;

		try {
			$api = new Mailings();
			$id = $api->post(array('title' => 'API body', 'sujet' => 'Subject', 'email_from' => 'from@example.com', 'body' => '<p>Hello <b>you</b> "quoted"</p><script>alert(1)</script>'));
			$mailing = new Mailing($db);
			$this->assertGreaterThan(0, $mailing->fetch($id));
			$this->assertStringContainsString('<b>you</b> "quoted"', $mailing->body);
			$this->assertStringNotContainsString('<script', $mailing->body);

			$api = new Mailings();
			$api->put($id, array('body' => '<p onclick="alert(1)">New <i>body</i></p>'));
			$this->assertGreaterThan(0, $mailing->fetch($id));
			$this->assertStringContainsString('<i>body</i>', $mailing->body);
			$this->assertStringNotContainsString('onclick', $mailing->body);
		} finally {
			DolibarrApiAccess::$user = $saveduser;
			$user->rights = $savedrights;
		}
	}
}
