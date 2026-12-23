<?php
// Minimal WHMCS stand-ins for running the module functions offline.
namespace WHMCS\Database {
    class FakeCollection extends \ArrayIterator { public function toArray() { return $this->getArrayCopy(); } }
    class FakeQuery {
        public $table; public $conds = []; public $or = false;
        public function __construct($t) { $this->table = $t; }
        public function where($c, $op = null, $v = null) {
            if ($c instanceof \Closure) { $g = new FakeQuery($this->table); $g->or = true; $c($g); $this->conds[] = ['group', $g]; return $this; }
            if (func_num_args() === 2) { $v = $op; $op = '='; }
            $this->conds[] = [$op, $c, $v]; return $this;
        }
        public function orWhere($c, $op = null, $v = null) { return func_num_args() === 2 ? $this->where($c, $op) : $this->where($c, $op, $v); }
        public function whereIn($c, $v) { $this->conds[] = ['in', $c, $v]; return $this; }
        public function whereNotIn($c, $v) { $this->conds[] = ['notin', $c, $v]; return $this; }
        public function whereNotNull($c) { $this->conds[] = ['notnull', $c, null]; return $this; }
        public function orderBy($c, $d = 'asc') { return $this; }
        public function distinct() { return $this; }
        public function test($r) {
            $results = [];
            foreach ($this->conds as $cond) {
                if ($cond[0] === 'group') { $results[] = $cond[1]->test($r); continue; }
                [$op, $c, $v] = $cond; $x = $r[$c] ?? null;
                switch ($op) {
                    case '=': $results[] = strcasecmp((string) $x, (string) $v) === 0; break;
                    case '!=': $results[] = strcasecmp((string) $x, (string) $v) !== 0; break;
                    case '>': $results[] = $x > $v; break;
                    case 'in': $results[] = in_array($x, $v); break;
                    case 'notin': $results[] = !in_array($x, $v, true); break;
                    case 'notnull': $results[] = $x !== null; break;
                }
            }
            if (!$results) return true;
            return $this->or ? in_array(true, $results, true) : !in_array(false, $results, true);
        }
        private function rows() { return array_values(array_filter(Capsule::$data[$this->table] ?? [], [$this, 'test'])); }
        public function get($cols = []) { return new FakeCollection(array_map(function ($r) { return (object) $r; }, array_reverse($this->rows()))); }
        public function first($cols = []) { $r = $this->rows(); return $r ? (object) $r[0] : null; }
        public function pluck($v, $k = null) { $out = []; foreach ($this->rows() as $r) { if ($k) $out[$r[$k]] = $r[$v]; else $out[] = $r[$v]; } return new FakeCollection(array_reverse($out, (bool) $k)); }
        public function exists() { return (bool) $this->rows(); }
        public function value($c) { $r = $this->rows(); return $r ? ($r[0][$c] ?? null) : null; }
        public function insert($vals) { Capsule::$data[$this->table][] = $vals; return true; }
        public function update($vals) { foreach (Capsule::$data[$this->table] ?? [] as $i => $r) { if ($this->test($r)) Capsule::$data[$this->table][$i] = $vals + $r; } return 1; }
        public function delete() { foreach (Capsule::$data[$this->table] ?? [] as $i => $r) { if ($this->test($r)) unset(Capsule::$data[$this->table][$i]); } return 1; }
    }
    class FakeSchema { public function hasTable($t) { return true; } public function hasColumn($t, $c) { return true; } public function create($t, $f) {} public function table($t, $f) {} }
    class Capsule {
        public static $data = [];
        public static function table($t) { return new FakeQuery($t); }
        public static function schema() { return new FakeSchema(); }
    }
}
namespace WHMCS\Domains\DomainLookup {
    class ResultsList extends \ArrayObject {}
    class SearchResult {
        const STATUS_NOT_REGISTERED = 'available'; const STATUS_REGISTERED = 'registered'; const STATUS_RESERVED = 'reserved'; const STATUS_UNKNOWN = 'unknown';
        public $sld; public $tld; public $status;
        public function __construct($sld, $tld) { $this->sld = $sld; $this->tld = $tld; }
        public function setStatus($s) { $this->status = $s; }
    }
}
namespace {
    if (!defined('WHMCS')) define('WHMCS', true);
    $GLOBALS['activity'] = [];
    $GLOBALS['modulelog'] = [];
    function logActivity($m) { $GLOBALS['activity'][] = $m; }
    function logModuleCall(...$a) { $GLOBALS['modulelog'][] = $a; }
    function decrypt($v) { return $v; }
    function localAPI($cmd, $args = []) { $GLOBALS['localapicalls'][] = [$cmd, $args]; return $GLOBALS['localapi'][$cmd][$args['clientid'] ?? ''] ?? ['result' => 'error', 'message' => 'Client Not Found']; }
    function getClientsDetails($userid = '', $contactid = '') { return $GLOBALS['clientsdetails']["$userid:$contactid"]; }
}
