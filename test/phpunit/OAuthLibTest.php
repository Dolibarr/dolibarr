<?php

/**
 * \file       test/phpunit/OAuthLibTest.php
 * \ingroup    test
 * \brief      Tests for mobile OAuth state handling
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../htdocs/core/lib/oauth.lib.php';

/**
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */
class OAuthLibTest extends TestCase
{
	private $previousConf;

	/**
	 * Save the global configuration and initialize a browser fixture
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;
		$this->previousConf = $conf;
		$conf = new stdClass();
		$conf->browser = new stdClass();
		$conf->browser->ua = '';
	}

	/**
	 * Restore the global configuration
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;
		$conf = $this->previousConf;
	}

	/**
	 * Test mobile OAuth nonce validation
	 *
	 * @return void
	 */
	public function testNonceValidation()
	{
		$this->assertTrue(isValidMobileAppOAuthStateNonce(str_repeat('a', 64)));
		$this->assertTrue(isValidMobileAppOAuthStateNonce(str_repeat('0123456789abcdef', 4)));
		$this->assertFalse(isValidMobileAppOAuthStateNonce(str_repeat('a', 63)));
		$this->assertFalse(isValidMobileAppOAuthStateNonce(str_repeat('A', 64)));
		$this->assertFalse(isValidMobileAppOAuthStateNonce(str_repeat('g', 64)));
		$this->assertFalse(isValidMobileAppOAuthStateNonce(null));
		$this->assertFalse(isValidMobileAppOAuthStateNonce(array()));
	}

	/**
	 * Test that browser OAuth states are preserved
	 *
	 * @return void
	 */
	public function testBrowserStateIsUnchanged()
	{
		$state = 'forlogin-openid,email,profile-0123456789abcdef~browser-value';
		$result = parseMobileAppOAuthState($state);
		$this->assertTrue($result['valid']);
		$this->assertFalse($result['ismobileapphandoff']);
		$this->assertSame($state, $result['stateforoauth']);
		$this->assertSame($state, $result['stateforparsing']);
		$this->assertSame('', $result['mobileappstate']);
	}

	/**
	 * Test the initial mobile state before nonce injection
	 *
	 * @return void
	 */
	public function testInitialMobileStateHasNoNonceYet()
	{
		$state = 'forlogin-openid,email,profile-0123456789abcdef-mobileapp';
		$result = parseMobileAppOAuthState($state);
		$this->assertTrue($result['valid']);
		$this->assertTrue($result['ismobileapphandoff']);
		$this->assertSame($state, $result['stateforoauth']);
		$this->assertSame('forlogin-openid,email,profile-0123456789abcdef', $result['stateforparsing']);
		$this->assertSame('', $result['mobileappstate']);
	}

	/**
	 * Test nonce extraction and base state preservation
	 *
	 * @return void
	 */
	public function testMobileStateSplitsNonceAndPreservesBaseState()
	{
		$base = 'forlogin-openid,email,profile-0123456789abcdef-mobileapp';
		$nonce = str_repeat('a', 64);
		$result = parseMobileAppOAuthState($base.'~'.$nonce);
		$this->assertTrue($result['valid']);
		$this->assertTrue($result['ismobileapphandoff']);
		$this->assertSame($base, $result['stateforoauth']);
		$this->assertSame('forlogin-openid,email,profile-0123456789abcdef', $result['stateforparsing']);
		$this->assertSame($nonce, $result['mobileappstate']);
	}

	/**
	 * Test rejection of malformed mobile OAuth states
	 *
	 * @return void
	 */
	public function testInvalidMobileStatesAreRejected()
	{
		$base = 'forlogin-openid,email,profile-0123456789abcdef-mobileapp';
		$nonce = str_repeat('a', 64);
		$result = parseMobileAppOAuthState($base.'~short');
		$this->assertFalse($result['valid']);
		$result = parseMobileAppOAuthState($base.'~'.str_repeat('A', 64));
		$this->assertFalse($result['valid']);
		$result = parseMobileAppOAuthState($base.'~'.$nonce.'~'.$nonce);
		$this->assertFalse($result['valid']);
		$result = parseMobileAppOAuthState($base.'~');
		$this->assertFalse($result['valid']);
	}

	/**
	 * Test handoff token binding to session and nonce
	 *
	 * @return void
	 */
	public function testHandoffTokenStateRequiresSessionAndNonce()
	{
		$base = 'forlogin-openid,email,profile-0123456789abcdef-mobileapp';
		$nonce = str_repeat('a', 64);
		$tokenstate = $base.'~'.$nonce;
		$this->assertTrue(isValidMobileAppOAuthHandoffTokenState($tokenstate, $base, $nonce));
		$this->assertFalse(isValidMobileAppOAuthHandoffTokenState($tokenstate, $base.'-other', $nonce));
		$this->assertFalse(isValidMobileAppOAuthHandoffTokenState($tokenstate, $base, str_repeat('b', 64)));
		$this->assertFalse(isValidMobileAppOAuthHandoffTokenState($tokenstate, '', $nonce));
		$this->assertFalse(isValidMobileAppOAuthHandoffTokenState($tokenstate, $base, 'short'));
	}

	/**
	 * Test mobile handoff version negotiation
	 *
	 * @return void
	 */
	public function testHandoffVersionNegotiation()
	{
		global $conf;
		$conf->browser->ua = 'Mozilla/5.0';
		$this->assertSame('browser', getMobileAppOAuthHandoffStatus());

		$conf->browser->ua = 'DoliDroid/3.0.70 - Android front-end';
		$this->assertSame('unsupported', getMobileAppOAuthHandoffStatus());

		$conf->browser->ua = 'DoliDroid/3.0.72 - Android front-end';
		$this->assertSame('supported', getMobileAppOAuthHandoffStatus());
	}
}
