<?php

/**
 * -------------------------------------------------------------------------
 * ERM - Enterprise Risk Management plugin for GLPI
 * Copyright (C) 2026 daniellopez6
 * https://github.com/daniellopez6/glpi-plugin-erm
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Erm;

use DateTimeImmutable;

/**
 * Review policy rules: how often a risk must be reviewed, by level and risk type.
 * Pure logic (no GLPI, no database) so it can be unit tested.
 */
final class ReviewPolicy
{
    /** Risk levels, from least to most severe. */
    public const LEVELS = ['low', 'medium', 'high', 'critical'];

    public const MIN_MONTHS = 1;
    public const MAX_MONTHS = 36;

    /** Default window, in days, for events that bring a review forward. */
    public const DEFAULT_EVENT_DAYS = 30;

    private const MIN_DAYS = 1;
    private const MAX_DAYS = 365;

    /** Event types that bring a review forward. */
    private const ADVANCING_EVENTS = ['loss', 'near_miss'];

    /** Starter matrix: root category key => level => months between reviews. '*' covers any other root. */
    public const DEFAULTS = [
        'financial'   => ['low' => 12, 'medium' => 6,  'high' => 3, 'critical' => 3],
        'operational' => ['low' => 12, 'medium' => 12, 'high' => 6, 'critical' => 3],
        'compliance'  => ['low' => 12, 'medium' => 6,  'high' => 3, 'critical' => 3],
        'fraud'       => ['low' => 12, 'medium' => 6,  'high' => 3, 'critical' => 3],
        '*'           => ['low' => 12, 'medium' => 12, 'high' => 6, 'critical' => 6],
    ];

    /** Wizard starting points, in the order they are offered. */
    public const PRESET_NAMES = ['standard', 'demanding', 'annual'];

    /**
     * Wizard starting points: root category key => level => months. 'standard' is the starter matrix, 'demanding'
     * halves each starter value (minimum 1, integer division) and 'annual' reviews everything once a year.
     */
    public const PRESETS = [
        'standard' => self::DEFAULTS,
        'demanding' => [
            'financial'   => ['low' => 6, 'medium' => 3, 'high' => 1, 'critical' => 1],
            'operational' => ['low' => 6, 'medium' => 6, 'high' => 3, 'critical' => 1],
            'compliance'  => ['low' => 6, 'medium' => 3, 'high' => 1, 'critical' => 1],
            'fraud'       => ['low' => 6, 'medium' => 3, 'high' => 1, 'critical' => 1],
            '*'           => ['low' => 6, 'medium' => 6, 'high' => 3, 'critical' => 3],
        ],
        'annual' => [
            '*' => ['low' => 12, 'medium' => 12, 'high' => 12, 'critical' => 12],
        ],
    ];

    /**
     * A wizard starting point as root category key => level => months, with a row for the general key '*' and one for
     * each given root key (roots without their own values take the '*' row).
     *
     * @param list<string> $rootKeys Root category keys of the installation
     * @return array<string, array<string, int>>
     * @throws \InvalidArgumentException for an unknown preset name
     */
    public static function preset(string $name, array $rootKeys = []): array
    {
        if (!isset(self::PRESETS[$name])) {
            throw new \InvalidArgumentException('Unknown review policy preset: ' . $name);
        }
        $base = self::PRESETS[$name];
        $out = [];
        foreach (array_unique(array_merge(array_keys($base), $rootKeys, ['*'])) as $key) {
            $out[$key] = $base[$key] ?? $base['*'];
        }
        return $out;
    }

    /**
     * Starter months for a root category key and level; unknown roots use the '*' row.
     */
    public static function defaultMonths(string $rootKey, string $level): int
    {
        $row = self::DEFAULTS[$rootKey] ?? self::DEFAULTS['*'];
        return $row[$level] ?? self::DEFAULTS['*']['low'];
    }

    /**
     * Months between reviews for a level. The closest category wins, and inside it the closest entity;
     * with no override the starter matrix applies.
     *
     * @param array<int, int>                         $categoryChain Category ids, closest first
     * @param array<int, int>                         $entityChain   Entity ids, closest first
     * @param array<int, array<int, array<string, int>>> $overrides  [categoryId][entityId][level] = months
     */
    public static function resolve(
        string $level,
        array $categoryChain,
        string $rootKey,
        array $entityChain,
        array $overrides
    ): int {
        return self::resolveWithSource($level, $categoryChain, $rootKey, $entityChain, $overrides)['months'];
    }

