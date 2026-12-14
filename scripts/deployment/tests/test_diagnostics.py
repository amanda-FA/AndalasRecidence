"""Synthetic Linux diagnostics/recovery evidence; never contacts a real server."""

import hashlib
import json
import os
import shutil
import subprocess
import tempfile
import sys
from datetime import datetime, timezone
import unittest
from contextlib import contextmanager
from pathlib import Path
from unittest import mock

from test_delivery import BASH, SHA, SCRIPTS, fixture, write
import ci_gate


@contextmanager
def server():
    with tempfile.TemporaryDirectory(prefix="andalas-diagnostic-") as temp:
        root = Path(temp).resolve()
        app, web, stage = fixture(root)
        stage = stage.rename(stage.parent / (SHA + "-1-1"))
        write(app / "vendor/autoload.php", "<?php // synthetic")
        write(app / "bootstrap/app.php", "<?php // synthetic")
        (web / "storage/gedung/marker").unlink()
        (web / "storage/gedung").rmdir()
        (web / "storage/gedung").symlink_to(app / "storage/app/public/gedung", target_is_directory=True)
        (root / ".delivery/current.json").unlink()
        write(root / ".delivery/deploy.lock", "preserve-this-lock-inode\n")
        yield root, app, web, stage


def snapshot(*rows, complete=True):
    return "tools\t1\nclock\t1700000000\t100\n" + "".join("process\t" + "\t".join(map(str, row)) + "\n" for row in rows) + f"complete\t{int(complete)}\n"


def record(stage, result="failed", phase="acquiring_lock", **extra):
    data = {"sha": stage.name[:40], "release_id": stage.name[41:], "worker_pid": 2147483000,
            "worker_start_ticks": "100", "result": result, "phase": phase, "backup": ""}
    write(stage / "status.json", json.dumps(data | extra))
    write(stage / "supervisor.pid", "2147483001\n")
    if not (stage / "worker.log").exists(): write(stage / "worker.log", "")


def diagnostic(root, data=None, purpose="observe", target="", exclude="", owner=0, http="200"):
    result = subprocess.run(["php", "-d", "display_errors=0", "-d", "log_errors=0", str(SCRIPTS / "diagnostics.php"),
                             "source-placeholder", str(root), exclude, str(owner), purpose, target, http],
                            input=snapshot() if data is None else data, text=True, capture_output=True)
    return result, json.loads(result.stdout)


def real_backup(root, stage):
    program = r'''set -Eeuo pipefail
source "$1/common.sh"
source "$1/backup.sh"
BASE=$(cd "$2" && pwd -P); APP=$BASE/laravel; WEB=$BASE/public_html; STATE=$BASE/.delivery
STAGE=$3; SHA=$4; RELEASE_ID=$5
PHP_BIN=$(command -v php); METADATA_B64=$(base64 -w0 "$STAGE/metadata.json")
make_backup
printf 'BACKUP=%s\n' "$BACKUP"
'''
    result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), str(root), str(stage), stage.name[:40], stage.name[41:]], input=program, text=True, capture_output=True)
    if result.returncode:
        raise AssertionError(result.stdout + result.stderr)
    return next(line[7:] for line in result.stdout.splitlines() if line.startswith("BACKUP="))


