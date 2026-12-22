<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PointSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReferralCodeController extends Controller
{
    /**
     * Fetch the authenticated user's unique referral code and whether they can enter another user's code.
     */
    public function myCode()
    {
        $user = auth()->user();

        if (empty($user->code)) {
            $user->code = User::generateUniqueCode();
            $user->save();
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'code'           => $user->code,
                'can_enter_code' => is_null($user->referred_by),
                'points'         => (int) $user->points,
            ],
        ]);
    }

    /**
     * Apply another user's referral code.
     * Awards point_settings.new_user points to the code owner once per user.
     */
    public function applyCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string',
        ], [
            'code.required' => 'Referral code is required.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $inputCode = strtoupper(trim($request->code));
        $authUser = auth()->user();

        return DB::transaction(function () use ($authUser, $inputCode) {
            $currentUser = User::where('id', $authUser->id)->lockForUpdate()->first();

            if (!is_null($currentUser->referred_by)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'You have already used a referral code before.',
                ], 400);
            }

            $codeOwner = User::where('code', $inputCode)->lockForUpdate()->first();

            if (!$codeOwner) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Invalid referral code.',
                ], 404);
            }

            if ($codeOwner->id === $currentUser->id) {
                return response()->json([
                    'status'  => false,
                    'message' => 'You cannot use your own referral code.',
                ], 400);
            }

            $pointSetting = PointSetting::first();
            $bonusPoints = $pointSetting ? (int) $pointSetting->new_user : 0;

            if ($bonusPoints > 0) {
                $codeOwner->increment('points', $bonusPoints);
            }

            $currentUser->update([
                'referred_by' => $codeOwner->id,
            ]);

            return response()->json([
                'status'  => true,
                'message' => 'Referral code applied successfully.',
                'data'    => [
                    'applied_code'       => $codeOwner->code,
                    'can_enter_code'     => false,
                    'owner_points_added' => $bonusPoints,
                ],
            ]);
        });
    }
}
