<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Studentclass extends Model
{
    use HasFactory;
    protected $table = "studentclass";
    // The table's real primary key is `id`. It used to be declared as
    // "studentId", which made $row->update()/save() rewrite EVERY
    // studentclass row the student has (all sessions and terms), not
    // just the one row that was loaded.
    protected $primaryKey = "id";

    protected $fillable = [
        'studentId',
        'schoolclassid',
        'termid',
        'sessionid',

    ];


// In Studentclass model
public function schoolclass()
{
    return $this->belongsTo(Schoolclass::class, 'schoolclassid', 'id');
}

// In Schoolclass model
public function armRelation()
{
    return $this->belongsTo(Schoolarm::class, 'arm', 'id'); // Adjust based on your actual relationship
}



    /**
     * Subquery of one studentclass id per student enrolled in a class for a
     * session. A student has one row per term (promotion and term advance
     * write terms 1-3 separately), so a class+session listing that joins
     * studentclass without a term filter shows each student up to 3 times.
     * Use as ->whereIn('studentclass.id', Studentclass::oneRowPerStudent(...)).
     */
    public static function oneRowPerStudent($schoolclassId, $sessionId)
    {
        return DB::table('studentclass')
            ->selectRaw('MIN(id)')
            ->where('schoolclassid', $schoolclassId)
            ->where('sessionid', $sessionId)
            ->groupBy('studentId');
    }

    /**
     * Limit a studentclass query to ONE row per student: the class each
     * student is in for the given term. A student has a row per term (terms
     * 1-3 are written separately), so filtering by class + session alone
     * lists each student two or three times. For each student this keeps
     * the latest row at or before $termId (so a student with no row for the
     * exact term still shows, and one who moved class mid-session only shows
     * in the class they were in by that term). Without a term it keeps the
     * latest row of the session.
     *
     *   Studentclass::enrolledIn($classId, $sessionId, $termId)->...
     */
    public function scopeEnrolledIn($query, $schoolclassIds, $sessionId, $termId = null)
    {
        $term = $termId ? (int) $termId : null;

        return $query
            ->whereIn('studentclass.schoolclassid', (array) $schoolclassIds)
            ->where('studentclass.sessionid', $sessionId)
            ->when($term, fn ($q) => $q->whereRaw('CAST(studentclass.termid AS UNSIGNED) <= ?', [$term]))
            ->whereNotExists(function ($sub) use ($term) {
                $sub->select(DB::raw(1))
                    ->from('studentclass as sc_later')
                    ->whereColumn('sc_later.studentId', 'studentclass.studentId')
                    ->whereColumn('sc_later.sessionid', 'studentclass.sessionid')
                    ->where(function ($q) {
                        // a later term, or a duplicate row of the same term
                        $q->whereRaw('CAST(sc_later.termid AS UNSIGNED) > CAST(studentclass.termid AS UNSIGNED)')
                          ->orWhere(function ($q2) {
                              $q2->whereRaw('CAST(sc_later.termid AS UNSIGNED) = CAST(studentclass.termid AS UNSIGNED)')
                                 ->whereColumn('sc_later.id', '>', 'studentclass.id');
                          });
                    })
                    ->when($term, fn ($q) => $q->whereRaw('CAST(sc_later.termid AS UNSIGNED) <= ?', [$term]));
            });
    }

    public function term()
    {
        return $this->belongsTo(Schoolterm::class, 'termid', 'id');
    }

    public function session()
    {
        return $this->belongsTo(Schoolsession::class, 'sessionid', 'id');
}
}
