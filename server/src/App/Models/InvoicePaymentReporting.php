<?php
declare(strict_types=1);

namespace Loxya\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Loxya\Contracts\Serializable;
use Loxya\Models\Traits\Serializer;
use Loxya\Support\Invoicing\PaymentFailureStatus;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Validation\Validator as V;

/**
 * Le reporting d'un paiement.
 *
 * @property-read ?int $id
 * @property string|null $xid
 * @property int $invoice_payment_id
 * @property-read InvoicePayment $payment
 * @property value-of<ReportingMode> $mode
 * @property bool $is_failed
 * @property value-of<PaymentFailureStatus>|null $failure_status
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $failure_date
 * @property array|null $failure_payload
 * @property CarbonImmutable $created_at
 */
#[Table('invoice_payment_reporting')]
final class InvoicePaymentReporting extends BaseModel implements Serializable
{
    use Serializer;

    public const string|null UPDATED_AT = null;

    protected $attributes = [
        'is_failed' => false,
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'xid' => V::custom($this->checkXid(...)),
            'invoice_payment_id' => V::custom($this->checkInvoicePaymentId(...)),
            'mode' => V::enumValue(ReportingMode::class),
            'is_failed' => V::boolType(),
            'failure_status' => V::custom($this->checkFailureStatus(...)),
            'failure_reason' => V::custom($this->checkFailureReason(...)),
            'failure_date' => V::custom($this->checkFailureDate(...)),
            'failure_payload' => V::nullable(V::json()),
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Validation
    // -
    // ------------------------------------------------------

    protected function checkXid(mixed $value): mixed
    {
        V::nullable(V::stringVal()->length(null, 50))->check($value);

        // - Si le mode n'est pas exploitable, on ne va pas plus loin.
        $modeRaw = $this->getAttributeUnsafeValue('mode');
        if (!V::enumValue(ReportingMode::class)->validate($modeRaw)) {
            return true;
        }
        $mode = ReportingMode::from($modeRaw);

        // - L'identifiant est celui que la plateforme attribue à la transmission :
        //   un marquage manuel, qui ne passe pas par elle, n'en a pas.
        if ($mode === ReportingMode::MANUAL) {
            return V::nullType();
        }

        if ($value === null) {
            return false;
        }

        $alreadyExists = static::query()
            ->where('xid', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->exists();

        return !$alreadyExists;
    }

    protected function checkInvoicePaymentId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - L'identifiant du paiement n'est pas encore défini, on skip.
        if (!$this->exists && $value === null) {
            return true;
        }

        return InvoicePayment::includes($value);
    }

    protected function checkFailureStatus(mixed $value): mixed
    {
        $rawIsFailed = $this->getAttributeUnsafeValue('is_failed');
        $isFailed = V::boolType()->validate($rawIsFailed)
            ? $rawIsFailed
            : false;

        if (!$isFailed) {
            return V::nullType();
        }

        return $isFailed
            ? V::enumValue(PaymentFailureStatus::class)
            : V::nullType();
    }

    protected function checkFailureReason(mixed $value): mixed
    {
        $rawIsFailed = $this->getAttributeUnsafeValue('is_failed');
        $isFailed = V::boolType()->validate($rawIsFailed)
            ? $rawIsFailed
            : false;

        return $isFailed
            ? V::nullable(V::stringVal())
            : V::nullType();
    }

    protected function checkFailureDate(mixed $value): mixed
    {
        $rawIsFailed = $this->getAttributeUnsafeValue('is_failed');
        $isFailed = V::boolType()->validate($rawIsFailed)
            ? $rawIsFailed
            : false;

        return $isFailed
            ? V::notEmpty()->dateTime()
            : V::nullType();
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    /** @return BelongsTo<InvoicePayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class, 'invoice_payment_id');
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'xid' => 'string',
        'invoice_payment_id' => 'integer',
        'mode' => 'string',
        'is_failed' => 'boolean',
        'failure_status' => 'string',
        'failure_reason' => 'string',
        'failure_date' => 'immutable_datetime',
        'failure_payload' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'xid',
        'invoice_payment_id',
        'mode',
        'is_failed',
        'failure_status',
        'failure_reason',
        'failure_date',
        'failure_payload',
    ];

    protected function setFailureStatusAttribute(mixed $value): void
    {
        $value = $value instanceof PaymentFailureStatus ? $value->value : $value;
        $this->attributes['failure_status'] = $value;
    }

    protected function setModeAttribute(mixed $value): void
    {
        $value = $value instanceof ReportingMode ? $value->value : $value;
        $this->attributes['mode'] = $value;
    }

    protected function setFailurePayloadAttribute(mixed $value): void
    {
        $value = $value !== null ? $this->castAttributeAsJson('failure_payload', $value) : null;
        $this->attributes['failure_payload'] = $value;
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(): array
    {
        $data = $this->attributesForSerialization();
        return [
            'mode' => $data['mode'],
            'failure' => !$data['is_failed'] ? null : [
                'status' => $data['failure_status'],
                'reason' => $data['failure_reason'],
                'date' => $data['failure_date'],
            ],
            'created_at' => $data['created_at'],
        ];
    }
}
