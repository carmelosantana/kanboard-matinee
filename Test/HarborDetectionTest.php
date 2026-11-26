<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/HarborFixture.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Matinee\Plugin;

/**
 * matineeKit's two checks, read at render time from the plugin loader: kit() is any loaded Harbor (it decides
 * delegation), harbor() is a loaded Harbor at least Plugin::HARBOR_MIN (it decides which CSS loads).
 */
class HarborDetectionTest extends Base
{
    use MatineeHarborFixture;

    protected function setUp(): void
    {
        parent::setUp();
        (new Plugin($this->container))->initialize();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->releaseContainer();
    }

    private function assertChecks(bool $kit, bool $harbor): void
    {
        $helper = $this->container['helper']->matineeKit;
        $this->assertSame($kit, $helper->kit(), 'kit()');
        $this->assertSame($harbor, $helper->harbor(), 'harbor()');
    }

    public function testNoPluginLoaderIsNoHarbor(): void
    {
        unset($this->container['pluginLoader']);
        $this->assertChecks(false, false);
    }

    public function testALoaderWithoutHarborIsNoHarborThoughItsClassLoads(): void
    {
        $this->needHarbor(false);
        $this->withoutHarbor();
        $this->assertTrue(class_exists('Kanboard\\Plugin\\Harbor\\Plugin'));
        $this->assertChecks(false, false);
    }

    public function testHarbor20IsAKitButNotTheMediaHarbor(): void
    {
        $this->withHarbor20();
        $this->assertChecks(true, false);
    }

    public function testHarbor21IsBoth(): void
    {
        $this->withHarbor();
        $this->assertChecks(true, true);
    }
}
