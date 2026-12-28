<?php

namespace Tests\Feature;

use App\Exceptions\PermanentNotificationDeliveryException;
use App\Exceptions\TransientNotificationDeliveryException;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Notifications\NotificationDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BrevoNotificationMailServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_mail_notification_uses_brevo_api_and_preserves_rendered_content_and_attachment(): void
    {
        $this->configureBrevo();
        Mail::fake();
        Http::fake(['https://brevo.example.test/v3/smtp/email' => Http::response(['messageId' => 'brevo-notification-1'], 201)]);
        $recipient = User::factory()->create(['email' => 'client@example.test']);

        app(NotificationDeliveryService::class)->deliverToUser(
            'test.notification',
            'test_source',
            1,
            'v1',
            $recipient,
            ['mail'],
            fn (array $channels) => new RenderedTestMailNotification($channels),
        );

        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return $request->url() === 'https://brevo.example.test/v3/smtp/email'
                && $request->hasHeader('api-key', 'test-brevo-key')
                && $payload['to'] === [['email' => 'client@example.test']]
                && $payload['subject'] === 'Asunto de prueba'
                && str_contains($payload['htmlContent'], 'Contenido de prueba')
                && ($payload['attachment'][0] ?? null) === [
                    'content' => base64_encode('contenido-pdf'),
                    'name' => 'documento.pdf',
                ]
                && filled($payload['headers']['idempotencyKey'] ?? null);
        });
        Mail::assertNothingOutgoing();

        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->status);
        $this->assertSame('brevo-notification-1', $delivery->provider_message_id);
        $this->assertSame(1, $delivery->attempts);
    }

    public function test_on_demand_mail_notification_uses_anonymous_notifiable_and_brevo_api(): void
    {
        $this->configureBrevo();
        Http::fake(['https://brevo.example.test/v3/smtp/email' => Http::response(['messageId' => 'brevo-notification-2'], 201)]);

        app(NotificationDeliveryService::class)->deliverToEmail(
            'test.notification.external',
            'test_source',
            2,
            'v1',
            'external@example.test',
            fn (array $channels) => new RenderedTestMailNotification($channels),
        );

        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return $payload['to'] === [['email' => 'external@example.test']]
                && str_contains($payload['htmlContent'], 'Destinatario externo');
        });
        $this->assertDatabaseHas('notification_deliveries', [
            'type' => 'test.notification.external',
            'status' => NotificationDelivery::STATUS_SENT,
        ]);
    }

    public function test_default_preserves_laravel_mail_when_the_brevo_key_is_present(): void
    {
        config([
            'services.brevo.key' => 'test-brevo-key',
            'services.brevo.notification_mail_enabled' => false,
        ]);
        NotificationFacade::fake();
        Http::preventStrayRequests();
        Http::fake();
        $recipient = User::factory()->create(['email' => 'client@example.test']);

        app(NotificationDeliveryService::class)->deliverToUser(
            'test.notification.laravel',
            'test_source',
            3,
            'v1',
            $recipient,
            ['mail'],
            fn (array $channels) => new RenderedTestMailNotification($channels),
        );

        NotificationFacade::assertSentTo(
            $recipient,
            RenderedTestMailNotification::class,
            fn (Notification $notification, array $channels): bool => $channels === ['mail'],
        );
        Http::assertNothingSent();
        $this->assertNull(NotificationDelivery::query()->sole()->provider_message_id);
    }

    #[TestWith([201, ['messageId' => 'brevo-notification-retry'], 'brevo-notification-retry'])]
    #[TestWith([
        400,
        [
            'code' => 'duplicate_parameter',
            'message' => 'Email for the idempotency key has already been processed',
        ],
        'duplicate-idempotency-key',
    ])]
    public function test_transient_errors_retry_with_the_same_provider_key_and_do_not_use_laravel_mail(
        int $retryStatus,
        array $retryResponse,
        string $providerMessageId,
    ): void {
        $this->configureBrevo();
        NotificationFacade::fake();
        Http::fake([
            'https://brevo.example.test/v3/smtp/email' => Http::sequence()
                ->pushStatus(503)
                ->push($retryResponse, $retryStatus),
        ]);
        $deliveries = app(NotificationDeliveryService::class);
        $send = fn () => $deliveries->deliverToEmail(
            'test.notification.retry',
            'test_source',
            4,
            'v1',
            'external@example.test',
            fn (array $channels) => new RenderedTestMailNotification($channels),
        );

        try {
            $send();
            $this->fail('Se esperaba un fallo temporal del proveedor.');
        } catch (TransientNotificationDeliveryException) {
            $this->assertSame(NotificationDelivery::STATUS_FAILED, NotificationDelivery::query()->sole()->status);
        }
        $send();
        $send();

        Http::assertSentCount(2);
        NotificationFacade::assertNothingSent();
        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame([
            $delivery->provider_idempotency_key,
            $delivery->provider_idempotency_key,
        ], Http::recorded()->map(fn (array $record): string => $record[0]->data()['headers']['idempotencyKey'])->all());
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->status);
        $this->assertSame($providerMessageId, $delivery->provider_message_id);
        $this->assertSame(2, $delivery->attempts);
    }

    public function test_duplicate_parameter_for_another_field_does_not_confirm_delivery(): void
    {
        $this->configureBrevo();
        NotificationFacade::fake();
        Http::fake([
            'https://brevo.example.test/v3/smtp/email' => Http::response([
                'code' => 'duplicate_parameter',
                'message' => 'Duplicate recipient parameter: external@example.test',
            ], 400),
        ]);

        try {
            app(NotificationDeliveryService::class)->deliverToEmail(
                'test.notification.invalid',
                'test_source',
                6,
                'v1',
                'external@example.test',
                fn (array $channels) => new RenderedTestMailNotification($channels),
            );
            $this->fail('Se esperaba un rechazo definitivo del proveedor.');
        } catch (PermanentNotificationDeliveryException $exception) {
            $this->assertStringContainsString('HTTP 400', $exception->getMessage());
        }

        Http::assertSentCount(1);
        NotificationFacade::assertNothingSent();
        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame(NotificationDelivery::STATUS_FAILED, $delivery->status);
        $this->assertNull($delivery->provider_message_id);
        $this->assertStringNotContainsString('external@example.test', $delivery->last_error);
    }

    private function configureBrevo(): void
    {
        Http::preventStrayRequests();

        config([
            'services.brevo.key' => 'test-brevo-key',
            'services.brevo.notification_mail_enabled' => true,
            'services.brevo.base_url' => 'https://brevo.example.test/v3',
            'mail.from.address' => 'system@example.test',
            'mail.from.name' => 'MAXIMO WMS',
        ]);
    }
}

class RenderedTestMailNotification extends Notification
{
    public function __construct(private readonly array $channels) {}

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Asunto de prueba')
            ->greeting('Hola')
            ->line('Contenido de prueba')
            ->line($notifiable instanceof AnonymousNotifiable ? 'Destinatario externo' : 'Usuario WMS')
            ->attachData('contenido-pdf', 'documento.pdf', ['mime' => 'application/pdf']);
    }
}
