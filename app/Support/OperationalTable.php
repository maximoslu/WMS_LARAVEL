<?php

namespace App\Support;

use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shared presentation operations on a query already scoped by its controller. */
final class OperationalTable
{
    public readonly string $status;

    public readonly string $sort;

    public function __construct(
        private readonly Builder $scope,
        Request $request,
        public readonly array $statuses,
        public readonly array $sorts,
        string $defaultStatus = 'all',
        private readonly string $statusColumn = 'status',
        private readonly array $statusValues = [],
    ) {
        $status = (string) $request->string('status', $defaultStatus);
        $sort = (string) $request->string('sort');
        $this->status = $status === 'all' || array_key_exists($status, $statuses) ? $status : $defaultStatus;
        $this->sort = array_key_exists($sort, $sorts) ? $sort : '';
    }

    public static function returnUrl(Request $request, string $route, array $fallback = []): string
    {
        $base = route($route);
        $expected = parse_url($base);
        $source = parse_url((string) $request->headers->get('referer'));
        foreach (['scheme', 'host', 'port', 'path'] as $part) {
            if (($source[$part] ?? null) !== ($expected[$part] ?? null)) {
                return route($route, $fallback);
            }
        }

        parse_str($source['query'] ?? '', $filters);
        $filters = array_filter(array_intersect_key($filters, array_flip([
            'client_id', 'supplier_id', 'search', 'status', 'sort', 'page', 'date_from', 'date_to',
            'lot', 'item_id', 'location', 'location_id', 'location_state', 'stock_state',
            'batch_status', 'stock_category', 'only_peaks', 'per_page', 'prepared', 'shipped_on', 'incidents',
        ])), fn ($value) => is_string($value) && strlen($value) <= 500);

        if ($request->user()?->hasRole(Role::CLIENTE)) {
            unset($filters['client_id'], $filters['item_id'], $filters['location'], $filters['location_id']);
        }

        return route($route, $filters);
    }

    public function counts(): array
    {
        $counts = (clone $this->scope)->toBase()->reorder()
            ->select($this->statusColumn)->selectRaw('COUNT(*) AS total')
            ->groupBy($this->statusColumn)->pluck('total', $this->statusColumn);

        $result = ['all' => (int) $counts->sum()];
        foreach ($this->statuses as $key => $label) {
            $result[$key] = (int) ($counts[$this->statusValues[$key] ?? $key] ?? 0);
        }

        return $result;
    }

    public function query(): Builder
    {
        $query = clone $this->scope;
        if ($this->status !== 'all') {
            $query->where($this->statusColumn, $this->statusValues[$this->status] ?? $this->status);
        }
        if ($this->sort !== '') {
            [, $column, $direction] = $this->sorts[$this->sort];
            $query->reorder($column, $direction);
        }

        return $query->orderByDesc($query->getModel()->getQualifiedKeyName());
    }

    public function csv(string $filename, array $headers, callable $row): StreamedResponse
    {
        return self::streamCsv($filename, $headers, $this->query()->lazy(250), $row);
    }

    public static function streamCsv(string $filename, array $headers, iterable $records, callable $row): StreamedResponse
    {
        return response()->streamDownload(static function () use ($records, $headers, $row): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ';', '"', '');
            foreach ($records as $record) {
                $values = array_map(static function (mixed $value): mixed {
                    return is_string($value) && preg_match('/^\s*[=+\-@]|\A[\t\r\n]/u', $value)
                        ? "'".$value : $value;
                }, $row($record));
                fputcsv($stream, $values, ';', '"', '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
