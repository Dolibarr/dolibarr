<?php
/* Copyright (C) 2005-2018  Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2014  Regis Houssin       <regis.houssin@inodbox.com>
 * Copyright (C) 2015       Raphaël Doursenaud  <rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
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
 * \file		htdocs/core/js/lib_head.js.php
 * \brief		File that include javascript functions (included if option use_javascript activated)
 * 				JQuery (providing object $) and JQuery-UI (providing $datepicker) libraries must be loaded before this file.
 */

if (!defined('MAIN_ALREADY_INCLUDED')) {
	if (!defined('NOREQUIRESOC')) {
		define('NOREQUIRESOC', '1');
	}
	if (!defined('NOCSRFCHECK')) {
		define('NOCSRFCHECK', 1);
	}
	if (!defined('NOTOKENRENEWAL')) {
		define('NOTOKENRENEWAL', 1);
	}
	if (!defined('NOLOGIN')) {
		define('NOLOGIN', 1);
	}
	if (!defined('NOREQUIREMENU')) {
		define('NOREQUIREMENU', 1);
	}
	if (!defined('NOREQUIREHTML')) {
		define('NOREQUIREHTML', 1);
	}
	if (!defined('NOREQUIREAJAX')) {
		define('NOREQUIREAJAX', '1');
	}

	session_cache_limiter('public');

	require_once '../../main.inc.php';
}
/**
 * @var Conf $conf
 * @var Translate $langs
 */


/**
 * View
 */
if (!defined('MAIN_ALREADY_INCLUDED')) {
	// Define javascript type
	top_httphead('text/javascript; charset=UTF-8');
	// Important: Following code is to avoid page request by browser and PHP CPU at each Dolibarr page access.
	header('Cache-Control: max-age=10800, public, must-revalidate');
}


// Define tradMonths javascript array (we define this in datepicker AND in parent page to avoid errors with IE8)
$tradMonths = array(
dol_escape_js($langs->transnoentitiesnoconv("Month01")),
dol_escape_js($langs->transnoentitiesnoconv("Month02")),
dol_escape_js($langs->transnoentitiesnoconv("Month03")),
dol_escape_js($langs->transnoentitiesnoconv("Month04")),
dol_escape_js($langs->transnoentitiesnoconv("Month05")),
dol_escape_js($langs->transnoentitiesnoconv("Month06")),
dol_escape_js($langs->transnoentitiesnoconv("Month07")),
dol_escape_js($langs->transnoentitiesnoconv("Month08")),
dol_escape_js($langs->transnoentitiesnoconv("Month09")),
dol_escape_js($langs->transnoentitiesnoconv("Month10")),
dol_escape_js($langs->transnoentitiesnoconv("Month11")),
dol_escape_js($langs->transnoentitiesnoconv("Month12"))
);

$tradMonthsShort = array(
$langs->trans("MonthShort01"),
$langs->trans("MonthShort02"),
$langs->trans("MonthShort03"),
$langs->trans("MonthShort04"),
$langs->trans("MonthShort05"),
$langs->trans("MonthShort06"),
$langs->trans("MonthShort07"),
$langs->trans("MonthShort08"),
$langs->trans("MonthShort09"),
$langs->trans("MonthShort10"),
$langs->trans("MonthShort11"),
$langs->trans("MonthShort12")
);

$tradDays = array(
$langs->trans("Sunday"),
$langs->trans("Monday"),
$langs->trans("Tuesday"),
$langs->trans("Wednesday"),
$langs->trans("Thursday"),
$langs->trans("Friday"),
$langs->trans("Saturday")
);

$tradDaysShort = array(
$langs->trans("ShortSunday"),
$langs->trans("ShortMonday"),
$langs->trans("ShortTuesday"),
$langs->trans("ShortWednesday"),
$langs->trans("ShortThursday"),
$langs->trans("ShortFriday"),
$langs->trans("ShortSaturday")
);

$tradDaysMin = array(
$langs->trans("SundayMin"),
$langs->trans("MondayMin"),
$langs->trans("TuesdayMin"),
$langs->trans("WednesdayMin"),
$langs->trans("ThursdayMin"),
$langs->trans("FridayMin"),
$langs->trans("SaturdayMin")
);


$dec = ',';
$thousand = ' ';
if ($langs->transnoentitiesnoconv("SeparatorDecimal") != "SeparatorDecimal") {
	$dec = $langs->transnoentitiesnoconv("SeparatorDecimal");
}
if ($langs->transnoentitiesnoconv("SeparatorThousand") != "SeparatorThousand") {
	$thousand = $langs->transnoentitiesnoconv("SeparatorThousand");
}
if ($thousand == 'Space') {
	$thousand = ' ';
}

?>
// Javascript libraries for Dolibarr ERP CRM (https://www.dolibarr.org)


/*
 * To start/stop Block UI
 */

function dolBlockUI(message = 'Loading...', indicatorUrl = '<?php echo DOL_URL_ROOT."/theme/".$conf->theme."/img/working.gif" ; ?>') {
	const block = document.getElementById('dol-block-ui');
	if (block != null) {
		const msgDiv = block.querySelector('.message');
		if (msgDiv != null) {
			msgDiv.innerText = message;
			msgDiv.style.backgroundImage = `url('${indicatorUrl}')`;
			block.style.display = 'flex';
		}
	}
}
function dolUnblockUI() {
	document.getElementById('dol-block-ui').style.display = 'none';
}


/*
 * For jQuery date picker
 */

var tradMonths = <?php echo json_encode($tradMonths) ?>;
var tradMonthsShort = <?php echo json_encode($tradMonthsShort) ?>;
var tradDays = <?php echo json_encode($tradDays) ?>;
var tradDaysShort = <?php echo json_encode($tradDaysShort) ?>;
var tradDaysMin = <?php echo json_encode($tradDaysMin) ?>;
var currencyCache = <?php echo json_encode($langs->cache_currencies) ?>;

// For JQuery date picker
$(document).ready(function() {
	$.datepicker.setDefaults({
		autoSize: true,
		changeMonth: true,
		changeYear: true,
		altField: '#timestamp',
		altFormat: '@'			// Gives a timestamp dateformat
	});
});

jQuery(function($){
	$.datepicker.regional[<?php echo "'".dol_escape_js($langs->defaultlang)."'"; ?>] = {
		closeText: <?php echo "'".dol_escape_js($langs->trans("Close2"))."'"; ?>,
		prevText: <?php echo "'".dol_escape_js($langs->trans("Previous"))."'"; ?>,
		nextText: <?php echo "'".dol_escape_js($langs->trans("Next"))."'"; ?>,
		currentText: <?php echo "'".dol_escape_js($langs->trans("Now"))."'"; ?>,
		monthNames: tradMonths,
		monthNamesShort: tradMonthsShort,
		dayNames: tradDays,
		dayNamesShort: tradDaysShort,
		dayNamesMin: tradDaysMin,
		weekHeader: <?php echo "'".dol_escape_js($langs->trans("Week"))."'"; ?>,
		dateFormat: <?php echo "'".dol_escape_js($langs->trans("FormatDateShortJQuery"))."'"; ?>,	/* Note dd/mm/yy means year on 4 digit in jquery format */
		firstDay: <?php echo getDolGlobalInt('MAIN_START_WEEK', 1); ?>,
		isRTL: <?php echo($langs->trans("DIRECTION") == 'rtl' ? 'true' : 'false'); ?>,
		showMonthAfterYear: false,  	/* TODO add specific to country	*/
		 yearSuffix: ''			/* TODO add specific to country */
	};
	$.datepicker.setDefaults($.datepicker.regional[<?php echo "'".dol_escape_js($langs->defaultlang)."'"; ?>]);
});



/**
 * Set array used for select2 translations
 */

