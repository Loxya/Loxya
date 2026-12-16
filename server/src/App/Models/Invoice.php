<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Carbon\CarbonImmutable;
use horstoeko\zugferd\codelists\ZugferdAllowanceCodes;
use horstoeko\zugferd\codelists\ZugferdTextSubjectCodeQualifiers;
use horstoeko\zugferd\codelists\ZugferdUnitCodes;
use horstoeko\zugferd\codelists\ZugferdVatTypeCodes;
use horstoeko\zugferd\ZugferdProfiles;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection as CoreCollection;
use Loxya\Config\Config;
use Loxya\Config\Enums\Feature;
use Loxya\Config\Enums\InvoiceTransmissionMode;
use Loxya\Console\Command\Sync\ReportingCommand as SyncReportingCommand;
use Loxya\Contracts\Journalable;
use Loxya\Contracts\Pdfable;
use Loxya\Contracts\Serializable;
use Loxya\Models\Casts\AsCountry;
use Loxya\Models\Casts\AsDecimal;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\BillingType;
use Loxya\Models\Enums\CustomFieldType;
use Loxya\Models\Enums\EstimateStatus;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Traits\HasUuid;
use Loxya\Models\Traits\Serializer;
use Loxya\Services\Cloud;
use Loxya\Services\I18n;
use Loxya\Support\Address;
use Loxya\Support\Addressing\AddressField;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Collections\MaterialsCollection;
use Loxya\Support\Country;
use Loxya\Support\Data\ElectronicInvoiceFormat;
use Loxya\Support\Data\LegalType\LegalTypeFactory;
use Loxya\Support\Data\LegalType\LegalTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\FacturxBuilder;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Invoicing\InvoiceType;
use Loxya\Support\Invoicing\Journal\EntryType;
use Loxya\Support\Invoicing\LegalMention;
use Loxya\Support\Invoicing\PaymentMethod;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\ReportingProcessType;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatDueDateCode;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFactory;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeInterface;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Math\RoundingMode;
use Loxya\Support\Pdf\Document as PdfDocument;
use Loxya\Support\Pdf\PdfInterface;
use Loxya\Support\Pdf\RawPdf;
use Loxya\Support\Period;
use Loxya\Support\Str;
use Loxya\Support\Validation\Rules\SchemaStrict;
use Loxya\Support\Validation\ValidationsException;
use Loxya\Support\Validation\Validator as V;
use Loxya\Support\Xml\Xml;
use Loxya\Support\Xml\XmlInterface;
use NumNum\UBL as Ubl;
use Respect\Validation\Rules as Rule;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

/**
 * Facture.
 *
 * // - Tax type.
 * @phpstan-type TaxBreakdown array{
 *     service: array{ base: Decimal, total: Decimal },
 *     goods: array{ base: Decimal, total: Decimal }
 * }
 * @phpstan-type TaxDataSpecial array{
 *     type: value-of<TaxRegime>,
 *     reason: list<string>,
 *     base: Decimal,
 *     breakdown: TaxBreakdown,
 * }
 * @phpstan-type TaxDataStandard array{
 *     type: value-of<TaxRegime>,
 *     name?: string,
 *     value: Decimal,
 *     base: Decimal,
 *     total: Decimal,
 *     breakdown: TaxBreakdown,
 * }
 * @phpstan-type TaxDataLegacy array{
 *     name: string,
 *     is_rate: bool,
 *     value: Decimal,
 *     total: Decimal,
 * }
 * @phpstan-type TaxData TaxDataSpecial|TaxDataStandard|TaxDataLegacy
 *
 * // - Discount type.
 * @phpstan-type TaxDataSpecialDiscount array{
 *     type: value-of<TaxRegime>,
 *     reason: list<string>,
 * }
 * @phpstan-type TaxDataStandardDiscount array{
 *     type: value-of<TaxRegime>,
 *     name?: string,
 *     value: Decimal,
 * }
 * @phpstan-type TaxDataDiscount (
 *     TaxDataSpecialDiscount |
 *     TaxDataStandardDiscount |
 *     TaxDataStandardDiscount[]
 * )
 * @phpstan-type DiscountData array{
 *    base: Decimal,
 *    value: Decimal,
 *    total: Decimal,
 *    tax: TaxDataDiscount,
 * }
 *
 * @property-read ?int $id
 * @property-read string $uuid
 * @property-read BillingType $type
 * @property value-of<BillingFormat> $format
 * @property value-of<InvoiceStatus> $status
 * @property string|null $number
 * @property string|null $order_number
 * @property CarbonImmutable|null $date
 * @property string|null $due_date
 * @property int|null $due_delay
 * @property-read ?string $path
 * @property-read ?array{ pdf: string, ubl: string|null } $url
 * @property string $seller_legal_name
 * @property string|null $seller_registration_id
 * @property string|null $seller_vat_number
 * @property string|null $seller_routing_identifier
 * @property value-of<LegalTypeInterface>|null $seller_legal_type
 * @property Decimal|null $seller_share_capital
 * @property string|null $seller_activity_code
 * @property string|null $seller_trade_registry_city
 * @property string|null $seller_street
 * @property string|null $seller_additional_street
 * @property string|null $seller_postal_code
 * @property string|null $seller_administrative_area
 * @property string|null $seller_locality
 * @property-read Address $seller_address
 * @property Country $seller_country
 * @property string|null $seller_email
 * @property string|null $seller_phone
 * @property int $buyer_id
 * @property-read Beneficiary $buyer
 * @property value-of<LegalEntityType> $buyer_type
 * @property string|null $buyer_reference
 * @property string|null $buyer_legal_name
 * @property bool $buyer_is_public_entity
 * @property bool $buyer_is_association
 * @property bool $buyer_is_unregistered
 * @property string|null $buyer_registration_id
 * @property string|null $buyer_association_identifier
 * @property string|null $buyer_vat_number
 * @property string|null $buyer_service_code
 * @property string|null $buyer_routing_identifier
 * @property string|null $buyer_first_name
 * @property string|null $buyer_last_name
 * @property-read string|null $buyer_full_name
 * @property string|null $buyer_street
 * @property string|null $buyer_additional_street
 * @property string|null $buyer_postal_code
 * @property string|null $buyer_administrative_area
 * @property string|null $buyer_locality
 * @property-read Address $buyer_address
 * @property Country $buyer_country
 * @property string|null $buyer_email
 * @property string|null $buyer_phone
 * @property string|null $booking_type
 * @property int|null $booking_id
 * @property-read Event|null $booking
 * @property string|null $booking_title
 * @property string|null $booking_reference
 * @property CarbonImmutable|null $booking_start_date
 * @property CarbonImmutable|null $booking_end_date
 * @property bool|null $booking_is_full_days
 * @property Period|null $booking_period
 * @property bool $is_electronic
 * @property bool $has_reporting
 * @property-read ReportingProcessType|null $reporting_process_type
 * @property-read ReportingChannel|null $reporting_channel
 * @property-read bool $has_data_reporting_only
 * @property-read bool $has_external_reporting
 * @property-read bool $has_payment_reporting
 * @property-read bool $is_reportable
 * @property-read bool $is_unreportable
 * @property-read bool $is_reported
 * @property bool $is_manually_delivered
 * @property bool $is_manually_handled
 * @property-read bool $is_delivered
 * @property-read bool $is_reporting_rejected
 * @property-read bool $is_reporting_failed
 * @property-read bool $has_unreported_payments
 * @property-read bool $has_failures
 * @property-read bool $has_issues
 * @property bool $is_prepayment
 * @property-read bool $is_draft
 * @property-read bool $is_obsolete
 * @property-read bool $is_prepayment_final
 * @property-read bool $is_paid
 * @property-read bool $is_overdue
 * @property-read bool $is_cancelled
 * @property-read bool $is_cancellable
 * @property bool $is_credit_note
 * @property-read bool $is_cancellation
 * @property-read bool $is_refund
 * @property bool $is_internal
 * @property bool $is_vat_due_on_invoice
 * @property int|null $parent_invoice_id
 * @property-read Invoice|null $parent_invoice
 * @property-read Invoice|null $parentInvoice
 * @property int|null $parent_estimate_id
 * @property-read Estimate|null $parent_estimate
 * @property-read Estimate|null $parentEstimate
 * @property Decimal|null $degressive_rate
 * @property Decimal|null $daily_total
 * @property Decimal $total_without_global_discount
 * @property-read Decimal $global_discount_base
 * @property Decimal $global_discount_rate
 * @property list<DiscountData> $global_discount_breakdown
 * @property Decimal $total_global_discount
 * @property Decimal $total_without_taxes
 * @property value-of<TaxRegime>|null $global_tax_regime
 * @property value-of<VatExemptionCodeInterface>|null $global_tax_exemption_code
 * @property string|null $global_tax_exemption_reason
 * @property-read array|null $raw_global_tax_breakdown
 * @property TaxBreakdown|null $global_tax_breakdown
 * @property-read array|null $raw_total_taxes
 * @property list<TaxData>|null $total_taxes
 * @property Decimal $total_with_taxes
 * @property Decimal|null $total_replacement
 * @property string|null $special_mentions
 * @property string $currency
 * @property string $lang
 * @property int|null $author_id
 * @property-read User|null $author
 * @property array $metadata
 * @property-read Invoice|null $childInvoice
 * @property-read Invoice|null $child_invoice
 * @property-read InvoiceReporting|null $reporting
 * @property-read CarbonImmutable $created_at
 * @property-read CarbonImmutable|null $updated_at
 * @property-read CarbonImmutable|null $deleted_at
 *
 * @property-read Collection<array-key, InvoiceMaterial> $materials
 * @property-read Collection<array-key, InvoiceExtra> $extras
 * @property-read Collection<array-key, Invoice> $prepayment_invoices
 * @property-read Collection<array-key, Invoice> $prepaymentInvoices
 * @property-read Collection<array-key, InvoicePayment> $payments
 * @property-read Collection<array-key, InvoiceJournalEntry> $journalEntries
 * @property-read Collection<array-key, Invoice> $childInvoices
 * @property-read Collection<array-key, Property> $totalisable_properties
 *
 * @method static Builder<static> search(string|string[] $term)
 * @method static Builder<static> withStatus(InvoiceStatus[] | InvoiceStatus $status)
 * @method static Builder<static> withReportingStatus(InvoiceStatus[] | InvoiceStatus $status)
 * @method static Builder<static> withoutReportingStatus(InvoiceStatus[] | InvoiceStatus $status)
 * @method static Builder<static> withFailures(bool $includeHandled = true)
 * @method static Builder<static> cancelled()
 * @method static Builder<static> withIssues()
 */
#[Table('invoices')]
final class Invoice extends BaseModel implements Serializable, Pdfable, Journalable, BuyerInterface
{
    use HasUuid;
    use Serializer;
    use SoftDeletes;

    // - Types de sérialisation.
    public const string SERIALIZE_EXCERPT = 'excerpt';
    public const string SERIALIZE_DEFAULT = 'default';
    public const string SERIALIZE_DETAILS = 'details';

    private const string PDF_BASEPATH = (
        DATA_FOLDER . DS . 'invoices'
    );

    /**
     * Délai maximum, en millisecondes, d'attente de la fin
     * d'une synchronisation en cours (`sync:reporting`)
     * avant de déposer une facture.
     */
    private const int REPORTING_SYNC_WAIT_TIMEOUT = 10_000; // - 10 secondes.

    protected $attributes = [
        'has_reporting' => false,
        'is_prepayment' => false,
        'is_credit_note' => false,
        'is_internal' => false,
        'is_manually_delivered' => false,
        'is_manually_handled' => false,
        'buyer_is_public_entity' => false,
        'buyer_is_association' => false,
        'buyer_is_unregistered' => false,
    ];

    public function __construct(array $attributes = [])
    {
        $attributes['format'] ??= BillingFormat::current()->value;
        $attributes['status'] ??= InvoiceStatus::DRAFT->value;
        parent::__construct($attributes);

        $this->validation = fn () => [
            'uuid' => V::custom($this->checkUuid(...)),
            'format' => V::enumValue(BillingFormat::class),
            'status' => V::custom($this->checkStatus(...)),
            'number' => V::custom($this->checkNumber(...)),
            'order_number' => V::nullable(V::length(2, 50)),
            'date' => V::custom($this->checkDate(...)),
            'due_date' => V::custom($this->checkDueDate(...)),
            'due_delay' => V::custom($this->checkDueDelay(...)),
            'seller_legal_name' => V::notEmpty()->length(2, 100),
            'seller_registration_id' => V::custom($this->checkSellerRegistrationId(...)),
            'seller_vat_number' => V::custom($this->checkSellerVatNumber(...)),
            'seller_routing_identifier' => V::custom($this->checkSellerRoutingIdentifier(...)),
            'seller_legal_type' => V::custom($this->checkSellerLegalType(...)),
            'seller_share_capital' => V::custom($this->checkSellerShareCapital(...)),
            'seller_activity_code' => V::custom($this->checkSellerActivityCode(...)),
            'seller_trade_registry_city' => V::nullable(V::stringVal()->length(null, 50)),
            'seller_street' => V::custom($this->checkSellerStreet(...)),
            'seller_additional_street' => V::custom($this->checkSellerAdditionalStreet(...)),
            'seller_postal_code' => V::custom($this->checkSellerPostalCode(...)),
            'seller_administrative_area' => V::custom($this->checkSellerAdministrativeArea(...)),
            'seller_locality' => V::custom($this->checkSellerLocality(...)),
            'seller_country' => V::notEmpty()->countryCode(),
            'seller_email' => V::nullable(V::email()),
            'seller_phone' => V::custom($this->checkSellerPhone(...)),
            'buyer_id' => V::custom($this->checkBuyerId(...)),
            'buyer_type' => V::enumValue(LegalEntityType::class),
            'buyer_reference' => V::nullable(V::length(null, 191)),
            'buyer_legal_name' => V::custom($this->checkBuyerLegalName(...)),
            'buyer_is_public_entity' => V::custom($this->checkBuyerIsPublicEntity(...)),
            'buyer_is_association' => V::custom($this->checkBuyerIsAssociation(...)),
            'buyer_is_unregistered' => V::custom($this->checkBuyerIsUnregistered(...)),
            'buyer_registration_id' => V::custom($this->checkBuyerRegistrationId(...)),
            'buyer_association_identifier' => V::custom($this->checkBuyerAssociationIdentifier(...)),
            'buyer_vat_number' => V::custom($this->checkBuyerVatNumber(...)),
            'buyer_service_code' => V::nullable(V::length(null, 50)),
            'buyer_routing_identifier' => V::custom($this->checkBuyerRoutingIdentifier(...)),
            'buyer_first_name' => V::custom($this->checkBuyerFirstName(...)),
            'buyer_last_name' => V::custom($this->checkBuyerLastName(...)),
            'buyer_street' => V::custom($this->checkBuyerStreet(...)),
            'buyer_additional_street' => V::custom($this->checkBuyerAdditionalStreet(...)),
            'buyer_postal_code' => V::custom($this->checkBuyerPostalCode(...)),
            'buyer_administrative_area' => V::custom($this->checkBuyerAdministrativeArea(...)),
            'buyer_locality' => V::custom($this->checkBuyerLocality(...)),
            'buyer_country' => V::notEmpty()->countryCode(),
            'buyer_email' => V::nullable(V::email()),
            'buyer_phone' => V::custom($this->checkBuyerPhone(...)),
            'booking_type' => V::custom($this->checkBookingType(...)),
            'booking_id' => V::custom($this->checkBookingId(...)),
            'booking_title' => V::custom($this->checkBookingTitle(...)),
            'booking_reference' => V::custom($this->checkBookingReference(...)),
            'booking_start_date' => V::custom($this->checkBookingStartDate(...)),
            'booking_end_date' => V::custom($this->checkBookingEndDate(...)),
            'booking_is_full_days' => V::custom($this->checkBookingIsFullDays(...)),
            'is_electronic' => V::boolType(),
            'has_reporting' => V::custom($this->checkHasReporting(...)),
            'is_prepayment' => V::custom($this->checkIsPrepayment(...)),
            'is_credit_note' => V::custom($this->checkIsCreditNote(...)),
            'is_internal' => V::custom($this->checkIsInternal(...)),
            'is_manually_delivered' => V::boolType(),
            'is_manually_handled' => V::custom($this->checkIsManuallyHandled(...)),
            'is_vat_due_on_invoice' => V::boolType(),
            'parent_estimate_id' => V::custom($this->checkParentEstimateId(...)),
            'parent_invoice_id' => V::custom($this->checkParentInvoiceId(...)),
            'degressive_rate' => V::custom($this->checkDegressiveRate(...)),
            'daily_total' => V::custom($this->checkDailyTotal(...)),
            'global_discount_rate' => V::custom($this->checkGlobalDiscountRate(...)),
            'global_discount_breakdown' => V::custom($this->checkGlobalDiscountBreakdown(...)),
            'total_without_global_discount' => V::custom($this->checkAmount(...)),
            'total_global_discount' => V::custom($this->checkAmount(...), false),
            'total_without_taxes' => V::custom($this->checkAmount(...)),
            'global_tax_regime' => V::custom($this->checkGlobalTaxRegime(...)),
            'global_tax_exemption_code' => V::custom($this->checkGlobalTaxExemptionCode(...)),
            'global_tax_exemption_reason' => V::custom($this->checkGlobalTaxExemptionReason(...)),
            'global_tax_breakdown' => V::custom($this->checkGlobalTaxBreakdown(...)),
            'total_taxes' => V::custom($this->checkTotalTaxes(...)),
            'total_with_taxes' => V::custom($this->checkAmount(...)),
            'total_replacement' => V::nullable(V::custom($this->checkAmount(...), false)),
            'special_mentions' => V::nullable(V::stringType()),
            'currency' => V::custom($this->checkCurrency(...)),
            'lang' => V::nullable(V::in(array_keys(I18n::AVAILABLE_LANGUAGES))),
            'author_id' => V::custom($this->checkAuthorId(...)),
            'metadata' => V::custom($this->checkMetadata(...)),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkUuid(mixed $value): mixed
    {
        V::notEmpty()->uuid(4)->check($value);

        $alreadyExists = static::query()
            ->where('uuid', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->exists();

        return !$alreadyExists;
    }

    protected function checkStatus(mixed $value): mixed
    {
        V::create()
            ->in([
                InvoiceStatus::DRAFT->value,
                InvoiceStatus::PENDING->value,
                InvoiceStatus::SENT->value,
            ])
            ->check($value);

        // - Si on est dans un update et que le champ n'a pas changé, on laisse passer.
        if ($this->exists && !$this->isDirty('status')) {
            return true;
        }

        // - Une facture interne n'a rien à envoyer : son statut n'évolue pas.
        if ($this->exists && $this->is_internal) {
            return false;
        }

        // - Une facture transmise en e-invoicing (statut piloté par la plateforme) ou
        //   déclarée transmise hors Loxya (statut déduit de cette déclaration) a son
        //   statut dérivé de sa transmission : Le modifier n'aurait aucun effet, seul
        //   un passage à "envoyée", qui ne fait que le refléter, reste possible.
        $reportingMode = $this->exists ? $this->reporting?->mode : null;
        $isReportingPiloted = (
            $reportingMode !== null &&
            $reportingMode !== ReportingMode::EREPORTING->value
        );
        if ($isReportingPiloted) {
            return $value === InvoiceStatus::SENT->value;
        }

        if ($value === InvoiceStatus::DRAFT->value) {
            // - Une fois finalisé, une facture ne peut plus revenir à l'état "brouillon".
            if ($this->exists && $this->getOriginal('status') !== InvoiceStatus::DRAFT->value) {
                return false;
            }

            // - Les factures d'acompte et les avoirs ne passent pas par l'état "brouillon".
            $isPrepaymentRaw = $this->getAttributeUnsafeValue('is_prepayment');
            $isPrepayment = V::boolType()->validate($isPrepaymentRaw) ? $isPrepaymentRaw : false;
            $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
            $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
            return !$isPrepayment && !$isCreditNote;
        }

        // - On ne peut pas remettre une facture en "en attente d'envoi" si des
        //   paiements ont déjà été enregistrés dessus.
        return $value === InvoiceStatus::PENDING->value && $this->exists
            ? $this->payments->isEmpty()
            : true;
    }

    protected function checkDate(): mixed
    {
        // - Un brouillon n'a pas de date d'émission.
        $statusRaw = $this->getAttributeUnsafeValue('status');
        return $statusRaw !== InvoiceStatus::DRAFT->value
            ? V::notEmpty()->dateTime()
            : V::nullType();
    }

    protected function checkNumber(mixed $value): mixed
    {
        // - Un brouillon n'a pas de numéro.
        $statusRaw = $this->getAttributeUnsafeValue('status');
        if ($statusRaw === InvoiceStatus::DRAFT->value) {
            return V::nullType();
        }

        V::notEmpty()
            ->length(4, 20)
            ->check($value);

        $alreadyExists = static::query()
            ->where('number', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->withTrashed()
            ->exists();

        return !$alreadyExists ?: 'invoice-number-already-in-use';
    }

    protected function checkDueDate(mixed $value): mixed
    {
        V::nullable(V::date())->check($value);

        // - Si c'est un avoir ou une facture interne, pas de délai de paiement.
        $isInternalRaw = $this->getAttributeUnsafeValue('is_internal');
        $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
        $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
        $isInternal = V::boolType()->validate($isInternalRaw) ? $isInternalRaw : false;
        if ($isCreditNote || $isInternal) {
            return V::nullType();
        }

        if ($value === null) {
            $formatRaw = $this->getAttributeUnsafeValue('format');
            $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
                ? BillingFormat::current()->value
                : $formatRaw;

            // - Si c'est un ancien format, on bypass la validation stricte.
            if ($format < BillingFormat::V3->value) {
                return true;
            }

            // - Sinon, il faut au moins une des deux informations de
            //   conditions de paiement (date ou délai)
            $dueDaysRaw = $this->getAttributeUnsafeValue('due_delay');
            return $dueDaysRaw !== null ?: 'due-date-or-due-delay-required';
        }
        $dueDate = (new CarbonImmutable($value))->endOfDay();

        // - Si la date de la facture est absente (brouillon) ou invalide,
        //   on ne peut pas aller plus loin sur la cohérence relative.
        $dateRaw = $this->getAttributeUnsafeValue('date');
        if ($dateRaw === null || !V::datetime()->validate($dateRaw)) {
            return true;
        }

        return $dueDate->greaterThanOrEqualTo($dateRaw)
            ?: 'due-date-must-be-after-invoice-date';
    }

    protected function checkDueDelay(mixed $value): mixed
    {
        V::nullable(V::intVal()->min(0))->check($value);

        // - Si c'est un avoir ou une facture interne, pas de délai de paiement.
        $isInternalRaw = $this->getAttributeUnsafeValue('is_internal');
        $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
        $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
        $isInternal = V::boolType()->validate($isInternalRaw) ? $isInternalRaw : false;
        if ($isCreditNote || $isInternal) {
            return V::nullType();
        }

        // - Si une date explicite est définie, le champ due_delay ne doit pas l'être.
        $dueDateRaw = $this->getAttributeUnsafeValue('due_date');
        return $dueDateRaw === null ?: V::nullType();
    }

    protected function checkSellerRegistrationId(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }
        $sellerCountry = new Country($sellerCountryCode);

        // - Si la valeur est `null` et que le numéro d'enregistrement n'est pas requis pour
        //   les vendeurs dans le pays de l'organisation, on n'impose pas le remplissage.
        if ($value === null && !$sellerCountry->requireSellerRegistrationId()) {
            return true;
        }

        return V::notEmpty()->registrationId($sellerCountry, preciseOnly: true);
    }

    protected function checkSellerVatNumber(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        if ($value === null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        return V::vatNumber($sellerCountryCode);
    }

    protected function checkSellerRoutingIdentifier(mixed $value): mixed
    {
        V::nullable(V::stringVal())->check($value);

        // - Si la facture n'est pas électronique, pas d'identifiant de routage.
        $rawIsElectronic = $this->getAttributeUnsafeValue('is_electronic');
        $isElectronic = V::boolType()->validate($rawIsElectronic) ? $rawIsElectronic : false;
        if (!$isElectronic) {
            return V::nullType();
        }

        // - Si le pays du vendeur n'est pas valide, on ne peut pas aller plus loin.
        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        if ($sellerCountry === null) {
            return true;
        }

        // - S'il n'y a pas de facturation électronique prise en charge
        //   dans le pays du vendeur, le champ doit être à `null`.
        if (!$sellerCountry->useElectronicInvoices()) {
            return V::nullType();
        }

        // - Si la facture est hors du champ d'application de la
        //   T.V.A., on exige pas de valeur.
        if ($value === null) {
            $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
            if (!V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)) {
                return true;
            }
            return $globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value ?: 'mandatory-field';
        }

        return V::notEmpty()->invoiceRoutingIdentifier($sellerCountry);
    }

    protected function checkSellerLegalType(mixed $value): mixed
    {
        V::nullable(V::stringVal())->check($value);

        if ($value === null) {
            return true;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        if ($sellerCountry === null) {
            return true;
        }

        return V::in(array_map(
            static fn ($type) => $type->value,
            $sellerCountry->getLegalTypes(),
        ));
    }

    protected function checkSellerShareCapital(mixed $value): mixed
    {
        V::nullable(V::floatVal())->check($value);
        $value = $value !== null ? Decimal::of($value) : null;

        if ($value === null) {
            return true;
        }

        return (
            $value->isGreaterThanOrEqualTo(0) &&
            $value->isLessThan(1_000_000_000_000) &&
            $value->getScale() <= 2
        );
    }

    protected function checkSellerActivityCode(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 30))->check($value);

        if ($value === null) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        return V::activityCode($sellerCountryCode);
    }

    protected function checkSellerStreet(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkSellerAddressField(...),
                AddressField::ADDRESS_LINE1,
            );
    }

    protected function checkSellerAdditionalStreet(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkSellerAddressField(...),
                AddressField::ADDRESS_LINE2,
            );
    }

    protected function checkSellerPostalCode(mixed $value): mixed
    {
        V::create()
            ->nullable(V::length(null, 10))
            ->custom(
                $this->checkSellerAddressField(...),
                AddressField::POSTAL_CODE,
            )
            ->check($value);

        // - Si la valeur est nulle, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        return V::postalCode($sellerCountryCode);
    }

    protected function checkSellerAdministrativeArea(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkSellerAddressField(...),
                AddressField::ADMINISTRATIVE_AREA,
            );
    }

    protected function checkSellerLocality(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkSellerAddressField(...),
                AddressField::LOCALITY,
            );
    }

    protected function checkSellerAddressField(mixed $value, AddressField $field): mixed
    {
        // - Si la valeur est non nulle, on est bon.
        if ($value !== null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        $sellerCountry = new Country($sellerCountryCode);
        return !$sellerCountry->isAddressFieldMandatory($field)
            ?: 'mandatory-field';
    }

    protected function checkSellerPhone(mixed $value): mixed
    {
        V::nullable(V::phone())->check($value);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        return V::phone($sellerCountryCode);
    }

    protected function checkBuyerId(mixed $value): mixed
    {
        V::notEmpty()->intVal()->check($value);

        /** @var Beneficiary|null $buyer */
        $buyer = Beneficiary::withTrashed()->find($value);
        if ($buyer === null) {
            return false;
        }

        return !$this->exists || $this->isDirty('buyer_id')
            ? ($buyer->is_invoiceable && !$buyer->trashed())
            : true;
    }

    protected function checkBuyerLegalName(mixed $value): mixed
    {
        V::nullable(V::length(2, 191))->check($value);

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, il ne doit pas y avoir de raison
        //   sociale, sinon, la raison sociale est obligatoire.
        return $rawBuyerType === LegalEntityType::INDIVIDUAL->value
            ? V::nullType()
            : V::notEmpty();
    }

    protected function checkBuyerIsPublicEntity(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si la valeur est `false`, on est de toute façon bons.
        if ($value === false) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Seules les entreprises peuvent être des entités publiques.
        return $rawBuyerType === LegalEntityType::COMPANY->value;
    }

    protected function checkBuyerIsAssociation(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si la valeur est `false`, on est de toute façon bons.
        if ($value === false) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Seules les entreprises peuvent être des entités publiques.
        return $rawBuyerType === LegalEntityType::COMPANY->value;
    }

    protected function checkBuyerIsUnregistered(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si la valeur est `false`, on est de toute façon bons.
        if ($value === false) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Seules les entreprises peuvent être sans immatriculation.
        if ($rawBuyerType !== LegalEntityType::COMPANY->value) {
            return false;
        }

        // - Si on ne peut pas savoir si c'est une entité
        //   publique, on ne peut pas aller plus loin.
        $buyerIsPublicEntity = $this->getAttributeUnsafeValue('buyer_is_public_entity');
        if (!V::boolType()->validate($buyerIsPublicEntity)) {
            return true;
        }

        // - Une entité publique est toujours immatriculée.
        return !$buyerIsPublicEntity;
    }

    protected function checkBuyerRegistrationId(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, il ne doit pas y avoir
        //   de numéro d'immatriculation.
        if ($rawBuyerType === LegalEntityType::INDIVIDUAL->value) {
            return V::nullType();
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays de l'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $buyerCountryCode = $this->getAttributeFromArray('buyer_country');
        if (!V::countryCode()->validate($buyerCountryCode)) {
            return true;
        }

        // - Une entité sans immatriculation ne doit pas avoir de numéro d'immatriculation.
        $rawBuyerIsUnregistered = $this->getAttributeUnsafeValue('buyer_is_unregistered');
        $buyerIsUnregistered = V::boolType()->validate($rawBuyerIsUnregistered)
            ? $rawBuyerIsUnregistered
            : false;
        if ($buyerIsUnregistered) {
            return V::nullType();
        }

        // - On regarde si on peut bypass la validation si la valeur est `null`.
        if ($value === null) {
            // - Si le pays du vendeur n'est pas valide, on ne peut pas aller plus loin.
            $sellerCountryCode = $this->getAttributeFromArray('seller_country');
            if (V::countryCode()->validate($sellerCountryCode)) {
                return true;
            }

            // - Si le numéro d'enregistrement n'est pas requis pour les acheteur de
            //   ce pays dans le pays de l'organisation, on n'impose pas le remplissage.
            if (!(new Country($sellerCountryCode))->requireBuyerRegistrationId($buyerCountryCode)) {
                return true;
            }
        }

        // - Pour une entité publique, on exige l'identifiant le
        //   plus précis (ex. SIRET en France, pas SIREN).
        $rawBuyerIsPublicEntity = $this->getAttributeUnsafeValue('buyer_is_public_entity');
        $buyerIsPublicEntity = V::boolType()->validate($rawBuyerIsPublicEntity)
            ? $rawBuyerIsPublicEntity
            : false;
        return V::notEmpty()->registrationId($buyerCountryCode, preciseOnly: $buyerIsPublicEntity);
    }

    protected function checkBuyerAssociationIdentifier(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        // - L'identifiant d'association ne concerne que les associations.
        $rawBuyerIsAssociation = $this->getAttributeUnsafeValue('buyer_is_association');
        $buyerIsAssociation = V::boolType()->validate($rawBuyerIsAssociation)
            ? $rawBuyerIsAssociation
            : false;
        if (!$buyerIsAssociation) {
            return V::nullType();
        }

        // - L'identifiant d'association est facultatif.
        if ($value === null) {
            return true;
        }

        // - Si le pays de l'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $buyerCountryCode = $this->getAttributeFromArray('buyer_country');
        if (!V::countryCode()->validate($buyerCountryCode)) {
            return true;
        }
        $buyerCountry = new Country($buyerCountryCode);

        // - Certains pays ne disposent pas d'identifiant d'association.
        if (!$buyerCountry->hasAssociationIdentifier()) {
            return V::nullType();
        }

        return $buyerCountry->isValidAssociationIdentifier($value);
    }

    protected function checkBuyerVatNumber(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        // - Une entité sans immatriculation ne doit pas avoir de numéro de T.V.A.
        $rawBuyerIsUnregistered = $this->getAttributeUnsafeValue('buyer_is_unregistered');
        $buyerIsUnregistered = V::boolType()->validate($rawBuyerIsUnregistered)
            ? $rawBuyerIsUnregistered
            : false;
        if ($buyerIsUnregistered) {
            return V::nullType();
        }

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, il ne doit pas y avoir de numéro de T.V.A.
        if ($rawBuyerType === LegalEntityType::INDIVIDUAL->value) {
            return V::nullType();
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays de l'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $buyerCountryCode = $this->getAttributeFromArray('buyer_country');
        if (!V::countryCode()->validate($buyerCountryCode)) {
            return true;
        }

        return V::vatNumber($buyerCountryCode);
    }

    protected function checkBuyerRoutingIdentifier(mixed $value): mixed
    {
        V::nullable(V::stringVal())->check($value);

        // - Si la facture n'est pas électronique, pas d'identifiant de routage.
        $rawIsElectronic = $this->getAttributeUnsafeValue('is_electronic');
        $isElectronic = V::boolType()->validate($rawIsElectronic)
            ? $rawIsElectronic
            : false;
        if (!$isElectronic) {
            return V::nullType();
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, il ne doit pas y avoir d'identifiant de routage.
        if ($rawBuyerType === LegalEntityType::INDIVIDUAL->value) {
            return V::nullType();
        }

        // - Une entité sans immatriculation n'a pas d'identifiant de routage.
        $rawBuyerIsUnregistered = $this->getAttributeUnsafeValue('buyer_is_unregistered');
        $buyerIsUnregistered = V::boolType()->validate($rawBuyerIsUnregistered)
            ? $rawBuyerIsUnregistered
            : false;
        if ($buyerIsUnregistered) {
            return V::nullType();
        }

        // - Si le pays du vendeur n'est pas valide, on ne peut pas aller plus loin.
        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        if ($sellerCountry === null) {
            return true;
        }

        // - S'il n'y a pas de facturation électronique prise en charge
        //   dans le pays du vendeur, le champ doit être à `null`.
        if (!$sellerCountry->useElectronicInvoices()) {
            return V::nullType();
        }

        // - Si le pays de l'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $buyerCountry = V::countryCode()->validate($rawBuyerCountryCode)
            ? new Country($rawBuyerCountryCode)
            : null;

        if ($buyerCountry === null) {
            return true;
        }

        // - Si la valeur est vide, on vérifie si elle est requise.
        if ($value === null) {
            // - Si l'acheteur n'est pas dans le même pays, pas d'identifiant requis.
            if (!$sellerCountry->isSame($buyerCountry, withInherited: true)) {
                return true;
            }

            // - Si la facture est hors du champ d'application de la T.V.A., on exige pas de valeur.
            $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
            if (!V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)) {
                return true;
            }
            return $globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value ?: 'mandatory-field';
        }

        return V::notEmpty()->invoiceRoutingIdentifier($buyerCountry);
    }

    protected function checkBuyerFirstName(mixed $value): mixed
    {
        V::nullable(V::nameLike()->length(2, 35))->check($value);

        // - Si la valeur est non nulle, on est bon.
        if ($value !== null) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, le prénom de l'acheteur est obligatoire.
        $isIndividual = $rawBuyerType === LegalEntityType::INDIVIDUAL->value;
        return !$isIndividual ?: V::notEmpty();
    }

    protected function checkBuyerLastName(mixed $value): mixed
    {
        V::nullable(V::nameLike()->length(2, 35))->check($value);

        // - Si la valeur est non nulle, on est bon.
        if ($value !== null) {
            return true;
        }

        // - Si le type n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }

        // - Si c'est un particulier, le nom de l'acheteur est obligatoire.
        $isIndividual = $rawBuyerType === LegalEntityType::INDIVIDUAL->value;
        return !$isIndividual ?: V::notEmpty();
    }

    protected function checkBuyerStreet(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkBuyerAddressField(...),
                AddressField::ADDRESS_LINE1,
            );
    }

    protected function checkBuyerAdditionalStreet(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkBuyerAddressField(...),
                AddressField::ADDRESS_LINE2,
            );
    }

    protected function checkBuyerPostalCode(mixed $value): mixed
    {
        V::create()
            ->nullable(V::length(null, 10))
            ->custom(
                $this->checkBuyerAddressField(...),
                AddressField::POSTAL_CODE,
            )
            ->check($value);

        // - Si la valeur est nulle, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le pays n'est pas valide, on ne peut pas aller plus loin.
        $buyerCountryCode = $this->getAttributeFromArray('buyer_country');
        if (!V::countryCode()->validate($buyerCountryCode)) {
            return true;
        }

        return V::postalCode($buyerCountryCode);
    }

    protected function checkBuyerAdministrativeArea(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkBuyerAddressField(...),
                AddressField::ADMINISTRATIVE_AREA,
            );
    }

    protected function checkBuyerLocality(): mixed
    {
        return V::create()
            ->nullable(V::length(null, 191))
            ->custom(
                $this->checkBuyerAddressField(...),
                AddressField::LOCALITY,
            );
    }

    protected function checkBuyerAddressField(mixed $value, AddressField $field): mixed
    {
        // - Si la valeur est non nulle, on est bon.
        if ($value !== null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si le type d'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $rawBuyerType = $this->getAttributeFromArray('buyer_type');
        if (!V::enumValue(LegalEntityType::class)->validate($rawBuyerType)) {
            return true;
        }
        $isCompany = $rawBuyerType === LegalEntityType::COMPANY->value;

        // - Si le pays du vendeur n'est pas valide, on ne peut pas aller plus loin.
        $sellerCountryCode = $this->getAttributeFromArray('seller_country');
        if (!V::countryCode()->validate($sellerCountryCode)) {
            return true;
        }

        // - Si l'adresse n'est pas requise pour les acheteur particuliers
        //   dans le pays de l'organisation, on n'impose pas le remplissage.
        if (!(new Country($sellerCountryCode))->requireBuyerAddress($isCompany)) {
            return true;
        }

        // - Si le pays de l'acheteur n'est pas valide, on ne peut pas aller plus loin.
        $buyerCountryCode = $this->getAttributeFromArray('buyer_country');
        if (!V::countryCode()->validate($buyerCountryCode)) {
            return true;
        }

        $buyerCountry = new Country($buyerCountryCode);
        return !$buyerCountry->isAddressFieldMandatory($field)
            ?: 'mandatory-field';
    }

    protected function checkBuyerPhone(mixed $value): mixed
    {
        V::nullable(V::phone())->check($value);

        // - Si la valeur est nulle, on ne va pas plus loin.
        if ($value === null) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on bypass la validation stricte.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        // - Si c'est un format "national", par défaut on
        //   considère le pays de l'application.
        $mainCountryCode = Config::get('mainCountry');
        if (V::phone($mainCountryCode)->validate($value)) {
            return true;
        }

        // - Sinon, on considère le pays de la personne.
        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $buyerCountryCode = V::countryCode()->validate($rawBuyerCountryCode)
            ? $rawBuyerCountryCode
            : null;

        return V::phone($buyerCountryCode ?? $mainCountryCode);
    }

    protected function checkBookingTitle(mixed $value): mixed
    {
        // - Si pas de type de booking, le champ doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        if ($bookingType === null) {
            return V::nullType();
        }
        return V::nullable(V::length(2, 191));
    }

    protected function checkBookingReference(mixed $value): mixed
    {
        // - Si pas de type de booking, le champ doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        if ($bookingType === null) {
            return V::nullType();
        }
        return V::nullable(V::stringVal());
    }

    protected function checkBookingType(mixed $value): mixed
    {
        if ($value === null) {
            return true;
        }

        return V::create()
            ->notEmpty()
            ->in([Event::TYPE])
            ->validate($value);
    }

    protected function checkBookingId(mixed $value): mixed
    {
        // - Si pas de type de booking, l'id doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        if ($bookingType === null) {
            return V::nullType();
        }

        // - Le booking_id peut être `null` si le booking a été supprimé.
        if ($value === null) {
            return true;
        }

        V::notEmpty()->intVal()->check($value);

        return match ($bookingType) {
            Event::TYPE => Event::includes($value, withTrashed: true),
            default => false, // - Type inconnu.
        };
    }

    protected function checkBookingStartDate(mixed $value): mixed
    {
        // - Si pas de type de booking, la date de début doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        if ($bookingType === null) {
            return V::nullType();
        }

        V::notEmpty()->dateTime()->check($value);
        $startDate = new CarbonImmutable($value);

        $bookingIsFullDays = $this->getAttributeUnsafeValue('booking_is_full_days');
        if (!V::boolType()->validate($bookingIsFullDays)) {
            return true;
        }

        return $bookingIsFullDays
            ? $startDate->format('H:i:s') === '00:00:00'
            : $startDate->format('i:s') === '00:00';
    }

    protected function checkBookingEndDate(mixed $value): mixed
    {
        // - Si pas de type de booking, la date de fin doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        if ($bookingType === null) {
            return V::nullType();
        }

        $dateChecker = V::notEmpty()->dateTime();
        $dateChecker->check($value);
        $endDate = new CarbonImmutable($value);

        $bookingIsFullDays = $this->getAttributeUnsafeValue('booking_is_full_days');
        if (V::boolType()->validate($bookingIsFullDays)) {
            $hasValidTimeFormat = $bookingIsFullDays
                ? $endDate->format('H:i:s') === '00:00:00'
                : $endDate->format('i:s') === '00:00';

            if (!$hasValidTimeFormat) {
                return false;
            }
        }

        $startDateRaw = $this->getAttributeUnsafeValue('booking_start_date');
        if (!$dateChecker->validate($startDateRaw)) {
            return true;
        }
        return $endDate->isAfter($startDateRaw) ?: 'end-date-must-be-after-start-date';
    }

    protected function checkBookingIsFullDays(mixed $value): mixed
    {
        // - Si pas de type de booking, le champ doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        return $bookingType === null ? V::nullType() : V::boolType();
    }

    protected function checkHasReporting(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si la facture n'est pas marquée comme ayant le
        //   reporting activé, on est bon.
        if ($value === false) {
            return true;
        }

        // - Si le champ `is_electronic` est invalide, on ne peut pas aller plus loin.
        $isElectronic = $this->getAttributeUnsafeValue('is_electronic');
        if (!V::boolType()->validate($isElectronic)) {
            return true;
        }

        // - Le reporting ne peut être activé que pour les factures électroniques.
        return $isElectronic === true;
    }

    protected function checkIsPrepayment(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si ce n'est pas une facture d'acompte, on est bon.
        if ($value === false) {
            return true;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Pas de support des factures d'acompte dans les anciennes factures.
        if ($format < BillingFormat::V3->value) {
            return false;
        }

        // - Pas de support des factures d'acompte pour les entités publiques (B2G).
        $rawBuyerIsPublicEntity = $this->getAttributeUnsafeValue('buyer_is_public_entity');
        $buyerIsPublicEntity = V::boolType()->validate($rawBuyerIsPublicEntity)
            ? $rawBuyerIsPublicEntity
            : false;
        if ($buyerIsPublicEntity) {
            return false;
        }

        // - La facture d'acompte doit impérativement être liée à un devis parent.
        $parentEstimateId = $this->getAttributeUnsafeValue('parent_estimate_id');
        return $parentEstimateId !== null;
    }

    protected function checkIsCreditNote(mixed $value): mixed
    {
        V::boolType()->check($value);

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est une ancienne facture ou que ce n'est pas une facture d'avoir, on est bon.
        if ($format < BillingFormat::V3->value || $value === false) {
            return true;
        }

        // - La facture d'avoir doit impérativement être liée à une facture parente.
        $parentInvoiceId = $this->getAttributeUnsafeValue('parent_invoice_id');
        return $parentInvoiceId !== null;
    }

    protected function checkIsInternal(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si ce n'est pas marqué comme interne, on a rien à vérifier de plus.
        if ($value === false) {
            return true;
        }

        // - Seul un document d'annulation (avoir, ou facture annulant un avoir) peut être interne.
        $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
        $parentInvoiceIdRaw = $this->getAttributeUnsafeValue('parent_invoice_id');
        $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
        $isCancellation = $isCreditNote || $parentInvoiceIdRaw !== null;
        if (!$isCancellation) {
            return V::nullType();
        }

        $hasReportingRaw = $this->getAttributeUnsafeValue('has_reporting');
        $hasReporting = V::boolType()->validate($hasReportingRaw)
            ? (bool) $hasReportingRaw
            : false;

        // - Pour être interne, une facture ne doit pas avoir de reporting.
        return !$hasReporting;
    }

    protected function checkIsManuallyHandled(mixed $value): mixed
    {
        V::boolType()->check($value);

        // - Si ce n'est pas marqué comme géré manuellement, on a rien à vérifier de plus.
        if ($value === false) {
            return true;
        }

        // - Un document que Loxya ne transmet pas n'a rien à prendre en charge.
        $hasReportingRaw = $this->getAttributeUnsafeValue('has_reporting');
        return V::boolType()->validate($hasReportingRaw)
            ? (bool) $hasReportingRaw
            : false;
    }

    protected function checkParentEstimateId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        // - La facture d'acompte doit impérativement référencer un devis parent.
        $isPrepaymentRaw = $this->getAttributeUnsafeValue('is_prepayment');
        $isPrepayment = V::boolType()->validate($isPrepaymentRaw) ? $isPrepaymentRaw : false;
        if ($isPrepayment && $value === null) {
            return false;
        }

        // - Si pas de devis parent, rien de plus à vérifier.
        if ($value === null) {
            return true;
        }

        /** @var Estimate|null $estimate */
        $estimate = Estimate::withTrashed()->find($value);
        if ($estimate === null) {
            return false;
        }

        // - On ne peut pas générer d'acompte pour un devis dans un ancien format.
        if ($estimate->format < BillingFormat::V3->value) {
            return false;
        }

        // - Le devis parent ne doit pas être un brouillon.
        if ($estimate->is_draft) {
            return false;
        }

        // - Si la date est valide, elle doit être postérieure à la date du devis parent.
        $dateRaw = $this->getAttributeUnsafeValue('date');
        if (
            $dateRaw !== null
            && V::datetime()->validate($dateRaw)
            && !$estimate->date->isBefore($dateRaw)
        ) {
            return false;
        }

        // - Si on est dans un update et que le champ n'a pas changé, on laisse passer.
        if ($this->exists && !$this->isDirty('parent_estimate_id')) {
            return true;
        }

        // - Si ce n'est pas un document d'annulation (avoir, ou
        //   facture annulant un avoir), on vérifie le solde du devis.
        $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
        $parentInvoiceIdRaw = $this->getAttributeUnsafeValue('parent_invoice_id');
        $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
        $isCancellation = $isCreditNote || $parentInvoiceIdRaw !== null;
        if (!$isCancellation) {
            $totalWithTaxesRaw = $this->getAttributeUnsafeValue('total_with_taxes');
            $totalWithTaxes = V::floatVal()->validate($totalWithTaxesRaw)
                ? Decimal::of($totalWithTaxesRaw)
                : null;

            if ($totalWithTaxes !== null) {
                $relatedInvoices = $estimate
                    ->relatedInvoices()
                    ->when($this->exists, fn (Builder $subQuery) => (
                        $subQuery->where('id', '!=', $this->id)
                    ))
                    ->get();

                $billedTotal = $relatedInvoices->reduce(
                    static fn (Decimal $carry, Invoice $invoice) => (
                        $invoice->is_credit_note
                            ? $carry->minus($invoice->total_with_taxes)
                            : $carry->plus($invoice->total_with_taxes)
                    ),
                    Decimal::zero(),
                );

                $hasActiveInvoices = $relatedInvoices->contains(
                    static fn (Invoice $invoice) => (
                        !$invoice->is_cancellation &&
                        !$invoice->is_cancelled
                    ),
                );

                // - S'il n'y a plus rien à facturer, on ne peut pas lier le devis.
                $remainingAmount = $estimate->total_with_taxes->minus($billedTotal);
                $hasRemainingAmount = (
                    $estimate->total_with_taxes->isZero()
                        ? ($remainingAmount->isZero() && !$hasActiveInvoices)
                        : (
                            $estimate->total_with_taxes->isPositive()
                                ? $remainingAmount->isGreaterThan(0)
                                : $remainingAmount->isLessThan(0)
                        )
                );
                if (!$hasRemainingAmount) {
                    return false;
                }

                if ($isPrepayment) {
                    // - Pas d'acompte si une facture finale (non-acompte, non-avoir, non-annulée) existe déjà.
                    $hasFinalInvoice = $relatedInvoices->contains(
                        static fn (Invoice $invoice) => (
                            !$invoice->is_prepayment &&
                            !$invoice->is_cancellation &&
                            !$invoice->is_cancelled
                        ),
                    );
                    if ($hasFinalInvoice) {
                        return false;
                    }

                    // - Pas d'acompte pour un devis négatif.
                    if ($estimate->total_with_taxes->isNegativeOrZero()) {
                        return false;
                    }

                    // - Un acompte ne doit pas être négatif.
                    if (!$totalWithTaxes->isPositive()) {
                        return false;
                    }

                    // - Un acompte ne doit pas solder le devis.
                    if ($totalWithTaxes->isGreaterThanOrEqualTo($remainingAmount)) {
                        return false;
                    }
                } else {
                    // - La facture de solde doit exactement solder l'entièreté du devis.
                    $expectedTotal = $estimate->total_with_taxes->minus($billedTotal);
                    if (!$totalWithTaxes->isEqualTo($expectedTotal)) {
                        return false;
                    }
                }
            }
        }

        return !$estimate->trashed();
    }

    protected function checkParentInvoiceId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        // - Un avoir doit impérativement référencer la facture qu'il annule.
        $isCreditNoteRaw = $this->getAttributeUnsafeValue('is_credit_note');
        $isCreditNote = V::boolType()->validate($isCreditNoteRaw) ? $isCreditNoteRaw : false;
        if ($value === null) {
            return !$isCreditNote;
        }

        // - Un document ne peut pas être lui-même son parent.
        if ($this->exists && $value === $this->id) {
            return false;
        }

        /** @var Invoice|null $parentInvoice */
        $parentInvoice = Invoice::withTrashed()->find($value);
        if ($parentInvoice === null) {
            return false;
        }

        // - Un avoir ne peut annuler ni un autre avoir, ni une facture négative.
        if ($isCreditNote && $parentInvoice->is_refund) {
            return false;
        }

        // - Une facture, elle, ne peut annuler qu'un avoir.
        if (!$isCreditNote && !$parentInvoice->is_credit_note) {
            return false;
        }

        // - La facture parente ne doit pas être un brouillon.
        if ($parentInvoice->is_draft) {
            return false;
        }

        // - Si la date est valide, elle doit être postérieure à la date de la facture parente.
        $dateRaw = $this->getAttributeUnsafeValue('date');
        if (
            $dateRaw !== null
            && V::datetime()->validate($dateRaw)
            && !$parentInvoice->date->isBefore($dateRaw)
        ) {
            return false;
        }

        // - Si on est dans un update et que le champ n'a pas changé, on laisse passer.
        if ($this->exists && !$this->isDirty('parent_invoice_id')) {
            return true;
        }

        // - On ne peut pas annuler un document déjà annulé.
        if ($parentInvoice->is_cancelled) {
            return false;
        }

        // - On ne peut pas créer un avoir d'une facture d'acompte pour
        //   lequel le devis a eu une facture finale.
        if ($parentInvoice->is_prepayment && $parentInvoice->parent_estimate?->has_final_invoice) {
            return false;
        }

        // - Le document doit annuler l'entièreté du solde de son parent.
        $totalWithTaxesRaw = $this->getAttributeUnsafeValue('total_with_taxes');
        $totalWithTaxes = V::floatVal()->validate($totalWithTaxesRaw)
            ? Decimal::of($totalWithTaxesRaw)
            : null;
        if ($totalWithTaxes !== null && !$totalWithTaxes->isEqualTo($parentInvoice->total_with_taxes)) {
            return false;
        }

        return !$parentInvoice->trashed();
    }

    protected function checkCurrency(mixed $value): mixed
    {
        $isValid = V::create()
            ->notEmpty()
            ->allOf(V::uppercase(), V::length(3, 3))
            ->validate($value);

        if (!$isValid) {
            return false;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, on ne va pas plus loin.
        if ($format < BillingFormat::V3->value) {
            return true;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays du vendeur est invalide, on ne peut pas aller plus loin.
        if ($sellerCountry === null) {
            return true;
        }

        // - Si on ne peut pas récupérer les devises du pays du
        //   vendeur, on ne peut pas aller plus loin.
        $sellerCountryCurrencies = $sellerCountry->getCurrencies();
        if (empty($sellerCountryCurrencies)) {
            return true;
        }

        // - Sinon, elle doit correspondre à l'une des devises
        //   supportées par le pays du vendeur.
        return in_array($value, $sellerCountryCurrencies, true);
    }

    protected function checkDegressiveRate(mixed $value): mixed
    {
        V::nullable(V::floatVal())->check($value);
        $value = $value !== null ? Decimal::of($value) : null;

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Seules les factures V1 sont concernées.
        if ($format !== BillingFormat::V1->value) {
            return V::nullType();
        }

        return (
            $value !== null &&
            $value->isGreaterThanOrEqualTo(0) &&
            $value->isLessThan(100_000) &&
            $value->getScale() <= 2
        );
    }

    protected function checkDailyTotal(mixed $value): mixed
    {
        V::nullable(V::floatVal())->check($value);
        $value = $value !== null ? Decimal::of($value) : null;

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Seules les factures V1 sont concernées.
        if ($format !== BillingFormat::V1->value) {
            return V::nullType();
        }

        return (
            $value !== null &&
            $value->isGreaterThanOrEqualTo(0) &&
            $value->isLessThan(1_000_000_000_000) &&
            $value->getScale() <= 2
        );
    }

    protected function checkGlobalDiscountRate(mixed $value): mixed
    {
        V::floatVal()->check($value);
        $value = Decimal::of($value);

        return (
            $value->isGreaterThanOrEqualTo(0) &&
            $value->isLessThanOrEqualTo(100) &&
            $value->getScale() <= 4
        );
    }

    protected function checkAmount(mixed $value, bool $signed = true): mixed
    {
        V::floatVal()->check($value);
        $value = Decimal::of($value);

        return (
            $value->isGreaterThanOrEqualTo($signed ? -1_000_000_000_000 : 0) &&
            $value->isLessThan(1_000_000_000_000) &&
            $value->getScale() <= 2
        );
    }

    protected function checkGlobalTaxRegime(): mixed
    {
        return V::nullable(V::in([
            TaxRegime::EXEMPTED->value,
            TaxRegime::OUT_OF_SCOPE->value,
        ]));
    }

    protected function checkGlobalTaxExemptionCode(mixed $value): mixed
    {
        // - Si le régime de taxe est invalide, on ne peut pas aller plus loin.
        $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
        if (!V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)) {
            return true;
        }

        // - Si le régime n'est pas "exempté", pas de code.
        if ($globalTaxRegime === null || $globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value) {
            return V::nullType();
        }

        // - S'il y a une raison textuelle, ce champ peut être `null`.
        $globalTaxExemptionReasonRaw = $this->getAttributeUnsafeValue('global_tax_exemption_reason');
        if ($globalTaxExemptionReasonRaw !== null && $value === null) {
            return true;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays du vendeur est invalide, on ne peut pas aller plus loin.
        if ($sellerCountry === null) {
            return true;
        }

        $availableExemptionCodes = $sellerCountry->getGlobalVatExemptionCodes();
        if (empty($availableExemptionCodes)) {
            return V::nullType();
        }

        return V::in(array_map(
            static fn ($code) => $code->value,
            $availableExemptionCodes,
        ));
    }

    protected function checkGlobalTaxExemptionReason(mixed $value): mixed
    {
        // - Si le régime de taxe est invalide, on ne peut pas aller plus loin.
        $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
        if (!V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)) {
            return true;
        }

        // - Si la valeur est `null`, on est bon.
        if ($value === null) {
            return true;
        }

        // - Si le régime n'est pas "exempté", pas de raison d'exemption.
        if ($globalTaxRegime === null || $globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value) {
            return V::nullType();
        }

        // - S'il y a une raison via un code, ce champ doit être `null`.
        $globalTaxExemptionCodeRaw = $this->getAttributeUnsafeValue('global_tax_exemption_code');
        if ($globalTaxExemptionCodeRaw !== null) {
            return V::nullType();
        }

        return V::stringType();
    }

    protected function checkGlobalTaxBreakdown(mixed $value): mixed
    {
        if (!is_array($value)) {
            if (!V::nullable(V::json())->validate($value)) {
                return false;
            }
            $value = $value !== null ? $this->fromJson($value) : null;
        }

        // - Seul la présence d'un régime global autorise un breakdown de taxe global.
        $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
        $isFillable = V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)
            ? $globalTaxRegime !== null
            : true;

        if (!$isFillable) {
            return V::nullType();
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, pas de ventilation par nature.
        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        $amountCheck = static function ($subValue) {
            V::floatVal()->check($subValue);
            $subValue = Decimal::of($subValue);

            return (
                $subValue->isGreaterThan(-1_000_000_000_000) &&
                $subValue->isLessThan(1_000_000_000_000) &&
                $subValue->getScale() <= 2
            );
        };

        $schema = V::schemaStrict(
            new Rule\Key('service', V::schemaStrict(
                new Rule\Key('base', V::custom($amountCheck)),
                new Rule\Key('total', V::custom($amountCheck)),
            )),
            new Rule\Key('goods', V::schemaStrict(
                new Rule\Key('base', V::custom($amountCheck)),
                new Rule\Key('total', V::custom($amountCheck)),
            )),
        );
        if (!$schema->validate($value)) {
            return false;
        }

        // - Si le total hors taxe n'est pas valide, on ne peut pas aller plus loin.
        $totalWithoutTaxesRaw = $this->getAttributeUnsafeValue('total_without_taxes');
        if (!V::floatVal()->validate($totalWithoutTaxesRaw)) {
            return true;
        }

        // - On vérifie la cohérence de la ventilation.
        $serviceBase = Decimal::of($value['service']['base']);
        $goodsBase = Decimal::of($value['goods']['base']);
        if (!$serviceBase->plus($goodsBase)->isEqualTo($totalWithoutTaxesRaw)) {
            return false;
        }

        $serviceTotal = Decimal::of($value['service']['total']);
        $goodsTotal = Decimal::of($value['goods']['total']);
        return $serviceTotal->plus($goodsTotal)->isEqualTo(0);
    }

    protected function checkTotalTaxes(mixed $value): mixed
    {
        if (!is_array($value)) {
            if (!V::nullable(V::json())->validate($value)) {
                return false;
            }
            $value = $value !== null ? $this->fromJson($value) : null;
        }

        // - Si le régime de taxe global est invalide, on part du principe que c'est remplissable.
        $globalTaxRegime = $this->getAttributeUnsafeValue('global_tax_regime');
        $isFillable = V::nullable(V::enumValue(TaxRegime::class))->validate($globalTaxRegime)
            ? $globalTaxRegime === null
            : true;

        if (!$isFillable) {
            return V::nullType();
        }

        $amountCheck = static function ($subValue) {
            V::floatVal()->check($subValue);
            $subValue = Decimal::of($subValue);

            return (
                $subValue->isGreaterThan(-1_000_000_000_000) &&
                $subValue->isLessThan(1_000_000_000_000) &&
                $subValue->getScale() <= 2
            );
        };

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Format "legacy".
        if ($format < BillingFormat::V3->value) {
            // - Si la valeur est `null`, on est bon.
            if ($value === null) {
                return true;
            }

            // Note: S'il n'y a pas de taxes, le champ doit être à `null` et non un tableau vide.
            $schema = V::arrayType()->notEmpty()->each(V::custom(static fn ($taxValue) => (
                V::schemaStrict(
                    new Rule\Key('name', V::notEmpty()->length(1, 30)),
                    new Rule\Key('is_rate', V::boolType()),
                    new Rule\Key('value', V::custom(static function ($subValue) use ($taxValue) {
                        V::floatVal()->check($subValue);
                        $subValue = Decimal::of($subValue);

                        $isValid = (
                            $subValue->isGreaterThan(-1_000_000_000_000) &&
                            $subValue->isLessThan(1_000_000_000_000) &&
                            $subValue->getScale() <= 3
                        );
                        if (!$isValid) {
                            return false;
                        }

                        $isRate = $taxValue['is_rate'] ?? null;
                        if (!V::boolType()->validate($isRate)) {
                            return true;
                        }

                        return !$isRate
                            // - Si ce n'est pas un pourcentage, la précision doit être à 2 décimales max.
                            ? $subValue->getScale() <= 2
                            // - Sinon si c'est un pourcentage, il doit être inférieur ou égal à 100%.
                            : (
                                $subValue->isGreaterThanOrEqualTo(0) &&
                                $subValue->isLessThanOrEqualTo(100)
                            );
                    })),
                    new Rule\Key('total', V::custom($amountCheck)),
                )
            )));
            return $schema->validate($value);
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        $allowedRates = $sellerCountry?->getVatRates();

        // Note: S'il n'y a pas de taxes, le champ doit être à `null` et non un tableau vide.
        $schema = V::arrayType()->notEmpty()->each(V::custom(static fn ($taxValue) => V::anyOf(
            // - Régime standard.
            new SchemaStrict(
                new Rule\Key('type', V::equals(TaxRegime::STANDARD->value)),
                (
                    $sellerCountry === null || !$sellerCountry->hasSimpleVatSystem()
                        ? new Rule\Key('name', V::notEmpty()->length(1, 30), $sellerCountry !== null)
                        : null
                ),
                new Rule\Key('value', V::custom(static function ($subValue) use ($allowedRates) {
                    V::floatVal()->check($subValue);
                    $subValue = Decimal::of($subValue);

                    $isValid = (
                        $subValue->isGreaterThanOrEqualTo(0) &&
                        $subValue->isLessThanOrEqualTo(100) &&
                        $subValue->getScale() <= 3
                    );
                    if (!$isValid) {
                        return false;
                    }

                    return (
                        $allowedRates === null ||
                        Arr::some($allowedRates, static fn (Decimal $allowedRate) => (
                            $allowedRate->isEqualTo($subValue)
                        ))
                    );
                })),
                new Rule\Key('base', V::custom($amountCheck)),
                new Rule\Key('total', V::custom($amountCheck)),
                new Rule\Key('breakdown', V::schemaStrict(
                    new Rule\Key('service', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                    new Rule\Key('goods', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                )),
            ),
            // - Exemption / régime non-standard.
            new SchemaStrict(
                new Rule\Key('type', V::custom(static fn ($value) => (
                    V::enumValue(TaxRegime::class)->validate($value) &&
                    !TaxRegime::from($value)->isStandard()
                ))),
                new Rule\Key('reason', V::arrayType()->each(V::stringType())),
                new Rule\Key('base', V::custom($amountCheck)),
                new Rule\Key('breakdown', V::schemaStrict(
                    new Rule\Key('service', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                    new Rule\Key('goods', V::schemaStrict(
                        new Rule\Key('base', V::custom($amountCheck)),
                        new Rule\Key('total', V::custom($amountCheck)),
                    )),
                )),
            ),
        )));
        if (!$schema->validate($value)) {
            return false;
        }

        // - On vérifie la cohérence de la ventilation par nature.
        return Arr::every($value, static function ($tax) {
            $serviceBase = Decimal::of($tax['breakdown']['service']['base']);
            $goodsBase = Decimal::of($tax['breakdown']['goods']['base']);
            if (!$serviceBase->plus($goodsBase)->isEqualTo($tax['base'])) {
                return false;
            }

            $serviceTotal = Decimal::of($tax['breakdown']['service']['total']);
            $goodsTotal = Decimal::of($tax['breakdown']['goods']['total']);
            return $serviceTotal->plus($goodsTotal)->isEqualTo($tax['total'] ?? 0);
        });
    }

    protected function checkGlobalDiscountBreakdown(mixed $value): mixed
    {
        if (!is_array($value)) {
            if (!V::nullable(V::json())->validate($value)) {
                return false;
            }
            $value = $value !== null ? $this->fromJson($value) : null;
        }

        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Si c'est un ancien format, le champ doit être à `null`.
        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        // - S'il n'y a pas de remise globale, le champ doit être à `null`.
        $globalDiscountRateRaw = $this->getAttributeUnsafeValue('global_discount_rate');
        $globalDiscountRate = V::floatVal()->validate($globalDiscountRateRaw)
            ? Decimal::of($globalDiscountRateRaw)
            : null;
        if ($globalDiscountRate === null || $globalDiscountRate->isZero()) {
            return V::nullType();
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        $amountCheck = static function ($subValue) {
            V::floatVal()->check($subValue);
            $subValue = Decimal::of($subValue);

            return (
                $subValue->isGreaterThan(-1_000_000_000_000) &&
                $subValue->isLessThan(1_000_000_000_000) &&
                $subValue->getScale() <= 2
            );
        };

        // Note: S'il n'y a pas de taxes, le champ doit être à `null` et non un tableau vide.
        $schema = V::arrayType()->notEmpty()->each(V::custom(static fn () => new SchemaStrict(
            new Rule\Key('base', V::custom($amountCheck)),
            new Rule\Key('value', V::custom($amountCheck)),
            new Rule\Key('total', V::custom($amountCheck)),
            new Rule\Key('tax', (static function () use ($sellerCountry) {
                // - Régime standard.
                $standardTaxSchema = V::schemaStrict(
                    new Rule\Key('type', V::equals(TaxRegime::STANDARD->value)),
                    (
                        $sellerCountry === null || !$sellerCountry->hasSimpleVatSystem()
                            ? new Rule\Key('name', V::notEmpty()->length(1, 30), false)
                            : null
                    ),
                    new Rule\Key('value', V::custom(static function ($subValue) {
                        V::floatVal()->check($subValue);
                        $subValue = Decimal::of($subValue);

                        return (
                            $subValue->isGreaterThanOrEqualTo(0) &&
                            $subValue->isLessThanOrEqualTo(100) &&
                            $subValue->getScale() <= 3
                        );
                    })),
                );

                // - Exemption / régime non-standard.
                $specialTaxSchema = V::schemaStrict(
                    new Rule\Key('type', V::custom(static fn ($value) => (
                        V::enumValue(TaxRegime::class)->validate($value) &&
                        !TaxRegime::from($value)->isStandard()
                    ))),
                    new Rule\Key('reason', V::arrayType()->each(V::stringType())),
                );

                return V::anyOf(
                    $standardTaxSchema,
                    V::arrayType()->notEmpty()->each($standardTaxSchema),
                    $specialTaxSchema,
                );
            })()),
        )));
        return $schema->validate($value);
    }

    protected function checkAuthorId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        if ($value === null) {
            return true;
        }

        $author = User::withTrashed()->find($value);
        if (!$author) {
            return false;
        }

        return !$this->exists || $this->isDirty('author_id')
            ? !$author->trashed()
            : true;
    }

    protected function checkMetadata(mixed $value): mixed
    {
        return V::create()
            ->anyOf(
                V::json(),
                V::arrayType(),
                V::nullType(),
            )
            ->validate($value);
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    protected $with = [
        'reporting',
        'payments' => ['reporting'],
        'childInvoice',
    ];

    /** @return MorphTo<Model, $this> */
    public function booking(): MorphTo
    {
        return $this->morphTo('booking')
            ->withTrashed();
    }

    /** @return HasMany<InvoiceMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(InvoiceMaterial::class, 'invoice_id')
            ->orderBy('id');
    }

    /** @return HasMany<InvoiceExtra, $this> */
    public function extras(): HasMany
    {
        return $this->hasMany(InvoiceExtra::class, 'invoice_id')
            ->orderBy('id');
    }

    /** @return BelongsToMany<Invoice, $this> */
    public function prepaymentInvoices(): BelongsToMany
    {
        return $this
            ->belongsToMany(
                Invoice::class,
                'invoice_prepayments',
                'invoice_id',
                'prepayment_invoice_id',
            )
            ->using(InvoicePrepayment::class)
            ->withTrashed()
            ->orderBy('date', \SortDirection::Ascending);
    }

    /** @return BelongsTo<Beneficiary, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class, 'buyer_id')
            ->withTrashed();
    }

    /** @return BelongsTo<Estimate, $this> */
    public function parentEstimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'parent_estimate_id')
            ->withTrashed();
    }

    /** @return BelongsTo<Invoice, $this> */
    public function parentInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'parent_invoice_id')
            ->withTrashed();
    }

    /** @return HasOne<Invoice, $this> */
    public function childInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'parent_invoice_id')
            ->orderBy('date', \SortDirection::Descending)
            ->withTrashed();
    }

    /** @return HasMany<Invoice, $this> */
    public function childInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'parent_invoice_id')
            ->orderBy('date', \SortDirection::Descending)
            ->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')
            ->withTrashed();
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class, 'invoice_id')
            ->orderBy('date')
            ->orderBy('id');
    }

    /** @return HasOne<InvoiceReporting, $this> */
    public function reporting(): HasOne
    {
        return $this->hasOne(InvoiceReporting::class, 'invoice_id');
    }

    /** @return HasMany<InvoiceJournalEntry, $this> */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(InvoiceJournalEntry::class, 'invoice_id')
            ->orderBy('id');
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $appends = [
        'url',
        'has_failures',
        'has_issues',
        'is_overdue',
        'is_cancelled',
        'is_cancellation',
        'is_reportable',
        'is_reported',
    ];

    protected $casts = [
        'uuid' => 'string',
        'format' => 'integer',
        'number' => 'string',
        'order_number' => 'string',
        'status' => 'string',
        'date' => 'immutable_datetime',
        'due_date' => 'string',
        'due_delay' => 'integer',
        'seller_legal_name' => 'string',
        'seller_registration_id' => 'string',
        'seller_vat_number' => 'string',
        'seller_routing_identifier' => 'string',
        'seller_legal_type' => 'string',
        'seller_share_capital' => AsDecimal::class,
        'seller_activity_code' => 'string',
        'seller_trade_registry_city' => 'string',
        'seller_street' => 'string',
        'seller_additional_street' => 'string',
        'seller_postal_code' => 'string',
        'seller_administrative_area' => 'string',
        'seller_locality' => 'string',
        'seller_country' => AsCountry::class,
        'seller_email' => 'string',
        'seller_phone' => 'string',
        'buyer_id' => 'integer',
        'buyer_type' => 'string',
        'buyer_reference' => 'string',
        'buyer_legal_name' => 'string',
        'buyer_is_public_entity' => 'boolean',
        'buyer_is_association' => 'boolean',
        'buyer_is_unregistered' => 'boolean',
        'buyer_registration_id' => 'string',
        'buyer_association_identifier' => 'string',
        'buyer_vat_number' => 'string',
        'buyer_service_code' => 'string',
        'buyer_routing_identifier' => 'string',
        'buyer_first_name' => 'string',
        'buyer_last_name' => 'string',
        'buyer_street' => 'string',
        'buyer_additional_street' => 'string',
        'buyer_postal_code' => 'string',
        'buyer_administrative_area' => 'string',
        'buyer_locality' => 'string',
        'buyer_country' => AsCountry::class,
        'buyer_email' => 'string',
        'buyer_phone' => 'string',
        'booking_type' => 'string',
        'booking_id' => 'integer',
        'booking_title' => 'string',
        'booking_reference' => 'string',
        'booking_start_date' => 'immutable_datetime',
        'booking_end_date' => 'immutable_datetime',
        'booking_is_full_days' => 'boolean',
        'is_electronic' => 'boolean',
        'has_reporting' => 'boolean',
        'is_manually_delivered' => 'boolean',
        'is_manually_handled' => 'boolean',
        'is_prepayment' => 'boolean',
        'is_credit_note' => 'boolean',
        'is_internal' => 'boolean',
        'is_vat_due_on_invoice' => 'boolean',
        'parent_invoice_id' => 'integer',
        'parent_estimate_id' => 'integer',
        'degressive_rate' => AsDecimal::class,
        'global_discount_rate' => AsDecimal::class,
        'global_discount_breakdown' => 'array',
        'total_without_global_discount' => AsDecimal::class,
        'total_global_discount' => AsDecimal::class,
        'total_without_taxes' => AsDecimal::class,
        'global_tax_regime' => 'string',
        'global_tax_exemption_code' => 'string',
        'global_tax_exemption_reason' => 'string',
        'global_tax_breakdown' => 'array',
        'total_taxes' => 'array',
        'total_with_taxes' => AsDecimal::class,
        'total_replacement' => AsDecimal::class,
        'special_mentions' => 'string',
        'currency' => 'string',
        'lang' => 'string',
        'author_id' => 'integer',
        'metadata' => 'array',
        'created_at' => 'immutable_datetime',
        'updated_at' => 'immutable_datetime',
        'deleted_at' => 'immutable_datetime',
    ];

    protected function getTypeAttribute(): BillingType
    {
        // - Les lignes extras avec un prix unitaire négatif sont considérés
        //   comme des déductions et ne doivent donc pas être prises en compte
        //   pour déterminer le type de facturation.
        $extras = $this->extras->reject(static fn ($extra) => (
            $extra->unit_price->isNegative()
        ));

        $hasGoods = $extras->contains('is_service', false);
        $hasServices = $this->materials->isNotEmpty() || $extras->contains('is_service', true);

        return match (true) {
            $hasServices && $hasGoods => BillingType::BOTH,
            $hasGoods => BillingType::GOODS,
            default => BillingType::SERVICES,
        };
    }

    protected function getIsPaidAttribute(): bool
    {
        $absTotalWithTaxes = $this->total_with_taxes->abs();
        if (!$this->exists || $absTotalWithTaxes->isZero()) {
            return false;
        }

        $totalPaid = $this->payments->reduce(
            static fn (Decimal $carry, InvoicePayment $payment) => (
                $carry->plus($payment->amount)
            ),
            Decimal::zero(),
        );
        return $totalPaid->isGreaterThanOrEqualTo($absTotalWithTaxes);
    }

    protected function getIsOverdueAttribute(): bool
    {
        // - Un brouillon ne peut donc pas être considéré comme "en retard".
        if ($this->is_draft) {
            return false;
        }

        // - Si la facture est annulée ou déjà payée, elle n'est pas en retard.
        if ($this->is_cancelled || $this->is_paid) {
            return false;
        }

        // - Calcul de la date d'échéance effective.
        $dueDate = null;
        if ($this->due_date !== null) {
            $dueDate = CarbonImmutable::parse($this->due_date);
        } elseif ($this->due_delay !== null) {
            $dueDate = $this->date->addDays($this->due_delay);
        }

        // - Si on a pas l'information de la date d'échéance,
        //   le paiement de la facture ne peut pas être en retard.
        if ($dueDate === null) {
            return false;
        }

        $today = CarbonImmutable::now()->startOfDay();
        return $dueDate->isBefore($today);
    }

    protected function getStatusAttribute(string $value): string
    {
        if ($value === InvoiceStatus::DRAFT->value) {
            return $this->is_obsolete
                ? InvoiceStatus::OBSOLETE->value
                : InvoiceStatus::DRAFT->value;
        }

        // - Une facture interne n'a ni envoi, ni remboursement à attendre.
        if ($this->is_internal) {
            return InvoiceStatus::INTERNAL->value;
        }

        // - Si le reporting est activé, on surcharge le statut.
        $value = with($value, function (string $value): string {
            if (!$this->has_reporting) {
                return $value;
            }

            $reporting = $this->reporting;
            if ($reporting === null) {
                // - Facture pas encore transmise. Si elle a été passée "envoyée" (une
                //   tentative de transmission a donc eu lieu) sans qu'aucune entrée de
                //   reporting n'existe, c'est une erreur. Restée "en attente" (aucune
                //   tentative de transmission), demeurer non transmise est normal.
                return $value === InvoiceStatus::SENT->value
                    ? InvoiceStatus::REPORTING_ERROR->value
                    : $value;
            }

            // - Un reporting en mode manuel a été déclaré (transmis hors Loxya) :
            //   Pas de suivi de statut, la facture a été transmise par
            //   l'utilisateur, on la considère "envoyée".
            if ($reporting->mode === ReportingMode::MANUAL->value) {
                return InvoiceStatus::SENT->value;
            }

            // - Seul l'e-invoicing pilote le statut de la facture : la transmission
            //   passe par la plateforme, la facture est donc "envoyée". L'e-reporting
            //   ne transmet que les données à l'administration ; l'envoi du document
            //   au client restant manuel, le statut stocké fait alors foi.
            if ($reporting->mode !== ReportingMode::EINVOICING->value) {
                if ($reporting->mode !== ReportingMode::EREPORTING->value) {
                    return $value;
                }

                // - Sauf si l'administration a refusé le signalement.
                return $reporting->is_rejected
                    ? InvoiceStatus::REPORTING_ERROR->value
                    : $value;
            }

            // - À partir du moment ou on a une entrée d'e-invoicing,
            //   c'est que la facture a été envoyée.
            $value = InvoiceStatus::SENT->value;

            // - Seul l'e-invoicing suit un cycle de statuts (pas l'e-reporting).
            $reportingStatus = $reporting->status?->status !== null
                ? InvoiceReportingStatus::from($reporting->status?->status)
                : null;

            // - Déposée mais non remise à l'acheteur, les données sont déclarées,
            //   mais le document reste à transmettre par le vendeur.
            if ($reporting->has_routing_failure) {
                // - Sauf si le vendeur l'a remis lui-même : le document est alors bien
                //   arrivé, et la facture reprend son cours ("envoyée", puis payée, en
                //   retard, etc). Un dépôt clos sans acheminement n'attend plus
                //   d'étape, il n'y a donc rien à en déduire de plus ici.
                return !$this->is_manually_delivered
                    ? InvoiceStatus::REPORTING_UNDELIVERED->value
                    : $value;
            }

            // - Si le reporting est au point mort ...
            if ($reporting->is_stalled) {
                return InvoiceStatus::REPORTING_STALLED->value;
            }

            if ($reportingStatus === null) {
                return $value;
            }

            // - On déduit le statut de la facture depuis le statut de reporting
            //   (ou on garde le statut courant si pas d'équivalent OU si c'est un avoir
            //   et que le statut de reporting est "Paiement transmis", auquel cas, on
            //   le sait déjà car ce paiement (remboursement) est géré côté Loxya).
            $inferredStatus = InvoiceStatus::fromReportingStatus($reportingStatus);
            return $inferredStatus !== InvoiceStatus::PAYMENT_REPORTED || !$this->is_credit_note
                ? ($inferredStatus->value ?? $value)
                : $value;
        });

        // - Au niveau statut de la facture, un annulation
        //   prime sur un problème de transmission.
        if ($this->is_cancelled) {
            return InvoiceStatus::CANCELLED->value;
        }

        // - S'il y a une erreur de transmission ou que certains paiements sont marqués
        //   comme non reportés alors qu'ils devraient l'être, on passe le statut de
        //   reporting en erreur. Cela ne vaut qu'une fois la facture elle-même transmise :
        //   Tant qu'elle ne l'est pas, ses paiements ne peuvent pas encore l'être.
        $hasPaymentReportingError = $this->is_reported && $this->payments->contains(
            static fn (InvoicePayment $payment) => (
                $payment->has_reporting && !$payment->is_reported
            ),
        );
        if ($hasPaymentReportingError || $value === InvoiceStatus::REPORTING_ERROR->value) {
            return InvoiceStatus::REPORTING_ERROR->value;
        }

        // - Un litige, un refus, une transmission au point mort ou un document resté à
        //   remettre prime sur l'état de paiement : il requiert une action, et être
        //   réglée ne dispense pas la facture d'être remise à son destinataire.
        $hasReportingIssue = Arr::in($value, [
            InvoiceStatus::DISPUTED->value,
            InvoiceStatus::REFUSED->value,
            InvoiceStatus::REPORTING_STALLED->value,
            InvoiceStatus::REPORTING_UNDELIVERED->value,
        ]);
        if ($hasReportingIssue) {
            return $value;
        }

        // - Statuts "partiellement payée" /  "payée".
        $absTotalWithTaxes = $this->total_with_taxes->abs();
        if (!$absTotalWithTaxes->isZero() && $this->payments->isNotEmpty()) {
            $totalPaid = $this->payments->reduce(
                static fn (Decimal $carry, InvoicePayment $payment) => (
                    $carry->plus($payment->amount)
                ),
                Decimal::zero(),
            );

            if ($totalPaid->isGreaterThanOrEqualTo($absTotalWithTaxes)) {
                return InvoiceStatus::PAID->value;
            }
            if ($totalPaid->isGreaterThan(0)) {
                return InvoiceStatus::PARTIALLY_PAID->value;
            }
        }

        // - Le paiement de la facture est-il en retard ?
        $isAwaitingPayment = Arr::in($value, [
            InvoiceStatus::SENT->value,
            InvoiceStatus::MADE_AVAILABLE->value,
            InvoiceStatus::ACCEPTED->value,
            InvoiceStatus::PAYMENT_REPORTED->value,
        ]);
        if ($isAwaitingPayment && $this->is_overdue) {
            return InvoiceStatus::OVERDUE->value;
        }

        return $value;
    }

    protected function getPathAttribute(): ?string
    {
        // - Pas de stockage physique pour les brouillons.
        if ($this->is_draft) {
            return null;
        }

        return $this->uuid !== null
            ? static::PDF_BASEPATH . DS . sprintf('%s.pdf', $this->uuid)
            : null;
    }

    /** @return ?array{pdf: string, ubl: string|null} */
    protected function getUrlAttribute(): ?array
    {
        if (!$this->exists) {
            return null;
        }

        $baseUri = Config::getBaseUri();
        return [
            'pdf' => (string) $baseUri->withPath(sprintf('/invoices/%s/pdf', $this->id)),
            'ubl' => $this->supportsUbl()
                ? (string) $baseUri->withPath(sprintf('/invoices/%s/ubl', $this->id))
                : null,
        ];
    }

    protected function getIsDraftAttribute(): bool
    {
        $rawStatus = $this->getAttributeFromArray('status');
        return $rawStatus === InvoiceStatus::DRAFT->value;
    }

    protected function getIsObsoleteAttribute(): bool
    {
        if (!$this->is_draft) {
            return false;
        }

        // - Un brouillon devient "obsolète" lorsqu'une date d'échéance fixe a été
        //   définie et qu'elle est désormais dépassée (un délai n'entre pas en jeu
        //   tant que la facture n'a pas été finalisée et donc datée).
        if ($this->due_date === null) {
            return false;
        }

        $today = CarbonImmutable::now()->startOfDay();
        $dueDate = CarbonImmutable::parse($this->due_date);
        return $dueDate->isBefore($today);
    }

    protected function getSellerAddressAttribute(): Address
    {
        return (new Address($this->seller_country))
            ->withAddressLine1($this->seller_street)
            ->withAddressLine2($this->seller_additional_street)
            ->withPostalCode($this->seller_postal_code)
            ->withAdministrativeArea($this->seller_administrative_area)
            ->withLocality($this->seller_locality);
    }

    protected function getBuyerFullNameAttribute(): string|null
    {
        if ($this->buyer_first_name === null && $this->buyer_last_name === null) {
            return null;
        }
        return implode(' ', array_filter([$this->buyer_first_name, $this->buyer_last_name]));
    }

    protected function getBuyerAddressAttribute(): Address
    {
        return (new Address($this->buyer_country))
            ->withAddressLine1($this->buyer_street)
            ->withAddressLine2($this->buyer_additional_street)
            ->withPostalCode($this->buyer_postal_code)
            ->withAdministrativeArea($this->buyer_administrative_area)
            ->withLocality($this->buyer_locality);
    }

    protected function getBookingPeriodAttribute(): Period|null
    {
        if ($this->booking_start_date === null || $this->booking_end_date === null) {
            return null;
        }

        return new Period(
            $this->booking_start_date,
            $this->booking_end_date,
            $this->booking_is_full_days,
        );
    }

    protected function getIsCancellationAttribute(): bool
    {
        // - Un avoir annule une facture, et une facture
        //   interne un avoir refusé ou rejeté.
        return (
            $this->is_credit_note ||
            $this->parent_invoice_id !== null
        );
    }

    protected function getIsPrepaymentFinalAttribute(): bool
    {
        if ($this->is_prepayment || $this->parent_estimate_id === null) {
            return false;
        }
        return $this->prepaymentInvoices->isNotEmpty();
    }

    protected function getIsCancelledAttribute(): bool
    {
        // - Un document d'annulation lui-même annulé (e.g. un avoir
        //   refusé, annulé par une facture interne) n'annule plus rien.
        return (
            $this->child_invoice !== null &&
            !$this->child_invoice->is_cancelled
        );
    }

    protected function getIsCancellableAttribute(): bool
    {
        // - Pas d'annulation sur une facture "legacy".
        if ($this->format < BillingFormat::V3->value) {
            return false;
        }

        // - Pas d'annulation sur un document supprimé,
        //   un brouillon ou un document déjà annulé.
        if ($this->trashed() || $this->is_draft || $this->is_cancelled) {
            return false;
        }

        // - Pas d'annulation sur un document interne.
        if ($this->is_internal) {
            return false;
        }

        // - Pas d'annulation sur une facture négative.
        if (!$this->is_credit_note && $this->is_refund) {
            return false;
        }

        // - Un avoir ne s'annule que s'il a été refusé ou rejeté...
        if ($this->is_credit_note && !$this->is_reporting_failed) {
            return false;
        }

        // - ... et s'il n'a pas déjà été remboursé.
        if ($this->is_credit_note && $this->payments->isNotEmpty()) {
            return false;
        }

        // - Annuler l'avoir d'une facture de solde rétablit cette dernière. Or, si
        //   un des acomptes qu'elle déduit a été annulé entre-temps, elle
        //   continuerait de le déduire alors qu'il n'existe plus : son solde serait faux.
        $isCreditNoteWithCancelledPrepayment = $this->is_credit_note && (
            $this->prepaymentInvoices->contains('is_cancelled', true)
        );
        if ($isCreditNoteWithCancelledPrepayment) {
            return false;
        }

        // - On ne peut pas annuler un acompte (facture ou avoir)
        //   pour lequel le devis a eu une facture finale.
        return (
            !$this->is_prepayment ||
            !$this->parent_estimate?->has_final_invoice
        );
    }

    protected function getIsRefundAttribute(): bool
    {
        return (
            $this->is_credit_note ||
            $this->total_with_taxes->isNegative()
        );
    }

    protected function getParentEstimateAttribute(): Estimate|null
    {
        return $this->getRelationValue('parentEstimate');
    }

    protected function getParentInvoiceAttribute(): Invoice|null
    {
        return $this->getRelationValue('parentInvoice');
    }

    /** @return Collection<array-key, InvoiceMaterial> */
    protected function getMaterialsAttribute(): Collection
    {
        return $this->getRelationValue('materials');
    }

    /** @return Collection<array-key, InvoiceExtra> */
    protected function getExtrasAttribute(): Collection
    {
        return $this->getRelationValue('extras');
    }

    protected function getGlobalDiscountBaseAttribute(): Decimal
    {
        return (new CoreCollection())
            ->concat($this->materials)
            ->concat($this->extras)
            ->reduce(
                static fn (Decimal $total, InvoiceMaterial|InvoiceExtra $line) => (
                    // - Les lignes négatives ne sont pas remisées.
                    $total->plus(Decimal::max($line->total_without_taxes, 0))
                ),
                Decimal::zero(),
            )
            ->toScale(2, RoundingMode::UNNECESSARY);
    }

    /** @return list<DiscountData> */
    protected function getGlobalDiscountBreakdownAttribute(mixed $value): array
    {
        $breakdown = $this->castAttribute('global_discount_breakdown', $value);
        if ($breakdown === null) {
            return [];
        }

        $normalizeTax = static fn (array $tax): array => (
            $tax['type'] !== TaxRegime::STANDARD->value ? $tax : (
                array_merge($tax, [
                    'value' => Decimal::of($tax['value'])->toScale(3),
                ])
            )
        );

        return array_map(
            static function (array $item) use ($normalizeTax) {
                $tax = Arr::isList($item['tax'])
                    ? array_map($normalizeTax, $item['tax'])
                    : $normalizeTax($item['tax']);

                return [
                    'base' => Decimal::of($item['base'])->toScale(2),
                    'value' => Decimal::of($item['value'])->toScale(2),
                    'total' => Decimal::of($item['total'])->toScale(2),
                    'tax' => $tax,
                ];
            },
            $breakdown,
        );
    }

    protected function getRawGlobalTaxBreakdownAttribute(): array|null
    {
        // - Seul la présence d'un régime global autorise un breakdown de taxe global.
        if ($this->global_tax_regime === null) {
            return null;
        }

        $rawValue = $this->getAttributeFromArray('global_tax_breakdown');
        return $this->castAttribute('global_tax_breakdown', $rawValue);
    }

    /** @return TaxBreakdown|null */
    protected function getGlobalTaxBreakdownAttribute(mixed $value): array|null
    {
        // - Seul la présence d'un régime global autorise un breakdown de taxe global.
        if ($this->global_tax_regime === null) {
            return null;
        }

        $breakdown = $this->castAttribute('global_tax_breakdown', $value);
        if ($breakdown === null) {
            return null;
        }

        return [
            'service' => [
                'base' => Decimal::of($breakdown['service']['base'] ?? 0)->toScale(2),
                'total' => Decimal::of($breakdown['service']['total'] ?? 0)->toScale(2),
            ],
            'goods' => [
                'base' => Decimal::of($breakdown['goods']['base'] ?? 0)->toScale(2),
                'total' => Decimal::of($breakdown['goods']['total'] ?? 0)->toScale(2),
            ],
        ];
    }

    protected function getRawTotalTaxesAttribute(): array|null
    {
        // - Seul l'absence de régime global autorise les taxes par ligne.
        if ($this->global_tax_regime !== null) {
            return null;
        }

        $rawValue = $this->getAttributeFromArray('total_taxes');
        return $this->castAttribute('total_taxes', $rawValue);
    }

    /** @return list<TaxData>|null */
    protected function getTotalTaxesAttribute(mixed $value): array|null
    {
        // - Seul l'absence de régime global autorise les taxes par ligne.
        if ($this->global_tax_regime !== null) {
            return null;
        }

        $totalTaxes = $this->castAttribute('total_taxes', $value);
        if ($totalTaxes === null) {
            return [];
        }

        return array_map(
            function ($tax) {
                $type = array_key_exists('type', $tax)
                    ? TaxRegime::from($tax['type'])
                    : TaxRegime::STANDARD;

                $isRate = $this->format < BillingFormat::V3->value
                    ? $tax['is_rate']
                    : true;

                $normalizedValues = [];
                if (array_key_exists('base', $tax)) {
                    $normalizedValues['base'] = Decimal::of($tax['base'])->toScale(2);
                }
                if (array_key_exists('breakdown', $tax)) {
                    $normalizedValues['breakdown'] = [
                        'service' => [
                            'base' => Decimal::of($tax['breakdown']['service']['base'] ?? 0)->toScale(2),
                            'total' => Decimal::of($tax['breakdown']['service']['total'] ?? 0)->toScale(2),
                        ],
                        'goods' => [
                            'base' => Decimal::of($tax['breakdown']['goods']['base'] ?? 0)->toScale(2),
                            'total' => Decimal::of($tax['breakdown']['goods']['total'] ?? 0)->toScale(2),
                        ],
                    ];
                }
                if ($type === TaxRegime::STANDARD) {
                    $normalizedValues = array_merge($normalizedValues, [
                        'value' => Decimal::of($tax['value'])
                            ->toScale($isRate ? 3 : 2),
                        'total' => Decimal::of($tax['total'])
                            ->toScale(2),
                    ]);
                }
                return array_replace($tax, $normalizedValues);
            },
            $totalTaxes,
        );
    }

    /** @return Collection<array-key, InvoicePayment> */
    protected function getPaymentsAttribute(): Collection
    {
        return $this->getRelationValue('payments');
    }

    protected function getMetadataAttribute(mixed $value): array
    {
        return $this->castAttribute('metadata', $value) ?? [];
    }

    /** @return CoreCollection<array-key, Property> */
    protected function getTotalisablePropertiesAttribute(): CoreCollection
    {
        return new CoreCollection($this->metadata['properties'] ?? []);
    }

    protected function getChildInvoiceAttribute(): Invoice|null
    {
        return $this->getRelationValue('childInvoice');
    }

    protected function getIsReportedAttribute(): bool
    {
        // - Une facture est considérée reportée dès qu'elle a une entrée de reporting.
        return $this->reporting !== null;
    }

    protected function getIsDeliveredAttribute(): bool
    {
        // - Le vendeur a pu remettre le document lui-même, là où le réseau n'a pas pu.
        if ($this->is_manually_delivered) {
            return true;
        }

        // - Tant que Loxya n'a pas remis le document lui-même, celui-ci reste à
        //   remettre : sans transmission, il n'est pas parvenu au client.
        return $this->reporting?->is_delivered ?? false;
    }

    protected function getIsReportingRejectedAttribute(): bool
    {
        // - Un dépôt renvoyé par une des plateformes n'a rien enregistré à
        //   l'administration : la facture est "transmise" sans l'être.
        return $this->reporting?->is_rejected ?? false;
    }

    protected function getIsReportingFailedAttribute(): bool
    {
        // - Refusée ou rejetée, la transmission n'aboutira plus.
        return $this->reporting?->is_failed ?? false;
    }

    protected function getHasUnreportedPaymentsAttribute(): bool
    {
        // - Un encaissement se rattache à la transmission de sa facture :
        //   Si son dépôt a été renvoyé, il n'y a rien à quoi le rattacher.
        if ($this->is_reporting_rejected) {
            return false;
        }

        return $this->payments->contains(
            static fn (InvoicePayment $payment) => (
                $payment->has_reporting && !$payment->is_reported
            ),
        );
    }

    protected function getIsReportableAttribute(): bool
    {
        // - La facture est-elle soumise au reporting ?
        $sellerCountry = $this->seller_country;
        return $sellerCountry->mustReportInvoice($this);
    }

    protected function getIsUnreportableAttribute(): bool
    {
        // - Facture relevant de la réforme (elle a été émise alors que celle-ci
        //   était en vigueur) mais restant hors du champ du reporting (exemptions,
        //   part exigible à l'encaissement, etc).
        $sellerCountry = $this->seller_country;
        return (
            !$this->is_reportable
            && $sellerCountry->isInReportingEra($this)
        );
    }

    protected function getHasExternalReportingAttribute(): bool
    {
        // - Facture attendue sur un portail que Loxya n'alimente pas :
        //   sa transmission reste à la charge de l'organisation.
        $sellerCountry = $this->seller_country;
        return $sellerCountry->hasExternalInvoiceReporting($this);
    }

    protected function getHasReportingAttribute(mixed $value): bool
    {
        $value = $this->castAttribute('has_reporting', $value);
        if (!$this->is_draft) {
            return $value;
        }

        // - Sur un brouillon, on anticipe l'enrôlement qui aura
        //   lieu à la finalisation (éligibilité + abonnement).
        $sellerCountry = $this->seller_country;
        return (
            $this->format >= BillingFormat::V3->value
            && isFeatureEnabled(Feature::EINVOICING)
            && $this->is_reportable
            && !$sellerCountry->hasExternalInvoiceReporting($this)
            && Config::hasSubscription()
        );
    }

    protected function getReportingChannelAttribute(): ?ReportingChannel
    {
        // - Sans transmission attendue, il n'y a pas de circuit à nommer :
        //   ni Loxya ni l'organisation n'ont quoi que ce soit à déposer.
        if (!$this->is_reportable && !$this->has_reporting) {
            return null;
        }

        // - Sinon, le circuit emprunté : tout autre que l'ordinaire appelle un
        //   portail que Loxya n'alimente pas, et c'est lui qu'il faut nommer
        //   pour que l'utilisateur sache où déposer.
        $sellerCountry = $this->seller_country;
        return $sellerCountry->getInvoiceReportingChannel($this);
    }

    protected function getReportingProcessTypeAttribute(): ReportingProcessType|null
    {
        // - S'il n'y a pas de reporting, il n'y a pas de process de traitement.
        if (!$this->has_reporting) {
            return null;
        }

        // - Un acheteur qui n'est pas une entreprise
        //   (un particulier, notamment) est traité via le canal B2C.
        $isCompany = $this->buyer_type === LegalEntityType::COMPANY->value;
        if (!$isCompany) {
            return ReportingProcessType::B2C;
        }

        // - Si c'est une transaction B2B / B2G domestique ...
        $sellerCountry = $this->seller_country;
        if ($sellerCountry->isSame($this->buyer_country, withInherited: true)) {
            // - Une entreprise du pays du vendeur est identifiée par son
            //   immatriculation : sans elle, elle ne l'est pas du tout.
            if ($this->buyer_is_unregistered) {
                return ReportingProcessType::B2C;
            }

            if ($this->buyer_routing_identifier === null) {
                throw new \LogicException("Missing expected buyer invoice routing identifier.");
            }

            return $this->buyer_is_public_entity
                ? ReportingProcessType::B2G
                : ReportingProcessType::B2B;
        }

        // - Sinon, c'est l'identification de l'acheteur étranger qui tranche :
        //   faute d'identifiant (e.g. une société européenne sans numéro de T.V.A.),
        //   l'opération ne peut être signalée que comme une transaction avec un
        //   acheteur non identifié.
        return $sellerCountry->inferForeignBuyerIdentifier($this) !== null
            ? ReportingProcessType::B2B_INTERNATIONAL
            : ReportingProcessType::B2C;
    }

    protected function getHasDataReportingOnlyAttribute(): bool
    {
        // - Rien n'est transmis : il n'y a pas de portée à qualifier.
        if (!$this->has_reporting) {
            return false;
        }

        // - Une fois la transmission assurée par Loxya, c'est le canal effectivement
        //   emprunté qui tranche : Seul l'e-reporting se limite aux données.
        $mode = $this->reporting?->mode;
        if ($mode !== null && $mode !== ReportingMode::MANUAL->value) {
            return $mode === ReportingMode::EREPORTING->value;
        }

        // - À défaut, l'identifiant de routage fait foi.
        return $this->buyer_routing_identifier === null;
    }

    protected function getHasPaymentReportingAttribute(): bool
    {
        if (!$this->has_reporting) {
            return false;
        }

        // - Une facture soumise au reporting n'implique pas que ses encaissements le
        //   soient (T.V.A. sur les débits, biens hors acomptes, auto-liquidation…).
        return $this->seller_country->mustReportPayment($this);
    }

    protected function getHasFailuresAttribute(): bool
    {
        return Arr::in($this->status, [
            InvoiceStatus::REPORTING_ERROR->value,
            InvoiceStatus::REFUSED->value,
        ]);
    }

    protected function getHasIssuesAttribute(): bool
    {
        // - Facture gérée manuellement par l'utilisateur.
        if ($this->is_manually_handled) {
            return false;
        }

        // - Anomalie avérée.
        if ($this->has_failures) {
            return true;
        }

        // - Transmission contestée (litige), restée sans réponse de la plateforme, ou
        //   facture à remettre au destinataire par le vendeur : Une action est requise,
        //   sans que ce soit une anomalie bloquante pour autant.
        $hasReportingIssue = Arr::in($this->status, [
            InvoiceStatus::DISPUTED->value,
            InvoiceStatus::REPORTING_STALLED->value,
            InvoiceStatus::REPORTING_UNDELIVERED->value,
        ]);
        if ($hasReportingIssue) {
            return true;
        }

        // - Transmise, mais dont des encaissements restent à déclarer.
        //   Le cas se confond avec l'anomalie de transmission ci-dessus, sauf sur
        //   une facture annulée : celle-ci garde son statut, mais l'argent entré
        //   sur une opération déclarée reste à déclarer à l'administration.
        if ($this->is_reported && $this->has_unreported_payments) {
            return true;
        }

        // - Soumise à la transmission mais pas encore transmise.
        return (
            $this->has_reporting
            && !$this->is_reported
            && !$this->is_cancelled
            && !Arr::in($this->status, [
                InvoiceStatus::DRAFT->value,
                InvoiceStatus::OBSOLETE->value,
            ])
        );
    }

    protected function getReportingAttribute(): InvoiceReporting|null
    {
        return $this->getRelationValue('reporting');
    }

    // ------------------------------------------------------
    // -
    // -    Profil de l'acheteur de la facture
    // -
    // ------------------------------------------------------

    public function getBuyerType(): LegalEntityType
    {
        return LegalEntityType::from($this->buyer_type);
    }

    public function getBuyerFirstName(): string|null
    {
        return $this->buyer_first_name;
    }

    public function getBuyerLastName(): string|null
    {
        return $this->buyer_last_name;
    }

    public function getBuyerLegalName(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_legal_name
            : null;
    }

    public function getBuyerRegistrationId(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_registration_id
            : null;
    }

    public function getBuyerAssociationIdentifier(): string|null
    {
        if ($this->getBuyerType() !== LegalEntityType::COMPANY) {
            return null;
        }

        return $this->isBuyerAssociation()
            ? $this->buyer_association_identifier
            : null;
    }

    public function isBuyerPublicEntity(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_is_public_entity
            : false;
    }

    public function isBuyerAssociation(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_is_association
            : false;
    }

    public function isBuyerUnregistered(): bool
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_is_unregistered
            : false;
    }

    public function isBuyerVatExempted(): bool
    {
        return $this->buyer_vat_number === null;
    }

    public function getBuyerVatNumber(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_vat_number
            : null;
    }

    public function getBuyerServiceCode(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_service_code
            : null;
    }

    public function getBuyerInvoiceIdentifier(): string|null
    {
        return $this->getBuyerType() === LegalEntityType::COMPANY
            ? $this->buyer_routing_identifier
            : null;
    }

    public function getBuyerAddress(): Address
    {
        return $this->buyer_address;
    }

    public function getBuyerPhone(): string|null
    {
        return $this->buyer_phone;
    }

    public function getBuyerEmail(): string|null
    {
        return $this->buyer_email;
    }

    // ------------------------------------------------------
    // -
    // -    PDF Related
    // -
    // ------------------------------------------------------

    /**
     * Indique si la facture est éligible à la génération d'un
     * PDF hybride au format Factur-X.
     *
     * @return bool `true` si Factur-X est supporté, `false` sinon.
     */
    public function supportsFacturx(): bool
    {
        // - Si la facture n'est pas une facture électronique ou
        //   que c'est un brouillon, Factur-X n'est pas supporté.
        if ($this->is_draft || !$this->is_electronic) {
            return false;
        }

        // - Si c'est une ancienne facture, Factur-X n'est pas supporté.
        if ($this->format < BillingFormat::V3->value) {
            return false;
        }

        // - Pas de Factur-X pour une facture dont le dépôt échappe à Loxya, le
        //   portail qui l'attend ayant potentiellement ses propres normes.
        if ($this->has_external_reporting) {
            return false;
        }

        // - Si on a n'a pas de numéro d'enregistrement pour le vendeur,
        //   on ne peut pas générer de facture électronique en son nom.
        if ($this->seller_registration_id === null) {
            return false;
        }

        // - Si Factur-X n'est pas supporté dans le pays du vendeur, pas de Factur-X.
        $invoiceFormats = $this->seller_country->getElectronicInvoiceFormats();
        return in_array(ElectronicInvoiceFormat::FACTURX, $invoiceFormats, true);
    }

    private function generatePdfXml(?I18n $i18n = null): string|null
    {
        $i18n ??= new I18n($this->lang);

        // - Si la facture n'est pas une facture électronique ou
        //   que c'est un brouillon, on ne va pas plus loin.
        if ($this->is_draft || !$this->is_electronic) {
            return null;
        }

        // - Si c'est une ancienne facture, il n'y a pas de e-invoice possible.
        if ($this->format < BillingFormat::V3->value) {
            return null;
        }

        // - Pas de Factur-X pour une facture dont le dépôt échappe à Loxya, le
        //   portail qui l'attend ayant potentiellement ses propres normes.
        if ($this->has_external_reporting) {
            return null;
        }

        // - Si on a n'a pas de numéro d'enregistrement pour le vendeur,
        //   on ne peut pas générer de facture électronique en son nom.
        if ($this->seller_registration_id === null) {
            return null;
        }

        $sellerCountry = $this->seller_country;
        $sellerMainIdentifier = $sellerCountry->inferMainCompanyIdentifier($this->seller_registration_id);
        $sellerMainIdentifierRaw = preg_replace('/[.\s-]/', '', $sellerMainIdentifier);
        $sellerLegalType = $this->seller_legal_type !== null
            ? LegalTypeFactory::tryFrom($this->seller_legal_type)
            : null;

        $sellerFullIdentity = null;
        $sellerLegalDescription = null;
        if ($sellerLegalType !== null) {
            $sellerLegalTypeShort = $i18n->translate(
                sprintf('legals.legal-types.%s.short', $sellerLegalType->value),
                null,
                '',
            );
            if (!empty($sellerLegalTypeShort)) {
                $sellerLegalDescription = $sellerLegalTypeShort;
                if (
                    $sellerLegalType->canHaveShareCapital() &&
                    $this->seller_share_capital !== null &&
                    !$this->seller_share_capital->isZero()
                ) {
                    $formatter = new \NumberFormatter($i18n->getLocale(), \NumberFormatter::CURRENCY);
                    $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 0);
                    $formattedCapital = $formatter->formatCurrency(
                        $this->seller_share_capital->toFloat(),
                        $this->currency,
                    );
                    $sellerLegalDescription = $i18n->translate(
                        'legals.mentions.global.share-capital.short',
                        [$sellerLegalTypeShort, $formattedCapital],
                    );
                    $sellerFullIdentity = $i18n->translate(
                        'legals.mentions.global.share-capital.full',
                        [$this->seller_legal_name, $sellerLegalTypeShort, $formattedCapital],
                    );
                }
            }
        }

        // - Si Factur-X n'est pas supporté dans le pays du vendeur, on ne va pas plus loin.
        $invoiceFormats = $sellerCountry->getElectronicInvoiceFormats();
        if (!in_array(ElectronicInvoiceFormat::FACTURX, $invoiceFormats, true)) {
            return null;
        }

        // - Type de facture.
        $type = match (true) {
            $this->is_prepayment &&
            $this->is_credit_note => (
                !$this->buyer_is_public_entity
                    ? InvoiceType::PREPAYMENT_CREDIT_NOTE
                    : InvoiceType::CREDIT_NOTE
            ),
            $this->is_credit_note => (
                InvoiceType::CREDIT_NOTE
            ),
            $this->is_prepayment => (
                InvoiceType::PREPAYMENT_INVOICE
            ),
            default => InvoiceType::INVOICE,
        };

        // - Les factures d'acompte ne sont pas supportées pour les entités publiques (B2G).
        if (($this->is_prepayment || $this->is_prepayment_final) && $this->buyer_is_public_entity) {
            throw new \LogicException(sprintf(
                "Cannot generate XML for a prepayment invoice targeting a public entity (B2G) (#%d).",
                $this->id,
            ));
        }

        // - Type de processus métier.
        $businessProcessType = $sellerCountry->inferBusinessProcessType($this);
        if ($businessProcessType === null) {
            throw new \LogicException(sprintf(
                "Unable to infer the business process while generating the #%d XML part.",
                $this->id,
            ));
        }

        $xmlBuilder = FacturxBuilder::createNew(ZugferdProfiles::PROFILE_EXTENDED);
        $xmlBuilder->setDocumentInformation($this->number, $type->value, $this->date, $this->currency);
        $xmlBuilder->setDocumentBusinessProcess($businessProcessType->value);

        if ($this->booking_period !== null) {
            $xmlBuilder->setDocumentBillingPeriod(
                $this->booking_period->getStartDate(),
                $this->booking_period->getEndDate(),
                null,
            );
        } else {
            $xmlBuilder->setDocumentSupplyChainEvent($this->date);
        }

        //
        // - Références & Mentions
        //

        // - Note B2G pour les factures à destination d'entités publiques.
        if ($this->buyer_is_public_entity) {
            $xmlBuilder->addDocumentNote('B2G', null, (
                ZugferdTextSubjectCodeQualifiers::UNTDID_4451_ADN
            ));
        }

        $mentionsOverride = Config::get('invoices.mentions', []);
        foreach ($sellerCountry->getInvoiceLegalMentions() as $mention) {
            $mentionText = $mentionsOverride[$mention->value] ?? null;
            if (empty($mentionText)) {
                $mentionKey = vsprintf('legals.mentions.%s.%s', [
                    $sellerCountry->getCode(),
                    $mention->value,
                ]);

                $mentionText = match ($mention) {
                    LegalMention::SELLER_IDENTITY => $sellerFullIdentity,
                    LegalMention::TRADE_REGISTER => (
                        $this->seller_trade_registry_city === null ? null : (
                            $i18n->translate(
                                [
                                    sprintf('business-registration-id-full.%s', $sellerCountry->getCode()),
                                    'business-registration-id-full.generic',
                                ],
                                [$this->seller_trade_registry_city, $sellerMainIdentifier],
                                '',
                            ) ?: null
                        )
                    ),
                    LegalMention::VAT_DUE_ON_INVOICE => (
                        $this->is_vat_due_on_invoice
                            ? ($i18n->translate($mentionKey, null, '') ?: null)
                            : null
                    ),
                    LegalMention::NO_EARLY_PAYMENT_DISCOUNT,
                    LegalMention::LATE_PAYMENT_PENALTY,
                    LegalMention::LATE_PAYMENT_FEE => (
                        $i18n->translate($mentionKey, null, '') ?: null
                    ),
                    default => null,
                };
            }
            if ($mentionText !== null) {
                $xmlBuilder->addDocumentNote(Str::limit($mentionText, 1024), null, (
                    $mention->getSubjectCode()
                ));
            }
        }

        // - Mentions spéciales.
        if ($this->special_mentions !== null) {
            $specialMention = mb_trim(str_replace(["\r\n", "\r", "\n"], ' ', $this->special_mentions));
            $xmlBuilder->addDocumentNote(Str::limit($specialMention, 1024), null, (
                ZugferdTextSubjectCodeQualifiers::UNTDID_4451_ZZZ
            ));
        }

        // - Bon de commande.
        if ($this->order_number !== null) {
            $xmlBuilder->setDocumentBuyerOrderReferencedDocument($this->order_number);
        }

        // - Référence à la facture parente, si nécessaire.
        //   (une facture annulant un avoir référence cet avoir)
        $isCorrectionType = (
            $type === InvoiceType::CREDIT_NOTE ||
            $type === InvoiceType::PREPAYMENT_CREDIT_NOTE ||
            $type === InvoiceType::CORRECTION
        );
        if ($isCorrectionType || $this->is_cancellation) {
            $parentInvoice = $this->parent_invoice;
            if ($parentInvoice === null) {
                throw new \LogicException("Missing parent invoice for a correction invoice.");
            }

            $parentInvoiceType = match (true) {
                $parentInvoice->is_prepayment &&
                $parentInvoice->is_credit_note => (
                    InvoiceType::PREPAYMENT_CREDIT_NOTE
                ),
                $parentInvoice->is_credit_note => (
                    InvoiceType::CREDIT_NOTE
                ),
                $parentInvoice->is_prepayment => (
                    InvoiceType::PREPAYMENT_INVOICE
                ),
                default => InvoiceType::INVOICE,
            };

            $xmlBuilder->setDocumentInvoiceReferencedDocument(
                $parentInvoice->number,
                $parentInvoiceType->value,
                $parentInvoice->date,
            );
        }

        // - Références aux acomptes pour les factures de solde.
        if ($this->is_prepayment_final) {
            foreach ($this->prepaymentInvoices as $prepaymentInvoice) {
                $xmlBuilder->addDocumentInvoiceReferencedDocument(
                    $prepaymentInvoice->number,
                    InvoiceType::PREPAYMENT_INVOICE->value,
                    $prepaymentInvoice->date,
                );
            }
        }

        //
        // - Identification du vendeur
        //

        $xmlBuilder->setDocumentSeller($this->seller_legal_name, null, $sellerLegalDescription);

        // - Numéro d'enregistrement du vendeur (e.g. SIREN en France)
        $sellerMainIdentifierScheme = $sellerCountry->getCompanyIdentifierScheme($sellerMainIdentifier);
        if ($sellerMainIdentifierScheme === null) {
            throw new \LogicException("Unable to retrieve the seller company identifier scheme.");
        }
        $xmlBuilder->setDocumentSellerLegalOrganisation(
            $sellerMainIdentifierRaw,
            $sellerMainIdentifierScheme->value,
            null,
        );

        // - Identifiant secondaire si différent de l'identifiant principal.
        $sellerSecondaryIdentifierScheme = $sellerCountry->getCompanyIdentifierScheme($this->seller_registration_id);
        if (
            $sellerSecondaryIdentifierScheme !== null &&
            $sellerSecondaryIdentifierScheme !== $sellerMainIdentifierScheme
        ) {
            $sellerSecondaryIdentifierRaw = preg_replace('/[.\s-]/', '', $this->seller_registration_id);
            $xmlBuilder->addDocumentSellerGlobalId(
                $sellerSecondaryIdentifierRaw,
                $sellerSecondaryIdentifierScheme->value,
            );
        }

        // - Numéro de T.V.A. du vendeur.
        if ($this->global_tax_regime !== TaxRegime::OUT_OF_SCOPE->value) {
            if ($this->seller_vat_number !== null) {
                $sellerVatNumberRaw = preg_replace('/[.\s-]/', '', $this->seller_vat_number);
                $xmlBuilder->addDocumentSellerVATRegistrationNumber($sellerVatNumberRaw);
            } else {
                $xmlBuilder->addDocumentSellerTaxNumber($sellerMainIdentifierRaw);
            }
        }

        $xmlBuilder
            ->setDocumentSellerAddress(
                $this->seller_street,
                $this->seller_additional_street,
                null,
                $this->seller_postal_code,
                $this->seller_locality,
                $sellerCountry->getCode(),
                $this->seller_administrative_area,
            )
            ->setDocumentSellerContact(
                null,
                null,
                $this->seller_phone,
                null,
                $this->seller_email,
            )
        ;

        // - Identifiant de routage e-invoicing du vendeur.
        if ($this->seller_routing_identifier !== null) {
            $sellerRoutingMetadata = $sellerCountry->getInvoiceRoutingIdentifierMetadata(
                $this->seller_routing_identifier,
            );
            $xmlBuilder->setDocumentSellerCommunication(
                $sellerRoutingMetadata['scheme']->value,
                $sellerRoutingMetadata['value'],
            );
        }

        //
        // - Identification de l'acheteur
        //

        $buyerCountry = $this->buyer_country;
        $buyerIsCompany = $this->buyer_type === LegalEntityType::COMPANY->value;
        $buyerName = $buyerIsCompany ? $this->buyer_legal_name : $this->buyer_full_name;

        $xmlBuilder
            ->setDocumentBuyer($buyerName)
            ->setDocumentBuyerAddress(
                $this->buyer_street,
                $this->buyer_additional_street,
                null,
                $this->buyer_postal_code,
                $this->buyer_locality,
                $buyerCountry->getInheritedCode(),
                $this->buyer_administrative_area,
            )
        ;

        // - Référence de l'acheteur (ou code service si entité publique).
        $buyerReference = (
            !$this->buyer_is_public_entity
                ? $this->buyer_reference
                : $this->buyer_service_code
        );
        if ($buyerReference !== null) {
            $xmlBuilder->setDocumentBuyerReference($buyerReference);
        }

        if ($buyerIsCompany) {
            $xmlBuilder->setDocumentBuyerContact($this->buyer_full_name, null, null, null, null);

            // - Si l'acheteur est dans le même pays, on ajoute son numéro d'immatriculation.
            if ($buyerCountry->isSame($sellerCountry, true)) {
                // - Numéro d'immatriculation.
                if (!$this->buyer_is_unregistered) {
                    $buyerMainIdentifier = $buyerCountry->inferMainCompanyIdentifier($this->buyer_registration_id);
                    $buyerMainIdentifierScheme = $buyerCountry->getCompanyIdentifierScheme($buyerMainIdentifier);
                    $buyerMainIdentifierRaw = preg_replace('/[.\s-]/', '', $buyerMainIdentifier);
                    if ($buyerMainIdentifierScheme === null) {
                        throw new \LogicException("Unable to retrieve the buyer company identifier scheme.");
                    }
                    $xmlBuilder->setDocumentBuyerLegalOrganisation(
                        $buyerMainIdentifierRaw,
                        $buyerMainIdentifierScheme->value,
                        null,
                    );

                    // - Identifiant secondaire si différent de l'identifiant principal.
                    $buyerSecondaryIdentifierScheme = $buyerCountry->getCompanyIdentifierScheme(
                        $this->buyer_registration_id,
                    );
                    if (
                        $buyerSecondaryIdentifierScheme !== null &&
                        $buyerSecondaryIdentifierScheme !== $buyerMainIdentifierScheme
                    ) {
                        $buyerSecondaryIdentifierRaw = preg_replace('/[.\s-]/', '', $this->buyer_registration_id);
                        $xmlBuilder->addDocumentBuyerGlobalId(
                            $buyerSecondaryIdentifierRaw,
                            $buyerSecondaryIdentifierScheme->value,
                        );
                    }
                }
            } else {
                // - Sinon, on récupère l'éventuel manière d'identifier ce client étranger.
                $foreignIdentifier = $sellerCountry->inferForeignBuyerIdentifier($this);
                if ($foreignIdentifier !== null) {
                    $xmlBuilder->setDocumentBuyerLegalOrganisation(
                        $foreignIdentifier['value'],
                        $foreignIdentifier['scheme'],
                        null,
                    );
                }
            }

            // - Si l'acheteur est dans la même zone T.V.A., on ajoute son numéro s'il existe.
            if (
                $this->global_tax_regime !== TaxRegime::OUT_OF_SCOPE->value &&
                $this->buyer_vat_number !== null &&
                $sellerCountry->isSameVatArea($buyerCountry)
            ) {
                $buyerRawVatNumber = preg_replace('/[.\s-]/', '', $this->buyer_vat_number);
                $xmlBuilder->addDocumentBuyerVATRegistrationNumber($buyerRawVatNumber);
            }
        }

        // - Identifiant de routage e-invoicing de l'acheteur.
        if ($this->buyer_routing_identifier !== null) {
            $buyerRoutingMetadata = $buyerCountry->getInvoiceRoutingIdentifierMetadata(
                $this->buyer_routing_identifier,
            );
            $xmlBuilder->setDocumentBuyerCommunication(
                $buyerRoutingMetadata['scheme']->value,
                $buyerRoutingMetadata['value'],
            );
        }

        //
        // - Livraison
        //

        $xmlBuilder
            ->setDocumentShipTo($buyerName)
            ->setDocumentShipToAddress(
                $this->buyer_street,
                $this->buyer_additional_street,
                null,
                $this->buyer_postal_code,
                $this->buyer_locality,
                $buyerCountry->getInheritedCode(),
                $this->buyer_administrative_area,
            )
        ;

        //
        // - Lignes de facture
        //

        $lineIndex = 0;

        $getExemptionData = static function (
            string $taxRegime,
            array|string|null $taxExemptionCodes,
            array|string|null $taxExemptionReasons = null,
        ) use ($i18n) {
            $taxRegime = TaxRegime::from($taxRegime);
            if ($taxRegime === TaxRegime::STANDARD) {
                return ['code' => null, 'reason' => null];
            }

            // - Codes d'exemption.
            $taxExemptionCodes = array_map(
                VatExemptionCodeFactory::from(...),
                (array) ($taxExemptionCodes ?? []),
            );
            if (empty($taxExemptionCodes)) {
                $taxExemptionCodes = with(
                    $taxRegime->getDefaultExemptionCode(),
                    static fn ($regime) => $regime !== null ? [$regime] : [],
                );
            }

            // - Raisons (textuelle) d'exemption.
            $taxExemptionReasons ??= [];
            if (!empty($taxExemptionCodes) && empty($taxExemptionReasons)) {
                $taxExemptionReasons = array_filter(array_map(
                    static fn ($code) => (
                        $i18n->translate(
                            sprintf('legals.vat-exemptions.%s.mention', $code->value),
                            null,
                            '',
                        )
                    ),
                    $taxExemptionCodes,
                ));
            }

            // - Il ne peut pas y avoir plusieurs codes d'exemptions, s'il y en a
            //   qu'un seul, on l'utilise, sinon, on ne le passe pas et ce sera
            //   une raison textuelle.
            $taxExemptionCode = count($taxExemptionCodes) === 1
                ? current($taxExemptionCodes)
                : null;

            // - Si c'est un code custom, il n'y a pas de véritable code.
            if ($taxExemptionCode?->isCustom()) {
                $taxExemptionCode = null;
            }
            $taxExemptionCode ??= $taxRegime->getDefaultExemptionCode();

            // - S'il n'y a pas de raison à une exemption, on utilise un message de base.
            if (
                $taxRegime === TaxRegime::EXEMPTED &&
                $taxExemptionCode === null &&
                empty($taxExemptionReasons)
            ) {
                $taxExemptionReasons = [$i18n->translate('exempted')];
            }

            return [
                'code' => $taxExemptionCode?->value,
                'reason' => (
                    !empty($taxExemptionReasons)
                        ? Str::limit(implode('; ', $taxExemptionReasons), 1024)
                        : null
                ),
            ];
        };

        $globalTaxRegime = $this->global_tax_regime;
        $globalTaxExemptionData = $globalTaxRegime === null ? null : (
            $getExemptionData(
                $globalTaxRegime,
                $this->global_tax_exemption_code,
                $this->global_tax_exemption_reason,
            )
        );

        /** @return array{ regime: string, percent: float, reason: string|null, code: string|null } */
        $getPositionTaxData = static function (
            string|null $taxRegime,
            string|null $taxExemptionCode,
            array|null $taxes,
        ) use (
            $globalTaxRegime,
            $globalTaxExemptionData,
            $getExemptionData,
        ) {
            // - Régime fiscal global: Les lignes héritent du régime de la facture.
            if ($globalTaxRegime !== null) {
                if ($taxes !== null) {
                    throw new \LogicException("Line taxes should be `null` when a global tax regime is applied.");
                }

                return [
                    'regime' => $globalTaxRegime,
                    'percent' => $globalTaxRegime !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                    'reason' => $globalTaxExemptionData['reason'],
                    'code' => $globalTaxExemptionData['code'],
                ];
            }

            if ($taxRegime === null) {
                throw new \LogicException(
                    "Line tax regime should always be defined where " .
                    "there is no global tax regime applied.",
                );
            }

            if ($taxRegime === TaxRegime::STANDARD->value) {
                if (count($taxes) > 1) {
                    throw new \LogicException("Only one tax per line is allowed.");
                }

                // - Si pas de taxe pour la ligne, on part du principe qu'elle
                //   est exemptée sans raison spécifique.
                if (empty($taxes)) {
                    $exemptionData = $getExemptionData(TaxRegime::EXEMPTED->value, null);
                    return [
                        'regime' => TaxRegime::EXEMPTED->value,
                        'percent' => 0,
                        'reason' => $exemptionData['reason'],
                        'code' => $exemptionData['code'],
                    ];
                }

                /** @var TaxDataStandard $tax */
                $tax = current($taxes);
                return [
                    'regime' => (
                        !$tax['value']->isZero()
                            ? TaxRegime::STANDARD->value
                            : TaxRegime::ZERO_RATED->value
                    ),
                    'percent' => $tax['value']->toFloat(),
                    'reason' => null,
                    'code' => null,
                ];
            }

            // - Exempté, auto-liquidation, etc.
            $taxExemptionData = $getExemptionData($taxRegime, $taxExemptionCode);
            return [
                'regime' => $taxRegime,
                'percent' => $taxRegime !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                'reason' => $taxExemptionData['reason'],
                'code' => $taxExemptionData['code'],
            ];
        };

        $showDescriptions = Setting::getWithKey('invoices.showDescriptions');
        $showReplacementPrices = Setting::getWithKey('invoices.showReplacementPrices');
        foreach ($this->materials as $material) {
            if ($material->is_hidden_on_bill) {
                $isFree = (
                    $material->unit_price->isZero() &&
                    $material->total_without_taxes->isZero()
                );
                if ($isFree) {
                    continue;
                }
            }

            $xmlBuilder->addNewPosition((string) ++$lineIndex);
            $xmlBuilder->setDocumentPositionProductDetails(
                $material->name,
                (
                    $showDescriptions && $material->description !== null
                        ? Str::limit($material->description, 1024)
                        : null
                ),
                $material->reference,
            );
            $xmlBuilder->setDocumentPositionPrice($material->unit_price_period->toFloat());
            $xmlBuilder->setDocumentPositionQuantity($material->quantity, ZugferdUnitCodes::REC20_ONE);

            // - Remise sur la ligne.
            if ($material->has_discount) {
                $xmlBuilder->addDocumentPositionAllowanceCharge(
                    $material->total_discount->toFloat(),
                    false,
                    $material->discount_rate->toFloat(),
                    $material->total_without_discount->toFloat(),
                    ZugferdAllowanceCodes::DISCOUNT,
                );
            }

            // - Taxes sur la ligne.
            $tax = $getPositionTaxData(
                $material->tax_regime,
                $material->tax_exemption_code,
                $material->taxes,
            );
            $xmlBuilder->addDocumentPositionTax(
                $tax['regime'],
                ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                $tax['percent'],
                null,
                $tax['reason'],
                $tax['code'],
            );

            $xmlBuilder->setDocumentPositionLineSummation(
                $material->total_without_taxes->toFloat(),
            );

            // - Prix de remplacement.
            if ($showReplacementPrices && $material->unit_replacement_price !== null) {
                $xmlBuilder->addDocumentPositionProductCharacteristic(
                    sprintf(
                        '%s (%s)',
                        $i18n->translate('unit-replacement-value'),
                        strtoupper($this->currency),
                    ),
                    (string) $material->unit_replacement_price,
                );
            }
        }

        foreach ($this->extras as $extra) {
            $isNegativeLine = $extra->unit_price->isLessThan(0);
            if ($isNegativeLine && $extra->has_discount) {
                throw new \LogicException(sprintf(
                    "Cannot generate the #%d invoice XML: Negative extra cannot have discount.",
                    $this->id,
                ));
            }

            $xmlBuilder->addNewPosition((string) ++$lineIndex);
            $xmlBuilder->setDocumentPositionProductDetails($extra->description);
            $xmlBuilder->setDocumentPositionPrice(
                $extra->unit_price->abs()->toFloat(),
            );
            $xmlBuilder->setDocumentPositionQuantity(
                $isNegativeLine ? -$extra->quantity : $extra->quantity,
                ZugferdUnitCodes::REC20_ONE,
            );

            // - Remise sur la ligne.
            if ($extra->has_discount) {
                $xmlBuilder->addDocumentPositionAllowanceCharge(
                    $extra->total_discount->toFloat(),
                    false,
                    $extra->discount_rate->toFloat(),
                    $extra->total_without_discount->toFloat(),
                    ZugferdAllowanceCodes::DISCOUNT,
                );
            }

            // - Taxes sur la ligne.
            $tax = $getPositionTaxData(
                $extra->tax_regime,
                $extra->tax_exemption_code,
                $extra->taxes,
            );
            $xmlBuilder->addDocumentPositionTax(
                $tax['regime'],
                ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                $tax['percent'],
                null,
                $tax['reason'],
                $tax['code'],
            );

            $xmlBuilder->setDocumentPositionLineSummation(
                $extra->total_without_taxes->toFloat(),
            );
        }

        //
        // - Lignes de reprise d'acompte.
        //

        $prepaymentTotal = Decimal::zero()->toScale(2);
        if ($this->prepaymentInvoices->isNotEmpty()) {
            $dateFormatter = new \IntlDateFormatter(
                $i18n->getLocale(),
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::NONE,
                $this->date->getTimezone(),
                \IntlDateFormatter::GREGORIAN,
            );

            foreach ($this->prepaymentInvoices as $index => $prepaymentInvoice) {
                $isValidPrepaymentInvoice = (
                    $prepaymentInvoice->materials->isEmpty() &&
                    $prepaymentInvoice->global_discount_rate->isZero() &&
                    $prepaymentInvoice->extras->every(static fn ($line) => (
                        $line->total_without_taxes->isEqualTo($line->unit_price) &&
                        $line->discount_rate->isZero()
                    ))
                );
                if (!$isValidPrepaymentInvoice) {
                    throw new \LogicException(sprintf(
                        'The prepayment #%d invoice contains invalid data.',
                        $prepaymentInvoice->id,
                    ));
                }

                foreach ($prepaymentInvoice->extras as $prepaymentLineIndex => $prepaymentLine) {
                    $isNegativeLine = $prepaymentLine->total_without_taxes->isNegative();

                    $xmlBuilder->addNewPosition((string) ++$lineIndex);
                    $xmlBuilder->setDocumentPositionProductDetails(
                        $i18n->translate('prepayment-reprise-line.details', [
                            'index' => $index + 1,
                            'number' => $prepaymentInvoice->number,
                            'date' => $dateFormatter->format($prepaymentInvoice->date),
                        ]),
                    );
                    $xmlBuilder->setDocumentPositionPrice(
                        $prepaymentLine->total_without_taxes->abs()->toFloat(),
                    );
                    $xmlBuilder->setDocumentPositionQuantity(
                        $isNegativeLine ? 1 : -1,
                        ZugferdUnitCodes::REC20_ONE,
                    );

                    // - Référence à la facture d'acompte.
                    $xmlBuilder->addDocumentPositionInvoiceReferencedDocument(
                        $prepaymentInvoice->number,
                        (string) ($prepaymentLineIndex + 1),
                        InvoiceType::PREPAYMENT_INVOICE->value,
                        $prepaymentInvoice->date,
                    );

                    // - Taxes sur la ligne de reprise.
                    $tax = $getPositionTaxData(
                        $prepaymentLine->tax_regime,
                        $prepaymentLine->tax_exemption_code,
                        $prepaymentLine->taxes,
                    );
                    $xmlBuilder->addDocumentPositionTax(
                        $tax['regime'],
                        ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                        $tax['percent'],
                        null,
                        $tax['reason'],
                        $tax['code'],
                    );

                    $xmlBuilder->setDocumentPositionLineSummation(
                        $prepaymentLine->total_without_taxes->negated()->toFloat(),
                    );
                }

                $prepaymentTotal = $prepaymentTotal->plus($prepaymentInvoice->total_without_taxes);
            }
        }

        if ($lineIndex === 0) {
            throw new \LogicException(sprintf(
                "Cannot generate the #%d invoice XML: No billable line items.",
                $this->id,
            ));
        }

        //
        // - Remise globale
        //

        if (!$this->total_global_discount->isZero()) {
            $discountBreakdown = $this->global_discount_breakdown;
            foreach ($discountBreakdown as $discount) {
                if ($discount['value']->isZero()) {
                    continue;
                }

                if ($discount['tax']['type'] === TaxRegime::STANDARD->value) {
                    $tax = [
                        'regime' => (
                            !$discount['tax']['value']->isZero()
                                ? TaxRegime::STANDARD->value
                                : TaxRegime::ZERO_RATED->value
                        ),
                        'percent' => $discount['tax']['value']->toFloat(),
                        'reason' => null,
                        'code' => null,
                    ];
                } else {
                    $tax = [
                        'regime' => $discount['tax']['type'],
                        'percent' => $discount['tax']['type'] !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                        ...$getExemptionData($discount['tax']['type'], $discount['tax']['reason'] ?? null),
                    ];
                }

                $xmlBuilder->addDocumentAllowanceChargeExtended(
                    $discount['value']->toFloat(),
                    false,
                    $tax['regime'],
                    ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                    $tax['percent'],
                    $tax['reason'],
                    $tax['code'],
                    null,
                    $this->global_discount_rate->toFloat(),
                    $discount['base']->toFloat(),
                    null,
                    null,
                    ZugferdAllowanceCodes::DISCOUNT,
                );
            }
        }

        //
        // - Taxes au niveau du document
        //

        $totalTaxesAmount = Decimal::zero()->toScale(2);
        if ($globalTaxRegime !== null) {
            $xmlBuilder->addDocumentTax(
                $this->global_tax_regime,
                ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                $this->total_without_taxes->toFloat(),
                0,
                0,
                $globalTaxExemptionData['reason'],
                $globalTaxExemptionData['code'],
                null,
                null,
                null,
                !$this->is_vat_due_on_invoice ? null : (
                    VatDueDateCode::INVOICE_DATE
                        ->getCode(ElectronicInvoiceFormat::FACTURX)
                ),
            );
        } else {
            if (empty($this->total_taxes)) {
                throw new \LogicException(sprintf(
                    "Cannot generate the #%d invoice XML: Missing taxes.",
                    $this->id,
                ));
            }

            foreach ($this->total_taxes as $tax) {
                if ($tax['type'] === TaxRegime::STANDARD->value) {
                    $tax = [
                        'regime' => (
                            !$tax['value']->isZero()
                                ? TaxRegime::STANDARD->value
                                : TaxRegime::ZERO_RATED->value
                        ),
                        'base' => $tax['base']->toFloat(),
                        'percent' => $tax['value']->toFloat(),
                        'total' => $tax['total']->toFloat(),
                        'reason' => null,
                        'code' => null,
                    ];
                } else {
                    $tax = [
                        'regime' => $tax['type'],
                        'base' => $tax['base']->toFloat(),
                        'percent' => 0,
                        'total' => 0,
                        ...$getExemptionData($tax['type'], $tax['reason']),
                    ];
                }

                $xmlBuilder->addDocumentTax(
                    $tax['regime'],
                    ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                    $tax['base'],
                    $tax['total'],
                    $tax['percent'],
                    $tax['reason'],
                    $tax['code'],
                    null,
                    null,
                    null,
                    !$this->is_vat_due_on_invoice ? null : (
                        VatDueDateCode::INVOICE_DATE
                            ->getCode(ElectronicInvoiceFormat::FACTURX)
                    ),
                );

                $totalTaxesAmount = $totalTaxesAmount->plus($tax['total']);
            }
        }

        //
        // - Totaux
        //

        $linesTotal = $this->total_without_global_discount
            ->minus($prepaymentTotal);

        $allowancesTotal = $this->total_global_discount;

        $xmlBuilder->setDocumentSummation(
            $this->total_with_taxes->toFloat(),
            $this->total_with_taxes->toFloat(),
            $linesTotal->toFloat(),
            null,
            !$allowancesTotal->isZero() ? $allowancesTotal->toFloat() : null,
            $this->total_without_taxes->toFloat(),
            $totalTaxesAmount->toFloat(),
        );

        //
        // - Conditions de paiement
        //

        if ($this->total_with_taxes->isGreaterThan(0)) {
            $dueDate = $this->due_date !== null
                ? CarbonImmutable::parse($this->due_date)
                : null;

            if ($dueDate === null) {
                $paymentTermDays = $this->due_delay
                    ?? Config::get('invoices.paymentTermDays');

                $xmlBuilder->addDocumentPaymentTerm(Str::limit(
                    (
                        ($paymentTermDays ?? 0) > 0
                            ? $i18n->plural('payment-terms.with-delay', $paymentTermDays)
                            : $i18n->translate('payment-terms.immediately')
                    ),
                    1024,
                ));
            } else {
                $xmlBuilder->addDocumentPaymentTerm(null, $dueDate);
            }

            // - Moyens de paiement.
            $paymentMethods = Config::get('invoices.paymentMethods');
            if (!$this->is_credit_note && !$this->is_internal && is_array($paymentMethods)) {
                foreach (PaymentMethod::cases() as $method) {
                    $methodConfig = $paymentMethods[$method->value] ?? null;
                    if ($methodConfig === null || $methodConfig === false) {
                        continue;
                    }

                    if ($method === PaymentMethod::TRANSFER) {
                        if (is_array($methodConfig) && !empty($methodConfig['iban'])) {
                            $xmlBuilder->addDocumentPaymentMeanToCreditTransfer(
                                $methodConfig['iban'],
                                $methodConfig['holder'] ?? $this->seller_legal_name,
                                null,
                                $methodConfig['bic'] ?? null,
                                null,
                            );
                        }
                    } else {
                        $xmlBuilder->addDocumentPaymentMean($method->getCode());
                    }

                    // TODO: À supprimer lorsque plus d'un moyen de paiement sera
                    //       supporté par la norme (cf. CII-SR-467).
                    break;
                }
            }
        }

        return $xmlBuilder->getContent();
    }

    public function toPdf(): PdfInterface
    {
        if (!$this->exists) {
            throw new \LogicException("Please persist the invoice before retrieving its associated PDF.");
        }

        // - Pour un brouillon, on régénère systématiquement le PDF en mémoire
        //   (pas de stockage physique tant que la facture n'est pas finalisée).
        if ($this->is_draft) {
            return $this->generatePdf();
        }

        // - Si le fichier n'existe plus ou qu'on est en mode debug, on régénère.
        $isDebug = env('DEBUG_EXPORT') === true || in_array(Config::getEnv(), ['test', 'development'], true);
        if ($isDebug || !is_file($this->path)) {
            if ($isDebug) {
                return $this->generatePdf();
            }
            $this->generatePdfFile();
        }

        $name = $this->getPdfName();
        return new RawPdf($name, $this->path);
    }

    private function generatePdf(bool $withXml = true): PdfInterface
    {
        $i18n = new I18n($this->lang);

        $isLegacy = $this->format < BillingFormat::V3->value;
        $pdf = PdfDocument::createFromTemplate(
            sprintf('invoice/%s', $isLegacy ? 'legacy' : 'index'),
            $i18n,
            $this->getPdfName($i18n),
            $this->getPdfData($i18n),
        );

        $xml = $withXml ? $this->generatePdfXml() : null;
        return $xml !== null ? $pdf->withXml($xml) : $pdf;
    }

    private function generatePdfFile(): void
    {
        // - Pas de fichier physique pour les brouillons.
        if ($this->is_draft) {
            return;
        }

        // - Si on est dans des tests unitaires, on ne génère pas le fichier.
        if (env('DEBUG_EXPORT') === true || in_array(Config::getEnv(), ['test', 'development'], true)) {
            return;
        }

        if (file_exists($this->path)) {
            @unlink($this->path);
        }

        if (!is_dir(static::PDF_BASEPATH)) {
            mkdir(static::PDF_BASEPATH, 0777, true);
        }

        $pdf = $this->generatePdf();
        if (@file_put_contents($this->path, $pdf->asBinaryString()) === false) {
            throw new \RuntimeException(sprintf(
                "Unable to persist invoice PDF into \"%s\".",
                $this->path,
            ));
        }
    }

    private function getPdfName(?I18n $i18n = null): string
    {
        $i18n ??= new I18n($this->lang);

        return sprintf('%s.pdf', Str::slugify(implode('-', array_filter([
            $i18n->translate($this->is_credit_note ? 'credit-note' : 'invoice'),
            $this->seller_legal_name,
            $this->number,
            (
                $this->buyer_type === LegalEntityType::COMPANY->value
                    ? $this->buyer_legal_name
                    : $this->buyer_full_name
            ),
        ]))));
    }

    private function getPdfData(?I18n $i18n = null): array
    {
        $i18n ??= new I18n($this->lang);
        $settings = Setting::getWithKey('invoices');

        // - Vendeur.
        $sellerCountry = $this->seller_country;
        $seller = [
            'logo' => Config::get('organization.logo'),
            'name' => $this->seller_legal_name,
            'identifier' => $this->seller_registration_id,
            'vatNumber' => $this->seller_vat_number,
            'address' => $this->seller_address,
            'country' => $sellerCountry,
            'phone' => $this->seller_phone,
            'email' => $this->seller_email,
            'legalType' => (
                $this->seller_legal_type !== null
                    ? LegalTypeFactory::tryFrom($this->seller_legal_type)
                    : null
            ),
            'shareCapital' => $this->seller_share_capital,
            'activityCode' => $this->seller_activity_code,
            'tradeRegistryCity' => $this->seller_trade_registry_city,
        ];

        if ($this->format < BillingFormat::V3->value) {
            $categoriesTotals = [];
            $categories = Category::get()->keyBy('id');
            foreach ($this->materials as $line) {
                if ($line->is_hidden_on_bill && $line->total_without_taxes->isZero()) {
                    continue;
                }

                /** @var Category|null $category */
                $category = $line->material?->category_id !== null
                    ? $categories->get($line->material->category_id)
                    : null;

                $categoryIdentifier = $category?->id ?? '__UNCATEGORIZED__';
                if (!array_key_exists($categoryIdentifier, $categoriesTotals)) {
                    $categoriesTotals[$categoryIdentifier] = [
                        'id' => $categoryIdentifier,
                        'name' => $category?->name,
                        'quantity' => 0,
                        'subTotal' => Decimal::zero(),
                    ];
                }

                $categoriesTotals[$categoryIdentifier]['quantity'] += $line->quantity;
                $categoriesTotals[$categoryIdentifier]['subTotal'] = (
                    $categoriesTotals[$categoryIdentifier]['subTotal']
                        ->plus($line->total_without_taxes)
                );
            }
            foreach ($this->extras as $line) {
                if (!array_key_exists('__OTHER__', $categoriesTotals)) {
                    $categoriesTotals['__OTHER__'] = [
                        'id' => '__OTHER__',
                        'name' => null,
                        'quantity' => 0,
                        'subTotal' => Decimal::zero(),
                    ];
                }

                $categoriesTotals['__OTHER__']['quantity'] += $line->quantity;
                $categoriesTotals['__OTHER__']['subTotal'] = (
                    $categoriesTotals['__OTHER__']['subTotal']
                        ->plus($line->total_without_taxes)
                );
            }

            $categoriesTotals = (new Collection($categoriesTotals))
                ->sort(static function ($a, $b) {
                    foreach (['__OTHER__', '__UNCATEGORIZED__'] as $specialGroup) {
                        $isAInGroup = $a['id'] === $specialGroup;
                        $isBInGroup = $b['id'] === $specialGroup;
                        if ($isAInGroup || $isBInGroup) {
                            if (!$isAInGroup || !$isBInGroup) {
                                return $isAInGroup ? 1 : -1;
                            }
                            return Str::compare($a['name'], $b['name']);
                        }
                    }
                    return Str::compare($a['name'], $b['name']);
                })
                ->values()
                ->all();

            $hasMaterialDiscount = $this->materials->some(
                static fn ($material) => !$material->discount_rate->isZero(),
            );

            return [
                'number' => $this->number,
                'date' => $this->date,
                'seller' => array_replace($seller, [
                    'isVatExempted' => empty($this->seller_vat_number),
                ]),
                'beneficiary' => $this->buyer,
                'currency' => $this->currency,
                'booking' => [
                    'entity' => $this->booking_type,
                    'title' => $this->booking_title,
                    'reference' => $this->booking_reference,
                    'period' => $this->booking_period,
                    'location' => (
                        $this->booking instanceof Event
                            ? $this->booking->location
                            : null
                    ),
                ],
                'isLegacy' => $this->format === BillingFormat::V1->value,
                'hasTaxes' => !empty($this->total_taxes),
                'hasMaterialDiscount' => $hasMaterialDiscount,
                'degressiveRate' => $this->degressive_rate,
                'dailyTotal' => $this->daily_total,
                'hasGlobalDiscount' => !$this->global_discount_rate->isZero(),
                'globalDiscountRate' => $this->global_discount_rate->dividedBy(100, 6),
                'totalWithoutGlobalDiscount' => $this->total_without_global_discount,
                'totalGlobalDiscount' => $this->total_global_discount,
                'totalWithoutTaxes' => $this->total_without_taxes,
                'totalTaxes' => array_map(
                    static fn ($tax) => array_replace($tax, [
                        'value' => $tax['is_rate']
                            ? $tax['value']->dividedBy(100, 5)
                            : $tax['value'],
                    ]),
                    $this->total_taxes,
                ),
                'totalWithTaxes' => $this->total_with_taxes,
                'totalReplacement' => $this->total_replacement,
                'categoriesSubTotals' => $categoriesTotals,
                'materials' => (
                    (new MaterialsCollection($this->materials))
                        ->bySubCategories()
                ),
                'extras' => $this->extras,
                'totalisableProperties' => $this->totalisable_properties,
                'specialMentions' => $settings['specialMentions'],
                'showDescriptions' => $settings['showDescriptions'],
                'showTotalReplacementPrice' => $settings['showTotalReplacementPrice'],
                'showTotalisableProperties' => $settings['showTotalisableProperties'],
                'showReplacementPrices' => $settings['showReplacementPrices'],
            ];
        }

        // - Acheteur.
        $buyerCountry = $this->buyer_country;
        $buyerIsCompany = $this->buyer_type === LegalEntityType::COMPANY->value;
        $buyer = [
            'name' => (
                $buyerIsCompany
                    ? $this->buyer_legal_name
                    : $this->buyer_full_name
            ),
            'isCompany' => $buyerIsCompany,
            'isAssociation' => $this->buyer_is_association,
            'isSameVatArea' => $sellerCountry->isSameVatArea($buyerCountry),
            'identifier' => $this->buyer_registration_id,
            'associationIdentifier' => $this->buyer_association_identifier,
            'vatNumber' => $this->buyer_vat_number,
            'address' => $this->buyer_address,
            'country' => $buyerCountry,
            'serviceCode' => $this->buyer_service_code,
            'reference' => $this->buyer_reference,
            'contactName' => (
                $buyerIsCompany
                    ? $this->buyer_full_name
                    : null
            ),
        ];

        // - Facture parente (en cas d'avoir, ou d'avoir
        //   annulé par une facture interne)
        $parentInvoice = null;
        if ($this->parentInvoice !== null) {
            $parentInvoice = [
                'date' => $this->parentInvoice->date,
                'number' => $this->parentInvoice->number,
            ];
        }

        // - Devis parent (en cas de facture d'acompte, facture de solde)
        $parentEstimate = null;
        if ($this->parentEstimate !== null) {
            $parentEstimate = [
                'date' => $this->parentEstimate->date,
                'number' => $this->parentEstimate->number,
            ];
        }

        // - Booking lié à la facture (événement).
        $booking = null;
        if ($this->booking_type !== null) {
            $booking = [
                'type' => $this->booking_type,
                'title' => $this->booking_title,
                'reference' => $this->booking_reference,
                'period' => $this->booking_period,
            ];
        }

        //
        // - Exemption globale
        //

        $globalTaxRegime = $this->global_tax_regime !== null
            ? TaxRegime::from($this->global_tax_regime)
            : null;

        $globalTaxExemptionReason = null;
        if ($globalTaxRegime !== null) {
            $globalTaxExemptionReason = $this->global_tax_exemption_reason;
            if (empty($globalTaxExemptionReason) && $this->global_tax_exemption_code !== null) {
                $exemptionReasonKey = sprintf('legals.vat-exemptions.%s.mention', $this->global_tax_exemption_code);
                $globalTaxExemptionReason = $i18n->translate($exemptionReasonKey, null, '') ?: null;
            }
        }

        //
        // - Lignes de la facture
        //

        $rawMaterials = (new MaterialsCollection($this->materials))->reject(
            static fn (InvoiceMaterial $material) => (
                $material->unit_price->isZero() &&
                $material->total_without_taxes->isZero() &&
                $material->is_hidden_on_bill
            ),
        );
        $rawExtras = $this->extras;

        $isSimpleVatSystem = $sellerCountry->hasSimpleVatSystem();
        $hasLineDiscount = (new CoreCollection())
            ->concat($rawMaterials)
            ->concat($rawExtras)
            ->some(
                static fn (InvoiceMaterial|InvoiceExtra $line) => (
                    !$line->discount_rate->isZero()
                ),
            );

        $taxFootnotes = [];
        $taxFootnoteMap = [];
        $getLineTaxData = static function (InvoiceMaterial|InvoiceExtra $line) use (
            $i18n,
            &$taxFootnotes,
            &$taxFootnoteMap,
            $globalTaxRegime,
        ): ?array {
            if ($globalTaxRegime !== null || $line->tax_regime === null) {
                return null;
            }
            $taxRegime = TaxRegime::from($line->tax_regime);

            if ($taxRegime === TaxRegime::ZERO_RATED) {
                return ['regime' => TaxRegime::ZERO_RATED];
            }

            if ($taxRegime === TaxRegime::STANDARD) {
                if (empty($line->taxes)) {
                    return ['regime' => TaxRegime::EXEMPTED];
                }

                return [
                    'regime' => TaxRegime::STANDARD,
                    'taxes' => $line->taxes,
                ];
            }

            /** @var value-of<VatExemptionCodeInterface>|null $exemptionCode */
            $exemptionCode = $line->tax_exemption_code ?? (
                $taxRegime->getDefaultExemptionCode()?->value
            );
            if ($exemptionCode === null) {
                return ['regime' => $taxRegime];
            }

            if (array_key_exists($exemptionCode, $taxFootnoteMap)) {
                return [
                    'regime' => $taxRegime,
                    'footnote' => $taxFootnoteMap[$exemptionCode],
                ];
            }

            $exemptionReasonKey = sprintf('legals.vat-exemptions.%s.mention', $exemptionCode);
            $exemptionReason = $i18n->translate($exemptionReasonKey, null, '') ?: null;
            if ($exemptionReason === null) {
                return ['regime' => $taxRegime];
            }

            $index = count($taxFootnotes) + 1;
            $taxFootnoteMap[$exemptionCode] = $index;
            $taxFootnotes[$index] = [
                'index' => $index,
                'reason' => $exemptionReason,
            ];

            return [
                'regime' => $taxRegime,
                'footnote' => $index,
            ];
        };

        $materials = $rawMaterials
            ->byCategories()
            ->map(
                static fn (MaterialsCollection $subCatMaterials) => (
                    $subCatMaterials
                        ->map(
                            static fn (InvoiceMaterial $material) => [
                                'name' => $material->name,
                                'reference' => $material->reference,
                                'description' => $material->description,
                                'quantity' => $material->quantity,
                                'unit_price_period' => $material->unit_price_period,
                                'unit_replacement_price' => $material->unit_replacement_price,
                                'total_without_taxes' => $material->total_without_taxes,
                                'has_discount' => $material->has_discount,
                                'discount_rate' => $material->discount_rate,
                                'tax' => $getLineTaxData($material),
                            ],
                        )
                        ->all()
                ),
            );

        $extras = $rawExtras->map(
            static fn (InvoiceExtra $extra) => [
                'description' => $extra->description,
                'quantity' => $extra->quantity,
                'unit_price' => $extra->unit_price,
                'total_without_taxes' => $extra->total_without_taxes,
                'has_discount' => $extra->has_discount,
                'discount_rate' => $extra->discount_rate,
                'tax' => $getLineTaxData($extra),
            ],
        );

        $totalPrepayments = Decimal::zero()->toScale(2);
        $prepayments = new CoreCollection();
        foreach ($this->prepaymentInvoices as $index => $prepaymentInvoice) {
            $isValidPrepaymentInvoice = (
                $prepaymentInvoice->materials->isEmpty() &&
                $prepaymentInvoice->global_discount_rate->isZero() &&
                $prepaymentInvoice->extras->every(static fn ($line) => (
                    $line->total_without_taxes->isEqualTo($line->unit_price) &&
                    $line->discount_rate->isZero()
                ))
            );
            if (!$isValidPrepaymentInvoice) {
                throw new \LogicException(sprintf(
                    'The prepayment #%d invoice contains invalid data.',
                    $prepaymentInvoice->id,
                ));
            }

            foreach ($prepaymentInvoice->extras as $prepaymentLine) {
                $prepayments->add([
                    'index' => $index + 1,
                    'number' => $prepaymentInvoice->number,
                    'date' => $prepaymentInvoice->date,
                    'amount' => (
                        $prepaymentInvoice->is_credit_note
                            ? $prepaymentLine->total_without_taxes->negated()
                            : $prepaymentLine->total_without_taxes
                    ),
                    'tax' => $getLineTaxData($prepaymentLine),
                ]);
            }

            $totalPrepayments = $totalPrepayments->plus($prepaymentInvoice->total_without_taxes);
        }

        //
        // - Taxes au niveau du document
        //

        $totalTaxesAmount = Decimal::zero()->toScale(2);
        $totalTaxes = $globalTaxRegime !== null ? null : array_map(
            static function ($tax) use ($i18n, &$taxFootnotes, &$taxFootnoteMap, &$totalTaxesAmount) {
                $tax['type'] = TaxRegime::from($tax['type']);

                // - Si c'est une taxe standard, pas de note de bas de page.
                if (in_array($tax['type'], [TaxRegime::STANDARD, TaxRegime::ZERO_RATED], true)) {
                    $totalTaxesAmount = $totalTaxesAmount->plus($tax['total'] ?? 0);
                    return $tax;
                }

                $exemptionCodes = (array) ($tax['reason'] ?? []);
                if (empty($exemptionCodes)) {
                    $exemptionCodes = with(
                        $tax['type']->getDefaultExemptionCode()?->value,
                        static fn ($code) => $code !== null ? [$code] : [],
                    );
                }

                $currentFootNotes = [];
                foreach ($exemptionCodes as $exemptionCode) {
                    if (array_key_exists($exemptionCode, $taxFootnoteMap)) {
                        $currentFootNotes[] = $taxFootnoteMap[$exemptionCode];
                        continue;
                    }

                    $exemptionReasonKey = sprintf('legals.vat-exemptions.%s.mention', $exemptionCode);
                    $exemptionReason = $i18n->translate($exemptionReasonKey, null, '') ?: null;
                    if ($exemptionReason === null) {
                        continue;
                    }

                    $index = count($taxFootnotes) + 1;
                    $taxFootnoteMap[$exemptionCode] = $index;
                    $taxFootnotes[$index] = [
                        'index' => $index,
                        'reason' => $exemptionReason,
                    ];

                    $currentFootNotes[] = $index;
                }
                if (!empty($currentFootNotes)) {
                    $tax['footnotes'] = $currentFootNotes;
                }

                return $tax;
            },
            $this->total_taxes ?? [],
        );

        //
        // - Moyens de paiement
        //

        $paymentMethods = [];
        $bankTransferData = null;
        if (!$this->is_credit_note && !$this->is_internal && $this->total_with_taxes->isGreaterThan(0)) {
            $methodsConfig = Config::get('invoices.paymentMethods');
            if (is_array($methodsConfig)) {
                foreach (PaymentMethod::cases() as $method) {
                    $methodConfig = $methodsConfig[$method->value] ?? null;
                    if ($methodConfig === null || $methodConfig === false) {
                        continue;
                    }

                    if ($method === PaymentMethod::TRANSFER && !empty($methodConfig['iban'] ?? null)) {
                        $bankTransferData = [
                            'iban' => $methodConfig['iban'],
                            'bic' => $methodConfig['bic'] ?? null,
                            'bank' => $methodConfig['bank'] ?? null,
                            'holder' => $methodConfig['holder'] ?? $this->seller_legal_name,
                        ];
                    }
                    $paymentMethods[] = $method;
                }
            }
        }

        //
        // - Remise globale / Déductions
        //

        $globalDiscountBase = $this->global_discount_base;
        $totalDeductions = $this->total_without_global_discount
            ->minus($globalDiscountBase)
            ->toScale(2, RoundingMode::UNNECESSARY);

        $hasGlobalDiscount = !$this->total_global_discount->isZero();
        $hasDeductions = !$totalDeductions->isZero();

        //
        // - Mentions légales
        //

        $legalMentions = [];
        $mentionsOverride = Config::get('invoices.mentions', []);
        foreach ($sellerCountry->getInvoiceLegalMentions() as $mention) {
            // - `SELLER_IDENTITY` et `TRADE_REGISTER` sont déjà dans le footer.
            if (in_array($mention, [LegalMention::SELLER_IDENTITY, LegalMention::TRADE_REGISTER], true)) {
                continue;
            }

            $mentionText = $mentionsOverride[$mention->value] ?? null;
            if (empty($mentionText)) {
                $mentionKey = vsprintf('legals.mentions.%s.%s', [
                    $sellerCountry->getCode(),
                    $mention->value,
                ]);

                $mentionText = match ($mention) {
                    LegalMention::VAT_DUE_ON_INVOICE => (
                        $this->is_vat_due_on_invoice
                            ? ($i18n->translate($mentionKey, null, '') ?: null)
                            : null
                    ),
                    LegalMention::NO_EARLY_PAYMENT_DISCOUNT,
                    LegalMention::LATE_PAYMENT_PENALTY,
                    LegalMention::LATE_PAYMENT_FEE => (
                        $i18n->translate($mentionKey, null, '') ?: null
                    ),
                    default => null,
                };
            }
            if ($mentionText !== null) {
                $legalMentions[] = $mentionText;
            }
        }

        return [
            'date' => $this->date,
            'number' => $this->number,
            'isDraft' => $this->is_draft,
            'dueDate' => (
                $this->due_date !== null
                    ? CarbonImmutable::parse($this->due_date)
                    : null
            ),
            'dueDelay' => $this->due_delay,
            'seller' => $seller,
            'buyer' => $buyer,
            'booking' => $booking,
            'billingType' => $this->type,
            'orderNumber' => $this->order_number,
            'parentInvoice' => $parentInvoice,
            'parentEstimate' => $parentEstimate,
            'isDomestic' => $sellerCountry->isSame($buyerCountry),
            'isSimpleVatSystem' => $isSimpleVatSystem,
            'isPrepayment' => $this->is_prepayment,
            'isCreditNote' => $this->is_credit_note,
            'globalTaxRegime' => $globalTaxRegime,
            'globalTaxExemptionReason' => $globalTaxExemptionReason,
            'materials' => $materials,
            'extras' => $extras,
            'prepayments' => $prepayments,
            'taxFootnotes' => $taxFootnotes,
            'hasLineDiscount' => $hasLineDiscount,
            'totalPrepayments' => $totalPrepayments,
            'totalReplacement' => $this->total_replacement,
            'hasDeductions' => $hasDeductions,
            'hasGlobalDiscount' => $hasGlobalDiscount,
            'globalDiscountRate' => $this->global_discount_rate,
            'globalDiscountBase' => $globalDiscountBase,
            'totalWithoutGlobalDiscount' => $this->total_without_global_discount,
            'totalGlobalDiscount' => $this->total_global_discount,
            'totalDeductions' => $totalDeductions,
            'totalWithoutTaxes' => $this->total_without_taxes,
            'totalTaxes' => $totalTaxes,
            'totalTaxesAmount' => $totalTaxesAmount,
            'totalWithTaxes' => $this->total_with_taxes,
            'showDescriptions' => $settings['showDescriptions'],
            'showReplacementPrices' => $settings['showReplacementPrices'],
            'showTotalReplacementPrice' => $settings['showTotalReplacementPrice'],
            'showTotalisableProperties' => $settings['showTotalisableProperties'],
            'totalisableProperties' => $this->totalisable_properties,
            'paymentMethods' => $paymentMethods,
            'bankTransferData' => $bankTransferData,
            'legalMentions' => $legalMentions,
            'specialMentions' => $this->special_mentions,
        ];
    }

    // ------------------------------------------------------
    // -
    // -    UBL related
    // -
    // ------------------------------------------------------

    /**
     * Indique si la facture est éligible à la génération d'un
     * XML au format UBL (Peppol BIS Billing 3.0).
     *
     * @return bool `true` si UBL est supporté, `false` sinon.
     */
    public function supportsUbl(): bool
    {
        // - Si la facture n'est pas une facture électronique ou
        //   que c'est un brouillon, UBL n'est pas supporté.
        if ($this->is_draft || !$this->is_electronic) {
            return false;
        }

        // - Si c'est une ancienne facture, UBL n'est pas supporté.
        if ($this->format < BillingFormat::V3->value) {
            return false;
        }

        // - Pas d'UBL pour une facture dont le dépôt échappe à Loxya, le
        //   portail qui l'attend ayant potentiellement ses propres normes.
        if ($this->has_external_reporting) {
            return false;
        }

        // - UBL est uniquement supporté pour les clients B2B.
        if ($this->buyer_type !== LegalEntityType::COMPANY->value) {
            return false;
        }

        // - Pas d'UBL si l'acheteur entreprise se trouve dans un
        //   pays différent de celui du vendeur.
        if (!$this->seller_country->isSame($this->buyer_country, withInherited: true)) {
            return false;
        }

        // - Sans identifiant de routage, l'acheteur n'est pas joignable.
        if ($this->buyer_routing_identifier === null) {
            return false;
        }

        // - Si on a n'a pas de numéro d'enregistrement pour le vendeur,
        //   on ne peut pas générer de facture électronique en son nom.
        if ($this->seller_registration_id === null) {
            return false;
        }

        // - Si UBL n'est pas supporté dans le pays du vendeur, pas d'UBL.
        $invoiceFormats = $this->seller_country->getElectronicInvoiceFormats();
        return in_array(ElectronicInvoiceFormat::UBL, $invoiceFormats, true);
    }

    public function toUbl(): XmlInterface|null
    {
        if (!$this->supportsUbl()) {
            return null;
        }

        $i18n = new I18n($this->lang);

        $content = $this->generateUblXml($i18n);
        if ($content === null) {
            return null;
        }

        $name = $this->getUblName($i18n);
        return new Xml($name, $content);
    }

    private function generateUblXml(?I18n $i18n = null): string|null
    {
        $i18n ??= new I18n($this->lang);

        // - Si la facture n'est pas une facture électronique ou
        //   que c'est un brouillon, on ne va pas plus loin.
        if ($this->is_draft || !$this->is_electronic) {
            return null;
        }

        // - Si c'est une ancienne facture, il n'y a pas de e-invoice possible.
        if ($this->format < BillingFormat::V3->value) {
            return null;
        }

        // - Pas d'UBL pour une facture dont le dépôt échappe à Loxya, le
        //   portail qui l'attend ayant potentiellement ses propres normes.
        if ($this->has_external_reporting) {
            return null;
        }

        // - UBL est uniquement supporté pour les clients B2B.
        if ($this->buyer_type !== LegalEntityType::COMPANY->value) {
            return null;
        }

        // - Sans identifiant de routage, l'acheteur n'est pas joignable.
        if ($this->buyer_routing_identifier === null) {
            return null;
        }

        // - Si on a n'a pas de numéro d'enregistrement pour le vendeur,
        //   on ne peut pas générer de facture électronique en son nom.
        if ($this->seller_registration_id === null) {
            return null;
        }

        $sellerCountry = $this->seller_country;
        $sellerMainIdentifier = $sellerCountry->inferMainCompanyIdentifier($this->seller_registration_id);
        $sellerMainIdentifierRaw = preg_replace('/[.\s-]/', '', $sellerMainIdentifier);
        $sellerLegalType = $this->seller_legal_type !== null
            ? LegalTypeFactory::tryFrom($this->seller_legal_type)
            : null;

        $sellerFullIdentity = null;
        $sellerLegalDescription = null;
        if ($sellerLegalType !== null) {
            $sellerLegalTypeShort = $i18n->translate(
                sprintf('legals.legal-types.%s.short', $sellerLegalType->value),
                null,
                '',
            );
            if (!empty($sellerLegalTypeShort)) {
                $sellerLegalDescription = $sellerLegalTypeShort;
                if (
                    $sellerLegalType->canHaveShareCapital() &&
                    $this->seller_share_capital !== null &&
                    !$this->seller_share_capital->isZero()
                ) {
                    $formatter = new \NumberFormatter($i18n->getLocale(), \NumberFormatter::CURRENCY);
                    $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 0);
                    $formattedCapital = $formatter->formatCurrency(
                        $this->seller_share_capital->toFloat(),
                        $this->currency,
                    );
                    $sellerLegalDescription = $i18n->translate(
                        'legals.mentions.global.share-capital.short',
                        [$sellerLegalTypeShort, $formattedCapital],
                    );
                    $sellerFullIdentity = $i18n->translate(
                        'legals.mentions.global.share-capital.full',
                        [$this->seller_legal_name, $sellerLegalTypeShort, $formattedCapital],
                    );
                }
            }
        }

        // - Si UBL n'est pas supporté dans le pays du vendeur, on ne va pas plus loin.
        $invoiceFormats = $sellerCountry->getElectronicInvoiceFormats();
        if (!in_array(ElectronicInvoiceFormat::UBL, $invoiceFormats, true)) {
            return null;
        }

        $specification = $sellerCountry->getUblSpecification();
        if ($specification === null) {
            throw new \LogicException("Unexpected missing UBL specification.");
        }

        // - Type de facture.
        $type = match (true) {
            $this->is_prepayment &&
            $this->is_credit_note &&
            $specification->supportsPrepaymentCreditNoteTypeCode() => (
                !$this->buyer_is_public_entity
                    ? InvoiceType::PREPAYMENT_CREDIT_NOTE
                    : InvoiceType::CREDIT_NOTE
            ),
            $this->is_credit_note => (
                InvoiceType::CREDIT_NOTE
            ),
            $this->is_prepayment => (
                InvoiceType::PREPAYMENT_INVOICE
            ),
            default => InvoiceType::INVOICE,
        };

        // - Les factures d'acompte ne sont pas supportées pour les entités publiques (B2G).
        if (($this->is_prepayment || $this->is_prepayment_final) && $this->buyer_is_public_entity) {
            throw new \LogicException(sprintf(
                "Cannot generate XML for a prepayment invoice targeting a public entity (B2G) (#%d).",
                $this->id,
            ));
        }

        $document = $this->is_credit_note ? new Ubl\CreditNote() : new Ubl\Invoice();
        $document
            ->setCustomizationId($specification->value)
            ->setProfileId((
                $sellerCountry->inferBusinessProcessType($this)?->value
                    ?? 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0'
            ))
            ->setId($this->number)
            ->setInvoiceTypeCode((int) $type->value)
            ->setIssueDate($this->date->toDateTime())
            ->setDocumentCurrencyCode($this->currency);

        $invoicePeriod = null;
        if ($this->booking_period !== null) {
            $invoicePeriod = (new Ubl\InvoicePeriod())
                ->setStartDate($this->booking_period->getStartDate()->toDateTime())
                ->setEndDate($this->booking_period->getEndDate()?->toDateTime())
                ->setDescriptionCode((
                    !$this->is_vat_due_on_invoice ? null : (
                        (int) VatDueDateCode::INVOICE_DATE
                            ->getCode(ElectronicInvoiceFormat::UBL)
                    )
                ));
        } elseif ($this->is_vat_due_on_invoice) {
            $invoicePeriod = (new Ubl\InvoicePeriod())
                ->setDescriptionCode((
                    (int) VatDueDateCode::INVOICE_DATE
                        ->getCode(ElectronicInvoiceFormat::UBL)
                ));
        }
        $document->setInvoicePeriod($invoicePeriod);

        //
        // - Références & Mentions
        //

        /** @var list<array{string, string}> $mentions */
        $mentions = [];

        // - Note B2G pour les factures à destination d'entités publiques.
        if ($this->buyer_is_public_entity && $specification->supportsMultipleNotes()) {
            $mentions[] = [ZugferdTextSubjectCodeQualifiers::UNTDID_4451_ADN, 'B2G'];
        }

        $mentionsOverride = Config::get('invoices.mentions', []);
        foreach ($sellerCountry->getInvoiceLegalMentions() as $mention) {
            $mentionText = $mentionsOverride[$mention->value] ?? null;
            if (empty($mentionText)) {
                $mentionKey = vsprintf('legals.mentions.%s.%s', [
                    $sellerCountry->getCode(),
                    $mention->value,
                ]);

                $mentionText = match ($mention) {
                    LegalMention::SELLER_IDENTITY => $sellerFullIdentity,
                    LegalMention::TRADE_REGISTER => (
                        $this->seller_trade_registry_city === null ? null : (
                            $i18n->translate(
                                [
                                    sprintf('business-registration-id-full.%s', $sellerCountry->getCode()),
                                    'business-registration-id-full.generic',
                                ],
                                [$this->seller_trade_registry_city, $sellerMainIdentifier],
                                '',
                            ) ?: null
                        )
                    ),
                    LegalMention::VAT_DUE_ON_INVOICE => (
                        $this->is_vat_due_on_invoice
                            ? ($i18n->translate($mentionKey, null, '') ?: null)
                            : null
                    ),
                    LegalMention::NO_EARLY_PAYMENT_DISCOUNT,
                    LegalMention::LATE_PAYMENT_PENALTY,
                    LegalMention::LATE_PAYMENT_FEE => (
                        $i18n->translate($mentionKey, null, '') ?: null
                    ),
                    default => null,
                };
            }
            if ($mentionText !== null) {
                $mentions[] = [$mention->getSubjectCode(), Str::limit($mentionText, 1024)];
            }
        }

        // - Mentions spéciales.
        if ($this->special_mentions !== null) {
            $specialMention = mb_trim(str_replace(["\r\n", "\r", "\n"], ' ', $this->special_mentions));
            $mentions[] = [ZugferdTextSubjectCodeQualifiers::UNTDID_4451_ZZZ, Str::limit($specialMention, 1024)];
        }

        if ($specification->supportsMultipleNotes()) {
            foreach ($mentions as [$subjectCode, $mention]) {
                $document->addNote($mention, $subjectCode);
            }
        } elseif (!empty($mentions)) {
            $document->setNote(implode("\n", array_column($mentions, 1)));
        }

        // - Bon de commande.
        if ($this->order_number !== null) {
            $document->setOrderReference((
                (new Ubl\OrderReference())
                    ->setId($this->order_number)
            ));
        }

        // - Référence à la facture parente, si nécessaire.
        //   (une facture annulant un avoir référence cet avoir)
        $isCorrectionType = (
            $type === InvoiceType::CREDIT_NOTE ||
            $type === InvoiceType::PREPAYMENT_CREDIT_NOTE ||
            $type === InvoiceType::CORRECTION
        );
        if ($isCorrectionType || $this->is_cancellation) {
            $parentInvoice = $this->parent_invoice;
            if ($parentInvoice === null) {
                throw new \LogicException("Missing parent invoice for a correction invoice.");
            }

            $parentInvoiceType = match (true) {
                $parentInvoice->is_prepayment &&
                $parentInvoice->is_credit_note => (
                    InvoiceType::PREPAYMENT_CREDIT_NOTE
                ),
                $parentInvoice->is_credit_note => (
                    InvoiceType::CREDIT_NOTE
                ),
                $parentInvoice->is_prepayment => (
                    InvoiceType::PREPAYMENT_INVOICE
                ),
                default => InvoiceType::INVOICE,
            };

            $parentInvoiceReference = (new Ubl\InvoiceDocumentReference())
                ->setOriginalInvoiceId($parentInvoice->number)
                ->setIssueDate($parentInvoice->date->toDateTime());

            if ($specification->supportsBillingReferenceTypeCode()) {
                $parentInvoiceReference->setDocumentTypeCode((
                    (int) $parentInvoiceType->value
                ));
            }

            $document->addBillingReference((
                (new Ubl\BillingReference())
                    ->setInvoiceDocumentReference($parentInvoiceReference)
            ));
        }

        // - Références aux acomptes pour les factures de solde.
        if ($this->is_prepayment_final) {
            foreach ($this->prepaymentInvoices as $prepaymentInvoice) {
                $prepaymentInvoiceReference = (new Ubl\InvoiceDocumentReference())
                    ->setOriginalInvoiceId($prepaymentInvoice->number)
                    ->setIssueDate($prepaymentInvoice->date->toDateTime());

                if ($specification->supportsBillingReferenceTypeCode()) {
                    $prepaymentInvoiceReference->setDocumentTypeCode((
                        (int) InvoiceType::PREPAYMENT_INVOICE->value
                    ));
                }

                $document->addBillingReference((
                    (new Ubl\BillingReference())
                        ->setInvoiceDocumentReference($prepaymentInvoiceReference)
                ));
            }
        }

        // - Version lisible de la facture.
        $document->addAdditionalDocumentReference((
            (new Ubl\AdditionalDocumentReference())
                ->setId($this->number)
                ->setDocumentDescription($specification->getReadableAttachmentCode())
                ->setAttachment((
                    (new Ubl\Attachment())
                        ->setBase64Content(
                            base64_encode($this->generatePdf(withXml: false)->asBinaryString()),
                            $this->getPdfName($i18n),
                            'application/pdf',
                        )
                ))
        ));

        //
        // - Identification du vendeur
        //

        // - Numéro d'enregistrement du vendeur (e.g. SIREN en France)
        $sellerMainIdentifierScheme = $sellerCountry->getCompanyIdentifierScheme($sellerMainIdentifier);
        if ($sellerMainIdentifierScheme === null) {
            throw new \LogicException("Unable to retrieve the seller company identifier scheme.");
        }

        $seller = (new Ubl\Party())
            ->setLegalEntity((
                (new Ubl\LegalEntity())
                    ->setRegistrationName($this->seller_legal_name)
                    ->setCompanyId($sellerMainIdentifierRaw, $sellerMainIdentifierScheme->value)
                    ->setCompanyLegalForm($sellerLegalDescription)
            ))
            ->setPostalAddress((
                (new Ubl\Address())
                    ->setStreetName($this->seller_street)
                    ->setAdditionalStreetName($this->seller_additional_street)
                    ->setPostalZone($this->seller_postal_code)
                    ->setCityName($this->seller_locality)
                    ->setCountrySubentity($this->seller_administrative_area)
                    ->setCountry((
                        (new Ubl\Country())
                            ->setIdentificationCode($sellerCountry->getCode())
                    ))
            ))
            ->setContact((
                (new Ubl\Contact())
                    ->setElectronicMail($this->seller_email)
                    ->setTelephone($this->seller_phone)
            ));

        // - Identifiant secondaire si différent de l'identifiant principal.
        $sellerSecondaryIdentifierScheme = $sellerCountry->getCompanyIdentifierScheme($this->seller_registration_id);
        if (
            $sellerSecondaryIdentifierScheme !== null &&
            $sellerSecondaryIdentifierScheme !== $sellerMainIdentifierScheme
        ) {
            $sellerSecondaryIdentifierRaw = preg_replace('/[.\s-]/', '', $this->seller_registration_id);
            $seller->addPartyIdentification((
                (new Ubl\PartyIdentification())
                    ->setId($sellerSecondaryIdentifierRaw)
                    ->setSchemeId($sellerSecondaryIdentifierScheme->value)
            ));
        }

        // - Numéro de T.V.A. du vendeur.
        if ($this->global_tax_regime !== TaxRegime::OUT_OF_SCOPE->value) {
            if ($this->seller_vat_number !== null) {
                $sellerVatNumberRaw = preg_replace('/[.\s-]/', '', $this->seller_vat_number);
                $seller->setPartyTaxScheme((
                    (new Ubl\PartyTaxScheme())
                        ->setCompanyId($sellerVatNumberRaw)
                        ->setTaxScheme(((new Ubl\TaxScheme())->setId('VAT')))
                ));
            } else {
                $seller->setPartyTaxScheme((
                    (new Ubl\PartyTaxScheme())
                        ->setCompanyId($sellerMainIdentifierRaw)
                        ->setTaxScheme(((new Ubl\TaxScheme())->setId('LOC')))
                ));
            }
        }

        // - Identifiant de routage e-invoicing du vendeur.
        if ($this->seller_routing_identifier !== null) {
            $sellerRoutingMetadata = $sellerCountry->getInvoiceRoutingIdentifierMetadata(
                $this->seller_routing_identifier,
            );
            $seller->setEndpointId(
                $sellerRoutingMetadata['value'],
                $sellerRoutingMetadata['scheme']->value,
            );
        }

        $document->setAccountingSupplierParty((
            (new Ubl\AccountingParty())
                ->setParty($seller)
        ));

        //
        // - Identification de l'acheteur
        //

        $buyerCountry = $this->buyer_country;

        $buyerLegalEntity = (new Ubl\LegalEntity())
            ->setRegistrationName($this->buyer_legal_name);

        $buyer = (new Ubl\Party())
            ->setLegalEntity($buyerLegalEntity)
            ->setPostalAddress((
                (new Ubl\Address())
                    ->setStreetName($this->buyer_street)
                    ->setAdditionalStreetName($this->buyer_additional_street)
                    ->setPostalZone($this->buyer_postal_code)
                    ->setCityName($this->buyer_locality)
                    ->setCountrySubentity($this->buyer_administrative_area)
                    ->setCountry((
                        (new Ubl\Country())
                            ->setIdentificationCode($buyerCountry->getInheritedCode())
                    ))
            ))
            ->setContact((
                (new Ubl\Contact())
                    ->setName($this->buyer_full_name)
            ));

        // - Référence de l'acheteur (ou code service si entité publique).
        $buyerReference = (
            !$this->buyer_is_public_entity
                ? $this->buyer_reference
                : $this->buyer_service_code
        );
        if ($buyerReference !== null) {
            $document->setBuyerReference($buyerReference);
        }

        // - L'acheteur est identifié par son immatriculation là où elle est exigée,
        //   par son numéro de T.V.A. ou son pays et sa dénomination ailleurs.
        /** @var Ubl\PartyIdentification[] $buyerIdentifications */
        $buyerIdentifications = [];

        // - Si l'acheteur est dans le même pays, on ajoute son numéro d'immatriculation.
        if ($buyerCountry->isSame($sellerCountry, true)) {
            // - Numéro d'immatriculation principal.
            $buyerMainIdentifierScheme = null;
            if (!$this->buyer_is_unregistered) {
                $buyerMainIdentifier = $buyerCountry->inferMainCompanyIdentifier($this->buyer_registration_id);
                $buyerMainIdentifierScheme = $buyerCountry->getCompanyIdentifierScheme($buyerMainIdentifier);
                $buyerMainIdentifierRaw = preg_replace('/[.\s-]/', '', $buyerMainIdentifier);
                if ($buyerMainIdentifierScheme === null) {
                    throw new \LogicException("Unable to retrieve the buyer company identifier scheme.");
                }
                $buyerLegalEntity->setCompanyId($buyerMainIdentifierRaw, $buyerMainIdentifierScheme->value);
            }

            // - Identifiant secondaire si différent de l'identifiant principal.
            $buyerSecondaryIdentifierScheme = $this->buyer_registration_id !== null
                ? $buyerCountry->getCompanyIdentifierScheme($this->buyer_registration_id)
                : null;
            if (
                $buyerMainIdentifierScheme !== null &&
                $buyerSecondaryIdentifierScheme !== null &&
                $buyerSecondaryIdentifierScheme !== $buyerMainIdentifierScheme
            ) {
                $buyerSecondaryIdentifierRaw = preg_replace('/[.\s-]/', '', $this->buyer_registration_id);
                $buyerIdentifications[] = (new Ubl\PartyIdentification())
                    ->setId($buyerSecondaryIdentifierRaw)
                    ->setSchemeId($buyerSecondaryIdentifierScheme->value);
            }
        } else {
            // - Sinon, on récupère l'éventuel manière d'identifier ce client étranger.
            $foreignIdentifier = $sellerCountry->inferForeignBuyerIdentifier($this);
            if ($foreignIdentifier !== null) {
                $buyerLegalEntity->setCompanyId(
                    $foreignIdentifier['value'],
                    $foreignIdentifier['scheme'],
                );
            }
        }

        // - Si la specification n'autorise qu'un identifiant par partie, on ne
        //   garde que le premier (priorité au code routage des entités publiques).
        if (!$specification->supportsMultiplePartyIdentification()) {
            $buyerIdentifications = array_slice($buyerIdentifications, 0, 1);
        }
        $buyer->setPartyIdentifications($buyerIdentifications);

        // - Si l'acheteur est dans la même zone T.V.A., on ajoute son numéro s'il existe.
        if (
            $this->global_tax_regime !== TaxRegime::OUT_OF_SCOPE->value &&
            $this->buyer_vat_number !== null &&
            $sellerCountry->isSameVatArea($buyerCountry)
        ) {
            $buyerRawVatNumber = preg_replace('/[.\s-]/', '', $this->buyer_vat_number);
            $buyer->setPartyTaxScheme((
                (new Ubl\PartyTaxScheme())
                    ->setCompanyId($buyerRawVatNumber)
                    ->setTaxScheme(((new Ubl\TaxScheme())->setId('VAT')))
            ));
        }

        // - Identifiant de routage e-invoicing de l'acheteur.
        if ($this->buyer_routing_identifier !== null) {
            $buyerRoutingMetadata = $buyerCountry->getInvoiceRoutingIdentifierMetadata(
                $this->buyer_routing_identifier,
            );
            $buyer->setEndpointId(
                $buyerRoutingMetadata['value'],
                $buyerRoutingMetadata['scheme']->value,
            );
        }

        $document->setAccountingCustomerParty((
            (new Ubl\AccountingParty())
                ->setParty($buyer)
        ));

        //
        // - Livraison
        //

        $delivery = (new Ubl\Delivery())
            ->setDeliveryParty((
                (new Ubl\Party())
                    ->setName($this->buyer_legal_name)
            ))
            ->setDeliveryLocation((
                (new Ubl\Address())
                    ->setStreetName($this->buyer_street)
                    ->setAdditionalStreetName($this->buyer_additional_street)
                    ->setPostalZone($this->buyer_postal_code)
                    ->setCityName($this->buyer_locality)
                    ->setCountrySubentity($this->buyer_administrative_area)
                    ->setCountry((
                        (new Ubl\Country())
                            ->setIdentificationCode($buyerCountry->getInheritedCode())
                    ))
            ));

        if ($this->booking_period === null) {
            $delivery->setActualDeliveryDate($this->date->toDateTime());
        }

        $document->setDelivery($delivery);

        //
        // - Lignes de facture
        //

        $lines = [];
        $lineIndex = 0;

        $getExemptionData = static function (
            string $taxRegime,
            array|string|null $taxExemptionCodes,
            array|string|null $taxExemptionReasons = null,
        ) use ($i18n) {
            $taxRegime = TaxRegime::from($taxRegime);
            if ($taxRegime === TaxRegime::STANDARD) {
                return ['code' => null, 'reason' => null];
            }

            // - Codes d'exemption.
            $taxExemptionCodes = array_map(
                VatExemptionCodeFactory::from(...),
                (array) ($taxExemptionCodes ?? []),
            );
            if (empty($taxExemptionCodes)) {
                $taxExemptionCodes = with(
                    $taxRegime->getDefaultExemptionCode(),
                    static fn ($regime) => $regime !== null ? [$regime] : [],
                );
            }

            // - Raisons (textuelle) d'exemption.
            $taxExemptionReasons ??= [];
            if (!empty($taxExemptionCodes) && empty($taxExemptionReasons)) {
                $taxExemptionReasons = array_filter(array_map(
                    static fn ($code) => (
                        $i18n->translate(
                            sprintf('legals.vat-exemptions.%s.mention', $code->value),
                            null,
                            '',
                        )
                    ),
                    $taxExemptionCodes,
                ));
            }

            // - Il ne peut pas y avoir plusieurs codes d'exemptions, s'il y en a
            //   qu'un seul, on l'utilise, sinon, on ne le passe pas et ce sera
            //   une raison textuelle.
            $taxExemptionCode = count($taxExemptionCodes) === 1
                ? current($taxExemptionCodes)
                : null;

            // - Si c'est un code custom, il n'y a pas de véritable code.
            if ($taxExemptionCode?->isCustom()) {
                $taxExemptionCode = null;
            }
            $taxExemptionCode ??= $taxRegime->getDefaultExemptionCode();

            // - S'il n'y a pas de raison à une exemption, on utilise un message de base.
            if (
                $taxRegime === TaxRegime::EXEMPTED &&
                $taxExemptionCode === null &&
                empty($taxExemptionReasons)
            ) {
                $taxExemptionReasons = [$i18n->translate('exempted')];
            }

            return [
                'code' => $taxExemptionCode?->value,
                'reason' => (
                    !empty($taxExemptionReasons)
                        ? Str::limit(implode('; ', $taxExemptionReasons), 1024)
                        : null
                ),
            ];
        };

        $globalTaxRegime = $this->global_tax_regime;
        $globalTaxExemptionData = $globalTaxRegime === null ? null : (
            $getExemptionData(
                $globalTaxRegime,
                $this->global_tax_exemption_code,
                $this->global_tax_exemption_reason,
            )
        );

        /** @return array{ regime: string, percent: float, reason: string|null, code: string|null } */
        $getPositionTaxData = static function (
            string|null $taxRegime,
            string|null $taxExemptionCode,
            array|null $taxes,
        ) use (
            $globalTaxRegime,
            $globalTaxExemptionData,
            $getExemptionData,
        ) {
            // - Régime fiscal global: Les lignes héritent du régime de la facture.
            if ($globalTaxRegime !== null) {
                if ($taxes !== null) {
                    throw new \LogicException("Line taxes should be `null` when a global tax regime is applied.");
                }

                return [
                    'regime' => $globalTaxRegime,
                    'percent' => $globalTaxRegime !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                    'reason' => $globalTaxExemptionData['reason'],
                    'code' => $globalTaxExemptionData['code'],
                ];
            }

            if ($taxRegime === null) {
                throw new \LogicException(
                    "Line tax regime should always be defined where " .
                    "there is no global tax regime applied.",
                );
            }

            if ($taxRegime === TaxRegime::STANDARD->value) {
                if (count($taxes) > 1) {
                    throw new \LogicException("Only one tax per line is allowed.");
                }

                // - Si pas de taxe pour la ligne, on part du principe qu'elle
                //   est exemptée sans raison spécifique.
                if (empty($taxes)) {
                    $exemptionData = $getExemptionData(TaxRegime::EXEMPTED->value, null);
                    return [
                        'regime' => TaxRegime::EXEMPTED->value,
                        'percent' => 0,
                        'reason' => $exemptionData['reason'],
                        'code' => $exemptionData['code'],
                    ];
                }

                /** @var TaxDataStandard $tax */
                $tax = current($taxes);
                return [
                    'regime' => (
                        !$tax['value']->isZero()
                            ? TaxRegime::STANDARD->value
                            : TaxRegime::ZERO_RATED->value
                    ),
                    'percent' => $tax['value']->toFloat(),
                    'reason' => null,
                    'code' => null,
                ];
            }

            // - Exempté, auto-liquidation, etc.
            $taxExemptionData = $getExemptionData($taxRegime, $taxExemptionCode);
            return [
                'regime' => $taxRegime,
                'percent' => $taxRegime !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                'reason' => $taxExemptionData['reason'],
                'code' => $taxExemptionData['code'],
            ];
        };

        $showDescriptions = Setting::getWithKey('invoices.showDescriptions');
        $showReplacementPrices = Setting::getWithKey('invoices.showReplacementPrices');
        foreach ($this->materials as $material) {
            if ($material->is_hidden_on_bill) {
                $isFree = (
                    $material->unit_price->isZero() &&
                    $material->total_without_taxes->isZero()
                );
                if ($isFree) {
                    continue;
                }
            }

            // - Produit de la ligne.
            $lineItem = (new Ubl\Item())
                ->setName($material->name)
                ->setDescription((
                    $showDescriptions && $material->description !== null
                        ? Str::limit($material->description, 1024)
                        : null
                ))
                ->setSellersItemIdentification($material->reference);

            /** @var Ubl\AdditionalItemProperty[] $lineProperties */
            $lineProperties = [];

            // - Prix de remplacement.
            if ($showReplacementPrices && $material->unit_replacement_price !== null) {
                $lineProperties[] = (new Ubl\AdditionalItemProperty())
                    ->setName(sprintf(
                        '%s (%s)',
                        $i18n->translate('unit-replacement-value'),
                        strtoupper($this->currency),
                    ))
                    ->setValue((string) $material->unit_replacement_price);
            }
            if (!empty($lineProperties)) {
                $lineItem->setAdditionalItemProperties($lineProperties);
            }

            // - Taxes sur la ligne.
            $tax = $getPositionTaxData(
                $material->tax_regime,
                $material->tax_exemption_code,
                $material->taxes,
            );
            $lineTax = (new Ubl\ClassifiedTaxCategory())
                ->setTaxScheme((
                    (new Ubl\TaxScheme())
                        ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                ))
                ->setId($tax['regime'])
                ->setPercent($tax['percent']);
            if ($specification->supportsLineExemptionReason()) {
                $lineTax
                    ->setTaxExemptionReasonCode($tax['code'])
                    ->setTaxExemptionReason($tax['reason']);
            }
            $lineItem->setClassifiedTaxCategory($lineTax);

            $line = ($this->is_credit_note ? new Ubl\CreditNoteLine() : new Ubl\InvoiceLine())
                ->setId((string) ++$lineIndex)
                ->setItem($lineItem)
                ->setPrice((
                    (new Ubl\Price())
                        ->setPriceAmount($material->unit_price_period->toFloat())
                ))
                ->setUnitCode(Ubl\UnitCode::UNIT)
                ->setInvoicedQuantity($material->quantity)
                ->setLineExtensionAmount($material->total_without_taxes->toFloat());

            // - Remise sur la ligne.
            if ($material->has_discount) {
                $lineDiscount = (new Ubl\AllowanceCharge())
                    ->setChargeIndicator(false)
                    ->setBaseAmount($material->total_without_discount->toFloat())
                    ->setMultiplierFactorNumeric($material->discount_rate->toFloat())
                    ->setAllowanceChargeReasonCode(ZugferdAllowanceCodes::DISCOUNT)
                    ->setAmount($material->total_discount->toFloat())
                ;
                $line->setAllowanceCharges([$lineDiscount]);
            }

            $lines[] = $line;
        }

        foreach ($this->extras as $extra) {
            $isNegativeLine = $extra->unit_price->isLessThan(0);
            if ($isNegativeLine && $extra->has_discount) {
                throw new \LogicException(sprintf(
                    "Cannot generate the #%d invoice XML: Negative extra cannot have discount.",
                    $this->id,
                ));
            }

            // - Taxes sur la ligne.
            $tax = $getPositionTaxData(
                $extra->tax_regime,
                $extra->tax_exemption_code,
                $extra->taxes,
            );
            $lineTax = (new Ubl\ClassifiedTaxCategory())
                ->setTaxScheme((
                    (new Ubl\TaxScheme())
                        ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                ))
                ->setId($tax['regime'])
                ->setPercent($tax['percent']);

            if ($specification->supportsLineExemptionReason()) {
                $lineTax
                    ->setTaxExemptionReasonCode($tax['code'])
                    ->setTaxExemptionReason($tax['reason']);
            }

            $line = ($this->is_credit_note ? new Ubl\CreditNoteLine() : new Ubl\InvoiceLine())
                ->setId((string) ++$lineIndex)
                ->setItem((
                    (new Ubl\Item())
                        ->setName($extra->description)
                        ->setClassifiedTaxCategory($lineTax)
                ))
                ->setPrice((
                    (new Ubl\Price())
                        ->setPriceAmount($extra->unit_price->abs()->toFloat())
                ))
                ->setUnitCode(Ubl\UnitCode::UNIT)
                ->setInvoicedQuantity($isNegativeLine ? -$extra->quantity : $extra->quantity)
                ->setLineExtensionAmount($extra->total_without_taxes->toFloat());

            // - Remise sur la ligne.
            if ($extra->has_discount) {
                $lineDiscount = (new Ubl\AllowanceCharge())
                    ->setChargeIndicator(false)
                    ->setBaseAmount($extra->total_without_discount->toFloat())
                    ->setMultiplierFactorNumeric($extra->discount_rate->toFloat())
                    ->setAllowanceChargeReasonCode(ZugferdAllowanceCodes::DISCOUNT)
                    ->setAmount($extra->total_discount->toFloat())
                ;
                $line->setAllowanceCharges([$lineDiscount]);
            }

            $lines[] = $line;
        }

        //
        // - Lignes de reprise d'acompte.
        //

        $prepaymentTotal = Decimal::zero()->toScale(2);
        if ($this->prepaymentInvoices->isNotEmpty()) {
            $dateFormatter = new \IntlDateFormatter(
                $i18n->getLocale(),
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::NONE,
                $this->date->getTimezone(),
                \IntlDateFormatter::GREGORIAN,
            );

            foreach ($this->prepaymentInvoices as $index => $prepaymentInvoice) {
                $isValidPrepaymentInvoice = (
                    $prepaymentInvoice->materials->isEmpty() &&
                    $prepaymentInvoice->global_discount_rate->isZero() &&
                    $prepaymentInvoice->extras->every(static fn ($line) => (
                        $line->total_without_taxes->isEqualTo($line->unit_price) &&
                        $line->discount_rate->isZero()
                    ))
                );
                if (!$isValidPrepaymentInvoice) {
                    throw new \LogicException(sprintf(
                        'The prepayment #%d invoice contains invalid data.',
                        $prepaymentInvoice->id,
                    ));
                }

                foreach ($prepaymentInvoice->extras as $prepaymentLineIndex => $prepaymentLine) {
                    $isNegativeLine = $prepaymentLine->total_without_taxes->isNegative();

                    // - Taxes sur la ligne.
                    $tax = $getPositionTaxData(
                        $prepaymentLine->tax_regime,
                        $prepaymentLine->tax_exemption_code,
                        $prepaymentLine->taxes,
                    );
                    $lineTax = (new Ubl\ClassifiedTaxCategory())
                        ->setTaxScheme((
                            (new Ubl\TaxScheme())
                                ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                        ))
                        ->setId($tax['regime'])
                        ->setPercent($tax['percent']);

                    if ($specification->supportsLineExemptionReason()) {
                        $lineTax
                            ->setTaxExemptionReasonCode($tax['code'])
                            ->setTaxExemptionReason($tax['reason']);
                    }

                    $line = ($this->is_credit_note ? new Ubl\CreditNoteLine() : new Ubl\InvoiceLine())
                        ->setId((string) ++$lineIndex)
                        ->setItem((
                            (new Ubl\Item())
                                ->setName((
                                    $i18n->translate('prepayment-reprise-line.details', [
                                        'index' => $index + 1,
                                        'number' => $prepaymentInvoice->number,
                                        'date' => $dateFormatter->format($prepaymentInvoice->date),
                                    ])
                                ))
                                ->setClassifiedTaxCategory($lineTax)
                        ))
                        ->setPrice((
                            (new Ubl\Price())
                                ->setPriceAmount($prepaymentLine->total_without_taxes->abs()->toFloat())
                        ))
                        ->setUnitCode(Ubl\UnitCode::UNIT)
                        ->setInvoicedQuantity($isNegativeLine ? 1 : -1)
                        ->setLineExtensionAmount($prepaymentLine->total_without_taxes->negated()->toFloat());

                    // - Référence à la facture d'acompte.
                    if ($specification->supportsLineLevelBillingReferences()) {
                        $prepaymentLineReference = (new Ubl\InvoiceDocumentReference())
                            ->setOriginalInvoiceId($prepaymentInvoice->number)
                            ->setIssueDate($prepaymentInvoice->date->toDateTime());

                        if ($specification->supportsBillingReferenceTypeCode()) {
                            $prepaymentLineReference->setDocumentTypeCode((
                                (int) InvoiceType::PREPAYMENT_INVOICE->value
                            ));
                        }

                        $line->setBillingReference((
                            (new Ubl\BillingReference())
                                ->setInvoiceDocumentReference($prepaymentLineReference)
                                ->setLineId((string) ($prepaymentLineIndex + 1))
                        ));
                    }

                    $lines[] = $line;
                }

                $prepaymentTotal = $prepaymentTotal->plus($prepaymentInvoice->total_without_taxes);
            }
        }

        if (empty($lines)) {
            throw new \LogicException(sprintf(
                "Cannot generate the #%d invoice XML: No billable line items.",
                $this->id,
            ));
        }

        if ($this->is_credit_note) {
            /** @var Ubl\CreditNote $document */
            $document->setCreditNoteLines($lines);
        } else {
            /** @var Ubl\Invoice $document */
            $document->setInvoiceLines($lines);
        }

        //
        // - Remise globale
        //

        if (!$this->total_global_discount->isZero()) {
            $globalDiscounts = [];
            $discountBreakdown = $this->global_discount_breakdown;
            foreach ($discountBreakdown as $discount) {
                if ($discount['value']->isZero()) {
                    continue;
                }

                if ($discount['tax']['type'] === TaxRegime::STANDARD->value) {
                    $tax = [
                        'regime' => (
                            !$discount['tax']['value']->isZero()
                                ? TaxRegime::STANDARD->value
                                : TaxRegime::ZERO_RATED->value
                        ),
                        'percent' => $discount['tax']['value']->toFloat(),
                        'reason' => null,
                        'code' => null,
                    ];
                } else {
                    $tax = [
                        'regime' => $discount['tax']['type'],
                        'percent' => $discount['tax']['type'] !== TaxRegime::OUT_OF_SCOPE->value ? 0 : null,
                        ...$getExemptionData($discount['tax']['type'], $discount['tax']['reason'] ?? null),
                    ];
                }

                $discountTax = (new Ubl\TaxCategory())
                    ->setTaxScheme((
                        (new Ubl\TaxScheme())
                            ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                    ))
                    ->setId($tax['regime'])
                    ->setPercent($tax['percent']);

                if ($specification->supportsLineExemptionReason()) {
                    $discountTax
                        ->setTaxExemptionReasonCode($tax['code'])
                        ->setTaxExemptionReason($tax['reason']);
                }

                $globalDiscounts[] = (new Ubl\AllowanceCharge())
                    ->setChargeIndicator(false)
                    ->setAllowanceChargeReasonCode(ZugferdAllowanceCodes::DISCOUNT)
                    ->setMultiplierFactorNumeric($this->global_discount_rate->toFloat())
                    ->setBaseAmount($discount['base']->toFloat())
                    ->setTaxCategory($discountTax)
                    ->setAmount($discount['value']->toFloat());
            }
            if (!empty($globalDiscounts)) {
                $document->setAllowanceCharges($globalDiscounts);
            }
        }

        //
        // - Taxes au niveau du document
        //

        $taxSubTotals = [];
        $totalTaxesAmount = Decimal::zero()->toScale(2);
        if ($globalTaxRegime !== null) {
            $taxSubTotals[] = (new Ubl\TaxSubTotal())
                ->setTaxCategory((
                    (new Ubl\TaxCategory())
                        ->setTaxScheme((
                            (new Ubl\TaxScheme())
                                ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                        ))
                        ->setId($this->global_tax_regime)
                        ->setPercent(0)
                        ->setTaxExemptionReasonCode($globalTaxExemptionData['code'])
                        ->setTaxExemptionReason($globalTaxExemptionData['reason'])
                ))
                ->setTaxableAmount($this->total_without_taxes->toFloat())
                ->setTaxAmount(0);
        } else {
            if (empty($this->total_taxes)) {
                throw new \LogicException(sprintf(
                    "Cannot generate the #%d invoice XML: Missing taxes.",
                    $this->id,
                ));
            }

            foreach ($this->total_taxes as $tax) {
                if ($tax['type'] === TaxRegime::STANDARD->value) {
                    $tax = [
                        'regime' => (
                            !$tax['value']->isZero()
                                ? TaxRegime::STANDARD->value
                                : TaxRegime::ZERO_RATED->value
                        ),
                        'base' => $tax['base']->toFloat(),
                        'percent' => $tax['value']->toFloat(),
                        'total' => $tax['total']->toFloat(),
                        'reason' => null,
                        'code' => null,
                    ];
                } else {
                    $tax = [
                        'regime' => $tax['type'],
                        'base' => $tax['base']->toFloat(),
                        'percent' => 0,
                        'total' => 0,
                        ...$getExemptionData($tax['type'], $tax['reason']),
                    ];
                }

                $taxSubTotals[] = (new Ubl\TaxSubTotal())
                    ->setTaxCategory((
                        (new Ubl\TaxCategory())
                            ->setTaxScheme((
                                (new Ubl\TaxScheme())
                                    ->setId(ZugferdVatTypeCodes::VALUE_ADDED_TAX)
                            ))
                            ->setId($tax['regime'])
                            ->setPercent($tax['percent'])
                            ->setTaxExemptionReasonCode($tax['code'])
                            ->setTaxExemptionReason($tax['reason'])
                    ))
                    ->setTaxableAmount($tax['base'])
                    ->setTaxAmount($tax['total']);

                $totalTaxesAmount = $totalTaxesAmount->plus($tax['total']);
            }
        }

        $document->setTaxTotal((
            (new Ubl\TaxTotal())
                ->setTaxAmount($totalTaxesAmount->toFloat())
                ->setTaxSubTotals($taxSubTotals)
        ));

        //
        // - Totaux
        //

        $linesTotal = $this->total_without_global_discount
            ->minus($prepaymentTotal);

        $allowancesTotal = $this->total_global_discount;

        $document->setLegalMonetaryTotal((
            (new Ubl\LegalMonetaryTotal())
                ->setLineExtensionAmount($linesTotal->toFloat())
                ->setTaxExclusiveAmount($this->total_without_taxes->toFloat())
                ->setAllowanceTotalAmount($allowancesTotal->toFloat())
                ->setChargeTotalAmount(0)
                ->setTaxInclusiveAmount($this->total_with_taxes->toFloat())
                ->setPayableAmount($this->total_with_taxes->toFloat())
        ));

        //
        // - Conditions de paiement
        //

        if ($this->total_with_taxes->isGreaterThan(0)) {
            $dueDate = $this->due_date !== null
                ? CarbonImmutable::parse($this->due_date)
                : null;

            if ($dueDate === null) {
                $paymentTermDays = $this->due_delay
                    ?? Config::get('invoices.paymentTermDays');

                $document->setPaymentTerms((
                    (new Ubl\PaymentTerms())->setNote(Str::limit(
                        (
                            ($paymentTermDays ?? 0) > 0
                                ? $i18n->plural('payment-terms.with-delay', $paymentTermDays)
                                : $i18n->translate('payment-terms.immediately')
                        ),
                        1024,
                    ))
                ));
            } else {
                $document->setDueDate($dueDate->toDateTime());
            }

            // - Moyens de paiement.
            $paymentMeans = [];
            $rawPaymentMethods = Config::get('invoices.paymentMethods');
            if (!$this->is_credit_note && !$this->is_internal && is_array($rawPaymentMethods)) {
                foreach (PaymentMethod::cases() as $method) {
                    $methodConfig = $rawPaymentMethods[$method->value] ?? null;
                    if ($methodConfig === null || $methodConfig === false) {
                        continue;
                    }

                    if ($method === PaymentMethod::TRANSFER) {
                        if (is_array($methodConfig) && !empty($methodConfig['iban'])) {
                            $paymentMeans[] = (new Ubl\PaymentMeans())
                                ->setPaymentMeansCode($method->getCode())
                                ->setPayeeFinancialAccount((
                                    (new Ubl\PayeeFinancialAccount())
                                        ->setId($methodConfig['iban'])
                                        ->setName($methodConfig['holder'] ?? $this->seller_legal_name)
                                        ->setFinancialInstitutionBranch($methodConfig['bic'] === null ? null : (
                                            (new Ubl\FinancialInstitutionBranch())
                                                ->setId($methodConfig['bic'])
                                        ))
                                ));
                        }
                    } else {
                        $paymentMeans[] = (new Ubl\PaymentMeans())
                            ->setPaymentMeansCode($method->getCode());
                    }

                    // TODO: À supprimer lorsque plus d'un moyen de paiement sera
                    //       supporté par la norme (cf. UBL-SR-47).
                    break;
                }
            }
            if (!empty($paymentMeans)) {
                $document->setPaymentMeans($paymentMeans);
            }
        }

        $generator = new Ubl\Generator();
        return $this->is_credit_note
            ? $generator->creditNote($document, $this->currency)
            : $generator->invoice($document, $this->currency);
    }

    private function getUblName(?I18n $i18n = null): string
    {
        $i18n ??= new I18n($this->lang);

        return sprintf('%s.xml', Str::slugify(implode('-', array_filter([
            $i18n->translate($this->is_credit_note ? 'credit-note' : 'invoice'),
            $this->seller_legal_name,
            $this->number,
            (
                $this->buyer_type === LegalEntityType::COMPANY->value
                    ? $this->buyer_legal_name
                    : $this->buyer_full_name
            ),
        ]))));
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'uuid',
        'format',
        'status',
        'number',
        'order_number',
        'date',
        'due_date',
        'due_delay',
        'seller_legal_name',
        'seller_registration_id',
        'seller_vat_number',
        'seller_routing_identifier',
        'seller_legal_type',
        'seller_share_capital',
        'seller_activity_code',
        'seller_trade_registry_city',
        'seller_street',
        'seller_additional_street',
        'seller_postal_code',
        'seller_administrative_area',
        'seller_locality',
        'seller_country',
        'seller_email',
        'seller_phone',
        'buyer_type',
        'buyer_reference',
        'buyer_legal_name',
        'buyer_is_public_entity',
        'buyer_is_association',
        'buyer_is_unregistered',
        'buyer_registration_id',
        'buyer_association_identifier',
        'buyer_vat_number',
        'buyer_service_code',
        'buyer_routing_identifier',
        'buyer_first_name',
        'buyer_last_name',
        'buyer_street',
        'buyer_additional_street',
        'buyer_postal_code',
        'buyer_administrative_area',
        'buyer_locality',
        'buyer_country',
        'buyer_email',
        'buyer_phone',
        'booking_title',
        'booking_period',
        'booking_reference',
        'booking_start_date',
        'booking_end_date',
        'booking_is_full_days',
        'is_electronic',
        'has_reporting',
        'is_manually_delivered',
        'is_manually_handled',
        'is_prepayment',
        'is_credit_note',
        'is_internal',
        'is_vat_due_on_invoice',
        'global_discount_rate',
        'global_discount_breakdown',
        'total_without_global_discount',
        'total_global_discount',
        'total_without_taxes',
        'global_tax_regime',
        'global_tax_exemption_code',
        'global_tax_exemption_reason',
        'global_tax_breakdown',
        'total_taxes',
        'total_with_taxes',
        'total_replacement',
        'special_mentions',
        'currency',
        'lang',
        'metadata',
    ];

    protected function setStatusAttribute(mixed $value): void
    {
        $value = $value instanceof InvoiceStatus ? $value->value : $value;
        $this->attributes['status'] = $value;
    }

    protected function setSellerRegistrationIdAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['seller_registration_id'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['seller_registration_id'] = null;
            return;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($sellerCountry === null) {
            $this->attributes['seller_registration_id'] = $rawValue;
            return;
        }

        $this->attributes['seller_registration_id'] = (
            $sellerCountry->isValidCompanyIdentifier($rawValue)
                ? $sellerCountry->normalizeCompanyIdentifier($rawValue)
                : $rawValue
        );
    }

    protected function setSellerVatNumberAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['seller_vat_number'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['seller_vat_number'] = null;
            return;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($sellerCountry === null) {
            $this->attributes['seller_vat_number'] = $rawValue;
            return;
        }

        $this->attributes['seller_vat_number'] = (
            $sellerCountry->isValidVatNumber($rawValue)
                ? $sellerCountry->normalizeVatNumber($rawValue)
                : $rawValue
        );
    }

    protected function setSellerRoutingIdentifierAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['seller_routing_identifier'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['seller_routing_identifier'] = null;
            return;
        }

        $rawSellerCountryCode = $this->getAttributeFromArray('seller_country');
        $sellerCountry = V::countryCode()->validate($rawSellerCountryCode)
            ? new Country($rawSellerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($sellerCountry === null) {
            $this->attributes['seller_routing_identifier'] = $rawValue;
            return;
        }

        $this->attributes['seller_routing_identifier'] = (
            $sellerCountry->isValidInvoiceRoutingIdentifier($rawValue)
                ? $sellerCountry->normalizeInvoiceRoutingIdentifier($rawValue)
                : $rawValue
        );
    }

    protected function setSellerCountryAttribute(mixed $rawValue): void
    {
        $this->attributes['seller_country'] = $rawValue instanceof Country
            ? $rawValue->getCode()
            : $rawValue;

        $country = null;
        if (V::countryCode()->validate($rawValue) || $rawValue instanceof Country) {
            $country = !($rawValue instanceof Country)
                ? new Country($rawValue)
                : $rawValue;
        }

        // - Si le pays n'est pas valide, on ne va pas plus loin.
        if ($country === null) {
            return;
        }

        // - Numéro d'enregistrement de l'entreprise (le cas échéant)
        $rawSellerRegistrationId = $this->getAttributeFromArray('seller_registration_id');
        if ($rawSellerRegistrationId !== null) {
            $this->attributes['seller_registration_id'] = (
                $country->isValidCompanyIdentifier($rawSellerRegistrationId)
                    ? $country->normalizeCompanyIdentifier($rawSellerRegistrationId)
                    : $rawSellerRegistrationId
            );
        }

        // - Numéro de T.V.A. de l'entreprise (le cas échéant)
        $rawSellerVatNumber = $this->getAttributeFromArray('seller_vat_number');
        if ($rawSellerVatNumber !== null) {
            $this->attributes['seller_vat_number'] = (
                $country->isValidVatNumber($rawSellerVatNumber)
                    ? $country->normalizeVatNumber($rawSellerVatNumber)
                    : $rawSellerVatNumber
            );
        }
    }

    protected function setBuyerTypeAttribute(mixed $type): void
    {
        $this->attributes['buyer_type'] = $type;

        if ($type === LegalEntityType::INDIVIDUAL->value && $this->exists) {
            if (!$this->isDirty('buyer_legal_name')) {
                $this->buyer_legal_name = null;
            }
            if (!$this->isDirty('buyer_is_public_entity')) {
                $this->buyer_is_public_entity = false;
            }
            if (!$this->isDirty('buyer_is_association')) {
                $this->buyer_is_association = false;
            }
            if (!$this->isDirty('buyer_is_unregistered')) {
                $this->buyer_is_unregistered = false;
            }
            if (!$this->isDirty('buyer_registration_id')) {
                $this->buyer_registration_id = null;
            }
            if (!$this->isDirty('buyer_association_identifier')) {
                $this->buyer_association_identifier = null;
            }
            if (!$this->isDirty('buyer_vat_number')) {
                $this->buyer_vat_number = null;
            }
        }
    }

    protected function setBuyerIsPublicEntityAttribute(mixed $value): void
    {
        $value = (bool) $value;
        $this->attributes['buyer_is_public_entity'] = $value;

        // - Le code de service ne concerne que les entités publiques.
        if (!$value && !$this->isDirty('buyer_service_code')) {
            $this->attributes['buyer_service_code'] = null;
        }
    }

    protected function setBuyerIsAssociationAttribute(mixed $value): void
    {
        $value = (bool) $value;
        $this->attributes['buyer_is_association'] = $value;

        // - L'identifiant d'association ne concerne que les associations.
        if (!$value && !$this->isDirty('buyer_association_identifier')) {
            $this->attributes['buyer_association_identifier'] = null;
        }
    }

    protected function setBuyerIsUnregisteredAttribute(mixed $value): void
    {
        $value = (bool) $value;
        $this->attributes['buyer_is_unregistered'] = $value;

        // - Une entité sans immatriculation n'a ni numéro d'immatriculation,
        //   ni numéro de T.V.A., ni identifiant de routage de facturation.
        if ($value) {
            if (!$this->isDirty('buyer_registration_id')) {
                $this->attributes['buyer_registration_id'] = null;
            }
            if (!$this->isDirty('buyer_vat_number')) {
                $this->attributes['buyer_vat_number'] = null;
            }
            if (!$this->isDirty('buyer_routing_identifier')) {
                $this->attributes['buyer_routing_identifier'] = null;
            }
        }
    }

    protected function setBuyerRegistrationIdAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['buyer_registration_id'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['buyer_registration_id'] = null;
            return;
        }

        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $country = V::countryCode()->validate($rawBuyerCountryCode)
            ? new Country($rawBuyerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($country === null) {
            $this->attributes['buyer_registration_id'] = $rawValue;
            return;
        }

        $this->attributes['buyer_registration_id'] = (
            $country->isValidCompanyIdentifier($rawValue)
                ? $country->normalizeCompanyIdentifier($rawValue)
                : $rawValue
        );
    }

    protected function setBuyerAssociationIdentifierAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['buyer_association_identifier'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['buyer_association_identifier'] = null;
            return;
        }

        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $country = V::countryCode()->validate($rawBuyerCountryCode)
            ? new Country($rawBuyerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($country === null) {
            $this->attributes['buyer_association_identifier'] = $rawValue;
            return;
        }

        $this->attributes['buyer_association_identifier'] = (
            $country->isValidAssociationIdentifier($rawValue)
                ? $country->normalizeAssociationIdentifier($rawValue)
                : $rawValue
        );
    }

    protected function setBuyerVatNumberAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['buyer_vat_number'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['buyer_vat_number'] = null;
            return;
        }

        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $buyerCountry = V::countryCode()->validate($rawBuyerCountryCode)
            ? new Country($rawBuyerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($buyerCountry === null) {
            $this->attributes['buyer_vat_number'] = $rawValue;
            return;
        }

        $this->attributes['buyer_vat_number'] = (
            $buyerCountry->isValidVatNumber($rawValue)
                ? $buyerCountry->normalizeVatNumber($rawValue)
                : $rawValue
        );
    }

    protected function setBuyerRoutingIdentifierAttribute(mixed $rawValue): void
    {
        // - Si ce n'est pas une chaîne (`null` ou valeur invalide) => On ne va pas plus loin.
        if (!is_string($rawValue)) {
            $this->attributes['buyer_routing_identifier'] = $rawValue;
            return;
        }
        $rawValue = trim($rawValue);

        // - Si la valeur est vide, on ne va pas plus loin.
        if ($rawValue === '') {
            $this->attributes['buyer_routing_identifier'] = null;
            return;
        }

        $rawBuyerCountryCode = $this->getAttributeFromArray('buyer_country');
        $buyerCountry = V::countryCode()->validate($rawBuyerCountryCode)
            ? new Country($rawBuyerCountryCode)
            : null;

        // - Si le pays n'est pas défini, on ne peut pas normaliser.
        if ($buyerCountry === null) {
            $this->attributes['buyer_routing_identifier'] = $rawValue;
            return;
        }

        $this->attributes['buyer_routing_identifier'] = (
            $buyerCountry->isValidInvoiceRoutingIdentifier($rawValue)
                ? $buyerCountry->normalizeInvoiceRoutingIdentifier($rawValue)
                : $rawValue
        );
    }

    protected function setBuyerCountryAttribute(mixed $rawValue): void
    {
        $this->attributes['buyer_country'] = $rawValue instanceof Country
            ? $rawValue->getCode()
            : $rawValue;

        $country = null;
        if (V::countryCode()->validate($rawValue) || $rawValue instanceof Country) {
            $country = !($rawValue instanceof Country)
                ? new Country($rawValue)
                : $rawValue;
        }

        // - Si le pays n'est pas valide, on ne va pas plus loin.
        if ($country === null) {
            return;
        }

        // - Numéro d'enregistrement de l'entreprise (le cas échéant)
        $rawBuyerRegistrationId = $this->getAttributeFromArray('buyer_registration_id');
        if ($rawBuyerRegistrationId !== null) {
            $this->attributes['buyer_registration_id'] = (
                $country->isValidCompanyIdentifier($rawBuyerRegistrationId)
                    ? $country->normalizeCompanyIdentifier($rawBuyerRegistrationId)
                    : $rawBuyerRegistrationId
            );
        }

        // - Identifiant d'association (le cas échéant)
        if (!$country->hasAssociationIdentifier() && !$this->isDirty('buyer_association_identifier')) {
            $this->attributes['buyer_association_identifier'] = null;
        } else {
            $rawBuyerAssociationIdentifier = $this->getAttributeFromArray('buyer_association_identifier');
            if ($rawBuyerAssociationIdentifier !== null) {
                $this->attributes['buyer_association_identifier'] = (
                    $country->isValidAssociationIdentifier($rawBuyerAssociationIdentifier)
                        ? $country->normalizeAssociationIdentifier($rawBuyerAssociationIdentifier)
                        : $rawBuyerAssociationIdentifier
                );
            }
        }

        // - Numéro de T.V.A. de l'entreprise (le cas échéant)
        $rawBuyerVatNumber = $this->getAttributeFromArray('buyer_vat_number');
        if ($rawBuyerVatNumber !== null) {
            $this->attributes['buyer_vat_number'] = (
                $country->isValidVatNumber($rawBuyerVatNumber)
                    ? $country->normalizeVatNumber($rawBuyerVatNumber)
                    : $rawBuyerVatNumber
            );
        }
    }

    protected function setBookingPeriodAttribute(mixed $rawPeriod): void
    {
        if ($rawPeriod === null) {
            $this->booking_start_date = null;
            $this->booking_end_date = null;
            $this->booking_is_full_days = null;
            return;
        }

        $period = Period::tryFrom($rawPeriod);
        $this->booking_start_date = $period?->getStartDate();
        $this->booking_end_date = $period?->getEndDate();
        $this->booking_is_full_days = $period?->isFullDays() ?? false;
    }

    protected function setGlobalDiscountBreakdownAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('global_discount_breakdown', $value) : null;
        $this->attributes['global_discount_breakdown'] = $value;
    }

    protected function setGlobalTaxBreakdownAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('global_tax_breakdown', $value) : null;
        $this->attributes['global_tax_breakdown'] = $value;
    }

    protected function setTotalTaxesAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('total_taxes', $value) : null;
        $this->attributes['total_taxes'] = $value;
    }

    protected function setMetadataAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('metadata', $value) : null;
        $this->attributes['metadata'] = $value;
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    protected array $orderable = [
        'date' => \SortDirection::Descending,
        'number' => \SortDirection::Descending,
        'status' => \SortDirection::Ascending,
        'due_date' => \SortDirection::Descending,
        'total_without_taxes',
        'total_with_taxes',
    ];

    /**
     * @param Builder<static> $query
     * @param string|array    $term
     *
     * @return Builder<static>
     */
    protected function scopeSearch(Builder $query, string|array $term): Builder
    {
        if (is_array($term)) {
            $query->where(static function (Builder $subQuery) use ($term) {
                foreach ($term as $singleTerm) {
                    $subQuery->orWhere(static fn (Builder $subSubQuery) => (
                        $subSubQuery->search($singleTerm)
                    ));
                }
            });
            return $query;
        }
        Assert::minLength($term, 2, "The term must contain more than two characters.");

        $safeTerm = sprintf('%%%s%%', addcslashes($term, '%_'));
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->whereAny(['number', 'order_number'], 'LIKE', $safeTerm)
                ->orWhereHas('buyer', static fn (Builder $buyerQuery) => (
                    // - Ici on passe `$term` car `Beneficiary::search()` se charge de l'échappement.
                    $buyerQuery->search($term)
                ))
        ));
    }

    /**
     * @param Builder<static> $query
     * @param InvoiceStatus[]|InvoiceStatus $status
     *
     * @return Builder<static>
     */
    protected function scopeWithReportingStatus(Builder $query, InvoiceStatus|array $status): Builder
    {
        $reportingStatuses = InvoiceStatus::toReportingStatuses($status);
        Assert::notEmpty($reportingStatuses, "This status has no transmission equivalent.");

        return $query->whereHas('reporting', static fn (Builder $reportingQuery) => (
            $reportingQuery->withLatestStatus($reportingStatuses)
        ));
    }

    /**
     * @param Builder<static> $query
     * @param InvoiceStatus[]|InvoiceStatus $status
     *
     * @return Builder<static>
     */
    protected function scopeWithoutReportingStatus(Builder $query, InvoiceStatus|array $status): Builder
    {
        return $query->whereNot(static fn (Builder $subQuery) => (
            $subQuery->withReportingStatus($status)
        ));
    }

    /**
     * @param Builder<static> $query
     * @param InvoiceStatus[]|InvoiceStatus $status
     *
     * @return Builder<static>
     */
    protected function scopeWithStatus(Builder $query, InvoiceStatus|array $status): Builder
    {
        $statuses = !is_array($status) ? [$status] : $status;
        Assert::allIsInstanceOf($statuses, InvoiceStatus::class);

        $now = CarbonImmutable::now();
        $isReportingEnabled = isFeatureEnabled(Feature::EINVOICING);

        $includeSent = in_array(InvoiceStatus::SENT, $statuses, true);
        $includePaid = in_array(InvoiceStatus::PAID, $statuses, true);
        $includeLate = in_array(InvoiceStatus::OVERDUE, $statuses, true);
        $includeObsolete = in_array(InvoiceStatus::OBSOLETE, $statuses, true);
        $includeCancelled = in_array(InvoiceStatus::CANCELLED, $statuses, true);
        $includeInternal = in_array(InvoiceStatus::INTERNAL, $statuses, true);
        $includePartiallyPaid = in_array(InvoiceStatus::PARTIALLY_PAID, $statuses, true);
        $includeReportingError = in_array(InvoiceStatus::REPORTING_ERROR, $statuses, true);
        $includeDisputed = in_array(InvoiceStatus::DISPUTED, $statuses, true);
        $includeRefused = in_array(InvoiceStatus::REFUSED, $statuses, true);
        $includeStalled = in_array(InvoiceStatus::REPORTING_STALLED, $statuses, true);
        $includeUndelivered = in_array(InvoiceStatus::REPORTING_UNDELIVERED, $statuses, true);
        $rawStatuses = array_filter($statuses, static fn (InvoiceStatus $status) => (
            Arr::in($status, [InvoiceStatus::DRAFT, InvoiceStatus::PENDING])
        ));

        return $query->where(
            static function (Builder $subQuery) use (
                $now,
                $statuses,
                $isReportingEnabled,
                $rawStatuses,
                $includeSent,
                $includePaid,
                $includeLate,
                $includeObsolete,
                $includeCancelled,
                $includeInternal,
                $includePartiallyPaid,
                $includeReportingError,
                $includeRefused,
                $includeDisputed,
                $includeStalled,
                $includeUndelivered,
            ) {
                $obsoleteCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', InvoiceStatus::DRAFT->value)
                        ->whereNotNull('due_date')
                        ->where('due_date', '<', $now->startOfDay())
                );
                $cancelledCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        // @phpstan-ignore method.notFound
                        ->cancelled()
                );
                $internalCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->where('is_internal', true)
                );
                $reportingErrorCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->where('has_reporting', true)
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                // - Facture passée "envoyée" (tentative de transmission)
                                //   mais sans entrée de reporting : c'est une erreur.
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereDoesntHave('reporting')
                                        ->where('status', InvoiceStatus::SENT->value)
                                ))
                                // - Si statut de reporting en erreur.
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    // @phpstan-ignore method.notFound
                                    $subSubSubQuery->withReportingStatus(InvoiceStatus::REPORTING_ERROR)
                                ))
                                // - Si certains paiements sont marqués comme non
                                //   reportés alors qu'ils devraient l'être.
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereHas('reporting')
                                        ->whereHas('payments', static fn (Builder $paymentQuery) => (
                                            // @phpstan-ignore method.notFound
                                            $paymentQuery->unreported()
                                        ))
                                ))
                                // - Ou si l'administration a refusé un signalement de données.
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery->whereHas('reporting', static fn (Builder $reportingQuery) => (
                                        // @phpstan-ignore method.notFound
                                        $reportingQuery->rejected()
                                    ))
                                ))
                        ))
                );
                $refusedCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->where('has_reporting', true)
                        // @phpstan-ignore method.notFound
                        ->withReportingStatus(InvoiceStatus::REFUSED)
                );
                $disputedCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->where('has_reporting', true)
                        // @phpstan-ignore method.notFound
                        ->withReportingStatus(InvoiceStatus::DISPUTED)
                );
                $stalledCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->where('has_reporting', true)
                        ->whereHas('reporting', static fn (Builder $reportingQuery) => (
                            // @phpstan-ignore method.notFound
                            $reportingQuery->stalled()
                        ))
                );
                $undeliveredCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->where('has_reporting', true)
                        ->where('is_manually_delivered', false)
                        ->whereHas('reporting', static fn (Builder $reportingQuery) => (
                            // @phpstan-ignore method.notFound
                            $reportingQuery->withRoutingFailure()
                        ))
                );
                $paidCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->whereNot($undeliveredCondition)
                        ->whereRaw('ABS(total_with_taxes) > 0')
                        ->where(
                            InvoicePayment::query()
                                ->selectRaw('COALESCE(SUM(amount), 0)')
                                ->whereColumn('invoice_id', 'invoices.id'),
                            '>=',
                            new Expression('ABS(total_with_taxes)'),
                        )
                );
                $partiallyPaidCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->whereNot($undeliveredCondition)
                        ->whereNot($paidCondition)
                        ->whereRaw('ABS(total_with_taxes) > 0')
                        ->where(
                            InvoicePayment::query()
                                ->selectRaw('COALESCE(SUM(amount), 0)')
                                ->whereColumn('invoice_id', 'invoices.id'),
                            '>',
                            0,
                        )
                );
                $overdueCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->whereNot($undeliveredCondition)
                        ->whereNot($paidCondition)
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->where('status', InvoiceStatus::SENT->value)
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->where('has_reporting', true)
                                        ->whereHas('reporting', static fn (Builder $subSubSubSubQuery) => (
                                            $subSubSubSubQuery->whereIn('mode', [
                                                ReportingMode::EINVOICING->value,
                                                ReportingMode::MANUAL->value,
                                            ])
                                        ))
                                ))
                        ))
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereNotNull('due_date')
                                        ->where('due_date', '<', $now->startOfDay())
                                ))
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereNotNull('date')
                                        ->whereNull('due_date')
                                        ->whereNotNull('due_delay')
                                        ->whereRaw('DATE_ADD(date, INTERVAL due_delay DAY) < ?', [$now->startOfDay()])
                                ))
                        ))
                );
                $reportingMilestoneCondition = static fn (InvoiceStatus $target) => (
                    static fn (Builder $subQuery) => (
                        $subQuery
                            ->where('status', '!=', InvoiceStatus::DRAFT->value)
                            ->whereNot($cancelledCondition)
                            ->whereNot($internalCondition)
                            ->whereNot($reportingErrorCondition)
                            ->whereNot($refusedCondition)
                            ->whereNot($disputedCondition)
                            ->whereNot($stalledCondition)
                            ->whereNot($undeliveredCondition)
                            ->whereNot($paidCondition)
                            ->whereNot($partiallyPaidCondition)
                            ->whereNot($overdueCondition)
                            // - "Paiement signalé par le client" ne concerne que les factures.
                            ->when(
                                $target === InvoiceStatus::PAYMENT_REPORTED,
                                static fn (Builder $subSubQuery) => (
                                    $subSubQuery->where('is_credit_note', false)
                                ),
                            )
                            ->where('has_reporting', true)
                            // @phpstan-ignore method.notFound
                            ->withReportingStatus($target)
                    )
                );
                $sentCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->whereNot($undeliveredCondition)
                        ->whereNot($paidCondition)
                        ->whereNot($partiallyPaidCondition)
                        ->whereNot($overdueCondition)
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->where('status', InvoiceStatus::SENT->value)
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->where('has_reporting', true)
                                        ->whereHas('reporting', static fn (Builder $subSubSubSubQuery) => (
                                            $subSubSubSubQuery->whereIn('mode', [
                                                ReportingMode::EINVOICING->value,
                                                ReportingMode::MANUAL->value,
                                            ])
                                        ))
                                ))
                        ))
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                // @phpstan-ignore method.notFound
                                ->withoutReportingStatus([
                                    InvoiceStatus::REPORTING_ERROR,
                                    InvoiceStatus::DISPUTED,
                                    InvoiceStatus::REFUSED,
                                    InvoiceStatus::MADE_AVAILABLE,
                                    InvoiceStatus::ACCEPTED,
                                    InvoiceStatus::PAYMENT_REPORTED,
                                ])
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->where('is_credit_note', true)
                                        // @phpstan-ignore method.notFound
                                        ->withReportingStatus(InvoiceStatus::PAYMENT_REPORTED)
                                ))
                        ))
                );
                $storedCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($obsoleteCondition)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($reportingErrorCondition)
                        ->whereNot($refusedCondition)
                        ->whereNot($disputedCondition)
                        ->whereNot($stalledCondition)
                        ->whereNot($undeliveredCondition)
                        ->whereNot($paidCondition)
                        ->whereNot($partiallyPaidCondition)
                        ->whereNot($overdueCondition)
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->where('has_reporting', false)
                                ->orWhereDoesntHave('reporting', static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery->whereIn('mode', [
                                        ReportingMode::EINVOICING->value,
                                        ReportingMode::MANUAL->value,
                                    ])
                                ))
                        ))
                        ->whereIn('status', array_map(
                            static fn (InvoiceStatus $status) => $status->value,
                            $rawStatuses,
                        ))
                );

                //
                // - Variantes "de base" (sans surcharge de transmission).
                //   Utilisées en plus des conditions ci-dessus lorsque la fonctionnalité
                //   e-invoicing est désactivée : La facture est alors retrouvée sur son
                //   statut de base comme sur celui hérité du reporting.
                //

                $basicPaidCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereRaw('ABS(total_with_taxes) > 0')
                        ->where(
                            InvoicePayment::query()
                                ->selectRaw('COALESCE(SUM(amount), 0)')
                                ->whereColumn('invoice_id', 'invoices.id'),
                            '>=',
                            new Expression('ABS(total_with_taxes)'),
                        )
                );
                $basicPartiallyPaidCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', '!=', InvoiceStatus::DRAFT->value)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($basicPaidCondition)
                        ->whereRaw('ABS(total_with_taxes) > 0')
                        ->where(
                            InvoicePayment::query()
                                ->selectRaw('COALESCE(SUM(amount), 0)')
                                ->whereColumn('invoice_id', 'invoices.id'),
                            '>',
                            0,
                        )
                );
                $basicOverdueCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($basicPaidCondition)
                        ->where('status', InvoiceStatus::SENT->value)
                        ->where(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereNotNull('due_date')
                                        ->where('due_date', '<', $now->startOfDay())
                                ))
                                ->orWhere(static fn (Builder $subSubSubQuery) => (
                                    $subSubSubQuery
                                        ->whereNotNull('date')
                                        ->whereNull('due_date')
                                        ->whereNotNull('due_delay')
                                        ->whereRaw('DATE_ADD(date, INTERVAL due_delay DAY) < ?', [$now->startOfDay()])
                                ))
                        ))
                );
                $basicSentCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($basicPaidCondition)
                        ->whereNot($basicPartiallyPaidCondition)
                        ->whereNot($basicOverdueCondition)
                        ->where('status', InvoiceStatus::SENT->value)
                );
                $basicStoredCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($obsoleteCondition)
                        ->whereNot($cancelledCondition)
                        ->whereNot($internalCondition)
                        ->whereNot($basicPaidCondition)
                        ->whereNot($basicPartiallyPaidCondition)
                        ->whereNot($basicOverdueCondition)
                        ->whereIn('status', array_map(
                            static fn (InvoiceStatus $status) => $status->value,
                            $rawStatuses,
                        ))
                );

                $subQuery
                    ->when(!empty($rawStatuses), static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($storedCondition)
                    ))
                    ->when($includeSent, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($sentCondition)
                    ))
                    ->when($includeLate, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($overdueCondition)
                    ))
                    ->when($includeObsolete, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($obsoleteCondition)
                    ))
                    ->when($includePaid, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($paidCondition)
                    ))
                    ->when($includePartiallyPaid, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($partiallyPaidCondition)
                    ))
                    ->when($includeCancelled, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($cancelledCondition)
                    ))
                    ->when($includeInternal, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($internalCondition)
                    ))
                    ->when($includeReportingError, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($reportingErrorCondition)
                    ))
                    ->when($includeRefused, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($refusedCondition)
                    ))
                    ->when($includeDisputed, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($disputedCondition)
                    ))
                    ->when($includeStalled, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($stalledCondition)
                    ))
                    ->when($includeUndelivered, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($undeliveredCondition)
                    ));

                // - Statuts de facture pilotés par un statut de transmission.
                $reportingMilestoneStatuses = [
                    InvoiceStatus::ACCEPTED,
                    InvoiceStatus::MADE_AVAILABLE,
                    InvoiceStatus::PAYMENT_REPORTED,
                ];
                foreach ($reportingMilestoneStatuses as $milestoneStatus) {
                    if (in_array($milestoneStatus, $statuses, true)) {
                        $subQuery->orWhere($reportingMilestoneCondition($milestoneStatus));
                    }
                }

                // - Fonctionnalité e-invoicing désactivée : On ajoute les correspondances
                //   "de base" pour ne perdre aucune facture sur son statut de base.
                if (!$isReportingEnabled) {
                    $subQuery
                        ->when(!empty($rawStatuses), static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhere($basicStoredCondition)
                        ))
                        ->when($includeSent, static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhere($basicSentCondition)
                        ))
                        ->when($includeLate, static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhere($basicOverdueCondition)
                        ))
                        ->when($includePaid, static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhere($basicPaidCondition)
                        ))
                        ->when($includePartiallyPaid, static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhere($basicPartiallyPaidCondition)
                        ));
                }
            },
        );
    }

    /**
     * @param Builder<static> $query
     * @param bool            $includeHandled Faut-il inclure les factures gérées manuellement ?
     *
     * @return Builder<static>
     */
    protected function scopeWithFailures(Builder $query, bool $includeHandled = true): Builder
    {
        return $query
            ->withStatus([
                InvoiceStatus::REPORTING_ERROR,
                InvoiceStatus::REFUSED,
            ])
            ->when(!$includeHandled, static fn (Builder $subQuery) => (
                $subQuery->where('is_manually_handled', false)
            ));
    }

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeCancelled(Builder $query): Builder
    {
        // - Un document d'annulation lui-même annulé n'annule plus rien.
        return $query->whereHas('childInvoice', static fn (Builder $childQuery) => (
            $childQuery->whereDoesntHave('childInvoice')
        ));
    }

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeWithIssues(Builder $query): Builder
    {
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                // - Facture gérée manuellement par l'utilisateur.
                ->where('is_manually_handled', false)
                ->where(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        // - Anomalies avérées.
                        ->withFailures()
                        // - Transmission contestée (litige).
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery->withStatus(InvoiceStatus::DISPUTED)
                        ))
                        // - Transmission restée sans réponse de la plateforme.
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery->withStatus(InvoiceStatus::REPORTING_STALLED)
                        ))
                        // - Facture déclarée mais restée à remettre au destinataire.
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery->withStatus(InvoiceStatus::REPORTING_UNDELIVERED)
                        ))
                        // - Transmise, mais dont des encaissements restent à déclarer.
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->whereHas('reporting', static fn (Builder $reportingQuery) => (
                                    $reportingQuery->whereNot(static fn (Builder $rejectedQuery) => (
                                        $rejectedQuery->rejected()
                                    ))
                                ))
                                ->whereHas('payments', static fn (Builder $paymentQuery) => (
                                    $paymentQuery->unreported()
                                ))
                        ))
                        // - Soumise à la transmission mais pas encore transmise.
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->where('status', '!=', InvoiceStatus::DRAFT->value)
                                ->where('has_reporting', true)
                                ->whereDoesntHave('reporting')
                                ->whereNot(static fn (Builder $subSubSubSubQuery) => (
                                    $subSubSubSubQuery->cancelled()
                                ))
                        ))
                ))
        ));
    }

    #[\Override]
    protected function scopeOrderBy(
        Builder $query,
        mixed $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        $today = CarbonImmutable::now()->format('Y-m-d');

        $customOrderFields = [
            'status',
            'date',
            'due_date',
            'total_without_taxes',
            'total_with_taxes',
        ];
        if (!in_array($column, $customOrderFields, true)) {
            return parent::scopeOrderBy($query, $column, $direction);
        }
        $direction = match (true) {
            $direction instanceof \SortDirection => match ($direction) {
                \SortDirection::Ascending => 'asc',
                \SortDirection::Descending => 'desc',
            },
            strtolower($direction) === 'asc' => 'asc',
            strtolower($direction) === 'desc' => 'desc',
            default => throw new \InvalidArgumentException("Invalid order direction."),
        };

        if (in_array($column, ['total_without_taxes', 'total_with_taxes'], true)) {
            return $query->orderByRaw(vsprintf(
                "IF(is_credit_note, -%s, %s) %s",
                [$column, $column, $direction],
            ));
        }

        if ($column === 'date') {
            $query->getQuery()
                ->orderByRaw(sprintf(
                    '`date` IS NULL %s',
                    $direction === 'asc' ? 'asc' : 'desc',
                ))
                ->orderBy($column, $direction)
                ->orderBy('id', $direction);

            return $query;
        }

        if ($column === 'due_date') {
            return $query
                ->orderByRaw(sprintf(
                    "COALESCE(due_date, DATE_ADD(date, INTERVAL due_delay DAY)) %s",
                    $direction,
                ))
                ->orderBy('id', $direction);
        }

        $orderedStatuses = [
            InvoiceStatus::DRAFT->value,
            InvoiceStatus::REPORTING_ERROR->value,
            InvoiceStatus::REPORTING_STALLED->value,
            InvoiceStatus::REPORTING_UNDELIVERED->value,
            InvoiceStatus::DISPUTED->value,
            InvoiceStatus::REFUSED->value,
            InvoiceStatus::OVERDUE->value,
            InvoiceStatus::PENDING->value,
            InvoiceStatus::SENT->value,
            InvoiceStatus::MADE_AVAILABLE->value,
            InvoiceStatus::ACCEPTED->value,
            InvoiceStatus::PAYMENT_REPORTED->value,
            InvoiceStatus::PARTIALLY_PAID->value,
            InvoiceStatus::PAID->value,
            InvoiceStatus::OBSOLETE->value,
            InvoiceStatus::CANCELLED->value,
            InvoiceStatus::INTERNAL->value,
        ];
        if (strtolower($direction) === 'desc') {
            $orderedStatuses = array_reverse($orderedStatuses);
        }

        $isSentComputedCondition = vsprintf(
            "(status = '%s' OR (has_reporting = 1 AND EXISTS (%s)))",
            [
                InvoiceStatus::SENT->value,
                InvoiceReporting::query()
                    ->whereIn('mode', [
                        ReportingMode::EINVOICING->value,
                        ReportingMode::MANUAL->value,
                    ])
                    ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                    ->toRawSql(),
            ],
        );
        $isObsoleteCondition = vsprintf(
            <<<'SQL'
                status = '%s'
                AND due_date IS NOT NULL
                AND due_date < '%s'
            SQL,
            [InvoiceStatus::DRAFT->value, $today],
        );
        $isDraftCondition = sprintf(
            "status = '%s'",
            InvoiceStatus::DRAFT->value,
        );
        $isCancelledCondition = <<<'SQL'
            EXISTS (
                SELECT 1
                FROM invoices AS child
                WHERE child.parent_invoice_id = invoices.id
                AND NOT EXISTS (
                    SELECT 1
                    FROM invoices AS grandchild
                    WHERE grandchild.parent_invoice_id = child.id
                )
            )
        SQL;
        $isInternalCondition = 'is_internal = 1';
        $hasReportingStatusCondition = static fn (InvoiceStatus $status): string => (
            implode(' ', [
                sprintf(
                    'has_reporting = 1 AND EXISTS (%s)',
                    InvoiceReporting::query()
                        ->withLatestStatus(InvoiceStatus::toReportingStatuses($status))
                        ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                        ->toRawSql(),
                ),
                $status === InvoiceStatus::PAYMENT_REPORTED
                    ? 'AND is_credit_note = 0'
                    : '',
            ])
        );
        $isReportingErrorCondition = implode(' OR ', [
            // - Facture passée "envoyée" (tentative de transmission) mais sans
            //   entrée de reporting : c'est une erreur.
            sprintf(
                <<<'SQL'
                    (
                        has_reporting = 1
                        AND status = '%s'
                        AND NOT EXISTS (
                            SELECT 1
                            FROM invoice_reporting AS reporting
                            WHERE reporting.invoice_id = invoices.id
                        )
                    )
                SQL,
                InvoiceStatus::SENT->value,
            ),
            // - Dernier statut de transmission en rejet.
            sprintf('(%s)', $hasReportingStatusCondition(InvoiceStatus::REPORTING_ERROR)),
            // - Signalement de données refusé par l'administration.
            sprintf(
                '(has_reporting = 1 AND EXISTS (%s))',
                InvoiceReporting::query()
                    ->rejected()
                    ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                    ->toRawSql(),
            ),
            // - Encaissement restant à déclarer sur une facture déjà transmise.
            vsprintf('(has_reporting = 1 AND EXISTS (%s) AND EXISTS (%s))', [
                InvoiceReporting::query()
                    ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                    ->toRawSql(),
                InvoicePayment::query()
                    ->unreported()
                    ->whereColumn('invoice_payments.invoice_id', 'invoices.id')
                    ->toRawSql(),
            ]),
        ]);
        $isReportingStalledCondition = sprintf(
            'has_reporting = 1 AND EXISTS (%s)',
            InvoiceReporting::query()
                ->stalled()
                ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                ->toRawSql(),
        );
        $isReportingUndeliveredCondition = sprintf(
            'has_reporting = 1 AND is_manually_delivered = 0 AND EXISTS (%s)',
            InvoiceReporting::query()
                ->withRoutingFailure()
                ->whereColumn('invoice_reporting.invoice_id', 'invoices.id')
                ->toRawSql(),
        );
        $isPaidCondition = <<<'SQL'
            ABS(total_with_taxes) > 0
            AND (
                SELECT COALESCE(SUM(payments.amount), 0)
                FROM invoice_payments AS payments
                WHERE payments.invoice_id = invoices.id
            ) >= ABS(total_with_taxes)
        SQL;
        $isPartiallyPaidCondition = <<<'SQL'
            ABS(total_with_taxes) > 0
            AND (
                SELECT COALESCE(SUM(payments.amount), 0)
                FROM invoice_payments AS payments
                WHERE payments.invoice_id = invoices.id
            ) > 0
        SQL;
        $isOverdueCondition = strtr(
            <<<'SQL'
                {sentCondition}
                AND (
                    (due_date IS NOT NULL AND due_date < '{today}')
                    OR (
                        due_date IS NULL
                        AND date IS NOT NULL
                        AND due_delay IS NOT NULL
                        AND DATE_ADD(date, INTERVAL due_delay DAY) < '{today}'
                    )
                )
            SQL,
            [
                '{today}' => $today,
                '{sentCondition}' => $isSentComputedCondition,
            ],
        );

        $cases = [
            [$isObsoleteCondition, InvoiceStatus::OBSOLETE->value],
            [$isDraftCondition, InvoiceStatus::DRAFT->value],
            [$isInternalCondition, InvoiceStatus::INTERNAL->value],
            [$isCancelledCondition, InvoiceStatus::CANCELLED->value],
            [$isReportingErrorCondition, InvoiceStatus::REPORTING_ERROR->value],
            [$hasReportingStatusCondition(InvoiceStatus::DISPUTED), InvoiceStatus::DISPUTED->value],
            [$hasReportingStatusCondition(InvoiceStatus::REFUSED), InvoiceStatus::REFUSED->value],
            [$isReportingStalledCondition, InvoiceStatus::REPORTING_STALLED->value],
            [$isReportingUndeliveredCondition, InvoiceStatus::REPORTING_UNDELIVERED->value],
            [$isPaidCondition, InvoiceStatus::PAID->value],
            [$isPartiallyPaidCondition, InvoiceStatus::PARTIALLY_PAID->value],
            [$isOverdueCondition, InvoiceStatus::OVERDUE->value],
            [$hasReportingStatusCondition(InvoiceStatus::MADE_AVAILABLE), InvoiceStatus::MADE_AVAILABLE->value],
            [$hasReportingStatusCondition(InvoiceStatus::ACCEPTED), InvoiceStatus::ACCEPTED->value],
            [$hasReportingStatusCondition(InvoiceStatus::PAYMENT_REPORTED), InvoiceStatus::PAYMENT_REPORTED->value],
            [$isSentComputedCondition, InvoiceStatus::SENT->value],
        ];
        $whenClauses = implode(' ', array_fill(0, count($cases), 'WHEN %s THEN ?'));
        $placeholders = implode(',', array_fill(0, count($orderedStatuses), '?'));
        $query->getQuery()
            ->orderByRaw(
                sprintf(
                    'FIELD(CASE %s ELSE status END, %s)',
                    vsprintf($whenClauses, array_column($cases, 0)),
                    $placeholders,
                ),
                [
                    ...array_column($cases, 1),
                    ...$orderedStatuses,
                ],
            )
            ->orderByRaw(sprintf(
                '`date` IS NULL %s',
                $direction === 'asc' ? 'asc' : 'desc',
            ))
            ->orderBy('date', $direction)
            ->orderBy('id', $direction);

        return $query;
    }

    // ------------------------------------------------------
    // -
    // -    Overwritten methods
    // -
    // ------------------------------------------------------

    #[\Override]
    public function save(array $options = [])
    {
        // - Les données du cœur d'une facture ne se modifient pas.
        if ($this->exists && $this->getRawOriginal('status') !== InvoiceStatus::DRAFT->value) {
            $frozen = Arr::except($this->getDirty(), [
                'status',
                'is_manually_delivered',
                'is_manually_handled',
                'booking_id',
                'deleted_at',
                'updated_at',
            ]);
            if (!empty($frozen)) {
                throw new \LogicException((
                    "The data of a finalized invoice cannot be modified."
                ));
            }
        }

        // - Si le fichier existe déjà ou que la création est by-passée, on ne fait rien.
        $shouldGenerateFile = $options['generateFile'] ?? (
            $this->format === BillingFormat::current()->value
        );
        if (!$shouldGenerateFile || ($this->path !== null && is_file($this->path))) {
            return parent::save($options);
        }

        // - On valide avant d'uploader...
        if ($options['validate'] ?? true) {
            $this->validate();
        }
        $options = array_replace($options, ['validate' => false]);

        // - Génération du fichier PDF "physique".
        $this->generatePdfFile();

        $rollbackUpload = function () {
            try {
                $uuid = $this->getAttributeFromArray('uuid');
                @unlink(static::PDF_BASEPATH . DS . sprintf('%s.pdf', $uuid));
            } catch (\Throwable) {
                // NOTE: On ne fait rien si la suppression plante car de toute
                //       façon on est déjà dans un contexte d'erreur...
            }
        };

        try {
            $saved = parent::save($options);
        } catch (\Throwable $e) {
            $rollbackUpload();
            throw $e;
        }

        if (!$saved) {
            $rollbackUpload();
            return false;
        }

        return true;
    }

    #[\Override]
    public function delete()
    {
        if (!$this->exists) {
            return true;
        }

        // - Une facture finalisée ne peut pas être supprimée.
        if ($this->getRawOriginal('status') !== InvoiceStatus::DRAFT->value) {
            throw new \LogicException("A finalized invoice cannot be deleted.");
        }

        $deleted = parent::delete();

        $uuid = $this->getAttributeFromArray('uuid');
        if ($this->forceDeleting && $deleted) {
            try {
                @unlink(static::PDF_BASEPATH . DS . sprintf('%s.pdf', $uuid));
            } catch (\Throwable) {
                // NOTE: On ne fait rien si la suppression plante, le fichier sera orphelin mais le
                //       plantage de sa suppression ne justifie pas qu'on undelete le matériel.
            }
        }

        return $deleted;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à une "entity"
    // -
    // ------------------------------------------------------

    /**
     * Enregistre un paiement sur la facture courante.
     *
     * @param array $data Les données du paiement.
     *
     * @return InvoicePayment Le paiement créé.
     */
    public function addPayment(array $data): InvoicePayment
    {
        // - Les factures "legacy" ne gèrent pas les paiements.
        if ($this->format < BillingFormat::V3->value) {
            throw new \DomainException("Payments are not supported for legacy invoices.");
        }

        // - Les brouillons ne peuvent pas recevoir de paiements.
        if ($this->is_draft) {
            throw new \DomainException("Payments cannot be recorded for a draft invoice.");
        }

        // - Les factures annulées n'acceptent plus de paiements.
        if ($this->is_cancelled) {
            throw new \DomainException("Payments cannot be recorded for a cancelled invoice.");
        }

        // - Une facture interne n'appelle aucun remboursement.
        if ($this->is_internal) {
            throw new \DomainException("Payments cannot be recorded for an internal invoice.");
        }

        // - Une facture avec des anomalies n'accepte pas de
        //   paiement tant que la ou les anomalies n'ont pas résolues.
        if ($this->has_failures || $this->status === InvoiceStatus::DISPUTED->value) {
            throw new \DomainException("Payments cannot be recorded while the invoice has unresolved issues.");
        }

        // - Validation de la structure des données.
        $schema = V::schemaStrict(
            new Rule\Key('amount', V::custom(static function (mixed $value): bool {
                if (!V::floatVal()->validate($value)) {
                    return false;
                }
                $value = Decimal::of($value);
                return (
                    !$value->isZero() &&
                    $value->isGreaterThan(-1_000_000_000_000) &&
                    $value->isLessThan(1_000_000_000_000) &&
                    $value->getScale() <= 2
                );
            })),
            new Rule\Key('method', null, false),
            new Rule\Key('reference', null, false),
        );
        $schema->assert($data, true);

        return dbTransaction(function () use ($data): InvoicePayment {
            // - Verrou exclusif sur la facture afin de sérialiser les ajouts /
            //   annulations de paiements concurrents et éviter qu'un appel
            //   parallèle ne dépasse le total dû ou ne sur-annule.
            static::lockForUpdate()->find($this->id);

            // - Recharge les paiements à partir des données verrouillées.
            $this->unsetRelation('payments');

            $amount = Decimal::of($data['amount'])->toScale(2);
            $isReversal = $amount->isNegative();
            $totalPayable = $this->total_with_taxes->abs();

            /** @var list<TaxDataStandard|TaxDataSpecial> $totalTaxes */
            $totalTaxes = $this->total_taxes;

            $previousPaidTotal = $this->payments->reduce(
                static fn (Decimal $carry, InvoicePayment $payment) => (
                    $carry->plus($payment->amount)
                ),
                Decimal::zero(),
            );
            $nextPaidTotal = $previousPaidTotal->plus($amount);
            if ($nextPaidTotal->isNegative()) {
                throw new ValidationsException(['amount' => __('payment-reversal-exceeds-paid-amount')]);
            }
            if ($nextPaidTotal->isGreaterThan($totalPayable)) {
                throw new ValidationsException(['amount' => __('payment-amount-exceeds-remaining-due')]);
            }

            // - Ventilation du paiement, par taux de T.V.A. et par nature.
            $breakdown = null;
            $taxEntries = [];
            if ($this->global_tax_regime !== null) {
                $taxEntries[] = [
                    'descriptor' => [
                        'type' => $this->global_tax_regime,
                        'rate' => null,
                        'reason' => $this->global_tax_exemption_code !== null
                            ? [$this->global_tax_exemption_code]
                            : [],
                    ],
                    'breakdown' => $this->global_tax_breakdown,
                ];
            } elseif (!empty($totalTaxes)) {
                foreach ($totalTaxes as $tax) {
                    $rate = $tax['type'] === TaxRegime::STANDARD->value
                        ? Decimal::of($tax['value'])->toScale(3)
                        : null;

                    $reason = $tax['type'] !== TaxRegime::STANDARD->value
                        ? ($tax['reason'] ?? [])
                        : null;

                    $taxEntries[] = [
                        'descriptor' => [
                            'type' => $tax['type'],
                            'rate' => $rate,
                            'reason' => $reason,
                        ],
                        'breakdown' => $tax['breakdown'],
                    ];
                }
            }

            if (!empty($taxEntries)) {
                // - Clé d'identité d'une entrée de taxe.
                $getTaxKey = static fn (array $tax): string => implode(':', [
                    $tax['type'],
                    $tax['type'] === TaxRegime::STANDARD->value
                        ? (string) Decimal::of($tax['rate'])->toScale(3)
                        : '',
                    $tax['type'] !== TaxRegime::STANDARD->value
                        ? implode(',', $tax['reason'] ?? [])
                        : '',
                ]);

                $rawBreakdown = [];
                foreach ($taxEntries as $taxEntry) {
                    $key = $getTaxKey($taxEntry['descriptor']);
                    foreach (['service', 'goods'] as $nature) {
                        $values = $taxEntry['breakdown'][$nature];
                        foreach (['base', 'total'] as $component) {
                            $entryKey = $key . ':' . $nature . ':' . $component;
                            if (!array_key_exists($entryKey, $rawBreakdown)) {
                                $rawBreakdown[$entryKey] = [
                                    'descriptor' => $taxEntry['descriptor'],
                                    'nature' => $nature,
                                    'component' => $component,
                                    'capacity' => Decimal::zero()->toScale(2),
                                    'paid' => Decimal::zero()->toScale(2),
                                ];
                            }

                            $rawBreakdown[$entryKey]['capacity'] = $rawBreakdown[$entryKey]['capacity']
                                ->plus($values[$component]);
                        }
                    }
                }

                // - Prise en compte des paiements passés.
                foreach ($this->payments as $payment) {
                    foreach ($payment->taxes_breakdown ?? [] as $entry) {
                        $key = $getTaxKey($entry);
                        foreach (['service', 'goods'] as $nature) {
                            $values = $entry['breakdown'][$nature];
                            foreach (['base', 'total'] as $component) {
                                $entryKey = $key . ':' . $nature . ':' . $component;
                                if (!array_key_exists($entryKey, $rawBreakdown)) {
                                    throw new \LogicException("Unexpected missing entry for a payment tax.");
                                }

                                $rawBreakdown[$entryKey]['paid'] = $rawBreakdown[$entryKey]['paid']
                                    ->plus($values[$component]);
                            }
                        }
                    }
                }

                // - Répartition du montant sur les entrées au plus fort reste.
                $rawBreakdownByTax = collect($rawBreakdown)
                    ->map(static fn ($entry) => (
                        !$isReversal
                            ? $entry['capacity']->minus($entry['paid'])
                            : $entry['paid']
                    ))
                    ->pipe(static fn ($weights) => collect(
                        Decimal::allocate($amount->abs(), $weights->all()),
                    ))
                    ->reduce(
                        static function (array $byTax, $share, $entryKey) use ($rawBreakdown, $isReversal, $getTaxKey) {
                            $descriptor = $rawBreakdown[$entryKey]['descriptor'];
                            $nature = $rawBreakdown[$entryKey]['nature'];
                            $component = $rawBreakdown[$entryKey]['component'];

                            $key = $getTaxKey($descriptor);
                            if (!array_key_exists($key, $byTax)) {
                                $byTax[$key] = [
                                    'descriptor' => $descriptor,
                                    'service' => [
                                        'base' => Decimal::zero()->toScale(2),
                                        'total' => Decimal::zero()->toScale(2),
                                    ],
                                    'goods' => [
                                        'base' => Decimal::zero()->toScale(2),
                                        'total' => Decimal::zero()->toScale(2),
                                    ],
                                ];
                            }

                            $byTax[$key][$nature][$component] = $byTax[$key][$nature][$component]
                                ->plus($share->multipliedBy($isReversal ? -1 : 1));

                            return $byTax;
                        },
                        [],
                    );

                // - Reconstruction de la ventilation par entrée de taxe (et par nature).
                $breakdown = [];
                foreach ($rawBreakdownByTax as $entry) {
                    $isEmpty = (
                        $entry['service']['base']->isZero() &&
                        $entry['service']['total']->isZero() &&
                        $entry['goods']['base']->isZero() &&
                        $entry['goods']['total']->isZero()
                    );
                    if ($isEmpty) {
                        continue;
                    }

                    $descriptor = $entry['descriptor'];
                    $rateAmount = Decimal::zero()
                        ->plus($entry['service']['base'])
                        ->plus($entry['service']['total'])
                        ->plus($entry['goods']['base'])
                        ->plus($entry['goods']['total']);

                    if ($descriptor['type'] !== TaxRegime::STANDARD->value) {
                        $breakdown[] = [
                            'type' => $descriptor['type'],
                            'reason' => $descriptor['reason'],
                            'amount' => $rateAmount,
                            'breakdown' => [
                                'service' => $entry['service'],
                                'goods' => $entry['goods'],
                            ],
                        ];
                        continue;
                    }

                    $breakdown[] = [
                        'type' => $descriptor['type'],
                        'rate' => $descriptor['rate'],
                        'amount' => $rateAmount,
                        'breakdown' => [
                            'service' => $entry['service'],
                            'goods' => $entry['goods'],
                        ],
                    ];
                }
            }

            /** @var InvoicePayment $payment */
            $payment = $this->payments()->make([
                'amount' => $amount,
                'date' => CarbonImmutable::now(),
                'method' => $data['method'] ?? null,
                'taxes_breakdown' => $breakdown,
                'reference' => $data['reference'] ?? null,
            ]);

            // - Un paiement n'est reporté que sur sa part transmissible.
            $reportableTaxes = $this->seller_country->getReportablePaymentTaxes($payment);
            $payment->has_reporting = (
                $this->has_payment_reporting &&
                (
                    $reportableTaxes === null
                        ? !$payment->amount->isZero()
                        : !empty($reportableTaxes)
                )
            );
            $payment->save();

            // - Un paiement ne peut être transmis (ou déclaré transmis) qu'une fois sa facture
            //   elle-même transmise : sinon il attend, et sera pris en charge avec elle.
            if ($payment->has_reporting && $this->is_reported) {
                // - Loxya transmet le paiement uniquement si un abonnement est actif
                //   et que la facture n'a pas été transmise manuellement. Dans tous les
                //   autres cas (transmission manuelle, ou absence d'abonnement), le
                //   paiement est déclaré transmis manuellement : Loxya ne le transmet pas.
                $isManual = $this->reporting?->mode === ReportingMode::MANUAL->value;
                if (!$isManual && Config::hasSubscription()) {
                    // - Tant que l'identité de l'organisation n'est pas vérifiée, Loxya
                    //   ne peut rien transmettre en son nom : le paiement reste en
                    //   attente, le déclarer transmis manuellement serait faux.
                    if (Config::isOrganizationIdentityVerified()) {
                        $payment->report();
                    }
                } else {
                    $payment->markReported();
                }
            }

            // - Création de l'entrée de journalisation.
            InvoiceJournalEntry::addEntry($payment);

            $payment->refresh();
            $this->refresh();

            return $payment;
        });
    }

    /**
     * Déclare le document remis au client par les soins du vendeur.
     */
    public function markDelivered(): void
    {
        // - Une facture annulée a été remplacée par son avoir :
        //   il n'y a plus de document à remettre.
        if ($this->is_cancelled) {
            throw new \DomainException("A cancelled invoice cannot be marked as delivered.");
        }

        // - Déjà déclarée remise : il n'y a rien à redéclarer.
        if ($this->is_manually_delivered) {
            throw new \DomainException("This invoice has already been marked as delivered.");
        }

        if ($this->status !== InvoiceStatus::REPORTING_UNDELIVERED->value) {
            throw new \DomainException("This invoice has not been left undelivered.");
        }

        $this->is_manually_delivered = true;
        if (!$this->save()) {
            throw new \RuntimeException("Unable to mark the invoice as delivered.");
        }
    }

    /**
     * Marque le document comme géré manuellement.
     *
     * L'utilisateur fait son affaire de sa situation, et
     * Loxya cesse de le signaler. Seul un document refusé ou
     * rejeté qui ne peut pas être annulé est concerné.
     */
    public function markManuallyHandled(): void
    {
        if (!$this->has_reporting) {
            throw new \LogicException("This invoice is not subject to reporting.");
        }

        // - Un document annulé n'a plus rien à signaler.
        if ($this->is_cancelled) {
            throw new \DomainException("A cancelled invoice cannot be marked as manually handled.");
        }

        // - Si le document peut être annulé, il n'y a pas a passer
        //   par le marquage manuel qui n'est là qu'en dernier recours.
        if ($this->is_cancellable) {
            throw new \DomainException("A cancellable invoice cannot be marked as manually handled.");
        }

        if (!$this->is_reporting_failed) {
            throw new \DomainException("Only a refused or rejected invoice can be marked as manually handled.");
        }

        // - Déjà géré manuellement : il n'y a rien à redéclarer.
        if ($this->is_manually_handled) {
            throw new \DomainException("This invoice is already manually handled.");
        }

        $this->is_manually_handled = true;
        if (!$this->save()) {
            throw new \RuntimeException("Unable to mark the invoice as manually handled.");
        }
    }

    /**
     * Transmet électroniquement ce qui est en attente pour la facture :
     * - La facture elle-même si elle n'a pas encore été transmise.
     * - Chaque paiement qui doit être reporté mais ne l'a pas encore été.
     *
     * @return bool `true` si tout a été transmis, `false` si un envoi a échoué.
     */
    public function report(): bool
    {
        if (!$this->has_reporting) {
            throw new \LogicException("This invoice is not subject to reporting.");
        }

        // - Une facture annulée non envoyée ne part plus
        //   elle-même, elle a donné lieu à un avoir interne.
        if ($this->is_cancelled && !$this->is_reported) {
            throw new \DomainException("A cancelled invoice cannot be reported.");
        }

        // - S'il n'y a rien à transmettre ... On ne va pas plus loin.
        if ($this->is_reported && !$this->has_unreported_payments) {
            throw new \DomainException("This invoice has nothing left to report.");
        }

        // - Sans abonnement actif à Loxya / Loxya Cloud, Loxya ne peut pas transmettre.
        $cloud = container(Cloud::class);
        if (!$cloud->hasSubscription()) {
            throw new \DomainException("An active Loxya Cloud subscription is required to transmit.");
        }

        // - Idem pour une organisation dont l'identité n'est pas vérifiée...
        if (!$cloud->hasVerifiedIdentity()) {
            throw new \DomainException("The identity of this organization has not been verified yet.");
        }

        // - La facture elle-même, si elle n'a pas encore été transmise.
        if (!$this->is_reported) {
            // - Un dépôt rejoué voit son avancement rendu à nouveau par Loxya Cloud : aucune
            //   synchronisation ne doit le récupérer avant que son identifiant soit enregistré.
            $syncLock = (new LockFactory(new FlockStore(CACHE_FOLDER)))
                ->createLock(SyncReportingCommand::LOCK, ttl: null);

            $waitUntil = microtime(true) + (self::REPORTING_SYNC_WAIT_TIMEOUT / 1000);
            while (!$syncLock->acquire()) {
                if (microtime(true) >= $waitUntil) {
                    return false;
                }
                usleep(50 * 1000); // - 50 ms.
            }

            try {
                $report = $cloud->reportInvoice($this);

                $this->reporting()->create([
                    'xid' => $report['id'],
                    'mode' => $report['mode'],
                ]);
            } catch (\Throwable) {
                return false;
            } finally {
                $syncLock->release();
            }
        }

        // - Puis chaque paiement devant être reporté et qui ne l'a pas encore été.
        $success = true;
        foreach ($this->payments as $payment) {
            $shouldReport = $payment->has_reporting && !$payment->is_reported;
            if ($shouldReport && !$payment->report()) {
                $success = false;
            }
        }

        $this->refresh();
        return $success;
    }

    /**
     * Déclare cette facture, et ses paiements en attente, comme
     * transmise manuellement en dehors de Loxya.
     */
    public function markReported(): void
    {
        if (!$this->has_reporting) {
            throw new \LogicException("This invoice is not subject to reporting.");
        }

        // - Une facture annulée non envoyée ne part plus
        //   elle-même, elle a donné lieu à un avoir interne.
        if ($this->is_cancelled && !$this->is_reported) {
            throw new \DomainException("A cancelled invoice cannot be marked as reported.");
        }

        // - S'il n'y a rien à transmettre ... On ne va pas plus loin.
        if ($this->is_reported && !$this->has_unreported_payments) {
            throw new \DomainException("This invoice has nothing left to mark as reported.");
        }

        dbTransaction(function () {
            // - La facture elle-même, si elle n'a pas encore été transmise.
            if (!$this->is_reported) {
                $this->reporting()->create([
                    'mode' => ReportingMode::MANUAL,
                ]);
            }

            // - Puis chaque paiement devant être reporté et qui ne l'a pas été.
            foreach ($this->payments as $payment) {
                if ($payment->has_reporting && !$payment->is_reported) {
                    $payment->markReported();
                }
            }

            $this->refresh();
        });
    }

    /**
     * Finalise un brouillon de facture.
     *
     * @return static La facture, finalisée.
     */
    public function finalize(): static
    {
        if (!$this->is_draft) {
            throw new \DomainException("Only draft invoices can be finalized.");
        }

        // - Un brouillon devenu obsolète ne peut plus être finalisé.
        if ($this->is_obsolete) {
            throw new \DomainException("Cannot finalize an obsolete draft invoice.");
        }

        return dbTransaction(function () {
            $sellerCountry = $this->seller_country;

            $this->date = CarbonImmutable::now();
            $this->number = static::getNextNumber();
            $this->has_reporting = (
                $this->format >= BillingFormat::V3->value &&
                isFeatureEnabled(Feature::EINVOICING) &&
                $sellerCountry->mustReportInvoice($this) &&
                !$sellerCountry->hasExternalInvoiceReporting($this) &&
                Config::hasSubscription()
            );

            // - En transmission automatisée, une facture publiée soumise au reporting
            //   est transmise dès sa finalisation : son statut se décide alors à l'issue
            //   de cette transmission. En transmission manuelle, elle reste "en attente".
            $isAutoTransmitted = Config::get('invoices.transmissionMode') === InvoiceTransmissionMode::AUTO;
            $willAutoTransmit = (
                $this->has_reporting
                && $isAutoTransmitted
                && Config::isOrganizationIdentityVerified()
            );
            $this->status = InvoiceStatus::PENDING->value;

            if (!$this->save()) {
                throw new \RuntimeException("Unable to finalize the invoice.");
            }

            if ($willAutoTransmit) {
                $isReported = $this->report();

                // - La facture ne passe "envoyée" que si le document a quitté Loxya en
                //   direction du destinataire, ce que seul l'e-invoicing fait. En cas
                //   d'échec, elle y passe tout de même pour matérialiser la tentative,
                //   ce qui la place de fait en erreur de transmission.
                if (!$isReported || !$this->has_data_reporting_only) {
                    $this->status = InvoiceStatus::SENT->value;
                    if (!$this->save()) {
                        throw new \RuntimeException("Unable to finalize the invoice.");
                    }
                }
            }

            // - Création de l'entrée de journalisation.
            InvoiceJournalEntry::addEntry($this);

            return $this->refresh();
        });
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes liées à la journalisation
    // -
    // ------------------------------------------------------

    #[\Override]
    public function getJournalEntryType(): EntryType
    {
        return EntryType::INVOICE;
    }

    #[\Override]
    public function getJournalData(): array
    {
        $totalTaxes = $this->total_with_taxes->minus($this->total_without_taxes);

        return [
            'number' => $this->number,
            'date' => $this->date?->format('Y-m-d H:i:s'),
            'is_credit_note' => $this->is_credit_note,
            'parent_number' => $this->parent_invoice?->number,
            'buyer' => $this->buyer_legal_name ?? $this->buyer_full_name,
            'buyer_registration_id' => $this->buyer_registration_id,
            'currency' => (string) $this->currency,
            'total_without_taxes' => (string) $this->total_without_taxes,
            'total_tax_amount' => (string) $totalTaxes,
            'total_with_taxes' => (string) $this->total_with_taxes,
            'taxes' => $this->global_tax_regime === null ? $this->raw_total_taxes : [
                [
                    'type' => $this->global_tax_regime,
                    'reason' => (
                        $this->global_tax_exemption_code !== null
                            ? [$this->global_tax_exemption_code]
                            : []
                    ),
                    'base' => (string) $this->total_without_taxes,
                    'breakdown' => $this->raw_global_tax_breakdown,
                ],
            ],
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    /**
     * Crée le document d'annulation d'un document existant :
     * - Un avoir, pour une facture.
     * - Une facture interne, pour un avoir refusé ou rejeté.
     *   (sa facture d'origine n'est alors plus annulée)
     *
     * @param Invoice $invoice Le document à annuler.
     * @param User    $creator L'utilisateur à l'origine de la création.
     *
     * @return Invoice Le document d'annulation créé.
     */
    public static function createCancellation(Invoice $invoice, User $creator): Invoice
    {
        $organization = Config::get('organization');

        Assert::true($invoice->is_cancellable, (
            "This document cannot be cancelled."
        ));

        // - Un encaissement se déclare contre la transmission de sa facture, et une
        //   facture annulée ne part plus : l'annuler avant de l'avoir transmise
        //   rendrait la déclaration de ses encaissements définitivement impossible.
        Assert::true(
            !$invoice->has_reporting || $invoice->payments->isEmpty() || $invoice->is_reported,
            "Cannot create a credit note for an unreported invoice that has payments.",
        );

        $buyer = $invoice->buyer;
        Assert::false($buyer->trashed(), (
            "Cannot generate a credit note for a deleted beneficiary."
        ));
        Assert::true($buyer->is_invoiceable, (
            "Some required information is missing for the beneficiary, the credit note cannot be generated."
        ));

        return dbTransaction(static function () use ($organization, $buyer, $invoice, $creator) {
            // - Verrou exclusif sur le document afin de sérialiser les annulations
            //   concurrentes (e.g. double clic) : une seule doit aboutir, les autres
            //   revérifiant l'annulabilité du document sur des données fraîches.
            $invoice = static::query()->lockForUpdate()->findOrFail($invoice->id);
            Assert::true($invoice->is_cancellable, (
                "This document cannot be cancelled."
            ));

            $sellerCountry = new Country($organization['country']);
            $isReportable = (
                $sellerCountry->mustReportInvoice($invoice) &&
                !$sellerCountry->hasExternalInvoiceReporting($invoice)
            );

            // - Si la facture parente a été rejetée, celle-ci est "mort" pour
            //   le réseau et l'avoir qui en découle doit être un avoir interne.
            //   Sauf si un paiement a été enregistré : il appelle un remboursement,
            //   et donc un avoir à part entière. Un avoir, lui, est toujours
            //   annulé via une facture interne.
            $rawParentReportingStatus = $invoice->has_reporting
                ? $invoice->reporting?->status?->status
                : null;
            $parentReportingStatus = $rawParentReportingStatus !== null
                ? InvoiceReportingStatus::from($rawParentReportingStatus)
                : null;
            $isInternal = $invoice->is_credit_note || (
                $isReportable
                && $invoice->has_reporting
                && $invoice->payments->isEmpty()
                && (
                    !$invoice->is_reported ||
                    ($parentReportingStatus?->isTerminalFailure() ?? false)
                )
            );

            $hasReporting = (
                isFeatureEnabled(Feature::EINVOICING) &&
                $isReportable &&
                !$isInternal &&
                Config::hasSubscription()
            );

            // - En transmission automatisée, une facture soumise au reporting est
            //   transmise dès sa création : son statut se décide alors à l'issue de
            //   cette transmission. En transmission manuelle, elle reste "en attente".
            $isAutoTransmitted = Config::get('invoices.transmissionMode') === InvoiceTransmissionMode::AUTO;
            $willAutoTransmit = (
                $hasReporting
                && $isAutoTransmitted
                && Config::isOrganizationIdentityVerified()
            );

            $cancellation = new static([
                'format' => $invoice->format,
                'number' => static::getNextNumber(),
                'order_number' => $invoice->order_number,
                'status' => InvoiceStatus::PENDING->value,
                'date' => CarbonImmutable::now(),
                'lang' => $invoice->lang,
                'special_mentions' => $invoice->special_mentions,

                // - Vendeur.
                'seller_legal_name' => $organization['name'],
                'seller_registration_id' => $organization['registrationId'],
                'seller_vat_number' => (
                    !$organization['isVatExempted']
                        ? $organization['vatNumber']
                        : null
                ),
                'seller_legal_type' => $organization['legalType']?->value,
                'seller_share_capital' => $organization['shareCapital'],
                'seller_activity_code' => $organization['activityCode'],
                'seller_trade_registry_city' => $organization['tradeRegistryCity'],
                'seller_street' => $organization['street'][0] ?? null,
                'seller_additional_street' => $organization['street'][1] ?? null,
                'seller_postal_code' => $organization['postalCode'],
                'seller_administrative_area' => $organization['administrativeArea'],
                'seller_locality' => $organization['locality'],
                'seller_country' => $organization['country'],
                'seller_email' => $organization['email'],
                'seller_phone' => $organization['phone'],
                'seller_routing_identifier' => (static function () use ($organization, $invoice) {
                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($invoice->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = Config::get('invoices.routingIdentifier');
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    //   (Note: ce cas n'est pas censé arriver, l'identifiant est obligatoire).
                    $registrationId = $organization['registrationId'];
                    if ($sellerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $sellerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected seller invoice routing identifier.");
                })(),

                // - Acheteur.
                'buyer_type' => $buyer->getBuyerType()->value,
                'buyer_reference' => $buyer->reference,
                'buyer_legal_name' => $buyer->getBuyerLegalName(),
                'buyer_is_public_entity' => $buyer->isBuyerPublicEntity(),
                'buyer_is_association' => $buyer->isBuyerAssociation(),
                'buyer_is_unregistered' => $buyer->isBuyerUnregistered(),
                'buyer_registration_id' => $buyer->getBuyerRegistrationId(),
                'buyer_association_identifier' => $buyer->getBuyerAssociationIdentifier(),
                'buyer_vat_number' => $buyer->getBuyerVatNumber(),
                'buyer_service_code' => $buyer->getBuyerServiceCode(),
                'buyer_first_name' => $buyer->getBuyerFirstName(),
                'buyer_last_name' => $buyer->getBuyerLastName(),
                'buyer_street' => $buyer->getBuyerAddress()->getAddressLine1(),
                'buyer_additional_street' => $buyer->getBuyerAddress()->getAddressLine2(),
                'buyer_postal_code' => $buyer->getBuyerAddress()->getPostalCode(),
                'buyer_administrative_area' => $buyer->getBuyerAddress()->getAdministrativeArea(),
                'buyer_locality' => $buyer->getBuyerAddress()->getLocality(),
                'buyer_country' => $buyer->getBuyerAddress()->getCountry(),
                'buyer_email' => $buyer->getBuyerEmail(),
                'buyer_phone' => $buyer->getBuyerPhone(),
                'buyer_routing_identifier' => (static function () use ($organization, $buyer, $invoice) {
                    // - Si ce n'est pas une entreprise, pas d'identifiant.
                    if ($buyer->getBuyerType() !== LegalEntityType::COMPANY) {
                        return null;
                    }

                    // - Un acheteur non immatriculé n'a pas d'identifiant de routage : la
                    //   transaction relève alors du e-reporting et non de la facturation
                    //   électronique routée.
                    if ($buyer->isBuyerUnregistered()) {
                        return null;
                    }

                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($invoice->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - Si ce n'est pas une transaction domestique, pas d'e-invoicing.
                    $buyerCountry = $buyer->getBuyerAddress()->getCountry();
                    if (!$sellerCountry->isSame($buyerCountry, withInherited: true)) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = $buyer->getBuyerInvoiceIdentifier();
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    $registrationId = $buyer->getBuyerRegistrationId();
                    if ($buyerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $buyerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected buyer invoice routing identifier.");
                })(),

                // - Booking (repris de la facture d'origine).
                'booking_type' => $invoice->booking_type,
                'booking_title' => $invoice->booking_title,
                'booking_reference' => $invoice->booking_reference,
                'booking_period' => $invoice->booking_period,

                // - Remise (reprise de la facture d'origine).
                'total_without_global_discount' => $invoice->total_without_global_discount,
                'global_discount_rate' => $invoice->global_discount_rate,
                'global_discount_breakdown' => $invoice->global_discount_breakdown,
                'total_global_discount' => $invoice->total_global_discount,

                // - Régime de taxe global (repris de la facture d'origine).
                'global_tax_regime' => $invoice->global_tax_regime,
                'global_tax_exemption_code' => $invoice->global_tax_exemption_code,
                'global_tax_exemption_reason' => $invoice->global_tax_exemption_reason,
                'global_tax_breakdown' => $invoice->global_tax_breakdown,

                // - Totaux (repris de la facture d'origine).
                'total_without_taxes' => $invoice->total_without_taxes,
                'total_taxes' => $invoice->total_taxes,
                'total_with_taxes' => $invoice->total_with_taxes,

                'is_credit_note' => !$invoice->is_credit_note,
                'is_internal' => $isInternal,
                'is_prepayment' => $invoice->is_prepayment,
                'is_electronic' => $sellerCountry->useElectronicInvoices(),
                'has_reporting' => $hasReporting,
                'is_vat_due_on_invoice' => $invoice->is_vat_due_on_invoice,
                'total_replacement' => $invoice->total_replacement,
                'currency' => $invoice->currency,

                // - Métadonnées.
                'metadata' => $invoice->metadata,
            ]);
            $cancellation->parentInvoice()->associate($invoice);
            $cancellation->buyer()->associate($buyer);
            $cancellation->author()->associate($creator);

            if ($invoice->booking !== null) {
                $cancellation->booking()->associate($invoice->booking);
            }

            if ($invoice->parent_estimate !== null) {
                $cancellation->parentEstimate()->associate($invoice->parent_estimate);
            }

            if (!$cancellation->save(['generateFile' => false])) {
                return false;
            }

            // - Attache le matériel à l'avoir.
            foreach ($invoice->materials as $originMaterial) {
                $invoiceMaterial = new InvoiceMaterial([
                    'material_id' => $originMaterial->material_id,
                    'name' => $originMaterial->name,
                    'reference' => $originMaterial->reference,
                    'description' => $originMaterial->description,
                    'quantity' => $originMaterial->quantity,
                    'unit_price' => $originMaterial->unit_price,
                    'degressive_rate' => $originMaterial->degressive_rate,
                    'unit_price_period' => $originMaterial->unit_price_period,
                    'total_without_discount' => $originMaterial->total_without_discount,
                    'discount_rate' => $originMaterial->discount_rate,
                    'total_discount' => $originMaterial->total_discount,
                    'total_without_taxes' => $originMaterial->total_without_taxes,
                    'tax_regime' => $originMaterial->tax_regime,
                    'tax_exemption_code' => $originMaterial->tax_exemption_code,
                    'tax_id' => $originMaterial->tax_id,
                    'taxes' => $originMaterial->taxes,
                    'unit_replacement_price' => $originMaterial->unit_replacement_price,
                    'total_replacement_price' => $originMaterial->total_replacement_price,
                    'is_hidden_on_bill' => $originMaterial->is_hidden_on_bill,
                ]);
                $cancellation->materials()->save($invoiceMaterial);
            }

            // - Attache les lignes extras à l'avoir.
            foreach ($invoice->extras as $originExtraLine) {
                $invoiceExtraLine = new InvoiceExtra([
                    'description' => $originExtraLine->description,
                    'is_service' => $originExtraLine->is_service,
                    'quantity' => $originExtraLine->quantity,
                    'unit_price' => $originExtraLine->unit_price,
                    'total_without_discount' => $originExtraLine->total_without_discount,
                    'discount_rate' => $originExtraLine->discount_rate,
                    'total_discount' => $originExtraLine->total_discount,
                    'total_without_taxes' => $originExtraLine->total_without_taxes,
                    'tax_regime' => $originExtraLine->tax_regime,
                    'tax_exemption_code' => $originExtraLine->tax_exemption_code,
                    'tax_id' => $originExtraLine->tax_id,
                    'taxes' => $originExtraLine->taxes,
                ]);
                $cancellation->extras()->save($invoiceExtraLine);
            }

            // - Rattache les factures d'acompte de la facture d'origine à l'avoir.
            if ($invoice->prepaymentInvoices->isNotEmpty()) {
                $cancellation->prepaymentInvoices()->attach(
                    $invoice->prepaymentInvoices->pluck('id'),
                );
            }

            // - On génère le PDF lié.
            $cancellation->generatePdfFile();

            // - Transmission automatique dès la création.
            if ($willAutoTransmit) {
                $isReported = $cancellation->report();

                // - L'avoir ne passe "envoyé" que si le document a quitté Loxya en direction
                //   du destinataire, ce que seul l'e-invoicing fait. En cas d'échec, il y
                //   passe tout de même pour matérialiser la tentative, ce qui le place en
                //   erreur de transmission.
                if (!$isReported || !$cancellation->has_data_reporting_only) {
                    $cancellation->status = InvoiceStatus::SENT->value;
                    if (!$cancellation->save()) {
                        throw new \RuntimeException("Unable to create the cancellation document.");
                    }
                }
            }

            // - Création de l'entrée de journalisation.
            InvoiceJournalEntry::addEntry($cancellation);

            return $cancellation->refresh();
        });
    }

    /**
     * Crée une facture (potentiellement d'acompte) à partir d'un devis.
     *
     * @param Estimate               $estimate       Le devis de référence.
     * @param Decimal|int|float|null $amount         L'éventuel montant TTC à facturer, permettant ainsi de
     *                                               générer une facture d'acompte, ou `null` pour facturer
     *                                               le solde restant en totalité.
     * @param User                   $creator        L'utilisateur à l'origine de la création.
     * @param array                  $additionalData Les données additionnelles utilisées pour la création.
     *
     * @return Invoice La facture (potentiellement d'acompte) créée.
     */
    public static function createFromEstimate(
        Estimate $estimate,
        Decimal|int|float|null $amount,
        User $creator,
        array $additionalData = [],
    ): Invoice {
        $i18n = new I18n($estimate->lang);
        $organization = Config::get('organization');

        Assert::true(
            $estimate->format >= BillingFormat::V3->value,
            "Cannot generate an invoice for a legacy estimate.",
        );
        Assert::false($estimate->trashed(), (
            "Cannot generate an invoice for a deleted estimate."
        ));
        Assert::false($estimate->is_draft, (
            "Cannot generate an invoice for a draft estimate."
        ));
        Assert::true($estimate->status !== EstimateStatus::REJECTED->value, (
            "Cannot generate an invoice for a rejected estimate."
        ));

        $buyer = $estimate->buyer;
        Assert::false($buyer->trashed(), (
            "Cannot generate an invoice for a deleted beneficiary."
        ));
        Assert::true($buyer->is_invoiceable, (
            "Some required information is missing for the beneficiary, the invoice cannot be generated."
        ));

        // - Récupération du solde du devis.
        $billedTotal = $estimate->related_invoices->reduce(
            static fn (Decimal $carry, Invoice $invoice) => (
                $invoice->is_credit_note
                    ? $carry->minus($invoice->total_with_taxes)
                    : $carry->plus($invoice->total_with_taxes)
            ),
            Decimal::zero(),
        );

        $hasActiveInvoices = $estimate->related_invoices->contains(
            static fn (Invoice $invoice) => (
                !$invoice->is_cancellation &&
                !$invoice->is_cancelled
            ),
        );

        // - S'il n'y a plus rien à facturer, on ne peut pas lier le devis.
        $remainingAmount = $estimate->total_with_taxes->minus($billedTotal);
        Assert::true(
            (
                $estimate->total_with_taxes->isZero()
                    ? ($remainingAmount->isZero() && !$hasActiveInvoices)
                    : (
                        $estimate->total_with_taxes->isPositive()
                            ? $remainingAmount->isGreaterThan(0)
                            : $remainingAmount->isLessThan(0)
                    )
            ),
            "Cannot create an invoice for a estimate with nothing left to bill.",
        );

        $isPrepayment = $amount !== null;
        Assert::false(
            $isPrepayment && $buyer->isBuyerPublicEntity(),
            "Cannot create a prepayment invoice for a public entity (B2G).",
        );
        Assert::false(
            $isPrepayment && $estimate->total_with_taxes->isNegativeOrZero(),
            "Cannot create a prepayment invoice for a negative or zero estimate.",
        );
        Assert::false(
            $isPrepayment && $estimate->has_final_invoice,
            "Cannot create a prepayment invoice for an estimate that already has a final invoice.",
        );

        $amount = $amount !== null ? Decimal::of($amount) : null;
        Assert::true(
            !$isPrepayment || $amount->toScale(2, RoundingMode::HALF_UP)->isEqualTo($amount),
            "The prepaid amount cannot have more than two decimal places.",
        );
        $amount = $amount?->toScale(2, RoundingMode::UNNECESSARY);

        Assert::true(!$isPrepayment || $amount->isPositive(), (
            "The prepaid amount cannot be negative."
        ));
        Assert::true(!$isPrepayment || $amount->isLessThan($remainingAmount), (
            "The prepaid amount cannot exceed the remaining amount, the invoice cannot be generated."
        ));

        return dbTransaction(static function () use (
            $i18n,
            $buyer,
            $estimate,
            $amount,
            $creator,
            $isPrepayment,
            $organization,
            $additionalData,
        ) {
            $prepaymentInvoices = collect(
                $isPrepayment ? [] : $estimate->related_invoices->filter(
                    static fn (Invoice $invoice) => (
                        $invoice->is_prepayment &&
                        !$invoice->is_cancellation &&
                        !$invoice->is_cancelled
                    ),
                ),
            );

            // - Si c'est une facture d'acompte, on réparti le montant
            //   de l'acompte entres les différents taux de T.V.A.
            if ($isPrepayment) {
                $totalTaxes = [];
                $totalWithTaxes = $amount->toScale(2, RoundingMode::HALF_UP);
                $totalWithoutTaxes = $totalWithTaxes;

                if (!empty($estimate->total_taxes)) {
                    // - Calcul du ratio de l'acompte sur le devis (e.g. `0.8` pour 80€ TTC sur 100€ TTC).
                    $ratio = $amount->dividedBy($estimate->total_with_taxes, 6, RoundingMode::HALF_UP);

                    $scaledTaxes = collect($estimate->total_taxes)->values()->reverse()->reduce(
                        static function (array $carry, array $tax, int $originalIndex) use ($ratio, $amount): array {
                            $isPrimaryTax = $originalIndex === 0;
                            $originalBase = $tax['base'];
                            $originalBreakdown = $tax['breakdown'];

                            if (!$isPrimaryTax) {
                                $tax['base'] = $tax['base']
                                    ->multipliedBy($ratio)
                                    ->toScale(2, RoundingMode::HALF_UP);

                                $carry['base'] = $carry['base']->plus($tax['base']);

                                if ($tax['type'] === TaxRegime::STANDARD->value) {
                                    $tax['total'] = $tax['base']
                                        ->multipliedBy(Decimal::of($tax['value'])->dividedBy(100, 5))
                                        ->toScale(2, RoundingMode::HALF_UP);

                                    $carry['total'] = $carry['total']->plus($tax['total']);
                                }
                            } else {
                                $remainder = $amount
                                    ->minus($carry['base'])
                                    ->minus($carry['total']);

                                if ($tax['type'] === TaxRegime::STANDARD->value) {
                                    $tax['base'] = $remainder->dividedBy(
                                        Decimal::one()->plus(Decimal::of($tax['value'])->dividedBy(100, 5)),
                                        2,
                                        RoundingMode::HALF_UP,
                                    );
                                    $tax['total'] = $remainder->minus($tax['base']);

                                    $carry['total'] = $carry['total']->plus($tax['total']);
                                } else {
                                    $tax['base'] = $remainder
                                        ->toScale(2, RoundingMode::HALF_UP);
                                }

                                $carry['base'] = $carry['base']->plus($tax['base']);
                            }
                            $taxTotal = $tax['total'] ?? Decimal::zero()->toScale(2);

                            // - Ventilation par nature reportée sur la nouvelle
                            //   base au prorata de l'entrée d'origine.
                            $serviceBase = $originalBase->isZero() ? $tax['base'] : (
                                $tax['base']
                                    ->multipliedBy($originalBreakdown['service']['base'])
                                    ->dividedBy($originalBase, 2, RoundingMode::HALF_UP)
                            );
                            $goodsBase = $tax['base']->minus($serviceBase);

                            $serviceTotal = $tax['base']->isZero() ? $taxTotal : (
                                $taxTotal
                                    ->multipliedBy($serviceBase)
                                    ->dividedBy($tax['base'], 2, RoundingMode::HALF_UP)
                            );
                            $goodsTotal = $taxTotal->minus($serviceTotal);

                            $tax['breakdown'] = [
                                'service' => [
                                    'base' => $serviceBase,
                                    'total' => $serviceTotal,
                                ],
                                'goods' => [
                                    'base' => $goodsBase,
                                    'total' => $goodsTotal,
                                ],
                            ];

                            if (!$tax['base']->isZero()) {
                                $carry['taxes'][] = $tax;
                            }

                            return $carry;
                        },
                        [
                            'taxes' => [],
                            'base' => Decimal::zero(),
                            'total' => Decimal::zero(),
                        ],
                    );

                    $totalTaxes = array_reverse($scaledTaxes['taxes']);
                    $totalWithoutTaxes = $scaledTaxes['base'];
                    $totalWithTaxes = array_reduce(
                        $totalTaxes,
                        static fn (Decimal $carry, array $tax): Decimal => (
                            $tax['type'] === TaxRegime::STANDARD->value
                                ? $carry->plus($tax['total'])
                                : $carry
                        ),
                        $totalWithoutTaxes,
                    );
                }

            // - Sinon, si c'est une facture de solde après acompte ou une facture directe...
            } else {
                $totalTaxes = $estimate->total_taxes;
                $totalWithoutTaxes = $estimate->total_without_taxes;
                $totalWithTaxes = $estimate->total_with_taxes;

                // - .. si c'est une facture de solde après acomptes, on calcul les totaux nets.
                //   (montants du devis diminués des montants déjà facturés en acompte)
                if ($prepaymentInvoices->isNotEmpty()) {
                    $prepaidTotalWithoutTaxes = $prepaymentInvoices->reduce(
                        static fn (Decimal $carry, Invoice $invoice) => (
                            $carry->plus($invoice->total_without_taxes)
                        ),
                        Decimal::zero(),
                    );
                    $totalWithoutTaxes = $estimate->total_without_taxes
                        ->minus($prepaidTotalWithoutTaxes)
                        ->toScale(2);

                    if (!empty($estimate->total_taxes)) {
                        $prepaidTaxesByKey = [];
                        foreach ($prepaymentInvoices as $prepaymentInvoice) {
                            foreach ($prepaymentInvoice->total_taxes ?? [] as $tax) {
                                $identifier = $tax['type'] !== TaxRegime::STANDARD->value
                                    ? md5(serialize([$tax['type'], $tax['reason'] ?? []]))
                                    : md5(serialize([
                                        $tax['type'],
                                        $tax['name'] ?? null,
                                        (string) $tax['value']->toScale(3),
                                    ]));
                                if (!array_key_exists($identifier, $prepaidTaxesByKey)) {
                                    $prepaidTaxesByKey[$identifier] = $tax;
                                } else {
                                    /** @var Decimal $currentBase */
                                    $currentBase = &$prepaidTaxesByKey[$identifier]['base'];
                                    $currentBase = $currentBase->plus($tax['base']);
                                    unset($currentBase);

                                    if ($tax['type'] === TaxRegime::STANDARD->value) {
                                        /** @var Decimal $currentTotal */
                                        $currentTotal = &$prepaidTaxesByKey[$identifier]['total'];
                                        $currentTotal = $currentTotal->plus($tax['total']);
                                        unset($currentTotal);
                                    }

                                    $carriedBreakdown = &$prepaidTaxesByKey[$identifier]['breakdown'];
                                    $carriedBreakdown = [
                                        'service' => [
                                            'base' => $carriedBreakdown['service']['base']
                                                ->plus($tax['breakdown']['service']['base']),
                                            'total' => $carriedBreakdown['service']['total']
                                                ->plus($tax['breakdown']['service']['total']),
                                        ],
                                        'goods' => [
                                            'base' => $carriedBreakdown['goods']['base']
                                                ->plus($tax['breakdown']['goods']['base']),
                                            'total' => $carriedBreakdown['goods']['total']
                                                ->plus($tax['breakdown']['goods']['total']),
                                        ],
                                    ];
                                    unset($carriedBreakdown);
                                }
                            }
                        }

                        $totalTaxes = array_values(array_filter(array_map(
                            static function (array $tax) use ($prepaidTaxesByKey): ?array {
                                $identifier = $tax['type'] !== TaxRegime::STANDARD->value
                                    ? md5(serialize([$tax['type'], $tax['reason'] ?? []]))
                                    : md5(serialize([
                                        $tax['type'],
                                        $tax['name'] ?? null,
                                        (string) $tax['value']->toScale(3),
                                    ]));

                                // - Si cette taxe n'a pas été prépayée, on garde sa valeur originale.
                                $prepaymentTax = $prepaidTaxesByKey[$identifier] ?? null;
                                if ($prepaymentTax === null) {
                                    return $tax;
                                }

                                // - Sinon, on diminue les montants des valeurs déjà payées.
                                $tax['base'] = $tax['base']
                                    ->minus($prepaymentTax['base'])
                                    ->toScale(2);

                                if ($tax['type'] === TaxRegime::STANDARD->value) {
                                    $tax['total'] = $tax['total']
                                        ->minus($prepaymentTax['total'])
                                        ->toScale(2);
                                }

                                // - Ventilation par nature, moins la part déjà facturée en acompte.
                                $serviceBase = $tax['breakdown']['service']['base']
                                    ->minus($prepaymentTax['breakdown']['service']['base'])
                                    ->toScale(2);
                                $goodsBase = $tax['base']->minus($serviceBase);

                                $serviceTotal = $tax['breakdown']['service']['total']
                                    ->minus($prepaymentTax['breakdown']['service']['total'])
                                    ->toScale(2);
                                $goodsTotal = ($tax['total'] ?? Decimal::zero()->toScale(2))
                                    ->minus($serviceTotal);

                                $tax['breakdown'] = [
                                    'service' => [
                                        'base' => $serviceBase,
                                        'total' => $serviceTotal,
                                    ],
                                    'goods' => [
                                        'base' => $goodsBase,
                                        'total' => $goodsTotal,
                                    ],
                                ];

                                // - Si la taxe a été intégralement prépayée, on la retire.
                                $isNull = (
                                    $tax['base']->isZero() &&
                                    (
                                        $tax['type'] !== TaxRegime::STANDARD->value ||
                                        $tax['total']->isZero()
                                    )
                                );
                                return !$isNull ? $tax : null;
                            },
                            $estimate->total_taxes,
                        )));
                    }

                    $totalWithTaxes = array_reduce(
                        $totalTaxes ?? [],
                        static fn (Decimal $carry, array $tax): Decimal => (
                            $tax['type'] === TaxRegime::STANDARD->value
                                ? $carry->plus($tax['total'])
                                : $carry
                        ),
                        $totalWithoutTaxes,
                    );
                }
            }

            $sellerCountry = new Country($organization['country']);
            $hasReporting = (
                isFeatureEnabled(Feature::EINVOICING) &&
                $sellerCountry->mustReportInvoice($estimate) &&
                !$sellerCountry->hasExternalInvoiceReporting($estimate) &&
                Config::hasSubscription()
            );

            // - En transmission automatisée, une facture soumise au reporting est
            //   transmise dès sa création : son statut se décide alors à l'issue de
            //   cette transmission. En transmission manuelle, elle reste "en attente".
            $isAutoTransmitted = Config::get('invoices.transmissionMode') === InvoiceTransmissionMode::AUTO;
            $willAutoTransmit = (
                $hasReporting
                && $isAutoTransmitted
                && Config::isOrganizationIdentityVerified()
            );

            // - On ajuste le breakdown du regime global, s'il existe, en fonction de la facture.
            $globalTaxBreakdown = $estimate->global_tax_breakdown;
            if ($globalTaxBreakdown !== null) {
                $serviceBase = $estimate->total_without_taxes->isZero() ? $totalWithoutTaxes : (
                    $totalWithoutTaxes
                        ->multipliedBy($globalTaxBreakdown['service']['base'])
                        ->dividedBy($estimate->total_without_taxes, 2, RoundingMode::HALF_UP)
                );
                $globalTaxBreakdown = [
                    'service' => [
                        'base' => $serviceBase,
                        'total' => Decimal::zero()->toScale(2),
                    ],
                    'goods' => [
                        'base' => $totalWithoutTaxes->minus($serviceBase),
                        'total' => Decimal::zero()->toScale(2),
                    ],
                ];
            }

            $invoice = new static([
                'format' => $estimate->format,
                'number' => static::getNextNumber(),
                'status' => InvoiceStatus::PENDING->value,
                'date' => CarbonImmutable::now(),
                'lang' => $estimate->lang,
                'special_mentions' => $estimate->special_mentions,

                // - Vendeur.
                'seller_legal_name' => $organization['name'],
                'seller_registration_id' => $organization['registrationId'],
                'seller_vat_number' => (
                    !$organization['isVatExempted']
                        ? $organization['vatNumber']
                        : null
                ),
                'seller_legal_type' => $organization['legalType']?->value,
                'seller_share_capital' => $organization['shareCapital'],
                'seller_activity_code' => $organization['activityCode'],
                'seller_trade_registry_city' => $organization['tradeRegistryCity'],
                'seller_street' => $organization['street'][0] ?? null,
                'seller_additional_street' => $organization['street'][1] ?? null,
                'seller_postal_code' => $organization['postalCode'],
                'seller_administrative_area' => $organization['administrativeArea'],
                'seller_locality' => $organization['locality'],
                'seller_country' => $organization['country'],
                'seller_email' => $organization['email'],
                'seller_phone' => $organization['phone'],
                'seller_routing_identifier' => (static function () use ($organization, $estimate) {
                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($estimate->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = Config::get('invoices.routingIdentifier');
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    //   (Note: ce cas n'est pas censé arriver, l'identifiant est obligatoire).
                    $registrationId = $organization['registrationId'];
                    if ($sellerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $sellerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected seller invoice routing identifier.");
                })(),

                // - Acheteur.
                'buyer_type' => $buyer->getBuyerType()->value,
                'buyer_reference' => $buyer->reference,
                'buyer_legal_name' => $buyer->getBuyerLegalName(),
                'buyer_is_public_entity' => $buyer->isBuyerPublicEntity(),
                'buyer_is_association' => $buyer->isBuyerAssociation(),
                'buyer_is_unregistered' => $buyer->isBuyerUnregistered(),
                'buyer_registration_id' => $buyer->getBuyerRegistrationId(),
                'buyer_association_identifier' => $buyer->getBuyerAssociationIdentifier(),
                'buyer_vat_number' => $buyer->getBuyerVatNumber(),
                'buyer_service_code' => $buyer->getBuyerServiceCode(),
                'buyer_first_name' => $buyer->getBuyerFirstName(),
                'buyer_last_name' => $buyer->getBuyerLastName(),
                'buyer_street' => $buyer->getBuyerAddress()->getAddressLine1(),
                'buyer_additional_street' => $buyer->getBuyerAddress()->getAddressLine2(),
                'buyer_postal_code' => $buyer->getBuyerAddress()->getPostalCode(),
                'buyer_administrative_area' => $buyer->getBuyerAddress()->getAdministrativeArea(),
                'buyer_locality' => $buyer->getBuyerAddress()->getLocality(),
                'buyer_country' => $buyer->getBuyerAddress()->getCountry(),
                'buyer_email' => $buyer->getBuyerEmail(),
                'buyer_phone' => $buyer->getBuyerPhone(),
                'buyer_routing_identifier' => (static function () use ($organization, $buyer, $estimate) {
                    // - Si ce n'est pas une entreprise, pas d'identifiant.
                    if ($buyer->getBuyerType() !== LegalEntityType::COMPANY) {
                        return null;
                    }

                    // - Un acheteur non immatriculé n'a pas d'identifiant de routage : la
                    //   transaction relève alors du e-reporting et non de la facturation
                    //   électronique routée.
                    if ($buyer->isBuyerUnregistered()) {
                        return null;
                    }

                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($estimate->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - Si ce n'est pas une transaction domestique, pas d'e-invoicing.
                    $buyerCountry = $buyer->getBuyerAddress()->getCountry();
                    if (!$sellerCountry->isSame($buyerCountry, withInherited: true)) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = $buyer->getBuyerInvoiceIdentifier();
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    $registrationId = $buyer->getBuyerRegistrationId();
                    if ($buyerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $buyerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected buyer invoice routing identifier.");
                })(),

                // - Booking (repris du devis).
                'booking_type' => $estimate->booking_type,
                'booking_title' => $estimate->booking_title,
                'booking_reference' => $estimate->booking_reference,
                'booking_period' => $estimate->booking_period,

                // - Remise globale.
                'total_without_global_discount' => (
                    !$isPrepayment
                        ? $estimate->total_without_global_discount
                        : $totalWithoutTaxes
                ),
                'global_discount_rate' => (
                    !$isPrepayment
                        ? $estimate->global_discount_rate
                        : Decimal::zero()
                ),
                'global_discount_breakdown' => (
                    !$isPrepayment
                        ? $estimate->global_discount_breakdown
                        : null
                ),
                'total_global_discount' => (
                    !$isPrepayment
                        ? $estimate->total_global_discount
                        : Decimal::zero()
                ),

                // - Régime de taxe global (repris du devis).
                'global_tax_regime' => $estimate->global_tax_regime,
                'global_tax_exemption_code' => $estimate->global_tax_exemption_code,
                'global_tax_exemption_reason' => $estimate->global_tax_exemption_reason,
                'global_tax_breakdown' => $globalTaxBreakdown,

                // - Totaux.
                'total_without_taxes' => $totalWithoutTaxes,
                'total_taxes' => !empty($totalTaxes) ? $totalTaxes : null,
                'total_with_taxes' => $totalWithTaxes,

                'is_prepayment' => $isPrepayment,
                'is_credit_note' => false,
                'is_electronic' => $sellerCountry->useElectronicInvoices(),
                'has_reporting' => $hasReporting,
                'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
                'total_replacement' => !$isPrepayment ? $estimate->total_replacement : null,
                'currency' => $estimate->currency,

                // - Métadonnées.
                'metadata' => !$isPrepayment ? $estimate->metadata : null,

                // - Données personnalisables.
                ...Arr::only($additionalData, [
                    'lang',
                    'due_date',
                    'order_number',
                    'special_mentions',
                ]),
            ]);

            // - Si aucune date d'échéance n'est définie, on fige les
            //   conditions de paiement globales dans la facture.
            if ($invoice->due_date === null) {
                $invoice->due_delay = Config::get('invoices.paymentTermDays') ?? 0;
            }

            $invoice->parentEstimate()->associate($estimate);
            $invoice->buyer()->associate($buyer);
            $invoice->author()->associate($creator);

            if ($estimate->booking !== null) {
                $invoice->booking()->associate($estimate->booking);
            }

            if (!$invoice->save(['generateFile' => false])) {
                return false;
            }

            // - Si c'est une facture de solde, on reprend l'intégralité du devis,
            //   sinon on utilise des lignes d'acompte synthétiques.
            if (!$isPrepayment) {
                // - Attache le matériel à la facture.
                foreach ($estimate->materials as $estimateMaterial) {
                    $invoiceMaterial = new InvoiceMaterial([
                        'material_id' => $estimateMaterial->material_id,
                        'name' => $estimateMaterial->name,
                        'reference' => $estimateMaterial->reference,
                        'description' => $estimateMaterial->description,
                        'quantity' => $estimateMaterial->quantity,
                        'unit_price' => $estimateMaterial->unit_price,
                        'degressive_rate' => $estimateMaterial->degressive_rate,
                        'unit_price_period' => $estimateMaterial->unit_price_period,
                        'total_without_discount' => $estimateMaterial->total_without_discount,
                        'discount_rate' => $estimateMaterial->discount_rate,
                        'total_discount' => $estimateMaterial->total_discount,
                        'total_without_taxes' => $estimateMaterial->total_without_taxes,
                        'tax_regime' => $estimateMaterial->tax_regime,
                        'tax_exemption_code' => $estimateMaterial->tax_exemption_code,
                        'tax_id' => $estimateMaterial->tax_id,
                        'taxes' => $estimateMaterial->taxes,
                        'unit_replacement_price' => $estimateMaterial->unit_replacement_price,
                        'total_replacement_price' => $estimateMaterial->total_replacement_price,
                        'is_hidden_on_bill' => $estimateMaterial->is_hidden_on_bill,
                    ]);
                    $invoice->materials()->save($invoiceMaterial);
                }

                // - Attache les lignes extras à la facture.
                foreach ($estimate->extras as $estimateExtra) {
                    $invoiceExtraLine = new InvoiceExtra([
                        'description' => $estimateExtra->description,
                        'is_service' => $estimateExtra->is_service,
                        'quantity' => $estimateExtra->quantity,
                        'unit_price' => $estimateExtra->unit_price,
                        'total_without_discount' => $estimateExtra->total_without_discount,
                        'discount_rate' => $estimateExtra->discount_rate,
                        'total_discount' => $estimateExtra->total_discount,
                        'total_without_taxes' => $estimateExtra->total_without_taxes,
                        'tax_regime' => $estimateExtra->tax_regime,
                        'tax_exemption_code' => $estimateExtra->tax_exemption_code,
                        'tax_id' => $estimateExtra->tax_id,
                        'taxes' => $estimateExtra->taxes,
                    ]);
                    $invoice->extras()->save($invoiceExtraLine);
                }

                // - Rattachement des factures d'acompte.
                if (!$isPrepayment && $prepaymentInvoices->isNotEmpty()) {
                    $invoice->prepaymentInvoices()->attach($prepaymentInvoices->pluck('id'));
                }
            } else {
                $description = $i18n->translate('prepayment-line', ['number' => $estimate->number]);
                if ($estimate->global_tax_regime !== null) {
                    $invoiceExtraLine = new InvoiceExtra([
                        'description' => $description,
                        'is_service' => true,
                        'quantity' => 1,
                        'unit_price' => $totalWithoutTaxes,
                        'total_without_discount' => $totalWithoutTaxes,
                        'discount_rate' => Decimal::zero(),
                        'total_discount' => Decimal::zero(),
                        'total_without_taxes' => $totalWithoutTaxes,
                        'tax_regime' => null,
                        'tax_exemption_code' => null,
                        'taxes' => null,
                    ]);
                    $invoice->extras()->save($invoiceExtraLine);
                } else {
                    foreach ($totalTaxes as $tax) {
                        $invoiceExtraLine = new InvoiceExtra([
                            'description' => $description,
                            'is_service' => true,
                            'quantity' => 1,
                            'unit_price' => $tax['base'],
                            'total_without_discount' => $tax['base'],
                            'discount_rate' => Decimal::zero(),
                            'total_discount' => Decimal::zero(),
                            'total_without_taxes' => $tax['base'],
                            'tax_regime' => $tax['type'],
                            'tax_exemption_code' => (
                                $tax['type'] !== TaxRegime::STANDARD->value
                                    ? (count($tax['reason'] ?? []) === 1 ? current($tax['reason']) : null)
                                    : null
                            ),
                            'taxes' => $tax['type'] !== TaxRegime::STANDARD->value ? null : [
                                array_key_exists('name', $tax)
                                    ? ['name' => $tax['name'], 'value' => $tax['value']]
                                    : ['value' => $tax['value']],
                            ],
                        ]);
                        $invoice->extras()->save($invoiceExtraLine);
                    }
                }
            }

            // - On génère le PDF lié.
            $invoice->generatePdfFile();

            // - Transmission automatique dès la création.
            if ($willAutoTransmit) {
                $isReported = $invoice->report();

                // - L'avoir ne passe "envoyé" que si le document a quitté Loxya en direction
                //   du destinataire, ce que seul l'e-invoicing fait. En cas d'échec, il y
                //   passe tout de même pour matérialiser la tentative, ce qui le place en
                //   erreur de transmission.
                if (!$isReported || !$invoice->has_data_reporting_only) {
                    $invoice->status = InvoiceStatus::SENT->value;
                    if (!$invoice->save()) {
                        throw new \RuntimeException("Unable to create the invoice.");
                    }
                }
            }

            // - Création de l'entrée de journalisation.
            InvoiceJournalEntry::addEntry($invoice);

            $estimate->unsetRelation('relatedInvoices');
            return $invoice->refresh();
        });
    }

    /**
     * Crée une facture "from scratch" (sans booking lié).
     *
     * @param Beneficiary $buyer   Le bénéficiaire / acheteur de la facture.
     * @param array       $data    Les données de la facture (lignes, dates, etc.).
     * @param User        $creator L'utilisateur à l'origine de la création.
     *
     * @return Invoice La facture créée.
     */
    public static function createFromScratch(Beneficiary $buyer, array $data, User $creator): Invoice
    {
        $organization = Config::get('organization');

        Assert::false($buyer->trashed(), (
            "Cannot generate an invoice for a deleted beneficiary."
        ));
        Assert::true($buyer->is_invoiceable, (
            "Some required information is missing for the beneficiary, the invoice cannot be generated."
        ));

        // - Validation de la structure des données.
        $amountCheck = static function (mixed $value): bool {
            if (!V::floatVal()->validate($value)) {
                return false;
            }
            $value = Decimal::of($value);
            return (
                $value->isGreaterThan(-1_000_000_000_000) &&
                $value->isLessThan(1_000_000_000_000) &&
                $value->getScale() <= 2
            );
        };
        $rateCheck = static function (mixed $value, int $precision = 4): bool {
            if (!V::floatVal()->validate($value)) {
                return false;
            }
            $value = Decimal::of($value);
            return (
                $value->isGreaterThanOrEqualTo(0) &&
                $value->isLessThanOrEqualTo(100) &&
                $value->getScale() <= $precision
            );
        };
        $schema = V::schemaStrict(
            new Rule\Key('lang', null, false),
            new Rule\Key('due_date', null, false),
            new Rule\Key('order_number', null, false),
            new Rule\Key('lines', (
                V::arrayType()->notEmpty()->each(V::schemaStrict(
                    new Rule\Key('uuid', V::uuid()),
                    new Rule\Key('is_service', V::boolType()),
                    new Rule\Key('description'),
                    new Rule\Key('quantity', V::intVal()->min(1)),
                    new Rule\Key('unit_price', V::custom($amountCheck)),
                    new Rule\Key('discount_rate', V::custom($rateCheck)),
                    new Rule\Key('tax_regime', V::nullable(V::enumValue(TaxRegime::class))),
                    new Rule\Key('tax_exemption_code', V::nullable(V::custom(static fn ($value) => (
                        V::stringType()->validate($value) &&
                        VatExemptionCodeFactory::tryFrom($value) !== null
                    )))),
                    new Rule\Key('tax_id', V::nullable(V::custom(static fn ($value) => (
                        V::intVal()->validate($value) &&
                        Tax::includes($value)
                    )))),
                    new Rule\Key('taxes', ...[
                        V::nullable(V::arrayType()->each(V::schemaStrict(
                            new Rule\Key('name', V::notEmpty()->length(1, 30), false),
                            new Rule\Key('value', V::custom($rateCheck, 3)),
                        ))),
                        false,
                    ]),
                ))
            )),
            new Rule\Key('global_discount_rate', V::custom($rateCheck)),
            new Rule\Key('special_mentions', null, false),
        );
        $schema->assert($data, true);

        // - Régime de taxe global.
        $isVatExempted = (bool) ($organization['isVatExempted'] ?? false);
        $hasGlobalExemptionReason = (
            ($organization['vatExemptionCode'] ?? null) !== null ||
            ($organization['vatExemptionReason'] ?? null) !== null
        );
        $globalTaxRegime = !$isVatExempted ? null : (
            $hasGlobalExemptionReason
                ? TaxRegime::EXEMPTED->value
                : TaxRegime::OUT_OF_SCOPE->value
        );
        $globalTaxExemptionCode = $isVatExempted
            ? ($organization['vatExemptionCode']?->value ?? null)
            : null;
        $globalTaxExemptionReason = $isVatExempted
            ? ($organization['vatExemptionReason'] ?? null)
            : null;

        // - Lignes de la facture.
        $linesData = collect($data['lines'])->map(
            static function (array $datum) use ($globalTaxRegime): array {
                $totalWithoutDiscount = Decimal::of($datum['unit_price'])
                    ->multipliedBy((int) $datum['quantity'])
                    ->toScale(2, RoundingMode::HALF_UP);

                $totalDiscount = $totalWithoutDiscount
                    ->multipliedBy(Decimal::of($datum['discount_rate'])->dividedBy(100, 6))
                    ->toScale(2, RoundingMode::HALF_UP);

                $totalWithoutTaxes = $totalWithoutDiscount
                    ->minus($totalDiscount)
                    ->toScale(2, RoundingMode::UNNECESSARY);

                // - Détails des taxes.
                if (array_key_exists('taxes', $datum)) {
                    $taxes = $datum['taxes'] === null ? null : (
                        array_map(
                            static fn (array $tax) => array_replace($tax, [
                                'value' => Decimal::of($tax['value']),
                            ]),
                            $datum['taxes'],
                        )
                    );
                } elseif ($globalTaxRegime === null && $datum['tax_regime'] === TaxRegime::STANDARD->value) {
                    $taxes = $datum['tax_id'] !== null
                        ? Tax::find($datum['tax_id'])?->asFlatArray()
                        : null;
                } else {
                    $taxes = null;
                }

                return array_replace($datum, [
                    'uuid' => Str::rawUuid(),
                    'total_without_discount' => $totalWithoutDiscount,
                    'total_discount' => $totalDiscount,
                    'total_without_taxes' => $totalWithoutTaxes,
                    'taxes' => $taxes,
                ]);
            },
        );

        $totalWithoutGlobalDiscount = $linesData
            ->reduce(
                static fn (Decimal $currentTotal, array $line) => (
                    // NOTE: On prend bien ici le total AVEC remise de chaque ligne car
                    //       cet attribut retourne le total sans remise GLOBALE uniquement.
                    $currentTotal->plus($line['total_without_taxes'])
                ),
                Decimal::zero(),
            )
            ->toScale(2, RoundingMode::UNNECESSARY);

        $globalDiscountRate = Decimal::of($data['global_discount_rate']);
        if ($globalTaxRegime !== null) {
            // - Base de la remise globale.
            $globalDiscountBase = $linesData
                ->reduce(
                    static fn (Decimal $currentTotal, array $line) => (
                        // - Pas de remise sur une ligne négative.
                        $currentTotal->plus(Decimal::max($line['total_without_taxes'], 0))
                    ),
                    Decimal::zero(),
                )
                ->toScale(2, RoundingMode::UNNECESSARY);

            if ($globalDiscountBase->isLessThanOrEqualTo(0) || $globalDiscountRate->isZero()) {
                $globalDiscountBreakdown = [];
            } else {
                $globalDiscountValue = $globalDiscountBase
                    ->multipliedBy($globalDiscountRate->dividedBy(100, 6))
                    ->toScale(2, RoundingMode::HALF_UP);

                $globalDiscountTotal = $globalDiscountBase
                    ->minus($globalDiscountValue)
                    ->toScale(2, RoundingMode::UNNECESSARY);

                $globalDiscountBreakdown = [[
                    'base' => $globalDiscountBase,
                    'value' => $globalDiscountValue,
                    'total' => $globalDiscountTotal,
                    'tax' => [
                        'type' => $globalTaxRegime,
                        'reason' => $globalTaxExemptionCode !== null
                            ? [$globalTaxExemptionCode]
                            : [],
                    ],
                ]];
            }
            $totalTaxes = null;
        } else {
            $buildBreakdown = static function (bool $raw) use ($linesData, $globalDiscountRate): array {
                if (!$raw && $globalDiscountRate->isZero()) {
                    return [];
                }
                $globalDiscountRateRatio = $globalDiscountRate->dividedBy(100, 6);

                $groups = [];
                foreach ($linesData as $line) {
                    $isService = $line['is_service'];
                    $isDeduction = $line['total_without_taxes']->isNegative();

                    // - Pas de remise sur une ligne négative.
                    if (!$raw && $line['total_without_taxes']->isLessThanOrEqualTo(0)) {
                        continue;
                    }

                    //
                    // -- Discount breakdown
                    //

                    $taxes = collect($line['taxes'] ?? [])
                        ->sort(static fn ($a, $b) => (
                            Decimal::of($a['value'])->compareTo($b['value'])
                        ))
                        ->values()
                        ->all();

                    // - Exemptions "explicites" ou la ligne n'a pas de taxe à taux définie
                    //   avec un régime standard, si c'est le cas, la remise globale s'applique
                    //   sur une exemption.
                    if ($line['tax_regime'] !== TaxRegime::STANDARD->value || empty($taxes)) {
                        [$regime, $exemptionCode] = $line['tax_regime'] !== TaxRegime::STANDARD->value
                            ? [$line['tax_regime'], $line['tax_exemption_code']]
                            : [TaxRegime::EXEMPTED->value, null];

                        // - À partir du format V4, chaque motif d'exemption a sa propre ligne de
                        //   taxe (ventilation) ; avant, les motifs d'un même régime sont regroupés.
                        $identifier = BillingFormat::current()->value >= BillingFormat::V4->value
                            ? md5(serialize([$regime, $exemptionCode]))
                            : $regime;

                        if (!array_key_exists($identifier, $groups)) {
                            $groups[$identifier] = [
                                'base' => Decimal::zero(),
                                'service' => Decimal::zero(),
                                'deduction' => Decimal::zero(),
                                'tax' => [
                                    'type' => $regime,
                                    'reason' => [],
                                ],
                            ];
                        }
                        $group = &$groups[$identifier];

                        if ($exemptionCode !== null && !in_array($exemptionCode, $group['tax']['reason'], true)) {
                            $group['tax']['reason'][] = $exemptionCode;
                        }

                        $group['base'] = $group['base']
                            ->plus($line['total_without_taxes']);

                        if ($isService) {
                            $group['service'] = $group['service']
                                ->plus($line['total_without_taxes']);
                        }

                        if ($isDeduction) {
                            $group['deduction'] = $group['deduction']
                                ->plus($line['total_without_taxes']);
                        }

                        continue;
                    }

                    $identifier = md5(serialize([
                        $line['tax_regime'],
                        ...array_map(
                            static fn (array $tax) => [
                                $tax['name'] ?? null,
                                (string) $tax['value']->toScale(3, RoundingMode::UNNECESSARY),
                            ],
                            $taxes,
                        ),
                    ]));
                    if (!array_key_exists($identifier, $groups)) {
                        $groups[$identifier] = [
                            'base' => Decimal::zero(),
                            'service' => Decimal::zero(),
                            'deduction' => Decimal::zero(),
                            'tax' => count($taxes) <= 1
                                ? array_merge(Arr::first($taxes), ['type' => $line['tax_regime']])
                                : array_map(
                                    static fn (array $tax) => (
                                        array_merge($tax, ['type' => $line['tax_regime']])
                                    ),
                                    $taxes,
                                ),
                        ];
                    }
                    $group = &$groups[$identifier];

                    $group['base'] = $group['base']
                        ->plus($line['total_without_taxes']);

                    if ($isService) {
                        $group['service'] = $group['service']
                            ->plus($line['total_without_taxes']);
                    }

                    if ($isDeduction) {
                        $group['deduction'] = $group['deduction']
                            ->plus($line['total_without_taxes']);
                    }
                }

                $groups = collect($groups)
                    ->map(static function (array $group) use ($globalDiscountRateRatio, $raw) {
                        $base = $group['base']->toScale(2, RoundingMode::UNNECESSARY);

                        // - On récupère la base brute en ré-integrant les déductions.
                        //   (donc on obtient la somme des lignes positives uniquement)
                        $rawBase = $base->minus($group['deduction']);

                        $value = $rawBase
                            ->multipliedBy($globalDiscountRateRatio)
                            ->toScale(2, RoundingMode::HALF_UP);

                        $total = $base
                            ->minus($value)
                            ->toScale(2, RoundingMode::UNNECESSARY);

                        $result = [
                            'base' => $base,
                            'value' => $value,
                            'total' => $total,
                            'tax' => $group['tax'],
                        ];

                        // - Ventilation par nature.
                        if ($raw) {
                            // - On calcul la base de service en partant de son montant réel
                            //   sur la base brute puis en ramenant sur le total après remise.
                            $serviceBase = $rawBase->isZero() ? $total : (
                                $total
                                    ->multipliedBy($group['service']->minus($group['deduction']))
                                    ->dividedBy($rawBase, 2, RoundingMode::HALF_UP)
                            );

                            $result['breakdown'] = [
                                'service' => $serviceBase,
                                'goods' => $total->minus($serviceBase),
                            ];
                        }

                        return $result;
                    })
                    ->sort(static fn ($a, $b) => (
                        Decimal::of($b['value'])->compareTo($a['value'])
                    ));

                return !$raw
                    ? $groups->values()->all()
                    : $groups->all();
            };
            $globalDiscountBreakdown = $buildBreakdown(false);

            $rawDiscountBreakdown = $buildBreakdown(true);
            $rawTaxes = collect($rawDiscountBreakdown)->reduce(
                static function (array $currentTaxes, array $group, string $groupIdentifier) {
                    // - Exemptions.
                    if (!Arr::isList($group['tax']) && $group['tax']['type'] !== TaxRegime::STANDARD->value) {
                        $currentTaxes[$groupIdentifier] = [
                            'type' => $group['tax']['type'],
                            'reason' => $group['tax']['reason'],
                            'base' => $group['total'],
                            'breakdown' => $group['breakdown'],
                        ];
                        return $currentTaxes;
                    }

                    // - Taxes normales.
                    $components = Arr::isList($group['tax']) ? $group['tax'] : [$group['tax']];
                    foreach ($components as $tax) {
                        $identifier = md5(serialize([
                            $tax['type'],
                            $tax['name'] ?? null,
                            (string) $tax['value']->toScale(3, RoundingMode::UNNECESSARY),
                        ]));
                        if (!array_key_exists($identifier, $currentTaxes)) {
                            $currentTaxes[$identifier] = array_merge($tax, [
                                'base' => Decimal::zero()->toScale(2),
                                'breakdown' => [
                                    'service' => Decimal::zero()->toScale(2),
                                    'goods' => Decimal::zero()->toScale(2),
                                ],
                            ]);
                        }
                        $currentTax = &$currentTaxes[$identifier];

                        $currentTax['base'] = $currentTax['base']
                            ->plus($group['total']);

                        $currentTax['breakdown'] = [
                            'service' => $currentTax['breakdown']['service']
                                ->plus($group['breakdown']['service']),
                            'goods' => $currentTax['breakdown']['goods']
                                ->plus($group['breakdown']['goods']),
                        ];
                    }

                    return $currentTaxes;
                },
                [],
            );

            $totalTaxes = collect($rawTaxes)
                ->map(static function (array $rawTax) {
                    if ($rawTax['type'] === TaxRegime::STANDARD->value) {
                        $rawTax['total'] = $rawTax['base']
                            ->multipliedBy(Decimal::of($rawTax['value'])->dividedBy(100, 5))
                            ->toScale(2, RoundingMode::HALF_UP);
                    }
                    $total = $rawTax['total'] ?? Decimal::zero()->toScale(2);

                    // - Ventilation par nature.
                    $serviceTotal = $rawTax['base']->isZero() ? $total : (
                        $total
                            ->multipliedBy($rawTax['breakdown']['service'])
                            ->dividedBy($rawTax['base'], 2, RoundingMode::HALF_UP)
                    );
                    $rawTax['breakdown'] = [
                        'service' => [
                            'base' => $rawTax['breakdown']['service'],
                            'total' => $serviceTotal,
                        ],
                        'goods' => [
                            'base' => $rawTax['breakdown']['goods'],
                            'total' => $total->minus($serviceTotal),
                        ],
                    ];

                    return $rawTax;
                })
                ->sort(static function ($a, $b) {
                    $aIsExemption = $a['type'] !== TaxRegime::STANDARD->value;
                    $bIsExemption = $b['type'] !== TaxRegime::STANDARD->value;
                    if ($aIsExemption || $bIsExemption) {
                        if ($aIsExemption xor $bIsExemption) {
                            return $aIsExemption ? 1 : -1;
                        }

                        // - Type.
                        $typeComparison = $a['type'] <=> $b['type'];
                        if ($typeComparison !== 0) {
                            return $typeComparison;
                        }

                        // - Raison d'exemption.
                        $aReason = collect($a['reason'] ?? [])->sort()->implode(',');
                        $bReason = collect($b['reason'] ?? [])->sort()->implode(',');
                        return $aReason <=> $bReason;
                    }

                    $result = Str::compare($a['name'] ?? '', $b['name'] ?? '', strict: true);
                    return $result === 0
                        ? Decimal::of($b['value'])->compareTo($a['value'])
                        : $result;
                })
                ->values()
                ->all();
        }

        // - Sans la ventilation de remise globale est vide c'est qu'on n'a pas
        //   pu ajouter cette remise (e.g. aucune ligne positive), la remise est
        //   donc sans objet : On ramène donc le taux à 0.
        if (empty($globalDiscountBreakdown)) {
            $globalDiscountRate = Decimal::zero();
        }

        $totalGlobalDiscount = collect($globalDiscountBreakdown)
            ->reduce(
                static fn (Decimal $total, array $item) => (
                    $total->plus($item['value'])
                ),
                Decimal::zero(),
            )
            ->toScale(2, RoundingMode::UNNECESSARY);

        $totalWithoutTaxes = $totalWithoutGlobalDiscount
            ->minus($totalGlobalDiscount)
            ->toScale(2, RoundingMode::UNNECESSARY);

        // - Ventilation par nature d'un régime global.
        $globalTaxBreakdown = null;
        if ($globalTaxRegime !== null) {
            $nature = [
                'base' => Decimal::zero(),
                'service' => Decimal::zero(),
                'deduction' => Decimal::zero(),
            ];
            foreach ($linesData as $line) {
                $isService = $line['is_service'];
                $isDeduction = $line['total_without_taxes']->isNegative();

                $nature['base'] = $nature['base']
                    ->plus($line['total_without_taxes']);

                if ($isService) {
                    $nature['service'] = $nature['service']
                        ->plus($line['total_without_taxes']);
                }

                if ($isDeduction) {
                    $nature['deduction'] = $nature['deduction']
                        ->plus($line['total_without_taxes']);
                }
            }

            // - On récupère la base brute en ré-integrant les déductions.
            //   (donc on obtient la somme des lignes positives uniquement)
            $rawBase = $nature['base']->minus($nature['deduction']);

            $totalBase = $totalWithoutTaxes;
            $serviceBase = $rawBase->isZero() ? $totalBase : (
                $totalBase
                    ->multipliedBy($nature['service']->minus($nature['deduction']))
                    ->dividedBy($rawBase, 2, RoundingMode::HALF_UP)
            );
            $goodsBase = $totalBase->minus($serviceBase);
            $globalTaxBreakdown = [
                'service' => [
                    'base' => $serviceBase,
                    'total' => Decimal::zero()->toScale(2),
                ],
                'goods' => [
                    'base' => $goodsBase,
                    'total' => Decimal::zero()->toScale(2),
                ],
            ];
        }

        $totalWithTaxes = collect($totalTaxes ?? [])
            ->reduce(
                static fn (Decimal $current, array $tax) => (
                    $tax['type'] === TaxRegime::STANDARD->value
                        ? $current->plus($tax['total'])
                        : $current
                ),
                $totalWithoutTaxes,
            )
            ->toScale(2, RoundingMode::HALF_UP);

        return dbTransaction(static function () use (
            $buyer,
            $organization,
            $creator,
            $data,
            $linesData,
            $globalDiscountRate,
            $globalTaxRegime,
            $globalTaxExemptionCode,
            $globalTaxExemptionReason,
            $globalTaxBreakdown,
            $totalWithoutGlobalDiscount,
            $globalDiscountBreakdown,
            $totalGlobalDiscount,
            $totalWithoutTaxes,
            $totalTaxes,
            $totalWithTaxes,
        ) {
            $invoice = new static([
                'status' => InvoiceStatus::DRAFT->value,
                'due_date' => $data['due_date'] ?? null,
                'order_number' => $data['order_number'] ?? null,

                // - Vendeur.
                'seller_legal_name' => $organization['name'],
                'seller_registration_id' => $organization['registrationId'],
                'seller_vat_number' => (
                    !$organization['isVatExempted']
                        ? $organization['vatNumber']
                        : null
                ),
                'seller_legal_type' => $organization['legalType']?->value,
                'seller_share_capital' => $organization['shareCapital'],
                'seller_activity_code' => $organization['activityCode'],
                'seller_trade_registry_city' => $organization['tradeRegistryCity'],
                'seller_street' => $organization['street'][0] ?? null,
                'seller_additional_street' => $organization['street'][1] ?? null,
                'seller_postal_code' => $organization['postalCode'],
                'seller_administrative_area' => $organization['administrativeArea'],
                'seller_locality' => $organization['locality'],
                'seller_country' => $organization['country'],
                'seller_email' => $organization['email'],
                'seller_phone' => $organization['phone'],
                'seller_routing_identifier' => (static function () use ($organization, $globalTaxRegime) {
                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = Config::get('invoices.routingIdentifier');
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    //   (Note: ce cas n'est pas censé arriver, l'identifiant est obligatoire).
                    $registrationId = $organization['registrationId'];
                    if ($sellerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $sellerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected seller invoice routing identifier.");
                })(),

                // - Acheteur.
                'buyer_type' => $buyer->getBuyerType()->value,
                'buyer_reference' => $buyer->reference,
                'buyer_legal_name' => $buyer->getBuyerLegalName(),
                'buyer_is_public_entity' => $buyer->isBuyerPublicEntity(),
                'buyer_is_association' => $buyer->isBuyerAssociation(),
                'buyer_is_unregistered' => $buyer->isBuyerUnregistered(),
                'buyer_registration_id' => $buyer->getBuyerRegistrationId(),
                'buyer_association_identifier' => $buyer->getBuyerAssociationIdentifier(),
                'buyer_vat_number' => $buyer->getBuyerVatNumber(),
                'buyer_service_code' => $buyer->getBuyerServiceCode(),
                'buyer_first_name' => $buyer->getBuyerFirstName(),
                'buyer_last_name' => $buyer->getBuyerLastName(),
                'buyer_street' => $buyer->getBuyerAddress()->getAddressLine1(),
                'buyer_additional_street' => $buyer->getBuyerAddress()->getAddressLine2(),
                'buyer_postal_code' => $buyer->getBuyerAddress()->getPostalCode(),
                'buyer_administrative_area' => $buyer->getBuyerAddress()->getAdministrativeArea(),
                'buyer_locality' => $buyer->getBuyerAddress()->getLocality(),
                'buyer_country' => $buyer->getBuyerAddress()->getCountry(),
                'buyer_email' => $buyer->getBuyerEmail(),
                'buyer_phone' => $buyer->getBuyerPhone(),
                'buyer_routing_identifier' => (static function () use ($organization, $buyer, $globalTaxRegime) {
                    // - Si ce n'est pas une entreprise, pas d'identifiant.
                    if ($buyer->getBuyerType() !== LegalEntityType::COMPANY) {
                        return null;
                    }

                    // - Un acheteur non immatriculé n'a pas d'identifiant de routage : la
                    //   transaction relève alors du e-reporting et non de la facturation
                    //   électronique routée.
                    if ($buyer->isBuyerUnregistered()) {
                        return null;
                    }

                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($globalTaxRegime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - Si ce n'est pas une transaction domestique, pas d'e-invoicing.
                    $buyerCountry = $buyer->getBuyerAddress()->getCountry();
                    if (!$sellerCountry->isSame($buyerCountry, withInherited: true)) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = $buyer->getBuyerInvoiceIdentifier();
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    $registrationId = $buyer->getBuyerRegistrationId();
                    if ($buyerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $buyerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected buyer invoice routing identifier.");
                })(),

                // - Remise.
                'total_without_global_discount' => $totalWithoutGlobalDiscount,
                'global_discount_rate' => $globalDiscountRate,
                'global_discount_breakdown' => $globalDiscountBreakdown,
                'total_global_discount' => $totalGlobalDiscount,

                // - Régime de taxe global.
                'global_tax_regime' => $globalTaxRegime,
                'global_tax_exemption_code' => $globalTaxExemptionCode,
                'global_tax_exemption_reason' => $globalTaxExemptionReason,
                'global_tax_breakdown' => $globalTaxBreakdown,

                // - Totaux.
                'total_without_taxes' => $totalWithoutTaxes,
                'total_taxes' => $totalTaxes,
                'total_with_taxes' => $totalWithTaxes,

                'is_prepayment' => false,
                'is_credit_note' => false,
                'is_electronic' => (new Country($organization['country']))->useElectronicInvoices(),
                'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
                'special_mentions' => $data['special_mentions'] ?? null,
                'currency' => Config::get('currency'),
                'lang' => $data['lang'] ?? (
                    $buyer->user?->language
                        ?? Config::get('defaultLang')
                ),
            ]);

            // - Si aucune date d'échéance n'est définie, on fige les
            //   conditions de paiement globales dans la facture.
            if ($invoice->due_date === null) {
                $invoice->due_delay = Config::get('invoices.paymentTermDays') ?? 0;
            }

            $invoice->buyer()->associate($buyer);
            $invoice->author()->associate($creator);

            if (!$invoice->save(['generateFile' => false])) {
                return false;
            }
            $lines = $invoice->extras()->makeMany($linesData);

            $lineErrors = $lines
                ->reject(static fn ($line) => $line->isValid())
                ->map(static fn ($line) => $line->validationErrors())
                ->all();

            if (!empty($lineErrors)) {
                throw new ValidationsException(['lines' => $lineErrors]);
            }

            // - Attache les lignes à la facture.
            $invoice->extras()->saveMany($lines);

            // - On génère le PDF lié.
            $invoice->generatePdfFile();

            return $invoice->refresh();
        });
    }

    /**
     * Crée une facture à partir d'un événement.
     *
     * @param Event  $booking        L'événement à facturer.
     * @param User   $creator        L'utilisateur à l'origine de la création.
     * @param array  $additionalData Les données additionnelles utilisées pour la création.
     *
     * @return Invoice La facture créée.
     */
    public static function createFromBooking(
        Event $booking,
        User $creator,
        array $additionalData = [],
    ): Invoice {
        Assert::true($booking->is_billable, "Booking is not billable.");

        $organization = Config::get('organization');
        $buyer = $booking instanceof Event
            ? $booking->mainBeneficiary
            : $booking->borrower;

        Assert::notNull($buyer, (
            "A beneficiary must be defined in the booking to be able to generate an invoice."
        ));
        Assert::false($buyer->trashed(), (
            "Cannot generate an invoice for a deleted beneficiary."
        ));
        Assert::true($buyer->is_invoiceable, (
            "Some required information is missing for the beneficiary, the invoice cannot be generated."
        ));

        // - S'il n'y a pas au moins une ligne "normale", la facture ne peut pas être générée.
        $hasBillableMaterial = $booking->materials->some(
            static function (EventMaterial $bookingMaterial) {
                if ($bookingMaterial->is_hidden_on_bill) {
                    $isFree = (
                        $bookingMaterial->unit_price->isZero() &&
                        $bookingMaterial->total_without_taxes->isZero()
                    );
                    if ($isFree) {
                        return false;
                    }
                }
                return true;
            },
        );
        $hasBillableExtra = $booking->extras->isNotEmpty();
        Assert::true($hasBillableMaterial || $hasBillableExtra, (
            "The booking must contain at least one material or line for an invoice to be generated."
        ));

        return dbTransaction(static function () use ($organization, $booking, $buyer, $creator, $additionalData) {
            $lang = $buyer->user?->language ?? Config::get('defaultLang');
            $i18n = new I18n($lang);

            // - Si la ventilation de remise globale est vide c'est qu'on n'a pas
            //   pu ajouter cette remise (e.g. aucune ligne positive), la remise est
            //   donc sans objet : On ramène donc le taux à 0.
            $globalDiscountRate = !empty($booking->global_discount_breakdown)
                ? $booking->global_discount_rate
                : Decimal::zero();

            $invoice = new static([
                'status' => InvoiceStatus::DRAFT->value,

                // - Vendeur.
                'seller_legal_name' => $organization['name'],
                'seller_registration_id' => $organization['registrationId'],
                'seller_vat_number' => (
                    !$organization['isVatExempted']
                        ? $organization['vatNumber']
                        : null
                ),
                'seller_legal_type' => $organization['legalType']?->value,
                'seller_share_capital' => $organization['shareCapital'],
                'seller_activity_code' => $organization['activityCode'],
                'seller_trade_registry_city' => $organization['tradeRegistryCity'],
                'seller_street' => $organization['street'][0] ?? null,
                'seller_additional_street' => $organization['street'][1] ?? null,
                'seller_postal_code' => $organization['postalCode'],
                'seller_administrative_area' => $organization['administrativeArea'],
                'seller_locality' => $organization['locality'],
                'seller_country' => $organization['country'],
                'seller_email' => $organization['email'],
                'seller_phone' => $organization['phone'],
                'seller_routing_identifier' => (static function () use ($organization, $booking) {
                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($booking->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = Config::get('invoices.routingIdentifier');
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    //   (Note: ce cas n'est pas censé arriver, l'identifiant est obligatoire).
                    $registrationId = $organization['registrationId'];
                    if ($sellerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $sellerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected seller invoice routing identifier.");
                })(),

                // - Acheteur.
                'buyer_type' => $buyer->getBuyerType()->value,
                'buyer_reference' => $buyer->reference,
                'buyer_legal_name' => $buyer->getBuyerLegalName(),
                'buyer_is_public_entity' => $buyer->isBuyerPublicEntity(),
                'buyer_is_association' => $buyer->isBuyerAssociation(),
                'buyer_is_unregistered' => $buyer->isBuyerUnregistered(),
                'buyer_registration_id' => $buyer->getBuyerRegistrationId(),
                'buyer_association_identifier' => $buyer->getBuyerAssociationIdentifier(),
                'buyer_vat_number' => $buyer->getBuyerVatNumber(),
                'buyer_service_code' => $buyer->getBuyerServiceCode(),
                'buyer_first_name' => $buyer->getBuyerFirstName(),
                'buyer_last_name' => $buyer->getBuyerLastName(),
                'buyer_street' => $buyer->getBuyerAddress()->getAddressLine1(),
                'buyer_additional_street' => $buyer->getBuyerAddress()->getAddressLine2(),
                'buyer_postal_code' => $buyer->getBuyerAddress()->getPostalCode(),
                'buyer_administrative_area' => $buyer->getBuyerAddress()->getAdministrativeArea(),
                'buyer_locality' => $buyer->getBuyerAddress()->getLocality(),
                'buyer_country' => $buyer->getBuyerAddress()->getCountry(),
                'buyer_email' => $buyer->getBuyerEmail(),
                'buyer_phone' => $buyer->getBuyerPhone(),
                'buyer_routing_identifier' => (static function () use ($organization, $buyer, $booking) {
                    // - Si ce n'est pas une entreprise, pas d'identifiant.
                    if ($buyer->getBuyerType() !== LegalEntityType::COMPANY) {
                        return null;
                    }

                    // - Un acheteur non immatriculé n'a pas d'identifiant de routage : la
                    //   transaction relève alors du e-reporting et non de la facturation
                    //   électronique routée.
                    if ($buyer->isBuyerUnregistered()) {
                        return null;
                    }

                    // - Si le pays du vendeur n'utilise pas la facturation électronique, pas d'identifiant.
                    $sellerCountry = new Country($organization['country']);
                    if (!$sellerCountry->useElectronicInvoices()) {
                        return null;
                    }

                    // - Si la transaction est hors-champ d'application de la T.V.A., pas de e-invoicing.
                    if ($booking->global_tax_regime === TaxRegime::OUT_OF_SCOPE->value) {
                        return null;
                    }

                    // - Si ce n'est pas une transaction domestique, pas d'e-invoicing.
                    $buyerCountry = $buyer->getBuyerAddress()->getCountry();
                    if (!$sellerCountry->isSame($buyerCountry, withInherited: true)) {
                        return null;
                    }

                    // - S'il y a un identifiant explicite, on l'utilise.
                    $identifier = $buyer->getBuyerInvoiceIdentifier();
                    if ($identifier !== null) {
                        return $identifier;
                    }

                    // - Sinon, si c'est possible on déduit l'identifiant.
                    $registrationId = $buyer->getBuyerRegistrationId();
                    if ($buyerCountry->canInferDefaultInvoiceRoutingIdentifier() && $registrationId !== null) {
                        $identifier = $buyerCountry->inferDefaultInvoiceRoutingIdentifier($registrationId);
                        if ($identifier !== null) {
                            return $identifier;
                        }
                    }

                    // - Sinon, il y a un souci dans les données.
                    throw new \Exception("Missing expected buyer invoice routing identifier.");
                })(),

                // - Booking.
                'booking_title' => $booking instanceof Event ? $booking->title : null,
                'booking_reference' => $booking->reference,
                'booking_period' => $booking->operation_period,

                // - Remise.
                'total_without_global_discount' => $booking->total_without_global_discount,
                'global_discount_rate' => $globalDiscountRate,
                'global_discount_breakdown' => $booking->global_discount_breakdown,
                'total_global_discount' => $booking->total_global_discount,

                // - Régime de taxe global.
                'global_tax_regime' => $booking->global_tax_regime,
                'global_tax_exemption_code' => $booking->global_tax_exemption_code,
                'global_tax_exemption_reason' => $booking->global_tax_exemption_reason,
                'global_tax_breakdown' => $booking->global_tax_breakdown,

                // - Totaux.
                'total_without_taxes' => $booking->total_without_taxes,
                'total_taxes' => $booking->total_taxes,
                'total_with_taxes' => $booking->total_with_taxes,

                'is_prepayment' => false,
                'is_credit_note' => false,
                'is_electronic' => (new Country($organization['country']))->useElectronicInvoices(),
                'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
                'total_replacement' => $booking->total_replacement,
                'currency' => $booking->currency,
                'lang' => $lang,

                // - Métadonnées.
                'metadata' => (static function () use ($booking, $i18n) {
                    $properties = $booking->totalisable_properties
                        ->map(static fn (Property $property) => (
                            $property->serialize(Property::SERIALIZE_SUMMARY)
                        ))
                        ->values();

                    if (!$booking->total_weight->isZero()) {
                        $properties->prepend([
                            'name' => $i18n->translate('weight'),
                            'type' => CustomFieldType::FLOAT->value,
                            'value' => $booking->total_weight->toFloat(),
                            'unit' => Config::get('measurementUnits.materials.weight')->value,
                        ]);
                    }

                    return compact('properties');
                })(),

                // - Données personnalisables.
                ...Arr::only($additionalData, [
                    'lang',
                    'due_date',
                    'order_number',
                    'special_mentions',
                ]),
            ]);

            // - Si aucune date d'échéance n'est définie, on fige les
            //   conditions de paiement globales dans la facture.
            if ($invoice->due_date === null) {
                $invoice->due_delay = Config::get('invoices.paymentTermDays') ?? 0;
            }

            $invoice->booking()->associate($booking);
            $invoice->buyer()->associate($buyer);
            $invoice->author()->associate($creator);

            if (!$invoice->save(['generateFile' => false])) {
                return false;
            }

            // - Attache le matériel à la facture.
            foreach ($booking->materials as $bookingMaterial) {
                $invoiceMaterial = new InvoiceMaterial([
                    'material_id' => $bookingMaterial->material_id,
                    'name' => $bookingMaterial->name,
                    'reference' => $bookingMaterial->reference,
                    'description' => $bookingMaterial->description,
                    'quantity' => $bookingMaterial->quantity,
                    'unit_price' => $bookingMaterial->unit_price,
                    'degressive_rate' => $bookingMaterial->degressive_rate,
                    'unit_price_period' => $bookingMaterial->unit_price_period,
                    'total_without_discount' => $bookingMaterial->total_without_discount,
                    'discount_rate' => $bookingMaterial->discount_rate,
                    'total_discount' => $bookingMaterial->total_discount,
                    'total_without_taxes' => $bookingMaterial->total_without_taxes,
                    'tax_regime' => $bookingMaterial->tax_regime,
                    'tax_exemption_code' => $bookingMaterial->tax_exemption_code,
                    'tax_id' => $bookingMaterial->tax_id,
                    'taxes' => $bookingMaterial->taxes,
                    'unit_replacement_price' => $bookingMaterial->unit_replacement_price,
                    'total_replacement_price' => $bookingMaterial->total_replacement_price,
                    'is_hidden_on_bill' => $bookingMaterial->is_hidden_on_bill,
                ]);
                $invoice->materials()->save($invoiceMaterial);
            }

            // - Attache les lignes extras à la facture.
            foreach ($booking->extras as $bookingExtraLine) {
                $invoiceExtraLine = new InvoiceExtra([
                    'description' => $bookingExtraLine->description,
                    'is_service' => $bookingExtraLine->is_service,
                    'quantity' => $bookingExtraLine->quantity,
                    'unit_price' => $bookingExtraLine->unit_price,
                    'total_without_discount' => $bookingExtraLine->total_without_discount,
                    'discount_rate' => $bookingExtraLine->discount_rate,
                    'total_discount' => $bookingExtraLine->total_discount,
                    'total_without_taxes' => $bookingExtraLine->total_without_taxes,
                    'tax_regime' => $bookingExtraLine->tax_regime,
                    'tax_exemption_code' => $bookingExtraLine->tax_exemption_code,
                    'tax_id' => $bookingExtraLine->tax_id,
                    'taxes' => $bookingExtraLine->taxes,
                ]);
                $invoice->extras()->save($invoiceExtraLine);
            }

            // - On génère le PDF lié.
            $invoice->generatePdfFile();

            return $invoice->refresh();
        });
    }

    public static function getLastNumber(?int $year = null): ?string
    {
        $year = (int) ($year ?? CarbonImmutable::now()->format('Y'));

        $numbers = static::query()
            ->without(['payments', 'childInvoice'])
            ->whereRaw(sprintf('YEAR(date) = %s', $year))
            ->whereNotNull('number')
            ->withTrashed()
            ->lockForUpdate()
            ->pluck('number');

        $last = null;
        foreach ($numbers as $number) {
            $numericNumber = (int) Arr::last(explode('-', $number));
            if ($last === null || $numericNumber > $last['numericNumber']) {
                $last = compact('number', 'numericNumber');
            }
        }

        return $last['number'] ?? null;
    }

    public static function getNextNumber(?int $year = null): string
    {
        $year = (int) ($year ?? CarbonImmutable::now()->format('Y'));

        $lastNumber = static::getLastNumber($year);
        if ($lastNumber !== null) {
            $lastNumber = (int) Arr::last(explode('-', $lastNumber));
        }

        return sprintf('%s-%05d', $year, ($lastNumber ?? 0) + 1);
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(string $format = self::SERIALIZE_DEFAULT): array
    {
        $data = new DotArray($this->attributesForSerialization());

        // - Un brouillon n'a pas encore de numéro, ni de date d'émission.
        if ($this->is_draft) {
            $data->delete(['number', 'date']);
        }

        if ($format === self::SERIALIZE_EXCERPT) {
            return Arr::only($data->all(), [
                'id',
                'format',
                'number',
                'status',
                'date',
                'url',
                'total_without_taxes',
                'global_tax_regime',
                'global_tax_exemption_code',
                'global_tax_exemption_reason',
                'global_tax_breakdown',
                'total_taxes',
                'total_with_taxes',
                'is_prepayment',
                'is_credit_note',
                'is_cancellation',
                'is_internal',
                'is_overdue',
                'is_cancelled',
                'currency',
                'created_at',
            ]);
        }

        $data = Arr::only($data->all(), [
            'id',
            'format',
            'number',
            'order_number',
            'status',
            'date',
            'due_date',
            'due_delay',
            'url',
            'buyer',
            'total_without_taxes',
            'global_tax_regime',
            'global_tax_exemption_code',
            'global_tax_exemption_reason',
            'global_tax_breakdown',
            'total_taxes',
            'total_with_taxes',
            'is_electronic',
            'has_failures',
            'has_issues',
            'has_reporting',
            'is_reported',
            'is_prepayment',
            'is_credit_note',
            'is_cancellation',
            'is_internal',
            'is_overdue',
            'is_cancelled',
            'currency',
            'lang',
            'created_at',
        ]);

        // - Client
        $data['buyer'] = $this->buyer->serialize(
            $format === self::SERIALIZE_DETAILS
                ? Beneficiary::SERIALIZE_DEFAULT
                : Beneficiary::SERIALIZE_SUMMARY,
        );

        // - Devis lié.
        $data['parent_estimate'] = $this->parentEstimate?->serialize(Estimate::SERIALIZE_EXCERPT);

        // - Facture parente (e.g. facture d'origine d'un avoir).
        $data['parent_invoice'] = $this->parentInvoice?->serialize(self::SERIALIZE_EXCERPT);

        // - Facture enfant (e.g. avoir lié à cette facture).
        $data['child_invoice'] = $this->childInvoice?->serialize(self::SERIALIZE_EXCERPT);

        if ($format === self::SERIALIZE_DETAILS) {
            $data['is_reportable'] = $this->is_reportable;
            $data['is_unreportable'] = $this->is_unreportable;
            $data['has_data_reporting_only'] = $this->has_data_reporting_only;
            $data['has_external_reporting'] = $this->has_external_reporting;
            $data['reporting_channel'] = $this->reporting_channel?->value;
            $data['has_payment_reporting'] = $this->has_payment_reporting;
            $data['is_delivered'] = $this->is_delivered;
            $data['is_manually_handled'] = $this->is_manually_handled;
            $data['is_prepayment_final'] = $this->is_prepayment_final;
            $data['is_cancellable'] = $this->is_cancellable;

            // - Factures enfants, y compris celles elles-mêmes annulées.
            $data['child_invoices'] = $this->childInvoices
                ->map(static fn (Invoice $childInvoice) => (
                    $childInvoice->serialize(self::SERIALIZE_EXCERPT)
                ))
                ->all();

            // - Factures d'acomptes liées (uniquement pour les factures de solde).
            if ($this->is_prepayment_final) {
                $data['prepayment_invoices'] = $this->prepaymentInvoices
                    ->map(static fn (Invoice $prepayment) => (
                        $prepayment->serialize(self::SERIALIZE_EXCERPT)
                    ))
                    ->all();
            }

            // - Reporting.
            $data['reporting'] = $this->reporting;

            // - Paiements.
            $data['payments'] = $this->payments;
        }

        return $data;
    }
}
