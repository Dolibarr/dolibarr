<?php
/**
 * \file       test/phpunit/AiMcpApiBridgeThirdpartiesStatsTest.php
 * \ingroup    test
 * \brief      PHPUnit tests for the api_thirdparties_stats tool declaration
 */

global $conf, $user, $langs, $db, $mysoc;
if (!defined('NOREQUIREDB')) {
	define('NOREQUIREDB', '1');
}
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once __DIR__.'/../../htdocs/ai/class/mcptool.class.php';
require_once __DIR__.'/../../htdocs/ai/tools/api_bridge.class.php';
require_once __DIR__.'/../../htdocs/societe/class/api_thirdparties.class.php';

/**
 * Tests for the third parties statistics tool, requiring neither a database nor a hook manager.
 */
class AiMcpApiBridgeThirdpartiesStatsTest extends CommonClassTest
{
	/**
	 * @param ToolApiBridge $bridge Bridge instance under test
	 * @return array<string, array{label?:string, methods?:array<string, mixed>}> Core enrichments
	 */
	private function enrichmentsOf(ToolApiBridge $bridge)
	{
		$property = new ReflectionProperty(ToolApiBridge::class, 'enrichments');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		return $property->getValue($bridge);
	}

	/**
	 * The bridge declares one stats method for third parties with the expected suffix and rights.
	 *
	 * @return void
	 */
	public function testThirdpartiesStatsEnrichmentIsDeclared()
	{
		$enrichments = $this->enrichmentsOf(new ToolApiBridge(null));

		$this->assertArrayHasKey('thirdparties', $enrichments);
		$this->assertArrayHasKey('getStats', $enrichments['thirdparties']['methods']);

		$meta = $enrichments['thirdparties']['methods']['getStats'];
		$this->assertSame('stats', $meta['suffix']);
		$this->assertSame(array('societe', 'lire'), $meta['right']);
		$this->assertArrayHasKey('dimension', $meta['params']);
		$this->assertArrayHasKey('year', $meta['params']);
		$this->assertArrayHasKey('format', $meta['params']);
		$this->assertSame('country', $meta['param_defaults']['dimension']);
		$this->assertSame(1, $meta['param_defaults']['format']);
	}

	/**
	 * The REST endpoint and the statistics class exist with the expected signature.
	 *
	 * @return void
	 */
	public function testThirdpartiesStatsApiMethodExists()
	{
		$this->assertTrue(class_exists('SocieteStats'));
		$this->assertTrue(is_subclass_of('SocieteStats', 'Stats'));
		$this->assertTrue(method_exists('Thirdparties', 'getStats'));

		$method = new ReflectionMethod('Thirdparties', 'getStats');
		$params = $method->getParameters();
		$this->assertCount(3, $params);
		$this->assertSame('dimension', $params[0]->getName());
		$this->assertSame('country', $params[0]->getDefaultValue());
		$this->assertSame('year', $params[1]->getName());
		$this->assertSame(0, $params[1]->getDefaultValue());
		$this->assertSame('format', $params[2]->getName());
		$this->assertSame(1, $params[2]->getDefaultValue());
	}
}
