<?php

namespace App\Services;

use App\Models\EventUsers;
use Illuminate\Http\Request;

class EventUsersBulkResolverService
{
    /**
     * Check if the request asks to target all event_users for an event.
     */
    public static function isAllRequested(Request $request): bool
    {
        return filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Populate $request->users from DB when all=true and event_id is provided.
     * Supports:
     * - 'objects' (default): [['id' => 1, 'users_count' => 2, 'count' => 2], ...]
     * - 'ids': [1, 2, 3, ...]
     */
    public static function mergeAllUsersIfRequested(
        Request $request,
        string $format = 'objects',
        bool $includeTrashed = false
    ): void {
        if (!self::isAllRequested($request)) {
            return;
        }

        $eventId = $request->input('event_id');
        if (empty($eventId)) {
            return;
        }

        $query = $includeTrashed ? EventUsers::withTrashed() : EventUsers::query();
        $query->where('event_id', $eventId);

        if ($request->filled('status')) {
            EventUsersFilterService::applyStatusFilter($query, $request);
        }

        $rows = $query->get(['id', 'users_count']);

        if ($format === 'ids') {
            $request->merge([
                'users' => $rows->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ]);
            return;
        }

        $request->merge([
            'users' => $rows->map(function ($row) {
                $count = (int) ($row->users_count ?? 1);
                return [
                    'id'          => (int) $row->id,
                    'users_count' => $count,
                    'count'       => $count,
                ];
            })->values()->all(),
        ]);
    }
}
