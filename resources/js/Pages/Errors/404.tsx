import ErrorPage from '@/Components/ErrorPage';

export default function Error404({ status }: { status: number }) {
    return (
        <ErrorPage
            status={status}
            title="Page not found"
            heading="Page not found"
            message="This page doesn't exist, or it was moved."
            hint="Check the address, or head back to the dashboard and try from there."
        />
    );
}
