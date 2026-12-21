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
        $branches = Branch::query()
            ->active()
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $mainBranch = $branches->first();

        $veterinarians = User::query()
            ->where('is_active', true)
            ->where('is_veterinarian', true)
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name', 'crmv', 'job_title']);

        $featuredProducts = $this->catalog->getAvailableProducts(null, null, 4);
        $featuredServices = $this->catalog->getAvailableServices(null, null, null, 4);
        $storeConfig = $this->orderConfig->all();

        $tutor = Auth::guard('tutor')->user();
        $cartCount = $tutor
            ? $this->portalCart->countItems($tutor)
            : $this->guestCart->countItems($request);

        return view('public.home', compact(
            'branches',
            'mainBranch',
            'veterinarians',
            'featuredProducts',
            'featuredServices',
            'storeConfig',
            'cartCount',
            'tutor'
        ));
    }
}
