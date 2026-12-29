<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Services\MerchandiseRequests\OfficeOrderImport;
use App\Services\MerchandiseRequests\OrderImportFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class OfficeOrderImportController extends Controller
{
    private const SESSION_KEY = 'office_order_import';

    public function index(Request $request, OfficeOrderImport $import): View
    {
        $state = $this->current($request);
        $client = isset($state['client']) ? Client::query()->where('active', true)->find($state['client']) : null;

        return view('merchandise-requests.import', [
            'client' => $client,
            'clients' => Client::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'columns' => OrderImportFile::COLUMNS,
            'state' => $state,
            'mappingColumns' => $client ? ($state['mappingColumns'] ?? []) : [],
            'preview' => $client && isset($state['rows']) ? $import->inspect($client, $state['rows']) : null,
            'orders' => $client && isset($state['created'])
                ? MerchandiseRequest::query()->where('client_id', $client->id)->whereKey($state['created'])->orderBy('id')->get()
                : collect(),
        ]);
    }

    public function template(string $format): BinaryFileResponse|StreamedResponse
    {
        $headers = array_values(OrderImportFile::COLUMNS);
        if ($format === 'csv') {
            return $this->csv('plantilla-pedidos-maximo.csv', [$headers]);
        }

        $path = tempnam(sys_get_temp_dir(), 'pedidos_xlsx_');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Pedidos');
        $writer->addRow(Row::fromValues($headers));
        $writer->close();

        return response()->download($path, 'plantilla-pedidos-maximo.xlsx')->deleteFileAfterSend(true);
    }

    public function preview(Request $request, OrderImportFile $file): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->where('active', true)],
            'workbook' => ['required', 'file', 'extensions:csv,xlsx', 'max:2048'],
        ]);
        $uploaded = $data['workbook'];
        $source = $file->read($uploaded->getRealPath(), strtolower($uploaded->getClientOriginalExtension()));
        $mappingColumns = $file->columns($source);
        $automatic = $file->automatic($mappingColumns);
        $mapped = $automatic === null ? [] : $file->map($source, $automatic);

        $request->session()->put(self::SESSION_KEY, [
            ...$mapped,
            'source' => $source,
            'mappingColumns' => $mappingColumns,
            'token' => (string) Str::uuid(),
            'batch' => (string) Str::uuid(),
            'user' => $request->user()->id,
            'client' => (int) $data['client_id'],
            'expires' => now()->addMinutes(30)->timestamp,
        ]);

        return $this->backToImport();
    }

    public function map(Request $request, OrderImportFile $file): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'mapping' => ['required', 'array', 'max:24'],
            'mapping.*' => ['required', 'string', Rule::in([...array_keys(OrderImportFile::COLUMNS), OrderImportFile::EXCLUDE])],
            'reset_corrections' => ['sometimes', 'accepted'],
        ], [
            'mapping.*.required' => 'Selecciona un campo o excluye explícitamente cada columna del archivo.',
        ]);
        $state = $this->matching($request, $data['token']);
        abort_unless(isset($state['source']), 409, 'El archivo original ya no está disponible para cambiar las columnas.');
        Client::query()->where('active', true)->findOrFail($state['client']);

        if (($state['has_corrections'] ?? false) && ! $request->boolean('reset_corrections')) {
            return $this->backToImport()->withInput()->withErrors([
                'mapping' => 'Confirma que quieres volver a los valores del archivo antes de cambiar las columnas.',
            ]);
        }

        $mapped = $file->map($state['source'], $data['mapping']);
        $request->session()->put(self::SESSION_KEY, [
            ...$state,
            ...$mapped,
            'has_corrections' => false,
            'token' => (string) Str::uuid(),
        ]);

        return $this->backToImport();
    }

    public function correct(Request $request, int $row): RedirectResponse
    {
        $rules = ['token' => ['required', 'uuid']];
        foreach (array_keys(OrderImportFile::COLUMNS) as $field) {
            $rules["values.$field"] = [in_array($field, ['box', 'lot', 'location'], true) ? 'sometimes' : 'present', 'nullable', 'string', 'max:256'];
        }
        $data = $request->validate($rules);
        $state = $this->matching($request, $data['token']);
        abort_unless(isset($state['rows'][$row]), 404);

        $state['rows'][$row] = array_map(fn ($value) => trim((string) $value), $data['values'] + array_fill_keys(array_keys(OrderImportFile::COLUMNS), ''));
        $state['token'] = (string) Str::uuid();
        $state['has_corrections'] = true;
        $request->session()->put(self::SESSION_KEY, $state);

        return $this->backToImport()->withFragment("fila-$row");
    }

    public function confirm(Request $request, OfficeOrderImport $import): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'box_review' => ['nullable', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        $state = $this->matching($request, $data['token']);
        if (isset($state['created'])) {
            return $this->backToImport();
        }

        abort_unless(isset($state['rows']), 409, 'Asigna las columnas y revisa las filas antes de confirmar.');
        $client = Client::query()->where('active', true)->findOrFail($state['client']);
        $result = $import->confirm($client, $request->user(), $state['rows'], $state['batch'], $data['box_review'] ?? null);
        if ($result['preview'] !== null) {
            return $this->backToImport()->withErrors([
                'confirm' => 'Hay filas con incidencias. Revisa la previsualización actualizada.',
            ]);
        }

        $state['created'] = $result['created'];
        unset($state['rows'], $state['source'], $state['mappingColumns'], $state['mapping'], $state['ignored'], $state['has_corrections']);
        $request->session()->put(self::SESSION_KEY, $state);

        return $this->backToImport();
    }

    public function report(Request $request, string $token, OfficeOrderImport $import): StreamedResponse
    {
        $state = $this->matching($request, $token);
        abort_unless(isset($state['rows']), 404);

        $client = Client::query()->where('active', true)->findOrFail($state['client']);
        $preview = $import->inspect($client, $state['rows']);
        $rows = [['Fila', 'Estado', 'Incidencia']];
        foreach (['errors' => 'Error', 'warnings' => 'Advertencia'] as $type => $label) {
            foreach ($preview[$type] as $number => $messages) {
                foreach ($messages as $message) {
                    $rows[] = [$number, $label, $message];
                }
            }
        }

        return $this->csv('incidencias-importacion-pedidos.csv', $rows);
    }

    private function current(Request $request): ?array
    {
        $state = $request->session()->get(self::SESSION_KEY);

        return $state && $state['user'] === $request->user()->id && $state['expires'] >= now()->timestamp
            ? $state
            : null;
    }

    private function matching(Request $request, string $token): array
    {
        $state = $this->current($request);
        abort_unless($state && hash_equals($state['token'], $token), 409, 'Vuelve a abrir la previsualización vigente de la importación.');

        return $state;
    }

    private function csv(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($stream, $row, separator: ';', escape: '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function backToImport(): RedirectResponse
    {
        return redirect()->route('merchandise-requests.import.index');
    }
}
