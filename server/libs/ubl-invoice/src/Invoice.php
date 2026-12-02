<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Carbon\Carbon;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Invoice implements XmlSerializable, XmlDeserializable
{
    public string $xmlTagName = "Invoice";

    protected int $invoiceTypeCode = InvoiceTypeCode::INVOICE;

    private ?string $UBLVersionID = "2.1";

    private ?string $customizationID = "1.0";

    private ?string $profileID = null;

    private ?string $id = null;

    private ?bool $copyIndicator = null;

    private ?\DateTime $issueDate = null;

    private ?DateTime $issueTime;

    /** @var string[] */
    private array $notes = [];

    private ?\DateTime $taxPointDate = null;

    private ?\DateTime $dueDate = null;

    private ?PaymentTerms $paymentTerms = null;

    private ?AccountingParty $accountingSupplierParty = null;

    private ?AccountingParty $accountingCustomerParty = null;

    private ?Contact $accountingCustomerPartyContact = null;

    private ?PayeeParty $payeeParty = null;

    /** @var PaymentMeans[] $paymentMeans */
    private ?array $paymentMeans = null;

    private ?TaxTotal $taxTotal = null;

    private ?LegalMonetaryTotal $legalMonetaryTotal = null;

    /** @var InvoiceLine[] $invoiceLines */
    protected $invoiceLines;

    private ?array $allowanceCharges = null;

    /** @var AdditionalDocumentReference[] */
    private array $additionalDocumentReferences = [];

    private ?ProjectReference $projectReference = null;

    private ?string $documentCurrencyCode = "EUR";

    private ?string $taxCurrencyCode = null;

    private ?string $buyerReference = null;

    private ?string $accountingCostCode = null;

    private ?InvoicePeriod $invoicePeriod = null;

    /** @var BillingReference[] */
    private array $billingReferences = [];

    private ?Delivery $delivery = null;

    private ?OrderReference $orderReference = null;

    private ?ContractDocumentReference $contractDocumentReference = null;

    private ?DespatchDocumentReference $despatchDocumentReference = null;

    private ?ReceiptDocumentReference $receiptDocumentReference = null;

    private ?OriginatorDocumentReference $originatorDocumentReference = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getUBLVersionId(): ?string
    {
        return $this->UBLVersionID;
    }

    public function setUBLVersionId(?string $UBLVersionID): static
    {
        $this->UBLVersionID = $UBLVersionID;
        return $this;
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

    public function getCustomizationId(): ?string
    {
        return $this->customizationID;
    }

    public function setCustomizationId(?string $customizationID): static
    {
        $this->customizationID = $customizationID;
        return $this;
    }

    public function getProfileId(): ?string
    {
        return $this->profileID;
    }

    public function setProfileId(?string $profileID): static
    {
        $this->profileID = $profileID;
        return $this;
    }

    public function isCopyIndicator(): bool
    {
        return $this->copyIndicator;
    }

    public function setCopyIndicator(bool $copyIndicator): static
    {
        $this->copyIndicator = $copyIndicator;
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

    public function getIssueTime(): ?DateTime
    {
        return $this->issueTime ?? null;
    }

    public function setIssueTime(?DateTime $issueTime = null): static
    {
        $this->issueTime = $issueTime;

        return $this;
    }

    public function getDueDate(): ?DateTime
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTime $dueDate): static
    {
        $this->dueDate = $dueDate;
        return $this;
    }

    public function getDocumentCurrencyCode(): ?string
    {
        return $this->documentCurrencyCode;
    }

    public function setDocumentCurrencyCode(?string $currencyCode = "EUR"): static
    {
        $this->documentCurrencyCode = $currencyCode;
        return $this;
    }

    public function getTaxCurrencyCode(): ?string
    {
        return $this->taxCurrencyCode;
    }

    public function setTaxCurrencyCode(?string $currencyCode): static
    {
        $this->taxCurrencyCode = $currencyCode;
        return $this;
    }

    public function getInvoiceTypeCode(): ?int
    {
        return $this->invoiceTypeCode;
    }

    public function setInvoiceTypeCode(?int $invoiceTypeCode): static
    {
        $this->invoiceTypeCode = $invoiceTypeCode;
        return $this;
    }

    /**
     * @return string[]
     */
    public function getNotes(): array
    {
        return $this->notes;
    }

    /**
     * Replace any existing notes with the given single note.
     */
    public function setNote(?string $note): static
    {
        $this->notes = $note !== null ? [$note] : [];
        return $this;
    }

    public function addNote(string $note, ?string $subjectCode = null): static
    {
        $this->notes[] = $subjectCode !== null
            ? sprintf('#%s#%s', $subjectCode, $note)
            : $note;
        return $this;
    }

    public function getTaxPointDate(): ?DateTime
    {
        return $this->taxPointDate;
    }

    public function setTaxPointDate(?DateTime $taxPointDate): static
    {
        $this->taxPointDate = $taxPointDate;
        return $this;
    }

    public function getPaymentTerms(): ?PaymentTerms
    {
        return $this->paymentTerms;
    }

    public function setPaymentTerms(?PaymentTerms $paymentTerms): static
    {
        $this->paymentTerms = $paymentTerms;
        return $this;
    }

    public function getAccountingSupplierParty(): ?AccountingParty
    {
        return $this->accountingSupplierParty;
    }

    public function setAccountingSupplierParty(
        AccountingParty $accountingSupplierParty,
    ): static {
        $this->accountingSupplierParty = $accountingSupplierParty;
        return $this;
    }

    public function getAccountingCustomerParty(): ?AccountingParty
    {
        return $this->accountingCustomerParty;
    }

    public function setAccountingCustomerParty(
        AccountingParty $accountingCustomerParty,
    ): static {
        $this->accountingCustomerParty = $accountingCustomerParty;
        return $this;
    }

    public function getAccountingCustomerPartyContact(): ?Contact
    {
        return $this->accountingCustomerPartyContact;
    }

    public function setAccountingCustomerPartyContact(
        Contact $accountingCustomerPartyContact,
    ): Invoice {
        $this->accountingCustomerPartyContact = $accountingCustomerPartyContact;
        return $this;
    }

    public function getPayeeParty(): ?PayeeParty
    {
        return $this->payeeParty;
    }

    public function setPayeeParty(?PayeeParty $payeeParty): static
    {
        $this->payeeParty = $payeeParty;
        return $this;
    }

    /**
     * @return PaymentMeans[]
     */
    public function getPaymentMeans(): ?array
    {
        return $this->paymentMeans;
    }

    /**
     * @param PaymentMeans[] $paymentMeans
     *
     * @return static
     */
    public function setPaymentMeans(array $paymentMeans): static
    {
        $this->paymentMeans = $paymentMeans;
        return $this;
    }

    public function getTaxTotal(): ?TaxTotal
    {
        return $this->taxTotal;
    }

    public function setTaxTotal(TaxTotal $taxTotal): static
    {
        $this->taxTotal = $taxTotal;
        return $this;
    }

    public function getLegalMonetaryTotal(): ?LegalMonetaryTotal
    {
        return $this->legalMonetaryTotal;
    }

    public function setLegalMonetaryTotal(
        LegalMonetaryTotal $legalMonetaryTotal,
    ): static {
        $this->legalMonetaryTotal = $legalMonetaryTotal;
        return $this;
    }

    /**
     * @return InvoiceLine[]|null
     */
    public function getInvoiceLines(): ?array
    {
        return $this->invoiceLines;
    }

    /**
     * @param InvoiceLine[] $invoiceLines
     *
     * @return static
     */
    public function setInvoiceLines(array $invoiceLines): static
    {
        $this->invoiceLines = $invoiceLines;
        return $this;
    }

    /**
     * @return AllowanceCharge[]
     */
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
     * @return AdditionalDocumentReference
     *
     * @deprecated Deprecated since v1.16 - Replace implementation with setAdditionalDocumentReference or addAdditionalDocumentReference to add/set a single AdditionalDocumentReference
     */
    public function getAdditionalDocumentReference(): ?AdditionalDocumentReference
    {
        return $this->additionalDocumentReferences[0] ?? null;
    }

    /**
     * @return AdditionalDocumentReference[]
     */
    public function getAdditionalDocumentReferences(): array
    {
        return $this->additionalDocumentReferences ?? [];
    }

    public function setAdditionalDocumentReference(
        AdditionalDocumentReference $additionalDocumentReference,
    ): static {
        $this->additionalDocumentReferences = [$additionalDocumentReference];
        return $this;
    }

    /**
     * @param AdditionalDocumentReference[] $additionalDocumentReference
     *
     * @return static
     */
    public function setAdditionalDocumentReferences(
        array $additionalDocumentReference,
    ): static {
        $this->additionalDocumentReferences = $additionalDocumentReference;
        return $this;
    }

    public function addAdditionalDocumentReference(
        AdditionalDocumentReference $additionalDocumentReference,
    ): static {
        $this->additionalDocumentReferences[] = $additionalDocumentReference;
        return $this;
    }

    public function setProjectReference(
        ProjectReference $projectReference,
    ): Invoice {
        $this->projectReference = $projectReference;
        return $this;
    }

    public function getProjectReference(): ?ProjectReference
    {
        return $this->projectReference;
    }

    public function setBuyerReference(?string $buyerReference): static
    {
        $this->buyerReference = $buyerReference;
        return $this;
    }

    public function getBuyerReference(): ?string
    {
        return $this->buyerReference;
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

    public function getInvoicePeriod(): ?InvoicePeriod
    {
        return $this->invoicePeriod;
    }

    public function setInvoicePeriod(?InvoicePeriod $invoicePeriod): static
    {
        $this->invoicePeriod = $invoicePeriod;
        return $this;
    }

    /**
     * Get all references to the invoice(s) that is/are being credited
     *
     * @return BillingReference[]
     */
    public function getBillingReferences(): array
    {
        return $this->billingReferences;
    }

    /**
     * Replace any existing references with the given list.
     *
     * @param BillingReference[] $billingReferences
     *
     * @return static
     */
    public function setBillingReferences(array $billingReferences): static
    {
        $this->billingReferences = array_values($billingReferences);
        return $this;
    }

    /**
     * Add a reference to an invoice that is being credited.
     */
    public function addBillingReference(BillingReference $billingReference): static
    {
        $this->billingReferences[] = $billingReference;
        return $this;
    }

    public function getDelivery(): ?Delivery
    {
        return $this->delivery;
    }

    public function setDelivery(?Delivery $delivery): static
    {
        $this->delivery = $delivery;
        return $this;
    }

    public function getOrderReference(): ?OrderReference
    {
        return $this->orderReference;
    }

    public function setOrderReference(?OrderReference $orderReference): static
    {
        $this->orderReference = $orderReference;
        return $this;
    }

    public function getContractDocumentReference(): ?ContractDocumentReference
    {
        return $this->contractDocumentReference;
    }

    public function setContractDocumentReference(
        ?ContractDocumentReference $contractDocumentReference,
    ): static {
        $this->contractDocumentReference = $contractDocumentReference;
        return $this;
    }

    public function getDespatchDocumentReference(): ?DespatchDocumentReference
    {
        return $this->despatchDocumentReference;
    }

    public function setDespatchDocumentReference(
        ?DespatchDocumentReference $despatchDocumentReference,
    ): static {
        $this->despatchDocumentReference = $despatchDocumentReference;
        return $this;
    }

    public function getReceiptDocumentReference(): ?ReceiptDocumentReference
    {
        return $this->receiptDocumentReference;
    }

    public function setReceiptDocumentReference(
        ?ReceiptDocumentReference $receiptDocumentReference,
    ): static {
        $this->receiptDocumentReference = $receiptDocumentReference;
        return $this;
    }

    public function getOriginatorDocumentReference(): ?OriginatorDocumentReference
    {
        return $this->originatorDocumentReference;
    }

    public function setOriginatorDocumentReference(
        ?OriginatorDocumentReference $originatorDocumentReference,
    ): static {
        $this->originatorDocumentReference = $originatorDocumentReference;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->id === null) {
            throw new InvalidArgumentException("Missing invoice id");
        }

        if (!$this->issueDate instanceof DateTime) {
            throw new InvalidArgumentException("Invalid invoice issueDate");
        }

        if ($this->invoiceTypeCode === null) {
            throw new InvalidArgumentException(
                "Missing invoice invoiceTypeCode",
            );
        }

        if ($this->accountingSupplierParty === null) {
            throw new InvalidArgumentException(
                "Missing invoice accountingSupplierParty",
            );
        }

        if ($this->accountingCustomerParty === null) {
            throw new InvalidArgumentException(
                "Missing invoice accountingCustomerParty",
            );
        }

        if ($this->invoiceLines === null) {
            throw new InvalidArgumentException("Missing invoice lines");
        }

        if ($this->legalMonetaryTotal === null) {
            throw new InvalidArgumentException(
                "Missing invoice LegalMonetaryTotal",
            );
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        $writer->write([
            Schema::CBC . "UBLVersionID" => $this->UBLVersionID,
            Schema::CBC . "CustomizationID" => $this->customizationID,
        ]);

        if ($this->profileID !== null) {
            $writer->write([
                Schema::CBC . "ProfileID" => $this->profileID,
            ]);
        }

        $writer->write([
            Schema::CBC . "ID" => $this->id,
        ]);

        if ($this->copyIndicator !== null) {
            $writer->write([
                Schema::CBC . "CopyIndicator" => $this->copyIndicator
                    ? "true"
                    : "false",
            ]);
        }

        $writer->write([
            Schema::CBC . "IssueDate" => $this->issueDate->format("Y-m-d"),
        ]);

        if (isset($this->issueTime)) {
            $writer->write([
                Schema::CBC . 'IssueTime' => $this->issueTime->format('H:i:s'),
            ]);
        }

        if ($this->dueDate !== null && $this->xmlTagName === "Invoice") {
            $writer->write([
                Schema::CBC . "DueDate" => $this->dueDate->format("Y-m-d"),
            ]);
        }

        // DebitNote does not have a TypeCode element in UBL 2.1
        if ($this->invoiceTypeCode !== null && $this->xmlTagName !== 'DebitNote') {
            $writer->write([
                Schema::CBC .
                $this->xmlTagName .
                "TypeCode" => $this->invoiceTypeCode,
            ]);
        }

        foreach ($this->notes as $note) {
            $writer->write([
                Schema::CBC . "Note" => $note,
            ]);
        }

        if ($this->taxPointDate !== null) {
            $writer->write([
                Schema::CBC . "TaxPointDate" => $this->taxPointDate->format(
                    "Y-m-d",
                ),
            ]);
        }

        $writer->write([
            Schema::CBC . "DocumentCurrencyCode" => $this->documentCurrencyCode,
        ]);

        if ($this->accountingCostCode !== null) {
            $writer->write([
                Schema::CBC . "AccountingCostCode" => $this->accountingCostCode,
            ]);
        }

        if ($this->buyerReference !== null) {
            $writer->write([
                Schema::CBC . "BuyerReference" => $this->buyerReference,
            ]);
        }

        if ($this->invoicePeriod !== null) {
            $writer->write([
                Schema::CAC . "InvoicePeriod" => $this->invoicePeriod,
            ]);
        }

        if ($this->orderReference !== null) {
            $writer->write([
                Schema::CAC . "OrderReference" => $this->orderReference,
            ]);
        }

        foreach ($this->billingReferences as $billingReference) {
            $writer->write([
                Schema::CAC . "BillingReference" => $billingReference,
            ]);
        }

        if ($this->contractDocumentReference !== null) {
            $writer->write([
                Schema::CAC .
                "ContractDocumentReference" => $this->contractDocumentReference,
            ]);
        }

        if ($this->despatchDocumentReference !== null) {
            $writer->write([
                Schema::CAC .
                "DespatchDocumentReference" => $this->despatchDocumentReference,
            ]);
        }

        if ($this->receiptDocumentReference !== null) {
            $writer->write([
                Schema::CAC .
                "ReceiptDocumentReference" => $this->receiptDocumentReference,
            ]);
        }

        foreach ($this->additionalDocumentReferences as $additionalDocumentReference) {
            $writer->write([
                Schema::CAC .
                "AdditionalDocumentReference" => $additionalDocumentReference,
            ]);
        }

        if ($this->originatorDocumentReference !== null) {
            $writer->write([
                Schema::CAC .
                "OriginatorDocumentReference" => $this->originatorDocumentReference,
            ]);
        }

        if ($this->projectReference !== null) {
            $writer->write([
                Schema::CAC . "ProjectReference" => $this->projectReference,
            ]);
        }

        $writer->write([
            Schema::CAC .
            "AccountingSupplierParty" => $this->accountingSupplierParty,
            Schema::CAC .
            "AccountingCustomerParty" => $this->accountingCustomerParty,
        ]);

        if ($this->payeeParty !== null) {
            $writer->write([
                Schema::CAC . "PayeeParty" => $this->payeeParty,
            ]);
        }

        if ($this->delivery !== null) {
            $writer->write([
                Schema::CAC . "Delivery" => $this->delivery,
            ]);
        }

        if ($this->paymentMeans !== null) {
            foreach ($this->paymentMeans as $paymentMeans) {
                $writer->write([
                    Schema::CAC . $paymentMeans->xmlTagName => $paymentMeans,
                ]);
            }
        }

        if ($this->paymentTerms !== null) {
            $writer->write([
                Schema::CAC . "PaymentTerms" => $this->paymentTerms,
            ]);
        }

        if ($this->allowanceCharges !== null) {
            foreach ($this->allowanceCharges as $allowanceCharge) {
                $writer->write([
                    Schema::CAC . "AllowanceCharge" => $allowanceCharge,
                ]);
            }
        }

        if ($this->taxTotal !== null) {
            $writer->write([
                Schema::CAC . "TaxTotal" => $this->taxTotal,
            ]);
        }

        // DebitNote uses RequestedMonetaryTotal instead of LegalMonetaryTotal
        $monetaryTotalTagName = $this->xmlTagName === 'DebitNote' ? 'RequestedMonetaryTotal' : 'LegalMonetaryTotal';
        $writer->write([
            Schema::CAC . $monetaryTotalTagName => $this->legalMonetaryTotal,
        ]);

        foreach ($this->invoiceLines as $invoiceLine) {
            $writer->write([
                Schema::CAC . $invoiceLine->xmlTagName => $invoiceLine,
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

        /** @var ?AccountingParty $accountingSupplierParty */
        $accountingSupplierParty = ReaderHelper::getTagValue(
            Schema::CAC . "AccountingSupplierParty",
            $collection,
        );

        /** @var ?AccountingParty $accountingCustomerParty */
        $accountingCustomerParty = ReaderHelper::getTagValue(
            Schema::CAC . "AccountingCustomerParty",
            $collection,
        );

        /** @var ?TaxTotal $taxTotal */
        $taxTotal = ReaderHelper::getTagValue(
            Schema::CAC . "TaxTotal",
            $collection,
        );

        /** @var ?LegalMonetaryTotal $legalMonetaryTotal */
        $legalMonetaryTotal = ReaderHelper::getTagValue(
            Schema::CAC . "LegalMonetaryTotal",
            $collection,
        );

        return (new static())
            ->setUBLVersionId(
                ReaderHelper::getTagValue(
                    Schema::CBC . "UBLVersionID",
                    $collection,
                ),
            )
            ->setId(ReaderHelper::getTagValue(Schema::CBC . "ID", $collection))
            ->setCustomizationId(
                ReaderHelper::getTagValue(
                    Schema::CBC . "CustomizationID",
                    $collection,
                ),
            )
            ->setProfileId(
                ReaderHelper::getTagValue(
                    Schema::CBC . "ProfileID",
                    $collection,
                ),
            )
            ->setCopyIndicator(
                ReaderHelper::getTagValue(
                    Schema::CBC . "CopyIndicator",
                    $collection,
                ) ?? false,
            )
            ->setIssueDate(
                Carbon::parse(
                    ReaderHelper::getTagValue(
                        Schema::CBC . "IssueDate",
                        $collection,
                    ),
                )->toDateTime(),
            )
            ->setIssueTime(
                Carbon::parse(
                    ReaderHelper::getTagValue(
                        Schema::CBC . "IssueTime",
                        $collection,
                    ),
                )->toDateTime(),
            )
            ->setDueDate(
                ($dueDate = ReaderHelper::getTagValue(
                    Schema::CBC . "DueDate",
                    $collection,
                )) !== null ? Carbon::parse($dueDate)->toDateTime() : null,
            )
            ->setDocumentCurrencyCode(
                ReaderHelper::getTagValue(
                    Schema::CBC . "DocumentCurrencyCode",
                    $collection,
                ),
            )
            ->setTaxCurrencyCode(
                ReaderHelper::getTagValue(
                    Schema::CBC . "TaxCurrencyCode",
                    $collection,
                ),
            )
            ->setInvoiceTypeCode(
                ($typeCode = ReaderHelper::getTagValue(
                    Schema::CBC . "InvoiceTypeCode",
                    $collection,
                )) !== null ? (int) $typeCode : null,
            )
            ->setNote(
                ReaderHelper::getTagValue(Schema::CBC . "Note", $collection),
            )
            ->setTaxPointDate(
                ($taxPointDate = ReaderHelper::getTagValue(
                    Schema::CBC . "TaxPointDate",
                    $collection,
                )) !== null ? Carbon::parse($taxPointDate)->toDateTime() : null,
            )
            ->setPaymentTerms(
                ReaderHelper::getTagValue(
                    Schema::CAC . "PaymentTerms",
                    $collection,
                ),
            )
            ->setAccountingSupplierParty($accountingSupplierParty)
            ->setAccountingCustomerParty($accountingCustomerParty)
            ->setPayeeParty(
                ReaderHelper::getTagValue(
                    Schema::CAC . "PayeeParty",
                    $collection,
                ),
            )
            ->setPaymentMeans(
                ReaderHelper::getArrayValue(
                    Schema::CAC . "PaymentMeans",
                    $collection,
                ),
            )
            ->setTaxTotal($taxTotal)
            ->setLegalMonetaryTotal($legalMonetaryTotal)
            ->setInvoiceLines(
                ReaderHelper::getArrayValue(
                    Schema::CAC . "InvoiceLine",
                    $collection,
                ),
            )
            ->setAllowanceCharges(
                ReaderHelper::getArrayValue(
                    Schema::CAC . "AllowanceCharge",
                    $collection,
                ),
            )
            ->setAdditionalDocumentReferences(
                ReaderHelper::getArrayValue(
                    Schema::CAC . "AdditionalDocumentReference",
                    $collection,
                ),
            )
            ->setBuyerReference(
                ReaderHelper::getTagValue(
                    Schema::CBC . "BuyerReference",
                    $collection,
                ),
            )
            ->setAccountingCostCode(
                ReaderHelper::getTagValue(
                    Schema::CBC . "AccountingCostCode",
                    $collection,
                ),
            )
            ->setInvoicePeriod(
                ReaderHelper::getTagValue(
                    Schema::CAC . "InvoicePeriod",
                    $collection,
                ),
            )
            ->setBillingReferences(
                ReaderHelper::getArrayValue(
                    Schema::CAC . "BillingReference",
                    $collection,
                ),
            )
            ->setDelivery(
                ReaderHelper::getTagValue(
                    Schema::CAC . "Delivery",
                    $collection,
                ),
            )
            ->setOrderReference(
                ReaderHelper::getTagValue(
                    Schema::CAC . "OrderReference",
                    $collection,
                ),
            )
            ->setContractDocumentReference(
                ReaderHelper::getTagValue(
                    Schema::CAC . "ContractDocumentReference",
                    $collection,
                ),
            )
            ->setDespatchDocumentReference(
                ReaderHelper::getTagValue(
                    Schema::CAC . "DespatchDocumentReference",
                    $collection,
                ),
            )
            ->setReceiptDocumentReference(
                ReaderHelper::getTagValue(
                    Schema::CAC . "ReceiptDocumentReference",
                    $collection,
                ),
            )
            ->setOriginatorDocumentReference(
                ReaderHelper::getTagValue(
                    Schema::CAC . "OriginatorDocumentReference",
                    $collection,
                ),
            );
    }
}
