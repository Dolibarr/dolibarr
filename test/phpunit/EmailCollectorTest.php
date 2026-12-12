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
 *      \file       test/phpunit/EmailCollectorTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/emailcollector/class/emailcollector.class.php';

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
 * @phan-file-suppress PhanDeprecatedFunctionInternal
 * @phan-file-suppress PhanPluginUnknownObjectMethodCall
 * @phan-file-suppress PhanTypeMismatchReturn
 * @phan-file-suppress PhanTypeMismatchReturnProbablyReal
 * @phan-file-suppress PhanUndeclaredClass
 * @phan-file-suppress PhanUndeclaredExtendedClass
 * @phan-file-suppress PhanUndeclaredMethod
 * @phan-file-suppress PhanUndeclaredProperty
 * @phan-file-suppress PhanUndeclaredStaticMethod
 */
class EmailCollectorTest extends CommonClassTest
{
	/**
	 * testEmailCollectorCreate
	 *
	 * @return	void
	 */
	public function testEmailCollectorCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$langs->load("main");

		// Create supplier order with a too low quantity
		$localobject = new EmailCollector($db);
		$localobject->initAsSpecimen();         // Init a specimen with lines

		$this->filters = array();

		$this->actions = array();

		$result = $localobject->create($user);
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan(0, $result, "Error on test EmailCollector create: ".$localobject->error.' '.join(',', $localobject->errors));

