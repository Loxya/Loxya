<?php
declare(strict_types=1);

namespace Loxya\Observers;

use Loxya\Models\EventBeneficiary;

final class EventBeneficiaryObserver
{
    public bool $afterCommit = true;

    public function created(EventBeneficiary $eventBeneficiary): void
    {
        $event = $eventBeneficiary->event;
        $event->unsetRelation('beneficiaries');

        debug(
            "[Event] Bénéficiaire #%d assigné à l'événement #%d.",
            $eventBeneficiary->beneficiary->id,
            $event->id,
        );

        //
        // - On resynchronize les taxes customs au cas ou celles en place ne
        //   seraient plus applicables vu les changements dans les bénéficiaires.
        //

        if ($event->is_billable) {
            $event->resynchronizeTaxes();
        }
    }

    public function deleted(EventBeneficiary $eventBeneficiary): void
    {
        $event = $eventBeneficiary->event;
        $event->unsetRelation('beneficiaries');

        debug(
            "[Event] Bénéficiaire #%d désaffecté de l'événement #%d.",
            $eventBeneficiary->beneficiary->id,
            $event->id,
        );

        //
        // - Si c'était le bénéficiaire principal, on resynchronize
        //   les taxes customs au cas ou celles en place ne seraient
        //   plus applicables.
        //

        if ($event->is_billable) {
            $event->resynchronizeTaxes();
        }
    }
}
