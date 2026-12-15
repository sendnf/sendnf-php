<?php

declare(strict_types=1);

namespace SendNF\Tests\Support;

/**
 * Confere um valor JSON (decodificado como array associativo) contra um tipo do phpdoc no dialeto do PHPStan: o mesmo
 * papel do tsc no contrato do SDK TypeScript.
 *
 * Entende: `array{chave: T, opcional?: T}` (fechado: chave a mais reprova; com `...` aberto), `list<T>`, `array<K, V>`,
 * uniões `A|B`, literais `'texto'` e números, `string`, `int`, `float` (aceita inteiro, como o JSON), `bool`, `true`,
 * `false`, `null`, `mixed`, `array` e os aliases `@phpstan-type` de SendNF\Types.
 */
final class Shape
{
    /** @var array<string, string> */
    private static array $aliases = [];

    /** @return array<string, string> aliases de SendNF\Types */
    public static function aliases(): array
    {
        if (self::$aliases === []) {
            $doc = (string) (new \ReflectionClass(\SendNF\Types::class))->getDocComment();
            foreach (self::tags($doc, '@phpstan-type') as $tag) {
                if (preg_match('/^([A-Za-z_]\w*)\s+(.+)$/s', $tag, $m) === 1) {
                    self::$aliases[$m[1]] = $m[2];
                }
            }
        }

        return self::$aliases;
    }

    /** Tipo de retorno (`@return`) de um método, com os aliases importados (`as`) resolvidos. */
    public static function returnType(\ReflectionMethod $method): string
    {
        $doc = (string) $method->getDocComment();
        $tags = self::tags($doc, '@return');
        if ($tags === []) {
            $type = $method->getReturnType();

            return $type === null ? 'mixed' : (string) $type;
        }
        $type = $tags[0];
        // @phpstan-import-type X from \SendNF\Types as Y
        $classDoc = (string) $method->getDeclaringClass()->getDocComment();
        foreach (self::tags($classDoc, '@phpstan-import-type') as $import) {
            if (preg_match('/^(\w+)\s+from\s+\S+\s+as\s+(\w+)/', $import, $m) === 1) {
                $type = (string) preg_replace('/\b' . $m[2] . '\b/', $m[1], $type);
            }
        }

        return $type;
    }

    /**
     * Diferenças entre o valor e o tipo; lista vazia = cabe.
     *
     * @return list<string>
     */
    public static function check(mixed $value, string $type, string $path = '$'): array
    {
        $parser = new ShapeParser($type);
        $node = $parser->parse();

        return self::match($value, $node, $path);
    }

    /**
     * @param array<string, mixed> $node
     * @return list<string>
     */
    private static function match(mixed $value, array $node, string $path): array
    {
        switch ($node['kind']) {
            case 'union':
                $errors = [];
                foreach ($node['types'] as $option) {
                    $found = self::match($value, $option, $path);
                    if ($found === []) {
                        return [];
                    }
                    $errors[] = $found;
                }
                // a opção mais parecida (menos erros) explica melhor
                usort($errors, static fn (array $a, array $b): int => count($a) <=> count($b));

                return $errors[0];
            case 'literal':
                return $value === $node['value'] ? [] : [sprintf('%s: esperado %s, veio %s', $path, var_export($node['value'], true), self::show($value))];
            case 'name':
                return self::named($value, (string) $node['name'], $node['args'], $path);
            case 'shape':
                if (!is_array($value) || (array_is_list($value) && $value !== [])) {
                    return ["{$path}: esperado objeto, veio " . self::show($value)];
                }
                $errors = [];
                foreach ($node['fields'] as $key => $field) {
                    if (!array_key_exists($key, $value)) {
                        if (!$field['optional']) {
                            $errors[] = "{$path}.{$key}: obrigatório no tipo e ausente no exemplo";
                        }
                        continue;
                    }
                    array_push($errors, ...self::match($value[$key], $field['type'], "{$path}.{$key}"));
                }
                if (!$node['open']) {
                    foreach (array_keys($value) as $key) {
                        if (!array_key_exists((string) $key, $node['fields'])) {
                            $errors[] = "{$path}.{$key}: está no exemplo e não no tipo";
                        }
                    }
                }

                return $errors;
        }
        throw new \LogicException('nó desconhecido');
    }

    /**
     * @param list<array<string, mixed>> $args
     * @return list<string>
     */
    private static function named(mixed $value, string $name, array $args, string $path): array
    {
        $ok = match ($name) {
            'mixed' => true,
            'null' => $value === null,
            'string' => is_string($value),
            'int' => is_int($value),
            'float' => is_int($value) || is_float($value),
            'bool' => is_bool($value),
            'true' => $value === true,
            'false' => $value === false,
            'list', 'array' => null,
            default => null,
        };
        if ($ok !== null) {
            return $ok ? [] : ["{$path}: esperado {$name}, veio " . self::show($value)];
        }
        if ($name === 'list' || $name === 'array') {
            if (!is_array($value)) {
                return ["{$path}: esperado {$name}, veio " . self::show($value)];
            }
            if ($name === 'list' && !array_is_list($value)) {
                return ["{$path}: esperado lista, veio objeto"];
            }
            $item = $args === [] ? null : $args[count($args) - 1];
            $errors = [];
            if ($item !== null) {
                foreach ($value as $key => $element) {
                    array_push($errors, ...self::match($element, $item, "{$path}[{$key}]"));
                }
            }

            return $errors;
        }
        $aliases = self::aliases();
        if (isset($aliases[$name])) {
            return self::match($value, (new ShapeParser($aliases[$name]))->parse(), $path);
        }
        throw new \LogicException("Tipo {$name} desconhecido no conferidor de shapes ({$path}).");
    }

    private static function show(mixed $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? get_debug_type($value) : (strlen($json) > 80 ? substr($json, 0, 80) . '…' : $json);
    }

    /**
     * Conteúdo das tags de um docblock (multilinha), sem os asteriscos.
     *
     * @return list<string>
     */
    private static function tags(string $doc, string $tag): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = (string) preg_replace('/^\s*\/?\*+\/?\s?/', '', $line);
            $lines[] = rtrim((string) preg_replace('/\*\/\s*$/', '', $line));
        }
        $out = [];
        $current = null;
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '@')) {
                if ($current !== null) {
                    $out[] = trim($current);
                }
                $current = str_starts_with(ltrim($line), $tag . ' ') ? substr(ltrim($line), strlen($tag) + 1) : null;
                continue;
            }
            if ($current !== null) {
                $current .= ' ' . trim($line);
            }
        }
        if ($current !== null) {
            $out[] = trim($current);
        }

        return $out;
    }
}
