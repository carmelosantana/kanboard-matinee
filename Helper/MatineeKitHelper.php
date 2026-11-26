<?php

namespace Kanboard\Plugin\Matinee\Helper;

use Kanboard\Core\Base;
use Kanboard\Plugin\Matinee\Plugin;

/**
 * The bridge to Harbor's kit. Both checks read the plugin loader at render or app.bootstrap time, never in
 * initialize(): plugins initialize in directory order. A disabled, incompatible or failed Harbor is not listed, so it
 * counts as absent.
 */
class MatineeKitHelper extends Base
{
    /** Any loaded Harbor: the components are delegated to its kit. */
    public function kit(): bool
    {
        return $this->loaded() !== null;
    }

    /** A loaded Harbor at least Plugin::HARBOR_MIN: its media module styles the pages, and no Matinee CSS loads. */
    public function harbor(): bool
    {
        $harbor = $this->loaded();
        return $harbor !== null && version_compare($harbor->getPluginVersion(), Plugin::HARBOR_MIN, '>=');
    }

    private function loaded(): ?\Kanboard\Core\Plugin\Base
    {
        $plugins = isset($this->container['pluginLoader']) ? $this->container['pluginLoader']->getPlugins() : [];
        return $plugins['Harbor'] ?? null;
    }
}
