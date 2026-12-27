<?php
/* Copyright (C) 2006-2009  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2007       Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2010       Regis Houssin           <regis.houssin@inodbox.com>
 * Copyright (C) 2010       Juanjo Menent           <jmenent@2byte.es>
 * Copyright (C) 2018-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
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
 *  \file       htdocs/core/lib/import.lib.php
 *  \brief      basic set of functions for the import module
 *  \ingroup    import
 */

/**
 * Function to return list of tabs for import pages
 *
 * @param	string		$param		Params to add on url links
 * @param	int			$maxstep	Limit steps to maxstep or no limit if 0
 * @return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function import_prepare_head($param, $maxstep = 0)
{
	global $langs;

	if (empty($maxstep)) {
		$maxstep = 6;
	}

	$h = 0;
	$head = array();
	$i = 1;
	while ($i <= $maxstep) {
		if ($i < 6) {
			$head[$h][0] = DOL_URL_ROOT.'/imports/import.php?step='.$i.$param;
		} else {
			$head[$h][0] = DOL_URL_ROOT.'/imports/import.php?step=5'.$param; // For step6, link is to step 5
		}
		$head[$h][1] = $langs->trans("Step")." ".$i;
		$head[$h][2] = 'step'.$i;
		$h++;
		$i++;
	}

	return $head;
}

/**
 * Decode a saved import mapping, including legacy profiles.
 *
 * @param string $serialized Saved mapping
 * @return array{columns:array<int,string>,static:array<int,array{target:string,value:string}>}|false
 */
function import_decode_mapping($serialized)
{
	$columns = array();
	$static = array();
	if (substr($serialized, 0, 1) === '{') {
		$data = json_decode($serialized, true);
		if (!is_array($data) || !isset($data['version'], $data['columns'], $data['static']) || $data['version'] !== 1 || !is_array($data['columns']) || !is_array($data['static'])) {
			return false;
		}
		foreach ($data['columns'] as $position => $target) {
			if (!ctype_digit((string) $position) || (int) $position < 1 || !is_string($target)) {
				return false;
			}
			$columns[(int) $position] = $target;
		}
		foreach ($data['static'] as $row) {
			if (!is_array($row) || !isset($row['target'], $row['value']) || !is_string($row['target']) || !is_string($row['value'])) {
				return false;
			}
			$static[] = array('target' => $row['target'], 'value' => $row['value']);
		}
	} else {
		if ($serialized === '') {
			return false;
		}
		foreach (explode(',', $serialized) as $entry) {
			$parts = explode('=', $entry, 2);
			if (count($parts) !== 2 || !ctype_digit($parts[0]) || $parts[1] === '') {
				return false;
			}
			if ((int) $parts[0] > 0 && $parts[1] !== '0') {
				$columns[(int) $parts[0]] = $parts[1];
			}
		}
	}
	return array('columns' => $columns, 'static' => $static);
}

/**
 * Validate mappings against the active import dataset.
 *
 * @param array<int,string> $columns File column mappings
 * @param array<int,array{target:string,value:string}> $static Static mappings
 * @param array<string,string> $targets Available targets
 * @return string Empty on success, otherwise a translation key
 */
function import_validate_mapping($columns, $static, $targets)
{
	$selected = array();
	foreach ($columns as $target) {
		if (!isset($targets[$target])) {
			return 'ImportInvalidTarget';
		}
		if (isset($selected[$target])) {
			return 'ImportDuplicateTarget';
		}
		$selected[$target] = true;
	}
	foreach ($static as $row) {
		if ($row['value'] === '' || $row['target'] === '' || $row['target'] === '-1') {
			return 'ImportStaticValueRequired';
		}
		if (!isset($targets[$row['target']])) {
			return 'ImportInvalidTarget';
		}
		if (isset($selected[$row['target']])) {
			return 'ImportDuplicateTarget';
		}
		$selected[$row['target']] = true;
	}
	return '';
}

/**
 * Add static fields to a source record without changing its indexing convention.
 *
 * @param array<int,array{val:mixed,type:int}> $record Source record
 * @param int $sourcecount Number of source columns
 * @param int $base Source record index base (0 for CSV, 1 for XLSX)
 * @param array<int,array{target:string,value:string}> $static Static mappings
 * @return array<int,array{val:mixed,type:int}>
 */
function import_append_static_values($record, $sourcecount, $base, $static)
{
	$values = array_values($record);
	if (count($values) === 0 || (count($values) === 1 && empty($values[0]['val']))) {
		return $record;
	}
	for ($i = 0; $i < $sourcecount; $i++) {
		if (!isset($record[$i + $base])) {
			$record[$i + $base] = array('val' => '', 'type' => -1);
		}
	}
	foreach ($static as $offset => $row) {
		$record[$sourcecount + $offset + $base] = array('val' => $row['value'], 'type' => 1);
	}
	ksort($record);
	return $record;
}
