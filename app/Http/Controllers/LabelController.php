<?php

namespace App\Http\Controllers;

use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\LabelPrintLog;
use App\Models\Product;
use App\Services\BranchContext;
use App\Services\Inventory\LabelService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class LabelController extends Controller
{
    public function __construct(
        private readonly LabelService $labelService
    ) {
        $this->middleware('can:labels.print');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);

        $products = Product::where('is_active', true)->orderBy('name')->limit(400)->get(['id', 'name', 'sku', 'barcode', 'sale_price']);
        $batches = InventoryBatch::with('product:id,name')->where('quantity_available', '>', 0)->orderBy('expiration_date')->limit(200)->get();
        $containers = InventoryContainer::with('batch.product:id,name')->where('available_quantity', '>', 0)->latest()->limit(100)->get();
        $formats = LabelService::FORMATS;

        $logs = LabelPrintLog::with(['user:id,name', 'product:id,name'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderByDesc('printed_at')
            ->limit(30)
            ->get();

        $previewData = null;
        if ($request->filled('product_id')) {
            $previewData = $this->labelService->buildLabelData([
                'target_type' => 'product',
                'product_id' => $request->integer('product_id'),
                'format' => $request->query('format', 'a4_3x7'),
                'copies' => 1,
            ], $branchId);
        }

        return view('labels.index', compact('products', 'batches', 'containers', 'formats', 'logs', 'previewData'));
    }

    public function print(Request $request)
    {
        $validated = $request->validate([
            'target_type' => 'required|in:product,batch,container',
            'product_id' => 'required_if:target_type,product|nullable|exists:products,id',
            'inventory_batch_id' => 'required_if:target_type,batch|nullable|exists:inventory_batches,id',
            'inventory_container_id' => 'required_if:target_type,container|nullable|exists:inventory_containers,id',
            'format' => 'required|in:a4_3x7,a4_2x5,thermal_50x30,thermal_60x40',
            'copies' => 'required|integer|min:1|max:200',
            'include_price' => 'nullable|boolean',
            'include_expiry' => 'nullable|boolean',
            'output' => 'nullable|in:html,pdf',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user) ?? $user->branch_id;

        $labelData = $this->labelService->buildLabelData([
            'target_type' => $validated['target_type'],
            'product_id' => $validated['product_id'] ?? null,
            'inventory_batch_id' => $validated['inventory_batch_id'] ?? null,
            'inventory_container_id' => $validated['inventory_container_id'] ?? null,
            'format' => $validated['format'],
            'copies' => (int) $validated['copies'],
            'include_price' => $request->boolean('include_price', true),
            'include_expiry' => $request->boolean('include_expiry', true),
        ], $branchId);

        $log = $this->labelService->logPrint($labelData, $user, $branchId);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'log_id' => $log->id,
                'is_reprint' => (bool) $log->is_reprint,
                'code_value' => $labelData['code_value'],
                'copies' => $labelData['copies'],
                'has_barcode_svg' => str_contains($labelData['barcode_svg'], '<svg'),
                'has_qr_code' => str_starts_with($labelData['qr_data_uri'], 'data:image/png;base64,'),
            ], 201);
        }

        if (($validated['output'] ?? 'html') === 'pdf') {
            $pdf = Pdf::loadView('labels.sheet', ['label' => $labelData, 'log' => $log]);
            if ($labelData['format_meta']['page'] === 'thermal') {
                $wPt = $labelData['format_meta']['width_mm'] * 2.83465;
                $hPt = $labelData['format_meta']['height_mm'] * 2.83465;
                $pdf->setPaper([0, 0, $wPt, $hPt]);
            } else {
                $pdf->setPaper('a4', 'portrait');
            }

            return $pdf->download('etiquetas-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $labelData['code_value']) . '.pdf');
        }

        return view('labels.sheet', ['label' => $labelData, 'log' => $log]);
    }

    private function resolveBranchScope($user): ?int
    {
        $ctx = BranchContext::get();
        if ($ctx !== null) {
            return (int) $ctx;
        }
        if ($user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            return (int) $user->branch_id;
        }

        return null;
    }
}
