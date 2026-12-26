<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * P0-10: session epoch revocation, fail-closed session policy, live
 * account-state rechecks, and account-state-bound pending authentication.
 */
class SessionPolicyEpochTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sessionFor(User $user, array $overrides = []): array
    {
        return array_merge([
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => (int) $user->session_epoch,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function staffWithTotp(array $overrides = [], string $secret = 'JBSWY3DPEHPK3PXP'): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => 'INSTRUCTOR',
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now('UTC'),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ], $overrides));

        return User::find($user->user_id);
    }

    private function totpCode(string $secret = 'JBSWY3DPEHPK3PXP'): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp($secret, (int) $google2fa->getTimestamp());
    }

    public function test_missing_started_at_or_session_epoch_fails_closed(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        // Missing started_at: rejected.
        $this->actingAs($student)->withSession([
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ])->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // Missing session_epoch: rejected.
        $this->actingAs($student)->withSession([
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
        ])->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // Both present and matching: allowed.
        $this->actingAs($student)->withSession($this->sessionFor($student))
            ->get('/dashboard')->assertOk();
    }

    public function test_session_epoch_mismatch_revokes_live_session(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        DB::table('users')->where('user_id', $student->user_id)->update([
            'session_epoch' => DB::raw('session_epoch + 1'),
        ]);
        $fresh = User::find($student->user_id);

        $this->actingAs($fresh)->withSession($this->sessionFor($fresh, ['auth.session_epoch' => 0]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($fresh)->withSession($this->sessionFor($fresh))
            ->get('/dashboard')->assertOk();
    }

    public function test_password_reset_bumps_epoch_and_invalidates_existing_sessions(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.p0-10-reset@bakas.test',
        ]);
        $oldEpoch = (int) $student->session_epoch;
        $token = Password::createToken($student);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $student->email,
            'password' => 'Brand-New-Password-1!',
            'password_confirmation' => 'Brand-New-Password-1!',
        ])->assertRedirect(route('login'));

        $fresh = User::find($student->user_id);
        $this->assertSame($oldEpoch + 1, (int) $fresh->session_epoch);

        // A session that started before the reset is rejected.
        $this->actingAs($fresh)->withSession($this->sessionFor($fresh, ['auth.session_epoch' => $oldEpoch]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // The new epoch is accepted.
        $this->actingAs($fresh)->withSession($this->sessionFor($fresh))
            ->get('/dashboard')->assertOk();
    }

    public function test_profile_password_change_keeps_current_session_and_invalidates_other_sessions(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);
        $oldEpoch = (int) $student->session_epoch;

        $this->actingAs($student)->withSession($this->sessionFor($student))
            ->patch('/profile/security/password', [
                'current_password' => 'password',
                'password' => 'New-Strong-Password-1!',
                'password_confirmation' => 'New-Strong-Password-1!',
            ])->assertRedirect(route('profile.security'));

        $fresh = User::find($student->user_id);
        $this->assertSame($oldEpoch + 1, (int) $fresh->session_epoch);

        // The session that made the change continues to work.
        $this->actingAs($fresh); // refresh the in-memory test guard user like a real request would
        $this->get('/profile/security')->assertOk();

        // Another live session with the old epoch is revoked.
        $this->actingAs($fresh)->withSession($this->sessionFor($fresh, ['auth.session_epoch' => $oldEpoch]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_mfa_reset_bumps_target_epoch_and_kills_live_session(): void
    {
        $admin = $this->staffWithTotp(['role_code' => 'ADMINISTRATOR']);
        $target = $this->staffWithTotp(['role_code' => 'INSTRUCTOR']);
        $oldEpoch = (int) $target->session_epoch;

        $stepUpSession = $this->sessionFor($admin) + [
            'passkey.step_up' => [
                'action' => 'admin.mfa_reset',
                'target_id' => (string) $target->user_id,
                'nonce' => 'synthetic-nonce',
                'user_id' => $admin->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($admin)->withSession($stepUpSession)
            ->post('/admin/users/'.$target->user_id.'/mfa-reset', ['reason' => 'Synthetic lost device'])
            ->assertRedirect(route('admin.users.show', $target->user_id));

        $freshTarget = User::find($target->user_id);
        $this->assertSame($oldEpoch + 1, (int) $freshTarget->session_epoch);
        $this->assertNull($freshTarget->two_factor_confirmed_at);

        // Live session from before the reset is rejected.
        $this->actingAs($freshTarget)->withSession($this->sessionFor($freshTarget, ['auth.session_epoch' => $oldEpoch]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // Even with the matching epoch, staff without confirmed TOTP are rejected.
        $this->actingAs($freshTarget)->withSession($this->sessionFor($freshTarget))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_mfa_disable_bumps_epoch_and_invalidates_other_sessions(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now('UTC'),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ]);
        $student = User::find($student->user_id);
        $oldEpoch = (int) $student->session_epoch;

        $this->actingAs($student)->withSession($this->sessionFor($student))
            ->delete('/profile/security/totp', ['current_password' => 'password'])
            ->assertRedirect(route('profile.security'));

        $fresh = User::find($student->user_id);
        $this->assertSame($oldEpoch + 1, (int) $fresh->session_epoch);
        $this->assertNull($fresh->two_factor_confirmed_at);

        // Current session survives the self-service change.
        $this->actingAs($fresh);
        $this->get('/profile/security')->assertOk();

        // Other live session with the old epoch is revoked.
        $this->actingAs($fresh)->withSession($this->sessionFor($fresh, ['auth.session_epoch' => $oldEpoch]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_account_deactivation_bumps_epoch_and_kills_live_session(): void
    {
        $admin = $this->staffWithTotp(['role_code' => 'ADMINISTRATOR']);
        $target = $this->staffWithTotp(['role_code' => 'INSTRUCTOR']);
        $oldEpoch = (int) $target->session_epoch;

        $this->actingAs($admin)->withSession($this->sessionFor($admin))
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $target->email,
                'display_name' => $target->display_name,
                'role_code' => 'INSTRUCTOR',
                'is_active' => 0,
                'current_password' => 'password',
                'totp_code' => $this->totpCode(),
                'reason' => 'Synthetic deactivation drill',
            ])->assertRedirect(route('admin.users.show', $target->user_id));

        $freshTarget = User::find($target->user_id);
        $this->assertFalse((bool) $freshTarget->is_active);
        $this->assertSame($oldEpoch + 1, (int) $freshTarget->session_epoch);

        $this->actingAs($freshTarget)->withSession($this->sessionFor($freshTarget, ['auth.session_epoch' => $oldEpoch]))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_live_session_rechecks_must_change_password_and_staff_totp(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        // Students without TOTP are allowed.
        $this->actingAs($student)->withSession($this->sessionFor($student))
            ->get('/dashboard')->assertOk();

        // A live session for a user who now must change their password is killed.
        DB::table('users')->where('user_id', $student->user_id)->update(['must_change_password' => 1]);
        $this->actingAs(User::find($student->user_id))->withSession($this->sessionFor($student))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        $instructor = $this->staffWithTotp(['role_code' => 'INSTRUCTOR']);

        // Staff with confirmed TOTP are allowed.
        $this->actingAs($instructor)->withSession($this->sessionFor($instructor))
            ->get('/dashboard')->assertOk();

        // Staff whose TOTP is no longer confirmed are killed even if the epoch matches.
        DB::table('users')->where('user_id', $instructor->user_id)->update([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);
        $this->actingAs(User::find($instructor->user_id))->withSession($this->sessionFor($instructor))
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pending_authentication_invalidated_when_account_state_changes(): void
    {
        $staff = $this->staffWithTotp([
            'role_code' => 'INSTRUCTOR',
            'email' => 'syn.p0-10-pending@bakas.test',
            'password' => Hash::make('password'),
        ]);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        // Account state changes mid-pending-flow (epoch bump).
        DB::table('users')->where('user_id', $staff->user_id)->update([
            'session_epoch' => DB::raw('session_epoch + 1'),
        ]);

        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session('auth.pending'));

        // Fresh login begins a new pending state.
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        // Changing identity/privilege data invalidates the snapshot as well.
        DB::table('users')->where('user_id', $staff->user_id)->update(['role_code' => 'REGISTRAR']);

        $this->post('/two-factor-challenge', ['code' => '000000'])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session('auth.pending'));
    }
}
