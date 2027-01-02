<?php
/* Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
 */
if (!defined('ISLOADEDBYSTEELSHEET')) {
	die('Must be call by steelsheet');
}

// Expected to be defined by including parent
/**
 * @var Conf $conf
 * @var string $left
 * @var string $right
 */
'
@phan-var-force string $right
@phan-var-force string $left
';

$heightbox = 94;
if (isModEnabled("bank") && isModEnabled("prelevement") && isModEnabled("paymentbybanktransfer")) {
	$heightbox = 110;
}

?>
/* IDE Hack <style type="text/css"> */

/*
 * Component: Info Box
 * -------------------
 */

.info-box-module.--external span.info-box-icon-version {
	background: rgba(0,0,0,0.2);
}

.info-box-module.--external.--need-update span.info-box-icon-version{
	background: #bc9525;
}

.info-box {
	display: block;
	position: relative;
	min-height: <?php echo $heightbox; ?>px;	/* must be same height than info-box-icon */
	background: var(--colorbacklineimpair2);
	width: 100%;
	<?php
	if (getDolGlobalInt('THEME_DARKMODEENABLED') != 2 && empty($conf->dol_optimize_smallscreen)) { ?>
	box-shadow: 0 1px 5px rgba(0, 0, 0, 0.15);
	<?php } ?>
	border-radius: 5px;
	/* border: 1px solid #e9e9e9; */
	/* border: 1px solid var(--colorbacktitle1); */
	margin-bottom: 15px;
}
.info-box.info-box-sm {
	min-height: 80px;
	margin-bottom: 10px;
	/* background: #fff; */
}
.opened-dash-board-wrap .info-box, .opened-dash-board-wrap .info-box .info-box-icon  {
	border-radius: 5px 5px 5px 15px;
}
.opened-dash-board-wrap .info-box .info-box-icon {
	border-top-right-radius: 0;
	border-bottom-right-radius: 0;
}
/*.opened-dash-board-wrap .box-flex-item {
	border-radius: 10px;
}*/

.info-box-more {
	float: right;
	top: 5px;
	position: absolute;
	right: 8px;
}

.info-box small {
	font-size: 14px;
}
.info-box:not(.info-box-kanban) .progress {
	background: rgba(0, 0, 0, 0.2);
	margin: 5px -10px 5px -10px;
	height: 2px;
}
.info-box .progress,
.info-box .progress .progress-bar {
	border-radius: 0;
}

.info-box:not(.info-box-kanban) .progress .progress-bar {
	float: left;
	width: 0;
	height: 100%;
	font-size: 12px;
	line-height: 20px;
	color: #fff;
	text-align: center;
	background-color: #337ab7;
	box-shadow: inset 0 -1px 0 rgba(0,0,0,.15);
	-webkit-transition: width .6s ease;
	-o-transition: width .6s ease;
	transition: width .6s ease;
}
.info-box-icon {
	border-top-left-radius: 2px;
	border-top-right-radius: 0;
	border-bottom-right-radius: 0;
	border-bottom-left-radius: 2px;
	display: block;
	overflow: hidden;
	float: left;
	line-height: <?php echo $heightbox; ?>px;	/* must be same height as min-height of .info-box */
	height: <?php echo $heightbox; ?>px; 	    /* must be same height as min-height of .info-box */
	width: 88px;
	text-align: center;
	font-size: 2.8em;
	background: var(--colorbacktitle1) !important;
}
<?php if (!colorIsLight(getDolGlobalString('THEME_ELDY_BACKTITLE1'))) { ?>
.info-box-icon i.fa, .info-box-icon i.fa:before {
	color: #fff !important;
}
<?php } ?>

