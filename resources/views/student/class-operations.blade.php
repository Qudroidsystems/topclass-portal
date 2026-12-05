{{-- resources/views/student/class-operations.blade.php --}}
@extends('layouts.master')

@section('content')
<style>
:root {
    --ss-primary:   #1e3a5f;
    --ss-accent:    #2563eb;
    --ss-success:   #16a34a;
    --ss-warning:   #d97706;
    --ss-danger:    #dc2626;
    --ss-info:      #4338ca;
    --ss-muted:     #6b7280;
    --ss-border:    #e2e8f0;
    --ss-card:      #ffffff;
    --ss-radius:    10px;
    --ss-shadow:    0 1px 4px rgba(0,0,0,.08);
}

.stat-card { background: var(--ss-card); border: 1px solid var(--ss-border); border-radius: var(--ss-radius); padding: 14px 18px; box-shadow: var(--ss-shadow); transition: transform .15s; }
.stat-card:hover { transform: translateY(-2px); }
.stat-card .stat-value { font-size: 22px; font-weight: 700; color: var(--ss-primary); }
.stat-card .stat-label { font-size: 11px; color: var(--ss-muted); margin-top: 2px; }
.stat-card .stat-icon  { font-size: 26px; opacity: .15; float: right; margin-top: -4px; }

