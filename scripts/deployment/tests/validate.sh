#!/usr/bin/env bash
# Offline validation. Run from the repository root; never boots Laravel.
set -Eeuo pipefail

for script in scripts/deployment/*.sh scripts/deployment/tests/*.sh; do
    bash -n "$script"
done
for script in scripts/deployment/*.php; do
    php -l "$script"
done
# Follow the entrypoints so shared-library variables are checked in context.
shellcheck -x -P SCRIPTDIR scripts/deployment/deploy.sh scripts/deployment/runner.sh scripts/deployment/tests/*.sh
actionlint .github/workflows/deploy.yml
python3 - <<'PY'
import ast
from pathlib import Path

for path in Path('scripts/deployment').rglob('*'):
    if path.suffix not in {'.py', '.sh', '.php'}:
        continue
    source = path.read_text(encoding='utf-8')
    if path.suffix == '.py':
        ast.parse(source, filename=str(path))
    for number, line in enumerate(source.splitlines(), 1):
        if line.rstrip(' \t') != line:
            raise SystemExit(f'Trailing whitespace: {path}:{number}')
print('Bash/PHP syntax, ShellCheck, actionlint, Python AST and CD whitespace checks: PASS')
PY
python3 -B -m unittest discover -s scripts/deployment/tests -p 'test_*.py' -v
git diff --check
