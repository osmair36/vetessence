<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\Portal\PortalCartService;
use App\Services\Public\GuestCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PublicSiteController extends Controller
{
    public function __construct(
        protected OnlineCatalogService $catalog,
        protected OnlineOrderConfigService $orderConfig,
        protected GuestCartService $guestCart,
        protected PortalCartService $portalCart
    ) {}

    public function home(Request $request)
    {
        [$tutor, $cartCount] = $this->resolveNavState($request);

        return view('public.home', compact(
            'cartCount',
            'tutor'
        ));
    }

    public function services(Request $request)
    {
        $availableServices = $this->catalog->getAvailableServices();
        $featuredProducts = $this->catalog->getAvailableProducts(null, null, 4);
        $storeConfig = $this->orderConfig->all();
        [$tutor, $cartCount] = $this->resolveNavState($request);

        return view('public.services', compact(
            'availableServices',
            'featuredProducts',
            'storeConfig',
            'cartCount',
            'tutor'
        ));
    }

    public function clinic(Request $request)
    {
        $veterinarians = User::query()
            ->where('is_active', true)
            ->where('is_veterinarian', true)
            ->orderBy('name')
            ->get(['id', 'name', 'crmv', 'job_title']);

        $branchesCount = Branch::query()->active()->count();
        [$tutor, $cartCount] = $this->resolveNavState($request);

        return view('public.clinic', compact(
            'veterinarians',
            'branchesCount',
            'cartCount',
            'tutor'
        ));
    }

    public function contact(Request $request)
    {
        $branches = Branch::query()
            ->active()
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $mainBranch = $branches->first();
        $storeConfig = $this->orderConfig->all();
        [$tutor, $cartCount] = $this->resolveNavState($request);

        return view('public.contact', compact(
            'branches',
            'mainBranch',
            'storeConfig',
            'cartCount',
            'tutor'
        ));
    }

    /**
     * @return array{0: mixed, 1: int}
     */
    protected function resolveNavState(Request $request): array
    {
        $tutor = Auth::guard('tutor')->user();
        $cartCount = $tutor
            ? $this->portalCart->countItems($tutor)
            : $this->guestCart->countItems($request);

        return [$tutor, $cartCount];
    }
}
