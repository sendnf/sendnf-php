# sendnf/sendnf-php

Cliente PHP oficial da API do [SendNF](https://sendnf.com) para emitir **nota fiscal eletrônica** pelo seu ERP, PDV,
loja virtual ou sistema: **NFS-e** (Sistema Nacional e prefeituras), **NFC-e** e **NF-e** modelo 55. Cadastro da
empresa pelo CNPJ, pré-emissão (a nota é montada e validada no layout oficial sem transmitir), emissão, consulta, PDF e
XML, cancelamento, substituição, webhooks assinados e ambiente de teste.

- Documentação da API: https://sendnf.com/desenvolvedores/
- Referência rota por rota (OpenAPI): https://sendnf.com/desenvolvedores/api/ e https://sendnf.com/openapi.json
- SDK em TypeScript/JavaScript: [`@sendnf/sdk`](https://www.npmjs.com/package/@sendnf/sdk)

PHP 8.1 ou mais novo, com `ext-json`. HTTP pelo [Guzzle](https://docs.guzzlephp.org/) por padrão, ou por qualquer
cliente PSR-18 que você passar.

> **Quem define o imposto é a empresa e o contador dela.** Regime, código de serviço, alíquotas, CST/CSOSN e
> cClassTrib do IBS/CBS vêm do cadastro da empresa ou do pedido. O SendNF aplica esses dados, confere com a lei, as
> tabelas oficiais e a calculadora oficial da Receita, e barra a nota fora da regra com o motivo, antes de ir ao governo.

## Instalar

```bash
composer require sendnf/sendnf-php
```

## Autenticar com a chave de API

Crie a chave no painel (app.sendnf.com › Desenvolvedores) e guarde numa variável de ambiente, nunca no código nem no
repositório. Ela vai no header `Authorization: Bearer …` de cada chamada.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use SendNF\SendNF;

$sendnf = new SendNF(getenv('SENDNF_API_KEY'));

echo $sendnf->mode();  // "test" ou "live", pelo prefixo da chave
$me = $sendnf->me();   // ['account_id' => ..., 'mode' => ..., 'role' => ..., 'company_id' => ...]
```

| Parâmetro | Padrão | Para quê |
|---|---|---|
| `apiKey` | obrigatório | Começa com `nt_test_` ou `nt_live_`; outra coisa lança `InvalidArgumentException` na hora. |
| `baseUrl` | `https://api.sendnf.com` | Outro endereço da API. |
| `timeout` | `40.0` | Tempo máximo de cada requisição, em segundos (no Guzzle padrão). |
| `httpClient` | Guzzle | Um `Psr\Http\Client\ClientInterface` próprio (proxy, retentativas, testes). |
| `requestFactory`, `streamFactory` | `GuzzleHttp\Psr7\HttpFactory` | Fábricas PSR-17, se o seu cliente PSR-18 pedir outras. |

```php
$sendnf = new SendNF(getenv('SENDNF_API_KEY'), timeout: 60);
```

Uma chave pode ser restrita a uma empresa no painel: ela só enxerga e emite por essa empresa.

As respostas voltam como **arrays associativos**, com o formato de cada uma descrito em phpdoc (`array{...}`, em
[`src/Types.php`](src/Types.php)): o PHPStan, o Psalm e a IDE completam os campos. PDF volta como `string` com os bytes;
XML e CSV, como `string`.

## Ambiente de teste

| Chave | Ambiente | O que acontece |
|---|---|---|
| `nt_test_…` | Homologação | Notas sem valor fiscal, no ambiente de teste do governo. Use para desenvolver e para a nota de teste. |
| `nt_live_…` | Produção | Notas de verdade. Cada empresa só emite depois de ativada (veja [Passar para produção](#passar-para-produção)). |

Tudo o que a chave de teste cria (notas, webhooks, exportações) fica separado do que é de produção. Quando o ambiente de
teste do governo não atende a empresa ou a cidade, a NFS-e de teste termina **simulada** (`simulation` = `true`,
`access_key` começando com `SIMULACAO-`); para receber a falha no lugar, envie `'simulation' => 'never'`.

Valores em dinheiro vão sempre em **centavos** (`'unit_amount' => 50000` = R$ 500,00). Alíquota de ISS em centésimos de
ponto percentual (`'iss_rate' => 200` = 2%). Os exemplos abaixo usam dados fictícios.

## Empresas

### Cadastrar pelo CNPJ

Só o CNPJ é obrigatório: razão social, endereço, regime e CNAE vêm da Receita, e o SendNF descobre o sistema de NFS-e da cidade.

```php
$empresa = $sendnf->companies()->create([
    'cnpj' => '11.222.333/0001-81',
    'default_service_code' => '010101', // opcional
    'default_iss_rate' => 200,          // opcional
    'external_id' => 'lojista-8812',    // id da empresa no seu sistema (único na conta, até 100 caracteres)
    'metadata' => ['segmento' => 'servicos'], // JSON livre, até 4 KB e 50 chaves
]);
```

Antes de cadastrar, dá para consultar os dados públicos e os códigos de serviço sugeridos:

```php
$dados = $sendnf->companies()->lookup('11222333000181');
$codigos = $sendnf->serviceCodes()->search('consultoria', limit: 10);
```

Outras operações:

```php
$sendnf->companies()->list();                                   // ['data' => [...]]
$sendnf->companies()->list(['external_id' => 'lojista-8812']);  // filtro pelo seu id
$sendnf->companies()->get($empresa['id']);
$sendnf->companies()->getByExternalId('lojista-8812');
$sendnf->companies()->update($empresa['id'], ['municipal_registration' => '123456', 'external_id' => null]); // null apaga
```

Já emitia em outro sistema? Mande o XML de uma nota antiga para criar a empresa (ou completar uma existente) com
inscrições, códigos e numeração:

```php
$xml = file_get_contents('nota-antiga.xml');
$criada = $sendnf->companies()->importInvoice($xml);                     // cria
$completada = $sendnf->companies()->importInvoice($xml, $empresa['id']); // completa
print_r($completada['applied']); // campos aproveitados
```

### Certificado A1

O `.pfx` vai em base64. O SendNF confere CNPJ e validade e guarda cifrado.

```php
$cert = $sendnf->companies()->uploadCertificate($empresa['id'], [
    'pfx_base64' => base64_encode(file_get_contents('certificado.pfx')),
    'password' => getenv('SENHA_PFX'),
]);
echo $cert['subject'], ' ', $cert['not_after'];
```

### O que falta para emitir

```php
$checklist = $sendnf->companies()->readiness($empresa['id']);
```

Cada item pendente vem com um guia de como conseguir o dado (certificado, inscrição municipal, CSC da NFC-e, senha da prefeitura…).

## Emitir NFS-e

### Pré-emissão

Mesmo corpo da emissão, mas nada é transmitido: a nota é montada, assinada e validada no layout oficial (XSD nacional ou
provedor da prefeitura). Cada problema vem com explicação e guia.

```php
$nota = [
    'company_id' => $empresa['id'],
    'reference' => 'pedido-1042',
    'taker' => ['document' => '529.982.247-25', 'name' => 'Maria Silva', 'email' => 'maria@exemplo.com'],
    'items' => [['description' => 'Consultoria', 'unit_amount' => 50000]],
];

$previa = $sendnf->nfse()->preview($nota);

if (!$previa['ok']) {
    foreach ($previa['problems'] as $p) {
        echo $p['code'], ': ', $p['message'], ' (', $p['guide']['title'] ?? '-', ")\n";
    }
}
```

### Emissão (esperando o resultado)

`wait` faz a resposta esperar o resultado (em segundos, até ~25). A `idempotencyKey` garante que a mesma nota não sai
duas vezes se você repetir a chamada (timeout, retentativa da fila, clique duplo): use o id do pedido no seu sistema.

```php
$emitida = $sendnf->nfse()->create($nota, idempotencyKey: 'pedido-1042', wait: 25);

echo $emitida['status'], ' ', $emitida['nfse_number'];
```

Sem `wait`, a nota volta `pending` na hora e o resultado chega por [webhook](#webhooks) ou por `documents()->get()`.

| `status` | Significado |
|---|---|
| `pending` | Na fila. Se o órgão não respondeu, `next_attempt_at` diz quando o SendNF tenta de novo e `last_error` diz por quê. |
| `processing` | Sendo transmitida. |
| `authorized` | Autorizada; PDF e XML disponíveis. |
| `rejected` | Recusada; `rejections` traz código e mensagem e `rejection` explica o que fazer. Corrija e emita outra. |
| `blocked` | Falta um dado da empresa (`blocked_reason`). Volta sozinha quando o dado chega. |
| `failed` | O órgão não respondeu em nenhuma tentativa. Nada foi emitido; use `retry`. |
| `contingency` | NFC-e emitida em contingência; é transmitida depois. |
| `cancel_requested` / `cancelled` | Cancelamento em andamento / registrado. |

## NFC-e

```php
$venda = [
    'company_id' => $empresa['id'],
    'reference' => 'venda-77',
    'customer' => ['document' => '529.982.247-25', 'name' => 'Maria Silva'], // opcional
    'items' => [['code' => 'SKU-1', 'description' => 'Camiseta', 'quantity' => 2, 'unit_amount' => 4990, 'ncm' => '61091000']],
    'payments' => [['method' => 'pix', 'amount' => 9980]],
];

$previa = $sendnf->nfce()->preview($venda); // valida sem transmitir
$cupom = $sendnf->nfce()->create($venda, idempotencyKey: 'venda-77', wait: 25);
```

A primeira NFC-e emitida liga a NFC-e da empresa; ela precisa de inscrição estadual e CSC (veja `companies()->readiness()`).
`payments[].method`: `cash`, `pix`, `credit_card`, `debit_card`, `voucher` ou `other`.

## NF-e (modelo 55)

Venda de mercadoria para empresa ou pessoa (dentro ou fora do estado), entrada e devolução. No Simples Nacional e no MEI
vai o CSOSN; no Lucro Presumido e Real, os CST e as alíquotas de ICMS, PIS e COFINS que a empresa e o contador definiram.

```php
$pedido = [
    'company_id' => $empresa['id'],
    'reference' => 'pedido-5501',
    'recipient' => [
        'document' => '11.222.333/0001-81',
        'name' => 'Comercial Exemplo Ltda',
        'email' => 'compras@exemplo.com', // recebe o DANFE e o XML
        'state_registration' => '123456789110',
        'address' => ['zip' => '01310-100', 'number' => '1000'],
    ],
    'items' => [['description' => 'Camiseta', 'quantity' => 10, 'unit_amount' => 4990, 'ncm' => '61091000', 'cfop' => '5102', 'csosn' => '102']],
    'freight' => 3000,
    'payments' => [['method' => 'pix', 'amount' => 52900]],
];

$previa = $sendnf->nfe()->preview($pedido); // valida no XSD sem transmitir
$nfe = $sendnf->nfe()->create($pedido, idempotencyKey: 'pedido-5501', wait: 25);

// Carta de correção (não vale para valor, destinatário, data nem quantidade)
$sendnf->nfe()->correct($nfe['id'], ['text' => 'Corrigido o endereço de entrega: Rua das Flores, 100, Centro']);
```

## NF-e ABI (venda de imóvel)

Nota fiscal de alienação de bens imóveis (modelo 77). Por enquanto só para contas liberadas: as demais recebem 404. Você
informa o preço, a classificação e os redutores; se informar também a base e os valores do IBS/CBS, eles têm de bater com a
conta da nota. Mesmo formato
do SDK TypeScript: `$sendnf->nfeabi()->preview($venda)` e `$sendnf->nfeabi()->create($venda, idempotencyKey: ..., wait: 25)`.

## Consultar notas

```php
$nota = $sendnf->documents()->get($id);

$lista = $sendnf->documents()->list([
    'company_external_id' => 'lojista-8812',
    'status' => 'authorized',
    'kind' => 'nfse',
    'created_from' => '2026-10-01',
    'created_to' => '2026-11-01',
    'limit' => 50,
]);
foreach ($lista['data'] as $n) {
    echo $n['reference'], ' ', $n['status'], "\n";
}

$linhaDoTempo = $sendnf->documents()->events($id)['data'];

file_put_contents("nota-{$id}.pdf", $sendnf->documents()->pdf($id)); // bytes do PDF (pede a chave)
$xml = $sendnf->documents()->xml($id);                                // string

// Nota pending, blocked (depois de corrigir o dado) ou failed: transmite agora e espera até ~25 s
$retry = $sendnf->documents()->retry($id); // ['queued' => ..., 'document' => [...]]
```

### Links públicos (para entregar a uma pessoa)

`pdf()` e `xml()` pedem a chave de API: servem para o seu servidor guardar ou anexar o arquivo. Para mandar a nota ao
cliente (e-mail, WhatsApp, botão "baixar nota" no seu sistema), use os links assinados da própria nota, que abrem no
navegador sem login e valem até `public_expires_at`:

```php
$nota = $sendnf->documents()->get($id);

$linkPdf = $nota['urls']['pdf_public'] ?? null;
$linkXml = $nota['urls']['xml_public'] ?? null;
// $nota['urls']['public_query']: consulta pública no portal do governo, quando existe
```

Nunca coloque a chave de API num link ou no navegador.

## Cancelar

```php
$r = $sendnf->documents()->cancel($id, ['reason' => 'Serviço não prestado, pedido cancelado pelo cliente']);
// $r['status']: "cancelled", "denied" ou "analysis_requested"

if (!empty($r['deadline_expired'])) {
    // NFS-e Nacional fora do prazo da prefeitura: peça análise fiscal
    $sendnf->documents()->cancel($id, ['reason' => 'Serviço não prestado, pedido cancelado pelo cliente', 'fiscal_analysis' => true]);
}

$xmlDoCancelamento = $sendnf->documents()->cancellationXml($id);
```

NFC-e só pode ser cancelada em até 30 minutos depois da autorização. `$nota['cancellation']` diz se o cancelamento é
permitido agora e até quando.

## Substituir (corrigir uma NFS-e)

Para corrigir valor ou dados de uma NFS-e autorizada (inclusive "cancelar parcialmente"), emita a substituta: a original é
cancelada por substituição quando a nova é autorizada. Primeiro veja se é possível e pegue o rascunho preenchido:

```php
$sub = $sendnf->documents()->substitution($id);

if ($sub['allowed'] && $sub['draft'] !== null) {
    $nova = $sendnf->documents()->substitute(
        $id,
        [
            ...$sub['draft'],
            'items' => [['description' => 'Consultoria (valor corrigido)', 'unit_amount' => 40000]],
            'reason' => 'Valor do serviço informado errado na nota original',
            'reason_code' => '01',
        ],
        idempotencyKey: "subst-{$id}",
        wait: 25,
    );
    echo $nova['status'], ' ', $nova['original']['status'];
} else {
    echo $sub['reason'];
}
```

`reason` precisa ter de 15 a 255 caracteres; os códigos válidos de `reason_code` vêm em `$sub['reasons']`.

> **São Paulo (capital) não aceita substituição pelo sistema da prefeitura.** Lá, `substitution()` volta
> `allowed: false`: cancele a nota e emita uma nova com os dados certos.

## Webhooks

Os endpoints são do modo da chave (teste ou produção) e só chaves da conta toda os gerenciam.

```php
$endpoint = $sendnf->webhooks()->create([
    'url' => 'https://app.exemplo.com/webhooks/sendnf',
    'events' => ['document.authorized', 'document.rejected', 'document.cancelled'], // ou ['*']
]);
$segredo = $endpoint['secret']; // whsec_...: só volta aqui, guarde (variável de ambiente, cofre)

$sendnf->webhooks()->list();
$sendnf->webhooks()->deliveries($endpoint['id']);
$sendnf->webhooks()->redeliver($deliveryId);
$sendnf->webhooks()->test(); // envia um document.authorized de teste
$sendnf->webhooks()->remove($endpoint['id']);
```

Eventos: `document.created`, `document.authorized`, `document.rejected`, `document.blocked`, `document.failed`,
`document.contingency`, `document.cancelled`, `document.cancel_denied`, `document.interrupted`, `certificate.expiring`,
`certificate.expired`.

### Verificar a assinatura

Cada entrega traz os headers `webhook-id`, `webhook-timestamp` e `webhook-signature` (HMAC-SHA256 no padrão
[Standard Webhooks](https://www.standardwebhooks.com/)). Verifique com o **corpo cru**, antes do `json_decode`. Entregas
com mais de 5 minutos são recusadas (`toleranceSeconds` muda isso).

Em PHP puro:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use SendNF\Webhook;

$corpo = file_get_contents('php://input');

$ok = Webhook::verify(
    secret: getenv('SENDNF_WEBHOOK_SECRET'),
    id: $_SERVER['HTTP_WEBHOOK_ID'] ?? '',
    timestamp: $_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '',
    signature: $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '',
    body: $corpo,
);
if (!$ok) {
    http_response_code(400);
    exit;
}

$evento = json_decode($corpo, true);
switch ($evento['type']) {
    case 'document.authorized':
        marcarNotaEmitida($evento['data']['reference'], $evento['data']['urls']['pdf_public'] ?? null);
        break;
    case 'document.rejected':
        avisarRejeicao($evento['data']['reference'], $evento['data']['rejections']);
        break;
}
http_response_code(204);
```

No **Laravel**, o corpo cru é `$request->getContent()` e os headers vêm de `$request->header('webhook-id')`,
`$request->header('webhook-timestamp')` e `$request->header('webhook-signature')`. Se a rota estiver em
`routes/web.php`, tire-a da proteção CSRF. No Symfony, `$request->getContent()` e `$request->headers->get('webhook-signature')`.

O mesmo evento pode chegar mais de uma vez: use `webhook-id` para ignorar repetidos.

## Passar para produção

Com chave `nt_live_`, cada empresa só emite depois de ativada: checklist completo, uma nota de teste (homologação)
autorizada e a confirmação de um administrador no painel, em **Produção**. Sem isso, a emissão responde
`409 company_not_live`.

```php
$golive = $sendnf->goLive()->status();
foreach ($golive['companies'] as $c) {
    echo $c['cnpj'], ' ', $c['state'], ' ', implode(',', $c['production']['missing']), "\n";
}
// state: "live", "ready", "platform_disabled", "plan_limit", "needs_test" ou "needs_setup"
```

A ativação em si é feita no painel; o cliente só consulta o estado.

## Para plataformas

Para ERPs, PDVs e sistemas que oferecem nota fiscal aos próprios clientes: cada cliente é uma empresa com `external_id`,
e você pode restringir uma chave a uma empresa no painel.

```php
// Link curto (24 h por padrão, até 7 dias) da página onde o lojista envia o certificado e completa o cadastro
$link = $sendnf->companies()->createOnboardingLink($empresa['id'], [
    'return_url' => 'https://app.exemplo.com/lojistas/42/notas',
    'expires_in' => 86400, // segundos
]);
// $link['url'], $link['expires_at']

// Whitelabel: marca, domínio de envio dos e-mails e origens que podem embutir a página em iframe
$sendnf->branding()->update(['enabled' => true, 'brand_name' => 'Sua Plataforma', 'allowed_origins' => ['https://app.exemplo.com']]);
$comDns = $sendnf->branding()->setupDomain('notas.exemplo.com'); // $comDns['sending_domain']['records']: DNS a publicar
$sendnf->branding()->verifyDomain();

// Uso por empresa (para repassar a cobrança aos seus clientes); `to` é exclusivo
$relatorio = $sendnf->usage()->byCompany(['from' => '2026-10-01', 'to' => '2026-11-01']);
$csv = $sendnf->usage()->csv(['from' => '2026-10', 'to' => '2026-11']);
```

Também: `branding()->get()`, `branding()->removeDomain()` e `usage()->current()` (mês corrente).

## Erros

Qualquer resposta de erro da API vira uma `SendNF\SendNFException` com `status` (HTTP), `errorCode` (o código da API),
a mensagem (em português) e `field` (o campo com problema, quando houver). `getCode()` devolve o HTTP, como em toda
exceção PHP. Falha de rede (DNS, conexão, tempo esgotado) também vira `SendNFException`, com `status` 0 e `errorCode`
`network_error`.

```php
use SendNF\SendNFException;

try {
    $sendnf->nfse()->create($nota, idempotencyKey: 'pedido-1042', wait: 25);
} catch (SendNFException $e) {
    switch ($e->errorCode) {
        case 'company_not_live': // chave nt_live_ numa empresa ainda não ativada
            break;
        case 'invalid_request':  // corpo inválido; $e->field diz qual campo
            echo $e->field, ': ', $e->getMessage();
            break;
        default:
            throw $e;
    }
}
```

| `errorCode` | HTTP | Significado |
|---|---|---|
| `invalid_request` | 400 | Corpo ou parâmetro inválido; `field` diz qual. |
| `unauthorized` | 401 | Chave ausente, inválida ou revogada. |
| `forbidden` | 403 | A chave não pode fazer isso (ex.: chave restrita a uma empresa cadastrando empresas). |
| `not_found` | 404 | Não existe, é de outra conta, do outro modo ou de uma empresa que a chave não enxerga. |
| `conflict` | 409 | Conflito, como `external_id` já usado por outra empresa. |
| `company_not_live` | 409 | Chave `nt_live_` numa empresa ainda não ativada para emitir de verdade. |
| `company_not_ready` | 409 | Ativação sem checklist completo ou sem nota de teste autorizada. |
| `plan_limit` | 402 | O plano não permite mais empresas ou acabaram as notas reais do mês. |
| `fiscal_profile_invalid` | 422 | Dado fiscal inválido (CPF/CNPJ, retenção com tomador pessoa física, regime…). |
| `fiscal_certificate_invalid` | 422 | Certificado ilegível, de outro CNPJ ou vencido. |
| `fiscal_document_not_authorized` | 409 | A ação exige uma nota autorizada (cancelar, substituir). |
| `fiscal_authority_unavailable` | 503 | Receita, prefeitura ou SEFAZ fora do ar; a nota fica na fila e é reenviada. |
| `rate_limited` | 429 | Acima de 600 requisições por minuto por chave. |

Rejeição do órgão **não** é exceção: a nota volta com `status` `rejected` e o motivo em `rejections`.

## Rotas que o cliente não embrulha

O cliente cobre o caminho de integração (empresas, emissão, consulta, cancelamento, webhooks, whitelabel). Para as demais
rotas da [referência](https://sendnf.com/desenvolvedores/api/) (exportações, lotes, notas agendadas, links para o
contador…), use `request()`, com a mesma autenticação e os mesmos erros:

```php
$agendadas = $sendnf->request('GET', '/v1/recurring-invoices');
$lotes = $sendnf->request('GET', '/v1/batches');
```

## Testes do pacote

As rotas e os formatos das respostas são conferidos a cada mudança contra o OpenAPI da API (`tests/ContractTest.php`),
em PHP 8.1 e na versão mais nova.

```bash
curl -o openapi.json https://sendnf.com/openapi.json
SENDNF_OPENAPI=openapi.json composer test
```

## Suporte

Dúvidas de integração: suporte@sendnf.com ou https://sendnf.com/desenvolvedores/.

## Licença

MIT
