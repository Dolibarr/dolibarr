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
