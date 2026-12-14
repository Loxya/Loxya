<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\keyValue;

class Country implements XmlSerializable, XmlDeserializable
{
    private ?string $identificationCode = null;

    private ?string $listId = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getIdentificationCode(): ?string
    {
        return $this->identificationCode;
    }

    public function setIdentificationCode(?string $identificationCode): static
    {
        $this->identificationCode = $identificationCode;
        return $this;
    }

    public function getListId(): ?string
    {
        return $this->listId;
    }

    public function setListId(?string $listId): static
    {
        $this->listId = $listId;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $attributes = [];

        if (!empty($this->listId)) {
            $attributes['listID'] = 'ISO3166-1:Alpha2';
        }

        $writer->write([
            'name' => Schema::CBC . 'IdentificationCode',
            'value' => $this->identificationCode,
            'attributes' => $attributes,
        ]);
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $keyValues = keyValue($reader);

        return (new static())
            ->setIdentificationCode($keyValues[Schema::CBC . 'IdentificationCode'])
            ->setListId($keyValues[Schema::CBC . 'IdentificationCode']['attributes']['listID'] ?? null)
        ;
    }
}
