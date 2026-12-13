"""Offline checks only: synthetic files, mocked GitHub/SSH/HTTP/DB and no Laravel bootstrap.

Run: python -B -m unittest discover -s scripts/deployment/tests -v
"""

import base64
import hashlib
import io
import json
import os
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
import zipfile
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

SCRIPTS = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(SCRIPTS))
sys.dont_write_bytecode = True
import ci_gate  # noqa: E402
import payload  # noqa: E402

SHA = "a" * 40
BASH = (r"C:\Program Files\Git\bin\bash.exe" if os.name == "nt" else shutil.which("bash"))


def write(path, content):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content, encoding="utf-8", newline="\n")


def vite(root, version="new"):
    write(root / "assets/app.js", "// " + version)
    write(root / "assets/app.css", "/* " + version + " */")
    write(root / "manifest.json", json.dumps({
        "resources/js/app.js": {"file": "assets/app.js", "isEntry": True},
        "resources/css/app.css": {"file": "assets/app.css", "isEntry": True},
    }))


class GateTests(unittest.TestCase):
    def test_dispatch_quota_inputs_are_fresh_positive_and_bound_to_this_run(self):
        now = datetime.now(timezone.utc)
        dispatch = {"head_sha": SHA, "head_branch": "main", "event": "workflow_dispatch",
                    "path": ".github/workflows/deploy.yml", "created_at": now.isoformat()}
        env = {"INPUT_QUOTA_CONFIRMED": "true", "INPUT_ACCOUNT_FREE_BYTES": "999999999",
               "INPUT_ACCOUNT_FREE_INODES": "999999", "INPUT_WEB_PHP_VERSION": "8.3"}
        result = ci_gate.dispatch_configuration(dispatch, SHA, env, now.timestamp())
        self.assertEqual(result["web_php_version"], "8.3")
        self.assertEqual(result["quota_checked_at"], str(int(now.timestamp())))
        for override in [{"INPUT_QUOTA_CONFIRMED": "false"}, {"INPUT_ACCOUNT_FREE_BYTES": "1; touch x"},
                         {"INPUT_ACCOUNT_FREE_INODES": "0"}, {"INPUT_WEB_PHP_VERSION": "unconfirmed"}]:
            with self.subTest(override=override), self.assertRaises(RuntimeError):
                ci_gate.dispatch_configuration(dispatch, SHA, env | override, now.timestamp())
        for override in [{"head_sha": "b" * 40}, {"head_branch": "feature/evil"}, {"event": "push"},
                         {"created_at": (now - timedelta(minutes=16)).isoformat()},
                         {"created_at": (now + timedelta(minutes=1)).isoformat()}]:
            with self.subTest(override=override), self.assertRaises(RuntimeError):
                ci_gate.dispatch_configuration(dispatch | override, SHA, env, now.timestamp())

    def test_environment_gate_rejects_tags_wildcards_and_reports_unavailable_type(self):
        env = {"deployment_branch_policy": {"custom_branch_policies": True, "protected_branches": False}}
        ci_gate.require_protected_environment(env, [{"name": "main", "type": "branch"}])
        with mock.patch("builtins.print") as notice:
            ci_gate.require_protected_environment(env, [{"name": "main"}])
            notice.assert_called_once()
        for policies in [[], [{"name": "main", "type": "unknown"}], [{"name": "main", "type": "tag"}],
                         [{"name": "*", "type": "branch"}],
                         [{"name": "main", "type": "branch"}, {"name": "other", "type": "branch"}]]:
            with self.subTest(policies=policies), self.assertRaises(RuntimeError):
                ci_gate.require_protected_environment(env, policies)
        with self.assertRaises(RuntimeError):
            ci_gate.require_protected_environment({}, [{"name": "main", "type": "branch"}])

    def run_record(self, **overrides):
        result = {"id": 7, "workflow_id": 3, "head_sha": SHA, "head_branch": "main", "event": "push",
                  "path": ".github/workflows/ci.yml", "head_repository": {"full_name": "owner/repo"},
                  "status": "completed", "conclusion": "success", "run_attempt": 1}
        result.update(overrides)
        return result

    def test_accepts_only_matching_main_push_workflow_sha(self):
        run = self.run_record()
        self.assertEqual(ci_gate.select_run({"id": 3}, [run], SHA, "owner/repo"), run)
        for override in [{"head_sha": "b" * 40}, {"head_branch": "feature/example"}, {"event": "pull_request"},
                         {"workflow_id": 4}, {"path": ".github/workflows/other.yml"},
                         {"head_repository": {"full_name": "attacker/fork"}}]:
            with self.subTest(override=override), self.assertRaises(RuntimeError):
                ci_gate.select_run({"id": 3}, [self.run_record(**override)], SHA, "owner/repo")

    def test_latest_matching_run_must_succeed(self):
        for override in [{"status": "in_progress", "conclusion": None}, {"conclusion": "failure"},
                         {"conclusion": "cancelled"}]:
            with self.subTest(override=override), self.assertRaises(RuntimeError):
                ci_gate.select_run({"id": 3}, [self.run_record(), self.run_record(id=8, **override)], SHA, "owner/repo")

    def test_artifact_requires_exact_name_lifetime_and_digest(self):
        valid = {"id": 1, "name": "vite-build-" + SHA, "expired": False,
                 "expires_at": (datetime.now(timezone.utc) + timedelta(days=1)).isoformat(), "digest": "sha256:" + "c" * 64}
        self.assertEqual(ci_gate.select_artifact([valid], SHA), valid)
        for override in [{"name": "vite-build-" + "b" * 40}, {"expired": True}, {"digest": ""},
                         {"expires_at": "2000-01-01T00:00:00Z"}]:
            with self.subTest(override=override), self.assertRaises(RuntimeError):
                ci_gate.select_artifact([valid | override], SHA)
        with self.assertRaises(RuntimeError):
            ci_gate.select_artifact([valid, valid], SHA)

    def test_main_move_and_non_main_dispatch_stop_before_download(self):
        env = {"GITHUB_SHA": SHA, "GITHUB_REPOSITORY": "owner/repo", "GITHUB_REF": "refs/heads/main",
               "GITHUB_EVENT_NAME": "workflow_dispatch", "GH_TOKEN": "synthetic-not-a-token"}
        client = mock.Mock()
        client.get.return_value = {"object": {"sha": "b" * 40}}
        with mock.patch.dict(os.environ, env), mock.patch.object(sys, "argv", ["ci_gate.py"]), \
                mock.patch.object(ci_gate, "GitHub", return_value=client), self.assertRaises(RuntimeError):
            ci_gate.main()
        client.archive.assert_not_called()
        with mock.patch.dict(os.environ, env | {"GITHUB_REF": "refs/heads/feature/example"}), \
                mock.patch.object(sys, "argv", ["ci_gate.py"]), self.assertRaises(RuntimeError):
            ci_gate.main()


