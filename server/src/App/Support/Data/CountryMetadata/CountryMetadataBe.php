<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Loxya\Config\Config;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Estimate;
use Loxya\Models\EstimateExtra;
use Loxya\Models\EstimateMaterial;
use Loxya\Models\Invoice;
use Loxya\Models\InvoiceExtra;
use Loxya\Models\InvoiceMaterial;
use Loxya\Models\InvoicePayment;
use Loxya\Support\Arr;
use Loxya\Support\Country;
use Loxya\Support\Data\ElectronicInvoiceFormat;
use Loxya\Support\Data\IdentifierScheme;
use Loxya\Support\Data\InvoiceRoutingIdentifierScheme;
use Loxya\Support\Data\LegalType\LegalTypeBe;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\StrictTaxRegime;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\UblSpecification;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeBe;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFactory;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeInterface;

/**
 * Métadonnées pour la Belgique.
 */
class CountryMetadataBe implements CountryMetadataInterface
{
    // - La facturation électronique est obligatoire en Belgique depuis le
    //   1er janvier 2026, sans phase d'anticipation ni palier ultérieur.
    private const string INVOICE_REPORTING_START_DATE = '2026-01-01';

    /** Le pattern du numéro de T.V.A. intracommunautaire. */
    private const string VAT_NUMBER_PATTERN = (
        '/^BE[.\s-]?(?<digits>[01]\d{3}[.\s-]?\d{3}[.\s-]?\d{3})$/i'
    );

    /** Le pattern du code d'activité (Nacebel 2025). */
    private const string ACTIVITY_CODE_PATTERN = (
        '/^(?<code>\d{2}\.?\d{2,})$/'
    );

    /** Le pattern de l'identifiant de routage Belge. */
    private const string INVOICE_ROUTING_IDENTIFIER_PATTERN = (
        '/^(?:0208:)?(?<value>[01]\d{9})$/'
    );

    /** Le pattern du numéro d'entreprise (B.C.E.). */
    private const string ENTERPRISE_NUMBER_PATTERN = (
        '/^[01]\d{3}[.\s-]?\d{3}[.\s-]?\d{3}$/'
    );

