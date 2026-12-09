/**
 * Small hand-written replacement for generated route helpers, covering only the
 * Laravel Fortify / settings URLs that the authentication screens need.
 * Check them with:  php artisan route:list
 */
export type Method = 'get' | 'post' | 'put' | 'patch' | 'delete';

export function make(url: string, method: Method) {
    const route = () => ({ url, method });
    // `.form()` is spread onto Inertia's <Form> component.
    route.form = () => ({ action: url, method });

    return route;
}
