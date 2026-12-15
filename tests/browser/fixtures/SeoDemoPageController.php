<?php

namespace Restruct\SeoBrowser;

use SilverStripe\CMS\Controllers\ContentController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Convert;

/**
 * BROWSER-TEST FIXTURE ONLY - controller of SeoDemoPage. Renders a plain page of its own (the
 * scratch host has no theme): the head through $MetaTags, so the module's title, description,
 * canonical, Open Graph and structured data are in it, then a header with the menu, the page's
 * title and content in <main>, and a footer. The SEO checks read <main> as the content area.
 *
 * @extends ContentController<SeoDemoPage>
 */
class SeoDemoPageController extends ContentController
{
    public function index()
    {
        /** @var SeoDemoPage $page */
        $page = $this->data();
        $config = $this->SiteConfig();

        $menu = '';
        foreach (SiteTree::get()->filter(['ParentID' => 0, 'ShowInMenus' => 1])->sort('Sort') as $item) {
            $menu .= sprintf('<a href="%s">%s</a> ', Convert::raw2att($item->Link()), Convert::raw2xml($item->MenuTitle));
        }

        $meta = $page->MetaTags();
        $siteName = Convert::raw2xml($config->Title);
        $title = Convert::raw2xml($page->Title);
        # Shortcodes (page links) are parsed by the field's template rendering.
        $content = $page->dbObject('Content')->forTemplate();

        return <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
$meta
</head>
<body>
<header><strong>$siteName</strong> <nav>$menu</nav></header>
<main><h1>$title</h1>
$content
</main>
<footer>$siteName</footer>
</body></html>
HTML;
    }
}
