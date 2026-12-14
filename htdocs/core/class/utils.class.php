<?php
/* Copyright (C) 2016		Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2021		Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2022		Anthony Berton		<anthony.berton@bb2a.fr>
 * Copyright (C) 2023-2024	William Mead		<william.mead@manchenumerique.fr>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024       Frédéric France             <frederic.france@free.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * any later version.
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
 *   	\file       htdocs/core/class/utils.class.php
 *      \ingroup    core
 *		\brief      File for Utils class
 */


/**
 *		Class to manage utility methods
 */
class Utils
{
	/**
	 * @var DoliDB      Database handler
	 */
	public $db;

	/**
	 * @var string      Error message
	 * @see             $errors
	 */
	public $error;

	/**
	 * @var string[]    Array of error messages
	 */
	public $errors;

	/**
	 * @var string      Used by Cron method to return message
	 */
	public $output;

	/**
	 * @var array{commandbackuplastdone:string,commandbackuptorun:string}	Used by Cron method to return data
	 */
	public $result;

	/**
	 *	Constructor
	 *
	 *  @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 *  Purge files into directory of data files.
	 *  CAN BE A CRON TASK
	 *
	 *  @param	string      $choices	   Choice of purge mode ('tempfiles', 'tempfilesold' to purge temp older than $nbsecondsold seconds, 'logfiles', or mix of this). Note that 'allfiles' is also possible but very dangerous.
	 *  @param  int         $nbsecondsold  Nb of seconds old to accept deletion of a directory if $choice is 'tempfilesold', or deletion of file if $choice is 'allfiles'
	 *  @return	int						   0 if OK, < 0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function purgeFiles($choices = 'tempfilesold+logfiles', $nbsecondsold = 86400)
	{
		global $conf, $langs, $user;
		global $dolibarr_main_data_root;

		$langs->load("admin");

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		if (empty($choices)) {
			$choices = 'tempfilesold+logfiles';
		}
		if ($choices == 'allfiles' && $nbsecondsold > 0) {
			$choices = 'allfilesold';
		}

		dol_syslog("Utils::purgeFiles choice=".$choices, LOG_DEBUG);

		// For dangerous action, we check the user is admin
		if (in_array($choices, array('allfiles', 'allfilesold'))) {
			if (empty($user->admin)) {
				$this->output = 'Error: to erase data files, user running the batch (currently '.$user->login.') must be an admin user';
				return 1;
			}
		}

		$count = 0;
		$countdeleted = 0;
		$counterror = 0;
		$filelog = '';

		$choicesarray = preg_split('/[\+,]/', $choices);
		foreach ($choicesarray as $choice) {
			$now = dol_now();
			$filesarray = array();

			if ($choice == 'tempfiles' || $choice == 'tempfilesold') {
				// Delete temporary files
				if ($dolibarr_main_data_root) {
					$filesarray = dol_dir_list($dolibarr_main_data_root, "directories", 1, '^temp$', '', 'name', SORT_ASC, 2, 0, '', 1); // Do not follow symlinks

					if ($choice == 'tempfilesold') {
						foreach ($filesarray as $key => $val) {
							if ($val['date'] > ($now - ($nbsecondsold))) {
								unset($filesarray[$key]); // Discard temp dir if modified during the last $nbsecondsold
							}
						}
					}
				}
			}

			if ($choice == 'allfiles') {
				// Delete all files (except .lock and .unlock files, do not follow symbolic links)
				if ($dolibarr_main_data_root) {
					$filesarray = dol_dir_list($dolibarr_main_data_root, "all", 0, '', '(\.lock|\.unlock)$', 'name', SORT_ASC, 0, 0, '', 1);	// No need to use recursive, we will delete directory
				}
			}

			if ($choice == 'allfilesold') {
				// Delete all files (except .lock and .unlock files, do not follow symbolic links)
				if ($dolibarr_main_data_root) {
					$filesarray = dol_dir_list($dolibarr_main_data_root, "files", 1, '', '(\.lock|\.unlock)$', 'name', SORT_ASC, 0, 0, '', 1, $nbsecondsold);	// No need to use recursive, we will delete directory
				}
			}

			if ($choice == 'logfile' || $choice == 'logfiles') {
				// Define files log
				if ($dolibarr_main_data_root) {
					$filesarray = dol_dir_list($dolibarr_main_data_root, "files", 0, '.*\.log[\.0-9]*(\.gz)?$', '(\.lock|\.unlock)$', 'name', SORT_ASC, 0, 0, '', 1);
				}

				if (isModEnabled('syslog')) {
					$filelog = getDolGlobalString('SYSLOG_FILE');
					$filelog = preg_replace('/DOL_DATA_ROOT/i', DOL_DATA_ROOT, $filelog);

					$alreadyincluded = false;
					foreach ($filesarray as $tmpcursor) {
						if ($tmpcursor['fullname'] == $filelog) {
							$alreadyincluded = true;
						}
					}
					if (!$alreadyincluded) {
						$filesarray[] = array('fullname' => $filelog, 'type' => 'file');
					}
				}
			}

			if (is_array($filesarray) && count($filesarray)) {
				foreach ($filesarray as $key => $value) {
					//print "x ".$filesarray[$key]['fullname']."-".$filesarray[$key]['type']."<br>\n";
					if ($filesarray[$key]['type'] == 'dir') {
						$startcount = 0;
						$tmpcountdeleted = 0;

						$result = dol_delete_dir_recursive($filesarray[$key]['fullname'], $startcount, 1, 0, $tmpcountdeleted);

						$excluded = [
							$conf->user->dir_temp,
						];
						if (isModEnabled('api')) {
							$excluded[] = $conf->api->dir_temp;
						}
						// The 2 directories $conf->api->dir_temp and $conf->user->dir_temp are recreated at end, so we do not count them
						if (!in_array($filesarray[$key]['fullname'], $excluded)) {
							$count += $result;
							$countdeleted += $tmpcountdeleted;
						}
					} elseif ($filesarray[$key]['type'] == 'file') {
						if ($choice != 'allfilesold' || $filesarray[$key]['date'] < ($now - $nbsecondsold)) {
							// If (file that is not logfile) or (if mode is logfile)
							if ($filesarray[$key]['fullname'] != $filelog || $choice == 'logfile' || $choice == 'logfiles') {
								$result = dol_delete_file($filesarray[$key]['fullname'], 1, 1);
								if ($result) {
									$count++;
									$countdeleted++;
								} else {
									$counterror++;
								}
							}
						}
					}
				}

				// Update cachenbofdoc
				if (isModEnabled('ecm') && $choice == 'allfiles') {
					require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmdirectory.class.php';
					$ecmdirstatic = new EcmDirectory($this->db);
					$result = $ecmdirstatic->refreshcachenboffile(1);
				}
			}
		}

		if ($count > 0) {
			$langs->load("admin");
			$this->output = $langs->trans("PurgeNDirectoriesDeleted", $countdeleted);
			if ($count > $countdeleted) {
				$this->output .= '<br>'.$langs->trans("PurgeNDirectoriesFailed", ($count - $countdeleted));
			}
		} else {
			$this->output = $langs->trans("PurgeNothingToDelete").(in_array('tempfilesold', $choicesarray) ? ' (older than 24h for temp files)' : '');
		}

		// Recreate temp dir that are not automatically recreated by core code, we need them
		if (isModEnabled('api')) {
			// We should create also dir x/api/temp for multicompany dirs, but this has become useless because dir is now recreated by constructor of api.class.php
			dol_mkdir($conf->api->dir_temp);
		}
		dol_mkdir($conf->user->dir_temp);

		//return $count;
		return 0; // This function can be called by cron so must return 0 if OK
	}


	/**
	 *  Return the -p parameter of mysqldump with the password, escaped to be used in a shell command line.
	 *
	 *  @param	string	$password	Password of the database
	 *  @return	string				Parameter, like -p"password" on Windows and -p'password' otherwise
	 */
	public function getShellPasswordParam($password)
	{
		if (preg_match('/^win/i', PHP_OS)) {
			// Behavior kept as it was on Windows
			return '-p"'.str_replace(array('"', '`', '$'), array('\\"', '\\`', '\\$'), $password).'"';
		}

		// Inside double quotes, a shell still interprets \, $ and ` so we use single quotes
		return '-p'.escapeshellarg($password);
	}


