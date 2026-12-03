import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface OrganizationRow {
    id: number;
    name: string;
    slug: string;
    role: string;
}

export default function OrganizationsIndex({
    organizations,
    current_organization_id,
}: {
    organizations: OrganizationRow[];
    current_organization_id: number | null;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('organizations.store'), {
            onSuccess: () => reset('name'),
        });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title="Organizations" />}>
            <Head title="Organizations" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <h3 className="text-lg font-medium text-gray-900">
                                Your organizations
                            </h3>
                            <p className="mt-1 text-sm text-gray-600">
                                Switch between the workspaces you belong
                                to. Data is always scoped to the current
                                organization.
                            </p>

                            <ul className="mt-4 divide-y divide-gray-200">
                                {organizations.map((organization) => (
                                    <li
                                        key={organization.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-md py-3 hover:bg-gray-50"
                                    >
                                        <div>
                                            <Link
                                                href={route(
                                                    'organizations.show',
                                                    organization.id,
                                                )}
                                                className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                                            >
                                                {organization.name}
                                            </Link>
                                            <div className="text-sm text-gray-500">
                                                {organization.slug} ·{' '}
                                                <span className="capitalize">
                                                    {organization.role}
                                                </span>
                                            </div>
                                        </div>

                                        {organization.id ===
                                        current_organization_id ? (
                                            <span className="inline-flex items-center rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">
                                                Current
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        route(
                                                            'organizations.switch',
                                                            organization.id,
                                                        ),
                                                    )
                                                }
                                                className="rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
                                            >
                                                Switch
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <h3 className="text-lg font-medium text-gray-900">
                                Create an organization
                            </h3>
                            <p className="mt-1 text-sm text-gray-600">
                                You become its owner, and it becomes your
                                current organization.
                            </p>

                            <form onSubmit={submit} className="mt-4 max-w-md">
                                <div>
                                    <InputLabel
                                        htmlFor="name"
                                        value="Name"
                                    />

                                    <TextInput
                                        id="name"
                                        name="name"
                                        value={data.name}
                                        className="mt-1 block w-full"
                                        autoComplete="off"
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />

                                    <InputError
                                        message={errors.name}
                                        className="mt-2"
                                    />
                                </div>

                                <div className="mt-4">
                                    <PrimaryButton disabled={processing}>
                                        Create organization
                                    </PrimaryButton>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
