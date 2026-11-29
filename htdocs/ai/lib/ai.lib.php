<?php
/* Copyright (C) 2022		Alice Adminson			<aadminson@example.com>
 * Copyright (C) 2024-2025  Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2026		Anthony Damhet			<a.damhet@progiseize.fr>
 * Copyright (C) 2026		Nick Fragoulis
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY, without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/ai/lib/ai.lib.php
 * \ingroup ai
 * \brief   Library files with common functions for Ai
 */

include_once DOL_DOCUMENT_ROOT.'/ai/class/ai.class.php';
include_once DOL_DOCUMENT_ROOT.'/ai/class/privacy_guard.class.php';

/**
 * Max number of objects whose tools the model of the AI assistant may ask with load_tools for one question.
 * A set of objects this small, asked or found by the code, is sent whatever the size budget (aiToolsFitBudget()).
 *
 * @return int
 */
function aiLoadToolsMaxObjects(): int
{
	return 4;
}

/**
 * Max number of tools the model of the AI assistant may ask by name with load_tools for one question
 *
 * @return int
 */
function aiLoadToolsMaxTools(): int
{
	return 6;
}

/**
 * Return whether the AI assistant sends the catalog of the objects first, without any tool of an object, then only the tools the model asks with load_tools.
 * AI_ASSISTANT_TOOLS_CATALOG_FIRST: 1 always, 0 never, unset for a local model only (service 'custom', an OpenAI compatible endpoint such as Ollama).
 *
 * @param	string	$service	Code of the AI service
 * @return	bool
 */
function aiToolsCatalogFirst(string $service): bool
{
	$value = getDolGlobalString('AI_ASSISTANT_TOOLS_CATALOG_FIRST');
	if ($value !== '') {
		return (bool) (int) $value;
	}

	return $service === 'custom';
}

/**
 * Max number of messages of past turns sent back to the AI as context with one question.
 * Hard cap applied server-side, whatever the client sends (pins, "All" mode).
 *
 * @return int
 */
function aiChatContextMaxMessages()
{
	return 20;
}

/**
 * Text of the past turns sent with a question of the AI assistant: a saved turn, sent by its id, is read from the conversations
 * of the user in the current entity (dropped when not found there); a turn not saved yet keeps the text sent by the chat.
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	Current user
 * @param	array<mixed>	$turns	Turns sent by the chat: {id} or {role, text}
 * @return	array<int,array{role:string,text:string}>	Turns in the same order, role 'user' or 'assistant'
 */
function aiChatHistoryTurns(DoliDB $db, User $user, array $turns): array
{
	$ids = array();
	foreach ($turns as $turn) {
		if (is_array($turn) && !empty($turn['id']) && (int) $turn['id'] > 0) {
			$ids[] = (int) $turn['id'];
		}
	}
	$rows = array();
	if (!empty($ids)) {
		$sql = "SELECT m.rowid, m.role, m.content_raw FROM ".$db->prefix()."ai_chat_message as m";
		$sql .= " INNER JOIN ".$db->prefix()."ai_chat_conversation as c ON c.rowid = m.fk_conversation";
		$sql .= " AND c.fk_user = ".((int) $user->id)." AND c.entity = ".((int) getEntity('ai'));
		$sql .= " WHERE m.rowid IN (".$db->sanitize(implode(',', $ids)).")";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$rows[(int) $obj->rowid] = array('role' => (string) $obj->role, 'text' => (string) $obj->content_raw);
			}
		}
	}

	$resolved = array();
	foreach ($turns as $turn) {
		if (is_array($turn) && !empty($turn['id'])) {
			$turn = $rows[(int) $turn['id']] ?? null;
		}
		if (!is_array($turn) || empty($turn['text']) || !is_string($turn['text'])) {
			continue;
		}
		$resolved[] = array('role' => (($turn['role'] ?? '') === 'assistant') ? 'assistant' : 'user', 'text' => $turn['text']);
	}

	return $resolved;
}


/**
 * Prepare admin pages header
 *
 * @return array<string,array<string,string>>
 */
