<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\PasskeyStepUp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * BAKAS-controlled passkey endpoints for Registrar/Administrator accounts.
 *
 * Package-owned Fortify/Passkeys routes (including passwordless sign-in) are
 * suppressed in AppServiceProvider; these routes implement only the blueprint
 * registry: own-passkey enrollment/removal and action-bound step-up.
 */
class PasskeyController extends Controller
{
    private const ALLOWED_ROLES = ['REGISTRAR', 'ADMINISTRATOR'];

    public function __construct(
        private readonly PasskeyStepUp $stepUp,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): RedirectResponse
    {
        $this->ensureAllowedRole($request);

        return redirect()->route('profile.security');
    }

    public function options(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        $this->ensureAllowedRole($request);

        $options = $generate($request->user());

        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    public function store(Request $request, StorePasskey $storePasskey): RedirectResponse
    {
        $this->ensureAllowedRole($request);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'credential' => ['required', 'array'],
        ]);

        $serializedOptions = $request->session()->pull('passkey.registration_options');

        if (! is_string($serializedOptions) || $serializedOptions === '') {
            return back()->withErrors(['passkey' => 'Passkey registration session expired. Request a new challenge.']);
        }

        try {
            $credential = WebAuthn::fromJson((string) json_encode($request->input('credential')), PublicKeyCredential::class);
            $options = WebAuthn::fromJson($serializedOptions, PublicKeyCredentialCreationOptions::class);

            $passkey = $storePasskey($request->user(), (string) $request->input('name'), $credential, $options);
        } catch (InvalidPasskeyException|Throwable) {
            return back()->withErrors(['passkey' => 'The passkey could not be verified or registered.']);
        }

        $this->audit->log(
            $request->user()->user_id,
            'SECURITY',
            'PASSKEY_REGISTERED',
            'passkeys',
            (string) $passkey->getKey(),
        );

        return redirect()->route('profile.security')->with('status', 'Passkey registered.');
    }

    public function destroy(Request $request, Passkey $passkey, DeletePasskey $deletePasskey): RedirectResponse
    {
        $this->ensureAllowedRole($request);

        abort_unless((int) $passkey->user_id === (int) $request->user()->user_id, 403);

        $deletePasskey($request->user(), $passkey);

        $this->audit->log(
            $request->user()->user_id,
            'SECURITY',
            'PASSKEY_REMOVED',
            'passkeys',
            (string) $passkey->getKey(),
        );

        return redirect()->route('profile.security')->with('status', 'Passkey removed.');
    }

    public function confirmOptions(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $this->ensureAllowedRole($request);

        if (! $this->stepUp->hasPending($request)) {
            return response()->json(['message' => 'No pending step-up action.'], 409);
        }

        $options = $generate($request->user());

        if (! $this->stepUp->storeVerificationOptions($request, WebAuthn::toJson($options))) {
            return response()->json(['message' => 'No pending step-up action.'], 409);
        }

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    public function confirm(Request $request, VerifyPasskey $verify): JsonResponse
    {
        $this->ensureAllowedRole($request);

        if (! $this->stepUp->hasPending($request)) {
            $this->audit->log(
                $request->user()->user_id,
                'SECURITY',
                'PASSKEY_STEPUP_REJECTED',
                'passkey_step_up',
                null,
                'FAILURE',
                ['reason' => 'no_pending_step_up'],
            );

            return response()->json(['message' => 'No pending step-up action.'], 409);
        }

        $request->validate(['credential' => ['required', 'array']]);

        $pulled = $this->stepUp->pullVerificationOptions($request);

        if ($pulled['options'] === null) {
            $this->audit->log(
                $request->user()->user_id,
                'SECURITY',
                'PASSKEY_STEPUP_REJECTED',
                'passkey_step_up',
                null,
                'FAILURE',
                ['reason' => (string) $pulled['error']],
            );

            return response()->json([
                'message' => 'Passkey verification context is no longer valid. Start the protected action again.',
            ], 409);
        }

        try {
            $credential = WebAuthn::fromJson((string) json_encode($request->input('credential')), PublicKeyCredential::class);
            $options = WebAuthn::fromJson($pulled['options'], PublicKeyCredentialRequestOptions::class);

            $verify($credential, $options, $request->user());
        } catch (Throwable) {
            $this->audit->log(
                $request->user()->user_id,
                'SECURITY',
                'PASSKEY_STEPUP_REJECTED',
                'passkey_step_up',
                null,
                'FAILURE',
                ['reason' => 'verification_failed'],
            );

            return response()->json(['message' => 'Passkey verification failed.'], 422);
        }

        if (! $this->stepUp->markVerified($request, $pulled['nonce'])) {
            $this->audit->log(
                $request->user()->user_id,
                'SECURITY',
                'PASSKEY_STEPUP_REJECTED',
                'passkey_step_up',
                null,
                'FAILURE',
                ['reason' => 'context_changed_during_verification'],
            );

            return response()->json([
                'message' => 'Passkey verification context is no longer valid. Start the protected action again.',
            ], 409);
        }

        return response()->json(['verified' => true]);
    }

    private function ensureAllowedRole(Request $request): void
    {
        abort_unless(in_array($request->user()?->role_code, self::ALLOWED_ROLES, true), 403);
    }
}
