<?php
/* Copyright (C) 2026 Laurent Destailleur <eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/AiMcpApiBridgeOutstandingTest.php
 *      \ingroup    test
 *      \brief      PHPUnit tests for the single api_thirdparties_outstanding tool of the
 *                  MCP API bridge, whose 'nature' argument chooses the API method ('dispatch_by').
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/class/mcptool.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/tools/api_bridge.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class AiMcpApiBridgeOutstandingTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class AiMcpApiBridgeOutstandingTest extends CommonClassTest
{
	/**
	 * Only one outstanding tool is exposed, with a 'nature' enum defaulting to invoices.
	 *
	 * @return void
	 */
	public function testOneOutstandingToolWithNature()
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);
		$bridge->purgeDefsCache();
		$found = null;
		foreach ($bridge->getDefinitions() as $def) {
			$name = (string) ($def['name'] ?? '');
			$this->assertStringStartsNotWith('api_thirdparties_outstanding_', $name, 'The 3 old outstanding tools must not exist any more');
			if ($name === 'api_thirdparties_outstanding') {
				$found = $def;
			}
		}
		$this->assertNotNull($found, 'api_thirdparties_outstanding must be exposed');
		$nature = $found['inputSchema']['properties']['nature'];
		$this->assertSame(array('invoices', 'orders', 'proposals'), $nature['enum']);
		$this->assertSame('invoices', $nature['default']);
		$this->assertArrayHasKey('mode', $found['inputSchema']['properties']);
	}

	/**
	 * An unknown nature is refused with the list of allowed values; a known one calls its API method.
	 *
	 * @return void
	 */
	public function testNatureDispatch()
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);

		$result = $bridge->execute('api_thirdparties_outstanding', array('id' => 1, 'nature' => 'shipments'));
		$this->assertArrayHasKey('error', $result);
		$this->assertStringContainsString('invoices, orders, proposals', $result['error']);

		$socid = (int) $db->getRow("SELECT MIN(rowid) as rowid FROM ".MAIN_DB_PREFIX."societe")->rowid;
		if ($socid <= 0) {
			$this->markTestSkipped('No third party in database');
		}
		foreach (array('', 'invoices', 'orders', 'proposals') as $nature) {
			$args = array('id' => $socid);
			if ($nature !== '') {
				$args['nature'] = $nature;
			}
			$result = $bridge->execute('api_thirdparties_outstanding', $args);
			$this->assertIsArray($result);
			$this->assertArrayNotHasKey('error', $result, 'nature='.$nature.': '.json_encode($result));
		}
	}
}
