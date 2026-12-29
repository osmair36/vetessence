@extends('layouts.adminlte', ['title' => 'Configurações — Pedidos Online'])

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="fas fa-cog mr-1"></i> Configurações de Pedidos Online (WhatsApp)</h4>
    <a href="{{ route('online-orders.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i> Voltar aos Pedidos
    </a>
</div>

<form method="POST" action="{{ route('online-orders.settings.update') }}">
    @csrf
    @method('PUT')

    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-truck mr-1"></i> Entrega, Retirada e Taxa Fixa</h3></div>
                <div class="card-body">
                    <div class="custom-control custom-switch mb-2">
                        <input type="checkbox" class="custom-control-input" id="pickup_enabled" name="pickup_enabled" value="1" {{ $config['pickup_enabled'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="pickup_enabled">Habilitar retirada na clínica</label>
                    </div>

                    <div class="custom-control custom-switch mb-3">
                        <input type="checkbox" class="custom-control-input" id="delivery_enabled" name="delivery_enabled" value="1" {{ $config['delivery_enabled'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="delivery_enabled">Habilitar entrega (com conferência manual do endereço antes do PIX)</label>
                    </div>

                    <div class="form-group">
                        <label for="delivery_fee">Taxa fixa de entrega (R$)</label>
                        <input type="number" step="0.01" min="0" id="delivery_fee" name="delivery_fee" class="form-control" value="{{ number_format((float)$config['delivery_fee'], 2, '.', '') }}" required>
                    </div>

                    <div class="form-group">
                        <label>Unidades que oferecem Retirada</label>
                        @foreach($branches as $b)
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="pickup_branch_{{ $b->id }}" name="pickup_branch_ids[]" value="{{ $b->id }}" {{ in_array($b->id, $config['pickup_branch_ids'], true) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="pickup_branch_{{ $b->id }}">{{ $b->name }}</label>
                            </div>
                        @endforeach
                    </div>

                    <div class="form-group mb-0">
                        <label>Unidades que oferecem Entrega</label>
                        @foreach($branches as $b)
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="delivery_branch_{{ $b->id }}" name="delivery_branch_ids[]" value="{{ $b->id }}" {{ in_array($b->id, $config['delivery_branch_ids'], true) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="delivery_branch_{{ $b->id }}">{{ $b->name }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-clock mr-1"></i> Reserva e Agenda Online</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="reservation_ttl_minutes">Prazo de reserva de estoque e horário (minutos)</label>
                        <input type="number" min="5" max="180" id="reservation_ttl_minutes" name="reservation_ttl_minutes" class="form-control" value="{{ $config['reservation_ttl_minutes'] }}" required>
                        <small class="text-muted">Padrão aprovado: 30 minutos para conclusão do PIX.</small>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="business_hours_start">Início do expediente</label>
                            <input type="time" id="business_hours_start" name="business_hours_start" class="form-control" value="{{ $config['business_hours_start'] }}" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="business_hours_end">Fim do expediente</label>
                            <input type="time" id="business_hours_end" name="business_hours_end" class="form-control" value="{{ $config['business_hours_end'] }}" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="slot_interval_minutes">Intervalo entre horários (min)</label>
                            <input type="number" min="15" max="120" id="slot_interval_minutes" name="slot_interval_minutes" class="form-control" value="{{ $config['slot_interval_minutes'] }}" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="grooming_capacity">Capacidade simultânea Banho &amp; Tosa</label>
                            <input type="number" min="1" max="10" id="grooming_capacity" name="grooming_capacity" class="form-control" value="{{ $config['grooming_capacity'] }}" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fab fa-whatsapp text-success mr-1"></i> Notificações Automáticas WhatsApp</h3></div>
                <div class="card-body">
                    @php
                        $eventLabels = [
                            'order_received' => '1. Pedido recebido',
                            'delivery_approved_pix' => '2. Entrega aprovada (link PIX liberado)',
                            'pix_confirmed' => '3. PIX confirmado',
                            'preparing' => '4. Pedido em preparação / atendimento',
                            'ready_for_pickup' => '5. Pedido pronto para retirada',
                            'out_for_delivery' => '6. Pedido saiu para entrega',
                            'completed' => '7. Pedido concluído',
                            'cancelled_or_expired' => '8. Pedido cancelado ou expirado',
                        ];
                    @endphp
                    @foreach($eventLabels as $key => $label)
                        <div class="custom-control custom-switch mb-1">
                            <input type="checkbox" class="custom-control-input" id="evt_{{ $key }}" name="notify_events[{{ $key }}]" value="1" {{ !empty($config['notify_events'][$key]) ? 'checked' : '' }}>
                            <label class="custom-control-label" for="evt_{{ $key }}">{{ $label }}</label>
                        </div>
                    @endforeach
                    <small class="text-muted d-block mt-2">
                        Todas as mensagens respeitam a autorização expressa do tutor para envio automático pelo WhatsApp e evitam duplicidades automaticamente.
                    </small>

                    <hr>
                    <h6 class="font-weight-bold text-success"><i class="fas fa-shopping-cart mr-1"></i> Botão Padrão da Loja Online em Todas as Notificações</h6>
                    <input type="hidden" name="append_store_cta_default" value="0">
                    <div class="custom-control custom-switch mb-2">
                        <input type="checkbox" class="custom-control-input" id="append_store_cta_default" name="append_store_cta_default" value="1" {{ ($ctaConfig['enabled'] ?? false) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="append_store_cta_default">
                            Incluir automaticamente botão em destaque de Compras/Agendamentos em todas as notificações WhatsApp (vacinas, aniversários, banho &amp; tosa, consultas, vermífugos e antiparasitários)
                        </label>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-0">
                            <label class="small" for="store_cta_button_text">Texto do botão (máx. 25 caracteres)</label>
                            <input type="text" id="store_cta_button_text" name="store_cta_button_text" class="form-control form-control-sm" maxlength="25" value="{{ $ctaConfig['button_text'] ?? 'Comprar / Agendar Online' }}">
                        </div>
                        <div class="form-group col-md-6 mb-0">
                            <label class="small" for="store_cta_footer_text">Rodapé do botão (máx. 60 caracteres)</label>
                            <input type="text" id="store_cta_footer_text" name="store_cta_footer_text" class="form-control form-control-sm" maxlength="60" value="{{ $ctaConfig['footer_text'] ?? 'Aproveite para adquirir produtos e agendar serviços pelo WhatsApp' }}">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="text-right mb-4">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Configurações</button>
    </div>
</form>
@endsection
