<?php
declare(strict_types=1);

namespace Loxya\Support\Validation\Rules;

use Respect\Validation\Exceptions\ComponentException;
use Respect\Validation\NonNegatable;
use Respect\Validation\Rules\AbstractRule;
use Respect\Validation\Rules\AllOf;
use Respect\Validation\Rules\Key;
use Respect\Validation\Validatable;

/**
 * Permet de valider un schema.
 *
 * Seules les clés déclarées sont vérifiées, celles en trop
 * étant ignorées. Pour les refuser, voir `SchemaStrict`.
 */
class Schema extends AbstractRule implements NonNegatable
{
    /** @var Key[] */
    private array $keyRules;

    public function __construct(?Validatable ...$validatables)
    {
        $this->keyRules = array_map($this->getKeyRule(...), array_filter($validatables));
    }

    #[\Override]
    public function assert($input): void
    {
        if (!is_array($input)) {
            throw $this->reportError($input);
        }

        $this->buildValidator($input)->assert($input);
    }

    #[\Override]
    public function check($input): void
    {
        if (!is_array($input)) {
            throw $this->reportError($input);
        }

        $this->buildValidator($input)->check($input);
    }

    #[\Override]
    public function validate($input): bool
    {
        if (!is_array($input)) {
            return false;
        }

        return $this->buildValidator($input)->validate($input);
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    /**
     * Retourne les règles de clé à appliquer à une valeur.
     *
     * @param array $input La valeur à valider.
     *
     * @return Key[] Les règles de clé à appliquer.
     */
    protected function getKeyRules(array $input): array
    {
        return $this->keyRules;
    }

    private function getKeyRule(Validatable $validatable): Key
    {
        if ($validatable instanceof Key) {
            return $validatable;
        }

        if (!$validatable instanceof AllOf || count($validatable->getRules()) !== 1) {
            throw new ComponentException(sprintf(
                '`%s` rule accepts only `Key` rules.',
                class_basename(static::class),
            ));
        }

        return $this->getKeyRule(current($validatable->getRules()));
    }

    private function buildValidator(array $input): AllOf
    {
        $validator = new AllOf(...$this->getKeyRules($input));

        if ($this->name !== null) {
            $validator->setName($this->name);
        }

        return $validator;
    }
}
