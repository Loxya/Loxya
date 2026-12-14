<?php
declare(strict_types=1);

namespace Loxya\Config\Enums;

/** Mode de facturation de l'application. */
enum BillingMode: string
{
    /**
     * Mode "Location".
     *
     * La facturation est toujours activée dans les
     * événements.
     */
    case ALL = 'all';

    /**
     * Mode hybride: Location et prêt.
     *
     * La facturation peut être activée ou désactivée manuellement
     * dans les événements.
     */
    case PARTIAL = 'partial';

    /**
     * Mode "Prêt".
     *
     * La facturation est toujours désactivée dans les
     * événements.
     */
    case NONE = 'none';
}
