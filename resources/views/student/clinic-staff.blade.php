@extends('layouts.app')

@push('css')
<style>.clinic-directory-page{max-width:1280px;margin:0 auto}.clinic-directory-back{display:inline-flex;align-items:center;gap:8px;margin:0 0 18px;padding:9px 14px;border:1px solid #acd3ea;border-radius:9px;background:#fff;color:#164c6d;font-weight:700;text-decoration:none}.clinic-directory-back:hover{background:#eaf5fb;color:#123b56;text-decoration:none}</style>
@endpush

@section('content')
<div class="student-dashboard student-portal-page clinic-directory-page">
    <a href="{{ route('student.dashboard') }}" class="clinic-directory-back"><i class="fa fa-arrow-left"></i> Back to Dashboard</a>
    <section class="section-heading"><p class="eyebrow">Clinic team</p><h1>Available Clinic Staff</h1><span>Current clinic personnel available to assist patients.</span></section>
    @include('includes.clinic-staff-cards')
</div>
@endsection
