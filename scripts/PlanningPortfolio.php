<?php

declare(strict_types=1);

namespace App\Tooling\Planning;

use Fight\Tooling\VerificationSelection;
use RuntimeException;

/**
 * Class PlanningPortfolio
 *
 * Reads and validates Slim's hierarchy, dependencies and Markdown links
 */
final class PlanningPortfolio
{
    public const array DIRECTORIES = ['EPIC' => 'epics', 'TICKET' => 'tickets', 'TASK' => 'tasks'];
    public const array TERMINAL = ['done', 'wontfix'];
    public const string LINK = '~!?\[[^\]]*\]\(([^\s)]+)~';

    private const array STATUSES = [
        'needs-triage', 'needs-info', 'ready-for-agent', 'ready-for-human', 'in-progress', 'done', 'wontfix'
    ];
    private const array FIELDS = [
        'EPIC'   => ['id', 'title', 'status', 'target'],
        'TICKET' => ['id', 'epic', 'title', 'status', 'order', 'blocked_by'],
        'TASK'   => ['id', 'ticket', 'kind', 'title', 'status', 'order', 'blocked_by', 'pr']
    ];

    /**
     * Checks the planning portfolio and writes derived changes only when requested
     */
    public static function check(bool $write): int
    {
        $documents = self::documents();
        $records = self::validate($documents);
        if (VerificationSelection::git(['check-ignore', '-q', '.runs/planning-check']) === null) {
            throw new RuntimeException('.runs/ must be gitignored');
        }
        [$changes, $records, $ready] = PlanningViews::refresh($records, $documents);
        if ($changes !== [] && !$write) {
            throw new RuntimeException(implode("\n- ", array_map(
                static fn (string $path): string =>
                    "$path: stale planning view/parent; run ./bin/planning-check --write",
                array_keys($changes)
            )));
        }
        if ($write) {
            foreach (array_keys($changes) as $path) {
                self::requireOwnedPath($path);
            }
            foreach ($changes as $path => $text) {
                self::write($path, $text);
            }
            printf("Planning refresh: %d file(s) changed\n", count($changes));
        }
        printf(
            "Planning validation passed: %d records, %d active, %d TASKs\nReady TASKs (unfinished edges only): %s\n",
            count($records),
            count(array_filter($records, static fn (array $record): bool => !self::terminal($record))),
            count(array_filter($records, static fn (array $record): bool => $record['type'] === 'TASK')),
            implode(', ', array_column($ready, 'id')) ?: 'None'
        );

        return 0;
    }

    /**
     * Reads repository-owned UTF-8 Markdown, preserving the exact file bytes
     */
    public static function documents(): array
    {
        $paths = VerificationSelection::records(VerificationSelection::git([
            'ls-files', '--cached', '--others', '--exclude-standard', '-z', '--', '*.md'
        ]));
        if ($paths === null) {
            throw new RuntimeException('Cannot enumerate repository-owned Markdown through git ls-files');
        }
        $documents = [];
        foreach (array_unique($paths) as $path) {
            if (is_file($path)) {
                $text = file_get_contents($path);
                if ($text === false || str_contains($text, "\0") || preg_match('//u', $text) !== 1) {
                    throw new RuntimeException("Cannot read UTF-8 Markdown: $path");
                }
                $documents[$path] = $text;
            }
        }
        ksort($documents, SORT_STRING);

        return $documents;
    }

    /**
     * Rejects writes through a missing or aliased path
     */
    public static function requireOwnedPath(string $path): void
    {
        if (realpath($path) !== getcwd().'/'.$path) {
            throw new RuntimeException("Refusing a missing or aliased Markdown path: $path");
        }
    }

    /**
     * Writes the proposed Markdown and reports an incomplete write
     */
    public static function write(string $path, string $text): void
    {
        if (file_put_contents($path, $text) !== strlen($text)) {
            throw new RuntimeException("Cannot write Markdown: $path; inspect disk state before retrying");
        }
    }

    /**
     * Identifies completed and intentionally closed records
     */
    public static function terminal(array $record): bool
    {
        return in_array($record['status'], self::TERMINAL, true);
    }

    /**
     * Identifies records outside the archive directories
     */
    public static function live(array $record): bool
    {
        return basename(dirname($record['path'])) !== 'archive';
    }

    /**
     * Returns the parent identity or an empty string for a top-level or standalone record
     */
    public static function parent(array $record): string
    {
        return $record['ticket'] ?? $record['epic'] ?? '';
    }

    /**
     * Finds direct children, including archived records
     */
    public static function children(array $records, string $id): array
    {
        $childType = str_starts_with($id, 'EPIC-') ? 'TICKET' : 'TASK';

        return array_filter(
            $records,
            static fn (array $record): bool => $record['type'] === $childType && self::parent($record) === $id
        );
    }

