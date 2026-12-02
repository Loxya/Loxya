<?php
declare(strict_types=1);

namespace Loxya\Models;

use Adbar\Dot as DotArray;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection as CoreCollection;
use Loxya\Config\Config;
use Loxya\Config\Enums\BillingMode;
use Loxya\Config\Enums\Feature;
use Loxya\Contracts\Pdfable;
use Loxya\Contracts\Serializable;
use Loxya\Models\Casts\AsCountry;
use Loxya\Models\Casts\AsDecimal;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\BillingType;
use Loxya\Models\Enums\CustomFieldType;
use Loxya\Models\Enums\EstimateResync;
use Loxya\Models\Enums\EstimateStatus;
use Loxya\Models\Enums\Group;
use Loxya\Models\Enums\LegalEntityType;
use Loxya\Models\Traits\HasUuid;
use Loxya\Models\Traits\Serializer;
use Loxya\Services\Auth;
use Loxya\Services\I18n;
use Loxya\Support\Address;
use Loxya\Support\Addressing\AddressField;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Collections\MaterialsCollection;
use Loxya\Support\Country;
use Loxya\Support\Data\LegalType\LegalTypeFactory;
use Loxya\Support\Data\LegalType\LegalTypeInterface;
use Loxya\Support\Invoicing\BuyerInterface;
use Loxya\Support\Invoicing\LegalMention;
use Loxya\Support\Invoicing\PaymentMethod;
use Loxya\Support\Invoicing\TaxRegime;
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
use Respect\Validation\Rules as Rule;

/**
 * Devis.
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
 * @property value-of<EstimateStatus> $status
 * @property string|null $number
 * @property CarbonImmutable|null $date
 * @property string|null $due_date
 * @property int|null $due_delay
 * @property-read ?string $path
 * @property-read ?string $url
 * @property string $seller_legal_name
 * @property string|null $seller_registration_id
 * @property string|null $seller_vat_number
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
 * @property-read bool $is_draft
 * @property-read bool $is_standalone
 * @property-read bool $is_editable
 * @property-read bool $is_resyncable
 * @property-read bool $is_outdated
 * @property-read bool $is_obsolete
 * @property-read bool $has_final_invoice
 * @property-read bool $will_report_invoice
 * @property bool $is_vat_due_on_invoice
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
 * @property TaxBreakdown|null $global_tax_breakdown
 * @property list<TaxData>|null $total_taxes
 * @property Decimal $total_with_taxes
 * @property Decimal|null $total_replacement
 * @property string|null $special_mentions
 * @property string $currency
 * @property string $lang
 * @property int|null $author_id
 * @property array $metadata
 * @property-read bool $is_used
 * @property-read User|null $author
 * @property-read CarbonImmutable $created_at
 * @property-read CarbonImmutable|null $updated_at
 * @property-read CarbonImmutable|null $deleted_at
 *
 * @property-read Collection<array-key, EstimateMaterial> $materials
 * @property-read Collection<array-key, EstimateExtra> $extras
 * @property-read Collection<array-key, Property> $totalisable_properties
 * @property-read Collection<array-key, Invoice> $relatedInvoices
 * @property-read Collection<array-key, Invoice> $related_invoices
 *
 * @method static Builder<static> search(string|string[] $term)
 * @method static Builder<static> withStatus(EstimateStatus[] | EstimateStatus $status)
 */
#[Table('estimates')]
final class Estimate extends BaseModel implements Serializable, Pdfable, BuyerInterface
{
    use HasUuid;
    use Serializer;
    use SoftDeletes;

    // - Types de sérialisation.
    public const string SERIALIZE_EXCERPT = 'excerpt';
    public const string SERIALIZE_DEFAULT = 'default';
    public const string SERIALIZE_DETAILS = 'details';

    private const string PDF_BASEPATH = (
        DATA_FOLDER . DS . 'estimates'
    );

    protected $attributes = [
        'buyer_is_public_entity' => false,
        'buyer_is_association' => false,
        'buyer_is_unregistered' => false,
    ];

