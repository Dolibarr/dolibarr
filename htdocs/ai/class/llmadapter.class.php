<?php
/* Copyright (C) 2026		Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2026		Nick Fragoulis
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 * or see https://www.gnu.org/
 */

/**
 * \file    htdocs/ai/class/llmadapter.class.php
 * \ingroup ai
 * \brief   Universal adapter for multiple LLM providers
 */

class UniversalLLMAdapter
{
	/** @var string Stores the raw request for debugging */
	public $lastRequest = "";

	/** @var string Stores the raw response for debugging */
	public $lastResponse = "";

	/** @var array{input?:int,output?:int,model?:string} Token usage reported by the provider for the LAST call (empty when the call failed before a usable response) */
	public $lastUsage = array();

	/** @var bool True when the answer of the LAST call was cut because it reached the max number of tokens of the answer */
	public $lastTruncated = false;

	/** @var string The type of LLM (e.g., 'openai', 'ollama') */
	private $type;

	/** @var string The API Key */
	private $key;

	/** @var string The Base URL for the API */
	private $baseUrl;

	/** @var string The model name to use */
	private $model;

	/** @var int Timeout in seconds */
	private $timeout;

	/** @var int Maximum number of tokens of the answer, 0 = default of each provider */
	private $maxTokens = 0;

	/** @var string Reasoning effort sent to OpenAI-compatible APIs, '' = default of the model */
	private $reasoningEffort = '';

	/** @var float|null Temperature sent to OpenAI-compatible APIs, null = not sent (default of the model) */
	private $temperature = null;

	/**
	 * Constructor
	 *
	 * @param string $type    The LLM type
	 * @param string $key     API Key
	 * @param string $baseUrl API Base URL
	 * @param string $model   Model name
	 * @param int    $timeout Timeout in seconds
	 */
	public function __construct(string $type, string $key, string $baseUrl, string $model, int $timeout)
	{
		$this->type = strtolower($type);
		$this->key = $key;
		$this->baseUrl = rtrim($baseUrl, '/');
		$this->model = $model;
		$this->timeout = $timeout;
	}

	/**
	 * Set the maximum number of tokens of the answer, for callers that expect long answers
	 * (with thinking models, the reasoning tokens count inside this limit)
	 *
	 * @param int $maxTokens Maximum number of tokens, 0 = default of each provider
	 * @return bool Always true
	 */
	public function setMaxTokens(int $maxTokens): bool
	{
		$this->maxTokens = max(0, $maxTokens);

		return true;
	}

	/**
	 * Set the reasoning effort sent to OpenAI-compatible APIs ('none' turns off the thinking of local models)
	 *
	 * @param string $effort Reasoning effort, '' = default of the model
	 * @return bool Always true
	 */
	public function setReasoningEffort(string $effort): bool
	{
		$this->reasoningEffort = $effort;

		return true;
	}

	/**
	 * Set the temperature sent to OpenAI-compatible APIs (reasoning models may accept only 1)
	 *
	 * @param float|null $temperature Temperature from 0 to 2, null = not sent (default of the model)
	 * @return bool Always true
	 */
	public function setTemperature(?float $temperature): bool
	{
		$this->temperature = $temperature;

		return true;
	}

	/**
	 * Generate a response using the configured LLM provider
	 *
	 * Attachments are sent as NATIVE multimodal parts — instead of inlining base64 into
	 * the text prompt — which is what allows the provider to actually see the file
	 * (vision/document understanding).
	 *
	 * @param string $system   		The system prompt/instruction
	 * @param string $userMsg  		The specific user query
	 * @param string $mode     		'json' for strict JSON (MCP), 'text' for legacy (default)
	 * @param array<int,array{mime:string,data:string}> $attachments Optional documents/images, each entry is array('mime' => 'image/png', 'data' => '<base64>')
	 * @param array<int,array{role:string,text:string}> $history     Optional prior conversation turns (role 'user'|'assistant'), sent as native multi-turn messages before the current query. Caller sanitizes and caps them.
	 * @return string|null     		The text response from the AI or null on failure
	 */
	public function generate(string $system, string $userMsg, string $mode = 'text', array $attachments = array(), array $history = array()): ?string
	{
		switch ($this->type) {
			case 'anthropic':
				return $this->callAnthropic($system, $userMsg, $mode, $attachments, $history);
			case 'google':
				return $this->callGoogle($system, $userMsg, $mode, $attachments, $history);
			default:
				return $this->callOpenAI($system, $userMsg, $mode, $attachments, $history);
		}
	}

