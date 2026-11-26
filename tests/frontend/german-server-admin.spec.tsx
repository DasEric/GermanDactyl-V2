/** @vitest-environment jsdom */
import type { ComponentProps, ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';
import i18n from 'i18next';
import type * as ServerQueries from '@/api/admin/servers/queries';
import type { ExtensionFormValues } from '@/extensions/forms';
import type { SelectProps } from '@/components/ui/Select';
import ServerBuildTab from '@/components/admin/servers/ServerBuildTab';
import ServerStartupTab from '@/components/admin/servers/ServerStartupTab';
import ServerDeleteTab from '@/components/admin/servers/ServerDeleteTab';
import ServerManageTab from '@/components/admin/servers/ServerManageTab';
import ServerDatabaseTab from '@/components/admin/servers/ServerDatabaseTab';
import { ServerDatabaseActions } from '@/components/admin/servers/ServerDatabaseRow';
import CreateServerDatabaseButton from '@/components/admin/servers/CreateServerDatabaseButton';
import CreateServerForm from '@/components/admin/servers/CreateServerForm';
import TransferServerModal from '@/components/admin/servers/TransferServerModal';
import ServerMountsTab from '@/components/admin/servers/ServerMountsTab';

const mocks = vi.hoisted(() => ({
    build: vi.fn(),
    startup: vi.fn(),
    remove: vi.fn(),
    force: vi.fn(),
    create: vi.fn(),
    database: vi.fn(),
    removeDatabase: vi.fn(),
    rotate: vi.fn(),
    transfer: vi.fn(),
    reinstall: vi.fn(),
    toggle: vi.fn(),
    suspend: vi.fn(),
    attach: vi.fn(),
    detach: vi.fn(),
    navigate: vi.fn(),
    error: vi.fn(),
}));

const server = {
    object: 'server',
    attributes: {
        id: 9,
        name: 'English server',
        node: 3,
        egg: 1,
        allocation: 10,
        suspended: false,
        status: null,
        updated_at: '2026-01-01',
        limits: { cpu: 0, memory: 1024, swap: -1, disk: 0, io: 500, threads: '0-1,3', oom_disabled: true },
        feature_limits: { databases: 2, allocations: 3, backups: 4 },
        container: {
            installed: 1,
            skip_scripts: false,
            startup_command: 'java {{SERVER_MEMORY}}',
            image: 'English:custom',
        },
        relationships: {
            variables: {
                object: 'list',
                data: [
                    {
                        attributes: {
                            env_variable: 'ENGLISH_VALUE',
                            server_value: 'English value',
                            default_value: 'English default',
                        },
                    },
                ],
            },
        },
    },
};
const egg = {
    object: 'egg',
    attributes: {
        id: 1,
        name: 'English egg',
        startup: 'java {{SERVER_MEMORY}}',
        docker_images: { 'English image': 'English:default' },
        relationships: {
            variables: {
                object: 'list',
                data: [
                    {
                        object: 'egg_variable',
                        attributes: {
                            id: 1,
                            name: 'English variable',
                            description: 'English description',
                            env_variable: 'ENGLISH_VALUE',
                            default_value: 'English default',
                            rules: 'required|string',
                        },
                    },
                ],
            },
            tags: { data: [] },
        },
    },
};
const allocation = (id: number) => ({
    object: 'allocation',
    attributes: { id, ip: '10.0.0.1', port: 25555 + id, alias: null },
});
const database = {
    object: 'server_database',
    attributes: {
        id: '5',
        name: 's9_English',
        username: 'u9_English',
        connections_from: '%',
        max_connections: null,
        host: { address: 'db.example.test', port: 3306 },
        relationships: { password: { object: 'database_password', attributes: { password: 'English secret' } } },
    },
} as ServerQueries.AdminServerDatabase;
let progress: object | null = null;
const mounts = [
    {
        object: 'mount',
        attributes: {
            id: 2,
            name: 'English mount',
            source: '/English/source',
            target: '/English/target',
            mounted: true,
        },
    },
];

vi.mock('@/components/admin/servers/useServerDetail', () => ({ useServerDetail: () => ({ server, reload: vi.fn() }) }));
vi.mock('@/api/admin/servers/queries', async (original) => ({
    ...(await original<typeof ServerQueries>()),
    useAdminServerBuildAllocations: () => ({ data: { data: [allocation(10), allocation(11)] } }),
    useAdminServerUnassignedAllocations: () => ({ data: { data: [allocation(12), allocation(13)] } }),
    useUpdateAdminServerBuild: () => ({ mutateAsync: mocks.build }),
    useUpdateAdminServerStartup: () => ({ mutateAsync: mocks.startup }),
    useDeleteAdminServer: () => ({ mutateAsync: mocks.remove }),
    useForceDeleteAdminServer: () => ({ mutateAsync: mocks.force }),
    useCreateAdminServer: () => ({ mutateAsync: mocks.create }),
    useCreateAdminServerDatabase: () => ({ mutateAsync: mocks.database }),
    useDeleteAdminServerDatabase: () => ({ mutateAsync: mocks.removeDatabase }),
    useRotateAdminServerDatabasePassword: () => ({ mutate: mocks.rotate, isPending: false }),
    useTransferAdminServer: () => ({ mutateAsync: mocks.transfer }),
    useAdminEggForServer: () => ({ data: egg, isFetching: false }),
    useFetchAdminEggForServer: () => async () => egg,
    useAdminServerTransferProgress: () => ({ data: progress }),
    useReinstallAdminServer: () => ({ mutate: mocks.reinstall, isPending: false }),
    useToggleAdminServerInstallState: () => ({ mutate: mocks.toggle, isPending: false }),
    useUpdateAdminServerSuspension: () => ({ mutate: mocks.suspend, isPending: false }),
    useAdminServerDatabases: () => ({ data: { data: [] }, isFetching: false }),
    useAdminServerMounts: () => ({
        data: {
            data: mounts,
        },
        isFetching: false,
    }),
    useAttachAdminServerMount: () => ({ mutate: mocks.attach }),
    useDetachAdminServerMount: () => ({ mutate: mocks.detach }),
}));
vi.mock('@/api/admin/eggs/queries', () => ({ useAdminEggs: () => ({ data: { data: [egg] } }) }));
vi.mock('@/api/admin/users/queries', () => ({
    useAllAdminUsers: () => ({
        data: [{ attributes: { id: 4, email: 'English@example.test', username: 'English owner' } }],
    }),
}));
vi.mock('@/api/admin/nodes/queries', () => ({
    useAdminNodes: () => ({ data: { meta: { pagination: { total: 2 } } } }),
    useAdminNodesGroupedByLocation: () => ({
        data: [
            {
                location: { attributes: { short: 'English location' } },
                nodes: [
                    { id: 3, name: 'English source' },
                    { id: 6, name: 'English target' },
                ],
            },
        ],
    }),
    useAllAdminNodeTags: () => ({ data: { data: [] } }),
    useAdminNodeTags: () => ({ data: null }),
}));
vi.mock('@/api/admin/database-hosts/queries', () => ({
    useAllAdminDatabaseHosts: () => ({
        data: [{ attributes: { id: 2, name: 'English host', host: 'db.example.test', port: 3306 } }],
    }),
}));
vi.mock('@/extensions/forms', () => ({
    initialExtensionValues: () => ({}),
    useExtensionPayload: () => ({ extensionFormPayload: (value: ExtensionFormValues) => value }),
}));
vi.mock('@/components/admin/extensions/ExtensionFormFields', () => ({ default: () => null }));
vi.mock('@/components/admin/AdminContentBlock', () => ({
    default: ({ children, heading }: { children: ReactNode; heading: string }) => (
        <main>
            <h1>{heading}</h1>
            {children}
        </main>
    ),
}));
vi.mock('sonner', () => ({ toast: { error: mocks.error } }));
vi.mock('@tanstack/react-router', () => ({
    useNavigate: () => mocks.navigate,
    Link: ({ to, params: _params, ...props }: ComponentProps<'a'> & { to: string; params?: { id: number } }) => (
        <a href={to} {...props} />
    ),
}));
// Keep real forms, validators and request builders; substitute only the select widget for deterministic picking.
vi.mock('@/components/ui/Select', () => ({
    default: (props: SelectProps) => {
        const choices = [...(props.options ?? []), ...(props.groups ?? []).flatMap((group) => group.options)];

        return (
            <select
                id={props.id}
                multiple={props.multiple}
                disabled={props.disabled}
                value={props.multiple ? props.value.map(String) : String(props.value ?? '')}
                onChange={(event) => {
                    if (props.multiple) {
                        props.onChange(
                            [...event.currentTarget.selectedOptions].map(
                                (option) => choices.find((choice) => String(choice.value) === option.value)!.value
                            )
                        );
                    } else {
                        const choice = choices.find((item) => String(item.value) === event.currentTarget.value);

                        if (choice) {
                            props.onChange(choice.value);
                        }
                    }
                }}
            >
                {!props.multiple && (
                    <option value='' disabled>
                        {props.placeholder ?? ''}
                    </option>
                )}
                {choices.map((choice) => (
                    <option key={choice.value} value={String(choice.value)} disabled={choice.disabled}>
                        {choice.label}
                    </option>
                ))}
            </select>
        );
    },
}));

beforeEach(async () => {
    vi.clearAllMocks();
    mocks.create.mockResolvedValue({ attributes: { id: 9 } });
    server.attributes.container.installed = 1;
    server.attributes.container.skip_scripts = false;
    server.attributes.suspended = false;
    server.attributes.feature_limits.databases = 2;
    progress = null;
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

it('keeps build sentinels, OOM polarity and allocation IDs intact across a live language switch', async () => {
    render(<ServerBuildTab />);
    expect(screen.getByLabelText('Zugewiesener Swap (MiB)')).toHaveValue('-1');
    fireEvent.change(screen.getByLabelText('CPU-Kernzuordnung'), { target: { value: '2-3' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('CPU Pinning')).toHaveValue('2-3');
    await act(() => i18n.changeLanguage('de'));
    fireEvent.click(screen.getByRole('button', { name: 'Ressourcenkonfiguration aktualisieren' }));
    await waitFor(() =>
        expect(mocks.build).toHaveBeenCalledWith({
            path: { server_admin_identifier: '9' },
            body: {
                allocation_id: 10,
                add_allocation_ids: [],
                remove_allocation_ids: [],
                oom_disabled: true,
                cpu: 0,
                threads: '2-3',
                memory: 1024,
                swap: -1,
                disk: 0,
                io: 500,
                database_limit: 2,
                allocation_limit: 3,
                backup_limit: 4,
            },
        })
    );
});

it('validates build numbers in German without accepting values outside the original limits', async () => {
    render(<ServerBuildTab />);
    fireEvent.change(screen.getByLabelText('Block-E/A-Gewichtung'), { target: { value: '9' } });
    fireEvent.blur(screen.getByLabelText('Block-E/A-Gewichtung'));
    expect(screen.getByLabelText('Block-E/A-Gewichtung')).toHaveValue('10');
    fireEvent.change(screen.getByLabelText('Block-E/A-Gewichtung'), { target: { value: '1001' } });
    fireEvent.blur(screen.getByLabelText('Block-E/A-Gewichtung'));
    expect(screen.getByLabelText('Block-E/A-Gewichtung')).toHaveValue('1000');
    fireEvent.change(screen.getByLabelText('Block-E/A-Gewichtung'), { target: { value: '' } });
    fireEvent.blur(screen.getByLabelText('Block-E/A-Gewichtung'));
    expect(await screen.findByText('Eine E/A-Gewichtung ist erforderlich.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Ressourcenkonfiguration aktualisieren' }));
    expect(mocks.build).not.toHaveBeenCalled();
});

it('retains installation guards for build, startup, databases and mounts', () => {
    server.attributes.container.installed = 0;
    render(
        <>
            <ServerBuildTab />
            <ServerStartupTab />
            <ServerDatabaseTab />
            <ServerMountsTab />
        </>
    );
    expect(
        screen.getAllByText('Der aktuelle Installationsstatus erlaubt keinen Zugriff auf diese Ressource.')
    ).toHaveLength(4);
    expect(screen.queryByRole('button', { name: 'Änderungen speichern' })).not.toBeInTheDocument();
});

it('preserves startup commands, image names and operator-defined environment content', async () => {
    render(<ServerStartupTab />);
    expect(screen.getByText('English description')).toBeInTheDocument();
    expect(screen.getByText('required|string')).toBeInTheDocument();
    expect(document.getElementById('environment_ENGLISH_VALUE')).toHaveValue('English value');
    expect(screen.getByLabelText('Startbefehl')).toHaveValue('java {{SERVER_MEMORY}}');
    fireEvent.change(screen.getByLabelText('Benutzerdefiniertes Docker-Image'), {
        target: { value: 'registry.test/English:v2' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Änderungen speichern' }));
    await waitFor(() =>
        expect(mocks.startup).toHaveBeenCalledWith({
            path: { server_admin_identifier: '9' },
            body: {
                startup: 'java {{SERVER_MEMORY}}',
                egg_id: 1,
                docker_image: 'registry.test/English:v2',
                skip_scripts: false,
                environment: { ENGLISH_VALUE: 'English value' },
                ignore_tags: false,
            },
        })
    );
});

it('requires the exact server name, resets confirmation, and retains the separate forced-delete request', async () => {
    const user = userEvent.setup();

    render(<ServerDeleteTab />);
    await user.click(screen.getByRole('button', { name: 'Diesen Server regulär löschen' }));
    let dialog = await screen.findByRole('dialog', { name: 'Löschen des Servers bestätigen' });

    await user.type(within(dialog).getByLabelText('Servernamen bestätigen'), 'English');
    await user.click(within(dialog).getByRole('button', { name: 'Server löschen' }));
    expect(mocks.remove).not.toHaveBeenCalled();
    await user.click(within(dialog).getByRole('button', { name: 'Abbrechen' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    await user.click(screen.getByRole('button', { name: 'Löschen dieses Servers erzwingen' }));
    dialog = await screen.findByRole('dialog', { name: 'Löschen des Servers erzwingen' });
    expect(within(dialog).getByLabelText('Servernamen bestätigen')).toHaveValue('');
    expect(within(dialog).getByText(/Dateien auf dem Daemon zurückbleiben/)).toBeInTheDocument();
    await user.type(within(dialog).getByLabelText('Servernamen bestätigen'), 'English server');
    await user.click(within(dialog).getByRole('button', { name: 'Löschen des Servers erzwingen' }));
    await waitFor(() =>
        expect(mocks.force).toHaveBeenCalledWith({
            path: { server_admin_identifier: '9' },
            meta: { name: 'English server' },
        })
    );
    expect(mocks.remove).not.toHaveBeenCalled();
    expect(mocks.navigate).toHaveBeenCalledWith({ to: '/panel/servers' });
});

it('retains reinstall/transfer/suspension guards while presenting the German management actions', () => {
    server.attributes.container.skip_scripts = true;
    progress = {};
    render(<ServerManageTab />);
    expect(screen.getByRole('button', { name: 'Server neu installieren' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Server übertragen' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Server sperren' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Installationsstatus umschalten' })).toBeEnabled();
    expect(mocks.reinstall).not.toHaveBeenCalled();
});

it('requires explicit confirmation for suspension and retains its boolean request value', async () => {
    const user = userEvent.setup();

    render(<ServerManageTab />);
    await user.click(screen.getByRole('button', { name: 'Server sperren' }));
    const dialog = await screen.findByRole('dialog', { name: 'Server sperren' });

    expect(mocks.suspend).not.toHaveBeenCalled();
    await user.click(within(dialog).getByRole('button', { name: 'Sperren' }));
    expect(mocks.suspend).toHaveBeenCalledWith(
        { path: { server_admin_identifier: '9' }, body: { suspended: true } },
        expect.any(Object)
    );
});

it('preserves database connection values, secret, and the unlimited limit display', async () => {
    const user = userEvent.setup();

    render(<ServerDatabaseActions serverId={9} database={database} />);
    await user.click(screen.getByRole('button', { name: 'Verbindungsdaten von s9_English anzeigen' }));
    const dialog = await screen.findByRole('dialog', { name: 'Datenbank-Verbindungsdaten' });

    expect(within(dialog).getByDisplayValue('db.example.test:3306')).toBeInTheDocument();
    expect(within(dialog).getByDisplayValue('Unbegrenzt')).toBeInTheDocument();
    expect(within(dialog).getByDisplayValue('u9_English')).toBeInTheDocument();
    const secret = within(dialog).getByDisplayValue('English secret');

    expect(secret).toHaveAttribute('type', 'password');
    await user.click(within(dialog).getByRole('button', { name: 'Passwort anzeigen' }));
    expect(secret).toHaveAttribute('type', 'text');
    expect(within(dialog).getByRole('button', { name: 'Passwort ausblenden' })).toHaveAttribute('aria-pressed', 'true');
    expect(within(dialog).getByRole('button', { name: 'Passwort kopieren' })).toBeEnabled();
    await user.click(within(dialog).getByRole('button', { name: 'Passwort ausblenden' }));
    expect(secret).toHaveAttribute('type', 'password');
    await user.click(within(dialog).getByRole('button', { name: 'Passwort neu erzeugen' }));
    expect(mocks.rotate).toHaveBeenCalledWith({ path: { server_admin_identifier: '9', database_id: '5' } });
});

it('retains database deletion name validation and its original short-name option', async () => {
    const user = userEvent.setup();

    render(<ServerDatabaseActions serverId={9} database={database} />);
    await user.click(screen.getByRole('button', { name: 's9_English löschen' }));
    const dialog = await screen.findByRole('dialog', { name: 'Löschen der Datenbank bestätigen' });

    await user.type(within(dialog).getByLabelText('Datenbanknamen bestätigen'), 'wrong');
    await user.click(within(dialog).getByRole('button', { name: 'Datenbank löschen' }));
    expect(mocks.removeDatabase).not.toHaveBeenCalled();
    await user.clear(within(dialog).getByLabelText('Datenbanknamen bestätigen'));
    await user.type(within(dialog).getByLabelText('Datenbanknamen bestätigen'), 'English');
    await user.click(within(dialog).getByRole('button', { name: 'Datenbank löschen' }));
    await waitFor(() =>
        expect(mocks.removeDatabase).toHaveBeenCalledWith({
            path: { server_admin_identifier: '9', database_id: '5' },
            meta: { name: 's9_English' },
        })
    );
});

it('creates a database with the original wildcard and null connection-limit semantics', async () => {
    const user = userEvent.setup();

    render(<CreateServerDatabaseButton serverId={9} />);
    await user.click(screen.getByRole('button', { name: 'Neue Datenbank' }));
    const dialog = await screen.findByRole('dialog', { name: 'Neue Datenbank erstellen' });

    await user.type(within(dialog).getByLabelText('Datenbankname'), 'English_new');
    await user.selectOptions(within(dialog).getByLabelText('Datenbank-Host'), '2');
    await user.click(within(dialog).getByRole('button', { name: 'Datenbank erstellen' }));
    await waitFor(() =>
        expect(mocks.database).toHaveBeenCalledWith({
            path: { server_admin_identifier: '9' },
            body: {
                database: 'English_new',
                remote: '%',
                database_host_id: 2,
                max_connections: null,
            },
        })
    );
});

it('presents the zero database-limit branch without offering creation', () => {
    server.attributes.feature_limits.databases = 0;
    render(<ServerDatabaseTab />);
    expect(screen.getByText(/Das Datenbanklimit dieses Servers beträgt 0/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Neue Datenbank' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ressourceneinstellungen' })).toHaveAttribute(
        'href',
        '/panel/servers/9/build'
    );
});

it('keeps mount paths and IDs unchanged and updates memoized action text on language changes', async () => {
    render(<ServerMountsTab />);
    expect(screen.getByText('/English/source')).toBeInTheDocument();
    expect(screen.getByText('/English/target')).toBeInTheDocument();
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('button', { name: 'Unmount' })).toBeInTheDocument();
    await act(() => i18n.changeLanguage('de'));
    fireEvent.click(screen.getByRole('button', { name: 'Aushängen' }));
    expect(mocks.detach).toHaveBeenCalledWith(
        { path: { server_admin_identifier: '9', mount_id: 2 }, meta: { name: 'English mount' } },
        expect.any(Object)
    );
    expect(mocks.attach).not.toHaveBeenCalled();
});

it('creates a server with unchanged command, booleans, zero limits and operator content', async () => {
    const user = userEvent.setup();

    render(<CreateServerForm />);
    await user.type(screen.getByLabelText('Servername'), 'English created');
    await user.type(screen.getByLabelText('Serverbeschreibung'), 'English description');
    await user.selectOptions(screen.getByLabelText('Serverbesitzer'), '4');
    await user.selectOptions(screen.getByLabelText('Node'), '3');
    await user.selectOptions(screen.getByLabelText('Standardzuweisung'), '12');
    await user.selectOptions(screen.getByLabelText('Egg'), '1');
    await waitFor(() => expect(screen.getByLabelText('Startbefehl')).toHaveValue('java {{SERVER_MEMORY}}'));
    await user.click(screen.getByRole('button', { name: 'Server erstellen' }));
    await waitFor(() =>
        expect(mocks.create).toHaveBeenCalledWith({
            body: {
                name: 'English created',
                description: 'English description',
                owner_id: 4,
                start_on_completion: true,
                egg_id: 1,
                skip_scripts: false,
                docker_image: 'English:default',
                startup: 'java {{SERVER_MEMORY}}',
                environment: { ENGLISH_VALUE: 'English default' },
                oom_disabled: false,
                cpu: 0,
                threads: null,
                memory: 0,
                swap: 0,
                disk: 0,
                io: 500,
                database_limit: 0,
                allocation_limit: 0,
                backup_limit: 0,
                primary_allocation_id: 12,
                secondary_allocations_ids: [],
                ignore_tags: false,
                extensions: {},
            },
        })
    );
});

it('keeps transfer tag checking enabled until the operator explicitly requests the German override', async () => {
    const user = userEvent.setup();

    mocks.transfer.mockRejectedValueOnce(
        new AxiosError('Unprocessable', '422', undefined, undefined, {
            status: 422,
            statusText: 'Unprocessable Content',
            headers: {},
            config: { headers: new AxiosHeaders() },
            data: {
                errors: [
                    {
                        detail: 'English target akzeptiert dieses Egg nicht.',
                        meta: { source_field: 'node_id', rule: 'node_accepts_egg' },
                    },
                ],
            },
        })
    );
    render(<TransferServerModal server={server as ServerQueries.AdminServer} open onClose={vi.fn()} />);
    expect(screen.queryByRole('option', { name: 'English source' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Übertragung bestätigen' }));
    expect(mocks.error).toHaveBeenCalled();
    expect(mocks.transfer).not.toHaveBeenCalled();
    await user.selectOptions(screen.getByLabelText('Node'), '6');
    await user.selectOptions(screen.getByLabelText('Primäre Zuweisung'), '12');
    await user.click(screen.getByRole('button', { name: 'Übertragung bestätigen' }));
    await screen.findByRole('button', { name: 'Trotzdem übertragen' });
    expect(mocks.transfer).toHaveBeenCalledTimes(1);
    await user.click(screen.getByRole('button', { name: 'Trotzdem übertragen' }));
    await waitFor(() => expect(mocks.transfer).toHaveBeenCalledTimes(2));
    expect(mocks.transfer.mock.calls.map(([input]) => input.body)).toEqual([
        { node_id: 6, allocation_id: 12, allocation_additional: [], ignore_tags: false },
        { node_id: 6, allocation_id: 12, allocation_additional: [], ignore_tags: true },
    ]);
});