    public function __construct(array $attributes = [])
    {
        $attributes['format'] ??= BillingFormat::current()->value;
        $attributes['status'] ??= EstimateStatus::DRAFT->value;
        parent::__construct($attributes);

        $this->validation = fn () => [
            'uuid' => V::custom($this->checkUuid(...)),
            'format' => V::enumValue(BillingFormat::class),
            'status' => V::custom($this->checkStatus(...)),
            'number' => V::custom($this->checkNumber(...)),
            'date' => V::custom($this->checkDate(...)),
            'due_date' => V::custom($this->checkDueDate(...)),
            'due_delay' => V::custom($this->checkDueDelay(...)),
            'seller_legal_name' => V::notEmpty()->length(2, 100),
            'seller_registration_id' => V::custom($this->checkSellerRegistrationId(...)),
            'seller_vat_number' => V::custom($this->checkSellerVatNumber(...)),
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
            'is_vat_due_on_invoice' => V::boolType(),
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
        $isValid = V::create()
            ->in([
                EstimateStatus::DRAFT->value,
                EstimateStatus::PENDING->value,
                EstimateStatus::SENT->value,
                EstimateStatus::ACCEPTED->value,
                EstimateStatus::REJECTED->value,
            ])
            ->validate($value);

        if (!$isValid) {
            return false;
        }

        // - Si le statut n'a pas changé, on ne valide pas plus loin.
        if ($this->exists && !$this->isDirty('status')) {
            return true;
        }

        // - Une fois finalisé, un devis ne peut plus revenir à l'état "brouillon".
        if ($value === EstimateStatus::DRAFT->value && $this->exists) {
            return $this->getOriginal('status') === EstimateStatus::DRAFT->value;
        }

        // - Si le devis a des factures enfant, seul le statut "accepté" est autorisé.
        if ($this->exists && $this->related_invoices->isNotEmpty()) {
            return $value === EstimateStatus::ACCEPTED->value;
        }

        return true;
    }

    protected function checkDate(): mixed
    {
        // - Un brouillon n'a pas de date d'émission.
        $statusRaw = $this->getAttributeUnsafeValue('status');
        return $statusRaw !== EstimateStatus::DRAFT->value
            ? V::notEmpty()->dateTime()
            : V::nullType();
    }

    protected function checkNumber(mixed $value): mixed
    {
        $formatRaw = $this->getAttributeUnsafeValue('format');
        $format = !V::enumValue(BillingFormat::class)->validate($formatRaw)
            ? BillingFormat::current()->value
            : $formatRaw;

        // - Les anciens formats n'ont pas de numéro de devis.
        if ($format < BillingFormat::V3->value) {
            return V::nullType();
        }

        // - Un brouillon n'a pas de numéro.
        $statusRaw = $this->getAttributeUnsafeValue('status');
        if ($statusRaw === EstimateStatus::DRAFT->value) {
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

        return !$alreadyExists ?: 'estimate-number-already-in-use';
    }

    protected function checkDueDate(mixed $value): mixed
    {
        V::nullable(V::date())->check($value);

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
            //   conditions de validité (date ou délai).
            $dueDaysRaw = $this->getAttributeUnsafeValue('due_delay');
            return $dueDaysRaw !== null ?: 'due-date-or-due-delay-required';
        }
        $dueDate = (new CarbonImmutable($value))->endOfDay();

        // - Si la date du devis est absente (brouillon) ou invalide,
        //   on ne peut pas aller plus loin sur la cohérence relative.
        $dateRaw = $this->getAttributeUnsafeValue('date');
        if ($dateRaw === null || !V::datetime()->validate($dateRaw)) {
            return true;
        }

        return $dueDate->greaterThanOrEqualTo($dateRaw)
            ?: 'due-date-must-be-after-estimate-date';
    }

    protected function checkDueDelay(mixed $value): mixed
    {
        V::nullable(V::intVal()->min(1))->check($value);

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

        $buyer = Beneficiary::withTrashed()->find($value);
        if (!$buyer) {
            return false;
        }

        return !$this->exists || $this->isDirty('buyer_id')
            ? !$buyer->trashed()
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

    protected function checkBookingIsFullDays(): mixed
    {
        // - Si pas de type de booking, le champ doit être `null`.
        $bookingType = $this->getAttributeUnsafeValue('booking_type');
        return $bookingType === null ? V::nullType() : V::boolType();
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

        // - Seuls les devis V1 sont concernés.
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

        // - Seuls les devis V1 sont concernés.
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

    protected $with = ['relatedInvoices'];

    /** @return MorphTo<Model, $this> */
    public function booking(): MorphTo
    {
        return $this->morphTo('booking')
            ->withTrashed();
    }

    /** @return HasMany<EstimateMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(EstimateMaterial::class, 'estimate_id')
            ->orderBy('id');
    }

    /** @return HasMany<EstimateExtra, $this> */
    public function extras(): HasMany
    {
        return $this->hasMany(EstimateExtra::class, 'estimate_id')
            ->orderBy('id');
    }

    /** @return HasMany<Invoice, $this> */
    public function relatedInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'parent_estimate_id')
            ->orderBy('date', \SortDirection::Descending)
            ->withTrashed();
    }

    /** @return BelongsTo<Beneficiary, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class, 'buyer_id')
            ->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')
            ->withTrashed();
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $appends = [
        'url',
        'has_final_invoice',
        'will_report_invoice',
    ];

    protected $casts = [
        'uuid' => 'string',
        'format' => 'integer',
        'status' => 'string',
        'number' => 'string',
        'date' => 'immutable_datetime',
        'due_date' => 'string',
        'due_delay' => 'integer',
        'seller_legal_name' => 'string',
        'seller_registration_id' => 'string',
        'seller_vat_number' => 'string',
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
        'is_vat_due_on_invoice' => 'boolean',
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

    protected function getStatusAttribute(string $value): string
    {
        if ($value === EstimateStatus::DRAFT->value) {
            return $this->is_obsolete
                ? EstimateStatus::OBSOLETE->value
                : EstimateStatus::DRAFT->value;
        }

        // - Statuts "(partiellement) facturé".
        $relatedInvoices = collect($this->exists ? $this->related_invoices : []);
        if ($relatedInvoices->isNotEmpty()) {
            $billedTotal = $relatedInvoices->reduce(
                static fn (Decimal $carry, Invoice $invoice) => (
                    $invoice->is_credit_note
                        ? $carry->minus($invoice->total_with_taxes)
                        : $carry->plus($invoice->total_with_taxes)
                ),
                Decimal::zero(),
            );

            $isTotalBilled = !$this->total_with_taxes->isNegative()
                ? $billedTotal->isGreaterThanOrEqualTo($this->total_with_taxes)
                : $billedTotal->isLessThanOrEqualTo($this->total_with_taxes);

            return !$isTotalBilled
                ? EstimateStatus::PARTIALLY_INVOICED->value
                : EstimateStatus::INVOICED->value;
        }

        if (!in_array($value, [EstimateStatus::PENDING->value, EstimateStatus::SENT->value], true)) {
            return $value;
        }

        // - Calcul de la date d'échéance effective.
        $dueDate = null;
        if ($this->due_date !== null) {
            $dueDate = CarbonImmutable::parse($this->due_date);
        } elseif ($this->due_delay !== null) {
            $dueDate = $this->date->addDays($this->due_delay);
        }

        // - Si on a pas l'information de la date d'échéance,
        //   le devis ne peut pas être expiré.
        if ($dueDate === null) {
            return $value;
        }

        $today = CarbonImmutable::now()->startOfDay();
        $isPast = $dueDate->isBefore($today);
        return $isPast ? EstimateStatus::EXPIRED->value : $value;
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

    protected function getUrlAttribute(): ?string
    {
        if (!$this->exists) {
            return null;
        }

        return (string) Config::getBaseUri()
            ->withPath(sprintf('/estimates/%s/pdf', $this->id));
    }

    protected function getIsDraftAttribute(): bool
    {
        $rawStatus = $this->getAttributeFromArray('status');
        return $rawStatus === EstimateStatus::DRAFT->value;
    }

    protected function getIsStandaloneAttribute(): bool
    {
        return $this->booking_type === null;
    }

    protected function getIsEditableAttribute(): bool
    {
        $isBillingActivated = Config::get('billingMode') !== BillingMode::NONE;
        if (!$this->is_draft || !$isBillingActivated) {
            return false;
        }

        $organization = Config::get('organization');
        $organizationCountry = Config::getOrganizationCountry();

        // - Régime de taxe global actuellement en vigueur.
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

        // - Le contenu d'un brouillon établi dans un autre format, un autre pays, une autre
        //   devise ou sous un autre régime de taxe global que ceux actuellement en vigueur
        //   ne peut plus être recalculé de façon cohérente.
        return (
            $this->format === BillingFormat::current()->value &&
            $this->seller_country->isSame($organizationCountry) &&
            $this->currency === Config::get('currency') &&
            $this->global_tax_regime === $globalTaxRegime
        );
    }

    protected function getIsResyncableAttribute(): bool
    {
        if (!$this->is_editable) {
            return false;
        }

        // - Une resynchronisation reprend l'état actuel de l'acheteur (ou du booking lié et
        //   de son bénéficiaire), qui doit donc toujours permettre l'établissement d'un devis.
        if ($this->is_standalone) {
            return (
                !$this->buyer->trashed() &&
                $this->buyer->is_estimable
            );
        }

        $booking = $this->booking;
        $isBookingTrashed = $booking instanceof Event && $booking->trashed();
        if ($booking === null || $isBookingTrashed || !$booking->is_billable) {
            return false;
        }

        $bookingBuyer = $booking instanceof Event
            ? $booking->mainBeneficiary
            : $booking->borrower;

        // - L'emprunteur d'une réservation peut avoir été supprimé depuis.
        return (
            $bookingBuyer !== null &&
            !$bookingBuyer->trashed() &&
            $bookingBuyer->is_estimable
        );
    }

    protected function getIsOutdatedAttribute(): bool
    {
        // - Si la resynchronisation est impossible, la question ne se pose pas.
        if (!$this->is_resyncable) {
            return false;
        }

        $booking = !$this->is_standalone ? $this->booking : null;
        $buyer = match (true) {
            $booking === null => $this->buyer,
            $booking instanceof Event => $booking->mainBeneficiary,
            default => $booking->borrower,
        };

        // - Le devis tel qu'il serait après une resynchronisation.
        $organization = Config::get('organization');
        $resynced = (clone $this)->fill([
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

            'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
        ]);
        $resynced->buyer()->associate($buyer);

        // - Sans booking lié, le régime de taxe global est celui de l'organisation.
        if ($booking === null) {
            $isVatExempted = (bool) ($organization['isVatExempted'] ?? false);
            $hasGlobalExemptionReason = (
                ($organization['vatExemptionCode'] ?? null) !== null ||
                ($organization['vatExemptionReason'] ?? null) !== null
            );
            $resynced->fill([
                'global_tax_regime' => !$isVatExempted ? null : (
                    $hasGlobalExemptionReason
                        ? TaxRegime::EXEMPTED->value
                        : TaxRegime::OUT_OF_SCOPE->value
                ),
                'global_tax_exemption_code' => $isVatExempted
                    ? ($organization['vatExemptionCode']?->value ?? null)
                    : null,
                'global_tax_exemption_reason' => $isVatExempted
                    ? ($organization['vatExemptionReason'] ?? null)
                    : null,
            ]);
            return $resynced->isDirty();
        }

        $i18n = new I18n($this->lang);
        $resynced->fill([
            // - Booking.
            'booking_title' => $booking instanceof Event ? $booking->title : null,
            'booking_reference' => $booking->reference,
            'booking_period' => $booking->operation_period,

            // - Remise.
            'global_discount_rate' => !empty($booking->global_discount_breakdown)
                ? $booking->global_discount_rate
                : Decimal::zero(),

            // - Régime de taxe global.
            'global_tax_regime' => $booking->global_tax_regime,
            'global_tax_exemption_code' => $booking->global_tax_exemption_code,
            'global_tax_exemption_reason' => $booking->global_tax_exemption_reason,

            'total_replacement' => $booking->total_replacement,
            'currency' => $booking->currency,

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
        ]);
        if ($resynced->isDirty()) {
            return true;
        }

        // - Matériel et lignes additionnelles: ceux du devis doivent
        //   correspondre, dans l'ordre, à ceux du booking.
        $hasSameContent = static fn (Collection $lines, CoreCollection $data): bool => (
            $lines->count() === $data->count() &&
            $lines->values()->every(
                static function (EstimateMaterial|EstimateExtra $line, int $index) use ($data) {
                    $resyncedLine = (clone $line)->fill($data->get($index));

                    // - Le détail des taxes est comparé tel qu'il est lu,
                    //   son format brut pouvant varier selon la source.
                    return (
                        empty(Arr::except($resyncedLine->getDirty(), ['taxes'])) &&
                        // phpcs:ignore SlevomatCodingStandard.Operators.DisallowEqualOperators
                        $line->taxes == $resyncedLine->taxes
                    );
                },
            )
        );

        $materialsData = $booking->materials->toBase()
            ->map(static fn (EventMaterial $material) => [
                'material_id' => $material->material_id,
                'name' => $material->name,
                'reference' => $material->reference,
                'description' => $material->description,
                'quantity' => $material->quantity,
                'unit_price' => $material->unit_price,
                'degressive_rate' => $material->degressive_rate,
                'unit_price_period' => $material->unit_price_period,
                'total_without_discount' => $material->total_without_discount,
                'discount_rate' => $material->discount_rate,
                'total_discount' => $material->total_discount,
                'total_without_taxes' => $material->total_without_taxes,
                'tax_regime' => $material->tax_regime,
                'tax_exemption_code' => $material->tax_exemption_code,
                'tax_id' => $material->tax_id,
                'taxes' => $material->taxes,
                'unit_replacement_price' => $material->unit_replacement_price,
                'total_replacement_price' => $material->total_replacement_price,
                'is_hidden_on_bill' => $material->is_hidden_on_bill,
            ])
            ->values();

        $extrasData = $booking->extras->toBase()
            ->map(static fn (EventExtra $extra) => [
                'is_service' => $extra->is_service,
                'description' => $extra->description,
                'quantity' => $extra->quantity,
                'unit_price' => $extra->unit_price,
                'discount_rate' => $extra->discount_rate,
                'tax_regime' => $extra->tax_regime,
                'tax_exemption_code' => $extra->tax_exemption_code,
                'tax_id' => $extra->tax_id,
                'taxes' => $extra->taxes,
            ])
            ->values();

        return (
            !$hasSameContent($this->materials, $materialsData) ||
            !$hasSameContent($this->extras, $extrasData)
        );
    }

    protected function getIsObsoleteAttribute(): bool
    {
        if (!$this->is_draft) {
            return false;
        }

        // - Un brouillon devient "obsolète" lorsqu'une date d'échéance fixe a été
        //   définie et qu'elle est désormais dépassée (un délai n'entre pas en jeu
        //   tant que le devis n'a pas été finalisé et donc daté).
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

    /** @return Collection<array-key, Invoice> */
    protected function getRelatedInvoicesAttribute(): Collection
    {
        return $this->getRelationValue('relatedInvoices');
    }

    /** @return Collection<array-key, EstimateMaterial> */
    protected function getMaterialsAttribute(): Collection
    {
        return $this->getRelationValue('materials');
    }

    /** @return Collection<array-key, EstimateExtra> */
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
                static fn (Decimal $total, EstimateMaterial|EstimateExtra $line) => (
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
            function (array $tax) {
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

    protected function getMetadataAttribute(mixed $value): array
    {
        return $this->castAttribute('metadata', $value) ?? [];
    }

    /** @return CoreCollection<array-key, Property> */
    protected function getTotalisablePropertiesAttribute(): CoreCollection
    {
        return new CoreCollection($this->metadata['properties'] ?? []);
    }

    protected function getIsUsedAttribute(): bool
    {
        if (!$this->exists) {
            return false;
        }
        return $this->related_invoices->isNotEmpty();
    }

    protected function getHasFinalInvoiceAttribute(): bool
    {
        if (!$this->exists) {
            return false;
        }

        return $this->related_invoices->contains(
            static fn (Invoice $invoice) => (
                !$invoice->is_prepayment &&
                !$invoice->is_cancellation &&
                !$invoice->is_cancelled
            ),
        );
    }

    protected function getWillReportInvoiceAttribute(): bool
    {
        $sellerCountry = $this->seller_country;
        $willBeReportable = $sellerCountry->mustReportInvoice($this);
        $hasExternalInvoiceReporting = $sellerCountry->hasExternalInvoiceReporting($this);

        // - La facture qui sera générée à partir de ce devis va
        //   t'elle être enrôlée au reporting à sa finalisation. Celle dont
        //   le dépôt échappe à Loxya reste à la charge de l'organisation.
        return (
            $this->format >= BillingFormat::V3->value
            && isFeatureEnabled(Feature::EINVOICING)
            && $willBeReportable
            && !$hasExternalInvoiceReporting
            && Config::hasSubscription()
        );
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
        // NOTE: Le devis ne stocke pas l'identifiant de routing,
        //       celui-ci est résolu à la création de la facture.
        return null;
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

    public function toPdf(): PdfInterface
    {
        if (!$this->exists) {
            throw new \LogicException("Please persist the estimate before retrieving its associated PDF.");
        }

        // - Pour un brouillon, on régénère systématiquement le PDF en mémoire
        //   (pas de stockage physique tant que le devis n'est pas finalisé).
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

    private function generatePdf(): PdfInterface
    {
        $i18n = new I18n($this->lang);

        $isLegacy = $this->format < BillingFormat::V3->value;
        return PdfDocument::createFromTemplate(
            sprintf('estimate/%s', $isLegacy ? 'legacy' : 'index'),
            $i18n,
            $this->getPdfName($i18n),
            $this->getPdfData($i18n),
        );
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
                "Unable to persist estimate PDF into \"%s\".",
                $this->path,
            ));
        }
    }

    private function getPdfName(?I18n $i18n = null): string
    {
        $i18n ??= new I18n($this->lang);

        return sprintf('%s.pdf', Str::slugify(implode('-', array_filter([
            $i18n->translate('estimate'),
            $this->seller_legal_name,
            (
                $this->format < BillingFormat::V3->value
                    ? $this->date->format('Ymd-Hi')
                    : $this->number
            ),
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
        $settings = Setting::getWithKey('estimates');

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

        // - Booking lié au devis (événement).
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
        // - Lignes du devis
        //

        $rawMaterials = (new MaterialsCollection($this->materials))->reject(
            static fn (EstimateMaterial $material) => (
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
                static fn (EstimateMaterial|EstimateExtra $line) => (
                    !$line->discount_rate->isZero()
                ),
            );

        $taxFootnotes = [];
        $taxFootnoteMap = [];
        $getLineTaxData = static function (EstimateMaterial|EstimateExtra $line) use (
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
                            static fn (EstimateMaterial $material) => [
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
            static fn (EstimateExtra $extra) => [
                'description' => $extra->description,
                'quantity' => $extra->quantity,
                'unit_price' => $extra->unit_price,
                'total_without_taxes' => $extra->total_without_taxes,
                'has_discount' => $extra->has_discount,
                'discount_rate' => $extra->discount_rate,
                'tax' => $getLineTaxData($extra),
            ],
        );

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
        if ($this->total_with_taxes->isGreaterThan(0)) {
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

        $hasDeductions = !$totalDeductions->isZero();
        $hasGlobalDiscount = !$this->total_global_discount->isZero();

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
            'isDomestic' => $sellerCountry->isSame($buyerCountry),
            'isSimpleVatSystem' => $isSimpleVatSystem,
            'globalTaxRegime' => $globalTaxRegime,
            'globalTaxExemptionReason' => $globalTaxExemptionReason,
            'materials' => $materials,
            'extras' => $extras,
            'taxFootnotes' => $taxFootnotes,
            'hasLineDiscount' => $hasLineDiscount,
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
    // -    Autres méthodes liées à une "entity"
    // -
    // ------------------------------------------------------

    /**
     * Finalise un brouillon de devis.
     *
     * @return static Le devis, finalisé.
     */
    public function finalize(): static
    {
        if (!$this->is_draft) {
            throw new \DomainException("Only draft estimates can be finalized.");
        }

        // - Un brouillon devenu obsolète ne peut plus être finalisé.
        if ($this->is_obsolete) {
            throw new \DomainException("Cannot finalize an obsolete draft estimate.");
        }

        return dbTransaction(function () {
            $this->date = CarbonImmutable::now();
            $this->number = static::getNextNumber();
            $this->status = EstimateStatus::PENDING->value;

            if (!$this->save()) {
                throw new \RuntimeException("Unable to finalize the estimate.");
            }

            return $this->refresh();
        });
    }

    /**
     * Modifie un devis.
     *
     * @param array            $data   Les nouvelles données du devis.
     * @param Beneficiary|null $buyer  Le nouvel acheteur (uniquement pris en compte pour
     *                                 un devis sans booking lié, sinon il est conservé).
     * @param EstimateResync   $resync Le mode de resynchronisation du devis.
     *
     * @return static Le devis, modifié.
     */
    public function edit(array $data, ?Beneficiary $buyer = null, EstimateResync $resync = EstimateResync::NONE): static
    {
        $organization = Config::get('organization');

        if (!$this->is_draft) {
            throw new \DomainException("Only draft estimates can be edited.");
        }

        if (!$this->is_editable) {
            throw new \DomainException("The estimate can no longer be edited.");
        }

        $booking = null;
        if ($this->is_standalone) {
            $buyer ??= $this->buyer;
            $shouldResync = (
                $this->buyer_id !== $buyer->id ||
                $resync !== EstimateResync::NONE
            );
        } else {
            $buyer = $this->buyer;
            $booking = $this->booking;
            $shouldResync = $resync !== EstimateResync::NONE;
            if ($shouldResync) {
                $isBookingTrashed = $booking instanceof Event && $booking->trashed();
                Assert::true($booking !== null && !$isBookingTrashed, (
                    "The booking linked to the estimate no longer exists."
                ));
                Assert::true($booking->is_billable, (
                    "The booking linked to the estimate is no longer billable."
                ));

                $buyer = $booking->mainBeneficiary;

                Assert::notNull($buyer, (
                    "The estimate cannot be resynchronized: the " .
                    "beneficiary of its booking is missing."
                ));
            }
        }
        Assert::true(!$shouldResync || (!$buyer->trashed() && $buyer->is_estimable), (
            "The estimate cannot be resynchronized: its buyer has been deleted or is incomplete."
        ));

        $shouldSyncBookingExtras = $booking !== null && $resync === EstimateResync::FULL;
        Assert::true(!$shouldSyncBookingExtras || $booking->is_editable, (
            "The booking linked to the estimate cannot be resynchronized: it's no longer editable."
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
            new Rule\Key('lines', (
                ($this->is_standalone ? V::arrayType()->notEmpty() : V::arrayType())->each(V::schemaStrict(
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
        if ($this->is_standalone && $shouldResync) {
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
        } else {
            $source = !$this->is_standalone && $shouldResync ? $booking : $this;

            $globalTaxRegime = $source->global_tax_regime;
            $globalTaxExemptionCode = $source->global_tax_exemption_code;
            $globalTaxExemptionReason = $source->global_tax_exemption_reason;
        }

        // - Matériel du devis: celui figé dans le devis, ou
        //   celui du booking en cas de resynchronisation.
        $materials = $shouldResync && $booking !== null
            ? $booking->materials
            : $this->materials;

        $materialsData = $materials->toBase()->map(
            static fn (EstimateMaterial|EventMaterial $material) => [
                'material_id' => $material->material_id,
                'name' => $material->name,
                'reference' => $material->reference,
                'description' => $material->description,
                'quantity' => $material->quantity,
                'unit_price' => $material->unit_price,
                'degressive_rate' => $material->degressive_rate,
                'unit_price_period' => $material->unit_price_period,
                'total_without_discount' => $material->total_without_discount,
                'discount_rate' => $material->discount_rate,
                'total_discount' => $material->total_discount,
                'total_without_taxes' => $material->total_without_taxes,
                'tax_regime' => $material->tax_regime,
                'tax_exemption_code' => $material->tax_exemption_code,
                'tax_id' => $material->tax_id,
                'taxes' => $material->taxes,
                'unit_replacement_price' => $material->unit_replacement_price,
                'total_replacement_price' => $material->total_replacement_price,
                'is_hidden_on_bill' => $material->is_hidden_on_bill,
            ],
        );

        // - Lignes additionnelles du devis.
        $savedExtras = $this->extras->keyBy('uuid');
        $extrasData = collect($data['lines'])->map(
            static function (array $datum) use ($globalTaxRegime, $savedExtras): array {
                $savedExtra = $savedExtras->get($datum['uuid']);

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
                $hasTaxChanged = (
                    $datum['tax_regime'] !== $savedExtra?->tax_regime ||
                    $datum['tax_id'] !== $savedExtra?->tax_id
                );
                if (array_key_exists('taxes', $datum)) {
                    $taxes = $datum['taxes'] === null ? null : (
                        array_map(
                            static fn (array $tax) => array_replace($tax, [
                                'value' => Decimal::of($tax['value']),
                            ]),
                            $datum['taxes'],
                        )
                    );

                // - S'il y a une exemption globale, pas de taxes par ligne.
                } elseif ($globalTaxRegime !== null) {
                    $taxes = null;

                // - Si la taxe d'une ligne existante n'a pas changé, on garde son détail figé.
                } elseif ($savedExtra !== null && !$hasTaxChanged) {
                    $taxes = $savedExtra->taxes;
                } elseif ($datum['tax_regime'] === TaxRegime::STANDARD->value) {
                    $taxes = $datum['tax_id'] !== null
                        ? Tax::find($datum['tax_id'])?->asFlatArray()
                        : null;
                } else {
                    $taxes = null;
                }

                return array_replace($datum, [
                    'uuid' => $savedExtra !== null ? $datum['uuid'] : Str::rawUuid(),
                    'total_without_discount' => $totalWithoutDiscount,
                    'total_discount' => $totalDiscount,
                    'total_without_taxes' => $totalWithoutTaxes,
                    'taxes' => $taxes,
                ]);
            },
        );

        $linesData = $materialsData
            ->reject(static fn (array $material) => (
                $material['is_hidden_on_bill'] &&
                $material['unit_price']->isZero() &&
                $material['total_without_taxes']->isZero()
            ))
            ->map(static fn (array $material) => (
                array_replace($material, ['is_service' => true])
            ))
            ->concat($extrasData);

        if ($linesData->isEmpty()) {
            throw new ValidationsException(['lines' => __('mandatory-field')]);
        }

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

        // - Si la ventilation de remise globale est vide c'est qu'on n'a pas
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

        return dbTransaction(function () use (
            $buyer,
            $organization,
            $data,
            $booking,
            $shouldResync,
            $shouldSyncBookingExtras,
            $materialsData,
            $extrasData,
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
            if ($shouldSyncBookingExtras) {
                try {
                    $booking->syncExtras($data['lines']);
                } catch (ValidationsException $e) {
                    throw new ValidationsException(['lines' => $e->getValidationErrors()]);
                }
            }

            $this->fill([
                'due_date' => $data['due_date'] ?? null,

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

                'special_mentions' => $data['special_mentions'] ?? null,
                'lang' => $data['lang'] ?? $this->lang,
            ]);

            if ($shouldResync) {
                $this->fill([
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

                    'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
                ]);
                $this->buyer()->associate($buyer);
            }

            if ($shouldResync && $booking !== null) {
                $i18n = new I18n($this->lang);
                $this->fill([
                    // - Booking.
                    'booking_title' => $booking instanceof Event ? $booking->title : null,
                    'booking_reference' => $booking->reference,
                    'booking_period' => $booking->operation_period,

                    // - Régime de taxe global.
                    'global_tax_regime' => $booking->global_tax_regime,
                    'global_tax_exemption_code' => $booking->global_tax_exemption_code,
                    'global_tax_exemption_reason' => $booking->global_tax_exemption_reason,

                    'total_replacement' => $booking->total_replacement,
                    'currency' => $booking->currency,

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
                ]);
            }

            // - Si aucune date d'échéance n'est définie, on fige les conditions de
            //   validité globales dans le devis (celles déjà figées sont conservées).
            $this->due_delay = $this->due_date !== null ? null : (
                $this->due_delay ?? Config::get('estimates.validityDays') ?? 90
            );

            if (!$this->save(['generateFile' => false])) {
                throw new \RuntimeException("Unable to edit the estimate.");
            }

            if ($shouldResync && $booking !== null) {
                $this->materials()->delete();
                $this->materials()->saveMany(
                    $this->materials()->makeMany($materialsData),
                );
            }

            $this->extras()->delete();
            $lines = $this->extras()->makeMany($extrasData);

            $lineErrors = $lines
                ->reject(static fn ($line) => $line->isValid())
                ->map(static fn ($line) => $line->validationErrors())
                ->all();

            if (!empty($lineErrors)) {
                throw new ValidationsException(['lines' => $lineErrors]);
            }

            // - Attache les lignes au devis.
            $this->extras()->saveMany($lines);

            // - On génère le PDF lié.
            $this->generatePdfFile();

            return $this->refresh();
        });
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
        'date',
        'due_date',
        'due_delay',
        'seller_legal_name',
        'seller_registration_id',
        'seller_vat_number',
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
        $value = $value instanceof EstimateStatus ? $value->value : $value;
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

        // - Une entité sans immatriculation n'a ni numéro
        //   d'immatriculation, ni numéro de T.V.A..
        if ($value) {
            if (!$this->isDirty('buyer_registration_id')) {
                $this->attributes['buyer_registration_id'] = null;
            }
            if (!$this->isDirty('buyer_vat_number')) {
                $this->attributes['buyer_vat_number'] = null;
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
                ->orWhereLike('number', $safeTerm)
                ->orWhereHas('buyer', static fn (Builder $buyerQuery) => (
                    // - Ici on passe `$term` car `Beneficiary::search()` se charge de l'échappement.
                    $buyerQuery->search($term)
                ))
        ));
    }

    protected function scopeWithStatus(Builder $query, EstimateStatus|array $status): Builder
    {
        $statuses = !is_array($status) ? [$status] : $status;
        Assert::allIsInstanceOf($statuses, EstimateStatus::class);

        $now = CarbonImmutable::now();
        $includeExpired = in_array(EstimateStatus::EXPIRED, $statuses, true);
        $includeObsolete = in_array(EstimateStatus::OBSOLETE, $statuses, true);
        $includePartiallyInvoiced = in_array(EstimateStatus::PARTIALLY_INVOICED, $statuses, true);
        $includeTotallyInvoiced = in_array(EstimateStatus::INVOICED, $statuses, true);
        $rawStatuses = array_filter($statuses, static function (EstimateStatus $status) {
            $statuses = [
                EstimateStatus::DRAFT,
                EstimateStatus::PENDING,
                EstimateStatus::SENT,
                EstimateStatus::ACCEPTED,
                EstimateStatus::REJECTED,
            ];
            return in_array($status, $statuses, true);
        });

        return $query->where(
            static function (Builder $subQuery) use (
                $now,
                $rawStatuses,
                $includeExpired,
                $includeObsolete,
                $includeTotallyInvoiced,
                $includePartiallyInvoiced,
            ) {
                $obsoleteCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->where('status', EstimateStatus::DRAFT->value)
                        ->whereNotNull('due_date')
                        ->where('due_date', '<', $now->startOfDay())
                );
                $totallyInvoicedCondition = static function (Builder $subQuery) {
                    // - Sous-requête de calcul du total facturé à partir des factures liées.
                    $billedTotalSubQuery = Invoice::query()
                        ->selectRaw(
                            <<<'SQL'
                            COALESCE(
                                SUM(
                                    CASE
                                        WHEN invoices.is_credit_note THEN -invoices.total_with_taxes
                                        ELSE invoices.total_with_taxes
                                    END
                                ),
                                0
                            )
                            SQL,
                        )
                        ->whereColumn('invoices.parent_estimate_id', 'estimates.id')
                        ->withTrashed();

                    return (
                        $subQuery
                            ->whereHas('relatedInvoices')
                            ->where(static fn (Builder $subSubQuery) => (
                                $subSubQuery
                                    ->orWhere(static fn (Builder $subSubSubQuery) => (
                                        $subSubSubQuery
                                            ->where('total_with_taxes', '>=', 0)
                                            ->where('total_with_taxes', '<=', $billedTotalSubQuery)
                                    ))
                                    ->orWhere(static fn (Builder $subSubSubQuery) => (
                                        $subSubSubQuery
                                            ->where('total_with_taxes', '<', 0)
                                            ->where('total_with_taxes', '>=', $billedTotalSubQuery)
                                    ))
                            ))
                    );
                };
                $partiallyInvoicedCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($totallyInvoicedCondition)
                        ->whereHas('relatedInvoices')
                );
                $expiredCondition = static fn (Builder $subQuery) => (
                    $subQuery
                        ->whereNot($totallyInvoicedCondition)
                        ->whereNot($partiallyInvoicedCondition)
                        ->whereIn('status', [
                            EstimateStatus::PENDING->value,
                            EstimateStatus::SENT->value,
                        ])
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

                $subQuery
                    ->when(!empty($rawStatuses), static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere(static fn (Builder $q) => (
                            $q
                                ->whereNot($totallyInvoicedCondition)
                                ->whereNot($partiallyInvoicedCondition)
                                ->whereNot($expiredCondition)
                                ->whereNot($obsoleteCondition)
                                ->whereIn('status', array_map(
                                    static fn (EstimateStatus $estimateStatus) => $estimateStatus->value,
                                    $rawStatuses,
                                ))
                        ))
                    ))
                    ->when($includeExpired, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($expiredCondition)
                    ))
                    ->when($includeObsolete, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($obsoleteCondition)
                    ))
                    ->when($includeTotallyInvoiced, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($totallyInvoicedCondition)
                    ))
                    ->when($includePartiallyInvoiced, static fn (Builder $subSubQuery) => (
                        $subSubQuery->orWhere($partiallyInvoicedCondition)
                    ));
            },
        );
    }

    #[\Override]
    protected function scopeOrderBy(
        Builder $query,
        mixed $column,
        \SortDirection|string $direction = \SortDirection::Ascending,
    ): Builder {
        if (!in_array($column, ['status', 'date', 'due_date'], true)) {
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
            EstimateStatus::DRAFT->value,
            EstimateStatus::PENDING->value,
            EstimateStatus::SENT->value,
            EstimateStatus::ACCEPTED->value,
            EstimateStatus::PARTIALLY_INVOICED->value,
            EstimateStatus::INVOICED->value,
            EstimateStatus::OBSOLETE->value,
            EstimateStatus::EXPIRED->value,
            EstimateStatus::REJECTED->value,
        ];
        if (strtolower($direction) === 'desc') {
            $orderedStatuses = array_reverse($orderedStatuses);
        }

        $isObsoleteCondition = vsprintf(
            <<<'SQL'
                status = '%s'
                AND due_date IS NOT NULL
                AND due_date < '%s'
            SQL,
            [
                EstimateStatus::DRAFT->value,
                CarbonImmutable::now()->format('Y-m-d'),
            ],
        );
        $isTotallyBilledCondition = (static function () {
            // - Sous-requête de calcul du total facturé à partir des factures liées.
            $billedTotalSubQuery = <<<'SQL'
                (
                    SELECT COALESCE(
                        SUM(
                            CASE
                                WHEN invoices.is_credit_note THEN -invoices.total_with_taxes
                                ELSE invoices.total_with_taxes
                            END
                        ),
                        0
                    )
                    FROM invoices invoices
                    WHERE invoices.parent_estimate_id = estimates.id
                )
            SQL;

            return vsprintf(
                <<<'SQL'
                (
                    EXISTS (
                        SELECT 1
                        FROM invoices invoices
                        WHERE invoices.parent_estimate_id = estimates.id
                    )
                    AND (
                        (total_with_taxes >= 0 AND total_with_taxes <= %1$s)
                        OR
                        (total_with_taxes < 0 AND total_with_taxes >= %1$s)
                    )
                )
                SQL,
                [$billedTotalSubQuery],
            );
        })();
        $isPartiallyBilledCondition = <<<'SQL'
            EXISTS (
                SELECT 1
                FROM invoices i
                WHERE i.parent_estimate_id = estimates.id
            )
        SQL;
        $isExpiredCondition = vsprintf(
            <<<'SQL'
                status IN ('%s', '%s')
                AND (
                    (due_date IS NOT NULL AND due_date < '%3$s')
                    OR (
                        due_date IS NULL
                        AND date IS NOT NULL
                        AND due_delay IS NOT NULL
                        AND DATE_ADD(date, INTERVAL due_delay DAY) < '%3$s'
                    )
                )
            SQL,
            [
                EstimateStatus::PENDING->value,
                EstimateStatus::SENT->value,
                CarbonImmutable::now()->format('Y-m-d'),
            ],
        );

        $placeholders = implode(',', array_fill(0, count($orderedStatuses), '?'));
        $query->getQuery()
            ->orderByRaw(
                vsprintf(
                    <<<'SQL'
                    FIELD(
                        CASE
                            WHEN %1$s THEN ?
                            WHEN %2$s THEN ?
                            WHEN %3$s THEN ?
                            WHEN %4$s THEN ?
                            ELSE status
                        END,
                        %5$s
                    )
                    SQL,
                    [
                        $isObsoleteCondition,
                        $isTotallyBilledCondition,
                        $isPartiallyBilledCondition,
                        $isExpiredCondition,
                        $placeholders,
                    ],
                ),
                [
                    EstimateStatus::OBSOLETE->value,
                    EstimateStatus::INVOICED->value,
                    EstimateStatus::PARTIALLY_INVOICED->value,
                    EstimateStatus::EXPIRED->value,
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

        // - Un devis utilisé ne peut pas être supprimé.
        if ($this->is_used) {
            throw new \LogicException(
                sprintf("The estimate #%d is used and therefore cannot be deleted.", $this->id),
            );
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
    // -    Méthodes de "repository"
    // -
    // ------------------------------------------------------

    /**
     * Crée un devis à partir d'un événement.
     *
     * @param Event  $booking        L'événement pour lequel le devis doit être créé.
     * @param User   $creator        L'utilisateur à l'origine de la création.
     * @param array  $additionalData Les données additionnelles utilisées pour la création.
     *
     * @return Estimate Le devis créé.
     */
    public static function createFromBooking(
        Event $booking,
        User $creator,
        array $additionalData = [],
    ): Estimate {
        Assert::true($booking->is_billable, "Booking is not billable.");

        $organization = Config::get('organization');
        $buyer = $booking instanceof Event
            ? $booking->mainBeneficiary
            : $booking->borrower;

        Assert::notNull($buyer, (
            "A beneficiary must be defined in the booking to be able to generate an estimate."
        ));
        Assert::false($buyer->trashed(), (
            "Cannot generate an estimate for a deleted beneficiary."
        ));
        Assert::true($buyer->is_estimable, (
            "Some required information is missing for the beneficiary, the estimate cannot be generated."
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
            "The booking must contain at least one material or line for an estimate to be generated."
        ));

        return dbTransaction(static function () use ($organization, $booking, $buyer, $creator, $additionalData) {
            $requestedLang = $additionalData['lang'] ?? null;
            $lang = (
                !is_string($requestedLang) || !array_key_exists($requestedLang, I18n::AVAILABLE_LANGUAGES)
                    ? ($buyer->user?->language ?? Config::get('defaultLang'))
                    : $requestedLang
            );
            $i18n = new I18n($lang);

            // - Si la ventilation de remise globale est vide c'est qu'on n'a pas
            //   pu ajouter cette remise (e.g. aucune ligne positive), la remise est
            //   donc sans objet : On ramène donc le taux à 0.
            $globalDiscountRate = !empty($booking->global_discount_breakdown)
                ? $booking->global_discount_rate
                : Decimal::zero();

            $estimate = new static([
                'status' => EstimateStatus::DRAFT->value,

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
                    'special_mentions',
                ]),
            ]);

            // - Si aucune date d'échéance n'est définie, on fige les
            //   conditions de validité globales dans le devis.
            if ($estimate->due_date === null) {
                $estimate->due_delay = Config::get('estimates.validityDays') ?? 90;
            }

            $estimate->booking()->associate($booking);
            $estimate->buyer()->associate($buyer);
            $estimate->author()->associate($creator);

            if (!$estimate->save(['generateFile' => false])) {
                return false;
            }

            // - Attache le matériel au devis.
            foreach ($booking->materials as $bookingMaterial) {
                $estimateMaterial = new EstimateMaterial([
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
                $estimate->materials()->save($estimateMaterial);
            }

            // - Attache les lignes extras au devis.
            foreach ($booking->extras as $bookingExtraLine) {
                $estimateExtraLine = new EstimateExtra([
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
                $estimate->extras()->save($estimateExtraLine);
            }

            // - On génère le PDF lié.
            $estimate->generatePdfFile();

            return $estimate->refresh();
        });
    }

    /**
     * Crée un devis "from scratch" (sans booking lié).
     *
     * @param Beneficiary $buyer   Le bénéficiaire / acheteur du devis.
     * @param array       $data    Les données du devis (lignes, dates, etc.).
     * @param User        $creator L'utilisateur à l'origine de la création.
     *
     * @return Estimate Le devis créé.
     */
    public static function createFromScratch(Beneficiary $buyer, array $data, User $creator): Estimate
    {
        $organization = Config::get('organization');

        Assert::false($buyer->trashed(), (
            "Cannot generate an estimate for a deleted beneficiary."
        ));
        Assert::true($buyer->is_estimable, (
            "Some required information is missing for the beneficiary, the estimate cannot be generated."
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

        // - Lignes du devis.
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

        // - Si la ventilation de remise globale est vide c'est qu'on n'a pas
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
            $estimate = new static([
                'status' => EstimateStatus::DRAFT->value,
                'due_date' => $data['due_date'] ?? null,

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

                'is_vat_due_on_invoice' => $organization['isVatDueOnInvoice'] ?? false,
                'special_mentions' => $data['special_mentions'] ?? null,
                'currency' => Config::get('currency'),
                'lang' => $data['lang'] ?? (
                    $buyer->user?->language
                        ?? Config::get('defaultLang')
                ),
            ]);

            // - Si aucune date d'échéance n'est définie, on fige les
            //   conditions de validité globales dans le devis.
            if ($estimate->due_date === null) {
                $estimate->due_delay = Config::get('estimates.validityDays') ?? 90;
            }

            $estimate->buyer()->associate($buyer);
            $estimate->author()->associate($creator);

            if (!$estimate->save(['generateFile' => false])) {
                return false;
            }
            $lines = $estimate->extras()->makeMany($linesData);

            $lineErrors = $lines
                ->reject(static fn ($line) => $line->isValid())
                ->map(static fn ($line) => $line->validationErrors())
                ->all();

            if (!empty($lineErrors)) {
                throw new ValidationsException(['lines' => $lineErrors]);
            }

            // - Attache les lignes au devis.
            $estimate->extras()->saveMany($lines);

            // - On génère le PDF lié.
            $estimate->generatePdfFile();

            return $estimate->refresh();
        });
    }

    public static function getLastNumber(?int $year = null): ?string
    {
        $year = (int) ($year ?? CarbonImmutable::now()->format('Y'));

        $numbers = static::query()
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

        return sprintf('D-%s-%05d', $year, ($lastNumber ?? 0) + 1);
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(string $format = self::SERIALIZE_DEFAULT): array
    {
        $data = new DotArray($this->attributesForSerialization());

        // - La numérotation n'existe que sur les formats V3+.
        if ($this->format < BillingFormat::V3->value) {
            $data->delete('number');
        }

        // - Un brouillon n'a pas encore de numéro, ni de date d'émission.
        if ($this->is_draft) {
            $data->delete(['number', 'date']);
        }

        if ($format === self::SERIALIZE_EXCERPT) {
            return Arr::only($data->all(), [
                'id',
                'format',
                'status',
                'number',
                'date',
                'url',
                'has_final_invoice',
                'total_without_taxes',
                'global_tax_regime',
                'global_tax_exemption_code',
                'global_tax_exemption_reason',
                'global_tax_breakdown',
                'total_taxes',
                'total_with_taxes',
                'currency',
                'created_at',
            ]);
        }

        // - Client
        $data['buyer'] = $this->buyer->serialize(
            $format === self::SERIALIZE_DETAILS
                ? Beneficiary::SERIALIZE_DEFAULT
                : Beneficiary::SERIALIZE_SUMMARY,
        );

        // - Factures liées (acomptes, solde ou simple facture directe)
        $data['related_invoices'] = $this->related_invoices
            ->map(static fn (Invoice $invoice) => (
                $invoice->serialize(Invoice::SERIALIZE_EXCERPT)
            ))
            ->values()
            ->all();

        $data = Arr::only($data->all(), [
            'id',
            'format',
            'status',
            'number',
            'date',
            'due_date',
            'due_delay',
            'url',
            'buyer',
            'has_final_invoice',
            'total_without_taxes',
            'global_tax_regime',
            'global_tax_exemption_code',
            'global_tax_exemption_reason',
            'global_tax_breakdown',
            'total_taxes',
            'total_with_taxes',
            'related_invoices',
            'currency',
            'lang',
            'created_at',
        ]);

        if ($format === self::SERIALIZE_DETAILS) {
            $data['will_report_invoice'] = $this->will_report_invoice;
            $data['is_standalone'] = $this->is_standalone;
            $data['is_editable'] = $this->is_editable;
            $data['is_resyncable'] = $this->is_resyncable;
            $data['is_outdated'] = $this->is_outdated;
            $data['global_discount_rate'] = $this->global_discount_rate;
            $data['special_mentions'] = $this->special_mentions;

            // - Acheteur, tel qu'il a été figé dans le devis.
            $data['buyer']['@frozen'] = [
                'id' => $this->buyer_id,
                'first_name' => $this->buyer_first_name,
                'last_name' => $this->buyer_last_name,
                'full_name' => $this->buyer_full_name,
                'reference' => $this->buyer_reference,
                'company' => $this->buyer_type !== LegalEntityType::COMPANY->value ? null : [
                    'legal_name' => $this->buyer_legal_name,
                    'registration_id' => $this->buyer_registration_id,
                    'vat_number' => $this->buyer_vat_number,
                    'address' => $this->buyer_address->format(),
                    'country' => $this->buyer_country,
                ],
                'email' => $this->buyer_email,
                'address' => (
                    $this->buyer_type !== LegalEntityType::COMPANY->value
                        ? $this->buyer_address->format()
                        : null
                ),
                'country' => $this->buyer_country,
            ];

            // - Booking lié (s'il existe toujours).
            $isTeamMember = Auth::is([Group::ADMINISTRATION, Group::SUPERVISION, Group::OPERATION]);
            $isBookingTrashed = $this->booking instanceof Event && $this->booking->trashed();
            $data['booking'] = $isTeamMember && !$isBookingTrashed
                ? $this->booking?->serialize($this->booking::SERIALIZE_BOOKING_DEFAULT)
                : null;

            // - Matériel (du booking lié).
            $data['materials'] = $this->materials
                ->map(static fn (EstimateMaterial $material) => $material->serialize())
                ->values()
                ->all();

            // - Lignes additionnelles.
            $data['lines'] = $this->extras
                ->map(static fn (EstimateExtra $extra) => $extra->serialize())
                ->values()
                ->all();
        }

        return $data;
    }
}
