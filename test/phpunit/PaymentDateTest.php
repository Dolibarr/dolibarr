<?php
/* Copyright (C) 2026 Tanguy Chénier <22911157+tanguychenier@users.noreply.github.com>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 *    \file       test/phpunit/PaymentDateTest.php
 *    \ingroup    test
 *    \brief      Tests for changes to invoice payment dates.
 */

global $conf, $user, $langs, $db;
require_once __DIR__.'/../../htdocs/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';

/**
 * Tests date changes against the payment, bank and bookkeeping tables.
 *
 * @backupGlobals disabled
 */
class PaymentDateTest extends PHPUnit\Framework\TestCase
{
	/**
	 * @return void
	 */
	public function testUpdateDateWithoutBankLine()
	{
		foreach (array(Paiement::class, PaiementFourn::class) as $paymentClass) {
			$this->assertPaymentDateUpdate($paymentClass, false, false, false);
		}
	}

	/**
	 * @return void
	 */
	public function testUpdateDateWithPendingBankLine()
	{
		foreach (array(Paiement::class, PaiementFourn::class) as $paymentClass) {
			$this->assertPaymentDateUpdate($paymentClass, true, false, false);
		}
	}

	/**
	 * @return void
	 */
	public function testUpdateDateWithNullReconciliationStatus()
	{
		foreach (array(Paiement::class, PaiementFourn::class) as $paymentClass) {
			$this->assertPaymentDateUpdate($paymentClass, true, null, false);
		}
	}

	/**
	 * @return void
	 */
	public function testUpdateDateWithReconciledBankUrlOnly()
	{
		foreach (array(Paiement::class, PaiementFourn::class) as $paymentClass) {
			$this->assertPaymentDateUpdate($paymentClass, true, true, false, 'url');
		}
	}

	/**
	 * @return void
	 */
	public function testUpdateDateWithPostedBankLineWithoutUrl()
	{
		foreach (array(Paiement::class, PaiementFourn::class) as $paymentClass) {
			$this->assertPaymentDateUpdate($paymentClass, true, false, true, 'direct');
		}
	}

	/**
	 * @return void
	 */
	public function testBankPostingRefusesStaleOperationDate()
	{
		global $db, $langs;

		$oldDate = (int) $db->jdate('2026-01-08');
		$newDate = (int) $db->jdate('2026-01-15');
		$bankTable = $db->prefix().'bank';

		$this->assertSame(1, $db->begin());
		try {
			// The operation date has changed since the journal prepared the entry.
			$sql = "INSERT INTO ".$bankTable." (dateo, amount) VALUES ('".$db->idate($newDate)."', 10)";
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$bankId = (int) $db->last_insert_id($bankTable);
			$this->assertGreaterThan(0, $bankId);

			$entry = new BookKeeping($db);
			$this->assertSame(-1, $entry->beginBankPosting($bankId, $oldDate));
			$this->assertSame($langs->trans('ErrorBankTransactionChangedDuringPosting', $bankId), $entry->error);

			$entry = new BookKeeping($db);
			$result = $entry->beginBankPosting($bankId, $newDate);
			if ($result === 1) {
				$db->rollback();
			}
			$this->assertSame(1, $result, (string) $entry->error);
		} finally {
			$db->rollback();
		}
	}

	/**
	 * @param class-string<Paiement> $paymentClass Class under test
	 * @param bool $hasBankLine Whether the payment has a bank transaction
	 * @param ?bool $reconciled Whether the bank transaction is reconciled
	 * @param bool $posted Whether the bank transaction is posted
	 * @param string $bankLink Payment bank link to use, 'both', 'url' or 'direct'
	 * @return void
	 */
	private function assertPaymentDateUpdate($paymentClass, $hasBankLine, $reconciled, $posted, $bankLink = 'both')
	{
		global $db;

		$oldDate = dol_mktime(0, 0, 0, 1, 8, 2026, 'gmt');
		$newDate = dol_mktime(0, 0, 0, 1, 15, 2026, 'gmt');
		$oldSqlDate = $db->idate($oldDate);
		$payment = new $paymentClass($db);
		$paymentTable = $db->prefix().$payment->table_element;
		$bankTable = $db->prefix().'bank';
		$bookkeepingTable = $db->prefix().'accounting_bookkeeping';

		$this->assertSame(1, $db->begin());
		try {
			$bankId = 0;
			if ($hasBankLine) {
				$sql = "INSERT INTO ".$bankTable." (dateo, datev, amount, rappro)";
				$sql .= " VALUES ('".$oldSqlDate."', '".$oldSqlDate."', 10, ".($reconciled === null ? 'NULL' : (int) $reconciled).")";
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
				$bankId = (int) $db->last_insert_id($bankTable);
			}

			$directBankId = ($bankLink === 'url' ? 0 : $bankId);
			$sql = "INSERT INTO ".$paymentTable." (entity, datep, amount, fk_paiement, fk_bank)";
			$sql .= " VALUES (1, '".$oldSqlDate."', 10, 1, ".$directBankId.")";
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$paymentId = (int) $db->last_insert_id($paymentTable);

			if ($hasBankLine && $bankLink !== 'direct') {
				$sql = "INSERT INTO ".$db->prefix()."bank_url (fk_bank, type, url_id)";
				$sql .= " VALUES (".$bankId.", '".$db->escape($payment->element)."', ".$paymentId.")";
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			}
			if ($posted) {
				$sql = "INSERT INTO ".$bookkeepingTable." (piece_num, doc_date, doc_type, doc_ref, fk_doc, fk_docdet,";
				$sql .= " numero_compte, label_compte, debit, credit, fk_user_author, code_journal)";
				$sql .= " VALUES (1, '".$oldSqlDate."', 'bank', 'PAYMENT-DATE-TEST', ".$bankId.", ".$bankId.", '512', 'Bank', 10, 0, 1, 'BQ')";
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			}

			$this->assertGreaterThan(0, $payment->fetch($paymentId));
			$result = $payment->update_date($newDate);
			$blocked = $reconciled || $posted;
			if ($blocked) {
				$this->assertSame(Paiement::DATE_UPDATE_BLOCKED, $result, $paymentClass);
				$this->assertSame('PaymentDateUpdateBlocked', $payment->error);
			} else {
				$this->assertSame(0, $result, (string) $payment->error);
			}

			$expectedDate = $blocked ? $oldDate : $newDate;
			$this->assertGreaterThan(0, $payment->fetch($paymentId));
			$this->assertEquals($expectedDate, $payment->date);

			if ($hasBankLine) {
				$resql = $db->query("SELECT dateo, datev FROM ".$bankTable." WHERE rowid = ".$bankId);
				$this->assertNotFalse($resql, (string) $db->lasterror());
				$bankLine = $db->fetch_object($resql);
				$this->assertEquals($expectedDate, $db->jdate($bankLine->dateo));
				$this->assertEquals($expectedDate, $db->jdate($bankLine->datev));
			}
			if ($posted) {
				$resql = $db->query("SELECT doc_date FROM ".$bookkeepingTable." WHERE doc_type = 'bank' AND fk_doc = ".$bankId);
				$this->assertNotFalse($resql, (string) $db->lasterror());
				$this->assertEquals($oldDate, $db->jdate($db->fetch_object($resql)->doc_date));
			}
		} finally {
			$db->rollback();
		}
	}
}
