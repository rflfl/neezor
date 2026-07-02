<?php

namespace App\Exceptions\Billing;

use App\Services\Billing\CapDecision;
use LogicException;
use RuntimeException;

class PlanLimitExceededException extends RuntimeException
{
    public function __construct(
        public readonly string $resource,
        public readonly int $limit,
        public readonly int $used,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? "Você atingiu o limite de {$resource} do seu plano ({$limit}). Faça upgrade para adicionar mais."
        );
    }

    /**
     * Build a PlanLimitExceededException from a CapDecision snapshot.
     *
     * Accepts a CapDecision (not a PlanEntitlement) so the caller can pass
     * the same snapshot it just tested with canAdd()/decision() and avoid
     * a second SELECT count(*) on the same table (issue_002 invariant).
     * Centralizes the null-cap check: a "limit exceeded" exception with a
     * null cap is a programmer error, so this factory raises LogicException
     * instead of forwarding null to the strict-typed constructor.
     */
    public static function fromDecision(CapDecision $decision, string $resource): self
    {
        if ($decision->cap === null) {
            throw new LogicException(
                "PlanLimitExceededException::fromDecision called for resource [{$resource}] "
                .'with a null cap; this indicates a logic error (caller should check canAdd()/decision()->allowed first).'
            );
        }

        return new self($resource, $decision->cap, $decision->used);
    }
}
