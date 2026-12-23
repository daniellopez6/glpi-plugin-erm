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

    /**
     * Clause, annex and section numbering must never appear in shipped text. Deliberately strict (ISO-text safety
     * first): it also rejects legitimate uses such as decimals ("2.5%", "version 2.1"), dates written with dots and the
     * plain words clause, section, article or chapter. Content writers avoid decimals and those words. Any of these
     * words already flags a roman-numeral reference that follows it ("Clause IV"). Case and accent insensitive.
     */
    private const CLAUSE_PATTERN = '/\b\d{1,2}(?:\.\d{1,2})+\b'
        . '|\b(?:annex(?:es)?|annexes?|anexos?|clauses?|cl[a\x{00e1}]usulas?|sections?|secci[o\x{00f3}]n|secciones|se[c\x{00e7}][a\x{00e3}]o|se[c\x{00e7}][o\x{00f5}]es'
        . '|articles?|art[i\x{00ed}]culos?|artigos?|chapters?|cap[i\x{00ed}]tulos?)\b'
        . '|\bart\.|\bA\.\d|\x{00a7}/iu';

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
            if (!is_array($s) || !is_string($s['key'] ?? null) || $s['key'] === '' || !self::scalars($s, ['number', 'title'])) {
                continue;
            }
            $areas = [];
            foreach (is_array($s['areas'] ?? []) ? ($s['areas'] ?? []) : [] as $a) {
                if (!is_array($a) || !is_string($a['key'] ?? null) || $a['key'] === '' || !self::scalars($a, ['name', 'summary'])) {
                    continue;
                }
                $areas[] = [
                    'key'                => $a['key'],
                    'name'               => (string) ($a['name'] ?? ''),
                    'summary'            => (string) ($a['summary'] ?? ''),
                    'suggest_categories' => array_values(array_filter(is_array($a['suggest_categories'] ?? []) ? ($a['suggest_categories'] ?? []) : [], static fn(mixed $c): bool => is_string($c) && $c !== '')),
                ];
            }
            $out[$s['key']] = [
                'key'            => $s['key'],
                'number'         => (string) ($s['number'] ?? ''),
                'title'          => (string) ($s['title'] ?? ''),
                'managed_in_grc' => self::flag($s['managed_in_grc'] ?? false),
                'areas'          => $areas,
            ];
        }
        return $out;
    }

    /** True only for a real true, 1, "true" or "1". */
    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === 'true' || $value === '1';
    }

    /** @param array<string,mixed> $row @param list<string> $fields */
    private static function scalars(array $row, array $fields): bool
    {
        foreach ($fields as $field) {
            if (isset($row[$field]) && !is_scalar($row[$field])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Structure problems of a content file, read from the raw JSON (what load() silently skips or overwrites):
     * invalid JSON, duplicate standard keys, areas without key, duplicate area keys inside a standard and non-scalar
     * fields.
     *
     * @return list<string>
     */
    public static function fileProblems(string $file): array
    {
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data) || !is_array($data['standards'] ?? null)) {
            return [basename($file) . ': invalid JSON or no standards list'];
        }
        $problems = [];
        $seen = [];
        foreach ($data['standards'] as $i => $s) {
            if (!is_array($s) || !is_string($s['key'] ?? null) || $s['key'] === '') {
                $problems[] = "standard #$i: missing key or not an object";
                continue;
            }
            $sKey = $s['key'];
            if (isset($seen[$sKey])) {
                $problems[] = "$sKey: duplicate standard key";
            }
            $seen[$sKey] = true;
            if (!self::scalars($s, ['number', 'title', 'managed_in_grc'])) {
                $problems[] = "$sKey: non-scalar field";
            }
            $areaKeys = [];
            foreach (is_array($s['areas'] ?? []) ? ($s['areas'] ?? []) : [] as $j => $a) {
                if (!is_array($a) || !is_string($a['key'] ?? null) || $a['key'] === '') {
                    $problems[] = "$sKey: area #$j without key";
                    continue;
                }
                if (isset($areaKeys[$a['key']])) {
                    $problems[] = "$sKey/{$a['key']}: duplicate area key";
                }
                $areaKeys[$a['key']] = true;
                if (!self::scalars($a, ['name', 'summary'])) {
                    $problems[] = "$sKey/{$a['key']}: non-scalar field";
                }
            }
            if (isset($s['areas']) && !is_array($s['areas'])) {
                $problems[] = "$sKey: areas is not a list";
            }
        }
        return $problems;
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
