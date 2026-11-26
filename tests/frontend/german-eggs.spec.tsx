/** @vitest-environment jsdom */
import { useImperativeHandle, useRef, type ComponentProps, type ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import type * as EggQueries from '@/api/admin/eggs/queries';
import type * as CatalogQueries from '@/api/admin/eggs/catalog';
import type { SelectProps } from '@/components/ui/Select';
import type { Props as EditorProps } from '@/components/elements/CodemirrorEditor';
import CreateEggForm from '@/components/admin/eggs/CreateEggForm';
import EggConfigurationTab from '@/components/admin/eggs/EggConfigurationTab';
import EggScriptTab from '@/components/admin/eggs/EggScriptTab';
import EggVariableBox from '@/components/admin/eggs/EggVariableBox';
import CreateEggVariableButton from '@/components/admin/eggs/CreateEggVariableButton';
import DeleteEggButton from '@/components/admin/eggs/DeleteEggButton';
import ImportEggButton from '@/components/admin/eggs/ImportEggButton';
import UpdateEggFromFileButton from '@/components/admin/eggs/UpdateEggFromFileButton';
import ExportEggButton from '@/components/admin/eggs/ExportEggButton';
import EggCatalogContainer from '@/components/admin/eggs/EggCatalogContainer';
import EggsContainer from '@/components/admin/eggs/EggsContainer';
import { validateVariableName, validateEnvVariable, type EggFormValues } from '@/components/admin/eggs/helpers';

const mocks = vi.hoisted(() => ({
    create: vi.fn(),
    update: vi.fn(),
    script: vi.fn(),
    createVariable: vi.fn(),
    updateVariable: vi.fn(),
    deleteVariable: vi.fn(),
    remove: vi.fn(),
    navigate: vi.fn(),
    imported: vi.fn(),
    updateFile: vi.fn(),
    exported: vi.fn(),
    notify: vi.fn(),
    catalogImport: vi.fn(),
    refresh: vi.fn(),
}));
const egg: EggQueries.AdminEgg = {
    object: 'egg',
    attributes: {
        id: 3,
        uuid: 'English-UUID',
        author: 'author@example.test',
        name: 'English egg',
        description: 'English description',
        features: ['feature_English'],
        docker_image: 'registry.example.test/English:latest',
        docker_images: { 'English image': 'registry.example.test/English:latest' },
        force_outgoing_ip: true,
        config: { stop: '^C', file_denylist: [], extends: 1, files: {}, logs: null, startup: null },
        startup: 'echo {{ENGLISH_VAR}}',
        script: {
            privileged: false,
            install: 'echo "English script"\n',
            entry: 'bash',
            container: 'alpine:latest',
            extends: 1,
        },
        created_at: '2026-10-09T00:00:00Z',
        updated_at: '2026-10-09T00:00:00Z',
    },
};
const parent: EggQueries.AdminEgg = {
    ...egg,
    attributes: {
        ...egg.attributes,
        id: 1,
        name: 'English parent',
        script: { ...egg.attributes.script, extends: null },
    },
};
const child: EggQueries.AdminEgg = {
    ...egg,
    attributes: { ...egg.attributes, id: 5, name: 'English child', script: { ...egg.attributes.script, extends: 3 } },
};
const eggs = { data: [parent, egg, child] };
const variable: EggQueries.AdminEggVariable = {
    object: 'egg_variable',
    attributes: {
        id: 7,
        egg_id: 3,
        sort_order: 0,
        created_at: '2026-10-09T00:00:00Z',
        updated_at: '2026-10-09T00:00:00Z',
        name: 'English variable',
        description: 'English help',
        env_variable: 'ENGLISH_VAR',
        default_value: 'English default',
        user_viewable: true,
        user_editable: false,
        rules: 'required|string|max:20',
    },
};
let entries: CatalogQueries.EggCatalogEntry[] = [];

vi.mock('@/api/admin/eggs/queries', async (original) => ({
    ...(await original<typeof EggQueries>()),
    useAdminEggs: () => ({ data: eggs, isFetching: false }),
    useCreateAdminEgg: () => ({ mutateAsync: mocks.create }),
    useUpdateAdminEgg: () => ({ mutateAsync: mocks.update }),
    useUpdateAdminEggScript: () => ({ mutateAsync: mocks.script }),
    useCreateAdminEggVariable: () => ({ mutateAsync: mocks.createVariable }),
    useUpdateAdminEggVariable: () => ({ mutateAsync: mocks.updateVariable }),
    useDeleteAdminEggVariable: () => ({ mutateAsync: mocks.deleteVariable }),
    useDeleteAdminEgg: () => ({ mutateAsync: mocks.remove }),
    useImportAdminEgg: () => ({ mutateAsync: mocks.imported, isPending: false }),
    useUpdateAdminEggFromFile: () => ({ mutateAsync: mocks.updateFile, isPending: false }),
    useExportAdminEgg: () => ({ refetch: mocks.exported, isFetching: false }),
}));
vi.mock('@/api/admin/eggs/catalog', async (original) => ({
    ...(await original<typeof CatalogQueries>()),
    useAdminEggCatalog: () => ({ data: { data: entries }, isFetching: false, isPending: false }),
    useImportAdminCatalogEgg: () => ({ mutateAsync: mocks.catalogImport, isPending: false }),
    useRefreshAdminEggCatalog: () => ({ mutate: mocks.refresh, isPending: false }),
}));
vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.notify }));
vi.mock('@/components/admin/eggs/useEggDetail', () => ({ useEggDetail: () => egg }));
vi.mock('@/extensions/forms', () => ({
    initialExtensionValues: () => ({}),
    useExtensionPayload: () => ({ withExtensionPayload: (value: EggFormValues) => value }),
}));
vi.mock('@/components/admin/extensions/ExtensionFormFields', () => ({ default: () => null }));
vi.mock('@/extensions/tableColumns', () => ({ useExtensionTableColumns: () => [] }));
vi.mock('@/components/admin/AdminContentBlock', () => ({
    default: ({ children, heading, description }: { children: ReactNode; heading: string; description: string }) => (
        <main>
            <h1>{heading}</h1>
            <p>{description}</p>
            {children}
        </main>
    ),
}));
vi.mock('@tanstack/react-router', () => ({
    useNavigate: () => mocks.navigate,
    Link: ({ to, params: _params, ...props }: ComponentProps<'a'> & { to: string; params?: object }) => (
        <a href={to} {...props} />
    ),
}));
// Only editor rendering and select interaction are replaced. Form state, validation and API builders are real.
vi.mock('@/components/elements/LazyCodemirrorEditor', () => ({
    default: function Editor({ ref, initialContent, mode }: EditorProps) {
        const input = useRef<HTMLTextAreaElement>(null);

        useImperativeHandle(ref, () => ({ getValue: () => input.current?.value ?? '' }));

        return <textarea ref={input} aria-label={mode} defaultValue={initialContent} />;
    },
}));
vi.mock('@/components/ui/Select', () => ({
    default: (props: SelectProps) => {
        const choices = [...(props.options ?? []), ...(props.groups ?? []).flatMap((group) => group.options)];

        return (
            <select
                id={props.id}
                value={String(props.value ?? '')}
                onChange={(event) => {
                    if (!props.multiple) {
                        props.onChange(
                            choices.find((choice) => String(choice.value) === event.currentTarget.value)!.value
                        );
                    }
                }}
            >
                {choices.map((choice) => (
                    <option key={String(choice.value)} value={choice.value}>
                        {choice.label}
                    </option>
                ))}
            </select>
        );
    },
}));

