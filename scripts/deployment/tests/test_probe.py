"""Offline execution of the production probe's health block; no real DB or app."""

import json
import subprocess
import unittest

from test_delivery import SCRIPTS


class ProbeHealthTests(unittest.TestCase):
    def run_health(self, condition):
        source = (SCRIPTS / "read_only.php").read_text(encoding="utf-8")
        start = source.index("        $request = Illuminate\\Http\\Request::create('/up', 'GET');")
        end = source.index("\n    }\n    echo 'Verified PHP", start)
        block = source[start:end]
        harness = r'''<?php
namespace Illuminate\Http {
    class Request {
        public static function create($uri, $method) {
            if ($uri !== '/up' || $method !== 'GET') throw new \LogicException('Unexpected request');
            return new self;
        }
    }
}
namespace Illuminate\Support\Facades {
    class DB {
        public static function connection() { return $GLOBALS['connection']; }
    }
}
namespace {
    $condition = $argv[1];
    $events = [];
    $connection = new class {
        public function statement($sql) { $GLOBALS['events'][] = $sql; }
        public function beginTransaction() { $GLOBALS['events'][] = 'begin'; }
        public function select($sql) {
            $GLOBALS['events'][] = $sql;
            if ($GLOBALS['condition'] === 'db_failure') throw new \RuntimeException('Synthetic SELECT failure');
        }
        public function rollBack() { $GLOBALS['events'][] = 'rollback'; }
    };
    // Match Laravel 12's API: deliberately no getMiddleware() method.
    $kernel = new class {
        public function getGlobalMiddleware() {
            return $GLOBALS['condition'] === 'global_session'
                ? ['Illuminate\\Session\\Middleware\\StartSession'] : [];
        }
    };
    $route = new class {
        public function uri() { return $GLOBALS['condition'] === 'wrong_route' ? 'login' : 'up'; }
    };
    $router = new class {
        public function getRoutes() { return $this; }
        public function match($request) { return $GLOBALS['route']; }
        public function gatherRouteMiddleware($route) {
            return $GLOBALS['condition'] === 'route_session'
                ? ['Illuminate\\Session\\Middleware\\StartSession'] : [];
        }
    };
    $app = new class implements \ArrayAccess {
        public function make($class) { return $GLOBALS['kernel']; }
        public function offsetExists($key): bool { return $key === 'router'; }
        public function offsetGet($key): mixed { return $GLOBALS['router']; }
        public function offsetSet($key, $value): void { throw new \LogicException('No writes'); }
        public function offsetUnset($key): void { throw new \LogicException('No writes'); }
    };
    try {
__HEALTH_BLOCK__
        echo json_encode(['ok' => true, 'events' => $events]);
    } catch (\Throwable $error) {
        echo json_encode(['ok' => false, 'type' => get_class($error), 'message' => $error->getMessage(), 'events' => $events]);
        exit(1);
    }
}
'''
        program = harness.replace("__HEALTH_BLOCK__", block)
        result = subprocess.run(["php", "-r", program.removeprefix("<?php"), condition], text=True, capture_output=True)
        self.assertTrue(result.stdout, result.stderr)
        return result.returncode, json.loads(result.stdout)

    def test_laravel_12_global_middleware_api_accepts_stateless_up(self):
        code, report = self.run_health("safe")
        self.assertEqual(code, 0, report)
        self.assertTrue(report["ok"])
        self.assertEqual(report["events"], ['SET TRANSACTION READ ONLY', 'begin', 'SELECT 1', 'rollback'])

    def test_session_on_route_is_rejected_before_database_access(self):
        code, report = self.run_health("route_session")
        self.assertNotEqual(code, 0)
        self.assertIn('not stateless', report["message"])
        self.assertEqual(report["events"], [])

    def test_global_session_is_rejected_before_database_access(self):
        code, report = self.run_health("global_session")
        self.assertNotEqual(code, 0)
        self.assertIn('not stateless', report["message"])
        self.assertEqual(report["events"], [])

    def test_wrong_route_cannot_satisfy_health_check(self):
        code, report = self.run_health("wrong_route")
        self.assertNotEqual(code, 0)
        self.assertEqual(report["events"], [])

    def test_failed_select_still_rolls_back_read_only_transaction(self):
        code, report = self.run_health("db_failure")
        self.assertNotEqual(code, 0)
        self.assertEqual(report["message"], 'Synthetic SELECT failure')
        self.assertEqual(report["events"], ['SET TRANSACTION READ ONLY', 'begin', 'SELECT 1', 'rollback'])