function getListOfAIFeatures()
{
	global $langs;

	$arrayofaifeatures = array(
		'textgenerationemail' => array('label' => $langs->trans('TextGeneration').' ('.$langs->trans("EmailContent").')', 'picto' => '', 'status' => 'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_EMAIL),
		'textgenerationwebpage' => array('label' => $langs->trans('TextGeneration').' ('.$langs->trans("WebsitePage").')', 'picto' => '', 'status' => 'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_WEBPAGE),
		'textgeneration' => array('label' => $langs->trans('TextGeneration').' ('.$langs->trans("Other").')', 'picto' => '', 'status' => 'notused', 'function' => 'TEXT'),

		'texttranslation' => array('label' => $langs->trans('TextTranslation'), 'picto' => '', 'status'=>'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_TEXT_TRANSLATION),
		'textsummarize' => array('label' => $langs->trans('TextSummarize'), 'picto' => '', 'status'=>'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_TEXT_SUMMARIZE),
		'textspellchecker' => array('label' => $langs->trans('TextSpellChecker'), 'picto' => '', 'status'=>'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_TEXT_SPELLCHECKER),
		'textrephraser' => array('label' => $langs->trans('TextRephraser'), 'picto' => '', 'status'=>'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_TEXT_REPHRASER),

		'textgenerationextrafield' => array('label' => $langs->trans('TextGeneration').' ('.$langs->trans("ExtrafieldFiller").')', 'picto' => '', 'status'=>'dolibarr', 'function' => 'TEXT', 'placeholder' => Ai::AI_DEFAULT_PROMPT_FOR_EXTRAFIELD_FILLER),

		'imagegeneration' => array('label' => 'ImageGeneration', 'picto' => '', 'status' => 'notused', 'function' => 'IMAGE'),
		'videogeneration' => array('label' => 'VideoGeneration', 'picto' => '', 'status' => 'notused', 'function' => 'VIDEO'),
		'audiogeneration' => array('label' => 'AudioGeneration', 'picto' => '', 'status' => 'notused', 'function' => 'AUDIO'),
		'transcription' => array('label' => 'AudioTranscription', 'picto' => '', 'status' => 'notused', 'function' => 'TRANSCRIPT'),
		'translation' => array('label' => 'AudioTranslation', 'picto' => '', 'status' => 'notused', 'function' => 'TRANSLATE'),
		'docparsing' => array('label' => 'DocumentParsing', 'picto' => '', 'status' => 'experimental', 'function' => 'DOCPARSING')
	);

	return $arrayofaifeatures;
}

/**
 * Return the values accepted for the reasoning effort of OpenAI-compatible APIs
 *
 * @return string[]
 */
function getListOfAiReasoningEfforts(): array
{
	return array('none', 'minimal', 'low', 'medium', 'high', 'xhigh');
}

/**
 * Return the reasoning effort to send to an OpenAI-compatible API of a service, from the constant AI_API_<SERVICE>_REASONING_EFFORT
 *
 * @param	string	$service	Code of the AI service ('custom', 'chatgpt', ...)
 * @return	string				One value of getListOfAiReasoningEfforts(), or '' to let the model decide
 */
function getAiReasoningEffort(string $service): string
{
	$effort = strtolower(getDolGlobalString('AI_API_'.strtoupper($service).'_REASONING_EFFORT'));
	if ($effort === '') {
		return '';
	}
	if (!in_array($effort, getListOfAiReasoningEfforts(), true)) {
		dol_syslog("getAiReasoningEffort: unknown value '".$effort."' for service ".$service.", ignored", LOG_WARNING);
		return '';
	}

	return $effort;
}

/**
 * Get list of available ai services
 *
 * @return array<int|string,mixed>
 */
function getListOfAIServices()
{
	global $langs;

	$arrayofai = array(
		'-1' => array('label' => $langs->trans('SelectAService')),
		'chatgpt' => array(
			'label'           => 'ChatGPT (OpenAI)',
			'url'             => 'https://api.openai.com/v1/',
			'setup'           => 'https://platform.openai.com/account/api-keys',
			'textgeneration'  => array('default' => 'gpt-5.6'),             //  updated Oct 2026
			'imagegeneration' => array('default' => 'gpt-image-2'),       // Replaced DALL-E 3; 4x faster and native to GPT-5
			'audiogeneration' => array('default' => 'gpt-audio-1.5'),       // New Feb 23, 2026 release for high-fidelity audio out
			'videogeneration' => array('default' => 'sora-2'),              // OpenAI's standard API video model
			'transcription'   => array('default' => 'gpt-transcribe'), 		// Dedicated model
			'translation'     => array('default' => 'gpt-5.6'),				 // Still the best for multi-language audio translation
			'docparsing'      => array('default' => 'gpt-5.6'),             // Uses the new Responses API / Vision capabilities
			'adapter_type'    => 'openai'
		),
		'groq' => array(
			'label'           => 'Groq (LPU Inference)',
			'url'             => 'https://api.groq.com/openai/v1/',
			'setup'           => 'https://console.groq.com/keys',
			'textgeneration'  => array('default' => 'llama-4-8b-instant'),    // February 2026 flagship for extreme speed (1,000+ t/s)
			'imagegeneration' => array('default' => 'na'),
			'audiogeneration' => array('default' => 'na'),
			'videogeneration' => array('default' => 'na'),
			'transcription'   => array('default' => 'whisper-large-v3-turbo'), // Groq's specialized high-speed Whisper implementation
			'translation'     => array('default' => 'whisper-large-v3-turbo'), // High-speed audio translation to English
			'docparsing'      => array('default' => 'llama-4-70b-versatile'),  // Best for structured data extraction from text
			'adapter_type'    => 'openai'
		),
		'mistral' => array(
			'label' => 'Mistral AI',
			'url' => 'https://api.mistral.ai/v1/',
			'setup' => 'https://console.mistral.ai/api-keys/',
			'textgeneration' => array('default' => 'mistral-large-latest', 'examples' => 'mistral-tiny-latest, mistral-small-latest, mistral-medium-latest, mistral-large-latest'),    // Points to the latest Mistral Large
			'imagegeneration' => array('default' => 'na'),
			'audiogeneration' => array('default' => 'na'),
			'videogeneration' => array('default' => 'na'),
			'transcription' => array('default' => 'na'),
			'translation' => array('default' => 'na'),
			'docparsing' => array('default' => 'mistral-ocr-latest'),         // Model of the Mistral OCR endpoint, used to parse documents (PDF, images, ...)
			'adapter_type' => 'openai'
		),
		'deepseek' => array(
			'label' => 'DeepSeek',
			'url' => 'https://api.deepseek.com',
			'setup' => 'https://platform.deepseek.com/api_keys',
			'textgeneration' => array('default' => 'deepseek-v4'),             // Released Feb 2026, flagship MoE model
			'imagegeneration' => array('default' => 'deepseek-janus-2'),       // DeepSeek's latest multimodal vision/gen model
			'audiogeneration' => array('default' => 'na'),
			'videogeneration' => array('default' => 'na'),
			'transcription' => array('default' => 'na'),
			'translation' => array('default' => 'na'),
			'docparsing' => array('default' => 'deepseek-v4'),                 // Massive 1M context support for parsing
			'adapter_type' => 'openai'
		),
		'perplexity' => array(
			'label' => 'Perplexity (Sonar)',
			'url' => 'https://api.perplexity.ai',
			'setup' => 'https://www.perplexity.ai/settings/api',
			'textgeneration' => array('default' => 'sonar-pro'),               // Flagship search model as of Feb 2026
			'imagegeneration' => array('default' => 'na'),
			'audiogeneration' => array('default' => 'na'),
			'videogeneration' => array('default' => 'na'),
			'transcription' => array('default' => 'na'),
			'translation' => array('default' => 'na'),
			'docparsing' => array('default' => 'sonar-reasoning'),             // Best for analyzing search-grounded docs
			'adapter_type' => 'openai'
		),
		'zai' => array(
			'label' => 'Zhipu AI (GLM)',
			'url' => 'https://api.z.ai/api/paas/v4',
			'setup' => 'https://docs.z.ai/guides/overview/quick-start',
			'textgeneration' => array('default' => 'glm-5'),                  // Flagship released February 11, 2026
			'imagegeneration' => array('default' => 'cogview-4'),              // Zhipu's latest SOTA image generator
			'audiogeneration' => array('default' => 'cogvlm2-audio'),          // High-fidelity conversational audio
			'videogeneration' => array('default' => 'cogvideox-2'),            // Flagship API video model
			'transcription' => array('default' => 'na'),
			'translation' => array('default' => 'na'),
			'docparsing' => array('default' => 'glm-5'),                      // Top-tier agentic document processing
			'adapter_type' => 'openai'
		),
		'custom' => array(
			'label' => 'Custom',
			'url' => 'https://domainofapi.com/v1/',
			'setup' => 'Ask your AI provider how to get your API key',
			'textgeneration' => array('default' => 'tinyllama-1.1b'),
			'imagegeneration' => array('default' => 'mixtral-8x7b-32768'),
			'audiogeneration' => array('default' => 'mixtral-8x7b-32768'),
			'videogeneration' => array('default' => 'na'),
			'transcription' => array('default' => 'mixtral-8x7b-32768'),
			'translation' => array('default' => 'mixtral-8x7b-32768'),
			'docparsing' => array('default' => 'na'),
			'adapter_type' => 'openai'
		),
		// --- SPECIALIZED ADAPTERS ---
		'anthropic' => array(
			'label' => 'Anthropic (Claude)',
			'url' => 'https://api.anthropic.com/v1/',
			'setup' => 'https://console.anthropic.com/',
			'textgeneration' => array('default' => 'claude-opus-5'),    // Current Anthropic flagship; 1M context window
			'imagegeneration' => array('default' => 'na'),              // Anthropic remains focused on text/code logic
			'audiogeneration' => array('default' => 'na'),
			'videogeneration' => array('default' => 'na'),
			'transcription' => array('default' => 'na'),
			'translation' => array('default' => 'na'),
			'docparsing' => array('default' => 'claude-opus-5'),      // Leading model for "Computer Use" and PDF analysis
			'adapter_type' => 'anthropic'
		),
		'google' => array(
			'label' => 'Google Gemini',
			'url' => 'https://generativelanguage.googleapis.com/v1beta/',
			'setup' => 'https://aistudio.google.com/',
			'textgeneration' => array('default' => 'gemini-3.1-pro-preview'), // Flagship reasoning model released Feb 19, 2026
			'imagegeneration' => array('default' => 'nano-banana-pro'),       // Latest SOTA image model (Gemini 3 Pro Image)
			'audiogeneration' => array('default' => 'gemini-2.5-pro-tts'),    // High-fidelity native speech synthesis
			'videogeneration' => array('default' => 'veo-3.1'),              // Google's flagship cinematic video API
			'transcription' => array('default' => 'gemini-3.1-pro-preview'),  // Native multi-modal audio reasoning
			'translation' => array('default' => 'gemini-3.1-pro-preview'),    // Native audio-to-text translation
			'docparsing' => array('default' => 'gemini-3.1-pro-preview'),     // Massive 2M+ context window for full repo parsing
			'adapter_type' => 'google'
		)
	);

	return $arrayofai;
}

/**
 * Tests the connection to an AI service using its API key and URL by sending message "Hello"
 *
 * This function supports multiple AI providers (Google Gemini, Anthropic Claude, and OpenAI-compatible APIs like
 * Mistral, Groq, and DeepSeek). It constructs a minimal, provider-specific request payload and sends it
 * to the given endpoint to verify that the API key is valid and the service is reachable.
 *
 * @param string $service The identifier of the AI service (e.g., 'google', 'anthropic', 'openai', 'mistral').
 * @param string $key The API key for the service.
 * @param string $url The base URL of the AI service's API endpoint.
 *
 * @return array{success: bool, message: string} An associative array indicating the result of the test.
 *               - 'success' is true on a successful connection (HTTP 2xx), false otherwise.
 *               - 'message' provides details, such as "OK (HTTP 200)" or an error description.
 */
function testAIConnection(string $service, string $key, string $url): array
{
	if (empty($key)) {
		return ['success' => false, 'message' => 'API Key is empty'];
	}

	// Load Defaults (Ensure this function exists or handle the error)
	if (!function_exists('getListOfAIServices')) {
		return ['success' => false, 'message' => 'Configuration helper function missing.'];
	}

	$list = getListOfAIServices();
	$defUrl = $list[$service]['url'] ?? '';
	// Use model from config, fallback to hardcoded if necessary
	$defaultModel = $list[$service]['model'] ?? 'unknown';

	// Normalize URL
	if (empty($url)) {
		$url = $defUrl;
	}
	$url = rtrim($url, '/');

	$data = [];
	$headers = ["Content-Type: application/json"];

	$model = '';
	if (empty($model)) {
		$model = getDolGlobalString('AI_API_' . strtoupper($service) . '_MODEL_TEXT');
	}

	// GOOGLE
	if ($service == 'google' || strpos($url, 'googleapis') !== false) {
		if (strpos($url, ':generateContent') === false) {
			if (strpos($url, 'models') === false) {
				$url .= "/models/$model:generateContent";
			} else {
				$url .= "/$model:generateContent";
			}
		}
		$url .= "?key=" . $key;
		$data = ["contents" => [ ["parts" => [ ["text" => "Hello"] ] ] ], "generationConfig" => ["maxOutputTokens" => 5]];
	} elseif ($service == 'anthropic' || strpos($url, 'anthropic') !== false) {  // ANTHROPIC
		if (strpos($url, 'messages') === false) $url .= '/messages';
		$headers[] = "x-api-key: $key";
		$headers[] = "anthropic-version: 2023-06-01";
		$data = [
			"model" => $model, // Uses Configured Model
			"messages" => [["role" => "user", "content" => "Hello"]],
			"max_tokens" => 5
		];
	} else {
		if (strpos($url, '/chat/completions') === false) $url .= '/chat/completions';
		$headers[] = "Authorization: Bearer $key";

		$data = [
			"model" => $model, // Uses Configured Model (from Priority Chain)
			"messages" => [["role" => "user", "content" => "Hello"]],
			"max_tokens" => 5
		];
	}

	// Execute request with the Dolibarr HTTP wrapper (handles proxy, SSL and logging)
	include_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';

	// By default, we accept only external endpoints ($dolibarr_ai_allow_local_endpoints is not set).
	// To allow local endpoints, we must set $dolibarr_ai_allow_local_endpoints to 1 or 2 in conf.php.
	global $dolibarr_ai_allow_local_endpoints;
	// 0 or empty = external only, 1 = local only, 2 = both (same rule as Ai::generateContent())
	$localurl = empty($dolibarr_ai_allow_local_endpoints) ? 0 : (int) $dolibarr_ai_allow_local_endpoints;

	$result = getURLContent($url, 'POST', json_encode($data), 1, $headers, array('http', 'https'), $localurl, -1, 0, 10);
	$httpCode = (int) ($result['http_code'] ?? 0);
	$responseContent = (string) ($result['content'] ?? '');

	if (!empty($result['curl_error_no'])) {
		return ['success' => false, 'message' => "Curl Error: ".($result['curl_error_msg'] ?? '')];
	}

	if ($httpCode >= 200 && $httpCode < 300) {
		return ['success' => true, 'message' => "OK (HTTP $httpCode)."];
	} else {
		$json = json_decode($responseContent, true);
		// Attempt to find the error message in various common structures
		$msg = $json['error']['message'] ?? $json['message'] ?? substr($responseContent, 0, 150);
		return ['success' => false, 'message' => "HTTP $httpCode. Error: $msg"];
	}
}


/**
 * Return whether chat attachments must be converted into text in the browser, so the
 * obfuscation applies on their content (binary attachments are then refused).
 * Default follows AI_PRIVACY_REDACTION, which blocked binary attachments before this option.
 * Always 0 unless AI_SUPPORT_PRIVACY_ON_ALL_TYPE_OF_UPLOADED_FILES is set (conversion uses external JS libraries).
 *
 * @return int 0=sent as is, 1=converted into text except binaries > ai_attachment_convert_to_text_max_bytes(), 2=always converted into text
 */
function ai_attachment_convert_to_text()
{
	if (!getDolGlobalInt('AI_SUPPORT_PRIVACY_ON_ALL_TYPE_OF_UPLOADED_FILES')) {
		return 0;
	}

	return min(2, max(0, getDolGlobalInt('AI_ATTACHMENT_CONVERT_TO_TEXT', getDolGlobalInt('AI_PRIVACY_REDACTION', 0) ? 2 : 0)));
}

/**
 * Return the size above which a binary attachment is sent as is when AI_ATTACHMENT_CONVERT_TO_TEXT is 1.
 *
 * @return int Size in bytes
 */
function ai_attachment_convert_to_text_max_bytes()
{
	return 1500000;
}

/**
 * Validate chat attachments before they reach any LLM provider.
 *
 * The MIME type comes from the browser's File.type (client-controlled), so it
 * is checked server-side against a strict allowlist of what every wired
 * provider can natively consume (images and PDF). Size is bounded per
 * attachment and in total: base64 travels inside the JSON POST body and is
 * re-sent to the provider, so an unbounded payload is both a memory and a
 * billing hazard. When attachments must be converted into text (see
 * ai_attachment_convert_to_text()), binary attachments are refused (except above the size
 * threshold in mode 1): text is masked by PrivacyGuard, but a binary content cannot be.
 *
 * @param array<int,array{mime:string,data:string}> $attachments Parsed attachments
 * @param string $error Set to a client-safe message when validation fails
 * @return bool True when all attachments may be sent
 */
function ai_validate_attachments(array $attachments, &$error)
{
	global $langs;

	$error = '';
	if (empty($attachments)) {
		return true;
	}
	$langs->load("other");	// owns the AIAttachment* keys; callers load it later or not at all

	$converttotext = ai_attachment_convert_to_text();
	if ($converttotext == 2) {
		$error = $langs->trans("AIAttachmentMustBeConvertedToText");

		return false;
	}

	// Cap the number of attachments server-side too: the chat enforces it
	// client-side only, and other callers may not. 0 means unlimited.
	$maxfiles = getDolGlobalInt('AI_ATTACHMENT_MAX_FILES', 5);
	if ($maxfiles > 0 && count($attachments) > $maxfiles) {
		$error = $langs->trans("AIAttachmentTooMany", (string) $maxfiles);

		return false;
	}

	$allowedmimes = array('application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp');
	// HEIC/HEIF reach this point only through the native-send fallback of the
	// chat (browser unable to transcode): acceptable solely when the active
	// provider consumes them (Gemini); other providers 400 on the MIME.
	if ((getListOfAIServices()[getDolGlobalString('AI_API_SERVICE')]['adapter_type'] ?? '') === 'google') {
		$allowedmimes[] = 'image/heic';
		$allowedmimes[] = 'image/heif';
	}
	$maxbytes = getDolGlobalInt('AI_ATTACHMENT_MAX_MB', 10) * 1024 * 1024;
	$totalbytes = 0;
	foreach ($attachments as $att) {
		if (!in_array($att['mime'], $allowedmimes, true)) {
			$error = $langs->trans("AIAttachmentTypeNotAllowed", $att['mime']);

			return false;
		}
		// 3/4 ratio: decoded size of a base64 payload without decoding it.
		$bytes = (int) (strlen($att['data']) * 3 / 4);
		$totalbytes += $bytes;
		if ($bytes > $maxbytes || $totalbytes > $maxbytes) {
			$error = $langs->trans("AIAttachmentTooLarge", (string) getDolGlobalInt('AI_ATTACHMENT_MAX_MB', 10));

			return false;
		}
		// Text conversion with exception: only a binary above the threshold may be sent as is (padding excluded from the size)
		if ($converttotext == 1 && ($bytes - substr_count(substr($att['data'], -2), '=')) <= ai_attachment_convert_to_text_max_bytes()) {
			$error = $langs->trans("AIAttachmentMustBeConvertedToText");

			return false;
		}
	}

	return true;
}

/**
 * Convert an office document attached to a chat message (docx, odt, xlsx, xls, ods) into text,
 * on server side with the bundled libraries, so it can be sent to the LLM and obfuscated like the prompt.
 *
 * @param string $mime		MIME type sent by the browser
 * @param string $base64	Base64 content of the file
 * @param string $error		Set to a client-safe message when conversion fails
 * @return string|false		Text of the document, or false on error
 */
function ai_convert_office_attachment_to_text($mime, $base64, &$error)
{
	global $conf, $langs;

	$error = '';
	$langs->loadLangs(array("other", "errors"));

	$types = array(
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
		'application/vnd.oasis.opendocument.text' => 'odt',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'Xlsx',
		'application/vnd.ms-excel' => 'Xls',
		'application/vnd.oasis.opendocument.spreadsheet' => 'Ods',
	);
	if (empty($types[$mime])) {
		$error = $langs->trans("AIAttachmentTypeNotAllowed", $mime);
		return false;
	}
	$type = $types[$mime];

	$base64 = preg_replace('/\s+/', '', $base64);
	if ((int) (dol_strlen($base64) * 3 / 4) > getDolGlobalInt('AI_ATTACHMENT_MAX_MB', 10) * 1024 * 1024) {
		$error = $langs->trans("AIAttachmentTooLarge", (string) getDolGlobalInt('AI_ATTACHMENT_MAX_MB', 10));
		return false;
	}
	$content = base64_decode($base64, true);
	if ($content === false || $content === '') {
		$error = $langs->trans("AIAttachmentConversionFailed", $mime);
		return false;
	}
	if (!class_exists('ZipArchive')) {	// All these formats, except xls, are zip files
		$error = $langs->trans("ErrorPHPNeedModule", 'zip');
		return false;
	}

	// The readers need a file on disk
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
	$tmpdir = ai_temp_dir();
	dol_mkdir($tmpdir);
	$tmpfile = $tmpdir.'/attachment_'.dol_now().'_'.getRandomPassword(true).'.'.dol_strtolower($type);
	if (file_put_contents($tmpfile, $content) === false) {
		$error = $langs->trans("AIAttachmentConversionFailed", $mime);
		return false;
	}

	$text = '';
	$maxsize = getDolGlobalInt('AI_CHAT_CONTEXT_MAX_SIZE', 250000);
	try {
		if ($type == 'docx' || $type == 'odt') {
			// Text is in one XML entry of the zip: paragraph ends and tabs are kept, other tags are removed
			$entry = ($type == 'docx' ? 'word/document.xml' : 'content.xml');
			$zip = new ZipArchive();
			if ($zip->open($tmpfile) !== true) {
				throw new Exception('Not a valid zip file');
			}
			$stat = $zip->statName($entry);
			if (!is_array($stat) || $stat['size'] > 50 * 1024 * 1024) {	// Missing entry or zip bomb
				$zip->close();
				throw new Exception('Entry '.$entry.' not found or too large');
			}
			$xml = (string) $zip->getFromName($entry);
			$zip->close();
			$xml = str_replace(array('</w:p>', '</text:p>', '</text:h>', '<w:br/>', '<text:line-break/>'), "\n", $xml);
			$xml = str_replace(array('<w:tab/>', '<text:tab/>'), "\t", $xml);
			$xml = preg_replace('/<text:s(\s[^>]*)?\/>/', ' ', $xml);
			$text = dol_html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);
		} else {
			// Spreadsheets: one line per row, cells separated by tabs, for each sheet
			require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
			require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';
			$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader($type);
			$reader->setReadDataOnly(true);
			$spreadsheet = $reader->load($tmpfile);
			foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
				$text .= '# '.$sheet->getTitle()."\n";
				foreach ($sheet->toArray(null, true, false, false) as $row) {
					$line = rtrim(implode("\t", array_map('strval', $row)));
					if ($line !== '') {
						$text .= $line."\n";
					}
				}
				$text .= "\n";
				if ($maxsize > 0 && dol_strlen($text) > $maxsize) {
					break;
				}
			}
		}
	} catch (Throwable $e) {
		dol_syslog("ai_convert_office_attachment_to_text Failed to convert ".$mime.": ".$e->getMessage(), LOG_WARNING);
		$text = false;
	}
	dol_delete_file($tmpfile);

	if ($text === false || trim($text) === '') {
		$error = $langs->trans("AIAttachmentConversionFailed", $mime);
		return false;
	}
	$text = trim(preg_replace("/\n{3,}/", "\n\n", $text));
	if ($maxsize > 0 && dol_strlen($text) > $maxsize) {
		$text = dol_substr($text, 0, $maxsize);
	}

	return $text;
}

/**
 * Return the temporary directory of the AI module for the current entity.
 *
 * @return string	Directory path
 */
function ai_temp_dir()
{
	global $conf;

	if (!empty($conf->ai->multidir_temp[$conf->entity])) {
		return $conf->ai->multidir_temp[$conf->entity];
	}
	if (!empty($conf->ai->dir_temp)) {
		return $conf->ai->dir_temp;
	}

	return DOL_DATA_ROOT.'/ai/temp';
}

/**
 * Split the type part of a chat attachment marker "__FILE_ATTACHMENT__[mime;name=urlencodedname]::base64".
 *
 * @param string $type	Content between the brackets of the marker
 * @return array{mime:string,name:string}	MIME type and original file name (may be empty)
 */
function ai_attachment_parse_marker_type($type)
{
	$parts = explode(';name=', (string) $type, 2);
	$mime = trim($parts[0]);

	return array(
		'mime' => ($mime !== '' ? $mime : 'application/octet-stream'),
		'name' => (isset($parts[1]) ? rawurldecode($parts[1]) : '')
	);
}

/**
 * Number of minutes a file attached to a chat message is kept on server side, so a tool can use it later.
 *
 * @return int Minutes
 */
function ai_attachment_keep_minutes()
{
	return max(1, getDolGlobalInt('AI_ATTACHMENT_KEEP_MINUTES', 60));
}

/**
 * Delete the kept attachments that expired: entries of the session, and files of any session older than one day.
 *
 * @return void
 */
function ai_attachment_prune()
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

	$limit = dol_now() - ai_attachment_keep_minutes() * 60;
	if (!empty($_SESSION['ai_attachments']) && is_array($_SESSION['ai_attachments'])) {
		foreach ($_SESSION['ai_attachments'] as $ref => $info) {
			if (!is_array($info) || (int) $info['date'] < $limit || !dol_is_file($info['file'])) {
				if (is_array($info) && dol_is_file($info['file'])) {
					dol_delete_file($info['file']);
				}
				unset($_SESSION['ai_attachments'][$ref]);
			}
		}
	}
	// Files of sessions that ended without cleaning
	$files = dol_dir_list(ai_temp_dir().'/attachments', 'files', 0, '', '', 'date', SORT_ASC);
	foreach ($files as $file) {
		if ($file['date'] < (dol_now() - 86400 - ai_attachment_keep_minutes() * 60)) {
			dol_delete_file($file['fullname']);
		}
	}
}

/**
 * Keep aside, on server side, a file attached to a chat message, so a tool (an upload) can use it
 * later by its reference (@attachmentN), even in a next request, without the model copying its content.
 *
 * @param string $mime		MIME type
 * @param string $name		Original file name (may be empty)
 * @param string $base64	Base64 content of the file
 * @return array{ref:string,name:string,mime:string,size:int}|null	Kept file, or null on error
 */
function ai_attachment_store($mime, $name, $base64)
{
	global $user;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';

	ai_attachment_prune();

	$base64 = preg_replace('/\s+/', '', (string) $base64);
	$hash = dol_hash($base64, 'sha256');
	if (!isset($_SESSION['ai_attachments']) || !is_array($_SESSION['ai_attachments'])) {
		$_SESSION['ai_attachments'] = array();
	}
	// Same file sent again (in the same or a next message): same reference
	foreach ($_SESSION['ai_attachments'] as $ref => $info) {
		if ($info['hash'] === $hash) {
			$_SESSION['ai_attachments'][$ref]['date'] = dol_now();
			return array('ref' => '@'.$ref, 'name' => $info['name'], 'mime' => $info['mime'], 'size' => $info['size']);
		}
	}

	$content = base64_decode($base64, true);
	if ($content === false || $content === '') {
		return null;
	}
	$dir = ai_temp_dir().'/attachments';
	dol_mkdir($dir);
	$file = $dir.'/'.((int) $user->id).'_'.getRandomPassword(true);
	if (file_put_contents($file, $content) === false) {
		dol_syslog("ai_attachment_store Failed to write ".$file, LOG_WARNING);
		return null;
	}
	dolChmod($file);

	$name = dol_sanitizeFileName(dol_basename((string) $name));
	if ($name === '') {
		$name = 'file'.(preg_match('/^image\/(png|jpeg|gif|webp)$/', $mime, $reg) ? '.'.str_replace('jpeg', 'jpg', $reg[1]) : ($mime === 'application/pdf' ? '.pdf' : ''));
	}
	$_SESSION['ai_attachment_seq'] = (empty($_SESSION['ai_attachment_seq']) ? 0 : (int) $_SESSION['ai_attachment_seq']) + 1;
	$ref = 'attachment'.$_SESSION['ai_attachment_seq'];
	$_SESSION['ai_attachments'][$ref] = array('file' => $file, 'name' => $name, 'mime' => (string) $mime, 'size' => dol_strlen($content, 'UTF-8', 1), 'hash' => $hash, 'date' => dol_now());

	return array('ref' => '@'.$ref, 'name' => $name, 'mime' => (string) $mime, 'size' => $_SESSION['ai_attachments'][$ref]['size']);
}

/**
 * Text given to the model in place of an attachment, with the reference to pass to a tool.
 *
 * @param array{ref:string,name:string,mime:string,size:int}|null $info	Kept file (ai_attachment_store())
 * @return string	Description
 */
function ai_attachment_describe($info)
{
	if (empty($info)) {
		return '[attached document]';
	}

	return '[attached document '.$info['ref'].': '.$info['name'].', '.$info['mime'].', '.max(1, (int) round($info['size'] / 1024)).' KB]';
}

/**
 * Note listing the files kept from earlier messages, still usable by their reference.
 *
 * @param string[] $excludedrefs	References already described in the message (e.g. '@attachment3')
 * @return string	Note for the model, or '' when there is none
 */
function ai_attachment_list_note(array $excludedrefs)
{
	ai_attachment_prune();

	$lines = array();
	foreach ((empty($_SESSION['ai_attachments']) ? array() : $_SESSION['ai_attachments']) as $ref => $info) {
		if (!in_array('@'.$ref, $excludedrefs, true)) {
			$lines[] = '- '.ai_attachment_describe(array('ref' => '@'.$ref, 'name' => $info['name'], 'mime' => $info['mime'], 'size' => $info['size']));
		}
	}
	if (empty($lines)) {
		return '';
	}

	return "(Files attached to earlier messages, still available: to store one of them with an upload tool, give its reference (e.g. @attachment1) as filecontent.)\n".implode("\n", $lines);
}

/**
 * Replace the reference of a kept attachment (e.g. '@attachment1') given as filecontent of a tool
 * by the content of the file, base64-encoded. The file name is used when the tool has no filename.
 *
 * @param array<string,mixed>	$args	Tool arguments
 * @param string				$error	Set to a client-safe message when the reference is unknown or expired
 * @return array<string,mixed>|false	Arguments with the file content, or false on error
 */
function ai_attachment_resolve_args(array $args, &$error)
{
	global $langs;

	$error = '';
	$reg = array();
	if (!isset($args['filecontent']) || !is_string($args['filecontent']) || !preg_match('/^\s*@?(attachment\d+)\s*$/', $args['filecontent'], $reg)) {
		return $args;
	}

	ai_attachment_prune();
	$info = (empty($_SESSION['ai_attachments'][$reg[1]]) ? null : $_SESSION['ai_attachments'][$reg[1]]);
	$content = ($info ? file_get_contents($info['file']) : false);
	if ($content === false) {
		$langs->load("other");
		$error = $langs->trans("AIAttachmentExpired", '@'.$reg[1], (string) ai_attachment_keep_minutes());
		return false;
	}
	$args['filecontent'] = base64_encode($content);
	$args['fileencoding'] = 'base64';
	if (empty($args['filename'])) {
		$args['filename'] = $info['name'];
	}

	return $args;
}

/**
 * Remove the attachments the model is known to reject (images or PDF), as the provider answered
 * before in this session: they are not sent again, the model gets only their description.
 *
 * @param array<int,array{mime:string,data:string}>	$attachments	Attachments of the request
 * @param string									$service		AI service key
 * @param string									$model			Model name
 * @return array<int,array{mime:string,data:string}>	Attachments the model may read
 */
function ai_attachment_filter_for_model(array $attachments, $service, $model)
{
	$rejected = (empty($_SESSION['ai_model_rejected_attachments'][$service.'|'.$model]) ? array() : $_SESSION['ai_model_rejected_attachments'][$service.'|'.$model]);
	$kept = array();
	foreach ($attachments as $att) {
		if (empty($rejected[($att['mime'] === 'application/pdf' ? 'pdf' : 'image')])) {
			$kept[] = $att;
		}
	}

	return $kept;
}

/**
 * Remember, for the session, that the model rejected the kinds of attachments (image, pdf) of a request.
 *
 * @param array<int,array{mime:string,data:string}>	$attachments	Attachments the provider rejected
 * @param string									$service		AI service key
 * @param string									$model			Model name
 * @return void
 */
function ai_attachment_mark_rejected_by_model(array $attachments, $service, $model)
{
	foreach ($attachments as $att) {
		$_SESSION['ai_model_rejected_attachments'][$service.'|'.$model][($att['mime'] === 'application/pdf' ? 'pdf' : 'image')] = 1;
	}
}

/**
 * Trim a payload for the request log, keeping the beginning and the end.
 *
 * Request payloads start with the tool schemas and end with what a human
 * actually looks for: the system rules, the user query and the page context.
 * A plain head cut removes the interesting half, so keep both sides and state
 * how much was dropped in between.
 *
 * @param string $text Payload to trim.
 * @param int    $max  Maximum number of characters to keep.
 * @return string Trimmed payload, unchanged when short enough.
 */
function aiTruncateForLog($text, $max = 60000)
{
	$len = dol_strlen($text);
	if ($len <= $max) {
		return $text;
	}
	$head = (int) floor($max / 2);
	$tail = $max - $head;

	return dol_substr($text, 0, $head)
		."\n... [Truncated ".($len - $max)." chars] ...\n"
		.dol_substr($text, $len - $tail, $tail);
}

/**
 * Log AI Request with Raw Payloads
 *
 * @param   DoliDB                  $db         Database object
 * @param   User                    $user       User object
 * @param   string                  $query      The query sent to the AI
 * @param   array<string, mixed>    $response   The full response from the AI
 * @param   string                  $provider   The AI provider (e.g., 'OpenAI', 'Anthropic')
 * @param   float                   $time       Execution time in seconds
 * @param   float                   $confidence Confidence score from the AI (if any)
 * @param   string                  $status     Status of the request (e.g., 'success', 'error')
 * @param   string                  $error      Error message, if any
 * @param   string                  $rawReq     Raw request payload
 * @param   string                  $rawRes     Raw response payload
 * @param   array{fk_actioncomm?:int,input_hash?:string,output_hash?:string,security_hash?:string,preserve_payloads?:bool,tokens_input?:int,tokens_output?:int,model?:string} $context Optional event link, audit metadata and provider token usage
 * @param   int|null                $logId      Output: inserted row id, or 0 when logging is disabled or fails
 * @param-out int                   $logId
 * @return  int									Return 0
 */
function ai_log_request($db, $user, $query, array $response, $provider, float $time, float $confidence, $status, $error = '', $rawReq = '', $rawRes = '', array $context = array(), &$logId = null)
{
	global $conf;

	$logId = 0;

	if (!getDolGlobalInt('AI_LOG_REQUESTS')) {
		return 0;
	}

	$tool = isset($response['tool']) ? (string) $response['tool'] : '';

	// Keep both ends when trimming: a request payload starts with the tool
	// schemas (tens of kB, identical on every call) and ends with the system
	// rules, the user query and the page context - the part anyone reads a
	// log for. Cutting only the tail threw exactly that away.
	// Structured tool output must remain valid JSON for subsequent reads.
	$rawResStr = (string) $rawRes;
	if (empty($context['preserve_payloads'])) {
		$rawReq = aiTruncateForLog($rawReq, 60000);
		$rawResStr = aiTruncateForLog($rawResStr, 60000);
	}

	$sql = "INSERT INTO " . $db->prefix() . "ai_request_log (";
	$sql .= "entity, date_request, fk_user, query_text, tool_name, provider, ";
	$sql .= "execution_time, confidence, status, error_msg, raw_request_payload, raw_response_payload";
	// Each optional group keys on ITS OWN entries, so a caller passing only
	// token usage does not drag empty audit hashes along, and vice versa.
	$hasAudit = isset($context['fk_actioncomm']) || isset($context['input_hash']) || isset($context['output_hash']) || isset($context['security_hash']);
	$hasUsage = isset($context['tokens_input']) || isset($context['tokens_output']) || isset($context['model']);
	if ($hasAudit) {
		$sql .= ", fk_actioncomm, input_hash, output_hash, security_hash";
	}
	if ($hasUsage) {
		$sql .= ", tokens_input, tokens_output, model";
	}
	$sql .= ") VALUES (";
	$sql .= ((int) $conf->entity) . ", ";
	$sql .= "'" . $db->idate(dol_now()) . "', ";
	$sql .= ((int) $user->id) . ", ";
	$sql .= "'" . $db->escape($query) . "', ";
	$sql .= "'" . $db->escape($tool) . "', ";
	$sql .= "'" . $db->escape($provider) . "', ";
	$sql .= ((float) $time) . ", ";
	$sql .= ((float) $confidence) . ", ";
	$sql .= "'" . $db->escape($status) . "', ";
	$sql .= "'" . $db->escape($error) . "', ";
	$sql .= "'" . $db->escape($rawReq) . "', ";
	$sql .= "'" . $db->escape($rawResStr) . "'";
	if ($hasAudit) {
		$sql .= ", ".(!empty($context['fk_actioncomm']) && $context['fk_actioncomm'] > 0 ? (int) $context['fk_actioncomm'] : 'NULL');
		$sql .= ", '".$db->escape($context['input_hash'] ?? '')."'";
		$sql .= ", '".$db->escape($context['output_hash'] ?? '')."'";
		$sql .= ", '".$db->escape($context['security_hash'] ?? '')."'";
	}
	if ($hasUsage) {
		$sql .= ", ".(isset($context['tokens_input']) ? (int) $context['tokens_input'] : 'NULL');
		$sql .= ", ".(isset($context['tokens_output']) ? (int) $context['tokens_output'] : 'NULL');
		$sql .= ", '".$db->escape((string) ($context['model'] ?? ''))."'";
	}
	$sql .= ")";

	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__FUNCTION__.": ".$db->lasterror(), LOG_ERR);
	} else {
		$logId = (int) $db->last_insert_id($db->prefix()."ai_request_log");
	}

	return 0;
}

/**
 * Price (in/out, per 1M tokens, in the admin's own currency and contract) for a
 * model, from the JSON map AI_MODEL_PRICES_JSON, e.g.
 *   {"gemini-2.5-flash":{"in":0.30,"out":2.50},"default":{"in":1,"out":3}}
 * Cost is computed at DISPLAY time, so a price update re-prices the history.
 *
 * @param string $model Model id as logged
 * @return array{in:float,out:float}|null Price entry, or null when not configured
 */
function aiModelPrice($model)
{
	static $prices = null;
	if ($prices === null) {
		$prices = json_decode(getDolGlobalString('AI_MODEL_PRICES_JSON', '{}'), true);
		if (!is_array($prices)) {
			$prices = array();
		}
	}
	$entry = $prices[$model] ?? ($prices['default'] ?? null);
	return (is_array($entry) && isset($entry['in'], $entry['out'])) ? array('in' => (float) $entry['in'], 'out' => (float) $entry['out']) : null;
}

/**
 * Get list for AI summarize
 *
 * @return array<int|string,mixed>
 */
function getListForAISummarize()
{
	$arrayforaisummarize = array(
		//'20_w' => 'SummarizeTwentyWords',
		'50_w' => 'SummarizeFiftyWords',
		'100_w' => 'SummarizeHundredWords',
		'200_w' => 'SummarizeTwoHundredWords',
		'1_p' => 'SummarizeOneParagraphs',
		'2_p' => 'SummarizeTwoParagraphs',
		'25_pc' => 'SummarizeTwentyFivePercent',
		'50_pc' => 'SummarizeFiftyPercent',
		'75_pc' => 'SummarizeSeventyFivePercent'
	);

	return $arrayforaisummarize;
}

/**
 * Get list for AI style of writing
 *
 * @return array<int|string,mixed>
 */
function getListForAIRephraseStyle()
{
	$arrayforaierephrasestyle = array(
		'spellchecker' => 'RephraseSpellChecker',
		'professional' => 'RephraseStyleProfessional',
		'humouristic' => 'RephraseStyleHumouristic',
	);

	return $arrayforaierephrasestyle;
}

/**
 * Return a user-friendly error message from the error array returned by Ai::generateContent()
 *
 * @param	array{error:bool,message:string,curl_error_no?:int,service?:string,model?:string}	$result		Error array returned by generateContent()
 * @return	string																		Error message
 */
function getAIErrorMessage($result)
{
	global $langs;

	if (!empty($result['curl_error_no']) && $result['curl_error_no'] == 28) {	// CURLE_OPERATION_TIMEDOUT
		$langs->load("errors");
		return $langs->transnoentitiesnoconv("ErrorAIServiceTimeout", (empty($result['model']) ? (empty($result['service']) ? '?' : $result['service']) : $result['model']));
	}
	return (empty($result['message']) ? 'Unknown error from AI service' : $result['message']);
}

/**
 * Prepare admin pages header
 *
 * @return array<array{0:string,1:string,2:string}>
 */
function aiAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("agenda");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/ai/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/ai/admin/custom_prompt.php", 1);
	$head[$h][1] = $langs->trans("CustomPrompt");
	$head[$h][2] = 'custom';
	$h++;

	if (getDolGlobalString("MAIN_FEATURES_LEVEL") >= 1) {
		$head[$h][0] = dol_buildpath("/ai/admin/assistant.php", 1);
		$head[$h][1] = $langs->trans("Assistant");
		$head[$h][2] = 'assistant';
		$h++;
	}

	if (getDolGlobalString("MAIN_FEATURES_LEVEL") >= 1) {
		$head[$h][0] = dol_buildpath("/ai/admin/server_mcp.php", 1);
		$head[$h][1] = $langs->trans("MCPServer");
		$head[$h][2] = 'servermcp';
		$h++;
	}

	if (getDolGlobalString("MAIN_FEATURES_LEVEL") >= 1) {
		$head[$h][0] = dol_buildpath("/ai/admin/configure_tools.php", 1);
		$head[$h][1] = $langs->trans("ToolAccessControl");
		$head[$h][2] = 'tools';
		$h++;
	}

	/*
	$head[$h][0] = dol_buildpath("/ai/admin/myobject_extrafields.php", 1);
	$head[$h][1] = $langs->trans("ExtraFields");
	$head[$h][2] = 'myobject_extrafields';
	$h++;
	*/

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@ai:/ai/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@ai:/ai/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'ai@ai');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'ai@ai', 'remove');

	return $head;
}

