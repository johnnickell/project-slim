import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { createRoot } from 'react-dom/client';
import {
  AccountLinksProvider, ActivationJourney, LoginPage, OwnedSessionsPage, PasswordChangePage, PermissionsPage, ResetCompletionJourney,
  ResetRequestJourney, RolesPage, UsersPage, captureActivation, captureReset, createAccountSession, discardActivationFragment,
  discardResetFragment, evaluateAccess, takeActivation, takeReset, useAccountSession, useAuthority,
  type AccountSession, type AdministrationNotice, type ApiConfiguration, type AuthorityState, type ResolveAccountLink,
} from '@fight-systems/react-foundation/account';
import {
  BrandLink,
  BrandProvider,
  ContentPanel,
  NotFoundPage,
  PageHeading,
  PresentationIcon,
  ThemePreferenceStore,
  ThemeSelector,
  browserThemeEnvironment,
  type PresentationIconName,
} from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
import fightMarkDark from './fight-mark-one-color-dark.svg?no-inline';
import fightMarkLight from './fight-mark-one-color-light.svg?no-inline';
import './workspace.css';
import { isUsersPage, navigate, useNavigation, userDetailId, usersHref, usesAccountSession } from './navigation';

const accountEnabled = document.getElementById('root')?.dataset.accountSchema === '2';
const activation = accountEnabled && location.pathname === '/activate';
const resetCompletion = accountEnabled && location.pathname === '/reset-password/complete';
if (resetCompletion) {
  captureReset(window, location, history);
  window.addEventListener('hashchange', () => {
    if (discardResetFragment(window, location, history)) {
      window.dispatchEvent(new Event('fight:reset-retired'));
    }
  });
}
const resetCredential = resetCompletion ? takeReset(window) : undefined;
if (activation) {
  captureActivation(window, location, history);
  window.addEventListener('hashchange', () => {
    if (discardActivationFragment(window, location, history)) {
      window.dispatchEvent(new Event('fight:activation-retired'));
    }
  });
}
const credential = activation ? takeActivation(window) : undefined;
const runtime = { schemaVersion: 2, apiBasePath: '/api/v1' } satisfies ApiConfiguration;
const accountLinks: ResolveAccountLink = (destination) =>
  destination === 'home' || destination === 'account' ? { href: '/', requirements: [] }
    : destination === 'signIn' ? { href: '/sign-in', requirements: [{ kind: 'public' }] }
    : destination === 'requestReset' ? { href: '/reset-password', requirements: [] } : null;
const theme = new ThemePreferenceStore(browserThemeEnvironment());
const compactViewport = '(max-width: 860px)';
const destinations = [
  { id: 'overview', label: 'Overview', icon: 'dashboard' },
  { id: 'local-workflow', label: 'Local workflow', icon: 'details' },
] satisfies { id: string; label: string; icon: PresentationIconName }[];

function WorkspaceLinks({ current, pathname, canReadRoles, canReadPermissions, canReadUsers, onNavigate }: {
  current: string;
  pathname: string;
  canReadRoles?: boolean;
  canReadPermissions?: boolean;
  canReadUsers?: boolean;
  onNavigate?: () => void;
}) {
  return (
    <nav aria-label="Primary" className="workspace-links">
      <details open>
        <summary>Workspace</summary>
        <ul>
          {destinations.map(({ id, label, icon }) => (
            <li key={id}>
              <a href={`${pathname === '/' ? '' : '/'}#${id}`}
                aria-current={current === id ? 'location' : undefined} onClick={onNavigate}>
                <PresentationIcon name={icon} /> {label}
              </a>
            </li>
          ))}
          {canReadUsers && <li>
            <a href={current === 'users' ? usersHref() : '/users'}
              aria-current={current === 'users' ? 'page' : undefined} onClick={onNavigate}>
              <PresentationIcon name="users" /> Users
            </a>
          </li>}
          {canReadRoles && <li>
            <a href="/roles" aria-current={current === 'roles' ? 'page' : undefined} onClick={onNavigate}>
              <PresentationIcon name="roles" /> Roles
            </a>
          </li>}
          {canReadPermissions && <li>
            <a href="/permissions" aria-current={current === 'permissions' ? 'page' : undefined} onClick={onNavigate}>
              <PresentationIcon name="permissions" /> Permissions
            </a>
          </li>}
        </ul>
      </details>
    </nav>
  );
}

