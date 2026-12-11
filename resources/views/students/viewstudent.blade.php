@extends('layouts.backend')

@section('css_after')
<style>
    #student .content.content-full {
        padding-top: .75rem;
        padding-bottom: .75rem;
    }
    #student .bg-body-light .content.content-full {
        padding-top: .6rem;
        padding-bottom: .6rem;
    }
    #student .bg-body-light h1 {
        font-size: 1.4rem !important;
    }
    #student .bg-body-light p {
        font-size: .875rem;
    }
    #student .block {
        margin-bottom: .75rem;
    }
    #student .nav-tabs-block .nav-link {
        padding: .55rem .85rem;
    }
    #student .block-content.tab-content {
        padding: .75rem;
    }
    #student .tab-content .row.g-4 {
        --bs-gutter-x: 1rem;
        --bs-gutter-y: 1rem;
    }
    #student .student-profile-card {
        border: 0;
        border-radius: .5rem;
        background: var(--bs-body-bg, #fff);
        padding: 1rem !important;
    }
    #student .student-profile-card .img-avatar96 {
        width: 56px;
        height: 56px;
    }
    #student .student-profile-card h2 {
        font-size: 1.15rem;
    }
    #student .student-profile-card h5,
    #student .student-profile-card h3 {
        font-size: .95rem;
    }
    #student .student-profile-card .mb-4 {
        margin-bottom: .75rem !important;
    }
    #student .student-profile-card .mt-4 {
        margin-top: .75rem !important;
    }
    #student .student-profile-card > h5,
    #student .student-profile-card > h3 {
        font-size: 1rem;
        font-weight: 600;
    }
    #student .student-profile-card .table th,
    #student .student-profile-card .table td {
        padding: .45rem .35rem;
        vertical-align: middle;
    }
    #student .student-profile-card .table th {
        font-size: .875rem;
        font-weight: 500;
    }
    #student .student-profile-card .table td,
    #student .student-contact {
        overflow-wrap: anywhere;
    }
    #student .student-profile-card .rounded-pill {
        padding-left: .6rem !important;
        padding-right: .6rem !important;
    }
    #student .student-profile-card .badge {
        font-size: .75rem;
    }
    #student .student-profile-card .alert .row {
        row-gap: .5rem;
    }
    #student .student-profile-card .alert .text-end {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: .35rem;
    }
    #student .student-profile-card .alert .text-end .btn {
        margin: 0 !important;
    }
    #student .student-downloads {
        margin-bottom: 0;
    }
    #student .student-downloads .btn {
        padding: .35rem .75rem;
    }
    #student .student-downloads td:last-child {
        width: 1%;
        white-space: nowrap;
    }
    .swal2-popup.student-account-dialog {
        font-family: inherit;
        font-size: 1rem;
    }
    .swal2-popup.student-account-dialog .swal2-title {
        font-family: inherit;
        font-size: 1.25rem;
        font-weight: 600;
    }
    .swal2-popup.student-account-dialog .swal2-html-container,
    .swal2-popup.student-account-dialog .swal2-styled,
    .swal2-popup.student-account-dialog code {
        font-family: inherit;
        font-size: 1rem;
        line-height: 1.5;
    }
    @media (max-width: 767.98px) {
        #student .student-profile-card .alert .text-end {
            justify-content: flex-start;
        }
        #student .student-profile-card {
            padding: 1rem !important;
        }
        #student .student-profile-card .table th {
            width: 35%;
        }
    }
</style>
@endsection

@section('content')
@php
    $canManageStudentTrn = filled($student->trn)
        ? auth()->user()->can('edit student TRN')
        : auth()->user()->can('enter student TRN');
    $studentTrnAction = filled($student->trn) ? 'Edit TRN' : 'Enter TRN';
