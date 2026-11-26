/** @vitest-environment jsdom */
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import { localeText, useLocaleText } from '@/lib/localeText';
import { fixtureField } from '@/views/forms';
import EmailCard from '@/themes/classic/views/account/EmailCard';
import PasswordCard from '@/themes/classic/views/account/PasswordCard';
import ApiKeyCreate from '@/themes/classic/views/account/ApiKeyCreate';
import SshKeyCreate from '@/themes/classic/views/account/SshKeyCreate';

const Default = () => null;

beforeEach(async () => {
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

it('reacts to language changes without changing values or submit handlers', async () => {
    const submit = vi.fn();

    render(
        <EmailCard
            Default={Default}
            model={{
                fields: {
                    email: fixtureField('email', { type: 'email' }, 'english-name@example.test'),
                    password: fixtureField('password', { type: 'password' }),
                },
                submit,
                canSubmit: true,
                submitting: false,
            }}
        />
    );
    expect(screen.getByLabelText('E-Mail-Adresse')).toHaveValue('english-name@example.test');
    expect(screen.getByRole('button', { name: 'E-Mail-Adresse ändern' })).toBeVisible();
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByRole('button', { name: 'Update Email' })).toBeVisible();
    expect(screen.getByLabelText('Email')).toHaveValue('english-name@example.test');
    expect(submit).not.toHaveBeenCalled();
});

it('uses German account password labels and preserves password semantics', () => {
    render(
        <PasswordCard
            Default={Default}
            model={{
                fields: {
                    current: fixtureField('current', { type: 'password', autoComplete: 'current-password' }),
                    password: fixtureField('password', { type: 'password', autoComplete: 'new-password' }),
                    confirmPassword: fixtureField('confirmation', { type: 'password' }),
                },
                submit: vi.fn(),
                canSubmit: false,
                submitting: false,
            }}
        />
    );
    expect(screen.getByLabelText('Aktuelles Passwort')).toHaveAttribute('autocomplete', 'current-password');
    expect(screen.getByLabelText('Neues Passwort')).toHaveAttribute('type', 'password');
    expect(screen.getByLabelText('Neues Passwort bestätigen')).toBeVisible();
    expect(screen.getByRole('button', { name: 'Passwort ändern' })).toBeDisabled();
});

it('renders German API key creation without rewriting descriptions or IP addresses', () => {
    render(
        <ApiKeyCreate
            Default={Default}
            model={{
                fields: {
                    description: fixtureField('description', {}, 'Deploy script'),
                    allowedIps: fixtureField('allowedIps', {}, '203.0.113.10'),
                },
                submit: vi.fn(),
                canSubmit: true,
                submitting: false,
                createdKey: null,
                dismissCreatedKey: vi.fn(),
            }}
        />
    );
    expect(screen.getByLabelText('Beschreibung')).toHaveValue('Deploy script');
    expect(screen.getByLabelText('Erlaubte IP-Adressen')).toHaveValue('203.0.113.10');
    expect(screen.getByRole('button', { name: 'Erstellen' })).toBeVisible();
});

it('preserves an SSH public key byte for byte', () => {
    const key = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMq user@EnglishHost';

    render(
        <SshKeyCreate
            Default={Default}
            model={{
                fields: {
                    name: fixtureField('name', {}, 'Work Laptop'),
                    publicKey: fixtureField('publicKey', {}, key),
                },
                submit: vi.fn(),
                canSubmit: true,
                submitting: false,
            }}
        />
    );
    expect(screen.getByLabelText('Name des SSH-Schlüssels')).toHaveValue('Work Laptop');
    expect(screen.getByLabelText('Öffentlicher Schlüssel')).toHaveValue(key);
    expect(screen.getByRole('button', { name: 'Speichern' })).toBeVisible();
});

it('supports regional German and retains the original for other languages', async () => {
    await i18n.changeLanguage('de-AT');
    expect(localeText('Password', 'Passwort')).toBe('Passwort');
    await i18n.changeLanguage('fr');
    expect(localeText('Password', 'Passwort')).toBe('Password');
});

it('keeps the translator stable until the language changes', async () => {
    const translators: ReturnType<typeof useLocaleText>[] = [];

    function Probe() {
        const t = useLocaleText();

        translators.push(t);

        return <span>{t('English', 'Deutsch')}</span>;
    }

    const view = render(<Probe />);

    view.rerender(<Probe />);
    expect(translators[0]).toBe(translators[1]);
    await act(() => i18n.changeLanguage('en'));
    expect(screen.getByText('English')).toBeVisible();
    expect(translators.at(-1)).not.toBe(translators[0]);
});
