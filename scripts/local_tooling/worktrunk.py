"""Guard native Worktrunk removal independently of disposable Docker teardown."""
import json
from pathlib import Path
import shutil
import subprocess

from .preparation import directory_identity, locations, locator, path_stat, resolve
from .resources import native_ids, query, registrations, require, run, text


DOWN_HOOK = '{{ primary_worktree_path }}/bin/down --worktree {{ worktree_path }}'


def removal_hooks(safe, checkout, *, runtime_free_fixture=False):
    """Inspect effective hooks; runtime-free fixtures admit no removal hooks"""
    for directory in dict.fromkeys((safe, checkout)):
        for phase in ('pre-remove', 'post-remove'):
            hooks = query(['wt', 'hook', 'show', phase, '--format=json'], directory)
            require(isinstance(hooks, list), 'Worktrunk hook inventory unavailable')
            require(all(not runtime_free_fixture and isinstance(hook, dict) and phase == 'pre-remove' and
                        hook.get('type') == phase and hook.get('source') == 'project' and
                        hook.get('name') == 'runtime' and hook.get('template') == DOWN_HOOK
                        for hook in hooks),
                    'Unqualified Worktrunk ' + phase + ' hook in ' +
                    ('canonical' if directory == safe else 'target') +
                    ' context; source retained, ' +
                    ('runtime absence qualified' if runtime_free_fixture else 'Docker teardown completed'))


