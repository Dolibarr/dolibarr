<?php
/**
 * \file       test/phpunit/EldyMenuLibTest.php
 * \ingroup    test
 * \brief      PHPUnit tests for Eldy left menu display modes
 */

global $conf, $user, $langs, $db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/menus/standard/eldy.lib.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

/**
 * Class for PHPUnit tests
 */
class EldyMenuLibTest extends CommonClassTest
{
	/**
	 * Test the configured display mode and its technical prerequisites.
	 *
	 * @return void
	 */
	public function testLeftMenuDisplayModes()
	{
		global $conf;

		$saveconf = $conf;
		$conf = clone $saveconf;
		$conf->global = clone $saveconf->global;

		try {
			$conf->use_javascript_ajax = 1;
			$conf->dol_optimize_smallscreen = 0;
			$conf->global->MAIN_MENU_INVERT = '';
			$conf->global->MAIN_MENU_LEFT_DROPDOWN = 0;
			$conf->global->MAIN_OPTIMIZEFORTEXTBROWSER = '';

			$cases = array(
				'default' => array(null, true, false),
				'hover' => array(0, true, false),
				'legacy' => array(1, false, false),
				'click' => array(2, false, true),
				'click string' => array('2', false, true),
				'unknown value' => array('abc', false, false),
			);
			foreach ($cases as $label => $case) {
				if ($case[0] === null) {
					unset($conf->global->MAIN_MENU_EXPAND_LEFT_LEVEL_2_ON_HOVER);
				} else {
					$conf->global->MAIN_MENU_EXPAND_LEFT_LEVEL_2_ON_HOVER = $case[0];
				}
				$this->assertSame($case[1], isLeftMenuExpandOnHover(), $label.' hover mode');
				$this->assertSame($case[2], isLeftMenuExpandOnClick(), $label.' click mode');
			}

			$conf->use_javascript_ajax = 0;
			$conf->global->MAIN_MENU_EXPAND_LEFT_LEVEL_2_ON_HOVER = 0;
			$this->assertFalse(isLeftMenuExpandOnHover(), 'Hover mode requires JavaScript');
			$conf->global->MAIN_MENU_EXPAND_LEFT_LEVEL_2_ON_HOVER = 2;
			$this->assertFalse(isLeftMenuExpandOnClick(), 'Click mode requires JavaScript');

			$conf->use_javascript_ajax = 1;
			$conf->dol_optimize_smallscreen = 1;
			$this->assertFalse(isLeftMenuExpandOnClick(), 'Click mode requires a large screen');
			$conf->dol_optimize_smallscreen = 0;
			$conf->global->MAIN_MENU_INVERT = '1';
			$this->assertFalse(isLeftMenuExpandOnClick(), 'Click mode requires a non-inverted menu');
			$conf->global->MAIN_MENU_INVERT = '';
			$conf->global->MAIN_MENU_LEFT_DROPDOWN = 1;
			$this->assertFalse(isLeftMenuExpandOnClick(), 'Click mode requires a non-dropdown menu');
			$conf->global->MAIN_MENU_LEFT_DROPDOWN = 0;
			$conf->global->MAIN_OPTIMIZEFORTEXTBROWSER = '1';
			$this->assertFalse(isLeftMenuExpandOnClick(), 'Click mode requires a graphical browser');
		} finally {
			$conf = $saveconf;
		}
	}
}
