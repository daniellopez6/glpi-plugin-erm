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

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

/**
 * ERM dashboard: inherent/residual heat maps, economic exposure, appetite and overdue actions.
 */
class Dashboard extends CommonGLPI
{
    public static string $rightname = 'plugin_erm';

    public static function getTypeName($nb = 0)
    {
        return __('Corporate risks', 'erm');
    }

    public static function getMenuName()
    {
        return __('Corporate risks (ERM)', 'erm');
    }

    public static function getIcon()
    {
        return 'ti ti-chart-dots-3';
    }

    public static function getSearchURL($full = true)
    {
        return plugin_erm_url('front/dashboard.php', $full);
    }

    public static function getMenuContent()
    {
        if (!Risk::canView()) {
            return false;
        }
        return [
           'title' => self::getMenuName(),
           'page'  => self::getSearchURL(false),
           'icon'  => self::getIcon(),
           'options' => [
               Risk::class => [
                   'title' => Risk::getTypeName(2),
                   'page'  => Risk::getSearchURL(false),
                   'links' => ['search' => Risk::getSearchURL(false)] + (Session::haveRight(Rights::RISK, CREATE) ? ['add' => Risk::getFormURL(false)] : []),
               ],
               Action::class => [
                   'title' => __('Action plans', 'erm'),
                   'page'  => Action::getSearchURL(false),
                   'links' => ['search' => Action::getSearchURL(false)],
               ],
               Category::class => [
                   'title' => Category::getTypeName(2),
                   'page'  => Category::getSearchURL(false),
                   'links' => ['search' => Category::getSearchURL(false)] + (Session::haveRight(Rights::CONFIG, CREATE) ? ['add' => Category::getFormURL(false)] : []),
               ],
           ],
        ];
    }

    /** URL of the drill-down list for the given filters. */
    public static function drillURL(array $filters = []): string
    {
        return plugin_erm_url('front/dashboard.php') . '?' . http_build_query(['list' => 1] + $filters);
    }

    /**
     * Overdue actions and KRIs in alert of the given risks.
     *
     * @param list<array<string,mixed>> $risks
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>}
     */
    public static function alerts(array $risks): array
    {
        global $DB;
        $byId = array_column($risks, null, 'id');
        $overdue = [];
        if ($byId) {
            $iter = $DB->request([
               'SELECT' => ['a.*', 'r.code', 'r.name AS risk_name', 'r.id AS risk_id'],
               'FROM' => Action::getTable() . ' AS a',
               'INNER JOIN' => [Risk::getTable() . ' AS r' => ['ON' => ['a' => 'plugin_erm_risks_id', 'r' => 'id']]],
               'WHERE' => ['r.id' => array_keys($byId), 'a.due_date' => ['<', date('Y-m-d')], 'NOT' => ['a.status' => ['done', 'cancelled']]],
               'ORDER' => 'a.due_date',
            ]);
            foreach ($iter as $a) {
                $a['owner'] = $a['users_id'] ? getUserName($a['users_id']) : '';
                $overdue[] = $a;
            }
        }
        $kris = [];
        foreach ($risks as $r) {
            foreach (Indicator::getForRisk((int) $r['id']) as $k) {
                if (in_array($k['status'], ['orange', 'red'], true)) {
                    $k['risk_code'] = $r['code'];
                    $k['risk_id'] = $r['id'];
                    $kris[] = $k;
                }
            }
        }
        return [$overdue, $kris];
    }

    /**
     * Treatment evaluation of each risk (TreatmentEval).
     *
     * @param list<array<string,mixed>> $risks
     * @return array<int,string>
     */
    public static function treatments(array $risks): array
    {
        global $DB;
        $ids = array_map('intval', array_column($risks, 'id'));
        $counts = [];
        if ($ids) {
            $iter = $DB->request([
                'SELECT' => ['plugin_erm_risks_id', 'status', 'COUNT' => 'id AS n'],
                'FROM'   => Action::getTable(),
                'WHERE'  => ['plugin_erm_risks_id' => $ids],
                'GROUPBY' => ['plugin_erm_risks_id', 'status'],
            ]);
            foreach ($iter as $row) {
                $rid = (int) $row['plugin_erm_risks_id'];
                $counts[$rid] ??= [0, 0];
                $counts[$rid][0] += (int) $row['n'];
                if (in_array($row['status'], ['done', 'cancelled'], true)) {
                    $counts[$rid][1] += (int) $row['n'];
                }
            }
        }
        $out = [];
        foreach ($risks as $r) {
            [$total, $closed] = $counts[(int) $r['id']] ?? [0, 0];
            $out[(int) $r['id']] = TreatmentEval::evaluate($total, $closed, (int) ($r['residual_score'] ?: $r['inherent_score']), (int) $r['target_score']);
        }
        return $out;
    }

