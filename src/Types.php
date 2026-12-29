<?php

declare(strict_types=1);

namespace SendNF;

/**
 * Formatos (array shapes) das respostas da API, para o PHPStan, o Psalm e o autocompletar da IDE. Não tem código:
 * os métodos do cliente devolvem arrays associativos com estes formatos.
 *
 * Valores em dinheiro em centavos (R$ 500,00 = 50000); datas em ISO 8601 (UTC) ou AAAA-MM-DD.
 *
 * Os formatos são conferidos contra os exemplos de resposta do OpenAPI da API (tests/ContractTest.php).
 *
 * @phpstan-type Mode 'test'|'live'
 * @phpstan-type DocumentKind 'nfse'|'nfce'|'nfe'|'nfeabi'
 * @phpstan-type DocumentStatus 'pending'|'processing'|'authorized'|'rejected'|'contingency'|'blocked'|'failed'|'cancel_requested'|'cancelled'
 * @phpstan-type Guide array{key: string, title: string, summary: string, steps: list<string>, who_has: string, links: list<array{label: string, url: string}>, ...}
 * @phpstan-type Problem array{code: string, message: string, field: string|null, blocking: bool, guide: Guide|null}
 * @phpstan-type ValueOrigin array{source: 'informado'|'configuracao'|'lei'|'sugestao', basis?: string, reference?: string, date?: string}
 * @phpstan-type Assessment array{
 *     ok: bool,
 *     route: array{system: 'nacional'|'municipal', provider: string|null, reason: string}|null,
 *     validated: 'schema'|'municipal'|'local'|null,
 *     problems: list<Problem>,
 *     warnings: list<Problem>,
 *     totals: array{gross: int, discount: int, total: int},
 *     taxes: array<string, mixed>,
 *     origins: array<string, ValueOrigin>,
 *     xml: string|null
 * }
 * @phpstan-type DocumentItem array{description: string, quantity: int|float, amount: int, discount: int, code?: string|null, ncm?: string, cfop?: string, csosn?: string}
 * @phpstan-type FiscalDocument array{
 *     id: string,
 *     object: DocumentKind,
 *     mode: Mode,
 *     company_id: string,
 *     status: DocumentStatus,
 *     reference: string|null,
 *     metadata: array<string, string>,
 *     series: string|null,
 *     number: int|null,
 *     nfse_number: string|null,
 *     access_key: string|null,
 *     protocol: string|null,
 *     verification_code: string|null,
 *     route: 'nacional'|'municipal'|null,
 *     awaiting_government?: bool,
 *     simulation: bool,
 *     simulation_notice: string|null,
 *     simulation_policy: 'allow'|'never',
 *     failure_code: string|null,
 *     contingency: bool,
 *     total: int,
 *     currency: 'BRL',
 *     taker: array{document: string|null, name: string, email: string|null, cc_emails?: list<string>, phone?: string|null}|null,
 *     items: list<DocumentItem>,
 *     nfe?: array{nature_of_operation: string, recipient: array{document: string, name: string, ...}, freight: int, insurance: int, other_expenses: int, transport: array<string, mixed>|null, additional_info: string|null}|null,
 *     service: array{service_code: string|null, nbs_code: string|null, class_trib_code: string|null, iss_rate: int|null, service_city_code?: string|null, iss_withheld?: bool}|null,
 *     competence_date: string,
 *     blocked_reason: string|null,
 *     cancel_denied_reason: string|null,
 *     rejections: list<array{code: string, message: string}>,
 *     rejection: array{category: 'fix_data'|'ours'|'authority', title: string, explanation: string, action: array{label: string, href: string|null}|null, auto_resend: bool, details: list<array{code: string, message: string}>}|null,
 *     cancellation_reason: string|null,
 *     cancellation: array{allowed: bool, deadline: string|null, blocked_reason: string|null, notice: string, substitution_allowed: bool, substitution_blocked_reason: string|null, analysis_pending_since?: string|null, analysis_denied_at?: string|null, analysis_denied_message?: string|null},
 *     substitutes_id: string|null,
 *     substituted_by_id: string|null,
 *     resent_from_id: string|null,
 *     substitution_reason: string|null,
 *     attempts: int,
 *     max_attempts: int,
 *     next_attempt_at: string|null,
 *     last_error: array{message: string, at: string|null}|null,
 *     urls: array{pdf: string|null, xml: string|null, cancellation_xml: string|null, public_query: string|null, pdf_public?: string|null, xml_public?: string|null, public_expires_at?: string|null},
 *     fields_not_sent?: list<array{field: string, label: string, reason: string}>,
 *     delivered_at?: string|null,
 *     authorized_at: string|null,
 *     cancelled_at: string|null,
 *     archived_at?: string|null,
 *     created_at: string,
 *     updated_at: string,
 *     assessment?: Assessment|null
 * }
 * @phpstan-type DocumentList array{data: list<FiscalDocument>, total: int, limit: int, offset: int}
 * @phpstan-type DocumentEvents array{data: list<array{id: string, type: string, data: array<string, mixed>, created_at: string}>}
 * @phpstan-type CancelResult array{status: 'cancelled'|'denied'|'analysis_requested', reason: string|null, deadline_expired?: bool, analysis_available?: bool, document: FiscalDocument}
 * @phpstan-type SubstitutionReasonCode '01'|'02'|'03'|'04'|'05'|'99'
 * @phpstan-type Substitution array{allowed: bool, reason: string|null, system: 'nacional'|'municipal'|'sefaz', how_it_works: string|null, reasons: list<array{code: SubstitutionReasonCode, label: string}>, draft: array<string, mixed>|null}
 * @phpstan-type Substituted array{
 *     id: string,
 *     object: DocumentKind,
 *     status: DocumentStatus,
 *     original: FiscalDocument,
 *     ...
 * }
 * @phpstan-type RetryResult array{queued: bool, document: FiscalDocument}
 * @phpstan-type NfeCorrection array{status: 'registered', sequence: int, reason: null}|array{status: 'denied', sequence: null, reason: string}
 * @phpstan-type Company array{id: string, cnpj: string, legal_name: string, external_id: string|null, metadata: array<string, mixed>|null, ...}
 * @phpstan-type CompanyList array{data: list<Company>}
 * @phpstan-type ImportedInvoice array{created: bool, applied: list<string>, company: Company, ...}
 * @phpstan-type Certificate array{subject: string, cnpj: string|null, not_before: string, not_after: string}
 * @phpstan-type Takers array{data: list<array{document: string|null, name: string, email: string|null, emails: list<string>, cc_emails: list<string>, address: array<string, string|null>|null, last_used_at: string, notes: int, saved: bool, iss_withheld: bool|null, services: list<array{service_code: string, iss_withheld: bool}>}>}
 * @phpstan-type SaveTakersResult array{saved: int, failed: int, results: list<array{index: int, document: string|null, status: string, name?: string, error?: array{code: string, message: string, field: string|null}}>}
 * @phpstan-type OnboardingLink array{id: string, object: 'onboarding_link', company_id: string, url: string, token: string, expires_at: string, return_url: string|null}
 * @phpstan-type GoLiveState 'live'|'ready'|'platform_disabled'|'plan_limit'|'needs_test'|'needs_setup'
 * @phpstan-type GoLiveSummary array{
 *     platform_enabled: bool,
 *     platform_message: string|null,
 *     plan: array{key: string, name: string, allowed: bool, used: int, included: int, paid: bool, checkout_url: string|null},
 *     companies: list<array{id: string, name: string, cnpj: string, nfse_ready: bool, government_proof: 'provada'|'recusada'|'sem_prova', government_refusal: array{code: string, message: string, at: string, title: string, category: string}|null, certificate_ok: bool, certificate_tried?: bool, via_proxy: bool, message: string|null, test_passed: bool, last_test_at: string|null, live_enabled_at: string|null, live_enabled_by: string|null, production: array{ready: bool, missing: list<'nfse_not_ready'|'no_test_note'>}, state: GoLiveState}>
 * }
 * @phpstan-type WebhookEventType 'document.created'|'document.authorized'|'document.rejected'|'document.blocked'|'document.failed'|'document.contingency'|'document.cancelled'|'document.cancel_denied'|'document.interrupted'|'certificate.expiring'|'certificate.expired'
 * @phpstan-type WebhookEndpoint array{id: string, url: string, mode: Mode, events: list<WebhookEventType|'*'>, enabled: bool, created_at: string}
 * @phpstan-type WebhookEndpointList array{data: list<WebhookEndpoint>}
 * @phpstan-type CreatedWebhook array{id: string, url: string, mode: Mode, events: list<WebhookEventType|'*'>, secret: string}
 * @phpstan-type WebhookDelivery array{id: string, event_id: string, type: WebhookEventType, status: string, attempts: int, response_status: int|null, last_error: string|null, created_at: string, delivered_at: string|null}
 * @phpstan-type WebhookDeliveryList array{data: list<WebhookDelivery>}
 * @phpstan-type Branding array{
 *     object: 'branding',
 *     enabled: bool,
 *     brand_name: string|null,
 *     logo_url: string|null,
 *     logo_uploaded: bool,
 *     primary_color: string,
 *     support_email: string|null,
 *     reply_to: string|null,
 *     powered_by: bool,
 *     allowed_origins: list<string>,
 *     sending_domain: array{domain: string, status: 'not_started'|'pending'|'verified'|'failed'|'temporary_failure', from: string, records: list<array{purpose: string, type: string, name: string, value: string, priority: int|null, ttl: string|null, status: string|null}>, checked_at: string|null, verified_at: string|null}|null
 * }
 * @phpstan-type UsageCounts array{total: int, by_kind: array{nfse: int, nfce: int}, by_status: array<string, int>, by_environment: array{production: int, homologation: int}}
 * @phpstan-type UsageSummary array{
 *     plan: array{key: string, name: string},
 *     period: array{from: string, to: string},
 *     documents: array{used: int, included: int, overage: int, nfce: array<string, mixed>|null},
 *     companies: array{used: int, active: int, limit: int|null},
 *     estimated_amount: int,
 *     free_until: string|null,
 *     paid: bool,
 *     trial_until: string|null,
 *     paid_companies: int|null
 * }
 * @phpstan-type UsageReport array{
 *     object: 'usage_report',
 *     group_by: 'company',
 *     plan: array{key: string, name: string, ...},
 *     period: array{from: string, to: string},
 *     documents: array{used: int, included: int, overage: int},
 *     companies: array{used: int, active: int, limit: int|null},
 *     estimated_amount: int,
 *     data: list<array{company_id: string, external_id: string|null, cnpj: string, name: string, deleted: bool, active: bool, authorized: int, documents: UsageCounts, estimated_amount: int}>
 * }
 * @phpstan-type ServiceCodeResults array{data: list<array{code: string, item: string, description: string, nbs: list<array{code: string, description: string|null}>, score: int|float}>, source: string}
 * @phpstan-type Me array{account_id: string, mode: Mode, role: string, company_id: string|null, ...}
 */
final class Types
{
    private function __construct()
    {
    }
}
