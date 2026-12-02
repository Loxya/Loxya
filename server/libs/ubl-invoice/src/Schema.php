<?php
declare(strict_types=1);

namespace NumNum\UBL;

class Schema
{
    public const string INVOICE = '{urn:oasis:names:specification:ubl:schema:xsd:Invoice-2}';
    public const string CREDITNOTE = '{urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2}';
    public const string DEBITNOTE = '{urn:oasis:names:specification:ubl:schema:xsd:DebitNote-2}';
    public const string CBC = '{urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2}';
    public const string CAC = '{urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2}';
}
