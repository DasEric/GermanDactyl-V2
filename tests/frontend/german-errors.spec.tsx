/** @vitest-environment jsdom */
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import PermissionRoute from '@/components/elements/PermissionRoute';
import ExtensionMount, { ExtensionFailure } from '@/extensions/ExtensionMount';
import { ExtensionImportError, getExtensionStates } from '@/extensions/registry';
import type { ExternalToast } from 'sonner';
import { isObject } from '@/lib/objects';

const mocks = vi.hoisted(() => ({
    error: vi.fn<(message: string, options: ExternalToast) => string>(),
    dismiss: vi.fn(),
    permissions: [] as string[],
}));

vi.mock('sonner', () => ({ toast: { error: mocks.error, dismiss: mocks.dismiss } }));
vi.mock('@/api/server/queries', () => ({ useCurrentServerPermissions: () => mocks.permissions }));

let broken: boolean;
const Flaky = () => {
    if (broken) {
        throw new Error('English external diagnostic');
    }

    return <p>English content</p>;
};

const ImportFailure = () => {
    throw new ExtensionImportError('English import diagnostic');
};

const changeLanguage = async (language: string) => {
    await act(async () => {
        await i18n.changeLanguage(language);
    });
};

beforeEach(async () => {
    vi.clearAllMocks();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    mocks.permissions = [];
    broken = true;
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
    vi.restoreAllMocks();
});

it('translates an already displayed rendering failure without retrying it', async () => {
    const onReset = vi.fn();

    render(
        <ErrorBoundary onReset={onReset}>
            <Flaky />
        </ErrorBoundary>
    );
    expect(screen.getByRole('alert')).toHaveTextContent(
        'Beim Anzeigen dieser Ansicht ist ein Anwendungsfehler aufgetreten.'
    );
    expect(screen.queryByText('English external diagnostic')).not.toBeInTheDocument();
    broken = false;
    await changeLanguage('en');
    expect(screen.getByRole('alert')).toHaveTextContent('An error was encountered by the application');
    expect(onReset).not.toHaveBeenCalled();
    expect(screen.queryByText('English content')).not.toBeInTheDocument();
    await changeLanguage('de-DE');
    fireEvent.click(screen.getByRole('button', { name: 'Erneut versuchen' }));
    expect(onReset).toHaveBeenCalledOnce();
    expect(screen.getByText('English content')).toBeInTheDocument();
});

it('keeps reset-key recovery and healthy children unchanged', async () => {
    const onReset = vi.fn();
    const { rerender } = render(
        <ErrorBoundary resetKeys={['/files']} onReset={onReset}>
            <Flaky />
        </ErrorBoundary>
    );

    broken = false;
    await changeLanguage('en');
    rerender(
        <ErrorBoundary resetKeys={['/files']} onReset={onReset}>
            <Flaky />
        </ErrorBoundary>
    );
    expect(screen.getByRole('alert')).toBeInTheDocument();
    rerender(
        <ErrorBoundary resetKeys={['/databases']} onReset={onReset}>
            <Flaky />
        </ErrorBoundary>
    );
    expect(screen.getByText('English content')).toBeInTheDocument();
    expect(onReset).not.toHaveBeenCalled();
    await changeLanguage('de');
    expect(screen.getByText('English content')).toBeInTheDocument();
});

it('localizes denial while preserving match-any, wildcard and absent-permission behavior', async () => {
    const { rerender } = render(
        <PermissionRoute permission={['file.read', 'file.update']}>
            <p>English protected</p>
        </PermissionRoute>
    );

    expect(screen.getByText('Du hast keine Berechtigung, auf diese Seite zuzugreifen.')).toBeInTheDocument();
    expect(screen.queryByText('English protected')).not.toBeInTheDocument();
    await changeLanguage('en');
    expect(screen.getByText('You do not have permission to access this page.')).toBeInTheDocument();
    mocks.permissions = ['file.update'];
    rerender(
        <PermissionRoute permission={['file.read', 'file.update']}>
            <p>English protected</p>
        </PermissionRoute>
    );
    expect(screen.getByText('English protected')).toBeInTheDocument();
    mocks.permissions = ['*'];
    rerender(
        <PermissionRoute permission='backup.delete'>
            <p>English wildcard</p>
        </PermissionRoute>
    );
    expect(screen.getByText('English wildcard')).toBeInTheDocument();
    mocks.permissions = [];
    rerender(
        <PermissionRoute permission={null}>
            <p>English public</p>
        </PermissionRoute>
    );
    expect(screen.getByText('English public')).toBeInTheDocument();
});

