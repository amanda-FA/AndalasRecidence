"""Schema release regressions: no hosting, credentials, or application data."""
import base64
import hashlib
import json
import re
import subprocess
import time
import tempfile
import os
import unittest
from pathlib import Path
from test_delivery import SCRIPTS


class SchemaReleaseTests(unittest.TestCase):
    def php(self, code, *args):
        return subprocess.run(['php', '-r', code, *map(str, args)], capture_output=True, text=True)

    def library(self, name, body):
        result = self.php('require $argv[1]; '+body, SCRIPTS / name)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        return result.stdout.strip()

    def test_pre_migration_rollback_records_canonical_terminal_phase(self):
        for rollback_status, expected in [(0, 'rolled_back recovered'), (1, 'rollback_failed manual_recovery_required')]:
            with self.subTest(rollback_status=rollback_status), tempfile.TemporaryDirectory() as folder:
                script = r'''source "$SOURCE/deploy.sh"
set +e
STAGE=$CASE; SCHEMA_ACTIVE=true; MAINTENANCE_STARTED=true; LIVE_STARTED=false
rollback_release() { return "$ROLLBACK_STATUS"; }
journal() { printf '%s %s' "$1" "$PHASE" > "$CASE/journal"; }
false
recover_on_exit
'''
                result = subprocess.run(['bash', '-c', script], env=os.environ | {'SOURCE': str(SCRIPTS), 'CASE': folder, 'ROLLBACK_STATUS': str(rollback_status)}, capture_output=True, text=True)
                self.assertEqual(result.returncode, 1, result.stderr)
                self.assertEqual((Path(folder) / 'journal').read_text(), expected)

    def test_exact_plan_validates_and_rejects_tampering_stale_or_missing_evidence(self):
        source = (SCRIPTS / 'migration_plan.php').read_text()
        pairs = re.findall(r"'(2026_[^']+)' => '([a-f0-9]{64})'", source)
        self.assertEqual(len(pairs), 6)
        hashes = dict(pairs)
        now = int(time.time())
        plan = {'id':'housing-20261214','migration_hashes':hashes,'writers_confirmed':True,
                'writers_checked_at':now,'web_max_execution_time':300,'web_max_input_time':240}
        metadata = {'database_plan':plan,'migration_hashes':hashes}
        script = 'require $argv[1];try{$x=delivery_schema_plan(json_decode(base64_decode($argv[2]),true),(int)$argv[3]);echo count($x);}catch(Throwable){exit(7);}'
        def run(m):
            return self.php(script, SCRIPTS / 'migration_plan.php', base64.b64encode(json.dumps(m).encode()).decode(), now)
        self.assertEqual(run(metadata).stdout, '6')
        for key, value in [('writers_confirmed',False),('writers_checked_at',now-901),
                           ('writers_checked_at',now+1),('web_max_execution_time',0),
                           ('web_max_input_time',241),('id','arbitrary-sql')]:
            with self.subTest(key=key,value=value):
                m=json.loads(json.dumps(metadata));m['database_plan'][key]=value
                self.assertEqual(run(m).returncode,7)
        for target in ('migration_hashes','database_plan'):
            m=json.loads(json.dumps(metadata))
            if target=='migration_hashes':m[target][pairs[0][0]]='0'*64
            else:m[target]['migration_hashes'][pairs[0][0]]='0'*64
            self.assertEqual(run(m).returncode,7)

    def test_ordinary_release_has_no_schema_plan(self):
        self.assertEqual(self.library('migration_plan.php', 'echo count(delivery_schema_plan([]));'), '0')

    def test_elapsed_time_or_idle_pid_without_challenge_is_not_drain_proof(self):
        self.assertEqual(self.library('writer_drain.php', '$x=[123=>["ticks"=>"42","state"=>"S"]];echo delivery_drained($x,$x,[])?"unsafe":"blocked";'), 'blocked')

    def test_single_thread_worker_acknowledgement_proves_preceding_request_ended(self):
        self.assertEqual(self.library('writer_drain.php', '$x=[123=>["ticks"=>"42","state"=>"S"]];echo delivery_drained($x,$x,[123])?"ok":"bad";'), 'ok')

    def test_partial_or_other_pid_acknowledgements_do_not_prove_completion(self):
        self.assertEqual(self.library('writer_drain.php', '$x=[123=>["ticks"=>"42","state"=>"S"],124=>["ticks"=>"43","state"=>"S"]];echo delivery_drained($x,$x,[123,999])?"unsafe":"blocked";'), 'blocked')

    def test_exited_reused_or_zombie_process_cannot_continue_its_old_request(self):
        for current in ('[]','[123=>["ticks"=>"99","state"=>"S"]]','[123=>["ticks"=>"42","state"=>"Z"]]'):
            with self.subTest(current=current):
                self.assertEqual(self.library('writer_drain.php', '$x=[123=>["ticks"=>"42","state"=>"S"]];echo delivery_drained($x,'+current+',[])?"ok":"bad";'), 'ok')

    def test_snapshot_hash_preserves_null_numeric_string_and_money(self):
        self.assertEqual(self.library('schema_data.php', '$a=[["id"=>1,"amount"=>"100.00","exit"=>null]];$b=[["exit"=>null,"amount"=>"100.00","id"=>1]];echo delivery_rows_hash($a)===delivery_rows_hash($b)?"same":"bad";'), 'same')
        self.assertEqual(self.library('schema_data.php', '$a=[["amount"=>"100.00"]];$b=[["amount"=>"100.01"]];echo delivery_rows_hash($a)!==delivery_rows_hash($b)?"different":"bad";'), 'different')

    def test_table_order_does_not_change_the_snapshot_or_allow_wrong_tables(self):
        setup = r'''$student = ["create" => "CREATE TABLE student (id INT)", "rows" => [["id" => 1]]];
            $studentRoom = ["create" => "CREATE TABLE student_room (id INT)", "rows" => [["id" => 2]]];
            $expected = ["student" => $student, "student_room" => $studentRoom];
            $actual = array_reverse($expected, true);'''
        self.assertEqual(self.library('schema_data.php', setup +
            'echo delivery_snapshot_matches($expected, $actual) ? "match" : "different";'), 'match')
        for modification in (
            'unset($actual["student"]);',
            '$actual["extra"] = $student;',
            'unset($actual["student"]); $actual["replacement"] = $student;',
            '$actual["student"]["rows"][0]["id"] = 3;',
            '$actual["student"]["create"] = "CREATE TABLE student (id BIGINT)";',
        ):
            with self.subTest(modification=modification):
                self.assertEqual(self.library('schema_data.php', setup + modification +
                    'echo delivery_snapshot_matches($expected, $actual) ? "match" : "different";'), 'different')

    def test_index_order_is_not_reported_as_data_or_schema_loss(self):
        self.assertEqual(self.library('schema_data.php', '$a="CREATE TABLE t (\n id int,\n KEY a (id),\n KEY b (id)\n)";$b="CREATE TABLE t (\n id int,\n KEY b (id),\n KEY a (id)\n)";echo delivery_canonical_schema($a)===delivery_canonical_schema($b)?"same":"bad";'), 'same')

    def drift(self, current, resuming=False):
        code='$b=["p"=>["create"=>"CREATE TABLE p (PRIMARY KEY (`id`))","rows"=>[["id"=>1,"amount"=>"100.00","key"=>null]]]];$e=["p"=>[["id"=>1,"amount"=>"100.00","key"=>"PIC"]]];echo delivery_restore_safe($b,$e,'+current+','+('true' if resuming else 'false')+')?"safe":"blocked";'
        return self.library('schema_data.php', code)

    def test_new_transaction_or_changed_payment_prevents_snapshot_restore(self):
        for rows in ('[["id"=>1,"amount"=>"100.01","key"=>null]]',
                     '[["id"=>1,"amount"=>"100.00","key"=>null],["id"=>2,"amount"=>"200.00","key"=>null]]',
                     '[["id"=>1,"amount"=>"100.00","key"=>"UNEXPLAINED"]]'):
            with self.subTest(rows=rows):
                self.assertEqual(self.drift('["p"=>["create"=>"CREATE TABLE p (PRIMARY KEY (`id`))","rows"=>'+rows+']]'),'blocked')

    def test_missing_original_row_or_table_blocks_first_restore(self):
        self.assertEqual(self.drift('[]'),'blocked')
        self.assertEqual(self.drift('["p"=>["create"=>"CREATE TABLE p (PRIMARY KEY (`id`))","rows"=>[]]]'),'blocked')

    def test_approved_transform_and_interrupted_restore_can_recover(self):
        self.assertEqual(self.drift('["p"=>["create"=>"CREATE TABLE p (PRIMARY KEY (`id`))","rows"=>[["id"=>1,"amount"=>"100.00","key"=>"PIC"]]]]'),'safe')
        self.assertEqual(self.drift('[]', True),'safe')

    def test_database_restore_is_never_automatic_after_publication(self):
        release=(SCRIPTS/'schema_release.php').read_text()
        self.assertLess(release.index("if (file_exists($stage.'/DATABASE_PUBLISHED'))"),release.index("$pdo->exec('SET FOREIGN_KEY_CHECKS=0')"))
        worker=(SCRIPTS/'deploy.sh').read_text()
        self.assertLess(worker.index('if [[ $SCHEMA_ACTIVE == true && -e $STAGE/DATABASE_PUBLISHED ]]'),worker.index('elif [[ $LIVE_STARTED == true ]]'))

    def test_schema_mutation_is_after_backup_restore_verification_and_before_activation(self):
        worker=(SCRIPTS/'deploy.sh').read_text();body=worker[worker.index('deployment_main()'):worker.index('launch_worker()')]
        self.assertLess(body.index('make_backup'),body.index('ensure_maintenance'))
        self.assertLess(body.index('schema_drain'),body.index('schema_capture_and_migrate'))
        self.assertLess(body.index('schema_capture_and_migrate'),body.index('activate_release'))
        self.assertLess(body.index('schema_health_in_maintenance'),body.index('schema_publish'))
        lifecycle=(SCRIPTS/'schema.sh').read_text()
        self.assertLess(lifecycle.index('schema_command capture'),lifecycle.index('RESTORE_VERIFIED.json'))
        self.assertLess(lifecycle.index('RESTORE_VERIFIED.json'),lifecycle.index('schema_command migrate'))

    def test_credentials_and_env_are_not_rotated_or_uploaded_by_schema_mode(self):
        for name in ('schema.sh','schema_release.php','schema_verify.sh','writer_drain.php'):
            text=(SCRIPTS/name).read_text()
            for forbidden in ('SET PASSWORD','ALTER USER','CREATE USER','GRANT ALL','--insecure'):
                self.assertNotIn(forbidden,text)
        self.assertIn('snapshot_sha256',(SCRIPTS/'schema_release.php').read_text())
        self.assertIn('DATABASE_PUBLISHED',(SCRIPTS/'diagnostics.php').read_text())

    def test_restore_waits_for_tcp_and_sends_receipt_only_on_success(self):
        script = r'''set -u
source "$SOURCE/schema_verify.sh"
RUNNER_TEMP=$CASE/runtime; mkdir "$RUNNER_TEMP"
GITHUB_RUN_ID=1; GITHUB_RUN_ATTEMPT=1; GITHUB_SHA=$(printf '%040d' 1); RELEASE_ID=1-1
REMOTE_STAGE=/stage; DEPLOY_PATH=/deployment; DEST=production; RSYNC_RSH=mock; SSH=(fake_ssh)
mark() { echo "$1" >> "$CASE/trace"; }
timeout() { while [[ $1 == --* ]]; do shift; done; shift; "$@"; }
sleep() { if [[ $MODE == timeout ]]; then SECONDS=$((SECONDS + 45)); fi; }
fail() { return 1; }
fake_ssh() {
    case "$*" in
        *schema_release.php*) printf '{"backup":"20261214T190000Z-%s-%s"}' "$GITHUB_SHA" "$RELEASE_ID" ;;
        *DATABASE_VALIDATION_FAILED*) mark rejected ;;
        *database-validation.json*) mark receipt ;;
        *) return 1 ;;
    esac
}
rsync() { cp "$CASE/database.sql" "$CASE/digest.json" "$CASE/snapshot.json" "${@: -1}"; }
docker() {
    case "$1" in
        run) mark container ;;
        exec)
            case "$*" in
                *'--protocol=TCP'*'SELECT 1'*)
                    if [[ $MODE == timeout || ! -f $CASE/retried ]]; then
                        touch "$CASE/retried"; mark bootstrap; return 1
                    fi
                    touch "$CASE/ready"; mark tcp_ready ;;
                *'CREATE DATABASE verification'*) [[ -f $CASE/ready ]] || return 1; mark create ;;
                *'--binary-mode'*) mark import; [[ $MODE != import_failure ]] ;;
                *) return 1 ;;
            esac ;;
        port) echo '127.0.0.1:20306' ;;
        rm) mark cleanup ;;
    esac
}
php() {
    if [[ $1 == -r ]]; then echo dummy-secret; else
        [[ $DELIVERY_VALIDATION_DSN == 'mysql:host=127.0.0.1;port=20306;dbname=verification;charset=utf8mb4' ]] || return 1
        mark fingerprints
    fi
}
validate_schema_backup
'''
        cases = {
            'success': (0, ['container', 'bootstrap', 'tcp_ready', 'create', 'import', 'fingerprints', 'cleanup', 'receipt']),
            'timeout': (1, ['container', 'bootstrap', 'cleanup', 'rejected']),
            'import_failure': (1, ['container', 'bootstrap', 'tcp_ready', 'create', 'import', 'cleanup', 'rejected']),
        }
        for mode, (exit_code, trace) in cases.items():
            with self.subTest(mode=mode), tempfile.TemporaryDirectory() as folder:
                p = Path(folder)
                backup = b'CREATE TABLE fixture (id INT);'
                snapshot = b'{}'
                (p/'database.sql').write_bytes(backup)
                (p/'snapshot.json').write_bytes(snapshot)
                (p/'digest.json').write_text(json.dumps({'sql_sha256': hashlib.sha256(backup).hexdigest(),
                                                         'snapshot_sha256': hashlib.sha256(snapshot).hexdigest()}))
                result = subprocess.run(['bash', '-c', script], env=os.environ | {'SOURCE': str(SCRIPTS), 'CASE': folder, 'MODE': mode}, capture_output=True, text=True)
                self.assertEqual(result.returncode, exit_code, result.stdout + result.stderr)
                self.assertEqual((p/'trace').read_text().splitlines(), trace)

    def test_validator_is_digest_pinned_and_no_backup_is_a_workflow_artifact(self):
        text=(SCRIPTS/'schema_verify.sh').read_text()
        self.assertIn('mariadb@sha256:c4186ae3f2e420e9e378fdea6b641a17f353174bfc2f13317bb8c2adcc3164e5',text)
        self.assertIn('verify-restored',text)
        workflow=(SCRIPTS.parents[1]/'.github/workflows/deploy.yml').read_text()
        self.assertNotIn('upload-artifact',workflow)
        self.assertIn('workflow_dispatch:',workflow)
        self.assertNotIn('  push:',workflow)

    def schema_flow(self, bad_receipt=False, migration_failure=False):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder); (root/'database').mkdir()
            digest={'sql_sha256':'a'*64,'snapshot_sha256':'b'*64}
            (root/'database/digest.json').write_text(json.dumps(digest))
            if bad_receipt: digest['sql_sha256']='c'*64
            (root/'database-validation.json').write_text(json.dumps(digest))
            script=r'''
set -u
source "$SOURCE/schema.sh"
STAGE=$CASE; BACKUP=$CASE; PHP_BIN=php; LIVE_STARTED=false
progress() { :; }
schema_seal_backup() { return 0; }
schema_command() { printf '%s\n' "$1" >> "$CASE/commands"; if [[ $1 == migrate && $MIGRATE_FAIL == yes ]]; then return 9; fi; }
if schema_capture_and_migrate; then result=0; else result=$?; fi
printf '%s %s' "$result" "$LIVE_STARTED"
'''
            result=subprocess.run(['bash','-c',script],env=os.environ|{'SOURCE':str(SCRIPTS),'CASE':str(root),'MIGRATE_FAIL':'yes' if migration_failure else 'no'},capture_output=True,text=True)
            self.assertEqual(result.returncode,0,result.stderr)
            commands=(root/'commands').read_text().splitlines()
            return result.stdout,commands

    def test_valid_restore_receipt_is_required_before_schema_commands(self):
        result,commands=self.schema_flow()
        self.assertEqual(result,'0 true')
        self.assertEqual(commands,['capture','writers','migrate'])

    def test_mismatched_restore_receipt_never_starts_migration(self):
        result,commands=self.schema_flow(bad_receipt=True)
        self.assertEqual(result,'1 false')
        self.assertEqual(commands,['capture'])

    def test_failed_migration_marks_live_mutation_for_coordinated_rollback(self):
        result,commands=self.schema_flow(migration_failure=True)
        self.assertEqual(result,'1 true')
        self.assertEqual(commands,['capture','writers','migrate'])

    def test_migration_pins_match_canonical_tracked_sources_not_windows_checkout_bytes(self):
        pairs=re.findall(r"'(2026_[^']+)' => '([a-f0-9]{64})'",(SCRIPTS/'migration_plan.php').read_text())
        self.assertEqual(len(pairs),6)
        for name,digest in pairs:
            with self.subTest(migration=name):
                source=(SCRIPTS.parents[1]/'database/migrations'/f'{name}.php').read_bytes()
                self.assertEqual(hashlib.sha256(source.replace(b'\r\n',b'\n')).hexdigest(),digest)
                self.assertIn(digest,(SCRIPTS/'payload.py').read_text())

    def test_writer_proof_and_ordinary_maintenance_guard_do_not_use_exempt_health_route(self):
        source=(SCRIPTS/'schema.sh').read_text()
        self.assertIn('/?delivery_drain=',source)
        self.assertNotIn('/up?delivery_drain=',source)
        self.assertIn('"$SITE_URL/") || return 1',source)
        self.assertIn("printf '/up\\n/build/manifest.json",source)

    def test_bare_idle_lsphp_is_not_exempt_without_verified_parent_proof(self):
        self.assertEqual(self.library('writer_drain.php','$x=[123=>["ticks"=>"42","state"=>"S","manager"=>true,"ppid"=>1]];echo delivery_drained($x,$x,[])?"unsafe":"blocked";'),'blocked')

    def test_verified_native_parent_does_not_need_to_serve_requests(self):
        self.assertEqual(self.library('writer_drain.php','$x=[123=>["ticks"=>"42","state"=>"S","manager"=>true,"ppid"=>1]];echo delivery_drained($x,$x,[],[123=>[125=>true]])?"ok":"bad";'),'ok')

    def test_parent_proof_never_exempts_an_unacknowledged_old_child(self):
        self.assertEqual(self.library('writer_drain.php','$x=[123=>["ticks"=>"42","state"=>"S","manager"=>true,"ppid"=>1],124=>["ticks"=>"43","state"=>"S","manager"=>false]];echo delivery_drained($x,$x,[],[123=>[125=>true]])?"unsafe":"blocked";'),'blocked')

    def test_parent_header_cannot_exempt_unknown_or_request_worker_role(self):
        self.assertEqual(self.library('writer_drain.php','$x=[123=>["ticks"=>"42","state"=>"S","manager"=>false]];echo delivery_drained($x,$x,[],[123=>[125=>true]])?"unsafe":"blocked";'),'blocked')

    def test_native_manager_requires_complete_processgroup_identity(self):
        code='$x=["ppid"=>1,"pid"=>123,"sid"=>123,"threads"=>1,"args"=>"lsphp","exe"=>"/opt/alt/php83/usr/bin/lsphp","cwd"=>"/opt/alt/php83/usr/bin","children"=>"180"];'
        self.assertEqual(self.library('writer_drain.php',code+'echo delivery_lsapi_manager($x)?"ok":"bad";'),'ok')
        for mutation in ('$x["children"]="1";','$x["sid"]=999;','$x["threads"]=2;','$x["args"]="lsphp:index.php";','$x["cwd"]="/home/site";','$x["exe"]="/tmp/lsphp";'):
            with self.subTest(mutation=mutation):
                self.assertEqual(self.library('writer_drain.php',code+mutation+'echo delivery_lsapi_manager($x)?"unsafe":"blocked";'),'blocked')

    def test_manager_with_hidden_upstream_requires_live_nonce_proven_child(self):
        setup = r'''$binary = "/opt/alt/php83/usr/bin/lsphp";
            $parent = ["ticks" => "42", "state" => "S", "manager" => true,
                "ppid" => 70, "upstream_hidden" => true, "exe" => $binary];
            $child = ["ticks" => "50", "state" => "S", "manager" => false,
                "ppid" => 123, "exe" => $binary];
            $initial = [123 => $parent];
            $current = [123 => $parent, 125 => $child];
            $proofs = [123 => [125 => true]];'''
        verify = 'echo delivery_drained($initial, $current, [], $proofs) ? "drained" : "blocked";'
        self.assertEqual(self.library('writer_drain.php', setup + verify), 'drained')
        rejected = {
            'visible upstream': '$current[123]["upstream_hidden"] = false;',
            'missing child': 'unset($current[125]);',
            'nonce received by other worker': '$proofs = [123 => [126 => true]];',
            'child is unrelated': '$current[125]["ppid"] = 124;',
            'child uses other executable': '$current[125]["exe"] = "/bin/php";',
            'child predates manager': '$current[125]["ticks"] = "41";',
            'child is zombie': '$current[125]["state"] = "Z";',
            'unacknowledged old child': '$initial[126] = $current[126] = $child;',
        }
        for case, mutation in rejected.items():
            with self.subTest(case=case):
                self.assertEqual(self.library('writer_drain.php', setup + mutation + verify), 'blocked')

    def test_parent_receipt_requires_real_503_correct_nonce_lsapi_and_distinct_parent(self):
        source=(SCRIPTS/'schema.sh').read_text()
        body=source.split("            $dir=$argv[1];",1)[1].split("\n            ' \"$STAGE\"",1)[0]
        code='$dir=$argv[1];'+body
        for status,nonce,sapi,parent,expected in [('503','a'*64,'litespeed',100,True),('200','a'*64,'litespeed',100,False),('503','b'*64,'litespeed',100,False),('503','a'*64,'cli',100,False),('503','a'*64,'litespeed',101,False)]:
            with self.subTest(status=status,nonce_valid=nonce=='a'*64,sapi=sapi,parent=parent),tempfile.TemporaryDirectory() as folder:
                root=Path(folder);(root/'drain-proof').mkdir();(root/'writer-nonce').write_text('a'*64);(root/'writer-acks.json').write_text('[]');(root/'writer-parents.json').write_text('{}')
                for i in range(1,5):
                    (root/f'drain-proof/status-{i}').write_text(status)
                    (root/f'drain-proof/header-{i}').write_text(f'HTTP/1.1 {status}\r\nX-Delivery-Proof: {nonce}\r\nX-Delivery-Worker: 101\r\nX-Delivery-Parent: {parent}\r\nX-Delivery-SAPI: {sapi}\r\n')
                result=self.php(code,root);self.assertEqual(result.returncode,0,result.stderr)
                self.assertEqual(json.loads((root/'writer-parents.json').read_text()), {str(parent): {'101': True}} if expected else [])
