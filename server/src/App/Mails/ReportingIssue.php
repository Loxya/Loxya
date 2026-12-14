<?php
declare(strict_types=1);

namespace Loxya\Mails;

use Loxya\Contracts\Mailable;
use Loxya\Models\Invoice;
use Loxya\Models\InvoicePaymentReporting;
use Loxya\Models\InvoiceReportingStatusEntry;
use Loxya\Models\User;
use Loxya\Support\Invoicing\InvoiceReportingStatus;

/**
 * Email de signalement des anomalies de transmission électronique.
 *
 * @phpstan-type InvoiceIssue array{
 *     invoice: Invoice,
 *     step: InvoiceReportingStatusEntry|null,
 *     has_routing_failure: bool,
 *     payment: InvoicePaymentReporting|null,
 * }
 */
final class ReportingIssue extends Mailable
{
    protected const string VIEW = 'notifications/reporting/issues';

    /**
     * @param User               $recipient Le destinataire du signalement.
     * @param list<InvoiceIssue> $issues    Les anomalies relevées par facture.
     */
    public function __construct(
        public readonly User $recipient,
        public readonly array $issues,
    ) {}

    #[\Override]
    public function getSubject(): string
    {
        return $this->getI18n()->plural(
            'reporting-issues-notification',
            count($this->issues),
        );
    }

    public function getViewData(): array
    {
        $i18n = $this->getI18n();

        $translateReason = static fn (?string $reason): ?string => (
            $reason !== null
                ? $i18n->translate(
                    sprintf('reporting-reasons.%s', $reason),
                    fallback: $i18n->translate(
                        'reporting-reasons.@UNHANDLED_REASON',
                        ['code' => $reason],
                    ),
                )
                : null
        );

        return [
            'recipient' => $this->recipient,
            'issues' => array_map(
                static function (array $issue) use ($i18n, $translateReason): array {
                    $invoice = $issue['invoice'];
                    $step = $issue['step'];
                    $payment = $issue['payment'];
                    $buyer = $invoice->buyer;
                    $client = $buyer->company?->legal_name ?? $buyer->full_name;
                    $status = $step !== null
                        ? InvoiceReportingStatus::from($step->status)
                        : null;

                    [$kind, $isWarning] = match (true) {
                        // - Sans étape en cause, c'est l'échec de la déclaration d'un
                        //   règlement qui motive le signalement, le document étant passé.
                        $status === null => ['payment-failed', false],
                        $issue['has_routing_failure'] => ['not-delivered', true],
                        $status->isRejected() => ['rejected', false],
                        $status === InvoiceReportingStatus::REFUSED => ['refused', false],
                        $status === InvoiceReportingStatus::SUSPENDED => ['suspended', true],
                        $status === InvoiceReportingStatus::PARTIALLY_APPROVED => (
                            ['partially-approved', true]
                        ),
                        $status === InvoiceReportingStatus::DISPUTED => ['disputed', true],
                        default => ['unexpected', false],
                    };

                    return [
                        'invoice' => $invoice,
                        'client' => $client,
                        'isWarning' => $isWarning,
                        'title' => $i18n->translate(vsprintf(
                            'reporting-issue.titles.%s.%s',
                            [$kind, !$invoice->is_credit_note ? 'invoice' : 'credit-note'],
                        )),
                        'explanation' => $i18n->translate(
                            sprintf('reporting-issue.explanations.%s', $kind),
                            compact('client'),
                        ),

                        // - Les motifs invoqués, par la plateforme ou par le client.
                        'reason' => [
                            'invoice' => $translateReason($step?->reason),
                            'payment' => $translateReason($payment?->failure_reason),
                        ],

                        // - La déclaration d'un règlement peut avoir échoué en
                        //   plus de l'anomalie portant sur le document lui-même.
                        'hasFailedPayment' => $status !== null && $payment !== null,
                    ];
                },
                $this->issues,
            ),
        ];
    }
}
