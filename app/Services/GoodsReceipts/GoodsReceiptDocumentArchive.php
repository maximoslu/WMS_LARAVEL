<?php

namespace App\Services\GoodsReceipts;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\GoodsReceipts\DocumentDisplayNamer;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use ZipArchive;

final class GoodsReceiptDocumentArchive
{
    public const MAX_DOCUMENTS = 10;

    public const MAX_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private readonly GoodsReceiptDocumentStorage $storage,
        private readonly InboundNotices $inbound,
        private readonly AuditLogService $audit,
    ) {}

    public static function allows(User $actor, int $clientId): bool
    {
        return $actor->active && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || (int) $actor->client_id === $clientId);
    }

    public function preview(Client $client, User $actor, array $ids): array
    {
        $documents = [];
        foreach ($this->documents($client, $actor, $ids) as [$metadata]) {
            $documents[$metadata['id']] = $metadata;
        }

        return $documents;
    }

    public function download(Client $client, User $actor, array $selection): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wms-albaranes-');
        if ($path === false) {
            $this->archiveError();
        }

        try {
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::OVERWRITE) !== true) {
                $this->archiveError();
            }

            try {
                foreach ($this->documents($client, $actor, array_keys($selection)) as [$metadata, $contents]) {
                    $previous = $selection[$metadata['id']];
                    if ($previous !== $metadata) {
                        $this->invalid('Ha cambiado un albarán de la selección. Vuelve al listado y revisa el paquete.');
                    }

                    if (! $archive->addFromString($metadata['filename'], $contents)) {
                        $this->archiveError();
                    }
                }
            } finally {
                $closed = $archive->close();
            }

            if (! $closed) {
                $this->archiveError();
            }

            $this->audit->record(
                event: 'goods_receipt_documents_archive_prepared',
                module: 'goods_receipts',
                description: 'Paquete de documentos de entrada preparado para descarga.',
                user: $actor,
                clientId: $client->id,
                newValues: ['receipt_ids' => array_keys($selection), 'file_count' => count($selection)],
            );

            return $path;
        } catch (\Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $exception;
        }
    }

    /** @return Collection<int, GoodsReceipt> */
    public function visibleReceipts(Client $client, User $actor, array $ids): Collection
    {
        abort_unless(self::allows($actor, $client->id), 403);

        $receipts = GoodsReceipt::query()->where('client_id', $client->id)->whereKey($ids)
            ->with(['supplier', 'inboundNotice'])
            ->get()->keyBy('id');

        if ($receipts->count() !== count($ids)) {
            $this->invalid('Alguna entrada de la selección ya no está disponible para este cliente.');
        }

        foreach ($receipts as $receipt) {
            try {
                $this->inbound->authorizeReceipt($actor, $receipt);
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
                $this->invalid('Alguna entrada de la selección está fuera de tu ámbito autorizado.');
            }
        }

        return $receipts;
    }

    /** @return Generator<int, array{0: array, 1: string}> */
    private function documents(Client $client, User $actor, array $ids): Generator
    {
        $receipts = $this->visibleReceipts($client, $actor, $ids);
        $remaining = self::MAX_BYTES;
        foreach ($ids as $id) {
            $receipt = $receipts->get($id);
            $number = $receipt->receipt_number ?: 'Entrada #'.$id;
            $contents = $this->read($receipt, $number, $remaining);
            $bytes = strlen($contents);
            $remaining -= $bytes;
            $extension = $this->extension($receipt, $number);

            yield [[
                'id' => $receipt->id,
                'number' => $number,
                'date' => $receipt->received_at?->format('d/m/Y'),
                'filename' => substr(DocumentDisplayNamer::baseName($receipt), 0, 100).'_Entrada'.$id.'.'.$extension,
                'bytes' => $bytes,
                'fingerprint' => hash('sha256', $contents),
            ], $contents];
        }
    }

    private function read(GoodsReceipt $receipt, string $number, int $remaining): string
    {
        $disk = $this->storage->resolveDisk($receipt->document_path);
        if ($disk === null) {
            $this->invalid("El archivo adjunto de $number no está disponible.");
        }

        $stream = Storage::disk($disk)->readStream($receipt->document_path);
        if (! is_resource($stream)) {
            $this->invalid("No se pudo leer el archivo adjunto de $number.");
        }

        try {
            $contents = stream_get_contents($stream, $remaining + 1);
        } finally {
            fclose($stream);
        }

        if ($contents === false || $contents === '') {
            $this->invalid("El archivo adjunto de $number no contiene datos legibles.");
        }
        if (strlen($contents) > $remaining) {
            $this->invalid('El conjunto supera los 50 MiB. Selecciona menos albaranes.');
        }

        return $contents;
    }

    private function extension(GoodsReceipt $receipt, string $number): string
    {
        $extension = match ($receipt->document_mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => strtolower(pathinfo($receipt->document_original_name ?: $receipt->document_path, PATHINFO_EXTENSION)),
        };
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $this->invalid("El archivo adjunto de $number tiene un formato que el paquete no admite.");
        }

        return $extension;
    }

    private function archiveError(): never
    {
        $this->invalid('No se pudo preparar el archivo ZIP. Vuelve a seleccionar los albaranes.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['receipts' => $message]);
    }
}
