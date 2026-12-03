import ErrorPage from '@/Components/ErrorPage';

export default function Error500({ status }: { status: number }) {
    return (
        <ErrorPage
            status={status}
            title="Something went wrong"
            heading="Something went wrong on our side"
            message="Please try again in a little while."
            hint="If it keeps happening, contact support — the error has been logged."
        />
    );
}
