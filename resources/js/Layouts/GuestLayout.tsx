import ApplicationLogo from '@/Components/ApplicationLogo';
import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <div className="flex min-h-screen flex-col items-center bg-gray-100 pt-6 sm:justify-center sm:pt-0">
            <div className="text-center">
                <Link href="/" aria-label="AI Support SaaS — home">
                    <ApplicationLogo className="mx-auto h-20 w-20 fill-current text-indigo-600" />
                </Link>
                <p className="mt-3 text-sm font-semibold text-gray-700">
                    AI Support SaaS
                </p>
            </div>

            <div className="mt-6 w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg">
                {children}
            </div>
        </div>
    );
}
