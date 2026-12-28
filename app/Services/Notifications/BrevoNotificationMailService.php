<?php

namespace App\Services\Notifications;

use App\Exceptions\PermanentNotificationDeliveryException;
use App\Services\BrevoMailService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class BrevoNotificationMailService
{
    public function __construct(
        private readonly BrevoMailService $brevo,
    ) {}

    /**
     * Render an existing Laravel mail notification and send it with the
     * configured Brevo transactional API instead of the Laravel SMTP channel.
     */
    public function send(
        object $notifiable,
        object $notification,
        string $recipientEmail,
        ?string $idempotencyKey = null,
    ): ?string {
        if (method_exists($notification, 'via') && ! in_array('mail', $notification->via($notifiable), true)) {
            return null;
        }

        if (method_exists($notification, 'shouldSend') && ! $notification->shouldSend($notifiable, 'mail')) {
            return null;
        }

        if (! method_exists($notification, 'toMail')) {
            throw new PermanentNotificationDeliveryException('La notificacion no define un mensaje de correo compatible.');
        }

        $message = $notification->toMail($notifiable);

        if (! $message instanceof MailMessage) {
            throw new PermanentNotificationDeliveryException('La notificacion no devuelve un MailMessage compatible.');
        }

        return $this->brevo->sendHtmlMessage(
            toEmails: $recipientEmail,
            subject: filled($message->subject)
                ? (string) $message->subject
                : Str::title(Str::snake(class_basename($notification), ' ')),
            htmlContent: (string) $message->render(),
            attachments: $this->attachments($message),
            idempotencyKey: $idempotencyKey,
            messageOptions: $this->messageOptions($message),
        );
    }

    /** @return list<array{content: string, name: string}> */
    private function attachments(MailMessage $message): array
    {
        $attachments = [];

        foreach ($message->rawAttachments as $attachment) {
            $attachments[] = $this->encodedAttachment(
                (string) $attachment['data'],
                (string) $attachment['name'],
            );
        }

        foreach ($message->attachments as $attachment) {
            $file = $attachment['file'] ?? null;

            if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
                throw new PermanentNotificationDeliveryException('No se puede leer un adjunto de la notificacion.');
            }

            $contents = file_get_contents($file);

            if ($contents === false) {
                throw new PermanentNotificationDeliveryException('No se puede leer un adjunto de la notificacion.');
            }

            $options = $attachment['options'] ?? [];
            $attachments[] = $this->encodedAttachment(
                $contents,
                (string) ($options['as'] ?? basename($file)),
            );
        }

        return $attachments;
    }

    /** @return array{content: string, name: string} */
    private function encodedAttachment(string $contents, string $name): array
    {
        return [
            'content' => base64_encode($contents),
            'name' => $name,
        ];
    }

    /**
     * @return array{sender?: array{email: string, name?: string}, replyTo?: array{email: string, name?: string}, cc?: list<array{email: string, name?: string}>, bcc?: list<array{email: string, name?: string}>}
     */
    private function messageOptions(MailMessage $message): array
    {
        $options = [];

        if (isset($message->from[0]) && filter_var($message->from[0], FILTER_VALIDATE_EMAIL) !== false) {
            $options['sender'] = $this->address($message->from[0], $message->from[1] ?? null);
        }

        $replyTo = $this->addresses($message->replyTo);

        if ($replyTo !== []) {
            $options['replyTo'] = $replyTo[0];
        }

        foreach (['cc', 'bcc'] as $field) {
            $addresses = $this->addresses($message->{$field});

            if ($addresses !== []) {
                $options[$field] = $addresses;
            }
        }

        return $options;
    }

    /** @param array<int, array{0: string, 1?: string|null}> $addresses
     * @return list<array{email: string, name?: string}>
     */
    private function addresses(array $addresses): array
    {
        return collect($addresses)
            ->filter(fn (array $address): bool => filter_var($address[0] ?? null, FILTER_VALIDATE_EMAIL) !== false)
            ->map(fn (array $address): array => $this->address($address[0], $address[1] ?? null))
            ->values()
            ->all();
    }

    /** @return array{email: string, name?: string} */
    private function address(string $email, ?string $name): array
    {
        return array_filter([
            'email' => $email,
            'name' => filled($name) ? $name : null,
        ]);
    }
}
