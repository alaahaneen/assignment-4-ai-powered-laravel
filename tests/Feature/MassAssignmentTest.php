<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for audit finding S3 (global Model::unguard()):
 * mass-assignment protection must be on, and privileged attributes
 * (account_id, owner) must never be mass assignable.
 */
class MassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_are_not_globally_unguarded(): void
    {
        $this->assertFalse(Model::isUnguarded());
    }

    public function test_privileged_attributes_are_not_mass_assignable(): void
    {
        $this->assertFalse((new User)->isFillable('owner'));
        $this->assertFalse((new User)->isFillable('account_id'));
        $this->assertFalse((new Contact)->isFillable('account_id'));
        $this->assertFalse((new Organization)->isFillable('account_id'));
    }

    public function test_mass_assigning_account_id_or_owner_is_ignored(): void
    {
        $user = new User(['first_name' => 'A', 'owner' => true, 'account_id' => 999]);

        $this->assertSame('A', $user->first_name);
        $this->assertNull($user->owner);
        $this->assertNull($user->account_id);
    }

    public function test_extra_request_fields_cannot_move_a_contact_to_another_account(): void
    {
        $acme = Account::create(['name' => 'Acme']);
        $evil = Account::create(['name' => 'Evil']);
        $user = User::factory()->create(['account_id' => $acme->id, 'owner' => true]);

        $this->actingAs($user)->post('/contacts', [
            'first_name' => 'Jane',
            'last_name' => 'Roe',
            'account_id' => $evil->id, // not in validation rules and not fillable
        ])->assertRedirect('/contacts');

        $this->assertDatabaseHas('contacts', ['first_name' => 'Jane', 'account_id' => $acme->id]);
        $this->assertDatabaseMissing('contacts', ['first_name' => 'Jane', 'account_id' => $evil->id]);
    }

    public function test_owner_flag_still_works_through_the_authorized_flow(): void
    {
        $account = Account::create(['name' => 'Acme']);
        $owner = User::factory()->create(['account_id' => $account->id, 'owner' => true]);

        $this->actingAs($owner)->post('/users', [
            'first_name' => 'Second', 'last_name' => 'Owner', 'email' => 'second@acme.test', 'owner' => '1', 'password' => 'secret-pass',
        ])->assertRedirect('/users');

        $created = User::where('email', 'second@acme.test')->first();
        $this->assertTrue($created->owner);
        $this->assertSame($account->id, (int) $created->account_id);
    }
}