    /**
     * Returns validated records keyed by identity or reports portfolio errors together
     */
    public static function validate(array $documents): array
    {
        $records = $paths = $errors = [];
        foreach ($documents as $path => $text) {
            if (!self::isRecord($path, $text)) {
                continue;
            }
            try {
                if (is_link($path)) {
                    throw new RuntimeException('Work records cannot be symlinks');
                }
                $record = self::record($path, $text);
                $id = $record['id'];
                if (isset($records[$id]) || isset($paths[strtolower($path)])) {
                    throw new RuntimeException("Duplicate record identity or case-insensitive path: $id");
                }
                $paths[strtolower($path)] = true;
                $records[$id] = $record;
            } catch (RuntimeException $error) {
                $errors[] = "$path: ".$error->getMessage();
            }
        }
        if ($records === []) {
            $errors[] = 'planning/: no supported work records found';
        }
        self::validateRelationships($records, $errors);
        foreach ($documents as $path => $text) {
            if (str_ends_with($path, '_TEMPLATE.md')) {
                continue;
            }
            preg_match_all(self::LINK, $text, $matches);
            foreach ($matches[1] as $target) {
                try {
                    $destination = self::target($path, $target);
                    if ($destination === null || !str_ends_with($destination, '.md')) {
                        continue;
                    }
                    $physical = realpath($destination);
                    $owned = $physical === false ? $destination : self::checkoutRelative($physical);
                    if (!isset($documents[$owned])) {
                        $errors[] = "$path: broken local Markdown link $target";
                    }
                } catch (RuntimeException $error) {
                    $errors[] = "$path: ".$error->getMessage();
                }
            }
        }
        if ($errors !== []) {
            throw new RuntimeException(implode("\n- ", $errors));
        }

        return $records;
    }

