<?php

namespace MasterCore\PluginRuntime\Tests\Unit\Http;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use MasterCore\PluginRuntime\Http\Requests\IndexPluginAuditEventsRequest;
use MasterCore\PluginRuntime\Http\Requests\IndexRuntimeLifecycleAuditRequest;
use MasterCore\PluginRuntime\Http\RequestFieldGuard;
use PHPUnit\Framework\TestCase;

final class RequestFieldGuardTest extends TestCase
{
    public function test_exact_allowlist_is_accepted(): void
    {
        self::assertTrue(RequestFieldGuard::containsOnly(['page' => '2', 'per_page' => '25'], ['page', 'per_page']));
        self::assertTrue(RequestFieldGuard::containsOnly([], ['page', 'per_page']));
    }

    public function test_unknown_and_non_string_keys_are_rejected(): void
    {
        self::assertFalse(RequestFieldGuard::containsOnly(['page' => '2', 'debug' => 'secret'], ['page']));
        self::assertFalse(RequestFieldGuard::containsOnly([0 => 'unexpected'], []));
    }

    public function test_audit_filter_form_requests_reject_unknown_fields_without_application_or_database_boot(): void
    {
        $factory = new Factory(new Translator(new ArrayLoader, 'en'));

        foreach ([new IndexPluginAuditEventsRequest, new IndexRuntimeLifecycleAuditRequest] as $request) {
            $request->merge(['internal_field' => 'private-value']);
            $validator = $factory->make($request->all(), []);
            $request->withValidator($validator);

            self::assertFalse($validator->passes());
            self::assertSame(['Unsupported fields were supplied.'], $validator->errors()->get('request'));
        }
    }
}
