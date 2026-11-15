import { useSyncExternalStore } from 'react';

// A2's phone layout: below 640 px. Only one layout is rendered, so each test id appears once.
const PHONE_QUERY = '(max-width: 639px)';

function subscribe(onChange: () => void): () => void {
    const query = window.matchMedia(PHONE_QUERY);
    query.addEventListener('change', onChange);

    return () => query.removeEventListener('change', onChange);
}

export function useIsPhone(): boolean {
    return useSyncExternalStore(
        subscribe,
        () => window.matchMedia(PHONE_QUERY).matches,
        () => false,
    );
}
