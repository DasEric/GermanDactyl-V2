/** @vitest-environment jsdom */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import http from '@/api/http';
import {
    type AdminExtension,
    type AdminExtensionsResponse,
    type AdminExtensionSettingField,
    adminExtensionsQueryOptions,
} from '@/api/admin/extensions/queries';
import ExtensionsContainer from '@/components/admin/extensions/ExtensionsContainer';

const mocks = vi.hoisted(() => ({ notify: vi.fn(), success: vi.fn() }));

vi.mock('sonner', () => ({ toast: { success: mocks.success } }));
vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.notify }));
const originalAdapter = http.defaults.adapter;
const request = vi.fn<(config: InternalAxiosRequestConfig) => Promise<AxiosResponse>>();
const clients: QueryClient[] = [];
const extension = (overrides: Partial<AdminExtension> = {}): AdminExtension => ({
    id: 'votes',
    name: 'English Votes',
    version: '2.0.0',
    installed: true,
    enabled: true,
    state: 'enabled',
    error: null,
    description: 'English description',
    author: 'English author',
    provider: null,
    icon: null,
    icon_url: null,
    ui_entry: null,
    frontend_entry: null,
    error_phase: null,
    errored_at: null,
    ...overrides,
});
const field = (overrides: Partial<AdminExtensionSettingField>): AdminExtensionSettingField => ({
    input: 'text',
    label: 'English label',
    help: 'English help',
    tab: null,
    field: 'text',
    value: 'English value',
    options: [],
    visibility: 'admin',
    constraints: { max_length: null, max_items: null, max_kilobytes: null, accept: [] },
    ...overrides,
});
let listing: AdminExtensionsResponse;
let schema: AdminExtensionSettingField[];

type TestResponse =
    | AdminExtensionsResponse
    | { data: AdminExtension | { registered: boolean; schema: AdminExtensionSettingField[] } }
    | {
          errors: {
              detail: string;
              meta: { identifier: string; installed_version: string | null; version: string; enabled: boolean };
          }[];
      };
const response = (config: InternalAxiosRequestConfig, data: TestResponse): AxiosResponse => ({
    config,
    data,
    headers: {},
    status: 200,
    statusText: 'OK',
});
const show = () => {
    const client = new QueryClient({
        defaultOptions: {
            queries: { retry: false, staleTime: Infinity },
            mutations: { retry: false },
        },
    });

    clients.push(client);
    client.setQueryData(adminExtensionsQueryOptions().queryKey, listing);
    render(
        <QueryClientProvider client={client}>
            <ExtensionsContainer />
        </QueryClientProvider>
    );

    return userEvent.setup();
};

const openInstall = async () => {
    const user = show();

    await user.click(screen.getAllByRole('button', { name: 'Installieren' })[0]!);

    return { user, dialog: await screen.findByRole('dialog', { name: 'Erweiterung installieren' }) };
};

const conflict = (config: InternalAxiosRequestConfig, installedVersion: string | null = '1.0.0') =>
    new AxiosError('Conflict', AxiosError.ERR_BAD_REQUEST, config, undefined, {
        ...response(config, {
            errors: [
                {
                    detail: 'Bereits installiert – Bestätigung erforderlich.',
                    meta: {
                        identifier: 'votes',
                        installed_version: installedVersion,
                        version: '2.0.0',
                        enabled: true,
                    },
                },
            ],
        }),
        status: 409,
    });

beforeEach(async () => {
    vi.clearAllMocks();
    request.mockReset();
    listing = { data: [extension()], meta: { enabled: true, directory: '/srv/extensions' } };
    schema = [field({})];
    request.mockImplementation(async (config) => {
        if (config.url?.endsWith('/settings')) {
            return response(config, { data: { registered: true, schema } });
        }

        return response(config, config.method === 'get' ? listing : { data: extension() });
    });
    http.defaults.adapter = request;
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    for (const client of clients) {
        client.clear();
    }

    clients.length = 0;
    http.defaults.adapter = originalAdapter;
    await i18n.changeLanguage('en');
});

