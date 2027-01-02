<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Joachim Kueter		<git-jk@bloxera.com>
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
 *      \file       test/phpunit/FormTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.form.class.php';
require_once dirname(__FILE__).'/../../htdocs/product/class/product.class.php';
require_once dirname(__FILE__).'/../../htdocs/contact/class/contact.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

/**
 * Helper class for testing product option generation.
 */
class FormProductOptionTest extends Form
{
	/**
	 * Build a product option by exposing the protected helper for unit tests.
	 *
	 * @param stdClass $product Product row object
	 * @return array{0:string,1:array<string,mixed>}
	 */
	public function buildProductOption($product)
	{
		$option = '';
		$optionJson = array();

		$this->constructProductListOption($product, $option, $optionJson, 0, 0, 1, '', 1);

		return array($option, $optionJson);
	}
}


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FormTest extends CommonClassTest
{
	/**
	 * testSelectProduitsList
	 *
	 * @return int
	 */
	public function testSelectProduitsList()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Form($db);
		$result = $localobject->select_produits_list('', 'productid', '', 5, 0, '', 1, 2, 1);

		$this->assertEquals(5, count($result));
		print __METHOD__." count result=".count($result)."\n";

		$conf->global->ENTREPOT_EXTRA_STATUS = 1;

		// Exclude stock in warehouseinternal
		$result = $localobject->select_produits_list('', 'productid', '', 5, 0, '', 1, 2, 1, 0, '1', 0, '', 0, 'warehouseclosed,warehouseopen');
		$this->assertEquals(5, count($result));
		print __METHOD__." count result=".count($result)."\n";

		return $result;
	}

	/**
	 * testProductOptionUsesFullEscapedTextForSearch
	 *
	 * @return void
	 */
	public function testProductOptionUsesFullEscapedTextForSearch()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->PRODUCT_MAX_LENGTH_COMBO = 48;
		$conf->global->PRODUCT_SHOW_ORIGIN_IN_COMBO = 0;
		$conf->global->PRODUCT_SHOW_DIMENSIONS_IN_COMBO = 0;
		$conf->global->PRODUCT_USE_UNITS = 0;

		$form = new FormProductOptionTest($db);
		$product = (object) array(
			'rowid' => 123,
			'ref' => 'P00489',
			'label' => 'PVC Pipe 1/2" Standard Quality Professional Grade Heavy Duty Construction Tool for Industrial Use - KEYWORD',
			'label_translated' => '',
			'description' => '',
			'description_translated' => '',
			'barcode' => '',
			'fk_country' => 0,
			'fk_product_type' => Product::TYPE_PRODUCT,
			'duration' => '',
			'price_by_qty_rowid' => '',
		);

		$tmparray = $form->buildProductOption($product);
		$option = $tmparray[0];

		$htmlMatches = array();
		$textMatches = array();
		$this->assertSame(1, preg_match('/ data-html="([^"]+)"/', $option, $htmlMatches));
		$this->assertSame(1, preg_match('/>(.*)<\/option>/s', $option, $textMatches));

		$visibleText = html_entity_decode($htmlMatches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$searchText = html_entity_decode($textMatches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

		$this->assertStringContainsString('PVC Pipe 1/2" Standard Quality', $visibleText);
		$this->assertStringNotContainsString('KEYWORD', $visibleText);
		$this->assertStringContainsString('PVC Pipe 1/2" Standard Quality', $searchText);
		$this->assertStringContainsString('KEYWORD', $searchText);
	}

	/**
	 * testSelectKeepsInactiveSelection
	 *
	 * An inactive third party or contact must be hidden from the lists, except when it is
	 * the current selection: without it, saving an edit form would remove the link.
	 *
	 * @return void
	 */
	public function testSelectKeepsInactiveSelection()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();

		$uniq = 'zzinactive'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		$soc = new Societe($db);
		$soc->name = $uniq;
		$soc->status = 0;
		$this->assertGreaterThan(0, $soc->create($user), 'Failed to create test third party: '.$soc->error);

		$contact = new Contact($db);
		$contact->lastname = $uniq;
		$contact->socid = $soc->id;
		$contact->statut = 0;
		$this->assertGreaterThan(0, $contact->create($user), 'Failed to create test contact: '.$contact->error);
		$db->query("UPDATE ".MAIN_DB_PREFIX."societe SET status = 0 WHERE rowid = ".((int) $soc->id));
		$db->query("UPDATE ".MAIN_DB_PREFIX."socpeople SET statut = 0 WHERE rowid = ".((int) $contact->id));

		$conf->global->COMPANY_HIDE_INACTIVE_IN_COMBOBOX = 1;
		$conf->global->CONTACT_HIDE_INACTIVE_IN_COMBOBOX = 1;

		$form = new Form($db);
		$socoption = '<option value="'.$soc->id.'" selected';
		$contactoption = '<option value="'.$contact->id.'" selected';

		$this->assertStringNotContainsString('value="'.$soc->id.'"', $form->select_thirdparty_list('', 'socid', '', 1, 0, 1));
		$this->assertStringContainsString($socoption, $form->select_thirdparty_list($soc->id, 'socid', '', 1, 0, 1));
		$this->assertStringNotContainsString('value="'.$contact->id.'"', $form->selectcontacts($soc->id, '', 'contactid', 1, '', '', 0, '', 0, 0, 1));
		$this->assertStringContainsString($contactoption, $form->selectcontacts($soc->id, $contact->id, 'contactid', 1, '', '', 0, '', 0, 0, 1));

		// Same with several selected values
		$this->assertStringContainsString($socoption, $form->select_thirdparty_list(array(0, $soc->id), 'socid', '', 1, 0, 1, array(), '', 0, 0, '', '', true));
		$this->assertStringContainsString($contactoption, $form->selectcontacts($soc->id, array(0, $contact->id), 'contactid', 1, '', '', 0, '', 0, 0, 1, array(), '', '', true));

		// The other restrictions still apply to the current selection
		$this->assertStringNotContainsString('value="'.$soc->id.'"', $form->select_thirdparty_list($soc->id, 'socid', '(s.rowid:!=:'.$soc->id.')', 1, 0, 1));
		$this->assertStringNotContainsString('value="'.$soc->id.'"', $form->select_thirdparty_list($soc->id, 'socid', '', 1, 0, 1, array(), '', 0, 0, '', '', false, array($soc->id)));
		$this->assertStringNotContainsString('value="'.$contact->id.'"', $form->selectcontacts($soc->id, $contact->id, 'contactid', 1, '', '', 0, '', 0, 0, 1, array(), '', '', false, 0, '(sp.rowid:!=:'.$contact->id.')'));

		unset($conf->global->COMPANY_HIDE_INACTIVE_IN_COMBOBOX, $conf->global->CONTACT_HIDE_INACTIVE_IN_COMBOBOX);
		$db->rollback();
	}

	/**
	 * testSelectDolusersFilterKey
	 *
	 * select_dolusers() must restrict the returned users to those whose
	 * firstname, lastname or login matches the $filterkey search string
	 * (used by the user/ajax/users.php autocomplete endpoint).
	 *
	 * @return void
	 */
	public function testSelectDolusersFilterKey()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();

		$uniq = 'zttestselusr'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		$tmpuser = new User($db);
		$tmpuser->lastname = 'Zorglub'.$uniq;
		$tmpuser->firstname = 'Filterkey';
		$tmpuser->login = $uniq;
		$tmpuser->email = $uniq.'@example.com';
		$resultcreate = $tmpuser->create($user);
		$this->assertGreaterThan(0, $resultcreate, 'Failed to create test user: '.$tmpuser->error);

		$form = new Form($db);

		// A matching key returns the user
		$match = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, $uniq);
		$this->assertIsArray($match);
		$this->assertArrayHasKey($tmpuser->id, $match, 'select_dolusers did not return the user matching the filterkey');

		// A non-matching key does not return the user
		$nomatch = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, 'nobodyxyz'.$uniq);
		$this->assertIsArray($nomatch);
		$this->assertArrayNotHasKey($tmpuser->id, $nomatch, 'select_dolusers ignored the filterkey and returned a non-matching user');

		$db->rollback();
	}

	/**
	 * testSelectDolusersLimit
	 *
	 * select_dolusers() must cap the number of returned users to the $limit
	 * argument (used by the user/ajax/users.php endpoint in "infinite list" mode).
	 *
	 * @return void
	 */
	public function testSelectDolusersLimit()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();

		$uniq = 'zttestlimusr'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		for ($i = 1; $i <= 3; $i++) {
			$tmpuser = new User($db);
			$tmpuser->lastname = 'Limit'.$i.$uniq;
			$tmpuser->firstname = 'User';
			$tmpuser->login = $uniq.$i;
			$tmpuser->email = $uniq.$i.'@example.com';
			$this->assertGreaterThan(0, $tmpuser->create($user), 'Failed to create test user: '.$tmpuser->error);
		}

		$form = new Form($db);

		// Without limit: the 3 users match the filterkey
		$all = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, $uniq, 0);
		$this->assertIsArray($all);
		$this->assertGreaterThanOrEqual(3, count($all), 'Expected at least the 3 created users without a limit');

		// With limit=2: at most 2 rows are returned
		$limited = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, $uniq, 2);
		$this->assertIsArray($limited);
		$this->assertLessThanOrEqual(2, count($limited), 'select_dolusers did not honour the $limit argument');

		$db->rollback();
	}

	/**
	 * testSelectDolusersMultipleSearchToSelect
	 *
	 * When USER_USE_SEARCH_TO_SELECT is enabled, select_dolusers() in multiple
	 * mode must render an ajax select2 bound to user/ajax/users.php with only
	 * the preselected users as <option>, instead of loading the whole llx_user
	 * table. With the constant unset it must keep the full-list <select multiple>.
	 *
	 * @return void
	 */
	public function testSelectDolusersMultipleSearchToSelect()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;

		$db->begin();

		$uniq = 'zttestmulusr'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		$user1 = new User($db);
		$user1->lastname = 'Selected'.$uniq;
		$user1->firstname = 'User';
		$user1->login = $uniq.'a';
		$user1->email = $uniq.'a@example.com';
		$this->assertGreaterThan(0, $user1->create($user), 'Failed to create test user: '.$user1->error);

		$user2 = new User($db);
		$user2->lastname = 'NotSelected'.$uniq;
		$user2->firstname = 'User';
		$user2->login = $uniq.'b';
		$user2->email = $uniq.'b@example.com';
		$this->assertGreaterThan(0, $user2->create($user), 'Failed to create test user: '.$user2->error);

		$form = new Form($db);

		// Ajax "search to select" mode ON
		$conf->global->USER_USE_SEARCH_TO_SELECT = 2;
		$out = $form->select_dolusers(array($user1->id), 'commercial', 0, null, 0, '', '', '0', 0, 0, '', 0, '', 'morecss', 1, 0, true);
		$this->assertIsString($out);
		$this->assertStringContainsString('name="commercial[]"', $out, 'multiple mode must add [] to the element name');
		$this->assertStringContainsString('multiple', $out, 'multiple attribute must be present');
		$this->assertStringContainsString('user/ajax/users.php', $out, 'multiple + search-to-select must bind select2 to the ajax endpoint');
		$this->assertStringContainsString('<option value="'.$user1->id.'"', $out, 'the preselected user must be rendered as an <option>');
		$this->assertStringNotContainsString('<option value="'.$user2->id.'"', $out, 'the full user list must not be rendered in ajax mode');

		// Ajax "search to select" mode OFF -> full list
		unset($conf->global->USER_USE_SEARCH_TO_SELECT);
		$outfull = $form->select_dolusers(array($user1->id), 'commercial', 0, null, 0, '', '', '0', 0, 0, '', 0, '', 'morecss', 1, 0, true);
		$this->assertIsString($outfull);
		$this->assertStringNotContainsString('user/ajax/users.php', $outfull, 'without the constant the ajax endpoint must not be used');
		$this->assertStringContainsString('<option value="'.$user2->id.'"', $outfull, 'without the constant the full user list must be rendered');

		$db->rollback();
	}

	/**
	 * testUserComboMorefilterAllowlist
	 *
	 * Only the known-safe expressions of Form::$user_combo_allowed_morefilters may be
	 * forwarded to the user/ajax/users.php endpoint; any other $morefilter is rejected.
	 *
	 * @return void
	 */
	public function testUserComboMorefilterAllowlist()
	{
		$this->assertTrue(Form::isUserComboMorefilterAllowed('u.statut:=:1'));
		$this->assertTrue(Form::isUserComboMorefilterAllowed('(statut:=:1)'));
		$this->assertTrue(Form::isUserComboMorefilterAllowed('employee:=:1'));
		$this->assertTrue(Form::isUserComboMorefilterAllowed('(admin:=:1) AND (statut:=:1)'));
		// surrounding whitespace is tolerated
		$this->assertTrue(Form::isUserComboMorefilterAllowed('  employee:=:1  '));

		$this->assertFalse(Form::isUserComboMorefilterAllowed(''));
		$this->assertFalse(Form::isUserComboMorefilterAllowed('(rowid:=:1) OR (1=1)'));
		$this->assertFalse(Form::isUserComboMorefilterAllowed('employee:=:1 OR 1=1'));
		$this->assertFalse(Form::isUserComboMorefilterAllowed('(pass_crypted:like:%)'));
	}

	/**
	 * testSelectDolusersAjaxMorefilterForwarded
	 *
	 * In "search to select" mode, an allow-listed $morefilter is forwarded to the ajax
	 * endpoint URL; a non allow-listed one is dropped (not exposed in the page).
	 *
	 * @return void
	 */
	public function testSelectDolusersAjaxMorefilterForwarded()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->USER_USE_SEARCH_TO_SELECT = 2;

		$form = new Form($db);

		// Allow-listed morefilter -> present in the ajax URL
		$out = $form->select_dolusers('', 'userid', 0, null, 0, '', '', '0', 0, 0, 'employee:=:1', 0, '', '', 0, 0, false);
		$this->assertIsString($out);
		$this->assertStringContainsString('user/ajax/users.php', $out);
		$this->assertStringContainsString('morefilter='.urlencode('employee:=:1'), $out, 'an allow-listed morefilter must be forwarded to the ajax endpoint');

		// Arbitrary morefilter -> never forwarded
		$outbad = $form->select_dolusers('', 'userid', 0, null, 0, '', '', '0', 0, 0, '(rowid:=:1) OR (1=1)', 0, '', '', 0, 0, false);
		$this->assertIsString($outbad);
		$this->assertStringNotContainsString('morefilter=', $outbad, 'a non allow-listed morefilter must not be exposed in the page');

		unset($conf->global->USER_USE_SEARCH_TO_SELECT);
	}

	/**
	 * testSelectDolusersLimitOffset
	 *
	 * select_dolusers() must offset the result set by the $limitoffset argument, so the
	 * user/ajax/users.php endpoint can page through the list (select2 infinite scroll).
	 *
	 * @return void
	 */
	public function testSelectDolusersLimitOffset()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();

		$uniq = 'zttestoffusr'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		for ($i = 1; $i <= 3; $i++) {
			$tmpuser = new User($db);
			$tmpuser->lastname = 'Offset'.$i.$uniq;
			$tmpuser->firstname = 'User';
			$tmpuser->login = $uniq.$i;
			$tmpuser->email = $uniq.$i.'@example.com';
			$this->assertGreaterThan(0, $tmpuser->create($user), 'Failed to create test user: '.$tmpuser->error);
		}

		$form = new Form($db);

		// Page 1: first 2 rows
		$page1 = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, $uniq, 2, 0);
		// Page 2: same limit, offset by 2
		$page2 = $form->select_dolusers(-1, 'userid', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 2, false, 0, $uniq, 2, 2);

		$this->assertIsArray($page1);
		$this->assertIsArray($page2);
		$this->assertLessThanOrEqual(2, count($page1));
		$this->assertNotEmpty($page2, 'the offset page must still return the remaining user(s)');
		$this->assertEmpty(array_intersect(array_keys($page1), array_keys($page2)), 'offset page must not repeat rows from page 1');

		$db->rollback();
	}

	/**
	 * testSelectDolusersAjaxMultiplePagination
	 *
	 * The multiple "search to select" combo must let select2 page through the endpoint:
	 * the data callback sends the page number and processResults reports whether more
	 * rows are available.
	 *
	 * @return void
	 */
	public function testSelectDolusersAjaxMultiplePagination()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->USER_USE_SEARCH_TO_SELECT = 'infinite';

		$form = new Form($db);
		$out = $form->select_dolusers(array(), 'commercial', 0, null, 0, '', '', '0', 0, 0, '', 0, '', 'morecss', 1, 0, true);

		$this->assertIsString($out);
		$this->assertStringContainsString('d.page = params.page', $out, 'the ajax data callback must forward the select2 page number');
		$this->assertStringContainsString('pagination: { more:', $out, 'processResults must tell select2 whether more rows are available');

		unset($conf->global->USER_USE_SEARCH_TO_SELECT);
	}

	/**
	 * testSelectDolusersSingleSearchToSelectUsesSelect2Pagination
	 *
	 * The single-select "search to select" combo must use select2 bound to
	 * user/ajax/users.php with the same page/pagination.more wiring as the multiple
	 * combo, instead of the old jQuery UI ajax_autocompleter() (which has no
	 * pagination concept and caps "infinite list" mode at the first page forever).
	 *
	 * @return void
	 */
	public function testSelectDolusersSingleSearchToSelectUsesSelect2Pagination()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->USER_USE_SEARCH_TO_SELECT = 'infinite';

		$form = new Form($db);
		$out = $form->select_dolusers(-1, 'fk_user_assign', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 0, false);

		$this->assertIsString($out);
		$this->assertStringContainsString('user/ajax/users.php', $out, 'single select-to-select must bind select2 to the ajax endpoint');
		$this->assertStringContainsString('.select2({', $out, 'single select-to-select must use select2, not the old jQuery UI autocomplete');
		$this->assertStringContainsString('d.page = params.page', $out, 'the ajax data callback must forward the select2 page number');
		$this->assertStringContainsString('pagination: { more:', $out, 'processResults must tell select2 whether more rows are available');
		$this->assertStringContainsString('<select', $out, 'single select-to-select must render a <select> element');
		$this->assertStringNotContainsString('multiple', $out, 'single select-to-select must not render the multiple attribute');
		$this->assertStringNotContainsString('ui-autocomplete', $out, 'the old jQuery UI autocomplete markup must be gone');

		unset($conf->global->USER_USE_SEARCH_TO_SELECT);
	}

	/**
	 * testSelectDolusersSingleSearchToSelectPreselectedOption
	 *
	 * The single-select "search to select" combo must render the preselected user as
	 * an <option selected> of the select2-backed <select>, like the multiple combo does
	 * for its preselected users.
	 *
	 * @return void
	 */
	public function testSelectDolusersSingleSearchToSelectPreselectedOption()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->USER_USE_SEARCH_TO_SELECT = 'infinite';

		$db->begin();

		$uniq = 'zttestpreselusr'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		$tmpuser = new User($db);
		$tmpuser->lastname = 'Preselected'.$uniq;
		$tmpuser->firstname = 'User';
		$tmpuser->login = $uniq;
		$tmpuser->email = $uniq.'@example.com';
		$this->assertGreaterThan(0, $tmpuser->create($user), 'Failed to create test user: '.$tmpuser->error);

		$form = new Form($db);
		$out = $form->select_dolusers($tmpuser->id, 'fk_user_assign', 0, null, 0, '', '', '', 0, 0, '', 0, '', '', 0, 0, false);

		$this->assertIsString($out);
		$this->assertStringContainsString('<option value="'.$tmpuser->id.'" selected>', $out, 'the preselected user must be rendered as a selected <option>');

		unset($conf->global->USER_USE_SEARCH_TO_SELECT);
		$db->rollback();
	}

	/**
	 * testSelectcontactsLimitOffset
	 *
	 * selectcontacts() must cap the number of returned contacts to the $limit argument and
	 * offset the result set by $limitoffset, so the contact/ajax/contact.php endpoint can page
	 * through the list (select2 infinite scroll), the same way select_dolusers() already does.
	 *
	 * @return void
	 */
	public function testSelectcontactsLimitOffset()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$db->begin();

		$uniq = 'zttestctclim'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		for ($i = 1; $i <= 3; $i++) {
			$tmpcontact = new Contact($db);
			$tmpcontact->lastname = $uniq.'Limit'.$i;
			$tmpcontact->firstname = 'Contact';
			$tmpcontact->statut = 1;
			$this->assertGreaterThan(0, $tmpcontact->create($user), 'Failed to create test contact: '.$tmpcontact->error);
		}

		$form = new Form($db);
		$filter = "(lastname:like:'".$uniq."%')";

		// Without limit: the 3 contacts match the filter
		$all = $form->selectcontacts(0, array(), 'contactid', 0, '', '', 0, '', 2, 0, 0, array(), '', '', false, 0, $filter);
		$this->assertIsArray($all);
		$this->assertGreaterThanOrEqual(3, count($all), 'Expected at least the 3 created contacts without a limit');

		// With limit=2: at most 2 rows are returned
		$limited = $form->selectcontacts(0, array(), 'contactid', 0, '', '', 0, '', 2, 0, 0, array(), '', '', false, 0, $filter, 2);
		$this->assertIsArray($limited);
		$this->assertLessThanOrEqual(2, count($limited), 'selectcontacts did not honour the $limit argument');

		// Page 2 (offset 2): must still return the remaining contact(s), without repeating page 1's rows
		$page2 = $form->selectcontacts(0, array(), 'contactid', 0, '', '', 0, '', 2, 0, 0, array(), '', '', false, 0, $filter, 2, 2);
		$this->assertIsArray($page2);
		$this->assertNotEmpty($page2, 'the offset page must still return the remaining contact(s)');
		$this->assertEmpty(
			array_intersect(array_column($limited, 'key'), array_column($page2, 'key')),
			'offset page must not repeat rows from page 1'
		);

		$db->rollback();
	}

	/**
	 * testSelectContactSingleSearchToSelectUsesSelect2Pagination
	 *
	 * Like select_dolusers(), select_contact()'s single-select "search to select" combo must use
	 * select2 bound to contact/ajax/contact.php with page/pagination.more wiring, instead of the
	 * old jQuery UI ajax_autocompleter() which has no pagination concept.
	 *
	 * @return void
	 */
	public function testSelectContactSingleSearchToSelectUsesSelect2Pagination()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->CONTACT_USE_SEARCH_TO_SELECT = 'infinite';

		$form = new Form($db);
		// socid=0 (no thirdparty scoping) so $nokeyifsocid never disables ajax mode
		$out = $form->select_contact(0, '', 'contactid');

		$this->assertIsString($out);
		$this->assertStringContainsString('contact/ajax/contact.php', $out, 'single select-to-select must bind select2 to the ajax endpoint');
		$this->assertStringContainsString('.select2({', $out, 'single select-to-select must use select2, not the old jQuery UI autocomplete');
		$this->assertStringContainsString('d.page = params.page', $out, 'the ajax data callback must forward the select2 page number');
		$this->assertStringContainsString('pagination: { more:', $out, 'processResults must tell select2 whether more rows are available');
		$this->assertStringNotContainsString('ui-autocomplete', $out, 'the old jQuery UI autocomplete markup must be gone');

		unset($conf->global->CONTACT_USE_SEARCH_TO_SELECT);
	}

	/**
	 * testSelectContactMultipleSearchToSelect
	 *
	 * When CONTACT_USE_SEARCH_TO_SELECT is enabled, select_contact() in multiple mode must render
	 * an ajax select2 bound to contact/ajax/contact.php with only the preselected contacts as
	 * <option>, instead of loading the whole contact list - mirroring select_dolusers($multiple=true).
	 *
	 * @return void
	 */
	public function testSelectContactMultipleSearchToSelect()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;

		$db->begin();

		$uniq = 'zttestctcmul'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		$contact1 = new Contact($db);
		$contact1->lastname = 'Selected'.$uniq;
		$contact1->firstname = 'Contact';
		$contact1->statut = 1;
		$this->assertGreaterThan(0, $contact1->create($user), 'Failed to create test contact: '.$contact1->error);

		$contact2 = new Contact($db);
		$contact2->lastname = 'NotSelected'.$uniq;
		$contact2->firstname = 'Contact';
		$contact2->statut = 1;
		$this->assertGreaterThan(0, $contact2->create($user), 'Failed to create test contact: '.$contact2->error);

		$form = new Form($db);

		// Ajax "search to select" mode ON
		$conf->global->CONTACT_USE_SEARCH_TO_SELECT = 2;
		$out = $form->select_contact(0, array($contact1->id), 'socpeopleassigned', 0, '', '', 0, '', false, 0, 0, array(), '', '', '', '', true);
		$this->assertIsString($out);
		$this->assertStringContainsString('name="socpeopleassigned[]"', $out, 'multiple mode must add [] to the element name');
		$this->assertStringContainsString('multiple', $out, 'multiple attribute must be present');
		$this->assertStringContainsString('contact/ajax/contact.php', $out, 'multiple + search-to-select must bind select2 to the ajax endpoint');
		$this->assertStringContainsString('<option value="'.$contact1->id.'"', $out, 'the preselected contact must be rendered as an <option>');
		$this->assertStringNotContainsString('<option value="'.$contact2->id.'"', $out, 'the full contact list must not be rendered in ajax mode');

		// Ajax "search to select" mode OFF -> full list
		unset($conf->global->CONTACT_USE_SEARCH_TO_SELECT);
		$outfull = $form->select_contact(0, array($contact1->id), 'socpeopleassigned', 0, '', '', 0, '', false, 0, 0, array(), '', '', '', '', true);
		$this->assertIsString($outfull);
		$this->assertStringNotContainsString('contact/ajax/contact.php', $outfull, 'without the constant the ajax endpoint must not be used');
		$this->assertStringContainsString('<option value="'.$contact2->id.'"', $outfull, 'without the constant the full contact list must be rendered');

		$db->rollback();
	}

	/**
	 * testSelectContactAjaxMultiplePagination
	 *
	 * The multiple contact "search to select" combo must let select2 page through the endpoint,
	 * like select_dolusers($multiple=true) already does.
	 *
	 * @return void
	 */
	public function testSelectContactAjaxMultiplePagination()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->use_javascript_ajax = 1;
		$conf->global->CONTACT_USE_SEARCH_TO_SELECT = 'infinite';

		$form = new Form($db);
		$out = $form->select_contact(0, array(), 'socpeopleassigned', 0, '', '', 0, '', false, 0, 0, array(), '', '', '', '', true);

		$this->assertIsString($out);
		$this->assertStringContainsString('d.page = params.page', $out, 'the ajax data callback must forward the select2 page number');
		$this->assertStringContainsString('pagination: { more:', $out, 'processResults must tell select2 whether more rows are available');

		unset($conf->global->CONTACT_USE_SEARCH_TO_SELECT);
	}

	/**
	 * Check filtering, option keys and selection with shared, sales and purchase VAT rates.
	 *
	 * @param int|string|null $typevat Requested VAT type, null to omit the argument
	 * @param int $mode Option key mode
	 * @param bool $optionsonly Return only options
	 * @param int[] $expectedids Expected VAT row IDs
	 * @return void
	 * @dataProvider loadTvaProvider
	 */
	public function testLoadTvaTypes($typevat, $mode, $optionsonly, $expectedids)
	{
		global $mysoc;

		$form = $this->createVatForm();
		$cache = $form->cache_vatrates;
		$seller = clone $mysoc;
		$seller->country_code = 'CH';
		$seller->tva_assuj = 1;
		$selectedcode = ($typevat == 2 ? 'IPMat' : 'TVADueOPT');
		if ($typevat === null) {
			$html = $form->load_tva('tva_tx', '8.1 ('.$selectedcode.')', $seller, null, 0, 0, 1, $optionsonly, $mode);
		} else {
			$html = $form->load_tva('tva_tx', '8.1 ('.$selectedcode.')', $seller, null, 0, 0, 1, $optionsonly, $mode, $typevat);
		}

		$document = new DOMDocument();
		$document->loadHTML($html);
		$actualkeys = array();
		$selectedkeys = array();
		foreach ($document->getElementsByTagName('option') as $option) {
			$actualkeys[] = $option->getAttribute('value');
			if ($option->hasAttribute('selected')) {
				$selectedkeys[] = $option->getAttribute('value');
			}
		}
		$expectedkeys = array();
		$expectedselected = '';
		foreach ($expectedids as $id) {
			$rate = $cache[$id];
			$key = ($mode < 0 ? (string) $id : $rate['txtva'].($rate['nprtva'] ? '*' : '').($mode > 0 && $rate['code'] ? ' ('.$rate['code'].')' : ''));
			$expectedkeys[] = $key;
			if ($rate['code'] == $selectedcode) {
				$expectedselected = $key;
			}
		}
		$this->assertSame($expectedkeys, $actualkeys);
		$this->assertSame(array($expectedselected), $selectedkeys);
		$this->assertSame(count($expectedids), $form->num);
		$this->assertSame($optionsonly ? 0 : 1, $document->getElementsByTagName('select')->length);
		$this->assertSame($cache, $form->cache_vatrates);
	}

	/**
	 * Provide all supported VAT types and rendering modes, including an omitted type.
	 *
	 * @return array<string,array{0:int|string|null,1:int,2:bool,3:int[]}>
	 */
	public function loadTvaProvider()
	{
		$cases = array();
		foreach (array('default' => null, 'all' => 0, 'string-zero' => '0', 'sales' => 1, 'purchases' => 2) as $name => $typevat) {
			$ids = ($typevat == 1 ? array(1, 2, 3, 4) : ($typevat == 2 ? array(1, 2, 5, 6) : array(1, 2, 3, 4, 5, 6)));
			foreach (array(0, 1, -1) as $mode) {
				foreach (array(false, true) as $optionsonly) {
					$cases[$name.'-'.$mode.'-'.(int) $optionsonly] = array($typevat, $mode, $optionsonly, $ids);
				}
			}
		}
		return $cases;
	}

	/**
	 * Switching VAT types on the same Form must not discard cached rates.
	 *
	 * @return void
	 */
	public function testLoadTvaReusesAllCachedTypes()
	{
		$form = $this->createVatForm();
		$cache = $form->cache_vatrates;
		foreach (array(1 => 4, 2 => 4, 0 => 6) as $typevat => $count) {
			$html = $form->load_tva('tva_tx', '0', null, null, 0, 0, '', true, 1, $typevat);
			$this->assertSame($count, substr_count($html, '<option '));
			$this->assertSame($count, $form->num);
			$this->assertSame($cache, $form->cache_vatrates);
		}
	}

	/**
	 * A dictionary containing only shared rates must behave identically for every type.
	 *
	 * @return void
	 */
	public function testLoadTvaSharedRates()
	{
		$form = $this->createVatForm();
		$form->cache_vatrates = array_slice($form->cache_vatrates, 0, 2, true);
		$expected = $form->load_tva('tva_tx', '0', null, null, 0, 0, '', true, 1);
		foreach (array(0, 1, 2) as $typevat) {
			$this->assertSame($expected, $form->load_tva('tva_tx', '0', null, null, 0, 0, '', true, 1, $typevat));
		}
	}

	/**
	 * Shared non-recoverable VAT must remain selectable by its numeric rate and NPR flag.
	 *
	 * @return void
	 */
	public function testLoadTvaSharedNonRecoverableSelection()
	{
		$form = $this->createVatForm();
		foreach (array(0, 1, 2) as $typevat) {
			$html = $form->load_tva('tva_tx', '2.6', null, null, 0, 1, '', true, 1, $typevat);
			$document = new DOMDocument();
			$document->loadHTML($html);
			$xpath = new DOMXPath($document);
			$selected = $xpath->query('//option[@selected]');
			$this->assertSame(1, $selected->length);
			$this->assertSame('2.6*', $selected->item(0)->getAttribute('value'));
		}
	}

	/**
	 * Sellers not subject to VAT must still be restricted to a disabled zero-rate select.
	 *
	 * @return void
	 */
	public function testLoadTvaSellerNotSubjectToVat()
	{
		global $conf, $mysoc;

		$savedconf = $conf;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->global->EXPENSEREPORT_OVERRIDE_VAT = 0;
		$seller = clone $mysoc;
		$seller->country_code = 'CH';
		$seller->tva_assuj = 0;
		$form = $this->createVatForm();
		try {
			foreach (array(0, 1, 2) as $typevat) {
				$html = $form->load_tva('tva_tx', '0', $seller, null, 0, 0, '', false, 1, $typevat);
				$document = new DOMDocument();
				$document->loadHTML($html);
				$this->assertTrue($document->getElementsByTagName('select')->item(0)->hasAttribute('disabled'));
				$this->assertSame(1, $document->getElementsByTagName('option')->length);
				$this->assertSame('0', $document->getElementsByTagName('option')->item(0)->getAttribute('value'));
			}
		} finally {
			$conf = $savedconf;
		}
	}

	/**
	 * testFormMailTemplateTranslatedInRecipientLanguage
	 *
	 * The language keys of the subject and of the body of an email template are translated in the language of the recipient,
	 * also the keys of main.lang and of the language files of the documents.
	 *
	 * @return void
	 */
	public function testFormMailTemplateTranslatedInRecipientLanguage()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
		$savmultilangs = getDolGlobalString('MAIN_MULTILANGS');
		$conf->global->MAIN_MULTILANGS = 1;
		$db->query("INSERT INTO ".$db->prefix()."c_email_templates (entity, module, type_template, lang, private, label, position, active, topic, content) VALUES (".((int) $conf->entity).", 'facture', 'facture_send', 'en_US', 0, 'TestFormMailLangs', 1, 1, '__(RemainderToPay)__ (__(DateDue)__)', '__(DateDue)__ - __(RemainderToPay)__')");
		$id = $db->last_insert_id($db->prefix()."c_email_templates");

		$formmail = new FormMail($db);
		$formmail->param['models'] = 'facture_send';
		$formmail->param['models_id'] = $id;
		$formmail->param['langsmodels'] = 'en_US';
		$formmail->param['returnurl'] = '';
		$html = $formmail->get_form();

		$conf->global->MAIN_MULTILANGS = $savmultilangs;
		$db->query("DELETE FROM ".$db->prefix()."c_email_templates WHERE rowid = ".((int) $id));

		$this->assertStringContainsString('value="Remaining unpaid (Due date)"', $html, 'Subject');
		$this->assertStringContainsString('Due date - Remaining unpaid', $html, 'Body');
	}

	/**
	 * testFormconfirmCloseButtonBehavesLikeNo
	 *
	 * With useajax=2, the button No reloads the page with confirm=no. Closing the dialog with the close
	 * button of the title bar must do the same, otherwise the page stays on action=xxx (that may hide
	 * the action buttons). With useajax=1, the button No only closes the dialog, so nothing is added.
	 *
	 * @return void
	 */
	public function testFormconfirmCloseButtonBehavesLikeNo()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savajax = $conf->use_javascript_ajax;
		$savjmobile = $conf->dol_use_jmobile;
		$conf->use_javascript_ajax = 1;
		$conf->dol_use_jmobile = 0;
		$savlayout = $conf->browser->layout ?? null;
		$conf->browser->layout = 'classic';

		$form = new Form($db);
		$html2 = $form->formconfirm('card.php?facid=1', 'Title', 'Question', 'confirm_valid', '', 'yes', 2);
		$html1 = $form->formconfirm('card.php?facid=1', 'Title', 'Question', 'confirm_valid', '', 'yes', 1);
		$htmlbutton = $form->formconfirm('card.php?facid=1', 'Title', 'Question', 'confirm_valid', '', 'yes', 'mybutton');

		$conf->use_javascript_ajax = $savajax;
		$conf->dol_use_jmobile = $savjmobile;
		$conf->browser->layout = $savlayout;

		// useajax=2: the close of the dialog without a choice triggers the button No, that jumps to pageno
		$this->assertStringContainsString("var pageno='card.php?facid=1&action=confirm_valid&confirm=no';", $html2);
		$this->assertStringContainsString('beforeClose: function() {', $html2);
		$this->assertStringContainsString('if ($(this).data("formconfirmchoicedone")) {', $html2);
		$this->assertStringContainsString('.find(".ui-dialog-buttonpane button").eq(1).trigger("click");', $html2);
		// Each button sets the flag before it closes the dialog, so it is not handled as a close without choice
		$this->assertSame(substr_count($html2, '$(this).dialog("close");'), substr_count($html2, '$(this).data("formconfirmchoicedone", 1);'));
		$this->assertSame(2, substr_count($html2, '$(this).data("formconfirmchoicedone", 1);'));

		// useajax=1 or a button name: the button No does not reload the page, so the close is unchanged
		$this->assertStringNotContainsString('beforeClose', $html1);
		$this->assertStringNotContainsString('beforeClose', $htmlbutton);
	}

	/**
	 * Build a populated cache without changing the VAT dictionary in the database.
	 *
	 * @return Form
	 */
	private function createVatForm()
	{
		$form = new Form($this->savdb);
		foreach (array(array('0', '0', '', 0), array('0', '2.6', '', 1), array('1', '8.1', 'TVADue', 0), array('1', '8.1', 'TVADueOPT', 0), array('2', '8.1', 'IPInv', 0), array('2', '8.1', 'IPMat', 0)) as $index => $rate) {
			$id = $index + 1;
			$label = $rate[1].'%'.($rate[2] ? ' ('.$rate[2].')' : '');
			$form->cache_vatrates[$id] = array('rowid' => $id, 'type_vat' => $rate[0], 'txtva' => $rate[1], 'code' => $rate[2], 'nprtva' => $rate[3], 'label' => $label, 'labelpositiverates' => $label);
		}
		return $form;
	}

	/**
	 * testGetMulticurrencyCreditsInfo
	 *
	 * The label shows the total per currency of the available credits, with the rate only when it is the same for all of them.
	 * It is empty without the option MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS.
	 *
	 * @return void
	 */
	public function testGetMulticurrencyCreditsInfo()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$savoption = getDolGlobalString('MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS');
		$conf->modules['multicurrency'] = 'multicurrency';

		$soc = new Societe($db);
		$soc->name = "FormTest Multicurrency credits";
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		$form = new Form($db);
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;
		$this->assertSame('', $form->getMulticurrencyCreditsInfo($socid), 'No credit');

		// array(discount type, amount in company currency, currency, rate, amount in currency, expected amount shown, expected rate shown)
		$cases = array(
			array(DiscountAbsolute::TYPE_CUSTOMER, 100, '', 1, 100, '', ''),				// Not in a foreign currency: not shown
			array(DiscountAbsolute::TYPE_CUSTOMER, 100, 'USD', 1.25, 125, 125, '1.25'),
			array(DiscountAbsolute::TYPE_CUSTOMER, 200, 'USD', 1.25, 250, 375, '1.25'),		// Same rate: still shown
			array(DiscountAbsolute::TYPE_CUSTOMER, 100, 'USD', 1.5, 150, 525, ''),			// Another rate: only the total is shown
			array(DiscountAbsolute::TYPE_SUPPLIER, 100, 'USD', 1.75, 175, 175, '1.75'),		// Supplier credits are counted apart
		);
		foreach ($cases as $index => $case) {
			$discount = new DiscountAbsolute($db);
			$discount->socid = $socid;
			$discount->discount_type = $case[0];
			$discount->description = 'Credit '.$index;
			$discount->amount_ht = $case[1];
			$discount->amount_tva = 0;
			$discount->amount_ttc = $case[1];
			$discount->multicurrency_code = $case[2];
			$discount->multicurrency_tx = $case[3];
			$discount->multicurrency_amount_ht = $case[4];
			$discount->multicurrency_amount_ttc = $case[4];
			$this->assertGreaterThan(0, $discount->create($user), (string) $discount->error);

			$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;
			$html = $form->getMulticurrencyCreditsInfo($socid, $case[0]);
			print __METHOD__.' case '.$index.' html='.$html."\n";
			if ($case[5] === '') {
				$this->assertSame('', $html, 'Case '.$index);
			} else {
				$this->assertStringContainsString(price($case[5], 0, $langs, 1, -1, -1, 'USD'), $html, 'Amount of case '.$index);
				if ($case[6] === '') {
					$this->assertStringNotContainsString($langs->trans('Rate'), $html, 'Rate of case '.$index);
				} else {
					$this->assertStringContainsString($langs->trans('Rate').' : '.$case[6].')', $html, 'Rate of case '.$index);
				}
			}

			$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 0;
			$this->assertSame('', $form->getMulticurrencyCreditsInfo($socid, $case[0]), 'Without the option, case '.$index);
		}

		// A credit of another entity is not counted, as in DiscountAbsolute::getAvailableDiscounts()
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;
		$saventity = $conf->entity;
		$conf->entity = $saventity + 1;
		$discount = new DiscountAbsolute($db);
		$discount->socid = $socid;
		$discount->discount_type = DiscountAbsolute::TYPE_CUSTOMER;
		$discount->description = 'Credit of another entity';
		$discount->amount_ht = 100;
		$discount->amount_tva = 0;
		$discount->amount_ttc = 100;
		$discount->multicurrency_code = 'USD';
		$discount->multicurrency_tx = 1.5;
		$discount->multicurrency_amount_ht = 150;
		$discount->multicurrency_amount_ttc = 150;
		$result = $discount->create($user);
		$conf->entity = $saventity;
		$this->assertGreaterThan(0, $result, (string) $discount->error);
		$this->assertStringContainsString(price(525, 0, $langs, 1, -1, -1, 'USD'), $form->getMulticurrencyCreditsInfo($socid), 'With a credit of another entity');

		// The filter given by the caller is applied
		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = 1;
		$this->assertStringContainsString(price(150, 0, $langs, 1, -1, -1, 'USD'), $form->getMulticurrencyCreditsInfo($socid, DiscountAbsolute::TYPE_CUSTOMER, "description = 'Credit 3'"), 'With a filter');

		$conf->global->MULTICURRENCY_PAYMENT_USE_REAL_AMOUNTS = $savoption;
		if ($savmodmulticurrency === null) {
			unset($conf->modules['multicurrency']);
		} else {
			$conf->modules['multicurrency'] = $savmodmulticurrency;
		}
	}
}