class ArtifactTests(unittest.TestCase):
    def test_payload_allowlist_excludes_environment_storage_ci_and_custom_entrypoint(self):
        with tempfile.TemporaryDirectory(prefix="andalas-payload-test-") as temp:
            root = Path(temp)
            workspace, artifact, target = root / "workspace", root / "vite", root / "payload"
            tracked = []
            for unit in payload.UNITS:
                if unit == "vendor":
                    write(workspace / "vendor/autoload.php", "<?php // synthetic dependency")
                    continue
                name = unit if unit in ("artisan", "composer.json", "composer.lock") else unit + "/fixture.php"
                write(workspace / name, '{"packages": []}' if unit == "composer.lock" else "<?php // synthetic")
                tracked.append(name)
            for name in ["config/midtrans.php", "public/images/logo.png", "public/robots.txt", "public/index.php",
                         "public/.htaccess", ".env", ".env.testing", "storage/app/private/upload", "public/storage/gedung/upload",
                         "database/database.sqlite", "phpunit.ci.xml", ".github/workflows/ci.yml"]:
                write(workspace / name, "synthetic fixture, never a credential")
                tracked.append(name)
            vite(artifact)
            with mock.patch.object(payload.subprocess, "check_output", return_value="\x00".join(tracked).encode()), \
                    mock.patch.object(payload.subprocess, "run"):
                payload.build_payload(workspace, artifact, target, SHA)
            for name in [".env", ".env.testing", "storage", ".git", "public", "database/database.sqlite", "phpunit.ci.xml", ".github"]:
                self.assertFalse((target / "laravel" / name).exists(), name)
            self.assertFalse((target / "public-static/index.php").exists())
            self.assertFalse((target / "public-static/.htaccess").exists())
            self.assertFalse((target / "public-static/storage").exists())
            self.assertTrue((target / "public-static/images/logo.png").is_file())
            metadata = (target / "metadata.json").read_bytes()
            result = subprocess.run(["php", str(SCRIPTS / "verify_files.php"), str(target), str(target / "FILES.sha256"),
                                     "stage", base64.b64encode(metadata).decode()], capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    def test_rejects_traversal_absolute_windows_paths_and_symlink_archives(self):
        for name in ["../outside", "/outside", "C:/outside", "assets/../../outside"]:
            with self.subTest(name=name), self.assertRaises(ValueError):
                payload.safe_path(name)
        data = io.BytesIO()
        with zipfile.ZipFile(data, "w") as archive:
            item = zipfile.ZipInfo("assets/link")
            item.external_attr = 0o120777 << 16
            archive.writestr(item, "../../outside")
        with tempfile.TemporaryDirectory(prefix="andalas-artifact-test-") as temp, self.assertRaises(ValueError):
            payload.extract_artifact(data.getvalue(), Path(temp) / "extract")

    def test_build_requires_both_entries_and_existing_nonempty_assets(self):
        with tempfile.TemporaryDirectory(prefix="andalas-artifact-test-") as temp:
            root = Path(temp)
            vite(root)
            payload.validate_build(root)
            (root / "assets/app.css").unlink()
            with self.assertRaises(ValueError):
                payload.validate_build(root)

    def test_artifact_cannot_contain_php_or_environment_files(self):
        for name in ["malicious.php", ".env.testing"]:
            with tempfile.TemporaryDirectory(prefix="andalas-artifact-test-") as temp:
                root = Path(temp)
                vite(root)
                write(root / name, "synthetic")
                with self.assertRaises(ValueError):
                    payload.validate_build(root)


def fixture(root):
    """Build ONLY beneath the caller's TemporaryDirectory, never under production paths."""
    root = root.resolve()
    if root == Path(root.anchor) or "/home/u977213750/" in root.as_posix():
        raise RuntimeError("Unsafe simulation root")
    app, web = root / "laravel", root / "public_html"
    stage = root / ".delivery/staging/release"
    artisan = '''<?php
    $dir=__DIR__.'/storage/framework';
    if (($argv[1]??'')==='down') {file_put_contents($dir.'/down','{}');file_put_contents($dir.'/maintenance.php','fixture');}
    if (($argv[1]??'')==='up') {foreach(['down','maintenance.php'] as $p) if(is_file($dir.'/'.$p)) unlink($dir.'/'.$p);}
    '''
    for base, version in [(app, "old"), (stage / "laravel", "new")]:
        for unit in payload.UNITS:
            if unit in ("artisan", "composer.json", "composer.lock"):
                write(base / unit, artisan if unit == "artisan" else "{}")
            else:
                write(base / unit / "version", version)
        write(base / "bootstrap/cache/.gitignore", "*\n!.gitignore\n")
        write(base / "config/midtrans.php", "<?php // unchanged protected Midtrans configuration")
        write(base / "database/migrations/2026_01_01_fixture.php", "<?php // unchanged")
    (app / ".git").mkdir()
    write(app / ".env", "LOCAL_SIMULATION_ONLY=1\n")
    write(app / "storage/app/private/user-document", "preserve private upload")
    write(app / "storage/app/public/gedung/user-photo", "preserve public upload")
    (app / "storage/framework/views").mkdir(parents=True)
    write(web / "index.php", "protected custom index")
    write(web / ".htaccess", "protected custom htaccess")
    write(web / "storage/gedung/marker", "storage link stand-in on Windows")
    write(web / "images/logo.png", "old static logo")
    write(web / "images/retired.png", "old managed static asset")
    write(web / "images/user-upload.png", "unmanaged public file")
    vite(web / "build", "old")
    vite(stage / "public-build")
    write(stage / "public-static/images/logo.png", "new static logo")
    write(stage / "public-static/robots.txt", "new robots")
    write(root / ".delivery/current.json", json.dumps({"sha": "b" * 40}))
    write(root / ".delivery/public-files.lst", "images/logo.png\nimages/retired.png\n")
    write(root / "fake-composer.php", '<?php echo "Composer version 2.9.8 fixture\\n";')
    files = sorted(p for p in stage.rglob("*") if p.is_file())
    sums = "".join(hashlib.sha256(p.read_bytes()).hexdigest() + "  " + p.relative_to(stage).as_posix() + "\n" for p in files)
    write(stage / "FILES.sha256", sums)
    metadata = {"sha": SHA, "bytes": sum(p.stat().st_size for p in files), "php_baseline": "8.2",
                "migration_hashes": {"2026_01_01_fixture": hashlib.sha256(b"<?php // unchanged").hexdigest()},
                "public_files": ["images/logo.png", "robots.txt"], "required_extensions": [],
                "files_digest": hashlib.sha256(sums.encode()).hexdigest()}
    write(stage / "metadata.json", json.dumps(metadata))
    return app, web, stage


class FilesystemSimulationTests(unittest.TestCase):
    def test_custom_maintenance_include_must_precede_autoload_and_bootstrap(self):
        with tempfile.TemporaryDirectory(prefix="andalas-entrypoint-test-") as temp:
            root = Path(temp)
            includes = ["../laravel/storage/framework/maintenance.php", "../laravel/vendor/autoload.php", "../laravel/bootstrap/app.php"]
            for paths, expected in [(includes, 0), ([includes[1], includes[0], includes[2]], 1)]:
                write(root / "index.php", "\n".join(paths) + "\n$app->usePublicPath(__DIR__);\n")
                result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root)],
                                        input='source "$1/common.sh"\nWEB=$(cd "$2" && pwd -P)\nPHP_BIN=$(command -v php)\ncheck_entrypoint\n',
                                        capture_output=True, text=True, encoding="utf-8")
                self.assertEqual(result.returncode, expected, result.stdout + result.stderr)

    def test_quota_confirmation_rejects_missing_stale_future_or_unknown_inode_values(self):
        program = r'''source "$1/common.sh"
ACCOUNT_FREE_BYTES=$2
ACCOUNT_FREE_INODES=$3
ACCOUNT_QUOTA_CHECKED_AT=$4
check_quota_attestation
'''
        now = int(datetime.now().timestamp())
        cases = [("999999999", "99999", str(now), 0), ("", "99999", str(now), 1),
                 ("999999999", "", str(now), 1), ("999999999", "99999", str(now - 1000), 1),
                 ("999999999", "99999", str(now + 1000), 1)]
        for free, inodes, timestamp, expected in cases:
            with self.subTest(free=free, inodes=inodes, timestamp=timestamp):
                result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), free, inodes, timestamp],
                                        input=program, capture_output=True, text=True, encoding="utf-8")
                self.assertEqual(result.returncode, expected, result.stdout + result.stderr)

    def test_unapproved_deployment_root_is_rejected_before_any_server_operation(self):
        result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), SHA],
                                input='source "$1/common.sh"\ninit_paths /tmp/not-the-production-root "$2" 1-1\n',
                                capture_output=True, text=True, encoding="utf-8")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Unexpected deployment root", result.stderr)

    def test_common_library_can_be_streamed_without_a_remote_script_file(self):
        code = (SCRIPTS / "common.sh").read_text(encoding="utf-8") + '\nprintf "stream-ready\\n"\n'
        result = subprocess.run([BASH, "--noprofile", "--norc", "-s"], input=code,
                                capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("stream-ready", result.stdout)

    def test_preflight_public_inventory_streams_current_previous_and_empty_lists(self):
        source = (SCRIPTS / "preflight.sh").read_text(encoding="utf-8")
        inventory = source[source.index("    public_list=$("):source.index("    stage_bytes=")]
        self.assertNotIn("<(", inventory)
        with tempfile.TemporaryDirectory(prefix="andalas-inventory-test-") as temp:
            root = Path(temp)
            write(root / "public-files.lst", "images/logo.png\nimages/retired.png\n")
            for current, previous, expected in [
                ("images/logo.png\nrobots.txt", True, ["images/logo.png", "images/retired.png", "robots.txt"]),
                ("", False, []),
            ]:
                with self.subTest(current=current, previous=previous):
                    program = r'''set -Eeuo pipefail
STATE=$(cd "$1" && pwd -P)
WEB=$STATE/missing-web
if [[ $3 == false ]]; then STATE=$STATE/missing-state; fi
CURRENT=$(printf '%s' "$2" | base64 -d)
public_names() { if [[ -n $CURRENT ]]; then printf '%s\n' "$CURRENT"; fi; }
validate_public_name() { printf '%s\n' "$1"; }
die() { printf '%s\n' "$1" >&2; return 1; }
''' + inventory
                    encoded_current = base64.b64encode(current.encode()).decode()
                    result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(root), encoded_current, str(previous).lower()],
                                            input=program, capture_output=True, text=True, encoding="utf-8")
                    self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                    self.assertEqual(result.stdout.splitlines(), expected)

    def test_activation_rejects_failed_inventory_before_moving_files(self):
        with tempfile.TemporaryDirectory(prefix="andalas-inventory-failure-") as temp:
            root = Path(temp)
            app, web, stage = fixture(root)
            program = r'''set -Eeuo pipefail
source "$1/deploy.sh"
STAGE=$(cd "$2" && pwd -P)
public_names() { return 9; }
activate_release
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(stage)],
                                    input=program, capture_output=True, text=True, encoding="utf-8")
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Could not read the public asset inventory", result.stderr)
            self.assertFalse((stage / "displaced").exists())
            self.assertEqual((app / "app/version").read_text(), "old")
            self.assertTrue((web / "build").is_dir())

    def simulate(self, failure, worker=False):
        with tempfile.TemporaryDirectory(prefix="andalas-delivery-simulation-") as temp:
            root = Path(temp)
            app, web, stage = fixture(root)
            protected = [app / ".env", app / "config/midtrans.php", web / "index.php", web / ".htaccess",
                         app / "storage/app/private/user-document", app / "storage/app/public/gedung/user-photo",
                         web / "storage/gedung/marker", web / "images/user-upload.png"]
            before = {p: p.read_bytes() for p in protected}
            harness = r'''#!/usr/bin/env bash
