<?php
declare(strict_types=1);

namespace NumNum\UBL;

/**
 * All possible UNCL5305 Codes that can be used
 * To extend, see also:
 *     https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL5305/
 *     https://github.com/OpenPEPPOL/peppol-bis-invoice-3/blob/master/structure/codelist/UNCL5305.xml
 */
class UNCL5305
{
    public const string UNCL5305 = 'UNCL5305';

    public const string VAT_REVERSE_CHARGE = 'AE';
    public const string EXEMPT_FROM_TAX = 'E';
    public const string STANDARD_RATE = 'S';
    public const string ZERO_RATED_GOODS = 'Z';
    public const string FREE_EXPORT_ITEM = 'G';
    public const string OUTSIDE_TAX_SCOPE = 'O';
    public const string EEA_GOODS_AND_SERVICES = 'K';
    public const string CANARY_ISLANDS_INDIRECT_TAX = 'L';
    public const string CEUTA_AND_MELILLA = 'M';
    public const string TRANSFERRED_VAT_ITALY = 'B';
}
