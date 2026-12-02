<?php
declare(strict_types=1);

namespace Loxya\Controllers;

use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Illuminate\Database\Eloquent\Builder;
use Loxya\Config\Config;
use Loxya\Config\Enums\BillingMode;
use Loxya\Errors\Enums\ApiErrorCode;
use Loxya\Errors\Exception\ApiServiceUnavailableException;
use Loxya\Errors\Exception\HttpPaymentRequiredException;
use Loxya\Errors\Exception\HttpUnprocessableEntityException;
use Loxya\Http\Request;
use Loxya\Models\Beneficiary;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Invoice;
use Loxya\Models\InvoicePayment;
use Loxya\Services\Auth;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Validation\ValidationsException;
use Psr\Http\Message\ResponseInterface;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpNotFoundException;
use Slim\Http\Response;

final class InvoiceController extends BaseController
{
    public function getAll(Request $request, Response $response): ResponseInterface
    {
        if (Config::get('billingMode') === BillingMode::NONE) {
            throw new HttpNotFoundException($request);
        }

        $search = $request->getSearchArrayQueryParam('search');
        $limit = $request->getIntegerQueryParam('limit');
        $orderBy = $request->getOrderByQueryParams('orderBy', 'ascending', Invoice::class);

        // - Filtres
        $date = $request->getComplexDateQueryParam('date', ['=', '<', '>']);
        $dueDate = $request->getComplexDateQueryParam('dueDate', ['=', '<', '>']);
        $amount = $request->getComplexNumericQueryParam('amount', ['=', '<', '>']);
        $statuses = $request->getEnumArrayQueryParam('status', InvoiceStatus::class);
        $onlyWithIssues = $request->getBooleanQueryParam('withIssues');

        $query = Invoice::query()
            ->when(!empty($search), static fn (Builder $subQuery) => (
                $subQuery->search($search)
            ))
            ->when(!empty($statuses), static fn (Builder $subQuery) => (
                $subQuery->withStatus($statuses)
            ))
            ->when($onlyWithIssues, static fn (Builder $subQuery) => (
                $subQuery->withIssues()
            ))
            ->when($date !== null, static fn (Builder $subQuery) => (
                $subQuery->whereDate('date', $date['operator'], $date['value'])
            ))
            ->when($dueDate !== null, static fn (Builder $subQuery) => (
                $subQuery->where(static fn (Builder $subQuery) => (
                    $subQuery
                        // - Si on cherche à savoir si la date d'échéance est postérieure à une date
                        //   et qu'il n'y a pas de date d'échéance, alors elle est forcément après.
                        ->when($dueDate['operator'] === '>', static fn (Builder $subSubQuery) => (
                            $subSubQuery->orWhereNull('due_date')
                        ))
                        ->orWhere(static fn (Builder $subSubQuery) => (
                            $subSubQuery
                                ->whereNotNull('due_date')
                                ->whereDate('due_date', $dueDate['operator'], $dueDate['value'])
                        ))
                ))
            ))
            ->when($amount !== null, static fn (Builder $subQuery) => (
                $subQuery->where(static fn (Builder $subSubQuery) => (
                    $subSubQuery
                        ->where(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->where('is_credit_note', false)
                                ->where('total_without_taxes', $amount['operator'], $amount['value'])
                        ))
                        ->orWhere(static fn (Builder $subSubSubQuery) => (
                            $subSubSubQuery
                                ->where('is_credit_note', true)
                                ->where(
                                    'total_without_taxes',
                                    match ($amount['operator']) {
                                        '<' => '>',
                                        '>' => '<',
                                        default => '=',
                                    },
                                    -$amount['value'],
                                )
                        ))
                ))
            ))
            ->when($orderBy !== null, static fn (Builder $subQuery) => (
                $subQuery->orderBy($orderBy['column'], $orderBy['direction'])
            ));

