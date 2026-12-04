import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UserImportDialog from './UserImportDialog.vue';

const api = vi.hoisted(() => ({
    downloadUserImportTemplate: vi.fn(),
    importUsers: vi.fn(),
    previewUserImport: vi.fn(),
    userApiErrorMessage: vi.fn((error: unknown) => error instanceof Error ? error.message : 'Request failed.'),
}));

vi.mock('../api', () => api);

const preview = {
    preview_token: 'safe-token',
    expires_at: '2026-11-16T10:00:00Z',
    summary: { total_rows: 2, valid: 1, skipped: 1, failed: 0 },
    rows: [
        { row: 2, name: 'Ada', email: 'ada@example.test', status: 'valid' as const, errors: [] },
        { row: 3, name: 'Existing', email: 'old@example.test', status: 'skipped' as const, errors: ['Email already exists.'] },
    ],
};

const mountedDialogs: Array<() => void> = [];

function mountDialog(props: { open: boolean }, options: { attachTo?: HTMLElement } = {}) {
    const wrapper = mount(UserImportDialog, { props, ...options });
    mountedDialogs.push(() => wrapper.unmount());
    return wrapper;
}

async function clickButton(label: string): Promise<void> {
    const button = Array.from(document.body.querySelectorAll('button')).find((item) => item.textContent?.includes(label));
    if (!button) throw new Error(`Could not find button: ${label}`);
    button.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    await flushPromises();
}

function chooseFile(file: File): void {
    const input = document.body.querySelector<HTMLInputElement>('input[type="file"]');
    if (!input) throw new Error('Could not find CSV file input.');
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

describe('UserImportDialog', () => {
    beforeEach(() => {
        mountedDialogs.splice(0).forEach((unmount) => unmount());
        vi.clearAllMocks();
        document.body.innerHTML = '';
    });

    it('previews, confirms, reports counts and offers an error CSV', async () => {
        const file = new File(['name,email\nAda,ada@example.test'], 'users.csv', { type: 'text/csv' });
        api.previewUserImport.mockResolvedValue(preview);
        api.importUsers.mockResolvedValue({ imported: 1, skipped: 1, failed: 0, rows: preview.rows.map((row) => ({ ...row, status: row.status === 'valid' ? 'imported' as const : row.status })) });
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:test') });
        Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: vi.fn() });
        mountDialog({ open: true });
        chooseFile(file);
        await flushPromises();
        await clickButton('Preview and validate');
        await flushPromises();

        expect(api.previewUserImport).toHaveBeenCalledWith(file);
        expect(document.body.textContent).toContain('1 valid');
        await clickButton('Confirm import');
        expect(api.importUsers).toHaveBeenCalledWith(file, 'safe-token');
        expect(document.body.textContent).toContain('1 imported');
        expect(document.body.textContent).toContain('inactive');
        await clickButton('Download error CSV');
        expect(URL.createObjectURL).toHaveBeenCalled();
    });

    it('shows preview errors and does not enable confirmation without valid rows', async () => {
        const file = new File(['name,email\n,invalid'], 'users.csv', { type: 'text/csv' });
        api.previewUserImport.mockResolvedValue({ ...preview, summary: { total_rows: 1, valid: 0, skipped: 0, failed: 1 } });
        mountDialog({ open: true });
        chooseFile(file);
        await flushPromises();
        await clickButton('Preview and validate');
        const confirm = Array.from(document.body.querySelectorAll('button')).find((button) => button.textContent?.includes('Confirm import'));
        expect(confirm?.disabled).toBe(true);
    });

    it('downloads the server CSV template and reports template failures accessibly', async () => {
        api.downloadUserImportTemplate.mockResolvedValue(new Blob(['\uFEFF"name","email"\r\n'], { type: 'text/csv' }));
        const downloads: string[] = [];
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) { downloads.push(this.download); });
        Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:template') });
        Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: vi.fn() });
        mountDialog({ open: true });

        await clickButton('Download CSV template');
        expect(api.downloadUserImportTemplate).toHaveBeenCalledTimes(1);
        expect(downloads).toContain('users-import-template.csv');

        api.downloadUserImportTemplate.mockRejectedValueOnce(new Error('Template unavailable.'));
        await clickButton('Download CSV template');
        expect(document.querySelector('[role="alert"]')?.textContent).toContain('Template unavailable.');
    });

    it('traps focus, inerts the background, closes on Escape, and restores the opener', async () => {
        const opener = document.createElement('button');
        opener.textContent = 'Open import';
        const background = document.createElement('main');
        document.body.append(opener, background);
        document.body.style.overflow = 'clip';
        opener.focus();

        const wrapper = mountDialog({ open: true }, { attachTo: document.body });
        await flushPromises();
        const dialog = document.querySelector<HTMLElement>('[role="dialog"]');
        expect(dialog).not.toBeNull();
        expect(document.activeElement).toBe(dialog);
        expect(opener.inert).toBe(true);
        expect(background.inert).toBe(true);
        expect(document.body.style.overflow).toBe('hidden');

        const first = dialog!.querySelector<HTMLButtonElement>('.mc-icon-action');
        const last = Array.from(dialog!.querySelectorAll<HTMLButtonElement>('button:not(:disabled)')).at(-1);
        expect(first).not.toBeNull();
        expect(last).not.toBeUndefined();

        last!.focus();
        const tab = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
        document.dispatchEvent(tab);
        expect(tab.defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(first);

        first!.focus();
        const shiftTab = new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true });
        document.dispatchEvent(shiftTab);
        expect(shiftTab.defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(last);

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
        expect(wrapper.emitted('close')).toHaveLength(1);
        await wrapper.setProps({ open: false });
        await flushPromises();
        expect(document.activeElement).toBe(opener);
        expect(opener.inert).toBe(false);
        expect(background.inert).toBe(false);
        expect(document.body.style.overflow).toBe('clip');
    });

    it('restores prior inert state and removes modal listeners on unmount', async () => {
        const opener = document.createElement('button');
        const background = document.createElement('main');
        background.inert = true;
        document.body.append(opener, background);
        opener.focus();
        document.body.style.overflow = 'scroll';
        const addListener = vi.spyOn(document, 'addEventListener');
        const removeListener = vi.spyOn(document, 'removeEventListener');

        const wrapper = mountDialog({ open: true }, { attachTo: document.body });
        await flushPromises();
        const keydownHandler = addListener.mock.calls.find(([type]) => type === 'keydown')?.[1];
        const focusinHandler = addListener.mock.calls.find(([type]) => type === 'focusin')?.[1];
        expect(keydownHandler).toBeDefined();
        expect(focusinHandler).toBeDefined();

        wrapper.unmount();
        expect(removeListener).toHaveBeenCalledWith('keydown', keydownHandler, true);
        expect(removeListener).toHaveBeenCalledWith('focusin', focusinHandler, true);
        expect(background.inert).toBe(true);
        expect(document.body.style.overflow).toBe('scroll');

        addListener.mockRestore();
        removeListener.mockRestore();
    });
});
