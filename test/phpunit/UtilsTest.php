<?php
/* Copyright (C) 2010-2015 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023      Alexandre Janniaux   <alexandre.janniaux@gmail.com>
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
 *      \file       test/phpunit/UtilsTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/utils.class.php';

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
class UtilsTest extends CommonClassTest
{
	/**
	 * testShellPasswordParam
	 *
	 * The password of the database must reach the command as it is, whatever the chars it contains
	 *
	 * @return  void
	 */
	public function testShellPasswordParam()
	{
		if ($this->fakeAssertIfNotUnix(__METHOD__." only works on *nix")) {
			return;
		}

		global $db;
		$db = $this->savdb;

		$utils = new Utils($db);
		foreach (array('plain', 'abc\\', 'x\\"y', 'a\\$HOME', 'p"w', "it's", '$(id)', 'a`id`b', 'a b;c|d&e', '%PATH%') as $password) {
			$out = array();
			exec('printf %s '.$utils->getShellPasswordParam($password).' 2>&1', $out);
			$this->assertEquals('-p'.$password, implode("\n", $out), 'Password '.$password.' was altered by the shell');
		}
	}

	/**
	 * testCheckDumpCommand
	 *
	 * The dump command must be a simple command name without shell metacharacter,
	 * or the full path of an existing file. It must also be into the list of allowed commands
	 * when parameter $dolibarr_main_restrict_os_commands is set.
	 *
	 * @return  void
	 */
	public function testCheckDumpCommand()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$dolibarr_main_restrict_os_commands = empty($GLOBALS['dolibarr_main_restrict_os_commands']) ? '' : $GLOBALS['dolibarr_main_restrict_os_commands'];
		$existingfile = realpath(DOL_DOCUMENT_ROOT.'/filefunc.inc.php');

		$localobject = new Utils($db);

		// Tests with the list of allowed commands set
		$GLOBALS['dolibarr_main_restrict_os_commands'] = 'ls, mysqldump, mariadb-dump, filefunc.inc.php';

		$localobject->error = '';
		$result = $localobject->checkDumpCommand('mysqldump');
		print __METHOD__." mysqldump result=".$result."\n";
		$this->assertEquals('mysqldump', $result);
		$this->assertEmpty($localobject->error);

		$localobject->error = '';
		$result = $localobject->checkDumpCommand('mariadb-dump');
		$this->assertEquals('mariadb-dump', $result);
		$this->assertEmpty($localobject->error);

		// A full path is accepted but resolved with realpath(), and resolved basename must be allowed
		$localobject->error = '';
		$result = $localobject->checkDumpCommand(DOL_DOCUMENT_ROOT.'/filefunc.inc.php');
		$this->assertEquals($existingfile, $result);
		$this->assertEmpty($localobject->error);

		// A full path of a command not into the list of allowed commands is refused
		$localobject->error = '';
		$result = $localobject->checkDumpCommand(DOL_DOCUMENT_ROOT.'/main.inc.php');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		// A full path that does not match an existing file is refused
		$localobject->error = '';
		$result = $localobject->checkDumpCommand('/bin/nonexistingfile');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		// Allow-list bypass attempt: shell grouping and comment chars: must be refused
		$localobject->error = '';
		$result = $localobject->checkDumpCommand('(id)#/bin/ls');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		// A command name with chars that can be interpreted by a shell must be refused
		$localobject->error = '';
		$result = $localobject->checkDumpCommand('my cmd');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		$localobject->error = '';
		$result = $localobject->checkDumpCommand('{ls}');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		$localobject->error = '';
		$result = $localobject->checkDumpCommand('id#w');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		// Tests with no list of allowed commands
		$GLOBALS['dolibarr_main_restrict_os_commands'] = '';

		$localobject->error = '';
		$result = $localobject->checkDumpCommand('anycommand');
		$this->assertEquals('anycommand', $result);
		$this->assertEmpty($localobject->error);

		// Injection attempt must also be refused when there is no list of allowed commands
		$localobject->error = '';
		$result = $localobject->checkDumpCommand('(id)#/bin/ls');
		$this->assertEquals('', $result);
		$this->assertNotEmpty($localobject->error);

		$GLOBALS['dolibarr_main_restrict_os_commands'] = $dolibarr_main_restrict_os_commands;
	}

	/**
	 * testExecuteCLI
	 *
	 * @return  void
	 */
	public function testExecuteCLI()
	{
		// Needs ls. Skip test if not running on *nix system.
		if ($this->fakeAssertIfNotUnix(__METHOD__." only works on *nix")) {
			return;
		}

		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new Utils($db);
		$result = $localobject->executeCLI('ls', $conf->admin->dir_temp.'/out.tmp', 1);
		print __METHOD__." ls with param 1 result=".$result['result']."\n";
		print var_export($result, true);
		$this->assertEquals($result['result'], 0);
		$this->assertEquals($result['error'], '');
		//$this->assertEquals(preg_match('/phpunit/', $result['output']), 1);

		$localobject = new Utils($db);
		$result = $localobject->executeCLI('ls', $conf->admin->dir_temp.'/out.tmp', 2);
		print __METHOD__." ls with param 2 result=".$result['result']."\n";
		print var_export($result, true);
		$this->assertEquals($result['result'], 0);
		$this->assertEquals($result['error'], '');
		//$this->assertEquals(preg_match('/phpunit/', $result['output']), 1);

		return $result;
	}

	/**
	 * testHideSensitiveValues
	 *
	 * @return void
	 */
	public function testHideSensitiveValues()
	{
		// Raw value
		$this->assertEquals('mysql -uadmin -p***** db', Utils::hideSensitiveValues('mysql -uadmin -pMySecret db', 'MySecret'));

		// Value with a quote, as escaped by escapeshellarg()
		$secret = "My'Sec ret";
		$command = 'bash script.sh '.escapeshellarg('db').' '.escapeshellarg($secret);
		$this->assertEquals("bash script.sh 'db' *****", Utils::hideSensitiveValues($command, $secret));

		// Value with special chars, as escaped by escapeshellcmd()
		$secret = 'Pa$$;word&';
		$this->assertEquals('mysql -p***** db', Utils::hideSensitiveValues(escapeshellcmd('mysql -p'.$secret.' db'), $secret));

		// Several values, and empty values are ignored
		$this->assertEquals('login ***** token *****', Utils::hideSensitiveValues('login pass1 token tok2', array('pass1', '', 'tok2')));
		$this->assertEquals('mysql -p db', Utils::hideSensitiveValues('mysql -p db', ''));
	}

	/**
	 * testExecuteCLIWithSensitiveValues
	 * The sensitive values are hidden in the log of the command, but the returned output is not modified.
	 *
	 * @return void
	 */
	public function testExecuteCLIWithSensitiveValues()
	{
		// Needs echo. Skip test if not running on *nix system.
		if ($this->fakeAssertIfNotUnix(__METHOD__." only works on *nix")) {
			return;
		}

		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$secret = 'MySecretValue123';

		// The whitelist of commands of the conf must not refuse the echo command of this test
		$dolibarr_main_restrict_os_commands = empty($GLOBALS['dolibarr_main_restrict_os_commands']) ? '' : $GLOBALS['dolibarr_main_restrict_os_commands'];
		$GLOBALS['dolibarr_main_restrict_os_commands'] = '';

		clearstatcache();
		$logsize = file_exists($this->logfile) ? (int) filesize($this->logfile) : 0;

		$localobject = new Utils($db);
		$result = $localobject->executeCLI('echo '.$secret, $conf->admin->dir_temp.'/out.tmp', 1, null, 0, null, $secret);

		$GLOBALS['dolibarr_main_restrict_os_commands'] = $dolibarr_main_restrict_os_commands;

		clearstatcache();
		$newlog = file_exists($this->logfile) ? (string) file_get_contents($this->logfile, false, null, $logsize) : '';

		$this->assertEquals(0, $result['result']);
		$this->assertEquals('', $result['error']);
		$this->assertStringContainsString($secret, $result['output'], 'The returned output must not be modified');
		$this->assertStringNotContainsString('echo '.$secret, $newlog, 'The secret must be hidden in the log of the command');
		if (strpos($newlog, 'Utils::executeCLI execmethod=') !== false) {
			$this->assertStringContainsString('echo *****', $newlog);
		}
	}

	/**
	 * testCleanUnfinishedCronjobDoesNotFatal
	 *
	 * @return int
	 */
	public function testCleanUnfinishedCronjobDoesNotFatal()
	{
		global $conf, $user, $langs, $db;

		$utils = new Utils($db);
		$result = $utils->cleanUnfinishedCronjob();

		// Should complete without fatal error even if posix_kill is missing
		$this->assertIsInt($result);

		return $result;
	}
}
