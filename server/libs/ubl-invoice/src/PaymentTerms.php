<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class PaymentTerms implements XmlSerializable, XmlDeserializable
{
    private ?string $note = null;

    private ?float $settlementDiscountPercent = null;

    private ?float $amount = null;

    private ?SettlementPeriod $settlementPeriod = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;
        return $this;
    }

    public function getSettlementDiscountPercent(): ?float
    {
        return $this->settlementDiscountPercent;
    }

    public function setSettlementDiscountPercent(?float $settlementDiscountPercent): static
    {
        $this->settlementDiscountPercent = $settlementDiscountPercent;
        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): static
    {
        $this->amount = $amount;
        return $this;
    }

    public function getSettlementPeriod(): ?SettlementPeriod
    {
        return $this->settlementPeriod;
    }

    public function setSettlementPeriod(?SettlementPeriod $settlementPeriod): static
    {
        $this->settlementPeriod = $settlementPeriod;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->note !== null) {
            $writer->write([Schema::CBC . 'Note' => $this->note]);
        }

        if ($this->settlementDiscountPercent !== null) {
            $writer->write([Schema::CBC . 'SettlementDiscountPercent' => $this->settlementDiscountPercent]);
        }

        if ($this->amount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'Amount',
                    'value' => NumberFormatter::format($this->amount, 2),
                    'attributes' => [
                        'currencyID' => 'EUR',
                    ],
                ],
            ]);
        }

        if ($this->settlementPeriod !== null) {
            $writer->write([Schema::CAC . 'SettlementPeriod' => $this->settlementPeriod]);
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setNote($keyValues[Schema::CBC . 'Note'] ?? null)
            ->setSettlementDiscountPercent($keyValues[Schema::CBC . 'SettlementDiscountPercent'] ?? null)
            ->setAmount($keyValues[Schema::CBC . 'Amount'] ?? null)
            ->setSettlementPeriod($keyValues[Schema::CAC . 'SettlementPeriod'] ?? null)
        ;
    }
}