@endphp
<!-- Hero -->
<div class=""  id="student">
    @can('assign students')
        @if($student->invoice?->status === 'approved' && $student->course_id !== null)
            @include('students.partials.assignCarModal')
            @include('students.partials.assignClassRoomModal')
        @endif
    @endcan

    @can('record fee payments')
        @if (isset($student->invoice))
            <div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="block-header modal-header bg-gradient-info p-4">
                            <h5 id="paymentModalLabel" class="modal-title text-white fs-5 fw-bold">
                                <i class="fas fa-credit-card me-2"></i>Add Payment
                            </h5>
                        </div>
                        <div class="modal-body p-4">
                            <form @submit.prevent="submitPaymentForm" enctype="multipart/form-data">
                                @csrf
                                <div id="formErrors" class="alert alert-danger d-none">
                                    <ul class="mb-0" id="errorList"></ul>
                                </div>
                                <input type="hidden" name="invoice_id" :value="paymentForm.invoice_id">

                                <p class="text-danger small mb-3">
                                    Payable balance: <strong>K{{ number_format((float) $payableBalance, 2) }}</strong>
                                </p>

                                <div class="mb-4">
                                    <label for="date_created" class="form-label text-muted">Payment Date</label>
                                    <input type="date" class="form-control border-2 rounded-3 py-3"
                                        id="date_created" name="date_created" v-model="paymentForm.date" required>
                                </div>

                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label for="paid_amount" class="form-label text-muted">Amount (MMK)</label>
                                        <input type="number" class="form-control border-2 rounded-3 py-3"
                                            id="paid_amount" name="paid_amount" v-model="paymentForm.paid_amount"
                                            min="1" max="{{ number_format((float) $payableBalance, 2, '.', '') }}" step="0.01" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="payment_method" class="form-label text-muted">Payment Method</label>
                                        <select class="form-select border-2 rounded-3 py-3"
                                            id="payment_method" name="payment_method"
                                            v-model="paymentForm.payment_method" required>
                                            <option disabled value="">-- Select Method --</option>
                                            <option v-for="paymentMethod in paymentMethods"
                                                :key="paymentMethod.id" :value="paymentMethod.id">
                                                @{{ paymentMethod.name }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-3 mb-4" v-if="paymentForm.payment_method != cashPaymentId">
                                    <div class="col-md-12">
                                        <label for="transaction_number" class="form-label text-muted">Transaction/Reference no.</label>
                                        <input type="text" class="form-control border-2 rounded-3"
                                            id="transaction_number" name="transaction_number"
                                            v-model="paymentForm.transaction_number" required>
                                    </div>
                                    <div class="mb-4">
                                        <label for="payment_proof" class="form-label text-muted">Payment Proof</label>
                                        <input type="file" class="form-control border-2 rounded-3"
                                            id="payment_proof" name="payment_proof"
                                            @change="handleFileUpload" accept="image/*,.pdf,.doc,.docx" required>
                                        <div class="form-text">Accepted: JPG, PNG, PDF, DOC (Max 5MB)</div>
                                    </div>
                                </div>

                                <x-form-actions modal />
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    <div class="bg-body-light">
        <div class="content content-full">
            <div>
                <a class="fs-sm text-muted" href="{{ url('/students') }}"><i class="fa fa-arrow-left me-1" aria-hidden="true"></i>Back to students</a>
                <div class="d-flex align-items-center gap-2">
                    <h1 class="fs-4 fw-semibold mt-2 mb-1 flex-grow-1">{{$student->fname}} {{$student->mname}} {{$student->sname}}</h1>
                    <x-actions-dropdown class="flex-shrink-0">
                        @can('edit students')
                            <form method="GET" action="{{ route('students.edit', ['student' => $student->id]) }}">
                                {{ csrf_field() }}
                                <button class="dropdown-item nav-main-link" type="submit">
                                    <i class="nav-main-link-icon  fas fa-pencil"></i>Edit profile
                                </button>
                            </form>
                        @endcan
                        @if (isset($student->invoice))
                            @can('record fee payments')
                            <button type="button" class="dropdown-item nav-main-link" data-bs-toggle="modal" data-bs-target="#paymentModal">
                                <i class="nav-main-link-icon  fas fa-file-invoice"></i>Add payment
                            </button>
                            @endcan
                        @else
                            @can('Enroll students')
                                <a class="dropdown-item nav-main-link" href="{{ url('/addinvoice', $student->id) }}">
                                    <i class="nav-main-link-icon fas fa-plus-circle"></i>Enroll
                                </a>
                            @endcan
                        @endif
                        @can('change student status')
                        <button class="dropdown-item nav-main-link" data-bs-toggle="modal" data-bs-target="#change-status">
                            <i class="nav-main-link-icon  fas fa-toggle-on"></i>Change status
                        </button>
                        @endcan
                        @if ($canManageStudentTrn)
                        <button type="button" id="editStudentTrnAction" class="dropdown-item nav-main-link" data-bs-toggle="modal" data-bs-target="#editStudentTrnModal">
                            <i class="nav-main-link-icon fas fa-id-card"></i>{{ $studentTrnAction }}
                        </button>
                        @endif
                    </x-actions-dropdown>
                </div>
                <p class="text-muted mb-0">Student profile</p>
            </div>
        </div>
    </div>
    <div class="content content-full">
        @if (Session::has('message'))
            <div class="alert alert-{{ Session::get('alert-type', 'info') }}">
                {{ Session::get('message') }}
            </div>
        @endif
        <div class="block block-rounded">
        <ul class="nav nav-tabs nav-tabs-block" role="tablist">
            <li class="nav-item">
            <button class="nav-link active" id="student-details-tab" data-bs-toggle="tab" data-bs-target="#student-details" role="tab" aria-controls="student-details" aria-selected="true">
                Overview
            </button>
            </li>
            @canany(['view invoices', 'review invoices', 'approve invoices'])
                <li class="nav-item">
                <button class="nav-link" id="invoices-tab" data-bs-toggle="tab" data-bs-target="#invoices" role="tab" aria-controls="invoices" aria-selected="false">
                    Invoices
                </button>
                </li>
            @endcanany
            @canany(['view fee payments', 'review fee payments', 'approve fee payments'])
                <li class="nav-item">
                    <button class="nav-link" id="payments-tab" data-bs-toggle="tab" data-bs-target="#payments" role="tab" aria-controls="payments" aria-selected="false">
                        Payments
                    </button>
                </li>
            @endcan
            @can('view expenses')
                <li class="nav-item">
                    <button class="nav-link" id="expensesList-tab" data-bs-toggle="tab" data-bs-target="#expensesList" role="tab" aria-controls="expensesList" aria-selected="false">
                        Expenses
                    </button>
                </li>
            @endcan
            <li class="nav-item">
                <button class="nav-link" id="account-tab" data-bs-toggle="tab" data-bs-target="#account" role="tab" aria-controls="account" aria-selected="false">
                    Account
                </button>
            </li>
        </ul>
        <div class="block-content tab-content">
            <div class="tab-pane fade active show" id="student-details" role="tabpanel" aria-labelledby="student-details-tab">
                <div class="content-full">
                    <div class="row g-4 pb-4">
                        <div class="col-lg-6">
                            <div class="card student-profile-card bg-body-light p-4 h-100">
                                <!-- Profile Header -->
                                <div class="text-center mb-4">
                                    <img class="img-avatar img-avatar96 img-avatar-thumb mb-3"
                                         src="{{ $student->avatar_url ?? asset('media/avatars/avatar2.jpg') }}"
                                         alt="{{ $student->fname }}'s avatar">
                                    <h2 class="fs-4 fw-semibold mb-2">
                                        {{ $student->fname }} {{ $student->mname }} {{ $student->sname }}
                                    </h2>
                                    <span class="badge bg-primary">{{ $student->student_number ?? 'Not assigned' }}</span>
                                </div>

                                <!-- Personal Details -->
                                <div class="mb-4">
                                    <h5 class="fs-6 fw-semibold border-bottom pb-2 mb-3">Contact &amp; identity</h5>
                                    <div class="row student-contact">
                                        <div class="col-md-6 mb-2">
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-venus-mars me-2 text-muted"></i>
                                                <span>{{ ucfirst($student->gender) }}</span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-phone me-2 text-muted"></i>
                                                <span>{{ $student->phone ?? '-' }}</span>
                                            </div>
                                        </div>
                                        <div class="col-12 mb-2">
                                            <div class="d-flex">
                                                <i class="fas fa-envelope me-2 text-muted mt-1"></i>
                                                <span>{{ $student->user->email ?? '-' }}</span>
                                            </div>
                                        </div>
                                        <div class="col-12 mb-2">
                                            <div class="d-flex">
                                                <i class="fas fa-map-marker-alt me-2 text-muted mt-1"></i>
                                                <span>{{ $student->address ?? '-' }}</span>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex">
                                                <i class="fas fa-id-card me-2 text-muted mt-1"></i>
                                                <span id="studentTrnDisplay">TRN: {{ $student->trn ?? '-' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Car Assignment Section (Admin Only) -->
                                @can('assign students')
                                <div class="mt-auto">
                                    <h5 class="fs-6 fw-semibold border-bottom pb-2 mb-3">Vehicle</h5>

                                    @if($student->invoice?->status === 'approved' && $student->course_id !== null)
                                        @if(isset($student->fleet->car_brand_model))
                                            <div class="alert alert-warning py-2">
                                                <div class="row align-items-center">
                                                    <div class="col-md-6">
                                                        <div class="d-flex align-items-center">
                                                            <i class="fas fa-car me-3 fs-4 text-dark"></i>
                                                            <div>
                                                                <strong>{{ $student->fleet->car_registration_number }}</strong>
                                                                <div class="small text-muted">{{ $student->fleet->car_brand_model }}</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6 text-end">
                                                        <button
                                                            type="button"
                                                            @click="getFleet()"
                                                            class="btn btn-sm btn-outline-warning rounded-pill px-4 me-2"
                                                            data-bs-toggle="modal"
                                                            data-bs-target=".assignCar">
                                                            <i class="fas fa-sync-alt me-1"></i> Reassign
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="unAssignCar()"
                                                            class="btn btn-sm btn-outline-danger rounded-pill px-4">
                                                            <i class="fas fa-times me-1"></i> Unassign
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <div class="alert alert-danger py-2">
                                                <div class="row align-items-center">
                                                    <div class="col-md-6">
                                                        <i class="fas fa-exclamation-circle me-2 text-danger"></i>
                                                        <strong>No vehicle assigned</strong>
                                                    </div>
                                                    <div class="col-md-6 text-end">
                                                        <button
                                                            type="button"
                                                            @click="getFleet()"
                                                            class="btn btn-sm btn-primary rounded-pill px-4"
                                                            data-bs-toggle="modal"
                                                            data-bs-target=".assignCar">
                                                            <i class="fas fa-plus me-1"></i> Assign Vehicle
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    @else
                                        <div class="text-muted fst-italic small">
                                            -
                                        </div>
                                    @endif
                                </div>

                                @endcan
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="card student-profile-card bg-body-light p-4 h-100">
                                <!-- General Information Section -->
                                <h5 class="card-title border-bottom pb-2 mb-4">Course &amp; fees</h5>

                                <div class="table-responsive">
                                    <table class="table table-borderless">
                                        <tbody>
                                            @canany(['record fee payments', 'review invoices', 'approve invoices', 'Enroll students'])
                                            <tr>
                                                <th width="40%" class="text-muted">Enrollment Date</th>
                                                <td>
                                                    @if(isset($student->invoice) && $student->invoice->status !== 'approved')
                                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                                            <span class="badge {{ $student->invoice->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $student->enrollment_status_label }}</span>
                                                            @if($student->invoice->status === 'pending_review' && auth()->user()->can('review invoices'))
                                                                <a href="{{ route('invoices.show', $student->invoice) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">Review</a>
                                                            @elseif($student->invoice->status === 'reviewed' && auth()->user()->can('approve invoices'))
                                                                <a href="{{ route('invoices.show', $student->invoice) }}" class="btn btn-sm btn-outline-success rounded-pill px-3">Approve</a>
                                                            @elseif($student->invoice->status === 'rejected' && (string) $student->invoice->user_id === (string) auth()->id() && auth()->user()->can('Enroll students'))
                                                                <a href="{{ route('invoices.edit', $student->invoice) }}" class="btn btn-sm btn-outline-danger rounded-pill px-3">Correct and resubmit</a>
                                                            @endif
                                                        </div>
                                                    @elseif(isset($student->invoice->created_at))
                                                        {{ $student->invoice->created_at->format('j F, Y') }}
                                                    @else
                                                        @can('Enroll students')
                                                        <a href="{{ url('/addinvoice', $student->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-4">
                                                            <i class="fas fa-plus-circle me-1"></i> Enroll
                                                        </a>
                                                        @endcan
                                                    @endif
                                                </td>
                                            </tr>
                                            @endcan

                                            <tr>
                                                <th class="text-muted">Course</th>
                                                <td>
                                                    @if(isset($student->invoice) && $student->invoice->status !== 'approved')
                                                        <span class="badge {{ $student->invoice->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $student->enrollment_status_label }}</span>
                                                    @elseif(isset($student->invoice) && isset($student->course))
                                                        <div class="d-flex align-items-center">
                                                            <div>
                                                                <strong>{{ $student->course->name }}</strong>
                                                                <div class="small text-muted">Licence {{ $student->course->licenceClass->class }} · {{ $student->course->duration }} days</div>
                                                            </div>
                                                        </div>
                                                    @else
                                                        <span class="text-muted">{{ $student->enrollment_status_label }}</span>
                                                    @endif
                                                </td>
                                            </tr>

                                            @can('assign students')
                                            <tr>
                                                <th class="text-muted">Classroom</th>
                                                <td>
                                                    @if($student->invoice?->status === 'approved' && $student->course_id !== null)
                                                        @if(isset($student->classroom))
                                                            <div class="d-flex justify-content-between align-items-center">
                                                                <div>
                                                                    <strong>{{ $student->classroom->name }}</strong>
                                                                    <div class="small text-muted">{{ $student->classroom->location }}</div>
                                                                </div>
                                                                <button type="button"
                                                                        @click="getClassRooms()"
                                                                        class="btn btn-sm btn-outline-warning rounded-pill px-4"
                                                                        data-bs-toggle="modal"
                                                                        data-bs-target=".assignClassRoom">
                                                                    <i class="fas fa-sync-alt me-1"></i> Reassign
                                                                </button>
                                                            </div>
                                                        @else
                                                            <button type="button"
                                                                    @click="getClassRooms()"
                                                                    class="btn btn-sm btn-primary rounded-pill px-4"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target=".assignClassRoom">
                                                                <i class="fas fa-plus me-1"></i> Assign
                                                            </button>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @endcan

                                            <!-- Payment Information -->
                                            @can('view invoices')
                                            <tr class="border-top">
                                                <th class="text-muted">Fees</th>
                                                <td>
                                                    @if(isset($student->invoice->created_at))
                                                        <span class="fw-bold">K{{ number_format($student->invoice->invoice_total) }}</span>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted">Paid</th>
                                                <td>
                                                    @if(isset($student->invoice->created_at))
                                                        <span class="text-success fw-bold">K{{ number_format($student->invoice->invoice_amount_paid) }}</span>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted">Balance</th>
                                                <td>
                                                    @if(isset($student->invoice->created_at))
                                                        <span class="{{ $student->invoice->invoice_balance > 0 ? 'text-danger' : 'text-success' }} fw-bold">
                                                            K{{ number_format($student->invoice->invoice_balance) }}
                                                        </span>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @endcan
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Attendance Progress -->
                                <div class="mt-4">
                                    <h5 class="fs-6 border-bottom pb-2 mb-3 fw-semibold">Attendance</h5>
                                    @php
                                        // Normalize attendance percent
                                        $attendancePercent = max(0, min(100, round($attendancePercent ?? 0, 2)));

                                        if ($attendancePercent < 50) {
                                            $badgeColor = 'danger';
                                            $statusLabel = 'Needs Improvement';
                                        } elseif ($attendancePercent < 80) {
                                            $badgeColor = 'warning';
                                            $statusLabel = 'In Progress';
                                        } else {
                                            $badgeColor = 'success';
                                            $statusLabel = 'On Track';
                                        }

                                        if ($student->status === 'Completed' || $student->status === 'Finished') {
                                            $badgeColor = 'primary';
                                            $statusLabel = 'Completed';
                                        }
                                    @endphp
                                    <div class="d-flex flex-wrap gap-2 justify-content-between mb-2">
                                        <span class="badge bg-{{ $badgeColor }} px-1 py-1 fs-6 shadow-sm small">
                                            {{ $statusLabel }} — {{ $attendancePercent }}%
                                        </span>
                                        <span class="text-muted small">
                                            {{ $attendanceTheoryCount }} theory / {{ $attendancePracticalCount }} practical of {{ $courseDuration }}
                                        </span>
                                    </div>

                                    <div class="progress" style="height: 10px;">
                                        <div
                                            class="progress-bar bg-{{ $badgeColor }} progress-bar-striped progress-bar-animated"
                                            role="progressbar"
                                            style="width: {{ $attendancePercent }}%;"
                                            aria-valuenow="{{ $attendancePercent }}"
                                            aria-valuemin="0"
                                            aria-valuemax="100">
                                        </div>
                                    </div>
                                </div>

                                <!-- Course Status -->
                                <div class="mt-4 pt-3 border-top">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h5 class="fs-6 mb-0 text-muted fw-semibold">Status</h5>
                                        <span class="badge bg-primary-light text-primary px-3 py-2">
                                            {{ ucfirst($student->status) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @canany(['generate student letters', 'generate student reports'])
                        <div class="col-12">
                            <div class="card student-profile-card bg-body-light p-4">
                                <h3 class="border-bottom pb-2 mb-3">Downloads</h3>
                                @php
                                    $studentDownloads = [
                                        ['Traffic Register Card-Reference', '/trafic-card-reference-letter'],
                                        ['Highway code 1 Aptitude Reference Letter', '/aptitude-test-reference-letter'],
                                        ['Highway code 2 Aptitude Reference Letter', '/second-aptitude-test-reference-letter'],
                                        ['Road Test Reference Letter', '/final-test-reference-letter'],
                                        ['G and D Aptitude Test Reference Letter', '/g-and-d-aptitude-test-reference-letter'],
                                        ['G and D Road Test Reference Letter', '/g-and-d-road-test-reference-letter'],
                                        ['Category P Aptitude Test Reference Letter', '/category-p-aptitude-test-reference-letter'],
                                        ['Category P Road Test Reference Letter', '/category-p-road-test-reference-letter'],
                                        ['Lesson Attendance Report', '/lesson-report'],
                                    ];
                                @endphp
                                <table class="table student-downloads">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Description</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($studentDownloads as $index => [$description, $path])
                                            @if (($path === '/lesson-report' && auth()->user()->can('generate student reports')) || ($path !== '/lesson-report' && auth()->user()->can('generate student letters')))
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>{{ $description }}</td>
                                                <td class="text-end">
                                                    <form method="POST" action="{{ url($path, $student->id) }}">
                                                        @csrf
                                                        <button class="btn btn-primary rounded-pill px-4" type="submit">Download</button>
                                                    </form>
                                                </td>
                                            </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @endcanany
                        </div>
                    </div>
                </div>
            </div>
        @include('students.partials.invoicesPayments')
        @include('students.partials.studentExpensesList')
        @include('students.partials.studentAccount')
        </div>
        </div>
    </div>
    </div>
    </div>

</div>

@can('change student status')
    @include('students.partials.changeStatus')
@endcan

@if ($canManageStudentTrn)
    <div class="modal fade" id="editStudentTrnModal" tabindex="-1" aria-labelledby="editStudentTrnModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header bg-primary-dark p-3 border-0">
                    <h5 class="modal-title text-white fw-bold" id="editStudentTrnModalLabel">
                        <i class="fas fa-id-card me-2"></i>Enter or edit TRN
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="editStudentTrnForm" method="POST" enctype="multipart/form-data" action="{{ route('students.trn.update', ['student' => $student->id]) }}">
                        @csrf
                        <div id="trnStepLabel" class="fw-semibold mb-3" aria-live="polite">Step 1 of 2: Enter TRN</div>
                        <div id="trnStepOne">
                            <div class="mb-3">
                                <label for="editStudentTrnInput" class="form-label">TRN</label>
                                <input type="text" class="form-control" id="editStudentTrnInput" name="trn" value="{{ $student->trn }}" maxlength="255">
                                <div id="editStudentTrnError" class="invalid-feedback"></div>
                            </div>
                        </div>
                        <div id="trnStepTwo" class="d-none">
                            <div class="mb-3">
                                <label class="form-label">Take a TRN picture</label>
                                <div class="mb-2">
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="startTrnCamera">
                                        <i class="fas fa-camera me-1"></i>Open camera
                                    </button>
                                </div>
                                <div class="position-relative bg-dark rounded overflow-hidden" style="aspect-ratio: 4 / 3; max-width: 24rem;">
                                    <video id="trnCameraVideo" class="position-absolute top-0 start-0 w-100 h-100 d-none" autoplay playsinline style="object-fit: contain;"></video>
                                    <canvas id="trnCameraCanvas" class="d-none"></canvas>
                                    <img id="trnPicturePreview"
                                         class="position-absolute top-0 start-0 w-100 h-100 {{ $student->trn_picture ? '' : 'd-none' }}"
                                         src="{{ $student->trn_picture ? route('students.trn-picture', ['student' => $student->id]) : '' }}"
                                         data-saved-url="{{ $student->trn_picture ? route('students.trn-picture', ['student' => $student->id]) : '' }}"
                                         alt="TRN picture preview"
                                         style="object-fit: contain;">
                                    <div id="trnCameraPlaceholder" class="position-absolute top-50 start-50 translate-middle text-white-50 text-center {{ $student->trn_picture ? 'd-none' : '' }}">
                                        Camera preview will appear here
                                    </div>
                                    <button type="button" class="btn btn-light rounded-circle position-absolute bottom-0 start-50 translate-middle-x mb-3 d-none" id="captureTrnPicture" aria-label="Capture picture" disabled style="width: 3.5rem; height: 3.5rem;">
                                        <i class="fas fa-camera fs-4"></i>
                                    </button>
                                </div>
                                <div id="trnCameraError" class="small text-danger mt-2" role="alert"></div>
                                <div id="trnPictureError" class="text-danger small" role="alert"></div>
                                <div class="form-text">Capture a JPG or PNG image, max 2 MB.</div>
                            </div>
                        </div>
                        <x-form-actions modal>
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4 d-none" id="trnStepBack">Back</button>
                            <button type="button" class="btn btn-primary rounded-pill px-4" id="trnStepNext">Next</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4 d-none" id="trnStepSave">Save TRN</button>
                        </x-form-actions>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @include('students.partials.trnCamera')
@endif

<script setup>

    const viewStudent = createApp({
      setup() {

        const cars = ref([])
        const fleetRegNumber = ref(null)
        const fleet = ref('')
        const classRoom = ref('{{ $student->classroom->id ?? null }}');
        const studentCourseClass = ref('{{ $student->course->licence_class_id ?? null }}');
        const classRooms = ref([]);
        const paymentMethods = ref([]);
        const cashPaymentId = ref(null)
        const createPaymentForm = () => {
            const today = new Date();
            const localDate = [
                today.getFullYear(),
                String(today.getMonth() + 1).padStart(2, '0'),
                String(today.getDate()).padStart(2, '0'),
            ].join('-');

            return {
                payment_method: null,
                invoice_id: '{{ $student->invoice->id ?? null }}',
                paid_amount: '',
                transaction_number: '',
                date: localDate,
                payment_proof: '',
            };
        };
        const paymentForm = ref({
            ...createPaymentForm(),
        });
        const studentAccountAction = ref({
            loading: false,
            action: null,
        });

        const submitStudentAccountAction = async (event, action) => {
            const form = event.currentTarget;
            studentAccountAction.value.loading = true;
            studentAccountAction.value.action = action;

            try {
                const response = await axios.post(form.action, new FormData(form), {
                    headers: { Accept: 'application/json' },
                });

                if (response.data.temporary_password) {
                    const passwordDialog = document.createElement('div');
                    passwordDialog.className = 'text-start';

                    const passwordLabel = document.createElement('p');
                    passwordLabel.className = 'mb-2';
                    passwordLabel.textContent = 'Temporary password (shown once):';

                    const passwordValue = document.createElement('code');
                    passwordValue.className = 'd-block p-2 bg-light rounded text-break';
                    passwordValue.textContent = response.data.temporary_password;

                    const instructions = document.createElement('p');
                    instructions.className = 'small mt-3 mb-0';
                    instructions.textContent = response.data.message;

                    passwordDialog.append(passwordLabel, passwordValue, instructions);
                    await Swal.fire({
                        icon: 'warning',
                        title: 'Temporary password generated',
                        html: passwordDialog,
                        confirmButtonText: 'Close',
                        customClass: { popup: 'student-account-dialog' },
                    });
                } else {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Password reset link sent',
                        text: response.data.message,
                        confirmButtonText: 'OK',
                        customClass: { popup: 'student-account-dialog' },
                    });
                }
            } catch (error) {
                const response = error.response;
                const status = response ? response.status : 0;
                let message = 'The request could not be completed. Please try again.';

                if ((status === 422 || status === 429 || status === 502) && response.data && response.data.message) {
                    message = response.data.message;
                } else if (status === 403) {
                    message = 'You are not authorized to manage this student account.';
                } else if (status === 0) {
                    message = 'Network error. Check your connection and try again.';
                }

                await Swal.fire({
                    icon: 'error',
                    title: 'Unable to complete request',
                    text: message,
                    confirmButtonText: 'Close',
                    customClass: { popup: 'student-account-dialog' },
                });
            } finally {
                studentAccountAction.value.loading = false;
                studentAccountAction.value.action = null;
            }
        };

        onMounted(() => {
            @can('record fee payments')
            getPaymentMethods()
            @endcan
        })

        // Fetch fleet vehicles
        const getFleet = async () => {
            try {
                NProgress.start();

                const response = await axios.get('/getFleet', {
                    params: {
                      studentCourseClass: studentCourseClass.value
                    }
                });

                if (response.status === 200) {
                    cars.value = response.data;
                } else {
                    notification('Received unexpected response format', 'warning');
                }

            } catch (error) {
                if (error.response) {
                    // Server responded with error status
                    if (error.response.data.errors) {
                        const errorMessages = Object.values(error.response.data.errors)
                            .flat()
                            .join('\n');
                        notification(errorMessages, 'error', 5000);
                    } else {
                        notification(error.response.data.message || 'Failed to load fleet data', 'error');
                    }
                } else if (error.request) {
                    // No response received
                    notification('Network error - please check your connection', 'error');
                } else {
                    // Request setup error
                    notification(`Error: ${error.message}`, 'error');
                }
                return false;
            } finally {
                NProgress.done();
            }
        };

        // Fetch classrooms with consistent error handling
        const getClassRooms = async () => {
            try {
                NProgress.start();

                const response = await axios.get('/getClassRooms');

                if (response.status === 200 && response.data) {
                    classRooms.value = response.data;
                } else {
                    notification('Received empty or invalid classroom data', 'warning');
                }

            } catch (error) {
                if (error.response) {
                    // Server responded with error status
                    if (error.response.data.errors) {
                        const errorMessages = Object.values(error.response.data.errors)
                            .flat()
                            .join('\n');
                        notification(errorMessages, 'error', 5000);
                    } else {
                        notification(error.response.data.message || 'Failed to load classrooms', 'error');
                    }
                } else if (error.request) {
                    // No response received
                    notification('Network error - please check your connection', 'error');
                } else {
                    // Request setup error
                    notification(`Error: ${error.message}`, 'error');
                }

                return false;
            } finally {
                NProgress.done();
            }
        };

        const assign = async () => {
            try {
                NProgress.start();

                const response = await axios.post('/assignCar', {
                    student: '{{ $student->id }}',
                    fleet: fleetRegNumber.value
                });

                if (response.status === 200) {
                    notification(response.data.message || 'Assignment successful', 'success');
                    setTimeout(() => location.reload(), 1500); // Delay reload to show notification
                } else {
                    notification(response.data.message || 'Unknown response from server', 'warning');
                }

            } catch (error) {
                if (error.response) {
                    // Server responded with error status (4xx, 5xx)
                    if (error.response.data.errors) {
                        // Laravel validation errors
                        const errorMessages = Object.values(error.response.data.errors).flat().join('\n');
                        notification(errorMessages, 'error');
                    } else {
                        notification(error.response.data.message || 'Request failed', 'error');
                    }
                } else if (error.request) {
                    // No response received
                    notification('No response from server. Please check your connection.', 'error');
                } else {
                    // Something wrong in request setup
                    notification('Error: ' + error.message, 'error');
                }
            } finally {
                NProgress.done();
            }
        };

        const unAssignCar = async () => {
            try {
                NProgress.start();

                const response = await axios.post('/unAssignCar', {
                    student: '{{ $student->id }}',
                    fleet: fleetRegNumber.value
                });

                if (response.status === 200) {
                    notification(response.data.message || 'Car unassigned successfully', 'success');
                    setTimeout(() => location.reload(), 1200); // Delay reload to show notification
                } else {
                    notification(response.data.message || 'Operation completed with unexpected response', 'warning');
                }

            } catch (error) {
                // Handle different types of errors
                if (error.response) {
                    // Server responded with error status (4xx, 5xx)
                    if (error.response.data.errors) {
                        // Laravel validation errors
                        const errorMessages = Object.values(error.response.data.errors)
                            .flat()
                            .join('<br>'); // Use <br> for HTML notifications
                        notification(errorMessages, 'error', 5000); // Longer display for multiple errors
                    } else {
                        notification(error.response.data.message || 'Failed to unassign car', 'error');
                    }
                } else if (error.request) {
                    // The request was made but no response received
                    notification('Network error - please check your connection', 'error');
                } else {
                    // Something happened in setting up the request
                    notification('Error: ' + error.message, 'error');
                }

            } finally {
                NProgress.done();
            }
        };

        const assignClassRoom = async () => {
            try {
                NProgress.start();

                const response = await axios.post('/assign-class-room', {
                    student: '{{ $student->id }}',
                    classroom: classRoom.value
                });

                // Successful response
                if (response.status === 200) {
                    const message = response.data.message || 'Classroom assigned successfully';
                    notification(message, 'success');

                    // Delay reload to allow user to see the success message
                    setTimeout(() => location.reload(), 1500);
                } else {
                    notification(response.data.message || 'Operation completed with unexpected response', 'warning');
                }

            } catch (error) {
                // Handle different types of errors
                if (error.response) {
                    // Server responded with error status (4xx, 5xx)
                    if (error.response.data.errors) {
                        // Handle Laravel validation errors
                        const errorMessages = Object.values(error.response.data.errors)
                            .flat()
                            .join('\n');
                        notification(errorMessages, 'error', 5000); // Show for 5 seconds
                    } else if (error.response.data.message) {
                        notification(error.response.data.message, 'error');
                    } else {
                        notification(`Request failed with status ${error.response.status}`, 'error');
                    }
                } else if (error.request) {
                    // The request was made but no response received
                    notification('Network error - please check your connection', 'error');
                } else {
                    // Something happened in setting up the request
                    notification(`Error: ${error.message}`, 'error');
                }

            } finally {
                NProgress.done();
            }
        };

        function notification($text, $icon){
            Swal.fire({
                toast: true,
                position: "top-end",
                text: $text,
                showConfirmButton: false,
                timer: 5500,
                timerProgressBar: true,
                icon: $icon,
                didOpen: (toast) => {
                    toast.onmouseenter = Swal.stopTimer;
                    toast.onmouseleave = Swal.resumeTimer;
                  }
              });
        };

        const handleFileUpload = async(event) => {
            paymentForm.value.payment_proof = event.target.files[0];
        };

        const submitPaymentForm = async () => {
            NProgress.start();
            const formData = new FormData();

            for (let key in paymentForm.value) {
                formData.append(key, paymentForm.value[key]);
            }


            try {

                const response = await axios.post('/add-payment', formData, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        'Content-Type': 'multipart/form-data',
                    },
                });

                if (response.status === 200) {
                    //close modal
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentModal')).hide();

                    //Show success toast or alert
                    notification(response.data.message || 'Payment submitted for review.', 'success')

                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);

                    //Reset form fields
                    paymentForm.value = createPaymentForm();
                }
            } catch (error) {
                if (error.response && error.response.status === 422) {
                    const validationErrors = Object.values(error.response.data.errors || {}).flat();
                    notification(
                        error.response.data.message || validationErrors.join('\n') || 'Please check the payment details.',
                        'error'
                    );
                } else {
                    // Handle other errors
                    if (error.response) {
                        // Server responded with error status
                        if (error.response.data.errors) {
                            const errorMessages = Object.values(error.response.data.errors)
                                .flat()
                                .join('\n');
                            notification(errorMessages, 'error', 5000);
                        } else {
                            notification(error.response.data.message || 'Failed to submit payment form', 'error');
                        }
                    } else if (error.request) {
                        // No response received
                        notification('Network error - please check your connection', 'error');
                    } else {
                        // Request setup error
                        notification(`Error: ${error.message}`, 'error');
                    }
                }
            } finally{
                NProgress.done()
            }
        };


        const getPaymentMethods = async () => {
            try {
                NProgress.start();

                const response = await axios.get('/api/getPaymentMethods');

                if (response.status === 200) {
                    paymentMethods.value = response.data;

                    const cash = paymentMethods.value.find(pm => pm.name === "Cash");

                    if (cash) {
                        cashPaymentId.value = cash.id;
                        paymentForm.value.payment_method = cashPaymentId.value;
                    }

                } else {
                    notification('Received unexpected response format', 'warning');
                }

            } catch (error) {
                if (error.response) {
                    // Server responded with error status
                    if (error.response.data.errors) {
                        const errorMessages = Object.values(error.response.data.errors)
                            .flat()
                            .join('\n');
                        notification(errorMessages, 'error', 5000);
                    } else {
                        notification(error.response.data.message || 'Failed to load payment methods', 'error');
                    }
                } else if (error.request) {
                    // No response received
                    notification('Network error - please check your connection', 'error');
                } else {
                    // Request setup error
                    notification(`Error: ${error.message}`, 'error');
                }

                return false;
            } finally {
                NProgress.done();
            }
        };

        return {
            cars,
            getFleet,
            fleetRegNumber,
            fleet,
            assign,
            assignClassRoom,
            classRoom,
            classRooms,
            getClassRooms,
            unAssignCar,
            paymentForm,
            handleFileUpload,
            submitPaymentForm,
            paymentMethods,
            cashPaymentId,
            studentAccountAction,
            submitStudentAccountAction,
        }
      }
    })
    viewStudent.mount('#student')
