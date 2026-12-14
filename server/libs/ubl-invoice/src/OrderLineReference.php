<?php
declare(strict_types=1);

namespace NumNum\UBL;

use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

/**
 * @see https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/cac-InvoiceLine/cac-OrderLineReference/
 */
class OrderLineReference implements XmlSerializable, XmlDeserializable
{
    private ?string $lineId = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getLineId(): ?string
    {
        return $this->lineId;
    }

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
        if ($this->lineId === null) {
            throw new InvalidArgumentException('Missing OrderLineReference LineID');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $writer->write([
            Schema::CBC . 'LineID' => $this->lineId,
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setLineId($keyValues[Schema::CBC . 'LineID'] ?? null)
        ;
    }
}
