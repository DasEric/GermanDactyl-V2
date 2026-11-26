/** @vitest-environment jsdom */
import type { ComponentProps } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import type * as NodeQueries from '@/api/admin/nodes/queries';
import { Form, useAppForm } from '@/components/form';
import NodeFormFields from '@/components/admin/nodes/NodeFormFields';
import NodeAllocationTab from '@/components/admin/nodes/NodeAllocationTab';
import NodeConfigurationTab from '@/components/admin/nodes/NodeConfigurationTab';
import { NodeStatusBadge } from '@/components/admin/nodes/NodeStatusBadge';
import {
    newNodeFormValues,
    nodeValuesFromForm,
    nodeNumberValidators,
    validateNodeName,
} from '@/components/admin/nodes/nodeForm';
import { toYaml } from '@/components/admin/nodes/nodeConfigurationYaml';

const mocks = vi.hoisted(() => ({
    alias: vi.fn(),
    create: vi.fn(async () => {}),
    remove: vi.fn(),
    bulk: vi.fn(),
    block: vi.fn(),
    token: vi.fn(),
    navigate: vi.fn(),
}));

const config = {
    uuid: 'English-UUID',
    token_id: 'English-ID',
    token: 'English-secret',
    remote: 'https://panel.example.test',
    api: { port: 8080, ssl: { enabled: true } },
};
const allocation = (id: number, assigned: boolean): NodeQueries.AdminAllocation => ({
    object: 'allocation',
    attributes: {
        id,
        ip: '10.0.0.1',
        port: 25564 + id,
        alias: null,
        notes: null,
        assigned,
        server_id: assigned ? 8 : null,
        server_name: assigned ? 'English server' : null,
    },
});

vi.mock('@/api/admin/nodes/queries', async (original) => ({
    ...(await original<typeof NodeQueries>()),
    useAdminNodeAllocations: () => ({
        data: {
            object: 'list',
            data: [allocation(1, false), allocation(2, true)],
            meta: { pagination: { total: 2, count: 2, per_page: 50, current_page: 1, total_pages: 1 } },
        },
        error: null,
        isFetching: false,
        refetch: vi.fn(),
    }),
    useUpdateAdminNodeAllocationAlias: () => ({ mutate: mocks.alias }),
    useCreateAdminNodeAllocations: () => ({ mutateAsync: mocks.create }),
    useDeleteAdminNodeAllocation: () => ({ mutate: mocks.remove }),
    useBulkDeleteAdminNodeAllocations: () => ({ mutate: mocks.bulk }),
    useDeleteAdminNodeIpBlockAllocations: () => ({ mutate: mocks.block }),
    useAdminNodeConfiguration: () => ({ data: config, error: null, isFetching: false }),
    useGenerateAdminNodeDeployToken: () => ({ mutate: mocks.token, isPending: false }),
}));
vi.mock('@/api/admin/locations/queries', () => ({
    useAllAdminLocations: () => ({ data: [{ attributes: { id: 3, short: 'English location' } }] }),
}));
vi.mock('@/components/admin/nodes/useNodeDetail', () => ({
    useNodeDetail: () => ({ node: { attributes: { id: 7 } } }),
}));
vi.mock('@/router/search', () => ({ usePageSearch: () => 1, getPageSearch: (page: number) => ({ page }) }));
vi.mock('@tanstack/react-router', () => ({
    useNavigate: () => mocks.navigate,
    Link: ({ to, params: _params, ...props }: ComponentProps<'a'> & { to: string; params?: { id: number } }) => (
        <a href={to} {...props} />
    ),
}));

