<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device_name' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['As credenciais fornecidas estão incorretas.'],
            ]);
        }

        if (!$user->canAuthenticate()) {
            return response()->json(['message' => 'Usuário inativo ou sem permissão de acesso.'], 403);
        }

        // Segurança (Fase 1): contas exclusivamente de tutor não podem autenticar por senha na API;
        // tutores acessam exclusivamente o Portal do Tutor via WhatsApp OTP.
        $roleNames = $user->roles->pluck('name')->map(fn ($r) => strtolower((string) $r))->all();
        if (!empty($roleNames) && empty(array_diff($roleNames, ['tutor']))) {
            return response()->json([
                'message' => 'Tutores devem acessar exclusivamente o Portal do Tutor utilizando código enviado no WhatsApp.',
            ], 403);
        }

        $token = $user->createToken($request->device_name)->plainTextToken;
        $role = $user->roles->first();
        $roleName = $role ? $role->name : 'tutor';

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleName,
            ],
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout realizado com sucesso.']);
    }

    public function user(Request $request)
    {
        $user = $request->user()->load('roles');
        $role = $user->roles->first();
        $roleName = $role ? $role->name : 'tutor';
        
        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $roleName,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
        ]);

        $user->update($validated);

        return response()->json([
            'message' => 'Perfil atualizado com sucesso.',
            'user' => $user,
        ]);
    }
}
