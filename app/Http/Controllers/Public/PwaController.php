<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PwaController extends Controller
{
    /**
     * Página /offline: 100% pública, estática, sem CSRF, sem sessão e sem dados de usuário.
     */
    public function offline(): Response
    {
        $branch = Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();

        return response()
            ->view('public.offline', [
                'clinicName' => branding('clinic_name', 'Amigo Bicho'),
                'clinicPhone' => $branch?->phone,
                'clinicCity' => $branch ? trim(implode(' — ', array_filter([$branch->city, $branch->state]))) : null,
            ])
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Guia de instalação: utiliza layouts.public (com CSRF e estado de sessão no cabeçalho),
     * portanto nunca deve ser armazenado em cache público ou pelo Service Worker.
     */
    public function install(): Response
    {
        return response()
            ->view('public.install', [
                'title' => 'Instalar Aplicativo (PWA)',
                'clinicName' => branding('clinic_name', 'Amigo Bicho'),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function health(): JsonResponse
    {
        return response()
            ->json([
                'ok' => true,
                'service' => 'amigo-bicho-pwa',
                'version' => 'v1.1.0',
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