it('localizes inline extension recovery and preserves the diagnostic and retry', async () => {
    render(
        <ExtensionMount extensionId='de-error' context='test-inline' resetKey='resource'>
            <Flaky />
        </ExtensionMount>
    );
    expect(screen.getByRole('alert')).toHaveTextContent(
        'Die Erweiterung „de-error“ konnte diesen Inhalt nicht anzeigen.'
    );
    expect(getExtensionStates().find((state) => state.id === 'de-error')?.error).toBe(
        'test-inline: English external diagnostic'
    );
    broken = false;
    await changeLanguage('en');
    expect(screen.getByRole('alert')).toHaveTextContent('The "de-error" extension could not display this content.');
    expect(screen.queryByText('English content')).not.toBeInTheDocument();
    await changeLanguage('de');
    fireEvent.click(screen.getByRole('button', { name: 'Erweiterung erneut versuchen' }));
    expect(screen.getByText('English content')).toBeInTheDocument();
    expect(getExtensionStates().find((state) => state.id === 'de-error')?.status).not.toBe('failed');
});

it('offers only reload for an import failure instead of retrying a rejected module', async () => {
    render(
        <ExtensionMount extensionId='de-import' context='test-import' resetKey='resource'>
            <ImportFailure />
        </ExtensionMount>
    );
    expect(screen.getByRole('button', { name: 'Seite neu laden' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Erweiterung erneut versuchen' })).not.toBeInTheDocument();
    await changeLanguage('en');
    expect(screen.getByRole('button', { name: 'Reload page' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Retry extension' })).not.toBeInTheDocument();
});

it('updates one grouped notice on language change and retains every mounted retry target', async () => {
    const retryA = vi.fn();
    const retryB = vi.fn();
    const a = render(<ExtensionFailure extensionId='English-id' notificationId='grouped-de' retry={retryA} />);
    const b = render(<ExtensionFailure extensionId='English-id' notificationId='grouped-de' retry={retryB} />);

    expect(mocks.error).toHaveBeenCalledOnce();
    expect(mocks.error.mock.calls[0]![0]).toBe('Die Erweiterung „English-id“ konnte diesen Inhalt nicht anzeigen.');
    expect(mocks.error.mock.calls[0]![1]).toMatchObject({
        id: 'grouped-de',
        duration: Infinity,
        action: { label: 'Erweiterung erneut versuchen' },
    });
    await changeLanguage('en');
    expect(mocks.error).toHaveBeenCalledTimes(2);
    expect(mocks.error.mock.calls[1]![0]).toBe('The "English-id" extension could not display this content.');
    const action = mocks.error.mock.calls[1]![1].action;

    if (!isObject(action) || !('onClick' in action)) {
        throw new Error('Expected a retry action.');
    }

    expect(action.label).toBe('Retry extension');
    fireEvent.click(
        render(<button onClick={action.onClick}>run retry</button>).getByRole('button', { name: 'run retry' })
    );
    expect(retryA).toHaveBeenCalledOnce();
    expect(retryB).toHaveBeenCalledOnce();
    a.unmount();
    expect(mocks.dismiss).not.toHaveBeenCalled();
    await changeLanguage('de');
    const remaining = mocks.error.mock.calls.at(-1)![1].action;

    if (!isObject(remaining) || !('onClick' in remaining)) {
        throw new Error('Expected remaining retry action.');
    }

    fireEvent.click(
        render(<button onClick={remaining.onClick}>remaining retry</button>).getByRole('button', {
            name: 'remaining retry',
        })
    );
    expect(retryA).toHaveBeenCalledOnce();
    expect(retryB).toHaveBeenCalledTimes(2);
    b.unmount();
    expect(mocks.dismiss).toHaveBeenCalledExactlyOnceWith('grouped-de');
    const calls = mocks.error.mock.calls.length;

    await changeLanguage('en');
    expect(mocks.error).toHaveBeenCalledTimes(calls);
});

it('localizes a non-retryable grouped notice without adding a retry action', async () => {
    render(<ExtensionFailure extensionId='English-id' notificationId='reload-de' />);
    expect(mocks.error.mock.calls[0]![1]).toMatchObject({
        action: { label: 'Seite neu laden' },
        description: undefined,
    });
    await changeLanguage('en');
    expect(mocks.error.mock.calls[1]![1]).toMatchObject({ action: { label: 'Reload page' }, description: undefined });
});
