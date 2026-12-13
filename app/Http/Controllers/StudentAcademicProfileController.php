<?php
// app/Http/Controllers/StudentAcademicProfileController.php

namespace App\Http\Controllers;

use App\Services\Analysis\StudentAcademicProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Student Academic Profile — one student's full academic history with
 * comparison and improvement suggestions.
 *
 * Permissions:
 *   View student-academic-profile     open the page, search, view any student
 *   Compare student-academic-profile  compare two students side by side
 *   Export student-academic-profile   print / save as PDF
 */
class StudentAcademicProfileController extends Controller
{
    public function __construct(protected StudentAcademicProfileService $service)
    {
        $this->middleware('permission:View student-academic-profile')->only(['index', 'search', 'show']);
        $this->middleware('permission:Compare student-academic-profile')->only(['compare']);
    }

    public function index(Request $request)
    {
        $pagetitle = 'Student Academic Profile';
        $initialStudentId = $request->integer('student') ?: null;
        $initialCompareId = $request->integer('compare') ?: null;

        return view('student-academic-profile.index', compact('pagetitle', 'initialStudentId', 'initialCompareId'));
    }

    public function search(Request $request)
    {
        return response()->json($this->service->search((string) $request->get('q', '')));
    }

    public function show(int $student)
    {
        try {
            $profile = $this->service->build($student);
        } catch (\Throwable $e) {
            Log::error('Student academic profile failed', ['student' => $student, 'error' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json(['message' => 'Could not load this profile. ' . $e->getMessage()], 500);
        }

        return $profile
            ? response()->json($profile)
            : response()->json(['message' => 'Student not found.'], 404);
    }

    public function compare(int $student, int $other)
    {
        try {
            $a = $this->service->build($student, false);
            $b = $this->service->build($other, false);
        } catch (\Throwable $e) {
            Log::error('Student comparison failed', ['a' => $student, 'b' => $other, 'error' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json(['message' => 'Could not compare these students. ' . $e->getMessage()], 500);
        }

        if (!$a || !$b) return response()->json(['message' => 'Student not found.'], 404);

        return response()->json(['a' => $a, 'b' => $b]);
    }
}
