<?php
declare(strict_types=1);

namespace NumNum\UBL;

use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class BillingReference implements XmlSerializable, XmlDeserializable
{
    private ?InvoiceDocumentReference $invoiceDocumentReference;

    private ?string $lineId = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getInvoiceDocumentReference(): ?InvoiceDocumentReference
    {
        return $this->invoiceDocumentReference;
    }

    public function setInvoiceDocumentReference(?InvoiceDocumentReference $invoiceDocumentReference): static
    {
        $this->invoiceDocumentReference = $invoiceDocumentReference;
        return $this;
    }

    public function getLineId(): ?string
    {
        return $this->lineId;
    }

    /**
     * Set the line identifier inside the previous invoice (cac:BillingReferenceLine/cbc:ID).
     */
    public function setLineId(?string $lineId): static
    {
        $this->lineId = $lineId;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->invoiceDocumentReference === null) {
            throw new InvalidArgumentException('Missing billingreference invoicedocumentreference');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $writer->write([Schema::CAC . 'InvoiceDocumentReference' => $this->invoiceDocumentReference]);

        if ($this->lineId !== null) {
            $writer->write([
                Schema::CAC . 'BillingReferenceLine' => [
                    Schema::CBC . 'ID' => $this->lineId,
                ],
            ]);
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setInvoiceDocumentReference($keyValues[Schema::CAC . 'InvoiceDocumentReference'] ?? null)
            ->setLineId($keyValues[Schema::CAC . 'BillingReferenceLine'] ?? null)
        ;
    }
}
