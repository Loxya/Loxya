<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

use Carbon\CarbonImmutable;
use Loxya\Support\Assert;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;

/** Une souscription à Loxya Cloud. */
final readonly class Subscription
{
    /** L'abonnement est-il actif ? */
    private bool $isActive;

    /** S'agit-il d'un abonnement de démonstration ? */
    private bool $isDemo;

    /** L'identité de l'organisation a-t-elle été vérifiée (KYC / KYB) ? */
    private bool $isAuthenticated;

    /** La date de renouvellement de l'abonnement. */
    private CarbonImmutable $renewalDate;

    /**
     * Permet de créer la représentation d'une souscription.
     *
     * @param bool            $isActive        L'abonnement est-il actif ?
     * @param bool            $isDemo          S'agit-il d'un abonnement de démonstration ?
     * @param bool            $isAuthenticated L'identité de l'organisation a-t-elle été vérifiée ?
     * @param CarbonImmutable $renewalDate     La date de renouvellement de l'abonnement.
     */
    public function __construct(
        bool $isActive,
        bool $isDemo,
        bool $isAuthenticated,
        CarbonImmutable $renewalDate,
    ) {
        $this->isActive = $isActive;
        $this->isDemo = $isDemo;
        $this->isAuthenticated = $isAuthenticated;
        $this->renewalDate = $renewalDate;
    }

    /**
     * L'abonnement est-il actif ?
     *
     * @return bool `true` si l'abonnement est actif, `false` sinon.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * S'agit-il d'un abonnement de démonstration ?
     *
     * @return bool `true` s'il s'agit d'un abonnement de démonstration, `false` sinon.
     */
    public function isDemo(): bool
    {
        return $this->isDemo;
    }

    /**
     * L'identité de l'organisation a-t-elle été authentifiée (KYC / KYB) ?
     *
     * @return bool `true` si l'identité a été authentifiée, `false` sinon.
     */
    public function isAuthenticated(): bool
    {
        return $this->isAuthenticated;
    }

    /**
     * Retourne la date de renouvellement de l'abonnement.
     *
     * @return CarbonImmutable La date de renouvellement de l'abonnement.
     */
    public function getRenewalDate(): CarbonImmutable
    {
        return $this->renewalDate->endOfDay();
    }

    /**
     * Retourne l'instance sous forme de tableau serializable.
     *
     * @return array L'instance, sous forme de tableau de données.
     */
    public function toArray(): array
    {
        return [
            'isActive' => $this->isActive,
            'isDemo' => $this->isDemo,
            'isAuthenticated' => $this->isAuthenticated,
            'renewalDate' => $this->renewalDate->format('Y-m-d'),
        ];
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
        $schema = V::schema(
            new Rule\Key('isActive', V::boolType()),
            new Rule\Key('isDemo', V::boolType()),
            new Rule\Key('isAuthenticated', V::boolType()),
            new Rule\Key('renewalDate', V::dateTime('Y-m-d')),
        );
        Assert::schema($data, $schema, "Invalid subscription data.");

        return new static(
            isActive: $data['isActive'],
            isDemo: $data['isDemo'],
            isAuthenticated: $data['isAuthenticated'],
            renewalDate: CarbonImmutable::parse($data['renewalDate']),
        );
    }
}
