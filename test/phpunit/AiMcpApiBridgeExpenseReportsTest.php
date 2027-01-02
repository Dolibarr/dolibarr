<?php
/* Copyright (C) 2026	Jose Martinez			<jose.martinez@pichinov.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file test/phpunit/AiMcpApiBridgeExpenseReportsTest.php
 * \ingroup test
 * \brief Tests for the expense report write tools exposed by the AI MCP API bridge.
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/date.lib.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.form.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/class/mcptool.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/tools/api_bridge.class.php';
require_once dirname(__FILE__).'/../../htdocs/expensereport/class/expensereport.class.php';

if (empty($user->id)) {
	$user->fetch(1);
	$user->loadRights();
}

/**
 * Expense report tools: every refusal comes before the confirmation, every write goes through the REST class.
 */
class AiMcpApiBridgeExpenseReportsTest extends CommonClassTest
{
	/**
	 * @var string Country of the company before the test
	 */
	private $savcountry = '';

	/**
	 * @var string Advanced permissions before the test
	 */
	private $savadvancedperms = '';

	/**
	 * The VAT rates come from the country of the company, the team rule from the advanced permissions: both are fixed here.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $langs, $mysoc;

		parent::setUp();
		$this->savcountry = (string) $mysoc->country_code;
		$this->savadvancedperms = getDolGlobalString('MAIN_USE_ADVANCED_PERMS');
		$mysoc->country_code = 'FR';
		$conf->global->MAIN_USE_ADVANCED_PERMS = '';
		$langs->loadLangs(array('main', 'other'));
	}

	/**
	 * Restore what setUp() fixed.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $mysoc;

		$mysoc->country_code = $this->savcountry;
		$conf->global->MAIN_USE_ADVANCED_PERMS = $this->savadvancedperms;
		parent::tearDown();
	}

	/**
	 * Bridge acting for the user of the tests, with all the rights on expense reports.
	 *
	 * @return ToolApiBridge
	 */
	private function createBridge()
	{
		global $db, $user;

		$actor = new User($db);
		$this->assertGreaterThan(0, $actor->fetch($user->id));
		$this->assertGreaterThan(0, $actor->addrights(0, 'expensereport'));
		$actor->loadRights('', 1);

		return new ToolApiBridge($db, $actor);
	}

	/**
	 * Highest VAT rate of the dictionary for the country of the company.
	 *
	 * @return float
	 */
	private function highestVatRate()
	{
		global $db;

		$form = new Form($db);
		$form->load_cache_vatrates("'FR'");
		$rates = array(0);
		foreach ($form->cache_vatrates as $rate) {
			$rates[] = (float) $rate['txtva'];
		}

		return (float) max($rates);
	}

	/**
	 * Create an active user.
	 *
	 * @param  string $login   Login
	 * @param  int    $manager Rowid of the manager, 0 for none
	 * @return User
	 */
	private function createEmployee($login, $manager = 0)
	{
		global $db, $user;

		$employee = new User($db);
		$employee->login = $login.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$employee->lastname = $employee->login;
		$employee->status = 1;
		$employee->fk_user = $manager;
		$this->assertGreaterThan(0, $employee->create($user), (string) $employee->error);
		if ($manager > 0) {
			$this->assertGreaterThanOrEqual(0, $employee->update($user), (string) $employee->error);
		}
		$reloaded = new User($db);
		$this->assertGreaterThan(0, $reloaded->fetch($employee->id));
		$reloaded->loadRights();

		return $reloaded;
	}

	/**
	 * Create a draft expense report with the tool.
	 *
	 * @param  ToolApiBridge       $bridge Bridge
	 * @param  array<string,mixed> $args   Arguments added to the period
	 * @return ExpenseReport
	 */
	private function createReport($bridge, array $args = array())
	{
		global $db;

		$args += array('date_debut' => '2026-11-01', 'date_fin' => '2026-11-10');
		$this->assertSame('', $bridge->writePrecheck('api_expensereports_create', $args));
		$result = $bridge->execute('api_expensereports_create', $args);
		$this->assertArrayNotHasKey('error', $result, (string) json_encode($result));

		$report = new ExpenseReport($db);
		$this->assertGreaterThan(0, $report->fetch((int) $result['id']));

		return $report;
	}

	/**
	 * Add an expense with the tool.
	 *
	 * @param  ToolApiBridge       $bridge Bridge
	 * @param  int                 $id     Rowid of the report
	 * @param  array<string,mixed> $args   Arguments replacing the default ones
	 * @return ExpenseReport               The report, read again
	 */
	private function addExpense($bridge, $id, array $args = array())
	{
		global $db;

		$args += array('object' => 'expensereports', 'id' => $id, 'date' => '2026-11-05', 'type' => 'TF_LUNCH', 'value_unit' => 120, 'vatrate' => $this->highestVatRate(), 'comments' => 'Bistrot Lyon');
		$this->assertSame('', $bridge->writePrecheck('api_objects_line_create', $args));
		$result = $bridge->execute('api_objects_line_create', $args);
		$this->assertArrayNotHasKey('error', $result, (string) json_encode($result));

		$report = new ExpenseReport($db);
		$this->assertGreaterThan(0, $report->fetch($id));

		return $report;
	}

