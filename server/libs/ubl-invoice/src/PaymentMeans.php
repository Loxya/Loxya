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

class PaymentMeans implements XmlSerializable, XmlDeserializable
{
    public string $xmlTagName = 'PaymentMeans';

    private ?string $paymentMeansCode = UNCL4461::INSTRUMENT_NOT_DEFINED;

    private array $paymentMeansCodeAttributes = [];

    private ?\DateTime $paymentDueDate = null;

    private ?string $instructionId = null;

    private ?string $instructionNote = null;

    private ?string $paymentId = null;

    private ?PayeeFinancialAccount $payeeFinancialAccount = null;

    private ?PaymentMandate $paymentMandate = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getPaymentMeansCode(): ?string
    {
        return $this->paymentMeansCode;
    }

    public function setPaymentMeansCode(?string $paymentMeansCode, ?array $attributes = null): static
    {
        $this->paymentMeansCode = $paymentMeansCode;
        if (isset($attributes)) {
            $this->paymentMeansCodeAttributes = $attributes;
        }
        return $this;
    }

    public function getPaymentDueDate(): ?DateTime
    {
        return $this->paymentDueDate;
    }

    public function setPaymentDueDate(?DateTime $paymentDueDate): static
    {
        $this->paymentDueDate = $paymentDueDate;
        return $this;
    }

    public function getInstructionId(): ?string
    {
        return $this->instructionId;
    }

    public function setInstructionId(?string $instructionId): static
    {
        $this->instructionId = $instructionId;
        return $this;
    }

    public function getInstructionNote(): ?string
    {
        return $this->instructionNote;
    }

    public function setInstructionNote(?string $instructionNote): static
    {
        $this->instructionNote = $instructionNote;
        return $this;
    }

    public function getPaymentId(): ?string
    {
        return $this->paymentId;
    }

    public function setPaymentId(?string $paymentId): static
    {
        $this->paymentId = $paymentId;
        return $this;
    }

    public function getPayeeFinancialAccount(): ?PayeeFinancialAccount
    {
        return $this->payeeFinancialAccount;
    }

    public function setPayeeFinancialAccount(?PayeeFinancialAccount $payeeFinancialAccount): static
    {
        $this->payeeFinancialAccount = $payeeFinancialAccount;
        return $this;
    }

    public function getPaymentMandate(): ?PaymentMandate
    {
        return $this->paymentMandate;
    }

    public function setPaymentMandate(?PaymentMandate $paymentMandate): static
    {
        $this->paymentMandate = $paymentMandate;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $writer->write([
            'name' => Schema::CBC . 'PaymentMeansCode',
            'value' => $this->paymentMeansCode,
            'attributes' => $this->paymentMeansCodeAttributes,
        ]);

        if ($this->getPaymentDueDate() !== null) {
            $writer->write([
                Schema::CBC . 'PaymentDueDate' => $this->getPaymentDueDate()->format('Y-m-d'),
            ]);
        }

        if ($this->getInstructionId() !== null) {
            $writer->write([
                Schema::CBC . 'InstructionID' => $this->getInstructionId(),
            ]);
        }

        if ($this->getInstructionNote() !== null) {
            $writer->write([
                Schema::CBC . 'InstructionNote' => $this->getInstructionNote(),
            ]);
        }

        if ($this->getPaymentId() !== null) {
            $writer->write([
                Schema::CBC . 'PaymentID' => $this->getPaymentId(),
            ]);
        }

        if ($this->getPayeeFinancialAccount() !== null) {
            $writer->write([
                Schema::CAC . 'PayeeFinancialAccount' => $this->getPayeeFinancialAccount(),
            ]);
        }

        if ($this->getPaymentMandate() !== null) {
            $writer->write([
                Schema::CAC . 'PaymentMandate' => $this->getPaymentMandate(),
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
            ->setPaymentMeansCode($keyValues[Schema::CBC . 'PaymentMeansCode'] ?? null)
            ->setPaymentDueDate((
                ($keyValues[Schema::CBC . 'PaymentDueDate'] ?? null) !== null
                    ? Carbon::parse($keyValues[Schema::CBC . 'PaymentDueDate'])->toDateTime()
                    : null
            ))
            ->setInstructionId($keyValues[Schema::CBC . 'InstructionID'] ?? null)
            ->setInstructionNote($keyValues[Schema::CBC . 'InstructionNote'] ?? null)
            ->setPaymentId($keyValues[Schema::CBC . 'PaymentID'] ?? null)
            ->setPayeeFinancialAccount($keyValues[Schema::CAC . 'PayeeFinancialAccount'] ?? null)
            ->setPaymentMandate($keyValues[Schema::CAC . 'PaymentMandate'] ?? null);
    }
}