    /**
     * Same lookup as resolve(), also reporting where the value came from: the category and entity of the saved cell,
     * or null for the starter matrix.
     *
     * @param array<int, int>                         $categoryChain Category ids, closest first
     * @param array<int, int>                         $entityChain   Entity ids, closest first
     * @param array<int, array<int, array<string, int>>> $overrides  [categoryId][entityId][level] = months
     * @return array{months:int, source:array{category_id:int, entity_id:int}|null}
     */
    public static function resolveWithSource(
        string $level,
        array $categoryChain,
        string $rootKey,
        array $entityChain,
        array $overrides
    ): array {
        foreach ($categoryChain as $categoryId) {
            foreach ($entityChain as $entityId) {
                $months = self::validMonths($overrides[$categoryId][$entityId][$level] ?? null);
                if ($months !== null) {
                    return ['months' => $months, 'source' => ['category_id' => (int) $categoryId, 'entity_id' => (int) $entityId]];
                }
            }
        }
        return ['months' => self::defaultMonths($rootKey, $level), 'source' => null];
    }

    /**
     * Date after adding months, keeping the day of month clamped to the end of the target month (31/01 + 1 = 28/02).
     */
    public static function nextDate(string $from, int $months): string
    {
        $start = new DateTimeImmutable($from);
        $target = $start->modify('first day of +' . $months . ' month');
        $day = min((int) $start->format('j'), (int) $target->format('t'));
        return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day)->format('Y-m-d');
    }

    public static function addDays(string $from, int $days): string
    {
        return (new DateTimeImmutable($from))->modify('+' . $days . ' days')->format('Y-m-d');
    }

    /**
     * The candidate date when it is earlier than the current one (or there is none); null when nothing changes.
     */
    public static function bringForward(?string $current, string $candidate): ?string
    {
        if ($current === null || $current === '' || $candidate < $current) {
            return $candidate;
        }
        return null;
    }

    /**
     * True when the level moved to a more severe one.
     */
    public static function isWorse(string $before, string $after): bool
    {
        $from = array_search($before, self::LEVELS, true);
        $to = array_search($after, self::LEVELS, true);
        return $from !== false && $to !== false && $to > $from;
    }

    /**
     * True when a risk without a level just got one (its first evaluation). Kept apart from isWorse(), which only
     * compares two known levels.
     */
    public static function isFirstLevel(string $before, string $after): bool
    {
        return !in_array($before, self::LEVELS, true) && in_array($after, self::LEVELS, true);
    }

    /**
     * True when an event should bring the review forward: a loss or near miss that happened on or after the
     * last review. An event without occurrence date, or a risk never reviewed, counts as recent.
     */
    public static function eventAdvances(string $eventType, ?string $occurrence, ?string $lastReview): bool
    {
        if (!in_array($eventType, self::ADVANCING_EVENTS, true)) {
            return false;
        }
        if ($occurrence === null || $occurrence === '' || $lastReview === null || $lastReview === '') {
            return true;
        }
        return $occurrence >= $lastReview;
    }

    /**
     * True when a review date is later than today plus the given months. No date is never beyond.
     */
    public static function isBeyond(?string $reviewDate, string $today, int $months): bool
    {
        if ($reviewDate === null || $reviewDate === '') {
            return false;
        }
        return $reviewDate > self::nextDate($today, $months);
    }

    /**
     * Months as an integer within range, or null (arrays, decimals, text and out of range are invalid).
     */
    public static function validMonths(mixed $value): ?int
    {
        return self::boundedInt($value, self::MIN_MONTHS, self::MAX_MONTHS);
    }

    /**
     * Days as an integer within range, or null.
     */
    public static function validDays(mixed $value): ?int
    {
        return self::boundedInt($value, self::MIN_DAYS, self::MAX_DAYS);
    }

    private static function boundedInt(mixed $value, int $min, int $max): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            if (preg_match('/^\d+$/', $value) !== 1) {
                return null;
            }
            $value = (int) $value;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            return null;
        }
        return $value;
    }
}
