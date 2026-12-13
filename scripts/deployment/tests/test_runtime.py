"""Offline worker/monitor regressions; Linux cases exercise actual flock/chroot."""

import json
import os
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

import test_delivery
from test_delivery import BASH, SHA, SCRIPTS, fixture, write


class MonitorTests(unittest.TestCase):
    def monitor(self, sequence):
        with tempfile.TemporaryDirectory(prefix="andalas-monitor-") as temp:
            root = Path(temp)
            write(root / "sequence", "\n".join(sequence) + "\n")
            program = r'''set -Eeuo pipefail
source "$1/monitor.sh"
ROOT=$(cd "$2" && pwd -P)
GITHUB_SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
fail() { printf '%s\n' "$*" >&2; return 1; }
sleep() { SECONDS=$((SECONDS + $1)); }
monitor_record() {
 local count=0 line
 if [[ -f $ROOT/count ]]; then read -r count < "$ROOT/count"; fi
 count=$((count + 1)); printf '%s\n' "$count" > "$ROOT/count"
 line=$(sed -n "${count}p" "$ROOT/sequence")
 if [[ $line == SSH_FAILURE ]]; then return 255; fi
 if [[ -z $line ]]; then line='unknown starting'; fi
 printf '%s\n' "$line"
}
monitor_delivery
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root)],
                                    input=program, text=True, capture_output=True)
            return result, int((root / "count").read_text())

    def test_reconnect_after_ssh_timeout_does_not_restart_worker(self):
        result, count = self.monitor(["SSH_FAILURE", "unknown acquiring_lock", "running worker_preflight", "succeeded complete"])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(count, 4)
        self.assertIn("UNKNOWN", result.stderr)

    def test_six_consecutive_connection_failures_stop_with_unknown_outcome(self):
        result, count = self.monitor(["SSH_FAILURE"] * 6)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(count, 6)
        self.assertIn("outcome is UNKNOWN", result.stderr)

    def test_unknown_or_legacy_interrupted_is_not_terminal_failure(self):
        result, count = self.monitor(["interrupted acquiring_lock", "unknown acquiring_lock", "succeeded complete"])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(count, 3)

    def test_deadline_bounds_unobservable_worker(self):
        result, count = self.monitor([])
        self.assertNotEqual(result.returncode, 0)
        # SECONDS also advances with wall time, especially on Windows. The hard
        # bound is at most 240 ten-second sleeps, not exactly 240 observations.
        self.assertGreater(count, 0)
        self.assertLessEqual(count, 240)
        self.assertIn("deadline exceeded", result.stderr)

    def test_terminal_failure_and_rollback_are_not_success(self):
        for terminal in ["failed worker_preflight", "rollback_failed manual_recovery_required", "rolled_back recovered"]:
            with self.subTest(terminal=terminal):
                result, count = self.monitor([terminal])
                self.assertNotEqual(result.returncode, 0)
                self.assertEqual(count, 1)

    def test_malformed_status_is_not_accepted(self):
        result, _ = self.monitor(["succeeded complete extra"])
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Invalid server status", result.stderr)

    def test_status_connection_has_a_hard_timeout(self):
        program = r'''set -Eeuo pipefail
