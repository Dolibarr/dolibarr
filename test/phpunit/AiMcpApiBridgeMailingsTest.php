<?php
/* Copyright (C) 2026 Laurent Destailleur <eldy@users.sourceforge.net>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file test/phpunit/AiMcpApiBridgeMailingsTest.php
 * \ingroup test
 * \brief Tests for the mass emailing tools exposed by the AI MCP API bridge.
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/class/mcptool.class.php';
require_once dirname(__FILE__).'/../../htdocs/ai/tools/api_bridge.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/mailing/class/mailing.class.php';

if (empty($user->id)) {
	$user->fetch(1);
	$user->loadRights();
}

/**
 * Mass emailing tools: drafts only, never validated nor sent.
 */
class AiMcpApiBridgeMailingsTest extends CommonClassTest
{
	/**
	 * Only list, get, create and update are exposed.
	 *
	 * @return void
	 */
	public function testMailingsWhitelist()
	{
		global $db, $user;

		$bridge = new ToolApiBridge($db, $user);
		$property = new ReflectionProperty(ToolApiBridge::class, 'enrichments');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		$endpoints = $property->getValue($bridge);

		$this->assertArrayHasKey('mailings', $endpoints);
		$methods = $endpoints['mailings']['methods'];
		$this->assertSame(array('index', 'get', 'post', 'put'), array_keys($methods));
		$this->assertSame(array('mailing', 'creer'), $methods['post']['write']['right']);
		$this->assertSame(array('mailing', 'creer'), $methods['put']['write']['right']);
	}

	/**
	 * A create without a body is refused before the confirmation.
	 *
	 * @return void
	 */
	public function testCreateNeedsBody()
	{
		global $db, $user;

		$bridge = new ToolApiBridge($db, $user);
		$args = array('title' => 'T', 'sujet' => 'S', 'email_from' => 'from@example.com');

		$this->assertStringContainsString('body', $bridge->writePrecheck('api_mailings_create', $args));
		$args['body'] = 'Hello';
		$this->assertSame('', $bridge->writePrecheck('api_mailings_create', $args));
	}

	/**
	 * A draft can be changed, a validated emailing or another field cannot.
	 *
	 * @return void
	 */
	public function testUpdateOnlyDraft()
	{
		global $db, $user;

		$mailing = new Mailing($db);
		$mailing->title = 'AI bridge test '.dol_print_date(dol_now(), 'dayhourlog');
		$mailing->sujet = 'Subject';
		$mailing->body = 'Body';
		$mailing->email_from = 'from@example.com';
		$id = $mailing->create($user);
		$this->assertGreaterThan(0, $id);

		$bridge = new ToolApiBridge($db, $user);
		$this->assertSame('', $bridge->writePrecheck('api_mailings_update', array('id' => $id, 'sujet' => 'New')));
		$this->assertStringContainsString('New', $bridge->writeConfirmationPreview('api_mailings_update', array('id' => $id, 'sujet' => 'New')));
		$this->assertNotSame('', $bridge->writePrecheck('api_mailings_update', array('id' => $id, 'status' => 1)));

		$this->assertGreaterThan(0, $mailing->valid($user));
		$this->assertNotSame('', $bridge->writePrecheck('api_mailings_update', array('id' => $id, 'sujet' => 'New')));
	}
}
