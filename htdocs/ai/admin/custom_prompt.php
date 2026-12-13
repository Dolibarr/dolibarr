<?php
/* Copyright (C) 2004-2017	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2022		Alice Adminson				<aadminson@example.com>
 * Copyright (C) 2024-2026  Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2026		Jose Martinez				<jose.martinez@pichinov.com>
 * Copyright (C) 2024		Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2026		Nick Fragoulis
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/ai/admin/custom_prompt.php
 * \ingroup ai
 * \brief   Ai other custom page.
 */

// Load Dolibarr environment
require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT."/core/lib/files.lib.php";
require_once DOL_DOCUMENT_ROOT."/ai/lib/ai.lib.php";
require_once DOL_DOCUMENT_ROOT."/ai/class/ai.class.php";
require_once DOL_DOCUMENT_ROOT."/core/class/html.formai.class.php";

$langs->loadLangs(array("admin", "website", "other"));

$arrayofaifeatures = getListOfAIFeatures();
$arrayofai = getListOfAIServices();

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$cancel = GETPOST('cancel', 'alpha');
$modulepart = GETPOST('modulepart', 'aZ09');	// Used by actions_setmoduleoptions.inc.php

$functioncode = GETPOST('functioncode', 'alpha');
$pre_prompt = GETPOST('prePrompt');
$post_prompt = GETPOST('postPrompt');
$blacklists = GETPOST('blacklists');
$test = GETPOST('test');
$key = (string) GETPOST('key', 'alpha');

if (empty($action)) {
	$action = 'edit';
}

$error = 0;
$setupnotempty = 0;

// Access control
if (!$user->admin) {
	accessforbidden();
}
if (!isModEnabled('ai')) {
	accessforbidden('Module AI not activated.');
}

// Set this to 1 to use the factory to manage constants. Warning, the generated module will be compatible with version v15+ only
$useFormSetup = 1;

if (!class_exists('FormSetup')) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
}

$form = new Form($db);
$formSetup = new FormSetup($db);
$aiservice = getDolGlobalString('AI_API_SERVICE', 'chatgpt');

// Model used for the OCR (AI_API_<SERVICE>_MODEL_DOCPARSING) and its hardcoded fallback default.
// The "Test OCR" button is grayed when the field is empty and no default model exists for the service.
$ocrmodelfieldname = 'AI_API_'.strtoupper($aiservice).'_MODEL_DOCPARSING';
$ocrmodeldefault = (!empty($arrayofai[$aiservice]['docparsing']['default']) && $arrayofai[$aiservice]['docparsing']['default'] != 'na') ? $arrayofai[$aiservice]['docparsing']['default'] : '';
$modelforocr = getDolGlobalString($ocrmodelfieldname, $ocrmodeldefault);

// Setup conf for AI model
$formSetup->formHiddenInputs['action'] = "updatefeaturemodel";
foreach ($arrayofaifeatures as $featurekey => $feature) {
	$newfeaturekey = $featurekey;
	if (preg_match('/^text/', $featurekey)) {
		$newfeaturekey = 'textgeneration';
	}
	$item = $formSetup->newItem('AI_API_'.strtoupper($aiservice).'_MODEL_'.$feature["function"]);	// Name of constant must end with _KEY so it is encrypted when saved into database.
	// No default value for models when the service is 'custom': the hardcoded default has no meaning for an unknown provider.
	if ($aiservice == 'custom') {
		$item->nameText = $langs->trans("AI_API_MODEL_".$feature["function"]);
	} elseif (!empty($arrayofai[$aiservice][$newfeaturekey]['default']) && $arrayofai[$aiservice][$newfeaturekey]['default'] != 'na') {
		$item->nameText = '<span class="valignmiddle">'.$langs->trans("AI_API_MODEL_".$feature["function"]).' </span><span class="opacitymedium valignmiddle">('.$langs->trans("Default").' = '.$arrayofai[$aiservice][$newfeaturekey]['default'].')</span>';
		if (!empty($arrayofai[$aiservice][$newfeaturekey]['examples'])) {
			$htmltooltip = $langs->trans("Example").': '.$arrayofai[$aiservice][$newfeaturekey]['examples'];
			$item->nameText .= $form->textwithpicto('', $htmltooltip);
		}
	} else {
		$item->nameText = $langs->trans("AI_API_MODEL_".$feature["function"]).' <span class="opacitymedium">('.$langs->trans("None").')</span>';
	}
	// When the raw file is sent to the AI service, the docparsing model is also used by the "Import direct" screen to convert files into text
	if ($feature["function"] == 'DOCPARSING' && getDolGlobalString('AI_USED_FOR_FILE_TO_TEXT_CONVERTION')) {
		$item->nameText .= ' '.$form->textwithpicto('', $langs->trans("AIUsedForFileToTextConvertionModelHelp"), 1, 'info');
	}
	$item->cssClass = 'minwidth500 input';
}

