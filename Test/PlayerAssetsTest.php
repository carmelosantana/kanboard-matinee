<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/ControllerHarness.php';
require_once __DIR__.'/support/HarborFixture.php';

use KanboardTests\units\Base;
use Kanboard\Middleware\BootstrapMiddleware;
use Kanboard\Plugin\Matinee\Plugin;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * The player's CSP and assets (plan P3 Task 17; spec S10; C6a): only `matinee/play` widens the CSP with media-src and
 * worker-src (`'self' blob:`) and loads hls.js then player.js. script-src is never written.
 */
class PlayerAssetsTest extends Base
{
    use MatineeReleasesContainer;
    use MatineeHarborFixture;

    private const HLS = 'plugins/Matinee/Assets/vendor/hls.js/hls.min.js';
    private const PLAYER = 'plugins/Matinee/Assets/js/player.js';
    /** Core's default rules (ClassProvider), as a test run starts with them. */
    private const CORE = [
        'default-src' => "'self'",
        'style-src' => "'self' 'unsafe-inline'",
        'img-src' => '* data:',
    ];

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

    /** Routes a GET to $controller::$action as the router would, then fires app.bootstrap. */
    private function bootstrap(string $controller, string $action, string $plugin = 'Matinee'): MatineeTestResponse
    {
        unset($this->container['request'], $this->container['response']);
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, ['REQUEST_METHOD' => 'GET'],
            ['controller' => $controller, 'action' => $action, 'plugin' => $plugin], [], [], []);
        $this->container['response'] = $response = new MatineeTestResponse($this->container);
        $this->container['router']->dispatch();
        $this->container['dispatcher']->dispatch(new Event(), 'app.bootstrap');
        return $response;
    }

    /** @return list<string> the js files hooked onto the layout, in order */
    private function js(): array
    {
        return array_map(static fn (array $l): string => $l['template'], $this->container['hook']->getListeners('template:layout:js'));
    }

    public function testThePlayRouteAddsMediaAndWorkerSrcAndNothingElse(): void
    {
        $this->assertSame(self::CORE, $this->container['cspRules']);
        $this->bootstrap('MatineePlayController', 'play');
        $this->assertSame(self::CORE + ['media-src' => "'self' blob:", 'worker-src' => "'self' blob:"], $this->container['cspRules']);
        $this->assertArrayNotHasKey('script-src', $this->container['cspRules']);
    }

    public function testAPriorScriptSrcIsLeftAsItIs(): void
    {
        $seeded = self::CORE + ['script-src' => "'self'"];
        $this->container['cspRules'] = $seeded;
        $this->bootstrap('MatineePlayController', 'play');
        $this->assertSame("'self'", $this->container['cspRules']['script-src']);
        $this->assertSame($seeded + ['media-src' => "'self' blob:", 'worker-src' => "'self' blob:"], $this->container['cspRules']);
    }

    /** C6a: the listener runs before BootstrapMiddleware copies the rules into the response. */
    public function testTheSentHeaderCarriesBothDirectives(): void
    {
        $response = $this->bootstrap('MatineePlayController', 'play');
        (new \ReflectionMethod(BootstrapMiddleware::class, 'sendHeaders'))->invoke(new BootstrapMiddleware($this->container));
        $csp = $response->headers()['Content-Security-Policy'] ?? '';
        $this->assertStringContainsString("media-src 'self' blob:;", $csp);
        $this->assertStringContainsString("worker-src 'self' blob:;", $csp);
        $this->assertStringNotContainsString('script-src', $csp);
    }

    public function testThePlayRouteLoadsHlsJsThenThePlayer(): void
    {
        $this->bootstrap('MatineePlayController', 'play');
        $this->assertSame([self::HLS, self::PLAYER], $this->js());
    }

    /** The layout renders the hooked scripts as core does: hls.js first, both deferred, both with a src. */
    public function testTheLayoutRendersHlsJsThenThePlayerDeferred(): void
    {
        $this->bootstrap('MatineePlayController', 'play');
        $html = $this->container['helper']->hook->asset('js', 'template:layout:js');
        $this->assertSame(2, preg_match_all('#<script\b[^>]*></script>#', $html, $tags));
        $this->assertStringContainsString('hls.min.js?', $tags[0][0]);
        $this->assertStringContainsString('player.js?', $tags[0][1]);
        $this->assertLessThan(strpos($html, 'player.js?'), strpos($html, 'hls.min.js?'));
        foreach ($tags[0] as $tag) {
            $this->assertMatchesRegularExpression('#\sdefer[\s>]#', $tag);
            $this->assertMatchesRegularExpression('#\ssrc="[^"]+"#', $tag);
            $this->assertDoesNotMatchRegularExpression('#\sasync[\s>]#', $tag);
        }
    }

    public function testEveryOtherRouteIsUntouched(): void
    {
        foreach ([
            ['MatineeBrowseController', 'listing', 'Matinee'],
            ['MatineeBrowseController', 'index', 'Matinee'],
            ['MatineePlayController', 'media', 'Matinee'],
            ['MatineePlayController', 'hlsStart', 'Matinee'],
            ['DashboardController', 'show', ''],
            ['MatineeBrowseController', 'play', 'Matinee'],
            ['MatineePlayController', 'play', ''],
        ] as [$controller, $action, $plugin]) {
            $this->bootstrap($controller, $action, $plugin);
            $this->assertSame(self::CORE, $this->container['cspRules'], "$controller::$action");
            $this->assertSame([], $this->js(), "$controller::$action");
        }
    }

    /** m1: PHP dispatches methods and classes in any case, so the player route matches in any case too. */
    public function testThePlayRouteMatchesInAnyCaseAndOnlyOnThePlayController(): void
    {
        $widened = self::CORE + ['media-src' => "'self' blob:", 'worker-src' => "'self' blob:"];
        foreach ([
            ['MatineePlayController', 'PLAY', 'Matinee', $widened],
            ['MatineePlayController', 'Play', 'Matinee', $widened],
            ['MATINEEPLAYCONTROLLER', 'play', 'Matinee', $widened],
            ['matineeplaycontroller', 'pLaY', 'matinee', $widened],
            ['MatineeBrowseController', 'play', 'Matinee', self::CORE],
            ['MatineeBrowseController', 'PLAY', 'Matinee', self::CORE],
            ['MatineePlayController', 'playx', 'Matinee', self::CORE],
            ['MatineePlayController', 'PLAY', '', self::CORE],
        ] as [$controller, $action, $plugin, $expected]) {
            $this->container['cspRules'] = self::CORE;
            $before = count($this->js());
            $this->bootstrap($controller, $action, $plugin);
            $this->assertSame($expected, $this->container['cspRules'], "$plugin $controller::$action");
            $this->assertSame($expected === self::CORE ? 0 : 2, count($this->js()) - $before, "$plugin $controller::$action");
        }
    }

    // ── With Harbor loaded (plan "How assets load"): the kit changes none of this ─────────────────

    /** @return array<string, array{string}> */
    public static function harborLoadedModes(): array
    {
        return array_intersect_key(self::harborModes(), ['harbor20' => true, 'harbor' => true]);
    }

    /** @dataProvider harborLoadedModes */
    #[DataProvider('harborLoadedModes')]
    public function testWithHarborThePlayRouteStillAddsOnlyMediaAndWorkerSrc(string $mode): void
    {
        $this->useHarborMode($mode);
        $this->container['cspRules'] = self::CORE;
        $this->bootstrap('MatineePlayController', 'play');
        $this->assertSame(self::CORE + ['media-src' => "'self' blob:", 'worker-src' => "'self' blob:"], $this->container['cspRules']);
        $this->assertArrayNotHasKey('script-src', $this->container['cspRules']);
        // Among Matinee's own scripts only: hls.js, then the player. No order across plugins is asserted.
        $this->assertSame([self::HLS, self::PLAYER], array_values(array_filter($this->js(), static fn (string $f): bool => str_starts_with($f, 'plugins/Matinee/'))));
    }

    /** @dataProvider harborLoadedModes */
    #[DataProvider('harborLoadedModes')]
    public function testWithHarborTheBrowseRoutesKeepCoresRules(string $mode): void
    {
        $this->useHarborMode($mode);
        foreach (['index', 'server', 'listing', 'art'] as $action) {
            $this->container['cspRules'] = self::CORE;
            $this->bootstrap('MatineeBrowseController', $action);
            $this->assertSame(self::CORE, $this->container['cspRules'], $action);
            $this->assertSame([], array_values(array_filter($this->js(), static fn (string $f): bool => str_starts_with($f, 'plugins/Matinee/'))), $action);
        }
    }

    // ── player.js (Task 19; C2g, C6b, C6c): static checks, the plugin being buildless ─────────────────

    private static function playerJs(): string
    {
        $file = __DIR__.'/../Assets/js/player.js';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    public function testBothRegisteredAssetsExist(): void
    {
        foreach (Plugin::PLAYER_JS as $file) {
            $prefix = 'plugins/Matinee/';
            $this->assertStringStartsWith($prefix, $file);
            $this->assertFileExists(__DIR__.'/../'.substr($file, strlen($prefix)));
        }
    }

    public function testThePlayerUsesTheBeaconThePingTheKeepaliveAndTheBfcacheReload(): void
    {
        $js = self::playerJs();
        foreach (['sendBeacon', "'pagehide'", "'pageshow'", 'event.persisted', 'location.reload()', 'csrf_token',
            'setInterval', 'clearInterval', 'Hls.isSupported()', "canPlayType('application/vnd.apple.mpegurl')",
            'Hls.Events.ERROR', 'data.fatal', "credentials: 'same-origin'", 'response.status === 403', "attr('keepalive')",
            'textContent'] as $needle) {
            $this->assertStringContainsString($needle, $js, $needle);
        }
        $this->assertMatchesRegularExpression('#^\(function \(\) \{#m', $js, 'an IIFE');
    }

    public function testHlsJsIsTriedBeforeNativeHls(): void
    {
        $js = self::playerJs();
        $hls = strpos($js, 'Hls.isSupported()');
        $native = strpos($js, "canPlayType('application/vnd.apple.mpegurl')");
        $this->assertIsInt($hls);
        $this->assertIsInt($native);
        $this->assertLessThan($native, $hls);
    }

    public function testThePingIsEvery30SecondsAndTheKeepaliveEvery5Minutes(): void
    {
        $js = self::playerJs();
        $this->assertSame(2, preg_match_all('#setInterval\(#', $js));
        $this->assertMatchesRegularExpression("#setInterval\(function \(\) \{\s*post\(attr\('ping'\)[\s\S]*?\}, 30000\);#", $js);
        $this->assertMatchesRegularExpression("#setInterval\(function \(\) \{\s*post\(attr\('keepalive'\)[\s\S]*?\}, 300000\);#", $js);
    }

    /** It marks the stage with an attribute and leaves the rest to Harbor's kit: it never calls the kit or builds markup. */
    public function testThePlayerNeverReachesForTheKitOrMarkup(): void
    {
        $js = self::playerJs();
        $this->assertStringContainsString("closest('[data-slot=\"stage\"]')", $js);
        foreach (['Kit', 'innerHTML', 'eval', 'new Function'] as $bad) {
            $this->assertStringNotContainsString($bad, $js, $bad);
        }
    }

    public function testThePlayerNeverEvaluatesOrInjectsMarkup(): void
    {
        $js = self::playerJs();
        $this->assertNotSame('', $js);
        foreach (['eval(', 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'new Function'] as $bad) {
            $this->assertStringNotContainsString($bad, $js, $bad);
        }
    }
}
