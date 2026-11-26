<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/HarborFixture.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Matinee\Plugin;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * matineeKit's components (plan Task 6): with any Harbor they are Harbor's kit; without one, Matinee's fallback
 * partials with the same data-slot, data-tone, aria-* and role, callouts carrying core's alert classes. Labels and
 * titles are passed raw and escaped once; hrefs are route arrays or local paths, anything else is dropped.
 */
class MatineeKitHelperTest extends Base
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

    private function kit(): \Kanboard\Plugin\Matinee\Helper\MatineeKitHelper
    {
        return $this->container['helper']->matineeKit;
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testBreadcrumbsLinkTheTrailAndEscapeTheCurrentPageOnce(string $mode): void
    {
        $this->useHarborMode($mode);
        $html = $this->kit()->breadcrumbs([
            ['label' => 'Media', 'href' => ['MatineeBrowseController', 'index', 'plugin' => 'Matinee']],
            ['label' => 'Living "room"', 'href' => 'javascript:alert(1)'],
            ['label' => '<img src=x onerror=alert(1)>'],
        ]);
        $this->assertMatchesRegularExpression('#<nav data-slot="breadcrumbs" aria-label="Breadcrumb">#', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*controller=MatineeBrowseController&amp;action=index&amp;plugin=Matinee"[^>]*>Media</a>#', $html);
        $this->assertSame(1, substr_count($html, '<a '), 'the javascript: href is dropped');
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('<span>Living &quot;room&quot;</span>', $html);
        $this->assertStringContainsString('<span aria-current="page">&lt;img src=x onerror=alert(1)&gt;</span>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('&amp;lt;', $html, 'escaped once');
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testBreadcrumbsKeepALocalPath(string $mode): void
    {
        $this->useHarborMode($mode);
        $html = $this->kit()->breadcrumbs([['label' => 'Up', 'href' => '/matinee/browse'], ['label' => 'Here']]);
        $this->assertStringContainsString('<a href="/matinee/browse">Up</a>', $html);
        $this->assertSame('', $this->kit()->breadcrumbs([]));
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testCalloutsCarryToneRoleAndCoreAlertClassesOnlyWithoutHarbor(string $mode): void
    {
        $this->useHarborMode($mode);
        $error = $this->kit()->callout('<b>Could not</b> reach that server.', '', 'error');
        $this->assertMatchesRegularExpression('#<div [^>]*data-slot="callout" data-tone="error" role="alert"#', $error);
        $this->assertStringContainsString('&lt;b&gt;Could not&lt;/b&gt; reach that server.', $error);
        $this->assertStringNotContainsString('<b>', $error);

        $warning = $this->kit()->callout('This server is busy right now.', '', 'warning');
        $this->assertMatchesRegularExpression('#<div [^>]*data-slot="callout" data-tone="warning" role="status"#', $warning);
        if ($mode === 'core') {
            $this->assertStringContainsString('<div class="alert alert-error" data-slot="callout"', $error);
            $this->assertStringContainsString('<div class="alert" data-slot="callout"', $warning);
            $this->assertStringContainsString('<div class="alert alert-info" data-slot="callout"', $this->kit()->callout('Note', '', 'info'));
        } else {
            $this->assertStringNotContainsString('alert', str_replace('role="alert"', '', $error));
            $this->assertStringNotContainsString('class="alert', $warning);
        }
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testEmptyRendersItsTitleEscapedAndATrustedAction(string $mode): void
    {
        $this->useHarborMode($mode);
        $html = $this->kit()->empty('Nothing <i>to</i> show here.', '', fn (): string => '<a href="/matinee/browse?start=0">Back to the first page</a>');
        $this->assertStringContainsString('data-slot="empty"', $html);
        $this->assertStringContainsString('Nothing &lt;i&gt;to&lt;/i&gt; show here.', $html);
        $this->assertStringContainsString('<a href="/matinee/browse?start=0">Back to the first page</a>', $html);
        $this->assertStringNotContainsString('data-slot="empty-action"', $this->kit()->empty('Nothing to show here.', ''));
    }

    /** @dataProvider harborModes */
    #[DataProvider('harborModes')]
    public function testStageHoldsItsTrustedContent(string $mode): void
    {
        $this->useHarborMode($mode);
        $html = $this->kit()->stage('<video class="matinee-player"></video>');
        $this->assertMatchesRegularExpression('#^<div data-slot="stage"[^>]*>\s*<video class="matinee-player"></video>\s*</div>$#', trim($html));
    }

    /**
     * Which partial renders: Harbor's kit whenever any Harbor is loaded (its folding breadcrumbs, its focusable stage,
     * its empty state with a body paragraph even when the body is empty), Matinee's fallback otherwise.
     *
     * @dataProvider harborModes
     */
    #[DataProvider('harborModes')]
    public function testAnyHarborRendersItsOwnPartialsAndNoHarborTheFallback(string $mode): void
    {
        $this->useHarborMode($mode);
        $kit = $mode !== 'core';
        $crumbs = $this->kit()->breadcrumbs([['label' => 'Media', 'href' => '/m'], ['label' => 'Server', 'href' => '/s'], ['label' => 'Movies']]);
        $stage = $this->kit()->stage('<audio></audio>');
        $empty = (string) preg_replace('#>\s+<#', '><', $this->kit()->empty('Nothing to show here.', ''));
        if ($kit) {
            $this->assertStringContainsString('<ol tabindex="-1">', $crumbs);
            $this->assertStringContainsString('data-breadcrumb-toggle', $crumbs);
            $this->assertStringNotContainsString('matinee-crumbs', $crumbs);
            $this->assertMatchesRegularExpression('#^<div data-slot="stage" data-state="active" tabindex="0">#', trim($stage));
            $this->assertStringContainsString('<h3>Nothing to show here.</h3><p></p></div>', $empty);
        } else {
            $this->assertStringContainsString('<ol class="matinee-crumbs">', $crumbs);
            $this->assertStringNotContainsString('data-breadcrumb-toggle', $crumbs);
            $this->assertMatchesRegularExpression('#^<div data-slot="stage">#', trim($stage));
            $this->assertStringNotContainsString('tabindex', $stage);
            $this->assertSame('<div data-slot="empty"><h3>Nothing to show here.</h3></div>', trim($empty));
        }
    }

    public function testNoFallbackPartialCarriesScriptStyleOrAnInlineHandler(): void
    {
        $files = glob(__DIR__.'/../Template/fallback/*.php');
        $this->assertSame(['breadcrumbs.php', 'callout.php', 'empty.php', 'stage.php'], array_map('basename', $files));
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('#<script|\sstyle\s*=|\son[a-z]+\s*=#i', (string) file_get_contents($file), basename($file));
        }
    }
}
