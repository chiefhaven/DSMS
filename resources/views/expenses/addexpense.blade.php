@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Add expense</h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb">
            @if(Session::has('message'))
                <div class="alert alert-info">
                    {{Session::get('message')}}
                </div>
            @endif
        </nav>
      </div>
    </div>
  </div>

<div class="content content-full" id="expense">
<div class="row">
    <div class="col-md-5 block-rounded block-bordered">
        <div class="block block-rounded block-themed block-transparent mb-0" style="background-color:#ffffff">
            <div class="block-content">
                <form class="mb-5" action="{{ route('expenses.store') }}" method="post" enctype="multipart/form-data" onsubmit="return true;">
                    @csrf
                    <div class="col-12 form-floating mb-4">
                        <input type="text" class="form-control" id="expense_group_name" name="expense_group_name" v-model="state.expenseGroupName" placeholder="DD MM YY" required>
                        <label for="invoice_discount">Booking Date</label>
                    </div>
                    <div class="col-12 form-floating mb-4">
                        <select class="form-control" id="expenseGroupType" name="expenseGroupType" v-model="state.expenseGroupType" placeholder="Select expense Type" :disabled="state.isAddingStudent || Object.keys(state.selectedStudents).length != 0">
                            <option v-for="option in expenseTypes" :value="option.id">
                                @{{ option.name }}
                            </option>
                        </select>
                        <label for="expenseGroupType">Group Expense Type</label>
                    </div>
                    <div class="col-12 form-floating mb-4">
                        <input type="text" class="form-control" id="expense_description" name="expense_description" v-model="state.expenseDescription" placeholder="Enter Expense Description">
                        <label for="invoice_discount">Expense notes</label>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-7 block block-rounded block-bordered">
        <h2 class="flex-grow-1 fs-4 fw-semibold my-2 my-sm-3">Add student to the group</h2>
            <div v-if="state">
                <div class="row haven-floating">
                    <div class="col-6 form-floating mb-4 text-uppercase">
                        <input
                            class="form-control"
                            id="student"
                            name="student"
                            v-model="state.studentName"
                            @input="studentSearch()"
                            @blur="onStudentChange($event)"
                            placeholder="Select student"
                            :disabled="state.isAddingStudent"
                            required>
                        <label for="student" class="text-capitalize">Select student</label>
                    </div>
                    <div class="col-6 form-floating mb-4">
                        <select class="form-control" v-if="selectedExpenseType" id="expenseTypesOption" name="expenseTypesOption" v-model="state.expenseTypesOption" placeholder="Select expense Type" :disabled="state.isAddingStudent" required>
                            <option disabled value="">Select option</option>
                            <option
                                v-for="opt in selectedExpenseType.expense_type_options"
                                :value="opt.id"
                            >
                                @{{ opt.name }} - (@{{ opt.amount_per_student }})
                            </option>
                        </select>
                        <label for="expenseTypesOption">Expense Type</label>
                    </div>
                </div>
                <div class="block-content block-content-full text-end">
                  <x-form-actions :cancel-url="route('expenses.index')">
                    <button
                        type="button"
                        @click="addStudentToGroup()"
                        :disabled="state.isAddingStudent"
                        class="btn btn-primary rounded-pill px-4">
                        <template v-if="state.isAddingStudent">
                            Adding...
                        </template>
                        <template v-else>
                            Add to list
                        </template>
                    </button>
      </x-form-actions>
                </div>
                <h2 class="flex-grow-1 fs-5 fw-semibold my-2 my-sm-3 border-lg mb-5">Select students</h2>
                <hr>
                <div>
                    <table class="table table-striped">
                        <thead class="bg-primary text-white">
                          <tr>
                            <th class="text-end">Action</th>
                            <th>Student Name</th>
                            <th>Expense Type</th>
                            <th>Amount</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr v-for="(student, index) in state.selectedStudents" :key="index">
                            <td class="text-end">
                              <button class="btn btn-danger btn-sm" @click="removeStudentFromGroup(index)">
                                Remove
                              </button>
                            </td>
                            <td>
                              @{{ student.studentName }}
                              <div
                                v-if="student.expenses && student.expenses.some(e => e.pivot?.repeat === 1)"
                                class="text-danger fw-bold small mt-1">
                                Repeating
                              </div>
                            </td>
                            <td>@{{ student.expenseTypesOptionName }}</td>
                            <td>@{{ student.expenseTypesOptionAmount }}</td>
                          </tr>
                        </tbody>
                    </table>
                </div>
            </div>
    </div>
    <div class="block-content block-content-full text-end">
        <button type="submit" :disabled="state.isSubmitButtonDisabled" @click="saveExpense()" class="btn btn-primary rounded-pill px-4">
            <template v-if="state.isLoading">
                Processing...
            </template>
            <template v-else>
                Save
            </template>
        </button>
    </div>
