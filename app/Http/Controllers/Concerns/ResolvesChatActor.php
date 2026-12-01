<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ResolvesChatActor
{
    /**
     * Resolve authenticated actor from Bearer token, custom "token" header, or active session/guard.
     *
     * @param Request $request
     * @return mixed
     */
    protected function resolveActor(Request $request)
    {
        $bearer = $request->bearerToken();
        if ($bearer) {
            $sanctumUser = auth('sanctum')->user();
            if ($sanctumUser) {
                return $sanctumUser;
            }

            $user = User::withoutGlobalScopes()->where('token', $bearer)->first();
            if ($user) {
                return $user;
            }

            $admin = Admin::where('remember_token', $bearer)->first();
            if ($admin) {
                return $admin;
            }

            return null;
        }

        $headerToken = $request->header('token');
        if ($headerToken) {
            $user = User::withoutGlobalScopes()->where('token', $headerToken)->first();
            if ($user) {
                return $user;
            }

            $admin = Admin::where('remember_token', $headerToken)->first();
            if ($admin) {
                return $admin;
            }

            return null;
        }

        return auth('sanctum')->user()
            ?? auth('api')->user()
            ?? auth('admin')->user()
            ?? $request->user()
            ?? Auth::user();
    }

    /**
     * Determine whether the actor is an Admin or Employee.
     *
     * @param mixed $actor
     * @return bool
     */
    protected function isAdminOrEmployee($actor): bool
    {
        if (!$actor) {
            return false;
        }

        $role = $actor->role ?? ($actor->user_type ?? 'user');

        return in_array($role, ['admin', 'employee']);
    }
}