function Workspace({ url, onSignOut, canReadSessions, canReadRoles, canReadPermissions, canReadUsers, children }: {
  url: URL;
  onSignOut?: () => void;
  canReadSessions?: boolean;
  canReadRoles?: boolean;
  canReadPermissions?: boolean;
  canReadUsers?: boolean;
  children?: React.ReactNode;
}) {
  const { effective } = useSyncExternalStore(theme.subscribe, theme.getSnapshot);
  const brand = {
    name: 'Project Slim',
    logo: { src: effective === 'dark' ? fightMarkDark : fightMarkLight, alt: 'Fight logo' },
  };
  const current = isUsersPage(url.pathname) ? 'users' : url.pathname === '/roles' ? 'roles'
    : url.pathname === '/permissions' ? 'permissions'
      : url.hash === '#local-workflow' ? 'local-workflow' : 'overview';
  const [drawerOpen, setDrawerOpen] = useState(false);
  const drawer = useRef<HTMLDialogElement>(null);
  const closeButton = useRef<HTMLButtonElement>(null);
  const wideRail = useRef<HTMLElement>(null);
  const menuButton = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    const viewport = matchMedia(compactViewport);
    const moveFocus = () => {
      if (viewport.matches && wideRail.current?.contains(document.activeElement)) {
        menuButton.current?.focus();
      } else if (!viewport.matches && (drawer.current?.open || document.activeElement === menuButton.current)) {
        drawer.current?.close();
        const rail = wideRail.current;
        const target = rail?.querySelector<HTMLElement>('details[open] [aria-current]')
          ?? rail?.querySelector('summary');
        target?.focus();
      }
    };
    viewport.addEventListener('change', moveFocus);
    return () => viewport.removeEventListener('change', moveFocus);
  }, []);

  const closeDrawer = () => drawer.current?.close();

  return (
    <div className="slim-workspace">
      <a className="skip-link" href="#main-content">Skip to content</a>
      <aside className="desktop-rail" ref={wideRail}>
        <BrandLink brand={brand} href="/" />
        <WorkspaceLinks current={current} pathname={url.pathname} canReadUsers={canReadUsers}
          canReadRoles={canReadRoles} canReadPermissions={canReadPermissions} />
      </aside>
      <dialog id="navigation-drawer" className="navigation-drawer" ref={drawer} aria-label="Application navigation"
        onClose={() => setDrawerOpen(false)}>
        <div className="drawer-heading">
          <BrandLink brand={brand} href="/" />
          <button type="button" ref={closeButton} className="icon-button" aria-label="Close navigation" onClick={closeDrawer}>
            <PresentationIcon name="collapse" />
          </button>
        </div>
        <WorkspaceLinks current={current} pathname={url.pathname} canReadUsers={canReadUsers}
          canReadRoles={canReadRoles} canReadPermissions={canReadPermissions} onNavigate={closeDrawer} />
      </dialog>
      <div className="workspace-body">
        <header className="workspace-toolbar">
          <button type="button" ref={menuButton} className="icon-button menu-button" aria-label="Open navigation"
            aria-controls="navigation-drawer" aria-expanded={drawerOpen} onClick={() => {
              drawer.current?.showModal();
              setDrawerOpen(true);
              closeButton.current?.focus();
            }}>
            <PresentationIcon name="expand" />
          </button>
          <BrandLink brand={brand} href="/" />
          <ThemeSelector theme={theme} />
          {canReadSessions && <a className="btn btn-outline-secondary" href="/sessions">Active sessions</a>}
          {onSignOut && <>
            <a className="btn btn-outline-secondary" href="/change-password">Change password</a>
            <button type="button" className="btn btn-outline-secondary" onClick={onSignOut}>Sign out</button>
          </>}
        </header>
        <main className="workspace-content" id="main-content" tabIndex={-1}>
          {children ?? <section id="overview" tabIndex={-1} aria-label="Overview">
            <PageHeading>Project Slim workspace</PageHeading>
            <ContentPanel title="Your local workspace">
              <p>Build and verify your changes, find your local URL, or stop this isolated checkout.</p>
              <p><a href="#local-workflow">View the local workflow</a></p>
              <section className="workflow" id="local-workflow" tabIndex={-1} aria-labelledby="workflow-heading">
                <h3 id="workflow-heading">Local workflow</h3>
                <p>Replace <code>TASK-NNNNN</code> with the ID of your assigned checkout.</p>
                <p>In Pi, use the bound <code>fight_project</code> tool for status and stop. Outside Pi, use your
                  registered <code>fight-project</code> installation.</p>
                <dl>
                  <div><dt>Inspect the selected runtime</dt><dd><code>fight-project project-slim status TASK-NNNNN</code></dd></div>
                  <div><dt>Build and verify from the assigned checkout with web running</dt>
                    <dd><code>PROJECT_SLIM_TASK=TASK-NNNNN ./bin/build</code></dd></div>
                  <div><dt>Pause the selected runtime without removing named data</dt>
                    <dd><code>fight-project project-slim stop TASK-NNNNN</code></dd></div>
                </dl>
              </section>
            </ContentPanel>
          </section>}
        </main>
        <footer className="workspace-footer">Project Slim</footer>
      </div>
    </div>
  );
}

