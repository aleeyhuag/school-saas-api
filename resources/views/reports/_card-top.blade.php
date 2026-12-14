@if(!($isApproved ?? false))
    <div class="draft-banner">DRAFT — this term's results have not yet been approved/published</div>
@endif

<table class="header">
    <tr>
        <td style="width: 70px;">
            @if($schoolLogoDataUri)
                <img src="{{ $schoolLogoDataUri }}" class="logo">
            @endif
        </td>
        <td>
            <div class="school-name">{{ $school->name }}</div>
            <div class="school-meta">
                {{ $school->address }}
                @if($school->phone) &middot; {{ $school->phone }} @endif
                @if($school->email) &middot; {{ $school->email }} @endif
            </div>
        </td>
        @if(!empty($studentPhoto))
            <td style="width: 64px; text-align: right;">@include('reports._student-photo')</td>
        @endif
    </tr>
</table>

<div class="title">{{ $cardTitle ?? 'Student Report Card' }}</div>

<table class="info-table">
    <tr>
        <td class="info-label">Student Name</td>
        <td><strong>{{ $student->full_name }}</strong></td>
        <td class="info-label">Admission No.</td>
        <td>{{ $student->admission_number }}</td>
    </tr>
    <tr>
        <td class="info-label">Class</td>
        <td>{{ $student->schoolClass->full_name }}</td>
        <td class="info-label">Term</td>
        <td>{{ $term->name }} — {{ $term->academicSession->name }}</td>
    </tr>
</table>
