@extends('layouts.app')

@section('content')
<section class="section-heading">
    <p class="eyebrow">Clinic staff</p>
    <h1>MSU-IIT Office Clinic Team</h1>
    <span>Professional staff directory for medical, administrative, and patient support.</span>
</section>

@php($clinicStaff = $staff)
@include('includes.clinic-staff-cards')
@endsection
