<?php
/* Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 *      \file       test/phpunit/VatForAllLinesRecalcTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test for the base of the recalculation of "VAT for all lines" (CommonObjectLine::getUnitPriceForRecalc()).
 *      \remarks    To run this script as CLI:  phpunit filename.php
 *
 *      Each test builds a draft customer proposal, order and invoice with 4 lines (VAT 20%, qty 1):
 *          - a product line entered excl. tax: 100 (product price 100 excl. tax)
 *          - a free line entered incl. tax: 36 (30 excl. tax)
 *          - a free line entered excl. tax: 30
 *          - a line of a product without price, entered excl. tax: 25
 *      then applies a VAT rate to all lines the way the card does, with the chosen base, and checks the lines.
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/product/class/product.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/propal/class/propal.class.php';
require_once dirname(__FILE__).'/../../htdocs/commande/class/commande.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';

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
class VatForAllLinesRecalcTest extends CommonClassTest
{
	/** @var int Shared customer created once for the whole class */
	protected static $socid;

	/** @var int Product sold 100 excl. tax, VAT 20% */
	protected static $productid;

	/** @var int Product without price, VAT 20% */
	protected static $productnopriceid;

	/**
	 * Create the shared fixtures once for the whole class. They live inside the class transaction
	 * and are rolled back in tearDownAfterClass().
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $user,$db;

		parent::setUpBeforeClass();

		$soc = new Societe($db);
		$soc->name = 'Test VAT for all lines '.uniqid();
		$soc->client = 1;
		$soc->country_id = 1;
		$soc->code_client = -1;
		self::$socid = $soc->create($user);
		self::assertGreaterThan(0, self::$socid, 'Create shared thirdparty: '.$soc->error);

		$prod = new Product($db);
		$prod->ref = 'VATALL'.substr(uniqid(), -8);
		$prod->label = 'VAT for all lines product';
		$prod->type = 0;
		$prod->status = 1;
		$prod->price_base_type = 'HT';
		$prod->price = 100;
		$prod->tva_tx = 20;
		self::$productid = $prod->create($user);
		self::assertGreaterThan(0, self::$productid, 'Create shared product: '.$prod->error);

		$prod = new Product($db);
		$prod->ref = 'VATALLNP'.substr(uniqid(), -8);
		$prod->label = 'VAT for all lines product without price';
		$prod->type = 0;
		$prod->status = 1;
		$prod->price_base_type = 'HT';
		$prod->price = 0;
		$prod->tva_tx = 20;
		self::$productnopriceid = $prod->create($user);
		self::assertGreaterThan(0, self::$productnopriceid, 'Create shared product without price: '.$prod->error);
	}

	/**
	 * Restore globals saved by CommonClassTest.
	 *
	 * @return void
	 */
	private function restoreGlobals()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->MAIN_ROUNDOFTOTAL_NOT_TOTALOFROUND = 0;
	}

	/**
	 * Return the classes of the customer documents to test, with their module.
	 *
	 * @return array<string,string>		Class name => module name
	 */
	private function documentClasses()
	{
		return array('Propal' => 'propal', 'Commande' => 'order', 'Facture' => 'invoice');
	}

	/**
	 * Create a draft document of the given class with the 4 lines of the scenario.
	 *
	 * @param	string	$classname	'Propal', 'Commande' or 'Facture'
	 * @return	Propal|Commande|Facture
	 */
	private function createDocument($classname)
	{
		global $user,$db;

		$object = new $classname($db);
		$object->initAsSpecimen();
		$object->ref = '';	// A draft gets its provisional ref on creation
		$object->socid = self::$socid;
		$object->lines = array();
		$id = $object->create($user);
		$this->assertGreaterThan(0, $id, $classname.' create: '.$object->error);

		// array(desc, pu_ht, fk_product, price_base_type, pu_ttc)
		$lines = array(
			array('Product entered excl. tax', 100, self::$productid, 'HT', 0),
			array('Free line entered incl. tax', 0, 0, 'TTC', 36),
			array('Free line entered excl. tax', 30, 0, 'HT', 0),
			array('Product without price', 25, self::$productnopriceid, 'HT', 0),
		);
		foreach ($lines as $l) {
			if ($object instanceof Propal) {
				$result = $object->addline($l[0], $l[1], 1, 20, 0, 0, $l[2], 0, $l[3], $l[4]);
			} elseif ($object instanceof Commande) {
				$result = $object->addline($l[0], $l[1], 1, 20, 0, 0, $l[2], 0, 0, 0, $l[3], $l[4]);
			} else {
				$result = $object->addline($l[0], $l[1], 1, 20, 0, 0, $l[2], 0, '', '', 0, 0, 0, $l[3], $l[4]);
			}
			$this->assertGreaterThan(0, $result, $classname.' addline '.$l[0].': '.$object->error);
		}

		return $this->reload($object);
	}

	/**
	 * Reload a document with its lines.
	 *
	 * @param	Propal|Commande|Facture	$object		Document
	 * @return	Propal|Commande|Facture
	 */
	private function reload($object)
	{
		global $db;

		$classname = get_class($object);
		$reloaded = new $classname($db);
		$reloaded->fetch($object->id);
		return $reloaded;
	}

	/**
	 * Apply a VAT rate to all lines with the chosen base, as the cards do for "VAT for all lines".
	 *
	 * @param	Propal|Commande|Facture	$object			Document with its lines
	 * @param	float					$vat_rate		New VAT rate
	 * @param	string					$recalcbase		Base of the recalculation (see CommonObjectLine::getUnitPriceForRecalc())
	 * @param	int						$pricelevel		Price level
	 * @return	int										Number of lines whose product has no price to use
	 */
	private function applyVatForAllLines($object, $vat_rate, $recalcbase, $pricelevel = 1)
	{
		$nbnoproductprice = 0;
		foreach ($object->lines as $line) {
			$lineprice = $line->getUnitPriceForRecalc($recalcbase, $pricelevel);
			if ($lineprice['source'] == 'noproductprice') {
				$nbnoproductprice++;
			}
			if ($object instanceof Propal) {
				$result = $object->updateline($line->id, $lineprice['pu'], $line->qty, $line->remise_percent, $vat_rate, 0, 0, $line->desc, $lineprice['price_base_type'], $line->info_bits, $line->special_code, $line->fk_parent_line, 0, $line->fk_fournprice, $line->pa_ht, $line->label, $line->product_type, $line->date_start, $line->date_end, $line->array_options, $line->fk_unit, $lineprice['pu_devise']);
			} elseif ($object instanceof Commande) {
				$result = $object->updateline($line->id, $line->desc, $lineprice['pu'], $line->qty, $line->remise_percent, $vat_rate, 0, 0, $lineprice['price_base_type'], $line->info_bits, $line->date_start, $line->date_end, $line->product_type, $line->fk_parent_line, 0, $line->fk_fournprice, $line->pa_ht, $line->label, $line->special_code, $line->array_options, $line->fk_unit, $lineprice['pu_devise']);
			} else {
				$result = $object->updateline($line->id, $line->desc, $lineprice['pu'], $line->qty, $line->remise_percent, $line->date_start, $line->date_end, $vat_rate, 0, 0, $lineprice['price_base_type'], $line->info_bits, $line->product_type, $line->fk_parent_line, 0, $line->fk_fournprice, $line->pa_ht, $line->label, $line->special_code, $line->array_options, $line->situation_percent, $line->fk_unit, $lineprice['pu_devise']);
			}
			$this->assertGreaterThan(0, $result, get_class($object).' updateline '.$line->desc.': '.$object->error);
		}
		return $nbnoproductprice;
	}

	/**
	 * Assert the unit price excl. tax, unit price incl. tax as entered (0 when entered excl. tax) and total incl. tax of each line.
	 *
	 * @param	Propal|Commande|Facture		$object		Reloaded document
	 * @param	array<int,array{0:float,1:float,2:float}>	$expected	Per line: subprice, subprice_ttc, total_ttc
	 * @param	string						$tag		Message prefix
	 * @return	void
	 */
	private function assertLines($object, $expected, $tag)
	{
		$this->assertCount(count($expected), $object->lines, $tag.' number of lines');
		foreach ($object->lines as $k => $line) {
			$this->assertEquals($expected[$k][0], (float) $line->subprice, $tag.' line '.$k.' ('.$line->desc.') subprice');
			$this->assertEquals($expected[$k][1], (float) $line->subprice_ttc, $tag.' line '.$k.' ('.$line->desc.') subprice_ttc');
			$this->assertEquals($expected[$k][2], (float) $line->total_ttc, $tag.' line '.$k.' ('.$line->desc.') total_ttc');
		}
	}

	/**
	 * Without a choice, the lines are recalculated as they were entered: the free line entered
	 * incl. tax keeps its amount incl. tax, the other lines keep their unit price excl. tax.
	 *
	 * @return void
	 */
	public function testAsEnteredIsTheDefault()
	{
		$this->restoreGlobals();
		foreach ($this->documentClasses() as $classname => $module) {
			if (!isModEnabled($module)) {
				continue;
			}
			$object = $this->createDocument($classname);
			$this->applyVatForAllLines($object, 0, '');
			$this->assertLines($this->reload($object), array(array(100, 0, 100), array(36, 36, 36), array(30, 0, 30), array(25, 0, 25)), $classname.' as entered');
		}
	}

	/**
	 * Keep the unit price excl. tax or incl. tax of every line, whatever the way it was entered.
	 *
	 * @return void
	 */
	public function testKeepUnitPriceOfTheLine()
	{
		$this->restoreGlobals();
		foreach ($this->documentClasses() as $classname => $module) {
			if (!isModEnabled($module)) {
				continue;
			}
			$object = $this->createDocument($classname);
			$this->applyVatForAllLines($object, 0, 'HT');
			$this->assertLines($this->reload($object), array(array(100, 0, 100), array(30, 0, 30), array(30, 0, 30), array(25, 0, 25)), $classname.' keep excl. tax');

			$object = $this->createDocument($classname);
			$this->applyVatForAllLines($object, 0, 'TTC');
			$this->assertLines($this->reload($object), array(array(120, 120, 120), array(36, 36, 36), array(36, 36, 36), array(30, 30, 30)), $classname.' keep incl. tax');
		}
	}

	/**
	 * Take the price of the product, then come back with the same rate: a product line gets back
	 * its amounts, a line without product or whose product has no price keeps its own unit price.
	 *
	 * @return void
	 */
	public function testProductPriceAndBack()
	{
		$this->restoreGlobals();
		foreach ($this->documentClasses() as $classname => $module) {
			if (!isModEnabled($module)) {
				continue;
			}
			$object = $this->createDocument($classname);
			// The lines keep their amount incl. tax at 0%: the unit price excl. tax grows by 20%
			$this->applyVatForAllLines($object, 0, 'TTC');

			// Back to 20% from the product price excl. tax
			$nb = $this->applyVatForAllLines($this->reload($object), 20, 'PRODUCT_HT');
			$this->assertEquals(1, $nb, $classname.' one product without price');
			$this->assertLines($this->reload($object), array(array(100, 0, 120), array(36, 0, 43.2), array(36, 0, 43.2), array(30, 0, 36)), $classname.' back from product excl. tax');

			// 0% from the product price incl. tax: the product line keeps 120, the others their own price incl. tax
			$this->applyVatForAllLines($this->reload($object), 0, 'PRODUCT_TTC');
			$this->assertLines($this->reload($object), array(array(120, 120, 120), array(43.2, 43.2, 43.2), array(43.2, 43.2, 43.2), array(36, 36, 36)), $classname.' product incl. tax');
		}
	}

	/**
	 * With prices per customer segment, the price of the chosen level is used.
	 *
	 * @return void
	 */
	public function testProductPricePerLevel()
	{
		global $conf,$user,$db;
		$this->restoreGlobals();
		if (!isModEnabled('propal')) {
			$this->markTestSkipped('Module propal disabled');
			return;
		}

		$savmultiprices = getDolGlobalString('PRODUIT_MULTIPRICES');
		$savlimit = getDolGlobalString('PRODUIT_MULTIPRICES_LIMIT');
		$conf->global->PRODUIT_MULTIPRICES = 1;
		$conf->global->PRODUIT_MULTIPRICES_LIMIT = 2;

		$prod = new Product($db);
		$prod->ref = 'VATALLMP'.substr(uniqid(), -8);
		$prod->label = 'VAT for all lines product per level';
		$prod->type = 0;
		$prod->status = 1;
		$prod->price_base_type = 'HT';
		$prod->price = 100;
		$prod->tva_tx = 20;
		$prodid = $prod->create($user);
		$this->assertGreaterThan(0, $prodid, 'Create product per level: '.$prod->error);
		$this->assertGreaterThan(0, $prod->updatePrice(100, 'HT', $user, 20, 0, 1), 'Price level 1: '.$prod->error);
		$this->assertGreaterThan(0, $prod->updatePrice(96, 'TTC', $user, 20, 0, 2), 'Price level 2: '.$prod->error);

		$object = new Propal($db);
		$object->initAsSpecimen();
		$object->ref = '';	// A draft gets its provisional ref on creation
		$object->socid = self::$socid;
		$object->lines = array();
		$this->assertGreaterThan(0, $object->create($user), 'Proposal create: '.$object->error);
		$this->assertGreaterThan(0, $object->addline('Product per level', 100, 1, 20, 0, 0, $prodid, 0, 'HT', 0), 'Proposal addline: '.$object->error);

		$this->applyVatForAllLines($this->reload($object), 0, 'PRODUCT_HT', 2);
		$this->assertLines($this->reload($object), array(array(80, 0, 80)), 'Level 2 excl. tax');

		$this->applyVatForAllLines($this->reload($object), 0, 'PRODUCT_TTC', 2);
		$this->assertLines($this->reload($object), array(array(96, 96, 96)), 'Level 2 incl. tax');

		// A level above the limit is the last level
		$this->applyVatForAllLines($this->reload($object), 20, 'PRODUCT_HT', 9);
		$this->assertLines($this->reload($object), array(array(80, 0, 96)), 'Level above the limit');

		$this->applyVatForAllLines($this->reload($object), 20, 'PRODUCT_HT', 1);
		$this->assertLines($this->reload($object), array(array(100, 0, 120)), 'Back to level 1');

		$conf->global->PRODUIT_MULTIPRICES = $savmultiprices;
		$conf->global->PRODUIT_MULTIPRICES_LIMIT = $savlimit;
	}
}
