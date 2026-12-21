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

/**
 * Standards catalogue content (data/standards/{lang}.json): standards with thematic areas written in our own words.
 * Pure logic (reads the plugin's own data files). Same language rule as RiskLibrary.
 */
final class StandardsLibrary
{
    /** Longest allowed area summary, in characters. */
    public const MAX_SUMMARY = 280;

    /** Clause or annex numbering must never appear in shipped text. */
    private const CLAUSE_PATTERN = '/\b\d{1,2}(?:\.\d{1,2})+\b|\b(?:annex|annexe|anexo|clause|cl[aá]usula|se[cç][aã]o)\b/iu';

    public static function languageFile(string $glpiLanguage): string
    {
        return RiskLibrary::languageFile($glpiLanguage);
    }

    public static function path(string $lang): string
    {
        return dirname(__DIR__) . '/data/standards/' . $lang . '.json';
    }

    /**
     * Standards of a language, indexed by key; empty when the file is missing.
     *
     * @return array<string, array{key:string, number:string, title:string, managed_in_grc:bool, areas:list<array{key:string, name:string, summary:string, suggest_categories:list<string>}>}>
     */
    public static function load(string $lang): array
    {
        return self::loadFile(self::path(in_array($lang, RiskLibrary::LANGUAGES, true) ? $lang : 'en'));
    }

    /**
     * Same as load() for an explicit file (used by tests).
     *
     * @return array<string, array{key:string, number:string, title:string, managed_in_grc:bool, areas:list<array{key:string, name:string, summary:string, suggest_categories:list<string>}>}>
     */
    public static function loadFile(string $file): array
    {
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $list = is_array($data) ? $data['standards'] ?? null : null;
        $out = [];
        foreach (is_array($list) ? $list : [] as $s) {
            if (!is_array($s) || !is_string($s['key'] ?? null) || $s['key'] === '') {
                continue;
            }
            $areas = [];
            foreach ((array) ($s['areas'] ?? []) as $a) {
                if (!is_array($a) || !is_string($a['key'] ?? null) || $a['key'] === '') {
                    continue;
                }
                $areas[] = [
                    'key'                => $a['key'],
                    'name'               => (string) ($a['name'] ?? ''),
                    'summary'            => (string) ($a['summary'] ?? ''),
                    'suggest_categories' => array_values(array_filter((array) ($a['suggest_categories'] ?? []), static fn(mixed $c): bool => is_string($c) && $c !== '')),
                ];
            }
            $out[$s['key']] = [
                'key'            => $s['key'],
                'number'         => (string) ($s['number'] ?? ''),
                'title'          => (string) ($s['title'] ?? ''),
                'managed_in_grc' => !empty($s['managed_in_grc']),
                'areas'          => $areas,
            ];
        }
        return $out;
    }

    /**
     * Content problems of loaded standards: clause numbering in names or summaries, summaries over MAX_SUMMARY
     * characters, empty names or summaries and duplicate area keys inside a standard.
     *
     * @param array<array-key, array<string,mixed>> $standards result of load()
     * @return list<string>
     */
    public static function problems(array $standards): array
    {
        $problems = [];
        foreach ($standards as $sKey => $standard) {
            $seen = [];
            foreach ((array) ($standard['areas'] ?? []) as $area) {
                $where = $sKey . '/' . (string) ($area['key'] ?? '?');
                $name = trim((string) ($area['name'] ?? ''));
                $summary = trim((string) ($area['summary'] ?? ''));
                if (isset($seen[$area['key'] ?? ''])) {
                    $problems[] = $where . ': duplicate area key';
                }
                $seen[$area['key'] ?? ''] = true;
                if ($name === '') {
                    $problems[] = $where . ': empty name';
                }
                if ($summary === '') {
                    $problems[] = $where . ': empty summary';
                }
                if (mb_strlen($summary) > self::MAX_SUMMARY) {
                    $problems[] = $where . ': summary longer than ' . self::MAX_SUMMARY . ' characters';
                }
                foreach (['name' => $name, 'summary' => $summary] as $field => $text) {
                    if (preg_match(self::CLAUSE_PATTERN, $text) === 1) {
                        $problems[] = $where . ': clause numbering in ' . $field;
                    }
                }
            }
        }
        return $problems;
    }
}
