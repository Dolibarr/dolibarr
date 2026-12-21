<?php
/*
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * \file       test/phpunit/AccountancyImportTest.php
 * \ingroup    test
 * \brief      PHPUnit test for AccountancyImport methods
 */

use PHPUnit\Framework\TestCase;

if (!defined('DOL_DOCUMENT_ROOT')) {
	define('DOL_DOCUMENT_ROOT', dirname(__FILE__).'/../../htdocs');
}
if (!defined('DOL_CLASS_PATH')) {
	define('DOL_CLASS_PATH', '/class/');
}
if (!class_exists('DoliDB', false)) {
	/**
	 * Minimal stand-in for tests that do not hit the database
	 */
	abstract class DoliDB
	{
		/**
		 * Escape a string value
		 *
		 * @param string $s String to escape
		 * @return string Escaped string
		 */
		public function escape($s)
		{
			return addslashes($s);
		}
	}
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancyimport.class.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 */
class AccountancyImportTest extends TestCase
{
	/**
	 * @var AccountancyImport
	 */
	private $import;

	/**
	 * @var DoliDB
	 */
	private $db;

	/**
	 * setUp
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		$this->db = $this->createMock(DoliDB::class);
		$this->db->method('escape')->willReturnCallback(function ($s) {
			return addslashes($s);
		});
		$this->import = new AccountancyImport($this->db);
	}

	/**
	 * testCleanAmount
	 *
	 * @return void
	 */
	public function testCleanAmount()
	{
		$record = array(0 => array('val' => '  1234.56  ', 'type' => 1));
		$result = $this->import->cleanAmount($record, array(), 0);
		$this->assertEquals(1234.56, $result);

		$record = array(0 => array('val' => '1 234,56', 'type' => 1));
		$result = $this->import->cleanAmount($record, array(), 0);
		$this->assertIsFloat($result);

		$record = array(0 => array('val' => '', 'type' => 1));
		$result = $this->import->cleanAmount($record, array(), 0);
		$this->assertEquals(0.0, $result);

		$record = array(0 => array('val' => '  42  ', 'type' => 1));
		$result = $this->import->cleanAmount($record, array(), 0);
		$this->assertEquals(42.0, $result);
	}

	/**
	 * testCleanValue
	 *
	 * @return void
	 */
	public function testCleanValue()
	{
		$record = array(0 => array('val' => '  hello world  ', 'type' => 1));
		$result = $this->import->cleanValue($record, array(), 0);
		$this->assertSame('hello world', $result);

		$record = array(0 => array('val' => '  ', 'type' => 1));
		$result = $this->import->cleanValue($record, array(), 0);
		$this->assertSame('', $result);

		$record = array(0 => array('val' => 'no-trim-needed', 'type' => 1));
		$result = $this->import->cleanValue($record, array(), 0);
		$this->assertSame('no-trim-needed', $result);
	}

	/**
	 * testComputeDocDateHour
	 *
	 * @return void
	 */
	public function testComputeDocDateHour()
	{
		// Date with dashes: YYYY-MM-DD -> noon
		$record = array(0 => array('val' => '2024-01-15', 'type' => 1));
		$listfields = array('b.doc_date' => 0);
		$result = $this->import->computeDocDateHour($record, $listfields, 0);
		$this->assertSame('2024-01-15 12:00:00', $result);

		// Date without dashes: YYYYMMDD -> noon
		$record = array(0 => array('val' => '20240115', 'type' => 1));
		$listfields = array('b.doc_date' => 0);
		$result = $this->import->computeDocDateHour($record, $listfields, 0);
		$this->assertSame('2024-01-15 12:00:00', $result);

		// Date with time already present: returned as-is
		$record = array(0 => array('val' => '2024-01-15 08:30:00', 'type' => 1));
		$listfields = array('b.doc_date' => 0);
		$result = $this->import->computeDocDateHour($record, $listfields, 0);
		$this->assertSame('2024-01-15 08:30:00', $result);

		// No doc_date field defined: empty string
		$record = array(0 => array('val' => '2024-01-15', 'type' => 1));
		$listfields = array();
		$result = $this->import->computeDocDateHour($record, $listfields, 0);
		$this->assertSame('', $result);
	}

	/**
	 * testComputeAmount
	 *
	 * @return void
	 */
	public function testComputeAmount()
	{
		// Debit set, credit empty -> use debit
		$record = array(
			0 => array('val' => '100.50', 'type' => 1),
			1 => array('val' => '', 'type' => 1),
		);
		$listfields = array('b.debit' => 0, 'b.credit' => 1);
		$result = $this->import->computeAmount($record, $listfields, 0);
		$this->assertSame("'100.5'", $result);

		// Debit empty, credit set -> use credit
		$record = array(
			0 => array('val' => '', 'type' => 1),
			1 => array('val' => '200.75', 'type' => 1),
		);
		$listfields = array('b.debit' => 0, 'b.credit' => 1);
		$result = $this->import->computeAmount($record, $listfields, 0);
		$this->assertSame("'200.75'", $result);

		// Both empty -> zero amount
		$record = array(
			0 => array('val' => '', 'type' => 1),
			1 => array('val' => '', 'type' => 1),
		);
		$listfields = array('b.debit' => 0, 'b.credit' => 1);
		$result = $this->import->computeAmount($record, $listfields, 0);
		$this->assertSame("'0'", $result);

		// No debit/credit fields defined
		$record = array(0 => array('val' => '100', 'type' => 1));
		$listfields = array();
		$result = $this->import->computeAmount($record, $listfields, 0);
		$this->assertSame("''", $result);
	}

	/**
	 * testComputeDirection
	 *
	 * @return void
	 */
	public function testComputeDirection()
	{
		// Debit set -> D
		$record = array(0 => array('val' => '100.50', 'type' => 1));
		$listfields = array('b.debit' => 0);
		$result = $this->import->computeDirection($record, $listfields, 0);
		$this->assertSame('D', $result);

		// Debit empty -> C
		$record = array(0 => array('val' => '', 'type' => 1));
		$listfields = array('b.debit' => 0);
		$result = $this->import->computeDirection($record, $listfields, 0);
		$this->assertSame('C', $result);

		// Debit zero -> C
		$record = array(0 => array('val' => '0', 'type' => 1));
		$listfields = array('b.debit' => 0);
		$result = $this->import->computeDirection($record, $listfields, 0);
		$this->assertSame('C', $result);

		// No debit field defined -> empty string
		$record = array(0 => array('val' => '100', 'type' => 1));
		$listfields = array();
		$result = $this->import->computeDirection($record, $listfields, 0);
		$this->assertSame('', $result);
	}

	/**
	 * testComputePieceNumWithExplicitValue
	 *
	 * @return void
	 */
	public function testComputePieceNumWithExplicitValue()
	{
		global $conf;
		$conf = new stdClass();

		$record = array(0 => array('val' => '  PC42  ', 'type' => 1));
		$result = $this->import->computePieceNum($record, array(), 0);
		$this->assertSame('PC42', $result);
	}
}
