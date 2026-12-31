@extends('layouts.adminlte', ['title' => $product->name])

@section('content')
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-body">
                <div class="row">
                    <div class="col-6">
                        <small class="text-muted text-uppercase">SKU</small>
                        <p class="font-monospace">{{ $product->sku ?: '-' }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Estoque</small>
                        <p class="{{ $product->isLowStock ? 'text-danger font-weight-bold' : '' }}">{{ $product->formatted_stock }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Preço Custo</small>
                        <p>{{ $product->cost_price !== null ? 'R$ ' . number_format((float) $product->cost_price, 2, ',', '.') : '-' }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Preço Venda</small>
                        <p class="font-weight-bold">{{ $product->sale_price !== null ? 'R$ ' . number_format((float) $product->sale_price, 2, ',', '.') : '-' }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Margem</small>
                        <p>{{ number_format($product->margin, 1) }}%</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Estoque Mín.</small>
                        <p>{{ $product->min_stock }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Validade</small>
                        <p>{{ $product->expiration_date ? $product->expiration_date->format('d/m/Y') : '-' }}</p>
                    </div>
                    <div class="col-6">
                        <small class="text-muted text-uppercase">Categoria</small>
                        <p>{{ $product->category->name ?? '-' }}</p>
                    </div>
                    <div class="col-12 mt-1">
                        <small class="text-muted text-uppercase">Pedidos Online (WhatsApp)</small>
                        <p class="mb-0">
                            @if($product->available_online)
                                <span class="badge badge-success"><i class="fab fa-whatsapp mr-1"></i>Disponível para pedidos pelo WhatsApp</span>
                            @else
                                <span class="badge badge-secondary">Não disponível online</span>
                            @endif
                        </p>
                    </div>
                    @if($product->dose_schedule_summary)
                    <div class="col-12 mt-1">
                        <small class="text-muted text-uppercase">Esquema de Doses / Reaplicação</small>
                        <p class="mb-0">
                            <span class="badge badge-info"><i class="fas fa-calendar-check mr-1"></i>{{ $product->dose_schedule_summary }}</span>
                            @if($product->auto_schedule_remaining_doses)
                                <small class="text-muted ml-1">(projeção automática ativa)</small>
                            @endif
                        </p>
                    </div>
                    @endif
                </div>
                @if($product->description)
                <hr>
                <small class="text-muted text-uppercase">Descrição</small>
                <p>{!! $product->description !!}</p>
                @endif
            </div>
        </div>
        <div class="d-flex justify-content-between mt-3">
            <a href="{{ route('products.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i>Voltar</a>
            <div>
                <a href="{{ route('products.edit', $product) }}" class="btn btn-primary"><i class="fas fa-edit mr-1"></i>Editar</a>
                <form action="{{ route('products.destroy', $product) }}" method="POST" class="d-inline ml-1" onsubmit="return confirm('Excluir o produto {{ addslashes($product->name) }}? Os históricos e lançamentos anteriores serão preservados.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger"><i class="fas fa-trash mr-1"></i>Excluir</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
