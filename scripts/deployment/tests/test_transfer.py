"""Offline transfer policy and real rsync protocol/resume; no production SSH."""

import hashlib
import os
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

from test_delivery import BASH, SCRIPTS, write


class TransferPolicyTests(unittest.TestCase):
    def transfer(self, statuses, expired=False):
        with tempfile.TemporaryDirectory(prefix="andalas-transfer-policy-") as temp:
            root = Path(temp)
            write(root / "statuses", "\n".join(map(str, statuses)) + "\n")
            program = r'''set -Eeuo pipefail
source "$1/transfer.sh"
ROOT=$(cd "$2" && pwd -P)
PAYLOAD=$ROOT/payload; REMOTE_STAGE=$ROOT/private-stage
DEPLOY_PATH=$ROOT/production
DEST=fixture@example.invalid; RSYNC_RSH=ssh
ACCOUNT_QUOTA_CHECKED_AT=$3
date() { if [[ $* == *+%s* ]]; then printf 2000000000; else printf fixture-time; fi; }
sleep() { SECONDS=$((SECONDS + $1)); }
timeout() {
 printf '%s\n' "$*" >> "$ROOT/timeouts"
 while [[ $1 == -* || $1 =~ ^[0-9]+s$ ]]; do shift; done
 "$@"
}
rsync() {
 local count=0 code
 if [[ -f $ROOT/count ]]; then read -r count < "$ROOT/count"; fi
 count=$((count + 1)); printf '%s\n' "$count" > "$ROOT/count"
 printf '%s\n' "$*" >> "$ROOT/arguments"
 code=$(sed -n "${count}p" "$ROOT/statuses")
 return "${code:-99}"
}
upload_verified_payload
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), temp, "1999999000" if expired else "2000000000"],
                                    input=program, text=True, capture_output=True)
            calls = (root / "arguments").read_text().splitlines() if (root / "arguments").exists() else []
            timers = (root / "timeouts").read_text().splitlines() if (root / "timeouts").exists() else []
            return result, calls, timers

    def test_success_uses_compression_progress_private_partial_dir_and_no_unsafe_flags(self):
        result, calls, timers = self.transfer([0])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(len(calls), 1)
        for option in ["--checksum", "--copy-dest=", "--compress", "--compress-level=3", "--info=progress2,stats2", "--outbuf=L", "--timeout=60", "--safe-links", "--protect-args"]:
            self.assertIn(option, calls[0])
        self.assertIn("/private-stage/.transfer-partials", calls[0])
        for option in ["--delete", "--inplace", "--append", "--whole-file", "--link-dest"]:
            self.assertNotIn(option, calls[0])
        self.assertEqual(len(timers), 1)

    def test_transport_retry_resumes_same_source_and_target_with_decreasing_shared_budget(self):
        result, calls, timers = self.transfer([255, 12, 0])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(len(calls), 3)
        self.assertEqual(len(set(calls)), 1)
        budgets = [int(line.split()[2][:-1]) for line in timers]
        self.assertLessEqual(budgets[0], 840)
        self.assertLessEqual(budgets[1], budgets[0] - 5)
        self.assertLessEqual(budgets[2], budgets[1] - 10)

    def test_hard_timeout_and_deterministic_failures_do_not_retry_or_launch(self):
        for status in [124, 23, 1, 2]:
            with self.subTest(status=status):
                result, calls, _ = self.transfer([status, 0])
                self.assertEqual(result.returncode, status)
                self.assertEqual(len(calls), 1)
                self.assertNotIn("--launch", result.stdout)

    def test_three_transient_failures_stop_without_an_unbounded_retry(self):
        result, calls, _ = self.transfer([255, 255, 255, 0])
        self.assertEqual(result.returncode, 255)
        self.assertEqual(len(calls), 3)

    def test_expired_quota_cannot_be_refreshed_or_used_for_an_upload(self):
        result, calls, _ = self.transfer([0], expired=True)
        self.assertEqual(result.returncode, 124)
        self.assertEqual(calls, [])
        self.assertIn("fresh account check", result.stderr)


@unittest.skipIf(os.name == "nt", "Actual rsync remote-shell protocol is exercised in Linux")
class RealRsyncTests(unittest.TestCase):
    def test_copy_basis_reuses_identical_bytes_but_never_trusts_size_or_mtime(self):
        with tempfile.TemporaryDirectory(prefix="andalas-copy-basis-") as temp:
            root = Path(temp)
            source, live, stage = root / "payload", root / "production", root / "private-stage"
            stage.mkdir()
            blob = os.urandom(262144)
            for parent in (source, live):
                path = parent / "laravel/resources/image.bin"
                path.parent.mkdir(parents=True)
                path.write_bytes(blob)
            os.utime(source / "laravel/resources/image.bin", (1700000000, 1700000000))
            os.utime(live / "laravel/resources/image.bin", (1600000000, 1600000000))
            # Same size and timestamp, different content: checksum must reject it.
            for parent, value in ((source, "Y"), (live, "X")):
                path = parent / "laravel/app/version"
                write(path, value * 128)
                os.utime(path, (1700000000, 1700000000))
            write(live / ".env", "SYNTHETIC_PROTECTED_SENTINEL=keep\n")
            before = {str(p): (p.read_bytes(), p.stat().st_mtime_ns, p.stat().st_mode)
                      for p in live.rglob("*") if p.is_file()}
            relay = root / "local-rsh"
            write(relay, '#!/usr/bin/env bash\nset -Eeuo pipefail\nshift\nexec "$@"\n')
            relay.chmod(0o755)
            harness = r'''set -Eeuo pipefail