</div>
</div>
<!-- END Hero -->

    <script setup>

        const addExpense = createApp({
        setup() {
            const currentDate = new Date();
            const options = { day: 'numeric', month: 'long', year: 'numeric'};
            const state = ref({
                amount: 0,
                expenseGroupName: currentDate.toLocaleDateString(options),
                expenseDescription: '',
                studentName: '',
                studentId:'',
                expenseTypesOption: '',
                selectedStudents: [],
                paymentMethod: 'Cash',
                errors: [],
                isSubmitButtonDisabled: false,
                isLoading: false,
                isAddingStudent: false,
                buttonText: 'Submit',
                expenseGroupType: '',
            })

            const expenseTypes = ref([])

            const paymentMethodOptions = ref([
                { text: 'Cash', value: 'Cash' },
                { text: 'Bank', value: 'Bank' },
                { text: 'AirtelMoney', value: 'AirtelMoney' }
            ])

            var hasError = ref(false)

            function addStudentToGroup() {
                hasError.value = false;

                if (!state.value.studentName || !state.value.studentId) {
                    notification('Select a student from the search results', 'error');
                    hasError.value = true;
                    return;
                }

                if (!state.value.expenseTypesOption) {
                    notification('Expense Type must be filled', 'error');
                    hasError.value = true;
                    return;
                }

                const alreadyInList = state.value.selectedStudents.some(
                    item => item.studentId === state.value.studentId
                );

                if (alreadyInList) {
                    notification('Student already in list', 'error');
                    return;
                }

                const studentId = state.value.studentId;
                const studentName = state.value.studentName;
                const expenseGroupType = state.value.expenseGroupType;
                const optionId = state.value.expenseTypesOption;
                const selectedOption = selectedExpenseType.value?.expense_type_options.find(opt => opt.id === optionId);

                state.value.isAddingStudent = true;

                axios.post('/checkStudent', {
                    student: studentId,
                    expenseTypesOption: optionId,
                    expenseGroupType
                }).then(response => {
                    const { feedback, message } = response.data;

                    if (feedback === "success") {
                        const alreadyExists = state.value.selectedStudents.some(
                            s =>
                                s.studentId === studentId &&
                                s.expenseTypesOption === optionId
                        );

                        if (!alreadyExists) {
                            const optionName = selectedOption?.name || 'Retry adding the student...';
                            const optionAmount = selectedOption?.amount_per_student || 0;

                            state.value.selectedStudents.push({
                                studentId,
                                studentName,
                                expenseTypesOption: optionId,
                                expenseTypesOptionName: optionName,
                                expenseTypesOptionAmount: optionAmount,
                                expenses: [{ pivot: { repeat: 0 } }]
                            });

                            if (state.value.studentId === studentId) {
                                state.value.studentName = '';
                                state.value.studentId = '';
                            }
                            notification(message, 'success');
                        } else {
                            showAlert('Student already selected.', '', {
                                toast: true,
                                icon: 'warning',
                                confirmText: 'Ok'
                            });
                        }

                    } else if (feedback === "alreadyExists") {
                        return Swal.fire({
                            title: 'Student repeating?',
                            text: message,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Continue',
                            cancelButtonText: 'Cancel',
                            reverseButtons: true
                        }).then((result) => {
                            if (result.isConfirmed) {
                                state.value.selectedStudents.push({
                                    studentId,
                                    studentName,
                                    expenseTypesOption: optionId,
                                    expenseTypesOptionName: selectedOption?.name || 'Retry adding the student...',
                                    expenseTypesOptionAmount: selectedOption?.amount_per_student || 0,
                                    expenses: [{ pivot: { repeat: 1 } }]
                                });

                                if (state.value.studentId === studentId) {
                                    state.value.studentName = '';
                                    state.value.studentId = '';
                                }
                                notification('Student added despite repeat', 'info');
                            }
                        });

                    } else {
                        showAlert('Student can not be selected', message, {
                            toast: false,
                            icon: 'warning',
                            confirmText: 'Ok'
                        });
                    }

                }).catch(error => {
                    console.error(error);
                    showAlert('Error', 'Something went wrong. Please try again.', {
                        toast: false,
                        icon: 'error',
                        confirmText: 'Close'
                    });
                }).finally(() => {
                    state.value.isAddingStudent = false;
                });
            }

            function removeStudentFromGroup(index) {
                state.value.selectedStudents.splice(index, 1)
            }

            const selectedExpenseType = computed(() => {
                return expenseTypes.value.find(type => type.id === state.value.expenseGroupType);
            });

            const saveExpense = async () => {
                if (Object.keys(state.value.selectedStudents).length == 0) {
                    showAlert('Can not save', 'Student list must not be empty; add students or cancel the creation.', {
                        toast: false,
                        icon: 'error',
                        confirmText: 'Ok'
                    });
                    return false;
                }

                if (!state.value.expenseGroupName) {
                    notification('Expense Group Name, must be filled', 'error')
                    return false;
                }

                try {
                    NProgress.start();
                    state.value.isSubmitButtonDisabled = true;
                    state.value.isLoading = true;

                    const response = await axios.post(@json(route('expenses.store')), {
                        students: state.value.selectedStudents,
                        expenseGroupName: state.value.expenseGroupName,
                        expenseDescription: state.value.expenseDescription,
                        expenseGroupType: state.value.expenseGroupType,
                    });

                    notification('Expense added successfully, page redirecting...', 'success');
                    window.location.replace(@json(route('expenses.index')));
                } catch (error) {
                    notification('An error occurred while saving the expense. Please try again.', 'error');
                    state.value.isSubmitButtonDisabled = false;
                    state.value.isLoading = false;
                    state.value.buttonText = 'Submit';
                    if (error.response && error.response.data) {
                        console.error('Error response:', error.response.data);
                        showAlert('Error', error.response.data.message || 'An unexpected error occurred.', {
                            toast: false,
                            icon: 'error',
                            confirmText: 'Close'
                        });
                    } else {
                        console.error('Error:', error);
                        showAlert('Error', 'An unexpected error occurred. Please try again later.', {
                            toast: false,
                            icon: 'error',
                            confirmText: 'Close'
                        });
                    }
                } finally {
                    NProgress.done();
                }
            }

            const onStudentChange = async (event) => {
                state.value.studentName = event.target.value;
            }

            let selectedStudentLabel = '';

            function studentSearch() {
                const currentInput = ($('#student').val() || '').trim();
                if (state.value.studentId && currentInput !== selectedStudentLabel) {
                    state.value.studentId = '';
                }
                if (selectedStudentLabel && currentInput !== selectedStudentLabel) {
                    selectedStudentLabel = '';
                }
                var path = "{{ route('expense-student-search') }}";

                $('#student').typeahead({
                    minLength: 2,
                    autoSelect: true,
                    highlight: true,
                    source: function (query, process) {
                        if (selectedStudentLabel && query.trim() === selectedStudentLabel) {
                            return process([]);
                        }
                        $.get(path, {
                            student: query,
                            expenseSelection: true,
                            expenseGroupType: state.value.expenseGroupType
                        })
                            .done(function (data) {
                                if (data.length === 0) {
                                    return process([]);
                                }
                                return process(data);
                            })
                            .fail(function () {
                                notification('Error fetching student data', 'error');
                                return process([]);
                            });
                    },
                    updater: function (item) {
                        if (item && item.id) {
                            selectedStudentLabel = item.name;
                            state.value.studentId = item.id;
                            state.value.studentName = item.name;
                        } else {
                            notification('Invalid student selected', 'error');
                        }
                        return item.name || '';
                    }
                });
            }

            const notification = ($text, $icon) => {
                Swal.fire({
                    toast: true,
                    position: "top-end",
                    html: $text,
                    showConfirmButton: false,
                    timer: 5500,
                    timerProgressBar: true,
                    icon: $icon,
                    didOpen: (toast) => {
                        toast.onmouseenter = Swal.stopTimer;
                        toast.onmouseleave = Swal.resumeTimer;
                    }
                });
            }

            onMounted(() => {
                getExpenseTypes();

                $('#expense_group_name').datepicker({
                    format: 'dd/mm/yyyy',
                    autoclose: true,
                    todayHighlight: true
                }).on('changeDate', function () {
                    state.value.expenseGroupName = $(this).val();
                });

                const today = new Date();
                $('#expense_group_name').datepicker('setDate', today);

                const day = String(today.getDate()).padStart(2, '0');
                const month = String(today.getMonth() + 1).padStart(2, '0');
                const year = today.getFullYear();
                state.value.expenseGroupName = `${day}/${month}/${year}`;
            });

            const getExpenseTypes = () => {
                axios.get('/api/fetch-expense-types')
                    .then(response => {
                        expenseTypes.value = response.data;
                    })
                    .catch(error => {
                        console.error('Error fetching expense types:', error);
                    });
            };

            const showAlert = (
                message = '',
                detail = '',
                {
                    icon = 'info',
                    toast = true,
                    confirmText = 'OK',
                    showCancel = false,
                    cancelText = 'Cancel'
                } = {}
            ) => {
                const baseOptions = {
                    icon,
                    title: message,
                    text: detail,
                    toast,
                    position: toast ? 'top-end' : 'center',
                    showConfirmButton: !toast,
                    confirmButtonText: confirmText,
                    showCancelButton: showCancel,
                    cancelButtonText: cancelText,
                    timer: toast ? 3000 : undefined,
                    timerProgressBar: toast,
                    didOpen: (toastEl) => {
                        if (toast) {
                            toastEl.addEventListener('mouseenter', Swal.stopTimer);
                            toastEl.addEventListener('mouseleave', Swal.resumeTimer);
                        }
                    }
                };

                return Swal.fire(baseOptions);
            };

            return {
                addStudentToGroup,
                removeStudentFromGroup,
                saveExpense,
                studentSearch,
                onStudentChange,
                state,
                hasError,
                paymentMethodOptions,
                expenseTypes,
                selectedExpenseType,
            }
        }
        })
        addExpense.mount('#expense')
    </script>
@endsection
