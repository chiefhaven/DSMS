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
                        <input type="text" class="form-control" :class="{'is-invalid': fieldError('expenseGroupName')}" id="expense_group_name" name="expense_group_name" v-model="state.expenseGroupName" @input="clearValidationError('expenseGroupName')" placeholder="DD MM YY" required>
                        <label for="invoice_discount">Booking Date</label>
                        <div v-if="fieldError('expenseGroupName')" class="invalid-feedback d-block" role="alert">@{{ fieldError('expenseGroupName') }}</div>
                    </div>
                    <div class="col-12 form-floating mb-4">
                        <select class="form-control" :class="{'is-invalid': fieldError('expenseGroupType')}" id="expenseGroupType" name="expenseGroupType" v-model="state.expenseGroupType" @change="onExpenseGroupTypeChange" placeholder="Select expense Type" :disabled="Object.keys(state.selectedStudents).length != 0">
                            <option v-for="option in expenseTypes" :value="option.id">
                                @{{ option.name }}
                            </option>
                        </select>
                        <label for="expenseGroupType">Group Expense Type</label>
                        <div v-if="fieldError('expenseGroupType')" class="invalid-feedback d-block" role="alert">@{{ fieldError('expenseGroupType') }}</div>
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
                            :class="{'is-invalid': fieldError('student')}"
                            @input="studentSearch(); clearValidationError('student')"
                            @blur="onStudentChange($event)"
                            placeholder="Select student"
                            required>
                        <label for="student" class="text-capitalize">Select student</label>
                        <div v-if="fieldError('student')" class="invalid-feedback d-block" role="alert">@{{ fieldError('student') }}</div>
                    </div>
                    <div class="col-6 form-floating mb-4">
                        <select class="form-control" :class="{'is-invalid': fieldError('expenseTypesOption')}" v-if="selectedExpenseType" id="expenseTypesOption" name="expenseTypesOption" v-model="state.expenseTypesOption" @change="clearValidationError('expenseTypesOption')" placeholder="Select expense Type" required>
                            <option disabled value="">Select option</option>
                            <option
                                v-for="opt in selectedExpenseType.expense_type_options"
                                :value="opt.id"
                            >
                                @{{ opt.name }} - (@{{ opt.amount_per_student }})
                            </option>
                        </select>
                        <label for="expenseTypesOption">Expense Type</label>
                        <div v-if="fieldError('expenseTypesOption')" class="invalid-feedback d-block" role="alert">@{{ fieldError('expenseTypesOption') }}</div>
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
                <div v-if="fieldError('students')" class="text-danger small mb-3" role="alert">@{{ fieldError('students') }}</div>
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

            const validationErrors = ref({});

            const fieldError = (field) => {
                const error = validationErrors.value[field];
                return Array.isArray(error) ? (error[0] || '') : (error || '');
            };

            const setValidationError = (field, message) => {
                validationErrors.value = {
                    ...validationErrors.value,
                    [field]: [message]
                };
            };

            const clearValidationError = (field) => {
                const errors = { ...validationErrors.value };
                delete errors[field];
                validationErrors.value = errors;
            };

            function addStudentToGroup() {
                clearValidationError('expenseGroupType');
                clearValidationError('student');
                clearValidationError('expenseTypesOption');

                if (!state.value.expenseGroupType) {
                    setValidationError('expenseGroupType', 'Select a group expense type.');
                    return;
                }

                if (!state.value.studentName || !state.value.studentId) {
                    setValidationError('student', 'Select a student from the search results.');
                    return;
                }

                if (!state.value.expenseTypesOption) {
                    setValidationError('expenseTypesOption', 'Select an expense type.');
                    return;
                }

                const alreadyInList = state.value.selectedStudents.some(
                    item => item.studentId === state.value.studentId
                );

                if (alreadyInList) {
                    setValidationError('student', 'Student already in the list.');
                    return;
                }

                state.value.isAddingStudent = true;

                axios.post('/checkStudent', {
                    student: state.value.studentId,
                    expenseTypesOption: state.value.expenseTypesOption
                }).then(response => {
                    const { feedback, message } = response.data;

                    if (feedback === "success") {
                        const alreadyExists = state.value.selectedStudents.some(
                            s =>
                                s.studentId === state.value.studentId &&
                                s.expenseTypesOption === state.value.expenseTypesOption
                        );

                        if (!alreadyExists) {
                            const optionId = state.value.expenseTypesOption;
                            const optionName = selectedExpenseType.value?.expense_type_options.find(opt => opt.id === optionId)?.name || 'Retry adding the student...';
                            const optionAmount = selectedExpenseType.value?.expense_type_options.find(opt => opt.id === optionId)?.amount_per_student || 0;

                            state.value.selectedStudents.push({
                                studentId: state.value.studentId,
                                studentName: state.value.studentName,
                                expenseTypesOption: optionId,
                                expenseTypesOptionName: optionName,
                                expenseTypesOptionAmount: optionAmount,
                                expenses: [{ pivot: { repeat: 0 } }]
                            });

                            state.value.studentName = '';
                            state.value.studentId = '';
                            clearValidationError('students');
                            notification(message, 'success');
                        } else {
                            showAlert('Student already selected.', '', {
                                toast: true,
                                icon: 'warning',
                                confirmText: 'Ok'
                            });
                        }

                    } else if (feedback === "alreadyExists") {
                        Swal.fire({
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
                                    studentId: state.value.studentId,
                                    studentName: state.value.studentName,
                                    expenseTypesOption: state.value.expenseTypesOption,
                                    expenses: [{ pivot: { repeat: 1 } }]
                                });

                                state.value.studentName = '';
                                state.value.studentId = '';
                                clearValidationError('students');
                                notification('Student added despite repeat', 'info');
                            }
                        });

                    } else {
                        showAlert('Student cannot be selected', message, {
                            toast: false,
                            icon: 'warning',
                            confirmText: 'Ok'
                        });
                    }

                }).catch(error => {
                    console.error(error);
                    if (error.response?.status === 422 && error.response.data?.errors) {
                        const messages = Object.values(error.response.data.errors).flat();
                        showAlert('Validation error', messages.join('\n'), {
                            toast: false,
                            icon: 'error',
                            confirmText: 'Close'
                        });
                        return;
                    }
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

            const onExpenseGroupTypeChange = () => {
                clearValidationError('expenseGroupType');
                clearValidationError('expenseTypesOption');
                const options = selectedExpenseType.value?.expense_type_options || [];
                state.value.expenseTypesOption = options.length === 1 ? options[0].id : '';
            };

            const saveExpense = async () => {
                if (Object.keys(state.value.selectedStudents).length == 0) {
                    setValidationError('students', 'Add at least one student before saving.');
                    return false;
                }

                clearValidationError('students');
                clearValidationError('expenseGroupType');
                clearValidationError('expenseGroupName');

                if (!state.value.expenseGroupType) {
                    setValidationError('expenseGroupType', 'Select a group expense type.');
                    return false;
                }

                if (!state.value.expenseGroupName) {
                    setValidationError('expenseGroupName', 'Booking date is required.');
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
                    state.value.isSubmitButtonDisabled = false;
                    state.value.isLoading = false;
                    state.value.buttonText = 'Submit';
                    if (error.response?.status === 422 && error.response.data?.errors) {
                        const messages = Object.values(error.response.data.errors).flat();
                        showAlert('Validation error', messages.join('\n'), {
                            toast: false,
                            icon: 'error',
                            confirmText: 'Close'
                        });
                        return;
                    }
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
            let studentSearchSequence = 0;
            let studentSearchRequest = null;

            function studentSearch() {
                const currentInput = ($('#student').val() || '').trim();
                if (state.value.studentId && currentInput !== selectedStudentLabel) {
                    state.value.studentId = '';
                }
                if (selectedStudentLabel && currentInput !== selectedStudentLabel) {
                    selectedStudentLabel = '';
                }

                studentSearchSequence++;
                if (studentSearchRequest) {
                    studentSearchRequest.abort();
                    studentSearchRequest = null;
                }
            }

            function initializeStudentTypeahead() {
                const path = "{{ route('expense-student-search') }}";

                $('#student').typeahead({
                    minLength: 2,
                    autoSelect: true,
                    highlight: true,
                    source: function (query, process) {
                        const normalizedQuery = query.trim();
                        const requestSequence = ++studentSearchSequence;

                        if (studentSearchRequest) {
                            studentSearchRequest.abort();
                        }
                        if (selectedStudentLabel && normalizedQuery === selectedStudentLabel) {
                            studentSearchRequest = null;
                            return process([]);
                        }

                        studentSearchRequest = $.get(path, {
                            student: normalizedQuery,
                            expenseSelection: true,
                            expenseGroupType: state.value.expenseGroupType
                        })
                            .done(function (data) {
                                const currentInput = ($('#student').val() || '').trim();
                                if (requestSequence !== studentSearchSequence || currentInput !== normalizedQuery) {
                                    return;
                                }
                                process(data);
                            })
                            .fail(function (xhr, status) {
                                if (status === 'abort' || requestSequence !== studentSearchSequence) {
                                    return;
                                }
                                notification('Error fetching student data', 'error');
                                process([]);
                            })
                            .always(function () {
                                if (requestSequence === studentSearchSequence) {
                                    studentSearchRequest = null;
                                }
                            });
                    },
                    updater: function (item) {
                        if (item && item.id) {
                            selectedStudentLabel = item.name;
                            state.value.studentId = item.id;
                            state.value.studentName = item.name;
                            clearValidationError('student');
                        } else {
                            setValidationError('student', 'Select a valid student from the search results.');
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
                initializeStudentTypeahead();

                $('#expense_group_name').datepicker({
                    format: 'dd/mm/yyyy',
                    autoclose: true,
                    todayHighlight: true
                }).on('changeDate', function () {
                    clearValidationError('expenseGroupName');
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
                        if (expenseTypes.value.length === 1 && !state.value.expenseGroupType) {
                            state.value.expenseGroupType = expenseTypes.value[0].id;
                        }
                        onExpenseGroupTypeChange();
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
                fieldError,
                clearValidationError,
                paymentMethodOptions,
                expenseTypes,
                selectedExpenseType,
                onExpenseGroupTypeChange,
            }
        }
        })
        addExpense.mount('#expense')
    </script>
@endsection