source "$1/transfer.sh"
ROOT=$(cd "$2" && pwd -P)
PAYLOAD=$ROOT/payload; REMOTE_STAGE=$ROOT/private-stage; DEPLOY_PATH=$ROOT/production
RSYNC_RSH=$ROOT/local-rsh; DEST=fixture
ACCOUNT_QUOTA_CHECKED_AT=$(date -u +%s)
upload_verified_payload
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), temp], input=harness,
                                    text=True, capture_output=True, timeout=15)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            literal = re.search(r"Literal data:\s*([\d,]+)", result.stdout)
            self.assertIsNotNone(literal, result.stdout)
            self.assertLess(int(literal.group(1).replace(',', '')), 1024)
            for path in source.rglob("*"):
                if path.is_file():
                    target = stage / path.relative_to(source)
                    self.assertEqual(path.read_bytes(), target.read_bytes())
                    self.assertNotEqual(target.stat().st_ino, (live / path.relative_to(source)).stat().st_ino)
            self.assertFalse((stage / ".env").exists())
            self.assertEqual(before, {str(p): (p.read_bytes(), p.stat().st_mtime_ns, p.stat().st_mode)
                                      for p in live.rglob("*") if p.is_file()})

    def test_interrupted_compressed_transfer_resumes_and_preserves_production_files(self):
        with tempfile.TemporaryDirectory(prefix="andalas-real-rsync-") as temp:
            root = Path(temp)
            source = root / "payload"
            stage = root / "private-stage"
            stage.mkdir()
            write(source / "laravel/a/same.php", "<?php // first\n" * 100)
            write(source / "laravel/b/same.php", "<?php // different\n" * 100)
            write(source / "public-static/robots.txt", "User-agent: *\n")
            # Incompressible data + a test-only bandwidth cap makes interruption
            # deterministic; these flags are NOT part of production transfer.
            (source / "laravel/blob.bin").write_bytes(os.urandom(262144))
            write(root / "production/.env", "LOCAL_TEST_SENTINEL=preserve\n")
            before = (root / "production/.env").read_bytes()
            relay = root / "local-rsh"
            write(relay, r'''#!/usr/bin/env bash
set -Eeuo pipefail
shift
count=0
if [[ -f $TRANSFER_TEST_ROOT/relays ]]; then read -r count < "$TRANSFER_TEST_ROOT/relays"; fi
count=$((count + 1)); printf '%s\n' "$count" > "$TRANSFER_TEST_ROOT/relays"
if ((count == 1)); then
 # A lost remote-shell connection reports 255. Do not confuse the fixture's
 # short receiver cutoff with the production sender's hard overall deadline.
 if timeout --signal=TERM 0.5s "$@"; then exit 0; else exit 255; fi
fi
exec "$@"
''')
            relay.chmod(0o755)
            # GNU timeout executes a binary directly, so put the test-only cap
            # in an executable wrapper rather than a Bash function it cannot see.
            rsync_binary = shutil.which('rsync')
            write(root / "bin/rsync", '#!/usr/bin/env bash\nexec "' + rsync_binary + '" --bwlimit=128 "$@"\n')
            (root / "bin/rsync").chmod(0o755)
            harness = r'''set -Eeuo pipefail
source "$1/transfer.sh"
export TRANSFER_TEST_ROOT; TRANSFER_TEST_ROOT=$(cd "$2" && pwd -P)
PAYLOAD=$TRANSFER_TEST_ROOT/payload; REMOTE_STAGE=$TRANSFER_TEST_ROOT/private-stage
DEPLOY_PATH=$TRANSFER_TEST_ROOT/production
RSYNC_RSH=$TRANSFER_TEST_ROOT/local-rsh; DEST=fixture
export PATH="$TRANSFER_TEST_ROOT/bin:$PATH"
ACCOUNT_QUOTA_CHECKED_AT=$(date -u +%s)
# Actual sender and receiver, connected with local pipes instead of real SSH.
sleep() {
 find "$REMOTE_STAGE/.transfer-partials" -type f -printf '%s\n' > "$TRANSFER_TEST_ROOT/partial-sizes"
}
upload_verified_payload
'''
            result = subprocess.run([BASH, "-s", "--", str(SCRIPTS), temp], input=harness, text=True, capture_output=True, timeout=30)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertGreaterEqual(int((root / "relays").read_text()), 2)
            self.assertTrue(any(int(n) > 0 for n in (root / "partial-sizes").read_text().splitlines()))
            for path in source.rglob("*"):
                if path.is_file():
                    target = stage / path.relative_to(source)
                    self.assertEqual(hashlib.sha256(path.read_bytes()).digest(), hashlib.sha256(target.read_bytes()).digest())
            self.assertEqual((root / "production/.env").read_bytes(), before)
            self.assertFalse((stage / "supervisor.pid").exists())