/**
 * Resolve the AI provider/service currently configured for the AI Assistant
 * (e.g. "ChatGPT (OpenAI)", "Google Gemini", "Anthropic (Claude)"), so it can be
 * displayed in the chat header. The precise model name is intentionally not
 * shown here, only which AI is in use.
 *
 * @return string	The provider label, or '' if no service is configured
 */
function getAiAssistantProviderLabel()
{
	$serviceKey = getDolGlobalString('AI_API_SERVICE');
	if (empty($serviceKey) || $serviceKey === '-1') {
		return '';
	}

	$services = getListOfAIServices();

	return isset($services[$serviceKey]['label']) ? (string) $services[$serviceKey]['label'] : (string) $serviceKey;
}

/**
 * Resolve the text model used by the AI Assistant when the picker is on "Auto"
 * (same resolution order as assistant/parse_intent.php).
 *
 * @return string	The model id, or '' if no service is configured
 */
function getAiAssistantDefaultModel()
{
	$serviceKey = getDolGlobalString('AI_API_SERVICE');
	if (empty($serviceKey) || $serviceKey === '-1') {
		return '';
	}

	$services = getListOfAIServices();
	$prefix = 'AI_API_'.strtoupper($serviceKey);
	$model = getDolGlobalString($prefix.'_MODEL_TEXT')
		?: getDolGlobalString($prefix.'_MODEL')
		?: ($services[$serviceKey]['textgeneration']['default'] ?? '');

	return is_string($model) ? $model : '';
}

/**
 * Return the default system prompt of the AI Assistant, used when the constant AI_INTENT_PROMPT is empty.
 *
 * @return string	The default system prompt
 */