source "$1/monitor.sh"
timeout() { [[ $* == *'--kill-after=5s 35s'* ]] || return 99; return 124; }
SSH=(ssh); DEST=fixture@example.invalid; REMOTE_STAGE=/fixture/stage
DEPLOY_PATH=/fixture; GITHUB_SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1
monitor_record
'''
        result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS)],
                                input=program, text=True, capture_output=True)
        self.assertEqual(result.returncode, 124, result.stdout + result.stderr)


class StatusTests(unittest.TestCase):
    def status(self, **overrides):
        with tempfile.TemporaryDirectory(prefix="andalas-status-") as temp:
            path = Path(temp) / "status.json"
            data = {"sha": SHA, "release_id": "1-1", "result": "running", "phase": "acquiring_lock",
                    "worker_pid": 2147483647, "worker_start_ticks": "1"}
            write(path, json.dumps(data | overrides))
            return subprocess.run(["php", str(SCRIPTS / "status.php"), str(path), SHA, "1-1"],
                                  text=True, capture_output=True)

    def test_missing_pid_is_unknown_not_interrupted(self):
        result = self.status()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "unknown acquiring_lock")

    def test_reused_pid_does_not_confirm_liveness(self):
        result = self.status(worker_pid=os.getpid(), worker_start_ticks="invalid-start-time")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "unknown acquiring_lock")

    def test_inaccessible_process_identity_is_unknown(self):
        result = self.status(worker_pid=os.getpid(), worker_start_ticks=None)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "unknown acquiring_lock")

    def test_terminal_journal_does_not_require_live_pid(self):
        result = self.status(result="succeeded", phase="complete")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "succeeded complete")

    def test_wrong_release_identity_is_rejected(self):
        result = self.status(release_id="2-1")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("cannot be verified", result.stderr)

    def test_success_requires_complete_phase(self):
        result = self.status(result="succeeded", phase="acquiring_lock")
        self.assertNotEqual(result.returncode, 0)


class WorkerTests(unittest.TestCase):
    def test_actual_backup_copy_failure_stops_before_maintenance_or_activation(self):
        with tempfile.TemporaryDirectory(prefix="andalas-backup-failure-") as temp:
            root = Path(temp)
            app, web, stage = fixture(root)
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
ROOT=$(cd "$2" && pwd -P)
preflight() {
 BASE=$ROOT; APP=$BASE/laravel; WEB=$BASE/public_html; STATE=$BASE/.delivery
 STAGE=$STATE/staging/release; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1
 METADATA_B64=$(base64 -w0 "$STAGE/metadata.json")
 WEB_PHP_VERSION=8.2; PHP_BIN=$(command -v php); COMPOSER_BIN=$ROOT/fake-composer.php
}
acquire_lock() { return 0; }
cp() { return 23; }
deployment_main
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root)],
                                    input=program, text=True, capture_output=True)
            self.assertNotEqual(result.returncode, 0)
            record = json.loads((stage / "status.json").read_text())
            self.assertEqual((record["result"], record["phase"]), ("failed", "backing_up"))
            self.assertEqual((app / "app/version").read_text(), "old")
            self.assertFalse((app / "storage/framework/down").exists())
            self.assertFalse((stage / "displaced").exists())
            self.assertEqual((web / "images/logo.png").read_text(), "old static logo")
            self.assertEqual(list((root / ".delivery/backups").glob("*/COMPLETE")), [])

    def test_startup_failure_reports_missing_journal_without_relaunch(self):
        with tempfile.TemporaryDirectory(prefix="andalas-startup-") as temp:
            stage = Path(temp)
            write(stage / "control/deploy.sh", "#!/usr/bin/env bash\nexit 27\n")
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
STAGE=$(cd "$2" && pwd -P)
launch_worker
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(stage)],
                                    input=program, text=True, capture_output=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("before creating a journal", result.stderr)
            self.assertTrue((stage / "supervisor.pid").is_file())
            self.assertTrue((stage / "worker.log").is_file())

    def test_second_preflight_failure_is_distinct_and_preserves_live_files(self):
        with tempfile.TemporaryDirectory(prefix="andalas-preflight-failure-") as temp:
            root = Path(temp)
            write(root / "production-sentinel", "unchanged")
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
ROOT=$(cd "$2" && pwd -P)
init_paths() { STATE=$ROOT; STAGE=$ROOT; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1; PHP_BIN=$(command -v php); }
select_php() { return 0; }
acquire_lock() { return 0; }
preflight() { die 'Synthetic second preflight failure'; return 19; }
previous_release_guard() { [[ $LOCK_HELD == true ]]; }
touch "$ROOT/metadata.json"
worker_main fixture aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa 1-1 metadata 99999 1234567890 8.3 99999 false
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root)],
                                    input=program, text=True, capture_output=True)
            self.assertNotEqual(result.returncode, 0)
            record = json.loads((root / "status.json").read_text())
            self.assertEqual(record["phase"], "worker_preflight")
            self.assertEqual(record["result"], "failed")
            self.assertNotEqual(record["exit_code"], 0)
            self.assertEqual(record["backup"], "")
            self.assertEqual((root / "production-sentinel").read_text(), "unchanged")


@unittest.skipIf(os.name == "nt", "Actual flock/chroot are exercised in the Linux validation container")
class LinuxLockTests(unittest.TestCase):
    def test_running_journal_matches_actual_worker_start_time(self):
        with tempfile.TemporaryDirectory(prefix="andalas-live-status-") as temp:
            program = r'''set -Eeuo pipefail