var select2arrayoflanguage = {
	matches: function (matches) { return matches + <?php echo "' ".dol_escape_js($langs->transnoentitiesnoconv("Select2ResultFoundUseArrows"))."'"; ?>; },
	noResults: function () { return <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Select2NotFound"))."'"; ?>; },
	inputTooShort: function (input) {
		var n = input.minimum;
		/*console.log(input); console.log(input.minimum);*/
		if (n > 1) return <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Select2Enter"))." '"; ?> + n + <?php echo "' ".dol_escape_js($langs->transnoentitiesnoconv("Select2MoreCharacters"))."'"; ?>;
			else return <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Select2Enter"))." '"; ?> + n + <?php echo "' ".dol_escape_js($langs->transnoentitiesnoconv("Select2MoreCharacter"))."'"; ?>
		},
	loadMore: function (pageNumber) { return <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Select2LoadingMoreResults"))."'"; ?>; },
	searching: function () { return <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Select2SearchInProgress"))."'"; ?>; }
};


/**
 * For calendar input
 */

// Returns an object given an id
function getObjectFromID(id){
	var theObject;
	if(document.getElementById)
		theObject=document.getElementById(id);
	else
		theObject=document.all[id];
	return theObject;
}

// Called after the selection or typing of a date to save details into detailed fields
function dpChangeDay(dateFieldID, format)
{
	console.log("Call dpChangeDay, we save date from field "+dateFieldID+" into detailed fields from format = "+format);

	var thefield = getObjectFromID(dateFieldID);
	var thefieldday = getObjectFromID(dateFieldID+"day");
	var thefieldmonth = getObjectFromID(dateFieldID+"month");
	var thefieldyear = getObjectFromID(dateFieldID+"year");

	console.log("string date value is " + thefield.value);

	var date = getDateFromFormat(thefield.value, format);

	if (date)
	{
		thefieldday.value = date.getDate();
		if (thefieldday.onchange) thefieldday.onchange.call(thefieldday);
		thefieldmonth.value = date.getMonth()+1;
		if (thefieldmonth.onchange) thefieldmonth.onchange.call(thefieldmonth);
		thefieldyear.value = date.getFullYear();
		if (thefieldyear.onchange) thefieldyear.onchange.call(thefieldyear);

		return 1;
	}

	// Replace yyyy into yy
	newformat = format.replace(/yyyy/g, 'yy');
	if (newformat != format) {
		console.log("dpChangeDay, we try now from format = "+newformat);

		var date = getDateFromFormat(thefield.value, newformat);
		//console.log(date);
		if (date)
		{
			thefieldday.value = date.getDate();
			if (thefieldday.onchange) thefieldday.onchange.call(thefieldday);
			thefieldmonth.value = date.getMonth()+1;
			if (thefieldmonth.onchange) thefieldmonth.onchange.call(thefieldmonth);
			thefieldyear.value = date.getFullYear();
			if (thefieldyear.onchange) thefieldyear.onchange.call(thefieldyear);

			return 2;
		}
	}

	thefieldday.value = '';
	if (thefieldday.onchange) thefieldday.onchange.call(thefieldday);
	thefieldmonth.value = '';
	if (thefieldmonth.onchange) thefieldmonth.onchange.call(thefieldmonth);
	thefieldyear.value = '';
	if (thefieldyear.onchange) thefieldyear.onchange.call(thefieldyear);

	return 0;
}


/*
 * =================================================================
 * Function: formatDate(javascript object Date(), format)
 * Purpose: Returns a date in the output format specified. The format string can use the following tags:
 * Year | yyyy (4 digits), yy (2 digits)
 * Month | MM (2 digits)
 * Day of Month | dd (2 digits)
 * Hour (1-12) | hh (2 digits) Hour (0-23) | HH (2 digits)
 * Minute | mm (2 digits)
 * Second | ss (2 digits)
 * Author: Laurent Destailleur Author: Matelli (see http://matelli.fr/showcases/patchs-dolibarr/update-date-input-in-action-form.html)
 * Licence: GPL
 * ==================================================================
 */
function formatDate(date,format)
{
	// alert('formatDate date='+date+' format='+format);

	// Force parameters to string
	format=format+"";

	var result="";

	var year=date.getFullYear();
	var month=date.getMonth()+1;
	var day=date.getDate();
	var hour=date.getHours();
	var minute=date.getMinutes();
	var seconde=date.getSeconds();

	var i=0;
	while (i < format.length)
	{
		c=format.charAt(i);	// Recupere char du format
		var substr = '';
		j=i;
		while ((format.charAt(j)==c) && (j < format.length))	// Recupere char successif identiques
		{
			substr += format.charAt(j++);
		}

		// alert('substr='+substr);
		if (substr == 'yyyy')      { result=result+year; }
		else if (substr == 'yy')   { result=result+year.substring(2,4); }
		else if (substr == 'M')    { result=result+month; }
		else if (substr == 'MM')   { result=result+(month<1||month>9?"":"0")+month; }
		else if (substr == 'd')    { result=result+day; }
		else if (substr == 'dd')   { result=result+(day<1||day>9?"":"0")+day; }
		else if (substr == 'hh')   { if (hour > 12) hour-=12; result=result+(hour<0||hour>9?"":"0")+hour; }
		else if (substr == 'HH')   { result=result+(hour<0||hour>9?"":"0")+hour; }
		else if (substr == 'mm')   { result=result+(minute<0||minute>9?"":"0")+minute; }
		else if (substr == 'ss')   { result=result+(seconde<0||seconde>9?"":"0")+seconde; }
		else { result=result+substr; }

		i+=substr.length;
	}

	// alert(result);
	return result;
}

/*
 * =================================================================
 * Function: getDateFromFormat(date_string, format_string)
 * Purpose:  This function takes a date string and a format string.
 * It parses the date string with format and it
 * returns the date as a javascript Date() object. If date does not match
 * format, it returns 0. The format string can use the following tags:
 * Field        | Tags
 * -------------+-----------------------------------
 * Year         | yyyy (4 digits), yy (2 digits)
 * Month        | MM (2 digits)
 * Day of Month | dd (2 digits)
 * Hour (1-12)  | hh (2 digits)
 * Hour (0-23)  | HH (2 digits)
 * Minute       | mm (2 digits)
 * Second       | ss (2 digits)
 * Author: Laurent Destailleur
 * Licence: GPL
 * ==================================================================
 */
function getDateFromFormat(val, format)
{
	// alert('getDateFromFormat val='+val+' format='+format);

	// Force parameters to string
	val = val+"";
	format = format+"";

	if (val == '') return 0;

	var now=new Date();
	var year=now.getFullYear();
	var month=now.getMonth()+1;
	var day=now.getDate();
	var hour=now.getHours();
	var minute=now.getMinutes();
	var seconde=now.getSeconds();

	var i=0;
	var d=0;    // -d- follows the date string while -i- follows the format string

	while (i < format.length)
	{
		c=format.charAt(i);	// Recupere char du format
		substr="";
		j=i;
		while ((format.charAt(j)==c) && (j < format.length))	// Get successive similar characters
		{
			substr += format.charAt(j++);
		}

		// alert('substr='+substr);
		if (substr == "yyyy") year=getIntegerInString(val,d,4,4);
		if (substr == "yy")   year=""+(getIntegerInString(val,d,2,2)-0+2000); /*  #28334 */
		if (substr == "MM" ||substr == "M")
		{
			month=getIntegerInString(val,d,1,2);
			if (month) d -= 2- month.length;
		}
		if (substr == "dd")
		{
			day=getIntegerInString(val,d,1,2);
			if (day) d -= 2- day.length;
		}
		if (substr == "HH" ||substr == "hh" )
		{
			hour=getIntegerInString(val,d,1,2);
			if (dhouray) d -= 2- hour.length;
		}
		if (substr == "mm"){
			minute=getIntegerInString(val,d,1,2);
			if (minute) d -= 2- minute.length;
		}
		if (substr == "ss")
		{
			seconde=getIntegerInString(val,d,1,2);
			if (seconde) d -= 2- seconde.length;
		}

		i+=substr.length;
		d+=substr.length;
	}

	// Check if format param are ok
	if (year==null||year<1) { return 0; }
	if (month==null||(month<1)||(month>12)) { return 0; }
	if (day==null||(day<1)||(day>31)) { return 0; }
	if (hour==null||(hour<0)||(hour>24)) { return 0; }
	if (minute==null||(minute<0)||(minute>60)) { return 0; }
	if (seconde==null||(seconde<0)||(seconde>60)) { return 0; }

	// alert(year+' '+month+' '+day+' '+hour+' '+minute+' '+seconde);
	return new Date(year,month-1,day,hour,minute,seconde);
}

/*
 * =================================================================
 * Function: stringIsInteger(string)
 * Purpose:  Return true if string is an integer
 * ==================================================================
 */
function stringIsInteger(str)
{
	var digits="1234567890";
	for (var i=0; i < str.length; i++)
	{
		if (digits.indexOf(str.charAt(i))==-1)
		{
			return false;
		}
	}
	return true;
}

/*
 * =================================================================
 * Function: getIntegerInString(string,pos,minlength,maxlength)
 * Purpose:  Return part of string from position i that is integer
 * ==================================================================
 */
function getIntegerInString(str,i,minlength,maxlength)
{
	for (var x=maxlength; x>=minlength; x--)
	{
		var substr=str.substring(i,i+x);
		if (substr.length < minlength) { return null; }
		if (stringIsInteger(substr)) { return substr; }
	}
	return null;
}


/*
 * =================================================================
 * Purpose: Clean string to have it url encoded
 * Input:   s
 * Author:  Laurent Destailleur
 * Licence: GPL
 * ==================================================================
 */
function urlencode(s) {
	var news = s;
	if (typeof news === "number") {
		news = news.toString();
	}
	news = news.replace(/\+/gi,'%2B');
	news = news.replace(/&/gi,'%26');
	return news;
}


/*
 * =================================================================
 * Purpose: Clean string to get a HTML coded string.
 * Input:   s
 * Author:  Laurent Destailleur
 * Licence: GPL
 * ==================================================================
 */
function htmlEntityDecodeJs(inp){
	var replacements = {'&lt;':'<','&gt;':'>','&sol;':'/','&quot;':'"','&apos;':'\'','&amp;':'&','&nbsp;':' '};
	if (inp) {
	  for(var r in replacements){
		inp = inp.replace(new RegExp(r,'g'),replacements[r]);
	  }
	  return inp.replace(/&#(\d+);/g, function(match, dec) {
		return String.fromCharCode(dec);
	  });
	} else {
		return '';
	}
}


/*
 * =================================================================
 * Purpose: Applique un delai avant execution. Used for autocompletion of companies.
 * Input:   funct, delay
 * Author:  Regis Houssin
 * Licence: GPL
 * ==================================================================
 */
 function ac_delay(funct,delay) {
	 // delay before start of action
	  setTimeout(funct,delay);
}


/*
 * =================================================================
 * Purpose:
 * Clean values of a "Sortable.serialize". Used by drag and drop.
 * Input:   expr
 * Author:  Regis Houssin
 * Licence: GPL
 * ==================================================================
 */
function cleanSerialize(expr) {
	if (typeof(expr) != 'string') {
		return '';
	}
	var reg = new RegExp("(&)", "g");
	var reg2 = new RegExp("[^A-Z0-9,]", "g");
	var liste1 = expr.replace(reg, ",");
	return liste1.replace(reg2, "");
}


/*
 * Purpose: Fonction to open a confirm popup on a click of a link
 * Input:   msg
 * Input:   id
 * Input:   popupWidth
 * Input:   popupHeight
 * Input:   disableCancelButton
 * Licence: GPL
 * See also document_preview() that also maje a dialogforpopup.dialog().
 * See also newpopup that use window.open.
 */
function confirmDolibarr(msg, id, popupWidth = 400, popupHeight = 300, disableCancelButton = 0) {
	let alink = document.getElementById(id);
	let title = <?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Note"))."'"; ?>;

	if (alink.getAttribute("data-alreadyclicked") === "1") {
		return true;
	}

	console.log("Call confirmDolibarr disableCancelButton="+disableCancelButton);

	let buttons = {};
	if (disableCancelButton === 0) {
		buttons[<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Cancel"))."'"; ?>] = function () {
		   $(this).dialog("close");
		};
	}
	buttons[<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Confirm"))."'"; ?>] = function () {
		console.log("We click OK"); $(this).dialog("close"); alink.setAttribute("data-alreadyclicked", "1"); alink.click(); return false;
	};

	new Promise(res => {
			$("#dialogforpopup").text(msg).dialog({
			  closeOnEscape: true,
			  resizable: true,
			  modal: true,
			  width: popupWidth,
			  height: popupHeight,
			  title: title,
			  buttons: buttons
			});
		});

	return false;
}


/*
 * Used by button to set on/off.
 * Call url then make complementary action (like show/hide, enable/disable or set another option).
 *
 * @param	string	url			Url (warning: as any url called in ajax mode, the url called here must not renew the token)
 * @param	string	code		Code
 * @param	string	input		Array of complementary actions to do if success
 * @param	int		entity		Entity
 * @param	int		strict		Strict (0=?, 1=?)
 * @param   int     forcereload Force reload
 * @param   int     userid      User id
 * @param   string  token       Token
 * @param	int		value       Value to set
 * @param	int		userconst	1=On/Off of user constant instead of global const
 * @return   boolean
 */
function setConstant(url, code, input, entity, strict, forcereload, userid, token, value, userconst) {
	var saved_url = url; /* avoid undefined url */

	$.post( url, {
		action: "set",
		name: code,
		entity: entity,
		token: token,
		value: value,
		userconst: userconst
	},
	function() {	/* handler for success of post */
		console.log("Ajax url request to set constant is a success. Make complementary actions and then forcereload="+forcereload+" value="+value);
		if (value == 0) {
			$("#set_" + code).show();
			$("#del_" + code).hide();
		} else {
			$("#set_" + code).hide();
			$("#del_" + code).show();
		}
		$.each(input, function(type, data) {
			// Enable another element
			if (type == "disabled" && strict != 1) {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					$(newvalue).removeAttr("disabled");
					if ($(newvalue).hasClass("butActionRefused") == true) {
						$(newvalue).removeClass("butActionRefused");
						$(newvalue).addClass("butAction");
					}
				});
			} else if (type == "enabled") {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					if (strict == 1)
						$(newvalue).removeAttr("disabled");
					else
						$(newvalue).attr("disabled", true);
					if ($(newvalue).hasClass("butAction") == true) {
						$(newvalue).removeClass("butAction");
						$(newvalue).addClass("butActionRefused");
					}
				});
			// Show another element
			} else if (type == "showhide" || type == "show") {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					$(newvalue).show();
				});
			// Set another constant
			} else if (type == "set") {
				$.each(data, function(key, value) {
					$("#set_" + key).hide();
					$("#del_" + key).show();
					$.post( saved_url, {
						action: "set",
						name: key,
						value: value,
						entity: entity,
						token: token
					});
				});
			}
		});

		// Execute js context Dolibarr Hooks
		if (typeof Dolibarr != 'undefined') {
			Dolibarr.executeHook('setConstant', {url : saved_url, code, input, entity, strict, forcereload, userid, token, value, userconst});
		}

		if (forcereload) {
			var url = new URL(window.location.href);
			url.hash = '';							/* remove fragment so new params are added into query string and not into fragment (a change of fragment only does not reload the page) */

			/* reset action param */
			url.searchParams.delete('action');

			/* reset dol_resetcache param */
			url.searchParams.set('dol_resetcache', '1');

			/* reset page_y param */
			var page_y = $(dolGetMainScrollElement()).scrollTop();
			url.searchParams.delete('page_y');
			if (page_y > 0) {
				url.searchParams.set('page_y', page_y);
			}
			console.log("url to redirect = "+url.toString());

			window.location.href = url.toString();
			//location.reload();
			return false;
		}
	}).fail(function(error) { console.error("Error, we force reload"); location.reload(); });	/* When it fails, we always force reload to have setEventErrorMessages in session visible */

	return true;
}

