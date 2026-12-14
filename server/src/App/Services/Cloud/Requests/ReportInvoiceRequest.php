<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use GuzzleHttp\RequestOptions;
use Loxya\Support\File\File;
use Loxya\Support\Invoicing\ReportingProcessType;
use Loxya\Support\Invoicing\TaxRegime;
use Saloon\Contracts\Body\HasBody;
use Saloon\Data\MultipartValue;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasMultipartBody;

/**
 * Transmet une facture électronique.
 *
 * @phpstan-type Tax array{
 *     regime: value-of<TaxRegime>,
 *     rate: string,
 *     reason: list<array{ code: string|null, text: string|null }>,
 *     base: array{ service: string, goods: string, total: string },
 *     amount: array{ service: string, goods: string, total: string },
 *     isReportable: bool,
 * }
 */
final class ReportInvoiceRequest extends Request implements HasBody
{
    use HasMultipartBody;

    /** Délai maximum, en secondes, pour l'obtention d'une réponse. */
    private const int REQUEST_TIMEOUT = 45;

    protected Method $method = Method::POST;

    /**
     * @param File                 $document    Le document de la facture.
     * @param ReportingProcessType $processType La nature de l'opération facturée.
     * @param list<Tax>            $taxes       La ventilation par nature des postes de taxe.
     */
    public function __construct(
        private readonly File $document,
        private readonly ReportingProcessType $processType,
        private readonly array $taxes,
    ) {}

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/reporting/invoices';
    }

    #[\Override]
    protected function defaultConfig(): array
    {
        return [RequestOptions::TIMEOUT => static::REQUEST_TIMEOUT];
    }

    /** @return list<MultipartValue> */
    protected function defaultBody(): array
    {
        $data = [
            'processType' => $this->processType->value,
            'taxes' => $this->taxes,
        ];

        return [
            new MultipartValue(
                'file',
                $this->document->getContent(),
                $this->document->getName(),
                ['Content-Type' => $this->document->getMimeType()],
            ),
            new MultipartValue(
                '@data',
                json_encode($data, (
                    JSON_THROW_ON_ERROR |
                    JSON_UNESCAPED_SLASHES |
                    JSON_UNESCAPED_UNICODE
                )),
                headers: ['Content-Type' => 'application/json'],
            ),
        ];
    }
}
