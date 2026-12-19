<?php

/**
 * Daily window when the slideshow is active.
 *
 * Minutes since midnight; both null means always on.
 */
final class ActiveHours {
    private ?int $start;
    private ?int $end;

    private function __construct(?int $start, ?int $end) {
        $this->start = $start;
        $this->end = $end;
    }

    public static function alwaysOn(): self {
        return new self(null, null);
    }

    /**
     * Parses values like 07:00-23:00 or 18:00-02:00.
     *
     * @param callable(string): void|null $logger
     */
    public static function fromString(string $value, ?callable $logger = null): self {
        $value = trim($value);
        if ($value === '') {
            return self::alwaysOn();
        }

        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            $start = (int)$m[1] * 60 + (int)$m[2];
            $end = (int)$m[3] * 60 + (int)$m[4];
            if ($start === $end) {
                return self::alwaysOn();
            }
            return new self($start, $end);
        }

        $message = "Ignoring invalid ACTIVE_HOURS '$value', expected HH:MM-HH:MM";
        if ($logger !== null) {
            $logger($message);
        } else {
            error_log($message);
        }
        return self::alwaysOn();
    }

    public static function isValidPair(string $from, string $to): bool {
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        return (bool)preg_match($time, $from)
            && (bool)preg_match($time, $to)
            && $from !== $to;
    }

    public function isConfigured(): bool {
        return $this->start !== null;
    }

    public function start(): ?int {
        return $this->start;
    }

    public function end(): ?int {
        return $this->end;
    }

    public function isActiveAt(int $minutes): bool {
        if ($this->start === null || $this->end === null) {
            return true;
        }
        if ($this->start < $this->end) {
            return $minutes >= $this->start && $minutes < $this->end;
        }
        // Range crosses midnight, e.g. 18:00-02:00
        return $minutes >= $this->start || $minutes < $this->end;
    }
}
