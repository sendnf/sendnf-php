<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * NFS-e (Sistema Nacional e sistemas das prefeituras).
 *
 * O corpo é o do POST /v1/nfse: `company_id`, `taker`, `items` (valores em centavos), `reference`, `service_code`,
 * `iss_rate` (centésimos de %: 200 = 2%), `retentions`... Código de serviço, alíquotas e cClassTrib são os que a empresa
 * e o contador dela definiram (ou o padrão do cadastro); o SendNF aplica, confere e barra a nota fora da regra.
 *
 * @phpstan-import-type Assessment from \SendNF\Types
 * @phpstan-import-type FiscalDocument from \SendNF\Types
 */
final class Nfse extends Resource
{
    /**
     * Pré-emissão: monta, assina e valida no layout oficial sem transmitir.
     *
     * @param array<string, mixed> $input
     * @return Assessment
     */
    public function preview(array $input): array
    {
        return $this->transport->json('POST', '/v1/nfse/preview', $input);
    }

    /**
     * Emite a NFS-e. Com `$wait` (segundos, até ~25) a resposta espera o resultado; sem ele, volta `pending` na hora.
     * Repetir a mesma `$idempotencyKey` devolve a mesma nota em vez de emitir outra.
     *
     * @param array<string, mixed> $input
     * @return FiscalDocument
     */
    public function create(array $input, ?string $idempotencyKey = null, ?int $wait = null): array
    {
        return $this->transport->json('POST', '/v1/nfse', $input, ['wait' => $wait], $idempotencyKey);
    }
}
