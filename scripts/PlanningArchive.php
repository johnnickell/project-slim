<?php

declare(strict_types=1);

namespace App\Tooling\Planning;

use InvalidArgumentException;
use RuntimeException;

/**
 * Class PlanningArchive
 *
 * Previews or applies explicitly selected planning archive moves
 */
final class PlanningArchive
{
    /**
     * Reports the archive plan and applies it only with the matching confirmation
     */
    public static function run(string $mode, array $selectors, bool $apply, ?string $confirmation): int
    {
        self::require(
            $apply === ($confirmation !== null),
            'Supply --apply and --confirm DIGEST together after reviewing a dry run'
        );
        self::require(count($selectors) === count(array_unique($selectors)), 'Duplicate selectors are ambiguous');
        $original = PlanningPortfolio::documents();
        foreach (array_keys($original) as $path) {
            PlanningPortfolio::requireOwnedPath($path);
        }
        $records = PlanningPortfolio::validate($original);
        self::require(
            PlanningViews::refresh($records, $original)[0] === [],
            'Planning views/parents are stale; explicitly refresh before archive'
        );
        $moves = match ($mode) {
            'wayfinder' => self::wayfinder($selectors, $original, $records),
            default => self::records($mode, $selectors, $records)
        };
        ksort($moves, SORT_STRING);
        self::require(
            count($moves) === count(array_unique(array_map(strtolower(...), $moves))),
            'Case-insensitive destination collision'
        );
        foreach ($moves as $source => $destination) {
            self::require(isset($original[$source]), "Source is not repository-owned Markdown: $source");
            self::requireVacant($destination);
        }

        $proposed = [];
        foreach ($original as $source => $text) {
            $destination = $moves[$source] ?? $source;
            $proposed[$destination] = self::repairLinks($text, $source, $destination, $moves);
        }
        foreach ($records as &$record) {
            $record['path'] = $moves[$record['path']] ?? $record['path'];
        }
        unset($record);
        $proposed = array_replace($proposed, PlanningViews::refresh($records, $proposed)[0]);
        ksort($proposed, SORT_STRING);
        $checked = PlanningPortfolio::validate($proposed);
        self::require(PlanningViews::refresh($checked, $proposed)[0] === [], 'Prospective archive views are stale');
        $changes = array_filter(
            $proposed,
            static fn (string $text, string $path): bool => $text !== ($original[$path] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        $context = hash_init('sha256');
        foreach (['input' => $original, 'output' => $proposed] as $label => $documents) {
            foreach ($documents as $path => $text) {
                hash_update($context, "$label\0$path\0$text\0");
            }
        }
        $digest = hash_final($context);
        $oldPaths = array_flip($moves);
        foreach ($moves as $source => $destination) {
            echo "MOVE $source -> $destination\n";
        }
        foreach ($changes as $path => $newText) {
            echo "WRITE $path\n";
            self::printChange($original[$oldPaths[$path] ?? $path] ?? '', $newText);
        }
        echo "Plan digest: $digest\n";
        if (!$apply) {
            echo "Dry run only. No files changed. Inspect the moves and rewrites before explicit apply.\n";

            return 0;
        }
        self::require($confirmation === $digest, 'Confirmation does not match this plan; review a fresh dry run');
        self::apply($original, $moves, $changes);
        echo "Archive applied; read-only planning validation passed. ",
            "Inspect and commit moves and link repairs together.\n";

        return 0;
    }

    /**
     * Rejects an archive request or operation that fails a required condition
     */
    private static function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new InvalidArgumentException($message);
        }
    }

    /**
     * Determines eligible archive moves for work records
     */
    private static function records(string $mode, array $selectors, array $records): array
    {
        $kind = array_search($mode, PlanningPortfolio::DIRECTORIES, true);
        self::require($kind !== false, 'Expected tasks, tickets, epics or wayfinder');
        $directory = 'planning/'.$mode;
        $moves = [];
        foreach ($selectors as $id) {
            self::require(
                preg_match('/\A'.$kind.'-[0-9]{5}\z/', $id) === 1,
                "Expected exact $kind-NNNNN identity; no legacy aliases: $id"
            );
            $record = $records[$id] ?? null;
            self::require($record !== null && dirname($record['path']) === $directory, "Not a live $kind: $id");
            self::require(PlanningPortfolio::terminal($record), "Record is not terminal: $id");
            if ($kind !== 'TASK') {
                $children = PlanningPortfolio::children($records, $id);
                self::require(
                    count(array_filter($children, PlanningPortfolio::terminal(...))) === count($children),
                    "Record has unfinished children: $id"
                );
            }
            $moves[$record['path']] = $directory.'/archive/'.basename($record['path']);
        }

        return $moves;
    }

