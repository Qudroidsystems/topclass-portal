<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One former name of a student (see the student_name_changes migration).
 */
class StudentNameChange extends Model
{
    protected $table = 'student_name_changes';

    protected $fillable = [
        'student_id',
        'old_lastname', 'old_firstname', 'old_othername',
        'new_lastname', 'new_firstname', 'new_othername',
        'changed_on', 'note', 'recorded_by',
    ];

    protected $casts = [
        'changed_on' => 'date',
    ];

    private static ?bool $tableExists = null;

    public static function tableExists(): bool
    {
        return self::$tableExists ??= Schema::hasTable('student_name_changes');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** The former name as "Lastname Firstname Othername". */
    public function getFormerNameAttribute(): string
    {
        return trim(preg_replace('/\s+/', ' ',
            ($this->old_lastname ?? '') . ' ' . ($this->old_firstname ?? '') . ' ' . ($this->old_othername ?? '')));
    }

    /**
     * Subquery of the ids of students who once had a name matching $search.
     * Add it to a student search with
     *     ->orWhereIn('studentRegistration.id', StudentNameChange::studentIdsMatching($search))
     * Matches any single old name, or "first last" / "last first" together.
     */
    public static function studentIdsMatching(?string $search)
    {
        $search = trim((string) $search);

        if ($search === '' || !self::tableExists()) {
            // Matches nothing, so a search keeps working before the migration runs.
            return DB::table('studentRegistration')->select('id')->whereRaw('1 = 0');
        }

        $like = '%' . $search . '%';

        return DB::table('student_name_changes')
            ->select('student_id')
            ->where(function ($w) use ($like) {
                $w->where('old_lastname', 'like', $like)
                  ->orWhere('old_firstname', 'like', $like)
                  ->orWhere('old_othername', 'like', $like)
                  ->orWhereRaw("CONCAT_WS(' ', old_firstname, old_lastname) LIKE ?", [$like])
                  ->orWhereRaw("CONCAT_WS(' ', old_lastname, old_firstname) LIKE ?", [$like])
                  ->orWhereRaw("CONCAT_WS(' ', old_lastname, old_firstname, old_othername) LIKE ?", [$like]);
            });
    }

    /**
     * Former names for many students at once: [student_id => [ {id, name, changed_on, note}, ... ]],
     * newest first.
     */
    public static function forStudents(array $studentIds): array
    {
        $studentIds = array_values(array_filter(array_unique($studentIds)));
        if (empty($studentIds) || !self::tableExists()) {
            return [];
        }

        return self::whereIn('student_id', $studentIds)
            ->orderByDesc('changed_on')->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => [
                'id'         => $r->id,
                'name'       => $r->former_name,
                'changed_on' => optional($r->changed_on)->format('Y-m-d'),
                'note'       => $r->note,
            ])->values()->all())
            ->all();
    }
}