set -Eeuo pipefail
ROOT=$(cd -- "$1" && pwd -P)
source "$2/deploy.sh"
FAILURE=$3
preflight() {
 BASE=$ROOT; APP=$BASE/laravel; WEB=$BASE/public_html; STATE=$BASE/.delivery
 STAGE=$STATE/staging/release; SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; RELEASE_ID=1-1
 METADATA_B64=$(base64 -w0 "$STAGE/metadata.json")
 WEB_PHP_VERSION=8.2; PHP_BIN=$(command -v php); COMPOSER_BIN=$ROOT/fake-composer.php
}
# Mock only infrastructure; the activation, checksums, backup and rollback are real.
flock() { return 0; }
curl() { printf 503; }
protected_fingerprint() { sha256sum "$APP/.env" "$WEB/index.php" "$WEB/.htaccess"; printf 'fixture-storage-link\n'; }
cache_release() {
 if [[ $FAILURE == term && $(cat "$APP/app/version") == new ]]; then kill -TERM "$$"; fi
 if [[ $FAILURE == retry && $(cat "$APP/app/version") == old && ! -f $STATE/cache-failed ]]; then
   touch "$STATE/cache-failed"; return 7
 fi
 if [[ $FAILURE == cache && $(cat "$APP/app/version") == new ]]; then return 7; fi
 printf '%s' "$(cat "$APP/app/version")" > "$APP/bootstrap/cache/rebuilt"
}
read_only_probe() { return 0; }
# Legacy filesystem fixtures mock infrastructure observations only. Real
# diagnostic decisions and the locked guard have separate regression coverage.
diagnose_server() { return 0; }
previous_release_guard() { return 0; }
recovery_capacity() { return 0; }
health_check() {
 local version
 version=$(cat "$APP/app/version")
 if [[ $FAILURE == corrupt && $version == new ]]; then printf corrupt > "$BACKUP/laravel/app/version"; return 8; fi
 if [[ ( $FAILURE == health || $FAILURE == retry ) && $version == new ]]; then return 8; fi
 if [[ $FAILURE == oldhealth ]]; then return 8; fi
 printf '%s' "$version" > "$STATE/verified-health"
}
mv() {
 if [[ $FAILURE == files && ${2:-} == "$STAGE/laravel/vendor" && ! -f $STATE/injected ]]; then
   touch "$STATE/injected"; return 9
 fi
 command mv "$@"
}
deployment_main
'''
            if worker:
                harness = harness.rsplit("deployment_main", 1)[0] + r'''
