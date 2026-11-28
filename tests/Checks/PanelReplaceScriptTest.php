<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestBlock;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * The panel script replaces the panel with the endpoint's answer after an ignore and keeps the folds the editor
 * opened. Runs tests/js/seo-checks-replace.test.js with Node on the `panel` markup this endpoint really answers
 * an ignore with, so the script is tested against that markup rather than a hand-written copy of it. Skipped
 * without Node, like PanelScriptBehaviourTest.
 */
class PanelReplaceScriptTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoCheckTestPage::class,
        SeoCheckTestBlock::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        SSViewer::config()->set('themes', ['restruct/silverstripe-seo:/tests/themes/seotest', '$default']);
        $config = SiteConfig::current_site_config();
        $config->Title = 'Example Site';
        $config->write();
    }

    public function testAnOpenFoldStaysOpenAfterAnIgnore(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node is not installed: the script behaviour test needs it');
        }
        $page = SeoCheckTestPage::create([
            'Title' => 'Courses',
            'URLSegment' => 'courses',
            'HideH1' => true,
            'Content' => '<p>Short text.</p>',
        ]);
        $page->write();
        $this->logInWithPermission('ADMIN');
        $response = $this->post(
            SeoCheckController::singleton()->Link('ignore'),
            ['ID' => $page->ID, 'Check' => 'h1-missing', 'Ignore' => 1],
            ['X-Requested-With' => 'XMLHttpRequest']
        );
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $panel = (string) (json_decode((string) $response->getBody(), true)['panel'] ?? '');
        $this->assertStringContainsString('data-seo-fold="passed"', $panel, 'control: the answer has the fold');

        $fixture = tempnam(sys_get_temp_dir(), 'seo-panel-');
        file_put_contents($fixture, $panel);
        try {
            $test = dirname(__DIR__) . '/js/seo-checks-replace.test.js';
            exec(escapeshellarg($node) . ' ' . escapeshellarg($test) . ' ' . escapeshellarg($fixture) . ' 2>&1', $output, $status);
        } finally {
            unlink($fixture);
        }
        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertContains('all passed', $output);
    }
}
