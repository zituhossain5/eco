<?php

namespace Tests\Feature\Staff;

use App\Access\PermissionCatalog;
use App\Http\Middleware\AdminMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/**
 * The tick list of one person: it starts with what the role has, and an item the store owner
 * unticks is closed for this person, also when the role includes it (owner's bug report, 2026-12-29).
 */
class PersonalAccessTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    /** What the owner unticks for the new manager. */
    private const UNTICKED = ['dashboard.', 'orders.', 'coupons.', 'products.delete'];

    private User $owner;

    /** @var list<string> */
    private array $managerRights;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = $this->owner();
        $this->managerRights = array_values(array_filter(PermissionCatalog::storeNames(), fn ($name) => PermissionCatalog::isGrantable($name)));
    }

    public function test_what_was_unticked_for_a_new_manager_is_gone_from_the_menu(): void
    {
        $menu = fn () => view('backEnd.layouts.partials.sidebar')->render();
        $this->actingAs($this->staffWith(...$this->managerRights), 'admin');
        $this->assertStringContainsString('href="'.route('admin.dashboard').'"', $menu());
        $this->assertStringContainsString('/admin/order', $menu());

        $this->actingAs($this->newManager(), 'admin');
        preg_match_all('/href="(https?:[^"]+)"/', $menu(), $links);
        $names = array_map(fn ($url) => Route::getRoutes()->match(request()->create(html_entity_decode($url)))->getName(), array_unique($links[1]));
        $this->assertContains('inhouse.products.index', $names);
        $this->assertSame([], array_values(array_filter($names, fn ($name) => $this->isUnticked($name))));
    }

    /** Every address, typed or sent by a form: pages, Save and Delete. */
    public function test_every_page_and_every_save_and_delete_of_an_unticked_item_is_refused(): void
    {
        $manager = $this->newManager();
        // A number that does not exist says "not found" before the check; here only the check counts.
        $this->withoutMiddleware(SubstituteBindings::class);
        $tried = $open = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true) || ! $this->isUnticked($route->getName())) {
                continue;
            }
            $url = preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($manager, 'admin')->call($method, '/'.$url, server: ['HTTP_ACCEPT' => 'application/json']);
                $tried[$method === 'GET' ? 'pages' : 'saves'][] = $url;
                // The address everybody is sent to after login leads to the first page they can open.
                $fine = $route->getName() === 'admin.dashboard' ? $response->isRedirect() : $response->getStatusCode() === 403;
                if (! $fine) {
                    $open[] = "{$method} {$url}: {$response->getStatusCode()}";
                }
            }
        }

        $this->assertSame([], $open);
        $this->assertGreaterThan(20, count($tried['pages']));
        $this->assertGreaterThan(20, count($tried['saves']));

        $this->actingAs($manager, 'admin')->get(route('admin.orders.index'))->assertForbidden()->assertSee('Access denied', false);
        $this->get(route('inhouse.products.index'))->assertOk();
    }

    public function test_the_edit_form_shows_and_saves_what_the_person_really_has(): void
    {
        $person = $this->staffWith('orders.view', 'orders.edit');
        $form = fn () => $this->actingAs($this->owner, 'admin')->get(route('users.edit', $person->id))->assertOk()->getContent();
        $this->assertSame(['orders.view', 'orders.edit'], $this->ticked($form()));

        $this->save($person, ['orders.view', 'reports.orders']);
        $this->assertSame([true, false, true], $this->can($person, 'orders.view', 'orders.edit', 'reports.orders'));
        $this->assertSame(['orders.view', 'reports.orders'], $this->ticked($form()));

        $this->save($person, ['orders.view', 'orders.edit']);
        $this->assertSame([true, true, false], $this->can($person, 'orders.view', 'orders.edit', 'reports.orders'));

        // Everything off is possible too.
        $this->save($person, []);
        $this->assertSame([false, false, false], $this->can($person, 'orders.view', 'orders.edit', 'reports.orders'));
        $this->assertSame([], $this->ticked($form()));
    }

    public function test_later_changes_of_the_role_count_but_do_not_bring_an_unticked_item_back(): void
    {
        $role = $this->roleWith('orders.view', 'orders.edit');
        $person = tap($this->account())->assignRole($role);
        $this->save($person, ['orders.view']);

        $this->actingAs($this->owner, 'admin')->post(route('roles.update'), ['hidden_id' => $role->id, 'name' => $role->name, 'permission' => ['orders.edit', 'products.view']])->assertSessionHasNoErrors();
        $this->assertSame([false, false, true], $this->can($person, 'orders.view', 'orders.edit', 'products.view'));
    }

    public function test_a_person_cannot_hand_out_or_give_back_what_is_switched_off_for_them(): void
    {
        $role = $this->roleWith('staff.view', 'staff.create', 'staff.edit', 'products.view', 'orders.view');
        $boss = tap($this->account())->assignRole($role);
        $this->save($boss, ['staff.view', 'staff.create', 'staff.edit', 'products.view']);
        $orders = $this->roleWith('orders.view');
        $worker = $this->staffWith('products.view');

        $this->actingAs($boss->fresh(), 'admin');
        foreach ([['roles' => [$orders->name]], ['permissions_sent' => 1, 'permissions' => ['orders.view']]] as $input) {
            $this->post(route('users.update'), $input + ['hidden_id' => $worker->id, 'name' => 'X'])->assertSessionHasErrors();
        }
        $this->post(route('users.update'), ['hidden_id' => $boss->id, 'name' => 'X', 'permissions_sent' => 1, 'permissions' => ['orders.view']]);
        $this->assertSame([false, false], [...$this->can($worker, 'orders.view'), ...$this->can($boss, 'orders.view')]);
    }

    public function test_a_store_owner_always_has_everything(): void
    {
        $person = $this->staffWith('orders.view');
        $this->save($person, []);
        $this->actingAs($this->owner, 'admin')->post(route('users.update'), ['hidden_id' => $person->id, 'name' => 'X', 'roles' => ['Admin'], 'permissions_sent' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true], $this->can($person, 'orders.view'));

        // Back to an ordinary role, without the list: nothing old is left behind.
        $this->post(route('users.update'), ['hidden_id' => $person->id, 'name' => 'X', 'roles' => [$this->roleWith('orders.view')->name]])->assertSessionHasNoErrors();
        $this->assertSame([true], $this->can($person, 'orders.view'));
    }

    /** The way the owner did it: a new user with the Manager role and some items unticked. */
    private function newManager(): User
    {
        $email = Str::uuid().'@example.test';
        $this->actingAs($this->owner, 'admin')->post(route('users.store'), [
            'name' => 'New Manager', 'email' => $email, 'password' => 'long-enough', 'confirm-password' => 'long-enough', 'status' => 1,
            'roles' => [$this->roleWith(...$this->managerRights)->name], 'permissions_sent' => 1,
            'permissions' => array_values(array_filter($this->managerRights, fn ($name) => ! Str::startsWith($name, self::UNTICKED))),
        ])->assertSessionHasNoErrors();

        return User::where('email', $email)->firstOrFail();
    }

    /** Every permission that opens this route was unticked. */
    private function isUnticked(?string $route): bool
    {
        $needs = PermissionCatalog::forRoute($route) ?? [];

        return $needs !== [] && array_filter($needs, fn ($name) => ! Str::startsWith($name, self::UNTICKED)) === [];
    }

    private function save(User $person, array $ticked): void
    {
        $this->actingAs($this->owner, 'admin')->post(route('users.update'), [
            'hidden_id' => $person->id, 'name' => 'Person', 'permissions_sent' => 1, 'permissions' => $ticked,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @return list<bool> */
    private function can(User $person, string ...$permissions): array
    {
        $person = User::findOrFail($person->id);

        return array_map(fn ($name) => $person->can($name), $permissions);
    }

    /** @return list<string> */
    private function ticked(string $html): array
    {
        preg_match_all('/name="permissions\[\]" value="([^"]+)"[^>]*\schecked/', $html, $found);

        return $found[1];
    }
}
