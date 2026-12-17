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

namespace GlpiPlugin\Erm\Tests\Unit;

use GlpiPlugin\Erm\ActionExecution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActionExecutionTest extends TestCase
{
    private const NOW = '2027-01-10 12:00:00';

    /** @return array<string,mixed> */
    private static function link(string $state, ?string $due = null, ?string $closedOn = null, bool $unassigned = false): array
    {
        return ['state' => $state, 'due' => $due, 'closedOn' => $closedOn, 'unassigned' => $unassigned];
    }

    /**
     * @return array<string,array{0:array<string,mixed>,1:list<array<string,mixed>>,2:array<string,mixed>}>
     */
    public static function cases(): array
    {
        $closed = fn(?string $on) => self::link('closed', null, $on);
        return [
            'no links' => [['status' => 'planned', 'due_date' => null], [],
                ['status' => 'no_work', 'flags' => [], 'onTime' => null, 'nextDue' => null]],
            'no links, overdue action' => [['status' => 'planned', 'due_date' => '2027-01-05'], [],
                ['status' => 'no_work', 'flags' => ['overdue_without_work'], 'nextDue' => null]],
            'no links, overdue but declared done' => [['status' => 'done', 'due_date' => '2027-01-05'], [],
                ['status' => 'no_work', 'flags' => []]],
            'all removed' => [['status' => 'planned', 'due_date' => null],
                [self::link('removed'), self::link('missing')],
                ['status' => 'no_work', 'flags' => ['work_removed'], 'counts' => ['total' => 2, 'removed' => 2, 'closed' => 0]]],
            'all closed' => [['status' => 'in_progress', 'due_date' => '2027-01-20'],
                [$closed(null), $closed(null), $closed(null), $closed(null)],
                ['status' => 'done', 'flags' => ['work_done_not_declared', 'close_date_unknown'], 'onTime' => null,
                 'workClosedOn' => null, 'nextDue' => null, 'counts' => ['closed' => 4]]],
            'all closed, declared done' => [['status' => 'done', 'due_date' => '2027-01-20'],
                [$closed('2027-01-03 10:00:00'), $closed('2027-01-04 09:00:00')],
                ['status' => 'done', 'flags' => [], 'workClosedOn' => '2027-01-04', 'onTime' => true]],
            'pending, action overdue' => [['status' => 'in_progress', 'due_date' => '2027-01-05'],
                [self::link('not_started')],
                ['status' => 'delayed', 'counts' => ['overdue' => 1], 'nextDue' => '2027-01-05']],
            'pending own due passed, action in time' => [['status' => 'planned', 'due_date' => '2027-02-01'],
                [self::link('started', '2027-01-08 10:00:00'), self::link('not_started', '2027-03-01 00:00:00')],
                ['status' => 'delayed', 'counts' => ['overdue' => 1], 'nextDue' => '2027-01-08']],
            'waiting ticket' => [['status' => 'planned', 'due_date' => '2027-02-01'],
                [self::link('started')],
                ['status' => 'in_progress', 'counts' => ['started' => 1, 'notStarted' => 0]]],
            'nothing started, in time' => [['status' => 'planned', 'due_date' => '2027-02-01'],
                [self::link('not_started', '2027-02-10 00:00:00', null, true)],
                ['status' => 'planned', 'counts' => ['notStarted' => 1, 'unassigned' => 1, 'overdue' => 0], 'nextDue' => '2027-02-01']],
            'closed + not started' => [['status' => 'planned', 'due_date' => '2027-02-01'],
                [$closed('2027-01-02 00:00:00'), self::link('not_started')],
                ['status' => 'in_progress', 'workClosedOn' => null, 'onTime' => null]],
            'reopened' => [['status' => 'done', 'due_date' => '2027-02-01'],
                [self::link('started')],
                ['status' => 'in_progress', 'flags' => ['declared_done_work_pending']]],
            'declared done, work pending' => [['status' => 'done', 'due_date' => '2027-02-01'],
                [$closed('2027-01-02 00:00:00'), self::link('not_started')],
                ['status' => 'in_progress', 'flags' => ['declared_done_work_pending']]],
            'onTime true' => [['status' => 'done', 'due_date' => '2027-01-05'],
                [$closed('2027-01-05 23:59:00')],
                ['status' => 'done', 'onTime' => true, 'workClosedOn' => '2027-01-05', 'flags' => []]],
            'onTime false' => [['status' => 'done', 'due_date' => '2027-01-05'],
                [$closed('2027-01-06 00:00:00')],
                ['status' => 'done', 'onTime' => false, 'workClosedOn' => '2027-01-06']],
            'no due date' => [['status' => 'done', 'due_date' => null],
                [$closed('2027-01-06 00:00:00')],
                ['status' => 'done', 'onTime' => null, 'workClosedOn' => '2027-01-06', 'flags' => []]],
            'closed without date' => [['status' => 'done', 'due_date' => '2027-01-05'],
                [$closed('2027-01-03 00:00:00'), $closed(null)],
                ['status' => 'done', 'onTime' => null, 'workClosedOn' => null, 'flags' => ['close_date_unknown']]],
            'cancelled action' => [['status' => 'cancelled', 'due_date' => '2027-02-01'],
                [self::link('started')],
                ['status' => 'in_progress', 'declared' => 'cancelled', 'flags' => []]],
            'no due date, pending without own due' => [['status' => 'planned', 'due_date' => null],
                [self::link('not_started')],
                ['status' => 'planned', 'flags' => [], 'nextDue' => null, 'counts' => ['overdue' => 0]]],
            'no due date, started without own due' => [['status' => 'in_progress', 'due_date' => null],
                [self::link('started')],
                ['status' => 'in_progress', 'flags' => [], 'nextDue' => null]],
            'no due date, own due in the future' => [['status' => 'planned', 'due_date' => null],
                [self::link('not_started', '2027-03-04 10:00:00')],
                ['status' => 'planned', 'nextDue' => '2027-03-04']],
            'boundary: action due today' => [['status' => 'planned', 'due_date' => '2027-01-10'],
                [self::link('not_started')],
                ['status' => 'planned', 'counts' => ['overdue' => 0], 'nextDue' => '2027-01-10']],
            'boundary: own due equals now' => [['status' => 'planned', 'due_date' => null],
                [self::link('not_started', '2027-01-10 12:00:00')],
                ['status' => 'planned', 'counts' => ['overdue' => 0]]],
            'boundary: own due one second ago' => [['status' => 'planned', 'due_date' => null],
                [self::link('not_started', '2027-01-10 11:59:59')],
                ['status' => 'delayed', 'counts' => ['overdue' => 1]]],
            'cancelled action, overdue, no links' => [['status' => 'cancelled', 'due_date' => '2027-01-05'], [],
                ['status' => 'no_work', 'flags' => [], 'declared' => 'cancelled']],
            'empty due date' => [['status' => 'planned', 'due_date' => ''],
                [self::link('not_started')],
                ['status' => 'planned', 'flags' => [], 'nextDue' => null, 'counts' => ['overdue' => 0]]],
            'zero due date' => [['status' => 'done', 'due_date' => '0000-00-00'],
                [$closed('2027-01-06 00:00:00')],
                ['status' => 'done', 'onTime' => null, 'flags' => []]],
            'several flags keep their order' => [['status' => 'in_progress', 'due_date' => '2027-02-01'],
                [$closed(null), self::link('removed')],
                ['status' => 'done', 'flags' => ['work_done_not_declared', 'work_removed', 'close_date_unknown']]],
            'declared done, pending and removed' => [['status' => 'done', 'due_date' => '2027-02-01'],
                [self::link('started'), self::link('missing')],
                ['status' => 'in_progress', 'flags' => ['declared_done_work_pending', 'work_removed']]],
            'closed without any date' => [['status' => 'done', 'due_date' => '2027-02-01'],
                [$closed(null)],
                ['status' => 'done', 'flags' => ['close_date_unknown'], 'onTime' => null, 'counts' => ['closed' => 1]]],
        ];
    }

    /**
     * @param array<string,mixed> $action
     * @param list<array<string,mixed>> $links
     * @param array<string,mixed> $expected
     */
    #[DataProvider('cases')]
    public function testEvaluate(array $action, array $links, array $expected): void
    {
        $res = ActionExecution::evaluate($action, $links, self::NOW);
        foreach ($expected as $key => $value) {
            if ($key === 'counts') {
                foreach ($value as $ck => $cv) {
                    $this->assertSame($cv, $res['counts'][$ck], "counts.$ck");
                }
                continue;
            }
            $this->assertSame($value, $res[$key], $key);
        }
        $this->assertSame($action['status'], $res['declared']);
        $this->assertSame(count($links), $res['counts']['total']);
    }

    public function testTicketLinkMapping(): void
    {
        $t = fn(int $status, array $o = []) => $o + ['status' => $status, 'is_deleted' => 0, 'solvedate' => null,
            'closedate' => null, 'time_to_resolve' => null];
        $this->assertSame('missing', ActionExecution::ticketLink(null, true)['state']);
        $this->assertSame('removed', ActionExecution::ticketLink($t(1, ['is_deleted' => 1]), true)['state']);
        foreach ([1 => 'not_started', 10 => 'not_started', 2 => 'started', 3 => 'started', 4 => 'started', 5 => 'closed', 6 => 'closed'] as $s => $state) {
            $this->assertSame($state, ActionExecution::ticketLink($t($s), true)['state'], "status $s");
        }
        $this->assertSame('2027-01-02 00:00:00', ActionExecution::ticketLink(
            $t(6, ['solvedate' => '2027-01-02 00:00:00', 'closedate' => '2027-01-03 00:00:00']),
            true
        )['closedOn']);
        $this->assertSame('2027-01-03 00:00:00', ActionExecution::ticketLink($t(6, ['closedate' => '2027-01-03 00:00:00']), true)['closedOn']);
        $this->assertNull(ActionExecution::ticketLink($t(5), true)['closedOn']);
        $this->assertSame('2027-04-01 00:00:00', ActionExecution::ticketLink($t(2, ['time_to_resolve' => '2027-04-01 00:00:00']), true)['due']);
        // Unassigned only while pending.
        $this->assertTrue(ActionExecution::ticketLink($t(1), false)['unassigned']);
        $this->assertTrue(ActionExecution::ticketLink($t(3), false)['unassigned']);
        $this->assertFalse(ActionExecution::ticketLink($t(1), true)['unassigned']);
        $this->assertFalse(ActionExecution::ticketLink($t(5), false)['unassigned']);
        $this->assertFalse(ActionExecution::ticketLink(null, false)['unassigned']);
    }

    public function testTaskLinkMapping(): void
    {
        $k = fn(array $o = []) => $o + ['is_deleted' => 0, 'percent_done' => 0, 'real_start_date' => null,
            'real_end_date' => null, 'plan_end_date' => null, 'is_finished' => null];
        $this->assertSame('missing', ActionExecution::taskLink(null)['state']);
        $this->assertSame('removed', ActionExecution::taskLink($k(['is_deleted' => 1, 'percent_done' => 100]))['state']);
        $this->assertSame('closed', ActionExecution::taskLink($k(['percent_done' => 100]))['state']);
        $this->assertSame('closed', ActionExecution::taskLink($k(['percent_done' => 40, 'is_finished' => 1]))['state']);
        $this->assertSame('started', ActionExecution::taskLink($k(['percent_done' => 10]))['state']);
        $this->assertSame('started', ActionExecution::taskLink($k(['real_start_date' => '2027-01-02 00:00:00']))['state']);
        $this->assertSame('not_started', ActionExecution::taskLink($k())['state']);
        $this->assertSame('not_started', ActionExecution::taskLink($k(['is_finished' => 0]))['state']);
        $r = ActionExecution::taskLink($k(['percent_done' => 100, 'real_end_date' => '2027-01-09 08:00:00', 'plan_end_date' => '2027-01-08 00:00:00']));
        $this->assertSame('2027-01-09 08:00:00', $r['closedOn']);
        $this->assertSame('2027-01-08 00:00:00', $r['due']);
        $this->assertFalse($r['unassigned']);
        $this->assertNull(ActionExecution::taskLink($k(['percent_done' => 40, 'is_finished' => 1]))['closedOn']);
    }

    public function testSummaryExcludesCancelledAndCountsOnTimeBase(): void
    {
        $ev = fn(string $declared, array $links, ?string $due = '2027-01-05') => ActionExecution::evaluate(
            ['status' => $declared, 'due_date' => $due],
            $links,
            self::NOW
        );
        $c = fn(string $on) => self::link('closed', null, $on);
        $rows = [
            $ev('done', [$c('2027-01-04 00:00:00')]),                       // done, on time
            $ev('done', [$c('2027-01-09 00:00:00')]),                       // done, late
            $ev('done', [$c('2027-01-04 00:00:00')], null),                 // done, no due: out of base
            $ev('planned', []),                                             // no work, overdue_without_work
            $ev('done', [self::link('started')]),                           // declared done, pending
            $ev('cancelled', [$c('2027-01-04 00:00:00')]),                  // ignored
            $ev('cancelled', []),                                           // ignored
        ];
        $this->assertSame(
            ['total' => 5, 'withEvidence' => 4, 'onTime' => 1, 'onTimeBase' => 2, 'discrepancies' => 2],
            ActionExecution::summary($rows)
        );
        $this->assertSame(
            ['total' => 0, 'withEvidence' => 0, 'onTime' => 0, 'onTimeBase' => 0, 'discrepancies' => 0],
            ActionExecution::summary([])
        );
    }

    public function testRiskSets(): void
    {
        $ev = fn(string $declared, array $links, ?string $due = '2027-01-05') => ActionExecution::evaluate(
            ['status' => $declared, 'due_date' => $due],
            $links,
            self::NOW
        );
        $c = fn(?string $on) => self::link('closed', null, $on);
        $executions = [
            1 => $ev('cancelled', []),                                 // ignored: cancelled with discrepancy-like data
            2 => $ev('done', [$c('2027-01-09 00:00:00')]),             // done late
            3 => $ev('planned', [], '2027-02-01'),                     // no work
            4 => $ev('done', [self::link('started')], '2027-02-01'),   // discrepancy
            5 => $ev('done', [$c(null)]),                              // closed without date: not late
            6 => $ev('cancelled', [$c('2027-01-09 00:00:00')]),        // ignored late
            7 => $ev('done', [$c('2027-01-04 00:00:00')]),             // on time: nothing
        ];
        $riskOf = [1 => 10, 2 => 20, 3 => 30, 4 => 40, 5 => 50, 6 => 60, 7 => 70, 8 => 80];
        $sets = ActionExecution::riskSets($executions, $riskOf);
        // Action 1 is cancelled with no work: it would be no_work and overdue_without_work if counted
        $this->assertSame([30], $sets['noevidence']);
        $this->assertSame([20], $sets['latework']);
        $this->assertSame([40], $sets['discrepancy']);

        // An action with no risk in the map is ignored, a risk with several actions appears once
        $sets = ActionExecution::riskSets([1 => $ev('planned', [], '2027-02-01'), 2 => $ev('planned', [], '2027-02-01'), 9 => $ev('planned', [], '2027-02-01')], [1 => 5, 2 => 5]);
        $this->assertSame([5], $sets['noevidence']);
        $this->assertSame(['noevidence' => [], 'latework' => [], 'discrepancy' => []], ActionExecution::riskSets([], []));
    }

    public function testEmptyAndZeroDatesAreNull(): void
    {
        foreach (['', '0000-00-00 00:00:00'] as $d) {
            $t = ActionExecution::ticketLink(['status' => 5, 'is_deleted' => 0, 'solvedate' => $d, 'closedate' => $d, 'time_to_resolve' => $d], true);
            $this->assertNull($t['closedOn']);
            $this->assertNull($t['due']);
            $k = ActionExecution::taskLink(['is_deleted' => 0, 'percent_done' => 100, 'real_start_date' => $d,
                'real_end_date' => $d, 'plan_end_date' => $d, 'is_finished' => null]);
            $this->assertNull($k['closedOn']);
            $this->assertNull($k['due']);
        }
    }

    public function testReopenedTicketThroughTicketLink(): void
    {
        $link = ActionExecution::ticketLink(['status' => 2, 'is_deleted' => 0, 'solvedate' => null, 'closedate' => null,
            'time_to_resolve' => null], true);
        $res = ActionExecution::evaluate(['status' => 'done', 'due_date' => '2027-02-01'], [$link], self::NOW);
        $this->assertSame('in_progress', $res['status']);
    }

    public function testFullShape(): void
    {
        $res = ActionExecution::evaluate(
            ['status' => 'planned', 'due_date' => '2027-02-01'],
            [self::link('closed', null, '2027-01-02 00:00:00'), self::link('not_started', '2027-01-20 00:00:00', null, true)],
            self::NOW
        );
        $this->assertSame([
            'status' => 'in_progress', 'declared' => 'planned', 'flags' => [],
            'counts' => ['total' => 2, 'closed' => 1, 'started' => 0, 'notStarted' => 1, 'removed' => 0, 'overdue' => 0, 'unassigned' => 1],
            'workClosedOn' => null, 'onTime' => null, 'nextDue' => '2027-01-20',
        ], $res);
        $res = ActionExecution::evaluate(['status' => 'planned', 'due_date' => '2027-01-05'], [self::link('started')], self::NOW);
        $this->assertSame([
            'status' => 'delayed', 'declared' => 'planned', 'flags' => [],
            'counts' => ['total' => 1, 'closed' => 0, 'started' => 1, 'notStarted' => 0, 'removed' => 0, 'overdue' => 1, 'unassigned' => 0],
            'workClosedOn' => null, 'onTime' => null, 'nextDue' => '2027-01-05',
        ], $res);
    }

    public function testConstants(): void
    {
        $this->assertSame(['no_work', 'done', 'delayed', 'in_progress', 'planned'], ActionExecution::STATUSES);
        $this->assertSame(
            ['declared_done_work_pending', 'work_done_not_declared', 'overdue_without_work', 'work_removed', 'close_date_unknown'],
            ActionExecution::FLAGS
        );
        $this->assertSame(array_slice(ActionExecution::FLAGS, 0, 3), ActionExecution::DISCREPANCY_FLAGS);
    }

    public function testResponseShapeIsStable(): void
    {
        $res = ActionExecution::evaluate(['status' => 'planned', 'due_date' => null], [], self::NOW);
        $this->assertSame(['status', 'declared', 'flags', 'counts', 'workClosedOn', 'onTime', 'nextDue'], array_keys($res));
        $this->assertSame(['total', 'closed', 'started', 'notStarted', 'removed', 'overdue', 'unassigned'], array_keys($res['counts']));
    }
}
