<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feature Flags de Módulos do Sistema
    |--------------------------------------------------------------------------
    | Permite ativar ou desativar módulos na interface, rotas e rotinas
    | agendadas preservando integralmente tabelas e registros históricos.
    */
    'pet_transports' => (bool) env('FEATURE_PET_TRANSPORTS', false),
    'boardings' => (bool) env('FEATURE_BOARDINGS', false),
    'pre_anesthetic_evaluations' => (bool) env('FEATURE_PRE_ANESTHETIC_EVALUATIONS', false),
    'convenios' => (bool) env('FEATURE_CONVENIOS', false),
    'staff_schedules' => (bool) env('FEATURE_STAFF_SCHEDULES', false),
    'on_call' => (bool) env('FEATURE_ON_CALL', false),
    'staff_time_off' => (bool) env('FEATURE_STAFF_TIME_OFF', true),
];