	/**
	 * The writes on a report and on its lines need the right to create expense reports.
	 *
	 * @return void
	 */
	public function testDraftWritesDeclareTheirRight()
	{
		$bridge = $this->createBridge();
		$property = new ReflectionProperty(ToolApiBridge::class, 'enrichments');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		$endpoints = $property->getValue($bridge);
		$methods = $endpoints['expensereports']['methods'];

		foreach (array('post', 'postLine', 'putLine', 'deleteLine') as $method) {
			$this->assertArrayHasKey($method, $methods);
			$this->assertSame(array('expensereport', 'creer'), $methods[$method]['write']['right'], $method);
			$this->assertSame('ExpenseReport', $methods[$method]['write']['object'], $method);
		}
	}

	/**
	 * A create that the REST class would refuse is refused before the confirmation.
	 *
	 * @return void
	 */
	public function testCreateRefusals()
	{
		global $langs;

		$bridge = $this->createBridge();
		$tool = 'api_expensereports_create';

		$this->assertSame($langs->transnoentitiesnoconv('AIWriteMissingField', 'date_fin'), $bridge->writePrecheck($tool, array('date_debut' => '2026-11-01')));
		$this->assertSame($langs->transnoentitiesnoconv('AIWriteExpenseReportPeriod'), $bridge->writePrecheck($tool, array('date_debut' => '2026-11-10', 'date_fin' => '2026-11-01')));
		$this->assertSame(
			$langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'user', 'nosuchlogin'),
			$bridge->writePrecheck($tool, array('date_debut' => '2026-11-01', 'date_fin' => '2026-11-10', 'fk_user_author' => 'nosuchlogin'))
		);
	}

	/**
	 * A report is for oneself or for a user of one's team, never for somebody else.
	 *
	 * @return void
	 */
	public function testCreateForAnotherEmployee()
	{
		global $user, $langs;

		$outsider = $this->createEmployee('aiout');
		$member = $this->createEmployee('aiteam', (int) $user->id);
		$bridge = $this->createBridge();
		$args = array('date_debut' => '2026-11-01', 'date_fin' => '2026-11-10');

		$this->assertSame(
			$langs->transnoentitiesnoconv('AIWriteExpenseReportNotYourTeam', $outsider->getFullName($langs)),
			$bridge->writePrecheck('api_expensereports_create', $args + array('fk_user_author' => $outsider->login))
		);

		$report = $this->createReport($bridge, array('fk_user_author' => $member->login));
		$this->assertSame((int) $member->id, (int) $report->fk_user_author);
		$this->assertSame((int) $user->id, (int) $report->fk_user_validator, 'The default approver is the manager');
	}

	/**
	 * The report is created as an empty draft for the acting user, named in the confirmation.
	 *
	 * @return void
	 */
	public function testCreateDraft()
	{
		global $user, $langs;

		$bridge = $this->createBridge();
		$preview = $bridge->writeConfirmationPreview('api_expensereports_create', array('date_debut' => '2026-11-01', 'date_fin' => '2026-11-10'));
		$this->assertStringContainsString(dol_escape_htmltag($user->getFullName($langs)), $preview);

		$report = $this->createReport($bridge);
		$this->assertSame((int) $user->id, (int) $report->fk_user_author);
		$this->assertSame(ExpenseReport::STATUS_DRAFT, (int) $report->status);
		$this->assertSame('2026-11-01', dol_print_date($report->date_debut, 'dayrfc'));
		$this->assertSame('2026-11-10', dol_print_date($report->date_fin, 'dayrfc'));
		$this->assertCount(0, $report->lines);
	}

	/**
	 * An expense needs its date, its kind and its amount, and a rate of the VAT dictionary.
	 *
	 * @return void
	 */
	public function testAddExpenseRefusals()
	{
		global $langs;

		$bridge = $this->createBridge();
		$report = $this->createReport($bridge);
		$tool = 'api_objects_line_create';
		$args = array('object' => 'expensereports', 'id' => $report->id, 'date' => '2026-11-05', 'type' => 'TF_LUNCH', 'value_unit' => 12);

		foreach (array('date', 'type', 'value_unit') as $needed) {
			$partial = $args;
			unset($partial[$needed]);
			$this->assertSame($langs->transnoentitiesnoconv('AIWriteMissingField', $needed), $bridge->writePrecheck($tool, $partial));
		}

		// The refusal of an unknown kind lists the active ones.
		$refusal = $bridge->writePrecheck($tool, array('type' => 'nosuchkind') + $args);
		$this->assertStringContainsString('nosuchkind', $refusal);
		$this->assertStringContainsString('TF_LUNCH', $refusal);

		// 55 is a misread 5.5: no such rate for the country, the refusal lists the known ones.
		$known = $this->highestVatRate();
		$this->assertGreaterThan(0, $known);
		$refusal = $bridge->writePrecheck($tool, array('vatrate' => 55) + $args);
		$this->assertStringContainsString('55', $refusal);
		$this->assertStringContainsString((string) $known, $refusal);
		foreach (array(0, $known, $known.'%', $known.' %') as $rate) {
			$this->assertSame('', $bridge->writePrecheck($tool, array('vatrate' => $rate) + $args), 'Rate '.$rate);
		}
	}

	/**
	 * An expense is entered including tax, under the words a model uses too.
	 *
	 * @return void
	 */
	public function testAddExpense()
	{
		$bridge = $this->createBridge();
		$report = $this->createReport($bridge);

		$report = $this->addExpense($bridge, (int) $report->id);
		$this->assertCount(1, $report->lines);
		$this->assertEquals(120, (float) $report->lines[0]->total_ttc);
		$this->assertEquals((float) price2num(120 / (1 + $this->highestVatRate() / 100), 'MT'), (float) $report->lines[0]->total_ht);
		$this->assertSame('Bistrot Lyon', $report->lines[0]->comments);

		$result = $bridge->execute('api_objects_line_create', array('object' => 'expensereports', 'id' => $report->id, 'date' => '2026-11-06', 'type' => 'TF_LUNCH', 'amount' => 18.5, 'quantity' => 2, 'description' => 'Client'));
		$this->assertArrayNotHasKey('error', $result, (string) json_encode($result));
		$this->assertGreaterThan(0, $report->fetch($report->id));
		$this->assertCount(2, $report->lines);
		$this->assertEquals(157, (float) $report->total_ttc);
	}

	/**
	 * A change keeps what the user did not touch; a line is found by its position or by its words.
	 *
	 * @return void
	 */
	public function testUpdateAndDeleteExpense()
	{
		global $db;

		$bridge = $this->createBridge();
		$report = $this->createReport($bridge);
		$id = (int) $report->id;
		$this->addExpense($bridge, $id);
		$this->addExpense($bridge, $id, array('type' => 'TF_TRIP', 'value_unit' => 40, 'vatrate' => 0, 'comments' => 'Taxi'));

		$args = array('object' => 'expensereports', 'id' => $id, 'line' => 1, 'value_unit' => 130);
		$this->assertSame('', $bridge->writePrecheck('api_objects_line_update', $args));
		$this->assertStringContainsString(dol_escape_htmltag(price(120).' → '.price(130)), $bridge->writeConfirmationPreview('api_objects_line_update', $args));
		$result = $bridge->execute('api_objects_line_update', $args);
		$this->assertArrayNotHasKey('error', $result, (string) json_encode($result));

		$report = new ExpenseReport($db);
		$this->assertGreaterThan(0, $report->fetch($id));
		$this->assertEquals(130, (float) $report->lines[0]->total_ttc);
		$this->assertEquals($this->highestVatRate(), (float) $report->lines[0]->vatrate);
		$this->assertSame('TF_LUNCH', $report->lines[0]->type_fees_code);
		$this->assertSame('Bistrot Lyon', $report->lines[0]->comments);
		$this->assertSame('2026-11-05', dol_print_date($report->lines[0]->dates, 'dayrfc'));

		$this->assertNotSame('', $bridge->writePrecheck('api_objects_line_update', array('object' => 'expensereports', 'id' => $id, 'line' => 1, 'subprice_ht' => 1)));

		$result = $bridge->execute('api_objects_line_delete', array('object' => 'expensereports', 'id' => $id, 'line' => 'taxi'));
		$this->assertArrayNotHasKey('error', $result, (string) json_encode($result));
		$this->assertGreaterThan(0, $report->fetch($id));
		$this->assertCount(1, $report->lines);
		$this->assertEquals(130, (float) $report->total_ttc);
	}

	/**
	 * The report of somebody else, or of another entity, is answered as an unknown one.
	 *
	 * @return void
	 */
	public function testReportOutOfReach()
	{
		global $db, $langs;

		$bridge = $this->createBridge();
		$report = $this->createReport($bridge);
		$args = array('object' => 'expensereports', 'id' => $report->id, 'date' => '2026-11-05', 'type' => 'TF_LUNCH', 'value_unit' => 12);
		$unknown = $langs->transnoentitiesnoconv('AIWriteRecordNotFound', 'expense report', (string) $report->id);
		$this->assertSame('', $bridge->writePrecheck('api_objects_line_create', $args));

		// With the right to create reports, but neither the employee, a manager nor the approver of this one.
		$other = $this->createEmployee('aiother');
		$this->assertGreaterThan(0, $other->addrights(0, 'expensereport', 'creer'));
		$other->loadRights('', 1);
		$this->assertNotEmpty($other->hasRight('expensereport', 'creer'));
		$otherbridge = new ToolApiBridge($db, $other);
		$this->assertSame($unknown, $otherbridge->writePrecheck('api_objects_line_create', $args));

		$this->assertNotFalse($db->query("UPDATE ".MAIN_DB_PREFIX."expensereport SET entity = 2 WHERE rowid = ".((int) $report->id)));
		$this->assertSame($unknown, $bridge->writePrecheck('api_objects_line_create', $args));
	}
}
