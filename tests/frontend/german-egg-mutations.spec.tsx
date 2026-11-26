/** @vitest-environment jsdom */
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, renderHook, waitFor } from '@testing-library/react';
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import http from '@/api/http';
import {
    importAdminEggInput,
    updateAdminEggFromFileInput,
    updateAdminEggScriptInput,
    useImportAdminEgg,
    useUpdateAdminEggFromFile,
    useUpdateAdminEggScript,
} from '@/api/admin/eggs/queries';
import {
    importAdminCatalogEggInput,
    useImportAdminCatalogEgg,
    useRefreshAdminEggCatalog,
} from '@/api/admin/eggs/catalog';

const mocks = vi.hoisted(() => ({ success: vi.fn(), notify: vi.fn() }));

vi.mock('sonner', () => ({ toast: { success: mocks.success } }));
vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.notify }));
const adapter = http.defaults.adapter;
const request = vi.fn<(config: InternalAxiosRequestConfig) => Promise<AxiosResponse>>();
const clients: QueryClient[] = [];
const wrapper = ({ children }: { children: ReactNode }) => {
    const client = clients.at(-1)!;

    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
};

beforeEach(async () => {
    vi.clearAllMocks();
    request.mockReset();
    request.mockImplementation(async (config) => ({
        config,
        data: { object: 'egg', attributes: { id: 3, name: 'English egg' } },
        status: 200,
        statusText: 'OK',
        headers: {},
    }));
    http.defaults.adapter = request;
    clients.push(new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } }));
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

it('imports uploaded eggs with German success and error messages through the real mutation', async () => {
    const { result } = renderHook(useImportAdminEgg, { wrapper });
    const file = new File(['{"name":"English egg"}'], 'English.json', { type: 'application/json' });

    await act(() => result.current.mutateAsync(importAdminEggInput({ import_file: file })));
    expect(request.mock.calls[0]![0].url).toBe('/api/admin/eggs/import');
    expect((request.mock.calls[0]![0].data as FormData).get('import_file')).toBe(file);
    expect(mocks.success).toHaveBeenCalledWith('Egg importiert', {
        description: 'English egg wurde aus der hochgeladenen Datei importiert.',
    });
    const error = new AxiosError('English failure');

    request.mockRejectedValueOnce(error);
    await act(async () => {
        await expect(result.current.mutateAsync(importAdminEggInput({ import_file: file }))).rejects.toBe(error);
    });
    expect(mocks.notify).toHaveBeenCalledWith(error, 'Egg konnte nicht importiert werden');
});

it('updates eggs from the original uploaded file with a localized completion message', async () => {
    const { result } = renderHook(useUpdateAdminEggFromFile, { wrapper });
    const file = new File(['English raw'], 'English.json', { type: 'application/json' });

    await act(() => result.current.mutateAsync(updateAdminEggFromFileInput(3, { import_file: file })));
    expect(request.mock.calls[0]![0].url).toContain('/api/admin/eggs/3');
    expect((request.mock.calls[0]![0].data as FormData).get('import_file')).toBe(file);
    expect(mocks.success).toHaveBeenCalledWith('Egg aktualisiert', {
        description: 'English egg wurde aus der hochgeladenen Datei aktualisiert.',
    });
    const error = new AxiosError('English failure');

    request.mockRejectedValueOnce(error);
    await act(async () => {
        await expect(result.current.mutateAsync(updateAdminEggFromFileInput(3, { import_file: file }))).rejects.toBe(
            error
        );
    });
    expect(mocks.notify).toHaveBeenCalledWith(error, 'Egg konnte nicht aus der Datei aktualisiert werden');
});

it('preserves the script request and uses the language at completion, not at request start', async () => {
    let resolveRequest: (response: AxiosResponse) => void = () => {};

    request.mockImplementationOnce(
        () =>
            new Promise<AxiosResponse>((resolve) => {
                resolveRequest = resolve;
            })
    );
    const { result } = renderHook(useUpdateAdminEggScript, { wrapper });
    const body = {
        script_install: 'echo English\n',
        script_container: 'alpine',
        script_entry: 'sh',
        script_is_privileged: false,
        copy_script_from: null,
    };

    act(() => result.current.mutate(updateAdminEggScriptInput(3, body)));
    await waitFor(() => expect(request).toHaveBeenCalledOnce());
    const config = request.mock.calls[0]![0];

    expect(JSON.parse(config.data as string)).toEqual(body);
    await act(() => i18n.changeLanguage('en'));
    await act(async () =>
        resolveRequest({
            config,
            data: { attributes: { id: 3, name: 'English egg' } },
            status: 200,
            statusText: 'OK',
            headers: {},
        })
    );
    await waitFor(() =>
        expect(mocks.success).toHaveBeenCalledWith('Install script updated', {
            description: 'English egg has a new install script.',
        })
    );
    await act(() => i18n.changeLanguage('de'));
    await act(() => result.current.mutateAsync(updateAdminEggScriptInput(3, body)));
    expect(mocks.success).toHaveBeenCalledWith('Installationsskript aktualisiert', {
        description: 'English egg hat ein neues Installationsskript.',
    });
    const error = new AxiosError('English failure');

    request.mockRejectedValueOnce(error);
    await act(async () => {
        await expect(result.current.mutateAsync(updateAdminEggScriptInput(3, body))).rejects.toBe(error);
    });
    expect(mocks.notify).toHaveBeenCalledWith(error, 'Installationsskript konnte nicht aktualisiert werden');
});

it('imports the original catalog ID and localizes both mutation outcomes', async () => {
    const { result } = renderHook(useImportAdminCatalogEgg, { wrapper });

    await act(() => result.current.mutateAsync(importAdminCatalogEggInput('English-id')));
    expect(request.mock.calls[0]![0].url).toBe('/api/admin/eggs/catalog/import');
    expect(JSON.parse(request.mock.calls[0]![0].data as string)).toEqual({ catalog_id: 'English-id' });
    expect(mocks.success).toHaveBeenCalledWith('Egg importiert', {
        description: 'English egg wurde aus dem Katalog hinzugefügt.',
    });
    const error = new AxiosError('English failure');

    request.mockRejectedValueOnce(error);
    await act(async () => {
        await expect(result.current.mutateAsync(importAdminCatalogEggInput('English-id'))).rejects.toBe(error);
    });
    expect(mocks.notify).toHaveBeenCalledWith(error, 'Egg konnte nicht aus dem Katalog importiert werden');
});

it('keeps refresh errors localized without changing the catalog endpoint', async () => {
    const { result } = renderHook(useRefreshAdminEggCatalog, { wrapper });
    const error = new AxiosError('English failure');

    request.mockRejectedValueOnce(error);
    await act(async () => {
        await expect(result.current.mutateAsync({})).rejects.toBe(error);
    });
    expect(request.mock.calls[0]![0].url).toBe('/api/admin/eggs/catalog/refresh');
    expect(mocks.notify).toHaveBeenCalledWith(error, 'Egg-Katalog konnte nicht aktualisiert werden');
});
