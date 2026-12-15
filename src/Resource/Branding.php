<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Whitelabel da conta: marca, domínio de envio dos e-mails da nota e origens que podem embutir a página de cadastro.
 *
 * @phpstan-import-type Branding from \SendNF\Types as BrandingShape
 */
final class Branding extends Resource
{
    /** @return BrandingShape */
    public function get(): array
    {
        return $this->transport->json('GET', '/v1/branding');
    }

    /**
     * Atualiza os campos enviados: `enabled`, `brand_name`, `logo_url` ou `logo_base64` (PNG ou JPEG até 150 KB),
     * `primary_color`, `support_email`, `reply_to`, `powered_by`, `allowed_origins`.
     *
     * @param array<string, mixed> $input
     * @return BrandingShape
     */
    public function update(array $input): array
    {
        return $this->transport->json('PATCH', '/v1/branding', $input);
    }

    /**
     * Registra o domínio de envio e devolve os registros DNS a publicar (`sending_domain.records`).
     *
     * @return BrandingShape
     */
    public function setupDomain(string $domain): array
    {
        return $this->transport->json('POST', '/v1/branding/domain', ['domain' => $domain]);
    }

    /** @return BrandingShape */
    public function verifyDomain(): array
    {
        return $this->transport->json('POST', '/v1/branding/domain/verify');
    }

    /** @return BrandingShape */
    public function removeDomain(): array
    {
        return $this->transport->json('DELETE', '/v1/branding/domain');
    }
}
