/** @vitest-environment jsdom */
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { EditorView } from '@codemirror/view';
import { undo } from '@codemirror/commands';
import { openSearchPanel } from '@codemirror/search';
import { AxiosError, AxiosHeaders } from 'axios';
import i18n from 'i18next';
import CodemirrorEditor from '@/components/elements/CodemirrorEditor';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import Select from '@/components/ui/Select';
import EulaPrompt from '@/themes/classic/views/server/console/prompts/EulaPrompt';
import PidLimitPrompt from '@/themes/classic/views/server/console/prompts/PidLimitPrompt';
import ServerConflict from '@/themes/classic/views/server/ServerConflict';
import { scheduleTaskForm } from '@/views/server/schedules';
import { eventGroups } from '@/views/activity';
import { formatDate, fromNow } from '@/lib/dates';
import { httpErrorToHuman } from '@/api/http';
import { resourceMutationMessages } from '@/api/mutationUtils';
import { validateShortCode } from '@/components/admin/locations/locationForm';

const Default = () => null;

beforeEach(async () => {
    // jsdom has no layout engine; only these DOM geometry methods are stubbed.
    Object.defineProperty(Range.prototype, 'getClientRects', { configurable: true, value: () => [] });
    Object.defineProperty(Range.prototype, 'getBoundingClientRect', {
        configurable: true,
        value: () => new DOMRect(),
    });
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    vi.useRealTimers();
    await i18n.changeLanguage('en');
});

it('changes editor labels without losing unsaved content, history or search values', async () => {
    const changed = vi.fn();
    const { container } = render(
        <CodemirrorEditor
            initialContent='English user content'
            mode='text/plain'
            onContentSaved={vi.fn()}
            onContentChanged={changed}
        />
    );
    const view = EditorView.findFromDOM(container.querySelector<HTMLElement>('.cm-editor')!)!;

    act(() => {
        view.dispatch({ changes: { from: view.state.doc.length, insert: ' unchanged' } });
        openSearchPanel(view);
    });
    expect(screen.getByLabelText('Dateieditor')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Groß-/Kleinschreibung beachten (Alt+C)' })).toBeInTheDocument();
    // beta.3 commits search/replace values on input events (typing and pasting), not on change.
    fireEvent.input(screen.getByLabelText('Suchen'), { target: { value: 'English' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ersetzen ein-/ausblenden (Strg+H)' }));
    fireEvent.input(screen.getByLabelText('Ersetzen'), {
        target: { value: 'replacement remains English' },
    });
    const changesBeforeLocaleSwitch = changed.mock.calls.length;

    await act(() => i18n.changeLanguage('en'));
    expect(EditorView.findFromDOM(container.querySelector<HTMLElement>('.cm-editor')!)).toBe(view);
    expect(view.state.doc.toString()).toBe('English user content unchanged');
    expect(screen.getByLabelText('Find')).toHaveValue('English');
    expect(screen.getByLabelText('Replace')).toHaveValue('replacement remains English');
    expect(screen.getByLabelText('File editor')).toBeInTheDocument();
    expect(changed).toHaveBeenCalledTimes(changesBeforeLocaleSwitch);
    await act(() => i18n.changeLanguage('de-AT'));
    expect(screen.getByRole('button', { name: 'Alle ersetzen' })).toBeInTheDocument();
    expect(view.state.phrase('replaced $ matches', '2')).toBe('2 Treffer ersetzt');
    act(() => {
        undo(view);
    });
    expect(view.state.doc.toString()).toBe('English user content');
});

it('does not accept the Minecraft EULA when translating or cancelling its prompt', async () => {
    const accept = vi.fn(async () => {});
    const close = vi.fn();

    render(<EulaPrompt Default={Default} model={{ open: true, pending: false, accept, close }} />);
    expect(screen.getByRole('heading', { name: 'Minecraft®-EULA akzeptieren' })).toBeVisible();
    expect(screen.getByRole('link', { name: 'Minecraft® EULA' })).toHaveAttribute(
        'href',
        'https://www.minecraft.net/eula'
    );
    fireEvent.click(screen.getByRole('button', { name: 'Abbrechen' }));
    expect(close).toHaveBeenCalledOnce();
    expect(accept).not.toHaveBeenCalled();
    await act(() => i18n.changeLanguage('en'));
    expect(accept).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'I Accept' }));
    expect(accept).toHaveBeenCalledOnce();
});

it('preserves the diagnostic string and configuration keys in process-limit dialogs', () => {
    const { rerender } = render(
        <PidLimitPrompt Default={Default} model={{ open: true, close: vi.fn(), admin: false }} />
    );

    expect(
        screen.getByText('pthread_create failed, Possibly out of memory or process/resource limits reached')
    ).toBeVisible();
    rerender(<PidLimitPrompt Default={Default} model={{ open: true, close: vi.fn(), admin: true }} />);
    expect(screen.getByText('container_pid_limit')).toBeVisible();
    expect(screen.getByText('config.yml')).toBeVisible();
    expect(screen.getByText(/Wings muss neu gestartet werden/)).toBeVisible();
});

it.each([
    ['installing', 'Installation läuft'],
    ['suspended', 'Server gesperrt'],
    ['maintenance', 'Node wird gewartet'],
    ['transferring', 'Übertragung läuft'],
    ['restoring-backup', 'Backup wird wiederhergestellt'],
] as const)('renders the German %s conflict state', (kind, title) => {
    render(<ServerConflict Default={Default} model={{ kind }} />);
    expect(screen.getByRole('heading', { name: title })).toBeVisible();
});

it('preserves schedule action and power-signal values across language changes', async () => {
    const form = scheduleTaskForm(2);

    expect(form.actions.map(({ value }) => value)).toEqual(['command', 'power', 'backup']);
    const germanLabels = form.actions.map(({ label }) => label);
    const signals = form.powerSignals.map(({ value }) => value);

    expect(signals).toContain('restart');
    expect(form.validatePayload('command', '')).toBeTruthy();
    const error = form.validateTimeOffset(-1);

    await i18n.changeLanguage('en');
    expect(form.actions.map(({ value }) => value)).toEqual(['command', 'power', 'backup']);
    expect(form.powerSignals.map(({ value }) => value)).toEqual(signals);
    expect(form.actions.map(({ label }) => label)).not.toEqual(germanLabels);
    expect(form.validateTimeOffset(-1)).not.toBe(error);
});

it('localizes activity filter labels without changing API event identifiers or unknown extension labels', () => {
    const groups = eventGroups(['server:power.start', 'user:account.email-changed', 'custom:widget.frobnicate']);

    expect(groups.find(({ label }) => label === 'Betriebszustand')?.options).toEqual([
        { value: 'server:power.start', label: 'Gestartet', textLabel: 'Betriebszustand · Gestartet' },
    ]);
    expect(groups.find(({ label }) => label === 'Widget')?.options[0]).toEqual({
        value: 'custom:widget.frobnicate',
        label: 'Frobnicate',
        textLabel: 'Widget · Frobnicate',
    });
});

it('formats German dates and relative time without changing the global dayjs locale', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-11T12:00:00Z'));
    expect(fromNow('2026-11-11T09:00:00Z')).toBe('vor 3 Stunden');
    expect(formatDate('2026-03-04T12:00:00Z', 'D. MMMM YYYY')).toBe('4. März 2026');
    await i18n.changeLanguage('en');
    expect(fromNow('2026-11-11T09:00:00Z')).toBe('3 hours ago');
    expect(formatDate('2026-03-04T12:00:00Z', 'D MMMM YYYY')).toBe('4 March 2026');
});

