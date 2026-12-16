"""Explicit checkout-scoped Compose operations; shared caches are never pruned."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import sys

from .preparation import directory, directory_identity, external_source, locations, locator, path_stat, pin, resolve
from .resources import Hold, native_ids, query, require, run, text, write_private


def configuration(root):
    return json.loads((root / 'etc/local-tooling.json').read_text())


def environment():
    return {key: value for key, value in os.environ.items() if not key.startswith('COMPOSE_')}


def selected(root, selector=None, main=False, removed=False):
    if selector is None and not main:
        selector = text(['git', 'rev-parse', '--show-toplevel'], root)
    safe, checkout, project, entry = resolve(root, selector, removed)
    isolated = checkout != safe
    if not isolated:
        require(not main or selector is None, 'Omit --worktree to select main')
        project = configuration(safe)['project']
    return safe, checkout, project, entry, isolated


def output_root(safe, checkout, state):
    if external_source(safe, checkout) and state != safe / 'var/worktrees' / state.name:
        return directory(state / 'output')
    return checkout


def compose(root, selector=None, main=False):
    safe, checkout, project, entry, isolated = selected(root, selector, main)
    require(checkout.is_dir(), 'Selected source is absent')
    state, _ = locations(safe, checkout, project)
    outputs = output_root(safe, checkout, state)
    config = configuration(checkout)
    mutable = ((checkout, 'vendor'), (checkout, 'client/node_modules'), (outputs, 'var'), (outputs, 'public/build'))
    for owner, relative in mutable:
        base = directory(owner / relative)
        if base.exists():
            for parent, directories, files in os.walk(base, followlinks=False):
                for name in directories + files:
                    path = Path(parent) / name
                    require(not path.is_symlink() or path.resolve().is_relative_to(owner),
                            'Mutable-tree symlink escapes this checkout')
    env = environment()
    env.update({key: value.format(project=project, checkout=checkout, uid=os.getuid(), gid=os.getgid())
                for key, value in config.get('environment', {}).items()})
    env['FIGHT_CHECKOUT'] = str(checkout)
    env['FIGHT_PROJECT'] = project
    env['FIGHT_UID'] = str(os.getuid())
    env['FIGHT_GID'] = str(os.getgid())
    # Keep explicit configuration independent of ambient overrides and .env discovery.
    args = ['docker', 'compose', '--project-directory', str(checkout), '--project-name', project,
            '--env-file', str(checkout / '.env') if not isolated and (checkout / '.env').is_file() else '/dev/null',
            '--file', str(checkout / 'compose.yaml')]
    # An explicitly started profile service still needs checkout labels and private volumes.
    model = query([*args, '--profile', '*', 'config', '--format=json'], checkout, env)
    require(not any(value.get('external') for group in ('volumes', 'networks')
                    for value in model.get(group, {}).values()), 'Shared external resources require a separate operator')
    services = {}
    common = Path(text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], checkout))
    for name, value in model['services'].items():
        settings = {'labels': {'io.fight.checkout': str(checkout)}}
        if value.get('build'):
            settings['image'] = project + '-' + name
        if isolated and value.get('ports'):
            settings['ports'] = '!override ' + json.dumps([
                {'target': port['target'], 'published': '0', 'host_ip': '127.0.0.1',
                 'protocol': port.get('protocol', 'tcp')} for port in value['ports']])
        mounts = []
        for mount in value.get('volumes', []):
            if mount['type'] == 'bind':
                source = Path(mount['source'])
                require(source.resolve() == source and source.is_relative_to(checkout),
                        'Source configuration references aliased storage or storage outside this checkout')
        if outputs != checkout and any(m['type'] == 'bind' and m['source'] == str(checkout)
                                      and m['target'] == '/app' for m in value.get('volumes', [])):
            for relative in ('var', 'public/build'):
                covered = directory(checkout / relative)
                require(not covered.exists() or not any(covered.iterdir()),
                        'Source output would be hidden by sibling runtime mount: ' + str(covered))
                mounts.append({'type': 'bind', 'source': str(outputs / relative), 'target': '/app/' + relative,
                               'bind': {'create_host_path': False}})
        if config.get('mount_git', True) and (checkout / '.git').is_file():
            mounts.append({'type': 'bind', 'source': str(common), 'target': str(common), 'read_only': True})
        if mounts:
            settings['volumes'] = mounts
        services[name] = settings
    override = ['services:']
    for name, settings in services.items():
        override.append('  ' + name + ':')
        for key, value in settings.items():
            override.append('    ' + key + ': ' + (value if key == 'ports' else json.dumps(value)))
    for group in ('volumes', 'networks'):
        if model.get(group):
            override.append(group + ':')
            for name in model[group]:
                override += ['  ' + name + ':', '    name: ' + json.dumps(project + '_' + name),
                             '    labels: ' + json.dumps({'io.fight.checkout': str(checkout)})]
    guard(safe, checkout, project)
    require(locations(safe, checkout, project)[0] == state, 'Runtime location changed during preparation')
    pin(safe, checkout, project, state, entry)
    if outputs != checkout:
        for relative in ('var', 'public/build'):
            directory(outputs / relative).mkdir(parents=True, exist_ok=True, mode=0o700)
    write_private(state / 'override.yaml', '\n'.join(override) + '\n', staging_dir=state.parent)
    args += ['--file', str(state / 'override.yaml')]
    return args, env, (safe, checkout, project, entry, isolated)


def container_inventory(root):
    # Concurrent unrelated --rm jobs may disappear between native list/inspect.
    # Retry only after a fresh list proves that exact race; an unchanged failing
    # inventory remains an error, never evidence of absence.
    for attempt in range(3):
        ids = text(['docker', 'ps', '-aq', '--no-trunc'], root).splitlines()
        try:
            return query(['docker', 'container', 'inspect', *ids], root) if ids else []
        except Hold:
            current = text(['docker', 'ps', '-aq', '--no-trunc'], root).splitlines()
            require(set(ids) != set(current), 'Docker container inventory unavailable')
    raise Hold('Docker container inventory changed repeatedly; retry after concurrent jobs finish')


def guard(root, checkout, project):
    containers = container_inventory(root)
    owned = set()
    for container in containers:
        labels = container['Config'].get('Labels') or {}
        if labels.get('com.docker.compose.project') != project:
            continue
        require(labels.get('io.fight.checkout') == str(checkout), 'Unknown/foreign project container; retain it')
        require(all(Path(m['Source']).resolve() == checkout for m in container['Mounts']
                    if m['Type'] == 'bind' and m['Destination'] == '/app'), 'Project container mounts another checkout')
        owned.add(container['Id'])
    qualified = {'containers': owned, 'volumes': {}, 'networks': {}}
    for kind in ('volumes', 'networks'):
        for resource in native_ids(root, kind, project):
            value = query(['docker', kind[:-1], 'inspect', resource], root)[0]
            labels = value.get('Labels') or {}
            identity = value['Name'] if kind == 'volumes' else value['Id']
            require(labels.get('com.docker.compose.project') == project and
                    labels.get('io.fight.checkout') == str(checkout) and
                    (identity == resource if kind == 'volumes' else identity.startswith(resource)),
                    'Unknown/foreign project ' + kind + '; retain it')
            if kind == 'volumes':
                require(not any(c['Id'] not in owned and any(m.get('Name') == value['Name']
                        for m in c['Mounts']) for c in containers), 'Volume has a foreign/stopped consumer')
            else:
                require(not any(c['Id'] not in owned and any(n.get('NetworkID') == value['Id']
                        for n in c['NetworkSettings']['Networks'].values()) for c in containers),
                        'Network has a foreign/stopped consumer')
            qualified[kind][resource] = identity
    return qualified


def image_tags(root, project):
    expected = {project + '-' + role + ':latest' for role in configuration(root).get('images', [])}
    return expected & set(text(['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}'], root).splitlines())


def down(root, selector=None):
    selection = selected(root, selector, main=True, removed=True)
    safe, checkout, project, entry, isolated = selection
    state, _ = locations(safe, checkout, project)
    original = directory_identity(state) if path_stat(state) is not None else None
    located = locator(safe, checkout, project, state)
    guard(safe, checkout, project)
    if not any(native_ids(safe, kind, project) for kind in ('containers', 'networks', 'volumes')) and not (isolated and image_tags(safe, project)):
        print('Runtime already absent; shared images and caches retained', flush=True)
        return
    require(entry is not None, 'Native project resources remain without an exact registration or runtime locator')
    legacy = configuration(safe).get('legacy_down', [])
    if legacy:
        run([*legacy, str(checkout)], safe)
    require(selected(root, selector, main=True, removed=True) == selection and
            locations(safe, checkout, project)[0] == state and
            locator(safe, checkout, project, state) == located and
            (directory_identity(state) if path_stat(state) is not None else None) == original,
            'Runtime locator or directory identity changed before teardown; resources retained')
    # A source-free model uses native project labels for orphan discovery. No secrets or live source needed.
    pin(safe, checkout, project, state, entry)
    pinned = directory_identity(state)

    def runtime_state():
        require(locations(safe, checkout, project)[0] == state and
                path_stat(state) is not None and directory_identity(state) == pinned and
                locator(safe, checkout, project, state) == entry,
                'Runtime locator or directory identity changed during teardown; remaining resources retained')

    cleanup = state / 'down.json'
    write_private(cleanup, json.dumps({'services': {}, 'name': project}) + '\n', staging_dir=state.parent)
    command = ['docker', 'compose', '--project-directory', str(state), '--project-name', project,
               '--env-file', '/dev/null', '--file', str(cleanup), 'down', '--remove-orphans']
    if isolated:
        command.append('--volumes')
    guard(safe, checkout, project)
    runtime_state()
    run(command, safe, env=environment())
    # Native Compose omits labeled plain `docker run` jobs such as docs previews.
    # Use only the full IDs from the ownership check; observe again after stop.
    for action in ('stop', 'rm'):
        runtime_state()
        remaining = sorted(guard(safe, checkout, project)['containers'])
        if not remaining:
            break
        runtime_state()
        run(['docker', 'container', action, *remaining], safe)
    # Empty models cannot enumerate declared volumes/networks: retire remaining exact native objects.
    for kind in ('networks', 'volumes'):
        if kind == 'volumes' and not isolated:
            continue
        for resource in native_ids(safe, kind, project):
            qualified = guard(safe, checkout, project)[kind]
            require(resource in qualified, 'Project ' + kind + ' changed before removal; remaining resources retained')
            exact = qualified[resource]
            runtime_state()
            run(['docker', kind[:-1], 'rm', exact], safe)
    for kind in ('containers', 'networks', 'volumes'):
        if kind != 'volumes' or isolated:
            require(not native_ids(safe, kind, project), 'Remaining project resources: ' + kind)
    if isolated:
        for tag in sorted(image_tags(root, project)):
            runtime_state()
            run(['docker', 'image', 'rm', tag], safe)
        require(not image_tags(root, project), 'Remaining task image tags')
    runtime_state()
    print('Runtime retired; shared images and build caches retained', flush=True)


def main(root):
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('up', 'down', 'docker', 'inspect', 'finish', 'image-name'))
    parser.add_argument('--worktree')
    parser.add_argument('--build-only', action='store_true')
    parser.add_argument('--task', help='Actual TASK identity for an enrolled new worktree')
    parser.add_argument('--outcome')
    parser.add_argument('--published-oid')
    parser.add_argument('--pr')
    args, argv = parser.parse_known_args()
    if args.action == 'image-name':
        require(len(argv) == 1 and argv[0].replace('-', '').isalnum(), 'Expected one image role')
        print(selected(root, args.worktree)[2] + '-' + argv[0])
        return 0
    if args.action == 'down':
        require(not argv, 'Unexpected down arguments')
        down(root, args.worktree)
        return 0
    if args.action == 'finish':
        require(not argv and args.worktree and args.outcome and args.published_oid and args.pr,
                'finish requires --worktree, --outcome, --published-oid and --pr')
        from .worktrunk import remove
        from .publication import published
        def delivery(safe, checkout, ref, state_paths):
            outcome = Path(args.outcome).absolute()
            require(outcome == outcome.resolve() and outcome.is_file(),
                    'Record the final outcome at an existing canonical file path first')
            # Compare directory identities as well as spelling on case-insensitive filesystems.
            require(not any(parent.samefile(path) for path in (checkout, *state_paths) if path.exists()
                            for parent in outcome.parents),
                    'Record final outcomes outside disposable source, runtime and Compose cache first')
            published({'safe': str(safe), 'ref': ref}, args.published_oid, ref, args.pr)
        return remove(root, args.worktree, args.published_oid, delivery)
    if args.action == 'inspect':
        require(not argv, 'Unexpected inspect arguments')
        safe, checkout, project, entry, _ = selected(root, args.worktree)
        state, _ = locations(safe, checkout, project)
        guard(safe, checkout, project)
        print(json.dumps({'checkout': str(checkout), 'project': project, 'branch': entry['branch'],
            'head': text(['git', 'rev-parse', 'HEAD'], checkout), 'runtime': str(state),
            'locator': str(state / 'locator.json') if locator(safe, checkout, project, state) else None,
            'resources': {kind: native_ids(safe, kind, project) for kind in ('containers', 'networks', 'volumes')}}))
        return 0
    if args.action == 'docker' and argv[:1] != ['compose']:
        if argv[:1] == ['ps']:
            safe, checkout, project, entry, isolated = selected(root, args.worktree)
            guard(safe, checkout, project)
            argv = ['ps', '--filter', 'label=com.docker.compose.project=' + project, *argv[1:]]
        if argv[:1] == ['run']:
            safe, checkout, project, entry, isolated = selected(root, args.worktree)
            guard(safe, checkout, project)
            options = ['--label', 'com.docker.compose.project=' + project,
                       '--label', 'io.fight.checkout=' + str(checkout)]
            if configuration(root).get('mount_git', True) and (checkout / '.git').is_file():
                common = text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], checkout)
                options += ['--mount', 'type=bind,source=' + common + ',target=' + common + ',readonly']
            argv = ['run', *options, *argv[1:]]
        return subprocess.run(['docker', *argv], cwd=root).returncode
    command, env, selection = compose(root, args.worktree, main=args.action == 'up')
    safe, checkout, project, entry, isolated = selection
    if args.action == 'up':
        require(not argv, 'Unexpected up arguments')
        provider, registered = None, None
        if configuration(root).get('https_preview'):
            from .ingress_client import ensure
            provider, registered = ensure(safe, checkout, args.task)
        prepare = configuration(checkout).get('startup', [])
        outputs = output_root(safe, checkout, locations(safe, checkout, project)[0])
        for name in configuration(checkout).get('directories', []):
            directory(outputs / name).mkdir(parents=True, exist_ok=True)
        if prepare:
            run(prepare, checkout, env=env)
        # Local gate evidence binds the immutable image ID. Avoid timestamped
        # attestation indexes replacing that ID when all executable layers match.
        run([*command, 'build', '--pull'], checkout,
            env={**env, 'BUILDX_NO_DEFAULT_ATTESTATIONS': '1'})
        setup = configuration(checkout).get('setup', [])
        if setup:
            run(setup, checkout, env=env)
        if not args.build_only:
            run([*command, 'up', '--detach', '--no-build', '--wait', '--wait-timeout', '120'], checkout, env=env)
            if registered is not None:
                from .ingress_client import preview
                preview(provider, safe, checkout)
            print('Compose ready: ' + project + '; inspect published ports with ./bin/runtime docker compose ps', flush=True)
    else:
        return subprocess.run([*command, *argv[1:]], cwd=checkout, env=env).returncode
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main(Path.cwd().resolve()))
    except (Hold, OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        print('Runtime incomplete: ' + str(error), file=sys.stderr)
        sys.exit(1)
