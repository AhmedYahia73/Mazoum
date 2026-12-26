<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class EventUsersFilterService
{
    /**
     * Apply optional status query filter to an event_users query.
     */
    public static function applyStatusFilter(Builder $query, Request $request): Builder
    {
        if (!$request->filled('status')) {
            return $query;
        }

        $status = $request->input('status');

        if (is_array($status)) {
            $statuses = array_values(array_filter(
                array_map(static fn ($value) => trim((string) $value), $status),
                static fn ($value) => $value !== ''
            ));

            return empty($statuses) ? $query : $query->whereIn('status', $statuses);
        }

        $status = trim((string) $status);

        return $status === '' ? $query : $query->where('status', $status);
    }
}