$setupnotempty += count($formSetup->items);

$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);


/*
 * Actions
 */

// get all configs in const AI

$currentConfigurationsJson = getDolGlobalString('AI_CONFIGURATIONS_PROMPT');
$currentConfigurations = json_decode($currentConfigurationsJson, true);

if ($action == 'updatefeaturemodel' && !empty($user->admin)) {
	$formSetup->saveConfFromPost();
	$action = 'edit';
}

if ($action == 'update' && $cancel) {
	$action = 'edit';
}

if ($action == 'update' && !$cancel && !$test) {
	$error = 0;
	if (empty($functioncode)) {
		$error++;
		setEventMessages($langs->trans('ErrorInputRequired'), null, 'errors');
	}
	if (!is_array($currentConfigurations)) {
		$currentConfigurations = [];
	}

	$blacklistArray = array_filter(array_map('trim', explode(',', $blacklists)));

	if (empty($functioncode) || (empty($pre_prompt) && empty($post_prompt) && empty($blacklists))) {
		if (isset($currentConfigurations[$functioncode])) {
			unset($currentConfigurations[$functioncode]);
		}
	} else {
		$currentConfigurations[$functioncode] = [
			'prePrompt' => $pre_prompt,
			'postPrompt' => $post_prompt,
			'blacklists' => $blacklistArray,
		];
	}

	$newConfigurationsJson = json_encode($currentConfigurations, JSON_UNESCAPED_UNICODE);
	$result = dolibarr_set_const($db, 'AI_CONFIGURATIONS_PROMPT', $newConfigurationsJson, 'chaine', 0, '', $conf->entity);
	if (!$error) {
		if ($result) {
			header("Location: ".$_SERVER['PHP_SELF']);
			setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
			exit;
		} else {
			setEventMessages($langs->trans("ErrorUpdating"), null, 'errors');
		}
	}

	$action = 'edit';
}

// Update entry
if ($action == 'updatePrompts' && !$test) {
	$blacklistArray = array_filter(array_map('trim', explode(',', $blacklists)));

	$currentConfigurations[$key] = [
		'prePrompt' => $pre_prompt,
		'postPrompt' => $post_prompt,
		'blacklists' => $blacklistArray,
	];

	$newConfigurationsJson = json_encode($currentConfigurations, JSON_UNESCAPED_UNICODE);
	$result = dolibarr_set_const($db, 'AI_CONFIGURATIONS_PROMPT', $newConfigurationsJson, 'chaine', 0, '', $conf->entity);
	if (!$error) {
		$action = 'edit';
		if ($result) {
			setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
		} else {
			setEventMessages($langs->trans("ErrorUpdating"), null, 'errors');
		}
	}
}

// Test entry
if ($action == 'updatePrompts' && $test) {
	$action = 'edit';
}

// Delete entry
if ($action == 'confirm_deleteproperty' && GETPOST('confirm') == 'yes') {
	if (isset($currentConfigurations[$key])) {
		unset($currentConfigurations[$key]);

		$newConfigurationsJson = json_encode($currentConfigurations, JSON_UNESCAPED_UNICODE);
		$res = dolibarr_set_const($db, 'AI_CONFIGURATIONS_PROMPT', $newConfigurationsJson, 'chaine', 0, '', $conf->entity);
		if ($res) {
			header("Location: ".$_SERVER['PHP_SELF']);
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
			exit;
		} else {
			setEventMessages($langs->trans("NoRecordDeleted"), null, 'errors');
		}
	}
}


