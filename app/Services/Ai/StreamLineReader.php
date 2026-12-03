<?php

namespace App\Services\Ai;

use Psr\Http\Message\StreamInterface;

/**
 * Day 20 — read a streaming HTTP body line by line.
 *
 * Provider streams (Ollama NDJSON, OpenAI SSE) arrive as a
 * sequence of lines, but the underlying stream hands out
 * arbitrary byte chunks: a single read can hold half a line,
 * several lines, or a line split across two reads. This reader
 * buffers until a newline is seen and yields complete lines
 * (without the trailing newline), plus a final trailing line
 * that has no newline. It never assembles the whole body, so a
 * long streamed answer stays memory-light.
 *
 * Works the same for a real Guzzle stream and for an
 * Http::fake response body (the fake body is a stream too),
 * which is what makes the provider stream parsers unit-
 * testable without a live server.
 */
class StreamLineReader
{
    /**
     * Yield each complete line of $stream in order.
     *
     * @return iterable<string>
     */
    public static function lines(StreamInterface $stream): iterable
    {
        $buffer = '';

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);

            // A stream that yields nothing without reaching EOF
            // would spin forever — treat it as the end.
            if ($chunk === '') {
                break;
            }

            $buffer .= $chunk;

            while (($position = strpos($buffer, "\n")) !== false) {
                yield rtrim(substr($buffer, 0, $position), "\r");

                $buffer = substr($buffer, $position + 1);
            }
        }

        if ($buffer !== '') {
            yield rtrim($buffer, "\r");
        }
    }
}
