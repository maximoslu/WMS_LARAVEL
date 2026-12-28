<?php

namespace App\Services;

use App\Exceptions\BrevoMailConfigurationException;
use App\Exceptions\PermanentNotificationDeliveryException;
use App\Exceptions\TransientNotificationDeliveryException;
use App\Models\AccessRequest;
use App\Models\Role;
use App\Models\StockAlertEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class BrevoMailService
{
    public function isConfigured(): bool
    {
        return filled((string) config('services.brevo.key'))
            && filled((string) config('mail.from.address'))
            && filled((string) config('mail.from.name'));
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function assertConfigured(): void
    {
        if (! filled((string) config('services.brevo.key'))) {
            throw new BrevoMailConfigurationException('Falta configurar BREVO_API_KEY para el envio de correo.');
        }

        if (! filled((string) config('mail.from.address'))) {
            throw new BrevoMailConfigurationException('Falta configurar MAIL_FROM_ADDRESS para el envio de correo.');
        }

        if (! filled((string) config('mail.from.name'))) {
            throw new BrevoMailConfigurationException('Falta configurar MAIL_FROM_NAME para el envio de correo.');
        }
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function sendPasswordReset(string $recipientEmail, string $resetUrl, ?string $idempotencyKey = null): ?string
    {
        return $this->send(
            toEmails: $recipientEmail,
            subject: 'Restablecer contrasena - MAXIMO WMS',
            htmlView: 'emails.brevo.password-reset',
            data: [
                'resetUrl' => $resetUrl,
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function sendAccessRequestNotification(
        AccessRequest $accessRequest,
        ?array $recipientEmails = null,
        ?string $idempotencyKey = null,
    ): ?string {
        $recipientEmails ??= $this->accessRequestNotificationRecipients();

        return $this->send(
            toEmails: $recipientEmails,
            subject: 'MAXIMO WMS - Nueva solicitud de acceso',
            htmlView: 'emails.brevo.access-request-submitted',
            data: [
                'accessRequest' => $accessRequest,
                'reviewUrl' => route('access-requests.index'),
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /** @return list<string> */
    public function accessRequestNotificationRecipients(): array
    {
        $recipientEmails = User::query()
            ->where('active', true)
            ->whereHas('role', fn ($query) => $query->whereIn('slug', [
                Role::SUPERADMIN,
                Role::ADMINISTRACION,
            ]))
            ->pluck('email')
            ->filter(fn (?string $email) => filled($email))
            ->map(fn (string $email) => Str::lower(trim($email)))
            ->unique()
            ->values()
            ->all();

        if ($recipientEmails === []) {
            $fallbackEmail = Str::lower(trim((string) config('wms.access_request_notification_email')));

            if (filled($fallbackEmail)) {
                $recipientEmails = [$fallbackEmail];
            }
        }

        return $recipientEmails;
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function sendAccessRequestApproved(
        AccessRequest $accessRequest,
        ?string $recipientEmail = null,
        ?string $idempotencyKey = null,
    ): ?string {
        return $this->send(
            toEmails: $recipientEmail ?? $accessRequest->email,
            subject: 'MAXIMO WMS - Tu acceso ha sido aprobado',
            htmlView: 'emails.brevo.access-request-approved',
            data: [
                'accessRequest' => $accessRequest,
                'loginUrl' => route('login'),
                'resetUrl' => route('password.request'),
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function sendAccessRequestRejected(
        AccessRequest $accessRequest,
        ?string $recipientEmail = null,
        ?string $idempotencyKey = null,
    ): ?string {
        return $this->send(
            toEmails: $recipientEmail ?? $accessRequest->email,
            subject: 'MAXIMO WMS - Solicitud de acceso revisada',
            htmlView: 'emails.brevo.access-request-rejected',
            data: [
                'accessRequest' => $accessRequest,
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @throws BrevoMailConfigurationException
     */
    public function sendTestMail(string $recipientEmail): void
    {
        $this->send(
            toEmails: $recipientEmail,
            subject: 'MAXIMO WMS - Prueba de correo',
            htmlView: 'emails.brevo.test-mail',
            data: [
                'sentAt' => now()->format('Y-m-d H:i:s'),
                'mailer' => 'brevo-api',
            ],
        );
    }

    /** @param list<string> $recipientEmails */
    public function sendStockAlert(StockAlertEvent $event, array $recipientEmails, ?string $idempotencyKey = null): ?string
    {
        $event->loadMissing(['client', 'item', 'rule']);

        return $this->send(
            toEmails: $recipientEmails,
            subject: sprintf('MAXIMO WMS - Alerta de stock %s - %s', strtoupper($event->severity), $event->item?->sku),
            htmlView: 'emails.brevo.stock-alert',
            data: [
                'event' => $event,
                'stockUrl' => route('stock.index', [
                    'client_id' => $event->client_id,
                    'item_id' => $event->item_id,
                ]),
                'evaluatedAt' => $event->triggered_at,
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Sends a fully rendered notification email through the Brevo transactional API.
     *
     * @param  string|list<string>  $toEmails
     * @param  list<array{content: string, name: string}>  $attachments
     * @param  array{sender?: array{email: string, name?: string}, replyTo?: array{email: string, name?: string}, cc?: list<array{email: string, name?: string}>, bcc?: list<array{email: string, name?: string}>}  $messageOptions
     *
     * @throws BrevoMailConfigurationException
     */
    public function sendHtmlMessage(
        string|array $toEmails,
        string $subject,
        string $htmlContent,
        array $attachments = [],
        ?string $idempotencyKey = null,
        array $messageOptions = [],
    ): ?string {
        $this->assertConfigured();

        $recipients = $this->recipients($toEmails);

        if ($recipients === []) {
            throw new PermanentNotificationDeliveryException('No hay destinatarios validos para el envio de correo.');
        }

        $payload = [
            'sender' => $messageOptions['sender'] ?? [
                'email' => (string) config('mail.from.address'),
                'name' => (string) config('mail.from.name'),
            ],
            'to' => $recipients,
            'subject' => $subject,
            'htmlContent' => $htmlContent,
            'textContent' => trim(preg_replace('/\s+/', ' ', strip_tags($htmlContent)) ?? ''),
            'headers' => $idempotencyKey === null ? [] : [
                'idempotencyKey' => $idempotencyKey,
            ],
        ];

        if ($attachments !== []) {
            $payload['attachment'] = $attachments;
        }

        foreach (['replyTo', 'cc', 'bcc'] as $option) {
            if (filled($messageOptions[$option] ?? null)) {
                $payload[$option] = $messageOptions[$option];
            }
        }

        return $this->sendPayload($payload);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws BrevoMailConfigurationException
     */
    private function send(
        string|array $toEmails,
        string $subject,
        string $htmlView,
        array $data,
        ?string $idempotencyKey = null,
    ): ?string {
        $this->assertConfigured();

        return $this->sendHtmlMessage(
            toEmails: $toEmails,
            subject: $subject,
            htmlContent: View::make($htmlView, $data)->render(),
            idempotencyKey: $idempotencyKey,
        );
    }

    /** @return list<array{email: string}> */
    private function recipients(string|array $toEmails): array
    {
        return collect(is_array($toEmails) ? $toEmails : [$toEmails])
            ->filter(fn (?string $email) => filled($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false)
            ->map(fn (string $email): array => ['email' => Str::lower(trim($email))])
            ->unique('email')
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $payload */
    private function sendPayload(array $payload): ?string
    {
        $response = Http::baseUrl((string) config('services.brevo.base_url'))
            ->acceptJson()
            ->withHeaders([
                'api-key' => (string) config('services.brevo.key'),
            ])
            ->post('/smtp/email', $payload);

        if ($response->failed()) {
            $isDuplicate = $response->status() === 400
                && isset($payload['headers']['idempotencyKey'])
                && $response->json('code') === 'duplicate_parameter'
                && $response->json('message') === 'Email for the idempotency key has already been processed';

            if ($isDuplicate) {
                return 'duplicate-idempotency-key';
            }

            $message = sprintf('Brevo API devolvio error al enviar el correo. HTTP %s.', $response->status());

            if ($response->status() === 408 || $response->status() === 425 || $response->status() === 429 || $response->serverError()) {
                throw new TransientNotificationDeliveryException($message);
            }

            throw new PermanentNotificationDeliveryException($message);
        }

        return is_string($response->json('messageId')) ? $response->json('messageId') : null;
    }
}
