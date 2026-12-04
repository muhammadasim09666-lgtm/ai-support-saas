<?php

namespace App\Services\Ai;

/**
 * Day 47 — a provider call that was rate limited (HTTP 429).
 *
 * A subclass of AiProviderException (so FallbackAiProvider and
 * every existing catch still works), kept distinct so the
 * application can tell "the provider is busy" from any other
 * provider failure and answer the user with "busy — try again
 * in a moment" instead of a generic failure message. The
 * distinction mirrors AiProviderTimeoutException (Day 23).
 *
 * Detection: HTTP 429 on any provider response, checked in the
 * providers' post()/postStream() — a 429 is a response status,
 * not a transport exception, so there is no exception-chain
 * detector like the timeout one. FallbackAiProvider rethrows
 * this type when both providers were rate limited, so the
 * distinction survives a fallback.
 */
class AiProviderRateLimitException extends AiProviderException
{
    //
}