@unittest.skipIf(os.name == "nt", "Real POSIX symlinks/flock are tested in the Linux container")
class DiagnosticTests(unittest.TestCase):
    @contextmanager
    def legacy_drain(self):
        with server() as (root, app, web, stage):
            sha = '7c71850308fa744ae809f02bca96027727d4e974'
            stage = stage.rename(stage.parent / (sha + '-49276725948-1'))
            meta = json.loads((stage / 'metadata.json').read_text())
            meta.update(sha=sha, database_plan={'id': 'housing-20261214'})
            write(stage / 'metadata.json', json.dumps(meta))
            backup = real_backup(root, stage)
            for name in ('deploy.sh', 'rollback.sh'):
                source = subprocess.check_output(['git', 'show', sha + ':scripts/deployment/' + name], cwd=SCRIPTS)
                (stage / 'control').mkdir(exist_ok=True)
                (stage / 'control' / name).write_bytes(source)
            record(stage, 'rolled_back', 'writer_drain', backup=backup, exit_code=1)
            phases = ['acquiring_lock', 'lock_acquired', 'previous_release_check', 'worker_preflight',
                      'preflight_verified', 'backing_up', 'backup_verified', 'maintenance', 'writer_drain']
            write(stage / 'worker.log', ''.join('Delivery phase: ' + p + ' (running).\n' for p in phases))
            write(stage / 'DATABASE_PUBLISHED', 'publication requested\n')
            yield root, app, stage, Path(backup)

    def test_historical_drain_rollback_requires_exact_control_and_no_mutation_evidence(self):
        with self.legacy_drain() as (root, app, stage, backup):
            before = {str(p): (p.read_bytes(), p.stat().st_mtime_ns) for p in root.rglob('*') if p.is_file() and not p.is_symlink()}
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 0, result.stdout)
            self.assertEqual(report['releases'][0]['phase'], 'writer_drain')
            self.assertEqual(report['releases'][0]['legacy_rollback_evidence'], 'VERIFIED_PRE_MIGRATION')
            after = {str(p): (p.read_bytes(), p.stat().st_mtime_ns) for p in root.rglob('*') if p.is_file() and not p.is_symlink()}
            self.assertEqual(before, after)
            result, report = diagnostic(root, purpose='recover', target=stage.name)
            self.assertNotEqual(report['recovery_readiness'], 'GO')

    def test_legacy_exception_never_accepts_mutation_tampering_or_unknown_history(self):
        for case in ['DATABASE_CHANGED', 'database-validation.json', 'DATABASE_VALIDATION_FAILED',
                     'schema-backup-path', 'displaced', 'database', 'control', 'backup', 'history', 'result', 'exit', 'identity']:
            with self.subTest(case=case), self.legacy_drain() as (root, app, stage, backup):
                if case in ['DATABASE_CHANGED', 'database-validation.json', 'DATABASE_VALIDATION_FAILED', 'schema-backup-path', 'displaced']:
                    write(stage / case, 'unexpected')
                elif case == 'database': (backup / 'database').mkdir()
                elif case == 'control': write(stage / 'control/rollback.sh', '# tampered')
                elif case == 'backup': write(backup / 'laravel/app/version', 'tampered')
                elif case == 'history':
                    with (stage / 'worker.log').open('a') as log: log.write('Delivery phase: migrating_database (running).\n')
                else:
                    data = json.loads((stage / 'status.json').read_text())
                    if case == 'result': data['result'] = 'running'
                    elif case == 'exit': data['exit_code'] = 0
                    elif case == 'identity': data['sha'] = 'b' * 40
                    write(stage / 'status.json', json.dumps(data))
                result, report = diagnostic(root)
                self.assertNotEqual(report['verdict'], 'GO', result.stdout)

    def test_schema_phases_are_observable_but_unresolved_releases_still_block(self):
        for phase in ['writer_drain', 'database_backup', 'database_restore_validation', 'migrating_database', 'database_verified']:
            with self.subTest(phase=phase), server() as (root, _, _, stage):
                record(stage, 'running', phase)
                result, report = diagnostic(root)
                self.assertEqual(report['releases'][0]['phase'], phase)
                self.assertIn('PREVIOUS_JOURNAL_UNRESOLVED', report['reasons'])
                self.assertNotEqual(report['verdict'], 'GO')

    def test_missing_history_and_unverified_tools_are_unknown(self):
        with server() as (root, _, _, stage):
            record(stage)
            (stage / "worker.log").unlink()
            result, report = diagnostic(root)
            self.assertEqual(report["verdict"], "UNKNOWN")
            self.assertIn("PRIVATE_HISTORY_UNREADABLE", report["reasons"])
            result, report = diagnostic(root, snapshot().replace("tools\t1", "tools\t0"))
            self.assertEqual(report["verdict"], "UNKNOWN")
            self.assertIn("RECOVERY_TOOLS_UNVERIFIED", report["reasons"])

    def test_deleted_lock_inode_is_rejected_even_for_the_current_worker(self):
        with server() as (root, _, _, stage):
            data = snapshot((123, 1, 100, "S", stage.name, 1, "deleted"))
            result, report = diagnostic(root, data, purpose="guard", exclude=stage.name, owner=123)
            self.assertEqual(report["verdict"], "NO-GO")
            self.assertIn("DELETED_LOCK_INODE_STILL_OPEN", report["reasons"])

    def test_locked_guard_excludes_only_its_own_worker_and_current_staging(self):
        import fcntl
        with server() as (root, _, _, stage), (root / ".delivery/deploy.lock").open("rb") as handle:
            fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
            record(stage, "running", "previous_release_check", worker_pid=123)
            data = snapshot((122, 1, 99, "S", stage.name, 0, 0), (123, 122, 100, "S", stage.name, 1, 1))
            result, report = diagnostic(root, data, purpose="guard", exclude=stage.name, owner=123)
            self.assertEqual(result.returncode, 0, result.stdout)
            self.assertEqual(report["lock"], "HELD_BY_CURRENT_WORKER")

    def test_safe_server_go_and_all_files_and_mtimes_are_unchanged(self):
        with server() as (root, _, _, _):
            before = {str(p): (hashlib.sha256(p.read_bytes()).hexdigest(), p.stat().st_mtime_ns)
                      for p in root.rglob("*") if p.is_file() and not p.is_symlink()}
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertEqual(report["verdict"], "GO")
            self.assertEqual(report["lock"], "FREE_AT_OBSERVATION")
            after = {str(p): (hashlib.sha256(p.read_bytes()).hexdigest(), p.stat().st_mtime_ns)
                     for p in root.rglob("*") if p.is_file() and not p.is_symlink()}
            self.assertEqual(before, after)

    def test_actual_exclusive_lock_blocks_read_only_diagnostics_without_unlink(self):
        import fcntl
        with server() as (root, _, _, _), (root / ".delivery/deploy.lock").open("rb") as handle:
            inode = os.fstat(handle.fileno()).st_ino
            fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 2)
            self.assertEqual(report["lock"], "BUSY")
            self.assertEqual(report["verdict"], "NO-GO")
            self.assertIn("LOCK_HOLDER_NOT_IDENTIFIED", report["reasons"])
            self.assertEqual((root / ".delivery/deploy.lock").stat().st_ino, inode)

    def test_active_worker_supervisor_and_descendants_are_reported(self):
        with server() as (root, _, _, stage):
            record(stage, "running", worker_pid=123, worker_start_ticks="100")
            write(stage / "supervisor.pid", "122\n")
            data = snapshot((122, 1, 99, "S", stage.name, 0, 0), (123, 122, 100, "S", stage.name, 1, 1), (124, 123, 101, "S", "-", 1, 1))
            result, report = diagnostic(root, data)
            self.assertEqual(result.returncode, 2)
            self.assertEqual(report["verdict"], "NO-GO")
            self.assertEqual({p["pid"] for p in report["processes"]}, {122, 123, 124})
            self.assertTrue(all(p["started_at"] for p in report["processes"]))
            self.assertIn("descendant", {p["kind"] for p in report["processes"]})

    def test_unresolved_journal_is_unknown_even_if_pid_is_absent_and_lock_free(self):
        with server() as (root, _, _, stage):
            record(stage, "running")
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 3)
            self.assertEqual(report["verdict"], "UNKNOWN")
            self.assertIn("PREVIOUS_JOURNAL_UNRESOLVED", report["reasons"])

    def test_stopped_failed_pre_activation_release_can_be_safe(self):
        with server() as (root, _, _, stage):
            record(stage)
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 0, result.stdout)
            self.assertEqual(report["releases"][0]["worker"], "STOPPED")

    def test_visibility_restriction_never_means_worker_stopped(self):
        with server() as (root, _, _, stage):
            record(stage)
            result, report = diagnostic(root, snapshot(complete=False))
            self.assertEqual(result.returncode, 3)
            self.assertEqual(report["releases"][0]["worker"], "UNKNOWN")

    def test_partial_activation_and_maintenance_are_no_go(self):
        for kind in ["partial", "maintenance", "history"]:
            with self.subTest(kind=kind), server() as (root, app, _, stage):
                record(stage)
                if kind == "partial": write(stage / "displaced/laravel/app/sentinel", "partial")
                if kind == "maintenance": write(app / "storage/framework/down", "{}")
                if kind == "history": write(stage / "worker.log", "PRIVATE_SENTINEL password=do-not-publish\nDelivery phase: activating\n")
                result, report = diagnostic(root)
                self.assertEqual(result.returncode, 2)
                self.assertEqual(report["verdict"], "NO-GO")
                self.assertNotIn("PRIVATE_SENTINEL", result.stdout)
                self.assertNotIn("do-not-publish", result.stdout)

    def test_invalid_private_fields_do_not_escape_into_public_report(self):
        with server() as (root, _, _, stage):
            record(stage, phase="PRIVATE_SENTINEL_SECRET")
            result, report = diagnostic(root)
            self.assertEqual(report["verdict"], "UNKNOWN")
            self.assertNotIn("PRIVATE_SENTINEL", result.stdout)

    def test_lock_symlink_and_missing_lock_with_history_do_not_get_go(self):
        with server() as (root, _, _, stage):
            record(stage)
            (root / ".delivery/deploy.lock").unlink()
            result, report = diagnostic(root)
            self.assertEqual(report["verdict"], "UNKNOWN")
            (root / ".delivery/deploy.lock").symlink_to(stage / "metadata.json")
            result, report = diagnostic(root)
            self.assertEqual(report["verdict"], "NO-GO")

    def test_bad_build_and_unhealthy_up_do_not_get_go(self):
        with server() as (root, _, web, _):
            (web / "build/assets/app.js").unlink()
            result, report = diagnostic(root, http="503")
            self.assertEqual(report["verdict"], "NO-GO")
            self.assertIn("APPLICATION_OR_BUILD_INCOMPLETE", report["reasons"])
            self.assertIn("STATELESS_UP_NOT_HEALTHY", report["reasons"])

    def test_current_json_requires_live_checksums_and_matching_record(self):
        with server() as (root, _, _, stage):
            write(root / ".delivery/current.json", json.dumps({"sha": SHA, "release_id": "1-1"}))
            # Payload is the synthetic NEW version; live app remains OLD.
            result, report = diagnostic(root)
            self.assertEqual(report["verdict"], "NO-GO")
            self.assertIn("CURRENT_RELEASE_INTEGRITY_UNVERIFIED", report["reasons"])

    def test_recovery_readiness_validates_actual_backup_and_rejects_corruption(self):
        with server() as (root, app, _, stage):
            backup = real_backup(root, stage)
            record(stage, "rollback_failed", "manual_recovery_required", backup=backup)
            write(app / "storage/framework/down", "{}")
            result, report = diagnostic(root, purpose="recover", target=stage.name, http="503")
            self.assertEqual(result.returncode, 0, result.stdout)
            self.assertEqual(report["verdict"], "NO-GO")  # NOT permission to deploy.
            self.assertEqual(report["recovery_readiness"], "GO")
            write(Path(backup) / "laravel/app/version", "corrupted")
            result, report = diagnostic(root, purpose="recover", target=stage.name, http="503")
            self.assertNotEqual(result.returncode, 0)
            self.assertNotEqual(report["recovery_readiness"], "GO")

    def test_recovery_rejects_active_worker_other_unknown_release_and_missing_target(self):
        with server() as (root, _, _, stage):
            backup = real_backup(root, stage)
            record(stage, "rollback_failed", "manual_recovery_required", backup=backup)
            other = stage.parent / ("b" * 40 + "-2-1")
            record(other, "running")
            result, report = diagnostic(root, purpose="recover", target=stage.name)
            self.assertNotEqual(report["recovery_readiness"], "GO")
            result, report = diagnostic(root, purpose="recover", target="c" * 40 + "-3-1")
            self.assertNotEqual(report["recovery_readiness"], "GO")

    def test_process_snapshot_reads_real_pid_start_time_and_inherited_lock(self):
        with server() as (root, _, _, _):
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
STATE=$(cd "$2/.delivery" && pwd -P)
acquire_lock
printf 'self\t%s\n' "$$"
diagnostic_processes "$(cd "$2" && pwd -P)"
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), str(root)], input=program, text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            lines = result.stdout.splitlines()
            pid = next(line.split("\t")[1] for line in lines if line.startswith("self\t"))
            row = next(line.split("\t") for line in lines if line.startswith("process\t" + pid + "\t"))
            self.assertEqual(row[6:], ["1", "1"])
            self.assertIn("complete\t1", lines)

    def test_worker_rechecks_unsafe_history_under_actual_exclusive_lock_before_preflight(self):
        with server() as (root, app, _, stage):
            other = stage.parent / ("b" * 40 + "-2-1")
            record(other, "running")
            write(root / "snapshot", snapshot())
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
ROOT=$(cd "$2" && pwd -P)
init_paths() { BASE=$ROOT; APP=$ROOT/laravel; STATE=$ROOT/.delivery; STAGE=$STATE/staging/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-1-1; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1; PHP_BIN=$(command -v php); }
select_php() { return 0; }
diagnose_server() {
 [[ $LOCK_HELD == true ]]
 if flock -n -E 75 "$STATE/deploy.lock" true; then return 99; else [[ $? == 75 ]]; fi
 "$PHP_BIN" "$SCRIPT_DIR/diagnostics.php" source-placeholder "$BASE" "${STAGE##*/}" "$$" guard '' 200 < "$ROOT/snapshot"
}
preflight() { touch "$ROOT/preflight-called"; }
worker_main fixture aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa 1-1 metadata 99999 1234567890 8.3 99999 false
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), str(root)], input=program, text=True, capture_output=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertFalse((root / "preflight-called").exists())
            self.assertEqual((app / "app/version").read_text(), "old")
            self.assertEqual(json.loads((stage / "status.json").read_text())["phase"], "previous_release_check")

    def test_guard_cannot_be_called_without_lock_contract(self):
        result = subprocess.run([BASH, "-s", "--", str(SCRIPTS)], input=r'''set -Eeuo pipefail
source "$1/deploy.sh"
PHP_BIN=$(command -v php)
diagnose_server /home/u977213750/domains/andalasresidence.hannahguesthouse.id '' "$$" guard
''', text=True, capture_output=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("requires the acquired deployment lock", result.stderr)

    def test_manual_recovery_rechecks_under_lock_and_only_restores_verified_safe_target(self):
        for condition in ["safe", "corrupt", "active", "unknown"]:
            with self.subTest(condition=condition), server() as (root, app, _, stage):
                backup = real_backup(root, stage)
                record(stage, "rollback_failed", "manual_recovery_required", backup=backup)
                write(app / "app/version", "partial")
                write(app / "storage/framework/down", "{}")
                data = snapshot()
                if condition == "corrupt": write(Path(backup) / "laravel/app/version", "corrupt")
                if condition == "active": data = snapshot((123, 1, 10, "S", "b" * 40 + "-2-1", 1, 1))
                if condition == "unknown": data = snapshot(complete=False)
                write(root / "snapshot", data)
                protected = [app / ".env", app / "storage/app/private/user-document", app / "storage/app/public/gedung/user-photo"]
                before = {p: p.read_bytes() for p in protected}
                old_journal = (stage / "status.json").read_bytes()
                program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
ROOT=$(cd "$2" && pwd -P)
init_paths() { BASE=$ROOT; APP=$ROOT/laravel; WEB=$ROOT/public_html; STATE=$ROOT/.delivery; STAGE=$STATE/staging/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-1-1; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1; PHP_BIN=$(command -v php); }
diagnose_server() {
 [[ $LOCK_HELD == true ]]
 if flock -n -E 75 "$STATE/deploy.lock" true; then return 99; else [[ $? == 75 ]]; fi
 "$PHP_BIN" "$SCRIPT_DIR/diagnostics.php" source-placeholder "$BASE" '' "$$" recover_guard "${STAGE##*/}" 503 < "$ROOT/snapshot"
}
cache_release() { printf rebuilt > "$APP/bootstrap/cache/rebuilt"; }
read_only_probe() { return 0; }
health_check() { [[ $(cat "$APP/app/version") == old && ! -f $APP/storage/framework/down ]]; }
export RECOVERY_ACCOUNT_FREE_BYTES=999999999999 RECOVERY_ACCOUNT_FREE_INODES=99999999
export RECOVERY_QUOTA_CHECKED_AT; RECOVERY_QUOTA_CHECKED_AT=$(date -u +%s)
manual_recovery fixture aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa 1-1 8.2
'''
                result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), str(root)], input=program, text=True, capture_output=True)
                for path, content in before.items(): self.assertEqual(path.read_bytes(), content)
                if condition == "safe":
                    self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                    self.assertEqual((app / "app/version").read_text(), "old")
                    self.assertFalse((app / "storage/framework/down").exists())
                    self.assertEqual(json.loads((stage / "status.json").read_text())["result"], "rolled_back")
                else:
                    self.assertNotEqual(result.returncode, 0)
                    self.assertEqual((app / "app/version").read_text(), "partial")
                    self.assertTrue((app / "storage/framework/down").exists())
                    self.assertEqual((stage / "status.json").read_bytes(), old_journal)


class OperationTests(unittest.TestCase):
    def test_no_go_report_cannot_authorize_writes_even_if_ssh_returns_zero(self):
        program = r'''set -Eeuo pipefail
source "$1/operations.sh"
stream_diagnostics() { return 0; }
SSH=(ssh); DEST=fixture@example.invalid; DEPLOY_PATH=/fixture; WEB_PHP_VERSION=8.3
timeout() { while [[ $1 == -* || $1 =~ ^[0-9]+s$ ]]; do shift; done; "$@"; }
ssh() { cat >/dev/null; printf '{"verdict":"NO-GO","reasons":["PREVIOUS_JOURNAL_UNRESOLVED"]}\n'; return 0; }
run_diagnostic_operation observe ''
'''
        result = subprocess.run([BASH, "-s", "--", str(SCRIPTS)], input=program, text=True, capture_output=True)
        self.assertEqual(result.returncode, 2, result.stdout + result.stderr)

    def runner(self, operation, dry=True, confirmation="", target="", report=None):
        with tempfile.TemporaryDirectory(prefix="andalas-operation-") as temp:
            root = Path(temp)
            write(root / "harness.sh", r'''set -Eeuo pipefail
export RUNNER_TEMP; RUNNER_TEMP=$(cd "$1" && pwd -P)
ssh-keygen() { return 0; }
timeout() { while [[ $1 == -* || $1 =~ ^[0-9]+s$ ]]; do shift; done; "$@"; }
ssh() {
 cat >/dev/null
 printf '%s\n' "$*" >> "$RUNNER_TEMP/ssh-calls"
 if [[ $* == *"'observe'"* ]]; then printf '%s\n' "$MOCK_REPORT"; return "$MOCK_STATUS"; fi
}
rsync() { return 99; }
export -f ssh-keygen timeout ssh rsync
bash "$2/runner.sh"
''')
            head = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=SCRIPTS).decode().strip()
            if operation == "delivery":
                _, _, payload = fixture(root / "synthetic-server")
                shutil.copytree(payload, root / "delivery-payload")
            env = os.environ | {"GITHUB_REF": "refs/heads/main", "GITHUB_EVENT_NAME": "workflow_dispatch", "GITHUB_SHA": head,
                                "GITHUB_RUN_ID": "123", "GITHUB_RUN_ATTEMPT": "1", "CI_RUN_ID": "7" if operation == "delivery" else "", "DRY_RUN": str(dry).lower(),
                                "OPERATION": operation, "RECOVERY_TARGET": target, "RECOVERY_CONFIRMATION": confirmation,
                                "SSH_HOST": "example.invalid", "SSH_PORT": "22", "SSH_USERNAME": "fixture", "SSH_PRIVATE_KEY": "SYNTHETIC-NOT-A-KEY",
                                "SSH_KNOWN_HOSTS": "synthetic-host-key", "DEPLOY_PATH": "/home/u977213750/domains/andalasresidence.hannahguesthouse.id",
                                "WEB_PHP_VERSION": "8.3", "CHECK_SESSION_PAGES": "false", "ACCOUNT_FREE_BYTES": "", "ACCOUNT_FREE_INODES": "",
                                "ACCOUNT_QUOTA_CHECKED_AT": "", "MOCK_REPORT": json.dumps(report or {"verdict": "GO", "reasons": []})}
            env["MOCK_STATUS"] = "0" if (report or {}).get("verdict", "GO") == "GO" else "2"
            if operation == "delivery":
                env.update(ACCOUNT_FREE_BYTES="999999999999", ACCOUNT_FREE_INODES="99999999", ACCOUNT_QUOTA_CHECKED_AT=str(int(datetime.now(timezone.utc).timestamp())))
            result = subprocess.run([BASH, str(root / "harness.sh"), str(root), str(SCRIPTS)], cwd=SCRIPTS.parents[1], env=env, text=True, capture_output=True)
            calls = (root / "ssh-calls").read_text() if (root / "ssh-calls").exists() else ""
            self.assertFalse((root / "andalas-delivery-ssh/key").exists())
            return result, calls

    def test_diagnostics_needs_no_artifact_ci_id_quota_or_remote_write(self):
        result, calls = self.runner("diagnostics")
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("Diagnostic verdict for Actual Deployment: GO", result.stdout)
        self.assertIn("bash -s", calls)
        for forbidden in ["--recover", "--launch", "mkdir", "rsync"]: self.assertNotIn(forbidden, calls)

    def test_diagnostics_cannot_be_used_as_actual_or_automatic_recovery(self):
        result, calls = self.runner("diagnostics", dry=False)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(calls, "")

    def test_actual_delivery_no_go_stops_before_staging_upload_or_launch(self):
        result, calls = self.runner("delivery", dry=False, report={"verdict": "NO-GO", "reasons": ["PREVIOUS_JOURNAL_UNRESOLVED"]})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Diagnostic verdict for Actual Deployment: NO-GO", result.stdout)
        self.assertEqual(calls.count("bash -s"), 2)
        for forbidden in ["mkdir", "--launch", "--recover", "rsync"]: self.assertNotIn(forbidden, calls)

    def test_recovery_requires_explicit_target_confirmation_and_no_dry_run(self):
        target = SHA + "-1-1"
        for dry, name, confirmation in [(True, target, "RECOVER " + target), (False, target, "yes"), (False, "../../bad", "RECOVER ../../bad")]:
            with self.subTest(dry=dry, target=name, confirmation=confirmation):
                result, calls = self.runner("recovery", dry, confirmation, name)
                self.assertNotEqual(result.returncode, 0)
                self.assertEqual(calls, "")

    def test_recovery_still_requires_fresh_confirmed_quota(self):
        target = SHA + "-1-1"
        result, calls = self.runner("recovery", False, "RECOVER " + target, target)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(calls, "")

    def test_recovery_operation_uses_trusted_controls_and_waits_without_automatic_retry(self):
        with tempfile.TemporaryDirectory(prefix="andalas-recovery-route-") as temp:
            program = r'''set -Eeuo pipefail
source "$1/operations.sh"
SCRIPT_DIR=$1; ROOT=$(cd "$2" && pwd -P)
SSH=(ssh); RSYNC_RSH=ssh; DEST=fixture@example.invalid
DEPLOY_PATH=/fixture; GITHUB_SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
GITHUB_RUN_ID=123; GITHUB_RUN_ATTEMPT=1; WEB_PHP_VERSION=8.3
RECOVERY_TARGET=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb-1-1
ACCOUNT_FREE_BYTES=999999999; ACCOUNT_FREE_INODES=99999; ACCOUNT_QUOTA_CHECKED_AT=1234567890
run_diagnostic_operation() { [[ $1 == recover && $2 == "$RECOVERY_TARGET" ]]; }
timeout() { while [[ $1 == -* || $1 =~ ^[0-9]+s$ ]]; do shift; done; "$@"; }
ssh() { printf '%s\n' "$*" >> "$ROOT/requests"; if [[ $* == *'bash -s'* ]]; then cat > "$ROOT/remote-script"; fi; }
rsync() { printf '%s\n' "$*" >> "$ROOT/transfers"; }
run_recovery_operation
[[ $LAUNCH_REQUESTED == true ]]
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), temp], input=program, text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            remote = (Path(temp) / "remote-script").read_text()
            self.assertIn("--recover", remote)
            self.assertIn('wait "$supervisor"', remote)
            self.assertNotIn("--launch", remote)
            self.assertNotIn("migrate", remote)
            self.assertIn("recovery-control", (Path(temp) / "transfers").read_text())


