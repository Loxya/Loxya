<?php
declare(strict_types=1);

namespace Loxya\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Loxya\Contracts\Serializable;
use Loxya\Models\Traits\Serializer;
use Loxya\Support\Arr;
use Loxya\Support\Assert;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Validation\Validator as V;

/**
 * Le reporting d'une facture.
 *
 * @property-read ?int $id
 * @property string|null $xid
 * @property int $invoice_id
 * @property-read Invoice $invoice
 * @property value-of<ReportingMode> $mode
 * @property-read InvoiceReportingStatusEntry|null $status
 * @property-read bool $is_delivered
 * @property-read bool $is_rejected
 * @property-read bool $is_failed
 * @property-read bool $is_transitional
 * @property-read bool $is_stalled
 * @property-read bool $has_issue
 * @property-read bool $has_routing_failure
 * @property CarbonImmutable $created_at
 *
 * @property-read Collection<array-key, InvoiceReportingStatusEntry> $statuses
 *
 * @method static Builder<static> stalled()
 * @method static Builder<static> rejected()
 * @method static Builder<static> withRoutingFailure()
 * @method static Builder<static> withLatestStatus(InvoiceReportingStatus|array $status)
 */
#[Table('invoice_reporting')]
final class InvoiceReporting extends BaseModel implements Serializable
{
    use Serializer;

    public const string|null UPDATED_AT = null;

