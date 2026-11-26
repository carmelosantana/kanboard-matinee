<?php

namespace Kanboard\Plugin\Matinee\Helper;

use Closure;
use Kanboard\Core\Base;
use Kanboard\Plugin\Matinee\Plugin;

/**
 * The bridge to Harbor's kit. The components delegate to `$this->helper->kit` when any Harbor is loaded, else render
 * Matinee's fallback partials (Template/fallback/), which carry the same data-slot, data-tone, aria-* and role and,
 * for callouts, core's alert classes. Pass labels and titles raw: they are escaped once. Both checks read the plugin loader at render or app.bootstrap time, never in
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

    /** @param list<array{label: string, href?: array|string}> $items from the root to the current page */
    public function breadcrumbs(array $items): string
    {
        if ($this->kit()) {
            return $this->helper->kit->breadcrumbs($items);
        }
        if ($items === []) {
            return '';
        }
        $items = array_values($items);
        $last = count($items) - 1;
        foreach ($items as $index => &$item) {
            $item['href'] = $index < $last ? $this->localUrl($item['href'] ?? '') : null;
        }
        unset($item);
        return $this->template->render('Matinee:fallback/breadcrumbs', compact('items', 'last'));
    }

    /** @param string|Closure(): string $actionHtml plain text is escaped; a closure renders trusted markup */
    public function empty(string $title, string $body, string|Closure $actionHtml = ''): string
    {
        if ($this->kit()) {
            return $this->helper->kit->empty($title, $body, $actionHtml);
        }
        return $this->template->render('Matinee:fallback/empty', compact('title', 'body', 'actionHtml'));
    }

    /** $tone: neutral, info, warning or error (error is role="alert", the rest role="status"). */
    public function callout(string $title, string $body, string $tone = 'neutral'): string
    {
        if ($this->kit()) {
            return $this->helper->kit->callout($title, $body, $tone);
        }
        $class = ['error' => 'alert alert-error', 'info' => 'alert alert-info'][$tone] ?? 'alert';
        return $this->template->render('Matinee:fallback/callout', compact('title', 'body', 'tone', 'class'));
    }

    /** The content is trusted template HTML: build it from escaped parts. */
    public function stage(string $contentHtml): string
    {
        if ($this->kit()) {
            return $this->helper->kit->stage($contentHtml);
        }
        return $this->template->render('Matinee:fallback/stage', compact('contentHtml'));
    }

    /** A route array as a URL, or a local path or query kept as it is; anything else (another host, a scheme) is null. */
    private function localUrl(array|string $route): ?string
    {
        if (is_array($route)) {
            [$controller, $action] = [$route[0] ?? null, $route[1] ?? null];
            if (! is_string($controller) || ! is_string($action)) {
                return null;
            }
            return $this->helper->url->to($controller, $action, array_diff_key($route, [0 => true, 1 => true]));
        }
        return preg_match('~\A(?:/(?!/)|\?)[^\\\\[:cntrl:]]*\z~', $route) ? $route : null;
    }

    private function loaded(): ?\Kanboard\Core\Plugin\Base
    {
        $plugins = isset($this->container['pluginLoader']) ? $this->container['pluginLoader']->getPlugins() : [];
        return $plugins['Harbor'] ?? null;
    }
}