</script>

@if ($canManageStudentTrn)
    <div id="student-trn-submit-vue-app" hidden></div>
    <script>
        Vue.createApp({
            setup() {
                const { onMounted, onUnmounted } = Vue;
                const form = document.getElementById('editStudentTrnForm');
                const input = document.getElementById('editStudentTrnInput');
                const errorMessage = document.getElementById('editStudentTrnError');
                const canEnterStudentTrn = @json(auth()->user()->can('enter student TRN'));
                const canEditStudentTrn = @json(auth()->user()->can('edit student TRN'));

                const handleInput = () => {
                    input.classList.remove('is-invalid');
                    errorMessage.textContent = '';
                    errorMessage.classList.remove('d-block');
                };

                const handleSubmit = async (event) => {
                    event.preventDefault();
                    if (!window.studentTrnCamera.isPictureStep()) {
                        window.studentTrnCamera.goToPictureStep();
                        return;
                    }
                    if (!window.studentTrnCamera.hasPicture()) {
                        window.studentTrnCamera.showPictureError('Please take a TRN picture before saving.');
                        return;
                    }

                    const submitButton = form.querySelector('button[type="submit"]');
                    submitButton.disabled = true;
                    input.classList.remove('is-invalid');
                    errorMessage.textContent = '';
                    errorMessage.classList.remove('d-block');

                    try {
                        const formData = new FormData(form);
                        const capturedPicture = window.studentTrnCamera.getCapturedPicture();
                        if (capturedPicture) formData.set('trn_picture', capturedPicture);
                        window.studentTrnCamera.stopCamera();

                        const response = await axios.post(form.action, formData, {
                            headers: {
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            }
                        });

                        input.value = response.data.trn || '';
                        document.getElementById('studentTrnDisplay').textContent = `TRN: ${response.data.trn || '-'}`;
                        window.studentTrnCamera.updatePreview(response.data.trn_picture_url, true);
                        window.studentTrnCamera.clearCapturedPicture();

                        const hasTrn = response.data.trn !== null && response.data.trn !== '';
                        const actionButton = document.getElementById('editStudentTrnAction');
                        if (actionButton && (hasTrn ? !canEditStudentTrn : !canEnterStudentTrn)) {
                            actionButton.remove();
                        } else if (actionButton) {
                            actionButton.innerHTML = '<i class="nav-main-link-icon fas fa-id-card"></i>' + (hasTrn ? 'Edit TRN' : 'Enter TRN');
                        }

                        bootstrap.Modal.getOrCreateInstance(document.getElementById('editStudentTrnModal')).hide();
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: response.data.message,
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true
                        });
                    } catch (error) {
                        const validationMessage = error.response?.data?.errors?.trn?.[0];
                        const pictureValidationMessage = error.response?.data?.errors?.trn_picture?.[0];
                        if (error.response?.status === 422) {
                            if (validationMessage) {
                                window.studentTrnCamera.showStep(1);
                                input.classList.add('is-invalid');
                                errorMessage.textContent = validationMessage;
                                errorMessage.classList.add('d-block');
                            }
                            if (pictureValidationMessage) {
                                window.studentTrnCamera.showPictureError(pictureValidationMessage);
                            }
                        } else {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'error',
                                title: error.response?.data?.message || 'Unable to update the student TRN.',
                                showConfirmButton: false,
                                timer: 4000
                            });
                        }
                    } finally {
                        submitButton.disabled = false;
                    }
                };

                onMounted(() => {
                    if (!form || !input || !errorMessage || !window.studentTrnCamera) {
                        throw new Error('Student TRN form is not initialized.');
                    }
                    input.addEventListener('input', handleInput);
                    form.addEventListener('submit', handleSubmit);
                });

                onUnmounted(() => {
                    input?.removeEventListener('input', handleInput);
                    form?.removeEventListener('submit', handleSubmit);
                });

                return () => null;
            }
        }).mount('#student-trn-submit-vue-app');
    </script>
