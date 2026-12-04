import { describe, expect, it } from 'vitest';
import { pluginApiError } from './api';

function apiFailure(code: string, data?: unknown) {
    return {
        isAxiosError: true,
        response: {
            status: 503,
            data: { success: false, error: { code }, data },
        },
    };
}

describe('pluginApiError installation outcomes', () => {
    it('preserves a known installation result when audit persistence is unavailable', () => {
        const failure = pluginApiError(apiFailure('plugin_audit_unavailable', {
            operation_status: 'installed', plugin_id: 'com.example.crm', version: '1.2.0', reason_code: null,
            idempotent: false, recovery_status: 'not_required', audit_status: 'unavailable', activated: false,
        }));

        expect(failure.installationOperation?.operation_status).toBe('installed');
        expect(failure.installationOperation?.audit_status).toBe('unavailable');
        expect(failure.message).toContain('result is shown');
    });

    it('does not invent a result when audit failed before installation started', () => {
        const failure = pluginApiError(apiFailure('plugin_audit_unavailable'));

        expect(failure.installationOperation).toBeUndefined();
        expect(failure.message).toContain('could not start');
    });

    it('preserves an explicit installation rejection without inventing recovery or reason data', () => {
        const failure = pluginApiError(apiFailure('plugin_installation_blocked', {
            operation_status: 'rejected', plugin_id: 'com.example.crm', version: '1.2.0', activated: false,
        }));

        expect(failure.installationOperation?.operation_status).toBe('rejected');
        expect(failure.installationOperation?.recovery_status).toBeUndefined();
        expect(failure.installationOperation?.reason_code).toBeUndefined();
    });

    it('ignores malformed operation data instead of displaying it as a real result', () => {
        const failure = pluginApiError(apiFailure('plugin_installation_recovery_required', {
            operation_status: 'recovery_required', plugin_id: 'com.example.crm', activated: true,
        }));

        expect(failure.installationOperation).toBeUndefined();
    });
});
