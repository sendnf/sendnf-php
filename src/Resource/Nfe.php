<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * NF-e modelo 55: venda de mercadoria para empresa ou pessoa, entrada e devolução. CST, CSOSN, CFOP e alíquotas são os
 * que a empresa e o contador dela definiram; o SendNF aplica e confere.
 *
 * @phpstan-import-type Assessment from \SendNF\Types
 * @phpstan-import-type FiscalDocument from \SendNF\Types
 * @phpstan-import-type NfeCorrection from \SendNF\Types
 */
final class Nfe extends Resource
{
    /**
     * Pré-emissão: valida no XSD sem transmitir.
     *
     * @param array<string, mixed> $input
     * @return Assessment
     */
    public function preview(array $input): array
    {
        return $this->transport->json('POST', '/v1/nfe/preview', $input);
    }

    /**
     * @param array<string, mixed> $input
     * @return FiscalDocument
     */
    public function create(array $input, ?string $idempotencyKey = null, ?int $wait = null): array
    {
        return $this->transport->json('POST', '/v1/nfe', $input, ['wait' => $wait], $idempotencyKey);
    }

    /**
     * Carta de correção (CC-e) de uma NF-e autorizada: `['text' => '...']`, de 15 a 1000 caracteres. Não vale para
     * valor, destinatário, data nem quantidade.
     *
     * @param array{text: string} $input
     * @return NfeCorrection
     */
    public function correct(string $id, array $input): array
    {
        return $this->transport->json('POST', '/v1/documents/' . self::segment($id) . '/correction', $input);
    }
}
