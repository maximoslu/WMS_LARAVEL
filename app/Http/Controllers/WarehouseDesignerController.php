<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\WarehouseVisual\DesignerGeometry;
use App\Services\WarehouseVisual\VisualAccess;
use App\Services\WarehouseVisual\WarehouseDesigner;
use App\Services\WarehouseVisual\WarehouseLocationReset;
use App\Support\Stock\LogisticBarcode;
use App\Support\WmsNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WarehouseDesignerController extends Controller
{
    private const MEDIA = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(
        private readonly VisualAccess $access,
        private readonly WarehouseDesigner $designer,
        private readonly WarehouseLocationReset $locationReset,
    ) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless(WarehouseLocationReset::allows($actor), 403);
        $warehouses = $this->access->warehouses($actor)->orderBy('name')->get();

        return view('warehouse-designer.index', ['warehouses' => $warehouses,
            'types' => DesignerGeometry::TYPES, 'warehouse' => null, 'navigationSections' => WmsNavigation::sectionsForUser($actor)]);
    }

    public function show(Request $request, int $warehouse): View
    {
        [$actor, $site] = $this->site($request, $warehouse);

        return view('warehouse-designer.index', ['warehouses' => collect(), 'warehouse' => $site,
            'types' => DesignerGeometry::TYPES, 'navigationSections' => WmsNavigation::sectionsForUser($actor)]);
    }

    public function state(Request $request, int $warehouse): JsonResponse
    {
        [, $site] = $this->site($request, $warehouse);
        $data = $request->validate(['version' => 'nullable|integer|min:1']);

        $open = $this->designer->open($site, $data['version'] ?? null);

        return response()->json($open + ['pallet_capacity' => $this->designer->palletCapacity($site, $open['document'])]);
    }

    public function save(Request $request, int $warehouse): JsonResponse
    {
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate(['version' => 'required|integer|min:0', 'document' => 'required|array']);

        return response()->json($this->designer->save($actor, $site, $data['document'], (int) $data['version']), 201);
    }

    public function preview(Request $request, int $warehouse): JsonResponse
    {
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate(['document' => 'required|array', 'version' => 'sometimes|integer|min:0']);

        return response()->json($this->designer->preview($actor, $site, $data['document'], $data['version'] ?? null));
    }

    public function publish(Request $request, int $warehouse): JsonResponse
    {
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate([
            'version' => 'required|integer|min:0', 'confirmed' => 'accepted',
            'catalog_confirmed' => 'sometimes|accepted',
            'confirm_capacity' => 'sometimes|accepted',
            'confirm_prefix' => 'sometimes|accepted',
            'document' => 'sometimes|required|array',
            'token' => ['required', 'regex:/\A[a-f0-9]{64}\z/D'],
        ]);

        return response()->json($this->designer->publish(
            $actor,
            $site,
            (int) $data['version'],
            $data['token'],
            isset($data['catalog_confirmed']),
            $data['document'] ?? null,
            isset($data['confirm_capacity']),
            isset($data['confirm_prefix']),
        ));
    }

    public function retirePreview(Request $request, int $warehouse): JsonResponse
    {
        return $this->retirement($request, $warehouse, false);
    }

    public function retire(Request $request, int $warehouse): JsonResponse
    {
        return $this->retirement($request, $warehouse, true);
    }

    private function retirement(Request $request, int $warehouse, bool $apply): JsonResponse
    {
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'object_ids' => 'required|array|list|max:2500',
            'object_ids.*' => ['required', 'string', 'distinct:strict', 'max:48', 'regex:/\A[A-Za-z0-9_-]+\z/D'],
            'location_ids' => 'required|array|list|max:2500',
            'location_ids.*' => 'required|integer|distinct|min:1',
            'warehouse_id' => 'prohibited', 'document' => 'prohibited', 'location_id' => 'prohibited',
            'confirmed' => $apply ? 'required|accepted' : 'prohibited',
            'token' => $apply ? 'required|string|max:1024' : 'prohibited',
        ]);

        return response()->json($this->designer->retire($actor, $site, (int) $data['version'],
            $data['object_ids'], $data['location_ids'], $data['token'] ?? null))->header('Cache-Control', 'no-store');
    }

    public function prefixPreview(Request $request, int $warehouse): JsonResponse
    {
        return $this->prefix($request, $warehouse, false);
    }

    public function prefixApply(Request $request, int $warehouse): JsonResponse
    {
        return $this->prefix($request, $warehouse, true);
    }

    private function prefix(Request $request, int $warehouse, bool $apply): JsonResponse
    {
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'prefix' => 'required|string|max:48',
            'warehouse_id' => 'prohibited', 'document' => 'prohibited', 'location_ids' => 'prohibited', 'location_id' => 'prohibited',
            'confirmed' => $apply ? 'required|accepted' : 'prohibited',
            'token' => $apply ? 'required|string|max:1024' : 'prohibited',
        ]);

        return response()->json($this->designer->changePrefix($actor, $site, (int) $data['version'],
            $data['prefix'], $data['token'] ?? null))->header('Cache-Control', 'no-store');
    }

    public function resetPreview(Request $request, int $warehouse): JsonResponse
    {
        abort_unless(WarehouseLocationReset::allows($request->user()), 403);
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate(['mode' => 'required|in:plan,later', 'version' => 'required|integer|min:0']);

        return response()->json($this->locationReset->preview($actor, $site, $data['mode'], (int) $data['version']))
            ->header('Cache-Control', 'no-store');
    }

    public function reset(Request $request, int $warehouse): JsonResponse
    {
        abort_unless(WarehouseLocationReset::allows($request->user()), 403);
        [$actor, $site] = $this->site($request, $warehouse);
        $data = $request->validate([
            'mode' => 'required|in:plan,later',
            'version' => 'required|integer|min:0',
            'token' => 'required|string|max:1024',
            'confirmation' => 'required|string|max:100',
            'exclusive_window' => 'accepted',
            'confirm_stock' => 'sometimes|boolean',
        ]);

        return response()->json($this->locationReset->execute($actor, $site, $data['mode'],
            (int) $data['version'], $data['token'], $data['confirmation'], $request->boolean('confirm_stock')));
    }

    public function upload(Request $request, int $warehouse): JsonResponse
    {
        [, $site] = $this->site($request, $warehouse);
        $request->validate(['plan' => 'required|file|mimetypes:image/png,image/jpeg,image/webp,application/pdf|max:10240']);
        $file = $request->file('plan');
        $extension = self::MEDIA[$file->getMimeType()];
        $asset = bin2hex(random_bytes(16)).'.'.$extension;
        $path = WarehouseDesigner::assetPath($site, $asset);
        abort_unless(Storage::disk('local')->putFileAs(dirname($path), $file, basename($path)), 503, 'No se pudo guardar el fondo.');

        return response()->json(['asset' => $asset, 'kind' => $extension], 201);
    }

    public function asset(Request $request, int $warehouse, string $asset): StreamedResponse
    {
        [, $site] = $this->site($request, $warehouse);
        $path = WarehouseDesigner::assetPath($site, $asset);
        $mime = array_search(pathinfo($asset, PATHINFO_EXTENSION), self::MEDIA, true);
        $disk = Storage::disk('local');
        abort_unless($mime && $disk->exists($path), 404);

        return $disk->response($path, $asset, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "frame-ancestors 'self'"], 'inline');
    }

    public function label(Request $request, int $warehouse, int $location): View
    {
        [, $site] = $this->site($request, $warehouse, false);
        $entry = $site->locations()->findOrFail($location);
        $entry->setRelation('warehouse', $site);
        abort_unless(LogisticBarcode::supportsLocation($entry->code), 422, 'El código histórico no es compatible con Code 39.');

        return view('warehouse-designer.label', ['location' => $entry,
            'barcode' => LogisticBarcode::locationSvg($entry->code)]);
    }

    /** @return array{User, Warehouse} */
    private function site(Request $request, int $id, bool $configure = true): array
    {
        $actor = $request->user();
        abort_unless($actor?->active && (! $configure || WarehouseLocationReset::allows($actor)), 403);
        $site = $this->access->warehouses($actor)->findOrFail($id);

        return [$actor, $site];
    }
}
