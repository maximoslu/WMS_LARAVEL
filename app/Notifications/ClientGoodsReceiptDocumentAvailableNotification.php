<?php

namespace App\Notifications;

use App\Models\GoodsReceipt;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Support\GoodsReceipts\DocumentDisplayNamer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class ClientGoodsReceiptDocumentAvailableNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly GoodsReceipt $receipt,
        private readonly array $channels = ['database', 'mail'],
    ) {}

    public function via(object $notifiable): array
    {
        // Anonymous (on-demand) notifiables are raw email addresses, not
        // platform users: they have no database notification inbox to write to.
        $isAnonymous = $notifiable instanceof AnonymousNotifiable;

        return array_values(array_filter($this->channels, function (string $channel) use ($notifiable, $isAnonymous): bool {
            if ($channel === 'mail') {
                $address = $notifiable->routeNotificationFor('mail', $this);

                return filter_var(is_array($address) ? ($address[0] ?? null) : $address, FILTER_VALIDATE_EMAIL) !== false;
            }

            return $channel === 'database' && ! $isAnonymous;
        }));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $receipt = $this->receipt;
        $documentName = DocumentDisplayNamer::baseName($receipt);
        $isAnonymous = $notifiable instanceof AnonymousNotifiable;
        $hasIncident = $receipt->hasIncident();

        if ($receipt->notify_on_confirmation === true
            && app(GoodsReceiptDocumentStorage::class)->resolveDisk($receipt->document_path) === null) {
            $message = (new MailMessage)
                ->markdown('mail.wms-operativo')
                ->subject('Entrada confirmada #'.$receipt->id)
                ->greeting('Mercancía recibida')
                ->line('La entrada de mercancía se ha confirmado.')
                ->line('Referencia: '.($receipt->receipt_number ?: '#'.$receipt->id))
                ->line('Fecha de recepción: '.$receipt->received_at?->format('d/m/Y'));
            if ($hasIncident) {
                $message->line('Incidencia: '.($receipt->incident_notes ?: 'Hay una incidencia registrada en esta entrada.'));
            }

            return $isAnonymous
                ? $message
                : $message->action('Abrir el portal', route('dashboard'));
        }

        $downloadUrl = URL::temporarySignedRoute(
            'client-goods-receipts.signed-download',
            now()->addDays(15),
            ['goodsReceipt' => $receipt],
        );

        $message = (new MailMessage)
            ->markdown('mail.wms-operativo')
            ->subject(($hasIncident ? 'Albarán disponible con incidencia' : 'Nuevo albarán disponible').' - Entrada #'.$receipt->id)
            ->greeting('Hola,')
            ->line($hasIncident
                ? 'Hay un nuevo albarán disponible en WMS para tu mercancía. Se ha registrado una incidencia en la entrada.'
                : 'Hay un nuevo albarán disponible en WMS para tu mercancía.')
            ->line('Cliente: '.($receipt->client?->name ?? ''))
            ->line('Proveedor: '.($receipt->supplier?->name ?: 'Sin proveedor'))
            ->line('Fecha de entrada: '.(optional($receipt->received_at)->format('d/m/Y') ?: 'Pendiente'))
            ->line('Entrada: '.$documentName);

        if ($hasIncident) {
            $message
                ->error()
                ->line('Incidencia: '.($receipt->incident_notes ?: 'Hay una incidencia registrada en esta entrada.'));
        }

        $message
            ->action('Descargar albaran', $downloadUrl)
            ->line('El enlace de descarga es privado y caduca en 15 dias.');

        if (! $isAnonymous) {
            return $message->line('Tambien puedes consultarlo desde tu panel de cliente en "ALBARANES".');
        }

        // External recipients are not WMS users, so a login-gated portal link
        // would be a dead end for them: attach the document directly instead.
        $document = app(GoodsReceiptDocumentStorage::class)->read($receipt);

        if ($document === null) {
            return $message->line('El documento no esta disponible para adjuntar en este momento.');
        }

        $extension = pathinfo((string) $document['original_name'], PATHINFO_EXTENSION);
        $attachmentName = $documentName.($extension !== '' ? '.'.$extension : '');

        return $message
            ->line('Adjuntamos el documento en este correo.')
            ->attachData($document['contents'], $attachmentName, [
                'mime' => $document['mime'] ?: 'application/octet-stream',
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $receipt = $this->receipt;

        if ($receipt->notify_on_confirmation === true
            && app(GoodsReceiptDocumentStorage::class)->resolveDisk($receipt->document_path) === null) {
            return [
                'type' => 'goods_receipt_confirmed',
                'title' => 'Entrada confirmada',
                'body' => 'Se ha confirmado la entrada #'.$receipt->id.'.',
                'url' => route('dashboard'),
                'goods_receipt_id' => $receipt->id,
                'received_at' => $receipt->received_at?->toDateString(),
                'has_incident' => $receipt->hasIncident(),
            ];
        }

        return [
            'type' => 'goods_receipt_document_available',
            'title' => $receipt->hasIncident() ? 'Albarán disponible con incidencia' : 'Nuevo albarán disponible',
            'body' => sprintf(
                $receipt->hasIncident()
                    ? 'Entrada #%d de %s ya tiene albarán disponible con una incidencia registrada.'
                    : 'Entrada #%d de %s ya tiene albarán disponible en ALBARANES.',
                $receipt->id,
                $receipt->supplier?->name ?: 'proveedor sin especificar'
            ),
            'url' => route('client-goods-receipts.index'),
            'goods_receipt_id' => $receipt->id,
            'received_at' => $receipt->received_at?->toDateString(),
            'has_incident' => $receipt->hasIncident(),
            'incident_notes' => $receipt->hasIncident() ? $receipt->incident_notes : null,
        ];
    }
}