    /**
     * Verified execution of the actions of the given risks (already restricted to the ones the user sees): indicators
     * and the risks behind each drill-down. A single batch (ActionExecution::forActions) however many actions there are.
     *
     * @param list<array<string,mixed>> $risks rows of Risk::activeRisks()
     * @return array{summary: array<string,int>, sets: array<string, list<int>>}
     */
    public static function execution(array $risks): array
    {
        global $DB;
        $ids = array_map('intval', array_column($risks, 'id'));
        $riskOfAction = [];
        if ($ids) {
            foreach ($DB->request(['SELECT' => ['id', 'plugin_erm_risks_id'], 'FROM' => Action::getTable(), 'WHERE' => ['plugin_erm_risks_id' => $ids]]) as $row) {
                $riskOfAction[(int) $row['id']] = (int) $row['plugin_erm_risks_id'];
            }
        }
        $executions = $riskOfAction ? ActionExecution::forActions(array_keys($riskOfAction), ActionExecution::now()) : [];
        return ['summary' => ActionExecution::summary(array_values($executions)), 'sets' => ActionExecution::riskSets($executions, $riskOfAction)];
    }

    /**
     * Risks with methodology quality suggestions (MethodChecks).
     *
     * @param list<array<string,mixed>> $risks rows of Risk::activeRisks()
     * @return list<int>
     */
    public static function qualityIssues(array $risks): array
    {
        global $DB;
        $ids = array_map('intval', array_column($risks, 'id'));
        $actions = [];
        if ($ids) {
            $iter = $DB->request(['SELECT' => ['plugin_erm_risks_id', 'COUNT' => 'id AS n'], 'FROM' => Action::getTable(),
                                  'WHERE' => ['plugin_erm_risks_id' => $ids], 'GROUPBY' => 'plugin_erm_risks_id']);
            foreach ($iter as $row) {
                $actions[(int) $row['plugin_erm_risks_id']] = (int) $row['n'];
            }
        }
        $today = date('Y-m-d');
        $flagged = array_filter($risks, static function ($r) use ($actions, $today): bool {
            $policyMonths = ReviewPolicyConfig::hasPolicy((int) ($r['entities_id'] ?? 0)) ? ReviewPolicyConfig::monthsFor($r) : null;
            return MethodChecks::check($r, $actions[(int) $r['id']] ?? 0, $r['appetite'][0] ?? '', $today, $policyMonths) !== [];
        });
        return array_values(array_map('intval', array_column($flagged, 'id')));
    }

    /**
     * Review compliance of the given active risks: current review dates and reviews done on time in the last 12 months.
     *
     * @param list<array<string,mixed>> $risks rows of Risk::activeRisks()
     * @return array{active:int, current:int, reviewed:int, onTime:int}
     */
    public static function reviewCompliance(array $risks): array
    {
        return ReviewCompliance::summary($risks, self::reviewsOf($risks), date('Y-m-d'));
    }

    /**
     * Active risks with a late review in the last 12 months.
     *
     * @param list<array<string,mixed>> $risks
     * @return list<int>
     */
    public static function reviewsLate(array $risks): array
    {
        return ReviewCompliance::lateRiskIds(self::reviewsOf($risks), date('Y-m-d'));
    }