		return $result;
	}

	/** @return void */
	public function testCollectorErrorLeavesOnlyPreviouslyUnreadMailEligibleForRetry()
	{
		$file = tmpfile();
		$archive = tmpfile();
		$collector = $this->createNativeCollector($file, "Content-Type: text/plain; charset=UTF-8\n\nConfirmed.", 2);
		$collector->target_directory = stream_get_meta_data($archive)['uri'];
		$mailbox = imap_open($collector->source_directory, '', '');
		$this->assertNotFalse($mailbox);
		try {
			imap_setflag_full($mailbox, '1', '\\Seen');
		} finally {
			imap_close($mailbox);
		}

		$unseenFilter = $collector->filters;
		$collector->filters = array();
		$collector->actions = array(array('type' => 'loadandcreatecontact', 'actionparam' => '', 'status' => 1));
		$this->assertLessThan(0, $collector->doCollectOneCollector());
		$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'UNSEEN'));
		$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'SEEN'));
		$this->assertSame(0, $this->countLocalMessages($collector->target_directory, 'ALL'));

		$collector->filters = $unseenFilter;
		$collector->actions = array();
		$this->assertGreaterThan(0, $collector->doCollectOneCollector());
		$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'ALL'));
		$mailbox = imap_open($collector->target_directory, '', '', OP_READONLY);
		$this->assertNotFalse($mailbox);
		try {
			$this->assertSame(1, imap_num_msg($mailbox));
			$this->assertSame('<booking-2@example.test>', imap_headerinfo($mailbox, 1)->message_id);
		} finally {
			imap_close($mailbox);
		}
	}

	/** @return void */
	public function testFailedModuleActionLeavesTheMessageFlagAlone()
	{
		global $hookmanager;
		$file = tmpfile();
		$collector = $this->createNativeCollector($file, "Content-Type: text/plain; charset=UTF-8\n\nConfirmed.", 2);
		$collector->actions = array(array('type' => 'hookTest', 'actionparam' => '', 'status' => 1));
		require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
		$module = new class extends CommonHookActions {
			/**
			 * @param array<string,mixed> $parameters Collector hook parameters
			 * @return int
			 */
			public function doCollectImapOneCollector($parameters)
			{
				if ($parameters['overview'][0]->message_id === '<booking-2@example.test>') {
					imap_clearflag_full($parameters['connection'], (string) $parameters['imapemail'], '\\Seen', ST_UID);
				}
				$this->resprints = 'Test module failed';
				return -1;
			}
		};
		$originalHookManager = $hookmanager;
		$hookmanager = new HookManager($this->savdb);
		$hookmanager->hooks['emailcollector']['test'] = $module;
		$hookmanager->hooksSorted['emailcollector']['50:test'] = $module;
		try {
			$this->assertLessThan(0, $collector->doCollectOneCollector());
			$this->assertContains('Test module failed', $collector->errors);
			$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'SEEN'));
			$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'UNSEEN'));
		} finally {
			$hookmanager = $originalHookManager;
		}
	}

	/** @return void */
	public function testFailedAgendaTriggerKeepsItsMessageRead()
	{
		global $conf;
		$file = tmpfile();
		$collector = $this->createNativeCollector($file);
		$collector->actions = array(array('type' => 'recordevent', 'actionparam' => '', 'status' => 1));
		$originalTriggers = $conf->modules_parts['triggers'];
		$conf->modules_parts['triggers'][] = '/../test/phpunit/fixtures/emailcollector';
		try {
			$this->assertLessThan(0, $collector->doCollectOneCollector());
			$this->assertContains('Test module refused the collected event', $collector->errors);
			$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'SEEN'));
		} finally {
			$conf->modules_parts['triggers'] = $originalTriggers;
		}
	}


	/**
	 * testEmailCollectorFetch
	 *
	 * @param   int $id     Id of supplier order
	 * @return  void
	 *
	 * @depends testEmailCollectorCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testEmailCollectorFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new EmailCollector($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);
		return $localobject;
	}

	/**
	 * testEmailCollectorOther
	 *
	 * @param   EmailCollector $localobject     EmailCollector
	 * @return  void
	 *
	 * @depends testEmailCollectorFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testEmailCollectorCollect($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = $localobject->getConnectStringIMAP();
		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertEquals('{localhost:993/service=imap/ssl/novalidate-cert}', $result, 'Error in getConnectStringIMAP '.$localobject->error);

		return $localobject->id;
	}

	/** @return void */
	public function testFailedCommitDoesNotArchiveTheMessage()
	{
		$file = tmpfile();
		$archive = tmpfile();
		$collector = $this->createNativeCollector($file);
		$collector->target_directory = stream_get_meta_data($archive)['uri'];
		$collector->datelastok = 123456789;
		$database = $this->getMockBuilder(get_class($this->savdb))->disableOriginalConstructor()
			->onlyMethods(array('begin', 'commit', 'rollback'))->getMock();
		$database->db = $this->savdb->db;
		$database->method('begin')->willReturn(1);
		$database->expects($this->once())->method('commit')->willReturn(0);
		$database->expects($this->once())->method('rollback')->willReturn(1);
		$collector->db = $database;
		$this->assertLessThan(0, $collector->doCollectOneCollector());
		$this->assertSame('KO', $collector->codelastresult);
		$this->assertSame(123456789, $collector->datelastok);
		$this->assertSame(1, $this->countLocalMessages($collector->source_directory, 'ALL'));
		$this->assertSame(0, $this->countLocalMessages($collector->target_directory, 'ALL'));
	}

	/**
	 * testEmailCollectorExtractBodyKeepsUtf8
	 *
	 * @return  void
	 */
	public function testEmailCollectorExtractBodyKeepsUtf8()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new EmailCollector($db);
		$object = new stdClass();
		$object->element = 'societe';
		$object->name = '';
		$object->array_options = array();

		$messagetext = "ThirdpartyName: Günni GmbH\nContactName: Günni Pfannenstiel\n";
		$operationslog = '';
		$args = array(&$object, 'name=EXTRACT:BODY:^ThirdpartyName:\s*([^\r\n]+)', $messagetext, '', '', &$operationslog);
		$result = self::callMethod($localobject, 'overwritePropertiesOfObject', $args);

		$this->assertSame(0, $result);
		$this->assertSame('Günni GmbH', $object->name);
	}

	/**
	 * testEmailCollectorDelete
	 *
	 * @param   int $id     Id of order
	 * @return  void
	 *
	 * @depends testEmailCollectorCollect
	 * The depends says test is run only if previous is ok
	 */
	public function testEmailCollectorDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new EmailCollector($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertGreaterThan(0, $result);
		return $result;
	}

	/**
	 * Configure a collector with messages in a temporary local mailbox.
	 *
	 * @param resource $file Open temporary file
	 * @param string $mime MIME headers and content
	 * @param int $count Number of messages
	 * @return EmailCollector
	 */
	private function createNativeCollector($file, $mime = "Content-Type: text/plain; charset=UTF-8\n\nConfirmed.", $count = 1)
	{
		global $conf;
		if (!function_exists('imap_open')) {
			$this->markTestSkipped('Requires the native IMAP extension');
		}
		$source = stream_get_meta_data($file)['uri'];
		for ($i = 1; $i <= $count; $i++) {
			$message = implode("\n", array(
				'From hotel@example.test Mon Jan  1 10:00:00 2001',
				'Date: Mon, 1 Jan 2001 10:00:00 +0000',
				'From: hotel@example.test',
				'To: orders@example.test',
				'Subject: Booking',
				"Message-ID: <booking-{$i}@example.test>",
				'MIME-Version: 1.0',
				$mime,
			));
			fwrite($file, $message."\n\n");
		}
		fflush($file);
		$messageCount = $this->countLocalMessages($source, 'ALL');
		if ($messageCount === null) {
			$this->markTestSkipped('Requires a local mbox driver');
		}
		$this->assertSame($count, $messageCount);

		$conf = clone $this->savconf;
		$conf->global = clone $conf->global;
		$conf->global->MAIN_IMAP_USE_PHPIMAP = 0;
		$conf->global->MAIL_DISABLE_UTF7_ENCODE_OF_DIR = 1;
		$conf->global->EMAILCOLLECTOR_MAX_EMAIL_SIZE = 0;
		$collector = $this->getMockBuilder(EmailCollector::class)->setConstructorArgs(array($this->savdb))
			->onlyMethods(array('getConnectStringIMAP', 'fetchFilters', 'fetchActions', 'update'))->getMock();
		$collector->method('getConnectStringIMAP')->willReturn('');
		$collector->host = 'local';
		$collector->login = 'test';
		$collector->password = '';
		$collector->source_directory = $source;
		$collector->maxemailpercollect = 1;
		$collector->filters = array(array('type' => 'unseen', 'status' => 1, 'rulevalue' => ''));
		$collector->actions = array();
		return $collector;
	}

	/** @return void */
	protected function tearDown(): void
	{
		global $conf;
		$conf = $this->savconf;
		parent::tearDown();
	}

	/**
	 * Read the flags with a separate connection, as the next collect would see them.
	 *
	 * @param string $path Mailbox path
	 * @param string $criteria IMAP search criteria
	 * @return int|null Number of messages, or null if the mailbox cannot be opened
	 */
	private function countLocalMessages($path, $criteria)
	{
		$mailbox = @imap_open($path, '', '', OP_READONLY);
		if (!$mailbox) {
			imap_errors();
			return null;
		}
		try {
			return count(imap_search($mailbox, $criteria, SE_UID) ?: array());
		} finally {
			imap_close($mailbox);
		}
	}
}
