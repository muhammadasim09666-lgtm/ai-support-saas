import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { Head } from '@inertiajs/react';

interface Member {
    id: number;
    name: string;
    email: string;
    role: string;
}

interface OrganizationDetail {
    id: number;
    name: string;
    slug: string;
    role: string | null;
    members: Member[];
}

export default function OrganizationShow({
    organization,
}: {
    organization: OrganizationDetail;
}) {
    return (
        <AuthenticatedLayout
            header={<PageHeader title={organization.name} />}
        >
            <Head title={organization.name} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Slug
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {organization.slug}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Your role
                                    </dt>
                                    <dd className="mt-1 capitalize text-gray-900">
                                        {organization.role ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Members
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {organization.members.length}
                                    </dd>
                                </div>
                            </dl>

                            <h3 className="mt-8 text-lg font-medium text-gray-900">
                                Members
                            </h3>

                            <ul className="mt-4 divide-y divide-gray-200">
                                {organization.members.map((member) => (
                                    <li
                                        key={member.id}
                                        className="flex items-center justify-between py-3"
                                    >
                                        <div>
                                            <div className="text-sm font-medium text-gray-900">
                                                {member.name}
                                            </div>
                                            <div className="text-sm text-gray-500">
                                                {member.email}
                                            </div>
                                        </div>
                                        <span className="text-sm capitalize text-gray-500">
                                            {member.role}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
