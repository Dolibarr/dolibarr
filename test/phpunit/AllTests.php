<?php
/* Copyright (C) 2010-2012  Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2011-2012  Regis Houssin       <regis.houssin@inodbox.com>
 * Copyright (C) 2024-2026	MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026       Lionel Vessiller        <lvessiller@open-dsi.fr>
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
 *      \file       test/phpunit/AllTests.php
 *      \ingroup    test
 *      \brief      This file is a test suite to run all unit tests
 *      \remarks    To run this script as CLI:
 *      			phpunit filename.php
 *      			phpunit --stop-on-failure filename.php
 */

print "PHP Version: ".phpversion()."\n";
print "Memory limit: ". ini_get('memory_limit')."\n";
print "PHPUNIT_DISABLE_API: ". getenv('PHPUNIT_DISABLE_API')."\n";
print "PHPUNIT_DISABLE_SOURCE_SCAN: ". getenv('PHPUNIT_DISABLE_SOURCE_SCAN')."\n";
print "DOL_CTI_ADMIN_LOGIN: ".getenv('DOL_CTI_ADMIN_LOGIN')."\n";
print "DOL_CTI_ADMIN_PASSWORD: ".substr(getenv('DOL_CTI_ADMIN_PASSWORD'), 0, 3).'...'."\n";

// Workaround for false security issue with main.inc.php on Windows in tests:
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
	$_SERVER['PHP_SELF'] = "phpunit";
}

if (! defined('NOREQUIREUSER')) {
	define('PHPUNIT_MODE', 1);
}

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql'); // This is to force using mysql driver

require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
print 'DOL_MAIN_URL_ROOT='.DOL_MAIN_URL_ROOT."\n";  // constant will be used by other tests

if ($langs->defaultlang != 'en_US') {
	print "Error: Default language for company to run tests must be set to en_US or auto. Current is ".$langs->defaultlang."\n";
	exit(1);
}

// Check required and forbidden modules for tests
$phpunit_modules_check = array(
	// module name => array('required' => bool, 'blocking' => bool, 'message' => string)
	'member' => array('required' => true, 'blocking' => true, 'message' => 'Module member must be enabled to have significant results.'),
	'debugbar' => array('required' => false, 'blocking' => true, 'message' => 'Debugbar module should not be enabled. It generates troubles in db management.'),
	'ldap' => array('required' => false, 'blocking' => true, 'message' => 'LDAP module should not be enabled.'),
	// other external modules
	'cabinetmed' => array('required' => false, 'blocking' => true, 'message' => 'DoliMed module should not be enabled.'),
	'einvoicing' => array('required' => false, 'blocking' => true, 'message' => 'EInvoicing module should not be enabled.'),
	'google' => array('required' => false, 'blocking' => true, 'message' => 'Google module should not be enabled.'),
	'numberwords' => array('required' => false, 'blocking' => false, 'message' => 'Numberwords module should not be enabled.'),
);

$error = 0;
foreach ($phpunit_modules_check as $module => $config) {
	$enabled = isModEnabled($module);
	if ($config['required'] && !$enabled) {
		print "Error: ".$config['message']."\n";
		if ($config['blocking']) {
			$error++;
		}
	} elseif (!$config['required'] && $enabled) {
		print ($config['blocking'] ? "Error: " : "Warning: ").$config['message']."\n";
		if ($config['blocking']) {
			$error++;
		}
	}
}
if ($error) {
	exit(1);
}

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;
$conf->global->MAIN_UMASK = '666';
$now = dol_now();

require_once dirname(__FILE__).'/../../htdocs/core/lib/admin.lib.php';

// Define test constants only if they are not already set, so we never overwrite
// real values. Track which ones we created so we can remove them after tests
// (restoring the "not set" state), even if tests fail or are interrupted.
$phpunit_consts_created = array();
$phpunit_test_consts = array(
	'API_ENABLE_LOGIN_API' => '1',
	'MAIN_FIRST_REGISTRATION_OK_DATE' => dol_print_date($now, 'dayhourlog', 'gmt'),
	'BLOCKEDLOG_REGISTRATION_NAME' => 'MyBigCompanyByPHPUnit',
	'BLOCKEDLOG_REGISTRATION_EMAIL' => 'mybigcompany@example.com',
	'MAIN_INFO_SIREN' => 'phpunit123',
	'MAIN_INFO_SIRET' => 'phpunit12312345',
);
foreach ($phpunit_test_consts as $constname => $testvalue) {
	if (dolibarr_get_const($db, $constname) === '') {
		dolibarr_set_const($db, $constname, $testvalue);
		$phpunit_consts_created[] = $constname;
	}
}

