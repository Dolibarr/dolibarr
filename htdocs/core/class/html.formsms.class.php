<?php
/* Copyright (C) 2005-2011  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2010       Juanjo Menent           <jmenent@2byte.es>
 * Copyright (C) 2018-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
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
 *       \file       htdocs/core/class/html.formsms.class.php
 *       \ingroup    core
 *       \brief      Class file for generating the HTML form used to send individual SMS messages
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';


/**
 *      Class for generating the SMS sending form
 *      Usage: $formsms = new FormSms($db)
 *             $formsms->proprietes=1 or string or table of values
 *             $formsms->show_form() displays the form
 */
class FormSms
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var int
	 */
	public $fromid;
	/**
	 * @var string
	 */
	public $fromname;
	/**
	 * @var string
	 */
	public $fromsms;

	/**
	 * @var string
	 */
	public $fromtype;
	/**
	 * @var string
	 */
	public $replytoname;
	/**
	 * @var string
	 */
	public $replytomail;
	/**
	 * @var string
	 */
	public $toname;
	/**
	 * @var string
	 */
	public $tomail;

	/**
	 * @var int<0,1>
	 */
	public $withsubstit; // Show substitution array

	/**
	 * @var int<0,1>
	 */
	public $withfrom;

	/**
	 * @var int<0,1>|string[]
	 */
	public $withto;

	/**
	 * @var int<0,1>
	 */
	public $withtopic;

	/**
	 * @var int<0,1>
	 */
	public $withbody;

	/**
	 * @var string	Type of email templates (type_template of c_email_templates, e.g. 'thirdparty') to propose in a combo list above the message. '' = no combo list.
	 */
	public $withtemplates = '';

	/**
	 * @var int 	Id of company
	 */
	public $withtosocid;
	/**
	 * @var int<0,1>
	 */
	public $withfromreadonly;
	/**
	 * @var int<0,1>
	 */
	public $withreplytoreadonly;
	/**
	 * @var int<0,1>
	 */
	public $withtoreadonly;
	/**
	 * @var int<0,1>
	 */
	public $withtopicreadonly;
	/**
	 * @var int<0,1>
	 */
	public $withbodyreadonly;
	/**
	 * @var int<0,1>
	 */
	public $withcancel;

	/**
	 * @var array<string,string>
	 */
	public $substit = array();
	/**
	 * @var array{}|array{action:string,models:string,smsid:int,returnurl:string}
	 */
	public $param = array();

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var string[]	Array of error strings
	 */
	public $errors = array();


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->withfrom = 1;
		$this->withto = 1;
		$this->withtopic = 1;
		$this->withbody = 1;

		$this->withfromreadonly = 1;
		$this->withreplytoreadonly = 1;
		$this->withtoreadonly = 0;
		$this->withtopicreadonly = 0;
		$this->withbodyreadonly = 0;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Show the form to input an sms.
	 *
	 *	@param	string	$morecss Class on first column td
	 *  @param int $showform Show form tags and submit button (recommended is to use with value 0)
	 *	@return	void
	 */
	public function show_form($morecss = 'titlefield', $showform = 1)
	{
		// phpcs:enable
		global $conf, $langs, $form;

		if (!is_object($form)) {
			$form = new Form($this->db);
		}

		// Load translation files required by the page
		$langs->loadLangs(array('other', 'mails', 'sms'));

		$soc = new Societe($this->db);
		if (!empty($this->withtosocid) && $this->withtosocid > 0) {
			$soc->fetch($this->withtosocid);
		}

		print "\n<!-- Begin form SMS -->\n";

		print '
<script nonce="'.getNonce().'" type="text/javascript">
function limitChars(textarea, limit, infodiv)
{
    var text = textarea.value;
    var textlength = text.length;
    var info = document.getElementById(infodiv);

    info.innerHTML = (limit - textlength);
    return true;
}
</script>';

		if ($showform) {
			print "<form method=\"POST\" name=\"smsform\" enctype=\"multipart/form-data\" action=\"".$this->param["returnurl"]."\">\n";
		}

		print '<input type="hidden" name="token" value="'.newToken().'">';
		foreach ($this->param as $key => $value) {
			print "<input type=\"hidden\" name=\"$key\" value=\"$value\">\n";
		}
		print "<table class=\"border centpercent\">\n";

		// Substitution array
		if (!empty($this->withsubstit)) {		// Unset or set ->withsubstit=0 to disable this.
			print "<tr><td colspan=\"2\">";
			$help = "";
			foreach ($this->substit as $key => $val) {
				$help .= $key.' -> '.$langs->trans($val).'<br>';
			}
			print $form->textwithpicto($langs->trans("SmsTestSubstitutionReplacedByGenericValues"), $help);
			print "</td></tr>\n";
		}

		// From
		if ($this->withfrom) {
			if ($this->withfromreadonly) {
				print '<tr><td class="titlefield '.$morecss.'">'.$langs->trans("SmsFrom");
				print '<input type="hidden" name="fromsms" value="'.$this->fromsms.'">';
				print "</td><td>";
				if ($this->fromtype == 'user') {
					$langs->load("users");
					$fuser = new User($this->db);
					$fuser->fetch($this->fromid);
					print $fuser->getNomUrl(1);
					print ' &nbsp; ';
				}
				if ($this->fromsms) {
					print $this->fromsms;
				} else {
					if ($this->fromtype) {
						$langs->load("errors");
						print '<span class="warning"> &lt;'.$langs->trans("ErrorNoPhoneDefinedForThisUser").'&gt; </span>';
					}
				}
				print "</td></tr>\n";
				print "</td></tr>\n";
			} else {
				print '<tr><td class="'.$morecss.'">'.$langs->trans("SmsFrom")."</td><td>";
				$resultsender = array();
				$sms = null;
				if (getDolGlobalString('MAIN_SMS_SENDMODE')) {
					$sendmode = getDolGlobalString('MAIN_SMS_SENDMODE');	// $conf->global->MAIN_SMS_SENDMODE looks like a value 'module'
					$classmoduleofsender = getDolGlobalString('MAIN_MODULE_'.strtoupper($sendmode).'_SMS', $sendmode);	// $conf->global->MAIN_MODULE_XXX_SMS looks like a value 'class@module'
					if ($classmoduleofsender == 'ovh') {
						$classmoduleofsender = 'ovhsms@ovh';	// For backward compatibility
					}

					$tmp = explode('@', $classmoduleofsender);
					$classfile = $tmp[0];
					$module = (empty($tmp[1]) ? $tmp[0] : $tmp[1]);
					dol_include_once('/'.$module.'/class/'.$classfile.'.class.php');
					try {
						$classname = ucfirst($classfile);
						if (class_exists($classname)) {
							$sms = new $classname($this->db);
							'@phan-var-force CommonObject $sms';
							$resultsender = $sms->SmsSenderList();  // @phan-suppress-current-line PhanUndeclaredMethod
						} else {
							$sms = new stdClass();
							$sms->error = 'The SMS manager "'.$classfile.'" defined into SMS setup MAIN_MODULE_'.strtoupper($sendmode).'_SMS is not found';
						}
					} catch (Exception $e) {
						dol_print_error(null, 'Error to get list of senders: '.$e->getMessage());
						exit;
					}
				} else {
					dol_syslog("Warning: The SMS sending method has not been defined into MAIN_SMS_SENDMODE", LOG_WARNING);
					$resultsender = array(0 => new stdClass());
					$resultsender[0]->number = $this->fromsms;
				}

				if (is_array($resultsender) && count($resultsender) > 0) {
					print '<select name="fromsms" id="fromsms" class="flat">';
					foreach ($resultsender as $obj) {
						print '<option value="'.$obj->number.'">'.$obj->number.'</option>';
					}
					print '</select>';
				} else {
					print '<span class="error wordbreak">'.$langs->trans("SmsNoPossibleSenderFound");
					if (is_object($sms) && !empty($sms->error)) {
						print ' '.$sms->error;
					}
					print '</span>';
				}
				print '</td>';
				print "</tr>\n";
			}
		}

		// To (target)
		if ($this->withto || is_array($this->withto)) {
			print '<tr><td>';
			//$moretext=$langs->trans("YouCanUseCommaSeparatorForSeveralRecipients");
			$moretext = '';
			print $form->textwithpicto($langs->trans("SmsTo"), $moretext);
			print '</td><td>';
			if ($this->withtoreadonly) {
				print (!is_array($this->withto) && !is_numeric($this->withto)) ? $this->withto : "";
			} else {
				print '<input class="width150" id="sendto" name="sendto" spellcheck="false" value="'.dol_escape_htmltag(!is_array($this->withto) ? (GETPOSTISSET("sendto") ? GETPOST("sendto") : $this->withto) : "+").'">';
				if (!empty($this->withtosocid) && $this->withtosocid > 0) {
					$liste = array();
					foreach ($soc->thirdparty_and_contact_phone_array() as $key => $value) {
						$liste[$key] = $value;
					}
					print " ".$langs->trans("or")." ";
					//var_dump($_REQUEST);exit;
					print $form->selectarray("receiver", $liste, GETPOST("receiver"), 1);
				}
				print '<span class="opacitymedium hideonsmartphone"> '.$langs->trans("SmsInfoNumero").'</span>';
			}
			print "</td></tr>\n";
		}

		// Message
		if ($this->withbody) {
			$defaultmessage = '';
			if ($this->param["models"] == 'body') {
				$defaultmessage = $this->withbody;
			}
			$defaultmessage = make_substitutions($defaultmessage, $this->substit);
			if (GETPOSTISSET("message")) {
				$defaultmessage = GETPOST("message", 'restricthtml');
			}
			// When a template was selected and applied, its content (without HTML and with substitutions done) replaces the message
			$modelmailselected = GETPOSTINT('modelmailselected');
			if ($this->withtemplates && GETPOST('modelselected', 'alpha') && $modelmailselected > 0) {
				$templatemessage = $this->getMessageFromTemplate($modelmailselected);
				if ($templatemessage !== '') {
					$defaultmessage = $templatemessage;
				}
			}
			$defaultmessage = str_replace('\n', "\n", $defaultmessage);

			print "<tr>";
			print '<td class="tdtop">'.$langs->trans("SmsText")."</td>";
			print "<td>";
			if ($this->withbodyreadonly) {
				print nl2br($defaultmessage);
				print '<input type="hidden" name="message" value="'.dol_escape_htmltag($defaultmessage).'">';
			} else {
				if ($this->withtemplates) {
					print $this->selectTemplate($modelmailselected);
				}
				print '<textarea class="quatrevingtpercent" name="message" id="message" rows="'.ROWS_4.'" onkeyup="limitChars(this, 160, \'charlimitinfospan\')">'.$defaultmessage.'</textarea>';
				print '<div id="charlimitinfo" class="opacitymedium">'.$langs->trans("SmsInfoCharRemain").': <span id="charlimitinfospan">'.(160 - dol_strlen($defaultmessage)).'</span></div></td>';
			}
			print "</td></tr>\n";
		}

		print '
           <tr>
            <td>'.$langs->trans("DelayBeforeSending").':</td>
            <td> <input name="deferred" id="deferred" size="4" value="0"></td></tr>

           <tr><td>'.$langs->trans("Priority").' :</td><td>
           <select name="priority" id="priority" class="flat">
           <option value="0">high</option>
           <option value="1">medium</option>
           <option value="2" selected>low</option>
           <option value="3">veryLow</option>
           </select></td></tr>

           <tr><td>'.$langs->trans("Type").' :</td><td>
           <select name="class" id="class" class="flat">
           <option value="0">Flash</option>
           <option value="1" selected>Standard</option>
           <option value="2">SIM</option>
           <option value="3">ToolKit</option>
           </select></td></tr>

           <tr><td>'.$langs->trans("DisableStopIfSupported").' :</td><td>
           <select name="disablestop" id="disablestop" class="flat">
           <option value="0" selected>No</option>
           <option value="1" selected>Yes</option>
           </select></td></tr>';

		print "</table>\n";


		if ($showform) {
			print '<div class="center">';
			print '<input type="submit" class="button" name="sendmail" value="'.dol_escape_htmltag($langs->trans("SendSms")).'">';
			if ($this->withcancel) {
				print '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;';
				print '<input class="button button-cancel" type="submit" name="cancel" value="'.dol_escape_htmltag($langs->trans("Cancel")).'">';
			}
			print '</div>';

			print "</form>\n";
		}

		print "<!-- End form SMS -->\n";
	}

	/**
	 *	Return the HTML combo list of email templates of type $this->withtemplates, with the button to apply the selected one
	 *
	 *	@param	int		$selected	Id of the selected template
	 *	@return	string				HTML string, or '' if there is no template
	 */
	public function selectTemplate($selected = 0)
	{
		global $langs, $user;

		include_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';

		$formmail = new FormMail($this->db);
		$result = $formmail->fetchAllEMailTemplate($this->withtemplates, $user, $langs);
		if ($result <= 0) {
			return '';
		}

		$templatearray = array();
		foreach ($formmail->lines_model as $line) {
			$reg = array();
			$label = (preg_match('/\((.*)\)/', $line->label, $reg) ? $langs->trans($reg[1]) : $line->label);	// Same as FormMail
			$templatearray[$line->id] = $label.($line->lang ? ' ('.$line->lang.')' : '');
		}

		$out = '<div class="marginbottomonly">';
		$out .= Form::selectarray('modelmailselected', $templatearray, $selected, $langs->trans("SelectATemplate"), 0, 0, '', 0, 0, 0, '', 'minwidth150', 1);
		$out .= '<input type="hidden" name="page_y" value="">';	// Filled by the class reposition, to keep the scroll position
		$out .= ' <input type="submit" class="button reposition smallpaddingimp" name="modelselected" value="'.dolPrintHTMLForAttribute($langs->trans("Apply")).'">';
		$out .= '</div>';

		return $out;
	}

	/**
	 *	Return the content of an email template of type $this->withtemplates, without HTML and with the substitutions of $this->substit done
	 *
	 *	@param	int		$templateid		Id of the email template
	 *	@return	string					Text of the SMS, or '' if the template is not found or not allowed
	 */
	public function getMessageFromTemplate($templateid)
	{
		global $langs, $user;

		include_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';

		$formmail = new FormMail($this->db);
		$template = $formmail->getEMailTemplate($this->db, $this->withtemplates, $user, $langs, $templateid);
		// When the template is not found (or not allowed), FormMail returns a generic default one with no id
		if (!is_object($template) || empty($template->id) || $template->id != $templateid || empty($template->content)) {
			return '';
		}

		$text = make_substitutions($template->content, $this->substit, $langs);
		$text = dol_string_nohtmltag($text, 2);
		$text = preg_replace('/[ \t]*\n[ \t]*/', "\n", $text);	// Remove spaces around line feeds, coming from the HTML indentation
		$text = preg_replace('/\n{3,}/', "\n\n", $text);

		return trim($text);
	}
}