/*
 * Used by button to set on/off
 * Call url then make complementary action (like show/hide, enable/disable or set another option).
 *
 * @param	string		url			Url (warning: as any url called in ajax mode, the url called here must not renew the token)
 * @param	string		code		Code
 * @param	string		input		Array of complementary actions to do if success
 * @param	int			entity		Entity
 * @param	int			strict		Strict
 * @param   int     	forcereload Force reload
 * @param   int     	userid      User id
 * @param   string  	token       Token
 * @param	int			userconst	1=On/Off of user constant instead of global const
 * @return  boolean
 */
function delConstant(url, code, input, entity, strict, forcereload, userid, token, userconst) {
	var saved_url = url; /* avoid undefined url */

	$.post( url, {
		action: "del",
		name: code,
		entity: entity,
		token: token,
		userconst: userconst
	},
	function() {
		console.log("Ajax url request to delete constant is success. Make complementary actions and then forcereload="+forcereload);
		$("#del_" + code).hide();
		$("#set_" + code).show();
		$.each(input, function(type, data) {
			// Disable another element
			if (type == "disabled") {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					$(newvalue).attr("disabled", true);
					if ($(newvalue).hasClass("butAction") == true) {
						$(newvalue).removeClass("butAction");
						$(newvalue).addClass("butActionRefused");
					}
				});
			} else if (type == "enabled" && strict != 1) {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					$(newvalue).removeAttr("disabled");
					if ($(newvalue).hasClass("butActionRefused") == true) {
						$(newvalue).removeClass("butActionRefused");
						$(newvalue).addClass("butAction");
					}
				});
			// Hide another element
			} else if (type == "showhide" || type == "hide") {
				$.each(data, function(key, value) {
					var newvalue=((value.search("^#") < 0 && value.search("^\.") < 0) ? "#" : "") + value;
					$(newvalue).hide();
				});
			// Delete another constant
			} else if (type == "del") {
				$.each(data, function(key, value) {
					$("#del_" + value).hide();
					$("#set_" + value).show();
					$.post( saved_url, {
						action: "del",
						name: value,
						entity: entity,
						token: token
					});
				});
			}
		});

		// Execute js context Dolibarr Hooks
		if (typeof Dolibarr != 'undefined') {
			Dolibarr.executeHook('delConstant', {url : saved_url, code, input, entity, strict, forcereload, userid, token, userconst});
		}

		if (forcereload) {
			var url = new URL(window.location.href);
			url.hash = '';							/* remove fragment so new params are added into query string and not into fragment (a change of fragment only does not reload the page) */
			url.searchParams.set('dol_resetcache', '1');
			var page_y = $(dolGetMainScrollElement()).scrollTop();
			url.searchParams.delete('page_y');
			if (page_y > 0) {
				url.searchParams.set('page_y', page_y);
			}
			console.log("url to redirect = "+url.toString());

			window.location.href = url.toString();
			//location.reload();
			return false;
		}
	}).fail(function(error) { console.log("Error, we force reload"); location.reload(); });	/* When it fails, we always force reload to have setEventErrorMessages in session visible */

	return true;
}

/*
 * Call the setConstant or delConstant but with a confirmation before.
 * Used by button to set on/off.
 *
 * @param	string	action		Action
 * @param	string	url			Url
 * @param	string	code		Code
 * @param	string	input		Array of complementary actions to do if success
 * @param	string	box			Box
 * @param	int		entity		Entity
 * @param	int		yesButton	yesButton
 * @param	int		noButton	noButton
 * @param	int		strict		Strict
 * @param   int     userid      User id
 * @param   string  token       Token
 * @return  boolean
 */
function confirmConstantAction(action, url, code, input, box, entity, yesButton, noButton, strict, userid, token) {
	var boxConfirm = box;
	$("#confirm_" + code)
			.attr("title", boxConfirm.title)
			.html(boxConfirm.content)
			.dialog({
				resizable: false,
				height: 170,
				width: 500,
				modal: true,
				buttons: [
					{
						id : 'yesButton_' + code,
						text : yesButton,
						click : function() {
							if (action == "set") {
								setConstant(url, code, input, entity, strict, 0, userid, token, 1);
							} else if (action == "del") {
								delConstant(url, code, input, entity, strict, 0, userid, token);
							}
							// Close dialog
							$(this).dialog("close");
							// Execute another method
							if (boxConfirm.method) {
								var fnName = boxConfirm.method;
								if (window.hasOwnProperty(fnName)) {
									window[fnName]();
								}
							}
						}
					},
					{
						id : 'noButton_' + code,
						text : noButton,
						click : function() {
							$(this).dialog("close");
						}
					}
				]
			});
	// For information dialog box only, hide the noButton
	if (boxConfirm.info) {
		$("#noButton_" + code).button().hide();
	}

	return true;
}


/*
 * =================================================================
 * This is to allow to transform all select box into ajax autocomplete box
 * with just one line:
 * $(function() { $( "#idofmylist" ).combobox(); });
 * Do not use it on large combo boxes
 * =================================================================
 */
(function( $ ) {
	$.widget( "ui.combobox", {
		options: {
			minLengthToAutocomplete: 0
		},
		_create: function() {
			var savMinLengthToAutocomplete = this.options.minLengthToAutocomplete;
			var self = this,
				select = this.element.hide(),
				selected = select.children( ":selected" ),
				value = selected.val() ? selected.text() : "";
			var input = this.input = $( "<input>" )
				.insertAfter( select )
				.val( value )
				.attr('id', 'inputautocomplete'+select.attr('id'))
				.autocomplete({
					delay: 0,
					minLength: this.options.minLengthToAutocomplete,
					source: function( request, response ) {
						var matcher = new RegExp( $.ui.autocomplete.escapeRegex(request.term), "i" );
						response( select.children( "option:enabled" ).map(function() {
							var text = $( this ).text();
							if ( this.value && ( !request.term || matcher.test(text) ) )
								return {
									label: text.replace(
										new RegExp(
											"(?![^&;]+;)(?!<[^<>]*)(" +
											$.ui.autocomplete.escapeRegex(request.term) +
											")(?![^<>]*>)(?![^&;]+;)", "gi"
										), "<strong>$1</strong>" ),
									value: text,
									option: this
								};
						}) );
					},
					select: function( event, ui ) {
						ui.item.option.selected = true;
						self._trigger( "selected", event, {
							item: ui.item.option
						});
					},
					change: function( event, ui ) {
						if ( !ui.item ) {
							var matcher = new RegExp( "^" + $.ui.autocomplete.escapeRegex( $(this).val() ) + "$", "i" ),
								valid = false;
							select.children( "option" ).each(function() {
								if ( $( this ).text().match( matcher ) ) {
									this.selected = valid = true;
									return false;
								}
							});
							if ( !valid ) {
								// remove invalid value, as it didn't match anything
								$( this ).val( "" );
								select.val( "" );
								input.data("ui-autocomplete").term = "";
								return false;
							}
						}
					}
				})
				.addClass( "ui-widget ui-widget-content ui-corner-left dolibarrcombobox" );

			const widgetInstance = input.data("ui-autocomplete");
			if (widgetInstance) {
				widgetInstance._renderItem = function( ul, item ) {
					return $("<li>")
						.data( "ui-autocomplete-item", item ) // jQuery UI > 1.10.0
						.append( "<a>" + item.label + "</a>" )
						.appendTo( ul );
				};
			}

			this.button = $( "<button type=\'button\'>&nbsp;</button>" )
				.attr( "tabIndex", -1 )
				.attr( "title", "Show All Items" )
				.insertAfter( input )
				.button({
					icons: {
						primary: "ui-icon-triangle-1-s"
					},
					text: false
				})
				.removeClass( "ui-corner-all" )
				.addClass( "ui-corner-right ui-button-icon" )
				.click(function() {
					// close if already visible
					if ( input.autocomplete( "widget" ).is( ":visible" ) ) {
						input.autocomplete( "close" );
						return;
					}

					// pass empty string as value to search for, displaying all results
					input.autocomplete({ minLength: 0 });
					input.autocomplete( "search", "" );
					input.autocomplete({ minLength: savMinLengthToAutocomplete });
					input.focus();
				});
		},

		destroy: function() {
			this.input.remove();
			this.button.remove();
			this.element.show();
			$.Widget.prototype.destroy.call( this );
		}
	});
})( jQuery );



