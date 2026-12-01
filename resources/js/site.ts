// Entry for public pages (layouts/public): only the public islands, so no admin bundle is reachable.
import { hasStaffHint } from '@/lib/staff-hint';
import { shouldTrack } from '@/lib/telemetry';
import './scripts/print-details';
import { islandLoaders, mountIslands } from './islands';

mountIslands(islandLoaders(import.meta.glob('./components/site/*.svelte')));

// Anonymous visitors only: signed-in responses are not cacheable, so prefetching them would not help.
if (!hasStaffHint(document.cookie)) void import('./scripts/public-prefetch');
// Visitor counts: not for staff, GPC/DNT browsers, private routes or browsers without working localStorage.
if (
    shouldTrack({
        cookie: document.cookie,
        pathname: location.pathname,
        navigator,
        storage: () => window.localStorage,
    })
)
    void import('./scripts/telemetry').catch(() => {});
// Albums render as plain links; the lightbox upgrades them on pages that have one.
if (document.querySelector('[data-album]')) void import('./scripts/lightbox');
