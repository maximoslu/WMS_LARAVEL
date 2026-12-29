<?php

namespace App\Support;

use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;

final class MerchandiseRequestCsv
{
    public const OFFICE_HEADERS = ['Pedido', 'Fecha', 'Estado', 'Cliente'];

    public const MAX_SELECTED = 50;

    public static function officeRow(MerchandiseRequest $order): array
    {
        return [$order->referenceCode(), $order->submittedAt()?->format('Y-m-d H:i'), $order->statusLabel(), $order->client?->name];
    }

    public static function maySelect(User $user, int $clientId): bool
    {
        return $clientId > 0 && $user->active && $user->canAccessRole(Role::ADMINISTRACION)
            && ($user->client_id === null || (int) $user->client_id === $clientId);
    }
}
