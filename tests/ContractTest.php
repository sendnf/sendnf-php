<?php

declare(strict_types=1);

namespace SendNF\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SendNF\Resource\Resource;
use SendNF\SendNF;
use SendNF\Tests\Support\FakeHttpClient;
use SendNF\Tests\Support\OpenApi;
use SendNF\Tests\Support\Shape;

/**
 * Contrato do cliente PHP com o OpenAPI da API (gerado de apps/site/src/content/api-reference.ts, servido em
 * https://sendnf.com/openapi.json), como o packages/sdk/src/contract.test.ts do SDK TypeScript.
 *
 * 1. Rotas: cada método chama o método HTTP e o caminho de uma operação (por operationId), só com query e headers
 *    declarados nela, manda o corpo de exemplo do pedido e devolve a resposta de exemplo.
 * 2. Cobertura: todo método público do cliente (por reflexão) está na tabela; toda operação pública (chave de API ou
 *    sem login; as de sessão do painel ficam de fora) está no cliente ou em FORA_DO_SDK, com o motivo.
 * 3. Shapes: a resposta de exemplo cabe no `@return` do método (src/Types.php).
 *
 * O OpenAPI vem de SENDNF_OPENAPI ou de `bun scripts/openapi-json.ts` (tests/Support/OpenApi.php); sem ele o teste falha.
 */
final class ContractTest extends TestCase
{
    private const ID = '0192f1c5-0a11-7e42-8b6d-1c9e4f2a7b30';

    /** Métodos do cliente sem operação no OpenAPI público, com o motivo. */
    private const SDK_SEM_OPENAPI = [
        'nfeabi.preview' => 'NF-e ABI desligada por padrão (só contas liberadas); fica fora da referência pública até haver nota autorizada (docs/nfe-abi.md)',
        'nfeabi.create' => 'idem nfeabi.preview',
        'request' => 'chamada genérica para qualquer rota da API (escape para o que o cliente ainda não embrulha)',
        'mode' => 'local: o modo sai do prefixo da chave, sem chamar a API',
    ];

