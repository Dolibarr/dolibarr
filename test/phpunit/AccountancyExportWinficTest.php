<?php
/*
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * \file       test/phpunit/AccountancyExportWinficTest.php
 * \ingroup    test
 * \brief      PHPUnit test for the Winfic export fixed-width layout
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
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancyexport.class.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 */
class AccountancyExportWinficTest extends TestCase
{
	/**
	 * The lettering field must hold the last 2 characters of the code once, padded to 2 characters.
	 *
	 * @return void
	 */
	public function testWinficLetteringField()
	{
		global $conf, $hookmanager;

		$conf = new stdClass();
		$conf->cache = array();
		$conf->tzuserinputkey = "tzserver";
		$conf->global = new stdClass();
		$conf->currency = "EUR";
		$db = $this->createMock(DoliDB::class);
		$hookmanager = $this->createMock(HookManager::class);

		$fields = array();
		foreach (array('', 'A', 'AB', 'AAB') as $code) {
			$line = new stdClass();
			$line->doc_ref = 'FA2612-0001';
			$line->label_operation = 'Invoice';
			$line->numero_compte = '411000';
			$line->subledger_account = '';
			$line->doc_date = 1795132800;
			$line->code_journal = 'VT';
			$line->piece_num = 1;
			$line->sens = 'D';
			$line->debit = 10;
			$line->credit = 0;
			$line->lettering_code = $code;
			$line->date_lim_reglement = 0;

			$export = new AccountancyExport($db);
			$file = fopen('php://memory', 'w+');
			$export->exportWinfic(array($line), $file);
			rewind($file);
			$content = stream_get_contents($file);
			fclose($file);

			$columns = explode('|', $content);
			$fields[] = $columns[9];
		}

		$this->assertSame(array('  ', 'A ', 'AB', 'AB'), $fields);
	}
}
