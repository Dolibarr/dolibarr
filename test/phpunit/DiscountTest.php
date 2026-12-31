<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Vincent de Grandpré		<vincent@de-grandpre.quebec>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 *      \file       test/phpunit/DiscountTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/discount.class.php';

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
 * @phan-file-suppress PhanUndeclaredClass
 * @phan-file-suppress PhanUndeclaredExtendedClass
 * @phan-file-suppress PhanUndeclaredMethod
 * @phan-file-suppress PhanUndeclaredProperty
 */
class DiscountTest extends CommonClassTest
{
	/**
	 * testDiscountCreate
	 *
	 * @return	int
	 */
	public function testDiscountCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = "CommandeTest Unittest";
		$socid = $soc->create($user);

		// @phan-suppress-next-line PhanUndeclaredMethod
		$this->assertLessThan($socid, 0, $soc->errorsToString());

		$localobject = new DiscountAbsolute($db);
		$localobject->initAsSpecimen();
		$localobject->socid = $socid;
		$result = $localobject->create($user);

		// @phan-suppress-next-line PhanUndeclaredMethod
		$this->assertLessThan($result, 0);
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testDiscountFetch
	 *
	 * @param	int	$id		Id of discount
	 * @return	int
	 *
	 * @depends	testDiscountCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testDiscountFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new DiscountAbsolute($db);
		$result = $localobject->fetch($id);

