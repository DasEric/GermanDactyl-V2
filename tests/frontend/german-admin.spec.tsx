/** @vitest-environment jsdom */
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import { AxiosError, AxiosHeaders } from 'axios';
import { getCoreRowModel, useReactTable } from '@tanstack/react-table';
import DataTable from '@/components/elements/table/DataTable';
import { tagColumns } from '@/components/admin/tags/TagTable';
import { Form, useAppForm } from '@/components/form';
import UserFormFields from '@/components/admin/users/UserFormFields';
import {
    validateFirstName,
    validateLastName,
    validateUserEmail,
    validateUsername,
    validateUserPassword,
} from '@/components/admin/users/userForm';
import type { UserValues } from '@/api/admin/users/queries';
import type * as TagQueries from '@/api/admin/tags/queries';
import type * as NodeQueries from '@/api/admin/nodes/queries';
import DatabaseHostNodeSelect from '@/components/admin/databases/DatabaseHostNodeSelect';
import {
    databaseHostBodyFromFormValues,
    databaseHostValidators,
    newDatabaseHostFormValues,
} from '@/components/admin/databases/databaseHostForm';
import { tagCheckError, nodeRejectsEggMessage } from '@/components/admin/tags/helpers';
import TagFormDialog from '@/components/admin/tags/TagFormDialog';
import TagBadge from '@/components/admin/tags/TagBadge';
import { httpValidationErrors } from '@/api/http';

const mutations = vi.hoisted(() => ({
    create: vi.fn(async () => {}),
    update: vi.fn(async () => {}),
    remove: vi.fn(async () => {}),
}));

vi.mock('@/api/admin/tags/queries', async (original) => ({
    ...(await original<typeof TagQueries>()),
    useCreateAdminTag: () => ({ mutateAsync: mutations.create }),
    useUpdateAdminTag: () => ({ mutateAsync: mutations.update }),
    useDeleteAdminTag: () => ({ mutateAsync: mutations.remove }),
}));

vi.mock('@/api/admin/nodes/queries', async (original) => ({
    ...(await original<typeof NodeQueries>()),
    useAdminNodesGroupedByLocation: () => ({
        data: [
            {
                location: { attributes: { short: 'English location', long: 'English custom location' } },
                nodes: [{ id: 4, name: 'English node', fqdn: 'english.example.test' }],
            },
        ],
    }),
}));

