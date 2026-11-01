<?php

namespace App\SkiSchool;

use Illuminate\Support\Facades\Cache;

/**
 * Cache of the admin lessons list. Entries are keyed by a version that is bumped on every
 * write that can change what the list shows, so stale entries are simply never read again.
 */
class LessonsCache
{
    private const VERSION_KEY = 'lessons_version';

    public static function key(array $filters): string
    {
        return 'lessons_' . Cache::get(self::VERSION_KEY, 0) . '_' . json_encode($filters);
    }

    public static function invalidate(): void
    {
        Cache::increment(self::VERSION_KEY);
    }
}
