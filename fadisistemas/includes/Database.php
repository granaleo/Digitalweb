<?php
/**
 * Conexión singleton a MySQL (mysqli).
 * Requiere que config.php haya definido DB_HOST, DB_USER, DB_PASS, DB_NAME.
 */
if (!defined('DB_HOST')) {
    require_once dirname(__DIR__) . '/config.php';
}

class Database
{
    /** @var Database|null */
    private static $instance = null;

    /** @var mysqli */
    private $conn;

    private function __construct()
    {
        $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($this->conn->connect_error) {
            die('Error de conexión a la base de datos: ' . htmlspecialchars($this->conn->connect_error, ENT_QUOTES, 'UTF-8'));
        }
        $this->conn->set_charset('utf8mb4');
    }

    /**
     * @return Database
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * @return mysqli
     */
    public function getConnection()
    {
        return $this->conn;
    }

    /**
     * @param string $sql
     * @return mysqli_result|bool
     */
    public function query($sql)
    {
        return $this->conn->query($sql);
    }

    /**
     * @param string $sql
     * @return mysqli_stmt|false
     */
    public function prepare($sql)
    {
        return $this->conn->prepare($sql);
    }

    /**
     * @param string $str
     * @return string
     */
    public function escape($str)
    {
        return $this->conn->real_escape_string($str);
    }

    /**
     * Último AUTO_INCREMENT generado en esta conexión (después de un INSERT exitoso).
     *
     * @return int|string
     */
    public function getLastInsertId()
    {
        return $this->conn->insert_id;
    }
}
