<?php

namespace Tests\Feature\Panel;

use App\Mail\PasswordLinkMail;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Invitation;
use App\Models\Platform\Merchant;
use App\Platform\StoreProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** One form makes the store, its owner, plan and dates, or nothing at all (prompt §6). */
class CreateStoreTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesPlatformDatabase;

    private string $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
        $this->database = str_replace('_web_testing', '', str_replace('_testing', '', config('database.connections.mysql.database'))).'_newstore_testing';
        $this->ensureDatabase($this->database);
        $this->emptyDatabase($this->database);
        Mail::fake();
        config(['mail.mailers.platform.host' => 'smtp.example.test']);
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        $this->emptyDatabase($this->database);
        parent::tearDown();
    }

    public function test_a_store_with_owner_plan_dates_and_link(): void
    {
        $plan = $this->plan(['orders.view'], ['length_count' => 6, 'length_unit' => 'month']);
        $system = $this->systemUser();
        $this->onPanel($system)->get($this->panel('stores/create'))->assertOk()->assertSee($plan->name);
        $response = $this->post($this->panel('stores'), $this->form(['plan_id' => $plan->id, 'starts_on' => '2027-01-10', 'custom_domain' => 'shop-n.example.test']))->assertSessionHasNoErrors();

        $store = Merchant::sole();
        $response->assertRedirect($this->panel("stores/{$store->id}"));
        $this->assertSame(['Shop N', 'shop-n', $this->database, 'shop-n', 'view_only'], [$store->name, $store->slug, $store->db_database, $store->storage_key, $store->expired_access]);
        $this->assertSame(['shop-n.saas.test' => 'subdomain', 'shop-n.example.test' => 'custom'], $store->domains()->orderBy('id')->pluck('type', 'host')->all());
        $period = $store->subscriptions()->sole();
        $this->assertSame(['2027-01-10', '2027-07-10', $plan->id, $system->id], [$period->starts_on, $period->ends_on, $period->plan_id, $period->created_by]);

        $owner = DB::connection('platform')->selectOne("SELECT * FROM `{$this->database}`.users");
        $this->assertSame(['owner@shop-n.test', 1], [$owner->email, (int) $owner->status]);
        $link = Invitation::sole();
        $this->assertSame([$store->id, (int) $owner->id], [$link->merchant_id, (int) $link->store_user_id]);
        Mail::assertSent(PasswordLinkMail::class, fn ($mail) => $mail->hasTo('owner@shop-n.test'));
        // The system admin can also copy it.
        $this->get($this->panel("stores/{$store->id}"))->assertSee('http://shop-n.saas.test/admin/invitation/');
        $this->get($this->panel("stores/{$store->id}"))->assertDontSee('/admin/invitation/');

        $this->assertContains('store.created', ActivityLog::pluck('action')->all());
        $this->assertStringNotContainsString('password"', ActivityLog::all()->toJson());
    }

    public function test_when_building_fails_nothing_is_left(): void
    {
        $dir = storage_path('framework/testing/broken-schema-panel');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/schema.sql", "CREATE TABLE `first_ok` (`id` int NOT NULL);\nCREATE TABLE `broken` (this is not sql);\n");
        file_put_contents("{$dir}/starter.sql", '');
        $this->app->instance(StoreProvisioner::class, new StoreProvisioner("{$dir}/schema.sql", "{$dir}/starter.sql"));

        $this->onPanel($this->systemUser())->from($this->panel('stores/create'))->post($this->panel('stores'), $this->form())
            ->assertRedirect($this->panel('stores/create'))->assertSessionHasErrors();

        $this->assertSame([0, 0, 0], [Merchant::count(), Invitation::count(), ActivityLog::count()]);
        $this->assertSame(0, $this->tableCount($this->database));
        Mail::assertNothingSent();
    }

    public function test_wrong_input_is_explained_before_anything_is_made(): void
    {
        $this->onPanel($this->systemUser());
        $taken = Merchant::create(['name' => 'Old', 'slug' => 'old', 'db_database' => 'old_store_testing']);
        $taken->domains()->create(['host' => 'old.example.test', 'type' => 'custom']);

        foreach ([
            'slug' => ['slug' => 'Not Good'], 'name' => ['name' => ''], 'database' => ['database' => 'no_such_database_testing'],
            'owner_email' => ['owner_email' => 'nobody'], 'custom_domain' => ['custom_domain' => 'old.example.test'],
            'ends_on' => ['ends' => 'date', 'ends_on' => '2020-01-01'], 'plan_id' => ['plan_id' => 999],
        ] as $field => $bad) {
            $this->post($this->panel('stores'), $this->form($bad))->assertSessionHasErrors($field);
        }
        foreach ([['slug' => 'admin'], ['slug' => 'old'], ['database' => 'old_store_testing'], ['database' => config('database.connections.mysql.database')]] as $bad) {
            $this->post($this->panel('stores'), $this->form($bad))->assertSessionHasErrors();
        }
        $this->assertSame(1, Merchant::count());
        $this->assertSame(0, $this->tableCount($this->database));
    }

    public function test_two_people_cannot_build_in_one_database_at_the_same_moment(): void
    {
        config(['database.connections.somebody_else' => config('database.connections.platform')]);
        $lock = 'store-build:'.md5($this->database);
        DB::connection('somebody_else')->select('SELECT GET_LOCK(?, 0)', [$lock]);
        $this->onPanel($this->systemUser())->post($this->panel('stores'), $this->form())->assertSessionHasErrors('database');
        $this->assertSame([0, 0], [Merchant::count(), $this->tableCount($this->database)]);

        DB::connection('somebody_else')->select('SELECT RELEASE_LOCK(?)', [$lock]);
        $this->post($this->panel('stores'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::connection('somebody_else')->selectOne('SELECT IS_FREE_LOCK(?) AS free', [$lock])->free);
    }

    private function form(array $changes = []): array
    {
        return $changes + [
            'name' => 'Shop N', 'slug' => 'shop-n', 'database' => $this->database, 'custom_domain' => '',
            'owner_name' => 'Owner N', 'owner_email' => 'owner@shop-n.test',
            'plan_id' => '', 'starts_on' => '2027-01-10', 'ends' => 'plan', 'expired_access' => 'view_only',
        ];
    }
}
