<?php

class Configuration {
    private const CONFIG_FILE = 'config.json';
    /** @var array<string, mixed> */
    private array $fileConfig = [];
    /** @var callable(string): (string|false) */
    private $envProvider;

    // Synthetic album ID used to select Immich favorites as a slideshow source
    const FAVORITES_ID = 'favorites';

    const IMMICH_URL = 'IMMICH_URL';
    const IMMICH_API_KEY = 'IMMICH_API_KEY';
    const ALBUM_ID = 'ALBUM_ID';
    const CAROUSEL_DURATION = 'CAROUSEL_DURATION';
    const RANDOM_ORDER = 'RANDOM_ORDER';
    const CROP = 'CROP_TO_SCREEN';
    const IMAGE_QUALITY = 'IMAGE_QUALITY';
    const IMAGE_CACHE_DIR = 'IMAGE_CACHE_DIR';
    const IMAGE_CACHE_TTL = 'IMAGE_CACHE_TTL';
    const IMAGE_CACHE_MAX_MB = 'IMAGE_CACHE_MAX_MB';
    const ORIENTATION = 'IMAGES_ORIENTATION';
    const BACKGROUND_COLOR = 'BACKGROUND_COLOR';
    const STATUS_BAR_STYLE = 'STATUS_BAR_STYLE';
    const TRANSITION_SECONDS = 'TRANSITION_SECONDS';
    const SHOW_INFO = 'SHOW_INFO';
    const SHOW_CLOCK = 'SHOW_CLOCK';
    const SHOW_CONTROLS = 'SHOW_CONTROLS';
    const ACTIVE_HOURS = 'ACTIVE_HOURS';
    const RESTRICT_TO_ENABLED = 'RESTRICT_TO_ENABLED';
    const MANAGEMENT_USER = 'MANAGEMENT_USER';
    const MANAGEMENT_PASSWORD = 'MANAGEMENT_PASSWORD';

    // Alternative environment variable names, checked when the main one is unset.
    // CSS_BACKGROUND_COLOR is accepted as an alias of BACKGROUND_COLOR for
    // setups that still use the old name.
    private const ENV_ALIASES = [
        self::BACKGROUND_COLOR => 'CSS_BACKGROUND_COLOR',
    ];

    public function __construct(?string $configFile = null, ?callable $envProvider = null) {
        $file = self::resolvePath($configFile);
        $this->envProvider = $envProvider ?? static fn(string $key) => getenv($key);
        if (file_exists($file)) {
            $data = json_decode((string)file_get_contents($file), true);
            $this->fileConfig = is_array($data) ? $data : [];
        }
    }

    private static function resolvePath(?string $configFile): string {
        $file = $configFile ?? self::CONFIG_FILE;
        if (preg_match('#^(?:/|[A-Za-z]:[\\\\/])#', $file) === 1) {
            return $file;
        }
        return __DIR__ . '/' . $file;
    }

    public function get(string $key): mixed {
        if (isset($this->fileConfig[$key])) {
            return $this->fileConfig[$key];
        }
        // getenv() returns false for missing variables, which would defeat the
        // null coalescing (?? ) defaults used by the callers
        $value = ($this->envProvider)($key);
        if ($value === false && isset(self::ENV_ALIASES[$key])) {
            $value = ($this->envProvider)(self::ENV_ALIASES[$key]);
        }
        return $value === false ? null : $value;
    }

    public function getString(string $key, string $default = ''): string {
        $value = $this->get($key);
        return $value === null ? $default : (string)$value;
    }

    public function getInt(string $key, int $default): int {
        $value = $this->get($key);
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }
        return (int)$value;
    }

    public function getBool(string $key, bool $default = false): bool {
        $value = $this->get($key);
        if ($value === null) {
            return $default;
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Writes config.json atomically (temp file in the same directory + rename)
     * so concurrent requests cannot read a half-written file.
     *
     * @param array<string, mixed> $config
     */
    public static function save(array $config, ?string $configFile = null): void {
        $file = self::resolvePath($configFile);
        $json = json_encode($config, JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new Exception("Unable to encode configuration file $file");
        }

        $directory = realpath(dirname($file));
        if ($directory === false || !is_dir($directory)) {
            throw new Exception("Unable to write configuration file $file");
        }

        $tmp = @tempnam($directory, '.config-');
        if ($tmp === false || dirname($tmp) !== $directory) {
            if ($tmp !== false) {
                @unlink($tmp);
            }
            throw new Exception("Unable to write configuration file $file");
        }

        $handle = @fopen($tmp, 'wb');
        if ($handle === false) {
            @unlink($tmp);
            throw new Exception("Unable to write configuration file $file");
        }

        $written = false;
        try {
            if (@flock($handle, LOCK_EX)) {
                $bytes = @fwrite($handle, $json);
                if ($bytes === strlen($json) && @fflush($handle)) {
                    if (function_exists('fsync')) {
                        @fsync($handle);
                    }
                    $written = true;
                }
                @flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }

        if (!$written || !@chmod($tmp, 0600) || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new Exception("Unable to write configuration file $file");
        }
    }

    /**
     * Removes config.json so environment variables apply again.
     */
    public static function delete(?string $configFile = null): void {
        $file = self::resolvePath($configFile);
        if (file_exists($file) && !@unlink($file)) {
            throw new Exception("Unable to remove configuration file $file");
        }
    }
}
