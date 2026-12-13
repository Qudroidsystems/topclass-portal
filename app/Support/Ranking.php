<?php
// app/Support/Ranking.php

namespace App\Support;

use App\Models\PromotionStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shared position (ranking) rules for score sheets and class positions.
 *
 * A student with no score (null or 0) gets NO position. Before this, empty
 * scores were stored as 0 and ranked like real scores, so a class with no
 * scores entered showed every student as "1st".
 *
 * Ties share a position and the next score skips ahead (90, 90, 80 → 1, 1, 3).
 */
class Ranking
{
    public static function hasScore($value): bool
    {
        return $value !== null && $value !== '' && (float) $value > 0;
    }

    /**
     * @param  iterable  $rows    objects or arrays
     * @return array<int|string, int|null>  id => position (null = no score)
     */
    public static function positions(iterable $rows, string $field, string $idField = 'id'): array
    {
        $scored = [];
        $out    = [];

        foreach ($rows as $row) {
            $id  = is_array($row) ? $row[$idField] : $row->{$idField};
            $val = is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null);
            if (self::hasScore($val)) {
                $scored[$id] = (float) $val;
            } else {
                $out[$id] = null;
            }
        }

        arsort($scored);
        $position = 0;
        $prevVal  = null;
        $prevRank = null;
        foreach ($scored as $id => $val) {
            $position++;
            $rank = ($prevVal !== null && abs($val - $prevVal) < 0.0001) ? $prevRank : $position;
            $out[$id] = $rank;
            $prevVal  = $val;
            $prevRank = $rank;
        }

        return $out;
    }

    /**
     * Write positions for broadsheet rows into $column of $table
     * (one UPDATE per distinct position instead of one per row).
     */
    public static function writePositions(Collection $rows, string $sortKey, string $column, string $table = 'broadsheets', bool $ordinal = false): void
    {
        $byRank = [];
        foreach (self::positions($rows, $sortKey) as $id => $rank) {
            $byRank[$rank === null ? 'none' : $rank][] = $id;
        }

        foreach ($byRank as $rank => $ids) {
            $value = $rank === 'none' ? null : ($ordinal ? self::ordinal((int) $rank) : (int) $rank);
            foreach (array_chunk($ids, 500) as $chunk) {
                DB::table($table)->whereIn('id', $chunk)->update([$column => $value]);
            }
        }
    }

    /**
     * Overall class positions on promotion_status (by subjectstotalscores).
     * Students with no total get a blank position.
     */
    public static function classPositions($schoolclassid, $termid, $sessionid): void
    {
        $rows = PromotionStatus::where('schoolclassid', $schoolclassid)
            ->where('termid', $termid)
            ->where('sessionid', $sessionid)
            ->get(['id', 'subjectstotalscores']);

        $byRank = [];
        foreach (self::positions($rows, 'subjectstotalscores') as $id => $rank) {
            $byRank[$rank === null ? 'none' : $rank][] = $id;
        }
        foreach ($byRank as $rank => $ids) {
            PromotionStatus::whereIn('id', $ids)->update([
                'position' => $rank === 'none' ? null : self::ordinal((int) $rank),
            ]);
        }
    }

    public static function ordinal(?int $n): ?string
    {
        if ($n === null || $n < 1) return null;
        if ($n % 100 >= 11 && $n % 100 <= 13) return "{$n}th";
        return $n . match ($n % 10) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };
    }
}
