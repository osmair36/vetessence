<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Em ambiente de demonstração, as senhas das contas demo não podem ser
        // alteradas. Bloqueia o envio do link de reset para esses emails.
        if (config('demo.enabled')
            && in_array($request->email, array_column((array) config('demo.accounts', []), 'email'), true)) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Conta de demonstração: a senha não pode ser alterada.']);
        }

        $targetUser = \App\Models\User::where('email', $request->email)->first();
        if ($targetUser && !$targetUser->canAuthenticate()) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Esta conta está desativada ou sem permissão de acesso ao sistema.']);
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink(
            $request->only('email')
        );

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('email'))
                            ->withErrors(['email' => __($status)]);
    }
}