.info-box-module .info-box-icon {
	padding-top: 5px;
	padding-bottom: 5px;
}
.info-box-sm .info-box-icon, .info-box-sm .info-box-img {
	height: 98px !important;		/* must match height of info-box-sm .info-box-content */
	width: 78px;
	font-size: 25px;
	line-height: 92px;
}
.info-box-order {
	border-top-left-radius: 2px;
	border-top-right-radius: 0;
	border-bottom-right-radius: 0;
	border-bottom-left-radius: 2px;
	display: block;
	overflow: hidden;
	float: left;
	height: 115px;
	width: 88px;
	text-align: center;
	font-size: 2.3em;
	line-height: 115px;
	margin-right: 10px;
	background: var(--colorbacktitle1) !important;
}
.opened-dash-board-wrap .info-box .info-box-icon {
	font-size: 2em;
	height: 100%;	/* Thumb height may be fractional (stretched by the grid): a fixed height may let a 1px gap under the icon */
}
.opened-dash-board-wrap .info-box-sm .info-box-icon {
	border-radius: 0 0 0 20px;
	line-height: 80px;
}
.info-box-module .info-box-icon {
	height: 98px;
}
.info-box-icon > img {
	max-width: 85%;
}
.info-box-module .info-box-icon > img {
	max-width: 60%;
}

a.info-box-text.info-box-text-a {
	/* display: table-cell; */
	display: contents;
}
a.info-box-text-a i.fa.fa-exclamation-triangle, span.badge i.fa.fa-exclamation-triangle {
	font-size: 0.9em;
}

.info-box-line {
	line-height: 1.25em;
}
.info-box-line-text {
	overflow: hidden;
	width: calc(100% - 92px);
	max-width: calc(100% - 82px);
	text-overflow: ellipsis;
}

.info-box-icon-text {
	box-sizing: border-box;
	display: block;
	position: absolute;
	width: 90px;
	bottom: 0px;
	color: #ffffff;
	background-color: rgba(0,0,0,0.1);
	cursor: default;

	font-size: 10px;
	line-height: 15px;
	padding: 0px 3px;
	text-align: center;
	opacity: 0;
	-webkit-transition: opacity 0.5s, visibility 0s 0.5s;
	transition: opacity 0.5s, visibility 0s 0.5s;
}

.info-box-icon-version {
	box-sizing: border-box;
	display: block;
	position: absolute;
	width: 90px;
	bottom: 0px;
	color: #ffffff;
	background-color: rgba(0,0,0,0.1);
	cursor: default;

	font-size: 10px;
	line-height: 1.5em;
	padding: 4px 3px;
	text-align: center;
	opacity: 1;
	-webkit-transition: opacity 0.5s, visibility 0s 0.5s;
	transition: opacity 0.5s, visibility 0s 0.5s;
}

.box-flex-item.info-box-module.--disabled {
	/* opacity: 0.6; */
}

.info-box-actions {
	position: absolute;
	right: 0;
	bottom: 0;
}

/* customize section img box on list of products */
.info-box-img {
	height: 105px !important;
	width: 88px;
	border-top-left-radius: 2px;
	border-top-right-radius: 0;
	border-bottom-right-radius: 0;
	border-bottom-left-radius: 2px;
	display: block;
	overflow: hidden;
	float: left;
	text-align: center;
	font-size: 2.8em;
	line-height: 90px;
	margin-right: 5px;
	background: var(--colorbacktitle1) !important;
}
.info-box-img > img {
	width: 90%;
	position: relative;
	top: 50%;
	left: 50%;
	transform: translate(-50%, -50%);
}

<?php if (!getDolGlobalString('MAIN_DISABLE_GLOBAL_BOXSTATS') && getDolGlobalString('MAIN_INCLUDE_GLOBAL_STATS_IN_OPENED_DASHBOARD')) { ?>
.info-box-icon-text{
	opacity: 1;
}
<?php } ?>

.info-box-sm .info-box-icon-text, .info-box-sm .info-box-icon-version {
	overflow: hidden;
	width: 80px;
}
.info-box:hover .info-box-icon-text {
	opacity: 1;
}

.info-box-content {
	padding-top: 5px;
	padding-bottom: 5px;
	padding-<?php echo $left; ?>: 14px;
	padding-<?php echo $right; ?>: 5px;
	margin-left: 84px;
}
.info-box-sm .info-box-content {
	margin-left: 80px;
	height: 88px;   /* 96 - margins of .info-box-sm .info-box-content */
	border-top-right-radius: 6px;
}
.info-box-sm .info-box-module-enabled {
	/* background: linear-gradient(0.35turn, #fff, #fff, #f6faf8, #e4efe8) */
	/* background: var(--infoboxmoduleenabledbgcolor); */
}
.info-box-content-warning span.font-status4 {
	color: #bc9526 !important;
}

