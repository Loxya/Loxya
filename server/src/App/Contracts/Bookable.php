<?php
declare(strict_types=1);

namespace Loxya\Contracts;

use Carbon\CarbonInterface;
use Loxya\Models\User;

interface Bookable extends PeriodInterface
{
    /**
     * Permet de sauvegarder une nouvelle liste de matériel pour le bookable
     * (événement) représenté par l'instance courante.
     *
     * @param array $materialsData La nouvelle liste de matériel pour le bookable actuel.
     *
     * @return static L'instance du bookable actualisée.
     */
    public function syncMaterials(array $materialsData): static;

    /**
     * Permet de sauvegarder les données de l'inventaire de départ.
     *
     * @param array $inventoryData Les données de l'inventaire.
     *
     * @return static L'instance du bookable actualisée.
     */
    public function updateDepartureInventory(array $inventoryData): static;

    /**
     * Permet de terminer l'inventaire de départ.
     *
     * @param User $author L'auteur de l'inventaire de départ.
     *
     * @return static L'instance du bookable actualisée.
     */
    public function finishDepartureInventory(User $author): static;

    /**
     * Permet de sauvegarder les données de l'inventaire de retour.
     *
     * @param array $inventoryData Les données de l'inventaire.
     *
     * @return static L'instance du bookable actualisée.
     */
    public function updateReturnInventory(array $inventoryData): static;

    /**
     * Permet de terminer l'inventaire de retour.
     *
     * @param User             $author L'auteur de l'inventaire de retour.
     * @param ?CarbonInterface $date   L'éventuelle date personnalisée à utiliser
     *                                 pour l'inventaire de retour.
     *
     * @return static L'instance du bookable actualisée.
     */
    public function finishReturnInventory(User $author, ?CarbonInterface $date): static;
}
