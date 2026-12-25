<?php

namespace App\Http\Controllers;

use App\Support\Slips\SlipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public grade-slip verification. Returns only validity status and optional
 * match/no-match; never discloses names, student numbers, or grades.
 */
class SlipVerificationController extends Controller
{
    public function __construct(private readonly SlipService $slips) {}

    public function show(string $token): Response
    {
        $result = $this->slips->verify($token);

        $label = match ($result['status']) {
            'valid' => 'Valid',
            'superseded' => 'Superseded',
            'revoked' => 'Revoked',
            default => 'Invalid',
        };

        return response()->view('slips.verify', [
            'statusLabel' => $label,
            'statusKey' => in_array($result['status'], ['valid', 'superseded', 'revoked'], true) ? $result['status'] : 'invalid',
            'token' => $result['status'] === 'invalid' ? null : $token,
            'canCompare' => in_array($result['status'], ['valid', 'superseded', 'revoked'], true),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function compare(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'printed' => ['required', 'string', 'max:4000'],
        ]);

        $match = $this->slips->compare($token, $validated['printed']);

        return back()
            ->with('compare_result', $match ? 'Match' : 'No match')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}