.info-box-number {
	display: block;
	font-weight: bold;
	font-size: 18px;
}
.progress-description,
.info-box-text,
.info-box-title {
	display: block;
	font-size: 12px;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.info-box-title {
	text-transform: uppercase;
	/* font-weight: bold; */
	margin-bottom: 6px;	/* not too much space so we can add another lines */
	opacity: 0.5;
	/* color: var(--colortexttitlenotab); */
}
.info-box-text {
	font-size: 0.92em;
}
.info-box-desc {
	font-size: 0.91em;
	line-height: 1.3em;
}

/* Force values for small screen 480 */
@media only screen and (max-width: 480px)
{
	.info-box-text {
		font-size: 0.85em;
	}
	.info-box-line {
		line-height: 1.25em;
	}
}
.info-box-text:first-letter{text-transform: uppercase}
a.info-box-text{ text-decoration: none;}


.info-box-more {
	display: block;
}
.progress-description {
	margin: 0;
}


/* customize section for home box link */
.infobox-haslink .info-box-icon i {
	transition: opacity 0.2s ease-in-out;
}
.infobox-haslink .info-box-icon:hover i {
	opacity: 0.2;
}
.infobox-haslink .info-box-icon .info-box-createlink {
	height:100%;
	width:100%;
	display:block;
	position:absolute;
	top:0;
	left:0;
	font-size:0.6em;
	display: flex;
	opacity: 0;
	transition: opacity 0.2s ease-in-out;
	color:inherit;
	text-decoration: none;
}
.infobox-haslink .info-box-icon:hover .info-box-createlink {
	opacity: 1;
}
.infobox-haslink .info-box-icon .info-box-createlink span.fas {
	margin:auto;
}
.infobox-haslink i.fa.fa-exclamation-triangle.hideonsmartphone {
	display: none;
}


/* ICONS INFO BOX */
<?php
include_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

$prefix = '';
if (getDolGlobalString('THEME_INFOBOX_COLOR_ON_BACKGROUND')) {
	$prefix = 'background-';
}

if (!isset($conf->global->THEME_SATURATE_RATIO)) {
	$conf->global->THEME_SATURATE_RATIO = 0.8;
}
if (GETPOSTISSET('THEME_SATURATE_RATIO')) {
	$conf->global->THEME_SATURATE_RATIO = GETPOSTFLOAT('THEME_SATURATE_RATIO');
}

?>
.info-box-icon {
	<?php if ($prefix) { ?>
	color: #fff !important;
	<?php } ?>
	opacity: 0.95;
	<?php if (getDolGlobalString('THEME_SATURATE_RATIO')) { ?>
		filter: saturate(<?php echo getDolGlobalString('THEME_SATURATE_RATIO'); ?>);
	<?php } ?>
}

.spannature {
	line-height: 30px;
	white-space: nowrap;
/*
	padding-top: 6px !important;
	padding-bottom: 6px !important;
	vertical-align: middle;
	white-space: nowrap;
	display: inline-block;
*/
}

.nonature-back {
	 background-color: var(--colorwhitelight);
}
.prospect-back {
	background-color: #a3c0ad !important;
	color: #FFF !important;
}
.customer-back {
	background-color: #55955d !important;
	color: #FFF !important;
}
.vendor-back {
	background-color: #499caf !important;
	color: #FFF !important;
}
.user-back {
	background-color: #79633f !important;
	color: #FFF !important;
}
.member-individual-back {
	background-color: #258fa5;
	color: #fff;
	white-space: nowrap;
}
.member-company-back {
	background-color: #557b95;
	color: #fff;
	white-space: nowrap;
}
.member-individual-company-back {
	background-color: #40859d;
	color: #fff;
	white-space: nowrap;
}
.nonature-back, .prospect-back, .customer-back, .vendor-back, .user-back, .member-company-back, .member-individual-company-back, .member-individual-back {
	padding: 2px;
	margin: 2px;
	border-radius: 5px;
}
/* Badge around a phone number, border and text have same color than the phone picto (.fa-phone) */
.phone-border {
	border: 1px solid var(--colorphone);
	color: var(--colorphone);
	padding: 1px 4px 1px 3px;
	margin: 2px;
	border-radius: 5px;
	white-space: nowrap;
}
.phone-border a:link, .phone-border a:visited, .phone-border a:hover, .phone-border a:active {
	color: var(--colorphone);
}
.phone-border .fa-phone, .phone-border .fa-mobile-alt, .phone-border .fa-fax {
	color: var(--colorphone);
	opacity: 1;
}

.bg-infobox-project{
	<?php echo $prefix; ?>color: #6c6aa8 !important;
}
.bg-infobox-action{
	<?php echo $prefix; ?>color: #906080 !important;
}
.bg-infobox-propal, .bg-infobox-facture, .bg-infobox-commande {
	<?php echo $prefix; ?>color: #65953d !important;
}
.bg-infobox-supplier_proposal, .bg-infobox-invoice_supplier, .bg-infobox-order_supplier {
	<?php echo $prefix; ?>color: #599caf !important;
}
.bg-infobox-contrat, .bg-infobox-ticket, .bg-infobox-intervention{
	<?php echo $prefix; ?>color: #3bbfa8 !important;
}
.bg-infobox-bank_account{
	<?php echo $prefix; ?>color: #b0bb39 !important;
}
.bg-infobox-adherent, .bg-infobox-member {
	<?php echo $prefix; ?>color: #79633f !important;
}
.bg-infobox-expensereport{
	<?php echo $prefix; ?>color: #79633f !important;
}
.bg-infobox-holiday{
	<?php echo $prefix; ?>color: #755114 !important;
}
.bg-infobox-cubes{
	<?php echo $prefix; ?>color: #b0a53e !important;
}

/* Disable colors on left vmenu */
a.vmenu span, span.vmenu, span.vmenu span {
	/* To force no color on picto in left menu */
	/* color: var(--colortextbackvmenu) !important; */
}

.infobox-adherent, .infobox-member, .infobox-expensereport {
	color: #79633f;
}
.infobox-project{
	color: #6c6aa8;
}
.infobox-action{
	color: #906080;
}
/* Color for customer object */
.infobox-propal:not(.error),
.infobox-facture:not(.error),
.infobox-commande:not(.error) {
	color: #65953d;
}
/* Color for vendor object */
.infobox-supplier_proposal:not(.error),
.infobox-invoice_supplier:not(.error),
.infobox-order_supplier:not(.error) {
	color: #599caf;
}
.infobox-contrat, .infobox-ticket{
	color: #3bbfa8;
}
.infobox-bank_account{
	color: #b0bb39;
}
.infobox-holiday{
	color: #755114;
}
.infobox-portal {
	color: #304;
}


.fa-dol-action:before {
	content: "\f073";
}
.fa-dol-propal:before,
.fa-dol-supplier_proposal:before {
	content: "\f573";
}
.fa-dol-facture:before,
.fa-dol-invoice_supplier:before {
	content: "\f571";
}
.fa-dol-project:before {
	content: "\f542";
}
.fa-dol-commande:before,
.fa-dol-order_supplier:before {
	content: "\f570";
}
.fa-dol-contrat:before {
	content: "\f0f2";
}
.fa-dol-intervention:before {
	content: "\f0f9";
}
.fa-dol-ticket:before {
	content: "\f3ff";
}
.fa-dol-bank_account:before {
	content: "\f19c";
}
.fa-dol-member:before {
	content: "\f007";
}
.fa-dol-expensereport:before {
	content: "\f555";
}
.fa-dol-holiday:before {
	content: "\f5ca";
}
.fa-dol-cubes:before {
	content: "\f1b3";
}


/* USING FONTAWESOME FOR WEATHER */
.info-box-weather .info-box-icon{
	background: var(--colorbacktitle1) !important;
}
.fa-weather-level0:before{
	content: "\f185";
	color : #cfbf00;
}
.fa-weather-level1:before{
	content: "\f6c4";
	color : #bc9526;
}
.fa-weather-level2:before{
	content: "\f743";
	color : #b16000;
}
.fa-weather-level3:before{
	content: "\f740";
	color : #b04000;
}
.fa-weather-level4:before{
	content: "\f0e7";
	color : #993013;
}


.box-flex-container{
	display: flex; /* or inline-flex */
	flex-direction: row;
	flex-wrap: wrap;
	width: calc(100% + 14px);
	margin: 0 -8px 0 -8px;
	/*justify-content: space-between;*/
}
.box-flex-container-columns {
	display: flex; /* or inline-flex */
	flex-direction: row;
	flex-wrap: nowrap;
	justify-content: space-between;
}
.box-flex-container-column {
	flex-grow: 1;
	}
.box-flex-container-column:not(:last-of-type) {
	border-right: 1px solid #AAA;
}
.box-flex-container-column.kanban {
	flex: 1;
}
.kanban.kanbancollapsed {
	flex: unset;
	width: 80px;
	max-width: 80px;
	overflow: hidden;
}
.kanban.kanbancollapsed .kanbanlabel, .text-vertical {
	writing-mode: vertical-rl;
}

.box-flex-grow-zero {
	flex-grow: 0 !important;
}

.box-flex-item {
	flex-grow : 1;
	flex-shrink: 1;
	flex-basis: auto;
	width: 290px;
}
.box-flex-item.filler {
	height: 0;
}
.box-flex-item, .kanbanlabel {
	margin-top: 5px;
	margin-<?php echo $right; ?>: 20px;
	margin-bottom: 0px;
	margin-<?php echo $left; ?>: 10px;
}
/* Home page opened dashboard: use a grid so all thumbs have the same width and height,
   are always spaced by the same horizontal and vertical gap and each full line reaches the right border. */
.opened-dash-board-wrap .box-flex-container {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(290px, 100%), 1fr));
	grid-auto-rows: 1fr;
	gap: 20px 30px;
	width: 100%;
	margin: 0;
}
.opened-dash-board-wrap .box-flex-item {
	width: auto;
	min-width: 0;
	margin: 0 !important;	/* !important to override the margin rule of media query for small screens */
}
.opened-dash-board-wrap .box-flex-item.filler {
	display: none;
}
.opened-dash-board-wrap .box-flex-item-with-margin, .opened-dash-board-wrap .info-box {
	height: 100%;
	box-sizing: border-box;	/* So the border added on small screens does not make the thumb overflow its grid cell */
}
.opened-dash-board-wrap .info-box {
	margin-bottom: 0;	/* Spacing between thumbs is now managed by the grid gap */
}
.kanbanlabel {
	background: var(--colorbacktitle1);
	padding: 5px;
	margin-bottom: 10px;
	border-radius: 5px;
}
.kanban .box-flex-item {
	line-height: 1.4em;
}
.kanban .box-flex-item-5lines {
	line-height: 1.2em;
}

