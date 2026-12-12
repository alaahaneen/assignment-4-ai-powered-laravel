<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Regression tests for audit findings D1 (list sorting without a usable index)
 * and P1 (contact-form dropdown over-fetching every organization column).
 */
class ListQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function queryPlan(string $sql): string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('EXPLAIN QUERY PLAN assertions are SQLite-specific (CI runs MySQL).');
        }

        return collect(DB::select('EXPLAIN QUERY PLAN '.$sql, [1]))->pluck('detail')->implode(' | ');
    }

    public function test_contacts_list_is_read_in_index_order_without_a_temp_sort(): void
    {
        $plan = $this->queryPlan('select * from "contacts" where "account_id" = ? and "deleted_at" is null order by "last_name" asc, "first_name" asc limit 10');

        $this->assertStringContainsString('contacts_account_name_index', $plan);
        $this->assertStringNotContainsString('TEMP B-TREE', $plan);
    }

    public function test_organizations_list_is_read_in_index_order_without_a_temp_sort(): void
    {
        $plan = $this->queryPlan('select * from "organizations" where "account_id" = ? and "deleted_at" is null order by "name" asc limit 10');

        $this->assertStringContainsString('organizations_account_name_index', $plan);
        $this->assertStringNotContainsString('TEMP B-TREE', $plan);
    }

    public function test_contact_form_dropdown_selects_only_id_and_name(): void
    {
        $account = Account::create(['name' => 'Acme']);
        $user = User::factory()->create(['account_id' => $account->id, 'owner' => true]);
        Organization::factory()->count(3)->create(['account_id' => $account->id]);

        DB::enableQueryLog();

        $this->actingAs($user)->get('/contacts/create')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Create')
                ->has('organizations', 3, fn (Assert $org) => $org->hasAll(['id', 'name'])->etc()));

        // Driver-agnostic: strip identifier quoting (" on SQLite/Postgres, ` on MySQL).
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => str_replace(['"', '`'], '', $sql));
        $dropdownQuery = $queries->first(fn ($sql) => str_contains($sql, 'from organizations') && str_contains($sql, 'order by name'));

        $this->assertNotNull($dropdownQuery, 'Dropdown query not found.');
        $this->assertStringStartsWith('select id, name from organizations', $dropdownQuery);
    }
}
