<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Loxya\Models\Estimate;
use Loxya\Models\Invoice;
use Loxya\Models\InvoicePayment;
use Loxya\Support\Country;
use Loxya\Support\Data\AssociationIdentifierScheme;
use Loxya\Support\Data\ElectronicInvoiceFormat;
use Loxya\Support\Data\IdentifierScheme;
use Loxya\Support\Data\LegalType\LegalTypeInterface;
use Loxya\Support\Invoicing\BusinessProcessType\BusinessProcessTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\LegalMention;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\StrictTaxRegime;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\UblSpecification;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeInterface;
use Loxya\Support\Math\Decimal;

interface CountryMetadataInterface
{
    /**
     * Retourne les méta-données des identifiants de société utilisés par le pays.
     * (e.g. SIREN / SIRET en France)
     *
     * @return list<array{
     *            isPrecise: bool,
     *            scheme: IdentifierScheme,
     *            isMatching: callable(string): bool,
     *            normalize: callable(string): string,
     *         }>
     *         Une liste avec les métadonnées des identifiants de société.
     */
    public static function getCompanyIdentifiers(): array;

    /**
     * Retourne les méta-données de l'identifiant d'association utilisé par le pays.
     * (e.g. RNA en France)
     *
     * @return array{
     *             scheme: AssociationIdentifierScheme,
     *             isMatching: callable(string): bool,
     *             normalize: callable(string): string,
     *         }|null
     *         Les métadonnées de l'identifiant d'association, ou `null` si le pays n'en a pas.
     */
    public static function getAssociationIdentifier(): array|null;

    /**
     * Retourne la liste des devises supportées par le pays.
     * Le premier élément est considéré comme la devise principale.
     *
     * @return list<string> La liste des codes de devise ISO 4217 (e.g. `EUR`).
     */
    public static function getCurrencies(): array;

    /**
     * La forme juridique doit-elle être affichée sur les documents ?
     *
     * @return bool `true` si oui, `false` sinon.
     */
    public static function mustShowLegalType(): bool;

    /**
     * Le capital social doit-il être affiché sur les documents ?
     *
     * @return bool `true` si oui, `false` sinon.
     */
    public static function mustShowShareCapital(): bool;

    /**
     * La mention d'immatriculation au registre du commerce
     * doit-elle être affichée sur les documents ?
     *
     * @return bool `true` si oui, `false` sinon.
     */
    public static function mustShowTradeRegister(): bool;

    /**
     * Le code d'activité doit-il être affiché sur les documents ?
     *
     * @return bool `true` si oui, `false` sinon.
     */
    public static function canShowActivityCode(): bool;

    /**
     * Indique si deux pays appartiennent à la même zone de T.V.A.
     *
     * @param Country $otherCountry L'autre instance à comparer à celle-ci.
     *
     * @return bool `true` si les deux pays sont membres d'un même zone T.V.A., `false` sinon.
     */
    public static function isSameVatArea(Country $otherCountry): bool;

    /**
     * Le numéro d'enregistrement (SIRET, BCE, ...) est-il
     * requis pour un vendeur dans le pays ?
     *
     * @return bool `true` si le numéro d'enregistrement est requis, `false` sinon.
     */
    public static function requireSellerRegistrationId(): bool;

    /**
     * Le numéro d'enregistrement (SIRET, BCE, ...) est-il
     * requis pour un acheteur "société" dans le pays ?
     *
     * @param ?Country $buyerCountry Pays de l'acheteur.
     *                               Si non spécifié, le pays sera réputé être le pays courant.
     *
     * @return bool `true` si le numéro d'enregistrement est requis, `false` sinon.
     */
    public static function requireBuyerRegistrationId(?Country $buyerCountry = null): bool;

    /**
     * Le numéro de T.V.A. est-il requis pour un acheteur "société" dans le pays ?
     *
     * @param ?Country $buyerCountry Pays de l'acheteur.
     *                               Si non spécifié, le pays sera réputé être le pays courant.
     *
     * @return bool `true` si le numéro de T.V.A. est requis, `false` sinon.
     */
    public static function requireBuyerVatNumber(?Country $buyerCountry = null): bool;

    /**
     * L'adresse est-elle requise pour un acheteur dans le pays ?
     *
     * @param bool $isCompany Est-ce que l'acheteur est une société ?
     *
     * @return bool `true` si l'adresse est requise, `false` sinon.
     */
    public static function requireBuyerAddress(bool $isCompany): bool;

