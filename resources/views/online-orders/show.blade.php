@extends('layouts.adminlte', ['title' => 'Pedido #' . $order->order_number])

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 8px;">
    <div>
        <h4 class="mb-0">
            <i class="fab fa-whatsapp text-success mr-1"></i> Pedido #{{ $order->order_number }}
            <span class="badge badge-{{ $order->statusBadge() }} ml-1">{{ $order->statusLabel() }}</span>
        </h4>
        <small class="text-muted">
            Recebido em {{ $order->created_at->format('d/m/Y H:i') }} • Unidade: {{ $order->branch?->name ?? '-' }} • Origem: {{ strtoupper($order->origin) }}
        </small>
    </div>
    <div>
        <a href="{{ route('online-store.order.show', ['orderToken' => $order->public_token]) }}" target="_blank" class="btn btn-outline-info btn-sm">
            <i class="fas fa-external-link-alt mr-1"></i> Link do Tutor
        </a>
        <a href="{{ route('online-orders.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left mr-1"></i> Voltar
        </a>
    </div>
</div>

{{-- PAINEL ESPECIAL: Conferência Manual de Entrega (Opção A) --}}
@if($order->status === \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW)
<div class="card card-warning">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-map-marked-alt mr-1"></i> Conferência Manual de Entrega Pendente</h3>
    </div>
    <div class="card-body">
        <p><strong>Endereço informado pelo tutor:</strong> {{ $order->delivery_address }}</p>
        @if($order->delivery_notes)
            <p class="text-muted"><strong>Observações de entrega:</strong> {{ $order->delivery_notes }}</p>
        @endif
        <div class="row">
            <div class="col-md-6">
                <form method="POST" action="{{ route('online-orders.approve-delivery', $order) }}" class="border rounded p-3 bg-light">
                    @csrf
                    <h6 class="text-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> Aprovar Entrega e Liberar PIX</h6>
                    <div class="form-group">
                        <label class="small">Taxa fixa de entrega (R$)</label>
                        <input type="number" step="0.01" min="0" name="delivery_fee" class="form-control form-control-sm" value="{{ number_format((float)$order->delivery_fee, 2, '.', '') }}">
                    </div>
                    <div class="form-group">
                        <label class="small">Observação interna (opcional)</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Endereço confirmado na rota">
                    </div>
                    <button type="submit" class="btn btn-success btn-sm" {{ !$dynamicGateway ? 'disabled' : '' }}>
                        <i class="fas fa-qrcode mr-1"></i> Aprovar, Reservar (30 min) e Enviar PIX
                    </button>
                    @if(!$dynamicGateway)
                        <small class="d-block text-danger mt-1">Configure um gateway PIX Dinâmico ativo antes de aprovar.</small>
                    @endif
                </form>
            </div>
            <div class="col-md-6 mt-3 mt-md-0">
                <form method="POST" action="{{ route('online-orders.reject-delivery', $order) }}" class="border rounded p-3 bg-light">
                    @csrf
                    <h6 class="text-danger font-weight-bold"><i class="fas fa-times-circle mr-1"></i> Recusar Entrega</h6>
                    <div class="form-group">
                        <label class="small">Motivo da recusa *</label>
                        <input type="text" name="reason" class="form-control form-control-sm" required placeholder="Ex.: Endereço fora da área atendida para entrega">
                    </div>
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="fas fa-ban mr-1"></i> Não Autorizar Entrega e Cancelar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- PAINEL ESPECIAL: Pagamento PIX Atrasado --}}
@if($order->status === \App\Models\OnlineOrder::STATUS_PAID_LATE)
<div class="card card-danger">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-exclamation-triangle mr-1"></i> Pagamento PIX Recebido Após Expiração — Ação Administrativa Necessária</h3>
    </div>
    <div class="card-body">
        <p>{{ $order->late_payment_notes }}</p>
        <div class="d-flex flex-wrap" style="gap: 10px;">
            <form method="POST" action="{{ route('online-orders.regularize-late', $order) }}">
                @csrf
                <button type="submit" class="btn btn-success btn-sm">
                    <i class="fas fa-check mr-1"></i> Regularizar Pedido (efetivar estoque e agenda)
                </button>
            </form>
            <form method="POST" action="{{ route('online-orders.refund-late', $order) }}" onsubmit="return confirm('Confirma a solicitação de estorno PIX e cancelamento deste pedido?');">
                @csrf
                <input type="hidden" name="reason" value="Pagamento recebido após expiração — estorno solicitado.">
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="fas fa-undo mr-1"></i> Solicitar Estorno no PSP e Cancelar
                </button>
            </form>
        </div>
    </div>
