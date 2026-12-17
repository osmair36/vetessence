<?php

namespace Tests\Feature\Pwa;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\PortalCartItem;
use App\Models\Product;
use App\Models\Tutor;
use App\Models\TutorPortalSession;
use App\Services\Portal\TutorSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5PwaTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Pet $petB;
    protected Product $onlineProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz Amigo Bicho',
            'slug' => 'matriz-pwa',
            'phone' => '(44) 3528-0000',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'is_active' => true,
            'is_main' => true,
        ]);

        $this->tutorA = Tutor::create([
            'name' => 'Helena PWA',
            'phone' => '(44) 99911-4400',
            'email' => 'helena.pwa@example.com',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->tutorB = Tutor::create([
            'name' => 'Carlos Segundo',
            'phone' => '(44) 98822-5500',
            'email' => 'carlos.pwa@example.com',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->petA = Pet::create([
            'name' => 'LunaSegura',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'gender' => 'female',
            'is_active' => true,
        ]);
        $this->tutorA->pets()->attach($this->petA->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $this->petB = Pet::create([
            'name' => 'ThorSegundo',
            'species' => 'feline',
            'breed' => 'Siamês',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $this->tutorB->pets()->attach($this->petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $cat = Category::create(['name' => 'Higiene', 'type' => 'product']);
        $this->onlineProduct = Product::create([
            'name' => 'Shampoo Botânico PWA',
            'sku' => 'SHAMP-PWA-01',
            'category_id' => $cat->id,
            'sale_price' => 59.90,
            'stock' => 10,
            'is_active' => true,
            'available_online' => true,
        ]);
    }

    public function test_manifest_is_valid_with_required_metadata_and_real_any_and_maskable_png_icons(): void
    {
        $path = public_path('manifest.webmanifest');
        $this->assertFileExists($path);

        $manifest = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($manifest);

        $this->assertSame('/?source=pwa', $manifest['id'] ?? null);
        $this->assertSame('Amigo Bicho — Clínica Veterinária & Portal do Tutor', $manifest['name'] ?? null);
        $this->assertSame('Amigo Bicho', $manifest['short_name'] ?? null);
        $this->assertNotEmpty($manifest['description'] ?? null);
        $this->assertSame('/portal/dashboard?source=pwa', $manifest['start_url'] ?? null);
        $this->assertSame('/', $manifest['scope'] ?? null);
        $this->assertSame('standalone', $manifest['display'] ?? null);
        $this->assertSame('#FAF8F4', $manifest['background_color'] ?? null);
        $this->assertSame('#163026', $manifest['theme_color'] ?? null);

        $icons = $manifest['icons'] ?? [];
        $this->assertGreaterThanOrEqual(10, count($icons));

        $hasAny192 = false;
        $hasAny512 = false;
        $hasMaskable192 = false;
        $hasMaskable512 = false;

        foreach ($icons as $icon) {
            $iconFile = public_path(ltrim((string) $icon['src'], '/'));
            $this->assertFileExists($iconFile, "Icon missing: {$icon['src']}");

            $info = @getimagesize($iconFile);
            $this->assertIsArray($info, "Invalid PNG image: {$icon['src']}");
            $this->assertSame('image/png', $info['mime']);

            [$expectedW, $expectedH] = array_map('intval', explode('x', (string) $icon['sizes']));
            $this->assertSame($expectedW, $info[0], "Width mismatch for {$icon['src']}");
            $this->assertSame($expectedH, $info[1], "Height mismatch for {$icon['src']}");

            if ($icon['sizes'] === '192x192' && $icon['purpose'] === 'any') {
                $hasAny192 = true;
            }
            if ($icon['sizes'] === '512x512' && $icon['purpose'] === 'any') {
                $hasAny512 = true;
            }
            if ($icon['sizes'] === '192x192' && $icon['purpose'] === 'maskable') {
                $hasMaskable192 = true;
            }
            if ($icon['sizes'] === '512x512' && $icon['purpose'] === 'maskable') {
                $hasMaskable512 = true;
            }
        }

        $this->assertTrue($hasAny192, 'Missing 192x192 any icon');
        $this->assertTrue($hasAny512, 'Missing 512x512 any icon');
        $this->assertTrue($hasMaskable192, 'Missing 192x192 maskable icon');
        $this->assertTrue($hasMaskable512, 'Missing 512x512 maskable icon');

        $appleIcon = public_path('img/pwa/apple-touch-icon.png');
        $this->assertFileExists($appleIcon);
        $appleInfo = @getimagesize($appleIcon);
        $this->assertSame(180, $appleInfo[0]);
        $this->assertSame(180, $appleInfo[1]);
    }

    public function test_service_worker_does_not_cache_public_session_html_and_is_wired_across_layouts(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('js/pwa.js'));
        $this->assertFileExists(public_path('css/pwa.css'));

        $swContent = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('v1.1.0', $swContent);
        $this->assertStringNotContainsString('PUBLIC_CACHE', $swContent);
        $this->assertStringContainsString('csrf-token', $swContent);
        $this->assertStringContainsString('text/html', $swContent);
        $this->assertStringContainsString('CLEAR_PRIVATE_STATE', $swContent);
        $this->assertStringContainsString('SKIP_WAITING', $swContent);

        foreach ([route('home'), route('public.store.index'), route('pwa.install'), route('portal.login')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('manifest.webmanifest', false)
                ->assertSee('apple-touch-icon.png', false)
                ->assertSee('css/pwa.css', false)
                ->assertSee('js/pwa.js', false)
                ->assertSee('Pular para o conteúdo principal');
        }
    }

    public function test_public_html_routes_with_csrf_or_session_state_send_no_store_private_for_guest_and_authenticated_tutors(): void
    {
        // 1. Visitante anônimo em / e /loja recebe HTML com CSRF e obrigatoriamente Cache-Control: no-store, private
        foreach ([route('home'), route('public.store.index'), route('public.store.product', $this->onlineProduct->id), route('pwa.install')] as $url) {
            $guestRes = $this->get($url);
            $guestRes->assertOk()
                ->assertSee('name="csrf-token"', false)
                ->assertSee('Portal do Tutor');

            $cc = strtolower((string) $guestRes->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $cc, "Public session HTML must send no-store: {$url}");
            $this->assertStringContainsString('private', $cc, "Public session HTML must send private: {$url}");
            $this->assertSame('no-cache', strtolower((string) $guestRes->headers->get('Pragma')), "Missing Pragma on {$url}");
        }

        // 2. Tutor A autenticado com item no carrinho acessando / e /loja recebe estado personalizado (Meu Portal + carrinho)
        //    e estritamente Cache-Control: no-store, private
        PortalCartItem::create([
            'tutor_id' => $this->tutorA->id,
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
            'pricing_mode' => 'unit',
        ]);

        $authHome = $this->actingAs($this->tutorA, 'tutor')->get(route('home'));
        $authHome->assertOk()
            ->assertSee('Meu Portal')
            ->assertSee('name="csrf-token"', false)
            ->assertSee('Abrir carrinho com 1 itens');
        $this->assertStringContainsString('no-store', strtolower((string) $authHome->headers->get('Cache-Control')));
        $this->assertStringContainsString('private', strtolower((string) $authHome->headers->get('Cache-Control')));

        $authStore = $this->actingAs($this->tutorA, 'tutor')->get(route('public.store.index'));
        $authStore->assertOk()
            ->assertSee('Meu Portal')
            ->assertSee('Ver Carrinho (1)')
            ->assertSee('name="csrf-token"', false);
        $this->assertStringContainsString('no-store', strtolower((string) $authStore->headers->get('Cache-Control')));
        $this->assertStringContainsString('private', strtolower((string) $authStore->headers->get('Cache-Control')));
    }

    public function test_offline_page_is_stateless_public_free_of_csrf_cookies_and_user_or_clinical_data(): void
    {
        PetExamResult::withoutBranch()->create([
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Exame Ultra Confidencial Offline',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => true,
        ]);

        // Visitante anônimo
        $guestRes = $this->get(route('pwa.offline'));
        $guestRes->assertOk()
            ->assertSee('Você está offline no momento')
            ->assertSee('Exigem conexão com a internet')
            ->assertSee('Tentar novamente')
            ->assertDontSee('csrf-token', false)
            ->assertDontSee('_token', false)
            ->assertDontSee('cdn.tailwindcss.com', false)
            ->assertDontSee('Meu Portal')
            ->assertDontSee('Helena PWA')
            ->assertDontSee('LunaSegura')
            ->assertDontSee('Exame Ultra Confidencial Offline');

        $this->assertStringContainsString('public', strtolower((string) $guestRes->headers->get('Cache-Control')));
        $this->assertEmpty($guestRes->headers->getCookies(), '/offline must not emit Set-Cookie headers');

        // Mesmo autenticado como Tutor A, /offline continua 100% estática, sem CSRF, sem cookies e sem dados privados
        $authRes = $this->actingAs($this->tutorA, 'tutor')->get(route('pwa.offline'));
        $authRes->assertOk()
            ->assertDontSee('csrf-token', false)
            ->assertDontSee('_token', false)
            ->assertDontSee('Meu Portal')
            ->assertDontSee('Helena PWA')
            ->assertDontSee('LunaSegura')
            ->assertDontSee('Exame Ultra Confidencial Offline');
        $this->assertEmpty($authRes->headers->getCookies(), '/offline must remain stateless even when tutor is authenticated');
    }

    public function test_install_page_provides_honest_cross_platform_guidance_and_no_store_headers(): void
    {
        $res = $this->get(route('pwa.install'));
        $res->assertOk()
            ->assertSee('Instale o Amigo Bicho no seu celular ou computador')
            ->assertSee('id="pwa-install-native-btn" hidden', false)
            ->assertSee('Safari (Instalação Manual)')
            ->assertSee('Adicionar à Tela de Início')
            ->assertSee('Windows e macOS')
            ->assertSee('não armazena offline', false)
            ->assertDontSee('cdn.tailwindcss.com', false);

        $cc = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cc);
        $this->assertStringContainsString('private', $cc);
    }

    public function test_pwa_health_endpoint_is_lightweight_and_never_cached(): void
    {
        $res = $this->getJson(route('pwa.health'));
        $res->assertOk()
            ->assertJson(['ok' => true, 'service' => 'amigo-bicho-pwa', 'version' => 'v1.1.0']);

        $cc = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cc);
    }

    public function test_all_portal_routes_emit_strict_no_store_private_headers_to_prevent_cache_leakage(): void
    {
        $privateUrls = [
            route('portal.login'),
            route('portal.dashboard'),
            route('portal.pets.index'),
            route('portal.pets.show', $this->petA->id),
            route('portal.pets.health', $this->petA->id),
            route('portal.appointments.index'),
            route('portal.vaccinations.index'),
            route('portal.exams.index'),
            route('portal.documents.index'),
            route('portal.store.index'),
            route('portal.cart.index'),
            route('portal.orders.index'),
            route('portal.invoices.index'),
            route('portal.notifications.index'),
            route('portal.account.show'),
        ];

        foreach ($privateUrls as $url) {
            $res = $url === route('portal.login')
                ? $this->get($url)
                : $this->actingAs($this->tutorA, 'tutor')->get($url);

            $res->assertOk();
            $cacheControl = strtolower((string) $res->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $cacheControl, "Missing no-store on {$url}");
            $this->assertStringContainsString('private', $cacheControl, "Missing private on {$url}");
            $this->assertSame('no-cache', strtolower((string) $res->headers->get('Pragma')), "Missing Pragma no-cache on {$url}");
        }
    }

    public function test_logout_triggers_pwa_cleanup_signal_revokes_access_and_isolates_user_switch_across_portal_and_public_home(): void
    {
        PortalCartItem::create([
            'tutor_id' => $this->tutorA->id,
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 1,
            'pricing_mode' => 'unit',
        ]);

        // Tutor A autenticado acessa / e /portal/dashboard
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Meu Portal')
            ->assertSee('Abrir carrinho com 1 itens');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('LunaSegura')
            ->assertDontSee('ThorSegundo');

        // Logout do Tutor A
        $logout = $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.logout'));

        $logout->assertRedirect(route('portal.login'))
            ->assertSessionHas('portal_logged_out', true);

        // Página de login pós-logout emite sinal de limpeza client-side
        $this->get(route('portal.login'))
            ->assertOk()
            ->assertSee('data-portal-logged-out="1"', false);

        // Após logout, acesso a / não exibe mais "Meu Portal" nem carrinho do Tutor A
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Portal do Tutor')
            ->assertDontSee('Meu Portal')
            ->assertDontSee('Abrir carrinho com 1 itens');

        // Acesso a rota privada redireciona para login
        $this->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));

        // Novo acesso pelo Tutor B no mesmo navegador nunca exibe dados ou carrinho do Tutor A
        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Meu Portal')
            ->assertDontSee('Abrir carrinho com 1 itens');

        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('ThorSegundo')
            ->assertDontSee('LunaSegura')
            ->assertDontSee('Helena PWA');
    }

    public function test_expired_portal_session_is_rejected_with_no_store_headers(): void
    {
        $sessionService = app(TutorSessionService::class);
        $plainToken = bin2hex(random_bytes(32));

        TutorPortalSession::create([
            'tutor_id' => $this->tutorA->id,
            'token_hash' => hash('sha256', $plainToken),
            'device_label' => 'Mobile PWA Expirado',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestAgent',
            'last_used_at' => now()->subDays(31),
            'expires_at' => now()->subMinute(),
        ]);

        $res = $this->withCookie($sessionService->cookieName(), $plainToken)
            ->get(route('portal.dashboard'));

        $res->assertRedirect(route('portal.login'));
        $this->assertStringContainsString('no-store', strtolower((string) $res->headers->get('Cache-Control')));
    }
}
