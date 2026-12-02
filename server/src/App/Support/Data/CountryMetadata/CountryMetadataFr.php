<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Loxya\Config\Config;
use Loxya\Models\Enums\BillingType;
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
use Loxya\Support\Data\AssociationIdentifierScheme;
use Loxya\Support\Data\ElectronicInvoiceFormat;
use Loxya\Support\Data\IdentifierScheme;
use Loxya\Support\Data\InvoiceRoutingIdentifierScheme;
use Loxya\Support\Data\LegalType\LegalTypeFr;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeChorus;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeFr;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\LegalMention;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\StrictTaxRegime;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\UblSpecification;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFactory;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFr;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeInterface;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Str;

/**
 * Métadonnées pour la France.
 */
class CountryMetadataFr implements CountryMetadataInterface
{
    /** Les codes pays des DROM. */
    private const array DROM_CODES = ['GP', 'MQ', 'GF', 'YT', 'RE'];

    /** Les codes pays des COM (+ la Nouvelle-Calédonie avec son statut spécial). */
    private const array COM_CODES = ['BL', 'MF', 'PM', 'TF', 'PF', 'NC'];

    // - La réforme de la facturation électronique entre en vigueur en France
    //   le 1er septembre 2026, et devient obligatoire pour toutes les
    //   entreprises (émission comprise) le 1er septembre 2027.
    private const string INVOICE_REPORTING_START_DATE = '2026-09-01';
    private const string INVOICE_REPORTING_MANDATORY_DATE = '2027-09-01';

    /** Le pattern du numéro de T.V.A. intracommunautaire. */
    private const string VAT_NUMBER_PATTERN = (
        '/^FR(?<digits>\d{11})$/i'
    );

    /** Le pattern du code d'activité (A.P.E. / N.A.F.). */
    private const string ACTIVITY_CODE_PATTERN = (
        '/^(?<code>\d{2}\.?\d{2}[A-Z])$/'
    );

    /** Le pattern de l'identifiant de routage Français. */
    private const string INVOICE_ROUTING_IDENTIFIER_PATTERN = (
        '/^(?:0225:)?(?<value>\d{9}(?:_[A-Za-z0-9]+(?:_[A-Za-z0-9]+)?)?)$/'
    );

