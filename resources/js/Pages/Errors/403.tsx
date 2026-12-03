import ErrorPage from '@/Components/ErrorPage';

export default function Error403({ status }: { status: number }) {
    return (
        <ErrorPage
            status={status}
            title="Access denied"
            heading="You don't have access to this"
            message="This belongs to another organization, or your role doesn't allow it."
            hint="If you think this is a mistake, ask an admin of your organization."
        />
    );
}
