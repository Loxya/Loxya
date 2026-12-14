<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Loxya\Support\Country;
use Loxya\Support\Data\IdentifierScheme;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\StrictTaxRegime;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeInterface;

/**
 * Métadonnées pour la Polynésie française.
 */
final class CountryMetadataPf extends CountryMetadataFr
{
    #[\Override]
    public static function getCompanyIdentifiers(): array
    {
        $tahitiPattern = '/^[a-z0-9]\d{5}[\s.-]?\d{3}$/i';

        return [
            [
                'isPrecise' => true,
                'scheme' => IdentifierScheme::PF_TAHITI,
                'isMatching' => static fn (string $raw): bool => (
                    preg_match($tahitiPattern, $raw) > 0
                ),
                'normalize' => static function (string $raw) use ($tahitiPattern): string {
                    if (!preg_match($tahitiPattern, $raw)) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }

                    $raw = mb_strtoupper(preg_replace('/[.\s-]/', '', $raw));
                    return sprintf('%s-%s', substr($raw, 0, -3), substr($raw, -3));
                },
            ],
        ];
    }

    #[\Override]
    public static function getCurrencies(): array
    {
        return ['XPF'];
    }

    #[\Override]
    public static function isSameVatArea(Country $otherCountry): bool
    {
        return $otherCountry->getCode() === 'PF';
    }

    /** @return list<TaxRegime|StrictTaxRegime> */
    #[\Override]
    public static function getLineAvailableTaxRegimes(BuyerInterface $buyer, bool $isService): array
    {
        // - Hors du champ d'application de la T.V.A. française.
        return [TaxRegime::EXEMPTED];
    }

    #[\Override]
    public static function getElectronicInvoiceFormats(): array
    {
        // - Hors du périmètre de la facturation électronique française.
        return [];
    }

    #[\Override]
    public static function hasInvoiceReporting(): bool
    {
        // - Hors du périmètre de la réforme française de la
        //   facturation électronique, e-reporting compris.
        return false;
    }

    /** @return list<VatExemptionCodeInterface> */
    #[\Override]
    public static function getGlobalVatExemptionCodes(): array
    {
        // - Hors du champ de la T.V.A. française, dont les codes
        //   d'exonération n'ont donc pas cours ici.
        return [];
    }

    /** @return list<VatExemptionCodeInterface> */
    #[\Override]
    public static function getLineVatExemptionCodes(TaxRegime $regime): array
    {
        // - Hors du champ de la T.V.A. française, dont les codes
        //   d'exonération n'ont donc pas cours ici.
        return [];
    }

    #[\Override]
    public static function getVatRates(?bool $extended = true): array
    {
        // - T.V.A. non applicable.
        return ['0'];
    }
}
