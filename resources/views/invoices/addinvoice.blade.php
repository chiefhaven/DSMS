@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-light my-2 my-sm-3">Enroll <strong>{{$student->fname}} {{$student->mname}} {{$student->sname}}</strong></h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb"></nav>
      </div>
    </div>
  </div>

  <div class="content content-full">
    <div class="block block-rounded">
        <div class="block-content">
            <div class="row">
                <div class="col-lg-12 col-xl-12">
                    <div id="invoiceCreationForm">
                    <form class="mb-5" action="{{ route('invoices.store') }}" method="post" enctype="multipart/form-data" @submit.prevent="disableSubmit">
                            @csrf
                            <input type="text" class="form-control" id="student" name="student" placeholder="Student" value="{{$student->id}}" hidden>

                        <div class="row">
                            <div class="col-6 form-floating mb-4">
                                <input type="text" class="form-control" id="date_created" name="date_created" placeholder="Enter invoice date" value="12/07/2022">
                                <label class="px-4" for="invoice_discount">Date</label>
                            </div>
                            <div class="col-6 form-floating mb-4">
                                <input type="text" class="form-control" id="invoice_due_date" name="invoice_due_date" placeholder="Enter invoice due date" value="12/07/2022">
                                <label class="px-4" for="invoice_discount">Invoice Due Date</label>
                            </div>
                        </div>
                        <div class="col-12 form-floating mb-4">
                            <select class="form-select" id="course" name="course" v-model="selectedCourse">
                            @foreach($course as $course_option)
                                <option value="{{$course_option->name}}"
                                    {{ old('course', $course->last()?->name) === $course_option->name ? 'selected' : '' }}>
                                    {{$course_option->name}} (K{{$course_option->price}})
                                </option>
                            @endforeach
                            </select>
                            <label for="district">Course To Enroll</label>
                        </div>
                        <div class="row">
                            <div class="col-4 form-floating mb-4">
                                <input type="number" class="form-control" id="discount" name="discount" placeholder="Enter discount (Fixed)" value="{{ old('discount', 0) }}" v-model.number="discount" min="0" step="0.01">
                                <label class="px-4" for="invoice_discount">Discout</label>
                            </div>
                            <div class="col-4 form-floating mb-4">
                                <input type="number" class="form-control" id="paid_amount" name="paid_amount" placeholder="Enter discount (Fixed)" value="{{ old('paid_amount', 0) }}" v-model.number="paidAmount" min="0" step="0.01" :max="maximumPayment">
                                <label class="px-4" for="invoice_discount">Amount Paid</label>
                                <div class="invalid-feedback d-block" v-if="paidAmountExceedsMaximum">
                                    Amount paid cannot exceed K@{{ maximumPayment.toLocaleString() }} after discount.
                                </div>
                            </div>
                            <div class="col-4 form-floating mb-4" v-show="paymentProofRequired">
                                <select class="form-select" id="payment_method" name="payment_method" v-model="paymentMethod"
                                    :required="paymentProofRequired" :disabled="!paymentProofRequired">
                                    <option value="" disabled {{ old('payment_method', $defaultPaymentMethodId) ? '' : 'selected' }}>Select method</option>
                                    @foreach ($paymentMethods as $paymentMethod)
                                        <option value="{{ $paymentMethod->getKey() }}"
                                            {{ (string) old('payment_method', $defaultPaymentMethodId) === (string) $paymentMethod->getKey() ? 'selected' : '' }}>
                                            {{ $paymentMethod->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <label class="px-4" for="district">Payment Method</label>
                            </div>
                        </div>
                        <div class="mb-4" v-show="nonCashPaymentRequired">
                            <label class="form-label" for="transaction_number">Transaction/Reference no.</label>
                            <input class="form-control" type="text" id="transaction_number" name="transaction_number"
                                v-model="transactionNumber" :required="nonCashPaymentRequired">
                        </div>
                        <div class="mb-4" v-show="nonCashPaymentRequired">
                            <label class="form-label" for="payment_proof">Proof of payment</label>
                            <input class="form-control" type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,image/webp" ref="paymentProofInput" :required="nonCashPaymentRequired">
                            <div class="form-text">Required for non-cash initial payments. JPG, PNG, or WebP; maximum 5 MB.</div>
                        </div>
                        <x-form-actions :cancel-url="route('students.show', $student->id)" />
                    </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
  </div>
  <!-- END Hero -->
    <script>
        const invoiceCreationForm = createApp({
            setup() {
                const paidAmount = ref(@json((float) old('paid_amount', 0)));
                const discount = ref(@json((float) old('discount', 0)));
                const selectedCourse = ref(@json(old('course', $course->last()?->name)));
                const coursePrices = @json($course->pluck('price', 'name'));
                const paymentMethod = ref(@json(old('payment_method', $defaultPaymentMethodId)));
                const cashPaymentMethodId = @json(optional($paymentMethods->firstWhere('name', 'Cash'))->getKey());
                const transactionNumber = ref(@json(old('transaction_number', '')));
                const paymentProofInput = ref(null);
                const coursePrice = computed(() => Number(coursePrices[selectedCourse.value] || 0));
                const maximumPayment = computed(() =>
                    Math.max(0, coursePrice.value - Number(discount.value || 0))
                );
                const paidAmountExceedsMaximum = computed(() =>
                    Number(paidAmount.value || 0) > maximumPayment.value
                );
                const paymentProofRequired = computed(() => Number(paidAmount.value) > 0);
                const nonCashPaymentRequired = computed(() =>
                    paymentProofRequired.value && String(paymentMethod.value) !== String(cashPaymentMethodId)
                );

                const clearNonCashPaymentDetails = () => {
                    transactionNumber.value = '';
                    if (paymentProofInput.value) {
                        paymentProofInput.value.value = '';
                    }
                };
                watch(paidAmount, (amount) => {
                    if (Number(amount) <= 0) {
                        clearNonCashPaymentDetails();
                    }
                });
                watch(paymentMethod, (method) => {
                    if (String(method) === String(cashPaymentMethodId)) {
                        clearNonCashPaymentDetails();
                    }
                });

                const disableSubmit = (event) => {
                    const button = event.currentTarget.querySelector('button[type="submit"]');
                    if (button) {
                        button.disabled = true;
                        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';
                    }
                    event.currentTarget.submit();
                };

                onMounted(() => {
                    const today = new Date();
                    const day = String(today.getDate()).padStart(2, '0');
                    const month = String(today.getMonth() + 1).padStart(2, '0');
                    const year = today.getFullYear();
                    const date = `${day}-${month}-${year}`;

                    $('#date_created').datepicker({
                        format: 'dd-mm-yyyy',
                        autoclose: true,
                        todayHighlight: true
                    }).datepicker('setDate', date);

                    $('#invoice_due_date').datepicker({
                        format: 'dd-mm-yyyy',
                        autoclose: true,
                        todayHighlight: true
                    }).datepicker('setDate', date);
                });

                @if(session('message') || $errors->any())
                    onMounted(() => {
                        const validationErrors = @json($errors->all());
                        const isError = validationErrors.length > 0;
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: isError ? 'error' : 'success',
                            text: isError ? validationErrors.join(' ') : @json(session('message')),
                            showConfirmButton: false,
                            timer: 5500,
                            timerProgressBar: true
                        });
                    });
                @endif

                return {
                    paidAmount,
                    discount,
                    selectedCourse,
                    maximumPayment,
                    paidAmountExceedsMaximum,
                    paymentMethod,
                    transactionNumber,
                    paymentProofInput,
                    paymentProofRequired,
                    nonCashPaymentRequired,
                    disableSubmit
                };
            }
        });
        invoiceCreationForm.mount('#invoiceCreationForm');

    </script>
@endsection
