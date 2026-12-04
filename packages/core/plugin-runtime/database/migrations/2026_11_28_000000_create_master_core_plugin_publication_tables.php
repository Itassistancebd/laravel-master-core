<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'plugin_runtime';

    private const SUBMISSIONS = 'master_core_plugin_publication_submissions';

    private const DECISIONS = 'master_core_plugin_publication_decisions';

    private const AUDIT_EVENTS = [
        'plugin.publication.submitted',
        'plugin.publication.review_started',
        'plugin.publication.approved',
        'plugin.publication.rejected',
        'plugin.publication.revoked',
    ];

    /** The Core Runtime and publication audit contracts use this named connection. */
    protected $connection = self::CONNECTION;

    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if ($schema->hasTable(self::SUBMISSIONS) || $schema->hasTable(self::DECISIONS)) {
            throw new RuntimeException('Publication tables already exist; refusing to take ownership of an existing table.');
        }

        $schema->create(self::SUBMISSIONS, function (Blueprint $table): void {
            $table->engine = 'InnoDB';

            $table->char('submission_id', 26)->charset('ascii')->collation('ascii_bin')->primary('mc_pub_sub_pk');
            $table->char('request_id', 36)->charset('ascii')->collation('ascii_bin')->unique('mc_pub_sub_request_uq');
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('package_identity', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('package_version', 100)->charset('ascii')->collation('ascii_bin');
            $table->char('content_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('manifest_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('binding_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('active_binding_sha256', 64)->charset('ascii')->collation('ascii_bin')->nullable()->unique('mc_pub_sub_active_binding_uq');
            $table->string('publisher_id', 128)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('key_id', 128)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('signature_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('publisher_trust_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('compatibility_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('dependency_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->json('manifest_snapshot');
            $table->json('dependency_snapshot');
            $table->json('permission_snapshot');
            $table->string('status', 16)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('row_version')->default(0);
            $table->string('submitted_by_type', 191);
            $table->string('submitted_by_id', 191);
            $table->string('reviewer_type', 191)->nullable();
            $table->string('reviewer_id', 191)->nullable();
            $table->dateTime('submitted_at', 6);
            $table->dateTime('review_started_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->index(['plugin_id', 'package_version', 'content_sha256'], 'mc_pub_sub_plugin_version_hash_idx');
            $table->index(['status', 'updated_at'], 'mc_pub_sub_status_updated_idx');
            $table->index(['publisher_id', 'status'], 'mc_pub_sub_publisher_status_idx');
        });

        $schema->create(self::DECISIONS, function (Blueprint $table): void {
            $table->engine = 'InnoDB';

            $table->char('decision_id', 26)->charset('ascii')->collation('ascii_bin');
            $table->char('request_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('submission_id', 26)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('revision');
            $table->string('action', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('from_state', 16)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('to_state', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('package_identity', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('package_version', 100)->charset('ascii')->collation('ascii_bin');
            $table->char('content_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('binding_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('publisher_id', 128)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('key_id', 128)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('actor_type', 191);
            $table->string('actor_id', 191);
            $table->string('reason_code', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('reason_text', 1000)->nullable();
            $table->string('evidence_ref', 191)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6);

            $table->primary('decision_id', 'mc_pub_dec_pk');
            $table->unique('request_id', 'mc_pub_dec_request_uq');
            $table->unique(['submission_id', 'revision'], 'mc_pub_dec_revision_uq');
            $table->foreign('submission_id', 'mc_pub_dec_submission_fk')
                ->references('submission_id')
                ->on(self::SUBMISSIONS)
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->index(['submission_id', 'created_at', 'decision_id'], 'mc_pub_dec_submission_time_idx');
            $table->index(['plugin_id', 'package_version', 'content_sha256', 'created_at'], 'mc_pub_dec_plugin_binding_time_idx');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'mc_pub_dec_actor_time_idx');
        });

        $this->addMySqlChecks();
    }

    /**
     * OD-09 rollback requires a separately approved maintenance window with publication
     * writers quiesced. MySQL DDL is atomic per statement, not across this whole migration;
     * do not infer that these checks make concurrent writes or a partial up() transactional.
     */
    public function down(): void
    {
        $connection = DB::connection(self::CONNECTION);
        $schema = Schema::connection(self::CONNECTION);
        $hasSubmissions = $schema->hasTable(self::SUBMISSIONS);
        $hasDecisions = $schema->hasTable(self::DECISIONS);

        if ($hasSubmissions !== $hasDecisions) {
            throw new RuntimeException('Publication schema is partial; refusing rollback and requiring forward recovery.');
        }

        $auditTable = config('master-core-audit-logs.table', 'master_core_audit_events');
        if (! is_string($auditTable) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $auditTable)
            || ! $schema->hasTable($auditTable)) {
            throw new RuntimeException('Cannot prove publication audit history is empty on plugin_runtime; refusing rollback.');
        }

        if ($connection->table($auditTable)->whereIn('event_name', self::AUDIT_EVENTS)->exists()) {
            throw new RuntimeException('Publication audit evidence exists; preserve it and recover forward.');
        }

        if (! $hasSubmissions) {
            return;
        }

        if ($connection->table(self::SUBMISSIONS)->exists() || $connection->table(self::DECISIONS)->exists()) {
            throw new RuntimeException('Publication records exist; preserve them and recover forward.');
        }

        $schema->drop(self::DECISIONS);
        $schema->drop(self::SUBMISSIONS);
    }

    private function addMySqlChecks(): void
    {
        $connection = DB::connection(self::CONNECTION);
        $connection->statement("ALTER TABLE `master_core_plugin_publication_submissions` ADD CONSTRAINT `mc_pub_sub_digest_ck` CHECK (`content_sha256` REGEXP '^[0-9a-f]{64}$' AND `manifest_sha256` REGEXP '^[0-9a-f]{64}$' AND `binding_sha256` REGEXP '^[0-9a-f]{64}$' AND (`active_binding_sha256` IS NULL OR `active_binding_sha256` REGEXP '^[0-9a-f]{64}$')) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_submissions` ADD CONSTRAINT `mc_pub_sub_status_ck` CHECK (`status` IN ('submitted', 'under_review', 'approved', 'rejected', 'revoked') AND `signature_status` IN ('valid', 'invalid', 'missing', 'unverifiable') AND `publisher_trust_status` IN ('trusted', 'untrusted', 'unknown', 'unavailable') AND `compatibility_status` IN ('compatible', 'incompatible') AND `dependency_status` IN ('satisfied', 'blocked') AND `row_version` >= 1) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_submissions` ADD CONSTRAINT `mc_pub_sub_active_ck` CHECK (((`status` IN ('submitted', 'under_review', 'approved')) AND `active_binding_sha256` IS NOT NULL AND `active_binding_sha256` = `binding_sha256`) OR ((`status` IN ('rejected', 'revoked')) AND `active_binding_sha256` IS NULL)) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_submissions` ADD CONSTRAINT `mc_pub_sub_publisher_ck` CHECK ((`publisher_id` IS NULL) = (`key_id` IS NULL)) ENFORCED");

        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_digest_ck` CHECK (`content_sha256` REGEXP '^[0-9a-f]{64}$' AND `binding_sha256` REGEXP '^[0-9a-f]{64}$') ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_revision_positive_ck` CHECK (`revision` >= 1) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_reason_ck` CHECK (`reason_code` IS NULL OR `reason_code` IN ('signature_invalid', 'publisher_untrusted', 'compatibility_failed', 'dependency_blocked', 'package_changed', 'policy_violation', 'security_concern', 'other')) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_action_ck` CHECK (`action` IN ('submitted', 'review_started', 'approved', 'rejected', 'revoked')) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_transition_ck` CHECK ((`action` = 'submitted' AND `from_state` IS NULL AND `to_state` = 'submitted') OR (`action` = 'review_started' AND `from_state` = 'submitted' AND `to_state` = 'under_review') OR (`action` = 'approved' AND `from_state` = 'under_review' AND `to_state` = 'approved') OR (`action` = 'rejected' AND `from_state` = 'under_review' AND `to_state` = 'rejected') OR (`action` = 'revoked' AND `from_state` = 'approved' AND `to_state` = 'revoked')) ENFORCED");
        $connection->statement("ALTER TABLE `master_core_plugin_publication_decisions` ADD CONSTRAINT `mc_pub_dec_reason_required_ck` CHECK (`action` NOT IN ('rejected', 'revoked') OR `reason_code` IS NOT NULL OR (`reason_text` IS NOT NULL AND CHAR_LENGTH(TRIM(`reason_text`)) > 0)) ENFORCED");
    }
};