</div>
@endif

<div class="row">
    {{-- Coluna Principal --}}
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-list mr-1"></i> Itens do Pedido</h3>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Descrição</th>
                            <th>Detalhes / Agendamento</th>
                            <th class="text-right">Qtd</th>
                            <th class="text-right">Unitário</th>
                            <th class="text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                        <tr>
                            <td>
                                <span class="badge badge-{{ $item->item_type === 'service' ? 'info' : 'success' }}">
                                    {{ $item->item_type === 'service' ? 'Serviço' : 'Produto' }}
                                </span>
                            </td>
                            <td><strong>{{ $item->description }}</strong></td>
                            <td class="small">
                                @if($item->item_type === 'service')
                                    {{ $item->scheduled_date?->format('d/m/Y') }} às {{ $item->scheduled_time }}
                                    @if($item->pet) • Pet: {{ $item->pet->name }} @endif
                                    @if($item->appointment_id)
                                        <div>
                                            <a href="{{ route('appointments.show', $item->appointment_id) }}" class="badge badge-success">
                                                Agendamento #{{ $item->appointment_id }}
                                            </a>
                                        </div>
                                    @endif
                                @else
                                    Unidade: {{ $item->unit ?: 'un' }}
                                @endif
                            </td>
                            <td class="text-right">{{ rtrim(rtrim(number_format((float)$item->quantity, 3, ',', '.'), '0'), ',') }}</td>
                            <td class="text-right">R$ {{ number_format((float)$item->unit_price, 2, ',', '.') }}</td>
                            <td class="text-right font-weight-bold">R$ {{ number_format((float)$item->subtotal, 2, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-right">Subtotal</td>
                            <td class="text-right">R$ {{ number_format((float)$order->subtotal, 2, ',', '.') }}</td>
                        </tr>
                        @if((float)$order->delivery_fee > 0)
                        <tr>
                            <td colspan="5" class="text-right">Taxa fixa de entrega</td>
                            <td class="text-right">R$ {{ number_format((float)$order->delivery_fee, 2, ',', '.') }}</td>
                        </tr>
                        @endif
                        <tr class="table-active">
                            <td colspan="5" class="text-right font-weight-bold">Total</td>
                            <td class="text-right font-weight-bold">R$ {{ number_format((float)$order->total, 2, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Ações Operacionais --}}
        @if(!empty($allowedTransitions))
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-tasks mr-1"></i> Ações Operacionais</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('online-orders.transition', $order) }}">
                    @csrf
                    <div class="form-group">
                        <label class="small">Observação da atualização (opcional)</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Ex.: Separado no balcão / Saiu com motoboy">
                    </div>
                    <div class="d-flex flex-wrap" style="gap: 8px;">
                        @foreach($allowedTransitions as $nextStatus)
                            @php
                                $btnClass = match($nextStatus) {
                                    \App\Models\OnlineOrder::STATUS_CANCELLED => 'btn-outline-danger',
                                    \App\Models\OnlineOrder::STATUS_COMPLETED => 'btn-dark',
                                    \App\Models\OnlineOrder::STATUS_READY_FOR_PICKUP, \App\Models\OnlineOrder::STATUS_OUT_FOR_DELIVERY => 'btn-success',
                                    default => 'btn-primary',
                                };
                            @endphp
                            <button type="submit" name="status" value="{{ $nextStatus }}" class="btn btn-sm {{ $btnClass }}">
                                {{ $statusLabels[$nextStatus] ?? $nextStatus }}
                            </button>
                        @endforeach
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- Histórico de Status --}}
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-history mr-1"></i> Histórico de Status</h3>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Data/Hora</th>
                            <th>Transição</th>
                            <th>Responsável</th>
                            <th>Observações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->statusHistories as $h)
                        <tr>
                            <td class="small">{{ $h->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td>
                                <span class="badge badge-secondary">{{ $statusLabels[$h->to_status] ?? $h->to_status }}</span>
                            </td>
                            <td class="small">{{ $h->user?->name ?? 'Sistema' }}</td>
                            <td class="small">{{ $h->notes ?: '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Coluna Lateral: Tutor, Financeiro e WhatsApp --}}
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-user mr-1"></i> Tutor &amp; Recebimento</h3></div>
            <div class="card-body small">
                <p class="mb-1"><strong>Tutor:</strong> {{ $order->tutor?->name }}</p>
                <p class="mb-1"><strong>Telefone:</strong> {{ $order->tutor?->phone ?: '-' }}</p>
                <p class="mb-1"><strong>Autorização WhatsApp:</strong>
                    <span class="badge badge-{{ $order->tutor?->canReceiveAutoWhatsApp() ? 'success' : 'secondary' }}">
                        {{ $order->tutor?->canReceiveAutoWhatsApp() ? 'Autorizado' : 'Não autorizado' }}
                    </span>
                </p>
                <hr>
                <p class="mb-1"><strong>Modalidade:</strong> {{ $order->fulfillmentLabel() }}</p>
                @if($order->delivery_address)
                    <p class="mb-1"><strong>Endereço:</strong> {{ $order->delivery_address }}</p>
                @endif
                @if($order->notes)
                    <p class="mb-0"><strong>Obs. do tutor:</strong> {{ $order->notes }}</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-file-invoice-dollar mr-1"></i> Financeiro &amp; PIX</h3></div>
            <div class="card-body small">
                @if($order->invoice)
                    <p class="mb-1">
                        <strong>Fatura:</strong>
                        <a href="{{ route('invoices.show', $order->invoice) }}">{{ $order->invoice->invoice_number }}</a>
                    </p>
                    @php
                        $invoiceStatusPt = match($order->invoice->status) {
                            'paid' => 'Paga',
                            'pending' => 'Pendente',
                            'cancelled' => 'Cancelada',
                            'overdue' => 'Vencida',
                            'partial' => 'Parcial',
                            default => ucfirst((string) $order->invoice->status),
                        };
                    @endphp
                    <p class="mb-1"><strong>Situação da Fatura:</strong> {{ $invoiceStatusPt }}</p>
                    <p class="mb-1"><strong>Pago em:</strong> {{ $order->invoice->paid_at?->format('d/m/Y H:i') ?? '-' }}</p>
                    <p class="mb-1"><strong>TXID PIX:</strong> <code>{{ $order->pix_txid ?: '-' }}</code></p>
                    <p class="mb-0"><strong>Reserva até:</strong> {{ $order->reserved_until?->format('d/m/Y H:i') ?? '-' }}</p>
                @else
                    <p class="text-muted mb-0">Fatura e cobrança PIX ainda não geradas (aguardando aprovação da entrega).</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fab fa-whatsapp text-success mr-1"></i> Notificações WhatsApp</h3></div>
            <div class="card-body p-2 small">
                @php
                    $logTypeLabels = [
                        'online_order_order_received' => 'Pedido recebido',
                        'online_order_delivery_approved_pix' => 'Entrega aprovada (PIX liberado)',
                        'online_order_pix_confirmed' => 'PIX confirmado',
                        'online_order_preparing' => 'Em preparação / atendimento',
                        'online_order_ready_for_pickup' => 'Pronto para retirada',
                        'online_order_out_for_delivery' => 'Saiu para entrega',
                        'online_order_completed' => 'Pedido concluído',
                        'online_order_cancelled_or_expired' => 'Pedido cancelado / expirado',
                    ];
                    $logStatusLabels = [
                        'sent' => 'Enviada',
                        'failed' => 'Falha no envio',
                        'skipped' => 'Não enviada',
                        'pending' => 'Pendente',
                    ];
                    $logProviderLabels = [
                        'none' => 'Sem envio',
                        'myzap' => 'MyZap',
                        'cloudapi' => 'WhatsApp Cloud API',
                        'whatsapp' => 'WhatsApp',
                        'zapi' => 'Z-API',
                        'weni' => 'Weni',
                        'twilio' => 'Twilio',
                    ];
                @endphp
                @forelse($order->notificationLogs as $log)
                    @php
                        $typeLabel = $logTypeLabels[$log->type] ?? $log->type;
                        $statusLabel = $logStatusLabels[$log->status] ?? $log->status;
                        $providerKey = strtolower((string) ($log->provider ?? ''));
                        $providerLabel = $logProviderLabels[$providerKey] ?? ($log->provider ?: 'WhatsApp');
                        $errorMsgPt = $log->error_message
                            ? str_replace(['(opt-in)', 'opt-in'], ['(autorização prévia)', 'autorização prévia'], $log->error_message)
                            : null;
                    @endphp
                    <div class="border-bottom py-1">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong>{{ $typeLabel }}</strong>
                            <span class="badge badge-{{ $log->status === 'sent' ? 'success' : ($log->status === 'skipped' ? 'secondary' : 'danger') }}">{{ $statusLabel }}</span>
                        </div>
                        <div class="text-muted">{{ $log->created_at?->format('d/m H:i') }} • {{ $providerLabel }}</div>
                        @if($errorMsgPt)
                            <div class="text-danger">{{ $errorMsgPt }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-muted mb-0">Nenhuma notificação registrada ainda.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
