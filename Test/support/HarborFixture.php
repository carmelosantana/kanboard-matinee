<?php
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)) { http_response_code(404); exit; }

use Kanboard\Core\Plugin\Loader;
use Kanboard\Plugin\Matinee\Plugin as MatineePlugin;

require_once __DIR__.'/ReleasesContainer.php';

/**
 * The three render modes (plan "Global Constraints"): `core` (no Harbor), `harbor20` (Harbor's Plugin reporting
 * 2.0.0) and `harbor` (Harbor 2.1.0), each listed by a pluginLoader as Kanboard lists a loaded plugin. Harbor is
 * initialized, so its `kit` helper, hooks and kit:modules loader are live. A case that needs Harbor's class skips when
 * it is not loadable here (plugin CI before Harbor 2.1.0 is listed, the real-DB container), unless HARBOR_REQUIRED is
 * set (host runs): then it fails.
 */
trait MatineeHarborFixture
{
    use MatineeReleasesContainer;

    private const HARBOR_CLASS = 'Kanboard\\Plugin\\Harbor\\Plugin';

    /** @return array<string, array{string}> */
    public static function harborModes(): array
    {
        return ['core' => ['core'], 'harbor20' => ['harbor20'], 'harbor' => ['harbor']];
    }

    private function useHarborMode(string $mode): void
    {
        match ($mode) {
            'core' => $this->withoutHarbor(),
            'harbor20' => $this->withHarbor20(),
            'harbor' => $this->withHarbor(),
        };
    }

    /** A plugin loader that lists no Harbor (Harbor's class may still be autoloadable). */
    private function withoutHarbor(): void
    {
        $this->listPlugins([]);
    }

    /** Harbor's Plugin in a subclass reporting 2.0.0: its kit is live, its media module is not there. */
    private function withHarbor20(): void
    {
        $this->needHarbor(false);
        $harbor = new class($this->container) extends \Kanboard\Plugin\Harbor\Plugin {
            public function getPluginVersion(): string
            {
                return '2.0.0';
            }
        };
        $harbor->initialize();
        $this->listPlugins(['Harbor' => $harbor]);
    }

    /** Harbor as it is here, which must be at least Plugin::HARBOR_MIN. */
    private function withHarbor(): void
    {
        $this->needHarbor(true);
        $class = self::HARBOR_CLASS;
        $harbor = new $class($this->container);
        $harbor->initialize();
        $this->listPlugins(['Harbor' => $harbor]);
    }

    private function needHarbor(bool $current): void
    {
        $class = self::HARBOR_CLASS;
        $reason = match (true) {
            ! class_exists($class) => 'Harbor is not loadable here',
            $current && version_compare((new $class($this->container))->getPluginVersion(), MatineePlugin::HARBOR_MIN, '<')
                => 'Harbor here is older than '.MatineePlugin::HARBOR_MIN,
            default => null,
        };
        if ($reason === null) {
            return;
        }
        if (getenv('HARBOR_REQUIRED')) {
            $this->fail($reason.' (HARBOR_REQUIRED is set)');
        }
        $this->markTestSkipped($reason);
    }

    /** @param array<string, \Kanboard\Core\Plugin\Base> $plugins */
    private function listPlugins(array $plugins): void
    {
        $loader = new Loader($this->container);
        (new \ReflectionProperty(Loader::class, 'plugins'))->setValue($loader, $plugins);
        unset($this->container['pluginLoader']);
        $this->container['pluginLoader'] = $loader;
    }
}
