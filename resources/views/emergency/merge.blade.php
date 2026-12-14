@extends('layouts.app')

@section('content')
@php
    $identifying = $patient->isUnidentifiedEmergency();
@endphp
<div class="dashboard-wrap">
    <section class="dashboard-panel identity-review">
        <div class="dashboard-panel-header"><h1>{{ $identifying ? 'Identify / Link Patient' : 'Merge Provisional Record' }}</h1></div>
        <div class="identity-meta"><strong>{{ $patient->temporary_identifier ?: $patient->id_number }}</strong><span class="complaint-status status-pending">{{ $identifying ? 'Unidentified' : 'Provisional' }}</span></div>

        @if (session('success'))
            <p class="alert alert-success" role="status">{{ session('success') }}</p>
        @endif
        @foreach ($errors->all() as $error)
            <p class="alert alert-danger" role="alert">{{ $error }}</p>
        @endforeach

        @if ($identifying)
            <form method="POST" action="{{ route('patient-merges.search', $patient) }}" class="identity-search workflow-form">
                @csrf
                <div class="form-group">
                    <label for="student-id">Official student ID</label>
                    <input class="form-control" id="student-id" name="student_id" value="{{ $identifier ?? old('student_id') }}" autocomplete="off" maxlength="80" required>
                </div>
                <button class="btn btn-primary" data-submit-loading="Searching…">Search</button>
                <a class="btn btn-light" href="{{ $cancelUrl }}">Cancel</a>
            </form>

            @if (isset($target))
                <section class="identity-match">
                    <div class="dashboard-panel-header"><h2>Verify the student’s identity</h2><span class="emr-status-badge active">Verified profile</span></div>
                    <dl>
                        <dt>Student ID</dt><dd>{{ $identifier }}</dd>
                        <dt>Name</dt><dd>{{ trim($target->first_name.' '.$target->middle_name.' '.$target->last_name) }}</dd>
                        <dt>Birth date on file</dt><dd>{{ optional($target->birthdate)->format('M j, Y') ?: 'Unavailable' }}</dd>
                        <dt>Department</dt><dd>{{ $target->college_department ?: 'Unavailable' }}</dd>
                    </dl>
                    @php
                        $birthDateConflict = $patient->birthdate && $target->birthdate
                            && !$patient->birthdate->isSameDay($target->birthdate);
                        $nameConflict = $patient->first_name !== 'Unknown' && $patient->last_name !== 'Emergency Patient'
                            && strcasecmp(trim($patient->first_name.' '.$patient->last_name), trim($target->first_name.' '.$target->last_name)) !== 0;
                        $idConflict = $patient->id_number && $patient->id_number !== $patient->temporary_identifier
                            && strcasecmp($patient->id_number, $identifier) !== 0;
                    @endphp
                    @if ($birthDateConflict || $nameConflict || $idConflict)
                        <div class="alert alert-warning" role="alert">
                            <div>
                                <strong>Review differences before linking.</strong>
                                @if ($birthDateConflict)<div>Intake birth date: {{ $patient->birthdate->format('M j, Y') }}</div>@endif
                                @if ($nameConflict)<div>Intake name: {{ $patient->first_name }} {{ $patient->last_name }}</div>@endif
                                @if ($idConflict)<div>Intake ID: {{ $patient->id_number }}</div>@endif
                                <p class="mb-0">Check official identification or cancel if the identity is uncertain.</p>
                            </div>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('patient-merges.store', $patient) }}">
                        @csrf
                        <input type="hidden" name="confirmation" value="{{ $confirmation }}">
                        <label class="d-block"><input type="checkbox" name="identity_confirmed" value="1" required> I verified this student’s identity and reviewed any differences.</label>
                        <button class="btn btn-primary" data-submit-loading="Linking patient…">Confirm and Link Patient</button>
                        <a class="btn btn-light" href="{{ $cancelUrl }}">Cancel</a>
                    </form>
                </section>
            @elseif (isset($matches))
                <div class="alert alert-warning" role="status">
                    @if ($matches->count() > 1)
                        More than one verified record matches this ID. Review the records before linking.
                    @elseif ($accountStatus === 'pending')
                        A student account matches this ID and is awaiting verification. Continue emergency care and search again after verification.
                    @elseif ($accountStatus === 'missing_profile')
                        A verified student account matches this ID. Ask the student to submit their health assessment from their existing account to establish a permanent profile. If a profile already exists, reconcile the account and profile before linking.
                    @elseif ($accountStatus === 'ambiguous')
                        Multiple student accounts match this ID. Reconcile the accounts before linking.
                    @elseif ($accountStatus === 'unavailable')
                        A student account matches this ID, but its account or linked profile is unavailable for verification. Continue care and review the records.
                    @else
                        No verified patient record matches this student ID, and no student portal account was found. Continue emergency care and link the encounter once a verified record is available.
                    @endif
                </div>
                @if (isset($pendingAccount))
                    <section class="identity-match">
                        <h2>Verify Student Account</h2>
                        <p>{{ optional($pendingAccount->user)->fullName() }}</p>
                        <form method="POST" action="{{ route('patient-merges.verify-student', [$patient, $pendingAccount]) }}" class="workflow-form">
                            @csrf
                            <div class="form-group">
                                <label for="official-id">ID number from official university identification</label>
                                <input class="form-control" id="official-id" name="official_id" maxlength="80" autocomplete="off" required>
                            </div>
                            <label class="d-block"><input type="checkbox" name="university_id_checked" value="1" required> I checked the official university identification in person and verified it belongs to this student and matches the registered account.</label>
                            <button class="btn btn-primary" data-submit-loading="Verifying…">Verify Student Account</button>
                        </form>
                    </section>
                @endif
                @if ($matches->isEmpty() && !$accountStatus)
                    <p>When the student can register, have them use the university student registration page from their own device. Return here after their account is verified.</p>
                    <label for="registration-address">Student registration address</label>
                    <input id="registration-address" class="form-control" readonly value="{{ rtrim(config('app.url'), '/') . route('student.register', ['type' => 'student'], false) }}">
                @endif
            @endif
        @else
            <p>Compare official ID, birth date and contact details, or verified documents before merging.</p>
            <form method="POST" action="{{ route('patient-merges.store', $patient) }}">
                @csrf
                <div class="form-group"><label for="target-patient">Verified target patient record number</label><input id="target-patient" name="target_patient_id" type="number" class="form-control" required></div>
                <div class="form-group"><label for="matching-evidence">Matching evidence</label><select id="matching-evidence" name="matching_evidence" class="form-control" required><option value="id_number">Matching ID number</option><option value="birth_date_and_contact">Birth date and contact number</option><option value="staff_verified_documents">Staff-verified documents</option></select></div>
                <div class="form-group"><label for="merge-notes">Confirmation notes</label><textarea id="merge-notes" name="notes" class="form-control" required></textarea></div>
                <button class="btn btn-primary" data-submit-loading="Merging…">Merge Provisional Record</button>
                <a class="btn btn-light" href="{{ $cancelUrl }}">Cancel</a>
            </form>
        @endif
    </section>
</div>
@endsection
