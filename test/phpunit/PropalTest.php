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
 * @phan-file-suppress PhanUndeclaredClass
 * @phan-file-suppress PhanUndeclaredExtendedClass
 * @phan-file-suppress PhanUndeclaredMethod
 * @phan-file-suppress PhanUndeclaredProperty
 * @phan-file-suppress PhanTypeMismatchReturn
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
		$product->ref = 'PHPUNIT-PACKAGING-'.dol_print_date(dol_now(), 'dayhourlog').'-'.mt_rand(100, 999);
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
	 * Option line is persisted with a real quantity (is_option=1, qty kept).
	 *
	 * @return void
	 */
	public function testPropalLineIsOptionPersistence()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$resultcreate = $propal->create($user);
		$this->assertGreaterThan(0, $resultcreate, 'Propal creation must succeed');

		// Option line with a real quantity (is_option = last argument)
		$lineid = $propal->addline('Option line', 100, 3, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 1);
		$this->assertGreaterThan(0, $lineid, 'addline with is_option=1 must succeed');

		$line = new PropaleLigne($db);
		$line->fetch($lineid);
		$this->assertEquals(1, (int) $line->is_option, 'is_option must be persisted and refetched');
		$this->assertEquals(3, (float) $line->qty, 'qty must stay real (not forced to 0)');
		$this->assertTrue($line->isOptionLine(), 'isOptionLine() must return true');

		print __METHOD__." lineid=".$lineid."\n";
	}

	/**
	 * Backward ABI compatibility: a legacy positional addline() call without is_option must keep working (default 0).
	 *
	 * @return void
	 */
	public function testPropalAddlineAbiCompat()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		$lineid = $propal->addline('Legacy call', 50, 1, 20);
		$this->assertGreaterThan(0, $lineid, 'Legacy addline call must succeed');

		$line = new PropaleLigne($db);
		$line->fetch($lineid);
		$this->assertEquals(0, (int) $line->is_option, 'is_option must default to 0 for legacy calls');

		print __METHOD__." lineid=".$lineid."\n";
	}

	/**
	 * updateline() must be able to toggle the is_option flag on an existing line, both ways.
	 *
	 * @return void
	 */
	public function testPropalUpdatelineIsOption()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		// Start as a normal line (is_option defaults to 0)
		$lineid = $propal->addline('Line to toggle', 100, 1, 20);
		$this->assertGreaterThan(0, $lineid, 'addline must succeed');

		// Toggle it to option via updateline (is_option = last argument)
		$resup = $propal->updateline($lineid, 100, 1, 0, 20, 0, 0, 'Line to toggle', 'HT', 0, 0, 0, 0, 0, 0, '', 0, '', '', array(), null, 0, 0, 0, 1);
		$this->assertGreaterThan(0, $resup, 'updateline with is_option=1 must succeed');
		$line = new PropaleLigne($db);
		$line->fetch($lineid);
		$this->assertEquals(1, (int) $line->is_option, 'is_option must be set to 1 after updateline');

		// Toggle it back to a normal line
		$resback = $propal->updateline($lineid, 100, 1, 0, 20, 0, 0, 'Line to toggle', 'HT', 0, 0, 0, 0, 0, 0, '', 0, '', '', array(), null, 0, 0, 0, 0);
		$this->assertGreaterThan(0, $resback, 'updateline with is_option=0 must succeed');
		$line2 = new PropaleLigne($db);
		$line2->fetch($lineid);
		$this->assertEquals(0, (int) $line2->is_option, 'is_option must be cleared back to 0 after updateline');

		print __METHOD__." lineid=".$lineid."\n";
	}

	/**
	 * updateline() called without is_option keeps the flag already stored on the line.
	 *
	 * @return void
	 */
	public function testPropalUpdatelineKeepsIsOptionWhenOmitted()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		$lineid = $propal->addline('Option line', 100, 2, 20);
		$this->assertGreaterThan(0, $lineid, 'addline must succeed');
		$propal->updateline($lineid, 100, 2, 0, 20, 0, 0, 'Option line', 'HT', 0, 0, 0, 0, 0, 0, '', 0, '', '', array(), null, 0, 0, 0, 1);

		$res = $propal->updateline($lineid, 100, 3, 10, 20, 0, 0, 'Option line', 'HT');
		$this->assertGreaterThan(0, $res, 'updateline without is_option must succeed');
		$line = new PropaleLigne($db);
		$line->fetch($lineid);
		$this->assertEquals(1, (int) $line->is_option, 'is_option must be kept when the argument is omitted');
		$this->assertEquals(3, (float) $line->qty, 'the other fields must still be updated');

		print __METHOD__." lineid=".$lineid."\n";
	}

	/**
	 * Option lines are excluded from the proposal totals computed by update_price().
	 *
	 * @return void
	 */
	public function testPropalTotalsExcludeOptions()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		// Normal line: 100 HT x 2 @ 20% => 200 HT / 40 VAT / 240 TTC
		$propal->addline('Normal', 100, 2, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 0);
		// Option line: 500 HT x 1, excluded from totals
		$propal->addline('Option', 500, 1, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 1);

		$propal->fetch($propal->id);

		$this->assertEquals(200, (float) $propal->total_ht, 'Option line must be excluded from total_ht');
		$this->assertEquals(40, (float) $propal->total_tva, 'Option VAT must be excluded from total_tva');
		$this->assertEquals(240, (float) $propal->total_ttc, 'Option line must be excluded from total_ttc');

		print __METHOD__." total_ht=".$propal->total_ht." total_ttc=".$propal->total_ttc."\n";
	}

	/**
	 * Legacy option lines (special_code=3, is_option=0) with a real quantity must also be excluded
	 * from the totals, so the standard total stays consistent with what the view/PDF render as "Option".
	 *
	 * @return void
	 */
	public function testPropalTotalsExcludeLegacyOptionCode()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		// Normal line: 100 HT
		$propal->addline('Normal', 100, 1, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 0);
		// Legacy option line: special_code=3 (14th arg), is_option=0 (last), real qty>0 — must be excluded
		$propal->addline('LegacyOption', 500, 2, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 3, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 0);

		$propal->fetch($propal->id);

		$this->assertEquals(100, (float) $propal->total_ht, 'Legacy special_code=3 line must be excluded from total_ht');

		print __METHOD__." total_ht=".$propal->total_ht."\n";
	}

	/**
	 * A currency rate change rewrites every line: it must not turn option lines into firm lines.
	 *
	 * @return void
	 */
	public function testPropalSetMulticurrencyRateKeepsIsOption()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		$propal->addline('Normal', 100, 1, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 0);
		$optionlineid = $propal->addline('Option', 500, 1, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 1);
		$this->assertGreaterThan(0, $optionlineid, 'addline of the option line must succeed');

		$propal->fetch($propal->id);
		$result = $propal->setMulticurrencyRate(2, 2);
		$this->assertGreaterThan(0, $result, 'setMulticurrencyRate must succeed');

		$line = new PropaleLigne($db);
		$line->fetch($optionlineid);
		$this->assertEquals(1, (int) $line->is_option, 'is_option must survive a currency rate change');

		$propal->fetch($propal->id);
		$this->assertEquals(100, (float) $propal->total_ht, 'The option line must stay excluded from total_ht');
	}

	/**
	 * ODT substitutions flag option lines and keep them out of the VAT by rate, as the PDF does.
	 *
	 * @return void
	 */
	public function testPropalOdtSubstitutionsOptionLine()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/propale/doc/doc_generic_proposal_odt.modules.php';

		$propal = new Propal($db);
		$propal->initAsSpecimen(array('tosell' => 1));
		$propal->lines = array();
		$propal->create($user);

		$propal->addline('Normal', 100, 2, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 0);
		$propal->addline('Option', 500, 1, 20, 0, 0, 0, 0, 'HT', 0, 0, 0, -1, 0, 0, 0, 0, '', '', '', array(), null, '', 0, 0, 0, 0, 1);
		$propal->fetch($propal->id);

		$odt = new doc_generic_proposal_odt($db);
		$flags = array();
		foreach ($propal->lines as $line) {
			$sub = $odt->get_substitutionarray_lines($line, $langs);
			$flags[$line->desc] = $sub['line_is_option'];
		}
		$this->assertSame(0, $flags['Normal'], 'Normal line must not be flagged as option');
		$this->assertSame(1, $flags['Option'], 'Option line must be flagged as option');

		$subobject = $odt->get_substitutionarray_object($propal, $langs);
		$this->assertEquals(40, (float) $subobject['object_total_vat'], 'Document VAT excludes the option line');
		$this->assertEquals(40, (float) $subobject['object_total_vat_20'], 'VAT by rate must match the document VAT');
	}
}
