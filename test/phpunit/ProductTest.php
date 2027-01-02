<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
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
 *      \file       test/phpunit/ProductTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/product/class/product.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.product.class.php';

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
 * @remarks backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ProductTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $conf,$user,$langs,$db;

		if (!isModEnabled('product')) {
			print __METHOD__." Module Product must be enabled.\n";
			die(1);
		}

		$db->begin(); // This is to have all actions inside a transaction even if test launched without suite.

		print __METHOD__."\n";
	}


	/**
	 * testProductCreate
	 *
	 * @return  void
	 */
	public function testProductCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Product($db);
		$localobject->initAsSpecimen();
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThanOrEqual($result, 0, "Creation of product");

		return $result;
	}

	/**
	 * testProductFetch
	 *
	 * @param   int $id     Id product
	 * @return  Product
	 *
	 * @depends testProductCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testProductFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Product($db);
		$result = $localobject->fetch($id);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject;
	}

	/**
	 * testProductUpdate
	 *
	 * @param   Product $localobject    Product
	 * @return  void
	 *
	 * @depends testProductFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testProductUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->note_public = 'New public note after update';
		$localobject->note_private = 'New private note after update';
		$result = $localobject->update($localobject->id, $user);
		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0, 'Error '.$localobject->error);

		return $localobject;
	}

	/**
	 * testProductOther
	 *
	 * @param   Product $localobject    Product
	 * @return  void
	 *
	 * @depends	testProductUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testProductOther($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertEquals(0, 0);

		return $localobject->id;
	}

	/**
	 * testLoadStatsWithoutRightToSeeAllThirdparties
	 *
	 * Statistics of a product must not generate an SQL error for a user who is not allowed to see all thirdparties.
	 *
	 * @param   int $id     Id of product
	 * @return  void
	 *
	 * @depends testProductOther
	 * The depends says test is run only if previous is ok
	 */
	public function testLoadStatsWithoutRightToSeeAllThirdparties($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Product($db);
		$localobject->fetch($id);

		$limiteduser = new User($db);
		$limiteduser->id = 999999;
		$this->assertEquals(0, $limiteduser->hasRight('societe', 'client', 'voir'));

		$adminuser = $user;
		$user = $limiteduser;
		try {
			foreach (array('propale', 'proposal_supplier', 'commande', 'commande_fournisseur', 'sending', 'reception', 'inproduction', 'contrat', 'facture', 'facturerec', 'facture_fournisseur') as $stat) {
				$method = 'load_stats_'.$stat;
				$result = $localobject->$method();
				print __METHOD__." ".$method." result=".$result."\n";
				$this->assertGreaterThanOrEqual(0, $result, $method." failed: ".$localobject->error);
			}
		} finally {
			$user = $adminuser;
		}
	}

	/**
	 * testProductDelete
	 *
	 * @param       int $id     Id of product
	 * @return      void
	 *
	 * @depends testProductOther
	 * The depends says test is run only if previous is ok
	 */
	public function testProductDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Product($db);
		$result = $localobject->fetch($id);

		$result = $localobject->delete($user);
		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testProductMerge
	 * Merge an origin product into a target one: empty fields of target are filled, notes are concatenated and origin is deleted.
	 *
	 * @return      void
	 */
	public function testProductMerge()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$target = new Product($db);
		$target->initAsSpecimen();
		$target->ref = 'PRODUCT_SPEC_MERGE_TARGET';
		$target->barcode = '';
		$target->description = '';
		$target->note_private = 'Note target';
		$targetid = $target->create($user);
		$this->assertGreaterThan(0, $targetid, "Creation of target product: ".$target->error);

		$origin = new Product($db);
		$origin->initAsSpecimen();
		$origin->ref = 'PRODUCT_SPEC_MERGE_ORIGIN';
		$origin->barcode = '';
		$origin->description = 'Description origin';
		$origin->note_private = 'Note origin';
		$originid = $origin->create($user);
		$this->assertGreaterThan(0, $originid, "Creation of origin product: ".$origin->error);

		$target = new Product($db);
		$target->fetch($targetid);
		$result = $target->mergeProduct($originid);
		print __METHOD__." targetid=".$targetid." originid=".$originid." result=".$result."\n";
		$this->assertEquals(0, $result, "Merge of products: ".$target->error);

		// Origin product must be deleted
		$check = new Product($db);
		$this->assertEquals(0, $check->fetch($originid), "Origin product must be deleted");

		// Empty fields of target are filled with origin values and notes are concatenated
		$check = new Product($db);
		$check->fetch($targetid);
		$this->assertEquals('PRODUCT_SPEC_MERGE_TARGET', $check->ref);
		$this->assertEquals('Description origin', $check->description);
		$this->assertEquals(1, preg_match('/Note target.*Note origin/s', $check->note_private), "Notes must be concatenated");

		$result = $check->delete($user);
		$this->assertGreaterThan(0, $result, "Deletion of target product: ".$check->error);
	}

	/**
	 * testProductMergeStockHistory
	 * Merge an origin product without stock: its stock movements, lots and warehouse properties are moved to the target.
	 *
	 * @return      void
	 */
	public function testProductMergeStockHistory()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		if (!isModEnabled('stock') || !isModEnabled('productbatch')) {
			$this->markTestSkipped('Modules Stock and Lot/Serial must be enabled');
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';

		$warehouseids = array();
		foreach (array(1, 2) as $i) {
			$warehouse = new Entrepot($db);
			$warehouse->initAsSpecimen();
			$warehouse->ref = 'PHPUNIT_MERGE_WH'.$i.'_'.dol_now();
			$warehouse->label = $warehouse->ref;
			$warehouseids[$i] = $warehouse->create($user);
			$this->assertGreaterThan(0, $warehouseids[$i], "Creation of warehouse: ".$warehouse->error);
		}

		$productids = array();
		foreach (array('ORIGIN', 'TARGET') as $key) {
			$product = new Product($db);
			$product->initAsSpecimen();
			$product->ref = 'PHPUNIT_MERGE_STOCK_'.$key.'_'.dol_now();
			$product->barcode = '';
			$product->status_batch = 1;
			$productids[$key] = $product->create($user);
			$this->assertGreaterThan(0, $productids[$key], "Creation of product: ".$product->error);
		}

		// Origin: lots L1 and L2, stock in then out, so its stock is 0. Target: lot L1 with stock 2.
		$origin = new Product($db);
		$origin->fetch($productids['ORIGIN']);
		foreach (array(1 => 'L1', 2 => 'L2') as $i => $batch) {
			$this->assertGreaterThan(0, $origin->correct_stock_batch($user, $warehouseids[$i], 3, 0, 'In', 10, '', '', $batch), (string) $origin->error);
			$this->assertGreaterThan(0, $origin->correct_stock_batch($user, $warehouseids[$i], 3, 1, 'Out', 10, '', '', $batch), (string) $origin->error);
		}
		$target = new Product($db);
		$target->fetch($productids['TARGET']);
		$this->assertGreaterThan(0, $target->correct_stock_batch($user, $warehouseids[1], 2, 0, 'In', 12, '', '', 'L1'), (string) $target->error);

		// Warehouse properties: both products on warehouse 1, only origin on warehouse 2
		$properties = array(array('ORIGIN', 1, 11), array('ORIGIN', 2, 22), array('TARGET', 1, 55));
		foreach ($properties as $property) {
			$sql = "INSERT INTO ".$db->prefix()."product_warehouse_properties (fk_product, fk_entrepot, desiredstock)";
			$sql .= " VALUES (".((int) $productids[$property[0]]).", ".((int) $warehouseids[$property[1]]).", ".((int) $property[2]).")";
			$this->assertNotFalse($db->query($sql), $db->lasterror());
		}

		$target = new Product($db);
		$target->fetch($productids['TARGET']);
		$result = $target->mergeProduct($productids['ORIGIN']);
		$this->assertEquals(0, $result, "Merge of products: ".$target->error);

		// Nothing must be left on the deleted product
		foreach (array('stock_mouvement', 'product_lot', 'product_warehouse_properties') as $table) {
			$resql = $db->query("SELECT COUNT(*) as nb FROM ".$db->prefix().$table." WHERE fk_product = ".((int) $productids['ORIGIN']));
			$obj = $db->fetch_object($resql);
			$this->assertEquals(0, $obj->nb, "No row of ".$table." must be left on the deleted product");
		}

		// The target has all movements, both lots and the properties of the 2 warehouses (its own one for warehouse 1)
		$resql = $db->query("SELECT COUNT(*) as nb FROM ".$db->prefix()."stock_mouvement WHERE fk_product = ".((int) $productids['TARGET']));
		$obj = $db->fetch_object($resql);
		$this->assertEquals(5, $obj->nb, "Stock movements must be moved to the target");

		$resql = $db->query("SELECT batch FROM ".$db->prefix()."product_lot WHERE fk_product = ".((int) $productids['TARGET'])." ORDER BY batch");
		$batches = array();
		while ($obj = $db->fetch_object($resql)) {
			$batches[] = $obj->batch;
		}
		$this->assertEquals(array('L1', 'L2'), $batches, "Lots must be moved to the target");

		$resql = $db->query("SELECT fk_entrepot, desiredstock FROM ".$db->prefix()."product_warehouse_properties WHERE fk_product = ".((int) $productids['TARGET']));
		$desiredstocks = array();
		while ($obj = $db->fetch_object($resql)) {
			$desiredstocks[(int) $obj->fk_entrepot] = (int) $obj->desiredstock;
		}
		$this->assertEquals(array($warehouseids[1] => 55, $warehouseids[2] => 22), $desiredstocks, "Warehouse properties must be moved to the target");
	}

	/**
	 * testUpdateBuyPriceKeepsPriceLine
	 *
	 * Setting a supplier price again, without the id of its line, must update the line and keep its history.
	 *
	 * @return	void
	 */
	public function testUpdateBuyPriceKeepsPriceLine()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$societe = new Societe($db);
		$societe->fetch(1);

		$product = new ProductFournisseur($db);
		$product->initAsSpecimen();
		$product->ref = 'PHPUNIT_KEEP_PRICELINE_'.dol_now();
		$productid = $product->create($user);
		$this->assertGreaterThan(0, $productid, $product->errorsToString());

		$ref_fourn = 'SUPPLIER_REF_PHPUNIT_KEEP_'.dol_now();
		$ids = array();
		foreach (array(10, 12) as $price) {
			$productsupplier = new ProductFournisseur($db);
			$productsupplier->id = $productid;
			$ids[] = $productsupplier->update_buyprice(1, $price, $user, 'HT', $societe, 0, $ref_fourn, 0, 0, 0, 0, 0, 0, '', array(), '', $price, 'HT', 1, $conf->currency);
		}
		$this->assertGreaterThan(0, $ids[0], 'The price line must be created');
		$this->assertEquals($ids[0], $ids[1], 'The price line must be kept');
		$this->assertCount(2, $productsupplier->listProductFournisseurPriceLog($ids[0]), 'The history must contain the 2 prices');

		$product->delete($user);
	}

	/**
	 * testGetSellPriceReturnsNumericCustomerPrice
	 *
	 * With prices per customer, getSellPrice() must return the stored numeric prices, not values formatted
	 * for display ("1,500.00" or "12,34567" are cast to 1 or 12 by the callers that compute amounts).
	 *
	 * @return	void
	 */
	public function testGetSellPriceReturnsNumericCustomerPrice()
	{
		global $conf, $user, $langs, $db, $mysoc;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;
		$mysoc = $this->savmysoc;

		require_once DOL_DOCUMENT_ROOT.'/product/class/productcustomerprice.class.php';

		$options = array('PRODUIT_CUSTOMER_PRICES', 'PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES', 'PRODUIT_MULTIPRICES');
		$saved = array();
		foreach ($options as $option) {
			$saved[$option] = getDolGlobalString($option);
		}
		$savedDecimalsUnit = getDolGlobalString('MAIN_MAX_DECIMALS_UNIT');
		$conf->global->MAIN_MAX_DECIMALS_UNIT = '5';

		$product = new Product($db);
		$product->ref = 'PHPUNIT_GETSELLPRICE_'.dol_print_date(dol_now(), 'dayhourlog').'_'.uniqid();
		$product->label = 'Test getSellPrice with customer price';
		$product->price = 100;
		$product->tva_tx = 20;
		$product->status = 1;
		$this->assertGreaterThan(0, $product->create($user), $product->errorsToString());

		// Customer price HT and min price HT, VAT 20% => expected pu_ht, pu_ttc, price_min, price_min_ttc
		$cases = array(
			'1500' => array('price' => 1500, 'price_min' => 1200, 'expected' => array(1500.0, 1800.0, 1200.0, 1440.0)),
			'12.34567' => array('price' => 12.34567, 'price_min' => 10, 'expected' => array(12.34567, 14.8148, 10.0, 12.0)),
		);
		$expected = array();
		$result = array();
		foreach ($cases as $key => $case) {
			$thirdparty = new Societe($db);
			$thirdparty->name = 'TEST GETSELLPRICE '.$key.' '.uniqid();
			$thirdparty->client = 1;
			$thirdparty->status = 1;
			$thirdparty->code_client = -1;
			$this->assertGreaterThan(0, $thirdparty->create($user), $thirdparty->errorsToString());

			$prodcustprice = new ProductCustomerPrice($db);
			$prodcustprice->fk_product = $product->id;
			$prodcustprice->fk_soc = $thirdparty->id;
			$prodcustprice->price = (string) $case['price'];
			$prodcustprice->price_min = (string) $case['price_min'];
			$prodcustprice->price_base_type = 'HT';
			$prodcustprice->tva_tx = '20';
			$prodcustprice->recuperableonly = 0;
			$prodcustprice->localtax1_tx = 0;
			$prodcustprice->localtax2_tx = 0;
			$prodcustprice->date_begin = dol_now() - 2 * 86400;
			$prodcustprice->date_end = dol_now() + 30 * 86400;
			$this->assertGreaterThan(0, $prodcustprice->create($user), $prodcustprice->errorsToString());

			// The customer price is read by 2 different branches of getSellPrice()
			foreach (array('PRODUIT_CUSTOMER_PRICES', 'PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES') as $mode) {
				foreach ($options as $option) {
					$conf->global->$option = ($option == $mode ? '1' : '0');
				}
				$res = $product->getSellPrice($mysoc, $thirdparty, 0);

				$values = array();
				foreach (array('pu_ht', 'pu_ttc', 'price_min', 'price_min_ttc') as $field) {
					// A value formatted for display, like "1,500.00", is not numeric
					$values[] = is_numeric($res[$field]) ? (float) $res[$field] : $res[$field];
				}
				$expected[$mode.' '.$key] = $case['expected'];
				$result[$mode.' '.$key] = $values;
			}
		}
		foreach ($options as $option) {
			$conf->global->$option = $saved[$option];
		}
		$conf->global->MAIN_MAX_DECIMALS_UNIT = $savedDecimalsUnit;

		print __METHOD__." result=".json_encode($result)."\n";
		$this->assertSame($expected, $result);
	}

	/**
	 * testPMPPerEntitySQL
	 *
	 * Product::isPMPPerEntity(), getSQLPMP() and getSQLJoinPMP() follow the two MultiCompany options.
	 *
	 * @return	void
	 */
	public function testPMPPerEntitySQL()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$saved = array();
		foreach (array('MULTICOMPANY_PRODUCT_SHARING_ENABLED', 'MULTICOMPANY_PMP_PER_ENTITY_ENABLED') as $key) {
			$saved[$key] = isset($conf->global->$key) ? $conf->global->$key : null;
		}

		$conf->global->MULTICOMPANY_PRODUCT_SHARING_ENABLED = '1';
		$conf->global->MULTICOMPANY_PMP_PER_ENTITY_ENABLED = '';
		$this->assertFalse(Product::isPMPPerEntity());
		$this->assertEquals('p.pmp', Product::getSQLPMP('p', 'pa'));
		$this->assertEquals('', Product::getSQLJoinPMP($db, 'p', 'pa'));

		$conf->global->MULTICOMPANY_PMP_PER_ENTITY_ENABLED = '1';
		$this->assertTrue(Product::isPMPPerEntity());
		$this->assertEquals('COALESCE(pa.pmp, p.pmp)', Product::getSQLPMP('p', 'pa'));
		$this->assertEquals(' LEFT JOIN '.$db->prefix().'product_perentity as pa ON pa.fk_product = p.rowid AND pa.entity = 3', Product::getSQLJoinPMP($db, 'p', 'pa', 3));

		foreach ($saved as $key => $value) {
			if ($value === null) {
				unset($conf->global->$key);
			} else {
				$conf->global->$key = $value;
			}
		}
	}
}
