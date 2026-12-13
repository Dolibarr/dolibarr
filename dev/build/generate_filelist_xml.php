#!/usr/bin/env php
<?php
/* Copyright (C) 2015-2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2024		Frédéric France			<frederic.france@free.fr>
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
 */

/**
 *      \file       dev/build/generate_filelist_xml.php
 *		\ingroup    dev
 * 		\brief      This script create a xml checksum file
 */

if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');	// Do not create database handler $db
}
define('NOREQUIREVIRTUALURL', 1);

$sapi_type = php_sapi_name();
$script_file = basename(__FILE__);
$path = dirname(__FILE__).'/';

// Test if batch mode
if (substr($sapi_type, 0, 3) == 'cgi') {
	echo "Error: You are using PHP for CGI. To execute ".$script_file." from command line, you must use PHP for CLI mode.\n";
	exit(1);
}

define('DOL_DOCUMENT_ROOT', dirname(dirname($path)).'/htdocs');

//$algo = 'md5';		// Old algorithm
$algo = 'sha256';

require_once $path."../../htdocs/master.inc.php";
require_once DOL_DOCUMENT_ROOT."/core/lib/files.lib.php";

// Load the version and the scope of files of the certification module blockedlogcert (only if the directory exists)
$releaseblockedlogcert = '';
$arrayofunalterablefilescert = array();
if (is_dir(DOL_DOCUMENT_ROOT."/blockedlogcert")) {
	require_once DOL_DOCUMENT_ROOT."/blockedlogcert/versionmod.inc.php";
	$releaseblockedlogcert = BLOCKEDLOGCERT_VERSION;
	/** @var array<array{dir:string,file:string,regextoinclude?:string,regextoexclude?:string}> $arrayofunalterablefiles */
	$arrayofunalterablefilescert = $arrayofunalterablefiles;
}

// Load the scope of files of the unalterable log module blockedlog
require_once DOL_DOCUMENT_ROOT."/blockedlog/versionmod.inc.php";
/** @var array<array{dir:string,file:string,regextoinclude?:string,regextoexclude?:string}> $arrayofunalterablefiles */


/**
 * Build the signature of a scope of unalterable files and write the XML section and its checksum into the output file.
 * Nothing is written when $release is empty (checklock context), only the signature is returned.
 *
 * @param	resource	$fp				Handle of the output XML file (value may be empty when $release is empty)
 * @param	string		$sectionname	Name of the section, for example 'dolibarr_unalterable_files' or 'dolibarr_unalterable_files_cert'
 * @param	string		$version		Version of the module of the scope
 * @param	array<array{dir:string,file:string,regextoinclude?:string,regextoexclude?:string}>	$arrayofentries	Array of dir/files to include in the section
 * @param	string		$algo			Algorithm used for the signature
 * @param	string		$release		Release string, empty when we are in a checklock context
 * @return	array{hash:string,nb:int}	Array with the signature of the scope and the number of files into the scope
 */
