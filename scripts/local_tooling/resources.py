"""Small native-command helpers; Compose owns resource identity, not a second ledger."""
import fcntl
import json
import os
from pathlib import Path
import subprocess
from tempfile import NamedTemporaryFile


class Hold(Exception):
    pass


def require(condition, message):
    if not condition:
        raise Hold(message)


def run(argv, cwd, capture=False, env=None, timeout=1800, input=None):
    result = subprocess.run([str(v) for v in argv], cwd=cwd, env=env, timeout=timeout,
                            capture_output=capture, text=True, input=input)
    if result.returncode:
        # Captured Compose errors can contain resolved private settings. Native
        # streamed operations keep their actual diagnostics; never dump config.
        raise Hold('Command failed (exit ' + str(result.returncode) + '): ' + ' '.join(str(v) for v in argv[:3]))
    return result.stdout.strip() if capture else None


def text(argv, cwd):
    return run(argv, cwd, capture=True)


def query(argv, cwd, env=None):
    return json.loads(run(argv, cwd, capture=True, env=env))


def write_private(path, content, *, staging_dir=None):
    path.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
    directory = os.open(path.parent, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        try:
            fcntl.flock(directory, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as error:
            raise Hold('Another private configuration write owns: ' + str(path.parent)) from error
        require(not path.is_symlink(), 'Refusing aliased runtime configuration: ' + str(path))
        # A killed writer must leave neither a blocking filename nor residue inside disposable runtime state.
        with NamedTemporaryFile(mode='w', dir=staging_dir or path.parent,
                                prefix='.' + path.parent.name + '-' + path.name + '-', delete=False) as stream:
            stream.write(content)
        Path(stream.name).replace(path)
    finally:
        os.close(directory)


def registrations(root):
    blocks = text(['git', 'worktree', 'list', '--porcelain', '-z'], root).split('\0\0')
    result = []
    for block in blocks:
        fields = dict(line.split(' ', 1) if ' ' in line else (line, '') for line in block.split('\0') if line)
        if 'worktree' in fields:
            result.append({'path': fields['worktree'],
                           'branch': fields.get('branch', '').removeprefix('refs/heads/')})
    require(result, 'No registered Git worktrees')
    return result


def native_ids(root, kind, project):
    noun = {'containers': 'ps', 'volumes': 'volume', 'networks': 'network'}[kind]
    argv = ['docker', noun]
    if kind != 'containers':
        argv += ['ls']
    argv += ['-aq' if kind == 'containers' else '-q', '--filter', 'label=com.docker.compose.project=' + project]
    return text(argv, root).splitlines()
