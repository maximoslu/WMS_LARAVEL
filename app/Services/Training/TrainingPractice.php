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
            [$workspace, $lesson] = $this->lockedLesson($learner, $workspaceId, $key);

            $progress = $workspace->progress()->firstOrNew([
                'user_id' => $learner->id, 'lesson' => $key, 'lesson_version' => TrainingCurriculum::VERSION,
            ]);
            if ($progress->completed_at !== null) {
                return 'completed';
            }
            if ($progress->revision !== $revision) {
                return 'unchanged';
            }

            $checks = $lesson['checks'] ?? [$lesson];
            $check = $checks[$progress->step];
            if (! array_key_exists($answer, $check['options'])) {
                throw ValidationException::withMessages(['answer' => 'Elige una respuesta de este paso.']);
            }

            $correct = $check['answer'] === $answer;
            $step = $progress->step + (int) $correct;
            $complete = $step === count($checks);
            $progress->fill([
                'revision' => $progress->revision + 1,
                'corrections' => $progress->corrections + (int) ! $correct,
                'completed_at' => $complete ? now() : null,
                'step' => $step,
            ])->save();

            return $complete ? 'completed' : ($correct ? 'advance' : 'retry');
        }, 3);
    }

    public function restart(User $learner, int $workspaceId, string $key, int $revision): string
    {
        return DB::transaction(function () use ($learner, $workspaceId, $key, $revision): string {
            [$workspace, $lesson] = $this->lockedLesson($learner, $workspaceId, $key);
            abort_unless(isset($lesson['checks']), 404);

            $progress = $workspace->progress()->where('user_id', $learner->id)->where('lesson', $key)
                ->where('lesson_version', TrainingCurriculum::VERSION)->first();
            if (! $progress || $progress->revision !== $revision || ($progress->step === 0 && $progress->corrections === 0)) {
                return 'unchanged';
            }

            $progress->update(['step' => 0, 'revision' => $progress->revision + 1, 'corrections' => 0, 'completed_at' => null]);

            return 'restarted';
        }, 3);
    }

    /** @return array<string, TrainingProgress> */
    public function records(User $learner, TrainingWorkspace $workspace): array
    {
        return $workspace->progress()->where('user_id', $learner->id)
            ->where('lesson_version', TrainingCurriculum::VERSION)->get()->keyBy('lesson')->all();
    }

    /** @return array{TrainingWorkspace, array} */
    private function lockedLesson(User $learner, int $workspaceId, string $key): array
    {
        $workspace = TrainingWorkspace::query()->with(['client', 'warehouse'])->lockForUpdate()->findOrFail($workspaceId);
        $this->access->authorize($learner, $workspace, lock: true);
        $lesson = $this->curriculum->lessons($workspace, $learner)[$key] ?? null;
        abort_unless($lesson, 404);

        return [$workspace, $lesson];
    }
}