    public static function getCompanyIdentifiers(): array
    {
        // @see https://regex101.com/r/DMe80V/1
        $cbePattern = '/^(?:BE[.\s-]?)?(?<digits>[01]\d{3}[.\s-]?\d{3}[.\s-]?\d{3})$/i';

        return [
            [
                'isPrecise' => true,
                'scheme' => IdentifierScheme::BE_BCE,
                'isMatching' => static function (string $raw) use ($cbePattern): bool {
                    if (!preg_match($cbePattern, $raw, $matches)) {
                        return false;
                    }
                    return self::isValidEnterpriseNumber($matches['digits']);
                },
                'normalize' => static function (string $raw) use ($cbePattern): string {
                    if (!preg_match($cbePattern, $raw, $matches)) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }

                    if (!self::isValidEnterpriseNumber($matches['digits'])) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }

                    $digits = preg_replace('/[.\s-]/', '', $matches['digits']);
                    return vsprintf('%s.%s.%s', [
                        substr($digits, 0, 4),
                        substr($digits, 4, 3),
                        substr($digits, 7, 3),
                    ]);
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
        return ['EUR'];
    }

    public static function mustShowLegalType(): bool
    {
        return true;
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

    public static function isSameVatArea(Country $otherCountry): bool
    {
        // - Si Belgique => Belgique => Oui.
        if ($otherCountry->getCode() === 'BE') {
            return true;
        }

        // - Sinon, si c'est un pays européen => "Oui".
        return $otherCountry->isEuVatMember();
    }

    public static function requireSellerRegistrationId(): bool
    {
        return true;
    }

    public static function requireBuyerRegistrationId(?Country $buyerCountry = null): bool
    {
        // - Si Belgique => Belgique => Requis.
        return (
            $buyerCountry === null ||
            $buyerCountry->getCode() === 'BE'
        );
    }

    public static function requireBuyerVatNumber(?Country $buyerCountry = null): bool
    {
        // - Si Belgique => Belgique => Non requis.
        //   (techniquement ça devrait l'être s'il y a auto-liquidation
        //   domestique mais on préfère ne pas le rendre obligatoire pour
        //   tout le monde à cause de ce "edge case")
        if ($buyerCountry === null || $buyerCountry->getCode() === 'BE') {
            return false;
        }

        // - Sinon, dans le cas d'un acheteur européen,
        //   on doit connaître son numéro de T.V.A.
        return $buyerCountry->isEuVatMember();
    }

    public static function inferForeignBuyerIdentifier(BuyerInterface $buyer): array|null
    {
        return null;
    }

    public static function requireBuyerAddress(bool $isCompany): bool
    {
        return true;
    }

    /** @return list<TaxRegime|StrictTaxRegime> */
    public static function getLineAvailableTaxRegimes(BuyerInterface $buyer, bool $isService): array
    {
        $buyerCountry = $buyer->getBuyerAddress()?->getCountry() ?? Config::getMainCountry();
        $isCompany = $buyer->getBuyerType() === LegalEntityType::COMPANY;

        //
        // - B2B
        //

        if ($isCompany) {
            $hasVatNumber = $buyer->getBuyerVatNumber() !== null;

            // - Si l'entreprise cliente est aussi en Belgique...
            if ($buyerCountry->getCode() === 'BE') {
                // - Si c'est un service en B2B domestique, on permet l'auto-liquidation.
                if ($hasVatNumber && $isService) {
                    return [
                        TaxRegime::STANDARD,
                        TaxRegime::REVERSE_CHARGE
                            ->withExemptionCode(VatExemptionCodeBe::CUSTOM_BE_AE),
                        TaxRegime::EXEMPTED,
                    ];
                }

                return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
            }

            // - Si l'entreprise cliente est dans l'aire économique européenne...
            if ($buyerCountry->isEuVatMember()) {
                // - Si l'entreprise client a un numéro de T.V.A. valide,
                //   => On ajoute les règles d'auto-liquidation (bien / service).
                if ($hasVatNumber) {
                    return [
                        (
                            $isService
                                ? TaxRegime::REVERSE_CHARGE
                                : TaxRegime::REVERSE_CHARGE_SUPPLY
                        ),
                        TaxRegime::STANDARD,
                        TaxRegime::EXEMPTED,
                    ];
                }

                // - Sinon, si pas de numéro de T.V.A., pas d'auto-liquidation possible.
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

        // - Si le client est aussi en Belgique ou dans l'aire économique européenne...
        //   (Note: pour l'EEA il y a une limite de 10000€ pour certains services qui
        //   implique de facturer avec la T.V.A. du pays du preneur, le end-user devra
        //   gérer ce cas via ses taxes et en surchargeant les lignes)
        if ($buyerCountry->getCode() === 'BE' || $buyerCountry->isEuVatMember()) {
            return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
        }

        // - Sinon, si c'est un autre pays et que c'est un produit, export en priorité.
        if (!$isService) {
            return [
                TaxRegime::EXPORT,
                TaxRegime::STANDARD,
                TaxRegime::EXEMPTED,
            ];
        }

        // - Sinon, T.V.A. du pays du vendeur.
        return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
    }

    /** @return ElectronicInvoiceFormat[] */
    public static function getElectronicInvoiceFormats(): array
    {
        return [ElectronicInvoiceFormat::UBL];
    }

    public static function hasInvoiceReporting(): bool
    {
        return !CarbonImmutable::now()->isBefore(
            self::INVOICE_REPORTING_START_DATE,
        );
    }

    public static function isInReportingEra(Invoice|Estimate $document): bool
    {
        // - Si la facturation électronique n'est pas encore
        //   active, elle ne s'applique à aucune facture.
        if (!static::hasInvoiceReporting()) {
            return false;
        }

        // - Une facture déjà émise avant l'entrée en vigueur
        //   de la réforme n'y est pas soumise.
        $isPastInvoice = (
            $document instanceof Invoice
            && !$document->is_draft
            && $document->date?->isBefore(self::INVOICE_REPORTING_START_DATE)
        );
        return !$isPastInvoice;
    }

    public static function mustReportInvoice(Invoice|Estimate $document): bool
    {
        // - Hors période d'application de la réforme, rien à reporter.
        if (!static::isInReportingEra($document)) {
            return false;
        }

        // - L'obligation ne porte que sur les opérations entre assujettis belges, et
        //   la Belgique ne pratique pas l'e-reporting pour le B2C ou B2Bi.
        $isDomesticCompany = (
            $document->buyer_type === LegalEntityType::COMPANY->value
            && !$document->buyer_is_unregistered
            && $document->buyer_country->getCode() === 'BE'
        );
        if (!$isDomesticCompany) {
            return false;
        }

        $globalTaxRegime = $document->global_tax_regime !== null
            ? TaxRegime::from($document->global_tax_regime)
            : null;

        // - Facture hors champ de T.V.A. (organisation non assujettie) :
        //   hors du périmètre de la réforme, rien à reporter.
        if ($globalTaxRegime === TaxRegime::OUT_OF_SCOPE) {
            return false;
        }

        // - Exonération hors du champ de la réforme.
        if ($globalTaxRegime === TaxRegime::EXEMPTED) {
            /** @var VatExemptionCodeInterface|null $globalExemptionCode */
            $globalExemptionCode = $document->global_tax_exemption_code !== null
                ? VatExemptionCodeFactory::tryFrom($document->global_tax_exemption_code)
                : null;

            return !($globalExemptionCode?->isOutOfReportingScope() ?? false);
        }

        /** @var Collection<array-key, InvoiceMaterial|EstimateMaterial|InvoiceExtra|EstimateExtra> $lines */
        $lines = (new Collection())
            ->concat($document->materials)
            ->concat($document->extras->reject(static fn ($extra): bool => (
                // Note: Les extras en déduction (prix négatif) sont écartés
                //       car ils ne déterminent pas la nature de l'opération.
                $extra->unit_price->isNegative()
            )));

        // - Idem ligne à ligne : la facture n'en sort que
        //   si toutes ses opérations sont hors du champ.
        $isFullyOutOfScope = (
            $lines->isNotEmpty() &&
            $lines->every(static function ($line): bool {
                /** @var VatExemptionCodeInterface|null $exemptionCode */
                $exemptionCode = $line->tax_exemption_code !== null
                    ? VatExemptionCodeFactory::tryFrom($line->tax_exemption_code)
                    : null;

                return $exemptionCode?->isOutOfReportingScope() ?? false;
            })
        );
        return !$isFullyOutOfScope;
    }

    public static function mustReportPayment(Invoice|Estimate $document): bool
    {
        // - La réforme belge ne porte que sur les données de facturation : les
        //   encaissements ne sont pas déclarés, et la déclaration en quasi-temps
        //   réel annoncée pour 2028 ne les couvrira pas non plus.
        return false;
    }

    public static function getInvoiceReportingChannel(Invoice|Estimate $document): ReportingChannel
    {
        return ReportingChannel::DEFAULT;
    }

    public static function getReportablePaymentTaxes(InvoicePayment $payment): ?array
    {
        // - Le e-reporting belge attendu pour 2028 ne porte que sur
        //   les données de facturation, pas sur les encaissements.
        return [];
    }

    public static function getUblSpecification(): ?UblSpecification
    {
        return UblSpecification::PEPPOL_BIS_BILLING_3;
    }

    public static function isValidInvoiceRoutingIdentifier(string $rawValue): bool
    {
        if (!preg_match(self::INVOICE_ROUTING_IDENTIFIER_PATTERN, $rawValue, $matches)) {
            return false;
        }
        return self::isValidEnterpriseNumber($matches['value']);
    }

    public static function normalizeInvoiceRoutingIdentifier(string $rawValue): string
    {
        if (!preg_match(self::INVOICE_ROUTING_IDENTIFIER_PATTERN, $rawValue, $matches)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        if (!self::isValidEnterpriseNumber($matches['value'])) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        return vsprintf('%s:%s', [
            InvoiceRoutingIdentifierScheme::BE_BCE->value,
            $matches['value'],
        ]);
    }

    public static function canInferDefaultInvoiceRoutingIdentifier(): bool
    {
        // - En Belgique, l'identifiant peut être déduit du numéro BCE.
        return true;
    }

    public static function inferDefaultInvoiceRoutingIdentifier(string $companyIdentifier): string|null
    {
        $identifiers = self::getCompanyIdentifiers();
        $identifierMetadata = Arr::first($identifiers, static fn ($identifier) => (
            $identifier['isMatching']($companyIdentifier)
        ));
        if ($identifierMetadata === null) {
            return null;
        }

        $normalized = $identifierMetadata['normalize']($companyIdentifier);
        $identifier = preg_replace('/[.\s-]/', '', (
            is_array($normalized) ? $normalized['main'] : $normalized
        ));
        return sprintf('%s:%s', InvoiceRoutingIdentifierScheme::BE_BCE->value, $identifier);
    }

    public static function getInvoiceLegalMentions(): array
    {
        return [];
    }

    public static function isValidVatNumber(string $rawValue): bool
    {
        if (!preg_match(self::VAT_NUMBER_PATTERN, $rawValue, $matches)) {
            return false;
        }
        return self::isValidEnterpriseNumber($matches['digits']);
    }

    public static function normalizeVatNumber(string $rawValue): string
    {
        if (!preg_match(self::VAT_NUMBER_PATTERN, $rawValue, $matches)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        if (!self::isValidEnterpriseNumber($matches['digits'])) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        $digits = preg_replace('/[.\s-]/', '', $matches['digits']);
        return vsprintf('BE %s.%s.%s', [
            substr($digits, 0, 4),
            substr($digits, 4, 3),
            substr($digits, 7, 3),
        ]);
    }

    public static function inferVatNumberFromCompanyIdentifier(string $companyIdentifier): string|null
    {
        return static::normalizeVatNumber(sprintf('BE %s', $companyIdentifier));
    }

    public static function inferBusinessProcessType(Invoice $invoice): ?BusinessProcessTypeInterface
    {
        return null;
    }

    public static function isValidActivityCode(string $rawValue): bool
    {
        return preg_match(self::ACTIVITY_CODE_PATTERN, $rawValue) > 0;
    }

    public static function normalizeActivityCode(string $rawValue): string
    {
        if (!preg_match(self::ACTIVITY_CODE_PATTERN, $rawValue, $matches)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        $code = str_replace('.', '', $matches['code']);
        return vsprintf('%s.%s', [
            substr($code, 0, 2),
            substr($code, 2),
        ]);
    }

    /** @return LegalTypeBe[] */
    public static function getLegalTypes(): array
    {
        return LegalTypeBe::cases();
    }

    public static function getGlobalVatExemptionCodes(): array
    {
        return VatExemptionCodeBe::globals();
    }

    public static function getLineVatExemptionCodes(TaxRegime $regime): array
    {
        return VatExemptionCodeBe::lines($regime);
    }

    public static function hasSimpleVatSystem(): bool
    {
        return true;
    }

    public static function getVatRates(?bool $extended = true): array
    {
        $baseRates = [
            '21', // Taux normal
            '12', // Taux intermédiaire
            '6', // Taux réduit
        ];

        return !$extended ? $baseRates : [
            ...$baseRates,
            '0', // - Taux zéro
        ];
    }

    /**
     * Vérifie un numéro d'entreprise (B.C.E.).
     *
     * @param string $rawValue Le numéro à vérifier.
     *
     * @return bool `true` si le numéro est valide, `false` sinon.
     */
    private static function isValidEnterpriseNumber(string $rawValue): bool
    {
        if (!preg_match(self::ENTERPRISE_NUMBER_PATTERN, $rawValue)) {
            return false;
        }

        $digits = preg_replace('/[.\s-]/', '', $rawValue);
        return (int) substr($digits, 8, 2) === 97 - ((int) substr($digits, 0, 8) % 97);
    }
}
