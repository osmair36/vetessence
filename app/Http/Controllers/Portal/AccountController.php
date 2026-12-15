<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalAccountService;
use App\Services\Portal\TutorOtpService;
use App\Services\Portal\TutorSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(
        protected PortalAccountService $accountService,
        protected TutorSessionService $sessionService,
        protected TutorOtpService $otpService
    ) {}

    public function show(Request $request): View
    {
        $tutor = Auth::guard('tutor')->user();
        $currentSession = $this->sessionService->resolveFromRequest($request);
        $activeSessions = $this->accountService->listActiveSessions($tutor, $currentSession);

        return view('portal.account.show', [
            'tutor' => $tutor,
            'maskedPhone' => $this->otpService->maskPhone($tutor->phone),
            'activeSessions' => $activeSessions,
            'currentSession' => $currentSession,
            'pendingNewPhone' => session('portal_phone_change_phone'),
            'pendingMaskedPhone' => session('portal_phone_change_masked'),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $tutor = Auth::guard('tutor')->user();

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'profession' => ['nullable', 'string', 'max:120'],
            'zipcode' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'number' => ['nullable', 'string', 'max:30'],
            'complement' => ['nullable', 'string', 'max:120'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'size:2'],
        ], [
            'email.email' => 'Informe um endereço de e-mail válido.',
            'birth_date.before' => 'A data de nascimento deve ser anterior a hoje.',
            'state.size' => 'Informe a sigla do estado com 2 letras (ex.: PR).',
        ]);

        $this->accountService->updateProfile($tutor, $validated, $request->ip());

        return redirect()
            ->route('portal.account.show')
            ->with('status', 'Seus dados cadastrais foram atualizados com sucesso.');
    }

    public function revokeSession(Request $request, int $id): RedirectResponse
    {
        $tutor = Auth::guard('tutor')->user();
        $currentSession = $this->sessionService->resolveFromRequest($request);
        $isCurrent = $currentSession !== null && $currentSession->id === $id;

        $this->accountService->revokeSession($tutor, $id, $request->ip());

        if ($isCurrent) {
            Auth::guard('tutor')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('portal.login')
                ->with('status', 'Sessão atual encerrada com segurança.')
                ->withCookie($this->sessionService->forgetCookie($request));
        }

        return redirect()
            ->route('portal.account.show')
            ->with('status', 'Sessão encerrada com sucesso.');
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $tutor = Auth::guard('tutor')->user();
        $currentSession = $this->sessionService->resolveFromRequest($request);

        $count = $this->accountService->revokeOtherSessions(
            $tutor,
            $currentSession?->id,
            $request->ip()
        );

        $message = $count > 0
            ? "{$count} outra(s) sessão(ões) encerrada(s) com segurança."
            : 'Nenhuma outra sessão ativa foi encontrada.';

        return redirect()
            ->route('portal.account.show')
            ->with('status', $message);
    }

    public function requestPhoneChange(Request $request): RedirectResponse
    {
        $tutor = Auth::guard('tutor')->user();

        $validated = $request->validate([
            'new_phone' => ['required', 'string', 'min:8', 'max:30'],
        ], [
            'new_phone.required' => 'Informe o novo número de WhatsApp.',
        ]);

        $result = $this->accountService->requestPhoneChangeOtp(
            $tutor,
            $validated['new_phone'],
            (string) ($request->ip() ?? '')
        );

        if (!$result['ok']) {
            return redirect()
                ->route('portal.account.show')
                ->withErrors(['new_phone' => $result['message']])
                ->withInput();
        }

        return redirect()
            ->route('portal.account.show')
            ->with('status', $result['message'])
            ->with('portal_phone_change_phone', $validated['new_phone'])
            ->with('portal_phone_change_masked', $result['masked_phone'] ?? '');
    }

    public function confirmPhoneChange(Request $request): RedirectResponse
    {
        $tutor = Auth::guard('tutor')->user();

        $validated = $request->validate([
            'new_phone' => ['required', 'string', 'min:8', 'max:30'],
            'code' => ['required', 'string', 'min:6', 'max:10'],
        ], [
            'new_phone.required' => 'Informe o novo número de WhatsApp.',
            'code.required' => 'Informe o código de 6 dígitos recebido.',
        ]);

        $result = $this->accountService->confirmPhoneChange(
            $tutor,
            $validated['new_phone'],
            $validated['code'],
            $request
        );

        if (!$result['ok']) {
            return redirect()
                ->route('portal.account.show')
                ->withErrors(['code' => $result['message']])
                ->with('portal_phone_change_phone', $validated['new_phone'])
                ->with('portal_phone_change_masked', $this->otpService->maskPhone($validated['new_phone']));
        }

        $request->session()->forget(['portal_phone_change_phone', 'portal_phone_change_masked']);
        $request->session()->regenerate();

        $redirect = redirect()
            ->route('portal.account.show')
            ->with('status', $result['message']);

        if (isset($result['cookie'])) {
            $redirect->withCookie($result['cookie']);
        }

        return $redirect;
    }
}