# Use the actual worker entrypoint and actual Linux flock; only infrastructure
# preflight/HTTP/cache remain the same synthetic fixtures used above.
preflight
init_paths() { preflight; }
select_php() { PHP_BIN=$(command -v php); }
unset -f flock
worker_main "$ROOT" "$SHA" "$RELEASE_ID" "$METADATA_B64" 999999999 1234567890 8.2 999999 false
'''
            script = root / "simulation.sh"
            write(script, harness)
            result = subprocess.run([BASH, "--noprofile", "--norc", str(script), str(root), str(SCRIPTS), failure],
                                    capture_output=True, text=True, encoding="utf-8", errors="replace")
            if failure == "retry":
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertEqual(json.loads((stage / "status.json").read_text())["result"], "rollback_failed")
                self.assertTrue((app / "storage/framework/down").exists())
                if os.name == "nt":
                    # Native Windows PHP converts Git Bash argv paths to C:/... .
                    # Linux journals use POSIX paths; reproduce that format here.
                    record = json.loads((stage / "status.json").read_text())
                    posix_root = subprocess.check_output([BASH, "--noprofile", "--norc", "-c",
                                                          'cd -- "$1" && pwd -P', "fixture", str(root)], text=True).strip()
                    record["backup"] = posix_root + "/.delivery/backups/" + Path(record["backup"]).name
                    write(stage / "status.json", json.dumps(record))
                recovery = harness.rsplit("deployment_main", 1)[0] + r'''
