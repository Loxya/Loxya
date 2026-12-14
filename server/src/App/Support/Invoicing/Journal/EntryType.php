<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Loxya\Support\Arr;

/** Nature d'une écriture du journal comptable. */
enum EntryType: string
{
    /** Une facture (ou un avoir) a été émise. */
    case INVOICE = 'invoice';

    /** Un règlement a été enregistré. */
    case PAYMENT = 'payment';

    /** Une période a été clôturée, et ses cumuls arrêtés. */
    case CLOSURE = 'closure';

    /** Un point de rupture du chaînage a été déclaré.  */
    case BREAKPOINT = 'breakpoint';

    //
    // - Méthodes
    //

    /**
     * L'écriture implique-t-elle une facture (ou un avoir) ?
     *
     * @return bool `true` si l'écriture implique une facture, `false` sinon.
     */
    public function hasInvoice(): bool
    {
        return Arr::in($this, [
            self::INVOICE,
            self::PAYMENT,
        ]);
    }

    /**
     * L'écriture implique-t-elle un règlement ?
     *
     * @return bool `true` si l'écriture implique un règlement, `false` sinon.
     */
    public function hasPayment(): bool
    {
        return $this === self::PAYMENT;
    }
}
