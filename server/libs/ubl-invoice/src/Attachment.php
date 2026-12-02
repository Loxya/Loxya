<?php
declare(strict_types=1);

namespace NumNum\UBL;

use Doctrine\Common\Collections\ArrayCollection;
use Exception;
use InvalidArgumentException;
use Sabre\Xml\Reader;
use Sabre\Xml\Writer;
use Sabre\Xml\XmlDeserializable;
use Sabre\Xml\XmlSerializable;
use function Sabre\Xml\Deserializer\mixedContent;

class Attachment implements XmlSerializable, XmlDeserializable
{
    private ?string $filePath = null;

    private ?string $externalReference = null;

    private ?string $base64Content = null;

    private ?string $fileName = null;

    private ?string $mimeType = null;

    // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction
    final public function __construct() {}

    /**
     * @throws Exception Exception when the mime type cannot be determined
     */
    public function getFilePathMimeType(): string
    {
        if ($this->filePath === null) {
            throw new Exception('Could not determine mime_type of undefined file path.');
        }

        $mimeType = mime_content_type($this->filePath);
        if ($mimeType !== false) {
            return $mimeType;
        }

        throw new Exception('Could not determine mime_type of ' . $this->filePath);
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }

    public function setFilePath(?string $filePath): static
    {
        $this->filePath = $filePath;
        return $this;
    }

    public function getExternalReference(): ?string
    {
        return $this->externalReference;
    }

    public function setExternalReference(?string $externalReference): static
    {
        $this->externalReference = $externalReference;
        return $this;
    }

    public function getBase64Content(): ?string
    {
        return $this->base64Content;
    }

    public function setBase64Content(string $base64Content, ?string $fileName, ?string $mimeType): static
    {
        $this->base64Content = $base64Content;
        $this->fileName = $fileName;
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    public function setFileName(?string $fileName): static
    {
        $this->fileName = $fileName;
        return $this;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function setMimeType(?string $mimeType): static
    {
        $this->mimeType = $mimeType;
        return $this;
    }

    /**
     * The validate function that is called during xml writing to valid the data of the object.
     *
     * @throws InvalidArgumentException An error with information about required data that is missing to write the XML
     */
    public function validate(): void
    {
        if ($this->filePath === null && $this->externalReference === null && $this->base64Content === null) {
            throw new InvalidArgumentException(
                'Attachment must have a filePath, an externalReference, or a fileContent',
            );
        }

        if ($this->base64Content !== null && $this->mimeType === null) {
            throw new InvalidArgumentException(
                'Using base64Content, you need to define a mimeType by also using setFileMimeType',
            );
        }

        if ($this->filePath !== null && !file_exists($this->filePath)) {
            throw new InvalidArgumentException('Attachment at filePath does not exist');
        }
    }

    /**
     * The xmlSerialize method is called during xml writing.
     */
    public function xmlSerialize(Writer $writer): void
    {
        $this->validate();

        if (!empty($this->filePath) || !empty($this->base64Content)) {
            if (!empty($this->filePath)) {
                $fileContents = base64_encode(file_get_contents($this->filePath));
                $fileName = basename($this->filePath);
                $mimeType = $this->getFilePathMimeType();
            } else {
                $fileContents = $this->base64Content;
                $fileName = $this->fileName;
                $mimeType = $this->mimeType;
            }

            $writer->write([
                'name' => Schema::CBC . 'EmbeddedDocumentBinaryObject',
                'value' => $fileContents,
                'attributes' => [
                    'mimeCode' => $mimeType,
                    'filename' => $fileName,
                ],
            ]);
        }

        if ($this->externalReference) {
            $writer->writeElement(
                Schema::CAC . 'ExternalReference',
                [Schema::CBC . 'URI' => $this->externalReference],
            );
        }
    }

    /**
     * The xmlDeserialize method is called during xml reading.
     */
    public static function xmlDeserialize(Reader $reader): static
    {
        $mixedContent = mixedContent($reader);
        $collection = new ArrayCollection($mixedContent);

        $embeddedBinObj = ReaderHelper::getTag(Schema::CBC . 'EmbeddedDocumentBinaryObject', $collection);
        $externalRef = ReaderHelper::getTag(Schema::CAC . 'ExternalReference', $collection);

        $result_obj = new static();

        if ($embeddedBinObj !== null) {
            $result_obj->setBase64Content(
                $embeddedBinObj['value'] ?? null,
                $embeddedBinObj['attributes']['filename'] ?? null,
                $embeddedBinObj['attributes']['mimeCode'] ?? null,
            );
        }

        if ($externalRef !== null) {
            // ExternalReference contains a nested URI element
            $externalRefCollection = new ArrayCollection($externalRef['value'] ?? []);
            $uri = ReaderHelper::getTagValue(Schema::CBC . 'URI', $externalRefCollection);
            if ($uri !== null) {
                $result_obj->setExternalReference($uri);
            }
        }

        return $result_obj;
    }
}