	/**
	 * Call OpenAI-compatible API
	 *
	 * @param 	string 			$sys 		System prompt
	 * @param 	string 			$msg 		User message
	 * @param 	string 			$mode 		'json' or 'text'
	 * @param 	array<int,array{mime:string,data:string}> $attachments 		Optional attachments sent as native multimodal parts
	 * @param 	array<int,array{role:string,text:string}> $history 			Optional prior turns inserted before the current query
	 * @return 	string|null 				Response content or null on failure
	 */
	private function callOpenAI(string $sys, string $msg, string $mode = 'text', array $attachments = array(), array $history = array()): ?string
	{
		$url = $this->baseUrl;
		if (strpos($url, '/chat/completions') === false && strpos($url, '/generate') === false) {
			$url .= '/chat/completions';
		}

		// With attachments, the user content becomes an array of typed parts
		// (vision input); without, it stays a plain string (widest compatibility).
		$userContent = $msg;
		if (!empty($attachments)) {
			$userContent = array(array("type" => "text", "text" => $msg));
			foreach ($attachments as $att) {
				if ($att['mime'] === 'application/pdf') {
					// OpenAI compatible APIs reject non-image MIME inside image_url;
					// PDFs use the dedicated 'file' content part.
					$userContent[] = array(
						"type" => "file",
						"file" => array(
							"filename" => "document.pdf",
							"file_data" => "data:application/pdf;base64,".$att['data']
						)
					);
				} else {
					$userContent[] = array(
						"type" => "image_url",
						"image_url" => array("url" => "data:".$att['mime'].";base64,".$att['data'])
					);
				}
			}
		}

		$messages = array(array("role" => "system", "content" => $sys));
		foreach ($history as $turn) {
			$messages[] = array("role" => (($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user'), "content" => (string) $turn['text']);
		}
		$messages[] = array("role" => "user", "content" => $userContent);

		$isOfficialOpenAI = (strtolower((string) parse_url($url, PHP_URL_HOST)) === 'api.openai.com');
		$data = array(
			"model" => $this->model,
			"messages" => $messages
		);
		if ($this->maxTokens > 0) {
			$data[$isOfficialOpenAI ? "max_completion_tokens" : "max_tokens"] = $this->maxTokens;
		}
		if ($this->reasoningEffort !== '') {
			$data["reasoning_effort"] = $this->reasoningEffort;
		}
		// No temperature by default: reasoning models refuse a value other than theirs. Small local models are steadier with a low one set in setup.
		if ($this->temperature !== null) {
			$data["temperature"] = $this->temperature;
		}

		// Only force JSON mode if explicitly requested
		// This allows Email/Webpage generation to return raw HTML
		if ($mode === 'json') {
			// Apply to specific providers known to support this parameter safely
			if (strpos($url, 'openai') !== false || strpos($url, 'deepseek') !== false || strpos($url, 'perplexity') !== false || strpos($url, 'mistral') !== false || strpos($url, 'zai') !== false) {
				$data["response_format"] = array("type" => "json_object");
			}
		}

		$this->lastRequest = $this->encodeRequestForLog($data);

		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog('callOpenAI url='.$url, LOG_DEBUG, 0, '_ai');
		}

		$answer = $this->curl($url, $data, array("Content-Type: application/json", "Authorization: Bearer " . $this->key));

		return $answer;
	}

	/**
	 * Call Anthropic API (Claude)
	 *
	 * @param string $sys System prompt
	 * @param string $msg User message
	 * @param string $mode Response mode (default: text)
	 * @param array<int,array{mime:string,data:string}> $attachments Optional attachments sent as native multimodal parts
	 * @param array<int,array{role:string,text:string}> $history Optional prior turns inserted before the current query
	 *
	 * @return string|null Response content or null on failure
	 */
	private function callAnthropic(string $sys, string $msg, string $mode = 'text', array $attachments = array(), array $history = array())
	{

		$url = $this->baseUrl . (strpos($this->baseUrl, '/messages') === false ? '/messages' : '');

		// With attachments, content becomes an array of typed blocks: PDFs go as
		// 'document' blocks, images as 'image' blocks (Anthropic native formats).
		$userContent = $msg;
		$maxTokens = getDolGlobalInt('AI_API_ANTHROPIC_MAX_TOKENS', 100000);
		if ($maxTokens <= 0) {
			$maxTokens = 100000;	// max_tokens is mandatory for Anthropic, an empty setup must not send 0
		}
		if (!empty($attachments)) {
			$userContent = array();
			foreach ($attachments as $att) {
				$userContent[] = array(
					"type" => ($att['mime'] === 'application/pdf' ? "document" : "image"),
					// Only application/pdf and image/* reach this point (see
					// ai_validate_attachments()); anything else would 400.
					"source" => array("type" => "base64", "media_type" => $att['mime'], "data" => $att['data'])
				);
			}
			$userContent[] = array("type" => "text", "text" => $msg);
		}

		$messages = array();
		foreach ($history as $turn) {
			$messages[] = array("role" => (($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user'), "content" => (string) $turn['text']);
		}
		$messages[] = array("role" => "user", "content" => $userContent);

		$data = array(
			"model" => $this->model,
			"system" => $sys,
			"messages" => $messages,
			"max_tokens" => ($this->maxTokens > 0 ? $this->maxTokens : $maxTokens)
		);

		$this->lastRequest = $this->encodeRequestForLog($data);

		return $this->curl($url, $data, array("content-type: application/json", "x-api-key: " . $this->key, "anthropic-version: 2023-06-01"), true);
	}

	/**
	 * Call Google Gemini API
	 *
	 * @param string $sys System prompt
	 * @param string $msg User message
	 * @param string $mode Response mode (default: text)
	 * @param array<int,array{mime:string,data:string}> $attachments Optional attachments sent as native multimodal parts
	 * @param array<int,array{role:string,text:string}> $history Optional prior turns inserted before the current query
	 *
	 * @return string|null Response content or null on failure
	 */
	private function callGoogle(string $sys, string $msg, string $mode = 'text', array $attachments = array(), array $history = array())
	{
		$url = $this->baseUrl;

		// Strict type check for string position
		if (strpos($url, ':generateContent') === false) {
			if (strpos($url, '/models/') === false) {
				$url .= "/models/" . $this->model;
			}
			$url .= ":generateContent";
		}

		$url .= "?key=" . $this->key;

		// With attachments, prepend native inline_data parts (Gemini vision /
		// document understanding) before the text part.
		$parts = array();
		foreach ($attachments as $att) {
			$parts[] = array("inline_data" => array("mime_type" => $att['mime'], "data" => $att['data']));
		}
		$parts[] = array("text" => $sys . "\nUser: " . $msg);

		// Single-turn payload stays exactly as before (no 'role' key) so the
		// historical behavior is untouched; only a non-empty history switches
		// to Gemini's multi-turn format, where every content needs its role
		// ('model' is Gemini's name for the assistant role).
		$contents = array();
		if (!empty($history)) {
			foreach ($history as $turn) {
				$contents[] = array(
					"role" => (($turn['role'] ?? '') === 'assistant' ? 'model' : 'user'),
					"parts" => array(array("text" => (string) $turn['text']))
				);
			}
			$contents[] = array("role" => "user", "parts" => $parts);
		} else {
			$contents[] = array("parts" => $parts);
		}

		$data = array(
			"contents" => $contents
		);
		// No temperature by default, as for the other services: Gemini 3 recommends its default (1.0)
		if ($this->temperature !== null) {
			$data["generationConfig"]["temperature"] = $this->temperature;
		}
		if ($this->maxTokens > 0) {
			$data["generationConfig"]["maxOutputTokens"] = $this->maxTokens;
		}

		$this->lastRequest = $this->encodeRequestForLog($data);

		return $this->curl($url, $data, array("Content-Type: application/json"), false, true);
	}

	/**
	 * Drop a recorded model failure once that model answers again.
	 *
	 * @return void
	 */
	private function clearModelFailure()
	{
		global $db, $conf;

		if (!is_object($db) || !is_object($conf)) {
			return;
		}
		$raw = getDolGlobalString('AI_MODEL_RUNTIME_FAILURE');
		if ($raw === '') {
			return;
		}
		$rec = json_decode($raw, true);
		if (!is_array($rec) || (string) ($rec['model'] ?? '') !== (string) $this->model) {
			return;	// a different model failed: leave that warning standing
		}
		include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		dolibarr_del_const($db, 'AI_MODEL_RUNTIME_FAILURE', -1);
	}

	/**
	 * Tell if a provider error message says the requested model is unknown,
	 * retired or not available (not a quota/auth/network error).
	 *
	 * @param string $msg      Error message returned by the provider
	 * @return bool            True if the message says the model is not available
	 */
	public static function isModelUnavailableError(string $msg): bool
	{
		// Only errors that talk about the model itself, not quota/auth/network ones.
		if (!preg_match('/model/i', $msg)) {
			return false;
		}
		// A refused temperature (reasoning models accept only their own value) is a setup problem, not an unavailable model
		if (preg_match('/temperature/i', $msg)) {
			return false;
		}
		return (bool) preg_match('/not.?found|does not exist|not exist|unsupported|not supported|not available|unavailable|deprecated|no longer|retired|invalid/i', $msg);
	}

	/**
	 * Get the error message of a provider answer. Known formats: {"error":{"message":...}} (OpenAI, Anthropic, Gemini),
	 * {"object":"error","message":...} and {"detail":...} (Mistral). Any other answer with a HTTP code >= 400 is also an error.
	 *
	 * @param mixed $json      Decoded JSON answer
	 * @param int   $httpCode  HTTP status returned by the provider
	 * @return string|null     Error message, or null if the answer is not an error
	 */
	public static function extractErrorMessage($json, int $httpCode): ?string
	{
		$json = is_array($json) ? $json : array('message' => $json);

		if (isset($json['error'])) {
			$msg = $json['error']['message'] ?? $json['error'];
		} elseif (($json['object'] ?? '') === 'error') {
			$msg = $json['message'] ?? $json;
		} elseif ($httpCode >= 400) {
			$msg = $json['detail'] ?? ($json['message'] ?? $json);
			$msg = (is_string($msg) ? $msg : json_encode($msg)).' (HTTP '.$httpCode.')';
		} else {
			return null;
		}

		return is_string($msg) ? $msg : (string) json_encode($msg);
	}

	/**
	 * Record a "model not found / retired" type provider failure into the constant
	 * AI_MODEL_RUNTIME_FAILURE, displayed as a warning banner on the models admin
	 * page. Runtime is the only fully reliable signal for a retired model: a
	 * provider's listing can be incomplete, and a listed model can still be
	 * rejected at call time (e.g. models restricted to existing customers).
	 *
	 * @param int    $httpCode HTTP status returned by the provider
	 * @param string $msg      Error message returned by the provider
	 * @return void
	 */
	private function recordModelFailure(int $httpCode, string $msg)
	{
		global $db, $conf;

		if (!is_object($db) || !is_object($conf)) {
			return;	// no Dolibarr runtime (defensive: adapter may be unit-tested standalone)
		}
		if (!self::isModelUnavailableError($msg)) {
			return;
		}
		include_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		dolibarr_set_const($db, 'AI_MODEL_RUNTIME_FAILURE', json_encode(array(
			// The provider is recorded too: without it the banner survives a
			// change of provider and blames a model nobody is using any more.
			'service' => getDolGlobalString('AI_API_SERVICE'),
			'model' => $this->model,
			'ts' => dol_now(),
			'http_code' => $httpCode,
			'message' => dol_trunc($msg, 300)
		)), 'chaine', 0, '', $conf->entity);
	}

	/**
	 * JSON-encode a request for the log with base64 payloads removed, so the
	 * 60k truncation in ai_log_request() never swallows the text prompt (for
	 * Anthropic the document block precedes the text block) and document
	 * contents never land in llx_ai_request_log.
	 *
	 * @param array<string,mixed> $data Request payload
	 * @return string JSON with long base64 runs replaced by a placeholder
	 */
	private function encodeRequestForLog(array $data)
	{
		$json = json_encode($data);	// compact on purpose: the log budget is 60k chars, and core's json.lib.php polyfill makes 2-arg json_encode a phpstan error

		// Unanchored: base64 appears both as bare JSON string values (Anthropic,
		// Google) and embedded inside data: URLs (OpenAI file/image_url parts).
		$out = preg_replace_callback(
			'~((?:[A-Za-z0-9+=]++|\\\\/)+)~',
			/**
			 * @param string[] $m Regex matches: [1] = base64-like run
			 * @return string
			 */
			static function (array $m) {
				if (strlen($m[1]) < 512) {
					return $m[1];	// short runs (words, urls) stay as they are
				}

				return '[base64 elided, '.strlen($m[1]).' chars]';
			},
			$json
		);

		return ($out === null) ? $json : $out;
	}

	/**
	 * Execute HTTP Request via cURL
	 *
	 * @param string 				$url       	Target API URL
	 * @param array<string, mixed> 	$data      	Request payload (keys are strings, values vary)
	 * @param array<int, string>   	$headers   	List of HTTP headers (indexed array of strings)
	 * @param bool   				$isClaude  	Flag to handle Anthropic response format
	 * @param bool   				$isGemini  	Flag to handle Gemini response format
	 * @return string|null      				Returns the extracted text, an error message, or null
	 */
	private function curl(string $url, array $data, array $headers, bool $isClaude = false, bool $isGemini = false): ?string
	{
		include_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';

		// By default, we accept only external endpoints ($dolibarr_ai_allow_local_endpoints is not set).
		// To allow local endpoints, we must set $dolibarr_ai_allow_local_endpoints to 1 or 2 in conf.php.
		global $dolibarr_ai_allow_local_endpoints;

		// 0 or empty = external only, 1 = local only, 2 = both (same rule as Ai::generateContent())
		$localurl = empty($dolibarr_ai_allow_local_endpoints) ? 0 : (int) $dolibarr_ai_allow_local_endpoints;

		// Hooks of the calling page context (for example 'main'): a module can refuse the request (quota...) then read the answer (token usage...)
		global $hookmanager;
		$hookparameters = array('service' => $this->type, 'model' => $this->model, 'function' => 'assistant');
		if (is_object($hookmanager)) {
			if ($hookmanager->executeHooks('beforeAIRequest', $hookparameters) < 0) {
				return "Error: " . $hookmanager->error;
			}
		}

		// Pass $this->timeout as the response timeout so the LLM-specific value configured
		// at construction time is honored (getURLContent's $timeoutresponse is the 10th arg;
		// preceding args $ssl_verifypeer=-1 and $timeoutconnect=0 keep their defaults).
		$this->lastUsage = array();	// never carry over the previous call's usage
		$this->lastTruncated = false;

		$result = getURLContent($url, 'POST', json_encode($data), 1, $headers, array('http', 'https'), $localurl, -1, 0, $this->timeout);

		$body         = (string) ($result['content'] ?? '');
		$httpCode     = (int) ($result['http_code'] ?? 0);
		$effectiveUrl = (string) ($result['url'] ?? $url);
		// The Gemini key travels as a ?key= query parameter: mask it before the
		// URL lands in lastResponse, which is persisted into llx_ai_request_log
		// and shown by the admin Log Viewer - a secret must never sit in a log.
		$effectiveUrl = preg_replace('/([?&]key=)[^&\s]+/', '$1***', $effectiveUrl);
		// Store an enriched payload so the admin Log Viewer ("VIEW LOGS" in the AI Server
		// MCP setup page) shows something actionable when something goes wrong, not just
		// a bare "Invalid JSON response from API." with an empty body.
		$this->lastResponse = "HTTP " . $httpCode . " from " . $effectiveUrl . "\n--- body (" . strlen($body) . " bytes) ---\n"	. $body;

		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog('curl answer received, HTTP = '.$httpCode.', size of response string = '.strlen($body), LOG_DEBUG, 0, '_ai');
		}

		if (!empty($result['curl_error_no'])) {
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("Error: cURL #" . $result['curl_error_no'] . " " . $result['curl_error_msg'] . " (url=" . $effectiveUrl . ")", LOG_DEBUG, 0, '_ai');
			}
			return "Error: cURL #" . $result['curl_error_no'] . " " . $result['curl_error_msg'] . " (url=" . $effectiveUrl . ")";
		}

		$json = json_decode($body, true);

		if (getDolGlobalString("AI_DEBUG")) {
			dol_syslog("curl answer body=" . var_export($body, true), LOG_DEBUG, 0, '_ai');
			dol_syslog("curl answer json_decoded=" . var_export($json, true), LOG_DEBUG, 0, '_ai');
		}

		if ($json === null && json_last_error() !== JSON_ERROR_NONE) {
			// Common real-world causes: HTTP 4xx/5xx with empty body, HTML error page
			// from a proxy, gateway timeout, etc. Surface the HTTP code and a short
			// body snippet so the admin can diagnose without re-running with curl.
			$snippet = substr($body, 0, 500);
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("Error: Invalid JSON response from API (HTTP " . $httpCode . ", " . strlen($body) . " bytes). Body snippet: " . ($snippet !== '' ? $snippet : '<empty>'), LOG_DEBUG, 0, '_ai');
			}
			return "Error: Invalid JSON response from API (HTTP " . $httpCode . ", " . strlen($body) . " bytes). Body snippet: " . ($snippet !== '' ? $snippet : '<empty>');
		}

		$msg = self::extractErrorMessage($json, $httpCode);
		if ($msg !== null) {
			$this->recordModelFailure($httpCode, $msg);
			if (getDolGlobalString("AI_DEBUG")) {
				dol_syslog("Error: API " . $msg, LOG_DEBUG, 0, '_ai');
			}
			return "Error: API " . $msg;
		}

		if (is_object($hookmanager) && is_array($json)) {
			$hookmanager->executeHooks('afterAIRequest', $hookparameters + array('response' => $json));
		}

		// Token usage as reported by the provider, for the cost columns of the
		// request log: every provider returns it inside the response body under
		// its own name. Thinking tokens are billed as output, so Gemini's
		// thoughtsTokenCount is counted with the visible candidates tokens.
		// The call succeeded: a warning recorded for this same model is now stale.
		$this->clearModelFailure();

		$this->lastUsage = array('model' => $this->model);
		if ($isGemini) {
			$this->lastUsage['input']  = (int) ($json['usageMetadata']['promptTokenCount'] ?? 0);
			$this->lastUsage['output'] = (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0) + (int) ($json['usageMetadata']['thoughtsTokenCount'] ?? 0);
		} elseif ($isClaude) {
			$this->lastUsage['input']  = (int) ($json['usage']['input_tokens'] ?? 0);
			$this->lastUsage['output'] = (int) ($json['usage']['output_tokens'] ?? 0);
		} else {
			$this->lastUsage['input']  = (int) ($json['usage']['prompt_tokens'] ?? 0);
			$this->lastUsage['output'] = (int) ($json['usage']['completion_tokens'] ?? 0);
		}

		// An answer cut by the max tokens limit is unusable (half a JSON, half a page content): never return it as a valid answer
		if ($isClaude) {
			$stopReason = (string) ($json['stop_reason'] ?? '');
			$this->lastTruncated = ($stopReason === 'max_tokens');
		} elseif ($isGemini) {
			$stopReason = (string) ($json['candidates'][0]['finishReason'] ?? '');
			$this->lastTruncated = ($stopReason === 'MAX_TOKENS');
		} else {
			$stopReason = (string) ($json['choices'][0]['finish_reason'] ?? '');
			$this->lastTruncated = ($stopReason === 'length');
		}
		if ($this->lastTruncated) {
			$maxTokensUsed = (int) ($data['max_tokens'] ?? ($data['max_completion_tokens'] ?? ($data['generationConfig']['maxOutputTokens'] ?? 0)));
			dol_syslog("Answer truncated by the provider (stop reason = ".$stopReason.", max tokens = ".($maxTokensUsed > 0 ? $maxTokensUsed : 'default of provider').", model = ".$this->model.")", LOG_WARNING, 0, '_ai');
			return "Error: Answer truncated, the max number of tokens of the answer was reached (".($maxTokensUsed > 0 ? $maxTokensUsed : 'default of provider').")";
		}

		// Extraction Logic
		$answer = null;
		if ($isClaude) {
			// The list of blocks, not only the first one: with thinking (on by default
			// on recent models), a 'thinking' block comes before the 'text' one.
			$answer = $json['content'] ?? null;
		} elseif ($isGemini) {
			// The answer can be split into several parts: concatenate the text ones, without the 'thought' ones
			$text = '';
			foreach ((array) ($json['candidates'][0]['content']['parts'] ?? array()) as $part) {
				if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) {
					$text .= $part['text'];
				}
			}
			$answer = ($text !== '') ? $text : null;
		}

		if ($answer === null) {
			// Default (OpenAI compatible)
			$answer = $json['choices'][0]['message']['content'] ?? null;
		}

		// A reasoning model (e.g. Claude, or through GLM) may send the content as a list
		// of chunks, a 'thinking' one before the 'text' one: keep only the text.
		if (is_array($answer)) {
			$text = '';
			foreach ($answer as $chunk) {
				if (is_array($chunk) && ($chunk['type'] ?? '') === 'text' && is_string($chunk['text'] ?? null)) {
					$text .= $chunk['text'];
				}
			}
			$answer = ($text !== '') ? $text : null;
		}

		// When answer was into the tool_calls instead of message
		if (empty($answer) && !empty($json['choices'][0]['message']['tool_calls'])) {
			$answer = json_encode($json['choices'][0]['message']['tool_calls']);
		}

		return $answer;
	}
}
