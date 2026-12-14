<?php
declare(strict_types=1);

namespace Loxya\Models\Enums;

/**
 * Groupes des utilisateurs de l'application.
 *
 * #TODO: Migrer vers un `enum`.
 */
final class Group
{
    /** Représente le groupe des administrateurs. */
    public const string ADMINISTRATION = 'administration';

    /** Représente le groupe des superviseurs. */
    public const string SUPERVISION = 'supervision';

    /** Représente le groupe des opérateurs, membres de l'équipe. */
    public const string OPERATION = 'operation';

    /**
     * Représente le groupe des utilisateurs pouvant gérer les événements
     * (sans accès à la facturation), mais ne peuvent pas
     * modifier le matériel, les bénéficiaires ou les techniciens.
     */
    public const string SCHEDULING = 'scheduling';

    /**
     * Représente le groupe des utilisateurs ayant accès au
     * planning général, en lecture seule.
     */
    public const string READONLY_PLANNING_GENERAL = 'readonly-planning-general';

    /**
     * Représente le groupe des utilisateurs anonymes, non authentifiés.
     *
     * Ceci est un groupe spécial, il n'est pas retourné par {@link Group::all()}.
     */
    public const string ANONYMOUS = 'anonymous';

    // ------------------------------------------------------
    // -
    // -    Méthodes publiques
    // -
    // ------------------------------------------------------

    /** @return string[] */
    public static function all(): array
    {
        return [
            Group::READONLY_PLANNING_GENERAL,
            Group::SCHEDULING,
            Group::OPERATION,
            Group::SUPERVISION,
            Group::ADMINISTRATION,
        ];
    }
}
