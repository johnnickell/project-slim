import { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  BrandLink,
  PageHeading,
  PresentationIcon,
  ThemePreferenceStore,
  ThemeSelector,
  browserThemeEnvironment,
  type PresentationIconName,
} from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
import './workspace.css';

const brand = { name: 'Project Slim' };
const theme = new ThemePreferenceStore(browserThemeEnvironment());
const compactViewport = '(max-width: 860px)';
const destinations = [
  { id: 'overview', label: 'Overview', icon: 'dashboard' },
  { id: 'local-workflow', label: 'Local workflow', icon: 'details' },
] satisfies { id: string; label: string; icon: PresentationIconName }[];

function WorkspaceLinks({ current, onNavigate }: { current: string; onNavigate?: () => void }) {
  return (
    <nav aria-label="Primary" className="workspace-links">
      <details open>
        <summary>Workspace</summary>
        <ul>
          {destinations.map(({ id, label, icon }) => (
            <li key={id}>
              <a href={`#${id}`} aria-current={current === id ? 'location' : undefined} onClick={onNavigate}>
                <PresentationIcon name={icon} /> {label}
              </a>
            </li>
          ))}
        </ul>
      </details>
    </nav>
  );
}

function currentDestination() {
  return location.hash === '#local-workflow' ? 'local-workflow' : 'overview';
}

function Workspace() {
  const [current, setCurrent] = useState(currentDestination);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const drawer = useRef<HTMLDialogElement>(null);
  const closeButton = useRef<HTMLButtonElement>(null);
  const wideRail = useRef<HTMLElement>(null);
  const menuButton = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    const viewport = matchMedia(compactViewport);
    const syncDestination = () => setCurrent(currentDestination());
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
    window.addEventListener('hashchange', syncDestination);
    viewport.addEventListener('change', moveFocus);
    return () => {
      window.removeEventListener('hashchange', syncDestination);
      viewport.removeEventListener('change', moveFocus);
    };
  }, []);

  const closeDrawer = () => drawer.current?.close();

  return (
    <div className="slim-workspace">
      <a className="skip-link" href="#main-content">Skip to content</a>
      <aside className="desktop-rail" ref={wideRail}>
        <BrandLink brand={brand} href="/" />
        <WorkspaceLinks current={current} />
      </aside>
      <dialog id="navigation-drawer" className="navigation-drawer" ref={drawer} aria-label="Application navigation"
        onClose={() => setDrawerOpen(false)}>
        <div className="drawer-heading">
          <BrandLink brand={brand} href="/" />
          <button type="button" ref={closeButton} className="icon-button" aria-label="Close navigation" onClick={closeDrawer}>
            <PresentationIcon name="collapse" />
          </button>
        </div>
        <WorkspaceLinks current={current} onNavigate={closeDrawer} />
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
        </header>
        <main className="workspace-content" id="main-content" tabIndex={-1}>
          <section className="welcome" id="overview" tabIndex={-1} aria-label="Overview">
            <p className="workspace-eyebrow">DEVELOPER WORKSPACE</p>
            <PageHeading>Welcome to Project Slim</PageHeading>
            <p>Your local Slim workspace is ready to explore. Use the navigation to find the commands for building, checking and stopping this checkout.</p>
            <a className="workflow-link" href="#local-workflow">View the local workflow <PresentationIcon name="next" /></a>
          </section>
          <section className="workflow" id="local-workflow" tabIndex={-1} aria-labelledby="workflow-heading">
            <h2 id="workflow-heading">Local workflow</h2>
            <p>Run these commands from your selected checkout.</p>
            <dl>
              <div><dt>Find the loopback URL</dt><dd><code>./bin/runtime docker compose ps</code></dd></div>
              <div><dt>Rebuild and verify your changes</dt><dd><code>./bin/build</code></dd></div>
              <div><dt>Stop this isolated checkout</dt><dd><code>./bin/down --worktree "$PWD"</code></dd></div>
            </dl>
          </section>
        </main>
        <footer className="workspace-footer">Project Slim · Local development</footer>
      </div>
    </div>
  );
}

createRoot(document.getElementById('root')!).render(<Workspace />);
