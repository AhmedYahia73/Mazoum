<?php

namespace App\Services;

use App\Models\Events;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class EventSendingTypeService
{
    public const ALLOWED_TYPES = ['new_send', 'old_send'];

    /**
     * Resolve the sending_type scope from route defaults (strict) or optional request input.
     */
    public static function resolveScope(Request $request): ?string
    {
        $routeScope = self::resolveRouteScope($request);
        if ($routeScope !== null) {
            return $routeScope;
        }

        $inputScope = $request->input('sending_type') ?? $request->query('sending_type');
        if (is_string($inputScope) && in_array($inputScope, self::ALLOWED_TYPES, true)) {
            return $inputScope;
        }

        return null;
    }

    /**
     * Resolve the strict scope defined on the route only (used for create/update/delete).
     */
    public static function resolveRouteScope(Request $request): ?string
    {
        $routeScope = $request->route('sending_type_scope');
        if (is_string($routeScope) && in_array($routeScope, self::ALLOWED_TYPES, true)) {
            return $routeScope;
        }

        foreach (self::ALLOWED_TYPES as $type) {
            if ($request->is("admin/events/{$type}", "admin/events/{$type}/*")) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Apply sending_type filter to an Events query if a scope is active.
     */
    public static function applyScope(Builder $query, Request $request): Builder
    {
        $scope = self::resolveScope($request);
        if ($scope !== null) {
            $query->where('sending_type', $scope);
        }

        return $query;
    }

    /**
     * Apply optional date filters (date, date_from, date_to) to an Events list query.
     */
    public static function applyDateFilter(Builder $query, Request $request): Builder
    {
        if ($request->filled('date')) {
            $query->whereDate('date', $request->query('date') ?? $request->input('date'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->query('date_from') ?? $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->query('date_to') ?? $request->input('date_to'));
        }

        return $query;
    }

    /**
     * Apply both sending_type scope and optional date filters for list endpoints.
     */
    public static function applyListFilters(Builder $query, Request $request): Builder
    {
        self::applyScope($query, $request);

        return self::applyDateFilter($query, $request);
    }

    /**
     * Return a route-scoped Events query (including trashed when requested).
     * Intentionally ignores request body/query sending_type so legacy POST /admin/events/{id}
     * updates can change sending_type without causing a false 404.
     */
    public static function query(Request $request, bool $withTrashed = false): Builder
    {
        $query = $withTrashed ? Events::withTrashed() : Events::query();
        $scope = self::resolveRouteScope($request);
        if ($scope !== null) {
            $query->where('sending_type', $scope);
        }

        return $query;
    }

    /**
     * Force sending_type inside an input array when route scope is set.
     */
    public static function enforceInputScope(array $input, Request $request): array
    {
        $scope = self::resolveRouteScope($request);
        if ($scope !== null) {
            $input['sending_type'] = $scope;
        }

        return $input;
    }
}
