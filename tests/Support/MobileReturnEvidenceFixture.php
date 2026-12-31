<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ReturnLine;
use Illuminate\Support\Facades\Storage;

final class MobileReturnEvidenceFixture
{
    public const SIZE = 606;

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
