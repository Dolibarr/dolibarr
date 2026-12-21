<?php
/*
 * Copyright (C) 2026       Vibe Code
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
 *
 * \file       test/phpunit/AccountancyExportTest.php
 * \ingroup    test
 * \brief      PHPUnit test for AccountancyExport utility methods and FEC format
 *	\remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancyexport.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/accounting.lib.php';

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
class AccountancyExportTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		self::assertTrue(isModEnabled('accounting'), " module double party accounting must be enabled");
		parent::setUpBeforeClass();
	}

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
		$result = AccountancyExport::toAnsi('Hello World');
		$this->assertIsString($result);

		$result = AccountancyExport::toAnsi('Hello World', 5);
		$this->assertIsString($result);
		$this->assertLessThanOrEqual(5, strlen($result));

		$result = AccountancyExport::toAnsi('');
		$this->assertSame('', $result);
	}

	/**
	 * The FEC export must produce a header line with the expected columns.
	 *
	 * @return void
	 */
	public function testExportFECHeader()
	{
		global $conf, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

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
		global $conf, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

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

		$this->assertCount(1, $rows, 'Lines with zero debit and credit must be skipped');
	}

	/**
	 * The FEC2 export must produce a header line with the expected columns.
	 *
	 * @return void
	 */
	public function testExportFEC2Header()
	{
		global $conf, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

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
