<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal\Archive;

/** Stockage d'une archive du journal de facturation. */
interface ProviderInterface
{
    /**
     * Écrit l'archive, en remplaçant celle qui s'y trouverait déjà.
     *
     * @param iterable<list<string|int|float|null>> $rows Ses lignes, en-tête comprise.
     *
     * @throws \RuntimeException Si l'archive n'a pas pu être écrite en entier.
     */
    public function write(iterable $rows): void;

    /**
     * L'archive a-t-elle été écrite ?
     *
     * @return bool `true` si l'archive existe, `false` sinon.
     */
    public function exists(): bool;

    /**
     * Retourne le contenu de l'archive.
     *
     * @return string Le contenu de l'archive.
     *
     * @throws \RuntimeException Si l'archive est introuvable ou illisible.
     */
    public function read(): string;

    /**
     * Retourne l'empreinte de l'archive.
     *
     * @return string L'empreinte de l'archive.
     *
     * @throws \RuntimeException Si l'archive est introuvable ou illisible.
     */
    public function getFingerprint(): string;

    /** Supprime l'archive, si elle existe. */
    public function delete(): void;
}