function AccountShell({ children }: { children: React.ReactNode }) {
  const { effective } = useSyncExternalStore(theme.subscribe, theme.getSnapshot);
  const brand = {
    name: 'Project Slim',
    logo: { src: effective === 'dark' ? fightMarkDark : fightMarkLight, alt: 'Fight logo' },
  };
  return (
    <BrandProvider brand={brand}>
      <AccountLinksProvider resolve={accountLinks}>
        <header className="workspace-toolbar">
          <BrandLink brand={brand} href="/" />
          <ThemeSelector theme={theme} />
        </header>
        <main>{children}</main>
      </AccountLinksProvider>
    </BrandProvider>
  );
}

type TableRestoration = { invalid: boolean } | undefined;

function LiveRoles({ session, authority, canRead, tableRestoration }: {
  session: AccountSession; authority: AuthorityState; canRead: boolean; tableRestoration: TableRestoration;
}) {
  const activeApply = useRef<(() => boolean) | undefined>(undefined);
  const [applying, setApplying] = useState<(() => boolean) | undefined>(undefined);
  const [outcome, setOutcome] = useState<{
    notice: AdministrationNotice; current: () => boolean; actorId: string; membership: boolean;
  }>();
  const actorId = authority.status === 'authenticated' ? authority.principal.userId : undefined;
  const canReadPermissions = evaluateAccess(authority, [{ kind: 'permissions', all: ['READ_PERMISSIONS'] }]) === 'allowed';
  const applyPending = applying?.() === true;
  const notice = outcome?.current() && outcome.actorId === actorId && (!outcome.membership || canReadPermissions)
    ? outcome.notice : undefined;

  useEffect(() => {
    if (authority.status === 'authenticated' && (!canRead || (outcome?.membership && !canReadPermissions))) {
      setOutcome(undefined);
    }
  }, [authority, canRead, canReadPermissions, outcome]);

  if (!canRead || !actorId) {
    return <section>
      <PageHeading>Roles</PageHeading>
      {authority.status === 'authenticated' ? <p role="alert">You do not have access to the Role catalog.</p>
        : <p role="status">{applyPending ? 'Waiting for the server to confirm the operation.' : 'Checking Role access…'}</p>}
      {session.authority.canRetry() && <button type="button" onClick={() => { void session.authority.load(); }}>Retry</button>}
    </section>;
  }

  return <RolesPage cache={session.authority} catalog={session.authorityCatalog} mutations={session.customRoles}
    notice={notice} applyPending={applyPending} locationRestoration={tableRestoration}
    onOutcome={(notice) => setOutcome({ notice, actorId, membership: false,
      current: session.authority.captureAuthenticationContext() })}
    beginPermissionApply={(current) => {
      if (activeApply.current?.()) return undefined;
      activeApply.current = current;
      setApplying(() => current);
      return (notice) => {
        if (activeApply.current !== current) return;
        activeApply.current = undefined;
        setApplying(undefined);
        if (notice && current()) setOutcome({ notice, current, actorId, membership: true });
      };
    }} />;
}

