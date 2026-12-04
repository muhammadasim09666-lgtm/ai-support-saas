import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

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
    // Day 43 — only owner/admin manage the organization (rename,
    // member roles). The server enforces this too; the UI just
    // hides controls a member cannot use.
    const canManage =
        organization.role === 'owner' || organization.role === 'admin';
    const currentUserId = usePage<PageProps>().props.auth.user.id;
    const flash = usePage<PageProps>().props.flash;

    const rename = useForm({ name: organization.name });

    const submitRename: FormEventHandler = (e) => {
        e.preventDefault();
        rename.put(route('organizations.update', organization.id), {
            preserveScroll: true,
        });
    };

    const changeRole = (memberId: number, role: string) => {
        router.patch(
            route('organizations.members.update', [organization.id, memberId]),
            { role },
            { preserveScroll: true },
        );
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={organization.name} />}>
            <Head title={organization.name} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    {flash?.success && (
                        <div className="rounded-md bg-green-50 p-4 text-sm text-green-800">
                            {flash.success}
                        </div>
                    )}

                    {canManage && (
                        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <div className="p-6">
                                <h3 className="text-lg font-medium text-gray-900">
                                    Rename organization
                                </h3>
                                <p className="mt-1 text-sm text-gray-600">
                                    The web address (slug) stays the same — only
                                    the display name changes.
                                </p>

                                <form
                                    onSubmit={submitRename}
                                    className="mt-4 max-w-md"
                                >
                                    <div>
                                        <InputLabel
                                            htmlFor="name"
                                            value="Name"
                                        />

                                        <TextInput
                                            id="name"
                                            name="name"
                                            value={rename.data.name}
                                            className="mt-1 block w-full"
                                            autoComplete="off"
                                            onChange={(e) =>
                                                rename.setData(
                                                    'name',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />

                                        <InputError
                                            message={rename.errors.name}
                                            className="mt-2"
                                        />
                                    </div>

                                    <div className="mt-4">
                                        <PrimaryButton
                                            disabled={rename.processing}
                                        >
                                            Save name
                                        </PrimaryButton>
                                    </div>
                                </form>
                            </div>
                        </div>
                    )}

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
                                {organization.members.map((member) => {
                                    // Day 43 — role controls only for
                                    // members an admin may actually
                                    // change: not the owner, not
                                    // yourself. The server refuses
                                    // those changes too.
                                    const editable =
                                        canManage &&
                                        member.role !== 'owner' &&
                                        member.id !== currentUserId;

                                    return (
                                        <li
                                            key={member.id}
                                            className="flex items-center justify-between gap-3 py-3"
                                        >
                                            <div>
                                                <div className="text-sm font-medium text-gray-900">
                                                    {member.name}
                                                    {member.id ===
                                                        currentUserId && (
                                                        <span className="ml-2 text-xs font-normal text-gray-500">
                                                            (you)
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="text-sm text-gray-500">
                                                    {member.email}
                                                </div>
                                            </div>
                                            {editable ? (
                                                <label className="flex items-center gap-2 text-sm text-gray-500">
                                                    Role
                                                    <select
                                                        value={member.role}
                                                        onChange={(e) =>
                                                            changeRole(
                                                                member.id,
                                                                e.target.value,
                                                            )
                                                        }
                                                        aria-label={`Role for ${member.name}`}
                                                        className="rounded-md border-gray-300 text-sm capitalize text-gray-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                    >
                                                        <option value="admin">
                                                            admin
                                                        </option>
                                                        <option value="member">
                                                            member
                                                        </option>
                                                    </select>
                                                </label>
                                            ) : (
                                                <span className="text-sm capitalize text-gray-500">
                                                    {member.role}
                                                </span>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
