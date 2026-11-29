<?php
require_once 'tests/units/Base.php';
require_once __DIR__.'/support/ControllerHarness.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Matinee\Model\Settings;

class SettingsContractTest extends Base
{
    use MatineeControllerHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMatinee();
    }

    protected function tearDown(): void
    {
        $this->cleanKeyDir();
        parent::tearDown();
        $this->releaseContainer();
    }

    public function testAdminSettingsRendersTheSettingsContract(): void
    {
        $owner = $this->user('olive');
        $this->server($owner);
        $this->loginAs(1);
        $this->container['configModel']->save([
            Settings::CONNECT_POLICY => Settings::POLICY_ADMINS,
            Settings::ATTEMPT_LIMIT_KEY => '12',
            Settings::MAX_SERVERS_KEY => '3',
            Settings::STREAM_CAP_SERVER_KEY => '5',
            Settings::STREAM_CAP_USER_KEY => '4',
            Settings::STREAM_CAP_GLOBAL_KEY => '10',
            Settings::INFLIGHT_GLOBAL_KEY => '16',
            Settings::PRIVATE_TARGETS => '192.168.1.10:32400',
            Settings::ALLOWED_HOSTS => 'plex.example.test',
        ]);
        $this->container['memoryCache']->flush();

        $html = $this->get('MatineeAdminController', 'show')->body();
        $this->assertSettingsContract($html, 'split', '#config-section .sidebar-content');

        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $page = $document->querySelector('#config-section .sidebar-content [data-slot="settings-page"]');
        $this->assertCount(9, $page->querySelectorAll('form[data-settings-form] [data-slot="setting"]'));
        $this->assertCount(2, $page->querySelectorAll('[data-kind="list"][data-width="full"] [data-slot="list-editor"] textarea'));
        $this->assertNotNull($page->querySelector('[data-part="with-unit"] #form-matinee_attempt_limit'));
        $this->assertNotNull($page->querySelector('[data-slot="fact-list"] [data-part="source"]'));

        $record = $page->querySelector('[data-slot="settings-section"][data-own-actions] [data-slot="record-list"] [data-part="record"]');
        $this->assertNotNull($record);
        $this->assertSame('Living room', trim($record->querySelector('[data-part="title"]')->textContent));
        $toggle = $record->querySelector('[data-part="actions"] form[method="post"][data-kind="toggle"]');
        $this->assertNotNull($toggle);
        $this->assertNull($toggle->closest('form[data-settings-form]'));
        $this->assertNotNull($toggle->querySelector('input[name="csrf_token"]'));
        $this->assertSame('0', $toggle->querySelector('input[name="enabled"]')->getAttribute('value'));
    }

    private function assertSettingsContract(string $html, string $layout, string $contentSelector): void
    {
        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $content = $document->querySelector($contentSelector);
        $this->assertNotNull($content);
        $pages = $content->querySelectorAll('[data-slot="settings-page"]');
        $this->assertCount(1, $pages);
        $page = $pages->item(0);
        $this->assertContains($layout, ['split', 'indexed']);
        $this->assertSame($layout, $page->getAttribute('data-layout'));

        $forms = $content->querySelectorAll('form[data-settings-form]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertTrue($page->contains($form));
        $bars = $content->querySelectorAll('[data-slot="save-bar"]');
        $this->assertCount(1, $bars);
        $bar = $bars->item(0);
        $this->assertTrue($form->contains($bar));
        $this->assertTrue($bar->classList->contains('form-actions'));
        $submit = $bar->querySelector('button[type="submit"]');
        $this->assertNotNull($submit);
        $this->assertSame('Save', trim($submit->textContent));

        $settings = $page->querySelectorAll('[data-slot="setting"]');
        $this->assertGreaterThan(0, $settings->length);
        foreach ($settings as $setting) {
            $description = $setting->querySelector('[data-part="desc"].form-help');
            $this->assertNotNull($description);
            $this->assertNotSame('', trim($description->textContent));
            $width = $setting->getAttribute('data-width');
            $widthOptional = in_array($setting->getAttribute('data-kind'), ['toggle', 'action', 'readonly'], true);
            if (!$widthOptional || $setting->hasAttribute('data-width')) {
                $this->assertContains($width, ['xs', 'sm', 'md', 'lg', 'full']);
            }
        }

        foreach ($content->querySelectorAll('label[for]') as $label) {
            $id = $label->getAttribute('for');
            $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
        }
        $this->assertCount(0, $content->querySelectorAll('[style]'));
    }
}