// Test the OCR function (the test form is shown by clicking on the "Test OCR" button placed after the input field
// of the model for the OCR, and this button is grayed when the field is empty and no default model exists)
$ocrtestresult = '';
$ocrtestfilename = '';
$ocrtestservice = '';
$ocrtestmodel = '';
$ocrtestduration = 0;
$ocrtstformvisible = 0;
if ($action == 'testocr') {
	// The test was just submitted, so we keep the form visible to show the result
	$ocrtstformvisible = 1;
	$upload_dir = $conf->ai->dir_temp;
	dol_mkdir($upload_dir);

	if (empty($_FILES['ocrtstfile']['name']) || !empty($_FILES['ocrtstfile']['error'])) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("File")), null, 'errors');
	} else {
		$ocrtestfilename = (string) $_FILES['ocrtstfile']['name'];
		$filetotest = $upload_dir.'/ocrtst-uid'.$user->id.'-'.dol_sanitizeFileName($ocrtestfilename);
		$resupload = dol_move_uploaded_file($_FILES['ocrtstfile']['tmp_name'], $filetotest, 1, 0, (int) $_FILES['ocrtstfile']['error'], 0, 'ocrtstfile', $upload_dir);
		if ($resupload > 0) {
			$ai = new Ai($db);
			$ocrtestservice = $ai->getApiService();
			$rawfile = $ai->getPayloadToConvertRawFileIntoText($filetotest);
			if (!empty($rawfile['error'])) {
				setEventMessages($rawfile['message'], null, 'errors');
			} else {
				// The model is into the payload built by getPayloadToConvertRawFileIntoText()
				$ocrtestmodel = (isset($rawfile['payload']['model']) && is_scalar($rawfile['payload']['model'])) ? (string) $rawfile['payload']['model'] : '';
				$microtimestart = microtime(true);
				$result = $ai->generateContent($rawfile['payload'], 'auto', $rawfile['function'], '');
				$ocrtestduration = microtime(true) - $microtimestart;
				if (is_array($result)) {	// If array, there is an error
					setEventMessages(getAIErrorMessage($result), null, 'errors');
				} else {
					$ocrtestresult = (string) $result;
				}
			}
			dol_delete_file($filetotest);
		} else {
			setEventMessages($langs->trans("ErrorFailedToSaveFile"), null, 'errors');
		}
	}
	$action = 'edit';
}


/*
 * View
 */

$formai = new FormAI($db);

$help_url = '';
$title = "AiSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-ai page-admin_custom_prompt');

$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = aiAdminPrepareHead();
print dol_get_fiche_head($head, 'custom', $langs->trans($title), -1, "ai");

$newcardbutton = dolGetButtonTitle($langs->trans('NewCustomPrompt'), '', 'fa fa-plus-circle', $_SERVER["PHP_SELF"].'?action=create', '', 1, array('morecss' => 'reposition'));
/*
$newbutton = '<a href="'.$_SERVER["PHP_SELF"].'?action=create" title="'.$langs->trans("NewCustomPrompt").'">';
$newbutton .= img_picto('', 'add');
$newbutton .= '</a>';
*/

print '<br>';

// Custom models
if ($action == 'edit' || $action == 'create' || $action == 'deleteproperty') {
	print load_fiche_titre($langs->trans("AIModelForFeature", $arrayofai[$aiservice]['label']), '', 'fa-brain');

	print $formSetup->generateOutput(true);
}

