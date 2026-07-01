<?php
/**
 * NEXUS Coach — Database Abstraction Layer
 * Suporta SQLite (default) e PostgreSQL
 */

class Database {
    private static ?PDO $connection = null;
    private static string $type = 'sqlite';

    /**
     * Inicializa conexão com banco de dados
     */
    public static function connect(): PDO {
        if (self::$connection !== null) {
            return self::$connection;
        }

        self::$type = Env::string('DB_TYPE', 'sqlite');

        try {
            if (self::$type === 'sqlite') {
                self::$connection = self::connectSqlite();
            } elseif (self::$type === 'postgres') {
                self::$connection = self::connectPostgres();
            } else {
                throw new Exception('Tipo de BD não suportado: ' . self::$type);
            }

            self::$connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

            return self::$connection;
        } catch (PDOException $e) {
            throw new RuntimeException('Erro de conexão BD: ' . $e->getMessage());
        }
    }

    /**
     * Conexão SQLite
     */
    private static function connectSqlite(): PDO {
        $path = Env::string('DB_PATH', 'data/nexus.db');

        // Cria diretório se não existir
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $dsn = 'sqlite:' . $path;
        return new PDO($dsn);
    }

    /**
     * Conexão PostgreSQL
     */
    private static function connectPostgres(): PDO {
        $host = Env::string('DB_HOST', 'localhost');
        $port = Env::integer('DB_PORT', 5432);
        $name = Env::string('DB_NAME', 'nexus_coach');
        $user = Env::string('DB_USER', 'postgres');
        $pass = Env::string('DB_PASSWORD', '');

        $dsn = "pgsql:host=$host;port=$port;dbname=$name";
        return new PDO($dsn, $user, $pass);
    }

    /**
     * Executa query com prepared statement
     */
    public static function query(string $sql, array $params = []): PDOStatement {
        $stmt = self::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Retorna primeira linha
     */
    public static function queryOne(string $sql, array $params = []): ?array {
        $stmt = self::query($sql, $params);
        return $stmt->fetch() ?: null;
    }

    /**
     * Retorna todas as linhas
     */
    public static function queryAll(string $sql, array $params = []): array {
        $stmt = self::query($sql, $params);
        return $stmt->fetchAll();
    }

    /**
     * Retorna um valor escalar
     */
    public static function queryScalar(string $sql, array $params = []): mixed {
        $row = self::queryOne($sql, $params);
        return $row ? array_values($row)[0] : null;
    }

    /**
     * Executa INSERT/UPDATE/DELETE
     */
    public static function execute(string $sql, array $params = []): int {
        $stmt = self::query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * ID da última inserção
     */
    public static function lastInsertId(): string {
        return self::connect()->lastInsertId();
    }

    /**
     * Inicia transação
     */
    public static function beginTransaction(): void {
        self::connect()->beginTransaction();
    }

    /**
     * Confirma transação
     */
    public static function commit(): void {
        self::connect()->commit();
    }

    /**
     * Reverte transação
     */
    public static function rollback(): void {
        self::connect()->rollback();
    }
}
