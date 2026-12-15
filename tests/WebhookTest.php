<?php

declare(strict_types=1);

namespace SendNF\Tests;

use PHPUnit\Framework\TestCase;
use SendNF\Webhook;

final class WebhookTest extends TestCase
{
    private const KEY = 'chave-de-teste-do-webhook-32-bytes!';
    private const ID = 'msg_2Lk9qT0001';
    private const BODY = '{"type":"document.authorized","data":{"reference":"pedido-1042"}}';

    private static function secret(): string
    {
        return 'whsec_' . base64_encode(self::KEY);
    }

    /** Assinatura calculada aqui, pela regra do Standard Webhooks, sem passar pelo código do pacote. */
    private static function sign(string $timestamp, string $body = self::BODY, string $key = self::KEY): string
    {
        return 'v1,' . base64_encode(hash_hmac('sha256', self::ID . '.' . $timestamp . '.' . $body, $key, true));
    }

    public function testAceitaAssinaturaCerta(): void
    {
        $now = time();
        self::assertTrue(Webhook::verify(self::secret(), self::ID, (string) $now, self::sign((string) $now), self::BODY));
    }

    public function testAceitaSegredoSemPrefixo(): void
    {
        $now = 1_800_000_000;
        self::assertTrue(Webhook::verify(base64_encode(self::KEY), self::ID, (string) $now, self::sign((string) $now), self::BODY, now: $now));
    }

    public function testAceitaQualquerUmaDasAssinaturasSeparadasPorEspaco(): void
    {
        $now = 1_800_000_000;
        $signature = self::sign((string) $now, self::BODY, 'segredo-antigo') . ' ' . self::sign((string) $now);
        self::assertTrue(Webhook::verify(self::secret(), self::ID, (string) $now, $signature, self::BODY, now: $now));
    }

    public function testRecusaCorpoAlterado(): void
    {
        $now = 1_800_000_000;
        self::assertFalse(Webhook::verify(self::secret(), self::ID, (string) $now, self::sign((string) $now), str_replace('1042', '1043', self::BODY), now: $now));
    }

    public function testRecusaOutroSegredoOutroIdOuOutraVersao(): void
    {
        $now = 1_800_000_000;
        $ts = (string) $now;
        self::assertFalse(Webhook::verify('whsec_' . base64_encode('outra-chave'), self::ID, $ts, self::sign($ts), self::BODY, now: $now));
        self::assertFalse(Webhook::verify(self::secret(), 'msg_outro', $ts, self::sign($ts), self::BODY, now: $now));
        self::assertFalse(Webhook::verify(self::secret(), self::ID, $ts, str_replace('v1,', 'v2,', self::sign($ts)), self::BODY, now: $now));
        self::assertFalse(Webhook::verify(self::secret(), self::ID, $ts, '', self::BODY, now: $now));
        self::assertFalse(Webhook::verify('whsec_###', self::ID, $ts, self::sign($ts), self::BODY, now: $now));
    }

    public function testRecusaForaDaTolerancia(): void
    {
        $now = 1_800_000_000;
        $old = (string) ($now - 301);
        $future = (string) ($now + 301);
        self::assertFalse(Webhook::verify(self::secret(), self::ID, $old, self::sign($old), self::BODY, now: $now));
        self::assertFalse(Webhook::verify(self::secret(), self::ID, $future, self::sign($future), self::BODY, now: $now));
        self::assertTrue(Webhook::verify(self::secret(), self::ID, $old, self::sign($old), self::BODY, toleranceSeconds: 600, now: $now));
        $edge = (string) ($now - 300);
        self::assertTrue(Webhook::verify(self::secret(), self::ID, $edge, self::sign($edge), self::BODY, now: $now));
    }

    public function testRecusaTimestampInvalido(): void
    {
        self::assertFalse(Webhook::verify(self::secret(), self::ID, 'ontem', self::sign('ontem'), self::BODY));
        self::assertFalse(Webhook::verify(self::secret(), self::ID, '', self::sign(''), self::BODY));
    }

    /** Vetor oficial do Standard Webhooks (o mesmo que o verifyWebhook do SDK TypeScript aceita). */
    public function testVetorOficialDoStandardWebhooks(): void
    {
        self::assertTrue(Webhook::verify(
            'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
            'msg_p5jXN8AQM9LWM0D4loKWxJek',
            '1614265330',
            'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=',
            '{"test": 2432232314}',
            now: 1_614_265_330,
        ));
    }
}
