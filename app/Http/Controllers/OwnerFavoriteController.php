<?php

namespace App\Http\Controllers;

use App\Models\VetProfile;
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
        $userId = Auth::id();

        $saved = DB::transaction(function () use ($userId, $vet): bool {
            $exists = DB::table('favorite_vets')
                ->where('user_id', $userId)
                ->where('vet_profile_id', $vet->id)
                ->exists();

            if ($exists) {
                DB::table('favorite_vets')
                    ->where('user_id', $userId)
                    ->where('vet_profile_id', $vet->id)
                    ->delete();

                return false;
            }

            DB::table('favorite_vets')->insert([
                'user_id' => $userId,
                'vet_profile_id' => $vet->id,
                'created_at' => now(),
            ]);

            return true;
        });

        return response()->json(['saved' => $saved]);
    }
}
