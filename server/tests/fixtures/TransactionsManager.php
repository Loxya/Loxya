<?php
declare(strict_types=1);

namespace Loxya\Tests\Fixtures;

use Illuminate\Database\DatabaseTransactionsManager as BaseManager;
use Illuminate\Support\Collection;

class TransactionsManager extends BaseManager
{
    #[\Override]
    public function addCallback($callback): void
    {
        if ($this->callbackApplicableTransactions()->count() === 0) {
            $callback();
            return;
        }
        $this->pendingTransactions->last()->addCallback($callback);
    }

    #[\Override]
    public function callbackApplicableTransactions(): Collection
    {
        return $this->pendingTransactions->skip(1)->values();
    }

    #[\Override]
    public function afterCommitCallbacksShouldBeExecuted($level): bool
    {
        return $level === 1;
    }
}
