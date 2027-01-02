<?php
/* Copyright (C) 2010-2014 	Laurent Destailleur  	<eldy@users.sourceforge.net>
 * Copyright (C) 2015	   	Juanjo Menent			<jmenent@2byte.es>
 * Copyright (C) 2023 		Alexandre Janniaux   	<alexandre.janniaux@gmail.com>
 * Copyright (C) 2025		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Nick Fragoulis			<sonikf@users.noreply.github.com>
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
 *      \file       test/phpunit/FunctionsLibTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/date.lib.php';
require_once dirname(__FILE__).'/../../htdocs/product/class/product.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/contact/class/contact.class.php';

if (! defined('NOREQUIREUSER')) {
	define('NOREQUIREUSER', '1');
}
if (! defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
if (! defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (! defined('NOREQUIRETRAN')) {
	define('NOREQUIRETRAN', '1');
}
if (! defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (! defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (! defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1'); // If there is no menu to show
}
if (! defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1'); // If we don't need to load the html.form.class.php
}
if (! defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (! defined("NOLOGIN")) {
	define("NOLOGIN", '1');       // If this page is public (can be called outside logged session)
}

print "\n".$langs->trans("CurrentTimeZone").' : '.getServerTimeZoneString();
print "\n".$langs->trans("CurrentHour").' : '.dol_print_date(dol_now('gmt'), 'dayhour', 'tzserver');
print "\n";


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FunctionsLibTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $conf,$user,$langs,$db;
		//$db->begin();	// This is to have all actions inside a transaction even if test launched without suite.

		if (! function_exists('mb_substr')) {
			print "\n".__METHOD__." function mb_substr must be enabled.\n";
			die(1);
		}

		if (getDolGlobalInt('MAIN_MAX_DECIMALS_UNIT') != 5) {
			print "\n".__METHOD__." bad setup for number of digits for unit amount. Must be 5 for this test.\n";
			die(1);
		}

		if (getDolGlobalInt('MAIN_MAX_DECIMALS_TOT') != 2) {
			print "\n".__METHOD__." bad setup for number of digits for unit amount. Must be 2 for this test.\n";
			die(1);
		}

		print __METHOD__."\n";
	}


	/**
	 * testGetExdirForObject
	 *
	 * get_exdir() with $level = 0 and $withoutslash = 1 is the reference implementation used to forge the
	 * directory where the documents of an object are stored. FileUpload (the drag and drop of a file on a
	 * card) relies on it to store the file into the directory read by the "Attached files" tab.
	 *
	 * @return void
	 */
	public function testGetExdirForObject()
	{
		global $conf, $db;

		// PRODUCT_USE_OLD_PATH_FOR_PHOTO makes get_exdir() answer a two level path built on the id for a
		// product, instead of the ref. The assertions below are on the default path, so the option is forced
		// off here: it is a global, another test of the suite may have left it on, and the whole suite runs in
		// a single process. The option gets its own coverage at the end of this test.
		$savoldpath = getDolGlobalInt('PRODUCT_USE_OLD_PATH_FOR_PHOTO');
		$conf->global->PRODUCT_USE_OLD_PATH_FOR_PHOTO = 0;

		// The ref is used when it is defined
		$object = new Product($db);
		$object->id = 42;
		$object->ref = 'MYREF';
		$this->assertSame('MYREF', get_exdir(0, 0, 0, 1, $object, 'product'), 'The ref must be used when it is defined');

		// The trailing slash is added when $withoutslash is 0. FileUpload appends its own '/' to the
		// result, so it must call get_exdir() with $withoutslash = 1 to avoid a double slash in the path.
		$this->assertSame('MYREF/', get_exdir(0, 0, 0, 0, $object, 'product'), 'A trailing slash is expected when $withoutslash is 0');

		// The modulepart is deduced from the object when it is not given
		$this->assertSame('MYREF', get_exdir(0, 0, 0, 1, $object), 'The modulepart must be deduced from the object');

		// The ref is a user input: it must never introduce a directory traversal nor a sub directory
		$object->ref = '../../etc';
		$this->assertStringNotContainsString('..', get_exdir(0, 0, 0, 1, $object, 'product'), 'A ref must never allow a directory traversal');
		$object->ref = 'A/B';
		$this->assertStringNotContainsString('/', get_exdir(0, 0, 0, 1, $object, 'product'), 'A ref must never introduce a sub directory');

		// The id is used as a fallback when the ref is empty
		$object->ref = '';
		$this->assertSame('42', get_exdir(0, 0, 0, 1, $object, 'product'), 'The id must be used when the ref is empty');
		$object->ref = null;
		$this->assertSame('42', get_exdir(0, 0, 0, 1, $object, 'product'), 'The id must be used when the ref is null');
		$object->ref = '0';
		$this->assertSame('42', get_exdir(0, 0, 0, 1, $object, 'product'), 'A ref "0" is empty for php, so the id is used');

		// An object with neither a ref nor an id falls back on the directory '0', shared by every unsaved
		// object. A caller must never forge a path from an object it did not load.
		$empty = new Product($db);
		$empty->id = 0;
		$empty->ref = '';
		$this->assertSame('0', get_exdir(0, 0, 0, 1, $empty, 'product'), 'An object with no id and no ref falls back on the directory "0"');

		// The id is always used for a thirdparty, because its ref is a company name, so it is not unique
		$thirdparty = new Societe($db);
		$thirdparty->id = 7;
		$thirdparty->ref = 'My company';
		$this->assertSame('7', get_exdir(0, 0, 0, 1, $thirdparty, 'societe'), 'The id must be used for a thirdparty');
		$this->assertSame('7', get_exdir(0, 0, 0, 1, $thirdparty, 'thirdparty'), 'The id must be used for a thirdparty');

		// The rule is on the class, not only on the modulepart: a contact belongs to the module 'societe'
		// but it is not a Societe, so it keeps its ref
		$contact = new Contact($db);
		$contact->id = 8;
		$contact->ref = 'DOE';
		$this->assertSame('DOE', get_exdir(0, 0, 0, 1, $contact, 'contact'), 'A contact is not a thirdparty, its ref is used');

		// A module storing its documents on several levels returns the level directories only, not the object
		$object->ref = 'MYREF';
		$this->assertSame('2/4', get_exdir(0, 0, 0, 1, $object, 'invoice_supplier'), 'Two levels of directories are expected');
		$this->assertSame('2/4', get_exdir(0, 0, 0, 1, $object, 'supplier_invoice'), 'The two aliases must answer the same directory');
		$this->assertSame('2/4/', get_exdir(0, 0, 0, 0, $object, 'invoice_supplier'), 'A trailing slash is expected when $withoutslash is 0');

		// The levels are built from the id, not from the ref
		$object->id = 1234;
		$this->assertSame('4/3', get_exdir(0, 0, 0, 1, $object, 'invoice_supplier'), 'The levels must be built from the id');

		// With PRODUCT_USE_OLD_PATH_FOR_PHOTO a product joins the modules storing on two levels, so its
		// directory is built on the id and the ref is ignored. This is the path the "Attached files" tab of a
		// product reads on such an instance, so FileUpload must forge the same one.
		$conf->global->PRODUCT_USE_OLD_PATH_FOR_PHOTO = 1;
		$object->id = 42;
		$object->ref = 'MYREF';
		$this->assertSame('2/4', get_exdir(0, 0, 0, 1, $object, 'product'), 'With the old path option a product uses two levels built on its id');

		$conf->global->PRODUCT_USE_OLD_PATH_FOR_PHOTO = $savoldpath;
	}

	/**
	 * testGetElementPropertiesDirOutput
	 *
	 * The 'dir_output' returned for an element must be the directory read by the "Attached files" tab of
	 * this element, otherwise a file uploaded by drag and drop is stored but never shown to the user.
	 *
	 * @return void
	 */
	public function testGetElementPropertiesDirOutput()
	{
		global $conf, $db;

		// A contact is stored into a sub directory of the thirdparty module, see contact/document.php.
		// The exact value is asserted and not only the suffix: an assertion on the suffix alone would also
		// pass on the value '/contact' returned when the module is disabled, which is the bug guarded here.
		if (!isModEnabled('societe')) {
			$this->markTestSkipped('The module societe must be enabled to check the directory of a contact');
		}
		$prop = getElementProperties('contact');
		$this->assertSame('societe', $prop['module']);
		$this->assertSame($conf->societe->multidir_output[$conf->entity].'/contact', $prop['dir_output'], 'A contact is stored into a /contact sub directory');
		$this->assertSame($conf->societe->multidir_temp[$conf->entity].'/contact', $prop['dir_temp'], 'The sub directory applies to the temporary directory too');

		// The elements added or fixed here must answer the class that is really able to load them, and the
		// table restrictedArea() builds its sql on.
		$expected = array(
			// element => array(module, classname, classpath, classfile, table_element)
			'payment' => array('facture', 'Paiement', 'compta/paiement/class', 'paiement', 'paiement'),
			'payment_supplier' => array('fournisseur', 'PaiementFourn', 'fourn/class', 'paiementfourn', 'paiementfourn'),
			'payment_various' => array('bank', 'PaymentVarious', 'compta/bank/class', 'paymentvarious', 'payment_various'),
			'stocktransfer' => array('stocktransfer', 'StockTransfer', 'product/stock/stocktransfer/class', 'stocktransfer', 'stocktransfer_stocktransfer'),
			'job' => array('hrm', 'Job', 'hrm/class', 'job', 'hrm_job'),
			'position' => array('hrm', 'Position', 'hrm/class', 'position', 'hrm_job_user'),
			'skill' => array('hrm', 'Skill', 'hrm/class', 'skill', 'hrm_skill'),
			'evaluation' => array('hrm', 'Evaluation', 'hrm/class', 'evaluation', 'hrm_evaluation'),
		);
		foreach ($expected as $element => $values) {
			$prop = getElementProperties($element);

			$this->assertSame($element, $prop['element'], 'The element '.$element.' must not be truncated by the myobject_mysubobject rule');
			$this->assertSame($values[0], $prop['module'], 'Wrong module for the element '.$element);
			$this->assertSame($values[1], $prop['classname'], 'Wrong classname for the element '.$element);
			$this->assertSame($values[2], $prop['classpath'], 'Wrong classpath for the element '.$element);
			$this->assertSame($values[3], $prop['classfile'], 'Wrong classfile for the element '.$element);
			$this->assertSame($values[4], $prop['table_element'], 'Wrong table for the element '.$element);

			// The class must really exist, otherwise fetchObjectByElement() ends on a fatal error
			$file = DOL_DOCUMENT_ROOT.'/'.$prop['classpath'].'/'.$prop['classfile'].'.class.php';
			$this->assertFileExists($file, 'The class file of the element '.$element.' does not exist');
			require_once $file;
			$this->assertTrue(class_exists($prop['classname']), 'The class '.$prop['classname'].' of the element '.$element.' does not exist');

			// And the table must exist too, restrictedArea() builds its sql on it.
			// The table of an optional module is only created when the module is enabled, so the check is
			// skipped otherwise: the mapping asserted above does not depend on the module being enabled.
			if (isModEnabled($values[0])) {
				$sql = "SELECT COUNT(*) as nb FROM ".$db->prefix().$db->escape($values[4]);
				$resql = $db->query($sql);
				$this->assertNotFalse($resql, 'The table '.$values[4].' of the element '.$element.' is not readable');
				if ($resql) {
					$db->free($resql);
				}
			}
		}

		// The elements of the hrm module are all stored into a sub directory named after the element
		if (isModEnabled('hrm')) {
			foreach (array('job', 'position', 'skill', 'evaluation') as $element) {
				$prop = getElementProperties($element);
				$this->assertSame($conf->hrm->dir_output.'/'.$element, $prop['dir_output'], 'The element '.$element.' is stored into a /'.$element.' sub directory');
				$this->assertSame($conf->hrm->dir_temp.'/'.$element, $prop['dir_temp'], 'The sub directory applies to the temporary directory of '.$element.' too');
			}
		}

		// The sub directory must not be appended when the module is disabled, otherwise we would return a
		// path at the root of the file system (for example '/contact') instead of an empty string. This is
		// only observable with the module really off, so it is simulated here.
		$elements = array('contact' => 'societe', 'job' => 'hrm', 'position' => 'hrm', 'skill' => 'hrm',
			'evaluation' => 'hrm', 'conferenceorbooth' => 'eventorganization');
		foreach ($elements as $element => $module) {
			$savconfmodule = isset($conf->$module) ? $conf->$module : null;
			$savmodules = $conf->modules;

			unset($conf->$module);
			unset($conf->modules[$module]);

			try {
				$prop = getElementProperties($element);
				$this->assertSame('', $prop['dir_output'], 'The dir_output of the element '.$element.' must be empty when the module '.$module.' is disabled, not the sub directory alone');
				$this->assertSame('', $prop['dir_temp'], 'The dir_temp of the element '.$element.' must be empty when the module '.$module.' is disabled');
			} finally {
				if ($savconfmodule !== null) {
					$conf->$module = $savconfmodule;
				}
				$conf->modules = $savmodules;
			}
		}

		// So the directory of an element is either empty, or a directory of the data directory of Dolibarr,
		// and never the sentinel string returned by getMultidirOutput() when it fails.
		$allelements = array('contact', 'job', 'position', 'skill', 'evaluation', 'conferenceorbooth',
			'partnership', 'stocktransfer', 'payment', 'payment_supplier', 'payment_various', 'product',
			'societe', 'action', 'expedition', 'reception', 'don', 'expensereport', 'holiday', 'mo',
			'productlot', 'resource', 'workstation', 'knowledgerecord', 'asset', 'salary', 'chargesociales');
		foreach ($allelements as $element) {
			$prop = getElementProperties($element);
			foreach (array('dir_output', 'dir_temp') as $key) {
				$dir = (string) $prop[$key];
				$this->assertStringNotContainsString('error-diroutput-not-defined-for-this-object', $dir, 'The '.$key.' of the element '.$element.' must never be the sentinel of getMultidirOutput');
				$this->assertTrue(
					$dir === '' || strpos($dir, DOL_DATA_ROOT) === 0,
					'The '.$key.' of the element '.$element.' must be empty or inside DOL_DATA_ROOT, got "'.$dir.'"'
				);
			}
		}
	}

	/**
	 * The request headers are rebuilt from $_SERVER when the SAPI does not provide getallheaders().
	 *
	 * @return	void
	 */
	public function testDolGetRequestHeaders()
	{
		$savserver = $_SERVER;

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer abc123';
		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
		$_SERVER['CONTENT_TYPE'] = 'application/json';
		$_SERVER['REQUEST_METHOD'] = 'POST';		// not a header, must not come out

		$headers = dolGetRequestHeaders();

		$_SERVER = $savserver;

		$this->assertIsArray($headers, 'The request headers must always be an array');

		// Under the CLI of the test runner getallheaders() does not exist, so the rebuilt array is
		// what is checked. Under a SAPI that provides it, only the type above can be asserted.
		if (!function_exists('getallheaders')) {
			$this->assertSame('Bearer abc123', $headers['Authorization'], 'HTTP_AUTHORIZATION must come out as Authorization');
			$this->assertSame('XMLHttpRequest', $headers['X-Requested-With'], 'The name must be capitalised word by word and keep its dashes');
			$this->assertSame('application/json', $headers['Content-Type'], 'Content-Type is not prefixed with HTTP_ in $_SERVER and must be picked up anyway');
			$this->assertArrayNotHasKey('Request-Method', $headers, 'What is not a header must not be returned as one');
		}
	}

	/**
	 * The url of the server is the configured one with DOL_URL_ROOT removed from its end.
	 *
	 * @return	void
	 */
	public function testDolGetUrlWithoutUrlRoot()
	{
		global $dolibarr_main_url_root;

		$savurlroot = $dolibarr_main_url_root;

		// What the 73 copies of the expression this replaces used to compute
		$dolibarr_main_url_root = 'https://example.org'.DOL_URL_ROOT;
		$this->assertSame(
			preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim($dolibarr_main_url_root)),
			dolGetUrlWithoutUrlRoot(),
			'The helper must return exactly what the expression it replaces returned'
		);
		$this->assertSame('https://example.org', dolGetUrlWithoutUrlRoot(), 'DOL_URL_ROOT must be removed from the end');

		// Surrounding spaces are trimmed, as the expression did
		$dolibarr_main_url_root = '  https://example.org'.DOL_URL_ROOT.'  ';
		$this->assertSame('https://example.org', dolGetUrlWithoutUrlRoot(), 'The configured url must be trimmed');

		// Only the end is removed, never an occurrence in the middle of the host
		if (DOL_URL_ROOT !== '') {
			$dolibarr_main_url_root = 'https://example.org'.DOL_URL_ROOT.'/other';
			$this->assertSame('https://example.org'.DOL_URL_ROOT.'/other', dolGetUrlWithoutUrlRoot(), 'Only a trailing DOL_URL_ROOT is removed');
		}

		$dolibarr_main_url_root = $savurlroot;
	}

	/**
	 * testDolCheckFilters
	 *
	 * @return boolean
	 */
	public function testDolCheckFilters()
	{
		global $conf, $langs, $db;

		// A sql with global parenthesis at level 2
		$error = '';
		$parenthesislevel = 0;
		$sql = '(( ... (a:=:1) .éééé. (b:=:1) ... ))';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(2, $parenthesislevel);
		$this->assertTrue($result);

		// A sql with global parenthesis at level 2
		$error = '';
		$parenthesislevel = 0;
		$sql = '(((((a:=:1) ... ) .éééé.. (b:=:1) ..) ... ))';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(2, $parenthesislevel);
		$this->assertTrue($result);

		// A sql with global parenthesis at level 2
		$error = '';
		$parenthesislevel = 0;
		$sql = '((... (((a:=:1) ... ( .éééé.. (b:=:1) ..)))))';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(2, $parenthesislevel);
		$this->assertTrue($result);

		// A sql with global parenthesis at level 0
		$error = '';
		$parenthesislevel = 0;
		$sql = '(a:=:1) ... (b:=:1) éééé ...';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(0, $parenthesislevel);
		$this->assertTrue($result);

		// A sql with bad balance
		$error = '';
		$parenthesislevel = 0;
		$sql = '((((a:=:1) ... (b:=:1) éééé ..))';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(0, $parenthesislevel);
		$this->assertFalse($result);

		// A sql with bad balance
		$error = '';
		$parenthesislevel = 0;
		$sql = '(((a:=:1) ... (b:=:1) éééé ..)))';
		$result = dolCheckFilters($sql, $error, $parenthesislevel);
		$this->assertEquals(0, $parenthesislevel);
		$this->assertFalse($result);

		return true;
	}


	/**
	 * testDolForgeExplodeAnd
	 *
	 * @return boolean
	 */
	public function testDolForgeExplodeAnd()
	{
		$tmp = dolForgeExplodeAnd('');
		$this->assertEquals(0, count($tmp));

		$tmp = dolForgeExplodeAnd('(a:=:1)');
		$this->assertEquals('(a:=:1)', $tmp[0]);

		$tmp = dolForgeExplodeAnd('(a:=:1) AND (b:=:2)');
		$this->assertEquals('(a:=:1)', $tmp[0]);
		$this->assertEquals('(b:=:2)', $tmp[1]);

		$tmp = dolForgeExplodeAnd('(a:=:1) AND ((b:=:2) OR (c:=:3))');
		$this->assertEquals('(a:=:1)', $tmp[0]);
		$this->assertEquals('((b:=:2) OR (c:=:3))', $tmp[1]);

		$tmp = dolForgeExplodeAnd('(a:=:1) AND (b:=:2) OR (c:=:3)');
		$this->assertEquals('(a:=:1)', $tmp[0]);
		$this->assertEquals('(b:=:2) OR (c:=:3)', $tmp[1]);

		$tmp = dolForgeExplodeAnd('(a:=:1) OR (b:=:2) AND (c:=:3)');
		$this->assertEquals('(a:=:1) OR (b:=:2)', $tmp[0]);
		$this->assertEquals('(c:=:3)', $tmp[1]);

		$tmp = dolForgeExplodeAnd('(a:=:1) OR ((b:=:2) AND (c:=:3))');
		$this->assertEquals('(a:=:1) OR ((b:=:2) AND (c:=:3))', $tmp[0]);

		$tmp = dolForgeExplodeAnd('((y:=:1) AND (p:=:8))');
		$this->assertEquals('(y:=:1)', $tmp[0]);
		$this->assertEquals('(p:=:8)', $tmp[1]);

		return true;
	}

	/**
	 * testDolForgeSQLCriteriaCallback
	 *
	 * @return boolean
	 */
	public function testDolForgeSQLCriteriaCallback()
	{
		global $conf, $langs, $db;

		// Test using like
		$filter = "(lastname:like:'%aaa%') OR (firstname:like:'%bbb%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((lastname LIKE '%aaa%') OR (firstname LIKE '%bbb%'))", $sql);

		// Test on NOW
		$filter = "(client:!=:8) AND (datefin:>=:'__NOW__')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertStringContainsStringIgnoringCase(" AND ((client <> 8) AND (datefin >= '", $sql);

		// An attempt for SQL injection
		$filter = 'if(now()=sysdate()%2Csleep(6)%2C0)';
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals('Filter error - Bad syntax of the search string', $sql);

		// A real search string
		$filter = '(((statut:=:1) or (entity:in:__AAA__)) and (abc:<:2.0) and (abc:!=:1.23))';
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(' AND ((((statut = 1) or (entity IN (__AAA__))) and (abc < 2) and (abc <> 1.23)))', $sql);

		// A real search string
		$filter = "(t.ref:like:'SO-%') or (t.date_creation:<:'20160101') or (t.date_creation:<:'2016-01-01 12:30:00') or (t.nature:is:NULL)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.ref LIKE 'SO-%') or (t.date_creation < '20160101') or (t.date_creation < '2016-01-01 12:30:00') or (t.nature IS NULL))", $sql);

		// A real search string
		$filter = "(t.fieldstring:=:'aaa ttt')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.fieldstring = 'aaa ttt'))", $sql);

		// Check that parenthesis are NOT allowed inside the last operand. Very important.
		$filter = "(t.fieldint:=:(1,2))";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals("Filter error - Bad syntax of the search string", $sql);

		// Check that ' is escaped into the last operand
		$filter = "(t.fieldstring:=:'aaa'ttt')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);

		if ($db->type == 'mysqli') {
			$this->assertEquals(" AND ((t.fieldstring = 'aaa\'ttt'))", $sql);	// with mysql
		} else {
			$this->assertEquals(" AND ((t.fieldstring = 'aaa''ttt'))", $sql);	// with pgsql
		}

		$filter = "(t.fk_soc:IN:1,2)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.fk_soc IN (1,2)))", $sql);

		$filter = "(t.fk_soc:IN:'1','2=b')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.fk_soc IN ('1','2=b')))", $sql);

		// Test use of forbiddenstring
		$errorstr = '';
		$filter = "(t.fk_soc:IN:'1','2=b')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('aaa'));
		$this->assertEquals(" AND ((t.fk_soc IN ('1','2=b')))", $sql);

		$filter = "(t.api_key:IN:'1','2=b')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('aaa'));
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.fk_soc:IN:'1','2=b')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('fk_soc'));
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that a forbidden field with 2 levels of prefix (dbprefix.table.field) is also forbidden (protection against CVE-2026-89012 bypass)
		$filter = "(dolibarr.u.pass_crypted:like:'ZZZZ%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(DOLIBARR.U.API_KEY:like:'ZZZZ%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(mydb.t.pass_temp:like:'ZZZZ%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(u.pass_temp:like:'ZZZZ%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that any other field with 2 levels of prefix is neutralized too (no db prefix existence oracle, no SQL error)
		$filter = "(dolibarr.t.ref:like:'SO-%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that a field forbidden by the caller is also forbidden with 2 levels of prefix
		$filter = "(dolibarr.u.salary:like:'1%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('salary'));
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that valid filters with a single level of prefix still work
		$filter = "(u.api_key:like:'ZZZZ%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('ref'));
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.ref:like:'SO-%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('salary'));
		$this->assertEquals(" AND ((t.ref LIKE 'SO-%'))", $sql);

		// Test that a forbidden field used as the right operand (unquoted, so a field name) is also forbidden
		$filter = "(t.description:<:pass_crypted)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.description:>=:PASS_CRYPTED)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.description:in:'a',api_key)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.label:<:salary)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr, 0, 0, 0, array('salary'));
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that SQL keywords returning server information are forbidden on both sides
		$filter = "(t.description:=:CURRENT_USER)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(session_user:like:'dol%')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND (1=1)", $sql);

		// Test that a quoted string or a non forbidden field is still allowed as the right operand
		$filter = "(t.description:<:'pass_crypted')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND ((t.description < 'pass_crypted'))", $sql);

		$filter = "(t.date_end:>:date_start)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter, $errorstr);
		$this->assertEquals(" AND ((t.date_end > date_start))", $sql);


		global $dolibarr_allow_unsecured_select_in_extrafields_filter;

		// If $dolibarr_allow_unsecured_select_in_extrafields_filter is set
		$dolibarr_allow_unsecured_select_in_extrafields_filter = 1;

		$filter = "(t.fk_soc:IN:SELECT rowid FROM llx_societe WHERE fournisseur = 1)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.fk_soc IN (SELECT rowid FROM llx_societe WHERE fournisseur = 1)))", $sql);

		// Forbidden fields or SQL keywords are also forbidden into a subrequest
		$filter = "(t.label:IN:1,user)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND (1=1)", $sql);

		$filter = "(t.fk_user:IN:SELECT rowid FROM llx_user WHERE pass_crypted < 'a')";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND (1=1)", $sql);

		// If $dolibarr_allow_unsecured_select_in_extrafields_filter is unset (default)
		$dolibarr_allow_unsecured_select_in_extrafields_filter = 0;

		$filter = "(t.fk_soc:IN:SELECT rowid FROM llx_societe WHERE fournisseur = 1)";
		$sql = forgeSQLFromUniversalSearchCriteria($filter);
		$this->assertEquals(" AND ((t.fk_soc IN (SELECTrowidFROMllx_societeWHEREfournisseur1)))", $sql);

		return true;
	}


	/**
	 * testDolClone
	 *
	 * @return void
	 */
	public function testDolClone()
	{
		global $db;

		$newproduct1 = new Product($db);
		$newproduct1->initAsSpecimen();

		print __METHOD__." this->savdb has type ".(is_resource($db->db) ? get_resource_type($db->db) : (is_object($db->db) ? 'object' : 'unknown'))."\n";
		print __METHOD__." newproduct1->db->db has type ".(is_resource($newproduct1->db->db) ? get_resource_type($newproduct1->db->db) : (is_object($newproduct1->db->db) ? 'object' : 'unknown'))."\n";
		$this->assertEquals(1, $db->connected, 'Savdb is connected');
		$this->assertNotNull($newproduct1->db->db, 'newproduct1->db is not null');

		$newproductcloned1 = dol_clone($newproduct1);

		print __METHOD__." this->savdb has type ".(is_resource($db->db) ? get_resource_type($db->db) : (is_object($db->db) ? 'object' : 'unknown'))."\n";
		print __METHOD__." newproduct1->db->db has type ".(is_resource($newproduct1->db->db) ? get_resource_type($newproduct1->db->db) : (is_object($newproduct1->db->db) ? 'object' : 'unknown'))."\n";
		$this->assertEquals(1, $db->connected, 'Savdb is connected');
		$this->assertNotNull($newproduct1->db->db, 'newproduct1->db is not null');
	}

	/**
	 * testDolCloneInArray
	 *
	 * @return void
	 */
	public function testDolCloneInArray()
	{
		global $db;

		$newproduct1 = new Product($db);
		$newproduct1->initAsSpecimen();

		$newproductclonedinarray1 = dol_clone_in_array($newproduct1);

		print __METHOD__." newproductclonedinarray1[db] must be null\n";
		$this->assertNull((empty($newproductclonedinarray1['db']) ? null : 'defined'), 'newproductclonedinarray1[db] is null');
		$this->assertNotNull($newproduct1->db->db, 'newproduct1->db is not null');
	}

	/**
	 * testNum2Alpha
	 *
	 * @return void
	 */
	public function testNum2Alpha()
	{
		$result = num2Alpha(0);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('A', $result, 'Check num2Alpha 0');

		$result = num2Alpha(5);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('F', $result, 'Check num2Alpha 5');

		$result = num2Alpha(26);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('AA', $result, 'Check num2Alpha 26');
	}

	/**
	 * testIsValidEmail
	 *
	 * @return void
	 */
	public function testIsValidEmail()
	{
		// Nb of line is same than entry text

		$input = "bidon@bademail";
		$result = isValidEmail($input);
		print __METHOD__." result=".$result."\n";
		$this->assertFalse($result, 'Check isValidEmail '.$input);

		$input = "test@yahoo.com";
		$result = isValidEmail($input);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'Check isValidEmail '.$input);

		$input = "The name of sender <test@yahoo.com>";
		$result = isValidEmail($input);
		print __METHOD__." result=".$result."\n";
		$this->assertFalse($result, 'Check isValidEmail '.$input);

		$input = "1234.abcdefg@domainame.com.br";
		$result = isValidEmail($input);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'Check isValidEmail '.$input);

		$input = "1234.abcdefg@domainame.entreprises";
		$result = isValidEmail($input);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'Check isValidEmail '.$input);
	}

	/**
	 * testIsValidMXRecord
	 *
	 * @return void
	 */
	public function testIsValidMXRecord()
	{
		// Nb of line is same than entry text

		$input = "yahoo.com";
		$result = isValidMXRecord($input);
		print __METHOD__." ".$input." result=".$result."\n";
		$this->assertEquals(1, $result);

		$input = "yhaoo.com";
		$result = isValidMXRecord($input);
		print __METHOD__." ".$input." result=".$result."\n";
		$this->assertEquals(0, $result);

		$input = "dolibarr.fr";
		$result = isValidMXRecord($input);
		print __METHOD__." ".$input." result=".$result."\n";
		$this->assertEquals(0, $result);

		/* Disabled as .mil is blocked on some CI networks
		$input = "usace.army.mil";
		$result = isValidMXRecord($input);
		print __METHOD__." ".$input." result=".$result."\n";
		$this->assertEquals(1, $result);
		*/
	}

	/**
	 * testIsValidMXRecordWithEmail
	 *
	 * @return void
	 */
	public function testIsValidMXRecordWithEmail()
	{
		$domainresult = isValidMXRecord("yahoo.com");
		$this->assertEquals(1, $domainresult);

		foreach (array("test@yahoo.com", '"foo@bar"@yahoo.com') as $input) {
			$result = isValidMXRecord($input);
			print __METHOD__." ".$input." result=".$result."\n";
			$this->assertEquals($domainresult, $result);
			$this->assertEquals(1, $result);
		}

		foreach (array("test@yhaoo.com", "test@@yahoo.com", "test@yahoo.com@", "") as $input) {
			$result = isValidMXRecord($input);
			print __METHOD__." ".$input." result=".$result."\n";
			$this->assertEquals(0, $result);
		}
	}

	/**
	 * testDolGetFirstLineOfText
	 *
	 * @return void
	 */
	public function testDolGetFirstLineOfText()
	{
		// Nb of line is same than entry text

		$input = "aaaa";
		$result = dolGetFirstLineOfText($input);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa", $result);

		$input = "aaaa\nbbbbbbbbbbbb\n";
		$result = dolGetFirstLineOfText($input, 2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa\nbbbbbbbbbbbb", $result);

		$input = "aaaa<br>bbbbbbbbbbbb<br>";
		$result = dolGetFirstLineOfText($input, 2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa<br>\nbbbbbbbbbbbb", $result);

		// Nb of line is lower

		$input = "aaaa\nbbbbbbbbbbbb\ncccccc\n";
		$result = dolGetFirstLineOfText($input);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa...", $result);

		$input = "aaaa<br>bbbbbbbbbbbb<br>cccccc<br>";
		$result = dolGetFirstLineOfText($input);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa...", $result);

		$input = "aaaa\nbbbbbbbbbbbb\ncccccc\n";
		$result = dolGetFirstLineOfText($input, 2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa\nbbbbbbbbbbbb...", $result);

		$input = "aaaa<br>bbbbbbbbbbbb<br>cccccc<br>";
		$result = dolGetFirstLineOfText($input, 2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa<br>\nbbbbbbbbbbbb...", $result);

		// Nb of line is higher

		$input = "aaaa<br>bbbbbbbbbbbb<br>cccccc";
		$result = dolGetFirstLineOfText($input, 100);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa<br>\nbbbbbbbbbbbb<br>\ncccccc", $result, 'dolGetFirstLineOfText with nb 100 a');

		$input = "aaaa<br>bbbbbbbbbbbb<br>cccccc<br>";
		$result = dolGetFirstLineOfText($input, 100);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa<br>\nbbbbbbbbbbbb<br>\ncccccc", $result, 'dolGetFirstLineOfText with nb 100 b');

		$input = "aaaa<br>bbbbbbbbbbbb<br>cccccc<br>\n";
		$result = dolGetFirstLineOfText($input, 100);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("aaaa<br>\nbbbbbbbbbbbb<br>\ncccccc", $result, 'dolGetFirstLineOfText with nb 100 c');
	}


	/**
	 * testDolBuildPath
	 *
	 * @return void
	 */
	public function testDolBuildPath()
	{
		/*$tmp=dol_buildpath('/google/oauth2callback.php', 0);
		var_dump($tmp);
		*/

		/*$tmp=dol_buildpath('/google/oauth2callback.php', 1);
		var_dump($tmp);
		*/

		$result = dol_buildpath('/google/oauth2callback.php', 2);
		print __METHOD__." dol_buildpath result=".$result."\n";
		$this->assertStringStartsWith('http', $result);

		$result = dol_buildpath('/google/oauth2callback.php', 3);
		print __METHOD__." dol_buildpath result=".$result."\n";
		$this->assertStringStartsWith('http', $result);
	}


	/**
	 * testDolGetThemeFilePath
	 *
	 * @return void
	 */
	public function testDolGetThemeFilePath()
	{
		global $conf;

		$savtheme = $conf->theme;
		$savmodulesparts = $conf->modules_parts;

		// A file that exists in the native theme directory is found there
		$conf->theme = 'eldy';
		$conf->modules_parts['theme'] = array();
		$result = dol_getThemeFilePath('theme_vars.inc.php');
		print __METHOD__." result=".$result."\n";
		$this->assertSame(DOL_DOCUMENT_ROOT.'/theme/eldy/theme_vars.inc.php', $result, 'Native theme file must be found under DOL_DOCUMENT_ROOT');

		// An explicit theme name can be passed
		$conf->theme = 'md';
		$result = dol_getThemeFilePath('theme_vars.inc.php', 'eldy');
		$this->assertSame(DOL_DOCUMENT_ROOT.'/theme/eldy/theme_vars.inc.php', $result, 'The $theme argument must take precedence over $conf->theme');

		// With no module theme registered, the native path is returned as-is,
		// without an existence check (historical behaviour, no extra I/O).
		$conf->theme = 'eldy';
		$conf->modules_parts['theme'] = array();
		$result = dol_getThemeFilePath('afilethatdoesnotexist.inc.php');
		$this->assertSame(DOL_DOCUMENT_ROOT.'/theme/eldy/afilethatdoesnotexist.inc.php', $result, 'With no module theme, the native path is returned unchecked');

		// When a module registers a theme directory, a file missing from every
		// candidate directory returns an empty string.
		$conf->modules_parts['theme'] = array('/amodulethatdoesnotexist/');
		$result = dol_getThemeFilePath('afilethatdoesnotexist.inc.php');
		$this->assertSame('', $result, 'A missing theme file must return an empty string when a module theme is registered');

		$conf->theme = $savtheme;
		$conf->modules_parts = $savmodulesparts;
	}


	/**
	 * testGetBrowserInfo
	 *
	 * @return void
	 */
	public function testGetBrowserInfo()
	{
		// MSIE 5.0
		$user_agent = 'Mozilla/4.0 (compatible; MSIE 5.0; Windows 98; DigExt; KITV4 Wanadoo; KITV5 Wanadoo)';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('ie', $tmp['browsername']);
		$this->assertEquals('5.0', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		// Firefox 0.9.1
		$user_agent = 'Mozilla/5.0 (Windows; U; Windows NT 5.0; en-US; rv:1.5a) Gecko/20030728 Mozilla Firefox/0.9.1';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('firefox', $tmp['browsername']);
		$this->assertEquals('0.9.1', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		$user_agent = 'Mozilla/3.0 (Windows 98; U) Opera 6.03  [en]';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('opera', $tmp['browsername']);
		$this->assertEquals('6.03', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		$user_agent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/535.21 (KHTML, like Gecko) Chrome/19.0.1042.0 Safari/535.21';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('chrome', $tmp['browsername']);
		$this->assertEquals('19.0.1042.0', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		$user_agent = 'chrome (Mozilla/5.0 (X11; Linux i686) AppleWebKit/535.11 (KHTML, like Gecko) Chrome/17.0.963.56 Safari/535.11)';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('chrome', $tmp['browsername']);
		$this->assertEquals('17.0.963.56', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		$user_agent = 'Mozilla/5.0 (Macintosh; U; Intel Mac OS X 10_6_8; de-at) AppleWebKit/533.21.1 (KHTML, like Gecko) Version/5.0.5 Safari/533.21.1';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('safari', $tmp['browsername']);
		$this->assertEquals('533.21.1', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		// Internet Explorer 11
		$user_agent = 'Mozilla/5.0 (Windows NT 6.3; Trident/7.0; rv:11.0) like Gecko';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('ie', $tmp['browsername']);
		$this->assertEquals('11.0', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		// Internet Explorer 11 bis
		$user_agent = 'Mozilla/5.0 (Windows NT 6.1; WOW64; Trident/7.0; NP06; rv:11.0) like Gecko';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('ie', $tmp['browsername']);
		$this->assertEquals('11.0', $tmp['browserversion']);
		$this->assertEmpty($tmp['phone']);
		$this->assertFalse($tmp['tablet']);
		$this->assertEquals('classic', $tmp['layout']);

		// iPad
		$user_agent = 'Mozilla/5.0 (iPad; CPU OS 6_0 like Mac OS X) AppleWebKit/536.26 (KHTML, like Gecko) Version/6.0 Mobile/10A5355d Safari/8536.25';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('safari', $tmp['browsername']);
		$this->assertEquals('8536.25', $tmp['browserversion']);
		$this->assertEquals('ios', $tmp['browseros']);
		$this->assertEquals('tablet', $tmp['layout']);
		$this->assertEquals('iphone', $tmp['phone']);

		// Android phone : its user agent contains "Linux", the OS stays android
		$user_agent = 'Mozilla/5.0 (Linux; Android 11; Pixel 5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/90.0.4430.91 Mobile Safari/537.36';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('chrome', $tmp['browsername']);
		$this->assertEquals('android', $tmp['browseros']);
		$this->assertEquals('phone', $tmp['layout']);
		$this->assertEquals('android', $tmp['phone']);

		// Linux desktop : still linux
		$user_agent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('linux', $tmp['browseros']);
		$this->assertEquals('classic', $tmp['layout']);

		// Lynx
		$user_agent = 'Lynx/2.8.8dev.3 libwww‑FM/2.14 SSL‑MM/1.4.1';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('textbrowser', $tmp['browsername']);
		$this->assertEquals('2.8.8', $tmp['browserversion']);
		$this->assertEquals('unknown', $tmp['browseros']);
		$this->assertEquals('classic', $tmp['layout']);

		// W3M
		$user_agent = 'w3m/1.2.3-git123456';
		$tmp = getBrowserInfo($user_agent);
		$this->assertEquals('textbrowser', $tmp['browsername']);
		$this->assertEquals('1.2.3', $tmp['browserversion']);
		$this->assertEquals('unknown', $tmp['browseros']);
		$this->assertEquals('classic', $tmp['layout']);
	}


	/**
	 * testGetLanguageCodeFromCountryCode
	 *
	 * @return void
	 */
	public function testGetLanguageCodeFromCountryCode()
	{
		global $mysoc;

		$language = getLanguageCodeFromCountryCode('US');
		$this->assertEquals('en_US', $language, 'US');

		$language = getLanguageCodeFromCountryCode('ES');
		$this->assertEquals('es_ES', $language, 'ES');

		$language = getLanguageCodeFromCountryCode('CL');
		$this->assertEquals('es_CL', $language, 'CL');

		$language = getLanguageCodeFromCountryCode('CA');
		$this->assertEquals('en_CA', $language, 'CA');

		$language = getLanguageCodeFromCountryCode('MQ');
		$this->assertEquals('fr_CA', $language);

		$language = getLanguageCodeFromCountryCode('FR');
		$this->assertEquals('fr_FR', $language);

		$language = getLanguageCodeFromCountryCode('BE');
		$this->assertEquals('fr_BE', $language);

		$mysoc->country_code = 'FR';
		$language = getLanguageCodeFromCountryCode('CH');
		$this->assertEquals('fr_CH', $language);

		$mysoc->country_code = 'DE';
		$language = getLanguageCodeFromCountryCode('CH');
		$this->assertEquals('de_CH', $language);

		$language = getLanguageCodeFromCountryCode('DE');
		$this->assertEquals('de_DE', $language);

		$language = getLanguageCodeFromCountryCode('SA');
		$this->assertEquals('ar_SA', $language);

		$language = getLanguageCodeFromCountryCode('SE');
		$this->assertEquals('sv_SE', $language);

		$language = getLanguageCodeFromCountryCode('DK');
		$this->assertEquals('da_DK', $language);
	}

	/**
	 * testIsModEnabled
	 *
	 * @return void
	 */
	public function testIsModEnabled()
	{
		global $conf;

		// New names (the module is registered under its internal name in $conf->modules)
		$this->assertSame(!empty($conf->modules['facture']), isModEnabled('invoice'));
		$this->assertSame(!empty($conf->modules['societe']), isModEnabled('thirdparty'));
		$this->assertFalse(isModEnabled('amodulethatdoesnotexist'));

		// Old and new names of the mapping must give the same answer, whichever one is enabled. A new name that several old
		// names point to ('intervention' <= 'fichinter' and 'ficheinter') is ambiguous by design (array_flip keeps the last one),
		// so only the unambiguous pairs are checked.
		$countbynewname = array_count_values(MODULE_MAPPING);
		foreach (MODULE_MAPPING as $oldname => $newname) {
			if ($countbynewname[$newname] > 1) {
				continue;
			}
			$this->assertSame(isModEnabled($newname), isModEnabled($oldname), 'isModEnabled('.$oldname.') must equal isModEnabled('.$newname.')');
		}

		// supplier_order / supplier_invoice are the 'fournisseur' module unless MAIN_USE_NEW_SUPPLIERMOD is set
		if (!getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD')) {
			$this->assertSame(isModEnabled('supplier'), isModEnabled('supplier_order'));
			$this->assertSame(isModEnabled('supplier'), isModEnabled('supplier_invoice'));
		}
	}

	/**
	 * testDolTextIsHtml
	 *
	 * @return void
	 */
	public function testDolTextIsHtml()
	{
		// Plain strings, without tag nor entity, must be refused quickly
		$this->assertFalse(dol_textishtml('Customer proposal PR2609-0042, label with digits 12345'));
		$this->assertFalse(dol_textishtml('a > b and "quotes" and 5 * 2 = 10'));
		$this->assertFalse(dol_textishtml(''));
		$this->assertFalse(dol_textishtml(null));

		// True
		$input = '<html>xxx</html>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with html tag');
		$input = '<body>xxx</body>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with body tag');
		$input = 'xxx <b>yyy</b> zzz';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with b tag');
		$input = 'xxx <u>yyy</u> zzz';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with u tag');
		$input = 'text with <div>some div</div>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with div tag');
		$input = 'text with HTML &nbsp; entities';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities tag');
		$input = 'xxx<br>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities br');
		$input = 'xxx<br >';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities br');
		$input = 'xxx<br style="eee">';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities br and attributes');
		$input = 'xxx<br style="eee" >';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities br and attributes bis');
		$input = '<h2>abc</h2>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with entities h2');
		$input = '<img id="abc" src="https://xxx.com/aaa/image.png" />';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with img tag');
		$input = '<a class="azerty" href="https://xxx.com/aaa/image.png" />';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with a tag');
		$input = 'This is a text with&nbsp;html spaces';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with a &nbsp;');
		$input = 'This is a text with accent &eacute;';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with a &eacute;');
		$input = '<i class="abc">xxx</i>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with i tag and class;');
		$input = '<blockquote style="color: #8e44ad;">xxx</blockquote>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with blockquote tag and style');
		$input = '<pre>a < b</pre>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with pre tag');
		$input = '<dl><dt>a</dt><dd>b</dd></dl>';
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with dl tag');
		$input = "<section style=\"padding: 30px;\">\n<h2 style=\"color: #2c3e50;\">Title</h2>\n</section>";
		$after = dol_textishtml($input);
		$this->assertTrue($after, 'Test with section tag and style');

		// False
		$input = 'xxx < br>';
		$after = dol_textishtml($input);
		$this->assertFalse($after);
		$input = 'xxx <email@email.com>';	// <em> is html, <em... is not
		$after = dol_textishtml($input);
		$this->assertFalse($after);
		$input = 'xxx <brstyle="ee">';
		$after = dol_textishtml($input);
		$this->assertFalse($after);
		$input = 'This is a text with html comments <!-- comment -->';	// we suppose this is not enough to be html content
		$after = dol_textishtml($input);
		$this->assertFalse($after);

		$input = "A text\nwith a link https://aaa?param=abc&amp;param2=def";
		$after = dol_textishtml($input);
		$this->assertFalse($after);

		// An escaped ampersand alone does not make a text an HTML content, but any other entity does
		$input = "Text with R&amp;D\nand a line feed";
		$this->assertFalse(dol_textishtml($input));
		$this->assertEquals("Text with R&amp;D<br>\nand a line feed", dol_htmlentitiesbr($input));
		$this->assertTrue(dol_textishtml("Text with R&amp;D\nand a char &eacute;"));
	}


	/**
	 * testDolHtmlCleanLastBr
	 *
	 * @return boolean
	 */
	public function testDolHtmlCleanLastBr()
	{
		$input = "A string\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string", $after);

		$input = "A string first\nA string second\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string first\nA string second", $after);

		$input = "A string\n\n\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string", $after);

		$input = "A string<br>";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string", $after);

		$input = "A string first<br>\nA string second<br>";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string first<br>\nA string second", $after);

		$input = "A string\n<br type=\"_moz\" />\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string", $after);

		$input = "A string\n<br><br />\n\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string", $after);

		// A long run of line breaks inside the text must not exhaust the PCRE backtrack limit (the text was lost)
		$input = "A string first".str_repeat("<br>\n", 30)."A string second<br>\n";
		$after = dol_htmlcleanlastbr($input);
		$this->assertEquals("A string first".str_repeat("<br>\n", 30)."A string second", $after);

		return true;
	}

	/**
	 * testDolConcat
	 *
	 * @return boolean
	 */
	public function testDolConcat()
	{
		$text1 = "A string 1";
		$text2 = "A string 2";	// text 1 and 2 are text, concat need only \n
		$after = dol_concatdesc($text1, $text2);
		$this->assertEquals("A string 1\nA string 2", $after);

		$text1 = "A<br>string 1";
		$text2 = "A string 2";	// text 1 is html, concat need <br>\n
		$after = dol_concatdesc($text1, $text2);
		$this->assertEquals("A<br>string 1<br>\nA string 2", $after);

		$text1 = "A string 1";
		$text2 = "A <b>string</b> 2";	// text 2 is html, concat need <br>\n
		$after = dol_concatdesc($text1, $text2);
		$this->assertEquals("A string 1<br>\nA <b>string</b> 2", $after);

		return true;
	}


	/**
	 * testDolStringNoSpecial
	 *
	 * @return boolean
	 */
	public function testDolStringNoSpecial()
	{
		include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

		$text = "A string with space and special char like ' or ° and more...\n";
		$after = dol_string_nospecial($text, '_', '', '', 0);
		$this->assertEquals("A_string_with_space_and_special_char_like___or___and_more...\n", $after, "testDolStringNoSpecial 1");

		$text = "A string with space and special char like ' or ° and more...\n";
		$after = dol_string_nospecial($text, '_', '', '', 1);
		$this->assertEquals("A string with space and special char like _ or _ and more...\n", $after, "testDolStringNoSpecial 2");

		$text = 'Bahnhofstraße';
		$after = dolEscapeXML(dol_trunc(dol_string_nospecial(dol_string_unaccent($text), ' '), 70, 'right', 'UTF-8', 1));
		$this->assertEquals("Bahnhofstraße", $after, "testDolStringNoSpecial with german char");

		return true;
	}

	/**
	 * testDolStringNohtmltag
	 *
	 * @return boolean
	 */
	public function testDolStringNohtmltag()
	{
		$text = "A\nstring\n\nand more\n";
		$after = dol_string_nohtmltag($text, 0);
		$this->assertEquals("A\nstring\n\nand more", $after, "test1a");

		$text = "A <b>string<b><br>\n<br>\n\nwith html tag<br>\n";
		$after = dol_string_nohtmltag($text, 0);
		$this->assertEquals("A string\n\n\n\n\nwith html tag", $after, 'test2a 2 br and 3 \n give 5 \n');

		$text = "A <b>string<b><br>\n<br>\n\nwith html tag<br>\n";
		$after = dol_string_nohtmltag($text, 1);
		$this->assertEquals("A string with html tag", $after, 'test2b 2 br and 3 \n give 1 space');

		$text = "A <b>string<b><br>\n<br>\n\nwith html tag<br>\n";
		$after = dol_string_nohtmltag($text, 2);
		$this->assertEquals("A string\n\nwith html tag", $after, 'test2c 2 br and 3 \n give 2 \n');

		$text = "A <b>string<b><br>\r\n<br>\r\n\r\nwith html tag<br>\n";
		$after = dol_string_nohtmltag($text, 2);
		$this->assertEquals("A string\n\nwith html tag", $after, 'test2c 2 br and 3 \r\n give 2 \n');

		$text = "A string<br>Another string";
		$after = dol_string_nohtmltag($text, 0);
		$this->assertEquals("A string\nAnother string", $after, "test4");

		$text = "A string<br>Another string";
		$after = dol_string_nohtmltag($text, 1);
		$this->assertEquals("A string Another string", $after, "test5");

		$text = '<a href="/myurl" title="<u>Afficher projet</u>">ABC</a>';
		$after = dol_string_nohtmltag($text, 1);
		$this->assertEquals("ABC", $after, "test6");

		$text = '<a href="/myurl" title="&lt;u&gt;Afficher projet&lt;/u&gt;">DEF</a>';
		$after = dol_string_nohtmltag($text, 1);
		$this->assertEquals("DEF", $after, "test7");

		$text = '<a href="/myurl" title="<u>A title</u>">HIJ</a>';
		$after = dol_string_nohtmltag($text, 0);
		$this->assertEquals("HIJ", $after, "test8");

		$text = "A <b>string<b>\n\nwith html tag and '<' chars<br>\n";
		$after = dol_string_nohtmltag($text, 0);
		$this->assertEquals("A string\n\nwith html tag and '<' chars", $after, "test9");

		$text = "A <b>string<b>\n\nwith tag with < chars<br>\n";
		$after = dol_string_nohtmltag($text, 1);
		$this->assertEquals("A string with tag with < chars", $after, "test10");

		return true;
	}



	/**
	 * testDolHtmlEntitiesBr
	 *
	 * @return boolean
	 */
	public function testDolHtmlEntitiesBr()
	{
		// Text NOT already HTML

		$input = "A string\nwith a é, &, < and > and \".";
		$after = dol_htmlentitiesbr($input, 0);    // Add <br> before \n, so must also encode in html entities special char because result move from text to HTML.
		$this->assertEquals("A string<br>\nwith a &eacute;, &amp;, &lt; and &gt; and &quot;.", $after);

		$input = "A string\nwith a é, &, < and >.";
		$after = dol_htmlentitiesbr($input, 1);    // Replace \n with <br>
		$this->assertEquals("A string<br>with a &eacute;, &amp;, &lt; and &gt;.", $after);

		$input = "A string\nwith a é, &, < and >.\n\n";	// With some \n at end that should be cleaned
		$after = dol_htmlentitiesbr($input, 0);    // Add <br> before \n
		$this->assertEquals("A string<br>\nwith a &eacute;, &amp;, &lt; and &gt;.", $after);

		$input = "A string\nwith a é, &, < and >.\n\n";	// With some \n at end that should be cleaned
		$after = dol_htmlentitiesbr($input, 1);    // Replace \n with <br>
		$this->assertEquals("A string<br>with a &eacute;, &amp;, &lt; and &gt;.", $after);

		// Text already HTML, so &,<,> should not be converted

		$input = "A string<br>\nwith a é, &, < and > and \".";
		$after = dol_htmlentitiesbr($input);
		$this->assertEquals("A string<br>\nwith a &eacute;, &, < and > and \".", $after);

		$input = "<li>\nA string with a é, &, < and >.</li>\nAnother string";
		$after = dol_htmlentitiesbr($input);
		$this->assertEquals("<li>\nA string with a &eacute;, &, < and >.</li>\nAnother string", $after);

		$input = "A string<br>\nwith a é, &, < and >.<br>";	// With some <br> at end that should be cleaned
		$after = dol_htmlentitiesbr($input);
		$this->assertEquals("A string<br>\nwith a &eacute;, &, < and >.", $after);

		$input = "<li>\nA string with a é, &, < and >.</li>\nAnother string<br>";	// With some <br> at end that should be cleaned
		$after = dol_htmlentitiesbr($input);
		$this->assertEquals("<li>\nA string with a &eacute;, &, < and >.</li>\nAnother string", $after);

		// TODO Add test with param $removelasteolbr = 0

		return true;
	}


	/**
	 * testDolNbOfLinesBis
	 *
	 * @return boolean
	 */
	public function testDolNbOfLinesBis()
	{
		// This is not a html string so nb of lines depends on \n
		$input = "A string\nwith a é, &, < and > and bold tag.\nThird line";
		$after = dol_nboflines_bis($input, 0);
		$this->assertEquals(3, $after);

		// This is a html string so nb of lines depends on <br>
		$input = "A string\nwith a é, &, < and > and <b>bold</b> tag.\nThird line";
		$after = dol_nboflines_bis($input, 0);
		$this->assertEquals(1, $after);

		// This is a html string so nb of lines depends on <br>
		$input = "A string<br>with a é, &, < and > and <b>bold</b> tag.<br>Third line";
		$after = dol_nboflines_bis($input, 0);
		$this->assertEquals(3, $after);

		return true;
	}


	/**
	 * testDolUnaccent
	 *
	 * @return boolean
	 */
	public function testDolUnaccent()
	{
		// Text not already HTML

		$input = "A string\nwith a à ä é è ë ï ü ö ÿ É É, &, < and >."; // the second É is different than the first one
		$after = dol_string_unaccent($input);
		$this->assertEquals("A string\nwith a a a e e e i u o y E E, &, < and >.", $after);
	}


	/**
	 * testDolUtf8Check
	 *
	 * @return void
	 */
	public function testDolUtf8Check()
	{
		// True
		$result = utf8_check('azerty');
		$this->assertTrue($result);

		$file = dirname(__FILE__).'/textutf8.txt';
		$filecontent = file_get_contents($file);
		$result = utf8_check($filecontent);
		$this->assertTrue($result);

		$file = dirname(__FILE__).'/textiso.txt';
		$filecontent = file_get_contents($file);
		$result = utf8_check($filecontent);
		$this->assertFalse($result);
	}

	/**
	 * testDolAsciiCheck
	 *
	 * @return void
	 */
	public function testDolAsciiCheck()
	{
		// True
		$result = ascii_check('azerty');
		$this->assertTrue($result);

		$result = ascii_check('é');
		$this->assertFalse($result);

		$file = dirname(__FILE__).'/textutf8.txt';
		$filecontent = file_get_contents($file);
		$result = ascii_check($filecontent);
		$this->assertFalse($result);
	}

	/**
	 * testDolTrunc
	 *
	 * @return boolean
	 */
	public function testDolTrunc()
	{
		// Default trunc (will add … if truncation truncation or keep last char if only one char)
		$input = "éeéeéeàa";
		$after = dol_trunc($input, 3);
		$this->assertEquals("éeé…", $after, 'Test A1');
		$after = dol_trunc($input, 2);
		$this->assertEquals("ée…", $after, 'Test A2');
		$after = dol_trunc($input, 1);
		$this->assertEquals("é…", $after, 'Test A3');
		$input = "éeée";
		$after = dol_trunc($input, 3);
		$this->assertEquals("éeée", $after, 'Test B1');
		$after = dol_trunc($input, 2);
		$this->assertEquals("ée…", $after, 'Test B2');
		$after = dol_trunc($input, 1);
		$this->assertEquals("é…", $after, 'Test B3');
		$input = "éeée";
		$after = dol_trunc($input, 3);
		$this->assertEquals("éeée", $after, 'Test C1');
		$after = dol_trunc($input, 2);
		$this->assertEquals("ée…", $after, 'Test C2');
		$after = dol_trunc($input, 1);
		$this->assertEquals("é…", $after, 'Test C3');
		$input = "éeé";
		$after = dol_trunc($input, 3);
		$this->assertEquals("éeé", $after, 'Test C');
		$after = dol_trunc($input, 2);
		$this->assertEquals("éeé", $after, 'Test D');
		$after = dol_trunc($input, 1);
		$this->assertEquals("é…", $after, 'Test E');
		// Trunc with no …
		$input = "éeéeéeàa";
		$after = dol_trunc($input, 3, 'right', 'UTF-8', 1);
		$this->assertEquals("éeé", $after, 'Test F');
		$after = dol_trunc($input, 2, 'right', 'UTF-8', 1);
		$this->assertEquals("ée", $after, 'Test G');
		$input = "éeé";
		$after = dol_trunc($input, 3, 'right', 'UTF-8', 1);
		$this->assertEquals("éeé", $after, 'Test H');
		$after = dol_trunc($input, 2, 'right', 'UTF-8', 1);
		$this->assertEquals("ée", $after, 'Test I');
		$after = dol_trunc($input, 1, 'right', 'UTF-8', 1);
		$this->assertEquals("é", $after, 'Test J');
		$input = "éeéeéeàa";
		$after = dol_trunc($input, 4, 'middle');
		$this->assertEquals("ée…àa", $after, 'Test K');

		return true;
	}

	/**
	 * testDolMkTime
	 *
	 * @return	void
	 */
	public function testDolMkTime()
	{
		global $conf;

		$savtz = date_default_timezone_get();

		// Some test for UTC TZ
		date_default_timezone_set('UTC');

		// Check bad hours
		$result = dol_mktime(25, 0, 0, 1, 1, 1970, 1, 1);    // Error (25 hours)
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('', $result);
		$result = dol_mktime(2, 61, 0, 1, 1, 1970, 1, 1);    // Error (61 minutes)
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('', $result);
		$result = dol_mktime(2, 1, 61, 1, 1, 1970, 1, 1);    // Error (61 seconds)
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('', $result);
		$result = dol_mktime(2, 1, 1, 1, 32, 1970, 1, 1);    // Error (day 32)
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('', $result);
		$result = dol_mktime(2, 1, 1, 13, 1, 1970, 1, 1);    // Error (month 13)
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('', $result);

		$result = dol_mktime(2, 1, 1, 1, 1, 1970, 1);    // 1970-01-01 02:01:01 in GMT area -> 7261
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(7261, $result);

		$result = dol_mktime(2, 0, 0, 1, 1, 1970, 0);                // 1970-01-01 02:00:00 = 7200 in local area Europe/Paris = 3600 GMT
		print __METHOD__." result=".$result."\n";
		$tz = getServerTimeZoneInt('winter');                  // +1 in Europe/Paris at this time (this time is winter)
		$this->assertEquals(7200 - ($tz * 3600), $result);        // 7200 if we are at greenwich winter, 7200-($tz*3600) at local winter

		// Some test for local TZ Europe/Paris
		date_default_timezone_set('Europe/Paris');

		// Check that tz for paris in winter is used
		$result = dol_mktime(2, 0, 0, 1, 1, 1970, 'server');         // 1970-01-01 02:00:00 = 7200 in local area Europe/Paris = 3600 GMT
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(3600, $result);        			 // 7200 if we are at greenwich winter, 3600 at Europe/Paris

		// Check that daylight saving time is used
		$result = dol_mktime(2, 0, 0, 6, 1, 2014, 0);         		// 2014-06-01 02:00:00 = 1401588000-3600(location)-3600(daylight) in local area Europe/Paris = 1401588000 GMT
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(1401588000 - 3600 - 3600, $result);  // 1401588000 are at greenwich summer, 1401588000-3600(location)-3600(daylight) at Europe/Paris summer

		date_default_timezone_set($savtz);
	}


	/**
	 * testDolEscapeJs
	 *
	 * @return	void
	 */
	public function testDolEscapeJs()
	{
		$input = "x&<b>#</b>,\"'";    // " will be converted into '
		$result = dol_escape_js($input);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("x&<b>#</b>,\'\'", $result, "Test mode=0");

		$result = dol_escape_js($input, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("x&<b>#</b>,\"\'", $result, "Test mode=1");

		$result = dol_escape_js($input, 2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("x&<b>#</b>,\\\"'", $result, "Test mode=2");

		$input = "a</script><script>alert(1)</SCRIPT >";
		$result = dol_escape_js($input);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals("a<\\/script><script>alert(1)<\\/SCRIPT >", $result, "Test closing script tag");

		$result = dol_escape_js("\\';x", 0, 1);
		$this->assertEquals("\\\\\\';x", $result, "Test backslash escaped when noescapebackslashn=1");

		$result = dol_escape_js('line1\nline2', 0, 1);
		$this->assertEquals('line1\nline2', $result, "Test literal \\n preserved when noescapebackslashn=1");
	}

	/**
	 * testSanitizeVal
	 *
	 * @return	void
	 */
	public function testSanitizeVal()
	{
		$this->assertEquals('hi', sanitizeVal('<b>hi</b>', 'badtype'), 'Unknown check type must fall back to alphanohtml');
		$this->assertStringNotContainsStringIgnoringCase('javascript:', sanitizeVal('javascript:location=1', 'url'), 'url check must strip javascript: scheme');
		$this->assertEquals('https://example.com/path?a=1', sanitizeVal('https://example.com/path?a=1', 'url'), 'url check must preserve valid https URL');
	}


	/**
	 * testDolEscapeHtmlTag
	 *
	 * @return	void
	 */
	public function testDolEscapeHtmlTag()
	{
		print __METHOD__."\n";

		$input = 'x&<b>#</b>,"';    // & and " are converted into html entities, <b> are removed
		$result = dol_escape_htmltag($input);
		$this->assertEquals('x&amp;#,&quot;', $result);

		$input = 'x&<b>#</b>,"';    // & and " are converted into html entities, <b> are not removed
		$result = dol_escape_htmltag($input, 1);
		$this->assertEquals('x&amp;&lt;b&gt;#&lt;/b&gt;,&quot;', $result);

		$input = '<img alt="" src="https://github.githubassets.com/assets/GitHub%20Mark-ea2971cee799.png">';    // & and " are converted into html entities, <b> are not removed
		$result = dol_escape_htmltag($input, 1, 1, 'common', 0, 1);
		$this->assertEquals('<img alt="" src="https://github.githubassets.com/assets/GitHub%20Mark-ea2971cee799.png">', $result);

		$input = '<img src="data:image/png;base64, 123/456+789==" style="height: 123px; width:456px">';    // & and " are converted into html entities, <b> are not removed
		$result = dol_escape_htmltag($input, 1, 1, 'common');
		$this->assertEquals('<img src="data:image/png;base64, 123/456+789==" style="height: 123px; width:456px">', $result);

		$input = '<img src="data:image/png;base64, 123/456+789==" style="height: 123px; width:456px">';    // & and " are converted into html entities, <b> are not removed
		$result = dol_escape_htmltag($input, 1);
		$this->assertEquals('&lt;img src=&quot;data:image/png;base64, 123/456+789==&quot; style=&quot;height: 123px; width:456px&quot;&gt;', $result);

		$input = '<img alt="" src="https://github.githubassets.com/assets/GitHub-Mark-ea2971cee799.png">';    // & and " are converted into html entities, <b> are not removed
		$result = dol_escape_htmltag($input, 1, 1, 'common', 0, 1);
		$this->assertEquals('<img alt="" src="https://github.githubassets.com/assets/GitHub-Mark-ea2971cee799.png">', $result);


		$input = '<div style="float:left; margin-left:0px; margin-right:5px">
		<img id="sigPhoto" src="https://www.domain.com/aaa.png" style="height:65px; width:65px" />
		</div>
		<div style="margin-left:74px"><strong>A text here</strong> and more<br>
		<a href="mailto:abc+def@domain.com" id="sigEmail" style="color:#428BCA;">abc+def@domain.com</a><br>
		<a href="https://www.another-domain.com" id="sigWebsite" style="color:#428BCA;">https://www.another-domain.com</a><br>
		</div>';
		$result = dol_escape_htmltag($input, 1, 1, 'common');
		$this->assertEquals($input, $result);

		// The same plus the tag 'code'
		$input = '<div style="float:left; margin-left:0px; margin-right:5px">
		<img id="sigPhoto" src="https://www.domain.com/aaa.png" style="height:65px; width:65px" />
		</div>
		<div style="margin-left:74px"><strong>A text here</strong> and more<br>
		<a href="mailto:abc+def@domain.com" id="sigEmail" style="color:#428BCA;">abc+def@domain.com</a><br>
		<a href="https://www.another-domain.com" id="sigWebsite" style="color:#428BCA;">https://www.another-domain.com</a><br>
		<code>abc</code>
		</div>';
		$result = dol_escape_htmltag($input, 1, 1, 'common,code');
		$this->assertEquals($input, $result);

		// A string without any tag, with tags to keep: the tag protection is skipped for tags that are not in the string, result must not change
		$input = 'Customer proposal PR2609-0042 & "quoted" < 10 > 5 \'single\' &amp; &lt;b&gt;';
		$this->assertEquals('Customer proposal PR2609-0042 &amp; &quot;quoted&quot; &lt; 10 &gt; 5 \'single\' &amp; &lt;b&gt;', dol_escape_htmltag($input, 1, 1, 'common'));

		// Tags in another case: the check "is the tag in the string" is case insensitive, the protection itself keeps its case rules
		$input = 'a <B>X</B> <span style="color:red">s</span> </br>';
		$this->assertEquals('a &lt;B&gt;X</b> <span style="color:red">s</span> </br>', dol_escape_htmltag($input, 1, 1, 'common'));

		// A reserved marker in the source is still removed, and only the tags present are restored
		$input = '__BEGINTAGTOREPLACEb__ <i>x</i>';
		$this->assertEquals('b__ <i>x</i>', dol_escape_htmltag($input, 1, 1, 'common'));
	}


	/**
	 * testDolFormatAddress
	 *
	 * @return	void
	 */
	public function testDolFormatAddress()
	{
		global $conf,$user,$langs,$db;

		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		print __METHOD__."\n";

		$object = new Societe($db);
		$object->initAsSpecimen();

		$object->country_code = 'FR';
		$address = dol_format_address($object);
		$this->assertEquals("21 jump street\n99999 MyTown", $address);

		$object->country_code = 'GB';
		$address = dol_format_address($object);
		$this->assertEquals("21 jump street\nMyTown, MyState\n99999", $address);

		$object->country_code = 'US';
		$address = dol_format_address($object);
		$this->assertEquals("21 jump street\nMyTown, MyState, 99999", $address);

		$object->country_code = 'AU';
		$address = dol_format_address($object);
		$this->assertEquals("21 jump street\nMyTown, MyState, 99999", $address);

		$object->country_code = 'JP';
		$address = dol_format_address($object);
		$this->assertEquals("21 jump street\nMyState, MyTown 99999", $address);
	}


	/**
	 * testDolPrintPhone
	 *
	 * @return	void
	 */
	public function testDolPrintPhone()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		print __METHOD__."\n";

		$object = new Societe($db);
		$object->initAsSpecimen();

		$object->country_code = 'FR';
		$phone = dol_print_phone('1234567890', $object->country_code);
		$this->assertEquals('<span class="paddingright">12&nbsp;34&nbsp;56&nbsp;78&nbsp;90</span>', $phone, 'Phone for FR 1');

		$object->country_code = 'FR';
		$phone = dol_print_phone('1234567890', $object->country_code, 0, 0, 0, '');
		$this->assertEquals('<span class="paddingright">1234567890</span>', $phone, 'Phone for FR 2');

		$object->country_code = 'FR';
		$phone = dol_print_phone('1234567890', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">12 34 56 78 90</span>', $phone, 'Phone for FR 3');

		$object->country_code = 'CA';
		$phone = dol_print_phone('1234567890', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">(123) 456-7890</span>', $phone, 'Phone for CA 1');

		// Every digit must appear exactly once, in order, whatever the country format
		$object->country_code = 'JO';
		$phone = dol_print_phone('+96212345678', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">+962 1 234 56 78</span>', $phone, 'Phone for JO 1');

		$object->country_code = 'PE';
		$phone = dol_print_phone('987654321', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">987 654 321</span>', $phone, 'Phone for PE 1');

		$object->country_code = 'PE';
		$phone = dol_print_phone('+5111234567', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">+511 123 4567</span>', $phone, 'Phone for PE 2');

		$object->country_code = 'PE';
		$phone = dol_print_phone('+51987654321', $object->country_code, 0, 0, 0, ' ');
		$this->assertEquals('<span class="paddingright">+51 987 654 321</span>', $phone, 'Phone for PE 3');
	}


	/**
	 * testImgPicto
	 *
	 * @return	void
	 */
	public function testImgPicto()
	{
		$s = img_picto('title', 'user');
		print __METHOD__." s=".$s."\n";
		$this->assertStringContainsStringIgnoringCase('fa-user', $s, 'testImgPicto1');

		$s = img_picto('title', 'img.png', 'style="float: right"', 0);
		print __METHOD__." s=".$s."\n";
		$this->assertStringContainsStringIgnoringCase('theme', $s, 'testImgPicto2');
		$this->assertStringContainsStringIgnoringCase('style="float: right"', $s, 'testImgPicto2');

		$s = img_picto('title', '/fullpath/img.png', '', 1);
		print __METHOD__." s=".$s."\n";
		$this->assertEquals('<img src="/fullpath/img.png" alt="" title="title" class="inline-block">', $s, 'testImgPicto3');

		$s = img_picto('title', '/fullpath/img.png', '', true);
		print __METHOD__." s=".$s."\n";
		$this->assertEquals('<img src="/fullpath/img.png" alt="" title="title" class="inline-block">', $s, 'testImgPicto4');

		$s = img_picto('title', 'delete', '', 0, 1);
		print __METHOD__." s=".$s."\n";
		$this->assertEquals(DOL_URL_ROOT.'/theme/eldy/img/delete.png', $s, 'testImgPicto5');
	}

	/**
	 * testDolNow
	 *
	 * @return	void
	 */
	public function testDolNow()
	{
		$now = dol_now('gmt');
		$nowtzserver = dol_now('tzserver');
		print __METHOD__." getServerTimeZoneInt=".(getServerTimeZoneInt('now') * 3600)."\n";
		$this->assertEquals(getServerTimeZoneInt('now') * 3600, ($nowtzserver - $now));
	}



	/**
	 * Data provider for testVerifCond
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function verifCondDataProvider(): array
	{
		return [
			'Test a true comparison' => ['1==1', true,],
			'Test a false comparison' => ['1==2', false,],
			'Test that the conf property of a module reports true when enabled' => ['isModEnabled("facture")', true,],
			'Test that the conf property of a module reports false when disabled' => ['isModEnabled("moduledummy")', false,],
			'Test that verifConf(0) returns false' => [0, false,],
			'Test that verifConf("0") returns false' => ["0", false,],
			'Test that verifConf("") returns false (special case)' => ['', true,],
		];
	}

	/**
	 * testVerifCond
	 *
	 * @return	void
	 */
	public function testVerifCond()
	{
		foreach ($this->verifCondDataProvider() as $case) {
			$cond = $case[0];
			$expected = $case[1];
			if ($expected) {
				$this->assertTrue(verifCond($cond));
			} else {
				$this->assertFalse(verifCond($cond));
			}
		}
	}

	/**
	 * testVerifCondOnMethods
	 *
	 * @return	void
	 */
	public function testVerifCondOnMethods()
	{
		$a = verifCond('$user->hasRight("facture", "read")');
		$this->assertTrue($a);

		$a = verifCond('$user->hasMethodKo("facture", "read")');
		$this->assertFalse($a);
	}

	/**
	 * testVerifCondFastPath
	 *
	 * verifCond() evaluates the simple conditions with dolEvalSimpleCondition() instead of dol_eval(): both must give the same
	 * result, and the conditions that are not simple must be left to dol_eval().
	 *
	 * @return	void
	 */
	public function testVerifCondFastPath()
	{
		global $conf, $user, $langs, $db, $leftmenu, $mainmenu;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$leftmenu = 'setup';
		$mainmenu = 'home';
		$conf->global->PHPUNIT_FASTPATH_STRING = 'abc';
		$conf->global->PHPUNIT_FASTPATH_ZERO = '0';

		// Simple conditions: the fast path must answer, with the result of dol_eval()
		$simpleconditions = array(
			'1', '0', 'true', 'false', ' 1 ',
			'isModEnabled("societe")', "isModEnabled('societe')", 'isModEnabled("nonexistingmodulexyz")', '!isModEnabled("nonexistingmodulexyz")',
			'$user->hasRight("facture", "read")', "\$user->hasRight('facture', 'lire')", '$user->hasRight("facture", "nonexistingperm")', '$user->hasRight("user", "user", "lire")',
			'$user->rights->facture->lire', '$user->rights->user->user', '$user->rights->user->user->lire', '$user->rights->nonexistingmodulexyz->lire', '$user->rights->facture->lire->nonexistinglevel',
			'$user->admin', '!$user->admin',
			'$conf->societe->enabled', '$conf->nonexistingmodulexyz->enabled', '!$conf->nonexistingmodulexyz->enabled',
			'getDolGlobalString("PHPUNIT_FASTPATH_STRING")', 'getDolGlobalString("PHPUNIT_FASTPATH_ZERO")', '!getDolGlobalString("PHPUNIT_FASTPATH_NOTSET")', 'getDolGlobalInt("PHPUNIT_FASTPATH_ZERO")', 'getDolGlobalInt("PHPUNIT_FASTPATH_STRING")',
			'$leftmenu == "setup"', "\$leftmenu=='setup'", '$leftmenu != "setup"', '$mainmenu == "home"', '$mainmenu == "companies"', '$leftmenu == ""',
			'isModEnabled("societe") && $user->hasRight("facture", "lire")', 'isModEnabled("societe") && isModEnabled("nonexistingmodulexyz")',
			'isModEnabled("nonexistingmodulexyz") || isModEnabled("societe")', 'isModEnabled("nonexistingmodulexyz") || isModEnabled("othernonexistingxyz")',
			'isModEnabled("societe") && !isModEnabled("nonexistingmodulexyz") && $leftmenu == "setup"', '$user->admin || $user->hasRight("user", "user", "lire")',
		);
		foreach ($simpleconditions as $cond) {
			$fast = dolEvalSimpleCondition($cond);
			$this->assertNotNull($fast, 'Condition must be recognized by the fast path: '.$cond);
			$this->assertIsBool($fast, 'Fast path must return a boolean for: '.$cond);
			$rep = dol_eval($cond, 1, 1, '1');
			$slow = (bool) $rep && (!is_string($rep) || (strpos($rep, 'Exception during') === false && strpos($rep, 'Bad call of') === false && strpos($rep, 'Bad string syntax to evaluate') === false));
			$this->assertSame($slow, $fast, 'Fast path and dol_eval() must agree on: '.$cond);
			$this->assertSame($slow, verifCond($cond), 'verifCond() must give the result of dol_eval() on: '.$cond);
		}

		// Conditions that are not simple: left to dol_eval()
		$complexconditions = array(
			'isModEnabled("societe") && (isModEnabled("facture") || isModEnabled("propal"))',
			'isModEnabled("societe") || isModEnabled("facture") && isModEnabled("propal")',
			'getDolGlobalInt("MAIN_FEATURES_LEVEL") >= 2', '$user->id > 0', 'preg_match("/^setup/", $leftmenu)', '$user->isExternalUser()',
			'(getDolGlobalString("MAIN_USE_ADVANCED_PERMS") ? $user->rights->user->group_advance->read : $user->hasRight("user", "user", "lire"))',
			'$object->status == 1', 'isModEnabled($leftmenu)', 'isModEnabled("societe");', 'isModEnabled("societe") ||',
		);
		foreach ($complexconditions as $cond) {
			$this->assertNull(dolEvalSimpleCondition($cond), 'Condition must not be handled by the fast path: '.$cond);
		}
		// ...and verifCond() still works on them
		$this->assertTrue(verifCond('isModEnabled("societe") && (isModEnabled("facture") || isModEnabled("nonexistingmodulexyz"))'));
		$this->assertTrue(verifCond('$user->id > 0'));
		$this->assertTrue(verifCond('preg_match("/^setup/", $leftmenu)'));

		unset($conf->global->PHPUNIT_FASTPATH_STRING);
		unset($conf->global->PHPUNIT_FASTPATH_ZERO);
	}


	/**
	 * testGetDefaultTva
	 *
	 * @return	void
	 */
	public function testGetDefaultTva()
	{
		global $conf,$user,$langs,$db;

		// Sellers
		$companyfrnovat = new Societe($db);
		$companyfrnovat->country_code = 'FR';
		$companyfrnovat->tva_assuj = 0;

		$companyfr = new Societe($db);
		$companyfr->country_code = 'FR';
		$companyfr->tva_assuj = 1;
		$companyfr->tva_intra = 'FR9999';

		// Buyers
		$companymc = new Societe($db);
		$companymc->country_code = 'MC';
		$companymc->tva_assuj = 1;
		$companyfr->tva_intra = 'MC9999';

		$companyit = new Societe($db);
		$companyit->country_code = 'IT';
		$companyit->tva_assuj = 1;
		$companyit->tva_intra = 'IT99999';

		$companyde = new Societe($db);
		$companyde->country_code = 'DE';
		$companyde->tva_assuj = 1;
		$companyde->tva_intra = 'DE99999';

		$notcompanyde = new Societe($db);
		$notcompanyde->country_code = 'DE';
		$notcompanyde->tva_assuj = 0;
		$notcompanyde->tva_intra = '';
		$notcompanyde->typent_code = 'TE_PRIVATE';

		$companyus = new Societe($db);
		$companyus->country_code = 'US';
		$companyus->tva_assuj = 1;
		$companyus->tva_intra = '';


		// Test RULE 0 (FR-DE)
		// Not tested

		// Test RULE 1
		print __METHOD__." rule=RULE 1\n";
		$vat = get_default_tva($companyfrnovat, $companymc, 0);
		$this->assertEquals(0, $vat, 'RULE 1');

		// Test RULE 2 (FR-FR)
		print __METHOD__." rule=RULE 2 FR-FR\n";
		$vat = get_default_tva($companyfr, $companyfr, 0);
		$this->assertEquals(20, $vat, 'RULE 2 FR-FR - Check that the dictionary is set to have default VAT to 20');

		// Test RULE 2 (FR-MC)
		print __METHOD__." rule=RULE 2 FR-MC\n";
		$vat = get_default_tva($companyfr, $companymc, 0);
		$this->assertEquals(20, $vat, 'RULE 2 FR-MC');

		// Test RULE 3 (FR-DE company)
		print __METHOD__." rule=RULE 3 FR-DE\n";
		$vat = get_default_tva($companyfr, $companyit, 0);
		$this->assertEquals(0, $vat, 'RULE 3');

		// Test RULE 4 (FR-DE not a company)
		print __METHOD__." rule=RULE 4 FR-DE\n";
		$vat = get_default_tva($companyfr, $notcompanyde, 0);
		$this->assertEquals(20, $vat, 'RULE 4');

		// Test RULE 5 (FR-US)
		print __METHOD__." rule=RULE 5 FR-US\n";
		$vat = get_default_tva($companyfr, $companyus, 0);
		$this->assertEquals(0, $vat, 'RULE 5');

		// Test RULE 1b: with option MAIN_USE_VAT_OF_PRODUCT_FOR_ALL_CUSTOMERS on, VAT of product whatever the buyer, 0 if seller does not use VAT
		$conf->global->MAIN_USE_VAT_OF_PRODUCT_FOR_ALL_CUSTOMERS = 1;
		print __METHOD__." rule=RULE 1b FR-IT company, FR-DE not a company, FR-US company, FR no VAT-MC\n";
		$vat = get_default_tva($companyfr, $companyit, 0);
		$this->assertEquals(20, $vat, 'RULE 1b FR-IT company');
		$vat = get_default_tva($companyfr, $notcompanyde, 0);
		$this->assertEquals(20, $vat, 'RULE 1b FR-DE not a company');
		$vat = get_default_tva($companyfr, $companyus, 0);
		$this->assertEquals(20, $vat, 'RULE 1b FR-US company');
		$vat = get_default_tva($companyfrnovat, $companymc, 0);
		$this->assertEquals(0, $vat, 'RULE 1b seller does not use VAT');
		unset($conf->global->MAIN_USE_VAT_OF_PRODUCT_FOR_ALL_CUSTOMERS);


		// We do same tests but with option SERVICE_ARE_ECOMMERCE_200238EC on.
		$conf->global->SERVICE_ARE_ECOMMERCE_200238EC = 1;

		// Test RULE 1 (FR-US)
		print __METHOD__." rule=RULE 1 ECOMMERCE_200238EC FR-US\n";
		$vat = get_default_tva($companyfr, $companyus, 0);
		$this->assertEquals(0, $vat, 'RULE 1 ECOMMERCE_200238EC');

		// Test RULE 2 (FR-FR)
		print __METHOD__." rule=RULE 2 ECOMMERCE_200238EC FR-FR\n";
		$vat = get_default_tva($companyfr, $companyfr, 0);
		$this->assertEquals(20, $vat, 'RULE 2 ECOMMERCE_200238EC');

		// Test RULE 3 (FR-DE company)
		print __METHOD__." rule=RULE 3 ECOMMERCE_200238EC FR-DE company\n";
		$vat = get_default_tva($companyfr, $companyde, 0);
		$this->assertEquals(0, $vat, 'RULE 3 ECOMMERCE_200238EC');

		// Test RULE 4 (FR-DE not a company)
		print __METHOD__." rule=RULE 4 ECOMMERCE_200238EC FR-DE not company\n";
		$vat = get_default_tva($companyfr, $notcompanyde, 0);
		$this->assertEquals(19, $vat, 'RULE 4 ECOMMERCE_200238EC');

		// Test RULE 5 (FR-US)
		print __METHOD__." rule=RULE 5 ECOMMERCE_200238EC FR-US\n";
		$vat = get_default_tva($companyfr, $companyus, 0);
		$this->assertEquals(0, $vat, 'RULE 5 ECOMMERCE_200238EC');
	}

	/**
	 * testGetDefaultTvaForBuyerState
	 *
	 * Covers VATRULE 2: when the buyer department (state/province) has a VAT rule in the
	 * dictionary, it becomes the default VAT rate. Also checks that only active rates of the
	 * current entity are considered (an inactive rate must never be selected).
	 *
	 * @return	void
	 */
	public function testGetDefaultTvaForBuyerState()
	{
		global $conf,$user,$langs,$db;

		// Make sure the ecommerce directive left on by a previous test does not interfere with VATRULE 2
		unset($conf->global->SERVICE_ARE_ECOMMERCE_200238EC);

		// Seller subject to VAT in France
		$companyfr = new Societe($db);
		$companyfr->country_code = 'FR';
		$companyfr->tva_assuj = 1;
		$companyfr->tva_intra = 'FR9999';

		// Find an existing department (state/province) to attach a VAT rule to, and the France country id
		$stateid = 0;
		$sql = "SELECT rowid FROM ".$db->prefix()."c_departements WHERE code_departement = '75'";
		$resql = $db->query($sql);
		if ($resql && $db->num_rows($resql)) {
			$objdep = $db->fetch_object($resql);
			$stateid = (int) $objdep->rowid;
		}
		if (empty($stateid)) {
			$this->markTestSkipped('No department found in c_departements to run the VATRULE 2 test.');
			return;
		}

		$frpaysid = 0;
		$sql = "SELECT rowid FROM ".$db->prefix()."c_country WHERE code = 'FR'";
		$resql = $db->query($sql);
		if ($resql && $db->num_rows($resql)) {
			$objpays = $db->fetch_object($resql);
			$frpaysid = (int) $objpays->rowid;
		}

		// Insert two temporary VAT rules attached to that department:
		//  - an ACTIVE one at 12 that must be selected
		//  - an INACTIVE one at 25 (higher, so it would win the taux DESC sort) that must be ignored
		$db->query("DELETE FROM ".$db->prefix()."c_tva WHERE code IN ('TESTVATACT', 'TESTVATINACT')");
		$db->query("INSERT INTO ".$db->prefix()."c_tva (entity, fk_pays, fk_department_buyer, code, type_vat, taux, use_default, recuperableonly, active) VALUES (1, ".$frpaysid.", ".$stateid.", 'TESTVATACT', 0, 12, 0, 0, 1)");
		$db->query("INSERT INTO ".$db->prefix()."c_tva (entity, fk_pays, fk_department_buyer, code, type_vat, taux, use_default, recuperableonly, active) VALUES (1, ".$frpaysid.", ".$stateid.", 'TESTVATINACT', 0, 25, 0, 0, 0)");

		// Buyer located in that department
		$buyer = new Societe($db);
		$buyer->country_code = 'FR';
		$buyer->tva_assuj = 1;
		$buyer->state_id = $stateid;

		// Case 1: an active department rate exists -> VATRULE 2 returns it, ignoring the inactive (higher) one
		$vatactive = get_default_tva($companyfr, $buyer, 0);

		// Case 2: no active department rate remains -> VATRULE 2 must not fire on the inactive rows
		$db->query("UPDATE ".$db->prefix()."c_tva SET active = 0 WHERE code = 'TESTVATACT'");
		$vatinactive = get_default_tva($companyfr, $buyer, 0);

		// Cleanup fixtures before asserting so a failed assertion never leaves test data behind
		$db->query("DELETE FROM ".$db->prefix()."c_tva WHERE code IN ('TESTVATACT', 'TESTVATINACT')");

		// The active department rate is selected...
		$this->assertStringContainsString('TESTVATACT', $vatactive, 'VATRULE 2 must select the active department VAT rate');
		// ...and the inactive one is never selected (this is the fix)
		$this->assertStringNotContainsString('TESTVATINACT', $vatactive, 'An inactive department VAT rate must not be selected by VATRULE 2');
		// When no active department rate remains, VATRULE 2 does not select the (now inactive) rate either
		$this->assertStringNotContainsString('TESTVATACT', $vatinactive, 'An inactive department VAT rate must not be selected by VATRULE 2');
	}

	/**
	 * testGetDefaultLocalTax
	 *
	 * @return	void
	 */
	public function testGetDefaultLocalTax()
	{
		global $conf,$user,$langs,$db;

		$companyfrnovat = new Societe($db);
		$companyfrnovat->country_code = 'FR';
		$companyfrnovat->tva_assuj = 0;
		$companyfrnovat->localtax1_assuj = 0;
		$companyfrnovat->localtax2_assuj = 0;

		$companyes = new Societe($db);
		$companyes->country_code = 'ES';
		$companyes->tva_assuj = 1;
		$companyes->localtax1_assuj = 1;
		$companyes->localtax2_assuj = 1;

		$companymc = new Societe($db);
		$companymc->country_code = 'MC';
		$companymc->tva_assuj = 1;
		$companymc->localtax1_assuj = 0;
		$companymc->localtax2_assuj = 0;

		$companyit = new Societe($db);
		$companyit->country_code = 'IT';
		$companyit->tva_assuj = 1;
		$companyit->tva_intra = 'IT99999';
		$companyit->localtax1_assuj = 0;
		$companyit->localtax2_assuj = 0;

		$notcompanyit = new Societe($db);
		$notcompanyit->country_code = 'IT';
		$notcompanyit->tva_assuj = 1;
		$notcompanyit->tva_intra = '';
		$notcompanyit->typent_code = 'TE_PRIVATE';
		$notcompanyit->localtax1_assuj = 0;
		$notcompanyit->localtax2_assuj = 0;

		$companyus = new Societe($db);
		$companyus->country_code = 'US';
		$companyus->tva_assuj = 1;
		$companyus->tva_intra = '';
		$companyus->localtax1_assuj = 0;
		$companyus->localtax2_assuj = 0;

		// Test RULE FR-MC
		print __METHOD__." rule=FR-MC\n";
		$vat1 = get_default_localtax($companyfrnovat, $companymc, 1, 0);
		$vat2 = get_default_localtax($companyfrnovat, $companymc, 2, 0);
		$this->assertEquals(0, $vat1);
		$this->assertEquals(0, $vat2);

		// Test RULE ES-ES
		print __METHOD__." rule=ES-ES\n";
		$vat1 = get_default_localtax($companyes, $companyes, 1, 0);
		$vat2 = get_default_localtax($companyes, $companyes, 2, 0);
		$this->assertEquals(5.2, $vat1);
		$this->assertStringStartsWith((string) $vat2, '-19:-15:-9');       // Can be -19 (old version) or '-19:-15:-9' (new setup)

		// Test RULE ES-IT
		print __METHOD__." rule=ES-IT company\n";
		$vat1 = get_default_localtax($companyes, $companyit, 1, 0);
		$vat2 = get_default_localtax($companyes, $companyit, 2, 0);
		$this->assertEquals(0, $vat1);
		$this->assertEquals(0, $vat2);

		// Test RULE ES-not IT
		print __METHOD__." rule=ES-IT not company\n";
		$vat1 = get_default_localtax($companyes, $notcompanyit, 1, 0);
		$vat2 = get_default_localtax($companyes, $notcompanyit, 2, 0);
		$this->assertEquals(0, $vat1);
		$this->assertEquals(0, $vat2);

		// Test RULE FR-IT
		// Not tested

		// Test RULE ES-US
		print __METHOD__." rule=ES-US\n";
		$vat1 = get_default_localtax($companyes, $companyus, 1, 0);
		$vat2 = get_default_localtax($companyes, $companyus, 2, 0);
		$this->assertEquals(0, $vat1);
		$this->assertEquals(0, $vat2);
	}


	/**
	 * testGetLocalTaxByThird
	 *
	 * @return	void
	 */
	public function testGetLocalTaxByThird()
	{
		global $mysoc;

		$mysoc->country_code = 'ES';

		$result = get_localtax_by_third(1);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('5.2', $result);

		$result = get_localtax_by_third(2);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('-19:-15:-9', $result);
	}


	/**
	 * testDolExplodeIntoArray
	 *
	 * @return	void
	 */
	public function testDolExplodeIntoArray()
	{
		$stringtoexplode = 'AA=B/B.CC=.EE=FF.HH=GG;.';
		$tmp = dolExplodeIntoArray($stringtoexplode, '.', '=');

		print __METHOD__." tmp=".json_encode($tmp)."\n";
		$this->assertEquals('{"AA":"B\/B","CC":"","EE":"FF","HH":"GG;"}', json_encode($tmp));

		$stringtoexplode = "AA=B/B;CC=\n\rEE=FF\nHH=GG;;;\nII=JJ\n";
		$tmp = dolExplodeIntoArray($stringtoexplode, "(\r\n|\n|\r|;)", '=');

		print __METHOD__." tmp=".json_encode($tmp)."\n";
		$this->assertEquals('{"AA":"B\/B","CC":"","EE":"FF","HH":"GG","II":"JJ"}', json_encode($tmp));
	}

	/**
	 * dol_nl2br
	 *
	 * @return void
	 */
	public function testDolNl2Br()
	{

		//String to encode
		$string = "a\na";

		$this->assertEquals("a<br>\na", dol_nl2br($string));

		//With $forxml parameter
		$this->assertEquals("a<br />\na", dol_nl2br($string, 0, 1));

		//Replacing \n by br
		$this->assertEquals("a<br>a", dol_nl2br($string, 1));

		//With $forxml parameter
		$this->assertEquals("a<br />a", dol_nl2br($string, 1, 1));
	}

	/**
	 * testDolPrice2Num
	 *
	 * @return boolean
	 */
	public function testDolPrice2Num()
	{
		global $langs, $conf;

		$oldlangs = $langs;

		// For US language SeparatorThousand=, and SeparatorDecimal=.
		$newlangs = new Translate('', $conf);
		$newlangs->setDefaultLang('en_US');
		$newlangs->load("main");
		$langs = $newlangs;

		$this->assertEquals(150, price2num('(SELECT/**/CASE/**/WHEN/**/(0<1)/**/THEN/**/SLEEP(5)/**/ELSE/**/SLEEP(0)/**/END)'));

		$this->assertEquals(1000, price2num('1 000.0'));
		$this->assertEquals(1000, price2num('1 000', 'MT'));
		$this->assertEquals(1000, price2num('1 000', 'MU'));

		$this->assertEquals(1000.123456, price2num('1 000.123456'), 'Test 1 000.123456 give 1000.123456 with us language');
		$this->assertEquals(1000.123456, price2num('1,000.123456'), 'Test 1,000.123456 give 1000.123456 with us language');
		$this->assertEquals(1000.123, price2num('1 000.123'), 'Test 1 000.123 give 1000.123 with us language');
		$this->assertEquals(1000.123, price2num('1,000.123'), 'Test 1,000.123 give 1000.123 with us language');

		// Round down
		$this->assertEquals(1000.12, price2num('1 000.123452', 'MT'), 'Error in round down with MT');
		$this->assertEquals(1000.12345, price2num('1 000.123452', 'MU'), "Test MU");

		// Round up
		$this->assertEquals(1000.13, price2num('1 000.125456', 'MT'));
		$this->assertEquals(1000.12546, price2num('1 000.125456', 'MU'), "Test MU");

		$this->assertEquals(1, price2num('1.000'), 'Test 1.000 give 1 with english language');

		// Text can't be converted
		$this->assertEquals('12.4', price2num('12.4$'));
		$this->assertEquals('12.4', price2num('12r.4$'));

		$this->assertEquals('1.023210.00', price2num('1.023,210.00'), 'Test invalid 1.023,210.00 with en_US');
		$this->assertEquals('1023.21000', price2num('1,023.210,00'), 'Test invalid 1,023.210,00 with en_US');

		// For spanish language SeparatorThousand=. and SeparatorDecimal=,
		$newlangs2 = new Translate('', $conf);
		$newlangs2->setDefaultLang('es_ES');
		$newlangs2->load("main");
		$langs = $newlangs2;

		// Test with 3 chars after . or ,
		// If a . is used and there is 3 digits after, it is a thousand separator
		$this->assertEquals(1234, price2num('1.234', '', 2), 'Test 1.234 give 1234 with spanish language if user input');
		$this->assertEquals(1.234, price2num('1,234', '', 2), 'Test 1,234 give 1.234 with spanish language if user input');
		$this->assertEquals(1234, price2num('1 234', '', 2), 'Test 1 234 give 1234 with spanish language if user input');
		$this->assertEquals(-1.234, price2num('-1.234'), 'Test -1.234 give 1.234 with spanish language and not user input (this differs when user input)');
		$this->assertEquals(-1.234, price2num('-1,234'), 'Test -1,234 give 1234 with spanish language and not user input');
		$this->assertEquals(-1234, price2num('-1 234'), 'Test -1 234 give 1234 with spanish language and not user input');
		$this->assertEquals(1111.234, price2num('1.111,234'), 'Test 1.111,234 give 1111.234 with spanish language and not user input');
		$this->assertEquals(21500123, price2num('21.500.123'), 'Test 21.500.123 give 21500123 with spanish language and not user input');
		$this->assertEquals(21500123, price2num('21500.123', 0, 2), 'Test 21500.123 give 21500123 with spanish language if user input');
		$this->assertEquals(21500123, price2num('21 500.123', 0, 2), 'Test 21 500.123 give 21500123 with spanish language if user input');
		$this->assertEquals(21500.123, price2num('21500.123'), 'Test 21500.123 give 21500123 with spanish language and not user input');
		$this->assertEquals(21500.123, price2num('21500,123'), 'Test 21500,123 give 21500.123 with spanish language and not user input');
		// Test with 2 digits (we can guess that , is not a thousand separator)
		$this->assertEquals(21500.12, price2num('21500.12'), 'Test 21500.12 give 21500.12 with spanish language and not user input');
		$this->assertEquals(21500.12, price2num('21500,12'), 'Test 21500,12 give 21500.12 with spanish language and not user input');
		// Test with 3 digits
		$this->assertEquals(12123, price2num('12.123', '', 2), 'Test 12.123 give 12123 with spanish language if user input');
		$this->assertEquals(12.123, price2num('12,123', '', 2), 'Test 12,123 give 12.123 with spanish language if user input');
		$this->assertEquals(1012.123, price2num('1.012,123', '', 2), 'Test 1.012,123 give 1012.123 with spanish language if user input');
		$this->assertEquals(1012.123, price2num('1 012,123', '', 2), 'Test 1 012,123 give 1012.123 with spanish language if user input');
		$this->assertEquals(12.123, price2num('12.123'), 'Test 12.123 give 12.123 with spanish language and not user input');
		$this->assertEquals(12.123, price2num('12,123'), 'Test 12,123 give 12.123 with spanish language and not user input');

		// For french language SeparatorThousand=Space and SeparatorDecimal=,
		$newlangs3 = new Translate('', $conf);
		$newlangs3->setDefaultLang('fr_FR');
		$newlangs3->load("main");
		$langs = $newlangs3;

		$this->assertEquals(1, price2num('1.000', '', 2), 'Test 1.000 give 1 with french language if user input');
		$this->assertEquals(1, price2num('1.000'), 'Test 1.000 give 1 with french language');
		$this->assertEquals(1000, price2num('1 000'), 'Test 1.000 give 1 with french language');
		$this->assertEquals(1.234, price2num('1.234', '', 2), 'Test 1.234 give 1.234 with french language if user input');
		$this->assertEquals(1.234, price2num('1.234'), 'Test 1.234 give 1.234 with french language');
		$this->assertEquals(1.234, price2num('1,234', '', 2), 'Test 1,234 give 1.234 with french language if user input');
		$this->assertEquals(1.234, price2num('1,234'), 'Test 1,234 give 1.234 with french language');
		$this->assertEquals(1111.234, price2num('1 111,234'), 'Test 1 111,234 give 1111.234 with french language');
		$this->assertEquals(21500000, price2num('21500 000'), 'Test 21500 000 give 21500000 with french language');
		$this->assertEquals(21500000, price2num('21 500 000'), 'Test 21 500 000 give 21500000 with french language');
		$this->assertEquals(21500, price2num('21500.00'), 'Test 21500.00 give 21500 with french language');
		$this->assertEquals(21500, price2num('21500,00'), 'Test 21500,00 give 21500 with french language');

		$this->assertEquals(21500, price2num('21.500,00'), 'Test 21.500,00 give 21500 with french language');
		$this->assertEquals('1.023.210.00', price2num('1.023,210.00'), 'Test invalid 1.023,210.00 with french language');
		$this->assertEquals('1.023.210.00', price2num('1,023.210,00'), 'Test invalid 1,023.210,00 with french language');

		$langs = $oldlangs;

		return true;
	}

	/**
	 * testDolGetDate
	 *
	 * @return boolean
	 */
	public function testDolGetDate()
	{
		global $conf;

		$conf->global->MAIN_START_WEEK = 0;

		$tmp = dol_getdate(24 * 60 * 60 + 1, false, 'UTC');		// 2/1/1970 and 1 second = friday
		$this->assertEquals(5, $tmp['wday'], 'Bad value of day in week');

		$conf->global->MAIN_START_WEEK = 1;

		$tmp = dol_getdate(1, false, 'UTC');				// 1/1/1970 and 1 second = thirday
		$this->assertEquals(4, $tmp['wday'], 'Bad value of day in week');

		$tmp = dol_getdate(24 * 60 * 60 + 1, false, 'UTC');		// 2/1/1970 and 1 second = friday
		$this->assertEquals(5, $tmp['wday'], 'Bad value of day in week');

		$tmp = dol_getdate(1, false, "Europe/Paris");						// 1/1/1970 and 1 second = thirday
		$this->assertEquals(1970, $tmp['year']);
		$this->assertEquals(1, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(4, $tmp['wday']);
		$this->assertEquals(0, $tmp['yday']);
		$this->assertEquals(1, $tmp['hours']);		// We are winter, so we are GMT+1 even during summer
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		$tmp = dol_getdate(15638401, false, "Europe/Paris");					// 1/7/1970 and 1 second = wednesday
		$this->assertEquals(1970, $tmp['year']);
		$this->assertEquals(7, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(3, $tmp['wday']);
		$this->assertEquals(181, $tmp['yday']);
		$this->assertEquals(1, $tmp['hours']);		// There is no daylight in 1970, so we are GMT+1 even during summer
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		$tmp = dol_getdate(1593561601, false, "Europe/Paris");				// 1/7/2020 and 1 second = wednesday
		$this->assertEquals(2020, $tmp['year']);
		$this->assertEquals(7, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(3, $tmp['wday']);
		$this->assertEquals(182, $tmp['yday']);		// 182 and not 181, due to the 29th february
		$this->assertEquals(2, $tmp['hours']);		// There is a daylight, so we are GMT+2
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		$tmp = dol_getdate(1, false, 'UTC');						// 1/1/1970 and 1 second = thirday
		$this->assertEquals(1970, $tmp['year']);
		$this->assertEquals(1, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(4, $tmp['wday']);
		$this->assertEquals(0, $tmp['yday']);
		// We must disable this because on CI, timezone is may be UTC or something else
		//$this->assertEquals(1, $tmp['hours']);	// We are winter, so we are GMT+1 even during summer
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		$tmp = dol_getdate(15638401, false, 'UTC');				// 1/7/1970 and 1 second = wednesday
		$this->assertEquals(1970, $tmp['year']);
		$this->assertEquals(7, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(3, $tmp['wday']);
		$this->assertEquals(181, $tmp['yday']);
		// We must disable this because on CI, timezone is may be UTC or something else
		//$this->assertEquals(1, $tmp['hours']);	// There is no daylight in 1970, so we are GMT+1 even during summer
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		$tmp = dol_getdate(1593561601, false, 'UTC');				// 1/7/2020 and 1 second = wednesday
		$this->assertEquals(2020, $tmp['year']);
		$this->assertEquals(7, $tmp['mon']);
		$this->assertEquals(1, $tmp['mday']);
		$this->assertEquals(3, $tmp['wday']);
		$this->assertEquals(182, $tmp['yday']);		// 182 and not 181, due to the 29th february
		// We must disable this because on CI, timezone is may be UTC or something else
		//$this->assertEquals(2, $tmp['hours']);	// There is a daylight, so we are GMT+2
		$this->assertEquals(0, $tmp['minutes']);
		$this->assertEquals(1, $tmp['seconds']);

		return true;
	}


	/**
	 * testMakeSubstitutions
	 *
	 * @return boolean
	 */
	public function testMakeSubstitutions()
	{
		global $conf, $langs, $mysoc;
		$langs->load("main");

		// Try simple replacement
		$substit = array("__AAA__" => 'Not used', "__BBB__" => 'Not used', "__CCC__" => "C instead", "DDD" => "D instead");
		$substit += getCommonSubstitutionArray($langs);

		$chaine = 'This is a string with theme constant __[MAIN_THEME]__ and __(DIRECTION)__ and __CCC__ and DDD and __MYCOMPANY_NAME__ and __YEAR__';
		$newstring = make_substitutions($chaine, $substit);
		print __METHOD__." ".$newstring."\n";
		$this->assertEquals($newstring, 'This is a string with theme constant eldy and ltr and C instead and D instead and '.$mysoc->name.' and '.dol_print_date(dol_now(), '%Y', 'gmt'));

		// Try mix HTML not HTML, no change on initial text
		$substit = array("__NOHTML__" => 'No html', "__HTML__" => '<b>HTML</b>');

		$chaine = "This is a text with\nNew line\nThen\n__NOHTML__\nThen\n__HTML__";
		$newstring = make_substitutions($chaine, $substit, $langs);
		print __METHOD__." ".$newstring."\n";
		$this->assertEquals("This is a text with\nNew line\nThen\nNo html\nThen\n<b>HTML</b>", $newstring, 'Test on make_substitutions with conversion of inserted values only');

		// Try mix HTML not HTML, accept to change initial text
		$substit = array("__NOHTML__" => 'No html', "__HTML__" => '<b>HTML</b>');

		$chaine = "This is a text with\nNew line\nThen\n__NOHTML__\nThen\n__HTML__";
		$newstring = make_substitutions($chaine, $substit, $langs, 1);
		print __METHOD__." ".$newstring."\n";
		$this->assertEquals("This is a text with<br>\nNew line<br>\nThen<br>\nNo html<br>\nThen<br>\n<b>HTML</b>", $newstring, 'Test on make_substitutions with full conversion of text accepted');


		// Try mix HTML into not HTML but no replaement is done
		$newstring = make_substitutions('¿Necesitas ayuda?', array('__SENDEREMAIL_SIGNATURE__' => '<br><strong>HTML content</strong>'), $langs, 1);
		print __METHOD__." ".$newstring."\n";
		$this->assertEquals('¿Necesitas ayuda?', $newstring);

		return true;
	}

	/**
	 * testDolStringIsGoodIso
	 *
	 * @return boolean
	 */
	public function testDolStringIsGoodIso()
	{
		global $conf, $langs;

		$chaine = 'This is an ISO string';
		$result = dol_string_is_good_iso($chaine);
		$this->assertEquals(1, $result);

		$chaine = 'This is a not ISO string '.chr(0);
		$result = dol_string_is_good_iso($chaine);
		$this->assertEquals(0, $result);

		return true;
	}

	/**
	 * testUtf8Check
	 *
	 * @return boolean
	 */
	public function testUtf8Check()
	{
		global $conf, $langs;

		$chaine = 'This is an UTF8 string with a é.';
		$result = utf8_check($chaine);
		$this->assertEquals(true, $result);

		$chaine = mb_convert_encoding('This is an UTF8 with a é.', 'ISO-8859-1', 'UTF-8');
		$result = utf8_check($chaine);
		$this->assertEquals(false, $result);

		return true;
	}

	/**
	 * testUtf8Valid
	 *
	 * @return boolean
	 */
	public function testUtf8Valid()
	{
		global $conf, $langs;

		$chaine = 'This is an UTF8 string with a é.';
		$result = utf8_valid($chaine);
		$this->assertEquals(true, $result);

		$chaine = mb_convert_encoding('This is an UTF8 with a é.', 'ISO-8859-1', 'UTF-8');
		$result = utf8_valid($chaine);
		$this->assertEquals(false, $result);

		return true;
	}

	/**
	 * testGetUserRemoteIP
	 *
	 * @return boolean
	 */
	public function testGetUserRemoteIP()
	{
		global $conf, $langs;

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
		$_SERVER['HTTP_CLIENT_IP'] = '5.6.7.8';
		$result = getUserRemoteIP();
		$this->assertEquals('1.2.3.4', $result);

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4<corrupted>';
		$_SERVER['HTTP_CLIENT_IP'] = '5.6.7.8';
		$result = getUserRemoteIP();
		$this->assertEquals('5.6.7.8', $result);

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '[1:2:3:4]';
		$_SERVER['HTTP_CLIENT_IP'] = '5.6.7.8';
		$result = getUserRemoteIP();
		$this->assertEquals('[1:2:3:4]', $result);

		return true;
	}

	/**
	 * testFetchObjectByElement
	 *
	 * @return boolean
	 */
	public function testFetchObjectByElement()
	{
		global $conf, $langs;

		$result = fetchObjectByElement(0, 'product');

		$this->assertIsObject($result);

		$hasvariantsmodule = array_key_exists('variants', $conf->modules);
		$originalvariantsmodule = $hasvariantsmodule ? $conf->modules['variants'] : null;

		try {
			$conf->modules['variants'] = 1;

			$productattribute = getElementProperties('product_attribute');
			$this->assertSame('variants', $productattribute['module']);
			$this->assertSame('variants/class', $productattribute['classpath']);
			$this->assertSame('ProductAttribute', $productattribute['classfile']);
			$this->assertSame('ProductAttribute', $productattribute['classname']);

			$productattributevalue = getElementProperties('product_attribute_value');
			$this->assertSame('variants', $productattributevalue['module']);
			$this->assertSame('variants/class', $productattributevalue['classpath']);
			$this->assertSame('ProductAttributeValue', $productattributevalue['classfile']);
			$this->assertSame('ProductAttributeValue', $productattributevalue['classname']);
			$this->assertSame('product_attribute', $productattributevalue['parent_element']);

			$this->assertInstanceOf(ProductAttribute::class, fetchObjectByElement(0, 'product_attribute'));
			$this->assertInstanceOf(ProductAttributeValue::class, fetchObjectByElement(0, 'product_attribute_value'));
		} finally {
			if ($hasvariantsmodule) {
				$conf->modules['variants'] = $originalvariantsmodule;
			} else {
				unset($conf->modules['variants']);
			}
		}

		return true;
	}

	/**
	 * testRoundUpToNextMultiple
	 *
	 * @return void
	 */
	public function testRoundUpToNextMultiple()
	{
		$this->assertEquals(40, roundUpToNextMultiple(39.5));
		$this->assertEquals(40, roundUpToNextMultiple(40));
		$this->assertEquals(45, roundUpToNextMultiple(40.4));
		$this->assertEquals(45, roundUpToNextMultiple(40.5));
		$this->assertEquals(45, roundUpToNextMultiple(44.5));

		$this->assertEquals(40, roundUpToNextMultiple(39.5, 10));
		$this->assertEquals(40, roundUpToNextMultiple(40, 10));
		$this->assertEquals(50, roundUpToNextMultiple(40.5, 10));
		$this->assertEquals(50, roundUpToNextMultiple(44.5, 10));

		$this->assertEquals(42, roundUpToNextMultiple(39.5, 6));
		$this->assertEquals(42, roundUpToNextMultiple(40, 6));
		$this->assertEquals(42, roundUpToNextMultiple(40.5, 6));
		$this->assertEquals(48, roundUpToNextMultiple(44.5, 6));
	}

	/**
	 * testNaturalSearch
	 *
	 * @return void
	 */
	public function testNaturalSearch()
	{
		global $db;

		$s = natural_search("t.field", "abc def");
		$this->assertEquals(" AND (t.field LIKE '%abc%' AND t.field LIKE '%def%')", $s);

		$s = natural_search("t.field", "'abc def' ghi");
		$this->assertEquals(" AND (t.field LIKE '%abc def%' AND t.field LIKE '%ghi%')", $s);

		$s = natural_search("t.field", "abc def,ghi", 3);				// mode 3 is to provide a list of string separated with coma
		$this->assertEquals(" AND (t.field IN ('abc def','ghi'))", $s);

		$s = natural_search("t.field", "'ab\'c' def','ghi', 'jkl'", 3);	// mode 3 is to provide a list of string separated with coma
		$this->assertEquals(" AND (t.field IN ('abc def','ghi','jkl'))", $s);

		$s = natural_search("t.field", "a,b", 3);						// mode 3 is to provide a list of string separated with coma
		$this->assertEquals(" AND (t.field IN ('a','b'))", $s);

		$s = natural_search("t.field", "A'@%B", 3);						// mode 3 is to provide a list of string separated with coma
		$this->assertEquals(" AND (t.field IN ('AB'))", $s);

		/*
		$s = $db->sanitize("a,b", 1);
		var_dump($s);
		$s = $db->sanitize("'a',b", 1);
		var_dump($s);
		$s = $db->sanitize("'a'b',c", 1);
		var_dump($s);
		*/

		$s = natural_search("t.field", "KØB", 3);						// mode 3 is to provide a list of string separated with coma
		$this->assertEquals(" AND (t.field IN ('KØB'))", $s);

		// A criteria with only '!' is searched as a string, a leading '!' followed by a text is an exclusion
		$s = natural_search("t.field", "Bonjour !");
		$this->assertEquals(" AND (t.field LIKE '%Bonjour%' AND t.field LIKE '%!%')", $s);

		$s = natural_search("t.field", "!!!");
		$this->assertEquals(" AND (t.field LIKE '%!!!%')", $s);

		$s = natural_search("t.field", "!abc");
		$this->assertEquals(" AND ((t.field NOT LIKE '%abc%' OR t.field IS NULL))", $s);

		// mode 1 is a numeric test, '!' or '!=' means "different of"
		$s = natural_search("t.field", "!34", 1);
		$this->assertEquals(" AND (t.field <> 34)", $s);

		$s = natural_search("t.field", "!= 34", 1);
		$this->assertEquals(" AND (t.field <> 34)", $s);

		$s = natural_search("t.field", ">=10 <20", 1);
		$this->assertEquals(" AND (t.field >= 10 AND t.field < 20)", $s);
	}

	/**
	 * testDolExplodeKeepIfQuotes
	 *
	 * @return void
	 */
	public function testDolExplodeKeepIfQuotes()
	{
		global $db;

		$result = dolExplodeKeepIfQuotes("a b");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b", $result[1]);

		$result = dolExplodeKeepIfQuotes("'a' 'b'");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b", $result[1]);

		$result = dolExplodeKeepIfQuotes("a 'b' c");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b", $result[1]);
		$this->assertEquals("c", $result[2]);

		$result = dolExplodeKeepIfQuotes("a b'c");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b'c", $result[1]);

		$result = dolExplodeKeepIfQuotes("a 'b'c");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b", $result[1]);
		$this->assertEquals("c", $result[2]);

		$result = dolExplodeKeepIfQuotes("a 'b c'");
		$this->assertEquals("a", $result[0]);
		$this->assertEquals("b c", $result[1]);

		$result = dolExplodeKeepIfQuotes("1 0");
		$this->assertEquals("1", $result[0]);
		$this->assertEquals("0", $result[1]);
	}



	/**
	 * testDolSanitizePathName
	 *
	 * @return void
	 */
	public function testDolSanitizePathName()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$s = '../aéa/bbb ccc/ddd';
		$result = dol_sanitizePathName($s);
		$this->assertEquals('_/aéa/bbb ccc/ddd', $result);

		$s = '../aéa/bbb ccc/ddd';
		$result = dol_sanitizePathName($s, '_', 1);
		$this->assertEquals('_/aea/bbb ccc/ddd', $result);

		$s = 'C:\ccc/d\'d"d$';
		$result = dol_sanitizePathName($s);
		$this->assertEquals('C:\ccc/d\'d_d_', $result);

		$s = 'C:\ccc/d\'d"d$';
		$result = dol_sanitizePathName($s);
		$this->assertEquals('C:\ccc/d\'d_d_', $result);

		$s = '/aaa/bbb -a -b';
		$result = dol_sanitizePathName($s);
		$this->assertEquals('/aaa/bbb _a _b', $result);

		$s = '/aaa/bbb -a -b';
		$result = dol_sanitizePathName($s, '_', 0, 1);
		$this->assertEquals('/aaa/bbb -a -b', $result);
	}

	/**
	 * testPrice
	 *
	 * @return void
	 */
	public function testPrice()
	{
		global $conf;

		// English formatting: SeparatorDecimal=. and SeparatorThousand=,
		$langsus = new Translate('', $conf);
		$langsus->setDefaultLang('en_US');
		$langsus->load('main');

		// Default rounding is min(MAIN_MAX_DECIMALS_UNIT, MAIN_MAX_DECIMALS_TOT) = min(5, 2) = 2 (checked in setUpBeforeClass)
		$this->assertEquals('1,000.00', price(1000, 0, $langsus));
		$this->assertEquals('0.00', price(0, 0, $langsus));
		$this->assertEquals('-1,000.00', price(-1000, 0, $langsus));
		$this->assertEquals('1,234.50', price(1234.5, 0, $langsus));
		// More decimals than the default rounding are kept, to not lose information
		$this->assertEquals('1,234.567', price(1234.567, 0, $langsus));

		// French formatting: SeparatorDecimal=, and SeparatorThousand=Space
		$langsfr = new Translate('', $conf);
		$langsfr->setDefaultLang('fr_FR');
		$langsfr->load('main');

		$this->assertEquals('1 234,50', price(1234.5, 0, $langsfr));

		// HTML mode replaces spaces with &nbsp;
		$this->assertEquals('1&nbsp;234,50', price(1234.5, 1, $langsfr));

		// International separators when $outlangs = 'none'
		$this->assertEquals('1234.50', price(1234.5, 0, 'none'));

		// forcerounding forces the exact number of decimals shown (0 forces rounding to unit)
		$this->assertEquals('1,235', price(1234.5, 0, $langsus, 1, -1, 0));
		// 'MU' forces MAIN_MAX_DECIMALS_UNIT (5, checked in setUpBeforeClass)
		$this->assertEquals('1,234.56789', price(1234.56789, 0, $langsus, 1, -1, 'MU'));

		// Currency symbol placement: USD is shown before the amount, EUR after
		$this->assertEquals('$1,000.00', price(1000, 0, $langsus, 1, -1, -1, 'USD'));
		$this->assertEquals('1,000.00 €', price(1000, 0, $langsus, 1, -1, -1, 'EUR'));
	}

	/**
	 * testDolPrintDate
	 *
	 * @return void
	 */
	public function testDolPrintDate()
	{
		// Timestamp for 2020-07-01 00:00:01 UTC (same value already used and verified in testDolGetDate)
		$timestamp = 1593561601;

		$this->assertEquals('', dol_print_date('', 'standard', true), 'Empty input must return empty string');
		$this->assertEquals('1970-01-01 00:00:00', dol_print_date(0, 'standard', true), 'Timestamp 0 is a valid date (1970-01-01)');

		// Format shortcuts that are not language-sensitive
		$this->assertEquals('2020-07-01', dol_print_date($timestamp, 'dayrfc', true));
		$this->assertEquals('2020-07-01 00:00:01', dol_print_date($timestamp, 'standard', true));
		$this->assertEquals('2020-07-01T00:00:01Z', dol_print_date($timestamp, 'dayhourrfc', true));
		$this->assertEquals('20200701000001', dol_print_date($timestamp, 'dayhourlog', true));

		// A literal (non-shortcut) strftime-style format string
		$this->assertEquals('01/07/2020 00:00', dol_print_date($timestamp, '%d/%m/%Y %H:%M', true));

		// tzoutput=false uses the PHP server timezone instead of GMT: forced to UTC here so both must match
		$savtz = date_default_timezone_get();
		date_default_timezone_set('UTC');
		$this->assertEquals('2020-07-01 00:00:01', dol_print_date($timestamp, 'standard', false));
		date_default_timezone_set($savtz);
	}

	/**
	 * testDolStrlenDolSubstr
	 *
	 * @return void
	 */
	public function testDolStrlenDolSubstr()
	{
		$this->assertEquals(0, dol_strlen(null), 'dol_strlen(null) must be 0, not an error');
		$this->assertEquals(0, dol_strlen(''));
		$this->assertEquals(3, dol_strlen('abc'));
		$this->assertEquals(2, dol_strlen('éà'), 'dol_strlen must count characters, not bytes');

		$this->assertEquals('Hello', dol_substr('Hello World', 0, 5));
		$this->assertEquals('World', dol_substr('Hello World', 6));
		$this->assertEquals('éà', dol_substr('éàüö', 0, 2), 'dol_substr must cut on characters, not bytes');
		// $trunconbytes=1: length is a max of bytes instead of a max of characters
		$this->assertEquals('Hel', dol_substr('Hello', 0, 3, '', 1));
	}

	/**
	 * testVatrate
	 *
	 * @return void
	 */
	public function testVatrate()
	{
		global $conf, $langs;

		$oldlangs = $langs;
		$newlangs = new Translate('', $conf);
		$newlangs->setDefaultLang('en_US');
		$newlangs->load('main');
		$langs = $newlangs;

		$this->assertEquals('20', vatrate('20'), 'No addpercent asked and no % in input');
		$this->assertEquals('20%', vatrate('20', true), 'addpercent=true adds the % sign');
		$this->assertEquals('20%', vatrate('20%'), 'A % already in the rate auto-enables addpercent');

		// info_bits&1 (French NPR) with default usestarfornpr=0 still shows the '*'
		$this->assertEquals('8.5% *', vatrate('8.5', true, 1));
		// usestarfornpr=-1 means never show the star, even for a NPR rate
		$this->assertEquals('8.5%', vatrate('8.5', true, 1, -1));

		// A trailing '(CODE)' note is extracted and re-appended after formatting
		$this->assertEquals('8.5 (NPR)', vatrate('8.5 (NPR)'));
		// In HTML mode, the note is wrapped in a span
		$this->assertEquals('8.5% <span class="opacitymedium small">(NPR)</span>', vatrate('8.5 (NPR)', true, 0, 0, 1));

		// A rate with '/' (multiple combined rates) is never reformatted by price(), just passed through
		$this->assertEquals('9/9/9', vatrate('9/9/9'));

		$langs = $oldlangs;
	}

	/**
	 * testYn
	 *
	 * @return void
	 */
	public function testYn()
	{
		global $conf, $langs;

		$oldlangs = $langs;
		$newlangs = new Translate('', $conf);
		$newlangs->setDefaultLang('en_US');
		$newlangs->load('main');
		$langs = $newlangs;

		// format=1 (default): capitalized Yes/No
		$this->assertEquals('Yes', yn(1));
		$this->assertEquals('No', yn(0));
		// format=0: lowercase yes/no
		$this->assertEquals('yes', yn(true, 0));
		$this->assertEquals('no', yn(false, 0));
		// String values 'yes'/'no' are also accepted
		$this->assertEquals('Yes', yn('yes'));
		$this->assertEquals('No', yn('no'));
		// format=2: checkbox only
		$this->assertEquals('<input type="checkbox" value="1" checked disabled>', yn(1, 2));
		$this->assertEquals('<input type="checkbox" value="0" disabled>', yn(0, 2));
		// format=3: checkbox + text
		$this->assertEquals('<input type="checkbox" value="1" checked disabled> Yes', yn(1, 3));
		// color=1: wrap in a <span> colored 'ok' or 'error'
		$this->assertEquals('<span class="ok">Yes</span>', yn(1, 1, 1));
		$this->assertEquals('<span class="error">No</span>', yn(0, 1, 1));
		// color=2: always use 'ok' styling, even for a "No" value
		$this->assertEquals('<span class="ok">No</span>', yn(0, 1, 2));
		// format=4 (or non-numeric): use a picto instead of text
		$this->assertStringContainsStringIgnoringCase('fa-check', yn(1, 4));
		$this->assertStringContainsStringIgnoringCase('fa-times', yn(0, 4));

		$langs = $oldlangs;
	}

	/**
	 * testColorIsLight
	 *
	 * @return void
	 */
	public function testColorIsLight()
	{
		$this->assertEquals(-1, colorIsLight(''), 'Empty/invalid color must return -1');
		$this->assertEquals(1, colorIsLight('FFFFFF'), 'White (hex) is light');
		$this->assertEquals(0, colorIsLight('000000'), 'Black (hex) is dark');
		$this->assertEquals(1, colorIsLight('255,255,255'), 'White (comma RGB) is light');
		$this->assertEquals(0, colorIsLight('0,0,0'), 'Black (comma RGB) is dark');
		$this->assertEquals(0, colorIsLight('123456'), 'A dark-ish arbitrary color');
	}

	/**
	 * testGetExdir
	 *
	 * @return void
	 */
	public function testGetExdir()
	{
		// New usage: modulepart not in the legacy numeric-path list, ref is used directly (sanitized)
		$obj = new stdClass();
		$obj->ref = 'INV2024-0001';
		$obj->id = 5;
		$this->assertEquals('INV2024-0001', get_exdir(0, 0, 0, 1, $obj, 'facture'));
		$this->assertEquals('INV2024-0001/', get_exdir(0, 0, 0, 0, $obj, 'facture'), 'withoutslash=0 adds a trailing slash');

		// New usage, no ref: falls back to the object id
		$obj2 = new stdClass();
		$obj2->ref = '';
		$obj2->id = 42;
		$this->assertEquals('42', get_exdir(0, 0, 0, 1, $obj2, 'facture'));

		// Legacy numeric path: 'mailing' is one of the modules using the old per-digit subdirectory split
		$this->assertEquals('5/1/0/', get_exdir('015', 3, 0, 0, null, 'mailing'), 'Level 3 splits the last 3 digits into 3 subdirs');
		$this->assertEquals('5/', get_exdir('015', 1, 0, 0, null, 'mailing'), 'Level 1 keeps only the last digit');
		// Level not given (0): 'cheque' is in the legacy list and forces level=2 automatically
		$this->assertEquals('5/1/', get_exdir('015', 0, 0, 0, null, 'cheque'));
	}

	/**
	 * testDolPrintSize
	 *
	 * @return void
	 */
	public function testDolPrintSize()
	{
		global $conf, $langs;

		$oldlangs = $langs;
		$newlangs = new Translate('', $conf);
		$newlangs->setDefaultLang('en_US');
		$newlangs->load('main');
		$langs = $newlangs;

		// Below the 10240 threshold, size is always kept in bytes regardless of $shortvalue
		$this->assertEquals('500 Bytes', dol_print_size(500));
		$this->assertEquals('500 Bytes', dol_print_size(500, 1));

		// Above the threshold, $shortvalue=1 converts to Kilobytes (rounded)
		$this->assertEquals('20 Kilobytes', dol_print_size(20000, 1));
		$this->assertEquals('20 Kb', dol_print_size(20000, 1, 1), '$shortunit=1 uses the short unit label');

		// $shortvalue=0 (default) never converts, even for a large size
		$this->assertEquals('20000 Bytes', dol_print_size(20000, 0));
		$this->assertEquals('20000 b.', dol_print_size(20000, 0, 1));

		$langs = $oldlangs;
	}

	/**
	 * testDolGetFirstLastname
	 *
	 * @return void
	 */
	public function testDolGetFirstLastname()
	{
		$this->assertEquals('John Smith', dolGetFirstLastname('John', 'Smith', 1), 'nameorder=1: firstname then lastname');
		$this->assertEquals('Smith John', dolGetFirstLastname('John', 'Smith', 0), 'nameorder=0: lastname then firstname');
		$this->assertEquals('John', dolGetFirstLastname('John', 'Smith', 2), 'nameorder=2: firstname only');
		$this->assertEquals('Smith', dolGetFirstLastname('', 'Smith', 3), 'nameorder=3: firstname if defined else lastname (here empty firstname)');
		$this->assertEquals('John', dolGetFirstLastname('John', '', 3), 'nameorder=3: firstname if defined');
		$this->assertEquals('Smith', dolGetFirstLastname('John', 'Smith', 4), 'nameorder=4: lastname only');
		$this->assertEquals('John', dolGetFirstLastname('John', '', 5), 'nameorder=5: lastname if defined else firstname (here empty lastname)');
		$this->assertEquals('Smith', dolGetFirstLastname('', 'Smith', 5), 'nameorder=5: lastname if defined');
		// nameorder=-1 (auto) falls back to MAIN_FIRSTNAME_NAME_POSITION, default is firstname+lastname
		$this->assertEquals('John Smith', dolGetFirstLastname('John', 'Smith', -1));
	}

	/**
	 * testJsonOrUnserialize
	 *
	 * @return void
	 */
	public function testJsonOrUnserialize()
	{
		// Valid JSON is decoded as-is (object and array forms)
		$this->assertEquals(array('a' => 1, 'b' => 'x'), jsonOrUnserialize('{"a":1,"b":"x"}'));
		$this->assertEquals(array(1, 2, 3), jsonOrUnserialize('[1,2,3]'));

		// A legacy PHP-serialized string (not valid JSON) falls back to unserialize()
		$this->assertEquals(array('a' => 1), jsonOrUnserialize('a:1:{s:1:"a";i:1;}'));

		// A string that is neither valid JSON nor a valid serialized value returns false
		$this->assertFalse(@jsonOrUnserialize('not valid at all'));
	}

	/**
	 * testPictoFromLangcode
	 *
	 * @return void
	 */
	public function testPictoFromLangcode()
	{
		$this->assertEquals('', picto_from_langcode(''));
		$this->assertEquals('<span class="fa fa-language"></span>', picto_from_langcode('auto'));

		// 'fr_CA' is one of the special-cased codes using a specific flag (Martinique)
		$this->assertEquals('<span class="flag-sprite mq" title="fr_CA"></span>', picto_from_langcode('fr_CA'));

		// Generic 'xx_YY' code: flag is derived from the country part (YY)
		$this->assertEquals('<span class="flag-sprite us" title="en_US"></span>', picto_from_langcode('en_US'));

		// A bare 2-letter country code (no underscore) is used as-is
		$this->assertEquals('<span class="flag-sprite fr" title="FR"></span>', picto_from_langcode('FR'));

		// $notitlealt=1 removes the title attribute
		$this->assertEquals('<span class="flag-sprite us"></span>', picto_from_langcode('en_US', '', 1));

		// A 'class="..."' in $moreatt is merged into the span's own class instead of being added as a separate attribute
		$this->assertEquals('<span class="flag-sprite us saturatemedium" title="en_US"></span>', picto_from_langcode('en_US', 'class="saturatemedium"'));

		// Any other attribute in $moreatt is kept as a separate attribute
		$this->assertEquals('<span class="flag-sprite us" style="float: right" title="en_US"></span>', picto_from_langcode('en_US', 'style="float: right"'));
	}

	/**
	 * testGetElementProperties
	 *
	 * @return void
	 */
	public function testGetElementProperties()
	{
		// Generic path: no '@'/'_' parsing, no special case branch, so classfile/classname are completed
		// from subelement (classfile=strtolower(subelement), classname=ucfirst(subelement))
		$properties = getElementProperties('project');
		$this->assertEquals('project', $properties['element']);
		$this->assertEquals('projet', $properties['module']);
		$this->assertEquals('project', $properties['subelement']);
		$this->assertEquals('projet', $properties['table_element']);
		$this->assertEquals('projet/class', $properties['classpath']);
		$this->assertEquals('project', $properties['classfile']);
		$this->assertEquals('Project', $properties['classname']);

		// 'myobject@mymodule' syntax to ask a resource from an external module: note that table_element
		// keeps the full original string (it is never cleaned of the '@mymodule' part)
		$properties = getElementProperties('myobject@mymodule');
		$this->assertEquals('myobject', $properties['element']);
		$this->assertEquals('mymodule', $properties['module']);
		$this->assertEquals('myobject', $properties['subelement']);
		$this->assertEquals('mymodule_myobject', $properties['table_element']);
		$this->assertEquals('mymodule/class', $properties['classpath']);
		$this->assertEquals('myobject', $properties['classfile']);
		$this->assertEquals('Myobject', $properties['classname']);

		// 'myobject_mysubobject' syntax: element/module resolved from the string, but the specific
		// 'project_task' case branch then overrides module (projet, not project) and table_element
		$properties = getElementProperties('project_task');
		$this->assertEquals('project', $properties['element']);
		$this->assertEquals('projet', $properties['module']);
		$this->assertEquals('task', $properties['subelement']);
		$this->assertEquals('projet_task', $properties['table_element']);
		$this->assertEquals('projet/class', $properties['classpath']);
		$this->assertEquals('task', $properties['classfile']);
		$this->assertEquals('Task', $properties['classname']);

		// Generic '...det' fallback (no dedicated case branch for this fictional module): module and
		// subelement are stripped of the 'det' suffix, but element is not, and classname keeps the raw
		// (non-capitalized) result of the suffix replacement since it is not empty afterwards
		$properties = getElementProperties('myobjectdet');
		$this->assertEquals('myobjectdet', $properties['element']);
		$this->assertEquals('myobject', $properties['module']);
		$this->assertEquals('myobject', $properties['subelement']);
		$this->assertEquals('myobjectdet', $properties['table_element']);
		$this->assertEquals('myobject/class', $properties['classpath']);
		$this->assertEquals('myobject', $properties['classfile']);
		$this->assertEquals('myobjectLine', $properties['classname']);

		// 'contratdet': the generic '...det' fallback runs first (module=contrat is in the list of
		// modules using "Ligne" instead of "Line", so classname=contratLigne), then the dedicated
		// 'contratdet' case branch only adds parent_element on top, it does not touch classname/classfile
		$properties = getElementProperties('contratdet');
		$this->assertEquals('contrat', $properties['module']);
		$this->assertEquals('contrat', $properties['subelement']);
		$this->assertEquals('contratdet', $properties['table_element']);
		$this->assertEquals('contrat', $properties['parent_element']);
		$this->assertEquals('contrat/class', $properties['classpath']);
		$this->assertEquals('contrat', $properties['classfile']);
		$this->assertEquals('contratLigne', $properties['classname']);

		// 'facturedet': same generic fallback runs first, but this time the dedicated 'facturedet' case
		// branch overrides classpath (fuller 'compta/facture/class' path) and classname (capitalized
		// 'FactureLigne' instead of the generic fallback's lowercase 'factureLigne')
		$properties = getElementProperties('facturedet');
		$this->assertEquals('facture', $properties['module']);
		$this->assertEquals('facturedet', $properties['table_element']);
		$this->assertEquals('facture', $properties['parent_element']);
		$this->assertEquals('compta/facture/class', $properties['classpath']);
		$this->assertEquals('facture', $properties['classfile']);
		$this->assertEquals('FactureLigne', $properties['classname']);
		// facture is a core module, always configured with an output directory
		$this->assertNotEmpty($properties['dir_output']);

		// 'action'/'actioncomm' special case: note how table_element is corrected to 'actioncomm' even
		// though the input 'action' is kept as-is in element, and subelement is capitalized 'Actioncomm'
		$properties = getElementProperties('action');
		$this->assertEquals('action', $properties['element']);
		$this->assertEquals('agenda', $properties['module']);
		$this->assertEquals('Actioncomm', $properties['subelement']);
		$this->assertEquals('actioncomm', $properties['table_element']);
		$this->assertEquals('comm/action/class', $properties['classpath']);
		$this->assertEquals('actioncomm', $properties['classfile']);
		$this->assertEquals('Actioncomm', $properties['classname']);

		// Variants elements: the 2nd segment ('attribute') collides with the PHP 8 native
		// Attribute class, so a wrong resolution here is a fatal TypeError, not a soft failure.
		$properties = getElementProperties('product_attribute');
		$this->assertEquals('variants', $properties['module'], 'product_attribute module');
		$this->assertEquals('variants/class', $properties['classpath'], 'product_attribute classpath');
		$this->assertEquals('ProductAttribute', $properties['classfile'], 'product_attribute classfile');
		$this->assertEquals('ProductAttribute', $properties['classname'], 'product_attribute classname');
		$this->assertEquals('product_attribute', $properties['table_element'], 'product_attribute table_element');

		$properties = getElementProperties('product_attribute_value');
		$this->assertEquals('ProductAttributeValue', $properties['classname'], 'product_attribute_value classname');
		$this->assertEquals('variants/class', $properties['classpath'], 'product_attribute_value classpath');

		$properties = getElementProperties('product_attribute_combination');
		$this->assertEquals('ProductCombination', $properties['classname'], 'product_attribute_combination classname');
		$this->assertEquals('variants/class', $properties['classpath'], 'product_attribute_combination classpath');

		$properties = getElementProperties('product_attribute_combination2val');
		$this->assertEquals('ProductCombination2ValuePair', $properties['classname'], 'combination2val classname');

		// The price level class lives inside ProductCombination.class.php
		$properties = getElementProperties('product_attribute_combination_price_level');
		$this->assertEquals('ProductCombination', $properties['classfile'], 'price level classfile');
		$this->assertEquals('ProductCombinationLevel', $properties['classname'], 'price level classname');
	}

	/**
	 * testFetchObjectByElementNeverInstantiatesInternalClass
	 *
	 * @return void
	 */
	public function testFetchObjectByElementNeverInstantiatesInternalClass()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savmodules = $conf->modules;
		$conf->modules['variants'] = 'variants';

		// Before the fix, this resolved to the native PHP 8 'Attribute' class and raised
		// TypeError: Attribute::__construct(): Argument #1 ($flags) must be of type int.
		$object = fetchObjectByElement(0, 'product_attribute_combination');
		$this->assertInstanceOf('ProductCombination', $object, 'fetchObjectByElement product_attribute_combination');

		$object = fetchObjectByElement(0, 'product_attribute');
		$this->assertInstanceOf('ProductAttribute', $object, 'fetchObjectByElement product_attribute');

		// Any unknown element whose subelement is the name of a PHP class reaches the same trap:
		// the default rules of getElementProperties() build classname from the subelement, so
		// 'product_error' resolves to the native 'Error' class of an enabled module.
		$this->assertEquals('Error', getElementProperties('product_error')['classname'], 'product_error resolves to a PHP internal class');
		$this->assertEquals(-1, fetchObjectByElement(0, 'product_error'), 'a PHP internal class is never instantiated');

		$conf->modules = $savmodules;
	}

	/**
	 * testFetchObjectByElementOfTheOldCategorieName
	 *
	 * @return void
	 */
	public function testFetchObjectByElementOfTheOldCategorieName()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savmodules = $conf->modules;
		$conf->modules['categorie'] = 'categorie';

		// selectForForms() asks for strtolower() of the class name of a link extrafield, 'Categorie'
		$this->assertSame(getElementProperties('category'), getElementProperties('categorie'));
		$this->assertInstanceOf('Categorie', fetchObjectByElement(0, 'categorie'));

		$conf->modules = $savmodules;
	}

	/**
	 * testDolGetFicheHeadMoreTabsIsAccessible
	 *
	 * @return void
	 */
	public function testDolGetFicheHeadMoreTabsIsAccessible()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/html.lib.php';

		$savedconsts = array();
		foreach (array('MAIN_MAXTABS_IN_CARD', 'MAIN_OPTIMIZEFORTEXTBROWSER') as $constname) {
			$savedconsts[$constname] = (property_exists($conf->global, $constname) ? getDolGlobalString($constname) : null);
		}
		$conf->global->MAIN_MAXTABS_IN_CARD = 2;
		$conf->global->MAIN_OPTIMIZEFORTEXTBROWSER = 0;

		$links = array();
		for ($i = 0; $i < 5; $i++) {
			$links[$i] = array('/test.php?tab='.$i, 'Tab'.$i, 'tab'.$i);
		}
		$out = dol_get_fiche_head($links, 'tab0', '', 0, '', 0, '', '', 0, 'unittest');

		foreach ($savedconsts as $constname => $constvalue) {
			if ($constvalue === null) {
				unset($conf->global->$constname);
			} else {
				$conf->global->$constname = $constvalue;
			}
		}

		// The "+" must be operable without a mouse and announce the list it opens
		$this->assertSame(1, preg_match('/<a href="#" class="[^"]*moretab[^"]*" role="button" aria-haspopup="true" aria-expanded="false" aria-controls="moretabsListunittest">/', $out));
		$this->assertStringContainsString('id="moretabsListunittest"', $out);
		$this->assertStringContainsString('e.preventDefault()', $out);
		$this->assertStringContainsString("'Escape'", $out);
		$this->assertStringNotContainsString('console.log', $out);
	}

	/**
	 * testDolGetButtonActionDeleteAddsTokenWhateverTheButtonStyle
	 *
	 * @return void
	 */
	public function testDolGetButtonActionDeleteAddsTokenWhateverTheButtonStyle()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/html.lib.php';

		$savedconst = (property_exists($conf->global, 'MAIN_BUTTON_SHOW_FULL_TITLE') ? getDolGlobalString('MAIN_BUTTON_SHOW_FULL_TITLE') : null);

		$outs = [];
		foreach ([0, 1] as $fulltitle) {
			$conf->global->MAIN_BUTTON_SHOW_FULL_TITLE = $fulltitle;
			$outs[$fulltitle] = [
				'delete' => dolGetButtonAction('Delete', 'Delete', 'delete', '/test.php?id=1&action=delete', '', 1),
				'danger' => dolGetButtonAction('Danger', 'Danger', 'danger', '/test.php?id=1&action=disable', '', 1),
				'withtoken' => dolGetButtonAction('Delete', 'Delete', 'delete', '/test.php?id=1&action=delete&token=abc', '', 1),
			];
		}

		if ($savedconst === null) {
			unset($conf->global->MAIN_BUTTON_SHOW_FULL_TITLE);
		} else {
			$conf->global->MAIN_BUTTON_SHOW_FULL_TITLE = $savedconst;
		}

		// A delete/danger link triggers a sensitive GET action: main.inc.php refuses it without token
		foreach ($outs as $fulltitle => $out) {
			$this->assertStringContainsString('token=', $out['delete'], 'MAIN_BUTTON_SHOW_FULL_TITLE='.$fulltitle);
			$this->assertStringContainsString('token=', $out['danger'], 'MAIN_BUTTON_SHOW_FULL_TITLE='.$fulltitle);
			$this->assertSame(1, substr_count($out['withtoken'], 'token='), 'MAIN_BUTTON_SHOW_FULL_TITLE='.$fulltitle);
		}
	}

	/**
	 * testGetSqlFilterEventsOfExternalUser
	 *
	 * @return void
	 */
	public function testGetSqlFilterEventsOfExternalUser()
	{
		global $conf, $db;
		$conf = $this->savconf;
		$db = $this->savdb;

		$savedmodule = $conf->modules['ticket'] ?? null;

		$externaluser = new User($db);
		$externaluser->socid = 123;

		// The table llx_ticket exists only once the module Ticket was enabled
		unset($conf->modules['ticket']);
		$sqlwithoutmodule = getSqlFilterEventsOfExternalUser($externaluser, 'a.');
		$conf->modules['ticket'] = 'ticket';
		$sqlwithmodule = getSqlFilterEventsOfExternalUser($externaluser, 'a.');

		if ($savedmodule === null) {
			unset($conf->modules['ticket']);
		} else {
			$conf->modules['ticket'] = $savedmodule;
		}

		$this->assertSame('', getSqlFilterEventsOfExternalUser(new User($db), 'a.'), 'No filter for an internal user');
		$this->assertStringNotContainsString(MAIN_DB_PREFIX.'ticket', $sqlwithoutmodule);
		$this->assertStringContainsString("a.elementtype <> 'ticket'", $sqlwithoutmodule, 'Events of tickets stay hidden');
		$this->assertSame(substr_count($sqlwithoutmodule, '('), substr_count($sqlwithoutmodule, ')'));
		$this->assertStringContainsString(MAIN_DB_PREFIX.'ticket as tkext WHERE tkext.fk_soc = 123', $sqlwithmodule);
		$this->assertSame(substr_count($sqlwithmodule, '('), substr_count($sqlwithmodule, ')'));
	}
}
