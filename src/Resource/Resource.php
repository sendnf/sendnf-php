<?php

declare(strict_types=1);

namespace SendNF\Resource;

use SendNF\Internal\Transport;

/**
 * Base dos grupos de operações (`$sendnf->nfse()`, `$sendnf->documents()`...).
 */
abstract class Resource
{
    /** @internal Crie pelo {@see \SendNF\SendNF}. */
    public function __construct(protected readonly Transport $transport)
    {
    }

    /** Um segmento do caminho (id, CNPJ, external_id), codificado como o encodeURIComponent do SDK TypeScript. */
    protected static function segment(string $value): string
    {
        return rawurlencode($value);
    }
}