function buildSignatureOfScope($fp, $sectionname, $version, $arrayofentries, $algo, $release)
{
	$checksumconcat = array();
	$needtoclose = 0;

	if ($release && $version) {
		fputs($fp, '<'.$sectionname.' version="'.$version.'">'."\n");
	}

	// Array of dir/files to include in the section
	foreach ($arrayofentries as $entry) {
		if ($entry['file'] == 'all') {
			$regextoinclude = $entry['regextoinclude'] ?? null;
			$regextoexclude = $entry['regextoexclude'] ?? null;
			$files = dol_dir_list($entry['dir'], 'files', 1, $regextoinclude, $regextoexclude, 'fullname');
			$dir = '';

			foreach ($files as $filetmp) {
				$file = $filetmp['fullname'];
				$newdir = str_replace(DOL_DOCUMENT_ROOT, '', dirname($file));
				$newdir = str_replace(dirname(__FILE__).'/../../htdocs', '', $newdir);
				$newdir = str_replace(dirname(dirname(dirname(__FILE__))).'/htdocs', '', $newdir);

				if ($newdir != $dir) {
					if ($needtoclose) {
						if ($release) {
							fputs($fp, '  </dir>'."\n");
						}
						$needtoclose = 0;
					}
					if ($release) {
						fputs($fp, '  <dir name="'.$newdir.'">'."\n");
					}
					$dir = $newdir;
					$needtoclose = 1;
				}
				if (filetype($file) == "file") {
					$hashoffile = hash_file($algo, $file);
					$checksumconcat[] = $hashoffile;
					if ($release) {
						fputs($fp, '    <'.$algo.'file name="'.basename($file).'" size="'.filesize($file).'">'.$hashoffile.'</'.$algo.'file>'."\n");
					}
				}
			}
			if ($needtoclose) {
				if ($release) {
					fputs($fp, '  </dir>'."\n");
				}
				$needtoclose = 0;
			}
		} else {
			$file = $entry['dir'].'/'.$entry['file'];
			$dir = '';
			$newdir = str_replace(DOL_DOCUMENT_ROOT, '', dirname($file));
			$newdir = str_replace(dirname(__FILE__).'/../../htdocs', '', $newdir);
			$newdir = str_replace(dirname(dirname(dirname(__FILE__))).'/htdocs', '', $newdir);

			if (!file_exists($file)) {
				print "Error file ".$file." does not exists.";
				exit(1);
			}
			if ($newdir != $dir) {
				if ($needtoclose) {
					if ($release) {
						fputs($fp, '  </dir>'."\n");
					}
					$needtoclose = 0;
				}
				if ($release) {
					fputs($fp, '  <dir name="'.$newdir.'">'."\n");
				}
				$dir = $newdir;
				$needtoclose = 1;
			}
			if (filetype($file) == "file") {
				$hashoffile = hash_file($algo, $file);
				$checksumconcat[] = $hashoffile;
				if ($release) {
					fputs($fp, '    <'.$algo.'file name="'.basename($file).'" size="'.filesize($file).'">'.$hashoffile.'</'.$algo.'file>'."\n");
				}
			}
			if ($needtoclose) {
				if ($release) {
					fputs($fp, '  </dir>'."\n");
				}
				$needtoclose = 0;
			}
		}
	}

	asort($checksumconcat); // Sort list of checksum

	$hashofscope = hash($algo, join(',', $checksumconcat));

	if ($release) {
		fputs($fp, '</'.$sectionname.'>'."\n");

		fputs($fp, '<'.$sectionname.'_checksum>'."\n");
		fputs($fp, $hashofscope."\n");
		fputs($fp, '</'.$sectionname.'_checksum>'."\n\n");
	}

	return array('hash' => $hashofscope, 'nb' => count($checksumconcat));
}


/*
 * Main
 */

$includecustom = 0;
$includeconstants = array();
$buildzip = 0;
$release = '';
$checklock = '';
$checksource = '';

print '***** '.$script_file.' *****'."\n";

if (empty($argv[1])) {
	print "Usage:   ".$script_file." release=auto[-mybuild]|x.y.z[-mybuild] [includecustom=1] [includeconstant=CC:MY_CONF_NAME:value] [buildzip=1]\n";
	print "Usage:   ".$script_file." checklock=auto[-mybuild]|x.y.z[-mybuild] name_of_locked_scope\n";
	print "\n";
	print "Example: ".$script_file." release=6.0.0 includecustom=1 includeconstant=ES:CONST_XX_IS_ON includeconstant=all:MAILING_NO_USING_PHPMAIL:1\n";
	print "Example: ".$script_file." checklock=auto unalterable_files_cert\n";
	print "\n";
	print "Generate the XML filelist-x.y.z[-mybuild].xml with the signature of files. ";
	print "The XML always includes the following sections:\n";
	print "- dolibarr_htdocs_dir\n";
	print "- dolibarr_scripts_dir\n";
	print "- dolibarr_unalterable_files (only files inside the scope of the unalterable module)\n";
	print "- dolibarr_unalterable_files_cert (only files inside the scope of the certification module, only if the directory exists)\n";
	print "and if a specific setup/parameter need to be included into the signature:\n";
	print "- dolibarr_constants\n";
	print "\n";
	print "If used with the parameter 'checklock' 'unalterable_files_cert', it will validate that the signature generated is the same than the one for scope 'unalterable_files_cert' found into dev/lockedfiles.txt\n";
	print "\n";
	exit(1);
}


// We can defined here a list of scopes that need a dedicated signature
$arrayoflockedscopes = array(
	'unalterable_files' => DOL_VERSION				// The scope for the unalterable log module blockedlog
);
if ($releaseblockedlogcert) {
	$arrayoflockedscopes['unalterable_files_cert'] = $releaseblockedlogcert;		// The scope for the French Loi Finance and certification (module blockedlogcert)
}


