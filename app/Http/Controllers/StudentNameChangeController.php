<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentNameChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Former names of a student, managed from the student edit form.
 * A name changed on the edit form is recorded automatically (Student model);
 * these actions add a former name by hand (for a change made before this
 * feature) and remove one entered by mistake.
 */
class StudentNameChangeController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:Update student');
    }

    public function store(Request $request, int $studentId): JsonResponse
    {
        $student = Student::findOrFail($studentId);

        $data = $request->validate([
            'old_lastname'  => 'required_without:old_firstname|nullable|string|max:255',
            'old_firstname' => 'required_without:old_lastname|nullable|string|max:255',
            'old_othername' => 'nullable|string|max:255',
            'changed_on'    => 'nullable|date|before_or_equal:today',
            'note'          => 'nullable|string|max:500',
        ]);

        $row = StudentNameChange::create([
            'student_id'    => $student->id,
            'old_lastname'  => trim((string) ($data['old_lastname'] ?? '')) ?: null,
            'old_firstname' => trim((string) ($data['old_firstname'] ?? '')) ?: null,
            'old_othername' => trim((string) ($data['old_othername'] ?? '')) ?: null,
            'new_lastname'  => $student->lastname,
            'new_firstname' => $student->firstname,
            'new_othername' => $student->othername,
            'changed_on'    => $data['changed_on'] ?? null,
            'note'          => $data['note'] ?? null,
            'recorded_by'   => auth()->id(),
        ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Former name ' . $row->former_name . ' added.',
            'former_names' => StudentNameChange::forStudents([$student->id])[$student->id] ?? [],
        ]);
    }

    public function destroy(int $studentId, int $changeId): JsonResponse
    {
        $row = StudentNameChange::where('student_id', $studentId)->findOrFail($changeId);
        $row->delete();

        return response()->json([
            'success'      => true,
            'message'      => 'Former name removed.',
            'former_names' => StudentNameChange::forStudents([$studentId])[$studentId] ?? [],
        ]);
    }
}
