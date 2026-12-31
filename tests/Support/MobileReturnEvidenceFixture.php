<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReturnEvidenceFixture
{
    public const SIZE = 606;

    public const INSPECTION_REASON = 'Dano sintetico acreditado en las dos unidades inspeccionadas';

    public const SHA256 = '7c88f19cf05726a067a81678b4aba8ebba0dda93ecb1e847d9dcbb276263acec';

    public static function bytes(): string
    {
        return base64_decode(
            'JVBERi0xLjQKMSAwIG9iago8PCAvVHlwZSAvQ2F0YWxvZyAvUGFnZXMgMiAwIFIgPj4KZW5kb2JqCjIgMCBvYmoKPDwgL1R5cGUg'
            .'L1BhZ2VzIC9LaWRzIFszIDAgUl0gL0NvdW50IDEgPj4KZW5kb2JqCjMgMCBvYmoKPDwgL1R5cGUgL1BhZ2UgL1BhcmVudCAyIDAg'
            .'UiAvTWVkaWFCb3ggWzAgMCAzNjAgMTQwXSAvUmVzb3VyY2VzIDw8IC9Gb250IDw8IC9GMSA0IDAgUiA+PiA+PiAvQ29udGVudHMg'
            .'NSAwIFIgPj4KZW5kb2JqCjQgMCBvYmoKPDwgL1R5cGUgL0ZvbnQgL1N1YnR5cGUgL1R5cGUxIC9CYXNlRm9udCAvSGVsdmV0aWNh'
            .'ID4+CmVuZG9iago1IDAgb2JqCjw8IC9MZW5ndGggNjMgPj4Kc3RyZWFtCkJUIC9GMSAxNCBUZiA0MCA5NSBUZCAoTUFYSU1PIFdN'
            .'UyAtIGV2aWRlbmNpYSBzaW50ZXRpY2EpIFRqIEVUCmVuZHN0cmVhbQplbmRvYmoKeHJlZgowIDYKMDAwMDAwMDAwMCA2NTUzNSBm'
            .'IAowMDAwMDAwMDA5IDAwMDAwIG4gCjAwMDAwMDAwNTggMDAwMDAgbiAKMDAwMDAwMDExNSAwMDAwMCBuIAowMDAwMDAwMjQxIDAw'
            .'MDAwIG4gCjAwMDAwMDAzMTEgMDAwMDAgbiAKdHJhaWxlcgo8PCAvU2l6ZSA2IC9Sb290IDEgMCBSID4+CnN0YXJ0eHJlZgo0MjMK'
            .'JSVFT0YK',
            strict: true,
        );
    }

    public static function prepareDamagedReturn(ReturnCase $case, User $admin, User $operator): void
    {
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($admin, $case, 'authorize', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Autorizacion de devolucion de tres unidades', 'requires_client_decision' => true,
        ]);
        $workflow->execute($operator, $case, 'arrive', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Llegada sintetica de devolucion de tres unidades',
        ]);
        $line = $case->lines()->sole();
        $workflow->execute($operator, $case, 'receive', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'received' => 2, 'reason' => 'Cotejo de dos unidades presentadas',
        ]);
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('No se pudo preparar el PDF temporal de la cohorte.');
        }
        try {
            if (fwrite($file, self::bytes()) !== self::SIZE || ! fflush($file)) {
                throw new RuntimeException('El PDF temporal de la cohorte no está completo.');
            }
            $evidence = new UploadedFile(stream_get_meta_data($file)['uri'], 'inspeccion.pdf', 'application/pdf', test: true);
            $workflow->execute($operator, $case, 'inspect', [
                'operation_key' => (string) Str::uuid(), 'line_id' => $line->id,
                'classification' => 'damaged', 'lot' => $line->movement->lot, 'reason' => self::INSPECTION_REASON,
                'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2',
            ], $evidence);
        } finally {
            fclose($file);
        }
    }

    /** @return array<string, bool> */
    public static function audit(ReturnLine $line, bool $recorded): array
    {
        if (! $recorded) {
            return ['sin_evidencia' => $line->evidence_path === null && $line->evidence_mime === null && $line->evidence_hash === null];
        }
        $path = $line->evidence_path;
        $validPath = is_string($path) && preg_match('/\Areturn-inspections\/[A-Za-z0-9]{40}\.pdf\z/', $path) === 1;
        $private = Storage::disk('local');
        $present = $validPath && $private->exists($path);
        $sizeMatches = $present && $private->size($path) === self::SIZE;
        $content = $sizeMatches ? $private->get($path) : null;

        return [
            'evidencia.ruta_privada' => $present && ! Storage::disk('public')->exists($path),
            'evidencia.mime_y_vinculo' => $validPath && $line->evidence_mime === 'application/pdf'
                && $line->evidence_hash === self::SHA256 && ReturnLine::query()->where('evidence_path', $path)->count() === 1,
            'evidencia.bytes' => $sizeMatches && is_string($content) && hash('sha256', $content) === self::SHA256,
        ];
    }
}