	/**
	 * Check a dump command (mysqldump, pg_dump, ...) and return its sanitized and validated value.
	 * When a full path is provided, the path must point to an existing binary, so the path is resolved with realpath()
	 * to be sure it can be quoted and executed without any shell interpretation.
	 * When a command name without path is provided, it must not contain any char that can be interpreted by the shell.
	 * When the parameter $dolibarr_main_restrict_os_commands is set, the command must also be into the list of allowed commands.
	 *
	 * @param	string		$cmddump	Path or name of the dump command (value taken from constant or user input)
	 * @return	string					Validated command to use ('' if KO). If KO, $this->error is filled with the error message.
	 */
	public function checkDumpCommand($cmddump)
	{
		global $langs, $dolibarr_main_restrict_os_commands;

		if ($cmddump === '' || $cmddump === null) {
			if (!empty($dolibarr_main_restrict_os_commands)) {
				$langs->loadLangs(array("admin", "errors"));
				$this->error = $langs->trans('CommandIsNotInsideAllowedCommands');
				$this->error .= '<br>'.$langs->trans('ErrorCheckTheCommandInsideTheAdvancedOptions');
			}
			return '';
		}

		$cmddump = dol_sanitizePathName($cmddump);		// Sanitize path
		$cmddump = dol_string_nospecial($cmddump, '', array("|", ";", "<", ">", "&", "+")); // Sanitize command
		$cmddump = trim($cmddump);

		if (preg_match('/[\/\\\\]/', $cmddump)) {
			// This is a full path, it must point to an existing binary, so we can resolve it with realpath()
			// Note: the resolved path can be safely quoted at execution time (see dumpDatabase) even if it contains
			// chars like spaces or parenthesis (for example on Windows "C:\Program Files (x86)\...").
			$resolvedcmddump = realpath($cmddump);
			if ($resolvedcmddump === false || !is_file($resolvedcmddump)) {
				dol_syslog("Utils::checkDumpCommand canceled because path ".$cmddump." is not an existing file.", LOG_WARNING);
				$langs->load("errors");
				$this->error = $langs->transnoentitiesnoconv('ErrorFileNotFound', $cmddump);
				return '';
			}
			$cmddump = $resolvedcmddump;
		} else {
			// This is a command name without path, it must not contain any char that can be interpreted by the shell
			if (!preg_match('/^[A-Za-z0-9\._\-]+$/', $cmddump)) {
				dol_syslog("Utils::checkDumpCommand canceled because command name ".$cmddump." contains chars that can be interpreted by a shell.", LOG_WARNING);
				$langs->load("errors");
				$this->error = $langs->transnoentitiesnoconv('ErrorBadValueForParameter', $cmddump, 'Dump command');
				$this->error .= '<br>'.$langs->trans('ErrorCheckTheCommandInsideTheAdvancedOptions');
				return '';
			}
		}

		if (!empty($dolibarr_main_restrict_os_commands)) {
			$arrayofallowedcommand = explode(',', $dolibarr_main_restrict_os_commands);
			$arrayofallowedcommand = array_map('trim', $arrayofallowedcommand);
			dol_syslog("Utils::checkDumpCommand: Commands are restricted to ".$dolibarr_main_restrict_os_commands.". We check that one of this command is inside ".$cmddump);
			$basenamecmddump = basename(str_replace('\\', '/', $cmddump));
			if (!in_array($basenamecmddump, $arrayofallowedcommand)) {	// the provided command $cmddump must be an allowed command
				$langs->loadLangs(array("admin", "errors"));
				$this->error = $langs->trans('CommandIsNotInsideAllowedCommands');
				$this->error .= '<br>'.$langs->trans('ErrorCheckTheCommandInsideTheAdvancedOptions');
				return '';
			}
		}

		return $cmddump;
	}


	/**
	 *  Make a backup of database
	 *  CAN BE A CRON TASK
	 *
	 *  @param	string		$compression	   'gz' or 'bz' or 'none'
	 *  @param  string      $type              'mysql', 'postgresql', ...
	 *  @param  int         $usedefault        1=Use default backup profile (Set this to 1 when used as cron)
	 *  @param  string      $file              'auto' or filename to build
	 *  @param  int         $keeplastnfiles    Keep only last n files (not used yet)
	 *  @param	int		    $execmethod		   0=Use default method (that is 1 by default), 1=Use the PHP 'exec' - need size of dump in memory, but low memory method is used if GETPOST('lowmemorydump') is set, 2=Use the 'popen' method (low memory method)
	 *  @param	int			$lowmemorydump	   1=Use the low memory method. If $lowmemorydump is set, it means we want to make the compression using an external pipe instead retrieving the content of the dump in PHP memory array $output_arr and then print it into the PHP pipe open with xopen().
	 *  @return	int						       0 if OK, < 0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function dumpDatabase($compression = 'none', $type = 'auto', $usedefault = 1, $file = 'auto', $keeplastnfiles = 0, $execmethod = 0, $lowmemorydump = 0)
	{
		global $db, $conf, $langs;
		global $dolibarr_main_db_name, $dolibarr_main_db_host, $dolibarr_main_db_user, $dolibarr_main_db_port, $dolibarr_main_db_pass;
		global $dolibarr_main_db_character_set;
		global $dolibarr_main_restrict_os_commands;

		$langs->load("admin");

		dol_syslog("Utils::dumpDatabase type=".$type." compression=".$compression." file=".$file, LOG_DEBUG);
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		// Clean data
		$file = dol_sanitizeFileName($file);

		// Check compression parameter
		if (!in_array($compression, array('none', 'gz', 'bz', 'zip', 'zstd'))) {
			$langs->load("errors");
			$this->error = $langs->transnoentitiesnoconv("ErrorBadValueForParameter", $compression, "Compression");
			return -1;
		}

		// Check type parameter
		if ($type == 'auto') {
			$type = $this->db->type;
		}
		if (!in_array($type, array('postgresql', 'pgsql', 'mysql', 'mysqli', 'mysqlnobin'))) {
			$langs->load("errors");
			$this->error = $langs->transnoentitiesnoconv("ErrorBadValueForParameter", $type, "Basetype");
			return -1;
		}

		// Check file parameter
		if ($file == 'auto') {
			$prefix = 'dump';
			$ext = 'sql';
			if (in_array($type, array('mysql', 'mysqli'))) {
				$prefix = 'mysqldump';
			}
			//if ($label == 'PostgreSQL') { $prefix='pg_dump'; $ext='dump'; }
			if (in_array($type, array('pgsql'))) {
				$prefix = 'pg_dump';
			}
			$file = $prefix.'_'.$dolibarr_main_db_name.'_'.dol_sanitizeFileName(DOL_VERSION).'_'.dol_print_date(dol_now('gmt'), "dayhourlogsmall", 'tzuser').'.'.$ext;
		}

		$outputdir = $conf->admin->dir_output.'/backup';
		$result = dol_mkdir($outputdir);
		$errormsg = '';

		// MYSQL
		if ($type == 'mysql' || $type == 'mysqli') {
			if (!getDolGlobalString('SYSTEMTOOLS_MYSQLDUMP')) {
				$cmddump = $db->getPathOfDump();
			} else {
				$cmddump = getDolGlobalString('SYSTEMTOOLS_MYSQLDUMP');
			}
			if (empty($cmddump)) {
				$this->error = "Failed to detect command to use for mysqldump. Try a manual backup before to set path of command.";
				return -1;
			}

			$outputfile = $outputdir.'/'.$file;
			// for compression format, we add extension
			$compression = $compression ? $compression : 'none';
			if ($compression == 'gz') {
				$outputfile .= '.gz';
			} elseif ($compression == 'bz') {
				$outputfile .= '.bz2';
			} elseif ($compression == 'zstd') {
				$outputfile .= '.zst';
			}
			$outputerror = $outputfile.'.err';
			dol_mkdir($conf->admin->dir_output.'/backup');

			// Sanitize and validate $cmddump, and check it is an allowed command
			$cmddump = $this->checkDumpCommand($cmddump);
			if ($cmddump === '') {
				return -1;
			}

			if (!empty($dolibarr_main_restrict_os_commands)) {
				$arrayofallowedcommand = explode(',', $dolibarr_main_restrict_os_commands);
				$arrayofallowedcommand = array_map('trim', $arrayofallowedcommand);
				// In low memory mode, the output of the dump is piped into an OS compressor that must be allowed too
				$compressorcommands = array('gz' => 'gzip', 'bz' => 'bzip2', 'zstd' => 'zstd');
				if ($lowmemorydump && !empty($compressorcommands[$compression]) && !in_array($compressorcommands[$compression], $arrayofallowedcommand)) {
					$langs->loadLangs(array("admin", "errors"));
					dol_syslog("Compression command ".$compressorcommands[$compression]." is not inside the allowed commands", LOG_WARNING);
					$this->error = $langs->trans('CommandIsNotInsideAllowedCommands');
					$this->error .= '<br>'.$langs->trans('NotAvailableCommandNotAllowed', $compressorcommands[$compression]);
					return -1;
				}
			}

			// Parameters execution
			$command = $cmddump;
			$command = preg_replace('/(\$|%)/', '', $command); // We removed chars that can be used to inject vars that contains space inside path of command without seeing there is a space to bypass the escapeshellarg.
			if (!preg_match('/^[A-Za-z0-9\._\-\/\\\\:]+$/', $command)) {
				// If the command is not a simple command name or path (it contains chars like spaces, parenthesis, ...),
				// we quote the whole string to be sure $command is only a program and not a program+parameters or a shell syntax
				$command = escapeshellarg($command);
			}

			//$param=escapeshellarg($dolibarr_main_db_name)." -h ".escapeshellarg($dolibarr_main_db_host)." -u ".escapeshellarg($dolibarr_main_db_user)." -p".escapeshellarg($dolibarr_main_db_pass);
			$param = $dolibarr_main_db_name." -h ".$dolibarr_main_db_host;
			$param .= " -u ".$dolibarr_main_db_user;
			if (!empty($dolibarr_main_db_port)) {
				$param .= " -P ".$dolibarr_main_db_port." --protocol=tcp";
			}
			// The default (scheduled job) uses a transaction too, as the form does, instead of locking
			// all the tables, which blocks every write into the database during the backup.
			if (GETPOST("use_transaction", "alpha") || $usedefault) {
				$param .= " --single-transaction";
			}
			if (GETPOST("disable_fk", "alpha") || $usedefault) {
				$param .= " -K";
			}
			if (GETPOST("sql_compat", "alpha") && GETPOST("sql_compat", "alpha") != 'NONE') {
				$param .= " --compatible=".escapeshellarg(GETPOST("sql_compat", "alpha"));
			}
			if (GETPOST("drop_database", "alpha")) {
				$param .= " --add-drop-database";
			}
			if (GETPOST("use_mysql_quick_param", "alpha")) {
				$param .= " --quick";
			}
			if (GETPOST("use_force", "alpha")) {
				$param .= " -f";
			}
			if (GETPOST("sql_structure", "alpha") || $usedefault) {
				if (GETPOST("drop", "alpha") || $usedefault) {
					$param .= " --add-drop-table=TRUE";
				} else {
					$param .= " --add-drop-table=FALSE";
				}
			} else {
				$param .= " -t";
			}
			if (GETPOST("disable-add-locks", "alpha")) {
				$param .= " --add-locks=FALSE";
			}
			if (GETPOST("sql_data", "alpha") || $usedefault) {
				$param .= " --tables";
				if (GETPOST("showcolumns", "alpha") || $usedefault) {
					$param .= " -c";
				}
				if (GETPOST("extended_ins", "alpha") || $usedefault) {
					$param .= " -e";
				} else {
					$param .= " --skip-extended-insert";
				}
				if (GETPOST("delayed", "alpha")) {
					$param .= " --delayed-insert";
				}
				if (GETPOST("sql_ignore", "alpha")) {
					$param .= " --insert-ignore";
				}
				if (GETPOST("hexforbinary", "alpha") || $usedefault) {
					$param .= " --hex-blob";
				}
			} else {
				$param .= " -d"; // No row information (no data)
			}
			if ($dolibarr_main_db_character_set == 'utf8mb4') {
				// We save output into utf8mb4 charset
				$param .= " --default-character-set=utf8mb4 --no-tablespaces";
			} else {
				$param .= " --default-character-set=utf8 --no-tablespaces"; // We always save output into utf8 charset
			}
			$paramcrypted = $param;
			$paramclear = $param;
			if (!empty($dolibarr_main_db_pass)) {
				$paramcrypted .= ' -p"'.preg_replace('/./i', '*', $dolibarr_main_db_pass).'"';
				$paramclear .= ' '.$this->getShellPasswordParam($dolibarr_main_db_pass);
			}

			$handle = '';

			// Start call method to execute dump
			$fullcommandcrypted = $command." ".$paramcrypted." 2>&1";
			$fullcommandclear = $command." ".$paramclear." 2>&1";
			if (!$lowmemorydump) {
				if ($compression == 'none') {
					$handle = fopen($outputfile, 'w');
				} elseif ($compression == 'gz') {
					$handle = gzopen($outputfile, 'w');
				} elseif ($compression == 'bz') {
					$handle = bzopen($outputfile, 'w');
				} elseif ($compression == 'zstd') {
					$handle = fopen("compress.zstd://" . $outputfile, "wb");
				}
			} else {
				// TODO Add a pipe into script to decrypt dolCrypted values

				if ($compression == 'none') {
					$fullcommandclear .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" > "'.dol_sanitizePathName($outputfile).'"';
					$fullcommandcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" > "'.dol_sanitizePathName($outputfile).'"';
					$handle = 1;
				} elseif ($compression == 'gz') {
					$fullcommandclear .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | gzip > "'.dol_sanitizePathName($outputfile).'"';
					$fullcommandcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | gzip > "'.dol_sanitizePathName($outputfile).'"';
					$paramcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | gzip';
					$handle = 1;
				} elseif ($compression == 'bz') {
					$fullcommandclear .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | bzip2 > "'.dol_sanitizePathName($outputfile).'"';
					$fullcommandcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | bzip2 > "'.dol_sanitizePathName($outputfile).'"';
					$paramcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | bzip2';
					$handle = 1;
				} elseif ($compression == 'zstd') {
					$fullcommandclear .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | zstd > "'.dol_sanitizePathName($outputfile).'"';
					$fullcommandcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | zstd > "'.dol_sanitizePathName($outputfile).'"';
					$paramcrypted .= ' | grep -v -e "Warning: Using a password on the command line interface can be insecure." -e "^[^\']*: Deprecated program name" | zstd';
					$handle = 1;
				}
			}

			$ok = 0;
			if ($handle) {
				if (getDolGlobalString('MAIN_EXEC_USE_POPEN')) {
					$execmethod = getDolGlobalString('MAIN_EXEC_USE_POPEN');
				}
				if (empty($execmethod)) {
					$execmethod = 1;
				}

				dol_syslog("Utils::dumpDatabase execmethod=".$execmethod.", lowmemorydump=".$lowmemorydump.", command=".$fullcommandcrypted, LOG_INFO);


				/* If value has been forced with a php_admin_value, this has no effect. Example of value: '512M' */
				$MemoryLimit = getDolGlobalString('MAIN_MEMORY_LIMIT_DUMP');
				if (!empty($MemoryLimit)) {
					@ini_set('memory_limit', $MemoryLimit);
				}