// Cleanup: remove constants we created (they did not exist before tests).
// register_shutdown_function ensures this runs even on failure/interrupt.
if (!empty($phpunit_consts_created)) {
	register_shutdown_function(function () use ($db, $phpunit_consts_created) {
		global $conf;
		foreach ($phpunit_consts_created as $constname) {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."const WHERE name = '".$db->escape($constname)."' AND entity = 1";
			$db->query($sql);
			unset($conf->global->$constname);
		}
		print "PHPUnit: Cleaned up ".count($phpunit_consts_created)." test constant(s).\n";
	});
}

$sql = "DELETE FROM ".MAIN_DB_PREFIX."const WHERE name = 'blockedlog-1.end'";
$db->query($sql);

// Test there is no webhook enabled
if (isModEnabled('webhook')) {
	$sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."webhook_target";
	$sql .= " WHERE entity IN (0, ".((int) $conf->entity).") AND status = 1";	// 1 = automatic trigger
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj && $obj->nb > 0) {
			print "Warning: ".$obj->nb." webhook(s) with automatic trigger are enabled. This may cause external HTTP calls during tests.\n";
			exit;
		}
	} else {
		print "Warning: Failed to check webhook targets: ".$db->lasterror()."\n";
		exit;
	}
}



/**
 * Class for the All test suite
 */
