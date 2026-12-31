<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\GoodsDispatch;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Returns\ClientReturns;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class MobilePortalReturnLabRace
{
    private const PEER = 'mobile_return_request_race';

    public function __construct(private readonly ClientReturns $returns, private readonly MobileAccess $access) {}

    public function run(User $owner, User $contender, GoodsDispatch $dispatch, string $serverUuid): array
    {
        if (! MobileLabBoundary::allowsDatabase() || ! MobileLabBoundary::hasMarkedSchema()
            || config('database.connections.'.self::PEER) !== null) {
            throw new RuntimeException('El ensayo exige el MySQL marcado del Backend móvil.');
        }
        foreach ([$owner, $contender] as $actor) {
            if (! $this->access->portalOwner($actor) || ! $this->access->portalReturnRequestsEnabled($actor)
                || (int) $actor->client_id !== (int) $dispatch->client_id) {
                throw new RuntimeException('Los dos titulares deben conservar acceso a la expedición sintética.');
            }
        }
        if ($owner->id === $contender->id) {
            throw new RuntimeException('El ensayo requiere dos titulares distintos del mismo cliente.');
        }

        $primary = DB::connection('mysql');
        $primaryId = $this->connectionId($primary, $serverUuid);
        config(['database.connections.'.self::PEER => config('database.connections.mysql')]);
        try {
            $peer = DB::connection(self::PEER);
            $peerId = $this->connectionId($peer, $serverUuid);
            if ($peerId === $primaryId || $primary->transactionLevel() !== 0 || $peer->transactionLevel() !== 0) {
                throw new RuntimeException('El ensayo exige dos conexiones MySQL nuevas e independientes.');
            }

            return $this->exercise($primary, $owner, $contender, $dispatch, $primaryId, $peerId);
        } finally {
            DB::setDefaultConnection('mysql');
            DB::purge(self::PEER);
            config(['database.connections.'.self::PEER => null]);
        }
    }

    private function exercise(Connection $primary, User $owner, User $contender, GoodsDispatch $dispatch, int $primaryId, int $peerId): array
    {
        $firstKey = (string) Str::uuid();
        $secondKey = (string) Str::uuid();
        $primary->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $primary->beginTransaction();
        try {
            $initial = $this->soleLine($contender, $dispatch);
            if ($initial['shipped_units'] !== 8 || $initial['requestable_units'] !== 8) {
                throw new RuntimeException('La expedición sintética debe empezar con ocho unidades disponibles.');
            }

            DB::setDefaultConnection(self::PEER);
            try {
                $receipt = $this->returns->requestWithReceipt($owner, $dispatch->id, [
                    ['movement_id' => $initial['movement_id'], 'quantity' => 6],
                ], 'Primera solicitud sintética de seis unidades', $firstKey, null);
                if ($receipt !== $this->returns->requestReceipt($owner, $firstKey) || $this->soleLine($owner, $dispatch)['requestable_units'] !== 2) {
                    throw new RuntimeException('La primera conexión escritora no acreditó el cupo y comprobante.');
                }
            } finally {
                DB::setDefaultConnection('mysql');
            }

            $stale = $this->soleLine($contender, $dispatch);
            if ($stale['requestable_units'] !== 8) {
                throw new RuntimeException('La conexión que seguía abierta debe conservar la lectura antigua.');
            }
            try {
                $this->returns->requestWithReceipt($contender, $dispatch->id, [
                    ['movement_id' => $stale['movement_id'], 'quantity' => 3],
                ], 'Segunda solicitud sintética de tres unidades', $secondKey, null);
                throw new RuntimeException('Se admitió la segunda solicitud pese a superar el cupo.');
            } catch (ValidationException $exception) {
                if ($exception->errors() !== ['lines' => ['Las unidades solicitadas superan el saldo de la expedición disponible para devolución.']]) {
                    throw new RuntimeException('La segunda solicitud debe rechazarse por saldo insuficiente.', previous: $exception);
                }
            }
        } finally {
            $primary->rollBack();
        }

        $remaining = $this->soleLine($owner, $dispatch)['requestable_units'];
        if ($remaining !== 2 || ReturnCase::query()->where('client_id', $dispatch->client_id)->where('goods_dispatch_id', $dispatch->id)->count() !== 1
            || $receipt !== $this->returns->requestReceipt($owner, $firstKey)) {
            throw new RuntimeException('El saldo y el único comprobante deben persistir tras cerrar las dos transacciones.');
        }

        return [
            'snapshotConnection' => $primaryId, 'writerConnection' => $peerId,
            'staleAllowance' => $stale['requestable_units'], 'firstUnits' => 6, 'rejectedUnits' => 3,
            'remainingAllowance' => $remaining, 'secondResult' => 'insufficient_allowance',
        ];
    }

    private function connectionId(Connection $connection, string $serverUuid): int
    {
        $identity = $connection->selectOne('SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid, CONNECTION_ID() AS connection_id');
        if ($identity->schema_name !== 'wms_mobile_lab' || ! hash_equals(strtolower($serverUuid), strtolower((string) $identity->server_uuid))
            || ! $connection->table('mobile_lab_boundary')->where('id', 1)->where('lab_id', 'wms-mobile-lab')
                ->whereRaw('server_uuid = @@server_uuid')->exists() || (int) $identity->connection_id < 1) {
            throw new RuntimeException('Las dos conexiones deben compartir el esquema y UUID del laboratorio acreditado.');
        }

        return (int) $identity->connection_id;
    }

    private function soleLine(User $actor, GoodsDispatch $dispatch): array
    {
        $lines = $this->returns->requestOptions($actor, $dispatch->id)['lines'];
        if (count($lines) !== 1) {
            throw new RuntimeException('El ensayo requiere una única partida trazada.');
        }

        return $lines[0];
    }
}
