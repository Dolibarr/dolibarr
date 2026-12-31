<?php
/* Copyright (C) 2024	Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024	Frédéric France         <frederic.france@free.fr>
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
 * or see https://www.gnu.org/
 */

/**
 * \file    htdocs/ai/class/ai.class.php
 * \ingroup ai
 * \brief   Class files with common methods for Ai
 */

require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT."/ai/lib/ai.lib.php";


/**
 * Class for AI feature
 */
class Ai
{
	/**
	 * @var DoliDB Database object
	 */
	protected $db;

	/**
	 * @var string
	 */
	private $apiService;

	/**
	 * @var string
	 */
	private $apiKey;

	/**
	 * @var string
	 */
	private $apiEndpoint;

	/**
	 * @var array<string,string>|null $tokenUsage
	 */
	public $tokenUsage;


	const AI_DEFAULT_PROMPT_FOR_EMAIL = 'You are an email editor. Return only the content of the message. Do not add explanation.';	// Note: This instruction will also be completed by generateContent() to manage text versus HTML content.
	const AI_DEFAULT_PROMPT_FOR_WEBPAGE = 'You are a website editor. Return all HTML content inside a section tag with an attribute id="<randomhash>" and contenteditable="true" and class="websitepagesection". Do not add explanation.';
	const AI_DEFAULT_PROMPT_FOR_TEXT_TRANSLATION = 'You are a translator, answer with one and only one translation with no comment and explanation.';
	const AI_DEFAULT_PROMPT_FOR_TEXT_SUMMARIZE = 'You are a writer, make the answer in the same language than the original text to summarize.';
	const AI_DEFAULT_PROMPT_FOR_TEXT_SPELLCHECKER = 'You are a proofreader, write your response in the same language as the original text in order to correct spelling and grammar errors. If there is carriage return or line feed in original message, keep them. Keep also any HTML or markdown formatting without changing it or adding one, just fix spelling and grammar errors in text content. Answer with the corrected text and the original HTML formatting if there was, with no additional comment and explanation even to highlight the fixed errors.';
	const AI_DEFAULT_PROMPT_FOR_TEXT_REPHRASER = 'You are a writer, write your response in the same language as the original text to rephrase. Give only one answer with no comment and explanation. If there is carriage return or line feed in original message, keep them. Keep also any HTML or markdown formatting without adding one.';
	const AI_DEFAULT_PROMPT_FOR_EXTRAFIELD_FILLER = 'Give only one answer with no comment and explanation, I want the text to be ready to copy and paste.';
	const AI_DEFAULT_PROMPT_FOR_DOC_PARSING = 'You are an Assistant to analyze documents. Return your answer with a JSON string and only a JSON string, do not add any other comment. The JSON must be valid: values must be literals, never expressions or calculations, and no comments.';


	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		 Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		// Get API key according to enabled AI
		$this->apiService = getDolGlobalString('AI_API_SERVICE', 'chatgpt');
		$this->apiKey = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_KEY');
	}

	/**
	 * get API Service
	 *
	 * @return	string		API service
	 */
	public function getApiService()
	{
		return $this->apiService;
	}

	/**
	 * Return the model to use for a feature. When model is empty or 'auto', it is the model set into the setup of
	 * the AI module for the type of feature, or the default model of the AI service.
	 *
	 * @param	string	$model		Model name, or '' or 'auto'
	 * @param	string	$function	Code of the feature ('textgeneration', 'textgenerationwebpage', 'imagegeneration', ...)
	 * @return	string				Model name
	 */
	public function getModel($model = 'auto', $function = 'textgeneration')
	{
		$arrayofai = getListOfAIServices();

		if (empty($model) || $model == 'auto') {
			// Return the model from $this->apiService.
			if (in_array($function, array('file', 'assistant', 'thread'))) {
				$model = '';
			} elseif ($function == 'imagegeneration') {
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_IMAGE', $arrayofai[$this->apiService][$function]['default']);
			} elseif ($function == 'audiogeneration') {
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_AUDIO', $arrayofai[$this->apiService][$function]['default']);
			} elseif ($function == 'transcription') {
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_TRANSCRIPT', $arrayofai[$this->apiService][$function]['default']);
			} elseif ($function == 'translation') {
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_TRANSLATE', $arrayofai[$this->apiService][$function]['default']);
			} elseif (in_array($function, array('docparsing', 'ocr'))) {
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_DOCPARSING', $arrayofai[$this->apiService]['docparsing']['default']);
			} else {
				// else 'textgenerationemail', 'textgenerationwebpage', 'textgeneration', 'texttranslation', 'textsummarize', 'textrephraser', 'textspellchecker', ...
				$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_TEXT', $arrayofai[$this->apiService]['textgeneration']['default']);
			}
		}

		return $model;
	}

	/**
	 * Return the label of the AI service and of the model used for a feature (e.g. "ChatGPT (OpenAI) - gpt-5.6").
	 *
	 * @param	string	$function	Code of the feature ('textgeneration', 'textgenerationwebpage', 'imagegeneration', ...)
	 * @param	string	$model		Model name, or '' or 'auto'
	 * @return	string				Label of service and model, or '' if no valid AI service is set
	 */
	public function getServiceAndModelLabel($function = 'textgeneration', $model = 'auto')
	{
		$arrayofai = getListOfAIServices();
		if (empty($this->apiService) || $this->apiService == '-1' || empty($arrayofai[$this->apiService]['label'])) {
			return '';
		}

		$label = $arrayofai[$this->apiService]['label'];
		$model = $this->getModel($model, $function);
		if (!empty($model)) {
			$label .= ' - '.$model;
		}

		return $label;
	}

	/**
	 * Build the payload sent to the AI service, with the system prompt (prePrompt) and the user prompt (instructions + postPrompt)
	 * defined into the setup of the AI module for the feature. Nothing is sent, so it can also be used to show the payload.
	 *
	 * @param   string|array<mixed,mixed>	$instructions   String instruction, or array of payload (used as is), or ID of thread with function 'thread'
	 * @param   string  					$model          Model name (already resolved, see getModel())
	 * @param   string  					$function     	Code of the feature ('textgeneration', 'textgenerationwebpage', ...)
	 * @param	string						$format			Format for output ('', 'html', ...)
	 * @return  array{payload:string|array<mixed,mixed>|false,arrayforpayload:array<mixed,mixed>,fullInstructions:string,prePrompt:string}	Payload (JSON string), payload as array, user prompt and system prompt
	 */
	public function buildPayload($instructions, $model, $function = 'textgeneration', $format = '')
	{
		$arrayforpayload = array();

		$configurationsJson = getDolGlobalString('AI_CONFIGURATIONS_PROMPT');
		$configurations = json_decode($configurationsJson, true);

		$prePrompt = '';
		$postPrompt = '';

		if (isset($configurations[$function])) {
			if (isset($configurations[$function]['prePrompt'])) {
				$prePrompt = $configurations[$function]['prePrompt'];
			}

			if (isset($configurations[$function]['postPrompt'])) {
				$postPrompt = $configurations[$function]['postPrompt'];
			}
		}
		//var_dump($prePrompt);

		// Get the default value of prePrompt if not defined
		if (empty($prePrompt) && $function == 'textgenerationemail') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_EMAIL;
			if ($format === 'html') {
				$prePrompt .= ' Return all HTML content inside a section tag';
			} else {
				$prePrompt .= ' Return content in UTF8 text. Use Linux carriage return if you need to split a line. Do not include any HTML tag neither HTML entities.';
			}
		}
		if (empty($prePrompt) && $function == 'textgenerationwebpage') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_WEBPAGE;
		}
		if (empty($prePrompt) && $function == 'textgenerationextrafield') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_EXTRAFIELD_FILLER;
		}
		if (empty($prePrompt) && $function == 'texttranslation') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_TEXT_TRANSLATION;
		}
		if (empty($prePrompt) && $function == 'textsummarize') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_TEXT_SUMMARIZE;
		}
		if (empty($prePrompt) && $function == 'textrephraser') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_TEXT_REPHRASER;
		}
		if (empty($prePrompt) && $function == 'textspellchecker') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_TEXT_SPELLCHECKER;
		}
		if (empty($prePrompt) && $function == 'docparsing') {
			$prePrompt = self::AI_DEFAULT_PROMPT_FOR_DOC_PARSING;
		}

		if (is_array($instructions)) {
			$arrayforpayload = $instructions;
			$fullInstructions = '';
		} else {
			$fullInstructions = $instructions.($postPrompt ? (preg_match('/[\.\!\?]$/', $instructions) ? '' : '.').' '.$postPrompt : '');

			// Set payload string
			/*{
				"messages": [
				{
					"content": "You are a helpful assistant.",
					"role": "system"
				},
				{
					"content": "Hello!",
					"role": "user"
				}
				],
				"model": "tinyllama-1.1b",
				"stream": true,
				"max_tokens": 2048,
				"stop": [
					"hello"
				],
				"frequency_penalty": 0,
				"presence_penalty": 0,
				"temperature": 0.7,
				"top_p": 0.95
			}*/

			// Add a system message
			$addDateTimeContext = false;
			if ($addDateTimeContext) {		// @phpstan-ignore-line
				$prePrompt = ($prePrompt ? $prePrompt.(preg_match('/[\.\!\?]$/', $prePrompt) ? '' : '.').' ' : '').'Today we are '.dol_print_date(dol_now(), 'dayhourtext');
			}

			if ($this->apiService == 'google') {
				// Google Gemini native payload format (different from OpenAI's "messages").
				$arrayforpayload = array(
					'contents' => array(
						array('role' => 'user', 'parts' => array(array('text' => $fullInstructions)))
					)
				);
				if ($prePrompt) {
					$arrayforpayload['system_instruction'] = array(
						'parts' => array(array('text' => $prePrompt))
					);
				}
			} else {
				// OpenAI-compatible payload format (chatgpt, mistral, groq, anthropic-compat, custom, ...)
				// The system message must come before the user message (expected order of OpenAI-compatible APIs)
				$arrayforpayload = array(
					'messages' => array(),
					'model' => $model,
				);
				if ($prePrompt) {
					$arrayforpayload['messages'][] = array('role' => 'system', 'content' => $prePrompt);
				}
				$arrayforpayload['messages'][] = array('role' => 'user', 'content' => $fullInstructions);
				$arrayforpayload = $this->addServiceOptions($arrayforpayload);
			}
		}

		// For document parsing, ask the services that support it to return only a valid JSON
		if ($function == 'docparsing' && !is_array($instructions)) {
			if ($this->apiService == 'google') {
				$arrayforpayload['generationConfig'] = array('responseMimeType' => 'application/json');
			} elseif (in_array($this->apiService, array('chatgpt', 'groq', 'mistral', 'deepseek'))) {
				$arrayforpayload['response_format'] = array('type' => 'json_object');
			}
		}

		/*
		$arrayforpayload['temperature'] = 0.7;
		$arrayforpayload['max_tokens'] = -1;
		$arrayforpayload['stream'] = false;
		*/

		if ($function == 'thread') {
			$payload = $instructions;
		} else {
			$payload = json_encode($arrayforpayload);
		}

		return array(
			'payload' => $payload,
			'arrayforpayload' => $arrayforpayload,
			'fullInstructions' => $fullInstructions,
			'prePrompt' => $prePrompt,
		);
	}

	/**
	 * Generate the response of an AI prompt.
	 *
	 * @param   string|array<mixed,mixed>	$instructions   String instruction to generate content (or file path) or array of payload or ID of file with function threads
	 * @param   string  					$model          Model name ('gpt-4.1-turbo', 'gpt-4.1', 'dall-e-3', ...)
	 * @param   string  					$function     	Code of the feature we want to use ('textgeneration', 'transcription', 'audiogeneration', 'imagegeneration', 'translation', 'docparsing')
	 * @param	string						$format			Format for output ('', 'html', ...)
	 * @param	array<string,string>		$moreheaders	More headers
	 * @param	string						$moreendpoint	Add a part to endpoint url
	 * @return  string|array{error:bool,message:string,code?:int,curl_error_no?:int,format?:string,service?:string,model?:string,function?:string}	$response		Text or array if error
	 */
	public function generateContent($instructions, $model = 'auto', $function = 'textgeneration', $format = '', $moreheaders = array(), $moreendpoint = '')
	{
		global $dolibarr_main_data_root;

		$arrayofai = getListOfAIServices();

		// TODO Can store the need for a key into array returned by getListOfAIServices()
		if (empty($this->apiKey) && in_array($this->apiService, array('chatgpt', 'groq', 'mistral'))) {
			return array('error' => true, 'message' => 'API key is not defined for the AI enabled service ('.$this->apiService.')');
		}

		// $this->apiEndpoint is already set here only if it was previously forced.

		if (empty($this->apiEndpoint) && $this->apiService == 'custom' && !getDolGlobalString('AI_API_CUSTOM_URL')) {
			return array('error' => true, 'message' => 'API URL is not defined for the AI enabled service ('.$this->apiService.')');
		}

		// In most cases, it is empty and we must get it from $function and $this->apiService
		if (empty($this->apiEndpoint)) {
			// Return the endpoint from $this->apiService.
			if ($function == 'imagegeneration') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'images/generations';
			} elseif ($function == 'audiogeneration') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'audio/speech';
			} elseif ($function == 'transcription') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'transcriptions';
			} elseif ($function == 'file') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'files';
			} elseif ($function == 'assistant') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'assistants';
			} elseif ($function == 'thread') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'threads';
			} elseif ($function == 'ocr') {
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'ocr';
			} else {	// if $function == 'docparsing', 'text...', ...
				$this->apiEndpoint = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_URL', $arrayofai[$this->apiService]['url']);
				if ($this->apiService == 'google') {
					// Google Gemini native API: the /models/<model>:generateContent suffix is
					// appended later (once $model has been resolved). The OpenAI-style
					// /chat/completions does not exist on the native Gemini endpoint.
					$this->apiEndpoint = rtrim($this->apiEndpoint, '/');
				} else {
					$this->apiEndpoint .= (preg_match('/\/$/', $this->apiEndpoint) ? '' : '/').'chat/completions';
				}
			}
		}
		if ($moreendpoint) {
			$this->apiEndpoint .= '/'.$moreendpoint;
		}


		// $model may be undefined or 'auto'. If this is the case, we must get it from $function and $this->apiService
		$model = $this->getModel($model, $function);

		// Google Gemini: append /models/<model>:generateContent now that $model is resolved.
		if ($this->apiService == 'google' && !in_array($function, array('file', 'assistant', 'thread', 'ocr'))
			&& strpos($this->apiEndpoint, ':generateContent') === false) {
			$this->apiEndpoint .= '/models/'.rawurlencode($model).':generateContent';
		}

		dol_syslog("Call API for apiKey=".substr($this->apiKey, 0, 5).'***********, apiEndpoint='.$this->apiEndpoint.", model=".$model.", format=".$format);

		if (getDolGlobalString("AI_DEBUG")) {
			if (@is_writable($dolibarr_main_data_root)) {	// Avoid fatal error on fopen with open_basedir
				$outputfile = $dolibarr_main_data_root."/dolibarr_ai.log";
				$fp = fopen($outputfile, "w");	// overwrite

				if ($fp) {
					fwrite($fp, "Call API for apiKey=".substr($this->apiKey, 0, 5).'***********, apiEndpoint='.$this->apiEndpoint.", model=".$model.", format=".$format."\n");
					fclose($fp);
					dolChmod($outputfile);
				}
			}
		}

		$response = null;

		try {
			if (empty($this->apiEndpoint)) {
				throw new Exception('The AI service '.$this->apiService.' is not yet supported for the type of request '.$function);
			}

			$builtpayload = $this->buildPayload($instructions, $model, $function, $format);
			$payload = $builtpayload['payload'];
			$fullInstructions = $builtpayload['fullInstructions'];
			$prePrompt = $builtpayload['prePrompt'];

			if ($this->apiService == 'google') {
				// Google Gemini uses the x-goog-api-key header (Bearer is not accepted by the native API).
				$headers = array(
					'x-goog-api-key: ' . $this->apiKey,
				);
			} else {
				$headers = array(
					'Authorization: Bearer ' . $this->apiKey,
				);
			}
			if ($function != 'file') {
				$headers[] = 'Content-Type: application/json';
				if (strtolower((string) parse_url($this->apiEndpoint, PHP_URL_HOST)) === 'api.perplexity.ai' && !array_key_exists('x-pplx-integration', array_change_key_case($moreheaders, CASE_LOWER))) {
					$headers[] = 'X-Pplx-Integration: dolibarr';
				}
			}
			if (!empty($moreheaders)) {
				foreach ($moreheaders as $morekey => $moreval) {
					$headers[] = $morekey.': '.$moreval;
				}
			}

			if (getDolGlobalString("AI_DEBUG")) {
				if (@is_writable($dolibarr_main_data_root)) {	// Avoid fatal error on fopen with open_basedir
					$outputfile = $dolibarr_main_data_root."/dolibarr_ai.log";
					$fp = fopen($outputfile, "a");

					if ($fp) {
						if ($function == 'docparsing' || $function == 'ocr') {
							fwrite($fp, "Call endpoint ".$this->apiEndpoint." with POST and the following file to upload:\n");
							fwrite($fp, (is_string($instructions) ? $instructions : var_export($instructions, true))."\n");
						} else {
							fwrite($fp, "Call endpoint ".$this->apiEndpoint." with POST and the following message:\n");
							fwrite($fp, $fullInstructions."\n");
							fwrite($fp, "And prepompt:\n");
							fwrite($fp, $prePrompt."\n");
						}
						fwrite($fp, "HTTP Header\n");
						// The API key is masked (only the 5 first chars are kept) so it is not written in clear into the log file
						$headersforlog = $headers;
						if ((string) $this->apiKey !== '') {
							$headersforlog = str_replace((string) $this->apiKey, dol_substr((string) $this->apiKey, 0, 5).'***********', $headers);
						}
						fwrite($fp, var_export($headersforlog, true)."\n");
						fwrite($fp, "Payload\n");
						fwrite($fp, var_export($payload, true)."\n");

						fclose($fp);
						dolChmod($outputfile);
					}
				}
			}

			// By default, we accept only external endpoints ($dolibarr_ai_allow_local_endpoints is not set).
			// To allow local endpoints, we must set $dolibarr_ai_allow_local_endpoints to 1 or 2 in conf.php.
			global $dolibarr_ai_allow_local_endpoints;
			// An empty value ('', '0', null) must mean external endpoints only (with PHP 8, '' == 0 is false)
			$localurl = empty($dolibarr_ai_allow_local_endpoints) ? 0 : (int) $dolibarr_ai_allow_local_endpoints;

			// Response timeout dedicated to AI calls. If not set (0), getURLContent() will use MAIN_USE_RESPONSE_TIMEOUT.
			$timeoutresponse = getDolGlobalInt('AI_USE_RESPONSE_TIMEOUT');
			// Parsing a document is long, so we use a response timeout of at least 90 seconds for this case
			// For both step "ocr" and step "analyze/docparsing"
			if (in_array($function, array('docparsing', 'ocr'))) {
				$timeoutresponse = max(90, getDolGlobalInt('AI_USE_RESPONSE_TIMEOUT'), getDolGlobalInt('MAIN_USE_RESPONSE_TIMEOUT'));
			}

			// Hooks of the calling page context (for example 'main'): a module can refuse the request (quota...) then read the answer (token usage...)
			global $hookmanager;
			$hookparameters = array('service' => $this->apiService, 'model' => $model, 'function' => $function);
			if (is_object($hookmanager)) {
				if ($hookmanager->executeHooks('beforeAIRequest', $hookparameters) < 0) {
					return array(
						'error' => true,
						'message' => $hookmanager->error,
						'code' => 403,
						'format' => $format,
						'service' => $this->apiService,
						'model' => $model,
						'function' => $function
					);
				}
			}

			$response = getURLContent($this->apiEndpoint, 'POST', $payload, 1, $headers, array('http', 'https'), $localurl, -1, 0, $timeoutresponse);

			if (empty($response['http_code'])) {
				throw new Exception('API request failed. No http received'.(empty($response['curl_error_no']) ? '' : ' (curl error '.$response['curl_error_no'].': '.$response['curl_error_msg'].')'));
			}
			if (!empty($response['http_code']) && $response['http_code'] != 200) {
				if (in_array($response['http_code'], array(400, 401, 403, 429)) && !empty($response['content'])) {
					$tmp = json_decode($response['content'], true);
					if (!empty($tmp['message'])) {
						return array(
							'error' => true,
							'message' => $tmp['message'],
							'code' => (empty($response['http_code']) ? 0 : $response['http_code']),
							'curl_error_no' => (empty($response['curl_error_no']) ? 0 : $response['curl_error_no']),
							'format' => $format,
							'service' => $this->apiService,
							'model' => $model,
							'function' => $function
						);
					}
				}
				throw new Exception('API request on AI endpoint '.$this->apiEndpoint.' failed with status code '.$response['http_code']);
			}

			if (getDolGlobalString("AI_DEBUG")) {
				if (@is_writable($dolibarr_main_data_root)) {	// Avoid fatal error on fopen with open_basedir
					$outputfile = $dolibarr_main_data_root."/dolibarr_ai.log";
					$fp = fopen($outputfile, "a");

					if ($fp) {
						fwrite($fp, "Answer\n");
						fwrite($fp, var_export((empty($response['content']) ? 'No content result' : $response['content']), true)."\n");

						fclose($fp);
						dolChmod($outputfile);
					}
				}
			}


			// Decode JSON response
			$decodedResponse = json_decode($response['content'], true);

			if (is_object($hookmanager) && is_array($decodedResponse) && empty($decodedResponse['error'])) {
				$hookmanager->executeHooks('afterAIRequest', $hookparameters + array('response' => $decodedResponse));
			}

			// Extraction content
			if (!empty($decodedResponse['error'])) {
				if (is_scalar($decodedResponse['error'])) {
					// Casts needed because is_scalar() also accepts bool, int and float, and
					// var_export() is typed as returning null when its second argument is not
					// true, while the method is declared to return a string or the error array.
					$generatedContent = (string) $decodedResponse['error'];
				} else {
					$generatedContent = (string) var_export($decodedResponse['error'], true);
				}
			} elseif ($function == 'ocr' && !empty($decodedResponse['pages']) && is_array($decodedResponse['pages'])) {
				// Response of the OCR endpoint (Mistral /v1/ocr): the text extracted from each page is into pages[].markdown
				$generatedContent = '';
				foreach ($decodedResponse['pages'] as $page) {
					if (isset($page['markdown']) && is_scalar($page['markdown'])) {
						$generatedContent .= ($generatedContent ? "\n" : '').(string) $page['markdown'];
					}
				}
			} elseif ($this->apiService == 'google') {
				// Google Gemini response shape: candidates[0].content.parts[*].text
				// (parts is an array because Gemini can return mixed-modality output;
				// we concatenate the textual parts, without the 'thought' ones.)
				$generatedContent = '';
				if (!empty($decodedResponse['candidates'][0]['content']['parts'])) {
					foreach ($decodedResponse['candidates'][0]['content']['parts'] as $part) {
						if (empty($part['thought']) && isset($part['text']) && is_scalar($part['text'])) {
							$generatedContent .= (string) $part['text'];
						}
					}
				}
			} else {
				// A provider answering 200 with a body that does not carry
				// choices[0].message.content must not reach the code below: reading the missing
				// keys emits PHP warnings, and a 'choices' entry that is a string instead of an
				// array raises a TypeError, which the catch below does not take (TypeError
				// implements Throwable but does not extend Exception) and so ends as a fatal
				// error on the ajax endpoints calling this method.
				// Reasoning models (Mistral, ...) may return content as an array of chunks
				// ({"type":"thinking",...}, {"type":"text","text":"..."}): we keep only the text chunks.
				if (isset($decodedResponse['choices'][0]['message']['content'])
					&& is_array($decodedResponse['choices'][0]['message']['content'])) {
					$textofchunks = '';
					$foundtextchunk = false;
					foreach ($decodedResponse['choices'][0]['message']['content'] as $chunk) {
						if (is_array($chunk) && ($chunk['type'] ?? '') == 'text' && isset($chunk['text']) && is_string($chunk['text'])) {
							$textofchunks .= $chunk['text'];
							$foundtextchunk = true;
						}
					}
					if ($foundtextchunk) {
						$decodedResponse['choices'][0]['message']['content'] = $textofchunks;
					}
				}
				if (!isset($decodedResponse['choices'][0]['message']['content'])
					|| !is_string($decodedResponse['choices'][0]['message']['content'])) {
					throw new Exception('API response of AI endpoint '.$this->apiEndpoint.' does not contain the expected choices[0].message.content string');
				}
				$generatedContent = $decodedResponse['choices'][0]['message']['content'];
			}
			// All the branches above assign a string, but the inference of the analyser does not
			// follow them through the enclosing try block, so the type is pinned here before the
			// value is passed to functions declared to take a string.
			$generatedContent = (string) $generatedContent;

			dol_syslog("ai->generatedContent returned: ".dol_trunc($generatedContent, 50));

			$this->tokenUsage = $decodedResponse['usage'] ?? null;

			// If content is not HTML, we convert it into HTML
			if ($format == 'html') {
				if (!dol_textishtml($generatedContent)) {
					dol_syslog("Result was detected as not HTML so we convert it into HTML.");
					$generatedContent = dol_nl2br($generatedContent);
				} else {
					dol_syslog("Result was detected as already HTML. Do nothing.");
				}

				// TODO If content is for website module, we must
				// - clan html header, keep body only and remove ``` ticks added by AI
				// - add tags <section contenEditable="true"> </section>
			}

			return $generatedContent;
		} catch (Exception $e) {
			$errormessage = $e->getMessage();
			$errormessagelog = $e->getMessage();
			if (!empty($response['content'])) {
				$decodedResponse = json_decode($response['content'], true);
				$errormessagelog .= ' - '.$response['content'];

				if (!empty($decodedResponse['error']['message'])) {
					// With OpenAI, error is into an object error into the content
					$errormessage .= ' - '.$decodedResponse['error']['message'];
				} else {
					$errormessage .= ' - '.$response['content'];
				}
			}

			if (getDolGlobalString("AI_DEBUG")) {
				if (@is_writable($dolibarr_main_data_root)) {	// Avoid fatal error on fopen with open_basedir
					$outputfile = $dolibarr_main_data_root."/dolibarr_ai.log";
					$fp = fopen($outputfile, "a");

					if ($fp) {
						fwrite($fp, "Error: ".$errormessagelog."\n");

						fclose($fp);
						dolChmod($outputfile);
					}
				}
			}

			return array(
				'error' => true,
				'message' => $errormessage,
				'code' => (empty($response['http_code']) ? 0 : $response['http_code']),
				'curl_error_no' => (empty($response['curl_error_no']) ? 0 : $response['curl_error_no']),
				'format' => $format,
				'service' => $this->apiService,
				'model' => $model,
				'function' => $function
			);
		}
	}

	/**
	 * Build the payload of the first call of the raw file mode: the call that converts the raw binary file into text,
	 * so the OCR is done by the AI service instead of by a local tool. For Mistral, the call targets the dedicated OCR
	 * endpoint of the service, for the other OpenAI-compatible services, it is a multimodal chat completion with the
	 * file encoded into base64. The model used is AI_API_<SERVICE>_MODEL_DOCPARSING or its default value.
	 * As generateContent() does not complete the payload when it is an array, the model is set here.
	 *
	 * @param	string		$filepath	Full path of the file to send
	 * @return	array<string,mixed>		Array with keys 'payload' and 'function' for generateContent(), or array with key 'error' set if the service or the file type is not supported
	 */
	public function getPayloadToConvertRawFileIntoText($filepath)
	{
		// Only the OpenAI-compatible services support the raw file mode
		if (!in_array($this->apiService, array('chatgpt', 'mistral', 'groq', 'deepseek', 'perplexity', 'zai', 'custom'))) {
			return array('error' => true, 'message' => 'The AI service '.$this->apiService.' does not support sending a raw file');
		}

		$isimage = preg_match('/\.(png|jpe?g|gif|bmp|tiff?|webp)$/i', $filepath);
		$ispdf = preg_match('/\.pdf$/i', $filepath);
		if (!$isimage && !$ispdf) {
			return array('error' => true, 'message' => 'The AI service '.$this->apiService.' does not support sending a raw file with this file type (only PDF and image files are supported)');
		}

		$arrayofai = getListOfAIServices();
		$model = getDolGlobalString('AI_API_'.strtoupper($this->apiService).'_MODEL_DOCPARSING', (empty($arrayofai[$this->apiService]['docparsing']['default']) ? '' : $arrayofai[$this->apiService]['docparsing']['default']));
		if (empty($model) || $model == 'na') {
			return array('error' => true, 'message' => 'No AI model defined to parse documents for the service '.$this->apiService);
		}

		$mimetype = dol_mimetype($filepath);
		$filecontent = (string) @file_get_contents(dol_osencode($filepath));
		if ($filecontent === '') {
			dol_syslog("ai->getPayloadToConvertRawFileIntoText File ".$filepath." not found or empty", LOG_WARNING);
			return array('error' => true, 'message' => 'File '.dol_basename($filepath).' not found or empty');
		}
		$filecontentb64 = base64_encode($filecontent);

		if ($this->apiService == 'mistral') {
			// Mistral OCR endpoint: it accepts images and PDF files as a base64 into a data URI
			// (into a image_url part for images, a document_url part for PDF) and returns the text of each page as markdown
			$typedoc = ($isimage ? 'image_url' : 'document_url');
			$payload = array(
				'model' => $model,
				'document' => array('type' => $typedoc, $typedoc => 'data:'.$mimetype.';base64,'.$filecontentb64)
			);
			return array('payload' => $payload, 'function' => 'ocr');
		}

		// Other OpenAI-compatible services: multimodal chat completion with the file into base64
		if ($isimage) {
			$filepart = array('type' => 'image_url', 'image_url' => array('url' => 'data:'.$mimetype.';base64,'.$filecontentb64));
		} else {
			$filepart = array('type' => 'file', 'file' => array('filename' => dol_basename($filepath), 'file_data' => 'data:'.$mimetype.';base64,'.$filecontentb64));
		}
		$payload = array(
			'messages' => array(
				array('role' => 'user', 'content' => array(
					array('type' => 'text', 'text' => 'Convert the content of this document into text. Return only the text of the document, no comment.'),
					$filepart
				))
			),
			'model' => $model
		);
		return array('payload' => $this->addServiceOptions($payload), 'function' => 'docparsing');
	}

	/**
	 * Add the reasoning effort and the temperature of the service to an OpenAI-compatible payload, when they are set
	 *
	 * @param	array<string,mixed>	$payload	Payload
	 * @return	array<string,mixed>				Payload
	 */
	private function addServiceOptions(array $payload): array
	{
		$reasoningEffort = getAiReasoningEffort($this->apiService);
		if ($reasoningEffort !== '') {
			$payload['reasoning_effort'] = $reasoningEffort;
		}
		$temperature = getAiTemperature($this->apiService);
		if ($temperature !== null) {
			$payload['temperature'] = $temperature;
		}

		return $payload;
	}

	/**
	 * Decode JSON into array
	 *
	 * @param array<string,mixed>		$json 		JSON (The structure of this var can't be guess, it change at each call, depending on AI, so we must se a strict type for it)
	 * @param string					$type		Type of document to get ('supplier_invoice', 'salary', 'social_contribution', 'expense', 'thirdparty', ...)
	 * @return array<string,mixed>	Array of values
	 */
	public function decodeJsonIntoArray($json, $type)
	{
		$tmparray = array();

		//var_dump($json['items']);
		if ($type == 'supplier_invoice') {
			// The AI service may put the invoice data into another section than document_info, so we complete document_info with them
			foreach (array('invoice_details', 'invoice_info', 'invoice') as $keysection) {
				if (!empty($json[$keysection]) && is_array($json[$keysection])) {
					$json['document_info'] = array_merge($json[$keysection], (isset($json['document_info']) && is_array($json['document_info'])) ? $json['document_info'] : array());
				}
			}

			// Invoice info
			if (!empty($json['document_info']['reference'])) {
				$tmparray['supplierref'] = $json['document_info']['reference'];
			} elseif (!empty($json['document_info']['invoice_number'])) {
				$tmparray['supplierref'] = $json['document_info']['invoice_number'];
			} elseif (!empty($json['document_info']['document_ref'])) {
				$tmparray['supplierref'] = $json['document_info']['document_ref'];
			}

			if (!empty($json['document_info']['title'])) {
				$tmparray['invoice_label'] = $json['document_info']['title'];
			} elseif (!empty($json['recipient']['description'])) {
				$tmparray['invoice_label'] = $json['recipient']['description'];
			} elseif (!empty($json['document_info']['invoice_reference'])) {
				$tmparray['invoice_label'] = $json['document_info']['invoice_reference'];
			}

			// Issue date
			if (!empty($json['document_info']['issue_date']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}((\s|T)[0-9]{2}:[0-9]{2}:[0-9]{2}Z?)?$/', $json['document_info']['issue_date'])) {
				$tmparray['issue_date'] = dol_stringtotime($json['document_info']['issue_date'], 'tzuserrel');
			} elseif (!empty($json['document_info']['invoice_date']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}((\s|T)[0-9]{2}:[0-9]{2}:[0-9]{2}Z?)?$/', $json['document_info']['invoice_date'])) {
				$tmparray['issue_date'] = dol_stringtotime($json['document_info']['invoice_date'], 'tzuserrel');
			} elseif (!empty($json['document_info']['submission_date']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}((\s|T)[0-9]{2}:[0-9]{2}:[0-9]{2}Z?)?$/', $json['document_info']['submission_date'])) {
				$tmparray['issue_date'] = dol_stringtotime($json['document_info']['submission_date'], 'tzuserrel');
			} elseif (!empty($json['document_info']['date']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}((\s|T)[0-9]{2}:[0-9]{2}:[0-9]{2}Z?)?$/', $json['document_info']['date'])) {
				$tmparray['issue_date'] = dol_stringtotime($json['document_info']['date'], 'tzuserrel');
			}

			// Due date
			if (!empty($json['document_info']['due_date']) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $json['document_info']['due_date'])) {
				$tmparray['due_date'] = dol_stringtotime($json['document_info']['due_date'], 'tzuserrel');
			}

			// Currency
			// Note: We extract subarrays into local variables, so the is_string() checks do not narrow the type of the $json subarrays for the rest of the method
			$summary = (is_array($json['summary'] ?? null) ? $json['summary'] : array());
			$documentinfo = (is_array($json['document_info'] ?? null) ? $json['document_info'] : array());
			$currencyinsummary = (isset($summary['currency']) && is_string($summary['currency'])) ? $summary['currency'] : '';
			$currencyindocinfo = (isset($documentinfo['currency_code']) && is_string($documentinfo['currency_code'])) ? $documentinfo['currency_code'] : '';
			if ($currencyinsummary == '€') {
				$tmparray['currency_code'] = 'EUR';
			} elseif (dol_strlen($currencyinsummary) == 3) {
				$tmparray['currency_code'] = $currencyinsummary;
			} elseif (dol_strlen($currencyindocinfo) == 3) {
				$tmparray['currency_code'] = $currencyindocinfo;
			}

			// Note
			if (!empty($json['notes'])) {
				if (is_scalar($json['notes'])) {
					$tmparray['note_public'] = $json['notes'];
				} elseif (is_array($json['notes'])) {
					// Loop on each note
					$tmparray['note_public'] = '';
					foreach ($json['notes'] as $val) {
						if (is_scalar($val)) {
							$tmparray['note_public'] = dol_concat($tmparray['note_public'], $val);
						} elseif (is_array($val)) {
							foreach ($val as $val2) {
								if (is_scalar($val2)) {
									$tmparray['note_public'] = dol_concat($tmparray['note_public'], $val2);
								}
							}
						}
					}
				}
			}

			// Vendor
			if (!empty($json['document_info']['vendor'])) {
				$arrayforthirdparty = $json['document_info']['vendor'];
			} elseif (!empty($json['vendor'])) {
				$arrayforthirdparty = $json['vendor'];
			} elseif (!empty($json['issuer'])) {
				$arrayforthirdparty = $json['issuer'];
			}
			if (!empty($arrayforthirdparty)) {
				if (!empty($arrayforthirdparty['name'])) {
					$tmparray['vendor_name'] = $arrayforthirdparty['name'];
				}
				if (!empty($arrayforthirdparty['siren'])) {
					$tmparray['vendor_profid1'] = $arrayforthirdparty['siren'];
				}
				if (!empty($arrayforthirdparty['siret'])) {
					$tmparray['vendor_profid2'] = $arrayforthirdparty['siret'];
				}
				if (!empty($arrayforthirdparty['email'])) {
					$tmparray['vendor_email'] = $arrayforthirdparty['email'];
				}
				if (!empty($arrayforthirdparty['professional_id'])) {
					$tmparray['vendor_profid1'] = $arrayforthirdparty['professional_id']['siren'];
				}
				if (!empty($arrayforthirdparty['vat_number'])) {
					$tmparray['vendor_vat_number'] = $arrayforthirdparty['vat_number'];
				} elseif (!empty($arrayforthirdparty['vatnumber'])) {
					$tmparray['vendor_vat_number'] = $arrayforthirdparty['vatnumber'];
				} elseif (!empty($arrayforthirdparty['tva_num'])) {
					$tmparray['vendor_vat_number'] = $arrayforthirdparty['tva_num'];
				}
				if (!empty($arrayforthirdparty['address'])) {
					if (is_array($arrayforthirdparty['address'])) {
						// The address may be returned as an array with its parts separated
						$vendoraddress = $arrayforthirdparty['address'];
						if (!empty($vendoraddress['street'])) {
							$tmparray['vendor_address'] = $vendoraddress['street'];
						}
						if (!empty($vendoraddress['postal_code'])) {
							$tmparray['vendor_zip'] = $vendoraddress['postal_code'];
						}
						if (!empty($vendoraddress['city'])) {
							$tmparray['vendor_town'] = $vendoraddress['city'];
						}
						if (!empty($vendoraddress['country_code'])) {
							$tmparray['vendor_country'] = $vendoraddress['country_code'];
						} elseif (!empty($vendoraddress['country'])) {
							$tmparray['vendor_country'] = $vendoraddress['country'];
						}
					} else {
						$tmparray['vendor_address'] = $arrayforthirdparty['address'];
					}
				}
				// If no country found, guess it from the prefix of an intra-community VAT number (EL is the VAT prefix of Greece)
				if (empty($tmparray['vendor_country']) && !empty($tmparray['vendor_vat_number']) && is_string($tmparray['vendor_vat_number'])
					&& preg_match('/^([A-Z]{2})[0-9A-Z]/', dol_strtoupper(str_replace(array(' ', '.', '-'), '', $tmparray['vendor_vat_number'])), $reg)) {
					$tmparray['vendor_country'] = ($reg[1] == 'EL' ? 'GR' : $reg[1]);
				}
				if (!empty($arrayforthirdparty['phone'])) {
					$tmparray['vendor_phone'] = $arrayforthirdparty['phone'];
				} elseif (!empty($arrayforthirdparty['phone_number'])) {
					$tmparray['vendor_phone'] = $arrayforthirdparty['phone_number'];
				}
			}

			// Items
			if (empty($json['items'])) {
				if (!empty($json['summary']['subtotal_excluding_tax'])) {
					$tmparray['description'] = 'Undefined';
					$tmparray['total_ht'] = (float) $json['summary']['subtotal_excluding_tax'];
					$tmparray['vat_rate'] =  (float) $json['summary']['tax']['rate'];
				}
			} else {
				$i = 0;
				foreach ($json['items'] as $item) {
					$i++;
					$tmparray['lines'][$i] = array();

					if (!empty($item['description'])) {
						$tmparray['lines'][$i]['desc'] = $item['description'];
					} elseif (!empty($item['service']) && is_string($item['service'])) {
						$tmparray['lines'][$i]['desc'] = $item['service'];
					}

					$tmparray['lines'][$i]['qty'] = $item['quantity'] ?? 1;
					$tmparray['lines'][$i]['vat_rate'] = $item['tax']['vat_rate'] ?? ($item['vat_rate'] ?? ($item['vatrate'] ?? null));
					$tmparray['lines'][$i]['total_vat'] = $item['tax']['amount'] ?? null;
					$tmparray['lines'][$i]['subprice'] = $item['unit_price'] ?? null;
					$tmparray['lines'][$i]['total_ht'] = $item['total_excluding_tax'] ?? null;
					$tmparray['lines'][$i]['total_ttc'] = $item['total_including_tax'] ?? null;

					if (!empty($item['period_start'])) {
						$tmparray['lines'][$i]['date_start'] = dol_stringtotime($item['period_start'], 'tzuserrel');
					}
					if (!empty($item['period_end'])) {
						$tmparray['lines'][$i]['date_end'] = dol_stringtotime($item['period_end'], 'tzuserrel');
					}
					if (!empty($item['period']) && !empty($item['period']['start_date'])) {
						$tmparray['lines'][$i]['date_start'] = dol_stringtotime($item['period']['start_date'], 'tzuserrel');
					}
					if (!empty($item['period']) && !empty($item['period']['end_date'])) {
						$tmparray['lines'][$i]['date_end'] = dol_stringtotime($item['period']['end_date'], 'tzuserrel');
					}
				}
			}

			if (!empty($json['summary'])) {
				// The AI service may use different key names for the same data
				$tmparray['total_ht'] = $json['summary']['total_excluding_tax'] ?? ($json['summary']['total_excl_tax'] ?? ($json['summary']['total_ht'] ?? ($json['summary']['subtotal'] ?? null)));
				$tmparray['vat_rate'] = $json['summary']['tax_rate'] ?? ($json['summary']['vat_rate'] ?? ((isset($json['summary']['tax']) && is_array($json['summary']['tax'])) ? ($json['summary']['tax']['rate'] ?? null) : null));
				$tmparray['total_ttc'] = $json['summary']['total_including_tax'] ?? ($json['summary']['total_incl_tax'] ?? ($json['summary']['total_ttc'] ?? ($json['summary']['total'] ?? null)));
			}

			// If no global VAT rate found, use the VAT rate of lines when all lines have the same one
			if (!isset($tmparray['vat_rate']) && !empty($tmparray['lines'])) {
				$vatratesoflines = array_unique(array_map('strval', array_filter(array_column($tmparray['lines'], 'vat_rate'), 'is_numeric')));
				if (count($vatratesoflines) == 1 && count(array_filter(array_column($tmparray['lines'], 'vat_rate'), 'is_numeric')) == count($tmparray['lines'])) {
					$tmparray['vat_rate'] = (float) reset($vatratesoflines);
				}
			}
		} elseif ($type == 'salary') {
			// The AI service may use different key names for the same data, so we test several of them
			$docinfo = (isset($json['document_info']) && is_array($json['document_info'])) ? $json['document_info'] : array();
			$employee = (isset($json['employee']) && is_array($json['employee'])) ? $json['employee'] : array();
			$summary = (isset($json['summary']) && is_array($json['summary'])) ? $json['summary'] : array();

			if (!empty($employee['name']) && is_string($employee['name'])) {
				$tmparray['employee_name'] = $employee['name'];
			}
			if (!empty($docinfo['title']) && is_string($docinfo['title'])) {
				$tmparray['label'] = $docinfo['title'];
			}

			// Dates (period of salary and payment date)
			$arraydatekeys = array(
				'period_start' => array('period_start', 'start_date', 'date_start'),
				'period_end' => array('period_end', 'end_date', 'date_end'),
				'payment_date' => array('payment_date', 'date_payment', 'paid_on')
			);
			foreach ($arraydatekeys as $keydest => $keyssrc) {
				foreach ($keyssrc as $keysrc) {
					if (!empty($docinfo[$keysrc]) && is_string($docinfo[$keysrc]) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $docinfo[$keysrc])) {
						$tmparray[$keydest] = dol_stringtotime($docinfo[$keysrc], 'tzuserrel');
						break;
					}
				}
			}

			// Amounts
			$tmparray['gross_salary'] = $summary['gross_salary'] ?? ($summary['gross_pay'] ?? ($summary['gross'] ?? null));
			$tmparray['net_to_pay'] = $summary['net_to_pay'] ?? ($summary['net_pay'] ?? ($summary['net_paid'] ?? ($summary['net_salary'] ?? null)));

			$currency = (isset($docinfo['currency_code']) && is_string($docinfo['currency_code'])) ? $docinfo['currency_code'] : '';
			if (dol_strlen($currency) == 3) {
				$tmparray['currency_code'] = $currency;
			}
		} elseif ($type == 'social_contribution') {
			// The AI service may use different key names for the same data, so we test several of them
			$docinfo = (isset($json['document_info']) && is_array($json['document_info'])) ? $json['document_info'] : array();
			$summary = (isset($json['summary']) && is_array($json['summary'])) ? $json['summary'] : array();

			foreach (array('title' => 'label', 'organization' => 'organization', 'reference' => 'reference') as $keysrc => $keydest) {
				if (!empty($docinfo[$keysrc]) && is_string($docinfo[$keysrc])) {
					$tmparray[$keydest] = $docinfo[$keysrc];
				}
			}
			if (!empty($json['employee']['name']) && is_string($json['employee']['name'])) {
				$tmparray['employee_name'] = $json['employee']['name'];
			}

			// Dates (end of period the tax is related to, and due date)
			$arraydatekeys = array(
				'period_start' => array('period_start', 'start_date'),
				'period_end' => array('period_end', 'end_date'),
				'due_date' => array('due_date', 'payment_date', 'date_limit')
			);
			foreach ($arraydatekeys as $keydest => $keyssrc) {
				foreach ($keyssrc as $keysrc) {
					if (!empty($docinfo[$keysrc]) && is_string($docinfo[$keysrc]) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $docinfo[$keysrc])) {
						$tmparray[$keydest] = dol_stringtotime($docinfo[$keysrc], 'tzuserrel');
						break;
					}
				}
			}

			// Amount
			$tmparray['amount'] = $summary['amount_to_pay'] ?? ($summary['total_to_pay'] ?? ($summary['amount'] ?? ($summary['total'] ?? null)));

			$currency = (isset($docinfo['currency_code']) && is_string($docinfo['currency_code'])) ? $docinfo['currency_code'] : '';
			if (dol_strlen($currency) == 3) {
				$tmparray['currency_code'] = $currency;
			}
		} elseif ($type == 'expense') {
			// The AI service may use different key names for the same data, so we test several of them
			$docinfo = (isset($json['document_info']) && is_array($json['document_info'])) ? $json['document_info'] : array();
			$summary = (isset($json['summary']) && is_array($json['summary'])) ? $json['summary'] : array();

			foreach (array('merchant' => 'merchant', 'title' => 'label', 'category' => 'category') as $keysrc => $keydest) {
				if (!empty($docinfo[$keysrc]) && is_string($docinfo[$keysrc])) {
					$tmparray[$keydest] = $docinfo[$keysrc];
				}
			}

			// Date of expense
			foreach (array('date', 'expense_date', 'issue_date') as $keysrc) {
				if (!empty($docinfo[$keysrc]) && is_string($docinfo[$keysrc]) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $docinfo[$keysrc])) {
					$tmparray['date'] = dol_stringtotime($docinfo[$keysrc], 'tzuserrel');
					break;
				}
			}

			// Amounts. If VAT rate is not provided, we try to calculate it from amounts.
			$tmparray['total_ttc'] = $summary['total_including_tax'] ?? ($summary['total_ttc'] ?? ($summary['total'] ?? null));
			$tmparray['total_ht'] = $summary['total_excluding_tax'] ?? ($summary['total_ht'] ?? null);
			$tmparray['vat_rate'] = $summary['vat_rate'] ?? ($summary['tax_rate'] ?? null);
			$vatamount = $summary['vat_amount'] ?? ($summary['tax_amount'] ?? null);
			if (!is_numeric($tmparray['vat_rate']) && is_numeric($vatamount) && is_numeric($tmparray['total_ht']) && $tmparray['total_ht'] > 0) {
				$tmparray['vat_rate'] = round(100 * (float) $vatamount / (float) $tmparray['total_ht'], 1);
			}

			$currency = (isset($docinfo['currency_code']) && is_string($docinfo['currency_code'])) ? $docinfo['currency_code'] : '';
			if (dol_strlen($currency) == 3) {
				$tmparray['currency_code'] = $currency;
			}
		}

		return $tmparray;
	}
}
