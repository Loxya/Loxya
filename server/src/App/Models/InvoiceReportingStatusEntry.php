<?php
declare(strict_types=1);

namespace Loxya\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Loxya\Contracts\Serializable;
use Loxya\Models\Traits\Serializer;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Validation\Validator as V;

/**
 * Une entrée de statut de reporting d'une facture.
 *
 * @property-read ?int $id
 * @property string|null $xid
 * @property int $reporting_id
 * @property-read InvoiceReporting $reporting
 * @property CarbonImmutable $date
 * @property value-of<InvoiceReportingStatus> $status
 * @property string|null $reason
 * @property string|null $message
 * @property array|null $payload
 * @property-read bool $has_routing_failure
 * @property CarbonImmutable $created_at
 *
 * @method static Builder<static> withRoutingFailure()
 */
#[Table('invoice_reporting_statuses')]
final class InvoiceReportingStatusEntry extends BaseModel implements Serializable
{
    use Serializer;

    public const string|null UPDATED_AT = null;

    /**
     * Motifs de dépôt signifiant que la plateforme n'a pas pu acheminer la facture,
     * faute d'adresse de facturation électronique active chez l'acheteur.
     *
     * Les données de la facture ont bien été déclarées à l'administration, mais le
     * document n'a pas été remis : c'est au vendeur de le transmettre.
     */
    public const array ROUTING_FAILURE_REASONS = ['NON_TRANSMISE'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'xid' => V::custom($this->checkXid(...)),
            'reporting_id' => V::custom($this->checkReportingId(...)),
            'date' => V::dateTime(),
            'status' => V::enumValue(InvoiceReportingStatus::class),
            'reason' => V::nullable(V::stringVal()),
            'message' => V::nullable(V::stringVal()),
            'payload' => V::nullable(V::json()),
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

        if ($value === null) {
            return true;
        }

        $alreadyExists = static::query()
            ->where('xid', $value)
            ->when($this->exists, fn (Builder $subQuery) => (
                $subQuery->where('id', '!=', $this->id)
            ))
            ->exists();

        return !$alreadyExists;
    }

    protected function checkReportingId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - L'identifiant du reporting n'est pas encore défini, on skip.
        if (!$this->exists && $value === null) {
            return true;
        }

        return InvoiceReporting::includes($value);
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    /** @return BelongsTo<InvoiceReporting, $this> */
    public function reporting(): BelongsTo
    {
        return $this->belongsTo(InvoiceReporting::class);
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'xid' => 'string',
        'reporting_id' => 'integer',
        'date' => 'immutable_datetime',
        'status' => 'string',
        'reason' => 'string',
        'message' => 'string',
        'payload' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    protected function getHasRoutingFailureAttribute(): bool
    {
        // - Seul le dépôt porte un motif d'acheminement.
        if ($this->status !== InvoiceReportingStatus::SUBMITTED->value) {
            return false;
        }

        $reason = $this->reason !== null
            ? mb_strtoupper($this->reason)
            : null;

        return $reason !== null && Arr::some(
            static::ROUTING_FAILURE_REASONS,
            static fn (string $code) => (
                str_contains($reason, $code)
            ),
        );
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'xid',
        'reporting_id',
        'date',
        'status',
        'reason',
        'message',
        'payload',
    ];

    protected function setStatusAttribute(mixed $value): void
    {
        $value = $value instanceof InvoiceReportingStatus ? $value->value : $value;
        $this->attributes['status'] = $value;
    }

    protected function setPayloadAttribute(mixed $value): void
    {
        $value = is_array($value) && empty($value) ? null : $value;
        $value = $value !== null ? $this->castAttributeAsJson('payload', $value) : null;
        $this->attributes['payload'] = $value;
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeWithRoutingFailure(Builder $query): Builder
    {
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->where(
                    $subQuery->qualifyColumn('status'),
                    InvoiceReportingStatus::SUBMITTED->value,
                )
                ->where(static function (Builder $reasonQuery): void {
                    foreach (self::ROUTING_FAILURE_REASONS as $reason) {
                        $reasonQuery->orWhereRaw(
                            sprintf(
                                "LOCATE(?, UPPER(COALESCE(%s, ''))) > 0",
                                $reasonQuery->qualifyColumn('reason'),
                            ),
                            [$reason],
                        );
                    }
                })
        ));
    }

    // ------------------------------------------------------
    // -
    // -    Serialization
    // -
    // ------------------------------------------------------

    public function serialize(): array
    {
        $data = $this->attributesForSerialization();
        return Arr::only($data, ['date', 'status', 'reason', 'message']);
    }
}
