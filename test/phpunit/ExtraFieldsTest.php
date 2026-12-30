<?php
/* Copyright (C) 2026		ATM Consulting		<support@atm-consulting.fr>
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
 *      \file       test/phpunit/ExtraFieldsTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/extrafields.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class ExtraFieldsTest extends CommonClassTest
{
	/**
	 * Data provider for testIsEmptyValue
	 *
	 * @return array<string,array{0:mixed,1:string,2:bool}>
	 */
	public static function isEmptyValueProvider()
	{
		return array(
			'int null' => array(null, 'int', true),
			'int empty string' => array('', 'int', true),
			'int zero string' => array('0', 'int', false),
			'int zero' => array(0, 'int', false),
			'int value' => array('5', 'int', false),
			'double zero string' => array('0', 'double', false),
			'double zero decimal' => array('0.00', 'double', false),
			'price zero string' => array('0', 'price', false),
			'varchar zero string' => array('0', 'varchar', true),
			'varchar value' => array('abc', 'varchar', false),
			'select empty' => array('0', 'select', true),
			'sellist zero' => array('0', 'sellist', true),
			'link minus one' => array('-1', 'link', true),
		);
	}

	/**
	 * Zero is a valid value for a mandatory numeric extrafield.
	 *
	 * @param	mixed	$value		Value to test
	 * @param	string	$type		Extrafield type
	 * @param	bool	$expected	Expected result
	 * @return	void
	 *
	 * @dataProvider isEmptyValueProvider
	 */
	public function testIsEmptyValue($value, $type, $expected)
	{
		$this->assertSame($expected, ExtraFields::isEmptyValue($value, $type));
	}

	/**
	 * Build an extrafields object with one test definition.
	 *
	 * @param string $list Visibility expression
	 * @param string $perms Permission expression
	 * @param string $enabled Enablement expression
	 * @return ExtraFields
	 */
	private function getExtraFieldsWithDefinition($list, $perms = '1', $enabled = '1')
	{
		global $db;

		$extrafields = new ExtraFields($db);
		$extrafields->attributes['projet_task']['label']['test'] = 'Test';
		$extrafields->attributes['projet_task']['list']['test'] = $list;
		$extrafields->attributes['projet_task']['perms']['test'] = $perms;
		$extrafields->attributes['projet_task']['enabled']['test'] = $enabled;

		return $extrafields;
	}

	/**
	 * Check visibility according to list, enablement and permission expressions.
	 *
	 * @return void
	 */
	public function testIsExtraFieldVisibleRespectsListEnablementAndPermissions()
	{
		$cases = array(
			'visible on list and forms' => array('1', '1', '1', true),
			'visible on list only' => array('2', '1', '1', true),
			'hidden everywhere' => array('0', '1', '1', false),
			'empty visibility' => array('', '1', '1', false),
			'selectable but unchecked' => array('-1', '1', '1', true),
			'other negative visibility' => array('-2', '1', '1', true),
			'visible on forms only' => array('3', '1', '1', false),
			'negative forms only' => array('-3', '1', '1', false),
			'permission denied' => array('1', '0', '1', false),
			'permission not restricted' => array('1', '', '1', true),
			'permission expression granted' => array('1', '$user->id > 0', '1', true),
			'permission expression denied' => array('1', '$user->id < 0', '1', false),
			'enablement expression denied' => array('1', '1', '$user->id < 0', false),
			'disabled' => array('1', '1', '0', false),
			'empty enablement keeps default' => array('1', '1', '', true),
		);

		foreach ($cases as $label => $case) {
			list($list, $perms, $enabled, $expected) = $case;
			$extrafields = $this->getExtraFieldsWithDefinition($list, $perms, $enabled);
			$this->assertSame($expected, $extrafields->isExtraFieldVisible('test', 'projet_task'), $label);
		}

		$extrafields = $this->getExtraFieldsWithDefinition('1');
		$this->assertFalse($extrafields->isExtraFieldVisible('unknown', 'projet_task'));
	}

	/**
	 * Check that sorting on a hidden extrafield rejects the whole sort request.
	 *
	 * @return void
	 */
	public function testFilterSortFieldRejectsHiddenExtraFields()
	{
		$extrafields = $this->getExtraFieldsWithDefinition('1');
		foreach (array('selectable' => '-1', 'hidden' => '0', 'formonly' => '3') as $key => $list) {
			$extrafields->attributes['projet_task']['label'][$key] = $key;
			$extrafields->attributes['projet_task']['list'][$key] = $list;
			$extrafields->attributes['projet_task']['perms'][$key] = '1';
			$extrafields->attributes['projet_task']['enabled'][$key] = '1';
		}

		$cases = array(
			'standard field' => array('t.ref', 'DESC', 't.ref', 'DESC'),
			'standard field with extrafield name' => array('t.hidden', 'DESC', 't.hidden', 'DESC'),
			'visible extrafield' => array('ef.test', 'ASC', 'ef.test', 'ASC'),
			'visible select alias' => array('options_test', 'ASC', 'options_test', 'ASC'),
			'selectable extrafield' => array('ef.selectable', 'DESC', 'ef.selectable', 'DESC'),
			'uppercase visible prefix' => array('EF.test', 'ASC', 'EF.test', 'ASC'),
			'uppercase visible alias' => array('OPTIONS_test', 'ASC', 'OPTIONS_test', 'ASC'),
			'multiple visible fields' => array('t.ref,ef.test', 'ASC,DESC', 't.ref,ef.test', 'ASC,DESC'),
			'hidden extrafield' => array('ef.hidden', 'ASC', '', ''),
			'hidden select alias' => array('options_hidden', 'ASC', '', ''),
			'form only extrafield' => array('ef.formonly', 'ASC', '', ''),
			'mixed sort with hidden extrafield' => array('t.ref,ef.hidden', 'ASC,DESC', '', ''),
			'unknown extrafield' => array('ef.unknown', 'ASC', '', ''),
			'uppercase hidden prefix' => array('EF.hidden', 'ASC', '', ''),
			'uppercase hidden alias' => array('OPTIONS_hidden', 'ASC', '', ''),
		);

		foreach ($cases as $label => $case) {
			$result = $extrafields->filterSortField($case[0], $case[1], 'projet_task');
			$expected = array('sortfield' => $case[2], 'sortorder' => $case[3]);
			$this->assertSame($expected, $result, $label);
		}

		$result = $extrafields->filterSortField('efpt.hidden', 'DESC', 'projet_task', 'efpt.');
		$this->assertSame(array('sortfield' => '', 'sortorder' => ''), $result);
		$result = $extrafields->filterSortField('efpt.selectable', 'DESC', 'projet_task', 'efpt.');
		$this->assertSame(array('sortfield' => 'efpt.selectable', 'sortorder' => 'DESC'), $result);

		foreach (array('projectvisible' => '1', 'projecthidden' => '0', 'shared' => '0') as $key => $list) {
			$extrafields->attributes['projet']['label'][$key] = $key;
			$extrafields->attributes['projet']['list'][$key] = $list;
			$extrafields->attributes['projet']['perms'][$key] = '1';
			$extrafields->attributes['projet']['enabled'][$key] = '1';
		}
		$extrafields->attributes['projet_task']['label']['shared'] = 'shared';
		$extrafields->attributes['projet_task']['list']['shared'] = '1';
		$extrafields->attributes['projet_task']['perms']['shared'] = '1';
		$extrafields->attributes['projet_task']['enabled']['shared'] = '1';
		$prefixmap = array('efp.' => 'projet', 'efpt.' => 'projet_task');

		foreach (array('efp.projecthidden', 'efpt.hidden', 'efp.shared', 'options_shared', 'efp.projectvisible,efp.projecthidden', 'options_projecthidden', 'options_unknown') as $field) {
			$result = $extrafields->filterSortField($field, 'ASC', 'projet_task', 'efpt.', $prefixmap);
			$this->assertSame(array('sortfield' => '', 'sortorder' => ''), $result, $field);
		}
		foreach (array('efp.projectvisible', 'efpt.selectable', 'options_projectvisible', 'efp.projectvisible,efpt.selectable') as $field) {
			$result = $extrafields->filterSortField($field, 'ASC', 'projet_task', 'efpt.', $prefixmap);
			$this->assertSame(array('sortfield' => $field, 'sortorder' => 'ASC'), $result, $field);
		}
	}
}