class StagingEvidenceTests(unittest.TestCase):
    @unittest.skipIf(os.name == "nt", "Uses Linux diagnostic fixtures")
    def test_unlaunched_staging_reports_missing_and_corrupt_files_without_activation(self):
        from test_diagnostics import diagnostic, server
        with server() as (root, _, _, stage):
            missing = stage / "laravel/app/version"
            missing.unlink()
            write(stage / "laravel/vendor/version", "corrupt")
            before = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in stage.rglob("*") if p.is_file()}
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 0, result.stdout)
            transfer = report["releases"][0]["transfer"]
            self.assertEqual(transfer["state"], "INCOMPLETE")
            self.assertGreaterEqual(transfer["missing_or_invalid_files"], 2)
            self.assertGreater(transfer["present_payload_bytes"], 0)
            self.assertEqual(before, {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in stage.rglob("*") if p.is_file()})

    @unittest.skipIf(os.name == "nt", "Uses Linux diagnostic fixtures")
    def test_complete_unlaunched_staging_is_not_misreported_as_a_deployed_release(self):
        from test_diagnostics import diagnostic, server
        with server() as (root, _, _, _):
            result, report = diagnostic(root)
            self.assertEqual(result.returncode, 0, result.stdout)
            self.assertEqual(report["releases"][0]["transfer"]["state"], "COMPLETE_UNLAUNCHED")
            self.assertIsNone(report["current"])
