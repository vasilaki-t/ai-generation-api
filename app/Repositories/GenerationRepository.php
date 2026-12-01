<?php

namespace App\Repositories;

use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GenerationRepository
{
    public function create(User $user, array $attributes, ?string $idempotencyKey): Generation
    {
        if ($idempotencyKey === null) {
            return $user->generations()->create($attributes);
        }

        return $user->generations()->createOrFirst(['idempotency_key' => $idempotencyKey], $attributes);
    }

    public function findForUser(User $user, int $id): Generation
    {
        return $user->generations()->findOrFail($id);
    }

    public function paginateForUser(User $user, ?GenerationStatus $status, ?GenerationType $type, int $perPage): CursorPaginator
    {
        return $user->generations()
            ->select(['id', 'user_id', 'type', 'model', 'prompt', 'status', 'error', 'attempts', 'created_at', 'completed_at'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->orderByDesc('id')
            ->cursorPaginate($perPage)
            ->withQueryString();
    }

    public function claim(int $id, CarbonInterface $staleBefore): ?Generation
    {
        return DB::transaction(function () use ($id, $staleBefore): ?Generation {
            $generation = Generation::query()->lockForUpdate()->find($id);

            if ($generation === null || ! $generation->isClaimable($staleBefore)) {
                return null;
            }

            $generation->forceFill([
                'status' => GenerationStatus::Processing,
                'attempts' => $generation->attempts + 1,
                'started_at' => now(),
            ])->save();

            return $generation;
        });
    }

    public function release(int $id): void
    {
        $this->transition($id, [GenerationStatus::Processing], ['status' => GenerationStatus::Pending]);
    }

    public function markCompleted(int $id, string $output): void
    {
        $this->transition($id, [GenerationStatus::Processing], [
            'status' => GenerationStatus::Completed,
            'output' => $output,
            'error' => null,
            'completed_at' => now(),
        ]);
    }

    public function markFailed(int $id, string $error): void
    {
        $this->transition($id, [GenerationStatus::Pending, GenerationStatus::Processing], [
            'status' => GenerationStatus::Failed,
            'error' => Str::limit($error, 250),
            'completed_at' => now(),
        ]);
    }

    /**
     * @param  list<GenerationStatus>  $from
     */
    private function transition(int $id, array $from, array $values): void
    {
        Generation::query()
            ->whereKey($id)
            ->whereIn('status', $from)
            ->update($values);
    }
}
