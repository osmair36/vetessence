<?php

namespace App\Services\Portal;

use App\Models\AuditLog;
use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use App\Support\SchemaCache as Schema;
use Illuminate\Validation\ValidationException;

class PortalPetService
{
    public function __construct(
        protected PortalPetPhotoService $photos,
        protected TutorPortalAuditLogger $audit
    ) {}

    /**
     * Verifica duplicidade por microchip (global) ou mesmo nome + espécie no cadastro do tutor.
     *
     * @return array{reason: string, pet: Pet}|null
     */
    public function findPotentialDuplicate(
        Tutor $tutor,
        string $name,
        string $species,
        ?string $microchip = null,
        ?int $ignorePetId = null
    ): ?array {
        $cleanMicrochip = trim((string) ($microchip ?? ''));
        if ($cleanMicrochip !== '') {
            $chipMatch = Pet::query()
                ->where('microchip_number', $cleanMicrochip)
                ->when($ignorePetId !== null, fn ($q) => $q->where('id', '!=', $ignorePetId))
                ->first();

            if ($chipMatch) {
                return [
                    'reason' => 'microchip',
                    'pet' => $chipMatch,
                ];
            }
        }

        $normalizedName = mb_strtolower(trim($name));
        $normalizedSpecies = mb_strtolower(trim($species));

        $sameNamePet = $tutor->pets()
            ->where('pets.is_active', true)
            ->when($ignorePetId !== null, fn ($q) => $q->where('pets.id', '!=', $ignorePetId))
            ->get()
            ->first(function (Pet $existing) use ($normalizedName, $normalizedSpecies) {
                return mb_strtolower(trim((string) $existing->name)) === $normalizedName
                    && mb_strtolower(trim((string) $existing->species)) === $normalizedSpecies;
            });

        if ($sameNamePet) {
            return [
                'reason' => 'name_species',
                'pet' => $sameNamePet,
            ];
        }

        return null;
    }

    public function createForTutor(Tutor $tutor, array $data, ?UploadedFile $photo = null, ?string $ip = null): Pet
    {
        $duplicate = $this->findPotentialDuplicate(
            $tutor,
            (string) $data['name'],
            (string) $data['species'],
            $data['microchip_number'] ?? null
        );

        if ($duplicate !== null) {
            if ($duplicate['reason'] === 'microchip') {
                throw ValidationException::withMessages([
                    'microchip_number' => 'Este número de microchip já está cadastrado em outro animal no sistema. Caso seja seu pet, solicite à clínica o vínculo ao seu cadastro.',
                ]);
            }

            throw ValidationException::withMessages([
                'name' => 'Você já possui um pet ativo com este nome e espécie ("' . $duplicate['pet']->name . '"). Abra a ficha existente para editar ou complementar os dados.',
            ]);
        }

        if ($photo) {
            $this->photos->validate($photo);
        }

        $pet = DB::transaction(function () use ($tutor, $data) {
            $attributes = [
                'name' => trim((string) $data['name']),
                'species' => $data['species'],
                'breed' => isset($data['breed']) && trim((string) $data['breed']) !== '' ? trim((string) $data['breed']) : null,
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'] ?? null,
                'color' => isset($data['color']) && trim((string) $data['color']) !== '' ? trim((string) $data['color']) : null,
                'coat' => isset($data['coat']) && trim((string) $data['coat']) !== '' ? trim((string) $data['coat']) : null,
                'size' => $data['size'] ?? null,
                'weight' => isset($data['weight']) && $data['weight'] !== '' ? $data['weight'] : null,
                'is_neutered' => (bool) ($data['is_neutered'] ?? false),
                'microchip_number' => isset($data['microchip_number']) && trim((string) $data['microchip_number']) !== ''
                    ? trim((string) $data['microchip_number'])
                    : null,
                'portal_notes' => isset($data['portal_notes']) && trim((string) $data['portal_notes']) !== ''
                    ? trim((string) $data['portal_notes'])
                    : null,
                'is_active' => true,
                'created_at_branch_id' => $tutor->created_at_branch_id,
                'created_via_portal' => true,
                'portal_review_status' => Pet::PORTAL_REVIEW_PENDING,
            ];

            $pet = Pet::create($attributes);

            $pivotData = [
                'is_primary' => true,
                'relationship' => 'proprietário',
            ];
            if (Schema::hasColumn('pet_tutor', 'can_edit')) {
                $pivotData['can_edit'] = true;
            }

            $pet->tutors()->attach($tutor->id, $pivotData);

            return $pet;
        });

        if ($photo) {
            $this->photos->store($pet, $photo);
        }

        $this->audit->log('portal_pet_created', $tutor, [
            'pet_id' => $pet->id,
            'pet_name' => $pet->name,
            'species' => $pet->species,
            'portal_review_status' => $pet->portal_review_status,
        ], $ip);

        return $pet->fresh();
    }

