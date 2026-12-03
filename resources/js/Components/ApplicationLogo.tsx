import { SVGAttributes } from 'react';

// Day 26 — the product mark: a speech bubble with three dots, filled
// with currentColor so callers control its colour (text-gray-800 in
// the sidebar, text-indigo-600 on the guest pages). Replaces the
// stock Laravel mark Breeze ships with.
export default function ApplicationLogo(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path
                fillRule="evenodd"
                d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-9.5l-4.5 3v-3H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm4 7a1.3 1.3 0 1 0 2.6 0 1.3 1.3 0 1 0-2.6 0zm2.7 0a1.3 1.3 0 1 0 2.6 0 1.3 1.3 0 1 0-2.6 0zm2.7 0a1.3 1.3 0 1 0 2.6 0 1.3 1.3 0 1 0-2.6 0z"
            />
        </svg>
    );
}
