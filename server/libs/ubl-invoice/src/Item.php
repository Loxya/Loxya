<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Item implements XmlSerializable, XmlDeserializable
{
    private ?string $name = null;

    private ?string $description = null;

    private ?string $buyersItemIdentification = null;

    private ?string $sellersItemIdentification = null;

    private ?string $standardItemIdentification = null;

    private array $standardItemIdentificationAttributes = [];

    private ?CommodityClassification $commodityClassification = null;

    private ?ClassifiedTaxCategory $classifiedTaxCategory = null;

    private ?Country $originCountry = null;

    /** @var AdditionalItemProperty[] */
    private array $additionalItemProperties = [];

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getSellersItemIdentification(): ?string
    {
        return $this->sellersItemIdentification;
    }

    public function setSellersItemIdentification(?string $sellersItemIdentification): static
    {
        $this->sellersItemIdentification = $sellersItemIdentification;
        return $this;
    }

    public function getStandardItemIdentification(): ?string
    {
        return $this->standardItemIdentification;
    }

    public function setStandardItemIdentification(?string $standardItemIdentification, ?array $attributes = null): static
    {
        $this->standardItemIdentification = $standardItemIdentification;
        if (isset($attributes)) {
            $this->standardItemIdentificationAttributes = $attributes;
        }
        return $this;
    }

    public function getCommodityClassification(): ?CommodityClassification
    {
        return $this->commodityClassification;
    }

    public function setCommodityClassification(?CommodityClassification $commodityClassification): static
    {
        $this->commodityClassification = $commodityClassification;
        return $this;
    }

    public function getBuyersItemIdentification(): ?string
    {
        return $this->buyersItemIdentification;
    }

    public function setBuyersItemIdentification(?string $buyersItemIdentification): static
    {
        $this->buyersItemIdentification = $buyersItemIdentification;
        return $this;
    }

    public function getClassifiedTaxCategory(): ?ClassifiedTaxCategory
    {
        return $this->classifiedTaxCategory;
    }

    public function setClassifiedTaxCategory(?ClassifiedTaxCategory $classifiedTaxCategory): static
    {
        $this->classifiedTaxCategory = $classifiedTaxCategory;
        return $this;
    }

    public function getOriginCountry(): ?Country
    {
        return $this->originCountry;
    }

    public function setOriginCountry(?Country $originCountry): static
    {
        $this->originCountry = $originCountry;
        return $this;
    }

    /** @return AdditionalItemProperty[] */
    public function getAdditionalItemProperties(): ?array
    {
        return $this->additionalItemProperties;
    }

    /**
     * @param AdditionalItemProperty[] $additionalItemProperties
     *
     * @return static
     */
    public function setAdditionalItemProperties(?array $additionalItemProperties): static
    {
        $this->additionalItemProperties = $additionalItemProperties;
        return $this;
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        if (!empty($this->getDescription())) {
            $writer->write([
                Schema::CBC . 'Description' => $this->description,
            ]);
        }

        $writer->write([
            Schema::CBC . 'Name' => $this->name,
        ]);

        if (!empty($this->getBuyersItemIdentification())) {
            $writer->write([
                Schema::CAC . 'BuyersItemIdentification' => [
                    Schema::CBC . 'ID' => $this->buyersItemIdentification,
                ],
            ]);
        }

        if (!empty($this->getSellersItemIdentification())) {
            $writer->write([
                Schema::CAC . 'SellersItemIdentification' => [
                    Schema::CBC . 'ID' => $this->sellersItemIdentification,
                ],
            ]);
        }

        if (!empty($this->getStandardItemIdentification())) {
            $writer->write([
                Schema::CAC . 'StandardItemIdentification' => [
                    Schema::CBC . 'ID' => [
                        'value' => $this->standardItemIdentification,
                        'attributes' => $this->standardItemIdentificationAttributes,
                    ],
                ],
            ]);
        }

        if (!empty($this->getOriginCountry())) {
            $writer->write([
                Schema::CAC . 'OriginCountry' => $this->originCountry,
            ]);
        }

        if (!empty($this->getCommodityClassification())) {
            $writer->write([
                Schema::CAC . 'CommodityClassification' => $this->commodityClassification,
            ]);
        }

        if (!empty($this->getClassifiedTaxCategory())) {
            $writer->write([
                Schema::CAC . 'ClassifiedTaxCategory' => $this->classifiedTaxCategory,
            ]);
        }

        if (!empty($this->getAdditionalItemProperties())) {
            foreach ($this->getAdditionalItemProperties() as $additionalItemProperty) {
                $writer->write([
                    Schema::CAC . 'AdditionalItemProperty' => $additionalItemProperty,
                ]);
            }
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        $descriptionTag = ReaderHelper::getTag(Schema::CBC . 'Description', $collection);
        $nameTag = ReaderHelper::getTag(Schema::CBC . 'Name', $collection);
        $classifiedTaxCategoryTag = ReaderHelper::getTag(Schema::CAC . 'ClassifiedTaxCategory', $collection);
        $commodityClassification = ReaderHelper::getTag(Schema::CAC . 'CommodityClassification', $collection);
        $originCountryTag = ReaderHelper::getTag(Schema::CAC . 'OriginCountry', $collection);
        $additionalItemPropertiesTags = ReaderHelper::getArrayValue(
            Schema::CAC . 'AdditionalItemProperty',
            $collection,
        );

        $buyersItemIdentificationTag = ReaderHelper::getTag(Schema::CAC . 'BuyersItemIdentification', $collection);
        $buyersItemIdentificationIdTag = ReaderHelper::getTag(
            Schema::CBC . 'ID',
            new ArrayCollection($buyersItemIdentificationTag['value'] ?? []),
        );

        $sellersItemIdentificationTag = ReaderHelper::getTag(Schema::CAC . 'SellersItemIdentification', $collection);
        $sellersItemIdentificationIdTag = ReaderHelper::getTag(
            Schema::CBC . 'ID',
            new ArrayCollection($sellersItemIdentificationTag['value'] ?? []),
        );

        $standardItemIdentificationTag = ReaderHelper::getTag(Schema::CAC . 'StandardItemIdentification', $collection);
        $standardItemIdentificationIdTag = ReaderHelper::getTag(
            Schema::CBC . 'ID',
            new ArrayCollection($standardItemIdentificationTag['value'] ?? []),
        );

        return (new static())
            ->setDescription($descriptionTag['value'] ?? null)
            ->setName($nameTag['value'] ?? null)
            ->setBuyersItemIdentification($buyersItemIdentificationIdTag['value'] ?? null)
            ->setSellersItemIdentification($sellersItemIdentificationIdTag['value'] ?? null)
            ->setStandardItemIdentification(
                $standardItemIdentificationIdTag['value'] ?? null,
                $standardItemIdentificationIdTag['attributes'] ?? null,
            )
            ->setClassifiedTaxCategory($classifiedTaxCategoryTag['value'] ?? null)
            ->setCommodityClassification($commodityClassification['value'] ?? null)
            ->setOriginCountry($originCountryTag['value'] ?? null)
            ->setAdditionalItemProperties($additionalItemPropertiesTags)
        ;
    }
}
