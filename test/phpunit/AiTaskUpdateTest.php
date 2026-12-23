<?php
/* Copyright (C) 2026 Braito <braito4@hotmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file test/phpunit/AiTaskUpdateTest.php
 * \ingroup test
 * \brief Bounded task planning writes through the AI bridge, without persistence.
 */

global $conf,$user,$langs,$db,$mysoc;
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/ai/class/mcptool.class.php';
require_once DOL_DOCUMENT_ROOT.'/ai/tools/api_bridge.class.php';

/** Test the task update tool with an in-memory project and a recording endpoint. */
class AiTaskUpdateTest extends CommonClassTest
{
	private const TOOL = 'api_project_tasks_update';

	/** @var AiTaskUpdateBridgeFixture Bridge fixture */
	private $bridge;
	/** @var AiTaskUpdateUserFixture Acting user */
	private $actingUser;
	/** @var string Original timezone */
	private $previousTimezone;
	/** @var string|null Original user time zone */
	private $previousUserTimezone;

	/** @return void */
	protected function setUp(): void
	{
		parent::setUp();

		global $langs, $conf, $mysoc;
		$mysoc = null;
		$this->previousTimezone = date_default_timezone_get();
		date_default_timezone_set('UTC');
		$this->previousUserTimezone = $_SESSION['dol_tz_string'] ?? null;
		$_SESSION['dol_tz_string'] = 'UTC';
		$langs = new AiTaskUpdateLanguageFixture();
		$conf = (object) ['entity' => 1, 'modules' => [], 'global' => new stdClass(), 'cache' => [], 'modules_parts' => ['hooks' => []]];
		$this->actingUser = new AiTaskUpdateUserFixture();
		$this->bridge = new AiTaskUpdateBridgeFixture(null, $this->actingUser);
		AiTaskUpdateEndpointFixture::$received = [];
		AiTaskUpdateEndpointFixture::$customResult = false;
		AiTaskUpdateEndpointFixture::$result = null;
	}

	/** @return void */
	protected function tearDown(): void
	{
		global $langs, $conf, $mysoc;
		$langs = $this->savlangs;
		$conf = $this->savconf;
		$mysoc = $this->savmysoc;
		date_default_timezone_set($this->previousTimezone);
		if ($this->previousUserTimezone === null) {
			unset($_SESSION['dol_tz_string']);
		} else {
			$_SESSION['dol_tz_string'] = $this->previousUserTimezone;
		}
		parent::tearDown();
	}

	/**
	 * @param array<string,mixed> $args Arguments to refuse at both entry points
	 * @return void
	 */
	private function assertRefused(array $args)
	{
		$this->assertNotSame('', $this->bridge->writePrecheck(self::TOOL, $args), (string) json_encode($args));
		$this->assertArrayHasKey('error', $this->bridge->execute(self::TOOL, $args));
		$this->assertSame([], AiTaskUpdateEndpointFixture::$received);
	}

	/**
	 * @param array<string,mixed> $args Arguments supplied by the caller
	 * @param array<string,mixed> $expected Exact REST body
	 * @return void
	 */
	private function assertDispatched(array $args, array $expected)
	{
		$this->assertSame('', $this->bridge->writePrecheck(self::TOOL, $args));
		$this->assertSame(['success' => true, 'id' => 42, 'ref' => 'TK-42'], $this->bridge->execute(self::TOOL, $args));
		$this->assertSame(['id' => 42, 'body' => $expected], AiTaskUpdateEndpointFixture::$received);
		AiTaskUpdateEndpointFixture::$received = [];
	}

	/** @return void */
	public function testOnlySuppliedFieldsReachTheEndpoint()
	{
		$changes = ['label' => '  Revised task  ', 'description' => ' ', 'date_end' => null];
		$expected = ['label' => 'Revised task', 'description' => '', 'date_end' => null];
		$this->assertDispatched(['id' => 42] + $changes, $expected);
		$this->assertDispatched(['id' => '42', 'request_data' => $changes], $expected);
		$this->assertDispatched(['ref' => 'TK-42', 'request_data' => json_encode($changes)], $expected);
		$this->assertDispatched(['id' => 'TK-42', 'requestState' => 'confirmed', 'progress' => '0'], ['progress' => 0]);
		$this->assertDispatched(['id' => 42, 'request_data' => ['progress' => '50'], 'planned_workload' => 2], ['progress' => 50, 'planned_workload' => 7200]);
		$this->assertDispatched(['id' => 42, 'label' => str_repeat('x', 255)], ['label' => str_repeat('x', 255)]);
	}

