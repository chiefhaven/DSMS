@extends('layouts.backend')

@section('css_after')
<style>
    #invoice .invoice-panel {
        border: 1px solid var(--bs-border-color, #e5e7eb);
        border-radius: .75rem;
        background: var(--bs-white, #fff);
    }

    #invoice .invoice-metric {
        min-height: 7rem;
    }

    #invoice .invoice-payment-proof {
        width: 8rem;
        max-height: 4.5rem;
        object-fit: contain;
    }

    #paymentProofModal .invoice-proof-preview {
        max-width: 100%;
        max-height: 75vh;
        object-fit: contain;
    }

    #paymentProofModal iframe {
        width: 100%;
        height: 75vh;
        border: 0;
    }
</style>
@endsection

@section('content')
@php
    $invoiceStatus = $invoice->status ?? 'approved';
    $statusClass = match ($invoiceStatus) {
        'pending_review' => 'warning text-dark',
        'reviewed' => 'info text-dark',
        'approved' => 'success',
        'rejected' => 'danger',
        default => 'secondary',
    };
    $statusLabel = match ($invoiceStatus) {
        'pending_review' => 'Pending review',
        'reviewed' => 'Waiting approval',
        'approved' => 'Approved',
        'rejected' => 'Returned for corrections',
        default => str_replace('_', ' ', ucfirst($invoiceStatus)),
    };
    $canReviewInvoice = $invoiceStatus === 'pending_review' && auth()->user()->can('review invoices');
    $canApproveInvoice = $invoiceStatus === 'reviewed' && auth()->user()->can('approve invoices');
    $canRejectInvoice = $canReviewInvoice || $canApproveInvoice;
    $canResubmitInvoice = $invoiceStatus === 'rejected'
        && (string) $invoice->user_id === (string) auth()->id()
        && auth()->user()->can('Enroll students');
    $canPrintInvoice = $invoiceStatus === 'approved' && auth()->user()->can('download invoices');
@endphp

<div class="bg-body-light">
    <div class="content content-full py-4">
        <div>
            <a class="small text-muted text-decoration-none" href="{{ route('invoices.index') }}">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to invoices
            </a>
            <div class="d-flex align-items-center gap-2 mt-2">
                <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                    <h1 class="h3 fw-semibold mb-0">Invoice {{ $invoice->invoice_number }}</h1>
                    <span class="badge rounded-pill bg-{{ $statusClass }}">{{ $statusLabel }}</span>
                </div>
                @if($canPrintInvoice || $canReviewInvoice || $canApproveInvoice || $canRejectInvoice || $canResubmitInvoice)
                    <x-actions-dropdown class="flex-shrink-0">
                        @if($canReviewInvoice)
                            <form method="POST" action="{{ route('invoices.review', $invoice) }}">
                                @csrf
                                @method('PATCH')
                                <button class="dropdown-item" type="submit">Review invoice</button>
                            </form>
                        @endif
                        @if($canApproveInvoice)
                            <form method="POST" action="{{ route('invoices.approve', $invoice) }}">
                                @csrf
                                @method('PATCH')
                                <button class="dropdown-item" type="submit">Approve invoice</button>
                            </form>
                        @endif
                        @if($canRejectInvoice)
                            <button class="dropdown-item text-danger" type="button" data-bs-toggle="modal" data-bs-target="#invoiceRejectModal">Reject</button>
                        @endif
                        @if($canResubmitInvoice)
                            <a class="dropdown-item" href="{{ route('invoices.edit', $invoice) }}">Correct and resubmit</a>
                        @endif
                        @if($canPrintInvoice)
                            <a class="dropdown-item" href="{{ url('/invoice-pdf', $invoice->id) }}">
                                <i class="si si-printer me-2"></i>Print invoice
                            </a>
                        @endif
                    </x-actions-dropdown>
                @endif
            </div>
            <p class="text-muted mb-0 mt-1">
                Created {{ $invoice->created_at ? $invoice->created_at->format('j F, Y') : '-' }}
            </p>
        </div>
    </div>
</div>

@if($invoiceStatus === 'rejected')
    <div class="content content-full pt-3">
        <div class="alert alert-danger mb-0" role="alert">
            <h2 class="h6 fw-semibold">Returned for corrections</h2>
            <p class="mb-0"><strong>Rejection note:</strong> {{ $invoice->rejection_reason }}</p>
        </div>
    </div>
@endif

