<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Notas de verdade ("passar para produção"): por empresa, se a nota de teste passou, o que falta e se já está ativada.
 * A ativação é confirmada por um administrador no painel (Produção); aqui só se consulta.
 *
 * @phpstan-import-type GoLiveSummary from \SendNF\Types
 */
final class GoLive extends Resource
{
    /** @return GoLiveSummary */
    public function status(): array
    {
        return $this->transport->json('GET', '/v1/go-live');
    }
}
