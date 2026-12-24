<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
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
 *      \file       test/phpunit/ProjectTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/projet/class/project.class.php';
require_once dirname(__FILE__).'/../../htdocs/projet/class/task.class.php';

if (empty($user->id)) {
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
class ProjectTest extends CommonClassTest
{
	/**
	 * testProjectCreate
	 *
	 * @return	void
	 */
	public function testProjectCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Project($db);
		$localobject->initAsSpecimen();
		$result = $localobject->create($user);

		$this->assertLessThan($result, 0);
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testProjectFetch
	 *
	 * @param	int		$id		Id of object
	 * @return	void
	 *
	 * @depends	testProjectCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testProjectFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Project($db);
		$result = $localobject->fetch($id);

		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$id." result=".$result."\n";
		return $localobject;
	}

	/**
	 * testProjectValid
	 *
	 * @param	Project	$localobject	Project
	 * @return	Project
	 *
	 * @depends	testProjectFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testProjectValid($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $localobject->setValid($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		// Contacts loaded for several projects with one request must be the same than with liste_contact()
		$result = $localobject->add_contact($user->id, 'PROJECTLEADER', 'internal');
		print __METHOD__." id=".$localobject->id." add_contact result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		$result = $localobject->getContactsOfObjects(array($localobject->id, 0), 'internal');
		print __METHOD__." id=".$localobject->id." getContactsOfObjects result=".var_export($result, true)."\n";
		$this->assertIsArray($result);
		$this->assertEquals(array_column($localobject->liste_contact(-1, 'internal'), 'id'), array_column($result[$localobject->id], 'id'));
		$result = $localobject->getContactsOfObjects(array());
		$this->assertEquals(array(), $result);

		return $localobject;
	}

	/**
	 * testProjectOther
	 *
	 * @param	Project	$localobject	Project
	 * @return	int
	 *
	 * @depends testProjectValid
	 * The depends says test is run only if previous is ok
	 */
	public function testProjectOther($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $localobject->setClose($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $localobject->id;
	}


	/**
	 * testTaskCreate
	 *
	 * @param	int		$idproject		ID project
	 * @return	void
	 *
	 * @depends testProjectOther
	 * The depends says test is run only if previous is ok
	 */
	public function testTaskCreate($idproject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Task($db);
		$localobject->initAsSpecimen();
		$localobject->fk_project = $idproject;
		$localobject->billable = 1;
		$result = $localobject->create($user);

		$this->assertLessThan($result, 0);
		print __METHOD__." result=".$result."\n";
		return $result;
	}

	/**
	 * testTaskFetch
	 *
	 * @param	int		$id		Id of object
	 * @return	void
	 *
	 * @depends	testTaskCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testTaskFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Task($db);
		$result = $localobject->fetch($id);

		$this->assertLessThan($result, 0);
		print __METHOD__." id=".$id." result=".$result."\n";

		return $localobject;
	}

	/**
	 * testTaskOther
	 *
	 * @param	Task	$localobject	Task
	 * @return	int
	 *
	 * @depends testTaskFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testTaskOther($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$usertoprocess = $user;
		$onlyopenedproject = 0;

		$taskstatic = new Task($db);
		//$result = $localobject->setClose($user);
		$projectsrole = $taskstatic->getUserRolesForProjectsOrTasks($usertoprocess, null, $localobject->fk_project, 0, $onlyopenedproject);
		$tasksrole = $taskstatic->getUserRolesForProjectsOrTasks(null, $usertoprocess, $localobject->fk_project, 0, $onlyopenedproject);

		print __METHOD__." id=".$localobject->id."\n";
		$this->assertEquals(count($projectsrole), 0);
		$this->assertEquals(count($tasksrole), 0);

		return $localobject->fk_project;
	}

	/**
	 * testTaskAddTimeSpentStatus: adding time spent sets a draft, validated or ongoing task to ongoing
	 * (or closed when progress is 100%), and never changes the status of a closed or canceled task.
	 *
	 * @return	void
	 */
	public function testTaskAddTimeSpentStatus()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$project = new Project($db);
		$project->initAsSpecimen();
		$project->ref = 'PJTIMESPENT'.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$projectid = $project->create($user);
		$this->assertGreaterThan(0, $projectid, 'Project create: '.$project->error);

		$task = new Task($db);
		$task->initAsSpecimen();
		$task->ref = 'TKTIMESPENT'.mt_rand(100, 999);
		$task->fk_project = $projectid;
		$taskid = $task->create($user);
		$this->assertGreaterThan(0, $taskid, 'Task create: '.$task->error);

		// array(status before, progress submitted or null to keep the stored one, expected status after)
		$cases = array(
			'draft becomes ongoing' => array(Task::STATUS_DRAFT, 0, Task::STATUS_ONGOING),
			'validated becomes ongoing' => array(Task::STATUS_VALIDATED, 0, Task::STATUS_ONGOING),
			'ongoing stays ongoing with progress 0' => array(Task::STATUS_ONGOING, 0, Task::STATUS_ONGOING),
			'ongoing stays ongoing without progress' => array(Task::STATUS_ONGOING, null, Task::STATUS_ONGOING),
			'ongoing becomes closed with progress 100' => array(Task::STATUS_ONGOING, 100, Task::STATUS_CLOSED),
			'closed stays closed' => array(Task::STATUS_CLOSED, 50, Task::STATUS_CLOSED),
			'canceled stays canceled' => array(Task::STATUS_CANCELED, 0, Task::STATUS_CANCELED),
		);
		foreach ($cases as $label => $case) {
			list($statusbefore, $progress, $statusexpected) = $case;

			$resql = $db->query("UPDATE ".MAIN_DB_PREFIX."projet_task SET fk_statut = ".((int) $statusbefore).", progress = 0 WHERE rowid = ".((int) $taskid));
			$this->assertNotFalse($resql, $label.': '.$db->lasterror());

			$task = new Task($db);
			$task->fetch($taskid);
			if ($progress !== null) {
				$task->progress = $progress;
			}
			$task->timespent_date = dol_now();
			$task->timespent_withhour = 0;
			$task->timespent_duration = 3600;
			$task->timespent_fk_user = $user->id;
			$result = $task->addTimeSpent($user);
			$this->assertGreaterThan(0, $result, $label.': '.$task->error);
			$this->assertEquals($statusexpected, $task->status, $label.' (object)');

			$task = new Task($db);
			$task->fetch($taskid);
			$this->assertEquals($statusexpected, $task->status, $label.' (database)');
		}
	}

	/**
	 * testProjectGenerateInvoiceFromTimeSpent: time spent lines are invoiced in one transaction, flagged as invoiced,
	 * and lines that are already invoiced, not billable or of another project are refused.
	 *
	 * @return	void
	 */
	public function testProjectGenerateInvoiceFromTimeSpent()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';

		$project = new Project($db);
		$project->initAsSpecimen();
		$project->ref = 'PJINVTIME'.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$project->socid = 1;
		$projectid = $project->create($user);
		$this->assertGreaterThan(0, $projectid, 'Project create: '.$project->error);
		$project->fetch($projectid);

		$otherproject = new Project($db);
		$otherproject->initAsSpecimen();
		$otherproject->ref = 'PJINVTIMEB'.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$otherproject->socid = 1;
		$otherprojectid = $otherproject->create($user);
		$this->assertGreaterThan(0, $otherprojectid, 'Project create: '.$otherproject->error);

		// Add time spent lines: 2 on a billable task, 1 on a not billable task, 1 on a task of another project
		$timespentids = array();
		foreach (array(array($projectid, 1), array($projectid, 1), array($projectid, 0), array($otherprojectid, 1)) as $key => $data) {
			$task = new Task($db);
			$task->initAsSpecimen();
			$task->ref = 'TKINVTIME'.$key.mt_rand(100, 999);
			$task->fk_project = $data[0];
			$task->billable = $data[1];
			$taskid = $task->create($user);
			$this->assertGreaterThan(0, $taskid, 'Task create: '.$task->error);

			$task->timespent_date = dol_now();
			$task->timespent_withhour = 0;
			$task->timespent_duration = 5400;
			$task->timespent_fk_user = $user->id;
			$result = $task->addTimeSpent($user);
			$this->assertGreaterThan(0, $result, 'Add time spent: '.$task->error);
			$timespentids[$key] = $result;
		}

		// Lines that can not be invoiced are refused and nothing is created
		$this->assertEquals(-3, $project->generateInvoiceFromTimeSpent($user, array($timespentids[0], $timespentids[2])), 'Not billable task');
		$this->assertEquals(-3, $project->generateInvoiceFromTimeSpent($user, array($timespentids[0], $timespentids[3])), 'Task of another project');
		$this->assertEquals(-1, $project->generateInvoiceFromTimeSpent($user, array($timespentids[0]), 'badmode'), 'Bad mode');

		// 1 line per user: the 2 time spent lines of the same user give 1 invoice line of 3 hours
		$invoiceid = $project->generateInvoiceFromTimeSpent($user, array($timespentids[0], $timespentids[1]), 'onelineperuser');
		$this->assertGreaterThan(0, $invoiceid, 'Generate invoice: '.$project->errorsToString());

		$invoice = new Facture($db);
		$invoice->fetch($invoiceid);
		$this->assertEquals($projectid, $invoice->fk_project);
		$this->assertEquals(Facture::STATUS_DRAFT, $invoice->status);
		$this->assertCount(1, $invoice->lines);
		$this->assertEquals(3, $invoice->lines[0]->qty);

		$resql = $db->query("SELECT invoice_id, invoice_line_id FROM ".MAIN_DB_PREFIX."element_time WHERE rowid IN (".((int) $timespentids[0]).", ".((int) $timespentids[1]).")");
		while ($obj = $db->fetch_object($resql)) {
			$this->assertEquals($invoiceid, $obj->invoice_id);
			$this->assertEquals($invoice->lines[0]->id, $obj->invoice_line_id);
		}

		// A line already invoiced can not be invoiced again
		$this->assertEquals(-3, $project->generateInvoiceFromTimeSpent($user, array($timespentids[0])), 'Already invoiced');
	}

	/**
	 * testProjectOdtTemplateWithoutOptionalBlocks: the ODT generator accepts a template without the blocks tasks, projectfiles and projectcontacts
	 *
	 * @return	void
	 */
	public function testProjectOdtTemplateWithoutOptionalBlocks()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/core/modules/project/doc/doc_generic_project_odt.modules.php';

		$project = new Project($db);
		$project->initAsSpecimen();
		$project->ref = 'ODFTEST31043';
		$this->assertGreaterThan(0, $project->create($user));
		// A contact is needed to run the block of the contacts
		$this->assertGreaterThan(0, $project->add_contact($user->id, 'PROJECTLEADER', 'internal'));

		// The test checks the generation of the ODT, not its conversion into PDF that needs LibreOffice (option MAIN_ODT_AS_PDF)
		$savodtaspdf = getDolGlobalString('MAIN_ODT_AS_PDF');
		$conf->global->MAIN_ODT_AS_PDF = '';

		$objdoc = new doc_generic_project_odt($db);
		try {
			// An ODT with none of the blocks of a project template, then the template of the project that has all of them
			$result = $objdoc->write_file($project, $langs, DOL_DOCUMENT_ROOT.'/install/doctemplates/invoices/template_invoice.odt');
			$this->assertEquals(1, $result);
			$result = $objdoc->write_file($project, $langs, DOL_DOCUMENT_ROOT.'/install/doctemplates/projects/template_project.odt');
			$this->assertEquals(1, $result);
		} finally {
			dol_delete_dir_recursive($conf->project->dir_output.'/'.$project->ref);
			$conf->global->MAIN_ODT_AS_PDF = $savodtaspdf;
		}

		print __METHOD__." result=".$result."\n";
	}


	/**
	 * testProjectDelete
	 *
	 * @param	int		$id		Id of project
	 * @return	void
	 *
	 * @depends	testTaskOther
	 * The depends says test is run only if previous is ok
	 */
	public function testProjectDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Project($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $result;
	}

	/**
	 * The 'openedopp' and 'notopenedopp' statistics filters must be an exhaustive partition:
	 * a LOST opportunity has to be reported by exactly one of them, and plain projects stay
	 * on the 'notopenedopp' side.
	 *
	 * @return void
	 */
	public function testProjectStatsOpportunityPartition()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$idlost = (int) dol_getIdFromCode($db, 'LOST', 'c_lead_status', 'code', 'rowid');
		$idprosp = (int) dol_getIdFromCode($db, 'PROSP', 'c_lead_status', 'code', 'rowid');
		$this->assertGreaterThan(0, $idlost, 'Dictionary c_lead_status must provide the LOST status');
		$this->assertGreaterThan(0, $idprosp, 'Dictionary c_lead_status must provide the PROSP status');

		$idlostopp = $this->createProjectForOpportunityStats($db, $user, 1, $idlost);
		$idopenopp = $this->createProjectForOpportunityStats($db, $user, 1, $idprosp);
		$idproject = $this->createProjectForOpportunityStats($db, $user, 0, 0);

		// A lost opportunity is not open any more, but it must not disappear from the statistics
		$this->assertSame(0, $this->countProjectInStats($db, 'openedopp', $idlostopp));
		$this->assertSame(1, $this->countProjectInStats($db, 'notopenedopp', $idlostopp));

		// Unchanged behaviour for an open opportunity and for a plain project
		$this->assertSame(1, $this->countProjectInStats($db, 'openedopp', $idopenopp));
		$this->assertSame(0, $this->countProjectInStats($db, 'notopenedopp', $idopenopp));
		$this->assertSame(0, $this->countProjectInStats($db, 'openedopp', $idproject));
		$this->assertSame(1, $this->countProjectInStats($db, 'notopenedopp', $idproject));
	}

	/**
	 * Create a project row dedicated to the opportunity statistics test
	 *
	 * @param	DoliDB	$db					Database handler
	 * @param	User	$user				User doing the creation
	 * @param	int		$usageopportunity	1 if the project is used to follow an opportunity
	 * @param	int		$oppstatus			Opportunity status rowid (c_lead_status), 0 for none
	 * @return	int							Id of the created project
	 */
	private function createProjectForOpportunityStats($db, $user, $usageopportunity, $oppstatus)
	{
		$project = new Project($db);
		$project->initAsSpecimen();
		$project->ref = 'PJSTAT'.$usageopportunity.$oppstatus.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		$project->usage_opportunity = $usageopportunity;
		$project->opp_status = $oppstatus;
		// ProjectStats::buildWhere() restricts on getProjectsAuthorizedForUser() as soon as the user
		// lacks projet->all->lire: a public project with no thirdparty is in scope for any user.
		$project->public = 1;
		$project->socid = 0;
		$result = $project->create($user);

		$this->assertGreaterThan(0, $result, 'Failed to create the project of the statistics test');

		return (int) $result;
	}

	/**
	 * Count how many times a given project is reported by one opportunity statistics filter
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	string	$oppfilter	Value of ProjectStats::opp_status, 'openedopp' or 'notopenedopp'
	 * @param	int		$id			Id of the project to look for
	 * @return	int					Number of matching rows, 0 or 1
	 */
	private function countProjectInStats($db, $oppfilter, $id)
	{
		require_once dirname(__FILE__).'/../../htdocs/projet/class/projectstats.class.php';

		$stats = new ProjectStats($db);
		$stats->opp_status = $oppfilter;
		$sqlwhere = $stats->buildWhere();

		$sql = "SELECT COUNT(t.rowid) as nb";
		$sql .= " FROM ".$db->prefix()."projet as t";
		$sql .= $sqlwhere;
		$sql .= " AND t.rowid = ".((int) $id);

		$resql = $db->query($sql);
		$this->assertNotFalse($resql, 'Statistics filter produced an invalid SQL request');
		$obj = $db->fetch_object($resql);
		$nb = (int) $obj->nb;
		$db->free($resql);

		return $nb;
	}
}
