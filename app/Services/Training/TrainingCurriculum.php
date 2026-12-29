<?php

namespace App\Services\Training;

use App\Enums\MerchandiseManagementMode;
use App\Models\Role;
use App\Models\TrainingWorkspace;
use App\Models\User;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\Route;

final class TrainingCurriculum
{
    public const VERSION = 1;

    public const MODULES = [
        'recepcion' => 'Recepción', 'ubicacion' => 'Ubicación', 'picking' => 'Picking',
        'packing' => 'Packing', 'expedicion' => 'Expedición',
    ];

    private const PRACTICE_ONLY_MODULES = ['inventario' => 'Inventario'];

    private const MODULE_ROUTES = [
        'recepcion' => 'goods-receipts.index',
        'ubicacion' => 'stock.index',
        'picking' => 'merchandise-requests.index',
        'packing' => 'packing.index',
        'expedicion' => 'dispatches.index', 'inventario' => 'stock.counts.index',
    ];

    public function __construct(private readonly PackingStation $packing) {}

    public function availableModules(): array
    {
        return array_filter(self::MODULES + self::PRACTICE_ONLY_MODULES, fn (string $key): bool => Route::has(self::MODULE_ROUTES[$key]), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<MerchandiseManagementMode> */
    public function modes(TrainingWorkspace $workspace): array
    {
        $default = $workspace->client->merchandiseManagementModeForSku('');
        $modes = [$default->value => $default];
        $items = $workspace->client->items()->where('active', true);
        if (blank($workspace->client->unit_managed_sku_prefix)) {
            $items->whereNotNull('merchandise_management_mode');
        }

        foreach ($items->lazyById() as $item) {
            $item->setRelation('client', $workspace->client);
            $effective = $item->effectiveMerchandiseManagementMode();
            $modes[$effective->value] = $effective;
            if (isset($modes[MerchandiseManagementMode::UnitsAndPallets->value]) || count($modes) > 1) {
                break;
            }
        }

        return array_values($modes);
    }

    public function allowsMode(TrainingWorkspace $workspace, MerchandiseManagementMode $mode): bool
    {
        $modes = $this->modes($workspace);

        return in_array($mode, $modes, true) || in_array(MerchandiseManagementMode::UnitsAndPallets, $modes, true);
    }

    public function lessons(TrainingWorkspace $workspace, User $learner): array
    {
        $enabled = $this->effectiveModules($workspace);
        $practice = in_array('expedicion', $enabled, true) ? $this->partialDispatchPractice($learner) : [];
        if ($learner->hasRole(Role::CLIENTE)) {
            return ['cliente' => $this->clientLesson()] + $practice;
        }
        if (in_array('ubicacion', $enabled, true)) {
            $practice['reubicacion-partida'] = $this->relocationPractice();
        }
        if (in_array('inventario', $enabled, true)) {
            $practice += $this->blindCountPractice($learner);
        }

        $modes = $this->modes($workspace);
        $pallets = in_array(MerchandiseManagementMode::Pallets, $modes, true) || in_array(MerchandiseManagementMode::UnitsAndPallets, $modes, true);
        $units = in_array(MerchandiseManagementMode::Units, $modes, true) || in_array(MerchandiseManagementMode::UnitsAndPallets, $modes, true);

        return array_filter($this->warehouseLessons(), fn (array $lesson): bool => in_array($lesson['module'], $enabled, true)
            && ($lesson['mode'] === null || ($lesson['mode'] === 'pallets' && $pallets) || ($lesson['mode'] === 'units' && $units))) + $practice;
    }

    public function effectiveModules(TrainingWorkspace $workspace): array
    {
        $enabled = array_values(array_intersect($workspace->modules, array_keys($this->availableModules())));
        $profile = in_array('packing', $enabled, true) ? $this->packing->profile($workspace->client_id, $workspace->warehouse_id) : null;

        return $profile?->enabled ? $enabled : array_values(array_diff($enabled, ['packing']));
    }

    public function measuredModules(TrainingWorkspace $workspace): array
    {
        return array_values(array_intersect($this->effectiveModules($workspace), array_keys(self::MODULES)));
    }

    public function guides(User $learner): array
    {
        if ($learner->hasRole(Role::CLIENTE)) {
            return ['cliente' => $this->clientLesson()['steps']];
        }

        $guides = [
            'almacen' => ['Confirma el cliente y la nave antes de iniciar la tarea.', 'Contrasta la etiqueta y la cantidad con el documento. Detén la operación si hay diferencias.', 'Revisa el comprobante y comunica el faltante antes de continuar.'],
            'conductor' => self::driverGuide(),
        ];
        if ($learner->canAccessRole(Role::ADMINISTRACION)) {
            $guides['oficina'] = ['Verifica los permisos por cliente y nave antes de asignar formación.', 'Prueba en el asistente el catálogo, los códigos y el saldo inicial ficticio.', 'Revisa incidencias y competencias por actividad. Usa los objetivos para acordar mejoras con el equipo.'];
        }

        return $guides;
    }

    public static function driverGuide(): array
    {
        return ['Confirma el vehículo y el destino comunicados en el manifiesto.', 'Verifica los bultos del vehículo. Comunica cualquier bulto ajeno, precinto roto o diferencia antes de firmar.', 'Tras la entrega, registra el acuse o la incidencia por el canal asignado.'];
    }

    private function warehouseLessons(): array
    {
        return [
            'recepcion' => $this->lesson('Recepción y mercancía retenida', 'recepcion', null,
                ['Abre el aviso del cliente de la práctica y coteja documento, referencia y lote.', 'Cuenta lo recibido y separa la parte dañada. Registra el motivo y la evidencia antes de cerrar.', 'Comprueba que la parte retenida queda identificada y que su disponibilidad es cero.'],
                'Llegan cinco piezas dañadas junto a mercancía conforme. ¿Qué registras?',
                ['hold' => 'Las identifico y registro como retenidas con el motivo.', 'admit' => 'Las admito y anoto la diferencia al final.'], 'hold',
                'Separa la mercancía afectada y conserva su identificación antes de dejar disponible el resto.'),
            'ubicacion' => $this->lesson('Ubicación y capacidad', 'ubicacion', null,
                ['Comprueba identidad, cliente y estado de la unidad logística.', 'Confirma que el hueco físico coincide con el sugerido y que admite mercancía de ese estado.', 'Si el hueco está bloqueado o sus límites no están acreditados, solicita otro destino.'],
                'El sistema marca el hueco como bloqueado. ¿Qué haces?',
                ['change' => 'Mantengo la mercancía bajo custodia y comunico el bloqueo.', 'ignore' => 'Confirmo porque el hueco parece vacío.'], 'change',
                'Un hueco bloqueado requiere otro destino autorizado, aunque tenga espacio visible.'),
            'picking-pallets' => $this->lesson('Picking de palés completos', 'picking', 'pallets',
                ['Revisa el pedido y la cantidad solicitada en palés.', 'Coteja la matrícula, el lote pedido y que el palé esté íntegro. Lee la identificación prevista.', 'Deja un faltante pendiente si sólo encuentras mercancía parcial. Confirma la cantidad realmente preparada.'],
                'El pedido pide dos palés completos y sólo hay uno íntegro. ¿Qué confirmas?',
                ['one' => 'Un palé completo y comunico el faltante.', 'two' => 'Dos palés incluyendo una fracción.'], 'one',
                'Confirma el palé completo disponible y deja el faltante pendiente de conciliación.'),
            'picking-units' => $this->lesson('Picking por unidades', 'picking', 'units',
                ['Verifica la referencia y el lote que indica el pedido o el terminal habilitado.', 'Cuenta unidades reales y lee la matrícula cuando sea requerida.', 'Cierra la tanda según lo contado. Declara separadamente cualquier faltante.'],
                'Se piden 18 unidades y cuentas 16. ¿Qué registras?',
                ['sixteen' => '16 unidades preparadas y 2 faltantes.', 'eighteen' => '18 unidades porque el pedido ya las muestra.'], 'sixteen',
                'El comprobante refleja lo preparado y el faltante mantiene la cantidad pendiente.'),
            'packing-pallets' => $this->lesson('Packing y etiquetado de palés', 'packing', 'pallets',
                ['Coteja la salida, la matrícula y la integridad del palé.', 'Conserva la etiqueta de trazabilidad. Si la partida difiere, bloquea el despacho y solicita conciliación.', 'Entrega el bulto de palé al circuito de expedición con su identificación verificada.'],
                'La matrícula que lees corresponde a otro lote. ¿Qué haces?',
                ['stop' => 'Interrumpo la entrega y solicito conciliación.', 'continue' => 'Sustituyo la matrícula sin revisar el lote.'], 'stop',
                'El palé debe salir con la matrícula y lote que corresponden a su operación.'),
            'packing-units' => $this->lesson('Packing de pedidos unitarios', 'packing', 'units',
                ['Abre el comprobante de la tanda correcta.', 'Verifica las cantidades y etiquetas antes de cerrar los bultos.', 'Entrega el trabajo de packing registrado. Conserva el motivo de cualquier corrección.'],
                'La suma del bulto no coincide con el comprobante. ¿Qué haces?',
                ['check' => 'Recuento y documento la corrección antes de la entrega.', 'forward' => 'Entrego el bulto y ajusto después.'], 'check',
                'La entrega del bulto requiere que el recuento coincida con el comprobante válido.'),
            'expedicion' => $this->lesson('Expedición y entrega al transporte', 'expedicion', null,
                ['Selecciona el manifiesto y confirma el vehículo asignado.', 'Lee los identificadores de los bultos que se cargan. Mantén fuera los de otro vehículo.', 'Firma con la carga verificada. Registra expedición y entrega en sus momentos correspondientes.'],
                'Aparece un bulto del vehículo contiguo. ¿Cómo procedes?',
                ['reject' => 'Lo separo y aviso antes de firmar.', 'scan' => 'Lo escaneo para que figure en el manifiesto.'], 'reject',
                'El bulto ajeno debe volver a su carga autorizada sin alterar el manifiesto actual.'),
        ];
    }

    private function clientLesson(): array
    {
        return $this->lesson('Seguimiento de pedidos en el portal', 'cliente', null,
            ['Abre el pedido de tu cuenta y comprueba su referencia y estado.', 'Si tienes permiso, consulta el albarán y la expedición asociada.', 'Usa el canal de atención vinculado al pedido si necesitas reportar una diferencia.'],
            'Detectas una incidencia en tu pedido. ¿Dónde la comunicas?',
            ['own' => 'En la operación de mi cuenta y por su canal autorizado.', 'other' => 'En el pedido de un tercero con una referencia parecida.'], 'own',
            'La actuación debe permanecer asociada a la operación autorizada de tu cuenta.');
    }

    private function partialDispatchPractice(User $learner): array
    {
        $role = match (true) {
            $learner->hasRole(Role::CLIENTE) => 'cliente',
            $learner->canAccessRole(Role::ADMINISTRACION) => 'administracion',
            default => 'almacen',
        };

        [$label, $steps, $checks] = match ($role) {
            'administracion' => ['Administración',
                ['Compara las cantidades del pedido y del albarán.', 'Concilia el saldo pendiente antes de comunicar el estado.'],
                [
                    $this->check('¿Qué estado comunicas tras cotejar el pedido y el albarán?',
                        ['partial' => 'Expedición parcial de 7 unidades.', 'closed' => 'Pedido completo de 10 unidades.'], 'partial',
                        'El albarán acredita 7 de las 10 unidades solicitadas.'),
                    $this->check('¿Qué haces con las 3 unidades restantes?',
                        ['cancel' => 'Cancelo el saldo para que cuadre el albarán.', 'pending' => 'Mantengo el saldo pendiente y comunico el faltante.'], 'pending',
                        'Cerrar o cancelar el saldo requiere una decisión autorizada. Una expedición parcial conserva el remanente.'),
                ]],
            'almacen' => ['Almacén',
                ['Coteja la referencia y el lote del pedido con la etiqueta del bulto.', 'Cuenta lo que puedes entregar y comunica el faltante.'],
                [
                    $this->check('Hay otro bulto con la misma referencia y lote LAB-B. ¿Qué haces?',
                        ['substitute' => 'Uso el bulto de LAB-B para completar el pedido.', 'isolate' => 'Aparto el bulto y aviso de la diferencia de lote.'], 'isolate',
                        'El pedido pide el lote LAB-A. Comprueba el lote además de la referencia.'),
                    $this->check('Confirmas la carga de las 7 unidades de LAB-A. ¿Qué registras?',
                        ['actual' => '7 unidades cargadas y 3 pendientes.', 'planned' => 'Las 10 unidades pedidas como cargadas.'], 'actual',
                        'El albarán debe reflejar las unidades realmente cargadas. Comunica las 3 pendientes.'),
                ]],
            'cliente' => ['Cliente',
                ['Consulta el pedido y el albarán de tu cuenta.', 'Comprueba el remanente y usa el canal del pedido si necesitas aclaraciones.'],
                [
                    $this->check('¿Cuántas unidades acredita el albarán LAB-ALB-007?',
                        ['ordered' => '10 unidades solicitadas.', 'shipped' => '7 unidades expedidas.'], 'shipped',
                        'La cantidad del albarán corresponde a esa expedición. Para el total solicitado consulta el pedido.'),
                    $this->check('¿Qué cantidad queda pendiente del pedido?',
                        ['three' => '3 unidades. Puedo consultar su estado en el pedido de mi cuenta.', 'zero' => 'Cero. El albarán significa que se completó el pedido.'], 'three',
                        'Calcula el remanente restando las 7 unidades expedidas a las 10 solicitadas.'),
                ]],
        };

        return ['expedicion-parcial-'.$role => [
            'title' => 'Expedición parcial · '.$label,
            'module' => 'expedicion',
            'mode' => null,
            'steps' => $steps,
            'checks' => $checks,
            'scenario' => ['Pedido' => 'LAB-PED-010 · 10 unidades', 'Referencia y lote' => 'LAB-CAJA · LAB-A',
                'Albarán' => 'LAB-ALB-007 · 7 unidades de LAB-A'],
            'feedback' => 'Saldo conciliado. 10 unidades solicitadas, 7 expedidas y 3 pendientes.',
        ]];
    }

    private function check(string $question, array $options, string $answer, string $feedback): array
    {
        return compact('question', 'options', 'answer', 'feedback');
    }

    private function relocationPractice(): array
    {
        return [
            'title' => 'Reubicación de una partida',
            'module' => 'ubicacion',
            'mode' => null,
            'objective' => 'Trasladar la partida completa a un hueco apto y comprobar que conserva su lote, matrícula y cantidad.',
            'steps' => [
                'Coteja la referencia, el lote y la matrícula en el hueco de origen.',
                'Comprueba el destino autorizado, su altura y el espacio disponible antes del traslado físico.',
                'Tras colocar la unidad, coteja el comprobante y las existencias por origen y destino.',
            ],
            'scenario' => [
                'Referencia y lote' => 'LAB-CAJA · LAB-LOTE-A',
                'Matrícula' => 'LAB-MAT-01',
                'Origen' => 'LAB-A01 · 80 unidades',
                'Altura de la carga' => '1,70 m',
                'Hueco sugerido' => 'LAB-B02 · altura máxima 1,60 m',
                'Alternativa autorizada' => 'LAB-C03 · altura máxima 1,90 m y una posición libre',
            ],
            'checks' => [
                $this->check('En LAB-A01 hay un bulto con la misma referencia y una matrícula distinta. ¿Qué haces?',
                    ['use-other' => 'Traslado el bulto con la misma referencia y corrijo la matrícula después.', 'match-origin' => 'Detengo la preparación y compruebo que la partida de origen coincide en lote y matrícula.'], 'match-origin',
                    'La referencia por sí sola no identifica el bulto del traslado. Coteja el lote LAB-LOTE-A y la matrícula LAB-MAT-01.'),
                $this->check('La carga mide 1,70 m y LAB-B02 admite hasta 1,60 m. ¿Cómo procedes?',
                    ['reject-height' => 'Descarto LAB-B02 y compruebo la alternativa autorizada LAB-C03 antes de mover el bulto.', 'use-suggestion' => 'Utilizo LAB-B02 porque aparece como sugerencia y parece vacío.'], 'reject-height',
                    'Un hueco libre puede ser insuficiente en altura. La sugerencia requiere una comprobación antes del traslado.'),
                $this->check('El bulto ya está en LAB-C03. ¿Qué resultado debe mostrar el comprobante?',
                    ['adjust' => 'Una baja de 80 unidades en el origen y un alta nueva, con otra matrícula.', 'reconcile' => 'El traslado de las 80 unidades de LAB-A01 a LAB-C03, con el mismo lote y matrícula.'], 'reconcile',
                    'Revisa origen, destino y cantidad. Una reubicación completa conserva las 80 unidades y la identidad de la partida.'),
            ],
            'feedback' => 'Resultado del ensayo. La partida pasa de LAB-A01 a LAB-C03 y conserva las 80 unidades, el lote y la matrícula.',
        ];
    }

    private function blindCountPractice(User $learner): array
    {
        $scenario = ['Ubicación' => 'LAB-A01', 'Referencia y lote' => 'LAB-CAJA · LAB-LOTE-A'];

        if ($learner->canAccessRole(Role::ADMINISTRACION)) {
            return ['recuento-ciego-administracion' => [
                'title' => 'Recuento ciego · Administración',
                'module' => 'inventario',
                'mode' => null,
                'steps' => ['Coteja las lecturas independientes y calcula la diferencia.', 'Comprueba la reserva vigente antes de decidir y deja constancia del motivo.'],
                'scenario' => $scenario + ['Saldo teórico' => '137 unidades', 'Lecturas independientes' => '129 unidades en cada lectura', 'Reserva vigente' => '130 unidades'],
                'checks' => [
                    $this->check('Las lecturas de los dos operarios coinciden. ¿Qué diferencia revisas?',
                        ['difference' => 'Faltan 8 unidades. Las dos lecturas físicas son de 129.', 'average' => 'Promedio los dos recuentos con el saldo teórico para ajustar.'], 'difference',
                        'Compara la cantidad física de 129 unidades con las 137 teóricas.'),
                    $this->check('La reserva vigente cubre 130 unidades. ¿Apruebas el ajuste a 129?',
                        ['approve' => 'Sí. Reduzco la reserva en el mismo ajuste.', 'hold' => 'Mantengo el recuento en revisión mientras queden 130 unidades reservadas.'], 'hold',
                        'El ajuste dejaría una unidad reservada sin existencias. La liberación tiene su propio circuito.'),
                    $this->check('Se liberaron 10 unidades con autorización y motivo. ¿Qué debe quedar registrado al aprobar el ajuste?',
                        ['reason' => 'El actor autorizado, el motivo y un ajuste de −8. Quedan 129 unidades físicas y 120 reservadas.', 'silent' => 'El nuevo saldo de 129, sin indicar quién lo aprobó ni por qué.'], 'reason',
                        'La aprobación exige identificar al responsable y documentar el motivo. La reserva de 120 se conserva.'),
                ],
                'feedback' => 'Resultado del ensayo. 129 unidades físicas, 120 reservadas y 9 disponibles. El asiento simulado de −8 tiene actor y motivo.',
            ]];
        }

        return ['recuento-ciego-almacen' => [
            'title' => 'Recuento ciego · Almacén',
            'module' => 'inventario',
            'mode' => null,
            'steps' => ['Identifica el hueco, la referencia y el lote.', 'Cuenta las unidades físicas y registra tu observación. Si se pide otro conteo, conserva su independencia.'],
            'scenario' => $scenario + ['Observación física' => '129 unidades'],
            'checks' => [
                $this->check('Has contado 129 unidades en este hueco y lote. ¿Qué registras?',
                    ['copy' => 'Busco el saldo de la ficha y registro ese valor.', 'observed' => 'Registro las 129 unidades observadas en el hueco y lote del recuento.'], 'observed',
                    'La lectura ciega registra lo que has contado físicamente.'),
                $this->check('Se solicita un segundo conteo. ¿Cómo debe hacerse?',
                    ['independent' => 'Lo realiza otro operario sin consultar mi lectura. Administración revisa la diferencia.', 'reuse' => 'Copio mi primera lectura como segundo conteo y ajusto el saldo.'], 'independent',
                    'El segundo operario cuenta de nuevo con independencia. Administración decide sobre cualquier ajuste.'),
            ],
            'feedback' => 'Resultado del ensayo. Registrarías 129 unidades y mantendrías independiente el segundo conteo.',
        ]];
    }

    private function lesson(string $title, string $module, ?string $mode, array $steps, string $question, array $options, string $answer, string $feedback): array
    {
        return compact('title', 'module', 'mode', 'steps') + $this->check($question, $options, $answer, $feedback);
    }
}
