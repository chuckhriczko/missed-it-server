<?php
namespace App\Services;
use Carbon\CarbonImmutable;
// Nearly Home's room of the day. Scores for a day go in as room "daily-YYYY-MM-DD" on Standard, and the day maps to one
// campaign room, whose ceiling applies. The game picks the same room the same way (SpaceDaily.cs): every chapter's
// rooms 02-09 in chapter order, stepping 37 places a day from 2026-12-01, so each room comes round once in 64 days.
// Each day has two boards. The plain key is the Expert version, whose twist (smaller docks, no kit) only lowers scores.
// "daily-YYYY-MM-DD-standard" is the Standard version (the room as designed), added after the plain key was in use, so
// older games keep posting to the Expert board. The room's own ceiling holds for both.
class DailyRoom
{
    public const EPOCH = '2026-12-01', STEP = 37, STANDARD = '-standard', PATTERN = '/^daily-(\d{4}-\d{2}-\d{2})(?:-standard)?$/D';

    public static function rooms(): array
    {
        $rooms = [];
        foreach (config('leaderboard.chapters') as $chapter) for ($i = 2; $i <= 9; $i++) $rooms[] = sprintf('%s-%02d', $chapter, $i);
        return $rooms;
    }

    public static function key(CarbonImmutable $day): string { return 'daily-'.$day->format('Y-m-d'); }

    // The campaign room behind a day's key, or null for a key that isn't a real day.
    public static function room(string $key): ?string
    {
        if (!preg_match(self::PATTERN, $key, $m)) return null;
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $m[1], 'UTC');
        if (!$day || $day->format('Y-m-d') !== $m[1]) return null;
        $days = (int) CarbonImmutable::parse(self::EPOCH, 'UTC')->diffInDays($day, false);
        if ($days < 0) return null;
        $rooms = self::rooms();
        return $rooms[($days * self::STEP) % count($rooms)];
    }

    // Scores are taken for yesterday, today and tomorrow in UTC, so every time zone can play its own date.
    public static function open(string $key): bool
    {
        if (self::room($key) === null) return false;
        $today = CarbonImmutable::now('UTC')->startOfDay();
        return in_array(substr($key, 0, 16), [self::key($today->subDay()), self::key($today), self::key($today->addDay())], true);
    }

    // Boards stay readable for 60 days.
    public static function listed(string $key): bool
    {
        if (self::room($key) === null) return false;
        $day = CarbonImmutable::createFromFormat('!Y-m-d', substr($key, 6, 10), 'UTC');
        return $day->lte(CarbonImmutable::now('UTC')->addDay()) && $day->gte(CarbonImmutable::now('UTC')->subDays(60)->startOfDay());
    }
}
