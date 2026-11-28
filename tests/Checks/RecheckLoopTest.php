<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use Restruct\Silverstripe\SEO\Forms\SeoChecksField;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestBlock;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\SecurityToken;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * A page whose draft render fails stays stale (the cause may be gone next time), so the panel the recheck
 * endpoint returned said data-seo-stale="1" again, and the script re-checked it again, about three times a
 * second while the form was open. The panel now asks for an automatic re-check only when it comes with the
 * edit form; a panel from the endpoint never does, and a failed render stays shown with the Re-check button.
 */
class RecheckLoopTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoCheckTestPage::class,
        SeoCheckTestBlock::class,
    ];

    private bool $tokenWasEnabled;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokenWasEnabled = SecurityToken::is_enabled();
        SSViewer::config()->set('themes', ['restruct/silverstripe-seo:/tests/themes/seotest', '$default']);
        $config = SiteConfig::current_site_config();
        $config->Title = 'Example Site';
        $config->write();
    }

    protected function tearDown(): void
    {
        $this->tokenWasEnabled ? SecurityToken::enable() : SecurityToken::disable();
        parent::tearDown();
    }

    private function failingPage(): SeoCheckTestPage
    {
        # Answers with a redirect: the render fails, and the result is stored with RenderFailed
        $page = SeoCheckTestPage::create(['Title' => 'Moved', 'URLSegment' => 'moved', 'RedirectTo' => '/somewhere-else/']);
        $page->write();
        return $page;
    }

    private function panelFromEndpoint(string $action, array $data): string
    {
        $response = $this->post(
            SeoCheckController::singleton()->Link($action),
            $data,
            ['X-Requested-With' => 'XMLHttpRequest']
        );
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        return (string) json_decode((string) $response->getBody(), true)['panel'];
    }

    public function testARecheckOfAPageThatDoesNotRenderIsNotMarkedForAnotherAutomaticRecheck(): void
    {
        $page = $this->failingPage();
        $this->logInWithPermission('ADMIN');
        $panel = $this->panelFromEndpoint('recheck', ['ID' => $page->ID]);

        $this->assertStringContainsString('The page does not render', $panel, 'the failure is shown');
        # Still stale: the next form load checks it again
        $this->assertStringContainsString('data-seo-stale="1"', $panel);
        $this->assertStringContainsString('data-seo-auto-recheck="0"', $panel);
        $this->assertStringContainsString('seo-checks__recheck', $panel, 'the Re-check button stays');
    }

    public function testAnIgnoreAnswerIsNotMarkedForAnAutomaticRecheckEither(): void
    {
        $page = $this->failingPage();
        $this->logInWithPermission('ADMIN');
        $this->panelFromEndpoint('recheck', ['ID' => $page->ID]);
        $panel = $this->panelFromEndpoint('ignore', ['ID' => $page->ID, 'Check' => 'h1-missing', 'Ignore' => 1]);
        $this->assertStringContainsString('data-seo-auto-recheck="0"', $panel);
    }

    public function testTheFormsPanelStillAsksForOneAutomaticRecheck(): void
    {
        $page = $this->failingPage();
        $this->logInWithPermission('ADMIN');
        $this->panelFromEndpoint('recheck', ['ID' => $page->ID]);

        $field = $page->getCMSFields()->flattenFields()->fieldByName('SeoChecks');
        $this->assertInstanceOf(SeoChecksField::class, $field);
        $html = (string) $field->FieldHolder();
        $this->assertStringContainsString('data-seo-stale="1"', $html);
        $this->assertStringContainsString('data-seo-auto-recheck="1"', $html);
    }

    public function testAFreshResultIsNeverMarked(): void
    {
        $page = SeoCheckTestPage::create(['Title' => 'Fine', 'URLSegment' => 'fine']);
        $page->write();
        $this->logInWithPermission('ADMIN');
        $panel = $this->panelFromEndpoint('recheck', ['ID' => $page->ID]);
        $this->assertStringContainsString('data-seo-auto-recheck="0"', $panel);
    }

    public function testTheScriptReadsTheMarkerAndGuardsPerPage(): void
    {
        # Static: the script decides on data-seo-auto-recheck, not on data-seo-stale, and keeps a per-page flag
        # on the edit form. Its behaviour is run in tests/js/seo-checks.test.js (PanelScriptBehaviourTest)
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/client/dist/js/seo-checks.js');
        $this->assertStringContainsString("'data-seo-auto-recheck'", $js);
        $this->assertStringNotContainsString("attr('data-seo-stale')) === '1'", $js);
        $this->assertStringContainsString('seoAutoRechecked', $js);
    }
}
