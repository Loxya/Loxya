<?php
declare(strict_types=1);

namespace Loxya\Support\Collections;

use Illuminate\Support\Collection as CoreCollection;
use Loxya\Models\EstimateMaterial;
use Loxya\Models\EventMaterial;
use Loxya\Models\InvoiceMaterial;
use Loxya\Models\Material;
use Loxya\Support\Str;

/**
 * @template T of (
 *     Material
 *     |EventMaterial
 *     |InvoiceMaterial
 *     |EstimateMaterial
 * )
 *
 * @extends CoreCollection<array-key, T>
 */
class MaterialsCollection extends CoreCollection
{
    public const string GLOBAL_LIST = '__global__';

    /**
     * Trie une collection de matériel par catégorie.
     *
     * @return CoreCollection<string, MaterialsCollection<T>> Une nouvelle collection avec les catégories en clé
     */
    public function byCategories(): CoreCollection
    {
        return $this
            ->mapToGroups(static function ($entity) {
                if (
                    !$entity instanceof Material &&
                    !$entity instanceof EventMaterial &&
                    !$entity instanceof InvoiceMaterial &&
                    !$entity instanceof EstimateMaterial
                ) {
                    throw new \RuntimeException(sprintf("Material instance of `%s` not supported.", $entity::class));
                }

                /** @var Material $material */
                $material = !($entity instanceof Material)
                    ? $entity->material
                    : $entity;

                $category = $material?->category?->name ?? '__other';
                return [$category => $entity];
            })
            // - `U+FFFF` ayant le poids de tri le plus élevé, le groupe `__other` passe en dernier.
            ->sortKeysUsing(static fn ($a, $b) => Str::compare(
                str_replace('__other', "\u{FFFF}", (string) $a),
                str_replace('__other', "\u{FFFF}", (string) $b),
            ));
    }

    /**
     * Trie une collection de materiel par sous-catégorie.
     *
     * @return CoreCollection<string, MaterialsCollection<T>> Une nouvelle collection avec les sous-catégories en clé
     */
    public function bySubCategories(): CoreCollection
    {
        return $this
            ->mapToGroups(static function ($entity) {
                if (
                    !$entity instanceof Material &&
                    !$entity instanceof EventMaterial &&
                    !$entity instanceof InvoiceMaterial &&
                    !$entity instanceof EstimateMaterial
                ) {
                    throw new \RuntimeException(sprintf("Material instance of `%s` not supported.", $entity::class));
                }

                /** @var Material $material */
                $material = !($entity instanceof Material)
                    ? $entity->material
                    : $entity;

                $category = $material?->category?->name;
                if (!$category) {
                    return ['--' => $entity];
                }

                $subCategory = $material?->subCategory?->name ?? '__other';
                return [sprintf('%s - %s', $category, $subCategory) => $entity];
            })
            // - `U+FFFF` ayant le poids de tri le plus élevé, le groupe `__other` passe en dernier.
            ->sortKeysUsing(static fn ($a, $b) => Str::compare(
                str_replace('__other', "\u{FFFF}", (string) $a),
                str_replace('__other', "\u{FFFF}", (string) $b),
                strict: true,
            ));
    }

    /**
     * Trie une collection de materiel par parc.
     *
     * @return CoreCollection<string, MaterialsCollection<T>> Une nouvelle collection avec les parcs en clé.
     */
    public function byParks(): CoreCollection
    {
        /** @var CoreCollection<string, MaterialsCollection> $byParks */
        $byParks = new CoreCollection();
        foreach ($this->items as $entity) {
            if (
                !$entity instanceof Material &&
                !$entity instanceof EventMaterial
            ) {
                throw new \RuntimeException(sprintf("Material instance of `%s` not supported.", $entity::class));
            }

            /** @var Material $material */
            $material = !($entity instanceof Material)
                ? $entity->material
                : $entity;

            $parkName = $material?->park?->name;
            if (!$byParks->has($parkName)) {
                $byParks->put($parkName, new MaterialsCollection());
            }

            /** @var MaterialsCollection $parkMaterials */
            $parkMaterials = $byParks->get($parkName);
            $parkMaterials->push($entity);
        }

        return $byParks
            ->reject(static fn ($parkMaterials) => $parkMaterials->isEmpty())
            ->sortKeys();
    }
}