$argc = count($argv);	// $argc and $argv are defined in CLI mode only ($argv is tested above)
$i = 0;
$result = array();
while ($i < $argc) {
	if (!empty($argv[$i])) {
		parse_str($argv[$i], $result);	// set all params $release, $includecustom, $includeconstant, $buildzip ...
	}
	if (!empty($result["release"])) {
		$release = $result["release"];
	}
	if (!empty($result["checklock"])) {
		$checklock = $result["checklock"];
	}
	if (!empty($result["includecustom"])) {
		$includecustom = $result["includecustom"];
	}
	if (preg_match('/unalterable_files_cert/', strval($argv[$i]))) {
		$checksource = 'unalterable_files_cert';
	} elseif (preg_match('/unalterable_files/', strval($argv[$i]))) {
		$checksource = 'unalterable_files';
	}
	if (preg_match('/includeconstant=/', strval($argv[$i]))) {
		$tmp = explode(':', $result['includeconstant'], 3);			// $includeconstant has been set with previous parse_str()
		if (count($tmp) != 3) {
			print "Error: Bad parameter includeconstant=".$result['includeconstant'] ."\n";
			exit(1);
		}
		$includeconstants[$tmp[0]][$tmp[1]] = $tmp[2];
	}
	if (!empty($result["buildzip"])) {
		$buildzip = $result["buildzip"];
	}
	$i++;
}

if (empty($release) && empty($checklock)) {
	print "Error: Missing release or checklock parameter\n";
	print "Usage: ".$script_file." release=auto[-mybuild]|x.y.z[-mybuild] [includecustom=1] [includeconstant=CC:MY_CONF_NAME:value]\n";
	print "Usage: ".$script_file." checklock=auto[-mybuild]|x.y.z[-mybuild] unalterable_files_cert\n";
	print "\n";
	exit(2);
}

$savrelease = $release;

// If $release is auto, we take current version
$tmpver = explode('-', $release, 2);
if ($tmpver[0] == 'auto') {
	$release = DOL_VERSION;
	if (!empty($tmpver[1])) {
		$release .= '-'.$tmpver[1];
	}
}
$releaseblockedlog = DOL_VERSION;


// If $checklock is auto, we take current version to read checklock file
$tmpver = explode('-', $checklock, 2);
if ($tmpver[0] == 'auto') {
	$checklock = DOL_VERSION;
	foreach ($arrayoflockedscopes as $lockedscope => $versionlocked) {
		if ($checksource == $lockedscope) {
			$checklock = $versionlocked;
			break;
		}
	}
	if (!empty($tmpver[1]) && $tmpver[0] == 'auto') {
		$checklock .= '-'.$tmpver[1];
	}
}

$checklockmajorversion = '';
if ($checklock) {
	$checklockmajorversion = preg_replace('/-.*$/', '', $checklock);
	$checklockmajorversion = preg_replace('/\..*/', '', $checklockmajorversion);
	$checklockmajorversion .= '.0.0';
}

if ($release) {
	if (empty($includecustom)) {
		$tmpverbis = explode('-', $release, 2);
		if (empty($tmpverbis[1])) {
			if (DOL_VERSION != $tmpverbis[0] && $savrelease != 'auto') {
				print 'Error:  When parameter "includecustom" is not set and there is no suffix in release parameter, version declared into filefunc.in.php ('.DOL_VERSION.') must be exactly the same value than "release" parameter ('.$tmpverbis[0].')'."\n";
				print "Usage:  ".$script_file." release=auto[-mybuild]|x.y.z[-mybuild] [includecustom=1] [includeconstant=CC:MY_CONF_NAME:value]\n";
				print "\n";
				exit(3);
			}
		} else {
			$tmpverter = explode('-', DOL_VERSION, 2);
			if ($tmpverter[0] != $tmpverbis[0]) {
				print 'Error:  When parameter "includecustom" is not set, version declared into filefunc.in.php ('.DOL_VERSION.') must have value without prefix ('.$tmpverter[0].') that is exact same value than "release" parameter ('.$tmpverbis[0].')'."\n";
				print "Usage:  ".$script_file." release=auto[-mybuild]|x.y.z[-mybuild] [includecustom=1] [includeconstant=CC:MY_CONF_NAME:value]\n";
				print "\n";
				exit(4);
			}
		}
	} else {
		if (!preg_match('/'.preg_quote(DOL_VERSION, '/').'-/', $release)) {
			print 'Error:  When parameter "includecustom" is set, version declared into filefunc.inc.php ('.DOL_VERSION.') must be used with a suffix into "release" parameter (ex: '.DOL_VERSION.'-mydistrib).'."\n";
			print "Usage:  ".$script_file." release=auto[-mybuild]|x.y.z[-mybuild] [includecustom=1] [includeconstant=CC:MY_CONF_NAME:value]\n";
			print "\n";
			exit(5);
		}
	}
}

