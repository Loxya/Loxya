<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

use Loxya\Support\Assert;
use Loxya\Support\Validation\Rules\SchemaStrict;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;

/** Les quotas d'utilisation de l'instance. */
final readonly class Quotas
{
    /**
     * Les quotas, par nom.
     *
     * @var array<string, Quota>
     */
    private array $quotas;

    /**
     * Permet de créer la représentation des quotas d'une instance.
     *
     * @param array<string, Quota> $quotas Les quotas, par nom.
     */
    public function __construct(array $quotas)
    {
        Assert::allIsInstanceOf($quotas, Quota::class);

        $this->quotas = $quotas;
    }

    /**
     * Retourne un quota accordé à l'instance.
     *
     * Si le quota n'est pas explicitement accordé, un quota de 0 est retourné.
     *
     * @param string $name Le nom du quota.
     *
     * @return Quota Le quota accordé à l'instance.
     */
    public function get(string $name): Quota
    {
        return $this->quotas[$name] ?? new Quota(limit: 0, left: 0);
    }

    /**
     * Retourne l'instance sous forme de tableau serializable.
     *
     * @return array L'instance, sous forme de tableau de données.
     */
    public function toArray(): array
    {
        return array_map(
            static fn (Quota $quota) => [
                'limit' => $quota->getLimit(),
                'left' => $quota->getLeft(),
            ],
            $this->quotas,
        );
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires
    // -
    // ------------------------------------------------------

    /**
     * Construit une instance à partir d'un tableau.
     *
     * @param array $data Les données, sous forme de tableau.
     *
     * @return static L'instance ainsi créée.
     *
     * @throws \InvalidArgumentException Si les données ne sont pas exploitables.
     */
    public static function fromArray(array $data): static
    {
        $schema = V::arrayType()->each(new SchemaStrict(
            new Rule\Key('limit', V::intType()),
            new Rule\Key('left', V::intType()),
        ));
        Assert::schema($data, $schema, "Invalid quotas data.");

        return new static(array_map(
            static fn (array $datum) => (
                new Quota($datum['limit'], $datum['left'])
            ),
            $data,
        ));
    }
}
