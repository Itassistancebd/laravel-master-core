<?php

namespace MasterCore\PluginRuntime\Http\Controllers;

use Illuminate\Database\DatabaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use MasterCore\PluginRuntime\Http\Requests\IndexRuntimeLifecycleAuditRequest;
use MasterCore\PluginRuntime\Support\RuntimeLifecycleAuditTable;
use Throwable;

final class RuntimeLifecycleAuditController
{
    public function __construct(private readonly DatabaseManager $database) {}

    public function index(IndexRuntimeLifecycleAuditRequest $request, string $pluginId): JsonResponse
    {
        $filters = $request->validated();
        try {
            $connection = $this->database->connection('plugin_runtime');
            if ($connection->getName() !== 'plugin_runtime') {
                throw new \RuntimeException('Runtime audit connection unavailable.');
            }
            $to = isset($filters['to']) ? Carbon::parse($filters['to'], config('app.timezone'))->endOfDay() : now(config('app.timezone'));
            $from = isset($filters['from']) ? Carbon::parse($filters['from'], config('app.timezone'))->startOfDay() : $to->copy()->subDays(90);
            if ($from->greaterThan($to) || $from->lessThan($to->copy()->subDays(90))) {
                return $this->unavailable();
            }
            $query = $connection->table(RuntimeLifecycleAuditTable::name())
                ->where('plugin_id', $pluginId)->where('category', 'plugin_runtime')
                ->whereBetween('occurred_at', [$from->utc(), $to->utc()]);
            if (isset($filters['event_name'])) $query->where('event_name', $filters['event_name']);
            if (isset($filters['outcome'])) $query->where('outcome', $filters['outcome']);
            $page = $query->select(['id', 'operation_id', 'event_name', 'outcome', 'plugin_id', 'release_id',
                'expected_generation', 'observed_generation', 'fencing_token', 'reason_code', 'occurred_at'])
                ->orderByDesc('occurred_at')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 25));
            return response()->json(['success' => true, 'data' => ['plugin_id' => $pluginId, 'events' => $page->items()],
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(), 'total' => $page->total()]])
                ->header('Cache-Control', 'private, no-store');
        } catch (Throwable) {
            return $this->unavailable();
        }
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => 'runtime_audit_unavailable']], 503)
            ->header('Cache-Control', 'private, no-store');
    }
}
