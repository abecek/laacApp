<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use RuntimeException;

final class TfsStarterEquipment
{
    /** Convert nested JSON equipment into the standard TFS slot/container graph, without PHP serialization. */
    public function rows(array $items): array
    {
        $rows = [];
        $nextId = 100;
        $slots = [];
        foreach ($items as $item) {
            $slot = $item['slot'] ?? null;
            if (! is_int($slot) || $slot < 1 || $slot > 10 || isset($slots[$slot])) {
                throw new RuntimeException('Invalid or repeated equipment slot.');
            }
            $slots[$slot] = true;
            $this->append($item, $slot, $nextId, $rows, 0);
        }

        return $rows;
    }

    /** Reject broken/cyclic source graphs as a whole rather than silently lose items on first engine login. */
    public function validateGraph(array $rows): void
    {
        $parents = $this->indexRows($rows);
        foreach ($parents as $parent) {
            $depth = 0;
            while ($parent > 10) {
                if (! isset($parents[$parent]) || ++$depth > 10) {
                    throw new RuntimeException('Broken or cyclic starter container graph.');
                }
                $parent = $parents[$parent];
            }
        }
    }

    /** Index unique identities and root slots before walking any container chain. */
    private function indexRows(array $rows): array
    {
        $parents = [];
        $slots = [];
        foreach ($rows as $row) {
            $sid = (int) $row['sid'];
            $pid = (int) $row['pid'];
            if (! $this->validRow($row) || isset($parents[$sid])) {
                throw new RuntimeException('Invalid starter item identity.');
            }
            if ($pid <= 10 && isset($slots[$pid])) {
                throw new RuntimeException('Repeated equipment slot in source template.');
            }
            $parents[$sid] = $pid;
            $slots[$pid] = true;
        }

        return $parents;
    }

    private function validRow(array $row): bool
    {
        return (int) $row['sid'] > 100 && (int) $row['pid'] > 0
            && is_string($row['attributes']) && strlen($row['attributes']) <= 65535
            && $this->validSourceItem($row);
    }

    /** Preserve legal zero subtypes from database samples while rejecting out-of-range source item values. */
    private function validSourceItem(array $row): bool
    {
        return (int) $row['itemtype'] > 0 && (int) $row['itemtype'] <= 65535
            && (int) $row['count'] >= 0 && (int) $row['count'] <= 32767;
    }

    /** Bound recursive configuration and preserve binary attributes through strict base64 decoding. */
    private function append(array $item, int $parent, int &$nextId, array &$rows, int $depth): void
    {
        $type = $item['itemtype'] ?? 0;
        $count = $item['count'] ?? 1;
        $attributes = base64_decode($item['attributes_base64'] ?? '', true);
        if ($depth > 10 || count($rows) >= 200 || ! $this->validItem($type, $count, $attributes)) {
            throw new RuntimeException('Invalid or excessive starter equipment.');
        }
        $sid = ++$nextId;
        $rows[] = ['pid' => $parent, 'sid' => $sid, 'itemtype' => $type, 'count' => $count,
            'attributes' => $attributes];
        foreach ($item['contents'] ?? [] as $child) {
            $this->append($child, $sid, $nextId, $rows, $depth + 1);
        }
    }

    /** Validate scalar subtype and binary bounds separately from container traversal. */
    private function validItem(mixed $type, mixed $count, string|false $attributes): bool
    {
        return is_int($type) && $type > 0 && $type <= 65535
            && is_int($count) && $count > 0 && $count <= 32767
            && $attributes !== false && strlen($attributes) <= 65535;
    }
}