it('keeps explicit replacement confirmation and file/flags with German conflict details', async () => {
    request.mockImplementationOnce(async (config) => {
        throw conflict(config);
    });
    const { user, dialog } = await openInstall();
    const file = new File(['zip'], 'votes.pteroext');

    await user.upload(within(dialog).getByLabelText('Erweiterungspaket'), file);
    await user.click(within(dialog).getByRole('button', { name: 'Installieren' }));
    const notice = await within(dialog).findByRole('alert');

    expect(notice).toHaveTextContent('Dieses Paket ist votes v2.0.0, und v1.0.0 von votes ist bereits installiert.');
    expect(notice).toHaveTextContent('bleibt aktiviert');
    expect(mocks.notify).not.toHaveBeenCalled();
    const first = request.mock.calls[0]![0];

    expect(first.url).toBe('/api/admin/extensions');
    expect((first.data as FormData).get('package')).toBe(file);
    expect((first.data as FormData).get('enable')).toBe('false');
    expect((first.data as FormData).get('replace')).toBe('false');
    await user.click(within(dialog).getByRole('button', { name: 'votes ersetzen' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const replacement = request.mock.calls.find(
        ([config]) => (config.data as FormData)?.get?.('replace') === 'true'
    )![0];

    expect((replacement.data as FormData).get('package')).toBe(file);
    expect((replacement.data as FormData).get('enable')).toBe('false');
    expect(mocks.success).toHaveBeenCalledWith(
        'Erweiterung installiert',
        expect.objectContaining({
            description: 'English Votes wurde installiert. Lade die Seite neu, um die Änderung anzuwenden.',
            action: expect.objectContaining({ label: 'Neu laden' }),
        })
    );
});

it('resets replacement on file change and retains the chosen file through a locale change', async () => {
    request.mockImplementationOnce(async (config) => {
        throw conflict(config, null);
    });
    const { user, dialog } = await openInstall();
    const input = within(dialog).getByLabelText('Erweiterungspaket');

    await user.upload(input, new File(['zip'], 'votes.pteroext'));
    await user.click(within(dialog).getByRole('button', { name: 'Installieren' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('eine Kopie von votes');
    const nextFile = new File(['next'], 'other.zip');

    await user.upload(input, nextFile);
    expect(within(dialog).queryByRole('alert')).not.toBeInTheDocument();
    await act(async () => {
        await i18n.changeLanguage('en');
    });
    expect(within(dialog).getByLabelText('Extension package')).toBe(input);
    expect((input as HTMLInputElement).files?.[0]).toBe(nextFile);
    expect(within(dialog).getByRole('button', { name: 'Install' })).toBeEnabled();
});

it('installs disabled without a reload action and translates ordinary install failures', async () => {
    request.mockRejectedValueOnce(new Error('English diagnostic'));
    request.mockImplementationOnce(async (config) => response(config, { data: extension({ enabled: false }) }));
    const { user, dialog } = await openInstall();

    await user.upload(within(dialog).getByLabelText('Erweiterungspaket'), new File(['zip'], 'votes.zip'));
    await user.click(within(dialog).getByRole('button', { name: 'Installieren' }));
    await waitFor(() =>
        expect(mocks.notify).toHaveBeenCalledWith(expect.any(Error), 'Erweiterung konnte nicht installiert werden')
    );
    expect(dialog).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Installieren' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith('Erweiterung installiert', {
            description: 'English Votes wurde installiert.',
        })
    );
});

it('localizes states and dates, preserves external content and disables invalid package actions', async () => {
    listing.data = [
        extension({
            state: 'error',
            error: 'English diagnostic',
            error_phase: 'boot',
            errored_at: '2026-10-11T10:00:00Z',
        }),
        extension({
            id: 'runtime',
            name: 'English runtime',
            state: 'error',
            error: 'English runtime error',
            error_phase: 'event',
        }),
        extension({ id: 'broken', name: '(invalid manifest)', state: 'invalid', enabled: false }),
        extension({ id: 'new', name: 'English new', state: 'not_registered', enabled: false }),
    ];
    show();
    expect(screen.getByText('3 Erweiterungen erfordern Aufmerksamkeit')).toBeInTheDocument();
    expect(screen.getByText('Laden fehlgeschlagen')).toBeInTheDocument();
    expect(screen.getByText('Laufzeitfehler')).toBeInTheDocument();
    expect(screen.getByText('Nicht eingerichtet')).toBeInTheDocument();
    expect(screen.getByText('English diagnostic')).toBeInTheDocument();
    expect(
        screen.getByText(`In boot, ${new Date('2026-10-11T10:00:00Z').toLocaleString('de-DE')}`)
    ).toBeInTheDocument();
    const broken = screen.getByRole('heading', { name: '(ungültiges Manifest)' }).closest('article')!;

    expect(within(broken).getByRole('button', { name: 'Entfernen' })).toBeDisabled();
    expect(within(broken).getByRole('switch')).toHaveAttribute('aria-disabled', 'true');
    expect(within(broken).queryByRole('button', { name: 'Einstellungen' })).not.toBeInTheDocument();
    await act(async () => {
        await i18n.changeLanguage('en');
    });
    expect(screen.getByRole('heading', { name: '(invalid manifest)' })).toBeInTheDocument();
    expect(screen.getByText('3 extensions need attention')).toBeInTheDocument();
});

it('preserves the global configuration literal and the empty state', () => {
    listing = { data: [], meta: { enabled: false } };
    show();
    expect(screen.getByText('Keine Erweiterungen installiert')).toBeInTheDocument();
    expect(screen.getByText('PTERODACTYL_EXTENSIONS_ENABLED=true')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Erweiterungen aktualisieren' })).toBeEnabled();
});

it('retains edited settings across language changes, omits blank secrets/files and normalizes lists', async () => {
    schema = [
        field({}),
        field({ input: 'secret', label: 'English secret', field: 'password', value: '********' }),
        field({ input: 'items', label: 'English list', field: 'list', value: [' one ', '', 'two'] }),
        field({ input: 'logo', label: 'English logo', field: 'file', value: null }),
    ];
    const user = show();

    await user.click(screen.getByRole('button', { name: 'Einstellungen' }));
    const dialog = await screen.findByRole('dialog', { name: 'Einstellungen für English Votes' });
    const text = await within(dialog).findByLabelText('English label');

    fireEvent.change(text, { target: { value: 'English draft' } });
    expect(within(dialog).getByLabelText('English secret')).toHaveValue('');
    await act(async () => {
        await i18n.changeLanguage('en');
    });
    expect(text).toHaveValue('English draft');
    expect(dialog).toHaveAccessibleName('English Votes settings');
    await act(async () => {
        await i18n.changeLanguage('de');
    });
    await user.click(within(dialog).getByRole('button', { name: 'Einstellungen speichern' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith('Einstellungen gespeichert', {
            description: 'Die Einstellungen für votes wurden aktualisiert.',
        })
    );
    const sent = request.mock.calls.find(([config]) => config.method !== 'get')![0];

    expect(sent.url).toBe('/api/admin/extensions/votes/settings');
    expect(JSON.parse(sent.data as string)).toEqual({ settings: { text: 'English draft', items: ['one', 'two'] } });
});

it('submits a new secret only when explicitly entered', async () => {
    schema = [field({ input: 'secret', label: 'English secret', field: 'password', value: '********' })];
    const user = show();

    await user.click(screen.getByRole('button', { name: 'Einstellungen' }));
    const secret = await screen.findByLabelText('English secret');

    fireEvent.change(secret, { target: { value: 'new-secret' } });
    await user.click(screen.getByRole('button', { name: 'Einstellungen speichern' }));
    await waitFor(() => expect(mocks.success).toHaveBeenCalled());
    expect(JSON.parse(request.mock.calls.find(([config]) => config.method !== 'get')![0].data as string)).toEqual({
        settings: { secret: 'new-secret' },
    });
});

it('shows a German empty-settings message without enabling save', async () => {
    schema = [];
    const user = show();

    await user.click(screen.getByRole('button', { name: 'Einstellungen' }));
    expect(await screen.findByText('Keine Einstellungen')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Einstellungen speichern' })).toBeDisabled();
});

it('requires confirmation before removal and keeps the original identifier/path', async () => {
    const user = show();

    await user.click(screen.getByRole('button', { name: 'Entfernen' }));
    const dialog = await screen.findByRole('dialog', { name: 'Erweiterung entfernen' });

    expect(dialog).toHaveTextContent('Mitbenutzer-Berechtigungen');
    expect(request).not.toHaveBeenCalled();
    await user.click(within(dialog).getByRole('button', { name: 'Entfernen' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith(
            'Erweiterung entfernt',
            expect.objectContaining({
                description: 'English Votes wurde entfernt. Lade die Seite neu, um die Änderung anzuwenden.',
            })
        )
    );
    expect(request.mock.calls[0]![0]).toMatchObject({ method: 'delete', url: '/api/admin/extensions/votes' });
});

it.each([true, false])('keeps the enable/disable endpoint for enabled=%s and translates the toast', async (enabled) => {
    listing.data = [extension({ enabled })];
    const user = show();

    await user.click(screen.getByRole('switch', { name: 'English Votes aktivieren' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith(
            enabled ? 'Erweiterung deaktiviert' : 'Erweiterung aktiviert',
            expect.objectContaining({
                action: expect.objectContaining({ label: 'Neu laden' }),
            })
        )
    );
    expect(request.mock.calls[0]![0]).toMatchObject({
        method: 'post',
        url: `/api/admin/extensions/votes/${enabled ? 'disable' : 'enable'}`,
    });
});