/* css for small kanban */
.box-flex-item-small {
	width: 200px !important;
}
.box-flex-item-small .info-box-sm .info-box-content {
	margin-left: 0;
}
.box-flex-item-small .info-box-icon.bg-infobox-action {
	display: none;
}


.info-box-title {
	width: calc(100% - 20px);
}
.info-box-module {
	min-width: 350px;
	max-width: 350px;
}
.fright {
	float:right;
}
@media only screen and (max-width: 1740px) {
	.info-box-module {
		min-width: 315px;
		max-width: 315px;
	}
}

@media only screen and (max-width: 768px) {
	.info-box-module {
		min-width: 260px;
	}
	.box-flex-item {
		width: 280px;
	}
}

@media only screen and (max-width: 570px)
{
	.box-flex-item {
		margin: 3px 8px 3px 8px !important;
	}
}

@media only screen and (max-width: 480px) {
	.info-box-module {
		min-width: 250px;
	}
	.box-flex-item {
		width: 250px;
	}
}



.info-box-module .info-box-content {
	height: 98px;
}
/* Disabled. This break the responsive on smartphone
.box{
	overflow: visible;
}
*/

@media only screen and (max-width: 768px)
{
	.box-flex-container {
		margin: 0 0 0 0px !important;
		width: 100% !important;
		/* justify-content: space-between; */
	}
	.info-box-module {
		width: 100%;
		max-width: unset;
	}

	.info-box-sm .info-box-icon-text, .info-box-sm .info-box-icon-version {
		width: 60px;
	}
	.info-box-sm .info-box-icon {
		width: 60px;
	}
	.info-box-sm .info-box-content {
		margin-left: 60px;
	}
	.info-box {
		border: 1px solid #e0e0e0;
	}

	.info-box-content {
		padding-top: 5px;
		padding-bottom: 5px;
		padding-left: 10px;
		padding-right: 2px;
	}
	/*
	.info-box-line-text {
		width: calc(100% - 98px);
		max-width: calc(100% - 88px);
	}
	*/
}
