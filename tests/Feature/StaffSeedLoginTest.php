<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StaffSeedLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hardcoded_staff_accounts_can_log_in()
    {
        $this->seed(\RolesTableSeeder::class);
        $this->seed(\UsersTableSeeder::class);

        foreach (['admin@admin.com', 'doctor@doctor.com', 'nurse@nurse.com'] as $email) {
            $this->post(route('login'), ['email' => $email, 'password' => 'password'])
                ->assertRedirect(route('dashboard'));
            $this->assertAuthenticated();
            if ($email === 'admin@admin.com') {
                $this->get(route('users.index'))->assertOk();
            }
            $this->post(route('logout'));
            $this->assertGuest();
        }
    }
}
