<?php

namespace App\Http\Controllers;

use App\Services\BranchContext;
use App\Services\Inventory\ScannerLookupService;
use Illuminate\Http\Request;

class ScannerController extends Controller
{
    public function __construct(
        private readonly ScannerLookupService $lookupService
    ) {
        $this->middleware('can:scanner.use');
    }

    public function index()
    {
        return view('scanner');
    }

    public function lookup(Request $request)
    {
        $code = trim((string) $request->query('code', ''));
        $branchId = BranchContext::get() ?? auth()->user()?->branch_id;

        return response()->json($this->lookupService->lookup($code, $branchId));
    }
}
