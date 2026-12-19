<?php

/**
 * One-request flash messages stored in the management session.
 */
final class ManagementFlash {
    public static function set(string $message): void {
        $_SESSION['management_flash'] = $message;
    }

    public static function pull(): ?string {
        $message = $_SESSION['management_flash'] ?? null;
        unset($_SESSION['management_flash']);
        return is_string($message) && $message !== '' ? $message : null;
    }
}
