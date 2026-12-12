<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Regression tests for document.php, run in isolated processes without a database.
 * The fixture replaces bootstrap/services; a namespace isolates its doubles from core symbols.
 */
class DocumentDownloadTest extends \PHPUnit\Framework\TestCase
{
	/** @var string Temporary fixture root */
	private $directory;

	/** @return void */
	protected function setUp(): void
	{
		parent::setUp();
		if (!extension_loaded('zip')) {
			$this->markTestSkipped('The ZIP extension is required.');
		}
		$this->directory = sys_get_temp_dir().'/dolibarr-document-test-'.bin2hex(random_bytes(8));
		mkdir($this->directory.'/htdocs/core/lib', 0700, true);
		mkdir($this->directory.'/documents/A', 0700, true);
		mkdir($this->directory.'/documents/B', 0700, true);
		// Only add a namespace/imports; execute the endpoint's actual code in the fixture scope.
		$endpoint = file_get_contents(__DIR__.'/../../htdocs/document.php');
		$endpoint = preg_replace('/^<\?php/', '<?php namespace DolibarrTests\\DocumentDownloadFixture; use ZipArchive; use stdClass;', $endpoint, 1);
		file_put_contents($this->directory.'/htdocs/document.php', $endpoint);
		// Exercise the native document-object resolver with only its user/object services doubled.
		$security = file_get_contents(__DIR__.'/../../htdocs/core/lib/security.lib.php');
		$this->assertSame(1, preg_match('/^function checkUserAccessToDocumentObject\([\s\S]*?^\}/m', $security, $matches));
		$documentaccess = $matches[0];
		$this->assertSame(1, preg_match('/^function fetchObjectOfDocument\([\s\S]*?^\}/m', $security, $matches));
		file_put_contents($this->directory.'/documentaccess.php', '<?php namespace DolibarrTests\\DocumentDownloadFixture; '.$documentaccess.$matches[0]);
		foreach (array('main.inc.php', 'core/lib/files.lib.php', 'core/lib/images.lib.php') as $file) {
			file_put_contents($this->directory.'/htdocs/'.$file, '<?php');
		}
		file_put_contents($this->directory.'/htdocs/main.inc.php', '<?php if ($needlogin && !$user->id) { \\DolibarrTests\\DocumentDownloadFixture\\accessforbidden(); }');
		file_put_contents($this->directory.'/documents/A/report.pdf', 'First document');
		file_put_contents($this->directory.'/documents/B/report.pdf', 'Second document');
	}

	/** @return void */
	protected function tearDown(): void
	{
		if ($this->directory && is_dir($this->directory)) {
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
			foreach ($iterator as $file) {
				if ($file->isDir()) {
					rmdir($file->getPathname());
				} else {
					unlink($file->getPathname());
				}
			}
			rmdir($this->directory);
		}
		parent::tearDown();
	}

	/**
	 * @param array<string,mixed> $options Fixture scenario
	 * @return array<string,mixed> Observed endpoint state and response body
	 */
	private function runDownload($options = array())
	{
		$request = array_replace(array(
			'selection' => array(array('modulepart' => 'propal', 'file' => 'A/report.pdf', 'entity' => 2)),
			'post' => array('action' => 'downloadselected', 'modulepart' => 'propal'),
			'get' => array(),
		), $options);
		file_put_contents($this->directory.'/request.json', json_encode($request));
		$command = escapeshellarg(PHP_BINARY);
		if (php_ini_loaded_file()) {
			$command .= ' -c '.escapeshellarg(php_ini_loaded_file());
		}
		$command .= ' -d display_errors=stderr '.escapeshellarg(__DIR__.'/fixtures/documentdownload.php').' '.escapeshellarg($this->directory);
		$process = proc_open($command, array(0 => array('pipe', 'r'), 1 => array('file', $this->directory.'/response', 'w'), 2 => array('pipe', 'w')), $pipes);
		$this->assertIsResource($process);
		fclose($pipes[0]);
		$errors = stream_get_contents($pipes[2]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $errors);
		$this->assertSame('', $errors);
		$state = json_decode(file_get_contents($this->directory.'/state.json'), true);
		$state['body'] = file_get_contents($this->directory.'/response');
		$this->assertSame(array(), glob($this->directory.'/documents/admin/temp/documentzip_*'));
		return $state;
	}

