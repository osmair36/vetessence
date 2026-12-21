{{-- Modais de Conta-Corrente do Tutor --}}
@can('tutor-account.credit')
<div class="modal fade" id="modalDepositCredit" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('tutors.account.credit', $tutor) }}" class="modal-content">
            @csrf
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i>Lançar Crédito Antecipado</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Valor (R$) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required placeholder="0,00">
                </div>
                <div class="form-group">
                    <label>Meio de Recebimento *</label>
                    <select name="payment_method" class="form-control" required>
                        <option value="dinheiro">Dinheiro</option>
                        <option value="pix">PIX</option>
                        <option value="cartao_debito">Cartão de Débito</option>
                        <option value="cartao_credito">Cartão de Crédito</option>
                        <option value="transferencia">Transferência</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <input type="text" name="description" class="form-control" maxlength="255" placeholder="Ex.: Crédito antecipado para banho e tosa">
                </div>
                <div class="form-group mb-0">
                    <label>Observação</label>
                    <textarea name="justification" class="form-control" rows="2" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check mr-1"></i>Confirmar Crédito</button>
            </div>
        </form>
    </div>
</div>

@if(($statement['account']['debit_owed'] ?? 0) > 0)
<div class="modal fade" id="modalSettleDebit" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('tutors.account.settle', $tutor) }}" class="modal-content">
            @csrf
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-hand-holding-usd mr-2"></i>Quitar Débito em Conta-Corrente</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small">
                    Saldo devedor atual: <strong class="text-danger">R$ {{ number_format($statement['account']['debit_owed'], 2, ',', '.') }}</strong>
                </div>
                <div class="form-group">
                    <label>Valor Pago (R$) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ number_format($statement['account']['debit_owed'], 2, '.', '') }}">
                </div>
                <div class="form-group">
                    <label>Forma de Pagamento *</label>
                    <select name="payment_method" class="form-control" required>
                        <option value="dinheiro">Dinheiro</option>
                        <option value="pix">PIX</option>
                        <option value="cartao_debito">Cartão de Débito</option>
                        <option value="cartao_credito">Cartão de Crédito</option>
                        <option value="transferencia">Transferência</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Observação</label>
                    <input type="text" name="description" class="form-control" maxlength="255" placeholder="Quitação parcial ou total">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-info btn-sm"><i class="fas fa-check mr-1"></i>Confirmar Quitação</button>
            </div>
        </form>
    </div>
</div>
@endif
@endcan

@can('tutor-account.debit')
<div class="modal fade" id="modalAuthorizeDebit" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('tutors.account.debit', $tutor) }}" class="modal-content">
            @csrf
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fas fa-minus-circle mr-2"></i>Autorizar Débito em Conta-Corrente</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Valor do Débito (R$) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required placeholder="0,00">
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <input type="text" name="description" class="form-control" maxlength="255" placeholder="Ex.: Acordo de pagamento posterior">
                </div>
                <div class="form-group mb-0">
                    <label>Justificativa Obrigatória (Auditoria) *</label>
                    <textarea name="justification" class="form-control" rows="2" required minlength="3" maxlength="500" placeholder="Motivo e autorização do débito"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-check mr-1"></i>Registrar Débito</button>
            </div>
        </form>
    </div>
</div>
@endcan

@can('tutor-account.adjust')
<div class="modal fade" id="modalAdjustment" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('tutors.account.adjust', $tutor) }}" class="modal-content">
            @csrf
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-balance-scale mr-2"></i>Ajuste Compensatório de Conta-Corrente</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Natureza do Ajuste *</label>
                    <select name="direction" class="form-control" required>
                        <option value="credit">Ajuste a Crédito (+ aumenta saldo do tutor)</option>
                        <option value="debit">Ajuste a Débito (− reduz saldo / gera débito)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Valor (R$) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required placeholder="0,00">
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <input type="text" name="description" class="form-control" maxlength="255" placeholder="Descrição resumida do ajuste">
                </div>
                <div class="form-group mb-0">
                    <label>Justificativa Obrigatória (Auditoria) *</label>
                    <textarea name="justification" class="form-control" rows="2" required minlength="3" maxlength="500" placeholder="Motivo obrigatório para o lançamento compensatório"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-dark btn-sm"><i class="fas fa-check mr-1"></i>Registrar Ajuste</button>
            </div>
        </form>
    </div>
</div>
@endcan
