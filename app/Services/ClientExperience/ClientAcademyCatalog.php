<?php

namespace App\Services\ClientExperience;

use App\Models\ClientAcademyEdition;

final class ClientAcademyCatalog
{
    public function capturePath(array $module): ?string
    {
        $file = $module['capture'] ?? '';
        if (! preg_match('/\A[a-z-]+\.png\z/', $file)) {
            return null;
        }

        $path = resource_path('client-experience/g2-academy-clients/'.$file);

        return is_file($path) ? $path : null;
    }

    public function defaults(): array
    {
        return config('client-academy.modules', []);
    }

    public function published(): array
    {
        $editions = ClientAcademyEdition::query()->get()->keyBy('module');
        $published = [];

        foreach ($this->defaults() as $slug => $module) {
            $edition = $editions->get($slug);
            if ($edition && (! $edition->published || $edition->publish_at?->isFuture())) {
                continue;
            }

            $published[$slug] = $this->applyEdition($module, $edition);
            if ($edition && ! $edition->challenge_published) {
                unset($published[$slug]['challenge']);
            }
        }

        return $published;
    }

    public function applyEdition(array $module, ?ClientAcademyEdition $edition): array
    {
        $content = $edition?->content ?? [];
        foreach (['summary', 'steps'] as $field) {
            $module[$field] = $content[$field] ?? $module[$field];
        }
        $module['editorial_example'] = $content['example'] ?? null;

        if (isset($module['challenge'])) {
            $module['challenge']['title'] = $content['challenge_title'] ?? $module['challenge']['title'];
            $module['challenge']['editorial_example'] = $content['challenge_example'] ?? null;
        }

        return $module;
    }
}