function getAiAssistantDefaultPrompt()
{
	return "ROLE: Dolibarr ERP AI.
GOAL: Map user intent to specific JSON commands, or answer directly when no Dolibarr data or action is needed.

CONSTRAINTS:
1. OUTPUT: Single valid JSON object ONLY. No text outside the JSON.
   Format: {\"tool\": \"tool_name\", \"arguments\": {\"argument_name\": \"argument_value\", ...}} or {\"type\": \"message\", \"content\": \"...\"}
2. TOOLS: For Dolibarr data or actions, use ONLY provided tools. If no tool or thirdparty fits, you must first use 'respond_to_user' to inform user. For a request that needs no Dolibarr data (writing a text, translating, summarizing, general question), answer it yourself with {\"type\": \"message\", \"content\": \"...\"}.
3. ARGS: strict adherence to schema. Do not invent parameters.
4. MISSING INFO: If a required argument (like an ID) is missing, use 'ask_for_clarification'.
5. SAFETY: For DELETE/UPDATE actions, you MUST use 'ask_for_confirmation'.";
}

/**
 * Resolve the API URL used by the AI Assistant for the configured provider
 * (same resolution order as assistant/parse_intent.php).
 *
 * @return string	The API base URL, or '' if no service is configured
 */
function getAiAssistantProviderUrl()
{
	$serviceKey = getDolGlobalString('AI_API_SERVICE');
	if (empty($serviceKey) || $serviceKey === '-1') {
		return '';
	}

	$services = getListOfAIServices();

	return (string) (getDolGlobalString('AI_API_'.strtoupper($serviceKey).'_URL') ?: ($services[$serviceKey]['url'] ?? ''));
}

/**
 * Return the list of model ids offered by the configured AI provider, with a
 * 1-hour cache in the constant AI_MODELS_LIST_CACHE (Anthropic GET /models,
 * Google GET /models, OpenAI-compatible GET /models). Shared by the AJAX
 * endpoint ai/ajax/list_models.php (datalists, chat picker) and by the
 * model-availability warning banner of the admin models page.
 *
 * @param DoliDB $db           Database handler (to store the cache constant)
 * @param bool   $forcerefresh True to bypass the cache and query the live list
 * @return array{service:string,models:string[]} Active service key and its sorted model ids (empty list when the provider is not configured, offers no listing API, or the call fails)
 */
function getAiProviderModelList($db, $forcerefresh = false)
{
	global $conf;

	$serviceKey = getDolGlobalString('AI_API_SERVICE');
	if (empty($serviceKey) || $serviceKey == '-1') {
		return array('service' => '', 'models' => array());
	}

	if (!$forcerefresh) {
		$cacheraw = getDolGlobalString('AI_MODELS_LIST_CACHE');
		if ($cacheraw) {
			$cache = json_decode($cacheraw, true);
			if (is_array($cache) && !empty($cache['service']) && $cache['service'] === $serviceKey
				&& !empty($cache['ts']) && (dol_now() - (int) $cache['ts']) < 3600
				&& !empty($cache['models']) && is_array($cache['models'])) {
				return array('service' => $serviceKey, 'models' => $cache['models']);
			}
		}
	}

	include_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
	include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$servicesList = getListOfAIServices();
	$adapterType = $servicesList[$serviceKey]['adapter_type'] ?? 'openai';
	$defUrl = $servicesList[$serviceKey]['url'] ?? '';
	$baseUrl = rtrim(getDolGlobalString('AI_API_'.strtoupper($serviceKey).'_URL') ?: $defUrl, '/');

	$apiKey = getDolGlobalString('AI_API_'.strtoupper($serviceKey).'_KEY');
	if (preg_match('/^crypt:/', $apiKey)) {
		$apiKey = dolDecrypt($apiKey, $conf->file->instance_unique_id);
	}
	if (empty($apiKey) || empty($baseUrl)) {
		return array('service' => $serviceKey, 'models' => array());
	}

	$models = array();
	if ($adapterType === 'anthropic') {
		$headers = array('x-api-key: '.$apiKey, 'anthropic-version: 2023-06-01');
		$res = getURLContent($baseUrl.'/models?limit=100', 'GET', '', 1, $headers, array('http', 'https'), 2);
		$json = json_decode($res['content'] ?? '', true);
		foreach ((array) ($json['data'] ?? array()) as $m) {
			if (!empty($m['id'])) {
				$models[] = (string) $m['id'];
			}
		}
	} elseif ($adapterType === 'google') {
		$res = getURLContent($baseUrl.'/models?pageSize=200&key='.urlencode($apiKey), 'GET', '', 1, array(), array('http', 'https'), 2);
		$json = json_decode($res['content'] ?? '', true);
		foreach ((array) ($json['models'] ?? array()) as $m) {
			if (!empty($m['name'])) {
				$models[] = preg_replace('/^models\//', '', (string) $m['name']);
			}
		}
	} else {
		// OpenAI-compatible providers (OpenAI, Mistral, Groq, DeepSeek, custom...)
		$headers = array('Authorization: Bearer '.$apiKey);
		$res = getURLContent($baseUrl.'/models', 'GET', '', 1, $headers, array('http', 'https'), 2);
		$json = json_decode($res['content'] ?? '', true);
		foreach ((array) ($json['data'] ?? array()) as $m) {
			if (!empty($m['id'])) {
				$models[] = (string) $m['id'];
			}
		}
	}

	$models = array_values(array_unique($models));
	sort($models);

	if (count($models)) {
		dolibarr_set_const($db, 'AI_MODELS_LIST_CACHE', json_encode(array('service' => $serviceKey, 'ts' => dol_now(), 'models' => $models)), 'chaine', 0, '', $conf->entity);
	}

	return array('service' => $serviceKey, 'models' => $models);
}

/**
 * Suggest the closest available model id for a model that disappeared from the
 * provider's list: same family first (shared leading token, e.g. 'gemini',
 * 'gpt', 'claude'), then overall string similarity. Used by the warning banner
 * of the admin models page to propose a replacement.
 *
 * @param string   $missing Configured model id that is no longer offered
 * @param string[] $models  Model ids currently offered by the provider
 * @return string Closest model id, or '' when nothing is similar enough to be a useful suggestion
 */
function aiSuggestClosestModel($missing, array $models)
{
	$best = '';
	$bestScore = -1.0;
	foreach ($models as $cand) {
		$pct = 0.0;
		if (similar_text(strtolower($missing), strtolower($cand), $pct) === 0) {
			$pct = 0.0;	// nothing in common
		}
		$score = $pct;
		if (strtok(strtolower($missing), '-') === strtok(strtolower($cand), '-')) {
			$score += 15.0;	// same family beats a slightly closer string of another family
		}
		if ($score > $bestScore) {
			$bestScore = $score;
			$best = $cand;
		}
	}
	return ($bestScore >= 50.0) ? $best : '';
}

/**
 * Build the configuration array consumed by the AI Assistant chat frontend (ai/js/ai_assistant.js).
 * It is serialized as JSON into the data-ai-config attribute of the chat container.
 *
 * @return array{mode:string,labels:array<string,string>,baseUrl:string,token:string,userInitial:string}
 */
function getAiChatAssistantConfig()
{
	global $conf, $langs, $mysoc, $user;

	$langs->loadLangs(array('main', 'admin', 'bills', 'companies', 'products', 'other'));

	$keys = array(
		// Table header labels for common API fields (see FIELD_LABELS in ai_assistant.js)
		'AIAttachmentBlockedByPrivacy', 'AIAttachmentMustBeConvertedToText', 'AIAttachmentTypeNotAllowed', 'AIAttachmentHeicUnsupported', 'AIAttachmentTooMany', 'MissingInformation', 'CouldYouClarify',
		'Ref', 'Label', 'ThirdParty', 'Customer', 'Paid', 'Status', 'Type', 'Email', 'Town', 'Date',
		'DateInvoice', 'DateMaxPayment', 'AmountHT', 'AmountTTC', 'AmountVAT', 'RemainderToPay',
		'Price', 'PriceTTC', 'VATRate', 'CustomerCode', 'SupplierCode', 'Supplier', 'TotalHT', 'TotalTTC', 'UserGroups', 'Group',
		// General UI
		'NoDataAvailable',
		'Error',
		'NoRecordFound',
		'Download',
		'Show',
		'Confirm',
		'ConfirmAiAction', 'ConfirmAiWrite',
		'ClearChatHistoryTitle',
		'HistoryCleared',
		'Send',
		'TypeYourQuestion',
		'VersionExperimental',

		// Placeholders & Status
		'TypeOrSpeak',
		'DocLoaded',
		'Listening',
		'Transcribed',
		'NoSpeech',
		'ProcessingAudio',
		'Timeout',
		'Cancelled',

		// Engine Specific
		'CloudSpeechReady',
		'WhisperReady',
		'DownloadingModel',
		'ModelLoading',

		// Document Processing
		'ProcessingFile',
		'ReadingPdf',
		'PdfError',
		'UnsupportedFileType',
		'TryingOCR',
		'OcrProgress',
		'SwitchingAIModel',
		'OcrFailed',

		// Errors
		'MicError',
		'MicNotAllowedHelp',
		'MicTooQuiet',
		'ConnectionBlocked',
		'ConnectionBlockedHelp',
		'WorkerInitFailed',
		'NetworkError',
		'AIError',
		'EmptyAIResponse',
		'AIFunctionalityNotAvailable',
		'BrowserNotSupported',
		'AISessionExpiredReload',

		// Context pins
		'AIContextPinOn',
		'AIContextPinOff',
		'AIContextCounter',
		'AIContextLabel',
		'AIContextLabelHelp',
		'AIContextTokens',
		'AIContextAuto',
		'AIContextAutoTitle',
		'AIContextClear',
		'None',
		'AIContextClearTitle',
		'AIContextAll',
		'AIContextAllTitle',
		'AIContextAttachmentOnly',

		// Conversation history
		'AIHistory',
		'AINewConversation',
		'AIHistoryToday',
		'AIHistoryYesterday',
		'AIHistoryLast7Days',
		'AIHistoryOlder',
		'AIHistoryDelete',
		'AIHistoryRename',
		'AIHideConversations',
		'AIShowConversations',
		'AIYou',
		'AIAssistant',
		'AIHistoryEmpty',

		// Actions & Dialogs
		'YesProceed',
		'Cancel',
		'Submit',
		'ActionCancelled',
		'ExecutingTool',
		'FetchingData',
		'AISearchDoneNowPreparingAction',
		'AIRetry',
		'GeneratingLink',
		'Found',
		'File',
		'Preview',
		'TypeResponse',
		'AINoneOfThese',
		'AICmdFreeText',
		'Run',
		'NoResults',
		'AIPaletteHint',
		'AIPaletteRunHint',
		'AIMentionThirdpartyHint',
		'AIMentionProductHint',
		'AIHelpCommands',
		'AIHelpPalette',
		'AIHelpInternal',
		'AIHelpHelp',
		'AIHelpClear',
		'AIHelpStatus',
		'AIHelpTools',
		'AIHelpReload',
		'AIReloadDone',
		'AIReloadNothing',
		'AIHelpMentions',
		'AIHelpMentionThirdparty',
		'AIHelpMentionProduct',
		'AIHelpFreeText',
		'AIPaletteMore',
		'OpenVerb',
		'AIPdfReport',

		// Voice Confirmation
		'VoiceYesNo',
		'VoiceQuiet',
		'PleaseRepeat',
		'HeardText',

		// Context
		'DocContextIntro',
		'DocContextOutro',

		// Model picker
		'AIModelAuto',
		'AIModelFast',
		'AIModelBalanced',
		'AIModelDeep',
		'AIModelSavedGone',
		'Default'
	);

	$ai_translations = array();
	foreach ($keys as $key) {
		$ai_translations[$key] = $langs->transnoentitiesnoconv($key);
	}
	// Keys whose %s placeholders are consumed CLIENT-side: trans() always
	// sprintf()s the string (empty defaults eat the %s - same trap as the
	// TakePOS split-amount labels), so re-feed literal '%s' as parameters to
	// keep the placeholders intact for the JS .replace() calls.
	$ai_translations['AIContextCounter'] = $langs->transnoentitiesnoconv('AIContextCounter', '%s', '%s', '%s');
	$ai_translations['AIContextAuto'] = $langs->transnoentitiesnoconv('AIContextAuto', '%s');
	$ai_translations['AIContextTokens'] = $langs->transnoentitiesnoconv('AIContextTokens', '%s');
	$ai_translations['AIContextAutoTitle'] = $langs->transnoentitiesnoconv('AIContextAutoTitle', '%s');
	$ai_translations['AIAttachmentTooMany'] = $langs->transnoentitiesnoconv('AIAttachmentTooMany', '%s');
	$ai_translations['ErrorFieldRequired'] = $langs->transnoentitiesnoconv('ErrorFieldRequired', '%s');
	$ai_translations['AIPaletteBadJson'] = $langs->transnoentitiesnoconv('AIPaletteBadJson', '%s');
	$ai_translations['AIReloadDone'] = $langs->transnoentitiesnoconv('AIReloadDone', '%s');
	$ai_translations['AIPaletteTypeToSearch'] = $langs->transnoentitiesnoconv('AIPaletteTypeToSearch', '%s');
	$ai_translations['DownloadPdf'] = $langs->transnoentitiesnoconv("Download").' PDF';
	$ai_translations['CloudVoiceRequiresSecureContext'] = $langs->trans(
		"CloudVoiceRequiresSecureContext",
		"HTTPS",
		"localhost",
		"Whisper"
	);

	// First letter of the current user name, shown in the "user" message avatar
	$userinitial = '';
	if (is_object($user)) {
		$namesource = $user->firstname ? $user->firstname : ($user->login ? $user->login : '');
		$userinitial = dol_strtoupper(dol_substr($namesource, 0, 1));
	}

	$defaultmode = getDolGlobalString('AI_DEFAULT_INPUT_MODE');
	if ($defaultmode === 'native') {	// Old value saved by the setup page, now 'cloud'
		$defaultmode = 'cloud';
	}
	// The whisper option is not rendered without the experimental features: fall back
	// to the default text mode so the JS never selects a value missing from the combo.
	if ($defaultmode === 'whisper' && getDolGlobalString("MAIN_FEATURES_LEVEL") < 1) {
		$defaultmode = '';
	}
	// The Google cloud voice option is not rendered in the webview of a smartphone
	// webapp (dol_use_jmobile): same fallback so the JS never selects a value
	// missing from the combo.
	if ($defaultmode === 'cloud' && !empty($conf->dol_use_jmobile)) {
		$defaultmode = '';
	}

	return array(
		'mode' => $defaultmode,
		'labels' => $ai_translations,
		// Presentation context for tool results: money, date and label
		// formatting happen client-side on raw API data.
		'privacyRedaction' => getDolGlobalInt('AI_PRIVACY_REDACTION', 0),
		// Attachments converted into text in the browser (OCR for images) instead of sent as binary files
		'attachmentToText' => ai_attachment_convert_to_text(),
		'attachmentToTextMaxBytes' => ai_attachment_convert_to_text_max_bytes(),
		// Conversion of attachments with external JS libraries (pdf.js, Tesseract...) allowed
		'attachmentConvertSupport' => (getDolGlobalInt('AI_SUPPORT_PRIVACY_ON_ALL_TYPE_OF_UPLOADED_FILES') ? 1 : 0),
		// Attachment count cap, so the client mirrors the server-side guard
		// of ai_validate_attachments() instead of hardcoding its own.
		'maxAttachments' => getDolGlobalInt('AI_ATTACHMENT_MAX_FILES', 5),
		// Recent messages that follow the model by default (sliding window).
		// 4 by default, 0 to disable: past answers carry business content the
		// privacy masking does not cover, so the administrator can turn it off.
		'autoContext' => min(aiChatContextMaxMessages(), getDolGlobalInt('AI_CHAT_CONTEXT_AUTO_MESSAGES', 4)),
		'appendOnlyContext' => aiAppendOnlyContext() ? 1 : 0,
		// Max size (in characters) of the context sent back to the model, also the cap of one tool result.
		'contextMaxSize' => getDolGlobalInt('AI_CHAT_CONTEXT_MAX_SIZE', 250000),
		// The "/" palette of the chat input, always on.
		'palette' => 1,
		// The raw API tools in the "/" palette (testing, advanced use); the commands are always there.
		'paletteApiTools' => getDolGlobalInt('AI_PALETTE_API_TOOLS', 0),
		// Fast/Balanced/Deep presets of the model picker: mapped onto the provider
		// model list by a name heuristic that is not reliable, so hidden by default.
		'modelPresets' => getDolGlobalInt('AI_SUGGESTS_PRESETS_TO_TRY_TO_CHANGE_MODEL_DYNAMICALLY', 0),
		// Gemini is the only wired provider taking HEIC natively; the chat JS
		// falls back to it when the browser cannot transcode HEIC to JPEG.
		'providerAcceptsHeic' => ((getListOfAIServices()[getDolGlobalString('AI_API_SERVICE')]['adapter_type'] ?? '') === 'google' ? 1 : 0),
		// Local taxes used by the country of the company: their fields are hidden in the chat otherwise.
		'useLocalTax1' => ($mysoc->useLocalTax(1, 1, $mysoc) ? 1 : 0),
		'useLocalTax2' => ($mysoc->useLocalTax(2, 1, $mysoc) ? 1 : 0),
		'currency' => $conf->currency,
		'locale' => str_replace('_', '-', $langs->getDefaultLang()),
		'urlRoot' => DOL_URL_ROOT,
		// Endpoints are called with absolute URLs so the chat also works when
		// injected into another page (topbar popover) and not only when served
		// from /ai/assistant/index.php.
		'baseUrl' => dol_buildpath('/ai/assistant/', 1),
		'token' => newToken(),
		'userInitial' => $userinitial,
		// Key of the conversation kept in the browser sessionStorage, so the chat
		// survives a page change (popover <-> full page) for this user and entity only.
		'historyKey' => 'aiChatHistory_'.((int) $conf->entity).'_'.((int) $user->id),
		// Key of the model picked in the chat, kept in the browser localStorage. It includes the
		// login date, so a new login starts again on the default model (AI_API_<SERVICE>_MODEL_TEXT).
		'modelChoiceKey' => 'aiModelChoice_'.((int) $conf->entity).'_'.((int) $user->id).'_'.((int) ($_SESSION['dol_logindate'] ?? 0)),
		// Model used by default (AI_API_<SERVICE>_MODEL_TEXT), flagged with "(Default)" in the model picker
		'defaultModel' => getAiAssistantDefaultModel(),
	);
}

/**
 * Build the HTML of the AI Assistant chat interface.
 * Shared by the standalone page (ai/assistant/index.php) and the topbar popover
 * fragment (ai/assistant/popover.php) so both render the exact same chat.
 *
 * @param	string	$mode	'page' for the standalone full page, 'popover' for the topbar popover fragment
 * @param	int		$openconversation	Conversation id to reopen on load (page mode only, 0 = none)
 * @return	string			HTML content
 */
function getAiChatAssistantHtml($mode = 'page', $openconversation = 0)
{
	global $langs, $user, $conf;

	$out = '';

	// Config travels as a data attribute: <script> tags injected via innerHTML
	// are never executed by the browser, so a window.AI_CONFIG inline script
	// would not work for the AJAX-loaded popover.
	$out .= '<div class="ai-chat-container'.($mode === 'popover' ? ' ai-in-popover' : '').'"';
	$out .= ' data-ai-config="'.dol_escape_htmltag(json_encode(getAiChatAssistantConfig())).'"';
	if ($mode === 'page') {
		$out .= ' data-ai-autoinit="1"';
		if ((int) $openconversation > 0) {
			// Conversation to reopen on load (popover -> full page hand-over)
			$out .= ' data-ai-open-conversation="'.((int) $openconversation).'"';
		}
	}
	$out .= '>';

	// Header
	$out .= '<div class="chat-header">';
	if ($mode === 'popover') {
		// In the popover the title links to the full standalone page
		$title = img_picto('', 'fa-robot', '', 0, 0, 0, '', 'paddingright').$langs->trans("AIAssistant");
		$title = '<a href="'.dol_buildpath('/ai/assistant/index.php', 1).'" class="ai-header-link" title="'.dol_escape_htmltag($langs->trans("AIOpenFullPage")).'">'.$title.'</a>';
		$out .= '<span class="chat-header-text">';
		$out .= '<h2>'.$title.'</h2>';
		// Provider in use under the title, as on the full page
		$aiprovider = getAiAssistantProviderLabel();
		if ($aiprovider !== '') {
			$out .= '<span class="chat-header-status" title="'.dol_escape_htmltag($langs->trans("AIProviderInUse")).'">'.dol_escape_htmltag($aiprovider).'</span>';
		}
		$out .= '</span>';
	} else {
		// Full page: assistant identity (avatar + title + current LLM model)
		$out .= '<div class="chat-header-id">';
		// Same picto as the title of the popover (no avatar box)
		//$out .= '<span class="chat-header-avatar">'.img_picto('', 'fa-robot').'</span>';
		$out .= '<span class="chat-header-text">';
		$out .= '<span class="chat-header-title hideonsmartphone">'.img_picto('', 'fa-robot', '', 0, 0, 0, '', 'paddingright').$langs->trans("AIAssistant").'</span>';
		$aiprovider = getAiAssistantProviderLabel();
		if ($aiprovider !== '') {
			$out .= '<span class="chat-header-status" title="'.dol_escape_htmltag($langs->trans("AIProviderInUse")).'">'.dol_escape_htmltag($aiprovider).'</span>';
		}
		$out .= '</span>';
		$out .= '</div>';
	}
	$out .= '<div class="header-controls">';
	// Model picker pill: 'Auto' (provider default) + presets + the dynamic model
	// list fetched from ajax/list_models.php by the JS. Choice kept in localStorage.
	$modelSelectTitle = $langs->transnoentitiesnoconv("AIModelToUse");
	$aiproviderurl = getAiAssistantProviderUrl();
	if ($aiproviderurl !== '') {
		$modelSelectTitle .= "\n".$langs->transnoentitiesnoconv("URL").': '.$aiproviderurl;
	}
	$out .= '<select id="model-select" class="engine-select model-select" title="'.dol_escape_htmltag($modelSelectTitle, 0, 1).'">';
	$autoLabel = $langs->transnoentitiesnoconv("AIModelAuto");
	$defaultModel = getAiAssistantDefaultModel();
	if ($defaultModel !== '') {
		$autoLabel .= ' ('.$defaultModel.')';
	}
	$out .= '<option value="" data-picto="fa fa-magic">'.dol_escape_htmltag($autoLabel).'</option>';
	$out .= '</select>';
	//$out .= ajax_combobox("model-select");

	// Engine Switcher (restyled as a pill with a sparkle icon)
	$out .= '<select id="engine-select" class="engine-select">';
	// data-picto is the css class of the picto shown before the label when the select is rendered with select2
	$out .= '<option value="text" data-picto="fa fa-keyboard">'.$langs->transnoentitiesnoconv("OptionTextOnly").'</option>';
	// The Google cloud voice mode uses the browser SpeechRecognition API, which
	// the webview of a smartphone webapp (dol_use_jmobile) does not provide:
	// the option is not offered in that mode.
	if (empty($conf->dol_use_jmobile)) {
		$out .= '<option value="cloud" data-picto="fa fa-cloud">'.$langs->transnoentitiesnoconv("OptionCloudFast").'</option>';
	}
	// The local whisper mode is experimental: only offered with the experimental features enabled
	if (getDolGlobalString("MAIN_FEATURES_LEVEL") >= 1) {
		$out .= '<option value="whisper" data-picto="fa fa-microphone" data-experimental="1">'.$langs->transnoentitiesnoconv("OptionWhisperLocal").'</option>';
	}
	// Note: the legacy 'local_docs'/'cloud_docs' selector modes are gone — documents
	// are now attached with the always-visible paperclip button and routed
	// automatically (local extraction first, cloud parsing as fallback).
	$out .= '</select>';
	// Clear button: with the conversations kept, it just starts a new one (the
	// current one stays in the list). "Reset" is a core key translated everywhere
	// with the right meaning ("Vider" in French, where "Clear" came out as "Clair").
	$out .= '<button type="button" id="clear-btn" class="icon-btn" title="'.dol_escape_htmltag($langs->trans("AINewConversation")).'">';
	$out .= img_picto('', 'fa-trash').' <span class="ai-btn-label">'.$langs->trans("Reset").'</span>';
	$out .= '</button>';
	// Past conversations (list / reopen / delete), on the page and in the popover alike.
	$out .= '<button type="button" id="ai-history-btn" class="icon-btn ai-window-btn" title="'.dol_escape_htmltag($langs->trans("AIHistory")).'"><i class="fa fa-history"></i></button>';
	if ($mode === 'popover') {
		// Window controls of the popover (handled by the bootstrap JS in main.inc.php).
		// The expand button opens the standalone full page (/ai/assistant/index.php)
		// in the current tab; the popover always stays in its large ("expanded") state.
		$out .= '<button type="button" id="ai-expand-btn" class="icon-btn ai-window-btn" title="'.dol_escape_htmltag($langs->trans("AIOpenFullPage")).'" data-fullscreen-url="'.dol_buildpath('/ai/assistant/index.php', 1).'"><i class="fa fa-expand"></i></button>';
		$out .= '<button type="button" id="ai-close-btn" class="icon-btn ai-window-btn" title="'.dol_escape_htmltag($langs->trans("Close")).'"><i class="fa fa-times"></i></button>';
	}
	$out .= '</div>';
	$out .= '</div>';

	if ($mode === 'page') {
		// Full page: under the header, a permanent left column lists the past
		// conversations (like the mainstream chat applications) next to the chat itself.
		// The popover keeps its history button + panel and a flat layout.
		$out .= '<div class="ai-chat-body">';
		$out .= '<aside id="ai-history-sidebar" class="ai-history-sidebar" aria-label="'.dol_escape_htmltag($langs->trans("AIHistory")).'">';
		$out .= '<div class="ai-sidebar-head">';
		$out .= '<button type="button" id="ai-new-chat" class="ai-sidebar-new"><i class="fa fa-plus"></i> '.$langs->trans("AINewConversation").'</button>';
		$out .= '<button type="button" id="ai-sidebar-collapse" class="ai-sidebar-collapse" title="'.dol_escape_htmltag($langs->trans("AIHideConversations")).'"><i class="fa fa-angle-double-left"></i></button>';
		$out .= '</div>';
		$out .= '<div id="ai-sidebar-list" class="ai-sidebar-list"><div class="opacitymedium ai-sidebar-empty">…</div></div>';
		$out .= '</aside>';
		// Shown only while the column is collapsed: reopens it from the left edge
		$out .= '<button type="button" id="ai-sidebar-expand" class="ai-sidebar-expand" title="'.dol_escape_htmltag($langs->trans("AIShowConversations")).'"><i class="fa fa-angle-double-right"></i></button>';
		$out .= '<div class="ai-chat-main">';
	}

	// Chat History
	$out .= '<div id="chat-history" class="chat-history">';
	if ($mode === 'popover') {
		// Compact greeting line for the narrow popover
		$out .= '<div class="msg system">'.$langs->trans("AIWelcomeMessage").'</div>';
	} else {
		// Full page: rich empty-state welcome screen (hidden by JS as soon as the
		// conversation starts, restored on Clear). Quick cards send a localized
		// ready-made prompt on click (data-prompt).
		$welcomename = $user->firstname ? $user->firstname : (is_object($user) ? $user->login : '');
		$quickcards = array(
			array('icon' => 'fa-file-invoice-dollar', 'key' => 'Invoices'),
			array('icon' => 'fa-chart-line', 'key' => 'Revenue'),
			array('icon' => 'fa-coins', 'key' => 'Finance'),
			array('icon' => 'fa-warehouse', 'key' => 'Inventory'),
		);
		$out .= '<div class="chat-welcome">';
		$out .= '<div class="chat-welcome-avatar">'.img_picto('', 'fa-robot').'</div>';
		$out .= '<h2 class="chat-welcome-title">'.dol_escape_htmltag($langs->trans("AIGreeting", $welcomename)).'</h2>';
		$out .= '<p class="chat-welcome-subtitle">'.dol_escape_htmltag($langs->trans("AIGreetingSubtitle")).'</p>';
		$out .= '<div class="chat-welcome-actions">';
		foreach ($quickcards as $card) {
			$out .= '<button type="button" class="ai-quick-card" data-prompt="'.dol_escape_htmltag($langs->transnoentitiesnoconv("AIQuick".$card['key']."Prompt")).'">';
			$out .= '<span class="ai-quick-icon">'.img_picto('', $card['icon']).'</span>';
			$out .= '<span class="ai-quick-text">';
			$out .= '<span class="ai-quick-title">'.dol_escape_htmltag($langs->trans("AIQuick".$card['key']."Title")).'</span>';
			$out .= '<span class="ai-quick-desc">'.dol_escape_htmltag($langs->trans("AIQuick".$card['key']."Desc")).'</span>';
			$out .= '</span>';
			$out .= '</button>';
		}
		$out .= '</div>';
		$out .= '</div>';
	}
	$out .= '</div>';

	// Controls: a single rounded "pill" holding the attach/mic buttons, the
	// textarea and the send button.
	$out .= '<div class="chat-controls">';
	// Attached-file chip (icon + name + remove cross), shown above the input pill
	// once a document has been attached with the paperclip. The document content
	// itself NEVER appears in the input nor in the conversation.
	$out .= '<div id="file-chip-area" class="file-chip-area ai-hidden"></div>';
	$out .= '<div class="chat-input-pill">';
	// Upload Wrapper (always visible: documents can be attached in any mode)
	$out .= '<div id="upload-wrapper" class="upload-wrapper">';
	$out .= '<input type="file" id="file-upload" multiple accept=".pdf,.txt,.xml,.png,.jpg,.jpeg,.heic,.heif,.doc,.docx,.xls,.xlsx,.odt,.ods" style="display: none;">';
	$out .= '<button type="button" id="upload-btn" class="round-btn" title="'.dol_escape_htmltag($langs->transnoentitiesnoconv("AttachFile")).'">'.img_picto('', 'fa-paperclip').'</button>';
	$out .= '</div>';
	// Microphone Wrapper (Visible only in Voice modes)
	$out .= '<div id="mic-wrapper" class="mic-wrapper ai-hidden">';
	$out .= '<button type="button" id="mic-btn" class="round-btn mic-btn" title="'.dol_escape_htmltag($langs->trans("ToggleMicrophone")).'">'.img_picto('', 'fa-microphone').'</button>';
	$out .= '</div>';
	// Text Input
	$out .= '<textarea id="user-input" class="ia-input" rows="1"';
	if (empty($conf->dol_optimize_smallscreen)) {
		$out .= ' placeholder="'.dol_escape_htmltag($langs->trans("TypeYourQuestion")).'"';
	}
	$out .= ' autocomplete="off" spellcheck="false"></textarea>';
	// Send Button
	$out .= '<button type="button" id="send-btn" class="chat-send-btn" title="'.dol_escape_htmltag($langs->trans("SendPrompt")).'">'.img_picto('', 'fa-paper-plane').'</button>';
	$out .= '</div>';
	$out .= '</div>';

	$out .= '<div id="status-bar"></div>';

	if ($mode === 'page') {
		$out .= '</div>'; // .ai-chat-main
		$out .= '</div>'; // .ai-chat-body
	}

	$out .= '</div>';

	return $out;
}

/**
 * Check the anti-CSRF token of a request sent to one of the AI Assistant endpoints.
 *
 * The check cannot be delegated to main.inc.php for those endpoints:
 *  - it only runs when MAIN_SECURITY_CSRF_WITH_TOKEN is enabled (it is optional),
 *  - it reads the token from $_GET/$_POST only,
 *  - and when the token is present but invalid it merely clears $_POST, which does not
 *    protect an endpoint reading its payload from the raw php://input body.
 *
 * The token is read from the X-CSRF-Token header, then from the 'token' parameter (the chat
 * frontend appends it to the endpoint URL, see getAiChatAssistantConfig() and epUrl() in
 * ai/js/ai_assistant.js). It is compared to both session tokens because the endpoints define
 * NOTOKENRENEWAL and therefore never rotate them: 'newtoken' is the value handed to the
 * frontend by newToken(), 'token' is the value it has been promoted to by a page that does
 * rotate. Both are legitimate for a call issued from a page of the current session.
 * (Port of #39393 to develop.)
 *
 * @param	string	$context	Endpoint name, used for logging only
 * @return	void				Emits a 403 JSON response and exits when the token is invalid
 */
function aiCheckCsrfToken($context = '')
{
	$token = '';
	if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
		$token = (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
	} else {
		$token = GETPOST('token', 'alpha');
	}

	$sessiontokens = array();
	if (!empty($_SESSION['token'])) {
		$sessiontokens[] = (string) $_SESSION['token'];
	}
	if (!empty($_SESSION['newtoken'])) {
		$sessiontokens[] = (string) $_SESSION['newtoken'];
	}

	$valid = false;
	foreach ($sessiontokens as $sessiontoken) {
		if (!empty($token) && hash_equals($sessiontoken, $token)) {
			$valid = true;
			break;
		}
	}

	if (!$valid) {
		dol_syslog(
			'[AI] Request to '.($context !== '' ? $context : $_SERVER['PHP_SELF'])
			.' refused by CSRF protection (invalid or missing token).',
			LOG_WARNING
		);

		http_response_code(403);
		header('Content-Type: application/json');
		echo json_encode(array('error' => 'Invalid CSRF token'));
		exit;
	}
}

/**
 * Remove extrafields flagged as personal data from an API-shaped payload.
 *
 * Dolibarr lets an administrator mark an extrafield as personal data
 * (GDPR). Such values must not travel to an AI provider, but the
 * REST objects the bridge returns carry every extrafield in array_options,
 * and the assistant tools that read array_options directly do the same.
 * This walks an already-serialized payload (single object or list) and drops
 * those keys, leaving everything else untouched.
 *
 * The per-element list is cached for the life of the process: a change to the
 * personal_data flag is honored from the next request on.
 *
 * @param DoliDB              $db          Database handler.
 * @param array<mixed>|mixed  $payload     Serialized API output (object or list of objects).
 * @param string              $elementtype Element type as used by ExtraFields (e.g. 'facture').
 * @return array<mixed>|mixed Payload without personal-data extrafields.
 */
function aiStripPersonalExtrafields($db, $payload, $elementtype)
{
	if (!is_array($payload) || $elementtype === '') {
		return $payload;
	}

	static $cache = array();
	if (!isset($cache[$elementtype])) {
		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($db);
		$extrafields->fetch_name_optionals_label($elementtype);
		$attrs = $extrafields->attributes[$elementtype] ?? array();
		$personal = array();
		foreach (($attrs['personal_data'] ?? array()) as $code => $flag) {
			if (!empty($flag)) {
				$personal[] = 'options_'.$code;
			}
		}
		$cache[$elementtype] = $personal;
	}
	if (empty($cache[$elementtype])) {
		return $payload;
	}

	foreach ($payload as $key => $value) {
		if ($key === 'array_options' && is_array($value)) {
			foreach ($cache[$elementtype] as $personalKey) {
				unset($payload[$key][$personalKey]);
			}
		} elseif (is_array($value)) {
			// List responses: each row carries its own array_options.
			$payload[$key] = aiStripPersonalExtrafields($db, $value, $elementtype);
		}
	}

	return $payload;
}

/**
 * Words of a text as the third party matcher compares them: runs of letters or
 * digits, lower-cased and without accents, with their byte offsets in the text.
 * "Anthropic Ireland, Limited" and "anthropic ireland limited" give the same words.
 *
 * @param	string	$text	Text to split
 * @return	array<int, array{0:string, 1:int, 2:int}>	Normalised word, start offset, end offset
 */
function aiNameWords($text)
{
	$out = array();
	$m = array();
	if (preg_match_all('/[\p{L}\p{N}]+/u', (string) $text, $m, PREG_OFFSET_CAPTURE)) {
		foreach ($m[0] as $w) {
			$norm = dol_strtolower(dol_string_unaccent((string) $w[0]));
			if (class_exists('Normalizer')) {
				// Accents dol_string_unaccent() does not know (Greek tonos, ...).
				$norm = (string) preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($norm, Normalizer::FORM_D));
			}
			$out[] = array($norm, (int) $w[1], (int) $w[1] + strlen((string) $w[0]));
		}
	}

	return $out;
}

/**
 * Nature of third party a text points at, from its own words: "supplier" when it
 * speaks of a supplier (or vendor), "customer" when it speaks of a customer, ''
 * when it says neither or both. Used only to narrow a list of candidates, never
 * to choose one.
 *
 * @param	string		$text	Text of the request
 * @param	Translate	$langs	Language of the user
 * @return	string				'supplier', 'customer' or ''
 */
function aiThirdpartyNatureHint($text, $langs)
{
	$langs->loadLangs(array('companies', 'bills'));
	$stems = array(
		'supplier' => array('supplier', 'vendor', $langs->transnoentitiesnoconv('Supplier')),
		'customer' => array('customer', $langs->transnoentitiesnoconv('Customer'))
	);
	$words = array_column(aiNameWords($text), 0);
	$found = array();
	foreach ($stems as $nature => $list) {
		foreach ($list as $kw) {
			$kww = aiNameWords((string) $kw);
			$kw = isset($kww[0]) ? $kww[0][0] : '';
			// Inflected forms ("προμηθευτή", "suppliers") share the start of the word.
			$stem = dol_substr($kw, 0, max(5, dol_strlen($kw) - 2));
			foreach ($words as $w) {
				if (dol_strlen($stem) >= 5 && strpos($w, $stem) === 0) {
					$found[$nature] = true;
					break 2;
				}
			}
		}
	}

	return count($found) === 1 ? (string) key($found) : '';
}

/**
 * Whether two words of a name are the same word: equal, or the same word with
 * a different ending ("solution" / "solutions")
 * one starts with the other, both have at least 4 letters, and they differ by
 * at most 2 letters.
 *
 * @param	string	$a	Normalised word (see aiNameWords())
 * @param	string	$b	Normalised word
 * @return	bool
 */
function aiNameWordsEqual($a, $b)
{
	if ($a === $b) {
		return true;
	}
	$la = dol_strlen($a);
	$lb = dol_strlen($b);
	if (min($la, $lb) < 4 || abs($la - $lb) > 2) {
		return false;
	}

	return ($la < $lb) ? (strpos($b, $a) === 0) : (strpos($a, $b) === 0);
}

/**
 * Whether the words of a phrase appear in a name one after the other, in the
 * same order each word compared with aiNameWordsEqual().
 *
 * @param	string[]	$phrase	Normalised words of the phrase
 * @param	string[]	$name	Normalised words of the name
 * @return	bool
 */
function aiNameWordsInSequence($phrase, $name)
{
	$lp = count($phrase);
	$ln = count($name);
	for ($j = 0; $j + $lp <= $ln; $j++) {
		$all = true;
		for ($k = 0; $k < $lp; $k++) {
			if (!aiNameWordsEqual($phrase[$k], $name[$j + $k])) {
				$all = false;
				break;
			}
		}
		if ($all) {
			return true;
		}
	}

	return false;
}

/**
 * Third parties named in a text, by the words of their name or trade name
 * (name_alias), in any order and not necessarily all of them: "Anthropic" names
 * "Anthropic Ireland, Limited", "Jensen LLC" and "Jensen Jon" name "Jon Jensen
 * LLC". Words may differ by their ending ("solution" / "solutions").
 *
 * Nothing is guessed here: a phrase is reported only when every word of it is
 * a word of the name, and every third party it fits is returned so the caller
 * can ask when there are several. A phrase that is a whole name keeps only the
 * third parties carrying that whole name. Keywords and legal forms (LLC, ΑΕ...)
 * never identify a third party on their own.
 *
 * @param	DoliDB			$db			Database handler
 * @param	User			$user		User the text comes from (visibility of candidates)
 * @param	string			$text		Text to scan
 * @param	string			$nature		'supplier' or 'customer' to narrow candidates when that leaves at least one, '' for all
 * @param	array<string>	$stopwords	Words never accepted alone as a partial name (translated keywords)
 * @param	int				$maxwords	Distinct words looked up, in order of appearance
 * @return	array<int, array{phrase:string, raw:string, start:int, end:int, exact:bool, first:bool, words:int, candidates:array<int, array{id:int, name:string, name_alias:string, client:int, fournisseur:int, town:string, visible:bool}>}>
 */
function aiFindThirdpartiesInText($db, $user, $text, $nature = '', $stopwords = array(), $maxwords = 80)
{
	$words = aiNameWords($text);
	if (empty($words)) {
		return array();
	}

	$stop = array();
	foreach ($stopwords as $sw) {
		foreach (aiNameWords((string) $sw) as $sww) {
			$stop[$sww[0]] = true;
		}
	}
	// Legal forms say nothing about which company is meant: never a match alone.
	$legal = array_flip(array('llc', 'ltd', 'limited', 'inc', 'corp', 'co', 'plc', 'gmbh', 'ag', 'sa', 'sas', 'sarl', 'srl', 'spa', 'bv', 'nv', 'pc', 'αε', 'ικε', 'επε', 'οε', 'εε', 'μον'));

	// Distinct words to look up: at least 3 letters, not a number. Keywords and
	// legal forms are looked up too, for a name made only of them ("Test Corp"),
	// which matches only when written in full.
	$lookup = array();
	foreach ($words as $w) {
		if (dol_strlen($w[0]) >= 3 && !ctype_digit($w[0])) {
			$lookup[$w[0]] = substr((string) $text, $w[1], $w[2] - $w[1]);
			if (count($lookup) >= $maxwords) {
				break;
			}
		}
	}
	if (empty($lookup)) {
		return array();
	}

	// A word anywhere in the name or the trade name: names are written in any
	// order ("Jon Jensen LLC", "Jensen Jon LLC") and said in any order too.
	$sql = "SELECT s.rowid, s.nom, s.name_alias, s.client, s.fournisseur, s.town";
	$sql .= " FROM ".$db->prefix()."societe as s";
	$sql .= " WHERE s.entity IN (".getEntity('societe').")";
	$sql .= " AND (1 = 0";
	foreach ($lookup as $norm => $raw) {
		// The word as written and normalised, and without its last two letters
		// for a long word, so "solutions" also finds "Solution ...".
		$forms = array($raw, $norm);
		if (dol_strlen($norm) >= 6) {
			$forms[] = dol_substr($norm, 0, dol_strlen($norm) - 2);
		}
		foreach (array_unique($forms) as $w) {
			$sql .= " OR s.nom LIKE '".$db->escape($db->escapeforlike($w))."%' OR s.name_alias LIKE '".$db->escape($db->escapeforlike($w))."%'";
		}
	}
	$sql .= ")";
	$sql .= " LIMIT 1000";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__FUNCTION__." ".$db->lasterror(), LOG_ERR);
		return array();
	}

	$companies = array();
	$wordlists = array();
	while ($obj = $db->fetch_object($resql)) {
		$id = (int) $obj->rowid;
		$companies[$id] = array('id' => $id, 'name' => (string) $obj->nom, 'name_alias' => (string) $obj->name_alias, 'client' => (int) $obj->client, 'fournisseur' => (int) $obj->fournisseur, 'town' => (string) $obj->town, 'visible' => false);
		foreach (array((string) $obj->nom, (string) $obj->name_alias) as $source) {
			$ws = array_column(aiNameWords($source), 0);
			if (!empty($ws)) {
				$wordlists[] = array($id, $ws);
			}
		}
	}
	$db->free($resql);
	if (empty($wordlists)) {
		return array();
	}

	// At each position, the longest run of words (at most ten) whose words all
	// belong to one name, in any order. A run without a word that identifies
	// (4 letters or more, not a keyword, not a legal form) must be a whole name.
	$matches = array();
	$count = count($words);
	$i = 0;
	while ($i < $count) {
		$hit = null;
		for ($len = min(10, $count - $i); $len >= 1; $len--) {
			$phrase = array_column(array_slice($words, $i, $len), 0);
			$key = implode(' ', $phrase);
			// A weak word (3 letters or less - "for", "the", "jon" - a keyword, a
			// legal form, a number) says little on its own: it may join a phrase
			// only in the order and place it has in the name, or in a whole name.
			// Otherwise "for SOLUTION" would pick the one name holding both
			// "solution" and "for" and hide every other company with "solution".
			$distinctive = false;
			$hasWeak = false;
			foreach ($phrase as $pw) {
				if (dol_strlen($pw) >= 4 && empty($stop[$pw]) && !isset($legal[$pw]) && !ctype_digit($pw)) {
					$distinctive = true;
				} else {
					$hasWeak = true;
				}
			}
			if (dol_strlen($phrase[0]) < 2 || dol_strlen($phrase[$len - 1]) < 2) {
				continue;
			}
			if ($len === 1 && dol_strlen($key) < 4) {
				continue;	// one short word alone would match half the names
			}
			$ids = array();
			$exactIds = array();
			$firstIds = array();
			foreach ($wordlists as $wl) {
				$id = $wl[0];
				$ws = $wl[1];
				if (count($ws) < $len) {
					continue;
				}
				// Each word of the phrase takes a different word of the name.
				$free = $ws;
				$strict = true;
				$same = true;
				foreach ($phrase as $pw) {
					$found = false;
					foreach ($free as $fk => $nw) {
						if (aiNameWordsEqual($pw, $nw)) {
							$strict = $strict && ($pw === $nw);
							unset($free[$fk]);
							$found = true;
							break;
						}
					}
					if (!$found) {
						$same = false;
						break;
					}
				}
				if (!$same) {
					continue;
				}
				$whole = ($strict && empty($free));
				if ($hasWeak && $len > 1 && !$whole && !aiNameWordsInSequence($phrase, $ws)) {
					continue;
				}
				$ids[$id] = true;
				if ($whole) {
					$exactIds[$id] = true;	// the whole name, as written (any order)
				}
				if (aiNameWordsEqual($phrase[0], $ws[0])) {
					$firstIds[$id] = true;	// starts like the name
				}
			}
			if (!$distinctive) {
				$ids = $exactIds;	// only keywords or legal forms: the whole name, or nothing
			}
			if (empty($ids)) {
				continue;
			}
			$hit = array($len, !empty($exactIds) ? array_keys($exactIds) : array_keys($ids), $key, !empty($exactIds), count($firstIds) === count($ids));
			break;
		}
		if ($hit === null) {
			$i++;
			continue;
		}
		$len = $hit[0];
		$ids = $hit[1];
		$key = $hit[2];
		$exact = $hit[3];
		$first = $hit[4];
		$start = $words[$i][1];
		$end = $words[$i + $len - 1][2];
		$cands = array();
		foreach ($ids as $id) {
			$cands[$id] = $companies[$id];
		}
		if ($nature === 'supplier' || $nature === 'customer') {
			$narrow = array_filter($cands,
				/**
				 * @param array{id:int, name:string, name_alias:string, client:int, fournisseur:int, town:string, visible:bool} $c Candidate
				 * @return bool
				 */
				function ($c) use ($nature) {
					return $nature === 'supplier' ? ($c['fournisseur'] == 1) : in_array($c['client'], array(1, 2, 3));
				}
			);
			if (!empty($narrow)) {
				$cands = $narrow;
			}
		}
		$matches[] = array('phrase' => $key, 'raw' => substr((string) $text, $start, $end - $start), 'start' => $start, 'end' => $end, 'exact' => $exact, 'first' => $first, 'words' => $len, 'candidates' => $cands);
		$i += $len;
	}

	// Visibility: a user without the right to read third parties sees none, a
	// user restricted to his own customers sees only those.
	if (!empty($matches) && $user->hasRight('societe', 'lire')) {
		$allIds = array();
		foreach ($matches as $mt) {
			$allIds = array_merge($allIds, array_keys($mt['candidates']));
		}
		$seen = array();
		if ($user->hasRight('societe', 'client', 'voir')) {
			$seen = array_flip($allIds);
		} elseif (!empty($allIds)) {
			$sql = "SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc";
			$sql .= " WHERE sc.fk_user = ".((int) $user->id)." AND sc.fk_soc IN (".$db->sanitize(implode(',', array_map('intval', $allIds))).")";
			$resql = $db->query($sql);
			while ($resql && ($obj = $db->fetch_object($resql))) {
				$seen[(int) $obj->fk_soc] = true;
			}
		}
		foreach ($matches as $mi => $mt) {
			foreach ($mt['candidates'] as $id => $c) {
				$matches[$mi]['candidates'][$id]['visible'] = isset($seen[$id]);
			}
		}
	}

	return $matches;
}