beforeEach(async () => {
    mutations.create.mockClear();
    mutations.update.mockClear();
    mutations.remove.mockClear();
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

function TagTableProbe({ predefined = false }: { predefined?: boolean }) {
    const tag: TagQueries.AdminTag = {
        object: 'tag',
        attributes: {
            id: 71,
            name: 'English tag',
            slug: 'english-tag',
            color: null,
            is_predefined: predefined,
            legacy_nest_id: null,
            eggs_count: 1,
            nodes_count: 2,
            created_at: '2026-09-01T00:00:00Z',
            updated_at: '2026-09-01T00:00:00Z',
        },
    };
    const table = useReactTable({ data: [tag], columns: tagColumns, getCoreRowModel: getCoreRowModel() });

    return <DataTable table={table} emptyState='Empty fixture' />;
}

it('keeps built-in tags read-only with German labels', () => {
    render(<TagTableProbe predefined />);
    expect(screen.getByText('Integriert')).toBeVisible();
    expect(screen.getByText('English tag')).toBeVisible();
    expect(screen.getByText('english-tag')).toBeVisible();
    expect(screen.queryByRole('button', { name: 'English tag bearbeiten' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'English tag löschen' })).not.toBeInTheDocument();
    expect(mutations.remove).not.toHaveBeenCalled();
});

it('requires explicit German confirmation before deleting the original tag identifier', async () => {
    render(<TagTableProbe />);
    fireEvent.click(screen.getByRole('button', { name: 'English tag löschen' }));
    expect(screen.getByRole('dialog')).toHaveTextContent('1 Egg und 2 Nodes');
    expect(mutations.remove).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Tag löschen' }));
    await waitFor(() =>
        expect(mutations.remove).toHaveBeenCalledWith({ path: { tag_id: 71 }, meta: { name: 'English tag' } })
    );
});

it('preserves administrator status, password and identity values when switching form language', async () => {
    const submit = vi.fn();
    const defaults: UserValues = {
        email: 'English@example.test',
        username: 'EnglishName',
        nameFirst: 'Alice',
        nameLast: 'Smith',
        password: 'Secret unchanged!',
        rootAdmin: false,
        language: 'en',
        extensions: {},
    };

    function Probe() {
        const form = useAppForm({
            defaultValues: defaults,
            onSubmit: ({ value }) => {
                submit(value);
            },
        });

        return (
            <Form form={form}>
                <UserFormFields
                    form={form}
                    languageOptions={[
                        { value: 'en', label: 'English' },
                        { value: 'de', label: 'Deutsch' },
                    ]}
                    languagesLoading={false}
                />
                <button type='submit'>Submit fixture</button>
            </Form>
        );
    }

    render(<Probe />);
    expect(screen.getByLabelText('Benutzername')).toHaveValue('EnglishName');
    expect(screen.getByLabelText('E-Mail-Adresse')).toHaveValue('English@example.test');
    expect(screen.getByLabelText('Passwort')).toHaveAttribute('autocomplete', 'new-password');
    expect(screen.getByRole('switch', { name: 'Administrator' })).not.toBeChecked();
    fireEvent.change(screen.getByLabelText('Vorname'), { target: { value: 'English changed' } });
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('First Name')).toHaveValue('English changed');
    expect(screen.getByLabelText('Password')).toHaveValue('Secret unchanged!');
    expect(screen.getByRole('switch', { name: 'Administrator' })).not.toBeChecked();
    expect(submit).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Submit fixture' }));
    await waitFor(() => expect(submit).toHaveBeenCalledWith({ ...defaults, nameFirst: 'English changed' }));
});

it('evaluates admin user validators in the current language without changing limits', async () => {
    expect(validateUsername({ value: '' })).toBe('Ein Benutzername ist erforderlich.');
    expect(validateFirstName({ value: '' })).toBe('Ein Vorname ist erforderlich.');
    expect(validateLastName({ value: '' })).toBe('Ein Nachname ist erforderlich.');
    expect(validateUserEmail({ value: 'bad' })).toBe('Eine gültige E-Mail-Adresse ist erforderlich.');
    expect(validateUserPassword({ value: '' })).toBeUndefined();
    expect(validateUserPassword({ value: '1234567' })).toContain('mindestens 8');
    expect(validateUserPassword({ value: '12345678' })).toBeUndefined();
    expect(validateUsername({ value: 'x'.repeat(191) })).toBeUndefined();
    expect(validateUsername({ value: 'x'.repeat(192) })).toContain('höchstens 191');
    await i18n.changeLanguage('en');
    expect(validateUsername({ value: '' })).toBe('A username must be provided.');
    expect(validateUserPassword({ value: '1234567' })).toBe('Password must be at least 8 characters.');
});

it('creates a tag using untouched name, slug and color values from German fields', async () => {
    const close = vi.fn();

    render(<TagFormDialog open onClose={close} />);
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'English tag' } });
    fireEvent.change(screen.getByLabelText('Kennung'), { target: { value: 'english-slug' } });
    fireEvent.change(screen.getByLabelText('Farbe'), { target: { value: '#abc' } });
    fireEvent.click(screen.getByRole('button', { name: 'Tag erstellen' }));
    await waitFor(() =>
        expect(mutations.create).toHaveBeenCalledWith({
            body: { name: 'English tag', slug: 'english-slug', color: '#abc' },
        })
    );
    expect(close).toHaveBeenCalledOnce();
    expect(mutations.update).not.toHaveBeenCalled();
});

it('rejects numeric tag slugs with a German message without issuing a mutation', async () => {
    render(<TagFormDialog open onClose={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'English tag' } });
    fireEvent.change(screen.getByLabelText('Kennung'), { target: { value: '1234' } });
    expect(await screen.findByText('Eine Kennung darf nicht nur aus Ziffern bestehen.')).toBeVisible();
    fireEvent.click(screen.getByRole('button', { name: 'Tag erstellen' }));
    expect(mutations.create).not.toHaveBeenCalled();
});

it('translates only the new-tag indicator, not existing slugs or names', () => {
    render(<TagBadge tag='English custom tag' showSlug />);
    expect(screen.getByText('English custom tag')).toBeVisible();
    expect(screen.getByText('neu')).toBeVisible();
});

