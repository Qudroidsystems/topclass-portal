<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lists subject vetting assignments whose subject class or subject teacher
 * no longer exists. These show as "Needs reassignment" on My Subject Vetting.
 *
 *   php artisan vetting:check-links           # report only
 *   php artisan vetting:check-links --delete  # also delete the broken assignments
 */
class CheckSubjectVettingLinks extends Command
{
    protected $signature = 'vetting:check-links {--delete : Delete the broken vetting assignments after listing them}';

    protected $description = 'List (and optionally delete) subject vetting assignments that point to a missing subject class or teacher';

    public function handle(): int
    {
        $rows = DB::table('subject_vettings as sv')
            ->leftJoin('subjectclass as sc', 'sc.id', '=', 'sv.subjectclassId')
            ->leftJoin('subjectteacher as st', 'st.id', '=', 'sc.subjectteacherid')
            ->leftJoin('users as u', 'u.id', '=', 'sv.userid')
            ->leftJoin('schoolterm as t', 't.id', '=', 'sv.termid')
            ->leftJoin('schoolsession as s', 's.id', '=', 'sv.sessionid')
            ->where(function ($q) {
                $q->whereNull('sc.id')
                  ->orWhereNull('st.id')
                  ->orWhereNull('t.id')
                  ->orWhereNull('s.id');
            })
            ->select([
                'sv.id', 'sv.subjectclassId as subjectclassid', 'u.name as vetter',
                't.term', 's.session', 'sv.status',
                DB::raw("CASE WHEN sc.id IS NULL THEN 'subject class deleted'
                              WHEN st.id IS NULL THEN 'subject teacher missing'
                              ELSE 'term or session missing' END as problem"),
            ])
            ->orderBy('sv.id')
            ->get();

        if ($rows->isEmpty()) {
            $this->info('No broken subject vetting assignments found.');
            return self::SUCCESS;
        }

        $this->warn($rows->count() . ' broken subject vetting assignment(s):');
        $this->table(
            ['ID', 'Subject class', 'Vetter', 'Term', 'Session', 'Status', 'Problem'],
            $rows->map(fn ($r) => (array) $r)->all()
        );

        if ($this->option('delete')) {
            if (!$this->confirm('Delete these ' . $rows->count() . ' assignment(s)?')) {
                return self::SUCCESS;
            }
            $deleted = DB::table('subject_vettings')->whereIn('id', $rows->pluck('id'))->delete();
            $this->info("Deleted {$deleted} assignment(s).");
        } else {
            $this->line('Run again with --delete to remove them, or reassign them under Subject Vetting.');
        }

        return self::SUCCESS;
    }
}