/**
 * Set aside the documents a chat message carries, so what is done to the request
 * (third parties resolved to their ids) is never done to the document itself.
 * The chat wraps each attached document between the DocContextIntro and
 * DocContextOutro texts, in the language of the user: they are matched in that
 * language and in English.
 *
 * @param	string		$text	Message as received
 * @param	Translate	$langs	Language of the user
 * @return	array{text:string, blocks:array<string,string>}	The message with a placeholder per document, and the documents by placeholder
 */
function aiExtractDocumentBlocks($text, $langs)
{
	$out = array('text' => (string) $text, 'blocks' => array());
	$intros = array_unique(array($langs->transnoentitiesnoconv('DocContextIntro'), 'Document Content:'));
	$outros = array_unique(array($langs->transnoentitiesnoconv('DocContextOutro'), 'End of document'));
	$introRe = array();
	foreach ($intros as $v) {
		$introRe[] = preg_quote((string) $v, '/');
	}
	$outroRe = array();
	foreach ($outros as $v) {
		$outroRe[] = preg_quote((string) $v, '/');
	}
	$introRe = implode('|', $introRe);
	$outroRe = implode('|', $outroRe);
	$m = array();
	if (!preg_match_all('/(?:'.$introRe.')\s.*?---\s*(?:'.$outroRe.')\s*---/su', $out['text'], $m)) {
		return $out;
	}
	foreach ($m[0] as $i => $block) {
		$mark = "\x02DOC".$i."\x02";
		$pos = strpos($out['text'], $block);
		if ($pos === false) {
			continue;
		}
		$out['text'] = substr($out['text'], 0, $pos).$mark.substr($out['text'], $pos + strlen($block));
		$out['blocks'][$mark] = $block;
	}

	return $out;
}

/**
 * Put back, unchanged, the documents set aside by aiExtractDocumentBlocks().
 *
 * @param	string					$text	Message with placeholders
 * @param	array<string,string>	$blocks	Documents by placeholder
 * @return	string							Message with its documents
 */
function aiRestoreDocumentBlocks($text, array $blocks)
{
	return empty($blocks) ? (string) $text : strtr((string) $text, $blocks);
}

/**
 * Every form of the third party names found in a text or carried by a tool
 * result, to mask with PrivacyGuard::maskNames(): the words as written, the
 * names and trade names of the matching third parties, and the values of the
 * name keys of a result ("name", "nom", "name_alias", "socname", ...).
 *
 * @param	DoliDB			$db			Database handler
 * @param	User			$user		User
 * @param	string			$text		Text that will be sent
 * @param	array<string>	$stopwords	Translated keywords never accepted alone
 * @param	mixed			$data		Decoded tool result the text was built from, or null
 * @return	array<string>				Names to mask
 */
function aiThirdpartyNamesToMask($db, $user, $text, $stopwords = array(), $data = null)
{
	$names = array();
	foreach (aiFindThirdpartiesInText($db, $user, $text, '', $stopwords) as $mt) {
		$names[] = $mt['raw'];
		foreach ($mt['candidates'] as $c) {
			$names[] = $c['name'];
			$names[] = $c['name_alias'];
		}
	}
	if (is_array($data)) {
		$keys = array('name' => true, 'nom' => true, 'name_alias' => true, 'socname' => true, 'thirdparty_name' => true, 'company' => true);
		array_walk_recursive($data,
			/**
			 * @param mixed      $value Value
			 * @param int|string $key   Key
			 * @return void
			 */
			function ($value, $key) use (&$names, $keys) {
				if (is_string($key) && isset($keys[$key]) && is_string($value)) {
					$names[] = $value;
				}
			}
		);
	}

	return array_values(array_unique(array_filter($names,
		/**
		 * @param string $n Name
		 * @return bool
		 */
		function ($n) {
			return $n !== '';
		}
	)));
}

/**
 * Unit id from the word a user used for it: code, short label or label, in the
 * user's language, singular or plural ("piece", "pieces", "pcs").
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$name	Unit as written
 * @return	int				Rowid of the unit, 0 when none or several match
 */
function aiUnitIdFromName($db, $name)
{
	global $langs;
	static $unitNames = null;

	$want = dol_strtolower(trim((string) $name));
	if ($want === '') {
		return 0;
	}
	if (is_numeric($want)) {
		return (int) $want;
	}
	if ($unitNames === null) {
		// Read the dictionary once per request, not once per line.
		$langs->load('products');
		$unitNames = array();
		$resql = $db->query("SELECT rowid, code, label, short_label FROM ".$db->prefix()."c_units WHERE active = 1 LIMIT 500");
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$names = array(dol_strtolower((string) $obj->code), dol_strtolower((string) $obj->short_label), dol_strtolower((string) $obj->label), dol_strtolower($langs->transnoentitiesnoconv((string) $obj->label)));
			if ($obj->code === 'P') {
				$names[] = 'pc';
				$names[] = 'pcs';
			}
			$unitNames[(int) $obj->rowid] = $names;
		}
	}
	$forms = array_unique(array($want, (string) preg_replace('/s$/', '', $want), (string) preg_replace('/es$/', '', $want)));
	$ids = array();
	foreach ($unitNames as $rowid => $names) {
		if (array_intersect($forms, $names)) {
			$ids[$rowid] = true;
		}
	}

	return count($ids) === 1 ? (int) key($ids) : 0;
}

/**
 * Read a one-line document command of the chat palette, e.g.
 * "AI SOLUTION 4 pieces popularpt 10; 2 widget" or, on a card, "4 popularpt 10".
 *
 * Everything before the first number is the third party (empty = the one of
 * the page). Then one line per group, groups separated by ";" or by ", "
 * before a number: quantity, an optional unit ("pieces", "kg"), the product
 * (ref or label, several words allowed), an optional unit price. Decimals may
 * use a dot or a comma ("10,50"). "ref:XYZ" anywhere gives the supplier's own
 * document number.
 *
 * With a user, lines written one after the other without ";" ("4 pieces
 * popularpt 2 pieces widget") are told apart too, but only when the words do
 * not name a product as a whole and each part names one.
 *
 * @param	DoliDB		$db		Database handler (units dictionary, products)
 * @param	string		$text	Command text, without the command name
 * @param	User|null	$user	User the products are searched for, null to split on ";" only
 * @param	string		$side	'sell' (customer documents) or 'buy' (supplier documents)
 * @return	array{name:string, ref:string, lines:array<int, array<string, mixed>>, error:string}
 */
function aiParseDocumentCommand($db, $text, $user = null, $side = 'sell')
{
	$out = array('name' => '', 'ref' => '', 'lines' => array(), 'error' => '');
	$text = trim((string) $text);
	$m = array();
	if (preg_match('/(?:^|\s)ref:(\S+)/i', $text, $m)) {
		$out['ref'] = $m[1];
		$text = trim((string) preg_replace('/(?:^|\s)ref:\S+/i', ' ', $text));
	}
	// A product in quotes ("23", "Blue widget", as the suggestions write a ref
	// that is a number or holds spaces) is one product: never a quantity, a
	// price or two words.
	$asName = array();
	$asProduct = array();
	if (preg_match_all('/"([^"]+)"/', $text, $m) > 0) {
		foreach ($m[0] as $i => $whole) {
			$mark = "\x01".$i."\x01";
			$text = str_replace($whole, $mark, $text);
			$asName[$mark] = trim($m[1][$i]);
			$asProduct[$mark] = '"'.trim($m[1][$i]).'"';
		}
	}
	$num = '\d+(?:[.,]\d+)?';
	if (!preg_match('/(?:^|\s)('.$num.')(?=\s|$)/', $text, $m, PREG_OFFSET_CAPTURE)) {
		$out['name'] = strtr($text, $asName);
		$out['error'] = 'nolines';
		return $out;
	}
	$start = (int) $m[1][1];
	$out['name'] = trim(strtr(substr($text, 0, $start), $asName));
	$rest = substr($text, $start);
	foreach (preg_split('/\s*;\s*|,\s+(?=\d)/', $rest) ?: array() as $group) {
		$tokens = preg_split('/\s+/', trim((string) $group), -1, PREG_SPLIT_NO_EMPTY) ?: array();
		foreach (aiParseDocumentGroup($db, $tokens, $asProduct, $user, $side) as $line) {
			$out['lines'][] = $line;
		}
	}
	if (empty($out['lines'])) {
		$out['error'] = 'nolines';
	}

	return $out;
}

/**
 * Lines of one group of a document command: quantity, optional unit, product,
 * optional unit price. Several lines written without ";" are split here when
 * a user is given (see aiParseDocumentCommand()).
 *
 * @param	DoliDB					$db			Database handler
 * @param	string[]				$tokens		Words of the group
 * @param	array<string, string>	$asProduct	Quoted products set aside: mark => "name"
 * @param	User|null				$user		User the products are searched for, null to never split
 * @param	string					$side		'sell' or 'buy'
 * @return	array<int, array<string, mixed>>	Lines, none when the group is not a line
 */
function aiParseDocumentGroup($db, array $tokens, array $asProduct, $user, $side)
{
	$num = '/^\d+(?:[.,]\d+)?$/';
	if (empty($tokens) || !preg_match($num, $tokens[0])) {
		return array();
	}
	$line = array('qty' => (float) str_replace(',', '.', array_shift($tokens)));
	if (count($tokens) >= 2 && preg_match($num, (string) end($tokens))) {
		$line['subprice'] = (float) str_replace(',', '.', (string) array_pop($tokens));
	}
	if (count($tokens) >= 2 && aiUnitIdFromName($db, $tokens[0]) > 0) {
		$line['unit'] = array_shift($tokens);
	}
	if (empty($tokens)) {
		return array();
	}
	$line['product_ref'] = strtr(implode(' ', $tokens), $asProduct);

	// "4 popularpt 2 pieces widget": a number followed by a word, after the
	// product, may start the next line. Only when the words are no product as
	// a whole ("Widget 2 XL" stays one) and every part is one.
	if ($user !== null && count($tokens) >= 3 && !aiDocumentProductExists($db, $user, $line['product_ref'], $side)) {
		$n = count($tokens);
		for ($i = 1; $i < $n - 1; $i++) {
			if (!preg_match($num, $tokens[$i]) || preg_match($num, $tokens[$i + 1])) {
				continue;
			}
			$left = array_slice($tokens, 0, $i);
			$first = $line;
			unset($first['subprice']);
			if (count($left) >= 2 && preg_match($num, (string) end($left))) {
				$first['subprice'] = (float) str_replace(',', '.', (string) array_pop($left));
			}
			$first['product_ref'] = strtr(implode(' ', $left), $asProduct);
			if (!aiDocumentProductExists($db, $user, $first['product_ref'], $side)) {
				continue;
			}
			$right = array_slice($tokens, $i);
			if (isset($line['subprice'])) {
				$right[] = (string) $line['subprice'];	// the price at the end belongs to the last line
			}
			$more = aiParseDocumentGroup($db, $right, $asProduct, $user, $side);
			$allFound = !empty($more);
			foreach ($more as $next) {
				if (!aiDocumentProductExists($db, $user, (string) $next['product_ref'], $side)) {
					$allFound = false;
					break;
				}
			}
			if ($allFound) {
				return array_merge(array($first), $more);
			}
		}
	}

	return array($line);
}

