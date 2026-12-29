<?php
/**
 * Tools in mysql
 * نفس أسماء الدوال الأصلية، لكن القيم تُمرَّر باستعلامات محضرة وأسماء الأعمدة تُتحقق.
 * @see https://t.me/api_tele  (مرجع مكتوب في الملف الأصلي)
 */
require_once __DIR__ . '/bootstrap.php';

class mysql_api_code
{
    private $db;

    function __construct($db) { $this->db = $db; }

    private static function ident($name) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) { throw new InvalidArgumentException('bad identifier'); }
        return "`$name`";
    }

    /** ينفذ استعلاماً محضراً؛ يعيد صفوفاً لـ SELECT وعدد الصفوف المتأثرة لغيره */
    public function query($sql, array $params = []) {
        $st = $this->db->prepare($sql);
        if ($params) {
            $values = array_values($params);
            $st->bind_param(str_repeat('s', count($values)), ...$values);
        }
        $st->execute();
        $res = $st->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : $st->affected_rows;
    }
    public function insert_id() { return $this->db->insert_id; }

    /** معاملة ذرية: إما تنجح كل الخطوات أو لا شيء */
    public function transaction(callable $fn) {
        $this->db->begin_transaction();
        try {
            $r = $fn($this);
            $this->db->commit();
            return $r;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function sql_write($table, array $row) {
        $cols = implode(',', array_map([self::class, 'ident'], array_keys($row)));
        $marks = implode(',', array_fill(0, count($row), '?'));
        return $this->query('INSERT INTO ' . self::ident($table) . " ($cols) VALUES ($marks)", $row);
    }
    public function sql_read($dir, $file) {
        return array_column($this->sql_readarray($dir), $file);
    }
    public function sql_readarray($dir) {
        return $this->query('SELECT * FROM ' . self::ident($dir));
    }
    public function sql_readarray_count($dir) {
        return (int) $this->query('SELECT COUNT(*) AS c FROM ' . self::ident($dir))[0]['c'];
    }
    public function sql_edit($dir, $file, $new, $where, $where_value) {
        return $this->query('UPDATE ' . self::ident($dir) . ' SET ' . self::ident($file) . '=? WHERE ' . self::ident($where) . '=?', [$new, $where_value]);
    }
    public function sql_del($dir, $file, $value) {
        return $this->query('DELETE FROM ' . self::ident($dir) . ' WHERE ' . self::ident($file) . '=?', [$value]);
    }
    /** للمطور فقط: لا تمرر لها مدخلات مستخدم */
    public function sql_create_table($name, $names_col = []) {
        return mysqli_query($this->db, 'CREATE TABLE ' . self::ident($name) . ' (' . implode(',', $names_col) . ')');
    }
    /** للمطور فقط: لا تمرر لها مدخلات مستخدم */
    public function sql_add_col($name_T, $name_col) {
        return mysqli_query($this->db, 'ALTER TABLE ' . self::ident($name_T) . " ADD $name_col");
    }
    public function sql_select($dir, $where, $is) {
        $r = $this->query('SELECT * FROM ' . self::ident($dir) . ' WHERE ' . self::ident($where) . '=? LIMIT 1', [$is]);
        return $r ? $r[0] : false;
    }
    /** تعيد مصفوفة فارغة بدل false (كان count(false) يوقف PHP 8) */
    public function sql_select_all($dir, $where, $is) {
        return $this->query('SELECT * FROM ' . self::ident($dir) . ' WHERE ' . self::ident($where) . '=?', [$is]);
    }
    public function sql_count($dir, $where, $is) {
        return count($this->sql_select_all($dir, $where, $is));
    }
}

include_once __DIR__ . '/config.php';
$sql = new mysql_api_code($db);
