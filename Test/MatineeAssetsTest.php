<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/ControllerHarness.php';
require_once __DIR__.'/support/HarborFixture.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Matinee\Crypto\RefSigner;
use Kanboard\Plugin\Matinee\Crypto\Subkeys;
use Kanboard\Plugin\Matinee\Http\PlexPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Matinee's assets load only on its own HTML pages (plan "How assets load"; spec D9). With Harbor 2.1 the kit's media
 * and nav modules style them and no Matinee CSS loads; with Harbor 2.0 the kit's float and nav modules plus the
 * fallback; with no Harbor, the fallback alone. No other page gets anything from Matinee.
 */
class MatineeAssetsTest extends Base
{
    use MatineeControllerHarness;
    use MatineeHarborFixture;

    private const BRW = 'MatineeBrowseController';
    private const FALLBACK = 'plugins/Matinee/Assets/css/matinee-fallback.css';
    private const FALLBACK_FILE = __DIR__.'/../Assets/css/matinee-fallback.css';

    private int $owner;
    private int $server;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMatinee();
        $this->now = 1_800_000_000;
        $this->container->offsetUnset('matineeRefSigner');
        $this->container['matineeRefSigner'] = fn ($c): RefSigner => new RefSigner(Subkeys::refs($c['matineeKeyStore']->rootKey()), fn (): int => $this->now);
        $this->container->offsetUnset('matineeClock');
        $this->container['matineeClock'] = $this->container->protect(fn (): int => $this->now);
        $this->container->offsetUnset('matineeShutdown');
        $this->container['matineeShutdown'] = $this->container->protect(static function (callable $fn): void {
        });
        $this->owner = $this->user('olive');
        $this->server = $this->server($this->owner);
        $this->t = new \Kanboard\Plugin\Matinee\Test\FakeTransport();
        $this->loginAs($this->owner);
    }

    protected function tearDown(): void
    {
        $this->cleanKeyDir();
        parent::tearDown();
        $this->releaseContainer();
    }

    private function sign(string $section, string $kind, string $path): string
    {
        return $this->container['matineeRefSigner']->sign($this->owner, $this->server, $section, $kind, $path, 3600);
    }

    /** @return array<string, string> every Matinee HTML page, rendered in the current mode: label => body */
    private function pages(): array
    {
        $pages = ['index' => $this->get(self::BRW, 'index')->body()];
        $this->queueSections();
        $pages['server'] = $this->get(self::BRW, 'server', ['server_id' => $this->server])->body();
        $this->queueSections();
        $this->t->respond(200, (string) file_get_contents(__DIR__.'/fixtures/plex/children-section.json'));
        $pages['listing'] = $this->get(self::BRW, 'listing', ['ref' => $this->sign('1', 'browse', PlexPaths::sectionAll('1'))])->body();
        $this->t->respond(401, '');
        $pages['failed'] = $this->get(self::BRW, 'server', ['server_id' => $this->server])->body();
        $this->t->respond(200, '{"MediaContainer":{"Directory":[{"key":"3","type":"artist","title":"Music"}]}}')
            ->respond(200, (string) file_get_contents(__DIR__.'/fixtures/plex/item-track-mp3.json'));
        $player = $this->call('MatineePlayController', 'play', ['ref' => $this->sign('3', 'media', '/library/metadata/3001')], [], false, 'GET');
        $this->assertSame(200, $player->code(), 'the player rendered');
        $pages['player'] = $player->body();
        $this->holdInflight('u'.$this->owner.'-', 4);
        $busy = $this->get(self::BRW, 'server', ['server_id' => $this->server]);
        $this->assertSame(503, $busy->code(), 'the busy page rendered');
        $pages['busy'] = $busy->body();
        return $pages;
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testTheFallbackLinksOnEveryMatineePageOnlyWithoutHarbor21(string $mode): void
    {
        $this->useHarborMode($mode);
        $link = '#<link rel="stylesheet" href="[^"]*'.preg_quote(self::FALLBACK, '#').'\?\d+"#';
        foreach ($this->pages() as $label => $body) {
            if ($mode === 'harbor') {
                $this->assertStringNotContainsString('matinee-fallback.css', $body, "$mode $label");
            } else {
                $this->assertSame(1, preg_match_all($link, $body), "$mode $label");
            }
            $this->assertStringNotContainsString('Assets/css/matinee.css', $body, "$mode $label");
        }
    }

    /** Routes a GET as the router would, then fires app.bootstrap (Harbor's module loader runs on it). */
    private function bootstrap(string $controller, string $action, string $plugin = 'Matinee'): void
    {
        unset($this->container['request'], $this->container['response']);
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, ['REQUEST_METHOD' => 'GET'],
            ['controller' => $controller, 'action' => $action, 'plugin' => $plugin], [], [], []);
        $this->container['response'] = new MatineeTestResponse($this->container);
        $this->container['router']->dispatch();
        $this->container['dispatcher']->dispatch(new Event(), 'app.bootstrap');
    }

    /** @return list<string> the css files hooked onto the layout, in order */
    private function css(): array
    {
        return array_map(static fn (array $l): string => $l['template'], $this->container['hook']->getListeners('template:layout:css'));
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testTheDashboardGetsNoMatineeCss(string $mode): void
    {
        $this->useHarborMode($mode);
        $this->bootstrap('DashboardController', 'show', '');
        $this->assertSame([], array_values(array_filter($this->css(), static fn (string $f): bool => str_contains($f, 'Matinee'))));
    }

    /**
     * [controller, action, with Harbor 2.1, with Harbor 2.0, routed plugin]. A Matinee controller name routed to core
     * (plugin '') or to another plugin is not a Matinee page.
     *
     * @return array<string, array{string, string, list<string>, list<string>, string}>
     */
    public static function kitModuleRoutes(): array
    {
        $routes = [];
        foreach ([
            [self::BRW, 'index', true], [self::BRW, 'server', true], [self::BRW, 'listing', true],
            ['MatineePlayController', 'play', true], ['MatineePlayController', 'PLAY', true],
            ['matineeplaycontroller', 'Play', true], [self::BRW, 'INDEX', true],
            [self::BRW, 'art', false], ['MatineePlayController', 'media', false], ['MatineePlayController', 'hlsStart', false],
            ['MatineePlayController', 'keepalive', false], ['MatineePlayController', 'hlsProxy', false],
            [self::BRW, 'play', false], ['MatineeServerController', 'index', false],
            ['MatineePlayController', 'play', false, ''], [self::BRW, 'listing', false, 'Other'],
        ] as $row) {
            [$controller, $action, $page] = $row;
            $plugin = $row[3] ?? 'Matinee';
            $routes[($plugin === '' ? 'core' : $plugin)." $controller::$action"] = [$controller, $action, $page ? ['media', 'nav'] : [], $page ? ['float', 'nav'] : [], $plugin];
        }
        return $routes;
    }

    /** @dataProvider kitModuleRoutes */
    #[DataProvider('kitModuleRoutes')]
    public function testKitModulesMatchTheTableWithHarbor21(string $controller, string $action, array $harbor, array $harbor20, string $plugin): void
    {
        $this->withHarbor();
        $this->bootstrap($controller, $action, $plugin);
        $this->assertSame($harbor, $this->kitModules($controller, $plugin));
        $this->assertSame($harbor === [] ? 0 : 1, count(array_filter($this->css(), static fn (string $f): bool => str_ends_with($f, '/kit-media.css'))));
    }

    /** @dataProvider kitModuleRoutes */
    #[DataProvider('kitModuleRoutes')]
    public function testKitModulesMatchTheTableWithHarbor20(string $controller, string $action, array $harbor, array $harbor20, string $plugin): void
    {
        $this->withHarbor20();
        $this->bootstrap($controller, $action, $plugin);
        $this->assertSame($harbor20, $this->kitModules($controller, $plugin));
        $this->assertSame([], array_values(array_filter($this->log->lines, static fn (string $l): bool => str_contains($l, 'unknown kit:modules'))));
        $this->assertSame([], array_values(array_filter($this->css(), static fn (string $f): bool => str_ends_with($f, '/kit-media.css'))));
    }

    /** What every kit:modules listener asks for on the routed request, as Harbor's loader merges them. */
    private function kitModules(string $controller, string $plugin): array
    {
        $requested = [];
        $this->container['hook']->merge('kit:modules', $requested, [$controller, $plugin === '' ? null : $plugin]);
        return $requested;
    }

    public function testKitModulesRequestSettingsOnlyForTheSettingsController(): void
    {
        $this->withHarbor();
        $this->bootstrap('MatineeAdminController', 'show');
        $this->assertCount(1, array_filter($this->css(), static fn (string $file): bool => str_ends_with($file, '/kit-settings.css')));

        foreach (['show', 'save', 'toggle'] as $action) {
            $this->bootstrap('MatineeAdminController', $action);
            $this->assertSame(['settings'], $this->kitModules('MatineeAdminController', 'Matinee'));
        }

        foreach ([
            ['MatineeServerController', 'index', 'Matinee'],
            ['DashboardController', 'show', ''],
            ['MatineeAdminController', 'show', 'Other'],
        ] as [$controller, $action, $plugin]) {
            $this->bootstrap($controller, $action, $plugin);
            $this->assertSame([], $this->kitModules($controller, $plugin));
        }
    }

    public function testAdminSettingsDoNotRequestAnUnknownModuleOnHarbor20(): void
    {
        $this->withHarbor20();
        $this->bootstrap('MatineeAdminController', 'show');
        $this->assertSame([], $this->kitModules('MatineeAdminController', 'Matinee'));
    }

    public function testWithoutHarborNoKitModuleLoads(): void
    {
        $this->withoutHarbor();
        $this->bootstrap('MatineeBrowseController', 'listing');
        $this->assertSame([], array_values(array_filter($this->css(), static fn (string $f): bool => str_contains($f, '/kit-'))));
    }

    // ── matinee-fallback.css ───────────────────────────────────────────────

    private static function fallbackCss(): string
    {
        return is_file(self::FALLBACK_FILE) ? (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(self::FALLBACK_FILE)) : '';
    }

    public function testTheFallbackIsSmallAndColourFree(): void
    {
        $css = self::fallbackCss();
        $this->assertNotSame('', trim($css));
        $this->assertLessThanOrEqual(1024, strlen($css));
        // Colour literals outside a var() fallback, and type, are left to core's theme.
        $bare = (string) preg_replace('#var\([^()]*(?:\([^()]*\)[^()]*)*\)#', '', $css);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch|oklab|lab|lch|hwb|color)\(/i', $bare);
        $this->assertDoesNotMatchRegularExpression('/(?:^|[;{\s])font(?:-[a-z]+)?\s*:/i', $css);
    }

    public function testTheFallbackStylesOnlyTheMediaLayout(): void
    {
        $css = self::fallbackCss();
        foreach (['[data-slot="media-grid"]', '[data-slot="media-card-art"]', '[data-slot="pager"]', '[data-slot="stage"] :is(video, audio)'] as $selector) {
            $this->assertStringContainsString($selector, $css, $selector);
        }
        $this->assertMatchesRegularExpression('#\[data-slot="stage"\] :is\(video, audio\)\s*\{[^}]*width:\s*100%#', $css);
        // A tall video fits the viewport; long titles wrap inside their card instead of widening the grid.
        $this->assertMatchesRegularExpression('#\[data-slot="stage"\] :is\(video, audio\)\s*\{[^}]*max-height:\s*80vh#', $css);
        $this->assertMatchesRegularExpression('#\[data-slot="media-card"\], \[data-slot="media-card-link"\]\s*\{[^}]*overflow-wrap:\s*anywhere#', $css);
        // Matinee's own fallback breadcrumbs (no Harbor) flow on one line; Harbor's never carry the class.
        $this->assertMatchesRegularExpression('#\.matinee-crumbs\s*\{[^}]*list-style:\s*none#', $css);
        foreach (['callout', 'empty', 'breadcrumbs'] as $kit) {
            $this->assertStringNotContainsString('data-slot="'.$kit.'"', $css, $kit);
        }
    }

    public function testTheOldStylesheetIsGone(): void
    {
        $this->assertFileDoesNotExist(__DIR__.'/../Assets/css/matinee.css');
    }
}