	/** @return void */
	public function testInvalidFieldsAndConflictingBodiesAreRejected()
	{
		foreach ([
			[], ['label' => ''], ['label' => '   '], ['label' => null], ['label' => false], ['label' => str_repeat('x', 256)],
			['label' => '<b></b>'], ['label' => '../'], ['label' => '"'], ['description' => null], ['description' => '<script>alert(1)</script>'],
			['date_start' => 0], ['date_end' => -1], ['date_start' => '1735689600'], ['date_end' => 1.5], ['date_end' => false],
			['date_start' => '2025-02-29'], ['date_end' => 'now'], ['date_end' => 1735862400000],
			['progress' => 101], ['progress' => -1], ['progress' => '1.5'], ['progress' => true], ['progress' => null],
			['planned_workload' => -1], ['planned_workload' => '2 hours'], ['planned_workload' => true], ['planned_workload' => 2147483648],
			['planned_workload' => '1e500'], ['planned_workload' => []], ['progress' => '101'], ['progress' => 1.5],
			['request_data' => ['label' => 'Body'], 'label' => 'Flat'], ['request_data' => ['id' => 42, 'label' => 'New']]
		] as $changes) {
			$this->assertRefused(['id' => 42] + $changes);
		}
		foreach (['{}', '[]', '{invalid', 'null', [], null, false, 0, '[{"label":"New"}]'] as $body) {
			$this->assertRefused(['id' => 42, 'request_data' => $body]);
		}
	}