init_paths() { preflight; }
select_php() { PHP_BIN=$(command -v php); }
manual_recovery "$ROOT" aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa 1-1 8.2
'''
                write(script, recovery)
                recovered = subprocess.run([BASH, "--noprofile", "--norc", str(script), str(root), str(SCRIPTS), "none"],
                                           capture_output=True, text=True, encoding="utf-8", errors="replace")
                self.assertEqual(recovered.returncode, 0, recovered.stdout + recovered.stderr)
                self.assertIn("Rollback restored", recovered.stdout)
                result.stdout += recovered.stdout
            for path, content in before.items():
                self.assertEqual(path.read_bytes(), content, str(path))
            if failure == "none":
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertEqual((app / "app/version").read_text(), "new")
                self.assertEqual(json.loads((root / ".delivery/current.json").read_text())["sha"], SHA)
                self.assertFalse((web / "images/retired.png").exists())
                self.assertEqual((web / "robots.txt").read_text(), "new robots")
            elif failure in ("corrupt", "oldhealth"):
                self.assertNotEqual(result.returncode, 0)
                self.assertIn("ROLLBACK FAILED", result.stderr)
                self.assertNotIn("Rollback restored", result.stdout)
            else:
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("Rollback restored", result.stdout, result.stdout + result.stderr)
                for unit in ["app", "vendor", "resources", "routes"]:
                    self.assertEqual((app / unit / "version").read_text(), "old")
                self.assertEqual((web / "images/logo.png").read_text(), "old static logo")
                self.assertTrue((web / "images/retired.png").exists())
                self.assertFalse((web / "robots.txt").exists())
                self.assertEqual((root / ".delivery/verified-health").read_text(), "old")
                self.assertEqual(json.loads((root / ".delivery/current.json").read_text())["sha"], "b" * 40)
            # A corrupt backup must not reopen a release whose health check failed.
            self.assertEqual((app / "storage/framework/down").exists(), failure in ("corrupt", "oldhealth"))
            self.assertEqual((app / "storage/framework/maintenance.php").exists(), failure in ("corrupt", "oldhealth"))
            state = json.loads((stage / "status.json").read_text())
            expected_state = "succeeded" if failure == "none" else ("rollback_failed" if failure in ("corrupt", "oldhealth") else "rolled_back")
            self.assertEqual(state["result"], expected_state)
            backups = list((root / ".delivery/backups").glob("*/COMPLETE"))
            self.assertEqual(len(backups), 1)
            for name in [".env", "storage", ".git"]:
                self.assertFalse((backups[0].parent / "laravel" / name).exists())

    def test_successful_activation_preserves_unmanaged_and_persistent_files(self):
        self.simulate("none")

    def test_partial_file_activation_rolls_back(self):
        self.simulate("files")

    def test_cache_failure_rolls_back(self):
        self.simulate("cache")

    def test_term_signal_after_activation_rolls_back(self):
        self.simulate("term")

    def test_detached_worker_survives_launcher_hangup_and_cannot_launch_twice(self):
        with tempfile.TemporaryDirectory(prefix="andalas-worker-test-") as temp:
            root = Path(temp)
            stage = root / "stage"
            write(stage / "control/deploy.sh", r'''#!/usr/bin/env bash