if ($checklock && empty($checksource)) {
	print 'Error:  When action "checklock" is set, second parameter must be the scope family to check, for example "unalterable_files_cert"'."\n";
	print "Usage:  ".$script_file." checklock=auto[-mybuild]|x.y.z[-mybuild] unalterable_files_cert\n";
	print "\n";
	exit(6);
}

if ($release) {
	print "Working on files into           : ".DOL_DOCUMENT_ROOT."\n";
	print "Version of target release       : ".$release."\n";
	print "Version of blockedlog module    : ".$releaseblockedlog."\n";
	if ($releaseblockedlogcert) {
		print "Version of blockedlogcert module: ".$releaseblockedlogcert."\n";
	}
	print "Algo                            : ".$algo."\n";
	print "Include custom dir in signature : ".(empty($includecustom) ? 'no' : 'yes')."\n";
	print "Include constants in signature  : ".(empty($includeconstants) ? 'none' : '');
	foreach ($includeconstants as $countrycode => $tmp) {
		foreach ($tmp as $constname => $constvalue) {
			print $constname.'='.$constvalue." ";
		}
	}
	print "\n";
	print "\n";
}
if ($checklock) {
	print "Working on files into               : ".DOL_DOCUMENT_ROOT."\n";
	print "Version of running Dolibarr         : ".DOL_VERSION."\n";
	print "Version to check in lockedfiles.txt : ".$checklockmajorversion."\n";		// For example 2.0.0
	print "Scope name to check                 : ".$checksource."\n";				// For example unalterable_files
}

if ($release) {
	//$outputfile=dirname(__FILE__).'/../htdocs/install/filelist-'.$release.'.xml';
	$outputdir = dirname(dirname(dirname(__FILE__))).'/htdocs/install';
	print 'Delete current files '.$outputdir.'/filelist*.xml*'."\n";
	dol_delete_file($outputdir.'/filelist*.xml*', 0, 1, 1);
}


$needtoclose = 0;
$fp = null;		// Will be the handle of the output file when $release is set


