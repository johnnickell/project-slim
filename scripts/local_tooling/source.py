"""Source-removal guards, independent of explicit disposable Docker teardown."""
import json
import os
import re
from pathlib import Path, PurePosixPath
import stat
import subprocess
import sys

from .resources import Hold, require, text
from .runtime import container_inventory


ACL_BATCH_SIZE = 64
PLAIN_MODE_BITS = rb'[rwxstST-]{9}@?'
PLAIN_LISTING = re.compile(rb'([dl-])' + PLAIN_MODE_BITS +
                           rb' +[0-9]+ +[0-9]+ +[0-9]+ +[0-9]+ +[A-Z][a-z]{2} +[0-9]{1,2}'
                           rb' +(?:[0-9]{2}:[0-9]{2}|[0-9]{4}) (.+)')


def parent_mount_unused(container, mount, checkout, source, safe):
    """Qualify parent-only exposure without stopping unrelated application services"""
    target = str(PurePosixPath(mount['Destination']) / checkout.relative_to(source))
    require(container['State']['Running'], 'Parent source mount requires live consumer qualification')
    configured = json.dumps({key: container['Config'].get(key) for key in ('WorkingDir', 'Entrypoint', 'Cmd')})
    require(target not in configured, 'Container configuration consumes candidate source')
    # Use the configured container identity: root without ptrace capabilities
    # can have less /proc visibility than the application user. Check every
    # process and retain source if any inspection remains unavailable.
    # Return status only: no process arguments, descriptors or private data escape.
    script = r'''
for process in /proc/[0-9]*; do
    [ "$process" = "/proc/$$" ] && continue
    [ -d "$process" ] || continue
    [ -r "$process/cmdline" ] && [ -r "$process/maps" ] && [ -r "$process/fd" ] || exit 2
    grep -F -q -- "$1" "$process/cmdline" "$process/maps"
    status=$?
    [ "$status" -eq 0 ] && exit 3
    [ "$status" -eq 1 ] || exit 2
    for descriptor in "$process/cwd" "$process/exe" "$process"/fd/*; do
        [ -L "$descriptor" ] || continue
        if ! value=$(readlink "$descriptor"); then
            [ -L "$descriptor" ] || continue
            # An unreaped process has released its files and working directory.
            # A zombie group leader can still have live sibling threads.
            state=$(awk '
                /^State:/   { state = $2 }
                /^Threads:/ { threads = $2 }
                END         { print state, threads }
            ' "$process/status") || exit 2
            [ "$state" = "Z 1" ] && break
            exit 2
        fi
        case "$value" in "$1"|"$1"/*) exit 3 ;; esac
    done
done
'''
    result = subprocess.run(['docker', 'exec', container['Id'],
                             'sh', '-c', script, 'source-consumer-check', target],
                            cwd=safe, capture_output=True, text=True, timeout=60)
    require(result.returncode != 3, 'Parent-mounted container consumes candidate source: ' + container['Id'][:12])
    require(result.returncode == 0,
            'Parent-mounted container process visibility unavailable with configured identity: ' + container['Id'][:12])


def readonly_docker_handles(output, safe):
    """Admit only positively identified macOS Docker file-sharing read handles"""
    records, process, descriptor = [], {}, None
    for line in output.splitlines():
        key, value = line[:1], line[1:]
        if key == 'p':
            process, descriptor = {'pid': value}, None
        elif key == 'u':
            process['uid'] = value
        elif key == 'f':
            descriptor = {'process': process, 'fd': value}
            records.append(descriptor)
        elif descriptor is not None and key in ('a', 't'):
            descriptor[key] = value
    require(records, 'Source consumer visibility unavailable')
    qualified = set()
    for record in records:
        process = record['process']
        require(record.get('a') == 'r' and record.get('t') in ('REG', 'DIR') and
                record['fd'].removeprefix('*').isdigit() and process.get('uid') == str(os.getuid()),
                'Source has active/unknown cwd, writer or reader; retain source')
        pid = process['pid']
        if pid not in qualified:
            executable = text(['ps', '-p', pid, '-o', 'comm='], safe)
            require(executable == '/System/Library/Frameworks/Virtualization.framework/Versions/A/'
                                  'XPCServices/com.apple.Virtualization.VirtualMachine.xpc/Contents/MacOS/'
                                  'com.apple.Virtualization.VirtualMachine',
                    'Source reader is not qualified Docker file sharing')
            handles = text(['lsof', '-nP', '-p', pid, '-Fn'], safe).splitlines()
            disk = Path.home() / 'Library/Containers/com.docker.docker/Data/vms/0/data/Docker.raw'
            require(disk.is_file() and 'n' + str(disk) in handles,
                    'Virtualization reader lacks actual Docker runtime backing evidence')
            qualified.add(pid)


def acl_listing(paths, safe):
    # Escape control characters in names and symlink targets before counting rows.
    return subprocess.run(['/bin/ls', '-blden', *paths], cwd=safe, capture_output=True,
                          env={**os.environ, 'LC_ALL': 'C'}, timeout=60)


