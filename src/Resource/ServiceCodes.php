<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Códigos de serviço da NFS-e (cTribNac) e NBS.
 *
 * @phpstan-import-type ServiceCodeResults from \SendNF\Types
 */
final class ServiceCodes extends Resource
{
    /**
     * Busca o código de tributação nacional pela descrição do serviço (ex.: "consultoria").
     *
     * @return ServiceCodeResults
     */
    public function search(string $q, ?int $limit = null): array
    {
        return $this->transport->json('GET', '/v1/service-codes', null, ['q' => $q, 'limit' => $limit]);
    }
}