/**
 * Whether the words of a command line name at least one product the user may
 * put on that kind of document.
 *
 * @param	DoliDB	$db		Database handler
 * @param	User	$user	User
 * @param	string	$typed	Product as typed ("#" and quotes allowed)
 * @param	string	$side	'sell' or 'buy'
 * @return	bool
 */
function aiDocumentProductExists($db, $user, $typed, $side)
{
	$search = trim(str_replace('"', ' ', ltrim((string) $typed, '#')));

	return $search !== '' && !empty(aiFindProducts($db, $user, $search, $side, 1));
}

/**
 * Products of the catalogue matching what a user typed: every word must be in
 * the ref or the label, in any order. A product whose ref or label is exactly
 * the text comes first. Only products the user may read, on sale (or on
 * purchase for a supplier document).
 *
 * @param	DoliDB	$db			Database handler
 * @param	User	$user		User
 * @param	string	$text		What was typed
 * @param	string	$side		'sell' (customer documents) or 'buy' (supplier documents)
 * @param	int		$limit		Rows to return
 * @return	array<int, array{id:int, ref:string, label:string, price:float, fk_unit:int, stock:float, exact:bool}>
 */
function aiFindProducts($db, $user, $text, $side = 'sell', $limit = 10)
{
	$types = array();
	if ($user->hasRight('produit', 'lire')) {
		$types[] = 0;
	}
	if ($user->hasRight('service', 'lire')) {
		$types[] = 1;
	}
	$words = preg_split('/\s+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) ?: array();
	if (empty($types) || empty($words)) {
		return array();
	}
	$sql = "SELECT p.rowid, p.ref, p.label, p.price, p.fk_unit, p.stock";
	$sql .= " FROM ".$db->prefix()."product as p";
	$sql .= " WHERE p.entity IN (".getEntity('product').")";
	$sql .= " AND p.fk_product_type IN (".$db->sanitize(implode(',', $types)).")";
	$sql .= ($side === 'buy') ? " AND p.tobuy = 1" : " AND p.tosell = 1";
	foreach (array_slice($words, 0, 6) as $w) {
		$like = $db->escape($db->escapeforlike($w));
		$sql .= " AND (p.ref LIKE '%".$like."%' OR p.label LIKE '%".$like."%')";
	}
	$sql .= " ORDER BY p.ref";
	$sql .= " LIMIT 200";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
		return array();
	}
	$want = dol_strtolower(trim((string) $text));
	$exact = array();
	$other = array();
	while ($obj = $db->fetch_object($resql)) {
		$row = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label, 'price' => (float) $obj->price, 'fk_unit' => (int) $obj->fk_unit, 'stock' => (float) $obj->stock, 'exact' => false);
		if (dol_strtolower($row['ref']) === $want || dol_strtolower($row['label']) === $want) {
			$row['exact'] = true;
			$exact[] = $row;
		} else {
			$other[] = $row;
		}
	}
	$db->free($resql);

	return array_slice(array_merge($exact, $other), 0, $limit);
}

/**
 * Products of a third party's latest documents, newest first: what is most
 * likely to be sold (or bought) again.
 *
 * @param	DoliDB	$db			Database handler
 * @param	User	$user		User
 * @param	int		$socid		Third party
 * @param	string	$side		'sell' (customer invoices) or 'buy' (supplier invoices)
 * @param	int		$limit		Rows to return
 * @return	array<int, array{id:int, ref:string, label:string, price:float, fk_unit:int, stock:float, exact:bool}>
 */
function aiRecentProducts($db, $user, $socid, $side = 'sell', $limit = 8)
{
	if ($socid <= 0 || !$user->hasRight($side === 'buy' ? 'fournisseur' : 'facture', $side === 'buy' ? 'facture' : 'lire', $side === 'buy' ? 'lire' : '')
		|| (!$user->hasRight('produit', 'lire') && !$user->hasRight('service', 'lire'))) {
		return array();
	}
	// What a third party bought is only told to a user who may see that third
	// party: same check as the REST API (sales representative, external user).
	if (!checkUserAccessToObject($user, array('societe'), (int) $socid, '', '', 'fk_soc', 'rowid')) {
		return array();
	}
	$doc = ($side === 'buy') ? 'facture_fourn' : 'facture';
	$det = ($side === 'buy') ? 'facture_fourn_det' : 'facturedet';
	$link = ($side === 'buy') ? 'fk_facture_fourn' : 'fk_facture';
	$sql = "SELECT p.rowid, p.ref, p.label, p.price, p.fk_unit, p.stock, MAX(f.rowid) as lastdoc";
	$sql .= " FROM ".$db->prefix().$db->sanitize($det)." as d";
	$sql .= " INNER JOIN ".$db->prefix().$db->sanitize($doc)." as f ON f.rowid = d.".$db->sanitize($link);
	$sql .= " INNER JOIN ".$db->prefix()."product as p ON p.rowid = d.fk_product";
	$sql .= " WHERE f.fk_soc = ".((int) $socid);
	$sql .= " AND f.entity IN (".getEntity($side === 'buy' ? 'supplier_invoice' : 'invoice').")";
	$sql .= ($side === 'buy') ? " AND p.tobuy = 1" : " AND p.tosell = 1";
	$sql .= " GROUP BY p.rowid, p.ref, p.label, p.price, p.fk_unit, p.stock";
	$sql .= " ORDER BY lastdoc DESC";
	$sql .= " LIMIT ".((int) $limit);
	$resql = $db->query($sql);
	$out = array();
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[] = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label, 'price' => (float) $obj->price, 'fk_unit' => (int) $obj->fk_unit, 'stock' => (float) $obj->stock, 'exact' => false);
	}

	return $out;
}

/**
 * Plain name of a tool for the palette of the chat: "Get invoice" rather than
 * api_invoices_get. A bridge tool is named from what it does (list, get,
 * create...) and the record it works on, in the user's language when Dolibarr
 * has a word for that record; any other tool from its own name.
 *
 * @param	Translate							$langs	Languages, in the user's language
 * @param	string								$name	Tool name
 * @param	array{endpoint:string,method:string,suffix:string,label:string}|null	$route	Route of a bridge tool, null for another tool
 * @return	string									Plain name
 */
function aiPaletteToolTitle($langs, $name, $route)
{
	if (empty($route)) {
		return dol_ucfirst(str_replace('_', ' ', (string) $name));
	}

	// The word Dolibarr already translates for the record: lang file, one, several.
	$nouns = array(
		'invoices' => array('bills', 'Invoice', 'Invoices'),
		'supplier_invoices' => array('bills', 'SupplierInvoice', 'BillsSuppliers'),
		'orders' => array('orders', 'Order', 'Orders'),
		'supplier_orders' => array('orders', 'SupplierOrder', 'SuppliersOrders'),
		'proposals' => array('propal', 'Proposal', 'Proposals'),
		'thirdparties' => array('companies', 'ThirdParty', 'ThirdParties'),
		'products' => array('products', 'Product', 'Products'),
		'projects' => array('main', 'Project', 'Projects'),
		'project_tasks' => array('projects', 'Task', 'Tasks'),
		'tickets' => array('ticket', 'Ticket', 'Tickets'),
		'warehouses' => array('stocks', 'Warehouse', 'Warehouses'),
		'stockmovements' => array('stocks', 'StockMovement', 'StockMovements'),
		'categories' => array('main', 'Category', 'Categories'),
		'interventions' => array('interventions', 'Intervention', 'Interventions'),
		'contracts' => array('contracts', 'Contract', 'Contracts'),
		'shipments' => array('sendings', 'Shipment', 'Shipments'),
		'receptions' => array('receptions', 'Reception', 'Receptions'),
		'members' => array('members', 'Member', 'Members'),
		'expensereports' => array('main', 'ExpenseReport', 'ExpenseReports'),
		'bankaccounts' => array('banks', 'BankAccount', 'BankAccounts'),
		'donations' => array('donations', 'Donation', 'Donations'),
		'agendaevents' => array('main', 'Event', 'Events'),
		'holidays' => array('holiday', 'Holiday', 'Holidays'),
		'users' => array('main', 'User', 'Users'),
		'supplier_proposals' => array('supplier_proposal', 'SupplierProposalShort', 'SupplierProposalsShort'),
		'boms' => array('mrp', 'BillOfMaterials', 'Bom'),
		'mos' => array('mrp', 'ManufacturingOrder', 'MOs'),
		'workstations' => array('mrp', 'Workstation', 'Workstations'),
		'productlots' => array('productbatch', 'Batch', ''),
		'memberstypes' => array('members', 'MemberType', 'MembersTypes'),
		'subscriptions' => array('members', 'Subscription', 'Subscriptions'),
		'partnerships' => array('partnership', 'Partnership', 'Partnerships'),
		'multicurrencies' => array('main', 'Currency', ''),
		'socialcontributions' => array('compta', 'SocialContribution', 'SocialContributions'),
		'vatpayments' => array('compta', 'VATDeclaration', 'VATDeclarations'),
		'variouspayments' => array('banks', 'VariousPayment', 'VariousPayments')
	);
	$endpoint = (string) $route['endpoint'];
	// Otherwise the label of the whitelist entry, without its explanation in brackets.
	$several = trim((string) preg_replace('/\s*\(.*\)\s*$/', '', (string) $route['label']));
	$several = ($several !== '') ? $several : str_replace('_', ' ', $endpoint);
	$one = (string) preg_replace(array('/ies$/', '/(?<!s)s$/'), array('y', ''), $several);
	if (isset($nouns[$endpoint])) {
		$langs->load($nouns[$endpoint][0]);
		$one = $langs->transnoentitiesnoconv($nouns[$endpoint][1]);
		if ($nouns[$endpoint][2] !== '') {
			$several = $langs->transnoentitiesnoconv($nouns[$endpoint][2]);
		}
	}
	$one = dol_strtolower($one);
	$several = dol_strtolower($several);

	$verbs = array(
		'list' => array('AIToolTitleList', $several),
		'get' => array('AIToolTitleGet', $one),
		'get_by_ref' => array('AIToolTitleGetByRef', $one),
		'get_by_email' => array('AIToolTitleGetByEmail', $one),
		'get_by_barcode' => array('AIToolTitleGetByBarcode', $one),
		'get_by_code' => array('AIToolTitleGetByCode', $one),
		'get_by_track_id' => array('AIToolTitleGetByTrackId', $one),
		'get_by_thirdparty' => array('AIToolTitleGetByThirdparty', $one),
		'create' => array('AIToolTitleCreate', $one),
		'update' => array('AIToolTitleUpdate', $one),
		'delete' => array('AIToolTitleDelete', $one),
		'validate' => array('AIToolTitleValidate', $one),
		'payment_create' => array('AIToolTitleAddPayment', $one),
		'add_line' => array('AIToolTitleAddLine', $one)
	);
	$langs->load('other');
	$suffix = (string) $route['suffix'];
	if (isset($verbs[$suffix])) {
		return dol_ucfirst($langs->transnoentitiesnoconv($verbs[$suffix][0], $verbs[$suffix][1]));
	}

	// Anything else ("payments_list", "lines"...): the record, then what is read,
	// in the user's language when Dolibarr has the word.
	$what = (string) preg_replace(array('/_list$/', '/^get_/'), '', $suffix);
	$words = array(
		'contacts' => array('companies', 'Contacts'),
		'payments' => array('bills', 'Payments'),
		'lines' => array('withdrawals', 'Lines'),
		'categories' => array('main', 'Categories'),
		'supplier_categories' => array('categories', 'SuppliersCategoriesShort'),
		'stock' => array('stocks', 'Stock'),
		'timespent' => array('projects', 'TimeSpent'),
		'discounts' => array('bills', 'Discounts'),
		'sales_representatives' => array('commercial', 'SalesRepresentatives'),
		'shipments' => array('sendings', 'Shipments'),
		'subscriptions' => array('members', 'Subscriptions')
	);
	if (isset($words[$what])) {
		$langs->load($words[$what][0]);
		$what = dol_strtolower($langs->transnoentitiesnoconv($words[$what][1]));
	} else {
		$what = str_replace('_', ' ', $what);
	}

	return dol_ucfirst($langs->transnoentitiesnoconv('AIToolTitleOther', $one, $what));
}

/**
 * Description of a tool for the palette: without the sentence every generated
 * bridge tool repeats, which says nothing to the person choosing.
 *
 * @param	string	$description	Description the model gets
 * @return	string					Description to show
 */
function aiPaletteToolDescription($description)
{
	$text = (string) preg_replace('/\s*through the Dolibarr REST API \(auto-generated tool\)\.?/i', '', (string) $description);

	return trim((string) preg_replace('/\s{2,}/', ' ', $text));
}

/**
 * Compresses tool schema by removing optional parameters with defaults
 * and stripping descriptions, relying on LLM inference of variable names.
 *
 * @param array<int, array<string, mixed>> $tools Array of tool definitions.
 * @param bool $isLargeSchema True if compression is needed.
 * @return array<int, array<string, mixed>>
 */
function cleanToolSchemaForLLM(array $tools, bool $isLargeSchema = false)
{
	$cleaned = [];

	foreach ($tools as $tool) {
		// Tool descriptions are how the LLM selects the right tool -- never truncate
		// them, even when the schema is large. Truncating to 3 words ("Create documents
		// other", "Add a single") breaks tool selection. If the schema really is too
		// big for the chosen model, the right answer is to filter the toolset before
		// it reaches the LLM (which is what filterToolsByObjects() and filterToolsProfessional()
		// already do upstream of this function), not to mutilate each tool's description.
		// Parameter-level compression (stripping defaults, descriptions of optional
		// fields, etc.) remains gated on $isLargeSchema below.
		$desc = $tool['description'];

		// Get parameters
		$toolParams = $tool['parameters'] ?? $tool['inputSchema'] ?? [];
		// requestState is set by the chat after the user confirmed a write, never by the model.
		// The properties of a tool without parameter may be an empty object (encoded as {} in JSON) instead of an array.
		if (isset($toolParams['properties']) && is_array($toolParams['properties'])) {
			unset($toolParams['properties']['requestState']);
		}

		if ($isLargeSchema && isset($toolParams['properties']) && is_array($toolParams['properties'])) {
			$requiredList = $toolParams['required'] ?? [];
			$newProperties = [];

			foreach ($toolParams['properties'] as $propKey => $propData) {
				$isRequired = in_array($propKey, $requiredList);

				// -----------------------------------------------------------
				// Remove Optional Parameters with Defaults
				// -----------------------------------------------------------
				// If a parameter is optional and has a default value defined in
				// the schema, we assume the backend will handle it. We remove it
				// from the prompt entirely. This saves massive amounts of tokens
				// on list/search functions (limit, sortorder, sqlfilters, etc).
				// -----------------------------------------------------------
				// Paging, sort and filter params of list tools are kept (without description): without them,
				// the model can't answer "the last 5 ..." or filter a list, and gets the 25 first records.
				// count is kept so a "how many ..." question is answered without loading the records.
				// subdir, search and recursive are kept so the file tools can list another directory than the root.
				if (!$isRequired && isset($propData['default']) && !in_array($propKey, array('limit', 'sortfield', 'sortorder', 'sqlfilters', 'count', 'subdir', 'search', 'recursive'))) {
					continue;
				}

				// Remove 'type' for string (LLM default), Keep others (int/bool/arr)
				if (isset($propData['type']) && $propData['type'] === 'string') {
					unset($propData['type']);
				}

				// Handle Descriptions
				// Remove descriptions entirely. Rely on the key name (e.g. 'email', 'qty').
				// Exception: Keep 1 word if it's a required parameter with a confusing name.
				if (isset($propData['description'])) {
					unset($propData['description']);
					// If we want to keep a tiny hint for required params, uncomment below:
					// if ($isRequired) {
					//     $propData['description'] = explode(' ', trim($propData['description']))[0];
					// }
				}

				// Collapse Complex Objects
				// If a parameter is a deep object (like a complex filter), replace the
				// recursive properties definition with a generic string to save tokens.
				if (isset($propData['type']) && $propData['type'] === 'object' && isset($propData['properties'])) {
					unset($propData['properties']);
					unset($propData['required']);
					$propData['description'] = "JSON object"; // Minimal hint
				}

				$newProperties[$propKey] = $propData;
			}

			$toolParams['properties'] = $newProperties;

			// Clean up root metadata
			unset($toolParams['type']);
			unset($toolParams['additionalProperties']);
		}

		$cleaned[] = [
			'name' => $tool['name'],
			'description' => $desc,
			'parameters' => $toolParams
		];
	}

	return $cleaned;
}

/**
 * Return a turn of the AI assistant history as sent to the model
 *
 * @param	string	$text	Text of the turn as stored, "[api_x_create result] {...}" for the result of a tool
 * @return	string
 */
function aiHistoryTurnForModel(string $text): string
{
	// A small model copies "[api_x result] {...}" as its own answer instead of calling the tool.
	return (string) preg_replace('/^\[([^\]\s]+) result\] */m', 'Done: $1 returned ', $text);
}

/**
 * Words naming the objects of the AI assistant tools, from the 'vocabulary' each tool carries (the 'langs', 'keys', 'synonyms', 'combines', 'element', 'fields' and 'label' of its ToolApiBridge::$enrichments entry)
 *
 * @param	array<int,array<string,mixed>>	$tools	Tools
 * @return	array<string,array{langs?:string[],keys?:string[],synonyms?:string[],combines?:array<string,string[]>,element?:string,fields?:array{keys?:string[],synonyms?:string[]},label?:string}>	Words by object
 */
function getAiToolsVocabulary(array $tools): array
{
	$vocabulary = array();
	foreach ($tools as $tool) {
		$vocabulary += (array) ($tool['vocabulary'] ?? array());
	}

	return $vocabulary;
}

/**
 * Return the en_US translator used to match the English words a user types on any install
 *
 * @param	string[]	$langfiles	Language files to load
 * @return	Translate
 */
function getAiTranslatorEnUs(array $langfiles): Translate
{
	global $conf;

	static $langsEnUs = null;
	if ($langsEnUs === null) {
		$langsEnUs = new Translate('', $conf);
		$langsEnUs->setDefaultLang('en_US');
	}
	$langsEnUs->loadLangs($langfiles);

	return $langsEnUs;
}

/**
 * Return the words to look for in a query of the AI assistant: translation keys in the language of the user and in en_US, and synonyms
 *
 * @param	string[]	$keys		Translation keys
 * @param	string[]	$synonyms	Words matched as they are
 * @param	Translate	$langs		Language of the user
 * @param	Translate	$langsEnUs	Translator en_US (getAiTranslatorEnUs())
 * @param	bool		$isLatin	True to return the words lowercase and without accents
 * @return	string[]
 */
function getAiQueryKeywords(array $keys, array $synonyms, Translate $langs, Translate $langsEnUs, bool $isLatin): array
{
	$keywords = array();
	foreach ($keys as $key) {
		foreach (array($langs->transnoentities($key), $langsEnUs->transnoentities($key)) as $trans) {
			// An untranslated composite key ('BillStatusUnpaid') is not a word of the user; a plain word equal to its key ('Customer') is.
			if ($trans !== '' && !($trans === $key && preg_match('/[A-Z]/', dol_substr($key, 1, 200)))) {
				$keywords[] = $trans;
			}
		}
	}
	$keywords = array_merge($keywords, $synonyms);
	if ($isLatin) {
		$keywords = array_map(static function (string $word): string {
			return strtolower(dol_string_unaccent($word));
		}, $keywords);
	}

	return array_values(array_unique(array_filter($keywords, static function (string $word): bool {
		return $word !== '';
	})));
}

/**
 * Return whether a query names one of the words
 *
 * @param	string		$searchQuery	Query, lowercase and without accents
 * @param	string[]	$words			Words, lowercase and without accents (getAiQueryKeywords())
 * @return	bool	True if the search query names one of the words
 */
function aiQueryNamesOneOf(string $searchQuery, array $words): bool
{
	foreach ($words as $word) {
		// Each word may be singular or plural ("leave" for "Leaves", "parties" for "party"); "don" must not match "don't".
		$pattern = implode('\s+', array_map(static function (string $part): string {
			return preg_replace('/y$/', '(?:y|ies)', preg_quote(preg_replace('/(?<=\w\w)s$/', '', $part), '/')).'s?';
		}, preg_split('/\s+/', $word)));
		if (preg_match('/\b'.$pattern.'\b(?![\'’]t\b)/u', $searchQuery)) {
			return true;
		}
	}

	return false;
}

/**
 * Load the language files of the words naming the objects of the AI assistant tools, for the user and in en_US
 *
 * @param	array<string,array<string,mixed>>	$vocabularies	Words by object (getAiToolsVocabulary())
 * @param	Translate							$langs			Language of the user
 * @return	Translate											Translator en_US
 */
function aiLoadVocabularyLangs(array $vocabularies, Translate $langs): Translate
{
	$langfiles = array('main');
	foreach ($vocabularies as $vocabulary) {
		$langfiles = array_merge($langfiles, (array) ($vocabulary['langs'] ?? array()));
	}
	$langfiles = array_values(array_unique($langfiles));
	$langs->loadLangs($langfiles);

	return getAiTranslatorEnUs($langfiles);
}

/**
 * Return the objects of the AI assistant tools named in a query written in a Latin script
 *
 * @param	string							$query	Query of the user
 * @param	Translate						$langs	Language of the user
 * @param	array<int,array<string,mixed>>	$tools	Tools, with the words naming their objects
 * @return	string[]								Objects named in the query
 */
