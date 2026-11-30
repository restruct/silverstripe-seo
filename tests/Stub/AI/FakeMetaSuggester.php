<?php

namespace Restruct\Silverstripe\SEO\Tests\Stub\AI;

use Restruct\AI\Provider\AIContentAnalyzer;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;
use SilverStripe\Dev\TestOnly;

# As MetaSuggester itself: without the optional AI module there is no parent class, and loading this file must not
# fatal. The tests that use it skip without the module
if (!class_exists(AIContentAnalyzer::class)) {
    return;
}

/**
 * MetaSuggester with a fake provider: the AI module's provider call (callProvider(), what analyze() calls with the
 * prompt and the provider name) answers a canned response or throws, and records what it was sent. No network.
 * Whether AI counts as switched on and having a key is set here too.
 */
class FakeMetaSuggester extends MetaSuggester implements TestOnly
{
    /**
     * @var array<int, array{prompt: string, provider: string}>
     */
    public static array $calls = [];

    public static string $response = '';

    public static ?\Throwable $throw = null;

    public static bool $aiEnabled = true;

    public static bool $hasKey = true;

    public static function reset(): void
    {
        static::$calls = [];
        static::$response = '';
        static::$throw = null;
        static::$aiEnabled = true;
        static::$hasKey = true;
    }

    protected function callProvider(string $prompt, string $provider, array $options = []): string
    {
        static::$calls[] = ['prompt' => $prompt, 'provider' => $provider];
        if (static::$throw) {
            throw static::$throw;
        }
        return static::$response;
    }

    public function isAIEnabled(): bool
    {
        return static::$aiEnabled;
    }

    public function isProviderEnabled(string $provider): bool
    {
        return static::$aiEnabled && static::$hasKey && $provider === self::PROVIDER_ANTHROPIC;
    }

    /**
     * Exposed for the parse tests.
     */
    public function parse(string $response): array
    {
        return $this->parseResponse($response);
    }
}