    /**
     * Atualiza somente os campos permitidos ao tutor, preservando dados clínicos lançados pela equipe.
     */
    public function updateForTutor(
        Tutor $tutor,
        Pet $pet,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
        ?string $ip = null
    ): Pet {
        if ($photo) {
            $this->photos->validate($photo);
        }

        $isPending = $pet->isPendingPortalReview();
        $updates = [];

        if ($isPending) {
            // Cadastro ainda em análise pela clínica: tutor pode corrigir os dados básicos informados.
            $allowed = ['name', 'species', 'breed', 'gender', 'birth_date', 'color', 'coat', 'size', 'weight', 'is_neutered', 'microchip_number', 'portal_notes'];
            foreach ($allowed as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = is_string($data[$field]) ? (trim($data[$field]) === '' ? null : trim($data[$field])) : $data[$field];
                }
            }
            if (isset($updates['name']) || isset($updates['species']) || isset($updates['microchip_number'])) {
                $dup = $this->findPotentialDuplicate(
                    $tutor,
                    (string) ($updates['name'] ?? $pet->name),
                    (string) ($updates['species'] ?? $pet->species),
                    $updates['microchip_number'] ?? $pet->microchip_number,
                    $pet->id
                );
                if ($dup !== null) {
                    $errField = $dup['reason'] === 'microchip' ? 'microchip_number' : 'name';
                    $errMsg = $dup['reason'] === 'microchip'
                        ? 'Este número de microchip já está vinculado a outro animal.'
                        : 'Já existe outro pet ativo com este nome e espécie em seu cadastro.';
                    throw ValidationException::withMessages([$errField => $errMsg]);
                }
            }
        } else {
            // Pet já validado pela clínica: somente campos não-clínicos e complemento de campos vazios.
            foreach (['color', 'coat', 'portal_notes'] as $alwaysEditable) {
                if (array_key_exists($alwaysEditable, $data)) {
                    $val = $data[$alwaysEditable];
                    $updates[$alwaysEditable] = is_string($val) ? (trim($val) === '' ? null : trim($val)) : $val;
                }
            }

            // Campos descritivos que podem ser preenchidos pelo tutor APENAS se estiverem vazios no cadastro clínico.
            foreach (['breed', 'birth_date', 'size', 'microchip_number'] as $fillIfEmpty) {
                if (empty($pet->{$fillIfEmpty}) && array_key_exists($fillIfEmpty, $data) && !empty($data[$fillIfEmpty])) {
                    $val = is_string($data[$fillIfEmpty]) ? trim($data[$fillIfEmpty]) : $data[$fillIfEmpty];
                    if ($fillIfEmpty === 'microchip_number') {
                        $dup = $this->findPotentialDuplicate($tutor, $pet->name, $pet->species, (string) $val, $pet->id);
                        if ($dup && $dup['reason'] === 'microchip') {
                            throw ValidationException::withMessages([
                                'microchip_number' => 'Este número de microchip já está vinculado a outro animal.',
                            ]);
                        }
                    }
                    $updates[$fillIfEmpty] = $val;
                }
            }
        }

        $oldSnapshot = [];
        $newSnapshot = [];
        foreach ($updates as $k => $v) {
            if ($pet->{$k} != $v) {
                $oldSnapshot[$k] = $pet->{$k};
                $newSnapshot[$k] = $v;
            }
        }

        if (!empty($updates)) {
            $pet->fill($updates)->save();
        }

        if ($removePhoto && !$photo) {
            $this->photos->delete($pet);
            $newSnapshot['photo'] = 'removed';
        } elseif ($photo) {
            $this->photos->store($pet, $photo);
            $newSnapshot['photo'] = 'updated';
        }

        if (!empty($newSnapshot)) {
            $this->audit->log('portal_pet_updated', $tutor, [
                'pet_id' => $pet->id,
                'changed_fields' => array_keys($newSnapshot),
                'old' => $oldSnapshot,
                'new' => $newSnapshot,
            ], $ip);
        }

        return $pet->fresh();
    }

    public function deactivateForTutor(Tutor $tutor, Pet $pet, ?string $ip = null): Pet
    {
        $pet->forceFill([
            'is_active' => false,
            'deactivated_by_tutor_at' => now(),
        ])->save();

        $this->audit->log('portal_pet_deactivated', $tutor, [
            'pet_id' => $pet->id,
            'pet_name' => $pet->name,
        ], $ip);

        return $pet->fresh();
    }

    public function reactivateForTutor(Tutor $tutor, Pet $pet, ?string $ip = null): Pet
    {
        $pet->forceFill([
            'is_active' => true,
            'deactivated_by_tutor_at' => null,
        ])->save();

        $this->audit->log('portal_pet_reactivated', $tutor, [
            'pet_id' => $pet->id,
            'pet_name' => $pet->name,
        ], $ip);

        return $pet->fresh();
    }

    public function approveByStaff(Pet $pet, User $staff): Pet
    {
        $oldStatus = $pet->portal_review_status;

        $pet->forceFill([
            'portal_review_status' => Pet::PORTAL_REVIEW_APPROVED,
            'portal_reviewed_by' => $staff->id,
            'portal_reviewed_at' => now(),
        ])->save();

        if (Schema::hasTable('audit_logs')) {
            AuditLog::log($pet, 'portal_pet_approved', [
                'portal_review_status' => $oldStatus,
            ], [
                'portal_review_status' => Pet::PORTAL_REVIEW_APPROVED,
                'portal_reviewed_by' => $staff->id,
            ]);
        }

        return $pet->fresh();
    }
}
