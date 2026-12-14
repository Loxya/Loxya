<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class LegalMonetaryTotal implements XmlSerializable, XmlDeserializable
{
    private float $lineExtensionAmount = 0.0;

    private float $taxExclusiveAmount = 0.0;

    private float $taxInclusiveAmount = 0.0;

    private ?float $allowanceTotalAmount = null;

    private ?float $chargeTotalAmount = null;

    private ?float $prepaidAmount = null;

    private float $payableAmount = 0.0;

    private ?float $payableRoundingAmount = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getLineExtensionAmount(): float
    {
        return $this->lineExtensionAmount;
    }

    public function setLineExtensionAmount(float $lineExtensionAmount): static
    {
        $this->lineExtensionAmount = $lineExtensionAmount;
        return $this;
    }

    public function getTaxExclusiveAmount(): float
    {
        return $this->taxExclusiveAmount;
    }

    public function setTaxExclusiveAmount(float $taxExclusiveAmount): static
    {
        $this->taxExclusiveAmount = $taxExclusiveAmount;
        return $this;
    }

    public function getTaxInclusiveAmount(): float
    {
        return $this->taxInclusiveAmount;
    }

    public function setTaxInclusiveAmount(float $taxInclusiveAmount): static
    {
        $this->taxInclusiveAmount = $taxInclusiveAmount;
        return $this;
    }

    public function getAllowanceTotalAmount(): ?float
    {
        return $this->allowanceTotalAmount;
    }

    public function setAllowanceTotalAmount(?float $allowanceTotalAmount): static
    {
        $this->allowanceTotalAmount = $allowanceTotalAmount;
        return $this;
    }

    public function getChargeTotalAmount(): ?float
    {
        return $this->chargeTotalAmount;
    }

    public function setChargeTotalAmount(?float $chargeTotalAmount): static
    {
        $this->chargeTotalAmount = $chargeTotalAmount;
        return $this;
    }

    public function getPrepaidAmount(): ?float
    {
        return $this->prepaidAmount;
    }

    public function setPrepaidAmount(?float $prepaidAmount): static
    {
        $this->prepaidAmount = $prepaidAmount;
        return $this;
    }

    public function getPayableAmount(): float
    {
        return $this->payableAmount;
    }

    public function setPayableAmount(float $payableAmount): static
    {
        $this->payableAmount = $payableAmount;
        return $this;
    }

    public function getPayableRoundingAmount(): ?float
    {
        return $this->payableRoundingAmount;
    }

    public function setPayableRoundingAmount(?float $payableRoundingAmount): static
    {
        $this->payableRoundingAmount = $payableRoundingAmount;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $writer->write([
            [
                'name' => Schema::CBC . 'LineExtensionAmount',
                'value' => NumberFormatter::format($this->lineExtensionAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],

            ],
            [
                'name' => Schema::CBC . 'TaxExclusiveAmount',
                'value' => NumberFormatter::format($this->taxExclusiveAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],

            ],
            [
                'name' => Schema::CBC . 'TaxInclusiveAmount',
                'value' => NumberFormatter::format($this->taxInclusiveAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],

            ],
        ]);

        if ($this->allowanceTotalAmount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'AllowanceTotalAmount',
                    'value' => NumberFormatter::format($this->allowanceTotalAmount, 2),
                    'attributes' => [
                        'currencyID' => Generator::$currencyID,
                    ],
                ],
            ]);
        }

        if ($this->chargeTotalAmount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'ChargeTotalAmount',
                    'value' => NumberFormatter::format($this->chargeTotalAmount, 2),
                    'attributes' => [
                        'currencyID' => Generator::$currencyID,
                    ],
                ],
            ]);
        }

        if ($this->prepaidAmount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'PrepaidAmount',
                    'value' => NumberFormatter::format($this->prepaidAmount, 2),
                    'attributes' => [
                        'currencyID' => Generator::$currencyID,
                    ],
                ],
            ]);
        }

        if ($this->payableRoundingAmount !== null) {
            $writer->write([
                [
                    'name' => Schema::CBC . 'PayableRoundingAmount',
                    'value' => NumberFormatter::format($this->payableRoundingAmount, 2),
                    'attributes' => [
                        'currencyID' => Generator::$currencyID,
                    ],
                ],
            ]);
        }

        $writer->write([
            [
                'name' => Schema::CBC . 'PayableAmount',
                'value' => NumberFormatter::format($this->payableAmount, 2),
                'attributes' => [
                    'currencyID' => Generator::$currencyID,
                ],
            ],
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setLineExtensionAmount((
                ($keyValues[Schema::CBC . 'LineExtensionAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'LineExtensionAmount'])
                    : null
            ))
            ->setTaxExclusiveAmount((
                ($keyValues[Schema::CBC . 'TaxExclusiveAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'TaxExclusiveAmount'])
                    : null
            ))
            ->setTaxInclusiveAmount((
                ($keyValues[Schema::CBC . 'TaxInclusiveAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'TaxInclusiveAmount'])
                    : null
            ))
            ->setAllowanceTotalAmount((
                ($keyValues[Schema::CBC . 'AllowanceTotalAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'AllowanceTotalAmount'])
                    : null
            ))
            ->setChargeTotalAmount((
                ($keyValues[Schema::CBC . 'ChargeTotalAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'ChargeTotalAmount'])
                    : null
            ))
            ->setPrepaidAmount((
                ($keyValues[Schema::CBC . 'PrepaidAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'PrepaidAmount'])
                    : null
            ))
            ->setPayableRoundingAmount((
                ($keyValues[Schema::CBC . 'PayableAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'PayableAmount'])
                    : null
            ))
            ->setPayableAmount((
                ($keyValues[Schema::CBC . 'PayableAmount'] ?? null) !== null
                    ? floatval($keyValues[Schema::CBC . 'PayableAmount'])
                    : null
            ))
        ;
    }
}
