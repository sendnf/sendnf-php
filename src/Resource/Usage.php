<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Uso do plano. Valores em centavos. Período: `from` e `to` em AAAA-MM-DD ou AAAA-MM (horário de Brasília; `to`
 * exclusivo); sem eles, o mês corrente.
 *
 * @phpstan-import-type UsageSummary from \SendNF\Types
 * @phpstan-import-type UsageReport from \SendNF\Types
 */
final class Usage extends Resource
{
    /**
     * Uso do mês corrente (da empresa da chave, quando a chave é restrita).
     *
     * @return UsageSummary
     */
    public function current(): array
    {
        return $this->transport->json('GET', '/v1/usage');
    }

    /**
     * Por empresa: notas por tipo, status e ambiente, CNPJ ativo e a parte de cada empresa na estimativa.
     *
     * @param array{from?: string, to?: string} $period
     * @return UsageReport
     */
    public function byCompany(array $period = []): array
    {
        return $this->transport->json('GET', '/v1/usage', null, ['group_by' => 'company'] + $period);
    }

    /**
     * O mesmo relatório por empresa, em CSV.
     *
     * @param array{from?: string, to?: string} $period
     */
    public function csv(array $period = []): string
    {
        return $this->transport->raw('/v1/usage.csv', $period);
    }
}