    /** Operações públicas (chave ou sem login) que o cliente não embrulha, com o motivo (as mesmas do SDK TypeScript). */
    private const FORA_DO_SDK = [
        'create-companies-batch' => 'cadastro em lote: raro em integração; request()',
        'delete-certificate' => 'remoção do A1: ação de painel; request()',
        'list-proxy-certificates' => 'certificado de procurador (escritório contábil): request()',
        'upload-proxy-certificate' => 'idem',
        'link-proxy-certificate' => 'idem',
        'unlink-proxy-certificate' => 'idem',
        'renew-proxy-certificate' => 'idem',
        'delete-proxy-certificate' => 'idem',
        'list-service-settings' => 'configuração de serviço por empresa: request()',
        'save-service-setting' => 'idem',
        'delete-service-setting' => 'idem',
        'list-fiscal-situations' => 'perfil fiscal por situação: a empresa confirma uma vez, quando a NF-e para com 422 fiscal_situation_unconfirmed (painel ou request())',
        'confirm-fiscal-situation' => 'idem',
        'get-ibs-cbs-codes' => 'NBS e cClassTrib sugeridas pelo Anexo VIII: a empresa confirma uma vez por código de serviço (painel ou request())',
        'list-ibs-cbs-confirmations' => 'idem',
        'confirm-ibs-cbs-code' => 'idem',
        'read-invoice' => 'leitura de XML avulso: request()',
        'lookup-cep' => 'consulta auxiliar do painel: request()',
        'lookup-taker' => 'idem',
        'lookup-cities' => 'idem',
        'lookup-city' => 'idem',
        'document-file-pdf' => 'link assinado, abre sem chave (urls.pdf_public da nota)',
        'document-file-xml' => 'link assinado, abre sem chave (urls.xml_public da nota)',
        'create-export' => 'exportação de XML/PDF em lote: request()',
        'revoke-export-links' => 'idem',
        'export-accesses' => 'idem',
        'list-exports' => 'idem',
        'get-export' => 'idem',
        'download-export' => 'idem',
        'export-file' => 'link assinado da exportação, abre sem chave',
        'batch-template' => 'emissão por planilha (CSV/XLSX), feita no painel: request()',
        'batch-preview' => 'idem',
        'create-batch' => 'idem',
        'list-batches' => 'idem',
        'get-batch' => 'idem',
        'get-batch-rows' => 'idem',
        'release-batch' => 'idem',
        'get-batch-return' => 'idem',
        'document-archive' => 'tirar nota recusada da lista: ação de painel; request()',
        'document-interrupt' => 'idem',
        'document-draft' => 'rascunho para reemitir no painel: request()',
        'list-approvals' => 'aprovação humana: o aprovador decide no painel ou pelo link; request()',
        'get-approval' => 'idem',
        'approval-preview-pdf' => 'idem',
        'approve-approval' => 'idem',
        'reject-approval' => 'idem',
        'list-approvers' => 'idem',
        'get-company-approval' => 'idem',
        'replace-branding' => 'branding()->update (PATCH) cobre; PUT troca tudo: request()',
        'create-share-link' => 'link para o contador: request()',
        'list-share-links' => 'idem',
        'revoke-share-link' => 'idem',
        'share-link-accesses' => 'idem',
        'service-code' => 'consulta auxiliar (serviceCodes()->search acha o código): request()',
        'nbs' => 'idem',
        'guides' => 'guias do que fazer quando falta um dado: vêm junto do problema (problem.guide)',
        'guide' => 'idem',
        'plans' => 'planos: consulta do site, não de integração',
        'city-coverage' => 'cobertura por cidade: consulta do site; request()',
        'validate-dps' => 'validador público do XML da DPS: request()',
        'create-recurring-invoice' => 'nota agendada: request()',
        'list-recurring-invoices' => 'idem',
        'get-recurring-invoice' => 'idem',
        'pause-recurring-invoice' => 'idem',
        'resume-recurring-invoice' => 'idem',
        'cancel-recurring-invoice' => 'idem',
    ];

