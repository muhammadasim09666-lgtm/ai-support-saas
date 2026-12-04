import PageHeader from '@/Components/PageHeader';
import Placeholder from '@/Components/Placeholder';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

// Day 26 — there is no settings feature yet, so this page says
// honestly where the settings that DO exist live (Profile for your
// account, Organizations for workspaces) instead of promising one.
export default function SettingsIndex() {
    return (
        <AuthenticatedLayout header={<PageHeader title="Settings" />}>
            <Head title="Settings" />

            <Placeholder
                title="Settings"
                description="Your name, email, and password live under Profile. Organization settings — members and switching between workspaces — live on the Organizations page."
                action={{ href: route('profile.edit'), label: 'Go to Profile' }}
                secondaryAction={{
                    href: route('organizations.index'),
                    label: 'Go to Organizations',
                }}
            />
        </AuthenticatedLayout>
    );
}
