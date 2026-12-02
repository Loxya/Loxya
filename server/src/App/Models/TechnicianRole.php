<?php
declare(strict_types=1);

namespace Loxya\Models;

use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * Un rôle d'un technicien.
 *
 * @property-read int $technician_id
 * @property-read int $role_id
 */
#[Table('technician_roles')]
final class TechnicianRole extends BasePivot
{
    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'technician_id' => 'integer',
        'role_id' => 'integer',
    ];
}
