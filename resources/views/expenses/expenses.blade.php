@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Expenses</h1>
        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-2 ms-auto">
            @if(Session::has('message'))
            <div class="alert alert-info mb-0">
              {{Session::get('message')}}
            </div>
          @endif

          @can('create expenses')
            <x-actions-dropdown class="align-self-end align-self-sm-center">
                <a class="dropdown-item" href="{{ route('expenses.create') }}">
                    <i class="fa fa-file-invoice-dollar me-1"></i> Add expense
                </a>
            </x-actions-dropdown>
          @endcan
        </div>
      </div>
    </div>
  </div>

    <div class="content content-full" id="expenses">
        <div class="block block-rounded block-bordered">
            <div class="block-content">
                <!-- Skeleton loader -->
                <div v-if="loadingData" class="table-responsive">
                  <table class="table table-bordered table-vcenter mb-0">
                    <thead>
                      <tr>
                        <th v-for="i in 11" :key="'h' + i"><div class="skeleton" style="height: 12px; width: 70%;"></div></th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="r in 8" :key="'r' + r">
                        <td v-for="c in 11" :key="'c' + c">
                          <div class="skeleton" :style="{ height: '14px', width: (50 + ((r * 7 + c * 13) % 45)) + '%' }"></div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- DataTable -->
                <div v-show="!loadingData" class="table-responsive">
                <table id="expensesTable" class="table table-bordered table-striped table-vcenter">
                    <thead class="thead-dark">
                    <tr>
                        <th class="text-center" style="min-width: 7em;">Actions</th>
                        <th style="min-width: 12rem;">Group</th>
                        <th class="text-center" style="min-width: 7rem;">Students count</th>
                        <th class="text-center" style="min-width: 7rem;">Status</th>
                        <th style="min-width: 7rem;">Type</th>
                        <th style="min-width: 10rem;">Description</th>
                        <th style="min-width: 10rem;">Posted by</th>
                        <th style="min-width: 10rem;">Amount/student</th>
                        <th style="min-width: 10rem;">Approved by</th>
                        <th style="min-width: 10rem;">Date Approved</th>
                        <th style="min-width: 10rem;">Last edited</th>
                    </tr>
                    </thead>
                </table>
                </div>
            </div>
        </div>
    </div>
    <script setup>

        const expenses = createApp({
          setup() {
            const showStatusChangeModal = ref(false);
            const loadingData = ref(false);
            const status = ref('all');

            const handleTableClick = (event) => {
              const trigger = event.target.closest('.delete-confirm');
              if (!trigger) return;

              event.preventDefault();
              const form = trigger.closest('form');
              Swal.fire({
                title: 'Delete expense',
                text: 'Do you want to delete this expense?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Delete!',
                cancelButtonText: 'Cancel',
              }).then((result) => {
                if (result.isConfirmed) {
                  form.submit();
                  $('#expensesTable').DataTable().ajax.reload();
                }
              });
            };

            onMounted(() => {
              const table = document.getElementById('expensesTable');
              table.addEventListener('click', handleTableClick);
              nextTick(() => {
                setTimeout(() => {
                  getExpenses();
                }, 100);
              });
            });

            onUnmounted(() => {
              document.getElementById('expensesTable')?.removeEventListener('click', handleTableClick);
            });

            const reloadTable = (val) => {
              status.value = val;
              if ($.fn.DataTable.isDataTable('#expensesTable')) {
                $('#expensesTable').DataTable().ajax.reload();
              }
            };

            const getExpenses = () => {
              NProgress.start();
              loadingData.value = true;

              // Destroy old DataTable instance if exists
              if ($.fn.DataTable.isDataTable('#expensesTable')) {
                $('#expensesTable').DataTable().destroy();
              }

              $('#expensesTable').DataTable({
                serverSide: true,
                processing: false,
                scrollCollapse: true,
                scrollX: true,
                ajax: async function (data, callback) {
                  loadingData.value = true;
                  try {
                    const csrfToken = $('meta[name="csrf-token"]').attr('content');
                    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;

                    const response = await axios.get('/api/expenses', {
                      params: { ...data, status: status.value },
                      withCredentials: true,
                      headers: {
                        'X-CSRF-TOKEN': csrfToken,
                      },
                    });

                    callback(response.data);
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
                    nextTick(() => $('#expensesTable').DataTable().columns.adjust());
                  }
                },
                columns: [
                  { data: 'actions', className: 'text-center', orderable: false },
                  { data: 'group' },
                  { data: 'students' },
                  { data: 'status' },
                  { data: 'type' },
                  { data: 'description' },
                  { data: 'posted_by' },
                  { data: 'amount', className: 'text-right' },
                  { data: 'approved_by' },
                  { data: 'date_approved', className: 'text-center' },
                  { data: 'last_edited', className: 'text-center' },
                ],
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

        expenses.mount('#expenses');
    </script>

    <style>
        .skeleton {
            background: linear-gradient(90deg, #e9edf3 25%, #f4f7fb 50%, #e9edf3 75%);
            background-size: 200% 100%;
            border-radius: 0.375rem;
            animation: skeleton-shimmer 1.4s ease-in-out infinite;
            display: inline-block;
        }
        @keyframes skeleton-shimmer {
            0%   { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
    </style>

<!-- END Hero -->


@endsection
