<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class PortalUpdate extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'type' => 'portal_update'];
    }
}