/**
 * Function to output a dialog box for copy/paste
 *
 * @param	text		Text to put into copy/paste area
 * @param	text2		Text to put under the copy/paste area
 * @param   popupTitle	Text to show as title
 */
function copyToClipboard(text, text2, popupTitle = '')
{
	text = text.replace(/<br>/g,"\n");
	var newElem = '<textarea id="coordsforpopup" style="border: none; width: 90%; height: 120px;">'+text+'</textarea><br><br>'+text2;
	/* alert(newElem); */
	$("#dialogforpopup").html(newElem);
	$("#dialogforpopup").dialog({title: popupTitle});
	$("#coordsforpopup").select();

	return false;
}


/**
 * Show a popup HTML page. Use the "window.open" function.
 *
 * @param	url			Url
 * @param	title  		Title of popup
 * @return	boolean		False
 * @see document_preview() and confirmDolibarr()
 */
function newpopup(url, title) {
	var argv = newpopup.arguments;
	var argc = newpopup.arguments.length;
	var tmp = url;
	console.log("newpopup "+argv[2]+" "+argv[3]);
	var l = (argc > 2) ? argv[2] : 600;
	var h = (argc > 3) ? argv[3] : 400;
	var left = (screen.width - l)/2;
	var top = (screen.height - h)/2;
	var wfeatures = "directories=0,menubar=0,status=0,resizable=0,scrollbars=1,toolbar=0,location=0,width=" + l +",height=" + h + ",left=" + left + ",top=" + top;
	fen = window.open(tmp, title, wfeatures);

	return false;
}

/**
 * Function to show a document preview popup. It uses the "dialog" function.
 * The "a" tag around the "img" must have the src='', class='documentpreview', mime='image/xxx', target='_blank' from getAdvancedPreviewUrl().
 *
 * @param 	file 		Url
 * @param 	type 		Mime file type ("image/jpeg", "application/pdf", "text/html")
 * @param 	title		Title of popup
 * @return	void
 * @see also confirmDolibarr() that also make a dialogforpopup.dialog()
 * @see also newpopup()that use window.open
 */
function document_preview(file, type, title)
{
	var ValidImageTypes = ["image/gif", "image/jpeg", "image/png", "image/webp"];
	var showOriginalSizeButton = false;

	console.log("document_preview A click was done: file="+file+", type="+type+", title="+title);

	/* If we are into an iframe (like the media manager opened into a dialog popup), we show the preview into the parent window so the modal overlay covers the whole screen */
	try {
		if (window.parent && window.parent !== window && typeof window.parent.document_preview === 'function' && window.parent.jQuery && window.parent.jQuery("#dialogforpopup").length > 0) {
			console.log("document_preview We are into an iframe, so we show the preview into the parent window");
			window.parent.document_preview(new URL(file, window.location.href).href, type, title);
			return;
		}
	} catch (e) {
		console.log("document_preview Parent window is not reachable, so we show the preview into the current window");
	}

	if ($.inArray(type, ValidImageTypes) < 0) {
		/* Not an image */
		var object_width = '100%';
		var object_height = '98%';

		var popupWidth = '85%';
		var popupHeight = $( window ).height() * 0.90 - 100;

		show_preview('notimage');

	} else {
		/* This is an image */
		var object_width = 0;
		var object_height = 0;

		var img = new Image();

		img.src = file;
		img.onload = function() {
			object_width = this.width;		/* the real width of image */
			object_height = this.height;	/* the real height of image */

			/* Complete title with size of image */
			title = title + ' (' + object_width + ' x ' + object_height + ')';

			popupWidth = $( window ).width() * 0.85 - 50;
			console.log("object_width="+object_width+" popup window width="+popupWidth);
			if (object_width < popupWidth) {
				console.log("Object width is small, we set width of popup according to image width.");
				popupWidth = object_width + 50
			}
			if (popupWidth < 250) {	/* Set a minimal width because we need to have neough space for the buttons */
				popupWidth = 250;
			}

			popupHeight = $( window ).height() * 0.90 - 160;
			console.log("object_height="+object_height+" popup window height="+popupHeight);
			if (object_height < (popupHeight - 160)) {
				console.log("Object height is small, we set height of popup according to image height.");
				popupHeight = object_height + 160
			} else {
				showOriginalSizeButton = true;
			}

			console.log("popupWidth="+popupWidth+" popupHeight="+popupHeight);

			show_preview('image');

		};
	}

	/* This function is local to document_preview. Variables like file, type, title, object_width and object_height are global inside this function */
	function show_preview(mode) {
		/* console.log("mode="+mode+" file="+file+" type="+type+" title=title+" width="+popupWidth+" height="+popupHeight); */
		/* The content of the object tag is displayed by the browser when it cannot render the
		   document itself. Chrome on Android does not render a PDF inside an object, so without
		   this the preview area stays empty and the file cannot be reached at all. */
		var newElem = '<object name="objectpreview" data="'+file+'" type="'+type+'" width="'+object_width+'" height="'+object_height+'" param="noparam">';
		newElem += '<a href="'+file+'" target="_blank" rel="noopener noreferrer">'+<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("Download"))."'"; ?>+'</a>';
		newElem += '</object>';

		optionsbuttons = {}
		if (mode == 'image') {
			var curRot = 0;
			var savMaxHeight = 0;
			optionsbuttons = {
				<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("RotateImage"))."'"; ?>: function() { curRot += 90; jQuery(".ui-dialog-content.ui-widget-content > object").css("transform","rotate(" + curRot + "deg)"); },
				<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("CloseWindowShort"))."'"; ?>: function() { $( this ).dialog( "close" ); }
				};
			if (showOriginalSizeButton) {
				optionsbuttons = {
					<?php echo "'".dol_escape_js($langs->transnoentitiesnoconv("OriginalSize"))."'"; ?>: function() { console.log("Click on original size button"); savMaxHeight = jQuery(".ui-dialog-content.ui-widget-content > object").css("max-height"); console.log("savMaxHeight="+savMaxHeight); jQuery(".ui-dialog-content.ui-widget-content > object").css({ "max-height": (savMaxHeight == "none" ? "100%" : "none") }); },
					  ...optionsbuttons
				};
			}
		}

		$("#dialogforpopup").addClass("center");
		$("#dialogforpopup").html(newElem);

		$("#dialogforpopup").dialog({
			closeOnEscape: true,
			resizable: true,
			width: popupWidth,
			height: popupHeight,
			modal: true,
			title: title,
			buttons: optionsbuttons
		});

		if (showOriginalSizeButton) {
			jQuery(".ui-dialog-content.ui-widget-content > object").css({ "max-height": "100%", "width": "auto", "margin-left": "auto", "margin-right": "auto", "display": "block" });
		}
	}
}

/*
 * Provide a function to get an URL GET parameter in javascript
 *
 * @param 	name				Name of parameter
 * @param	valueifnotfound		Value if not found
 * @return	string				Value
 */
function getParameterByName(name, valueifnotfound)
{
	name = name.replace(/[\[]/, "\\[").replace(/[\]]/, "\\]");
	var regex = new RegExp("[\\?&]" + name + "=([^&#]*)"),
		results = regex.exec(location.search);
	return results === null ? valueifnotfound : decodeURIComponent(results[1].replace(/\+/g, " "));
}

/*
 * Fix of the tableDnD plugin for touch screens: it returns viewport coordinates (clientY) for touch events but page coordinates for
 * mouse events, so drag is wrong and its autoscroll keeps scrolling up. We return page coordinates for touch events too.
 */
if (typeof jQuery !== 'undefined' && jQuery.tableDnD && typeof jQuery.tableDnD.mouseCoords === 'function') {
	var dolTableDnDMouseCoordsOrig = jQuery.tableDnD.mouseCoords;
	jQuery.tableDnD.mouseCoords = function(e) {
		if (e.originalEvent && e.originalEvent.changedTouches && e.originalEvent.changedTouches.length > 0) {
			return {
				x: e.originalEvent.changedTouches[0].pageX,
				y: e.originalEvent.changedTouches[0].pageY
			};
		}
		return dolTableDnDMouseCoordsOrig.call(this, e);
	};
}

/*
 * Return the element that scrolls the main area of the page: #id-right when the theme makes it scrollable, else the document
 *
 * @return	Element				Element to use with jQuery scrollTop()
 */
function dolGetMainScrollElement()
{
	var idright = document.getElementById("id-right");
	if (idright) {
		var overflowy = window.getComputedStyle(idright).overflowY;
		if (overflowy == "auto" || overflowy == "scroll") {
			return idright;
		}
	}
	return document.scrollingElement || document.documentElement;
}

/*
 * Submit the form of a confirm box. Jump to the target url with a GET, but submit a POST form
 * instead when this url is too long to be accepted by the web server ("Request-URI Too Long").
 *
 * @param	urljump				Target url with all its parameters, for the GET
 * @param	page				Target page, used as action of the POST form
 * @param	options				Parameters of the form, as a query string (token included)
 * @param	maxurllength		Max length of an url we accept to use with a GET
 * @return	void
 */
