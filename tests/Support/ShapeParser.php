<?php

declare(strict_types=1);

namespace SendNF\Tests\Support;

/**
 * Lê um tipo do phpdoc (dialeto do PHPStan, o subconjunto usado em SendNF\Types) e devolve a árvore que o
 * {@see Shape} confere.
 */
final class ShapeParser
{
    private int $pos = 0;

    public function __construct(private readonly string $source)
    {
    }

    /** @return array<string, mixed> */
    public function parse(): array
    {
        $node = $this->union();
        $this->space();
        if ($this->pos !== strlen($this->source)) {
            throw $this->fail('sobra texto depois do tipo');
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function union(): array
    {
        $types = [$this->primary()];
        while ($this->accept('|')) {
            $types[] = $this->primary();
        }

        return count($types) === 1 ? $types[0] : ['kind' => 'union', 'types' => $types];
    }

    /** @return array<string, mixed> */
    private function primary(): array
    {
        $this->space();
        if ($this->accept('(')) {
            $node = $this->union();
            $this->expect(')');

            return $node;
        }
        $char = $this->source[$this->pos] ?? '';
        if ($char === "'" || $char === '"') {
            $end = strpos($this->source, $char, $this->pos + 1);
            if ($end === false) {
                throw $this->fail('literal sem fim');
            }
            $value = substr($this->source, $this->pos + 1, $end - $this->pos - 1);
            $this->pos = $end + 1;

            return ['kind' => 'literal', 'value' => $value];
        }
        if (preg_match('/\G-?\d+(\.\d+)?/', $this->source, $m, 0, $this->pos) === 1) {
            $this->pos += strlen($m[0]);

            return ['kind' => 'literal', 'value' => isset($m[1]) ? (float) $m[0] : (int) $m[0]];
        }
        if (preg_match('/\G\\\\?[A-Za-z_][\w\\\\-]*/', $this->source, $m, 0, $this->pos) !== 1) {
            throw $this->fail('tipo esperado');
        }
        $this->pos += strlen($m[0]);
        $name = ltrim($m[0], '\\');
        if ($name === 'array' && $this->accept('{')) {
            return $this->shape();
        }
        $args = [];
        if ($this->accept('<')) {
            do {
                $args[] = $this->union();
            } while ($this->accept(','));
            $this->expect('>');
        }

        return ['kind' => 'name', 'name' => $name, 'args' => $args];
    }

    /** @return array<string, mixed> */
    private function shape(): array
    {
        $fields = [];
        $open = false;
        while (!$this->accept('}')) {
            $this->space();
            if ($this->accept('...')) {
                $open = true;
                $this->accept(',');
                continue;
            }
            if (preg_match('/\G([A-Za-z_]\w*|\'[^\']*\')(\?)?\s*:/', $this->source, $m, 0, $this->pos) !== 1) {
                throw $this->fail('campo do shape esperado');
            }
            $this->pos += strlen($m[0]);
            $fields[trim($m[1], "'")] = ['optional' => ($m[2] ?? '') === '?', 'type' => $this->union()];
            if (!$this->accept(',')) {
                $this->expect('}');
                break;
            }
        }

        return ['kind' => 'shape', 'fields' => $fields, 'open' => $open];
    }

    private function space(): void
    {
        while ($this->pos < strlen($this->source) && ctype_space($this->source[$this->pos])) {
            $this->pos++;
        }
    }

    private function accept(string $token): bool
    {
        $this->space();
        if (substr($this->source, $this->pos, strlen($token)) === $token) {
            $this->pos += strlen($token);

            return true;
        }

        return false;
    }

    private function expect(string $token): void
    {
        if (!$this->accept($token)) {
            throw $this->fail("esperado {$token}");
        }
    }

    private function fail(string $why): \LogicException
    {
        return new \LogicException(sprintf('Tipo do phpdoc ilegível (%s) na posição %d: %s', $why, $this->pos, $this->source));
    }
}
