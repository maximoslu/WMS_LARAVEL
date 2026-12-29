<?php

namespace App\Support;

final class ExperienceIcons
{
    public static function for(string $key): string
    {
        return match ($key) {
            'bronze', 'profile' => 'profile',
            'silver', 'order', 'orders' => 'orders',
            'gold', 'checklist' => 'audit',
            'platinum', 'inventory', 'stock' => 'stock',
            'diamond', 'trace', 'compass', 'explorer' => 'locations',
            'ambassador', 'autonomy' => 'clients',
            'spreadsheet' => 'items',
            'dispatch' => 'dispatches',
            'academy', 'star' => 'academy',
            'operations' => 'operations',
            default => 'module',
        };
    }
}