function dolSubmitConfirmForm(urljump, page, options, maxurllength)
{
	// A double quote in a GET parameter is always refused by the WAF (waf.inc.php, type 1),
	// while a POST body is checked with type 0 which does not apply that rule. So a value
	// containing a double quote must be posted, whatever the url length is.
	var hasquote = urljump.indexOf('%22') >= 0 || urljump.indexOf('"') >= 0;

	if (urljump.length <= maxurllength && !hasquote) {
		location.href = urljump;
		return;
	}

	console.log("dolSubmitConfirmForm: url is "+urljump.length+" chars long"+(hasquote ? " or contains a double quote" : "")+", we submit a POST form instead of a GET");

	var form = document.createElement("form");
	form.method = "POST";
	form.action = page;
	form.style.display = "none";

	options.split("&").forEach(function(param) {
		if (param === "") return;
		var pos = param.indexOf("=");
		var input = document.createElement("input");
		input.type = "hidden";
		input.name = (pos < 0 ? param : param.substring(0, pos));
		input.value = (pos < 0 ? "" : decodeURIComponent(param.substring(pos + 1)));
		form.appendChild(input);
	});

	document.body.appendChild(form);
	form.submit();
}

/**
 * Get the list of possible operators for a given field type that we can use in the generic filter.
 */
function getOperatorsForFieldType(type, maybenull = 0) {
	console.log('Get list of operators for type='+type);

	// Define the list of operators for each general field category (keys starting with 'separator' are shown as a non selectable separator)
	const operatorList = {
		selectlink: {
			Is: <?php print "'".dol_escape_js($langs->trans('Is'))."'"; ?>,
			IsNot: <?php print "'".dol_escape_js($langs->trans('IsNot'))."'"; ?>,
			separator1: '--------',
			IsInList: <?php print "'".dol_escape_js($langs->trans('IsInList'))."'"; ?>,
			IsNotInList: <?php print "'".dol_escape_js($langs->trans('IsNotInList'))."'"; ?>
		},
		text: {
			Is: <?php print "'".dol_escape_js($langs->trans('Is'))."'"; ?>,
			IsNot: <?php print "'".dol_escape_js($langs->trans('IsNot'))."'"; ?>,
			separator1: '--------',
			Contains: <?php print "'".dol_escape_js($langs->trans('Contains'))."'"; ?>,
			DoesNotContain: <?php print "'".dol_escape_js($langs->trans('DoesNotContain'))."'"; ?>,
			separator2: '--------',
			StartsWith: <?php print "'".dol_escape_js($langs->trans('StartsWith'))."'"; ?>,
			EndsWith: <?php print "'".dol_escape_js($langs->trans('EndsWith'))."'"; ?>,
			separator3: '--------',
			IsInList: <?php print "'".dol_escape_js($langs->trans('IsInList'))."'"; ?>,
			IsNotInList: <?php print "'".dol_escape_js($langs->trans('IsNotInList'))."'"; ?>
		},
		number: {
			'=': <?php print "'".dol_escape_js($langs->trans('Is'))."'"; ?>,
			'!=': <?php print "'".dol_escape_js($langs->trans('IsNot'))."'"; ?>,
			separator1: '--------',
			'<': <?php print "'".dol_escape_js($langs->trans('IsLowerThan'))."'"; ?>,
			'>': <?php print "'".dol_escape_js($langs->trans('IsHigherThan'))."'"; ?>,
			'<=': <?php print "'".dol_escape_js($langs->trans('IsLowerThanOrEqual'))."'"; ?>,
			'>=': <?php print "'".dol_escape_js($langs->trans('IsHigherThanOrEqual'))."'"; ?>,
			separator2: '--------',
			IsInList: <?php print "'".dol_escape_js($langs->trans('IsInList'))."'"; ?>,
			IsNotInList: <?php print "'".dol_escape_js($langs->trans('IsNotInList'))."'"; ?>,
		},
		date: {
			Is: <?php print "'".dol_escape_js($langs->trans('Is'))."'"; ?>,
			IsNot: <?php print "'".dol_escape_js($langs->trans('IsNot'))."'"; ?>,
			separator1: '--------',
			IsBefore: <?php print "'".dol_escape_js($langs->trans('IsBefore'))."'"; ?>,
			IsAfter: <?php print "'".dol_escape_js($langs->trans('IsAfter'))."'"; ?>,
			IsOnOrBefore: <?php print "'".dol_escape_js($langs->trans('IsOnOrBefore'))."'"; ?>,
			IsOnOrAfter: <?php print "'".dol_escape_js($langs->trans('IsOnOrAfter'))."'"; ?>
		},
		html: {
			Contains: '<?php print $langs->trans('Contains'); ?>'
		}
	};

	// Determine the general category for the given type using regex
	let generalType = "";

	if (/^select$/i.test(type) || /^link$/i.test(type)) {
		generalType = "selectlink";
	} else if (/^(varchar|char|text|blob|nchar|mediumtext|longtext)\(\d+\)$/i.test(type) || /^(varchar|mail|phone|ip)$/i.test(type)) {
		generalType = "text";
	} else if (/^(int|integer|float|double|decimal|numeric)(\(\d+,\d+\))?$/i.test(type)) {
		generalType = "number";
	} else if (/^(date|datetime|timestamp)$/i.test(type)) {
		generalType = "date";
	} else if (/^(tinyint|smallint)\(\d+\)$/i.test(type)) {
		generalType = "number";
	} else if (/^html$/i.test(type)) {
		generalType = "html";
	} else {
		// Handle unknown or unsupported types
		console.log("The type of field "+type+" is not supported");
		return [];
	}

	// If maybenull is true, then append the "IsDefined" and "IsNotDefined" operators
	if (maybenull === 1) {
		operatorList[generalType]["separatordefined"] = '--------';
		operatorList[generalType]["IsDefined"] = <?php print "'".dol_escape_js($langs->trans('IsDefined'))."'"; ?>;
		operatorList[generalType]["IsNotDefined"] = <?php print "'".dol_escape_js($langs->trans('IsNotDefined'))."'"; ?>;
	}

	// Return the operators for the general type, or an empty array if not found
	return operatorList[generalType] || [];
}

/**
 * Generate a filter string based on the given column, operator, context and field type
 */
function generateFilterString(column, operator, context, fieldType) {
	let filter = "";

	console.log("generateFilterString column="+column+" operator="+operator+" context="+context+" fieldType="+fieldType);

	switch (operator) {
		case "Contains":
			filter = column + " like \'%" + context + "%\'";
			break;
		case "DoesNotContain":
			filter = column + " notlike \'%" + context + "%\'";
			break;
		case "Is":
			filter = column + " = \'" + context + "\'";
			break;
		case "IsNot":
			filter = column + " != \'" + context + "\'";
			break;
		case "StartsWith":
			filter = column + " like \'" + context + "%\'";
			break;
		case "EndsWith":
			filter = column + " like \'%" + context + "\'";
			break;
		case "IsInList":
		case "IsNotInList": {
			// The value is a list of values separated with spaces or commas. We forge directly the universal filter syntax.
			// Values are quoted, except for numeric fields (quotes and parenthesis are not allowed into values).
			const isnumericfield = /^(int|integer|float|double|decimal|numeric|tinyint|smallint)/i.test(fieldType);
			const listofvalues = String(context).replace(/['()]/g, "").split(/[\s,]+/).filter(function(v) { return v !== ""; }).map(function(v) {
				return ((isnumericfield && /^-?[0-9]+(\.[0-9]+)?$/.test(v)) ? v : "\'" + v + "\'");
			});
			if (listofvalues.length > 0) {
				filter = "(" + column + (operator === "IsNotInList" ? ":notin:" : ":in:") + listofvalues.join(",") + ")";
			}
			break;
		}
		case "IsDefined":
			filter = column + ":isnot:null";
			break;
		case "IsNotDefined":
			filter = column + ":is:null";
			break;
		case "=":
			filter = column + " = \'" + context + "\'";
			break;
		case "!=":
			filter = column + " != \'" + context + "\'";
			break;
		case "<":
			filter = column + " < \'" + context + "\'";
			break;
		case ">":
			filter = column + " > \'" + context + "\'";
			break;
		case "<=":
			filter = column + " <= \'" + context + "\'";
			break;
		case ">=":
			filter = column + " >= \'" + context + "\'";
			break;
		case "IsBefore":
			filter = column + " < \'" + context + "\'";
			break;
		case "IsAfter":
			filter = column + " > \'" + context + "\'";
			break;
		case "IsOnOrBefore":
			filter = column + " <= \'" + context + "\'";
			break;
		case "IsOnOrAfter":
			filter = column + " >= \'" + context + "\'";
			break;
		default:
			filter = "";
	}

	return filter;
}

// Code in the public domain from https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Math/round
(function() {
	/**
	 * Decimal adjustment of a number.
	 *
	 * @param {String}  type  The type of adjustment.
	 * @param {Number}  value The number.
	 * @param {Integer} exp   The exponent (the 10 logarithm of the adjustment base).
	 * @returns {Number} The adjusted value.
	 */
	function decimalAdjust(type, value, exp) {
		// If the exp is undefined or zero...
		if (typeof exp === 'undefined' || +exp === 0) {
			return Math[type](value);
		}
		value = +value;
		exp = +exp;
		// If the value is not a number or the exp is not an integer...
		if (isNaN(value) || !(typeof exp === 'number' && exp % 1 === 0)) {
			return NaN;
		}
		// Shift
		value = value.toString().split('e');
		value = Math[type](+(value[0] + 'e' + (value[1] ? (+value[1] - exp) : -exp)));
		// Shift back
		value = value.toString().split('e');
		return +(value[0] + 'e' + (value[1] ? (+value[1] + exp) : exp));
	}

	// Decimal round
	if (!Math.round10) {
		Math.round10 = function(value, exp) {
			return decimalAdjust('round', value, exp);
		};
	}
	// Decimal floor
	if (!Math.floor10) {
		Math.floor10 = function(value, exp) {
			return decimalAdjust('floor', value, exp);
		};
	}
	// Decimal ceil
	if (!Math.ceil10) {
		Math.ceil10 = function(value, exp) {
			return decimalAdjust('ceil', value, exp);
		};
	}
})();


// Another solution, easier, to build a javascript rounding function
function dolroundjs(number, decimals) { return +(Math.round(number + "e+" + decimals) + "e-" + decimals); }


