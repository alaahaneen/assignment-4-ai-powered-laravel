<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for audit finding S2 (non-owner privilege escalation).
 * Every protected action has an allowed (owner) and a denied (non-owner) case.
 */
class UserManagementAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $account = Account::create(['name' => 'Acme Corporation']);

        $this->owner = User::factory()->create(['account_id' => $account->id, 'owner' => true]);
        $this->member = User::factory()->create(['account_id' => $account->id, 'owner' => false]);
        $this->colleague = User::factory()->create(['account_id' => $account->id, 'owner' => false]);
    }

    private function payload(User $user, array $overrides = []): array
    {
        return array_merge([
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'owner' => $user->owner ? '1' : '0',
        ], $overrides);
    }

    public function test_non_owner_cannot_create_users(): void
    {
        $this->actingAs($this->member)->get('/users/create')->assertForbidden();

        $this->actingAs($this->member)->post('/users', [
            'first_name' => 'Esc', 'last_name' => 'Alated', 'email' => 'esc@acme.test', 'owner' => '1', 'password' => 'secret-pass',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'esc@acme.test']);
    }

    public function test_owner_can_create_users(): void
    {
        $this->actingAs($this->owner)->post('/users', [
            'first_name' => 'New', 'last_name' => 'Owner', 'email' => 'new-owner@acme.test', 'owner' => '1', 'password' => 'secret-pass',
        ])->assertRedirect('/users');

        $this->assertDatabaseHas('users', ['email' => 'new-owner@acme.test', 'owner' => true]);
    }

    public function test_non_owner_cannot_promote_themselves(): void
    {
        $this->actingAs($this->member)
            ->put("/users/{$this->member->id}", $this->payload($this->member, ['owner' => '1']))
            ->assertForbidden();

        $this->assertFalse($this->member->fresh()->owner);
    }

    public function test_non_owner_can_still_edit_own_profile(): void
    {
        $this->actingAs($this->member)->get("/users/{$this->member->id}/edit")->assertOk();

        $this->actingAs($this->member)
            ->put("/users/{$this->member->id}", $this->payload($this->member, ['first_name' => 'Renamed']))
            ->assertRedirect();

        $this->assertSame('Renamed', $this->member->fresh()->first_name);
        $this->assertFalse($this->member->fresh()->owner);
    }

    public function test_non_owner_cannot_edit_or_reset_password_of_colleague(): void
    {
        $this->actingAs($this->member)->get("/users/{$this->colleague->id}/edit")->assertForbidden();

        $this->actingAs($this->member)
            ->put("/users/{$this->colleague->id}", $this->payload($this->colleague, ['password' => 'hijacked']))
            ->assertForbidden();

        $provider = auth()->guard()->getProvider();
        $this->assertFalse($provider->validateCredentials($this->colleague->fresh(), ['password' => 'hijacked']));
        $this->assertTrue($provider->validateCredentials($this->colleague->fresh(), ['password' => 'password']), 'Original (factory) password must still work.');
    }

    public function test_owner_can_promote_a_colleague(): void
    {
        $this->actingAs($this->owner)
            ->put("/users/{$this->colleague->id}", $this->payload($this->colleague, ['owner' => '1']))
            ->assertRedirect();

        $this->assertTrue($this->colleague->fresh()->owner);
    }

    public function test_non_owner_cannot_delete_or_restore_users(): void
    {
        $this->actingAs($this->member)->delete("/users/{$this->colleague->id}")->assertForbidden();
        $this->assertNotSoftDeleted($this->colleague);

        $this->colleague->delete();
        $this->actingAs($this->member)->put("/users/{$this->colleague->id}/restore")->assertForbidden();
        $this->assertSoftDeleted($this->colleague);
    }

    public function test_owner_can_delete_and_restore_users(): void
    {
        $this->actingAs($this->owner)->delete("/users/{$this->colleague->id}")->assertRedirect();
        $this->assertSoftDeleted($this->colleague);

        $this->actingAs($this->owner)->put("/users/{$this->colleague->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted($this->colleague);
    }

    public function test_owner_cannot_demote_themselves(): void
    {
        // Found by the post-fix security re-audit: a sole owner demoting
        // themselves left the account with nobody able to manage users.
        $this->actingAs($this->owner)
            ->put("/users/{$this->owner->id}", $this->payload($this->owner, ['owner' => '0']))
            ->assertForbidden();

        $this->assertTrue($this->owner->fresh()->owner);
    }

    public function test_owner_can_still_edit_own_profile(): void
    {
        $this->actingAs($this->owner)
            ->put("/users/{$this->owner->id}", $this->payload($this->owner, ['first_name' => 'Renamed']))
            ->assertRedirect();

        $this->assertSame('Renamed', $this->owner->fresh()->first_name);
        $this->assertTrue($this->owner->fresh()->owner);
    }

    public function test_nobody_can_delete_their_own_account(): void
    {
        $this->actingAs($this->owner)->delete("/users/{$this->owner->id}")->assertForbidden();
        $this->assertNotSoftDeleted($this->owner);
    }
}
