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
     * Limit a studentclass query to ONE row per student for a class list.
     * A student has a row per term, so filtering by class + session alone
     * lists them two or three times. With a term:
     *  - a student with a row in these classes for that exact term is always
     *    listed (once), even if a stray row for the same term exists in
     *    another class (that stray row used to hide them here);
     *  - a student with no row for that term anywhere falls back to their
     *    latest earlier row, so carried-over students still show and one who
     *    moved class mid-session only shows in the class they moved to.
     * Without a term it keeps the latest row of the session.
     *
     *   Studentclass::enrolledIn($classId, $sessionId, $termId)->...
     */
    public function scopeEnrolledIn($query, $schoolclassIds, $sessionId, $termId = null)
    {
        $classIds = array_values(array_filter((array) $schoolclassIds, fn ($v) => $v !== null && $v !== ''));
        $term     = $termId ? (int) $termId : null;

        $query->whereIn('studentclass.schoolclassid', $classIds)
              ->where('studentclass.sessionid', $sessionId);

        // No term: the latest row of the session for each student.
        if (!$term) {
            return $query->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('studentclass as sc_later')
                    ->whereColumn('sc_later.studentId', 'studentclass.studentId')
                    ->whereColumn('sc_later.sessionid', 'studentclass.sessionid')
                    ->where(function ($q) {
                        $q->whereRaw('CAST(sc_later.termid AS UNSIGNED) > CAST(studentclass.termid AS UNSIGNED)')
                          ->orWhere(function ($q2) {
                              $q2->whereRaw('CAST(sc_later.termid AS UNSIGNED) = CAST(studentclass.termid AS UNSIGNED)')
                                 ->whereColumn('sc_later.id', '>', 'studentclass.id');
                          });
                    });
            });
        }

        return $query->where(function ($w) use ($term, $classIds) {
            // (a) The student has a row in THIS class for THIS term: always list
            //     them (once). A stray row for the same term in another class
            //     must never hide them here.
            $w->where(function ($a) use ($term, $classIds) {
                $a->whereRaw('CAST(studentclass.termid AS UNSIGNED) = ?', [$term])
                  ->whereNotExists(function ($sub) use ($term, $classIds) {
                      $sub->select(DB::raw(1))
                          ->from('studentclass as sc_dup')
                          ->whereColumn('sc_dup.studentId', 'studentclass.studentId')
                          ->whereColumn('sc_dup.sessionid', 'studentclass.sessionid')
                          ->whereIn('sc_dup.schoolclassid', $classIds)
                          ->whereRaw('CAST(sc_dup.termid AS UNSIGNED) = ?', [$term])
                          ->whereColumn('sc_dup.id', '>', 'studentclass.id');
                  });
            })
            // (b) No row for this term anywhere: fall back to their latest
            //     earlier row, so they show in the class they were last in.
            ->orWhere(function ($b) use ($term) {
                $b->whereRaw('CAST(studentclass.termid AS UNSIGNED) < ?', [$term])
                  ->whereNotExists(function ($sub) use ($term) {
                      $sub->select(DB::raw(1))
                          ->from('studentclass as sc_later')
                          ->whereColumn('sc_later.studentId', 'studentclass.studentId')
                          ->whereColumn('sc_later.sessionid', 'studentclass.sessionid')
                          ->whereRaw('CAST(sc_later.termid AS UNSIGNED) <= ?', [$term])
                          ->where(function ($q) {
                              $q->whereRaw('CAST(sc_later.termid AS UNSIGNED) > CAST(studentclass.termid AS UNSIGNED)')
                                ->orWhere(function ($q2) {
                                    $q2->whereRaw('CAST(sc_later.termid AS UNSIGNED) = CAST(studentclass.termid AS UNSIGNED)')
                                       ->whereColumn('sc_later.id', '>', 'studentclass.id');
                                });
                          });
                  });
            });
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
