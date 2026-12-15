<?php

declare(strict_types=1);

namespace SendNF\Tests\Support;

/**
 * O OpenAPI da API, de onde o teste de contrato tira as operações e os exemplos.
 *
 * 1. `SENDNF_OPENAPI`: caminho de um arquivo JSON (ex.: `bun scripts/openapi-json.ts > openapi.json` no monorepo, ou
 *    https://sendnf.com/openapi.json baixado).
 * 2. Sem a variável: roda `bun scripts/openapi-json.ts` na raiz do monorepo (packages/php/../..).
 * 3. Sem nenhum dos dois: o teste FALHA com a explicação (nunca é pulado).
 */
final class OpenApi
{
    /** @var array<string, array{id: string, method: string, path: string, operation: array<string, mixed>}>|null */
    private static ?array $operations = null;

    /** @return array<string, array{id: string, method: string, path: string, operation: array<string, mixed>}> */
    public static function operations(): array
    {
        if (self::$operations !== null) {
            return self::$operations;
        }
        $document = json_decode(self::read(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($document) || !is_array($document['paths'] ?? null)) {
            throw new \RuntimeException('O OpenAPI lido não tem "paths": confira SENDNF_OPENAPI.');
        }
        $operations = [];
        foreach ($document['paths'] as $path => $methods) {
            foreach ((array) $methods as $method => $operation) {
                if (!is_array($operation) || !isset($operation['operationId'])) {
                    continue;
                }
                $id = (string) $operation['operationId'];
                if (!isset($operation['security'])) {
                    $operation['security'] = $document['security'] ?? [];
                }
                $operations[$id] = ['id' => $id, 'method' => strtoupper((string) $method), 'path' => (string) $path, 'operation' => $operation];
            }
        }

        return self::$operations = $operations;
    }

    /** @return array{id: string, method: string, path: string, operation: array<string, mixed>} */
    public static function operation(string $id): array
    {
        return self::operations()[$id] ?? throw new \RuntimeException("Operação {$id} não existe no OpenAPI.");
    }

    /** Operação do painel: a security pede a sessão (cookie), não a chave de API. */
    public static function isPanel(string $id): bool
    {
        foreach ((array) (self::operation($id)['operation']['security'] ?? []) as $requirement) {
            if (is_array($requirement) && array_key_exists('session', $requirement)) {
                return true;
            }
        }

        return false;
    }

    /** Corpo de exemplo do pedido (null se a operação não tem corpo JSON). */
    public static function requestExample(string $id): mixed
    {
        return self::operation($id)['operation']['requestBody']['content']['application/json']['example'] ?? null;
    }

    public static function hasJsonBody(string $id): bool
    {
        return isset(self::operation($id)['operation']['requestBody']['content']['application/json']);
    }

    /** @return array{status: int, type: string, example: mixed} */
    public static function response(string $id): array
    {
        $responses = (array) (self::operation($id)['operation']['responses'] ?? []);
        $status = (string) array_key_first($responses);
        $content = (array) ($responses[$status]['content'] ?? []);
        $type = (string) (array_key_first($content) ?? '');

        return ['status' => (int) $status, 'type' => $type, 'example' => $content[$type]['example'] ?? null];
    }

    /** @return list<string> "query:nome" e "header:nome" (minúsculas) declarados na operação */
    public static function declaredParams(string $id): array
    {
        $out = [];
        foreach ((array) (self::operation($id)['operation']['parameters'] ?? []) as $param) {
            if (is_array($param)) {
                $out[] = strtolower($param['in'] . ':' . $param['name']);
            }
        }

        return $out;
    }

    private static function read(): string
    {
        $file = getenv('SENDNF_OPENAPI');
        if (is_string($file) && $file !== '') {
            $text = @file_get_contents($file);
            if ($text === false) {
                throw new \RuntimeException("SENDNF_OPENAPI={$file}: não consegui ler o arquivo.");
            }

            return $text;
        }

        $root = dirname(__DIR__, 4);
        $script = $root . '/scripts/openapi-json.ts';
        $help = 'Gere o JSON e aponte SENDNF_OPENAPI para ele: no monorepo, `bun scripts/openapi-json.ts > openapi.json`; '
            . 'fora dele, `curl -o openapi.json https://sendnf.com/openapi.json`. Depois `SENDNF_OPENAPI=openapi.json composer test`.';
        if (!is_file($script)) {
            throw new \RuntimeException("Teste de contrato sem o OpenAPI: SENDNF_OPENAPI vazia e {$script} não existe (pacote fora do monorepo). {$help}");
        }
        $process = @proc_open(['bun', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        if (!is_resource($process)) {
            throw new \RuntimeException("Teste de contrato sem o OpenAPI: SENDNF_OPENAPI vazia e não consegui rodar `bun`. {$help}");
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || trim($stdout) === '') {
            throw new \RuntimeException("Teste de contrato sem o OpenAPI: `bun scripts/openapi-json.ts` saiu com {$exit} (rodou `bun install`?). {$help}\n" . trim($stderr));
        }

        return $stdout;
    }
}
