<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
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
 *      \file       test/phpunit/ImportTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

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


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ImportTest extends CommonClassTest
{
	/**
	 * Calculations preserve precedence and normalize source decimals before rounding.
	 *
	 * @return void
	 */
	public function testCalculatedImportArithmetic()
	{
		require_once DOL_DOCUMENT_ROOT.'/imports/class/importformula.class.php';

		$cases = array(
			array('[F] * 1,1', '10,00', null, '11'),
			array('[F] * 1.1', '12.50', 2, '13.75'),
			array('[F] + 2 * (3 - 1)', '0', null, '4'),
			array('-(-[F]) / 2', '-4,50', null, '-2.25'),
			array('[F]', '1,234', 2, '1.23'),
			array('[F]', '1.235', 2, '1.24'),
			array('[F]', '-1,235', 2, '-1.24'),
			array('[F]', '2.5', 0, '3'),
			array('[F]', '-2.5', 0, '-3'),
			array('[F]', '1,234567895', 8, '1.2345679'),
			array('[F] * 3', '0.005', 2, '0.02'),
			array('(+[F] + .5) * 2', ',25', null, '1.5'),
		);
		foreach ($cases as $case) {
			list($expression, $value, $precision, $expected) = $case;
			$formula = new ImportFormula($expression, $precision);
			foreach (array(str_replace('.', ',', $value), str_replace(',', '.', $value)) as $source) {
				$record = array(5 => array('val' => $source, 'type' => 1));
				$this->assertSame($expected, $formula->evaluate($record), $expression.' with '.$source);
				$this->assertSame($source, $record[5]['val']);
			}
		}
		$formula = new ImportFormula('[AA] + [Z]');
		$this->assertSame('5', $formula->evaluate(array(26 => array('val' => '2', 'type' => 1), 25 => array('val' => '3', 'type' => 1))));
		$formula = new ImportFormula('[F] / 2');
		$this->assertSame('0.6175', $formula->evaluate(array(5 => array('val' => '1.235', 'type' => 1))));
	}

	/**
	 * Unrounded source references copy text unchanged while arithmetic stays numeric.
	 *
	 * @return void
	 */
	public function testCalculatedImportSourceReference()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';

		$mapping = array('version' => 2, 'columns' => array(), 'static' => array(), 'calculated' => array(array('target' => 'sp.ref_fourn', 'expression' => '[A]', 'rounding' => null)));
		$decoded = import_decode_mapping(json_encode($mapping));
		$this->assertSame('', import_validate_mapping(array(), array(), array('sp.ref_fourn' => 'Vendor SKU*'), $decoded['calculated'], 2));
		$formulas = import_compile_calculated_values($decoded['calculated'], 2);
		foreach (array(0, 1) as $base) {
			foreach (array('A-19-STRIP42-1', '00123', '12,50', '0', '') as $value) {
				$record = array($base => array('val' => $value, 'type' => 1), $base + 1 => array('val' => 'other', 'type' => 1));
				$prepared = import_prepare_generated_values($record, 2, $base, array(), $formulas);
				$this->assertSame('', $prepared['error']);
				$this->assertSame(array('val' => $value, 'type' => 1), $prepared['record'][$base + 2]);
			}
			$record = array($base + 1 => array('val' => 'other', 'type' => 1));
			$prepared = import_prepare_generated_values($record, 2, $base, array(), $formulas);
			$this->assertSame('ImportInvalidFormulaColumn', $prepared['error']);
		}
		$formula = new ImportFormula('[A]', 2);
		$this->assertSame('1.24', $formula->evaluate(array(array('val' => '1,235', 'type' => 1))));
		foreach (array(new ImportFormula('[A]', 2), new ImportFormula('[A] + 0')) as $numericformula) {
			try {
				$numericformula->evaluate(array(array('val' => 'A-19-STRIP42-1', 'type' => 1)));
				$this->fail('Arithmetic and rounding must still reject non-numeric source values');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('ImportInvalidFormulaValue', $e->getMessage());
			}
		}
	}

	/**
	 * Text templates concatenate original source strings and persist in import profiles.
	 *
	 * @return void
	 */
	public function testCalculatedImportTextTemplates()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/imports/class/importformula.class.php';

		foreach (array('00123', '12,50', 'part [A]', '', '0') as $value) {
			$formula = new ImportFormula('ASM_[F]');
			$this->assertSame('ASM_'.$value, $formula->evaluate(array(5 => array('val' => $value, 'type' => 1))));
		}
		$formula = new ImportFormula('ASM_[A]_[AA]_end');
		$this->assertSame('ASM_001_été_end', $formula->evaluate(array(0 => array('val' => '001', 'type' => 1), 26 => array('val' => 'été', 'type' => 1))));
		$mapping = array('version' => 2, 'columns' => array(), 'static' => array(), 'calculated' => array(array('target' => 'p.ref', 'expression' => 'ASM_[F]', 'rounding' => null)));
		$decoded = import_decode_mapping(json_encode($mapping));
		$this->assertSame($mapping['calculated'], $decoded['calculated']);
		$this->assertSame('', import_validate_mapping(array(), array(), array('p.ref' => 'Ref'), $decoded['calculated'], 6));
		$formulas = import_compile_calculated_values($decoded['calculated'], 6);
		foreach (array(0, 1) as $base) {
			$record = array($base => array('val' => 'P1', 'type' => 1), $base + 5 => array('val' => '00123', 'type' => 1));
			$prepared = import_prepare_generated_values($record, 6, $base, array(), $formulas);
			$this->assertSame('', $prepared['error']);
			$this->assertSame(array('val' => 'ASM_00123', 'type' => 1), $prepared['record'][$base + 6]);
			unset($record[$base + 5]);
			$prepared = import_prepare_generated_values($record, 6, $base, array(), $formulas);
			$this->assertSame('ImportInvalidFormulaColumn', $prepared['error']);
			$this->assertSame($record, $prepared['record']);
		}
		$rounded = array(array('target' => 'p.ref', 'expression' => 'ASM_[F]', 'rounding' => 2));
		$this->assertSame('ImportInvalidRounding', import_validate_mapping(array(), array(), array('p.ref' => 'Ref'), $rounded));
		$formula = new ImportFormula('ASM_[A]_[A]');
		try {
			$formula->evaluate(array(array('val' => str_repeat('x', 40000), 'type' => 1)));
			$this->fail('Oversized template result must be rejected');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('ImportFormulaResultTooLarge', $e->getMessage());
		}
	}

	/**
	 * REPLACE uses literal case-sensitive strings, including quoted Unicode text.
	 *
	 * @return void
	 */
	public function testCalculatedImportReplacement()
	{
		require_once DOL_DOCUMENT_ROOT.'/imports/class/importformula.class.php';

		$cases = array(
			array('REPLACE([A], "old", "new")', 'old OLD old', 'new OLD new'),
			array('REPLACE([A], "a,b", "c,d")', 'a,b a,b', 'c,d c,d'),
			array('REPLACE([A]; "old"; "new")', 'old OLD old', 'new OLD new'),
			array('REPLACE([A]; "."; ",")', '1.2.3', '1,2,3'),
			array('REPLACE([A]; "été"; "hiver")', 'été été', 'hiver hiver'),
			array('REPLACE([A]; "\\""; "\\\\")', 'a"b', 'a\\b'),
			array("REPLACE([A]; 'x'; '')", 'xxx', ''),
			array('REPLACE([A]; "old"; "new")', '', ''),
		);
		foreach ($cases as $case) {
			list($expression, $value, $expected) = $case;
			$formula = new ImportFormula($expression);
			$this->assertSame($expected, $formula->evaluate(array(array('val' => $value, 'type' => 1))));
		}
	}

	/**
	 * Invalid syntax and precision cannot become runnable profile mappings.
	 *
	 * @return void
	 */
	public function testCalculatedImportProfileValidation()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';

		$targets = array('p.ref' => 'Ref', 'p.tosell' => 'Sell', 'p.price' => 'Price');
		$mapping = array('version' => 2, 'columns' => array(1 => 'p.ref'), 'static' => array(array('target' => 'p.tosell', 'value' => '0')), 'calculated' => array(array('target' => 'p.price', 'expression' => '[F] * 1,1', 'rounding' => 2)));
		$decoded = import_decode_mapping(json_encode($mapping));
		$this->assertSame($mapping['calculated'], $decoded['calculated']);
		$this->assertSame('', import_validate_mapping($decoded['columns'], $decoded['static'], $targets, $decoded['calculated'], 6));
		$this->assertSame('ImportDuplicateTarget', import_validate_mapping(array(1 => 'p.price'), array(), $targets, $decoded['calculated']));
		$this->assertSame('ImportDuplicateTarget', import_validate_mapping(array(), array(array('target' => 'p.price', 'value' => '0')), $targets, $decoded['calculated']));
		$this->assertSame('ImportInvalidFormulaColumn', import_validate_mapping(array(), array(), $targets, $decoded['calculated'], 5));
		unset($mapping['calculated'][0]['rounding']);
		$decoded = import_decode_mapping(json_encode($mapping));
		$this->assertSame(null, $decoded['calculated'][0]['rounding']);
		$legacy = import_decode_mapping('1=p.ref');
		$this->assertSame(array(), $legacy['calculated']);
		$legacy = import_decode_mapping('{"version":1,"columns":{},"static":[]}');
		$this->assertSame(array(), $legacy['calculated']);

		foreach (array('[A]; phpinfo()', '$conf', '[A] ** 2', '[A] % 2', 'ROUND([A]; 2)', '[A] +', '()', '[A][B]', 'REPLACE([A]; REPLACE([B]; "a"; "b"); "c")', 'REPLACE([A]; "a"; [B])', 'REPLACE([A], "a"; "b")', str_repeat('(', 41).'1'.str_repeat(')', 41)) as $expression) {
			$row = array(array('target' => 'p.price', 'expression' => $expression, 'rounding' => null));
			$this->assertSame('ImportInvalidFormula', import_validate_mapping(array(), array(), $targets, $row), $expression);
		}
		foreach (array(-1, 9, 1.5, '2', true) as $precision) {
			$row = array(array('target' => 'p.price', 'expression' => '[A]', 'rounding' => $precision));
			$this->assertSame('ImportInvalidRounding', import_validate_mapping(array(), array(), $targets, $row));
		}
		$row = array(array('target' => 'p.price', 'expression' => 'REPLACE([A]; "a"; "b")', 'rounding' => 0));
		$this->assertSame('ImportInvalidRounding', import_validate_mapping(array(), array(), $targets, $row));
	}

	/**
	 * Generated values preserve CSV/XLSX indexing and errors leave the row untouched.
	 *
	 * @return void
	 */
	public function testCalculatedImportRecord()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';

		$static = array(array('target' => 'p.tosell', 'value' => '0'));
		$rows = array(array('target' => 'p.price', 'expression' => '[B]*1,1', 'rounding' => 2));
		$formulas = import_compile_calculated_values($rows, 2);
		$first = array('val' => 'P1', 'type' => 1);
		$price = array('val' => '12,50', 'type' => 1);
		foreach (array(0, 1) as $base) {
			$record = array($base => $first, $base + 1 => $price);
			$prepared = import_prepare_generated_values($record, 2, $base, $static, $formulas);
			$this->assertSame('', $prepared['error']);
			$this->assertSame(array('val' => '0', 'type' => 1), $prepared['record'][$base + 2]);
			$this->assertSame(array('val' => '13.75', 'type' => 1), $prepared['record'][$base + 3]);
			$this->assertSame($price, $prepared['record'][$base + 1]);
			foreach (array('', '12kg', '1,2.3', '1e999') as $value) {
				$record[$base + 1]['val'] = $value;
				$prepared = import_prepare_generated_values($record, 2, $base, $static, $formulas);
				$this->assertSame('ImportInvalidFormulaValue', $prepared['error']);
				$this->assertSame('p.price', $prepared['target']);
				$this->assertSame($record, $prepared['record']);
			}
			unset($record[$base + 1]);
			$prepared = import_prepare_generated_values($record, 2, $base, $static, $formulas);
			$this->assertSame('ImportInvalidFormulaColumn', $prepared['error']);
			$this->assertSame($record, $prepared['record']);
		}
		$blank = array(array('val' => '', 'type' => -1));
		$prepared = import_prepare_generated_values($blank, 2, 0, $static, $formulas);
		$this->assertSame($blank, $prepared['record']);
		$formulas = import_compile_calculated_values(array(array('target' => 'p.price', 'expression' => '[A]*2', 'rounding' => null)), 1);
		$prepared = import_prepare_generated_values(array(array('val' => '0', 'type' => 1)), 1, 0, array(), $formulas);
		$this->assertSame('', $prepared['error']);
		$this->assertSame(array('val' => '0', 'type' => 1), $prepared['record'][1]);
		$formulas = import_compile_calculated_values(array(array('target' => 'p.price', 'expression' => '[B]/[B]', 'rounding' => null)), 2);
		$prepared = import_prepare_generated_values(array($first, array('val' => '0', 'type' => 1)), 2, 0, $static, $formulas);
		$this->assertSame('ImportFormulaCalculationFailed', $prepared['error']);
		$formulas = import_compile_calculated_values(array(array('target' => 'p.ref', 'expression' => 'REPLACE([B]; "a"; "aa")', 'rounding' => null)), 2);
		$prepared = import_prepare_generated_values(array($first, array('val' => str_repeat('a', 40000), 'type' => 1)), 2, 0, array(), $formulas);
		$this->assertSame('ImportFormulaResultTooLarge', $prepared['error']);
	}

	/**
	 * Generated numeric values reach insert/update SQL under either source indexing and locale.
	 *
	 * @return void
	 */
	public function testCalculatedImportWrites()
	{
		global $conf, $langs, $tablewithentity_cache;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/import_xlsx.modules.php';
		require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';

		$savedlangs = $langs;
		$savedcache = $tablewithentity_cache;
		try {
			foreach (array('en_US', 'de_DE') as $locale) {
				$langs = new Translate('', $conf);
				$langs->setDefaultLang($locale);
				$langs->load('main');
				foreach (array(0, 1) as $base) {
					foreach (array(false, true) as $update) {
						foreach (array(0, 1) as $simulation) {
							$database = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query', 'escape', 'last_insert_id', 'fetch_object', 'num_rows'))->getMock();
							$database->method('escape')->willReturnArgument(0);
							$database->method('last_insert_id')->willReturn(1);
							$database->method('num_rows')->willReturn(1);
							$database->method('fetch_object')->willReturn((object) array('rowid' => 42));
							if ($update) {
								$database->expects($this->exactly(2))->method('query')->withConsecutive(
									array($this->stringContains("WHERE ref = 'P1'")),
									array($this->stringContains("price = '13.75', import_key = 'calculated-test' WHERE rowid = 42"))
								)->willReturn(true);
							} else {
								$database->expects($this->once())->method('query')->with($this->stringContains("VALUES('P1', '13.75', 'calculated-test')"))->willReturn(true);
							}
							$tablewithentity_cache = array('test_calculated_import' => 0);
							$descriptor = (object) array(
								'array_import_tables' => array(array('p' => 'test_calculated_import')),
								'array_import_fields' => array(array('p.ref' => 'Ref', 'p.price' => 'Price')),
								'array_import_convertvalue' => array(array('p.price' => array('rule' => 'numeric'))),
								'array_import_regex' => array(array()),
								'array_import_fieldshidden' => array(array()),
								'array_import_tables_creator' => array(array()),
								'array_import_updatekeys' => array(array('p.ref' => 'Ref')),
							);
							$formulas = import_compile_calculated_values(array(array('target' => 'p.price', 'expression' => '[B] * 1.1', 'rounding' => 2)), 2);
							$prepared = import_prepare_generated_values(array($base => array('val' => 'P1', 'type' => 1), $base + 1 => array('val' => '12,50', 'type' => 1)), 2, $base, array(), $formulas);
							$this->assertSame('', $prepared['error']);
							$importer = $base ? $this->getMockBuilder(ImportXlsx::class)->disableOriginalConstructor()->setMethods(array('import_open_file'))->getMock() : new ModeleImports();
							$importer->db = $database;
							$importer->importissimulation = $simulation;
							$importer->importtriggermode = 'fast_bulk';
							$this->assertGreaterThanOrEqual(0, $importer->import_insert($prepared['record'], array(1 => 'p.ref', 3 => 'p.price'), $descriptor, 3, 'calculated-test', $update ? array('p.ref') : array()));
							$this->assertSame(array(), $importer->errors);
						}
					}
				}
			}
		} finally {
			$langs = $savedlangs;
			$tablewithentity_cache = $savedcache;
		}
	}

	/**
	 * Numeric import fields accept decimal commas and points under either locale.
	 *
	 * @return void
	 */
	public function testImportDecimalSeparators()
	{
		global $conf, $langs, $tablewithentity_cache;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/modules_import.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';

		$savedlangs = $langs;
		$savedcache = $tablewithentity_cache;
		try {
			foreach (array('en_US', 'de_DE') as $locale) {
				$langs = new Translate('', $conf);
				$langs->setDefaultLang($locale);
				$langs->load('main');
				foreach (array('0,25' => '0.25', '0.25' => '0.25', '-0,25' => '-0.250', '-0.25' => '-0.250', '12,345' => '12.345', '12.345' => '12.345', '0' => '0') as $value => $expected) {
					$value = (string) $value;
					$database = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query', 'escape', 'last_insert_id'))->getMock();
					$database->method('escape')->willReturnArgument(0);
					$database->method('last_insert_id')->willReturn(1);
					$database->expects($this->once())->method('query')->with($this->stringContains("VALUES('".$expected."', '".$expected."', 'decimal-test')"))->willReturn(true);
					$tablewithentity_cache = array('test_decimal_import' => 0);
					$descriptor = (object) array(
						'array_import_tables' => array(array('p' => 'test_decimal_import')),
						'array_import_fields' => array(array('p.weight' => 'Weight', 'p.cost_price' => 'CostPrice')),
						'array_import_convertvalue' => array(array('p.weight' => array('rule' => 'numeric'), 'p.cost_price' => array('rule' => 'numeric'))),
						'array_import_regex' => array(array()),
						'array_import_fieldshidden' => array(array()),
						'array_import_tables_creator' => array(array()),
					);
					$importer = new ModeleImports();
					$importer->db = $database;
					$importer->importissimulation = 1;
					$record = array(array('val' => $value, 'type' => 1), array('val' => $value, 'type' => 1));
					$this->assertGreaterThanOrEqual(0, $importer->import_insert($record, array(1 => 'p.weight', 2 => 'p.cost_price'), $descriptor, 2, 'decimal-test', array()));
					$this->assertSame(array(), $importer->errors);
				}
			}
		} finally {
			$langs = $savedlangs;
			$tablewithentity_cache = $savedcache;
		}
	}

	/**
	 * Supplier descriptors normalize decimal prices in direct and calculated mappings.
	 *
	 * @return void
	 */
	public function testSupplierImportDecimalSeparators()
	{
		global $conf, $langs, $mysoc, $tablewithentity_cache;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/modules_import.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/modules/modProduct.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/modules/modService.class.php';

		$savedconf = $conf;
		$savedlangs = $langs;
		$savedmysoc = $mysoc;
		$savedcache = $tablewithentity_cache;
		try {
			$conf = clone $conf;
			$conf->global = new stdClass();
			$conf->modules = array('supplier_order' => true);
			$conf->entity = 1;
			$conf->cache['extrafieldsinexport']['product_1'] = array();
			$conf->cache['extrafieldsinimport']['product_1'] = array();
			$conf->cache['extrafieldsinimport']['product_fournisseur_price_1'] = array();
			$mysoc = null;
			$descriptorDatabase = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query'))->getMock();
			$descriptorDatabase->expects($this->never())->method('query');
			foreach (array(new modProduct($descriptorDatabase), new modService($descriptorDatabase)) as $module) {
				$index = array_search($module->rights_class.'_supplierprices', $module->import_code, true);
				$this->assertNotFalse($index);
				$descriptor = (object) array(
					'array_import_tables' => array($module->import_tables_array[$index]),
					'array_import_fields' => array($module->import_fields_array[$index]),
					'array_import_convertvalue' => array($module->import_convertvalue_array[$index]),
					'array_import_regex' => array($module->import_regex_array[$index]),
					'array_import_fieldshidden' => array($module->import_fieldshidden_array[$index]),
					'array_import_tables_creator' => array($module->import_tables_creator_array[$index]),
				);
				foreach (array('en_US', 'de_DE') as $locale) {
					$langs = new Translate('', $conf);
					$langs->setDefaultLang($locale);
					$langs->load('main');
					foreach (array('23,37' => '23.37', '23.37' => '23.37', '0' => '0') as $value => $expected) {
						foreach (array(false, true) as $calculated) {
							$database = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query', 'escape', 'last_insert_id'))->getMock();
							$database->method('escape')->willReturnArgument(0);
							$database->method('last_insert_id')->willReturn(1);
							$database->expects($this->once())->method('query')->with($this->stringContains("VALUES('".$expected."', '".$expected."',"))->willReturn(true);
							$tablewithentity_cache = array_fill_keys(array_values($descriptor->array_import_tables[0]), 0);
							$cell = array('val' => (string) $value, 'type' => 1);
							$record = array($cell, $cell);
							$mapping = array(1 => 'sp.price', 2 => 'sp.unitprice');
							if ($calculated) {
								$formulas = import_compile_calculated_values(array(
									array('target' => 'sp.price', 'expression' => '[A]', 'rounding' => null),
									array('target' => 'sp.unitprice', 'expression' => '[A]*1', 'rounding' => null),
								), 1);
								$prepared = import_prepare_generated_values(array($cell), 1, 0, array(), $formulas);
								$this->assertSame('', $prepared['error']);
								$record = $prepared['record'];
								$mapping = array(2 => 'sp.price', 3 => 'sp.unitprice');
							}
							$importer = new ModeleImports();
							$importer->db = $database;
							$importer->importissimulation = 1;
							$importer->import_insert($record, $mapping, $descriptor, count($record), 'supplier-decimal-test', array());
							$this->assertSame(array(), $importer->errors);
						}
					}
				}
			}
		} finally {
			$conf = $savedconf;
			$langs = $savedlangs;
			$mysoc = $savedmysoc;
			$tablewithentity_cache = $savedcache;
		}
	}

	/**
	 * Optional empty numeric fields use SQL NULL without changing text or required fields.
	 *
	 * @return void
	 */
	public function testImportEmptyNumericValues()
	{
		global $tablewithentity_cache;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/modules_import.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
		$savedcache = $tablewithentity_cache;
		try {
			foreach (array(-1, 0, 1) as $type) {
				foreach (array(false, true) as $required) {
					$database = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query', 'escape', 'last_insert_id'))->getMock();
					$database->method('escape')->willReturnArgument(0);
					$database->method('last_insert_id')->willReturn(1);
					if ($required) {
						$database->expects($this->never())->method('query');
					} else {
						$database->expects($this->once())->method('query')->with($this->stringContains("VALUES(null, '', 'empty-numeric-test')"))->willReturn(true);
					}
					$tablewithentity_cache = array('test_empty_numeric_import' => 0);
					$descriptor = (object) array(
						'array_import_tables' => array(array('p' => 'test_empty_numeric_import')),
						'array_import_fields' => array(array('p.price' => $required ? 'Price*' : 'Price', 'p.label' => 'Label')),
						'array_import_convertvalue' => array(array('p.price' => array('rule' => 'numeric'))),
						'array_import_regex' => array(array()),
						'array_import_fieldshidden' => array(array()),
						'array_import_tables_creator' => array(array()),
					);
					$importer = new ModeleImports();
					$importer->db = $database;
					$importer->importissimulation = 1;
					$result = $importer->import_insert(array(array('val' => '', 'type' => $type), array('val' => '', 'type' => 0)), array(1 => 'p.price', 2 => 'p.label'), $descriptor, 2, 'empty-numeric-test', array());
					if ($required) {
						$this->assertSame('NOTNULL', $importer->errors[0]['type']);
					} else {
						$this->assertGreaterThanOrEqual(0, $result);
						$this->assertSame(array(), $importer->errors);
					}
				}
			}
		} finally {
			$tablewithentity_cache = $savedcache;
		}
	}

	/**
	 * Non-numeric source values report their column and target before SQL is attempted.
	 *
	 * @return void
	 */
	public function testImportInvalidNumericValues()
	{
		global $langs, $tablewithentity_cache;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/modules_import.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
		$langs->load('exports');
		$savedcache = $tablewithentity_cache;
		try {
			foreach (array('AUF ANFRAGE', '-', '1.2.3') as $value) {
				$database = $this->getMockBuilder(DoliDBMysqli::class)->disableOriginalConstructor()->setMethods(array('query', 'escape'))->getMock();
				$database->method('escape')->willReturnArgument(0);
				$database->expects($this->never())->method('query');
				$tablewithentity_cache = array('test_invalid_numeric_import' => 0);
				$descriptor = (object) array(
					'array_import_tables' => array(array('p' => 'test_invalid_numeric_import')),
					'array_import_fields' => array(array('p.ref' => 'Ref', 'p.price' => 'Price')),
					'array_import_convertvalue' => array(array('p.price' => array('rule' => 'numeric'))),
					'array_import_regex' => array(array()),
					'array_import_fieldshidden' => array(array()),
					'array_import_tables_creator' => array(array()),
				);
				$importer = new ModeleImports();
				$importer->db = $database;
				$importer->importissimulation = 1;
				$record = array(0 => array('val' => 'P1', 'type' => 1), 6 => array('val' => $value, 'type' => 1));
				$importer->import_insert($record, array(1 => 'p.ref', 7 => 'p.price'), $descriptor, 7, 'invalid-numeric-test', array());
				$this->assertSame('NUMERIC', $importer->errors[0]['type']);
				$this->assertStringContainsString($value, $importer->errors[0]['lib']);
				$this->assertStringContainsString('G', $importer->errors[0]['lib']);
				$this->assertStringContainsString('p.price', $importer->errors[0]['lib']);
			}
		} finally {
			$tablewithentity_cache = $savedcache;
		}
	}

	/**
	 * Test profile decoding and validation for static values.
	 *
	 * @return void
	 */
	public function testStaticImportProfile()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';

		$legacy = import_decode_mapping('1=p.ref,2=0,3=p.label');
		$this->assertSame(array(1 => 'p.ref', 3 => 'p.label'), $legacy['columns']);
		$this->assertSame(array(), $legacy['static']);

		$mapping = array(
			'version' => 1,
			'columns' => array(1 => 'p.ref'),
			'static' => array(
				array('target' => 'p.status', 'value' => '0'),
				array('target' => 'p.label', 'value' => "été, = \"test\""),
			),
		);
		$decoded = import_decode_mapping(json_encode($mapping, JSON_UNESCAPED_UNICODE));
		$this->assertSame($mapping['columns'], $decoded['columns']);
		$this->assertSame($mapping['static'], $decoded['static']);
		$targets = array('p.ref' => 'Ref*', 'p.status' => 'Status*', 'p.label' => 'Label');
		$this->assertSame('', import_validate_mapping($decoded['columns'], $decoded['static'], $targets));
		$this->assertSame('ImportDuplicateTarget', import_validate_mapping(array(1 => 'p.status'), $decoded['static'], $targets));
		$this->assertSame('ImportStaticValueRequired', import_validate_mapping(array(), array(array('target' => 'p.status', 'value' => '')), $targets));
		$this->assertSame('ImportInvalidTarget', import_validate_mapping(array(), array(array('target' => 'p.unknown', 'value' => '1')), $targets));
		$this->assertFalse(import_decode_mapping('{"version":1,"columns":[],"static":[{"target":"p.status"}]}'));
	}

	/**
	 * Test virtual static values for CSV and XLSX, including short and blank rows.
	 *
	 * @return void
	 */
	public function testStaticImportRecord()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/import.lib.php';

		$static = array(array('target' => 'p.status', 'value' => '0'));
		$first = array('val' => 'P1', 'type' => 1);
		$blank = array('val' => '', 'type' => -1);
		$this->assertSame(array($first, $blank, array('val' => '0', 'type' => 1)), import_append_static_values(array($first), 2, 0, $static));
		$this->assertSame(array(1 => $first, 2 => $blank, 3 => array('val' => '0', 'type' => 1)), import_append_static_values(array(1 => $first), 2, 1, $static));
		$this->assertSame(array($blank), import_append_static_values(array($blank), 2, 0, $static));
	}

	/**
	 * testImportSample1
	 *
	 * @return boolean
	 */
	public function testImportSample1()
	{
		$file = dirname(__FILE__).'/Example_import_company_1.csv';

		// TODO
		// Run import on file and check the record with field "auto" are filled
		// according to option
		$this->assertEquals(0, 0);

		// TODO Export and compare the file exported with the $file imported.



		return true;
	}

	/**
	 * testImportCsvReadRecord
	 *
	 * Check that the BOM is not part of the first value, that a long line is not cut, and that a separator
	 * or an enclosure of more than one char is refused (and does not throw a ValueError)
	 *
	 * @return void
	 */
	public function testImportCsvReadRecord()
	{
		global $db;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/import/import_csv.modules.php';

		$long = str_repeat('a', 150000);
		$content = "\xEF\xBB\xBFref;label;note\r\nP1;\"Label; with separator\";".$long."\r\nP2;\xC3\xA9t\xC3\xA9;\r\n";
		$file = tempnam(self::getTempDir(), 'importcsv');
		file_put_contents($file, $content);

		$obj = new ImportCsv($db, 'product_1');
		$obj->separator = ';';
		$obj->enclosure = '"';
		$this->assertEquals(1, $obj->import_open_file($file));

		$header = $obj->import_read_record();
		$this->assertIsArray($header);
		$this->assertEquals('ref', $header[0]['val'], 'The BOM must not be part of the first value');

		$record = $obj->import_read_record();
		$this->assertIsArray($record);
		$this->assertCount(3, $record, 'A line longer than 100000 bytes must not be split in two records');
		$this->assertEquals('P1', $record[0]['val']);
		$this->assertEquals('Label; with separator', $record[1]['val']);
		$this->assertEquals(150000, strlen($record[2]['val']));

		$record = $obj->import_read_record();
		$this->assertIsArray($record);
		$this->assertEquals('P2', $record[0]['val']);
		$this->assertEquals("\xC3\xA9t\xC3\xA9", $record[1]['val']);
		$this->assertFalse($obj->import_read_record());
		$obj->import_close_file();

		// A file without BOM is read from its first byte
		file_put_contents($file, "ref;label\r\nP1;test\r\n");
		$this->assertEquals(1, $obj->import_open_file($file));
		$header = $obj->import_read_record();
		$this->assertIsArray($header);
		$this->assertEquals('ref', $header[0]['val']);
		$obj->import_close_file();

		// A separator or an enclosure of more than one char is refused
		$obj->separator = ';;';
		$this->assertEquals(-1, $obj->import_open_file($file));
		$this->assertNotEmpty($obj->error);
		$obj->separator = '';
		$this->assertEquals(-1, $obj->import_open_file($file));
		$obj->separator = ';';
		$obj->enclosure = '""';
		$this->assertEquals(-1, $obj->import_open_file($file));

		unlink($file);
	}
}
