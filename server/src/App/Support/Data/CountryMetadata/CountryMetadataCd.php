<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Loxya\Config\Config;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Estimate;
use Loxya\Models\Invoice;
use Loxya\Models\InvoicePayment;
use Loxya\Support\Country;
use Loxya\Support\Data\IdentifierScheme;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\UblSpecification;
use Loxya\Support\Validation\Validator as V;

/**
 * Métadonnées pour la République Démocratique du Congo.
 */
class CountryMetadataCd implements CountryMetadataInterface
{
    /** Le pattern du N.I.F. (Numéro d'Identification Fiscale). */
    private const string VAT_NUMBER_PATTERN = (
        '/^\d{8,15}$/'
    );

    public static function getCompanyIdentifiers(): array
    {
        // - RCCM: "CD/<VILLE>/RCCM/<ANNÉE>-<TYPE>-<NUMÉRO>" (e.g. "CD/KIN/RCCM/14-B-00123").
        $rccmPattern = '/^CD\/[A-Z]{2,4}\/RCCM\/\d{2,4}-?[A-Z]{1,2}-?\d{1,8}$/i';

        return [
            [
                'isPrecise' => true,
                'scheme' => IdentifierScheme::CD_RCCM,
                'isMatching' => static fn (string $raw): bool => (
                    preg_match($rccmPattern, $raw) > 0
                ),
                'normalize' => static function (string $raw) use ($rccmPattern): string {
                    if (!preg_match($rccmPattern, $raw)) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }
                    return strtoupper($raw);
                },
            ],
        ];
    }

    public static function getAssociationIdentifier(): array|null
    {
        return null;
    }

    public static function getCurrencies(): array
    {
        // - Le franc congolais est la devise officielle, mais le dollar
        //   américain est largement utilisé dans les transactions commerciales.
        return ['CDF', 'USD'];
    }

    public static function requireSellerRegistrationId(): bool
    {
        return true;
    }

    public static function mustShowLegalType(): bool
    {
        return false;
    }

    public static function mustShowShareCapital(): bool
    {
        return false;
    }

    public static function mustShowTradeRegister(): bool
    {
        return false;
    }

    public static function canShowActivityCode(): bool
    {
        return false;
    }

    public static function requireBuyerRegistrationId(?Country $buyerCountry = null): bool
    {
        return false;
    }

    public static function requireBuyerVatNumber(?Country $buyerCountry = null): bool
    {
        return false;
    }

    public static function inferForeignBuyerIdentifier(BuyerInterface $buyer): array|null
    {
        return null;
    }

    public static function isSameVatArea(Country $otherCountry): bool
    {
        return $otherCountry->getCode() === 'CD';
    }

    public static function requireBuyerAddress(bool $isCompany): bool
    {
        return false;
    }

    public static function getLineAvailableTaxRegimes(BuyerInterface $buyer, bool $isService): array
    {
        $buyerCountry = $buyer->getBuyerAddress()?->getCountry() ?? Config::getMainCountry();
        $isCompany = $buyer->getBuyerType() === LegalEntityType::COMPANY;

        //
        // - B2B
        //

        if ($isCompany) {
            // - Si l'entreprise cliente est aussi en R.D. du Congo...
            if ($buyerCountry->getCode() === 'CD') {
                return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
            }

            // - Sinon, si c'est un autre pays...
            return [
                TaxRegime::EXPORT,
                TaxRegime::EXEMPTED,
                TaxRegime::STANDARD,
            ];
        }

        //
        // - B2C.
        //

        // - Si le client est aussi en R.D. du Congo ou que c'est un service...
        if ($buyerCountry->getCode() === 'CD' || $isService) {
            return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
        }

        // - Sinon, si c'est un autre pays et que c'est un produit, export en priorité.
        return [
            TaxRegime::EXPORT,
            TaxRegime::STANDARD,
            TaxRegime::EXEMPTED,
        ];
    }

    public static function getElectronicInvoiceFormats(): array
    {
        return [];
    }

    public static function hasInvoiceReporting(): bool
    {
        return false;
    }

    public static function isInReportingEra(Invoice|Estimate $document): bool
    {
        return false;
    }

    public static function mustReportInvoice(Invoice|Estimate $document): bool
    {
        return false;
    }

    public static function mustReportPayment(Invoice|Estimate $document): bool
    {
        return false;
    }

    public static function getInvoiceReportingChannel(Invoice|Estimate $document): ReportingChannel
    {
        return ReportingChannel::DEFAULT;
    }

    public static function getReportablePaymentTaxes(InvoicePayment $payment): ?array
    {
        return [];
    }

    public static function getUblSpecification(): ?UblSpecification
    {
        return null;
    }

    public static function isValidInvoiceRoutingIdentifier(string $rawValue): bool
    {
        // - Le pays ne connaît pas d'identifiant de routage : faute de
        //   format à vérifier, on se contente d'exiger une valeur.
        return V::notEmpty()->validate($rawValue);
    }

    public static function normalizeInvoiceRoutingIdentifier(string $rawValue): string
    {
        return $rawValue;
    }

    public static function canInferDefaultInvoiceRoutingIdentifier(): bool
    {
        return false;
    }

    public static function inferDefaultInvoiceRoutingIdentifier(string $companyIdentifier): string|null
    {
        return null;
    }

    public static function getInvoiceLegalMentions(): array
    {
        return [];
    }

    public static function isValidVatNumber(string $rawValue): bool
    {
        return preg_match(self::VAT_NUMBER_PATTERN, $rawValue) > 0;
    }

    public static function normalizeVatNumber(string $rawValue): string
    {
        if (!preg_match(self::VAT_NUMBER_PATTERN, $rawValue)) {
            throw new \InvalidArgumentException('Invalid value.');
        }
        return $rawValue;
    }

    public static function inferVatNumberFromCompanyIdentifier(string $companyIdentifier): string|null
    {
        return null;
    }

    public static function inferBusinessProcessType(Invoice $invoice): ?BusinessProcessTypeInterface
    {
        return null;
    }

    public static function isValidActivityCode(string $rawValue): bool
    {
        // - Pas de format spécifique requis pour ce pays.
        return V::notEmpty()->validate($rawValue);
    }

    public static function normalizeActivityCode(string $rawValue): string
    {
        return $rawValue;
    }

    public static function getLegalTypes(): array
    {
        return [];
    }

    public static function getGlobalVatExemptionCodes(): array
    {
        return [];
    }

    public static function getLineVatExemptionCodes(TaxRegime $regime): array
    {
        return [];
    }

    public static function hasSimpleVatSystem(): bool
    {
        return true;
    }

    public static function getVatRates(?bool $extended = true): array
    {
        $baseRates = [
            '16', // - Taux normal
            '8', // - Taux réduit (produits de première nécessité, livres, etc.)
        ];

        return !$extended ? $baseRates : [
            ...$baseRates,
            '0', // - Taux zéro (exportations)
        ];
    }
}