/**
 * Function similar to PHP price()
 *
 * Example use:
 *   pricejs(13312.448, 'MT', 'EUR', 'fr_FR')
 *   // (depending on conf for 'MT'): '13 312.45 €'
 *
 *   pricejs(343000.121, 'MT')
 *   // assuming conf for 'MT' is 2 and $langs->defaultlang is 'en_US': '343,000.12'
 *
 * @param  {number|string} amount    The amount to show
 * @param  {string} mode             'MT' or 'MU'
 * @param  {string} currency_code    ISO code of currency (empty by default)
 * @param  {string} force_locale     ISO code locale to use (if empty, will use Dolibarr's current locale code)
 * @return {string}                  The amount with digits
 *
 */
function pricejs(amount, mode = 'MT', currency_code = '', force_locale = '') {
	var main_max_dec_shown = <?php echo (int) str_replace('.', '', getDolGlobalString('MAIN_MAX_DECIMALS_SHOWN')); ?>;
	var main_rounding_unit = <?php echo (int) getDolGlobalInt('MAIN_MAX_DECIMALS_UNIT'); ?>;
	var main_rounding_tot = <?php echo (int) getDolGlobalInt('MAIN_MAX_DECIMALS_TOT'); ?>;
	var main_decimal_separator = <?php echo json_encode($dec) ?>;
	var main_thousand_separator = <?php echo json_encode($thousand) ?>;
	var locale_code = force_locale || <?php echo json_encode($langs->defaultlang) ?>;
	var amountAsLocalizedString;
	var useIntl = Boolean(Intl && Intl.NumberFormat);
	var nDigits;
	if (currency_code === 'auto') currency_code = <?php echo json_encode(getDolCurrency()) ?>;

	if (mode === 'MU') nDigits = main_rounding_unit;
	else if (mode === 'MT') nDigits = main_rounding_tot;
	else return 'Bad value for parameter mode';

	if (useIntl) {
		// simple version: let the browser decide how to format the number using the provided language / currency
		// parameters
		var formattingOptions = {
			minimumFractionDigits: nDigits,
			maximumFractionDigits: nDigits
		};
		if (currency_code) {
			formattingOptions['style'] = 'currency';
			formattingOptions['currency'] = currency_code;
		}
		return Intl.NumberFormat(locale_code.replace('_', '-'), formattingOptions).format(amount);
	}

	// No Intl -> attempt to format the number in a way similar to Dolibarr PHP's `price()` function
	amountAsLocalizedString = amount.toFixed(nDigits).replace(
		/((?!^)(?:\d{3})*)(?:\.(\d+))?$/,
		(fullMatch, digitsByThree, decimals) =>
			digitsByThree.replace(
				/\d{3}/g,
				(groupOfThree) => main_thousand_separator + groupOfThree
			) + (decimals !== undefined ? main_decimal_separator + decimals : '')
	).replace(/ /, ' ');
	if (!currency_code) return amountAsLocalizedString;

	// print with currency
	var currency_symbol = currency_code;

	// codes of languages / currencies where the symbol must be placed before the amount
	var currencyBeforeAmountCodes = {
		currency: ['AUD', 'CAD', 'CNY', 'COP', 'CLP', 'GBP', 'HKD', 'MXN', 'PEN', 'USD'],
		language: ['nl_NL']
	};

	if (currencyCache[currency_code]
		&& currencyCache[currency_code]['unicode']
		&& currencyCache[currency_code]['unicode'].length) {
		currency_symbol = currencyCache[currency_code]['unicode'].reduce(function (res, cur) {return res + cur}, '');
	}

	if (currencyBeforeAmountCodes.currency.indexOf(currency_code) >= 0
		|| currencyBeforeAmountCodes.language.indexOf(locale_code)) {
		// if we use a language or a currency where the symbol is placed before the amount
		return currency_symbol + amountAsLocalizedString;
	}

	// by default: currency symbol after the amount
	return amountAsLocalizedString + ' ' + currency_symbol;
}

/**
 * Function similar to PHP price2num()
 *
 * @param  {number|string} amount    The amount to convert/clean
 * @return {number}                  The amount in universal numeric format (Example: '99.99999')
 * @todo Implement rounding parameter
 */
function price2numjs(amount) {
	if (amount == '') return '';
	if (amount == null) return '';	/* null or undefined */

	var dec = <?php echo json_encode($dec) ?>;
	var thousand = <?php echo json_encode($thousand) ?>;

	var main_max_dec_shown = <?php echo (int) str_replace('.', '', getDolGlobalString('MAIN_MAX_DECIMALS_SHOWN')); ?>;
	var main_rounding_unit = <?php echo (int) getDolGlobalInt('MAIN_MAX_DECIMALS_UNIT'); ?>;
	var main_rounding_tot = <?php echo (int) getDolGlobalInt('MAIN_MAX_DECIMALS_TOT'); ?>;

	var amount = amount.toString();

	// rounding for unit price
	var rounding = main_rounding_unit;
	var pos = amount.indexOf(dec);
	var decpart = '';
	if (pos >= 0) {
		decpart = amount.substring(pos + 1).replace('/0+$/i', '');    // Remove 0 for decimal part
	}
	var nbdec = decpart.length;
	if (nbdec > rounding) {
		rounding = nbdec;
	}
	// If rounding higher than max shown
	if (rounding > main_max_dec_shown) rounding = main_max_dec_shown;
	if (thousand != ',' && thousand != '.') amount = amount.replace(',', '.');
	amount = amount.replace(' ', '');             // To avoid spaces
	amount = amount.replace(thousand, '');        // Replace of thousand before replace of dec to avoid pb if thousand is .
	amount = amount.replace(dec, '.');

	//console.log("amount before="+amount+" rounding="+rounding)
	var res = Math.round10(amount, - rounding);
	// Other solution is
	// var res = dolroundjs(amount, rounding)

	console.log("price2numjs text="+amount+" return="+res);

	return res;
}


<?php
if (!getDolGlobalString('MAIN_DISABLE_JQUERY_JNOTIFY') && !defined('DISABLE_JQUERY_JNOTIFY')) {
	?>
// Defined properties for JNotify
$(document).ready(function() {
	if (typeof $.jnotify == 'function') {
		$.jnotify.setup({
			delay: 3000									// the default time to show each notification (in milliseconds)
			, sticky: false								// determines if the message should be considered "sticky" (user must manually close notification)
			, closeLabel: "&times;"						// the HTML to use for the "Close" link
			, showClose: true							// determines if the "Close" link should be shown if notification is also sticky
			, fadeSpeed: 1000							// the speed to fade messages out (in milliseconds)
			, slideSpeed: 250                           // the speed used to slide messages out (in milliseconds)
			, classContainer: "jnotify-container"
			, classNotification: "jnotify-notification"
			, classBackground: "jnotify-background"
			, classClose: "jnotify-close"
			, classMessage: "jnotify-message"
			, init: null                                // callback that occurs when the main jnotify container is created
			, create: null                              // callback that occurs when when the note is created (occurs just before appearing in DOM)
			, beforeRemove: null                        // callback that occurs when before the notification starts to fade away
		});

		// Close all notifications (messages, warnings and errors) when the ESC key is pressed
		$(document).on('keydown', function(e) {
			if (e.key === 'Escape' || e.keyCode === 27) {
				$('.jnotify-container .jnotify-notification').remove();
			}
		});
	}
});
	<?php
} ?>

// Allow focus into select2 components (their dropdown is appended to body) when they are used into a modal jQuery UI dialog.
// Without this, the modal dialog steals the focus of the select2 search field so typing does not filter the list.
if (typeof $.ui != 'undefined' && typeof $.ui.dialog == 'function') {
	$.widget("ui.dialog", $.ui.dialog, {
		_allowInteraction: function(event) {
			return !!$(event.target).closest(".select2-container").length || this._super(event);
		}
	});
}


jQuery(document).ready(function() {
	// Code to remove the separator spaces of a professional id pasted into a field that never holds one
	// (SIREN "849 943 618", SIRET "849 943 618 00012"). Cleaning the pasted text before it is inserted
	// makes the maxlength of the field apply to the id itself instead of to its presentation: without
	// this the browser silently truncates the paste and the user records an id short of a few digits.
	// Same for the dots of a field marked with data-profidnodot (SIREN "849.943.618").
	jQuery(document).on("paste", "input[data-profidnospace], input[data-profidnodot]", function(event) {
		var clipboardData = (event.originalEvent || event).clipboardData;
		if (!clipboardData) {
			return;
		}
		var pastedText = clipboardData.getData("text");
		var cleanedText = pastedText;
		if (this.hasAttribute("data-profidnospace")) {
			cleanedText = cleanedText.replace(/\s+/g, "");
		}
		if (this.hasAttribute("data-profidnodot")) {
			cleanedText = cleanedText.replace(/\.+/g, "");
		}
		if (cleanedText == pastedText) {
			return;		// Nothing to remove, leave the paste to the browser
		}
		event.preventDefault();
		// insertText keeps the undo history and, unlike setRangeText, is subject to the maxlength
		document.execCommand("insertText", false, cleanedText);
	});


	// Force to hide menus when page is inside an iFrame so we can show any page into a dialog popup
	if (window.location && window.location.pathname.indexOf("core/frames.php") == -1 && window.location.pathname.indexOf("externalsite/frametop.php") == -1 && window.location !== window.parent.location ) {
		console.log("Page is detected to be into an iframe, we hide by CSS the menus");
		// The page is in an iframe
		jQuery(".side-nav-vert, .side-nav, .websitebar").hide();
		jQuery(".id-container").css('width', '100%');
		// Without the left menu, #id-right must not stay a table-cell, otherwise its width is reduced to the width of its content
		jQuery("#id-right").css({"display": "block", "width": "100%"});

	}


	// Code to set tooltip on search field
	jQuery('table.liste tr.liste_titre_filter td.liste_titre input[name^="search"][type=text]:not(".maxwidthdate")').attr('title', <?php echo "'".dol_escape_js($langs->transnoentities("SearchSyntaxTooltipForStringOrNum"))."'"; ?>);


	// Code to toggle dropdown components
	jQuery(document).on("click", ".butAction.dropdown-toggle", function(event) {
		console.log("Click on .butAction.dropdown-toggle");
		let parentHolder = jQuery(event.target).parent();
		let dropDownContent = parentHolder.children(".dropdown-content");
		let offset = parentHolder.offset();
		let widthDocument = $(document).width();
		let heightDocument = $(document).height();
		let right = widthDocument - offset.left - parentHolder.width();
		let widthPopup = parentHolder.children(".dropdown-content").width();
		if (widthPopup + right >= widthDocument) {
			//right = 10;
		}

		parentHolder.toggleClass("open");	/* If open, it closes, if closed, it opens */

		// Check tooltip is in viewport
		let dropDownContentTop = dropDownContent.offset().top;
		let dropDownContentLeft = dropDownContent.offset().left;
		let dropDownContentHeight = dropDownContent.outerHeight();
		let dropDownContentBottom = dropDownContentTop + dropDownContentHeight;
		let viewportBottom = $(window).scrollTop() + $(window).height();

		// Change dropdown Up/Down orientation if dropdown is close to bottom viewport
		if (parentHolder.hasClass('open')
			&& dropDownContentBottom > viewportBottom // Check bottom of dropdown is behind viewport
			&& dropDownContentTop - dropDownContentHeight > 0 // check if set dropdown to --up will not go over the top of document
		) {
			parentHolder.addClass("--up");
		} else {
			parentHolder.removeClass("--up");
		}

		// Change dropdown left/right offset if dropdown is close to left viewport
		if (parentHolder.hasClass('open') && dropDownContentLeft < 0) {
			parentHolder.addClass("--left");
		} else {
			parentHolder.removeClass("--left");
		}
	});


	// Close drop down
	jQuery(document).on("click", function(event) {
		// search if click was outside drop down
		if (!$(event.target).closest('.butAction.dropdown-toggle').length) {
			/* console.log("click close butAction - we click outside"); // disabled because too verbose */
			let parentholder = jQuery(".butAction.dropdown-toggle").closest(".dropdown.open");
			if (parentholder){
				// Hide the dropdown.
				parentholder.removeClass("open --up --left");
			}
		}
	});


});


