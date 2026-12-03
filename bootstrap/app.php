<?php

use App\Http\Middleware\EnsureOrganization;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Day 27: trust the hosting proxy (Render terminates TLS
        // and forwards X-Forwarded-Proto / X-Forwarded-For). The
        // proxy's IP changes, so '*' is the documented setup for
        // this kind of host — see docs/DEPLOYMENT.md. Without it
        // the app would think every request is plain HTTP (wrong
        // URL generation, insecure cookies) and every login would
        // share one throttle bucket (the proxy's IP instead of the
        // client's). The app never uses the client IP for an auth
        // decision, so trusting the proxy's headers is safe here.
        $middleware->trustProxies(at: '*');

        // Day 7: guarantees an authenticated user has an organization.
        $middleware->alias([
            'organization' => EnsureOrganization::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Day 23 — friendly error pages, one code path for every
        // caller. The page copy is fixed text: it never contains
        // the exception message, a stack trace, provider detail,
        // or a key — whatever APP_DEBUG is. Details belong in
        // the log, never in the response.
        //
        // - Inertia page requests (X-Inertia header) get the
        //   matching Pages/Errors/<status> component.
        // - JSON callers (api/*, expectsJson, or the SSE stream's
        //   text/event-stream Accept) keep a plain {message}
        //   body: 429 names the wait, 500 is generic.
        // - Plain browser hits fall through to Laravel's Blade
        //   error views (resources/views/errors/<status>.blade.php);
        //   a 500 is intercepted here too so it shows the same
        //   generic text even with APP_DEBUG on.
        // Validation errors (422) are not in the list below and
        // keep Laravel/Inertia's default handling untouched.
        $exceptions->render(function (Throwable $e, Request $request) {
            // Validation and authentication failures are NOT
            // server errors: Laravel gives them their own
            // rendering (redirect back with errors / redirect
            // to login), so they fall through untouched. Only
            // genuine server errors land on the 500 branch.
            $status = match (true) {
                $e instanceof TokenMismatchException => 419,
                $e instanceof AuthorizationException => 403,
                $e instanceof ModelNotFoundException => 404,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                $e instanceof ValidationException,
                $e instanceof AuthenticationException,
                $e instanceof HttpResponseException => null,
                default => 500,
            };

            if ($status === null) {
                return null;
            }

            if (! in_array($status, [403, 404, 419, 429, 500], true)) {
                return null;
            }

            // 429 for JSON / SSE callers: a plain {message} body
            // so the chat UI can read the status and show its
            // banner. (The throttle middleware runs before any
            // stream bytes, so an SSE caller sees this, not a
            // half-started stream.)
            if ($status === 429 && ($request->expectsJson()
                || str_contains($request->header('Accept', ''), 'text/event-stream'))
            ) {
                return response()->json([
                    'message' => 'Too many requests — please wait a moment and try again.',
                ], 429);
            }

            // 500 for JSON callers: generic, never the exception.
            if ($status === 500 && $request->expectsJson()) {
                return response()->json([
                    'message' => 'Something went wrong on our side. Please try again later.',
                ], 500);
            }

            if ($request->header('X-Inertia')) {
                return Inertia::render("Errors/{$status}", ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            if ($status === 500) {
                return response()->view('errors.500', [], 500);
            }

            // 403 / 404 / 419 / 429 for plain browser hits:
            // Laravel's default Blade error views.
            return null;
        });
    })->create();
