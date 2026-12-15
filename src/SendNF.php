<?php

declare(strict_types=1);

namespace SendNF;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SendNF\Internal\Transport;
use SendNF\Resource\Branding;
use SendNF\Resource\Companies;
use SendNF\Resource\Documents;
use SendNF\Resource\GoLive;
use SendNF\Resource\Nfce;
use SendNF\Resource\Nfe;
use SendNF\Resource\NfeAbi;
use SendNF\Resource\Nfse;
use SendNF\Resource\ServiceCodes;
use SendNF\Resource\Usage;
use SendNF\Resource\Webhooks;

/**
 * Cliente da API do SendNF.
 *
 * ```php
 * $sendnf = new SendNF\SendNF(getenv('SENDNF_API_KEY'));
 * $nota = $sendnf->nfse()->create($pedido, idempotencyKey: 'pedido-1042', wait: 25);
 * ```
 *
 * Erros da API viram {@see SendNFException}. As respostas JSON voltam como arrays associativos, com os formatos
 * descritos em {@see Types}.
 *
 * @phpstan-import-type Me from Types
 */
final class SendNF
{
    public const DEFAULT_BASE_URL = 'https://api.sendnf.com';

    private readonly Transport $transport;

    /** @var array<class-string<Resource\Resource>, Resource\Resource> */
    private array $resources = [];

    /**
     * @param string $apiKey Chave de API (`nt_test_...` ou `nt_live_...`). Guarde numa variável de ambiente.
     * @param string $baseUrl Endereço da API.
     * @param float $timeout Tempo máximo de cada requisição, em segundos (só no cliente HTTP padrão, o Guzzle).
     * @param ClientInterface|null $httpClient Cliente PSR-18 próprio (proxy, retentativas, testes). Padrão: Guzzle.
     * @param RequestFactoryInterface|null $requestFactory Fábrica PSR-17 de pedidos. Padrão: guzzlehttp/psr7.
     * @param StreamFactoryInterface|null $streamFactory Fábrica PSR-17 de corpos. Padrão: guzzlehttp/psr7.
     *
     * @throws \InvalidArgumentException se a chave não começa com nt_test_ ou nt_live_
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = 40.0,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        if (!str_starts_with($apiKey, 'nt_test_') && !str_starts_with($apiKey, 'nt_live_')) {
            throw new \InvalidArgumentException('Chave de API do SendNF inválida (começa com nt_test_ ou nt_live_).');
        }
        $factory = new HttpFactory();
        $this->transport = new Transport(
            $apiKey,
            rtrim($baseUrl, '/'),
            $httpClient ?? new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => min($timeout, 10.0)]),
            $requestFactory ?? $factory,
            $streamFactory ?? $factory,
        );
    }

    /**
     * var_dump/print_r sem a chave de API.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['apiKey' => substr($this->apiKey, 0, 8) . '…', 'mode' => $this->mode()];
    }

    /**
     * Modo da chave: `test` (homologação, `nt_test_`) ou `live` (produção, `nt_live_`).
     *
     * @return 'test'|'live'
     */
    public function mode(): string
    {
        return str_starts_with($this->apiKey, 'nt_live_') ? 'live' : 'test';
    }

    /**
     * Conta, modo da chave e, numa chave restrita a uma empresa, o `company_id` dela.
     *
     * @return Me
     */
    public function me(): array
    {
        return $this->transport->json('GET', '/v1/me');
    }

    /**
     * Chamada a qualquer rota da API (as que o cliente ainda não embrulha: exportações, lotes, notas agendadas...),
     * com a mesma autenticação e os mesmos erros. Devolve o JSON da resposta (null em 204).
     *
     * ```php
     * $agendadas = $sendnf->request('GET', '/v1/recurring-invoices');
     * ```
     *
     * @param 'GET'|'POST'|'PUT'|'PATCH'|'DELETE'|string $method
     * @param array<mixed>|object|null $body Corpo JSON (array associativo, objeto ou JsonSerializable).
     * @param array<string, scalar|null> $query Parâmetros de query; os nulos ficam de fora.
     *
     * @throws SendNFException
     */
    public function request(string $method, string $path, array|object|null $body = null, array $query = [], ?string $idempotencyKey = null): mixed
    {
        return $this->transport->json($method, $path, $body, $query, $idempotencyKey);
    }

    /** NFS-e (Sistema Nacional e prefeituras). */
    public function nfse(): Nfse
    {
        return $this->resource(Nfse::class);
    }

    /** NFC-e (modelo 65). */
    public function nfce(): Nfce
    {
        return $this->resource(Nfce::class);
    }

    /** NF-e modelo 55 (venda de mercadoria, entrada, devolução) e carta de correção. */
    public function nfe(): Nfe
    {
        return $this->resource(Nfe::class);
    }

    /** NF-e ABI (modelo 77): venda de imóvel. Só contas liberadas. */
    public function nfeabi(): NfeAbi
    {
        return $this->resource(NfeAbi::class);
    }

    /** Notas emitidas: consulta, PDF e XML, cancelamento, substituição, reenvio. */
    public function documents(): Documents
    {
        return $this->resource(Documents::class);
    }

    /** Empresas emissoras. */
    public function companies(): Companies
    {
        return $this->resource(Companies::class);
    }

    /** Passar para produção: estado de cada empresa. */
    public function goLive(): GoLive
    {
        return $this->resource(GoLive::class);
    }

    /** Endpoints de webhook e entregas. */
    public function webhooks(): Webhooks
    {
        return $this->resource(Webhooks::class);
    }

    /** Whitelabel: marca, domínio de envio e origens do iframe. */
    public function branding(): Branding
    {
        return $this->resource(Branding::class);
    }

    /** Uso do plano, total e por empresa. */
    public function usage(): Usage
    {
        return $this->resource(Usage::class);
    }

    /** Busca de códigos de serviço da NFS-e. */
    public function serviceCodes(): ServiceCodes
    {
        return $this->resource(ServiceCodes::class);
    }

    /**
     * @template T of Resource\Resource
     * @param class-string<T> $class
     * @return T
     */
    private function resource(string $class): Resource\Resource
    {
        $resource = $this->resources[$class] ??= new $class($this->transport);
        assert($resource instanceof $class);

        return $resource;
    }
}