def check_acl_batch(batch, safe):
    result = acl_listing(batch, safe)
    listing = result.stdout
    if result.returncode == 0 and not result.stderr and listing.endswith(b'\n') and b'\\' not in listing:
        rows = [PLAIN_LISTING.fullmatch(line) for line in listing[:-1].split(b'\n')]
        if len(rows) == len(batch) and all(rows):
            expected = set()
            for path, kind in batch.items():
                name = os.fsencode(path)
                if kind == b'l':
                    name += b' -> ' + os.readlink(os.fsencode(path))
                expected.add((kind, name))
            # Different symlinks can share a combined "name -> target" display.
            if len(expected) == len(batch) and {row.groups() for row in rows} == expected:
                return

    # A non-clean batch is not evidence about any individual entry.
    for path in batch:
        result = acl_listing([path], safe)
        require(result.returncode == 0 and not result.stderr and result.stdout.endswith(b'\n'),
                f'Cannot inspect source ACL: {str(path)!r}')
        lines = result.stdout[:-1].split(b'\n')
        require(len(lines) == 1 and re.match(rb'[bcdlpsw-]' + PLAIN_MODE_BITS + rb' ', lines[0]),
                f'Source ACL protection or unexpected listing; no automatic stripping: {str(path)!r}')


def file_identity(path):
    try:
        info = path.stat()
    except OSError as error:
        raise Hold('Docker bind mount identity unavailable: ' + str(path)) from error
    return info.st_dev, info.st_ino


def bind_path(raw):
    """Resolve the bind up to the first absent component, retaining traversed identities"""
    source = Path(raw.anchor)
    identity = file_identity(source)
    identities = {identity}
    remaining = list(reversed(raw.parts[1:]))
    links = 0
    try:
        while remaining:
            part = remaining.pop()
            current = source / part
            try:
                info = current.lstat()
            except FileNotFoundError:
                require(part != '..' and '..' not in remaining,
                        'Docker bind traversal is uncertain after a missing component: ' + str(raw))
                return current.joinpath(*reversed(remaining)), None, identities
            if stat.S_ISLNK(info.st_mode):
                links += 1
                require(links <= 40, 'Docker bind symlink traversal is uncertain: ' + str(raw))
                target = current.readlink()
                if target.is_absolute():
                    source = Path(target.anchor)
                    identity = file_identity(source)
                    identities.add(identity)
                remaining.extend(reversed(target.parts[1:] if target.is_absolute() else target.parts))
            else:
                source = source.parent if part == '..' else current
                identity = (info.st_dev, info.st_ino)
                identities.add(identity)
    except OSError as error:
        raise Hold('Docker bind mount identity unavailable: ' + str(raw)) from error
    return source, identity, identities


def check_mounts(paths, safe):
    # Inspect all mounts before any process probe. Exact/child binds hold even
    # when stopped; only an overlapping parent needs a process observation.
    candidates = [(path, file_identity(path), {file_identity(parent) for parent in path.parents})
                  for path in paths]
    overlaps = []
    for container in container_inventory(safe):
        for mount in container['Mounts']:
            if mount['Type'] != 'bind':
                continue
            raw = Path(mount['Source'])
            require(raw.is_absolute() and PurePosixPath(mount['Destination']).is_absolute(),
                    'Docker bind mount path visibility unavailable')
            source, source_id, mount_ids = bind_path(raw)
            for path, candidate_id, parent_ids in candidates:
                require(candidate_id not in mount_ids and not raw.is_relative_to(path) and not source.is_relative_to(path),
                        'Bind dependency remains for ' + str(path) + ': ' + container['Id'][:12])
                if source_id in parent_ids or source in path.parents or raw in path.parents:
                    # A host alias does not prove the relative path inside the container.
                    require(raw == source and source in path.parents, 'Aliased overlapping Docker mount: ' + str(raw))
                    overlaps.append((container, mount, path, source))
            # A running bind can still expose the old object after host deletion.
            require(source_id is not None or not container['State']['Running'],
                    'Live Docker bind identity unavailable for missing source: ' + container['Id'][:12])
    for container, mount, path, source in overlaps:
        parent_mount_unused(container, mount, path, source, safe)


def check_host(checkout, safe):
    result = subprocess.run(['lsof', '-nP', '-Fpuaftn', '+D', str(checkout)], cwd=safe,
                            capture_output=True, text=True, timeout=60)
    require(result.returncode in (0, 1) and not result.stderr.strip(), 'Source consumer visibility unavailable')
    # All actual container mounts/processes were checked above. Cached read-only
    # Docker VM handles are not an active task; unknown readers/writers still hold.
    if result.stdout.strip():
        readonly_docker_handles(result.stdout, safe)
    device = checkout.parent.stat().st_dev
    if sys.platform.startswith('linux'):
        for line in Path('/proc/self/mountinfo').read_bytes().splitlines():
            encoded = line.split()[4]
            mount = Path(os.fsdecode(re.sub(rb'\\([0-7]{3})', lambda m: bytes([int(m[1], 8)]), encoded)))
            require(mount != checkout and checkout not in mount.parents, 'Nested mount retained')

    def walk_error(error):
        raise error

    for directory, dirs, files in os.walk(checkout, followlinks=False, onerror=walk_error):
        directory = Path(directory)
        if directory != checkout:
            require(not os.path.lexists(directory / '.git'), 'Nested Git checkout retained')
        batch = {}
        for path in [directory, *(directory / name for name in [*dirs, *files])]:
            info = path.lstat()
            require(info.st_dev == device, 'Nested filesystem retained')
            require(info.st_uid == os.getuid() and not getattr(info, 'st_flags', 0), 'Source filesystem protection/foreign owner')
            # A link is not followed, but recursive removal must not enter a
            # nested filesystem or remove an unqualified live socket.
            require(not stat.S_ISSOCK(info.st_mode), 'Socket remains: ' + str(path))
            if sys.platform == 'darwin' and (path != directory or directory == checkout):
                batch[path] = stat.filemode(info.st_mode)[0].encode('ascii')
                if len(batch) == ACL_BATCH_SIZE:
                    check_acl_batch(batch, safe)
                    batch.clear()
        # Qualify all children before os.walk descends into any of them.
        if batch:
            check_acl_batch(batch, safe)
