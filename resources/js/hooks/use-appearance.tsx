import { useSyncExternalStore } from 'react';

/** The theme actually applied to the page. */
export type ResolvedAppearance = 'light' | 'dark';
/** What the user may choose. 'system' means "follow the operating system". */
export type Appearance = ResolvedAppearance | 'system';

/** What the useAppearance hook returns. */
export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

// Components that want to hear about theme changes register a callback here.
const listeners = new Set<() => void>();
// The current choice, kept in a plain module variable (shared by the whole app).
let currentAppearance: Appearance = 'system';

/** True if the operating system prefers dark mode. Unused for styling while dark mode is off. */
const prefersDark = (): boolean => {
    // On the server there is no window, so answer "not dark".
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

/** Saves a cookie (so the server could read the choice too). `days` is how long it lasts. */
const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    // Convert days to seconds, which is what max-age expects.
    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

/** Returns the saved choice. */
const getStoredAppearance = (): Appearance => {
    // The design is light-only, so any previously saved "dark" or "system" choice is ignored.
    // The design is light-only, so any previously saved "dark" or "system" choice is ignored.
    return 'light';
};

// Dark mode is switched off for the whole application (light, premium look only).
// The argument is ignored on purpose: it always answers "not dark".
// Dark mode is switched off for the whole application (light, premium look only).
const isDarkMode = (_appearance: Appearance): boolean => {
    return false;
};

/** Puts the `dark` class and the browser colour scheme on the <html> element to match. */
const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    // Always false at the moment, so the page stays light.
    const isDark = isDarkMode(appearance);

    // Tailwind's dark: styles only apply when <html> has the "dark" class.
    document.documentElement.classList.toggle('dark', isDark);
    // Tells the browser to draw scrollbars and form controls in the same scheme.
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

/** Lets React subscribe to the shared appearance value (used by useSyncExternalStore). */
const subscribe = (callback: () => void) => {
    // Remember the callback so notify() can call it later.
    listeners.add(callback);

    // Returned function is the cleanup: it removes the callback when the component goes away.
    return () => listeners.delete(callback);
};

/** Tells every subscribed component that the appearance changed so it re-renders. */
const notify = (): void => listeners.forEach((listener) => listener());

/** Gets the "prefers dark" media query object (null on the server). */
const mediaQuery = (): MediaQueryList | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

/** Re-applies the theme when the operating system switches between light and dark. */
const handleSystemThemeChange = (): void => applyTheme(currentAppearance);

/** Runs once when the app starts (see app.tsx) to set the initial theme. */
export function initializeTheme(): void {
    // Skip on the server (no browser APIs there).
    if (typeof window === 'undefined') {
        return;
    }

    // First visit: store "system" so the key exists. (The stored value is not read back;
    // getStoredAppearance always returns 'light'.)
    if (!localStorage.getItem('appearance')) {
        localStorage.setItem('appearance', 'system');
        setCookie('appearance', 'system');
    }

    // Always light at start.
    currentAppearance = getStoredAppearance();
    // Add or remove the "dark" class on <html>.
    applyTheme(currentAppearance);

    // Set up system theme change listener
    // The listener lives as long as the page, so it is never removed.
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

/**
 * Hook that gives components the current appearance and a function to change it.
 * Because dark mode is disabled, resolvedAppearance is always 'light'.
 */
export function useAppearance(): UseAppearanceReturn {
    // useSyncExternalStore keeps React in sync with the module variable above.
    // Args: how to subscribe, how to read the value, and the value to use on the server.
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => 'system',
    );

    // The theme that is really in effect (never 'system'). Always 'light' while dark is off.
    const resolvedAppearance: ResolvedAppearance = isDarkMode(appearance)
        ? 'dark'
        : 'light';

    // Called when the user picks a theme: saves it, applies it and tells subscribers.
    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;

        // Store in localStorage for client-side persistence...
        localStorage.setItem('appearance', mode);

        // Store in cookie for SSR...
        setCookie('appearance', mode);

        // Apply it to <html> (still light, because dark mode is disabled).
        applyTheme(mode);
        // Tell subscribed components so they re-render.
        notify();
    };

    return { appearance, resolvedAppearance, updateAppearance } as const;
}
