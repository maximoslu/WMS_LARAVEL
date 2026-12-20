<?php

namespace App\Services\Training;

use App\Models\TrainingProgress;
use App\Models\TrainingWorkspace;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TrainingPractice
{
    public function __construct(private readonly TrainingAccess $access, private readonly TrainingCurriculum $curriculum) {}

    public function respond(User $learner, int $workspaceId, string $key, int $revision, string $answer): string
    {
        return DB::transaction(function () use ($learner, $workspaceId, $key, $revision, $answer): string {
            $workspace = TrainingWorkspace::query()->with(['client', 'warehouse'])->lockForUpdate()->findOrFail($workspaceId);
            $this->access->authorize($learner, $workspace, lock: true);
            $lesson = $this->curriculum->lessons($workspace, $learner)[$key] ?? null;
            abort_unless($lesson, 404);
            if (! array_key_exists($answer, $lesson['options'])) {
                throw ValidationException::withMessages(['answer' => 'Elige una respuesta de esta práctica.']);
            }

            $progress = $workspace->progress()->firstOrCreate([
                'user_id' => $learner->id, 'lesson' => $key, 'lesson_version' => TrainingCurriculum::VERSION,
            ]);
            if ($progress->completed_at !== null) {
                return 'completed';
            }
            if ($progress->revision !== $revision) {
                return 'unchanged';
            }

            $correct = $lesson['answer'] === $answer;
            $progress->update([
                'revision' => $progress->revision + 1,
                'corrections' => $progress->corrections + (int) ! $correct,
                'completed_at' => $correct ? now() : null,
                'step' => $correct ? 1 : 0,
            ]);

            return $correct ? 'completed' : 'retry';
        }, 3);
    }

    /** @return array<string, TrainingProgress> */
    public function records(User $learner, TrainingWorkspace $workspace): array
    {
        return $workspace->progress()->where('user_id', $learner->id)
            ->where('lesson_version', TrainingCurriculum::VERSION)->get()->keyBy('lesson')->all();
    }
}
