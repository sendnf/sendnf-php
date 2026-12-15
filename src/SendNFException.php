<?php

declare(strict_types=1);

namespace SendNF;

/**
 * Erro devolvido pela API (`{"error": {"code", "message", "field"}}`) ou falha de rede.
 *
 * - `status`: HTTP da resposta (0 quando a API não respondeu: rede, DNS, tempo esgotado).
 * - `code`: código da API (`invalid_request`, `company_not_live`, `plan_limit`...); `http_error` quando a resposta não
 *   trouxe código; `network_error` quando não houve resposta; `invalid_response` quando a resposta não era JSON.
 * - `field`: o campo com problema, quando houver.
 *
 * Rejeição do órgão (prefeitura, SEFAZ) não é exceção: a nota volta com `status: "rejected"` e o motivo em `rejections`.
 */
class SendNFException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $field = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** Código da API (`invalid_request`, `company_not_live`...). `getCode()` devolve o HTTP, como em toda exceção PHP. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getField(): ?string
    {
        return $this->field;
    }
}