    /**
     * @param list<array<string,mixed>> $risks
     * @return list<array<string,mixed>>
     */
    private static function reviewsOf(array $risks): array
    {
        global $DB;
        $ids = array_map('intval', array_column($risks, 'id'));
        $reviews = [];
        if ($ids) {
            // All reviews, not only the last 12 months: the previous review gives the date in force for the next one
            foreach ($DB->request(['FROM' => Review::getTable(), 'WHERE' => ['plugin_erm_risks_id' => $ids]]) as $row) {
                $reviews[] = $row;
            }
        }
        return $reviews;
    }

    /**
     * Active risks without a current review date.
     *
     * @param list<array<string,mixed>> $risks
     * @return list<int>
     */
    public static function reviewsNotCurrent(array $risks): array
    {
        $today = date('Y-m-d');
        return array_values(array_map('intval', array_column(array_filter(
            $risks,
            static fn($r) => !ReviewCompliance::isCurrent($r['review_date'] ?? null, $today)
        ), 'id')));
    }

    /**
     * Accepted risks whose acceptance expired or expires within 30 days.
     *
     * @param list<array<string,mixed>> $risks
     * @return list<int>
     */
    public static function acceptancesToRenew(array $risks): array
    {
        $today = date('Y-m-d');
        return array_values(array_map('intval', array_column(array_filter(
            $risks,
            fn($r) => in_array(AcceptanceState::state((string) $r['status'], $r['acceptance_valid_until'] ?? null, $today), ['expired', 'expiring'], true)
        ), 'id')));
    }

    /**
     * Expected annual loss of the portfolio according to the assessment (sum of QuantStats::assessedAle).
     *
     * @param list<array<string,mixed>> $risks
     */
    public static function portfolioAle(array $risks): float
    {
        $sum = 0.0;
        foreach ($risks as $r) {
            $sum += QuantStats::assessedAle(
                (int) ($r['residual_probability'] ?: $r['inherent_probability']),
                $r['economic_impact_min'] !== null ? (float) $r['economic_impact_min'] : null,
                $r['economic_impact_max'] !== null ? (float) $r['economic_impact_max'] : null
            ) ?? 0.0;
        }
        return $sum;
    }

    /**
     * AI governance figures of the visible entities (null when the user cannot see AI systems).
     *
     * @return array<string,mixed>|null
     */
    public static function aiGovernance(): ?array
    {
        global $DB;
        if (!AiSystem::canView()) {
            return null;
        }
        $out = ['total' => 0, 'production' => 0, 'regulated' => 0, 'gaps' => []];
        $iter = $DB->request(['FROM' => AiSystem::getTable(), 'WHERE' => ['is_deleted' => 0]
            + getEntitiesRestrictCriteria(AiSystem::getTable(), '', '', true), 'ORDER' => 'name']);
        foreach ($iter as $s) {
            $out['total']++;
            $out['production'] += $s['status'] === 'production' ? 1 : 0;
            $out['regulated'] += in_array($s['aiact_class'], ['high', 'limited', 'prohibited'], true) ? 1 : 0;
            $gap = AiSystem::governance($s)['gap'];
            if ($gap !== 'none') {
                $out['gaps'][] = ['id' => $s['id'], 'name' => $s['name'], 'gap' => AiSystem::gapLabels()[$gap] ?? $gap,
                                  'class' => AiSystem::aiActClasses()[$s['aiact_class']] ?? ''];
            }
        }
        return $out;
    }

    /**
     * Coverage by standard of the active entity for the main dashboard (null when there is nothing to show).
     *
     * @return list<array<string,mixed>>|null
     */
    public static function standardsOverview(): ?array
    {
        $rows = self::standardsRows(StandardsReader::overview(Session::getActiveEntity()));
        return $rows === [] ? null : $rows;
    }

    /**
     * The overview rows with the name to print and the bar widths.
     *
     * @param list<array<string,mixed>> $overview StandardsReader::overview() result
     * @return list<array<string,mixed>>
     */
    public static function standardsRows(array $overview): array
    {
        $rows = [];
        foreach ($overview as $r) {
            $total = (int) $r['total'];
            $rows[] = [
                'key'     => (string) $r['key'],
                'name'    => (string) ($r['number'] !== '' ? $r['number'] : $r['title']),
                'title'   => (string) ($r['number'] !== '' ? $r['title'] : ''),
                'basis'   => $r['basis'] === 'grc' ? __('By effectiveness tests (GRC)', 'erm') : __('By areas linked to risks', 'erm'),
                'full'    => (int) $r['full'],
                'partial' => (int) $r['partial'],
                'none'    => (int) $r['none'],
                'total'   => $total,
            ] + Standards::barWidths((int) $r['full'], (int) $r['partial'], $total);
        }
        return $rows;
    }

