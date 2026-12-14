<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Loxya\Config\Config;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Support\Arr;

/** Le chaînage du journal de facturation. */
final class Chain
{
    /** Longueur attendue de la clé de scellement. */
    private const int KEY_LENGTH = 64;

    /** La clé de scellement, une fois lue. */
    private static ?string $key = null;

    /** Signature précédant la première écriture du journal. */
    public const string GENESIS = (
        '0000000000000000000000000000000000000000000000000000000000000000'
    );

    /**
     * Calcule la signature d'une écriture.
     *
     * @param InvoiceJournalEntry $entry L'écriture à signer.
     *
     * @return string La signature de l'écriture.
     */
    public static function sign(InvoiceJournalEntry $entry): string
    {
        $fields = [
            $entry->previous_signature,
            $entry->type,
            $entry->date->format('Y-m-d H:i:s'),
            (string) ($entry->periodicity ?? ''),
            (string) ($entry->invoice_id ?? ''),
            (string) ($entry->invoice_payment_id ?? ''),
            (string) ($entry->author_name ?? ''),
            static::canonicalize($entry->data),
        ];

        // - Chaque champ est précédé de sa longueur : sans cela, un champ libre
        //   contenant des séparateurs pourrait se faire passer pour plusieurs champs.
        $serialized = array_map(
            static fn (string $field) => (
                sprintf('%d:%s', strlen($field), $field)
            ),
            $fields,
        );
        return hash_hmac('sha256', implode("\n", $serialized), static::getKey());
    }

    /**
     * La signature d'une écriture correspond-elle à son contenu ?
     *
     * @param InvoiceJournalEntry $entry L'écriture à vérifier.
     *
     * @return bool `true` si l'écriture est authentique, `false` sinon.
     */
    public static function verify(InvoiceJournalEntry $entry): bool
    {
        return hash_equals(static::sign($entry), $entry->signature);
    }

    /**
     * Rend les données d'une écriture sous leur forme canonique.
     *
     * @param array $data Les données de l'écriture.
     *
     * @return string Les données, sous leur forme canonique.
     */
    public static function canonicalize(array $data): string
    {
        $normalized = Arr::sortKeysRecursive($data);

        return json_encode($normalized, (
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Une valeur a-t-elle la forme d'une signature valide ?
     *
     * @param string $signature      La valeur à contrôler.
     * @param bool   $includeGenesis Dois-t'on considérer la valeur de
     *                               genèse comme une valeur acceptable ?
     *
     * @return bool `true` si c'en est une, `false` sinon.
     */
    public static function isValidSignature(string $signature, bool $includeGenesis = false): bool
    {
        // - Si la valeur de genèse est acceptable, on commence par là.
        if ($signature === static::GENESIS) {
            return $includeGenesis;
        }
        return preg_match('/^[a-f0-9]{64}$/', $signature) === 1;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    private static function getKey(): string
    {
        if (static::$key !== null) {
            return static::$key;
        }

        $key = Config::get('integritySecret');
        if ($key === null) {
            throw new \RuntimeException(
                "The integrity secret is missing: restore your configuration " .
                "file from your backups before going any further.",
            );
        }

        // - Une clé tronquée ou modifiée rendrait tout le journal invérifiable.
        if (!preg_match(sprintf('/^[A-Za-z0-9]{%d}$/', static::KEY_LENGTH), $key)) {
            throw new \RuntimeException(
                "The integrity secret is malformed, it cannot be used as is.",
            );
        }

        return static::$key = $key;
    }
}
