<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * NF-e ABI (modelo 77, alienação de bens imóveis). Só para contas liberadas: as demais recebem 404. Você informa
 * o preço, a classificação e os redutores; valor de IBS/CBS informado tem de bater com a conta da nota.
 *
 * @phpstan-import-type Assessment from \SendNF\Types
 * @phpstan-import-type FiscalDocument from \SendNF\Types
 */
final class NfeAbi extends Resource
{
    /**
     * @param array<string, mixed> $input
     * @return Assessment
     */
    public function preview(array $input): array
    {
        return $this->transport->json('POST', '/v1/nfeabi/preview', $input);
    }

    /**
     * @param array<string, mixed> $input
     * @return FiscalDocument
     */
    public function create(array $input, ?string $idempotencyKey = null, ?int $wait = null): array
    {
        return $this->transport->json('POST', '/v1/nfeabi', $input, ['wait' => $wait], $idempotencyKey);
    }
}
