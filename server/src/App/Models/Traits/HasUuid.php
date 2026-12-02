<?php
declare(strict_types=1);

namespace Loxya\Models\Traits;

use Loxya\Support\Str;

/** Attribue un UUID aux nouveaux enregistrements du modèle. */
trait HasUuid
{
    public function initializeHasUuid(): void
    {
        $this->usesUniqueIds = true;
    }

    #[\Override]
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    #[\Override]
    public function newUniqueId(): string
    {
        return Str::rawUuid();
    }

    #[\Override]
    public function validationErrors(): array
    {
        // - La validation précède l'insertion: l'UUID doit donc déjà exister.
        if (!$this->exists) {
            $this->setUniqueIds();
        }
        return parent::validationErrors();
    }
}
