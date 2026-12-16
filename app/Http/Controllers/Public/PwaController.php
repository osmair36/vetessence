<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PwaController extends Controller
{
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

    public function install(): Response
    {
        return response()
            ->view('public.install', [
                'title' => 'Instalar Aplicativo (PWA)',
                'clinicName' => branding('clinic_name', 'Amigo Bicho'),
            ])
            ->header('Cache-Control', 'public, max-age=600');
    }

    public function health(): JsonResponse
    {
        return response()
            ->json([
                'ok' => true,
                'service' => 'amigo-bicho-pwa',
                'version' => 'v1.0.0',
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