	/** @return void */
	public function testUnadvertisedFieldsRejectTheWholeWrite()
	{
		foreach (['note_private', 'note_public', 'status', 'statut', 'fk_statut', 'fk_task_parent', 'fk_project', 'fk_projet', 'duration_effective', 'array_options', 'lines', 'fk_soc', 'socid', 'public', '_project'] as $field) {
			$changes = [$field => 'changed', 'progress' => 50];
			foreach ([['id' => 42] + $changes, ['id' => 42, 'request_data' => $changes], ['id' => 42, 'request_data' => json_encode($changes)]] as $args) {
				$this->assertRefused($args);
				$this->assertStringNotContainsString('Old note', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
			}
		}
		$this->assertSame([], $this->bridge->fetchedClasses);
	}

	/** @return void */
	public function testExactlyOneExistingTaskIdentifierIsRequired()
	{
		foreach ([[], ['id' => 0], ['id' => '0'], ['id' => 42.5], ['id' => true], ['ref' => ''], ['ref' => '   '], ['id' => 42, 'ref' => 'TK-42'], ['id' => 99], ['ref' => 'UNKNOWN'], ['ref' => 'tk-42']] as $identifier) {
			$this->assertRefused($identifier + ['label' => 'New']);
		}
	}

	/** @return void */
	public function testDatesAreCheckedAgainstTheUnchangedTaskDate()
	{
		foreach ([['date_start' => 1735862400], ['date_end' => 1703980800], ['date_start' => 1735862400, 'date_end' => 1735776000]] as $changes) {
			$this->assertRefused(['id' => 42] + $changes);
		}
		foreach ([['date_start' => 1735776000, 'date_end' => 1735776000], ['date_start' => null, 'date_end' => null], ['date_start' => 1735862400, 'date_end' => null]] as $changes) {
			$this->assertDispatched(['id' => 42] + $changes, $changes);
		}
	}

	/** @return void */
	public function testReadWriteAndVisibilityAreRecheckedAfterPreview()
	{
		$args = ['id' => 42, 'progress' => 100];
		foreach (['lire', 'creer'] as $right) {
			$this->assertStringContainsString('TK-42', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
			$this->actingUser->denied = $right;
			$this->assertRefused($args);
			$this->assertStringNotContainsString('Example task', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
			$this->actingUser->denied = '';
		}
		foreach (['allowAccess', 'allowProjectAccess', 'allowProjectWrite', 'projectExists'] as $flag) {
			$this->assertStringContainsString('TK-42', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
			$this->bridge->$flag = false;
			$this->assertRefused($args);
			$this->assertStringNotContainsString('Example project', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
			$this->bridge->$flag = true;
		}
	}

	/** @return void */
	public function testClosedProjectsAndAutomaticClosureAreRejected()
	{
		global $conf;
		$args = ['id' => 42, 'label' => 'New'];
		foreach ([0, 1, '0', '1'] as $status) {
			$this->bridge->projectStatus = $status;
			$this->assertSame('', $this->bridge->writePrecheck(self::TOOL, $args));
		}
		$this->assertStringContainsString('TK-42', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
		foreach ([2, -1, 99, null, 'oops', false, '00'] as $status) {
			$this->bridge->projectStatus = $status;
			$this->assertRefused($args);
		}
		$this->bridge->projectStatus = 1;
		$this->assertStringContainsString('TK-42', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
		foreach ([1, '1', 'yes'] as $enabled) {
			$conf->global->PROJECT_CLASSIFY_CLOSED_WHEN_ALL_TASKS_DONE = $enabled;
			$this->assertRefused($args);
			$this->assertRefused(['id' => 42, 'progress' => 100]);
		}
	}

	/** @return void */
	public function testNativeProjectWriteAuthorizationUsesTheActingUserAndWriteMode()
	{
		$actingUser = new AiTaskUpdateUserFixture();
		$bridge = new AiTaskUpdateNativeWriteFixture(null, $actingUser);
		$project = new AiTaskUpdateProjectPermissionFixture();
		foreach ([0, -1, 1, 2] as $permissionResult) {
			$project->result = $permissionResult;
			$this->assertSame($permissionResult > 0, $bridge->checkProjectWrite($project));
			$this->assertSame([$actingUser, 'write'], $project->received);
		}
	}

	/** @return void */
	public function testPreviewIdentifiesTaskAndProjectAndUsesTheNormalizedValues()
	{
		$args = ['ref' => 'TK-42', 'label' => '  Revised task  ', 'description' => '  Updated description  ', 'date_end' => 1735862400];
		$preview = $this->bridge->writeConfirmationPreview(self::TOOL, $args);
		foreach (['TK-42', 'Example task', 'PJ-7', 'Example project', 'Revised task', '"Old description" → "Updated description"', '2025-01-02', '2025-01-03', '00:00:00'] as $expected) {
			$this->assertStringContainsString(dol_escape_htmltag($expected), $preview);
		}
		$this->assertSame(['Task', 'Project'], $this->bridge->fetchedClasses);
		$this->assertSame([], AiTaskUpdateEndpointFixture::$received);
		$this->assertDispatched($args, ['label' => 'Revised task', 'description' => 'Updated description', 'date_end' => 1735862400]);
	}

	/** @return void */
	public function testTaskDatesShownAndInterpretedInUserTime()
	{
		$_SESSION['dol_tz_string'] = 'Europe/Madrid';
		$preview = $this->bridge->writeConfirmationPreview(self::TOOL, ['id' => 42, 'date_end' => 1735866000]);
		$this->assertStringContainsString(dol_escape_htmltag('2025-01-02 01:00:00 → 2025-01-03 02:00:00'), $preview);
		$args = ['id' => 42, 'date_end' => '2025-01-03'];
		$this->assertStringContainsString('2025-01-03 00:00:00', $this->bridge->writeConfirmationPreview(self::TOOL, $args));
		$this->assertDispatched($args, ['date_end' => 1735858800]);
		$this->assertDispatched(['id' => 42, 'date_end' => '2025-07-01'], ['date_end' => 1751320800]);
	}

	/** @return void */
	public function testWorkloadIsShownInHoursAndSentInSeconds()
	{
		foreach ([[null, null], [0, 0], [1.5, 5400], ['2', 7200], ['0.25', 900]] as $case) {
			list($hours, $seconds) = $case;
			$args = ['ref' => 'TK-42', 'request_data' => ['planned_workload' => $hours]];
			$preview = $this->bridge->writeConfirmationPreview(self::TOOL, $args);
			$this->assertStringContainsString(dol_escape_htmltag('AIPlannedWorkloadHours: 1 → '.($hours === null ? 'null' : $hours)), $preview);
			$this->assertDispatched($args, ['planned_workload' => $seconds]);
		}
	}

	/** @return void */
	public function testUnsuccessfulOrMismatchedResultsNeverReportSuccess()
	{
		AiTaskUpdateEndpointFixture::$customResult = true;
		foreach ([false, null, 0, -1, '', [], ['id' => 99, 'ref' => 'TK-42'], ['id' => 42], ['id' => 42, 'ref' => '']] as $result) {
			AiTaskUpdateEndpointFixture::$result = $result;
			$this->assertArrayHasKey('error', $this->bridge->execute(self::TOOL, ['id' => 42, 'label' => 'New']));
		}
	}

	/** @return void */
	public function testOnlySixPlanningFieldsAreAdvertisedAndBothRightsAreRequired()
	{
		$metadata = new ReflectionProperty(ToolApiBridge::class, 'enrichments');
		$build = new ReflectionMethod(ToolApiBridge::class, 'buildToolDefinition');
		if (PHP_VERSION_ID < 80100) {
			$metadata->setAccessible(true);
			$build->setAccessible(true);
		}
		$enrichments = $metadata->getValue($this->bridge);
		$methods = $enrichments['project_tasks']['methods'];
		$endpoint = ['class' => AiTaskUpdateEndpointFixture::class, 'label' => 'project tasks'];
		$definition = $build->invoke($this->bridge, $endpoint, 'project_tasks', 'put', self::TOOL, $methods['put']);
		$schema = $definition['inputSchema'];
		$fields = ['label', 'description', 'date_start', 'date_end', 'planned_workload', 'progress'];
		$this->assertFalse($schema['additionalProperties']);
		$this->assertSame([['required' => ['id']], ['required' => ['ref']]], $schema['oneOf']);
		$this->assertEqualsCanonicalizing(array_merge($fields, ['id', 'ref', 'request_data', 'requestState']), array_keys($schema['properties']));
		$body = $schema['properties']['request_data']['oneOf'][0];
		$this->assertFalse($body['additionalProperties']);
		$this->assertEqualsCanonicalizing($fields, array_keys($body['properties']));
		$this->assertSame(255, $schema['properties']['label']['maxLength']);
		$this->assertSame(100, $schema['properties']['progress']['maximum']);
		$this->assertSame([['projet', 'creer'], ['projet', 'lire']], $this->bridge->getRequiredRights(self::TOOL));
		$this->assertSame('update', $methods['put']['suffix']);
		$this->assertSame('contacts_list', $methods['getContacts']['suffix']);
		$this->assertSame('add_contact', $methods['addContact']['suffix']);
		$this->assertSame('remove_contact', $methods['deleteContact']['suffix']);
		$this->assertSame('tasks_timespent_create', $enrichments['project']['methods']['addTimeSpent']['suffix']);
	}
}

/** User fixture granting read-all but allowing an individual right to be denied. */
class AiTaskUpdateUserFixture
{
	/** @var string Permission denied by this fixture */
	public $denied = '';

	/** @param string $module Module
	 * @param string $right Permission
	 * @param string $subright Optional subpermission
	 * @return bool Whether the permission is granted
	 */
	public function hasRight($module, $right, $subright = '')
	{
		return $right !== $this->denied;
	}
}

/** Translator fixture keeping confirmation values visible. */
class AiTaskUpdateLanguageFixture
{
	/** @param string $file Language file
	 * @return void
	 */
	public function load($file)
	{
	}

	/** @param string $key Translation key
	 * @param mixed ...$values Values
	 * @return string Readable confirmation
	 */
	public function trans($key, ...$values)
	{
		return $key.($values ? ' '.implode(' ', $values) : '');
	}

	/**
	 * @param string $key Translation key
	 * @param mixed ...$values Substitution values
	 * @return string Unescaped preview text
	 */
	public function transnoentitiesnoconv($key, ...$values)
	{
		return $this->trans($key, ...$values);
	}
}

/** Bridge fixture replacing only storage, resource visibility and endpoint discovery. */
class AiTaskUpdateBridgeFixture extends ToolApiBridge
{
	/** @var bool Target record visibility */
	public $allowAccess = true;
	/** @var bool Task parent project visibility */
	public $allowProjectAccess = true;
	/** @var bool Project write membership */
	public $allowProjectWrite = true;
	/** @var bool Project existence */
	public $projectExists = true;
	/** @var mixed Parent project status, including invalid values for fail-closed tests */
	public $projectStatus = 1;
	/** @var string[] Business classes requested */
	public $fetchedClasses = [];

	/** @param string $class Business class
	 * @param int $id Object ID
	 * @param string $ref Exact reference
	 * @return object|null Matching record
	 */
	protected function fetchBusinessObject($class, $id, $ref = '')
	{
		$this->fetchedClasses[] = $class;
		if ($class === 'Task' && ($id === 42 || strcasecmp($ref, 'TK-42') === 0)) {
			return (object) ['id' => 42, 'ref' => 'TK-42', 'label' => 'Example task', 'fk_project' => 7, 'date_start' => 1704067200, 'date_end' => 1735776000, 'note_private' => 'Old note', 'description' => 'Old description', 'planned_workload' => 3600, 'progress' => 10];
		}
		if ($class === 'Project' && $this->projectExists && $id === 7) {
			return (object) ['id' => 7, 'ref' => 'PJ-7', 'title' => 'Example project', 'status' => $this->projectStatus, 'public' => 0];
		}

		return null;
	}

	/** @param array<int,string> $access Resource arguments
	 * @param int $id Object ID
	 * @return bool Whether the fixture allows access
	 */
	protected function canAccessWriteObject(array $access, $id)
	{
		return $this->allowAccess && ($access[0] !== 'project' || $this->allowProjectAccess);
	}

	/** @param object $project Project being written
	 * @return bool Whether the user may write this project
	 */
	protected function canWriteProject($project)
	{
		return $this->allowProjectWrite;
	}

	/** @return array<int,array<string,mixed>> No external definitions */
	public function getDefinitions(): array
	{
		$routes = new ReflectionProperty(ToolApiBridge::class, 'routes');
		if (PHP_VERSION_ID < 80100) {
			$routes->setAccessible(true);
		}
		$routes->setValue($this, ['api_project_tasks_update' => ['project_tasks', 'put']]);
		$endpoints = new ReflectionProperty(ToolApiBridge::class, 'endpoints');
		if (PHP_VERSION_ID < 80100) {
			$endpoints->setAccessible(true);
		}
		$fixture = ['path' => __FILE__, 'class' => AiTaskUpdateEndpointFixture::class];
		$endpoints->setValue($this, ['tasks' => $fixture]);
		return [];
	}
}

/** Endpoint fixture capturing REST writes without a database connection. */
class AiTaskUpdateEndpointFixture
{
	/** @var array<string,mixed> Last received request */
	public static $received = [];
	/** @var bool Whether to return the configured failure */
	public static $customResult = false;
	/** @var mixed Configured API result */
	public static $result = null;

	/** @param int $id Record ID
	 * @param array<string,mixed> $request_data Permitted changes
	 * @return mixed API result
	 */
	public function put($id, $request_data = null)
	{
		self::$received = ['id' => $id, 'body' => $request_data];
		if (self::$customResult) {
			return self::$result;
		}
		return ['id' => $id, 'ref' => 'TK-42', 'private_payload' => 'Do not return the full object', 'description' => 'Full description', 'array_options' => ['options_private' => 'Do not return extrafields']];
	}
}

/** Expose the native authorization adapter without replacing its implementation. */
class AiTaskUpdateNativeWriteFixture extends ToolApiBridge
{
	/** @param object $project Project fixture
	 * @return bool Whether native project write authorization permits the edit
	 */
	public function checkProjectWrite($project)
	{
		return $this->canWriteProject($project);
	}
}

/** Project fixture capturing the native access check without database access. */
class AiTaskUpdateProjectPermissionFixture
{
	/** @var int Native access result */
	public $result = 0;
	/** @var array<int,mixed> Arguments received by the access check */
	public $received = [];

	/** @param object $user Acting user
	 * @param string $mode Native access mode
	 * @return int Configured access result
	 */
	public function restrictedProjectArea($user, $mode = 'read')
	{
		$this->received = [$user, $mode];
		return $this->result;
	}
}