    /**
     * "Getting started" checklist of the implementation (only for those who manage the ERM configuration), or null.
     *
     * @param list<array<string,mixed>> $risks
     * @return array<string,mixed>|null
     */
    public static function onboarding(array $risks): ?array
    {
        global $DB, $CFG_GLPI;
        if (!Session::haveRight(Rights::CONFIG, UPDATE)) {
            return null;
        }
        $entityId = (int) ($_SESSION['glpiactive_entity'] ?? 0);
        $roots = iterator_to_array($DB->request(['SELECT' => 'id', 'FROM' => Category::getTable(), 'WHERE' => ['plugin_erm_categories_id' => 0]]), false);
        $withAppetite = 0;
        foreach ($roots as $root) {
            [$app, $tol] = Category::effectiveAppetite((int) $root['id'], $entityId);
            $withAppetite += ($app !== '' && $tol !== '') ? 1 : 0;
        }
        $roleProfiles = [];
        foreach (array_keys(Profile::roleProfiles()) as $key) {
            $roleProfiles[] = ['glpi_profiles.comment' => ['LIKE', '%' . Profile::marker($key) . '%']];
        }
        $assignedRoles = count(iterator_to_array($DB->request([
            'SELECT' => ['glpi_profiles.id'], 'DISTINCT' => true, 'FROM' => 'glpi_profiles_users',
            'INNER JOIN' => ['glpi_profiles' => ['ON' => ['glpi_profiles_users' => 'profiles_id', 'glpi_profiles' => 'id']]],
            'WHERE' => ['OR' => $roleProfiles],
        ]), false));
        $ids = array_map('intval', array_column($risks, 'id'));
        $facts = [
            'impact_criteria'        => (bool) array_filter(EntityConfig::impactThresholds($entityId), fn($v) => $v !== null),
            'root_categories'        => count($roots),
            'appetite_categories'    => $withAppetite,
            'review_policy'          => ReviewPolicyConfig::hasPolicy($entityId),
            'role_profiles_assigned' => $assignedRoles >= 2,
            'risks'                  => count($risks),
            'assessed_risks'         => count(array_filter($risks, fn($r) => (int) $r['inherent_score'] > 0 && (int) $r['residual_score'] > 0)),
            'kris'                   => $ids ? countElementsInTable(Indicator::getTable(), ['plugin_erm_risks_id' => $ids]) : 0,
            'reviews'                => $ids ? countElementsInTable(Review::getTable(), ['plugin_erm_risks_id' => $ids]) : 0,
            'snapshots'              => count(Snapshot::periods()),
            'notifications'          => !empty($CFG_GLPI['use_notifications']) && !empty($CFG_GLPI['notifications_mailing']),
        ];
        $labels = [
            'impact_criteria' => [__('Define the economic impact criteria of the company', 'erm'), \Entity::getFormURLWithID($entityId) . '&forcetab=' . rawurlencode(EntityConfig::class . '$1')],
            'appetite'        => [__('Review the risk appetite and tolerance of each category', 'erm'), Category::getSearchURL()],
            'review_policy'   => [__('Set the review policy: how often each type of risk is reviewed', 'erm'), \Entity::getFormURLWithID($entityId) . '&forcetab=' . rawurlencode(EntityConfig::class . '$1')],
            'profiles'        => [__('Assign the ERM profiles to the people (owners, committee, manager)', 'erm'), \User::getSearchURL()],
            'risks'           => [sprintf(__('Register the first %d risks (wizard or library)', 'erm'), Onboarding::MIN_RISKS), RiskWizard::getLibraryURL()],
            'assessed'        => [__('Assess the inherent and residual risk of at least 80% of the risks', 'erm'), self::drillURL(['quality' => 1])],
            'kris'            => [__('Define key risk indicators (KRIs) for the main risks', 'erm'), Risk::getSearchURL()],
            'reviews'         => [__('Record the first risk review', 'erm'), Risk::getSearchURL()],
            'snapshot'        => [__('Take the first quarterly snapshot and download the Board report', 'erm'), Report::getSearchURL()],
            'notifications'   => [__('Enable GLPI e-mail notifications so that people receive the alerts', 'erm'), $CFG_GLPI['root_doc'] . '/front/setup.notification.php'],
        ];
        $steps = Onboarding::steps($facts);
        foreach ($steps as &$s) {
            [$s['label'], $s['url']] = $labels[$s['key']];
        }
        unset($s);
        $progress = Onboarding::progress($steps);
        return $progress === 100 ? null : ['steps' => $steps, 'progress' => $progress];
    }