    /**
     * Retourne les régimes de taxe applicables pour une ligne de devis ou facture.
     *
     * Les régimes sont retournés dans l'ordre de priorité, le premier étant le plus susceptible d'être utilisé.
     *
     * @param BuyerInterface $buyer     Le client lié.
     * @param bool           $isService `true` si c'est une ligne de service, `false` si c'est un bien.
     *
     * @return list<TaxRegime|StrictTaxRegime> La liste des régimes de taxes applicables.
     */
    public static function getLineAvailableTaxRegimes(BuyerInterface $buyer, bool $isService): array;

    /**
     * Retourne les formats de e-invoicing utilisés pour le pays courant.
     *
     * @return list<ElectronicInvoiceFormat> Les formats e-invoicing possibles.
     */
    public static function getElectronicInvoiceFormats(): array;

    /**
     * Le pays a-t-il, à ce jour, la facturation électronique
     * (invoicing et/ou e-reporting) active et prise en charge par Loxya ?
     *
     * @return bool `true` si la facturation électronique est active, `false` sinon.
     */
    public static function hasInvoiceReporting(): bool;

    /**
     * La facturation électronique était-elle en vigueur, dans ce pays,
     * pour cette facture (ou future facture pour un devis) ?
     *
     * @param Invoice|Estimate $document La facture ou le devis à partir duquel une facture sera générée.
     *
     * @return bool `true` si la facturation électronique était en vigueur, `false` sinon.
     */
    public static function isInReportingEra(Invoice|Estimate $document): bool;

    /**
     * Une facture (ou future facture pour un devis) doit-elle faire l'objet d'un
     * reporting (e-invoicing / e-reporting) dans ce pays ?
     *
     * @param Invoice|Estimate $document La facture ou le devis à partir duquel une facture sera générée.
     *
     * @return bool `true` si la facture doit être reportée, `false` sinon.
     */
    public static function mustReportInvoice(Invoice|Estimate $document): bool;

    /**
     * Les paiements d'une facture (ou future facture pour un devis) doivent-ils
     * faire l'objet d'un e-reporting (T.V.A. exigible à l'encaissement) dans ce pays ?
     *
     * @param Invoice|Estimate $document La facture ou le devis à partir duquel une facture sera générée.
     *
     * @return bool `true` si les paiements doivent être reportés, `false` sinon.
     */
    public static function mustReportPayment(Invoice|Estimate $document): bool;

    /**
     * Par quel circuit une facture (ou future facture pour un devis)
     * est-elle transmise, dans ce pays ?
     *
     * Certaines factures sont attendues sur un portail dédié que Loxya n'alimente
     * pas : leur transmission reste alors à la charge de l'organisation, et le
     * circuit rendu dit lequel.
     *
     * @param Invoice|Estimate $document La facture ou le devis à partir
     *                                   duquel une facture sera générée.
     *
     * @return ReportingChannel Le circuit de transmission de la facture.
     */
    public static function getInvoiceReportingChannel(Invoice|Estimate $document): ReportingChannel;

    /**
     * Ventilation par taux de la part d'un paiement dont les données
     * doivent être transmises, dans ce pays.
     *
     * Toutes les opérations d'une facture ne sont pas exigibles à l'encaissement :
     * seule la fraction qui l'est entre dans la transmission, le reste n'a pas à
     * y figurer. L'éligibilité de la facture elle-même relève de `mustReportPayment`,
     * qui doit avoir été vérifiée en amont.
     *
     * @param InvoicePayment $payment Le paiement concerné.
     *
     * @return list<array{ rate: Decimal, amount: Decimal }>|null
     *         La ventilation par taux de la part transmissible, en T.T.C.,
     *         ou `null` à défaut de ventilation connue pour le paiement.
     */
    public static function getReportablePaymentTaxes(InvoicePayment $payment): ?array;

    /**
     * Retourne la spécification UBL utilisée par le pays pour les factures électroniques.
     *
     * @return UblSpecification|null La spécification UBL, ou `null` si le pays
     *                               ne supporte pas la facturation électronique UBL.
     */
    public static function getUblSpecification(): ?UblSpecification;

    /**
     * Permet de vérifier qu'une valeur est un identifiant de
     * routage e-facturation valide pour le pays.
     *
     * @param string $rawValue La valeur à vérifier.
     *
     * @return bool `true` si la valeur est valide, `false` sinon.
     */
    public static function isValidInvoiceRoutingIdentifier(string $rawValue): bool;

    /**
     * Permet de normaliser un identifiant de routage e-facturation du pays.
     *
     * @param string $rawValue L'identifiant à normaliser.
     *
     * @return string L'identifiant de routage e-facturation, normalisé.
     */
    public static function normalizeInvoiceRoutingIdentifier(string $rawValue): string;

    /**
     * Indique si l'identifiant de routage e-facturation par défaut peut être
     * déduit automatiquement depuis un identifiant de société.
     *
     * @return bool `true` si l'identifiant peut être déduit, `false` sinon.
     */
    public static function canInferDefaultInvoiceRoutingIdentifier(): bool;

