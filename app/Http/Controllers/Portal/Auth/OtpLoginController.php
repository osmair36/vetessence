<?php

namespace App\Http\Controllers\Portal\Auth;

use App\Http\Controllers\Controller;
use App\Models\TutorPortalSession;
use App\Services\Portal\TutorOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

class OtpLoginController extends Controller
{
    public function create()
    {
        if (Auth::guard('tutor')->check()) {
            return redirect()->route('portal.dashboard');
        }

        return view('portal.auth.login');
    }

    public function requestCode(Request $request, TutorOtpService $otp)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $otp->request($data['phone'], $request->ip());

        return back()->with('otp_sent', 'Se os dados corresponderem a um cadastro, enviaremos um código pelo WhatsApp.');
    }

    public function verify(Request $request, TutorOtpService $otp)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'digits:6'],
        ]);

        $tutor = $otp->verify($data['phone'], $data['code'], $request->ip());
        if (!$tutor) {
            throw ValidationException::withMessages([
                'code' => 'Não foi possível validar o código. Solicite outro código e tente novamente.',
            ]);
        }

        // Não manter simultaneamente uma sessão de funcionário e de tutor no mesmo navegador.
        Auth::guard('web')->logout();
        Auth::guard('tutor')->login($tutor);
        $request->session()->regenerate();

        $plainToken = Str::random(64);
        $expiresAt = now()->addDays(30);
        TutorPortalSession::create([
            'tutor_id' => $tutor->id,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => $expiresAt,
            'last_used_at' => now(),
        ]);

        return redirect()->intended(route('portal.dashboard'))->withCookie(
            cookie('tutor_portal_session', $plainToken, 60 * 24 * 30, '/', null, (bool) (config('session.secure') ?? $request->isSecure()), true, false, 'lax')
        );
    }

    public function destroy(Request $request)
    {
        $token = $request->cookie('tutor_portal_session');
        if (is_string($token) && $token !== '') {
            TutorPortalSession::where('token_hash', hash('sha256', $token))
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        Auth::guard('tutor')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login')->withCookie(Cookie::create(
            'tutor_portal_session', '', time() - 3600, '/', null, $request->isSecure(), true, false, 'lax'
        ));
    }
}
