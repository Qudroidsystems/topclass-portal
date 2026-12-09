<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * subject_vettings had no indexes, so My Subject Vetting (filter by userid)
 * and the admin table (filters by term/session/status) scanned the whole table.
 */
return new class extends Migration
{
    private array $indexes = [
        'sv_userid_idx'       => ['userid'],
        'sv_subjectclass_idx' => ['subjectclassId'],
        'sv_term_session_idx' => ['termid', 'sessionid'],
        'sv_status_idx'       => ['status'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $columns) {
            if (!Schema::hasIndex('subject_vettings', $name)) {
                Schema::table('subject_vettings', function (Blueprint $table) use ($name, $columns) {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            if (Schema::hasIndex('subject_vettings', $name)) {
                Schema::table('subject_vettings', function (Blueprint $table) use ($name) {
                    $table->dropIndex($name);
                });
            }
        }
    }
};
