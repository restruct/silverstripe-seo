<?php

namespace Restruct\Silverstripe\SEO\Tests;

use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\TreeDropdownField;

/**
 * The canonical page picker shows each page with its URL path, so pages with the same title (the case the
 * title-duplicate check sends editors here for) can be told apart; searching by title still works.
 */
class CanonicalPageTreeTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoTestPage::class,
    ];

    private function page(array $data): SeoTestPage
    {
        $page = SeoTestPage::create($data);
        $page->write();
        return $page;
    }

    private function field(SeoTestPage $page): TreeDropdownField
    {
        $field = $page->getCMSFields()->dataFieldByName('CanonicalPageID');
        $this->assertInstanceOf(TreeDropdownField::class, $field);
        # The tree is requested through the form
        Form::create(null, 'Form', FieldList::create($field), FieldList::create());
        return $field;
    }

    /**
     * @return array<int, array> Every node of the tree response, flattened
     */
    private function nodes(TreeDropdownField $field, array $vars = []): array
    {
        $this->logInWithPermission('ADMIN');
        $response = $field->tree(new HTTPRequest('GET', 'tree', array_merge(['format' => 'json'], $vars)));
        $data = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($data, (string) $response->getBody());
        $flat = [];
        $walk = function (array $node) use (&$walk, &$flat) {
            if (isset($node['id']) && $node['id']) {
                $flat[] = $node;
            }
            foreach ($node['children'] ?? [] as $child) {
                $walk($child);
            }
        };
        $walk($data);
        return $flat;
    }

    public function testEachPageShowsItsPath(): void
    {
        $courses = $this->page(['Title' => 'Courses', 'URLSegment' => 'courses']);
        $events = $this->page(['Title' => 'Events', 'URLSegment' => 'events']);
        $a = $this->page(['Title' => 'Pottery', 'URLSegment' => 'pottery', 'ParentID' => $courses->ID]);
        $b = $this->page(['Title' => 'Pottery', 'URLSegment' => 'pottery', 'ParentID' => $events->ID]);

        # The page's link without query string (no ?stage=Stage), as the CMS link picker would insert it
        $this->assertSame('Pottery (' . strtok($a->Link(), '?') . ')', $a->SeoCanonicalTreeTitle());
        $this->assertStringContainsString('courses/pottery', $a->SeoCanonicalTreeTitle());
        $this->assertNotSame($a->SeoCanonicalTreeTitle(), $b->SeoCanonicalTreeTitle(), 'same title, told apart');

        $field = $this->field($this->page(['Title' => 'Copy']));
        $this->assertSame('SeoCanonicalTreeTitle', $field->getTitleField());
        $nodes = $this->nodes($field, ['ID' => $courses->ID]);
        $titles = array_column($nodes, 'title');
        $this->assertContains($a->SeoCanonicalTreeTitle(), $titles);
        # The tree's own label shows the path too, escaped. An HTML label reaches the tree as {html: ...}, as
        # core's TreeTitle does (DBHTMLText::getSchemaValue())
        $tree = implode("\n", array_map(
            fn ($label) => is_array($label) ? (string) ($label['html'] ?? '') : (string) $label,
            array_column($nodes, 'treetitle')
        ));
        $this->assertStringContainsString('courses/pottery', $tree);
    }

    public function testThePathIsEscapedInTheTreeLabel(): void
    {
        $page = $this->page(['Title' => 'A <b>bold</b> page', 'URLSegment' => 'bold']);
        $this->assertStringNotContainsString('<b>', $page->SeoCanonicalTreeLabel());
        $this->assertStringContainsString('seo-tree-path', $page->SeoCanonicalTreeLabel());
    }

    public function testTheHomepageShowsTheSiteRoot(): void
    {
        $home = $this->page(['Title' => 'Home', 'URLSegment' => 'home']);
        $this->assertSame('Home (/)', $home->SeoCanonicalTreeTitle());
    }

    public function testSearchingByTitleStillFindsBoth(): void
    {
        $courses = $this->page(['Title' => 'Courses', 'URLSegment' => 'courses']);
        $events = $this->page(['Title' => 'Events', 'URLSegment' => 'events']);
        $a = $this->page(['Title' => 'Pottery', 'URLSegment' => 'pottery', 'ParentID' => $courses->ID]);
        $b = $this->page(['Title' => 'Pottery', 'URLSegment' => 'pottery', 'ParentID' => $events->ID]);

        $nodes = $this->nodes($this->field($this->page(['Title' => 'Copy'])), ['search' => 'Pottery']);
        $ids = array_map('intval', array_column($nodes, 'id'));
        $this->assertContains($a->ID, $ids);
        $this->assertContains($b->ID, $ids);
    }
}
