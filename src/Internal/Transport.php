<?php

declare(strict_types=1);

namespace SendNF\Internal;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SendNF\SendNFException;

/**
 * Monta e envia os pedidos à API (autenticação, JSON, idempotência, erros). Uso interno do pacote: a interface pública
 * é {@see \SendNF\SendNF}.
 *
 * @internal
 */
final class Transport
{
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /** @return array<string, string> var_dump/print_r sem a chave de API */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl];
    }

    /**
     * Pedido com resposta JSON. Devolve o JSON como array associativo (null em 204 ou corpo vazio).
     *
     * @param array<mixed>|object|null $body
     * @param array<string, scalar|null> $query
     *
     * @throws SendNFException
     */
    public function json(string $method, string $path, array|object|null $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        $headers = ['Accept' => 'application/json'];
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        $response = $this->send($method, $path, $body, $query, $headers);
        $status = $response->getStatusCode();
        $text = (string) $response->getBody();
        if ($status >= 200 && $status < 300) {
            if ($status === 204 || trim($text) === '') {
                return null;
            }
            try {
                return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new SendNFException($status, 'invalid_response', 'A API respondeu algo que não é JSON: ' . self::excerpt($text), null, $error);
            }
        }
        throw self::error($status, $text);
    }

    /**
     * Pedido com resposta em arquivo (PDF, XML, CSV): devolve o conteúdo cru, como string.
     *
     * @param array<string, scalar|null> $query
     *
     * @throws SendNFException
     */
    public function raw(string $path, array $query = []): string
    {
        $response = $this->send('GET', $path, null, $query, ['Accept' => '*/*']);
        $status = $response->getStatusCode();
        $text = (string) $response->getBody();
        if ($status >= 200 && $status < 300) {
            return $text;
        }
        throw self::error($status, $text);
    }

    /**
     * @param array<mixed>|object|null $body
     * @param array<string, scalar|null> $query
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array|object|null $body, array $query, array $headers): ResponseInterface
    {
        $request = $this->requests->createRequest(strtoupper($method), $this->baseUrl . $path . self::queryString($query))
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('User-Agent', 'sendnf-php (PHP ' . PHP_VERSION . ')');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(self::encode($body)));
        }
        try {
            return $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $error) {
            throw new SendNFException(0, 'network_error', 'Sem resposta da API do SendNF: ' . $error->getMessage(), null, $error);
        }
    }

    /** @param array<mixed>|object $body */
    private static function encode(array|object $body): string
    {
        // Corpo vazio vai como objeto ({}), não como lista ([]): toda rota da API recebe um objeto JSON.
        if ($body === []) {
            return '{}';
        }
        try {
            return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException('Corpo do pedido não vira JSON: ' . $error->getMessage(), 0, $error);
        }
    }

    /**
     * Query string sem os valores nulos; booleanos como true/false (como o SDK TypeScript).
     *
     * @param array<string, scalar|null> $query
     */
    private static function queryString(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            $text = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            $pairs[] = rawurlencode($key) . '=' . rawurlencode($text);
        }

        return $pairs === [] ? '' : '?' . implode('&', $pairs);
    }

    private static function error(int $status, string $text): SendNFException
    {
        $error = null;
        try {
            $json = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($json) && is_array($json['error'] ?? null)) {
                $error = $json['error'];
            }
        } catch (\JsonException) {
            // corpo que não é JSON (proxy, página de erro): fica o HTTP
        }
        $code = is_string($error['code'] ?? null) && $error['code'] !== '' ? $error['code'] : 'http_error';
        $message = is_string($error['message'] ?? null) && $error['message'] !== '' ? $error['message'] : 'HTTP ' . $status;
        $field = is_string($error['field'] ?? null) ? $error['field'] : null;

        return new SendNFException($status, $code, $message, $field);
    }

    private static function excerpt(string $text): string
    {
        return strlen($text) > 200 ? substr($text, 0, 200) . '…' : $text;
    }
}
