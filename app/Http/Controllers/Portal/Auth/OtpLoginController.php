<?php

namespace App\Http\Controllers\Portal\Auth;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalRedirectSanitizer;
use App\Services\Portal\TutorOtpService;
use App\Services\Portal\TutorPortalAuditLogger;
use App\Services\Portal\TutorSessionService;
use App\Services\Public\GuestCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;

class OtpLoginController extends Controller
{
    public function __construct(
        protected TutorOtpService $otp,
        protected TutorSessionService $sessions,
        protected TutorPortalAuditLogger $audit,
        protected PortalRedirectSanitizer $redirectSanitizer
    ) {}

    public function create(Request $request)
    {
        if ($request->query->has('destino') || $request->query->has('intended')) {
            $rawTarget = $request->query('destino', $request->query('intended'));
            $safeTarget = $this->redirectSanitizer->sanitize(
                is_string($rawTarget) ? $rawTarget : null,
                $request
            );

            if ($safeTarget !== null) {
                $request->session()->put('url.intended', $safeTarget);
            } else {
                $request->session()->forget('url.intended');
            }
        }

        if (Auth::guard('tutor')->check()) {
            $intended = $this->redirectSanitizer->sanitize(
                $request->session()->pull('url.intended'),
                $request
            );

            return $intended !== null
                ? redirect()->to($intended)
                : redirect()->route('portal.dashboard');
        }

        return view('portal.auth.login');
    }

    public function requestCode(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
        ], [
            'phone.required' => 'Informe o número do seu WhatsApp cadastrado.',
        ]);

        $result = $this->otp->request($data['phone'], (string) $request->ip());

        if ($result->isRateLimited()) {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => $result->message]);
        }

        if ($result->isDeliveryFailed()) {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => $result->message]);
        }

        return back()
            ->withInput($request->only('phone'))
            ->with([
                'otp_sent' => $result->message,
                'otp_phone' => $data['phone'],
                'otp_masked_phone' => $result->maskedPhone,
                'otp_retry_after' => $result->retryAfterSeconds,
            ]);
    }

    public function verify(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'digits:6'],
        ], [
            'phone.required' => 'Informe o número do seu WhatsApp cadastrado.',
            'code.required' => 'Informe o código de 6 dígitos recebido no WhatsApp.',
            'code.digits' => 'O código de acesso deve conter exatamente 6 dígitos numéricos.',
        ]);

        $tutor = $this->otp->verify($data['phone'], $data['code'], (string) $request->ip());
        if (!$tutor) {
            throw ValidationException::withMessages([
                'code' => 'Não foi possível validar o código. Verifique os dígitos ou solicite um novo código.',
            ]);
        }

        // Isolamento estrito: não manter sessão de equipe e de tutor simultaneamente no mesmo navegador.
        if (Auth::guard('web')->check()) {
            $recaller = Auth::guard('web')->getRecallerName();
            Auth::guard('web')->logout();
            Cookie::queue(Cookie::forget($recaller));
        }

        Auth::guard('tutor')->login($tutor);
        $request->session()->regenerate();

        // Mescla carrinho híbrido da Loja Pública (visitante) para o carrinho persistente do Portal
        $guestCart = app(GuestCartService::class);
        $mergeResult = $guestCart->mergeIntoTutorCart($request, $tutor);
        $mergeFeedback = $guestCart->formatMergeFeedback($mergeResult);

        $issued = $this->sessions->issue($tutor, $request);
        $request->session()->put('tutor_portal_session_id', $issued['session']->id);

        $safeIntended = $this->redirectSanitizer->sanitize(
            $request->session()->pull('url.intended'),
            $request
        );

        $response = $safeIntended !== null
            ? redirect()->to($safeIntended)
            : redirect()->route('portal.dashboard');

        $response->withCookie($issued['cookie']);

        if ($mergeFeedback['status'] !== null) {
            $response->with('status', $mergeFeedback['status']);
        }

        if (!empty($mergeFeedback['errors'])) {
            $response->withErrors($mergeFeedback['errors']);
        }

        return $response;
    }

    public function destroy(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $plainToken = $request->cookie($this->sessions->cookieName());

        $this->sessions->revokeByPlainToken(
            is_string($plainToken) ? $plainToken : null,
            'logout',
            $request->ip()
        );

        Auth::guard('tutor')->logout();
        $request->session()->forget('tutor_portal_session_id');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->audit->log('portal_logout', $tutor, [], $request->ip());

        return redirect()
            ->route('portal.login')
            ->with('portal_logged_out', true)
            ->withCookie($this->sessions->forgetCookie($request));
    }
}
