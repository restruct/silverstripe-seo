<?php

namespace Restruct\Silverstripe\SEO\Tests\AI;

use SilverStripe\Dev\SapphireTest;

/**
 * Runs tests/js/seo-suggest.test.js, the AI suggestion rules of the panel script against a stub of jQuery and
 * entwine, with Node when it is installed (CI's runners have it); skipped otherwise. Pure script logic, so it runs
 * with and without the AI module.
 */
class SuggestScriptBehaviourTest extends SapphireTest
{
    public function testTheSuggestionScriptBehaves(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node is not installed: the script behaviour test needs it');
        }
        $test = dirname(__DIR__) . '/js/seo-suggest.test.js';
        $this->assertFileExists($test);
        exec(escapeshellarg($node) . ' ' . escapeshellarg($test) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertContains('all passed', $output);
    }
}
