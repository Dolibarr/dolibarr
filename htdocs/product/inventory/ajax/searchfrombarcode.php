<?php
/* Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2025	MDW						<mdeweerd@users.noreply.github.com>
 */
/*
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
 *	\file       /htdocs/product/inventory/ajax/searchfrombarcode.php
 *	\brief      File to make Ajax action on product and stock
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1); // Disables token renewal
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT."/product/stock/class/entrepot.class.php";
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$warehouse = new Entrepot($db);

$action = GETPOST("action", "alpha");
$barcode = GETPOST("barcode", "alphanohtml"); // Lot/serial number may contain chars like '/' so we must not use aZ09 sanitizing here. Value is escaped before SQL use.
$product = GETPOST("product");
$response = "";

$fk_entrepot = GETPOSTINT("fk_entrepot");
$fk_inventory = GETPOSTINT("fk_inventory");
$fk_product = GETPOSTINT("fk_product");
$reelqty = (float) price2num(GETPOST("reelqty", "alpha"), 'MS');
$batch = GETPOST("batch", "alphanohtml"); // Lot/serial number may contain chars like '/' so we must not use aZ09 sanitizing here. Value is escaped before SQL use.
$mode = GETPOST("mode", "aZ");

$warehousefound = 0;
$warehouseid = 0;
$objectreturn = array();

/*
 * Action
 */

// None


/*
 * View
 */

top_httphead('application/json');

if ($action == "existbarcode" && !empty($barcode) && $user->hasRight('stock', 'lire')) {
	if (!empty($mode) && $mode == "lotserial") {
		$sql = "SELECT ps.fk_entrepot, ps.fk_product, p.barcode, pb.qty as reel, pb.batch";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_batch as pb";
		$sql .= " JOIN ".MAIN_DB_PREFIX."product_stock as ps ON pb.fk_product_stock = ps.rowid JOIN ".MAIN_DB_PREFIX."product as p ON ps.fk_product = p.rowid";
		$sql .= " WHERE pb.batch = '".$db->escape($barcode)."'";
	} else {
		$sql = "SELECT ps.fk_entrepot, ps.fk_product, p.barcode,ps.reel";
		$sql .= " FROM ".MAIN_DB_PREFIX."product_stock as ps JOIN ".MAIN_DB_PREFIX."product as p ON ps.fk_product = p.rowid";
		$sql .= " WHERE p.barcode = '".$db->escape($barcode)."'";
	}
	if (!empty($fk_entrepot)) {
		$sql .= " AND ps.fk_entrepot = '".((int) ($fk_entrepot))."'";
	}
	if (!empty($fk_product)) {
		$sql .= " AND ps.fk_product = '".((int) ($fk_product))."'";
	}
	$result = $db->query($sql);
	if ($result) {
		$nbline = $db->num_rows($result);
		for ($i = 0; $i < $nbline; $i++) {
			$object = $db->fetch_object($result);
			if (($mode == "barcode" && $barcode == $object->barcode) || ($mode == "lotserial" && $barcode == $object->batch)) {
				$warehouse->fetch(0, $product["Warehouse"]);
				if (!empty($object->fk_entrepot) && $warehouse->id == $object->fk_entrepot) {
					$warehousefound++;
					$warehouseid = $object->fk_entrepot;
					$fk_product = $object->fk_product;
					$reelqty = $object->reel;

					$objectreturn = array('fk_warehouse' => $warehouseid,'fk_product' => $fk_product,'reelqty' => $reelqty);
				}
			}
		}
		if ($warehousefound < 1) {
			$response = array('status' => 'error','errorcode' => 'NotFound','message' => 'No warehouse found for barcode'.$barcode);
		} elseif ($warehousefound > 1) {
			$response = array('status' => 'error','errorcode' => 'TooManyWarehouse','message' => 'Too many warehouse found');
		} else {
			$response = array('status' => 'success','message' => 'Warehouse found','object' => $objectreturn);
		}
	} else {
		$response = array('status' => 'error','errorcode' => 'NotFound','message' => "No results found for barcode");
	}
} else {
	$response = array('status' => 'error','errorcode' => 'ActionError','message' => "Error on action");
}

if ($action == "addnewlineproduct" && $user->hasRight('stock', 'creer')) {
	require_once DOL_DOCUMENT_ROOT."/product/inventory/class/inventory.class.php";
	$inventoryline = new InventoryLine($db);
	// Same permission and status as the counting form of the inventory page
	if (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
		$permissiontoupdatestock = $user->hasRight('stock', 'mouvement', 'creer');
	} else {
		$permissiontoupdatestock = $user->hasRight('stock', 'inventory_advance', 'write');
	}
	$inventory = new Inventory($db);
	if (!$permissiontoupdatestock) {
		$response = array('status' => 'error', 'errorcode' => 'NotEnoughPermissions', 'message' => "Not enough permissions");
	} elseif (!empty($fk_inventory) && ($inventory->fetch($fk_inventory) <= 0 || $inventory->status != $inventory::STATUS_VALIDATED)) {
		$response = array('status' => 'error', 'errorcode' => 'BadStatus', 'message' => "Inventory not found or not in a status that allows counting");
	} elseif (!empty($fk_inventory)) {
		$inventoryline->fk_inventory = $fk_inventory;

		$inventoryline->fk_warehouse = $fk_entrepot;
		$inventoryline->fk_product = $fk_product;
		$inventoryline->qty_stock = $reelqty;
		// Use '' and not NULL when there is no lot: NULL escapes the unique key, so a duplicate line would be created
		$inventoryline->batch = (string) $batch;
		$inventoryline->datec = dol_now();

		// Same checks on lot as when a line is added from the inventory page
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		$langs->load("errors");
		$errorcode = '';
		$tmpproduct = new Product($db);
		if (isModEnabled('productbatch') && $tmpproduct->fetch($fk_product) > 0) {
			if ($tmpproduct->status_batch > 0 && $inventoryline->batch === '') {
				$errorcode = 'ErrorProductNeedBatchNumber';	// The stock movement of a line without lot would be refused when recording
			} elseif (empty($tmpproduct->status_batch) && $inventoryline->batch !== '') {
				$errorcode = 'ErrorProductDoesNotNeedBatchNumber';
			}
		}

		$result = (empty($errorcode) ? $inventoryline->create($user) : -1);
		if ($result < 0 && empty($errorcode) && $db->lasterrno() == 'DB_ERROR_RECORD_ALREADY_EXISTS') {
			$errorcode = 'ErrorRecordAlreadyExists';
		}
		if ($result > 0) {
			$response = array('status' => 'success','message' => 'Success on creating line','id_line' => $result);
		} else {
			$response = array('status' => 'error','errorcode' => 'ErrorCreation','message' => "Error on line creation");
		}
		if (!empty($errorcode)) {
			$response = array('status' => 'error', 'errorcode' => $errorcode, 'message' => $langs->transnoentitiesnoconv($errorcode, $tmpproduct->ref));
		}
	} else {
		$response = array('status' => 'error','errorcode' => 'NoIdForInventory','message' => "No id for inventory");
	}
}

$response = json_encode($response);
echo $response;
