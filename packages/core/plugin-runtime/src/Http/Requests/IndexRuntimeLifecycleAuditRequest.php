<?php

namespace MasterCore\PluginRuntime\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use MasterCore\PluginRuntime\Http\RequestFieldGuard;
use Illuminate\Contracts\Validation\Validator;

final class IndexRuntimeLifecycleAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $catalog = app(AuditEventCatalog::class);
        $names = array_values(array_filter($catalog->names(), static function (string $name) use ($catalog): bool {
            return ($catalog->definition($name)['category'] ?? null) === 'plugin_runtime';
        }));

        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'event_name' => ['nullable', 'string', Rule::in($names)],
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
        $timezone = (string) config('app.timezone', 'UTC');
        $to = $this->filled('to') ? Carbon::parse((string) $this->input('to'), $timezone) : now($timezone);
        if ($this->filled('to') && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', (string) $this->input('to')) === 1) $to->endOfDay();
        $from = $this->filled('from') ? Carbon::parse((string) $this->input('from'), $timezone) : $to->copy()->subDays(90);
        if ($this->filled('from') && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', (string) $this->input('from')) === 1) $from->startOfDay();
        if ($from->greaterThan($to) || $from->lessThan($to->copy()->subDays(90))) {
            throw ValidationException::withMessages(['to' => ['The requested audit date range is too large.']]);
        }
    }
}
