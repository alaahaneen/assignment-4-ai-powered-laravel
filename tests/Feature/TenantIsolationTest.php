<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression tests for audit finding S1 (cross-tenant IDOR / account takeover):
 * records of another account must resolve to 404 and must never be changed.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Contact $foreignContact;

    private Organization $foreignOrganization;

    private User $foreignUser;

    protected function setUp(): void
    {
        parent::setUp();

        $acme = Account::create(['name' => 'Acme Corporation']);
        $evil = Account::create(['name' => 'Evil Corp']);

        $this->user = User::factory()->create(['account_id' => $acme->id, 'owner' => true]);

        $this->foreignOrganization = Organization::factory()->create(['account_id' => $evil->id, 'name' => 'Victim Org']);
        $this->foreignContact = Contact::factory()->create([
            'account_id' => $evil->id,
            'organization_id' => $this->foreignOrganization->id,
            'first_name' => 'Victim',
        ]);
        $this->foreignUser = User::factory()->create([
            'account_id' => $evil->id,
            'owner' => true,
            'email' => 'victim-owner@evil.test',
            'password' => 'original-password',
        ]);
    }

    public static function foreignRecordRoutes(): array
    {
        return [
            'contact edit' => ['get', 'contact', '/contacts/%d/edit'],
            'contact update' => ['put', 'contact', '/contacts/%d'],
            'contact delete' => ['delete', 'contact', '/contacts/%d'],
            'contact restore' => ['put', 'contact', '/contacts/%d/restore'],
            'organization edit' => ['get', 'organization', '/organizations/%d/edit'],
            'organization update' => ['put', 'organization', '/organizations/%d'],
            'organization delete' => ['delete', 'organization', '/organizations/%d'],
            'organization restore' => ['put', 'organization', '/organizations/%d/restore'],
            'user edit' => ['get', 'user', '/users/%d/edit'],
            'user update' => ['put', 'user', '/users/%d'],
            'user delete' => ['delete', 'user', '/users/%d'],
            'user restore' => ['put', 'user', '/users/%d/restore'],
        ];
    }

    #[DataProvider('foreignRecordRoutes')]
    public function test_records_of_another_account_are_not_found(string $method, string $model, string $uri): void
    {
        $record = match ($model) {
            'contact' => $this->foreignContact,
            'organization' => $this->foreignOrganization,
            'user' => $this->foreignUser,
        };

        $this->actingAs($this->user)
            ->{$method}(sprintf($uri, $record->id), [
                'first_name' => 'PWNED',
                'last_name' => 'PWNED',
                'name' => 'PWNED',
                'email' => 'pwned@evil.test',
                'owner' => '1',
                'password' => 'pwned',
            ])
            ->assertNotFound();
    }

    public function test_foreign_records_are_left_untouched_after_attempts(): void
    {
        $this->actingAs($this->user);

        $this->put("/contacts/{$this->foreignContact->id}", ['first_name' => 'PWNED', 'last_name' => 'X']);
        $this->delete("/organizations/{$this->foreignOrganization->id}");
        $this->put("/users/{$this->foreignUser->id}", [
            'first_name' => 'PWNED', 'last_name' => 'X', 'email' => 'pwned@evil.test', 'owner' => '1', 'password' => 'pwned',
        ]);

        $this->assertSame('Victim', $this->foreignContact->fresh()->first_name);
        $this->assertNotSoftDeleted($this->foreignOrganization);
        $this->assertSame('victim-owner@evil.test', $this->foreignUser->fresh()->email);
        $this->assertTrue(auth()->guard()->getProvider()->validateCredentials(
            $this->foreignUser->fresh(), ['password' => 'original-password']
        ), 'Foreign owner password must not be changed (account takeover).');
    }

    public function test_list_pages_and_dropdown_never_show_another_accounts_records(): void
    {
        // Added after the post-fix testing re-audit: unscoping these queries
        // (mutations M10, M13-M15) previously left the suite green.
        $this->actingAs($this->user);

        $this->get('/contacts?trashed=with')->assertOk()->assertDontSee('Victim');
        $this->get('/organizations?trashed=with')->assertOk()->assertDontSee('Victim Org');
        $this->get('/users?trashed=with')->assertOk()->assertDontSee('victim-owner@evil.test');
        $this->get('/contacts/create')->assertOk()->assertDontSee('Victim Org');
    }

    public function test_contact_cannot_be_linked_to_another_accounts_organization(): void
    {
        $this->actingAs($this->user)
            ->post('/contacts', ['first_name' => 'Jane', 'last_name' => 'Roe', 'organization_id' => $this->foreignOrganization->id])
            ->assertInvalid('organization_id');

        $own = Contact::factory()->create(['account_id' => $this->user->account_id]);

        $this->actingAs($this->user)
            ->put("/contacts/{$own->id}", ['first_name' => 'Jane', 'last_name' => 'Roe', 'organization_id' => $this->foreignOrganization->id])
            ->assertInvalid('organization_id');

        $this->assertNotEquals($this->foreignOrganization->id, $own->fresh()->organization_id);
    }

    public function test_records_of_own_account_are_still_reachable(): void
    {
        $contact = Contact::factory()->create(['account_id' => $this->user->account_id]);
        $organization = Organization::factory()->create(['account_id' => $this->user->account_id]);

        $this->actingAs($this->user)->get("/contacts/{$contact->id}/edit")->assertOk();
        $this->actingAs($this->user)->get("/organizations/{$organization->id}/edit")->assertOk();
        $this->actingAs($this->user)->get("/users/{$this->user->id}/edit")->assertOk();
    }

    public function test_trashed_records_of_own_account_can_still_be_restored(): void
    {
        $contact = Contact::factory()->create(['account_id' => $this->user->account_id]);
        $contact->delete();

        $this->actingAs($this->user)
            ->put("/contacts/{$contact->id}/restore")
            ->assertRedirect();

        $this->assertNotSoftDeleted($contact);
    }
}
