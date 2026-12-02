<?php
declare(strict_types=1);

namespace Loxya\Models\Enums;

/** Modes de resynchronisation d'un devis lors de sa modification. */
enum EstimateResync: string
{
    /** Les informations figées dans le devis sont conservées. */
    case NONE = 'none';

    /**
     * Les informations figées dans le devis (vendeur, acheteur et, pour un devis lié
     * à un booking, son matériel) sont reprises de leur état actuel.
     */
    case SIMPLE = 'simple';

    /**
     * Comme `simple` et, en plus, les lignes additionnelles du devis sont reportées
     * dans son booking (uniquement possible pour un devis lié à un booking).
     */
    case FULL = 'full';
}
