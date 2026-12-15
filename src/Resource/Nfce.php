<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * NFC-e (cupom fiscal eletrônico, modelo 65).
 *
 * @phpstan-import-type Assessment from \SendNF\Types
 * @phpstan-import-type FiscalDocument from \SendNF\Types
 */
final class Nfce extends Resource
{
    /**
     * Pré-emissão: valida sem transmitir.
     *
     * @param array<string, mixed> $input
     * @return Assessment
     */
    public function preview(array $input): array
    {
        return $this->transport->json('POST', '/v1/nfce/preview', $input);
    }

    /**
     * Emite a NFC-e. `$wait`: segundos de espera pelo resultado; `$idempotencyKey`: a mesma venda não sai duas vezes.
     *
     * @param array<string, mixed> $input
     * @return FiscalDocument
     */
    public function create(array $input, ?string $idempotencyKey = null, ?int $wait = null): array
    {
        return $this->transport->json('POST', '/v1/nfce', $input, ['wait' => $wait], $idempotencyKey);
    }
}