function SignedInWorkspace({ session, url, tableRestoration }: {
  session: AccountSession; url: URL; tableRestoration: TableRestoration;
}) {
  const authority = useAuthority(session.authority);
  const state = useSyncExternalStore(session.coordinator.subscribe, session.coordinator.getSnapshot);
  const signedIn = authority.status === 'authenticated' && state.status === 'authenticated';
  const { pathname, hash } = url;
  const changing = pathname === '/change-password';
  const passwordChanged = !signedIn && session.passwordChange.completed();
  const sessions = pathname === '/sessions';
  const roles = pathname === '/roles';
  const permissions = pathname === '/permissions';
  const users = isUsersPage(pathname);
  // Retain only the host's outcome state while live Role access is being checked.
  const refreshingRoles = roles && state.status === 'authenticated'
    && ['loading', 'stale', 'error'].includes(authority.status);
  const canReadRoles = evaluateAccess(authority, [{ kind: 'permissions', all: ['READ_ROLES'] }]) === 'allowed';
  const canReadPermissions = evaluateAccess(authority, [{ kind: 'permissions', all: ['READ_PERMISSIONS'] }]) === 'allowed';
  const canReadUsers = evaluateAccess(authority, [{ kind: 'permissions', all: ['READ_USERS'] }]) === 'allowed';
  const canReadSessions = evaluateAccess(authority, [{ kind: 'permissions', all: ['READ_OWN_SESSIONS'] }]) === 'allowed';
  const signOut = () => { void session.coordinator.logout(); };
  const showWorkspace = signedIn || refreshingRoles;
  useEffect(() => {
    if (signedIn) {
      session.passwordChange.clearCompletion();
      if (pathname === '/sign-in') navigate(new URL('/', url), true);
    } else if (changing && passwordChanged) {
      navigate(new URL('/sign-in', url), true);
    }
  }, [session, signedIn, changing, passwordChanged, pathname, url]);
  useEffect(() => {
    if (!showWorkspace || changing) return;
    const section = pathname === '/' && ['#overview', '#local-workflow'].includes(hash)
      ? document.getElementById(hash.slice(1)) : null;
    (section ?? document.getElementById(sessions ? 'sessions-heading' : 'main-content'))?.focus();
  }, [changing, sessions, showWorkspace, pathname, hash]);

  if (showWorkspace) {
    if (changing) return <AccountShell><PasswordChangePage service={session.passwordChange} schemas={session.schemas} /></AccountShell>;
    if (sessions) return (
      <AccountShell><OwnedSessionsPage service={session.sessions} cache={session.authority} logout={signOut} /></AccountShell>
    );
    return (
      <Workspace url={url} onSignOut={signOut} canReadSessions={canReadSessions} canReadRoles={canReadRoles}
        canReadPermissions={canReadPermissions} canReadUsers={canReadUsers}>
        {users ? <UsersPage key={pathname} cache={session.authority} service={session.users}
          detailId={userDetailId(pathname)} locationRestoration={tableRestoration}
          detailHref={usersHref} backHref={usersHref()} />
          : roles ? <LiveRoles session={session} authority={authority} canRead={canReadRoles} tableRestoration={tableRestoration} />
          : permissions ? <PermissionsPage cache={session.authority} catalog={session.authorityCatalog}
            locationRestoration={tableRestoration} /> : undefined}
      </Workspace>
    );
  }

  return (
    <AccountShell>
      {passwordChanged && <p role="status">Password changed. Sign in with your new password.</p>}
      {state.signOutUnconfirmed && <p role="alert">Local access was cleared. Server sign-out could not be confirmed.</p>}
      {state.status === 'unknown' || state.status === 'restoring' || state.status === 'conflict'
        ? <p role="status">Checking this browser’s session…</p>
        : state.status === 'authenticated'
          ? <p role="status">Checking workspace access… <button type="button" onClick={() => { void session.authority.load(); }}>Retry</button></p>
          : <LoginPage service={session.coordinator} schemas={session.schemas} />}
    </AccountShell>
  );
}

function AccountWorkspace({ url, tableRestoration }: { url: URL; tableRestoration: TableRestoration }) {
  const { session, retired } = useAccountSession(() => createAccountSession(runtime, () => ({
    clear() {},
    dispose() {},
  })));
  if (!usesAccountSession(url.pathname)) return null;
  if (session) return <SignedInWorkspace session={session} url={url} tableRestoration={tableRestoration} />;
  return <AccountShell><p role="status">{retired ? 'Reload this page to sign in again.' : 'Preparing sign in…'}</p></AccountShell>;
}

function Application() {
  const { url, tableRestoration } = useNavigation(accountEnabled);
  const sessionPage = accountEnabled && usesAccountSession(url.pathname);
  const [ownsSession, setOwnsSession] = useState(sessionPage);
  // Public entry pages do not restore a session, but must not remount an owner already in use.
  if (sessionPage && !ownsSession) setOwnsSession(true);
  if (!accountEnabled) return <Workspace url={url} />;

  return <>
    {ownsSession && <AccountWorkspace url={url} tableRestoration={tableRestoration} />}
    {!sessionPage && <AccountShell>{url.pathname === '/reset-password'
      ? <ResetRequestJourney runtime={runtime} /> : <NotFoundPage />}</AccountShell>}
  </>;
}

createRoot(document.getElementById('root')!).render(activation
  ? <AccountShell><ActivationJourney runtime={runtime} credential={credential} /></AccountShell>
  : resetCompletion
    ? <AccountShell><ResetCompletionJourney runtime={runtime} credential={resetCredential} /></AccountShell>
    : <Application />);
