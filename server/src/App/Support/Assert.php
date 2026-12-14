<?php
declare(strict_types=1);

namespace Loxya\Support;

use Illuminate\Support\Collection;
use Respect\Validation\Validatable;
use Webmozart\Assert\Assert as AssertCore;
use Webmozart\Assert\InvalidArgumentException;

class Assert extends AssertCore
{
    /**
     * Permet de s'assurer qu'une énumération existe.
     *
     * @param mixed                    $value   Le nom complet de l'énumération.
     * @param string|callable():string $message Un éventuel message d'erreur en remplacement de celui par défaut.
     *
     * @throws InvalidArgumentException
     */
    public static function enumExists(mixed $value, string|callable $message = ''): mixed
    {
        if (!\enum_exists($value)) {
            $message = static::resolveMessage($message);
            static::reportInvalidArgument(\sprintf(
                $message ?: 'Expected an existing enum name. Got: %s',
                static::valueToString($value),
            ));
        }
        return $value;
    }

    /**
     * Permet de s'assurer qu'une valeur est conforme à un schéma de validation.
     *
     * @param mixed                    $value   La valeur à vérifier.
     * @param Validatable              $schema  Le schéma auquel la valeur doit être conforme.
     * @param string|callable():string $message Un éventuel message d'erreur en remplacement de celui par défaut.
     *
     * @throws InvalidArgumentException
     */
    public static function schema(mixed $value, Validatable $schema, string|callable $message = ''): mixed
    {
        if (!$schema->validate($value)) {
            $message = static::resolveMessage($message);
            static::reportInvalidArgument(
                $message ?: 'Expected a value matching the given schema.',
            );
        }
        return $value;
    }

    /**
     * {@inheritDoc}
     *
     * En plus du fonctionnement de base, ajoute la prise en charge des `collections`.
     */
    #[\Override]
    public static function notEmpty(mixed $value, string|callable $message = ''): mixed
    {
        if ($value instanceof Collection) {
            // @phpstan-ignore-next-line possiblyImpure.methodCall
            if ($value->isEmpty()) {
                $message = static::resolveMessage($message);
                static::reportInvalidArgument(\sprintf(
                    $message ?: 'Expected a non-empty collection.',
                    static::valueToString($value),
                ));
            }
            return $value;
        }
        return parent::notEmpty($value, $message);
    }
}