    public static function getCompanyIdentifiers(): array
    {
        $sirenPattern = '/^\d{3}\s?\d{3}\s?\d{3}$/i';
        $siretPattern = '/^\d{3}\s?\d{3}\s?\d{3}\s?\d{5}$/i';

        return [
            [
                'isPrecise' => false,
                'scheme' => IdentifierScheme::FR_SIREN,
                'isMatching' => static fn (string $raw): bool => (
                    preg_match($sirenPattern, $raw) > 0
                ),
                'normalize' => static function (string $raw) use ($sirenPattern): string {
                    if (!preg_match($sirenPattern, $raw)) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }
                    return str_replace(' ', '', $raw);
                },
            ],
            [
                'isPrecise' => true,
                'scheme' => IdentifierScheme::FR_SIRET,
                'isMatching' => static fn (string $raw): bool => (
                    preg_match($siretPattern, $raw) > 0
                ),
                'normalize' => static function (string $raw) use ($siretPattern): array {
                    if (!preg_match($siretPattern, $raw)) {
                        throw new \InvalidArgumentException('Invalid value.');
                    }
                    $normalized = str_replace(' ', '', $raw);
                    return [
                        'current' => $normalized,
                        'main' => substr($normalized, 0, 9),
                    ];
                },
            ],
        ];
    }

    public static function getAssociationIdentifier(): array|null
    {
        // - RNA : lettre "W" suivie de 9 chiffres.
        $rnaPattern = '/^W\s?\d{2}\s?\d{7}$/i';

        return [
            'scheme' => AssociationIdentifierScheme::FR_RNA,
            'isMatching' => static fn (string $raw): bool => (
                preg_match($rnaPattern, $raw) > 0
            ),
            'normalize' => static function (string $raw) use ($rnaPattern): string {
                if (!preg_match($rnaPattern, $raw)) {
                    throw new \InvalidArgumentException('Invalid value.');
                }
                return strtoupper(str_replace(' ', '', $raw));
            },
        ];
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
        return true;
    }

    public static function mustShowTradeRegister(): bool
    {
        return true;
    }

    public static function canShowActivityCode(): bool
    {
        return true;
    }

    public static function isSameVatArea(Country $otherCountry): bool
    {
        // - Si France => France => Oui.
        if ($otherCountry->getCode() === 'FR') {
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
        // - Si France => France => Requis.
        if ($buyerCountry === null || $buyerCountry->getCode() === 'FR') {
            return true;
        }

        // - Si c'est un DROM / COM => requis, sinon non requis.
        return Arr::in($buyerCountry->getCode(), [
            ...self::DROM_CODES,
            ...self::COM_CODES,
        ]);
    }

    public static function requireBuyerVatNumber(?Country $buyerCountry = null): bool
    {
        // - Si France => France => Non requis.
        //   (techniquement ça devrait l'être s'il y a auto-liquidation
        //   domestique mais on préfère ne pas le rendre obligatoire pour
        //   tout le monde à cause de ce "edge case")
        if ($buyerCountry === null || $buyerCountry->getCode() === 'FR') {
            return false;
        }

        // - Sinon, dans le cas d'un acheteur européen,
        //   on doit connaître son numéro de T.V.A.
        return $buyerCountry->isEuVatMember();
    }

    public static function inferForeignBuyerIdentifier(BuyerInterface $buyer): array|null
    {
        $buyerCountry = $buyer->getBuyerAddress()?->getCountry();
        if ($buyerCountry === null) {
            return null;
        }

        // - Cas spécifiques liés à l'outre-mer.
        $isFrenchOverseas = Arr::in($buyerCountry->getCode(), [
            ...self::DROM_CODES,
            ...self::COM_CODES,
        ]);
        if ($isFrenchOverseas) {
            $registrationId = !$buyer->isBuyerUnregistered()
                ? $buyer->getBuyerRegistrationId()
                : null;

            if ($registrationId === null) {
                return null;
            }

            $mainIdentifier = $buyerCountry->inferMainCompanyIdentifier($registrationId);
            $mainIdentifierScheme = $buyerCountry->getCompanyIdentifierScheme($mainIdentifier);
            if ($mainIdentifierScheme === null) {
                throw new \LogicException("Unable to retrieve the buyer company identifier scheme.");
            }

            return [
                'scheme' => $mainIdentifierScheme->value,
                'value' => preg_replace('/[.\s-]/', '', $mainIdentifier),
            ];
        }

        // - Un assujetti européen est identifié par son numéro de T.V.A.
        if ($buyerCountry->isEuVatMember()) {
            $vatNumber = $buyer->getBuyerVatNumber();
            return $vatNumber === null ? null : [
                'scheme' => IdentifierScheme::EU->value,
                'value' => preg_replace('/[.\s-]/', '', $vatNumber),
            ];
        }

        // - Sinon, hors de l'UE, on utilise les 16 premiers caractères du
        //   nom commercial (sauf pour Wallis-et-Futuna qui est un cas particulier).
        //   Voir https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000054606200/2026-07-29
        $legalName = $buyer->getBuyerLegalName();
        if ($legalName === null) {
            return null;
        }

        [$prefix, $length] = $buyerCountry->getCode() !== 'WF'
            ? [$buyerCountry->getCode(), 16]
            : ['FRWF', 14];

        $normalized = mb_strtoupper(Str::ascii($legalName));
        $normalized = preg_replace('/[^A-Z0-9]/', '', $normalized);
        return [
            'scheme' => IdentifierScheme::NON_EU->value,
            'value' => sprintf('%s%s', $prefix, mb_substr($normalized, 0, $length)),
        ];
    }

    public static function requireBuyerAddress(bool $isCompany): bool
    {
        // - L'adresse est en principe toujours obligatoire mais
        //   les particuliers peuvent s'y opposer.
        return $isCompany;
    }

    /**
     * Date à partir de laquelle le reporting des factures s'applique à l'organisation.
     *
     * Si le e-invoicing est activé explicitement dans la configuration, la réforme
     * s'applique dès son entrée en vigueur ; sinon (détection automatique ou e-invoicing
     * désactivé), seulement à partir du moment où elle devient obligatoire.
     *
     * @return CarbonImmutable La date de début du reporting.
     */
    public static function getInvoiceReportingStartDate(): CarbonImmutable
    {
        return new CarbonImmutable(
            Config::get('features.e-invoicing') === true
                ? self::INVOICE_REPORTING_START_DATE
                : self::INVOICE_REPORTING_MANDATORY_DATE,
        );
    }

    public static function hasInvoiceReporting(): bool
    {
        return !CarbonImmutable::now()->isBefore(
            static::getInvoiceReportingStartDate(),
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
            && $document->date?->isBefore(static::getInvoiceReportingStartDate())
        );
        return !$isPastInvoice;
    }

    public static function mustReportInvoice(Invoice|Estimate $document): bool
    {
        // - Hors période d'application de la réforme, rien à reporter.
        if (!static::isInReportingEra($document)) {
            return false;
        }

        // - Une facture adressée à une entité publique est attendue sur Chorus Pro,
        //   que la réforme la concerne ou non : l'obligation est celle de la commande
        //   publique, indépendante de la T.V.A. Les sorties hors champ qui suivent ne
        //   la concernent donc pas.
        if (static::getInvoiceReportingChannel($document) !== ReportingChannel::DEFAULT) {
            return true;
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

    public static function getInvoiceReportingChannel(Invoice|Estimate $document): ReportingChannel
    {
        // - Les factures des entités publiques sont déposées sur Chorus Pro, que
        //   Loxya n'alimente pas : l'organisation doit s'en charger elle-même.
        //   TODO: Rendre le circuit ordinaire quand Chorus Pro prendra en charge les
        //         cadres de facturation prévus dans la norme. Ce canal n'aura alors
        //         plus lieu d'être, ces factures s'acheminant comme les autres.
        return $document->buyer_is_public_entity
            ? ReportingChannel::FR_CHORUS_PRO
            : ReportingChannel::DEFAULT;
    }

    public static function mustReportPayment(Invoice|Estimate $document): bool
    {
        // - Si la facturation électronique n'est pas encore
        //   active, pas de reporting de paiement.
        if (!static::hasInvoiceReporting()) {
            return false;
        }

        $globalTaxRegime = $document->global_tax_regime !== null
            ? TaxRegime::from($document->global_tax_regime)
            : null;

        // - Facture hors champ de T.V.A. (organisation non assujettie) ...
        //   => Aucune donnée transmise, paiement compris.
        if ($globalTaxRegime === TaxRegime::OUT_OF_SCOPE) {
            return false;
        }

        // - Ne concerne que les opérations dont la T.V.A. est exigible à l'encaissement :
        //   Les prestations de services, et les acomptes sur livraisons de biens.
        $isPrepayment = $document instanceof Invoice && $document->is_prepayment;
        if ($document->type === BillingType::GOODS && !$isPrepayment) {
            return false;
        }

        // - Exclu si l'option pour la T.V.A. sur les débits a été exercée.
        //   (la T.V.A. devient exigible à la facture, hors acomptes)
        if (!$isPrepayment && $document->is_vat_due_on_invoice) {
            return false;
        }

        /** @var Collection<array-key, InvoiceMaterial|EstimateMaterial|InvoiceExtra|EstimateExtra> $lines */
        $lines = (new Collection())
            ->concat($document->materials)
            ->concat($document->extras->reject(static fn ($extra): bool => (
                // Note: Les extras en déduction (prix négatif) sont écartés
                //       car ils ne déterminent pas la nature de l'opération.
                $extra->unit_price->isNegative()
            )));

        // - Exclu en cas d'auto-liquidation intégrale : Le preneur est redevable,
        //   le vendeur n'a aucune T.V.A. à reporter.
        $isFullyReverseCharged = (
            $lines->isNotEmpty() &&
            $lines->every(static fn ($line): bool => (
                Arr::in($line->tax_regime, [
                    TaxRegime::REVERSE_CHARGE->value,
                    TaxRegime::REVERSE_CHARGE_SUPPLY->value,
                ])
            ))
        );
        return !$isFullyReverseCharged;
    }

    public static function getReportablePaymentTaxes(InvoicePayment $payment): ?array
    {
        // - Sans ventilation, la répartition est inconnue : on ne sait pas
        //   quelle part de l'encaissement relève de quel taux.
        $taxesBreakdown = $payment->taxes_breakdown;
        if ($taxesBreakdown === null) {
            return null;
        }

        // - Sur un acompte, la T.V.A. est exigible à l'encaissement pour les
        //   livraisons de biens aussi (art. 269-2-a du CGI depuis 2023).
        $isPrepayment = $payment->invoice->is_prepayment;

        /** @var array<string, Decimal> $amountsByRate */
        $amountsByRate = [];
        foreach ($taxesBreakdown as $tax) {
            $regime = TaxRegime::from($tax['type']);
            $rate = $regime === TaxRegime::STANDARD
                ? Decimal::of($tax['rate'])->toScale(3)
                : Decimal::zero()->toScale(3);

            // - Exemptions.
            //   - Auto-liquidation : le preneur est redevable, le vendeur n'a
            //                        aucune T.V.A. exigible à transmettre.
            //   - Hors champ : rien n'entre dans la réforme.
            $isExcludedRegime = Arr::in($regime, [
                TaxRegime::REVERSE_CHARGE,
                TaxRegime::REVERSE_CHARGE_SUPPLY,
                TaxRegime::OUT_OF_SCOPE,
            ]);
            if ($isExcludedRegime) {
                continue;
            }

            // - Une exonération hors du champ de la réforme n'a
            //   pas non plus à être transmise.
            if ($regime === TaxRegime::EXEMPTED) {
                $isOutOfScope = false;
                foreach ((array) ($tax['reason'] ?? []) as $code) {
                    $exemptionCode = VatExemptionCodeFactory::tryFrom((string) $code);
                    if ($exemptionCode?->isOutOfReportingScope() ?? false) {
                        $isOutOfScope = true;
                        break;
                    }
                }
                if ($isOutOfScope) {
                    continue;
                }
            }

            $service = Decimal::of($tax['breakdown']['service']['base'])
                ->plus($tax['breakdown']['service']['total']);

            $goods = Decimal::of($tax['breakdown']['goods']['base'])
                ->plus($tax['breakdown']['goods']['total']);

            // - Part exigible à l'encaissement, en T.T.C. :
            //   Les services, et la totalité pour un acompte.
            $amount = $service->plus($isPrepayment ? $goods : Decimal::zero());

            // - Deux postes de même taux (deux taxes à 20 %, ou plusieurs
            //   opérations non taxées) ne font qu'une ligne de déclaration.
            $amountsByRate[(string) $rate] = (
                ($amountsByRate[(string) $rate] ?? Decimal::zero())
                    ->plus($amount)
            );
        }

        $taxes = [];
        foreach ($amountsByRate as $rate => $amount) {
            // - Une ligne nulle ne déclare rien, et c'est après
            //   cumul des postes qu'on sait si elle l'est.
            if ($amount->isZero()) {
                continue;
            }

            $taxes[] = [
                'rate' => Decimal::of($rate),
                'amount' => $amount->toScale(2),
            ];
        }
        return $taxes;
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

            // - Si l'entreprise cliente est aussi en France...
            if ($buyerCountry->getCode() === 'FR') {
                // - Si c'est un service en B2B domestique, on permet l'auto-liquidation.
                if ($hasVatNumber && $isService) {
                    return [
                        TaxRegime::STANDARD,
                        TaxRegime::REVERSE_CHARGE
                            ->withExemptionCode(VatExemptionCodeFr::VATEX_FR_AE),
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

            // - Si le pays de l'entreprise cliente est dans les DROM...
            //   See https://www.impots.gouv.fr/professionnel/questions/quels-sont-les-differents-taux-de-tva-applicables-dans-les-dom
            $isDrom = in_array($buyerCountry->getCode(), self::DROM_CODES, true);
            if ($isDrom) {
                // - Si c'est la Guyane et Mayotte (qui sont exemptés de T.V.A. pour le moment) ou un produit...
                //   => Code d'exemption spécifique pour les DROM en priorité.
                $isExemptedDrom = in_array($buyerCountry->getCode(), ['GF', 'YT'], true);
                if ($isExemptedDrom || !$isService) {
                    return [
                        TaxRegime::EXEMPTED
                            ->withExemptionCode(VatExemptionCodeFr::CUSTOM_FR_DROM),
                        TaxRegime::STANDARD,
                        TaxRegime::EXEMPTED,
                    ];
                }

                // - Sinon si c'est un service dans un DROM non exempté, T.V.A standard en priorité.
                //   Note: C'est censé être la T.V.A. du pays du preneur, l'utilisateur devra
                //         gérer ceci via ses taux de T.V.A. enregistrés.
                return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
            }

            // - Sinon, si c'est un autre pays...
            return [
                TaxRegime::EXPORT->withExemptionCode(
                    $isService
                        ? VatExemptionCodeFr::CUSTOM_FR_G_SERVICE
                        : null,
                ),
                TaxRegime::EXEMPTED,
                TaxRegime::STANDARD,
            ];
        }

        //
        // - B2C.
        //

        // - Si le client est aussi en France ou dans l'aire économique européenne...
        //   (Note: pour l'EEA il y a une limite de 10000€ pour certains services qui
        //   implique de facturer avec la T.V.A. du pays du preneur, le end-user devra
        //   gérer ce cas via ses taxes et en surchargeant les lignes)
        if ($buyerCountry->getCode() === 'FR' || $buyerCountry->isEuVatMember()) {
            return [TaxRegime::STANDARD, TaxRegime::EXEMPTED];
        }

        // - Si le pays du client est dans les DROM...
        //   See https://www.impots.gouv.fr/professionnel/questions/quels-sont-les-differents-taux-de-tva-applicables-dans-les-dom
        $isDrom = in_array($buyerCountry->getCode(), self::DROM_CODES, true);
        if ($isDrom) {
            // - Si c'est un produit, code d'exemption spécifique pour les DROM en priorité.
            if (!$isService) {
                return [
                    TaxRegime::EXEMPTED
                        ->withExemptionCode(VatExemptionCodeFr::CUSTOM_FR_DROM),
                    TaxRegime::STANDARD,
                    TaxRegime::EXEMPTED,
                ];
            }

            // - Sinon si c'est un service dans un DROM non exempté, T.V.A. standard en priorité.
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
        return [
            ElectronicInvoiceFormat::FACTURX,
            ElectronicInvoiceFormat::UBL,
        ];
    }

    public static function getUblSpecification(): ?UblSpecification
    {
        return UblSpecification::EXTENDED_CTC_FR;
    }

    public static function isValidInvoiceRoutingIdentifier(string $rawValue): bool
    {
        return preg_match(self::INVOICE_ROUTING_IDENTIFIER_PATTERN, $rawValue) > 0;
    }

    public static function normalizeInvoiceRoutingIdentifier(string $rawValue): string
    {
        if (!preg_match(self::INVOICE_ROUTING_IDENTIFIER_PATTERN, $rawValue, $matches)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        return vsprintf('%s:%s', [
            InvoiceRoutingIdentifierScheme::FR_CTC->value,
            $matches['value'],
        ]);
    }

    public static function canInferDefaultInvoiceRoutingIdentifier(): bool
    {
        // - En France, l'identifiant peut être déduit du SIREN.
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
        return sprintf('%s:%s', InvoiceRoutingIdentifierScheme::FR_CTC->value, $identifier);
    }

    /** @return LegalMention[] */
    public static function getInvoiceLegalMentions(): array
    {
        return [
            LegalMention::SELLER_IDENTITY,
            LegalMention::VAT_DUE_ON_INVOICE,
            LegalMention::TRADE_REGISTER,
            LegalMention::NO_EARLY_PAYMENT_DISCOUNT,
            LegalMention::LATE_PAYMENT_PENALTY,
            LegalMention::LATE_PAYMENT_FEE,
        ];
    }

    public static function isValidVatNumber(string $rawValue): bool
    {
        if (!preg_match(self::VAT_NUMBER_PATTERN, $rawValue, $matches)) {
            return false;
        }

        // - La forme ne fait pas tout : les deux premiers chiffres sont une clé de
        //   contrôle du SIREN qui les suit.
        $digits = $matches['digits'];
        return (int) substr($digits, 0, 2) === self::getVatNumberKey(
            (int) substr($digits, 2, 9),
        );
    }

    public static function normalizeVatNumber(string $rawValue): string
    {
        if (!preg_match(self::VAT_NUMBER_PATTERN, $rawValue, $matches)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        if (!self::isValidVatNumber($rawValue)) {
            throw new \InvalidArgumentException('Invalid value.');
        }

        return sprintf('FR%s', $matches['digits']);
    }

    public static function inferVatNumberFromCompanyIdentifier(string $companyIdentifier): string|null
    {
        $siren = substr($companyIdentifier, 0, 9);
        $vatNumberKey = str_pad(
            (string) self::getVatNumberKey((int) $siren),
            2,
            '0',
            STR_PAD_LEFT,
        );
        return static::normalizeVatNumber(sprintf('FR%s%s', $vatNumberKey, $siren));
    }

    public static function inferBusinessProcessType(Invoice $invoice): BusinessProcessTypeInterface
    {
        // - Les factures des entités publiques sont déposées sur Chorus Pro,
        //   dont les cadres de facturation ont leur propre référentiel.
        if ($invoice->buyer_is_public_entity) {
            return BusinessProcessTypeChorus::INVOICE;
        }

        // - En cas d'acompte, le type de facturation doit être hérité du devis
        //   parent afin d'être cohérent avec la facture de solde correspondante.
        $type = $invoice->is_prepayment && $invoice->parent_estimate !== null
            ? $invoice->parent_estimate->type
            : $invoice->type;

        return match ($type) {
            BillingType::GOODS => (
                $invoice->is_prepayment_final
                    ? BusinessProcessTypeFr::GOODS_FINAL_INVOICE
                    : BusinessProcessTypeFr::GOODS_INVOICE
            ),
            BillingType::SERVICES => (
                $invoice->is_prepayment_final
                    ? BusinessProcessTypeFr::SERVICES_FINAL_INVOICE
                    : BusinessProcessTypeFr::SERVICES_INVOICE
            ),
            BillingType::BOTH => (
                $invoice->is_prepayment_final
                    ? BusinessProcessTypeFr::MIXED_FINAL_INVOICE
                    : BusinessProcessTypeFr::MIXED_INVOICE
            ),
        };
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

        $code = strtoupper(str_replace('.', '', $matches['code']));
        return vsprintf('%s.%s', [
            substr($code, 0, 2),
            substr($code, 2),
        ]);
    }

    /** @return LegalTypeFr[] */
    public static function getLegalTypes(): array
    {
        return LegalTypeFr::cases();
    }

    public static function getGlobalVatExemptionCodes(): array
    {
        return VatExemptionCodeFr::globals();
    }

    public static function getLineVatExemptionCodes(TaxRegime $regime): array
    {
        return VatExemptionCodeFr::lines($regime);
    }

    public static function hasSimpleVatSystem(): bool
    {
        return true;
    }

    public static function getVatRates(?bool $extended = true): array
    {
        $baseRates = [
            '20', // Taux normal
            '10', // Taux intermédiaire
            '5.5', // Taux réduit
            '2.1', // Taux super réduit
        ];

        return !$extended ? $baseRates : [
            ...$baseRates,

            // - DROM
            '8.5',
            '1.05',

            // - Corse
            '13',
            '0.9',
            '1.75',

            // - Autres taux (cf. BR-FR-16)
            '19.6', '7', '20.6', '9.2', '9.6',

            // - Taux zéro
            '0',
        ];
    }

    /**
     * Retourne la clé de contrôle du numéro de T.V.A. correspondant à un SIREN.
     *
     * @param int $siren Le SIREN concerné.
     *
     * @return int La clé de contrôle, de 0 à 96.
     */
    private static function getVatNumberKey(int $siren): int
    {
        return (12 + 3 * ($siren % 97)) % 97;
    }
}
