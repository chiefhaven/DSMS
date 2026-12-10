@extends('layouts.backend')

@section('content')
<!-- Hero -->
<div id="studentExpenseList">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">
                    Payable Expenses for @{{ student.fname }} @{{ student.sname }}
                </h1>
                <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item">App</li>
                        <li class="breadcrumb-item active" aria-current="page">Expenses</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    <!-- END Hero -->

    <div class="content">
        <div class="block block-rounded">
            <div class="block-header block-header-default">
                <h3 class="block-title">Expense List</h3>
            </div>
            <div class="block-content">
                <div v-if="student && student.expenses.length > 0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th>Action</th>
                                    <th>#</th>
                                    <th>Group</th>
                                    <th>Type</th>
                                    <th>Amount</th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>List status</th>
                                    <th>Payment status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(expense, index) in student.expenses" :key="expense.id">
                                    <td>
                                        <div class="d-flex flex-column align-items-start">

                                          <!-- Wrap the button in a span for tooltip support when disabled -->
                                          <span
                                            :title="
                                              !expense.approved ? 'Expense is not approved yet'
                                              : expense.pivot?.status === 1 ? 'Already paid'
                                              : expense.pivot?.amount === '00.00' ? 'Zero payment not possible, student repeating'
                                              : expense.pivot?.repeat === 1 ? 'Student repeating'
                                              : ''
                                            "
                                            data-bs-toggle="tooltip"
                                          >
                                            <button
                                              @click="loadPaymentForm(expense)"
                                              class="btn btn-primary rounded-pill px-4 mb-1"
                                              :disabled="isSubmitting || !expense.approved || expense.pivot?.status === 1 || expense.pivot?.repeat === 1 || expense.pivot?.amount === '00'"
                                            >
                                              Pay
                                            </button>
                                          </span>

                                        </div>
                                      </td>
                                    <td>@{{ index + 1 }}</td>
                                    <td>
                                        @{{ expense.group }}
                                    </td>
                                    <td>
                                        @{{ getExpenseOptionName(expense.pivot?.expense_type) }}<br>
                                        <span
                                          v-if="expense.pivot?.repeat === 1"
                                          class="badge bg-danger"
                                          style="font-size: 0.8rem;">
                                          <small>Repeating</small>
                                        </span>
                                    </td>
                                    <td>K@{{ formatCurrency(expense.pivot?.amount) }}</td>
                                    <td>K@{{ formatCurrency(expense.pivot?.paid) }}</td>
                                    <td>K@{{ formatCurrency(expense.pivot?.balance) }}</td>
                                    <td>
                                        <span v-if="expense.approved" class="badge bg-success">Approved</span>
                                        <span v-else class="badge bg-warning">Pending</span>
                                    </td>
                                    <td>
                                        <span v-if="expense.pivot?.status === 1" class="badge bg-success">Paid</span>
                                        <span v-else class="badge bg-warning">Pending</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div v-else class="alert alert-info">
                    No expenses found for this student.
                </div>
            </div>
        </div>

        <!-- Payment Modal -->
        <div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary">
                    <h5 class="block-title text-white fs-4 fw-bold" id="paymentModalLabel">Make payment</h5>
                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        @click="cancel"
                        aria-label="Close"
                        :disabled="isSubmitting || isRequestingCode || isVerifyingCode"
                    ></button>
                </div>
                <div class="modal-body">
                    <form @submit.prevent="submitPayment">
                        <div v-if="paymentStep === 1">
                            <div class="mb-3">
                                <label class="form-label">Expense Group</label>
                                <input type="text" class="form-control" :value="selectedExpense.group" disabled />
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Expense Type</label>
                                <input type="text" class="form-control"
                                    :value="`${getExpenseOptionName(selectedExpense.pivot?.expense_type)}`"
                                    disabled />
                            </div>

                            <div class="mb-3">
                                <label for="amount" class="form-label">Amount (MWK)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="1"
                                    id="amount"
                                    class="form-control"
                                    v-model.number="form.amount"
                                    :disabled="isRequestingCode || isSubmitting"
                                    required
                                />
                            </div>

                            <p class="text-muted">A confirmation code will be sent to the student's phone number and email address.</p>

                            <x-form-actions modal>
                                <x-slot:cancel>
                                    <button type="button" class="btn btn-alt-secondary rounded-pill px-4" @click="cancel" :disabled="isRequestingCode || isSubmitting">Cancel</button>
                                </x-slot:cancel>
                                <button
                                    type="button"
                                    class="btn btn-primary rounded-pill px-4"
                                    @click="requestConfirmationCode"
                                    :disabled="isRequestingCode || isSubmitting"
                                >
                                    <span v-if="isRequestingCode">
                                        <i class="fa fa-spinner fa-spin"></i> Sending code...
                                    </span>
                                    <span v-else>Send confirmation code</span>
                                </button>
                            </x-form-actions>
                        </div>

                        <div v-else>
                            <div class="alert alert-info" role="status">
                                @{{ confirmationMessage }}. Enter it below.
                            </div>

                            <div class="mb-3">
                                <div class="d-flex gap-2 justify-content-center">
                                    <input
                                        v-for="(digit, index) in confirmationDigits"
                                        :key="index"
                                        :id="'confirmation-code-digit-' + index"
                                        type="text"
                                        class="form-control text-center"
                                        style="width: 46px; height: 50px; font-size: 1.25rem;"
                                        :value="digit"
                                        :aria-label="'Confirmation code digit ' + (index + 1)"
                                        inputmode="numeric"
                                        :autocomplete="index === 0 ? 'one-time-code' : 'off'"
                                        pattern="[0-9]"
                                        maxlength="1"
                                        :disabled="isVerifyingCode || isCodeVerified || isSubmitting"
                                        @input="handleConfirmationCodeInput(index, $event)"
                                        @keydown.backspace="handleConfirmationCodeBackspace(index, $event)"
                                        @paste.prevent="handleConfirmationCodePaste(index, $event)"
                                    />
                                </div>
                                <small v-if="isVerifyingCode" class="text-muted d-block text-center mt-2">Verifying code...</small>
                                <small v-else-if="isCodeVerified" class="text-success d-block text-center mt-2">Code verified.</small>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <button
                                        type="button"
                                        class="btn btn-link p-0"
                                        @click="requestConfirmationCode"
                                        :disabled="isRequestingCode || isVerifyingCode || isSubmitting"
                                    >
                                        <span v-if="isRequestingCode">Sending...</span>
                                        <span v-else>Resend code</span>
                                    </button>
                                    <small class="text-muted">Code expires in 10 minutes.</small>
                                </div>

                                <label for="payment_method" class="form-label">Payment Method</label>
                                <select id="payment_method" class="form-control" v-model="form.payment_method" :disabled="isSubmitting" required>
                                    <option value="">Select</option>
                                    <option value="Cash">Cash</option>
                                    <option value="Bank Transfer">Bank Transfer</option>
                                    <option value="Mobile Money">Mobile Money</option>
                                </select>
                            </div>

                            <x-form-actions modal>
                                <x-slot:cancel>
                                    <button type="button" class="btn btn-alt-secondary rounded-pill px-4" @click="cancel" :disabled="isSubmitting || isVerifyingCode">Cancel</button>
                                </x-slot:cancel>
                                <button
                                    type="button"
                                    class="btn btn-alt-secondary rounded-pill px-4"
                                    @click="backToPaymentDetails"
                                    :disabled="isSubmitting || isVerifyingCode"
                                >
                                    Back
                                </button>
                                <button
                                    type="submit"
                                    class="btn btn-primary rounded-pill px-4"
                                    :disabled="isSubmitting || isVerifyingCode || !isCodeVerified"
                                >
                                    <span v-if="isSubmitting">
                                        <i class="fa fa-spinner fa-spin"></i> Submitting...
                                    </span>
                                    <span v-else>Save payment</span>
                                </button>
                            </x-form-actions>
                        </div>

                    </form>
                </div>
            </div>
        </div>
        </div>

    </div>
