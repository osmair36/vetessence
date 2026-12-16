<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\Portal\PortalCartService;
use App\Services\Public\GuestCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PublicStoreController extends Controller
{
    public function __construct(
        protected OnlineCatalogService $catalog,
        protected OnlineOrderConfigService $orderConfig,
        protected OnlineReservationService $reservations,
        protected OnlineOrderNotificationService $notifier,
        protected GuestCartService $guestCart,
        protected PortalCartService $portalCart
    ) {}

    public function index(Request $request)
    {
        $this->reservations->expireStaleOrders($this->notifier);

        $search = $request->filled('q') ? trim((string) $request->query('q')) : null;
        $categoryId = $request->filled('categoria') && ctype_digit((string) $request->query('categoria'))
            ? (int) $request->query('categoria')
            : null;
        $tab = (string) $request->query('aba', 'todos');
        if (!in_array($tab, ['todos', 'produtos', 'servicos'], true)) {
            $tab = 'todos';
        }

        $allProducts = $this->catalog->getAvailableProducts();
        $allServices = $this->catalog->getAvailableServices();

        $categories = $allProducts
            ->concat($allServices)
            ->filter(fn (array $item) => !empty($item['category_id']))
            ->mapWithKeys(fn (array $item) => [(int) $item['category_id'] => (string) $item['category_name']])
            ->sort()
            ->all();

        $products = ($search !== null || $categoryId !== null)
            ? $this->catalog->getAvailableProducts($search, $categoryId)
            : $allProducts;

        $services = ($search !== null || $categoryId !== null)
            ? $this->catalog->getAvailableServices(null, $search, $categoryId)
            : $allServices;

        $storeConfig = $this->orderConfig->all();
        $tutor = Auth::guard('tutor')->user();
        $cartCount = $tutor
            ? $this->portalCart->countItems($tutor)
            : $this->guestCart->countItems($request);

        return view('public.store.index', compact(
            'products',
            'services',
            'categories',
            'search',
            'categoryId',
            'tab',
            'storeConfig',
            'cartCount',
            'tutor'
        ));
    }

    public function showProduct(Request $request, int $product)
    {
        $this->reservations->expireStaleOrders($this->notifier);

        $model = Product::query()
            ->with('category')
            ->availableOnline()
            ->where(function ($q) {
                $q->whereNull('expiration_date')
                    ->orWhereDate('expiration_date', '>=', now()->toDateString());
            })
            ->where('stock', '>', 0)
            ->find($product);

        if (!$model) {
            abort(404);
        }

        $availableStock = $this->catalog->getAvailableStock($model);
        $pricing = $this->catalog->resolveProductPricing($model, 1.0, 'unit');
        if ($availableStock <= 0 || $pricing['unit_price'] <= 0) {
            abort(404);
        }

        $relatedProducts = $this->catalog->getAvailableProducts(null, $model->category_id)
            ->reject(fn (array $item) => (int) $item['id'] === (int) $model->id)
            ->take(3);

        $storeConfig = $this->orderConfig->all();
        $tutor = Auth::guard('tutor')->user();
        $cartCount = $tutor
            ? $this->portalCart->countItems($tutor)
            : $this->guestCart->countItems($request);

        return view('public.store.product', [
            'product' => $model,
            'availableStock' => $availableStock,
            'pricing' => $pricing,
            'relatedProducts' => $relatedProducts,
            'storeConfig' => $storeConfig,
            'cartCount' => $cartCount,
            'tutor' => $tutor,
        ]);
    }

    public function cart(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        if ($tutor) {
            $mergeResult = $this->guestCart->mergeIntoTutorCart($request, $tutor);
            $feedback = $this->guestCart->formatMergeFeedback($mergeResult);

            $redirect = redirect()->route('portal.cart.index', array_filter([
                'modalidade' => $request->query('modalidade'),
            ]));

            if ($feedback['status'] !== null) {
                $redirect->with('status', $feedback['status']);
            }
            if (!empty($feedback['errors'])) {
                $redirect->withErrors($feedback['errors']);
            }

            return $redirect;
        }

        $fulfillment = (string) $request->query('modalidade', OnlineOrder::FULFILLMENT_PICKUP);
        if (!in_array($fulfillment, [OnlineOrder::FULFILLMENT_PICKUP, OnlineOrder::FULFILLMENT_DELIVERY], true)) {
            $fulfillment = OnlineOrder::FULFILLMENT_PICKUP;
        }

        $summary = $this->guestCart->summarize($request, $fulfillment);
        $storeConfig = $this->orderConfig->all();
        $cartCount = $this->guestCart->countItems($request);

        return view('public.store.cart', compact(
            'summary',
            'fulfillment',
            'storeConfig',
            'cartCount',
            'tutor'
        ));
    }

    public function addToCart(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'pricing_mode' => ['nullable', 'in:unit,fractional'],
        ]);

        $qty = (float) ($validated['quantity'] ?? 1);
        $mode = (string) ($validated['pricing_mode'] ?? 'unit');

        $tutor = Auth::guard('tutor')->user();
        if ($tutor) {
            $this->portalCart->addProduct($tutor, (int) $validated['product_id'], $qty, $mode);

            return back()->with('status', 'Produto adicionado ao seu carrinho do Portal!');
        }

        $this->guestCart->addProduct($request, (int) $validated['product_id'], $qty, $mode);

        return back()->with('status', 'Produto adicionado ao carrinho!');
    }

    public function updateCartItem(Request $request, string $key)
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999'],
        ]);

        $this->guestCart->updateQuantity($request, $key, (float) $validated['quantity']);

        return redirect()->route('public.store.cart', array_filter([
            'modalidade' => $request->input('modalidade'),
        ]))->with('status', 'Quantidade atualizada no carrinho.');
    }

    public function removeCartItem(Request $request, string $key)
    {
        $this->guestCart->removeItem($request, $key);

        return redirect()->route('public.store.cart')->with('status', 'Item removido do carrinho.');
    }

    public function proceedToCheckout(Request $request)
    {
        $fulfillment = (string) $request->input('modalidade', OnlineOrder::FULFILLMENT_PICKUP);
        if (!in_array($fulfillment, [OnlineOrder::FULFILLMENT_PICKUP, OnlineOrder::FULFILLMENT_DELIVERY], true)) {
            $fulfillment = OnlineOrder::FULFILLMENT_PICKUP;
        }

        $targetCartUrl = route('portal.cart.index', ['modalidade' => $fulfillment]);

        $tutor = Auth::guard('tutor')->user();
        if ($tutor) {
            $mergeResult = $this->guestCart->mergeIntoTutorCart($request, $tutor);
            $feedback = $this->guestCart->formatMergeFeedback($mergeResult);

            $redirect = redirect()->to($targetCartUrl);
            if ($feedback['status'] !== null) {
                $redirect->with('status', $feedback['status']);
            }
            if (!empty($feedback['errors'])) {
                $redirect->withErrors($feedback['errors']);
            }

            return $redirect;
        }

        $summary = $this->guestCart->summarize($request, $fulfillment);
        if (empty($summary['items'])) {
            return redirect()->route('public.store.cart')
                ->withErrors(['cart' => 'Adicione pelo menos um produto antes de finalizar.']);
        }

        if ($summary['has_unavailable']) {
            return redirect()->route('public.store.cart', ['modalidade' => $fulfillment])
                ->withErrors(['cart' => 'Ajuste ou remova os itens indisponíveis antes de prosseguir.']);
        }

        // Direciona para autenticação segura via WhatsApp OTP preservando o carrinho na sessão
        $request->session()->put('url.intended', $targetCartUrl);

        return redirect()
            ->route('portal.login')
            ->with('status', 'Informe seu WhatsApp para receber o código de acesso e finalizar seu pedido via PIX. Seu carrinho foi preservado!');
    }
}
