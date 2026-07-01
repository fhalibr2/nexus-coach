<?php
/**
 * NEXUS Coach — Caching Layer
 * Suporta File, Redis, Memcached
 */

class Cache {
    private static ?CacheBackend $backend = null;

    /**
     * Inicializa backend de cache
     */
    public static function init(): CacheBackend {
        if (self::$backend !== null) {
            return self::$backend;
        }

        $type = Env::string('CACHE_BACKEND', 'file');

        self::$backend = match ($type) {
            'redis' => new RedisCacheBackend(),
            'memcached' => new MemcachedCacheBackend(),
            default => new FileCacheBackend(),
        };

        return self::$backend;
    }

    /**
     * Obtém valor do cache
     */
    public static function get(string $key): mixed {
        return self::init()->get($key);
    }

    /**
     * Armazena no cache
     */
    public static function set(string $key, mixed $value, int $ttl = 0): void {
        if ($ttl === 0) {
            $ttl = Env::integer('CACHE_TTL', 120);
        }
        self::init()->set($key, $value, $ttl);
    }

    /**
     * Remove do cache
     */
    public static function delete(string $key): void {
        self::init()->delete($key);
    }

    /**
     * Limpa todo o cache
     */
    public static function flush(): void {
        self::init()->flush();
    }

    /**
     * Obtém ou define (padrão de cache)
     */
    public static function remember(string $key, callable $callback, int $ttl = 0): mixed {
        $value = self::get($key);
        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        self::set($key, $value, $ttl);
        return $value;
    }
}

/**
 * Interface de backend de cache
 */
interface CacheBackend {
    public function get(string $key): mixed;
    public function set(string $key, mixed $value, int $ttl): void;
    public function delete(string $key): void;
    public function flush(): void;
}

/**
 * Backend de arquivo (padrão)
 */
class FileCacheBackend implements CacheBackend {
    private string $dir;

    public function __construct() {
        $this->dir = sys_get_temp_dir() . '/nexus_cache';
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }
    }

    public function get(string $key): mixed {
        $file = $this->getPath($key);
        if (!file_exists($file)) return null;

        $data = @unserialize(file_get_contents($file));
        if (!is_array($data) || !isset($data['expires'], $data['value'])) return null;

        if ($data['expires'] < time()) {
            @unlink($file);
            return null;
        }

        return $data['value'];
    }

    public function set(string $key, mixed $value, int $ttl): void {
        $file = $this->getPath($key);
        $data = [
            'expires' => time() + $ttl,
            'value' => $value,
        ];
        @file_put_contents($file, serialize($data), LOCK_EX);
    }

    public function delete(string $key): void {
        @unlink($this->getPath($key));
    }

    public function flush(): void {
        $files = glob($this->dir . '/*.cache');
        foreach ($files as $file) {
            @unlink($file);
        }
    }

    private function getPath(string $key): string {
        return $this->dir . '/' . sha1($key) . '.cache';
    }
}

/**
 * Backend Redis (opcional)
 */
class RedisCacheBackend implements CacheBackend {
    private Redis $redis;

    public function __construct() {
        $this->redis = new Redis();
        $this->redis->connect(
            Env::string('REDIS_HOST', 'localhost'),
            Env::integer('REDIS_PORT', 6379)
        );
        if ($pass = Env::string('REDIS_PASSWORD')) {
            $this->redis->auth($pass);
        }
    }

    public function get(string $key): mixed {
        $value = $this->redis->get($key);
        return $value !== false ? unserialize($value) : null;
    }

    public function set(string $key, mixed $value, int $ttl): void {
        $this->redis->setex($key, $ttl, serialize($value));
    }

    public function delete(string $key): void {
        $this->redis->del($key);
    }

    public function flush(): void {
        $this->redis->flushDB();
    }
}

/**
 * Backend Memcached (opcional)
 */
class MemcachedCacheBackend implements CacheBackend {
    private Memcached $memcached;

    public function __construct() {
        $this->memcached = new Memcached();
        $this->memcached->addServer('localhost', 11211);
    }

    public function get(string $key): mixed {
        $value = $this->memcached->get($key);
        return $value !== false ? $value : null;
    }

    public function set(string $key, mixed $value, int $ttl): void {
        $this->memcached->set($key, $value, $ttl);
    }

    public function delete(string $key): void {
        $this->memcached->delete($key);
    }

    public function flush(): void {
        $this->memcached->flush();
    }
}
