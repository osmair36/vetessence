<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

if (!function_exists('branding')) {
    function branding(string $key, $default = null)
    {
        return Setting::get('branding.' . $key, $default);
    }
}

if (!function_exists('branding_logo_url')) {
    function branding_logo_url(): string
    {
        $path = branding('logo_path');
        if ($path) {
            return asset($path);
        }
        return asset('img/logo-default.png');
    }
}

if (!function_exists('branding_sidebar_logo_url')) {
    function branding_sidebar_logo_url(): string
    {
        $path = branding('sidebar_logo_path');
        if ($path) {
            return asset($path);
        }
        return asset('img/logositebackft.png');
    }
}

if (!function_exists('branding_header_url')) {
    function branding_header_url(): string
    {
        $path = branding('header_path');
        if ($path && file_exists(public_path($path))) {
            return asset($path);
        }
        return asset('img/cabecalho-amigobicho.png');
    }
}

if (!function_exists('branding_header_base64')) {
    function branding_header_base64(): string
    {
        $path = branding('header_path', 'img/cabecalho-amigobicho.png');
        $fullPath = public_path($path);
        if (file_exists($fullPath)) {
            $type = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            $mime = ($type === 'jpg' || $type === 'jpeg') ? 'image/jpeg' : 'image/png';
            $data = file_get_contents($fullPath);
            return 'data:' . $mime . ';base64,' . base64_encode($data);
        }
        return '';
    }
}

if (!function_exists('branding_favicon_url')) {
    function branding_favicon_url(): string
    {
        $path = branding('favicon_path');
        if ($path && Storage::disk('public')->exists($path)) {
            return Storage::url($path);
        }
        return asset('favicon.ico');
    }
}

if (!function_exists('branding_css_vars')) {
    function branding_css_vars(): string
    {
        $primary = branding('primary_color', '#1E7E34');
        $sidebar = branding('sidebar_bg', '#132E27');
        $secondary = branding('secondary_color', '#F4A261');
        $accent = branding('accent_color', '#E76F51');
        return ":root { --brand-primary: {$primary}; --brand-primary-rgb: " . hex_to_rgb($primary) . "; --sidebar-bg: {$sidebar}; --brand-secondary: {$secondary}; --brand-accent: {$accent}; }";
    }
}

if (!function_exists('hex_to_rgb')) {
    function hex_to_rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return "{$r},{$g},{$b}";
    }
}

if (!function_exists('branding_clinic_name')) {
    function branding_clinic_name(): string
    {
        return branding('clinic_name', config('app.name', 'Amigo Bicho - Clínica Veterinária e Pet Shop'));
    }
}

if (!function_exists('notification_config')) {
    function notification_config(string $key, $default = null)
    {
        return Setting::get('notification_' . $key, $default);
    }
}

if (!function_exists('safe_return_to')) {
    function safe_return_to(?string $returnTo, string $fallbackUrl, ?int $petId = null, ?string $anchor = null, ?int $tutorId = null, ?int $appointmentId = null): string
    {
        $returnTo = is_string($returnTo) ? trim($returnTo) : '';

        if ($returnTo === 'pet' && $petId) {
            $url = route('pets.show', $petId);
            return $anchor ? $url . '#' . ltrim($anchor, '#') : $url;
        }

        if ($returnTo === 'tutor' && $tutorId) {
            $url = route('tutors.show', $tutorId);
            return $anchor ? $url . '#' . ltrim($anchor, '#') : $url;
        }

        if ($returnTo === 'appointment' && $appointmentId) {
            return route('appointments.show', $appointmentId);
        }

        if ($returnTo !== '' && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//')) {
            return $returnTo;
        }

        return $fallbackUrl;
    }
}

if (!function_exists('feature_enabled')) {
    function feature_enabled(string $feature, bool $default = true): bool
    {
        return (bool) config('features.' . $feature, $default);
    }
}

if (!function_exists('document_display_person')) {
    /**
     * Suprime rótulos genéricos de perfil de usuário (ex.: "Super Administrador", "Administrador")
     * em relatórios, formulários e PDFs gerados pelo sistema, preservando nomes reais de profissionais.
     */
    function document_display_person(?string $name, string $fallback = '-'): string
    {
        $clean = trim((string) ($name ?? ''));
        if ($clean === '') {
            return $fallback;
        }

        $normalized = mb_strtolower(\Illuminate\Support\Str::ascii($clean));
        $blockedProfiles = [
            'super administrador',
            'super-administrador',
            'super admin',
            'super-admin',
            'superadmin',
            'administrador',
            'admin',
            'usuario do sistema',
            'usuario',
            'sistema',
        ];

        if (in_array($normalized, $blockedProfiles, true)) {
            return $fallback;
        }

        return $clean;
    }
}