    public static function show(): void
    {
        $risks = Risk::activeRisks();
        [$overdue, $kris] = self::alerts($risks);
        $underestimated = [];
        if (Event::canView()) {
            foreach (Event::historyOf($risks) as $rid => $h) {
                if ($h['underestimated']) {
                    $underestimated[$rid] = $h;
                }
            }
        }
        $heat = ['inherent' => [], 'residual' => []];
        $byLevel = array_fill_keys(Scale::LEVELS, 0);
        $byCat = [];
        $byEntity = [];
        $exposure = 0.0;
        $outside = [];
        foreach ($risks as $r) {
            foreach (['inherent', 'residual'] as $k) {
                $p = (int) $r["{$k}_probability"];
                $i = (int) $r["{$k}_impact"];
                if ($p && $i) {
                    $heat[$k][$p][$i][] = $r['code'];
                }
            }
            $lvl = DrillFilter::level($r);
            $isOutside = in_array($r['appetite'][0], ['above_appetite', 'above_tolerance'], true);
            if (isset($byLevel[$lvl])) {
                $byLevel[$lvl]++;
            }
            $root = DrillFilter::rootCategory($r);
            $byCat[$root] ??= ['count' => 0, 'exposure' => 0.0, 'levels' => array_fill_keys(Scale::LEVELS, 0),
                               'name' => $root ?: __('Uncategorized', 'erm'), 'url' => self::drillURL(['category' => $root])];
            $byCat[$root]['count']++;
            $byCat[$root]['exposure'] += (float) $r['economic_impact_max'];
            if (isset($byCat[$root]['levels'][$lvl])) {
                $byCat[$root]['levels'][$lvl]++;
            }

            // Per entity breakdown (consultant view across several companies)
            $eid = (int) $r['entities_id'];
            $byEntity[$eid] ??= ['id' => $eid, 'name' => \Dropdown::getDropdownName('glpi_entities', $eid), 'count' => 0,
                                 'exposure' => 0.0, 'levels' => array_fill_keys(Scale::LEVELS, 0), 'outside' => 0,
                                 'overdue' => 0, 'kri' => 0];
            $byEntity[$eid]['count']++;
            $byEntity[$eid]['exposure'] += (float) $r['economic_impact_max'];
            if (isset($byEntity[$eid]['levels'][$lvl])) {
                $byEntity[$eid]['levels'][$lvl]++;
            }
            if ($isOutside) {
                $byEntity[$eid]['outside']++;
                $outside[] = $r;
            }
            $exposure += (float) $r['economic_impact_max'];
        }
        uasort($byCat, fn($a, $b) => $b['exposure'] <=> $a['exposure']);
        $riskEntity = array_column($risks, 'entities_id', 'id');
        foreach (array_unique(array_column($overdue, 'risk_id')) as $rid) {
            $byEntity[(int) $riskEntity[$rid]]['overdue']++;
        }
        foreach (array_unique(array_column($kris, 'risk_id')) as $rid) {
            $byEntity[(int) $riskEntity[$rid]]['kri']++;
        }
        $maxExp = max(array_merge([1.0], array_column($byCat, 'exposure')));

        $cells = [];
        foreach (range(5, 1) as $p) {
            foreach (range(1, 5) as $i) {
                $cells[$p][$i] = Scale::color(Scale::levelFor($p, $i));
            }
        }

        TemplateRenderer::getInstance()->display('@erm/dashboard.html.twig', [
           'total'       => count($risks),
           'by_level'    => $byLevel,
           'levels'      => Scale::levels(),
           'level_color' => array_combine(Scale::LEVELS, array_map([Scale::class, 'color'], Scale::LEVELS)),
           'heat'        => $heat,
           'cells'       => $cells,
           'prob_labels' => Scale::probabilities(),
           'imp_labels'  => Scale::impacts(),
           'by_cat'      => $byCat,
           'max_exp'     => $maxExp,
           'exposure'    => Scale::money($exposure),
           'outside'     => $outside,
           'overdue'     => $overdue,
           'overdue_risks' => count(array_unique(array_column($overdue, 'risk_id'))),
           'kris'        => $kris,
           'top'         => array_slice($risks, 0, 10),
           'risk_url'    => Risk::getFormURL(),
           'list_url'    => Risk::getSearchURL(),
           'drill_url'   => self::drillURL(),
           'actions_url' => Action::getSearchURL(),
           'actions_form_url' => Action::getFormURL(),
           'grc'         => class_exists('GlpiPlugin\\Grcmanager\\Risk'),
           'only_own'    => Rights::onlyOwn(),
           'by_entity'   => count($byEntity) > 1 ? $byEntity : [],
           'treatment_counts' => array_count_values(self::treatments($risks)),
           'acceptances_to_renew' => count(self::acceptancesToRenew($risks)),
           'quality_count' => count(self::qualityIssues($risks)),
           'review_compliance' => self::reviewCompliance($risks),
           'execution'   => self::execution($risks)['summary'],
           'portfolio_ale' => Scale::money(self::portfolioAle($risks)),
           'ai'          => self::aiGovernance(),
           'ai_url'      => AiSystem::getSearchURL(),
           'standards_overview' => self::standardsOverview(),
           'standards_url' => Standards::getSearchURL(),
           'ai_form_url' => AiSystem::getFormURL(),
           'pending_reports' => Concern::canReview() ? Concern::countPending() : null,
           'reports_url' => Concern::getSearchURL(),
           'onboarding'  => self::onboarding($risks),
           'methodology_url' => Methodology::getURL(),
           'can_create_risk' => Risk::canCreate(),
           'wizard_url'  => RiskWizard::getWizardURL(),
           'library_url' => RiskWizard::getLibraryURL(),
           'events'      => Event::canView(),
           'events_url'  => Event::getSearchURL(),
           'net_loss_12m' => Event::canView() ? Scale::money(Event::netLossSince(date('Y-m-d', strtotime('-12 months')))) : '',
           'underestimated' => array_values(array_filter(array_map(function ($r) use ($underestimated) {
            if (!isset($underestimated[(int) $r['id']])) {
                return null;
            }
               $h = $underestimated[(int) $r['id']];
               return ['id' => $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'losses' => $h['losses'],
                       'prob' => [$h['assessed_probability'], $h['prob_level'], $h['prob_check']],
                       'impact' => [$h['assessed_impact'], $h['impact_level'], $h['impact_check']]];
           }, $risks))),
        ]);
    }