    /**
     * Método do cliente => [operationId, chamada com o corpo de exemplo, a resposta é crua (PDF, XML, CSV, outro recorte)].
     *
     * @return list<array{0: string, 1: string, 2: \Closure(SendNF, mixed): mixed, 3: bool}>
     */
    private static function entries(): array
    {
        $id = self::ID;

        return [
            ['me', 'me', static fn (SendNF $s) => $s->me(), false],
            ['nfse.preview', 'preview-nfse', static fn (SendNF $s, $b) => $s->nfse()->preview($b), false],
            ['nfse.create', 'issue-nfse', static fn (SendNF $s, $b) => $s->nfse()->create($b, idempotencyKey: 'pedido-1042', wait: 25), false],
            ['nfce.preview', 'preview-nfce', static fn (SendNF $s, $b) => $s->nfce()->preview($b), false],
            ['nfce.create', 'issue-nfce', static fn (SendNF $s, $b) => $s->nfce()->create($b, idempotencyKey: 'venda-77', wait: 25), false],
            ['nfe.preview', 'preview-nfe', static fn (SendNF $s, $b) => $s->nfe()->preview($b), false],
            ['nfe.create', 'issue-nfe', static fn (SendNF $s, $b) => $s->nfe()->create($b, idempotencyKey: 'pedido-5501', wait: 25), false],
            ['nfe.correct', 'correct-nfe', static fn (SendNF $s, $b) => $s->nfe()->correct($id, $b), false],
            ['documents.list', 'list-documents', static fn (SendNF $s) => $s->documents()->list(['company_id' => $id, 'company_external_id' => 'lojista-8812', 'status' => 'authorized', 'kind' => 'nfse', 'reference' => 'pedido-1042', 'created_from' => '2026-10-01', 'created_to' => '2026-11-01', 'limit' => 20, 'offset' => 0]), false],
            ['documents.get', 'get-document', static fn (SendNF $s) => $s->documents()->get($id), false],
            ['documents.events', 'document-events', static fn (SendNF $s) => $s->documents()->events($id), false],
            ['documents.cancel', 'document-cancel', static fn (SendNF $s, $b) => $s->documents()->cancel($id, $b), false],
            ['documents.substitution', 'document-substitution', static fn (SendNF $s) => $s->documents()->substitution($id), false],
            ['documents.substitute', 'document-substitute', static fn (SendNF $s, $b) => $s->documents()->substitute($id, $b, idempotencyKey: 'troca-1042', wait: 25), false],
            ['documents.retry', 'document-retry', static fn (SendNF $s) => $s->documents()->retry($id), false],
            ['documents.pdf', 'document-pdf', static fn (SendNF $s) => $s->documents()->pdf($id), true],
            ['documents.xml', 'document-xml', static fn (SendNF $s) => $s->documents()->xml($id), true],
            ['documents.cancellationXml', 'cancellation-xml', static fn (SendNF $s) => $s->documents()->cancellationXml($id), true],
            ['companies.lookup', 'lookup-cnpj', static fn (SendNF $s) => $s->companies()->lookup('11222333000181'), false],
            ['companies.create', 'create-company', static fn (SendNF $s, $b) => $s->companies()->create($b), false],
            ['companies.list', 'list-companies', static fn (SendNF $s) => $s->companies()->list(['external_id' => 'lojista-8812', 'include' => 'readiness']), false],
            ['companies.get', 'get-company', static fn (SendNF $s) => $s->companies()->get($id), false],
            ['companies.getByExternalId', 'company-by-external-id', static fn (SendNF $s) => $s->companies()->getByExternalId('lojista-8812'), false],
            ['companies.update', 'update-company', static fn (SendNF $s, $b) => $s->companies()->update($id, $b), false],
            ['companies.uploadCertificate', 'upload-certificate', static fn (SendNF $s, $b) => $s->companies()->uploadCertificate($id, $b), false],
            ['companies.readiness', 'company-readiness', static fn (SendNF $s) => $s->companies()->readiness($id), false],
            ['companies.takers', 'company-takers', static fn (SendNF $s) => $s->companies()->takers($id, ['q' => 'maria', 'limit' => 10]), false],
            ['companies.saveTakers', 'save-company-takers', static fn (SendNF $s, $b) => $s->companies()->saveTakers($id, $b), false],
            ['companies.deleteTaker', 'delete-company-taker', static fn (SendNF $s) => $s->companies()->deleteTaker($id, '52998224725'), false],
            ['companies.importInvoice', 'import-invoice', static fn (SendNF $s, $b) => $s->companies()->importInvoice($b), false],
            ['companies.importInvoice', 'import-invoice-company', static fn (SendNF $s, $b) => $s->companies()->importInvoice($b, $id), false],
            ['companies.createOnboardingLink', 'create-onboarding-link', static fn (SendNF $s, $b) => $s->companies()->createOnboardingLink($id, $b), false],
            ['goLive.status', 'go-live-status', static fn (SendNF $s) => $s->goLive()->status(), false],
            ['webhooks.list', 'list-webhooks', static fn (SendNF $s) => $s->webhooks()->list(), false],
            ['webhooks.create', 'create-webhook', static fn (SendNF $s, $b) => $s->webhooks()->create($b), false],
            ['webhooks.remove', 'delete-webhook', static fn (SendNF $s) => $s->webhooks()->remove($id), true],
            ['webhooks.deliveries', 'webhook-deliveries', static fn (SendNF $s) => $s->webhooks()->deliveries($id), false],
            ['webhooks.redeliver', 'redeliver-webhook', static fn (SendNF $s) => $s->webhooks()->redeliver($id), false],
            ['webhooks.test', 'test-webhook', static fn (SendNF $s) => $s->webhooks()->test(), false],
            ['branding.get', 'get-branding', static fn (SendNF $s) => $s->branding()->get(), false],
            ['branding.update', 'update-branding', static fn (SendNF $s, $b) => $s->branding()->update($b), false],
            ['branding.setupDomain', 'setup-domain', static fn (SendNF $s, $b) => $s->branding()->setupDomain($b['domain']), false],
            ['branding.verifyDomain', 'verify-domain', static fn (SendNF $s) => $s->branding()->verifyDomain(), false],
            ['branding.removeDomain', 'remove-domain', static fn (SendNF $s) => $s->branding()->removeDomain(), false],
            ['usage.current', 'usage', static fn (SendNF $s) => $s->usage()->current(), false],
            // byCompany: o exemplo de /v1/usage é o do mês (UsageSummary), não o relatório por empresa
            ['usage.byCompany', 'usage', static fn (SendNF $s) => $s->usage()->byCompany(['from' => '2026-10', 'to' => '2026-11']), true],
            ['usage.csv', 'usage-csv', static fn (SendNF $s) => $s->usage()->csv(['from' => '2026-10', 'to' => '2026-11']), true],
            ['serviceCodes.search', 'service-codes-search', static fn (SendNF $s) => $s->serviceCodes()->search('consultoria', limit: 10), false],
        ];
    }

