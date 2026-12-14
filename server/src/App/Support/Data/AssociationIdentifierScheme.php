<?php
declare(strict_types=1);

namespace Loxya\Support\Data;

/** Identifiants d'association */
enum AssociationIdentifierScheme: string
{
    /** Numéro RNA (Association Française). */
    case FR_RNA = 'FR:RNA';
}
