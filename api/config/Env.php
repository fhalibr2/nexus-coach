<?php
/**
 * NEXUS Coach — Environment Configuration Loader
 * Carrega variáveis de .env e oferece getter type-safe
 */

class Env {
    private static array $cache = [];
    private static bool $loaded = false;

    /**
     * Carrega variáveis de .env no PHP
     */
    public static function load(string $path = '.env'): void {
        if (self::$loaded) return;

        if (!file_exists($path)) {
            throw new RuntimeException(".env não encontrado em: $path");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            // Ignora comentários
            if (str_starts_with(trim($line), '#')) continue;

            // Parseia KEY=VALUE
            if (strpos($line, '=') === false) continue;

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Remove aspas
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }

            self::$cache[$key] = $value;
            $_ENV[$key] = $value;
        }

        self::$loaded = true;
    }

    /**
     * Obtém string segura
     */
    public static function string(string $key, string $default = ''): string {
        return (string)(self::$cache[$key] ?? $_ENV[$key] ?? $default);
    }

    /**
     * Obtém inteiro seguro
     */
    public static function integer(string $key, int $default = 0): int {
        $val = self::$cache[$key] ?? $_ENV[$key] ?? $default;
        return (int)$val;
    }

    /**
     * Obtém booleano seguro
     */
    public static function bool(string $key, bool $default = false): bool {
        $val = strtolower((string)(self::$cache[$key] ?? $_ENV[$key] ?? ''));
        if (in_array($val, ['true', '1', 'yes', 'on'])) return true;
        if (in_array($val, ['false', '0', 'no', 'off', ''])) return false;
        return $default;
    }

    /**
     * Obtém array CSV
     */
    public static function array(string $key, array $default = []): array {
        $val = self::$cache[$key] ?? $_ENV[$key] ?? '';
        if (!$val) return $default;
        return array_map('trim', explode(',', $val));
    }

    /**
     * Verifica se está em modo debug
     */
    public static function isDebug(): bool {
        return self::bool('APP_DEBUG', false);
    }

    /**
     * Verifica ambiente
     */
    public static function isProduction(): bool {
        return self::string('APP_ENV') === 'production';
    }
}
