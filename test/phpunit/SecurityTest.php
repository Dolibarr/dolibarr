<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/SecurityTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf, $user, $langs, $db, $mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';

if (! defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (! defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (! defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (! defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1'); // If there is no menu to show
}
if (! defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1'); // If we don't need to load the html.form.class.php
}
if (! defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (! defined("NOLOGIN")) {
	define("NOLOGIN", '1');       // If this page is public (can be called outside logged session)
}
if (! defined("NOSESSION")) {
	define("NOSESSION", '1');
}

require_once dirname(__FILE__).'/../../htdocs/main.inc.php';	// We force include of main.inc.php instead of master.inc.php even if we are in CLI mode because it contains a lot of security components we want to test.
require_once dirname(__FILE__).'/../../htdocs/core/lib/security.lib.php';
require_once dirname(__FILE__).'/../../htdocs/blockedlog/lib/securitycore.lib.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/security2.lib.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/files.lib.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


print "PHP Version: ".phpversion()."\n";
print "Memory limit: ". ini_get('memory_limit')."\n";


/**
 * Class for PHPUnit tests
 *
 * #LNE1-QU2507-0005
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class SecurityTest extends CommonClassTest
{
	/**
	 * testSetLang
	 *
	 * @return string
	 */
	public function testSetLang()
	{
		global $conf;
		$conf = $this->savconf;

		$tmplangs = new Translate('', $conf);

		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = "' malicious text with quote";
		$tmplangs->setDefaultLang('auto');
		print __METHOD__.' $tmplangs->defaultlang='.$tmplangs->defaultlang."\n";
		$this->assertEquals($tmplangs->defaultlang, 'malicioustextwithquote_MALICIOUSTEXTWITHQUOTE');
	}



	/**
	 * testDolEncryptDolDecrypt
	 *
	 * @return  void
	 */
	public function testDolEncryptDolDecrypt()
	{
		$s = 'simple string with no special char a..z 1..0';
		$es = dolEncrypt($s);
		$news = dolDecrypt($es);

		print __METHOD__.' testDolEncryptDolDecrypt '.$s.' ==> '.$es.' ==> '.$news."\n";
		$this->assertEquals($news, $s);


		$s = 'string with à é ç';
		$es = dolEncrypt($s);
		$news = dolDecrypt($es);

		print __METHOD__.' testDolEncryptDolDecrypt '.$s.' ==> '.$es.' ==> '.$news."\n";
		$this->assertEquals($news, $s);
	}


	/**
	 * testSqlAndScriptInjectWithPHPUnit
	 *
	 * @return  void
	 */
	public function testSqlAndScriptInjectWithPHPUnit()
	{
		// Run tests
		// More on https://www.owasp.org/index.php/XSS_Filter_Evasion_Cheat_Sheet

		// Should be OK
		$expectedresult = 0;

		/*
		$test = '';
		$result=testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual(0, $result, 'Error on testSqlAndScriptInject kkk');
		*/

		$_SERVER["PHP_SELF"] = '/DIR WITH SPACE/htdocs/admin/index.php';
		$result = testSqlAndScriptInject($_SERVER["PHP_SELF"], 2);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for PHP_SELF that should be ok');

		$test = 'This is a < inside string with < and > also and tag like <a> before the >';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject expected 0b');

		$test = 'This is the union of all for the selection of the best';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject expected 0c');

		$test = '/user/perms.php?id=1&action=addrights&entity=1&rights=123&confirm=yes&token=123456789&updatedmodulename=lmscoursetracking';
		$result = testSqlAndScriptInject($test, 1);
		print "test=".$test." result=".$result."\n";
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject with a valid url');

		// Should detect attack
		$expectedresult = 1;

		$_SERVER["PHP_SELF"] = '/DIR WITH SPACE/htdocs/admin/index.php/<svg>';
		$result = testSqlAndScriptInject($_SERVER["PHP_SELF"], 2);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject for PHP_SELF that should detect XSS');

		$_SERVER["PHP_SELF"] = '/dolibarr/htdocs/admin/index.php/aaa%bbb';
		$result = testSqlAndScriptInject($_SERVER["PHP_SELF"], 2);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject for PHP_SELF that should detect % inside URL');

		$test = 'select @@version';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for SQL1a. Should find an attack on POST param and did not.');

		$test = 'select @@version';
		$result = testSqlAndScriptInject($test, 1);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for SQL1b. Should find an attack on GET param and did not.');

		$test = '... update ... set ... =';
		$result = testSqlAndScriptInject($test, 1);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for SQL2a. Should find an attack on GET param and did not.');

		$test = "delete\nfrom";
		$result = testSqlAndScriptInject($test, 1);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for SQL2b. Should find an attack on GET param and did not.');

		$test = 'action=update& ... set ... =';
		$result = testSqlAndScriptInject($test, 1);
		$this->assertEquals(0, $result, 'Error on testSqlAndScriptInject for SQL2b. Should not find an attack on GET param and did.');

		$test = '... union ... selection ';
		$result = testSqlAndScriptInject($test, 1);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for SQL2c. Should find an attack on GET param and did not.');

		$test = 'j&#x61;vascript:';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for javascript1. Should find an attack and did not.');

		$test = 'j&#x61vascript:';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for javascript2. Should find an attack and did not.');

		$test = 'javascript&colon&#x3B;alert(1)';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject for javascript2');

		$test = "<img src='1.jpg' onerror =javascript:alert('XSS')>";
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa1');

		$test = "<img src='1.jpg' onerror =javascript:alert('XSS')>";
		$result = testSqlAndScriptInject($test, 2);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa2');

		$test = '<IMG SRC=# onmouseover="alert(1)">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa3');
		$test = '<IMG SRC onmouseover="alert(1)">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa4');
		$test = '<IMG onmouseover="alert(1)">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa5');
		$test = '<IMG SRC=/ onerror="alert(1)">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa6');
		$test = '<IMG SRC=" &#14;  javascript:alert(1);">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject aaa7');

		$test = '<IMG SRC=&#106;&#97;&#118;&#97;&#115;&#99;&#114;&#105;&#112;&#116;&#58;&#97;&#108;&#101;&#114;&#116;&#40;&#39;&#88;&#83;&#83;&#39;&#41;>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject bbb');

		$test='<marquee onbeforeintput="alert(1)">';
		$result=testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject onbeforeintput');
		$test='<marquee onbounce="alert(1)">';
		$result=testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject onbounce');

		$test = '<SCRIPT SRC=http://xss.rocks/xss.js></SCRIPT>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject ccc');

		$test = '<IMG SRC="javascript:alert(\'XSS\');">';
		$result = testSqlAndScriptInject($test, 1);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject ddd');

		$test = '<IMG """><SCRIPT>alert("XSS")</SCRIPT>">';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject eee');

		$test = '<!-- Google analytics -->
			<script>
			  (function(i,s,o,g,r,a,m){i[\'GoogleAnalyticsObject\']=r;i[r]=i[r]||function(){
			  (i[r].q=i[r].q||[]).push(arguments)},i[r].l=1*new Date();a=s.createElement(o),
			  m=s.getElementsByTagName(o)[0];a.async=1;a.src=g;m.parentNode.insertBefore(a,m)
			  })(window,document,\'script\',\'https://www.google-analytics.com/analytics.js\',\'ga\');

			  ga(\'create\',\'UA-99999999-9\', \'auto\');
			  ga(\'send\', \'pageview\');

			</script>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject eee');

		$test = "<IMG SRC=\"jav\tascript:alert('XSS');\">";		// Is locked by some browser like chrome because the default directive no-referrer-when-downgrade is sent when requesting the SRC and then refused because of browser protection on img src load without referrer.
		$test = "<IMG SRC=\"jav&#x0D;ascript:alert('XSS');\">";	// Same

		$test = '<SCRIPT/XSS SRC="http://xss.rocks/xss.js"></SCRIPT>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject fff1');
		$test = '<SCRIPT/SRC="http://xss.rocks/xss.js"></SCRIPT>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject fff2');

		// This case seems to be filtered by browsers now.
		$test = '<BODY onload!#$%&()*~+-_.,:;?@[/|\]^`=alert(1)>';
		//$result=testSqlAndScriptInject($test, 0);
		//$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject ggg');

		$test = '<iframe src=http://xss.rocks/scriptlet.html <';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject hhh');

		$test = 'Set.constructor`alert\x281\x29```';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject iii');

		$test = "on<!-- ab\nc -->error=alert(1)";
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject jjj');

		$test = "<img src=x one<a>rror=alert(document.location)";
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject kkk');

		$test = "<a onpointerdown=alert(document.domain)>XSS</a>";
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject lll');

		$test = '<a onscrollend=alert(1) style="display:block;overflow:auto;border:1px+dashed;width:500px;height:100px;"><br><br><br><br><br><span+id=x>test</span></a>';	// Add the char %F6 into the variable
		$result = testSqlAndScriptInject($test, 0);
		//print "test=".$test." result=".$result."\n";
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject mmm');


		$test = "Text with ' encoded with the numeric html entity converted into text entity &#39; (like when submitted by CKEditor)";
		$result = testSqlAndScriptInject($test, 0);	// result must be 0
		$this->assertEquals(0, $result, 'Error on testSqlAndScriptInject mmm, result should be 0 and is not');

		$test = '<a href="j&Tab;a&Tab;v&Tab;asc&NewLine;ri&Tab;pt:&lpar;a&Tab;l&Tab;e&Tab;r&Tab;t&Tab;(document.cookie)&rpar;">XSS</a>';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject nnn, result should be >= 1 and is not');

		$test = "/dolibarr/htdocs/index.php/".chr('246')."abc";	// Add the char %F6 into the variable
		$result = testSqlAndScriptInject($test, 2);
		//print "test=".$test." result=".$result."\n";
		$this->assertGreaterThanOrEqual($expectedresult, $result, 'Error on testSqlAndScriptInject with a non valid UTF8 char');

		$test = '<img onerror<>=alert(document.domain)';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject with an obfuscated string that bypass the WAF');

		$test = '<img onerror<abc>=alert(document.domain)';
		$result = testSqlAndScriptInject($test, 0);
		$this->assertEquals($expectedresult, $result, 'Error on testSqlAndScriptInject with an obfuscated string that bypass the WAF');

		// Can allow the " in GET parameter value
		define("SECURITY_WAF_ALLOW_QUOTES_IN_GET", 1);
		$test = 'aa"bb';
		$result = testSqlAndScriptInject($test, 1);		// Should return 0 = allowed
		$this->assertEquals(0, $result, 'Error on testSqlAndScriptInject with SECURITY_WAF_ALLOW_QUOTES_IN_GET, should return 0, result='.$result);
	}

	/**
	 * testEncodeDecode
	 *
	 * @return int
	 */
	public function testEncodeDecode()
	{
		$stringtotest = "This is a string to test encode/decode. This is a string to test encode/decode. This is a string to test encode/decode.";

		$encodedstring = dol_encode($stringtotest);
		$decodedstring = dol_decode($encodedstring);
		print __METHOD__." encodedstring=".$encodedstring." ".base64_encode($stringtotest)."\n";
		$this->assertEquals($stringtotest, $decodedstring, 'Use dol_encode/decode with no parameter');

		$encodedstring = dol_encode($stringtotest, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
		$decodedstring = dol_decode($encodedstring, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
		print __METHOD__." encodedstring=".$encodedstring." ".base64_encode($stringtotest)."\n";
		$this->assertEquals($stringtotest, $decodedstring, 'Use dol_encode/decode with a key parameter');

		return 0;
	}

	/**
	 * testDolStringOnlyTheseHtmlTags
	 *
	 * @return int
	 */
	public function testDolHTMLEntityDecode()
	{
		$stringtotest = 'a &colon; b &quot; c &#039; d &apos; e &eacute;';
		$decodedstring = dol_html_entity_decode($stringtotest, ENT_QUOTES);
		$this->assertEquals('a &colon; b " c \' d &apos; e é', $decodedstring, 'Function did not sanitize correclty');

		$stringtotest = 'a &colon; b &quot; c &#039; d &apos; e &eacute;';
		$decodedstring = dol_html_entity_decode($stringtotest, ENT_QUOTES | ENT_HTML5);
		$this->assertEquals('a : b " c \' d \' e é', $decodedstring, 'Function did not sanitize correclty');

		return 0;
	}

	/**
	 * testDolStringOnlyTheseHtmlTags
	 *
	 * @return int
	 */
	public function testDolStringOnlyTheseHtmlTags()
	{
		$stringtotest = '<a href="javascript:aaa">bbbڴ';
		$decodedstring = dol_string_onlythesehtmltags($stringtotest, 1, 1, 1);
		$this->assertEquals('<a href="aaa">bbbڴ', $decodedstring, 'Function did not sanitize correctly with test 1');

		$stringtotest = '<a href="java'.chr(0).'script:aaa">bbbڴ';
		$decodedstring = dol_string_onlythesehtmltags($stringtotest, 1, 1, 1);
		$this->assertEquals('<a href="aaa">bbbڴ', $decodedstring, 'Function did not sanitize correctly with test 2');

		$stringtotest = '<a href="javascript&colon;aaa">bbbڴ';
		$decodedstring = dol_string_onlythesehtmltags($stringtotest, 1, 1, 1);
		$this->assertEquals('<a href="aaa">bbbڴ', $decodedstring, 'Function did not sanitize correctly with test 3');

		$stringtotest = 'text <link href="aaa"> text';
		$decodedstring = dol_string_onlythesehtmltags($stringtotest, 1, 1, 1, 0, array(), 0);
		$this->assertEquals('text  text', $decodedstring, 'Function did not sanitize correctly with test 4a');

		$stringtotest = 'text <link href="aaa"> text';
		$decodedstring = dol_string_onlythesehtmltags($stringtotest, 1, 1, 1, 0, array(), 1);
		$this->assertEquals('text <link href="aaa"> text', $decodedstring, 'Function did not sanitize correctly with test 4b');

		$decodedstring = dol_string_onlythesehtmltags('<p  class="x" title="aaa  bbb">a</p><p class=btn-primary>b</p>', 1, 1, 1);
		$this->assertEquals('<p title="aaa  bbb">a</p><p>b</p>', $decodedstring, 'Function did not sanitize correctly with test 5a');

		// Spaces around = are allowed by browsers, but text outside tags must not be modified
		$decodedstring = dol_string_onlythesehtmltags('<p class = "x">per class = 25</p><p CLASS =y title="t">b</p>', 1, 1, 1);
		$this->assertEquals('<p>per class = 25</p><p title="t">b</p>', $decodedstring, 'Function did not sanitize correctly with test 5c');

		// All class attributes of a tag are removed (browsers use the first one, so keeping any of them is a bypass)
		$decodedstring = dol_string_onlythesehtmltags(' class=a <p class="a" title="t" class = "b" class=c>x class=d</p>', 1, 1, 1);
		$this->assertEquals(' class=a <p title="t">x class=d</p>', $decodedstring, 'Function did not sanitize correctly with test 5d');

		$hugeimage = '<img class="big" src="data:image/png;base64,'.str_repeat('A', 2000000).'">';
		$decodedstring = dol_string_onlythesehtmltags('<p class="x">text class=foo</p>'.$hugeimage, 1, 1, 1);
		$this->assertSame('<p>text class=foo</p>'.str_replace(' class="big"', '', $hugeimage), $decodedstring, 'Function must not empty a content with a huge tag (test 5b)');

		$decodedstring = dol_string_onlythesehtmltags('jav&#97;script:alert(1)', 1, 1, 1);
		$this->assertSame('alert(1)', $decodedstring, 'Decimal entity obfuscated javascript: must be stripped');

		$decodedstring = dol_string_onlythesehtmltags('jav&#x61;script:alert(1)', 1, 1, 1);
		$this->assertSame('alert(1)', $decodedstring, 'Hex entity obfuscated javascript: must be stripped');

		$decodedstring = dol_string_onlythesehtmltags('&#0;text', 1, 1, 1);
		$this->assertSame('&#0;text', $decodedstring, 'Null numeric entity must not trigger warning or be decoded');

		return 0;
	}

	/**
	 * testDolStringOnlyTheseHtmlAttributes
	 *
	 * @return int
	 */
	public function testDolStringOnlyTheseHtmlAttributes()
	{
		$stringtotest = 'eée';
		$decodedstring = dol_string_onlythesehtmlattributes($stringtotest);

		//$this->assertEquals('e&eacute;e', $decodedstring, 'Function did not sanitize correctly with test 1');
		$this->assertEquals('eée', $decodedstring, 'Function did not sanitize correctly with test 1');

		$stringtotest = '<div onload="ee"><a href="123"><span class="abc">abc</span></a></div>';
		$decodedstring = dol_string_onlythesehtmlattributes($stringtotest);
		$decodedstring = preg_replace("/\n$/", "", $decodedstring);
		$this->assertEquals('<div><a href="123"><span class="abc">abc</span></a></div>', $decodedstring, 'Function did not sanitize correctly with test 2');

		// Legitimate attributes (id, data-*, aria-*, table attributes) must be kept, bad ones removed
		$stringtotest = '<div id="a1" data-foo="x" data-bar-baz="y" aria-label="z" role="note" onclick="alert(1)"><table border="1"><tr><td colspan="2" rowspan="1" align="center" onmouseover="b">c</td></tr></table><img src="i.png" srcset="j.png 2x" loading="lazy"></div>';
		$decodedstring = dol_string_onlythesehtmlattributes($stringtotest);
		// With PHP 7, saveHTML() of a node always formats output and adds a newline after block elements
		$decodedstring = preg_replace("/>\n/", ">", $decodedstring);
		$this->assertEquals('<div id="a1" data-foo="x" data-bar-baz="y" aria-label="z" role="note"><table border="1"><tr><td colspan="2" rowspan="1" align="center">c</td></tr></table><img src="i.png" loading="lazy"></div>', $decodedstring, 'Function did not sanitize correctly with test 3');

		// With an explicit list, data-* attributes are not added
		$decodedstring = dol_string_onlythesehtmlattributes('<span class="c" data-foo="x">t</span>', array('class'));
		$decodedstring = preg_replace("/\n$/", "", $decodedstring);
		$this->assertEquals('<span class="c">t</span>', $decodedstring, 'Function did not sanitize correctly with test 4');

		// itemprop is allowed by default, srcset, usemap and on* are not
		$decodedstring = dol_string_onlythesehtmlattributes('<img src="i.png" srcset="j.png 2x" itemprop="image" onclick="alert(1)" usemap="#m">');
		$decodedstring = preg_replace("/\n$/", "", $decodedstring);
		$this->assertEquals('<img src="i.png" itemprop="image">', $decodedstring, 'Function did not sanitize correctly with test 5');

		return 0;
	}

	/**
	 * testDolVerifyHash
	 *
	 * @return void
	 */
	public function testDolVerifyHash()
	{
		$hash = dol_hash('mypassword', '3');	// md5
		$this->assertTrue(dol_verifyHash('mypassword', $hash, '3'));
		$this->assertFalse(dol_verifyHash('mypassword2', $hash, '3'));
		$this->assertFalse(dol_verifyHash('', $hash, '3'));

		// Two different strings whose md5 are "0e" followed by digits only: they are equal for a loose comparison (magic hashes)
		$this->assertEquals('0e462097431906509019562988736854', md5('240610708'));
		$this->assertEquals('0e830400451993494058024219903391', md5('QNKCDZO'));
		$this->assertFalse(dol_verifyHash('QNKCDZO', md5('240610708'), '3'), 'Two magic hashes must not match');
		$this->assertTrue(dol_verifyHash('240610708', md5('240610708'), '3'));

		// password_hash is salted: a check must not be done by comparing with a new hash
		$hash = dol_hash('mypassword', 'password_hash');
		$this->assertTrue(dol_verifyHash('mypassword', $hash, 'password_hash'));
		$this->assertTrue(dol_verifyHash('mypassword', $hash, '6'));
		$this->assertFalse(dol_verifyHash('mypassword2', $hash, 'password_hash'));
		$this->assertFalse(dol_verifyHash('', $hash, 'password_hash'));
	}

	/**
	 * testGetRandomPassword
	 *
	 * @return int
	 */
	public function testGetRandomPassword()
	{
		global $conf;

		// This test exercises the 'None' model, so make sure it is not forbidden on the install
		// running the test suite (see isPasswordGenerationNoneForbidden()).
		$savPattern = getDolGlobalString('USER_PASSWORD_GENERATED');
		$savFile = isset($conf->file->restrict_password_generation_none) ? $conf->file->restrict_password_generation_none : null;
		$conf->file->restrict_password_generation_none = 0;

		$genpass1 = getRandomPassword(true);				// Should be a string return by dol_hash (if no option set, will be md5)
		print __METHOD__." genpass1=".$genpass1."\n";
		$this->assertEquals(strlen($genpass1), 32);

		$genpass1 = getRandomPassword(true, array('I'));	// Should be a string return by dol_hash (if no option set, will be md5)
		print __METHOD__." genpass1=".$genpass1."\n";
		$this->assertEquals(strlen($genpass1), 32);

		$conf->global->USER_PASSWORD_GENERATED = 'None';
		$genpass2 = getRandomPassword(false);				// Should return an empty string
		print __METHOD__." genpass2=".$genpass2."\n";
		$this->assertEquals($genpass2, '');

		$conf->global->USER_PASSWORD_GENERATED = 'Standard';
		$genpass3 = getRandomPassword(false);				// Should return a password of 12 chars
		print __METHOD__." genpass3=".$genpass3."\n";
		$this->assertEquals(strlen($genpass3), 12);

		// Restore context
		$conf->global->USER_PASSWORD_GENERATED = $savPattern;
		if ($savFile === null) {
			unset($conf->file->restrict_password_generation_none);
		} else {
			$conf->file->restrict_password_generation_none = $savFile;
		}

		return 0;
	}

	/**
	 * testIsPasswordGenerationNoneForbidden
	 *
	 * @return void
	 */
	public function testIsPasswordGenerationNoneForbidden()
	{
		global $conf, $db, $langs, $user;

		// Save context (backupGlobals is disabled for this test class)
		$savPattern = getDolGlobalString('USER_PASSWORD_GENERATED');
		$savPasswordPattern = getDolGlobalString('USER_PASSWORD_PATTERN');
		$savFile = isset($conf->file->restrict_password_generation_none) ? $conf->file->restrict_password_generation_none : null;

		// By default (no lock), the 'none' model is allowed
		$conf->file->restrict_password_generation_none = 0;
		$this->assertEquals(0, isPasswordGenerationNoneForbidden(), 'none model should be allowed by default');

		// The conf.php variable forbids it
		$conf->file->restrict_password_generation_none = 1;
		$this->assertEquals(1, isPasswordGenerationNoneForbidden(), 'conf.php variable must forbid the none model');

		// With the lock on, an installation still configured with 'none' falls back to 'standard'
		$conf->global->USER_PASSWORD_GENERATED = 'None';
		$genpass = getRandomPassword(false);
		print __METHOD__." genpass=".$genpass."\n";
		$this->assertEquals(12, strlen($genpass), 'forbidden none model must fall back to the 12 chars standard generator');

		// When the lock is on, the 'Perso' model minimum length is floored at 10
		require_once DOL_DOCUMENT_ROOT.'/core/modules/security/generate/modGeneratePassPerso.class.php';

		$conf->file->restrict_password_generation_none = 0;
		$this->assertEquals(1, getPasswordPatternMinLength(), 'no floor on the Perso min length without the lock');

		$conf->file->restrict_password_generation_none = 1;
		$this->assertEquals(10, getPasswordPatternMinLength(), 'Perso min length floored at 10 with the lock');

		// A stored pattern below the floor is clamped at generation/validation time
		$conf->global->USER_PASSWORD_PATTERN = '8;1;1;0;3;1';
		$modperso = new modGeneratePassPerso($db, $conf, $langs, $user);
		$this->assertEquals(10, $modperso->length2, 'stored min length 8 must be clamped to 10 when the lock is on');

		$conf->file->restrict_password_generation_none = 0;
		$modperso = new modGeneratePassPerso($db, $conf, $langs, $user);
		$this->assertEquals(8, $modperso->length2, 'stored min length 8 is kept as is without the lock');

		// Restore context
		$conf->global->USER_PASSWORD_GENERATED = $savPattern;
		$conf->global->USER_PASSWORD_PATTERN = $savPasswordPattern;
		if ($savFile === null) {
			unset($conf->file->restrict_password_generation_none);
		} else {
			$conf->file->restrict_password_generation_none = $savFile;
		}
	}

	/**
	 * testGeneratedPasswordsFollowTheRules
	 *
	 * The 'standard' and 'Perso' generators must give a password that follows their rules, with the random_int() based picking
	 *
	 * @return void
	 */
	public function testGeneratedPasswordsFollowTheRules()
	{
		global $conf, $db, $langs, $user;

		$savPasswordPattern = getDolGlobalString('USER_PASSWORD_PATTERN');

		require_once DOL_DOCUMENT_ROOT.'/core/modules/security/generate/modGeneratePassStandard.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/modules/security/generate/modGeneratePassPerso.class.php';

		$modstandard = new modGeneratePassStandard($db, $conf, $langs, $user);
		$conf->global->USER_PASSWORD_PATTERN = '14;2;3;2;3;0';
		$modperso = new modGeneratePassPerso($db, $conf, $langs, $user);

		for ($i = 0; $i < 30; $i++) {
			$pass = $modstandard->getNewGeneratedPassword();
			$this->assertEquals(12, strlen($pass), 'standard generator must give 12 chars');
			$this->assertEquals(1, preg_match('/^[0-9a-zA-Z]{12}$/', $pass), 'standard generator must give only letters and digits: '.$pass);

			$pass = $modperso->getNewGeneratedPassword();
			$this->assertEquals(14, strlen($pass), 'Perso generator must give 14 chars');
			$this->assertGreaterThanOrEqual(2, preg_match_all('/[A-Z]/', $pass), 'Perso generator must give at least 2 uppercase: '.$pass);
			$this->assertGreaterThanOrEqual(3, preg_match_all('/[0-9]/', $pass), 'Perso generator must give at least 3 digits: '.$pass);
			$this->assertGreaterThanOrEqual(2, preg_match_all('/[^0-9a-zA-Z]/', $pass), 'Perso generator must give at least 2 special chars: '.$pass);
		}

		$conf->global->USER_PASSWORD_PATTERN = $savPasswordPattern;
	}

	/**
	 * testRestrictedArea
	 *
	 * @return void
	 */
	public function testRestrictedArea()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		//$dummyuser=new User($db);
		//$result=restrictedArea($dummyuser,'societe');

		$result = restrictedArea($user, 'societe', 0, '', '', 'fk_soc', 'rowid', 0, 1);
		$this->assertEquals(1, $result);

		// A call with an empty features parameter must refuse the access, even for a user with
		// all the permissions: no permission can be checked, so nothing may be allowed.
		$result = restrictedArea($user, '', 0, '', '', 'fk_soc', 'rowid', 0, 1);
		$this->assertEquals(0, $result, 'restrictedArea() with an empty features parameter must return 0 (access refused)');

		$result = restrictedArea($user, '   ', 0, '', '', 'fk_soc', 'rowid', 0, 1);
		$this->assertEquals(0, $result, 'restrictedArea() with a features parameter of spaces must return 0 (access refused)');

		$result = restrictedArea($user, null, 0, '', '', 'fk_soc', 'rowid', 0, 1);
		$this->assertEquals(0, $result, 'restrictedArea() with a null features parameter must return 0 (access refused)');
	}

	/**
	 * testCheckUserAccessToObjectBank
	 *
	 * @return void
	 */
	public function testCheckUserAccessToObjectBank()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';

		$account = new Account($db);
		$account->ref = 'TSEC'.mt_rand(0, 99999);
		$account->label = 'testCheckUserAccessToObjectBank '.$account->ref;
		$account->type = Account::TYPE_CURRENT;
		$account->currency_code = 'EUR';
		$account->country_id = 1;
		$account->date_solde = dol_now();
		$accountid = $account->create($user);
		$this->assertGreaterThan(0, $accountid, 'Bank account must be created');

		// A user that can not see all third parties, so the access is checked with a sql request
		$restricteduser = new User($db);
		$this->assertEmpty($restricteduser->hasRight('societe', 'client', 'voir'), 'User must not see all third parties');

		$result = checkUserAccessToObject($restricteduser, array('banque'), $accountid);
		$this->assertTrue($result, 'Access to bank account with feature banque');
		$result = checkUserAccessToObject($restricteduser, array('bank'), $accountid);
		$this->assertTrue($result, 'Access to bank account with feature bank, the english name of the module');
	}

	/**
	 * testRestrictedAreaBank
	 *
	 * restrictedArea() accepts 'bank' (the module name given by fetchObjectByElement() for a bank account, used by the
	 * ajax pages like ajaxtooltip.php) as an alias of 'banque': the right to check is banque->lire, nothing else.
	 *
	 * @return void
	 */
	public function testRestrictedAreaBank()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';

		$account = new Account($db);
		$account->ref = 'TSEC'.mt_rand(0, 99999);
		$account->label = 'testRestrictedAreaBank '.$account->ref;
		$account->type = Account::TYPE_CURRENT;
		$account->currency_code = 'EUR';
		$account->country_id = 1;
		$account->date_solde = dol_now();
		$accountid = $account->create($user);
		$this->assertGreaterThan(0, $accountid, 'Bank account must be created');

		try {
			// The right to read bank accounts is enough (whatever the other rights of the module)
			$reader = new User($db);
			$reader->id = $user->id;
			$reader->entity = $user->entity;
			$reader->rights = new stdClass();
			$reader->rights->banque = new stdClass();
			$reader->rights->banque->lire = 1;
			$reader->rights->banque->cheque = 0;
			$this->assertEquals(1, restrictedArea($reader, 'bank', $account, 'bank_account', '', 'fk_soc', 'rowid', 0, 1), 'A user with banque->lire must be allowed with the feature bank');
			$this->assertEquals(1, restrictedArea($reader, 'banque', $account, 'bank_account', '', 'fk_soc', 'rowid', 0, 1), 'A user with banque->lire must be allowed with the feature banque');

			// Without the right to read bank accounts, the access is refused even with the right on cheque receipts
			$reader->rights->banque->lire = 0;
			$reader->rights->banque->cheque = 1;
			$this->assertEquals(0, restrictedArea($reader, 'bank', $account, 'bank_account', '', 'fk_soc', 'rowid', 0, 1), 'A user without banque->lire must be refused with the feature bank');
		} finally {
			$account->delete($user);
		}
	}


	/**
	 * testCheckUserAccessToDocumentObject
	 *
	 * Non regression test: checkUserAccessToDocumentObject() must give to restrictedArea() the table of the object when it differs
	 * from the modulepart (llx_socpeople for contact, llx_fichinter for ficheinter, llx_bom_bom for bom). If not, the check was done
	 * on a table that does not exist, so the access to the documents was always refused.
	 *
	 * @return void
	 */
	public function testCheckUserAccessToDocumentObject()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// The test uses third parties and contacts, interventions and BOMs
		foreach (array('societe', 'ficheinter', 'bom') as $modulename) {
			if (!isModEnabled($modulename)) {
				$this->markTestSkipped('Module '.$modulename.' must be enabled for this test.');
			}
		}

		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
		require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
		require_once DOL_DOCUMENT_ROOT.'/bom/class/bom.class.php';

		$soc = new Societe($db);
		$soc->name = 'testCheckUserAccessToDocumentObject '.mt_rand(0, 99999);
		$soc->client = 1;
		$soc->code_client = -1;
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, 'Third party must be created');

		$contact = new Contact($db);
		$contact->initAsSpecimen();
		$contact->socid = $socid;
		$contactid = $contact->create($user);
		$this->assertGreaterThan(0, $contactid, 'Contact must be created');

		$fichinter = new Fichinter($db);
		$fichinter->initAsSpecimen();
		$fichinter->socid = $socid;
		$fichinterid = $fichinter->create($user);
		$this->assertGreaterThan(0, $fichinterid, 'Intervention must be created');
		$fichinter->fetch($fichinterid);

		$bom = new BOM($db);
		$bom->initAsSpecimen();
		$bom->ref = 'BOMTESTACCESS'.mt_rand(0, 99999);
		$bomid = $bom->create($user);
		$this->assertGreaterThan(0, $bomid, 'BOM must be created');
		$bom->fetch($bomid);

		try {
			// A user with the permissions of the admin user, but who can see only the third parties assigned to him
			$restricteduser = new User($db);
			$restricteduser->fetch($user->id);
			$restricteduser->loadRights();
			$restricteduser->admin = 0;
			$restricteduser->socid = 0;
			$restricteduser->rights->societe->client->voir = 0;

			// The object of a document is found from its subdirectory (ref, or id for contacts), also for previews
			$documentobject = fetchObjectOfDocument('apercuficheinter', $fichinter->ref.'/'.$fichinter->ref.'.pdf_preview.png');
			$this->assertEquals('ficheinter', $documentobject['modulepart'], 'The prefix apercu must be removed from the modulepart');
			$this->assertEquals($fichinterid, (is_object($documentobject['object']) ? $documentobject['object']->id : 0), 'The intervention of the preview must be found');
			$documentobject = fetchObjectOfDocument('contact', $contactid.'/./photo.jpg');
			$this->assertEquals($contactid.'/photo.jpg', $documentobject['original_file'], 'The path must be normalized');
			$this->assertEquals($contactid, (is_object($documentobject['object']) ? $documentobject['object']->id : 0), 'The contact must be found from its id');
			$documentobject = fetchObjectOfDocument('ficheinter', 'NOTEXISTINGREF/NOTEXISTINGREF.pdf');
			$this->assertNull($documentobject['object'], 'No object must be found for an unknown ref');

			$this->assertEquals(0, checkUserAccessToDocumentObject($restricteduser, 'contact', $contactid.'/photo.jpg', 'read'), 'The contact of a third party not assigned to the restricted user must be refused');
			$this->assertEquals(0, checkUserAccessToDocumentObject($restricteduser, 'fichinter', $fichinter->ref.'/'.$fichinter->ref.'.pdf', 'read'), 'The intervention of a third party not assigned to the restricted user must be refused');

			// The restricted user, once he is a sales representative of the third party
			$this->assertGreaterThanOrEqual(0, $soc->add_commercial($user, $restricteduser->id), 'User must be added as sales representative');
			$this->assertEquals(1, checkUserAccessToDocumentObject($restricteduser, 'contact', $contactid.'/photo.jpg', 'read'), 'The sales representative can access the documents of the contact (table llx_socpeople)');
			$this->assertEquals(1, checkUserAccessToDocumentObject($restricteduser, 'fichinter', $fichinter->ref.'/'.$fichinter->ref.'.pdf', 'read'), 'The sales representative can access the documents of the intervention (table llx_fichinter)');

			// A BOM is not linked to a third party, only its entity is checked
			$this->assertEquals(1, checkUserAccessToDocumentObject($restricteduser, 'bom', $bom->ref.'/'.$bom->ref.'.pdf', 'read'), 'The documents of a BOM must be allowed (table llx_bom_bom)');
			$this->assertEquals(1, checkUserAccessToDocumentObject($user, 'bom', $bom->ref.'/'.$bom->ref.'.pdf', 'read'), 'The documents of a BOM must be allowed to the admin user (table llx_bom_bom)');
		} finally {
			$bom->delete($user);
			$fichinter->delete($user);
			$contact->delete($user);
			$soc->delete($socid, $user);
		}
	}

	/**
	 * testDolSanitizeUrl
	 *
	 * @return void
	 */
	public function testDolSanitizeUrl()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$test = 'javascripT&javascript#x3a alert(1)';
		$result = dol_sanitizeUrl($test);
		$this->assertEquals('x3a alert(1)', $result, 'Test on dol_sanitizeUrl A');

		$test = 'javajavascriptscript&cjavascriptolon;alert(1)';
		$result = dol_sanitizeUrl($test);
		$this->assertEquals('alert(1)', $result, 'Test on dol_sanitizeUrl B');

		$test = '/javas:cript/google.com';
		$result = dol_sanitizeUrl($test);
		$this->assertEquals('google.com', $result, 'Test on dol_sanitizeUrl C');

		// A normal relative url is not modified when we accept all urls
		$test = '/comm/propal/card.php?id=23&search_ref=a:b@c;d';
		$result = dol_sanitizeUrl($test, 0);
		$this->assertEquals($test, $result, 'Test on dol_sanitizeUrl D: a url without evil chars is unchanged with type 0');

		// A raw < or > (that a browser never sends in a url) is encoded, so it can not close an html tag or an inline script block
		$test = '/comm/propal/card.php?id=23&x=</script><b>X</b>';
		$result = dol_sanitizeUrl($test, 0);
		$this->assertEquals('/comm/propal/card.php?id=23&x=%3C/script%3E%3Cb%3EX%3C/b%3E', $result, 'Test on dol_sanitizeUrl E: < and > are encoded');

		$test = '/comm/propal/card.php?id=23&x=</script/x';
		$result = dol_sanitizeUrl($test, 0);
		$this->assertEquals('/comm/propal/card.php?id=23&x=%3C/script/x', $result, 'Test on dol_sanitizeUrl F: < is encoded even with no closing >');

		$test = '/x?a=<img src=x onerror=alert(1)>';
		$result = dol_sanitizeUrl($test);
		$this->assertStringNotContainsString('<', $result, 'Test on dol_sanitizeUrl G');
		$this->assertStringNotContainsString('>', $result, 'Test on dol_sanitizeUrl G');
	}

	/**
	 * testDolSanitizeEmail
	 *
	 * @return void
	 */
	public function testDolSanitizeEmail()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$test = 'aaa@mycompany.com <My name>, bbb@mycompany.com <Another name>';
		$result = dol_sanitizeEmail($test);
		$this->assertEquals($test, $result, 'Test on dol_sanitizeEmail A');

		$test = "aaa@mycompany.com <My name>,\nbbb@mycompany.com <Another name>";
		$result = dol_sanitizeEmail($test);
		$this->assertEquals('aaa@mycompany.com <My name>,bbb@mycompany.com <Another name>', $result, 'Test on dol_sanitizeEmail B');

		$test = 'aaa@mycompany.com <My name>,\nbbb@mycompany.com <Another name>';
		$result = dol_sanitizeEmail($test);
		$this->assertEquals('aaa@mycompany.com <My name>,nbbb@mycompany.com <Another name>', $result, 'Test on dol_sanitizeEmail C');

		$test = 'aaa@mycompany.com <My name>, "bcc:bbb"@mycompany.com <Another name>';
		$result = dol_sanitizeEmail($test);
		$this->assertEquals('aaa@mycompany.com <My name>, bccbbb@mycompany.com <Another name>', $result, 'Test on dol_sanitizeEmail D');
	}

	/**
	 * testDolSanitizeFileName
	 *
	 * @return void
	 */
	public function testDolSanitizeFileName()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		//$dummyuser=new User($db);
		//$result=restrictedArea($dummyuser,'societe');

		$result = dol_sanitizeFileName('bad file | evilaction');
		$this->assertEquals('bad file _ evilaction', $result);

		$result = dol_sanitizeFileName('bad file -evilparam --evilparam ---evilparam ----evilparam');
		$this->assertEquals('bad file _evilparam _evilparam _evilparam _evilparam', $result);
	}

	/**
	 * Return the expected error message of dol_eval() for a bad syntax.
	 * The message of DolSafeEval is the same for all errors of syntax, when the message of the other engines gives a detail.
	 *
	 * @param	bool	$issafe		True if the DolSafeEval engine is used
	 * @param	string	$detail		Detail of the error returned by the other engines
	 * @return	string				Expected message
	 */
	private function getBadSyntaxMessage($issafe, $detail)
	{
		return $issafe ? 'Bad string syntax to evaluate' : 'Bad string syntax to evaluate ('.$detail.')';
	}

	/**
	 * testDolEval
	 *
	 * @return void
	 */
	public function testDolEval()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		// Declare classes found into string to evaluate
		include_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
		include_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';


		global $dolibarr_main_use_dol_eval_safe;
		$issafe = !empty($dolibarr_main_use_dol_eval_safe);	// Set by testDolEvalSafe() that calls this test again, so we are sure DolSafeEval has the same protection than the other engines


		$conf->global->MAIN_ALLOW_DOUBLE_COLON_IN_DOL_EVAL = 0;
		$conf->global->MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 1;

		// We force $dolibarr_main_restrict_eval_methods to 2 values, so the code will use the old black-list patterns.
		global $dolibarr_main_restrict_eval_methods;

		foreach (array('', 'getDolGlobalString, getDolGlobalInt, getDolCurrency, getDolEntity, getDolDBType, fetchNoCompute, hasRight, isAdmin, isModEnabled, isStringVarMatching, abs, min, max, round, dol_now, preg_match') as $valparam) {
			$dolibarr_main_restrict_eval_methods = $valparam;
			print "\ndolibarr_main_restrict_eval_methods = ".$dolibarr_main_restrict_eval_methods."\n";

			//$dolibarr_main_restrict_eval_methods = array();


			//$resulttest = dol_eval('((getDolGlobalString("MAIN_USE_ADVANCED_PERMS") ? $user->hasRight("user","group_advance","read") : $user->hasRight("user","user","lire")) || $user->admin) && !(isModEnabled("multicompany") && $conf->entity > 1 && getDolGlobalString("MULTICOMPANY_TRANSVERSE_MODE"))', 1, 0);
			//print "resulttest = ".$resulttest."\n";
			//$this->assertTrue($resulttest);

			$result = dol_eval("('exec') /* */ ('id')");
			print "result = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = dol_eval("('exec')  ('id')");
			print "result = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = dol_eval('1==1', 1, 0);
			print "result1 = ".$result."\n";
			$this->assertTrue($result);

			$result = dol_eval('1==2', 1, 0);
			print "result2 = ".$result."\n";
			$this->assertFalse($result);

			if (empty($dolibarr_main_restrict_eval_methods) && !$issafe) {		// Old mode
				$s = '(($var1 = ne SyntaxErrorOnNew($db)))';
				$result3a = dol_eval($s, 1, 1, '2');
				print "result3a = ".$result3a."\n";
				$this->assertStringContainsString('Exception during evaluation', $result3a, 'The string was not detected as evil : '.$s);

				$s = '((($var1 = new ClassThatDoesNotExists($db)) && ($var1->fetchNoCompute($objectoffield->fk_product) > 0)) ? \'1\' : \'0\')';
				$result3c = dol_eval($s, 1, 1, '2');
				print "result3c = ".$result3c."\n";
				$this->assertStringContainsString('Exception during evaluation', $result3c, 'The string was not detected as evil : '.$s);

				$s = '((($var1 = new SimpleXMLElement()) ? \'1\' : \'0\')';
				$result3d= dol_eval($s, 1, 1, '2');
				print "result3d = ".$result."\n";
				$this->assertStringContainsString('Exception during evaluation', $result3d, 'The string was not detected as evil : '.$s);
			} else {												// New mode for v23+
				$s = '(($var1 = ne SyntaxErrorOnNew($db)))';
				$result3a = dol_eval($s, 1, 1, '2');
				print "result3a = ".$result3a."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate.', $result3a, 'The string was not detected as evil');

				$s = '((($var1 = new ClassThatDoesNotExists($db)) && ($var1->fetchNoCompute($objectoffield->fk_product) > 0)) ? \'1\' : \'0\')';
				$result3c = dol_eval($s, 1, 1, '2');
				print "result3c = ".$result3c."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate', $result3c, 'The string was not detected as evil');

				$s = '((($var1 = new SimpleXMLElement()) ? \'1\' : \'0\')';
				$result3d= dol_eval($s, 1, 1, '2');
				print "result3d = ".$result."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate', $result3d, 'The string was not detected as evil');
			}

			// This next one are okfor syntax and allowance

			$s = '((($var1 = new Project($db)) && ($var1->fetchNoCompute($objectoffield->fk_product) > 0)) ? \'1\' : \'0\')';
			$result3b = dol_eval($s, 1, 1, '2');
			print "result3b = ".$result."\n";
			if ($issafe) {		// DolSafeEval does not accept new nor assignments
				$this->assertStringContainsString('Bad string syntax to evaluate', (string) $result3b);
			} else {
				$this->assertEquals('0', $result3b);
			}

			$s = '(($var1 = new Task($db)) && ($var1->fetchNoCompute($objectoffield->id) > 0) && ($var2 = new Project($db)) && ($var2->fetchNoCompute($var1->fk_project) > 0)) ? $var2->ref : "Parent project not found"';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result3c = ".$result."\n";
			if ($issafe) {
				$this->assertStringContainsString('Bad string syntax to evaluate', $result);
			} else {
				$this->assertEquals('Parent project not found', $result);
			}

			$s = '(($var1 = new Task($db)) && ($var1->fetchNoCompute($objectoffield->id) > 0) && ($var2 = new Project($db)) && ($var2->fetchNoCompute($var1->fk_project) > 0)) ? $var2->ref : \'Parent project not found\'';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result4 = ".$result."\n";
			if ($issafe) {
				$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'Test 4');
			} else {
				$this->assertEquals('Parent project not found', $result, 'Test 4');
			}

			$s = '4 < 5';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result6 = ".$result."\n";
			$this->assertEquals('1', $result, 'Test 5');

			/*
			$s = 'MyClass::MyMethod()';
			$result = dol_eval($s, 1, 1, '2');
			print "result7 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'double : char is forbidden without setting MAIN_ALLOW_DOUBLE_COLON_IN_DOL_EVAL'), $result, 'The string was not detected as evil');
			*/

			/* not allowed. Not a one line eval string
			$result = (string) dol_eval('if ($a == 1) { }', 1, 1);
			print "result4b = ".$result."\n";
			$this->assertEquals('aaa', $result);
			*/

			// Now string not allowed

			if (!$issafe) {		// These 2 rules are rules on chars of the filter of the other engines. DolSafeEval parses the string.
				$s = '4 <5';
				$result = (string) dol_eval($s, 1, 1, '2');		// in mode 2, char < is allowed only if followed by a space
				print "result = ".$result."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'Test 4 <5 - The string was not detected as evil');

				$s = '4 < 5';
				$result = (string) dol_eval($s, 1, 1, '1');		// in mode 1, char < is always forbidden
				print "result = ".$result."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'Test 4 < 5 - The string was not detected as evil');
			}

			$s = '1==\x01';
			$result = dol_eval($s, 1, 1, '1');	// Check that we can't make dol_eval on string containing \ char.
			print "result5 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'found chars that are not chars for a simple one line clean eval string'), $result);

			$s = 'new abc->invoke(\'whoami\')';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			/*          $s = 'new ReflectionFunction(\'abc\')';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');
			*/
			$s = 'new ReflectionFunction(\'abc\')';
			$result = (string) dol_eval($s, 1, 1, '2');
			print "result = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = dol_eval('json_encode(array_map(implode("",["ex","ec"]), ["id"]))', 1, 1, '1');		// result of dol_eval may be an object Closure
			print "result4a = ".json_encode($result)."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'The string was not detected as evil, it should due to the [ char and method "2"');

			$result = dol_eval('json_encode(array_map(implode("",["ex","ec"]), ["id"]))', 1, 1, '2');		// result of dol_eval may be an object Closure
			print "result4b = ".json_encode($result)."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'The string was not detected as evil, it should due to the use of array_map');

			$result = dol_eval('json_encode(array_map(implode("",array("ex","ec"), array("id")))', 1, 1, '1');		// result of dol_eval may be an object Closure
			print "result4c = ".json_encode($result)."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'The string was not detected as evil, it should due to the use of array_map');

			$result = dol_eval('$a=function() { }; $a', 1, 1, '0');		// result of dol_eval may be an object Closure
			print "result5 = ".json_encode($result)."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'The string was not detected as evil');

			$result = dol_eval('$a=function() { }; $a();', 1, 1, '1');
			print "result6 = ".json_encode($result)."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'The string was not detected as evil');

			$result = (string) dol_eval('instruction;', 1, 1);	// ; is not allowed.
			print "result7 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'found chars that are not chars for a simple one line clean eval string'), $result, 'The string was not detected as evil');

			$result = (string) dol_eval('$var1=exec("ls")', 1, 1);
			print "result7 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval('$var1=exec(\'ls\')', 1, 1);
			print "result7 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval('$var1=exec ("ls")', 1, 1);
			print "result8 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval("strrev('metsys') ('whoami')", 1, 1);
			print "result8b = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$conf->global->MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 0;

			$result = (string) dol_eval('$a="test"; $$a;', 1, 0);
			print "result9 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'found chars that are not chars for a simple one line clean eval string'), $result, 'The string was not detected as evil');

			$result = (string) dol_eval('`ls`', 1, 0);
			print "result10 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval("('ex'.'ec')('ls')", 1, 0);	// This will execute exec of ls
			print "result11 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval("('ex'.'ec') /* */ (/* */'ls')", 1, 0);	// This will execute exec of ls
			print "result11 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = (string) dol_eval("sprintf(\"%s%s\", \"ex\", \"ec\")('echo abc')", 1, 0);
			print "result12 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'The string was not detected as evil');

			$result = dol_eval("90402.38+267678+0", 1, 1, 1);
			print "result13 = ".$result."\n";
			$this->assertEquals('358080.38', $result, 'The string was not detected as evil');


			// Must be allowed

			global $mainmenu,$leftmenu;	// Used into following strings to eval

			$leftmenu = 'AAA';
			$result = dol_eval('getDolCurrency() && preg_match(\'/^(AAA|BBB)/\',$leftmenu)', 1, 1, '1');
			print "result = ".$result."\n";
			$this->assertTrue($result);

			// Same with a value that does not match
			$leftmenu = 'XXX';
			$result = dol_eval('getDolCurrency() && preg_match(\'/^(AAA|BBB)/\',$leftmenu)', 1, 1, '1');
			print "result14 = ".$result."\n";
			$this->assertFalse($result);

			$leftmenu = 'AAA';
			$result = dol_eval('getDolCurrency() && isStringVarMatching(\'leftmenu\', \'(AAA|BBB)\')', 1, 1, '1');
			print "result15 = ".$result."\n";
			$this->assertTrue($result);

			$leftmenu = 'XXX';
			$result = dol_eval('getDolCurrency() && isStringVarMatching(\'leftmenu\', \'(AAA|BBB)\')', 1, 1, '1');
			print "result16 = ".$result."\n";
			$this->assertFalse($result);

			$leftmenu = 'XXX';
			$conf->global->MAIN_FEATURES_LEVEL = 1;		// Force for the case option is -1
			$string = '(isModEnabled("user") || isModEnabled("resource")) && getDolGlobalInt("MAIN_FEATURES_LEVEL") >= 0 && preg_match(\'/^(admintools|all|XXX)/\', $leftmenu)';
			$result = dol_eval($string, 1, 1, '1');
			print "result17 = ".$result."\n";
			$this->assertTrue($result);

			$result = dol_eval('1 && getDolGlobalInt("doesnotexist1") && getDolGlobalInt("MAIN_FEATURES_LEVEL")', 1, 0);	// Should return false and not a 'Bad string syntax to evaluate ...'
			print "result18 = ".$result."\n";
			$this->assertFalse($result);

			$mainmenu = 'TTT';
			$leftmenu = 'LLL';
			$result = (string) dol_eval('$mainmenu=\'T2\' && ($mainmenu == \'TTT\')', 1, 0);
			print "result11 = ".$result."\n";
			if ($issafe) {		// DolSafeEval does not accept assignments
				$this->assertStringContainsString('Bad string syntax to evaluate', $result);
			} else {
				$this->assertEquals('1', $result, 'The string was not detected as evil');
			}


			// Test option MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL

			$conf->global->MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 1;

			$mainmenu = 'ex';
			$result = (string) dol_eval('$mainmenu.\'ec\'', 1, 0);
			print "resultconcat1 = ".$result."\n";
			$this->assertStringContainsString('exec', $result, 'With MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL on. we should accept concat');

			$mainmenu = 'ex';
			$leftmenu = 'ec';
			$result = (string) dol_eval("\$mainmenu.\$leftmenu", 1, 0);
			print "resultconcat2 = ".$result."\n";
			$this->assertStringContainsString('exec', $result, 'With MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL on. we should accept concat');

			// Test option MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 0

			$conf->global->MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 0;

			$leftmenu = 'ab';
			$result = (string) dol_eval("(\$leftmenu.'s')", 1, 0);
			print "resultconcat3 = ".$result."\n";
			if ($issafe) {		// A concatenation is harmless with DolSafeEval, a string can never be called as a function
				$this->assertEquals('abs', $result);
			} else {
				$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'dot char is forbidden if not strictly between 2 numbers'), $result, 'Test concat - The string was not reported as a bad syntax when it should');
			}


			// Not allowed

			$conf->global->MAIN_ALLOW_OBFUSCATION_METHODS_IN_DOL_EVAL = 1;

			$leftmenu = 'abs';
			$result = (string) dol_eval('$leftmenu(-5)', 1, 0);
			print "result20 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'mode 1, found a call using "$abc(" or "$abc (" instead of using the direct name of the function'), $result, 'Test 20 - The string was not detected as evil');

			$result = (string) dol_eval('str_replace("z","e","zxzc")("whoami");', 1, 0);
			print "result21 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'Test 21 - The string was not detected as evil');

			$result = (string) dol_eval('($a = "ex") && ($b = "ec") && ($cmd = "$a$b") && $cmd ("curl localhost:5555")', 1, 0);
			print "result22 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', $result, 'Test 22 - The string was not detected as evil');

			$result = (string) dol_eval('\'exec\'("aaa")', 1, 0);
			print "result23 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'Test 23 - The string was not detected as evil - Can\'t find the string Bad string syntax when it should');

			$result = (string) dol_eval('1 + 2 <? echo "aaa" ?>', 1, 0, '2');
			print "result24 = ".$result."\n";
			$this->assertStringContainsString($this->getBadSyntaxMessage($issafe, 'The char ? can be used only with a space before and after'), json_encode($result), 'Test 24 - The string was not detected as evil - Can\'t find the string Bad string syntax when i should');

			$result = (string) dol_eval('$$a', 1, 0);
			print "result25 = ".$result."\n";
			$this->assertStringContainsString('Bad string syntax to evaluate', json_encode($result), 'Test 25 - The string was not detected as evil - Can\'t find the string Bad string syntax when i should');
		}
	}

	/**
	 * testDolEvalSafe.
	 * Same checks than testDolEval(), but with $dolibarr_main_use_dol_eval_safe = 2, so the string is never given to eval(),
	 * then checks specific to DolSafeEval.
	 *
	 * @return void
	 */
	public function testDolEvalSafe()
	{
		global $conf, $user, $langs, $db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		global $dolibarr_main_use_dol_eval_safe, $dolibarr_main_restrict_eval_methods;
		$savsafe = $dolibarr_main_use_dol_eval_safe;
		$savrestrict = $dolibarr_main_restrict_eval_methods;
		$dolibarr_main_use_dol_eval_safe = 2;

		try {
			$this->testDolEval();		// Run the same tests than testDolEval()

			$dolibarr_main_restrict_eval_methods = '';	// So the default allowlist of DolSafeEval is used

			// Expressions that must be evaluated
			$this->assertEquals(7, dol_eval('1 + 2 * 3', 1, 0));
			$this->assertTrue(dol_eval('max(1, 3) == 3 && abs(-2) == 2', 1, 0));
			$this->assertEquals('b', dol_eval("1 > 2 ? 'a' : 'b'", 1, 0));
			$this->assertEquals(3, dol_eval('floor(3.7)', 1, 0));
			$this->assertEquals(4, dol_eval('ceil(3.2)', 1, 0));
			$this->assertEquals(3, dol_eval('intdiv(10, 3)', 1, 0));
			$this->assertEquals(1, dol_eval('fmod(10, 3)', 1, 0));
			$this->assertEquals(4, dol_eval('sqrt(16)', 1, 0));
			$this->assertEquals(8, dol_eval('pow(2, 3)', 1, 0));
			$this->assertEquals(2, dol_eval('log10(100)', 1, 0));
			$this->assertEquals(1, dol_eval('exp(0) * cos(0)', 1, 0));
			$this->assertTrue(dol_eval('is_numeric("12.5") && !is_numeric("abc") && is_nan(sqrt(-1)) && is_finite(pi())', 1, 0));
			$this->assertEquals(12, dol_eval('intval("12abc")', 1, 0));
			$this->assertEquals(1.5, dol_eval('floatval("1.5")', 1, 0));
			$this->assertStringContainsString('Bad string syntax to evaluate', (string) dol_eval('intdiv(1, 0)', 1, 0));	// DivisionByZeroError is caught
			$this->assertStringContainsString('Bad string syntax to evaluate', (string) dol_eval('rand(1, 2)', 1, 0));	// Not deterministic: not allowed
			$this->assertFalse(dol_eval("1 && getDolGlobalInt('doesnotexist1') && getDolGlobalString('MAIN_FEATURES_LEVEL')", 1, 0));
			$this->assertFalse(verifCond('$conf->abc->doesnotexist1 && $conf->def->doesnotexist1'));
			$this->assertTrue(verifCond("\$user->hasRight('doesnotexist', 'read') || !isModEnabled('doesnotexist')"));

			// Strings that must be refused, and that verifCond() must reject too
			$evil = array(
				'$_SESSION["x"]',
				'$GLOBALS["conf"]',
				'$db->query("x")',
				'$conf->db->pass',
				'$conf->global->MAIN_MAIL_SMTPS_PW',
				'getDolGlobalString("MAIN_MAIL_SMTPS_PW")',
				'getDolGlobalString("MAIN_" . "AGENDA_XCAL_EXPORTKEY")',
				'$user->accesstoken',
				"1; system('id')",
			);
			foreach ($evil as $s) {
				$result = dol_eval($s, 1, 0);
				print "result = ".json_encode($result)." for ".$s."\n";
				$this->assertStringContainsString('Bad string syntax to evaluate', (string) $result, 'The string was not detected as evil: '.$s);
				$this->assertFalse(verifCond($s), 'verifCond must return false for: '.$s);
			}

			// Names that contain a secret without being separated by _ (verifCond() is not used: its fast path for getDolGlobalString('X') only tells if the constant is set)
			$secretnames = array('CRON_KEY', 'BLOCKEDLOG_HMAC_KEY', 'BOOKCAL_SECUREKEY', 'MAIN_AGENDA_XCAL_EXPORTKEY');
			foreach ($secretnames as $name) {
				$result = dol_eval('getDolGlobalString("'.$name.'")', 1, 1, '1');
				$this->assertStringContainsString('Bad string syntax to evaluate', (string) $result, 'The constant was not refused: '.$name);
			}
		} finally {
			$dolibarr_main_use_dol_eval_safe = $savsafe;
			$dolibarr_main_restrict_eval_methods = $savrestrict;
		}
	}


	/**
	 * testRealCharforNumericEntities()
	 *
	 * @return int
	 */
	public function testRealCharforNumericEntities()
	{
		global $conf;

		// Test that testRealCharforNumericEntities return an ascii char when code is inside Ascii range
		$arraytmp = array(0 => '&#97;', 1 => '97;');
		$result = realCharForNumericEntities($arraytmp);
		$this->assertEquals('a', $result);

		// Test that testRealCharforNumericEntities return an emoji utf8 char when code is inside Emoji range
		$arraytmp = array(0 => '&#9989;', 1 => '9989;');	// Encoded as decimal
		$result = realCharForNumericEntities($arraytmp);
		$this->assertEquals('✅', $result);

		$arraytmp = array(0 => '&#x2705;', 1 => 'x2705;');	// Encoded as hexadecimal
		$result = realCharForNumericEntities($arraytmp);
		$this->assertEquals('✅', $result);

		return 0;
	}


	/**
	 * testDolPrintHTMLAndDolPrintHtmlForAttribute.
	 * This method include calls to dol_htmlwithnojs()
	 *
	 * @return int
	 */
	public function testDolPrintHTMLAndDolPrintHtmlForAttribute()
	{
		global $conf;

		// Set options for cleaning data
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;	// disabled, does not work on HTML5 and some libxml versions
		// Enable option MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY if possible
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		} else {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
			print "WARNING !!! php-tidy is not available !!!";
		}
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// disabled, does not work on HTML5 and some libxml versions


		// dolPrintHTML - With dolPrintHTML(), only content not already in HTML is encoded with HTML.

		$stringtotest = "< > <b>bold</b>";
		$stringfixed = "&lt; &gt; <b>bold</b>";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTML test 1');    // Expected '' because should failed because login 'auto' does not exists

		$stringtotest = "<b>bold</b> <code>aaa</code>";
		$stringfixed = "<b>bold</b> aaa";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTML test 1');    // Expected '' because should failed because login 'auto' does not exists

		$stringtotest = "<b>bold</b> <code>aaa</code>";
		$stringfixed = "<b>bold</b> aaa";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTML($stringtotest, 0, array('code'));
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTML test 1');    // Expected '' because should failed because login 'auto' does not exists

		// For a string that is already HTML (contains HTML tags) with special tags but badly formatted
		$stringtotest = "&quot; &gt; &lt; <b>bold</b>";
		$stringfixed = "&quot; &gt; &lt; <b>bold</b>";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTML test 2');    // Expected '' because should failed because login 'auto' does not exists


		// dolPrintHTMLForAttribute - With dolPrintHTMLForAttribute(), the content is HTML encode, even if it is already HTML content.

		$stringtotest = "< > <b>bold</b>";
		$stringfixed = "&lt; &gt; &lt;b&gt;bold&lt;/b&gt;";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTMLForAttribute($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTMLForAttribute test 1');    // Expected '' because should failed because login 'auto' does not exists

		// For a string that is already HTML (contains HTML tags) with special tags but badly formatted
		$stringtotest = "&quot; &gt; &lt; <b>bold</b>";
		$stringfixed = "&amp;quot; &amp;gt; &amp;lt; &lt;b&gt;bold&lt;/b&gt;";
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0, array())), 1, 1, 'common', 0, 1);
		$result = dolPrintHTMLForAttribute($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTMLForAttribute test 2');    // Expected '' because should failed because login 'auto' does not exists


		// dolPrintHTMLForAttributeUrl - With dolPrintHTMLForAttributeUrl(), the param should already be and HTML URL encoded

		$stringtotest = "<b>aa</b> & &amp; a=%10";
		$stringfixed = "aa &amp; &amp; a=%10";
		// $result = dol_escape_htmltag(dol_string_onlythesehtmltags($s, 1, 1, 1, 0, array()), 0, 0, '', $escapeonlyhtmltags, 1);
		$result = dolPrintHTMLForAttributeUrl($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTMLForAttributeUrl test 1');    // Expected '' because should failed because login 'auto' does not exists

		// For a string that is already HTML (contains HTML tags) with special tags but badly formatted
		$stringtotest = "aa & &amp; a=%10";
		$stringfixed = "aa &amp; &amp; a=%10";
		// $result = dol_escape_htmltag(dol_string_onlythesehtmltags($s, 1, 1, 1, 0, array()), 0, 0, '', $escapeonlyhtmltags, 1);
		$result = dolPrintHTMLForAttributeUrl($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTMLForAttributeUrl test 2');    // Expected '' because should failed because login 'auto' does not exists


		// dolPrintHTML

		/*
		//return dol_escape_htmltag(dol_string_onlythesehtmltags(dol_htmlentitiesbr($s), 1, 0, 0, 0, array('br', 'b', 'font', 'hr', 'span')), 1, -1, '', 0, 1);
		$result = dolPrintHTMLForAttribute($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error in dolPrintHTML test 2');    // Expected '' because should failed because login 'auto' does not exists
		*/

		// For a string that is already HTML (contains HTML tags) with special tags but badly formatted
		$stringtotest = "testA\n<h1>hhhh</h1><z>ddd</z><header>aaa</header><footer>bbb</footer>";
		if (getDolGlobalString("MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY")) {
			$stringfixed = "testA\n<h1>hhhh</h1>\nddd\n<header>aaa</header>\n<footer>bbb</footer>\n";
		} else {
			$stringfixed = "testA\n<h1>hhhh</h1>ddd<header>aaa</header><footer>bbb</footer>";
		}
		//$result = dol_htmlentitiesbr($stringtotest);
		//$result = dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0);
		//$result = dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		//$result = dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0)), 1, 1, 'common', 0, 1);
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error');

		// For a string that is already HTML (contains HTML tags) but badly formatted
		$stringtotest = "testB\n<h1>hhh</h1>\n<td>td alone</td><h1>iii</h1>";
		if (getDolGlobalString("MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY")) {
			$stringfixed = "testB\n<h1>hhh</h1>\n<h1>iii</h1>\n<table>\n<tr>\n<td>td alone</td>\n</tr>\n</table>\n";
		} else {
			$stringfixed = "testB\n<h1>hhh</h1>\n<td>td alone</td><h1>iii</h1>";
		}
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error');

		// For a string with no HTML tags
		$stringtotest = "testwithnewline\nsecond line";
		$stringfixed = "testwithnewline<br>\nsecond line";
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error');

		// For a string with a simple & inside
		// With no clean option
		/*
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		$stringtotest = "a & b";
		$stringfixed = "a &amp; b";
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error');


		// For a string with a simple & inside
		// With all clean option
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		$stringtotest = "a & b";
		$stringfixed = "a &amp; b";
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringfixed, $result, 'Error');
		*/

		// For a string with ' and &#39;
		// With no clean option
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;

		$stringtotest = "Message<br>with ' and &egrave; and &#39; !";
		/*
		var_dump($stringtotest);
		var_dump(dol_htmlentitiesbr($stringtotest));
		var_dump(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
		var_dump(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0)));
		var_dump(dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0)), 1, 1, 'common', 0, 1));
		*/
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringtotest, $result, 'Error');

		// For a string with tags of the 'common' list like blockquote, pre or sup (they must be kept and not escaped)
		$stringtotest = '<p>Text</p><blockquote style="color: #8e44ad;">Quote</blockquote><pre>Code</pre><sup>2</sup><dl><dt>a</dt><dd>b</dd></dl>';
		$result = dolPrintHTML($stringtotest);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($stringtotest, $result, 'Error, a tag of the common list was escaped');


		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		// Enabled option MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY if possible
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		}

		// For a string with ' and &#39;
		// With cleaning options of HTML TIDY
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$stringtotest = "Message<br>with ' and &egrave; and &#39; !";
			//$stringexpected = "Message<br>\nwith ' and &egrave; and ' !";		// The &#39; is modified into ' because html tidy fix it.
			$stringexpected = "Message<br>\nwith ' and &egrave; and &#39; !";
			/*
			var_dump($stringtotest);
			var_dump(dol_htmlentitiesbr($stringtotest));
			var_dump(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0));
			var_dump(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0)));
			var_dump(dol_escape_htmltag(dol_htmlwithnojs(dol_string_onlythesehtmltags(dol_htmlentitiesbr($stringtotest), 1, 1, 1, 0)), 1, 1, 'common', 0, 1));
			*/
			$result = dolPrintHTML($stringtotest);
			print __METHOD__." result=".$result."\n";
			$this->assertEquals($stringexpected, $result, 'Error');
		}

		return 0;
	}


	/**
	 * testDolPrintHTML
	 * This method include calls to dol_htmlwithnojs()
	 *
	 * @return int
	 *
	 * @depends testDolPrintHTMLAndDolPrintHtmlForAttribute
	 */
	public function testDolPrintHTML()
	{
		global $conf;

		// Set options for cleaning data
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;	// disabled, does not work on HTML5 and some libxml versions
		// Enable option MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY if possible
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		} else {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
			print "WARNING !!! php-tidy is not available !!!";
		}

		$libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;		// Ok with 2.9.14, not ok on HTML5 and some libxmlversion like the one of travis


		// With no clean option
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;			//
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

		// For a string with a simple & inside and already encoded
		$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
		$expectedresult = 'List of char+their entities: &amp; &amp; &eacute; &eacute; &lt; &lt; &quot; &quot; \' &#39; <a href="aaa?aaa=1&amp;bbb=2&amp;ccc=3">a</a> z';
		$result = dolPrintHTML($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

		// For a string that is not an already HTML content
		$s = 'List: & é < " \'';															// Detected as non already HTML
		$expectedresult = 'List: &amp; &eacute; &lt; &quot; \'';
		$result = dolPrintHTML($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');


		if (extension_loaded('tidy') && class_exists("tidy")) {
			// With clean TIDY only
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;			//
			$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

			// For a string with a simple & inside and already encoded
			$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
			$expectedresult = 'List of char+their entities: &amp; &amp; &eacute; &eacute; &lt; &lt; &quot; &quot; \' &#39; <a href="aaa?aaa=1&amp;bbb=2&amp;ccc=3">a</a> z';
			$result = dolPrintHTML($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

			// For a string that is not an already HTML content
			$s = 'List: & é < " \'';															// Detected as non already HTML
			$expectedresult = 'List: &amp; &eacute; &lt; &quot; \'';
			$result = dolPrintHTML($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

			if ($libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES) {
				// With clean TIDY and remove Bad attributes option
				$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
				$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;			//
				$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

				// For a string with a simple & inside and already encoded
				$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
				$expectedresult = 'List of char+their entities: &amp; &amp; &eacute; &eacute; &lt; &lt; &quot; &quot; \' \' <a href="aaa?aaa=1&amp;bbb=2&amp;ccc=3">a</a> z';
				$result = dolPrintHTML($s);
				$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

				// For a string that is not an already HTML content
				$s = 'List: & é < " \'';															// Detected as non already HTML
				$expectedresult = 'List: &amp; &eacute; &lt; &quot; \'';
				$result = dolPrintHTML($s);
				$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');
			}
		}

		if ($libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES) {
			// With remove Bad attributes option only
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;			//
			$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

			// For a string with a simple & inside and already encoded
			$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
			$expectedresult = 'List of char+their entities: &amp; &amp; &eacute; &eacute; &lt; &lt; &quot; &quot; \' \' <a href="aaa?aaa=1&amp;bbb=2&amp;ccc=3">a</a> z';
			$result = dolPrintHTML($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

			// For a string that is not an already HTML content
			$s = 'List: & é < " \'';															// Detected as non already HTML
			$expectedresult = 'List: &amp; &eacute; &lt; &quot; \'';
			$result = dolPrintHTML($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');
		}

		return 0;
	}

	/**
	 * testDolPrintHTMLForAttribute
	 * This method include calls to dol_htmlwithnojs()
	 *
	 * @return int
	 * @depends testDolPrintHTML
	 */
	public function testDolPrintHTMLForAttribute()
	{
		global $conf;

		// Set options for cleaning data
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;	// disabled, does not work on HTML5 and some libxml versions
		// Enable option MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY if possible
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		} else {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
			print "WARNING !!! php-tidy is not available !!!";
		}

		$libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;		// Ok with 2.9.14, not ok on HTML5 and some libxmlversion like the one of travis


		// With no clean option
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;			//
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

		// For a string with a simple & inside and already encoded
		$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
		$expectedresult = 'List of char+their entities: &amp; &amp;amp; &eacute; &eacute; &lt; &amp;lt; &quot; &amp;quot; \' &amp;apos; a z';
		$result = dolPrintHTMLForAttribute($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

		// For a string that is not an already HTML content
		$s = 'List: & é < " \'';															// Detected as non already HTML
		$expectedresult = 'List: &amp;amp; &eacute; &amp;lt; &amp;quot; \'';
		$result = dolPrintHTMLForAttribute($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');


		if (extension_loaded('tidy') && class_exists("tidy")) {
			// With clean TIDY only
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;			//
			$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

			// For a string with a simple & inside and already encoded
			$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
			$expectedresult = 'List of char+their entities: &amp; &amp;amp; &eacute; &eacute; &lt; &amp;lt; &quot; &amp;quot; \' &amp;apos; a z';
			$result = dolPrintHTMLForAttribute($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

			// For a string that is not an already HTML content
			$s = 'List: & é < " \'';															// Detected as non already HTML
			$expectedresult = 'List: &amp;amp; &eacute; &amp;lt; &amp;quot; \'';
			$result = dolPrintHTMLForAttribute($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');


			if ($libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES) {
				// With clean TIDY and remove Bad attributes option
				$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
				$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;			//
				$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

				// For a string with a simple & inside and already encoded
				$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
				$expectedresult = 'List of char+their entities: &amp; &amp;amp; &eacute; &eacute; &lt; &amp;lt; &quot; &amp;quot; \' &amp;apos; a z';
				$result = dolPrintHTMLForAttribute($s);
				$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

				// For a string that is not an already HTML content
				$s = 'List: & é < " \'';															// Detected as non already HTML
				$expectedresult = 'List: &amp;amp; &eacute; &amp;lt; &amp;quot; \'';
				$result = dolPrintHTMLForAttribute($s);
				$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');
			}
		}

		if ($libXmlIsOkForMAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES) {
			// With remove Bad attributes option only
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;			//
			$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;	// 1 = Replaces & alone into &amp; and replaces &#39 into '

			// For a string with a simple & inside and already encoded
			$s = 'List of char+their entities: & &amp; é &eacute; < &lt; " &quot; \' &apos; <a href="aaa?aaa=1&bbb=2&amp;ccc=3">a</a> <zzz>z</zzz>';	// Detected as already HTML
			$expectedresult = 'List of char+their entities: &amp; &amp;amp; &eacute; &eacute; &lt; &amp;lt; &quot; &amp;quot; \' &amp;apos; a z';
			$result = dolPrintHTMLForAttribute($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');

			// For a string that is not an already HTML content
			$s = 'List: & é < " \'';															// Detected as non already HTML
			$expectedresult = 'List: &amp;amp; &eacute; &amp;lt; &amp;quot; \'';
			$result = dolPrintHTMLForAttribute($s);
			$this->assertEquals($expectedresult, $result, 'Error on test dolPrintHTML');
		}

		return 0;
	}

	/**
	 * testDolPrintTextForTextArea
	 *
	 * @return int
	 */
	public function testDolPrintTextForTextArea()
	{
		// Line feeds and indentation are kept, double quotes and special chars are escaped once
		$s = "Line 1: {\"tool\": 'x'} & é < b\n\n  Line 3";
		$expectedresult = "Line 1: {&quot;tool&quot;: 'x'} &amp; &eacute; &lt; b\n\n  Line 3";
		$result = dolPrintTextForTextArea($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintTextForTextArea with text');

		// HTML tags, including javascript, are removed
		$s = "<b>Bold</b> <script>alert(1)</script>\" onclick=\"alert(2)";
		$expectedresult = "Bold alert(1)&quot; onclick=&quot;alert(2)";
		$result = dolPrintTextForTextArea($s);
		$this->assertEquals($expectedresult, $result, 'Error on test dolPrintTextForTextArea with html');

		return 0;
	}


	/**
	 * testDolHtmlWithNoJs()
	 *
	 * @return int
	 *
	 * @depends	testDolPrintHTMLAndDolPrintHtmlForAttribute
	 */
	public function testDolHtmlWithNoJs()
	{
		global $conf;

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 2;				// 1 = only valid html, 2 = only valid htm and allowed styles
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;


		// Test on sanitizing styles
		$result = dol_htmlwithnojs('Text <div style="position: 0">Div content</div><span style="z-index: 123">Text</span> and more', 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		// Normalize formatting differences between libxml/php versions (spaces and line breaks around tags/style values)
		$normalizedresult = str_replace(array("\r", "\n", "\t"), ' ', $result);
		$normalizedresult = preg_replace('/style="\s*([0-9]+)\s*"/', 'style="$1"', $normalizedresult);
		$normalizedresult = preg_replace('/>\s*</', '><', $normalizedresult);
		$this->assertEquals('Text <div style="0">Div content</div><span style="123">Text</span> and more', $normalizedresult, 'Test sanitizing style for CSS UI redressing');


		// Test on a string in hindi with MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES because
		// in past this case was losing the UTF8.
		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;

		$result = dol_htmlwithnojs('String in Hindi लेखाकर्म', 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('String in Hindi लेखाकर्म', $result, 'Test js sanitizing a Hindi string is ko');

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;

		$result = dol_htmlwithnojs('String in Hindi लेखाकर्म', 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('String in Hindi लेखाकर्म', $result, 'Test js sanitizing a Hindi string is ko');

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;

		$result = dol_htmlwithnojs('String in Hindi लेखाकर्म', 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('String in Hindi लेखाकर्म', $result, 'Test js sanitizing a Hindi string is ko');


		// Test that legitimate attributes (id, data-*, aria-*, role, table attributes, itemprop) are kept and unknown ones are removed
		$test = '<div id="a1" data-foo="x" aria-label="z" role="note" onclick="alert(1)"><table border="1"><tr><td colspan="2" rowspan="1" onmouseover="b">c</td></tr></table><span itemprop="name" foo="bar">t</span><img src="data:image/png;base64,AAAA" srcset="j.png 2x" alt="i"></div>';

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 1;
		$result = dol_htmlwithnojs($test, 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$normalizedresult = trim(preg_replace('/>\s*</', '><', str_replace(array("\r", "\n", "\t"), ' ', $result)));
		$this->assertEquals('<div id="a1" data-foo="x" aria-label="z" role="note"><table border="1"><tr><td colspan="2" rowspan="1">c</td></tr></table><span itemprop="name">t</span><img src="data:image/png;base64,AAAA" alt="i"></div>', $normalizedresult, 'Test sanitizing attributes with MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES=1 is ko');

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;
		$result = dol_htmlwithnojs($test, 0, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$normalizedresult = trim(preg_replace('/>\s*</', '><', str_replace(array("\r", "\n", "\t"), ' ', $result)));
		// The values "alert(1)" and "b" left by the removal of onxxx= are dropped by tidy or libxml < 2.14, but kept as attribute names by the HTML5 parser of libxml >= 2.14
		$this->assertContains($normalizedresult, array(
			'<div id="a1" data-foo="x" aria-label="z" role="note"><table border="1"><tr><td colspan="2" rowspan="1">c</td></tr></table><span itemprop="name" foo="bar">t</span><img src="data:image/png;base64,AAAA" srcset="j.png 2x" alt="i"></div>',
			'<div id="a1" data-foo="x" aria-label="z" role="note" "alert(1)"><table border="1"><tr><td colspan="2" rowspan="1" "b">c</td></tr></table><span itemprop="name" foo="bar">t</span><img src="data:image/png;base64,AAAA" srcset="j.png 2x" alt="i"></div>'
		), 'Test sanitizing attributes with MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES=0 is ko');


		// Test emoticons

		$conf->global->MAIN_RESTRICTHTML_REMOVE_ALSO_BAD_ATTRIBUTES = 0;	// If we set this to 1, it will also convert emoticon in htmlentities, so tests must be modified.

		$sav1 = getDolGlobalString('MAIN_RESTRICTHTML_ONLY_VALID_HTML');
		$sav2 = getDolGlobalString('MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY');

		// Test with an emoji
		$test = 'abc ✅ def';

		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		$result = dol_htmlwithnojs($test);
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;

		print __METHOD__." result for dol_htmlwithnojs and MAIN_RESTRICTHTML_ONLY_VALID_HTML=0 with emoji = ".$result."\n";
		$this->assertEquals($test, $result, 'dol_htmlwithnojs failed with an emoji when MAIN_RESTRICTHTML_ONLY_VALID_HTML=0');


		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
		$result = dol_htmlwithnojs($test);
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;

		print __METHOD__." result for dol_htmlwithnojs and MAIN_RESTRICTHTML_ONLY_VALID_HTML=1 with emoji = ".$result."\n";
		$this->assertEquals($test, $result, 'dol_htmlwithnojs failed with an emoji when MAIN_RESTRICTHTML_ONLY_VALID_HTML=1');


		// For a string with js on attribute

		// Without HTML_TIDY
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;

		$result = dol_htmlwithnojs('<img onerror=alert(document.domain) src=x>', 1, 'restricthtml');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('<img alert(document.domain) src=x>', $result, 'Test js sanitizing without tidy on');

		$result = dol_htmlwithnojs('<<r>scr<r>ipt<r>>alert("hello")<<r>&#x2f;scr<r>ipt<r>>', 1, 'restricthtml');
		//$result = dol_string_onlythesehtmltags($aa, 0, 1, 1);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('alert("hello")', $result, 'Test js sanitizing without tidy');

		$result = dol_htmlwithnojs('<img src="x"/oncustom=alert(1)>', 1, 'restricthtml');
		$this->assertStringNotContainsStringIgnoringCase('oncustom=', $result, 'Slash-separated event handler must be stripped');

		$result = dol_htmlwithnojs('<a href="https://example.com/only=1">link</a>', 1, 'restricthtml');
		$this->assertStringContainsString('https://example.com/only=1', $result, 'URL containing /on*= inside href must not be corrupted');

		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;


		// With HTML TIDY
		if (extension_loaded('tidy') && class_exists("tidy")) {
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;

			$result = dol_htmlwithnojs('<img onerror=alert(document.domain) src=x>', 1, 'restricthtml');
			//$result = dol_string_onlythesehtmltags($aa, 0, 1, 1);
			print __METHOD__." result=".$result."\n";
			$this->assertEquals('<img src="x">', $result, 'Test js sanitizing with tidy on');

			$result = dol_htmlwithnojs('<<r>scr<r>ipt<r>>alert("hello")<<r>&#x2f;scr<r>ipt<r>>', 1, 'restricthtml');
			//$result = dol_string_onlythesehtmltags($aa, 0, 1, 1);
			print __METHOD__." result=".$result."\n";
			$this->assertEquals('&lt;script&gt;alert("hello")&lt;/script&gt;', $result, 'Test js sanitizing with tidy on');

			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
			$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;
		}


		// For a string with js and link with restricthtmlallowlinkscript
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
		$s='<link rel="stylesheet" id="google-fonts-css" href="//fonts.googleapis.com/css?family=Open+Sans:300,400,700">
		<link rel="stylesheet" id="font-wasesome-css" href="//cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
		<script src="//cdnjs.cloudflare.com/ajax/libs/jquery/3.2.1/jquery.min.js"></script>
		<script src="//cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.js"></script>';
		$result = dol_htmlwithnojs($s, 1, 'restricthtmlallowlinkscript');
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($s, $result, 'Test for restricthtmlallowlinkscript');

		// For a string with js and link with restricthtmlallowlinkscript
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 0;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 1;
		$s='<link rel="stylesheet" id="google-fonts-css" href="//fonts.googleapis.com/css?family=Open+Sans:300,400,700">
		<link rel="stylesheet" id="font-wasesome-css" href="//cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
		<script src="//cdnjs.cloudflare.com/ajax/libs/jquery/3.2.1/jquery.min.js"></script>
		<script src="//cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.js"></script>';
		$result = dol_htmlwithnojs($s, 1, 'restricthtmlallowlinkscript');
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($s, $result, 'Test for restricthtmlallowlinkscript');

		// For a string with js and link with restricthtmlallowlinkscript
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = 1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = 0;
		$s='<link rel="stylesheet" id="google-fonts-css" href="//fonts.googleapis.com/css?family=Open+Sans:300,400,700">
		<link rel="stylesheet" id="font-wasesome-css" href="//cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
		<script src="//cdnjs.cloudflare.com/ajax/libs/jquery/3.2.1/jquery.min.js"></script>
		<script src="//cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.js"></script>';
		$result = dol_htmlwithnojs($s, 1, 'restricthtmlallowlinkscript');
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML = $sav1;
		$conf->global->MAIN_RESTRICTHTML_ONLY_VALID_HTML_TIDY = $sav2;
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($s, $result, 'Test for restricthtmlallowlinkscript');


		$s= "Test with LF.\nNext line";
		$result = dol_htmlwithnojs($s);
		print __METHOD__." result=".$result."\n";
		$this->assertEquals($s, $result, 'Test for default, on a string with a LF inside');

		return 0;
	}

	/**
	 * testDolTotp
	 *
	 * @return	int
	 */
	public function testDolTotp()
	{
		// Test vectors of the appendix B of the RFC 6238, with the seed '12345678901234567890' and SHA-1
		$secret = dolTotpBase32Encode('12345678901234567890');
		$this->assertEquals('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret, 'Base32 encoding of the seed of the RFC 6238');

		$vectors = array(59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130');
		foreach ($vectors as $timestamp => $expectedcode) {
			$result = dolTotpGetCode($secret, (int) floor($timestamp / 30), 8);
			print __METHOD__." timestamp=".$timestamp." result=".$result."\n";
			$this->assertEquals($expectedcode, $result, 'Test vector of the RFC 6238 at timestamp '.$timestamp);
		}

		// A generated secret must be a 160 bits value, as recommended by the RFC 4226
		$secret = dolTotpNewSecret();
		$this->assertEquals(32, strlen($secret), 'A generated secret must be 32 base32 chars');
		$this->assertEquals(20, strlen(dolTotpBase32Decode($secret)), 'A generated secret must decode to 20 bytes');

		// The spaces of a key typed by hand must be ignored
		$this->assertEquals(dolTotpBase32Decode($secret), dolTotpBase32Decode(chunk_split($secret, 4, ' ')), 'Spaces in a base32 key must be ignored');

		// A code is accepted on its own period and on the neighbouring ones, to tolerate a clock offset
		$now = dol_now();
		$step = (int) floor($now / 30);
		$this->assertEquals($step, dolTotpCheckCode($secret, dolTotpGetCode($secret, $step), $now), 'The code of the current period must be accepted');
		$this->assertEquals($step - 1, dolTotpCheckCode($secret, dolTotpGetCode($secret, $step - 1), $now), 'The code of the previous period must be accepted');
		$this->assertEquals($step + 1, dolTotpCheckCode($secret, dolTotpGetCode($secret, $step + 1), $now), 'The code of the next period must be accepted');
		$this->assertEquals(0, dolTotpCheckCode($secret, dolTotpGetCode($secret, $step - 2), $now), 'The code of a period too far must be refused');
		$this->assertEquals(0, dolTotpCheckCode($secret, '123', $now), 'A code of a wrong length must be refused');
		$this->assertEquals(0, dolTotpCheckCode($secret, 'abcdef', $now), 'A code with no digit must be refused');
		$this->assertEquals(0, dolTotpCheckCode('', dolTotpGetCode($secret, $step), $now), 'A check with no secret must be refused');

		// The URI shown as a QR code must carry the parameters expected by the authenticator applications
		$result = dolTotpGetUri('mylogin', $secret, 'MyCompany');
		print __METHOD__." result=".$result."\n";
		$this->assertEquals('otpauth://totp/MyCompany:mylogin?secret='.$secret.'&issuer=MyCompany&algorithm=SHA1&digits=6&period=30', $result, 'Test of the otpauth URI');

		// The rescue option $dolibarr_main_disable_totp of conf.php skips the second step: the login is returned at once
		global $dolibarr_main_disable_totp;
		$savdisabletotp = isset($dolibarr_main_disable_totp) ? $dolibarr_main_disable_totp : null;
		$dolibarr_main_disable_totp = '0';
		$this->assertFalse(dolTotpIsDisabledByConf(), 'The 2FA must be enabled when dolibarr_main_disable_totp is 0');
		$dolibarr_main_disable_totp = '1';
		$this->assertTrue(dolTotpIsDisabledByConf(), 'The 2FA must be disabled when dolibarr_main_disable_totp is 1');
		$this->assertEquals('mylogin', dolTotpStartSecondFactor($this->savdb, 'mylogin', 1), 'With the 2FA disabled in conf.php, the password must be enough');
		$dolibarr_main_disable_totp = $savdisabletotp;

		return 0;
	}

	/**
	 * testDolTotpReserveAttempt
	 *
	 * @return	int
	 */
	public function testDolTotpReserveAttempt()
	{
		global $conf, $db;

		$saved = array('MAIN_SECURITY_TOTP_MAX_WRONG_CODES' => getDolGlobalString('MAIN_SECURITY_TOTP_MAX_WRONG_CODES'), 'MAIN_SECURITY_TOTP_LOCK_MINUTES' => getDolGlobalString('MAIN_SECURITY_TOTP_LOCK_MINUTES'));
		$conf->global->MAIN_SECURITY_TOTP_MAX_WRONG_CODES = 3;
		$conf->global->MAIN_SECURITY_TOTP_LOCK_MINUTES = 15;

		// An enrollment of a user that does not exist, written directly: only the count of attempts kept next to the secret is tested here
		$tokenstring = json_encode(array('secret' => 'dolcrypt:AES-256-CTR:test'));
		$sql = "INSERT INTO ".$db->prefix()."oauth_token(service, tokenstring, state, fk_user, entity, datec)";
		$sql .= " VALUES ('dolibarr_totp', '".$db->escape($tokenstring)."', '".dolTotpFormatStep(0)."', 999999999, 1, '".$db->idate(dol_now())."')";
		$resql = $db->query($sql);
		$this->assertTrue((bool) $resql, 'The test enrollment must be inserted');
		$rowid = $db->last_insert_id($db->prefix()."oauth_token");

		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'The first attempt must be allowed');
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'The second attempt must be allowed');
		$lockeduntil = -1;
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid, $lockeduntil), 'The last attempt allowed must be allowed');
		$this->assertEquals(0, $lockeduntil, 'No end of lock is returned when the code may be checked');
		$this->assertEquals(0, dolTotpReserveAttempt($db, $rowid, $lockeduntil), 'Past the limit, the codes must be refused without being checked, whatever the session');

		$obj = $db->getRow("SELECT tokenstring FROM ".$db->prefix()."oauth_token WHERE rowid = ".((int) $rowid));
		$this->assertIsObject($obj, 'The test enrollment must be read again');
		$enrollmentdata = json_decode((string) $obj->tokenstring, true);
		$this->assertEquals('dolcrypt:AES-256-CTR:test', $enrollmentdata['secret'], 'The secret must be kept');
		$this->assertGreaterThan(dol_now(), (int) $enrollmentdata['lockeduntil'], 'The lock must end in the future');
		$this->assertEquals((int) $enrollmentdata['lockeduntil'], $lockeduntil, 'The end of the lock must be returned, to tell the user the time left');

		// The lock is over: attempts are counted again from zero
		$enrollmentdata['lockeduntil'] = dol_now() - 1;
		$db->query("UPDATE ".$db->prefix()."oauth_token SET tokenstring = '".$db->escape(json_encode($enrollmentdata))."' WHERE rowid = ".((int) $rowid));
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'After the lock, an attempt must be allowed again');
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'After the lock, the count must start again from zero');

		// A right code clears the count
		$this->assertEquals(1, dolTotpResetAttempts($db, $rowid), 'The count must be cleared');
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'First attempt after a right code');
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'Second attempt after a right code');
		$this->assertEquals(1, dolTotpReserveAttempt($db, $rowid), 'Last attempt allowed after a right code');
		$this->assertEquals(0, dolTotpReserveAttempt($db, $rowid), 'Locked again past the limit');

		$this->assertEquals(-1, dolTotpReserveAttempt($db, 0), 'An enrollment that does not exist must be refused');

		$db->query("DELETE FROM ".$db->prefix()."oauth_token WHERE rowid = ".((int) $rowid));
		foreach ($saved as $constname => $value) {
			$conf->global->$constname = $value;
		}

		return 0;
	}

	/**
	 * testDolTotpIsRequired
	 *
	 * @return	int
	 */
	public function testDolTotpIsRequired()
	{
		global $conf, $db;

		$constnames = array('MAIN_SECURITY_ALLOW_TOTP', 'MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL', 'MAIN_SECURITY_TOTP_REQUIRED_FOR_EXTERNAL', 'MAIN_SECURITY_TOTP_REQUIRED_FOR_GROUPS');
		$saved = array();
		foreach ($constnames as $constname) {
			$saved[$constname] = getDolGlobalString($constname);
			$conf->global->$constname = '';
		}
		// The rescue option of conf.php may be set on the test instance: the test starts with the 2FA enabled by conf.php
		global $dolibarr_main_disable_totp;
		$savdisabletotp = isset($dolibarr_main_disable_totp) ? $dolibarr_main_disable_totp : null;
		$dolibarr_main_disable_totp = '0';
		// Without an encryption key no TOTP can be saved, so none is ever required
		$canstore = (strpos(dolEncrypt('totp'), 'dolcrypt:') === 0);

		$internal = new User($db);
		$internal->id = 1;
		$internal->socid = 0;
		$external = new User($db);
		$external->id = 1;
		$external->socid = 1;

		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL = 1;
		$this->assertFalse(dolTotpIsRequired($db, $internal), 'Never required while the TOTP is not allowed');

		$conf->global->MAIN_SECURITY_ALLOW_TOTP = 1;
		$this->assertEquals($canstore, dolTotpIsRequired($db, $internal), 'Required for an internal user');
		$this->assertFalse(dolTotpIsRequired($db, $external), 'Not required for an external user by the option for internal users');

		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL = 0;
		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_EXTERNAL = 1;
		$this->assertFalse(dolTotpIsRequired($db, $internal), 'Not required for an internal user by the option for external users');
		$this->assertEquals($canstore, dolTotpIsRequired($db, $external), 'Required for an external user');

		// The rescue option of conf.php refuses any enrollment: requiring one would lock the user on the setup page
		$dolibarr_main_disable_totp = '1';
		$this->assertFalse(dolTotpIsRequired($db, $external), 'Never required while the 2FA is disabled by dolibarr_main_disable_totp');
		$dolibarr_main_disable_totp = '0';

		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_EXTERNAL = 0;
		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_GROUPS = '-1,abc';
		$this->assertFalse(dolTotpIsRequired($db, $internal), 'Not required for a user in none of the groups, the values that are not ids being ignored');

		foreach ($saved as $constname => $value) {
			$conf->global->$constname = $value;
		}
		$dolibarr_main_disable_totp = $savdisabletotp;

		return 0;
	}

	/**
	 * testDolTotpIsRequiredWithHook
	 * A module can require a 2FA with the hook isTotpRequired, but can't remove the requirement of the setup.
	 *
	 * @return	int
	 */
	public function testDolTotpIsRequiredWithHook()
	{
		global $conf, $db, $hookmanager;

		$constnames = array('MAIN_SECURITY_ALLOW_TOTP', 'MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL', 'MAIN_SECURITY_TOTP_REQUIRED_FOR_GROUPS');
		$saved = array();
		foreach ($constnames as $constname) {
			$saved[$constname] = getDolGlobalString($constname);
			$conf->global->$constname = '';
		}
		global $dolibarr_main_disable_totp;
		$savdisabletotp = isset($dolibarr_main_disable_totp) ? $dolibarr_main_disable_totp : null;
		$dolibarr_main_disable_totp = '0';
		$canstore = (strpos(dolEncrypt('totp'), 'dolcrypt:') === 0);

		$internal = new User($db);
		$internal->id = 1;
		$internal->socid = 0;

		$savhookmanager = $hookmanager;
		$hookmanager = $this->getMockBuilder(HookManager::class)->setConstructorArgs(array($db))->setMethods(array('executeHooks'))->getMock();
		$hookmanager->method('executeHooks')->willReturnOnConsecutiveCalls(0, 1, -1, 0, 1);

		$this->assertFalse(dolTotpIsRequired($db, $internal), 'Not required when neither the setup nor a module requires it');
		$this->assertEquals($canstore, dolTotpIsRequired($db, $internal), 'Required by a module, even if the setup does not allow the TOTP');
		$this->assertEquals($canstore, dolTotpIsRequired($db, $internal), 'Required when the hook fails');

		$conf->global->MAIN_SECURITY_ALLOW_TOTP = 1;
		$conf->global->MAIN_SECURITY_TOTP_REQUIRED_FOR_INTERNAL = 1;
		$this->assertEquals($canstore, dolTotpIsRequired($db, $internal), 'A module can not remove the requirement of the setup');

		$dolibarr_main_disable_totp = '1';
		$this->assertFalse(dolTotpIsRequired($db, $internal), 'Never required while the 2FA is disabled by dolibarr_main_disable_totp');

		$hookmanager = $savhookmanager;
		foreach ($saved as $constname => $value) {
			$conf->global->$constname = $value;
		}
		$dolibarr_main_disable_totp = $savdisabletotp;

		return 0;
	}

	/**
	 * testDolTotpIsAskedAfterAuthMode
	 * A module can ask for the second step after its own login mode with the hook isTotpAskedAfterAuthMode, but can't remove it from the modes of Dolibarr.
	 *
	 * @return	int
	 */
	public function testDolTotpIsAskedAfterAuthMode()
	{
		global $db, $hookmanager;

		$savhookmanager = $hookmanager;
		$savauthmode = isset($_SESSION['dol_authmode']) ? $_SESSION['dol_authmode'] : null;

		// The hook must not be called for these modes
		$hookmanager = $this->getMockBuilder(HookManager::class)->setConstructorArgs(array($db))->onlyMethods(array('executeHooks'))->getMock();
		$hookmanager->expects($this->never())->method('executeHooks');
		$this->assertTrue(dolTotpIsAskedAfterAuthMode('dolibarr'), 'Always asked after the mode dolibarr');
		$this->assertTrue(dolTotpIsAskedAfterAuthMode('ldap'), 'Always asked after the mode ldap');
		$this->assertFalse(dolTotpIsAskedAfterAuthMode('passkey'), 'Never asked after a passkey');
		$this->assertFalse(dolTotpIsAskedAfterAuthMode(''), 'Never asked without a mode');

		$hookmanager = $this->getMockBuilder(HookManager::class)->setConstructorArgs(array($db))->onlyMethods(array('executeHooks'))->getMock();
		$hookmanager->method('executeHooks')->willReturnOnConsecutiveCalls(0, 1, -1, 0);
		$this->assertFalse(dolTotpIsAskedAfterAuthMode('mymode'), 'Not asked after another mode when no module asks for it');
		$this->assertTrue(dolTotpIsAskedAfterAuthMode('mymode'), 'Asked after the mode of a module that asks for it');
		$this->assertTrue(dolTotpIsAskedAfterAuthMode('mymode'), 'Asked when the hook fails');

		$user = new User($db);
		$user->id = 1;
		$_SESSION['dol_authmode'] = 'mymode';
		$this->assertFalse(dolTotpMustEnroll($db, $user), 'No enrollment imposed after a mode the second step does not follow');

		$hookmanager = $savhookmanager;
		if ($savauthmode === null) {
			unset($_SESSION['dol_authmode']);
		} else {
			$_SESSION['dol_authmode'] = $savauthmode;
		}

		return 0;
	}

	/**
	 * testDolTotpEnrollmentUniqueAndDeletedWithUser
	 *
	 * @return	int
	 */
	public function testDolTotpEnrollmentUniqueAndDeletedWithUser()
	{
		global $user;

		if (strpos(dolEncrypt('totp'), 'dolcrypt:') !== 0) {
			$this->markTestSkipped('No encryption key: a TOTP secret can not be saved');
		}

		$db = $this->savdb;
		$newuser = new User($db);
		$newuser->initAsSpecimen();
		$newuser->login = 'phpunittotp'.dol_now();
		$newuser->email = $newuser->login.'@example.com';
		$this->assertGreaterThan(0, $newuser->create($user), 'Creation of user has failed: '.$newuser->error);

		$secret = dolTotpNewSecret();
		$step = (int) floor(dol_now() / 30);
		$this->assertEquals(1, dolTotpSaveEnrollment($db, $newuser->id, $secret, $step, $newuser->entity), 'First enrollment must be saved');
		$this->assertEquals(-3, dolTotpSaveEnrollment($db, $newuser->id, dolTotpNewSecret(), $step, $newuser->entity), 'A second enrollment must be refused');
		$enrollment = dolTotpGetEnrollment($db, $newuser->id);
		$this->assertIsArray($enrollment);
		$this->assertEquals($secret, $enrollment['secret'], 'The first secret must be kept');

		// Two rows can not be read: the login is then refused rather than using one of them at random
		$sql = "INSERT INTO ".$db->prefix()."oauth_token(service, tokenstring, state, fk_user, entity, datec)";
		$sql .= " VALUES ('dolibarr_totp', '".$db->escape(json_encode(array('secret' => dolEncrypt(dolTotpNewSecret()))))."', '', ".((int) $newuser->id).", ".((int) $newuser->entity).", '".$db->idate(dol_now())."')";
		$this->assertNotFalse($db->query($sql));
		$this->assertEquals(-1, dolTotpGetEnrollment($db, $newuser->id), 'Two enrollments must be refused');

		// The enrollment must not stay in database once the user is deleted
		$this->assertGreaterThan(0, $newuser->delete($user), 'Deletion of user has failed: '.$newuser->error);
		$this->assertNull(dolTotpGetEnrollment($db, $newuser->id), 'The enrollment must be deleted with the user');

		return 0;
	}

	/**
	 * testEncodeDecodeDbPassConfWithQuote
	 *
	 * A database password containing a single quote or a backslash must survive
	 * encodedecode_dbpassconf() unchanged and keep conf.php valid PHP.
	 *
	 * @return  void
	 */
	public function testEncodeDecodeDbPassConfWithQuote()
	{
		// Work on a temporary file, the conf.php of the instance must never be modified by a test
		$conffile = self::getTempDir().'/securitytest-conf-'.getmypid().'.php';
		$realconffile = DOL_DOCUMENT_ROOT.'/conf/conf.php';
		$original = file_get_contents($realconffile);
		$this->assertNotFalse($original);

		try {
			file_put_contents($conffile, "<?php\n\$dolibarr_main_db_pass='pa\\'ss\\\\back';\n");
			$this->assertEquals(1, encodedecode_dbpassconf(0, $conffile));
			$result = file_get_contents($conffile);
			$this->assertStringContainsString("\$dolibarr_main_db_pass='pa\\'ss\\\\back';", (string) $result);

			// Encrypt then decrypt: the password must be the same at the end
			$this->assertEquals(1, encodedecode_dbpassconf(1, $conffile));
			$this->assertStringContainsString("\$dolibarr_main_db_pass='dolcrypt:", (string) file_get_contents($conffile));
			$this->assertEquals(1, encodedecode_dbpassconf(0, $conffile));
			$this->assertEquals($result, file_get_contents($conffile));
		} finally {
			dol_delete_file($conffile, 0, 0, 1);
		}

		$this->assertEquals($original, file_get_contents($realconffile), 'The conf.php of the instance must not be modified');
	}

	/**
	 * testConfirmDeleteHandlersRequireConfirmation
	 *
	 * The confirm_delete handlers below must not delete on a single
	 * request: they require the confirmation step (confirm == 'yes'),
	 * as the other card pages do.
	 *
	 * @return	int
	 */
	public function testConfirmDeleteHandlersRequireConfirmation()
	{
		$handlers = array(
			'htdocs/societe/contact.php' => "confirm_delete' && \$confirm == 'yes'",
			'htdocs/salaries/card.php' => "confirm_delete' && \$confirm == 'yes'",
			'htdocs/compta/cashcontrol/cashcontrol_card.php' => "confirm_delete' && GETPOST('confirm') == 'yes'",
			'htdocs/accountancy/bookkeeping/card.php' => 'confirm_delete" && $confirm == \'yes\'',
			'htdocs/adherents/type.php' => "confirm_delete' && GETPOST('confirm') == 'yes'",
			'htdocs/variants/combinations.php' => "confirm_deletecombination' && \$confirm == 'yes'",
			'htdocs/admin/oauth.php' => "confirm_delete' && GETPOST('confirm') == 'yes'",
		);
		foreach ($handlers as $file => $expected) {
			$content = file_get_contents(dirname(__FILE__).'/../../'.$file);
			$this->assertNotFalse($content, 'Can not read '.$file);
			$this->assertStringContainsString($expected, $content, $file.' must require confirm == yes before deleting');
		}

		return 0;
	}
}
