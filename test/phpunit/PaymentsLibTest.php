<?php
/* Copyright (C) 2027		Laurent Destailleur		<eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/PaymentsLibTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for htdocs/core/lib/payments.lib.php
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/payments.lib.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class PaymentsLibTest extends CommonClassTest
{
	/**
	 * testOnlinePaymentIsRecorded
	 *
	 * @return	void
	 */
	public function testOnlinePaymentIsRecorded()
	{
		global $db;
		$db = $this->savdb;

		$id = 'pi_Unit'.dol_print_date(dol_now(), '%Y%m%d%H%M%S').mt_rand(1000, 9999);

		$this->assertSame(0, onlinePaymentIsRecorded(''));
		$this->assertSame(0, onlinePaymentIsRecorded($id.'A'));

		$sqls = array(
			"INSERT INTO ".MAIN_DB_PREFIX."paiement (entity, fk_paiement, ext_payment_id) VALUES (1, 1, '".$db->escape($id)."A')",
			"INSERT INTO ".MAIN_DB_PREFIX."paiement (entity, fk_paiement, ext_payment_id) VALUES (1, 1, '".$db->escape($id)."B:cus_1@pk_test_1')",
			"INSERT INTO ".MAIN_DB_PREFIX."payment_donation (fk_typepayment, fk_bank, ext_payment_id) VALUES (1, 0, '".$db->escape($id)."C:cus_1@pk_test_1')",
			"INSERT INTO ".MAIN_DB_PREFIX."subscription (note) VALUES ('Transaction ID: ".$db->escape($id)."D')"
		);
		foreach ($sqls as $sql) {
			$this->assertNotFalse($db->query($sql), $db->lasterror());
		}

		foreach (array('A', 'B', 'C', 'D') as $suffix) {
			$this->assertSame(1, onlinePaymentIsRecorded($id.$suffix), 'Case '.$suffix);
		}
		// Another id, or only the beginning of an id of customer payment, must not match
		$this->assertSame(0, onlinePaymentIsRecorded($id.'E'));
		$this->assertSame(0, onlinePaymentIsRecorded($id.'B:cus'));
	}
}