// Code to manage the js for combo list with dependencies (called by extrafields_view.tpl.php)
function showOptions(child_list, parent_list) {
	var parentInput = $("select[name="+parent_list+"]");
	if (parentInput.length === 0) { // when parent extra-field is in view mode and the child is edited directly on card (on line edit)
		parentInput = $("input[name="+parent_list+"]");
	}
	if (parentInput.length > 0) {
		var val = parentInput.val();
		var parentVal = parent_list + ":" + val;
		if (val > 0) {
			$("select[name=\""+child_list+"\"] option[parent]").prop("disabled", true).hide(); // hide not work with select2 element so disabled it
			$("select[name=\""+child_list+"\"] option[parent=\""+parentVal+"\"]").prop('disabled', false).show(); // show not work with select2 element so enabled it
		} else {
			$("select[name=\""+child_list+"\"] option").prop("disabled", false).show(); // show not work with select2 element so enabled it
		}
	}
}
function setListDependencies() {
		console.log("setListDependencies");
		jQuery("select option[parent]").parent().each(function() {
			/* Skip selects inside line item extrafield containers — those are
			 * handled by setListDependencies_extra() generated by getJSListDependancies().
			 * Both handlers binding on the same select would race showOptions()
			 * (prop disabled) against showOptions_extra() (clone/remove/append)
			 * and leave the child options permanently disabled. See #36880. */
			if ($(this).closest('[id^="extrafield_lines_area"]').length > 0) {
				return;
			}
			var child_list = $(this).attr("name");
			var parent = $(this).find("option[parent]:first").attr("parent");
			var infos = parent.split(":");
			var parent_list = infos[0];
			showOptions(child_list, parent_list);

			/* Activate the handler to call showOptions on each future change */
			$("select[name=\""+parent_list+"\"]").change(function() {
				showOptions(child_list, parent_list);
			});
		});
}


