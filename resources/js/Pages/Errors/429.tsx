import ErrorPage from '@/Components/ErrorPage';

export default function Error429({ status }: { status: number }) {
    return (
        <ErrorPage
            status={status}
            title="Too many requests"
            heading="You're doing that a bit too quickly"
            message="Please wait a moment and try again."
            hint="This limit protects the service from accidental floods — a short pause is all it takes."
        />
    );
}
