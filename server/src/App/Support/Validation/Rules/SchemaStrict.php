<?php
declare(strict_types=1);

namespace Loxya\Support\Validation\Rules;

use Respect\Validation\Rules\AlwaysInvalid;
use Respect\Validation\Rules\Key;

/**
 * Permet de valider un schema de façon stricte.
 *
 * À la différence de `Schema`, une clé inattendue est une erreur.
 */
final class SchemaStrict extends Schema
{
    #[\Override]
    protected function getKeyRules(array $input): array
    {
        $keyRules = parent::getKeyRules($input);

        // - Les clés en trop sont toujours invalides.
        $extraKeys = array_diff(array_keys($input), array_map(
            static fn ($keyRule) => $keyRule->getReference(),
            $keyRules,
        ));
        foreach ($extraKeys as $key) {
            $keyRules[] = new Key($key, new AlwaysInvalid(), false);
        }

        return $keyRules;
    }
}
