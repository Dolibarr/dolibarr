<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/PropalTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/propal/class/propal.class.php';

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
class PropalTest extends CommonClassTest
{
	/**
	 * testPropalCreate
	 *
	 * @return	void
	 */
	public function testPropalCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Propal($db);
		$param = array('tosell' => 1);
		$localobject->initAsSpecimen($param);
		$result = $localobject->create($user);

		$this->assertLessThan($result, 0);
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testPropalFetch
	 *
	 * @param	int		$id		Id of object
	 * @return	Propal
	 *
	 * @depends	testPropalCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Propal($db);
		$result = $localobject->fetch($id);

		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$id." result=".$result."\n";

		// Specimen lines are built from real products picked at random (see Propal::initAsSpecimen), so the
		// exact line count is not stable (a kit/BOM product can expand into extra lines) - only check totals coherence.
		$this->assertNotEmpty($localobject->lines);
		$this->assertLineTotalsMatchHeader($localobject, 'after fetch');

		return $localobject;
	}

	/**
	 * testPropalUpdate
	 *
	 * @param	Propal		$localobject	Proposal
	 * @return	Propal
	 *
	 * @depends	testPropalFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->note_private = 'New note private after update';
		$result = $localobject->update($user);

		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		return $localobject;
	}

	/**
	 * testPropalAddLine
	 *
	 * @param	Propal	$localobject	Proposal
	 * @return	array{0:Propal,1:int}	Proposal and id of the line added
	 *
	 * @depends	testPropalUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalAddLine($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->fetch_thirdparty();
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$lineid = $localobject->addline('PHPUnit addline test', 100, 2, 20);	// 2 x 100 HT at 20% VAT = 200 HT / 40 VAT / 240 TTC

		print __METHOD__." id=".$localobject->id." lineid=".$lineid."\n";
		$this->assertGreaterThan(0, $lineid, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertCount($beforelinecount + 1, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht + 200, (float) $localobject->total_ht, 0.01, 'total_ht not updated after addline');
		$this->assertLineTotalsMatchHeader($localobject, 'after addline');

		return array($localobject, $lineid);
	}

	/**
	 * testPropalUpdateLine
	 *
	 * @param	array{0:Propal,1:int}	$params	Proposal and id of the line to update
	 * @return	array{0:Propal,1:int}			Proposal and id of the line updated
	 *
	 * @depends	testPropalAddLine
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalUpdateLine($params)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = $params[0];
		$lineid = $params[1];
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$result = $localobject->updateline($lineid, 100, 3, 0, 20, 0, 0, 'PHPUnit addline test');	// qty 2 -> 3, so +100 HT / +20 VAT / +120 TTC

		print __METHOD__." id=".$localobject->id." lineid=".$lineid." result=".$result."\n";
		$this->assertGreaterThan(0, $result, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		$this->assertCount($beforelinecount, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht + 100, (float) $localobject->total_ht, 0.01, 'total_ht not updated after updateline');
		$this->assertLineTotalsMatchHeader($localobject, 'after updateline');

		return array($localobject, $lineid);
	}

	/**
	 * testPropalDeleteLine
	 *
	 * @param	array{0:Propal,1:int}	$params	Proposal and id of the line to delete
	 * @return	Propal
	 *
	 * @depends	testPropalUpdateLine
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalDeleteLine($params)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = $params[0];
		$lineid = $params[1];
		$beforelinecount = count($localobject->lines);
		$beforetotalht = (float) $localobject->total_ht;

		$result = $localobject->deleteLine($lineid);

		print __METHOD__." id=".$localobject->id." lineid=".$lineid." result=".$result."\n";
		$this->assertGreaterThan(0, $result, $localobject->errorsToString());

		$localobject->fetch($localobject->id);
		// Back to the original specimen lines, with the same totals
		$this->assertCount($beforelinecount - 1, $localobject->lines);
		$this->assertEqualsWithDelta($beforetotalht - 300, (float) $localobject->total_ht, 0.01, 'total_ht not updated after deleteLine');
		$this->assertLineTotalsMatchHeader($localobject, 'after deleteLine');

		return $localobject;
	}

	/**
	 * testPropalValid
	 *
	 * @param	Propal	$localobject	Proposal
	 * @return	Propal
	 *
	 * @depends	testPropalDeleteLine
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalValid($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $localobject->valid($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		// Test everything is still the same as a freshly built specimen with the same mutation applied
		// (catches unwanted field changes introduced by update()/valid())
		$this->assertMatchesFreshSpecimen(
			$localobject,
			function ($specimen) {
				$specimen->note_private = 'New note private after update';
			},
			array(
				'newref', 'oldcopy', 'oldref', 'id', 'entity', 'lines', 'line', 'client', 'thirdparty', 'brouillon', 'specimen',
				'fk_user_author', 'user_author_id', 'user_creation_id', 'user_modification_id', 'user_validation_id',
				'date', 'datec', 'datev', 'datep', 'date_creation', 'date_validation', 'date_lim_reglement', 'fin_validite', 'datem', 'date_modification',
				'ref', 'statut', 'status', 'socid', 'billed', 'fk_incoterms', 'actiontypecode', 'actionmsg2', 'actionmsg',
				'mode_reglement', 'cond_reglement', 'mode_reglement_code', 'cond_reglement_code', 'availability', 'availability_code', 'demand_reason', 'demand_reason_code',
				'cond_reglement_doc', 'cond_reglement_label', 'modelpdf', 'total',
				// Totals are ignored here: specimen lines reference random real products, and a kit/BOM product can
				// expand into extra lines with a different amount - total correctness is checked by assertLineTotalsMatchHeader() instead.
				'total_ht', 'total_tva', 'total_ttc', 'total_localtax1', 'total_localtax2',
				'multicurrency_total_ht', 'multicurrency_total_tva', 'multicurrency_total_ttc', 'fk_multicurrency', 'multicurrency_code', 'multicurrency_tx',
				'trackid', 'user_creat', 'user_valid', 'note',
			)
		);

		return $localobject;
	}

	/**
	 * testPropalOther
	 *
	 * @param	Propal	$localobject	Proposal
	 * @return	int
	 *
	 * @depends testPropalValid
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalOther($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->info($localobject->id);
		print __METHOD__." localobject->date_creation=".$localobject->date_creation."\n";
		$this->assertNotEquals($localobject->date_creation, '');

		return $localobject->id;
	}

	/**
	 * testPropalDelete
	 *
	 * @param	int		$id		Id of proposal
	 * @return	void
	 *
	 * @depends	testPropalOther
	 * The depends says test is run only if previous is ok
	 */
	public function testPropalDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Propal($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $result;
	}

	/**
	 * testPropalAddlinePackaging
	 *
	 * With PRODUCT_USE_CUSTOMER_PACKAGING, a quantity already multiple of the packaging must not be rounded
	 * to the next multiple.
	 *
	 * @return  void
	 */
	public function testPropalAddlinePackaging()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savconst = getDolGlobalString('PRODUCT_USE_CUSTOMER_PACKAGING');
		$conf->global->PRODUCT_USE_CUSTOMER_PACKAGING = 1;

		$product = new Product($db);
		$product->ref = 'PHPUNIT-PACKAGING-'.dol_print_date(dol_now(), 'dayhourlog').'-'.uniqid();
		$product->label = 'Product sold by packaging of 6';
		$product->type = Product::TYPE_PRODUCT;
		$product->price = 10;
		$product->tva_tx = 20;
		$product->packaging = 6;
		$productid = $product->create($user);
		$this->assertGreaterThan(0, $productid, (string) $product->error);

		$localobject = new Propal($db);
		$localobject->socid = 1;
		$localobject->date = dol_now();
		$localobject->duree_validite = 15;
		$this->assertGreaterThan(0, $localobject->create($user), (string) $localobject->error);
		$localobject->fetch_thirdparty();

		$result = array();
		foreach (array(1, 7, 12, 13) as $qty) {
			$lineid = $localobject->addline('Line', 10, $qty, 20, 0, 0, $productid);
			$this->assertGreaterThan(0, $lineid, (string) $localobject->error);
			$line = new PropaleLigne($db);
			$line->fetch($lineid);
			$result[$qty] = (float) $line->qty;
		}
		$conf->global->PRODUCT_USE_CUSTOMER_PACKAGING = $savconst;

		print __METHOD__." result=".json_encode($result)."\n";
		$this->assertEquals(array(1 => 6, 7 => 12, 12 => 12, 13 => 18), $result, 'Quantities rounded to the packaging of 6');
	}

	/**
	 * testPropalCloneUpdatePricesOnLineEnteredIncludingTax
	 *
	 * With PRODUIT_CUSTOMER_PRICES, a clone with "update prices" must also use the new price on a line
	 * entered including tax (subprice_ttc set), not only on a line entered excluding tax.
	 *
	 * @return	void
	 */
	public function testPropalCloneUpdatePricesOnLineEnteredIncludingTax()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/product/class/productcustomerprice.class.php';

		$savedCustomerPrices = getDolGlobalString('PRODUIT_CUSTOMER_PRICES');
		$savedMultiPrices = getDolGlobalString('PRODUIT_MULTIPRICES');
		$savedDecimalsUnit = getDolGlobalString('MAIN_MAX_DECIMALS_UNIT');
		$conf->global->PRODUIT_CUSTOMER_PRICES = '1';
		$conf->global->PRODUIT_MULTIPRICES = '0';
		$conf->global->MAIN_MAX_DECIMALS_UNIT = '2';

		$product = new Product($db);
		$product->ref = 'TESTCLONETTCPRICE'.dol_print_date(dol_now(), 'dayhourlog').'-'.uniqid();
		$product->label = 'Test clone price on line entered including tax';
		$product->price = 100;
		$product->tva_tx = 20;
		$product->status = 1;
		$this->assertGreaterThan(0, $product->create($user), $product->errorsToString());

		// Case => customer price (value, base type), source line entered 'HT' or 'TTC' (100 HT or 120 TTC, qty 2, VAT 20%),
		// expected clone line (subprice, subprice_ttc, total_ht, total_tva, total_ttc)
		$cases = array(
			'ttc line, customer price 250 HT' => array('250', 'HT', 'TTC', array(250, 300, 500, 100, 600)),
			'ht line, customer price 250 HT' => array('250', 'HT', 'HT', array(250, 0, 500, 100, 600)),
			// 100.05 TTC is stored as 83.38 HT (2 decimals); the line must stay at 100.05 TTC, not 83.38 * 1.2 = 100.06
			'ttc line, customer price 100.05 TTC' => array('100.05', 'TTC', 'TTC', array(83.38, 100.05, 166.75, 33.35, 200.1)),
		);
		$expected = array();
		$result = array();
		foreach ($cases as $label => $case) {
			list($custprice, $custpricebase, $linebase, $expectedline) = $case;
			$expected[$label] = $expectedline;

			$thirdparty = new Societe($db);
			$thirdparty->name = 'TEST CLONE TTC PRICE '.$label.' '.dol_print_date(dol_now(), 'dayhourlog');
			$thirdparty->client = 1;
			$thirdparty->status = 1;
			$thirdparty->code_client = -1;
			$this->assertGreaterThan(0, $thirdparty->create($user), $thirdparty->errorsToString());

			$prodcustprice = new ProductCustomerPrice($db);
			$prodcustprice->fk_product = $product->id;
			$prodcustprice->fk_soc = $thirdparty->id;
			$prodcustprice->price = $custprice;
			$prodcustprice->price_base_type = $custpricebase;
			$prodcustprice->tva_tx = '20';
			$prodcustprice->recuperableonly = 0;
			$prodcustprice->localtax1_tx = 0;
			$prodcustprice->localtax2_tx = 0;
			$prodcustprice->date_begin = dol_now() - 2 * 86400;
			$prodcustprice->date_end = dol_now() + 30 * 86400;
			$this->assertGreaterThan(0, $prodcustprice->create($user), $prodcustprice->errorsToString());

			$propal = new Propal($db);
			$propal->socid = $thirdparty->id;
			$propal->date = dol_now();
			$propal->duree_validite = 15;
			$this->assertGreaterThan(0, $propal->create($user), $propal->errorsToString());
			if ($linebase == 'TTC') {
				$this->assertGreaterThan(0, $propal->addline('Line', 0, 2, 20, 0, 0, $product->id, 0, 'TTC', 120));
			} else {
				$this->assertGreaterThan(0, $propal->addline('Line', 100, 2, 20, 0, 0, $product->id));
			}
			$propal->fetch($propal->id);
			$this->assertEquals($linebase == 'TTC' ? 120 : 0, (float) $propal->lines[0]->subprice_ttc, 'Entry mode of the source line');

			if ($linebase == 'TTC') {
				// Control: without "update prices" the line keeps its price entered including tax
				$cloneId = $propal->createFromClone($user, $thirdparty->id, null, false);
				$this->assertGreaterThan(0, $cloneId, $propal->errorsToString());
				$clone = new Propal($db);
				$clone->fetch($cloneId);
				$this->assertEquals(array(100, 120, 200), array((float) $clone->lines[0]->subprice, (float) $clone->lines[0]->subprice_ttc, (float) $clone->lines[0]->total_ht), 'Clone without update of prices');
			}

			$cloneId = $propal->createFromClone($user, $thirdparty->id, null, true);
			$this->assertGreaterThan(0, $cloneId, $propal->errorsToString());

			$clone = new Propal($db);
			$clone->fetch($cloneId);
			$line = $clone->lines[0];
			$result[$label] = array((float) $line->subprice, (float) $line->subprice_ttc, (float) $line->total_ht, (float) $line->total_tva, (float) $line->total_ttc);
		}
		$conf->global->PRODUIT_CUSTOMER_PRICES = $savedCustomerPrices;
		$conf->global->PRODUIT_MULTIPRICES = $savedMultiPrices;
		$conf->global->MAIN_MAX_DECIMALS_UNIT = $savedDecimalsUnit;

		print __METHOD__." result=".json_encode($result)."\n";
		$this->assertEquals($expected, $result);
	}

	/**
	 * testPropalCloneUpdatePricesUsesDiscountedSupplierPrice
	 *
	 * @return	void
	 */
	public function testPropalCloneUpdatePricesUsesDiscountedSupplierPrice()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.class.php';

		$savedMarginType = getDolGlobalString('MARGIN_TYPE');
		$conf->global->MARGIN_TYPE = '1';

		$thirdparty = new Societe($db);
		$thirdparty->name = 'TEST CLONE BUYPRICE '.dol_print_date(dol_now(), 'dayhourlog');
		$thirdparty->client = 1;
		$thirdparty->fournisseur = 1;
		$thirdparty->status = 1;
		$thirdparty->code_client = -1;
		$thirdparty->code_fournisseur = -1;
		$this->assertGreaterThan(0, $thirdparty->create($user), $thirdparty->errorsToString());

		$product = new ProductFournisseur($db);
		$product->ref = 'TESTCLONEBUYPRICE'.dol_print_date(dol_now(), 'dayhourlog');
		$product->label = 'Test clone buy price';
		$product->price = 100;
		$product->status = 1;
		$product->status_buy = 1;
		$this->assertGreaterThan(0, $product->create($user), $product->errorsToString());

		$supplier = new Fournisseur($db);
		$supplier->fetch($thirdparty->id);
		$product->fetch($product->id);
		$this->assertGreaterThanOrEqual(0, $product->update_buyprice(1, 50, $user, 'HT', $supplier, 0, 'SUPREF', 0, 0, 20, 0, 0, 0, '', array(), '', 50, 'HT', 1, $conf->currency), $product->errorsToString());

		$propal = new Propal($db);
		$propal->socid = $thirdparty->id;
		$propal->date = dol_now();
		$propal->duree_validite = 15;
		$this->assertGreaterThan(0, $propal->create($user), $propal->errorsToString());
		$this->assertGreaterThan(0, $propal->addline('Line', 100, 1, 0, 0, 0, $product->id, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 30));

		$cloneId = $propal->createFromClone($user, $thirdparty->id, null, true);
		$conf->global->MARGIN_TYPE = $savedMarginType;
		$this->assertGreaterThan(0, $cloneId, $propal->errorsToString());

		$clone = new Propal($db);
		$clone->fetch($cloneId);
		// Best supplier price net of the supplier discount: 50 * (1 - 20%)
		$this->assertEquals(40, (float) $clone->lines[0]->pa_ht);
	}

	/**
	 * testPropalCloneUpdatePricesUsesCustomerPrice
	 *
	 * With PRODUIT_CUSTOMER_PRICES, a clone with "update prices" must use the numeric customer price,
	 * including amounts with a thousands separator once formatted (1500).
	 *
	 * @return	void
	 */
	public function testPropalCloneUpdatePricesUsesCustomerPrice()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/product/class/productcustomerprice.class.php';

		$savedCustomerPrices = getDolGlobalString('PRODUIT_CUSTOMER_PRICES');
		$savedMultiPrices = getDolGlobalString('PRODUIT_MULTIPRICES');
		$conf->global->PRODUIT_CUSTOMER_PRICES = '1';
		$conf->global->PRODUIT_MULTIPRICES = '0';

		$product = new Product($db);
		$product->ref = 'TESTCLONECUSTPRICE'.dol_print_date(dol_now(), 'dayhourlog').'-'.uniqid();
		$product->label = 'Test clone customer price';
		$product->price = 100;
		$product->tva_tx = 20;
		$product->status = 1;
		$this->assertGreaterThan(0, $product->create($user), $product->errorsToString());

		// Customer price => expected clone line (subprice, total_ht, total_tva, total_ttc) for qty 2 and VAT 20%
		$cases = array(
			'1500' => array(1500, 3000, 600, 3600),
			'250' => array(250, 500, 100, 600),
		);
		$result = array();
		foreach ($cases as $custprice => $expected) {
			$thirdparty = new Societe($db);
			$thirdparty->name = 'TEST CLONE CUSTPRICE '.$custprice.' '.dol_print_date(dol_now(), 'dayhourlog');
			$thirdparty->client = 1;
			$thirdparty->status = 1;
			$thirdparty->code_client = -1;
			$this->assertGreaterThan(0, $thirdparty->create($user), $thirdparty->errorsToString());

			$prodcustprice = new ProductCustomerPrice($db);
			$prodcustprice->fk_product = $product->id;
			$prodcustprice->fk_soc = $thirdparty->id;
			$prodcustprice->price = (string) $custprice;
			$prodcustprice->price_base_type = 'HT';
			$prodcustprice->tva_tx = '20';
			$prodcustprice->recuperableonly = 0;
			$prodcustprice->localtax1_tx = 0;
			$prodcustprice->localtax2_tx = 0;
			$prodcustprice->date_begin = dol_now() - 2 * 86400;
			$prodcustprice->date_end = dol_now() + 30 * 86400;
			$this->assertGreaterThan(0, $prodcustprice->create($user), $prodcustprice->errorsToString());

			$propal = new Propal($db);
			$propal->socid = $thirdparty->id;
			$propal->date = dol_now();
			$propal->duree_validite = 15;
			$this->assertGreaterThan(0, $propal->create($user), $propal->errorsToString());
			$this->assertGreaterThan(0, $propal->addline('Line', 100, 2, 20, 0, 0, $product->id));

			$cloneId = $propal->createFromClone($user, $thirdparty->id, null, true);
			$this->assertGreaterThan(0, $cloneId, $propal->errorsToString());

			$clone = new Propal($db);
			$clone->fetch($cloneId);
			$line = $clone->lines[0];
			$result[$custprice] = array((float) $line->subprice, (float) $line->total_ht, (float) $line->total_tva, (float) $line->total_ttc);
		}
		$conf->global->PRODUIT_CUSTOMER_PRICES = $savedCustomerPrices;
		$conf->global->PRODUIT_MULTIPRICES = $savedMultiPrices;

		print __METHOD__." result=".json_encode($result)."\n";
		$this->assertEquals($cases, $result);
	}
}
