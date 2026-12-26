<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * P1-03 (decision recorded): minimum 15 characters + Argon2id hashing
 * (verified available on this PHP build) + common-password denylist on
 * set/reset. Policy applies on next set/reset only; existing bcrypt
 * passwords keep logging in.
 */
class PasswordPolicyTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    public function test_password_policy_configuration_and_hashing_driver(): void
    {
        $this->assertSame(15, (int) config('bakas.auth.password_min_length'));
        $this->assertContains('argon2id', password_algos(), 'This PHP build must support Argon2id for the recorded policy.');
        $this->assertStringStartsWith('$argon2id$', Hash::make('A-Strong-Passphrase-42!'));
        $this->assertTrue(Hash::needsRehash(password_hash('legacy-secret', PASSWORD_BCRYPT, ['cost' => 12])));
    }

    public function test_existing_bcrypt_password_still_logs_in(): void
    {
        // A pre-P1-03 account: bcrypt password stored before Argon2id became
        // the default driver. Existing passwords are not force-reset.
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.p103-legacy@bakas.test',
        ]);

        DB::table('users')->where('user_id', $student->user_id)->update([
            'password' => password_hash('password', PASSWORD_BCRYPT, ['cost' => 12]),
        ]);

        $this->assertStringStartsWith('$2y$', (string) DB::table('users')->where('user_id', $student->user_id)->value('password'));

        $this->post('/login', ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($student);

        $upgraded = (string) DB::table('users')->where('user_id', $student->user_id)->value('password');
        $this->assertStringStartsWith('$argon2id$', $upgraded);
        $this->assertTrue(Hash::check('password', $upgraded));
    }

    public function test_password_reset_enforces_minimum_length_and_denylist(): void
    {
        $user = User::factory()->create(['email' => 'syn.p103-reset@bakas.test']);
        $token = Password::createToken($user);

        // 14 characters: below the 15 minimum.
        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Short-Pass123',
            'password_confirmation' => 'Short-Pass123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', User::find($user->user_id)->password));

        // 15 characters but denylisted: rejected.
        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password123456789',
            'password_confirmation' => 'password123456789',
        ])->assertSessionHasErrors('password');

        // Denylisted common password (17 chars, case-insensitive match).
        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Password123456789',
            'password_confirmation' => 'Password123456789',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', User::find($user->user_id)->password));

        // Strong 15+ passphrase accepted and stored as Argon2id.
        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Correct-Horse-Battery-42!',
            'password_confirmation' => 'Correct-Horse-Battery-42!',
        ])->assertRedirect(route('login'));

        $stored = (string) DB::table('users')->where('user_id', $user->user_id)->value('password');
        $this->assertStringStartsWith('$argon2id$', $stored);
        $this->assertTrue(Hash::check('Correct-Horse-Battery-42!', $stored));
    }

    public function test_profile_password_change_enforces_policy_and_stores_argon2id(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)->withSession($this->activeSession())
            ->patch('/profile/security/password', [
                'current_password' => 'password',
                'password' => 'tiny-pass-12',
                'password_confirmation' => 'tiny-pass-12',
            ])->assertSessionHasErrors('password');

        $this->actingAs($student)->withSession($this->activeSession())
            ->patch('/profile/security/password', [
                'current_password' => 'password',
                'password' => 'password12345',
                'password_confirmation' => 'password12345',
            ])->assertSessionHasErrors('password');

        $this->actingAs($student)->withSession($this->activeSession())
            ->patch('/profile/security/password', [
                'current_password' => 'password',
                'password' => 'Tr0ub4dor-and-3-unicorns!',
                'password_confirmation' => 'Tr0ub4dor-and-3-unicorns!',
            ])->assertRedirect(route('profile.security'));

        $stored = (string) DB::table('users')->where('user_id', $student->user_id)->value('password');
        $this->assertStringStartsWith('$argon2id$', $stored);
    }

    public function test_first_login_password_change_enforces_policy(): void
    {
        $user = User::factory()->create([
            'email' => 'syn.p103-first@bakas.test',
            'must_change_password' => true,
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('security.first-login-password'));

        $this->post('/security/first-login-password', [
            'password' => 'letmein12345',
            'password_confirmation' => 'letmein12345',
        ])->assertSessionHasErrors('password');

        $this->post('/security/first-login-password', [
            'password' => 'Frankly-My-Dear-15Chars!',
            'password_confirmation' => 'Frankly-My-Dear-15Chars!',
        ])->assertRedirect(route('login'));

        $stored = (string) DB::table('users')->where('user_id', $user->user_id)->value('password');
        $this->assertStringStartsWith('$argon2id$', $stored);
        $this->assertFalse((bool) User::find($user->user_id)->must_change_password);
    }
}
