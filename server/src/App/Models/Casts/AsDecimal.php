<?php
declare(strict_types=1);

namespace Loxya\Models\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Loxya\Support\Math\Decimal;

final class AsDecimal implements CastsAttributes, SerializesCastableAttributes, ComparesCastableAttributes
{
    public function get($model, string $key, mixed $value, array $attributes): ?Decimal
    {
        return $value !== null ? Decimal::of($value) : null;
    }

    public function set($model, string $key, mixed $value, array $attributes): string|null
    {
        return $value !== null ? (string) $value : null;
    }

    public function serialize($model, string $key, mixed $value, array $attributes): string|null
    {
        return $value !== null ? (string) $value : null;
    }

    public function compare($model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        if (!is_numeric($firstValue) || !is_numeric($secondValue)) {
            return $firstValue === $secondValue;
        }
        return Decimal::of($firstValue)->isEqualTo($secondValue);
    }
}
