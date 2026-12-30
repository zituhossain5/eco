<?php

namespace Tests\Feature\Panel;

use App\Access\SystemPermissions;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** Every panel page is on the list and closed for people without its permission (prompt §3, §8 test 6). */
class PanelRoutesTest extends TestCase
{
    use UsesPanel, UsesPlatformDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_every_panel_route_is_listed_and_every_listed_route_exists(): void
    {
        $names = array_map(fn ($route) => $route->getName(), $this->routes());

        $this->assertNotContains(null, $names);
        $this->assertEqualsCanonicalizing($names, SystemPermissions::routeNames());
        foreach (SystemPermissions::routeNames() as $name) {
            $permission = SystemPermissions::forRoute($name);
            $this->assertTrue(in_array($permission, ['guest', 'any'], true) || SystemPermissions::has($permission), $name);
        }
    }

    public function test_guests_and_staff_without_the_permission_are_refused_everywhere(): void
    {
        $staff = $this->systemUser('staff');
        foreach ($this->routes() as $route) {
            $permission = SystemPermissions::forRoute($route->getName());
            if ($permission === 'guest') {
                continue;
            }
            $url = self::PANEL.'/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            $method = $route->methods()[0];

            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $this->call($method, $url)->assertRedirect($this->panel('login'));
            if ($permission !== 'any') {
                $this->onPanel($staff)->call($method, $url)->assertStatus(403);
            }
        }
    }

    private function routes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn ($route) => $route->uri() === 'system' || str_starts_with($route->uri(), 'system/')));
    }
}