<?php
if (!getDolGlobalString('MAIN_DISABLE_SELECT2_FOCUS_PROTECTION') && !defined('DISABLE_SELECT2_FOCUS_PROTECTION')) {
	?>
/**
 * Hacky fix for a bug in select2 with jQuery 3.6.4's new nested-focus "protection"
 * This fix the need to click a second time when clicking into a combo with ajax (see Test4d and Test5a in test_forms.php
 * see: https://github.com/select2/select2/issues/5993
 * see: https://github.com/jquery/jquery/issues/4382
 *
 * TODO: Recheck with the select2 GH issue and remove once this is fixed on their side
 */

if (typeof jQuery.fn.on === 'function') {

$(document).on('select2:open', (e) => {
	console.log("Execute the focus (click on combo or use space when on component)");
	const target = $(e.target);
	if (target && target.length) {
		let id = target[0].id || target[0].name;
		if (id.substr(-2) == '[]') {
			id = id.substr(0,id.length-2);
		}
		/* Quote the value: an unquoted id with a dot (like 'u.fk_socpeople') is not a valid CSS selector */
		const searchinput = document.querySelector('input[aria-controls*="'+id.replace(/["\\]/g, '\\$&')+'"]');
		if (searchinput) {
			searchinput.focus();
		}
	}
});

}
	<?php
}
?>

/**
 * For rtl languages, and for the combo of number of records per page with ltr languages (on the right of the page), align the right edge
 * of the dropdown of a select2 combo with the right edge of the combo. select2 always positions the dropdown from the left edge of the combo,
 * so a dropdown larger than the combo overflows on the right. With rtl, the combo of number of records is on the left so we keep this.
 */
if (typeof jQuery.fn.on === 'function') {
	var select2RtlScrollX = 0;
	$(document).on('select2:opening', function () {
		select2RtlScrollX = window.scrollX;
	});
	$(document).on('select2:open', function (e) {
		var select2 = $(e.target).data('select2');
		if (!select2 || !select2.$dropdown || !select2.$container) {
			return;
		}
		if ((window.getComputedStyle(document.body).direction === 'rtl') === select2.$container.hasClass('limit')) {
			return;
		}
		/* Here, select2 has already positioned the dropdown and focused its search field (that may have scrolled the page horizontally) */
		var $dropdown = select2.$dropdown.find('.select2-dropdown');
		if (!$dropdown.length) {
			return;
		}
		var delta = $dropdown[0].getBoundingClientRect().right - select2.$container[0].getBoundingClientRect().right;
		$dropdown.css('margin-left', (parseFloat($dropdown.css('margin-left')) || 0) - delta);
		window.scrollTo(select2RtlScrollX, window.scrollY);
	});
}


/**
 * Code to manage drag and drop inside kanban group by view - handles sortable columns and item movement between status columns
 */

$(document).ready(function() {
	if ($('.kanban .column').length > 0) {
		$('.kanban .column').sortable({
			items: '.kanban-draggable',
			connectWith: '.kanban .column',
			cursor: 'move',
			opacity: 0.8,
			tolerance: 'pointer',
			start: function(_, ui) {
				ui.item.data('original-column', ui.item.parent());
				ui.placeholder.height(ui.item.outerHeight());
			},
			receive: function(_, ui) {
				var originalColumn = ui.item.data('original-column');
				var newColumn = $(this);

				if (!originalColumn.is(newColumn)) {
					onKanbanColumnChange(ui.item, newColumn);
				}
			}
		});
	}
});

/**
 * Function called when an item is moved to a different column
 *
 * @param {jQuery} item - The dragged item
 * @param {jQuery} newColumn - The new column
 */
function onKanbanColumnChange(item, newColumn) {
	console.log("Call onKanbanColumnChange");
	var originalColumn = item.data('original-column');
	var field = newColumn.data('groupbyfield');
	var data = {
		field: field,
		element: item.data('element'),
		id: item.data('itemid'),
		/* Token of the current page: this file is cached by the browser, so it must not contain a token */
		token: jQuery("meta[name=anti-csrf-currenttoken]").attr("content")
	};
	/* The column of the records without any value uses the id 'undefined', saved as 0 like the "Undefined" entry of the dictionary */
	var value = newColumn.data('groupbyid');
	data['ajaxfield_'+field] = (value === 'undefined' ? 0 : value);
	jQuery.ajax({
		method: 'POST',
		url: '<?php echo DOL_URL_ROOT; ?>/core/ajax/objectfield.php',
		data: data,
		context: document.body,
		dataType: 'json',
		success: function(response) {
			if (!response || !response.result) {
				onKanbanColumnChangeFailed(item, originalColumn, response ? response.msg : '');
				return;
			}
			/* Record is saved, the new column becomes the reference for the next move */
			item.data('original-column', newColumn);
			if (newColumn.hasClass('kanbancollapsed')) {
				item.hide();
			}
		},
		error: function(xhr) {
			onKanbanColumnChangeFailed(item, originalColumn, (xhr.responseJSON && xhr.responseJSON.msg) ? xhr.responseJSON.msg : xhr.status+' '+xhr.statusText);
		}
	});
}

/**
 * Function called when the new value of a dragged item could not be saved. Moves the item back
 * to the column it came from, so the view never shows a value that is not into the database.
 *
 * @param {jQuery} item				The dragged item
 * @param {jQuery} originalColumn	The column the item came from
 * @param {string} errormessage		Error to show
 * @return {void}
 */
function onKanbanColumnChangeFailed(item, originalColumn, errormessage) {
	console.error("onKanbanColumnChange failed: "+errormessage);
	if (originalColumn && originalColumn.length) {
		originalColumn.append(item);
	}
	var msg = '<?php echo dol_escape_js($langs->transnoentities('ErrorFailedToUpdateRecord')); ?>'+' '+errormessage;
	if (typeof jQuery.jnotify === 'function') {
		jQuery.jnotify(msg, 'error', true);
	} else {
		window.alert(msg);
	}
}


if (typeof jQuery.fn.on === 'function') {

/*
 * Intuitive table selection (with keyboard selection)
 */
$(function() {

	// MAIN_ROW_SINGLECLICK_TOSELECT: when enabled, a plain click anywhere on
	// a .row-with-select row (not on a link/button/field) also toggles its
	// checkbox, in addition to the Ctrl/Shift+click behaviour below.
	// Option is read from a meta tag of the page because this file is cached by the browser.
	let rowSingleClickToSelect = (jQuery('meta[name="MAIN_ROW_SINGLECLICK_TOSELECT"]').length > 0);

	/**
	 * @param {jQuery}  el
	 * @param {Integer}  status
	 */
	let setLastClickedRowStatus = function (el, status = 1){
		$('.row-with-select').attr('data-is-last-changed', 0);
		el.attr('data-is-last-changed', status === 0 ? 0 : 1);
	}

	/**
	 * Remove data-is-last-changed on double click
	 * Because if data-is-last-changed is present the user can't select text
	 */
	$(document).on("dblclick", ".row-with-select", function(e) {
		$('.row-with-select[data-is-last-changed]').removeAttr( 'data-is-last-changed' );
	});

	/**
	 * DISABLE on click a and button
	 * Because Ctrl + Click on link is also used for open ion a new tab
	 * we need to block select tool
	 */
	$(document).on("click", ".row-with-select a, .row-with-select button", function (e) {
		// we need to block select tool
		if (e.ctrlKey) {
			e.stopPropagation();
		}
	});

	$(document).on("mousedown click", ".row-with-select input.checkforselect", function (e) {
		// Prevents automatic change of “checked”
		e.preventDefault();
		e.stopPropagation(); // parent click trigger will be done below

		let parentRow = $(this).closest(".row-with-select");

		// this part of code prevent weird behavior when user (ctrl or maj) + click directly on checkbox
		// We simulate a click on the parent line
		console.log("Emulate click on parent line");
		parentRow.trigger({
			type: "click",
			ctrlKey: !e.shiftKey, // simulate ctrlKey click will automatically prop activate the checkbox with parent event but not if shift key is pressed.
			metaKey: !e.shiftKey, // simulate metaKey click will automatically prop activate the checkbox with parent event but not if shift key is pressed.
			shiftKey: e.shiftKey,
			originalEvent: e
		});

	});

	$(document).on("click", ".row-with-select", function (e) {
		console.log("A click on line was done");

		let checkBox = $(this).find('.checkforselect');
		let nextCheckStatus = !checkBox.is(':checked')

		if (e.ctrlKey || e.metaKey) {
			// Add line to selection
			if (checkBox) {
				checkBox.prop('checked', nextCheckStatus).trigger('change');
			}
			setLastClickedRowStatus($(this), 1);
		}

		if (e.shiftKey) {
			let lastLastChanged = $(this).closest('table').find('.row-with-select[data-is-last-changed="1"]');

			if (lastLastChanged.length>0) {
				// Add all lines to selection beetwin last selected line
				if ($(this).index() === lastLastChanged.index()) {
					return null;
				}

				if ($(this).index() < lastLastChanged.index()) {
					$(this).nextUntil(lastLastChanged, ".row-with-select" ).find('.checkforselect').prop('checked', nextCheckStatus).trigger('change');
				}else{
					lastLastChanged.nextUntil($(this), ".row-with-select" ).find('.checkforselect').prop('checked', nextCheckStatus).trigger('change');
				}


				lastLastChanged.find('.checkforselect').prop('checked', nextCheckStatus).trigger('change');
				checkBox.prop('checked', nextCheckStatus).trigger('change');

				setLastClickedRowStatus($(this), 1);
			}
		}

		if (!e.ctrlKey && !e.metaKey && !e.shiftKey && rowSingleClickToSelect) {
			if (!$(e.target).closest('a, button, input, select, textarea, label').length) {
				checkBox.prop('checked', nextCheckStatus).trigger('change');
				setLastClickedRowStatus($(this), 1);
			}
		}
	});
});


/*
 * Left menu with MAIN_MENU_EXPAND_LEFT_LEVEL_2_ON_HOVER: the sub entries of a block are expanded when mouse stays over its title,
 * other blocks opened by hover are collapsed. The block of the current page (class blockvmenucurrent) stays expanded, except if the user
 * collapses it with its arrow. A mousemove is required, so a title moving under a still mouse during animation does not expand.
 */
$(function() {
	let blocks = $('.blockvmenuexpandonhover');
	if (blocks.length === 0) {
		return;
	}
	let animationDuration = 250;
	let hoverDelay = 150;			/* To not expand blocks when mouse just crosses titles */
	let hoverTimer = null;

	/* Blocks opened by hover: expanded, but not the block of the current page (blockvmenucurrent) */
	let getPeekBlocks = function () {
		return blocks.filter('.blockvmenuexpanded:not(.blockvmenucurrent)');
	};

	/* Block opened by hover with the keyboard focus on one of its sub entries (a focus on its title does not count) */
	let getFocusedBlock = function () {
		return $(document.activeElement).closest('.menu_subentries').parent().filter(getPeekBlocks());
	};

	let collapseBlock = function (block) {
		block.removeClass('blockvmenuexpanded').children('.menu_subentries').stop(true).slideUp(animationDuration);
	};

	/* Collapse the blocks opened by hover, except the block of the current page and the block in spare */
	let collapseBlocks = function (spare) {
		collapseBlock(getPeekBlocks().not(spare));
	};

	let expandBlock = function (block) {
		collapseBlocks(block);
		if (block.hasClass('blockvmenuexpanded')) {
			return;
		}
		block.addClass('blockvmenuexpanded').children('.menu_subentries').stop(true).slideDown(animationDuration);
	};

	/* Expand the block if it has sub entries, else (block with class blockvmenucollapseonhover) collapse the expanded block */
	let activateBlock = function (block) {
		if (block.hasClass('blockvmenuexpandonhover')) {
			expandBlock(block);
		} else {
			collapseBlocks();
		}
	};

	let isBlockToChange = function (block) {
		let isexpandable = block.hasClass('blockvmenuexpandonhover');
		if (getFocusedBlock().not(block).length > 0 || (isexpandable && block.data('staycollapsed'))) {
			return false;
		}
		return getPeekBlocks().not(block).length > 0 || (isexpandable && !block.hasClass('blockvmenuexpanded'));
	};

	blocks.add('.blockvmenucollapseonhover').children('.menu_titre').on('mousemove', function () {
		let block = $(this).parent();
		if (hoverTimer === null && isBlockToChange(block)) {
			hoverTimer = setTimeout(function () {
				hoverTimer = null;
				if (isBlockToChange(block)) {	/* State may have changed during the delay (focus, arrow click) */
					activateBlock(block);
				}
			}, hoverDelay);
		}
	}).on('mouseleave', function () {
		clearTimeout(hoverTimer);
		hoverTimer = null;
		$(this).parent().removeData('staycollapsed');
	}).on('focusin', function () {
		activateBlock($(this).parent());
	});

	/* Click on the arrow expands a collapsed block or collapses an expanded one, instead of following the title link.
	 * When collapsed, the block stays collapsed while the mouse stays on its title. */
	$('.blockvmenuexpandonhover .menuexpandarrow').on('click', function (e) {
		let block = $(this).closest('.blockvmenuexpandonhover');
		e.preventDefault();
		if (block.hasClass('blockvmenuexpanded')) {
			block.data('staycollapsed', true);
			collapseBlock(block);
		} else {
			block.removeData('staycollapsed');
			expandBlock(block);
		}
	});

	/* When the mouse or the focus leaves the menu, collapse the blocks opened by hover (not the one with a focused sub entry) */
	let menucontainer = blocks.first().closest('.side-nav');
	menucontainer.on('mouseleave', function () {
		clearTimeout(hoverTimer);
		hoverTimer = null;
		collapseBlocks(getFocusedBlock());
	}).on('focusout', function () {
		setTimeout(function () {
			if (!menucontainer[0].contains(document.activeElement) && !menucontainer.is(':hover')) {
				collapseBlocks(getFocusedBlock());
			}
		}, 0);
	});
});

}

/*
 * Allow the drag and drop of jQuery UI sortable components on touch devices (smartphone, webview):
 * the touch events done on a drag handle (class boxhandle) are converted into the mouse events expected by jQuery UI.
 */
(function () {
	var dolTouchDragInProgress = false;

	function dolTouchToMouseEvent(event, mouseEventType) {
		var touch = event.changedTouches[0];
		var mouseEvent = new MouseEvent(mouseEventType, {
			bubbles: true,
			cancelable: true,
			view: window,
			detail: 1,
			screenX: touch.screenX,
			screenY: touch.screenY,
			clientX: touch.clientX,
			clientY: touch.clientY,
			button: 0,
			buttons: (mouseEventType === 'mouseup' ? 0 : 1)
		});
		touch.target.dispatchEvent(mouseEvent);
	}

	document.addEventListener('touchstart', function (event) {
		if (event.touches.length !== 1 || !event.target.closest || !event.target.closest('.boxhandle')) {
			return;
		}
		dolTouchDragInProgress = true;
		event.preventDefault();		/* Avoid the scroll of the page and the mouse events emulated by the browser */
		dolTouchToMouseEvent(event, 'mouseover');
		dolTouchToMouseEvent(event, 'mousemove');
		dolTouchToMouseEvent(event, 'mousedown');
	}, {passive: false});

	document.addEventListener('touchmove', function (event) {
		if (!dolTouchDragInProgress) {
			return;
		}
		event.preventDefault();
		dolTouchToMouseEvent(event, 'mousemove');
	}, {passive: false});

	function dolTouchEnd(event) {
		if (!dolTouchDragInProgress) {
			return;
		}
		dolTouchDragInProgress = false;
		dolTouchToMouseEvent(event, 'mouseup');
	}
	document.addEventListener('touchend', dolTouchEnd);
	document.addEventListener('touchcancel', dolTouchEnd);

	/* In the DoliDroid webview, a move down on a page at top starts the native "swipe to refresh" that reloads the page.
	   We disable it during a touch on a drag handle or into an inner area already scrolled. */
	var dolSwipeRefreshDisabled = false;

	function dolIsInScrolledArea(element) {
		while (element && element !== document.body && element !== document.documentElement) {
			if (element.scrollTop > 0) {
				return true;
			}
			element = element.parentElement;
		}
		return false;
	}

	document.addEventListener('touchstart', function (event) {
		if (typeof window.HTMLOUT === 'undefined' || typeof window.HTMLOUT.setSwipeRefreshAllowed === 'undefined') {
			return;
		}
		var target = event.target;
		if ((target.closest && target.closest('.boxhandle')) || dolIsInScrolledArea(target)) {
			dolSwipeRefreshDisabled = true;
			window.HTMLOUT.setSwipeRefreshAllowed(false);
		}
	}, {passive: true, capture: true});

	function dolTouchEndSwipe() {
		if (dolSwipeRefreshDisabled) {
			dolSwipeRefreshDisabled = false;
			window.HTMLOUT.setSwipeRefreshAllowed(true);
		}
	}
	document.addEventListener('touchend', dolTouchEndSwipe);
	document.addEventListener('touchcancel', dolTouchEndSwipe);
})();

// End of lib_head.js.php
