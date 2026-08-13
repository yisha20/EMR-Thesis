<div class="table-responsive-shell census-table-shell">
    <table class="table emr-data-table census-detail-table">
        <thead>
            <tr>
                <th class="census-date-column">Date / Time</th>
                <th class="census-patient-column">Patient</th>
                <th class="census-encounter-column">Encounter</th>
                <th class="census-service-column">Service</th>
                <th class="census-care-column">Care Provided</th>
                <th class="census-staff-column">Responsible Staff</th>
                <th class="census-status-column">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="census-date-column">
                        <strong>{{ $row['occurred_at']->format('M j, Y') }}</strong>
                        <small>{{ $row['occurred_at']->format('g:i A') }}</small>
                    </td>
                    <td class="census-patient-column">
                        <strong>{{ $row['patient_id'] }}</strong>
                        <small>{{ $row['patient_type'] }}</small>
                    </td>
                    <td class="census-encounter-column">
                        <strong>{{ $row['concern'] }}</strong>
                        <span class="census-meta-label">Triage: {{ $row['triage'] }}</span>
                    </td>
                    <td class="census-service-column"><strong>{{ $row['service'] }}</strong></td>
                    <td class="census-care-column">
                        <strong>{{ $row['action'] }}</strong>
                        <small>Outcome: {{ $row['outcome'] }}</small>
                    </td>
                    <td class="census-staff-column">
                        <span><b>Nurse:</b> {{ $row['nurse'] }}</span>
                        <span><b>Doctor:</b> {{ $row['doctor'] }}</span>
                    </td>
                    <td class="census-status-column">
                        <span class="complaint-status status-{{ \Illuminate\Support\Str::slug($row['status']) }}">{{ $row['status'] }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center py-4">No reportable encounters.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
