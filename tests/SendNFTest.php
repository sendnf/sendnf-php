<?php

declare(strict_types=1);

namespace SendNF\Tests;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use SendNF\SendNF;
use SendNF\SendNFException;
use SendNF\Tests\Support\FakeHttpClient;

final class SendNFTest extends TestCase
{
    private const ID = '0192f1c5-0a11-7e42-8b6d-1c9e4f2a7b30';

    private static function client(FakeHttpClient $http, string $key = 'nt_test_abc'): SendNF
    {
        return new SendNF($key, 'https://api.sendnf.test/', httpClient: $http);
    }

    public function testRecusaChaveQueNaoEDoSendNF(): void
    {
        foreach (['', 'sk_live_123', 'nt_', 'nt_prod_123', 'NT_TEST_x'] as $key) {
            try {
                new SendNF($key);
                self::fail("aceitou a chave '{$key}'");
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('nt_test_ ou nt_live_', $error->getMessage());
            }
        }
    }

    public function testModoPeloPrefixoDaChave(): void
    {
        self::assertSame('test', (new SendNF('nt_test_abc'))->mode());
        self::assertSame('live', (new SendNF('nt_live_abc'))->mode());
    }

    public function testHeadersDeAutenticacaoEJson(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(200, ['account_id' => 'a', 'mode' => 'test', 'role' => 'admin', 'company_id' => null]));
        $me = self::client($http)->me();

        self::assertSame('test', $me['mode']);
        $request = $http->last();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.sendnf.test/v1/me', (string) $request->getUri());
        self::assertSame('Bearer nt_test_abc', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertFalse($request->hasHeader('Content-Type'), 'sem corpo, sem Content-Type');
        self::assertFalse($request->hasHeader('Idempotency-Key'));
        self::assertSame('', (string) $request->getBody());
    }

    public function testEmissaoComIdempotenciaEWait(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(201, ['id' => self::ID, 'status' => 'authorized']));
        $input = [
            'company_id' => self::ID,
            'reference' => 'pedido-1042',
            'taker' => ['document' => '529.982.247-25', 'name' => 'Maria Silva', 'email' => 'maria@exemplo.com'],
            'items' => [['description' => 'Consultoria', 'unit_amount' => 50000]],
        ];
        $nota = self::client($http)->nfse()->create($input, idempotencyKey: 'pedido-1042', wait: 25);

        self::assertSame('authorized', $nota['status']);
        $request = $http->last();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v1/nfse', $request->getUri()->getPath());
        self::assertSame('wait=25', $request->getUri()->getQuery());
        self::assertSame('pedido-1042', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame($input, $http->lastBody());
        self::assertStringContainsString('"Maria Silva"', (string) $request->getBody(), 'UTF-8 e barras sem escape');
    }

    public function testEmissaoSemWaitNemIdempotencia(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(201, ['id' => self::ID, 'status' => 'pending']));
        self::client($http)->nfce()->create(['company_id' => self::ID, 'items' => []]);