beforeEach(async () => {
    vi.clearAllMocks();
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

it('preserves node values and flags while switching the real form language', async () => {
    const submit = vi.fn();
    const values = {
        ...newNodeFormValues(),
        name: 'English node',
        description: 'English description',
        locationId: 3,
        fqdn: 'node.example.test',
        behindProxy: true,
    };

    function Probe() {
        const form = useAppForm({
            defaultValues: values,
            onSubmit: ({ value }) => {
                submit(nodeValuesFromForm(value));
            },
        });

        return (
            <Form form={form}>
                <NodeFormFields form={form} requiresSslScheme />
                <button type='submit'>Submit fixture</button>
            </Form>
        );
    }

    render(<Probe />);
    expect(screen.getByRole('switch', { name: 'Hinter einem Proxy' })).toBeChecked();
    expect(screen.getByRole('switch', { name: 'Wartungsmodus' })).not.toBeChecked();
    expect(screen.getByLabelText('Kommunikation über SSL')).toHaveValue('SSL-Verbindung verwenden (https)');
    fireEvent.change(screen.getByLabelText('Beschreibung'), { target: { value: 'English edited' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Description')).toHaveValue('English edited');
    expect(screen.getByLabelText('FQDN')).toHaveValue('node.example.test');
    expect(screen.getByRole('switch', { name: 'Behind Proxy' })).toBeChecked();
    expect(submit).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Submit fixture' }));
    await waitFor(() => expect(submit).toHaveBeenCalledWith({ ...values, description: 'English edited' }));
});

it('retains node number limits and accepts the original overallocation sentinel', async () => {
    expect(validateNodeName('')).toBe('Ein Name ist erforderlich.');
    expect(validateNodeName('x'.repeat(100))).toBeUndefined();
    expect(validateNodeName('x'.repeat(101))).toContain('höchstens 100');
    expect(nodeNumberValidators.memory.onChange({ value: null })).toBe('Ein Arbeitsspeicherlimit ist erforderlich.');
    expect(nodeNumberValidators.memory.onChange({ value: 0 })).toBe('Ein Arbeitsspeicherlimit ist erforderlich.');
    expect(nodeNumberValidators.memory.onChange({ value: 1 })).toBeUndefined();
    expect(nodeNumberValidators.memoryOverallocate.onChange({ value: -1 })).toBeUndefined();
    expect(nodeNumberValidators.diskOverallocate.onChange({ value: -1 })).toBeUndefined();
    expect(nodeNumberValidators.daemonListen.onChange({ value: null })).toBe('Ein Daemon-Port ist erforderlich.');
    await i18n.changeLanguage('en');
    expect(nodeNumberValidators.memory.onChange({ value: null })).toBe('A memory limit must be provided.');
    expect(validateNodeName('')).toBe('A name must be provided.');
});

it('preserves allocation alias drafts and selection on a language switch', async () => {
    render(<NodeAllocationTab />);
    fireEvent.change(screen.getByLabelText('Alias für 10.0.0.1:25565'), { target: { value: 'English alias' } });
    fireEvent.click(screen.getByRole('checkbox', { name: 'Alle unzugewiesenen Zuweisungen für 10.0.0.1 auswählen' }));
    expect(screen.getByRole('checkbox', { name: 'Zuweisung 10.0.0.1:25566 auswählen' })).toHaveAttribute(
        'aria-disabled',
        'true'
    );
    expect(screen.getByText('1 ausgewählt')).toBeVisible();
    await act(() => i18n.changeLanguage('en'));
    const input = screen.getByLabelText('Alias for 10.0.0.1:25565');

    expect(input).toHaveValue('English alias');
    expect(screen.getByText('1 selected')).toBeVisible();
    expect(mocks.alias).not.toHaveBeenCalled();
    fireEvent.blur(input);
    expect(mocks.alias).toHaveBeenCalledWith(
        { path: { node_id: 7, allocation_id: 1 }, body: { alias: 'English alias' } },
        expect.any(Object)
    );
});

it('confirms deletion in German and excludes assigned allocations from bulk deletion', () => {
    render(<NodeAllocationTab />);
    expect(screen.queryByRole('button', { name: 'Zuweisung 10.0.0.1:25566 löschen' })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('checkbox', { name: 'Alle unzugewiesenen Zuweisungen für 10.0.0.1 auswählen' }));
    fireEvent.click(screen.getByRole('button', { name: 'Ausgewählte löschen' }));
    expect(screen.getByRole('dialog')).toHaveTextContent('die ausgewählte Zuweisung');
    expect(mocks.bulk).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Löschen' }));
    expect(mocks.bulk).toHaveBeenCalledWith({ path: { node_id: 7 }, body: { ids: [1] } }, expect.any(Object));
});

it('submits original IP, alias and port-range values through German allocation fields', async () => {
    render(<NodeAllocationTab />);
    fireEvent.change(screen.getByLabelText('IP-Adresse'), { target: { value: '192.0.2.4' } });
    fireEvent.change(screen.getByLabelText('IP-Alias'), { target: { value: 'English public alias' } });
    fireEvent.change(screen.getByLabelText('Ports'), { target: { value: '25565, 25570-25575' } });
    fireEvent.click(screen.getByRole('button', { name: 'Zuweisungen erstellen' }));
    await waitFor(() =>
        expect(mocks.create).toHaveBeenCalledWith({
            path: { node_id: 7 },
            body: { ip: ['192.0.2.4'], alias: 'English public alias', ports: ['25565', '25570-25575'] },
        })
    );
});

it('translates configuration help without altering YAML, tokens or generated Wings commands', async () => {
    mocks.token.mockImplementation((_input, options: { onSuccess: (token: NodeQueries.DeployToken) => void }) => {
        options.onSuccess({
            panel_url: 'https://panel.example.test',
            token: 'English-token',
            node: 7,
            allow_insecure: false,
        });
    });
    const { container } = render(<NodeConfigurationTab />);

    expect(container.querySelector('pre')?.textContent).toBe(toYaml(config));
    fireEvent.click(screen.getByRole('button', { name: 'Token erstellen' }));
    expect(mocks.token).toHaveBeenCalledWith({ path: { node_id: 7 } }, expect.any(Object));
    const command =
        'cd /etc/pterodactyl && sudo wings configure --panel-url https://panel.example.test --token English-token --node 7';

    expect(screen.getByRole('dialog')).toHaveTextContent(command);
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('dialog', { name: 'Auto-deploy command generated' })).toHaveTextContent(command);
    expect(container.querySelector('pre')?.textContent).toBe(toYaml(config));
    expect(mocks.token).toHaveBeenCalledOnce();
});

it('updates a checking status label without changing its technical title', async () => {
    render(<NodeStatusBadge status='checking' title='English diagnostic' />);
    expect(screen.getByRole('status')).toHaveTextContent('Wird geprüft');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('status')).toHaveTextContent('Checking');
    expect(screen.getByRole('status')).toHaveAttribute('title', 'English diagnostic');
});