</div>

<script setup>

const app = createApp({
    setup() {
        const student = ref(@json($student))
        const studentPhoneDigits = String(student.value.phone || '').replace(/\D/g, '')
        const confirmationRecipient = studentPhoneDigits.length >= 3
            ? `***${studentPhoneDigits.slice(-3)}`
            : 'registered contacts'
        const confirmationMessage = ref('')

        const showPaymentForm = ref(false)
        const selectedExpense = ref({})
        const isSubmitting = ref(false)
        const isRequestingCode = ref(false)
        const isVerifyingCode = ref(false)
        const isCodeVerified = ref(false)
        const paymentStep = ref(1)
        const confirmationDigits = reactive(['', '', '', '', '', ''])
        const confirmationChallengeId = ref('')
        const form = reactive({
            amount: 0,
            payment_method: '',
        })

        //Expense types and lookup maps
        const expenseTypes = ref([])
        const optionIdToOptionName = ref({})
        const optionIdToTypeName = ref({})

        //Format currency helper
        const formatCurrency = (value) => {
            return Number(value).toLocaleString('en-MW', { minimumFractionDigits: 2 })
        }

        //Fetch expense types and build maps
        const getExpenseTypes = async () => {
            try {
                const res = await axios.get('/api/fetch-expense-types')
                expenseTypes.value = res.data

                const optionNameMap = {}
                const typeNameMap = {}

                res.data.forEach(type => {
                type.expense_type_options.forEach(opt => {
                    optionNameMap[opt.id] = opt.name
                    typeNameMap[opt.id] = type.name
                })
                })

                optionIdToOptionName.value = optionNameMap
                optionIdToTypeName.value = typeNameMap

            } catch (error) {
                console.error('Failed to fetch expense types:', error)
            }
        }

        //Lookup helpers
        const getExpenseOptionName = (id) => optionIdToOptionName.value[id] || '-'
        const getExpenseTypeName = (id) => optionIdToTypeName.value[id] || '-'

        const focusConfirmationDigit = (index) => {
            document.getElementById(`confirmation-code-digit-${index}`)?.focus()
        }

        const clearConfirmationCode = () => {
            confirmationDigits.forEach((_, index) => {
                confirmationDigits[index] = ''
            })
            isCodeVerified.value = false
        }

        const verifyConfirmationCode = async () => {
            const code = confirmationDigits.join('')
            if (!/^\d{6}$/.test(code) || isVerifyingCode.value || isCodeVerified.value) return

            isVerifyingCode.value = true
            NProgress.start()

            try {
                const studentId = student.value.id
                const expenseId = selectedExpense.value.id
                await axios.post(`/api/studentExpensePayment/${studentId}/${expenseId}/verify-code`, {
                    amount: form.amount,
                    confirmation_code: code,
                    confirmation_challenge_id: confirmationChallengeId.value,
                })
                isCodeVerified.value = true
            } catch (error) {
                clearConfirmationCode()
                showAlert('Code not verified.', '', {
                    icon: 'error',
                    toast: true,
                })
            } finally {
                isVerifyingCode.value = false
                NProgress.done()
                if (!isCodeVerified.value) {
                    nextTick(() => focusConfirmationDigit(0))
                }
            }
        }

        const handleConfirmationCodeInput = (index, event) => {
            const digits = String(event.target.value || '').replace(/\D/g, '')

            if (digits.length > 1) {
                confirmationDigits.slice(index).forEach((_, offset) => {
                    confirmationDigits[index + offset] = ''
                })
                digits.slice(0, 6 - index).split('').forEach((digit, offset) => {
                    confirmationDigits[index + offset] = digit
                })
            } else {
                confirmationDigits[index] = digits
            }

            event.target.value = confirmationDigits[index]
            const code = confirmationDigits.join('')

            if (/^\d{6}$/.test(code)) {
                verifyConfirmationCode()
            } else if (digits && index < 5) {
                focusConfirmationDigit(index + 1)
            }
        }

        const handleConfirmationCodeBackspace = (index, event) => {
            if (event.key === 'Backspace' && !confirmationDigits[index] && index > 0) {
                focusConfirmationDigit(index - 1)
            }
        }

        const handleConfirmationCodePaste = (index, event) => {
            const digits = event.clipboardData.getData('text').replace(/\D/g, '')
            if (!digits) return

            confirmationDigits.slice(index).forEach((_, offset) => {
                confirmationDigits[index + offset] = ''
            })
            digits.slice(0, 6 - index).split('').forEach((digit, offset) => {
                confirmationDigits[index + offset] = digit
            })

            if (/^\d{6}$/.test(confirmationDigits.join(''))) {
                verifyConfirmationCode()
            } else {
                focusConfirmationDigit(Math.min(index + digits.length, 5))
            }
        }

        const requestConfirmationCode = async () => {
            if (isRequestingCode.value || isSubmitting.value) return

            isRequestingCode.value = true
            NProgress.start()

            try {
                const studentId = student.value.id
                const expenseId = selectedExpense.value.id
                const response = await axios.post(
                    `/api/studentExpensePayment/${studentId}/${expenseId}/request-code`,
                    { amount: form.amount }
                )

                confirmationChallengeId.value = response.data.challenge_id
                confirmationMessage.value = response.data.queued_for_retry
                    ? `Confirmation code queued for retry to student... ${confirmationRecipient}`
                    : `Confirmation code sent to student... ${confirmationRecipient}`
                clearConfirmationCode()
                form.payment_method = ''
                paymentStep.value = 2
                nextTick(() => focusConfirmationDigit(0))
                showAlert(confirmationMessage.value, '', {
                    icon: 'success',
                    toast: true,
                })
            } catch (error) {
                console.error('Confirmation code send error:', error)
                showAlert('Could not send confirmation code.', error.response?.data?.message || '', {
                    icon: 'error',
                    toast: false,
                    confirmText: 'OK',
                    showCancel: false
                })
            } finally {
                isRequestingCode.value = false
                NProgress.done()
            }
        }

        //Payment submit
        const submitPayment = async () => {
        if (isSubmitting.value || isVerifyingCode.value || !isCodeVerified.value || paymentStep.value !== 2) return

        isSubmitting.value = true
        NProgress.start()

        try {
            const studentId = student.value.id
            const expenseId = selectedExpense.value.id

            const response = await axios.post(`/api/studentExpensePayment/${studentId}/${expenseId}`, {
                ...form,
                confirmation_challenge_id: confirmationChallengeId.value,
            })

            const expenseIndex = student.value.expenses.findIndex(expense => expense.id === expenseId)
            const updatedExpense = response.data.expense
            const expenseRow = student.value.expenses[expenseIndex]
            Object.assign(expenseRow.pivot, updatedExpense.pivot)
            selectedExpense.value = expenseRow

            bootstrap.Modal.getInstance(document.getElementById('paymentModal'))?.hide()
            paymentStep.value = 1
            clearConfirmationCode()
            confirmationChallengeId.value = ''
            form.amount = 0
            form.payment_method = ''
            showAlert('Payment successful.', '', {
                icon: 'success',
                toast: true,
            })
        } catch (error) {
            console.error('Payment error:', error)
            showAlert('Can not make payment.', error.response?.data?.message || '', {
                icon: 'error',
                toast: false,
                confirmText: 'OK',
                showCancel: false
            })
        } finally {
            isSubmitting.value = false
            NProgress.done()
        }
        }

        //Show payment form
        const loadPaymentForm = (expense) => {
            if (isSubmitting.value) return
            selectedExpense.value = expense
            form.amount = parseFloat(expense.pivot?.balance)
            form.payment_method = ''
            paymentStep.value = 1
            clearConfirmationCode()
            confirmationChallengeId.value = ''

            const modalEl = document.getElementById('paymentModal')
            const modal = new bootstrap.Modal(modalEl)
            modal.show()
        }

        const backToPaymentDetails = () => {
            if (isSubmitting.value || isVerifyingCode.value) return
            paymentStep.value = 1
            clearConfirmationCode()
            confirmationChallengeId.value = ''
            form.payment_method = ''
        }

        //Close payment modal
        const cancel = () => {
            if (isSubmitting.value || isRequestingCode.value || isVerifyingCode.value) return
            const modal = bootstrap.Modal.getInstance(document.getElementById('paymentModal'))
            if (modal) modal.hide()
            paymentStep.value = 1
            clearConfirmationCode()
            confirmationChallengeId.value = ''
            form.payment_method = ''
        }

        //SweetAlert helper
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
                toastEl.addEventListener('mouseenter', Swal.stopTimer)
                toastEl.addEventListener('mouseleave', Swal.resumeTimer)
            }
            }
        }

        return Swal.fire(baseOptions)
        }

        // ✅ On mount
        onMounted(() => {
            nextTick(() => {})
            getExpenseTypes()
        })

        return {
            student,
            showPaymentForm,
            selectedExpense,
            confirmationMessage,
            isSubmitting,
            isRequestingCode,
            isVerifyingCode,
            isCodeVerified,
            paymentStep,
            confirmationDigits,
            form,
            formatCurrency,
            getExpenseTypes,
            getExpenseTypeName,
            getExpenseOptionName,
            loadPaymentForm,
            requestConfirmationCode,
            handleConfirmationCodeInput,
            handleConfirmationCodeBackspace,
            handleConfirmationCodePaste,
            backToPaymentDetails,
            submitPayment,
            cancel
        }
    }
})

app.mount('#studentExpenseList')
</script>
@endsection