				if ($execmethod == 1) {
					$started = self::runCliCommand($fullcommandclear, 1);
					$output_arr = $started['output'];
					$retval = $started['result'];
					// TODO Replace this exec with Utils->executeCLI() function.
					// We must check that the case for $lowmemorydump works too...
					//$utils = new Utils($db);
					//$outputfile = $conf->admin->dir_temp.'/dump.tmp';
					//$utils->executeCLI($fullcommandclear, $outputfile, 0);

					if ($started['error'] !== '') {
						// The command was never started: say why, "Error -1" explains nothing.
						$langs->load("errors");
						dol_syslog("Datadump command could not be started: ".$started['error'], LOG_ERR);
						$errormsg = $started['error'];
						$ok = 0;
					} elseif ($retval != 0) {
						$langs->load("errors");
						dol_syslog("Datadump retval after exec=".$retval, LOG_ERR);
						$errormsg = 'Error '.$retval;
						$ok = 0;
					} else {
						$i = 0;
						if (!empty($output_arr)) {
							foreach ($output_arr as $key => $read) {
								$i++; // output line number
								if ($i == 1 && preg_match('/Warning.*Using a password/i', $read)) {
									continue;
								}
								// MariaDB 11.x writes "mysqldump: Deprecated program name..." on stderr when the dump command is called with its old name
								if ($i <= 2 && preg_match('/: Deprecated program name/i', $read)) {
									continue;
								}
								// Now check into the result file, that the file end with "-- Dump completed"
								// This is possible only if $output_arr is the clear dump file, so not possible with $lowmemorydump set because file is already compressed.
								if (!$lowmemorydump) {
									// TODO decrypt dolCrypted values from $read

									fwrite($handle, $read.($execmethod == 2 ? '' : "\n"));
									if (preg_match('/'.preg_quote('-- Dump completed', '/').'/i', $read)) {
										$ok = 1;
									} elseif (preg_match('/'.preg_quote('SET SQL_NOTES=@OLD_SQL_NOTES', '/').'/i', $read)) {
										$ok = 1;
									}
								} else {
									// If we have a result here in lowmemorydump mode, something is strange
								}
							}
						} elseif ($lowmemorydump) {
							$ok = 1;
						}
					}
				}

				if ($execmethod == 2) {	// With this method, there is no way to get the return code, only output
					$handlein = popen($fullcommandclear, 'r');
					$i = 0;
					if ($handlein) {
						while (!feof($handlein)) {
							$i++; // output line number
							$read = fgets($handlein);
							// Exclude warning line we don't want
							if ($i == 1 && preg_match('/Warning.*Using a password/i', $read)) {
								continue;
							}
							// MariaDB 11.x writes "mysqldump: Deprecated program name..." on stderr when the dump command is called with its old name
							if ($i <= 2 && preg_match('/: Deprecated program name/i', $read)) {
								continue;
							}
							fwrite($handle, $read);
							if (preg_match('/'.preg_quote('-- Dump completed', '/').'/i', $read)) {
								$ok = 1;
							} elseif (preg_match('/'.preg_quote('SET SQL_NOTES=@OLD_SQL_NOTES', '/').'/i', $read)) {
								$ok = 1;
							}
						}
						pclose($handlein);
					}
				}

				if (!$lowmemorydump) {
					if ($compression == 'none') {
						fclose($handle);
					} elseif ($compression == 'gz') {
						gzclose($handle);
					} elseif ($compression == 'bz') {
						fclose($handle);
					} elseif ($compression == 'zstd') {
						fclose($handle);
					}
				}