// Test form of the OCR function, hidden by default and shown by clicking on the "Test OCR" button placed after
// the input field of the model for the OCR. The button is grayed and not clickable when the field is empty
// and no default model exists for the service.
if ($action == 'edit' || $action == 'create' || $action == 'deleteproperty') {
	print '<div id="ocrtstformdiv"'.(empty($ocrtstformvisible) ? ' style="display: none"' : '').'>';
	print '<br><br>';
	print load_fiche_titre($langs->trans("AITestOCRFunction"), '', '');

	print '<form action="'.$_SERVER["PHP_SELF"].'" method="POST" enctype="multipart/form-data">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="testocr">';
	print '<input type="hidden" name="page_y" value="">';
	print '<table class="noborder centpercent">';
	print '<thead>';
	print '<tr class="liste_titre">';
	print '<td class="titlefield" colspan="2">'.$langs->trans("AI_API_MODEL_DOCPARSING").' : '.dolPrintLabel($modelforocr !== '' ? $modelforocr : $langs->trans("None")).'</td>';
	print '</tr>';
	print '</thead>';
	print '<tbody>';
	print '<tr class="oddeven">';
	print '<td class="col-setup-title">'.$langs->trans("File").'</td>';
	print '<td><input type="file" class="flat minwidth500 maxwidthinputfileonsmartphone" name="ocrtstfile" accept="application/pdf,image/png,image/jpeg,image/gif,image/bmp,image/tiff,image/webp"></td>';
	print '</tr>';
	print '</tbody>';
	print '</table>';
	print '<center><input type="submit" class="button small reposition" name="testocr" value="'.dol_escape_htmltag($langs->trans("Test")).'"></center>';
	print '</form>';

	if ($ocrtestresult !== '') {
		print '<br><br>';
		// Reminder of the context of the test: file name, service, model used and duration of the AI call
		$ocrtestservicelabel = (isset($arrayofai[$ocrtestservice]['label']) && is_string($arrayofai[$ocrtestservice]['label'])) ? $arrayofai[$ocrtestservice]['label'] : $ocrtestservice;
		print '<div class="opacitymedium">';
		print $langs->trans("File").' : '.dolPrintLabel($ocrtestfilename).' &nbsp;-&nbsp; '.dolPrintLabel($ocrtestservicelabel);
		print ' &nbsp;-&nbsp; '.$langs->trans("AI_API_MODEL_DOCPARSING").' : '.dolPrintLabel($ocrtestmodel);
		print ' &nbsp;-&nbsp; '.$langs->trans("Duration").' : '.sprintf('%.1f', $ocrtestduration).' s';
		print '</div>';
		print '<div class="ocrtstresult"><div style="white-space: pre-wrap; line-height: 1em;" class="neutral">'.dolPrintText($ocrtestresult).'</div></div>';
	}
	print '</div>';

	// Button "Test OCR" placed at the end of the input field of the model for the OCR, to show or hide the test form.
	// The button is grayed and not clickable when the field is empty and no default model exists for the service.
	print '<script nonce="'.getNonce().'">
var ocrmodeldefaultisset = '.($ocrmodeldefault !== '' ? 'true' : 'false').';
document.querySelectorAll("input[name=\''.dol_escape_js($ocrmodelfieldname).'\']").forEach(function (i) {
	var b = document.createElement("a");
	b.href = "#";
	b.textContent = \''.dol_escape_js($langs->trans("TestOCR")).'\';
	var refreshbuttonstate = function () {
		b.disabled = (!i.value && !ocrmodeldefaultisset);
		b.className = "button smallpaddingimp".concat(b.disabled ? " disabled" : "");
	};
	b.onclick = function () {
		if (b.disabled) { return false; }
		var d = document.getElementById("ocrtstformdiv");
		if (d) { d.style.display = (d.style.display === "none" ? "" : "none"); }
		return false;
	};
	i.insertAdjacentElement("afterend", b);
	i.addEventListener("input", refreshbuttonstate);
	refreshbuttonstate();
});
</script>'."\n";
}

print '<br>';
print '<br>';
print '<br>';

print load_fiche_titre($langs->trans("AIPromptForFeatures", $arrayofai[$aiservice]['label']), $newcardbutton, 'fa-comment-dots');

if ($action == 'deleteproperty') {
	$formconfirm = $form->formconfirm(
		$_SERVER["PHP_SELF"].'?key='.urlencode(GETPOST('key', 'alpha')),
		$langs->trans('Delete'),
		$langs->trans('ConfirmDeleteSetup', GETPOST('key', 'alpha')),
		'confirm_deleteproperty',
		'',
		0,
		1
	);
	print $formconfirm;
}

