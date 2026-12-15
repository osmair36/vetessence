<?php

return [
    'otp' => [
        'length' => 6,
        'ttl_minutes' => (int) env('PORTAL_OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('PORTAL_OTP_MAX_ATTEMPTS', 5),
        'resend_cooldown_seconds' => (int) env('PORTAL_OTP_RESEND_COOLDOWN', 60),
        'lockout_seconds' => (int) env('PORTAL_OTP_LOCKOUT_SECONDS', 300),

        // Rate limiters independentes (por telefone normalizado e por IP)
        'rate_limit_phone_max' => (int) env('PORTAL_OTP_RATE_PHONE_MAX', 3),
        'rate_limit_phone_decay' => (int) env('PORTAL_OTP_RATE_PHONE_DECAY', 60),
        'rate_limit_ip_max' => (int) env('PORTAL_OTP_RATE_IP_MAX', 10),
        'rate_limit_ip_decay' => (int) env('PORTAL_OTP_RATE_IP_DECAY', 60),

        'verify_rate_limit_phone_max' => (int) env('PORTAL_OTP_VERIFY_PHONE_MAX', 5),
        'verify_rate_limit_ip_max' => (int) env('PORTAL_OTP_VERIFY_IP_MAX', 20),
    ],

    'session' => [
        'cookie_name' => env('PORTAL_SESSION_COOKIE', 'tutor_portal_session'),
        'ttl_days' => (int) env('PORTAL_SESSION_TTL_DAYS', 30),
        'same_site' => env('PORTAL_SESSION_SAME_SITE', 'lax'),
        'prune_after_days' => (int) env('PORTAL_AUTH_PRUNE_AFTER_DAYS', 7),
    ],

    'whatsapp' => [
        'otp_template_default' => env('PORTAL_WHATSAPP_OTP_TEMPLATE', 'tutor_login_otp'),
        'allow_secondary_phone' => (bool) env('PORTAL_OTP_ALLOW_SECONDARY_PHONE', true),
    ],

    'pets' => [
        'photo_disk' => 'private_pet_photos',
        'photo_max_kb' => (int) env('PORTAL_PET_PHOTO_MAX_KB', 4096),
        'photo_max_dimension' => (int) env('PORTAL_PET_PHOTO_MAX_DIM', 1024),
        'photo_allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'appointments' => [
        'min_lead_minutes' => (int) env('PORTAL_APPT_MIN_LEAD_MINUTES', 60),
        'min_cancel_hours' => (int) env('PORTAL_APPT_MIN_CANCEL_HOURS', 4),
        'max_advance_days' => (int) env('PORTAL_APPT_MAX_ADVANCE_DAYS', 60),
        'default_duration_minutes' => (int) env('PORTAL_APPT_DURATION_MINUTES', 30),
        'allowed_types' => [
            'consulta' => 'Consulta Veterinária',
            'retorno' => 'Retorno',
            'vacinacao' => 'Vacinação / Preventivo',
            'avaliacao' => 'Avaliação Geral',
        ],
    ],
];