it('localizes pagination controls without changing target page numbers', () => {
    const select = vi.fn();

    render(
        <PaginationFooter
            pagination={{ total: 120, count: 25, perPage: 25, currentPage: 3, totalPages: 5 }}
            onPageSelect={select}
        />
    );
    expect(screen.getByText(/Anzeige:/)).toHaveTextContent('Anzeige: 51 bis 75 von 120 Ergebnissen.');
    fireEvent.click(screen.getByRole('button', { name: 'Erste Seite' }));
    fireEvent.click(screen.getByRole('button', { name: 'Letzte Seite' }));
    expect(select.mock.calls).toEqual([[1], [5]]);
});

it('preserves option values and user-authored labels in German select controls', async () => {
    const change = vi.fn();

    render(
        <Select
            multiple
            value={['java_21']}
            onChange={change}
            options={[{ value: 'java_21', label: 'English custom image' }]}
        />
    );
    expect(screen.getByText('1 ausgewählt')).toBeVisible();
    expect(screen.getByRole('button', { name: 'Auswahl öffnen' })).toBeVisible();
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByText('1 selected')).toBeVisible();
    expect(change).not.toHaveBeenCalled();
});

it('localizes transport failures but keeps server-provided error details intact', () => {
    const config = { headers: new AxiosHeaders() };
    const response = {
        status: 502,
        statusText: '',
        headers: {},
        config,
        data: '<html>Bad Gateway</html>',
    };

    expect(httpErrorToHuman(new AxiosError('Request failed', 'ERR_BAD_RESPONSE', config, undefined, response))).toBe(
        'Die Anfrage ist mit HTTP-Status 502 fehlgeschlagen.'
    );
    expect(httpErrorToHuman(new AxiosError('Network Error', 'ERR_NETWORK'))).toContain('Netzwerkfehler');
    expect(httpErrorToHuman(new AxiosError('timeout', 'ECONNABORTED'))).toContain('Zeitüberschreitung');
    expect(
        httpErrorToHuman(
            new AxiosError('Request failed', 'ERR_BAD_RESPONSE', config, undefined, {
                ...response,
                data: { errors: [{ detail: 'Custom backend detail unchanged' }] },
            })
        )
    ).toBe('Custom backend detail unchanged');
    expect(httpErrorToHuman(null)).toBe('Ein unerwarteter Fehler ist aufgetreten.');
});

it('localizes admin mutations while preserving resource names and unknown extension resources', async () => {
    expect(resourceMutationMessages('location', 'create', 'English-location')).toEqual({
        errorTitle: 'Standort: Erstellen fehlgeschlagen',
        success: { title: 'Standort erstellt', description: 'English-location wurde erstellt.' },
    });
    expect(resourceMutationMessages('database', 'delete').success.description).toBe('Die Datenbank wurde gelöscht.');
    expect(resourceMutationMessages('custom resource', 'update', 'My name').success.description).toBe(
        'My name has been updated.'
    );
    expect(validateShortCode('')).toBe('Eine Kurzkennung ist erforderlich.');
    expect(validateShortCode('a'.repeat(60))).toBeUndefined();
    expect(validateShortCode('a'.repeat(61))).toBe('Die Kurzkennung darf höchstens 60 Zeichen lang sein.');
    await i18n.changeLanguage('en');
    expect(resourceMutationMessages('location', 'create', 'English-location').success.description).toBe(
        'English-location has been created.'
    );
    expect(validateShortCode('')).toBe('A short code must be provided.');
});
