<?php
declare(strict_types=1);

namespace NumNum\UBL;

/**
 * All possible Unit Codes that can be used
 * To extend, see also: https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL1001-inv/
 */
class InvoiceTypeCode
{
    public const int INVOICE = 380;
    public const int CREDIT_NOTE = 381;
    public const int DEBIT_NOTE = 383;
    public const int CORRECTED_INVOICE = 384;
    public const int ADVANCE_INVOICE = 386;
    public const int SELF_BILLING_INVOICE = 389;

    // Self-billing credit note (UNCL1001 code 261)
    // Used when the buyer issues a credit note on behalf of the seller
    public const int SELF_BILLING_CREDIT_NOTE = 261;
}
