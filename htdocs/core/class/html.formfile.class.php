<?php

/* Copyright (C) 2008-2013	Laurent Destailleur	<eldy@users.sourceforge.net>
 * Copyright (C) 2010-2014	Regis Houssin		<regis.houssin@inodbox.com>
 * Copyright (C) 2010-2016	Juanjo Menent		<jmenent@2byte.es>
 * Copyright (C) 2013		Charles-Fr BENKE	<charles.fr@benke.fr>
 * Copyright (C) 2013		Cédric Salvador		<csalvador@gpcsolutions.fr>
 * Copyright (C) 2014		Marcos García		<marcosgdf@gmail.com>
 * Copyright (C) 2015		Bahfir Abbes		<bafbes@gmail.com>
 * Copyright (C) 2016-2017	Ferran Marcet		<fmarcet@2byte.es>
 * Copyright (C) 2019-2026  Frédéric France     <frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW					<mdeweerd@users.noreply.github.com>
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
 *	\file       htdocs/core/class/html.formfile.class.php
 *  \ingroup    core
 *	\brief      File of class to offer components to list and upload files
 */


/**
 *	Class to offer components to list and upload files
 */
class FormFile
{
	/**
	 * @var DoliDB
	 */
	private $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error;

	/**
	 * @var int
	 */
	public $numoffiles;
	/**
	 * @var array{nboffiles:int,extensions:array<string,int>,files:string[]} Used to return information by function getDocumentsLink
	 */
	public $infofiles;


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numoffiles = 0;
	}

	/**
	 * Return a detached form used to post selected documents to document.php.
	 *
	 * @param	string	$formid		HTML form id
	 * @param	string	$modulepart	Module part
	 * @param	int		$entity		Entity id
	 * @return	string
	 */
	private function getDocumentDownloadSelectionFormHtml($formid, $modulepart, $entity)
	{
		// Keep the batch-download form detached: document lists may already be rendered inside rename or generation forms.
		return implode('', array(
			'<form id="',
			dol_escape_htmltag($formid),
			'" class="hidden" action="',
			DOL_URL_ROOT,
			'/document.php" method="POST">',
			'<input type="hidden" name="token" value="',
			newToken(),
			'">',
			'<input type="hidden" name="action" value="downloadselected">',
			'<input type="hidden" name="modulepart" value="',
			dol_escape_htmltag($modulepart),
			'">',
			'<input type="hidden" name="entity" value="',
			(int) $entity,
			'">',
			'</form>',
		));
	}

	/**
	 * Return the title button used to download selected documents as a ZIP file.
	 *
	 * @param	string	$formid		HTML form id
	 * @return	string
	 */
	private function getDocumentDownloadSelectionButtonHtml($formid)
	{
		global $langs;

		$title = $langs->trans('DownloadSelectedDocumentsZip');

		// The button starts disabled visually and is enabled by JavaScript as soon as at least one file is selected.
		return dolGetButtonTitle(
			$title,
			'',
			'fa fa-download',
			'javascript:void(0);',
			'',
			1,
			array(
				'morecss' => 'document-download-selected-button refused',
				'attr' => array(
					'data-download-form' => $formid,
					'data-title-base' => $title,
					'aria-disabled' => 'true',
					'aria-label' => $title,
				),
			)
		);
	}

	/**
	 * Return a checkbox used to select one document for batch download.
	 *
	 * @param	string	$formid		HTML form id
	 * @param	string	$modulepart	Module part
	 * @param	string	$filepath	Relative file path
	 * @param	int		$entity		Entity id
	 * @param	string	$htmlid		HTML checkbox id
	 * @return	string
	 */
	private function getDocumentDownloadSelectionCheckboxHtml($formid, $modulepart, $filepath, $entity, $htmlid)
	{
		global $langs;

		$payload = base64_encode((string) json_encode(array(
			'modulepart' => (string) $modulepart,
			'file' => (string) $filepath,
			'entity' => (int) $entity,
		)));
		$title = $langs->trans('SelectDocumentForDownload');

		// The encoded payload is only a compact client-side carrier; document.php revalidates access before reading the file.
		return '<input type="checkbox" class="documentdownloadselect" form="'.dol_escape_htmltag($formid).'" name="selecteddocuments[]" value="'.dol_escape_htmltag($payload).'" id="'.dol_escape_htmltag($htmlid).'" title="'.dol_escape_htmltag($title).'" aria-label="'.dol_escape_htmltag($title).'">';
	}

	/**
	 * Return the select-all checkbox for a document list.
	 *
	 * @param	string	$formid		HTML form id
	 * @param	string	$htmlid		HTML checkbox id
	 * @return	string
	 */
	private function getDocumentDownloadSelectionAllCheckboxHtml($formid, $htmlid)
	{
		global $langs;

		$title = $langs->trans('SelectAllDocumentsForDownload');

		// This checkbox is a UI control only. It has no name so it is never submitted as a document selection.
		return '<input type="checkbox" class="documentdownloadselectall" data-download-form="'.dol_escape_htmltag($formid).'" id="'.dol_escape_htmltag($htmlid).'" title="'.dol_escape_htmltag($title).'" aria-label="'.dol_escape_htmltag($title).'">';
	}

	/**
	 * Return URL to force a document download as an HTTP attachment.
	 *
	 * @param	string	$modulepart	Module part
	 * @param	string	$filepath	Relative file path
	 * @param	int		$entity		Entity id
	 * @return	string
	 */
	private function getDocumentForceDownloadUrl($modulepart, $filepath, $entity)
	{
		// Keep the existing preview link untouched and provide a separate explicit attachment download URL.
		return DOL_URL_ROOT.'/document.php?modulepart='.urlencode($modulepart).'&entity='.((int) $entity).'&file='.urlencode($filepath).'&attachment=1&forcedownload=1';
	}

	/**
	 * Return the JavaScript used to manage document batch selection.
	 *
	 * @return	string
	 */
	private function getDocumentDownloadSelectionScript()
	{
		static $scriptalreadyprinted = false;

		if ($scriptalreadyprinted) {
			return '';
		}
		$scriptalreadyprinted = true;

		return '<script nonce="'.getNonce().'">
		jQuery(function() {
			// Each document block owns a distinct detached form, so selection state must be scoped by form id.
			function updateDocumentDownloadSelection(formId) {
				var $items = jQuery(".documentdownloadselect").filter(function() {
					return jQuery(this).attr("form") === formId;
				});
				var $checked = $items.filter(":checked");
				var count = $checked.length;
				var $button = jQuery(".document-download-selected-button").filter(function() {
					return jQuery(this).attr("data-download-form") === formId;
				});
				var disabled = count === 0;
				var title = $button.attr("data-title-base") || $button.attr("title") || "";

				$button.toggleClass("refused", disabled);
				$button.attr("aria-disabled", disabled ? "true" : "false");
				if (title) {
					$button.attr("title", count > 0 ? title + " (" + count + ")" : title);
					$button.attr("aria-label", count > 0 ? title + " (" + count + ")" : title);
				}

				var $selectAll = jQuery(".documentdownloadselectall").filter(function() {
					return jQuery(this).attr("data-download-form") === formId;
				});
				if ($selectAll.length) {
					$selectAll.prop("checked", $items.length > 0 && count === $items.length);
					$selectAll.prop("indeterminate", count > 0 && count < $items.length);
				}
			}

			// Replace only our handlers when an ECM fragment is loaded again by Ajax.
			jQuery(document).off("change.documentDownloadSelection", ".documentdownloadselect").on("change.documentDownloadSelection", ".documentdownloadselect", function() {
				updateDocumentDownloadSelection(jQuery(this).attr("form"));
			});

			// Select-all checkboxes only toggle files that belong to the same detached form.
			jQuery(document).off("change.documentDownloadSelection", ".documentdownloadselectall").on("change.documentDownloadSelection", ".documentdownloadselectall", function() {
				var formId = jQuery(this).attr("data-download-form");
				jQuery(".documentdownloadselect").filter(function() {
					return jQuery(this).attr("form") === formId;
				}).prop("checked", jQuery(this).is(":checked"));
				updateDocumentDownloadSelection(formId);
			});

			// Submit through the real form so Dolibarr receives the CSRF token and selected file payloads normally.
			jQuery(document).off("click.documentDownloadSelection", ".document-download-selected-button").on("click.documentDownloadSelection", ".document-download-selected-button", function(e) {
				e.preventDefault();
				var formId = jQuery(this).attr("data-download-form");
				if (jQuery(this).attr("aria-disabled") === "true") {
					return false;
				}
				var form = document.getElementById(formId);
				if (form) {
					form.submit();
				}
				return false;
			});

			// Initialize every rendered block, including pages with several document zones.
			jQuery(".documentdownloadselectall").each(function() {
				updateDocumentDownloadSelection(jQuery(this).attr("data-download-form"));
			});
		});
		</script>';
	}

	/**
	 * Show an image with feature to edit it
	 *
	 * @param	string	$htmlname				HTML name
	 * @param 	string 	$modulepart				Module part
	 * @param 	string 	$dirformainimage		Main directory of module
	 * @param 	string 	$subdirformainimage		Subdirectory into main directory. Often '', can be 'logos/'.
	 * @param 	string 	$fileformainimage		File name of image to show
	 * @return	string							HTML code to show and edit image
	 */
	public function showImageToEdit(string $htmlname, string $modulepart, string $dirformainimage, string $subdirformainimage, string $fileformainimage)
	{
		global $langs;

		include_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
		include_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

		$tmparraysize = getDefaultImageSizes();
		$maxwidthsmall = $tmparraysize['maxwidthsmall'];
		$maxheightsmall = $tmparraysize['maxheightsmall'];
		$maxwidthmini = $tmparraysize['maxwidthmini'];
		$maxheightmini = $tmparraysize['maxheightmini'];
		$quality = $tmparraysize['quality'];

		$imgheight = 80;
		$imgwidth = 200;
		$max = 'max-';
		if ($htmlname == 'logo_squarred') {
			$imgheight = 80;
			$imgwidth = 80;
			$max = '';
		}

		$maxfilesizearray = getMaxFileSizeArray();
		$maxmin = $maxfilesizearray['maxmin'];
		$fileformainimagesmall = getImageFileNameForSize($fileformainimage, '_small');	// This include the "thumbs/..." in path
		$fileformainimagemini = getImageFileNameForSize($fileformainimage, '_mini');	// This include the "thumbs/..." in path

		$out = '';

		$out .= '<div class="centpercent nobordernopadding valignmiddle"><div class="inline-block marginrightonly">';
		if ($maxmin > 0) {
			$out .= '<input type="hidden" name="MAX_FILE_SIZE" value="'.($maxmin * 1024).'">';	// MAX_FILE_SIZE must precede the field type=file
		}
		$out .= '<input type="file" class="flat minwidth100 maxwidthinputfileonsmartphone" name="'.$htmlname.'" id="'.$htmlname.'" accept="image/*">';
		$out .= '</div>';
		if (!empty($fileformainimagesmall)) {
			$out .= '<div class="inline-block valignmiddle marginrightonly">';
			$out .= '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?action=remove'.$htmlname.'&token='.newToken().'">'.img_delete($langs->trans("Delete"), '', 'marginleftonly').'</a>';
			$out .= '</div>';
			if (file_exists($dirformainimage.'/'.$subdirformainimage.$fileformainimagesmall)) {
				$out .= '<div class="inline-block valignmiddle marginrightonly">';
				$out .= '<img id="'.$htmlname.'" style="'.$max.'height: '.$imgheight.'px; '.$max.'width: '.$imgwidth.'px;" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.$modulepart.'&file='.urlencode($subdirformainimage.$fileformainimagesmall).'">';
				$out .= '</div>';
			} elseif (!empty($fileformainimage)) {
				// Regenerate the thumbs
				if (!file_exists($dirformainimage.'/'.$subdirformainimage.$fileformainimagemini)) {
					$imgThumbMini = vignette($dirformainimage.'/'.$subdirformainimage.$fileformainimage, $maxwidthmini, $maxheightmini, '_mini', $quality);
				}
				$imgThumbSmall = vignette($dirformainimage.'/'.$subdirformainimage.$fileformainimage, $maxwidthsmall, $maxheightsmall, '_small', $quality);
				$out .= '<div class="inline-block valignmiddle">';
				$out .= '<img id="'.$htmlname.'" style="'.$max.'height: '.$imgheight.'px; '.$max.'width: '.$imgwidth.'px;" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.$modulepart.'&file='.urlencode($subdirformainimage.'thumbs/'.basename($imgThumbSmall)).'">';
				$out .= '</div>';
			}
		} elseif (!empty($fileformainimage)) {
			if (file_exists($dirformainimage.'/'.$subdirformainimage.$fileformainimage)) {
				$out .= '<div class="inline-block valignmiddle">';
				$out .= '<img id="'.$htmlname.'" style="'.$max.'height: '.$imgheight.'px; '.$max.'width: '.$imgwidth.'px;" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.$modulepart.'&file='.urlencode($subdirformainimage.$fileformainimage).'">';
				$out .= '</div>';
				$out .= '<div class="inline-block valignmiddle marginrightonly"><a class="reposition" href="'.$_SERVER["PHP_SELF"].'?action=remove'.$htmlname.'&token='.newToken().'">'.img_delete($langs->trans("Delete"), '', 'marginleftonly').'</a></div>';
			} else {
				$out .= '<div class="inline-block valignmiddle">';
				$out .= '<img id="'.$htmlname.'" height="'.$imgheight.'" src="'.DOL_URL_ROOT.'/public/theme/common/nophoto.png" title="File has been removed from disk">';
				$out .= '</div>';
			}
		}
		$out .= '</div>';

		return $out;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Show form to upload a new file.
	 *
	 *  @param  string		$url			Url
	 *  @param  string		$title			Title zone (Title or '' or 'none')
	 *  @param  int<0,1>	$addcancel		1=Add 'Cancel' button
	 *	@param	int			$sectionid		If upload must be done inside a particular ECM section (is sectionid defined, sectiondir must not be)
	 * 	@param	int			$perm			Value of permission to allow upload
	 *  @param  int			$size          	Length of input file area. Deprecated.
	 *  @param	CommonObject|BlockedLog|BlockedLogCert|null	$object		Object to use (when attachment is done on an element)
	 *  @param	string		$options		Add an option column
	 *  @param  int<0,1>    $useajax        Use fileupload ajax (0=never, 1=if enabled, 2=always whatever is option).
	 *                                      Deprecated 2 should never be used and if 1 is used, option should not be enabled.
	 *  @param	string		$savingdocmask	Mask to use to define output filename. For example 'XXXXX-__YYYYMMDD__-__file__'
	 *  @param	int<0,1>	$linkfiles		1=Also add form to link files, 0=Do not show form to link files
	 *  @param	string		$htmlname		Name and id of HTML form ('formuserfile' by default, 'formuserfileecm' when used to upload a file in ECM)
	 *  @param	string		$accept			Specifies the types of files accepted (This is not a security check but an user interface facility. eg '.pdf,image/*' or '.png,.jpg' or 'video/*')
	 *	@param	string		$sectiondir		If upload must be done inside a particular directory (if sectiondir defined, sectionid must not be)
	 *  @param  int<0,2>    $usewithoutform 0=Default, 1=Disable <form> and <input hidden> to use in existing form area, 2=Disable the tag <form> only
	 *  @param	int<0,1>	$capture		1=Add tag capture="capture" to force use of micro or video recording to generate file. When setting this to 1, you must also provide a value for $accept.
	 *  @param	int<0,1>	$disablemulti	0=Default, 1=Disable multiple file upload
	 *  @param	int<0,1>	$nooutput		0=Output result with print, 1=Return result
	 * 	@return	int|string|array{formToUploadAFile:string,formToAddALink:string}	Return integer <0 if KO, >0 if OK, or string if $nooutput=1 or array if $nooutput=2
	 */
	public function form_attach_new_file($url, $title = '', $addcancel = 0, $sectionid = 0, $perm = 1, $size = 50, $object = null, $options = '', $useajax = 1, $savingdocmask = '', $linkfiles = 1, $htmlname = 'formuserfile', $accept = '', $sectiondir = '', $usewithoutform = 0, $capture = 0, $disablemulti = 0, $nooutput = 0)
	{
		// phpcs:enable
		global $conf, $langs, $hookmanager;
		$hookmanager->initHooks(array('formfile'));

		// Deprecation warning
		if ($useajax == 2) {
			dol_syslog(__METHOD__.": using 2 for useajax is deprecated and should be not used", LOG_WARNING);
		}

		if (!empty($conf->browser->layout) && $conf->browser->layout != 'classic') {
			$useajax = 0;
		}

		//If there is no permission and the option to hide unauthorized actions is enabled, then nothing is printed
		if (!$perm && getDolGlobalString('MAIN_BUTTON_HIDE_UNAUTHORIZED')) {
			if ($nooutput) {
				return '';
			} else {
				return 1;
			}
		}

		// Section to generate the form to upload a new file
		$out = "\n".'<!-- Start form attach new file --><div class="formattachnewfile">'."\n";

		if ($nooutput != 2) {
			if (empty($title)) {
				$title = $langs->trans("AttachANewFile");
			}
			if ($title != 'none') {
				$out .= load_fiche_titre($title, '', '');
			}
		}

		if (empty($usewithoutform)) {		// Try to avoid this and set instead the form by the caller.
			// Add a param as GET parameter to detect when POST were cleaned by PHP because a file larger than post_max_size
			$url .= (strpos($url, '?') === false ? '?' : '&').'uploadform=1';

			$out .= '<form name="'.$htmlname.'" id="'.$htmlname.'" action="'.$url.'" enctype="multipart/form-data" method="POST">'."\n";
		}
		if (empty($usewithoutform) || $usewithoutform == 2) {
			$out .= '<input type="hidden" name="token" value="'.newToken().'">'."\n";
			$out .= '<input type="hidden" id="'.$htmlname.'_section_dir" name="section_dir" value="'.$sectiondir.'">'."\n";
			$out .= '<input type="hidden" id="'.$htmlname.'_section_id"  name="section_id" value="'.$sectionid.'">'."\n";
			$out .= '<input type="hidden" name="sortfield" value="'.GETPOST('sortfield', 'aZ09comma').'">'."\n";
			$out .= '<input type="hidden" name="sortorder" value="'.GETPOST('sortorder', 'aZ09comma').'">'."\n";
			$out .= '<input type="hidden" name="page_y" value="">'."\n";
		}

		$out .= '<table class="nobordernopadding centpercent">';
		$out .= '<tr>';

		if (!empty($options)) {
			$out .= '<td>'.$options.'</td>';
		}

		$out .= '<td class="valignmiddle nowrap">';

		$maxfilesizearray = getMaxFileSizeArray();
		$max = $maxfilesizearray['max'];
		$maxmin = $maxfilesizearray['maxmin'];
		$maxphptoshow = $maxfilesizearray['maxphptoshow'];
		$maxphptoshowparam = $maxfilesizearray['maxphptoshowparam'];
		if ($maxmin > 0) {
			$out .= '<input type="hidden" name="MAX_FILE_SIZE" value="'.($maxmin * 1024).'">';	// MAX_FILE_SIZE must precede the field type=file
		}
		$out .= '<input class="flat minwidth400 maxwidth200onsmartphone maxwidthinputfileonsmartphone" type="file"';
		$out .= ((getDolGlobalString('MAIN_DISABLE_MULTIPLE_FILEUPLOAD') || $disablemulti) ? ' name="userfile"' : ' name="userfile[]" multiple');
		$out .= (!getDolGlobalString('MAIN_UPLOAD_DOC') || empty($perm) ? ' disabled' : '');
		$out .= (!empty($accept) ? ' accept="'.$accept.'"' : ' accept=""');
		$out .= (!empty($capture) ? ' capture="capture"' : '');
		$out .= '>';
		$out .= ' ';
		// Show overwrite if exists for ECM module, and everywhere when the replaced files are kept as previous versions
		if ($sectionid || getDolGlobalInt('MAIN_DOCUMENT_KEEP_VERSIONS') > 0) {
			$out .= '<span class="nowraponsmartphone"><input style="margin-right: 2px;" type="checkbox" id="overwritefile" name="overwritefile" value="1">';
			// On smartphone, use a short label to save space
			if (empty($conf->dol_optimize_smallscreen)) {
				$out .= '<label for="overwritefile" class="opacitylow paddingleft paddingright">'.$langs->trans("OverwriteIfExists").'</label>';
			} else {
				$out .= '<label for="overwritefile" class="opacitylow paddingleft paddingright" title="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("OverwriteIfExists")).'">'.$langs->trans("Overwrite").'</label>';
			}
			$out .= '</span>';
		}
		// Tooltip with max size limit, shown on the upload button
		$tooltiptext = '';
		if (getDolGlobalString('MAIN_UPLOAD_DOC') && $perm && empty($conf->dol_optimize_smallscreen)) {
			$langs->load('other');

			$menudolibarrsetupmax = $langs->transnoentitiesnoconv("Home").' - '.$langs->transnoentitiesnoconv("Setup").' - '.$langs->transnoentitiesnoconv("Security");

			$tooltiptext = $langs->trans("ThisLimitIsDefinedInSetupAt", $menudolibarrsetupmax, $max, $maxphptoshowparam, $maxphptoshow);
			if (getDolGlobalString('MAIN_SAVE_FILE_CONTENT_AS_TEXT')) {
				$tooltiptext .= '<br><br>Option to extract the file content in text to save it in database is ON <span class="opacitymedium">('.getDolGlobalString('MAIN_SAVE_FILE_CONTENT_AS_TEXT').')</span>';
			}
		}

		$out .= '<input type="submit" class="button smallpaddingimp reposition'.($tooltiptext ? ' classfortooltip' : '').'" name="sendit" value="'.$langs->trans("Upload").'"';
		$out .= ($tooltiptext ? ' title="'.dolPrintHTMLForAttribute($tooltiptext).'" data-delayfortooltip="1000"' : '');	// tooltip shown after a delay of 1s
		$out .= (!getDolGlobalString('MAIN_UPLOAD_DOC') || empty($perm) ? ' disabled' : '');
		$out .= '>';

		if ($addcancel) {
			$out .= ' &nbsp; ';
			$out .= '<input type="submit" class="button small button-cancel" name="cancel" value="'.$langs->trans("Cancel").'">';
		}

		if (!getDolGlobalString('MAIN_UPLOAD_DOC')) {
			$out .= ' ('.$langs->trans("UploadDisabled").')';
		}
		$out .= "</td></tr>";

		if ($savingdocmask) {
			//add a global variable for disable the auto renaming on upload
			$rename = getDolGlobalString('MAIN_DOC_UPLOAD_NOT_RENAME_BY_DEFAULT') ? '' : 'checked';

			$out .= '<tr>';
			if (!empty($options)) {
				$out .= '<td>'.$options.'</td>';
			}
			$out .= '<td valign="middle" class="nowrap">';
			$out .= '<input type="checkbox" '.$rename.' class="savingdocmask" name="savingdocmask" id="savingdocmask" value="'.dolPrintHTMLForAttribute($savingdocmask).'"> ';
			$out .= '<label class="opacitymedium small" for="savingdocmask">';
			$out .= $langs->trans("SaveUploadedFileWithMask", preg_replace('/__file__/', $langs->transnoentitiesnoconv("OriginFileName"), $savingdocmask), $langs->transnoentitiesnoconv("OriginFileName"));
			$out .= '</label>';
			$out .= '</td>';
			$out .= '</tr>';
		}

		$out .= "</table>";

		if (empty($usewithoutform)) {
			$out .= '</form>';
			if (empty($sectionid)) {
				$out .= '<br>';
			}
		}

		$parameters = array('socid' => (isset($GLOBALS['socid']) ? $GLOBALS['socid'] : ''), 'id' => (isset($GLOBALS['id']) ? $GLOBALS['id'] : ''), 'url' => $url, 'perm' => $perm, 'options' => $options);
		// @phan-suppress-next-line PhanTypeMismatchArgumentNullable
		$res = $hookmanager->executeHooks('formattachOptionsUpload', $parameters, $object);
		if (empty($res)) {
			$out = '<div class="'.($usewithoutform ? 'inline-block valignmiddle' : (($nooutput == 2 ? '' : 'attacharea ').'attacharea'.$htmlname)).'">'.$out.'</div>';
		}
		$out .= $hookmanager->resPrint;

		$out .= "\n</div><!-- End form class=formattachnewfile -->\n";


		$out2 = "";

		// Section to generate the form to upload a new file
		if ($linkfiles) {
			$out2 .= "\n".'<!-- Start form link new url --><div class="formlinknewurl">'."\n";

			if ($nooutput != 2) {
				$title = $langs->trans("LinkANewFile");
				$out2 .= load_fiche_titre($title, '', '');
			}

			if (empty($usewithoutform)) {
				$out2 .= '<form name="'.$htmlname.'_link" id="'.$htmlname.'_link" action="'.$url.'" method="POST">'."\n";
				$out2 .= '<input type="hidden" name="token" value="'.newToken().'">'."\n";
				$out2 .= '<input type="hidden" id="'.$htmlname.'_link_section_dir" name="link_section_dir" value="">'."\n";
				$out2 .= '<input type="hidden" id="'.$htmlname.'_link_section_id"  name="link_section_id" value="'.$sectionid.'">'."\n";
				$out2 .= '<input type="hidden" name="page_y" value="">'."\n";
			}

			$out2 .= '<div class="valignmiddle">';
			$out2 .= '<div class="inline-block" style="padding-right: 10px;">';
			if (getDolGlobalString('OPTIMIZEFORTEXTBROWSER')) {
				$out2 .= '<label for="link">'.$langs->trans("URLToLink").':</label> ';
			}
			$out2 .= '<input type="text" name="link" class="flat minwidth400imp" id="link" placeholder="'.dol_escape_htmltag($langs->trans("URLToLink")).'">';
			$out2 .= '</div>';
			$out2 .= '<div class="inline-block" style="padding-right: 10px;">';
			if (getDolGlobalString('OPTIMIZEFORTEXTBROWSER')) {
				$out2 .= '<label for="label">'.$langs->trans("Label").':</label> ';
			}
			$out2 .= '<input type="text" class="flat" name="label" id="label" placeholder="'.dol_escape_htmltag($langs->trans("Label")).'">';
			$out2 .= '<input type="hidden" name="objecttype" value="'.$object->element.'">';
			$out2 .= '<input type="hidden" name="objectid" value="'.$object->id.'">';
			$out2 .= '</div>';
			$out2 .= '<div class="inline-block" style="padding-right: 10px;">';
			$out2 .= '<input type="submit" class="button smallpaddingimp reposition" name="linkit" value="'.$langs->trans("ToLink").'"';
			$out2 .= (!getDolGlobalString('MAIN_UPLOAD_DOC') || empty($perm) ? ' disabled' : '');
			$out2 .= '>';
			$out2 .= '</div>';
			$out2 .= '</div>';
			if (empty($usewithoutform)) {
				$out2 .= '<div class="clearboth"></div>';
				$out2 .= '</form><br>';
			}

			$parameters = array('socid' => (isset($GLOBALS['socid']) ? $GLOBALS['socid'] : ''), 'id' => (isset($GLOBALS['id']) ? $GLOBALS['id'] : ''), 'url' => $url, 'perm' => $perm, 'options' => $options);
			$res = $hookmanager->executeHooks('formattachOptions', $parameters, $object);
			if (empty($res)) {
				$out2 = '<div class="'.($usewithoutform ? 'inline-block valignmiddle' : (($nooutput == 2 ? '' : 'attacharea ').$htmlname)).'">'.$out2.'</div>';
			}
			$out2 .= $hookmanager->resPrint;

			$out2 .= "\n</div><!-- End form class=formlinknewurl -->\n";
		}


		if ($nooutput == 2) {
			return array('formToUploadAFile' => $out, 'formToAddALink' => $out2);
		} elseif ($nooutput) {
			return $out.$out2;
		} else {
			print $out.$out2;
			return 1;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *      Show the box with list of available documents for object
	 *
	 *      @param      string				$modulepart         propal, facture, facture_fourn, ...
	 *      @param      string				$modulesubdir       Sub-directory to scan (Example: '0/1/10', 'FA/DD/MM/YY/9999'). Use '' if file is not into subdir of module.
	 *      @param      string				$filedir            Directory to scan
	 *      @param      string				$urlsource          Url of origin page (for return)
	 *      @param      int<0,1>			$genallowed         Generation is allowed (1/0 or array of formats)
	 *      @param      int<0,1>			$delallowed         Remove is allowed (1/0)
	 *      @param      string				$modelselected      Model to preselect by default
	 *      @param      integer				$allowgenifempty	Show warning if no model activated
	 *      @param      integer				$forcenomultilang	Do not show language option (even if MAIN_MULTILANGS defined)
	 *      @param      int					$iconPDF            Show only PDF icon with link (1/0)
	 * 		@param		int					$notused	        Not used
	 * 		@param		integer				$noform				Do not output html form tags
	 * 		@param		string				$param				More param on http links
	 * 		@param		string				$title				Title to show on top of form
	 * 		@param		string				$buttonlabel		Label on submit button
	 * 		@param		string				$codelang			Default language code to use on lang combo box if multilang is enabled
	 * 		@return		int										Return integer <0 if KO, number of shown files if OK
	 *      @deprecated                                         Use print xxx->showdocuments() instead.
	 */
	public function show_documents($modulepart, $modulesubdir, $filedir, $urlsource, $genallowed, $delallowed = 0, $modelselected = '', $allowgenifempty = 1, $forcenomultilang = 0, $iconPDF = 0, $notused = 0, $noform = 0, $param = '', $title = '', $buttonlabel = '', $codelang = '')
	{
		// phpcs:enable
		$this->numoffiles = 0;
		print $this->showdocuments($modulepart, $modulesubdir, $filedir, $urlsource, $genallowed, $delallowed, $modelselected, $allowgenifempty, $forcenomultilang, $iconPDF, $notused, $noform, $param, $title, $buttonlabel, $codelang);
		return $this->numoffiles;
	}

	/**
	 *      Return a string to show the box with list of available documents for object.
	 *      This also set the property $this->numoffiles
	 *
	 *      @param      string				$modulepart         Module the files are related to ('propal', 'facture', 'facture_fourn', 'mymodule', 'mymodule:MyObject', 'mymodule_temp', ...)
	 *      @param      string				$modulesubdir       Existing (so sanitized) sub-directory to scan (Example: '0/1/10', 'FA/DD/MM/YY/9999'). Use '' if file is not into a subdir of module.
	 *      @param      string				$filedir            Directory to scan (must not end with a /). Example: '/mydolibarrdocuments/facture/FAYYMM-1234'
	 *      @param      string				$urlsource          Url of origin page (for return)
	 *      @param      int<0,1>|string[]	$genallowed         Generation is allowed (1/0 or array list of templates)
	 *      @param      int<0,1>			$delallowed         Remove is allowed (1/0)
	 *      @param      string				$modelselected      Model to preselect by default
	 *      @param      int<0,1>			$allowgenifempty	Allow generation even if list of template ($genallowed) is empty (show however a warning)
	 *      @param      int<0,1>			$forcenomultilang	Do not show language option (even if MAIN_MULTILANGS defined)
	 *      @param      int					$iconPDF            Deprecated, see getDocumentsLink
	 * 		@param		int					$notused	        Not used
	 * 		@param		int<0,1>			$noform				Do not output html form tags
	 * 		@param		string				$param				More param on http links
	 * 		@param		string				$title				Title to show on top of form. Example: '' (Default to "Documents") or 'none'
	 * 		@param		string				$buttonlabel		Label on submit button
	 * 		@param		string				$codelang			Default language code to use on lang combo box if multilang is enabled
	 * 		@param		string				$morepicto			Add more HTML content into cell with picto
	 *      @param      Object|null         $object             Object when method is called from an object card.
	 *      @param		int<0,1>			$hideifempty		Hide section of generated files if there is no file
	 *      @param      string              $removeaction       (optional) The action to remove a file
	 *      @param		string				$tooltipontemplatecombo		Text to show on a tooltip after the combo list of templates
	 * 		@return		string|int<-1,-1>           					Output string with HTML array of documents (might be empty string)
	 */
	public function showdocuments($modulepart, $modulesubdir, $filedir, $urlsource, $genallowed, $delallowed = 0, $modelselected = '', $allowgenifempty = 1, $forcenomultilang = 0, $iconPDF = 0, $notused = 0, $noform = 0, $param = '', $title = '', $buttonlabel = '', $codelang = '', $morepicto = '', $object = null, $hideifempty = 0, $removeaction = 'remove_file', $tooltipontemplatecombo = '')
	{
		global $dolibarr_main_url_root;

		// Deprecation warning
		if (!empty($iconPDF)) {
			dol_syslog(__METHOD__.": passing iconPDF parameter is deprecated", LOG_WARNING);
		}

		global $langs, $conf, $user, $hookmanager;
		global $form;

		$reshook = 0;
		if (is_object($hookmanager)) {
			$parameters = array(
				'modulepart' => &$modulepart,
				'modulesubdir' => &$modulesubdir,
				'filedir' => &$filedir,
				'urlsource' => &$urlsource,
				'genallowed' => &$genallowed,
				'delallowed' => &$delallowed,
				'modelselected' => &$modelselected,
				'allowgenifempty' => &$allowgenifempty,
				'forcenomultilang' => &$forcenomultilang,
				'noform' => &$noform,
				'param' => &$param,
				'title' => &$title,
				'buttonlabel' => &$buttonlabel,
				'codelang' => &$codelang,
				'morepicto' => &$morepicto,
				'hideifempty' => &$hideifempty,
				'removeaction' => &$removeaction
			);
			$reshook = $hookmanager->executeHooks('showDocuments', $parameters, $object); // Note that parameters may have been updated by hook
			// May report error
			if ($reshook < 0) {
				setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
			}
		}
		// Remode default action if $reskook > 0
		if ($reshook > 0) {
			return $hookmanager->resPrint;
		}

		if (!is_object($form)) {
			$form = new Form($this->db);
		}

		include_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		// For backward compatibility
		if (!empty($iconPDF)) {
			return $this->getDocumentsLink($modulepart, $modulesubdir, $filedir);
		}

		// Add entity in $param if not already exists
		if (!preg_match('/entity\=[0-9]+/', $param)) {
			$param .= ($param ? '&' : '').'entity='.(empty($object->entity) ? $conf->entity : $object->entity);
		}

		$printer = ($user->hasRight('printing', 'read') && isModEnabled('printing'));

		$hookmanager->initHooks(array('formfile'));

		// Get list of files
		$file_list = array();
		if (!empty($filedir)) {
			$file_list = dol_dir_list($filedir, 'files', 0, '', '(\.meta|_preview.*.*\.png)$', 'date', SORT_DESC);
			// External users: files of private ticket messages are not listed
			if (!empty($user->socid) && !empty($file_list) && dolGetTicketRelativePath($filedir) !== null) {
				$tmphidden = dolGetTicketHiddenFiles($filedir);
				foreach ($file_list as $tmpkey => $tmpfile) {
					if (dolIsTicketFileHidden($tmpfile['name'], $tmphidden)) {
						unset($file_list[$tmpkey]);
					}
				}
				$file_list = array_values($file_list);
			}
		}
		if ($hideifempty && empty($file_list)) {
			return '';
		}

		$out = '';
		$forname = 'builddoc';
		$headershown = 0;
		$showempty = 0;
		$i = 0;

		$out .= "\n".'<!-- Start show_document -->'."\n";

		if (preg_match('/massfilesarea_/', $modulepart)) {
			$out .= '<div id="show_files"><br></div>'."\n";
			$title = $langs->trans("MassFilesArea").' <a href="" id="togglemassfilesarea" ref="shown">('.$langs->trans("Hide").')</a>';
			$title .= '<script nonce="'.getNonce().'">
				jQuery(document).ready(function() {
					jQuery(\'#togglemassfilesarea\').click(function() {
						if (jQuery(\'#togglemassfilesarea\').attr(\'ref\') == "shown")
						{
							jQuery(\'#'.$modulepart.'_table\').hide();
							jQuery(\'#togglemassfilesarea\').attr("ref", "hidden");
							jQuery(\'#togglemassfilesarea\').text(\'('.dol_escape_js($langs->trans("Show")).')\');
						}
						else
						{
							jQuery(\'#'.$modulepart.'_table\').show();
							jQuery(\'#togglemassfilesarea\').attr("ref","shown");
							jQuery(\'#togglemassfilesarea\').text(\'('.dol_escape_js($langs->trans("Hide")).')\');
						}
						return false;
					});
				});
				</script>';
		}

		$titletoshow = $langs->trans("Documents");
		if (!empty($title)) {
			$titletoshow = ($title == 'none' ? '' : $title);
		}

		$submodulepart = $modulepart;

		// modulepart = 'nameofmodule' or 'nameofmodule:NameOfObject'
		$tmp = explode(':', $modulepart);
		if (!empty($tmp[1])) {
			$modulepart = $tmp[0];
			$submodulepart = $tmp[1];
		}

		static $documentdownloadselectioncounter = 0;
		$documentdownloadselectioncounter++;
		$downloadselectionformid = 'documentdownloadselectionform'.$documentdownloadselectioncounter;
		$downloadselectionentity = (is_object($object) && !empty($object->entity)) ? (int) $object->entity : (int) $conf->entity;
		// A page may render several document blocks; unique form ids keep checkbox submissions isolated per block.
		$out .= $this->getDocumentDownloadSelectionFormHtml($downloadselectionformid, $modulepart, $downloadselectionentity);

		// The forced-download icon makes the action column always available, even when delete/print actions are hidden.
		$addcolumforpicto = 1;
		$colspan = 6;
		$colspanmore = 0;

		// Show table
		if ($genallowed) {
			$modellist = array();

			if ($modulepart == 'company') {
				$showempty = 1; // can have no template active
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/societe/modules_societe.class.php';
					$modellist = ModeleThirdPartyDoc::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'propal') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/propale/modules_propale.php';
					$modellist = ModelePDFPropales::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'supplier_proposal') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/supplier_proposal/modules_supplier_proposal.php';
					$modellist = ModelePDFSupplierProposal::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'commande') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/commande/modules_commande.php';
					$modellist = ModelePDFCommandes::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'expedition') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/expedition/modules_expedition.php';
					$modellist = ModelePdfExpedition::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'reception') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/reception/modules_reception.php';
					$modellist = ModelePdfReception::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'delivery') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/delivery/modules_delivery.php';
					$modellist = ModelePDFDeliveryOrder::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'ficheinter') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/fichinter/modules_fichinter.php';
					$modellist = ModelePDFFicheinter::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'facture') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/facture/modules_facture.php';
					$modellist = ModelePDFFactures::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'contract') {
				$showempty = 1; // can have no template active
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/contract/modules_contract.php';
					$modellist = ModelePDFContract::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'project') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/project/modules_project.php';
					$modellist = ModelePDFProjects::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'project_task') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/project/task/modules_task.php';
					$modellist = ModelePDFTask::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'product') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/product/modules_product.class.php';
					$modellist = ModelePDFProduct::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'product_batch') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/product_batch/modules_product_batch.class.php';
					$modellist = ModelePDFProductBatch::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'stock') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/stock/modules_stock.php';
					$modellist = ModelePDFStock::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'hrm') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/hrm/modules_evaluation.php';
					$modellist = ModelePDFEvaluation::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'movement') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/movement/modules_movement.php';
					$modellist = ModelePDFMovement::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'export') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/export/modules_export.php';
					//$modellist = ModeleExports::liste_modeles($this->db);		// liste_modeles() does not exists. We are using listOfAvailableExportFormat() method instead that return a different array format.
					$modellist = array();
				}
			} elseif ($modulepart == 'commande_fournisseur' || $modulepart == 'supplier_order') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/supplier_order/modules_commandefournisseur.php';
					$modellist = ModelePDFSuppliersOrders::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'facture_fournisseur' || $modulepart == 'supplier_invoice') {
				$showempty = 1; // can have no template active
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/supplier_invoice/modules_facturefournisseur.php';
					$modellist = ModelePDFSuppliersInvoices::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'supplier_payment') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/supplier_payment/modules_supplier_payment.php';
					$modellist = ModelePDFSuppliersPayments::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'remisecheque') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/cheque/modules_chequereceipts.php';
					$modellist = ModeleChequeReceipts::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'donation') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/dons/modules_don.php';
					$modellist = ModeleDon::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'member') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/member/modules_cards.php';
					$modellist = ModelePDFCards::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'agenda' || $modulepart == 'actions') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/action/modules_action.php';
					$modellist = ModeleAction::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'expensereport') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/expensereport/modules_expensereport.php';
					$modellist = ModeleExpenseReport::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'unpaid') {
				$modellist = '';
			} elseif ($modulepart == 'user') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/user/modules_user.class.php';
					$modellist = ModelePDFUser::liste_modeles($this->db);
				}
			} elseif ($modulepart == 'usergroup') {
				if (is_array($genallowed)) {
					$modellist = $genallowed;
				} else {
					include_once DOL_DOCUMENT_ROOT.'/core/modules/usergroup/modules_usergroup.class.php';
					$modellist = ModelePDFUserGroup::liste_modeles($this->db);
				}
			} else {
				// For external modules, modulepart can also be 'myobject@mymodule'
				$modulepartformodel = $modulepart;
				$submodulepartformodel = $submodulepart;
				$reg = array();
				if (preg_match('/^(\w+)@(\w+)$/', $modulepart, $reg)) {
					$modulepartformodel = $reg[2];
					$submodulepartformodel = $reg[1];
				}

				// For normalized standard modules
				$file = dol_buildpath('/core/modules/'.$modulepartformodel.'/modules_'.strtolower($submodulepartformodel).'.php', 0);

				if (file_exists($file)) {
					$res = include_once $file;
				} else {
					// For normalized external modules.
					$file = dol_buildpath('/'.$modulepartformodel.'/core/modules/'.$modulepartformodel.'/modules_'.strtolower($submodulepartformodel).'.php', 0);
					$res = include_once $file;
				}

				$class = 'ModelePDF'.ucfirst($submodulepartformodel);

				if (class_exists($class)) {
					$modellist = call_user_func($class.'::liste_modeles', $this->db);
				} else {
					dol_print_error($this->db, "Bad value for modulepart '".$modulepart."' in showdocuments (class ".$class." for Doc generation not found)");
					return -1;
				}
			}

			// Set headershown to avoid to have table opened a second time later
			$headershown = 1;

			if (empty($buttonlabel)) {
				$buttonlabel = $langs->trans('Generate');
			}

			if ($conf->browser->layout == 'phone') {
				$urlsource .= '#'.$forname.'_form'; // So we switch to form after a generation
			}
			if (empty($noform)) {
				$out .= '<form action="'.$urlsource.'" id="'.$forname.'_form" method="post">';
			}
			$out .= '<input type="hidden" name="action" value="builddoc">';
			$out .= '<input type="hidden" name="page_y" value="">';
			$out .= '<input type="hidden" name="token" value="'.newToken().'">';

			if ($titletoshow) {
				$out .= load_fiche_titre($titletoshow, $this->getDocumentDownloadSelectionButtonHtml($downloadselectionformid), '');
			}
			$out .= '<div class="div-table-responsive-no-min">';
			$out .= '<table class="liste formdoc noborder centpercent">';

			$out .= '<tr class="liste_titre">';
			$addcolumforpicto = 1;
			$colspan = 6;
			$colspanmore = 0;

			$out .= '<th class="center width25">'.$this->getDocumentDownloadSelectionAllCheckboxHtml($downloadselectionformid, $downloadselectionformid.'_all').'</th>';
			$out .= '<th colspan="'.($colspan - 1).'" class="formdoc liste_titre maxwidthonsmartphone center">';

			// Model
			if (!empty($modellist)) {
				asort($modellist);
				$out .= '<span class="hideonsmartphone">'.$langs->trans('Model').' </span>';
				if (is_array($modellist) && count($modellist) == 1) {    // If there is only one element
					$arraykeys = array_keys($modellist);
					$modelselected = $arraykeys[0];
				}
				$morecss = 'minwidth75 maxwidth200';
				if ($conf->browser->layout == 'phone') {
					$morecss = 'maxwidth100';
				}
				$out .= $form->selectarray('model', $modellist, $modelselected, $showempty, 0, 0, '', 1, 0, 0, '', $morecss, 1, '', 0, 0);
				if ($conf->use_javascript_ajax) {
					$out .= ajax_combobox('model');
				}
				$out .= $form->textwithpicto('', $tooltipontemplatecombo, 1, 'help', 'marginrightonly', 0, 3, '', 0);
			} else {
				$out .= '<div class="float">'.$langs->trans("Files").'</div>';
			}

			// Language code (if multilang)
			if (($allowgenifempty || (is_array($modellist) && count($modellist) > 0)) && getDolGlobalInt('MAIN_MULTILANGS') && !$forcenomultilang && (!empty($modellist) || $showempty)) {
				include_once DOL_DOCUMENT_ROOT.'/core/class/html.formadmin.class.php';
				$formadmin = new FormAdmin($this->db);
				$defaultlang = ($codelang && $codelang != 'auto') ? $codelang : $langs->getDefaultLang();
				$morecss = 'maxwidth150';
				if ($conf->browser->layout == 'phone') {
					$morecss = 'maxwidth100';
				}
				$out .= $formadmin->select_language($defaultlang, 'lang_id', 0, array(), 0, 0, 0, $morecss);
			} else {
				$out .= '&nbsp;';
			}

			// Choice to append or not the terms of sale file (option MAIN_PDF_ADD_TERMSOFSALE_xxx)
			$termsofsaletypes = array('propal' => 'PROPAL', 'commande' => 'ORDER', 'contract' => 'CONTRACT', 'facture' => 'INVOICE');
			if (!empty($termsofsaletypes[$modulepart]) && getDolGlobalInt('MAIN_PDF_ADD_TERMSOFSALE_'.$termsofsaletypes[$modulepart]) && getDolGlobalString('MAIN_INFO_'.$termsofsaletypes[$modulepart].'_TERMSOFSALE')) {
				$termsofsalechecked = (getDolGlobalInt('MAIN_PDF_ADD_TERMSOFSALE_'.$termsofsaletypes[$modulepart]) == 1);
				$out .= '<input type="hidden" name="addtermsofsale_shown" value="1">';
				$out .= '<span class="nowraponall marginrightonly">';
				$out .= '<input type="checkbox" id="'.$forname.'_addtermsofsale" name="addtermsofsale" value="1"'.($termsofsalechecked ? ' checked' : '').'>';
				$out .= '<label for="'.$forname.'_addtermsofsale">'.$langs->trans("AppendTermsOfSaleFile", getDolGlobalString('MAIN_INFO_'.$termsofsaletypes[$modulepart].'_TERMSOFSALE')).'</label>';
				$out .= '</span>';
			}

			// Button to generate document
			$genbutton = '<input class="button buttongen reposition nomargintop nomarginbottom" id="'.$forname.'_generatebutton" name="'.$forname.'_generatebutton"';
			$genbutton .= ' type="submit" value="'.$buttonlabel.'"';
			if (!$allowgenifempty && !is_array($modellist) && empty($modellist)) {
				$genbutton .= ' disabled';
			}
			$genbutton .= '>';
			if ($allowgenifempty && !is_array($modellist) && empty($modellist) && empty($conf->dol_no_mouse_hover) && $modulepart != 'unpaid') {
				$langs->load("errors");
				$genbutton .= ' '.img_warning($langs->transnoentitiesnoconv("WarningNoDocumentModelActivated"));
				/*if (empty($modellist)) {
					$genbutton .= '<input type="hidden" name="model" value="auto">';
				}*/
			}
			if (!$allowgenifempty && !is_array($modellist) && empty($modellist) && empty($conf->dol_no_mouse_hover) && $modulepart != 'unpaid') {
				$genbutton = '';
			}
			if (empty($modellist) && !$showempty && $modulepart != 'unpaid') {
				$genbutton = '';
			}
			$out .= $genbutton;
			$out .= '</th>';

			if (!empty($hookmanager->hooks['formfile'])) {
				foreach ($hookmanager->hooks['formfile'] as $module) {
					if (is_object($module) && method_exists($module, 'formBuilddocLineOptions')) {
						$colspanmore++;
						$out .= '<th></th>';
					}
				}
			}
			$out .= '</tr>';

			// Execute hooks
			$parameters = array('colspan' => ($colspan + $colspanmore), 'socid' => (isset($GLOBALS['socid']) ? $GLOBALS['socid'] : ''), 'id' => (isset($GLOBALS['id']) ? $GLOBALS['id'] : ''), 'modulepart' => $modulepart);
			if (is_object($hookmanager)) {
				$reshook = $hookmanager->executeHooks('formBuilddocOptions', $parameters, $GLOBALS['object']);
				$out .= $hookmanager->resPrint;
			}
		}

		// Get list of files
		if (!empty($filedir)) {
			$link_list = array();
			if (is_object($object)) {
				require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
				$link = new Link($this->db);
				$sortfield = $sortorder = '';
				$res = $link->fetchAll($link_list, $object->element, $object->id, $sortfield, $sortorder);
			}

			$out .= '<!-- html.formfile::showdocuments -->'."\n";

			// Show title of array if not already shown
			if ((!empty($file_list) || !empty($link_list) || preg_match('/^massfilesarea/', $modulepart))
				&& !$headershown) {
				$headershown = 1;
				$out .= load_fiche_titre($titletoshow, $this->getDocumentDownloadSelectionButtonHtml($downloadselectionformid), '');
				$out .= '<div class="div-table-responsive-no-min">';
				$out .= '<table class="noborder centpercent" id="'.$modulepart.'_table">'."\n";
				if (!$genallowed) {
					$out .= '<tr class="liste_titre">';
					$out .= '<th class="center width25">'.$this->getDocumentDownloadSelectionAllCheckboxHtml($downloadselectionformid, $downloadselectionformid.'_all').'</th>';
					$out .= '<th colspan="'.($colspan - 1).'" class="left">'.$langs->trans("Documents2").'</th>';
					$out .= '</tr>'."\n";
				}
			}

			// Loop on each file found
			if (is_array($file_list)) {
				'@phan-var-force array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string}> $file_list';  // phan limitations loose typing information with empty() tests, etc.  Force again.
				// Defined relative dir to DOL_DATA_ROOT
				$relativedir = '';
				if ($filedir) {
					$relativedir = preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'/', '', $filedir);
					$relativedir = preg_replace('/^[\\/]/', '', $relativedir);
				}

				// Get list of files stored into database for same relative directory
				if ($relativedir) {
					completeFileArrayWithDatabaseInfo($file_list, $relativedir, $object);
					'@phan-var-force array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string,position_name:string,cover:string,keywords:string,acl:string,rowid:int,label:string,share:string}> $file_list';

					//var_dump($sortfield.' - '.$sortorder);
					if (!empty($sortfield) && !empty($sortorder)) {	// If $sortfield is for example 'position_name', we will sort on the property 'position_name' (that is concat of position+name)
						$file_list = dol_sort_array($file_list, $sortfield, $sortorder);
					}
				}

				'@phan-var-force array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string,position_name:string,cover:string,keywords:string,acl:string,rowid:int,label:string,share:string}> $file_list';

				require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

				$i = 0;
				foreach ($file_list as $file) {
					$i++;

					if (!empty($file['rowid']) && $user->hasRight('ecm', 'read')) {
						// If we have permission to read ECM files, we can use link for ECM file (not blocked by security test),
						// so it will show the expended information found into ECM table
						$ecmfile = new EcmFiles($this->db);
						$ecmfile->fetch($file['rowid']);
					} else {
						// If no permission to read ECM files, popup for ECM extended information will not work so we show a simple link with no popup.
						$ecmfile = null;
					}

					// Define relative path for download link (depends on module)
					$relativepath = (string) $file["name"]; // Cas general
					if ($modulesubdir) {
						$relativepath = (string) $modulesubdir."/".$file["name"]; // Cas propal, facture...
					}
					if ($modulepart == 'export') {
						$relativepath = (string) $file["name"]; // Other case
					}

					$tmpout = '<tr class="oddeven'.((!$genallowed && $i == 1) ? ' trfirstline' : '').'">';
					$tmpout .= '<td class="center width25">'.$this->getDocumentDownloadSelectionCheckboxHtml($downloadselectionformid, $modulepart, $relativepath, $downloadselectionentity, $downloadselectionformid.'_file_'.$i).'</td>';

					$documenturl = getDolGlobalString('DOL_URL_ROOT_DOCUMENT_PHP', DOL_URL_ROOT.'/document.php'); // DOL_URL_ROOT_DOCUMENT_PHP can be used to set another wrapper

					// Show file name with link to download
					$imgpreview = $this->showPreview($file, $modulepart, $relativepath, 0, $param.'&preview=1');
					$tmpout .= '<td class="minwidth200 tdoverflowmax300">';
					if ($imgpreview) {
						$tmpout .= '<span class="spanoverflow widthcentpercentminusx valignmiddle">';
					} else {
						$tmpout .= '<span class="spanoverflow">';
					}
					if (getDolGlobalInt('PREVIEW_PICTO_ON_LEFT_OF_NAME')) {
						$tmpout .= $imgpreview;
					}

					if (is_object($ecmfile)) {
						$tmpout .= $ecmfile->getNomUrl(1, $modulepart, 0, 0, ' documentdownload');				// We show property in ECM
						//$out .= $ecmfile->getNomUrl(1, $modulepart, 0, 0, ' documentdownload', $object);	// We show property on object
					} else {
						$tmpout .= '<a class="documentdownload paddingright" ';
						if (getDolGlobalInt('MAIN_DISABLE_FORCE_SAVEAS') == 2) {
							$tmpout .= 'target="_blank" ';
						}
						$tmpout .= 'href="'.$documenturl.'?modulepart='.$modulepart.'&file='.urlencode($relativepath).($param ? '&'.$param : '').'"';
						$mime = dol_mimetype($relativepath, '', 0);
						if (preg_match('/text/', $mime)) {
							$tmpout .= ' target="_blank" rel="noopener noreferrer"';
						}
						$tmpout .= ' title="'.dol_escape_htmltag($file["name"]).'"';
						$tmpout .= '>';
						$tmpout .= img_mime($file["name"], $langs->trans("File").': '.$file["name"]);
						$tmpout .= dol_trunc($file["name"], 150);
						$tmpout .= '</a>';
					}

					$tmpout .= '</span>'."\n";
					if (!getDolGlobalInt('PREVIEW_PICTO_ON_LEFT_OF_NAME')) {
						$tmpout .= $imgpreview;
					}
					$tmpout .= '</td>';


					// Show file size
					$size = (!empty($file['size']) ? $file['size'] : dol_filesize($filedir."/".$file["name"]));
					$tmpout .= '<td class="nowraponall right" title="'.dolPrintHTML($size.' '.$langs->trans("Bytes")).'">'.dol_print_size($size, 1, 1).'</td>';

					// Show file date
					$date = (!empty($file['date']) ? $file['date'] : dol_filemtime($filedir."/".$file["name"]));
					$tmpout .= '<td class="nowraponall right celldateheight">'.dolPrintDates($date, null, 0, 0, '', 'tzuserrel', 1).'</td>';

					// Show share link
					$tmpout .= '<td class="nowraponall">';
					if (!empty($file['share'])) {
						// Define $urlwithroot
						$urlwithouturlroot = dolGetUrlWithoutUrlRoot();
						$urlwithroot = $urlwithouturlroot.DOL_URL_ROOT; // This is to use external domain name found into config file
						//$urlwithroot=DOL_MAIN_URL_ROOT;					// This is to use same domain name than current

						//print '<span class="opacitymedium">'.$langs->trans("Hash").' : '.$file['share'].'</span>';
						$forcedownload = getDolGlobalInt('MAIN_FORCE_DOWNLOAD_IN_HTML_FORMFILE');
						$paramlink = '';
						if (!empty($file['share'])) {
							$paramlink .= /* ($paramlink ? '&' : ''). */'hashp='.$file['share']; // Hash for public share
						}
						if ($forcedownload) {
							$paramlink .= ($paramlink ? '&' : '').'attachment=1';
						}

						$fulllink = $urlwithroot.'/document.php'.($paramlink ? '?'.$paramlink : '');

						$tmpout .= '<a href="'.$fulllink.'" target="_blank" rel="noopener">'.img_picto($langs->trans("FileSharedViaALink"), 'globe').'</a> ';
						$tmpout .= '<input type="text" class="quatrevingtpercentminusx width75 nopadding small downloadexternallink" id="downloadlink'.$file['rowid'].'" name="downloadexternallink" title="'.dol_escape_htmltag($langs->trans("FileSharedViaALink")).'" value="'.dol_escape_htmltag($fulllink).'" spellcheck="false">';
						$tmpout .= ajax_autoselect('downloadlink'.$file['rowid']);
					} else {
						//print '<span class="opacitymedium">'.$langs->trans("FileNotShared").'</span>';
					}
					$tmpout .= '</td>';

					// Show picto download, delete, print...
					$tmpout .= '<td class="right nowraponall">';
					// This icon is independent from the preview link and always asks document.php for an attachment response.
					$tmpout .= '<a class="reposition documentforcedownloadlink marginrightonly" href="'.$this->getDocumentForceDownloadUrl($modulepart, $relativepath, $downloadselectionentity).'" title="'.dol_escape_htmltag($langs->trans("ForceDownloadDocument")).'" aria-label="'.dol_escape_htmltag($langs->trans("ForceDownloadDocument")).'">'.img_picto($langs->trans("ForceDownloadDocument"), 'download', 'class="paddingrightonly"').'</a>';
					if ($delallowed) {
						$tmpurlsource = preg_replace('/#[a-zA-Z0-9_]*$/', '', $urlsource);
						$tmpout .= '<a class="maginleftonly marginrightonly reposition" href="'.$tmpurlsource.((strpos($tmpurlsource, '?') === false) ? '?' : '&').'action='.urlencode($removeaction).'&token='.newToken().'&file='.urlencode($relativepath);
						$tmpout .= ($param ? '&'.$param : '');
						//$out.= '&modulepart='.$modulepart; // TODO obsolete ?
						//$out.= '&urlsource='.urlencode($urlsource); // TODO obsolete ?
						$tmpout .= '">'.img_picto($langs->trans("Delete"), 'delete').'</a>';
					}
					if ($printer) {
						$tmpout .= '<a class="maginleftonly marginleftonly reposition" href="'.$urlsource.(strpos($urlsource, '?') ? '&' : '?').'action=print_file&token='.newToken().'&printer='.urlencode($modulepart).'&file='.urlencode($relativepath);
						$tmpout .= ($param ? '&'.$param : '');
						$tmpout .= '">'.img_picto($langs->trans("PrintFile", $relativepath), 'printer').'</a>';
					}
					if ($morepicto) {
						$morepicto = preg_replace('/__FILENAMEURLENCODED__/', urlencode($relativepath), $morepicto);
						$tmpout .= $morepicto;
					}
					$tmpout .= '</td>';

					if (is_object($hookmanager)) {
						$parameters = array('tmpout' => &$tmpout, 'colspan' => ($colspan + $colspanmore), 'socid' => (isset($GLOBALS['socid']) ? $GLOBALS['socid'] : ''), 'id' => (isset($GLOBALS['id']) ? $GLOBALS['id'] : ''), 'modulepart' => $modulepart, 'relativepath' => $relativepath);
						$res = $hookmanager->executeHooks('formBuilddocLineOptions', $parameters, $file);
						if (empty($res)) {
							$tmpout .= $hookmanager->resPrint; 	// Complete line
							$tmpout .= '</tr>';
						} else {
							$tmpout = $hookmanager->resPrint; 	// Replace all $out
						}
					} else {
						$tmpout .= '</tr>';
					}

					$out .= $tmpout;
				}

				$this->numoffiles++;
			}
			// Loop on each link found
			if (is_array($link_list)) {
				$colspan = 2;

				foreach ($link_list as $file) {
					$out .= '<tr class="oddeven">';
					// External links are displayed with the same table shape but are not valid inputs for the ZIP archive.
					$out .= '<td class="center width25"></td>';
					$out .= '<td colspan="'.$colspan.'" class="maxwidhtonsmartphone">';
					$out .= '<a data-ajax="false" href="'.$file->url.'" target="_blank" rel="noopener noreferrer">';
					$out .= $file->label;
					$out .= '</a>';
					$out .= '</td>';
					$out .= '<td class="nowraponall right celldateheight">';
					$out .= dolPrintDates($file->datea, null, 0, 0, '', 'tzuserrel', 1);
					$out .= '</td>';
					// for share link of files
					$out .= '<td></td>';
					$out .= '<td></td>';
					if ($colspanmore) {
						$out .= '<td colspan="'.$colspanmore.'"></td>';
					}
					$out .= '</tr>'."\n";
				}
				$this->numoffiles++;
			}

			if (count($file_list) == 0 && count($link_list) == 0 && $headershown) {
				$out .= '<tr><td colspan="'.(6 + $colspanmore).'"><span class="opacitymedium">'.$langs->trans("None").'</span></td></tr>'."\n";
			}
		}

		if ($headershown) {
			// end of table
			$out .= "</table>\n";
			$out .= "</div>\n";
			if ($genallowed) {
				if (empty($noform)) {
					$out .= '</form>'."\n";
				}
			}
		}
		$out .= '<!-- End show_document -->'."\n";
		$out .= $this->getDocumentDownloadSelectionScript();

		$out .= '<script>
		jQuery(document).ready(function() {
			var selectedValue = $(".selectformat").val();

			if (selectedValue === "excel2007" || selectedValue === "tsv") {
			  $(".forhide").prop("disabled", true).hide();
			} else {
			  $(".forhide").prop("disabled", false).show();
			}
		  });
			</script>';
		//return ($i?$i:$headershown);
		return $out;
	}

	/**
	 *	Show a Document icon with link(s)
	 *  You may want to call this into a div like this:
	 *  print '<div class="inline-block valignmiddle">'.$formfile->getDocumentsLink($element_doc, $filename, $filedir).'</div>';
	 *
	 *	@param	string		$modulepart		'propal', 'facture', 'facture_fourn', ...
	 *	@param	string		$modulesubdir	Sub-directory to scan (Example: '0/1/10', 'FA/DD/MM/YY/9999'). Use '' if file is not into subdir of module.
	 *	@param	string		$filedir		Full path to directory to scan
	 *  @param	string		$filter			Filter filenames on this regex string (Example: '\.pdf$')
	 *  @param	string		$morecss		Add more css to the download picto
	 *  @param	int<0,2>	$allfiles		0=Only generated docs, 1=All files, 2=All files of directory whatever is their name (file name is shown into links)
	 *	@return	string				   	Output string with HTML link of documents (might be empty string). This also fill the array ->infofiles
	 */
	public function getDocumentsLink($modulepart, $modulesubdir, $filedir, $filter = '', $morecss = 'valignmiddle', $allfiles = 0)
	{
		global $conf, $langs;

		include_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$out = '';
		$this->infofiles = array('nboffiles' => 0, 'extensions' => array(), 'files' => array());

		$entity = 1; // Without multicompany

		// Get object entity
		if (isModEnabled('multicompany')) {
			$regs = array();
			preg_match('/\/([0-9]+)\/[^\/]+\/'.preg_quote($modulesubdir, '/').'$/', $filedir, $regs);
			$entity = ((!empty($regs[1]) && $regs[1] > 1) ? $regs[1] : 1); // If entity id not found in $filedir this is entity 1 by default
		}

		// Get list of files starting with name of ref (Note: files with '^ref\.extension' are generated files, files with '^ref-...' are uploaded files)
		if ($allfiles || getDolGlobalString('MAIN_SHOW_ALL_FILES_ON_DOCUMENT_TOOLTIP')) {
			$filterforfilesearch = '^'.preg_quote(basename($modulesubdir), '/');
		} else {
			$filterforfilesearch = '^'.preg_quote(basename($modulesubdir), '/').'\.';
		}
		if ($allfiles == 2) {
			$file_list = dol_dir_list($filedir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC); // We discard .meta and .png preview only
		} else {
			$file_list = dol_dir_list($filedir, 'files', 0, $filterforfilesearch, '\.meta$|\.png$'); // We also discard .meta and .png preview
		}

		//var_dump($file_list);
		// For ajax treatment
		$out .= '<!-- html.formfile::getDocumentsLink -->'."\n";
		if (!empty($file_list)) {
			// With file names as labels, the popup is large, so we open it on the right of the picto to not go under the left menu
			$out = '<dl class="dropdown inline-block">
				<dt><a data-ajax="false" href="#" onClick="return false;">'.img_picto('', 'listlight', '', 0, 0, 0, '', $morecss).'</a></dt>
				<dd><div class="multichoicedoc" style="position:absolute;left:'.($allfiles == 2 ? '0' : '100px').';" ><ul class="ulselectedfields'.($allfiles == 2 ? ' selectedfieldsleft' : '').'">';
			$tmpout = '';

			// Loop on each file found
			$found = 0;
			$i = 0;
			foreach ($file_list as $file) {
				$i++;
				if ($filter && !preg_match('/'.$filter.'/i', $file["name"])) {
					continue; // Discard this. It does not match provided filter.
				}

				$found++;
				// Define relative path for download link (depends on module)
				$relativepath = $file["name"]; // Cas general
				if ($modulesubdir) {
					$relativepath = (string) $modulesubdir."/".$file["name"]; // Cas propal, facture...
				}
				// Autre cas
				if ($modulepart == 'donation') {
					$relativepath = (string) get_exdir($modulesubdir, 2, 0, 0, null, 'donation').$file["name"];
				}
				if ($modulepart == 'export') {
					$relativepath = (string) $file["name"];
				}

				$this->infofiles['nboffiles']++;
				$this->infofiles['files'][] = $file['fullname'];
				$ext = (string) pathinfo($file['name'], PATHINFO_EXTENSION);  // pathinfo returns a string here (cast for static analysis)
				if (!array_key_exists($ext, $this->infofiles['extensions'])) {
					$this->infofiles['extensions'][$ext] = 1;
				} else {
					$this->infofiles['extensions'][$ext]++;
				}
				// Label shown after "Preview" and "Download": the extension, or the file name when files may have any name
				$labelfile = ($allfiles == 2 ? dol_escape_htmltag(dol_trunc($file['name'], 24, 'middle')) : $ext);
				$titlefile = ($allfiles == 2 ? ' title="'.dol_escape_htmltag($file['name']).'"' : '');	// Full file name on hover (native tooltip, so plain text)

				// Preview
				if (!empty($conf->use_javascript_ajax) && ($conf->browser->layout != 'phone')) {
					$tmparray = getAdvancedPreviewUrl($modulepart, $relativepath, 1, '&entity='.$entity);
					if ($tmparray && $tmparray['url']) {
						$tmpout .= '<li><a href="'.$tmparray['url'].'"'.($tmparray['css'] ? ' class="'.$tmparray['css'].'"' : '').($tmparray['mime'] ? ' mime="'.$tmparray['mime'].'"' : '').($tmparray['target'] ? ' target="'.$tmparray['target'].'"' : '').$titlefile.'>';
						//$tmpout.= img_picto('','detail');
						$tmpout .= img_picto('', 'search-plus', 'class="paddingright"');
						$tmpout .= $langs->trans("Preview").' '.$labelfile.'</a></li>';
					}
				}

				// Download
				$tmpout .= '<li class="nowrap"><a class="pictopreview nowraponall" ';	// nowraponall, because nowrap allows wrap on smartphone, so popup is reduced to the longest word
				if (getDolGlobalInt('MAIN_DISABLE_FORCE_SAVEAS') == 2) {
					$tmpout .= 'target="_blank" ';
				}
				$tmpout .= 'href="'.DOL_URL_ROOT.'/document.php?modulepart='.$modulepart.'&amp;entity='.$entity.'&amp;file='.urlencode($relativepath).'"';
				$mime = dol_mimetype($relativepath, '', 0);
				if (preg_match('/text/', $mime)) {
					$tmpout .= ' target="_blank" rel="noopener noreferrer"';
				}
				$tmpout .= $titlefile.'>';
				$tmpout .= img_mime($relativepath, $file["name"]);
				// On smartphone, the file name alone is shown, to save space
				$tmpout .= (($allfiles == 2 && $conf->browser->layout == 'phone') ? '' : $langs->trans("Download").' ').$labelfile;
				$tmpout .= '</a></li>'."\n";
			}
			$out .= $tmpout;
			$out .= '</ul></div></dd>
				</dl>';

			if (!$found) {
				$out = '';
			}
		} else {
			// TODO Add link to regenerate doc ?
			//$out.= '<div id="gen_pdf_'.$modulesubdir.'" class="linkobject hideobject">'.img_picto('', 'refresh').'</div>'."\n";
		}

		return $out;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Show list of documents in $filearray (may be they are all in same directory but may not)
	 *  This also sync database if $upload_dir is defined.
	 *
	 *	@param array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string}>	$filearray Array of files loaded by dol_dir_list('files') function before calling this.
	 * 	@param	 ?CommonObject	$object				Object on which document is linked to.
	 * 	@param	 string			$modulepart			Value for modulepart used by download or viewimage wrapper.
	 * 	@param	 string			$param				Parameters on sort links (param must start with &, example &aaa=bbb&ccc=ddd)
	 * 	@param	 int<0,1>		$forcedownload		Force to open dialog box "Save As" when clicking on file.
	 * 	@param	 string			$relativepath		Relative path of docs (autodefined if not provided), relative to module dir, not to MAIN_DATA_ROOT.
	 * 	@param	 int<0,1>		$permonobject		Permission on object (so permission to delete or crop document)
	 * 	@param	 int<0,6>		$useinecm			Change output to add more information:
	 * 												0, 4, 5, 6: Add a preview column. Show also a rename button. Show also a crop button for some values of $modulepart (must be supported into hard coded list in this function + photos_resize.php + restrictedArea + checkUserAccessToObject)
	 * 												1: Add link to edit ECM entry
	 * 												2: Add rename and crop link
	 *                                  		    5: Add link to edit ECM entry and add a preview column
	 * 	@param	 string			$textifempty		Text to show if filearray is empty ('NoFileFound' if not defined)
	 *  @param   int			$maxlength          Maximum length of file name shown.
	 *  @param	 string			$title				Title before list. Use 'none' to disable title.
	 *  @param	 string 		$url				Full url to use for click links ('' = autodetect)
	 *  @param	 int<0,1>		$showrelpart		0=Show only filename (default), 1=Show first level 1 dir
	 *  @param   int<-1,1> 		$permtoeditline     Permission to edit document line (You must provide a value, -1 is deprecated and must not be used any more)
	 *  @param   string 		$upload_dir         Full path directory so we can know dir relative to MAIN_DATA_ROOT. Fill this to complete file data with database indexes.
	 *  @param   string 		$sortfield          Sort field ('name', 'size', 'position', ...)
	 *  @param   string 		$sortorder          Sort order ('ASC' or 'DESC')
	 *  @param   int<0,1>  		$disablemove        1=Disable move button, 0=Position move is possible.
	 *  @param	 int<0,1>		$addfilterfields	Add the line with filters
	 *  @param	 int<-1,1>		$disablecrop		Disable crop feature on images (-1 = auto, prefer to set it explicitly to 0 or 1)
	 *  @param	 string			$moreattrondiv		More attributes on the div for responsive. Example 'style="height:280px; overflow: auto;"'
	 *  @param	 array<string,mixed>	$moreoptions	Add more options like array('afteruploadtitle', ...)
	 * 	@return	 int								Return integer <0 if KO, nb of files shown if OK
	 *  @see list_of_autoecmfiles()
	 */
	public function list_of_documents($filearray, $object, $modulepart, $param = '', $forcedownload = 0, $relativepath = '', $permonobject = 1, $useinecm = 0, $textifempty = '', $maxlength = 0, $title = '', $url = '', $showrelpart = 0, $permtoeditline = -1, $upload_dir = '', $sortfield = '', $sortorder = 'ASC', $disablemove = 1, $addfilterfields = 0, $disablecrop = -1, $moreattrondiv = '', $moreoptions = array())
	{
		// phpcs:enable
		global $user, $conf, $langs, $hookmanager, $form;
		global $sortfield, $sortorder;
		global $dolibarr_main_url_root;

		if ($disablecrop == -1) {
			$disablecrop = 1;
			// Values here must be supported by the photos_resize.php page.
			if (in_array($modulepart, array('bank', 'bom', 'expensereport', 'facture', 'facture_fournisseur', 'holiday', 'medias', 'member', 'mrp', 'project', 'product', 'produit', 'propal', 'service', 'societe', 'tax', 'tax-vat', 'ticket', 'user'))) {
				$disablecrop = 0;
			}
		}

		// Define relative path used to store the file
		if (empty($relativepath)) {
			$relativepath = (!empty($object->ref) ? dol_sanitizeFileName($object->ref) : '').'/';
			if (!empty($object->element) && $object->element == "societe" && !empty($object->id)) {
				$relativepath = ($object->id).'/';
			} elseif (!empty($object->element) && $object->element == 'invoice_supplier') {
				$relativepath = get_exdir($object->id, 2, 0, 0, $object, 'invoice_supplier').$relativepath; // TODO Call using a defined value for $relativepath
			} elseif (!empty($object->element) && $object->element == 'project_task') {
				$relativepath = 'Call_not_supported_._Call_function_using_a_defined_relative_path_.';
			}
		}
		// For backward compatibility, we detect file stored into an old path
		if (getDolGlobalInt('PRODUCT_USE_OLD_PATH_FOR_PHOTO') && isset($filearray[0]) && $filearray[0]['level1name'] == 'photos') {
			$relativepath = preg_replace('/^.*\/produit\//', '', $filearray[0]['path']).'/';
		}

		// Defined relative dir to DOL_DATA_ROOT
		$relativedir = '';
		if ($upload_dir) {
			$relativedir = preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'/', '', $upload_dir);
			$relativedir = preg_replace('/^[\\/]/', '', $relativedir);
		}

		// For example here $upload_dir = '/pathtodocuments/commande/SO2001-123/'
		// For example here $upload_dir = '/pathtodocuments/tax/vat/1'
		// For example here $upload_dir = '/home/ldestailleur/git/dolibarr_dev/documents/fournisseur/facture/6/1/SI2210-0013' and relativedir='fournisseur/facture/6/1/SI2210-0013'

		$hookmanager->initHooks(array('formfile'));
		$parameters = array(
				'filearray' => $filearray,
				'modulepart' => $modulepart,
				'param' => $param,
				'forcedownload' => $forcedownload,
				'relativepath' => $relativepath, // relative filename to module dir
				'relativedir' => $relativedir, // relative dirname to DOL_DATA_ROOT
				'permtodelete' => $permonobject,
				'useinecm' => $useinecm,
				'textifempty' => $textifempty,
				'maxlength' => $maxlength,
				'title' => $title,
				'url' => $url
		);
		// @phan-suppress-next-line PhanTypeMismatchArgumentNullable
		$reshook = $hookmanager->executeHooks('showFilesList', $parameters, $object);

		if (!empty($reshook)) { // null or '' for bypass
			return $reshook;
		} else {
			if (!is_object($form)) {
				include_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php'; // The component may be included into ajax page that does not include the Form class
				$form = new Form($this->db);
			}

			if (!preg_match('/&id=/', $param) && isset($object->id)) {
				$param .= '&id='.$object->id;
			}
			$relativepathwihtoutslashend = preg_replace('/\/$/', '', $relativepath);
			if ($relativepathwihtoutslashend) {
				$param .= '&file='.urlencode($relativepathwihtoutslashend);
			}

			if ($permtoeditline < 0) {  // Old behaviour for backward compatibility. New feature should call method with value 0 or 1
				$permtoeditline = 0;
				if (in_array($modulepart, array('product', 'produit', 'service'))) {
					'@phan-var-force Product $object';
					if ($user->hasRight('produit', 'creer') && $object->type == Product::TYPE_PRODUCT) {
						$permtoeditline = 1;
					}
					if ($user->hasRight('service', 'creer') && $object->type == Product::TYPE_SERVICE) {
						$permtoeditline = 1;
					}
				}
			}
			if (!getDolGlobalString('MAIN_UPLOAD_DOC')) {
				$permtoeditline = 0;
				$permonobject = 0;
			}
			if (empty($url)) {
				$url = $_SERVER["PHP_SELF"];
			}

			static $documentdownloadselectioncounter = 0;
			$documentdownloadselectioncounter++;
			$downloadselectionformid = 'documentdownloadselectionformlist'.$documentdownloadselectioncounter;
			$downloadselectionentity = (is_object($object) && !empty($object->entity)) ? (int) $object->entity : (int) $conf->entity;
			// The batch-download form must stay outside the rename form while file checkboxes still target it with the HTML form attribute.
			print $this->getDocumentDownloadSelectionFormHtml($downloadselectionformid, $modulepart, $downloadselectionentity);

			// Show title of list of existing files
			$morehtmlright = '';
			if (!empty($moreoptions['showhideaddbutton']) && $conf->use_javascript_ajax) {
				$tmpurlforbutton = 'javascript:console.log("open add file form"); if (jQuery(".divattachnewfile").is(":hidden")) { jQuery(".divattachnewfile").removeClass("hidden"); jQuery(".divattachnewfile input[type=\'file\']").first().click(); } else { jQuery(".divattachnewfile").addClass("hidden"); } void(0);';
				$morehtmlright .= dolGetButtonTitle($langs->trans('New'), '', 'fa fa-plus-circle', $tmpurlforbutton, '', $permtoeditline);
			}
			$morehtmlright .= $this->getDocumentDownloadSelectionButtonHtml($downloadselectionformid);

			if ((empty($useinecm) || $useinecm == 3 || $useinecm == 6) && $title != 'none') {
				print load_fiche_titre($title ? $title : $langs->trans("AttachedFiles"), $morehtmlright, 'file-upload', 0, '', 'table-list-of-attached-files');
			}
			if (!empty($moreoptions) && $moreoptions['afteruploadtitle']) {
				print '<!-- Add form from $moreoptions[\'afteruploadtitle\'] -->';
				print '<div class="divattachnewfile'.((!empty($moreoptions['showhideaddbutton']) && $conf->use_javascript_ajax) ? ' hidden' : '').'">'.$moreoptions['afteruploadtitle'].'</div>';
			}

			// Show the table
			print '<!-- html.formfile::list_of_documents -->'."\n";
			if (GETPOST('action', 'aZ09') == 'editfile' && $permtoeditline) {
				print '<form action="'.$_SERVER["PHP_SELF"].'?'.$param.'" method="POST">';
				print '<input type="hidden" name="token" value="'.newToken().'">';
				print '<input type="hidden" name="action" value="renamefile">';
				print '<input type="hidden" name="id" value="'.(is_object($object) ? $object->id : '').'">';
				print '<input type="hidden" name="modulepart" value="'.$modulepart.'">';
			}

			print '<div class="div-table-responsive-no-min"'.($moreattrondiv ? ' '.$moreattrondiv : '').'>';
			print '<table id="tablelines" class="centpercent liste noborder nobottom">'."\n";

			if (!empty($addfilterfields)) {
				print '<tr class="liste_titre nodrag nodrop">';
				print '<td class="liste_titre"></td>';
				print '<td class="liste_titre"><input type="text" class="maxwidth200 search_doc_ref" name="search_doc_ref" value="'.dolPrintHTMLForAttribute(GETPOST('search_doc_ref', 'alpha')).'" placeholder="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Filter")).'" autocomplete="off"></td>';
				print '<td class="liste_titre"></td>';
				print '<td class="liste_titre"></td>';
				if (empty($useinecm) || $useinecm == 4 || $useinecm == 5 || $useinecm == 6) {
					print '<td class="liste_titre"></td>';
				}
				if (empty($moreoptions['hideshared'])) {
					print '<td class="liste_titre"></td>';
				}
				if (!empty($moreoptions['buttons'])) {
					print '<td class="liste_titre"></td>';
				}
				print '<td class="liste_titre"></td>';
				if (empty($disablemove) && count($filearray) > 1) {
					print '<td class="liste_titre"></td>';
				}
				print "</tr>\n";

				// Filter lines on file name, client side (the list of files is not paginated)
				$this->printJsToFilterOnFileName(1);
			}

			// Get list of files stored into database for the same relative directory
			if ($relativedir) {
				completeFileArrayWithDatabaseInfo($filearray, $relativedir, $object);
				'@phan-var-force array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string,position_name:string,cover:string,keywords:string,acl:string,rowid:int,label:string,share:string}> $filearray';

				//var_dump($sortfield.' - '.$sortorder);
				if ($sortfield && $sortorder) {	// If $sortfield is for example 'position_name', we will sort on the property 'position_name' (that is concat of position+name)
					$filearray = dol_sort_array($filearray, $sortfield, $sortorder, 1);
				}
			}

			print '<tr class="liste_titre nodrag nodrop">';
			print '<th class="center width25">'.$this->getDocumentDownloadSelectionAllCheckboxHtml($downloadselectionformid, $downloadselectionformid.'_all').'</th>';
			// Name
			print_liste_field_titre('Documents2', $url, "name", "", $param, '', $sortfield, $sortorder, 'left ');
			// Size
			print_liste_field_titre('Size', $url, "size", "", $param, '', $sortfield, $sortorder, 'right ');
			// Date
			print_liste_field_titre('Date', $url, "date", "", $param, '', $sortfield, $sortorder, 'center ');
			// Preview
			if (empty($useinecm) || $useinecm == 4 || $useinecm == 5 || $useinecm == 6) {
				print_liste_field_titre('', $url, "", "", $param, '', $sortfield, $sortorder, 'center '); // Preview
			}
			// Shared or not - Hash of file
			if (empty($moreoptions['hideshared'])) {
				//print_liste_field_titre('Shared');
				print_liste_field_titre('');
			}
			// Custom action buttons
			if (!empty($moreoptions['buttons'])) {
				print_liste_field_titre('');
			}
			// Action button
			print_liste_field_titre('');
			if (empty($disablemove) && count($filearray) > 1) {
				// Move
				print_liste_field_titre('');
			}
			print "</tr>\n";

			$nboffiles = count($filearray);
			if ($nboffiles > 0) {
				include_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
			}

			$i = 0;
			$nboflines = 0;
			$lastrowid = 0;
			$parametersByDefault = array(
				'modulepart' => $modulepart,
				'relativepath' => $relativepath,
				'permtoedit' => $permtoeditline,
				'permonobject' => $permonobject,
			);
			foreach ($filearray as $key => $file) {      // filearray must be only files here
				if ($file['name'] != '.' && $file['name'] != '..' && !preg_match('/\.meta$/i', $file['name'])) {
					if (array_key_exists('rowid', $filearray[$key]) && $filearray[$key]['rowid'] > 0) {
						$lastrowid = $filearray[$key]['rowid'];
					}
					//var_dump($filearray[$key]);

					// get specific parameters from file attributes if set or get default ones
					$modulepart = ($file['modulepart'] ?? $parametersByDefault['modulepart']);
					$relativepath = ($file['relativepath'] ?? $parametersByDefault['relativepath']);
					$permtoeditline = ($file['permtoedit'] ?? $parametersByDefault['permtoedit']);
					$permonobject = ($file['permonobject'] ?? $parametersByDefault['permonobject']);

					// Note: for supplier invoice, $modulepart may be already 'facture_fournisseur' and $relativepath may be already '6/1/SI2210-0013/'
					if (empty($relativepath) || empty($modulepart)) {
						$filepath = $file['level1name'].'/'.$file['name'];
					} else {
						$filepath = $relativepath.$file['name'];
					}
					if (empty($modulepart)) {
						$modulepart = basename(dirname($file['path']));
					}
					if (empty($relativepath)) {
						$relativepath = preg_replace('/\/(.+)/', '', $filepath) . '/';
					}

					$editline = 0;
					$nboflines++;
					print '<!-- Line list_of_documents '.$key.' relativepath = '.$relativepath.' -->'."\n";
					// Do we have entry into database ?

					print '<!-- In database: position='.(array_key_exists('position', $filearray[$key]) ? $filearray[$key]['position'] : 0).' -->'."\n";
					print '<tr class="oddeven" id="row-'.((array_key_exists('rowid', $filearray[$key]) && $filearray[$key]['rowid'] > 0) ? $filearray[$key]['rowid'] : 'AFTER'.$lastrowid.'POS'.($i + 1)).'" data-filename="'.dolPrintHTMLForAttribute($file['name']).'">';

					print '<td class="center width25">'.$this->getDocumentDownloadSelectionCheckboxHtml($downloadselectionformid, $modulepart, $filepath, (is_object($object) && !empty($object->entity)) ? (int) $object->entity : (int) $conf->entity, $downloadselectionformid.'_file_'.$i).'</td>';

					// File name
					print '<td class="minwidth200imp tdoverflowmax300" title="'.dolPrintHTMLForAttribute($file['name']).'">';

					// Show file name with link to download
					//print "XX".$file['name'];	//$file['name'] must be utf8
					print '<a class="paddingright valignmiddle" ';
					if (getDolGlobalInt('MAIN_DISABLE_FORCE_SAVEAS') == 2) {
						print 'target="_blank" ';
					}
					print 'href="'.DOL_URL_ROOT.'/document.php?modulepart='.urlencode($modulepart);
					if ($forcedownload) {
						print '&attachment=1';
					}
					if (!empty($object->entity)) {
						print '&entity='.((int) $object->entity);
					}
					print '&file='.urlencode($filepath);
					print '">';
					print img_mime($file['name'], $file['name'].' ('.dol_print_size($file['size'], 0, 0).')', 'inline-block valignmiddle paddingright');
					if ($showrelpart == 1) {
						print $relativepath;
					}
					//print dol_trunc($file['name'],$maxlength,'middle');

					//var_dump(dirname($filepath).' - '.dirname(GETPOST('urlfile', 'alpha')));

					if (GETPOST('action', 'aZ09') == 'editfile' && $file['name'] == basename(GETPOST('urlfile', 'alpha')) && dirname($filepath) == dirname(GETPOST('urlfile', 'alpha'))) {
						print '</a>';
						$section_dir = dirname(GETPOST('urlfile', 'alpha'));
						if (!preg_match('/\/$/', $section_dir)) {
							$section_dir .= '/';
						}
						print '<input type="hidden" name="section_dir" value="'.$section_dir.'">';
						print '<input type="hidden" name="renamefilefrom" value="'.dol_escape_htmltag($file['name']).'">';
						print '<input type="text" name="renamefileto" class="centpercentminusx" value="'.dol_escape_htmltag($file['name']).'" spellcheck="false">';
						$editline = 1;
					} else {
						$filenametoshow = preg_replace('/\.noexe$/', '', $file['name']);
						print dolPrintHTML(dol_trunc($filenametoshow, 200));
						print '</a>';
					}
					// Preview link
					if (!$editline) {
						print $this->showPreview($file, $modulepart, $filepath, 0, '&entity='.(empty($object->entity) ? $conf->entity : $object->entity));
					}

					// Previous versions of the file, kept when it was replaced by an upload (see MAIN_DOCUMENT_KEEP_VERSIONS)
					if (!$editline && !empty($file['fullname']) && is_dir(dol_osencode(dirname($file['fullname']).'/.versions'))) {
						$versions = dol_dir_list(dirname($file['fullname']).'/.versions', 'files', 0, '^'.preg_quote($file['name'], '/').'\.v\d+$', null, 'name', SORT_DESC, 1, 1);
						if (count($versions)) {
							print '<details class="documentversions">';
							print '<summary class="opacitymedium small">'.$langs->trans("PreviousVersionsOfFile", count($versions)).'</summary>';
							foreach ($versions as $version) {
								$versiontimestamp = (int) preg_replace('/^.*\.v/', '', $version['name']);
								print '<div class="small paddingleft">';
								print '<a href="'.DOL_URL_ROOT.'/document.php?modulepart='.urlencode($modulepart);
								if (!empty($object->entity)) {
									print '&entity='.((int) $object->entity);
								}
								print '&file='.urlencode((dirname($filepath) != '.' ? dirname($filepath).'/' : '').'.versions/'.$version['name']).'">';
								print img_picto('', 'download', 'class="paddingright"');
								print dol_print_date($versiontimestamp, 'dayhour', 'tzuser');
								print '</a>';
								print ' <span class="opacitymedium">'.dol_print_size($version['size'], 1, 1).'</span>';
								print '</div>';
							}
							print '</details>';
						}
					}

					print "</td>\n";

					// Size
					$sizetoshow = dol_print_size($file['size'], 1, 1);
					$sizetoshowbytes = dol_print_size($file['size'], 0, 1);
					print '<td class="right nowraponall">';
					if ($sizetoshow == $sizetoshowbytes) {
						print $sizetoshow;
					} else {
						print $form->textwithpicto($sizetoshow, price($file['size'], 0, $langs, 0, 0).' '.$langs->trans("b"), -1);
					}
					print '</td>';

					// Date
					print '<td class="center nowraponall">'.dol_print_date($file['date'], "dayhour", "tzuser").'</td>';

					// Preview
					$fileinfo = pathinfo($file['name']);
					if (empty($useinecm) || $useinecm == 4 || $useinecm == 5 || $useinecm == 6) {
						print '<td class="center">';
						if (image_format_supported($file['name']) >= 0) {
							if ($useinecm == 5 || $useinecm == 6) {
								$smallfile = getImageFileNameForSize($file['name'], ''); // There is no thumb for ECM module and Media filemanager, so we use true image. TODO Change this for better performance.
							} else {
								$smallfile = getImageFileNameForSize($file['name'], '_small'); // For new thumbs using same ext (in lower case however) than original
							}
							if (!dol_is_file($file['path'].'/'.$smallfile)) {
								$smallfile = getImageFileNameForSize($file['name'], '_small', '.png'); // For backward compatibility of old thumbs that were created with filename in lower case and with .png extension
							}
							if (!dol_is_file($file['path'].'/'.$smallfile)) {
								$smallfile = getImageFileNameForSize($file['name'], ''); // This is in case no _small image exist
							}
							//print $file['path'].'/'.$smallfile.'<br>';

							$urlforhref = getAdvancedPreviewUrl($modulepart, $relativepath.$fileinfo['filename'].'.'.strtolower($fileinfo['extension']), 1, '&entity='.(empty($object->entity) ? $conf->entity : $object->entity));
							if (empty($urlforhref)) {
								$urlforhref = DOL_URL_ROOT.'/viewimage.php?modulepart='.urlencode($modulepart).'&entity='.(empty($object->entity) ? $conf->entity : $object->entity).'&file='.urlencode($relativepath.$fileinfo['filename'].'.'.strtolower($fileinfo['extension']));
								print '<a href="'.$urlforhref.'" class="aphoto" target="_blank" rel="noopener noreferrer">';
							} else {
								print '<a href="'.$urlforhref['url'].'" class="'.$urlforhref['css'].'" target="'.$urlforhref['target'].'" mime="'.$urlforhref['mime'].'">';
							}
							print '<img class="photo maxwidth200 shadow valignmiddle"';
							if ($useinecm == 4 || $useinecm == 5 || $useinecm == 6) {
								print ' height="20"';
							} else {
								//print ' style="max-height: '.$maxheightmini.'px"';
								print ' style="max-height: 24px"';
							}
							print ' src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.urlencode($modulepart).'&entity='.(empty($object->entity) ? $conf->entity : $object->entity).'&file='.urlencode($relativepath.$smallfile);
							if (!empty($filearray[$key]['date'])) {	// We know the date of file, we can use it as cache key so URL will be in browser cache as long as file date is not modified.
								print '&cache='.urlencode((string) $filearray[$key]['date']);
							}
							print '" title="">';
							print '</a>';
						}
						print '</td>';
					}

					// Shared or not - Hash of file
					if (empty($moreoptions['hideshared'])) {
						print '<td class="center nowraponsmartphone">';
						if ($relativedir && $filearray[$key]['rowid'] > 0) {	// only if we are in a mode where a scan of dir were done and we have id of file in ECM table
							if ($editline) {
								print '<label for="idshareenabled'.$key.'">'.$langs->trans("FileSharedViaALink").'</label> ';
								print '<input class="inline-block" type="checkbox" id="idshareenabled'.$key.'" name="shareenabled"'.($file['share'] ? ' checked="checked"' : '').' /> ';
							} else {
								if ($file['share']) {
									// Define $urlwithroot
									$urlwithouturlroot = dolGetUrlWithoutUrlRoot();
									$urlwithroot = $urlwithouturlroot.DOL_URL_ROOT; // This is to use external domain name found into config file
									//$urlwithroot=DOL_MAIN_URL_ROOT;					// This is to use same domain name than current

									//print '<span class="opacitymedium">'.$langs->trans("Hash").' : '.$file['share'].'</span>';
									$forcedownload = getDolGlobalInt('MAIN_FORCE_DOWNLOAD_IN_HTML_FORMFILE');
									$paramlink = '';
									if (!empty($file['share'])) {
										$paramlink .= /* ($paramlink ? '&' : ''). */'hashp='.$file['share']; // Hash for public share
									}
									if ($forcedownload) {
										$paramlink .= ($paramlink ? '&' : '').'attachment=1';
									}

									$fulllink = $urlwithroot.'/document.php'.($paramlink ? '?'.$paramlink : '');

									print '<!-- shared link -->';
									print '<a href="'.$fulllink.'" target="_blank" rel="noopener" data-showidonhover="downloadlink'.$filearray[$key]['rowid'].'">';
									print img_picto($langs->trans("FileSharedViaALink"), 'collab');
									print '</a> ';
									print '<input type="text" class="centpercentminusx minwidth50imp nopadding small downloadexternallink showonhover" id="downloadlink'.$filearray[$key]['rowid'].'" name="downloadexternallink" title="'.dol_escape_htmltag($langs->trans("FileSharedViaALink")).'" value="'.dol_escape_htmltag($fulllink).'" spellcheck="false">';
								} else {
									//print '<span class="opacitymedium">'.$langs->trans("FileNotShared").'</span>';
								}
							}
						}
						print '</td>';
					}

					// Custom actions buttons
					if (!empty($moreoptions['buttons'])) {
						print '<td>';
						foreach ($moreoptions['buttons'] as $moreoptval) {
							print '<a href="'.$moreoptval['url'].'&urlfile='.urlencode($file['name']).'">';
							print $moreoptval['picto'];
							print '</a>';
						}
						print '</td>';
					}

					// Hard coded common actions buttons (1 column or 2 if !disablemove)
					if (!$editline) {
						// Delete or view link
						// ($param must start with &)
						print '<td class="valignmiddle right actionbuttons nowraponall"><!-- action on files -->';
						if ($useinecm == 1 || $useinecm == 5) {	// ECM manual tree only
							// $section is inside $param
							$newparam = preg_replace('/&file=.*$/', '', $param); // We don't need param file=
							$backtopage = DOL_URL_ROOT.'/ecm/index.php?&section_dir='.urlencode($relativepath).$newparam;
							print '<a class="editfielda editfilelink" href="'.DOL_URL_ROOT.'/ecm/file_card.php?urlfile='.urlencode($file['name']).$param.'&backtopage='.urlencode($backtopage).'" rel="'.urlencode($file['name']).'">'.img_edit('default', 0, 'class="paddingrightonly"').'</a>';
						}

						if (empty($useinecm) || $useinecm == 2 || $useinecm == 3 || $useinecm == 6) {	// 6=Media file manager
							$newmodulepart = $modulepart;
							if (in_array($modulepart, array('product', 'produit', 'service'))) {
								$newmodulepart = 'produit|service';
							}
							if (image_format_supported($file['name']) > 0) {
								if ($permtoeditline) {
									$moreparaminurl = '';
									if (!empty($object->id) && $object->id > 0) {
										$moreparaminurl .= '&id='.$object->id;
									} elseif (GETPOST('website', 'alpha')) {
										$moreparaminurl .= '&website='.GETPOST('website', 'alpha');
									}
									// Set the backtourl
									if ($modulepart == 'medias' && !GETPOST('website')) {
										$moreparaminurl .= '&backtourl='.urlencode(DOL_URL_ROOT.'/ecm/index_medias.php?file_manager=1&modulepart='.$modulepart.'&section_dir='.$relativepath);
									}
									// Link to convert into webp
									if (!preg_match('/\.webp$/i', $file['name'])) {
										if ($modulepart == 'medias' && !GETPOST('website')) {
											print '<a href="'.DOL_URL_ROOT.'/ecm/index_medias.php?action=confirmconvertimgwebp&token='.newToken().'&section_dir='.urlencode($relativepath).'&filetoregenerate='.urlencode($fileinfo['basename']).'&module='.$modulepart.$param.$moreparaminurl.'" title="'.dol_escape_htmltag($langs->trans("GenerateChosenImgWebp")).'">'.img_picto('', 'images', 'class="flip marginrightonly"').'</a>';
										} elseif ($modulepart == 'medias' && GETPOST('website')) {
											print '<a href="'.DOL_URL_ROOT.'/website/index.php?action=confirmconvertimgwebp&token='.newToken().'&section_dir='.urlencode($relativepath).'&filetoregenerate='.urlencode($fileinfo['basename']).'&module='.$modulepart.$param.$moreparaminurl.'" title="'.dol_escape_htmltag($langs->trans("GenerateChosenImgWebp")).'">'.img_picto('', 'images', 'class="flip marginrightonly"').'</a>';
										}
									}
								}
							}
							if (!$disablecrop && image_format_supported($file['name']) > 0) {
								if ($permtoeditline) {
									// Link to resize
									$moreparaminurl = '';
									if (!empty($object->id) && $object->id > 0) {
										$moreparaminurl .= '&id='.$object->id;
									} elseif (GETPOST('website', 'alpha')) {
										$moreparaminurl .= '&website='.GETPOST('website', 'alpha');
									}
									// Set the backtourl
									if ($modulepart == 'medias' && !GETPOST('website')) {
										$moreparaminurl .= '&backtourl='.urlencode(DOL_URL_ROOT.'/ecm/index_medias.php?file_manager=1&modulepart='.$modulepart.'&section_dir='.$relativepath);
									}
									// Keep the popup mode (no menus) when the file manager is open into a dialog popup
									if (GETPOSTINT('dol_hide_topmenu')) {
										$moreparaminurl .= '&dol_hide_topmenu='.GETPOSTINT('dol_hide_topmenu');
									}
									if (GETPOSTINT('dol_hide_leftmenu')) {
										$moreparaminurl .= '&dol_hide_leftmenu='.GETPOSTINT('dol_hide_leftmenu');
									}
									if (GETPOST('dol_openinpopup', 'aZ09')) {
										$moreparaminurl .= '&dol_openinpopup='.urlencode(GETPOST('dol_openinpopup', 'aZ09'));
									}
									//var_dump($moreparaminurl);
									print '<a class="editfielda" href="'.DOL_URL_ROOT.'/core/photos_resize.php?modulepart='.urlencode($newmodulepart).$moreparaminurl.'&file='.urlencode($relativepath.$fileinfo['filename'].'.'.strtolower($fileinfo['extension'])).'" title="'.dol_escape_htmltag($langs->trans("ResizeOrCrop")).'">'.img_picto($langs->trans("ResizeOrCrop"), 'resize', 'class="paddingrightonly"').'</a>';
								}
							}

							if ($permtoeditline) {
								$paramsectiondir = (in_array($modulepart, array('medias', 'ecm')) ? '&section_dir='.urlencode($relativepath) : '');
								print '<a class="editfielda reposition editfilelink paddingright marginleftonly" href="'.(($useinecm == 1 || $useinecm == 5) ? '#' : ($url.'?action=editfile&urlfile='.urlencode($filepath).$paramsectiondir.$param)).'" rel="'.$filepath.'">'.img_edit('default', 0, 'class="paddingrightonly"').'</a>';
							}
						}
						// This icon is independent from the preview link and always asks document.php for an attachment response.
						print '<a class="reposition documentforcedownloadlink paddingright marginleftonly" href="'.$this->getDocumentForceDownloadUrl($modulepart, $filepath, (is_object($object) && !empty($object->entity)) ? (int) $object->entity : (int) $conf->entity).'" title="'.dol_escape_htmltag($langs->trans("ForceDownloadDocument")).'" aria-label="'.dol_escape_htmltag($langs->trans("ForceDownloadDocument")).'">'.img_picto($langs->trans("ForceDownloadDocument"), 'download', 'class="paddingrightonly"').'</a>';
						// Output link to delete file
						if ($permonobject) {
							$useajax = 1;
							if (!empty($conf->dol_use_jmobile)) {
								$useajax = 0;
							}
							if (empty($conf->use_javascript_ajax)) {
								$useajax = 0;
							}
							if (getDolGlobalString('MAIN_ECM_DISABLE_JS')) {
								$useajax = 0;
							}

							print '<a href="'.((($useinecm && $useinecm != 3 && $useinecm != 6) && $useajax) ? '#' : ($url.'?action=deletefile&token='.newToken().'&urlfile='.urlencode($filepath).$param)).'" class="reposition deletefilelink paddingright marginleftonly" rel="'.$filepath.'">'.img_delete().'</a>';
						}
						print "</td>";

						if (empty($disablemove) && count($filearray) > 1) {
							if ($nboffiles > 1 && $conf->browser->layout != 'phone') {
								print '<td class="linecolmove tdlineupdown center">';
								if ($i > 0) {
									print '<a class="lineupdown" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=up&token='.newToken().'&rowid='.$object->id.'">'.img_up('default', 0, 'imgupforline').'</a>';
								}
								if ($i < ($nboffiles - 1)) {
									print '<a class="lineupdown" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=down&token='.newToken().'&rowid='.$object->id.'">'.img_down('default', 0, 'imgdownforline').'</a>';
								}
								print '</td>';
							} else {
								print '<td'.(($conf->browser->layout != 'phone') ? ' class="linecolmove tdlineupdown center"' : ' class="linecolmove center"').'>';
								print '</td>';
							}
						}
					} else {
						print '<td class="right">';
						print '<input type="hidden" name="ecmfileid" value="'.(empty($filearray[$key]['rowid']) ? '' : $filearray[$key]['rowid']).'">';
						print '<input type="submit" class="button button-save smallpaddingimp" name="renamefilesave" value="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Save")).'">';
						print '<input type="submit" class="button button-cancel smallpaddingimp" name="cancel" value="'.dolPrintHTMLForAttribute($langs->transnoentitiesnoconv("Cancel")).'">';
						print '</td>';
						if (empty($disablemove) && count($filearray) > 1) {
							print '<td class="right"></td>';
						}
					}
					print "</tr>\n";

					$i++;
				}
			}
			if ($nboffiles == 0) {
				$colspan = '7';
				if (!empty($moreoptions['buttons'])) {
					$colspan++;
				}
				if (!empty($moreoptions['hideshared'])) {
					$colspan++;
				}
				if (empty($disablemove) && count($filearray) > 1) {
					$colspan++; // 6 columns or 7
				}
				print '<tr class="oddeven"><td colspan="'.$colspan.'">';
				if (empty($textifempty)) {
					print '<span class="opacitymedium">'.$langs->trans("NoFileFound").'</span>';
				} else {
					print '<span class="opacitymedium">'.dolPrintHTML($textifempty).'</span>';
				}
				print '</td></tr>';
			}

			print "</table>";
			print '</div>';

			if ($nboflines > 1 && is_object($object)) {
				if (!empty($conf->use_javascript_ajax) && $permtoeditline) {
					$table_element_line = 'ecm_files';	// used by ajaxrow.tpl.php
					include DOL_DOCUMENT_ROOT.'/core/tpl/ajaxrow.tpl.php';
				}
			}

			print ajax_autoselect('downloadlink');
			print $this->getDocumentDownloadSelectionScript();

			if (GETPOST('action', 'aZ09') == 'editfile' && $permtoeditline) {
				print '</form>';
			}

			return $nboffiles;
		}
	}


	/**
	 *	Print the JS code to filter, client side, the lines of a list of files (rows tr.oddeven with attribute data-filename)
	 *	from the value of the input with class search_doc_ref.
	 *
	 *	@param	int<0,1>	$disableenter	1=Disable the submit of the parent form when pressing Enter into the filter input
	 *	@return	void
	 */
	private function printJsToFilterOnFileName($disableenter = 0)
	{
		global $conf;

		if (empty($conf->use_javascript_ajax)) {
			return;
		}

		print '<script nonce="'.getNonce().'">
		jQuery(document).ready(function() {
			function dolFilterDocLines(input) {
				var search = jQuery(input).val().toLowerCase();
				var lines = jQuery(input).closest("table").find("tr.oddeven[data-filename]");
				lines.each(function() {
					var filename = String(jQuery(this).attr("data-filename") || "").toLowerCase();
					jQuery(this).toggle(search == "" || filename.indexOf(search) >= 0);
				});
				/* Keep the bottom border and rounded corners on the last visible line */
				lines.removeClass("lastvisible");
				if (search != "") {
					lines.filter(":visible").last().addClass("lastvisible");
				}
			}
			jQuery("input.search_doc_ref").off(".dolfilterdoc").on("keyup.dolfilterdoc input.dolfilterdoc", function() {
				dolFilterDocLines(this);
			})'.($disableenter ? '.on("keydown.dolfilterdoc", function(e) {
				if (e.key === "Enter") {
					e.preventDefault();	/* Do not submit the parent form */
				}
			})' : '').'.each(function() {
				var input = this;
				if (jQuery(input).val() != "") {
					dolFilterDocLines(input);	/* Filter kept after a reload (edit, rename, cancel) */
				}
				/* Keep the filter when a link of a line reloads the page (edit button) */
				jQuery(input).closest("table").find("a.editfilelink").off(".dolfilterdoc").on("click.dolfilterdoc", function() {
					var href = jQuery(this).attr("href");
					var search = jQuery(input).val();
					if (search != "" && href && href != "#") {
						href = href.replace(/([?&])search_doc_ref=[^&]*/, "$1").replace(/[?&]$/, "");
						jQuery(this).attr("href", href + (href.indexOf("?") >= 0 ? "&" : "?") + "search_doc_ref=" + encodeURIComponent(search));
					}
				});
			});
		});
		</script>'."\n";
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Show list of documents in a directory of ECM module.
	 *
	 *  @param	string	$upload_dir         Directory that was scanned. This directory will contains files into subdirs REF/files
	 *	@param array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string}>	$filearray Array of files loaded by dol_dir_list('files') function before calling this.
	 *  @param  string	$modulepart         Value for modulepart used by download wrapper. Value can be $object->table_name (that is 'myobject' or 'mymodule_myobject') or $object->element.'-'.$module (for compatibility purpose)
	 *  @param  string	$param              Parameters on sort links
	 *  @param  int		$forcedownload      Force to open dialog box "Save As" when clicking on file
	 *  @param  string	$relativepath       Relative path of docs (autodefined if not provided)
	 *  @param  int		$permissiontodelete       Permission to delete
	 *  @param  int		$useinecm           Change output for use in ecm module
	 *  @param  string	$textifempty        Text to show if filearray is empty
	 *  @param  int		$maxlength          Maximum length of file name shown
	 *  @param	string 	$url				Full url to use for click links ('' = autodetect)
	 *  @param	int		$addfilterfields	Add line with filters
	 *  @return int                 		Return integer <0 if KO, nb of files shown if OK
	 *  @see list_of_documents()
	 */
	public function list_of_autoecmfiles($upload_dir, $filearray, $modulepart, $param, $forcedownload = 0, $relativepath = '', $permissiontodelete = 1, $useinecm = 0, $textifempty = '', $maxlength = 0, $url = '', $addfilterfields = 0)
	{
		// phpcs:enable
		global $conf, $langs, $hookmanager, $form;
		global $sortfield, $sortorder;
		global $search_doc_ref;
		global $search_doc_date_start, $search_doc_date_end;
		global $dolibarr_main_url_root;

		dol_syslog(get_class($this).'::list_of_autoecmfiles upload_dir='.$upload_dir.' modulepart='.$modulepart);

		// Show list of documents
		if (empty($useinecm) || $useinecm == 6) {
			print load_fiche_titre($langs->trans("AttachedFiles"));
		}
		if (empty($url)) {
			$url = $_SERVER["PHP_SELF"];
		}

		$enablebulkdownload = ($modulepart == 'invoice_supplier');

		if (!empty($addfilterfields)) {
			print '<form action="'.dol_escape_htmltag($url).'" method="'.($enablebulkdownload ? 'POST' : 'GET').'">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="module" value="'.dol_escape_htmltag($modulepart).'">';
			if ($sortfield) {
				print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
			}
			if ($sortorder) {
				print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';
			}
		}

		print '<div class="div-table-responsive-no-min">';
		print '<table class="noborder centpercent">'."\n";

		if (!empty($addfilterfields)) {
			print '<tr class="liste_titre nodrag nodrop">';
			if ($enablebulkdownload) {
				print '<td class="liste_titre center">';
				print $form->showCheckAddButtons('checkforselect', 0);
				print '</td>';
			}
			// Ref
			print '<td class="liste_titre"></td>';
			// Name
			print '<td class="liste_titre"><input type="text" class="maxwidth100onsmartphone search_doc_ref" name="search_doc_ref" value="'.dol_escape_htmltag($search_doc_ref).'" autocomplete="off"></td>';
			// Size
			print '<td class="liste_titre"></td>';
			// Date
			print '<td class="liste_titre center">';
			if ($enablebulkdownload) {
				print '<div class="nowrap">';
				print $form->selectDate(!empty($search_doc_date_start) ? $search_doc_date_start : '', 'search_doc_date_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From'));
				print '</div>';
				print '<div class="nowrap">';
				print $form->selectDate(!empty($search_doc_date_end) ? $search_doc_date_end : '', 'search_doc_date_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to'));
				print '</div>';
			}
			print '</td>';
			// Shared and action column
			print '<td class="liste_titre right">';
			if ($enablebulkdownload) {
				print '<button type="submit" class="button smallpaddingimp marginrightonly" name="action" value="download_selected">';
				print img_picto('', 'download', 'class="pictofixedwidth"').$langs->trans("Download");
				print '</button>';
			}
			$searchpicto = $form->showFilterButtons();
			print $searchpicto;
			print '</td>';
			print "</tr>\n";

			// Filter lines on file name, client side. Enter still submits the form to filter server side.
			$this->printJsToFilterOnFileName(0);
		}

		print '<tr class="liste_titre">';
		if ($enablebulkdownload) {
			print '<th class="liste_titre center maxwidthsearch"></th>';
		}
		$sortref = "fullname";
		if ($modulepart == 'invoice_supplier') {
			$sortref = 'level1name';
		}
		print_liste_field_titre("Ref", $url, $sortref, "", $param, '', $sortfield, $sortorder);
		print_liste_field_titre("Documents2", $url, "name", "", $param, '', $sortfield, $sortorder);
		print_liste_field_titre("Size", $url, "size", "", $param, '', $sortfield, $sortorder, 'right ');
		print_liste_field_titre("Date", $url, "date", "", $param, '', $sortfield, $sortorder, 'center ');
		print_liste_field_titre("Shared", $url, 'share', '', $param, '', $sortfield, $sortorder, 'right ');
		print '</tr>'."\n";

		// To show ref or specific information according to view to show (defined by $module)
		$object_instance = null;
		if ($modulepart == 'company') {
			include_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$object_instance = new Societe($this->db);
		} elseif ($modulepart == 'invoice') {
			include_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
			$object_instance = new Facture($this->db);
		} elseif ($modulepart == 'invoice_supplier') {
			include_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
			$object_instance = new FactureFournisseur($this->db);
		} elseif ($modulepart == 'propal') {
			include_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
			$object_instance = new Propal($this->db);
		} elseif ($modulepart == 'supplier_proposal') {
			include_once DOL_DOCUMENT_ROOT.'/supplier_proposal/class/supplier_proposal.class.php';
			$object_instance = new SupplierProposal($this->db);
		} elseif ($modulepart == 'order') {
			include_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
			$object_instance = new Commande($this->db);
		} elseif ($modulepart == 'order_supplier') {
			include_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.commande.class.php';
			$object_instance = new CommandeFournisseur($this->db);
		} elseif ($modulepart == 'contract') {
			include_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
			$object_instance = new Contrat($this->db);
		} elseif ($modulepart == 'product') {
			include_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
			$object_instance = new Product($this->db);
		} elseif ($modulepart == 'tax') {
			include_once DOL_DOCUMENT_ROOT.'/compta/sociales/class/chargesociales.class.php';
			$object_instance = new ChargeSociales($this->db);
		} elseif ($modulepart == 'tax-vat') {
			include_once DOL_DOCUMENT_ROOT.'/compta/tva/class/tva.class.php';
			$object_instance = new Tva($this->db);
		} elseif ($modulepart == 'salaries') {
			include_once DOL_DOCUMENT_ROOT.'/salaries/class/salary.class.php';
			$object_instance = new Salary($this->db);
		} elseif ($modulepart == 'project') {
			include_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
			$object_instance = new Project($this->db);
		} elseif ($modulepart == 'project_task') {
			include_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';
			$object_instance = new Task($this->db);
		} elseif ($modulepart == 'fichinter') {
			include_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
			$object_instance = new Fichinter($this->db);
		} elseif ($modulepart == 'user') {
			include_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
			$object_instance = new User($this->db);
		} elseif ($modulepart == 'expensereport') {
			include_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
			$object_instance = new ExpenseReport($this->db);
		} elseif ($modulepart == 'holiday') {
			include_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';
			$object_instance = new Holiday($this->db);
		} elseif ($modulepart == 'recruitment-recruitmentcandidature') {
			include_once DOL_DOCUMENT_ROOT.'/recruitment/class/recruitmentcandidature.class.php';
			$object_instance = new RecruitmentCandidature($this->db);
		} elseif ($modulepart == 'banque') {
			include_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
			$object_instance = new Account($this->db);
		} elseif ($modulepart == 'bank-statement') {
			//include_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
			$object_instance = null;
		} elseif ($modulepart == 'chequereceipt') {
			include_once DOL_DOCUMENT_ROOT.'/compta/paiement/cheque/class/remisecheque.class.php';
			$object_instance = new RemiseCheque($this->db);
		} elseif ($modulepart == 'mrp-mo') {
			include_once DOL_DOCUMENT_ROOT.'/mrp/class/mo.class.php';
			$object_instance = new Mo($this->db);
		} else {
			$parameters = array('modulepart' => $modulepart);
			$reshook = $hookmanager->executeHooks('addSectionECMAuto', $parameters);
			if ($reshook > 0 && is_array($hookmanager->resArray) && count($hookmanager->resArray) > 0) {
				if (array_key_exists('classpath', $hookmanager->resArray) && !empty($hookmanager->resArray['classpath'])) {
					dol_include_once($hookmanager->resArray['classpath']);
					if (array_key_exists('classname', $hookmanager->resArray) && !empty($hookmanager->resArray['classname'])) {
						$tmpclassname = $hookmanager->resArray['classname'];
						if (is_string($tmpclassname) && class_exists($tmpclassname)) {
							$object_instance = new $tmpclassname($this->db);
						}
					}
				}
			}
		}

		//var_dump($filearray);
		//var_dump($object_instance);

		// Get list of files stored into database for same relative directory
		$relativepathfromroot = preg_replace('/'.preg_quote(DOL_DATA_ROOT.'/', '/').'/', '', $upload_dir);
		if ($relativepathfromroot) {
			completeFileArrayWithDatabaseInfo($filearray, $relativepathfromroot.'/%');
			'@phan-var-force array<array{name:string,path:string,level1name:string,relativename:string,fullname:string,date:string,size:int,perm:int,type:string,position_name:string,cover:string,keywords:string,acl:string,rowid:int,label:string,share:string}> $filearray';

			//var_dump($sortfield.' - '.$sortorder);
			if ($sortfield && $sortorder) {	// If $sortfield is for example 'position_name', we will sort on the property 'position_name' (that is concat of position+name)
				$filearray = dol_sort_array($filearray, $sortfield, $sortorder, 1);
			}
		}

		//var_dump($filearray);

		foreach ($filearray as $key => $file) {
			if (!is_dir($file['name'])
			&& $file['name'] != '.'
			&& $file['name'] != '..'
			&& $file['name'] != 'CVS'
			&& !preg_match('/\.meta$/i', $file['name'])) {
				// Define relative path used to store the file
				$relativefile = preg_replace('/'.preg_quote($upload_dir.'/', '/').'/', '', $file['fullname']);

				$id = 0;
				$ref = '';

				// To show ref or specific information according to view to show (defined by $modulepart)
				// $modulepart can be $object->table_name (that is 'mymodule_myobject') or $object->element.'-'.$module (for compatibility purpose)
				$reg = array();
				if ($modulepart == 'company' || $modulepart == 'tax' || $modulepart == 'tax-vat' || $modulepart == 'salaries') {
					preg_match('/(\d+)\/[^\/]+$/', $relativefile, $reg);
					$id = (isset($reg[1]) ? $reg[1] : '');
				} elseif ($modulepart == 'invoice_supplier') {
					preg_match('/([^\/]+)\/[^\/]+$/', $relativefile, $reg);
					$ref = (isset($reg[1]) ? $reg[1] : '');
					if (is_numeric($ref)) {
						$id = $ref;
						$ref = '';
					}
				} elseif ($modulepart == 'user') {
					// $ref may be also id with old supplier invoices
					preg_match('/(.*)\/[^\/]+$/', $relativefile, $reg);
					$id = (isset($reg[1]) ? $reg[1] : '');
				} elseif ($modulepart == 'project_task') {
					// $ref of task is the sub-directory of the project
					$reg = explode("/", $relativefile);
					$ref = (isset($reg[1]) ? $reg[1] : '');
				} elseif (in_array($modulepart, array(
					'invoice',
					'propal',
					'supplier_proposal',
					'order',
					'order_supplier',
					'contract',
					'product',
					'project',
					'project_task',
					'fichinter',
					'expensereport',
					'recruitment-recruitmentcandidature',
					'mrp-mo',
					'banque',
					'chequereceipt',
					'holiday'))) {
					preg_match('/(.*)\/[^\/]+$/', $relativefile, $reg);
					$ref = (isset($reg[1]) ? $reg[1] : '');
				} else {
					$parameters = array('modulepart' => $modulepart, 'fileinfo' => $file);
					$reshook = $hookmanager->executeHooks('addSectionECMAuto', $parameters);
					if ($reshook > 0 && is_array($hookmanager->resArray) && count($hookmanager->resArray) > 0) {
						if (array_key_exists('ref', $hookmanager->resArray) && !empty($hookmanager->resArray['ref'])) {
							$ref = $hookmanager->resArray['ref'];
						}
						if (array_key_exists('id', $hookmanager->resArray) && !empty($hookmanager->resArray['id'])) {
							$id = $hookmanager->resArray['id'];
						}
					}
					//print 'Error: Value for modulepart = '.$modulepart.' is not yet implemented in function list_of_autoecmfiles'."\n";
				}

				if (!$id && !$ref) {
					continue;
				}

				$found = 0;
				if (!empty($conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref])) {
					$found = 1;
				} else {
					//print 'Fetch '.$id." - ".$ref.' class='.get_class($object_instance).'<br>';

					$result = 0;
					if (is_object($object_instance)) {
						$object_instance->id = 0;
						$object_instance->ref = '';
						if ($id) {
							$result = $object_instance->fetch($id);
						} else {
							$result = $object_instance->fetch(0, $ref);
							if ($result < 0) {
								print $object_instance->error;
							} elseif ($result == 0) {
								// fetchOneLike looks for objects with wildcards in its reference.
								// It is useful for those masks who get underscores instead of their actual symbols (because the _ had replaced all forbidden chars into filename)
								// TODO Example when this is needed ?
								// This may find when ref is 'A_B' and date was stored as 'A~B' into database, but in which case do we have this ?
								// May be we can add hidden option to enable this.
								$result = $object_instance->fetchOneLike($ref);
							}
						}
					}

					if ($result > 0) {  // Save object loaded into a cache
						$found = 1;
						$conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref] = clone $object_instance;
					}
					if ($result == 0) {
						$found = 1;
						$conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref] = 'notfound';
						unset($filearray[$key]);
					}
				}

				if ($found <= 0 || !is_object($conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref])) {
					continue; // We do not show orphelins files
				}
				if ($modulepart == 'invoice_supplier' && (int) $conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref]->entity !== (int) $conf->entity) {
					continue;
				}

				print '<!-- Line list_of_autoecmfiles key='.$key.' -->'."\n";
				print '<tr class="oddeven" data-filename="'.dolPrintHTMLForAttribute($file['name']).'">';
				if ($enablebulkdownload) {
					print '<td class="center">';
					print '<input type="checkbox" class="flat checkforselect" name="selectedfiles[]" value="'.dol_escape_htmltag($relativefile).'">';
					print '</td>';
				}
				// Ref
				print '<td class="tdoverflowmax150">';
				if ($found > 0 && is_object($conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref])) {
					$tmpobject = $conf->cache['modulepartobject'][$modulepart.'_'.$id.'_'.$ref];
					//if (! in_array($tmpobject->element, array('expensereport'))) {
					print $tmpobject->getNomUrl(1, 'document');
					//} else {
					//	print $tmpobject->getNomUrl(1);
					//}
				} else {
					print $langs->trans("ObjectDeleted", ($id ? $id : $ref));
				}

				//$modulesubdir=dol_sanitizeFileName($ref);
				//$modulesubdir = dirname($relativefile);

				//$filedir=$conf->$modulepart->dir_output . '/' . dol_sanitizeFileName($obj->ref);
				//$filedir = $file['path'];
				//$urlsource=$_SERVER['PHP_SELF'].'?id='.$obj->rowid;
				//print $formfile->getDocumentsLink($modulepart, $filename, $filedir);
				print '</td>';

				// File
				// Check if document source has external module part, if it the case use it for module part on document.php
				print '<td>';
				//print "XX".$file['name']; //$file['name'] must be utf8
				print '<a ';
				if (getDolGlobalInt('MAIN_DISABLE_FORCE_SAVEAS') == 2) {
					print 'target="_blank" ';
				}
				print 'href="'.DOL_URL_ROOT.'/document.php?modulepart='.urlencode($modulepart);
				if ($forcedownload) {
					print '&attachment=1';
				}
				print '&file='.urlencode($relativefile).'">';
				print img_mime($file['name'], $file['name'].' ('.dol_print_size($file['size'], 0, 0).')');
				print dol_escape_htmltag(dol_trunc($file['name'], $maxlength, 'middle'));
				print '</a>';

				//print $this->getDocumentsLink($modulepart, $modulesubdir, $filedir, '^'.preg_quote($file['name'],'/').'$');

				print $this->showPreview($file, $modulepart, $file['relativename']);

				print "</td>\n";

				// Size
				$sizetoshow = dol_print_size($file['size'], 1, 1);
				$sizetoshowbytes = dol_print_size($file['size'], 0, 1);
				print '<td class="right nowraponall">';
				if ($sizetoshow == $sizetoshowbytes) {
					print $sizetoshow;
				} else {
					print $form->textwithpicto($sizetoshow, price($file['size'], 0, $langs, 0, 0).' '.$langs->trans("b"), -1);
				}
				print '</td>';

				// Date
				print '<td class="center">'.dol_print_date($file['date'], "dayhour").'</td>';

				// Share link
				print '<td class="right">';
				if (!empty($file['share'])) {
					// Define $urlwithroot
					$urlwithouturlroot = dolGetUrlWithoutUrlRoot();
					$urlwithroot = $urlwithouturlroot.DOL_URL_ROOT; // This is to use external domain name found into config file
					//$urlwithroot=DOL_MAIN_URL_ROOT;					// This is to use same domain name than current

					//print '<span class="opacitymedium">'.$langs->trans("Hash").' : '.$file['share'].'</span>';
					$forcedownload = getDolGlobalInt('MAIN_FORCE_DOWNLOAD_IN_HTML_FORMFILE');
					$paramlink = '';
					if (!empty($file['share'])) {
						$paramlink .= /* ($paramlink ? '&' : ''). */'hashp='.$file['share']; // Hash for public share
					}
					if ($forcedownload) {
						$paramlink .= ($paramlink ? '&' : '').'attachment=1';
					}

					$fulllink = $urlwithroot.'/document.php'.($paramlink ? '?'.$paramlink : '');

					print '<!-- shared link -->';
					print img_picto($langs->trans("FileSharedViaALink"), 'globe').' ';
					print '<input type="text" class="quatrevingtpercent width100 nopadding nopadding small downloadexternallink" id="downloadlink" name="downloadexternallink" value="'.dol_escape_htmltag($fulllink).'" spellcheck="false">';
				}
				//if (!empty($useinecm) && $useinecm != 6)  print '<a data-ajax="false" href="'.DOL_URL_ROOT.'/document.php?modulepart='.$modulepart;
				//if ($forcedownload) print '&attachment=1';
				//print '&file='.urlencode($relativefile).'">';
				//print img_view().'</a> &nbsp; ';
				//if ($permissiontodelete) print '<a href="'.$url.'?id='.$object->id.'&section='.urlencode(GETPOST("section")).'&action=delete&token='.newToken().'&urlfile='.urlencode($file['name']).'">'.img_delete().'</a>';
				//else print '&nbsp;';
				print "</td>";

				print "</tr>\n";
			}
		}

		if (count($filearray) == 0) {
			print '<tr class="oddeven"><td colspan="'.($enablebulkdownload ? '6' : '5').'">';
			if (empty($textifempty)) {
				print '<span class="opacitymedium">'.$langs->trans("NoFileFound").'</span>';
			} else {
				print '<span class="opacitymedium">'.$textifempty.'</span>';
			}
			print '</td></tr>';
		}
		print "</table>";
		print '</div>';

		if (!empty($addfilterfields)) {
			print '</form>';
		}
		return count($filearray);
		// Fin de zone
	}

	/**
	 * Show array with linked files
	 *
	 * @param 	CommonObject	$object			Object
	 * @param 	int<0,1>		$permissiontodelete	Deletion is allowed
	 * @param 	?string			$action			Action
	 * @param 	?string			$selected		???
	 * @param	string			$param			More param to add into URL
	 * @param	string			$htmlname		Html name of component
	 * @param	array<string,mixed>	$moreoptions	Add more options like array('afterlinktitle', ...)
	 * @return 	int							Number of links
	 */
	public function listOfLinks($object, $permissiontodelete = 1, $action = null, $selected = null, $param = '', $htmlname = 'formaddlink', $moreoptions = array())
	{
		global $conf, $langs;
		global $sortfield, $sortorder;


		require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
		$link = new Link($this->db);
		$links = array();
		if ($sortfield == "name") {
			$sortfield = "label";
		} elseif ($sortfield == "date") {
			$sortfield = "datea";
		} else {
			$sortfield = '';
		}
		$res = $link->fetchAll($links, $object->element, $object->id, $sortfield, $sortorder);
		$param .= (isset($object->id) && !preg_match('/&id='.$object->id.'/i', $param) ? '&id='.$object->id : '');

		$permissiontoedit = $permissiontodelete;

		print '<!-- listOfLinks -->'."\n";

		$morehtmlright = '';
		if (!empty($moreoptions['showhideaddbutton']) && $conf->use_javascript_ajax) {
			$morehtmlright .= dolGetButtonTitle($langs->trans('New'), '', 'fa fa-plus-circle', 'javascript:console.log("open addlink form"); if (jQuery(".divlinkfile").is(":hidden")) { jQuery(".divlinkfile").removeClass("hidden"); } else { jQuery(".divlinkfile").addClass("hidden"); } void(0);', '', $permissiontoedit);
		}

		// Show list of associated links
		print load_fiche_titre($langs->trans("LinkedFiles"), $morehtmlright, 'link', 0, '', 'table-list-of-links');

		if (!empty($moreoptions) && $moreoptions['afterlinktitle']) {
			print '<div class="divlinkfile'.((!empty($moreoptions['showhideaddbutton']) && $conf->use_javascript_ajax) ? ' hidden' : '').'">'.$moreoptions['afterlinktitle'].'</div>';
		}

		print '<form action="'.$_SERVER['PHP_SELF'].($param ? '?'.$param : '').'" id="'.$htmlname.'" method="POST">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<div class="div-table-responsive-no-min">';

		print '<table class="liste noborder nobottom centpercent">';
		print '<tr class="liste_titre">';
		print_liste_field_titre(
			$langs->trans("Links"),
			$_SERVER['PHP_SELF'],
			"name",
			"",
			$param,
			'',
			$sortfield,
			$sortorder,
			''
		);
		print_liste_field_titre(
			"",
			"",
			"",
			"",
			"",
			'',
			'',
			'',
			'right '
		);
		print_liste_field_titre(
			$langs->trans("Date"),
			$_SERVER['PHP_SELF'],
			"date",
			"",
			$param,
			'',
			$sortfield,
			$sortorder,
			'center '
		);
		print_liste_field_titre(
			'',
			$_SERVER['PHP_SELF'],
			"",
			"",
			$param,
			'',
			'',
			'',
			'center '
		);
		// Shared or not - Hash of file
		print_liste_field_titre('', '', '');
		print '</tr>';
		$nboflinks = count($links);
		if ($nboflinks > 0) {
			include_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
		}
		foreach ($links as $key => $link) {
			print '<tr class="oddeven">';
			//edit mode
			if ($action == 'update' && (int) $selected === (int) $link->id && $permissiontoedit) {
				print '<td>';
				print '<input type="hidden" name="id" value="'.$object->id.'">';
				print '<input type="hidden" name="linkid" value="'.$link->id.'">';
				print '<input type="hidden" name="action" value="confirm_updateline">';
				print $langs->trans('Link').': <input type="text" name="link" value="'.$link->url.'">';
				print '</td>';
				print '<td>';
				print $langs->trans('Label').': <input type="text" name="label" value="'.dol_escape_htmltag($link->label).'">';
				print '</td>';
				print '<td class="center">'.dol_print_date(dol_now(), "dayhour", "tzuser").'</td>';
				print '<td class="right">';
				print '<label for="idshareenabled'.$key.'">'.$langs->trans("LinkSharedViaALink").'</label> ';
				print '<input class="inline-block" type="checkbox" id="idshareenabled'.$key.'" name="shareenabled"'.($link->share ? ' checked="checked"' : '').' /> ';
				print '</td>';
				print '<td class="right">';
				print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans("Save")).'">';
				print '<input type="submit" class="button button-cancel" name="cancel" value="'.dol_escape_htmltag($langs->trans("Cancel")).'">';
				print '</td>';
			} else {
				print '<td>';
				print img_picto('', 'globe').' ';
				print '<a data-ajax="false" href="'.$link->url.'" target="_blank" rel="noopener noreferrer">';
				print dol_escape_htmltag($link->label);
				print '</a>';
				print '</td>'."\n";
				print '<td class="right"></td>';
				print '<td class="center">'.dol_print_date($link->datea, "dayhour", "tzuser").'</td>';
				print '<td class="center">';
				if ($link->share) {
					global $dolibarr_main_url_root;
					$urlwithouturlroot = dolGetUrlWithoutUrlRoot();
					$urlwithroot = $urlwithouturlroot . DOL_URL_ROOT; // This is to use external domain name found into config file
					$fulllink = $urlwithroot.'/document.php?type=link&hashp=' . $link->share;

					print '<a href="'.$fulllink.'" target="_blank" rel="noopener">'.img_picto($langs->trans("FileSharedViaALink"), 'globe').'</a> ';
					print '<input type="text" class="centpercentminusx minwidth200imp nopadding small downloadexternallink" id="downloadlink'.$link->id.'" name="downloadexternallink" title="'.dol_escape_htmltag($langs->trans("LinkSharedViaALink")).'" value="'.dol_escape_htmltag($fulllink).'" spellcheck="false">';
				}
				print '</td>';
				print '<td class="right">';
				print '<a href="'.$_SERVER['PHP_SELF'].'?action=update&linkid='.$link->id.$param.'&token='.newToken().'" class="editfilelink editfielda reposition" >'.img_edit().'</a>'; // id= is included into $param
				if ($permissiontodelete) {
					print ' &nbsp; <a class="deletefilelink reposition" href="'.$_SERVER['PHP_SELF'].'?action=deletelink&token='.newToken().'&linkid='.((int) $link->id).$param.'">'.img_delete().'</a>'; // id= is included into $param
				} else {
					print '&nbsp;';
				}
				print '</td>';
			}
			print "</tr>\n";
		}
		if ($nboflinks == 0) {
			print '<tr class="oddeven"><td colspan="5">';
			print '<span class="opacitymedium">'.$langs->trans("NoLinkFound").'</span>';
			print '</td></tr>';
		}
		print "</table>";

		print '</form>';
		print '</div>';
		return $nboflinks;
	}


	/**
	 * Show detail icon with link for preview
	 *
	 * @param   array{name:string,path?:string,level1name?:string,relativename?:string,fullname:string,date?:string,size?:int,perm?:int,type?:string}     $file           Array with data of file. Example: array('name'=>...)
	 * @param   string		$modulepart     propal, facture, facture_fourn, ...
	 * @param   string		$relativepath   Relative path of docs
	 * @param   int<min,1>	$ruleforpicto   Rule for picto: 0=Use the generic preview picto, 1=Use the picto of mime type of file). Use a negative value to show a generic picto even if preview not available.
	 * @param	string	  $param		  More param on http links
	 * @return  string    $out            Output string with HTML
	 */
	public function showPreview($file, $modulepart, $relativepath, $ruleforpicto = 0, $param = '')
	{
		global $langs, $conf;

		$out = '';
		if (($conf->browser->layout != 'phone' || getDolGlobalString('MAIN_SHOW_PREVIEW_PICTO_EVEN_ON_PHONE')) && !empty($conf->use_javascript_ajax)) {
			$urladvancedpreview = getAdvancedPreviewUrl($modulepart, $relativepath, 1, $param); // Return if a file is qualified for preview.
			if (count($urladvancedpreview)) {
				$out .= '<a class="pictopreview '.$urladvancedpreview['css'].'" href="'.$urladvancedpreview['url'].'"'.(empty($urladvancedpreview['mime']) ? '' : ' mime="'.$urladvancedpreview['mime'].'"').' '.(empty($urladvancedpreview['target']) ? '' : ' target="'.$urladvancedpreview['target'].'"').'>';
				//$out.= '<a class="pictopreview">';
				if (empty($ruleforpicto)) {
					$out .= img_picto('', 'search-plus', 'class="pictofixedwidth"');
				} else {
					$out .= img_mime($relativepath, $langs->trans('Preview').' '.$file['name'], 'pictofixedwidth');
				}
				$out .= '</a>';
			} else {
				if ($ruleforpicto < 0) {
					$out .= img_picto('', 'generic', '', 0, 0, 0, '', 'paddingright pictofixedwidth');
				}
			}
		}
		return $out;
	}
}