source "$1/common.sh"
PHP_BIN=$(command -v php); STAGE=$(cd "$2" && pwd -P)
SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1
JOURNAL_READY=true; PHASE=lock_acquired
journal running
"$PHP_BIN" "$1/status.php" "$STAGE/status.json" "$SHA" "$RELEASE_ID"
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), temp],
                                    input=program, text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout.strip(), "running lock_acquired")

    def test_worker_end_to_end_uses_actual_lock_and_preserves_production_boundaries(self):
        test_delivery.FilesystemSimulationTests().simulate("none", worker=True)

    def lock(self, root, override=""):
        program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
STATE=$(cd "$2" && pwd -P)
''' + override + "\nacquire_lock\nprintf 'lock-acquired\\n'\n"
        return subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root)],
                              input=program, text=True, capture_output=True)

    def test_actual_lock_contention_then_release_and_existing_file_reuse(self):
        with tempfile.TemporaryDirectory(prefix="andalas-real-lock-") as temp:
            root = Path(temp)
            holder = subprocess.Popen([BASH, "-c", 'exec 9>> "$1/deploy.lock"; flock -n 9; printf "ready\\n"; read -r _',
                                       "fixture", str(root)], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
            try:
                self.assertEqual(holder.stdout.readline().strip(), "ready")
                busy = self.lock(root)
                self.assertNotEqual(busy.returncode, 0)
                self.assertIn("lock is busy", busy.stderr)
            finally:
                holder.communicate("release\n", timeout=5)
            inode = (root / "deploy.lock").stat().st_ino
            free = self.lock(root)
            self.assertEqual(free.returncode, 0, free.stderr)
            self.assertEqual((root / "deploy.lock").stat().st_ino, inode)

    def test_utility_failure_is_not_reported_as_contention(self):
        with tempfile.TemporaryDirectory(prefix="andalas-lock-error-") as temp:
            result = self.lock(Path(temp), "flock() { return 69; }")
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("flock exit 69", result.stderr)
            self.assertNotIn("lock is busy", result.stderr)

    def test_unopenable_lock_is_not_reported_as_contention(self):
        with tempfile.TemporaryDirectory(prefix="andalas-lock-open-") as temp:
            root = Path(temp)
            (root / "deploy.lock").mkdir()
            result = self.lock(root)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Cannot open the deployment lock", result.stderr)

    def test_without_dev_fd_real_inventory_lock_and_journal_still_work(self):
        self.assertEqual(os.geteuid(), 0, "Run this compatibility regression in the isolated Linux container")
        with tempfile.TemporaryDirectory(prefix="andalas-no-dev-fd-") as temp:
            root = Path(temp)
            # Copy executables and their dynamic libraries into an isolated chroot.
            # No /dev/fd or /proc is mounted; no production path is used.
            for name in ["bash", "php", "dirname", "date", "flock", "sort", "cat", "stat", "realpath"]:
                binary = Path(shutil.which(name))
                target = root / "bin" / name
                target.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(binary, target)
                dependencies = subprocess.check_output(["ldd", str(binary)], text=True)
                for library in re.findall(r"(/[^\s()]+)", dependencies):
                    path = root / library.lstrip("/")
                    path.parent.mkdir(parents=True, exist_ok=True)
                    shutil.copy2(library, path)
            shutil.copytree(SCRIPTS, root / "control", ignore=shutil.ignore_patterns("tests", "__pycache__"))
            (root / "state/stage").mkdir(parents=True)
            source = (SCRIPTS / "preflight.sh").read_text()
            inventory = source[source.index("    public_list=$("):source.index("    stage_bytes=")]
            write(root / "run.sh", r'''set -Eeuo pipefail
source /control/deploy.sh
STATE=/state; STAGE=/state/stage; WEB=/missing-web
PHP_BIN=/bin/php; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1
JOURNAL_READY=true; PHASE=compatibility; WEB_PHP_VERSION=8.3
acquire_lock
public_names() { printf 'robots.txt\nimages/logo.png\n'; }
validate_public_name() { printf 'asset=%s\n' "$1"; }
''' + inventory + "\njournal running\n")
            result = subprocess.run(["chroot", str(root), "/bin/bash", "/run.sh"], text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn("asset=robots.txt", result.stdout)
            self.assertIn("asset=images/logo.png", result.stdout)
            self.assertEqual(json.loads((root / "state/stage/status.json").read_text())["result"], "running")
            self.assertFalse((root / "dev/fd").exists())