        $results = $this->paginate($request, $query, $limit);
        return $response->withJson($results, StatusCode::STATUS_OK);
    }

    public function getStats(Request $request, Response $response): ResponseInterface
    {
        if (Config::get('billingMode') === BillingMode::NONE) {
            throw new HttpNotFoundException($request);
        }

        $stats = [
            'failures_count' => Invoice::withFailures(includeHandled: false)->count(),
            'issues_count' => Invoice::withIssues()->count(),
        ];

        return $response->withJson($stats, StatusCode::STATUS_OK);
    }

    public function getOne(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function getOnePdf(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        return $invoice->toPdf()->asResponse($response);
    }

    public function getOneUbl(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Si l'UBL n'est pas applicable pour cette facture, on renvoie une 404.
        if (!$invoice->supportsUbl()) {
            throw new HttpNotFoundException($request);
        }

        return $invoice->toUbl()->asResponse($response);
    }

    public function addPayment(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Les factures "legacy" ne gèrent pas les paiements.
        if ($invoice->format < BillingFormat::V3->value) {
            throw new HttpUnprocessableEntityException($request, (
                "Payments are not supported for legacy invoices."
            ));
        }

        // - Les factures annulées n'acceptent plus de paiements.
        if ($invoice->is_cancelled) {
            throw new HttpUnprocessableEntityException($request, (
                "Payments cannot be recorded for a cancelled invoice."
            ));
        }

        // - Une facture interne n'appelle aucun remboursement.
        if ($invoice->is_internal) {
            throw new HttpUnprocessableEntityException($request, (
                "Payments cannot be recorded for an internal invoice."
            ));
        }

        // - Une facture avec une anomalie ou un litige de transmission
        //   n'accepte pas de paiement tant qu'il n'est pas résolu.
        if ($invoice->has_failures || $invoice->status === InvoiceStatus::DISPUTED->value) {
            throw new HttpUnprocessableEntityException($request, (
                "Payments cannot be recorded while the invoice has unresolved issues."
            ));
        }

        $postData = (array) $request->getParsedBody();
        if (empty($postData)) {
            throw new HttpBadRequestException($request, "No data was provided.");
        }

        try {
            $payment = $invoice->addPayment($postData);
        } catch (\InvalidArgumentException $e) {
            throw new HttpBadRequestException($request, $e->getMessage());
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        return $response->withJson($payment, StatusCode::STATUS_CREATED);
    }

    public function updateStatus(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        $newStatus = $request->getParsedBodyParam('status');
        if ($newStatus === null) {
            throw new HttpBadRequestException($request, "Missing required status.");
        }

        // - Une facture interne n'a rien à envoyer : son statut n'évolue pas.
        if ($invoice->is_internal) {
            throw new HttpUnprocessableEntityException($request, (
                "The status of an internal invoice cannot be changed."
            ));
        }

        // - Une facture transmise en e-invoicing voit son statut entièrement piloté
        //   par la plateforme (cycle de transmission) : Il n'est plus modifiable
        //   manuellement.
        $reportingMode = $invoice->reporting?->mode;
        $isReportingPiloted = (
            $reportingMode !== null &&
            $reportingMode !== ReportingMode::EREPORTING->value
        );
        if ($isReportingPiloted) {
            throw new HttpUnprocessableEntityException($request, (
                "The status of an invoice whose transmission drives it cannot be changed manually."
            ));
        }

        // - Les statuts dérivés ne sont pas modifiables manuellement, tout
        //   comme le statut "brouillon" qui ne peut être assigné que via
        //   la création initiale.
        $assignableStatuses = [
            InvoiceStatus::PENDING->value,
            InvoiceStatus::SENT->value,
        ];
        if (!in_array($newStatus, $assignableStatuses, true)) {
            throw new HttpBadRequestException($request, "This status cannot be set manually.");
        }

        // - Passer une facture soumise au reporting en "envoyée"
        //   revient à demander ou marquer sa transmission électronique.
        $shouldReport = (
            $newStatus === InvoiceStatus::SENT->value
            && $invoice->has_reporting
            && !$invoice->is_reported
        );
        try {
            if ($shouldReport) {
                if (Config::hasSubscription()) {
                    // - Loxya ne peut rien transmettre au nom d'une organisation
                    //   dont l'identité n'est pas vérifiée.
                    if (!Config::isOrganizationIdentityVerified()) {
                        throw new HttpUnprocessableEntityException($request, (
                            "The identity of this organization has not been verified yet."
                        ));
                    }

                    // - Transmission via Loxya.
                    $reported = $invoice->report();
                    if (!$reported) {
                        throw new ApiServiceUnavailableException(
                            ApiErrorCode::INVOICE_TRANSMISSION_FAILED,
                            "The electronic transmission could not be completed.",
                        );
                    }
                } else {
                    // - Sans abonnement, Loxya ne peut pas transmettre : passer en "envoyée"
                    //   revient à déclarer la facture transmise manuellement (hors Loxya).
                    $invoice->markReported();
                }
            }

            $invoice->status = $newStatus;
            $invoice->save();
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $invoice->refresh()->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function finalize(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        if (!$invoice->is_draft) {
            throw new HttpUnprocessableEntityException($request, (
                "Only draft invoices can be finalized."
            ));
        }

        try {
            $invoice = $invoice->finalize();
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function create(Request $request, Response $response): ResponseInterface
    {
        if (Config::get('billingMode') === BillingMode::NONE) {
            throw new HttpNotFoundException($request);
        }

        $postData = (array) $request->getParsedBody();
        if (empty($postData)) {
            throw new HttpBadRequestException($request, "No data was provided.");
        }

        $buyerId = Arr::pull($postData, 'buyer_id');
        if ($buyerId === null) {
            throw new ValidationsException(['buyer_id' => __('mandatory-field')]);
        }

        $buyer = is_int($buyerId) || ctype_digit((string) $buyerId)
            ? Beneficiary::find((int) $buyerId)
            : null;

        if ($buyer === null) {
            throw new ValidationsException(['buyer_id' => __('invalid-field')]);
        }

        try {
            $invoice = Invoice::createFromScratch($buyer, $postData, Auth::user());
        } catch (\InvalidArgumentException) {
            throw new HttpBadRequestException($request);
        }

        $payload = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($payload, StatusCode::STATUS_CREATED);
    }

    public function cancel(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        try {
            $cancellation = Invoice::createCancellation($invoice, Auth::user());
        } catch (\InvalidArgumentException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $cancellation->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_CREATED);
    }

    public function markDelivered(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Une facture annulée a été remplacée par son avoir :
        //   il n'y a plus de document à remettre.
        if ($invoice->is_cancelled) {
            throw new HttpUnprocessableEntityException($request, (
                "A cancelled invoice cannot be marked as delivered."
            ));
        }

        // - Déjà déclarée remise : il n'y a rien à redéclarer.
        if ($invoice->is_manually_delivered) {
            throw new HttpUnprocessableEntityException($request, (
                "This invoice has already been marked as delivered."
            ));
        }

        if ($invoice->status !== InvoiceStatus::REPORTING_UNDELIVERED->value) {
            throw new HttpUnprocessableEntityException($request, (
                "This invoice has not been left undelivered."
            ));
        }

        try {
            $invoice->markDelivered();
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function markManuallyHandled(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Un document annulé n'a plus rien à signaler.
        if ($invoice->is_cancelled) {
            throw new HttpUnprocessableEntityException($request, (
                "A cancelled invoice cannot be marked as manually handled."
            ));
        }

        // - Si le document peut être annulé, il n'y a pas a passer
        //   par le marquage manuel qui n'est là qu'en dernier recours.
        if ($invoice->is_cancellable) {
            throw new HttpUnprocessableEntityException($request, (
                "A cancellable invoice cannot be marked as manually handled."
            ));
        }

        if (!$invoice->is_reporting_failed) {
            throw new HttpUnprocessableEntityException($request, (
                "Only a refused or rejected invoice can be marked as manually handled."
            ));
        }

        // - Déjà géré manuellement : il n'y a rien à redéclarer.
        if ($invoice->is_manually_handled) {
            throw new HttpUnprocessableEntityException($request, (
                "This invoice is already manually handled."
            ));
        }

        try {
            $invoice->markManuallyHandled();
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function report(Request $request, Response $response): ResponseInterface
    {
        // - Marquage manuel : L'utilisateur déclare avoir transmis la facture par
        //   un autre moyen (plateforme tierce), typiquement faute d'abonnement
        //   actif. Loxya ne transmet rien, il enregistre la déclaration.
        $isManual = $request->getBooleanQueryParam('manual');

        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Les factures brouillons ne peuvent pas être transmises.
        if ($invoice->is_draft) {
            throw new HttpUnprocessableEntityException($request, (
                "Draft invoices cannot be reported."
            ));
        }

        // - Si la facture ne doit pas être reportée, il n'y
        //   a rien à reporter ou à marquer comme reporté.
        if (!$invoice->has_reporting) {
            throw new HttpUnprocessableEntityException($request, (
                "An invoice without reporting cannot be reported."
            ));
        }

        // - Une facture annulée non envoyée ne part plus
        //   elle-même, elle a donné lieu à un avoir interne.
        if ($invoice->is_cancelled && !$invoice->is_reported) {
            throw new HttpUnprocessableEntityException($request, (
                "A cancelled invoice cannot be reported."
            ));
        }

        // - Déjà transmise et sans paiement en attente de report.
        if ($invoice->is_reported && !$invoice->has_unreported_payments) {
            throw new HttpUnprocessableEntityException($request, (
                "This invoice has nothing left to report."
            ));
        }

        try {
            if (!$isManual) {
                // - Hors marquage manuel, c'est Loxya Cloud qui transmet :
                //   => Un abonnement actif est requis.
                if (!Config::hasSubscription()) {
                    throw new HttpPaymentRequiredException($request, (
                        "An active Loxya Cloud subscription is required to transmit."
                    ));
                }

                // - Et l'identité de l'organisation doit avoir été vérifiée.
                if (!Config::isOrganizationIdentityVerified()) {
                    throw new HttpUnprocessableEntityException($request, (
                        "The identity of this organization has not been verified yet."
                    ));
                }

                $reported = $invoice->report();
                if (!$reported) {
                    throw new ApiServiceUnavailableException(
                        ApiErrorCode::INVOICE_TRANSMISSION_FAILED,
                        "The electronic transmission could not be completed.",
                    );
                }
            } else {
                $invoice->markReported();
            }
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function reportPayment(Request $request, Response $response): ResponseInterface
    {
        // - Marquage manuel : l'utilisateur déclare avoir transmis
        //   cet encaissement par un autre moyen.
        $isManual = $request->getBooleanQueryParam('manual');

        $id = $request->getIntegerAttribute('id');
        $paymentId = $request->getIntegerAttribute('paymentId');
        $invoice = Invoice::findOrFail($id);

        $payment = $invoice->payments->first((
            static fn (InvoicePayment $candidate) => (
                $candidate->id === $paymentId
            )
        ));
        if ($payment === null) {
            throw new HttpNotFoundException($request);
        }

        // - Un encaissement déjà transmis, ou qui n'a pas à l'être, n'a rien à rejouer.
        if (!$payment->has_reporting || $payment->is_reported) {
            throw new HttpUnprocessableEntityException($request, (
                "This payment has nothing left to report."
            ));
        }

        // - Un encaissement ne se déclare qu'une fois sa facture elle-même
        //   transmise : avant, il partira avec elle. Sur une facture annulée
        //   sans jamais avoir été transmise, il n'y a plus rien à déclarer.
        if (!$invoice->is_reported || $invoice->is_reporting_rejected) {
            throw new HttpUnprocessableEntityException($request, match (true) {
                $invoice->is_cancelled => (
                    "The payments of a cancelled invoice cannot be reported."
                ),
                $invoice->is_reporting_rejected => (
                    "The payments of a rejected invoice cannot be reported."
                ),
                default => (
                    "The payments of an invoice that has not been reported yet cannot be reported."
                ),
            });
        }

        try {
            if (!$isManual) {
                // - Hors marquage manuel, c'est Loxya Cloud qui transmet :
                //   => Un abonnement actif est requis.
                if (!Config::hasSubscription()) {
                    throw new HttpPaymentRequiredException($request, (
                        "An active Loxya Cloud subscription is required to transmit."
                    ));
                }

                // - Et l'identité de l'organisation doit avoir été vérifiée.
                if (!Config::isOrganizationIdentityVerified()) {
                    throw new HttpUnprocessableEntityException($request, (
                        "The identity of this organization has not been verified yet."
                    ));
                }

                if (!$payment->report()) {
                    throw new ApiServiceUnavailableException(
                        ApiErrorCode::INVOICE_TRANSMISSION_FAILED,
                        "The electronic transmission could not be completed.",
                    );
                }
            } else {
                $payment->markReported();
            }
        } catch (\DomainException $e) {
            throw new HttpUnprocessableEntityException($request, $e->getMessage());
        }

        $invoice->refresh();
        $data = $invoice->serialize(Invoice::SERIALIZE_DETAILS);
        return $response->withJson($data, StatusCode::STATUS_OK);
    }

    public function delete(Request $request, Response $response): ResponseInterface
    {
        $id = $request->getIntegerAttribute('id');
        $invoice = Invoice::findOrFail($id);

        // - Seuls les brouillons peuvent être supprimés.
        if (!$invoice->is_draft) {
            throw new HttpUnprocessableEntityException($request, "Only draft invoices can be deleted.");
        }

        if (!$invoice->forceDelete()) {
            throw new \RuntimeException("An unknown error occurred while deleting the invoice.");
        }

        return $response->withStatus(StatusCode::STATUS_NO_CONTENT);
    }
}
