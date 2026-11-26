/** @vitest-environment jsdom */
import type { ComponentProps, ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { getCoreRowModel, useReactTable, type ColumnDef } from '@tanstack/react-table';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import type * as MountQueries from '@/api/admin/mounts/queries';
import type * as KeyQueries from '@/api/admin/api-keys/queries';
import type { AdminVersion } from '@/api/admin/version/queries';
import type { SelectProps } from '@/components/ui/Select';
import CreateMountForm from '@/components/admin/mounts/CreateMountForm';
import MountDetailContainer from '@/components/admin/mounts/MountDetailContainer';
import AttachEggsModal from '@/components/admin/mounts/AttachEggsModal';
import AttachNodesModal from '@/components/admin/mounts/AttachNodesModal';
import { validateMountName } from '@/components/admin/mounts/mountForm';
import CreateApiKeyButton from '@/components/admin/api/CreateApiKeyButton';
import { apiKeyColumns } from '@/components/admin/api/ApiKeyTable';
import OverviewContainer from '@/components/admin/overview/OverviewContainer';
import OverviewVersionCard from '@/components/admin/overview/OverviewVersionCard';
import DataTable from '@/components/elements/table/DataTable';
import { useLocaleText } from '@/lib/localeText';

const mocks = vi.hoisted(() => ({
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
    eggs: vi.fn(),
    nodes: vi.fn(),
    detachEgg: vi.fn(),
    detachNode: vi.fn(),
    navigate: vi.fn(),
    key: vi.fn(),
    deleteKey: vi.fn(),
}));
const mount = {
    object: 'mount',
    attributes: {
        id: 9,
        uuid: 'English-UUID',
        name: 'English mount',
        description: 'English description',
        source: '/srv/English',
        target: '/home/container/English',
        read_only: true,
        user_mountable: false,
        relationships: {
            eggs: { data: [{ object: 'egg', attributes: { id: 1, name: 'English attached egg' } }] },
            nodes: {
                data: [
                    { object: 'node', attributes: { id: 3, name: 'English attached node', fqdn: 'node.example.test' } },
                ],
            },
        },
    },
} as MountQueries.AdminMountWithRelations;
let availableEggs = [
    { attributes: { id: 1, name: 'English attached egg' } },
    { attributes: { id: 2, name: 'English new egg' } },
];
let availableNodes = [
    { id: 3, name: 'English attached node' },
    { id: 4, name: 'English new node' },
];
const version: AdminVersion = {
    current: 'English-canary',
    latest: '2.0.0-beta.2',
    is_latest: false,
    daemon: '2.0.0',
    discord: 'https://discord.example.test',
    donations: 'https://donate.example.test',
};
const key = {
    object: 'api_key',
    attributes: {
        identifier: 'English-ID',
        memo: 'English integration',
        r_servers: 3,
        r_nodes: 1,
        r_users: 0,
        r_allocations: 0,
        r_locations: 0,
        r_eggs: 0,
        r_database_hosts: 0,
        r_server_databases: 0,
        created_by: { id: 3, username: 'English user', email: 'English@example.test' },
        last_used_at: null,
        created_at: '2026-10-12T00:00:00Z',
    },
} as KeyQueries.AdminApiKey;

vi.mock('@/api/admin/mounts/queries', async (original) => ({
    ...(await original<typeof MountQueries>()),
    useAdminMount: () => ({ data: mount }),
    useCreateAdminMount: () => ({ mutateAsync: mocks.create }),
    useUpdateAdminMount: () => ({ mutateAsync: mocks.update }),
    useDeleteAdminMount: () => ({ mutateAsync: mocks.remove }),
    useAttachAdminMountEggs: () => ({ mutateAsync: mocks.eggs, isPending: false }),
    useAttachAdminMountNodes: () => ({ mutateAsync: mocks.nodes, isPending: false }),
    useDetachAdminMountEgg: () => ({ mutate: mocks.detachEgg }),
    useDetachAdminMountNode: () => ({ mutate: mocks.detachNode }),
}));
vi.mock('@/api/admin/api-keys/queries', async (original) => ({
    ...(await original<typeof KeyQueries>()),
    useCreateAdminApiKey: () => ({ mutateAsync: mocks.key }),
    useDeleteAdminApiKey: () => ({ mutate: mocks.deleteKey, isPending: false }),
}));
vi.mock('@/api/admin/eggs/queries', () => ({ useAdminEggs: () => ({ data: { data: availableEggs } }) }));
vi.mock('@/api/admin/nodes/queries', () => ({
    useAdminNodesGroupedByLocation: () => ({
        data: [{ location: { attributes: { short: 'English location' } }, nodes: availableNodes }],
    }),
}));
vi.mock('@/api/admin/version/queries', () => ({ useAdminVersion: () => ({ data: version }) }));
vi.mock('@/router/routeTree', () => ({ mountDetailRoute: { useLoaderData: () => mount } }));
vi.mock('@/extensions/forms', () => ({
    initialExtensionValues: () => ({}),
    useExtensionPayload: () => ({ withExtensionPayload: (value: MountQueries.MountValues) => value }),
}));
vi.mock('@/components/admin/extensions/ExtensionFormFields', () => ({ default: () => null }));
vi.mock('@/extensions/Slot', () => ({ default: () => null }));
vi.mock('@/components/admin/AdminContentBlock', () => ({
    default: ({ children, heading }: { children: ReactNode; heading: string }) => (
        <main>
            <h1>{heading}</h1>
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
// Real form state/validation/request builders; native selects make option picking deterministic.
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
    mocks.create.mockResolvedValue(mount);
    mocks.update.mockResolvedValue(mount);
    mocks.eggs.mockResolvedValue(mount);
    mocks.nodes.mockResolvedValue(mount);
    mocks.key.mockResolvedValue({ ...key, meta: { secret_token: 'English_secret_TOKEN' } });
    availableEggs = [
        { attributes: { id: 1, name: 'English attached egg' } },
        { attributes: { id: 2, name: 'English new egg' } },
    ];
    availableNodes = [
        { id: 3, name: 'English attached node' },
        { id: 4, name: 'English new node' },
    ];
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

it('retains mount-name validation boundaries in German and English', async () => {
    expect(validateMountName('x')).toBe('Ein Name muss mindestens 2 Zeichen lang sein.');
    expect(validateMountName('xx')).toBeUndefined();
    expect(validateMountName('x'.repeat(64))).toBeUndefined();
    expect(validateMountName('x'.repeat(65))).toBe('Ein Name darf höchstens 64 Zeichen lang sein.');
    await i18n.changeLanguage('en');
    expect(validateMountName('')).toBe('A name must be at least 2 characters.');
});

it('creates mounts without translating paths/content or changing access flags', async () => {
    const user = userEvent.setup();

    render(<CreateMountForm />);
    await user.type(screen.getByLabelText('Name'), 'English mount');
    await user.type(screen.getByLabelText('Beschreibung'), 'English description');
    await user.type(screen.getByLabelText('Quelle'), '/srv/English');
    await user.type(screen.getByLabelText('Ziel'), '/home/container/English');
    await user.click(screen.getByRole('switch', { name: 'Schreibgeschützt' }));
    await user.click(screen.getByRole('button', { name: 'Mount erstellen' }));
    await waitFor(() =>
        expect(mocks.create).toHaveBeenCalledWith({
            body: {
                name: 'English mount',
                description: 'English description',
                source: '/srv/English',
                target: '/home/container/English',
                read_only: true,
                user_mountable: false,
                extensions: {},
            },
        })
    );
    expect(mocks.navigate).toHaveBeenCalledWith({ to: '/panel/mounts/$id', params: { id: 9 } });
});

it('preserves mount edits and existing access values during a live language change', async () => {
    render(<MountDetailContainer />);
    fireEvent.change(screen.getByLabelText('Beschreibung'), { target: { value: 'English changed' } });
    expect(screen.getByRole('switch', { name: 'Schreibgeschützt' })).toBeChecked();
    expect(screen.getByRole('switch', { name: 'Durch Benutzer einbindbar' })).not.toBeChecked();
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Description')).toHaveValue('English changed');
    expect(screen.getByLabelText('Source')).toHaveValue('/srv/English');
    await act(() => i18n.changeLanguage('de'));
    fireEvent.click(screen.getByRole('button', { name: 'Änderungen speichern' }));
    await waitFor(() =>
        expect(mocks.update).toHaveBeenCalledWith({
            path: { mount_id: 9 },
            body: {
                name: 'English mount',
                description: 'English changed',
                source: '/srv/English',
                target: '/home/container/English',
                read_only: true,
                user_mountable: false,
                extensions: {},
            },
        })
    );
});

it('requires explicit confirmation before detaching either an egg or a node', async () => {
    const user = userEvent.setup();

    render(<MountDetailContainer />);
    await user.click(screen.getByRole('button', { name: 'Zuordnung von English attached egg entfernen' }));
    let dialog = await screen.findByRole('dialog', { name: 'Egg-Zuordnung entfernen' });

    expect(mocks.detachEgg).not.toHaveBeenCalled();
    expect(within(dialog).getByText(/Servern mit diesem Egg/)).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Egg-Zuordnung entfernen' }));
    expect(mocks.detachEgg).toHaveBeenCalledWith({
        path: { mount_id: 9, egg_id: 1 },
        meta: { name: 'English attached egg' },
    });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    await user.click(screen.getByRole('button', { name: 'Zuordnung von English attached node entfernen' }));
    dialog = await screen.findByRole('dialog', { name: 'Node-Zuordnung entfernen' });
    expect(mocks.detachNode).not.toHaveBeenCalled();
    await user.click(within(dialog).getByRole('button', { name: 'Node-Zuordnung entfernen' }));
    expect(mocks.detachNode).toHaveBeenCalledWith({
        path: { mount_id: 9, node_id: 3 },
        meta: { name: 'English attached node' },
    });
});

it('retains exact-name mount deletion validation and clears a cancelled confirmation', async () => {
    const user = userEvent.setup();

    render(<MountDetailContainer />);
    await user.click(screen.getByRole('button', { name: 'Mount löschen' }));
    let dialog = await screen.findByRole('dialog', { name: 'Löschen des Mounts bestätigen' });

    await user.type(within(dialog).getByLabelText('Namen bestätigen'), 'English');
    await user.click(within(dialog).getByRole('button', { name: 'Mount löschen' }));
    expect(mocks.remove).not.toHaveBeenCalled();
    await user.click(within(dialog).getByRole('button', { name: 'Abbrechen' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    await user.click(screen.getByRole('button', { name: 'Mount löschen' }));
    dialog = await screen.findByRole('dialog', { name: 'Löschen des Mounts bestätigen' });
    expect(within(dialog).getByLabelText('Namen bestätigen')).toHaveValue('');
    await user.type(within(dialog).getByLabelText('Namen bestätigen'), 'English mount');
    await user.click(within(dialog).getByRole('button', { name: 'Mount löschen' }));
    await waitFor(() =>
        expect(mocks.remove).toHaveBeenCalledWith({ path: { mount_id: 9 }, meta: { name: 'English mount' } })
    );
});

it('excludes already attached eggs, requires a selection and preserves numeric IDs', async () => {
    const user = userEvent.setup();
    const attached = vi.fn();

    render(<AttachEggsModal mount={mount} open onClose={vi.fn()} onAttached={attached} />);
    expect(screen.queryByRole('option', { name: 'English attached egg' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Eggs zuordnen' })).toBeDisabled();
    await user.selectOptions(screen.getByRole('listbox'), '2');
    await user.click(screen.getByRole('button', { name: 'Eggs zuordnen' }));
    await waitFor(() =>
        expect(mocks.eggs).toHaveBeenCalledWith({
            path: { mount_id: 9 },
            body: { eggs: [2] },
            query: { include: 'eggs,nodes,servers' },
        })
    );
    expect(attached).toHaveBeenCalledOnce();
});

it('excludes already attached nodes and keeps node identifiers and grouping unchanged', async () => {
    const user = userEvent.setup();

    render(<AttachNodesModal mount={mount} open onClose={vi.fn()} onAttached={vi.fn()} />);
    expect(screen.queryByRole('option', { name: 'English attached node' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Nodes zuordnen' })).toBeDisabled();
    await user.selectOptions(screen.getByRole('listbox'), '4');
    await user.click(screen.getByRole('button', { name: 'Nodes zuordnen' }));
    await waitFor(() =>
        expect(mocks.nodes).toHaveBeenCalledWith({
            path: { mount_id: 9 },
            body: { nodes: [4] },
            query: { include: 'eggs,nodes,servers' },
        })
    );
});

it('distinguishes no eggs/nodes from all resources already attached', () => {
    availableEggs = [];
    availableNodes = [];
    const view = render(<AttachEggsModal mount={mount} open onClose={vi.fn()} onAttached={vi.fn()} />);

    expect(screen.getByText('Noch keine Eggs')).toBeInTheDocument();
    availableEggs = [{ attributes: { id: 1, name: 'English attached egg' } }];
    view.rerender(<AttachEggsModal mount={mount} open onClose={vi.fn()} onAttached={vi.fn()} />);
    expect(screen.getByText('Alle Eggs zugeordnet')).toBeInTheDocument();
    view.unmount();
    const nodes = render(<AttachNodesModal mount={mount} open onClose={vi.fn()} onAttached={vi.fn()} />);

    expect(screen.getByText('Noch keine Nodes')).toBeInTheDocument();
    availableNodes = [{ id: 3, name: 'English attached node' }];
    nodes.rerender(<AttachNodesModal mount={mount} open onClose={vi.fn()} onAttached={vi.fn()} />);
    expect(screen.getByText('Alle Nodes zugeordnet')).toBeInTheDocument();
});

it('preserves admin API permission masks, memo and one-time secret across German/English', async () => {
    const user = userEvent.setup();

    render(<CreateApiKeyButton />);
    await user.click(screen.getByRole('button', { name: 'Neuer API-Schlüssel' }));
    await user.type(screen.getByLabelText('Beschreibung'), 'English integration');
    await user.selectOptions(screen.getByLabelText('Server'), '3');
    await user.selectOptions(screen.getByLabelText('Nodes'), '1');
    expect(screen.getByLabelText('Benutzer')).toHaveValue('0');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Description')).toHaveValue('English integration');
    expect(screen.getByLabelText('Servers')).toHaveValue('3');
    await act(() => i18n.changeLanguage('de'));
    await user.click(screen.getByRole('button', { name: 'Schlüssel erstellen' }));
    await waitFor(() =>
        expect(mocks.key).toHaveBeenCalledWith({
            body: {
                memo: 'English integration',
                r_servers: 3,
                r_nodes: 1,
                r_allocations: 0,
                r_users: 0,
                r_locations: 0,
                r_eggs: 0,
                r_database_hosts: 0,
                r_server_databases: 0,
            },
        })
    );
    const dialog = await screen.findByRole('dialog', { name: 'Dein neuer API-Schlüssel' });

    expect(within(dialog).getByText('English_secret_TOKEN')).toBeInTheDocument();
    expect(within(dialog).getByText(/wird nicht erneut angezeigt/)).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Schließen' }));
    await waitFor(() => expect(screen.queryByText('English_secret_TOKEN')).not.toBeInTheDocument());
});

it('retains the API description length limit with a German validation message', async () => {
    const user = userEvent.setup();

    render(<CreateApiKeyButton />);
    await user.click(screen.getByRole('button', { name: 'Neuer API-Schlüssel' }));
    fireEvent.change(screen.getByLabelText('Beschreibung'), { target: { value: 'x'.repeat(501) } });
    expect(await screen.findByText('Die Beschreibung darf höchstens 500 Zeichen lang sein.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Schlüssel erstellen' }));
    expect(mocks.key).not.toHaveBeenCalled();
});

const keys = [key];

function KeyTable() {
    useLocaleText();
    const table = useReactTable({
        data: keys,
        columns: apiKeyColumns as ColumnDef<KeyQueries.AdminApiKey>[],
        getCoreRowModel: getCoreRowModel(),
    });

    return <DataTable table={table} emptyState={null} />;
}

it('localizes API table dates/fallbacks while retaining identifier-based delete confirmation', async () => {
    const user = userEvent.setup();

    render(<KeyTable />);
    expect(screen.getByText('English integration')).toBeInTheDocument();
    expect(screen.getByText('2 erteilt')).toBeInTheDocument();
    expect(screen.getByText('Nie')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'English user' })).toBeInTheDocument();
    expect(screen.getByText('12. Okt. 2026')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'English-ID löschen' }));
    const dialog = await screen.findByRole('dialog', { name: 'Löschen des Schlüssels bestätigen' });

    expect(mocks.deleteKey).not.toHaveBeenCalled();
    expect(within(dialog).getByText('English-ID')).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Schlüssel löschen' }));
    expect(mocks.deleteKey).toHaveBeenCalledWith({ path: { identifier: 'English-ID' } }, expect.any(Object));
});

it('preserves overview navigation/version targets and changes text live', async () => {
    render(<OverviewContainer />);
    expect(screen.getByRole('alert')).toHaveTextContent('Ein Panel-Update ist verfügbar.');
    expect(screen.getByText('English-canary')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '2.0.0-beta.2' })).toHaveAttribute(
        'href',
        'https://github.com/pterodactyl/panel/releases/v2.0.0-beta.2'
    );
    expect(screen.getByRole('link', { name: 'Update-Anleitung' })).toHaveAttribute(
        'href',
        'https://pterodactyl.io/docs/v2/panel/updating'
    );
    expect(screen.getByRole('link', { name: /Server Spielserver/ })).toHaveAttribute('href', '/panel/servers');
    expect(screen.getByRole('link', { name: 'Hilfe erhalten' })).toHaveAttribute('href', version.discord);
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('alert')).toHaveTextContent('A panel update is available.');
    expect(screen.getByRole('link', { name: /Servers Provision/ })).toHaveAttribute('href', '/panel/servers');
});

it('preserves the up-to-date version branch without presenting an update link', () => {
    render(<OverviewVersionCard version={{ ...version, is_latest: true }} />);
    expect(screen.getByRole('alert')).toHaveTextContent('Dein Panel ist auf dem neuesten Stand.');
    expect(screen.getByRole('alert')).toHaveTextContent('Du verwendest Version English-canary.');
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
});
