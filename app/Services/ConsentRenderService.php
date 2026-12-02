<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;

class ConsentRenderService
{
    public const ALLOWED_HTML_TAGS = '<p><br><strong><b><em><i><u><s><h1><h2><h3><h4><h5><h6><ul><ol><li><blockquote><hr><span><div><table><thead><tbody><tr><th><td>';

    /**
     * Catálogo de variáveis disponíveis para modelos de termos de consentimento.
     *
     * @return array<string, string>
     */
    public static function availableVariables(): array
    {
        return [
            '{pet_name}' => 'Nome do animal',
            '{pet_species}' => 'Espécie do animal',
            '{pet_breed}' => 'Raça do animal',
            '{pet_gender}' => 'Sexo do animal',
            '{pet_age}' => 'Idade do animal',
            '{tutor_name}' => 'Nome do tutor / responsável',
            '{tutor_document}' => 'CPF ou RG do tutor',
            '{tutor_cpf}' => 'CPF do tutor',
            '{tutor_rg}' => 'RG do tutor',
            '{tutor_phone}' => 'Telefone do tutor',
            '{tutor_address}' => 'Endereço do tutor',
            '{clinic_name}' => 'Nome da clínica',
            '{clinic_cnpj}' => 'CNPJ da clínica',
            '{clinic_phone}' => 'Telefone da clínica',
            '{clinic_address}' => 'Endereço da clínica',
            '{vet_name}' => 'Nome do veterinário',
            '{vet_crmv}' => 'CRMV do veterinário',
            '{date}' => 'Data atual (dd/mm/aaaa)',
            '{datetime}' => 'Data e hora atuais',
            '{destination}' => 'Destino (quando aplicável)',
        ];
    }

    /**
     * Substitui variáveis no conteúdo HTML do modelo com dados reais do atendimento.
     */
    public function resolveVariables(
        string $html,
        ?Pet $pet = null,
        ?Tutor $tutor = null,
        ?User $vet = null,
        ?Branch $branch = null,
        array $overrides = []
    ): string {
        $tutor = $tutor ?? $pet?->tutors?->first();
        $branch = $branch ?? Branch::where('is_active', true)->first();

        $genderLabel = match (strtolower((string) ($pet?->gender ?? ''))) {
            'male', 'm', 'macho' => 'Macho',
            'female', 'f', 'femea', 'fêmea' => 'Fêmea',
            default => 'não informado',
        };

        $tutorAddress = $tutor
            ? trim(implode(', ', array_filter([
                $tutor->address ?? null,
                $tutor->number ?? null,
                $tutor->neighborhood ?? null,
                $tutor->city ?? null,
            ])))
            : '';

        $branchAddress = $branch
            ? trim(implode(', ', array_filter([
                $branch->address ?? null,
                $branch->number ?? null,
                $branch->neighborhood ?? null,
                trim(($branch->city ?? '') . ($branch->state ? '/' . $branch->state : '')),
            ])))
            : '';

        $clientName = $overrides['client_name'] ?? $tutor?->name ?? 'não informado';
        $clientDocument = $overrides['client_document'] ?? ($tutor?->cpf ?: ($tutor?->rg ?: 'não informado'));

        $replacements = [
            '{pet_name}' => e($pet?->name ?? 'não informado'),
            '{pet_species}' => e(ucfirst((string) ($pet?->species ?? 'não informada'))),
            '{pet_breed}' => e($pet?->breed ?: 'SRD'),
            '{pet_gender}' => e($genderLabel),
            '{pet_age}' => e($pet?->age ?? 'não informada'),
            '{tutor_name}' => e($clientName),
            '{tutor_document}' => e($clientDocument),
            '{tutor_cpf}' => e($tutor?->cpf ?: 'não informado'),
            '{tutor_rg}' => e($tutor?->rg ?: 'não informado'),
            '{tutor_phone}' => e($tutor?->phone ?: 'não informado'),
            '{tutor_address}' => e($tutorAddress ?: 'não informado'),
            '{clinic_name}' => e(branding_clinic_name()),
            '{clinic_cnpj}' => e($branch?->cnpj ?: '-'),
            '{clinic_phone}' => e($branch?->phone ?: '-'),
            '{clinic_address}' => e($branchAddress ?: '-'),
            '{vet_name}' => e($vet?->name ?? 'não informado'),
            '{vet_crmv}' => e($vet?->crmv ?? '-'),
            '{date}' => now()->format('d/m/Y'),
            '{datetime}' => now()->format('d/m/Y H:i'),
            '{destination}' => e($overrides['destination'] ?? '________________'),
        ];

        $resolved = str_replace(array_keys($replacements), array_values($replacements), $html);

        return $this->sanitizeHtml($resolved);
    }

    /**
     * Remove scripts, manipuladores inline e tags inseguras preservando formatação rica do documento.
     */
    public function sanitizeHtml(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Remove blocos <script> e <style> completos
        $clean = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        // Remove ícones FontAwesome soltos que porventura tenham sido copiados da UI
        $clean = preg_replace('#<i\b[^>]*class=["\'][^"\']*\bfa[srbld]?\b[^"\']*["\'][^>]*>\s*</i>#is', '', $clean) ?? $clean;
        // Mantém apenas tags de formatação permitidas
        $clean = strip_tags($clean, self::ALLOWED_HTML_TAGS);
        // Remove atributos on* (onclick, onerror, etc.) e javascript:
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/javascript\s*:/i', '', $clean) ?? $clean;

        return trim($clean);
    }
}