class GateOperationTests(unittest.TestCase):
    def test_diagnostics_validates_main_environment_dispatch_without_ci_or_quota(self):
        with tempfile.TemporaryDirectory(prefix="andalas-inspection-gate-") as temp:
            target = Path(temp) / "artifact"
            output = Path(temp) / "outputs"
            dispatch = {"id": 123, "head_sha": SHA, "head_branch": "main", "event": "workflow_dispatch",
                        "path": ".github/workflows/deploy.yml", "created_at": datetime.now(timezone.utc).isoformat()}
            client = mock.Mock()
            client.get.side_effect = lambda path: {"/git/ref/heads/main": {"object": {"sha": SHA}},
                "/environments/production": {"deployment_branch_policy": {"custom_branch_policies": True, "protected_branches": False}},
                "/actions/runs/123": dispatch}[path]
            client.pages.side_effect = lambda path, key: [{"name": "main", "type": "branch"}] if path.endswith("deployment-branch-policies") else []
            env = {"GITHUB_SHA": SHA, "GITHUB_REF": "refs/heads/main", "GITHUB_EVENT_NAME": "workflow_dispatch",
                   "GITHUB_REPOSITORY": "fixture/repo", "GITHUB_RUN_ID": "123", "GITHUB_OUTPUT": str(output),
                   "GH_TOKEN": "SYNTHETIC-NOT-A-TOKEN", "INPUT_WEB_PHP_VERSION": "8.3", "INPUT_QUOTA_CONFIRMED": "false"}
            with mock.patch.dict(os.environ, env), mock.patch.object(sys, "argv", ["ci_gate.py", "--operation", "diagnostics", "--download", str(target)]), mock.patch.object(ci_gate, "GitHub", return_value=client):
                ci_gate.main()
            self.assertIn("web_php_version=8.3", output.read_text())
            self.assertFalse(target.exists())
            client.archive.assert_not_called()
            with mock.patch.dict(os.environ, env), mock.patch.object(sys, "argv", ["ci_gate.py", "--operation", "recovery"]), mock.patch.object(ci_gate, "GitHub", return_value=client), self.assertRaises(RuntimeError):
                ci_gate.main()
