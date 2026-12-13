<?php
/* Copyright (C) 2026 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 */

/**
 *      \file       test/phpunit/AssetTest.php
 *      \ingroup    asset
 *      \brief      PHPUnit test for Asset class.
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf, $user, $langs, $db;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver

//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/asset/class/asset.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$langs->load("main");


/**
 * Class AssetTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class AssetTest extends CommonClassTest
{
	/**
	 * Test that the depreciation plan is the same whatever the timezone of the server
	 *
	 * The plan of an asset in service on a middle of a fiscal year and disposed of in the middle
	 * of another one is computed under several server timezones. Before the fix of the fiscal
	 * period anchoring, a negative UTC offset made the loop skip a whole annuity and a positive
	 * one shifted the stored period dates.
	 *
	 * @return void
	 */
	public function testCalculationDepreciationIndependentFromServerTimezone()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savtz = date_default_timezone_get();
		$savdaysperyear = empty($conf->global->ASSET_DEPRECIATION_DURATION_PER_YEAR) ? '' : $conf->global->ASSET_DEPRECIATION_DURATION_PER_YEAR;
		$savconvention = empty($conf->global->ASSET_DEPRECIATION_DAY_COUNT_CONVENTION) ? '' : $conf->global->ASSET_DEPRECIATION_DAY_COUNT_CONVENTION;

		// Make the proration deterministic whatever the setup of the instance
		$conf->global->ASSET_DEPRECIATION_DURATION_PER_YEAR = 360;
		$conf->global->ASSET_DEPRECIATION_DAY_COUNT_CONVENTION = 'THIRTY_360';

		$expectedplan = array();
		$plans = array();

		try {
			$this->cleanTestData();

			$this->createTestFiscalYears();
			$assetid = $this->createTestAsset();

			foreach (array('UTC', 'Europe/Paris', 'Pacific/Honolulu') as $tzserver) {
				// Delete the lines of a previous run of the loop, then compute the plan again
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."asset_depreciation WHERE fk_asset = ".((int) $assetid));

				date_default_timezone_set($tzserver);

				$asset = new Asset($db);
				$result = $asset->fetch($assetid);
				print __METHOD__." tz=".$tzserver." fetch=".$result."\n";
				$this->assertGreaterThan(0, $result);

				$result = $asset->calculationDepreciation();
				print __METHOD__." tz=".$tzserver." calculationDepreciation=".$result."\n";
				$this->assertGreaterThanOrEqual(0, $result, implode(', ', $asset->errors));

				$plans[$tzserver] = $this->getDepreciationLines($assetid);

				date_default_timezone_set($savtz);
			}

			// The plan must be strictly identical whatever the timezone of the server
			$expectedplan = $plans['UTC'];
			foreach ($plans as $tzserver => $plan) {
				$this->assertEquals($expectedplan, $plan, 'the plan must be the same under tz '.$tzserver);
			}

			// The plan must cover every fiscal year: the first partial one, two complete ones,
			// and the one of the disposal. A missing annuity was the bug under a negative offset.
			$this->assertCount(4, $expectedplan, $this->getDepreciationLines($assetid, 'string'));

			// The first period is prorated on the days of service (2022-03-10 -> 2022-07-31, 141 days in 30/360)
			$this->assertSame('2021 - 2022', $expectedplan[0]['ref']);
			$this->assertSame(1018.33, $expectedplan[0]['depreciation_ht']);

			// The complete fiscal years
			$this->assertSame('2022 - 2023', $expectedplan[1]['ref']);
			$this->assertSame(2600.0, $expectedplan[1]['depreciation_ht']);
			$this->assertSame('2023 - 2024', $expectedplan[2]['ref']);
			$this->assertSame(2600.0, $expectedplan[2]['depreciation_ht']);

			// The disposal period is prorated on the days before the disposal (2024-08-01 -> 2025-02-23, 203 days in 30/360)
			$this->assertSame('2024 - 2025 - Disposal', $expectedplan[3]['ref']);
			$this->assertSame(1466.11, $expectedplan[3]['depreciation_ht']);
		} finally {
			date_default_timezone_set($savtz);

			// Restore the proration setup of the instance
			if ($savdaysperyear !== '') {
				$conf->global->ASSET_DEPRECIATION_DURATION_PER_YEAR = $savdaysperyear;
			} else {
				unset($conf->global->ASSET_DEPRECIATION_DURATION_PER_YEAR);
			}
			if ($savconvention !== '') {
				$conf->global->ASSET_DEPRECIATION_DAY_COUNT_CONVENTION = $savconvention;
			} else {
				unset($conf->global->ASSET_DEPRECIATION_DAY_COUNT_CONVENTION);
			}

			$this->cleanTestData();
		}

		return $expectedplan;
	}

	/**
	 * Create the fiscal years August -> July covering the life of the test asset
	 *
	 * @return void
	 */
	private function createTestFiscalYears()
	{
		global $conf, $db;

		$fiscalyears = array(
			array('2021-08-01', '2022-07-31'),
			array('2022-08-01', '2023-07-31'),
			array('2023-08-01', '2024-07-31'),
			array('2024-08-01', '2025-07-31'),
			array('2025-08-01', '2026-07-31'),
		);

		$i = 1;
		foreach ($fiscalyears as $fiscalyear) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_fiscalyear (entity, label, date_start, date_end, statut, datec)";
			$sql .= " VALUES (".((int) $conf->entity).", 'TESTASSETFY-".$i."', '".$fiscalyear[0]."', '".$fiscalyear[1]."', 0, '".$db->idate(dol_now())."')";
			$result = $db->query($sql);
			$this->assertNotFalse($result, (string) $db->lasterror());
			$i++;
		}
	}

	/**
	 * Create the test asset: in service 2022-03-10, disposed 2025-02-23, 13000 HT, straight line 5 years
	 *
	 * @return int		Id of the asset
	 */
	private function createTestAsset()
	{
		global $conf, $db;

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."asset (entity, ref, label, qty, acquisition_type, asset_type, not_depreciated, date_acquisition, date_start, acquisition_value_ht, disposal_date, disposal_depreciated, status, date_creation, tms, fk_user_creat)";
		$sql .= " VALUES (".((int) $conf->entity).", 'TESTASSET-1', 'Test asset for depreciation plan', 1, 0, 1, false, '2022-03-10', '2022-03-10', 13000, '2025-02-23', true, 1, '".$db->idate(dol_now())."', '".$db->idate(dol_now())."', 1)";
		$result = $db->query($sql);
		$this->assertNotFalse($result, (string) $db->lasterror());
		$assetid = (int) $db->last_insert_id(MAIN_DB_PREFIX."asset");

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."asset_depreciation_options_economic (fk_asset, depreciation_type, accelerated_depreciation_option, degressive_coefficient, duration, duration_type, amount_base_depreciation_ht, amount_base_deductible_ht)";
		// The column is boolean on fresh installs but stayed integer on PostgreSQL databases migrated from before v19 (broken VPGSQL migration line), the string '0' is accepted by both
		$sql .= " VALUES (".$assetid.", 0, '0', 0, 5, 0, 13000, 0)";
		$result = $db->query($sql);
		$this->assertNotFalse($result, (string) $db->lasterror());

		return $assetid;
	}

	/**
	 * Return the depreciation lines of an asset as stored in database
	 *
	 * @param	int		$assetid	Id of the asset
	 * @param	string	$format		'array' or 'string' (for debug output)
	 * @return	array|string			Array of lines, or a printable string
	 */
	private function getDepreciationLines($assetid, $format = 'array')
	{
		global $db;

		$sql = "SELECT ref, depreciation_date, depreciation_ht, cumulative_depreciation_ht FROM ".MAIN_DB_PREFIX."asset_depreciation";
		$sql .= " WHERE fk_asset = ".((int) $assetid);
		$sql .= " ORDER BY depreciation_date";
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, (string) $db->lasterror());

		$lines = array();
		$string = '';
		while ($obj = $db->fetch_object($resql)) {
			if ($format == 'string') {
				$string .= $obj->ref." | ".$obj->depreciation_date." | ".$obj->depreciation_ht."\n";
				continue;
			}
			$lines[] = array(
				'ref' => $obj->ref,
				'depreciation_date' => $obj->depreciation_date,
				'depreciation_ht' => (float) $obj->depreciation_ht,
				'cumulative_depreciation_ht' => (float) $obj->cumulative_depreciation_ht,
			);
		}

		return ($format == 'string') ? $string : $lines;
	}

	/**
	 * Delete the test fiscal years, asset, options and depreciation lines
	 *
	 * @return void
	 */
	private function cleanTestData()
	{
		global $db;

		$db->query("DELETE FROM ".MAIN_DB_PREFIX."asset_depreciation WHERE fk_asset IN (SELECT rowid FROM ".MAIN_DB_PREFIX."asset WHERE ref = 'TESTASSET-1')");
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."asset_depreciation_options_economic WHERE fk_asset IN (SELECT rowid FROM ".MAIN_DB_PREFIX."asset WHERE ref = 'TESTASSET-1')");
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."asset_depreciation_options_fiscal WHERE fk_asset IN (SELECT rowid FROM ".MAIN_DB_PREFIX."asset WHERE ref = 'TESTASSET-1')");
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."asset WHERE ref = 'TESTASSET-1'");
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_fiscalyear WHERE label LIKE 'TESTASSETFY-%'");
	}
}
