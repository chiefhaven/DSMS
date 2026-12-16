@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Payments</h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb">

            @if(Session::has('message'))
            <div class="alert alert-info">
              {{Session::get('message')}}
            </div>
          @endif

          @can('manage administration')
            <div class="">
                {{--  <a class="btn btn-primary" href="/addpayment" data-bs-target="#modal-block-vcenter">
                    <i class="fa fa-file-invoice-dollar"></i>&nbsp; Add payment
                </a>  --}}
            </div>
            @endcan
        </nav>
      </div>
    </div>
  </div>

    <div class="content content-full" id="payments">
        <div class="block block-rounded block-bordered">
            <div class="block-content">
                <div v-if="loadingData" class="table-responsive" aria-busy="true" aria-label="Loading payments">
                    <table class="table table-bordered table-striped table-vcenter mb-0" aria-hidden="true">
                        <thead>
                            <tr>
                                @for ($column = 0; $column < 8; $column++)
                                    <th><span class="payment-table-skeleton" style="width: 70%; height: 12px;"></span></th>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            @for ($row = 0; $row < 6; $row++)
                                <tr>
                                    @for ($column = 0; $column < 8; $column++)
                                        <td>
                                            <span class="payment-table-skeleton" style="width: {{ 45 + (($row * 17 + $column * 13) % 46) }}%; height: 14px;"></span>
                                        </td>
                                    @endfor
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>

                <!-- DataTable -->
                <div v-show="!loadingData" class="table-responsive">
                <table id="paymentsTable" class="table table-bordered table-striped table-vcenter">
                    <thead class="thead-dark">
                    <tr>
                        <th class="text-center" style="min-width: 100px;">Actions</th>
                        <th class="" style="min-width: 10em">Reference number</th>
                        <th style="min-width: 10em">Student</th>
                        <th style="min-width: 10em;">Payment Method</th>
                        <th style="min-width: 10em;">Amount</th>
                        <th style="min-width: 10em;">Entered By</th>
                        <th style="min-width: 10em;">Status</th>
                        <th style="min-width: 10em;">Date</th>
                    </tr>
                    </thead>
                </table>
                </div>
            </div>
        </div>
    </div>

    @include('payments.partials.workflow-modals')

    <script setup>

        const payments = createApp({
          setup() {
            const loadingData = ref(true);
            const paymentsTableElement = document.getElementById('paymentsTable');

            onMounted(() => {
              if (!paymentsTableElement) {
                throw new Error('Payments table was not found.');
              }
              paymentsTableElement.addEventListener('click', handleDeleteClick);
              nextTick(() => {
                setTimeout(() => {
                  getPayments();
                }, 100);
              });
            });

            onUnmounted(() => {
              paymentsTableElement?.removeEventListener('click', handleDeleteClick);
            });

            const reloadTable = () => {
              if ($.fn.DataTable.isDataTable('#paymentsTable')) {
                $('#paymentsTable').DataTable().ajax.reload();
              }
            };

            const getPayments = () => {
              NProgress.start();
              loadingData.value = true;

              // Destroy old DataTable instance if exists
              if ($.fn.DataTable.isDataTable('#paymentsTable')) {
                $('#paymentsTable').DataTable().destroy();
              }

              $('#paymentsTable').DataTable({
                serverSide: true,
                processing: true,
                scrollCollapse: true,
                scrollX: true,
                ajax: async function (data, callback) {
                  try {
                    const csrfToken = $('meta[name="csrf-token"]').attr('content');
                    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;

                    const response = await axios.get("{{ route('payments.data') }}", {
                      params: data,
                      withCredentials: true,
                      headers: {
                        'X-CSRF-TOKEN': csrfToken,
                      },
                    });

                    callback(response.data);
                    console.log(response.data)
                  } catch (error) {
                    let errorMessage = 'An error occurred while fetching data. Please try again later.';

                    if (error.response?.data?.error) {
                      errorMessage = error.response.data.error;
                    } else if (error.response?.data) {
                      errorMessage = error.response.data;
                    }

                    if ([401, 403, 409].includes(error.response?.status)) {
                      showError('Session expired, reloading...');
                      setTimeout(() => window.location.reload(), 1500);
                    } else {
                      showError('Something went wrong');
                      console.error(error);
                    }
                  } finally {
                    loadingData.value = false;
                    NProgress.done();
                  }
                },
                columns: [
                    {
                        data: 'actions',
                        className: 'text-center',
                        orderable: false,
                        width: '100px'
                    },
                    {
                        data: 'transaction_id',
                        width: 'auto'
                    },
                    {
                        data: 'student',
                        width: 'auto',
                        className: 'text-title',
                    },
                    {
                        data: 'payment_method',
                        width: '20%'
                    },
                    {
                        data: 'amount',
                        className: 'text-right',
                        width: '15%'
                    },
                    {
                        data: 'entered_by',
                        width: '15%'
                    },
                    {
                        data: 'status',
                        className: 'text-center',
                        width: '10%'
                    },
                    {
                        data: 'date',
                        width: '15%'
                    },
                ],
              });
            };

            const handleDeleteClick = (event) => {
              const trigger = event.target instanceof Element
                ? event.target.closest('.delete-confirm')
                : null;
              if (!trigger || !paymentsTableElement?.contains(trigger)) return;

              event.preventDefault();
              const form = trigger.closest('form');
              if (!form) {
                throw new Error('Payment delete form was not found.');
              }

              Swal.fire({
                title: 'Delete payment',
                text: 'Do you want to delete this payment?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Delete!',
                cancelButtonText: 'Cancel',
              }).then((result) => {
                if (result.isConfirmed) {
                  form.submit();
                  $('#paymentsTable').DataTable().ajax.reload();
                }
              });
            };

            const showError = (
              message,
              detail,
              { confirmText = 'OK', icon = 'error' } = {}
            ) => {
              const baseOptions = {
                icon,
                title: message,
                text: detail,
                confirmButtonText: confirmText,
                didOpen: (toast) => {
                  toast.addEventListener('mouseenter', Swal.stopTimer);
                  toast.addEventListener('mouseleave', Swal.resumeTimer);
                },
              };

              const cleanOptions = Object.fromEntries(
                Object.entries(baseOptions).filter(([_, v]) => v !== undefined)
              );

              return Swal.fire(cleanOptions);
            };

            const showAlert = (
              message = '',
              detail = '',
              { icon = 'info' } = {}
            ) => {
              const baseOptions = {
                icon,
                toast: true,
                timer: 3000,
                timerProgressBar: true,
                position: 'top-end',
                showConfirmButton: false,
                didOpen: (toast) => {
                  toast.addEventListener('mouseenter', Swal.stopTimer);
                  toast.addEventListener('mouseleave', Swal.resumeTimer);
                },
              };

              if (message) baseOptions.title = message;
              if (detail) baseOptions.text = detail;

              return Swal.fire(baseOptions);
            };

            return {
              reloadTable,
              loadingData,
            };
          },
        });

        payments.mount('#payments');

    </script>

    <style>
        #payments .payment-table-skeleton {
            display: block;
            border-radius: .375rem;
            background: linear-gradient(90deg, #e9edf3 25%, #f4f7fb 50%, #e9edf3 75%);
            background-size: 200% 100%;
            animation: payment-table-shimmer 1.4s ease-in-out infinite;
        }

        @keyframes payment-table-shimmer {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
    </style>

<!-- END Hero -->


@endsection
