<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use SilverStripe\Dev\SapphireTest;

/**
 * Runs tests/js/seo-tabs.test.js, the sub-tab hash script's behaviour against a stub of jQuery, entwine and a
 * tiny DOM, with Node when it is installed (CI's runners have it); skipped otherwise.
 */
class TabHashScriptBehaviourTest extends SapphireTest
{
    public function testTheHashScriptOpensTheOuterTab(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node is not installed: the script behaviour test needs it');
        }
        $test = dirname(__DIR__) . '/js/seo-tabs.test.js';
        $this->assertFileExists($test);
        exec(escapeshellarg($node) . ' ' . escapeshellarg($test) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertContains('all passed', $output);
    }
}
