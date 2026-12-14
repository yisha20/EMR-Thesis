@extends('layouts.app')

@section('content')
<div class="card border-info patient-workspace-card">
    <div class="card-header border">
        <ul class="nav nav-tabs card-header-tabs">
            <li class="nav-item"><a class="nav-link active" href="{{ route('patients.index') }}">Patients</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('patients.create') }}">Add New Patient</a></li>
            @if(optional(auth()->user()->role)->name === 'Administrator')
                <li class="nav-item"><a class="nav-link" href="{{ route('patients.archive') }}">Archive</a></li>
            @endif
        </ul>
    </div>
    <div class="card-header border-info">
        <ul class="nav nav-tabs card-header-tabs"><li class="nav-item"><a class="nav-link active" href="{{ route('patients.index') }}">View Patient <span aria-hidden="true">&times;</span></a></li></ul>
    </div>
    <div class="card-body">
        @if (in_array(optional(auth()->user()->role)->name, ['Administrator', 'Nurse'], true))
            @if ($patient->isUnidentifiedEmergency())
                <a class="btn btn-primary mb-3" href="{{ route('patient-merges.create', $patient) }}">Identify / Link Patient</a>
            @endif
            @foreach ($reconciledSources as $source)
                <p><a href="{{ route('patients.show', $source) }}">Original intake profile &middot; {{ $source->temporary_identifier ?: $source->id_number ?: '#'.$source->id }}</a></p>
            @endforeach
            @if ($patient->profile_status === 'merged' && $patient->healthExaminationRecord)
                <p><a href="{{ route('patients.edit', $patient) }}">Open original profile and health examination</a></p>
            @endif
        @endif
        @php
            $patientFullName = trim($patient->first_name . ' ' . $patient->middle_name . ' ' . $patient->last_name);
            $patientValue = function ($value) {
                $value = trim((string) $value);
                return $value !== '' ? e($value) : '<em>Not Provided</em>';
            };
            $patientDetails = [
                ['label' => 'Home Address', 'value' => $patient->home_address],
                ['label' => 'Present Address', 'value' => $patient->present_address],
                ['label' => 'Civil Status', 'value' => $patient->civil_status ?: optional(optional($patient->patientAccount)->user)->civil_status],
                ['label' => 'Gender', 'value' => $patient->gender],
                ['label' => 'Age', 'value' => $patient->age],
                ['label' => 'Birth Date', 'value' => $patient->birthdate ? $patient->birthdate->format('F j, Y') : null],
                ['label' => 'College / Department', 'value' => \App\Support\College::display($patient->college_department)],
                ['label' => 'Phone Number', 'value' => $patient->phone_number],
                ['label' => 'Email Address', 'value' => $patient->email ?: optional(optional($patient->patientAccount)->user)->email],
            ];
        @endphp

        <div class="patient-overview-layout">
            <aside class="patient-overview-card">
                <div class="profile-card-accent"></div>
                <div class="profile-avatar-wrap"><img src="{{ $patient->avatar ?? asset('img/no_avatar.jpg') }}" alt="{{ $patientFullName }}" class="profile-avatar" onerror="this.onerror=null;this.src='{{ asset('img/no_avatar.jpg') }}';"></div>
                <h2>{{ $patientFullName }}</h2>
                <strong>ID No. {{ $patient->id_number ?: 'Not Provided' }}</strong>
                <a href="{{ route('medical-records.show', $patient->id) }}" class="btn btn-info patient-record-button"><i class="fa fa-folder-open"></i><span>View Medical Record</span></a>
            </aside>

            <section class="patient-overview-details">
                <div class="profile-details-header"><div><p class="eyebrow">Patient folder</p><h2>Patient Overview</h2></div></div>
                <div class="patient-overview-grid">
                    @foreach($patientDetails as $detail)
                        <div class="profile-data-item"><span>{{ strtoupper($detail['label']) }}</span><strong>{!! $patientValue($detail['value']) !!}</strong></div>
                    @endforeach
                </div>
            </section>
        </div>

        <section class="card mt-3">
            <div class="card-body d-flex align-items-center justify-content-between flex-wrap">
                <div><p class="eyebrow mb-1">Patient-submitted record</p><h2 class="h5 mb-1">Health Assessment</h2><span>{{ $latestAssessment ? 'Version '.$latestAssessment->version.' - '.str_replace('_', ' ', ucfirst($latestAssessment->status)) : 'No health assessment has been submitted.' }}</span></div>
                @if($latestAssessment)<a class="btn btn-info" href="{{ route('patient.assessment.staff', $latestAssessment) }}"><i class="fa fa-file-text-o"></i> View Health Assessment</a>@endif
            </div>
        </section>
    </div>
</div>
@endsection
