@extends('layouts.app')

@section('content')
<div class="dashboard-wrap">
    <div class="dashboard-heading"><h1>Medical Documents</h1></div>
    <nav class="document-filters" aria-label="Document type">
        @foreach (['prescriptions' => 'Prescriptions', 'certificates' => 'Medical Certificates', 'legacy' => 'Legacy Certificates'] as $type => $label)
            <a href="{{ route('student.prescriptions.index', ['type' => $type]) }}" class="btn {{ $documentType === $type ? 'btn-primary' : 'btn-light' }}" @if ($documentType === $type) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="prescription-history-grid" aria-label="Issued documents">
        @forelse ($documents as $document)
            @php
                $certificate = $documentType === 'certificates';
                $previewLabel = $documentType === 'legacy' ? 'Medical Certificate' : 'Prescription';
                $panelId = 'student-prescription-' . $document->id;
            @endphp
            <article class="dashboard-panel prescription-history-card prescription-summary-card">
                <div class="prescription-accent" aria-hidden="true"><i class="fa {{ $certificate ? 'fa-file-text-o' : 'fa-medkit' }}"></i></div>
                <div class="prescription-summary-body">
                    <div class="prescription-history-card-heading">
                        <div>
                            <span>{{ $certificate ? $document->certificate_number : $document->prescription_number }}</span>
                            <h2>{{ $certificate ? $document->purpose_label : $document->summary }}</h2>
                        </div>
                        <span class="student-status-pill is-reviewed">Issued</span>
                    </div>
                    <dl class="prescription-summary-grid">
                        <div><dt>Doctor</dt><dd>{{ optional($document->doctor)->fullName() ?: 'Unavailable' }}</dd></div>
                        <div><dt>Issue date</dt><dd>{{ optional($certificate ? $document->issue_date : $document->created_at)->format('M j, Y') ?: 'Unavailable' }}</dd></div>
                        @if (!$certificate && $documentType !== 'legacy' && optional($document->consultation)->diagnosis)
                            <div><dt>Diagnosis</dt><dd>{{ $document->consultation->diagnosis }}</dd></div>
                        @endif
                    </dl>
                    <div class="prescription-history-actions">
                        @if ($certificate)
                            <a class="btn btn-primary btn-sm" href="{{ route('medical-certificates.show', $document) }}">View Medical Certificate</a>
                        @else
                            <button type="button" class="btn btn-primary btn-sm" data-prescription-toggle="{{ $panelId }}" aria-expanded="false" aria-controls="{{ $panelId }}">View {{ $previewLabel }}</button>
                        @endif
                    </div>
                </div>
                @unless ($certificate)
                    @include('prescriptions.inline-panel', ['prescription' => $document, 'panelId' => $panelId, 'previewLabel' => $previewLabel, 'canExport' => true, 'canDownload' => (bool) $document->pdf_path])
                @endunless
            </article>
        @empty
            @include('includes.empty-state', ['title' => 'No documents in this category.', 'message' => 'Issued documents will appear here when available.', 'icon' => 'fa-file-text-o'])
        @endforelse
    </section>
    <div class="pagination justify-content-center">{{ $documents->links() }}</div>
</div>
@endsection
