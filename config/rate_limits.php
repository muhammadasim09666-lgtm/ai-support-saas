<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rate limits (Day 23)
    |--------------------------------------------------------------------------
    |
    | Named throttle limits, per minute, applied in routes/web.php
    | via the `throttle:<name>` middleware (limiters are defined
    | in AppServiceProvider::boot). Every limiter is keyed per
    | authenticated user (guests cannot reach these routes, so
    | the IP fallback is only a safety net).
    |
    | - ask: the two ask endpoints (non-streaming + SSE stream)
    |   share ONE limiter, so a user cannot double their quota
    |   by switching endpoints. 30/min: an active chat user asks
    |   a few times a minute; a runaway client or a retry loop
    |   hits the wall quickly instead of hammering the provider.
    | - upload: document uploads, 10/min — uploads are heavy
    |   (file + processing job each) and bulk-uploading is a
    |   Day 24+ feature, not a Day 23 one.
    | - conversations: new-conversation creation, 10/min —
    |   creating conversations is cheap but spammy creation
    |   pollutes the list.
    |
    | Login is NOT listed here: Breeze's LoginRequest already
    | throttles it (5 attempts per email+IP, see
    | app/Http/Requests/Auth/LoginRequest.php).
    |
    | Tests lower these through config() — the limiter closures
    | read config at request time.
    |
    */

    'ask_per_minute' => (int) env('RATE_LIMIT_ASK_PER_MINUTE', 30),

    'upload_per_minute' => (int) env('RATE_LIMIT_UPLOAD_PER_MINUTE', 10),

    'conversations_per_minute' => (int) env('RATE_LIMIT_CONVERSATIONS_PER_MINUTE', 10),

];
