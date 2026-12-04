import ApplicationLogo from '@/Components/ApplicationLogo';
import Dropdown, { useDropdown } from '@/Components/Dropdown';
import SidebarLink from '@/Components/SidebarLink';
import { Link, usePage } from '@inertiajs/react';
import {
    PropsWithChildren,
    ReactNode,
    useEffect,
    useRef,
    useState,
} from 'react';

// Day 26 — the user menu button lives inside the Dropdown provider,
// so it can report aria-expanded from the dropdown's own state.
function UserMenuButton({ name }: { name: string }) {
    const { open } = useDropdown();

    return (
        <button
            type="button"
            aria-haspopup="menu"
            aria-expanded={open}
            className="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
        >
            {name}

            <svg
                className="-me-0.5 ms-2 h-4 w-4"
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 20 20"
                fill="currentColor"
                aria-hidden="true"
            >
                <path
                    fillRule="evenodd"
                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                    clipRule="evenodd"
                />
            </svg>
        </button>
    );
}

export default function Authenticated({
    header,
    children,
}: PropsWithChildren<{ header?: ReactNode }>) {
    const user = usePage().props.auth.user;
    const organization = usePage().props.organization;

    const [showingSidebar, setShowingSidebar] = useState(false);
    const menuButtonRef = useRef<HTMLButtonElement>(null);
    const closeButtonRef = useRef<HTMLButtonElement>(null);
    const sidebarWasOpen = useRef(false);

    // Day 26 — Escape closes the mobile drawer.
    useEffect(() => {
        if (!showingSidebar) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setShowingSidebar(false);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [showingSidebar]);

    // Day 49 — move focus into the drawer when it opens, and back
    // to the menu button when it closes, so keyboard users are
    // never left focused on a hidden element.
    useEffect(() => {
        if (showingSidebar) {
            sidebarWasOpen.current = true;
            closeButtonRef.current?.focus();
        } else if (sidebarWasOpen.current) {
            sidebarWasOpen.current = false;
            menuButtonRef.current?.focus();
        }
    }, [showingSidebar]);

    const navItems = [
        {
            name: 'Dashboard',
            href: route('dashboard'),
            active: route().current('dashboard'),
        },
        {
            name: 'Documents',
            href: route('documents'),
            active: route().current('documents'),
        },
        {
            name: 'Conversations',
            href: route('conversations'),
            active: route().current('conversations'),
        },
        {
            name: 'Usage',
            href: route('usage'),
            active: route().current('usage'),
        },
        {
            name: 'Settings',
            href: route('settings'),
            active: route().current('settings'),
        },
    ];

    const sidebarNav = (
        <nav className="mt-5 flex-1 space-y-1 px-2">
            {navItems.map((item) => (
                <SidebarLink
                    key={item.name}
                    href={item.href}
                    active={item.active}
                    onClick={() => setShowingSidebar(false)}
                >
                    {item.name}
                </SidebarLink>
            ))}
        </nav>
    );

    return (
        <div className="min-h-screen bg-gray-100">
            {/* Day 49 — skip link, first in tab order. */}
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-indigo-700 focus:ring-2 focus:ring-indigo-500"
            >
                Skip to main content
            </a>

            {/* Mobile sidebar backdrop */}
            {showingSidebar && (
                <div
                    className="fixed inset-0 z-40 bg-gray-600 bg-opacity-75 lg:hidden"
                    onClick={() => setShowingSidebar(false)}
                    aria-hidden="true"
                />
            )}

            {/* Sidebar — fixed on desktop, slide-in drawer on mobile */}
            <aside
                id="main-navigation"
                aria-label="Main navigation"
                className={
                    'fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-gray-200 bg-white transition-transform duration-200 ease-in-out lg:translate-x-0 ' +
                    (showingSidebar ? 'translate-x-0' : '-translate-x-full')
                }
            >
                <div className="flex h-16 shrink-0 items-center justify-between border-b border-gray-200 px-4">
                    <Link
                        href={route('dashboard')}
                        className="flex items-center gap-2"
                    >
                        <ApplicationLogo className="block h-9 w-auto fill-current text-gray-800" />
                        <span className="text-sm font-semibold text-gray-800">
                            AI Support SaaS
                        </span>
                    </Link>
                    <button
                        type="button"
                        ref={closeButtonRef}
                        onClick={() => setShowingSidebar(false)}
                        className="inline-flex items-center justify-center rounded-md p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 lg:hidden"
                        aria-label="Close menu"
                    >
                        <svg
                            className="h-6 w-6"
                            stroke="currentColor"
                            fill="none"
                            viewBox="0 0 24 24"
                        >
                            <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth="2"
                                d="M6 18L18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>

                {/* Day 7: current organization, linking to the org switcher. */}
                {organization && (
                    <div className="border-b border-gray-200 px-4 py-3">
                        <div className="text-xs font-medium uppercase tracking-wide text-gray-500">
                            Organization
                        </div>
                        <Link
                            href={route('organizations.index')}
                            className="mt-1 block truncate text-sm font-medium text-gray-800 hover:text-indigo-600"
                            onClick={() => setShowingSidebar(false)}
                        >
                            {organization.name}
                        </Link>
                        <div className="text-xs capitalize text-gray-500">
                            {organization.role} ·{' '}
                            <Link
                                href={route('organizations.index')}
                                className="font-medium normal-case text-indigo-600 hover:text-indigo-500"
                                onClick={() => setShowingSidebar(false)}
                            >
                                Switch
                            </Link>
                        </div>
                    </div>
                )}

                {sidebarNav}

                <div className="border-t border-gray-200 p-4">
                    <div className="text-sm font-medium text-gray-800">
                        {user.name}
                    </div>
                    <div className="truncate text-sm text-gray-500">
                        {user.email}
                    </div>
                </div>
            </aside>

            {/* Main content area */}
            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 border-b border-gray-200 bg-white">
                    <div className="flex h-16 items-center justify-between px-4 sm:px-6 lg:px-8">
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                ref={menuButtonRef}
                                onClick={() =>
                                    setShowingSidebar(
                                        (previousState) => !previousState,
                                    )
                                }
                                className="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 lg:hidden"
                                aria-label={
                                    showingSidebar ? 'Close menu' : 'Open menu'
                                }
                                aria-expanded={showingSidebar}
                                aria-controls="main-navigation"
                            >
                                <svg
                                    className="h-6 w-6"
                                    stroke="currentColor"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                </svg>
                            </button>
                            <Link
                                href={route('dashboard')}
                                className="lg:hidden"
                                aria-label="AI Support SaaS — home"
                            >
                                <ApplicationLogo className="block h-9 w-auto fill-current text-gray-800" />
                            </Link>
                        </div>

                        <div className="relative ms-3">
                            <Dropdown>
                                <Dropdown.Trigger>
                                    <span className="inline-flex rounded-md">
                                        <UserMenuButton name={user.name} />
                                    </span>
                                </Dropdown.Trigger>

                                <Dropdown.Content>
                                    <Dropdown.Link href={route('profile.edit')}>
                                        Profile
                                    </Dropdown.Link>
                                    <Dropdown.Link
                                        href={route('logout')}
                                        method="post"
                                        as="button"
                                    >
                                        Log Out
                                    </Dropdown.Link>
                                </Dropdown.Content>
                            </Dropdown>
                        </div>
                    </div>
                </header>

                {/* Day 50 — demo-data banner: the current
                    organization is the synthetic demo org, so
                    every page says so instead of letting sample
                    content pass as real customer data. */}
                {organization?.is_demo && (
                    <div
                        role="status"
                        className="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-sm font-medium text-amber-800 sm:px-6 lg:px-8"
                    >
                        Demo data — this organization contains synthetic sample
                        content from a fictional company, not real customer
                        data.
                    </div>
                )}

                {header && (
                    <div className="bg-white shadow">
                        <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                            {header}
                        </div>
                    </div>
                )}

                {/* Day 49 — tabIndex -1 so the skip link moves
                    focus here (a plain anchor target is not
                    focusable, and focus would fall back to body). */}
                <main id="main-content" tabIndex={-1}>
                    {children}
                </main>
            </div>
        </div>
    );
}