    /**
     * Délai, en jours, au-delà duquel une transmission restée sur une
     * étape de passage est considérée comme au point mort.
     */
    private const int STALL_DELAY = 2;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->validation = fn () => [
            'xid' => V::custom($this->checkXid(...)),
            'invoice_id' => V::custom($this->checkInvoiceId(...)),
            'mode' => V::enumValue(ReportingMode::class),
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

    protected function checkInvoiceId(mixed $value): mixed
    {
        V::nullable(V::intVal())->check($value);

        // - L'identifiant de la facture n'est pas encore défini, on skip.
        if (!$this->exists && $value === null) {
            return true;
        }

        $invoice = Invoice::withTrashed()->find($value);
        if ($invoice === null) {
            return false;
        }

        return !$this->exists || $this->isDirty('invoice_id')
            ? !$invoice->trashed()
            : true;
    }

    // ------------------------------------------------------
    // -
    // -    Relations
    // -
    // ------------------------------------------------------

    protected $with = ['status', 'statuses'];

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)
            ->withTrashed();
    }

    /** @return HasOne<InvoiceReportingStatusEntry, $this> */
    public function status(): HasOne
    {
        return $this->hasOne(InvoiceReportingStatusEntry::class, 'reporting_id')
            ->latestOfMany(['date', 'id']);
    }

    /** @return HasMany<InvoiceReportingStatusEntry, $this> */
    public function statuses(): HasMany
    {
        return $this->hasMany(InvoiceReportingStatusEntry::class, 'reporting_id')
            ->orderBy('date', \SortDirection::Descending)
            ->orderBy('id', \SortDirection::Descending);
    }

    // ------------------------------------------------------
    // -
    // -    Mutators
    // -
    // ------------------------------------------------------

    protected $casts = [
        'xid' => 'string',
        'invoice_id' => 'integer',
        'mode' => 'string',
        'created_at' => 'immutable_datetime',
    ];

    protected function getIsDeliveredAttribute(): bool
    {
        // - Seul l'e-invoicing remet le document au client.
        if ($this->mode !== ReportingMode::EINVOICING->value) {
            return false;
        }

        // - Si on a pas encore de statut, on part du
        //   principe que c'est bon, pour le moment.
        $statusEntry = $this->status;
        if ($statusEntry === null) {
            return true;
        }

        // - Si ce n'est pas un statut impliquant l'acheminement, on ne va pas plus loin.
        $status = InvoiceReportingStatus::from($statusEntry->status);
        if (!$status->isDelivered()) {
            return false;
        }

        // - On regarde enfin s'il n'y a pas eu d'erreur lors de l'acheminement.
        return !$this->has_routing_failure;
    }

    protected function getIsRejectedAttribute(): bool
    {
        $isRejected = static fn (InvoiceReportingStatusEntry $entry) => (
            InvoiceReportingStatus::from($entry->status)->isRejected()
        );

        // - L'e-invoicing suit un cycle : seule sa dernière étape dit où en est la
        //   transmission, une plus ancienne ayant pu être suivie d'une reprise.
        if ($this->mode === ReportingMode::EINVOICING->value) {
            return $this->status !== null && $isRejected($this->status);
        }

        // - Ailleurs il n'y a pas de cycle : le rejet est un
        //   événement, qui se cherche donc sur tout l'historique.
        return $this->statuses->contains($isRejected);
    }

    protected function getIsFailedAttribute(): bool
    {
        // - Un dépôt sans aucune étape de franchie est aussi en transition.
        $statusEntry = $this->status;
        if ($statusEntry === null) {
            return false;
        }

        // - Seul l'e-invoicing suit un cycle : refusée ou
        //   rejetée, la transmission n'aboutira plus.
        if ($this->mode !== ReportingMode::EINVOICING->value) {
            return false;
        }

        $status = InvoiceReportingStatus::from($statusEntry->status);
        return $status->isTerminalFailure();
    }

    protected function getIsTransitionalAttribute(): bool
    {
        // - Un dépôt sans aucune étape de franchie est aussi en transition.
        $statusEntry = $this->status;
        if ($statusEntry === null) {
            return true;
        }

        $status = InvoiceReportingStatus::from($statusEntry->status);
        return $status->isTransitional();
    }

    protected function getIsStalledAttribute(): bool
    {
        // - Seul l'e-invoicing suit un cycle de statuts :
        //   ailleurs, il n'y a aucune suite à attendre.
        if ($this->mode !== ReportingMode::EINVOICING->value) {
            return false;
        }

        // - Si ce n'est pas une étape de transition ou qu'il y a eu erreur
        //   de routing (et donc qu'on aura plus de nouveaux statut), on n'est
        //   pas dans un cas d'attente excessive
        $statusEntry = $this->status;
        if (!$this->is_transitional || $statusEntry?->has_routing_failure) {
            return false;
        }

        // - Le délai court depuis la plus récente des deux dates disponibles.
        $stalledSince = (
            $statusEntry?->date->max($this->created_at)
                ?? $this->created_at
        );

        $deadline = CarbonImmutable::now()->subDays(static::STALL_DELAY);
        return $stalledSince->isBefore($deadline);
    }

    protected function getHasIssueAttribute(): bool
    {
        $status = $this->status !== null
            ? InvoiceReportingStatus::from($this->status->status)
            : null;

        // - Si on a pas encore de statut, on part du
        //   principe qu'on est bon, pour le moment.
        if ($status === null) {
            return false;
        }

        // - Sinon si le statut implique un problème ou
        //   que l'acheminement n'a pas eu lieu...
        $isUndelivered = (
            $this->mode === ReportingMode::EINVOICING->value &&
            !$this->is_delivered
        );
        return $status->isIssue() || $isUndelivered;
    }

    protected function getHasRoutingFailureAttribute(): bool
    {
        // - Seul l'e-invoicing remet le document au client.
        if ($this->mode !== ReportingMode::EINVOICING->value) {
            return false;
        }
        return $this->status?->has_routing_failure ?? false;
    }

    // ------------------------------------------------------
    // -
    // -    Setters
    // -
    // ------------------------------------------------------

    protected $fillable = [
        'xid',
        'invoice_id',
        'mode',
    ];

    protected function setModeAttribute(mixed $value): void
    {
        $value = $value instanceof ReportingMode ? $value->value : $value;
        $this->attributes['mode'] = $value;
    }

    // ------------------------------------------------------
    // -
    // -    Query Scopes
    // -
    // ------------------------------------------------------

    /**
     * @param Builder<static> $query
     * @param InvoiceReportingStatus[]|InvoiceReportingStatus $status
     *
     * @return Builder<static>
     */
    protected function scopeWithLatestStatus(Builder $query, InvoiceReportingStatus|array $status): Builder
    {
        $statuses = !is_array($status) ? [$status] : $status;
        Assert::allIsInstanceOf($statuses, InvoiceReportingStatus::class);

        // - Seul l'e-invoicing suit un cycle de statuts : ailleurs, la
        //   dernière étape ne dit rien de l'état de la transmission.
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->where('mode', ReportingMode::EINVOICING->value)
                ->whereHas('status', static fn (Builder $statusQuery) => (
                    $statusQuery->whereIn('status', array_map(
                        static fn (InvoiceReportingStatus $status) => $status->value,
                        $statuses,
                    ))
                ))
        ));
    }

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeRejected(Builder $query): Builder
    {
        $rejections = collect(InvoiceReportingStatus::cases())
            ->filter(static fn (InvoiceReportingStatus $status) => $status->isRejected())
            ->map(static fn (InvoiceReportingStatus $status) => $status->value)
            ->values()
            ->all();

        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                ->where(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        ->where('mode', ReportingMode::EINVOICING->value)
                        ->whereHas('status', static fn (Builder $statusQuery) => (
                            $statusQuery->whereIn('status', $rejections)
                        ))
                ))
                ->orWhere(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        ->where('mode', '!=', ReportingMode::EINVOICING->value)
                        ->whereHas('statuses', static fn (Builder $statusQuery) => (
                            $statusQuery->whereIn('status', $rejections)
                        ))
                ))
        ));
    }

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeWithRoutingFailure(Builder $query): Builder
    {
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                // - Seul l'e-invoicing remet le document au client.
                ->where('mode', ReportingMode::EINVOICING->value)
                ->whereHas('status', static fn (Builder $statusQuery) => (
                    $statusQuery->withRoutingFailure()
                ))
        ));
    }

    /**
     * @param Builder<static> $query
     *
     * @return Builder<static>
     */
    protected function scopeStalled(Builder $query): Builder
    {
        $deadline = CarbonImmutable::now()->subDays(static::STALL_DELAY);
        return $query->where(static fn (Builder $subQuery) => (
            $subQuery
                // - Seul l'e-invoicing suit un cycle de statuts :
                //   ailleurs, il n'y a aucune suite à attendre.
                ->where('mode', ReportingMode::EINVOICING->value)
                ->where(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        // - Déposée sans qu'aucune étape ne soit remontée.
                        ->where(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->whereDoesntHave('statuses')
                                ->where('created_at', '<', $deadline)
                        ))
                        // - Ou restée sur une étape de passage, une étape qui
                        //   clôt le dépôt sans l'acheminer n'en étant pas une.
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->where('created_at', '<', $deadline)
                                ->whereHas('status', static fn (Builder $statusQuery) => (
                                    $statusQuery
                                        ->whereIn('status', (
                                            collect(InvoiceReportingStatus::cases())
                                                ->filter(static fn (InvoiceReportingStatus $status) => (
                                                    $status->isTransitional()
                                                ))
                                                ->map(static fn (InvoiceReportingStatus $status) => (
                                                    $status->value
                                                ))
                                                ->values()
                                                ->all()
                                        ))
                                        ->where('date', '<', $deadline)
                                        ->whereNot(static fn (Builder $statusSubQuery) => (
                                            $statusSubQuery->withRoutingFailure()
                                        ))
                                ))
                        ))
                ))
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

        // - Hors e-invoicing (e-reporting, ou report déclaré manuellement).
        if ($this->mode !== ReportingMode::EINVOICING->value) {
            return Arr::only($data, ['mode', 'created_at']);
        }

        // - E-invoicing.
        $status = $this->status;
        return [
            'mode' => $data['mode'],
            'status' => $status?->status,
            'reason' => $status?->reason,
            'message' => $status?->message,
            'is_delivered' => $this->is_delivered,
            'history' => $this->statuses,
            'created_at' => $data['created_at'],
            'updated_at' => $status !== null
                ? $this->serializeDate($status->date)
                : null,
        ];
    }
}
