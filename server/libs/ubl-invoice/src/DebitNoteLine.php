<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Sabre\Xml\Reader;
use function Sabre\Xml\Deserializer\mixedContent;

class DebitNoteLine extends InvoiceLine
{
    public string $xmlTagName = 'DebitNoteLine';

    public function getDebitedQuantity(): ?float
    {
        return $this->invoicedQuantity;
    }

    public function setDebitedQuantity(?float $debitedQuantity): static
    {
        $this->invoicedQuantity = $debitedQuantity;
        return $this;
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    #[\Override]
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        $debitedQuantityTag = ReaderHelper::getTag(Schema::CBC . 'DebitedQuantity', $collection);

        return (static::deserializedTag($mixedContent))
            ->setDebitedQuantity(isset($debitedQuantityTag) ? floatval($debitedQuantityTag['value']) : null)
        ;
    }
}
