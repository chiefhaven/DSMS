@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Edit Invoice {{$invoice->invoice_number}}</h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb"></nav>
      </div>
    </div>
  </div>

  <div class="content content-full">
    @if(Session::has('message'))
            <div class="alert alert-success">
              {{Session::get('message')}}
            </div>
          @endif

          @if ($errors->any())
              <div class="alert alert-danger">
                  <ul>
                      @foreach ($errors->all() as $error)
                          <li>{{ $error }}</li>
                      @endforeach
                  </ul>
              </div>
          @endif
    @if($invoice->status === 'rejected')
        <div class="alert alert-danger">
            <strong>Correction required:</strong> {{ $invoice->rejection_reason }}
            <div class="mt-2">Update the invoice details and resubmit it for review. Any submitted payment remains pending approval.</div>
        </div>
    @endif
    <div class="block block-rounded">
    <div class="block-content">
        <div class="row">
            <div class="col-lg-12 col-xl-12">
                <form id="edit-invoice-app" class="mb-5" action="{{ route('invoices.update', $invoice->id) }}" method="POST" enctype="multipart/form-data">
                        @method('PUT')
                        @csrf
                        <input type="text" name="invoice_number" id="invoice_number" value="{{$invoice->invoice_number}}" hidden>
                    <div class="row">
                        <div class="col-6 form-floating mb-4">
                            <select class="form-select" id="student" name="student">
                                <option value="{{$invoice->student->id}}"><strong>{{$invoice->student->fname}} {{$invoice->student->sname}}</strong></option>
                            </select>
                            <label class="px-4" for="example-ltf-email">Select student</label>
                        </div>
                        <div class="col-3 form-floating mb-4">
                            <input type="datetime-local" class="form-control" id="date_created" name="date_created" placeholder="Enter invoice date" value="{{$invoice->date_created}}">
                            <label class="px-4" for="invoice_discount">Date</label>
                        </div>
                        <div class="col-3 form-floating mb-4">
                            <input type="datetime-local" class="form-control" id="invoice_due_date" name="invoice_due_date" placeholder="Enter invoice due date" value="{{$invoice->invoice_payment_due_date}}">
                            <label for="invoice_discount">Invoice Due Date</label>
                        </div>
                    </div>
                    <div class="col-12 form-floating mb-4">
                        <select class="form-select" id="course" name="course">
                          @foreach($courses as $course)
                            <option value="{{$course->name}}" {{ $course->id == $invoice->course_id ? 'selected' : '' }}>{{$course->name}}</option>
                          @endforeach
                        </select>
                        <label for="district">Course To Enroll</label>
                    </div>
                    <div class="row">
                        <div class="col-4 form-floating mb-4">
                            <input type="number" class="form-control" id="discount" name="discount" placeholder="Enter discount (Fixed)" value="{{$invoice->invoice_discount}}">
                            <label class="px-4" for="invoice_discount">Discout</label>
                        </div>
                        @if($invoice->status === 'rejected' && $correctionPayment)
                            <div class="col-4 form-floating mb-4">
                                <input type="number" class="form-control" id="paid_amount" name="paid_amount" value="{{ old('paid_amount', $correctionPayment->amount_paid) }}" min="1" step="0.01" required>
                                <label class="px-4" for="paid_amount">Submitted payment amount</label>
                            </div>
                            <div class="col-4 form-floating mb-4">
                                <select class="form-select" id="payment_method" name="payment_method" required ref="paymentMethod" @change="updatePaymentRequirements">
                                    @foreach($paymentMethods as $paymentMethod)
                                        <option value="{{ $paymentMethod->getKey() }}"
                                            {{ (string) old('payment_method', $correctionPayment->payment_method_id) === (string) $paymentMethod->getKey() ? 'selected' : '' }}>
                                            {{ $paymentMethod->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <label class="px-4" for="payment_method">Payment method</label>
                            </div>
                        @elseif($invoice->status !== 'rejected')
                            <div class="col-4 form-floating mb-4">
                                <input type="number" class="form-control" id="paid_amount" name="paid_amount" placeholder="Enter discount (Fixed)" value="{{$invoice->invoice_amount_paid}}">
                                <label class="px-4" for="invoice_discount">Amount Paid</label>
                            </div>
                            <div class="col-4 form-floating mb-4">
                                <select class="form-select" id="payment_method" name="payment_method">
                                    <option value="cash" selected>Cash</option>
                                </select>
                                <label class="px-4" for="district">Payment Method</label>
                            </div>
                        @endif
                    </div>
                    @if($invoice->status === 'rejected' && $correctionPayment)
                        <div class="mb-4">
                            <label class="form-label" for="transaction_number">Transaction/reference number</label>
                            <input class="form-control" type="text" id="transaction_number" name="transaction_number" ref="transactionNumber"
                                value="{{ old('transaction_number', $correctionPayment->transaction_id) }}">
                            <div class="form-text">Required for non-cash payments.</div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="payment_proof">Replacement payment proof</label>
                            <input class="form-control" type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,image/webp" ref="paymentProof">
                            <div class="form-text">Required for non-cash payments. JPG, PNG, or WebP; maximum 5 MB.</div>
                            @if($correctionPayment->payment_proof)
                                <div class="mt-2">
                                    Current proof:
                                    <a href="{{ asset('media/paymentProof/' . basename($correctionPayment->payment_proof)) }}" target="_blank" rel="noopener">View submitted proof</a>
                                </div>
                            @endif
                        </div>
                    @endif
                    <div class="col-4 form-floating mb-4">
                        <select class="form-select" id="classroom" name="classroom">
                          @foreach($classrooms as $classroom)
                            <option value="{{$classroom->id}}" {{ $classroom->id == $invoice->student->classroom_id ? 'selected' : '' }}>
                                {{$classroom->name}}
                            </option>
                          @endforeach
                        </select>
                        <label for="district">Assign classroom</label>
                    </div>
                    @if($invoice->status === 'rejected')
                        <div class="d-flex justify-content-end gap-2 mb-4">
                            <a class="btn btn-light" href="{{ route('invoices.show', $invoice) }}">Cancel</a>
                            <button class="btn btn-primary" type="submit">Save corrections and resubmit</button>
                        </div>
                    @else
                        <x-form-actions :cancel-url="route('invoices.index')" />
                    @endif
                </form>
            </div>
        </div>
    </div>
    </div>
  </div>
  <!-- END Hero -->

<script>
    createApp({
        setup() {
            const { onMounted, ref } = Vue;
            const paymentMethod = ref(null);
            const transactionNumber = ref(null);
            const paymentProof = ref(null);
            const cashMethodId = @json((string) $cashPaymentMethodId);

            const updatePaymentRequirements = () => {
                if (!paymentMethod.value || !transactionNumber.value || !paymentProof.value) {
                    return;
                }

                const nonCash = paymentMethod.value.value !== cashMethodId;
                transactionNumber.value.required = nonCash;
                paymentProof.value.required = nonCash;
            };

            onMounted(updatePaymentRequirements);

            return {
                paymentMethod,
                transactionNumber,
                paymentProof,
                updatePaymentRequirements,
            };
        }
    }).mount('#edit-invoice-app');
</script>

@endsection
