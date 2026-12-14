<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_can_change_email_with_mixed_case_and_login_with_new_email(): void
    {
        $user = User::factory()->create([
            'email' => 'olduser@example.com',
            'password' => bcrypt('password'),
        ]);

        // Update email with uppercase and spaces
        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'name' => $user->name,
                'email' => '  NewUser@Example.COM ',
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertEquals('newuser@example.com', $user->fresh()->email);

        // Logout and login with new email (including mixed-case)
        $this->post('/logout');
        $this->assertGuest();

        $loginResponse = $this->post('/login', [
            'email' => 'NewUser@Example.COM',
            'password' => 'password',
        ]);

        $loginResponse->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_profile_email_update_checks_uniqueness_across_all_organizations(): void
    {
        $org1 = \App\Models\Organization::create(['name' => 'Org One']);
        $org2 = \App\Models\Organization::create(['name' => 'Org Two']);

        $user1 = User::factory()->create(['organization_id' => $org1->id, 'email' => 'user1@org1.com']);
        $user2 = User::factory()->create(['organization_id' => $org2->id, 'email' => 'taken@org2.com']);

        $response = $this
            ->actingAs($user1)
            ->from('/profile')
            ->patch('/profile', [
                'name' => $user1->name,
                'email' => 'taken@org2.com',
            ]);

        $response->assertSessionHasErrors('email');
        $this->assertEquals('user1@org1.com', $user1->fresh()->email);
    }
}