// Build the XML file
if ($release) {
	$checksumconcat = array();

	$outputfile = $outputdir.'/filelist-'.$release.'.xml';
	$fp = fopen($outputfile, 'w');
	if (empty($fp)) {
		print 'Failed to open file '.$outputfile."\n";
		exit(7);
	}

	$gitcommit = 'seetag';
	$branchname = preg_replace('/^(\d+\.\d+)\..*$/', '\1', $release);	// Keep only x.y into x.y.z
	$fileforgit = dirname(dirname(dirname(__FILE__))).'/.git/refs/heads/'.$branchname;
	print "Try to get last commit ID from file ".$fileforgit."\n";
	$fileforgitcontent = '';
	if (file_exists($fileforgit)) {
		$fileforgitcontent = file_get_contents($fileforgit);
	}
	if (empty($fileforgitcontent)) {
		print "Can't get the last commit ID (are you on the branch for the release branch name ".$branchname." ?). We will use an empty value for gitcommit.\n";
	}
	$gitcommit = trim($fileforgitcontent);

	fputs($fp, '<?xml version="1.0" encoding="UTF-8" ?>'."\n");
	fputs($fp, '<checksum_list version="'.$release.'" date="'.dol_print_date(dol_now(), 'dayhourrfc').'" generator="'.$script_file.'" algo="'.$algo.'" gitcommit="'.$gitcommit.'">'."\n");

	foreach ($includeconstants as $countrycode => $tmp) {
		fputs($fp, '<dolibarr_constants country="'.$countrycode.'">'."\n");
		foreach ($tmp as $constname => $constvalue) {
			$valueforchecksum = (empty($constvalue) ? '0' : $constvalue);
			$checksumconcat[] = $valueforchecksum;
			fputs($fp, '    <constant name="'.$constname.'">'.$valueforchecksum.'</constant>'."\n");
		}
		fputs($fp, '</dolibarr_constants>'."\n\n");
	}

	fputs($fp, '<dolibarr_htdocs_dir includecustom="'.$includecustom.'">'."\n");

	// Define qualified files (must be same than into generate_filelist_xml.php and in api_setup.class.php)
	$regextoinclude = '\.(php|php3|php4|php5|phtml|phps|phar|inc|css|scss|html|xml|js|json|tpl|jpg|jpeg|png|gif|ico|sql|lang|txt|yml|bak|md|mp3|mp4|wav|mkv|z|gz|zip|rar|tar|less|svg|eot|woff|woff2|ttf|manifest)$';
	$regextoexclude = '('.($includecustom ? '' : 'custom|').'documents|escpos-php\/doc|escpos-php\/example|escpos-php\/test|conf|install\/doctemplates|install\/mysql\/migration|install\/filelist.*|dejavu-fonts-ttf-.*|public\/test|sabre\/sabre\/.*\/tests|Shared\/PCLZip|nusoap\/lib\/Mail|php\/test|geoip\/sample.*\.php|ckeditor\/samples|ckeditor\/adapters)$';  // Exclude dirs

	//$files = dol_dir_list(DOL_DOCUMENT_ROOT, 'files', 1, $regextoinclude, $regextoexclude, 'type_fullname');
	$files = dol_dir_list(DOL_DOCUMENT_ROOT, 'files', 1, $regextoinclude, $regextoexclude, 'fullname');

	$dir = '';
	foreach ($files as $filetmp) {
		$file = $filetmp['fullname'];
		//$newdir = str_replace(dirname(__FILE__).'/../htdocs', '', dirname($file));
		$newdir = str_replace(DOL_DOCUMENT_ROOT, '', dirname($file));
		if ($newdir != $dir) {
			if ($needtoclose) {
				fputs($fp, '  </dir>'."\n");
				$needtoclose = 0;
			}
			fputs($fp, '  <dir name="'.$newdir.'">'."\n");
			$dir = $newdir;
			$needtoclose = 1;
		}
		if (filetype($file) == "file") {
			$hashoffile = hash_file($algo, $file);
			$checksumconcat[] = $hashoffile;
			fputs($fp, '    <'.$algo.'file name="'.basename($file).'" size="'.filesize($file).'">'.$hashoffile.'</'.$algo.'file>'."\n");
		}
	}
	if ($needtoclose) {
		fputs($fp, '  </dir>'."\n");
		$needtoclose = 0;
	}
	fputs($fp, '</dolibarr_htdocs_dir>'."\n");

	asort($checksumconcat); // Sort list of checksum
	$hashhtdocsdir = hash($algo, join(',', $checksumconcat));

	fputs($fp, '<dolibarr_htdocs_dir_checksum>'."\n");
	fputs($fp, $hashhtdocsdir."\n");
	fputs($fp, '</dolibarr_htdocs_dir_checksum>'."\n\n");


	// Add the checksum for the part in scripts

	$checksumconcat = array();

	fputs($fp, '<dolibarr_scripts_dir version="'.$release.'">'."\n");

	$regextoinclude = '\.(php|css|html|js|json|tpl|jpg|png|gif|sql|lang)$';
	$regextoexclude = '(custom|documents|conf|install)$';  // Exclude dirs
	$files = dol_dir_list(dirname(__FILE__).'/../../scripts/', 'files', 1, $regextoinclude, $regextoexclude, 'fullname');
	$dir = '';

	foreach ($files as $filetmp) {
		$file = $filetmp['fullname'];
		$newdir = str_replace(DOL_DOCUMENT_ROOT, '', dirname($file));
		$newdir = str_replace(dirname(__FILE__).'/../../scripts', '', $newdir);
		if ($newdir != $dir) {
			if ($needtoclose) {
				fputs($fp, '  </dir>'."\n");
				$needtoclose = 0;
			}
			fputs($fp, '  <dir name="'.$newdir.'">'."\n");
			$dir = $newdir;
			$needtoclose = 1;
		}
		if (filetype($file) == "file") {
			$hashoffile = hash_file($algo, $file);
			$checksumconcat[] = $hashoffile;
			fputs($fp, '    <'.$algo.'file name="'.basename($file).'" size="'.filesize($file).'">'.$hashoffile.'</'.$algo.'file>'."\n");
		}
	}
	if ($needtoclose) {
		fputs($fp, '  </dir>'."\n");
		$needtoclose = 0;
	}
	fputs($fp, '</dolibarr_scripts_dir>'."\n");

	asort($checksumconcat); // Sort list of checksum
	$hashscriptsdir = hash($algo, join(',', $checksumconcat));

	fputs($fp, '<dolibarr_scripts_dir_checksum>'."\n");
	fputs($fp, $hashscriptsdir."\n");
	fputs($fp, '</dolibarr_scripts_dir_checksum>'."\n\n");
}



