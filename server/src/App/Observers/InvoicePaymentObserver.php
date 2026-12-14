<?php
declare(strict_types=1);

namespace Loxya\Observers;

use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\InvoicePayment;

final class InvoicePaymentObserver
{
    public bool $afterCommit = true;

    public function created(InvoicePayment $payment): void
    {
        $invoice = $payment->invoice;

        // - L'enregistrement d'un paiement fait automatiquement passer une facture en
        //   attente à l'état "envoyée". SAUF si elle est soumise au reporting : Dans ce
        //   cas le passage en "envoyée" est piloté par la transmission (auto ou manuelle),
        //   et le forcer ici fabriquerait une fausse "erreur de transmission".
        if (
            !$invoice->has_reporting &&
            $invoice->getRawOriginal('status') === InvoiceStatus::PENDING->value
        ) {
            $invoice->update(['status' => InvoiceStatus::SENT->value]);
        }
    }
}
