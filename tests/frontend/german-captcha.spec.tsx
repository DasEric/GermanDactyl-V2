/** @vitest-environment jsdom */
import { createRef, type ReactNode } from 'react';
import { act, cleanup, render } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import i18n from 'i18next';
import InvisibleRecaptcha, { type InvisibleRecaptchaHandle } from '@/components/elements/InvisibleRecaptcha';

type BadgeProps = { onChange?: (token: string) => void; onError?: () => void; onExpired?: () => void };
type ProviderProps = { children: ReactNode; siteKey: string; type: string; language?: string };
const mocks = vi.hoisted(() => ({
    provider: vi.fn(),
    badge: {} as BadgeProps,
    instance: { execute: vi.fn(), reset: vi.fn(), getResponse: vi.fn() },
}));

vi.mock('@google-recaptcha/react', () => ({
    GoogleReCaptchaProvider: (props: ProviderProps) => {
        mocks.provider(props);

        return props.children;
    },
    GoogleReCaptchaBadge: (props: BadgeProps) => {
        mocks.badge = props;

        return null;
    },
    useGoogleReCaptcha: () => ({ instance: mocks.instance, isLoading: false }),
}));
beforeEach(async () => {
    vi.clearAllMocks();
    await i18n.init({ lng: 'de', fallbackLng: 'en', resources: { de: {}, en: {} } });
});
afterEach(async () => {
    cleanup();
    await i18n.changeLanguage('en');
});

it('requests the German widget without changing its key, type, token or callbacks on ordinary renders', async () => {
    const ref = createRef<InvisibleRecaptchaHandle>();
    const { rerender } = render(<InvisibleRecaptcha ref={ref} siteKey='English-site-key' />);

    expect(mocks.provider).toHaveBeenLastCalledWith(
        expect.objectContaining({ language: 'de', siteKey: 'English-site-key', type: 'v2-invisible' })
    );
    const callbacks = mocks.badge;
    const token = ref.current!.execute();

    rerender(<InvisibleRecaptcha ref={ref} siteKey='English-site-key' />);
    expect(mocks.badge.onChange).toBe(callbacks.onChange);
    expect(mocks.badge.onExpired).toBe(callbacks.onExpired);
    expect(mocks.badge.onError).toBe(callbacks.onError);
    act(() => mocks.badge.onChange?.('English-token'));
    await expect(token).resolves.toBe('English-token');
    expect(mocks.instance.execute).toHaveBeenCalledOnce();
    expect(mocks.instance.reset).toHaveBeenCalledOnce();
});

it('settles a removed challenge on a language change and allows a fresh execution', async () => {
    const ref = createRef<InvisibleRecaptchaHandle>();

    render(<InvisibleRecaptcha ref={ref} siteKey='site-key' />);
    const pending = ref.current!.execute();
    const oldCallback = mocks.badge.onChange;

    await act(async () => {
        await i18n.changeLanguage('en');
    });
    await expect(pending).resolves.toBeNull();
    expect(mocks.instance.reset).toHaveBeenCalledOnce();
    expect(mocks.provider).toHaveBeenLastCalledWith(
        expect.objectContaining({ language: undefined, siteKey: 'site-key' })
    );
    const next = ref.current!.execute();
    const resolved = vi.fn();

    void next.then(resolved);
    await act(async () => {
        oldCallback?.('stale-token');
    });
    expect(resolved).not.toHaveBeenCalled();

    act(() => mocks.badge.onChange?.('next-token'));
    await expect(next).resolves.toBe('next-token');
    expect(mocks.instance.execute).toHaveBeenCalledTimes(2);
});

it('keeps an active German challenge when only the regional language variant changes', async () => {
    const ref = createRef<InvisibleRecaptchaHandle>();

    render(<InvisibleRecaptcha ref={ref} siteKey='site-key' />);
    const token = ref.current!.execute();
    const callback = mocks.badge.onChange;

    await act(async () => {
        await i18n.changeLanguage('de-DE');
    });
    expect(mocks.badge.onChange).toBe(callback);
    expect(mocks.instance.reset).not.toHaveBeenCalled();
    act(() => mocks.badge.onChange?.('same-challenge-token'));
    await expect(token).resolves.toBe('same-challenge-token');
});

it('retains the missing-key placeholder and resolves a pending challenge on unmount', async () => {
    const ref = createRef<InvisibleRecaptchaHandle>();
    const { unmount } = render(<InvisibleRecaptcha ref={ref} siteKey='' />);

    expect(mocks.provider).toHaveBeenLastCalledWith(
        expect.objectContaining({ language: 'de', siteKey: '_invalid_key' })
    );
    const token = ref.current!.execute();

    unmount();
    await expect(token).resolves.toBeNull();
    expect(mocks.instance.reset).toHaveBeenCalledOnce();
});
