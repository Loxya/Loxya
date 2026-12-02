<?php
declare(strict_types=1);

namespace Loxya\Contracts;

use Loxya\Support\Invoicing\Journal\EntryType;

interface Journalable
{
    /**
     * Retourne la nature de l'écriture que l'instance inscrit au journal.
     *
     * @return EntryType La nature de l'écriture.
     */
    public function getJournalEntryType(): EntryType;

    /**
     * Retourne les données que l'écriture conserve de l'instance.
     *
     * Ces données font foi : elles sont scellées avec l'écriture, et ce
     * sont elles que le contrôle rejoue ensuite contre les pièces vivantes.
     *
     * @return array Les données de l'opération.
     */
    public function getJournalData(): array;
}
