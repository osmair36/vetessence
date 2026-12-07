@extends('layouts.adminlte', ['title' => 'Resultado de Exame — ' . ($examResult->exam_name ?? $attachment->original_name)])

@section('content')
<div class="card card-outline card-primary">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
        <div>
            <h3 class="card-title mb-0">
                <i class="fas fa-file-pdf text-danger mr-2"></i>
                <strong>{{ $examResult->exam_name ?? $attachment->original_name }}</strong>
                <span class="badge badge-light border ml-1">{{ $attachment->version_label }}</span>
                @if($examResult)
                    <span class="badge badge-{{ $examResult->category_badge }} ml-1">{{ $examResult->category_label }}</span>
                @endif
            </h3>
            <div class="small text-muted mt-1">
                <strong>Paciente:</strong> {{ $pet->name }}
                @if($examResult?->exam_date) • <strong>Data do exame:</strong> {{ $examResult->exam_date->format('d/m/Y') }} @endif
                @if($examResult?->laboratory_name) • <strong>Laboratório:</strong> {{ $examResult->laboratory_name }} @endif
                • <strong>Arquivo:</strong> {{ $attachment->original_name }} ({{ $attachment->formatted_size }})
            </div>
        </div>
        <div class="d-flex flex-wrap" style="gap: 6px;">
            <button type="button" onclick="printFullViewerPdf()" class="btn btn-sm btn-success">
                <i class="fas fa-print mr-1"></i> Imprimir
            </button>
            @can('download', $attachment)
            <a href="{{ $downloadUrl }}" class="btn btn-sm btn-primary">
                <i class="fas fa-download mr-1"></i> Baixar PDF
            </a>
            @endcan
            <a href="{{ $streamUrl }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-external-link-alt mr-1"></i> Abrir PDF Direto
            </a>
            <a href="{{ $backUrl }}" class="btn btn-sm btn-default">
                <i class="fas fa-arrow-left mr-1"></i> Voltar à Ficha
            </a>
        </div>
    </div>
    <div class="card-body p-0 bg-secondary" style="height: 80vh;">
        <iframe id="standalonePdfFrame" src="{{ $streamUrl }}" style="width: 100%; height: 100%; border: none;" title="Visualizador de Resultado de Exame"></iframe>
    </div>
    <div class="card-footer py-2 small text-muted d-flex justify-content-between flex-wrap">
        <span><i class="fas fa-lock mr-1"></i> Documento clínico privado — acesso autenticado e auditado.</span>
        <span>Se estiver em celular ou tablet e o PDF não renderizar acima, toque em <strong>Abrir PDF Direto</strong> ou <strong>Baixar PDF</strong>.</span>
    </div>
</div>
@endsection

@push('scripts')
<script>
function printFullViewerPdf() {
    var frame = document.getElementById('standalonePdfFrame');
    try {
        if (frame && frame.contentWindow) {
            frame.contentWindow.focus();
            frame.contentWindow.print();
            return;
        }
    } catch (e) {}
    window.open(@json($streamUrl), '_blank');
}
@if(request('print') == '1')
document.getElementById('standalonePdfFrame').addEventListener('load', function() {
    setTimeout(printFullViewerPdf, 350);
});
@endif
</script>
@endpush
