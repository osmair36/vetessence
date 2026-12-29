<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

class WhatsappStatusButton extends Component
{
    public bool $canManage;

    public string $statusUrl;

    public string $connectUrl;

    public string $disconnectUrl;

    public function __construct()
    {
        $this->canManage = Gate::allows('configuracoes');
        $this->statusUrl = route('myzap.global-status');
        $this->connectUrl = route('configuracoes.notificacoes.index', ['tab' => 'whatsapp']);
        $this->disconnectUrl = route('configuracoes.notificacoes.myzap.desconectar');
    }

    public function render(): View
    {
        return view('components.whatsapp-status-button');
    }
}
