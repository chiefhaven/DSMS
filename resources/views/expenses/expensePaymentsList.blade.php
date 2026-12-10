@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div id="expensePaymentList">
    <div class="bg-body-light">
        <div class="content content-full">
        <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
            <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Expense payments</h1>
            @can('report expense payments')
                <x-actions-dropdown class="flex-shrink-0">
                    <div class="p-2">
                        @include('expenses.partials.reportModal', ['renderModal' => false])
                    </div>
                </x-actions-dropdown>
            @endcan
        </div>
        </div>
    </div>
    @can('report expense payments')
        @include('expenses.partials.reportModal', ['renderControl' => false])
    @endcan

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-content">
                <!-- Skeleton loader -->
                <div v-if="loadingData" class="table-responsive" role="status" aria-label="Loading expense payments">
                    <span class="visually-hidden">Loading expense payments...</span>
                    <table class="table table-bordered table-striped table-vcenter mb-0" aria-hidden="true">
                        <thead>
                            <tr>
                                <th v-for="column in 8" :key="'heading-' + column">
                                    <span class="expense-payment-skeleton" style="height: 12px; width: 70%;"></span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in 8" :key="'row-' + row">
                                <td v-for="column in 8" :key="'cell-' + row + '-' + column">
                                    <span
                                        class="expense-payment-skeleton"
                                        :style="{ height: '14px', width: (45 + ((row * 7 + column * 13) % 46)) + '%' }">
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- DataTable -->
                <div v-show="!loadingData" class="table-responsive">
                <table id="expensePaymentsTable" class="table table-bordered table-striped table-vcenter">
                    <thead class="thead-dark">
                    <tr>
                        <th class="text-center" style="min-width: 7em;">Actions</th>
                        <th style="min-width: 12rem;">Student</th>
                        <th style="min-width: 12rem;">Group</th>
                        <th class="text-center" style="min-width: 7rem;">Expense type</th>
                        <th class="text-center" style="min-width: 7rem;">Amount</th>
                        <th class="text-center" style="min-width: 10rem;">Payment method</th>
                        <th style="min-width: 10rem;">Paid by</th>
                        <th style="min-width: 10rem;">Date paid</th>
                    </tr>
                    </thead>
                </table>
                </div>
            </div>
        </div>
    </div>
  </div>
    <script setup>

        const expensePaymentList = createApp({
          setup() {
            const loadingData = ref(true);
            const status = ref('all');
            const period = ref(" ");
            const startDate = ref('');
            const endDate = ref('');

            const reloadTable = (val) => {
              status.value = val;
              if ($.fn.DataTable.isDataTable('#expensePaymentsTable')) {
                $('#expensePaymentsTable').DataTable().ajax.reload();
              }
            };

            const getExpensePayments = () => {
              NProgress.start();
              loadingData.value = true;

              if ($.fn.DataTable.isDataTable('#expensePaymentsTable')) {
                $('#expensePaymentsTable').DataTable().destroy();
              }

              $('#expensePaymentsTable').DataTable({
                serverSide: true,
                processing: true,
                scrollCollapse: true,
                scrollX: true,
                ajax: async function (data, callback) {
                  try {
                    const csrfToken = $('meta[name="csrf-token"]').attr('content');
                    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;

                    const response = await axios.get('/api/expense-payments', {
                      params: { ...data },
                      withCredentials: true,
                      headers: { 'X-CSRF-TOKEN': csrfToken },
                    });

                    callback(response.data);
                  } catch (error) {
                    let errorMessage = 'An error occurred while fetching data.';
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
                  { data: 'actions', className: 'text-center', orderable: false },
                  { data: 'student' },
                  { data: 'group' },
                  { data: 'expense_type' },
                  { data: 'amount', className: 'text-end' },
                  { data: 'payment_method' },
                  { data: 'paid_by', className: 'text-center' },
                  { data: 'date_paid', className: 'text-center' },
                ],
                drawCallback: function () {
                  $('.delete-confirm').on('click', function (e) {
                    e.preventDefault();
                    const form = $(this).closest('form');
                    Swal.fire({
                        title: 'Delete payment',
                        text: 'Do you want to delete this payment?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Delete!',
                        cancelButtonText: 'Cancel',
                        customClass: {
                          confirmButton: 'btn btn-danger rounded-pill px-4 me-2',
                          cancelButton: 'btn btn-outline-secondary rounded-pill px-4'
                        },
                        buttonsStyling: false
                      }).then((result) => {
                        if (result.isConfirmed) {
                            axios.post('/api/delete-payment/' + paymentId)
                            .then(() => {
                              showSuccess('Payment reversed successfully.');
                              $('#expensePaymentsTable').DataTable().ajax.reload();
                            })
                            .catch((error) => {
                              showError('Failed to delete payment.');
                              console.error(error);
                            });
                            $('#expensePaymentsTable').DataTable().ajax.reload();
                        }
                      });
                  });
                },
              });
            };

            const showError = (message, detail, { confirmText = 'OK', icon = 'error' } = {}) => {
              const baseOptions = {
                icon,
                title: message,
                text: detail,
                confirmButtonText: confirmText,
              };
              return Swal.fire(baseOptions);
            };

            const handlePeriodChange = () => {
                if (period.value === 'custom') {
                    let modal = new bootstrap.Modal(document.getElementById('customDateModal'));
                    modal.show();
                } else {
                    downloadSummary();
                }
            };

            const downloadSummary = async () => {
                if (!period.value) {
                    showError("Please select a period.", "error");
                    return;
                }

                let url = `/expensePaymentReportSummary?period=${period.value}`;
                if (period.value === 'custom') {
                    if (!startDate.value || !endDate.value) {
                        showError("Please select both start and end dates.", "error");
                        return;
                    }
                    url += `&start_date=${startDate.value}&end_date=${endDate.value}`;
                }

                NProgress.start();
                try {
                    window.open(url, '_blank');
                    document.getElementById('customDateModal').querySelector('.btn-close').click(); // Close modal
                } catch (err) {
                    console.error("Failed to fetch data", err);
                } finally {
                    NProgress.done();
                }
            };

            const showAlert = (message = '', detail = '', { icon = 'info' } = {}) => {
              const baseOptions = {
                icon,
                toast: true,
                timer: 3000,
                timerProgressBar: true,
                position: 'top-end',
                showConfirmButton: false,
              };
              if (message) baseOptions.title = message;
              if (detail) baseOptions.text = detail;
              return Swal.fire(baseOptions);
            };

            const showSuccess = (message) => {
              return showAlert(message, '', { icon: 'success' });
            };

            const deletePayment = (paymentId) => {
              Swal.fire({
                title: 'Delete Payment',
                text: 'Are you sure you want to delete this payment?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes',
                customClass: {
                    confirmButton: 'btn btn-danger rounded-pill px-4 me-2',
                    cancelButton: 'btn btn-outline-secondary rounded-pill px-4'
                  },
              }).then((result) => {
                if (result.isConfirmed) {
                    axios.post('/api/delete-payment/' + paymentId)
                    .then(() => {
                      showSuccess('Payment deleted successfully.');
                      $('#expensePaymentsTable').DataTable().ajax.reload();
                    })
                    .catch((error) => {
                      showError('Failed to delete payment.');
                      console.error(error);
                    });
                }
              });
            };

            onMounted(() => {
              nextTick(() => {
                getExpensePayments();
                window.deletePayment = deletePayment;
              });
            });

            return {
                reloadTable,
                loadingData,
                deletePayment,
                handlePeriodChange,
                downloadSummary,
                period,
                startDate,
                endDate
            };
          },
        });

        expensePaymentList.mount('#expensePaymentList');
    </script>
    <style>
        .expense-payment-skeleton {
            display: inline-block;
            border-radius: 0.375rem;
            background: linear-gradient(90deg, #e9edf3 25%, #f4f7fb 50%, #e9edf3 75%);
            background-size: 200% 100%;
            animation: expense-payment-skeleton-shimmer 1.4s ease-in-out infinite;
        }

        @keyframes expense-payment-skeleton-shimmer {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
    </style>
<!-- END Hero -->
@endsection