beforeEach(async () => {
    vi.clearAllMocks();
    mocks.create.mockResolvedValue(egg);
    mocks.update.mockResolvedValue(egg);
    mocks.imported.mockResolvedValue(egg);
    mocks.catalogImport.mockResolvedValue(egg);
    entries = [
        {
            id: 'English-id',
            name: 'English catalog egg',
            description: '',
            category: 'English category',
            source_url: 'https://example.test/English',
        },
    ];
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    vi.restoreAllMocks();
    await i18n.changeLanguage('en');
});

it('preserves variable name/environment limits and returns locale-specific validation', async () => {
    expect(validateVariableName('')).toBe('Ein Variablenname muss angegeben werden.');
    expect(validateVariableName('x'.repeat(191))).toBeUndefined();
    expect(validateVariableName('x'.repeat(192))).toBe('Ein Variablenname darf höchstens 191 Zeichen lang sein.');
    expect(validateEnvVariable('')).toBe('Eine Umgebungsvariable muss angegeben werden.');
    expect(validateEnvVariable('ENGLISH_123')).toBeUndefined();
    expect(validateEnvVariable('x'.repeat(191))).toBeUndefined();
    expect(validateEnvVariable('x'.repeat(192))).toBeDefined();
    expect(validateEnvVariable('BAD-NAME')).toBe(
        'Die Umgebungsvariable darf nur Buchstaben, Zahlen und Unterstriche enthalten.'
    );
    expect(validateEnvVariable('ÜMLAUT')).toBeDefined();
    await i18n.changeLanguage('en');
    expect(validateVariableName('')).toBe('A variable name must be provided.');
});

