<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

final class AcademyCatalog
{
    public const DEPARTMENTS = [
        Role::ADMINISTRACION => 'Administración',
        Role::ALMACEN => 'Almacén',
    ];

    public const TOPICS = [
        'catalogo' => ['label' => 'Datos maestros', 'icon' => 'items'],
        'entradas' => ['label' => 'Entradas', 'icon' => 'pallets'],
        'stock' => ['label' => 'Stock e inventario', 'icon' => 'stock'],
        'salidas' => ['label' => 'Pedidos y salidas', 'icon' => 'orders'],
        'seguimiento' => ['label' => 'Seguimiento e incidencias', 'icon' => 'notifications'],
        'pda' => ['label' => 'Terminal PDA', 'icon' => 'module'],
    ];

    public static function allows(?User $user): bool
    {
        return $user?->active
            && $user->portal_permissions === null
            && ! $user->hasRole(Role::CLIENTE)
            && ($user->hasRole(Role::ALMACEN) || $user->canAccessRole(Role::ALMACEN));
    }

    /** @return array<string, array> */
    public function guides(User $user, bool $terminal = false): array
    {
        if (! self::allows($user)) {
            return [];
        }

        $departments = $terminal || ! $user->canAccessRole(Role::ADMINISTRACION)
            ? [Role::ALMACEN]
            : array_keys(self::DEPARTMENTS);

        $visible = [];
        $permissions = array_fill_keys($departments, true);
        $images = require resource_path('academy/images.php');
        foreach ($departments as $department) {
            $entries = require resource_path("academy/{$department}.php");
            foreach ($entries as $slug => $guide) {
                $allowed = $permissions[$guide['access']] ??= $user->canAccessRole($guide['access']);
                $availableOnTerminal = $guide['route'] === 'pda.terminal' || ($guide['show_on_terminal'] ?? false);
                if (! $allowed || ($terminal && ! $availableOnTerminal)) {
                    continue;
                }

                $visible[$slug] = [
                    ...$guide,
                    'slug' => $slug,
                    'department' => $department,
                    'topic' => $this->topic($slug, $guide['route']),
                    'image' => $images[$slug] ?? null,
                ];
            }
        }

        return $visible;
    }

    public function matches(string $query, string ...$values): bool
    {
        $tokens = Str::of($query)->ascii()->lower()->split('/[^a-z0-9]+/', -1, PREG_SPLIT_NO_EMPTY);
        $haystack = Str::lower(Str::ascii(implode(' ', $values)));

        return $tokens->every(fn (string $token): bool => str_contains($haystack, $token));
    }

    private function topic(string $slug, string $route): string
    {
        return match (true) {
            in_array($slug, ['portal-cliente', 'trazabilidad', 'incidencias-administracion', 'diferencias-incidencias'], true) => 'seguimiento',
            Str::startsWith($route, ['clients.', 'items.']) => 'catalogo',
            Str::startsWith($route, ['goods-receipts.', 'inbound-notices.']) => 'entradas',
            Str::startsWith($route, ['stock.', 'locations.', 'traceability.logistic-units.']) => 'stock',
            Str::startsWith($route, 'pda.') => 'pda',
            default => 'salidas',
        };
    }

    /** @return array<string, string> */
    public function context(User $user, ?string $route): array
    {
        $links = match ($route) {
            'merchandise-requests.import.index' => ['importar-pedidos' => 'Cómo importar pedidos desde Excel o CSV'],
            'merchandise-requests.create' => ['pedidos-salida' => 'Cómo crear un pedido de salida'],
            'merchandise-requests.index', 'merchandise-requests.show', 'dispatches.requests.show' => [
                'preparacion-pedidos' => 'Cómo preparar un pedido',
                'expediciones-parciales' => 'Cómo realizar una expedición parcial',
            ],
            'goods-receipts.create', 'goods-receipts.index', 'goods-receipts.show' => [
                'pedidos-entrada' => 'Cómo registrar una entrada',
                'recepcion-mercancia' => 'Cómo recibir mercancía',
            ],
            'stock.index' => ['consulta-stock' => 'Cómo interpretar el stock', 'identificar-partidas' => 'Cómo identificar una partida'],
            'stock.relocations.create' => ['reubicaciones' => 'Cómo reubicar mercancía'],
            'stock.inventory.index', 'stock.counts.index' => ['inventarios-almacen' => 'Cómo realizar un inventario'],
            'delivery-notes.management.index', 'delivery-notes.archive.review' => ['albaranes' => 'Cómo consultar y descargar albaranes'],
            'dispatches.index', 'dispatches.show' => ['carga-expedicion' => 'Cómo cargar y expedir', 'expediciones-parciales' => 'Cómo realizar una expedición parcial'],
            default => [],
        };

        return $links === [] ? [] : array_intersect_key($links, $this->guides($user));
    }
}
