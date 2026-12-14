<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class Contact implements XmlSerializable, XmlDeserializable
{
    private ?string $id = null;

    private ?string $name = null;

    private ?string $telephone = null;

    private ?string $telefax = null;

    private ?string $electronicMail = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): static
    {
        $this->id = $id;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;
        return $this;
    }

    public function getTelefax(): ?string
    {
        return $this->telefax;
    }

    public function setTelefax(?string $telefax): static
    {
        $this->telefax = $telefax;
        return $this;
    }

    public function getElectronicMail(): ?string
    {
        return $this->electronicMail;
    }

    public function setElectronicMail(?string $electronicMail): static
    {
        $this->electronicMail = $electronicMail;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if ($this->id !== null) {
            $writer->write([
                Schema::CBC . 'ID' => $this->id,
            ]);
        }

        if ($this->name !== null) {
            $writer->write([
                Schema::CBC . 'Name' => $this->name,
            ]);
        }

        if ($this->telephone !== null) {
            $writer->write([
                Schema::CBC . 'Telephone' => $this->telephone,
            ]);
        }

        if ($this->telefax !== null) {
            $writer->write([
                Schema::CBC . 'Telefax' => $this->telefax,
            ]);
        }

        if ($this->electronicMail !== null) {
            $writer->write([
                Schema::CBC . 'ElectronicMail' => $this->electronicMail,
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
            ->setName($keyValues[Schema::CBC . 'Name'] ?? null)
            ->setTelephone($keyValues[Schema::CBC . 'Telephone'] ?? null)
            ->setTelefax($keyValues[Schema::CBC . 'Telefax'] ?? null)
            ->setElectronicMail($keyValues[Schema::CBC . 'ElectronicMail'] ?? null);
    }
}
