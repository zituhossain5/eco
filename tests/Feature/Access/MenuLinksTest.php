<?php

namespace Tests\Feature\Access;

use App\Access\AccessControl;
use App\Access\PermissionCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/** Prompt §3.4: staff never see a menu link they cannot open, and every "view" permission leads somewhere. */
class MenuLinksTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    public function test_the_menu_shows_a_role_exactly_the_pages_it_can_open(): void
    {
        $closed = $empty = [];
        foreach (PermissionCatalog::storeNames() as $permission) {
            $user = $this->staffWith($permission);
            $this->actingAs($user, 'admin');
            preg_match_all('/href="(https?:[^"]+)"/', view('backEnd.layouts.partials.sidebar')->render(), $links);

            foreach (array_unique(array_map('html_entity_decode', $links[1])) as $url) {
                $route = Route::getRoutes()->match(Request::create($url))->getName();
                if (! app(AccessControl::class)->allowsRoute($user, $route)) {
                    $closed[] = "{$permission} shows {$route}";
                }
            }
            if ($links[1] === [] && str_ends_with($permission, '.view')) {
                $empty[] = $permission;
            }
        }

        $this->assertSame([], $closed, 'links that role cannot open');
        $this->assertSame([], $empty, 'permissions with no menu item');
    }
}
