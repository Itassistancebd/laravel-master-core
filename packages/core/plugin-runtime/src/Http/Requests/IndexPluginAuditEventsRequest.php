<?php

namespace MasterCore\PluginRuntime\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use MasterCore\PluginRuntime\Http\Controllers\PluginAuditTimelineController;
use MasterCore\PluginRuntime\Http\RequestFieldGuard;
use Illuminate\Contracts\Validation\Validator;

final class IndexPluginAuditEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $catalog = app(AuditEventCatalog::class);
        $eventNames = array_values(array_filter(
            array_keys(PluginAuditTimelineController::eventDescriptions()),
            static function (string $eventName) use ($catalog): bool {
                $definition = $catalog->definition($eventName);

                return str_starts_with($eventName, 'plugin.') &&
                    is_array($definition) &&
                    in_array($definition['category'], ['plugin_installation', 'plugin_configuration'], true);
            },
        ));

        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'event_name' => ['nullable', 'string', Rule::in($eventNames)],
            'outcome' => ['nullable', Rule::in(['succeeded', 'failed', 'denied'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        if (! RequestFieldGuard::containsOnly($this->all(), ['from', 'to', 'event_name', 'outcome', 'per_page', 'page'])) {
            $validator->after(static function (Validator $validator): void {
                $validator->errors()->add('request', 'Unsupported fields were supplied.');
            });
        }
    }

    protected function passedValidation(): void
    {
        if (! $this->filled('from') && ! $this->filled('to')) {
            return;
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $to = $this->date('to') ?? now($timezone);
        $from = $this->date('from') ?? $to->copy()->subDays((int) config('master-core-audit-logs.max_date_range_days', 90));

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages(['from' => ['The start date must not be after the end date.']]);
        }

        if ($from->diffInDays($to) > (int) config('master-core-audit-logs.max_date_range_days', 90)) {
            throw ValidationException::withMessages(['to' => ['The requested audit date range is too large.']]);
        }
    }
}
