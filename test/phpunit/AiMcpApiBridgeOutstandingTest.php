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
 *                  MCP API bridge, whose 'outstanding' argument chooses the API method
 *                  and mode ('dispatch_by' with 'method' + 'set').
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
	 * Only one outstanding tool is exposed, with an 'outstanding' enum combining nature and mode.
	 * The 'mode' argument is set internally by dispatch_by and must not appear in the schema.
	 *
	 * @return void
	 */
	public function testOneOutstandingToolWithOutstandingParam()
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
		$outstanding = $found['inputSchema']['properties']['outstanding'];
		$this->assertSame(
			array('customer_invoices', 'supplier_invoices', 'customer_orders', 'supplier_orders', 'customer_proposals', 'supplier_proposals'),
			$outstanding['enum']
		);
		$this->assertSame('customer_invoices', $outstanding['default']);
		$this->assertArrayNotHasKey('mode', $found['inputSchema']['properties'], 'mode must be set internally by dispatch_by, not exposed');
		$this->assertArrayNotHasKey('nature', $found['inputSchema']['properties'], 'nature must not exist any more');
	}

	/**
	 * An unknown outstanding value is refused with the list of allowed values; a known one calls its API method.
	 *
	 * @return void
	 */
	public function testOutstandingDispatch()
	{
		global $db, $conf, $user;

		$bridge = new ToolApiBridge($db, $user, $conf);

		$result = $bridge->execute('api_thirdparties_outstanding', array('id' => 1, 'outstanding' => 'shipments'));
		$this->assertArrayHasKey('error', $result);
		$this->assertStringContainsString('customer_invoices, supplier_invoices, customer_orders, supplier_orders, customer_proposals, supplier_proposals', $result['error']);

		$socid = (int) $db->getRow("SELECT MIN(rowid) as rowid FROM ".MAIN_DB_PREFIX."societe")->rowid;
		if ($socid <= 0) {
			$this->markTestSkipped('No third party in database');
		}
		foreach (array('', 'customer_invoices', 'supplier_invoices', 'customer_orders', 'supplier_orders', 'customer_proposals', 'supplier_proposals') as $outstanding) {
			$args = array('id' => $socid);
			if ($outstanding !== '') {
				$args['outstanding'] = $outstanding;
			}
			$result = $bridge->execute('api_thirdparties_outstanding', $args);
			$this->assertIsArray($result);
			$this->assertArrayNotHasKey('error', $result, 'outstanding='.$outstanding.': '.json_encode($result));
		}
	}
}
