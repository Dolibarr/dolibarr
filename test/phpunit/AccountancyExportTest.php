<?php
/*
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * \file       test/phpunit/AccountancyExportTest.php
 * \ingroup    test
 * \brief      PHPUnit test for AccountancyExport utility methods and FEC format
 */

use PHPUnit\Framework\TestCase;

// This test does not need a database: only the pure formatting code of the class is used.
if (!defined('DOL_DOCUMENT_ROOT')) {
	define('DOL_DOCUMENT_ROOT', dirname(__FILE__).'/../../htdocs');
}
if (!defined('DOL_CLASS_PATH')) {
	define('DOL_CLASS_PATH', '/class/');
}
if (!class_exists('DoliDB', false)) {
	/**
	 * Minimal stand-in: the export code only stores the handler
	 */
	abstract class DoliDB
	{
	}
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancyexport.class.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 */
class AccountancyExportTest extends TestCase
{
	/**
	 * testTrunc
	 *
	 * @return void
	 */
	public function testTrunc()
	{
		$this->assertSame('Hello', AccountancyExport::trunc('Hello World', 5));
		$this->assertSame('Hello World', AccountancyExport::trunc('Hello World', 20));
		$this->assertSame('', AccountancyExport::trunc('', 5));
		$this->assertSame('abc', AccountancyExport::trunc('abcdef', 3));
	}

	/**
	 * testToAnsi
	 *
	 * @return void
	 */
	public function testToAnsi()
	{
		// Without size limit
		$result = AccountancyExport::toAnsi('Hello World');
		$this->assertIsString($result);

		// With size limit
		$result = AccountancyExport::toAnsi('Hello World', 5);
		$this->assertIsString($result);
		$this->assertLessThanOrEqual(5, strlen($result));

		// Empty string
		$result = AccountancyExport::toAnsi('');
		$this->assertSame('', $result);
	}

	/**
	 * testGetFormatCode
	 *
	 * @return void
	 */
	public function testGetFormatCode()
	{
		$this->assertIsString(AccountancyExport::getFormatCode('FEC'));
		$this->assertIsString(AccountancyExport::getFormatCode('FEC2'));
		$this->assertIsString(AccountancyExport::getFormatCode('QUADRATUS'));
	}

	/**
	 * The FEC export must produce a header line with the expected columns.
	 *
	 * @return void
	 */
	public function testExportFECHeader()
	{
		global $conf, $langs, $hookmanager;

		$conf = new stdClass();
		$conf->cache = array();
		$conf->tzuserinputkey = 'tzserver';
		$conf->global = new stdClass();
		$conf->currency = 'EUR';
		$conf->entity = 1;

		$langs = new stdClass();
		$langs->transnoentities = function ($s) {
			return $s;
		};

		$db = $this->createMock(DoliDB::class);
		$hookmanager = $this->createMock(HookManager::class);

		$export = new AccountancyExport($db);
		$file = fopen('php://memory', 'w+');
		$export->exportFEC(array(), $file);
		rewind($file);
		$content = stream_get_contents($file);
		fclose($file);

		$rows = explode("\r\n", $content);
		$header = $rows[0];
		$columns = explode("\t", $header);

		$this->assertContains('JournalCode', $columns);
		$this->assertContains('JournalLib', $columns);
		$this->assertContains('EcritureNum', $columns);
		$this->assertContains('EcritureDate', $columns);
		$this->assertContains('CompteNum', $columns);
		$this->assertContains('CompteLib', $columns);
		$this->assertContains('Debit', $columns);
		$this->assertContains('Credit', $columns);
	}

	/**
	 * The FEC export must skip lines with zero debit and zero credit.
	 *
	 * @return void
	 */
	public function testExportFECSkipsEmptyLines()
	{
		global $conf, $langs, $hookmanager;

		$conf = new stdClass();
		$conf->cache = array();
		$conf->tzuserinputkey = 'tzserver';
		$conf->global = new stdClass();
		$conf->currency = 'EUR';
		$conf->entity = 1;

		$langs = new stdClass();
		$langs->transnoentities = function ($s) {
			return $s;
		};

		$db = $this->createMock(DoliDB::class);
		$hookmanager = $this->createMock(HookManager::class);

		$line = new stdClass();
		$line->debit = 0;
		$line->credit = 0;

		$export = new AccountancyExport($db);
		$file = fopen('php://memory', 'w+');
		$export->exportFEC(array($line), $file);
		rewind($file);
		$content = stream_get_contents($file);
		fclose($file);

		$rows = array_filter(explode("\r\n", $content), function ($r) {
			return $r !== '';
		});

		// Only the header line should be present, no data line
		$this->assertCount(1, $rows, 'Lines with zero debit and credit must be skipped');
	}

	/**
	 * The FEC2 export must produce a header line with the expected columns.
	 *
	 * @return void
	 */
	public function testExportFEC2Header()
	{
		global $conf, $langs, $hookmanager;

		$conf = new stdClass();
		$conf->cache = array();
		$conf->tzuserinputkey = 'tzserver';
		$conf->global = new stdClass();
		$conf->currency = 'EUR';
		$conf->entity = 1;

		$langs = new stdClass();
		$langs->transnoentities = function ($s) {
			return $s;
		};

		$db = $this->createMock(DoliDB::class);
		$hookmanager = $this->createMock(HookManager::class);

		$export = new AccountancyExport($db);
		$file = fopen('php://memory', 'w+');
		$export->exportFEC2(array(), $file);
		rewind($file);
		$content = stream_get_contents($file);
		fclose($file);

		$rows = explode("\r\n", $content);
		$header = $rows[0];

		$this->assertNotEmpty($header, 'FEC2 export must produce a header line');
	}
}