				dolChmod($outputfile);
			} else {
				$langs->load("errors");
				dol_syslog("Failed to open file ".$outputfile, LOG_ERR);
				$errormsg = $langs->trans("ErrorFailedToWriteInDir");
			}

			// Get errorstring
			if ($compression == 'none') {
				$handle = fopen($outputfile, 'r');
			} elseif ($compression == 'gz') {
				$handle = gzopen($outputfile, 'r');
			} elseif ($compression == 'bz') {
				$handle = bzopen($outputfile, 'r');
			} elseif ($compression == 'zstd') {
				$handle = fopen("compress.zstd://" . $outputfile, "rb");
			}
			if ($handle) {
				// Get 2048 first chars of error message.
				$errormsg = fgets($handle, 2048);
				//$ok=0;$errormsg='';  To force error

				// Close file
				if ($compression == 'none') {
					fclose($handle);
				} elseif ($compression == 'gz') {
					gzclose($handle);
				} elseif ($compression == 'bz') {
					fclose($handle);
				} elseif ($compression == 'zstd') {
					fclose($handle);
				}
				if ($ok && preg_match('/^-- (MySql|MariaDB)/i', $errormsg) || preg_match('/^\/\*M?!999999/', $errormsg)) {	// Start of file is ok, NOT an error
					$errormsg = '';
				} else {
					// Rename file out into a file error
					//print "$outputfile -> $outputerror";
					@dol_delete_file($outputerror, 1, 0, 0, null, false, 0);
					@dol_move($outputfile, $outputerror, '0', 1, 0, 0);
					// If safe_mode is on and command is outside the exec parameter, we get an empty out file so errormsg is empty
					if (!$errormsg) {
						$langs->load("errors");
						$errormsg = $langs->trans("ErrorFailedToRunExternalCommand");
					}
				}
			}
			// Fin execution commande

			$this->output = $errormsg;
			$this->error = $errormsg;
			$this->result = array("commandbackuplastdone" => $command." ".$paramcrypted, "commandbackuptorun" => "");
			//if (empty($this->output)) $this->output=$this->result['commandbackuplastdone'];
		}

		// MYSQL NO BIN
		if ($type == 'mysqlnobin') {
			$outputfile = $outputdir.'/'.$file;
			$outputfiletemp = $outputfile.'-TMP.sql';
			// for compression format, we add extension
			$compression = $compression ? $compression : 'none';
			if ($compression == 'gz') {
				$outputfile .= '.gz';
			}
			if ($compression == 'bz') {
				$outputfile .= '.bz2';
			}
			$outputerror = $outputfile.'.err';
			dol_mkdir($conf->admin->dir_output.'/backup');

			if ($compression == 'gz' or $compression == 'bz') {
				$this->backupTables($outputfiletemp);
				dol_compress_file($outputfiletemp, $outputfile, $compression);
				unlink($outputfiletemp);
			} else {
				$this->backupTables($outputfile);
			}

			$this->output = "";
			$this->result = array("commandbackuplastdone" => "", "commandbackuptorun" => "");
		}

		// POSTGRESQL
		if ($type == 'postgresql' || $type == 'pgsql') {
			$cmddump = getDolGlobalString('SYSTEMTOOLS_POSTGRESQLDUMP');

			$outputfile = $outputdir.'/'.$file;
			// for compression format, we add extension
			$compression = $compression ? $compression : 'none';
			if ($compression == 'gz') {
				$outputfile .= '.gz';
			}
			if ($compression == 'bz') {
				$outputfile .= '.bz2';
			}
			$outputerror = $outputfile.'.err';
			dol_mkdir($conf->admin->dir_output.'/backup');

			// Sanitize and validate $cmddump, and check it is an allowed command
			$cmddump = $this->checkDumpCommand($cmddump);
			if ($cmddump === '' && $this->error !== '') {
				return -1;
			}

			// Parameters execution
			$command = $cmddump;
			$command = preg_replace('/(\$|%)/', '', $command); // We removed chars that can be used to inject vars that contains space inside path of command without seeing there is a space to bypass the escapeshellarg.
			if (!preg_match('/^[A-Za-z0-9\._\-\/\\\\:]+$/', $command)) {
				// If the command is not a simple command name or path (it contains chars like spaces, parenthesis, ...),
				// we quote the whole string to be sure $command is only a program and not a program+parameters or a shell syntax
				$command = escapeshellarg($command);
			}

			//$param=escapeshellarg($dolibarr_main_db_name)." -h ".escapeshellarg($dolibarr_main_db_host)." -u ".escapeshellarg($dolibarr_main_db_user)." -p".escapeshellarg($dolibarr_main_db_pass);
			//$param="-F c";
			$param = "-F p";
			$param .= " --no-tablespaces --inserts -h ".$dolibarr_main_db_host;
			$param .= " -U ".$dolibarr_main_db_user;
			if (!empty($dolibarr_main_db_port)) {
				$param .= " -p ".$dolibarr_main_db_port;
			}
			if (GETPOST("sql_compat") && GETPOST("sql_compat") == 'ANSI') {
				$param .= "  --disable-dollar-quoting";
			}
			if (GETPOST("drop_database")) {
				$param .= " -c -C";
			}
			if (GETPOST("sql_structure")) {
				if (GETPOST("drop")) {
					$param .= " --add-drop-table";
				}
				if (!GETPOST("sql_data")) {
					$param .= " -s";
				}
			}
			if (GETPOST("sql_data")) {
				if (!GETPOST("sql_structure")) {
					$param .= " -a";
				}
				if (GETPOST("showcolumns")) {
					$param .= " -c";
				}
			}
			$param .= ' -f "'.$outputfile.'"';
			//if ($compression == 'none')
			if ($compression == 'gz') {
				$param .= ' -Z 9';
			}
			//if ($compression == 'bz')
			$paramcrypted = $param;
			$paramclear = $param;
			/*if (!empty($dolibarr_main_db_pass))
			 {
			 $paramcrypted.=" -W".preg_replace('/./i','*',$dolibarr_main_db_pass);
			 $paramclear.=" -W".$dolibarr_main_db_pass;
			 }*/
			$paramcrypted .= " -w ".$dolibarr_main_db_name;
			$paramclear .= " -w ".$dolibarr_main_db_name;

			$this->output = "";
			$this->result = array("commandbackuplastdone" => "", "commandbackuptorun" => $command." ".$paramcrypted);
		}

		// Clean old files
		if (!$errormsg && $keeplastnfiles > 0) {
			$tmpfiles = dol_dir_list($conf->admin->dir_output.'/backup', 'files', 0, '', '(\.err|\.old|\.sav)$', 'date', SORT_DESC);
			$i = 0;
			if (is_array($tmpfiles)) {
				foreach ($tmpfiles as $key => $val) {
					$i++;
					if ($i <= $keeplastnfiles) {
						continue;
					}
					dol_delete_file($val['fullname'], 0, 0, 0, null, false, 0);
				}
			}
		}

		return ($errormsg ? -1 : 0);
	}



	/**
	 * Execute a CLI command.
	 *
	 * @param 	string		$command			Command line to execute.
	 * 											Warning: The command line is sanitize by escapeshellcmd(), except if $noescapecommand set, so can't contains any redirection char '>'. Use param $redirectionfile if you need it.
	 * @param 	string		$outputfile			A path for an output file (used only when method is 2). For example: $conf->admin->dir_temp.'/out.tmp';
	 * @param	int<0,2>	$execmethod			0=Use default method (that is 1 by default), 1=Use the PHP 'exec', 2=Use the 'popen' method
	 * @param	?string		$redirectionfile	If defined, a redirection of output to this file is added.
	 * @param	int<0,1>	$noescapecommand	1=Do not escape command. Warning: Using this parameter needs you already have sanitized the $command parameter. If not, it will lead to security vulnerability.
	 * 											This parameter is provided for backward compatibility with external modules. Always use 0 in core.
	 * @param	?string		$redirectionfileerr	If defined, a redirection of error is added to this file instead of to channel 1.
	 * @param	string|string[]	$sensitivevalues	Value or array of values (password, token...) included into the command, to hide in the logs.
	 *                                              The caller must provide it if the command contains a secret. The returned result, output and error are not modified.
	 * @return	array{result:int,output:string,error:string}	array('result'=>...,'output'=>...,'error'=>...). result = 0 means OK.
	 */
	public function executeCLI($command, $outputfile, $execmethod = 0, $redirectionfile = null, $noescapecommand = 0, $redirectionfileerr = null, $sensitivevalues = array())
	{
		global $langs;

		$result = 0;
		$output = '';
		$error = '';

		global $dolibarr_main_restrict_os_commands;
		if (!empty($dolibarr_main_restrict_os_commands)) {
			$arrayofallowedcommand = explode(',', $dolibarr_main_restrict_os_commands);
			$arrayofallowedcommand = array_map('trim', $arrayofallowedcommand);

			$commands = preg_split('/\|\||&&|\||&/', $command);
			foreach ($commands as $newcommand) {
				$newcommand = trim($newcommand);
				$matches = array();
				// If command is "'ab cd.exe' param1 param2" or '"ab cd.exe" param1 param2' or 'abcd.exe param1 param2', we must extract ab...cd.exe only.
				if (preg_match('/^(?:\'([^\']*)\'|"([^"]*)"|(\S+))/', $newcommand, $matches)) {
					$newcommand = $matches[1] ?: ($matches[2] ?: $matches[3]);
				}
				if (!in_array(basename($newcommand), $arrayofallowedcommand)) {
					dol_syslog("files.lib.php::executeCLI canceled because target filename ".basename($newcommand)." is not in the whitelist of allowed commands (param dolibarr_main_restrict_os_commands).", LOG_WARNING);
					return array('result' => -1, 'output' => '', 'error' => 'Command '.basename($newcommand).' is not in the whitelist of allowed commands (param dolibarr_main_restrict_os_commands)');
				}
			}
		}

		if (empty($noescapecommand)) {
			$command = escapeshellcmd($command);
		}

		if ($redirectionfile) {
			$command .= " > ".dol_sanitizePathName($redirectionfile);
		}

		if ($redirectionfileerr && ($redirectionfileerr != $redirectionfile)) {
			// If we ask a redirect of stderr on a given file not already used for stdout
			$command .= " 2> ".dol_sanitizePathName($redirectionfileerr);
		} else {
			$command .= " 2>&1";
		}

		if (getDolGlobalString('MAIN_EXEC_USE_POPEN')) {
			$execmethod = getDolGlobalString('MAIN_EXEC_USE_POPEN');
		}
		if (empty($execmethod)) {
			$execmethod = 1;
		}
		//$execmethod=1;
		dol_syslog("Utils::executeCLI execmethod=".$execmethod." command=".self::hideSensitiveValues($command, $sensitivevalues), LOG_DEBUG);
		$output_arr = array();

		if ($execmethod == 1) {
			$started = self::runCliCommand($command, 1);
			$output_arr = $started['output'];
			// runCliCommand() returns no status when the command never started; -1 is what this method has
			// always reported in that case, and what the callers test against.
			$result = ($started['result'] === null ? -1 : $started['result']);
			if ($started['error'] !== '') {
				$langs->load("errors");
				dol_syslog("Utils::executeCLI command could not be started: ".$started['error'], LOG_ERR);
				$error = $started['error'];
			} elseif ($result != 0) {
				$langs->load("errors");
				dol_syslog("Utils::executeCLI retval after exec=".$result, LOG_ERR);
				$error = 'Error '.$result;
			}
		}
		if ($execmethod == 2) {	// With this method, there is no way to get the return code, only output
			$handle = fopen($outputfile, 'w+b');
			if ($handle) {
				dol_syslog("Utils::executeCLI run command ".self::hideSensitiveValues($command, $sensitivevalues));
				$handlein = popen($command, 'r');
				while (!feof($handlein)) {
					$read = fgets($handlein);
					fwrite($handle, $read);
					$output_arr[] = $read;
				}
				pclose($handlein);
				fclose($handle);
			}
			dolChmod($outputfile);
		}

		// Update with result
		if (is_array($output_arr) && count($output_arr) > 0) {
			foreach ($output_arr as $val) {
				$output .= $val.($execmethod == 2 ? '' : "\n");
			}
		}

		dol_syslog("Utils::executeCLI result=".$result." output=".$output." error=".$error, LOG_DEBUG);

		return array('result' => $result, 'output' => $output, 'error' => $error);
	}

	/**
	 * Replace the sensitive values (password, token...) found into a text, like a command line to log, with '*****'.
	 * The forms escaped by escapeshellarg() and escapeshellcmd() are replaced too, as they are the ones found into a command line.
	 * Note: a very short value may also hide other parts of the text.
	 *
	 * @param	string			$text				Text to clean
	 * @param	string|string[]	$sensitivevalues	Value or array of values to hide. Empty values are ignored.
	 * @return	string								Text with the sensitive values replaced
	 */
	public static function hideSensitiveValues($text, $sensitivevalues)
	{
		if (!is_array($sensitivevalues)) {
			$sensitivevalues = array($sensitivevalues);
		}

		$search = array();
		foreach ($sensitivevalues as $sensitivevalue) {
			$sensitivevalue = (string) $sensitivevalue;
			if ($sensitivevalue === '') {
				continue;
			}
			$search[] = $sensitivevalue;
			$search[] = escapeshellarg($sensitivevalue);
			$search[] = escapeshellcmd($sensitivevalue);
			$search[] = escapeshellcmd(escapeshellarg($sensitivevalue));
		}
		if (empty($search)) {
			return $text;
		}

		// The longest forms are replaced first, so an escaped form is not left partially visible
		$search = array_values(array_unique($search));
		$lengths = array_map('dol_strlen', $search);
		array_multisort($lengths, SORT_DESC, $search);

		return str_replace($search, '*****', $text);
	}

	/**
	 * Return if the PHP configuration allows a command to be started.
	 *
	 * This answers what php.ini can answer: whether the function used to start a command ('exec' or
	 * 'popen') was compiled into this build and whether it is listed into 'disable_functions'.
	 *
	 * It does NOT prove that a command will run. A kernel security profile (AppArmor, SELinux, ...) can
	 * refuse the execution while the function still exists and 'disable_functions' is still empty, and
	 * that is only visible when the command is really started. Rather than starting a probe command from
	 * every page that asks, the failure is reported where it happens: see getCommandStartupError().
	 *
	 * @return	bool		True if the configuration allows an OS command, false if it cannot
	 */
	public static function isCliExecutionConfigured()
	{
		$execmethod = getDolGlobalString('MAIN_EXEC_USE_POPEN');
		if (empty($execmethod)) {
			$execmethod = 1;
		}
		$function = ($execmethod == 2 ? 'popen' : 'exec');

		$disabledfunctions = array_map('trim', explode(',', (string) ini_get('disable_functions')));
		if (in_array($function, $disabledfunctions)) {
			dol_syslog("Utils::isCliExecutionConfigured the PHP function ".$function." is listed into the parameter disable_functions", LOG_WARNING);
			return false;
		}
		if (!function_exists($function)) {
			dol_syslog("Utils::isCliExecutionConfigured the PHP function ".$function." does not exist (not compiled into this PHP build)", LOG_WARNING);
			return false;
		}

		return true;
	}

	/**
	 * Return the message to show when a command could not be started.
	 *
	 * A command that never runs leaves no output and no return code, so the caller only sees "Error -1"
	 * or an empty result, which tells the user nothing. The reason is one of: the function is missing or
	 * disabled in php.ini, or the kernel refuses the execution (a security profile, or no resource left to
	 * fork). Name them, so the administrator knows what to look at.
	 *
	 * @param	string	$function	Function used to start the command ('exec' or 'popen')
	 * @param	string	$warning	The warning the call raised, when there was one
	 * @return	string				A message to display
	 */
	public static function getCommandStartupError($function, $warning = '')
	{
		$message = "The command could not be started: ";
		$message .= "the PHP function ".$function."() may be disabled (parameter disable_functions, or not compiled into this PHP build), ";
		$message .= "or the execution may be refused by the system (security policy such as AppArmor or SELinux, or no resource left to start a process).";
		if (!empty($warning)) {
			$message .= " The system reported: ".$warning;
		}

		return $message;
	}

	/**
	 * Run a command and return its output, its status and the reason when it could not be started.
	 *
	 * The warning is captured instead of being hidden by the '@' operator: on a host that refuses the
	 * execution it is the only evidence ("Unable to fork", for example), and it belongs in the message
	 * shown to the administrator.
	 *
	 * @param	string	$command	Command to run (already escaped by the caller)
	 * @param	int		$execmethod	1 for exec(), 2 for popen()
	 * @return	array{result: int|null, output: string[], error: string}	Status, output lines, reason
	 */
	public static function runCliCommand($command, $execmethod = 1)
	{
		$result = null;
		$output = array();
		$warning = '';

		set_error_handler(function (int $errno, string $errstr) use (&$warning): bool {
			$warning = $errstr;
			return true;	// handled: this warning is the expected outcome when execution is refused
		});
		try {
			if ($execmethod == 2) {
				$handle = popen($command, 'r');
				if (is_resource($handle)) {
					$output = array((string) stream_get_contents($handle));
					$result = pclose($handle);
				}
			} else {
				$status = null;
				exec($command, $output, $status);
				$result = $status;
			}
		} catch (Throwable $e) {
			$warning = $e->getMessage();
		} finally {
			restore_error_handler();
		}

		$error = '';
		if ($result === null || $result === -1 || ($result != 0 && empty($output))) {
			// No status and no output: the command was never started. Anything else is a command that ran
			// and failed, which the caller reports with its own message.
			$error = self::getCommandStartupError(($execmethod == 2 ? 'popen' : 'exec'), $warning);
		}

		return array('result' => $result, 'output' => $output, 'error' => $error);
	}


	/**
	 * Generate documentation of a Module
	 *
	 * @param 	string	$module		Module name
	 * @return	int					Return integer <0 if KO, >0 if OK
	 */
	public function generateDoc($module)
	{
		global $langs, $user, $mysoc;
		global $dirins;

		$error = 0;

		$modulelowercase = strtolower($module);
		$now = dol_now();

		// Dir for module
		$dir = $dirins.'/'.$modulelowercase;
		// Zip file to build
		$FILENAMEDOC = '';

		// Load module
		dol_include_once($modulelowercase.'/core/modules/mod'.$module.'.class.php');
		$class = 'mod'.$module;

		$moduleobj = null;
		if (class_exists($class)) {
			try {
				$moduleobj = new $class($this->db);
			} catch (Exception $e) {
				$error++;
				dol_print_error(null, $e->getMessage());
			}
		} else {
			$error++;
			$langs->load("errors");
			dol_print_error(null, $langs->trans("ErrorFailedToLoadModuleDescriptorForXXX", $module));
			exit;
		}

		$arrayversion = $moduleobj === null ? array() : explode('.', $moduleobj->version, 3);
		if (count($arrayversion)) {
			$FILENAMEASCII = strtolower($module).'.asciidoc';
			$FILENAMEDOC = strtolower($module).'.html';
			$FILENAMEDOCPDF = strtolower($module).'.pdf';

			$dirofmodule = dol_buildpath(strtolower($module), 0);
			$dirofmoduledoc = dol_buildpath(strtolower($module), 0).'/doc';
			$dirofmoduletmp = dol_buildpath(strtolower($module), 0).'/doc/temp';
			$outputfiledoc = $dirofmoduledoc.'/'.$FILENAMEDOC;
			if ($dirofmoduledoc) {
				if (!dol_is_dir($dirofmoduledoc)) {
					dol_mkdir($dirofmoduledoc);
				}
				if (!dol_is_dir($dirofmoduletmp)) {
					dol_mkdir($dirofmoduletmp);
				}
				if (!is_writable($dirofmoduletmp)) {
					$this->error = 'Dir '.$dirofmoduletmp.' does not exists or is not writable';
					return -1;
				}

				if (!getDolGlobalString('MODULEBUILDER_ASCIIDOCTOR') && !getDolGlobalString('MODULEBUILDER_ASCIIDOCTORPDF')) {
					$this->error = 'Setup of module ModuleBuilder not complete';
					return -1;
				}

				// Copy some files into temp directory, so instruction include::ChangeLog.md[] will works inside the asciidoc file.
				dol_copy($dirofmodule.'/README.md', $dirofmoduletmp.'/README.md', '0', 1);
				dol_copy($dirofmodule.'/ChangeLog.md', $dirofmoduletmp.'/ChangeLog.md', '0', 1);

				// Replace into README.md and ChangeLog.md (in case they are included into documentation with tag __README__ or __CHANGELOG__)
				$arrayreplacement = array();
				$arrayreplacement['/^#\s.*/m'] = ''; // Remove first level of title into .md files
				$arrayreplacement['/^#/m'] = '##'; // Add on # to increase level

				dolReplaceInFile($dirofmoduletmp.'/README.md', $arrayreplacement, '', '0', 0, 1);
				dolReplaceInFile($dirofmoduletmp.'/ChangeLog.md', $arrayreplacement, '', '0', 0, 1);


				$destfile = $dirofmoduletmp.'/'.$FILENAMEASCII;

				$fhandle = fopen($destfile, 'w+');
				if ($fhandle) {
					$specs = dol_dir_list(dol_buildpath(strtolower($module).'/doc', 0), 'files', 1, '(\.md|\.asciidoc)$', array('\/temp\/'));

					$i = 0;
					foreach ($specs as $spec) {
						if (preg_match('/notindoc/', $spec['relativename'])) {
							continue; // Discard file
						}
						if (preg_match('/example/', $spec['relativename'])) {
							continue; // Discard file
						}
						if (preg_match('/disabled/', $spec['relativename'])) {
							continue; // Discard file
						}

						$pathtofile = strtolower($module).'/doc/'.$spec['relativename'];
						$format = 'asciidoc';
						if (preg_match('/\.md$/i', $spec['name'])) {
							$format = 'markdown';
						}

						$filecursor = @file_get_contents($spec['fullname']);
						if ($filecursor) {
							fwrite($fhandle, ($i ? "\n<<<\n\n" : "").$filecursor."\n");
						} else {
							$this->error = 'Failed to concat content of file '.$spec['fullname'];
							return -1;
						}

						$i++;
					}

					fclose($fhandle);

					$contentreadme = file_get_contents($dirofmoduletmp.'/README.md');
					$contentchangelog = file_get_contents($dirofmoduletmp.'/ChangeLog.md');

					include DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';

					//var_dump($phpfileval['fullname']);
					$arrayreplacement = array(
						'mymodule' => strtolower($module),
						'MyModule' => $module,
						'MYMODULE' => strtoupper($module),
						'My module' => $module,
						'my module' => $module,
						'Mon module' => $module,
						'mon module' => $module,
						'htdocs/modulebuilder/template' => strtolower($module),
						'__MYCOMPANY_NAME__' => $mysoc->name,
						'__KEYWORDS__' => $module,
						'__USER_FULLNAME__' => $user->getFullName($langs),
						'__USER_EMAIL__' => $user->email,
						'__YYYY-MM-DD__' => dol_print_date($now, 'dayrfc'),
						'---Put here your own copyright and developer email---' => dol_print_date($now, 'dayrfc').' '.$user->getFullName($langs).($user->email ? ' <'.$user->email.'>' : ''),
						'__DATA_SPECIFICATION__' => 'Not yet available',
						'__README__' => dolMd2Asciidoc($contentreadme),
						'__CHANGELOG__' => dolMd2Asciidoc($contentchangelog),
					);

					// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
					dolReplaceInFile($destfile, $arrayreplacement);
				}

				// Launch doc generation
				$currentdir = getcwd();
				chdir($dirofmodule);

				require_once DOL_DOCUMENT_ROOT.'/core/class/utils.class.php';
				$utils = new Utils($this->db);

				// Build HTML doc
				$command = getDolGlobalString('MODULEBUILDER_ASCIIDOCTOR') . ' '.$destfile.' -n -o '.$dirofmoduledoc.'/'.$FILENAMEDOC;
				$outfile = $dirofmoduletmp.'/out.tmp';

				$resarray = $utils->executeCLI($command, $outfile);
				if ($resarray['result'] != '0') {
					$this->error = $resarray['error'].' '.$resarray['output'];
					$this->errors[] = $this->error;
				}
				$result = ($resarray['result'] == 0) ? 1 : 0;
				if ($result == 0) {
					// Add a human readable message to the raw output of the command
					$this->error = $langs->trans("ErrorFailToGenerateFile", $FILENAMEDOC);
					$this->errors[] = $this->error;
				}

				// Build PDF doc
				$command = getDolGlobalString('MODULEBUILDER_ASCIIDOCTORPDF') . ' '.$destfile.' -n -o '.$dirofmoduledoc.'/'.$FILENAMEDOCPDF;
				$outfile = $dirofmoduletmp.'/outpdf.tmp';
				$resarray = $utils->executeCLI($command, $outfile);
				if ($resarray['result'] != '0') {
					$this->error = $resarray['error'].' '.$resarray['output'];
					$this->errors[] = $this->error;
				}
				$result = ($resarray['result'] == 0) ? 1 : 0;
				if ($result == 0) {
					// Add a human readable message to the raw output of the command
					$this->error = $langs->trans("ErrorFailToGenerateFile", $FILENAMEDOCPDF);
					$this->errors[] = $this->error;
				}

				chdir($currentdir);
			} else {
				$result = 0;
			}

			if ($result > 0) {
				return 1;
			} else {
				$error++;
			}
		} else {
			$error++;
			$langs->load("errors");
			$this->error = $langs->trans("ErrorCheckVersionIsDefined");
		}

		return -1;
	}

	/**
	 * This saves syslog files and compresses older ones.
	 * Nb of archive to keep is defined into $conf->global->SYSLOG_FILE_SAVES
	 * CAN BE A CRON TASK
	 *
	 * @return	int						0 if OK, < 0 if KO
	 */
	public function compressSyslogs()
	{
		global $conf;

		if (empty($conf->loghandlers['mod_syslog_file'])) { // File Syslog disabled
			return 0;
		}

		if (!function_exists('gzopen')) {
			$this->error = 'Support for gzopen not available in this PHP';
			return -1;
		}

		require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

		$nbSaves = intval(getDolGlobalString('SYSLOG_FILE_SAVES', 10));

		if (!getDolGlobalString('SYSLOG_FILE')) {
			$mainlogdir = DOL_DATA_ROOT;
			$mainlog = 'dolibarr.log';
		} else {
			$mainlogfull = str_replace('DOL_DATA_ROOT', DOL_DATA_ROOT, getDolGlobalString('SYSLOG_FILE'));
			$mainlogdir = dirname($mainlogfull);
			$mainlog = basename($mainlogfull);
		}

		$tabfiles = dol_dir_list(DOL_DATA_ROOT, 'files', 0, '^(dolibarr_.+|odt2pdf)\.log$'); // Also handle other log files like dolibarr_install.log
		$tabfiles[] = array('name' => $mainlog, 'path' => $mainlogdir);

		foreach ($tabfiles as $file) {
			$logname = $file['name'];
			$logpath = $file['path'];

			if (dol_is_file($logpath.'/'.$logname) && dol_filesize($logpath.'/'.$logname) > 0) {	// If log file exists and is not empty
				// Handle already compressed files to rename them and add +1

				$filter = '^'.preg_quote($logname, '/').'\.([0-9]+)\.gz$';

				$gzfilestmp = dol_dir_list($logpath, 'files', 0, $filter);
				$gzfiles = array();

				foreach ($gzfilestmp as $gzfile) {
					$tabmatches = array();
					preg_match('/'.$filter.'/i', $gzfile['name'], $tabmatches);

					$numsave = intval($tabmatches[1]);

					$gzfiles[$numsave] = $gzfile;
				}

				krsort($gzfiles, SORT_NUMERIC);

				foreach ($gzfiles as $numsave => $dummy) {
					if (dol_is_file($logpath.'/'.$logname.'.'.($numsave + 1).'.gz')) {
						return -2;
					}

					if ($numsave >= $nbSaves) {
						dol_delete_file($logpath.'/'.$logname.'.'.$numsave.'.gz', 0, 0, 0, null, false, 0);
					} else {
						dol_move($logpath.'/'.$logname.'.'.$numsave.'.gz', $logpath.'/'.$logname.'.'.($numsave + 1).'.gz', '0', 1, 0, 0);
					}
				}

				// Compress current file and recreate it

				if ($nbSaves > 0) {			// If $nbSaves is 1, we keep 1 archive .gz file, If 2, we keep 2 .gz files
					$gzfilehandle = gzopen($logpath.'/'.$logname.'.1.gz', 'wb9');

					if (empty($gzfilehandle)) {
						$this->error = 'Failted to open file '.$logpath.'/'.$logname.'.1.gz';
						return -3;
					}

					$sourcehandle = fopen($logpath.'/'.$logname, 'r');

					if (empty($sourcehandle)) {
						$this->error = 'Failed to open file '.$logpath.'/'.$logname;
						return -4;
					}

					while (!feof($sourcehandle)) {
						gzwrite($gzfilehandle, fread($sourcehandle, 512 * 1024)); // Read 512 kB at a time
					}

					fclose($sourcehandle);
					gzclose($gzfilehandle);

					dolChmod($logpath.'/'.$logname.'.1.gz');
				}

				dol_delete_file($logpath.'/'.$logname, 0, 0, 0, null, false, 0);

				// Create empty file
				$newlog = fopen($logpath.'/'.$logname, 'a+');
				fclose($newlog);

				//var_dump($logpath.'/'.$logname." - ".octdec(empty($conf->global->MAIN_UMASK)?'0664':$conf->global->MAIN_UMASK));
				dolChmod($logpath.'/'.$logname);
			}
		}

		$this->output = 'Archive log files (keeping last SYSLOG_FILE_SAVES='.$nbSaves.' files) done.';
		return 0;
	}

	/**	Backup the db OR just a table without mysqldump binary, with PHP only (does not require any exec permission)
	 *	Author: David Walsh (http://davidwalsh.name/backup-mysql-database-php)
	 *	Updated and enhanced by Stephen Larroque (lrq3000) and by the many commentators from the blog
	 *	Note about foreign keys constraints: for Dolibarr, since there are a lot of constraints and when imported the tables will be inserted in the dumped order, not in constraints order, then we ABSOLUTELY need to use SET FOREIGN_KEY_CHECKS=0; when importing the sql dump.
	 *	Note2: db2SQL by Howard Yeend can be an alternative, by using SHOW FIELDS FROM and SHOW KEYS FROM we could generate a more precise dump (eg: by getting the type of the field and then precisely outputting the right formatting - in quotes, numeric or null - instead of trying to guess like we are doing now).
	 *
	 *	@param	string	$outputfile		Output file name
	 *	@param	string	$tables			Table name or '*' for all
	 *	@return	int						Return integer <0 if KO, >0 if OK
	 */
	public function backupTables($outputfile, $tables = '*')
	{
		global $db, $langs;
		global $errormsg;
		global $dolibarr_main_db_character_set;

		// Set to UTF-8. Use utf8mb4 when the database uses it, as with utf8 the 4-byte
		// characters (emojis...) are read as '?' and are lost when the dump is restored.
		$charset = ($dolibarr_main_db_character_set == 'utf8mb4' ? 'utf8mb4' : 'utf8');
		$sanitizedcharset = $db->sanitize($charset);
		if (is_a($db, 'DoliDBMysqli')) {
			/** @var DoliDBMysqli $db */
			$db->db->set_charset($charset);
		} else {
			/** @var DoliDB $db */
			$db->query('SET NAMES '.$db->sanitize($charset));
			$db->query('SET CHARACTER SET '.$db->sanitize($charset));
		}

		//get all of the tables
		if ($tables == '*') {
			$tables = array();
			$result = $db->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'');
			while ($row = $db->fetch_row($result)) {
				$tables[] = $row[0];
			}
		} else {
			$tables = is_array($tables) ? $tables : explode(',', $tables);
		}

		//cycle through
		$handle = fopen($outputfile, 'w+');
		if (fwrite($handle, '') === false) {
			$langs->load("errors");
			dol_syslog("Failed to open file ".$outputfile, LOG_ERR);
			$errormsg = $langs->trans("ErrorFailedToWriteInDir");
			return -1;
		}

		// Read all the tables inside one transaction, so the dump is a consistent snapshot of the
		// database even if data is changed during the backup (same as mysqldump --single-transaction).
		// Only reads (SHOW CREATE TABLE, SELECT) are done inside it.
		$db->begin();

		// Print headers and global mysql config vars
		$sqlhead = '';
		$sqlhead .= "-- ".$db::LABEL." dump via php with Dolibarr ".DOL_VERSION."
