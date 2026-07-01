<?php
/**
 * NEXUS Coach — Centralized Logging
 * Logs estruturados em JSON com níveis de severidade
 */

class Logger {
    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3,
        'critical' => 4,
    ];

    private static string $logDir = '';
    private static int $minLevel = 0;

    public static function init(): void {
        self::$logDir = Env::string('LOG_DIR', 'logs');
        $level = Env::string('LOG_LEVEL', 'info');
        self::$minLevel = self::LEVELS[$level] ?? self::LEVELS['info'];

        if (!is_dir(self::$logDir)) {
            mkdir(self::$logDir, 0755, true);
        }
    }

    public static function debug(string $message, array $context = []): void {
        self::log('debug', $message, $context);
    }

    public static function info(string $message, array $context = []): void {
        self::log('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void {
        self::log('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void {
        self::log('error', $message, $context);
    }

    public static function critical(string $message, array $context = []): void {
        self::log('critical', $message, $context);
    }

    private static function log(string $level, string $message, array $context = []): void {
        if (self::LEVELS[$level] < self::$minLevel) {
            return;
        }

        self::init();

        $entry = [
            'timestamp' => date('c'),
            'level' => strtoupper($level),
            'message' => $message,
            'context' => $context,
            'request_id' => $_SERVER['X-Request-ID'] ?? uniqid('req_'),
        ];

        // Arquivo por dia
        $file = self::$logDir . '/' . date('Y-m-d') . '.log';
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);

        // Console em development
        if (Env::isDebug()) {
            error_log("[$level] $message");
        }
    }

    /**
     * Limpa logs antigos (retenção configurável)
     */
    public static function cleanup(): void {
        self::init();
        $retention = Env::integer('LOG_RETENTION_DAYS', 30);
        $cutoff = time() - ($retention * 86400);

        $files = glob(self::$logDir . '/*.log');
        foreach ($files as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