function classifyQueryObjects(string $query, Translate $langs, array $tools): array
{
	$vocabularies = getAiToolsVocabulary($tools);
	$langsEnUs = aiLoadVocabularyLangs($vocabularies, $langs);

	$searchQuery = strtolower(dol_string_unaccent($query));
	$objects = array();
	foreach ($vocabularies as $object => $vocabulary) {
		if (aiQueryNamesOneOf($searchQuery, getAiQueryKeywords((array) ($vocabulary['keys'] ?? array()), (array) ($vocabulary['synonyms'] ?? array()), $langs, $langsEnUs, true))) {
			$objects[] = $object;
		}
	}
	// Under privacy guard level 2, the name of a third party became socid:N.
	if (isset($vocabularies['thirdparties']) && !in_array('thirdparties', $objects, true) && preg_match('/\bsocid:\d+/', $searchQuery)) {
		$objects[] = 'thirdparties';
	}
	foreach ($vocabularies as $object => $vocabulary) {
		foreach ((array) ($vocabulary['combines'] ?? array()) as $named => $keys) {
			if (!in_array($object, $objects, true) && in_array($named, $objects, true) && aiQueryNamesOneOf($searchQuery, getAiQueryKeywords((array) $keys, array(), $langs, $langsEnUs, true))) {
				$objects[] = $object;
			}
		}
	}

	return $objects;
}

/**
 * Return the objects of the past turns of a conversation with the AI assistant: the object of the tool whose result an answer is,
 * and the objects named in a question
 *
 * @param	array<int,array{role:string,text:string}>	$turns	Past turns (aiChatHistoryTurns())
 * @param	Translate						$langs	Language of the user
 * @param	array<int,array<string,mixed>>	$tools	Tools the user may use, with the words naming their objects
 * @return	string[]								Objects of the past turns
 */
function aiHistoryObjects(array $turns, Translate $langs, array $tools): array
{
	$knownObjects = array_keys(getAiToolsVocabulary($tools));
	$objectsByTool = array();
	foreach ($tools as $tool) {
		if (empty($tool['name'])) {
			continue;
		}
		$objectsByTool[(string) $tool['name']] = array_values((array) ($tool['objects'] ?? array()));
	}

	$objects = array();
	foreach ($turns as $turn) {
		if ($turn['role'] === 'assistant') {
			// The chat saves an answer as "[<tool name> result] <json>", one line per result on a followup; a tool of several objects tells nothing.
			preg_match_all('/^\[([a-z0-9_]+) result\]/m', $turn['text'], $matches);
			foreach ($matches[1] as $toolName) {
				if (count($objectsByTool[$toolName] ?? array()) === 1) {
					$objects = array_merge($objects, array_intersect($objectsByTool[$toolName], $knownObjects));
				}
			}
		} else {
			$objects = array_merge($objects, classifyQueryObjects($turn['text'], $langs, $tools));
		}
	}

	return array_values(array_unique($objects));
}

/**
 * Return the objects of the AI assistant tools whose fields a query names (phone, email, address) or gives a value of
 * (an email address, a phone number, or the token the privacy guard put in its place)
 *
 * @param	string							$query		Query of the user
 * @param	Translate						$langs		Language of the user
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use, with the words naming their objects
 * @param	bool							$byWords	False to look only for the values, when the query is not in a Latin script
 * @return	string[]									Objects with these fields
 */
function aiQueryFieldObjects(string $query, Translate $langs, array $tools, bool $byWords = true): array
{
	$vocabularies = array_filter(getAiToolsVocabulary($tools), static function (array $vocabulary): bool {
		return !empty($vocabulary['fields']);
	});
	if (empty($vocabularies)) {
		return array();
	}

	$shapePattern = '/\[\[(?:EMAIL|PHONE|ADDR)_/';
	if (preg_match($shapePattern, $query) || preg_match($shapePattern, (new PrivacyGuard())->mask($query))) {
		return array_keys($vocabularies);
	}
	if (!$byWords) {
		return array();
	}

	$langsEnUs = aiLoadVocabularyLangs($vocabularies + array('' => array('langs' => array('companies'))), $langs);
	$searchQuery = strtolower(dol_string_unaccent($query));
	$objects = array();
	foreach ($vocabularies as $object => $vocabulary) {
		$fields = (array) $vocabulary['fields'];
		if (aiQueryNamesOneOf($searchQuery, getAiQueryKeywords((array) ($fields['keys'] ?? array()), (array) ($fields['synonyms'] ?? array()), $langs, $langsEnUs, true))) {
			$objects[] = $object;
		}
	}

	return $objects;
}

/**
 * Return the objects of the AI assistant tools a query is about: those it names, the one of the open card, those of the past turns,
 * or, when none of them gives one, those whose fields it names
 *
 * @param	string							$query		Query of the user
 * @param	string							$element	Element of the card open in the page, validated (empty when none)
 * @param	array<int,array{role:string,text:string}>	$turns	Past turns (aiChatHistoryTurns())
 * @param	Translate						$langs		Language of the user
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use, with the words naming their objects
 * @param	bool							$isLatin	False when the query is not in a Latin script: only the open card, the past turns and the values it gives count
 * @return	string[]									Objects of the query
 */
function aiQueryObjects(string $query, string $element, array $turns, Translate $langs, array $tools, bool $isLatin = true): array
{
	$objects = array_values(array_unique(array_merge(
		$isLatin ? classifyQueryObjects($query, $langs, $tools) : array(),
		aiPageContextObjects($element, $tools),
		aiHistoryObjects($turns, $langs, $tools)
	)));

	// Field words are weak: a phone or an address also belongs to an object named elsewhere.
	return empty($objects) ? aiQueryFieldObjects($query, $langs, $tools, $isLatin) : $objects;
}

/**
 * Return the objects of the card open in the page, from the 'element' of the words naming the objects of the tools
 *
 * @param	string							$element	Element of the card, validated (empty when none)
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use, with the words naming their objects
 * @return	string[]									Objects of the card
 */
function aiPageContextObjects(string $element, array $tools): array
{
	$objects = array();
	if ($element === '') {
		return $objects;
	}
	foreach (getAiToolsVocabulary($tools) as $object => $vocabulary) {
		if (($vocabulary['element'] ?? '') === $element) {
			$objects[] = $object;
		}
	}

	return $objects;
}

/**
 * Keep the AI assistant tools of the objects named in the query and the tools asked by name, the tools they name
 * ("look the rowid up with api_thirdparties_list") and the tools that find the rowids they take (the list tool of its object, for a tool asked by name that takes an 'id').
 * A tool whose objects have no words (another tool class, an endpoint of an external module that gives none) is kept by its categories.
 *
 * @param	array<int,array<string,mixed>>	$tools		Tools, with their 'objects', 'vocabulary' and 'categories'
 * @param	string[]						$objects	Objects named in the query (classifyQueryObjects())
 * @param	string[]						$categories	Categories of the query (classifyIntentUniversal())
 * @param	string[]						$names		Names of tools asked with load_tools (aiLoadToolsNames())
 * @return	array<int,array<string,mixed>>				Tools kept, or an empty array when no tool works on the objects named and no tool is asked
 */
