<?php

declare(strict_types=1);

final class PlanningViews
{
    private const array HEADERS = ['Order', 'Record', 'Parent', 'Status', 'Dependency history', 'Unfinished blockers', 'Location'];
    private const array EPIC_HEADERS = ['Epic', 'Target', 'Status', 'Location'];

    public static function refresh(array $records, array $documents): array
    {
        $outputs = [];
        $project = static function (string $path, string $name, string $body) use (&$outputs, $documents): void {
            $outputs[$path] = self::marked($outputs[$path] ?? $documents[$path] ?? '', $name, $body, $path);
        };
        // Complete TICKETs before EPICs, without rewriting terminal or archived parents.
        foreach (['TICKET', 'EPIC'] as $type) {
            foreach ($records as $id => $parent) {
                if ($parent['type'] !== $type || !PlanningPortfolio::live($parent) || PlanningPortfolio::terminal($parent)) {
                    continue;
                }
                $children = PlanningPortfolio::children($records, $id);
                if ($children === [] || count(array_filter($children, PlanningPortfolio::terminal(...))) !== count($children)) {
                    continue;
                }
                $status = in_array('done', array_column($children, 'status'), true) ? 'done' : 'wontfix';
                $path = $parent['path'];
                $outputs[$path] = preg_replace('/^status:[^\r\n]*(?=\r?$)/m', 'status: '.$status, $documents[$path], 1);
                $records[$id]['status'] = $status;
            }
        }
        uasort($records, static function (array $left, array $right): int {
            $first = $left['order'] ?? '';
            $second = $right['order'] ?? '';

            return [$first === '', strlen($first), $first, $left['id']] <=> [$second === '', strlen($second), $second, $right['id']];
        });
        $byType = array_fill_keys(array_keys(PlanningPortfolio::DIRECTORIES), []);
        foreach ($records as $record) {
            $byType[$record['type']][] = $record;
        }
        $rows = static function (array $items, string $source) use ($records): string {
            return self::table(self::HEADERS, array_map(static function (array $record) use ($records, $source): array {
                $parent = PlanningPortfolio::parent($record);

                return [
                    $record['order'] === '' ? '—' : $record['order'], self::link($record, $source, true),
                    $parent === '' ? 'Standalone '.$record['kind'] : self::link($records[$parent], $source),
                    $record['status'], self::blockerLinks($records, $record['blockers'], $source),
                    self::blockerLinks($records, self::unfinished($record, $records), $source),
                    PlanningPortfolio::live($record) ? 'live' : 'archived'
                ];
            }, $items));
        };
        $epics = static fn (array $items, string $source): string => self::table(self::EPIC_HEADERS, array_map(
            static fn (array $record): array => [self::link($record, $source, true), self::cell($record['target']),
                $record['status'], PlanningPortfolio::live($record) ? 'live' : 'archived'],
            $items
        ));
        foreach (PlanningPortfolio::DIRECTORIES as $kind => $directory) {
            $path = "planning/$directory/README.md";
            $project($path, 'index', $kind === 'EPIC' ? $epics($byType[$kind], $path) : $rows($byType[$kind], $path));
        }
        foreach ($records as $id => $record) {
            if ($record['type'] !== 'TASK') {
                $project($record['path'], 'children', $rows(PlanningPortfolio::children($records, $id), $record['path']));
            }
        }

        $groups = array_fill_keys(['active', 'ready', 'waiting', 'info', 'closed'], []);
        foreach (array_filter($byType['TASK'], PlanningPortfolio::live(...)) as $task) {
            $group = match ($task['status']) {
                'in-progress' => 'active',
                'ready-for-agent' => self::unfinished($task, $records) === [] ? 'ready' : 'waiting',
                'done', 'wontfix' => 'closed',
                default => 'info'
            };
            $groups[$group][] = $task;
        }
        $board = 'planning/tickets/BOARD.md';
        foreach ($groups as $name => $tasks) {
            $project($board, $name, $rows($tasks, $board));
        }
        $project($board, 'next', self::summary($groups, $records, $board));
        $roadmap = 'planning/ROADMAP.md';
        $project($roadmap, 'execution', self::summary($groups, $records, $roadmap));
        $project($roadmap, 'active-epics', $epics(array_filter($byType['EPIC'], static fn (array $record): bool => !PlanningPortfolio::terminal($record)), $roadmap));
        $project($roadmap, 'closed-epics', $epics(array_filter($byType['EPIC'], PlanningPortfolio::terminal(...)), $roadmap));

        return [array_filter($outputs, static fn (string $text, string $path): bool => $text !== $documents[$path], ARRAY_FILTER_USE_BOTH), $records, $groups['ready']];
    }