// Add the checksum for the files into the scope of the unalterable system (record, read, export)

$arrayofscopestogenerate = array();
if ($release || $checksource == 'unalterable_files') {
	$arrayofscopestogenerate['unalterable_files'] = array('version' => $releaseblockedlog, 'arrayofentries' => $arrayofunalterablefiles);
}
if ($releaseblockedlogcert && ($release || $checksource == 'unalterable_files_cert')) {
	$arrayofscopestogenerate['unalterable_files_cert'] = array('version' => $releaseblockedlogcert, 'arrayofentries' => $arrayofunalterablefilescert);
}

$hashofscope = array();
$nboffilesinscope = array();
foreach ($arrayofscopestogenerate as $scope => $val) {
	$resultofscope = buildSignatureOfScope($fp, 'dolibarr_'.$scope, $val['version'], $val['arrayofentries'], $algo, $release);
	$hashofscope[$scope] = $resultofscope['hash'];
	$nboffilesinscope[$scope] = $resultofscope['nb'];
}

if ($release) {
	// End of file

	fputs($fp, '</checksum_list>'."\n");
	fclose($fp);
}

print "\n";

if ($release) {
	if (empty($buildzip)) {
		print "File ".$outputfile." generated.\n";
		print "Signature for htdocs files: ".$hashhtdocsdir."\n";
		print "Signature for scripts files: ".$hashscriptsdir."\n";

		// For the scope unalterable_files:
		print "Signature for the ".$nboffilesinscope['unalterable_files']." files in scope unalterable_files ";
		print $releaseblockedlog;
		print ": ".$hashofscope['unalterable_files']."\n";
		if ($releaseblockedlogcert) {
			// For the scope unalterable_files_cert:
			print "Signature for the ".$nboffilesinscope['unalterable_files_cert']." files in scope unalterable_files_cert ";
			print $releaseblockedlogcert;
			print ": ".$hashofscope['unalterable_files_cert']."\n";
		}
	} else {
		if ($buildzip == '1' || $buildzip == 'zip') {
			$result = dol_compress_file($outputfile, $outputfile.'.zip', 'zip');
			if ($result > 0) {
				dol_delete_file($outputfile);
				print "File ".$outputfile.".zip generated.\n";
			}
		} elseif ($buildzip == '2' || $buildzip == 'gz') {
			$result = dol_compress_file($outputfile, $outputfile.'.gz', 'gz');
			if ($result > 0) {
				dol_delete_file($outputfile);
				print "File ".$outputfile.".gz generated.\n";
			}
		}
	}
}

if ($checklock) {
	if (empty($hashofscope[$checksource])) {
		print "Error: No signature generated for the scope '".$checksource."' (module directory not found ?).\n";
		exit(9);
	}
	$hashofchecksource = $hashofscope[$checksource];

	print "Signature of locked files for the scope '".$checksource."' : ".$algo." ".$hashofchecksource."\n";

	$lockedfile = DOL_DOCUMENT_ROOT.'/../dev/lockedfiles.txt';
	$checksuminlockedfile = '';

	if (!file_exists($lockedfile)) {
		print "Can't find the file ".$lockedfile.". No checksum to check\n";
	} else {
		// Now we check the content of lockedfiles.txt
		$arraylocked = file($lockedfile);
		foreach ($arraylocked as $line) {
			$tmparray = preg_split("/\s+/", $line, 4);
			if (count($tmparray) >= 4 && $tmparray[0] == $checklockmajorversion && $tmparray[1] == $checksource && $tmparray[2] == $algo) {
				$checksuminlockedfile = trim($tmparray[3]);
			}
		}
		if (empty($checksuminlockedfile)) {
			print "The major version ".$checklockmajorversion." is not locked on the scope '".$checksource."' (file found but no lock entry found into dev/lockedfiles.txt).\n";
		} else {
			print "The major version ".$checklockmajorversion." is locked on scope '".$checksource."' with the checksum : ".$algo." ".$checksuminlockedfile."\n";
			print "\n";
			if (hash_equals($checksuminlockedfile, $hashofchecksource)) {
				print "OK - The checksum of current files is the same than the locked one.\n";
			} else {
				print "ERROR - The checksum of current files differs from the locked one, so we return an error.\n";
				print "\n";
				exit(10);
			}
		}
	}
}

print "\n";


exit(0);
