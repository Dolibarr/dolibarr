<?php
/* Copyright (C) 2012-2023 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023      Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/NumberingModulesTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/admin.lib.php';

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
class NumberingModulesTest extends CommonClassTest
{
	/**
	 * testFactureMercure
	 *
	 * @return int
	 */
	public function testFactureMercure()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';
		require_once dirname(__FILE__).'/../../htdocs/core/modules/facture/mod_facture_mercure.php';

		// First we try with a simple mask, with no reset
		// and we test counter is still increase second year.
		$conf->global->FACTURE_ADDON = 'mercure';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}-{0000}';
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}-{0000}';
		$conf->global->FACTURE_MERCURE_MASK_DEPOSIT = '{yyyy}-{0000}';
		$conf->global->FACTURE_MERCURE_MASK_REPLACEMENT = '{yyyy}-{0000}';
		$conf->global->FAC_FORCE_DATE_VALIDATION = 0;		// We disable option "Force date on validation", so we can make test on old dates
		$conf->global->INVOICE_CHECK_POSTERIOR_DATE = 0;	// We disable option "Check date on validation", so we can make test on old dates
		$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1915);	// we use year 1915 to be sure to not have existing invoice for this year (useful only if numbering is {0000@1}
		$numbering = new mod_facture_mercure();
		$newref = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." newref=".$newref."\n";
		$this->assertEquals('1915-0001', $newref, 'Test for {yyyy}-{0000}, 1st invoice');				// counter must start to 1
		$result = $localobject->create($user, 1);
		print __METHOD__." result2=".$result."\n";
		$result3 = $localobject->validate($user, $newref);		// create invoice by forcing ref
		print __METHOD__." result3=".$result."\n";
		$this->assertEquals(1, $result3, 'Test that the validation of an invoice with the forced ref '.$newref.' is ok: '.$localobject->error);	// counter must start to 1

		if (defined("CERTIF_LNE") && constant("CERTIF_LNE")) {
			// If we are a not qualified certified version, we can add this use case test.

			// Force enable of BlockedLog (required to allow this use case)
			activateModule('modBlockedLog', 1, 1);

			$result = $localobject->is_erasable();
			print __METHOD__." is_erasable=".$result."\n";
			$this->assertEquals(-7, $result, 'Test for is_erasable, once module blockedlog is on, 1st invoice without other invoice');			    // Can be deleted
		}

		// Disable module BlockedLog (not possible from application, but required to allow the test with sample data))
		unActivateModule('modBlockedLog', 1, 'forcedisable');

		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'Test for is_erasable, once module blockedlog is off, 1st invoice without other invoice');	    // Can be deleted

		// We emulate print on invoice 3 times
		$localobject->pos_print_counter = 3;
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(-6, $result, 'Test for is_erasable, 1st invoice already printed');			// Can be deleted

		$this->assertGreaterThanOrEqual(1, $localobject->isEditable(), 'Test for isEditable, 1st invoice already printed');

		$conf->global->INVOICE_CANT_BE_EDITED_OR_REMOVED_IF_PRINTED_OR_DOWNLOADED = 1;
		$this->assertEquals(-6, $localobject->is_erasable(), 'Test for is_erasable, 1st invoice already printed, with option INVOICE_CANT_BE_EDITED_OR_REMOVED_IF_PRINTED_OR_DOWNLOADED');
		$this->assertEquals(-6, $localobject->isEditable(), 'Test for isEditable, 1st invoice already printed, with option INVOICE_CANT_BE_EDITED_OR_REMOVED_IF_PRINTED_OR_DOWNLOADED');
		$conf->global->INVOICE_CANT_BE_EDITED_OR_REMOVED_IF_PRINTED_OR_DOWNLOADED = 0;

		$localobject->email_sent_counter = 1;
		$conf->global->INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL = 1;
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'Test for is_erasable, 1st invoice already printed and sent, with option INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL');
		$result = $localobject->isEditable();
		print __METHOD__." isEditable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'Test for isEditable, 1st invoice already printed and sent, with option INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL');
		$conf->global->INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL = 0;
		$this->assertEquals(-5, $localobject->is_erasable(), 'Test for is_erasable, 1st invoice already sent, without option INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL');
		$this->assertEquals(-5, $localobject->isEditable(), 'Test for isEditable, 1st invoice already sent, without option INVOICE_CAN_BE_EDITED_OR_REMOVED_EVEN_IF_SENT_BY_EMAIL');
		$localobject->email_sent_counter = 0;

		$localobject2 = new Facture($db);
		$localobject2->initAsSpecimen();
		$localobject2->fetch_thirdparty();

		$localobject2->date = dol_mktime(12, 0, 0, 1, 1, 1916);	// we use following year for second invoice (there is no reset into mask)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject2, 'last');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('1915-0001', $result, "Test to get last value with param 'last'");
		$result = $numbering->getNextValue($mysoc, $localobject2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('1916-0002', $result);				// counter must be now 2 (not reset)
		$result2 = $localobject2->create($user, 1);
		print __METHOD__." result2=".$result."\n";
		$result3 = $localobject2->validate($user, $result);		// create invoice by forcing ref
		print __METHOD__." result3=".$result."\n";
		$this->assertEquals(1, $result3, 'Test validation of invoice with forced ref is ok');	// counter must start to 1
		$result = $localobject2->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Can be deleted
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertLessThanOrEqual(0, $result, 'Test for {yyyy}-{0000} that is_erasable is 0 for 1st invoice');						// 1 can no more be deleted (2 is more recent)

		// Now we try with a reset
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}-{0000@1}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}-{0000@1}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1910);	// we use year 1910 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('1910-0001', $result, 'Test for {yyyy}-{0000@1} 1st invoice');				// counter must start to 1

		$localobject2 = new Facture($db);
		$localobject2->initAsSpecimen();
		$localobject2->fetch_thirdparty();

		$localobject2->date = dol_mktime(12, 0, 0, 1, 1, 1910);	// we use same year for second invoice (and there is a reset required)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('1910-0002', $result, 'Test for {yyyy}-{0000@1} 2nd invoice, same day');	// counter must be now 2

		$localobject3 = new Facture($db);
		$localobject3->initAsSpecimen();
		$localobject3->fetch_thirdparty();

		$localobject3->date = dol_mktime(12, 0, 0, 1, 1, 1911);	// we use next year for third invoice (and there is a reset required)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject3);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('1911-0001', $result, 'Test for {yyyy}-{0000@1} 3rd invoice, same day');	// counter must be now 1

		// Same but we add month after year
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@1}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@1}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1920);	// we use year 1920 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('192001-0001', $result, 'Test for {yyyy}{mm}-{0000@1} 1st invoice');			// counter must start to 1
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Can be deleted

		$localobject2 = new Facture($db);
		$localobject2->initAsSpecimen();
		$localobject2->fetch_thirdparty();

		$localobject2->date = dol_mktime(12, 0, 0, 1, 1, 1921);	// we use following year for second invoice (and there is a reset required)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject2);
		$result2 = $localobject2->create($user, 1);
		$result3 = $localobject2->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('192101-0001', $result);			// counter must be reset to 1
		$result = $localobject2->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Can be deleted
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Case 1 can be deleted (because there was a reset for case 2)

		// Same but we add month before year and use a year on 2 digits
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '[mm}{yy}-{0000@1}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{mm}{yy}-{0000@1}';
		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();
		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1925);	// we use year 1925 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('0125-0001', $result, 'Test for {mm}{yy}-{0000@1} 1st invoice');				// counter must start to 1
		$result = $localobject->is_erasable();					// This call get getNextNumRef with param 'last'
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Can be deleted

		$localobject2 = new Facture($db);
		$localobject2->initAsSpecimen();
		$localobject2->fetch_thirdparty();
		$localobject2->date = dol_mktime(12, 0, 0, 1, 1, 1925);	// we use same year 1925 for second invoice (and there is a reset required)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject2);
		$result2 = $localobject2->create($user, 1);
		$result3 = $localobject2->validate($user, $result);

		print __METHOD__." result=".$result."\n";
		$this->assertEquals('0125-0002', $result, 'Test for {mm}{yy}-{0000@1} 2nd invoice');			// counter must be now 2
		$result = $localobject2->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);						// Can be deleted
		$result = $localobject->is_erasable();
		print __METHOD__." is_erasable=".$result."\n";
		$this->assertLessThanOrEqual(0, $result, 'Test that invoice '.$localobject->ref.' is not erasable failed');						// Invoice 1 can not be deleted (because there is an invoice 2)

		$localobject3 = new Facture($db);
		$localobject3->initAsSpecimen();
		$localobject3->fetch_thirdparty();
		$localobject3->date = dol_mktime(12, 0, 0, 1, 1, 1926);	// we use following year for third invoice (and there is a reset required)
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject3);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('0126-0001', $result, 'Test for {mm}{yy}-{0000@1} 3rd invoice');			// counter must be now 1

		// Try an offset when an invoice already exists
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000+9990}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000+9990}';
		$result = $numbering->getNextValue($mysoc, $localobject2);

		// Now we try with a different fiscal month (forced by mask)
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@6}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@6}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1930);	// we use year 1930 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject, 'last');
		print __METHOD__." result for last=".$result."\n";
		$this->assertEquals('', $result);						// no existing ref into reset range
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('193001-0001', $result);			// counter must start to 1
		$result = $numbering->getNextValue($mysoc, $localobject, 'last');
		print __METHOD__." result for last=".$result."\n";
		$this->assertEquals('193001-0001', $result);			// last ref into reset range should be same than last created

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1930);	// we use same year but fiscal month after
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject, 'last');
		print __METHOD__." result for last=".$result."\n";
		$this->assertEquals('', $result);						// last ref into reset range should be ''
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('193012-0001', $result);	// counter must be reset to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1931);	// we use same fiscal year but different year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('193101-0002', $result);	// counter must be 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1931);	// we use different fiscal year but same year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('193112-0001', $result);	// counter must be reset to 1


		// Now we try with a different fiscal month (defined by SOCIETE_FISCAL_MONTH_START)
		$conf->global->SOCIETE_FISCAL_MONTH_START = 6;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@0}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@0}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1940);	// we use year 1940 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('194001-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1940);	// we use same year but fiscal month after
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('194012-0001', $result);	// counter must be reset to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1941);	// we use same fiscal year but different year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('194101-0002', $result);	// counter must be 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1941);	// we use different discal year but same year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('194112-0001', $result);	// counter must be reset to 1


		// Now we try with a different fiscal month (defined by SOCIETE_FISCAL_MONTH_START) and we always want year of element
		$conf->global->SOCIETE_FISCAL_MONTH_START = 6;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@=}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@=}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1950);	// we use year 1950 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('195001-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1950);	// we use same year but fiscal month after
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('195012-0001', $result);	// counter must be reset to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1951);	// we use same fiscal year but different year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('195101-0002', $result);	// counter must be 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1951);	// we use different discal year but same year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('195112-0001', $result);	// counter must be reset to 1


		// Now we try with a different fiscal month (defined by SOCIETE_FISCAL_MONTH_START) and we always want start year
		$conf->global->SOCIETE_FISCAL_MONTH_START = 6;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@-}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@-}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1960);	// we use year 1960 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('195901-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1960);	// we use same year but fiscal month after
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('196012-0001', $result);	// counter must be reset to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1961);	// we use same fiscal year but different year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('196001-0002', $result);	// counter must be 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1961);	// we use different discal year but same year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('196112-0001', $result);	// counter must be reset to 1


		// Now we try with a different fiscal month (defined by SOCIETE_FISCAL_MONTH_START) and we always want end year
		$conf->global->SOCIETE_FISCAL_MONTH_START = 6;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@+}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@+}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1970);	// we use year 1970 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('197001-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1970);	// we use same year but fiscal month after
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('197112-0001', $result);	// counter must be reset to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1971);	// we use same fiscal year but different year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('197101-0002', $result);	// counter must be 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 12, 1, 1971);	// we use different fiscal year but same year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('197212-0001', $result);	// counter must be reset to 1

		// Now we try with a reset every month (@99)
		$conf->global->SOCIETE_FISCAL_MONTH_START = 6;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{yyyy}{mm}-{0000@99}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{yyyy}{mm}-{0000@99}';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1980);	// we use year 1980 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('198001-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1980);	// we use year 1980 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('198001-0002', $result);	// counter must start to 2

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 2, 1, 1980);	// we use year 1980 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('198002-0001', $result);	// counter must start to 1

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1981);	// we use year 1981 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($mysoc, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('198101-0001', $result);	// counter must start to 1

		// Test with {t} tag
		$conf->global->SOCIETE_FISCAL_MONTH_START = 1;
		$conf->global->FACTURE_MERCURE_MASK_CREDIT = '{t}{yyyy}{mm}-{0000}';
		$conf->global->FACTURE_MERCURE_MASK_INVOICE = '{t}{yyyy}{mm}-{0000}';

		$tmpthirdparty = new Societe($db);
		$tmpthirdparty->initAsSpecimen();
		$tmpthirdparty->typent_code = 'TE_ABC';

		$localobject = new Facture($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date = dol_mktime(12, 0, 0, 1, 1, 1982);	// we use year 1982 to be sure to not have existing invoice for this year
		$numbering = new mod_facture_mercure();
		$result = $numbering->getNextValue($tmpthirdparty, $localobject);
		$result2 = $localobject->create($user, 1);
		$result3 = $localobject->validate($user, $result);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('A198201-0001', $result);	// counter must start to 1


		return $result;
	}


	/**
	 * testShipmentSafor
	 *
	 * @return int
	 */
	public function testShipmentSafor()
	{
		global $conf,$user,$langs,$db,$mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/expedition/class/expedition.class.php';
		require_once dirname(__FILE__).'/../../htdocs/core/modules/expedition/mod_expedition_safor.php';

		$localobject = new Expedition($db);
		$localobject->initAsSpecimen();
		$localobject->fetch_thirdparty();

		$localobject->date_creation = dol_mktime(12, 0, 0, 1, 1, 1980);	// we use year 1980 to be sure to not have existing invoice for this year (useful only if numbering is {0000@1}
		$numbering = new mod_expedition_safor();
		$result = $numbering->getNextValue($mysoc, $localobject);

		print __METHOD__." result=".$result."\n";
		$this->assertEquals('SH8001-0003', $result);	// SH8001-0003 is valid with dataset demo
	}

	/**
	 * testContractNumberingSharing
	 *
	 * @return void
	 */
	public function testContractNumberingSharing()
	{
		global $conf, $user, $langs, $db, $mc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
		require_once dirname(__FILE__).'/../../htdocs/contrat/class/contrat.class.php';
		require_once dirname(__FILE__).'/../../htdocs/core/modules/contract/mod_contract_serpis.php';
		require_once dirname(__FILE__).'/../../htdocs/core/modules/contract/mod_contract_magre.php';

		$thirdparty = new Societe($db);
		$thirdparty->initAsSpecimen();
		$socid = $thirdparty->create($user);
		$this->assertGreaterThan(0, $socid, (string) $thirdparty->error.implode(",", $thirdparty->errors));

		$otherentity = (int) $conf->entity + 1;
		$refs = array(
			array('CT9901-8000', (int) $conf->entity), array('CT9901-9000', $otherentity),
			array('ZZT008000', (int) $conf->entity), array('ZZT009000', $otherentity),
		);
		foreach ($refs as $ref) {
			$sql = "INSERT INTO ".$db->prefix()."contrat (ref, entity, fk_soc, fk_user_author, datec)";
			$sql .= " VALUES ('".$db->escape($ref[0])."', ".((int) $ref[1]).", ".((int) $socid).", ".((int) $user->id).", '".$db->idate(dol_now())."')";
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		}

		$contract = new Contrat($db);
		$contract->initAsSpecimen();
		$contract->entity = $conf->entity;
		$contract->date_contrat = dol_mktime(12, 0, 0, 1, 1, 2099);

		$savmask = getDolGlobalString('CONTRACT_MAGRE_MASK');
		$conf->global->CONTRACT_MAGRE_MASK = 'ZZT{000000}';
		$savmc = $mc;
		try {
			// Without multicompany, each entity keeps its own counter
			$mc = null;
			$serpis = new mod_contract_serpis();
			$magre = new mod_contract_magre();
			$this->assertEquals('CT9901-8001', $serpis->getNextValue($thirdparty, $contract));
			$this->assertEquals('ZZT008001', $magre->getNextValue($thirdparty, $contract));

			// The numbering must use the entities sharing the 'contractnumber' key
			$mc = new class ($conf->entity, $otherentity) {
				/** @var string */
				private $sharednumbering;
				/** @var int */
				private $entity;
				/** @var ?CommonObject */
				public $lastobject;

				/**
				 * @param int $entity		Current entity
				 * @param int $otherentity	Entity sharing the contract numbering
				 */
				public function __construct($entity, $otherentity)
				{
					$this->entity = (int) $entity;
					$this->sharednumbering = ((int) $entity).','.((int) $otherentity);
				}

				/**
				 * @param string $element		Element
				 * @param int $shared			Shared
				 * @param ?CommonObject $currentobject	Object
				 * @return string|int
				 */
				public function getEntity($element, $shared = 1, $currentobject = null)
				{
					if ($element != 'contractnumber') {
						return $this->entity;
					}
					$this->lastobject = $currentobject;
					return $this->sharednumbering;
				}
			};
			$this->assertEquals('CT9901-9001', $serpis->getNextValue($thirdparty, $contract));
			$this->assertSame($contract, $mc->lastobject);
			$mc->lastobject = null;
			$this->assertEquals('ZZT009001', $magre->getNextValue($thirdparty, $contract));
			$this->assertSame($contract, $mc->lastobject);
		} finally {
			$mc = $savmc;
			$conf->global->CONTRACT_MAGRE_MASK = $savmask;
		}
	}
}