it('recognizes node-tag validation by its stable rule, not by localized words', () => {
    const failure = (field: string, rule: string, detail: string) =>
        new AxiosError('422', 'ERR_BAD_REQUEST', undefined, undefined, {
            status: 422,
            statusText: '',
            headers: {},
            config: { headers: new AxiosHeaders() },
            data: { errors: [{ detail, meta: { source_field: field, rule } }] },
        });
    const detail = 'Node English akzeptiert nur Eggs mit den Tags Custom English.';

    expect(tagCheckError(failure('node_id', 'node_accepts_egg', detail), 'node_id')).toBe(detail);
    expect(tagCheckError(failure('node_id', 'node_accepts_egg', 'Any future language'), 'node_id')).toBe(
        'Any future language'
    );
    expect(tagCheckError(failure('egg_id', 'node_accepts_egg', detail), 'node_id')).toBeNull();
    expect(tagCheckError(failure('node_id', 'required', detail), 'node_id')).toBeNull();
    expect(httpValidationErrors(failure('node_id', 'required', detail))).toEqual({ node_id: detail });
    const legacy = 'Node English only accepts eggs tagged Custom English.';

    expect(tagCheckError(failure('node_id', '', legacy), 'node_id')).toBe(legacy);
    expect(tagCheckError(failure('node_id', 'required', legacy), 'node_id')).toBeNull();
    expect(nodeRejectsEggMessage('English node', [])).toBe('English node akzeptiert nur Eggs mit den Tags .');
});

it('keeps database credentials and node identifiers unchanged with locale-aware validation', async () => {
    const values = {
        ...newDatabaseHostFormValues(),
        name: 'English MySQL',
        host: 'mysql.english.test',
        username: 'EnglishUser',
        password: 'EnglishSecret!',
        nodeId: '4',
    };

    expect(databaseHostValidators.name.onChange({ value: '' })).toBe('Ein Name ist erforderlich.');
    expect(databaseHostValidators.name.onChange({ value: 'x'.repeat(191) })).toBeUndefined();
    expect(databaseHostValidators.name.onChange({ value: 'x'.repeat(192) })).toContain('höchstens 191');
    expect(databaseHostValidators.username.onChange({ value: 'x'.repeat(32) })).toBeUndefined();
    expect(databaseHostValidators.username.onChange({ value: 'x'.repeat(33) })).toContain('höchstens 32');
    expect(databaseHostValidators.host.onChange({ value: 'bad host' })).toContain('gültiger Hostname');
    expect(databaseHostValidators.host.onChange({ value: values.host })).toBeUndefined();
    expect(databaseHostValidators.port.onChange({ value: null })).toBe('Ein Port ist erforderlich.');
    expect(databaseHostValidators.port.onChange({ value: 1 })).toBeUndefined();
    expect(databaseHostValidators.port.onChange({ value: 65535 })).toBeUndefined();
    expect(databaseHostValidators.port.onChange({ value: 65536 })).toContain('zwischen 1 und 65535');
    expect(databaseHostValidators.requiredPassword.onChange({ value: '' })).toBe('Ein Passwort ist erforderlich.');
    const body = databaseHostBodyFromFormValues(values);

    expect(body).toEqual({
        name: 'English MySQL',
        host: 'mysql.english.test',
        username: 'EnglishUser',
        password: 'EnglishSecret!',
        node_id: 4,
        port: 3306,
        extensions: {},
    });
    expect(databaseHostBodyFromFormValues({ ...values, password: '', nodeId: '' })).toMatchObject({
        password: undefined,
        node_id: null,
    });
    await i18n.changeLanguage('en');
    expect(databaseHostValidators.port.onChange({ value: null })).toBe('A port must be provided.');
    expect(databaseHostValidators.requiredPassword.onChange({ value: '' })).toBe('A password must be provided.');
    expect(databaseHostBodyFromFormValues(values)).toEqual(body);
});

it('changes the database-node selector language without changing its selected node', async () => {
    const change = vi.fn();

    render(<DatabaseHostNodeSelect id='database-node' value='4' onChange={change} />);
    expect(screen.getByLabelText('Verknüpfte Node')).toHaveValue('English node (english.example.test)');
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByLabelText('Linked Node')).toHaveValue('English node (english.example.test)');
    expect(change).not.toHaveBeenCalled();
});

it('decodes validation metadata defensively and keeps the first message per field', () => {
    const failure = new AxiosError('422', 'ERR_BAD_REQUEST', undefined, undefined, {
        status: 422,
        statusText: '',
        headers: {},
        config: { headers: new AxiosHeaders() },
        data: {
            errors: [
                null,
                'unexpected',
                { detail: 4 },
                { detail: 'No metadata' },
                { detail: 'Array metadata', meta: [] },
                { detail: 'Non-string field', meta: { source_field: 4 } },
                { detail: 'First', meta: { source_field: 'node_id', rule: 'node_accepts_egg' } },
                { detail: 'Second', meta: { source_field: 'node_id', rule: 'required' } },
            ],
        },
    });

    expect(httpValidationErrors(failure)).toEqual({ node_id: 'First' });
    expect(httpValidationErrors(failure, 'node_accepts_egg')).toEqual({ node_id: 'First' });
    expect(httpValidationErrors(failure, 'required')).toEqual({ node_id: 'Second' });
    expect(httpValidationErrors(new Error('Not a response'))).toEqual({});
});
