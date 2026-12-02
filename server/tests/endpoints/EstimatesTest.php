<?php
declare(strict_types=1);

namespace Loxya\Tests;

use Carbon\Carbon;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Illuminate\Support\Collection;
use Loxya\Config\Enums\BillingMode;
use Loxya\Models\Beneficiary;
use Loxya\Models\Company;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Models\Enums\EstimateResync;
use Loxya\Models\Enums\EstimateStatus;
use Loxya\Models\Enums\Group;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Estimate;
use Loxya\Models\Event;
use Loxya\Models\Invoice;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Models\User;
use Loxya\Services\Cloud;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\ReportingChannel;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeEu;
use Loxya\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class EstimatesTest extends ApiTestCase
{
    public static function data(?int $id = null, string $format = Estimate::SERIALIZE_DEFAULT)
    {
        $estimates = new Collection([
            [
                'id' => 1,
                'format' => BillingFormat::V4->value,
                'number' => 'D-2021-00001',
                'date' => '2021-01-30 14:00:00',
                'due_date' => null,
                'due_delay' => 30,
                'status' => EstimateStatus::PARTIALLY_INVOICED->value,
                'url' => 'http://loxya.test/estimates/1/pdf',
                'buyer' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT), [
                    '@frozen' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY), [
                        'company' => Arr::except(CompaniesTest::data(1, Company::SERIALIZE_SUMMARY), ['id']),
                        'address' => null,
                    ]),
                ]),
                'booking' => static fn () => EventsTest::data(1, Event::SERIALIZE_BOOKING_DEFAULT),
                'materials' => [
                    [
                        'name' => 'Console Yamaha CL3',
                        'reference' => 'PM5D',
                        'description' => null,
                        'quantity' => 1,
                        'unit_price' => '200.00',
                        'degressive_rate' => '1.00',
                        'unit_price_period' => '200.00',
                        'discount_rate' => '0.0000',
                        'total_without_discount' => '200.00',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '200.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                        'unit_replacement_price' => '19400.00',
                        'total_replacement_price' => '19400.00',
                        'is_hidden_on_bill' => false,
                    ],
                    [
                        'name' => 'Processeur DBX PA2',
                        'reference' => 'DBXPA2',
                        'description' => null,
                        'quantity' => 1,
                        'unit_price' => '25.50',
                        'degressive_rate' => '2.00',
                        'unit_price_period' => '51.00',
                        'discount_rate' => '0.0000',
                        'total_without_discount' => '51.00',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '51.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                        'unit_replacement_price' => '349.90',
                        'total_replacement_price' => '349.90',
                        'is_hidden_on_bill' => false,
                    ],
                    [
                        'name' => 'Cable XX1',
                        'reference' => 'XX1',
                        'description' => null,
                        'quantity' => 2,
                        'unit_price' => '2.75',
                        'degressive_rate' => '1.75',
                        'unit_price_period' => '4.81',
                        'discount_rate' => '50.0000',
                        'total_without_discount' => '9.62',
                        'total_discount' => '4.81',
                        'total_without_taxes' => '4.81',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '5.500'],
                        ],
                        'unit_replacement_price' => '10.00',
                        'total_replacement_price' => '20.00',
                        'is_hidden_on_bill' => false,
                    ],
                ],
                'lines' => [
                    [
                        'uuid' => 'e0000001-0000-4000-8000-000000000001',
                        'is_service' => true,
                        'description' => 'Nettoyage post-événement',
                        'quantity' => 5,
                        'unit_price' => '135.50',
                        'total_without_discount' => '677.50',
                        'discount_rate' => '10.0000',
                        'total_discount' => '67.75',
                        'total_without_taxes' => '609.75',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                    ],
                ],
                'will_report_invoice' => true,
                'is_standalone' => false,
                'is_editable' => false,
                'is_resyncable' => false,
                'is_outdated' => false,
                'has_final_invoice' => false,
                'global_discount_rate' => '5.0000',
                'total_without_taxes' => '822.28',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '817.71',
                        'breakdown' => [
                            'service' => ['base' => '817.71', 'total' => '163.54'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '163.54',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                        'base' => '4.57',
                        'breakdown' => [
                            'service' => ['base' => '4.57', 'total' => '0.25'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '0.25',
                    ],
                ],
                'total_with_taxes' => '986.07',
                'currency' => 'EUR',
                'lang' => 'en',
                'special_mentions' => null,
                'related_invoices' => static fn (): array => [
                    InvoicesTest::data(5, Invoice::SERIALIZE_EXCERPT),
                ],
                'created_at' => '2021-01-30 14:00:00',
            ],
            [
                'id' => 2,
                'format' => BillingFormat::V1->value,
                'date' => '2022-06-14 22:48:20',
                'due_date' => '2022-06-20',
                'due_delay' => null,
                'status' => EstimateStatus::EXPIRED->value,
                'url' => 'http://loxya.test/estimates/2/pdf',
                'buyer' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT), [
                    '@frozen' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY), [
                        'company' => Arr::except(CompaniesTest::data(1, Company::SERIALIZE_SUMMARY), ['id']),
                        'address' => null,
                    ]),
                ]),
                'booking' => static fn () => EventsTest::data(1, Event::SERIALIZE_BOOKING_DEFAULT),
                'materials' => [
                    [
                        'name' => 'Console Yamaha CL3',
                        'reference' => 'PM5D',
                        'description' => null,
                        'quantity' => 1,
                        'unit_price' => '300.00',
                        'degressive_rate' => null,
                        'unit_price_period' => null,
                        'discount_rate' => '0.0000',
                        'total_without_discount' => '300.00',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '300.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [],
                        'unit_replacement_price' => '19400.00',
                        'total_replacement_price' => '19400.00',
                        'is_hidden_on_bill' => false,
                    ],
                    [
                        'name' => 'Processeur DBX PA2',
                        'reference' => 'DBXPA2',
                        'description' => null,
                        'quantity' => 1,
                        'unit_price' => '25.50',
                        'degressive_rate' => null,
                        'unit_price_period' => null,
                        'discount_rate' => '0.0000',
                        'total_without_discount' => '25.50',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '25.50',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [],
                        'unit_replacement_price' => '349.90',
                        'total_replacement_price' => '349.90',
                        'is_hidden_on_bill' => false,
                    ],
                    [
                        'name' => 'Cable XX1',
                        'reference' => 'XX1',
                        'description' => null,
                        'quantity' => 2,
                        'unit_price' => '2.75',
                        'degressive_rate' => null,
                        'unit_price_period' => null,
                        'discount_rate' => '0.0000',
                        'total_without_discount' => '5.50',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '5.50',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [],
                        'unit_replacement_price' => '10.00',
                        'total_replacement_price' => '20.00',
                        'is_hidden_on_bill' => false,
                    ],
                ],
                'lines' => [],
                'will_report_invoice' => false,
                'is_standalone' => false,
                'is_editable' => false,
                'is_resyncable' => false,
                'is_outdated' => false,
                'has_final_invoice' => false,
                'global_discount_rate' => '5.0000',
                'total_without_taxes' => '550.28',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [],
                'total_with_taxes' => '550.28',
                'currency' => 'EUR',
                'lang' => 'fr',
                'special_mentions' => null,
                'related_invoices' => [],
                'created_at' => '2022-06-14 22:48:20',
            ],
            [
                'id' => 3,
                'format' => BillingFormat::V4->value,
                'number' => 'D-2026-00002',
                'date' => '2026-04-15 09:30:00',
                'due_date' => null,
                'due_delay' => 30,
                'status' => EstimateStatus::ACCEPTED->value,
                'url' => 'http://loxya.test/estimates/3/pdf',
                'buyer' => array_replace(BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT), [
                    '@frozen' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                ]),
                'booking' => null,
                'materials' => [],
                'lines' => [
                    [
                        'uuid' => 'e0000002-0000-4000-8000-000000000002',
                        'is_service' => true,
                        'description' => 'Ajustement commercial',
                        'quantity' => 1,
                        'unit_price' => '-50.00',
                        'total_without_discount' => '-50.00',
                        'discount_rate' => '0.0000',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '-50.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                    ],
                ],
                'will_report_invoice' => true,
                'is_standalone' => true,
                'is_editable' => false,
                'is_resyncable' => false,
                'is_outdated' => false,
                'has_final_invoice' => false,
                'global_discount_rate' => '0.0000',
                'total_without_taxes' => '-50.00',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '-50.00',
                        'breakdown' => [
                            'service' => ['base' => '-50.00', 'total' => '-10.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '-10.00',
                    ],
                ],
                'total_with_taxes' => '-60.00',
                'currency' => 'EUR',
                'lang' => 'fr',
                'special_mentions' => 'Voir discussion du 02/04.',
                'related_invoices' => [],
                'created_at' => '2026-04-15 09:30:00',
            ],
            [
                'id' => 4,
                'format' => BillingFormat::V4->value,
                'number' => 'D-2026-00003',
                'date' => '2026-05-10 10:00:00',
                'due_date' => null,
                'due_delay' => 30,
                'status' => EstimateStatus::EXPIRED->value,
                'url' => 'http://loxya.test/estimates/4/pdf',
                'buyer' => array_replace(BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT), [
                    '@frozen' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                ]),
                'booking' => null,
                'materials' => [],
                'lines' => [
                    [
                        'uuid' => 'e0000003-0000-4000-8000-000000000003',
                        'is_service' => true,
                        'description' => 'Repérage technique offert',
                        'quantity' => 1,
                        'unit_price' => '0.00',
                        'total_without_discount' => '0.00',
                        'discount_rate' => '0.0000',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '0.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                    ],
                ],
                'will_report_invoice' => true,
                'is_standalone' => true,
                'is_editable' => false,
                'is_resyncable' => false,
                'is_outdated' => false,
                'has_final_invoice' => false,
                'global_discount_rate' => '0.0000',
                'total_without_taxes' => '0.00',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '0.00',
                        'breakdown' => [
                            'service' => ['base' => '0.00', 'total' => '0.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '0.00',
                    ],
                ],
                'total_with_taxes' => '0.00',
                'currency' => 'EUR',
                'lang' => 'en',
                'special_mentions' => null,
                'related_invoices' => [],
                'created_at' => '2026-05-10 10:00:00',
            ],
            [
                'id' => 5,
                'format' => BillingFormat::V4->value,
                'number' => 'D-2026-00001',
                'date' => '2026-01-15 09:00:00',
                'due_date' => null,
                'due_delay' => 30,
                'status' => EstimateStatus::ACCEPTED->value,
                'url' => 'http://loxya.test/estimates/5/pdf',
                'buyer' => array_replace(BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT), [
                    '@frozen' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
                ]),
                'booking' => null,
                'materials' => [],
                'lines' => [
                    [
                        'uuid' => 'e0000004-0000-4000-8000-000000000004',
                        'is_service' => true,
                        'description' => 'Prestation principale',
                        'quantity' => 1,
                        'unit_price' => '1000.00',
                        'total_without_discount' => '1000.00',
                        'discount_rate' => '0.0000',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '1000.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                    ],
                    [
                        'uuid' => 'e0000005-0000-4000-8000-000000000005',
                        'is_service' => true,
                        'description' => 'Remise commerciale',
                        'quantity' => 1,
                        'unit_price' => '-998.56',
                        'total_without_discount' => '-998.56',
                        'discount_rate' => '0.0000',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '-998.56',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => null,
                        'taxes' => [
                            ['value' => '10.000'],
                        ],
                    ],
                ],
                'will_report_invoice' => true,
                'is_standalone' => true,
                'is_editable' => false,
                'is_resyncable' => false,
                'is_outdated' => false,
                'has_final_invoice' => false,
                'global_discount_rate' => '0.0000',
                'total_without_taxes' => '1.44',
                'global_tax_regime' => null,
                'global_tax_exemption_code' => null,
                'global_tax_exemption_reason' => null,
                'global_tax_breakdown' => null,
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '1000.00',
                        'breakdown' => [
                            'service' => ['base' => '1000.00', 'total' => '200.00'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '200.00',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '10.000',
                        'base' => '-998.56',
                        'breakdown' => [
                            'service' => ['base' => '-998.56', 'total' => '-99.86'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '-99.86',
                    ],
                ],
                'total_with_taxes' => '101.58',
                'currency' => 'EUR',
                'lang' => 'fr',
                'special_mentions' => null,
                'related_invoices' => [],
                'created_at' => '2026-01-15 09:00:00',
            ],
        ]);

        $estimates = match ($format) {
            Estimate::SERIALIZE_EXCERPT => $estimates->map(static fn ($estimate) => (
                Arr::only($estimate, [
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
                ])
            )),
            Estimate::SERIALIZE_DEFAULT => $estimates->map(static fn ($estimate) => (
                array_replace(
                    Arr::except($estimate, [
                        'will_report_invoice',
                        'is_standalone',
                        'is_editable',
                        'is_resyncable',
                        'is_outdated',
                        'global_discount_rate',
                        'booking',
                        'special_mentions',
                        'materials',
                        'lines',
                    ]),
                    [
                        'buyer' => BeneficiariesTest::data(
                            $estimate['buyer']['id'],
                            Beneficiary::SERIALIZE_SUMMARY,
                        ),
                    ],
                )
            )),
            Estimate::SERIALIZE_DETAILS => $estimates,
            default => throw new \InvalidArgumentException(sprintf("Unknown format \"%s\"", $format)),
        };

        return static::dataFactory($id, $estimates->all());
    }

    public function testGetAll(): void
    {
        // - Test simple.
        $this->client->get('/api/estimates');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(5, [
            self::data(4),
            self::data(3),
            self::data(5),
            self::data(2),
            self::data(1),
        ]);

        // - Test avec recherche sur le nom du bénéficiaire.
        $this->client->get('/api/estimates', ['search' => 'Fount']);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(2, [
            self::data(2),
            self::data(1),
        ]);
    }

    public function testGetAllAsSchedulingGroup(): void
    {
        User::findOrFail(1)->update(['group' => Group::SCHEDULING]);

        $this->client->get('/api/estimates');
        $this->assertStatusCode(StatusCode::STATUS_FORBIDDEN);
    }

    #[DataProvider('feedGetAllWithFilters')]
    public function testGetAllWithFilters(array $filtersQuery, array $expectedIds): void
    {
        $this->client->get('/api/estimates', $filtersQuery);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponsePaginatedData(count($expectedIds));
        foreach ($expectedIds as $index => $expectedId) {
            $this->assertResponseHasKeyEquals(sprintf('data.%d.id', $index), $expectedId);
        }
    }

    public static function feedGetAllWithFilters(): array
    {
        return [
            [
                [
                    'status' => 'expired',
                    'date' => '2021-01-28',
                    'dueDate' => '2021-01-28',
                ],
                [],
            ],
            [['status' => 'expired'], [4, 2]],
            [['status' => 'sent'], []],
            [['status' => 'accepted'], [3, 5]],
            [['status' => 'partially-invoiced'], [1]],
            [['date' => ['operator' => '<', 'value' => '2022-01-01']], [1]],
            [['date' => ['operator' => '>', 'value' => '2022-01-01']], [4, 3, 5, 2]],
            [['date' => ['operator' => '=', 'value' => '2021-01-30']], [1]],
            [['date' => '2021-01-30'], [1]],
            [
                [
                    'status' => 'accepted',
                    'date' => ['operator' => '>', 'value' => '2021-01-29'],
                ],
                [3, 5],
            ],
            [
                [
                    'date' => ['operator' => '<', 'value' => '2022-06-21'],
                    'dueDate' => ['operator' => '<', 'value' => '2022-06-21'],
                ],
                [2],
            ],
            [['amount' => ['operator' => '>', 'value' => '100']], [2, 1]],
            [['amount' => ['operator' => '<', 'value' => '800']], [4, 3, 5, 2]],
        ];
    }

    public function testCreate(): void
    {
        static::setNow(Carbon::parse('2026-05-15 10:00:00'));

        $sampleLine = [
            'uuid' => 'b0fca9e2-f1e8-4ef8-921d-82c3dfadcb85',
            'is_service' => true,
            'description' => 'Test',
            'quantity' => 1,
            'unit_price' => '100.00',
            'discount_rate' => '0',
            'tax_regime' => TaxRegime::STANDARD->value,
            'tax_exemption_code' => null,
            'tax_id' => 1,
        ];

        // - Sans données.
        $this->client->post('/api/estimates');
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);

        // - Sans acheteur.
        $this->client->post('/api/estimates', [
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is mandatory."]);

        // - Avec un acheteur inexistant.
        $this->client->post('/api/estimates', [
            'buyer_id' => 999,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is invalid."]);

        // - Avec un acheteur incomplet.
        $buyerPostalCode = Company::findOrFail(1)->postal_code;
        Company::where('id', 1)->update(['postal_code' => 'INVALIDE']);
        $this->client->post('/api/estimates', [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is invalid."]);
        Company::where('id', 1)->update(['postal_code' => $buyerPostalCode]);

        // - Avec des lignes vides et une remise globale invalide.
        $this->client->post('/api/estimates', [
            'buyer_id' => 1,
            'lines' => [],
            'global_discount_rate' => '150',
        ]);
        $this->assertApiValidationError([
            'global_discount_rate' => 'This field is invalid.',
            'lines' => 'This field is mandatory.',
        ]);

        // - Avec plusieurs champs invalides sur une même ligne.
        $this->client->post('/api/estimates', [
            'buyer_id' => 1,
            'lines' => [
                array_replace($sampleLine, [
                    'uuid' => 'not-a-uuid',
                    'quantity' => 0,
                    'unit_price' => 'not-a-number',
                    'discount_rate' => '150',
                    'tax_id' => 999,
                ]),
            ],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError([
            'lines' => [
                0 => [
                    'discount_rate' => 'This field is invalid.',
                    'quantity' => 'Must be greater than or equal to 1.',
                    'tax_id' => 'This field is invalid.',
                    'unit_price' => 'This field is invalid.',
                    'uuid' => 'This unique identifier (UUID) is invalid.',
                ],
            ],
        ]);

        // - Avec des erreurs réparties sur plusieurs lignes.
        $this->client->post('/api/estimates', [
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
        $uuid = Str::freezeUuids();
        $this->client->post('/api/estimates', [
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
        Str::createUuidsNormally();
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 6,
            'format' => BillingFormat::current()->value,
            'status' => EstimateStatus::DRAFT->value,
            'due_date' => null,
            'due_delay' => 15,
            'url' => 'http://loxya.test/estimates/6/pdf',
            'buyer' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT), [
                '@frozen' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY), [
                    'company' => Arr::except(CompaniesTest::data(1, Company::SERIALIZE_SUMMARY), ['id']),
                    'address' => null,
                ]),
            ]),
            'booking' => null,
            'materials' => [],
            'lines' => [
                [
                    'uuid' => $uuid,
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'total_without_discount' => '300.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '300.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'will_report_invoice' => false,
            'is_standalone' => true,
            'is_editable' => true,
            'is_resyncable' => true,
            'is_outdated' => false,
            'has_final_invoice' => false,
            'global_discount_rate' => '0.0000',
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
            'related_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'special_mentions' => null,
            'created_at' => '2026-05-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/estimates/6/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Création avec plusieurs lignes, remise globale, etc.
        Str::createUuidsUsingSequence([
            '00000002-0000-4000-8000-000000000001',
            '00000002-0000-4000-8000-000000000002',
        ]);
        $this->client->post('/api/estimates', [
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
            'due_date' => '2026-06-10',
            'special_mentions' => 'Merci pour votre confiance.',
            'lang' => 'en',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'format' => BillingFormat::current()->value,
            'status' => EstimateStatus::DRAFT->value,
            'due_date' => '2026-06-10',
            'due_delay' => null,
            'url' => 'http://loxya.test/estimates/7/pdf',
            'buyer' => array_replace(BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT), [
                '@frozen' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
            ]),
            'booking' => null,
            'materials' => [],
            'lines' => [
                [
                    'uuid' => '00000002-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Installation',
                    'quantity' => 1,
                    'unit_price' => '500.00',
                    'total_without_discount' => '500.00',
                    'discount_rate' => '10.0000',
                    'total_discount' => '50.00',
                    'total_without_taxes' => '450.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
                [
                    'uuid' => '00000002-0000-4000-8000-000000000002',
                    'is_service' => false,
                    'description' => 'Câble HDMI',
                    'quantity' => 3,
                    'unit_price' => '15.00',
                    'total_without_discount' => '45.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '45.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'will_report_invoice' => false,
            'is_standalone' => true,
            'is_editable' => true,
            'is_resyncable' => true,
            'is_outdated' => false,
            'has_final_invoice' => false,
            'global_discount_rate' => '5.0000',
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
            'related_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'special_mentions' => 'Merci pour votre confiance.',
            'created_at' => '2026-05-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/estimates/7/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Création avec une ligne exonérée.
        $uuid = Str::freezeUuids();
        $this->client->post('/api/estimates', [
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
        ]);
        Str::createUuidsNormally();
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 8,
            'format' => BillingFormat::current()->value,
            'status' => EstimateStatus::DRAFT->value,
            'due_date' => null,
            'due_delay' => 15,
            'url' => 'http://loxya.test/estimates/8/pdf',
            'buyer' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT), [
                '@frozen' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY), [
                    'company' => Arr::except(CompaniesTest::data(1, Company::SERIALIZE_SUMMARY), ['id']),
                    'address' => null,
                ]),
            ]),
            'booking' => null,
            'materials' => [],
            'lines' => [
                [
                    'uuid' => $uuid,
                    'is_service' => true,
                    'description' => 'Formation',
                    'quantity' => 1,
                    'unit_price' => '200.00',
                    'total_without_discount' => '200.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '200.00',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                    'tax_id' => null,
                    'taxes' => null,
                ],
            ],
            'will_report_invoice' => false,
            'is_standalone' => true,
            'is_editable' => true,
            'is_resyncable' => true,
            'is_outdated' => false,
            'has_final_invoice' => false,
            'global_discount_rate' => '0.0000',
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
            'related_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'special_mentions' => null,
            'created_at' => '2026-05-15 10:00:00',
        ]);
        $responseStream = $this->client->get('/estimates/8/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        Str::createUuidsNormally();
    }

    public function testUpdate(): void
    {
        static::setNow(Carbon::parse('2026-05-15 10:00:00'));

        $sampleLine = [
            'uuid' => 'b0fca9e2-f1e8-4ef8-921d-82c3dfadcb85',
            'is_service' => true,
            'description' => 'Prestation technique',
            'quantity' => 2,
            'unit_price' => '150.00',
            'discount_rate' => '0',
            'tax_regime' => TaxRegime::STANDARD->value,
            'tax_exemption_code' => null,
            'tax_id' => 1,
        ];

        // - Si le devis n'existe pas...
        $this->client->put('/api/estimates/999', ['lang' => 'fr']);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Si le devis n'est plus un brouillon...
        $this->client->put('/api/estimates/3', [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("Only draft estimates can be edited.");

        //
        // - Brouillon sans booking lié.
        //

        Estimate::createFromScratch(
            Beneficiary::findOrFail(1),
            [
                'lines' => [$sampleLine],
                'global_discount_rate' => '0',
            ],
            User::findOrFail(1),
        );

        // - Sans données.
        $this->client->put('/api/estimates/6');
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);

        // - Sans acheteur.
        $this->client->put('/api/estimates/6', [
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is mandatory."]);

        // - Avec des lignes vides.
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 1,
            'lines' => [],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['lines' => 'This field is mandatory.']);

        // - Avec une ligne invalide : le devis d'origine doit rester intact.
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 2,
            'lines' => [
                [
                    'uuid' => 'b0fca9e2-f1e8-4ef8-921d-82c3dfadcb85',
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'discount_rate' => '0',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => 'INVALID_CODE',
                    'tax_id' => null,
                ],
            ],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError([
            'lines' => [
                0 => [
                    'tax_exemption_code' => 'This field is invalid.',
                ],
            ],
        ]);
        $estimate = Estimate::findOrFail(6);
        $this->assertSame(1, $estimate->buyer_id);
        $this->assertSame(['Prestation technique'], $estimate->extras->pluck('description')->all());

        // - Modification valide (acheteur, lignes, remise globale, échéance, etc.).
        Str::createUuidsUsingSequence([
            '00000004-0000-4000-8000-000000000001',
            '00000004-0000-4000-8000-000000000002',
        ]);
        $this->client->put('/api/estimates/6', [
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
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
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
            'due_date' => '2026-06-10',
            'special_mentions' => 'Merci pour votre confiance.',
            'lang' => 'fr',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = [
            'id' => 6,
            'format' => BillingFormat::current()->value,
            'status' => EstimateStatus::DRAFT->value,
            'due_date' => '2026-06-10',
            'due_delay' => null,
            'url' => 'http://loxya.test/estimates/6/pdf',
            'buyer' => array_replace(BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT), [
                '@frozen' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_SUMMARY),
            ]),
            'booking' => null,
            'materials' => [],
            'lines' => [
                [
                    'uuid' => '00000004-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Installation',
                    'quantity' => 1,
                    'unit_price' => '500.00',
                    'total_without_discount' => '500.00',
                    'discount_rate' => '10.0000',
                    'total_discount' => '50.00',
                    'total_without_taxes' => '450.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
                [
                    'uuid' => '00000004-0000-4000-8000-000000000002',
                    'is_service' => false,
                    'description' => 'Câble HDMI',
                    'quantity' => 3,
                    'unit_price' => '15.00',
                    'total_without_discount' => '45.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '45.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'will_report_invoice' => false,
            'is_standalone' => true,
            'is_editable' => true,
            'is_resyncable' => true,
            'is_outdated' => false,
            'has_final_invoice' => false,
            'global_discount_rate' => '5.0000',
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
            'related_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'fr',
            'special_mentions' => 'Merci pour votre confiance.',
            'created_at' => '2026-05-15 10:00:00',
        ];
        $this->assertResponseData($expected);

        // - Sans date d'échéance, on revient aux conditions de validité globales.
        $uuid = Str::freezeUuids();
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 2,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
            'due_date' => null,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace($expected, [
            'due_date' => null,
            'due_delay' => 15,
            'lines' => [
                [
                    'uuid' => $uuid,
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'total_without_discount' => '300.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '300.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'global_discount_rate' => '0.0000',
            'total_without_taxes' => '300.00',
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
            'special_mentions' => null,
        ]);
        $this->assertResponseData($expected);

        // - Sans resynchronisation, l'acheteur et le vendeur figés dans le devis sont conservés.
        Estimate::findOrFail(6)->update(['buyer_street' => '1 rue figée']);
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 2,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace_recursive($expected, [
            'buyer' => [
                '@frozen' => ['address' => '1 rue figée'],
            ],
            'is_outdated' => true,
        ]));

        // - Sans booking lié, une resynchronisation complète équivaut à une resynchronisation simple.
        $this->client->put(sprintf('/api/estimates/6?resync=%s', EstimateResync::FULL->value), [
            'buyer_id' => 2,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData($expected);
        Estimate::findOrFail(6)->update(['buyer_street' => '1 rue figée']);

        // - Avec, ils sont repris de leur état actuel ...
        $this->client->put(sprintf('/api/estimates/6?resync=%s', EstimateResync::SIMPLE->value), [
            'buyer_id' => 2,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData($expected);

        // - ... de même que si l'acheteur change.
        Estimate::findOrFail(6)->update(['buyer_street' => '1 rue figée']);
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace($expected, [
            'buyer' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT), [
                '@frozen' => array_replace(BeneficiariesTest::data(1, Beneficiary::SERIALIZE_SUMMARY), [
                    'company' => Arr::except(CompaniesTest::data(1, Company::SERIALIZE_SUMMARY), ['id']),
                    'address' => null,
                ]),
            ]),
        ]);
        $this->assertResponseData($expected);

        // - Si les informations de l'acheteur sont devenues incomplètes, le devis reste modifiable ...
        $buyerPostalCode = Company::findOrFail(1)->postal_code;
        Company::where('id', 1)->update(['postal_code' => 'INVALIDE']);
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace_recursive($expected, [
            'buyer' => [
                'is_estimable' => false,
                'is_invoiceable' => false,
                'company' => [
                    'postal_code' => 'INVALIDE',
                    'address' => "10 avenue de la gare\nBâtiment D\nINVALIDE Annecy",
                ],
            ],
            'is_resyncable' => false,
        ]));

        // - ... mais ne peut plus être resynchronisé.
        $this->client->put(sprintf('/api/estimates/6?resync=%s', EstimateResync::SIMPLE->value), [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage(
            "The estimate cannot be resynchronized: its buyer has been deleted or is incomplete.",
        );
        Company::where('id', 1)->update(['postal_code' => $buyerPostalCode]);

        // - Idem si l'acheteur a été supprimé : le devis reste modifiable ...
        Beneficiary::findOrFail(1)->delete();
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertResponseData(array_replace_recursive($expected, [
            'buyer' => [
                'is_trashed' => true,
                'is_deletable' => false,
            ],
            'is_resyncable' => false,
        ]));

        // - ... mais ne peut plus être resynchronisé.
        $this->client->put(sprintf('/api/estimates/6?resync=%s', EstimateResync::SIMPLE->value), [
            'buyer_id' => 1,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage(
            "The estimate cannot be resynchronized: its buyer has been deleted or is incomplete.",
        );
        Beneficiary::withTrashed()->findOrFail(1)->restore();

        // - Un autre bénéficiaire supprimé ne peut pas être choisi comme acheteur.
        Beneficiary::findOrFail(2)->delete();
        $this->client->put('/api/estimates/6', [
            'buyer_id' => 2,
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['buyer_id' => "This field is invalid."]);
        Beneficiary::withTrashed()->findOrFail(2)->restore();
        Str::createUuidsNormally();

        //
        // - Brouillon lié à un booking.
        //

        Estimate::createFromBooking(Event::findOrFail(2), User::findOrFail(1), ['due_date' => '2026-06-05']);
        $original = Estimate::findOrFail(7)->serialize(Estimate::SERIALIZE_DETAILS);
        $this->assertCount(2, $original['materials']);

        // - Les lignes additionnelles du booking, telles que renvoyées à l'édition.
        $bookingExtras = [
            [
                'uuid' => '2d5e1ad1-8a2b-4a0c-8b0c-0b6d1f6b2a11',
                'is_service' => true,
                'description' => 'Services additionnels',
                'quantity' => 2,
                'unit_price' => '155.00',
                'discount_rate' => '0',
                'tax_regime' => TaxRegime::STANDARD->value,
                'tax_exemption_code' => null,
                'tax_id' => 2,
                'taxes' => [['value' => '5.5']],
            ],
            [
                'uuid' => '5a0d1c53-7a39-4b55-a6de-7d4a1bb4a6f2',
                'is_service' => false,
                'description' => 'Achat pile',
                'quantity' => 1,
                'unit_price' => '2.00',
                'discount_rate' => '0',
                'tax_regime' => TaxRegime::EXEMPTED->value,
                'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                'tax_id' => null,
                'taxes' => null,
            ],
        ];

        // - L'acheteur n'est pas modifiable.
        $this->client->put('/api/estimates/7', [
            'buyer_id' => 1,
            'lines' => $bookingExtras,
            'global_discount_rate' => $original['global_discount_rate'],
        ]);
        $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);

        // - Sans changement de contenu, les totaux restent ceux calculés par
        //   le booking et les lignes du devis conservent leur UUID.
        $this->client->put('/api/estimates/7', [
            'lines' => array_map(
                static fn (array $line, array $savedLine) => (
                    array_replace($line, ['uuid' => $savedLine['uuid']])
                ),
                $bookingExtras,
                $original['lines'],
            ),
            'global_discount_rate' => $original['global_discount_rate'],
            'due_date' => '2026-07-01',
            'special_mentions' => 'Acompte de 30% à la commande.',
            'lang' => 'en',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace_recursive($original, [
            'due_date' => '2026-07-01',
            'due_delay' => null,
            'special_mentions' => 'Acompte de 30% à la commande.',
            'lang' => 'en',
            'is_outdated' => true,
            'booking' => [
                'estimates' => [
                    ['due_date' => '2026-07-01', 'due_delay' => null, 'lang' => 'en'],
                ],
            ],
        ]);
        $this->assertResponseData($expected);

        // - Le matériel reste figé, seules les lignes additionnelles et la remise changent.
        $uuid = Str::freezeUuids();
        $this->client->put('/api/estimates/7', [
            'lines' => [$sampleLine],
            'global_discount_rate' => '10',
            'due_date' => '2026-07-01',
        ]);
        Str::createUuidsNormally();
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace($expected, [
            'total_without_taxes' => '1962.30',
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '1962.30',
                    'breakdown' => [
                        'service' => ['base' => '1962.30', 'total' => '392.46'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '392.46',
                ],
            ],
            'total_with_taxes' => '2354.76',
            'global_discount_rate' => '10.0000',
            'special_mentions' => null,
            'lines' => [
                [
                    'uuid' => $uuid,
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'total_without_discount' => '300.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '300.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'booking' => array_replace($expected['booking'], [
                'estimates' => [
                    array_replace($expected['booking']['estimates'][0], [
                        'total_without_taxes' => '1962.30',
                        'total_taxes' => [
                            [
                                'type' => TaxRegime::STANDARD->value,
                                'value' => '20.000',
                                'base' => '1962.30',
                                'breakdown' => [
                                    'service' => ['base' => '1962.30', 'total' => '392.46'],
                                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                                ],
                                'total' => '392.46',
                            ],
                        ],
                        'total_with_taxes' => '2354.76',
                    ]),
                ],
            ]),
        ]);
        $this->assertResponseData($expected);

        // - Sans matériel facturable ni ligne additionnelle, le devis est refusé.
        $estimate = Estimate::findOrFail(7);
        $estimate->materials()->delete();
        $this->client->put('/api/estimates/7', [
            'lines' => [],
            'global_discount_rate' => '0',
        ]);
        $this->assertApiValidationError(['lines' => 'This field is mandatory.']);

        // - Avec resynchronisation, le matériel et les totaux sont repris du booking.
        $event = tap(Event::findOrFail(2), static function (Event $event) {
            $eventMaterial = $event->materials->first();
            $eventMaterial->quantity += 2;
            $eventMaterial->save();
        })->refresh();

        Str::createUuidsUsingSequence([
            '00000005-0000-4000-8000-000000000001',
            '00000005-0000-4000-8000-000000000002',
        ]);
        $this->client->put(sprintf('/api/estimates/7?resync=%s', EstimateResync::SIMPLE->value), [
            'lines' => $bookingExtras,
            'global_discount_rate' => (string) $event->global_discount_rate,
            'due_date' => '2026-07-01',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace($expected, [
            'total_without_taxes' => '2272.67',
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '1960.67',
                    'breakdown' => [
                        'service' => ['base' => '1960.67', 'total' => '392.13'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '392.13',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '5.500',
                    'base' => '310.00',
                    'breakdown' => [
                        'service' => ['base' => '310.00', 'total' => '17.05'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '17.05',
                ],
                [
                    'type' => TaxRegime::EXEMPTED->value,
                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                    'base' => '2.00',
                    'breakdown' => [
                        'service' => ['base' => '0.00', 'total' => '0.00'],
                        'goods' => ['base' => '2.00', 'total' => '0.00'],
                    ],
                ],
            ],
            'total_with_taxes' => '2681.85',
            'is_outdated' => false,
            'global_discount_rate' => '0.0000',
            'materials' => array_replace_recursive($expected['materials'], [
                [
                    'quantity' => 4,
                    'total_without_discount' => '178.52',
                    'total_discount' => '17.85',
                    'total_without_taxes' => '160.67',
                    'total_replacement_price' => '1399.60',
                ],
            ]),
            'lines' => [
                [
                    'uuid' => '00000005-0000-4000-8000-000000000001',
                    'is_service' => true,
                    'description' => 'Services additionnels',
                    'quantity' => 2,
                    'unit_price' => '155.00',
                    'total_without_discount' => '310.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '310.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 2,
                    'taxes' => [
                        ['value' => '5.500'],
                    ],
                ],
                [
                    'uuid' => '00000005-0000-4000-8000-000000000002',
                    'is_service' => false,
                    'description' => 'Achat pile',
                    'quantity' => 1,
                    'unit_price' => '2.00',
                    'total_without_discount' => '2.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '2.00',
                    'tax_regime' => TaxRegime::EXEMPTED->value,
                    'tax_exemption_code' => VatExemptionCodeEu::VATEX_EU_79_C->value,
                    'tax_id' => null,
                    'taxes' => null,
                ],
            ],
            'booking' => array_replace(
                array_replace_recursive($expected['booking'], [
                    'materials' => [
                        [
                            'quantity' => 4,
                            'total_without_discount' => '178.52',
                            'total_discount' => '17.85',
                            'total_without_taxes' => '160.67',
                            'total_replacement_price' => '1399.60',
                        ],
                    ],
                    'total_taxes' => [
                        [
                            'base' => '1960.67',
                            'breakdown' => [
                                'service' => ['base' => '1960.67', 'total' => '392.13'],
                            ],
                            'total' => '392.13',
                        ],
                    ],
                ]),
                [
                    'materials_count' => 7,
                    'total_weight' => '99.100',
                    'total_replacement' => '59599.60',
                    'total_without_global_discount' => '2272.67',
                    'global_discount_base' => '2272.67',
                    'total_without_taxes' => '2272.67',
                    'total_with_taxes' => '2681.85',
                    'estimates' => [
                        array_replace($expected['booking']['estimates'][0], [
                            'total_without_taxes' => '2272.67',
                            'total_taxes' => [
                                [
                                    'type' => TaxRegime::STANDARD->value,
                                    'value' => '20.000',
                                    'base' => '1960.67',
                                    'breakdown' => [
                                        'service' => ['base' => '1960.67', 'total' => '392.13'],
                                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                                    ],
                                    'total' => '392.13',
                                ],
                                [
                                    'type' => TaxRegime::STANDARD->value,
                                    'value' => '5.500',
                                    'base' => '310.00',
                                    'breakdown' => [
                                        'service' => ['base' => '310.00', 'total' => '17.05'],
                                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                                    ],
                                    'total' => '17.05',
                                ],
                                [
                                    'type' => TaxRegime::EXEMPTED->value,
                                    'reason' => [VatExemptionCodeEu::VATEX_EU_79_C->value],
                                    'base' => '2.00',
                                    'breakdown' => [
                                        'service' => ['base' => '0.00', 'total' => '0.00'],
                                        'goods' => ['base' => '2.00', 'total' => '0.00'],
                                    ],
                                ],
                            ],
                            'total_with_taxes' => '2681.85',
                        ]),
                    ],
                ],
            ),
        ]);
        $this->assertResponseData($expected);
        $resynced = $expected;

        // - Les lignes additionnelles ne peuvent pas être
        //   reportées dans un booking qui n'est plus modifiable.
        $this->client->put(sprintf('/api/estimates/7?resync=%s', EstimateResync::FULL->value), [
            'lines' => [$sampleLine],
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage(
            "The estimate cannot be fully resynchronized: its booking is no longer editable.",
        );
        $this->assertSame(
            ['Services additionnels', 'Achat pile'],
            $event->refresh()->extras->pluck('description')->all(),
        );

        // - Sur demande, elles sont reportées dans un booking modifiable.
        Event::where('id', 2)->update(['is_return_inventory_done' => false]);
        Str::createUuidsUsingSequence([
            '00000006-0000-4000-8000-000000000001',
            '00000006-0000-4000-8000-000000000002',
        ]);
        $this->client->put(sprintf('/api/estimates/7?resync=%s', EstimateResync::FULL->value), [
            'lines' => [$bookingExtras[0], $sampleLine],
            'global_discount_rate' => '0',
            'due_date' => '2026-07-01',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertSame(
            ['Services additionnels', 'Prestation technique'],
            $event->refresh()->extras->pluck('description')->all(),
        );
        $this->assertResponseData(array_replace($expected, [
            'total_without_taxes' => '2570.67',
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '2260.67',
                    'breakdown' => [
                        'service' => ['base' => '2260.67', 'total' => '452.13'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '452.13',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '5.500',
                    'base' => '310.00',
                    'breakdown' => [
                        'service' => ['base' => '310.00', 'total' => '17.05'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '17.05',
                ],
            ],
            'total_with_taxes' => '3039.85',
            'lines' => [
                array_replace($expected['lines'][0], [
                    'uuid' => '00000006-0000-4000-8000-000000000001',
                ]),
                [
                    'uuid' => '00000006-0000-4000-8000-000000000002',
                    'is_service' => true,
                    'description' => 'Prestation technique',
                    'quantity' => 2,
                    'unit_price' => '150.00',
                    'total_without_discount' => '300.00',
                    'discount_rate' => '0.0000',
                    'total_discount' => '0.00',
                    'total_without_taxes' => '300.00',
                    'tax_regime' => TaxRegime::STANDARD->value,
                    'tax_exemption_code' => null,
                    'tax_id' => 1,
                    'taxes' => [
                        ['value' => '20.000'],
                    ],
                ],
            ],
            'booking' => array_replace($expected['booking'], [
                'total_without_taxes' => '2570.67',
                'total_taxes' => [
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '20.000',
                        'base' => '2260.67',
                        'breakdown' => [
                            'service' => ['base' => '2260.67', 'total' => '452.13'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '452.13',
                    ],
                    [
                        'type' => TaxRegime::STANDARD->value,
                        'value' => '5.500',
                        'base' => '310.00',
                        'breakdown' => [
                            'service' => ['base' => '310.00', 'total' => '17.05'],
                            'goods' => ['base' => '0.00', 'total' => '0.00'],
                        ],
                        'total' => '17.05',
                    ],
                ],
                'total_with_taxes' => '3039.85',
                'is_editable' => true,
                'is_return_inventory_done' => false,
                'has_missing_materials' => true,
                'has_not_returned_materials' => null,
                'total_without_global_discount' => '2570.67',
                'global_discount_base' => '2570.67',
                'updated_at' => '2026-05-15 10:00:00',
                'extras' => [
                    array_replace($expected['booking']['extras'][0], [
                        'uuid' => $bookingExtras[0]['uuid'],
                    ]),
                    array_replace($expected['booking']['extras'][1], [
                        'uuid' => $sampleLine['uuid'],
                        'is_service' => true,
                        'description' => 'Prestation technique',
                        'quantity' => 2,
                        'unit_price' => '150.00',
                        'total_without_discount' => '300.00',
                        'discount_rate' => '0.0000',
                        'total_discount' => '0.00',
                        'total_without_taxes' => '300.00',
                        'tax_regime' => TaxRegime::STANDARD->value,
                        'tax_exemption_code' => null,
                        'tax_id' => 1,
                        'taxes' => [
                            ['value' => '20.000'],
                        ],
                    ]),
                ],
                'estimates' => [
                    array_replace($expected['booking']['estimates'][0], [
                        'total_without_taxes' => '2570.67',
                        'total_taxes' => [
                            [
                                'type' => TaxRegime::STANDARD->value,
                                'value' => '20.000',
                                'base' => '2260.67',
                                'breakdown' => [
                                    'service' => ['base' => '2260.67', 'total' => '452.13'],
                                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                                ],
                                'total' => '452.13',
                            ],
                            [
                                'type' => TaxRegime::STANDARD->value,
                                'value' => '5.500',
                                'base' => '310.00',
                                'breakdown' => [
                                    'service' => ['base' => '310.00', 'total' => '17.05'],
                                    'goods' => ['base' => '0.00', 'total' => '0.00'],
                                ],
                                'total' => '17.05',
                            ],
                        ],
                        'total_with_taxes' => '3039.85',
                    ]),
                ],
            ]),
        ]));

        // - Si le booking n'est plus facturable, la resynchronisation est impossible.
        Event::where('id', 2)->update(['is_billable' => false]);
        $this->client->put(sprintf('/api/estimates/7?resync=%s', EstimateResync::SIMPLE->value), [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("The estimate cannot be resynchronized: its booking is no longer billable.");
        Event::where('id', 2)->update(['is_billable' => true]);

        // - Idem si le booking n'existe plus ...
        $event->delete();
        $this->client->put(sprintf('/api/estimates/7?resync=%s', EstimateResync::SIMPLE->value), [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("The estimate cannot be resynchronized: its booking no longer exists.");

        // - ... mais le devis reste modifiable.
        Str::createUuidsUsingSequence([
            '00000007-0000-4000-8000-000000000001',
            '00000007-0000-4000-8000-000000000002',
        ]);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
            'due_date' => '2026-07-01',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $expected = array_replace_recursive($resynced, [
            'booking' => null,
            'is_resyncable' => false,
            'lines' => [
                ['uuid' => '00000007-0000-4000-8000-000000000001'],
                ['uuid' => '00000007-0000-4000-8000-000000000002'],
            ],
        ]);
        $this->assertResponseData($expected);

        // - Si la facturation est désactivée, le brouillon n'est plus modifiable.
        static::setCustomConfig(['billingMode' => BillingMode::NONE]);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);
        static::setCustomConfig();

        // - Si le régime de taxe global a changé depuis, le brouillon n'est plus modifiable.
        Estimate::where('id', 7)->update(['global_tax_regime' => TaxRegime::OUT_OF_SCOPE->value]);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        Estimate::where('id', 7)->update(['global_tax_regime' => null]);

        // - Idem si le pays de l'organisation a changé depuis.
        $sellerCountry = Estimate::findOrFail(7)->seller_country->getCode();
        Estimate::where('id', 7)->update(['seller_country' => $sellerCountry === 'BE' ? 'FR' : 'BE']);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        Estimate::where('id', 7)->update(['seller_country' => $sellerCountry]);

        // - Idem si la devise a changé depuis.
        Estimate::where('id', 7)->update(['currency' => 'CHF']);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        Estimate::where('id', 7)->update(['currency' => 'EUR']);

        // - Idem si le format de facturation a changé depuis.
        Estimate::findOrFail(7)->update(['format' => BillingFormat::V3->value]);
        $this->client->put('/api/estimates/7', [
            'lines' => $bookingExtras,
            'global_discount_rate' => '0',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        Estimate::findOrFail(7)->update(['format' => BillingFormat::current()->value]);

        // - Une fois finalisé, le devis n'est plus modifiable.
        Estimate::findOrFail(7)->finalize();
        $this->client->put('/api/estimates/7', ['lang' => 'fr']);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);

        Str::createUuidsNormally();
    }

    public function testCreateInvoiceWithPrepayment(): void
    {
        static::setNow(Carbon::parse('2027-10-22 18:42:36'));

        // - La transmission de la facture réussit.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoice')->willReturn([
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        container()->set(Cloud::class, $cloud);

        $this->client->post('/api/estimates/1/invoices', [
            'amount' => 200,
            'due_date' => '2027-10-22',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'format' => BillingFormat::V4->value,
            'number' => '2027-00001',
            'order_number' => null,
            'status' => InvoiceStatus::SENT->value,
            'date' => '2027-10-22 18:42:36',
            'due_date' => '2027-10-22',
            'due_delay' => null,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => 'http://loxya.test/invoices/7/ubl',
            ],
            'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '166.78',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'base' => '165.85',
                    'breakdown' => [
                        'service' => ['base' => '165.85', 'total' => '33.17'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'type' => TaxRegime::STANDARD->value,
                    'total' => '33.17',
                    'value' => '20.000',
                ],
                [
                    'base' => '0.93',
                    'breakdown' => [
                        'service' => ['base' => '0.93', 'total' => '0.05'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'type' => TaxRegime::STANDARD->value,
                    'total' => '0.05',
                    'value' => '5.500',
                ],
            ],
            'total_with_taxes' => '200.00',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'has_payment_reporting' => true,
            'is_delivered' => true,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => true,
            'is_overdue' => false,
            'is_prepayment' => true,
            'is_prepayment_final' => false,
            'is_cancellable' => true,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => EstimatesTest::data(1, Estimate::SERIALIZE_EXCERPT),
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => [
                'mode' => ReportingMode::EINVOICING->value,
                'status' => null,
                'reason' => null,
                'message' => null,
                'is_delivered' => true,
                'history' => [],
                'created_at' => '2027-10-22 18:42:36',
                'updated_at' => null,
            ],
            'payments' => [],
            'created_at' => '2027-10-22 18:42:36',
        ]);
    }

    public function testCreateInvoiceWithoutPrepayment(): void
    {
        static::setNow(Carbon::parse('2027-10-22 18:42:36'));

        // - On supprime la facture d'acompte pour le test.
        InvoiceJournalEntry::query()->where('invoice_id', 5)->delete();
        Invoice::query()->whereKey(5)->forceDelete();

        // - La transmission de la facture réussit.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoice')->willReturn([
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        container()->set(Cloud::class, $cloud);

        $this->client->post('/api/estimates/1/invoices', [
            'due_date' => '2027-10-22',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'format' => BillingFormat::V4->value,
            'number' => '2027-00001',
            'order_number' => null,
            'status' => InvoiceStatus::SENT->value,
            'date' => '2027-10-22 18:42:36',
            'due_date' => '2027-10-22',
            'due_delay' => null,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => 'http://loxya.test/invoices/7/ubl',
            ],
            'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '822.28',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '817.71',
                    'breakdown' => [
                        'service' => ['base' => '817.71', 'total' => '163.54'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '163.54',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '5.500',
                    'base' => '4.57',
                    'breakdown' => [
                        'service' => ['base' => '4.57', 'total' => '0.25'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '0.25',
                ],
            ],
            'total_with_taxes' => '986.07',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'has_payment_reporting' => false,
            'is_delivered' => true,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => true,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => true,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => array_replace(
                EstimatesTest::data(1, Estimate::SERIALIZE_EXCERPT),
                [
                    'status' => EstimateStatus::INVOICED->value,
                    'has_final_invoice' => true,
                ],
            ),
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => [
                'mode' => ReportingMode::EINVOICING->value,
                'status' => null,
                'reason' => null,
                'message' => null,
                'is_delivered' => true,
                'history' => [],
                'created_at' => '2027-10-22 18:42:36',
                'updated_at' => null,
            ],
            'payments' => [],
            'created_at' => '2027-10-22 18:42:36',
        ]);
    }

    public function testCreateInvoiceAfterPrepayment(): void
    {
        static::setNow(Carbon::parse('2027-10-22 18:42:36'));

        // - La transmission de la facture réussit.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoice')->willReturnCallback(static fn (): array => [
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        container()->set(Cloud::class, $cloud);

        // - On ajoute un autre acompte de 481.65€ TTC.
        //   (sachant qu'il existe déjà un acompte de 100€)
        $this->client->post('/api/estimates/1/invoices', [
            'amount' => '481.65',
            'due_date' => '2027-10-22',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);

        // - Puis la facture de solde.
        static::setNow(Carbon::parse('2027-10-22 19:00:00'));
        $this->client->post('/api/estimates/1/invoices', [
            'due_date' => '2027-11-22',
        ]);
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 8,
            'format' => BillingFormat::V4->value,
            'number' => '2027-00002',
            'order_number' => null,
            'status' => InvoiceStatus::SENT->value,
            'date' => '2027-10-22 19:00:00',
            'due_date' => '2027-11-22',
            'due_delay' => null,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => 'http://loxya.test/invoices/8/ubl',
            ],
            'buyer' => BeneficiariesTest::data(1, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '337.24',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '335.36',
                    'breakdown' => [
                        'service' => ['base' => '335.36', 'total' => '67.07'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '67.07',
                ],
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '5.500',
                    'base' => '1.88',
                    'breakdown' => [
                        'service' => ['base' => '1.88', 'total' => '0.10'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '0.10',
                ],
            ],
            'total_with_taxes' => '404.41',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'has_payment_reporting' => false,
            'is_delivered' => true,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => true,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => true,
            'is_cancellable' => true,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => array_replace(
                EstimatesTest::data(1, Estimate::SERIALIZE_EXCERPT),
                [
                    'status' => EstimateStatus::INVOICED->value,
                    'has_final_invoice' => true,
                ],
            ),
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'prepayment_invoices' => [
                InvoicesTest::data(5, Invoice::SERIALIZE_EXCERPT),
                [
                    'id' => 7,
                    'format' => BillingFormat::V4->value,
                    'number' => '2027-00001',
                    'status' => InvoiceStatus::SENT->value,
                    'date' => '2027-10-22 18:42:36',
                    'url' => [
                        'pdf' => 'http://loxya.test/invoices/7/pdf',
                        'ubl' => 'http://loxya.test/invoices/7/ubl',
                    ],
                    'total_without_taxes' => '401.65',
                    'global_tax_regime' => null,
                    'global_tax_exemption_code' => null,
                    'global_tax_exemption_reason' => null,
                    'global_tax_breakdown' => null,
                    'total_taxes' => [
                        [
                            'type' => TaxRegime::STANDARD->value,
                            'value' => '20.000',
                            'base' => '399.42',
                            'breakdown' => [
                                'service' => ['base' => '399.42', 'total' => '79.88'],
                                'goods' => ['base' => '0.00', 'total' => '0.00'],
                            ],
                            'total' => '79.88',
                        ],
                        [
                            'type' => TaxRegime::STANDARD->value,
                            'value' => '5.500',
                            'base' => '2.23',
                            'breakdown' => [
                                'service' => ['base' => '2.23', 'total' => '0.12'],
                                'goods' => ['base' => '0.00', 'total' => '0.00'],
                            ],
                            'total' => '0.12',
                        ],
                    ],
                    'total_with_taxes' => '481.65',
                    'is_prepayment' => true,
                    'is_credit_note' => false,
                    'is_cancellation' => false,
                    'is_internal' => false,
                    'is_cancelled' => false,
                    'is_overdue' => false,
                    'currency' => 'EUR',
                    'created_at' => '2027-10-22 18:42:36',
                ],
            ],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => [
                'mode' => ReportingMode::EINVOICING->value,
                'status' => null,
                'reason' => null,
                'message' => null,
                'is_delivered' => true,
                'history' => [],
                'created_at' => '2027-10-22 19:00:00',
                'updated_at' => null,
            ],
            'payments' => [],
            'created_at' => '2027-10-22 19:00:00',
        ]);
    }

    public function testCreateInvoiceFromNegativeEstimate(): void
    {
        static::setNow(Carbon::parse('2027-10-22 18:42:36'));

        // - La transmission de la facture réussit.
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('hasVerifiedIdentity')->willReturn(true);
        $cloud->method('reportInvoice')->willReturnCallback(static fn (): array => [
            'id' => Str::rawUuid(),
            'mode' => ReportingMode::EINVOICING->value,
        ]);
        container()->set(Cloud::class, $cloud);

        // - Devis négatif.
        $this->client->post('/api/estimates/3/invoices');
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 7,
            'format' => BillingFormat::V4->value,
            'number' => '2027-00001',
            'order_number' => null,
            'status' => InvoiceStatus::SENT->value,
            'date' => '2027-10-22 18:42:36',
            'due_date' => null,
            'due_delay' => 15,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/7/pdf',
                'ubl' => null,
            ],
            'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '-50.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '-50.00',
                    'breakdown' => [
                        'service' => ['base' => '-50.00', 'total' => '-10.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '-10.00',
                ],
            ],
            'total_with_taxes' => '-60.00',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'has_payment_reporting' => false,
            'is_delivered' => true,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => true,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => false,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => array_replace(
                EstimatesTest::data(3, Estimate::SERIALIZE_EXCERPT),
                [
                    'status' => EstimateStatus::INVOICED->value,
                    'has_final_invoice' => true,
                ],
            ),
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'fr',
            'reporting' => [
                'mode' => ReportingMode::EINVOICING->value,
                'status' => null,
                'reason' => null,
                'message' => null,
                'is_delivered' => true,
                'history' => [],
                'created_at' => '2027-10-22 18:42:36',
                'updated_at' => null,
            ],
            'payments' => [],
            'created_at' => '2027-10-22 18:42:36',
        ]);

        // - Devis à zéro.
        $this->client->post('/api/estimates/4/invoices');
        $this->assertStatusCode(StatusCode::STATUS_CREATED);
        $this->assertResponseData([
            'id' => 8,
            'format' => BillingFormat::V4->value,
            'number' => '2027-00002',
            'order_number' => null,
            'status' => InvoiceStatus::SENT->value,
            'date' => '2027-10-22 18:42:36',
            'due_date' => null,
            'due_delay' => 15,
            'url' => [
                'pdf' => 'http://loxya.test/invoices/8/pdf',
                'ubl' => null,
            ],
            'buyer' => BeneficiariesTest::data(2, Beneficiary::SERIALIZE_DEFAULT),
            'total_without_taxes' => '0.00',
            'global_tax_regime' => null,
            'global_tax_exemption_code' => null,
            'global_tax_exemption_reason' => null,
            'global_tax_breakdown' => null,
            'total_taxes' => [
                [
                    'type' => TaxRegime::STANDARD->value,
                    'value' => '20.000',
                    'base' => '0.00',
                    'breakdown' => [
                        'service' => ['base' => '0.00', 'total' => '0.00'],
                        'goods' => ['base' => '0.00', 'total' => '0.00'],
                    ],
                    'total' => '0.00',
                ],
            ],
            'total_with_taxes' => '0.00',
            'is_electronic' => true,
            'has_failures' => false,
            'has_issues' => false,
            'has_reporting' => true,
            'has_data_reporting_only' => false,
            'has_external_reporting' => false,
            'reporting_channel' => ReportingChannel::DEFAULT->value,
            'has_payment_reporting' => false,
            'is_delivered' => true,
            'is_manually_handled' => false,
            'is_reportable' => true,
            'is_unreportable' => false,
            'is_reported' => true,
            'is_overdue' => false,
            'is_prepayment' => false,
            'is_prepayment_final' => false,
            'is_cancellable' => true,
            'is_credit_note' => false,
            'is_cancellation' => false,
            'is_internal' => false,
            'is_cancelled' => false,
            'parent_estimate' => array_replace(
                EstimatesTest::data(4, Estimate::SERIALIZE_EXCERPT),
                [
                    'status' => EstimateStatus::INVOICED->value,
                    'has_final_invoice' => true,
                ],
            ),
            'parent_invoice' => null,
            'child_invoice' => null,
            'child_invoices' => [],
            'currency' => 'EUR',
            'lang' => 'en',
            'reporting' => [
                'mode' => ReportingMode::EINVOICING->value,
                'status' => null,
                'reason' => null,
                'message' => null,
                'is_delivered' => true,
                'history' => [],
                'created_at' => '2027-10-22 18:42:36',
                'updated_at' => null,
            ],
            'payments' => [],
            'created_at' => '2027-10-22 18:42:36',
        ]);
    }

    public function testCreateInvoiceWithInvalidData(): void
    {
        static::setNow(Carbon::parse('2026-10-22 18:42:36'));

        // - Avec un montant d'acompte négatif.
        $this->client->post('/api/estimates/1/invoices', ['amount' => -10]);
        $this->assertApiValidationError([
            'amount' => "Must be positive.",
        ]);

        // - Avec un acompte sur un devis négatif.
        $this->client->post('/api/estimates/3/invoices', ['amount' => 20]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("Cannot create a prepayment invoice for a negative or zero estimate.");

        // - Avec un acompte sur un devis à zéro.
        $this->client->post('/api/estimates/4/invoices', ['amount' => 20]);
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("Cannot create a prepayment invoice for a negative or zero estimate.");
    }

    public function testGetOne(): void
    {
        // - Avec un devis inexistant.
        $this->client->get('/api/estimates/999');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Avec des devis valides.
        $ids = array_column(static::data(null), 'id');
        foreach ($ids as $id) {
            $this->client->get(sprintf('/api/estimates/%d', $id));
            $this->assertStatusCode(StatusCode::STATUS_OK);
            $this->assertResponseData(self::data($id, Estimate::SERIALIZE_DETAILS));
        }
    }

    public function testUpdateStatus(): void
    {
        // - Si le devis n'existe pas...
        $this->client->put('/api/estimates/999/status', [
            'status' => EstimateStatus::ACCEPTED->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Avec un statut invalide...
        foreach (['__unknown__', EstimateStatus::EXPIRED->value] as $wrongStatus) {
            $this->client->put('/api/estimates/1/status', [
                'status' => $wrongStatus,
            ]);
            $this->assertStatusCode(StatusCode::STATUS_BAD_REQUEST);
        }

        // - Avec un statut valide.
        $this->client->put('/api/estimates/1/status', [
            'status' => EstimateStatus::ACCEPTED->value,
        ]);
        $this->assertStatusCode(StatusCode::STATUS_OK);
    }

    public function testDelete(): void
    {
        // - Un devis lié à au moins une facture ne peut pas être supprimé.
        $this->client->delete('/api/estimates/1');
        $this->assertStatusCode(StatusCode::STATUS_UNPROCESSABLE_ENTITY);
        $this->assertApiErrorMessage("The estimate cannot be deleted because it is in use.");

        // - Premier appel : Suppression "soft".
        $this->client->delete('/api/estimates/2');
        $this->assertStatusCode(StatusCode::STATUS_NO_CONTENT);
        $softDeleted = Estimate::withTrashed()->find(2);
        $this->assertNotNull($softDeleted);
        $this->assertNotEmpty($softDeleted->deleted_at);

        // - Deuxième appel : Suppression définitive de l'enregistrement en base.
        $this->client->delete('/api/estimates/2');
        $this->assertStatusCode(StatusCode::STATUS_NO_CONTENT);
        $this->assertNull(Estimate::withTrashed()->find(2));

        // - Un brouillon est supprimé définitivement directement.
        $estimate = Estimate::findOrFail(3);
        $estimate->status = EstimateStatus::DRAFT->value;
        $estimate->saveQuietly(['validate' => false]);

        $this->client->delete('/api/estimates/3');
        $this->assertStatusCode(StatusCode::STATUS_NO_CONTENT);
        $this->assertNull(Estimate::withTrashed()->find(3));
    }

    public function testDownloadPdf(): void
    {
        // - Si le devis n'existe pas...
        $this->client->get('/estimates/999/pdf');
        $this->assertStatusCode(StatusCode::STATUS_NOT_FOUND);

        // - Télécharge le PDF du devis #1.
        $responseStream = $this->client->get('/estimates/1/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertTrue($responseStream->isReadable());
        $this->assertMatchesHtmlSnapshot((string) $responseStream);

        // - Téléchargement du PDF du devis #2 (format legacy).
        $responseStream = $this->client->get('/estimates/2/pdf');
        $this->assertStatusCode(StatusCode::STATUS_OK);
        $this->assertTrue($responseStream->isReadable());
        $this->assertMatchesHtmlSnapshot((string) $responseStream);
    }
}
