"""Resolve exact Git registrations and both supported runtime locations."""
import hashlib
import json
from pathlib import Path
import stat

from .resources import Hold, registrations, require, text, write_private


def identity(safe, checkout):
    return 'fight-wt-' + hashlib.sha256((str(safe) + '\0' + str(checkout)).encode()).hexdigest()[:12]


def path_stat(path):
    try:
        return path.lstat()
    except FileNotFoundError:
        return None
    except OSError as error:
        raise Hold('Worktree/runtime path visibility unavailable: ' + str(path)) from error


def directory(path):
    require(path.is_absolute() and path.resolve() == path, 'Aliased worktree/runtime path: ' + str(path))
    for part in (path, *path.parents):
        info = path_stat(part)
        require(info is None or stat.S_ISDIR(info.st_mode),
                'Aliased or non-directory worktree/runtime path: ' + str(part))
    return path


def external(safe):
    return safe.parent / '.worktrees' / safe.name


def external_source(safe, checkout):
    return checkout.parent == external(safe) / 'source'


def locations(safe, checkout, project):
    legacy = directory(safe / 'var/worktrees' / project)
    sibling = directory(external(safe) / 'runtime' / project)
    cache = directory(safe / '.runs/compose' / project)
    old = legacy.exists() or cache.exists()
    require(not sibling.exists() or (not old and external_source(safe, checkout)),
            'Competing runtime state or external runtime without its source slot')
    if checkout == safe or old or not external_source(safe, checkout):
        return legacy, cache
    return sibling, directory(sibling / 'compose')


def directory_identity(path):
    info = directory(path).lstat()
    return [info.st_dev, info.st_ino]


def locator(safe, checkout, project, state):
    path = state / 'locator.json'
    info = path_stat(path)
    if info is None:
        return None
    require(stat.S_ISREG(info.st_mode), 'Invalid runtime locator file: ' + str(path))
    data = json.loads(path.read_text())
    require(isinstance(data, dict) and data.get('path') == str(checkout) and data.get('project') == project
            and isinstance(data.get('branch'), str), 'Locator identity mismatch')
    legacy_fields = {'path', 'branch', 'project'}
    if set(data) != legacy_fields or state != safe / 'var/worktrees' / project:
        require(set(data) == legacy_fields | {'main', 'runtime', 'identity'}
                and data['main'] == str(safe) and data['runtime'] == str(state)
                and data['identity'] == directory_identity(state), 'Replaced or moved runtime state: ' + str(state))
    branch = data['branch']
    if branch:
        text(['git', 'check-ref-format', 'refs/heads/' + branch], safe)
    return {'path': data['path'], 'branch': branch}


def pin(safe, checkout, project, state, entry):
    current = locator(safe, checkout, project, state)
    require(checkout == safe or current is not None or not state.exists() or not any(state.iterdir()),
            'Generated runtime state has no locator: ' + str(state))
    state.mkdir(parents=True, exist_ok=True, mode=0o700)
    data = {**entry, 'project': project}
    if checkout != safe:
        data.update(main=str(safe), runtime=str(state), identity=directory_identity(state))
    if current != entry or json.loads((state / 'locator.json').read_text()) != data:
        write_private(state / 'locator.json', json.dumps(data) + '\n', staging_dir=state.parent)


def resolve(root, selector=None, removed=False):
    common = directory(Path(text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], root)))
    entries = registrations(root)
    primary = [entry for entry in entries if Path(entry['path']) / '.git' == common]
    require(len(primary) == 1, 'Expected one canonical primary checkout for the Git common directory')
    safe = directory(Path(primary[0]['path']))
    if selector is None or selector == str(safe):
        return safe, safe, safe.name, primary[0]
    if Path(selector).is_absolute():
        require(str(directory(Path(selector))) == selector, 'Expected exact canonical worktree path')
    found = [entry for entry in entries if selector in
             (entry['path'], entry['branch'], Path(entry['path']).name)]
    require(len(found) <= 1, 'Ambiguous worktree; use the exact registered path')
    if found and found[0] == primary[0]:
        return safe, safe, safe.name, primary[0]
    require(found or (removed and Path(selector).is_absolute()),
            'Expected a registered worktree or exact retired absolute path')
    checkout = directory(Path(found[0]['path'] if found else selector))
    project = identity(safe, checkout)
    state, _ = locations(safe, checkout, project)
    located = locator(safe, checkout, project, state)
    if found:
        marker = checkout / '.git'
        require(marker.is_file() and not marker.is_symlink(), 'Linked Git marker missing or aliased')
        git_dir = directory(Path(text(['git', 'rev-parse', '--absolute-git-dir'], checkout)))
        backlink = git_dir / 'gitdir'
        require(git_dir.parent == common / 'worktrees' and backlink.is_file() and not backlink.is_symlink()
                and (git_dir / backlink.read_text().rstrip('\n')).resolve(strict=True) == marker
                and text(['git', 'rev-parse', '--show-toplevel'], checkout) == str(checkout),
                'Linked checkout belongs to a different Git registration')
        return safe, checkout, project, found[0]
    require(path_stat(checkout) is None, 'Unregistered source path is occupied; inspect partial effects')
    require(located is not None or checkout.parent == safe / '.runs/worktrees' or external_source(safe, checkout),
            'Retired path requires a locator or an exact reserved source slot')
    return safe, checkout, project, located
