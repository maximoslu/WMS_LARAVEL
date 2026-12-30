<?php

namespace App\Services\GoodsReceipts;

use App\Support\GoodsReceipts\GoodsReceiptDocumentRules;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GoodsReceiptPhotoBundle
{
    public const MAX_PHOTOS = 8;

    private const MAX_TOTAL_PIXELS = 48_000_000;

    /** @param list<UploadedFile> $files */
    public function make(array $files): UploadedFile
    {
        if (count($files) === 1) {
            return $files[0];
        }

        $maxBytes = GoodsReceiptDocumentRules::MAX_SIZE_KB * 1024;
        $totalBytes = array_sum(array_map(static fn (UploadedFile $file): int => (int) $file->getSize(), $files));
        if ($totalBytes > $maxBytes) {
            $this->invalid('El conjunto de fotografías no puede superar los 50 MB.');
        }

        $totalPixels = 0;
        $pages = [];
        $photos = [];
        foreach ($files as $file) {
            $widthAndHeight = @getimagesize($file->getPathname());
            if ($widthAndHeight === false || ! in_array($widthAndHeight['mime'], ['image/jpeg', 'image/png'], true)) {
                $this->invalid('Para reunir varias páginas, selecciona fotografías JPG o PNG. Un PDF de varias páginas se adjunta como un solo archivo.');
            }

            [$width, $height] = $widthAndHeight;
            $totalPixels += $width * $height;
            if ($width < 1 || $height < 1 || $totalPixels > self::MAX_TOTAL_PIXELS) {
                $this->invalid('La resolución de las fotografías es demasiado alta para reunirlas. Reduce la resolución o adjunta un PDF.');
            }

            $photos[] = [$file, $width, $height, $widthAndHeight['mime']];
        }

        $seen = [];
        foreach ($photos as $index => [$file, $width, $height, $mime]) {
            $contents = file_get_contents($file->getPathname());
            if ($contents === false || $contents === '') {
                $this->invalid('No se pudo leer una de las fotografías. Vuelve a seleccionarla.');
            }
            $checksum = hash('sha256', $contents);
            if (isset($seen[$checksum])) {
                $this->invalid('Hay fotografías repetidas. Retira la copia antes de guardar el albarán.');
            }
            $seen[$checksum] = true;
            $scale = min(540 / $width, 770 / $height);
            $size = sprintf('width:%dpt;height:%dpt', (int) round($width * $scale), (int) round($height * $scale));
            $pageBreak = $index === 0 ? '' : ' style="page-break-before:always"';
            $pages[] = '<div'.$pageBreak.'><img style="'.$size.'" src="data:'.$mime.';base64,'.base64_encode($contents).'"></div>';
        }

        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]);
        // The HTML contains only generated dimensions and bytes from validated image uploads.
        $pdf = new Dompdf($options);
        $pdf->setPaper('a4');
        $pdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:20pt}body{margin:0}div{text-align:center}img{display:block;margin:auto}</style></head><body>'.implode('', $pages).'</body></html>');
        try {
            $pdf->render();
            if ($pdf->getCanvas()->get_page_count() !== count($files)) {
                $this->invalid('No se pudieron reunir las fotografías en un único documento.');
            }
            $contents = $pdf->output();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->invalid('No se pudieron reunir las fotografías. Prueba con imágenes JPG nítidas o un archivo PDF.');
        }

        if (strlen($contents) > $maxBytes) {
            $this->invalid('El PDF resultante no puede superar los 50 MB.');
        }
        $path = tempnam(sys_get_temp_dir(), 'wms-albaran-');
        if ($path === false || file_put_contents($path, $contents, LOCK_EX) === false) {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
            $this->invalid('No se pudo preparar el PDF. Vuelve a intentarlo.');
        }

        return new UploadedFile($path, 'Albaran-fotografias.pdf', 'application/pdf', test: true);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['documents' => $message]);
    }
}
