<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Role;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\GoodsReceipts\GoodsReceiptDraftDocuments;
use App\Services\GoodsReceipts\GoodsReceiptPhotoBundle;
use App\Support\GoodsReceipts\GoodsReceiptDocumentRules;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GoodsReceiptDraftDocumentController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(
        private readonly GoodsReceiptDraftDocuments $documents,
        private readonly GoodsReceiptDocumentStorage $storage,
    ) {}

    public function attach(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->documents->authorize($request->user(), $goodsReceipt);
        $data = $request->validate($this->documentsRules() + ['revision' => $this->revisionRules()], $this->messages());

        return $this->json($this->documents->attach($request->user(), $goodsReceipt, $data['revision'], $data['documents']));
    }

    public function remove(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $revision = $request->validate(['revision' => $this->revisionRules()])['revision'];

        return $this->json($this->documents->remove($request->user(), $goodsReceipt, $revision));
    }

    public function preview(Request $request, GoodsReceipt $goodsReceipt): StreamedResponse
    {
        $this->documents->authorize($request->user(), $goodsReceipt, draft: false);
        $disk = $this->storage->resolveDisk($goodsReceipt->document_path);
        $kind = match ($goodsReceipt->document_mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => null,
        };
        abort_if($disk === null || $kind === null, 404);

        return Storage::disk($disk)->response($goodsReceipt->document_path, 'albaran.'.$kind, self::NO_STORE + [
            'Content-Type' => $goodsReceipt->document_mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function start(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $revision = $request->validate(['revision' => $this->revisionRules()])['revision'];
        ['capture' => $capture, 'token' => $token] = $this->documents->start($request->user(), $goodsReceipt, $revision);
        $url = route('goods-receipts.capture.landing').'#'.$token;
        $qr = (new Writer(new ImageRenderer(new RendererStyle(210, 4), new SvgImageBackEnd)))->writeString($url);
        $keys = [$goodsReceipt, $capture->capture_key];

        return $this->json([
            'url' => $url,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($qr),
            'expires_at' => $capture->expires_at->toIso8601String(),
            'status_url' => route('goods-receipts.capture.status', $keys),
            'revoke_url' => route('goods-receipts.capture.revoke', $keys),
        ], 201);
    }

    public function status(Request $request, GoodsReceipt $goodsReceipt, string $capture): JsonResponse
    {
        return $this->json($this->documents->state($request->user(), $goodsReceipt, $capture));
    }

    public function revoke(Request $request, GoodsReceipt $goodsReceipt, string $capture): JsonResponse
    {
        $this->documents->revoke($request->user(), $goodsReceipt, $capture);

        return $this->json(['status' => 'revoked']);
    }

    public function landing(Request $request): Response
    {
        $actor = $request->user();

        return response()->view('goods-receipts.capture', [
            'canCapture' => $actor?->active && $actor->canAccessRole(Role::ALMACEN),
            'signedIn' => $actor !== null,
        ], headers: self::NO_STORE + ['X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function inspect(Request $request): JsonResponse
    {
        return $this->json($this->documents->inspect($request->user(), $this->token($request)));
    }

    public function receive(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $data = $request->validate($this->documentsRules(), $this->messages());
        $this->documents->receive($request->user(), $token, $data['documents']);

        return $this->json(['status' => 'received']);
    }

    private function token(Request $request): string
    {
        $token = $request->header('X-Receipt-Capture');
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1, 404, 'El enlace de captura ya no está disponible.');

        return $token;
    }

    private function revisionRules(): array
    {
        return ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'];
    }

    private function documentsRules(): array
    {
        return [
            'documents' => ['required', 'array', 'list', 'between:1,'.GoodsReceiptPhotoBundle::MAX_PHOTOS],
            'documents.*' => GoodsReceiptDocumentRules::rules(required: true),
        ];
    }

    private function messages(): array
    {
        $messages = [];
        foreach (GoodsReceiptDocumentRules::messages() as $key => $message) {
            $messages['documents.*.'.substr($key, strlen('document.'))] = $message;
        }

        return $messages + ['documents.between' => 'Selecciona un documento o hasta ocho fotografías.'];
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, self::NO_STORE);
    }
}
