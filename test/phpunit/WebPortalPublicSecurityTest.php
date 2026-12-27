<?php
/* Copyright (C) 2026       Alex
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
 * \file       test/phpunit/WebPortalPublicSecurityTest.php
 * \ingroup    test
 * \brief      PHPUnit tests for webportal and eventorganization public pages security (#44860).
 */

use PHPUnit\Framework\TestCase;

/**
 * Class WebPortalPublicSecurityTest
 *
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class WebPortalPublicSecurityTest extends TestCase
{
	/**
	 * @var string
	 */
	private $root;

	/**
	 * Set up root path.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		$this->root = dirname(__DIR__, 2);
	}

	/**
	 * Run htdocs/public/webportal/logout.php in an isolated PHP subprocess with a stubbed
	 * webportal.main.inc.php and active session to verify runtime CSRF token validation.
	 *
	 * @param  array<string,string> $getParams     Simulated $_GET parameters
	 * @param  string               $sessionToken  Expected $_SESSION['token']
	 * @return array<string,mixed>                 Decoded JSON result from subprocess
	 */
	private function runLogoutInSubprocess(array $getParams, $sessionToken = 'valid_csrf_token_123')
	{
		$tmpDir = sys_get_temp_dir() . '/dolibarr_logout_test_' . uniqid('', true);
		mkdir($tmpDir, 0700, true);

		$logoutSrc = file_get_contents($this->root . '/htdocs/public/webportal/logout.php');
		file_put_contents($tmpDir . '/logout.php', $logoutSrc);

		$stubMain = <<<'PHP'
<?php
if (!function_exists('GETPOST')) {
	function GETPOST($paramname, $check = 'alphanohtml', $method = 0)
	{
		return isset($_GET[$paramname]) ? $_GET[$paramname] : '';
	}
}
if (!function_exists('dol_syslog')) {
	function dol_syslog($message, $level = 0)
	{
	}
}
if (!class_exists('Context')) {
	class Context
	{
		public $rootUrl = 'http://localhost/webportal/';
		public static function getInstance()
		{
			return new self();
		}
	}
}
$db = new class {
	public $closed = false;
	public function close()
	{
		$this->closed = true;
	}
};
PHP;
		file_put_contents($tmpDir . '/webportal.main.inc.php', $stubMain);

		$runner = <<<'PHP'
<?php
$tmpDir = $argv[1];
$_GET = json_decode($argv[2], true);
$sessionToken = $argv[3];

ini_set('session.use_cookies', '0');
session_save_path($tmpDir);
session_start();
$_SESSION['token'] = $sessionToken;
$_SESSION['webportal_logged_thirdparty_account_id'] = 42;

register_shutdown_function(function () {
	$status = http_response_code();
	if ($status === false) {
		$status = 200;
	}
	echo "\n__RESULT__" . json_encode(array(
		'http_status' => $status,
		'session_active' => (session_status() === PHP_SESSION_ACTIVE),
		'logged_id_present' => isset($_SESSION['webportal_logged_thirdparty_account_id']),
	));
});

ob_start();
include $tmpDir . '/logout.php';
$body = ob_get_clean();
PHP;
		file_put_contents($tmpDir . '/runner.php', $runner);

		$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpDir . '/runner.php')
			. ' ' . escapeshellarg($tmpDir)
			. ' ' . escapeshellarg(json_encode($getParams))
			. ' ' . escapeshellarg($sessionToken);

		$output = array();
		$exitCode = 0;
		exec($cmd . ' 2>&1', $output, $exitCode);
		$joined = implode("\n", $output);

		// Clean up temp directory
		foreach (glob($tmpDir . '/*') as $f) {
			@unlink($f);
		}
		@rmdir($tmpDir);

		$pos = strrpos($joined, '__RESULT__');
		$this->assertNotFalse($pos, 'Expected __RESULT__ marker in subprocess output: ' . $joined);
		$json = substr($joined, $pos + strlen('__RESULT__'));
		$decoded = json_decode($json, true);
		$this->assertIsArray($decoded, 'Expected valid JSON result from subprocess: ' . $joined);

		return $decoded;
	}

	/**
	 * (a) GET logout.php without CSRF token must return 403 and preserve the active session.
	 *
	 * @return void
	 */
	public function testLogoutRejectsMissingCsrfToken()
	{
		$res = $this->runLogoutInSubprocess(array('noredirect' => '1'));

		$this->assertSame(403, $res['http_status']);
		$this->assertTrue($res['session_active']);
		$this->assertTrue($res['logged_id_present']);
	}

	/**
	 * (a) GET logout.php with invalid CSRF token must return 403 and preserve the active session.
	 *
	 * @return void
	 */
	public function testLogoutRejectsInvalidCsrfToken()
	{
		$res = $this->runLogoutInSubprocess(array('token' => 'wrong_token', 'noredirect' => '1'));

		$this->assertSame(403, $res['http_status']);
		$this->assertTrue($res['session_active']);
		$this->assertTrue($res['logged_id_present']);
	}

	/**
	 * (a) GET logout.php with errorcode=InvalidToken must return 403 and preserve the active session.
	 *
	 * @return void
	 */
	public function testLogoutRejectsInvalidTokenErrorCode()
	{
		$res = $this->runLogoutInSubprocess(array(
			'token' => 'valid_csrf_token_123',
			'errorcode' => 'InvalidToken',
			'noredirect' => '1',
		));

		$this->assertSame(403, $res['http_status']);
		$this->assertTrue($res['session_active']);
		$this->assertTrue($res['logged_id_present']);
	}

	/**
	 * (a) GET logout.php with valid CSRF token must destroy the session and unset login state.
	 *
	 * @return void
	 */
	public function testLogoutAcceptsValidCsrfToken()
	{
		$res = $this->runLogoutInSubprocess(array(
			'token' => 'valid_csrf_token_123',
			'noredirect' => '1',
		));

		$this->assertNotSame(403, $res['http_status']);
		$this->assertFalse($res['session_active']);
		$this->assertFalse($res['logged_id_present']);
	}

	/**
	 * (a) menu.tpl.php must pass CSRF token to logout.php.
	 *
	 * @return void
	 */
	public function testMenuPassesCsrfTokenToLogout()
	{
		$menuSrc = file_get_contents($this->root . '/htdocs/public/webportal/tpl/menu.tpl.php');
		$this->assertStringContainsString("logout.php?token=' . newToken()", $menuSrc);
	}

	/**
	 * (b) errors.tpl.php must HTML-escape error messages at runtime.
	 *
	 * @return void
	 */
	public function testErrorsTemplateEscapesHtml()
	{
		if (!function_exists('dol_escape_htmltag')) {
			/**
			 * Minimal stub for dol_escape_htmltag in unit test.
			 *
			 * @param string $s String to escape
			 * @return string Escaped string
			 */
			function dol_escape_htmltag($s)
			{
				return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
			}
		}

		$context = new class {
			public $errors = array('<script>alert("xss")</script>');

			/**
			 * Clear accumulated errors.
			 *
			 * @return void
			 */
			public function clearErrors()
			{
				$this->errors = array();
			}
		};

		ob_start();
		include $this->root . '/htdocs/public/webportal/tpl/errors.tpl.php';
		$rendered = ob_get_clean();

		$this->assertStringNotContainsString('<script>alert("xss")</script>', $rendered);
		$this->assertStringContainsString('&lt;script&gt;', $rendered);
	}

	/**
	 * (c) viewimage.controller.class.php must keep MAIN_SECURITY_FORCECSP and remove dead NOCSRFCHECK/NOTOKENRENEWAL defines.
	 *
	 * @return void
	 */
	public function testViewImageControllerDefines()
	{
		$src = file_get_contents($this->root . '/htdocs/webportal/controllers/viewimage.controller.class.php');
		$this->assertStringContainsString("define('MAIN_SECURITY_FORCECSP'", $src);
		$this->assertStringNotContainsString("define('NOCSRFCHECK'", $src);
		$this->assertStringNotContainsString("define('NOTOKENRENEWAL'", $src);
	}

	/**
	 * (d) context.class.php must strip CR/LF from login before dol_syslog().
	 *
	 * @return void
	 */
	public function testContextSanitizesLoginForSyslog()
	{
		$src = file_get_contents($this->root . '/htdocs/webportal/class/context.class.php');
		$this->assertSame(1, preg_match('/str_replace\s*\(\s*array\s*\(\s*"\\\\r"\s*,\s*"\\\\n"\s*\)/', $src));
	}

	/**
	 * (e) webportal.main.inc.php must regenerate session ID after thirdparty and member login.
	 *
	 * @return void
	 */
	public function testWebPortalRegeneratesSessionIdOnLogin()
	{
		$src = file_get_contents($this->root . '/htdocs/public/webportal/webportal.main.inc.php');
		$this->assertGreaterThanOrEqual(2, substr_count($src, 'session_regenerate_id(true)'));
	}

	/**
	 * (f) subscriptionok.php must not log raw POST values at LOG_DEBUG.
	 *
	 * @return void
	 */
	public function testSubscriptionOkDoesNotLogRawPostValues()
	{
		$src = file_get_contents($this->root . '/htdocs/public/eventorganization/subscriptionok.php');
		$this->assertStringNotContainsString('$tracepost .= "$k - $v', $src);
	}
}
