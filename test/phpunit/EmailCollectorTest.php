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
	 * Keep inline replies while dropping quoted text from plain and HTML messages.
	 *
	 * @return void
	 */
	public function testAuthoredReplyKeepsTheSendersOwnWords()
	{
		$body = "Both dates are confirmed.\n> Can you confirm the dates?\nUse the side entrance.";
		$this->assertSame("Both dates are confirmed.\nUse the side entrance.", EmailCollector::extractReplyOnlyTextBasic($body));
		$this->assertSame('Please keep the literal <div> tag.', EmailCollector::extractReplyOnlyTextBasic('Please keep the literal <div> tag.'));
		$this->assertSame('', EmailCollector::extractReplyOnlyTextBasic('> Previous request'));
		$html = '<div>Both dates are confirmed.</div><blockquote>Previous request</blockquote><div>Use the side entrance.</div>';
		$this->assertSame("Both dates are confirmed.\nUse the side entrance.", EmailCollector::extractReplyOnlyTextBasic($html, true));
	}

	/**
	 * @return void
	 */
	public function testThreadHeadersSelectOneDirectParent()
	{
		$header = "Message-ID: <Me@example.test>\r\niN-rEpLy-to: <Earlier@example.test>\r\nReferences: <Root@example.test>\r\n\t<Latest@example.test>";
		$t = EmailCollector::getThreadingFromHeader($header."\r\n\r\nIn-Reply-To: <Body@example.test>");
		$this->assertSame('Me@example.test', $t['message_id']);
		$this->assertSame('Earlier@example.test', $t['parent_message_id']);
		$this->assertSame(array('Root@example.test', 'Latest@example.test'), $t['references']);
		$this->assertSame('direct_reply', $t['link_type']);
		$this->assertSame(array('Root@example.test', 'Latest@example.test', 'Earlier@example.test'), $t['ancestor_message_ids']);
		$this->assertSame('rfc822:'.hash('sha256', 'Root@example.test'), $t['thread_key']);
		$this->assertSame('unresolved', EmailCollector::getThreadingFromHeader("In-Reply-To: <a@example.test> <b@example.test>")['link_type']);
		$this->assertSame('Latest@example.test', EmailCollector::getThreadingFromHeader("References: <Root@example.test> <Latest@example.test>")['parent_message_id']);
		$this->assertSame(null, EmailCollector::getThreadingFromHeader($header."\r\nIn-Reply-To: <Other@example.test>")['parent_message_id']);
		$this->assertSame(null, EmailCollector::getThreadingFromHeader("In-Reply-To: <a@example.test> <b@example.test>\nReferences: <a@example.test>")['parent_message_id']);
		$this->assertSame(null, EmailCollector::getThreadingFromHeader("Message-ID: <me@example.test>\nIn-Reply-To: <me@example.test>")['parent_message_id']);
		$this->assertSame(null, EmailCollector::getThreadingFromHeader("References: <Root@example.test> invalid")['parent_message_id']);
		$this->assertSame(null, EmailCollector::getThreadingFromHeader($header."\r\nMessage-ID: <Other@example.test>", 'Me@example.test')['message_id']);
	}

	/**
	 * @return void
	 */
	public function testCollectedThreadUsesAUniqueVisibleEventInTheSameContext()
	{
		global $conf, $db, $user;
		require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
		$collector = new EmailCollector($db);
		$tag = uniqid('thread-');
		$root = $tag.'@example.test';
		$thread = EmailCollector::getThreadingFromHeader("Message-ID: <child-".$root.">\nIn-Reply-To: <".$root.">");
		$db->begin();
		try {
			$ids = array();
			foreach (array($root, 'child-'.$root, $root) as $i => $mid) {
				$event = new ActionComm($db);
				$event->type_code = 'AC_OTH_AUTO';
				$event->code = 'AC_EMAIL_IN';
				$event->userownerid = $user->id;
				$event->datep = dol_now();
				$event->label = 'Collected message';
				$event->email_msgid = '<'.$mid.'>';
				$ids[] = $event->create($user);
				$this->assertGreaterThan(0, $event->id);
				if ($i === 1) {
					$this->assertGreaterThan(0, $event->setValueFrom('fk_parent', $ids[0], '', null, 'int', 'id', 'none'));
				}
				$t = $collector->getCollectedThreadContext($thread, $user, 0, '', 0);
				$this->assertSame($i > 0 ? $ids[1] : null, $t['event_id']);
				$this->assertSame($i === 2 ? null : $ids[0], $t['parent_event_id']);
				$other = $collector->getCollectedThreadContext($thread, $user, 0, 'project', 42);
				$this->assertSame(null, $other['parent_event_id']);
				$this->assertSame(null, $other['event_id']);
				$hidden = $collector->getCollectedThreadContext($thread, new User($db), 0, '', 0);
				$this->assertSame(null, $hidden['event_id']);
				$this->assertSame(null, $hidden['parent_event_id']);
			}
		} finally {
			$db->rollback();
		}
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