    private static function marked(string $text, string $name, string $body, string $path): string
    {
        preg_match_all('/<!-- planning:([a-z-]+):(start|end) -->/', $text, $matches, PREG_SET_ORDER);
        $open = null;
        foreach ($matches as [, $label, $direction]) {
            if ($direction === 'start' && $open === null) {
                $open = $label;
            } elseif ($direction === 'end' && $open === $label) {
                $open = null;
            } else {
                throw new RuntimeException("$path: nested or mismatched planning markers");
            }
        }
        $start = "<!-- planning:$name:start -->";
        $end = "<!-- planning:$name:end -->";
        if ($open !== null || substr_count($text, $start) !== 1 || substr_count($text, $end) !== 1) {
            throw new RuntimeException("$path: expected exactly one complete $name marker pair");
        }
        [$before, $rest] = explode($start, $text, 2);
        [, $after] = explode($end, $rest, 2);

        return $before.$start."\n".$body."\n".$end.$after;
    }

    private static function summary(array $groups, array $records, string $source): string
    {
        $routes = ['Needs Info / Human Action' => $groups['info']];
        if ($groups['active'] !== []) {
            $routes['Active Work'] = $groups['active'];
        } elseif ($groups['ready'] !== []) {
            $routes['Ready Frontier'] = [$groups['ready'][0]];
        } elseif ($groups['waiting'] !== []) {
            $routes['Waiting'] = [$groups['waiting'][0]];
        }
        $rows = [];
        foreach ($routes as $label => $tasks) {
            foreach ($tasks as $task) {
                $rows[] = [$label, self::link($task, $source, true), $task['status'],
                    self::blockerLinks($records, self::unfinished($task, $records), $source)];
            }
        }
        $body = self::table(['Route', 'TASK', 'Status', 'Unfinished blockers'], $rows);
        if ($groups['active'] === [] && $groups['ready'] === []) {
            $body .= "\n\nNo TASK is currently executable; unresolved work may remain.";
        }

        return $body;
    }

    private static function unfinished(array $record, array $records): array
    {
        return array_filter($record['blockers'], static fn (string $id): bool => !PlanningPortfolio::terminal($records[$id]));
    }

    private static function blockerLinks(array $records, array $ids, string $source): string
    {
        return implode(', ', array_map(static fn (string $id): string => self::link($records[$id], $source), $ids)) ?: '—';
    }

    private static function cell(string $value): string
    {
        return strtr($value, ['|' => '&#124;', '[' => '&#91;', ']' => '&#93;']);
    }

    private static function link(array $record, string $source, bool $title = false): string
    {
        $label = $record['id'].($title ? ' — '.$record['title'] : '');

        return '['.self::cell($label).']('.PlanningPortfolio::relative($source, $record['path']).')';
    }

    private static function table(array $headers, array $rows): string
    {
        return $rows === [] ? 'None.' : implode("\n", array_map(
            static fn (array $row): string => '| '.implode(' | ', $row).' |',
            [$headers, array_fill(0, count($headers), '---'), ...array_values($rows)]
        ));
    }
}