    /** @return iterable<string, array{string, string, \Closure(SendNF, mixed): mixed, bool}> */
    public static function contract(): iterable
    {
        foreach (self::entries() as $entry) {
            yield "{$entry[0]} chama {$entry[1]}" => $entry;
        }
    }

    public function testTodoMetodoEstaNoContratoETodaOperacaoPublicaNoClienteOuForaDoSdk(): void
    {
        $methods = self::clientMethods();
        $inTable = array_column(self::entries(), 0);
        $covered = array_unique([...$inTable, ...array_keys(self::SDK_SEM_OPENAPI)]);
        self::assertSame(['metodos_sem_contrato' => []], ['metodos_sem_contrato' => array_values(array_diff($methods, $covered))]);
        self::assertSame(['contrato_sem_metodo' => []], ['contrato_sem_metodo' => array_values(array_diff($covered, $methods))]);

        $inClient = array_column(self::entries(), 1);
        $public = array_values(array_filter(array_keys(OpenApi::operations()), static fn (string $id): bool => !OpenApi::isPanel($id)));
        $undecided = array_values(array_filter($public, static fn (string $id): bool => !in_array($id, $inClient, true) && !array_key_exists($id, self::FORA_DO_SDK)));
        self::assertSame(['operacoes_sem_decisao' => []], ['operacoes_sem_decisao' => $undecided]);

        $stale = array_values(array_filter(array_keys(self::FORA_DO_SDK), static fn (string $id): bool => !array_key_exists($id, OpenApi::operations()) || in_array($id, $inClient, true) || OpenApi::isPanel($id)));
        self::assertSame(['fora_do_sdk_sem_motivo' => []], ['fora_do_sdk_sem_motivo' => $stale]);

        $panel = array_values(array_filter($inClient, static fn (string $id): bool => OpenApi::isPanel($id)));
        self::assertSame(['metodo_com_sessao_do_painel' => []], ['metodo_com_sessao_do_painel' => $panel]);
    }

