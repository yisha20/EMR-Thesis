<?php

namespace Tests\Feature;

use App\Role;
use App\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ForgotPasswordFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_registered_email_receives_reset_and_response_is_generic()
    {
        Notification::fake();
        $role = Role::firstOrCreate(['name' => 'Administrator']);
        $user = User::updateOrCreate(['email' => 'recovery@example.test'], [
            'role_id' => $role->id, 'first_name' => 'Recovery', 'last_name' => 'User',
            'password' => bcrypt('old-password'), 'status' => 'Active',
        ]);

        $message = 'If an account matches that email address, password reset instructions will be sent.';
        $this->post(route('password.email'), ['email' => ' RECOVERY@EXAMPLE.TEST '])
            ->assertSessionHas('status', $message);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->post(route('password.email'), ['email' => 'missing@example.test'])
            ->assertSessionHas('status', $message);
    }
}