    /**
     * Determines which records move with the selected Wayfinder map
     */
    private static function wayfinder(array $selectors, array $documents, array $records): array
    {
        self::require(
            count($selectors) === 1 && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*-map\z/', $selectors[0]) === 1,
            'Select exactly one Wayfinder map basename without .md'
        );
        $base = 'planning/wayfinder';
        $path = $base.'/'.$selectors[0].'.md';
        $text = $documents[$path] ?? '';
        self::require(
            preg_match('/^\*\*Label:\*\* `wayfinder:map`\r?$/m', $text) === 1,
            'Selection is not a live Wayfinder map'
        );
        self::require(self::closed($text), 'Wayfinder map must be Closed');
        self::require(
            in_array(self::section($text, 'Frontier'), ['None', 'None.', '—'], true),
            'Wayfinder Frontier must explicitly be None or —'
        );
        $handoff = self::destinations($path, self::section($text, 'Resolution'));
        $types = [];
        foreach ($records as $record) {
            if (in_array($record['path'], $handoff, true)) {
                $types[] = $record['type'];
            }
        }
        self::require(
            array_diff(['EPIC', 'TICKET', 'TASK'], $types) === [],
            'Wayfinder Resolution must link its EPIC, TICKET and TASK implementation handoff'
        );
        $decisions = array_filter(self::destinations($path, $text), static fn (string $target): bool =>
            dirname($target) === $base.'/tickets' && preg_match('/\AWF-[0-9]{3}-.+\.md\z/', basename($target)) === 1);
        self::require($decisions !== [], 'Wayfinder map must link decision tickets');
        $moves = [$path => $base.'/archive/'.basename($path)];
        foreach ($decisions as $decision) {
            $body = $documents[$decision] ?? '';
            self::require(self::closed($body), "Wayfinder decision must be Closed: $decision");
            self::require(self::section($body, 'Resolution') !== '', "Wayfinder decision has no resolution: $decision");
            foreach ($documents as $other => $otherText) {
                if ($other !== $path && dirname($other) === $base && str_contains($otherText, '`wayfinder:map`')) {
                    self::require(
                        !in_array($decision, self::destinations($other, $otherText), true),
                        "Decision is shared with another live map: $other"
                    );
                }
            }
            $moves[$decision] = $base.'/archive/tickets/'.basename($decision);
        }
        foreach ([$path, ...$decisions] as $source) {
            foreach (self::destinations($source, $documents[$source]) as $research) {
                if (dirname($research) === $base.'/research' && isset($documents[$research])) {
                    $moves[$research] = $base.'/archive/research/'.basename($research);
                }
            }
        }

        return $moves;
    }

    /**
     * Checks for exactly one Closed status in a Wayfinder document
     */
    private static function closed(string $text): bool
    {
        preg_match_all('/^\*\*Status:\*\* ([^\r\n]+)\r?$/m', $text, $matches);

        return $matches[1] === ['Closed'];
    }

    /**
     * Extracts the body of a unique second-level heading
     */
    private static function section(string $text, string $heading): string
    {
        preg_match_all('/^## '.$heading.'[^\S\r\n]*\R(.*?)(?=^## |\z)/ms', $text, $matches);
        self::require(count($matches[1]) === 1, "Expected exactly one $heading section");

        return trim($matches[1][0]);
    }

    /**
     * Collects local link destinations from a Markdown document
     */
    private static function destinations(string $source, string $text): array
    {
        preg_match_all(PlanningPortfolio::LINK, $text, $matches);

        return array_filter(array_map(
            static fn (string $target): ?string => PlanningPortfolio::target($source, $target),
            $matches[1]
        ));
    }