--
-- Host: ".$db->db->host_info."    Database: ".$db->database_name."
-- ------------------------------------------------------
-- Server version	".$db->db->server_info."

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES ".$sanitizedcharset." */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

";

		if (GETPOST("nobin_disable_fk")) {
			$sqlhead .= "SET FOREIGN_KEY_CHECKS=0;\n";
		}
		//$sqlhead .= "SET SQL_MODE=\"NO_AUTO_VALUE_ON_ZERO\";\n";
		if (GETPOST("nobin_use_transaction")) {
			$sqlhead .= "SET AUTOCOMMIT=0;\nSTART TRANSACTION;\n";
		}

		fwrite($handle, $sqlhead);

		$ignore = '';
		if (GETPOST("nobin_sql_ignore")) {
			$ignore = 'IGNORE ';
		}
		$delayed = '';
		if (GETPOST("nobin_delayed")) {
			$delayed = 'DELAYED ';
		}

		// Process each table and print their definition + their datas
		foreach ($tables as $table) {
			// Saving the table structure
			fwrite($handle, "\n--\n-- Table structure for table `".$table."`\n--\n");

			if (GETPOST("nobin_drop")) {
				fwrite($handle, "DROP TABLE IF EXISTS `".$table."`;\n"); // Dropping table if exists prior to re create it
			}
			fwrite($handle, "/*!40101 SET @saved_cs_client     = @@character_set_client */;\n");
			fwrite($handle, "/*!40101 SET character_set_client = ".$sanitizedcharset." */;\n");
			$resqldrop = $db->query('SHOW CREATE TABLE '.$table);
			$row2 = $db->fetch_row($resqldrop);
			if (empty($row2[1])) {
				fwrite($handle, "\n-- WARNING: Show create table ".$table." return empty string when it should not.\n");
			} else {
				fwrite($handle, $row2[1].";\n");
				//fwrite($handle,"/*!40101 SET character_set_client = @saved_cs_client */;\n\n");

				// Dumping the data (locking the table and disabling the keys check while doing the process)
				fwrite($handle, "\n--\n-- Dumping data for table `".$table."`\n--\n");
				if (!GETPOST("nobin_nolocks")) {
					fwrite($handle, "LOCK TABLES `".$table."` WRITE;\n"); // Lock the table before inserting data (when the data will be imported back)
				}
				if (GETPOST("nobin_disable_fk")) {
					fwrite($handle, "ALTER TABLE `".$table."` DISABLE KEYS;\n");
				} else {
					fwrite($handle, "/*!40000 ALTER TABLE `".$table."` DISABLE KEYS */;\n");
				}

				$sql = "SELECT * FROM ".$table; // Here SELECT * is allowed because we don't have definition of columns to take
				$result = $db->query($sql);
				while ($row = $db->fetch_row($result)) {
					// For each row of data we print a line of INSERT
					fwrite($handle, "INSERT ".$delayed.$ignore."INTO ".$table." VALUES (");
					$columns = count($row);
					for ($j = 0; $j < $columns; $j++) {
						// Processing each columns of the row to ensure that we correctly save the value (eg: add quotes for string - in fact we add quotes for everything, it's easier)
						if ($row[$j] == null && !is_string($row[$j])) {
							// IMPORTANT: if the field is NULL we set it NULL
							$row[$j] = 'NULL';
						} elseif (is_string($row[$j]) && $row[$j] == '') {
							// if it's an empty string, we set it as an empty string
							$row[$j] = "''";
						} elseif (is_numeric($row[$j]) && !strcmp((string) $row[$j], (string) ((float) $row[$j] + 0))) { // test if it's a numeric type and the numeric version ($nb+0) == string version (eg: if we have 01, it's probably not a number but rather a string, else it would not have any leading 0)
							// if it's a number, we return it as-is
							//	                    $row[$j] = $row[$j];
						} else { // else for all other cases we escape the value and put quotes around
							$row[$j] = addslashes($row[$j]);
							$row[$j] = preg_replace("#\n#", "\\n", $row[$j]);
							$row[$j] = "'".$row[$j]."'";
						}
					}
					fwrite($handle, implode(',', $row).");\n");
				}
				if (GETPOST("nobin_disable_fk")) {
					fwrite($handle, "ALTER TABLE `".$table."` ENABLE KEYS;\n"); // Enabling back the keys/index checking
				}
				if (!GETPOST("nobin_nolocks")) {
					fwrite($handle, "UNLOCK TABLES;\n"); // Unlocking the table
				}
				fwrite($handle, "\n\n\n");
			}
		}

		/* Backup Procedure structure*/
		/*
		 $result = $db->query('SHOW PROCEDURE STATUS');
		 if ($db->num_rows($result) > 0)
		 {
		 while ($row = $db->fetch_row($result)) { $procedures[] = $row[1]; }
		 foreach($procedures as $proc)
		 {
		 fwrite($handle,"DELIMITER $$\n\n");
		 fwrite($handle,"DROP PROCEDURE IF EXISTS '$name'.'$proc'$$\n");
		 $resqlcreateproc=$db->query("SHOW CREATE PROCEDURE '$proc'");
		 $row2 = $db->fetch_row($resqlcreateproc);
		 fwrite($handle,"\n".$row2[2]."$$\n\n");
		 fwrite($handle,"DELIMITER ;\n\n");
		 }
		 }
		 */
		/* Backup Procedure structure*/

		// Write the footer (restore the previous database settings)
		$sqlfooter = "\n\n";
		if (GETPOST("nobin_use_transaction")) {
			$sqlfooter .= "COMMIT;\n";
		}
		if (GETPOST("nobin_disable_fk")) {
			$sqlfooter .= "SET FOREIGN_KEY_CHECKS=1;\n";
		}
		$sqlfooter .= "\n\n-- Dump completed on ".date('Y-m-d G-i-s');
		fwrite($handle, $sqlfooter);

		fclose($handle);

		$db->commit();

		return 1;
	}

	/**
	 *  Make a send last backup of database or fil in param
	 *  CAN BE A CRON TASK
	 *
	 *	@param 	string	$sendto              Recipients emails
	 *	@param 	string  $from                Sender email
	 *	@param 	string	$subject             Topic/Subject of mail
	 *	@param 	string	$message             Message
	 *	@param 	string	$filename		     List of files to attach (full path of filename on file system)
	 * 	@param 	string	$filter			     Filter file send
	 * 	@param 	int 	$sizelimit			 Limit size to send file
	 *  @return	int						     0 if OK, < 0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function sendBackup($sendto = '', $from = '', $subject = '', $message = '', $filename = '', $filter = '', $sizelimit = 100000000)
	{
		global $conf, $langs;
		global $dolibarr_main_url_root;

		$filepath = '';
		$filesize = -1;
		$output = '';
		$error = 0;
		$mimetype = '';

		if (!empty($from)) {
			$from = dol_escape_htmltag($from);
		} elseif (getDolGlobalString('MAIN_MAIL_EMAIL_FROM')) {
			$from = dol_escape_htmltag(getDolGlobalString('MAIN_MAIL_EMAIL_FROM'));
		} else {
			$error++;
		}

		if (!empty($sendto)) {
			$sendto = dol_escape_htmltag($sendto);
		} elseif (getDolGlobalString('MAIN_INFO_SOCIETE_MAIL')) {
			$sendto = dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_MAIL'));
		} else {
			$error++;
		}

		if (!empty($subject)) {
			$subject = dol_escape_htmltag($subject);
		} else {
			$subject = dol_escape_htmltag($langs->trans('MakeSendLocalDatabaseDumpShort'));
		}

		if (empty($message)) {
			$message = dol_escape_htmltag($langs->trans('MakeSendLocalDatabaseDumpShort'));
		}

		$tmpfiles = array();
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		if ($filename) {
			if (dol_is_file($conf->admin->dir_output.'/backup/'.$filename)) {
				$tmpfiles = dol_most_recent_file($conf->admin->dir_output.'/backup', $filename);
			}
		} else {
			$tmpfiles = dol_most_recent_file($conf->admin->dir_output.'/backup', $filter);
		}
		if ($tmpfiles && is_array($tmpfiles)) {
			foreach ($tmpfiles as $key => $val) {
				if ($key  == 'fullname') {
					$filepath = array($val);
					$filesize = dol_filesize($val);
				}
				if ($key  == 'type') {
					$mimetype = array($val);
				}
				if ($key  == 'relativename') {
					$filename = array($val);
				}
			}
		}

		if ($filepath) {
			if ($filesize > $sizelimit) {
				$message .= '<br>'.$langs->trans("BackupIsTooLargeSend");
				$documenturl =  $dolibarr_main_url_root.'/document.php?modulepart=systemtools&atachement=1&file=backup/'.urlencode($filename[0]);
				$message .= '<br><a href='.$documenturl.'>Download link</a>';
				$filepath = '';
				$mimetype = '';
				$filename = '';
			}
		} else {
			$output = 'No backup file found';
			$error++;
		}

		$mailfile = null;
		if (!$error) {
			include_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';
			$mailfile = new CMailFile($subject, $sendto, $from, $message, $filepath, $mimetype, $filename, '', '', 0, 1);
			// $mailfile = new CMailFile($subject, $sendto, $from, $message, $filepath, $mimetype, $filename, '', '', 0, 1);
			if ($mailfile->error) {
				$error++;
				$output = $mailfile->error;
			}
		}

		$result = false;
		$output = '';
		if (!$error && $mailfile !== null) {
			$result = $mailfile->sendfile();
			if (!$result) {
				$error++;
				$output = $mailfile->error;
			}
		}

		dol_syslog(__METHOD__, LOG_DEBUG);

		$this->error = "Error sending backup file ".((string) $error);
		$this->output = $output;

		if ($result) {
			return 0;
		} else {
			return -1;
		}
	}

	/**
	 *  Clean unfinished cronjob in processing when pid is no longer present in the system
	 *  CAN BE A CRON TASK
	 *
	 * @return    int                               0 if OK, < 0 if KO (this function is used also by cron so only 0 is OK)
	 * @throws Exception
	 */
	public function cleanUnfinishedCronjob()
	{
		global $db, $user;
		dol_syslog("Utils::cleanUnfinishedCronjob Starting cleaning");

		// Import Cronjob class if not present
		require_once DOL_DOCUMENT_ROOT . '/cron/class/cronjob.class.php';

		// Get this job object
		$this_job = new Cronjob($db);
		$this_job->fetch(-1, 'Utils', 'cleanUnfinishedCronjob');
		if (empty($this_job->id) || !empty($this_job->error)) {
			dol_syslog("Utils::cleanUnfinishedCronjob Unable to fetch himself: ".$this_job->error, LOG_ERR);
			return -1;
		}

		// Set this job processing to 0 to avoid being locked by his processing state
		$this_job->processing = 0;
		if ($this_job->update($user) < 0) {
			dol_syslog("Utils::cleanUnfinishedCronjob Unable to update himself: ".implode(', ', $this_job->errors), LOG_ERR);
			return -1;
		}

		$cron_job = new Cronjob($db);
		$cron_job->fetchAll('DESC', 't.rowid', 100, 0, 1, '', 1);	// Fetch jobs that are currently running

		// Iterate over all jobs in processing (this can't be this job since his state is set to 0 before)
		foreach ($cron_job->lines as $job_line) {
			// Avoid job with no PID
			if (empty($job_line->pid)) {
				dol_syslog("Utils::cleanUnfinishedCronjob Cronjob ".$job_line->id." don't have a PID", LOG_DEBUG);
				continue;
			}

			$job = new Cronjob($db);
			$job->fetch($job_line->id);
			if (empty($job->id) || !empty($job->error)) {
				dol_syslog("Utils::cleanUnfinishedCronjob Cronjob ".$job_line->id." can't be fetch: ".$job->error, LOG_ERR);
				continue;
			}

			$is_running = false;
			if (function_exists('posix_kill')) {
				// Calling posix_kill with the 0 kill signal will return true if the process is running, false otherwise.
				$is_running = posix_kill((int) $job->pid, 0);
			} elseif (stripos(PHP_OS, 'WIN') === 0) {
				// On Windows, use tasklist to check if the process PID is still running
				$resultCLI = $this->executeCLI('tasklist /FI "PID eq ' . ((int) $job->pid) . '"', '');
				if (!empty($resultCLI['output']) && stripos($resultCLI['output'], (string) ((int) $job->pid)) !== false) {
					$is_running = true;
				}
			}

			if (!$is_running) {
				// Clean processing and pid values
				$job->processing = 0;
				$job->pid = null;

				// Set last result as an error and add the reason on the last output
				$job->lastresult = strval(-1);
				$job->lastoutput = 'Job killed by job cleanUnfinishedCronjob';

				if ($job->update($user) < 0) {
					dol_syslog("Utils::cleanUnfinishedCronjob Cronjob ".$job_line->id." can't be updated: ".implode(', ', $job->errors), LOG_ERR);
					continue;
				}
				dol_syslog("Utils::cleanUnfinishedCronjob Cronjob ".$job_line->id." cleaned");
			}
		}

		dol_syslog("Utils::cleanUnfinishedCronjob Cleaning completed");
		return 0;
	}
}
