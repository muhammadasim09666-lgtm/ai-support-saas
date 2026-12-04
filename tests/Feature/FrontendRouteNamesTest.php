<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Day 44 — every Ziggy route() name used by the frontend must exist
 * on the server.
 *
 * Regression: Day 38's GettingStarted called route('organizations'),
 * a name that does not exist (the real name is
 * 'organizations.index'). Ziggy throws on an unknown name, React
 * unmounts, and a brand-new user saw a blank white dashboard — the
 * first screen of the product. No unit test caught it because the
 * server-side props were fine; only the browser crashed.
 *
 * This test scans resources/js for route('...') calls and asserts
 * each name resolves server-side, so a typo can never again ship a
 * blank page.
 */
class FrontendRouteNamesTest extends TestCase
{
    public function test_every_ziggy_route_name_used_by_the_frontend_exists(): void
    {
        $serverNames = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->getName())
            ->filter()
            ->all();

        $used = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('resources/js')),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            if (! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            if (preg_match_all("/route\('([a-z0-9_.\-]+)'/", $contents, $matches)) {
                foreach ($matches[1] as $name) {
                    $used[$name][] = $file->getPathname();
                }
            }
        }

        $this->assertNotEmpty($used, 'Expected to find route() calls in resources/js.');

        $missing = [];
        foreach ($used as $name => $files) {
            if (! in_array($name, $serverNames, true)) {
                $missing[$name] = array_unique($files);
            }
        }

        $this->assertSame(
            [],
            $missing,
            'Frontend uses Ziggy route names that do not exist server-side: '.json_encode($missing),
        );
    }
}