    /**
     * Resolves a local Markdown link target relative to the checkout root
     */
    public static function target(string $source, string $target): ?string
    {
        $url = parse_url($target);
        if ($url === false) {
            throw new RuntimeException("Malformed Markdown target '$target'");
        }
        if (isset($url['scheme']) || isset($url['host']) || !isset($url['path'])) {
            return null;
        }
        $path = rawurldecode($url['path']);
        if (str_contains($path, "\0")) {
            throw new RuntimeException("Malformed Markdown target '$target'");
        }
        $parts = [];
        foreach (explode('/', str_starts_with($path, '/') ? $path : dirname($source).'/'.$path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Computes a relative link between repository paths
     */
    public static function relative(string $source, string $destination): string
    {
        $directory = dirname($source);
        $from = $directory === '.' ? [] : explode('/', $directory);
        $to = explode('/', $destination);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return rtrim(str_repeat('../', count($from)).implode('/', $to), '/') ?: '.';
    }

    /**
     * Identifies documents that must use the work-record schema
     */
    private static function isRecord(string $path, string $text): bool
    {
        if (!str_starts_with($path, 'planning/')) {
            return false;
        }
        foreach (self::DIRECTORIES as $kind => $directory) {
            if ($path === "planning/$directory/_{$kind}_TEMPLATE.md") {
                return false;
            }
        }
        if (preg_match('/-(EPIC|TICKET|TASK|PRD)\.md$/D', $path) === 1) {
            return true;
        }
        $normalized = str_replace("\r\n", "\n", $text);
        $header = explode("\n---", $normalized, 2)[0];

        return str_starts_with($normalized, "---\n") && (
            in_array(explode('/', $path)[1], [...self::DIRECTORIES, 'specs'], true)
            || preg_match('/^id:\s*[\'"]?(?:EPIC|TICKET|TASK|PRD|T)-/m', $header) === 1
        );
    }

    /**
     * Parses a record and enforces its metadata, kind and path rules
     */
    private static function record(string $path, string $text): array
    {
        if (preg_match('/\A---\R(.*?)\R---(?:\R|\z)/s', $text, $header) !== 1) {
            throw new RuntimeException('Missing or unterminated frontmatter');
        }
        $fields = [];
        foreach (preg_split('/\R/', $header[1]) as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/\A([a-z][a-z_]*):\s*(.*)\z/', $line, $match) !== 1) {
                throw new RuntimeException('Expected a flat scalar metadata field: '.$line);
            }
            [, $key, $value] = $match;
            if (isset($fields[$key])) {
                throw new RuntimeException("Duplicate metadata field: $key");
            }
            if (($value !== '' && str_contains("'\"[{|>&*!#", $value[0])) || str_contains($value, ' #')) {
                throw new RuntimeException("$key must use an unquoted single-line scalar");
            }
            $fields[$key] = trim($value);
        }
        $id = $fields['id'] ?? '';
        if (preg_match('/\A(EPIC|TICKET|TASK)-([0-9]{5})\z/', $id, $match) !== 1) {
            throw new RuntimeException("Unsupported id '$id'; only EPIC/TICKET/TASK are supported");
        }
        [, $type, $number] = $match;
        $directory = 'planning/'.self::DIRECTORIES[$type];
        if (!in_array($path, ["$directory/$number-$type.md", "$directory/archive/$number-$type.md"], true)) {
            throw new RuntimeException("$id must use $directory/[archive/]$number-$type.md");
        }
        $required = self::FIELDS[$type];
        $allowed = $type === 'TASK' ? [...$required, 'standalone_reason'] : $required;
        if ($missing = array_diff($required, array_keys($fields))) {
            throw new RuntimeException('Missing metadata field: '.implode(', ', $missing));
        }
        if ($unknown = array_diff(array_keys($fields), $allowed)) {
            throw new RuntimeException('Unsupported metadata field: '.implode(', ', $unknown));
        }
        if ($fields['title'] === '' || ($type === 'EPIC' && $fields['target'] === '')) {
            throw new RuntimeException('Title and EPIC target must not be empty');
        }
        if (!in_array($fields['status'], self::STATUSES, true)) {
            throw new RuntimeException('Invalid status: '.$fields['status']);
        }
        if (($fields['order'] ?? '') !== '' && preg_match('/\A[1-9][0-9]*\z/', $fields['order']) !== 1) {
            throw new RuntimeException('Order must be empty or a positive decimal integer');
        }
        if ($type === 'TASK') {
            $reason = $fields['standalone_reason'] ?? '';
            if (!in_array($fields['kind'], ['feature', 'bug', 'chore'], true)) {
                throw new RuntimeException('Invalid TASK kind: '.$fields['kind']);
            }
            if ($fields['ticket'] === '' && ($fields['kind'] === 'feature' || $reason === '')) {
                throw new RuntimeException('Standalone TASK requires bug/chore kind and nonempty standalone_reason');
            }
            if ($fields['ticket'] !== '' && $reason !== '') {
                throw new RuntimeException('standalone_reason is only valid without a parent ticket');
            }
            if ($fields['pr'] !== '' && preg_match('~\Ahttps?://[^\s]+\z~', $fields['pr']) !== 1) {
                throw new RuntimeException('pr must be empty or an HTTP(S) URL');
            }
        }
        $blockedBy = $fields['blocked_by'] ?? '';
        $blockers = $blockedBy === '' ? [] : array_map(trim(...), explode(',', $blockedBy));

        return $fields + ['type' => $type, 'path' => $path, 'blockers' => $blockers];
    }

    /**
     * Collects invalid relationships and cycles in the dependency graph
     */
    private static function validateRelationships(array $records, array &$errors): void
    {
        foreach ($records as $record) {
            $path = $record['path'];
            $parent = self::parent($record);
            if ($record['type'] === 'TICKET' && ($records[$parent]['type'] ?? '') !== 'EPIC') {
                $errors[] = "$path: epic must name an existing EPIC: '$parent'";
            } elseif ($record['type'] === 'TASK' && $parent !== '' && ($records[$parent]['type'] ?? '') !== 'TICKET') {
                $errors[] = "$path: ticket must name an existing TICKET: '$parent'";
            }
            if (count(array_unique($record['blockers'])) !== count($record['blockers'])) {
                $errors[] = "$path: duplicate blocked_by edge";
            }
            foreach ($record['blockers'] as $blocker) {
                if (($records[$blocker]['type'] ?? '') !== $record['type']) {
                    $errors[] = "$path: blocker must name an existing {$record['type']}: '$blocker'";
                }
            }
        }
        $visiting = $visited = [];
        $visit = static function (string $id) use (&$visit, &$visiting, &$visited, &$errors, $records): void {
            if (isset($visiting[$id])) {
                $errors[] = "Dependency cycle at $id";

                return;
            }
            if (isset($visited[$id]) || !isset($records[$id])) {
                return;
            }
            $visiting[$id] = true;
            foreach ($records[$id]['blockers'] as $blocker) {
                $visit($blocker);
            }
            unset($visiting[$id]);
            $visited[$id] = true;
        };
        foreach (array_keys($records) as $id) {
            $visit($id);
        }
    }

    /**
     * Converts paths inside the checkout to relative paths while leaving external paths absolute
     */
    private static function checkoutRelative(string $physical): string
    {
        $prefix = getcwd().'/';

        return str_starts_with($physical, $prefix) ? substr($physical, strlen($prefix)) : $physical;
    }
}