    /**
     * Drill-down: list of the risks behind a dashboard figure.
     *
     * @param array<string,mixed> $query request parameters
     */
    public static function showList(array $query): void
    {
        $filters = DrillFilter::fromQuery($query);
        if (isset($filters['entity']) && !Session::haveAccessToEntity($filters['entity'])) {
            unset($filters['entity']);
        }
        $risks = Risk::activeRisks();
        [$overdue, $kris] = self::alerts($risks);
        $idSets = [
            'overdue'   => array_map('intval', array_column($overdue, 'risk_id')),
            'kri'       => array_map('intval', array_column($kris, 'risk_id')),
            'history'   => [],
            'treatment' => array_keys(array_filter(self::treatments($risks), fn($t) => in_array($t, ['ineffective', 'no_plan'], true))),
            'acceptance' => self::acceptancesToRenew($risks),
            'quality'    => self::qualityIssues($risks),
            'reviews'    => self::reviewsNotCurrent($risks),
            'late'       => self::reviewsLate($risks),
        ];
        if (array_intersect(['noevidence', 'latework', 'discrepancy'], array_keys($filters))) {
            $idSets += self::execution($risks)['sets'];
        }
        if (isset($filters['history']) && Event::canView()) {
            $idSets['history'] = array_keys(array_filter(Event::historyOf($risks), fn($h) => $h['underestimated']));
        }
        $rows = DrillFilter::apply($risks, $filters, $idSets);

        $chips = [];
        $levels = Scale::levels();
        if (isset($filters['level'])) {
            $chips[] = sprintf(__('Residual level: %s', 'erm'), $levels[$filters['level']]);
        }
        if (isset($filters['heat'])) {
            $chips[] = sprintf(
                $filters['heat'] === 'inherent' ? __('Inherent: probability %1$s × impact %2$s', 'erm') : __('Residual: probability %1$s × impact %2$s', 'erm'),
                Scale::probabilities()[$filters['p']],
                Scale::impacts()[$filters['i']]
            );
        }
        if (isset($filters['category'])) {
            $chips[] = sprintf(__('Category: %s', 'erm'), $filters['category'] ?: __('Uncategorized', 'erm'));
        }
        if (isset($filters['entity'])) {
            $chips[] = sprintf(__('Entity: %s', 'erm'), \Dropdown::getDropdownName('glpi_entities', $filters['entity']));
        }
        if (isset($filters['outside'])) {
            $chips[] = match ($filters['outside']) {
                'above_tolerance' => __('Above tolerance', 'erm'),
                'above_appetite'  => __('Above appetite', 'erm'),
                default           => __('Outside appetite', 'erm'),
            };
        }
        if (isset($filters['overdue'])) {
            $chips[] = __('With overdue actions', 'erm');
        }
        if (isset($filters['kri'])) {
            $chips[] = __('With KRIs in alert', 'erm');
        }
        if (isset($filters['history'])) {
            $chips[] = __('Underestimated according to loss history', 'erm');
        }
        if (isset($filters['treatment'])) {
            $chips[] = __('Treatment not effective or without plan', 'erm');
        }
        if (isset($filters['quality'])) {
            $chips[] = __('With quality suggestions', 'erm');
        }
        if (isset($filters['reviews'])) {
            $chips[] = __('Without a current review date', 'erm');
        }
        if (isset($filters['late'])) {
            $chips[] = __('With a late review in the last 12 months', 'erm');
        }
        if (isset($filters['noevidence'])) {
            $chips[] = __('With actions without evidence', 'erm');
        }
        if (isset($filters['latework'])) {
            $chips[] = __('With work finished late', 'erm');
        }
        if (isset($filters['discrepancy'])) {
            $chips[] = __('With discrepancies between declared and actual work', 'erm');
        }
        if (isset($filters['acceptance'])) {
            $chips[] = __('Acceptance expired or expiring', 'erm');
        }

        foreach ($rows as &$r) {
            $r['owner'] = $r['users_id'] ? getUserName($r['users_id']) : '';
            $r['entity'] = \Dropdown::getDropdownName('glpi_entities', (int) $r['entities_id']);
            $r['inherent_badge'] = Scale::badge($r['inherent_level'], (int) $r['inherent_score'] ?: null);
            $r['residual_badge'] = Scale::badge($r['residual_level'], (int) $r['residual_score'] ?: null);
            $r['appetite_badge'] = Scale::appetiteBadge($r['appetite']);
            $r['status_label'] = Scale::statuses()[$r['status']] ?? $r['status'];
        }
        unset($r);

        TemplateRenderer::getInstance()->display('@erm/risk_list.html.twig', [
           'rows'          => $rows,
           'chips'         => $chips,
           'exposure'      => Scale::money(array_sum(array_map('floatval', array_column($rows, 'economic_impact_max')))),
           'risk_url'      => Risk::getFormURL(),
           'dashboard_url' => self::getSearchURL(),
           'multi_entity'  => count(array_unique(array_column($risks, 'entities_id'))) > 1,
        ]);
    }
}
