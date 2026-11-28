<?php

namespace App\Pages;

/**
 * Slugs a Main site Page may not take: each is the first path segment of an existing route, file or directory, so
 * a Page at `/{slug}` would never be reached. A Department's Page (`/departments/{department}/{slug}`) may use them.
 */
final class ReservedSlugs
{
    public const SLUGS = [
        // Public routes (routes/web.php).
        'posts', 'downloads', 'contact', 'styleguide', 'csrf-token', 'departments',
        // Sign-in and account routes (routes/auth.php).
        'login', 'logout', 'forgot-password', 'reset-password', 'confirm-password', 'verify-email', 'settings',
        // Admin, actions, uploads and the health check.
        'dashboard', 'admin', 'api', 'up',
        // Served as files or directories before the application.
        'storage', 'build',
    ];

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::SLUGS, true);
    }
}
