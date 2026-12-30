<?php

namespace Tests\Feature\Access;

use App\Access\AccessControl;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/** Prompt §3.4: buttons and forms a person cannot use are not shown (admin-access.js reads the list the layout prints). */
class HiddenActionsTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    public function test_the_list_marks_each_dashboard_page_open_or_closed_for_this_person(): void
    {
        $user = $this->staffWith('orders.view');
        $list = app(AccessControl::class)->routeList($user);
        $open = fn (string $name) => collect($list)->first(fn ($row) => $row[1] === $this->uri($name) && array_intersect($row[0], Route::getRoutes()->getByName($name)->methods()))[2];

        $this->assertSame(1, $open('admin.orders.index'));
        $this->assertSame(0, $open('admin.order.destroy'));
        $this->assertSame(0, $open('users.index'));
        $this->assertSame(1, $open('change_password'));
    }

    public function test_the_layout_prints_the_list_for_staff_and_not_for_the_owner(): void
    {
        $this->actingAs($this->staffWith('orders.view'), 'admin')->get(route('change_password'))
            ->assertOk()->assertSee('id="admin-access"', false)->assertSee('admin-access.js', false);
        $this->actingAs($this->owner(), 'admin')->get(route('change_password'))
            ->assertOk()->assertDontSee('admin-access', false);
    }

    /** The matching rules of the script itself, run with Node (skipped where Node is not installed). */
    public function test_the_script_picks_the_same_route_as_laravel(): void
    {
        if (! Process::run('node --version')->successful()) {
            $this->markTestSkipped('Node is not installed.');
        }
        $user = $this->staffWith('orders.view');
        $list = app(AccessControl::class)->routeList($user);
        $cases = $expected = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('admin', $route->gatherMiddleware(), true)) {
                continue;
            }
            $path = '/'.preg_replace('/\{[^}]+\}/', '12', $route->uri());
            $method = $route->methods()[0];
            $found = Route::getRoutes()->match(Request::create($path, $method))->getName();
            $cases[] = [$method, '/shop'.$path];
            $expected[] = app(AccessControl::class)->allowsRoute($user, $found) ? 'open' : 'closed';
        }
        $this->assertGreaterThan(200, count($cases));
        // Boxes that save by script do not say GET or POST; "admin/order/{slug}" is open and has the same shape.
        $cases[] = [null, '/shop/admin/order/update-payment-status'];
        $expected[] = 'closed';

        $file = tempnam(sys_get_temp_dir(), 'acc');
        file_put_contents($file, json_encode(['list' => $list, 'cases' => $cases]));
        $script = 'const {list,cases}=JSON.parse(require("fs").readFileSync(process.argv[1]));'
            .'const {state}=require("./public/backEnd/assets/js/admin-access.js");'
            .'console.log(JSON.stringify(cases.map(c=>state(list,"/shop",c[0],c[1]))))';
        $run = Process::path(base_path())->run(['node', '-e', $script, $file]);
        unlink($file);

        $this->assertSame('', $run->errorOutput());
        $actual = json_decode($run->output(), true);
        $wrong = array_filter(array_keys($cases), fn ($i) => $actual[$i] !== $expected[$i]);
        $this->assertSame([], array_map(fn ($i) => [...$cases[$i], $actual[$i]], $wrong));
    }

    private function uri(string $name): string
    {
        return Route::getRoutes()->getByName($name)->uri();
    }
}
