<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CorporateDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:corporate-dashboard.view');
    }

    public function index(Request $request)
    {
        $branches = Branch::all();
        $branchId = $request->branch_id;

        $stats = [];
        $branchStats = [];

        foreach ($branches as $branch) {
            if ($branchId && $branch->id != $branchId) continue;

            $totalBranchAppointments = Appointment::withoutBranch()->where('branch_id', $branch->id)->count();
            $totalBranchInvoiced = Invoice::withoutBranch()->where('branch_id', $branch->id)->sum('total');
            $totalBranchPets = Pet::whereHas('appointments', fn($q) => $q->withoutBranch()->where('branch_id', $branch->id))->count();
            $todayBranchAppointments = Appointment::withoutBranch()->where('branch_id', $branch->id)->whereDate('date', today())->count();

            $stats['total_appointments'] = ($stats['total_appointments'] ?? 0) + $totalBranchAppointments;
            $stats['total_invoiced'] = ($stats['total_invoiced'] ?? 0) + $totalBranchInvoiced;
            $stats['total_pets'] = ($stats['total_pets'] ?? 0) + $totalBranchPets;
            $stats['today_appointments'] = ($stats['today_appointments'] ?? 0) + $todayBranchAppointments;

            $isSqlite = DB::getDriverName() === 'sqlite';
            $monthExpr = $isSqlite ? "CAST(strftime('%m', created_at) AS INTEGER)" : 'MONTH(created_at)';

            $monthly = Invoice::withoutBranch()
                ->where('branch_id', $branch->id)
                ->select(DB::raw("$monthExpr as month"), DB::raw('SUM(total) as total'))
                ->whereYear('created_at', now()->year)
                ->groupBy(DB::raw($monthExpr))
                ->pluck('total', 'month');

            $patients = Appointment::withoutBranch()
                ->where('branch_id', $branch->id)
                ->whereMonth('date', now()->month)
                ->whereYear('date', now()->year)
                ->distinct('pet_id')
                ->count('pet_id');

            $branchStats[] = (object)[
                'branch' => $branch,
                'appointments' => $totalBranchAppointments,
                'invoiced' => $totalBranchInvoiced,
                'pets' => $totalBranchPets,
                'monthly' => $monthly,
                'patients' => $patients,
            ];
        }

        $users = User::count();

        return view('corporate-dashboard.index', compact(
            'branches', 'branchId', 'stats', 'branchStats', 'users'
        ));
    }
}
