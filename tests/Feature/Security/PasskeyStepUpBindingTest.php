<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P0-03: passkey confirmation must be bound to the pending action, target,
 * user, nonce and expiry. A second tab starting a different action/target
 * must not be able to complete verification for the first; stale/mismatched
 * confirms are rejected with an audit log.
 */
class PasskeyStepUpBindingTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function pending(User $user, string $action, string $target, string $nonce, ?int $expiresAt = null): array
    {
        return [
            'action' => $action,
            'target_id' => $target,
            'nonce' => $nonce,
            'user_id' => $user->user_id,
            'expires_at' => $expiresAt ?? time() + 300,
            'verified' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dummyCredential(): array
    {
        return [
            'credential' => [
                'id' => 'synthetic-credential',
                'type' => 'public-key',
                'response' => ['clientDataJSON' => 'synthetic'],
            ],
        ];
    }

    public function test_confirm_is_rejected_when_pending_action_changes_after_options_are_issued(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $pendingA = $this->pending($registrar, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, '5', 'nonce-A');
        $this->actingAs($registrar)
            ->withSession($this->activeSession() + ['passkey.step_up' => $pendingA])
            ->postJson('/profile/security/passkeys/confirm/options')
            ->assertOk()
            ->assertJsonStructure(['options']);

        $this->assertIsString(session('passkey.verification.options'));

        // A second protected action starts a new pending context (different action/target/nonce).
        $pendingB = $this->pending($registrar, PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE, '9', 'nonce-B');

        $this->actingAs($registrar)
            ->withSession(['passkey.step_up' => $pendingB])
            ->postJson('/profile/security/passkeys/confirm', $this->dummyCredential())
            ->assertStatus(409);

        $this->assertFalse((bool) (session('passkey.step_up.verified') ?? false));
        $this->assertDatabaseHas('audit_logs', [
            'event_category' => 'SECURITY',
            'event_name' => 'PASSKEY_STEPUP_REJECTED',
            'result' => 'FAILURE',
        ]);

        // The verification options were consumed on that attempt: replaying confirm fails too.
        $this->actingAs($registrar)
            ->postJson('/profile/security/passkeys/confirm', $this->dummyCredential())
            ->assertStatus(409);

        $this->assertGreaterThanOrEqual(2, DB::table('audit_logs')->where('event_name', 'PASSKEY_STEPUP_REJECTED')->count());
    }

    public function test_confirm_is_rejected_when_pending_expires_after_options_are_issued(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $pending = $this->pending($registrar, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, '5', 'nonce-A');
        $this->actingAs($registrar)
            ->withSession($this->activeSession() + ['passkey.step_up' => $pending])
            ->postJson('/profile/security/passkeys/confirm/options')
            ->assertOk();

        $expired = $this->pending($registrar, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, '5', 'nonce-A', time() - 5);

        $this->actingAs($registrar)
            ->withSession(['passkey.step_up' => $expired])
            ->postJson('/profile/security/passkeys/confirm', $this->dummyCredential())
            ->assertStatus(409);

        $this->assertFalse((bool) (session('passkey.step_up.verified') ?? false));
        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSKEY_STEPUP_REJECTED',
            'result' => 'FAILURE',
        ]);
    }

    public function test_confirm_is_rejected_for_a_different_user_sharing_the_session(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $otherStaff = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);

        $pending = $this->pending($registrar, PasskeyStepUp::ACTION_ADMIN_MFA_RESET, '3', 'nonce-A');
        $this->actingAs($registrar)
            ->withSession($this->activeSession() + ['passkey.step_up' => $pending])
            ->postJson('/profile/security/passkeys/confirm/options')
            ->assertOk();

        $this->actingAs($otherStaff)
            ->postJson('/profile/security/passkeys/confirm', $this->dummyCredential())
            ->assertStatus(409);

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSKEY_STEPUP_REJECTED',
            'result' => 'FAILURE',
        ]);
    }

    public function test_step_up_marker_is_action_target_user_expiry_bound_and_single_use(): void
    {
        $user = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $other = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);

        $store = app('session')->driver();
        $request = Request::create('/profile/security', 'GET');
        $request->setLaravelSession($store);
        $request->setUserResolver(fn () => $user);

        $stepUp = app(PasskeyStepUp::class);
        $nonce = $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12);

        $this->assertNotEmpty($nonce);
        $this->assertTrue($stepUp->hasPending($request));
        $this->assertFalse($stepUp->isVerified($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));

        $this->assertTrue($stepUp->markVerified($request, $nonce));
        $this->assertTrue($stepUp->isVerified($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));

        // Wrong target / wrong action / wrong nonce are not verified.
        $this->assertFalse($stepUp->isVerified($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 13));
        $this->assertFalse($stepUp->isVerified($request, PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE, 12));
        $this->assertFalse($stepUp->markVerified($request, 'wrong-nonce'));

        // Wrong user cannot use this marker.
        $request->setUserResolver(fn () => $other);
        $this->assertFalse($stepUp->isVerified($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));
        $this->assertFalse($stepUp->consume($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));

        $request->setUserResolver(fn () => $user);
        $this->assertTrue($stepUp->consume($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));

        // Single-use: a second consume (replay) fails.
        $this->assertFalse($stepUp->consume($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 12));

        // Expiry.
        $stepUp->begin($request, PasskeyStepUp::ACTION_ADMIN_MFA_RESET, 7);
        $stepUp->markVerified($request);
        $pending = $store->get('passkey.step_up');
        $pending['expires_at'] = time() - 1;
        $store->put('passkey.step_up', $pending);
        $this->assertFalse($stepUp->isVerified($request, PasskeyStepUp::ACTION_ADMIN_MFA_RESET, 7));

        // A new pending action invalidates previously issued verification options.
        $stepUp->begin($request, PasskeyStepUp::ACTION_ADMIN_MFA_RESET, 7);
        $this->assertTrue($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));
        $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 8);
        $this->assertSame('no_verification_context', $stepUp->pullVerificationOptions($request)['error']);
    }

    public function test_verification_options_context_checks_expiry_mismatch_and_replay(): void
    {
        $user = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $other = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);

        $store = app('session')->driver();
        $request = Request::create('/profile/security', 'GET');
        $request->setLaravelSession($store);
        $request->setUserResolver(fn () => $user);

        $stepUp = app(PasskeyStepUp::class);

        // No options stored.
        $this->assertSame('no_verification_context', $stepUp->pullVerificationOptions($request)['error']);

        // Options with pending absent.
        $this->assertFalse($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));

        // Normal issue + pull returns options with the matching nonce.
        $nonce = $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 5);
        $this->assertTrue($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));
        $pulled = $stepUp->pullVerificationOptions($request);
        $this->assertSame('{"challenge":"abc"}', $pulled['options']);
        $this->assertSame($nonce, $pulled['nonce']);
        $this->assertNull($pulled['error']);

        // Context mismatch: pending nonce changes after options were issued.
        $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 5);
        $this->assertTrue($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));
        $pending = $store->get('passkey.step_up');
        $pending['nonce'] = 'tampered-nonce';
        $store->put('passkey.step_up', $pending);
        $mismatch = $stepUp->pullVerificationOptions($request);
        $this->assertNull($mismatch['options']);
        $this->assertSame('context_mismatch', $mismatch['error']);
        // Options are consumed even when rejected (replay gets no context).
        $this->assertSame('no_verification_context', $stepUp->pullVerificationOptions($request)['error']);

        // Expired verification record while pending still exists.
        $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 5);
        $this->assertTrue($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));
        $record = $store->get('passkey.verification');
        $record['expires_at'] = time() - 1;
        $store->put('passkey.verification', $record);
        $expired = $stepUp->pullVerificationOptions($request);
        $this->assertSame('expired', $expired['error']);

        // User mismatch: verification options issued for user A, pending user switched to B.
        $stepUp->begin($request, PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP, 5);
        $this->assertTrue($stepUp->storeVerificationOptions($request, '{"challenge":"abc"}'));
        $request->setUserResolver(fn () => $other);
        $pending = $store->get('passkey.step_up');
        $pending['user_id'] = $other->user_id;
        $store->put('passkey.step_up', $pending);
        $this->assertSame('user_mismatch', $stepUp->pullVerificationOptions($request)['error']);
    }
}
