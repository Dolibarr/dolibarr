<?php
/* Copyright (C) 2026 ATM Consulting <support@atm-consulting.fr>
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
 * \file    test/phpunit/ModuleBuilderRightsTest.php
 * \ingroup modulebuilder
 * \brief   Tests of the permissions an object is generated with by ModuleBuilder.
 */

global $conf,$user,$langs,$db,$mysoc;
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/modulebuilder.lib.php';

/**
 * @backupGlobals disabled
 */
class ModuleBuilderRightsTest extends CommonClassTest
{
	const PAGES = array('myobject_card.php', 'myobject_list.php', 'myobject_contact.php', 'myobject_document.php', 'myobject_note.php', 'myobject_agenda.php', 'stats/myobject_index.php', 'ajax/myobject.php');

	/**
	 * @param	string						$template	Template file, relative to the template dir
	 * @param	array<string,string>|null	$rights		Permissions of the object
	 * @param	int							$expected	Expected return of applyModuleBuilderRightsToPage()
	 * @return	string							Generated page
	 */
	private function generate(string $template, ?array $rights, int $expected = 1): string
	{
		$file = tempnam(sys_get_temp_dir(), 'mbrights');
		copy(DOL_DOCUMENT_ROOT.'/modulebuilder/template/'.$template, $file);
		$this->assertSame($expected, applyModuleBuilderRightsToPage($file, $rights), $template);
		$content = file_get_contents($file);
		unlink($file);
		return $content;
	}

	/**
	 * @return array<string,array{0:array<string,string>}>
	 */
	public function rightsProvider(): array
	{
		return array(
			'none' => array(getModuleBuilderRights('none')),
			'auto' => array(getModuleBuilderRights('auto')),
			'custom' => array(getModuleBuilderRights('custom', 'shared', array('read' => 'read', 'write' => 'write', 'delete' => 'write'))),
		);
	}

	/**
	 * A generated page never checks a permission that is not declared.
	 *
	 * @dataProvider rightsProvider
	 * @param	array<string,string>	$rights	Permissions of the object
	 * @return	void
	 */
	public function testPagesOnlyCheckDeclaredRights(array $rights): void
	{
		foreach (self::PAGES as $template) {
			if (empty($rights) && $template == 'ajax/myobject.php') {
				$this->generate($template, $rights, -1);
				continue;
			}
			$content = $this->generate($template, $rights);
			$this->assertStringNotContainsString('MODULEBUILDER RIGHTS', $content, $template);
			$this->assertStringNotContainsString('MYMODULE_ENABLE_PERMISSION_CHECK', $content, $template);
			$declared = array();
			if (!empty($rights)) {
				foreach (array('read', 'write', 'delete') as $operation) {
					$declared[] = '->hasRight('.getModuleBuilderRightsArgs($rights, $operation).')';
				}
			}
			preg_match_all("/->hasRight\('mymodule',[^)]*\)/", $content, $calls);
			$this->assertEmpty(array_diff($calls[0], $declared), $template);
			$lintfile = tempnam(sys_get_temp_dir(), 'mbrights');
			file_put_contents($lintfile, $content);
			exec('php -l '.escapeshellarg($lintfile), $output, $status);
			unlink($lintfile);
			$this->assertSame(0, $status, $template);
		}
	}

	/**
	 * @return void
	 */
	public function testCardPermissionsByMode(): void
	{
		$none = $this->generate('myobject_card.php', getModuleBuilderRights('none'));
		$this->assertStringContainsString("\$permissiontodelete = 1;\n", $none);
		$this->assertStringNotContainsString('->hasRight(\'mymodule\'', $none);

		$auto = $this->generate('myobject_card.php', getModuleBuilderRights('auto'));
		$this->assertStringContainsString("\$permissiontodelete = \$user->hasRight('mymodule', 'myobject', 'delete') ||", $auto);

		$custom = $this->generate('myobject_card.php', getModuleBuilderRights('custom', 'shared', array('read' => 'read', 'write' => 'write', 'delete' => 'write')));
		$this->assertStringContainsString("\$permissiontodelete = \$user->hasRight('mymodule', 'shared', 'write') ||", $custom);
		$this->assertStringNotContainsString("'delete')", $custom);
	}

	/**
	 * An object generated before the permissions were stored keeps the template code.
	 *
	 * @return void
	 */
	public function testNoStoredRightsKeepsTemplateCode(): void
	{
		$content = $this->generate('myobject_list.php', null);
		$this->assertStringNotContainsString('MODULEBUILDER RIGHTS', $content);
		$this->assertStringContainsString('if ($enablepermissioncheck) {', $content);
	}

	/**
	 * @return void
	 */
	public function testRightsStoredInClass(): void
	{
		$file = tempnam(sys_get_temp_dir(), 'mbrights');
		file_put_contents($file, "<?php\nclass MyObject\n{\n}\n");
		$this->assertNull(getModuleBuilderRightsFromClassFile($file));

		foreach ($this->rightsProvider() as $case) {
			file_put_contents($file, "<?php\nclass MyObject\n{\n\t// MODULEBUILDER RIGHTS ".json_encode($case[0])."\n}\n");
			$this->assertSame($case[0], getModuleBuilderRightsFromClassFile($file));
		}
		unlink($file);
	}

	/**
	 * @return void
	 */
	public function testBadRightsAreRefused(): void
	{
		foreach (array(array('other', '', array()), array('custom', 'Bad-Key', array('read' => 'read', 'write' => 'write', 'delete' => 'delete')), array('custom', '', array('read' => 'export', 'write' => 'write', 'delete' => 'delete'))) as $case) {
			try {
				getModuleBuilderRights($case[0], $case[1], $case[2]);
				$this->fail('Accepted '.json_encode($case));
			} catch (InvalidArgumentException $e) {
				$this->assertNotEmpty($e->getMessage());
			}
		}
	}
}
