<?php

namespace App\Services;

use App\Models\DrugInteraction;
use Illuminate\Support\Collection;

class DrugInteractionService
{
    private const SEVERITY_ORDER = [
        'contraindicated' => 1,
        'major' => 2,
        'high' => 2,
        'moderate' => 3,
        'minor' => 4,
        'low' => 4,
    ];

    /**
     * Verifica interações entre uma lista de nomes de medicamentos (case-insensitive)
     * e ordena da gravidade mais crítica para a menor.
     */
    public function check($drugs): Collection
    {
        $drugs = collect($drugs)
            ->map(fn ($d) => mb_strtolower(trim((string) $d)))
            ->filter(fn ($d) => $d !== '')
            ->unique()
            ->values();

        $interactions = collect();

        if ($drugs->count() < 2) {
            return $interactions;
        }

        $all = DrugInteraction::active()->get();

        for ($i = 0; $i < $drugs->count(); $i++) {
            for ($j = $i + 1; $j < $drugs->count(); $j++) {
                $a = $drugs[$i];
                $b = $drugs[$j];

                $match = $all->first(function ($interaction) use ($a, $b) {
                    $ia = mb_strtolower(trim((string) $interaction->drug_a));
                    $ib = mb_strtolower(trim((string) $interaction->drug_b));

                    return ($ia === $a && $ib === $b)
                        || ($ia === $b && $ib === $a)
                        || (str_contains($a, $ia) && str_contains($b, $ib))
                        || (str_contains($a, $ib) && str_contains($b, $ia));
                });

                if ($match) {
                    $interactions->push($match);
                }
            }
        }

        return $interactions
            ->unique('id')
            ->sortBy(fn ($i) => self::SEVERITY_ORDER[mb_strtolower((string) $i->severity)] ?? 9)
            ->values();
    }

    /**
     * Retorna todas as interações conhecidas de um fármaco (case-insensitive, SQLite + MySQL).
     */
    public function forDrug(string $drugName): Collection
    {
        $normalized = mb_strtolower(trim($drugName));

        return DrugInteraction::active()
            ->where(function ($q) use ($normalized) {
                $q->whereRaw('LOWER(drug_a) = ?', [$normalized])
                    ->orWhereRaw('LOWER(drug_b) = ?', [$normalized]);
            })
            ->get();
    }

    /**
     * Verifica interação entre um par específico de fármacos (case-insensitive em SQLite e MySQL).
     */
    public function between(string $drugA, string $drugB): ?DrugInteraction
    {
        $a = mb_strtolower(trim($drugA));
        $b = mb_strtolower(trim($drugB));

        return DrugInteraction::active()
            ->where(function ($q) use ($a, $b) {
                $q->where(function ($q2) use ($a, $b) {
                    $q2->whereRaw('LOWER(drug_a) = ?', [$a])->whereRaw('LOWER(drug_b) = ?', [$b]);
                })->orWhere(function ($q2) use ($a, $b) {
                    $q2->whereRaw('LOWER(drug_a) = ?', [$b])->whereRaw('LOWER(drug_b) = ?', [$a]);
                });
            })
            ->first();
    }
}