trap 'printf hup > "$1/../result"; exit 77' HUP
sleep 1
printf completed > "$(dirname "$0")/../../result"
''')
            harness = r'''
source "$1/deploy.sh"
STAGE=$(cd -- "$2" && pwd -P)
launch_worker
kill -HUP "$$"
'''
            result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(stage)],
                                    input=harness, capture_output=True, text=True, encoding="utf-8")
            self.assertNotEqual(result.returncode, 0)
            for _ in range(50):
                if (root / "result").exists():
                    break
                time.sleep(0.1)
            self.assertTrue((root / "result").is_file(), (stage / "worker.log").read_text())
            self.assertEqual((root / "result").read_text(), "completed")
            repeated = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(stage)],
                                      input=harness, capture_output=True, text=True, encoding="utf-8")
            self.assertNotEqual(repeated.returncode, 0)
            self.assertIn("already launched", repeated.stderr)

    def test_manual_recovery_can_retry_an_interrupted_restore(self):
        self.simulate("retry")

    def test_failed_health_of_restored_release_keeps_maintenance(self):
        self.simulate("oldhealth")

    def test_http_health_uses_stateless_up_by_default_and_sessions_only_on_opt_in(self):
        with tempfile.TemporaryDirectory(prefix="andalas-health-test-") as temp:
            root = Path(temp)
            vite(root / "build")
            harness = r'''
