<?php
/* Copyright (C) 2026 Jam <jambalaya.pyoncafe@gmail.com>
 * Copyright (C) 2026		ATM Consulting		<support@atm-consulting.fr>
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
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
// No NOREQUIREDB here: testShowInputFieldOnListIgnoresTheObjectIdFilter reads the database (sellist and chkbxlst)
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/extrafields.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';

if (empty($user->id) && is_object($db)) {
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
class ExtraFieldsTest extends CommonClassTest
{
	/**
	 * Build an ExtraFields object with a "select" list depending on another "select" list.
	 * The child list has one value for the parent value 'a', one for the parent value 'b',
	 * and one value with no dependency at all.
	 *
	 * @return	ExtraFields		Object with the definitions loaded in memory (nothing is written in database)
	 */
	private function getExtraFieldsWithDependentList()
	{
		global $db;

		$extrafields = new ExtraFields($db);

		$elementtype = 'societe';
		foreach (array('parentlist', 'childlist') as $code) {
			$extrafields->attributes[$elementtype]['type'][$code] = 'select';
			$extrafields->attributes[$elementtype]['label'][$code] = $code;
			$extrafields->attributes[$elementtype]['size'][$code] = '';
			$extrafields->attributes[$elementtype]['default'][$code] = '';
			$extrafields->attributes[$elementtype]['computed'][$code] = '';
			$extrafields->attributes[$elementtype]['unique'][$code] = 0;
			$extrafields->attributes[$elementtype]['required'][$code] = 0;
			$extrafields->attributes[$elementtype]['perms'][$code] = '';
			$extrafields->attributes[$elementtype]['langfile'][$code] = '';
			$extrafields->attributes[$elementtype]['list'][$code] = '1';
			$extrafields->attributes[$elementtype]['totalizable'][$code] = 0;
			$extrafields->attributes[$elementtype]['help'][$code] = '';
			$extrafields->attributes[$elementtype]['alwayseditable'][$code] = 0;
		}

		$extrafields->attributes[$elementtype]['param']['parentlist'] = array('options' => array('a' => 'Value A', 'b' => 'Value B'));
		$extrafields->attributes[$elementtype]['param']['childlist'] = array('options' => array(
			'childofa' => 'Child of A|parentlist:a',
			'childofb' => 'Child of B|parentlist:b',
			'nodepend' => 'No dependency',
		));

		return $extrafields;
	}

	/**
	 * Build a thirdparty holding a value for the parent list
	 *
	 * @param	string		$parentvalue	Value saved for the parent list
	 * @param	string		$childvalue		Value saved for the dependent list
	 * @return	Societe						Object not saved in database
	 */
	private function getObjectWithParentValue($parentvalue, $childvalue = '')
	{
		global $db;

		$object = new Societe($db);
		$object->array_options['options_parentlist'] = $parentvalue;
		$object->array_options['options_childlist'] = $childvalue;

		return $object;
	}

	/**
	 * When the whole form is shown, all the values must be output, whatever the parent value is:
	 * the filtering is done by javascript, on the value chosen in the parent list of the same form.
	 *
	 * @return void
	 */
	public function testShowInputFieldKeepsAllValuesOfADependentListByDefault()
	{
		$extrafields = $this->getExtraFieldsWithDependentList();
		$object = $this->getObjectWithParentValue('a');

		$out = $extrafields->showInputField('childlist', '', '', '', '', '', $object, 'societe');

		print __METHOD__." out=".$out."\n";
		$this->assertStringContainsString('value="childofa"', $out);
		$this->assertStringContainsString('value="childofb"', $out);
		$this->assertStringContainsString('parent="parentlist:a"', $out);
	}

	/**
	 * When the field is edited alone, the parent list is not on the form, so the values must be
	 * filtered on the value already saved for the parent list.
	 *
	 * @return void
	 */
	public function testShowInputFieldFiltersADependentListOnTheSavedParentValue()
	{
		$extrafields = $this->getExtraFieldsWithDependentList();
		$object = $this->getObjectWithParentValue('a');

		$out = $extrafields->showInputField('childlist', '', '', '', '', '', $object, 'societe', 0, 1);

		print __METHOD__." out=".$out."\n";
		$this->assertStringContainsString('value="childofa"', $out);
		$this->assertStringNotContainsString('value="childofb"', $out);
		// A value that does not depend on the parent list is always kept
		$this->assertStringContainsString('value="nodepend"', $out);
	}

	/**
	 * If nothing is saved for the parent list, we can't filter, so all the values must be kept.
	 *
	 * @return void
	 */
	public function testShowInputFieldKeepsAllValuesWhenParentValueIsEmpty()
	{
		$extrafields = $this->getExtraFieldsWithDependentList();
		$object = $this->getObjectWithParentValue('');

		$out = $extrafields->showInputField('childlist', '', '', '', '', '', $object, 'societe', 0, 1);

		print __METHOD__." out=".$out."\n";
		$this->assertStringContainsString('value="childofa"', $out);
		$this->assertStringContainsString('value="childofb"', $out);
	}

	/**
	 * The value currently saved must always be output, even when it does not match the parent value,
	 * otherwise editing the field would silently clear it.
	 *
	 * @return void
	 */
	public function testShowInputFieldKeepsTheSelectedValueNotMatchingTheParentValue()
	{
		$extrafields = $this->getExtraFieldsWithDependentList();
		$object = $this->getObjectWithParentValue('a', 'childofb');

		$out = $extrafields->showInputField('childlist', 'childofb', '', '', '', '', $object, 'societe', 0, 1);

		print __METHOD__." out=".$out."\n";
		$this->assertStringContainsString('value="childofb"', $out);
		$this->assertStringContainsString('selected', $out);
		$this->assertStringContainsString('value="childofa"', $out);
	}

	/**
	 * Data provider for testShowInputFieldOnListIgnoresTheObjectIdFilter
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function listTypeWithObjectIdFilterProvider()
	{
		return array(
			'sellist' => array('sellist'),
			'chkbxlst' => array('chkbxlst'),
		);
	}

	/**
	 * A list view has no current object, so a '(column:=:$ID$)' filter must not reach the SQL.
	 *
	 * @param	string	$type	Extrafield type
	 * @return	void
	 *
	 * @dataProvider listTypeWithObjectIdFilterProvider
	 */
	public function testShowInputFieldOnListIgnoresTheObjectIdFilter($type)
	{
		global $db, $hookmanager;

		if (!is_object($hookmanager)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($db);
		}

		$extrafields = new ExtraFields($db);
		$elementtype = 'societe';
		$code = 'countryofobject';
		$extrafields->attributes[$elementtype]['type'][$code] = $type;
		$extrafields->attributes[$elementtype]['label'][$code] = $code;
		$extrafields->attributes[$elementtype]['size'][$code] = '';
		$extrafields->attributes[$elementtype]['default'][$code] = '';
		$extrafields->attributes[$elementtype]['computed'][$code] = '';
		$extrafields->attributes[$elementtype]['unique'][$code] = 0;
		$extrafields->attributes[$elementtype]['required'][$code] = 0;
		$extrafields->attributes[$elementtype]['perms'][$code] = '';
		$extrafields->attributes[$elementtype]['langfile'][$code] = '';
		$extrafields->attributes[$elementtype]['list'][$code] = '1';
		$extrafields->attributes[$elementtype]['totalizable'][$code] = 0;
		$extrafields->attributes[$elementtype]['help'][$code] = '';
		$extrafields->attributes[$elementtype]['alwayseditable'][$code] = 0;
		$extrafields->attributes[$elementtype]['param'][$code] = array('options' => array('c_country:label:rowid::(rowid:=:$ID$)' => null));

		$savedphpself = $_SERVER['PHP_SELF'] ?? null;
		$_SERVER['PHP_SELF'] = '/societe/list.php';
		try {
			$out = $extrafields->showInputField($code, '', '', '', 'search_', '', 0, $elementtype, 1);
		} finally {
			$_SERVER['PHP_SELF'] = $savedphpself;
		}

		print __METHOD__." type=".$type." out=".$out."\n";
		$this->assertStringNotContainsString('Error', $out);
		$this->assertSame(1, preg_match('/<option[^>]* value="1"/', $out), 'The filter on $ID$ did not exclude the current record option');		// Not assertMatchesRegularExpression(), only available since PHPUnit 9.1
	}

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
			'link zero string' => array('0', 'link', true),
			'link zero' => array(0, 'link', true),
			'link id' => array('5', 'link', false),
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