    /**
     * Tente de déduire l'identifiant de routage e-facturation
     * par défaut via un identifiant de société.
     *
     * @param string $companyIdentifier Un identifiant de société, principal ou non.
     *
     * @return string|null L'identifiant de routage déduit, ou `null` s'il n'a pas pu être déduit.
     */
    public static function inferDefaultInvoiceRoutingIdentifier(string $companyIdentifier): string|null;

    /**
     * Retourne les mentions légales obligatoires (ou habituellement
     * attendues) pour les factures émises dans ce pays.
     *
     * @return list<LegalMention> Les mentions applicables pour ce pays.
     */
    public static function getInvoiceLegalMentions(): array;

    /**
     * Permet de vérifier qu'une valeur est un code d'activité valide pour le pays.
     *
     * @param string $rawValue La valeur à vérifier.
     *
     * @return bool `true` si la valeur est valide, `false` sinon.
     */
    public static function isValidActivityCode(string $rawValue): bool;

    /**
     * Permet de normaliser un code d'activité du pays.
     *
     * @return string Le code d'activité, normalisé.
     */
    public static function normalizeActivityCode(string $rawValue): string;

    /**
     * Retourne l'identifiant sous lequel est désigné un acheteur étranger.
     *
     * @param BuyerInterface $buyer L'acheteur à identifier.
     *
     * @return array{scheme: string, value: string}|null L'identifiant, ou `null` à
     *                                                   défaut d'en avoir un.
     */
    public static function inferForeignBuyerIdentifier(BuyerInterface $buyer): array|null;

    /**
     * Tente de déduire (si possible) le numéro de T.V.A depuis un identifiant de société.
     *
     * @param string $companyIdentifier Un identifiant de société, principal ou non.
     *
     * @return string|null Le numéro de T.V.A. s'il a pû être déduit, `null` sinon.
     */
    public static function inferVatNumberFromCompanyIdentifier(string $companyIdentifier): string|null;

    /**
     * Permet de normaliser un numéro de T.V.A. du pays.
     *
     * @return string Le numéro de T.V.A., normalisé.
     */
    public static function normalizeVatNumber(string $rawValue): string;

    /**
     * Permet de vérifier qu'une valeur est un numéro de T.V.A. valide pour le pays.
     *
     * @param string $rawValue La valeur à vérifier.
     *
     * @return bool `true` si la valeur est valide, `false` sinon.
     */
    public static function isValidVatNumber(string $rawValue): bool;

    /**
     * Permet de récupérer les formes juridiques liées au pays.
     *
     * @return list<LegalTypeInterface> La liste des formes juridiques.
     */
    public static function getLegalTypes(): array;

    /**
     * Permet de récupérer les codes d'exemption de T.V.A globaux pour le pays.
     *
     * On entends par "global" un code qui s'applique à une organisation entière
     * (e.g. la franchise en base en France ou en Belgique).
     *
     * @return list<VatExemptionCodeInterface> La liste des codes d'exemption de T.V.A. globaux.
     */
    public static function getGlobalVatExemptionCodes(): array;

    /**
     * Permet de récupérer les codes d'exemption de T.V.A. applicable aux lignes de facture pour le pays.
     *
     * @param TaxRegime $regime Le régime pour lequel on veut récupérer les codes d'exemption.
     *
     * @return list<VatExemptionCodeInterface> La liste des codes d'exemption de T.V.A. de ligne.
     */
    public static function getLineVatExemptionCodes(TaxRegime $regime): array;

    /**
     * Retourne le cadre de facturation / type de processus métier à utiliser pour
     * une facture dans le cadre de la facturation électronique.
     *
     * @param Invoice $invoice La facture dont on veut récupérer le cadre de facturation.
     *
     * @return ?BusinessProcessTypeInterface Le type de processus métier déduit, ou `null` si on a pas l'information.
     */
    public static function inferBusinessProcessType(Invoice $invoice): ?BusinessProcessTypeInterface;

    /**
     * Le pays a-t-il un système de T.V.A. simple ?
     *
     * Un système de T.V.A. simple implique qu'un seul taux de
     * T.V.A est appliqué à la fois (à l'inverse d'un système comme
     * celui en vigueur au Québec par exemple).
     *
     * @return bool `true` si le pays a un système de T.V.A. simple, `false`.
     */
    public static function hasSimpleVatSystem(): bool;

    /**
     * Retourne les taux de T.V.A. autorisés pour le pays.
     *
     * @param ?bool $extended Dois-t'on retourner la liste étendue des taxes ?
     *
     * @return list<numeric-string> Liste des taux de T.V.A. autorisés.
     */
    public static function getVatRates(?bool $extended = true): array;
}
