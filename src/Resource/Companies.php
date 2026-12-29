<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Empresas emissoras: cadastro pelo CNPJ, certificado A1, o que falta para emitir, tomadores e link de cadastro.
 *
 * @phpstan-import-type Company from \SendNF\Types
 * @phpstan-import-type CompanyList from \SendNF\Types
 * @phpstan-import-type ImportedInvoice from \SendNF\Types
 * @phpstan-import-type Certificate from \SendNF\Types
 * @phpstan-import-type Takers from \SendNF\Types
 * @phpstan-import-type SaveTakersResult from \SendNF\Types
 * @phpstan-import-type OnboardingLink from \SendNF\Types
 */
final class Companies extends Resource
{
    /**
     * Dados públicos do CNPJ (Receita) e o sistema de NFS-e da cidade, antes de cadastrar.
     *
     * @return array<string, mixed>
     */
    public function lookup(string $cnpj): array
    {
        return $this->transport->json('GET', '/v1/lookup/cnpj/' . self::segment($cnpj));
    }

    /**
     * Cadastra pelo CNPJ (o resto vem da Receita). Opcionais: `default_service_code`, `default_iss_rate`,
     * `external_id` (id da empresa no seu sistema), `metadata`...
     *
     * @param array<string, mixed> $input
     * @return Company
     */
    public function create(array $input): array
    {
        return $this->transport->json('POST', '/v1/companies', $input);
    }

    /**
     * Filtros: `external_id`; `include: 'readiness'` traz o checklist de cada empresa junto. Uma chave restrita a uma
     * empresa só enxerga essa empresa.
     *
     * @param array{external_id?: string, include?: 'readiness'} $filters
     * @return CompanyList
     */
    public function list(array $filters = []): array
    {
        return $this->transport->json('GET', '/v1/companies', null, $filters);
    }

    /** @return Company */
    public function get(string $id): array
    {
        return $this->transport->json('GET', '/v1/companies/' . self::segment($id));
    }

    /**
     * A empresa pelo id dela no seu sistema (`external_id`).
     *
     * @return Company
     */
    public function getByExternalId(string $externalId): array
    {
        return $this->transport->json('GET', '/v1/companies/by-external-id/' . self::segment($externalId));
    }

    /**
     * Atualiza os campos enviados. `external_id` ou `metadata` nulos apagam o valor.
     *
     * @param array<string, mixed> $input
     * @return Company
     */
    public function update(string $id, array $input): array
    {
        return $this->transport->json('PATCH', '/v1/companies/' . self::segment($id), $input);
    }

    /**
     * Certificado A1: `['pfx_base64' => base64_encode($pfx), 'password' => '...']`. O SendNF confere CNPJ e validade e
     * guarda cifrado.
     *
     * @param array{pfx_base64: string, password: string} $input
     * @return Certificate
     */
    public function uploadCertificate(string $id, array $input): array
    {
        return $this->transport->json('PUT', '/v1/companies/' . self::segment($id) . '/certificate', $input);
    }

    /**
     * O que ainda falta para emitir NFS-e e NFC-e, com o guia de cada item.
     *
     * @return array<string, mixed>
     */
    public function readiness(string $id): array
    {
        return $this->transport->json('GET', '/v1/companies/' . self::segment($id) . '/readiness');
    }

    /**
     * Clientes (tomadores) das notas da empresa, os mais recentes primeiro. `q`: começo do CPF/CNPJ ou parte do nome.
     *
     * @param array{q?: string, limit?: int} $filters
     * @return Takers
     */
    public function takers(string $id, array $filters = []): array
    {
        return $this->transport->json('GET', '/v1/companies/' . self::segment($id) . '/takers', null, $filters);
    }

    /**
     * Cadastra clientes antes da primeira nota (até 50): só o CNPJ basta; CPF precisa do nome.
     *
     * @param array{takers: list<array<string, mixed>>} $input
     * @return SaveTakersResult
     */
    public function saveTakers(string $id, array $input): array
    {
        return $this->transport->json('POST', '/v1/companies/' . self::segment($id) . '/takers', $input);
    }

    /** Tira o cliente do cadastro. As notas já emitidas não mudam. */
    public function deleteTaker(string $id, string $document): void
    {
        $this->transport->json('DELETE', '/v1/companies/' . self::segment($id) . '/takers/' . self::segment($document));
    }

    /**
     * Cria (sem `$id`) ou completa (com `$id`) uma empresa a partir do XML de uma nota que ela já emitiu.
     * `$input`: o XML como string, `['xml' => ...]` ou `['xml_base64' => ...]`.
     *
     * @param string|array{xml: string}|array{xml_base64: string} $input
     * @return ImportedInvoice
     */
    public function importInvoice(string|array $input, ?string $id = null): array
    {
        $path = $id === null ? '/v1/companies/import-invoice' : '/v1/companies/' . self::segment($id) . '/import-invoice';

        return $this->transport->json('POST', $path, is_string($input) ? ['xml' => $input] : $input);
    }

    /**
     * Link curto (24 h por padrão, até 7 dias) da página onde o próprio lojista envia o certificado e completa o
     * cadastro. `expires_in` em segundos; `return_url` para redirecionar no fim.
     *
     * @param array{expires_in?: int, return_url?: string} $input
     * @return OnboardingLink
     */
    public function createOnboardingLink(string $id, array $input = []): array
    {
        return $this->transport->json('POST', '/v1/companies/' . self::segment($id) . '/onboarding-links', $input);
    }
}