it('creates an egg with unchanged commands, JSON, feature keys and default flags', async () => {
    render(<CreateEggForm />);
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'x'.repeat(192) } });
    expect(await screen.findByText('Ein Egg-Name darf höchstens 191 Zeichen lang sein.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'English created' } });
    fireEvent.change(screen.getByLabelText('Docker-Images'), { target: { value: 'English|registry/English:tag' } });
    fireEvent.change(screen.getByLabelText('Startbefehl'), { target: { value: 'echo {{ENGLISH}}' } });
    fireEvent.change(screen.getByLabelText('Funktionen'), { target: { value: ' English_feature, ,another ' } });
    fireEvent.change(screen.getByLabelText('Stoppbefehl'), { target: { value: '^C' } });
    fireEvent.change(screen.getAllByLabelText('application/json')[1]!, { target: { value: '{"English":"raw"}' } });
    fireEvent.click(screen.getByRole('button', { name: 'Egg erstellen' }));
    await waitFor(() =>
        expect(mocks.create).toHaveBeenCalledWith({
            body: {
                name: 'English created',
                description: '',
                docker_images: 'English|registry/English:tag',
                startup: 'echo {{ENGLISH}}',
                features: ['English_feature', 'another'],
                force_outgoing_ip: false,
                file_denylist: [],
                config_from: null,
                config_stop: '^C',
                config_startup: null,
                config_logs: null,
                config_files: '{"English":"raw"}',
                extensions: {},
            },
        })
    );
    expect(mocks.navigate).toHaveBeenCalledWith({ to: '/panel/eggs/$eggId', params: { eggId: 3 } });
});