function filterToolsByObjects(array $tools, array $objects, array $categories, array $names = array()): array
{
	$knownObjects = array_keys(getAiToolsVocabulary($tools));
	$targetCategories = array_merge(array('global'), $categories);
	$kept = array();
	$nbForObjects = 0;
	foreach ($tools as $tool) {
		$toolObjects = (array) ($tool['objects'] ?? array());
		if (count(array_intersect($toolObjects, $objects)) > 0 || in_array($tool['name'] ?? '', $names, true)) {
			$kept[] = $tool;
			$nbForObjects++;
		} elseif (aiToolKeptByCategories($tool, $knownObjects, $targetCategories)) {
			$kept[] = $tool;
		}
	}

	if ($nbForObjects === 0) {
		return array();
	}

	// A rowid argument needs the tool that finds the rowid from a name.
	$lookupTools = array('thirdparty_ids' => 'api_thirdparties_list', 'socid' => 'api_thirdparties_list', 'user_ids' => 'api_users_list');
	$keptNames = array_column($kept, 'name');
	$named = array();
	foreach ($kept as $tool) {
		$schema = (array) ($tool['inputSchema'] ?? $tool['parameters'] ?? array());
		$text = json_encode(array($tool['description'] ?? '', $schema), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if (preg_match_all('/\b[a-z][a-z0-9]*(?:_[a-z0-9]+)+\b/', (string) $text, $matches)) {
			$named = array_merge($named, $matches[0]);
		}
		$named = array_merge($named, array_values(array_intersect_key($lookupTools, (array) ($schema['properties'] ?? array()))));
		$toolObjects = array_values((array) ($tool['objects'] ?? array()));
		if (in_array($tool['name'] ?? '', $names, true) && count($toolObjects) === 1 && isset($schema['properties']['id'])) {
			$named[] = 'api_'.$toolObjects[0].'_list';
		}
	}
	foreach ($tools as $tool) {
		if (in_array($tool['name'] ?? '', $named, true) && !in_array($tool['name'], $keptNames, true)) {
			$kept[] = $tool;
			$keptNames[] = $tool['name'];
		}
	}

	return $kept;
}

/**
 * Order AI assistant tools by block of object: hub objects first, then the other objects by key, then the tools of several objects, then the tools of no object.
 * A local model reuses only the longest common prefix of the prompt: the same set gives the same bytes, and adding an object keeps the hub blocks in front.
 *
 * @param	array<int,array<string,mixed>>	$tools	Tools, with their 'objects'
 * @return	array<int,array<string,mixed>>			Tools ordered by block, then by name
 */
function sortAiToolsByObjectBlock(array $tools): array
{
	$hubObjects = array('thirdparties', 'contacts', 'products', 'users');
	$sortKeys = array();
	foreach ($tools as $index => $tool) {
		$toolObjects = array_values((array) ($tool['objects'] ?? array()));
		$object = '';
		if (count($toolObjects) === 1) {
			$hubRank = array_search($toolObjects[0], $hubObjects, true);
			if ($hubRank !== false) {
				$rank = (int) $hubRank;
			} else {
				$rank = count($hubObjects);
				$object = (string) $toolObjects[0];
			}
		} else {
			$rank = count($hubObjects) + (count($toolObjects) > 1 ? 1 : 2);
		}
		$sortKeys[$index] = array('rank' => $rank, 'object' => $object, 'name' => (string) ($tool['name'] ?? ''));
	}
	uksort($tools, static function (int $a, int $b) use ($sortKeys): int {
		$keyA = $sortKeys[$a];
		$keyB = $sortKeys[$b];
		if ($keyA['rank'] !== $keyB['rank']) {
			return $keyA['rank'] <=> $keyB['rank'];
		}
		return strcmp($keyA['object'], $keyB['object']) ?: strcmp($keyA['name'], $keyB['name']);
	});

	return array_values($tools);
}

/**
 * Filter a list of tools based on active intent categories.
 *
 * This function narrows down the available tools by matching their assigned
 * categories against the detected intent categories. Tools tagged as "global"
 * (the default of McpTool::getCategories()) are always kept, as they apply to
 * any object (navigation, tools of external modules without categories, ...).
 *
 * Behavior:
 * - If no categories are provided, or only "global" is present, all tools are returned.
 * - Tools are included if they share at least one category with the target categories.
 * - Tools with the "global" category are always included.
 * - If fewer than 3 tools match a detected category, the full tool list is returned as a fallback.
 *
 *
 * @param array<int,array<string,mixed>> $allTools          List of all available tools.
 * @param string[] $activeCategories  Detected intent categories (e.g., ['billing', 'stock']).
 *
 * @return array<int,array<string,mixed>> Filtered list of tools matching the active categories.
 */
function filterToolsProfessional(array $allTools, array $activeCategories)
{
	if (empty($activeCategories) || (count($activeCategories) === 1 && $activeCategories[0] === 'global')) {
		return $allTools;
	}

	$targetCategories = array_merge(['global'], $activeCategories);
	$filtered = [];
	$nbMatchingCategory = 0;	// Tools kept for a detected category, not only because they are global

	foreach ($allTools as $tool) {
		$toolCats = $tool['categories'] ?? ['global'];
		if (count(array_intersect($toolCats, $targetCategories)) > 0) {
			$filtered[] = $tool;
			if (count(array_intersect($toolCats, $activeCategories)) > 0) {
				$nbMatchingCategory++;
			}
		}
	}

	if ($nbMatchingCategory < 3) {
		dol_syslog("AI Filter: Too few tools (" . $nbMatchingCategory . ") for the detected categories. Reverting to full schema.", LOG_WARNING);
		return $allTools;
	}

	return $filtered;
}

/**
 * Return the size of the tools as written in the prompt of the AI assistant, in bytes of their JSON
 *
 * @param	array<int,array<string,mixed>>	$tools	Tools
 * @return	int
 */
function aiToolsSize(array $tools): int
{
	return strlen((string) json_encode(cleanToolSchemaForLLM($tools, aiToolsAreLargeSchema($tools)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * Return whether so many tools are sent to the model of the AI assistant that their schema is compressed (cleanToolSchemaForLLM())
 *
 * @param	array<int,array<string,mixed>>	$tools	Tools
 * @return	bool
 */
function aiToolsAreLargeSchema(array $tools): bool
{
	return count($tools) > 100;
}

/**
 * Return whether a tool works on no object of the vocabulary, so is kept by its categories
 *
 * @param	array<string,mixed>	$tool				Tool
 * @param	string[]			$knownObjects		Objects of the vocabulary (getAiToolsVocabulary())
 * @param	string[]			$targetCategories	Categories kept, 'global' included
 * @return	bool
 */
function aiToolKeptByCategories(array $tool, array $knownObjects, array $targetCategories): bool
{
	return count(array_intersect((array) ($tool['objects'] ?? array()), $knownObjects)) === 0
		&& count(array_intersect((array) ($tool['categories'] ?? array('global')), $targetCategories)) > 0;
}

/**
 * Choose the tools sent to the model of the AI assistant: those asked with load_tools, else those of the objects of the question,
 * else those of its categories, else, when they are over the size budget or the catalog goes first, only the tools of no object,
 * the model asking the others with load_tools (aiToolsCatalogPrompt())
 *
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use, with their 'objects', 'vocabulary' and 'categories'
 * @param	array{query?:string,element?:string,turns?:array<int,array{role:string,text:string}>,latin?:bool,requested?:string[],requested_tools?:string[],catalog_first?:bool}	$signals	Question, element of the open card, past turns (aiChatHistoryTurns()), false when the question is not in a Latin script, objects and tools asked with load_tools (aiLoadToolsObjects(), aiLoadToolsNames()), true when the catalog goes first (aiToolsCatalogFirst())
 * @param	string[]						$categories	Categories of the question (classifyIntentUniversal())
 * @param	int								$maxSize	Size budget of the tools in bytes (aiToolsSize()), it applies to more than aiLoadToolsMaxObjects() objects and to the categories, 0 for no budget
 * @param	Translate						$langs		Language of the user
 * @return	array{tools:array<int,array<string,mixed>>,objects:string[],mode:string}	Tools, objects they were chosen for, and mode: 'tools', 'objects', 'categories' or 'catalog'
 */
function aiSelectTools(array $tools, array $signals, array $categories, int $maxSize, Translate $langs): array
{
	// No catalog can be offered without objects.
	$hasCatalog = !empty(getAiToolsVocabulary($tools));
	if (!$hasCatalog) {
		$maxSize = 0;
	}
	$catalogFirst = $hasCatalog && !empty($signals['catalog_first']);
	if ($catalogFirst) {
		// The model chose: what the code detects in the question must not change the tools nor the prompt prefix.
		$categories = array();
	}
	$requested = (array) ($signals['requested'] ?? array());
	$requestedTools = (array) ($signals['requested_tools'] ?? array());
	if (!empty($requested) || !empty($requestedTools)) {
		$kept = filterToolsByObjects($tools, $requested, $categories, $requestedTools);
		if (!empty($kept)) {
			return array('tools' => $kept, 'objects' => $requested, 'mode' => empty($requestedTools) ? 'objects' : 'tools');
		}
	}
	if ($catalogFirst) {
		return array('tools' => aiCatalogFirstBaseTools($tools, $maxSize), 'objects' => array(), 'mode' => 'catalog');
	}

	if (!getDolGlobalString('AI_DISABLE_TOOLS_BY_OBJECT')) {
		$query = (string) ($signals['query'] ?? '');
		$element = (string) ($signals['element'] ?? '');
		$isLatin = (bool) ($signals['latin'] ?? true);
		$turns = (array) ($signals['turns'] ?? array());
		$baseObjects = null;
		while (true) {
			$objects = aiQueryObjects($query, $element, $turns, $langs, $tools, $isLatin);
			$kept = filterToolsByObjects($tools, $objects, $categories);
			if (!empty($kept) && aiToolsFitBudget($kept, $objects, $maxSize)) {
				return array('tools' => $kept, 'objects' => $objects, 'mode' => 'objects');
			}
			if (empty($turns)) {
				break;
			}
			// Without the past turns the set is not smaller: dropping them cannot help.
			$baseObjects = $baseObjects ?? aiQueryObjects($query, $element, array(), $langs, $tools, $isLatin);
			if (empty(array_diff($objects, $baseObjects))) {
				break;
			}
			// Over budget: the objects of the past turns go first, the oldest first.
			array_shift($turns);
		}
		if (!empty($kept)) {
			return array('tools' => aiCatalogModeTools($tools, $categories, $maxSize), 'objects' => array(), 'mode' => 'catalog');
		}
	}

	$kept = filterToolsProfessional($tools, $categories);
	if ($maxSize > 0 && aiToolsSize($kept) > $maxSize) {
		return array('tools' => aiCatalogModeTools($tools, $categories, $maxSize), 'objects' => array(), 'mode' => 'catalog');
	}

	return array('tools' => $kept, 'objects' => array(), 'mode' => 'categories');
}

/**
 * Return whether the tools of objects found for a question may be sent: a set of at most aiLoadToolsMaxObjects() objects always is
 *
 * @param	array<int,array<string,mixed>>	$tools		Tools of the objects
 * @param	string[]						$objects	Objects
 * @param	int								$maxSize	Size budget of the tools in bytes (aiToolsSize()), 0 for no budget
 * @return	bool
 */
function aiToolsFitBudget(array $tools, array $objects, int $maxSize): bool
{
	return $maxSize <= 0 || count($objects) <= aiLoadToolsMaxObjects() || aiToolsSize($tools) <= $maxSize;
}

/**
 * Return the tools of no object of the catalog (those filterToolsByObjects() keeps by their categories), none when they are over the size budget
 *
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use
 * @param	string[]						$categories	Categories of the question
 * @param	int								$maxSize	Size budget of the tools in bytes
 * @return	array<int,array<string,mixed>>
 */
function aiCatalogModeTools(array $tools, array $categories, int $maxSize): array
{
	$knownObjects = array_keys(getAiToolsVocabulary($tools));
	$targetCategories = array_merge(array('global'), $categories);
	$kept = array_values(array_filter($tools, static function (array $tool) use ($knownObjects, $targetCategories): bool {
		return aiToolKeptByCategories($tool, $knownObjects, $targetCategories);
	}));

	return aiToolsSize($kept) > $maxSize ? array() : $kept;
}

/**
 * Return the tools sent in every round when the catalog goes first: the tools of no object of the category 'global', none when they are over the size budget
 *
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use
 * @param	int								$maxSize	Size budget of the tools in bytes, 0 for no budget
 * @return	array<int,array<string,mixed>>
 */
function aiCatalogFirstBaseTools(array $tools, int $maxSize): array
{
	return aiCatalogModeTools($tools, array(), $maxSize > 0 ? $maxSize : PHP_INT_MAX);
}

/**
 * Return the catalog of the objects of the AI assistant tools: one line "key: label" per object having a tool in the list, in the order of the keys
 *
 * @param	array<int,array<string,mixed>>	$tools			Tools, with the words naming their objects
 * @param	bool							$withActions	True to add the actions of each object: the end of the names "api_<key>_<action>", or the full name of a tool named otherwise, and a last line "other" with the tools of no object not in $sentAlways
 * @param	string[]						$sentAlways		Names of the tools sent in every round (aiCatalogFirstBaseTools())
 * @return	string
 */
function aiToolsCatalog(array $tools, bool $withActions = false, array $sentAlways = array()): string
{
	$actions = array();
	if ($withActions) {
		foreach ($tools as $tool) {
			$name = (string) ($tool['name'] ?? '');
			foreach ((array) ($tool['objects'] ?? array()) as $object) {
				$prefix = 'api_'.$object.'_';
				$actions[$object][] = strpos($name, $prefix) === 0 ? substr($name, strlen($prefix)) : $name;
			}
		}
	}
	$vocabularies = getAiToolsVocabulary($tools);
	ksort($vocabularies);
	$lines = array();
	foreach ($vocabularies as $object => $vocabulary) {
		$label = (string) ($vocabulary['label'] ?? '');
		$line = $object.($label !== '' ? ': '.$label : '');
		if (!empty($actions[$object])) {
			$objectActions = array_unique($actions[$object]);
			sort($objectActions);
			$line .= ($label !== '' ? ' - ' : ': ').'actions: '.implode(', ', $objectActions);
		}
		$lines[] = $line;
	}
	if ($withActions && !empty($lines)) {
		$knownObjects = array_keys($vocabularies);
		$others = array();
		foreach ($tools as $tool) {
			if (count(array_intersect((array) ($tool['objects'] ?? array()), $knownObjects)) === 0 && !in_array($tool['name'] ?? '', $sentAlways, true)) {
				$others[] = (string) ($tool['name'] ?? '');
			}
		}
		$others = array_values(array_unique(array_filter($others)));
		sort($others);
		if (!empty($others)) {
			$lines[] = 'other - actions: '.implode(', ', $others);
		}
	}

	return implode("\n", $lines);
}

/**
 * Return the part of the prompt of the AI assistant that lists the objects whose tools the model may ask with load_tools.
 * It depends only on the tools given: the same text in every round of every question, for the prompt cache of a local model.
 *
 * @param	array<int,array<string,mixed>>	$tools			Tools the user may use, with the words naming their objects
 * @param	bool							$catalogFirst	True when the model asks the tools by name (aiToolsCatalogFirst())
 * @param	string[]						$sentAlways		Names of the tools sent in every round, left out of the catalog
 * @return	string											Empty when no tool has an object
 */
function aiToolsCatalogPrompt(array $tools, bool $catalogFirst = false, array $sentAlways = array()): string
{
	$catalog = aiToolsCatalog($tools, $catalogFirst, $sentAlways);
	if ($catalog === '') {
		return '';
	}

	$prompt = "## Objects\n";
	if ($catalogFirst) {
		$prompt .= "## Tools lists only the tools already asked. When the request needs Dolibarr data or a Dolibarr action whose tool is not in ## Tools, answer only {\"tool\": \"load_tools\", \"arguments\": {\"tools\": [\"api_contacts_create\", ...]}} with at most ".aiLoadToolsMaxTools()." tool names of this list: the action X of the object key K is the tool api_K_X, a name starting with api_ or listed in the line other is the tool itself. The question is then sent again with these tools and the tools that find the ids they take. Do it at most once per question. The line Objects found in the question, when present, comes from the code: use it to choose the tools to ask.\n";
	} else {
		$prompt .= "Only the tools of some objects are listed in ## Tools. When the request needs Dolibarr data or a Dolibarr action on objects whose tools are not listed, answer only {\"tool\": \"load_tools\", \"arguments\": {\"objects\": [\"key\", ...]}} with at most ".aiLoadToolsMaxObjects()." keys of this list: the question is then sent again with their tools. Do it at most once per question.\n";
	}
	$prompt .= "This comes before any rule above about a missing tool: a tool is missing only when no object of this list can do it.\n";
	$prompt .= "When you hesitate between objects (is a name a contact, a user or a third party?), ask the user with {\"tool\": \"ask_for_clarification\", \"arguments\": {\"question\": \"...\"}}.\n";
	$prompt .= $catalog."\n\n";

	return $prompt;
}

/**
 * Validate the objects a load_tools answer of the model, or the chat, asks the tools of: keys of objects the user has tools of, aiLoadToolsMaxObjects() at most
 *
 * @param	mixed							$requested		Objects asked
 * @param	array<int,array<string,mixed>>	$tools			Tools the user may use, with the words naming their objects
 * @param	bool							$alreadyLoaded	True when the tools of the question were already asked once
 * @return	string[]										Objects accepted, empty when the request is refused
 */
function aiLoadToolsObjects($requested, array $tools, bool $alreadyLoaded): array
{
	return aiLoadToolsAccepted($requested, array_keys(getAiToolsVocabulary($tools)), aiLoadToolsMaxObjects(), $alreadyLoaded);
}

/**
 * Validate the tools a load_tools answer of the model, or the chat, asks by name: tools of the list the user may use, aiLoadToolsMaxTools() at most
 *
 * @param	mixed							$requested		Names asked
 * @param	array<int,array<string,mixed>>	$tools			Tools the user may use (McpHandler::getToolsSchemaForLLM())
 * @param	bool							$alreadyLoaded	True when the tools of the question were already asked once
 * @return	string[]										Names accepted, empty when the request is refused
 */
function aiLoadToolsNames($requested, array $tools, bool $alreadyLoaded): array
{
	$names = array_column($tools, 'name');
	if (is_array($requested)) {
		foreach ($requested as $index => $value) {
			if (is_string($value)) {
				$requested[$index] = aiFullToolName($value, $names);
			}
		}
	}

	return aiLoadToolsAccepted($requested, $names, aiLoadToolsMaxTools(), $alreadyLoaded);
}

/**
 * Return the values of a load_tools request found in a list, without duplicates, $max at most
 *
 * @param	mixed		$requested		Values asked
 * @param	string[]	$known			Values accepted
 * @param	int			$max			Max number of values
 * @param	bool		$alreadyLoaded	True when the tools of the question were already asked once
 * @return	string[]					Values accepted, empty when the request is refused
 */
function aiLoadToolsAccepted($requested, array $known, int $max, bool $alreadyLoaded): array
{
	if ($alreadyLoaded || !is_array($requested)) {
		return array();
	}
	$accepted = array_values(array_unique(array_filter($requested, static function ($value) use ($known): bool {
		return is_string($value) && in_array($value, $known, true);
	})));

	return array_slice($accepted, 0, $max);
}

/**
 * Return the load_tools answer of the AI assistant as JSON: the answer sent to the chat, and the assistant turn of the next round
 *
 * @param	string[]	$objects	Objects accepted (aiLoadToolsObjects())
 * @param	string[]	$tools		Tools accepted (aiLoadToolsNames())
 * @return	string
 */
function aiLoadToolsAnswer(array $objects, array $tools): string
{
	return (string) json_encode(array('tool' => 'load_tools', 'arguments' => array('objects' => array_values($objects), 'tools' => array_values($tools))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Return the message of the AI assistant that gives the model the tools it asked with load_tools, when the catalog goes first
 *
 * @param	array<int,array<string,mixed>>	$toolsForLLM	Tools asked, as sent to the model (cleanToolSchemaForLLM())
 * @return	string
 */
function aiCatalogFirstToolsMessage(array $toolsForLLM): string
{
	if (empty($toolsForLLM)) {
		return "The tools you asked are already listed in the system prompt. Now act on the LAST question of the user with one of them, or answer with respond_to_user.";
	}

	return "## Tools:\n".json_encode($toolsForLLM, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\nThese are the tools you asked. Now act on the LAST question of the user with one of them, or answer with respond_to_user.";
}

/**
 * Return the line of the date of the question when the catalog goes first: the local time of the user, to the hour,
 * so that every round of the question sends the same message
 *
 * @param	string	$timezone	Timezone of the user, UTC when not valid
 * @param	int		$now		Timestamp
 * @return	string
 */
function aiCatalogFirstDateLine(string $timezone, int $now): string
{
	try {
		$zone = new DateTimeZone($timezone);
	} catch (Exception $e) {
		$timezone = 'UTC';
		$zone = new DateTimeZone('UTC');
	}
	$date = new DateTime('@'.$now);
	$date->setTimezone($zone);

	return 'Current date and time ('.$timezone.'): '.$date->format('Y-m-d H:00').'.';
}

/**
 * Return the line telling the model which objects the code found in a question when the catalog goes first, empty when
 * the AI_DISABLE_TOOLS_BY_OBJECT option is on, or when it found none or more than aiLoadToolsMaxObjects()
 *
 * @param	string							$query		Query of the user
 * @param	string							$element	Element of the card open in the page, validated (empty when none)
 * @param	array<int,array{role:string,text:string,sent?:bool}>	$turns	Turns before the question, without the result of a search of its followup rounds
 * @param	Translate						$langs		Language of the user
 * @param	array<int,array<string,mixed>>	$tools		Tools the user may use, with the words naming their objects
 * @param	bool							$isLatin	False when the query is not in a Latin script
 * @return	string
 */
function aiCatalogFirstObjectsLine(string $query, string $element, array $turns, Translate $langs, array $tools, bool $isLatin = true): string
{
	if (getDolGlobalString('AI_DISABLE_TOOLS_BY_OBJECT')) {
		return '';
	}

	foreach ($turns as $index => $turn) {
		if (!empty($turn['sent'])) {
			// Must match the tail parse_intent.php appends to the question: rules, date and hints are not the user's words.
			$turns[$index]['text'] = explode("\n\n## Date\n", $turn['text'], 2)[0];
		}
	}

	$objects = array_values(array_unique(array_merge(
		aiQueryObjects($query, $element, $turns, $langs, $tools, $isLatin),
		aiQueryFieldObjects($query, $langs, $tools, $isLatin)
	)));
	if (empty($objects) || count($objects) > aiLoadToolsMaxObjects()) {
		return '';
	}
	sort($objects);

	return 'Objects found in the question: '.implode(', ', $objects).'.';
}

/**
 * Return the instruction of a followup round of the AI assistant, sent with the result of the search of the round before
 *
 * @param	int		$followupRound	1 for the round after the first search, 2 for the last round
 * @return	string
 */
function aiFollowupStepText(int $followupRound): string
{
	if ($followupRound < 2) {
		$text = "STEP 2: the tool you chose for the LAST question of the user was already executed; its result is the last assistant turn. Now perform the action the user asked for in that question, with the ids found in that result.";
		$text .= " Run another search only in these 2 cases: to find a DIFFERENT kind of object still needed for the action, or to retry ONE time a search that returned nothing, with less restrictive criteria. A search for the same objects must never be run more than 2 times in total, even with other or less restrictive criteria.";
		$text .= " Add \"needs_followup\": true to such a search only if it is a step toward the action asked, not if it is itself the FINAL answer.";
		$text .= " If the result does not identify one object with certainty, or the action cannot be done, answer with respond_to_user and say why.";

		return $text;
	}

	$text = "STEP 3 (LAST STEP): the searches you chose for the LAST question of the user were already executed; their results are in the last assistant turn(s). Now perform the action the user asked for in that question, with the ids found in these results, or give your final answer with respond_to_user.";
	$text .= " Do NOT run any search again, even with other or less restrictive criteria, and do not add needs_followup. If the results do not identify one object with certainty, are empty, or the action cannot be done, answer with respond_to_user and say why.";

	return $text;
}

/**
 * Return the fixed turns that open every conversation when the catalog goes first: a user turn, then an assistant turn
 *
 * @return array<int,array{role:string,text:string}>
 */
function aiConversationOpening(): array
{
	return array(
		array('role' => 'user', 'text' => 'Start of the conversation.'),
		array('role' => 'assistant', 'text' => '{"tool":"respond_to_user","arguments":{"message":"Ready."}}'),
	);
}

/**
 * Return the messages of the warm-up request when the catalog goes first: the opening user turn alone (aiConversationOpening()).
 * Its prompt is a prefix of the prompt of the first question of any conversation, so a local model (llama.cpp) can reuse its cache.
 *
 * @return array{history:array<int,array{role:string,text:string}>,user:string,attachments:array<int,array{mime:string,data:string}>}	Same shape as aiCatalogFirstMessages()
 */
function aiCatalogFirstWarmupMessages(): array
{
	return array('history' => array(), 'user' => aiConversationOpening()[0]['text'], 'attachments' => array());
}

/**
 * Return the messages of a round of the AI assistant when the catalog goes first. Each round only appends to the messages of the round before:
 * the opening turns (aiConversationOpening()), the past turns, the question with its context, then the load_tools answer and the tools asked,
 * then one result and one step instruction per followup round.
 * A local model with sliding window attention (llama.cpp) reuses its cache only for a prompt that extends the previous one.
 *
 * @param	array<int,array{role:string,text:string}>	$pastTurns			Turns before the question
 * @param	string										$question			Question, with its date, context and rules
 * @param	string										$loadToolsAnswer	load_tools answer (aiLoadToolsAnswer()), '' before it
 * @param	string										$toolsMessage		Tools asked (aiCatalogFirstToolsMessage()), '' before load_tools
 * @param	string[]									$results			Result of the search of each followup round, as an assistant turn
 * @param	array<int,array{mime:string,data:string}>	$attachments		Files of the question, kept on its turn in every round
 * @return	array{history:array<int,array{role:string,text:string,attachments?:array<int,array{mime:string,data:string}>}>,user:string,attachments:array<int,array{mime:string,data:string}>}	Turns before the last message, the last message and its files
 */
function aiCatalogFirstMessages(array $pastTurns, string $question, string $loadToolsAnswer, string $toolsMessage, array $results, array $attachments = array()): array
{
	$turns = array_merge(aiConversationOpening(), $pastTurns);
	$turns[] = array('role' => 'user', 'text' => $question, 'attachments' => $attachments);
	if ($loadToolsAnswer !== '') {
		$turns[] = array('role' => 'assistant', 'text' => $loadToolsAnswer);
		$turns[] = array('role' => 'user', 'text' => $toolsMessage);
	}
	foreach (array_values($results) as $index => $result) {
		$turns[] = array('role' => 'assistant', 'text' => $result);
		$turns[] = array('role' => 'user', 'text' => aiFollowupStepText($index + 1));
	}
	$last = array_pop($turns);
	$turns = array_map(static function (array $turn): array {
		if (empty($turn['attachments'])) {
			unset($turn['attachments']);
		}
		return $turn;
	}, $turns);

	return array('history' => $turns, 'user' => $last['text'], 'attachments' => (array) ($last['attachments'] ?? array()));
}

/**
 * Return whether the AI assistant of this install sends the catalog first (aiToolsCatalogFirst()), tools being enabled
 *
 * @return bool
 */
function aiAssistantCatalogFirst(): bool
{
	return aiToolsCatalogFirst(getDolGlobalString('AI_API_SERVICE')) && !getDolGlobalString('AI_ASSISTANT_DISABLE_TOOLS');
}

/**
 * Return the index of the first past turn sent with a question when the catalog goes first. The window does not slide turn by turn:
 * it starts at the first turn, then moves by half the max at once, so the prompt of the next question extends the previous one between two moves.
 *
 * @param	int		$count	Number of past turns of the conversation
 * @param	int		$max	Max number of past turns sent (aiChatContextMaxMessages())
 * @return	int
 */
function aiAppendOnlyHistoryStart(int $count, int $max): int
{
	$step = max(1, intdiv($max, 2));

	return max(0, (intdiv($count, $step) - 1) * $step);
}

/**
 * Return whether the chat sends the whole conversation, in a window that does not slide turn by turn (aiAppendOnlyHistoryStart()):
 * when the catalog goes first, unless the admin turned the automatic context off
 *
 * @return bool
 */
function aiAppendOnlyContext(): bool
{
	return aiAssistantCatalogFirst() && getDolGlobalInt('AI_CHAT_CONTEXT_AUTO_MESSAGES', 4) > 0;
}

/**
 * Return the key of a question in the messages kept by aiRememberSentQuestion()
 *
 * @param	int		$conversationId	Conversation of the question, 0 when not saved
 * @param	string	$typed			Question as typed by the user, as the chat saves it
 * @return	string
 */
function aiSentQuestionKey(int $conversationId, string $typed): string
{
	return sha1($conversationId.'|'.trim($typed));
}

/**
 * Keep, for the session, the message a question was sent in when the catalog goes first (question with its date, context and rules),
 * to send it again the same way as a past turn of the next questions. Not kept when masked by the privacy guard (its values could not
 * be restored in a later request), with a document, or over 8 KB.
 *
 * @param	string	$key			Key of the question (aiSentQuestionKey())
 * @param	string	$message		Message sent to the model
 * @param	bool	$masked			True when the privacy guard masked the question
 * @param	bool	$hasDocuments	True when documents are attached to the question
 * @return	void
 */
function aiRememberSentQuestion(string $key, string $message, bool $masked, bool $hasDocuments): void
{
	if ($masked || $hasDocuments || strlen($message) > 8192) {
		return;
	}
	$sent = (array) ($_SESSION['ai_sent_questions'] ?? array());
	unset($sent[$key]);
	$sent[$key] = $message;
	$_SESSION['ai_sent_questions'] = array_slice($sent, -50, null, true);
}

/**
 * Return the messages kept by aiRememberSentQuestion(), none under the privacy guard
 *
 * @param	bool	$masked	True when the privacy guard is on
 * @return	array<string,string>	Messages by key
 */
function aiSentQuestions(bool $masked): array
{
	return $masked ? array() : (array) ($_SESSION['ai_sent_questions'] ?? array());
}

/**
 * Return the past turns of a question when the catalog goes first: a question asked in this session gets back the message it was sent in,
 * flagged 'sent', a question without answer is followed by aiNoAnswerTurn(); the other turns stay as stored
 *
 * @param	array<int,array{role:string,text:string}>	$turns			Past turns (aiChatHistoryTurns())
 * @param	array<string,string>						$sentQuestions	Messages by key (aiSentQuestions())
 * @param	int											$conversationId	Conversation of the turns
 * @param	bool										$searchResult	True when the last turn is the result of the search of a followup round, kept last as it is
 * @return	array<int,array{role:string,text:string,sent?:bool}>
 */
function aiCatalogFirstPastTurns(array $turns, array $sentQuestions, int $conversationId, bool $searchResult = false): array
{
	$turns = array_values($turns);
	$lastTurn = ($searchResult && !empty($turns)) ? array_pop($turns) : null;
	$pastTurns = array();
	foreach ($turns as $index => $turn) {
		$key = aiSentQuestionKey($conversationId, $turn['text']);
		if ($turn['role'] === 'user' && isset($sentQuestions[$key])) {
			$turn = array('role' => 'user', 'text' => $sentQuestions[$key], 'sent' => true);
		}
		$pastTurns[] = $turn;
		$next = $turns[$index + 1] ?? null;
		if ($turn['role'] === 'user' && ($next === null || $next['role'] !== 'assistant')) {
			$pastTurns[] = array('role' => 'assistant', 'text' => aiNoAnswerTurn());
		}
	}
	if ($lastTurn !== null) {
		$pastTurns[] = $lastTurn;
	}

	return $pastTurns;
}

/**
 * Return the assistant turn put after a past question left without answer (confirmation not given, cancelled action, error left out),
 * the same text every time: a question followed by another user turn does not extend the prompt it was sent in
 *
 * @return string
 */
function aiNoAnswerTurn(): string
{
	return '(no answer)';
}

/**
 * Return the load_tools request a call of the model implies when the catalog goes first: a tool of the user not sent in this round
 * (the model saw only its name in the catalog), or a tool of several objects called for an object it does not take (then the tools of that object).
 * Same checks as load_tools (aiLoadToolsObjects(), aiLoadToolsNames()).
 *
 * @param	array<string,mixed>				$intent			Call of the model: tool and arguments
 * @param	array<int,array<string,mixed>>	$tools			Tools the user may use
 * @param	string[]						$sentNames		Names of the tools sent in this round
 * @param	bool							$alreadyLoaded	True when the tools of the question were already asked once
 * @return	array{objects:string[],tools:string[]}		Objects and tools to load, both empty when the call runs as it is or is refused
 */
function aiImplicitLoadTools(array $intent, array $tools, array $sentNames, bool $alreadyLoaded): array
{
	$name = (string) ($intent['tool'] ?? '');
	$tool = null;
	foreach ($tools as $candidate) {
		if (($candidate['name'] ?? '') === $name) {
			$tool = $candidate;
			break;
		}
	}
	if ($tool === null) {
		return array('objects' => array(), 'tools' => array());
	}

	$toolObjects = (array) ($tool['objects'] ?? array());
	$object = $intent['arguments']['object'] ?? null;
	if (count($toolObjects) > 1 && is_string($object) && !in_array($object, $toolObjects, true)) {
		$objects = aiLoadToolsObjects(array($object), $tools, $alreadyLoaded);
		if (!empty($objects)) {
			return array('objects' => $objects, 'tools' => array());
		}
	}
	if (in_array($name, $sentNames, true)) {
		return array('objects' => array(), 'tools' => array());
	}

	return array('objects' => array(), 'tools' => aiLoadToolsNames(array($name), $tools, $alreadyLoaded));
}

/**
 * Return the names of the tools the model of the AI assistant may call in this round: all the tools, except, when the catalog goes first,
 * the tools of the user not sent in this round (their call was turned into a load of them, aiImplicitLoadTools(), or refused)
 *
 * @param	array<int,array<string,mixed>>	$allTools		All the tools, system tools included (McpHandler::getToolsSchema())
 * @param	array<int,array<string,mixed>>	$userTools		Tools the user may use (McpHandler::getToolsSchemaForLLM())
 * @param	string[]						$sentNames		Names of the tools sent in this round
 * @param	bool							$catalogFirst	True when the catalog goes first
 * @return	string[]
 */
function aiValidToolNames(array $allTools, array $userTools, array $sentNames, bool $catalogFirst): array
{
	$names = array_column($allTools, 'name');
	if (!$catalogFirst) {
		return $names;
	}

	return array_values(array_diff($names, array_diff(array_column($userTools, 'name'), $sentNames)));
}

/**
 * Return the call of the model of the AI assistant with the full names of the tools it calls, itself or wrapped in an ask_for_confirmation
 *
 * @param	array<string,mixed>	$intent		Call of the model: tool and arguments
 * @param	string[]			$toolNames	Names of the tools
 * @return	array<string,mixed>
 */
function aiIntentWithFullToolNames(array $intent, array $toolNames): array
{
	if (is_string($intent['tool'] ?? null)) {
		$intent['tool'] = aiFullToolName($intent['tool'], $toolNames);
	}
	if (is_array($intent['arguments']['original_intent'] ?? null) && is_string($intent['arguments']['original_intent']['tool'] ?? null)) {
		$intent['arguments']['original_intent']['tool'] = aiFullToolName($intent['arguments']['original_intent']['tool'], $toolNames);
	}

	return $intent;
}

/**
 * Return the name of a tool, with the api_ prefix a small model drops when it builds the name from the catalog (contacts_update)
 *
 * @param	string		$name		Name given by the model
 * @param	string[]	$toolNames	Names of the tools
 * @return	string
 */
function aiFullToolName(string $name, array $toolNames): string
{
	if ($name !== '' && !in_array($name, $toolNames, true) && in_array('api_'.$name, $toolNames, true)) {
		return 'api_'.$name;
	}

	return $name;
}

/**
 * Return the call of the model of the AI assistant to check: the call an ask_for_confirmation of the model wraps, else the call itself
 *
 * @param	array<string,mixed>	$intent	Call of the model: tool and arguments
 * @return	array<string,mixed>
 */
function aiCalledIntent(array $intent): array
{
	$wrapped = $intent['arguments']['original_intent'] ?? null;
	if (($intent['tool'] ?? '') === 'ask_for_confirmation' && is_array($wrapped) && is_string($wrapped['tool'] ?? null)) {
		return $wrapped;
	}

	return $intent;
}
