<?php
declare(strict_types=1);

namespace Loxya\Models;

use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * Catégorie pour laquelle une caractéristique de matériel est limitée.
 *
 * @property-read int $property_id
 * @property-read int $category_id
 */
#[Table('property_categories')]
final class PropertyCategory extends BasePivot
{
    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'property_id' => 'integer',
        'category_id' => 'integer',
    ];
}
