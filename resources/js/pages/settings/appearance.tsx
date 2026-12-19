import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/auth-routes/appearance';

/**
 * Settings > Appearance page. Lets the user pick light, dark or system theme.
 * The tabs themselves live in the AppearanceTabs component.
 */
export default function Appearance() {
    return (
        <>
            {/* Sets the browser tab title. */}
            <Head title="Appearance settings" />

            {/* Hidden heading (sr-only): only screen readers see it, for accessibility. */}
            <h1 className="sr-only">Appearance settings</h1>

            {/* Visible heading plus the theme switcher. */}
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Appearance settings"
                    description="Update the appearance settings for your account"
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

// Inertia "persistent layout" settings: the app layout reads this to build the breadcrumb bar.
Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
