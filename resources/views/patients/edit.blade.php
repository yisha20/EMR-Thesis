@extends('layouts.app')

@section('content')
    

    <div class="card border-info patient-form-card">
        <header class="card-header patient-edit-heading">
            <div>
                <h1>Edit Patient Profile and History</h1>
                <p>{{ $patient->first_name }} {{ $patient->last_name }}</p>
            </div>
            <div class="document-filters">
                @if ($assessment)
                    <a class="btn btn-light" href="{{ route('patient.assessment.staff', $assessment) }}">Review Patient-Submitted Assessment</a>
                @endif
                <a class="btn btn-light" href="{{ route('patients.show', $patient) }}">Back to Profile</a>
            </div>
        </header>

        <div class="card-body">
            <div class="patient-workspace-container">
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                        </ul>
                    </div>
                @endif
                @if ($message = Session::get('success'))
                    <div class="alert alert-success alert-block">
                        <button type="button" class="close" data-dismiss="alert">×</button>	
                        <strong>{{ $message }}</strong>
                    </div>
                @endif

                <form action="{{ route('patients.update', $patient->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="patient-form-shell form-layout">
                        <aside class="patient-photo-panel">
                            <div class="patient-photo-frame">
                                <img src="{{ $patient->avatar ?? '/img/no_avatar.jpg' }}" alt="Patient avatar preview" id="profileDisplay" class="patient-form-avatar">
                            </div>
                            <label for="profileImage" class="patient-photo-upload">
                                <i class="fa fa-upload"></i>
                                <span>Upload Patient Photo</span>
                            </label>
                            <input id="profileImage" name="avatar" type="file" class="patient-photo-input" accept="image/*" onchange="displayImage(this)">
                        </aside>

                        <section class="patient-form-fields">
                            <div class="patient-form-grid form-fields-grid">
                                    <div class="form-group">
                                        <label for="idnum">ID Number:</label>
                                        <input type="text" autocomplete="off" name="id_number" class="form-control" id="idnum" placeholder="ID Number *" value="{{ $patient->id_number }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="first_name">First Name:</label>
                                        <input id="first_name" autocomplete="off" name="first_name" type="text" class="form-control" placeholder="First Name *" value="{{ $patient->first_name }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="middle_name">Middle Name:</label>
                                        <input id="middle_name" autocomplete="off" name="middle_name" type="text" class="form-control"  placeholder="Middle Name *" value="{{ $patient->middle_name }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="last_name">Last Name:</label>
                                        <input id="last_name" autocomplete="off" name="last_name" type="text" class="form-control" placeholder="Last Name *" value="{{ $patient->last_name }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="hadd">Home Address:</label>
                                        <input id="home_address" autocomplete="off" name="home_address" type="text" class="form-control"  placeholder="Home Address *" value="{{ $patient->home_address }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="padd">Present Address:</label>
                                        <input id="present_address" autocomplete="off" name="present_address" type="text" class="form-control"  placeholder="Present Address *" value="{{ $patient->present_address }}" />
                                    </div>
                                    <div class="form-group">
                                        <label><input type="checkbox" id="same_address"> Present address is the same as home address</label>
                                    </div>
                                    <div class="form-group">
                                        <label for="email">Email Address:</label>
                                        <input id="email" autocomplete="email" name="email" type="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $patient->email ?: optional(optional($patient->patientAccount)->user)->email) }}" />
                                        @error('email')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="mt-3">Gender:</label>
                                        <div class="form-check patient-gender-options">
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" class="custom-control-input"  id="malegender" name="gender" {{ $patient->gender == 'male' ? 'checked' : '' }} value="male">
                                                <label class="custom-control-label" for="malegender">Male</label>
                                            </div>   
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" class="custom-control-input " id="femalegender" name="gender" {{ $patient->gender == 'female' ? 'checked' : '' }} value="female">
                                                <label class="custom-control-label" for="femalegender">Female</label>
                                                <br>
                                            </div> 
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="age">Age:</label>
                                        <input id="age" type="number" name="age" class="form-control" placeholder="Age *" value="{{ $patient->age }}" />
                                    </div>
                                    <div class="form-group">
                                        <label for="bdate">Birth Date:</label>
                                        <input id="bdate" type="date" class="form-control @error('birthdate') is-invalid @enderror" name="birthdate" placeholder="Birth Date *" value="{{ old('birthdate', $patient->birthdate ? $patient->birthdate->format('Y-m-d') : '') }}" />
                                        @error('birthdate')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
                                    </div>
                                    <div class="form-group">
                                        <label for="civil_status">Civil Status:</label>
                                        <select name="civil_status" id="civil_status"
                                            class="form-control @error('civil_status') is-invalid @enderror">
                                            <option class="hidden" @if(!$patient->civil_status) selected @endif disabled>Civil Status</option>
                                                <option value="Single" @if($patient->civil_status == 'Single') selected @endif>Single</option>
                                                <option value="Married" @if($patient->civil_status == 'Married') selected @endif>Married</option>
                                                <option value="Widowed" @if($patient->civil_status == 'Widowed') selected @endif>Widowed</option>
                                                <option value="Separated" @if($patient->civil_status == 'Separated') selected @endif>Separated</option>
                                                <option value="In certain cases" @if($patient->civil_status == 'In certain cases') selected @endif>In certain cases</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="cd">College/Department:</label>
                                        <select id="cd" class="form-control" name="college_department">
                                        <option class="hidden"  selected disabled>College/Department</option>
                                        @if(isset($patient->college_department))
                                        <option selected>{{ $patient->college_department }}</option>
                                        @endif
                                        <option>OPD/DEPENDENT</option>
                                        <option>SCHOOL OF GRADUATE STUDIES</option>
                                        <option>COLLEGE OF EDUCATION</option>
                                        <option>COLLEGE OF NURSING</option>
                                        <option>CSM GRADUATE PROGRAMS</option>
                                        <option>COLLEGE OF BUSINESS ADMINISTRATION AND ACCOUNTANCY</option>
                                        <option>COLLEGE OF SCIENCE AND MATHEMATICS</option>
                                        <option>COLLEGE OF ARTS AND SOCIAL SCIENCE</option>
                                        <option>SCHOOL OF ENGINEERING TECHNOLOGY</option>
                                        <option>COLLEGE OF ENGINEERING AND TECHNOLOGY</option>
                                        <option>COLLEGE OF COMPUTER STUDIES</option>
                                        <option>ACCOUNTING SECTION</option>
                                        <option>ADMISSION OFFICE</option>
                                        <option>BUDGET OFFICE</option>
                                        <option>CASHIERING SECTION</option>
                                        <option>CULTURAL DEVELOPMENT OFFICE</option>
                                        <option>DEPARTMENT OF STUDENTS AFFAIRS</option>
                                        <option>DEPARTMENT OF TECHNOLOGY APPLICATION AND PROMOTION</option>
                                        <option>GUIDANCE OFFICE</option>
                                        <option>HUMAN RESOURCE MNGT. DIVISION</option>
                                        <option>ICTC-COMPUTER FACILITIES ANS SUPPORT SERVICES/option>
                                        <option>INSTITUTE LIBRARY</option>
                                        <option>INSTITUTE SECRETARY</option>
                                        <option>INTEGRATED DEVELOPMENTAL SCHOOL</option>
                                        <option>INTERNAL AUDIT SERVICES UNIT</option>
                                        <option>MANILA INFORMATION AND LIAISON OFFICE</option>
                                        <option>MEDICAL SERVICES</option>
                                        <option>MSU-IIT CENTER FOR eLEARNING</option>
                                        <option>NSTP UNIT</option>
                                        <option>OFFICE FOR ALUMNI RELATIONS AND REPLACEMENT</option>
                                        <option>OFFICE OF THE BAC SECRETARIAT</option>
                                        <option>OFFICE OF THE CHANCELLOR</option>
                                        <option>OFFICE OF THE VICE CHANCELLOR</option>
                                        <option>OFFICE OF THE VICE CHANCELLOR FOR ADMINISTRATION AND FINANCE</option>
                                        <option>OFFICE OF THE VICE CHANCELLOR FOR PLANNING AND DEVELOPMENT</option>
                                        <option>OFFICE OF THE VICE CHANCELLOR FOR RESEARCH AND EXTENSION</option>
                                        <option>PHYSICAL PLANT DIVISION</option>
                                        <option>PROPERTY AND SUPPLY OFFICE</option>
                                        <option>PURCHASING OFFICE</option>
                                        <option>REGISTRAR OFFICE</option>
                                        <option>SPORTS DEVELOPMENT OFFICE</option>
                                        <option>N/A</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="phonenum">Phone Number:</label>
                                        <input id="phonenum" autocomplete="off" type="text"  class="form-control" name="phone_number" value="{{ $patient->phone_number }}" />
                                    </div>
                            </div>
                        </section>
                    </div>


                            {{--row2--}}
                            <div class="row justify-content-center align-items-center">
                                <div class="form-group">
                                    <div class="border border-info mt-3 tab-card medical-history-layout mr-10">
                                        <div class="border-info card-header tab-card-header medical-history-nav">
                                            <ul class="nav nav-tabs card-header-tabs medical-history-tabs" id="myTab" role="tablist">
                                                <li class="nav-item">
                                                <a class="nav-link active" id="one-tab" data-toggle="tab" href="#one" role="tab" aria-controls="One" aria-selected="true">Past Medical History</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="two-tab" data-toggle="tab" href="#two" role="tab" aria-controls="Two" aria-selected="false">Family History</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="three-tab" data-toggle="tab" href="#three" role="tab" aria-controls="Three" aria-selected="false">Social History</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="four-tab" data-toggle="tab" href="#four" role="tab" aria-controls="Four" aria-selected="false">Physical Examination</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="five-tab" data-toggle="tab" href="#five" role="tab" aria-controls="Five" aria-selected="false">Vital Signs</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="six-tab" data-toggle="tab" href="#six" role="tab" aria-controls="Six" aria-selected="false">Nursing Intervention</a>
                                                </li>
                                                <li class="nav-item">
                                                <a class="nav-link" id="seven-tab" data-toggle="tab" href="#seven" role="tab" aria-controls="Seven" aria-selected="false">Assessment</a>
                                                </li>
                                            </ul>
                                        </div>

                                        <div class="tab-content medical-history-content" id="myTabContent">
                                            {{--Tab1--}}
                                            <div class="tab-pane fade show active p-3" id="one" role="tabpanel" aria-labelledby="one-tab">
                                                <div class="row">
                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <div class="form-check">
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Allergies') ? 'checked' : '' }} value="Allergies"> <span>Allergies</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Amoebiasis') ? 'checked' : '' }} value="Amoebiasis"> <span>Amoebiasis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Anemia') ? 'checked' : '' }} value="Anemia"> <span>Anemia</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Arthritis') ? 'checked' : '' }} value="Arthritis"> <span>Arthritis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Back and Joints Pains') ? 'checked' : '' }} value="Back and Joints Pains"> <span>Back and Joints Pains</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Bone Fracture') ? 'checked' : '' }} value="Bone Fracture"> <span>Bone Fracture</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Breast mass/lump') ? 'checked' : '' }}  value="Breast mass/lump"> <span>Breast mass/lump</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Chest Pains') ? 'checked' : '' }} value="Chest Pains"> <span>Chest Pains</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Chicken Pox') ? 'checked' : '' }} value="Chicken Pox"> <span>Chicken Pox</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Diabetes Mellitus') ? 'checked' : '' }} value="Diabetes Mellitus"> <span>Diabetes Mellitus</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Epilepsy') ? 'checked' : '' }}  value="Epilepsy"> <span>Epilepsy</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Eye or Ear Problem') ? 'checked' : '' }} value="Eye or Ear Problem"> <span>Eye or Ear Problem</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Gallbladder Stone') ? 'checked' : '' }} value="Gallbladder Stone"> <span>Gallbladder Stone</span></label>
                                                            </div>   
                                                        </div>
                                                    </div>

                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <div class="form-check">
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Goiter') ? 'checked' : '' }} value="Goiter"> <span>Goiter</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Gout') ? 'checked' : '' }} value="Gout"> <span>Gout</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Hemorrhoids') ? 'checked' : '' }} value="Hemorrhoids"> <span>Hemorrhoids</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Hepatitis: A/B/C') ? 'checked' : '' }} value="Hepatitis: A/B/C"> <span>Hepatitis: A/B/C</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Hyperacidity/Ulcer') ? 'checked' : '' }} value="Hyperacidity/Ulcer"> <span>Hyperacidity/Ulcer</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Hypertension') ? 'checked' : '' }} value="Hypertension"> <span>Hypertension</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Kidney/Bladder Stones') ? 'checked' : '' }} value="Kidney/Bladder Stones"> <span>Kidney/Bladder Stones</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Loss of Conciousness') ? 'checked' : '' }} value="Loss of Conciousness"> <span>Loss of Conciousness</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Measles') ? 'checked' : '' }} value="Measles"> <span>Measles</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Mumps') ? 'checked' : '' }} value="Mumps"> <span>Mumps</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Pneumonia') ? 'checked' : '' }} value="Pneumonia"> <span>Pneumonia</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Prostate Problems') ? 'checked' : '' }} value="Prostate Problems"> <span>Prostate Problems</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Seizure') ? 'checked' : '' }} value="Seizure"> <span>Seizure</span></label>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <div class="form-check">
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Sinusitis/Allergic rhinitis') ? 'checked' : '' }} value="Sinusitis/Allergic rhinitis"> <span>Sinusitis/Allergic rhinitis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Skin Disorders') ? 'checked' : '' }} value="Skin Disorders"> <span>Skin Disorders</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('STI/HIV') ? 'checked' : '' }} value="STI/HIV"> <span>STI/HIV</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Stroke') ? 'checked' : '' }} value="Stroke"> <span>Stroke</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Surgery/Injury') ? 'checked' : '' }} value="Surgery/Injury"> <span>Surgery/Injury</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Thyroid Problems') ? 'checked' : '' }} value="Thyroid Problems"> <span>Thyroid Problems</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Tonsillitis') ? 'checked' : '' }} value="Tonsillitis"> <span>Tonsillitis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('Tuberculosis') ? 'checked' : '' }} value="Tuberculosis"> <span>Tuberculosis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('UTI') ? 'checked' : '' }} value="UTI"> <span>UTI</span></label>
                                                                <label class="history-option"><input type="checkbox" name="pastmedical_history[]" {{ $patient->hasPastMedicalHistory('others') ? 'checked' : '' }} value="others"> <span>Others: </span></label>
                                                                <input style= "margin-left: 2%" autocomplete="off" type="text" id="others" name="past_medical_history_others" value="{{ $patient->healthExaminationRecord->past_medical_history_others }}">
                                                                <br><br>       
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                @if (strtolower((string) $patient->gender) === 'female' || $patient->getLastMenstrualPeriod() || $patient->getMenstrualPattern())
                                                <div class="row">
                                                        <div class="col text-center">
                                                            <label for="last-menstrual-period">Last Menstrual Period</label>
                                                            <input class="ml-auto mr-auto mt-2 form-control mb-5 col-sm-5" value="{{ $patient->getLastMenstrualPeriod() }}" 
                                                            type="date" id="last-menstrual-period" name="last_menstrual_period">
                                                        </div>
                                                        <div class="col text-center">
                                                            <p class="font-weight-bold">Menstrual Pattern</p>
                                                            <div class="custom-control custom-radio custom-control-inline">
                                                                <input type="radio" class="custom-control-input" id="mp1" name="menstrual_pattern" {{ $patient->getMenstrualPattern() == 'regular' ? 'checked' : '' }} value="regular">
                                                                <label class="custom-control-label mt-2" for="mp1">Regular</label>
                                                            </div>   
                                                            <div class="custom-control custom-radio custom-control-inline">
                                                                <input type="radio" class="custom-control-input" id="mp2" name="menstrual_pattern" {{ $patient->getMenstrualPattern() == 'irregular' ? 'checked' : '' }} value="irregular">
                                                                <label class="custom-control-label" for="mp2">Irregular</label>
                                                                <br>
                                                            </div> 
                                                        </div>
                                                </div>         
                                                @endif
                                            </div> {{--end /div tab1--}}


                                            {{--tab2--}}
                                            <div class="tab-pane fade p-3" id="two" role="tabpanel" aria-labelledby="two-tab">
                                                <div class="row">
                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <div class="form-check">
                                                                <p>Do you have a close relative (parent/grandparents/siblings) who have been diagnosed of:</p>

                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('High Blood Pressure') ? 'checked' : '' }} value="High Blood Pressure"> <span>High Blood Pressure</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Tuberculosis') ? 'checked' : '' }} value="Tuberculosis"> <span>Tuberculosis</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Heart Disease') ? 'checked' : '' }} value="Heart Disease"> <span>Heart Disease</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Asthma') ? 'checked' : '' }} value="Asthma"> <span>Asthma</span></label>
                                                                <br>
                                                            </div> 
                                                        </div>       
                                                    </div>
                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <div class="form-check">
                                                                <br><br><br>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Diabetes') ? 'checked' : '' }} value="Diabetes"> <span>Diabetes</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Allergies') ? 'checked' : '' }} value="Allergies"> <span>Allergies</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Cancer') ? 'checked' : '' }} value="Cancer"> <span>Cancer</span></label>
                                                                <label class="history-option"><input type="checkbox" name="family_history[]" {{ $patient->hasFamilyHistory('Others') ? 'checked' : '' }} value="Others"> <span>Other:</span></label>
                                                                <input style= "margin-left: 2%" type="text" name="family_history_others" value="{{ $patient->healthExaminationRecord->family_history_others }}">
                                                                <br>
                                                            </div>
                                                        </div>
                                                    </div>   
                                                </div>         
                                            </div> {{--end /div2--}}

                                            {{--tab3--}}
                                            <div class="tab-pane fade p-3" id="three" role="tabpanel" aria-labelledby="three-tab">
                                                <div class="row">
                                                    <div class="col text-left" style= "margin-left: 14%">
                                                        <div class="form-group">
                                                            <h6><br>1. Do you Smoke? </h6>
                                                            <div class="form-check">
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_smoking']))
                                                                    <input type="radio" class="custom-control-input" id="choice1" name="is_smoking" {{ ($socialHistory['is_smoking'] ?? '') == 'No' ? 'checked' : '' }} value="No">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice1" name="is_smoking" value="No">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice1">No</label>
                                                                </div>
                                                            </div>
                                                            <div class="form-check">   
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_smoking']))
                                                                    <input type="radio" class="custom-control-input" id="choice2" name="is_smoking" {{ ($socialHistory['is_smoking'] ?? '') == 'Yes' ? 'checked' : '' }} value="Yes">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice2" name="is_smoking" value="Yes">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice2">Yes</label>
                                                                    <br>
                                                                </div>
                                                            </div> 


                                                            <h6><br>If yes, how many packs?</h6>
                                                            <input class="form-control mb-3 col-sm-8" autocomplete="off" type="number" value="{{ $socialHistory['packs_smoked'] ?? '' }}"  name="packs_smoked">
                                                            <h6> <br> 2. Do you drink alcohol (beer/liquer)? </h6>
                                                            <div class="form-check">
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_drinking_beer']))
                                                                    <input type="radio" class="custom-control-input" id="choice1a" name="is_drinking_beer" {{ ($socialHistory['is_drinking_beer'] ?? '') == 'No' ? 'checked' : '' }} value="No">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice1a" name="is_drinking_beer" value="No">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice1a">No</label>
                                                                </div> 
                                                            </div>
                                                            <div class="form-check">
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_drinking_beer']))
                                                                    <input type="radio" class="custom-control-input" id="choice2a" name="is_drinking_beer" {{ ($socialHistory['is_drinking_beer'] ?? '') == 'Yes' ? 'checked' : '' }} value="Yes">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice2a" name="is_drinking_beer" value="Yes">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice2a">Yes</label>
                                                                </div> 
                                                            </div>

                                                            <div class="form-group">
                                                                <label for="sel1"><h6><br>If yes, how frequent?</h6></label>
                                                                <select class="form-control col-sm-8" id="sel1" name="drinking_frequency">
                                                                <option class="hidden"  selected disabled>Please Choose:</option>
                                                                @if(isset($socialHistory['drinking_frequency']))
                                                                <option {{ ($socialHistory['drinking_frequency'] ?? '') == 'Seldom' ? 'selected' : '' }}>Seldom</option>
                                                                <option {{ ($socialHistory['drinking_frequency'] ?? '') == 'Occasional' ? 'selected' : '' }}>Occasional</option>
                                                                @else
                                                                <option>Seldom</option>
                                                                <option>Occasional</option>
                                                                @endif
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>   

                                                    <div class="col text-left">
                                                        <div class="form-group">
                                                            <h6> <br> 3. Do you take medication at present? </h6>
                                                            <div class="form-check">
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_taking_medication']))
                                                                    <input type="radio" class="custom-control-input" id="choice3a" name="is_taking_medication" {{ ($socialHistory['is_taking_medication'] ?? '') == 'No' ? 'checked' : '' }} value="No">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice3a" name="is_taking_medication" value="No">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice3a">No</label>
                                                                </div> 
                                                            </div>
                                                            <div class="form-check">
                                                                <div class="custom-control custom-radio ">
                                                                    @if(isset($socialHistory['is_taking_medication']))
                                                                    <input type="radio" class="custom-control-input" id="choice3b" name="is_taking_medication" {{ ($socialHistory['is_taking_medication'] ?? '') == 'Yes' ? 'checked' : '' }} value="Yes">
                                                                    @else
                                                                    <input type="radio" class="custom-control-input" id="choice3b" name="is_taking_medication" value="Yes">
                                                                    @endif
                                                                    <label class="custom-control-label" for="choice3b">Yes</label>
                                                                </div>
                                                            </div>
                                                            <h6> <br> If yes, please indicate below</h6>

                                                            @foreach(($socialHistory['medications'] ?? []) as $key => $medication)
                                                            {{ $key+1 }}. <input type="text" class="form-control col-sm-8" name="medications[]" autocomplete="off" value="{{ $medication }}"><br>
                                                            @endforeach
                                                            </ol>

                                                        </div>
                                                    </div>     
                                                </div>             
                                            </div><br> {{--end /div3--}}

                                            {{--tab4--}}
                                            <div class="tab-pane fade p-3" id="four" role="tabpanel" aria-labelledby="four-tab">
                                                <div class="table-responsive-md table-responsive-shell">
                                                    <div class="row">
                                                        <div class="col text-left table-responsive-md">
                                                            <p class="register-heading text-center">(To be accomplished by physician)</p>
                                                            <table class="table table-bordered data-table medical-history-table">
                                                                <thead>
                                                                    <tr>
                                                                    <th></th>
                                                                    <th></th>
                                                                    <th>Normal</th>
                                                                    <th>Abnormal</th>
                                                                    <th>Remarks</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <form>
                                                                        <tr>
                                                                            <td>
                                                                                <td>Skin</td>
                                                                                <td><input type="radio" name="skin_status" {{ ($physicalExamination['skin_status'] ?? '') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                                <td><input type="radio" name="skin_status" {{ ($physicalExamination['skin_status'] ?? '') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                                <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $physicalExamination['skin_remarks'] ?? '' }}" name="skin_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Head / Neck / Scalp</td>
                                                                            <td><input  type="radio" name="head_status" {{ ($physicalExamination['head_status'] ?? '') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="head_status" {{ ($physicalExamination['head_status'] ?? '') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $physicalExamination['head_remarks'] ?? '' }}" name="head_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Eyes</td>
                                                                            <td><input  type="radio" name="eyes_status" {{ ($physicalExamination['eyes_status'] ?? '') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="eyes_status" {{ ($physicalExamination['eyes_status'] ?? '') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $physicalExamination['eyes_remarks'] ?? '' }}" name="eyes_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Ears/Nose/Throat</td>
                                                                            <td><input  type="radio" name="ears_status" {{ ($physicalExamination['ears_status'] ?? '') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="ears_status" {{ ($physicalExamination['ears_status'] ?? '') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $physicalExamination['ears_remarks'] ?? '' }}" name="ears_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Nose/Sinuses</td>
                                                                            <td><input  type="radio" name="nose_status" {{ $patient->getPEAttr('nose_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="nose_status" {{ $patient->getPEAttr('nose_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('nose_remarks') }}" name="nose_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Mouth/Throat</td>
                                                                            <td><input  type="radio" name="mouth_status" {{ $patient->getPEAttr('mouth_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="mouth_status" {{ $patient->getPEAttr('mouth_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('mouth_remarks') }}" name="mouth_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Neck, LN, Thyroid</td>
                                                                            <td><input  type="radio" name="neck_status" {{ $patient->getPEAttr('neck_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="neck_status" {{ $patient->getPEAttr('neck_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('neck_remarks') }}" name="neck_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Chest-Breast-Axilla</td>
                                                                            <td><input  type="radio" name="chest_status" {{ $patient->getPEAttr('chest_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="chest_status" {{ $patient->getPEAttr('chest_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('chest_rearks') }}" name="chest_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Lungs</td>
                                                                            <td><input type="radio" name="lungs_status" {{ $patient->getPEAttr('lungs_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="lungs_status" {{ $patient->getPEAttr('lungs_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('lungs_remarks') }}" name="lungs_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Heart</td>
                                                                            <td><input  type="radio" name="heart_status" {{ $patient->getPEAttr('heart_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="heart_status" {{ $patient->getPEAttr('heart_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('heart_remarks') }}" name="heart_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Abdomen</td>
                                                                            <td><input  type="radio" name="abdomen_status" {{ $patient->getPEAttr('abdomen_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="abdomen_status" {{ $patient->getPEAttr('abdomen_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('abdomen_remarks') }}" name="abdomen_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Back, Flank</td>
                                                                            <td><input  type="radio" name="back_status" {{ $patient->getPEAttr('back_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="back_status" {{ $patient->getPEAttr('back_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('back_remarks') }}" name="back_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Anus-rectum</td>
                                                                            <td><input  type="radio" name="anus_status" {{ $patient->getPEAttr('anus_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="anus_status" {{ $patient->getPEAttr('anus_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('anus_remarks') }}" name="anus_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>GU system</td>
                                                                            <td><input  type="radio" name="gu_system_status" {{ $patient->getPEAttr('gu_system_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="gu_system_status" {{ $patient->getPEAttr('gu_system_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('gu_system_remarks') }}" name="gu_system_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Inguinals, Genitals</td>
                                                                            <td><input  type="radio" name="genitals_status" {{ $patient->getPEAttr('genitals_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="genitals_status" {{ $patient->getPEAttr('genitals_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('genitals_remarks') }}" name="genitals_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Reflexes</td>
                                                                            <td><input  type="radio" name="reflexes_status" {{ $patient->getPEAttr('reflexes_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="reflexes_status" {{ $patient->getPEAttr('reflexes_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('reflexes_remarks') }}" name="reflexes_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Extremities</td>
                                                                            <td><input type="radio" name="extremities_status" {{ $patient->getPEAttr('extremities_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="extremities_status" {{ $patient->getPEAttr('extremities_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('extremities_remarks') }}" name="extremities_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Neurologic</td>
                                                                            <td><input  type="radio" name="neurologic_status" {{ $patient->getPEAttr('neurologic_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="neurologic_status" {{ $patient->getPEAttr('neurologic_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('neurologic_remarks') }}" name="neurologic_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Endocrine</td>
                                                                            <td><input  type="radio" name="endocrine_status" {{ $patient->getPEAttr('endocrine_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="endocrine_status" {{ $patient->getPEAttr('endocrine_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('endocrine_remarks') }}" name="endocrine_remarks"></td>
                                                                            </td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td>
                                                                            <td>Others</td>
                                                                            <td><input  type="radio" name="others_status" {{ $patient->getPEAttr('others_status') == 'normal' ? 'checked' : '' }} value="normal"></td>
                                                                            <td><input type="radio" name="others_status" {{ $patient->getPEAttr('others_status') == 'abnormal' ? 'checked' : '' }} value="abnormal"></td>
                                                                            <td><input class="form-control  col-sm-10" autocomplete="off" type="text" value="{{ $patient->getPEAttr('others_remarks') }}" name="others_remarks" value=""></td>
                                                                            </td>
                                                                        </tr>
                                                                    </form>
                                                                </tbody>
                                                            </table>       
                                                        </div>
                                                    </div>
                                                </div>          
                                            </div> {{--end /div tab4--}}

                                            {{--tab5--}}
                                            <div class="tab-pane fade p-3" id="five" role="tabpanel" aria-labelledby="five-tab">
                                                <div class="row justify-content-center ">
                                                    <div class="form-inline ">

                                                        <label for="temp" class="mr-sm-2">Temperature :</label>
                                                        <input type="number" autocomplete="off" value="{{ $patient->getVitalSignAttr('temperature') }}" class="form-control mb-3 col-sm-3 mt-3" name="temperature" id="temp" value="">
                                                        <label class="form-control-label ml-1 mr-2"><i>°C</i></label>
                                                        <label for="pulse_rate" class="col-sm-2 ml-5 ">Pulse Rate :</label> 
                                                        <input type="number" autocomplete="off" value="{{ $patient->getVitalSignAttr('pulse_rate') }}" class="form-control mb-3 ml-2 col-sm-3 mt-3" name="pulse_rate" id="pulse_rate" value="">
                                                        <label class="form-control-label ml-1 mr-2"><i>bpm</i></label>
                                                    </div>
                                                </div>
                                                <div class="row justify-content-center ">
                                                    <div class="form-inline ">
                                                        <label for="r_r" class="mr-sm-2">Respiratory Rate:</label>
                                                        <input type="number" autocomplete="off" value="{{ $patient->getVitalSignAttr('respiratory_rate') }}" class="form-control mb-3 col-sm-3 mt-3" name="respiratory_rate" id="r_r" value="">
                                                        <label class="form-control-label ml-1 mr-2"><i>bpm</i></label>
                                                        <label for="bp" class="ml-sm-5 ">Blood Pressure :</label> 
                                                        <input type="number" autocomplete="off" value="{{ $patient->getVitalSignAttr('blood_pressure') }}" class="form-control mb-3 ml-2 col-sm-3 mt-3" name="blood_pressure" id="bp" value="">
                                                        <label class="form-control-label ml-1 mr-2"><i>mmhg</i></label>
                                                    </div>
                                                </div>

                                                <div class="row justify-content-center ">
                                                    <div class="form-inline">
                                                        <label for="weight" class="mr-sm-2 mt-4 mb-4"> Weight : </label>
                                                        <input type="number" autocomplete="off" value="{{ $patient->getVitalSignAttr('weight') }}" class="form-control col-sm-5 mt-4 mb-4" name="weight" id="weight" value="">
                                                        <label class="form-control-label ml-1"><i>kg</i></label>
                                                    </div>
                                                </div>               
                                            </div> {{--end /div tab5--}}

                                            {{--tab6--}}
                                            <div class="tab-pane fade p-3" id="six" role="tabpanel" aria-labelledby="six-tab">
                                                <div class="row justify-content-center">
                                                    <div class="form-group ">
                                                        <div class="table-responsive-shell">
                                                        <table class="data-table medical-history-table">
                                                            <thead>
                                                                <tr>
                                                                <th>Nurse Intervention:</th>
                                                                <th>Time: <small>(12:59 am/pm)</small></th>
                                                                <th class="pl-3">By:</th>

                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($patient->getNursingInterventions() as $key => $value)
                                                                <tr>
                                                                    <td><input class="form-control col-sm-15 mb-2 mt-2" autocomplete="off" type="text" name="nursing_interventions[{{ $key }}][intervention]" value="{{ $value['intervention'] ?? '' }}"></td>
                                                                    <td><input class="form-control col-sm-14 mb-2 ml-1 mt-2" type="time" name="nursing_interventions[{{ $key }}][time]" value="{{ $value['time'] ?? '' }}"></td>
                                                                    <td><input class="form-control col-sm-14 mb-2 ml-2 mt-2" autocomplete="off" type="text" name="nursing_interventions[{{ $key }}][by]" value="{{ $value['by'] ?? '' }}"></td>
                                                                </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                        </div><br>
                                                    </div>
                                                </div>            
                                            </div> {{--end /div tab6--}}

                                            {{--tab7--}}
                                            <div class="tab-pane fade p-3" id="seven" role="tabpanel" aria-labelledby="seven-tab">
                                                <div class="row justify-content-center">
                                                <div class="form-group">
                                                <p class="register-heading text-center"><b>ASSESSMENT AND RECOMMENDATION</b></p>
                                                
                                                <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" class="custom-control-input mb-2" id="customRadio" name="physically_fit" {{ $patient->getAssessmentAttr('physically_fit') == 'Yes' ? 'checked' : '' }} value="Yes">
                                                <label class="custom-control-label mb-3" for="customRadio">Physically Fit</label>
                                                </div>   
                                                <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" class="custom-control-input" id="customRadio1" name="physically_fit" {{ $patient->getAssessmentAttr('physically_fit') == 'No' ? 'checked' : '' }} value="No">
                                                <label class="custom-control-label" for="customRadio1">Not Physically Fit</label>
                                                <br>
                                                </div> 
                                                <div class="form-group">
                                                    <label >Comment: </label>
                                                    <textarea class="form-control" autocomplete="off" name="physically_fit_description">{{ $patient->getAssessmentAttr('physically_fit_description') }}</textarea><br>
                                                </div>
                                                <label >Date of Examination: </label>
                                                <input class="form-control" type="date" name="date_examined" value="{{ $patient->getAssessmentAttr('date_examined') }}">
                                                
                                                
                                                
                                                <br><br>
                                                <div class="form-check-inline">
                                                    <label class="form-control-label mr-2 mb-2">Added By: </label>
                                                    <input class="form-control col-sm-12" autocomplete="off" type="text"  value="{{ $patient->getAssessmentAttr('by') }}" readonly/>
                                                </div>
                                                <div class="form-group">
                                                    <div class="form-check-inline">
                                                        <label class="form-control-label mr-2 "><br>License No.</label>
                                                        <input class="form-control col-sm-8" autocomplete="off" type="number"  value="{{ $patient->getAssessmentAttr('license_no') }}" readonly/>
                                                    </div>
                                                </div> 
                                                <div class="form-check-inline">
                                                    <label class="form-control-label mr-2 mb-2">To be Updated By: </label>
                                                    <input class="form-control col-sm-12" autocomplete="off" type="text" name="by" value="{{ Auth::user()->first_name . " " . Auth::user()->last_name }}" readonly/>
                                                </div>
                                                <div class="form-group">
                                                    <div class="form-check-inline">
                                                        <label class="form-control-label mr-2 "><br>License No.</label>
                                                        <input class="form-control col-sm-8" autocomplete="off" type="number" name="license_no" value="{{ Auth::user()->license_number }}" readonly/>
                                                    </div>
                                                </div> 
                                                
                                                <div class="row justify-content-center">
                                                    <br>
                                                <b class="font-italic">MEDICAL EXAMINER</b> 
                                                </div>
                                                </div>
                                                </div>
                                                </div> {{--end /div tab7--}}
                                        </div>{{--end of tab content--}}
                                    </div>
                                </div>
                            </div> {{--end of second row--}}

                            <div class="mx-auto" style="width: 200px;">
                                <br>
                                <button  type ="submit" class = "btn btn-info">Save</button>
                                <a href="/patients" type ="button" class = "btn btn-secondary">Cancel</button></a>
                            </div><br>
                            </div>
                </form>
            </div>
        </div>
    </div>

    <style>
        input::-webkit-outer-spin-button,
        input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
        }
    </style> 
    <script>
    (function () {
        var select = document.getElementById('cd');
        var colleges = @json(config('clinic.colleges'));
        var current = @json(old('college_department', $patient->college_department));
        select.innerHTML = '<option value="">Select college</option>' + Object.keys(colleges).map(function (code) {
            return '<option value="' + code + '">' + colleges[code] + ' (' + code + ')</option>';
        }).join('');
        if (colleges[current]) select.value = current;
        else if (current) select.insertAdjacentHTML('afterbegin', '<option selected disabled>Legacy value: ' + String(current).replace(/[<>&"]/g, '') + ' — select an approved college</option>');
        select.required = true;
    })();
    </script>
@stop
@push('scripts')
<script>(function(){var home=document.getElementById('home_address'),present=document.getElementById('present_address'),same=document.getElementById('same_address');if(!home||!present||!same)return;function sync(){if(same.checked){present.value=home.value;present.readOnly=true;}else present.readOnly=false;}same.addEventListener('change',sync);home.addEventListener('input',sync);same.checked=home.value.trim()!==''&&home.value.trim()===present.value.trim();sync();})();</script>
@endpush
