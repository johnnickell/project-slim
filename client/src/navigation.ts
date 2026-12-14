import { useEffect, useState, useSyncExternalStore } from 'react';
import { authorityCatalogTablePolicy, permissionTablePolicy, usersTablePolicy } from '@fight-systems/react-foundation/account';
import { readTableQuery, writeTableQuery } from '@fight-systems/react-foundation/controls';

const pages = new Set(['/', '/sign-in', '/sessions', '/change-password', '/roles', '/permissions']);
const usersList = '/users';
export const userDetailId = (pathname: string) => /^\/users\/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})$/.exec(pathname)?.[1];
export const isUsersPage = (pathname: string) => pathname === usersList || userDetailId(pathname) !== undefined;
export const usesAccountSession = (pathname: string) => pages.has(pathname) || isUsersPage(pathname);

export function usersHref(userId?: string) {
  return `${usersList}${userId ? `/${userId}` : ''}${location.search}`;
}
const events = ['popstate', 'hashchange', 'slim:navigation'];

function subscribe(listener: () => void) {
  for (const event of events) window.addEventListener(event, listener);
  return () => {
    for (const event of events) window.removeEventListener(event, listener);
  };
}

function address() {
  return location.href;
}

function sameAddress(target: URL, current: URL) {
  if (target.pathname !== current.pathname || target.hash !== current.hash) return false;
  const targetQuery = new URLSearchParams(target.search);
  const currentQuery = new URLSearchParams(current.search);
  targetQuery.sort();
  currentQuery.sort();
  return targetQuery.toString() === currentQuery.toString();
}

function effectiveTableAddress(url: URL) {
  const policy = url.pathname === '/roles' ? authorityCatalogTablePolicy
    : url.pathname === '/permissions' ? permissionTablePolicy
      : url.pathname === usersList ? usersTablePolicy : undefined;
  if (!policy) return url;
  const { query, invalid } = readTableQuery(url.search, policy);
  // Keep invalid input for the table's own restoration and notice.
  if (invalid) return url;
  const effective = new URL(url);
  effective.search = writeTableQuery(url.searchParams, query).toString();
  return effective;
}

export function navigate(target: URL, replace = false) {
  if (sameAddress(target, new URL(location.href))) return;
  if (replace) history.replaceState(null, '', target);
  else history.pushState(null, '', target);
  window.dispatchEvent(new Event('slim:navigation'));
}

export function useNavigation(accountEnabled: boolean) {
  const url = new URL(useSyncExternalStore(subscribe, address));
  const [tableRestoration, setTableRestoration] = useState<{ invalid: boolean }>();
  useEffect(() => {
    if (!accountEnabled) return;
    const click = (event: MouseEvent) => {
      if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
      const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (!(anchor instanceof HTMLAnchorElement) || anchor.target || anchor.hasAttribute('download')
        || anchor.getAttribute('href')?.startsWith('#')) return;

      const target = new URL(anchor.href);
      if (target.origin !== location.origin || (target.protocol !== 'https:' && target.protocol !== 'http:')
        || (!usesAccountSession(target.pathname) && target.pathname !== '/reset-password')) return;
      const workspaceAnchor = target.pathname === '/' && ['#overview', '#local-workflow'].includes(target.hash);
      if (target.hash && (!workspaceAnchor || location.pathname === '/')) return;

      event.preventDefault();
      const current = new URL(location.href);
      const samePage = target.pathname === current.pathname;
      // A bare link to the active page leaves the table's URL state alone.
      if (samePage && !target.search && !target.hash && anchor.getAttribute('aria-current') === 'page') return;
      const destination = samePage ? effectiveTableAddress(target) : target;
      if (sameAddress(destination, samePage ? effectiveTableAddress(current) : current)) return;
      if (samePage && destination.search !== current.search) {
        setTableRestoration({ invalid: false });
      }
      navigate(destination);
    };
    document.addEventListener('click', click);
    return () => document.removeEventListener('click', click);
  }, [accountEnabled]);

  return { url, tableRestoration };
}
