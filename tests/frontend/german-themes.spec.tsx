/** @vitest-environment jsdom */
import { useState, type ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, renderHook, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import http from '@/api/http';
import {
    type AdminTheme,
    type AdminThemeSetting,
    type AdminThemesResponse,
    type AdminThemeSettingsResponse,
    useActivateAdminTheme,
    usePreviewAdminTheme,
    useStopAdminThemePreview,
    useUpdateAdminThemeSettings,
    useUploadAdminThemeImage,
    useClearAdminThemeImage,
} from '@/api/admin/themes/queries';
import type { AdminExtensionSettingField, AdminExtensionSettingValue } from '@/api/admin/extensions/queries';
import ThemesContainer from '@/components/admin/themes/ThemesContainer';
import SettingField from '@/components/admin/extensions/SettingField';
import SettingsSections from '@/components/admin/extensions/SettingsSections';

const mocks = vi.hoisted(() => ({ notify: vi.fn(), success: vi.fn() }));

vi.mock('sonner', () => ({ toast: { success: mocks.success } }));
vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.notify }));
const adapter = http.defaults.adapter;
const request = vi.fn<(config: InternalAxiosRequestConfig) => Promise<AxiosResponse>>();
const clients: QueryClient[] = [];
const theme = (overrides: Partial<AdminTheme>): AdminThemesResponse['data'][number] => ({
    object: 'theme',
    attributes: {
        id: 'english-theme',
        name: 'English theme',
        version: 'English-version',
        author: 'English author',
        description: 'English description',
        icon: null,
        icon_url: null,
        builtin: false,
        enabled: true,
        active: false,
        previewing: false,
        extends: 'classic',
        settings_count: 3,
        problem: null,
        ...overrides,
    },
});
const setting = (
    overrides: Pick<AdminThemeSetting, 'key' | 'type' | 'label' | 'value'> & Partial<AdminThemeSetting>
): AdminThemeSettingsResponse['data'][number] => ({
    object: 'theme_setting',
    attributes: {
        default: null,
        help: null,
        tab: null,
        options: [],
        min: null,
        max: null,
        step: null,
        unit: null,
        max_length: null,
        accept: [],
        max_kilobytes: null,
        ...overrides,
    },
});
let themes: AdminThemesResponse;
let settings: AdminThemeSettingsResponse;
const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={clients.at(-1)!}>{children}</QueryClientProvider>
);
const show = () => {
    render(<ThemesContainer />, { wrapper });

    return userEvent.setup();
};

const openSettings = async () => {
    const user = show();
    const card = (await screen.findByRole('heading', { name: 'English theme' })).closest('article')!;

    await user.click(within(card).getByRole('button', { name: 'Einstellungen' }));

    return { user, dialog: await screen.findByRole('dialog', { name: 'Einstellungen für English theme' }) };
};

const field = (overrides: Partial<AdminExtensionSettingField>): AdminExtensionSettingField => ({
    input: 'english',
    label: 'English label',
    help: 'English help',
    tab: null,
    field: 'text',
    options: [],
    value: null,
    constraints: { max_length: null, max_items: null, max_kilobytes: null, accept: [] },
    visibility: 'admin',
    ...overrides,
});

beforeEach(async () => {
    vi.clearAllMocks();
    request.mockReset();
    themes = {
        object: 'list',
        data: [
            theme({ id: 'classic', name: 'Classic', builtin: true, active: true, settings_count: 0, extends: null }),
            theme({}),
            theme({ id: 'broken', name: 'English broken', enabled: false, problem: 'English diagnostic' }),
        ],
        meta: { active: 'classic', preview: 'english-theme', safe_mode: false },
    };
    settings = {
        object: 'list',
        data: [
            setting({ key: 'accent', type: 'color', label: 'English color', value: '#abc8' }),
            setting({ key: 'radius', type: 'number', label: 'English radius', value: 0.5, default: 0.5, unit: 'rem' }),
            setting({ key: 'compact', type: 'toggle', label: 'English compact', value: false }),
        ],
    };
    request.mockImplementation(async (config) => {
        let data: AdminThemeSettingsResponse | AdminThemesResponse | AdminThemesResponse['data'][number] =
            themes.data[1]!;

        if (config.url?.endsWith('/settings') || config.url?.includes('/settings/')) {
            data = settings;
        } else if (config.method === 'get') {
            data = themes;
        }

        return { config, headers: {}, status: 200, statusText: 'OK', data };
    });
    http.defaults.adapter = request;
    clients.push(
        new QueryClient({
            defaultOptions: { queries: { retry: false, staleTime: Infinity }, mutations: { retry: false } },
        })
    );
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    for (const client of clients) {
        client.clear();
    }

    clients.length = 0;
    http.defaults.adapter = adapter;
    await i18n.changeLanguage('en');
});

