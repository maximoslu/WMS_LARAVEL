<?php

namespace App\Http\Controllers;

use App\Services\Pda\PdaIdentity;
use App\Support\AcademyCatalog;
use App\Support\WmsNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class AcademyController extends Controller
{
    public function __construct(private readonly AcademyCatalog $catalog) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(AcademyCatalog::allows($user), 403);

        $guides = $this->catalog->guides($user);
        $departments = array_intersect_key(AcademyCatalog::DEPARTMENTS, array_flip(array_column($guides, 'department')));
        $topics = array_intersect_key(AcademyCatalog::TOPICS, array_flip(array_column($guides, 'topic')));
        $query = $this->filter($request, 'q');
        $department = $this->filter($request, 'departamento');
        $topic = $this->filter($request, 'operacion');

        $filtered = array_filter($guides, fn (array $guide): bool => ($department === '' || $guide['department'] === $department)
            && ($topic === '' || $guide['topic'] === $topic)
            && $this->catalog->matches($query, $guide['title'], $guide['summary'], ...$guide['aliases']));

        $reference = require resource_path('academy/reference.php');
        $reference = array_map(fn (array $items): array => array_filter($items, fn (array $item): bool => $this->catalog->matches($query, $item['title'], $item['text'])), $reference);

        return view('academy.index', [
            'navigationSections' => WmsNavigation::sectionsForUser($user),
            'departments' => $departments,
            'topics' => $topics,
            'query' => $query,
            'department' => $department,
            'topic' => $topic,
            'guides' => $filtered,
            'reference' => $reference,
        ]);
    }

    public function show(Request $request, string $guide): View
    {
        $user = $request->user();
        abort_unless(AcademyCatalog::allows($user), 403);

        $entry = $this->catalog->guides($user)[$guide] ?? abort(404);

        return view('academy.show', [
            'guide' => $entry,
            'imageRoute' => 'academy.image',
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    public function terminal(Request $request, PdaIdentity $identity): Response
    {
        $guides = $this->catalog->guides($identity->context($request)['user'], terminal: true);
        abort_if($guides === [], 403);

        return response()->view('academy.terminal', ['guides' => $guides])
            ->header('Cache-Control', 'private, no-store');
    }

    public function image(Request $request, string $guide): Response
    {
        return $this->screenshot($this->catalog->guides($request->user()), $guide);
    }

    public function terminalImage(Request $request, PdaIdentity $identity, string $guide): Response
    {
        return $this->screenshot($this->catalog->guides($identity->context($request)['user'], terminal: true), $guide);
    }

    private function screenshot(array $guides, string $guide): Response
    {
        $image = $guides[$guide]['image'] ?? abort(404);

        return response()->file(resource_path('academy/images/'.$image['file']), [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function filter(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim(Str::substr($value, 0, 100)) : '';
    }
}
