<?php

namespace App\Services\Portal;

use App\Models\Pet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalPetPhotoService
{
    public const PRIVATE_PREFIX = 'private:';

    public function diskName(): string
    {
        return (string) config('portal.pets.photo_disk', 'private_pet_photos');
    }

    public function maxKilobytes(): int
    {
        return max(256, (int) config('portal.pets.photo_max_kb', 4096));
    }

    public function maxDimension(): int
    {
        return max(256, (int) config('portal.pets.photo_max_dimension', 1024));
    }

    /**
     * Valida integridade, tamanho e MIME real da imagem antes de persistir no banco ou disco.
     *
     * @return array{mime: string, width: int, height: int, real_path: string}
     */
    public function validate(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            throw ValidationException::withMessages([
                'photo' => 'O upload da fotografia falhou. Tente enviar a imagem novamente.',
            ]);
        }

        $maxBytes = $this->maxKilobytes() * 1024;
        if (($file->getSize() ?? 0) > $maxBytes) {
            $maxMb = round($this->maxKilobytes() / 1024, 1);
            throw ValidationException::withMessages([
                'photo' => "A imagem ultrapassa o limite máximo permitido de {$maxMb} MB.",
            ]);
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !is_file($realPath)) {
            throw ValidationException::withMessages([
                'photo' => 'Arquivo de imagem inválido ou inacessível.',
            ]);
        }

        $rawBytes = @file_get_contents($realPath);
        if (!is_string($rawBytes) || $rawBytes === '') {
            throw ValidationException::withMessages([
                'photo' => 'Não foi possível ler o arquivo de imagem enviado.',
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);
        $allowedMimes = (array) config('portal.pets.photo_allowed_mimes', ['image/jpeg', 'image/png', 'image/webp']);

        if (!in_array($detectedMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'photo' => 'Formato de imagem não permitido. Envie um arquivo JPG, PNG ou WebP válido.',
            ]);
        }

        $imageInfo = @getimagesizefromstring($rawBytes);
        if (!$imageInfo || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                'photo' => 'O arquivo enviado não é uma imagem íntegra.',
            ]);
        }

        return [
            'mime' => $detectedMime,
            'width' => (int) $imageInfo[0],
            'height' => (int) $imageInfo[1],
            'real_path' => $realPath,
        ];
    }

    /**
     * Valida, redimensiona, remove metadados (EXIF) e grava a foto em disco privado.
     */
    public function store(Pet $pet, UploadedFile $file): string
    {
        $meta = $this->validate($file);
        $sanitized = $this->reencodeAndResize($meta['real_path'], $meta['mime'], $meta['width'], $meta['height']);

        $this->deleteStoredFile($pet->photo);

        $relativePath = 'pet-' . $pet->id . '/' . Str::uuid()->toString() . '.' . $sanitized['extension'];
        Storage::disk($this->diskName())->put($relativePath, $sanitized['bytes']);

        $storedRef = self::PRIVATE_PREFIX . $relativePath;
        $pet->forceFill(['photo' => $storedRef])->save();

        return $storedRef;
    }

    public function delete(Pet $pet): void
    {
        $this->deleteStoredFile($pet->photo);
        $pet->forceFill(['photo' => null])->save();
    }

    public function deleteStoredFile(?string $photoRef): void
    {
        if (!$photoRef) {
            return;
        }

        if (str_starts_with($photoRef, self::PRIVATE_PREFIX)) {
            $relative = substr($photoRef, strlen(self::PRIVATE_PREFIX));
            if ($relative !== '' && Storage::disk($this->diskName())->exists($relative)) {
                Storage::disk($this->diskName())->delete($relative);
            }
            return;
        }

        if (Storage::disk('public')->exists($photoRef)) {
            Storage::disk('public')->delete($photoRef);
        }
    }

    public function streamResponse(Pet $pet): StreamedResponse
    {
        if (!$pet->photo) {
            abort(404);
        }

        if (str_starts_with($pet->photo, self::PRIVATE_PREFIX)) {
            $relative = substr($pet->photo, strlen(self::PRIVATE_PREFIX));
            $disk = Storage::disk($this->diskName());
            if ($relative === '' || !$disk->exists($relative)) {
                abort(404);
            }

            $mime = $disk->mimeType($relative) ?: 'image/jpeg';

            return $disk->response($relative, basename($relative), [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        $disk = Storage::disk('public');
        if (!$disk->exists($pet->photo)) {
            abort(404);
        }

        $mime = $disk->mimeType($pet->photo) ?: 'image/jpeg';

        return $disk->response($pet->photo, basename($pet->photo), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Re-codifica a imagem via GD para remover EXIF/metadados e redimensionar dimensões excessivas.
     *
     * @return array{bytes: string, extension: string}
     */
    protected function reencodeAndResize(string $realPath, string $mime, int $width, int $height): array
    {
        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            default => false,
        };

        if (!$source) {
            throw ValidationException::withMessages([
                'photo' => 'Não foi possível processar a imagem enviada. Tente outro arquivo JPG ou PNG.',
            ]);
        }

        $maxDim = $this->maxDimension();
        $targetWidth = $width;
        $targetHeight = $height;

        if ($width > $maxDim || $height > $maxDim) {
            $ratio = min($maxDim / $width, $maxDim / $height);
            $targetWidth = max(1, (int) round($width * $ratio));
            $targetHeight = max(1, (int) round($height * $ratio));
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($source);

        ob_start();
        $extension = 'jpg';
        if ($mime === 'image/png') {
            imagepng($canvas, null, 7);
            $extension = 'png';
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            imagewebp($canvas, null, 85);
            $extension = 'webp';
        } else {
            imagejpeg($canvas, null, 85);
            $extension = 'jpg';
        }
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        if ($bytes === '') {
            throw ValidationException::withMessages([
                'photo' => 'Erro interno ao processar a imagem do pet.',
            ]);
        }

        return [
            'bytes' => $bytes,
            'extension' => $extension,
        ];
    }
}
