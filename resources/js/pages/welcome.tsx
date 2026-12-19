import { useEffect, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;
    const hasRedirected = useRef(false);

    useEffect(() => {
        if (hasRedirected.current) {
            return;
        }

        hasRedirected.current = true;

        router.visit(auth.user ? dashboard() : login(), { replace: true });
    }, [auth.user]);

    return null;
}