if ($action == 'create') {
	$out = '<div class="addcustomprompt">';

	$out .= '<form action="'.$_SERVER["PHP_SELF"].'" method="POST">';
	$out .= '<input type="hidden" name="token" value="'.newToken().'">';
	$out .= '<input type="hidden" name="action" value="update">';


	$out .= '<table class="noborder centpercent">';
	$out .= '<thead>';
	$out .= '<tr class="liste_titre">';
	$out .= '<td>'.$langs->trans('NewCustomPrompt').'</td>';
	$out .= '<td></td>';
	$out .= '</tr>';
	$out .= '</thead>';

	$out .= '<tbody>';
	$out .= '<tr class="oddeven">';
	$out .= '<td class="col-setup-title titlefield">';
	$out .= '<span id="module" class="spanforparamtooltip">'.$langs->trans("Feature").'</span>';
	$out .= '</td>';
	$out .= '<td>';
	// Combo list of AI features
	$out .= '<select name="functioncode" id="functioncode" class="flat minwidth500">';
	$out .= '<option>&nbsp;</option>';
	foreach ($arrayofaifeatures as $featurekey => $feature) {
		$labelhtml = $langs->trans($arrayofaifeatures[$featurekey]['label']).($arrayofaifeatures[$featurekey]['status'] == 'notused' ? ' <span class="opacitymedium">('.$langs->trans("NotYetAvailable").')</span>' : "");
		$labeltext = $langs->trans($arrayofaifeatures[$featurekey]['label']);
		$out .= '<option value="'.dolPrintHTMLForAttribute($featurekey).'" data-html="'.dolPrintHTMLForAttribute($labelhtml).'">'.dolPrintHTML($labeltext).'</option>';
	}
	$out .= '</select>';
	$out .= ajax_combobox("functioncode");
	$out .= '<script type="text/javascript">
    	jQuery(document).ready(function() {
			jQuery("#functioncode").on("change", function() {
				console.log("We change value of ai function");
 				var changedValue = $(this).val();
				console.log(changedValue);
				var arrayplaceholder = {';
	foreach ($arrayofaifeatures as $featurekey => $feature) {
		$out .= dol_sanitizeKeyCode($featurekey).': \''.dol_escape_js(empty($feature['placeholder']) ? '' : $feature['placeholder']).'\',';
	}
	$out .= '}
				jQuery("#prePromptInput'.dol_sanitizeKeyCode($key).'").val(arrayplaceholder[changedValue]);
			});
		});
		</script>
	';

	$out .= '</td>';
	$out .= '</tr>';

	$out .= '<tr class="oddeven">';
	$out .= '<td class="col-setup-title">';
	$out .= '<span id="prePrompt" class="spanforparamtooltip">';
	$out .= $form->textwithpicto($langs->trans("Pre-Prompt"), $langs->trans("Pre-PromptHelp"));
	$out .= '</span>';
	$out .= '</td>';
	$out .= '<td>';
	$out .= '<textarea class="flat minwidth500 quatrevingtpercent" id="prePromptInput'.$key.'" name="prePrompt" rows="2"></textarea>';
	$out .= '</td>';
	$out .= '</tr>';
	$out .= '<tr class="oddeven">';
	$out .= '<td class="col-setup-title">';
	$out .= '<span id="postPrompt" class="spanforparamtooltip">';
	$out .= $form->textwithpicto($langs->trans("Post-Prompt"), $langs->trans("Post-PromptHelp"));
	$out .= '</span>';
	$out .= '</td>';
	$out .= '<td>';
	$out .= '<textarea class="flat minwidth500 quatrevingtpercent" id="postPromptInput" name="postPrompt" rows="2"></textarea>';
	$out .= '</td>';
	$out .= '</tr>';
	$out .= '<tr class="oddeven">';
	$out .= '<td class="col-setup-title">';
	$out .= '<span id="blacklists" class="spanforparamtooltip">';
	$out .= $form->textwithpicto($langs->trans("BlackListWords"), $langs->trans("BlackListWordsAIHelp").'.<br>'.$langs->trans("BlackListWordsHelp"));
	$out .= '</span>';
	$out .= '</td>';
	$out .= '<td>';
	$out .= '<input type="text" class="flat minwidth500 quatrevingtpercent" id="blacklistsInput" name="blacklists">';
	$out .= '</td>';
	$out .= '</tr>';
	$out .= '</tbody>';
	$out .= '</table>';

	$out .= $form->buttonsSaveCancel("Add", "");
	$out .= '</form>';

	$out .= "<br>";
	$out .= "<br>";

	$out .= '</div>';

	print $out;
}

if ($action == 'edit' || $action == 'create' || $action == 'deleteproperty') {
	$out = '';

	if (empty($currentConfigurations)) {
		if ($action != 'create') {
			print '<!-- no custom prompt-->'."\n";
			print '<table class="noborder centpercent">';
			print '<tr class="liste_titre">';
			print '<td>'.$langs->trans("CustomPromptTitle").'</td>';
			print '</tr>';
			print '<tr class="oddeven">';
			print '<td><span class="opacitymedium">'.$langs->trans("None").'</span></td>';
			print '</tr>';
			print '</table>';
			print '<br>';
		}
		print '<br>';
	} else {
		foreach ($currentConfigurations as $confkey => $config) {
			if (!empty($confkey) && !preg_match('/^[a-z]+$/i', $confkey)) {	// Ignore empty saved setup
				continue;
			}

			$out .= '<form action="'.$_SERVER["PHP_SELF"].'" method="POST">';
			$out .= '<input type="hidden" name="token" value="'.newToken().'">';
			$out .= '<input type="hidden" name="key" value="'.$confkey.'" />';
			$out .= '<input type="hidden" name="action" value="updatePrompts">';
			$out .= '<input type="hidden" name="page_y" value="">';

			$out .= '<table class="noborder centpercent">';
			$out .= '<thead>';
			$out .= '<tr class="liste_titre">';
			$out .= '<td class="titlefield">'.$arrayofaifeatures[$confkey]['picto'].' '.$langs->trans($arrayofaifeatures[$confkey]['label']);
			$out .= '<a class="deletefielda reposition marginleftonly right" href="'.$_SERVER["PHP_SELF"].'?action=deleteproperty&token='.newToken().'&key='.urlencode($confkey).'">'.img_delete().'</a>';
			$out .= '</td>';
			$out .= '<td></td>';
			$out .= '</tr>';
			$out .= '</thead>';
			$out .= '<tbody>';

			$out .= '<tr class="oddeven">';
			$out .= '<td class="col-setup-title">';
			$out .= '<span id="prePrompt" class="spanforparamtooltip">'.$langs->trans("Pre-Prompt").'</span>';
			$out .= '</td>';
			$out .= '<td>';
			$out .= '<textarea class="flat minwidth500 quatrevingtpercent" id="prePromptInput_'.$confkey.'" name="prePrompt" rows="2">'.$config['prePrompt'].'</textarea>';
			$out .= '</td>';
			$out .= '</tr>';

			$out .= '<tr class="oddeven">';
			$out .= '<td class="col-setup-title">';
			$out .= '<span id="postPrompt" class="spanforparamtooltip">'.$langs->trans("Post-Prompt").'</span>';
			$out .= '</td>';
			$out .= '<td>';
			$out .= '<textarea class="flat minwidth500 quatrevingtpercent" id="postPromptInput_'.$confkey.'" name="postPrompt" rows="2">'.$config['postPrompt'].'</textarea>';
			$out .= '</td>';
			$out .= '</tr>';

			$out .= '<tr id="fichetwothirdright-'.$confkey.'" class="oddeven">';
			$out .= '<td>'.$form->textwithpicto($langs->trans("BlackListWords"), $langs->trans("BlackListWordsHelp")).'</td>';
			$out .= '<td>';
			$out .= '<input type="text" class="flat minwidth500 quatrevingtpercent" id="blacklist_'.$confkey.'" name="blacklists" value="'.(isset($config['blacklists']) ? implode(', ', (array) $config['blacklists']) : '').'">';
			$out .= '</td>';
			$out .= '</tr>';

			$out .= '<tr>';
			$out .= '<td>'.$langs->trans("Test").'</td>';
			$out .= '<td>';

			include_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
			$formmail = new FormMail($db);
			$formmail->withaiprompt = 'html';		// set format

			$showlinktoai = $confkey;		// 'textgenerationemail', 'textgenerationwebpage', 'imagegeneration', ...
			$showlinktoailabel = $langs->trans("ToTest");
			$htmlname = $confkey;
			$onlyenhancements = $confkey;
			$showlinktolayout = 0;

			// Fill $out
			include DOL_DOCUMENT_ROOT.'/core/tpl/formlayoutai.tpl.php';

			$out .= '<div id="'.$htmlname.'"></div>';

			$out .= '</td>';
			$out .= '</tr>';

			$out .= '</tbody>';
			$out .= '</table>';

			$out .= '<center><input type="submit" class="button small submitBtn reposition" name="modify" data-index="'.$confkey.'" value="'.dol_escape_htmltag($langs->trans("Save")).'"/></center>';

			$out .= '</form>';

			$out .= '<br><br>';
		}
	}

	print $out;

	print '<br>';
}

// Availability alert: when the adapter recorded a runtime "model not found /
// retired" provider error, warn on screen on the page where the models are
// actually fixed, suggesting the closest model currently offered. Warn only —
// nothing is changed automatically.
$runfail = json_decode(getDolGlobalString('AI_MODEL_RUNTIME_FAILURE'), true);
// Only warn about the provider and model in use now: a record left by another
// provider describes a setup the administrator has already moved away from.
$runfailservice = is_array($runfail) ? (string) ($runfail['service'] ?? '') : '';
if ($runfailservice !== '' && $runfailservice !== getDolGlobalString('AI_API_SERVICE')) {
	$runfail = null;
}
if (is_array($runfail) && !empty($runfail['model'])) {
	$msg = $langs->trans(
		"AIModelRuntimeFailureBanner",
		dol_escape_htmltag((string) $runfail['model']),
		dol_print_date((int) ($runfail['ts'] ?? 0), 'dayhour'),
		dol_escape_htmltag((string) ($runfail['message'] ?? ''))
	);
	$modellist = getAiProviderModelList($db);
	if (!empty($modellist['models'])) {
		$suggest = aiSuggestClosestModel((string) $runfail['model'], $modellist['models']);
		if ($suggest !== '') {
			$msg .= ' '.dol_escape_htmltag($langs->trans("AIModelClosestAvailable", $suggest));
		}
	}
	print info_admin($msg, 0, 0, 'warning');
}


if (empty($setupnotempty)) {
	print '<br>'.$langs->trans("NothingToSetup");
}


// Datalist of the provider's available model ids (fed by ajax/list_models.php,
// cached 1h server-side): every *_MODEL_* text input gets autocompletion, which
// avoids typos in the seven free-text model fields. The fields stay plain free
// text (a datalist only suggests, never constrains — required for local AI
// providers with no model-listing API, where this whole block is a no-op).
// Active check: a saved model absent from the provider's current list gets a
// warning picto — warn only, never block, since a listing can be incomplete
// (aliases, fine-tunes) while the value still works.
print '<datalist id="ai-model-ids"></datalist>'."\n";
print '<script nonce="'.getNonce().'">
fetch("'.dol_buildpath('/ai/ajax/list_models.php', 1).'").then(function (r) { return r.json(); }).then(function (j) {
	if (!j || !j.models || !j.models.length) return;
	var dl = document.getElementById("ai-model-ids");
	j.models.forEach(function (id) { var o = document.createElement("option"); o.value = id; dl.appendChild(o); });
	document.querySelectorAll("input[name*=\'_MODEL_\']").forEach(function (i) {
		i.setAttribute("list", "ai-model-ids");
		if (i.value && j.models.indexOf(i.value) < 0) {
			// Closest-match suggestion: longest shared prefix with an offered id
			var v = i.value.toLowerCase(), best = "", bestlen = 0;
			j.models.forEach(function (m) {
				var b = m.toLowerCase(), n = 0;
				while (n < v.length && n < b.length && v.charAt(n) === b.charAt(n)) n++;
				if (n > bestlen) { bestlen = n; best = m; }
			});
			var w = document.createElement("span");
			w.className = "fas fa-exclamation-triangle pictowarning paddingleft";
			w.title = \''.dol_escape_js($langs->trans("AIModelNotInProviderList")).'\';
			if (best && bestlen >= 4) {
				w.title += \' \' + \''.dol_escape_js($langs->trans("AIModelClosestAvailable", '{m}')).'\'.replace("{m}", best);
			}
			i.insertAdjacentElement("afterend", w);
		}
	});
}).catch(function () {});
</script>'."\n";

// Page end
print dol_get_fiche_end();

llxFooter();
$db->close();