it('localizes theme state and core metadata without translating external names or diagnostics', async () => {
    show();
    const classic = (await screen.findByRole('heading', { name: 'Classic' })).closest('article')!;

    expect(within(classic).getByText('Integriert')).toBeInTheDocument();
    expect(within(classic).getByRole('button', { name: 'Aktiv' })).toBeDisabled();
    expect(
        within(classic).getByText('Das panel-eigene Design, das in jeder Installation enthalten ist.')
    ).toBeInTheDocument();
    const external = screen.getByRole('heading', { name: 'English theme' }).closest('article')!;

    expect(external).toHaveTextContent('von English author');
    expect(external).toHaveTextContent('English description');
    const broken = screen.getByRole('heading', { name: 'English broken' }).closest('article')!;

    expect(broken).toHaveTextContent('English diagnostic');
    expect(within(broken).getByRole('button', { name: 'Aktivieren' })).toBeDisabled();
    expect(within(broken).getByRole('button', { name: 'Vorschau nur für mich' })).toBeDisabled();
    await act(() => i18n.changeLanguage('en'));
    expect(within(classic).getByText('Built in')).toBeInTheDocument();
    expect(within(external).getByRole('button', { name: 'Activate' })).toBeInTheDocument();
});

it('retains safe-mode links and activates, previews and stops preview using original IDs', async () => {
    themes.meta = { ...themes.meta!, safe_mode: true };
    const user = show();
    const card = (await screen.findByRole('heading', { name: 'English theme' })).closest('article')!;

    expect(screen.getByRole('alert')).toHaveTextContent('Der abgesicherte Modus ist für deine Sitzung aktiv');
    expect(screen.getByRole('link', { name: 'Abgesicherten Modus verlassen' })).toHaveAttribute(
        'href',
        '/panel/themes?safe_mode=0'
    );
    await user.click(within(card).getByRole('button', { name: 'Aktivieren' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith(
            'Theme aktiviert',
            expect.objectContaining({
                description: 'English theme ist jetzt aktiv. Lade die Seite neu, um die Änderung zu sehen.',
                action: { label: 'Neu laden', onClick: expect.any(Function) },
            })
        )
    );
    await user.click(within(card).getByRole('button', { name: 'Vorschau nur für mich' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith(
            'Theme-Vorschau aktiv',
            expect.objectContaining({
                description:
                    'Nur du siehst English theme, bis du die Vorschau beendest. Lade die Seite neu, um die Änderung zu sehen.',
            })
        )
    );
    await user.click(screen.getByRole('button', { name: 'Vorschau beenden' }));
    await waitFor(() => expect(mocks.success).toHaveBeenCalledWith('Vorschau beendet', expect.any(Object)));
    expect(request.mock.calls.filter(([config]) => config.method !== 'get').map(([config]) => config.url)).toEqual([
        '/api/admin/themes/english-theme/activate',
        '/api/admin/themes/english-theme/preview',
        '/api/admin/themes/preview',
    ]);
});

it('preserves unsaved settings and alpha colors across languages, sends null for cleared numbers', async () => {
    const { user, dialog } = await openSettings();
    const color = await within(dialog).findByLabelText('English color');

    expect(within(dialog).getByLabelText('Farbauswahl für English color')).toHaveValue('#aabbcc');
    expect(color).toHaveValue('#abc8');
    expect(within(dialog).getByText('In rem.')).toBeInTheDocument();
    await user.clear(color);
    await user.type(color, 'oklch(0.6 0.1 240)');
    expect(within(dialog).getByLabelText('English radius')).toHaveAttribute('aria-roledescription', 'Zahlenfeld');
    fireEvent.change(within(dialog).getByLabelText('English radius'), { target: { value: '' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('dialog', { name: 'English theme settings' })).toBe(dialog);
    expect(within(dialog).getByLabelText('English color')).toHaveValue('oklch(0.6 0.1 240)');
    await act(() => i18n.changeLanguage('de'));
    await user.click(within(dialog).getByRole('button', { name: 'Einstellungen speichern' }));
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith('Theme-Einstellungen gespeichert', expect.any(Object))
    );
    const patch = request.mock.calls.find(([config]) => config.method === 'patch')![0];

    expect(JSON.parse(String(patch.data))).toEqual({
        settings: { accent: 'oklch(0.6 0.1 240)', radius: null, compact: false },
    });
});

it('uploads the original image immediately and removes it without including image fields in settings writes', async () => {
    settings.data.push(
        setting({
            key: 'english-logo',
            type: 'image',
            label: 'English logo',
            value: '/extension-files/english.png',
            accept: ['image/png'],
            max_kilobytes: 256,
        })
    );
    const { user, dialog } = await openSettings();
    const file = new File(['English image bytes'], 'English.png', { type: 'image/png' });

    await within(dialog).findByLabelText('English logo');
    expect(within(dialog).getByText(/bis zu 256 KB/)).toHaveTextContent('direkt nach der Auswahl gespeichert');
    await user.upload(within(dialog).getByLabelText('English logo'), file);
    await waitFor(() => expect(mocks.success).toHaveBeenCalledWith('Bild hochgeladen', expect.any(Object)));
    const upload = request.mock.calls.find(([config]) => config.data instanceof FormData)![0];

    expect((upload.data as FormData).get('file')).toBe(file);
    expect(upload.url).toContain('english-theme');
    expect(upload.url).toContain('english-logo');
    await user.click(within(dialog).getByRole('button', { name: 'Entfernen' }));
    await waitFor(() => expect(mocks.success).toHaveBeenCalledWith('Bild entfernt', expect.any(Object)));
    await user.click(within(dialog).getByRole('button', { name: 'Einstellungen speichern' }));
    await waitFor(() => expect(request.mock.calls.some(([config]) => config.method === 'patch')).toBe(true));
    const patch = request.mock.calls.find(([config]) => config.method === 'patch')![0];

    expect(JSON.parse(String(patch.data)).settings).not.toHaveProperty('english-logo');
});

it('retains setting drafts when saving fails and shows the localized error', async () => {
    const { user, dialog } = await openSettings();
    const color = await within(dialog).findByLabelText('English color');

    await user.clear(color);
    await user.type(color, '#123456');
    const error = new AxiosError('English backend detail');

    request.mockRejectedValueOnce(error);
    await user.click(within(dialog).getByRole('button', { name: 'Einstellungen speichern' }));
    await waitFor(() =>
        expect(mocks.notify).toHaveBeenCalledWith(error, 'Theme-Einstellungen konnten nicht gespeichert werden')
    );
    expect(dialog).toBeInTheDocument();
    expect(color).toHaveValue('#123456');
});

it('localizes implicit section labels but preserves explicit General and external tab names', async () => {
    const user = userEvent.setup();
    const schema = [field({ input: 'untabbed' }), field({ input: 'other', tab: 'English tab' })];
    const renderField = (item: AdminExtensionSettingField) => (
        <input key={item.input} aria-label={item.input} defaultValue='English draft' />
    );
    const { rerender } = render(<SettingsSections schema={schema} renderField={renderField} />);

    await user.click(screen.getByLabelText('Abschnitt'));
    expect(await screen.findByRole('option', { name: 'Allgemein' })).toBeInTheDocument();
    await user.click(screen.getByRole('option', { name: 'English tab' }));
    const other = screen.getByLabelText('other');

    await user.type(other, ' changed');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Section')).toHaveValue('English tab');
    expect(other).toHaveValue('English draft changed');
    await act(() => i18n.changeLanguage('de'));
    rerender(
        <SettingsSections
            schema={[...schema, field({ input: 'explicit', tab: 'General' })]}
            renderField={renderField}
        />
    );
    await user.click(screen.getByLabelText('Abschnitt'));
    expect(await screen.findByRole('option', { name: 'General' })).toBeInTheDocument();
    expect(screen.queryByRole('option', { name: 'Allgemein' })).not.toBeInTheDocument();
});

it('keeps list item values and ordering intact with translated controls and max-item guards', async () => {
    const user = userEvent.setup();

    function List() {
        const [value, setValue] = useState<AdminExtensionSettingValue>(['English A', 'English B']);

        return (
            <SettingField
                field={field({
                    field: 'list',
                    constraints: { max_length: null, max_items: 2, max_kilobytes: null, accept: [] },
                    visibility: 'public',
                })}
                value={value}
                onChange={setValue}
            />
        );
    }

    render(<List />);
    expect(screen.getByText('Für Gäste sichtbar')).toHaveAttribute(
        'title',
        'Dieser Wert wird an alle Besucher übermittelt, auch wenn sie nicht angemeldet sind.'
    );
    expect(screen.getByRole('button', { name: 'Eintrag hinzufügen' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Eintrag 1 nach oben verschieben' })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: 'Eintrag 2 nach oben verschieben' }));
    expect(screen.getByLabelText('English label: Eintrag 1')).toHaveValue('English B');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('English label item 1')).toHaveValue('English B');
    await act(() => i18n.changeLanguage('de'));
    await user.click(screen.getByRole('button', { name: 'Eintrag 1 entfernen' }));
    expect(screen.getByLabelText('English label: Eintrag 1')).toHaveValue('English A');
    await user.click(screen.getByRole('button', { name: 'Eintrag hinzufügen' }));
    expect(screen.getByLabelText('English label: Eintrag 2')).toHaveValue('');
});

it('preserves the stored password placeholder and third-party field help', () => {
    render(<SettingField field={field({ field: 'password', value: '******' })} value='' onChange={vi.fn()} />);
    expect(screen.getByPlaceholderText('Gespeichert: ****** – gib zum Ersetzen einen neuen Wert ein')).toHaveAttribute(
        'type',
        'password'
    );
    expect(screen.getByText('English help')).toBeInTheDocument();
});

it('localizes every theme mutation error without changing request IDs or file inputs', async () => {
    const error = new AxiosError('English backend detail');

    request.mockRejectedValue(error);
    const { result } = renderHook(
        () => ({
            activate: useActivateAdminTheme(),
            preview: usePreviewAdminTheme(),
            stop: useStopAdminThemePreview(),
            update: useUpdateAdminThemeSettings(),
            upload: useUploadAdminThemeImage(),
            clear: useClearAdminThemeImage(),
        }),
        { wrapper }
    );
    const path = { theme: 'english-theme' };

    await act(async () => {
        await expect(result.current.activate.mutateAsync({ path })).rejects.toBe(error);
        await expect(result.current.preview.mutateAsync({ path })).rejects.toBe(error);
        await expect(result.current.stop.mutateAsync({})).rejects.toBe(error);
        await expect(result.current.update.mutateAsync({ path, body: { settings: {} } })).rejects.toBe(error);
        await expect(
            result.current.upload.mutateAsync({
                path: { ...path, setting: 'english-logo' },
                body: { file: new File(['x'], 'English.png') },
            })
        ).rejects.toBe(error);
        await expect(result.current.clear.mutateAsync({ path: { ...path, setting: 'english-logo' } })).rejects.toBe(
            error
        );
    });
    expect(mocks.notify.mock.calls.map((call) => call[1])).toEqual([
        'Theme konnte nicht aktiviert werden',
        'Theme-Vorschau konnte nicht gestartet werden',
        'Vorschau konnte nicht beendet werden',
        'Theme-Einstellungen konnten nicht gespeichert werden',
        'Bild konnte nicht hochgeladen werden',
        'Bild konnte nicht entfernt werden',
    ]);
});
