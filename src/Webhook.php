<?php

declare(strict_types=1);

namespace SendNF;

/**
 * Verificação da assinatura dos webhooks do SendNF (padrão Standard Webhooks).
 *
 * Cada entrega traz os headers `webhook-id`, `webhook-timestamp` e `webhook-signature`. A assinatura é
 * `v1,<base64 do HMAC-SHA256 de "{id}.{timestamp}.{corpo}">`, com a chave em base64 depois do prefixo `whsec_` do segredo;
 * podem vir várias, separadas por espaço (troca de segredo).
 */
final class Webhook
{
    private function __construct()
    {
    }

    /**
     * Confere a assinatura de uma entrega. Use o corpo CRU da requisição (antes de `json_decode`).
     *
     * @param string $secret Segredo do endpoint (`whsec_...`), devolvido só na criação.
     * @param string $id Header `webhook-id`.
     * @param string $timestamp Header `webhook-timestamp` (segundos Unix).
     * @param string $signature Header `webhook-signature`.
     * @param string $body Corpo cru da requisição.
     * @param int $toleranceSeconds Idade máxima da entrega, para cima ou para baixo (padrão: 5 minutos).
     * @param int|null $now Agora em segundos Unix (testes); padrão: time().
     */
    public static function verify(#[\SensitiveParameter] string $secret, string $id, string $timestamp, string $signature, string $body, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if (!is_numeric(trim($timestamp))) {
            return false;
        }
        $age = abs(($now ?? time()) - (float) trim($timestamp));
        if (!is_finite($age) || $age > $toleranceSeconds) {
            return false;
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false || $key === '') {
            return false;
        }
        $expected = 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
        foreach (explode(' ', $signature) as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
