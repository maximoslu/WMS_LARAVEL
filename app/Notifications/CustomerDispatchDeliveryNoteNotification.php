<?php

namespace App\Notifications;

use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;

class CustomerDispatchDeliveryNoteNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly GoodsDispatch $dispatch,
        private readonly MerchandiseRequest $merchandiseRequest,
        private readonly string $pdfContent,
        private readonly string $currentStatus,
        private readonly array $channels = ['database', 'mail'],
    ) {}

    public function via(object $notifiable): array
    {
        return array_values(array_filter($this->channels, function (string $channel) use ($notifiable): bool {
            if ($channel === 'mail') {
                $email = $notifiable->email ?? null;

                if (! $email && method_exists($notifiable, 'routeNotificationFor')) {
                    $email = $notifiable->routeNotificationFor('mail');
                }

                return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
            }

            return $channel === 'database';
        }));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $dispatch = $this->dispatch;
        $lines = $dispatch->lines
            ->filter(fn ($line) => $line->loadedUnitsTotal() > 0)
            ->map(fn ($line) => sprintf(
                '%s: %d pallets · %d uds',
                $line->sku ?? $line->item?->sku ?? 'Artículo',
                $line->loadedPallets(),
                $line->loadedUnitsTotal()
            ))
            ->implode('; ');

        $message = (new MailMessage)
            ->markdown('mail.wms-operativo')
            ->subject('Expedición '.$dispatch->dispatchNumber().' · Albarán de salida')
            ->greeting('Mercancía expedida')
            ->line('La mercancía de esta salida se ha expedido. Adjuntamos el albarán definitivo de la expedición.')
            ->line('Solicitud: '.$this->merchandiseRequest->referenceCode())
            ->line('Salida: '.$dispatch->dispatchNumber())
            ->line('Fecha de expedición: '.$dispatch->sent_at?->format('d/m/Y H:i'))
            ->line('Cliente: '.$dispatch->client?->name)
            ->line('Pallets expedidos: '.number_format($dispatch->loadedPalletsCount(), 0, ',', '.'))
            ->line('Resumen de carga: '.$lines)
            ->action('Ver pedido', route('merchandise-requests.show', $this->merchandiseRequest));

        $message->attachData(
            $this->pdfContent,
            $dispatch->dispatchNumber().'.pdf',
            ['mime' => 'application/pdf']
        );

        return $message;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'albaran_salida',
            'title' => 'Expedición '.$this->dispatch->dispatchNumber(),
            'body' => 'El albarán de esta expedición está disponible.',
            'url' => route('merchandise-requests.show', $this->merchandiseRequest),
            'dispatch_number' => $this->dispatch->dispatchNumber(),
            'status' => $this->currentStatus,
            'status_label' => $this->merchandiseRequest->statusLabel(),
            'loaded_pallets' => $this->dispatch->loadedPalletsCount(),
            'delivery_note_sent_at' => Date::now()->toDateTimeString(),
        ];
    }
}
