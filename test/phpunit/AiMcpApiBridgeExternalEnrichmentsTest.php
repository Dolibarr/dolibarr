<?php
/* Copyright (C) 2026 Carlos Herrera <cehojac@gmail.com>
 * Copyright (C) 2026 Clarisse Ferand <clarisse.ferand@pichinov.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file test/phpunit/AiMcpApiBridgeExternalEnrichmentsTest.php
 * \ingroup test
 * \brief Tests for the 'addMcpApiBridgeEnrichments' hook of the AI MCP API bridge.
 */

global $conf,$user,$langs,$db,$mysoc;
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once __DIR__.'/../../htdocs/ai/class/mcptool.class.php';
require_once __DIR__.'/../../htdocs/ai/tools/api_bridge.class.php';

/**
 * Stand-in HookManager: executes no module, answers 'addMcpApiBridgeEnrichments'
 * with the resArray the test injected.
 */
class AiMcpExternalHookStub
{
	/** @var array<string,mixed> */
	public $resArray = array();

	/**
	 * @param array<int,string> $contexts Hook contexts (ignored)
	 * @return int
	 */
	public function initHooks($contexts)
	{
		return 0;
	}
	/**
	 * @param string $method     Hook name (ignored)
	 * @param mixed  $parameters Parameters (ignored)
	 * @param mixed  $object     Context object (ignored)
	 * @param string $action     Action (ignored)
	 * @return int
	 */
	public function executeHooks($method, $parameters, &$object, $action)
	{
		return 0;
	}
}

/**
 * External-module enrichment tests requiring neither a database nor the HookManager.
 */
class AiMcpApiBridgeExternalEnrichmentsTest extends CommonClassTest
{
	/**
	 * @param  ToolApiBridge $bridge Bridge instance under test.
	 * @return array<string, array{label?:string, methods?:array<string, mixed>}> Core enrichments plus the hook ones
	 */
	private function enrichmentsOf(ToolApiBridge $bridge)
	{
		$property = new ReflectionProperty(ToolApiBridge::class, 'enrichments');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		return $property->getValue($bridge);
	}

	/**
	 * A module declaring its endpoint through the hook gets it appended.
	 *
	 * @return void
	 */
	public function testModuleEnrichmentIsAppended()
	{
		$GLOBALS['hookmanager'] = new AiMcpExternalHookStub();
		$GLOBALS['hookmanager']->resArray = array(
			array(
				'projectbytag' => array(
					'label' => 'projects by tag',
					'methods' => array(
						'getProjectsByTagId' => array('description' => 'Projects carrying one tag id.'),
						'getProjectTags' => array('description' => 'Tags usable on projects.'),
					),
				),
			),
		);

		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertArrayHasKey('projectbytag', $enrichments);
		$this->assertSame('projects by tag', $enrichments['projectbytag']['label']);
		$this->assertSame(array('getProjectsByTagId', 'getProjectTags'), array_keys($enrichments['projectbytag']['methods']));
	}

	/**
	 * A module can never shadow a core endpoint entry: core wins.
	 *
	 * @return void
	 */
	public function testModuleCannotShadowCoreEnrichment()
	{
		$GLOBALS['hookmanager'] = new AiMcpExternalHookStub();
		$GLOBALS['hookmanager']->resArray = array(
			array(
				'tickets' => array(
					'label' => 'overridden by a module',
					'methods' => array('index' => array()),
				),
			),
		);

		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertSame('support tickets', $enrichments['tickets']['label']);
		// A method the module never declared but core has proves the merge kept core's.
		$this->assertArrayHasKey('postNewMessage', $enrichments['tickets']['methods']);
	}

	/**
	 * A module entry without 'methods' falls back to the read-only pair.
	 *
	 * @return void
	 */
	public function testModuleEntryWithoutMethodsGetsReadOnlyDefaults()
	{
		$GLOBALS['hookmanager'] = new AiMcpExternalHookStub();
		$GLOBALS['hookmanager']->resArray = array(
			array('mymodule' => array('label' => 'my things')),
		);

		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertSame(array('index', 'get'), array_keys($enrichments['mymodule']['methods']));
	}

	/**
	 * Garbage from a module (scalar resArray entries, scalar keys) is ignored.
	 *
	 * @return void
	 */
	public function testGarbageFromModulesIsIgnored()
	{
		$GLOBALS['hookmanager'] = new AiMcpExternalHookStub();
		$GLOBALS['hookmanager']->resArray = array('not-an-array', 42);

		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertArrayNotHasKey('0', $enrichments);
		$this->assertArrayHasKey('tickets', $enrichments);	// core intact
	}

	/**
	 * Without a HookManager (no Dolibarr bootstrap) the constructor stays quiet.
	 *
	 * @return void
	 */
	public function testNoHookManagerMeansNoExternalEntries()
	{
		unset($GLOBALS['hookmanager']);

		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertArrayHasKey('tickets', $enrichments);
		$this->assertArrayNotHasKey('projectbytag', $enrichments);
	}

	/**
	 * Business classes the 'write' blocks of a module declare, as the bridge keeps them.
	 *
	 * @param  array<string,mixed> $write The 'write' block of a module method.
	 * @return array<string,array{file:string,access:array<int,string>}>
	 */
	private function moduleRecordClassesFor(array $write)
	{
		$GLOBALS['hookmanager'] = new AiMcpExternalHookStub();
		$GLOBALS['hookmanager']->resArray = array(
			array('myobject' => array('label' => 'my objects', 'methods' => array('put' => array('suffix' => 'update', 'write' => $write)))),
		);
		$property = new ReflectionProperty(ToolApiBridge::class, 'moduleRecordClasses');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		return $property->getValue(new ToolApiBridge(null));
	}

	/**
	 * A write of a module naming its class file and its access check makes its records reachable.
	 *
	 * @return void
	 */
	public function testModuleRecordClassIsRegistered()
	{
		$classes = $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'MyObject', 'class_file' => '/mymodule/class/myobject.class.php', 'access' => array('mymodule', 'mymodule_myobject', '')));

		$this->assertSame(array('MyObject' => array('file' => '/mymodule/class/myobject.class.php', 'access' => array('mymodule', 'mymodule_myobject', ''))), $classes);

		// A table with no third party says so with a 4th value
		$classes = $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'MyObject', 'class_file' => '/mymodule/class/myobject.class.php', 'access' => array('mymodule', 'mymodule_myobject', '', '')));
		$this->assertSame(array('mymodule', 'mymodule_myobject', '', ''), $classes['MyObject']['access']);
	}

	/**
	 * A module cannot declare again the file of a core class.
	 *
	 * @return void
	 */
	public function testModuleCannotRedeclareCoreClass()
	{
		$classes = $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'Facture', 'class_file' => '/mymodule/class/facture.class.php', 'access' => array('mymodule', '', '')));

		$this->assertSame(array(), $classes);
	}

	/**
	 * Without an access check, or with an invalid class file, the class is not loaded.
	 *
	 * @return void
	 */
	public function testModuleRecordClassNeedsAccessAndModulePath()
	{
		$this->assertSame(array(), $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'MyObject', 'class_file' => '/mymodule/class/myobject.class.php')));
		$this->assertSame(array(), $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'MyObject', 'class_file' => '/mymodule/../../conf/conf.php', 'access' => array('mymodule', '', ''))));
		$this->assertSame(array(), $this->moduleRecordClassesFor(array('kind' => 'update', 'object' => 'MyObject', 'access' => array('mymodule', '', ''))));
	}
}
