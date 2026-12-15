<?php

declare(strict_types=1);

namespace SendNF\Resource;

/**
 * Endpoints de webhook do modo da chave (teste ou produção). Só chaves da conta toda os gerenciam. Para conferir a
 * assinatura de cada entrega, use {@see \SendNF\Webhook::verify()}.
 *
 * @phpstan-import-type WebhookEndpointList from \SendNF\Types
 * @phpstan-import-type CreatedWebhook from \SendNF\Types
 * @phpstan-import-type WebhookDeliveryList from \SendNF\Types
 * @phpstan-import-type WebhookEventType from \SendNF\Types
 */
final class Webhooks extends Resource
{
    /** @return WebhookEndpointList */
    public function list(): array
    {
        return $this->transport->json('GET', '/v1/webhooks');
    }

    /**
     * Cria o endpoint. O segredo de assinatura (`secret`) só volta aqui: guarde.
     *
     * @param array{url: string, events?: list<WebhookEventType|'*'>} $input
     * @return CreatedWebhook
     */
    public function create(array $input): array
    {
        return $this->transport->json('POST', '/v1/webhooks', $input);
    }

    public function remove(string $id): void
    {
        $this->transport->json('DELETE', '/v1/webhooks/' . self::segment($id));
    }

    /** @return WebhookDeliveryList */
    public function deliveries(string $id): array
    {
        return $this->transport->json('GET', '/v1/webhooks/' . self::segment($id) . '/deliveries');
    }

    /** @return array{queued: bool} */
    public function redeliver(string $deliveryId): array
    {
        return $this->transport->json('POST', '/v1/webhooks/deliveries/' . self::segment($deliveryId) . '/redeliver');
    }

    /**
     * Envia um `document.authorized` de teste a todos os endpoints do modo.
     *
     * @return array{queued: int}
     */
    public function test(): array
    {
        return $this->transport->json('POST', '/v1/webhooks/test');
    }
}