		// @phan-suppress-next-line PhanUndeclaredMethod
		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$id." result=".$result."\n";
		return $id;
	}

	/**
	 * testDiscountDelete
	 *
	 * @param	int		$id		Id of discount
	 * @return	int
	 *
	 * @depends	testDiscountFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testDiscountDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new DiscountAbsolute($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		// @phan-suppress-next-line PhanUndeclaredMethod
		$this->assertLessThan($result, 0);
		return $result;
	}

	/**
	 * Provide test data for AbsoluteDiscount splitting
	 *
	 * @return array<mixed> values and expectations data
	 */
	public function providerSplitRemiseData()
	{
		// A fixed discount with a taxed total
		// array(total_amount, splitamount_1, tva_tx, localtax1_tx, localtax1_type, localtax2_tx, localtax2_type, ex_ht_amount1, ex_total_amount1, ex_ht_amount2, ex_total_amount2),
		return array(
			array(1468.15, 1000, 5, 9.975, 1, 0, 0,      869.75, 1000, 407.17, 468.15)		// Split 1468.15 ttc into 1000 + remain 468.15
		);
	}

	/**
	 * testDiscountScenarioConfirmSplit
	 *
	 * test the scenario of action 'confirm_split' in remx.php, also support 'confirm_split_more'
	 *
	 * @return	int
	 * @depends	testDiscountDelete
	 */
	public function testDiscountSplitScenarioConfirmSplit()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		foreach ($this->providerSplitRemiseData() as $case) {
			$total_amount = $case[0];
			$splitamount_1 = $case[1];
			$tva_tx = $case[2];
			$localtax1_tx = $case[3];
			$localtax1_type = $case[4];
			$localtax2_tx = $case[5];
			$localtax2_type = $case[6];
			$ex_ht_amount1 = $case[7];
			$ex_total_amount1 = $case[8];
			$ex_ht_amount2 = $case[9];
			$ex_total_amount2 = $case[10];

			/**
			 * Create a DiscountAbsolute object from spec, split it and
			 * test results with expected.
			 */

			$localobject = new DiscountAbsolute($db);
			$localobject->tva_tx = $tva_tx;
			$localobject->localtax1_tx = $localtax1_tx;
			$localobject->localtax1_type = $localtax1_type;
			$localobject->localtax2_tx = $localtax2_tx;
			$localobject->localtax2_type = $localtax2_type;
			$newDiscounts = $localobject->splitAmount($splitamount_1, $total_amount - $splitamount_1);
			$newdiscount1 = $newDiscounts[0];
			$newdiscount2 = $newDiscounts[1];
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_ht_amount1, $newdiscount1->amount_ht);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_amount1, $newdiscount1->amount_ttc);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_ht_amount2, $newdiscount2->amount_ht);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_amount2, $newdiscount2->amount_ttc);
			$result = 1;

			print __METHOD__." total_amount=".$total_amount." splitamount_1=".$splitamount_1." tva_tx=".$tva_tx." localtax1_tx=".$localtax1_tx." localtax1_type=".$localtax1_type." localtax2_tx=".$localtax2_tx." localtax2_type=".$localtax2_type." result=".$result."\n";
			print __METHOD__." discount2: amount_ht=".$newdiscount2->amount_ht." vat=".$newdiscount2->total_tva." localtax1=".$newdiscount2->total_localtax1." localtax2=".$newdiscount2->total_localtax2." ttx=".$newdiscount2->total_ttc."\n";
		}

		return $result;
	}

	/**
	 * testDiscountSplitKeepsMulticurrencyAmounts
	 *
	 * Split a stored discount as remx.php does (fetch, splitAmount, create) and check the amounts in currency of the two parts.
	 *
	 * @return	void
	 */
	public function testDiscountSplitKeepsMulticurrencyAmounts()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = "DiscountTest Split Multicurrency";
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		// array(amount_ht, amount_tva, amount_ttc, tva_tx, multicurrency_code, multicurrency_tx, multicurrency_amount_ht, multicurrency_amount_tva, multicurrency_amount_ttc, split_ttc_1, split_ttc_2,
		//       expected multicurrency ht 1, tva 1, ttc 1, expected multicurrency ht 2, tva 2, ttc 2)
		$cases = array(
			// 120.00 split into 45.50 + 74.50, credit of 132.00 USD at rate 1.1
			array(100, 20, 120, 20, 'USD', 1.1, 110, 22, 132, 45.5, 74.5, 41.71, 8.34, 50.05, 68.29, 13.66, 81.95),
			// 100.00 split in two halves, credit of 100.25 USD: the half is 50.125, so the second part must take the remainder 50.12
			array(90.91, 9.09, 100, 10, 'USD', 1.0025, 91.14, 9.11, 100.25, 50, 50, 45.57, 4.56, 50.13, 45.56, 4.56, 50.12),
			// Same currency as the company: amounts in currency equal the amounts
			array(10, 1.96, 11.96, 19.6, '', 1, 10, 1.96, 11.96, 7.33, 4.63, 6.13, 1.20, 7.33, 3.87, 0.76, 4.63),
		);

		foreach ($cases as $case) {
			$discount = new DiscountAbsolute($db);
			$discount->socid = $socid;
			$discount->description = 'Split multicurrency test';
			$discount->amount_ht = $case[0];
			$discount->amount_tva = $case[1];
			$discount->amount_ttc = $case[2];
			$discount->tva_tx = $case[3];
			$discount->multicurrency_code = $case[4];
			$discount->multicurrency_tx = $case[5];
			$discount->multicurrency_amount_ht = $case[6];
			$discount->multicurrency_amount_tva = $case[7];
			$discount->multicurrency_amount_ttc = $case[8];
			$id = $discount->create($user);
			$this->assertGreaterThan(0, $id, (string) $discount->error);

			$original = new DiscountAbsolute($db);
			$original->fetch($id);
			$newDiscounts = $original->splitAmount($case[9], $case[10]);

			$ids = array();
			foreach ($newDiscounts as $newdiscount) {
				$newid = $newdiscount->create($user);
				$this->assertGreaterThan(0, $newid, (string) $newdiscount->error);
				$ids[] = $newid;
			}

			$part1 = new DiscountAbsolute($db);
			$part1->fetch($ids[0]);
			$part2 = new DiscountAbsolute($db);
			$part2->fetch($ids[1]);

			print __METHOD__." original=".$case[2]."/".$case[8]." part1=".$part1->amount_ttc."/".$part1->multicurrency_amount_ttc." part2=".$part2->amount_ttc."/".$part2->multicurrency_amount_ttc."\n";

			$this->assertEquals($case[11], $part1->multicurrency_amount_ht, 'multicurrency_amount_ht of part 1');
			$this->assertEquals($case[12], $part1->multicurrency_amount_tva, 'multicurrency_amount_tva of part 1');
			$this->assertEquals($case[13], $part1->multicurrency_amount_ttc, 'multicurrency_amount_ttc of part 1');
			$this->assertEquals($case[14], $part2->multicurrency_amount_ht, 'multicurrency_amount_ht of part 2');
			$this->assertEquals($case[15], $part2->multicurrency_amount_tva, 'multicurrency_amount_tva of part 2');
			$this->assertEquals($case[16], $part2->multicurrency_amount_ttc, 'multicurrency_amount_ttc of part 2');
			// The two parts must give back the original amount in currency, to the cent
			$this->assertEquals($case[8], price2num($part1->multicurrency_amount_ttc + $part2->multicurrency_amount_ttc, 'MT'), 'Sum of multicurrency_amount_ttc of the parts');

			$original->fk_facture_source = 0;
			$original->delete($user);
			$part1->delete($user);
			$part2->delete($user);
		}

		$soc->delete($socid, $user);
	}

	/**
	 * Provide test data for AbsoluteDiscount
	 *
	 * @return array<mixed> values and expectations data
	 */
	public function providerRemiseData()
	{
		// array(amount, vat_tx, localtax1_tx, localtax1_type, localtax2_tx, localtax2_type, price_base, ex_total_tva, ex_total_localtax1, ex_total_localtax2, ex_total_ttc, ex_total_ht),
		return array(
			array(1234,    5, 9.975, 1, 0, 0, 'HT',   61.7, 123.09, 0, 1418.79, 1234),
			array(1418.79, 5, 9.975, 1, 0, 0, '',     61.7, 123.09, 0, 1418.79, 1234),
			array(1234,    5, 9.975, 1, 4, 1, 'HT',   61.7, 123.09, 49.36, 1468.15, 1234),
			array(1468.15, 5, 9.975, 1, 4, 1, '',     61.7, 123.09, 49.36, 1468.15, 1234),
			array(1234,    5, 9.975, 2, 0, 0,'HT',    61.7, 129.25, 0, 1424.95, 1234),
			array(1424.95, 5, 9.975, 2, 0, 0, '',     61.7, 129.25, 0, 1424.95, 1234),
			array(1234,    5, 9.975, 2, 4, 2,'HT',    61.7, 129.25, 51.83, 1476.78, 1234),
			array(1476.78, 5, 9.975, 2, 4, 2, '',     61.7, 129.25, 51.83, 1476.78, 1234)
		);
	}

	/**
	 * testDiscountScenarioSetRemise
	 *
	 * test the scenario of function set_remise_exept of class Societe
	 *
	 * @return	int
	 */
	public function testDiscountScenarioSetRemise()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		foreach ($this->providerRemiseData() as $case) {
			$amount = $case[0];
			$vat_tx = $case[1];
			$localtax1_tx = $case[2];
			$localtax1_type = $case[3];
			$localtax2_tx = $case[4];
			$localtax2_type = $case[5];
			$price_base = $case[6];
			$ex_total_tva = $case[7];
			$ex_total_localtax1 = $case[8];
			$ex_total_localtax2 = $case[9];
			$ex_total_ttc = $case[10];
			$ex_total_ht = $case[11];

			/**
			 * Create a DiscountAbsolute object with spec and test with expected result
			 */
			$localobject = new DiscountAbsolute($db);

			$localobject->generateFromAmount($amount, ($price_base == 'HT' ? 0 : 1), $vat_tx, $localtax1_tx, $localtax2_tx, $localtax1_type, $localtax2_type);

			print __METHOD__." amount=".$amount." vat_tx=".$vat_tx." localtax1_tx=".$localtax1_tx." localtax1_type=".$localtax1_type." localtax2_tx=".$localtax2_tx." localtax2_type=".$localtax2_type." price_base=".$price_base."\n";

			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_ht, $localobject->total_ht);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_ttc, $localobject->total_ttc);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_tva, $localobject->total_tva);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_localtax1, $localobject->total_localtax1);
			// @phan-suppress-next-line PhanUndeclaredMethod
			$this->assertEquals($ex_total_localtax2, $localobject->total_localtax2);
			$result = 1;
		}

		return $result;
	}

	/**
	 * testDiscountLinkRefusedWhenAlreadyUsed
	 *
	 * A discount already used on an invoice must not be moved silently to another one: the first
	 * invoice would stay paid with nothing to pay it.
	 *
	 * @return	void
	 */
	public function testDiscountLinkRefusedWhenAlreadyUsed()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
		require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';
		require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture.class.php';

		$soc = new Societe($db);
		$soc->name = 'DiscountTest used twice '.dol_print_date(dol_now(), 'dayhourlog');
		$soc->client = 1;
		$soc->fournisseur = 1;
		$soc->code_client = 'auto';
		$soc->code_fournisseur = 'auto';
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->error.implode(',', $soc->errors));

		foreach (array(DiscountAbsolute::TYPE_CUSTOMER, DiscountAbsolute::TYPE_SUPPLIER) as $type) {
			$invoiceids = array();
			for ($i = 1; $i <= 2; $i++) {
				if ($type == DiscountAbsolute::TYPE_SUPPLIER) {
					$invoice = new FactureFournisseur($db);
					$invoice->ref_supplier = 'DISCOUNTTEST-'.$socid.'-'.$i;
				} else {
					$invoice = new Facture($db);
				}
				$invoice->socid = $socid;
				$invoice->type = 0;		// Standard invoice
				$invoice->date = dol_now();
				$invoiceids[$i] = $invoice->create($user);
				$this->assertGreaterThan(0, $invoiceids[$i], (string) $invoice->error);
			}

			$discount = new DiscountAbsolute($db);
			$discount->fk_soc = $socid;
			$discount->socid = $socid;
			$discount->discount_type = $type;
			$discount->amount_ht = 100;
			$discount->amount_tva = 20;
			$discount->amount_ttc = 120;
			$discount->tva_tx = 20;
			$discount->description = 'DiscountTest';
			$discountid = $discount->create($user);
			$this->assertGreaterThan(0, $discountid, (string) $discount->error);

			// Two users load the discount while it is still available
			$discount1 = new DiscountAbsolute($db);
			$discount1->fetch($discountid);
			$discount2 = new DiscountAbsolute($db);
			$discount2->fetch($discountid);

			$this->assertGreaterThan(0, $discount1->link_to_invoice(0, $invoiceids[1]), (string) $discount1->error);
			$this->assertGreaterThan(0, $discount1->link_to_invoice(0, $invoiceids[1]), 'Same link again must be accepted');
			$this->assertLessThan(0, $discount2->link_to_invoice(0, $invoiceids[2]), 'Discount used twice, type '.$type);

			$discount3 = new DiscountAbsolute($db);
			$discount3->fetch($discountid);
			$usedon = ($type == DiscountAbsolute::TYPE_SUPPLIER ? $discount3->fk_invoice_supplier : $discount3->fk_facture);
			$this->assertEquals($invoiceids[1], $usedon);

			// Once released, it can be used on the other invoice
			$this->assertGreaterThan(0, $discount3->unlink_invoice(), (string) $discount3->error);
			$this->assertGreaterThan(0, $discount2->link_to_invoice(0, $invoiceids[2]), (string) $discount2->error);
		}
	}

	/**
	 * testDiscountCarriesCurrencyAndRate
	 *
	 * The currency and the rate of a discount must be read back by fetch() and kept by the two parts of a split.
	 *
	 * @return	void
	 */
	public function testDiscountCarriesCurrencyAndRate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = "DiscountTest Currency and rate";
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		$discount = new DiscountAbsolute($db);
		$discount->socid = $socid;
		$discount->description = 'Currency and rate test';
		$discount->amount_ht = 100;
		$discount->amount_tva = 20;
		$discount->amount_ttc = 120;
		$discount->tva_tx = 20;
		$discount->multicurrency_code = 'USD';
		$discount->multicurrency_tx = 1.1;
		$discount->multicurrency_amount_ht = 110;
		$discount->multicurrency_amount_tva = 22;
		$discount->multicurrency_amount_ttc = 132;
		$id = $discount->create($user);
		$this->assertGreaterThan(0, $id, (string) $discount->error);

		$original = new DiscountAbsolute($db);
		$this->assertGreaterThan(0, $original->fetch($id));
		$this->assertEquals('USD', $original->multicurrency_code, 'multicurrency_code after fetch');
		$this->assertEquals(1.1, (float) $original->multicurrency_tx, 'multicurrency_tx after fetch');

		foreach ($original->splitAmount(45.5, 74.5) as $index => $newdiscount) {
			$newid = $newdiscount->create($user);
			$this->assertGreaterThan(0, $newid, (string) $newdiscount->error);
			$part = new DiscountAbsolute($db);
			$this->assertGreaterThan(0, $part->fetch($newid));
			$this->assertEquals('USD', $part->multicurrency_code, 'multicurrency_code of part '.($index + 1));
			$this->assertEquals(1.1, (float) $part->multicurrency_tx, 'multicurrency_tx of part '.($index + 1));
			$part->delete($user);
		}

		$original->delete($user);
		$soc->delete($socid, $user);
	}
}
