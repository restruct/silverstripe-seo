<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use SilverStripe\Dev\SapphireTest;

/**
 * Runs tests/js/seo-checks.test.js, the panel script's own behaviour against a stub of jQuery and entwine, with
 * Node when it is installed (CI's runners have it); skipped otherwise, with the static tests as the fallback.
 */
class PanelScriptBehaviourTest extends SapphireTest
{
    public function testThePanelScriptBehaves(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node is not installed: the script behaviour test needs it');
        }
        $test = dirname(__DIR__) . '/js/seo-checks.test.js';
        $this->assertFileExists($test);
        exec(escapeshellarg($node) . ' ' . escapeshellarg($test) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertContains('all passed', $output);
    }
}
