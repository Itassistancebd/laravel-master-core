<?php

namespace MasterCore\PluginRuntime\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use MasterCore\AuditLogs\Models\AuditEvent;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use MasterCore\PluginRuntime\Http\Requests\IndexPluginAuditEventsRequest;
use Throwable;

final class PluginAuditTimelineController
{
    /** @var array<string, string> */
    private const DESCRIPTIONS = [
        'plugin.installation.requested' => 'Plugin installation requested',
        'plugin.installation.validation_rejected' => 'Plugin installation request rejected',
        'plugin.installation.completed' => 'Plugin installation completed',
        'plugin.installation.failed' => 'Plugin installation failed',
        'plugin.installation.recovered' => 'Plugin installation inventory recovery recorded',
        'plugin.installation.duplicate' => 'Plugin installation request matched an existing package',
        'plugin.configuration.changed' => 'Plugin configuration changed',
    ];

    /** @return array<string, string> */
    public static function eventDescriptions(): array
    {
        return self::DESCRIPTIONS;
    }

    public function __construct(private readonly AuditEventCatalog $catalog) {}

    public function index(IndexPluginAuditEventsRequest $request, string $pluginId): JsonResponse
    {
        $filters = $request->validated();
        $categories = [];

        foreach (self::DESCRIPTIONS as $eventName => $description) {
            $definition = $this->catalog->definition($eventName);
            if ($definition === null || ! str_starts_with($eventName, 'plugin.')) {
                continue;
            }

            $category = $definition['category'];
            if (in_array($category, ['plugin_installation', 'plugin_configuration'], true)) {
                $categories[$category][] = $eventName;
            }
        }

        try {
            $query = AuditEvent::query()
                ->where('metadata->plugin_id', $pluginId)
                ->where(function (Builder $events) use ($categories): void {
                    foreach ($categories as $category => $eventNames) {
                        $events->orWhere(function (Builder $group) use ($category, $eventNames): void {
                            $group->where('category', $category)->whereIn('event_name', $eventNames);
                        });
                    }
                });

            if (isset($filters['event_name'])) {
                $definition = $this->catalog->definition($filters['event_name']);
                if ($definition === null) {
                    return $this->error();
                }

                $query->where('event_name', $filters['event_name'])
                    ->where('category', $definition['category']);
            }

            if (isset($filters['outcome'])) {
                $query->where('outcome', $filters['outcome']);
            }

            $this->applyDateRange($query, $filters);

            $page = $query
                ->orderBy('occurred_at', $filters['direction'] ?? 'desc')
                ->orderBy('id', $filters['direction'] ?? 'desc')
                ->paginate((int) ($filters['per_page'] ?? 25));

            $events = array_map(static function (AuditEvent $event): array {
                return [
                    'id' => (string) $event->id,
                    'event_name' => (string) $event->event_name,
                    'description' => self::DESCRIPTIONS[$event->event_name],
                    'category' => (string) $event->category,
                    'outcome' => (string) $event->outcome,
                    'source' => (string) $event->source,
                    'occurred_at' => $event->occurred_at?->utc()->toIso8601String(),
                ];
            }, $page->items());

            return response()->json([
                'success' => true,
                'data' => ['plugin_id' => $pluginId, 'events' => $events],
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'from' => $page->firstItem(),
                    'to' => $page->lastItem(),
                ],
            ])->header('Cache-Control', 'private, no-store');
        } catch (Throwable) {
            return $this->error();
        }
    }

    /** @param array<string, mixed> $filters */
    private function applyDateRange(Builder $query, array $filters): void
    {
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
    }

    private function error(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => 'plugin_audit_timeline_unavailable'],
        ], 503)->header('Cache-Control', 'private, no-store');
    }
}
