<?php
declare(strict_types=1);

namespace Loxya\Support\File;

/** Un fichier en mémoire. */
final readonly class File
{
    /** Le nom du fichier. */
    private string $name;

    /** Le type MIME du contenu. */
    private string $mimeType;

    /** Le contenu du fichier. */
    private string $content;

    /**
     * Permet de créer la représentation d'un fichier en mémoire.
     *
     * @param string $name     Le nom du fichier.
     * @param string $mimeType Le type MIME du contenu.
     * @param string $content  Le contenu du fichier.
     */
    public function __construct(string $name, string $mimeType, string $content)
    {
        $this->name = $name;
        $this->mimeType = $mimeType;
        $this->content = $content;
    }

    /**
     * Retourne le nom du fichier.
     *
     * @return string Le nom du fichier.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Retourne le type MIME du contenu.
     *
     * @return string Le type MIME du contenu.
     */
    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    /**
     * Retourne le contenu du fichier.
     *
     * @return string Le contenu du fichier.
     */
    public function getContent(): string
    {
        return $this->content;
    }
}
