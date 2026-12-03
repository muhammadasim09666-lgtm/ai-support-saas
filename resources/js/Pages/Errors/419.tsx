import ErrorPage from '@/Components/ErrorPage';

export default function Error419({ status }: { status: number }) {
    return (
        <ErrorPage
            status={status}
            title="Session expired"
            heading="Your session expired"
            message="This usually happens after a long pause. Please sign in again and retry."
            primaryHref={route('login')}
            primaryLabel="Sign in again"
        />
    );
}
