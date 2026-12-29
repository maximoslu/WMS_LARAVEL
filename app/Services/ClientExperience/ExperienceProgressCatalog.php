<?php

namespace App\Services\ClientExperience;

final class ExperienceProgressCatalog
{
    public const ACTION_LABELS = [
        'profile_completed' => 'Perfil completado',
        'first_correct_order' => 'Primer pedido correcto',
        'correct_order' => 'Pedido gestionado correctamente',
        'module_completed' => 'Módulo completado',
        'assessment_passed' => 'Evaluación superada',
        'first_import' => 'Primera importación',
        'challenge_completed' => 'Reto formativo completado',
        'constructive_suggestion' => 'Sugerencia constructiva',
    ];

    public const SCORES = [
        'profile_completed' => 50,
        'first_correct_order' => 100,
        'correct_order' => 20,
        'module_completed' => 50,
        'assessment_passed' => 100,
        'first_import' => 75,
        'challenge_completed' => 150,
        'constructive_suggestion' => 25,
    ];

    public const LEVELS = [
        ['key' => 'bronze', 'label' => 'Bronce', 'minimum' => 0, 'icon' => 'bronze'],
        ['key' => 'silver', 'label' => 'Plata', 'minimum' => 250, 'icon' => 'silver'],
        ['key' => 'gold', 'label' => 'Oro', 'minimum' => 500, 'icon' => 'gold'],
        ['key' => 'platinum', 'label' => 'Platino', 'minimum' => 1000, 'icon' => 'platinum'],
        ['key' => 'diamond', 'label' => 'Diamante', 'minimum' => 2500, 'icon' => 'diamond'],
        ['key' => 'ambassador', 'label' => 'Embajador MAXIMO', 'minimum' => 5000, 'icon' => 'ambassador'],
    ];

    public const PREFERENCES = [
        'gamification_enabled' => true,
        'show_progress' => true,
        'show_reflection' => true,
        'animations' => false,
    ];

    private const LIMITS = [
        'module_completed' => ['prefix' => 'academy:module:', 'daily' => 9, 'total' => 30],
        'assessment_passed' => ['prefix' => 'academy:module:', 'daily' => 9, 'total' => 30],
        'challenge_completed' => ['prefix' => 'academy:challenge:', 'daily' => 6, 'total' => 24],
    ];

    public static function limits(string $action, string $source): ?array
    {
        $limits = self::LIMITS[$action] ?? null;
        if ($limits === null || ! str_starts_with($source, $limits['prefix'])) {
            return null;
        }

        return preg_match('/\A[a-z0-9][a-z0-9_-]{0,80}\z/', substr($source, strlen($limits['prefix']))) ? $limits : null;
    }

    public static function available(array $achievement): bool
    {
        return $achievement['active'] && ($achievement['action'] === null || isset(self::LIMITS[$achievement['action']]));
    }

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'scores' => self::SCORES,
            'levels' => self::LEVELS,
            'achievements' => [
                self::achievement('first-step', 'Primer paso', 'compass', 'Empieza a conocer tu portal.', 'Completa tu primer módulo de Academia.', 'module_completed'),
                self::achievement('profile-ready', 'Perfil verificado', 'profile', 'Mantén tus datos de cuenta al día.', 'Completa tu perfil y verifica el email vigente.', 'profile_completed', active: false),
                self::achievement('my-first-order', 'Mi primer pedido', 'order', 'Reconoce el primer pedido acreditado.', 'Completa el primer pedido correcto y acreditado.', 'first_correct_order', active: false),
                self::achievement('order-expert', 'Experto en pedidos', 'checklist', 'Interpreta el ciclo de un pedido.', 'Supera la evaluación de Mis pedidos.', 'assessment_passed', 'academy:module:mis-pedidos'),
                self::achievement('inventory-specialist', 'Especialista en inventario', 'inventory', 'Consulta e interpreta tus existencias.', 'Completa el módulo Mis existencias.', 'module_completed', 'academy:module:mis-existencias'),
                self::achievement('traceability-master', 'Maestro de la trazabilidad', 'trace', 'Relaciona lotes, series y movimientos.', 'Supera la evaluación de Trazabilidad.', 'assessment_passed', 'academy:module:trazabilidad'),
                self::achievement('excel-professional', 'Profesional de Excel', 'spreadsheet', 'Identifica y corrige errores de un fichero de pedidos.', 'Supera la evaluación de Importación de pedidos.', 'assessment_passed', 'academy:module:importacion-pedidos'),
                self::achievement('shipping-mastery', 'Dominio de expediciones', 'dispatch', 'Entiende las cantidades pendientes de un envío.', 'Completa el reto de expedición parcial.', 'challenge_completed', 'academy:challenge:interpretar-parcial'),
                self::achievement('autonomous-client', 'Cliente autónomo', 'autonomy', 'Aplica lo aprendido a distintas gestiones.', 'Supera cinco evaluaciones distintas.', 'assessment_passed', threshold: 5),
                self::achievement('maximo-explorer', 'Explorador MAXIMO', 'explorer', 'Descubre nuevas herramientas del portal.', 'Completa tres módulos distintos.', 'module_completed', threshold: 3),
                self::achievement('portal-expert', 'Experto del portal', 'star', 'Domina las funciones de Academia.', 'Supera nueve evaluaciones distintas.', 'assessment_passed', threshold: 9),
                self::achievement('maximo-ambassador', 'Embajador MAXIMO', 'ambassador', 'Reconoce una trayectoria de aprendizaje y autonomía.', 'Alcanza 5.000 puntos de experiencia.', threshold: 5000),
            ],
        ];
    }

    private static function achievement(
        string $key,
        string $label,
        string $icon,
        string $description,
        string $criterion,
        ?string $action = null,
        ?string $source = null,
        int $threshold = 1,
        bool $active = true,
    ): array {
        return compact('key', 'label', 'icon', 'description', 'criterion', 'action', 'source', 'threshold') + ['points' => 0, 'active' => $active];
    }
}
