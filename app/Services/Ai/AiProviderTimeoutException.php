<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * Day 23 — a provider call that timed out.
 *
 * A subclass of AiProviderException (so FallbackAiProvider and
 * every existing catch still works), kept distinct so the
 * application can tell a timeout from any other provider
 * failure and answer the user with "took too long — try again"
 * instead of a generic failure message. The timeout values
 * themselves live in config ai.ollama/openai (chat 60s, embed
 * 30s) and do not change on this day.
 *
 * Detection: Guzzle reports a timeout as a ConnectionException
 * whose message contains "timed out" (e.g. "cURL error 28:
 * Operation timed out after ..."). A connection-refused
 * (cURL error 7) or DNS failure is NOT a timeout — it stays a
 * plain AiProviderException. The previous-exception chain is
 * walked, because Laravel may wrap the Guzzle exception.
 */
class AiProviderTimeoutException extends AiProviderException
{
    public static function isTimeout(Throwable $e): bool
    {
        $current = $e;

        while ($current !== null) {
            if ($current instanceof ConnectionException
                || str_contains($current->getMessage(), 'timed out')
                || str_contains($current->getMessage(), 'Operation timed out')
                || str_contains($current->getMessage(), 'cURL error 28')
            ) {
                // ConnectionException alone is not enough: a
                // refused connection is also one. Only a timeout
                // message counts.
                if (str_contains($current->getMessage(), 'timed out')
                    || str_contains($current->getMessage(), 'Operation timed out')
                    || str_contains($current->getMessage(), 'cURL error 28')
                ) {
                    return true;
                }
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
