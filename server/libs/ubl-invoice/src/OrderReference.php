<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Carbon\Carbon;
use DateTime;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class OrderReference implements XmlSerializable, XmlDeserializable
{
    private ?string $id = null;

    private ?string $salesOrderId = null;

    private ?\DateTime $issueDate = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): static
    {
        $this->id = $id;
        return $this;
    }

    public function getSalesOrderId(): ?string
    {
        return $this->salesOrderId;
    }

    public function setSalesOrderId(?string $salesOrderId): static
    {
        $this->salesOrderId = $salesOrderId;
        return $this;
    }

    public function getIssueDate(): ?DateTime
    {
        return $this->issueDate;
    }

    public function setIssueDate(?DateTime $issueDate): static
    {
        $this->issueDate = $issueDate;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->id !== null) {
            $writer->write([Schema::CBC . 'ID' => $this->id]);
        }
        if ($this->salesOrderId !== null) {
            $writer->write([Schema::CBC . 'SalesOrderID' => $this->salesOrderId]);
        }
        if ($this->issueDate !== null) {
            $writer->write([
                Schema::CBC . 'IssueDate' => $this->issueDate->format('Y-m-d'),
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
            ->setId($keyValues[Schema::CBC . 'ID'] ?? null)
            ->setIssueDate((
                ($keyValues[Schema::CBC . 'IssueDate'] ?? null) !== null
                    ? Carbon::parse($keyValues[Schema::CBC . 'IssueDate'])->toDateTime()
                    : null
            ))
            ->setSalesOrderId($keyValues[Schema::CBC . 'SalesOrderID'] ?? null)
        ;
    }
}
