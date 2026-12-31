<?php
/* Copyright (C) 2026       Frédéric France             <frederic.france@free.fr>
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
 *      \file       test/phpunit/FormMailTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf, $user, $langs, $db, $mysoc, $form;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.form.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.formmail.class.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals          disabled
 * @backupStaticAttributes enabled
 * @remarks                backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FormMailTest extends CommonClassTest
{
	/**
	 * testGetHtmlForToNewRendersFreetagSelect2
	 *
	 * @return void
	 */
	public function testGetHtmlForToNewRendersFreetagSelect2()
	{
		global $db, $form;
		$db = $this->savdb;
		$form = new Form($db);

		$fm = new FormMail($db);
		$fm->withto = array(5 => 'Jane Doe <jane@example.com>');
		$fm->withtofree = 1;

		$out = $fm->getHtmlForToNew();
		print __METHOD__." out=".$out."\n";

		$this->assertStringContainsString('name="receiver[]"', $out, 'testGetHtmlForToNewRendersFreetagSelect21');
		$this->assertStringContainsString('tags: true', $out, 'testGetHtmlForToNewRendersFreetagSelect22');
		$this->assertStringContainsString('createTag: function', $out, 'testGetHtmlForToNewRendersFreetagSelect23');
		$this->assertStringContainsString('Jane Doe (jane@example.com)', $out, 'testGetHtmlForToNewRendersFreetagSelect24');
	}

	/**
	 * testGetHtmlForToOldHasNoFreetagScript
	 *
	 * @return void
	 */
	public function testGetHtmlForToOldHasNoFreetagScript()
	{
		global $db, $form;
		$db = $this->savdb;
		$form = new Form($db);

		$fm = new FormMail($db);
		$fm->withto = array(5 => 'Jane Doe <jane@example.com>');
		$fm->withtofree = 1;

		$out = $fm->getHtmlForTo();
		print __METHOD__." out=".$out."\n";

		$this->assertStringNotContainsString('createTag', $out, 'testGetHtmlForToOldHasNoFreetagScript1');
	}

	/**
	 * testGetHtmlForCcNewRendersFreetagSelect2
	 *
	 * @return void
	 */
	public function testGetHtmlForCcNewRendersFreetagSelect2()
	{
		global $db, $form;
		$db = $this->savdb;
		$form = new Form($db);

		$fm = new FormMail($db);
		$fm->withtocc = array(7 => 'Bob Roe <bob@example.com>');

		$out = $fm->getHtmlForCcNew();
		print __METHOD__." out=".$out."\n";

		$this->assertStringContainsString('name="receivercc[]"', $out, 'testGetHtmlForCcNewRendersFreetagSelect21');
		$this->assertStringContainsString('tags: true', $out, 'testGetHtmlForCcNewRendersFreetagSelect22');
		$this->assertStringContainsString('Bob Roe (bob@example.com)', $out, 'testGetHtmlForCcNewRendersFreetagSelect23');
	}

	/**
	 * testGetHtmlForWithCccNewRendersFreetagSelect2
	 *
	 * @return void
	 */
	public function testGetHtmlForWithCccNewRendersFreetagSelect2()
	{
		global $db, $form, $conf;
		$db = $this->savdb;
		$conf = $this->savconf;
		$form = new Form($db);

		$fm = new FormMail($db);
		$fm->withtoccc = array(9 => 'Ada King <ada@example.com>');
		$fm->param = array();

		$out = $fm->getHtmlForWithCccNew();
		print __METHOD__." out=".$out."\n";

		$this->assertStringContainsString('name="receiverccc[]"', $out, 'testGetHtmlForWithCccNewRendersFreetagSelect21');
		$this->assertStringContainsString('tags: true', $out, 'testGetHtmlForWithCccNewRendersFreetagSelect22');
		$this->assertStringContainsString('Ada King (ada@example.com)', $out, 'testGetHtmlForWithCccNewRendersFreetagSelect23');
	}

	/**
	 * testGetFormDispatchesToFreetagRenderersWhenConstantIsOn
	 *
	 * get_form() itself contains the ternaries that pick between the old and new To/CC/CCC
	 * renderers based on MAIL_ENABLE_FREETAG_RECIPIENT_INPUT. The 4 tests above only call the
	 * individual getHtmlForTo()/getHtmlForToNew()/... methods directly and never exercise that
	 * dispatch logic. This test drives it through the real get_form() call.
	 *
	 * @return void
	 */
	public function testGetFormDispatchesToFreetagRenderersWhenConstantIsOn()
	{
		global $db, $form, $conf;
		$db = $this->savdb;
		$conf = $this->savconf;
		$form = new Form($db);

		$savedvalue = getDolGlobalString('MAIL_ENABLE_FREETAG_RECIPIENT_INPUT');

		try {
			// Off: the dispatch ternaries must pick the old renderers, which never emit createTag.
			$conf->global->MAIL_ENABLE_FREETAG_RECIPIENT_INPUT = 0;

			$fmoff = new FormMail($db);
			$fmoff->param = array('models' => 'none', 'returnurl' => '');
			$fmoff->withtoccc = 1;
			$fmoff->withtopic = 0; // Avoid an unrelated pre-existing issue: with no template ($arraydefaultmessage stays -1), getHtmlForTopic() dereferences it as an object.
			$fmoff->withbody = 0; // Same pre-existing issue as withtopic, for the body/content section.

			$outoff = $fmoff->get_form();
			print __METHOD__." outoff=".$outoff."\n";

			$this->assertStringNotContainsString('createTag', $outoff, 'testGetFormDispatchesToFreetagRenderersWhenConstantIsOn1');

			// On: the dispatch ternaries must pick the new *New() renderers, which do emit createTag.
			$conf->global->MAIL_ENABLE_FREETAG_RECIPIENT_INPUT = 1;

			$fmon = new FormMail($db);
			$fmon->param = array('models' => 'none', 'returnurl' => '');
			$fmon->withtoccc = 1;
			$fmon->withtopic = 0; // Avoid an unrelated pre-existing issue: with no template ($arraydefaultmessage stays -1), getHtmlForTopic() dereferences it as an object.
			$fmon->withbody = 0; // Same pre-existing issue as withtopic, for the body/content section.

			$outon = $fmon->get_form();
			print __METHOD__." outon=".$outon."\n";

			$this->assertStringContainsString('createTag', $outon, 'testGetFormDispatchesToFreetagRenderersWhenConstantIsOn2');
		} finally {
			$conf->global->MAIL_ENABLE_FREETAG_RECIPIENT_INPUT = $savedvalue;
		}
	}

	/**
	 * Check the message shown to the sender after rendering the template for each order line.
	 *
	 * @return void
	 */
	public function testGetFormRendersTemplateLines()
	{
		$db = $this->savdb;
		$template = new CEmailTemplate($db);
		// setMethods() is the only API of the PHPUnit 7 version bundled in htdocs/includes/ (onlyMethods() exists since PHPUnit 9)
		$fm = $this->getMockBuilder(FormMail::class)->setConstructorArgs(array($db))->setMethods(array('getEMailTemplate'))->getMock();
		$fm->method('getEMailTemplate')->willReturn($template);
		$fm->withfrom = 0;
		$fm->withto = 0;
		$fm->withtocc = 0;
		$fm->withtopic = 0;
		$fm->withfckeditor = 0;
		$fm->param = array('returnurl' => '');
		$fm->substit = array('__USER_SIGNATURE__' => '', '__SENDEREMAIL_SIGNATURE__' => '');

		$lineTag = '__DESCRIPTION__';
		$twoLines = array('A', 'B');
		$cases = array(
			'plain text' => array('__LINES__', $lineTag, $twoLines, "A\nB\n"),
			'plain lines in HTML' => array('<p>Order</p>__LINES__', $lineTag, $twoLines, "<p>Order</p>A<br>\nB<br>\n"),
			'inline HTML in a plain body' => array("Order\n__LINES__", '<b>'.$lineTag.'</b>', $twoLines, "Order<br>\n<b>A</b><br>\n<b>B</b>\n"),
			'HTML from a line value' => array('__LINES__', $lineTag, array('A', '<b>B</b>'), "A<br>\n<b>B</b>\n"),
			'table rows' => array('<table>__LINES__</table>', '<tr><td>'.$lineTag.'</td></tr>', $twoLines, "<table><tr><td>A</td></tr>\n<tr><td>B</td></tr>\n</table>"),
			'list items' => array("<ul>\n__LINES__</ul>", '<li>'.$lineTag.'</li>', $twoLines, "<ul>\n<li>A</li>\n<li>B</li>\n</ul>"),
			'paragraphs' => array('__LINES__', '<p>'.$lineTag.'</p>', $twoLines, "<p>A</p>\n<p>B</p>\n"),
			'explicit break' => array('__LINES__', '<b>'.$lineTag.'</b><br />', $twoLines, "<b>A</b><br />\n<b>B</b><br />\n"),
			'mixed layouts from values' => array('__LINES__', $lineTag, array('<b>A</b>', '<p>B</p>', '<b>C</b>', '<b>D</b>'), "<b>A</b>\n<p>B</p>\n<b>C</b><br>\n<b>D</b>\n"),
			'untouched body' => array("Order\nFooter", '<b>'.$lineTag.'</b>', $twoLines, "Order\nFooter"),
			'one line' => array('__LINES__', $lineTag, array('A'), "A\n"),
			'no lines' => array('Order: __LINES__', $lineTag, array(), 'Order: '),
			'empty line template' => array('Order: __LINES__', '', $twoLines, 'Order: '),
		);
		foreach (array('order_supplier_send', 'order_send', 'facture_send') as $model) {
			$fm->param['models'] = $model;
			foreach ($cases as $name => $case) {
				list($template->content, $template->content_lines, $values, $expected) = $case;
				$fm->substit_lines = array();
				foreach ($values as $value) {
					$fm->substit_lines[] = array($lineTag => $value);
				}
				$this->assertStringContainsString('>'.htmlspecialchars($expected).'</textarea>', $fm->get_form(), $model.' '.$name);
			}
		}
	}

	/**
	 * testGetEMailTemplateFindsTemplatesForNotificationObjectTypes
	 *
	 * Notifications look for the email template of an event with the object type of the event. For an event of the
	 * agenda that type is 'action' but the templates are of type 'actioncomm_send'; for a shipping it is 'shipping'
	 * and the templates are of type 'shipping_send'.
	 *
	 * @return void
	 */
	public function testGetEMailTemplateFindsTemplatesForNotificationObjectTypes()
	{
		global $db, $user, $langs, $conf;
		$db = $this->savdb;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$conf = $this->savconf;

		$labelactioncomm = 'phpunit_notif_actioncomm_'.dol_print_date(dol_now(), 'dayhourlog');
		$labelshipping = 'phpunit_notif_shipping_'.dol_print_date(dol_now(), 'dayhourlog');

		$db->begin();
		try {
			foreach (array('actioncomm_send' => $labelactioncomm, 'shipping_send' => $labelshipping) as $type => $label) {
				$sql = "INSERT INTO ".MAIN_DB_PREFIX."c_email_templates (entity, type_template, lang, private, label, position, enabled, active, topic, content)";
				$sql .= " VALUES (".((int) $conf->entity).", '".$db->escape($type)."', '', 0, '".$db->escape($label)."', 0, '1', 1, 'phpunit topic', 'phpunit content')";
				$this->assertNotFalse($db->query($sql), 'testGetEMailTemplateFindsTemplatesForNotificationObjectTypes insert of '.$type.': '.$db->lasterror());
			}

			$fm = new FormMail($db);

			$tpl = $fm->getEMailTemplate($db, 'action', $user, $langs, 0, 1, $labelactioncomm);
			$this->assertIsObject($tpl, 'testGetEMailTemplateFindsTemplatesForNotificationObjectTypes1');
			$this->assertGreaterThan(0, $tpl->id, 'The object type "action" of notifications must find a template of type actioncomm_send');

			$tpl = $fm->getEMailTemplate($db, 'shipping', $user, $langs, 0, 1, $labelshipping);
			$this->assertIsObject($tpl, 'testGetEMailTemplateFindsTemplatesForNotificationObjectTypes2');
			$this->assertGreaterThan(0, $tpl->id, 'The object type "shipping" must find a template of type shipping_send');

			// The template of another type must not be found (a wrong object type gives the default message, with no id)
			$tpl = $fm->getEMailTemplate($db, 'order_supplier', $user, $langs, 0, 1, $labelshipping);
			$this->assertIsObject($tpl, 'testGetEMailTemplateFindsTemplatesForNotificationObjectTypes3');
			$this->assertEmpty($tpl->id, 'A template of type shipping_send must not be found with the object type order_supplier');
		} finally {
			$db->rollback();
		}
	}
}
