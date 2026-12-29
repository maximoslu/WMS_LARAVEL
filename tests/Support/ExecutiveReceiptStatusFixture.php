<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;

final class ExecutiveReceiptStatusFixture
{
    public static function make(): array
    {
        (new RoleSeeder)->run();
        $atlas = Client::factory()->create(['active' => true, 'name' => 'Atlas · Ensayo H1']);
        $litoral = Client::factory()->create(['active' => true, 'name' => 'Litoral · Ensayo H1']);
        $north = Warehouse::factory()->create(['active' => true, 'client_id' => null, 'code' => 'H1-N', 'name' => 'Norte H1']);
        $south = Warehouse::factory()->for($atlas)->create(['active' => true, 'code' => 'H1-S', 'name' => 'Sur H1']);
        $empty = Warehouse::factory()->for($atlas)->create(['active' => true, 'code' => 'H1-V', 'name' => 'Vacía H1']);
        $foreign = Warehouse::factory()->for($litoral)->create(['active' => true, 'code' => 'H1-L', 'name' => 'Privada H1']);
        $northLocation = Location::factory()->for($north)->create(['code' => 'H1-N01']);
        $nextNorth = Location::factory()->for($north)->create(['code' => 'H1-N02']);
        $southLocation = Location::factory()->for($south)->create(['code' => 'H1-S01']);
        $foreignLocation = Location::factory()->for($foreign)->create(['code' => 'H1-L01']);
        $director = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $office = User::factory()->for($atlas)->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        OperationalTaskScope::query()->create([
            'user_id' => $office->id, 'client_id' => $atlas->id, 'warehouse_id' => $north->id, 'enabled' => true,
        ]);
        $article = Item::factory()->for($atlas)->create();
        $otherArticle = Item::factory()->for($litoral)->create();
        $partial = self::notice($atlas, $north, $office, $article, 20, '2027-01-03');
        $undated = self::notice($atlas, $north, $office, $article, 2, null);
        $served = self::notice($atlas, $south, $office, $article, 11, '2026-12-01');
        $foreignNotice = self::notice($litoral, $north, $director, $otherArticle, 3, '2026-12-08');

        $draft = self::receipt($atlas, $office, 'H1-BORRADOR', GoodsReceipt::STATUS_DRAFT, $article, [[100, $northLocation], [100, null]], $partial);
        $pending = self::receipt($atlas, $office, 'H1-REVISION-NORTE', GoodsReceipt::STATUS_PENDING_REVIEW, $article, [[8, $northLocation]], $partial);
        $confirmed = self::receipt($atlas, $office, 'H1-CONFIRMADA', GoodsReceipt::STATUS_CONFIRMED, $article, [[1, $northLocation], [2, $nextNorth]], $partial);
        self::receipt($atlas, $office, 'H1-CANCELADA', GoodsReceipt::STATUS_CANCELLED, $article, [[100, $northLocation]], $partial);
        $southReceipt = self::receipt($atlas, $office, 'H1-REVISION-SUR', GoodsReceipt::STATUS_PENDING_REVIEW, $article, [[11, $southLocation]], $served);
        $multi = self::receipt($atlas, $office, 'H1-MULTINAVE', GoodsReceipt::STATUS_CONFIRMED, $article, [[1, $northLocation], [1, $southLocation]]);
        $incompatible = self::receipt($atlas, $office, 'H1-NAVE-AJENA', GoodsReceipt::STATUS_DRAFT, $article, [[1, $foreignLocation]]);
        $legacy = self::receipt($atlas, $office, 'H1-SIN-LINEAS', GoodsReceipt::STATUS_DRAFT, $article, []);
        $foreignReceipt = self::receipt($litoral, $director, 'H1-RECEPCION-LITORAL', GoodsReceipt::STATUS_CONFIRMED, $otherArticle, [[1, $northLocation]]);

        return compact('atlas', 'litoral', 'north', 'south', 'empty', 'director', 'office', 'partial', 'undated', 'served',
            'foreignNotice', 'draft', 'pending', 'confirmed', 'southReceipt', 'multi', 'incompatible', 'legacy', 'foreignReceipt');
    }

    private static function notice(Client $client, Warehouse $warehouse, User $actor, Item $item, int $quantity, ?string $date): InboundNotice
    {
        $notice = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $actor->id, 'expected_on' => $date,
        ]);
        $notice->lines()->create(['item_id' => $item->id, 'expected_units' => $quantity]);

        return $notice;
    }

    private static function receipt(
        Client $client,
        User $actor,
        string $number,
        string $status,
        Item $item,
        array $lines,
        ?InboundNotice $notice = null,
    ): GoodsReceipt {
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'receipt_number' => $number, 'status' => $status, 'created_by' => $actor->id,
            'inbound_notice_id' => $notice?->id, 'received_at' => '2026-09-10',
        ]);
        foreach ($lines as [$units, $location]) {
            GoodsReceiptLine::factory()->for($receipt)->for($item)->create([
                'location_id' => $location?->id, 'quantity_units' => $units,
                'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => $units,
            ]);
        }

        return $receipt;
    }
}
