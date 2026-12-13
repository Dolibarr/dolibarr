<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       test/phpunit/ExpeditionLineFetchTest.php
 * \ingroup    test
 * \brief      Unit tests for shipment line loading.
 */

global $conf,$user,$langs,$db,$mysoc;
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';

// These unit tests need no database connection.
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/conf.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/db/Database.interface.php';
require_once DOL_DOCUMENT_ROOT.'/expedition/class/expedition.class.php';

/**
 * Shipment line loading tests using database result fixtures.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class ExpeditionLineFetchTest extends CommonClassTest
{
	/** @var Conf|null Original configuration */
	private $savedConf;

	/** @var ExtraFields|null Original extrafields cache */
	private $savedExtrafields;

	/**
	 * Isolate configuration and extrafields from the rest of the suite.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		global $conf, $extrafields;
		$this->savedConf = $conf;
		$this->savedExtrafields = $extrafields;
		$conf = new Conf();
	}

	/**
	 * Restore the suite configuration and extrafields cache.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $extrafields;
		$conf = $this->savedConf;
		$extrafields = $this->savedExtrafields;
		parent::tearDown();
	}

	/**
	 * Build a stored shipment line, including nullable relationships.
	 *
	 * @param int|null $warehouseId Warehouse id
	 * @return stdClass Database result row
	 */
	private function createLineRow($warehouseId)
	{
		return (object) array(
			'rowid' => 42,
			'fk_expedition' => 12,
			'fk_entrepot' => $warehouseId,
			'fk_product' => 7,
			'fk_parent' => 41,
			'description' => 'Shipment line',
			'fk_unit' => null,
			'fk_element' => 23,
			'fk_elementdet' => 24,
			'element_type' => 'commande',
			'qty' => 2,
			'rang' => 1,
			'extraparams' => '{"source":"test"}',
			// Product columns joined by fetch_lines_free()
			'product_ref' => 'PRODUCT7',
			'product_label' => 'Product 7',
			'fk_product_type' => 0,
			'product_barcode' => null,
			'weight' => 2,
			'weight_units' => 0,
			'volume' => null,
			'volume_units' => null,
		);
	}

	/**
	 * Direct loading restores product, parent and both warehouse properties.
	 * A subsequent fetch must also clear relationships stored as NULL.
	 *
	 * @return void
	 */
	public function testFetchRestoresLineRelationships()
	{
		$row = $this->createLineRow(3);
		$unlinkedRow = $this->createLineRow(null);
		$unlinkedRow->fk_product = null;
		$unlinkedRow->fk_parent = null;
		$unlinkedRow->extraparams = null;

		$db = $this->createMock(Database::class);
		$db->expects($this->exactly(2))->method('query')->willReturnCallback(function ($sql) {
			$this->assertStringContainsString('ed.fk_product', $sql);
			$this->assertStringContainsString('ed.fk_parent', $sql);
			$this->assertStringContainsString('WHERE ed.rowid = 42', $sql);
			return true;
		});
		$db->expects($this->exactly(2))->method('fetch_object')->willReturnOnConsecutiveCalls($row, $unlinkedRow);
		$db->expects($this->exactly(2))->method('free');

		$line = new ExpeditionLigne($db);
		foreach (array($row, $unlinkedRow) as $expected) {
			$this->assertSame(1, $line->fetch(42));
			$this->assertSame($expected->fk_product, $line->fk_product);
			$this->assertSame($expected->fk_parent, $line->fk_parent);
			$this->assertSame($expected->fk_entrepot, $line->entrepot_id);
			$this->assertSame($expected->fk_entrepot, $line->fk_entrepot);
			$this->assertSame($expected->element_type, $line->element_type);
			$this->assertSame(42, $line->id);
			$this->assertSame(12, $line->fk_expedition);
			$this->assertSame(2, $line->qty);
			$this->assertSame($expected->extraparams ? array('source' => 'test') : array(), $line->extraparams);
		}
	}

	/**
	 * Simple shipments expose the native origin type and warehouse properties.
	 *
	 * @return void
	 */
	public function testFetchLinesFreeRestoresWarehouseAndOriginType()
	{
		global $extrafields;
		$row = $this->createLineRow(3);
		$unassignedRow = $this->createLineRow(null);
		$unassignedRow->rowid = 43;
		$unassignedRow->fk_parent = null;
		$unassignedRow->element_type = 'shipping';
		$unassignedRow->fk_element = null;
		$unassignedRow->fk_elementdet = null;

		$db = $this->createMock(Database::class);
		$db->expects($this->once())->method('query')->with($this->stringContains('WHERE ed.fk_expedition = 12'))->willReturn(true);
		$db->expects($this->once())->method('num_rows')->willReturn(2);
		$db->expects($this->exactly(2))->method('fetch_object')->willReturnOnConsecutiveCalls($row, $unassignedRow);
		$db->expects($this->once())->method('free');
		$extrafields = new ExtraFields($db);
		$extrafields->attributes['expeditiondet'] = array('loaded' => 1, 'label' => array());

		$shipment = new Expedition($db);
		$shipment->id = 12;
		$this->assertSame(1, $shipment->fetch_lines_free());
		$this->assertCount(2, $shipment->lines);
		foreach (array($row, $unassignedRow) as $index => $expected) {
			$line = $shipment->lines[$index];
			$this->assertSame($expected->rowid, $line->id);
			$this->assertSame($expected->fk_product, $line->fk_product);
			$this->assertSame($expected->fk_parent, $line->fk_parent);
			$this->assertSame($expected->fk_entrepot, $line->entrepot_id);
			$this->assertSame($expected->fk_entrepot, $line->fk_entrepot);
			$this->assertSame($expected->element_type, $line->element_type);
			$this->assertSame($expected->fk_elementdet, $line->fk_elementdet);
			$this->assertSame($expected->qty, $line->qty_shipped);
			$this->assertSame($expected->product_ref, $line->product_ref);
			$this->assertSame($expected->weight, $line->weight);
		}
	}

	/**
	 * Editing keeps the stored product and defaults to the stored warehouse.
	 * Explicit warehouse changes and removals are written by the native line method.
	 *
	 * @return void
	 */
	public function testUpdateFreeLinePreservesProductAndHandlesWarehouse()
	{
		global $extrafields;
		foreach (array(null, 5, 0) as $warehouse) {
			$row = $this->createLineRow(3);
			$row->element_type = 'shipping';
			$row->fk_elementdet = null;
			$row->fk_parent = null;
			$expectedWarehouse = $warehouse === null ? 3 : $warehouse;
			$db = $this->createMock(Database::class);
			$db->method('escape')->willReturnArgument(0);
			$db->expects($this->exactly(3))->method('query')->willReturnCallback(function ($sql) use ($expectedWarehouse) {
				if (strpos($sql, 'UPDATE ') === 0) {
					$this->assertStringContainsString('fk_entrepot = '.($expectedWarehouse ?: 'null'), $sql);
					$this->assertStringContainsString('qty = 4', $sql);
					$this->assertStringContainsString('WHERE rowid = 42', $sql);
				} else {
					$this->assertStringContainsString('SELECT ', $sql);
					$this->assertStringContainsString('expeditiondet', $sql);
				}
				return true;
			});
			$db->expects($this->exactly(2))->method('fetch_object')->willReturn($row);
			$db->expects($this->exactly(2))->method('begin');
			$db->expects($this->exactly(2))->method('commit');
			$db->expects($this->never())->method('rollback');
			$extrafields = new ExtraFields($db);
			$extrafields->attributes['expeditiondet'] = array('loaded' => 1, 'label' => array());

			$shipment = new Expedition($db);
			$shipment->id = 12;
			$shipment->status = Expedition::STATUS_DRAFT;
			if ($warehouse === null) {
				$result = $shipment->updatelinefree(42, 4, 'shipping', 0, 0, 1, 'Updated line', 0, 1);
			} else {
				// Even a different supplied product must not change which product is checked.
				$result = $shipment->updatelinefree(42, 4, 'shipping', 99, 0, 1, 'Updated line', 0, 1, array(), $warehouse);
			}
			$this->assertSame(1, $result);
			$this->assertSame(7, $shipment->line->fk_product);
			$this->assertSame($expectedWarehouse, $shipment->line->entrepot_id);
			$this->assertSame($expectedWarehouse, $shipment->line->fk_entrepot);
			$this->assertSame(3, $shipment->line->oldline->entrepot_id);
		}
	}

	/**
	 * A failed read must not reach the update or lose the database error.
	 *
	 * @return void
	 */
	public function testUpdateFreeLineStopsOnFetchFailure()
	{
		$db = $this->createMock(Database::class);
		$db->expects($this->once())->method('query')->willReturn(false);
		$db->method('lasterror')->willReturn('Shipment line read failed');
		$db->expects($this->once())->method('begin');
		$db->expects($this->once())->method('rollback');
		$db->expects($this->never())->method('commit');
		$shipment = new Expedition($db);
		$shipment->id = 12;
		$shipment->status = Expedition::STATUS_DRAFT;
		$this->assertSame(-1, $shipment->updatelinefree(42, 4, 'shipping', 0, 0, 1, 'Updated line', 0, 1));
		$this->assertSame('Shipment line read failed', $shipment->error);
	}

	/**
	 * Build a source row as returned by the union query of fetch_lines().
	 *
	 * @param int    $lineId       Id of shipment line
	 * @param string $elementType  Type of source object
	 * @param int    $fkElementdet Id of source line
	 * @param float  $qtyShipped   Shipped quantity
	 * @return stdClass Database result row
	 */
	private function createSourceRow($lineId, $elementType, $fkElementdet, $qtyShipped)
	{
		return (object) array(
			'rowid' => $fkElementdet,
			'fk_product' => 7,
			'custom_label' => 'Test line',
			'description' => 'Shipment line',
			'qty_asked' => 4,
			'product_type' => 0,
			'fk_unit' => null,
			'total_ht' => 10,
			'total_localtax1' => 0,
			'total_localtax2' => 0,
			'total_ttc' => 12,
			'total_tva' => 2,
			'fk_remise_except' => 0,
			'fk_fournprice' => 0,
			'vat_src_code' => '',
			'tva_tx' => 0,
			'localtax1_tx' => 0,
			'localtax2_tx' => 0,
			'localtax1_type' => '0',
			'localtax2_type' => '0',
			'info_bits' => 0,
			'price' => 10,
			'subprice' => 10,
			'remise_percent' => 0,
			'pa_ht' => 0,
			'fk_multicurrency' => 0,
			'multicurrency_code' => '',
			'multicurrency_subprice' => 0,
			'multicurrency_total_ht' => 0,
			'multicurrency_total_tva' => 0,
			'multicurrency_total_ttc' => 0,
			'rang' => 1,
			'date_start' => null,
			'date_end' => null,
			'special_code' => 0,
			'line_id' => $lineId,
			'qty_shipped' => $qtyShipped,
			'fk_element' => 23,
			'fk_elementdet' => $fkElementdet,
			'element_type' => $elementType,
			'fk_entrepot' => 3,
			'extraparams' => null,
			'product_ref' => 'PRODUCT7',
			'product_label' => 'Product 7',
			'fk_product_type' => 0,
			'product_barcode' => null,
			'weight' => 2,
			'weight_units' => 0,
			'length' => null,
			'length_units' => null,
			'width' => null,
			'width_units' => null,
			'height' => null,
			'height_units' => null,
			'surface' => null,
			'surface_units' => null,
			'volume' => null,
			'volume_units' => null,
			'product_tosell' => 1,
			'product_tobuy' => 1,
			'product_tobatch' => 0,
			'stockable_product' => 1,
		);
	}

	/**
	 * fetch_lines() must resolve each line against the source table of its own element_type,
	 * so an order line and a proposal line sharing the same fk_elementdet stay separate,
	 * and lines of both order spellings are loaded through the union query.
	 *
	 * @return void
	 */
	public function testFetchLinesSeparatesLinesByElementType()
	{
		global $extrafields;

		$orderRow = $this->createSourceRow(51, 'order', 24, 2);
		$propalRow = $this->createSourceRow(52, 'propal', 24, 1);

		$db = $this->createMock(Database::class);
		$db->method('sanitize')->willReturnArgument(0);
		$db->expects($this->once())->method('query')->willReturnCallback(function ($sql) {
			// One union query must cover all source types and filter on element_type
			$this->assertStringContainsString('UNION ALL', $sql);
			$this->assertStringContainsString("ed.element_type IN ('commande','order')", $sql);
			$this->assertStringContainsString("ed.element_type IN ('propal')", $sql);
			$this->assertStringContainsString('INNER JOIN', $sql);
			return true;
		});
		$db->expects($this->once())->method('num_rows')->willReturn(2);
		$db->expects($this->exactly(2))->method('fetch_object')->willReturnOnConsecutiveCalls($orderRow, $propalRow);
		$db->expects($this->once())->method('free');
		$extrafields = new ExtraFields($db);
		$extrafields->attributes['expeditiondet'] = array('loaded' => 1, 'label' => array());

		$shipment = new Expedition($db);
		$shipment->id = 12;
		$this->assertSame(1, $shipment->fetch_lines());

		// An order line and a propal line with the same fk_elementdet are two separate shipment lines
		$this->assertCount(2, $shipment->lines);
		$this->assertSame('order', $shipment->lines[0]->element_type);
		$this->assertSame(24, $shipment->lines[0]->origin_line_id);
		$this->assertSame(2, $shipment->lines[0]->qty_shipped);
		$this->assertSame('propal', $shipment->lines[1]->element_type);
		$this->assertSame(24, $shipment->lines[1]->origin_line_id);
		$this->assertSame(1, $shipment->lines[1]->qty_shipped);
	}
}
