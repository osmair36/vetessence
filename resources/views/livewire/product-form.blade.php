<div>
    <form wire:submit.prevent="save">
        <div class="alert alert-light border py-2 mb-3 small text-muted">
            <i class="fas fa-info-circle text-primary mr-1"></i>
            Apenas o <strong>Nome do Produto</strong> é obrigatório. Preencha os demais campos conforme a necessidade (ex.: validade, lote, princípio ativo, preço ou estoque).
        </div>

        <div class="row">
            <div class="col-md-7">
                <div class="form-group">
                    <label>Nome do Produto *</label>
                    <input type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" placeholder="Ex: Simparic 20mg, Coleira Antipulgas, Drontal Plus..." required>
                    @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-5">
                <div class="form-group">
                    <label>Tipo de Produto</label>
                    <select wire:model="product_type" class="form-control @error('product_type') is-invalid @enderror">
                        <option value="">— Opcional —</option>
                        @foreach(\App\Models\Product::PRODUCT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                    @error('product_type') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Fabricante / Laboratório</label>
                    <input type="text" wire:model="manufacturer" class="form-control @error('manufacturer') is-invalid @enderror" placeholder="Ex: Zoetis, Elanco, MSD, Virbac">
                    @error('manufacturer') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Princípio Ativo</label>
                    <input type="text" wire:model="active_ingredient" class="form-control @error('active_ingredient') is-invalid @enderror" placeholder="Ex: Sarolaner, Afoxolaner, Praziquantel">
                    @error('active_ingredient') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Apresentação</label>
                    <input type="text" wire:model="presentation" class="form-control @error('presentation') is-invalid @enderror" placeholder="Ex: Comprimido mastigável, Coleira, Pipeta, Frasco">
                    @error('presentation') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Forma de Utilização</label>
                    <input type="text" wire:model="usage_instructions" class="form-control @error('usage_instructions') is-invalid @enderror" placeholder="Ex: Via oral 1 comp. a cada 35 dias, uso tópico...">
                    @error('usage_instructions') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        {{-- Lote e Validade (Controle de Vencimento com 3 Avisos) --}}
        <div class="border rounded p-2 mb-3 bg-light">
            <small class="font-weight-bold text-primary d-block mb-2">
                <i class="fas fa-calendar-times mr-1"></i> Controle de Validade e Lote (os 3 avisos automáticos disparam com base na data de validade)
            </small>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Data de Validade</label>
                        <input type="date" wire:model="expiration_date" class="form-control form-control-sm @error('expiration_date') is-invalid @enderror">
                        @error('expiration_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Lote</label>
                        <input type="text" wire:model="batch_number" class="form-control form-control-sm" placeholder="Nº do lote">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Partida</label>
                        <input type="text" wire:model="lot_number" class="form-control form-control-sm" placeholder="Nº da partida">
                    </div>
                </div>
            </div>
        </div>

        {{-- Esquema de Doses e Reaplicação Automática (Opcional — válido para TODOS os produtos) --}}
        <div class="border rounded p-2 mb-3" style="background: #f4f8ff; border-color: #cfe2ff !important;">
            <small class="font-weight-bold text-primary d-block mb-2">
                <i class="fas fa-calendar-check mr-1"></i> Esquema de Doses e Reaplicação Automática <span class="font-weight-normal text-muted">(opcional — vacinas, vermífugos, antiparasitários ou medicamentos)</span>
            </small>
            <div class="row">
                <div class="col-md-5">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Modo do Esquema</label>
                        <select wire:model.live="dose_schedule_mode" class="form-control form-control-sm @error('dose_schedule_mode') is-invalid @enderror">
                            <option value="">— Automático / Sem esquema —</option>
                            @foreach(\App\Models\Product::SCHEDULE_MODES as $mKey => $mLabel)
                                <option value="{{ $mKey }}">{{ $mLabel }}</option>
                            @endforeach
                        </select>
                        @error('dose_schedule_mode') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Qtd. Doses</label>
                        <input type="number" min="1" max="24" wire:model="total_doses" class="form-control form-control-sm @error('total_doses') is-invalid @enderror" placeholder="Ex: 3">
                        @error('total_doses') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Intervalo</label>
                        <input type="number" min="1" max="3650" wire:model="reapplication_interval" class="form-control form-control-sm @error('reapplication_interval') is-invalid @enderror" placeholder="Ex: 21">
                        @error('reapplication_interval') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Unidade</label>
                        <select wire:model="reapplication_unit" class="form-control form-control-sm @error('reapplication_unit') is-invalid @enderror">
                            <option value="">— Unidade —</option>
                            <option value="days">Dias</option>
                            <option value="weeks">Semanas</option>
                            <option value="months">Meses</option>
                        </select>
                        @error('reapplication_unit') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Espécie Indicada</label>
                        <select wire:model="target_species" class="form-control form-control-sm">
                            <option value="">Todas as espécies</option>
                            @foreach((config('species_active', config('species')) ?? []) as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Reforço pós-série <small class="text-muted">(opcional)</small></label>
                        <input type="number" min="1" max="3650" wire:model="booster_interval_value" class="form-control form-control-sm @error('booster_interval_value') is-invalid @enderror" placeholder="Ex: 12 (anual)">
                        @error('booster_interval_value') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group mb-1">
                        <label class="small mb-1">Unidade do Reforço</label>
                        <select wire:model="booster_interval_unit" class="form-control form-control-sm @error('booster_interval_unit') is-invalid @enderror">
                            <option value="">— Sem reforço —</option>
                            <option value="days">Dias</option>
                            <option value="weeks">Semanas</option>
                            <option value="months">Meses</option>
                        </select>
                        @error('booster_interval_unit') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
            <div class="mt-2">
                <div class="custom-control custom-switch">
                    <input type="checkbox" wire:model="auto_schedule_remaining_doses" class="custom-control-input" id="prodAutoScheduleDoses">
                    <label class="custom-control-label small" for="prodAutoScheduleDoses">
                        Projetar e agendar automaticamente as doses restantes ao lançar a 1ª aplicação
                    </label>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>SKU / Código <small class="text-muted">(opcional)</small></label>
                    <input type="text" wire:model="sku" class="form-control @error('sku') is-invalid @enderror" placeholder="Opcional">
                    @error('sku') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Categoria</label>
                    <x-tom-select wire="category_id" :value="$category_id">
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </x-tom-select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Fornecedor</label>
                    <x-tom-select wire="supplier_id" :value="$supplier_id">
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                        @endforeach
                    </x-tom-select>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>{{ $productId ? 'Quantidade em Estoque' : 'Estoque Inicial' }} <small class="text-muted">(opcional)</small></label>
                    <input type="number" wire:model.live="stock" class="form-control @error('stock') is-invalid @enderror" min="0" step="any" placeholder="0">
                    @error('stock') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    @if($productId)
                        <small class="form-text text-muted">Ao alterar, o sistema registra o ajuste automaticamente no histórico.</small>
                    @endif
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Preço de Custo <small class="text-muted">(opcional)</small></label>
                    <div class="input-group">
                        <div class="input-group-prepend"><span class="input-group-text">R$</span></div>
                        <input type="number" wire:model="cost_price" class="form-control @error('cost_price') is-invalid @enderror" step="0.01" min="0" placeholder="Opcional">
                    </div>
                    @error('cost_price') <span class="invalid-feedback d-block">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Preço de Venda <small class="text-muted">(opcional)</small></label>
                    <div class="input-group">
                        <div class="input-group-prepend"><span class="input-group-text">R$</span></div>
                        <input type="number" wire:model.live="sale_price" class="form-control @error('sale_price') is-invalid @enderror" step="0.01" min="0" placeholder="Opcional">
                    </div>
                    @error('sale_price') <span class="invalid-feedback d-block">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <details class="border rounded p-2 mb-3">
            <summary class="small font-weight-bold text-muted" style="cursor: pointer;">
                <i class="fas fa-sliders-h mr-1"></i> Unidades e Fracionamento (Opcional)
            </summary>
            <div class="mt-2">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Unidade de estoque</label>
                            <select wire:model="stock_unit" class="form-control form-control-sm">
                                <option value="un">Unidade</option><option value="ml">ml</option><option value="mg">mg</option><option value="g">g</option><option value="comprimido">Comprimido</option><option value="dose">Dose</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Unidade de dispensação</label>
                            <select wire:model="dispensing_unit" class="form-control form-control-sm">
                                <option value="">Igual à unidade de estoque</option><option value="ml">ml</option><option value="mg">mg</option><option value="g">g</option><option value="comprimido">Comprimido</option><option value="dose">Dose</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4"><label class="small mb-1">Conteúdo da embalagem</label><input type="number" step="0.0001" min="0.0001" wire:model="package_quantity" class="form-control form-control-sm" placeholder="1"></div>
                    <div class="col-md-4"><label class="small mb-1">Custo fracionado</label><input type="number" step="0.0001" min="0" wire:model="fractional_cost_price" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="small mb-1">Venda fracionada</label><input type="number" step="0.0001" min="0" wire:model="fractional_sale_price" class="form-control form-control-sm"></div>
                </div>
                <div class="row mt-2">
                    <div class="col-md-4"><div class="custom-control custom-switch"><input type="checkbox" wire:model="allows_fractional" class="custom-control-input" id="prodFractional"><label class="custom-control-label small" for="prodFractional">Permitir fracionamento</label></div></div>
                    <div class="col-md-4"><div class="custom-control custom-switch"><input type="checkbox" wire:model="requires_container_tracking" class="custom-control-input" id="prodContainer"><label class="custom-control-label small" for="prodContainer">Rastrear recipiente</label></div></div>
                    <div class="col-md-2"><label class="small mb-1">Após abertura (d)</label><input type="number" min="1" wire:model="opened_use_days" class="form-control form-control-sm" placeholder="5"></div>
                    <div class="col-md-2"><label class="small mb-1">Reconstituição (d)</label><input type="number" min="1" wire:model="reconstituted_use_days" class="form-control form-control-sm" placeholder="5"></div>
                </div>
            </div>
        </details>

        <div class="form-group">
            <label>Observações</label>
            <textarea wire:model="description" rows="2" class="form-control" placeholder="Observações gerais sobre o produto (opcional)"></textarea>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model="is_active" class="custom-control-input" id="prodIsActive">
                        <label class="custom-control-label" for="prodIsActive">Ativo</label>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model.live="available_online" class="custom-control-input" id="prodAvailableOnline">
                        <label class="custom-control-label" for="prodAvailableOnline">
                            <i class="fab fa-whatsapp text-success mr-1"></i>Disponibilizar para pedidos pelo WhatsApp
                        </label>
                    </div>
                    @if($available_online)
                        @php
                            $stockNum = (float) ($stock === '' || $stock === null ? 0 : $stock);
                            $priceNum = (float) ($sale_price === '' || $sale_price === null ? 0 : $sale_price);
                            $fracPriceNum = ($allows_fractional && $fractional_sale_price !== '' && $fractional_sale_price !== null) ? (float) $fractional_sale_price : 0;
                            $onlineWarnings = [];
                            if (!$is_active) $onlineWarnings[] = 'marcar como Ativo';
                            if ($stockNum <= 0) $onlineWarnings[] = 'informar Quantidade em Estoque maior que 0';
                            if ($priceNum <= 0 && $fracPriceNum <= 0) $onlineWarnings[] = 'informar Preço de Venda maior que R$ 0,00';
                        @endphp
                        @if(!empty($onlineWarnings))
                            <div class="alert alert-warning py-1 px-2 mt-2 mb-0 small">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                Para aparecer na loja do WhatsApp, falta: <strong>{{ implode(' e ', $onlineWarnings) }}</strong>.
                            </div>
                        @else
                            <small class="text-success d-block mt-1">
                                <i class="fas fa-check-circle mr-1"></i>Pronto! Este produto aparecerá no catálogo online do WhatsApp.
                            </small>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        <div class="text-right">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Produto</button>
        </div>
    </form>
</div>
