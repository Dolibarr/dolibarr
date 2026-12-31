<?php
/* Copyright (C) 2004-2017	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2022		Alice Adminson				<aadminson@example.com>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024       Frédéric France             <frederic.france@free.fr>
 * Coryright (C) 2024		Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2026		Nick Fragoulis
 * Copyright (C) 2026	Jose Martinez			<jose.martinez@pichinov.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY, without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file htdocs/ai/admin/assistant.php
 * \ingroup ai
 * \brief MCP Server & Assistant Configuration Page
 */

require '../../main.inc.php';
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 * @var Form $form
 */
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/class/html.form.class.php";
require_once DOL_DOCUMENT_ROOT . "/core/class/doleditor.class.php";
require_once DOL_DOCUMENT_ROOT . "/ai/lib/ai.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/functions2.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/security.lib.php";


$langs->loadLangs(array("admin", "website", "other"));

// Access control
if (!$user->admin) {
	accessforbidden();
}
if (!isModEnabled('ai')) {
	accessforbidden('Module AI not activated.');
}

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');


/**
 * ACTIONS
 */

// Main Settings
if ($action == 'update') {
	$error = 0;

	if (GETPOSTISSET('AI_ASK_FOR_CONFIRMATION')) {
		$res = dolibarr_set_const($db, "AI_ASK_FOR_CONFIRMATION", GETPOSTINT("AI_ASK_FOR_CONFIRMATION"), 'int', 0, '', $conf->entity);
		if ($res <= 0) $error++;
	}

	if (GETPOSTISSET('AI_CHAT_CONTEXT_AUTO_MESSAGES')) {
		$res = dolibarr_set_const($db, "AI_CHAT_CONTEXT_AUTO_MESSAGES", min(aiChatContextMaxMessages(), max(0, GETPOSTINT("AI_CHAT_CONTEXT_AUTO_MESSAGES"))), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_CHAT_CONTEXT_MAX_SIZE')) {
		$res = dolibarr_set_const($db, "AI_CHAT_CONTEXT_MAX_SIZE", max(0, GETPOSTINT("AI_CHAT_CONTEXT_MAX_SIZE")), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_LOG_RETENTION')) {
		$res = dolibarr_set_const($db, "AI_LOG_RETENTION", GETPOST("AI_LOG_RETENTION"), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_DEFAULT_INPUT_MODE')) {
		$res = dolibarr_set_const($db, "AI_DEFAULT_INPUT_MODE", GETPOST("AI_DEFAULT_INPUT_MODE"), 'chaine', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_PRIVACY_REDACTION')) {
		$res = dolibarr_set_const($db, "AI_PRIVACY_REDACTION", min(2, max(0, GETPOSTINT("AI_PRIVACY_REDACTION"))), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_ATTACHMENT_CONVERT_TO_TEXT')) {
		$res = dolibarr_set_const($db, "AI_ATTACHMENT_CONVERT_TO_TEXT", min(2, max(0, GETPOSTINT("AI_ATTACHMENT_CONVERT_TO_TEXT"))), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_ATTACHMENT_MAX_FILES')) {
		$res = dolibarr_set_const($db, "AI_ATTACHMENT_MAX_FILES", max(1, GETPOSTINT("AI_ATTACHMENT_MAX_FILES")), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_ATTACHMENT_MAX_MB')) {
		$res = dolibarr_set_const($db, "AI_ATTACHMENT_MAX_MB", max(1, GETPOSTINT("AI_ATTACHMENT_MAX_MB")), 'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if (GETPOSTISSET('AI_INTENT_PROMPT')) {
		$intentPrompt = GETPOST("AI_INTENT_PROMPT", "nohtml");
		// The default prompt is saved as empty, so a later change of the default prompt in code still applies.
		// Compared with spaces and line feeds normalized: browser sends \r\n and the nohtml filter merges double spaces.
		$defaultIntentPrompt = dol_string_nohtmltag(getAiAssistantDefaultPrompt(), 0);
		if (preg_replace('/\s+/', ' ', trim($intentPrompt)) === preg_replace('/\s+/', ' ', trim($defaultIntentPrompt))) {
			$intentPrompt = '';
		}
		$res = dolibarr_set_const($db, "AI_INTENT_PROMPT", $intentPrompt, 'chaine', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if ($error) {
		setEventMessages($langs->trans("ErrorSavingSettings"), null, 'errors');
	} else {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	}

	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=home");
	exit;
}

// Test connection
if ($action == 'test_provider') {
	$service = GETPOST('service_key', 'aZ09');
	if ($service) {
		$credential = getDolGlobalString('AI_API_' . strtoupper($service) . '_KEY');
		$url = getDolGlobalString('AI_API_' . strtoupper($service) . '_URL');

		// Decrypt if needed
		if (preg_match('/^crypted:/', $credential)) {
			$credential = dol_decode(substr($credential, 8));
		} elseif (preg_match('/^dolcrypt:/', $credential)) {
			$credential = dolDecrypt($credential, '');
		}

		// Only proceed if the key is valid (decrypted or not encrypted)
		if ($credential !== null) {
			$res = testAIConnection($service, $credential, $url);

			if ($res['success']) {
				setEventMessages($langs->trans("ConnectionSuccessful") . $res['message'], null, 'mesgs');
			} else {
				setEventMessages($langs->trans("ConnectionFailed") . $res['message'], null, 'errors');
			}
		}
	}
}

// External Access Settings
if ($action == 'update_external') {
	$error = 0;

	$user_id = GETPOSTINT("AI_MCP_USER_ID");
	if (GETPOSTISSET('AI_MCP_USER_ID')) {
		$res = dolibarr_set_const($db, "AI_MCP_USER_ID", $user_id,  'int', 0, '', $conf->entity);
		if ($res <= 0) {
			$error++;
		}
	}

	if ($error) {
		setEventMessages($langs->trans("ErrorSavingSettings"), null, 'errors');
	} else {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	}

	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=home");
	exit;
}

// Generate New API Key
if ($action == 'generate_key') {
	$newKey = dolGetRandomBytes(64);

	if (empty($newKey)) {
		setEventMessages($langs->trans("KeyGenerationFailed"), null, 'errors');
	} else {
		if (dolibarr_set_const($db, 'AI_MCP_API_KEY', $newKey, 'chaine', 0, '', $conf->entity) > 0) {
			setEventMessages($langs->trans("KeyGenerationSuccessfull"), null, 'mesgs');
		} else {
			setEventMessages($langs->trans("KeySaveFailed"), null, 'errors');
		}
	}
}


/*
 * VIEW
 */

$help_url = '';
$title = "AiSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-ai page-admin');

$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');


$head = aiAdminPrepareHead();
print dol_get_fiche_head($head, 'assistant', "MCP Server", -1, "ai");

//print '<span class="opacitymedium">' . $langs->trans("ConfigAssistantHelp") . '</span><br><br>';

$form = new Form($db);

// Load Current Values
$apiKey = getDolGlobalString('AI_MCP_API_KEY');

// Default Prompt Logic
$defaultPromptText = getAiAssistantDefaultPrompt();

$currentPrompt = getDolGlobalString('AI_INTENT_PROMPT', $defaultPromptText);

// Settings
print '<div class="neutral">';
//print '<table class="noborder centpercent">';

// Enable/Disable
//print '<tr class="oddeven">';
//print '<td class="titlefield" width="30%">'
print $form->textwithpicto($langs->trans('EnableAssistant'), $langs->trans('DisableAssistant'));
//print '</td>';
//print '<td>';
print ' &nbsp; ';
print ajax_constantonoff('AI_ASSISTANT_ENABLED', array(), null, 0, 0, 1);
//print ' <span class="opacitymedium">' . $langs->trans('DisableMCPAI') . '</span>';
//print '</td>';
//print '</tr>';

//print '</table>';
print '</div>';

$aiassistantenabled = getDolGlobalString('AI_ASSISTANT_ENABLED');
if ($aiassistantenabled) {
	print '<div class="warning">'.$langs->trans('AiEnableToolsWarning').'</div>';
}

print '<br>';
print '<br>';

if ($aiassistantenabled) {
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" spellcheck="false">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';

	print '<tr class="liste_titre"><td class="titlefieldmiddle">'.$langs->trans("Parameters").'</td><td></td></tr>';

	// Input Mode
	print '<tr class="oddeven">';
	print '<td>';
	print $form->textwithpicto('Default Interface', $langs->trans("InputMethodHelp"));
	print '</td>';
	print '<td>';
	// Same values and pictos than the engine selector of the assistant (see ai.lib.php)
	$labelcloud = $langs->trans('OptionCloudFast') . ' - ' . $langs->trans('OptionCloudFasthelp');
	$input_modes = [
		'text' => array('label' => $langs->trans('OptionTextOnly'), 'data-html' => img_picto('', 'fa-keyboard', 'class="pictofixedwidth"') . dolPrintHTML($langs->trans('OptionTextOnly'))),
		'cloud' => array('label' => $labelcloud, 'data-html' => img_picto('', 'fa-cloud', 'class="pictofixedwidth"') . dolPrintHTML($labelcloud)),
	];
	// The local whisper mode is experimental: only offered with the experimental features enabled
	if (getDolGlobalInt('MAIN_FEATURES_LEVEL') >= 1) {
		$labelwhisper = $langs->trans('OptionWhisperLocal') . ' - ' . $langs->trans('OptionWhisperLocalhelp');
		$input_modes['whisper'] = array('label' => $labelwhisper, 'data-html' => img_picto('', 'fa-microphone', 'class="pictofixedwidth"') . dolPrintHTML($labelwhisper) . ' <span class="opacitymedium">(' . $langs->trans('VersionExperimental') . ')</span>');
	}
	$defaultinputmode = getDolGlobalString('AI_DEFAULT_INPUT_MODE');
	if ($defaultinputmode == 'native') {	// Old value saved before the key was aligned with the assistant selector
		$defaultinputmode = 'cloud';
	}
	print $form->selectarray('AI_DEFAULT_INPUT_MODE', $input_modes, $defaultinputmode, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300');
	print '</td>';
	print '</tr>';

	// Enhanced Privacy control
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans('ObfuscatePIIData'), $langs->trans("RedactionHelp")) . '</td>';
	print '<td>';
	$labelredaction1 = $langs->trans("RedactionSensitiveData").' ('.$langs->trans("Recommended").')';
	$labelredaction2 = $langs->trans("RedactionSensitiveDataAndThirdparties").' ('.$langs->trans("VersionExperimental").')';
	$redaction_options = [
		'0' => $langs->trans("RedactionNone"),
		'1' => array('label' => $labelredaction1, 'data-html' => dolPrintHTML($langs->trans("RedactionSensitiveData")).' <span class="opacitymedium">('.$langs->trans("Recommended").')</span>'),
		'2' => array('label' => $labelredaction2, 'data-html' => dolPrintHTML($langs->trans("RedactionSensitiveDataAndThirdparties")).' <span class="opacitymedium">('.$langs->trans("VersionExperimental").')</span>')
	];
	print $form->selectarray('AI_PRIVACY_REDACTION', $redaction_options, getDolGlobalInt('AI_PRIVACY_REDACTION', 0), 0, 0, 0, '', 0, 0, 0, '', 'minwidth300');
	print '</td>';
	print '</tr>';

	// Conversion of the attachments into text, so the obfuscation applies on their content
	print '<tr class="oddeven">';
	// The conversion needs external JS libraries: only offered when AI_SUPPORT_PRIVACY_ON_ALL_TYPE_OF_UPLOADED_FILES is set
	$supportprivacyonfiles = getDolGlobalInt('AI_SUPPORT_PRIVACY_ON_ALL_TYPE_OF_UPLOADED_FILES');
	$converttotexthelp = $langs->trans("AIAttachmentConvertToTextHelp");
	if (!$supportprivacyonfiles) {
		$converttotexthelp .= ' ' . $langs->trans("AIAttachmentConvertToTextHelpPdfImages");
	}
	print '<td>' . $form->textwithpicto($langs->trans('AIAttachmentConvertToText'), $converttotexthelp);
	if ($supportprivacyonfiles) {
		print '<br><span class="warning">' . $langs->trans("AIAttachmentConvertToTextWarning") . '</span>';
	}
	print '</td>';
	print '<td>';
	if ($supportprivacyonfiles) {
		$converttotext_options = [
			'0' => $langs->trans("AIAttachmentConvertToTextNo"),
			'1' => $langs->trans("AIAttachmentConvertToTextYes"),
			'2' => $langs->trans("AIAttachmentConvertToTextAlways")
		];
		print $form->selectarray('AI_ATTACHMENT_CONVERT_TO_TEXT', $converttotext_options, ai_attachment_convert_to_text(), 0, 0, 0, '', 0, 0, 0, '', 'minwidth300');
	} else {
		print '<span class="opacitymedium">' . $langs->trans("AIAttachmentPrivacyNotSupported") . '</span>';
	}
	print '</td>';
	print '</tr>';

	// Confirmation Level
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AskConfirmation"), $langs->trans("AskConfirmationHelp")).'</td>';
	print '<td>';
	$confirmation_options = [
		'0' => $langs->trans("ConfirmNever"),
		'1' => $langs->trans("ConfirmWriteOnly"),
		'2' => $langs->trans("ConfirmAlways")
	];
	print $form->selectarray('AI_ASK_FOR_CONFIRMATION', $confirmation_options, getDolGlobalInt('AI_ASK_FOR_CONFIRMATION', 1), 0, 0, 0);
	print '</td>';
	print '</tr>';

	// Context window of the chat
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AIContextAutoExchanges"), $langs->trans("AIContextAutoExchangesHelp")) . '</td>';
	print '<td><input class="width50" type="number" min="0" max="' . aiChatContextMaxMessages() . '" name="AI_CHAT_CONTEXT_AUTO_MESSAGES" value="' . min(aiChatContextMaxMessages(), getDolGlobalInt('AI_CHAT_CONTEXT_AUTO_MESSAGES', 4)) . '">';
	print ' <span class="opacitymedium">(' . $langs->trans("Max") . ' ' . aiChatContextMaxMessages() . ')</span></td>';
	print '</tr>';

	// Max size of the context sent back with the question
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AIContextMaxSize"), $langs->trans("AIContextMaxSizeHelp")) . '</td>';
	print '<td><input class="width100" type="number" min="0" name="AI_CHAT_CONTEXT_MAX_SIZE" value="' . getDolGlobalInt('AI_CHAT_CONTEXT_MAX_SIZE', 250000) . '"></td>';
	print '</tr>';

	// Max number of files attached to one message
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AIAttachmentMaxFiles"), $langs->trans("AIAttachmentMaxFilesHelp")) . '</td>';
	print '<td><input class="width50" type="number" min="1" name="AI_ATTACHMENT_MAX_FILES" value="' . getDolGlobalInt('AI_ATTACHMENT_MAX_FILES', 5) . '"></td>';
	print '</tr>';

	// Max size of the files attached to one message
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AIAttachmentMaxSize"), $langs->trans("AIAttachmentMaxSizeHelp", ini_get('post_max_size'))) . '</td>';
	print '<td><input class="width50" type="number" min="1" name="AI_ATTACHMENT_MAX_MB" value="' . getDolGlobalInt('AI_ATTACHMENT_MAX_MB', 10) . '"></td>';
	print '</tr>';

	// API tools in the palette of the chat input (the palette itself is always on)
	// Hidden option AI_PALETTE_API_TOOLS (off by default)
	/*
	print '<tr class="oddeven">';
	print '<td>' . $form->textwithpicto($langs->trans("AIPaletteApiTools"), $langs->trans("AIPaletteApiToolsHelp")) . '</td>';
	print '<td>';
	print ajax_constantonoff('AI_PALETTE_API_TOOLS');
	print '</td>';
	print '</tr>';
	*/

	// Logging
	print '<tr class="oddeven">';
	print '<td>' . $langs->trans('EnableLogging') . '</td>';
	print '<td>';
	print ajax_constantonoff('AI_LOG_REQUESTS', array(), null, 0, 0, 1, 2, 0, 0, array('ifoff' => '', 'ifon' => '_warning'));
	print ' &nbsp; <a href="' . DOL_URL_ROOT . '/ai/admin/log_viewer.php" target="_blank" style="padding-top: 4px; padding-bottom: 4px;">'.$langs->trans("ViewLogs").'</a>';
	print '</td>';
	print '</tr>';

	if (getDolGlobalInt('AI_LOG_REQUESTS')) {
		print '<tr class="oddeven">';
		print '<td>' . $langs->trans("LogRetention") . '</td>';
		print '<td><input class="width50" type="number" min="0" name="AI_LOG_RETENTION" value="' . getDolGlobalInt('AI_LOG_RETENTION', 30) . '"> (0 = Forever)</td>';
		print '</tr>';
	}

	// System Prompt
	print '<tr class="oddeven">';
	print '<td colspan="2">';
	print $form->textwithpicto($langs->trans("SystemPrompt"), $langs->trans("SystemPromptHelp")) . '<br>';
	$doleditor = new DolEditor('AI_INTENT_PROMPT', $currentPrompt, '', 260, 'dolibarr_notes', 'In', false, false, false, 0, '90%');
	$doleditor->Create(0, '', true, '', '', 'spellcheck="false"');
	print '</td>';
	print '</tr>';

	print '</table>';
	print '</div>';

	print '<div class="center"><input type="submit" class="button" value="'.$langs->trans("Save").'"></div>';
	print '</form>';

	print '<br>';
	print '<br>';


	// External Access Configuration
	/*
	print load_fiche_titre($langs->trans("AiMcpExternalAccess"), '', 'fas fa-lock-open');

	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update_external">';

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';

	// Service User
	print '<tr class="oddeven">';
	print '<td>Service User <span class="fa fa-info-circle" title="' . $langs->trans("UserPermissionsTooltip") . '"></span></td>';
	print '<td>';
	print '<div style="display: flex; align-items: center;">';
	print $form->select_dolusers(getDolGlobalInt('AI_MCP_USER_ID'), 'AI_MCP_USER_ID', 1);
	print ' <input type="submit" class="button" value="'.$langs->trans("Save").'" style="margin-left: 20px;">';
	print '</div>';
	print '<span class="opacitymedium small">' . $langs->trans("DedicatedUserRecommendation") . '</span>';
	print '</td>';
	print '</tr>';

	print '<tr class="oddeven">';
	print '<td width="30%">API Key</td>';
	print '<td>';
	if ($apiKey) {
		print '<input type="text" id="apikey" value="'.$apiKey.'" readonly style="width:400px; padding:6px; background:#f4f4f4; border:1px solid #ccc; color:#555;">';
		print ' <a class="button smallpaddingimp" href="'.$_SERVER["PHP_SELF"].'?action=generate_key&token='.newToken().'">Generate New Key</a>';
	} else {
		print '<span class="opacitymedium">' . $langs->trans("NoKeyWarning") . '</span>';
		print ' <a class="button smallpaddingimp" href="' . $_SERVER["PHP_SELF"] . '?action=generate_key&token=' . newToken() . '">' . $langs->trans("GenerateKey") . '</a>';
	}
	print '</td>';
	print '</tr>';

	$endpoint = dol_buildpath('/ai/server/mcp_server.php', 3);

	print '<tr class="oddeven">';
	print '<td>Endpoint URL</td>';
	print '<td>';
	print '<input type="text" id="endpoint" value="'.$endpoint.'" readonly style="width:600px; border:none; background:transparent;">';
	print '</td>';
	print '</tr>';

	print '</table>';
	print '</div>';

	print '</form>';

	// Configuration Examples
	print '<br>';
	print '<div style="background:#fcfcfc; border:1px solid #eee; padding:15px; border-radius:5px;">';
	print '<strong>' . $langs->trans("ClaudeDesktopConfig") . '</strong><br>';
	print '<pre style="background:#333; color:#fff; padding:10px; border-radius:4px; overflow:auto; margin-top:10px;">';
	echo htmlspecialchars('
	{
	  "mcpServers": {
		"dolibarr": {
		  "command": "node",
		  "args": ["/path/to/mcp-bridge.js"],
		  "env": {
			"DOLIBARR_URL": "'.$endpoint.'",
			"DOLIBARR_API_KEY": "'.($apiKey ? $apiKey : "YOUR_KEY_HERE").'"
		  }
		}
	  }
	}');
	print '</pre>';
	print '</div>';
	*/
}

print dol_get_fiche_end();

llxFooter();
$db->close();
