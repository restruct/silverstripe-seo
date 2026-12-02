<?php

namespace Restruct\Silverstripe\SEO\Tests\AI;

use Psr\SimpleCache\CacheInterface;
use Restruct\AI\Exception\AIBudgetExceededException;
use Restruct\AI\Exception\AIConfigurationException;
use Restruct\AI\Exception\AIDisabledException;
use Restruct\AI\Exception\AIProviderException;
use Restruct\AI\Exception\AIResponseException;
use Restruct\AI\Provider\AIContentAnalyzer;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;
use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use Restruct\Silverstripe\SEO\Forms\SeoMetaSuggestField;
use Restruct\Silverstripe\SEO\Tests\Stub\AI\FakeMetaSuggester;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestBlock;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use SilverStripe\Security\SecurityToken;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * The CMS endpoint behind "Suggest title and description" (`admin/seo-checks/suggest`) and the button itself, with
 * a fake provider: the guards (method, token, CMS access, canEdit), the limit per member, how a failed AI call
 * reaches the editor, and that the answer holds only the suggestions. Needs the optional restruct/silverstripe-ai;
 * {@see MetaSuggestWithoutAiTest} covers a site without it.
 */
class MetaSuggestEndpointTest extends FunctionalTest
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
        if (!class_exists(AIContentAnalyzer::class)) {
            $this->markTestSkipped('restruct/silverstripe-ai is not installed');
        }
        FakeMetaSuggester::reset();
        FakeMetaSuggester::$response = '{"titles": ["Pottery courses", "Painting courses", "Art classes"], '
            . '"descriptions": ["Evening courses in pottery.", "Learn to paint.", "Art for everyone."]}';
        Injector::inst()->registerService(FakeMetaSuggester::create(), MetaSuggester::class);
        Injector::inst()->get(CacheInterface::class . '.SeoMetaSuggestLimit')->clear();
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

    private function page(): SeoCheckTestPage
    {
        $page = SeoCheckTestPage::create(['Title' => 'Courses', 'URLSegment' => 'courses', 'Content' => '<p>We teach pottery.</p>']);
        $page->write();
        SeoCheckTestBlock::create([
            'PageID' => $page->ID,
            'Title' => 'Block',
            'Content' => '<p>A marker sentence that only the rendered page contains.</p>',
        ])->write();
        return $page;
    }

    private function postAjax(array $data): HTTPResponse
    {
        return $this->post(
            SeoCheckController::singleton()->Link('suggest'),
            $data,
            ['X-Requested-With' => 'XMLHttpRequest']
        );
    }

    private function body(HTTPResponse $response): array
    {
        return (array) json_decode((string) $response->getBody(), true);
    }

    public function testAnEditorGetsTheSuggestions(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->postAjax(['ID' => $page->ID]);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringContainsString('application/json', (string) $response->getHeader('Content-Type'));
        $data = $this->body($response);
        $this->assertSame(['Pottery courses', 'Painting courses', 'Art classes'], $data['titles']);
        $this->assertCount(3, $data['descriptions']);
        $this->assertArrayNotHasKey('message', $data);
        # The page text went to the provider, and never comes back
        $this->assertStringContainsString('A marker sentence', FakeMetaSuggester::$calls[0]['prompt']);
        $this->assertStringNotContainsString('A marker sentence', (string) $response->getBody());
        $this->assertStringNotContainsString('<html', (string) $response->getBody());
    }

    public function testGetIsRefused(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->get(SeoCheckController::singleton()->Link('suggest') . '?ID=' . $page->ID);
        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame([], FakeMetaSuggester::$calls);
    }

    public function testAMissingCsrfTokenIsRefused(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        SecurityToken::enable();
        $this->assertSame(400, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        $this->assertSame([], FakeMetaSuggester::$calls);

        # Control: the same request with the token is accepted
        $response = $this->postAjax([
            'ID' => $page->ID,
            SecurityToken::inst()->getName() => SecurityToken::inst()->getValue(),
        ]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testAMemberWithoutCmsAccessGets403(): void
    {
        $page = $this->page();
        $this->assertSame(403, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        $this->logInWithPermission('SOME_OTHER_PERMISSION');
        $this->assertSame(403, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        $this->assertSame([], FakeMetaSuggester::$calls);
    }

    public function testACmsUserWhoCannotEditThePageGets403(): void
    {
        $page = $this->page();
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertFalse($page->canEdit());
        $this->assertSame(403, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        $this->assertSame([], FakeMetaSuggester::$calls);
    }

    public function testAnUnknownPageIs404(): void
    {
        $this->logInWithPermission('ADMIN');
        $this->assertSame(404, $this->postAjax(['ID' => 987654])->getStatusCode());
    }

    public function testRequestsAreLimitedPerMember(): void
    {
        SeoCheckController::config()->set('suggest_rate_limit', 2);
        SeoCheckController::config()->set('suggest_rate_window', 60);
        DBDatetime::set_mock_now('2026-11-30 10:00:00');
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $this->assertSame(200, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        $this->assertSame(200, $this->postAjax(['ID' => $page->ID])->getStatusCode());

        $response = $this->postAjax(['ID' => $page->ID]);
        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('rate_limited', $this->body($response)['error']);
        $this->assertSame('60', (string) $response->getHeader('Retry-After'));
        $this->assertCount(2, FakeMetaSuggester::$calls, 'the third request never reached the provider');

        # Another member has a limit of their own
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertSame(200, $this->postAjax(['ID' => $page->ID])->getStatusCode());

        # A minute later the first member may ask again
        $this->logInWithPermission('ADMIN');
        DBDatetime::set_mock_now('2026-11-30 10:01:01');
        $this->assertSame(200, $this->postAjax(['ID' => $page->ID])->getStatusCode());
        DBDatetime::clear_mock_now();
    }

    public function testAFailedAiCallGivesAClearMessage(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $cases = [
            [new AIBudgetExceededException('internal detail 1'), 503, 'budget', 'monthly budget'],
            [new AIDisabledException('internal detail 2'), 503, 'disabled', 'switched off'],
            [new AIConfigurationException('internal detail 3'), 503, 'configuration', 'not set up correctly'],
            [new AIProviderException('internal detail 4'), 502, 'provider', 'could not be reached'],
            [new AIResponseException('internal detail 5'), 502, 'response', 'could not be used'],
        ];
        foreach ($cases as [$exception, $status, $code, $text]) {
            FakeMetaSuggester::$throw = $exception;
            $response = $this->postAjax(['ID' => $page->ID]);
            $this->assertSame($status, $response->getStatusCode(), $code);
            $data = $this->body($response);
            $this->assertSame($code, $data['error']);
            $this->assertStringContainsString($text, $data['message']);
            # The provider's own message stays in the log
            $this->assertStringNotContainsString($exception->getMessage(), (string) $response->getBody());
        }
    }

    public function testTheMessagesAreTranslated(): void
    {
        $page = $this->page();
        # The CMS answers in the member's own language
        $member = Member::get()->byID($this->logInWithPermission('ADMIN'));
        $member->Locale = 'nl_NL';
        $member->write();
        FakeMetaSuggester::$throw = new AIBudgetExceededException('cap');
        $response = $this->postAjax(['ID' => $page->ID]);
        $this->assertStringContainsString('maandbudget', $this->body($response)['message']);
    }

    public function testAnUnusableAnswerIsNoSuggestionsNotAnError(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        FakeMetaSuggester::$response = '{"titles": ["cut off mid';
        $response = $this->postAjax(['ID' => $page->ID]);
        $this->assertSame(200, $response->getStatusCode());
        $data = $this->body($response);
        $this->assertSame([], $data['titles']);
        $this->assertSame([], $data['descriptions']);
        $this->assertStringContainsString('No suggestions', $data['message']);
    }

    public function testAPageWithoutTextIs422WithoutACall(): void
    {
        $page = SeoCheckTestPage::create(['Title' => 'Empty', 'URLSegment' => 'empty', 'HideH1' => true, 'Content' => '']);
        $page->write();
        $this->logInWithPermission('ADMIN');
        $response = $this->postAjax(['ID' => $page->ID]);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('no_content', $this->body($response)['error']);
        $this->assertSame([], FakeMetaSuggester::$calls);
    }

    # --- The button -------------------------------------------------------------------------------------------

    private function suggestField(SeoCheckTestPage $page): ?SeoMetaSuggestField
    {
        foreach ($page->getCMSFields()->flattenFields() as $candidate) {
            if ($candidate instanceof SeoMetaSuggestField) {
                return $candidate;
            }
        }
        return null;
    }

    public function testTheButtonIsRightUnderTheMetaDescription(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $field = $this->suggestField($page);
        $this->assertNotNull($field);
        $names = array_map(fn ($f) => $f->getName(), $field->getContainerFieldList()->toArray());
        $at = array_search('SeoMetaSuggest', $names, true);
        $this->assertSame('MetaDescription', $names[$at - 1]);

        $html = (string) $field->Field();
        $this->assertStringContainsString('seo-suggest__button', $html);
        $this->assertStringContainsString('Suggest title and description', $html);
        $this->assertStringContainsString('data-seo-targets="title description"', $html);
        # The button's label while the request runs, translated here for the script
        $this->assertStringContainsString('data-msg-busy="Making suggestions..."', $html);
        $this->assertStringContainsString(SeoCheckController::singleton()->Link('suggest'), $html);
        $this->assertStringNotContainsString('disabled', $html);
    }

    public function testNoButtonForAMemberWhoCannotEdit(): void
    {
        $page = $this->page();
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertNull(SeoMetaSuggestField::forPage($page));
    }

    public function testNoButtonBeforeTheFirstSave(): void
    {
        $this->logInWithPermission('ADMIN');
        $this->assertNull(SeoMetaSuggestField::forPage(SeoCheckTestPage::create(['Title' => 'New'])));
    }

    public function testOnlyTheFieldsAnEditorCanChangeAreOffered(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        SeoCheckTestPage::config()->set('seo_readonly_fields', ['MetaDescription']);
        $this->assertSame(['title'], SeoMetaSuggestField::targetsFor($page));
        $this->assertStringContainsString('Suggest a title', (string) SeoMetaSuggestField::forPage($page)->Field());

        SeoCheckTestPage::config()->set('seo_readonly_fields', ['MetaTitle', 'MetaDescription']);
        $this->assertSame([], SeoMetaSuggestField::targetsFor($page));
        $this->assertNull(SeoMetaSuggestField::forPage($page));
    }

    public function testWithAiOffAdminsSeeWhyAndOthersSeeNothing(): void
    {
        $page = $this->page();
        FakeMetaSuggester::$aiEnabled = false;
        $this->logInWithPermission('ADMIN');
        $html = (string) SeoMetaSuggestField::forPage($page)->Field();
        $this->assertStringContainsString('disabled="disabled"', $html);
        $this->assertStringContainsString('AI is switched off on this site.', $html);

        FakeMetaSuggester::$aiEnabled = true;
        FakeMetaSuggester::$hasKey = false;
        $html = (string) SeoMetaSuggestField::forPage($page)->Field();
        $this->assertStringContainsString('No API key is set', $html);

        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertTrue($page->canEdit());
        $this->assertNull(SeoMetaSuggestField::forPage($page));
    }
}
