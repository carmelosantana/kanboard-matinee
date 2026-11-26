<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/ControllerHarness.php';
require_once __DIR__.'/support/HarborFixture.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Matinee\Crypto\RefSigner;
use Kanboard\Plugin\Matinee\Crypto\Subkeys;
use Kanboard\Plugin\Matinee\Http\PlexPaths;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The listing writes Harbor 2.1's media markup contract (plan "The media markup contract"), frozen here as Harbor
 * freezes it: no data-slot outside the list, and the grid, card, art, title and pager present. The failure pages are
 * kit callouts: failed is an error, busy a warning (plan Q6).
 */
class MediaContractTest extends Base
{
    use MatineeControllerHarness;
    use MatineeHarborFixture;

    /** The frozen contract: the media slots, and their attribute values. */
    private const CONTRACT = ['media-grid', 'media-card', 'media-card-link', 'media-card-art', 'media-card-title',
        'media-card-meta', 'media-card-action', 'media-hero-art', 'media-hero-body', 'pager'];
    private const LAYOUTS = ['grid', 'strip'];
    private const RATIOS = ['square', 'poster'];

    private int $owner;
    private int $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMatinee();
        $now = time();
        $this->container->offsetUnset('matineeRefSigner');
        $this->container['matineeRefSigner'] = fn ($c): RefSigner => new RefSigner(Subkeys::refs($c['matineeKeyStore']->rootKey()), fn (): int => $now);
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

    private function listing(string $sectionTitle = 'Movies'): string
    {
        $this->t->respondJson(['MediaContainer' => ['Directory' => [['key' => '1', 'type' => 'movie', 'title' => $sectionTitle]]]]);
        $this->t->respond(200, (string) file_get_contents(__DIR__.'/fixtures/plex/children-section.json'));
        $ref = $this->container['matineeRefSigner']->sign($this->owner, $this->server, '1', 'browse', PlexPaths::sectionAll('1'), 3600);
        $r = $this->get('MatineeBrowseController', 'listing', ['ref' => $ref]);
        $this->assertSame(200, $r->code());
        return $r->body();
    }

    /** @return list<string> every media-… or pager data-slot in $html */
    private static function mediaSlots(string $html): array
    {
        preg_match_all('#data-slot="((?:media-[a-z-]*)|pager)"#', $html, $m);
        return array_values(array_unique($m[1]));
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testTheListingWritesOnlyTheFrozenContract(string $mode): void
    {
        $this->useHarborMode($mode);
        $body = $this->listing();
        $slots = self::mediaSlots($body);
        $this->assertSame([], array_values(array_diff($slots, self::CONTRACT)), 'slots outside the contract');
        foreach (['media-grid', 'media-card', 'media-card-link', 'media-card-art', 'media-card-title', 'media-card-meta', 'media-card-action', 'pager'] as $slot) {
            $this->assertContains($slot, $slots, $slot);
        }
        preg_match_all('#data-layout="([^"]*)"#', $body, $layouts);
        preg_match_all('#data-ratio="([^"]*)"#', $body, $ratios);
        $this->assertSame(['grid'], array_values(array_unique($layouts[1])));
        $this->assertSame(['square'], array_values(array_unique($ratios[1])));
        $this->assertSame([], array_diff($layouts[1], self::LAYOUTS));
        $this->assertSame([], array_diff($ratios[1], self::RATIOS));

        $this->assertMatchesRegularExpression('#<ul data-slot="media-grid" data-layout="grid" aria-label="Movies">#', $body);
        // Art: the 144 px poster through Matinee's art action, lazy, or an empty art span as the placeholder.
        $this->assertSame(2, preg_match_all('#<span data-slot="media-card-art"><img src="[^"]*action=art[^"]*size=144" alt="" loading="lazy" decoding="async"[^>]*></span>#', $body));
        $this->assertGreaterThanOrEqual(1, substr_count($body, '<span data-slot="media-card-art"></span>'));
        // An action is never inside the card's link.
        foreach (explode('<a data-slot="media-card-link"', $body) as $i => $part) {
            if ($i > 0) {
                $this->assertStringNotContainsString('media-card-action', substr($part, 0, (int) strpos($part, '</a>')));
            }
        }
        $this->assertMatchesRegularExpression('#<nav data-slot="pager" aria-label="Pagination">\s*<span>1–60 of 250</span>\s*<div>\s*<a href="[^"]*" rel="next">Next</a>\s*</div>\s*</nav>#', $body);
    }

    /**
     * One page: the pager shows its range alone, with no empty link row.
     *
     * @dataProvider harborModes
     */
    #[DataProvider('harborModes')]
    public function testASinglePageHasARangeAndNoLinks(string $mode): void
    {
        $this->useHarborMode($mode);
        $this->t->respondJson(['MediaContainer' => ['Directory' => [['key' => '1', 'type' => 'movie', 'title' => 'Movies']]]]);
        $this->t->respondJson(['MediaContainer' => ['totalSize' => 1, 'librarySectionID' => 1, 'Metadata' => [['ratingKey' => '1', 'type' => 'movie', 'title' => 'Only']]]]);
        $ref = $this->container['matineeRefSigner']->sign($this->owner, $this->server, '1', 'browse', PlexPaths::sectionAll('1'), 3600);
        $body = $this->get('MatineeBrowseController', 'listing', ['ref' => $ref])->body();
        $this->assertMatchesRegularExpression('#<nav data-slot="pager" aria-label="Pagination">\s*<span>1–1 of 1</span>\s*</nav>#', $body);
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testAnUntitledSectionIsLabelledLibrary(string $mode): void
    {
        $this->useHarborMode($mode);
        $this->assertStringContainsString('<ul data-slot="media-grid" data-layout="grid" aria-label="Library">', $this->listing(''));
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testFailedIsAnErrorCalloutAndBusyAWarning(string $mode): void
    {
        $this->useHarborMode($mode);
        $this->t->respond(401, '');
        $failed = $this->get('MatineeBrowseController', 'server', ['server_id' => $this->server])->body();
        $this->assertMatchesRegularExpression('#data-slot="callout" data-tone="error" role="alert">\s*<strong>Could not reach that server.</strong>#', $failed);
        $this->assertMatchesRegularExpression('#<h2><a href="[^"]*action=index[^"]*"[^>]*>Media</a></h2>#', $failed);
        $this->holdInflight('u'.$this->owner.'-', 4);
        $busy = $this->get('MatineeBrowseController', 'server', ['server_id' => $this->server])->body();
        $this->assertMatchesRegularExpression('#data-slot="callout" data-tone="warning" role="status">\s*<strong>This server is busy right now. Try again in a minute.</strong>#', $busy);
        foreach ([$failed, $busy] as $body) {
            $this->assertSame($mode === 'core' ? 1 : 0, preg_match('#<div class="alert[^"]*" data-slot="callout"#', $body));
        }
    }
}
