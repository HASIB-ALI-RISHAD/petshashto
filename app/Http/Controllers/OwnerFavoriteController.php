<?php

namespace App\Http\Controllers;

use App\Models\VetProfile;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OwnerFavoriteController extends Controller
{
    /**
     * Toggle a Veterinarian in the authenticated Pet Parent's Saved Veterinarians list.
     */
    public function toggle(VetProfile $vet): JsonResponse
    {
        $userId = (int) Auth::id();
        $maxAttempts = 6;
        $saved = false;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $saved = DB::transaction(function () use ($userId, $vet): bool {
                    $exists = DB::table('favorite_vets')
                        ->where('user_id', $userId)
                        ->where('vet_profile_id', $vet->id)
                        ->lockForUpdate()
                        ->exists();

                    if ($exists) {
                        DB::table('favorite_vets')
                            ->where('user_id', $userId)
                            ->where('vet_profile_id', $vet->id)
                            ->delete();

                        return false;
                    }

                    try {
                        DB::table('favorite_vets')->insert([
                            'user_id' => $userId,
                            'vet_profile_id' => $vet->id,
                            'created_at' => now(),
                        ]);
                    } catch (UniqueConstraintViolationException|QueryException $e) {
                        if (! $this->isDuplicateConstraintException($e)) {
                            throw $e;
                        }

                        if (! DB::table('favorite_vets')
                            ->where('user_id', $userId)
                            ->where('vet_profile_id', $vet->id)
                            ->exists()) {
                            throw $e;
                        }
                    }

                    return true;
                });

                break;
            } catch (UniqueConstraintViolationException) {
                $saved = DB::table('favorite_vets')
                    ->where('user_id', $userId)
                    ->where('vet_profile_id', $vet->id)
                    ->exists();
                break;
            } catch (QueryException $e) {
                if ($this->isDuplicateConstraintException($e)) {
                    $saved = DB::table('favorite_vets')
                        ->where('user_id', $userId)
                        ->where('vet_profile_id', $vet->id)
                        ->exists();
                    break;
                }

                if ($this->isTransientLockException($e) && $attempt < $maxAttempts) {
                    usleep(random_int(15_000, 45_000));

                    continue;
                }

                throw $e;
            }
        }

        return response()->json(['saved' => $saved]);
    }

    private function isDuplicateConstraintException(QueryException $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException) {
            return true;
        }

        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            || in_array($driverCode, [19, 1062, 1555, 2067], true)
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    private function isTransientLockException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return $sqlState === '40001'
            || in_array($driverCode, [5, 6, 1205, 1213], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
