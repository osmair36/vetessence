<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    use HasFactory;
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = ['key', 'value'];

    private const CONTAINER_CACHE_KEY = 'vetessence.settings_map';

    protected static function booted(): void
    {
        static::saved(fn () => static::flushRequestCache());
        static::deleted(fn () => static::flushRequestCache());
    }

    public static function flushRequestCache(): void
    {
        if (app()->bound(self::CONTAINER_CACHE_KEY)) {
            app()->forgetInstance(self::CONTAINER_CACHE_KEY);
        }
    }

    /**
     * Carrega todas as configurações em uma única consulta por requisição no container.
     *
     * @return array<string, mixed>
     */
    protected static function allCached(): array
    {
        if (app()->bound(self::CONTAINER_CACHE_KEY)) {
            return (array) app()->make(self::CONTAINER_CACHE_KEY);
        }

        $map = static::query()->pluck('value', 'key')->all();
        app()->instance(self::CONTAINER_CACHE_KEY, $map);

        return $map;
    }

    public static function get(string $key, $default = null): mixed
    {
        $map = static::allCached();

        return array_key_exists($key, $map) ? $map[$key] : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(compact('key'), compact('value'));
        static::flushRequestCache();
    }

    public static function getEncrypted(string $key, mixed $default = null): mixed
    {
        $raw = static::get($key);
        if (!$raw) {
            return $default;
        }
        try {
            return Crypt::decryptString($raw);
        } catch (\Exception) {
            return $default;
        }
    }

    public static function setEncrypted(string $key, mixed $value): void
    {
        static::updateOrCreate(
            compact('key'),
            ['value' => $value ? Crypt::encryptString($value) : null]
        );
        static::flushRequestCache();
    }
}
