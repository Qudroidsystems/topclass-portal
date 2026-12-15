<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Class Results - {{ $metadata['class_name'] }} - {{ $metadata['session'] }} - {{ $metadata['term'] }}</title>
    <style>
        /* Page margin = the white gap between the paper edge and the frame border.
           NOTE: do not use a bare `* { margin:0 }` reset — in dompdf it also wipes this
           @page margin and the border ends up touching the paper edge. */
        @page {
            margin: 7mm;
        }

        /* Basic reset and font setup */
        body, body * {
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11px;
            line-height: 1.4;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
            text-align: center;
        }

        .student-section {
            width: 190mm;
            max-height: 283mm;
            page-break-after: always;
            background: #ffffff;
            border: 3px double #000000;
            margin: 0 auto;
            padding: 12px;
            position: relative;
            overflow: hidden;
            text-align: left;
        }

        .student-section:last-child {
            page-break-after: avoid;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                text-align: center;
            }

            .student-section {
                width: 190mm;
                max-height: 287mm;
                margin: 0 auto;
                padding: 10mm;
                page-break-after: always;
                text-align: left;
            }

            .student-section:last-child {
                page-break-after: avoid;
            }
        }


        /* ── Full-page centred frame (one per student) ──
           A table is used so the content can be vertically centred inside the
           frame: equal white space above and below. 192mm wide leaves an even
           gap left/right; 275mm is the tallest that is safe on A4 with the 7mm
           page margin (anything taller risks a 2nd blank page). */
        .page-wrap { page-break-after: always; width: 192mm; margin: 0 auto; }
        .page-wrap.last { page-break-after: avoid; }
        table.page-frame {
            width: 192mm;
            border: 3px double #000000;
            border-collapse: separate;
            border-spacing: 0;
        }
        td.page-cell {
            height: 275mm;
            vertical-align: middle;
            text-align: left;
            padding: 2mm 5mm;
        }

        /* Many subjects (more than 14) → tighter rows so it still fits one page */
        table.page-frame.dense .result-table tbody td { padding-top: 1px; padding-bottom: 1px; font-size: 9px; }
        table.page-frame.dense .report-title { margin: 4px 0; padding: 5px 16px; }

        .fraction {
            display: inline-block;
            font-family: Arial, sans-serif;
            font-size: 8px;
            text-align: center;
            font-weight: bold;
        }

        .fraction .numerator {
            border-bottom: 2px solid #333;
            padding: 0 3px;
            display: block;
        }

        .fraction .denominator {
            padding-top: 3px;
            display: block;
        }

        span.text-dot-space2 {
            border-bottom: 1px dotted #666;
            display: inline-block;
            min-height: 14px;
            font-weight: bold;
            font-size: 12px;
            width: 150px;
        }

        .school-name1 {
            font-size: 22px;
            font-weight: 700;
            color: #1e3a8a;
            text-align: center;
        }

        .school-name2 {
            font-size: 22px;
            font-weight: 900;
            color: #000000;
            text-align: left;
            margin: 1px 0;
            line-height: 1.2;
        }

        .school-logo {
            width: 100px;
            height: 70px;
            border: 0px solid #1e40af;
            border-radius: 1px;
            overflow: hidden;
            text-align: center;
        }

        .header-divider {
            width: 100%;
            height: 2px;
            background: #1e40af;
            margin: 4px 0;
        }

        .header-divider2 {
            width: 100%;
            height: 1px;
            background: #64748b;
            margin: 2px 0;
        }

        .report-title {
            background: #111827;
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 700;
            text-align: center;
            margin: 8px 0;
        }

        .header {
            margin-bottom: 6px;
        }

        .header-table {
            width: 100%;
            table-layout: fixed;
        }

        .header-table td {
            vertical-align: middle;
            padding: 0;
        }

        .header-img {
            width: 100%;
            height: 100%;
            border-radius: 1px;
        }

        .school-motto, .school-address, .school-website, .school-email {
            font-size: 11px;
            font-weight: 900;
            color: #000000;
            margin: 1px 0;
            text-align: left;
            line-height: 1.2;
        }

        .student-info-section {
            margin-bottom: 4px;
        }

        .result-details {
            font-size: 10px;
            font-weight: 800;
            color: #000000;
        }

        .info-value {
            font-size: 11px;
            font-weight: 900;
            color: #000000;
        }

        .rd1, .rd2, .rd3, .rd4, .rd5, .rd6, .rd7, .rd8, .rd9, .rd10 {
            border-bottom: 2px dotted #6b7280;
            margin-left: 6px;
            min-width: 60px;
            display: inline-block;
            font-weight: 800;
            padding-bottom: 1px;
            font-size: 9px;
            color: #000000;
        }

        .photo-frame {
            border: 3px solid #090909;
            border-radius: 8px;
            overflow: hidden;
            background: white;
            padding: 2px;
            width: 80px;
            height: 100px;
            margin: 0 auto;
            text-align: center;
        }

        .photo-frame img {
            width: 100%;
            height: 100%;
        }

        .result-table table {
            width: 100%;
            border: 2px solid #000000;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .result-table thead th {
            background: #0d1a3d;
            color: white;
            font-weight: 800;
            border: 1px solid #000000;
            padding: 6px 3px;
            text-align: center;
            font-size: 8px;
        }

        .result-table thead th:nth-child(3),
        .result-table thead th:nth-child(4),
        .result-table thead th:nth-child(5) {
            width: 30px;
        }

        .result-table thead th:nth-child(6) {
            width: 60px;
        }

        .result-table thead th:nth-child(8) {
            width: 50px;
        }

        .result-table tbody tr {
            font-weight: 800;
        }

        .result-table tbody td {
            border: 1px solid #000000;
            padding: 3px 3px;
            text-align: center;
            font-size: 10px;
            background: white;
            font-weight: 900;
        }

        .result-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }

        .result-table tbody td.subject-name {
            text-align: left !important;
            font-weight: 600;
        }

        .highlight-red {
            color: #dc2626 !important;
            font-weight: 900;
        }

        .highlight-bold {
            font-weight: 900 !important;
        }

        .grade-display {
            background: #fbbf24;
            color: white;
            border-radius: 10px;
            padding: 6px;
            text-align: center;
            margin-bottom: 8px;
        }

        .grade-display span {
            font-size: 9px;
            font-weight: 600;
            margin: 0 4px;
        }

        .remarks-table {
            width: 100%;
            border: 2px solid #000000;
            border-collapse: collapse;
            margin-bottom: 4px;
        }

        .remarks-table td {
            border: 1px solid #000000;
            padding: 8px;
            background: white;
            vertical-align: top;
        }

        .remarks-table .h6 {
            color: #050505;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 12px;
        }

        /* Full-width dotted underline for remarks */
        .full-width-dots {
            display: block;
            width: 100%;
            border-bottom: 1px dotted #666;
            min-height: 18px;
            padding: 4px 0 8px 0;
            font-weight: bold;
            font-size: 12px;
            line-height: 1.5;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .principal-remark {
            min-height: 60px;
        }

        .promotion-status {
            font-weight: 900 !important;
            margin-left: 5px;
            font-size: 10px !important;
        }

        /* Promotion status color classes */
        .promotion-status.promotion-promoted {
            color: #1e40af !important;
            font-weight: 900 !important;
        }

        .promotion-status.promotion-repeat {
            color: #dc2626 !important;
            font-weight: 900 !important;
        }

        .promotion-status.promotion-parents {
            color: #dc2626 !important;
            font-weight: 900 !important;
        }

        .promotion-status.promotion-default {
            color: #6b7280 !important;
            font-weight: 900 !important;
        }

        .footer-section {
            background: #f1f5f9;
            border-radius: 6px;
            padding: 8px;
            border: 1px solid #cbd5e1;
            text-align: center;
            margin-top: 6px;
        }

        .h5 {
            font-size: 9px;
            font-weight: bold;
            margin-bottom: 4px;
            color: #047857;
        }

        .student-info-table {
            width: 100%;
            margin-bottom: 4px;
            table-layout: fixed;
        }

        .student-info-table td {
            padding: 1px;
            vertical-align: top;
        }

        .footer-layout-table {
            width: 100%;
        }

        .footer-layout-table td {
            padding: 3px;
            text-align: center;
        }

        .info-row {
            margin-bottom: 2px;
            line-height: 1.2;
        }

        .info-row .result-details {
            margin-right: 4px;
        }

        .info-row.students-count {
            margin-top: 2px;
        }

        .text-center {
            text-align: center;
        }

        .font-bold {
            font-weight: 900;
        }

        .text-primary {
            color: #02175e;
        }

        .student-section-inner {
            width: 100%;
            height: auto;
        }

        .powered-by {
            font-size: 12px;
            color: #000000;
            font-weight: 700;
            margin-top: 6px;
        }

        .abs-text {
            color: #f59e0b !important;
            font-weight: bold;
        }

        .zero-text {
            color: #dc2626 !important;
            font-weight: bold;
        }
    </style>
</head>
<body>
    @php
        // Date the result is issued — chosen on the index page and sent by the
        // controller as $issuedDate (Carbon). Falls back to tomorrow if missing
        // (e.g. the mobile-app route that doesn't pass one).
        $issuedDateFormatted = ($issuedDate ?? now()->addDay())->format('jS F, Y');
    @endphp

    @foreach ($allStudentData as $index => $studentData)
        @php
            $isFirstTerm = ($studentData['termid'] ?? 1) == 1;
            $isDense     = count($studentData['scores'] ?? []) > 14;
            $schoolInfo  = $studentData['schoolInfo'] ?? null;
            $student     = $studentData['students'] && $studentData['students']->isNotEmpty() ? $studentData['students']->first() : null;
            $profile     = $studentData['studentpp'] && $studentData['studentpp']->isNotEmpty() ? $studentData['studentpp']->first() : null;

            // schoolterm/schoolsession are Eloquent models in the current controller
            // (the former controller stored plain strings here) — unwrap them once.
            $termName    = is_object($studentData['schoolterm'] ?? null) ? ($studentData['schoolterm']->term ?? 'NO INFO') : ($studentData['schoolterm'] ?? 'NO INFO');
            $sessionName = is_object($studentData['schoolsession'] ?? null) ? ($studentData['schoolsession']->session ?? 'NO INFO') : ($studentData['schoolsession'] ?? 'NO INFO');

            // Promotion status now comes from PromotionEvaluator: 'promotionStatusValue'
            // is the machine key (promoted/trial/see_principal/repeated/awaiting),
            // 'promotion_label' is the human-readable text to display.
            // Only show a verdict when Term Management marks this term as the promotion term.
            $isPromoTerm = (bool) ($studentData['promotion_result']['is_promotional_term'] ?? false);
            $promoKey    = $studentData['promotionStatusValue'] ?? null;
            $promoLabel  = $studentData['promotion_label'] ?? ($studentData['promotion_result']['reason'] ?? 'Not applicable for this term');
            $statusClass = match ($promoKey) {
                'promoted'      => 'promotion-promoted',
                'trial'         => 'promotion-repeat',
                'repeated'      => 'promotion-repeat',
                'see_principal' => 'promotion-parents',
                default         => 'promotion-default',
            };
        @endphp
        <div class="page-wrap {{ $loop->last ? 'last' : '' }}">
        <table class="page-frame {{ $isDense ? 'dense' : '' }}"><tr><td class="page-cell">
            <div class="student-section-inner">
                <!-- Header Section -->
                <div class="header">
                    <table class="header-table">
                        <tr>
                            <td width="25%">
                                <div class="school-logo">
                                    <img class="header-img" src="{{ $studentData['school_logo_base64'] ?? '' }}" alt="School Logo">
                                </div>
                            </td>
                            <td width="50%">
                                <div class="info-row">
                                     <p class="school-name2">{{ $schoolInfo->school_name ?? 'TOPCLASS COLLEGE' }}</p>
                                </div>
                                <div class="info-row">
                                    <span class="result-details">Motto:</span>
                                    <span class="info-value font-bold">{{ $schoolInfo->school_motto ?? 'Developing the total child' }}</span>
                                </div>
                                <div class="info-row">
                                    <span class="result-details">Address:</span>
                                    <span class="info-value font-bold">{{ $schoolInfo->school_address ?? '39, Okegbala Street, Ondo.' }}</span>
                                </div>
                                <div class="info-row">
                                    <span class="result-details">Phone:</span>
                                    <span class="info-value font-bold">{{ $schoolInfo->school_phone ?? '+234806 770 6684' }}</span>
                                </div>
                                <div class="info-row">
                                    <span class="result-details">Email:</span>
                                    <span class="info-value font-bold">{{ $schoolInfo->school_email ?? 'info@topclasscollege.ng' }}</span>
                                </div>
                                <div class="info-row">
                                    <span class="result-details">Website:</span>
                                    <span class="info-value font-bold">{{ $schoolInfo->school_website ?? 'https://topclasscollege.ng' }}</span>
                                </div>
                            </td>
                            <td width="25%">
                                <div class="photo-frame">
                                    <img src="{{ $studentData['student_image_base64'] ?? '' }}" alt="{{ $student->fname ?? 'Student' }}'s picture">
                                </div>
                            </td>
                        </tr>
                    </table>
                    <div class="header-divider"></div>
                    <div class="header-divider2"></div>
                    <div class="report-title">{{ strtoupper($termName) }} {{ strtoupper($sessionName) }} ACADEMIC SESSION TERMINAL PROGRESS REPORT</div>
                </div>

                <!-- Student Information Section -->
                <div class="student-info-section">
                    <table class="student-info-table">
                        <tr>
                            <td width="100%">
                                @if ($student)
                                    <table style="width: 100%; table-layout: fixed;">
                                        <tr>
                                            <td width="41%">
                                                <div class="info-row">
                                                    <span class="result-details">Name:</span>
                                                    <span class="info-value font-bold">{{ strtoupper($student->lastname ?? 'NO INFO') }} {{ $student->fname ?? '' }} {{ $student->othername ?? '' }}</span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">Session:</span>
                                                    <span class="info-value font-bold">{{ $sessionName }}</span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">Term:</span>
                                                    <span class="info-value font-bold">{{ $termName }}</span>
                                                </div>
                                            </td>
                                            <td width="29%">
                                                <div class="info-row">
                                                    <span class="result-details">Class:</span>
                                                    <span class="info-value font-bold">{{ $studentData['schoolclass']->schoolclass ?? 'NO INFO' }} {{ $studentData['schoolclass']->arms->arm ?? '' }}</span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">DOB:</span>
                                                    <span class="info-value font-bold">
                                                        @php
                                                            $dob = $student->dateofbirth ?? null;
                                                            $formattedDob = 'NO INFO';
                                                            if ($dob) {
                                                                try {
                                                                    if (is_numeric($dob)) {
                                                                        $unixTimestamp = ($dob - 25569) * 86400;
                                                                        $formattedDob = date('jS F, Y', $unixTimestamp);
                                                                    } else {
                                                                        $formattedDob = \Carbon\Carbon::parse($dob)->format('jS F, Y');
                                                                    }
                                                                } catch (\Exception $e) {
                                                                    $formattedDob = $dob;
                                                                }
                                                            }
                                                        @endphp
                                                        {{ $formattedDob }}
                                                    </span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">Adm No:</span>
                                                    <span class="info-value font-bold">{{ $student->admissionNo ?? 'NO INFO' }}</span>
                                                </div>
                                            </td>
                                            <td width="30%">
                                                <div class="info-row">
                                                    <span class="result-details">Sex:</span>
                                                    <span class="info-value font-bold">{{ $student->gender ?? 'NO INFO' }}</span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">Date School Opened:</span>
                                                    <span class="info-value font-bold">
                                                        @php
                                                            $dateSchoolOpened = $schoolInfo->date_school_opened ?? null;
                                                            $formattedDateSchoolOpened = 'NO INFO';
                                                            if ($dateSchoolOpened) {
                                                                try {
                                                                    $formattedDateSchoolOpened = \Carbon\Carbon::parse($dateSchoolOpened)->format('jS F, Y');
                                                                } catch (\Exception $e) {
                                                                    $formattedDateSchoolOpened = $dateSchoolOpened;
                                                                }
                                                            }
                                                        @endphp
                                                        {{ $formattedDateSchoolOpened }}
                                                    </span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="result-details">Times School Opened:</span>
                                                    <span class="info-value font-bold">{{ $schoolInfo->no_of_times_school_opened ?? 'NO INFO' }}</span>
                                                </div>
                                                <div class="info-row students-count">
                                                    <span class="result-details">Students in Class:</span>
                                                    <span class="info-value font-bold">{{ $studentData['numberOfStudents'] ?? 'NO INFO' }}</span>
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                @else
                                    <div class="info-row">
                                        <span class="result-details">No student data available.</span>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Results Table -->
                <div class="result-table">
                    <table>
                        <thead>
                            <tr>
                                <th></th>
                                <th>Subjects</th>
                                <th>a</th>
                                <th>b</th>
                                <th>c</th>
                                <th>d</th>
                                <th>e</th>
                                <th>f</th>
                                @if(!$isFirstTerm)
                                    <th>g</th>
                                    <th>h</th>
                                @endif
                                <th>{{ $isFirstTerm ? 'g' : 'i' }}</th>
                                <th>{{ $isFirstTerm ? 'h' : 'j' }}</th>
                                <th>{{ $isFirstTerm ? 'i' : 'k' }}</th>
                            </tr>
                            <tr>
                                <th>S/N</th>
                                <th>Subjects</th>
                                <th>T1</th>
                                <th>T2</th>
                                <th>T3</th>
                                <th>
                                    <div class="fraction">
                                        <div class="numerator">a+b+c</div>
                                        <div class="denominator">3</div>
                                    </div>
                                </th>
                                <th>Term Exams</th>
                                <th>
                                    <div class="fraction">
                                        <div class="numerator">d+e</div>
                                        <div class="denominator">2</div>
                                    </div>
                                </th>
                                @if(!$isFirstTerm)
                                    <th>B/F</th>
                                    <th>
                                        <div class="fraction">
                                            <div class="numerator">f+g</div>
                                            <div class="denominator">2</div>
                                        </div>
                                    </th>
                                @endif
                                <th>Grade</th>
                                <th>PSN</th>
                                <th>Class Avg</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($studentData['scores'] as $idx => $score)
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td class="subject-name">{{ $score->subject_name ?? 'NO INFO' }}</td>

                                    <!-- T1 - ca1_display -->
                                    <td class="@if($score->ca1_display == '0') zero-text @elseif($score->ca1_display == 'ABS') abs-text @elseif(is_numeric($score->ca1_display) && $score->ca1_display < 50) highlight-red @endif">
                                        {{ $score->ca1_display ?? '-' }}
                                    </td>

                                    <!-- T2 - ca2_display -->
                                    <td class="@if($score->ca2_display == '0') zero-text @elseif($score->ca2_display == 'ABS') abs-text @elseif(is_numeric($score->ca2_display) && $score->ca2_display < 50) highlight-red @endif">
                                        {{ $score->ca2_display ?? '-' }}
                                    </td>

                                    <!-- T3 - ca3_display -->
                                    <td class="@if($score->ca3_display == '0') zero-text @elseif($score->ca3_display == 'ABS') abs-text @elseif(is_numeric($score->ca3_display) && $score->ca3_display < 50) highlight-red @endif">
                                        {{ $score->ca3_display ?? '-' }}
                                    </td>

                                    <!-- Column d - ca_average -->
                                    <td class="@if(is_numeric($score->ca_average) && $score->ca_average < 50) highlight-red @endif">
                                        {{ $score->ca_average ?? '-' }}
                                    </td>

                                    <!-- Column e - exam_display -->
                                    <td class="@if($score->exam_display == '0') zero-text @elseif($score->exam_display == 'ABS') abs-text @elseif(is_numeric($score->exam_display) && $score->exam_display < 50) highlight-red @endif">
                                        {{ $score->exam_display ?? '-' }}
                                    </td>

                                    <!-- Column f = (d+e)/2 -->
                                    <td class="@if(is_numeric($score->f_score) && $score->f_score < 50) highlight-red @endif">
                                        {{ $score->f_score ?? '-' }}
                                    </td>

                                    @if(!$isFirstTerm)
                                        {{-- Column g = B/F --}}
                                        <td class="@if($score->bf_display == '0') zero-text @elseif($score->bf_display == 'ABS') abs-text @elseif(is_numeric($score->bf_display) && $score->bf_display < 50) highlight-red @endif">
                                            {{ $score->bf_display ?? '-' }}
                                        </td>
                                        {{-- Column h = Cumulative = (f+g)/2 --}}
                                        <td class="@if(is_numeric($score->cum_score) && $score->cum_score < 50) highlight-red @endif">
                                            {{ $score->cum_score ?? '-' }}
                                        </td>
                                    @endif

                                    {{-- Grade --}}
                                    <td class="@if(in_array($score->grade ?? '', ['F', 'F9', 'E', 'E8'])) highlight-red @endif">
                                        {{ $score->grade ?? '-' }}
                                    </td>
                                    <td>{{ $score->position_formatted ?? '-' }}</td>
                                    <td>{{ $score->class_average ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $isFirstTerm ? 12 : 14 }}" class="text-center">No scores available.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if(collect($studentData['scores'] ?? [])->contains(fn($sc) => in_array('ABS', [$sc->ca1_display ?? null, $sc->ca2_display ?? null, $sc->ca3_display ?? null, $sc->exam_display ?? null], true)))
                        <div style="font-size:8px;margin-top:2px;"><span class="abs-text">ABS</span> = Absent (scored as 0)</div>
                    @endif
                </div>

                <!-- Remarks Section -->
                <table class="remarks-table">
                    <tbody>
                        <tr>
                            <td width="50%">
                                <div class="h6">Class Teacher's Remark Signature/Date</div>
                                <div class="full-width-dots">
                                    {{ $profile ? ($profile->classteachercomment ?? 'NO INFO') : 'NO INFO' }}
                                </div>
                            </td>
                            <td width="50%">
                                <div class="h6">Guidance Counselor's Remark Signature/Date</div>
                                <div class="full-width-dots">
                                    {{ $profile ? ($profile->guidancescomment ?? 'NO INFO') : 'NO INFO' }}
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2">
                                <div class="h6">Principal's Remark{{ $isPromoTerm ? ' & Promotion Status' : '' }}</div>
                                <div class="full-width-dots principal-remark">
                                    {{ $profile ? ($profile->principalscomment ?? 'NO INFO') : 'NO INFO' }}
                                    @if ($isPromoTerm)
                                        <br><br>
                                        <span class="promotion-status {{ $statusClass }}">
                                            PROMOTION STATUS: {{ $promoLabel }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Footer Section -->
                <div class="footer-section">
                    <table class="footer-layout-table">
                        <tr>
                            <td>
                                <span class="font-bold">This Result was issued on  </span>
                                <span class="text-dot-space2"> {{ $issuedDateFormatted }}</span>

                                <span class="font-bold">and collected by</span>
                                <span class="">.......................................</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="font-bold text-primary">Next Term Begins:</span>
                                <span class="text-dot-space2">
                                    @php
                                        $nextTermBegins = $schoolInfo->date_next_term_begins ?? null;
                                        $formattedNextTermBegins = $nextTermBegins ? \Carbon\Carbon::parse($nextTermBegins)->format('jS F, Y') : '........................';
                                    @endphp
                                    {{ $formattedNextTermBegins }}
                                </span>
                            </td>
                        </tr>
                    </table>
                    <div class="powered-by">Powered by Qudroid Systems | <a href="https://qudroids.com/" style="color:#000000;text-decoration:none;">https://qudroids.com/</a> | +2349057522004</div>
                </div>
            </div>
        </td></tr></table>
        </div>
    @endforeach
</body>
</html>
