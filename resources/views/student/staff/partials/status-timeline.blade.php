<section class="dashboard-panel status-timeline-panel">
    <div class="dashboard-panel-header"><div><p class="eyebrow">Workflow status</p><h2>Status Timeline</h2></div></div>
    <div class="status-step-list">
        @foreach ($timelineSteps as $step)
            <article class="status-step {{ $step['done'] ? 'is-complete' : '' }} {{ $step['current'] ? 'is-current' : '' }}">
                <span aria-hidden="true"><i class="fa {{ $step['done'] ? 'fa-check' : 'fa-circle-o' }}"></i></span>
                <strong>{{ $step['label'] }}</strong>
                <small>{{ $step['current'] ? 'Current' : ($step['done'] ? 'Completed' : 'Pending') }}</small>
            </article>
        @endforeach
    </div>

    @php
        $activity = $complaint->statusLogs->map(function ($log) {
            return ['label' => $log->to_status, 'actor' => $log->changedBy, 'time' => $log->created_at];
        })->concat($complaint->queues->flatMap(function ($queue) {
            return $queue->logs->map(function ($log) use ($queue) {
                return [
                    'label' => $queue->ticket_number . ' · ' . ucfirst($log->to_status),
                    'actor' => $log->actor,
                    'time' => $log->created_at,
                ];
            });
        }))->sortByDesc('time');
    @endphp
    <details class="timeline-audit">
        <summary>Activity history ({{ $activity->count() }})</summary>
        <div class="compact-audit-list">
            <article><strong>Submitted</strong><small>{{ $complaint->submitted_at->format('M j, Y g:i A') }}</small></article>
            @forelse ($activity as $event)
                <article><strong>{{ $event['label'] }}</strong><small>{{ optional($event['actor'])->fullName() ?: 'System' }} &bull; {{ $event['time']->format('M j, Y g:i A') }}</small></article>
            @empty
                <p class="activity-empty">No status changes recorded.</p>
            @endforelse
        </div>
    </details>
</section>