    /**
     * Updates links affected by a moved source or destination
     */
    private static function repairLinks(string $text, string $source, string $destination, array $moves): string
    {
        $replace = static function (array $match) use ($source, $destination, $moves): string {
            $target = PlanningPortfolio::target($source, $match[1]);
            if ($target === null || (!isset($moves[$target]) && $source === $destination)) {
                return $match[0];
            }
            $url = parse_url($match[1]);
            $relocated = $moves[$target] ?? $target;
            if (str_starts_with($url['path'], '/')) {
                self::require(
                    !str_starts_with($relocated, '../') && $relocated !== '..',
                    'Archive cannot rewrite an absolute Markdown path outside this repository'
                );
                $path = '/'.$relocated;
            } else {
                $path = PlanningPortfolio::relative($destination, $relocated);
            }
            $encoded = implode('/', array_map(rawurlencode(...), explode('/', $path)));
            $query = isset($url['query']) ? '?'.$url['query'] : '';
            $fragment = isset($url['fragment']) ? '#'.$url['fragment'] : '';

            return substr($match[0], 0, -strlen($match[1])).$encoded.$query.$fragment;
        };

        return preg_replace_callback(PlanningPortfolio::LINK, $replace, $text);
    }

    /**
     * Rejects archive paths with aliases or occupied destinations
     */
    private static function requireVacant(string $destination): void
    {
        for ($path = $destination; $path !== '.'; $path = dirname($path)) {
            self::require(!is_link($path), "Symlink in archive destination: $path");
        }
        $parent = dirname($destination);
        if (is_dir($parent)) {
            $siblings = scandir($parent);
            self::require(
                $siblings !== false
                && !in_array(strtolower(basename($destination)), array_map(strtolower(...), $siblings), true),
                "Archive destination occupied or unreadable: $destination"
            );
        } elseif (file_exists($parent)) {
            throw new InvalidArgumentException("Archive parent is not a directory: $parent");
        }
    }

    /**
     * Reports the changed lines without repeating the common prefix and suffix
     */
    private static function printChange(string $oldText, string $newText): void
    {
        if ($oldText === $newText) {
            return;
        }
        $old = explode("\n", $oldText);
        $new = explode("\n", $newText);
        $start = 0;
        $oldEnd = count($old);
        $newEnd = count($new);
        while ($start < min($oldEnd, $newEnd) && $old[$start] === $new[$start]) {
            $start++;
        }
        while ($oldEnd > $start && $newEnd > $start && $old[$oldEnd - 1] === $new[$newEnd - 1]) {
            $oldEnd--;
            $newEnd--;
        }
        printf("@@ line %d @@\n", $start + 1);
        foreach (array_slice($old, $start, $oldEnd - $start) as $line) {
            echo "-$line\n";
        }
        foreach (array_slice($new, $start, $newEnd - $start) as $line) {
            echo "+$line\n";
        }
    }

    /**
     * Applies the validated plan and attempts to restore original files on failure
     */
    private static function apply(array $original, array $moves, array $changes): void
    {
        self::require(
            PlanningPortfolio::documents() === $original,
            'Markdown changed since planning; rerun the dry run'
        );
        foreach ($moves as $source => $destination) {
            PlanningPortfolio::requireOwnedPath($source);
            self::requireVacant($destination);
        }
        $written = $removed = [];
        try {
            foreach ($changes as $path => $text) {
                if (isset($original[$path])) {
                    PlanningPortfolio::requireOwnedPath($path);
                    $written[] = $path;
                    PlanningPortfolio::write($path, $text);
                    continue;
                }
                $directory = dirname($path);
                self::require(
                    is_dir($directory) || mkdir($directory, 0777, true),
                    "Cannot create archive directory: $directory"
                );
                self::requireVacant($path);
                $file = @fopen($path, 'xb');
                self::require($file !== false, "Cannot create exact archive destination: $path");
                $written[] = $path;
                try {
                    self::require(fwrite($file, $text) === strlen($text), "Cannot write archive destination: $path");
                } finally {
                    fclose($file);
                }
            }
            foreach ($moves as $source => $destination) {
                PlanningPortfolio::requireOwnedPath($source);
                self::require(
                    file_get_contents($source) === $original[$source] && unlink($source),
                    "Cannot retire exact archive source: $source"
                );
                $removed[] = $source;
            }
            $current = PlanningPortfolio::documents();
            $records = PlanningPortfolio::validate($current);
            self::require(PlanningViews::refresh($records, $current)[0] === [], 'Post-archive views are stale');
        } catch (RuntimeException | InvalidArgumentException $error) {
            foreach ($removed as $path) {
                PlanningPortfolio::write($path, $original[$path]);
            }
            foreach (array_reverse($written) as $path) {
                if (isset($original[$path])) {
                    PlanningPortfolio::write($path, $original[$path]);
                } else {
                    self::require(unlink($path), "Cannot roll back archive destination: $path");
                }
            }
            throw $error;
        }
    }
}
