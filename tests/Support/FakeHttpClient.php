<?php

declare(strict_types=1);

namespace SendNF\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Cliente PSR-18 de mentira: grava cada pedido e devolve as respostas da fila (ou chama a função dada).
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|\Throwable> */
    private array $queue;

    /** @param ResponseInterface|\Throwable ...$responses */
    public function __construct(ResponseInterface|\Throwable ...$responses)
    {
        $this->queue = array_values($responses);
    }

    /**
     * @param array<mixed>|null $json
     * @param array<string, string> $headers
     */
    public static function json(int $status, ?array $json, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('FakeHttpClient: pedido sem resposta preparada: ' . $request->getMethod() . ' ' . $request->getUri());
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public function last(): RequestInterface
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('FakeHttpClient: nenhum pedido feito.');
        }

        return $last;
    }

    /** Corpo do último pedido decodificado (null sem corpo). */
    public function lastBody(): mixed
    {
        $text = (string) $this->last()->getBody();

        return $text === '' ? null : json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }
}