	/** @return void */
	public function testBatchKeepsEntitiesAndDeduplicatesFilesBeforeHooks()
	{
		$first = array('modulepart' => 'propal', 'file' => 'A/report.pdf', 'entity' => 2);
		$second = array('modulepart' => 'item@external', 'file' => 'B/report.pdf', 'entity' => 2);
		$state = $this->runDownload(array('selection' => array($first, $second, $first)));
		$this->assertSame(200, $state['status']);
		$this->assertSame(array('A/report.pdf', 'B/report.pdf'), array_column($state['hooks'], 'original_file'));
		$this->assertSame(array(2, 2), array_column($state['hooks'], 'entity'));
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($this->directory.'/response'));
		$this->assertSame(2, $zip->numFiles);
		$this->assertSame('First document', $zip->getFromName('report.pdf'));
		$this->assertSame('Second document', $zip->getFromName('report-2.pdf'));
		$zip->close();
	}

	/** @return void */
	public function testPreviousVersionKeepsNativeNameTypeAndObjectAccess()
	{
		mkdir($this->directory.'/documents/A/.versions', 0700, true);
		$file = 'A/.versions/report.pdf.v1700000000';
		file_put_contents($this->directory.'/documents/'.$file, 'Previous document');
		foreach (array(false, true) as $batch) {
			$state = $this->runDownload(array(
				'selection' => array(array('modulepart' => 'propal', 'file' => $file, 'entity' => 2)),
				'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'propal', 'file' => $file, 'entity' => 2),
			));
			$this->assertSame(200, $state['status']);
			$this->assertSame(array('A/.versions/report.pdf'), $state['mimetypepaths']);
			$this->assertSame('A', $state['secureref']);
			$this->assertSame('A', $state['objectchecks'][0]['ref']);
			if ($batch) {
				$zip = new ZipArchive();
				$this->assertTrue($zip->open($this->directory.'/response'));
				$this->assertSame('Previous document', $zip->getFromName('report (2023-11-14 2213).pdf'));
				$zip->close();
			} else {
				$this->assertSame('Previous document', $state['body']);
			}
		}
	}

	/** @return void */
	public function testObjectAndEntityRestrictionsApplyBeforeAnyHook()
	{
		foreach (array(array('denyref' => 'B'), array('missingref' => 'B'), array('denymodule' => true), array('allowedentity' => 1)) as $restriction) {
			$state = $this->runDownload(array_merge($restriction, array('selection' => array(
				array('modulepart' => 'propal', 'file' => 'A/report.pdf', 'entity' => 2),
				array('modulepart' => 'propal', 'file' => 'B/report.pdf', 'entity' => 2),
			))));
			$this->assertSame(403, $state['status']);
			$this->assertSame(array(), $state['hooks']);
			$this->assertSame('Forbidden', $state['body']);
		}
	}

	/** @return void */
	public function testHookCanRefuseSingleAndBatchDownload()
	{
		foreach (array(false, true) as $batch) {
			$state = $this->runDownload(array(
				'denyhook' => true,
				'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'propal', 'file' => 'A/report.pdf'),
			));
			$this->assertSame(403, $state['status']);
			$this->assertStringContainsString('ErrorDownloadDocumentHooks', $state['body']);
			$this->assertCount(1, $state['hooks']);
			$this->assertSame(array(), $state['triggers']);
		}
	}

	/** @return void */
	public function testInvoiceDownloadRegeneratesBeforeArchivingAndTriggersOnce()
	{
		$file = array('modulepart' => 'facture', 'file' => 'A/report.pdf', 'entity' => 2);
		$state = $this->runDownload(array('selection' => array($file, $file)));
		$this->assertSame(array('DOC_DOWNLOAD'), $state['triggers']);
		$this->assertSame(1, $state['regenerations']);
		$this->assertSame(1, $state['counterupdates']);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($this->directory.'/response'));
		$this->assertSame('DUPLICATA', $zip->getFromName('report.pdf'));
		$zip->close();
	}

	/** @return void */
	public function testSingleDownloadPreservesHookAndInvoiceHandling()
	{
		$state = $this->runDownload(array('post' => array('modulepart' => 'facture', 'file' => 'A/report.pdf', 'forcedownload' => 1)));
		$this->assertSame('DUPLICATA', $state['body']);
		$this->assertSame(array('DOC_DOWNLOAD'), $state['triggers']);
		$this->assertCount(1, $state['hooks']);
	}

	/** @return void */
	public function testInvoiceRegenerationUsesNativeModulesAndLanguage()
	{
		$scenarios = array(
			array('modules' => array(), 'expectedlang' => null),
			array('modules' => array('blockedlog'), 'expectedlang' => 'en_US'),
			array('modules' => array('blockedlogcert'), 'multilang' => true, 'thirdpartylang' => 'fr_FR', 'expectedlang' => 'fr_FR'),
			array('modules' => array('blockedlog'), 'multilang' => true, 'thirdpartylang' => '', 'expectedlang' => 'en_US'),
			array('modules' => array('blockedlog'), 'multilang' => true, 'thirdpartylang' => 'fr_FR', 'lang' => 'de_DE', 'expectedlang' => 'de_DE'),
		);
		foreach (array(false, true) as $batch) {
			foreach ($scenarios as $scenario) {
				file_put_contents($this->directory.'/documents/A/report.pdf', 'First document');
				$state = $this->runDownload(array_merge($scenario, array(
					'selection' => $batch ? array(array('modulepart' => 'facture', 'file' => 'A/report.pdf', 'entity' => 2)) : null,
					'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'facture', 'file' => 'A/report.pdf', 'lang' => isset($scenario['lang']) ? $scenario['lang'] : ''),
				)));
				$this->assertSame(200, $state['status']);
				$this->assertSame($scenario['expectedlang'] === null ? 0 : 1, $state['regenerations']);
				$this->assertSame($scenario['expectedlang'], isset($state['regenerationlang']) ? $state['regenerationlang'] : null);
				$this->assertSame(1, $state['counterupdates']);
				$this->assertSame(array('DOC_DOWNLOAD'), $state['triggers']);
			}
		}
	}

	/** @return void */
	public function testMalformedSelectionIsRejectedWithoutWarnings()
	{
		foreach (array(array('file' => array()), array('file' => 'A/report.pdf', 'modulepart' => array()), array('file' => 'A/report.pdf', 'entity' => '2')) as $selection) {
			$state = $this->runDownload(array('selection' => array($selection)));
			$this->assertSame(400, $state['status']);
			$this->assertSame(array(), $state['hooks']);
		}
	}

	/** @return void */
	public function testBatchCannotUsePublicLoginOrCsrfExemptions()
	{
		foreach (array(array('hashp' => 'publickey'), array('modulepart' => 'medias')) as $get) {
			$state = $this->runDownload(array('get' => $get, 'anonymous' => true));
			$this->assertFalse($state['nologin']);
			$this->assertFalse($state['nocsrfcheck']);
			$this->assertSame(403, $state['status']);
			$this->assertSame(array(), $state['hooks']);
		}
		$state = $this->runDownload(array(
			'get' => array('modulepart' => 'medias', 'action' => ' downloadselected '),
			'anonymous' => true,
		));
		$this->assertFalse($state['nologin']);
		$this->assertFalse($state['nocsrfcheck']);
		$this->assertSame(403, $state['status']);
	}

	/** @return void */
	public function testEmptyPublicHashKeepsAuthenticationRequired()
	{
		foreach (array('', '!!!', 'public!key', 'shared', array('publickey')) as $hash) {
			$state = $this->runDownload(array('selection' => null, 'post' => array(), 'get' => array('hashp' => $hash), 'anonymous' => true));
			$this->assertFalse($state['nologin']);
			$this->assertFalse($state['nocsrfcheck']);
			$this->assertSame(403, $state['status']);
		}
	}

	/** @return void */
	public function testPathsAreNormalizedBeforeObjectAccessForSingleAndBatch()
	{
		foreach (array('A/./report.pdf', 'A//report.pdf') as $file) {
			foreach (array(false, true) as $batch) {
				$state = $this->runDownload(array(
					'selection' => $batch ? array(array('modulepart' => 'propal', 'file' => $file, 'entity' => 2)) : null,
					'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'propal', 'file' => $file),
				));
				$this->assertSame(200, $state['status']);
				$this->assertSame('A', $state['secureref']);
				$this->assertSame('A', $state['objectchecks'][0]['ref']);
				$this->assertSame('A/report.pdf', $state['hooks'][0]['original_file']);
				$state = $this->runDownload(array(
					'selection' => $batch ? array(array('modulepart' => 'propal', 'file' => $file, 'entity' => 2)) : null,
					'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'propal', 'file' => $file),
					'denyref' => 'A',
				));
				$this->assertSame(403, $state['status']);
				$this->assertSame(array(), $state['hooks']);
			}
		}
	}

	/** @return void */
	public function testBatchRequiresPost()
	{
		$state = $this->runDownload(array('method' => 'GET'));
		$this->assertSame(405, $state['status']);
		$this->assertSame(array(), $state['hooks']);
	}

	/** @return void */
	public function testPublicMediaKeepsNativeAccessWithoutRequiringAnObject()
	{
		foreach (array(false, true) as $denymodule) {
			$state = $this->runDownload(array(
				'selection' => null,
				'post' => array(),
				'get' => array('modulepart' => 'medias', 'file' => 'A/report.pdf', 'entity' => 2),
				'anonymous' => true,
				'missingref' => 'A',
				'denymodule' => $denymodule,
			));
			$this->assertTrue($state['nologin']);
			$this->assertTrue($state['nocsrfcheck']);
			$this->assertSame($denymodule ? 403 : 200, $state['status']);
			$this->assertSame($denymodule ? 'Forbidden' : 'First document', $state['body']);
			$this->assertCount($denymodule ? 0 : 1, $state['hooks']);
		}
	}

	/** @return void */
	public function testBatchMediaParameterCannotBypassObjectRestrictions()
	{
		$state = $this->runDownload(array('get' => array('modulepart' => 'medias'), 'missingref' => 'A'));
		$this->assertFalse($state['nologin']);
		$this->assertFalse($state['nocsrfcheck']);
		$this->assertSame(403, $state['status']);
		$this->assertSame(array(), $state['hooks']);
	}

	/** @return void */
	public function testSystemToolsKeepsNativeAdminAccessForSingleAndBatchDownloads()
	{
		foreach (array(false, true) as $batch) {
			foreach (array(false, true) as $admin) {
				foreach (array(false, true) as $denymodule) {
					$state = $this->runDownload(array(
						'selection' => $batch ? array(array('modulepart' => 'systemtools', 'file' => 'A/report.pdf', 'entity' => 2)) : null,
						'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'systemtools', 'file' => 'A/report.pdf'),
						'missingref' => 'A',
						'admin' => $admin,
						'denymodule' => $denymodule,
					));
					$allowed = $admin && !$denymodule;
					$this->assertSame($allowed ? 200 : 403, $state['status']);
					$this->assertCount($allowed ? 1 : 0, $state['hooks']);
					if ($allowed && $batch) {
						$zip = new ZipArchive();
						$this->assertTrue($zip->open($this->directory.'/response'));
						$this->assertSame('First document', $zip->getFromName('report.pdf'));
						$zip->close();
					} else {
						$this->assertSame($allowed ? 'First document' : 'Forbidden', $state['body']);
					}
				}
			}
		}
	}


	/** @return void */
	public function testSingleDownloadRejectsExecutableMimeOverrides()
	{
		foreach (array('text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'TEXT/HTML', 'text/plain') as $type) {
			$state = $this->runDownload(array('post' => array('modulepart' => 'propal', 'file' => 'A/report.pdf', 'type' => $type)));
			$this->assertSame('First document', $state['body']);
			$this->assertSame($type === 'text/plain' ? $type : 'application/pdf', $state['type']);
		}
	}

	/** @return void */
	public function testDocumentHooksAreInitializedBeforeAccessChecks()
	{
		foreach (array(false, true) as $batch) {
			$state = $this->runDownload(array(
				'selection' => $batch ? array(array('modulepart' => 'propal', 'file' => 'A/report.pdf', 'entity' => 2), array('modulepart' => 'propal', 'file' => 'B/report.pdf', 'entity' => 2)) : null,
				'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'propal', 'file' => 'A/report.pdf'),
				'requirecontext' => true,
			));
			$this->assertSame(200, $state['status']);
			$this->assertSame(array(array('document')), $state['contexts']);
			$this->assertCount($batch ? 2 : 1, $state['hooks']);
		}
	}

	/** @return void */
	public function testNonObjectDocumentKeepsNativeModulePermission()
	{
		foreach (array(false, true) as $batch) {
			foreach (array(false, true) as $denymodule) {
				$state = $this->runDownload(array(
					'selection' => $batch ? array(array('modulepart' => 'userphoto', 'file' => 'A/report.pdf', 'entity' => 2)) : null,
					'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => 'userphoto', 'file' => 'A/report.pdf'),
					'missingref' => 'A',
					'denymodule' => $denymodule,
				));
				$this->assertSame($denymodule ? 403 : 200, $state['status']);
				$this->assertCount($denymodule ? 0 : 1, $state['hooks']);
			}
		}
	}

	/** @return void */
	public function testNativeDocumentAccessUsesAliasesAndProjectDirectories()
	{
		mkdir($this->directory.'/documents/A/tasks');
		file_put_contents($this->directory.'/documents/A/tasks/report.pdf', 'Task document');
		foreach (array('supplier_invoice' => 'A/report.pdf', 'project_task' => 'A/tasks/report.pdf') as $modulepart => $file) {
			foreach (array(false, true) as $batch) {
				foreach (array('', 'A') as $denyref) {
					$state = $this->runDownload(array(
						'selection' => $batch ? array(array('modulepart' => $modulepart, 'file' => $file, 'entity' => 2)) : null,
						'post' => array('action' => $batch ? 'downloadselected' : '', 'modulepart' => $modulepart, 'file' => $file),
						'denyref' => $denyref,
					));
					$this->assertSame($denyref ? 403 : 200, $state['status']);
					$this->assertCount($denyref ? 0 : 1, $state['hooks']);
					$this->assertSame(array(array(
						'features' => array($modulepart === 'supplier_invoice' ? 'fournisseur' : 'project'),
						'ref' => 'A',
						'table' => $modulepart === 'supplier_invoice' ? 'facture_fourn' : '',
						'feature2' => $modulepart === 'supplier_invoice' ? 'facture' : '',
					)), $state['objectchecks']);
				}
			}
		}
	}
}