class AllTests
{
	/**
	 * Function suite to make all PHPUnit tests
	 *
	 * @return	void
	 */
	public static function suite()
	{
		$suite = new PHPUnit\Framework\TestSuite('PHPUnit Framework');

		$filter = isset($_SERVER['argv'][2]) ? $_SERVER['argv'][2] : '';


		//require_once dirname(__FILE__).'/CoreTest.php';
		//$suite->addTestSuite('CoreTest');
		require_once dirname(__FILE__).'/AdminLibTest.php';
		$suite->addTestSuite('AdminLibTest');
		require_once dirname(__FILE__).'/RestlerAutoLoaderTest.php';
		$suite->addTestSuite('RestlerAutoLoaderTest');
		require_once dirname(__FILE__).'/ApiEndpointDiscoveryTest.php';
		$suite->addTestSuite('ApiEndpointDiscoveryTest');
		require_once dirname(__FILE__).'/ApiEndpointDiscoveryEquivalenceTest.php';
		$suite->addTestSuite('ApiEndpointDiscoveryEquivalenceTest');
		require_once dirname(__FILE__).'/AiLibTest.php';
		$suite->addTestSuite('AiLibTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeTest.php';
		$suite->addTestSuite('AiMcpApiBridgeTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeDocumentsTest.php';
		$suite->addTestSuite('AiMcpApiBridgeDocumentsTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeProjectsTest.php';
		$suite->addTestSuite('AiMcpApiBridgeProjectsTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeSupplierOrderLinesTest.php';
		$suite->addTestSuite('AiMcpApiBridgeSupplierOrderLinesTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeSupplierOrderWorkflowTest.php';
		$suite->addTestSuite('AiMcpApiBridgeSupplierOrderWorkflowTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeSupplierOrderDeleteLineTest.php';
		$suite->addTestSuite('AiMcpApiBridgeSupplierOrderDeleteLineTest');
		require_once dirname(__FILE__).'/AiMcpApiBridgeOutstandingTest.php';
		$suite->addTestSuite('AiMcpApiBridgeOutstandingTest');
		require_once dirname(__FILE__).'/AiMcpCacheHintsTest.php';
		$suite->addTestSuite('AiMcpCacheHintsTest');
		require_once dirname(__FILE__).'/ApiExplorerAccessControlTest.php';
		$suite->addTestSuite('ApiExplorerAccessControlTest');
		require_once dirname(__FILE__).'/ApiListStatusFilterTest.php';
		$suite->addTestSuite('ApiListStatusFilterTest');
		require_once dirname(__FILE__).'/ApiListCountTest.php';
		$suite->addTestSuite('ApiListCountTest');
		require_once dirname(__FILE__).'/ApiColumnValidationTest.php';
		$suite->addTestSuite('ApiColumnValidationTest');
		require_once dirname(__FILE__).'/ApiSupplierOrderHeaderUpdateTest.php';
		$suite->addTestSuite('ApiSupplierOrderHeaderUpdateTest');
		//require_once dirname(__FILE__).'/AiMcpWireTest.php';
		//$suite->addTestSuite('AiMcpWireTest');
		//require_once dirname(__FILE__).'/AiWriteConfirmationTest.php';
		//$suite->addTestSuite('AiWriteConfirmationTest');
		require_once dirname(__FILE__).'/RestlerValidatorTest.php';
		$suite->addTestSuite('RestlerValidatorTest');
		require_once dirname(__FILE__).'/CompanyLibTest.php';
		$suite->addTestSuite('CompanyLibTest');
		require_once dirname(__FILE__).'/CreditorRefLibTest.php';
		$suite->addTestSuite('CreditorRefLibTest');
		require_once dirname(__FILE__).'/DateLibTest.php';
		$suite->addTestSuite('DateLibTest');
		require_once dirname(__FILE__).'/AgendaLibTest.php';
		$suite->addTestSuite('AgendaLibTest');
		require_once dirname(__FILE__).'/UtilsTest.php';
		$suite->addTestSuite('UtilsTest');

		require_once dirname(__FILE__).'/LesscTest.php';
		$suite->addTestSuite('LesscTest');

		//require_once dirname(__FILE__).'/DateLibTzFranceTest.php';
		//$suite->addTestSuite('DateLibTzFranceTest');
		require_once dirname(__FILE__).'/MarginsLibTest.php';
		$suite->addTestSuite('MarginsLibTest');
		require_once dirname(__FILE__).'/FilesLibMoveDirTest.php';
		$suite->addTestSuite('FilesLibMoveDirTest');
		require_once dirname(__FILE__).'/FilesLibTest.php';
		$suite->addTestSuite('FilesLibTest');
		require_once dirname(__FILE__).'/CommonFieldsViewTplTest.php';
		$suite->addTestSuite('CommonFieldsViewTplTest');
		require_once dirname(__FILE__).'/InstallRepairEcmTest.php';
		$suite->addTestSuite('InstallRepairEcmTest');
		require_once dirname(__FILE__).'/InstallRepairImagesTest.php';
		$suite->addTestSuite('InstallRepairImagesTest');
		require_once dirname(__FILE__).'/InstallRepairMailingTest.php';
		$suite->addTestSuite('InstallRepairMailingTest');
		require_once dirname(__FILE__).'/GetUrlLibTest.php';
		$suite->addTestSuite('GetUrlLibTest');
		require_once dirname(__FILE__).'/JsonLibTest.php';
		$suite->addTestSuite('JsonLibTest');
		require_once dirname(__FILE__).'/PasskeyLibTest.php';
		$suite->addTestSuite('PasskeyLibTest');
		require_once dirname(__FILE__).'/LoadBoardTest.php';
		$suite->addTestSuite('LoadBoardTest');
		require_once dirname(__FILE__).'/ImagesLibTest.php';
		$suite->addTestSuite('ImagesLibTest');
		require_once dirname(__FILE__).'/FunctionsLibTest.php';
		$suite->addTestSuite('FunctionsLibTest');
		require_once dirname(__FILE__).'/TaxLibTest.php';
		$suite->addTestSuite('TaxLibTest');
		require_once dirname(__FILE__).'/Functions2LibTest.php';
		$suite->addTestSuite('Functions2LibTest');
		require_once dirname(__FILE__).'/FunctionsBELibTest.php';
		$suite->addTestSuite('FunctionsBELibTest');
		require_once dirname(__FILE__).'/ProfidLibTest.php';
		$suite->addTestSuite('ProfidLibTest');
		require_once dirname(__FILE__).'/EmailSignatureLibTest.php';
		$suite->addTestSuite('EmailSignatureLibTest');
		require_once dirname(__FILE__).'/XCalLibTest.php';
		$suite->addTestSuite('XCalLibTest');
		require_once dirname(__FILE__).'/ModuleBuilderTemplateConventionsTest.php';
		$suite->addTestSuite('ModuleBuilderTemplateConventionsTest');
		// Test disabled because it uses include of phpsessionindb.lib.php that run session_set_save_handler() but this function
		// fails when output was already done (here by output log of unit tests)
		//require_once dirname(__FILE__).'/PhpSessionInDbTest.php';
		//$suite->addTestSuite('PhpSessionInDbTest');

		require_once dirname(__FILE__).'/SecurityTest.php';
		$suite->addTestSuite('SecurityTest');

		require_once dirname(__FILE__).'/SecurityGETPOSTTest.php';
		$suite->addTestSuite('SecurityGETPOSTTest');

		require_once dirname(__FILE__).'/SecurityLoginTest.php';
		$suite->addTestSuite('SecurityLoginTest');

		require_once dirname(__FILE__).'/UserTest.php';
		$suite->addTestSuite('UserTest');
		require_once dirname(__FILE__).'/UserGroupTest.php';
		$suite->addTestSuite('UserGroupTest');

		require_once dirname(__FILE__).'/VCardTest.php';
		$suite->addTestSuite('VCardTest');

		require_once dirname(__FILE__).'/NumberingModulesTest.php';
		$suite->addTestSuite('NumberingModulesTest');

		require_once dirname(__FILE__).'/CronjobTest.php';
		$suite->addTestSuite('CronjobTest');
		require_once dirname(__FILE__).'/PgsqlTest.php';
		$suite->addTestSuite('PgsqlTest');
		require_once dirname(__FILE__).'/PdfDocTest.php';
		$suite->addTestSuite('PdfDocTest');
		require_once dirname(__FILE__).'/PdfFiltersTest.php';
		$suite->addTestSuite('PdfFiltersTest');
		require_once dirname(__FILE__).'/BuildDocTest.php';
		$suite->addTestSuite('BuildDocTest');
		require_once dirname(__FILE__).'/CDavLibTest.php';
		$suite->addTestSuite('CDavLibTest');
		require_once dirname(__FILE__).'/DAVLibTest.php';
		$suite->addTestSuite('DAVLibTest');
		require_once dirname(__FILE__).'/CMailFileTest.php';
		$suite->addTestSuite('CMailFileTest');
		require_once dirname(__FILE__).'/DolReceiptPrinterTest.php';
		$suite->addTestSuite('DolReceiptPrinterTest');

		require_once dirname(__FILE__).'/CUnitsTest.php';
		$suite->addTestSuite('CUnitsTest');

		require_once dirname(__FILE__).'/CommonObjectTest.php';
		$suite->addTestSuite('CommonObjectTest');


		require_once dirname(__FILE__).'/ActionCommTest.php';
		$suite->addTestSuite('ActionCommTest');
		require_once dirname(__FILE__).'/FormMailTest.php';
		$suite->addTestSuite('FormMailTest');
		require_once dirname(__FILE__).'/SocieteTest.php';
		$suite->addTestSuite('SocieteTest');
		require_once dirname(__FILE__).'/ExpeditionTest.php';
		$suite->addTestSuite('ExpeditionTest');
		require_once dirname(__FILE__).'/ExpeditionLineFetchTest.php';
		$suite->addTestSuite('ExpeditionLineFetchTest');
		require_once dirname(__FILE__).'/ExpeditionDispatchTest.php';
		$suite->addTestSuite('ExpeditionDispatchTest');
		require_once dirname(__FILE__).'/ExpeditionLineFormTest.php';
		$suite->addTestSuite('ExpeditionLineFormTest');
		require_once dirname(__FILE__).'/WorkflowManagerTest.php';
		$suite->addTestSuite('WorkflowManagerTest');
		require_once dirname(__FILE__).'/ReceptionTest.php';
		$suite->addTestSuite('ReceptionTest');
		require_once dirname(__FILE__).'/ContactTest.php';
		$suite->addTestSuite('ContactTest');
		require_once dirname(__FILE__).'/AdherentTest.php';
		$suite->addTestSuite('AdherentTest');

		require_once dirname(__FILE__).'/ProductTest.php';
		$suite->addTestSuite('ProductTest');
		require_once dirname(__FILE__).'/VariantsTest.php';
		$suite->addTestSuite('VariantsTest');

		require_once dirname(__FILE__).'/PricesTest.php';
		$suite->addTestSuite('PricesTest');

		require_once dirname(__FILE__).'/DiscountTest.php';
		$suite->addTestSuite('DiscountTest');

		require_once dirname(__FILE__).'/MultiCurrencyTest.php';
		$suite->addTestSuite('MultiCurrencyTest');

		require_once dirname(__FILE__).'/BOMTest.php';
		$suite->addTestSuite('BOMTest');
		require_once dirname(__FILE__).'/MoTest.php';
		$suite->addTestSuite('MoTest');

		require_once dirname(__FILE__).'/DolresourceTest.php';
		$suite->addTestSuite('DolresourceTest');

		require_once dirname(__FILE__).'/WorkstationTest.php';
		$suite->addTestSuite('WorkstationTest');

		require_once dirname(__FILE__).'/OpensurveysondageTest.php';
		$suite->addTestSuite('OpensurveysondageTest');

		require_once dirname(__FILE__).'/ContratTest.php';
		$suite->addTestSuite('ContratTest');

		require_once dirname(__FILE__).'/FichinterTest.php';
		$suite->addTestSuite('FichinterTest');
		require_once dirname(__FILE__).'/TicketTest.php';
		$suite->addTestSuite('TicketTest');

		require_once dirname(__FILE__).'/PropalTest.php';
		$suite->addTestSuite('PropalTest');

		require_once dirname(__FILE__).'/SupplierProposalTest.php';
		$suite->addTestSuite('SupplierProposalTest');

		require_once dirname(__FILE__).'/CommandeTest.php';
		$suite->addTestSuite('CommandeTest');

		require_once dirname(__FILE__).'/CommandeFournisseurTest.php';
		$suite->addTestSuite('CommandeFournisseurTest');

		require_once dirname(__FILE__).'/CommonInvoiceTest.php';
		$suite->addTestSuite('CommonInvoiceTest');
		require_once dirname(__FILE__).'/FactureTest.php';

		$suite->addTestSuite('FactureTest');
		require_once dirname(__FILE__).'/PropalCommandeFactureWorkflowTest.php';
		$suite->addTestSuite('PropalCommandeFactureWorkflowTest');
		require_once dirname(__FILE__).'/FactureRecTest.php';
		$suite->addTestSuite('FactureRecTest');
		require_once dirname(__FILE__).'/FactureTestRounding.php';
		$suite->addTestSuite('FactureTestRounding');
		require_once dirname(__FILE__).'/TtcRoundingTest.php';
		$suite->addTestSuite('TtcRoundingTest');
		require_once dirname(__FILE__).'/PaiementTest.php';
		$suite->addTestSuite('PaiementTest');
		require_once dirname(__FILE__).'/RemiseChequeTest.php';
		$suite->addTestSuite('RemiseChequeTest');
		require_once dirname(__FILE__).'/FactureFournisseurTest.php';
		$suite->addTestSuite('FactureFournisseurTest');

		require_once dirname(__FILE__).'/BankAccountTest.php';
		$suite->addTestSuite('BankAccountTest');
		require_once dirname(__FILE__).'/CompanyBankAccountTest.php';
		$suite->addTestSuite('CompanyBankAccountTest');
		require_once dirname(__FILE__).'/BonPrelevementTest.php';
		$suite->addTestSuite('BonPrelevementTest');

		require_once dirname(__FILE__).'/ChargeSocialesTest.php';
		$suite->addTestSuite('ChargeSocialesTest');
		require_once dirname(__FILE__).'/TvaTest.php';
		$suite->addTestSuite('TvaTest');
		require_once dirname(__FILE__).'/SalaryTest.php';
		$suite->addTestSuite('SalaryTest');
		require_once dirname(__FILE__).'/PaymentSalaryTest.php';
		$suite->addTestSuite('PaymentSalaryTest');
		require_once dirname(__FILE__).'/DonTest.php';
		$suite->addTestSuite('DonTest');
		require_once dirname(__FILE__).'/PaymentDonationTest.php';
		$suite->addTestSuite('PaymentDonationTest');
		require_once dirname(__FILE__).'/PaymentVATTest.php';
		$suite->addTestSuite('PaymentVATTest');
		require_once dirname(__FILE__).'/LocaltaxTest.php';
		$suite->addTestSuite('LocaltaxTest');
		require_once dirname(__FILE__).'/HolidayTest.php';
		$suite->addTestSuite('HolidayTest');
		require_once dirname(__FILE__).'/ExpenseReportTest.php';
		$suite->addTestSuite('ExpenseReportTest');
		require_once dirname(__FILE__).'/LoanTest.php';
		$suite->addTestSuite('LoanTest');
		require_once dirname(__FILE__).'/LoanScheduleTest.php';
		$suite->addTestSuite('LoanScheduleTest');
		require_once dirname(__FILE__).'/PaymentLoanTest.php';
		$suite->addTestSuite('PaymentLoanTest');

		require_once dirname(__FILE__).'/EntrepotTest.php';
		$suite->addTestSuite('EntrepotTest');
		require_once dirname(__FILE__).'/MouvementStockTest.php';
		$suite->addTestSuite('MouvementStockTest');
		require_once dirname(__FILE__).'/StockTransferTest.php';
		$suite->addTestSuite('StockTransferTest');
		require_once dirname(__FILE__).'/InventoryTest.php';
		$suite->addTestSuite('InventoryTest');

		require_once dirname(__FILE__).'/CategorieTest.php';
		$suite->addTestSuite('CategorieTest');

		require_once dirname(__FILE__).'/LinkTest.php';
		$suite->addTestSuite('LinkTest');

		require_once dirname(__FILE__).'/ProjectTest.php';
		$suite->addTestSuite('ProjectTest');
		require_once dirname(__FILE__).'/CommentTest.php';
		$suite->addTestSuite('CommentTest');

		require_once dirname(__FILE__).'/KnowledgeRecordTest.php';
		$suite->addTestSuite('KnowledgeRecordTest');

		require_once dirname(__FILE__).'/MemoTest.php';
		$suite->addTestSuite('MemoTest');

		require_once dirname(__FILE__).'/AccountancySystemTest.php';
		$suite->addTestSuite('AccountancySystemTest');

		require_once dirname(__FILE__).'/AccountingAccountTest.php';
		$suite->addTestSuite('AccountingAccountTest');

		require_once dirname(__FILE__).'/LetteringTest.php';
		$suite->addTestSuite('LetteringTest');

		require_once dirname(__FILE__).'/FiscalyearTest.php';
		$suite->addTestSuite('FiscalyearTest');

		require_once dirname(__FILE__).'/AccountancyCategoryTest.php';
		$suite->addTestSuite('AccountancyCategoryTest');

		require_once dirname(__FILE__).'/BookKeepingTest.php';
		$suite->addTestSuite('BookKeepingTest');

		require_once dirname(__FILE__).'/AccountancyExportTest.php';
		$suite->addTestSuite('AccountancyExportTest');

		require_once dirname(__FILE__).'/AccountancyImportTest.php';
		$suite->addTestSuite('AccountancyImportTest');

		require_once dirname(__FILE__).'/AccountingJournalTest.php';
		$suite->addTestSuite('AccountingJournalTest');

		require_once dirname(__FILE__).'/BookkeepingTemplateTest.php';
		$suite->addTestSuite('BookkeepingTemplateTest');

		require_once dirname(__FILE__).'/BookkeepingTemplateLineTest.php';
		$suite->addTestSuite('BookkeepingTemplateLineTest');

		require_once dirname(__FILE__).'/AccountancyReportTest.php';
		$suite->addTestSuite('AccountancyReportTest');

		require_once dirname(__FILE__).'/AssetModelTest.php';
		$suite->addTestSuite('AssetModelTest');
		require_once dirname(__FILE__).'/AssetTest.php';
		$suite->addTestSuite('AssetTest');

		require_once dirname(__FILE__).'/BlockedLogTest.php';
		$suite->addTestSuite('BlockedLogTest');
		require_once dirname(__FILE__).'/BlockedLogCertTest.php';
		$suite->addTestSuite('BlockedLogCertTest');

		if ($filter !== 'PHPUNIT_DISABLE_API' && !getenv('PHPUNIT_DISABLE_API')) {
			print "Run test on APIs.\n";

			// Rest
			require_once dirname(__FILE__).'/RestAPIUserTest.php';
			$suite->addTestSuite('RestAPIUserTest');
			require_once dirname(__FILE__).'/RestAPIAgendaEventsPutTest.php';
			$suite->addTestSuite('RestAPIAgendaEventsPutTest');
			require_once dirname(__FILE__).'/RestAPIAgendaEventsGetTest.php';
			$suite->addTestSuite('RestAPIAgendaEventsGetTest');
			require_once dirname(__FILE__).'/RestAPIContactTest.php';
			$suite->addTestSuite('RestAPIContactTest');
			require_once dirname(__FILE__).'/RestAPIThirdpartyTest.php';
			$suite->addTestSuite('RestAPIThirdpartyTest');
			require_once dirname(__FILE__).'/RestAPIDocumentTest.php';
			$suite->addTestSuite('RestAPIDocumentTest');
			require_once dirname(__FILE__).'/RestAPIMoTest.php';
			$suite->addTestSuite('RestAPIMoTest');
			require_once dirname(__FILE__).'/RestAPICronJobTest.php';
			$suite->addTestSuite('RestAPICronJobTest');
			require_once dirname(__FILE__).'/RestAPIBankAccountsTest.php';
			$suite->addTestSuite('RestAPIBankAccountsTest');
			require_once dirname(__FILE__).'/RestAPISupplierOrderTest.php';
			$suite->addTestSuite('RestAPISupplierOrderTest');
			require_once dirname(__FILE__).'/RestAPIInvoiceTest.php';
			$suite->addTestSuite('RestAPIInvoiceTest');
			require_once dirname(__FILE__).'/RestAPISupplierInvoiceTest.php';
			$suite->addTestSuite('RestAPISupplierInvoiceTest');
			require_once dirname(__FILE__).'/RestAPIInvoicePaymentTest.php';
			$suite->addTestSuite('RestAPIInvoicePaymentTest');
			require_once dirname(__FILE__).'/RestAPICategoriesTest.php';
			$suite->addTestSuite('RestAPICategoriesTest');
			require_once dirname(__FILE__).'/RestAPIInvoiceUseCreditNoteTest.php';
			$suite->addTestSuite('RestAPIInvoiceUseCreditNoteTest');
			require_once dirname(__FILE__).'/RestAPIInterventionTest.php';
			$suite->addTestSuite('RestAPIInterventionTest');
			require_once dirname(__FILE__).'/RestAPIInvoiceCreditAvailableTest.php';
			$suite->addTestSuite('RestAPIInvoiceCreditAvailableTest');
			require_once dirname(__FILE__).'/RestAPIExpenseReportTest.php';
			$suite->addTestSuite('RestAPIExpenseReportTest');
			require_once dirname(__FILE__).'/RestAPIInvoicePutTest.php';
			$suite->addTestSuite('RestAPIInvoicePutTest');
			require_once dirname(__FILE__).'/RestAPIHolidayTest.php';
			$suite->addTestSuite('RestAPIHolidayTest');
			require_once dirname(__FILE__).'/RestAPIAgendaEventsTest.php';
			$suite->addTestSuite('RestAPIAgendaEventsTest');
			require_once dirname(__FILE__).'/RestAPIContractTest.php';
			$suite->addTestSuite('RestAPIContractTest');
			require_once dirname(__FILE__).'/RestAPITicketTest.php';
			$suite->addTestSuite('RestAPITicketTest');
			require_once dirname(__FILE__).'/RestAPIWebsiteTest.php';
			$suite->addTestSuite('RestAPIWebsiteTest');

			// Old WS
			require_once dirname(__FILE__).'/WebservicesProductsTest.php';
			$suite->addTestSuite('WebservicesProductsTest');
			require_once dirname(__FILE__).'/WebservicesInvoicesTest.php';
			$suite->addTestSuite('WebservicesInvoicesTest');
			require_once dirname(__FILE__).'/WebservicesOrdersTest.php';
			$suite->addTestSuite('WebservicesOrdersTest');
			require_once dirname(__FILE__).'/WebservicesOtherTest.php';
			$suite->addTestSuite('WebservicesOtherTest');
			require_once dirname(__FILE__).'/WebservicesThirdpartyTest.php';
			$suite->addTestSuite('WebservicesThirdpartyTest');
			require_once dirname(__FILE__).'/WebservicesUserTest.php';
			$suite->addTestSuite('WebservicesUserTest');
		} else {
			print "Check on API has been disabled by parameter or env var 'PHPUNIT_DISABLE_API'.\n";
		}

		require_once dirname(__FILE__).'/ExportTest.php';
		$suite->addTestSuite('ExportTest');
		require_once dirname(__FILE__).'/ImportTest.php';
		$suite->addTestSuite('ImportTest');

		require_once dirname(__FILE__).'/ScriptsTest.php';
		$suite->addTestSuite('ScriptsTest');

		// GUI
		require_once dirname(__FILE__).'/FormAdminTest.php';
		$suite->addTestSuite('FormAdminTest');
		require_once dirname(__FILE__).'/FormTest.php';
		$suite->addTestSuite('FormTest');
		require_once dirname(__FILE__).'/FormSetupTest.php';
		$suite->addTestSuite('FormSetupTest');


		// Payment services
		require_once dirname(__FILE__).'/PaypalTest.php';
		$suite->addTestSuite('PaypalTest');
		require_once dirname(__FILE__).'/StripeTest.php';
		$suite->addTestSuite('StripeTest');

		// Email collector
		require_once dirname(__FILE__).'/EmailCollectorTest.php';
		$suite->addTestSuite('EmailCollectorTest');
		require_once dirname(__FILE__).'/EmailCleanerTest.php';
		$suite->addTestSuite('EmailCleanerTest');

		// Website
		require_once dirname(__FILE__).'/WebsiteTest.php';
		$suite->addTestSuite('WebsiteTest');

		// Test /custom dir
		require_once dirname(__FILE__).'/RepositoryTest.php';
		$suite->addTestSuite('RepositoryTest');

		// Test DDL functions
		require_once dirname(__FILE__).'/DoliDBTest.php';
		$suite->addTestSuite('DoliDBTest');

		// --- At end because it's the longer

		// Rules into source files content
		if ($filter !== 'PHPUNIT_DISABLE_SOURCE_SCAN' && !getenv('PHPUNIT_DISABLE_SOURCE_SCAN')) {
			print "Check on static source code is enabled, we run tests on source.\n";
			require_once dirname(__FILE__).'/LangTest.php';
			$suite->addTestSuite('LangTest');
			require_once dirname(__FILE__).'/CodingSqlTest.php';
			$suite->addTestSuite('CodingSqlTest');
			require_once dirname(__FILE__).'/CodingPhpTest.php';
			$suite->addTestSuite('CodingPhpTest');
			require_once dirname(__FILE__).'/HiddenConfListTest.php';
			$suite->addTestSuite('HiddenConfListTest');
		} else {
			print "Check on source code has been disabled by parameter or env var 'PHPUNIT_DISABLE_SOURCE_SCAN'.\n";
		}

		require_once dirname(__FILE__).'/CheckVatGrTest.php';
		$suite->addTestSuite('CheckVatGrTest');

		// --- At very end, the LAST ONE.

		// Also enabling and disabling modules is changing really in database some variables (so we must run it at end)
		// For example, this call init that run DDL functions and break commit/rollback features.
		require_once dirname(__FILE__).'/ModulesTest.php';
		$suite->addTestSuite('ModulesTest');

		return $suite;
	}
}
