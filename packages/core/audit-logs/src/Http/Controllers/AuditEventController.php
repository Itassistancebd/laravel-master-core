<?php

namespace MasterCore\AuditLogs\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use MasterCore\AuditLogs\Http\Requests\IndexAuditEventsRequest;
use MasterCore\AuditLogs\Http\Resources\AuditEventResource;
use MasterCore\AuditLogs\Models\AuditEvent;

final class AuditEventController
{
    public function index(IndexAuditEventsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = AuditEvent::query();
        foreach (['event_name', 'category', 'outcome', 'correlation_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['actor_id'])) {
            $query->where('actor_id', $filters['actor_id']);
        }
        if (isset($filters['subject_id'])) {
            $query->where('subject_id', $filters['subject_id']);
        }
        // Date-only filters represent calendar days in the app timezone; audit timestamps are stored in UTC.
        $timezone = (string) config('app.timezone', 'UTC');
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], $timezone) : Carbon::now($timezone);
        if (isset($filters['to']) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $filters['to']) === 1) {
            $to->endOfDay();
        }
        $from = isset($filters['from'])
            ? Carbon::parse($filters['from'], $timezone)
            : $to->copy()->subDays((int) config('master-core-audit-logs.max_date_range_days', 90));
        if (isset($filters['from']) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $filters['from']) === 1) {
            $from->startOfDay();
        }
        $query->whereBetween('occurred_at', [$from->utc(), $to->utc()]);
        if (isset($filters['search'])) {
            // Use an explicit escape character so literal LIKE metacharacters behave the same across drivers.
            $literalSearch = str_replace('!', '!!', $filters['search']);
            $literalSearch = str_replace(['%', '_'], ['!%', '!_'], $literalSearch);
            $term = '%'.$literalSearch.'%';
            $query->where(function ($nested) use ($term): void {
                $nested->whereRaw("event_name LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("actor_id LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("subject_id LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("correlation_id LIKE ? ESCAPE '!'", [$term]);
            });
        }

        $page = $query->orderBy('occurred_at', $filters['direction'] ?? 'desc')
            ->orderBy('id', $filters['direction'] ?? 'desc')
            ->paginate((int) ($filters['per_page'] ?? 25));

        return response()->json([
            'success' => true,
            'data' => AuditEventResource::collection($page->items())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ]);
    }

    public function show(string $event): JsonResponse
    {
        $record = AuditEvent::query()->findOrFail($event);

        return response()->json(['success' => true, 'data' => (new AuditEventResource($record))->resolve()]);
    }
}
