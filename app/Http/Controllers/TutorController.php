<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Tutor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TutorController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:tutores');
    }

    public function index(Request $request)
    {
        $query = Tutor::withCount('pets');

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('cpf', 'like', "%{$request->search}%")
                  ->orWhere('phone', 'like', "%{$request->search}%")
                  ->orWhere('email', 'like', "%{$request->search}%");
            });
        }

        $tutors = $query->orderBy('name')->paginate(20);

        return view('tutors.index', compact('tutors'));
    }

    public function create()
    {
        return redirect()->route('tutors.index');
    }

    public function store(Request $request)
    {
        $cleanCpf = preg_replace('/[^0-9]/', '', (string) $request->input('cpf', ''));
        $cleanEmail = trim((string) $request->input('email', ''));
        $request->merge([
            'cpf' => $cleanCpf !== '' ? $cleanCpf : null,
            'email' => $cleanEmail !== '' ? $cleanEmail : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'cpf' => 'nullable|cpf|unique:tutors,cpf',
            'email' => 'nullable|email|unique:tutors,email',
            'phone' => 'required',
            'address' => 'nullable|string',
            'number' => 'nullable|string|max:20',
            'neighborhood' => 'nullable|string|max:100',
            'complement' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:2',
            'state_id' => 'nullable|exists:states,id',
            'city_id' => 'nullable|exists:cities,id',
        ]);

        $validated['notify_sms'] = $request->boolean('notify_sms');
        $validated['notify_email'] = $request->boolean('notify_email');
        if ($request->has('whatsapp_opt_in')) {
            $optInVal = $request->input('whatsapp_opt_in');
            if ($optInVal === '1' || $optInVal === true || $optInVal === 1) {
                $validated['whatsapp_opt_in'] = true;
                $validated['whatsapp_opt_in_at'] = now();
                $validated['whatsapp_opt_in_source'] = 'tutor_controller';
                $validated['notify_whatsapp'] = true;
            } elseif ($optInVal === '0' || $optInVal === false || $optInVal === 0) {
                $validated['whatsapp_opt_in'] = false;
                $validated['whatsapp_opt_out_at'] = now();
                $validated['whatsapp_opt_in_source'] = 'tutor_controller_optout';
                $validated['notify_whatsapp'] = false;
            } else {
                $validated['whatsapp_opt_in'] = null;
                $validated['notify_whatsapp'] = false;
            }
        } else {
            $validated['notify_whatsapp'] = false;
        }

        DB::beginTransaction();
        try {
            $tutor = Tutor::create($validated);
            DB::commit();
            return redirect()->route('tutors.index')->with('success', 'Tutor cadastrado com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Erro ao cadastrar tutor.')->withInput();
        }
    }

    public function show(
        Request $request,
        Tutor $tutor,
        \App\Services\Crm\TutorStatementService $statementService,
        \App\Services\Crm\CrmAnalyticsService $analyticsService,
        \App\Services\Pdv\CashSessionService $cashSessionService
    ) {
        $tutor->load(['pets', 'invoices']);

        $user = auth()->user();
        $forcedBranchId = \App\Services\BranchContext::get();
        if ($forcedBranchId === null && $user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            $forcedBranchId = (int) $user->branch_id;
        }

        $filters = $request->only(['date_from', 'date_to', 'pet_id', 'category_id', 'branch_id', 'status', 'type']);
        $statement = $statementService->getStatement($tutor, $filters, $forcedBranchId);
        $indicators = $analyticsService->getTutorIndicators($tutor, $forcedBranchId);
        $contacts = $tutor->contacts()->with(['user:id,name', 'branch:id,name'])->orderByDesc('contacted_at')->limit(25)->get();
        $recentNotifications = NotificationLog::where('tutor_id', $tutor->id)->latest()->limit(10)->get();
        $categories = \App\Models\Category::orderBy('name')->get(['id', 'name']);
        $branches = \App\Models\Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $activeSession = $user ? $cashSessionService->getActiveSessionForOperator($user, $forcedBranchId ?? $user->branch_id) : null;

        return view('tutors.show', compact(
            'tutor',
            'statement',
            'indicators',
            'contacts',
            'recentNotifications',
            'filters',
            'categories',
            'branches',
            'forcedBranchId',
            'activeSession'
        ));
    }

    public function print(Tutor $tutor)
    {
        $tutor->load(['pets.breedRelation', 'invoices' => fn($q) => $q->latest()->take(5)]);

        return view('tutors.print', [
            'tutor' => $tutor,
            'title' => 'Ficha Cadastral do Tutor / Cliente',
            'subtitle' => 'Tutor: ' . $tutor->name . ($tutor->cpf ? ' | CPF: ' . $tutor->cpf : ''),
            'pdfUrl' => route('tutors.pdf', $tutor),
        ]);
    }

    public function pdf(Tutor $tutor)
    {
        $tutor->load(['pets.breedRelation', 'invoices' => fn($q) => $q->latest()->take(5)]);

        $filename = 'ficha-tutor-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $tutor->name)) . '-' . $tutor->id;

        return \App\Services\DocumentPdfService::download('tutors.print', [
            'tutor' => $tutor,
            'title' => 'Ficha Cadastral do Tutor / Cliente',
            'subtitle' => 'Tutor: ' . $tutor->name . ($tutor->cpf ? ' | CPF: ' . $tutor->cpf : ''),
        ], $filename);
    }

    public function edit(Tutor $tutor)
    {
        return redirect()->route('tutors.index');
    }

    public function update(Request $request, Tutor $tutor)
    {
        $cleanCpf = preg_replace('/[^0-9]/', '', (string) $request->input('cpf', ''));
        $cleanEmail = trim((string) $request->input('email', ''));
        $request->merge([
            'cpf' => $cleanCpf !== '' ? $cleanCpf : null,
            'email' => $cleanEmail !== '' ? $cleanEmail : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'cpf' => 'nullable|cpf|unique:tutors,cpf,' . $tutor->id,
            'email' => 'nullable|email|unique:tutors,email,' . $tutor->id,
            'phone' => 'required',
            'address' => 'nullable|string',
            'number' => 'nullable|string|max:20',
            'neighborhood' => 'nullable|string|max:100',
            'complement' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:2',
            'state_id' => 'nullable|exists:states,id',
            'city_id' => 'nullable|exists:cities,id',
        ]);

        $validated['notify_sms'] = $request->boolean('notify_sms');
        $validated['notify_email'] = $request->boolean('notify_email');
        if ($request->has('whatsapp_opt_in')) {
            $optInVal = $request->input('whatsapp_opt_in');
            if ($optInVal === '1' || $optInVal === true || $optInVal === 1) {
                $validated['whatsapp_opt_in'] = true;
                $validated['whatsapp_opt_in_at'] = now();
                $validated['whatsapp_opt_in_source'] = 'tutor_controller';
                $validated['notify_whatsapp'] = true;
            } elseif ($optInVal === '0' || $optInVal === false || $optInVal === 0) {
                $validated['whatsapp_opt_in'] = false;
                $validated['whatsapp_opt_out_at'] = now();
                $validated['whatsapp_opt_in_source'] = 'tutor_controller_optout';
                $validated['notify_whatsapp'] = false;
            } else {
                $validated['whatsapp_opt_in'] = null;
                $validated['notify_whatsapp'] = false;
            }
        } else {
            $validated['notify_whatsapp'] = false;
        }
        $tutor->update($validated);

        return redirect()->route('tutors.index')->with('success', 'Tutor atualizado com sucesso!');
    }

    public function communication(Tutor $tutor)
    {
        $logs = NotificationLog::where('tutor_id', $tutor->id)
            ->latest()
            ->paginate(20);

        return view('tutors.communication', compact('tutor', 'logs'));
    }

    public function destroy(Tutor $tutor)
    {
        if ($tutor->pets()->count() > 0) {
            return back()->with('error', 'Não é possível excluir tutor com pets vinculados.');
        }

        $tutor->delete();

        return redirect()->route('tutors.index')->with('success', 'Tutor excluído com sucesso!');
    }
}
