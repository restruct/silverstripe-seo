<?php

namespace Restruct\Silverstripe\SEO\Tests\Stub\Checks;

/**
 * A project's check that explains itself to editors (about()), with a threshold of its own and a docsUrl() set
 * in config, so a test can try any link.
 */
class SeoExplainedTestCheck extends SeoCustomTestCheck
{
    private static string $id = 'custom-explained';

    private static string $severity = self::PROBLEM;

    private static string $priority = self::HIGH;

    /**
     * A threshold, as a project's check would declare one.
     */
    private static int $max_drafts = 3;

    /**
     * What docsUrl() returns; '' for none.
     */
    private static string $docs_link = '';

    public function about(): string
    {
        return _t(__CLASS__ . '.About', 'Checks that the title does not still say "Draft" & the like.');
    }

    public function docsUrl(): string
    {
        return (string) static::config()->get('docs_link');
    }
}