    /** @param \Closure(SendNF, mixed): mixed $call */
    #[DataProvider('contract')]
    public function testMetodoChamaAOperacao(string $method, string $operationId, \Closure $call, bool $rawResponse): void
    {
        $operation = OpenApi::operation($operationId);
        $response = OpenApi::response($operationId);
        $json = str_contains($response['type'], 'json');
        $http = new FakeHttpClient(match (true) {
            $response['status'] === 204 || $response['type'] === '' => new Response($response['status']),
            !$json => new Response($response['status'], ['Content-Type' => $response['type']], 'conteúdo'),
            default => new Response($response['status'], ['Content-Type' => 'application/json'], json_encode($response['example'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        });
        $sendnf = new SendNF('nt_test_contrato', 'https://api.sendnf.test', httpClient: $http);
        $body = OpenApi::requestExample($operationId);

        $result = $call($sendnf, $body);

        self::assertCount(1, $http->requests);
        $request = $http->last();
        $pattern = '#^' . preg_replace('/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote($operation['path'], '#')) . '$#';
        self::assertSame(['metodo' => $operation['method'], 'caminho' => true], ['metodo' => $request->getMethod(), 'caminho' => preg_match($pattern, $request->getUri()->getPath()) === 1], (string) $request->getUri());

        $declared = OpenApi::declaredParams($operationId);
        parse_str($request->getUri()->getQuery(), $query);
        $undeclaredQuery = array_values(array_filter(array_keys($query), static fn ($name): bool => !in_array('query:' . strtolower((string) $name), $declared, true)));
        self::assertSame(['query_nao_declarada' => []], ['query_nao_declarada' => $undeclaredQuery]);
        $generic = ['authorization', 'accept', 'content-type', 'content-length', 'user-agent', 'host'];
        $undeclaredHeaders = array_values(array_filter(array_keys($request->getHeaders()), static fn (string $name): bool => !in_array(strtolower($name), $generic, true) && !in_array('header:' . strtolower($name), $declared, true)));
        self::assertSame(['header_nao_declarado' => []], ['header_nao_declarado' => $undeclaredHeaders]);
        self::assertSame('Bearer nt_test_contrato', $request->getHeaderLine('Authorization'));

        if (OpenApi::hasJsonBody($operationId)) {
            self::assertSame($body, $http->lastBody(), 'o corpo enviado é o exemplo do OpenAPI');
        }
        if ($json && !$rawResponse) {
            self::assertSame($response['example'], $result, 'devolve a resposta de exemplo');
            $type = Shape::returnType(self::reflect($method));
            self::assertSame([], Shape::check($response['example'], $type), "a resposta de exemplo de {$operationId} cabe no @return de {$method}");
        }
    }

    /**
     * Métodos públicos do cliente: os dos grupos (nfse.create) e os da classe (me, request), por reflexão.
     *
     * @return list<string>
     */
    private static function clientMethods(): array
    {
        $out = [];
        foreach ((new \ReflectionClass(SendNF::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor() || $method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue; // __debugInfo e outros mágicos não são operações
            }
            $group = self::groupClass($method);
            if ($group === null) {
                $out[] = $method->getName();
                continue;
            }
            foreach ($group->getMethods(\ReflectionMethod::IS_PUBLIC) as $inner) {
                if (!$inner->isConstructor() && !$inner->isStatic() && !str_starts_with($inner->getName(), '__')) {
                    $out[] = $method->getName() . '.' . $inner->getName();
                }
            }
        }
        sort($out);

        return $out;
    }

    /** @return \ReflectionClass<Resource>|null */
    private static function groupClass(\ReflectionMethod $method): ?\ReflectionClass
    {
        $type = $method->getReturnType();
        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin() || !is_subclass_of($type->getName(), Resource::class)) {
            return null;
        }

        return new \ReflectionClass($type->getName());
    }

    private static function reflect(string $method): \ReflectionMethod
    {
        if (!str_contains($method, '.')) {
            return new \ReflectionMethod(SendNF::class, $method);
        }
        [$group, $name] = explode('.', $method, 2);
        $class = self::groupClass(new \ReflectionMethod(SendNF::class, $group));
        self::assertNotNull($class, "{$group} não é um grupo do cliente");

        return $class->getMethod($name);
    }
}
