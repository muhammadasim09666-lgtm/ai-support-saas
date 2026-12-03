<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public landing page.
 *
 * Day 27: this was a route closure in routes/web.php. Closures
 * cannot be serialized, so `php artisan route:cache` failed as
 * long as any route was a closure. An invokable controller keeps
 * the exact same props while letting the route cache work.
 */
class WelcomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Welcome', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'laravelVersion' => Application::VERSION,
            'phpVersion' => PHP_VERSION,
        ]);
    }
}