def remove(root, selector, expected_oid, delivery=None, *, runtime_free_fixture=False):
    """Qualify runtime, then one non-force native removal for delivery or owned fixtures

    Application paths run public Docker teardown first. Explicit runtime-free
    qualification fixtures instead require absent declarations, state and native
    resources; missing bin/down alone is never proof. This mode cannot deliver a
    published subject or remove a QA-purpose checkout and admits no removal hooks.
    The delivery callback receives the exact source and removable runtime/cache paths.
    Without delivery, fixtures need canonical ancestry. Caller ownership and
    live-source qualification remain required.
    """
    safe, checkout, project, entry = resolve(root, selector, removed=True)
    require(root == safe, 'Run source removal from canonical safe checkout')
    require(checkout != safe and checkout != Path.cwd().resolve(), 'Main/current checkout is never disposable')
    state, cache = locations(safe, checkout, project)
    paths = (state,) if cache == state / 'compose' else (state, cache)
    require(not runtime_free_fixture or delivery is None,
            'Runtime-free fixture mode cannot replace delivery or QA runtime teardown')

    def teardown():
        if not runtime_free_fixture:
            # Application source/publication holds cannot suppress public down.
            run([safe / 'bin/down', '--worktree', str(checkout)], safe)
            return
        require(not text(['git', 'remote'], safe),
                'Runtime-free fixture must be a local generated repository without remotes')
        for directory in dict.fromkeys((safe, checkout)):
            for name in ('bin/down', 'compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'):
                path = directory / name
                require(not path.exists() and not path.is_symlink(),
                        'Runtime-free fixture has an application lifecycle declaration; use its owning teardown')
        for path in paths:
            require(not path.exists() and not path.is_symlink(),
                    'Runtime-free fixture has generated runtime state; use its owning teardown')
        for kind in ('containers', 'volumes', 'networks'):
            require(not native_ids(safe, kind, project),
                    'Runtime-free fixture has native project ' + kind + '; use its owning teardown')
        tags = text(['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}'], safe).splitlines()
        require(not any(tag.startswith(project + '-') for tag in tags),
                'Runtime-free fixture has task image tags; use its owning teardown')
        builders = text(['docker', 'buildx', 'ls', '--format', '{{.Name}}'], safe).splitlines()
        cache = text(['docker', 'volume', 'ls', '-q', '--filter',
                      'name=^buildx_buildkit_' + project + '0_state$'], safe)
        require(project not in builders and not cache,
                'Runtime-free fixture has a task builder/cache; use its owning teardown')

    def directory_ids(paths):
        return {path: directory_identity(path) for path in paths if path_stat(path) is not None}

    original_runtime = directory_ids(paths)
    original_locator = locator(safe, checkout, project, state)
    original_source = directory_ids((checkout,))
    teardown()
    require(locations(safe, checkout, project) == (state, cache), 'Runtime layout changed during teardown')
    located = locator(safe, checkout, project, state)
    pinned = directory_ids(paths)
    require((original_locator is None or original_locator == located) and
            all(pinned.get(path) == identity for path, identity in original_runtime.items()),
            'Runtime locator or directory identity changed during teardown; configuration retained')
    require(directory_ids((checkout,)) == original_source, 'Source directory identity changed during teardown')
    require(not pinned or located == entry and located is not None,
            'Unlocated or changed generated configuration remains; inspect exact state')
    if entry is None:
        require(path_stat(checkout) is None and
                str(checkout) not in [value['path'] for value in registrations(safe)],
                'No locator; original source path/registration must remain absent')
        print(json.dumps({'project': project, 'eligible_closeout': True, 'already_absent': True,
                          'source_absent': True, 'registration_absent': True, 'runtime_absent': True,
                          'config_absent': True, 'branch_outcome': 'not_observed'}))
        return 0
    branch = entry['branch']
    require(not runtime_free_fixture or not branch.startswith('qa/'),
            'Runtime-free fixture mode cannot remove a QA-purpose ref')
    ref = 'refs/heads/' + branch if branch else None
    require(not delivery or ref is not None, 'Published teardown requires an exact branch locator')
    present = str(checkout) in [value['path'] for value in registrations(safe)]
    require(present == bool(original_source), 'Source path/registration mismatch; inspect partial effects')

    def ref_oid():
        rows = text(['git', 'for-each-ref', '--format=%(refname) %(objectname)', ref], safe).splitlines() if ref else []
        return next((row.split()[1] for row in rows if row.split()[0] == ref), '')

    from .source import check_host, check_mounts

    def runtime_state():
        require(locations(safe, checkout, project) == (state, cache) and
                locator(safe, checkout, project, state) == located and
                directory_ids(paths) == pinned,
                'Runtime locator or directory identity changed; configuration retained')
        for name in ('locator.json.tmp', 'override.yaml.tmp', 'down.json.tmp'):
            residue = state / name
            require(path_stat(residue) is None, 'Unqualified legacy write residue retained: ' + str(residue))

    def consumers(include_source):
        current = ([checkout] if include_source else []) + list(pinned)
        if current:
            check_mounts(current, safe)
            for path in current:
                check_host(path, safe)

    def runtime_absent():
        if runtime_free_fixture:
            teardown()
            return
        from .runtime import image_tags
        for kind in ('containers', 'volumes', 'networks'):
            require(not native_ids(safe, kind, project), 'Project resources reappeared: ' + kind)
        require(not image_tags(safe, project), 'Task image tags reappeared')

    def complete(branch_outcome='already_absent'):
        def postconditions():
            entries = registrations(safe)
            require(path_stat(checkout) is None and
                    not any(value['path'] == str(checkout) or (branch and value['branch'] == branch)
                            for value in entries),
                    'Worktrunk retained/recreated source or registered owner; inspect actual outcome, never force')
            require(ref_oid() == (expected_oid if branch_outcome == 'retained_unmerged' else ''),
                    'Worktrunk ref postcondition changed; source/config closeout incomplete')

        postconditions()
        # Recheck runtime after native removal, pinned to the original path.
        # Runtime-free inspection never creates or disposes application state.
        teardown()
        runtime_state()
        runtime_absent()
        consumers(False)
        runtime_state()
        postconditions()
        # Keep the locator available until other generated paths are retired.
        for path in reversed(paths):
            if path in pinned:
                require(directory_identity(path) == pinned[path], 'Runtime directory replaced before removal')
                shutil.rmtree(path)
        print(json.dumps({'project': project, 'eligible_closeout': True, 'source_absent': True,
                          'registration_absent': True, 'runtime_absent': True, 'config_absent': True,
                          'ref': ref, 'branch_outcome': branch_outcome,
                          'retained_oid': expected_oid if branch_outcome == 'retained_unmerged' else None}))
        return 0

    if not present and not ref_oid():
        if delivery:
            delivery(safe, checkout, ref, paths)
        else:
            run(['git', 'merge-base', '--is-ancestor', expected_oid, 'HEAD'], safe)
        return complete()

    def source_state():
        entries = registrations(safe)
        if present:
            require(directory_ids((checkout,)) == original_source, 'Source directory identity changed before removal')
            current = next((value for value in entries if value['path'] == str(checkout)), None)
            require(current == entry and resolve(safe, str(checkout))[3] == entry,
                    'Source registration changed before removal')
            require(text(['git', 'rev-parse', 'HEAD'], checkout) == expected_oid,
                    'Source OID changed; unique work retained')
            require(not text(['git', 'status', '--porcelain', '--untracked-files=all'], checkout),
                    'Dirty/unique source retained')
            if delivery is None:
                require(not text(['git', 'ls-files', '--others', '--ignored', '--exclude-standard'], checkout),
                        'Ignored/private output remains; dispose only known temporary output after consumers end')
        else:
            require(path_stat(checkout) is None and
                    not any(value['path'] == str(checkout) for value in entries),
                    'Absent source path/registration changed before removal')
            require(not any(value['branch'] == branch for value in entries),
                    'Surviving ref is checked out in a registered worktree; source/ref retained')
        if ref:
            require(text(['git', 'rev-parse', ref], safe) == expected_oid,
                    'Exact source ref/OID changed; unique work retained')
        if not delivery:
            # Interrupted native removal may leave only the exact fixture ref.
            # The same canonical ancestry proof applies with or without source.
            run(['git', 'merge-base', '--is-ancestor', expected_oid, 'HEAD'], safe)

    source_state()
    if delivery:
        delivery(safe, checkout, ref, paths)
    # Qualify installed capabilities rather than an equality-version gate. --yes
    # on remove is per-invocation consent, NOT `config approvals add --yes`.
    help_text = text(['wt', 'remove', '--help'], safe)
    require(all(option in help_text for option in ('--yes', '--foreground', '--format')),
            'Installed Worktrunk lacks qualified noninteractive removal support')
    runtime_state()
    consumers(present)
    source_state()
    # Re-read complete effective pre/post hooks in BOTH contexts immediately before
    # the native effect, using the same inherited config/environment as removal.
    removal_hooks(safe, checkout if present else safe, runtime_free_fixture=runtime_free_fixture)
    # Runtime/hook inventory is native work too: recheck source ownership last.
    if delivery:
        delivery(safe, checkout, ref, paths)
    runtime_absent()
    consumers(present)
    source_state()
    runtime_state()
    target = str(checkout) if present else branch
    require(target, 'No exact native removal target')
    result = subprocess.run(['wt', 'remove', '--foreground', '--format=json', '--yes', '--', target],
                            cwd=safe, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, text=True, timeout=120)
    require(result.returncode == 0, 'Worktrunk removal failed; inspect partial effects without force')
    # Exit zero alone includes declined/raced/failed native ref effects. Admit
    # only the exact foreground result and separately prove live postconditions.
    results = json.loads(result.stdout)
    require(isinstance(results, list) and len(results) == 1 and isinstance(results[0], dict),
            'Unknown Worktrunk removal result; inspect partial effects')
    actual = results[0]
    require(actual.get('kind') == ('worktree' if present else 'branch_only') and
            actual.get('branch') == branch and actual.get('branch_checked_out_at', 'unknown') is None and
            (actual.get('path') == str(checkout) if present else
             actual.get('detached_worktree', 'unknown') is None and isinstance(actual.get('pruned'), bool)) and
            actual.get('branch_outcome') in ('deleted', 'retained_unmerged'),
            'Unqualified Worktrunk removal outcome; inspect actual source/ref/registration, never force')
    return complete(actual['branch_outcome'])
