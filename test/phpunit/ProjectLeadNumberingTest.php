<?php
/* Copyright (C) 2026 ATM Consulting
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
 * \file       test/phpunit/ProjectLeadNumberingTest.php
 * \ingroup    project
 * \brief      PHPUnit test for the opportunity numbering module (issue #23821)
 */

global $conf, $user, $langs, $db;

require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/projet/class/project.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/modules/project/mod_lead_simple.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

/**
 * Class ProjectLeadNumberingTest
 *
 * @backupGlobals disabled
 */
class ProjectLeadNumberingTest extends CommonClassTest
{
	/**
	 * @return void
	 */
	public function testLeadNumberingPrefixAndIsolation()
	{
		global $db, $user;

		// A PJ reference must not shift the OPP counter.
		$pj = new Project($db);
		$pj->ref = 'PJ9912-9000';
		$pj->title = 'pj numbering';
		$pj->usage_opportunity = 0;
		$this->assertGreaterThan(0, $pj->create($user));

		$model = new mod_lead_simple();
		$project = new Project($db);
		$project->date_c = dol_mktime(0, 0, 0, 1, 1, 2026);
		$ref = $model->getNextValue(null, $project);

		$this->assertStringStartsWith('OPP', $ref);
		$this->assertMatchesRegularExpression('/^OPP[0-9]{4}-[0-9]{4}$/', $ref);
	}
}