.ss-card-header { background: var(--ss-primary); }
.ss-card-header h5, .ss-card-header .card-title { color: #fff; }
.ss-modal-header { background: var(--ss-primary); border: none; }
.ss-modal-header .modal-title { color: #fff; }

.section-nav { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px; }
.section-nav .btn { border-radius: 20px; font-weight:600; font-size:13px; }

.filter-card { background: var(--ss-card); border: 1px solid var(--ss-border); border-radius: var(--ss-radius); box-shadow: var(--ss-shadow); }

.status-pill {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600;
}
.status-pill.active    { background: #dcfce7; color: var(--ss-success); }
.status-pill.inactive  { background: #f3f4f6; color: var(--ss-muted); }
.status-pill.suspended { background: #fee2e2; color: #b91c1c; }
.status-pill.onleave   { background: #e0f2fe; color: #0369a1; }
.status-pill.new       { background: #fef3c7; color: var(--ss-warning); }
.status-pill.old       { background: #e0e7ff; color: var(--ss-info); }
.status-pill.current   { background: #dcfce7; color: var(--ss-success); }

#rosterTable, #examTable, #registrationCards { font-size: 12.5px; }
#rosterTable thead tr, #examTable thead tr { background: var(--ss-primary); color: #fff; }
#rosterTable thead th, #examTable thead th { padding: 10px 8px; font-weight: 600; white-space: nowrap; border: none; }
#rosterTable tbody td, #examTable tbody td { padding: 8px; vertical-align: middle; border-bottom: 1px solid var(--ss-border); }
#rosterTable tbody tr:hover, #examTable tbody tr:hover { background: #f0f6ff; }

.avatar-title { display:flex; align-items:center; justify-content:center; width:100%; height:100%; font-weight:700; }
.bg-soft-primary { background-color: rgba(30,58,95,.1); color: var(--ss-primary); }

.reg-card { transition: transform .15s, box-shadow .15s; border:1px solid var(--ss-border); border-radius: var(--ss-radius); }
.reg-card:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,.08); }

.empty-note { padding: 40px 20px; text-align:center; color: var(--ss-muted); }
.empty-note i { font-size: 40px; opacity:.3; display:block; margin-bottom:10px; }
</style>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <h4 class="mb-sm-0">{{ $pagetitle }}</h4>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('student.index') }}">Student Management</a></li>
                        <li class="breadcrumb-item active">Class &amp; Term Operations</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-info d-flex align-items-start gap-2 mb-3">
        <i class="ri-information-line fs-5 mt-1"></i>
        <div>
            <strong>What lives here:</strong> anything that acts on a <em>set</em> of students defined by class/term/session —
            bulk status changes, assigning a current term, removing term registrations, and printing
            examination attendance sheets.
            For finding and editing a single student, use
            <a href="{{ route('student.index') }}">All Students</a> instead.
        </div>
    </div>

    {{-- ══ SECTION SWITCHER ═══════════════════════════════════════════ --}}
    <div class="section-nav">
        <button type="button" class="btn btn-primary active" id="navRoster" onclick="switchSection('roster')" style="background:var(--ss-primary);border-color:var(--ss-primary);">
            <i class="ri-group-line me-1"></i>Roster Actions
        </button>
        <button type="button" class="btn btn-outline-secondary" id="navTermReg" onclick="switchSection('termreg')">
            <i class="ri-calendar-check-line me-1"></i>Term Registration Management
        </button>
        <button type="button" class="btn btn-outline-secondary" id="navExam" onclick="switchSection('exam')">
            <i class="ri-file-list-3-line me-1"></i>Exam Attendance Sheet
        </button>
        <button type="button" class="btn btn-outline-secondary" id="navConflict" onclick="switchSection('conflict')">
            <i class="ri-error-warning-line me-1"></i>Students in Two Classes
        </button>
    </div>

    {{-- ══════════════════════════════════════════════════════════════
         SECTION 1 — ROSTER ACTIONS
         (status update / student type / assign current term)
         ══════════════════════════════════════════════════════════════ --}}
    <div id="sectionRoster">

        <div class="row mb-3">
            <div class="col-lg-12">
                <div class="filter-card p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold mb-1">Class</label>
                            <select class="form-control" id="rosterClass">
                                <option value="">Select Class</option>
                                @foreach ($schoolclasses as $class)
                                    <option value="{{ $class->id }}">{{ $class->class_display }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold mb-1">Session</label>
                            <select class="form-control" id="rosterSession">
                                <option value="">Select Session</option>
                                @foreach ($schoolsessions as $session)
                                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="button" class="btn btn-primary w-100" id="loadRosterBtn" style="background:var(--ss-primary);border-color:var(--ss-primary);">
                                <i class="ri-search-line me-1"></i>Load Roster
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="rosterStatsRow" class="row g-3 mb-3 d-none">
            <div class="col-6 col-md-3">
                <div class="stat-card text-center h-100">
                    <div class="stat-icon">👥</div>
                    <div class="stat-value text-primary" id="statTotal">0</div>
                    <div class="stat-label">Total Students</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card text-center h-100">
                    <div class="stat-icon">✅</div>
                    <div class="stat-value" style="color:var(--ss-success);" id="statActive">0</div>
                    <div class="stat-label">Active</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card text-center h-100">
                    <div class="stat-icon">⏸️</div>
                    <div class="stat-value" style="color:var(--ss-muted);" id="statInactive">0</div>
                    <div class="stat-label">Not Active</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card text-center h-100">
                    <div class="stat-icon">⭐</div>
                    <div class="stat-value" style="color:var(--ss-warning);" id="statNew">0</div>
                    <div class="stat-label">New Students</div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm d-none" id="rosterCard">
            <div class="card-header ss-card-header d-flex align-items-center flex-wrap gap-2 py-3">
                <div class="flex-grow-1">
                    <h5 class="mb-0"><i class="ri-list-check-2 me-2"></i>Roster <span class="badge bg-white text-primary ms-1" id="rosterCount">0</span></h5>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="btn-group">
                        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="ri-toggle-line me-1"></i>Activity Status
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" onclick="RosterManager.bulkUpdateStatus('activity_status','Active')"><i class="ri-checkbox-circle-line text-success me-2"></i>Set Active</a></li>
                            <li><a class="dropdown-item" href="#" onclick="RosterManager.bulkUpdateStatus('activity_status','Inactive')"><i class="ri-pause-circle-line text-secondary me-2"></i>Set Inactive</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="RosterManager.bulkUpdateStatus('activity_status','Suspended')"><i class="ri-forbid-line text-danger me-2"></i>Set Suspended</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="RosterManager.bulkUpdateStatus('activity_status','On Leave')"><i class="ri-plane-line text-info me-2"></i>Set On Leave</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="javascript:void(0)" onclick="RosterManager.markAsLeft()"><i class="ri-door-open-line me-2"></i>Left the school&hellip;</a></li>
                        </ul>
                    </div>
                    <div class="btn-group">
                        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="ri-user-star-line me-1"></i>Student Type
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" onclick="RosterManager.bulkUpdateStatus('student_type','old')"><i class="ri-history-line text-secondary me-2"></i>Old Student</a></li>
                            <li><a class="dropdown-item" href="#" onclick="RosterManager.bulkUpdateStatus('student_type','new')"><i class="ri-star-line text-warning me-2"></i>New Student</a></li>
                        </ul>
                    </div>
                    <button class="btn btn-warning" id="assignTermOpenBtn" style="color:#111827;" data-bs-toggle="modal" data-bs-target="#assignTermModal" disabled title="Select at least one student to enable this">
                        <i class="ri-calendar-2-line me-1"></i>Assign / Update Term
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-nowrap align-middle mb-0" id="rosterTable">
                        <thead>
                            <tr>
                                <th style="width:44px;"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="rosterCheckAll"></div></th>
                                <th>Student</th>
                                <th>Admission No</th>
                                <th>Class</th>
                                <th>Activity Status</th>
                                <th>Type</th>
                            </tr>
                        </thead>
                        <tbody id="rosterTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="empty-note d-none" id="rosterEmptyNote">
            <i class="ri-group-line"></i>
            Select a class and session, then click "Load Roster" to begin.
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════
         SECTION 2 — TERM REGISTRATION MANAGEMENT
         ══════════════════════════════════════════════════════════════ --}}
    <div id="sectionTermReg" class="d-none">

        <div class="row mb-3">
            <div class="col-lg-12">
                <div class="filter-card p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Term</label>
                            <select class="form-control" id="termRegTerm">
                                <option value="">Select Term</option>
                                @foreach ($schoolterms as $term)
                                    <option value="{{ $term->id }}">{{ $term->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Session</label>
                            <select class="form-control" id="termRegSession">
                                <option value="">Select Session</option>
                                @foreach ($schoolsessions as $session)
                                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Class <small class="text-muted">(optional)</small></label>
                            <select class="form-control" id="termRegClass">
                                <option value="">All Classes</option>
                                @foreach ($schoolclasses as $class)
                                    <option value="{{ $class->id }}">{{ $class->class_display }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="button" class="btn btn-primary w-100" id="loadTermRegBtn" style="background:var(--ss-primary);border-color:var(--ss-primary);">
                                <i class="ri-search-line me-1"></i>Load Registrations
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm d-none" id="termRegCard">
            <div class="card-header ss-card-header d-flex align-items-center flex-wrap gap-2 py-3">
                <div class="flex-grow-1">
                    <h5 class="mb-0"><i class="ri-calendar-check-line me-2"></i>Registered Students <span class="badge bg-white text-primary ms-1" id="termRegCount">0</span></h5>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="form-check text-white mb-0">
                        <input class="form-check-input" type="checkbox" id="termRegCheckAll">
                        <label class="form-check-label" for="termRegCheckAll">Select all</label>
                    </div>
                    <button class="btn btn-danger btn-sm" onclick="TermRegistrationManager.bulkRemoveFromTerm()">
                        <i class="ri-user-unfollow-line me-1"></i>Remove Selected
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="row" id="registrationCards"></div>
            </div>
        </div>

        <div class="empty-note d-none" id="termRegEmptyNote">
            <i class="ri-calendar-check-line"></i>
            Select a term and session, then click "Load Registrations" to begin.
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════
         SECTION 3 — EXAM ATTENDANCE SHEET
         ══════════════════════════════════════════════════════════════ --}}
    <div id="sectionExam" class="d-none">

        <div class="row mb-3">
            <div class="col-lg-12">
                <div class="filter-card p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Class</label>
                            <select class="form-control" id="examClass">
                                <option value="">Select Class</option>
                                @foreach ($schoolclasses as $class)
                                    <option value="{{ $class->id }}">{{ $class->class_display }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Term</label>
                            <select class="form-control" id="examTerm">
                                <option value="">Select Term</option>
                                @foreach ($schoolterms as $term)
                                    <option value="{{ $term->id }}">{{ $term->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1">Session</label>
                            <select class="form-control" id="examSession">
                                <option value="">Select Session</option>
                                @foreach ($schoolsessions as $session)
                                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="button" class="btn btn-primary w-100" id="loadExamBtn" style="background:var(--ss-primary);border-color:var(--ss-primary);">
                                <i class="ri-search-line me-1"></i>Load Students &amp; Subjects
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="examCard" class="d-none">
            <div class="filter-card p-3 mb-3">
                <h6 class="fw-semibold mb-3"><i class="ri-file-list-3-line me-1"></i>Sheet Details</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Subject &amp; Teacher</label>
                        <select class="form-control" id="examSubjectTeacher"></select>
                    </div>
                    <div class="col-md-3 exam-manual d-none">
                        <label class="form-label fw-semibold mb-1">Subject</label>
                        <input type="text" class="form-control" id="examSubjectName" placeholder="e.g. Mathematics">
                    </div>
                    <div class="col-md-3 exam-manual d-none">
                        <label class="form-label fw-semibold mb-1">Teacher</label>
                        <input type="text" class="form-control" id="examTeacherName" placeholder="Teacher's name">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Exam Title</label>
                        <input type="text" class="form-control" id="examTitle" value="Terminal Examination">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Date</label>
                        <input type="date" class="form-control" id="examDate">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Start Time</label>
                        <input type="text" class="form-control" id="examStartTime" placeholder="e.g. 9:00 AM">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Duration</label>
                        <input type="text" class="form-control" id="examDuration" placeholder="e.g. 2 hrs">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Venue / Hall</label>
                        <input type="text" class="form-control" id="examVenue">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Extra blank rows</label>
                        <input type="number" class="form-control" id="examExtraRows" value="0" min="0" max="20">
                    </div>
                </div>

                {{-- ── Signatories ─────────────────────────────────────── --}}
                <hr class="my-3">
                <h6 class="fw-semibold mb-1"><i class="ri-user-star-line me-1"></i>Signatories</h6>
                <p class="text-muted small mb-3">
                    Pick the staff members whose names should be printed on the signature lines.
                    Leave a field on "Leave blank" to keep that line empty for handwriting.
                </p>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-1">Exam Supervisor</label>
                        <select class="form-control" id="examSupervisor">
                            <option value="">— Leave blank —</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-1">Examiner / Invigilator</label>
                        <select class="form-control" id="examInvigilator">
                            <option value="">— Leave blank —</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-1">Exam Officer / Head of Department</label>
                        <select class="form-control" id="examOfficer">
                            <option value="">— Leave blank —</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header ss-card-header d-flex align-items-center flex-wrap gap-2 py-3">
                    <div class="flex-grow-1">
                        <h5 class="mb-0"><i class="ri-group-line me-2"></i>Students on the sheet
                            <span class="badge bg-white text-primary ms-1" id="examCount">0</span>
                            <small class="ms-2 text-white-50">(<span id="examSelectedCount">0</span> selected)</small>
                        </h5>
                    </div>
                    <button type="button" class="btn btn-warning" style="color:#111827;" onclick="ExamAttendanceManager.generate()">
                        <i class="ri-printer-line me-1"></i>Generate PDF
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height:480px;overflow:auto;">
                        <table class="table table-nowrap align-middle mb-0" id="examTable">
                            <thead>
                                <tr>
                                    <th style="width:44px;"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="examCheckAll" checked></div></th>
                                    <th style="width:50px;">S/N</th>
                                    <th>Admission No</th>
                                    <th>Student (alphabetical)</th>
                                </tr>
                            </thead>
                            <tbody id="examTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="empty-note" id="examEmptyNote">
            <i class="ri-file-list-3-line"></i>
            Select a class, term and session, then click "Load Students &amp; Subjects".
        </div>

        <form id="examPdfForm" method="POST" action="{{ route('students.exam-attendance.pdf') }}" target="_blank" class="d-none">
            @csrf
        </form>
    </div>

    {{-- ══════════════════════════════════════════════════════════════
         SECTION 4 — STUDENTS IN TWO CLASSES
         ══════════════════════════════════════════════════════════════ --}}
    <div id="sectionConflict" class="d-none">

        <div class="alert alert-warning small mb-3">
            Lists students who are enrolled in <strong>more than one class</strong> in a session (for example, moved
            from a Science class to an Art class but still showing in Science). Choose the correct class and click
            <strong>Fix selected</strong> — the student is moved into that class for every term of the session and the
            duplicate entries are removed. Subject registrations and scores are not changed; unregister any wrong-class
            subjects from the Subject Registration page.
        </div>

        <div class="row mb-3">
            <div class="col-lg-12">
                <div class="filter-card p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold mb-1">Session</label>
                            <select class="form-control" id="conflictSession">
                                <option value="">Select Session</option>
                                @foreach ($schoolsessions as $session)
                                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold mb-1">Class <small class="text-muted">(optional)</small></label>
                            <select class="form-control" id="conflictClass">
                                <option value="">All classes</option>
                                @foreach ($schoolclasses as $class)
                                    <option value="{{ $class->id }}">{{ $class->class_display }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="button" class="btn btn-primary w-100" id="loadConflictBtn" style="background:var(--ss-primary);border-color:var(--ss-primary);">
                                <i class="ri-search-line me-1"></i>Find Students in Two Classes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="conflictCard" class="card border-0 shadow-sm d-none">
            <div class="card-header ss-card-header d-flex align-items-center flex-wrap gap-2 py-3">
                <div class="flex-grow-1">
                    <h5 class="mb-0"><i class="ri-error-warning-line me-2"></i>Students in more than one class
                        <span class="badge bg-white text-primary ms-1" id="conflictCount">0</span>
                    </h5>
                </div>
                <button type="button" class="btn btn-warning" style="color:#111827;" onclick="ClassConflictManager.resolve()">
                    <i class="ri-check-double-line me-1"></i>Fix selected
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height:560px;overflow:auto;">
                    <table class="table align-middle mb-0" id="conflictTable">
                        <thead>
                            <tr>
                                <th style="width:44px;"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="conflictCheckAll" checked></div></th>
                                <th>Admission No</th>
                                <th>Student</th>
                                <th>Enrolled in</th>
                                <th style="min-width:200px;">Correct class</th>
                            </tr>
                        </thead>
                        <tbody id="conflictTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="empty-note" id="conflictEmptyNote">
            <i class="ri-error-warning-line"></i>
            Select a session, then click "Find Students in Two Classes".
        </div>
    </div>

    {{-- ══ ASSIGN / UPDATE TERM MODAL ══════════════════════════════════ --}}
    <div class="modal fade" id="assignTermModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header ss-modal-header">
                    <h5 class="modal-title"><i class="ri-calendar-2-line me-2"></i>Assign / Update Current Term</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small mb-3">
                        Applies to <strong id="assignTermSelectedCount">0</strong> selected student(s) from the roster above.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Class</label>
                        <select class="form-control" id="assignTermClass" required>
                            <option value="">Select Class</option>
                            @foreach ($schoolclasses as $class)
                                <option value="{{ $class->id }}">{{ $class->class_display }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Term</label>
                        <select class="form-control" id="assignTermTerm" required>
                            <option value="">Select Term</option>
                            @foreach ($schoolterms as $term)
                                <option value="{{ $term->id }}">{{ $term->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Session</label>
                        <select class="form-control" id="assignTermSession" required>
                            <option value="">Select Session</option>
                            @foreach ($schoolsessions as $session)
                                <option value="{{ $session->id }}">{{ $session->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="assignTermIsCurrent" checked>
                        <label class="form-check-label" for="assignTermIsCurrent">Mark as current term for selected student(s)</label>
                    </div>
                    <div class="alert alert-warning small mb-0">
                        If a term already exists for a student in the chosen session, it's updated in place; otherwise a new registration is created.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" style="background:var(--ss-primary);border-color:var(--ss-primary);" onclick="RosterManager.assignTerm()">
                        <i class="ri-save-line me-1"></i>Save
                    </button>
                </div>
            </div>
        </div>
    </div>

</div></div></div>

{{-- ══════════════════════════════════════════════════════════════════
     REQUIRED LIBRARIES
     These are loaded explicitly because layouts.master does NOT provide
     them globally (index.blade.php loads them the same way). Without
     axios, the script below throws a ReferenceError on line 1 and every
     feature on this page silently fails.
     ══════════════════════════════════════════════════════════════════ --}}
@include('student.partials.exit-modal')

<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
/* ══════════════════════════════════════════════════════════════════
   CSRF / SHARED HELPERS
   ══════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    // ── Pre-flight: fail loudly instead of silently killing the page ──
    if (typeof axios === 'undefined') {
        console.error('[class-operations] axios failed to load. Aborting.');
        document.body.insertAdjacentHTML('afterbegin',
            '<div class="alert alert-danger m-3"><strong>Page script failed to load axios.</strong> Please refresh or contact support.</div>');
        return;
    }
    if (typeof Swal === 'undefined') {
        console.warn('[class-operations] SweetAlert2 not loaded — confirm dialogs will fall back to native confirm().');
    }

    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!CSRF) {
        console.error('[class-operations] CSRF meta tag missing — check layouts.master.');
    }
    axios.defaults.headers.common['X-CSRF-TOKEN'] = CSRF || '';
    axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

    // ── Confirmation helper: uses Swal if present, falls back to confirm() ──
    function confirmAction(title, text, confirmText) {
        if (typeof Swal !== 'undefined') {
            return Swal.fire({
                title: title,
                text: text,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: confirmText || 'Yes',
                cancelButtonText: 'Cancel',
            }).then(r => r.isConfirmed);
        }
        return Promise.resolve(window.confirm(title + '\n\n' + (text || '')));
    }

    // ── Toast helper ──
    window.showToast = function (msg, type = 'info') {
        const colors = { success: '#16a34a', warning: '#d97706', danger: '#dc2626', info: '#2563eb' };
        const id = 'toast_' + Date.now();
        document.body.insertAdjacentHTML('beforeend',
            `<div id="${id}" class="toast align-items-center border-0 show" role="alert"
              style="position:fixed;bottom:20px;right:20px;z-index:99999;background:${colors[type] || colors.info};min-width:280px;border-radius:10px;color:#fff;">
              <div class="d-flex p-3"><div class="me-auto">${msg}</div>
              <button class="btn-close btn-close-white ms-2" onclick="this.closest('.toast').remove()"></button></div></div>`);
        setTimeout(() => document.getElementById(id)?.remove(), 4000);
    };

    function escapeHtml(text) {
        if (!text) return '';
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return text.toString().replace(/[&<>"']/g, m => map[m]);
    }

    /* ══════════════════════════════════════════════════════════════
       SECTION SWITCHER
       ══════════════════════════════════════════════════════════════ */
    window.switchSection = function (section) {
        const map = {
            roster:  ['sectionRoster',  'navRoster'],
            termreg: ['sectionTermReg', 'navTermReg'],
            exam:    ['sectionExam',    'navExam'],
            conflict: ['sectionConflict', 'navConflict'],
        };
        Object.entries(map).forEach(([key, [secId, navId]]) => {
            const on  = key === section;
            const nav = document.getElementById(navId);
            document.getElementById(secId).classList.toggle('d-none', !on);
            nav.classList.toggle('active', on);
            nav.classList.toggle('btn-primary', on);
            nav.classList.toggle('btn-outline-secondary', !on);
            nav.style.background  = on ? 'var(--ss-primary)' : '';
            nav.style.borderColor = on ? 'var(--ss-primary)' : '';
        });
    };

    /* ══════════════════════════════════════════════════════════════
       SECTION 1 — ROSTER MANAGER
       ══════════════════════════════════════════════════════════════ */
    const RosterManager = {
        currentFilters: null,
        currentStudents: [],

        async loadRoster() {
            const classId   = document.getElementById('rosterClass').value;
            const sessionId = document.getElementById('rosterSession').value;

            if (!classId || !sessionId) {
                showToast('Please select both a class and a session.', 'warning');
                return;
            }

            this.currentFilters = { class_id: classId, session_id: sessionId };

            const btn = document.getElementById('loadRosterBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ri-loader-4-line"></i> Loading…';

            try {
                const { data } = await axios.get('/students/by-class-session', { params: this.currentFilters });

                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Load Roster';

                if (!data.success) {
                    showToast(data.message || 'Failed to load roster.', 'danger');
                    return;
                }

                this.currentStudents = data.students || [];

                // Stats: prefer server-provided block; fall back to client-side derivation
                // so the page keeps working even if the controller doesn't return `stats`.
                const stats = data.stats || this.deriveStats(this.currentStudents);

                this.renderStats(stats);
                this.renderTable(this.currentStudents);

                document.getElementById('rosterStatsRow').classList.remove('d-none');
                document.getElementById('rosterCard').classList.remove('d-none');
                document.getElementById('rosterEmptyNote').classList.add('d-none');
            } catch (err) {
                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Load Roster';
                console.error('[class-operations] loadRoster failed', err);
                showToast(err.response?.data?.message || 'Error loading roster.', 'danger');
            }
        },

        deriveStats(students) {
            return {
                total: students.length,
                active: students.filter(s => s.student_status === 'Active').length,
                inactive: students.filter(s => s.student_status !== 'Active').length,
                new_students: students.filter(s => s.statusId == 2).length,
            };
        },

        renderStats(stats) {
            document.getElementById('statTotal').textContent    = stats.total ?? 0;
            document.getElementById('statActive').textContent   = stats.active ?? 0;
            document.getElementById('statInactive').textContent = stats.inactive ?? 0;
            document.getElementById('statNew').textContent      = stats.new_students ?? 0;
        },

        renderTable(students) {
            const tbody = document.getElementById('rosterTableBody');
            document.getElementById('rosterCount').textContent = students.length;

            // Fresh roster = no selection yet, so the term-assign action starts disabled.
            this.updateAssignTermButtonState();

            // Reset header "select all"
            const checkAll = document.getElementById('rosterCheckAll');
            if (checkAll) checkAll.checked = false;

            if (!students.length) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No students found for this class/session.</td></tr>';
                return;
            }

            tbody.innerHTML = students.map(s => {
                const initials = (s.firstname?.charAt(0) || '') + (s.lastname?.charAt(0) || '');
                const activityPill = {
                    'Active':    '<span class="status-pill active"><i class="ri-checkbox-circle-line"></i>Active</span>',
                    'Suspended': '<span class="status-pill suspended"><i class="ri-forbid-line"></i>Suspended</span>',
                    'On Leave':  '<span class="status-pill onleave"><i class="ri-plane-line"></i>On Leave</span>',
                }[s.student_status] || '<span class="status-pill inactive"><i class="ri-pause-circle-line"></i>' + escapeHtml(s.student_status || 'Inactive') + '</span>';
                const typePill = s.statusId == 2
                    ? '<span class="status-pill new"><i class="ri-star-line"></i>New</span>'
                    : '<span class="status-pill old"><i class="ri-history-line"></i>Old</span>';

                return `
                    <tr data-student-id="${s.id}">
                        <td><div class="form-check mb-0"><input class="form-check-input roster-checkbox" type="checkbox" value="${s.id}"></div></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar-title bg-soft-primary rounded-circle" style="width:34px;height:34px;">${initials}</div>
                                <div>
                                    <div class="fw-semibold">${escapeHtml(s.lastname)} ${escapeHtml(s.firstname)}</div>
                                    <small class="text-muted">${escapeHtml(s.othername || '')}</small>
                                </div>
                            </div>
                        </td>
                        <td>${escapeHtml(s.admissionNo || 'N/A')}</td>
                        <td>${escapeHtml(s.schoolclass || '')} ${escapeHtml(s.arm || '')}</td>
                        <td>${activityPill}</td>
                        <td>${typePill}</td>
                    </tr>
                `;
            }).join('');
        },

        getSelectedIds() {
            return Array.from(document.querySelectorAll('.roster-checkbox:checked')).map(cb => cb.value);
        },

        updateAssignTermButtonState() {
            const btn = document.getElementById('assignTermOpenBtn');
            if (!btn) return;
            const hasSelection = this.getSelectedIds().length > 0;
            btn.disabled = !hasSelection;
            btn.title = hasSelection ? '' : 'Select at least one student to enable this';
        },

        // Leaving the school goes through the shared "Record Leaving" modal
        // (student.partials.exit-modal), which asks for the term they leave
        // from and removes them from class lists from that point on.
        markAsLeft() {
            const ids = this.getSelectedIds();
            if (!ids.length) { showToast('Select at least one student first.', 'warning'); return; }
            openStudentExitModal(ids, () => this.loadRoster());
        },

        async bulkUpdateStatus(updateType, value) {
            const ids = this.getSelectedIds();
            if (!ids.length) { showToast('Select at least one student first.', 'warning'); return; }

            const label = updateType === 'student_type'
                ? (value === 'old' ? 'Old Student' : 'New Student')
                : value;

            const confirmed = await confirmAction(
                'Confirm Update',
                `Update ${ids.length} student(s) to "${label}"?`,
                'Yes, update'
            );
            if (!confirmed) return;

            try {
                const { data } = await axios.post('/students/bulk-update-status', {
                    student_ids: ids,
                    update_type: updateType,
                    value: value,
                });
                if (data.success) {
                    showToast(data.message, 'success');
                    this.loadRoster();
                } else {
                    showToast(data.message || 'Update failed.', 'danger');
                }
            } catch (err) {
                console.error('[class-operations] bulkUpdateStatus failed', err);
                showToast(err.response?.data?.message || 'Failed to update status.', 'danger');
            }
        },

        async assignTerm() {
            const ids       = this.getSelectedIds();
            const classId   = document.getElementById('assignTermClass').value;
            const termId    = document.getElementById('assignTermTerm').value;
            const sessionId = document.getElementById('assignTermSession').value;
            const isCurrent = document.getElementById('assignTermIsCurrent').checked;

            if (!ids.length) { showToast('Select at least one student in the roster first.', 'warning'); return; }
            if (!classId || !termId || !sessionId) { showToast('Please select class, term, and session.', 'warning'); return; }

            try {
                const { data } = await axios.post('/students/bulk-update-current-term', {
                    student_ids: ids,
                    schoolclassId: classId,
                    termId: termId,
                    sessionId: sessionId,
                    is_current: isCurrent,
                });

                bootstrap.Modal.getInstance(document.getElementById('assignTermModal'))?.hide();

                if (data.success) {
                    showToast(data.message, 'success');
                    this.loadRoster();
                } else {
                    showToast(data.message || 'Failed to assign term.', 'danger');
                }
            } catch (err) {
                console.error('[class-operations] assignTerm failed', err);
                showToast(err.response?.data?.message || 'Failed to assign term.', 'danger');
            }
        },
    };

    window.RosterManager = RosterManager;

    /* ══════════════════════════════════════════════════════════════
       SECTION 2 — TERM REGISTRATION MANAGER
       ══════════════════════════════════════════════════════════════ */
    const TermRegistrationManager = {
        currentFilters: null,

        async loadRegistrations() {
            const termId    = document.getElementById('termRegTerm').value;
            const sessionId = document.getElementById('termRegSession').value;
            const classId   = document.getElementById('termRegClass').value;

            if (!termId || !sessionId) {
                showToast('Please select both a term and a session.', 'warning');
                return;
            }

            this.currentFilters = {
                term_id: termId,
                session_id: sessionId,
                class_id: classId || null,
            };

            const btn = document.getElementById('loadTermRegBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ri-loader-4-line"></i> Loading…';

            try {
                const { data } = await axios.get('/students-in-term', { params: this.currentFilters });

                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Load Registrations';

                if (!data.success) {
                    showToast(data.message || 'Failed to load registrations.', 'danger');
                    return;
                }

                this.render(data.students || []);

                document.getElementById('termRegCard').classList.remove('d-none');
                document.getElementById('termRegEmptyNote').classList.add('d-none');
            } catch (err) {
                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Load Registrations';
                console.error('[class-operations] loadRegistrations failed', err);
                showToast(err.response?.data?.message || 'Error loading registrations.', 'danger');
            }
        },

        render(students) {
            const container = document.getElementById('registrationCards');
            document.getElementById('termRegCount').textContent = students.length;

            // Reset the "select all" checkbox for a fresh render
            const checkAll = document.getElementById('termRegCheckAll');
            if (checkAll) checkAll.checked = false;

            if (!students.length) {
                container.innerHTML = '<div class="col-12"><div class="alert alert-warning text-center mb-0">No students registered for this term.</div></div>';
                return;
            }

            container.innerHTML = students.map(s => {
                const initials = (s.firstname?.charAt(0) || '') + (s.lastname?.charAt(0) || '');
                const currentBadge = s.is_current
                    ? '<span class="status-pill current position-absolute top-0 end-0 m-2"><i class="ri-check-line"></i>Current</span>'
                    : '';

                return `
                    <div class="col-md-4 col-lg-3 mb-3">
                        <div class="reg-card card h-100" data-registration-id="${s.registration_id}">
                            <div class="card-body position-relative">
                                ${currentBadge}
                                <div class="form-check position-absolute top-0 start-0 m-2">
                                    <input class="form-check-input term-reg-checkbox" type="checkbox" value="${s.registration_id}">
                                </div>
                                <div class="text-center mb-3 mt-2">
                                    <div class="avatar-title bg-soft-primary rounded-circle mx-auto mb-2" style="width:70px;height:70px;font-size:26px;">${initials || 'ST'}</div>
                                    <h6 class="mb-1 fw-semibold">${escapeHtml(s.fullname)}</h6>
                                    <p class="text-muted small mb-2">${escapeHtml(s.admissionNo)}</p>
                                </div>
                                <div class="d-flex flex-column gap-1 mb-3 small">
                                    <div><i class="ri-school-line text-muted me-2"></i>${escapeHtml(s.class)} ${escapeHtml(s.arm)}</div>
                                    <div><i class="ri-calendar-line text-muted me-2"></i>Reg: ${s.registered_at}</div>
                                </div>
                                <button class="btn btn-outline-danger btn-sm w-100" onclick="TermRegistrationManager.removeSingle(${s.registration_id}, '${escapeHtml(s.fullname)}')">
                                    <i class="ri-user-unfollow-line me-1"></i>Remove from Term
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        },

        getSelectedIds() {
            return Array.from(document.querySelectorAll('.term-reg-checkbox:checked')).map(cb => cb.value);
        },

        async removeSingle(registrationId, name) {
            const confirmed = await confirmAction(
                'Confirm Removal',
                `Remove ${name} from this term registration?`,
                'Yes, remove'
            );
            if (!confirmed) return;

            try {
                const { data } = await axios.post('/students/remove-from-term', {
                    registration_id: registrationId,
                });
                if (data.success) {
                    showToast(data.message, 'success');
                    this.loadRegistrations();
                } else {
                    showToast(data.message || 'Removal failed.', 'danger');
                }
            } catch (err) {
                console.error('[class-operations] removeSingle failed', err);
                showToast(err.response?.data?.message || 'Failed to remove student.', 'danger');
            }
        },

        async bulkRemoveFromTerm() {
            const ids = this.getSelectedIds();
            if (!ids.length) { showToast('Select at least one student first.', 'warning'); return; }

            const confirmed = await confirmAction(
                'Confirm Bulk Removal',
                `Remove ${ids.length} student(s) from this term registration?`,
                'Yes, remove all'
            );
            if (!confirmed) return;

            try {
                const { data } = await axios.post('/students/bulk-remove-from-term', {
                    registration_ids: ids,
                });
                if (data.success) {
                    showToast(data.message, 'success');
                    this.loadRegistrations();
                } else {
                    showToast(data.message || 'Bulk removal failed.', 'danger');
                }
            } catch (err) {
                console.error('[class-operations] bulkRemoveFromTerm failed', err);
                showToast(err.response?.data?.message || 'Failed to remove students.', 'danger');
            }
        },
    };

    window.TermRegistrationManager = TermRegistrationManager;

    /* ══════════════════════════════════════════════════════════════
       SECTION 3 — EXAM ATTENDANCE SHEET
       ══════════════════════════════════════════════════════════════ */
    const ExamAttendanceManager = {
        filters: null,
        subjects: [],      // subjects for the class, each with its registered student_ids
        allStudents: [],   // every student registered in the class/term/session

        async load() {
            const classId   = document.getElementById('examClass').value;
            const termId    = document.getElementById('examTerm').value;
            const sessionId = document.getElementById('examSession').value;

            if (!classId || !termId || !sessionId) {
                showToast('Please select class, term and session.', 'warning');
                return;
            }
            this.filters = { class_id: classId, term_id: termId, session_id: sessionId };

            const btn = document.getElementById('loadExamBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ri-loader-4-line"></i> Loading…';

            try {
                const [stuRes, subRes] = await Promise.all([
                    axios.get('/students-in-term', { params: this.filters }),
                    axios.get('/students/exam-attendance/subjects', { params: this.filters }),
                ]);

                if (!stuRes.data.success) { showToast(stuRes.data.message || 'Failed to load students.', 'danger'); return; }

                this.allStudents = stuRes.data.students || [];
                this.renderSubjects(subRes.data.subjects || []);
                this.applySubjectFilter();

                document.getElementById('examCard').classList.remove('d-none');
                document.getElementById('examEmptyNote').classList.add('d-none');
            } catch (err) {
                console.error('[class-operations] exam load failed', err);
                showToast(err.response?.data?.message || 'Error loading data.', 'danger');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Load Students &amp; Subjects';
            }
        },

        renderSubjects(subjects) {
            this.subjects = subjects;
            const sel = document.getElementById('examSubjectTeacher');
            let html = '<option value="">Select Subject &amp; Teacher</option>';
            html += subjects.map(s =>
                `<option value="${s.id}">${escapeHtml(s.subject)} — ${escapeHtml(s.teacher)} (${(s.student_ids || []).length} registered)</option>`).join('');
            html += '<option value="manual">Other — enter manually…</option>';
            sel.innerHTML = html;
            this.toggleManual();
        },

        toggleManual() {
            const manual = document.getElementById('examSubjectTeacher').value === 'manual';
            document.querySelectorAll('.exam-manual').forEach(el => el.classList.toggle('d-none', !manual));
        },

        // Show only students registered for the chosen subject.
        // No subject / "Other — enter manually" shows the whole class.
        applySubjectFilter() {
            const st = document.getElementById('examSubjectTeacher').value;
            const subject = this.subjects.find(s => String(s.id) === st);
            if (!subject) {
                this.renderStudents(this.allStudents);
                return;
            }
            const allowed = new Set((subject.student_ids || []).map(String));
            this.renderStudents(
                this.allStudents.filter(s => allowed.has(String(s.student_id))),
                'No student in this class is registered for ' + subject.subject + '.'
            );
        },

        renderStudents(students, emptyMessage = 'No students registered for this class/term/session.') {
            // fullname is "Lastname Firstname Othername", so a plain sort gives alphabetical order
            const sorted = [...students].sort((a, b) =>
                (a.fullname || '').localeCompare(b.fullname || '', undefined, { sensitivity: 'base' }));

            document.getElementById('examCount').textContent = sorted.length;
            document.getElementById('examCheckAll').checked = true;

            const tbody = document.getElementById('examTableBody');
            if (!sorted.length) {
                tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-4">${escapeHtml(emptyMessage)}</td></tr>`;
                this.updateCount();
                return;
            }

            tbody.innerHTML = sorted.map((s, i) => `
                <tr>
                    <td><div class="form-check mb-0"><input class="form-check-input exam-checkbox" type="checkbox" value="${s.student_id}" checked></div></td>
                    <td>${i + 1}</td>
                    <td>${escapeHtml(s.admissionNo)}</td>
                    <td class="fw-semibold">${escapeHtml(s.fullname)}</td>
                </tr>`).join('');
            this.updateCount();
        },

        getSelectedIds() {
            return Array.from(document.querySelectorAll('.exam-checkbox:checked')).map(cb => cb.value);
        },

        updateCount() {
            document.getElementById('examSelectedCount').textContent = this.getSelectedIds().length;
        },

        generate() {
            const ids = this.getSelectedIds();
            const st  = document.getElementById('examSubjectTeacher').value;
            const subjectName = document.getElementById('examSubjectName').value.trim();

            if (!ids.length) { showToast('Select at least one student.', 'warning'); return; }
            if (!st)         { showToast('Select a subject & teacher.', 'warning'); return; }
            if (st === 'manual' && !subjectName) { showToast('Enter the subject name.', 'warning'); return; }

            const fields = {
                ...this.filters,
                subjectteacher_id: st === 'manual' ? '' : st,
                subject_name: subjectName,
                teacher_name: document.getElementById('examTeacherName').value.trim(),
                exam_title:   document.getElementById('examTitle').value.trim(),
                exam_date:    document.getElementById('examDate').value,
                start_time:   document.getElementById('examStartTime').value.trim(),
                duration:     document.getElementById('examDuration').value.trim(),
                venue:        document.getElementById('examVenue').value.trim(),
                extra_rows:   document.getElementById('examExtraRows').value || 0,
                // Signatories (empty string = leave the line blank on the PDF)
                supervisor_id:   document.getElementById('examSupervisor').value,
                invigilator_id:  document.getElementById('examInvigilator').value,
                exam_officer_id: document.getElementById('examOfficer').value,
            };

            const form = document.getElementById('examPdfForm');
            form.querySelectorAll('input:not([name="_token"])').forEach(i => i.remove());

            const add = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = name; input.value = value;
                form.appendChild(input);
            };
            Object.entries(fields).forEach(([k, v]) => add(k, v ?? ''));
            ids.forEach(id => add('student_ids[]', id));

            form.submit();   // opens the PDF in a new tab
        },
    };

    window.ExamAttendanceManager = ExamAttendanceManager;

    /* ══════════════════════════════════════════════════════════════
       SECTION 4 — STUDENTS IN TWO CLASSES
       ══════════════════════════════════════════════════════════════ */
    const ClassConflictManager = {
        sessionId: null,

        async load() {
            const sessionId = document.getElementById('conflictSession').value;
            const classId   = document.getElementById('conflictClass').value;
            if (!sessionId) { showToast('Please select a session.', 'warning'); return; }
            this.sessionId = sessionId;

            const btn = document.getElementById('loadConflictBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ri-loader-4-line"></i> Searching…';
            try {
                const res = await axios.get('/students/class-conflicts', { params: { session_id: sessionId, class_id: classId } });
                if (!res.data.success) { showToast(res.data.message || 'Failed to load.', 'danger'); return; }
                this.render(res.data.students || []);
                document.getElementById('conflictCard').classList.remove('d-none');
                document.getElementById('conflictEmptyNote').classList.add('d-none');
            } catch (err) {
                console.error('[class-operations] conflict load failed', err);
                showToast(err.response?.data?.message || 'Error loading data.', 'danger');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="ri-search-line me-1"></i>Find Students in Two Classes';
            }
        },

        render(students) {
            document.getElementById('conflictCount').textContent = students.length;
            document.getElementById('conflictCheckAll').checked = true;
            const tbody = document.getElementById('conflictTableBody');

            if (!students.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-success py-4"><i class="ri-checkbox-circle-line me-1"></i>No student is enrolled in more than one class for this selection.</td></tr>';
                return;
            }

            const termsText = (c) => {
                const parts = [];
                if (c.class_terms.length)   parts.push('class list: ' + c.class_terms.join(', '));
                if (c.current_terms.length) parts.push('term reg.: ' + c.current_terms.join(', '));
                return parts.join(' · ');
            };

            tbody.innerHTML = students.map(s => `
                <tr data-student="${s.student_id}">
                    <td><div class="form-check mb-0"><input class="form-check-input conflict-checkbox" type="checkbox" value="${s.student_id}" checked></div></td>
                    <td>${escapeHtml(s.admissionNo)}</td>
                    <td class="fw-semibold">${escapeHtml(s.fullname)}</td>
                    <td>${s.classes.map(c => `
                        <div class="mb-1">
                            <span class="badge bg-light text-dark border">${escapeHtml(c.class_name)}</span>
                            <small class="text-muted ms-1">${escapeHtml(termsText(c))}</small>
                            ${c.subjects ? `<small class="text-danger ms-1">${c.subjects} subject(s) registered</small>` : ''}
                        </div>`).join('')}
                    </td>
                    <td>
                        <select class="form-control form-control-sm conflict-keep">
                            ${s.classes.map(c => `<option value="${c.class_id}" ${c.class_id === s.suggested_class ? 'selected' : ''}>${escapeHtml(c.class_name)}</option>`).join('')}
                        </select>
                    </td>
                </tr>`).join('');
        },

        async resolve() {
            const items = Array.from(document.querySelectorAll('.conflict-checkbox:checked')).map(cb => {
                const row = cb.closest('tr');
                return { student_id: cb.value, keep_class_id: row.querySelector('.conflict-keep').value };
            });
            if (!items.length) { showToast('Select at least one student.', 'warning'); return; }

            const ok = await Swal.fire({
                title: 'Fix ' + items.length + ' student(s)?',
                html: 'Each student will be placed in the class you chose for <b>every term of this session</b>, and their entries in the other class will be removed. Subject registrations and scores are not changed.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, fix them',
            });
            if (!ok.isConfirmed) return;

            try {
                const res = await axios.post('/students/class-conflicts/resolve', { session_id: this.sessionId, items });
                showToast(res.data.message, res.data.success ? 'success' : 'warning');
                this.load();
            } catch (err) {
                console.error('[class-operations] conflict resolve failed', err);
                showToast(err.response?.data?.message || 'Error fixing students.', 'danger');
            }
        },
    };

    window.ClassConflictManager = ClassConflictManager;

    /* ══════════════════════════════════════════════════════════════
       EVENT BINDINGS
       ══════════════════════════════════════════════════════════════ */
    document.getElementById('loadRosterBtn')?.addEventListener('click', () => RosterManager.loadRoster());
    document.getElementById('loadTermRegBtn')?.addEventListener('click', () => TermRegistrationManager.loadRegistrations());
    document.getElementById('loadExamBtn')?.addEventListener('click', () => ExamAttendanceManager.load());
    document.getElementById('loadConflictBtn')?.addEventListener('click', () => ClassConflictManager.load());
    document.getElementById('conflictCheckAll')?.addEventListener('change', function () {
        document.querySelectorAll('.conflict-checkbox').forEach(cb => cb.checked = this.checked);
    });
    document.getElementById('examSubjectTeacher')?.addEventListener('change', () => {
        ExamAttendanceManager.toggleManual();
        ExamAttendanceManager.applySubjectFilter();
    });

    document.getElementById('rosterCheckAll')?.addEventListener('change', function () {
        document.querySelectorAll('.roster-checkbox').forEach(cb => cb.checked = this.checked);
        RosterManager.updateAssignTermButtonState();
    });

    document.getElementById('termRegCheckAll')?.addEventListener('change', function () {
        document.querySelectorAll('.term-reg-checkbox').forEach(cb => cb.checked = this.checked);
    });

    document.getElementById('examCheckAll')?.addEventListener('change', function () {
        document.querySelectorAll('.exam-checkbox').forEach(cb => cb.checked = this.checked);
        ExamAttendanceManager.updateCount();
    });

    // Row checkboxes are rendered dynamically, so listen at the document level
    // rather than rebinding one-by-one after every render.
    document.addEventListener('change', function (e) {
        if (e.target.classList.contains('roster-checkbox')) {
            RosterManager.updateAssignTermButtonState();
        }
        if (e.target.classList.contains('exam-checkbox')) {
            ExamAttendanceManager.updateCount();
        }
    });

    document.getElementById('assignTermModal')?.addEventListener('show.bs.modal', function () {
        document.getElementById('assignTermSelectedCount').textContent = RosterManager.getSelectedIds().length;
    });

    console.log('[class-operations] Initialized successfully.');
})();
</script>
@endsection