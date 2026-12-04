<?php
/* Copyright (C) 2010-2012	Laurent Destailleur	<eldy@users.sourceforge.net>
 * Copyright (C) 2012		Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2023		Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026       Joachim Kueter          <git-jk@bloxera.com>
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
 *      \file       test/phpunit/FilesLibTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/files.lib.php';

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
class FilesLibTest extends CommonClassTest
{
	/**
	 * testDolBasename
	 *
	 * @return	void
	 */
	public function testDolBasename()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = dol_basename('adir/a_file');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('a_file', $result);

		$result = dol_basename('adir/a_file/');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('a_file', $result);

		$result = dol_basename('adir/νεο');    // With cyrillic data. Here basename fails to return correct value
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('νεο', $result);

		$result = dol_basename('adir/νεο/');    // With cyrillic data. Here basename fails to return correct value
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('νεο', $result);
	}


	/**
	 * testDolCountNbOfLine
	 *
	 * @return	int
	 */
	public function testDolCountNbOfLine()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$file = dirname(__FILE__).'/file_import_company_1.csv';
		$result = dol_count_nb_of_line($file);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(3, $result);

		return $result;
	}

	/**
	 * testDolIsFileDir
	 *
	 * @return	int
	 */
	public function testDolIsFileDir()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$file = dirname(__FILE__).'/file_import_company_1.csv';

		$result = dol_is_file($file);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result);

		$result = dol_is_dir($file);
		print __METHOD__." result=".$result."\n";
		$this->assertFalse($result);

		return $result;
	}

	/**
	 * testDolOther
	 *
	 * @return boolean
	*/
	public function testDolOther()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$url = 'http://www.dolibarr.org';
		$result = dol_is_url($url);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result);

		$url = 'https://www.dolibarr.org';
		$result = dol_is_url($url);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result);

		$url = 'file://www.dolibarr.org/download/file.zip';
		$result = dol_is_url($url);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result);

		return $result;
	}

	/**
	 * testDolMimeType
	 *
	 * @return	void
	 */
	public function testDolMimeType()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// file.png
		$result = dol_mimetype('file.png', '', 0);
		$this->assertEquals('image/png', $result);
		$result = dol_mimetype('file.png', '', 1);
		$this->assertEquals('png', $result);
		$result = dol_mimetype('file.png', '', 2);
		$this->assertEquals('image.png', $result);
		$result = dol_mimetype('file.png', '', 3);
		$this->assertEquals('', $result);
		// file.odt
		$result = dol_mimetype('file.odt', '', 0);
		$this->assertEquals('application/vnd.oasis.opendocument.text', $result);
		$result = dol_mimetype('file.odt', '', 1);
		$this->assertEquals('vnd.oasis.opendocument.text', $result);
		$result = dol_mimetype('file.odt', '', 2);
		$this->assertEquals('ooffice.png', $result);
		$result = dol_mimetype('file.odt', '', 3);
		$this->assertEquals('', $result);
		// file.php
		$result = dol_mimetype('file.php', '', 0);
		$this->assertEquals('text/plain', $result);
		$result = dol_mimetype('file.php', '', 1);
		$this->assertEquals('plain', $result);
		$result = dol_mimetype('file.php', '', 2);
		$this->assertEquals('php.png', $result);
		$result = dol_mimetype('file.php', '', 3);
		$this->assertEquals('php', $result);
		// file.php.noexe
		$result = dol_mimetype('file.php.noexe', '', 0);
		$this->assertEquals('text/plain', $result);
	}


	/**
	 * testDolDeleteDir
	 *
	 * @return	void
	 */
	public function testDolDeleteDir()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$dirout = $conf->admin->dir_temp.'/test';
		$dirout2 = $conf->admin->dir_temp.'/test2';

		$count = 0;
		$result = dol_delete_dir_recursive($dirout, $count);	// If it has no permission to delete, it will fails as if dir does not exists, so we can't test it
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(0, $result);

		$count = 0;
		$countdeleted = 0;
		$result = dol_delete_dir_recursive($dirout, $count, 1, 0, $countdeleted);	// If it has no permission to delete, it will fails as if dir does not exists, so we can't test it
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(0, $result);
		$this->assertGreaterThanOrEqual(0, $countdeleted);

		dol_mkdir($dirout2);
		$count = 0;
		$countdeleted = 0;
		$result = dol_delete_dir_recursive($dirout2, $count, 1, 0, $countdeleted);	// If it has no permission to delete, it will fails as if dir does not exists, so we can't test it
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result);
		$this->assertGreaterThanOrEqual(1, $countdeleted);
	}


	/**
	 * testDolCopyMoveDelete
	 *
	 * @return	void
	 * @group WindowsWaitingForFix
	 */
	public function testDolCopyMoveDelete()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$file = dirname(__FILE__).'/file_import_company_1.csv';

		$result = dol_copy($file, '/adir/that/does/not/exists/file.csv');
		print __METHOD__." result=".$result."\n";
		$this->assertLessThan(0, $result, "$result".'copy dir that does not exists');    // We should have error

		$result = dol_copy($file, '/adir/that/does/not/exists/file.csv');
		print __METHOD__." result=".$result."\n";
		$this->assertLessThan(0, $result, "$result".'copy dir that does not exists');    // We should have error

		$result = dol_copy($file, $conf->admin->dir_temp.'/file.csv', 0, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'copy file ('.$file.') into a dir that exists ('.$conf->admin->dir_temp.'/file.csv)');    // Should be 1

		// Again to test with overwriting=0
		$result = dol_copy($file, $conf->admin->dir_temp.'/file.csv', 0, 0);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(0, $result, 'copy destination already exists, no overwrite');    // Should be 0

		// Again to test with overwriting=1
		$result = dol_copy($file, $conf->admin->dir_temp.'/file.csv', 0, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'copy destination already exists, overwrite');    // Should be 1

		// To test a move that should work
		$result = dol_move($conf->admin->dir_temp.'/file.csv', $conf->admin->dir_temp.'/file2.csv', 0, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move with default mask');

		// To test a move that should work with forced mask
		$result = dol_move($conf->admin->dir_temp.'/file2.csv', $conf->admin->dir_temp.'/file3.csv', '0754', 1); // file should be rwxr-wr--
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move with forced mask');

		// To test a delete that should success
		$result = dol_delete_file($conf->admin->dir_temp.'/file3.csv');
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'delete file');

		// Again to test there is error when deleting a non existing file with option disableglob
		$result = dol_delete_file($conf->admin->dir_temp.'/file3.csv', 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertFalse($result, 'delete file that does not exists with disabling glob must return ko');

		// Again to test there is no error when deleting a non existing file without option disableglob
		$result = dol_delete_file($conf->admin->dir_temp.'/file3csv', 0, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'delete file that does not exists without disabling glob must return ok');

		// Test copy with special char / delete with blob
		$result = dol_copy($file, $conf->admin->dir_temp.'/file with [x] and é.csv', 0, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThanOrEqual(1, $result, 'copy file with special chars, overwrite');    // Should be 1

		// Try to delete using a glob criteria
		$result = dol_delete_file($conf->admin->dir_temp.'/file with [x]*é.csv');
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'delete file using glob');



		$file = dirname(__FILE__).'/file_pdf_with_js.pdf.jpg';

		$result = dol_copy($file, $conf->admin->dir_temp.'/file_pdf_with_js.pdf.jpg');
		print __METHOD__." result=".$result."\n";
		$this->assertGreaterThan(0, $result, "$result".' failed to copy pdf file');

		$result = dol_move($conf->admin->dir_temp.'/file_pdf_with_js.pdf.jpg', $conf->admin->dir_temp.'/file_pdf_with_js.pdf');
		print __METHOD__." dol_move of corrupted file result=".$result."\n";
		$this->assertFalse($result, "$result".' move of a jpg into a corrupted pdf should fails');
	}

	/**
	 * testDolCompressUnCompress
	 *
	 * @return	void
	 */
	public function testDolCompressUnCompress()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// Format zip
		print "\n";
		print 'testDolCompressUnCompress zip'."\n";

		$format = 'zip';
		$filein = dirname(__FILE__).'/file_import_company_1.csv';
		$fileout = $conf->admin->dir_temp.'/test.'.$format;
		$dirout = $conf->admin->dir_temp.'/testdir'.$format;

		dol_delete_file($fileout);
		$count = 0;
		dol_delete_dir_recursive($dirout, $count, 1);

		$errorstring = '';

		dol_mkdir($conf->admin->dir_temp);
		$conf->global->MAIN_ENABLE_LOG_TO_HTML = 1;
		$conf->modules['syslog'] = 'syslog';
		$_REQUEST['logtohtml'] = 1;
		$conf->logbuffer = array();

		$result = dol_compress_file($filein, $fileout, $format, $errorstring);
		print __METHOD__." compress result=".$result."\n";
		print join(', ', $conf->logbuffer);
		$this->assertGreaterThanOrEqual(1, $result, "Pb with dol_compress_file on ".$filein." into ".$fileout." : ".$errorstring);

		$result = dol_uncompress($fileout, $dirout);
		print __METHOD__." uncompress result=".join(',', $result)."\n";
		print join(', ', $conf->logbuffer);
		$this->assertEquals(0, count($result), "Pb with dol_uncompress_file of file ".$fileout);

		// Format gz
		print "\n";
		print 'testDolCompressUnCompress gz'."\n";

		$format = 'gz';
		$filein = dirname(__FILE__).'/file_import_company_1.csv';
		$fileout = $conf->admin->dir_temp.'/test.'.$format;
		$dirout = $conf->admin->dir_temp.'/testdir'.$format;

		dol_delete_file($fileout);
		$count = 0;
		dol_delete_dir_recursive($dirout, $count, 1);

		$errorstring = '';

		dol_mkdir($conf->admin->dir_temp);
		$conf->global->MAIN_ENABLE_LOG_TO_HTML = 1;
		$conf->modules['syslog'] = 'syslog';
		$_REQUEST['logtohtml'] = 1;
		$conf->logbuffer = array();

		$result = dol_compress_file($filein, $fileout, $format, $errorstring);
		print __METHOD__." compress result=".$result."\n";
		print join(', ', $conf->logbuffer);
		$this->assertGreaterThanOrEqual(1, $result, "Pb with dol_compress_file on ".$filein." into ".$fileout." : ".$errorstring);

		$result = dol_uncompress($fileout, $dirout);
		print __METHOD__." uncompress result=".join(',', $result)."\n";
		print join(', ', $conf->logbuffer);
		$this->assertEquals(0, count($result), "Pb with dol_uncompress_file of file ".$fileout);


		// Test compression of a directory
		// $dirout is $conf->admin->dir_temp.'/testdirgz'
		$excludefiles = '/(\.back|\.old|\.log|documents[\/\\\]admin[\/\\\]documents[\/\\\])/i';
		if (preg_match($excludefiles, 'a/temp/b')) {
			echo '----- Regex OK -----'."\n";
		}
		$result = dol_compress_dir($dirout, $conf->admin->dir_temp.'/testcompressdirzip.zip', 'zip', $excludefiles);
		print __METHOD__." dol_compress_dir result=".$result."\n";
		print join(', ', $conf->logbuffer);
		$this->assertGreaterThanOrEqual(1, $result, "Pb with dol_compress_dir of ".$dirout." into ".$conf->admin->dir_temp.'/testdir.zip');
	}

	/**
	 * testDolCheckSecureAccessDocument
	 *
	 * @return void
	 */
	public function testDolCheckSecureAccessDocument()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		//$dummyuser=new User($db);
		//$result=restrictedArea($dummyuser,'societe');

		// We save user properties
		$savpermlire = $user->hasRight('facture', 'lire');
		$savpermcreer = $user->hasRight('facture', 'creer');

		if (empty($user->rights->facture)) {
			$user->rights->facture = new stdClass();
		}

		// Check access to SPECIMEN
		$user->rights->facture->lire = 0;
		$user->rights->facture->creer = 0;
		$filename = 'SPECIMEN.pdf';             // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'read');
		$this->assertEquals(1, $result['accessallowed'], "Check access allowed to '$filename'".json_encode($result));


		// Check read permission
		$user->rights->facture->lire = 1;
		$user->rights->facture->creer = 1;
		$filename = 'FA010101/FA010101.pdf';    // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'read');
		$this->assertEquals(1, $result['accessallowed'], "Check access allowed to '$filename'".json_encode($result));

		$user->rights->facture->lire = 0;
		$user->rights->facture->creer = 0;
		$filename = 'FA010101/FA010101.pdf';    // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'read');
		$this->assertEquals(0, $result['accessallowed'], "Check access denied to '$filename':".json_encode($result));

		// Check write permission
		$user->rights->facture->lire = 0;
		$user->rights->facture->creer = 0;
		$filename = 'FA010101/FA010101.pdf';    // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'write');
		$this->assertEquals(0, $result['accessallowed']);

		$user->rights->facture->lire = 1;
		$user->rights->facture->creer = 1;
		$filename = 'FA010101/FA010101.pdf';    // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'write');
		$this->assertEquals(1, $result['accessallowed']);

		$user->rights->facture->lire = 1;
		$user->rights->facture->creer = 0;
		$filename = 'FA010101/FA010101.pdf';    // Filename relative to module part
		$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'write');
		$this->assertEquals(0, $result['accessallowed']);

		// Check that a faked path with '.', empty segments or a mix resolves to the same file than the clean path,
		// so the reference extracted from the subdirectory to check the permission can not be faked ('REF/./file').
		$user->rights->facture->lire = 1;
		$user->rights->facture->creer = 1;
		foreach (array('FA010101/./FA010101.pdf', 'FA010101//FA010101.pdf', 'FA010101/././FA010101.pdf', 'FA010101/.//FA010101.pdf') as $filename) {
			$result = dol_check_secure_access_document('facture', $filename, 0, '', '', 'read');
			$this->assertEquals(1, $result['accessallowed'], "Check access allowed to '$filename'".json_encode($result));
			$this->assertStringEndsWith('/FA010101/FA010101.pdf', $result['original_file'], "Path of '$filename' must be normalized");
		}

		// We restore user properties
		$user->rights->facture->lire = $savpermlire;
		$user->rights->facture->creer = $savpermcreer;

		// The API maps modulepart to 'supplier_invoice' / 'supplier_order': they must use the supplier module permissions
		if (!empty($conf->fournisseur->facture->dir_output) && !empty($conf->fournisseur->commande->dir_output)) {
			$savpermsupplier = $user->rights->fournisseur;
			$user->rights->fournisseur = new stdClass();
			$user->rights->fournisseur->facture = new stdClass();
			$user->rights->fournisseur->commande = new stdClass();
			foreach (array('supplier_invoice' => 'facture', 'supplier_order' => 'commande') as $modulepart => $permobject) {
				$filename = 'SI010101/SI010101.pdf';
				$user->rights->fournisseur->$permobject->creer = 1;
				$result = dol_check_secure_access_document($modulepart, $filename, 0, '', '', 'write');
				$this->assertEquals(1, $result['accessallowed'], "Check write access allowed to '$modulepart/$filename':".json_encode($result));
				$this->assertEquals($conf->fournisseur->$permobject->dir_output.'/'.$filename, $result['original_file']);

				$user->rights->fournisseur->$permobject->creer = 0;
				$result = dol_check_secure_access_document($modulepart, $filename, 0, '', '', 'write');
				$this->assertEquals(0, $result['accessallowed'], "Check write access denied to '$modulepart/$filename':".json_encode($result));
			}
			$user->rights->fournisseur = $savpermsupplier;
		}
	}

	/**
	 * testDolCheckSecureAccessDocumentAliases
	 *
	 * The aliases of modulepart used by the REST API must use the permissions and the directory of the module they are an alias of.
	 *
	 * @return void
	 */
	public function testDolCheckSecureAccessDocumentAliases()
	{
		global $conf, $user;
		$conf = $this->savconf;
		$user = $this->savuser;

		$savadmin = $user->admin;
		$user->admin = 0;
		$filename = 'REF/REF.pdf';
		// The entity is the one of the session, like in the API: with multicompany, entity 0 (no restriction) matches no module directory

		$rightsallowed = new stdClass();
		$rightsallowed->lire = 1;
		$rightsallowed->creer = 1;
		foreach (array('intervention' => 'ficheinter', 'proposal' => 'propal') as $modulepart => $module) {
			if (!isModEnabled($module)) {
				continue;
			}
			$savrights = $user->rights->$module ?? null;

			$user->rights->$module = $rightsallowed;
			foreach (array('read', 'write') as $mode) {
				$result = dol_check_secure_access_document($modulepart, $filename, $conf->entity, '', '', $mode);
				$this->assertEquals(1, $result['accessallowed'], "Check $mode access allowed to '$modulepart/$filename':".json_encode($result));
				$this->assertEquals($conf->$module->multidir_output[$conf->entity].'/'.$filename, $result['original_file']);
			}

			$user->rights->$module = new stdClass();
			foreach (array('read', 'write') as $mode) {
				$result = dol_check_secure_access_document($modulepart, $filename, $conf->entity, '', '', $mode);
				$this->assertEquals(0, $result['accessallowed'], "Check $mode access denied to '$modulepart/$filename':".json_encode($result));
			}

			$user->rights->$module = $savrights;
		}

		// A module called like an alias keeps its own directory
		$savconfmodule = isset($conf->proposal) ? $conf->proposal : null;
		$conf->proposal = new stdClass();
		$conf->proposal->dir_output = DOL_DATA_ROOT.'/proposal';
		$conf->proposal->multidir_output = array(1 => DOL_DATA_ROOT.'/proposal');
		$result = dol_check_secure_access_document('proposal', 'REF/REF.pdf', $conf->entity, '', '', 'read');
		$this->assertEquals(DOL_DATA_ROOT.'/proposal/REF/REF.pdf', $result['original_file']);
		if ($savconfmodule === null) {
			unset($conf->proposal);
		} else {
			$conf->proposal = $savconfmodule;
		}

		$user->admin = $savadmin;
	}

	/**
	 * testDolCheckSecureAccessDocumentHook
	 *
	 * A module using the hook checkSecureAccess can grant access, and can also refuse it.
	 *
	 * @return void
	 */
	public function testDolCheckSecureAccessDocumentHook()
	{
		global $conf, $user, $hookmanager;
		$conf = $this->savconf;
		$user = $this->savuser;

		$savhookmanager = $hookmanager;
		$savconfmodule = isset($conf->mytestmodule) ? $conf->mytestmodule : null;
		$savadmin = $user->admin;

		// A module of the generic case, with its directory
		$conf->mytestmodule = new stdClass();
		$conf->mytestmodule->dir_output = DOL_DATA_ROOT.'/mytestmodule';
		$conf->mytestmodule->multidir_output = array(1 => DOL_DATA_ROOT.'/mytestmodule');
		$filename = 'export/FA010101.zip';

		// A hook of a module on the context 'main' of the page, answering what the test sets in $answer
		$hook = new class {
			/** @var array<string,mixed> */
			public $results = array();
			/** @var int */
			public $answer = 0;
			/** @var array<string,mixed> */
			public $answerresults = array();
			/**
			 * @param array<string,mixed>	$parameters	Hook parameters
			 * @return int
			 */
			public function checkSecureAccess($parameters)
			{
				$this->results = $this->answerresults;
				return $this->answer;
			}
		};
		$hookmanager = new HookManager($this->savdb);
		$hookmanager->contextarray = array('main');
		$hookmanager->hooks['main']['mytestmodule'] = $hook;
		$hookmanager->hooksSorted['main']['50:mytestmodule'] = $hook;

		// Admin, hook without opinion (0): access allowed as without hook
		$user->admin = 1;
		$result = dol_check_secure_access_document('mytestmodule', $filename, 0, '', '', 'read');
		$this->assertEquals(1, $result['accessallowed'], "Admin, hook returns 0: access allowed:".json_encode($result));

		// Admin, hook replaces the result and refuses access
		$hook->answer = 1;
		$hook->answerresults = array('accessallowed' => 0);
		$result = dol_check_secure_access_document('mytestmodule', $filename, 0, '', '', 'read');
		$this->assertEquals(0, $result['accessallowed'], "Admin, hook returns 1 with accessallowed 0: access refused:".json_encode($result));

		// No permission, hook replaces the result and grants access (behaviour before this change, kept)
		$user->admin = 0;
		$hook->answerresults = array('accessallowed' => 1);
		$result = dol_check_secure_access_document('mytestmodule', $filename, 0, '', '', 'read');
		$this->assertEquals(1, $result['accessallowed'], "No permission, hook returns 1 with accessallowed 1: access allowed:".json_encode($result));

		// No permission, hook replaces the result without saying anything about access: refused as without hook
		$hook->answerresults = array();
		$result = dol_check_secure_access_document('mytestmodule', $filename, 0, '', '', 'read');
		$this->assertEquals(0, $result['accessallowed'], "No permission, hook returns 1 without accessallowed: access refused:".json_encode($result));

		$user->admin = $savadmin;
		$hookmanager = $savhookmanager;
		if ($savconfmodule === null) {
			unset($conf->mytestmodule);
		} else {
			$conf->mytestmodule = $savconfmodule;
		}
	}

	/**
	 * testDolCheckSecureAccessDocumentEntity
	 *
	 * @return void
	 */
	public function testDolCheckSecureAccessDocumentEntity()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// An entity not visible from the entity of the session must be replaced with the entity of the session
		$entitynotvisible = (int) $conf->entity + 1000;

		$filename = 'FA010101/FA010101.pdf';
		$result = dol_check_secure_access_document('facture', $filename, (int) $conf->entity, '', '', 'read');
		$this->assertEquals($conf->invoice->dir_output.'/'.$filename, $result['original_file'], "Check path of '$filename' for the entity of the session");
		$result = dol_check_secure_access_document('facture', $filename, $entitynotvisible, '', '', 'read');
		$this->assertEquals($conf->invoice->dir_output.'/'.$filename, $result['original_file'], "Check path of '$filename' for an entity not visible");

		if (!empty($conf->product->dir_temp)) {
			$filename = 'graph.png';
			$result = dol_check_secure_access_document('graph_product', $filename, $entitynotvisible, '', '', 'read');
			$this->assertEquals($conf->product->multidir_temp[$conf->entity].'/'.$filename, $result['original_file'], "Check path of '$filename' for an entity not visible");
		}
	}

	/**
	 * testDolCheckSecureAccessDocumentAgendaAliases
	 *
	 * The aliases of modulepart used by the REST API for events must use the permissions and the directory of the agenda.
	 *
	 * @return void
	 */
	public function testDolCheckSecureAccessDocumentAgendaAliases()
	{
		global $conf, $user;
		$conf = $this->savconf;
		$user = $this->savuser;

		$savadmin = $user->admin;
		$user->admin = 0;

		if (isModEnabled('agenda')) {
			$savrights = $user->rights->agenda ?? null;
			$filename = '1/1.pdf';

			foreach (array('action', 'event') as $modulepart) {
				$user->rights->agenda = new stdClass();
				$user->rights->agenda->allactions = new stdClass();
				$user->rights->agenda->allactions->read = 1;
				$user->rights->agenda->allactions->create = 1;
				foreach (array('read', 'write') as $mode) {
					$result = dol_check_secure_access_document($modulepart, $filename, $conf->entity, '', '', $mode);
					$this->assertEquals(1, $result['accessallowed'], "Check $mode access allowed to '$modulepart/$filename':".json_encode($result));
					$this->assertEquals($conf->agenda->dir_output.'/'.$filename, $result['original_file']);
				}

				$user->rights->agenda = new stdClass();
				foreach (array('read', 'write') as $mode) {
					$result = dol_check_secure_access_document($modulepart, $filename, $conf->entity, '', '', $mode);
					$this->assertEquals(0, $result['accessallowed'], "Check $mode access denied to '$modulepart/$filename':".json_encode($result));
				}
			}

			// 'agenda' is not an alias here: it stays on the generic case (allowed to admins only, with the hook checkSecureAccess)
			$user->rights->agenda = new stdClass();
			$user->rights->agenda->allactions = new stdClass();
			$user->rights->agenda->allactions->read = 1;
			$result = dol_check_secure_access_document('agenda', $filename, 0, '', '', 'read');
			$this->assertEquals(0, $result['accessallowed'], "Check access denied to 'agenda/$filename' for a non admin:".json_encode($result));
			$user->admin = 1;
			$user->rights->agenda = new stdClass();
			$result = dol_check_secure_access_document('agenda', $filename, 0, '', '', 'read');
			$this->assertEquals(1, $result['accessallowed'], "Check access allowed to 'agenda/$filename' for an admin:".json_encode($result));
			$user->admin = 0;

			$user->rights->agenda = $savrights;
		}

		// A module called like an alias keeps its own directory
		$savconfmodule = isset($conf->event) ? $conf->event : null;
		$conf->event = new stdClass();
		$conf->event->dir_output = DOL_DATA_ROOT.'/event';
		$conf->event->multidir_output = array(1 => DOL_DATA_ROOT.'/event');
		$result = dol_check_secure_access_document('event', 'REF/REF.pdf', 0, '', '', 'read');
		$this->assertEquals(DOL_DATA_ROOT.'/event/REF/REF.pdf', $result['original_file']);
		if ($savconfmodule === null) {
			unset($conf->event);
		} else {
			$conf->event = $savconfmodule;
		}

		$user->admin = $savadmin;
	}

	/**
	 * testDolDirMove
	 *
	 * @return void
	 * @group WindowsWaitingForFix
	 */
	public function testDolDirMove()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// To test a move of empty directory that should work
		$dirsrcpath = $conf->admin->dir_temp.'/directory';
		$dirdestpath = $conf->admin->dir_temp.'/directory2';
		$file = dirname(__FILE__).'/file_import_company_1.csv';
		dol_mkdir($dirsrcpath);
		dol_delete_dir_recursive($dirdestpath, 0, 1);
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move of directory with empty directory');

		// To test a move on existing directory with overwrite
		dol_mkdir($dirsrcpath);
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, "move of directory on existing directory with empty directory");

		// To test a move on existing directory without overwrite
		dol_mkdir($dirsrcpath);
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 0, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertFalse($result, 'move of directory on existing directory without overwrite');

		// To test a move with a file to rename in src directory
		dol_mkdir($dirsrcpath);
		dol_delete_dir_recursive($dirdestpath, 0, 1);
		dol_copy($file, $dirsrcpath.'/directory_file.csv');
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move of directory with file in directory');

		// To test a move without a file to rename in src directory
		dol_mkdir($dirsrcpath);
		dol_delete_dir_recursive($dirdestpath, 0, 1);
		dol_copy($file, $dirsrcpath.'/file.csv');
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move of directory with file without rename needed in directory');

		// To test a move with a directory to rename in src directory
		dol_mkdir($dirsrcpath);
		dol_delete_dir_recursive($dirdestpath, 0, 1);
		dol_mkdir($dirsrcpath.'/directory');
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move of directory with file with rename needed in directory');

		// To test a move without a directory to rename in src directory
		dol_mkdir($dirsrcpath);
		dol_delete_dir_recursive($dirdestpath, 0, 1);
		dol_mkdir($dirsrcpath.'/notorename');
		$result = dol_move_dir($dirsrcpath, $dirdestpath, 1, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertTrue($result, 'move of directory with directory without rename needed in directory');
	}

	/**
	 * dol_move_uploaded_file() returns a translation key when it refuses a file, so the caller can
	 * translate it. The virus branch must return a key alone: a key with the technical message of the
	 * antivirus appended matches no entry of errors.lang and is shown untranslated to the user.
	 *
	 * @return void
	 */
	public function testDolMoveUploadedFileReturnsATranslationKeyOnVirus()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$langs->load("errors");

		// A jpg renamed as a pdf, holding javascript: dolCheckOnFileName() refuses it
		$srcfile = $conf->admin->dir_temp.'/uploadedvirus.tmp';
		dol_copy(dirname(__FILE__).'/file_pdf_with_js.pdf.jpg', $srcfile, '0', 1);

		$destfile = $conf->admin->dir_temp.'/uploadedvirus.pdf';
		dol_delete_file($destfile, 0, 1);

		$result = dol_move_uploaded_file($srcfile, $destfile, 1, 0, 0, 1);
		print __METHOD__." result=".$result."\n";

		$this->assertSame('ErrorFileIsAnInfectedPDFWithJSInside', $result, 'A pdf with js inside must be refused with its own translation key');
		$this->assertNotSame($result, $langs->trans($result), 'The returned code must be a key that can be translated');
		$this->assertFalse(file_exists($destfile), 'The refused file must not have been moved to its destination');

		dol_delete_file($srcfile, 0, 1);
	}

	/**
	 * testDolConvertFile
	 *
	 * @return void
	 */
	public function testDolConvertFile()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// If imagick not installed, you can install it with
		// apt install imagemagick php7.4-imagick
		if (class_exists('Imagick')) {
			$filepdf = dirname(__FILE__).'/imgsvgwithjs.svg';
			$fileimage = $conf->admin->dir_temp.'/testdolconvert.png';

			$result = dol_convert_file($filepdf, 'png', $fileimage, '0'); // Convert first page of PDF into a file _preview.png
			print __METHOD__." result=".$result."\n";
			$this->assertEquals(-4, $result, 'Convert of PDF file '.$filepdf.' into image should have return an error because it is not a real PDF, but this did not happen.');

			$filepdf = dirname(__FILE__).'/file_pdf_with_js.pdf.jpg';
			$result = dol_copy($filepdf, $conf->admin->dir_temp.'/testdolconvert.pdf');

			$fileimage = $conf->admin->dir_temp.'/testdolconvert.png';

			$result = dol_convert_file($filepdf, 'png', $fileimage, '0'); // Convert first page of PDF into a file _preview.png
			print __METHOD__." result=".$result."\n";
			$this->assertEquals(1, $result, 'Failed to convert PDF file into '.$fileimage.', error '.$result);
		} else {
			print __METHOD__." skipped because Imagick is not installed.\n";

			$this->expectNotToPerformAssertions();
		}
	}

	/**
	 * testCompleteFileArrayWithDatabaseInfoIndexesWithTableElement
	 *
	 * @return	void
	 */
	public function testCompleteFileArrayWithDatabaseInfoIndexesWithTableElement()
	{
		global $db;

		require_once DOL_DOCUMENT_ROOT.'/mrp/class/mo.class.php';
		require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmfiles.class.php';

		// deleteEcmFiles(1) removes index rows by table_element: an auto-indexed file must carry it too.
		$object = new Mo($db);
		$object->id = 999999999;
		$object->ref = 'PHPUNITAUTOINDEX';

		$dir = DOL_DATA_ROOT.'/mrp/PHPUNITAUTOINDEX';
		dol_mkdir($dir);
		file_put_contents($dir.'/PHPUNITAUTOINDEX.pdf', 'test');

		$filearray = dol_dir_list($dir, 'files');
		completeFileArrayWithDatabaseInfo($filearray, 'mrp/PHPUNITAUTOINDEX', $object);

		$ecmfile = new EcmFiles($db);
		$result = $ecmfile->fetch(0, '', 'mrp/PHPUNITAUTOINDEX/PHPUNITAUTOINDEX.pdf');
		dol_delete_dir_recursive($dir);

		$this->assertGreaterThan(0, $result, 'auto-indexed file not found in index');
		$this->assertSame('mrp_mo', $ecmfile->src_object_type);
	}
}
