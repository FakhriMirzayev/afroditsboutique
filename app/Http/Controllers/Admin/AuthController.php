<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditActorType;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /** Failed attempts allowed per email + IP before a lockout. */
    private const MAX_ATTEMPTS = 5;

    /** Lockout length in seconds. */
    private const DECAY_SECONDS = 60;

    public function showLogin()
    {
        return view('admin.auth.login');
    }

    public function login(Request $request, AuditLogger $audit)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required' => 'Email ünvanını yazın.',
            'email.email' => 'Email ünvanı düzgün deyil.',
            'password.required' => 'Şifrəni yazın.',
        ]);

        // Brute-force protection: counted per email + IP, so one attacker
        // cannot lock the real admin out from a different network.
        $throttleKey = Str::transliterate(Str::lower($credentials['email']) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {

            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => "Çox sayda uğursuz cəhd. {$seconds} saniyə sonra yenidən yoxlayın.",
            ])->onlyInput('email');
        }

        // A deactivated account is refused exactly like a wrong password,
        // so the form does not reveal which accounts exist.
        $authenticated = Auth::guard('admin')->attemptWhen(
            $credentials,
            fn (Admin $admin) => $admin->is_active,
            $request->boolean('remember'),
        );

        if ($authenticated) {

            RateLimiter::clear($throttleKey);

            $request->session()->regenerate();

            /** @var Admin $admin */
            $admin = Auth::guard('admin')->user();
            $admin->forceFill(['last_login_at' => now()])->saveQuietly();

            $audit->record('admin.login', $admin, actor: AuditActor::admin($admin));

            // Back to the admin page that asked for a login, if any.
            return redirect()->intended(route('admin.dashboard'));
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        // actor_id is set only when the email belongs to a real account.
        $audit->record(
            'admin.login_failed',
            metadata: ['email' => Str::limit($credentials['email'], 191, '')],
            actor: new AuditActor(AuditActorType::Admin, Admin::where('email', $credentials['email'])->value('id')),
        );

        return back()->withErrors([
            'email' => 'Email və ya şifrə yanlışdır.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}