source "$1/common.sh"
source "$1/health-check.sh"
WEB=$(cd -- "$2" && pwd -P); PHP_BIN=$(command -v php)
CHECK_SESSION_PAGES=$3
check_layout() { return 0; }
read_only_probe() { [[ $1 == health ]]; }
http_ok() { printf 'REQUEST %s\n' "$1"; }
health_check
'''
            for optional in ["false", "true"]:
                result = subprocess.run([BASH, "--noprofile", "--norc", "-s", "--", str(SCRIPTS), str(root), optional],
                                        input=harness, capture_output=True, text=True, encoding="utf-8")
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                paths = [line.removeprefix("REQUEST ") for line in result.stdout.splitlines() if line.startswith("REQUEST ")]
                self.assertIn("/up", paths)
                self.assertIn("/build/assets/app.js", paths)
                self.assertIn("/build/assets/app.css", paths)
                self.assertEqual("/" in paths, optional == "true")
                self.assertEqual("/login" in paths, optional == "true")

    def test_failed_health_check_rolls_back(self):
        self.simulate("health")

    def test_corrupt_backup_never_claims_successful_rollback(self):
        self.simulate("corrupt")

    def test_dry_run_never_sends_remote_write_commands_and_cleans_key_material(self):
        with tempfile.TemporaryDirectory(prefix="andalas-dry-run-simulation-") as temp:
            root = Path(temp)
            _, _, stage = fixture(root / "server")
            runner = root / "runner"
            shutil.copytree(stage, runner / "delivery-payload")
            script = root / "dry.sh"
            write(script, r'''#!/usr/bin/env bash
