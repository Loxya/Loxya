<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal\Archive;

use League\Csv\Writer as CsvWriter;

/** Une archive du journal de facturation, tenue en mémoire. */
final class FakeProvider implements ProviderInterface
{
    /** Le chemin de l'archive. */
    private readonly string $path;

    /**
     * Le contenu des archives, par chemin.
     *
     * @var array<string, string>
     */
    private static array $contents = [];

    /**
     * @param string $path Le chemin de l'archive, relatif à la racine des archives.
     */
    public function __construct(string $path)
    {
        $this->path = $path;
    }

    #[\Override]
    public function write(iterable $rows): void
    {
        $handle = fopen('php://temp', 'w+b');
        if ($handle === false) {
            throw new \RuntimeException(sprintf("Unable to write the archive `%s`.", $this->path));
        }

        try {
            $expectedSize = CsvWriter::from($handle)
                ->setDelimiter(';')
                ->setEnclosure('"')
                ->setEscape('')
                ->setEndOfLine("\n")
                ->insertAll($rows);

            if (ftell($handle) !== $expectedSize) {
                throw new \RuntimeException(sprintf("Unable to write the archive `%s`.", $this->path));
            }

            rewind($handle);
            static::$contents[$this->path] = (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    }

    #[\Override]
    public function exists(): bool
    {
        return isset(static::$contents[$this->path]);
    }

    #[\Override]
    public function read(): string
    {
        if (!$this->exists()) {
            throw new \RuntimeException(sprintf("Unable to read the archive `%s`.", $this->path));
        }
        return static::$contents[$this->path];
    }

    #[\Override]
    public function getFingerprint(): string
    {
        return hash('sha256', $this->read());
    }

    #[\Override]
    public function delete(): void
    {
        unset(static::$contents[$this->path]);
    }

    /** Oublie les archives tenues en mémoire. */
    public static function reset(): void
    {
        static::$contents = [];
    }
}
