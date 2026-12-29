<?php

namespace App\Services\ClientExperience;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ExperienceProgressConfiguration
{
    private const TABLE = 'client_experience_configurations';

    public function __construct(private readonly AuditLogService $audit) {}

    public function read(User $actor): array
    {
        $this->administrator($actor);

        return $this->current();
    }

    /** Internal rules used by the progress reader and award pipeline. */
    public function current(): array
    {
        $settings = DB::table(self::TABLE)->where('id', 1)->value('settings');

        return $this->fromStorage($settings);
    }

    public static function revision(array $settings): string
    {
        return hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR));
    }

    public function update(User $actor, array $settings, ?string $expectedRevision = null): array
    {
        $actor = $this->administrator($actor);
        $changes = $this->validate($settings);

        return DB::transaction(function () use ($actor, $changes, $expectedRevision): array {
            $row = DB::table(self::TABLE)->where('id', 1)->lockForUpdate()->first();
            abort_unless($row, 503);
            $previous = $this->fromStorage($row->settings);
            if ($expectedRevision !== null && $expectedRevision !== self::revision($previous)) {
                throw ValidationException::withMessages(['revision' => 'La configuración cambió. Revisa los valores vigentes antes de guardar.']);
            }
            $next = array_replace($previous, $changes);
            $next['scores'] = array_replace($previous['scores'], $changes['scores'] ?? []);
            if ($next == $previous) {
                return $next;
            }

            DB::table(self::TABLE)->where('id', 1)->update([
                'settings' => json_encode($next, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $this->audit->record(
                event: 'client_experience_configuration_updated',
                module: 'client_experience',
                description: 'Configuración de puntos, niveles o logros del portal actualizada.',
                user: $actor,
                oldValues: $previous,
                newValues: $next,
            );

            return $next;
        }, 3);
    }

    private function administrator(User $actor): User
    {
        $current = User::query()->with('role')->find($actor->id);
        abort_unless($current?->active && $current->client_id === null && $current->isSuperAdmin(), 403);

        return $current;
    }

    private function fromStorage(?string $settings): array
    {
        return array_replace(
            ExperienceProgressCatalog::defaults(),
            $settings === null ? [] : json_decode($settings, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    private function validate(array $settings): array
    {
        if (array_diff(array_keys($settings), ['enabled', 'scores', 'levels', 'achievements']) !== []) {
            throw ValidationException::withMessages(['settings' => 'Hay campos de configuración desconocidos.']);
        }

        $keys = array_column(ExperienceProgressCatalog::LEVELS, 'key');
        $actions = array_keys(ExperienceProgressCatalog::SCORES);
        $data = Validator::make($settings, [
            'enabled' => ['sometimes', 'required', 'boolean'],
            'scores' => ['sometimes', 'array:'.implode(',', $actions)],
            'scores.*' => ['required', 'integer', 'between:0,1000'],
            'levels' => ['sometimes', 'required', 'array', 'list', 'size:6'],
            'levels.*' => ['required', 'array:key,label,minimum,icon'],
            'levels.*.key' => ['required', Rule::in($keys), 'distinct'],
            'levels.*.label' => ['required', 'string', 'max:80'],
            'levels.*.minimum' => ['required', 'integer', 'between:0,1000000'],
            'levels.*.icon' => ['required', 'string', 'regex:/\A[a-z][a-z0-9_-]{0,31}\z/'],
            'achievements' => ['sometimes', 'array', 'list', 'max:40'],
            'achievements.*' => ['required', 'array:key,label,description,icon,criterion,action,source,threshold,points,active'],
            'achievements.*.key' => ['required', 'string', 'regex:/\A[a-z][a-z0-9_-]{0,47}\z/', 'distinct'],
            'achievements.*.label' => ['required', 'string', 'max:80'],
            'achievements.*.description' => ['required', 'string', 'max:240'],
            'achievements.*.icon' => ['required', 'string', 'regex:/\A[a-z][a-z0-9_-]{0,31}\z/'],
            'achievements.*.criterion' => ['required', 'string', 'max:240'],
            'achievements.*.action' => ['present', 'nullable', Rule::in($actions)],
            'achievements.*.source' => ['nullable', 'string', 'max:100'],
            'achievements.*.threshold' => ['required', 'integer', 'between:1,1000000'],
            'achievements.*.points' => ['sometimes', 'required', 'integer', 'between:0,300'],
            'achievements.*.active' => ['required', 'boolean'],
        ])->validate();

        if (isset($data['enabled'])) {
            $data['enabled'] = (bool) $data['enabled'];
        }
        if (isset($data['scores'])) {
            $data['scores'] = array_map('intval', $data['scores']);
        }
        if (isset($data['levels'])) {
            $data['levels'] = $this->levels($data['levels'], $keys);
        }
        if (isset($data['achievements'])) {
            foreach ($data['achievements'] as $index => &$achievement) {
                $action = $achievement['action'];
                $source = $achievement['source'] ?? null;
                if ($source !== null && ($action === null || ExperienceProgressCatalog::limits($action, $source) === null)) {
                    throw ValidationException::withMessages(["achievements.$index.source" => 'Indica una fuente válida para la acción elegida.']);
                }
                if ($source !== null && (int) $achievement['threshold'] !== 1) {
                    throw ValidationException::withMessages(["achievements.$index.threshold" => 'Una fuente concreta sólo puede acreditarse una vez.']);
                }
                $achievement['source'] = $source;
                $achievement['threshold'] = (int) $achievement['threshold'];
                $achievement['points'] = (int) ($achievement['points'] ?? 0);
                $achievement['active'] = (bool) $achievement['active'];
            }
            unset($achievement);
        }

        return $data;
    }

    private function levels(array $levels, array $keys): array
    {
        if (array_column($levels, 'key') !== $keys || (int) $levels[0]['minimum'] !== 0) {
            throw ValidationException::withMessages(['levels' => 'Conserva el orden de los seis niveles y el inicio de Bronce en 0.']);
        }

        $minimum = -1;
        foreach ($levels as $index => &$level) {
            $level['minimum'] = (int) $level['minimum'];
            if ($level['minimum'] <= $minimum) {
                throw ValidationException::withMessages(["levels.$index.minimum" => 'El umbral debe superar al nivel anterior.']);
            }
            $minimum = $level['minimum'];
        }
        unset($level);

        return $levels;
    }
}
