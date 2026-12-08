<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:admin');
    }

    public function index(Request $request)
    {
        $query = User::with(['role', 'position']);

        if ($request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%");
            });
        }

        if ($request->role_id) {
            $query->where('role_id', $request->role_id);
        }

        $users = $query->orderBy('name')->get();

        $roles = Role::orderBy('name')->get();

        return view('users.index', compact('users', 'roles'));
    }

    public function create()
    {
        return redirect()->route('users.index');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'phone' => 'nullable|string|max:20',
            'crmv' => 'nullable|string|max:40',
            'job_title' => 'nullable|string|max:120',
            'role_id' => 'nullable|exists:roles,id',
            'branch_id' => 'nullable|exists:branches,id',
            'is_active' => 'boolean',
            'can_login' => 'boolean',
            'is_veterinarian' => 'boolean',
        ]);

        $cleanCrmv = trim((string) ($validated['crmv'] ?? ''));
        $cleanJobTitle = trim((string) ($validated['job_title'] ?? ''));
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'crmv' => ($cleanCrmv === '' || $cleanCrmv === '-') ? null : $cleanCrmv,
            'job_title' => $cleanJobTitle !== '' ? $cleanJobTitle : null,
            'branch_id' => $validated['branch_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'can_login' => $request->boolean('can_login', true),
            'is_veterinarian' => $request->boolean('is_veterinarian', false),
        ]);

        if (!empty($validated['role_id'])) {
            $role = Role::find($validated['role_id']);
            $user->role_id = $role->id;
            $user->save();
            $user->assignRole($role->name);
        }

        return redirect()->route('users.index')->with('success', 'Usuário cadastrado!');
    }

    public function show(User $user)
    {
        $user->load(['role', 'position']);
        return view('users.show', compact('user'));
    }

    public function edit(User $user)
    {
        return redirect()->route('users.index');
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|min:8|confirmed',
            'phone' => 'nullable|string|max:20',
            'crmv' => 'nullable|string|max:40',
            'job_title' => 'nullable|string|max:120',
            'role_id' => 'nullable|exists:roles,id',
            'branch_id' => 'nullable|exists:branches,id',
            'is_active' => 'boolean',
            'can_login' => 'boolean',
            'is_veterinarian' => 'boolean',
        ]);

        $cleanCrmv = trim((string) ($validated['crmv'] ?? ''));
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? null;
        if ($request->has('crmv')) {
            $user->crmv = ($cleanCrmv === '' || $cleanCrmv === '-') ? null : $cleanCrmv;
        }
        if ($request->has('job_title')) {
            $cleanJobTitle = trim((string) ($validated['job_title'] ?? ''));
            $user->job_title = $cleanJobTitle !== '' ? $cleanJobTitle : null;
        }
        $user->branch_id = $validated['branch_id'] ?? null;
        $user->is_active = $request->boolean('is_active', true);
        if ($request->has('can_login')) {
            $user->can_login = $request->boolean('can_login', true);
        }
        if ($request->has('is_veterinarian')) {
            $user->is_veterinarian = $request->boolean('is_veterinarian', false);
        }

        if (!empty($validated['password'])) {
            if ($user->isDemoAccount()) {
                // Conta de demonstração: senha bloqueada para alteração.
                return redirect()->route('users.index')
                    ->with('error', 'Esta é uma conta de demonstração: a senha não pode ser alterada.');
            }
            $user->password = Hash::make($validated['password']);
        }

        if (isset($validated['role_id'])) {
            $role = Role::find($validated['role_id']);
            $user->role_id = $role->id;
            $user->syncRoles([$role->name]);
        }

        $user->save();

        if (!$user->canAuthenticate()) {
            $user->tokens()->delete();
        }

        return redirect()->route('users.index')->with('success', 'Usuário atualizado!');
    }

    public function destroy(User $user)
    {
        $actor = auth()->user();
        abort_unless($actor && $actor->isSuperAdmin(), 403, 'Apenas usuários com perfil Super Administrador podem excluir usuários.');

        if ($user->id === $actor->id) {
            return redirect()->route('users.index')->with('error', 'Você não pode excluir seu próprio usuário.');
        }

        if ($user->isSuperAdmin()) {
            $otherActiveSuperAdmins = User::where('id', '!=', $user->id)
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereHas('role', fn ($rq) => $rq->where('slug', 'super-admin'))
                        ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'super-admin'));
                })
                ->count();

            if ($otherActiveSuperAdmins === 0) {
                return redirect()->route('users.index')
                    ->with('error', 'Não é possível excluir o único Super Administrador ativo do sistema.');
            }
        }

        $userName = $user->name;

        try {
            $user->tokens()->delete();
            $user->syncRoles([]);
            $user->delete();
        } catch (QueryException $e) {
            return redirect()->route('users.index')->with(
                'error',
                "Não é possível excluir o usuário \"{$userName}\" porque existem registros históricos vinculados a ele (prontuários, atendimentos ou documentos). Para bloquear o acesso preservando o histórico, desative o usuário ou desmarque \"Permitir Login\"."
            );
        }

        return redirect()->route('users.index')->with('success', "Usuário \"{$userName}\" excluído com sucesso!");
    }
}