        self::assertSame('', $http->last()->getUri()->getQuery());
        self::assertFalse($http->last()->hasHeader('Idempotency-Key'));
    }

    public function testCorpoVazioVaiComoObjeto(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(201, ['id' => 'l']));
        self::client($http)->companies()->createOnboardingLink(self::ID);

        self::assertSame('{}', (string) $http->last()->getBody());
    }

    public function testCaminhoCodificadoEQuerySemNulos(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(200, ['id' => 'x']), FakeHttpClient::json(200, ['data' => [], 'total' => 0, 'limit' => 20, 'offset' => 0]));
        $sendnf = self::client($http);
        $sendnf->companies()->getByExternalId('loja 8812/sp');
        self::assertSame('/v1/companies/by-external-id/loja%208812%2Fsp', $http->last()->getUri()->getPath());

        $sendnf->request('GET', '/v1/documents', null, ['status' => 'authorized', 'company_id' => null, 'limit' => 20, 'archived' => false]);
        self::assertSame('status=authorized&limit=20&archived=false', $http->last()->getUri()->getQuery());
    }

    public function testRequestGenerico(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(201, ['id' => 'r1']));
        $result = self::client($http)->request('post', '/v1/recurring-invoices', ['company_id' => self::ID], [], 'agenda-1');

        self::assertSame(['id' => 'r1'], $result);
        self::assertSame('POST', $http->last()->getMethod());
        self::assertSame('agenda-1', $http->last()->getHeaderLine('Idempotency-Key'));
    }

    public function testErroDaApiViraExcecao(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(400, ['error' => ['code' => 'invalid_request', 'message' => 'CPF inválido', 'field' => 'taker.document']]));
        try {
            self::client($http)->nfse()->preview(['company_id' => self::ID]);
            self::fail('não lançou');
        } catch (SendNFException $error) {
            self::assertSame(400, $error->status);
            self::assertSame(400, $error->getCode());
            self::assertSame('invalid_request', $error->errorCode);
            self::assertSame('invalid_request', $error->getErrorCode());
            self::assertSame('CPF inválido', $error->getMessage());
            self::assertSame('taker.document', $error->field);
        }
    }

    public function testErroSemCorpoJson(): void
    {
        $http = new FakeHttpClient(new Response(502, ['Content-Type' => 'text/html'], '<html>Bad gateway</html>'));
        try {
            self::client($http)->documents()->get(self::ID);
            self::fail('não lançou');
        } catch (SendNFException $error) {
            self::assertSame(502, $error->status);
            self::assertSame('http_error', $error->errorCode);
            self::assertSame('HTTP 502', $error->getMessage());
            self::assertNull($error->field);
        }
    }

    public function testFalhaDeRedeViraExcecaoComStatusZero(): void
    {
        $network = new class ('timeout', new Request('GET', 'https://api.sendnf.test/v1/me')) extends \RuntimeException implements NetworkExceptionInterface {
            public function __construct(string $message, private readonly RequestInterface $request)
            {
                parent::__construct($message);
            }

            public function getRequest(): RequestInterface
            {
                return $this->request;
            }
        };
        try {
            self::client(new FakeHttpClient($network))->me();
            self::fail('não lançou');
        } catch (SendNFException $error) {
            self::assertSame(0, $error->status);
            self::assertSame('network_error', $error->errorCode);
            self::assertSame($network, $error->getPrevious());
        }
    }

    public function testRespostaQueNaoEJson(): void
    {
        $http = new FakeHttpClient(new Response(200, [], 'ok'));
        $this->expectException(SendNFException::class);
        $this->expectExceptionMessage('não é JSON');
        self::client($http)->me();
    }

    public function testPdfEXmlVoltamCrus(): void
    {
        $pdf = "%PDF-1.4\n\x00\xff\xfe binário";
        $http = new FakeHttpClient(
            new Response(200, ['Content-Type' => 'application/pdf'], $pdf),
            new Response(200, ['Content-Type' => 'application/xml'], '<NFSe/>'),
            new Response(200, ['Content-Type' => 'application/xml'], '<evento/>'),
            new Response(200, ['Content-Type' => 'text/csv'], "company_id;cnpj\n"),
        );
        $sendnf = self::client($http);

        self::assertSame($pdf, $sendnf->documents()->pdf(self::ID));
        self::assertSame('/v1/documents/' . self::ID . '/pdf', $http->last()->getUri()->getPath());
        self::assertSame('Bearer nt_test_abc', $http->last()->getHeaderLine('Authorization'));
        self::assertSame('<NFSe/>', $sendnf->documents()->xml(self::ID));
        self::assertSame('<evento/>', $sendnf->documents()->cancellationXml(self::ID));
        self::assertSame('/v1/documents/' . self::ID . '/cancellation.xml', $http->last()->getUri()->getPath());
        self::assertSame("company_id;cnpj\n", $sendnf->usage()->csv(['from' => '2026-10', 'to' => '2026-11']));
        self::assertSame('/v1/usage.csv', $http->last()->getUri()->getPath());
        self::assertSame('from=2026-10&to=2026-11', $http->last()->getUri()->getQuery());
    }

    public function testErroNoPdf(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(404, ['error' => ['code' => 'not_found', 'message' => 'Nota não encontrada']]));
        try {
            self::client($http)->documents()->pdf(self::ID);
            self::fail('não lançou');
        } catch (SendNFException $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->errorCode);
            self::assertSame('Nota não encontrada', $error->getMessage());
        }
    }

    public function testRemoverWebhookCom204(): void
    {
        $http = new FakeHttpClient(new Response(204));
        self::client($http)->webhooks()->remove('wh_1');

        self::assertSame('DELETE', $http->last()->getMethod());
        self::assertSame('/v1/webhooks/wh_1', $http->last()->getUri()->getPath());
    }

    public function testImportarNotaAceitaOXmlComoString(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(201, ['created' => true]), FakeHttpClient::json(200, ['created' => false]));
        $sendnf = self::client($http);
        $sendnf->companies()->importInvoice('<NFSe/>');
        self::assertSame('/v1/companies/import-invoice', $http->last()->getUri()->getPath());
        self::assertSame(['xml' => '<NFSe/>'], $http->lastBody());

        $sendnf->companies()->importInvoice(['xml_base64' => 'PE5GU2UvPg=='], self::ID);
        self::assertSame('/v1/companies/' . self::ID . '/import-invoice', $http->last()->getUri()->getPath());
        self::assertSame(['xml_base64' => 'PE5GU2UvPg=='], $http->lastBody());
    }

    public function testUsoPorEmpresaMandaGroupBy(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::json(200, ['object' => 'usage_report']));
        self::client($http)->usage()->byCompany(['from' => '2026-10-01', 'to' => '2026-11-01']);

        self::assertSame('group_by=company&from=2026-10-01&to=2026-11-01', $http->last()->getUri()->getQuery());
    }

    public function testChaveNaoApareceEmDumpNemEmTrace(): void
    {
        $key = 'nt_live_segredo123456789';
        $sendnf = new SendNF($key);
        self::assertStringNotContainsString($key, print_r($sendnf, true));
        ob_start();
        var_dump($sendnf->documents());
        self::assertStringNotContainsString($key, (string) ob_get_clean());
        if (PHP_VERSION_ID >= 80200) {
            try {
                new SendNF('xx_' . $key);
            } catch (\InvalidArgumentException $error) {
                self::assertStringNotContainsString($key, $error->getTraceAsString());
            }
        }
    }

    public function testGruposSaoReaproveitados(): void
    {
        $sendnf = new SendNF('nt_test_abc');
        self::assertSame($sendnf->documents(), $sendnf->documents());
    }
}
