<?php

namespace App\Services;

/**
 * Day 20 — the result of RagService::streamAnswer().
 *
 * Same metadata as RagAnswer (sources, chunksUsed,
 * answeredFromContext, contextChars) but the answer itself is
 * a lazy iterable of string deltas instead of a finished
 * string: concatenating the deltas gives the full answer text.
 * The stream is lazy — the chat call does not start until the
 * caller iterates it — so a controller can save the user
 * message first and stream the answer after.
 *
 * When there are no usable chunks, the stream yields the fixed
 * don't-know text as a single chunk, with zero sources and
 * answeredFromContext false — exactly the answer() behaviour,
 * in streamed form.
 */
readonly class RagStream
{
    /**
     * @param  list<RagSource>  $sources
     * @param  iterable<string>  $stream
     */
    public function __construct(
        public array $sources,
        public int $chunksUsed,
        public bool $answeredFromContext,
        public iterable $stream,
        public int $contextChars = 0,
    ) {}
}
