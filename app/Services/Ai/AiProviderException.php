<?php

namespace App\Services\Ai;

/**
 * Day 17 — typed failure for every AI provider call.
 *
 * All provider failures surface as this exception — HTTP errors,
 * timeouts, connection failures, malformed responses, missing
 * credentials, empty or invalid model output. The message always
 * names the provider and the cause, so a caller (or a log line)
 * can tell a down Ollama server from a bad API key without
 * guessing. FallbackAiProvider catches exactly this type.
 *
 * Never put a secret in the message: no API key is ever included.
 */
class AiProviderException extends \RuntimeException
{
    //
}
