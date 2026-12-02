@php
    $studentName = trim(implode(' ', array_filter([
        $payment->student->fname ?? '',
        $payment->student->mname ?? '',
        $payment->student->sname ?? '',
    ])));
    $proofUrl = $payment->payment_proof
        ? asset('media/paymentProof/' . basename($payment->payment_proof))
        : '';
    $proofExtension = strtolower(pathinfo($payment->payment_proof ?? '', PATHINFO_EXTENSION));
    $proofIsImage = in_array($proofExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    $icon = match ($action) {
        'review' => 'check',
        'approve' => 'user-check',
        default => 'eye',
    };
    $label = match ($action) {
        'review' => 'Review payment',
        'approve' => 'Approve payment',
        default => 'View',
    };
@endphp
<button type="button" class="{{ $buttonClass ?? 'dropdown-item' }} payment-details-trigger"
        data-payment-action="{{ $action }}"
        data-review-url="{{ route('payments.review', $payment) }}"
        data-approve-url="{{ route('payments.approve', $payment) }}"
        data-reject-url="{{ route('payments.reject', $payment) }}"
        data-transaction-id="{{ $payment->transaction_id ?? '-' }}"
        data-student-name="{{ $studentName ?: '-' }}"
        data-payment-method="{{ $payment->paymentMethod->name ?? '-' }}"
        data-amount="K{{ number_format((float) $payment->amount_paid, 2) }}"
        data-entered-by="{{ $payment->entered_by ?? '-' }}"
        data-date="{{ $payment->created_at ? $payment->created_at->format('j F, Y') : '-' }}"
        data-status="{{ ucfirst($payment->status ?? 'approved') }}"
        data-proof-url="{{ $proofUrl }}"
        data-proof-image="{{ $proofIsImage ? 'true' : 'false' }}"
        data-rejection-reason="{{ $payment->rejection_reason ?? '' }}">
    <i class="fa fa-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
</button>
