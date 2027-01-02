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
 * @return array{columns:array<int,string>,static:array<int,array{target:string,value:string}>,calculated:array<int,array{target:string,expression:string,rounding:?int}>}|false
 */
function import_decode_mapping($serialized)
{
	$columns = array();
	$static = array();
	$calculated = array();
	if (substr($serialized, 0, 1) === '{') {
		$data = json_decode($serialized, true);
		if (!is_array($data) || !isset($data['version'], $data['columns'], $data['static']) || !in_array($data['version'], array(1, 2), true) || !is_array($data['columns']) || !is_array($data['static'])) {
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
		if ($data['version'] === 2) {
			if (!isset($data['calculated']) || !is_array($data['calculated'])) {
				return false;
			}
			foreach ($data['calculated'] as $row) {
				if (!is_array($row) || !isset($row['target'], $row['expression']) || !is_string($row['target']) || !is_string($row['expression']) || (isset($row['rounding']) && !is_int($row['rounding']))) {
					return false;
				}
				$calculated[] = array('target' => $row['target'], 'expression' => $row['expression'], 'rounding' => isset($row['rounding']) ? $row['rounding'] : null);
			}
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
	return array('columns' => $columns, 'static' => $static, 'calculated' => $calculated);
}

/**
 * Validate mappings against the active import dataset.
 *
 * @param array<int,string> $columns File column mappings
 * @param array<int,array{target:string,value:string}> $static Static mappings
 * @param array<string,string> $targets Available targets
 * @param array<int,array{target:string,expression:string,rounding:?int}> $calculated Calculated mappings
 * @param int|null $sourcecount Source columns, if known
 * @return string Empty on success, otherwise a translation key
 */
function import_validate_mapping($columns, $static, $targets, $calculated = array(), $sourcecount = null)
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
	foreach ($calculated as $row) {
		if ($row['expression'] === '' || $row['target'] === '' || $row['target'] === '-1') {
			return 'ImportCalculatedValueRequired';
		}
		if (!isset($targets[$row['target']])) {
			return 'ImportInvalidTarget';
		}
		if (isset($selected[$row['target']])) {
			return 'ImportDuplicateTarget';
		}
		$selected[$row['target']] = true;
		require_once __DIR__.'/../../imports/class/importformula.class.php';
		try {
			$formula = new ImportFormula($row['expression'], $row['rounding']);
			if ($sourcecount !== null) {
				$formula->validateColumns($sourcecount);
			}
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}
	}
	return '';
}

/**
 * Prepare calculated expressions once for an import request.
 *
 * @param array<int,array{target:string,expression:string,rounding:?int}> $calculated Calculated mappings
 * @param int $sourcecount Number of source columns
 * @return array<string,ImportFormula> Expressions indexed by target
 * @throws InvalidArgumentException Invalid expression or column reference
 */
function import_compile_calculated_values($calculated, $sourcecount)
{
	require_once __DIR__.'/../../imports/class/importformula.class.php';
	$formulas = array();
	foreach ($calculated as $row) {
		$formula = new ImportFormula($row['expression'], $row['rounding']);
		$formula->validateColumns($sourcecount);
		$formulas[$row['target']] = $formula;
	}
	return $formulas;
}

/**
 * Calculate all generated values before hooks or SQL can act on the row.
 *
 * @param array<int,array{val:mixed,type:int}> $record Original source record
 * @param int $sourcecount Source column count
 * @param int $base Source index base
 * @param array<int,array{target:string,value:string}> $static Static mappings
 * @param array<string,ImportFormula> $formulas Compiled calculated mappings
 * @return array{record:array<int,array{val:mixed,type:int}>,error:string,target:string}
 */
function import_prepare_generated_values($record, $sourcecount, $base, $static, $formulas)
{
	$values = array_values($record);
	if (count($values) === 0 || (count($values) === 1 && ($values[0]['val'] === '' || $values[0]['val'] === null))) {
		return array('record' => $record, 'error' => '', 'target' => '');
	}
	$generated = $static;
	foreach ($formulas as $target => $formula) {
		try {
			$value = $formula->evaluate($record, $base);
		} catch (InvalidArgumentException $e) {
			return array('record' => $record, 'error' => $e->getMessage(), 'target' => $target);
		} catch (DolSafeEvalException $e) {
			return array('record' => $record, 'error' => 'ImportFormulaCalculationFailed', 'target' => $target);
		}
		$generated[] = array('target' => $target, 'value' => $value);
	}
	return array('record' => import_append_static_values($record, $sourcecount, $base, $generated), 'error' => '', 'target' => '');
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
	if (count($values) === 0 || (count($values) === 1 && ($values[0]['val'] === '' || $values[0]['val'] === null))) {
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
