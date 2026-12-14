<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class InvoiceLine implements XmlSerializable, XmlDeserializable
{
    public string $xmlTagName = 'InvoiceLine';

    private ?string $id = null;

    protected ?float $invoicedQuantity = null;

    private ?float $lineExtensionAmount = null;

    private ?string $unitCode = UnitCode::UNIT;

    private ?string $unitCodeListId = null;

    private ?TaxTotal $taxTotal = null;

    private ?InvoicePeriod $invoicePeriod = null;

    private ?OrderLineReference $orderLineReference = null;

    private ?string $note = null;

    private ?Item $item = null;

    private ?Price $price = null;

    private ?string $accountingCostCode = null;

    private ?string $accountingCost = null;

    /** @var AllowanceCharge[] $allowanceCharges */
    private ?array $allowanceCharges = null;

    private ?BillingReference $billingReference = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    private function isCreditNoteLine(): bool
    {
        return $this->xmlTagName === 'CreditNoteLine';
    }

    private function isDebitNoteLine(): bool
    {
        return $this->xmlTagName === 'DebitNoteLine';
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): static
    {
        $this->id = $id;
        return $this;
    }

    public function getInvoicedQuantity(): ?float
    {
        return $this->invoicedQuantity;
    }

    public function setInvoicedQuantity(?float $invoicedQuantity): static
    {
        $this->invoicedQuantity = $invoicedQuantity;
        return $this;
    }

    public function getLineExtensionAmount(): ?float
    {
        return $this->lineExtensionAmount;
    }

    public function setLineExtensionAmount(?float $lineExtensionAmount): static
    {
        $this->lineExtensionAmount = $lineExtensionAmount;
        return $this;
    }

    public function getTaxTotal(): ?TaxTotal
    {
        return $this->taxTotal;
    }

    public function setTaxTotal(?TaxTotal $taxTotal): static
    {
        $this->taxTotal = $taxTotal;
        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;
        return $this;
    }

    public function getInvoicePeriod(): ?InvoicePeriod
    {
        return $this->invoicePeriod;
    }

    public function setInvoicePeriod(?InvoicePeriod $invoicePeriod): static
    {
        $this->invoicePeriod = $invoicePeriod;
        return $this;
    }

    public function getOrderLineReference(): ?OrderLineReference
    {
        return $this->orderLineReference;
    }

    public function setOrderLineReference(?OrderLineReference $orderLineReference): static
    {
        $this->orderLineReference = $orderLineReference;
        return $this;
    }

    public function getItem(): ?Item
    {
        return $this->item;
    }

    public function setItem(?Item $item): static
    {
        $this->item = $item;
        return $this;
    }

    public function getPrice(): ?Price
    {
        return $this->price;
    }

    public function setPrice(?Price $price): static
    {
        $this->price = $price;
        return $this;
    }

    public function getUnitCode(): string
    {
        return $this->unitCode;
    }

    public function setUnitCode(string $unitCode): static
    {
        $this->unitCode = $unitCode;
        return $this;
    }

    public function getUnitCodeListId(): ?string
    {
        return $this->unitCodeListId;
    }

    public function setUnitCodeListId(?string $unitCodeListId): static
    {
        $this->unitCodeListId = $unitCodeListId;
        return $this;
    }

    public function getAccountingCostCode(): ?string
    {
        return $this->accountingCostCode;
    }

    public function setAccountingCostCode(?string $accountingCostCode): static
    {
        $this->accountingCostCode = $accountingCostCode;
        return $this;
    }

    public function getAccountingCost(): ?string
    {
        return $this->accountingCost;
    }

    public function setAccountingCost(?string $accountingCost): static
    {
        $this->accountingCost = $accountingCost;
        return $this;
    }

    /** @return AllowanceCharge[] */
    public function getAllowanceCharges(): ?array
    {
        return $this->allowanceCharges;
    }

    /**
     * @param AllowanceCharge[] $allowanceCharges
     *
     * @return static
     */
    public function setAllowanceCharges(array $allowanceCharges): static
    {
        $this->allowanceCharges = $allowanceCharges;
        return $this;
    }

    /**
     * Get the reference to a previous invoice that this line relates to.
     */
    public function getBillingReference(): ?BillingReference
    {
        return $this->billingReference;
    }

    /**
     * Set the reference to a previous invoice that this line relates to.
     */
    public function setBillingReference(?BillingReference $billingReference): static
    {
        $this->billingReference = $billingReference;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $writer->write([
            Schema::CBC . 'ID' => $this->id,
        ]);

        if (!empty($this->getNote())) {
            $writer->write([
                Schema::CBC . 'Note' => $this->getNote(),
            ]);
        }

        $invoicedQuantityAttributes = [
            'unitCode' => $this->unitCode,
        ];

        if (!empty($this->getUnitCodeListId())) {
            $invoicedQuantityAttributes['unitCodeListID'] = $this->getUnitCodeListId();
        }

        $quantityTagName = 'InvoicedQuantity';
        if ($this->isCreditNoteLine()) {
            $quantityTagName = 'CreditedQuantity';
        } elseif ($this->isDebitNoteLine()) {
            $quantityTagName = 'DebitedQuantity';
        }

        $writer->write([
            'name' => Schema::CBC . $quantityTagName,
            'value' => NumberFormatter::format($this->invoicedQuantity),
            'attributes' => $invoicedQuantityAttributes,
        ]);

        $writer->write([
            'name' => Schema::CBC . 'LineExtensionAmount',
            'value' => NumberFormatter::format($this->lineExtensionAmount ?? 0, 2),
            'attributes' => [
                'currencyID' => Generator::$currencyID,
            ],
        ]);

        if ($this->accountingCostCode !== null) {
            $writer->write([
                Schema::CBC . 'AccountingCostCode' => $this->accountingCostCode,
            ]);
        }
        if ($this->accountingCost !== null) {
            $writer->write([
                Schema::CBC . 'AccountingCost' => $this->accountingCost,
            ]);
        }
        if ($this->invoicePeriod !== null) {
            $writer->write([
                Schema::CAC . 'InvoicePeriod' => $this->invoicePeriod,
            ]);
        }
        if ($this->orderLineReference !== null) {
            $writer->write([
                Schema::CAC . 'OrderLineReference' => $this->orderLineReference,
            ]);
        }
        if ($this->billingReference !== null) {
            $writer->write([
                Schema::CAC . 'BillingReference' => $this->billingReference,
            ]);
        }
        if ($this->allowanceCharges !== null) {
            foreach ($this->allowanceCharges as $allowanceCharge) {
                $writer->write([
                    Schema::CAC . 'AllowanceCharge' => $allowanceCharge,
                ]);
            }
        }
        if ($this->taxTotal !== null) {
            $writer->write([
                Schema::CAC . 'TaxTotal' => $this->taxTotal,
            ]);
        }

        if ($this->item !== null) {
            $writer->write([
                Schema::CAC . 'Item' => $this->item,
            ]);
        }

        if ($this->price !== null) {
            $writer->write([
                Schema::CAC . 'Price' => $this->price,
            ]);
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);

        return static::deserializedTag($mixedContent);
    }

    protected static function deserializedTag(array $mixedContent): static
    {
        $collection = new ArrayCollection($mixedContent);

        /** @var AllowanceCharge[]|null $allowanceCharges */
        $allowanceCharges = ReaderHelper::getArrayValue(Schema::CAC . 'AllowanceCharge', $collection);

        return (new static())
            ->setId(ReaderHelper::getTagValue(Schema::CBC . 'ID', $collection))
            ->setInvoicedQuantity((
                ReaderHelper::getTagValue(Schema::CBC . 'InvoicedQuantity', $collection) !== null
                    ? floatval(ReaderHelper::getTagValue(Schema::CBC . 'InvoicedQuantity', $collection))
                    : null
            ))
            ->setLineExtensionAmount((
                ReaderHelper::getTagValue(Schema::CBC . 'LineExtensionAmount', $collection) !== null
                    ? floatval(ReaderHelper::getTagValue(Schema::CBC . 'LineExtensionAmount', $collection))
                    : null
            ))
            ->setTaxTotal(ReaderHelper::getTagValue(Schema::CAC . 'TaxTotal', $collection))
            ->setNote(ReaderHelper::getTagValue(Schema::CBC . 'Note', $collection))
            ->setInvoicePeriod(ReaderHelper::getTagValue(Schema::CAC . 'InvoicePeriod', $collection))
            ->setOrderLineReference(ReaderHelper::getTagValue(Schema::CAC . 'OrderLineReference', $collection))
            ->setItem(ReaderHelper::getTagValue(Schema::CAC . 'Item', $collection))
            ->setPrice(ReaderHelper::getTagValue(Schema::CAC . 'Price', $collection))
            ->setUnitCode(ReaderHelper::getTagValue(Schema::CBC . 'UnitCode', $collection))
            ->setUnitCodeListId(ReaderHelper::getTagValue(Schema::CBC . 'UnitCodeListID', $collection))
            ->setAccountingCostCode(ReaderHelper::getTagValue(Schema::CBC . 'AccountingCostCode', $collection))
            ->setAccountingCost(ReaderHelper::getTagValue(Schema::CBC . 'AccountingCost', $collection))
            ->setAllowanceCharges($allowanceCharges)
            ->setBillingReference(ReaderHelper::getTagValue(Schema::CAC . 'BillingReference', $collection));
    }
}
