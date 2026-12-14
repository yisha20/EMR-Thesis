<section class="dashboard-panel assessment-summary-card">
    <div class="dashboard-panel-header">
        <div><p class="eyebrow">Clinical context</p><h2>Health Assessment Summary</h2></div>
        @if ($healthSummary)
            <div class="assessment-summary-actions">
                <a class="btn btn-sm btn-light" href="{{ route('patient.assessment.staff', $healthSummary) }}">Open Full Health Assessment</a>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('health-assessments.pdf', $healthSummary) }}">Download PDF</a>
            </div>
        @endif
    </div>
    @if($isDental && $criticalDentalFlags)
        @include('student.staff.partials.clinical-warning', [
            'title' => 'Potential urgent dental condition.',
            'description' => 'Immediate clinical evaluation is recommended. This alert is not a diagnosis.',
        ])
    @endif
    @if($healthSummary)
        @php($allergyText=$healthSummary->medicalHistories->filter(function($item){return strpos($item->condition,'Allergies') === 0;})->pluck('notes')->filter()->implode(', '))
        @if($allergyText)
            @include('student.staff.partials.clinical-warning', ['title' => 'Known Allergy Alert', 'description' => $allergyText])
        @endif
        <dl class="assessment-summary-list">
            <dt>Assessment status</dt><dd>{{str_replace('_',' ',ucfirst($healthSummary->status))}}</dd>
            <dt>Assessment date</dt><dd>{{optional($healthSummary->submitted_at)->format('d M Y') ?: 'Not provided'}}</dd>
            <dt>Known allergies</dt><dd>{{$allergyText ?: ($healthSummary->medicalHistories->pluck('condition')->contains('Allergies') ? 'Reported' : 'None reported')}}</dd>
            <dt>Current medications</dt><dd>{{$healthSummary->medications->pluck('medication')->implode(', ') ?: 'None reported'}}</dd>
            <dt>Past medical history</dt><dd>{{$healthSummary->medicalHistories->pluck('condition')->implode(', ') ?: 'None reported'}}</dd>
            <dt>Family history</dt><dd>{{$healthSummary->familyHistories->pluck('condition')->implode(', ') ?: 'None reported'}}</dd>
            <dt>Social history</dt><dd>Smoking: {{data_get($healthSummary,'social_history.smoking_status','Not reported')}}; Alcohol: {{data_get($healthSummary,'social_history.drinks_alcohol','Not reported')}}</dd>
            @if(optional($complaint->patientAccount)->patient_type==='dependent')<dt>Registered dependents</dt><dd>{{optional($complaint->patientAccount)->dependents ? $complaint->patientAccount->dependents->count() : 0}}</dd>@endif
        </dl>
    @else
        <p class="text-muted px-3 pb-3 mb-0">No digital health assessment is linked to this patient.</p>
    @endif
</section>
