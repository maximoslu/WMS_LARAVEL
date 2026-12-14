<?php

namespace App\Services\Items;

use App\Models\Client;
use App\Models\Item;
use App\Models\ItemCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class SaveItemCatalog
{
    /** Call within the transaction that also persists the audit entry. */
    public function save(Item $item, array $attributes, array $validated): array
    {
        $clientId = (int) $attributes['client_id'];
        // Serialize edits in the same catalogue, including the shared namespace with primary SKUs.
        Client::query()->whereKey(array_unique([$clientId, (int) ($item->client_id ?? $clientId)]))
            ->orderBy('id')->lockForUpdate()->get(['id']);
        $previous = $item->exists ? $item->load('codes')->toArray() : [];

        $sku = $attributes['sku'];
        $otherItems = Item::query()->where('client_id', $clientId)
            ->when($item->exists, fn ($query) => $query->whereKeyNot($item->getKey()));

        if ((clone $otherItems)->where('sku', $sku)->exists()
            || ItemCode::query()->where('client_id', $clientId)->where('value_key', ItemCode::key($sku))
                ->when($item->exists, fn ($query) => $query->where('item_id', '!=', $item->getKey()))
                ->exists()) {
            throw ValidationException::withMessages(['sku' => 'Ya existe un artículo con el mismo SKU o código para este cliente.']);
        }

        $catalog = array_replace($item->catalog ?? [], $validated['catalog'] ?? []);
        if (isset($validated['catalog']['shelf_life'])) {
            $catalog['shelf_life'] = array_replace($item->catalog['shelf_life'] ?? [], $validated['catalog']['shelf_life']);
        }
        $catalog = array_filter($catalog, fn ($value) => $value !== null && $value !== []);
        if (isset($catalog['packages'])) {
            $catalog['packages'] = array_map(function (array $package): array {
                if (isset($package['units_per_box'], $package['boxes_per_pallet'])) {
                    $package['units_per_pallet'] = (int) $package['units_per_box'] * (int) $package['boxes_per_pallet'];
                }

                return array_filter($package, fn ($value) => $value !== null);
            }, array_values($catalog['packages']));
        }

        $codes = $validated['codes'] ?? ($item->exists
            ? $item->codes->map->only(['value', 'kind', 'variant', 'packaging'])->all()
            : []);
        $replaceCodes = array_key_exists('codes', $validated) || ($item->exists && (int) $item->client_id !== $clientId);

        $packageNames = collect($catalog['packages'] ?? [])->pluck('name')->all();
        $values = array_map(ItemCode::key(...), array_column($codes, 'value'));
        $primaryReferences = (clone $otherItems)->whereIn('sku', $values)->pluck('sku')->map(ItemCode::key(...));
        $assignedCodes = ItemCode::query()->where('client_id', $clientId)->whereIn('value_key', $values)
            ->when($item->exists, fn ($query) => $query->where('item_id', '!=', $item->getKey()))
            ->pluck('value_key');
        $reservedCodes = $primaryReferences->merge($assignedCodes)->push(ItemCode::key($sku))->flip();

        foreach ($codes as $index => $code) {
            if ($reservedCodes->has(ItemCode::key($code['value']))) {
                throw ValidationException::withMessages(["codes.$index.value" => 'Este código ya identifica un artículo, variante o embalaje de este cliente.']);
            }
            if (isset($code['packaging']) && ! in_array($code['packaging'], $packageNames, true)) {
                throw ValidationException::withMessages(["codes.$index.packaging" => 'Indica el nombre exacto de un embalaje de esta ficha.']);
            }
        }

        if (isset($catalog['net_weight_kg'], $catalog['gross_weight_kg']) && $catalog['gross_weight_kg'] < $catalog['net_weight_kg']) {
            throw ValidationException::withMessages(['catalog.gross_weight_kg' => 'El peso bruto debe ser igual o mayor que el neto.']);
        }

        $item->fill($attributes + ['catalog' => $catalog ?: null])->save();

        if ($replaceCodes) {
            $item->codes()->delete();
            foreach ($codes as $index => $code) {
                try {
                    $item->codes()->create($code + ['client_id' => $clientId]);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(["codes.$index.value" => 'Este código ya está registrado para el cliente.']);
                }
            }
        }
        $item->unsetRelation('codes');

        return $previous;
    }
}
