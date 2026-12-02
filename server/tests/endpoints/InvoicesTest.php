<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Carbon\Carbon;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Illuminate\Support\Collection;
use Loxya\Config\Enums\InvoiceTransmissionMode;
use Loxya\Errors\Enums\ApiErrorCode;
use Loxya\Models\Beneficiary;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\Group;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Estimate;
use Loxya\Models\Event;
use Loxya\Models\Invoice;
use Loxya\Models\User;
use Loxya\Services\Auth;
use Loxya\Services\Cloud;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Support\Invoicing\PaymentMethod;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeEu;
use Loxya\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class InvoicesTest extends ApiTestCase
{
    public static function data(?int $id = null, string $format = Invoice::SERIALIZE_DEFAULT)
    {
        $invoices = new Collection([
            [
                'id' => 1,
                'format' => BillingFormat::V1->value,
                'number' => '2020-00001',
                'order_number' => null,
                'date' => '2020-01-30 14:00:00',
                'due_date' => '2020-02-15',
                'due_delay' => null,
                'status' => InvoiceStatus::PARTIALLY_PAID->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/1/pdf',
                    'ubl' => null,
                ],
                'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => false,
                'has_failures' => false,
                'has_issues' => false,
                'has_reporting' => false,
                'has_data_reporting_only' => false,
                'has_external_reporting' => false,
                'has_payment_reporting' => false,
                'is_delivered' => false,
                'is_manually_handled' => false,
                'reporting_channel' => null,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => false,
                'is_prepayment' => false,
                'is_prepayment_final' => false,
                'is_cancellable' => false,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => true,
                'total_without_taxes' => '544.13',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'name' => 'T.V.A.',
                        'is_rate' => true,
                        'value' => '20.000',
                        'total' => '60.00',
                    ],
                ],
                'total_with_taxes' => '604.13',
                'parent_estimate' => null,
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'fr',
                'reporting' => null,
                'payments' => [
                    [
                        'id' => 1,
                        'date' => '2020-02-01 10:00:00',
                        'method' => PaymentMethod::CARD->value,
                        'amount' => '200.00',
                        'amount_reportable' => [
                            'credit' => '0.00',
                            'debit' => '0.00',
                        ],
                        'taxes_breakdown' => null,
                        'reference' => 'PAY-0001',
                        'has_reporting' => false,
                        'is_failed' => false,
                        'is_reported' => false,
                        'reporting' => null,
                    ],
                    [
                        'id' => 2,
                        'date' => '2020-02-10 15:30:00',
                        'method' => PaymentMethod::TRANSFER->value,
                        'amount' => '150.00',
                        'amount_reportable' => [
                            'credit' => '0.00',
                            'debit' => '0.00',
                        ],
                        'taxes_breakdown' => null,
                        'reference' => null,
                        'has_reporting' => false,
                        'is_failed' => false,
                        'is_reported' => false,
                        'reporting' => null,
                    ],
                ],
                'created_at' => '2020-01-30 14:00:00',
            ],
            [
                'id' => 2,
                'format' => BillingFormat::V4->value,
                'number' => '2020-00002',
                'order_number' => 'BC-0001',
                'date' => '2020-06-16 12:30:45',
                'due_date' => null,
                'due_delay' => 15,
                'status' => InvoiceStatus::PAID->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/2/pdf',
                    'ubl' => null,
                ],
                'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => true,
                'has_failures' => false,
                'has_issues' => false,
                'has_reporting' => true,
                'has_data_reporting_only' => false,
                'has_external_reporting' => false,
                'has_payment_reporting' => false,
                'is_delivered' => true,
                'is_manually_handled' => false,
                'reporting_channel' => ReportingChannel::DEFAULT->value,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => true,
                'is_prepayment' => false,
                'is_prepayment_final' => false,
                'is_cancellable' => true,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => false,
                'total_without_taxes' => '3406.51',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '2380.51',
                        'breakdown' => [
                            'service' => ['base' => '2380.51', 'total' => '476.10'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '476.10',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '10.000',
                        'base' => '1026.00',
                        'breakdown' => [
                            'service' => ['base' => '1026.00', 'total' => '102.60'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '102.60',
                    ],
                ],
                'total_with_taxes' => '3985.21',
                'parent_estimate' => null,
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'en',
                'reporting' => [
                    'mode' => ReportingMode::EINVOICING->value,
                    'status' => InvoiceReportingStatus::PAYMENT_RECEIVED->value,
                    'reason' => null,
                    'message' => null,
                    'is_delivered' => true,
                    'created_at' => '2020-06-16 12:30:50',
                    'updated_at' => '2020-06-20 17:00:00',
                    'history' => [
                        [
                            'date' => '2020-06-20 17:00:00',
                            'status' => InvoiceReportingStatus::PAYMENT_RECEIVED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2020-06-16 16:00:00',
                            'status' => InvoiceReportingStatus::PAYMENT_SENT->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2020-06-16 13:00:00',
                            'status' => InvoiceReportingStatus::APPROVED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2020-06-16 12:30:55',
                            'status' => InvoiceReportingStatus::RECEIVED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2020-06-16 12:30:55',
                            'status' => InvoiceReportingStatus::ISSUED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2020-06-16 12:30:50',
                            'status' => InvoiceReportingStatus::SUBMITTED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                    ],
                ],
                'payments' => [
                    [
                        'id' => 3,
                        'date' => '2020-06-20 09:15:00',
                        'method' => PaymentMethod::TRANSFER->value,
                        'amount' => '3985.21',
                        'amount_reportable' => [
                            'credit' => '0.00',
                            'debit' => '0.00',
                        ],
                        'taxes_breakdown' => [
                            [
                                'type' => TaxRegime::STANDARD->value,
                                'rate' => '20.000',
                                'amount' => '2856.61',
                                'breakdown' => [
                                    'service' => ['base' => '2380.51', 'total' => '476.10'],
                                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                                ],
                            ],
                            [
                                'type' => TaxRegime::STANDARD->value,
                                'rate' => '10.000',
                                'amount' => '1128.60',
                                'breakdown' => [
                                    'service' => ['base' => '1026.00', 'total' => '102.60'],
                                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                                ],
                            ],
                        ],
                        'reference' => 'PAY-0002',
                        'has_reporting' => false,
                        'is_failed' => false,
                        'is_reported' => true,
                        'reporting' => [
                            'mode' => ReportingMode::EINVOICING->value,
                            'failure' => null,
                            'created_at' => '2020-06-20 09:15:00',
                        ],
                    ],
                ],
                'created_at' => '2020-06-16 12:30:45',
            ],
            [
                'id' => 3,
                'format' => BillingFormat::V4->value,
                'number' => '2020-00003',
                'order_number' => null,
                'date' => '2020-09-15 10:00:00',
                'due_date' => '2020-10-15',
                'due_delay' => null,
                'status' => InvoiceStatus::PENDING->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/3/pdf',
                    'ubl' => null,
                ],
                'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => true,
                'has_failures' => false,
                'has_issues' => false,
                'has_reporting' => true,
                'has_data_reporting_only' => true,
                'has_external_reporting' => false,
                'has_payment_reporting' => false,
                'is_delivered' => false,
                'is_manually_handled' => false,
                'reporting_channel' => ReportingChannel::DEFAULT->value,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => true,
                'is_prepayment' => false,
                'is_prepayment_final' => false,
                'is_cancellable' => true,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => true,
                'total_without_taxes' => '75.00',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::REVERSE_CHARGE_SUPPLY->value,
                        'base' => '75.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '75.00', 'total' => '0.00'],
                        ],
                        'reason' => [],
                    ],
                ],
                'total_with_taxes' => '75.00',
                'parent_estimate' => null,
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'fr',
                'reporting' => [
                    'mode' => ReportingMode::EREPORTING->value,
                    'created_at' => '2020-09-15 10:00:05',
                ],
                'payments' => [],
                'created_at' => '2020-09-15 10:00:00',
            ],
            [
                'id' => 4,
                'format' => BillingFormat::V4->value,
                'number' => '2021-00001',
                'order_number' => 'BC-0002',
                'date' => '2021-06-01 10:00:00',
                'due_date' => null,
                'due_delay' => 20,
                'status' => InvoiceStatus::REPORTING_ERROR->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/4/pdf',
                    'ubl' => null,
                ],
                'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => true,
                'has_failures' => true,
                'has_issues' => true,
                'has_reporting' => true,
                'has_data_reporting_only' => false,
                'has_external_reporting' => false,
                'has_payment_reporting' => true,
                'is_delivered' => false,
                'is_manually_handled' => false,
                'reporting_channel' => ReportingChannel::DEFAULT->value,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => true,
                'is_prepayment' => false,
                'is_prepayment_final' => false,
                'is_cancellable' => true,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => false,
                'total_without_taxes' => '705.00',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '0.000',
                        'base' => '5.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '5.00', 'total' => '0.00'],
                        ],
                        'total' => '0.00',
                    ],
                    [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                        'base' => '500.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '500.00', 'total' => '0.00'],
                        ],
                    ],
                    [
                        'type' => TaxRegime::EXEMPTED->value,
                        'reason' => [VatExemptionCodeEu::VATEX_EU_151_1D->value],
                        'base' => '200.00',
                        'breakdown' => [
                            'service' => ['base' => '200.00', 'total' => '0.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                    ],
                ],
                'total_with_taxes' => '705.00',
                'parent_estimate' => null,
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'fr',
                'reporting' => [
                    'mode' => ReportingMode::EINVOICING->value,
                    'status' => InvoiceReportingStatus::REJECTED->value,
                    'reason' => null,
                    'message' => null,
                    'is_delivered' => false,
                    'created_at' => '2021-06-01 10:00:05',
                    'updated_at' => '2021-06-02 09:00:00',
                    'history' => [
                        [
                            'date' => '2021-06-02 09:00:00',
                            'status' => InvoiceReportingStatus::REJECTED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2021-06-01 10:00:05',
                            'status' => InvoiceReportingStatus::SUBMITTED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                    ],
                ],
                'payments' => [
                    [
                        'id' => 5,
                        'date' => '2021-06-15 10:00:00',
                        'method' => PaymentMethod::TRANSFER->value,
                        'amount' => '705.00',
                        'amount_reportable' => [
                            'credit' => '0.00',
                            'debit' => '0.00',
                        ],
                        'taxes_breakdown' => null,
                        'reference' => 'PAY-0003',
                        'has_reporting' => false,
                        'is_failed' => false,
                        'is_reported' => true,
                        'reporting' => [
                            'mode' => ReportingMode::EREPORTING->value,
                            'failure' => null,
                            'created_at' => '2021-06-15 10:00:00',
                        ],
                    ],
                ],
                'created_at' => '2021-06-01 10:00:00',
            ],
            [
                'id' => 5,
                'format' => BillingFormat::V4->value,
                'number' => '2021-00002',
                'order_number' => null,
                'date' => '2021-02-15 10:00:00',
                'due_date' => null,
                'due_delay' => 0,
                'status' => InvoiceStatus::OVERDUE->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/5/pdf',
                    'ubl' => 'http://loxya.test/invoices/5/ubl',
                ],
                'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => true,
                'has_failures' => false,
                'has_issues' => false,
                'has_reporting' => true,
                'has_data_reporting_only' => false,
                'has_external_reporting' => false,
                'has_payment_reporting' => true,
                'is_delivered' => true,
                'is_manually_handled' => false,
                'reporting_channel' => ReportingChannel::DEFAULT->value,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => true,
                'is_prepayment' => true,
                'is_prepayment_final' => false,
                'is_cancellable' => true,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => true,
                'total_without_taxes' => '83.39',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '82.93',
                        'breakdown' => [
                            'service' => ['base' => '82.93', 'total' => '16.59'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '16.59',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                        'base' => '0.46',
                        'breakdown' => [
                            'service' => ['base' => '0.46', 'total' => '0.03'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '0.03',
                    ],
                ],
                'total_with_taxes' => '100.01',
                'parent_estimate' => EstimatesTest::data(1, Estimate::SERIALIZE_EXCERPT),
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'en',
                'reporting' => [
                    'mode' => ReportingMode::EINVOICING->value,
                    'status' => InvoiceReportingStatus::APPROVED->value,
                    'reason' => null,
                    'message' => null,
                    'is_delivered' => true,
                    'created_at' => '2021-02-15 10:00:05',
                    'updated_at' => '2021-02-16 09:00:00',
                    'history' => [
                        [
                            'date' => '2021-02-16 09:00:00',
                            'status' => InvoiceReportingStatus::APPROVED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                        [
                            'date' => '2021-02-15 10:00:05',
                            'status' => InvoiceReportingStatus::SUBMITTED->value,
                            'reason' => null,
                            'message' => null,
                        ],
                    ],
                ],
                'payments' => [],
                'created_at' => '2021-02-15 10:00:00',
            ],
            [
                'id' => 6,
                'format' => BillingFormat::V4->value,
                'number' => '2021-00003',
                'order_number' => null,
                'date' => '2021-08-01 10:00:00',
                'due_date' => null,
                'due_delay' => 30,
                'status' => InvoiceStatus::OVERDUE->value,
                'url' => [
                    'pdf' => 'http://loxya.test/invoices/6/pdf',
                    'ubl' => null,
                ],
                'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                'is_electronic' => false,
                'has_failures' => false,
                'has_issues' => false,
                'has_reporting' => false,
                'has_data_reporting_only' => false,
                'has_external_reporting' => false,
                'has_payment_reporting' => false,
                'is_delivered' => false,
                'is_manually_handled' => false,
                'reporting_channel' => null,
                'is_reportable' => false,
                'is_unreportable' => false,
                'is_reported' => false,
                'is_prepayment' => false,
                'is_prepayment_final' => false,
                'is_cancellable' => true,
                'is_credit_note' => false,
                'is_cancellation' => false,
                'is_internal' => false,
                'is_cancelled' => false,
                'is_overdue' => true,
                'total_without_taxes' => '900.00',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '900.00',
                        'breakdown' => [
                            'service' => ['base' => '900.00', 'total' => '180.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '180.00',
                    ],
                ],
                'total_with_taxes' => '1080.00',
                'parent_estimate' => null,
                'parent_invoice' => null,
                'child_invoice' => null,
                'child_invoices' => [],
                'currency' => 'EUR',
                'lang' => 'fr',
                'reporting' => null,
                'payments' => [],
                'created_at' => '2021-08-01 10:00:00',
            ],
        ]);

        $invoices = match ($format) {
            Invoice::SERIALIZE_EXCERPT => $invoices->map(static fn ($invoice) => (
                Arr::only($invoice, [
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
                    'is_cancelled',
                    'is_overdue',
                    'currency',
                    'created_at',
                ])
            )),
            Invoice::SERIALIZE_DEFAULT => $invoices->map(static fn ($invoice) => (
                Arr::except($invoice, [
                    'has_payment_reporting',
                    'has_external_reporting',
                    'reporting_channel',
                    'is_reportable',
                    'is_unreportable',
                    'is_delivered',
                    'is_manually_handled',
                    'has_data_reporting_only',
                    'is_prepayment_final',
                    'is_cancellable',
                    'prepayment_invoices',
                    'child_invoices',
                    'reporting',
                    'payments',
                ])
            )),
            Invoice::SERIALIZE_DETAILS => $invoices->map(static fn ($invoice) => (
                array_replace($invoice, [
                    'buyer' => BeneficiariesTest::data(
                        $invoice['buyer']['id'],
                        Beneficiary::SERIALIZE_DEFAULT,
                    ),
                ])
            )),
            default => throw new \InvalidArgumentException(sprintf("Unknown format \"%s\"", $format)),
        };

        return static::dataFactory($id, $invoices->all());
    }

    public function testGetAll(): void
    {
        // - Test simple.
        $this->client->get('/api/invoices');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(6, [
            self::data(6),
            self::data(4),
            self::data(5),
            self::data(3),
            self::data(2),
            self::data(1),
        ]);

        // - Test avec recherche sur le nom du bénéficiaire.
        $this->client->get('/api/invoices', ['search' => 'Fount']);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(3, [
            self::data(5),
            self::data(3),
            self::data(1),
        ]);
    }

    public function testGetAllAsSchedulingGroup(): void
    {
        User::findOrFail(1)->update(['group' => Group::SCHEDULING]);

        $this->client->get('/api/invoices');
        $this->assertStatusCode(StatusCode::STATUS_FORBIDDEN);
    }

    #[DataProvider('feedGetAllWithFilters')]
    public function testGetAllWithFilters(array $filtersQuery, array $expectedIds): void
    {
        $this->client->get('/api/invoices', $filtersQuery);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(count($expectedIds));
        foreach ($expectedIds as $index => $expectedId) {
            $this->assertResponseHasKeyEquals(sprintf('data.%d.id', $index), $expectedId);
        }
    }

    public static function feedGetAllWithFilters(): array
    {
        return [
            [['status' => 'overdue'], [6, 5, 1]],
            [['status' => 'partially-paid'], [1]],
            [['status' => 'paid'], [2]],
            [['status' => 'accepted'], []],
            [['status' => 'reporting-error'], [4]],
            [['status' => 'sent', 'date' => '2021-01-28'], []],
            [['date' => ['operator' => '<', 'value' => '2020-04-15']], [1]],
            [['date' => ['operator' => '>', 'value' => '2020-04-15']], [6, 4, 5, 3, 2]],
            [['date' => ['operator' => '=', 'value' => '2020-01-30']], [1]],
            [['date' => '2020-06-16'], [2]],
            [
                [
                    'status' => 'paid',
                    'date' => ['operator' => '>', 'value' => '2020-02-01'],
                ],
                [2],
            ],
            [
                [
                    'date' => ['operator' => '<', 'value' => '2020-02-01'],
                    'dueDate' => ['operator' => '>', 'value' => '2020-02-01'],
                ],
                [1],
            ],
            [['amount' => ['operator' => '>', 'value' => '100']], [6, 4, 2, 1]],
            [['amount' => ['operator' => '<', 'value' => '800']], [4, 5, 3, 1]],
        ];
    }

    public function testGetOne(): void
    {
        // - Avec une factures inexistante.
        $this->client->get('/api/invoices/999');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Avec des factures valides
        $ids = array_column(static::data(null), 'id');
        foreach ($ids as $id) {
            $this->client->get(sprintf('/api/invoices/%d', $id));
            $this->assertStatusCode(StatusCode::STATUS_OK);
            $this->assertResponseData(self::data($id, Invoice::SERIALIZE_DETAILS));
        }
    }

    public function testUpdateStatus(): void
    {
        // - Si la facture n'existe pas...
        $this->client->put('/api/invoices/999/status', [
            'status' => InvoiceStatus::SENT->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Avec un statut invalide...
        $wrongStatuses = [
            '__unknown__',
            InvoiceStatus::OVERDUE->value,
            InvoiceStatus::PAID->value,
            InvoiceStatus::PARTIALLY_PAID->value,
        ];
        foreach ($wrongStatuses as $wrongStatus) {
            $this->client->put('/api/invoices/1/status', [
                'status' => $wrongStatus,
            ]);
            $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);
        }

        // - Avec un statut valide.
        $this->client->put('/api/invoices/1/status', [
            'status' => InvoiceStatus::SENT->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);

        // - Le statut d'une facture piloté par sa transmission électronique
        //   (la facture 5 est acceptée) ne peut pas être modifié manuellement.
        $this->client->put('/api/invoices/5/status', [
            'status' => InvoiceStatus::SENT->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);

        // - En e-reporting, seules les données ont été transmises : l'envoi du document
        //   restant à l'utilisateur, il garde la main sur le statut, dans les deux sens.
        //   (la facture 3 est transmise en e-reporting et reste "en attente d'envoi")
        static::setNow(Carbon::parse('2020-10-01 10:00:00'));
        $this->client->put('/api/invoices/3/status', [
            'status' => InvoiceStatus::SENT->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertSame(InvoiceStatus::SENT->value, Invoice::findOrFail(3)->status);

        $this->client->put('/api/invoices/3/status', [
            'status' => InvoiceStatus::PENDING->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertSame(InvoiceStatus::PENDING->value, Invoice::findOrFail(3)->status);

        // - Une transmission déclarée hors Loxya dérive le statut, tout comme
        //   l'e-invoicing : le modifier n'aurait aucun effet, c'est donc refusé.
        Invoice::findOrFail(3)->reporting()->update([
            'xid' => null,
            'mode' => ReportingMode::MANUAL->value,
        ]);
        $this->client->put('/api/invoices/3/status', [
            'status' => InvoiceStatus::PENDING->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
    }

    public function testReport(): void
    {
        // - Une facture non soumise au reporting ne peut pas être transmise.
        $this->client->post('/api/invoices/1/report');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("An invoice without reporting cannot be reported.");

        // - La facture 5 est déjà transmise et n'a aucun paiement en
        //   attente de report : Il n'y a rien à (re)transmettre.
        $this->client->post('/api/invoices/5/report');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This invoice has nothing left to report.");

        // - On lui ajoute un paiement à reporter : la facture bascule aussitôt en
        //   anomalie (paiement en attente de transmission), avant toute (re)transmission.
        Invoice::findOrFail(5)->payments()->create([
            'date' => '2021-01-01 10:00:00',
            'amount' => '10.00',
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '10.00',
                    'breakdown' => [
                        'service' => ['base' => '8.33', 'total' => '1.67'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'has_reporting' => true,
        ]);
        $this->assertSame(
            InvoiceStatus::REPORTING_ERROR->value,
            Invoice::findOrFail(5)->status,
        );

        // - Sans abonnement actif, la transmission (non manuelle) est refusée.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(false);
        container()->set(Cloud::class, $cloud);
        $this->client->post('/api/invoices/5/report');
        $this->assertStatusCode(StatusCode::STATUS_PAYMENT_REQUIRED);
        $this->assertApiErrorMessage("An active Loxya Cloud subscription is required to transmit.");
        $this->assertTrue(Invoice::findOrFail(5)->has_unreported_payments);

        // - Avec un abonnement mais une transmission qui échoue : la requête renvoie
        //   une erreur et le paiement reste non transmis (rien n'est marqué à tort).
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoicePayment')->willThrowException(
            new \RuntimeException("Simulated transmission failure."),
        );
        container()->set(Cloud::class, $cloud);
        $this->client->post('/api/invoices/5/report');
        $this->assertStatusCode(StatusCode::STATUS_SERVICE_UNAVAILABLE);
        $this->assertApiError(
            ApiErrorCode::INVOICE_TRANSMISSION_FAILED,
            "The electronic transmission could not be completed.",
        );
        $this->assertTrue(Invoice::findOrFail(5)->has_unreported_payments);

        // - Avec un abonnement et une transmission qui réussit : le paiement est
        //   transmis, la facture n'a plus rien en attente.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoicePayment')->willReturn([
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EREPORTING->value,
        ]);
        container()->set(Cloud::class, $cloud);
        $this->client->post('/api/invoices/5/report');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertFalse(Invoice::findOrFail(5)->has_unreported_payments);

        // - Marquage manuel : un nouveau paiement en attente peut être déclaré
        //   transmis manuellement, sans abonnement ni transmission par Loxya.
        Invoice::findOrFail(5)->payments()->create([
            'date' => '2021-02-01 10:00:00',
            'amount' => '10.00',
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '10.00',
                    'breakdown' => [
                        'service' => ['base' => '8.33', 'total' => '1.67'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'has_reporting' => true,
        ]);
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(false);
        container()->set(Cloud::class, $cloud);
        $this->client->post('/api/invoices/5/report?manual=1');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertFalse(Invoice::findOrFail(5)->has_unreported_payments);
    }

    public function testCancel(): void
    {
        static::setNow(Carbon::parse('2026-10-22 18:42:36'));
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);

        // - Si la facture n'existe pas...
        $this->client->post('/api/invoices/999/cancel');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Une facture "legacy" ne peut pas être annulée.
        $this->client->post('/api/invoices/1/cancel');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This document cannot be cancelled.");

        // - La facture 6 est annulée par un avoir.
        $this->client->post('/api/invoices/6/cancel');
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseHasKeyEquals('is_credit_note', true);
        $this->assertResponseHasKeyEquals('is_cancellation', true);
        $this->assertResponseHasKeyEquals('parent_invoice.id', 6);
        $this->assertTrue(Invoice::findOrFail(6)->is_cancelled);

        // - Et elle ne peut pas l'être une seconde fois.
        $this->client->post('/api/invoices/6/cancel');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This document cannot be cancelled.");
    }

    public function testMarkDelivered(): void
    {
        // - Une facture que la plateforme a bien acheminée n'a rien à déclarer.
        $this->client->put('/api/invoices/5/mark-delivered');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This invoice has not been left undelivered.");

        // - On clôt son dépôt sans acheminement : le document reste à remettre.
        $invoice = Invoice::findOrFail(5);
        $invoice->reporting->statuses()->delete();
        $invoice->reporting->statuses()->create([
            'date' => '2026-09-16 12:30:50',
            'status' => InvoiceReportingStatus::SUBMITTED->value,
            'reason' => 'NON_TRANSMISE',
            'message' => null,
        ]);
        $this->assertSame(
            InvoiceStatus::REPORTING_UNDELIVERED->value,
            $invoice->refresh()->status,
        );

        // - Le vendeur déclare l'avoir remise lui-même.
        $this->client->put('/api/invoices/5/mark-delivered');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseHasKeyEquals('is_delivered', true);
        $this->assertResponseHasNotKey('is_manually_delivered');
        $invoice->refresh();
        $this->assertSame(
            InvoiceStatus::OVERDUE->value,
            $invoice->refresh()->status,
        );

        // - Et il n'y a plus rien à déclarer ensuite.
        $this->client->put('/api/invoices/5/mark-delivered');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This invoice has already been marked as delivered.");
    }

    public function testMarkManuallyHandled(): void
    {
        static::setNow(Carbon::parse('2026-10-22 18:42:36'));
        static::setCustomConfig([
            'invoices.transmissionMode' => InvoiceTransmissionMode::MANUAL->value,
        ]);

        // - Une facture qui n'a été ni refusée, ni rejetée n'a rien à gérer.
        $this->client->put('/api/invoices/1/mark-manually-handled');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("Only a refused or rejected invoice can be marked as manually handled.");

        // - La facture 4 a été rejetée, mais elle peut être annulée par un avoir.
        $this->client->put('/api/invoices/4/mark-manually-handled');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("A cancellable invoice cannot be marked as manually handled.");

        // - Une fois annulée, elle n'a plus rien à signaler.
        Invoice::createCancellation(Invoice::findOrFail(4), User::findOrFail(1));
        $this->client->put('/api/invoices/4/mark-manually-handled');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("A cancelled invoice cannot be marked as manually handled.");

        // - Le client refuse la facture d'acompte 5, alors que le devis a
        //   depuis reçu sa facture de solde : elle ne peut plus être annulée.
        Invoice::findOrFail(5)->reporting->statuses()->create([
            'date' => '2026-10-22 18:00:00',
            'status' => InvoiceReportingStatus::REFUSED->value,
            'reason' => 'UNKNOWN_ISSUER',
            'message' => null,
        ]);
        Invoice::createFromEstimate(Estimate::findOrFail(1), null, User::findOrFail(1));

        // - Le vendeur indique gérer lui-même sa situation : elle n'est plus signalée.
        $this->client->put('/api/invoices/5/mark-manually-handled');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseHasKeyEquals('status', InvoiceStatus::REFUSED->value);
        $this->assertResponseHasKeyEquals('has_issues', false);
        $this->assertResponseHasKeyEquals('is_manually_handled', true);

        // - Et il n'y a plus rien à déclarer ensuite.
        $this->client->put('/api/invoices/5/mark-manually-handled');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("This invoice is already manually handled.");
    }

    public function testCreate(): void
    {
        static::setNow(Carbon::create(2027, 3, 15, 10, 0, 0));

        // - Loxya Cloud actif (facture assujettie enrôlée au reporting).
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        container()->set(Cloud::class, $cloud);

        $sampleLine = [
            'uuid' => 'b0fca9e2-f1e8-4ef8-921d-82c3dfadcb85',
            'is_service' => false,
            'description' => 'Support de protection',
            'quantity' => 1,
            'unit_price' => '100.00',
            'discount_rate' => '0',
            'tax_regime' => TaxRegime::STANDARD->value,
            'tax_exemption_code' => null,
            'tax_id' => 1,
        ];

        // - Sans données.
        $this->client->post('/api/invoices');
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);

        // - Sans acheteur.
        $this->client->post('/api/invoices', [
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is mandatory."]);

        // - Avec un acheteur inexistant.
        $this->client->post('/api/invoices', [
            'buyer_id' => 999,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is invalid."]);

        // - Avec des lignes vides et une remise globale invalide.
        $this->client->post('/api/invoices', [
            'buyer_id' => 1,
            'lines' => [],
            'global_discount_rate' => '150',
        ]);
        $this->assertApiValidationError([
            'global_discount_rate' => 'This field is invalid.',
            'lines' => 'This field is mandatory.',
        ]);

        // - Avec plusieurs champs invalides sur une même ligne.
        $this->client->post('/api/invoices', [
            'buyer_id' => 1,
            'lines' => [
                array_replace($sampleLine, [
                    'uuid' => '3234a415-f44b-4f06-8c3e-ba94f66a9eab',
                    'quantity' => -1,
                    'unit_price' => '1',
                    'discount_rate' => '150',
                    'tax_id' => 1,
                ]),
            ],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError([
            'lines' => [
                0 => [
                    'quantity' => "Must be greater than or equal to 1.",
                    'discount_rate' => "This field is invalid.",
                ],
            ],
        ]);

        // - Avec des erreurs réparties sur plusieurs lignes.
        $this->client->post('/api/invoices', [
            'buyer_id' => 1,
            'lines' => [
                $sampleLine,
                array_replace($sampleLine, ['unit_price' => '10.123']),
                array_replace($sampleLine, [
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => 'INVALID_CODE',
                    'tax_id' => null,
                ]),
                array_replace($sampleLine, ['unit_price' => '9999999999999']),
            ],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError([
            'lines' => [
                1 => [
                    'unit_price' => 'This field is invalid.',
                ],
                2 => [
                    'tax_exemption_code' => 'This field is invalid.',
                ],
                3 => [
                    'unit_price' => 'This field is invalid.',
                ],
            ],
        ]);

        // - Création simple (une ligne service, TVA 20%).
        $this->client->post('/api/invoices', [
            'buyer_id' => 1,
            'lines' => [
                [
                    'uuid' => 'b0fca9e2-f1e8-4ef8-921d-82c3dfadcb85',
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                ],
            ],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'format' => BillingFormat::current()->value,
            'order_number' => null,
            'status' => InvoiceStatus::DRAFT->value,
            'due_date' => null,
            'due_delay' => 15,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => null,
            ],
            'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '300.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '300.00',
                    'breakdown' => [
                        'service' => ['base' => '300.00', 'total' => '60.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '60.00',
                ],
            ],
            'total_with_taxes' => '360.00',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'has_payment_reporting' => false,
            'is_delivered' => false,
            'is_manually_handled' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => false,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => null,
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => null,
            'payments' => [],
            'created_at' => '2027-03-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/invoices/7/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Création avec plusieurs lignes, remise globale, etc.
        $this->client->post('/api/invoices', [
            'buyer_id' => 2,
            'lines' => [
                [
                    'uuid' => '62652e73-f290-4522-8188-68dcade8490d',
                    'is_service' => true,
                    'description' => 'Installation',
                    'quantity' => 1,
                    'unit_price' => '500.00',
                    'discount_rate' => '10',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                ],
                [
                    'uuid' => 'ab47d6d0-1ea9-4d2c-9405-af0dfd9e98f5',
                    'is_service' => false,
                    'description' => 'Câble HDMI',
                    'quantity' => 3,
                    'unit_price' => '15.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                ],
            ],
            'global_discount_rate' => '5',
            'due_date' => '2027-04-10',
            'order_number' => 'BC-TEST-001',
            'special_mentions' => 'Merci pour votre confiance.',
            'lang' => 'en',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 8,
            'format' => BillingFormat::current()->value,
            'order_number' => 'BC-TEST-001',
            'status' => InvoiceStatus::DRAFT->value,
            'due_date' => '2027-04-10',
            'due_delay' => null,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => null,
            ],
            'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '470.25',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '470.25',
                    'breakdown' => [
                        'service' => ['base' => '427.50', 'total' => '85.50'],
                        'goods' => ['base' => '42.75', 'total' => '8.55'],
                    ],
                    'total' => '94.05',
                ],
            ],
            'total_with_taxes' => '564.30',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => true,
            'has_external_reporting' => false,
            'has_payment_reporting' => false,
            'is_delivered' => false,
            'is_manually_handled' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => false,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => null,
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => null,
            'payments' => [],
            'created_at' => '2027-03-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/invoices/8/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Création avec une ligne exonérée.
        $this->client->post('/api/invoices', [
            'buyer_id' => 1,
            'lines' => [
                [
                    'uuid' => '93351d0b-5e59-4250-8da1-72b38bd727ac',
                    'is_service' => true,
                    'description' => 'Formation',
                    'quantity' => 1,
                    'unit_price' => '200.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                    'tax_id' => null,
                ],
            ],
            'global_discount_rate' => '0',
            'lang' => 'fr',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 9,
            'format' => BillingFormat::current()->value,
            'order_number' => null,
            'status' => InvoiceStatus::DRAFT->value,
            'due_date' => null,
            'due_delay' => 15,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/9/pdf',
                'ubl' => null,
            ],
            'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '200.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::EXEMPTED->value,
                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    'base' => '200.00',
                    'breakdown' => [
                        'service' => ['base' => '200.00', 'total' => '0.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'total_with_taxes' => '200.00',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'has_payment_reporting' => false,
            'is_delivered' => false,
            'is_manually_handled' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => false,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => null,
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'fr',
            'reporting' => null,
            'payments' => [],
            'created_at' => '2027-03-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/invoices/9/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);
    }

    public function testDownloadPdf(): void
    {
        // - Si la facture n'existe pas...
        $this->client->get('/invoices/999/pdf');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Téléchargement du PDF de la facture #1 (format legacy).
        $responseStream = $this->client->get('/invoices/1/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertTrue($responseStream->isReadable());
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Téléchargement du PDF de la facture #2.
        $responseStream = $this->client->get('/invoices/2/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertTrue($responseStream->isReadable());
        $this->assertMatchesHtmlSnapshot((string) $responseStream);
    }

    public function testAddPayment(): void
    {
        static::setNow(Carbon::create(2027, 9, 1, 9, 30, 0));

        // - Les factures "legacy" n'acceptent pas de paiements.
        $this->client->post('/api/invoices/1/payments', [
            'amount' => '80.50',
            'method' => PaymentMethod::CASH->value,
            'reference' => 'PAY-02',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);

        // - Une facture déjà intégralement payée n'accepte plus de paiement positif.
        $this->client->post('/api/invoices/2/payments', [
            'amount' => '100.00',
            'method' => PaymentMethod::CASH->value,
            'reference' => 'PAY-03',
        ]);
        $this->assertApiValidationError([
            'amount' => "The payment amount cannot exceed the remaining amount due.",
        ]);

        // - Un premier paiement est enregistré sur une facture envoyée et échue...
        $this->client->post('/api/invoices/6/payments', [
            'amount' => '580.00',
            'method' => PaymentMethod::CHEQUE->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);

        // - ... puis une annulation partielle de ce paiement est acceptée.
        $this->client->post('/api/invoices/6/payments', [
            'amount' => '-80.50',
            'method' => PaymentMethod::CASH->value,
            'reference' => 'PAY-02',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'date' => '2027-09-01 09:30:00',
            'method' => PaymentMethod::CASH->value,
            'amount' => '-80.50',
            'amount_reportable' => [
                'credit' => '0.00',
                'debit' => '0.00',
            ],
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '-80.50',
                    'breakdown' => [
                        'service' => ['base' => '-67.08', 'total' => '-13.42'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'reference' => 'PAY-02',
            'has_reporting' => false,
            'is_failed' => false,
            'is_reported' => false,
            'reporting' => null,
        ]);

        // - Paiement partiel positif sur une facture avec plusieurs taux de T.V.A.:
        //   la ventilation est proportionnelle au restant dû par ligne de taxe.
        Invoice::findOrFail(5)->update(['status' => InvoiceStatus::SENT->value]);

        // - La transmission du paiement réussit.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoicePayment')->willReturn([
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EREPORTING->value,
        ]);
        container()->set(Cloud::class, $cloud);

        $this->client->post('/api/invoices/5/payments', [
            'amount' => '50.00',
            'method' => PaymentMethod::CARD->value,
            'reference' => 'PAY-04',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 8,
            'date' => '2027-09-01 09:30:00',
            'method' => PaymentMethod::CARD->value,
            'amount' => '50.00',
            'amount_reportable' => [
                'credit' => '50.00',
                'debit' => '0.00',
            ],
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '49.75',
                    'breakdown' => [
                        'service' => ['base' => '41.46', 'total' => '8.29'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '5.500',
                    'amount' => '0.25',
                    'breakdown' => [
                        'service' => ['base' => '0.23', 'total' => '0.02'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'reference' => 'PAY-04',
            'has_reporting' => true,
            'is_failed' => false,
            'is_reported' => true,
            'reporting' => [
                'mode' => ReportingMode::EREPORTING->value,
                'failure' => null,
                'created_at' => '2027-09-01 09:30:00',
            ],
        ]);

        // - Un second paiement sur la même facture, mais cette fois sans abonnement
        //   actif : Loxya ne pouvant pas transmettre, le paiement est déclaré
        //   transmis manuellement.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(false);
        container()->set(Cloud::class, $cloud);
        $this->client->post('/api/invoices/5/payments', [
            'amount' => '50.01',
            'method' => PaymentMethod::CASH->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 9,
            'date' => '2027-09-01 09:30:00',
            'method' => PaymentMethod::CASH->value,
            'amount' => '50.01',
            'amount_reportable' => [
                'credit' => '50.01',
                'debit' => '0.00',
            ],
            'taxes_breakdown' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '20.000',
                    'amount' => '49.77',
                    'breakdown' => [
                        'service' => ['base' => '41.47', 'total' => '8.30'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'rate' => '5.500',
                    'amount' => '0.24',
                    'breakdown' => [
                        'service' => ['base' => '0.23', 'total' => '0.01'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'reference' => null,
            'has_reporting' => true,
            'is_failed' => false,
            'is_reported' => true,
            'reporting' => [
                'mode' => ReportingMode::MANUAL->value,
                'failure' => null,
                'created_at' => '2027-09-01 09:30:00',
            ],
        ]);

        // - Une facture en anomalie de transmission (la facture 4 est
        //   en erreur de transmission) n'accepte plus de paiement.
        $this->client->post('/api/invoices/4/payments', [
            'amount' => '10.00',
            'method' => PaymentMethod::CARD->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
    }

    public function testAddPaymentForbiddenForReadonly(): void
    {
        Auth\Test::$user = User::findOrFail(4);

        $this->client->post('/api/invoices/1/payments', [
            'amount' => '50.00',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_FORBIDDEN);
    }

    public function testDelete(): void
    {
        // - Si la facture n'existe pas...
        $this->client->delete('/api/invoices/999');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Une facture finalisée ne peut pas être supprimée.
        $this->client->delete('/api/invoices/1');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertNotNull(Invoice::find(1));

        // - Un brouillon est supprimé définitivement directement.
        $draft = Invoice::createFromBooking(Event::findOrFail(1), User::findOrFail(1));
        $this->client->delete(sprintf('/api/invoices/%d', $draft->id));
        $this->assertStatusCode(StatusCode::STATUS_NO_CONTENT);
        $this->assertNull(Invoice::withTrashed()->find($draft->id));
    }
}