@endif

<div id="student-delete-confirm-vue-app" hidden></div>
<script>
    Vue.createApp({
        setup() {
            const { onMounted, onUnmounted } = Vue;
            const studentRoot = document.getElementById('student');

            const handleDeleteClick = (event) => {
                const trigger = event.target instanceof Element
                    ? event.target.closest('.delete-confirm, .delete-invoice')
                    : null;
                if (!trigger || !studentRoot.contains(trigger)) return;

                event.preventDefault();
                const form = trigger.closest('form');
                if (!form) {
                    throw new Error('Delete confirmation form was not found.');
                }

                if (trigger.matches('.delete-confirm')) {
                    const transactionId = trigger.dataset.transactionId;
                    Swal.fire({
                        title: 'Delete Payment',
                        text: 'Are you sure you want to delete transaction number ' + transactionId + '?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Delete'
                    }).then((result) => {
                        if (result.isConfirmed) form.submit();
                    });
                    return;
                }

                const invoiceId = trigger.dataset.invoiceId;
                Swal.fire({
                    title: 'Delete Invoice #' + invoiceId,
                    text: 'This will unenroll student from course!',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Delete',
                    confirmButtonColor: '#d33',
                }).then((result) => {
                    if (result.isConfirmed) form.submit();
                });
            };

            onMounted(() => {
                if (!studentRoot) {
                    throw new Error('Student page content was not found.');
                }
                studentRoot.addEventListener('click', handleDeleteClick);
            });

            onUnmounted(() => {
                studentRoot?.removeEventListener('click', handleDeleteClick);
            });

            return () => null;
        }
    }).mount('#student-delete-confirm-vue-app');
</script>
@endsection