<main id="invoice" class="content content-full py-4">
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="invoice-panel invoice-metric p-3 p-lg-4">
                <div class="small text-muted text-uppercase fw-semibold">Invoice total</div>
                <div class="fs-3 fw-bold mt-2">K{{ number_format($invoice->invoice_total, 2) }}</div>
                <div class="small text-muted">Course fees after discount</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="invoice-panel invoice-metric p-3 p-lg-4">
                <div class="small text-muted text-uppercase fw-semibold">Paid</div>
                <div class="fs-3 fw-bold text-success mt-2">K{{ number_format($invoice->invoice_amount_paid, 2) }}</div>
                <div class="small text-muted">Payment status follows the invoice review and approval stages</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="invoice-panel invoice-metric p-3 p-lg-4">
                <div class="small text-muted text-uppercase fw-semibold">Balance due</div>
                <div class="fs-3 fw-bold {{ $invoice->invoice_balance > 0 ? 'text-danger' : 'text-success' }} mt-2">
                    K{{ number_format($invoice->invoice_balance, 2) }}
                </div>
                <div class="small text-muted">
                    Due {{ $invoice->invoice_payment_due_date ? $invoice->invoice_payment_due_date->format('j F, Y') : '-' }}
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <section class="invoice-panel mb-4">
                <div class="p-3 p-lg-4 border-bottom d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <h2 class="h5 fw-semibold mb-1">Invoice details</h2>
                        <p class="small text-muted mb-0">Course, fees and discount</p>
                    </div>
                    <span class="small text-muted">Invoice date: {{ $invoice->date_created ? $invoice->date_created->format('j F, Y') : '-' }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Course</th>
                                <th class="text-end">Course price</th>
                                <th class="text-end">Discount</th>
                                <th class="text-end">Invoice total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $invoice->course->name ?? 'Course unavailable' }}</div>
                                    @if($invoice->course?->short_description)
                                        <div class="small text-muted">{{ $invoice->course->short_description }}</div>
                                    @endif
                                </td>
                                <td class="text-end">K{{ number_format($invoice->course_price, 2) }}</td>
                                <td class="text-end">K{{ number_format($invoice->invoice_discount, 2) }}</td>
                                <td class="text-end fw-semibold">K{{ number_format($invoice->invoice_total, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="p-3 p-lg-4">
                    <div class="row justify-content-end">
                        <div class="col-sm-8 col-md-6">
                            <div class="d-flex justify-content-between py-1">
                                <span class="text-muted">Subtotal</span>
                                <span>K{{ number_format($invoice->course_price, 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between py-1">
                                <span class="text-muted">Discount</span>
                                <span>- K{{ number_format($invoice->invoice_discount, 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between border-top mt-2 pt-2 fw-bold">
                                <span>Total due</span>
                                <span>K{{ number_format($invoice->invoice_balance, 2) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            @canany(['view fee payments', 'review invoices', 'approve invoices', 'review fee payments', 'approve fee payments'])
                <section class="invoice-panel">
                    <div class="p-3 p-lg-4 border-bottom">
                        <h2 class="h5 fw-semibold mb-1">Payments and proofs</h2>
                        <p class="small text-muted mb-0">Recorded payments for this student</p>
                    </div>
                    @if($payments->isEmpty())
                        <div class="p-4 text-center text-muted">
                            <i class="fa fa-receipt fs-3 d-block mb-2" aria-hidden="true"></i>
                            No payment records have been recorded for this student.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Date</th>
                                        <th>Reference</th>
                                        <th>Method</th>
                                        <th>Entered by</th>
                                        <th class="text-end">Amount</th>
                                        <th>Status</th>
                                        @if($invoiceStatus === 'approved' && (auth()->user()->can('review fee payments') || auth()->user()->can('approve fee payments')))
                                            <th>Actions</th>
                                        @endif
                                        <th>Proof</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($payments as $payment)
                                        <tr>
                                            <td>{{ $payment->created_at ? $payment->created_at->format('j M, Y') : '-' }}</td>
                                            <td>{{ $payment->transaction_id ?? '-' }}</td>
                                            <td>{{ $payment->paymentMethod->name ?? '-' }}</td>
                                            <td>{{ $payment->entered_by ?? '-' }}</td>
                                            <td class="text-end fw-semibold">K{{ number_format($payment->amount_paid, 2) }}</td>
                                            @php
                                                $paymentStatus = $payment->status ?? 'approved';
                                                $paymentStatusClass = match ($paymentStatus) {
                                                    'reviewing' => 'warning text-dark',
                                                    'reviewed' => 'info text-dark',
                                                    'approved' => 'success',
                                                    default => 'secondary',
                                                };
                                                $paymentStatusLabel = ucfirst($paymentStatus);
                                            @endphp
                                            <td><span class="badge rounded-pill bg-{{ $paymentStatusClass }}">{{ $paymentStatusLabel }}</span></td>
                                            @if($invoiceStatus === 'approved' && (auth()->user()->can('review fee payments') || auth()->user()->can('approve fee payments')))
                                                <td>
                                                    @if($payment->status === 'reviewing' && auth()->user()->can('review fee payments'))
                                                        <form method="POST" action="{{ route('payments.review', $payment) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn btn-sm btn-outline-primary">Review</button>
                                                        </form>
                                                    @elseif($payment->status === 'reviewed' && auth()->user()->can('approve fee payments'))
                                                        <form method="POST" action="{{ route('payments.approve', $payment) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn btn-sm btn-outline-success">Approve</button>
                                                        </form>
                                                    @else
                                                        <span class="small text-muted">-</span>
                                                    @endif
                                                </td>
                                            @endif
                                            <td>
                                                @if($payment->payment_proof)
                                                    @php
                                                        $proofFile = basename($payment->payment_proof);
                                                        $proofUrl = asset('media/paymentProof/' . $proofFile);
                                                        $proofExtension = strtolower(pathinfo($proofFile, PATHINFO_EXTENSION));
                                                    @endphp
                                                    <button
                                                        type="button"
                                                        class="btn btn-link p-0"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#paymentProofModal"
                                                        data-proof-url="{{ $proofUrl }}"
                                                        data-proof-image="{{ in_array($proofExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'true' : 'false' }}"
                                                        data-proof-title="Payment proof"
                                                        aria-label="View payment proof"
                                                    >
                                                        @if(in_array($proofExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true))
                                                            <img src="{{ $proofUrl }}" alt="Payment proof" class="img-thumbnail invoice-payment-proof">
                                                        @else
                                                            <span class="btn btn-sm btn-outline-primary">View proof</span>
                                                        @endif
                                                    </button>
                                                @else
                                                    <span class="small text-muted">No proof uploaded</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endcanany
        </div>

        <aside class="col-lg-4">
            <section class="invoice-panel p-3 p-lg-4 mb-4">
                <h2 class="h5 fw-semibold mb-3">Student</h2>
                <div class="fw-semibold fs-5">{{ $invoice->student->fname }} {{ $invoice->student->mname }} {{ $invoice->student->sname }}</div>
                <div class="small text-muted mb-3">{{ $invoice->student->student_number ?? 'Student number pending approval' }}</div>
                <dl class="row small mb-0">
                    <dt class="col-4 text-muted fw-normal">Phone</dt>
                    <dd class="col-8">{{ $invoice->student->phone ?? '-' }}</dd>
                    <dt class="col-4 text-muted fw-normal">Email</dt>
                    <dd class="col-8 text-break">{{ $invoice->student->user->email ?? '-' }}</dd>
                    <dt class="col-4 text-muted fw-normal">Address</dt>
                    <dd class="col-8">{{ $invoice->student->address ?? '-' }}</dd>
                    <dt class="col-4 text-muted fw-normal">District</dt>
                    <dd class="col-8">{{ $invoice->student->district->name ?? '-' }}</dd>
                </dl>
            </section>

        </aside>
    </div>

    @if($canReviewInvoice || $canApproveInvoice || $canRejectInvoice || $canResubmitInvoice)
        <div class="invoice-panel mt-4 p-3 d-flex flex-wrap justify-content-end gap-2">
            @if($canReviewInvoice)
                <form method="POST" action="{{ route('invoices.review', $invoice) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-primary" type="submit">Review and send for approval</button>
                </form>
            @endif
            @if($canApproveInvoice)
                <form method="POST" action="{{ route('invoices.approve', $invoice) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-success" type="submit">
                        {{ $invoice->invoice_amount_paid > 0 ? 'Approve invoice, payment and enroll' : 'Approve invoice and enroll student' }}
                    </button>
                </form>
            @endif
            @if($canRejectInvoice)
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#invoiceRejectModal">
                    Reject
                </button>
            @endif
            @if($canResubmitInvoice)
                <a class="btn btn-primary" href="{{ route('invoices.edit', $invoice) }}">Correct and resubmit</a>
            @endif
        </div>
    @endif

    @if($canRejectInvoice)
        <div class="modal fade" id="invoiceRejectModal" tabindex="-1" aria-labelledby="invoiceRejectModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ route('invoices.reject', $invoice) }}">
                    @csrf
                    @method('PATCH')
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="invoiceRejectModalLabel">Return invoice for corrections</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" for="invoiceRejectionReason">Rejection note <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="invoiceRejectionReason" name="rejection_reason" rows="4" maxlength="2000" required>{{ old('rejection_reason') }}</textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Reject and return to creator</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @canany(['view fee payments', 'review invoices', 'approve invoices', 'review fee payments', 'approve fee payments'])
        <div class="modal fade" id="paymentProofModal" tabindex="-1" aria-labelledby="paymentProofModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="paymentProofModalLabel" data-proof-modal-title>Payment proof</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <img class="invoice-proof-preview d-none" data-proof-modal-image alt="Payment proof">
                        <iframe class="d-none" data-proof-modal-frame title="Payment proof document"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('paymentProofModal');
                const image = modal.querySelector('[data-proof-modal-image]');
                const frame = modal.querySelector('[data-proof-modal-frame]');

                modal.addEventListener('show.bs.modal', function (event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) return;

                    const proofUrl = trigger.getAttribute('data-proof-url');
                    const isImage = trigger.getAttribute('data-proof-image') === 'true';
                    modal.querySelector('[data-proof-modal-title]').textContent =
                        trigger.getAttribute('data-proof-title') || 'Payment proof';

                    image.classList.toggle('d-none', !isImage);
                    frame.classList.toggle('d-none', isImage);
                    image.src = isImage ? proofUrl : '';
                    frame.src = isImage ? '' : proofUrl;
                });

                modal.addEventListener('hidden.bs.modal', function () {
                    image.src = '';
                    frame.src = '';
                });
            });
        </script>
    @endcanany
</main>
@endsection
