<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Exceptions;

/**
 * Loxya Cloud n'a pas été en mesure de répondre.
 *
 * Cette exception peut être levée car la requête n'est jamais parvenue
 * à destination (coupure réseau, délai dépassé, ...) ou bien parce que
 * la réponse est inexploitable.
 */
class UnavailableException extends CloudException
{
}
