<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Carbon\Carbon;
use DateTime;
use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class InvoicePeriod implements XmlSerializable, XmlDeserializable
{
    private ?\DateTime $startDate = null;

    private ?\DateTime $endDate = null;

    private ?int $descriptionCode = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getStartDate(): ?DateTime
    {
        return $this->startDate;
    }

    public function setStartDate(?DateTime $startDate): static
    {
        $this->startDate = $startDate;
        return $this;
    }

    public function getEndDate(): ?DateTime
    {
        return $this->endDate;
    }

    public function setEndDate(?DateTime $endDate): static
    {
        $this->endDate = $endDate;
        return $this;
    }

    public function getDescriptionCode(): ?int
    {
        return $this->descriptionCode;
    }

    public function setDescriptionCode(?int $descriptionCode): static
    {
        $this->descriptionCode = $descriptionCode;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->descriptionCode === null && ($this->startDate === null && $this->endDate === null)) {
            throw new InvalidArgumentException('Missing startDate or endDate or descriptionCode');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        if ($this->startDate !== null) {
            $writer->write([
                Schema::CBC . 'StartDate' => $this->startDate->format('Y-m-d'),
            ]);
        }
        if ($this->endDate !== null) {
            $writer->write([
                Schema::CBC . 'EndDate' => $this->endDate->format('Y-m-d'),
            ]);
        }
        if ($this->descriptionCode !== null) {
            $writer->write([
                Schema::CBC . 'DescriptionCode' => $this->descriptionCode,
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
            ->setStartDate((
                ($keyValues[Schema::CBC . 'StartDate'] ?? null) !== null
                    ? Carbon::parse($keyValues[Schema::CBC . 'StartDate'])->toDateTime()
                    : null
            ))
            ->setEndDate((
                ($keyValues[Schema::CBC . 'EndDate'] ?? null) !== null
                    ? Carbon::parse($keyValues[Schema::CBC . 'EndDate'])->toDateTime()
                    : null
            ))
            ->setDescriptionCode((
                ($keyValues[Schema::CBC . 'DescriptionCode'] ?? null) !== null
                    ? intval($keyValues[Schema::CBC . 'DescriptionCode'])
                    : null
            ))
        ;
    }
}
