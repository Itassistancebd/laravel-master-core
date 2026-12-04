<?php

namespace MasterCore\PluginRuntime\Tests\Fixtures;

use Illuminate\Database\Connection;

/** Disposable :memory: fixture mirroring the approved OD-05 tables and existing Audit Logs schema. */
final class PluginPublicationTestSchema
{
    public static function create(Connection $connection): void
    {
        $schema = $connection->getSchemaBuilder();
        $schema->create('master_core_plugin_publication_submissions', function ($table): void {
            $table->char('submission_id', 26)->primary();
            $table->char('request_id', 36)->unique();
            $table->string('plugin_id', 128);
            $table->string('package_identity', 191);
            $table->string('package_version', 100);
            $table->char('content_sha256', 64);
            $table->char('manifest_sha256', 64);
            $table->char('binding_sha256', 64);
            $table->char('active_binding_sha256', 64)->nullable()->unique();
            $table->string('publisher_id', 128)->nullable();
            $table->string('key_id', 128)->nullable();
            $table->string('signature_status', 16);
            $table->string('publisher_trust_status', 16);
            $table->string('compatibility_status', 16);
            $table->string('dependency_status', 16);
            $table->json('manifest_snapshot');
            $table->json('dependency_snapshot');
            $table->json('permission_snapshot');
            $table->string('status', 16);
            $table->unsignedBigInteger('row_version')->default(0);
            $table->string('submitted_by_type', 191);
            $table->string('submitted_by_id', 191);
            $table->string('reviewer_type', 191)->nullable();
            $table->string('reviewer_id', 191)->nullable();
            $table->dateTime('submitted_at', 6);
            $table->dateTime('review_started_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['plugin_id', 'package_version', 'content_sha256']);
            $table->index(['status', 'updated_at']);
            $table->index(['publisher_id', 'status']);
        });

        $schema->create('master_core_plugin_publication_decisions', function ($table): void {
            $table->char('decision_id', 26)->primary();
            $table->char('request_id', 36)->unique();
            $table->char('submission_id', 26);
            $table->unsignedBigInteger('revision');
            $table->string('action', 16);
            $table->string('from_state', 16)->nullable();
            $table->string('to_state', 16);
            $table->string('plugin_id', 128);
            $table->string('package_identity', 191);
            $table->string('package_version', 100);
            $table->char('content_sha256', 64);
            $table->char('binding_sha256', 64);
            $table->string('publisher_id', 128)->nullable();
            $table->string('key_id', 128)->nullable();
            $table->string('actor_type', 191);
            $table->string('actor_id', 191);
            $table->string('reason_code', 64)->nullable();
            $table->string('reason_text', 1000)->nullable();
            $table->string('evidence_ref', 191)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['submission_id', 'revision']);
            $table->foreign('submission_id')->references('submission_id')->on('master_core_plugin_publication_submissions')->restrictOnDelete();
            $table->index(['submission_id', 'created_at', 'decision_id']);
            $table->index(['plugin_id', 'package_version', 'content_sha256', 'created_at']);
            $table->index(['actor_type', 'actor_id', 'created_at']);
        });

        // Columns match the existing Audit Logs migration; no project migration is loaded or run.
        $schema->create((string) config('master-core-audit-logs.table', 'master_core_audit_events'), function ($table): void {
            $table->char('id', 26)->primary();
            $table->string('event_name', 120);
            $table->string('category', 32);
            $table->string('outcome', 16);
            $table->string('source', 24);
            $table->string('actor_type', 191)->nullable();
            $table->string('actor_id', 191)->nullable();
            $table->string('subject_type', 191)->nullable();
            $table->string('subject_id', 191)->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->string('request_method', 10)->nullable();
            $table->string('route_name', 191)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('created_at')->nullable();
        });
    }
}
