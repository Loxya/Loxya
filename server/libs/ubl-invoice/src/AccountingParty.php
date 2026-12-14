<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class AccountingParty implements XmlSerializable, XmlDeserializable
{
    private string|null $supplierAssignedAccountID = null;

    private Party|null $party = null;

    private Contact|null $accountingContact = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getSupplierAssignedAccountId(): ?string
    {
        return $this->supplierAssignedAccountID;
    }

    public function setSupplierAssignedAccountId(?string $supplierAssignedAccountID): static
    {
        $this->supplierAssignedAccountID = $supplierAssignedAccountID;
        return $this;
    }

    public function getParty(): ?Party
    {
        return $this->party;
    }

    public function setParty(?Party $party): static
    {
        $this->party = $party;
        return $this;
    }

    public function getAccountingContact(): ?Contact
    {
        return $this->accountingContact;
    }

    public function setAccountingContact(?Contact $accountingContact): AccountingParty
    {
        $this->accountingContact = $accountingContact;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if (!empty($this->supplierAssignedAccountID)) {
            $writer->write([
                Schema::CBC . 'SupplierAssignedAccountID' => $this->supplierAssignedAccountID,
            ]);
        }

        if (!empty($this->party)) {
            $writer->write([
                Schema::CAC . 'Party' => $this->party,
            ]);
        }

        if (!empty($this->accountingContact)) {
            $writer->write([
                Schema::CAC . 'AccountingContact' => $this->accountingContact,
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
            ->setParty($keyValues[Schema::CAC . 'Party'] ?? null)
            ->setSupplierAssignedAccountId($keyValues[Schema::CBC . 'SupplierAssignedAccountID'] ?? null)
            ->setAccountingContact($keyValues[Schema::CBC . 'AccountingContact'] ?? null)
        ;
    }
}
