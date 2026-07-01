<?php
/**
 * NEXUS Coach — Security Middleware
 * CSRF protection, rate limiting, input sanitization
 */

class SecurityMiddleware {
    private static string $sessionKey = 'nexus_csrf_token';
    private static array $rateLimits = [];

    /**
     * Middleware que verifica CSRF token em requisições POST/PUT/DELETE
     */
    public static function csrf(): void {
        session_start();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') return;

        $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $sessionToken = $_SESSION[self::$sessionKey] ?? '';

        if (empty($token) || !hash_equals($sessionToken, $token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF token inválido']);
            exit;
        }
    }

    /**
     * Gera novo CSRF token e armazena na sessão
     */
    public static function generateCsrfToken(): string {
        session_start();
        if (empty($_SESSION[self::$sessionKey])) {
            $_SESSION[self::$sessionKey] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::$sessionKey];
    }

    /**
     * Rate limiting por IP
     * Retorna true se dentro do limite, false se excedido
     */
    public static function checkRateLimit(string $endpoint = 'default'): bool {
        $ip = self::getClientIp();
        $key = "rate_limit:{$ip}:{$endpoint}";
        $file = sys_get_temp_dir() . '/' . md5($key) . '.tmp';

        $limit = Env::integer('RATE_LIMIT_REQUESTS', 10);
        $window = Env::integer('RATE_LIMIT_WINDOW', 60);

        $now = time();
        $requests = [];

        if (file_exists($file)) {
            $data = @unserialize(file_get_contents($file));
            if (is_array($data)) {
                // Remove requisições fora da janela
                $requests = array_filter($data, fn($t) => $now - $t < $window);
            }
        }

        if (count($requests) >= $limit) {
            http_response_code(429);
            echo json_encode(['ok' => false, 'error' => 'Rate limit excedido']);
            exit;
        }

        $requests[] = $now;
        @file_put_contents($file, serialize($requests), LOCK_EX);

        return true;
    }

    /**
     * Sanitiza input contra XSS
     */
    public static function sanitizeInput(string $input): string {
        return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Sanitiza array recursivamente
     */
    public static function sanitizeArray(array $data): array {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $sanitized[self::sanitizeInput((string)$key)] = is_array($value)
                ? self::sanitizeArray($value)
                : self::sanitizeInput((string)$value);
        }
        return $sanitized;
    }

    /**
     * Valida email com filtro
     */
    public static function validateEmail(string $email): bool {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Valida URL
     */
    public static function validateUrl(string $url): bool {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Força HTTPS em produção
     */
    public static function enforceHttps(): void {
        if (!Env::isProduction()) return;
        if (!Env::bool('FORCE_HTTPS')) return;

        if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
            header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
            exit;
        }
    }

    /**
     * Headers de segurança
     */
    public static function setSecurityHeaders(): void {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

        if (Env::isProduction()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    /**
     * Obtém IP do cliente (com suporte a proxies)
     */
    private static function getClientIp(): string {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = trim(explode(',', $_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
        return '0.0.0.0';
    }
}
