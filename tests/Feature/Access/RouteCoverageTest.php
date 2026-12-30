<?php

namespace Tests\Feature\Access;

use App\Access\PermissionCatalog;
use App\Http\Middleware\AdminMiddleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Prompt §8 test 6: a dashboard route with no permission is caught here, and refused at run time. */
class RouteCoverageTest extends TestCase
{
    public function test_every_dashboard_route_has_a_permission(): void
    {
        $missing = $this->dashboardRoutes()
            ->reject(fn ($route) => in_array($route->getName(), [...PermissionCatalog::ANY_STAFF, ...PermissionCatalog::STORE_OWNER, ...PermissionCatalog::OWNER_PAGES], true) || PermissionCatalog::forRoute($route->getName()))
            ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri().' ['.($route->getName() ?? 'no name').']')->values()->all();

        $this->assertSame([], $missing, 'Add these routes to App\Access\PermissionCatalog.');
    }

    public function test_catalog_lists_only_real_dashboard_routes(): void
    {
        $names = $this->dashboardRoutes()->map(fn ($route) => $route->getName())->filter()->all();

        $this->assertSame([], array_values(array_diff(array_keys(PermissionCatalog::routes()), $names)));
    }

    public function test_every_admin_url_goes_through_the_admin_check(): void
    {
        $public = ['admin', 'admin/forgot-password', 'admin/reset-password', 'admin/reset-password/{token}', 'admin/invitation/{token}', 'admin/support/{token}', 'admin/support/leave', 'admin/locked', 'admin/unlocked'];
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => $route->uri() === 'admin' || str_starts_with($route->uri(), 'admin/'))
            ->reject(fn ($route) => in_array($route->uri(), $public, true) || $this->isGated($route))
            ->map(fn ($route) => $route->uri())->values()->all();

        $this->assertSame([], $open);
    }

    public function test_code_and_pages_use_only_names_from_the_catalog(): void
    {
        $unknown = [];
        foreach (Finder::create()->files()->in([app_path(), resource_path('views/backEnd'), resource_path('views/components'), base_path('routes')])->name('*.php') as $file) {
            $code = $file->getContents();
            preg_match_all('/(?:@(?:can|cannot|elsecan)|->can|->cannot|Gate::(?:authorize|allows|denies))\(\s*\'([^\']+)\'/', $code, $single);
            preg_match_all('/(?:@canany|->canAny|Gate::any)\(\s*\[([^\]]*)\]/', $code, $many);
            preg_match_all('/[\'"](?:permission|can):([^\'",]+)/', $code, $middleware);
            preg_match_all("/'([^']+)'/", implode(',', $many[1]), $listed);
            foreach ([...$single[1], ...$listed[1], ...explode('|', implode('|', $middleware[1]))] as $name) {
                if ($name !== '' && ! PermissionCatalog::has($name)) {
                    $unknown[] = $file->getRelativePathname().': '.$name;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($unknown)));
    }

    private function dashboardRoutes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => $this->isGated($route));
    }

    private function isGated($route): bool
    {
        return in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true);
    }
}
