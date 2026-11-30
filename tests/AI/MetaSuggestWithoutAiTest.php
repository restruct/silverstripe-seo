<?php

namespace Restruct\Silverstripe\SEO\Tests\AI;

use Restruct\AI\Provider\AIContentAnalyzer;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;
use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use Restruct\Silverstripe\SEO\Forms\SeoMetaSuggestField;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage;
use SilverStripe\Dev\FunctionalTest;

/**
 * Without the optional restruct/silverstripe-ai: MetaSuggester's file loads without a fatal and defines nothing,
 * no button is added to the page, and the endpoint answers 404. Skipped where the AI module is installed;
 * {@see MetaSuggestEndpointTest} covers that case.
 */
class MetaSuggestWithoutAiTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoCheckTestPage::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (class_exists(AIContentAnalyzer::class)) {
            $this->markTestSkipped('restruct/silverstripe-ai is installed');
        }
    }

    private function page(): SeoCheckTestPage
    {
        $page = SeoCheckTestPage::create(['Title' => 'Courses', 'URLSegment' => 'courses', 'Content' => '<p>We teach pottery.</p>']);
        $page->write();
        return $page;
    }

    public function testTheSuggesterIsNotDefined(): void
    {
        # Loading the file is what class_exists() does; the guard at its top returns before the class
        $this->assertFalse(class_exists(MetaSuggester::class));
    }

    public function testThereIsNoButton(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $this->assertNull(SeoMetaSuggestField::forPage($page));
        $fields = $page->getCMSFields();
        # Control: the field it would sit under is there
        $this->assertNotNull($fields->dataFieldByName('MetaDescription'));
        foreach ($fields->flattenFields() as $field) {
            $this->assertNotInstanceOf(SeoMetaSuggestField::class, $field);
        }
    }

    public function testTheEndpointIs404(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->post(
            SeoCheckController::singleton()->Link('suggest'),
            ['ID' => $page->ID],
            ['X-Requested-With' => 'XMLHttpRequest']
        );
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('unavailable', json_decode((string) $response->getBody(), true)['error']);
    }
}