it('keeps configuration inheritance, explicit empty JSON and unsaved text across language changes', async () => {
    render(<EggConfigurationTab />);
    expect(screen.getByLabelText('Einstellungen übernehmen von')).toHaveValue('1');
    expect(screen.getAllByLabelText('application/json').map((input) => (input as HTMLTextAreaElement).value)).toEqual([
        '',
        '{}',
        '',
    ]);
    fireEvent.change(screen.getByLabelText('Beschreibung'), { target: { value: 'English unsaved' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Description')).toHaveValue('English unsaved');
    await act(() => i18n.changeLanguage('de-DE'));
    fireEvent.click(screen.getByRole('button', { name: 'Änderungen speichern' }));
    await waitFor(() =>
        expect(mocks.update).toHaveBeenCalledWith({
            path: { egg_id: 3 },
            body: {
                name: 'English egg',
                description: 'English unsaved',
                docker_images: 'English image|registry.example.test/English:latest',
                startup: 'echo {{ENGLISH_VAR}}',
                features: ['feature_English'],
                force_outgoing_ip: true,
                file_denylist: [],
                config_from: 1,
                config_stop: '^C',
                config_startup: null,
                config_logs: null,
                config_files: '{}',
                extensions: {},
            },
        })
    );
});

it('retains script inheritance, privileges and raw script contents without executing the script', async () => {
    const user = userEvent.setup();

    render(<EggScriptTab />);
    expect(screen.getByText('Dieses Egg übernimmt sein Installationsskript', { exact: false })).toBeInTheDocument();
    const source = screen.getByLabelText('Skript übernehmen von');

    expect(
        within(source)
            .getAllByRole('option')
            .map((option) => option.textContent)
    ).toEqual(['Keinem', 'English parent']);
    expect(screen.getByText('English child')).toHaveAttribute('href', '/panel/eggs/$eggId/script');
    fireEvent.change(screen.getByLabelText('text/x-sh'), { target: { value: 'echo "English unchanged"\n' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('text/x-sh')).toHaveValue('echo "English unchanged"\n');
    await act(() => i18n.changeLanguage('de'));
    await user.selectOptions(source, '0');
    await user.click(screen.getByRole('switch', { name: 'Privilegiertes Installationsskript' }));
    await user.click(screen.getByRole('button', { name: 'Änderungen speichern' }));
    await waitFor(() =>
        expect(mocks.script).toHaveBeenCalledWith({
            path: { egg_id: 3 },
            body: {
                script_install: 'echo "English unchanged"\n',
                script_is_privileged: true,
                script_entry: 'bash',
                script_container: 'alpine:latest',
                copy_script_from: null,
            },
        })
    );
});

it('creates variables using unchanged rules and permission option keys', async () => {
    const user = userEvent.setup();

    render(<CreateEggVariableButton eggId={3} />);
    await user.click(screen.getByRole('button', { name: 'Neue Variable' }));
    await user.type(screen.getByLabelText('Name'), 'English variable');
    await user.type(screen.getByLabelText('Umgebungsvariable'), 'ENGLISH_VAR');
    await user.type(screen.getByLabelText('Standardwert'), 'English default');
    expect(screen.getByLabelText('Eingaberegeln')).toHaveValue('required|string|max:20');
    await user.click(screen.getByRole('switch', { name: 'Für Benutzer bearbeitbar' }));
    await user.click(screen.getByRole('button', { name: 'Variable erstellen' }));
    await waitFor(() =>
        expect(mocks.createVariable).toHaveBeenCalledWith({
            path: { egg_id: 3 },
            body: {
                name: 'English variable',
                description: '',
                env_variable: 'ENGLISH_VAR',
                default_value: 'English default',
                options: ['user_viewable'],
                rules: 'required|string|max:20',
            },
        })
    );
});

it('preserves variable edits on locale change and requires explicit deletion confirmation', async () => {
    const user = userEvent.setup();

    render(<EggVariableBox eggId={3} variable={variable} />);
    fireEvent.change(screen.getByLabelText('Standardwert'), { target: { value: 'English new default' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Default Value')).toHaveValue('English new default');
    await act(() => i18n.changeLanguage('de'));
    await user.click(screen.getByRole('button', { name: 'Speichern' }));
    await waitFor(() =>
        expect(mocks.updateVariable).toHaveBeenCalledWith({
            path: { egg_id: 3, variable_id: 7 },
            body: {
                name: 'English variable',
                description: 'English help',
                env_variable: 'ENGLISH_VAR',
                default_value: 'English new default',
                options: ['user_viewable'],
                rules: 'required|string|max:20',
            },
        })
    );
    await user.click(screen.getByRole('button', { name: 'Löschen' }));
    expect(mocks.deleteVariable).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Variable löschen' }));
    await waitFor(() =>
        expect(mocks.deleteVariable).toHaveBeenCalledWith({
            path: { egg_id: 3, variable_id: 7 },
            meta: { name: 'English variable' },
        })
    );
});

it('requires the exact unmodified egg name before deletion', async () => {
    const user = userEvent.setup();
    const onDeleted = vi.fn().mockResolvedValue(undefined);

    render(<DeleteEggButton egg={egg} onDeleted={onDeleted} />);
    await user.click(screen.getByRole('button', { name: 'Egg löschen' }));
    const dialog = screen.getByRole('dialog', { name: 'Löschen des Eggs bestätigen' });

    await user.type(within(dialog).getByLabelText('Namen bestätigen'), 'english egg');
    await user.click(within(dialog).getByRole('button', { name: 'Egg löschen' }));
    expect(mocks.remove).not.toHaveBeenCalled();
    await user.clear(within(dialog).getByLabelText('Namen bestätigen'));
    await user.type(within(dialog).getByLabelText('Namen bestätigen'), 'English egg');
    await user.click(within(dialog).getByRole('button', { name: 'Egg löschen' }));
    await waitFor(() =>
        expect(mocks.remove).toHaveBeenCalledWith({ path: { egg_id: 3 }, meta: { name: 'English egg' } })
    );
    expect(onDeleted).toHaveBeenCalledOnce();
});

it('uploads the original File object for import and replacement, with no empty upload', async () => {
    const user = userEvent.setup();
    const file = new File(['{"name":"English egg","startup":"echo English"}'], 'English.json', {
        type: 'application/json',
    });
    const { unmount } = render(<ImportEggButton />);

    await user.click(screen.getByRole('button', { name: 'Egg importieren' }));
    const dialog = screen.getByRole('dialog');

    expect(within(dialog).getByRole('button', { name: 'Egg importieren' })).toBeDisabled();
    await user.upload(screen.getByLabelText('Egg-Datei'), file);
    await user.click(within(dialog).getByRole('button', { name: 'Egg importieren' }));
    await waitFor(() => expect(mocks.imported).toHaveBeenCalledWith({ body: { import_file: file } }));
    expect(mocks.imported.mock.calls[0]![0].body.import_file).toBe(file);
    unmount();
    render(<UpdateEggFromFileButton egg={egg} />);
    await user.click(screen.getByRole('button', { name: 'Aus Datei aktualisieren' }));
    expect(screen.getByText(/Vorhandene Startbefehle und Docker-Images/)).toBeInTheDocument();
    await user.upload(screen.getByLabelText('Egg-Datei'), file);
    await user.click(screen.getByRole('button', { name: 'Egg aktualisieren' }));
    await waitFor(() =>
        expect(mocks.updateFile).toHaveBeenCalledWith({ path: { egg_id: 3 }, body: { import_file: file } })
    );
    expect(mocks.updateFile.mock.calls[0]![0].body.import_file).toBe(file);
});

it('exports byte-identical JSON with the original filename logic and German error title', async () => {
    const raw = '{\n  "name": "English egg", "scripts": {"installation": "echo English"}\n}\n';

    mocks.exported.mockResolvedValueOnce({ data: raw }).mockRejectedValueOnce(new Error('English failure'));
    const blobs: Blob[] = [];

    window.URL.createObjectURL = vi.fn((blob: Blob) => {
        blobs.push(blob);

        return 'blob:egg';
    });
    window.URL.revokeObjectURL = vi.fn();
    let filename = '';

    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
        filename = this.download;
    });
    render(<ExportEggButton egg={egg} />);
    fireEvent.click(screen.getByRole('button', { name: 'Exportieren' }));
    await waitFor(() => expect(blobs).toHaveLength(1));
    const contents = await new Promise<string>((resolve) => {
        const reader = new FileReader();

        reader.onload = () => resolve(reader.result as string);
        reader.readAsText(blobs[0]!);
    });

    expect(contents).toBe(raw);
    expect(filename).toBe('egg-english-egg.json');
    expect(window.URL.revokeObjectURL).toHaveBeenCalledWith('blob:egg');
    fireEvent.click(screen.getByRole('button', { name: 'Exportieren' }));
    await waitFor(() =>
        expect(mocks.notify).toHaveBeenCalledWith(expect.any(Error), 'Egg konnte nicht exportiert werden')
    );
});

it('updates memoized table labels without translating names, authors or descriptions', async () => {
    render(<EggsContainer />);
    expect(screen.getByRole('columnheader', { name: 'Autor' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'English egg bearbeiten' })).toBeInTheDocument();
    expect(screen.getAllByText('English description')).toHaveLength(3);
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('columnheader', { name: 'Author' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Edit English egg' })).toBeInTheDocument();
});

it('filters the catalog by original content, resets searches, and imports the original catalog ID', async () => {
    const user = userEvent.setup();

    render(<EggCatalogContainer />);
    expect(screen.getByText('Keine Beschreibung vorhanden.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Quelle ansehen' })).toHaveAttribute(
        'href',
        'https://example.test/English'
    );
    await user.type(screen.getByLabelText('Eggs suchen'), 'not found');
    expect(screen.getByText('Keine passenden Eggs')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Suche zurücksetzen' }));
    await user.selectOptions(screen.getByLabelText('Kategorie'), 'English category');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Category')).toHaveValue('English category');
    await act(() => i18n.changeLanguage('de'));
    await user.click(screen.getByRole('button', { name: 'Importieren' }));
    expect(screen.getByRole('dialog', { name: 'English catalog egg importieren' })).toBeInTheDocument();
    expect(mocks.catalogImport).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Egg importieren' }));
    await waitFor(() => expect(mocks.catalogImport).toHaveBeenCalledWith({ body: { catalog_id: 'English-id' } }));
});

it('shows the German empty catalog and retains refresh behavior', async () => {
    entries = [];
    render(<EggCatalogContainer />);
    expect(screen.getByText('Der Katalog ist leer')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Katalog aktualisieren' })[0]!);
    expect(mocks.refresh).toHaveBeenCalledWith({});
});
