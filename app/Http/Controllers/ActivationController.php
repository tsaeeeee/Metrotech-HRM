<?php

namespace App\Http\Controllers;

use App\Models\EmployeeAccessInvitation;
use App\Support\AccessAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Response;

class ActivationController extends Controller
{
    public function show(string $token): Response
    {
        $invitation = $this->findValid($token);

        if (Auth::check()) {
            return response()->view('auth.activation-session', ['token' => $token])
                ->header('Cache-Control', 'no-store, private')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return response()
            ->view('auth.activate', ['user' => $invitation->user, 'token' => $token])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function switchAccount(Request $request, string $token): RedirectResponse
    {
        // Verify that HR has a still-valid invitation before modifying the session.
        $this->findValid($token);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('access.activate.show', ['token' => $token])
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    public function activate(Request $request, string $token): RedirectResponse
    {
        if (Auth::check()) {
            // Never consume a pending invitation from somebody else's signed-in browser.
            return redirect()->route('access.activate.show', ['token' => $token]);
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);

        DB::transaction(function () use ($token, $data): void {
            $invitation = EmployeeAccessInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->first();

            if (!$invitation || $invitation->used_at || $invitation->expires_at->isPast()) {
                throw ValidationException::withMessages(['password' => 'This invitation has expired or is already used. Ask HR for a new link.']);
            }

            $user = $invitation->user()->lockForUpdate()->firstOrFail();
            if ($user->is_active || !$user->employee()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['password' => 'This employee login cannot be activated. Contact HR.']);
            }

            $user->password = $data['password'];
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();

            $invitation->used_at = now();
            $invitation->save();
            AccessAudit::record($user, 'activated');
        });

        return redirect()->route('login')->with('success', 'Password created. Sign in with your work email.');
    }

    private function findValid(string $token): EmployeeAccessInvitation
    {
        abort_unless((bool) preg_match('/^[a-f0-9]{64}$/D', $token), 404);
        $invitation = EmployeeAccessInvitation::query()
            ->with(['user.employee'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->where('expires_at', '>', now())->first();

        abort_unless($invitation && !$invitation->user->is_active && $invitation->user->employee?->is_active, 404);

        return $invitation;
    }
}
