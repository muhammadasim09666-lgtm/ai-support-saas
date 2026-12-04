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
    | throttles it (5 attempts per minute per email, see
    | app/Http/Requests/Auth/LoginRequest.php). Day 46: the key
    | is the email ALONE — the old email+IP key was bypassable
    | because the app trusts every proxy, so X-Forwarded-For
    | is client-spoofable (docs/security-review.md, M-1).
    |
    | - register: account creation, 5/min per email + 10/min
    |   per IP — registration is unauthenticated and creates a
    |   user, an organization and a verification email, so an
    |   unthrottled endpoint is a spam/DoS vector. Two buckets
    |   (array of limits): the per-email bucket is the real
    |   brake (an attacker rotating IPs still hits it); the
    |   per-IP bucket stops naive bulk creation from one
    |   source. Legitimate users register once.
    | - password-reset: forgot-password + reset-password,
    |   5/min per email + 10/min per IP — same shape as
    |   register: both send email, and forgot-password is a
    |   classic email-bombing vector. A real user requests a
    |   reset once.
    |
    | Tests lower these through config() — the limiter closures
    | read config at request time.
    |
    */

    'ask_per_minute' => (int) env('RATE_LIMIT_ASK_PER_MINUTE', 30),

    'upload_per_minute' => (int) env('RATE_LIMIT_UPLOAD_PER_MINUTE', 10),

    'conversations_per_minute' => (int) env('RATE_LIMIT_CONVERSATIONS_PER_MINUTE', 10),

    'register_per_minute' => (int) env('RATE_LIMIT_REGISTER_PER_MINUTE', 5),

    'register_per_minute_per_ip' => (int) env('RATE_LIMIT_REGISTER_PER_MINUTE_PER_IP', 10),

    'password_reset_per_minute' => (int) env('RATE_LIMIT_PASSWORD_RESET_PER_MINUTE', 5),

    'password_reset_per_minute_per_ip' => (int) env('RATE_LIMIT_PASSWORD_RESET_PER_MINUTE_PER_IP', 10),

];