set -Eeuo pipefail
export RUNNER_TEMP
RUNNER_TEMP=$(cd "$1" && pwd -P)
export TEST_LOG=$RUNNER_TEMP/ssh-calls
ssh() { cat >/dev/null; printf '%s\n' "$*" >> "$TEST_LOG"; }
ssh-keygen() { return 0; }
rsync() { [[ $* == *--dry-run* ]] || return 99; printf 'read-only synchronization plan\n'; }
# Run mocked infrastructure through the production timeout wrapper, without
# replacing the timeout/connection regression checks in test_runtime.py.
timeout() { while [[ $1 == -* || $1 =~ ^[0-9]+s$ ]]; do shift; done; "$@"; }
export -f ssh ssh-keygen rsync timeout
bash "$2/runner.sh"
''')
            sha = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=SCRIPTS).decode().strip()
            env = os.environ | {"GITHUB_REF": "refs/heads/main", "GITHUB_EVENT_NAME": "workflow_dispatch",
                                "GITHUB_SHA": sha, "CI_RUN_ID": "7", "GITHUB_RUN_ID": "123", "GITHUB_RUN_ATTEMPT": "1",
                                "DRY_RUN": "true", "SSH_HOST": "example.invalid", "SSH_PORT": "22", "SSH_USERNAME": "fixture",
                                "SSH_PRIVATE_KEY": "SYNTHETIC-NOT-A-KEY", "SSH_KNOWN_HOSTS": "synthetic-host-key",
                                "DEPLOY_PATH": "/home/u977213750/domains/andalasresidence.hannahguesthouse.id",
                                "ACCOUNT_FREE_BYTES": "999999999", "ACCOUNT_FREE_INODES": "999999", "ACCOUNT_QUOTA_CHECKED_AT": str(int(datetime.now().timestamp())),
                                "WEB_PHP_VERSION": "8.2"}
            result = subprocess.run([BASH, "--noprofile", "--norc", str(script), str(runner), str(SCRIPTS)],
                                    cwd=SCRIPTS.parents[1], env=env, capture_output=True, text=True, encoding="utf-8", errors="replace")
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            calls = (runner / "ssh-calls").read_text()
            self.assertEqual(len(calls.splitlines()), 1)
            self.assertIn("bash -s --", calls)
            self.assertNotIn("mkdir", calls)
            self.assertFalse((runner / "andalas-delivery-ssh/key").exists())
            self.assertFalse((runner / "andalas-delivery-ssh/known_hosts").exists())


if __name__ == "__main__":
    unittest.main()
