<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Notas emitidas (de todos os tipos): consulta, linha do tempo, PDF e XML, cancelamento, substituição e reenvio.
 *
 * @phpstan-import-type FiscalDocument from \SendNF\Types
 * @phpstan-import-type DocumentList from \SendNF\Types
 * @phpstan-import-type DocumentEvents from \SendNF\Types
 * @phpstan-import-type CancelResult from \SendNF\Types
 * @phpstan-import-type Substitution from \SendNF\Types
 * @phpstan-import-type Substituted from \SendNF\Types
 * @phpstan-import-type RetryResult from \SendNF\Types
 */
final class Documents extends Resource
{
    /**
     * Lista as notas. Filtros: `company_id`, `company_external_id`, `status`, `kind` (nfse, nfce, nfe, nfeabi),
     * `reference`, `created_from` e `created_to` (AAAA-MM-DD), `limit`, `offset`.
     *
     * @param array{company_id?: string, company_external_id?: string, status?: string, kind?: string, reference?: string, created_from?: string, created_to?: string, limit?: int, offset?: int} $filters
     * @return DocumentList
     */
    public function list(array $filters = []): array
    {
        return $this->transport->json('GET', '/v1/documents', null, $filters);
    }

    /** @return FiscalDocument */
    public function get(string $id): array
    {
        return $this->transport->json('GET', '/v1/documents/' . self::segment($id));
    }

    /**
     * Linha do tempo da nota (criada, enviada, autorizada, recusada, cancelada...).
     *
     * @return DocumentEvents
     */
    public function events(string $id): array
    {
        return $this->transport->json('GET', '/v1/documents/' . self::segment($id) . '/events');
    }

    /**
     * Cancela: `['reason' => '...']` (15 a 255 caracteres), `reason_code` (1, 2 ou 9) e, na NFS-e Nacional fora do
     * prazo da prefeitura (`deadline_expired`), `fiscal_analysis: true` para pedir análise fiscal.
     *
     * @param array{reason: string, reason_code?: int, fiscal_analysis?: bool} $input
     * @return CancelResult
     */
    public function cancel(string $id, array $input): array
    {
        return $this->transport->json('POST', '/v1/documents/' . self::segment($id) . '/cancel', $input);
    }

    /**
     * Se a NFS-e pode ser corrigida por substituição, e o rascunho (`draft`) preenchido com os dados da original.
     *
     * @return Substitution
     */
    public function substitution(string $id): array
    {
        return $this->transport->json('GET', '/v1/documents/' . self::segment($id) . '/substitution');
    }

    /**
     * Emite a substituta (corrigir valor ou dados, "cancelar parcialmente"): mesmo corpo da emissão de NFS-e, sem
     * `company_id`, mais `reason` e `reason_code`. A original é cancelada por substituição quando a nova é autorizada.
     *
     * @param array<string, mixed> $input
     * @return Substituted
     */
    public function substitute(string $id, array $input, ?string $idempotencyKey = null, ?int $wait = null): array
    {
        return $this->transport->json('POST', '/v1/documents/' . self::segment($id) . '/substitute', $input, ['wait' => $wait], $idempotencyKey);
    }

    /**
     * Transmite agora uma nota pending, blocked ou failed e espera até ~25 s; nota já resolvida volta como está.
     *
     * @return RetryResult
     */
    public function retry(string $id): array
    {
        return $this->transport->json('POST', '/v1/documents/' . self::segment($id) . '/retry');
    }

    /**
     * PDF da nota (DANFSe, DANFE, DANFCE), em bytes. Para entregar a uma pessoa, prefira `urls.pdf_public` da nota.
     */
    public function pdf(string $id): string
    {
        return $this->transport->raw('/v1/documents/' . self::segment($id) . '/pdf');
    }

    /** XML autorizado da nota. */
    public function xml(string $id): string
    {
        return $this->transport->raw('/v1/documents/' . self::segment($id) . '/xml');
    }

    /** XML do evento de cancelamento. */
    public function cancellationXml(string $id): string
    {
        return $this->transport->raw('/v1/documents/' . self::segment($id) . '/cancellation.xml');
    }
}
